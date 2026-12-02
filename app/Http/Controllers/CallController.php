<?php

namespace App\Http\Controllers;

use App\Helpers\CarrierHelper;
use App\Models\Call;
use App\Support\CallCases;
use App\Support\Agents;
use App\Support\Motifs;
use App\Support\PhoneNumber;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Appels : la liste filtrée (une période, une recherche, des filtres), son total, la fiche d'un appel et l'export CSV.
 * Règles (docs/refonte/appels/plan.md, resources/assistant/glossaire.md), une seule expression SQL chacune (ci-dessous) :
 *   - en cours = durée totale pas encore écrite (0) et appel commencé il y a moins de 30 min (durée maximale d'un appel) ;
 *     au-delà, l'appel a le résultat de ses durées connues ; décroché sans durée totale = « total non reçu » (hors des moyennes) ;
 *   - transféré = duration_transfer > 0 et numéro composé (brand_phonenumber) rempli ; décroché = duration_agent > 0 ou transféré ;
 *   - attente = total − agent − transfert (au moins 0) ;
 *   - centre déduit du nom de l'agent (config/callcenters.php), jamais callcenter_id ;
 *   - blacklist lue par le numéro de l'appelant (calls.blacklist_id est vide en base) ;
 *   - qualité audio dégradée sous 3,1 (même règle que la page Qualité).
 */
class CallController extends Controller
{
    private const TZ = 'Europe/Paris';

    // Service interne (Backup) : fin du numéro composé pour le transfert (calls.brand_phonenumber)
    private const BACKUP_NUMBER = '184131572';

    private const DEGRADED = 3.1;

    // Un appel dure au plus 29 min 58 (limite des deux plateformes) : au-delà, une durée totale à 0 n'est plus un appel en cours
    private const MAX_CALL_MINUTES = 30;

    private const SQL_TRANSFERRED = "(COALESCE(calls.duration_transfer, 0) > 0 AND COALESCE(calls.brand_phonenumber, '') <> '')";

    // Décroché : une durée avec l'agent, un transfert, ou (durée totale jamais reçue) le décroché du poste, phone_answered_at
    // (voxnode118, V1 : décroché = phone_answered_at, comme Live). Sans durée reçue, une durée avec l'agent à 0 ne prouve pas
    // que personne n'a décroché : l'appel ne passe pas de « décroché » (en cours) à « non décroché » au bout de 30 min.
    private const SQL_ANSWERED = "(COALESCE(calls.duration_agent, 0) > 0 OR (COALESCE(calls.duration_transfer, 0) > 0 AND COALESCE(calls.brand_phonenumber, '') <> '') OR (COALESCE(calls.total_duration, 0) = 0 AND calls.phone_answered_at IS NOT NULL))";

    /**
     * Appel en cours (ou fini, mais pas encore compté) : la durée totale n'est écrite qu'à la fin de l'appel, parfois quelques
     * minutes après. Seulement s'il a commencé il y a moins de 30 min (un appel dure au plus 29 min 58) : au-delà, une durée
     * totale à 0 ne sera plus écrite (vu en base : 33 appels décrochés le 26/01/2026, 8 le 15/03/2025), et l'appel prend le
     * résultat de ses durées connues.
     */
    private static function sqlPending(): string
    {
        $since = Carbon::now()->subMinutes(self::MAX_CALL_MINUTES)->utc()->format('Y-m-d H:i:s');

        return "(COALESCE(calls.total_duration, 0) = 0 AND calls.called_at >= '{$since}')";
    }

    // Décroché dont la durée totale n'a jamais été reçue (hors des appels en cours) : sans attente ni durée totale mesurées,
    // il est compté dans son résultat mais pas dans les moyennes d'attente et de durée totale
    private const SQL_NO_TOTAL = '(COALESCE(calls.total_duration, 0) = 0 AND calls.phone_answered_at IS NOT NULL)';

    /**
     * Facturé à l'appelant : durée totale × tarif à la minute (config/calls.php), à la seconde, non arrondi (arrondi au centime à
     * l'affichage seulement). Une seule règle pour la rangée (billedOf), la ligne Total (appliquée à la somme des durées : le
     * tarif est proportionnel) et l'export. Durée inconnue : null.
     */
    public static function billed(?int $seconds): ?float
    {
        return $seconds === null ? null : $seconds * (float) config('calls.client_rate_per_minute') / 60;
    }

    /** Facturé d'un appel ; sans durée totale (en cours, durée non reçue) : null (« — », vide dans l'export, hors du total). */
    public static function billedOf(Call $c): ?float
    {
        return self::isPending($c) || self::noTotal($c) ? null : self::billed((int) $c->total_duration);
    }

    public function index(): Response
    {
        return Inertia::render('Calls', [
            'centers' => $this->centersForDisplay(),
            'today' => Carbon::now(self::TZ)->toDateString(),
            // Prénom de chaque agent (« dedi031 Léontine », même source qu'Alertes agents)
            'agentNames' => Agents::names(),
            'clientRate' => (float) config('calls.client_rate_per_minute'),
        ]);
    }

    /**
     * Ancienne page d'un appel (liens des e-mails, de voxnode118, favoris) : la fiche s'ouvre dans la fenêtre de la page
     * Appels, sur le jour de l'appel. Identifiant inconnu : la page Appels écrit « Aucun appel n° X ».
     */
    public function show(string $call): RedirectResponse
    {
        $found = ctype_digit($call) ? Call::query()->find((int) $call, ['id', 'called_at']) : null;
        $q = $found ? ['date' => $found->called_at->copy()->tz(self::TZ)->toDateString(), 'appel' => $found->id] : ['appel' => $call];

        return redirect('/calls?'.http_build_query($q));
    }

    /**
     * Centres d'appels (config/callcenters.php) : la page déduit le centre d'un appel du nom de l'agent.
     */
    private function centersForDisplay(): array
    {
        return collect(config('callcenters'))
            ->map(fn ($c, $key) => [
                'key' => $key,
                'label' => $c['label'],
                'agents' => $c['agents'] ?? [],
                'prefixes' => $c['prefixes'] ?? [],
                'optional' => (bool) ($c['optional'] ?? false),
            ])
            ->values()
            ->all();
    }

    /**
     * Ce que désigne une saisie de la recherche :
     *   - identifiant : « #123 », « n° 123 », 1 à 8 chiffres sans 0 initial (les n° du panel ont 7 chiffres), UUID ou « pbx-… » ;
     *   - numéro complet (9 chiffres sans le 0, 10 avec, +33…, 0033…) : un de nos numéros (table phonenumbers, supprimés compris)
     *     → numéro appelé ; sinon → numéro de l'appelant ;
     *   - « masqué » : les numéros masqués ;
     *   - sinon des chiffres partiels (4 au moins) : contenus dans l'appelant ou l'appelé.
     */
    public function lookup(Request $request): JsonResponse
    {
        $raw = trim((string) $request->input('q'));
        $id = $this->idOf($raw);
        if ($id !== null) {
            $call = $this->findCall($id);

            return response()->json($call
                ? ['kind' => 'id', 'id' => $call->id, 'day' => $call->called_at->copy()->tz(self::TZ)->toDateString()]
                : ['kind' => 'id_unknown', 'voxnode' => !ctype_digit($id), 'value' => $id]);
        }

        return response()->json($this->numberSearch($raw));
    }

    /** Identifiant d'appel contenu dans une saisie, ou null si c'est un numéro. */
    private function idOf(string $raw): ?string
    {
        $v = preg_replace('/^(#|n°\s*|no\s*)/iu', '', $raw, 1, $prefixed);
        if ($prefixed && ctype_digit($v)) {
            return $v;
        }
        if (preg_match('/^[1-9]\d{0,7}$/', $raw)) {
            return $raw;
        }
        if (preg_match('/^(pbx-)?[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $raw) || preg_match('/^pbx-\S+$/i', $raw)) {
            return strtolower($raw);
        }

        return null;
    }

    private function findCall(string $id): ?Call
    {
        $bare = preg_replace('/^pbx-/', '', $id);

        return Call::query()
            ->where(fn ($q) => $q->whereIn('voxnode_id', array_values(array_unique([$id, $bare, "pbx-{$bare}"])))
                ->when(ctype_digit($id), fn ($q) => $q->orWhere('id', (int) $id)))
            ->first(['id', 'called_at']);
    }

    /** Recherche d'un numéro : sa forme (complet, partiel, masqué) et la colonne à lire. */
    private function numberSearch(string $raw): array
    {
        if (preg_match('/^(\+?anonymous|masqu[ée]s?|num[ée]ro masqu[ée])$/iu', $raw)) {
            return ['kind' => 'masked'];
        }
        $full = PhoneNumber::normalizeFr($raw);
        if ($full) {
            $ours = DB::table('phonenumbers')->where('phonenumber', $full)->exists();

            return ['kind' => $ours ? 'called' : 'caller', 'number' => $full];
        }
        $digits = preg_replace('/^(\+33|0033|0)/', '', preg_replace('/[^\d+]/', '', $raw));
        // 4 chiffres tapés au moins (« 0893 » cherche « 893 »)
        if (strlen(preg_replace('/\D/', '', $raw)) < 4 || strlen($digits) < 3 || !ctype_digit($digits)) {
            return ['kind' => 'short'];
        }

        return ['kind' => 'partial', 'digits' => $digits];
    }

    /**
     * Fiche complète d'un appel : liens (numéro, source…), blacklist de l'appelant, demande de marque, détail réseau,
     * autres appels du même numéro.
     */
    public function detail(Call $call): JsonResponse
    {
        $call->load([
            'source:id,name',
            'phonenumber' => fn ($q) => $q->withTrashed()->select('id', 'phonenumber', 'provider_id', 'company_id', 'source_id'),
            'phonenumber.provider:id,name',
            'phonenumber.company:id,name',
            'phonenumber.source:id,name',
        ]);

        $masked = !$call->caller || str_contains($call->caller, 'anonymous');
        $quality = DB::table('call_quality')->where('call_id', $call->id)->first();
        $callerCalls = $masked ? collect() : Call::where('caller', $call->caller)->where('id', '!=', $call->id)
            ->orderByDesc('called_at')->limit(15)
            ->get(['id', 'called_at', 'total_duration', 'duration_agent', 'duration_transfer', 'brand_phonenumber', 'phone_answered_at', 'phone_ended_at', 'agent_name', 'brand_name', 'record_agent', 'record_transfer'])
            // Même résultat que la liste (outcome), pas une règle recalculée dans la page
            ->map(fn (Call $o) => [
                'id' => $o->id, 'called_at' => $o->called_at, 'total_duration' => $o->total_duration, 'duration_agent' => $o->duration_agent,
                'agent_name' => $o->agent_name, 'brand_name' => $o->brand_name, 'record_agent' => $o->record_agent ?: null,
                'outcome' => self::outcome($o), 'live' => self::live($o), 'no_total' => self::noTotal($o),
            ]);
        // Cas de chaque autre appel (même définition qu'À vérifier, App\Support\CallCases)
        $available = CallCases::available();
        $otherCases = $callerCalls->isEmpty() ? collect() : DB::table('calls')->leftJoin('blacklist', 'blacklist.id', '=', 'calls.blacklist_id')
            ->whereIn('calls.id', $callerCalls->pluck('id'))->get(['calls.id', ...CallCases::columns($available)])
            ->mapWithKeys(fn ($r) => [$r->id => CallCases::list($r, $available)]);
        $callerCalls = $callerCalls->map(fn ($o) => $o + ['cases' => $otherCases[$o['id']] ?? []]);
        $callerTotal = $masked ? 0 : Call::where('caller', $call->caller)->count();
        $blacklist = $masked ? null : DB::table('blacklist')->where('phonenumber', $call->caller)->first(['id', 'phonenumber', 'source', 'note', 'created_at']);
        $brandRequest = Schema::hasTable('brand_requests')
            ? DB::table('brand_requests')->where('call_id', $call->id)->first(['name', 'name_key', 'status'])
            : null;

        return response()->json([
            'call' => $call,
            'quality' => $quality,
            'blacklist' => $blacklist,
            'brand_request' => $brandRequest,
            // Section « Cas » de la fiche (null : aucun cas), même source que la liste d'À vérifier
            'review' => CallCases::forCall($call->id),
            'outcome' => self::outcome($call),
            'live' => self::live($call),
            'no_total' => self::noTotal($call),
            'caller_calls' => $callerCalls,
            'caller_total' => $callerTotal,
        ]);
    }

    /**
     * Total des appels filtrés : volumes, résultat, durées, argent, qualité audio.
     */
    public function summary(Request $request): JsonResponse
    {
        $query = Call::query();
        $this->applyFilters($request, $query);

        $P = self::sqlPending();
        $A = self::SQL_ANSWERED;
        $T = self::SQL_TRANSFERRED;
        $N = self::SQL_NO_TOTAL;
        $row = $query->toBase()->selectRaw("
            COUNT(*) AS calls,
            SUM({$P}) AS pending,
            SUM(NOT {$P} AND {$A}) AS answered,
            SUM(NOT {$P} AND NOT {$A}) AS lost,
            SUM(NOT {$P} AND {$T}) AS transferred,
            SUM(NOT {$P} AND {$T} AND RIGHT(calls.brand_phonenumber, 9) = '".self::BACKUP_NUMBER."') AS backup,
            AVG(CASE WHEN NOT {$P} AND NOT {$N} THEN calls.total_duration END) AS avg_total,
            COALESCE(SUM(CASE WHEN calls.total_duration > 0 THEN calls.total_duration END), 0) AS sum_total,
            AVG(CASE WHEN NOT {$P} AND calls.duration_agent > 0 THEN calls.duration_agent END) AS avg_agent,
            SUM(NOT {$P} AND calls.duration_agent > 0) AS with_agent,
            AVG(CASE WHEN NOT {$P} AND NOT {$N} AND {$A} THEN GREATEST(0, calls.total_duration - COALESCE(calls.duration_agent, 0) - COALESCE(calls.duration_transfer, 0)) END) AS avg_wait_answered,
            AVG(CASE WHEN NOT {$P} AND NOT {$N} AND NOT {$A} THEN GREATEST(0, calls.total_duration - COALESCE(calls.duration_agent, 0) - COALESCE(calls.duration_transfer, 0)) END) AS avg_wait_lost,
            AVG(CASE WHEN NOT {$P} AND {$T} THEN calls.duration_transfer END) AS avg_transfer,
            COALESCE(SUM(calls.payout), 0) AS payout,
            COALESCE(SUM(calls.payout_source), 0) AS payout_source,
            SUM(calls.payout_source IS NULL) AS no_reverse,
            SUM(NOT {$P} AND {$N}) AS no_total,
            COUNT(calls.audio_quality) AS measured,
            AVG(calls.audio_quality) AS avg_quality,
            SUM(calls.audio_quality < ".self::DEGRADED.") AS degraded
        ")->first();

        $int = fn ($v) => $v !== null ? (int) round($v) : null;

        return response()->json([
            'calls' => (int) $row->calls,
            'pending' => (int) $row->pending,
            'answered' => (int) $row->answered,
            'lost' => (int) $row->lost,
            'transferred' => (int) $row->transferred,
            'backup' => (int) $row->backup,
            'avg_total' => $int($row->avg_total),
            // Somme des durées totales (appels en cours et durées non reçues : 0, hors de la somme) et facturé à l'appelant sur cette somme
            'sum_total' => (int) $row->sum_total,
            'billed' => self::billed((int) $row->sum_total),
            'avg_agent' => $int($row->avg_agent),
            'with_agent' => (int) $row->with_agent,
            'avg_wait_answered' => $int($row->avg_wait_answered),
            'avg_wait_lost' => $int($row->avg_wait_lost),
            'avg_transfer' => $int($row->avg_transfer),
            'payout' => round((float) $row->payout, 2),
            'payout_source' => round((float) $row->payout_source, 2),
            'no_reverse' => (int) $row->no_reverse,
            'no_total' => (int) $row->no_total,
            'measured' => (int) $row->measured,
            'avg_quality' => $row->avg_quality !== null ? round((float) $row->avg_quality, 2) : null,
            'degraded' => (int) $row->degraded,
        ]);
    }

    /**
     * Appels d'un centre, d'après le nom de l'agent (règles de config/callcenters.php) ; 'none' = aucun centre.
     */
    private function applyCenter($query, string $key): void
    {
        $centers = config('callcenters');
        $exact = collect($centers)->flatMap(fn ($c) => $c['agents'] ?? [])->all();
        $matchesCenter = function ($q, array $c, string $k) use ($centers) {
            $q->where(function ($q) use ($c, $k, $centers) {
                if (!empty($c['agents'])) {
                    $q->orWhereIn('agent_name', $c['agents']);
                }
                foreach ($c['prefixes'] ?? [] as $prefix) {
                    // Les noms exacts des autres centres (non optionnels) ne comptent pas dans le préfixe
                    $others = collect($centers)->except($k)->reject(fn ($o) => $o['optional'] ?? false)->flatMap(fn ($o) => $o['agents'] ?? [])->all();
                    $q->orWhere(fn ($q) => $q->where('agent_name', 'like', addcslashes($prefix, '%_\\') . '%')->whereNotIn('agent_name', $others));
                }
            });
        };

        if ($key === 'none') {
            $query->where(function ($q) use ($centers, $exact) {
                $q->whereNull('agent_name')->orWhere(function ($q) use ($centers, $exact) {
                    $q->whereNotIn('agent_name', $exact);
                    foreach ($centers as $c) {
                        foreach ($c['prefixes'] ?? [] as $prefix) {
                            $q->where('agent_name', 'not like', addcslashes($prefix, '%_\\') . '%');
                        }
                    }
                });
            });

            return;
        }
        abort_unless(isset($centers[$key]), 422, 'Centre inconnu');
        $matchesCenter($query, $centers[$key], $key);
    }

    /**
     * Parse multi-select filter value (comma-separated or array)
     */
    private function parseMultiSelect($value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_string($value) && str_contains($value, ',')) {
            return array_map('trim', explode(',', $value));
        }

        return [$value];
    }

    /**
     * Applique les filtres de la requête. Retourne true si au moins un filtre (période comprise) est actif.
     */
    private function applyFilters(Request $request, $query): bool
    {
        $hasFilters = false;

        // Un appel par son identifiant (adresses anciennes et liens directs) : la période et les filtres ne s'appliquent pas
        if ($request->filled('call_id')) {
            $id = trim((string) $request->call_id);
            $voxnode = array_values(array_unique([$id, 'pbx-'.preg_replace('/^pbx-/', '', $id), preg_replace('/^pbx-/', '', $id)]));
            $query->where(fn ($q) => $q->whereIn('voxnode_id', $voxnode)->when(ctype_digit($id), fn ($q) => $q->orWhere('id', (int) $id)));

            return true;
        }

        // Recherche d'un numéro (règles de lookup) : complet → appelant, ou appelé si c'est un de nos numéros ; partiel → l'un ou l'autre
        if ($request->filled('q')) {
            $hasFilters = true;
            $s = $this->numberSearch((string) $request->q);
            match ($s['kind']) {
                'masked' => $query->whereIn('caller', ['anonymous', '+anonymous']),
                'called' => $query->where('called', $s['number']),
                'caller' => $query->where('caller', $s['number']),
                'partial' => $query->where(fn ($q) => $q->where('caller', 'like', "%{$s['digits']}%")->orWhere('called', 'like', "%{$s['digits']}%")),
                default => $query->whereRaw('0 = 1'),
            };
        }

        // Résultat : mêmes expressions que la ligne Total et que outcome() ; un appel en cours n'a pas encore de résultat
        if ($request->filled('outcome')) {
            $hasFilters = true;
            $P = self::sqlPending();
            $A = self::SQL_ANSWERED;
            $T = self::SQL_TRANSFERRED;
            $backup = "RIGHT(calls.brand_phonenumber, 9) = '".self::BACKUP_NUMBER."'";
            match ($request->outcome) {
                'answered' => $query->whereRaw("NOT {$P} AND {$A}"),
                'lost' => $query->whereRaw("NOT {$P} AND NOT {$A}"),
                'transferred' => $query->whereRaw("NOT {$P} AND {$T}"),
                // Un transfert vers Backup garde le nom de la marque demandée : seul le numéro composé les distingue
                'to_brand' => $query->whereRaw("NOT {$P} AND {$T} AND NOT {$backup}"),
                'to_backup' => $query->whereRaw("NOT {$P} AND {$T} AND {$backup}"),
                default => null,
            };
        }

        if ($request->filled('center')) {
            $hasFilters = true;
            $this->applyCenter($query, $request->center);
        }

        if ($request->input('has_recording') === 'yes') {
            $hasFilters = true;
            $query->whereNotNull('record_agent')->where('record_agent', '!=', '');
        }

        // Anciennes adresses : numéro appelant ou appelé, « contient »
        if ($request->filled('caller')) {
            $hasFilters = true;
            $query->where('caller', 'like', '%'.$request->caller.'%');
        }
        if ($request->filled('called')) {
            $hasFilters = true;
            $query->where('called', 'like', '%'.$request->called.'%');
        }

        foreach (['brand_name' => 'brand_name', 'agent_name' => 'agent_name', 'carrier' => 'carrier'] as $param => $column) {
            if ($request->filled($param)) {
                $hasFilters = true;
                $query->whereIn($column, $this->parseMultiSelect($request->input($param)));
            }
        }

        if ($request->filled('callcenter_id')) {
            $hasFilters = true;
            $query->whereIn('callcenter_id', array_map('intval', $this->parseMultiSelect($request->callcenter_id)));
        }

        foreach (['provider_id', 'company_id'] as $param) {
            if ($request->filled($param)) {
                $hasFilters = true;
                $ids = array_map('intval', $this->parseMultiSelect($request->input($param)));
                $query->whereHas('phonenumber', fn ($q) => $q->withTrashed()->whereIn($param, $ids));
            }
        }

        if ($request->filled('source_id')) {
            $hasFilters = true;
            $sources = array_map('intval', $this->parseMultiSelect($request->source_id));
            // Même règle qu'à l'affichage : la source de l'appel, sinon celle du numéro appelé
            $query->where(fn ($q) => $q->whereIn('source_id', $sources)
                ->orWhere(fn ($sq) => $sq->whereNull('source_id')->whereHas('phonenumber', fn ($p) => $p->withTrashed()->whereIn('source_id', $sources))));
        }

        // Jours en heure de Paris ; tranche horaire facultative (HH:MM) : début sur le premier jour, fin (exclue) sur le dernier
        $hhmm = fn ($v) => is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v);
        if ($request->filled('date_from')) {
            $hasFilters = true;
            $from = Carbon::parse($request->date_from, self::TZ)->startOfDay();
            if ($hhmm($request->time_from)) {
                $from = Carbon::parse($request->date_from.' '.$request->time_from, self::TZ);
            }
            $query->where('called_at', '>=', $from->utc());
        }
        if ($request->filled('date_to')) {
            $hasFilters = true;
            if ($hhmm($request->time_to)) {
                $query->where('called_at', '<', Carbon::parse($request->date_to.' '.$request->time_to, self::TZ)->utc());
            } else {
                $query->where('called_at', '<=', Carbon::parse($request->date_to, self::TZ)->endOfDay()->utc());
            }
        }

        if ($request->filled('duration_min')) {
            $hasFilters = true;
            $query->where('total_duration', '>=', (int) $request->duration_min);
        }
        if ($request->filled('duration_max')) {
            $hasFilters = true;
            $query->where('total_duration', '<=', (int) $request->duration_max);
        }

        if ($request->filled('who_hangup')) {
            $hasFilters = true;
            $query->whereIn('who_hangup', $this->parseMultiSelect($request->who_hangup));
        }

        // Évaluations (abandonnées depuis 2024) : gardées pour les anciennes adresses
        if ($request->filled('has_rating')) {
            $hasFilters = true;
            $request->has_rating === 'yes' ? $query->whereNotNull('ratings_note') : $query->whereNull('ratings_note');
        }
        foreach (['ratings_warning', 'ratings_danger', 'ratings_not_rated'] as $param) {
            if ($request->filled($param)) {
                $hasFilters = true;
                $query->where($param, $request->input($param) === 'yes');
            }
        }
        if ($request->filled('ratings_reviewer')) {
            $hasFilters = true;
            $query->whereIn('ratings_reviewer', $this->parseMultiSelect($request->ratings_reviewer));
        }

        // Remarques de l'agent : une ou plusieurs (« l'une ou l'autre ») ; anciennes adresses : un champ oui / non chacune
        $remarks = ['hangup' => 'phone_agent_hangup', 'reported' => 'phone_reported_by_agent', 'cant' => 'phone_cant_provide_service'];
        if ($request->filled('remark')) {
            $picked = array_values(array_intersect_key($remarks, array_flip($this->parseMultiSelect($request->remark))));
            if ($picked) {
                $hasFilters = true;
                $query->where(fn ($q) => collect($picked)->each(fn ($c) => $q->orWhere($c, true)));
            }
        }
        foreach ($remarks as $column) {
            if ($request->filled($column)) {
                $hasFilters = true;
                $query->where($column, $request->input($column) === 'yes');
            }
        }

        // Plateforme : selfhosted = notre serveur ; NULL ou voxnode = Voxnode
        if ($request->filled('platform')) {
            $hasFilters = true;
            $request->platform === 'selfhosted'
                ? $query->where('platform', 'selfhosted')
                : $query->where(fn ($q) => $q->whereNull('platform')->orWhere('platform', '!=', 'selfhosted'));
        }

        // Qualité audio (score du poste de l'agent) : dégradés (< 3,1), mesurés, non mesurés
        if ($request->filled('audio_quality')) {
            $hasFilters = true;
            match ($request->audio_quality) {
                'degraded' => $query->where('audio_quality', '<', self::DEGRADED),
                'measured' => $query->whereNotNull('audio_quality'),
                'unmeasured' => $query->whereNull('audio_quality'),
                default => null,
            };
        }

        // Blacklist : par le numéro de l'appelant (calls.blacklist_id est vide en base). Anciennes adresses : any, none, un id
        $listed = fn ($q) => $q->select(DB::raw(1))->from('blacklist')->whereColumn('blacklist.phonenumber', 'calls.caller');
        $bl = $request->input('blacklisted') ?: match ($request->input('blacklist_id')) { 'any' => 'yes', 'none' => 'no', default => null };
        if ($bl === 'yes' || $bl === 'no') {
            $hasFilters = true;
            $bl === 'yes' ? $query->whereExists($listed) : $query->whereNotExists($listed);
        } elseif ($request->filled('blacklist_id') && ctype_digit((string) $request->blacklist_id)) {
            $hasFilters = true;
            $query->where('caller', DB::table('blacklist')->where('id', (int) $request->blacklist_id)->value('phonenumber') ?? '');
        }

        return $hasFilters;
    }

    public function data(Request $request): JsonResponse
    {
        $query = Call::query()
            ->select('calls.*')
            ->selectRaw('EXISTS (SELECT 1 FROM blacklist WHERE blacklist.phonenumber = calls.caller) AS blacklisted')
            ->with([
                'source:id,name',
                'phonenumber' => fn ($q) => $q->withTrashed()->select('id', 'phonenumber', 'provider_id', 'company_id', 'source_id'),
                'phonenumber.provider:id,name',
                'phonenumber.company:id,name',
                'phonenumber.source:id,name',
            ]);

        $hasFilters = $this->applyFilters($request, $query);

        // Tri : colonnes, ou expressions (attente, bénéfice)
        $sorts = [
            'called_at' => 'called_at', 'caller' => 'caller', 'brand_name' => 'brand_name', 'agent_name' => 'agent_name',
            'total_duration' => 'total_duration', 'billed' => 'total_duration', 'duration_agent' => 'duration_agent', 'duration_transfer' => 'duration_transfer',
            'payout' => 'payout', 'payout_source' => 'payout_source', 'audio_quality' => 'audio_quality', 'id' => 'id',
            'wait' => DB::raw('GREATEST(0, COALESCE(total_duration,0) - COALESCE(duration_agent,0) - COALESCE(duration_transfer,0))'),
            'benefit' => DB::raw('(COALESCE(payout,0) - COALESCE(payout_source,0))'),
        ];
        $sort = $sorts[$request->input('sort')] ?? 'called_at';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sort, $dir)->orderBy('calls.id', $dir);

        $perPage = max(1, min((int) $request->input('per_page', 50), 1000));

        // Fiche ouverte par un lien (?appel=) : la page de la liste qui contient l'appel, dans le tri et les filtres courants
        // (le jour de l'appel : au plus 15 000 identifiants). Appel hors des filtres : la page demandée
        $page = null;
        if ($hasFilters && ctype_digit((string) $request->input('locate'))) {
            $pos = (clone $query)->toBase()->select('calls.id')->pluck('id')->search((int) $request->input('locate'));
            $page = $pos === false ? null : intdiv($pos, $perPage) + 1;
        }

        // Sans filtre (ni période) : pas de COUNT() sur toute la table
        $paginator = $hasFilters ? $query->paginate($perPage, ['*'], 'page', $page) : $query->simplePaginate($perPage);

        return response()->json([
            'items' => collect($paginator->items())->map(fn ($c) => $this->row($c)),
            'total' => $hasFilters ? $paginator->total() : null,
            'current_page' => $paginator->currentPage(),
            'last_page' => $hasFilters ? $paginator->lastPage() : null,
            'per_page' => $paginator->perPage(),
            'has_more_pages' => $paginator->hasMorePages(),
        ]);
    }

    /** Une ligne de la liste : les champs affichés seulement. */
    private function row(Call $c): array
    {
        return [
            'id' => $c->id,
            'called_at' => $c->called_at,
            'caller' => $c->caller,
            'called' => $c->called,
            'carrier' => $c->carrier,
            'blacklisted' => (bool) $c->blacklisted,
            'source' => $c->source?->name ?? $c->phonenumber?->source?->name,
            'company' => $c->phonenumber?->company?->name,
            'provider' => $c->phonenumber?->provider?->name,
            'brand_name' => $c->brand_name,
            'agent_name' => $c->agent_name,
            'total_duration' => $c->total_duration,
            'duration_agent' => $c->duration_agent,
            'duration_transfer' => $c->duration_transfer,
            'record_agent' => $c->record_agent ?: null,
            'record_transfer' => $c->record_transfer ?: null,
            // Enregistrement de la partie agent : la conversation seule, sans la mise en attente (lecteur)
            'phone_duration_pause' => $c->phone_duration_pause,
            // Transfert sans nom de marque : le numéro composé, montré à la place
            'brand_phonenumber' => $c->brand_phonenumber,
            'no_total' => self::noTotal($c),
            'billed' => self::billedOf($c),
            'payout' => $c->payout,
            'payout_source' => $c->payout_source,
            'audio_quality' => $c->audio_quality,
            'platform' => $c->platform,
            'phone_agent_hangup' => (bool) $c->phone_agent_hangup,
            'outcome' => self::outcome($c),
            'live' => self::live($c),
        ];
    }

    /**
     * Résultat d'un appel (glossaire), mêmes règles que sqlPending, SQL_ANSWERED et SQL_TRANSFERRED : en cours (durée totale
     * pas encore écrite) ; non décroché ; transféré au Backup (numéro composé = service interne) ; transféré à la marque
     * (duration_transfer > 0 et numéro composé rempli) ; sinon décroché, sans transfert.
     */
    public static function outcome(Call $c): string
    {
        if (self::isPending($c)) {
            return 'pending';
        }
        $transferred = ($c->duration_transfer ?? 0) > 0 && $c->brand_phonenumber;
        if (($c->duration_agent ?? 0) <= 0 && !$transferred && !self::noTotal($c)) {
            return 'lost';
        }
        if ($transferred) {
            return str_ends_with($c->brand_phonenumber, self::BACKUP_NUMBER) ? 'backup' : 'brand';
        }

        return 'kept';
    }

    private static function isPending(Call $c): bool
    {
        return ($c->total_duration ?? 0) == 0
            && $c->called_at && $c->called_at->gte(Carbon::now()->subMinutes(self::MAX_CALL_MINUTES));
    }

    /** Décroché sans durée totale reçue et sans CA (payout 0 ou vide) : l'argent n'est pas compté (« — » dans la liste, vide dans l'export). */
    public static function moneyUncounted(Call $c): bool
    {
        return self::noTotal($c) && !(float) ($c->payout ?? 0);
    }

    /** Décroché dont la durée totale n'a jamais été reçue (même règle que SQL_NO_TOTAL), hors appel en cours. */
    public static function noTotal(Call $c): bool
    {
        return ($c->total_duration ?? 0) == 0 && $c->phone_answered_at !== null && !self::isPending($c);
    }

    /** Appel en cours : où il en est (avec l'agent, en attente, ou fini et pas encore compté) ; null s'il est fini. */
    public static function live(Call $c): ?string
    {
        if (!self::isPending($c)) {
            return null;
        }
        if ($c->phone_answered_at === null) {
            return 'waiting';
        }

        return $c->phone_ended_at === null ? 'agent' : 'ended';
    }

    /**
     * Colonnes exportables : clé => libellé (en-tête CSV).
     * Source : celle de l'appel, sinon celle du numéro appelé (comme la page) ; centre d'après le nom de l'agent ;
     * blacklist d'après le numéro de l'appelant.
     */
    // Même ordre et mêmes mots que la fenêtre d'export (groupes : l'appel, les numéros, l'agent et la marque, les durées,
    // l'argent, les enregistrements, la qualité) et que la liste et la fiche
    private const EXPORT_COLUMNS = [
        'id' => 'N°',
        'called_at' => 'Date',
        'outcome' => 'Résultat',
        'platform' => 'Plateforme',
        'voxnode_id' => 'Identifiant de la plateforme',
        'who_hangup' => 'Raccroché par',
        'remark' => "Remarque de l'agent",
        'remark_reason' => 'Motif',
        'caller' => 'Appelant',
        'carrier' => 'Opérateur',
        'blacklist' => 'Liste noire',
        'called' => 'Numéro appelé',
        'source' => 'Source',
        'company' => 'Company',
        'provider' => 'Provider',
        'agent_name' => 'Agent',
        'center' => 'Centre',
        'brand_name' => 'Marque',
        'brand_phonenumber' => 'Numéro de transfert',
        'wait' => 'Attente (s)',
        'duration_agent' => "Avec l'agent (s)",
        'duration_transfer' => 'Transfert (s)',
        'total_duration' => 'Durée totale (s)',
        'billed' => 'Facturé (€)',
        'payout' => 'CA (€)',
        'payout_source' => 'Reverse (€)',
        'benefit' => 'Bénéfice (€)',
        'record_agent' => 'Enregistrement agent',
        'record_transfer' => 'Enregistrement transfert',
        'audio_quality' => 'Qualité audio (score)',
    ];

    public function export(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        // Une période, ou une recherche (toutes dates)
        if (!$request->filled('q') && !$request->filled('call_id')) {
            $request->validate([
                'date_from' => 'required|date',
                'date_to' => 'required|date|after_or_equal:date_from',
            ]);
        }

        $allowed = array_keys(self::EXPORT_COLUMNS);
        $columns = $request->filled('columns')
            ? array_values(array_intersect($allowed, $this->parseMultiSelect($request->columns)))
            : $allowed;

        abort_if(empty($columns), 422, 'Aucune colonne valide sélectionnée');

        $query = Call::query()
            ->select('calls.*')
            ->selectRaw('EXISTS (SELECT 1 FROM blacklist WHERE blacklist.phonenumber = calls.caller) AS blacklisted')
            ->with([
                'source:id,name',
                'phonenumber' => fn ($q) => $q->withTrashed()->select('id', 'phonenumber', 'provider_id', 'company_id', 'source_id'),
                'phonenumber.provider:id,name',
                'phonenumber.company:id,name',
                'phonenumber.source:id,name',
            ]);

        $this->applyFilters($request, $query);

        $centers = config('callcenters');
        $centerOf = function (?string $agent) use ($centers) {
            if (!$agent) {
                return null;
            }
            $active = collect($centers)->reject(fn ($c) => $c['optional'] ?? false);
            $exact = $active->first(fn ($c) => in_array($agent, $c['agents'] ?? [], true));
            if ($exact) {
                return $exact['label'];
            }
            $best = null;
            $len = 0;
            foreach ($active as $c) {
                foreach ($c['prefixes'] ?? [] as $p) {
                    if (str_starts_with($agent, $p) && strlen($p) > $len) {
                        [$best, $len] = [$c['label'], strlen($p)];
                    }
                }
            }

            return $best;
        };
        $labels = ['pending' => 'En cours', 'lost' => 'Non décroché', 'kept' => 'Décroché, sans transfert', 'brand' => 'Transféré à la marque', 'backup' => 'Transféré au Backup'];
        // Durée totale jamais reçue : on ne sait pas s'il y a eu un transfert (« sans transfert » serait affirmé sans preuve)
        $outcome = fn (Call $c) => self::noTotal($c) && self::outcome($c) === 'kept' ? 'Décroché, durée totale non reçue' : $labels[self::outcome($c)];
        $money = fn ($v) => $v === null ? null : number_format((float) $v, 2, ',', '');

        $filename = $request->filled('date_from')
            ? sprintf('appels_%s_%s.csv', $request->date_from, $request->date_to)
            : sprintf('appels_%s.csv', Carbon::now(self::TZ)->toDateString());

        return response()->streamDownload(function () use ($query, $columns, $centerOf, $outcome, $money) {
            $out = fopen('php://output', 'w');

            // BOM UTF-8 pour Excel
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_map(fn ($c) => self::EXPORT_COLUMNS[$c], $columns), ';', '"', '');

            $query->chunkById(1000, function ($calls) use ($out, $columns, $centerOf, $outcome, $money) {
                foreach ($calls as $call) {
                    fputcsv($out, array_map(fn ($c) => match ($c) {
                        'source' => $call->source?->name ?? $call->phonenumber?->source?->name,
                        'provider' => $call->phonenumber?->provider?->name,
                        'company' => $call->phonenumber?->company?->name,
                        'center' => $centerOf($call->agent_name),
                        'outcome' => $outcome($call),
                        'blacklist' => $call->blacklisted ? 'oui' : '',
                        'called_at' => $call->called_at?->copy()->tz(self::TZ)->format('Y-m-d H:i:s'),
                        'platform' => $call->platform === 'selfhosted' ? 'notre serveur' : 'voxnode',
                        // Décroché sans durée totale reçue et sans CA : CA pas compté (vide, comme l'attente et la durée totale)
                        'payout', 'payout_source' => self::moneyUncounted($call) ? null : $money($call->{$c}),
                        'billed' => $money(self::billedOf($call)),
                        'benefit' => self::moneyUncounted($call) ? null : $money(($call->payout ?? 0) - ($call->payout_source ?? 0)),
                        'wait' => self::outcome($call) === 'pending' || self::noTotal($call) ? null : max(0, (int) $call->total_duration - (int) $call->duration_agent - (int) $call->duration_transfer),
                        'total_duration' => self::outcome($call) === 'pending' || self::noTotal($call) ? null : $call->total_duration,
                        'who_hangup' => self::hangupLabel($call),
                        'remark' => implode(', ', array_column(self::remarks($call), 0)) ?: null,
                        'remark_reason' => self::remarkReasons($call),
                        'audio_quality' => $call->audio_quality === null ? null : str_replace('.', ',', (string) $call->audio_quality),
                        default => $call->{$c},
                    }, $columns), ';', '"', '');
                }

                flush();
            }, 'calls.id', 'id');

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Remarques de l'agent d'un appel, mêmes mots que le filtre « Remarque de l'agent » : [libellé, motif écrit par l'agent].
     * Motifs : codes du poste agent traduits avec les libellés du poste (App\Support\Motifs, comme la fiche et À vérifier) ; les autres tels quels.
     */
    private static function remarks(Call $c): array
    {
        return array_values(array_filter([
            $c->phone_agent_hangup ? ["Raccroché par l'agent", Motifs::label($c->phone_agent_hangup_reason)] : null,
            $c->phone_reported_by_agent ? ["Signalé par l'agent", Motifs::label($c->phone_reported_by_agent_reason)] : null,
            $c->phone_cant_provide_service ? ['Service impossible à rendre', Motifs::label($c->phone_cant_provide_service_reason)] : null,
        ]));
    }

    /** Motif de chaque remarque ; plusieurs remarques (37 appels en base) : chaque motif précédé de sa remarque. */
    private static function remarkReasons(Call $c): ?string
    {
        $r = array_filter(self::remarks($c), fn ($x) => $x[1] !== null);
        if (!$r) {
            return null;
        }

        return count(self::remarks($c)) > 1 ? implode(' ; ', array_map(fn ($x) => "{$x[0]} : {$x[1]}", $r)) : reset($r)[1];
    }

    /**
     * Qui a raccroché, mêmes mots que la fiche (CallSheet, voxnode118 V1). Notre serveur : caller = le client, callee = l'autre
     * côté selon l'étape (l'agent, la marque, le Backup), vide = le serveur (limite de 29 min 58). Voxnode : valeur de leur API.
     */
    public static function hangupLabel(Call $c): ?string
    {
        $w = $c->who_hangup;
        $ours = $c->platform === 'selfhosted';
        if ($w === 'caller') {
            return "L'appelant";
        }
        if ($w === 'callee') {
            if (!$ours) {
                return "L'appelé (Voxnode : l'agent ou la marque)";
            }

            return match (self::outcome($c)) { 'backup' => 'Le Backup', 'brand' => 'La marque', default => "L'agent" };
        }
        if (!$w) {
            return $ours ? 'Le serveur (limite de 29 min 58)' : null;
        }

        return "Non précisé par Voxnode (« {$w} »)";
    }

    /**
     * Listes de choix des filtres, gardées 10 min : un nouvel agent ou une nouvelle marque y apparaît sans geste.
     */
    public function filterOptions(): JsonResponse
    {
        return response()->json(Cache::remember('calls_filter_options_v3', 600, fn () => [
            'brands' => Call::select('brand_name')->distinct()->whereNotNull('brand_name')->where('brand_name', '!=', '')->orderBy('brand_name')->pluck('brand_name'),
            'agents' => Call::select('agent_name')->distinct()->whereNotNull('agent_name')->where('agent_name', '!=', '')->orderBy('agent_name')->pluck('agent_name'),
            'carriers' => Call::select('carrier')->distinct()->whereNotNull('carrier')->where('carrier', '!=', '')->pluck('carrier')
                ->map(fn ($code) => ['value' => $code, 'label' => CarrierHelper::getDisplayName($code), 'defined' => CarrierHelper::isDefined($code)])
                ->sortBy(fn ($c) => [$c['defined'] ? 0 : 1, $c['label']])->map(fn ($c) => ['value' => $c['value'], 'label' => $c['label']])->values(),
            'providers' => \App\Models\Provider::orderBy('name')->get(['id', 'name'])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->values(),
            // Désactivées gardées (historique d'une company arrêtée), en fin de liste avec « désactivée » (off)
            'companies' => \App\Models\Company::orderByDesc('enabled')->orderBy('name')->get(['id', 'name', 'enabled'])->map(fn ($c) => ['value' => $c->id, 'label' => $c->name] + ($c->enabled ? [] : ['off' => true]))->values(),
            'sources' => \App\Models\Source::orderBy('name')->get(['id', 'name'])->map(fn ($s) => ['value' => $s->id, 'label' => $s->name])->values(),
        ]));
    }
}
