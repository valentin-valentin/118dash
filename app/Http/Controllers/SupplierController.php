<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Provider;
use App\Models\ProviderCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fournisseurs : les providers, les companies qui passent par chacun (providers_companies), leurs numéros, leurs sources,
 * leurs tarifs et leurs réglages. Plan : docs/refonte/fournisseurs/plan.md.
 * Les secrets de configuration (jetons, mots de passe, proxy) ne partent jamais en clair avec la liste : seulement leurs
 * 4 derniers signes (sans les « = » de fin d'un jeton base64) ; « Afficher » les demande un par un (secret()). À l'enregistrement, un secret laissé tel quel est gardé.
 * Écritures concurrentes : le client renvoie la version (updated_at) lue à l'ouverture ; si elle a changé entre-temps, 409.
 */
class SupplierController extends Controller
{
    /** Connecteurs connus de voxnode118 (AppServiceProvider::registerProviderDrivers) : un autre nom casse le routage. */
    private const DRIVERS = ['neo_editions', 'boris', 'even_media', 'media_call', 'tel_on', 'boris_even'];

    /** Clés de configuration réglées par une case à part (lues par voxnode118 sur providers.config seul). */
    private const FLAGS = ['selfhosted', 'static_routing'];

    /** Couleur enregistrée quand la fiche n'en donne pas (la fiche de création la coche dès l'ouverture). */
    private const DEFAULT_COLOR = 'green';

    /**
     * Session MySQL en UTC pour toutes les actions (lecture, secrets, écritures) : les dates sont des TIMESTAMP, lus et comparés
     * dans le fuseau de la session. En prod la session est déjà en UTC ; une machine en SYSTEM (UTC+4 sur la copie) décalerait
     * les heures (revue A2) et la version lue à l'ouverture ne serait plus celle comparée à l'enregistrement. Même règle que
     * CallcenterController::utcSession.
     */
    public function __construct()
    {
        DB::statement("SET time_zone = '+00:00'");
    }

    public function index(): Response
    {
        return Inertia::render('Suppliers');
    }

    public function data(): JsonResponse
    {
        $providers = Provider::orderBy('name')->get();
        $companies = Company::orderBy('name')->get();
        $links = ProviderCompany::with('sourceProviderCompanies.source:id,name,color')->get();

        // Numéros non supprimés, par provider et company (une requête groupée). Les colonnes forment une partition du Total :
        // Libres + Affichés maintenant + À supprimer + autres (unregistered + ended) = Total (revue A3).
        // Libres : non affiché, non marqué à supprimer, déclaré au serveur SIP (même règle que SourceController::attributable).
        // TelOn compris, comme les autres providers (décision du propriétaire, 02/12) : la condition du moment (notre serveur
        // peut-il prendre l'appel) est appliquée par voxnode118 à l'attribution, 118dash ne la simule pas.
        // Affichés : règle du glossaire (page Numéros), marqués à supprimer compris ; À supprimer : ceux qui ne sont pas affichés.
        $shown = 'assigned_at IS NOT NULL AND (real_expires_at IS NULL OR real_expires_at > ?)';
        $numbers = DB::table('phonenumbers')->whereNull('deleted_at')
            ->selectRaw("provider_id, company_id, COUNT(*) AS total,
                SUM($shown) AS shown,
                SUM($shown AND will_be_deleted = 1) AS shown_to_delete,
                SUM(assigned_at IS NULL AND will_be_deleted = 0 AND sip_registered = 1) AS free,
                SUM(assigned_at IS NULL AND will_be_deleted = 0 AND sip_registered = 1 AND only_source_id IS NOT NULL) AS reserved,
                SUM(assigned_at IS NULL AND will_be_deleted = 0 AND sip_registered = 0) AS unregistered,
                SUM(assigned_at IS NOT NULL AND real_expires_at <= ? AND will_be_deleted = 0) AS ended,
                SUM(will_be_deleted = 1 AND NOT ($shown)) AS to_delete, SUM(routing_error IS NOT NULL) AS routing_errors", [now(), now(), now(), now()])
            ->groupBy('provider_id', 'company_id')->get()
            ->keyBy(fn ($r) => "{$r->provider_id}-{$r->company_id}");

        // Réservés : à quelle source (« dont 3 réservés à Mehdi » dans la fiche)
        $reservedBy = DB::table('phonenumbers AS n')->join('sources AS s', 's.id', '=', 'n.only_source_id')
            ->whereNull('n.deleted_at')->whereNull('n.assigned_at')->where('n.will_be_deleted', 0)->where('n.sip_registered', 1)
            ->selectRaw('n.provider_id, n.company_id, s.id, s.name, s.color, COUNT(*) AS n')
            ->groupBy('n.provider_id', 'n.company_id', 's.id', 's.name', 's.color')->orderByDesc('n')->get()
            ->groupBy(fn ($r) => "{$r->provider_id}-{$r->company_id}");

        // Assignations (journal assignment_history, numéros supprimés compris) : la dernière, les 7 derniers jours et les 7 d'avant
        $now = now();
        $d7 = $now->copy()->subDays(7);
        $d14 = $now->copy()->subDays(14);
        $assign = DB::table('assignment_history')
            ->selectRaw('provider_id, company_id, MAX(start_at) AS last_at, SUM(start_at >= ?) AS last7, SUM(start_at >= ? AND start_at < ?) AS prev7', [$d7, $d14, $d7])
            ->groupBy('provider_id', 'company_id')->get()
            ->keyBy(fn ($r) => "{$r->provider_id}-{$r->company_id}");
        $iso = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->toIso8601String() : null;
        // Companies désactivées : masquées par défaut dans la page ; la rangée provider et la ligne Total ont alors leurs chiffres
        // du journal sans elles (clés « p3:on », « all:on »)
        $off = $companies->reject(fn (Company $c) => $c->enabled)->pluck('id')->flip();
        $keys = fn ($pid, $cid) => isset($off[$cid]) ? ["p{$pid}", 'all'] : ["p{$pid}", 'all', "p{$pid}:on", 'all:on'];
        // Rangée provider et ligne Total : sur tout le journal, comme le Maximum affichés (une seule base par ligne, revue A5)
        $assignTotals = [];
        foreach ($assign as $a) {
            foreach ($keys($a->provider_id, $a->company_id) as $k) {
                $t = $assignTotals[$k] ?? ['assigned_7d' => 0, 'assigned_prev_7d' => 0, 'last_assigned_at' => null];
                $t['assigned_7d'] += (int) $a->last7;
                $t['assigned_prev_7d'] += (int) $a->prev7;
                $t['last_assigned_at'] = max($t['last_assigned_at'], $a->last_at);
                $assignTotals[$k] = $t;
            }
        }

        $peak = $this->peaks($now, $d7, $d14, $keys);

        // Poids total de chaque source : base de la part d'un couple dans sa répartition (tirage pondéré par weight)
        $sourceWeight = DB::table('sources_providers_companies')->selectRaw('source_id, SUM(weight) AS w')
            ->groupBy('source_id')->pluck('w', 'source_id');

        $int = fn ($v) => (int) ($v ?? 0);

        return response()->json([
            'now' => $now->toIso8601String(),
            'drivers' => self::DRIVERS,
            // Rangées provider (« p3 ») et ligne Total (« all ») : chiffres du journal, sur tout le journal
            'journal' => collect(array_keys($peak + $assignTotals))->filter(fn ($k) => ! str_contains($k, '-'))
                ->mapWithKeys(fn ($k) => [$k => [
                    'peak_7d' => $peak[$k][0] ?? 0,
                    'peak_prev_7d' => $peak[$k][1] ?? 0,
                    'assigned_7d' => $assignTotals[$k]['assigned_7d'] ?? 0,
                    'assigned_prev_7d' => $assignTotals[$k]['assigned_prev_7d'] ?? 0,
                    'last_assigned_at' => $iso($assignTotals[$k]['last_assigned_at'] ?? null),
                ]]),
            'providers' => $providers->map(fn (Provider $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'driver' => $p->driver,
                'enabled' => (bool) $p->enabled,
                'payout' => $p->payout !== null ? (float) $p->payout : null,
                'color' => $p->color,
                'sip_number_format' => $p->sip_number_format,
                'selfhosted' => (bool) ($p->config['selfhosted'] ?? false),
                'static_routing' => (bool) ($p->config['static_routing'] ?? false),
                'config' => $this->maskedConfig($p->config, self::FLAGS),
                'version' => $p->updated_at?->toIso8601String(),
            ])->values(),
            'companies' => $companies->map(fn (Company $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'enabled' => (bool) $c->enabled,
                'color' => $c->color,
                'version' => $c->updated_at?->toIso8601String(),
            ])->values(),
            'links' => $links->map(function (ProviderCompany $pc) use ($numbers, $reservedBy, $assign, $peak, $sourceWeight, $int, $iso) {
                $k = "{$pc->provider_id}-{$pc->company_id}";
                $n = $numbers[$k] ?? null;
                $a = $assign[$k] ?? null;

                return [
                    'id' => $pc->id,
                    'provider_id' => $pc->provider_id,
                    'company_id' => $pc->company_id,
                    'payout' => $pc->payout !== null ? (float) $pc->payout : null,
                    'config' => $this->maskedConfig($pc->config),
                    'total' => $int($n?->total),
                    'shown' => $int($n?->shown),
                    'free' => $int($n?->free),
                    'reserved' => $int($n?->reserved),
                    'reserved_by' => ($reservedBy[$k] ?? collect())->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name, 'color' => $r->color, 'n' => (int) $r->n])->values(),
                    'unregistered' => $int($n?->unregistered),
                    'shown_to_delete' => $int($n?->shown_to_delete),
                    // Affichage fini (fin réelle passée) mais assigned_at encore rempli : ni libre, ni affiché, ni à supprimer
                    'ended' => $int($n?->ended),
                    'to_delete' => $int($n?->to_delete),
                    'routing_errors' => $int($n?->routing_errors),
                    'last_assigned_at' => $iso($a?->last_at),
                    'assigned_7d' => $int($a?->last7),
                    'assigned_prev_7d' => $int($a?->prev7),
                    'peak_7d' => $peak[$k][0] ?? 0,
                    'peak_prev_7d' => $peak[$k][1] ?? 0,
                    'sources' => $pc->sourceProviderCompanies
                        ->sortByDesc('weight')
                        ->map(fn ($s) => [
                            'id' => $s->source_id,
                            'name' => $s->source?->name ?? "#{$s->source_id}",
                            'color' => $s->source?->color,
                            'weight' => (int) $s->weight,
                            'weight_total' => (int) ($sourceWeight[$s->source_id] ?? $s->weight),
                            'payout' => $s->payout !== null ? (float) $s->payout : null,
                        ])->values(),
                ];
            })->values(),
        ]);
    }

    /**
     * Maximum de numéros affichés en même temps, par provider et company (clé « 3-18 »), par provider (« p3 ») et pour tout
     * le catalogue (« all ») : sur les 7 derniers jours et sur les 7 d'avant. $keys donne les clés provider et catalogue d'un
     * couple (avec « p3:on » et « all:on » si la company est active).
     * Intervalles [start_at, end_at] d'assignment_history (numéros supprimés compris). Une assignation sans fin se termine à
     * l'assignation suivante du même numéro ; sinon maintenant si le numéro est affiché (règle du glossaire), sinon à sa fin
     * réelle, à son dernier routage (retour sur la ligne libre) ou à sa suppression ; la suppression la plafonne toujours. Sans cela, une ligne restée ouverte
     * compterait comme affichée pour toujours (20 lignes ouvertes sur la copie, la plus vieille du 5 mars).
     *
     * @return array<string, array{0:int, 1:int}>
     */
    private function peaks($now, $d7, $d14, callable $keys): array
    {
        $rows = DB::table('assignment_history as a')
            ->leftJoin('phonenumbers as p', 'p.id', '=', 'a.phonenumber_id')
            ->where('a.start_at', '<', $now)
            ->where(fn ($q) => $q->where('a.end_at', '>', $d14)->orWhereNull('a.end_at'))
            ->selectRaw('a.provider_id, a.company_id, a.start_at, a.end_at,
                (p.assigned_at IS NOT NULL AND p.deleted_at IS NULL AND (p.real_expires_at IS NULL OR p.real_expires_at > ?)) AS shown_now,
                COALESCE(p.real_expires_at, p.last_routed_at, p.deleted_at) AS released_at, p.deleted_at,
                CASE WHEN a.end_at IS NULL THEN (SELECT MIN(b.start_at) FROM assignment_history b
                    WHERE b.phonenumber_id = a.phonenumber_id AND b.start_at > a.start_at) END AS next_start', [$now])
            ->get();
        $windows = [[$d7->getTimestamp(), $now->getTimestamp()], [$d14->getTimestamp(), $d7->getTimestamp()]];
        $events = [];
        foreach ($rows as $r) {
            $start = strtotime($r->start_at.' UTC');
            $ts = fn ($v) => $v ? strtotime($v.' UTC') : null;
            // Sans end_at : la plus proche des fins connues ; une suppression arrête toujours l'affichage (revue A4)
            $end = $r->end_at ? $ts($r->end_at) : min(array_filter([
                $ts($r->next_start),
                $r->shown_now ? $now->getTimestamp() : ($ts($r->released_at) ?? $start),
                $ts($r->deleted_at),
                $now->getTimestamp(),
            ]));
            foreach ($windows as $w => [$from, $to]) {
                $s = max($start, $from);
                $e = min($end, $to);
                if ($e > $s) {
                    // Par company chez un provider, par provider (toutes ses companies au même moment) et pour tout le catalogue
                    // (et les mêmes sans les companies désactivées : « p3:on », « all:on »)
                    foreach (["{$r->provider_id}-{$r->company_id}", ...$keys($r->provider_id, $r->company_id)] as $k) {
                        $events[$k][$w][] = [$s, 1];
                        $events[$k][$w][] = [$e, -1];
                    }
                }
            }
        }
        $out = [];
        foreach ($events as $k => $byWindow) {
            $out[$k] = [0, 0];
            foreach ($byWindow as $w => $ev) {
                // Fins avant débuts à la même seconde : un numéro rendu et repris aussitôt ne compte pas deux fois
                usort($ev, fn ($a, $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);
                $cur = $max = 0;
                foreach ($ev as [, $d]) {
                    $cur += $d;
                    $max = max($max, $cur);
                }
                $out[$k][$w] = $max;
            }
        }

        return $out;
    }

    /** Valeur en clair d'un secret de configuration, à la demande (« Afficher » dans la fiche). */
    public function secret(Request $request): JsonResponse
    {
        $request->validate([
            'provider' => 'nullable|integer',
            'link' => 'nullable|integer',
            'key' => 'required|string|max:100',
        ]);
        $config = $request->filled('link')
            ? ProviderCompany::findOrFail($request->integer('link'))->config
            : Provider::findOrFail($request->integer('provider'))->config;

        abort_unless(is_array($config) && array_key_exists($request->key, $config), 404);

        return response()->json(['value' => $this->text($config[$request->key])]);
    }

    public function storeProvider(Request $request): JsonResponse
    {
        $v = $this->validateProvider($request, null);
        $provider = Provider::create($this->providerAttributes($v, []));

        return response()->json(['id' => $provider->id], 201);
    }

    public function updateProvider(Request $request, Provider $provider): JsonResponse
    {
        if ($conflict = $this->conflict($request, $provider)) {
            return $conflict;
        }
        $v = $this->validateProvider($request, $provider);
        $provider->fill($this->providerAttributes($v, $provider->config ?? []));
        $provider->save();
        $provider->touch();

        return response()->json(['id' => $provider->id]);
    }

    public function storeCompany(Request $request): JsonResponse
    {
        $v = $this->validateCompany($request);
        $company = DB::transaction(function () use ($v) {
            $company = Company::create(['name' => $v['name'], 'enabled' => $v['enabled'] ?? true, 'color' => $v['color'] ?? self::DEFAULT_COLOR]);
            foreach ($v['links'] ?? [] as $l) {
                ProviderCompany::create([
                    'company_id' => $company->id,
                    'provider_id' => $l['provider_id'],
                    'payout' => $l['payout'] ?? null,
                    'config' => $this->mergedConfig($l['config'] ?? [], []) ?: null,
                ]);
            }

            return $company;
        });

        return response()->json(['id' => $company->id], 201);
    }

    public function updateCompany(Request $request, Company $company): JsonResponse
    {
        if ($conflict = $this->conflict($request, $company)) {
            return $conflict;
        }
        $v = $this->validateCompany($request);
        $kept = collect($v['links'] ?? [])->pluck('provider_id')->map(fn ($id) => (int) $id)->all();

        // Retrait d'un provider utilisé par une source : refusé, avec le nom des sources (règle de l'ancienne fiche, dite en clair)
        $blocked = $company->providerCompanies()->whereNotIn('provider_id', $kept)
            ->with('sourceProviderCompanies.source:id,name', 'provider:id,name')->get()
            ->filter(fn ($pc) => $pc->sourceProviderCompanies->isNotEmpty());
        if ($blocked->isNotEmpty()) {
            $pc = $blocked->first();

            return response()->json(['message' => "{$pc->provider->name} ne peut pas être retiré : utilisé par "
                .$pc->sourceProviderCompanies->map(fn ($s) => $s->source?->name)->filter()->join(', ').'.'], 422);
        }
        // Retrait d'un provider chez qui la company a encore des numéros non supprimés : refusé aussi. Sans le couple, ces
        // numéros ne seraient plus comptés nulle part dans Fournisseurs (revue N1, O2).
        $withNumbers = DB::table('phonenumbers AS n')->join('providers AS p', 'p.id', '=', 'n.provider_id')
            ->where('n.company_id', $company->id)->whereNull('n.deleted_at')->whereNotIn('n.provider_id', $kept ?: [0])
            ->whereIn('n.provider_id', $company->providerCompanies()->pluck('provider_id'))
            ->selectRaw('p.name, COUNT(*) AS n')->groupBy('p.id', 'p.name')->first();
        if ($withNumbers) {
            $count = (int) $withNumbers->n;

            return response()->json(['message' => "{$withNumbers->name} ne peut pas être retiré : {$company->name} y a encore "
                .number_format($count, 0, ',', "\u{202F}").($count > 1 ? ' numéros.' : ' numéro.')], 422);
        }

        DB::transaction(function () use ($v, $company, $kept) {
            $company->update(['name' => $v['name'], 'enabled' => $v['enabled'] ?? true, 'color' => $v['color'] ?? self::DEFAULT_COLOR]);
            foreach ($v['links'] ?? [] as $l) {
                $pc = ProviderCompany::firstOrNew(['company_id' => $company->id, 'provider_id' => $l['provider_id']]);
                $pc->payout = $l['payout'] ?? null;
                $pc->config = $this->mergedConfig($l['config'] ?? [], $pc->config ?? []) ?: null;
                $pc->save();
            }
            $company->providerCompanies()->whereNotIn('provider_id', $kept)->delete();
            $company->touch();
        });

        return response()->json(['id' => $company->id]);
    }

    // ─── Aides ────────────────────────────────────────────────────────────────

    private function validateProvider(Request $request, ?Provider $provider): array
    {
        // Liste fermée des connecteurs connus ; un connecteur déjà enregistré hors liste reste accepté pour ce provider
        $drivers = array_values(array_unique(array_filter([...self::DRIVERS, $provider?->driver])));

        return $request->validate([
            'name' => 'required|string|max:255',
            'driver' => ['required', Rule::in($drivers)],
            'enabled' => 'boolean',
            'payout' => 'nullable|numeric',
            'color' => 'nullable|string|max:50',
            'sip_number_format' => 'required|in:e164_no_plus,e164,local',
            'selfhosted' => 'boolean',
            'static_routing' => 'boolean',
            'config' => 'array',
            'config.*.k' => 'required|string|max:100|distinct',
            'config.*.v' => 'nullable|string|max:2000',
            'config.*.keep' => 'boolean',
        ], [
            'name.required' => 'Le nom est obligatoire.',
            'driver.required' => 'Le connecteur est obligatoire.',
            'driver.in' => 'Connecteur inconnu.',
            'payout.numeric' => 'Un nombre, par exemple 25,80.',
            'config.*.k.distinct' => 'Cette clé est en double.',
            'config.*.k.required' => 'La clé est vide.',
        ]);
    }

    private function validateCompany(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'enabled' => 'boolean',
            'color' => 'nullable|string|max:50',
            'links' => 'array',
            'links.*.provider_id' => 'required|distinct|exists:providers,id',
            'links.*.payout' => 'nullable|numeric',
            'links.*.config' => 'array',
            'links.*.config.*.k' => 'required|string|max:100',
            'links.*.config.*.v' => 'nullable|string|max:2000',
            'links.*.config.*.keep' => 'boolean',
        ], [
            'name.required' => 'Le nom est obligatoire.',
            'links.*.provider_id.distinct' => 'Ce provider est déjà choisi.',
            'links.*.provider_id.required' => 'Le provider est obligatoire.',
            'links.*.payout.numeric' => 'Un nombre, par exemple 25,80.',
        ]);
    }

    private function providerAttributes(array $v, array $old): array
    {
        $config = $this->mergedConfig($v['config'] ?? [], $old);
        foreach (self::FLAGS as $flag) {
            if (! empty($v[$flag])) {
                $config[$flag] = true;
            }
        }

        return [
            'name' => $v['name'],
            'driver' => $v['driver'],
            'enabled' => $v['enabled'] ?? true,
            'payout' => $v['payout'] ?? null,
            'color' => $v['color'] ?? self::DEFAULT_COLOR,
            'sip_number_format' => $v['sip_number_format'],
            'config' => $config ?: null,
        ];
    }

    /** Configuration envoyée par la fiche (clé → valeur ; keep = secret laissé tel quel) fondue avec l'ancienne. */
    private function mergedConfig(array $rows, array $old): array
    {
        $out = [];
        foreach ($rows as $r) {
            $k = trim($r['k']);
            if (in_array($k, self::FLAGS, true)) {
                continue;
            }
            if (! empty($r['keep']) && array_key_exists($k, $old)) {
                $out[$k] = $old[$k];
                continue;
            }
            $v = (string) ($r['v'] ?? '');
            // Valeur inchangée (même texte que celui affiché par la fiche) : l'ancienne garde son type (nombre, booléen, liste…)
            $out[$k] = array_key_exists($k, $old) && $v === $this->text($old[$k]) ? $old[$k] : $v;
        }

        return $out;
    }

    /** Configuration pour la fiche : une rangée par clé ; un secret n'a que ses 4 derniers signes. */
    private function maskedConfig(?array $config, array $skip = []): array
    {
        return collect($config ?? [])->except($skip)->map(function ($v, $k) {
            $text = $this->text($v);
            $secret = (bool) preg_match('/token|pass|secret|proxy|key/i', $k);

            return ['k' => $k, 'v' => $secret ? null : $text, 'secret' => $secret, 'tail' => $secret ? mb_substr(rtrim($text, '='), -4) : null];
        })->values()->all();
    }

    private function text(mixed $v): string
    {
        return is_string($v) ? $v : json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function conflict(Request $request, $model): ?JsonResponse
    {
        $sent = $request->input('version');
        // Relu ici : le modèle lié par la route est chargé avant le constructeur, donc avant le passage de la session en UTC
        // (sur une machine en SYSTEM, sa date serait décalée et toute modification serait refusée)
        $current = $model->fresh()?->updated_at?->toIso8601String();

        return $sent !== null && $sent !== $current
            ? response()->json(['message' => "Modifiée par quelqu'un d'autre depuis l'ouverture de la fiche. « Recharger » affiche la nouvelle version et efface votre saisie."], 409)
            : null;
    }
}
