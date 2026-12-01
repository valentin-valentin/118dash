<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\Phonenumber;
use App\Models\Provider;
use App\Models\ProviderCompany;
use App\Models\Source;
use App\Models\SourcePayment;
use App\Models\SourceProviderCompany;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sources (partenaires qui affichent nos numéros) : liste avec soldes et rythme du reverse, fiche d'une source, formulaire.
 * Plan : docs/refonte/sources/plan.md. Règles :
 *   - reverse d'une source : calls.source_id seul (comme le solde), appels de test exclus, payout_source NULL compté 0 ;
 *   - reverse 7 jours : les 168 h jusqu'à il y a 50 min, comparées aux 168 h d'avant (les appels plus récents ne sont pas
 *     encore valorisés : calcul toutes les 5 min des appels de plus de 45 min, réponse S1 ; revue A7, finition 1) ;
 *   - transfert : débit et crédit de même seconde, même montant, sources différentes (SourcePayment::pairs) ;
 *   - partenaire : sources de même nom sans chiffre final (règle des groupes de FilterPills), au moins deux ;
 *   - numéros libres : non supprimés, sans suppression prévue, sans attribution, pas dédiés à une autre source.
 */
class SourceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Sources');
    }

    public function show(Source $source): Response
    {
        return Inertia::render('SourceDetail', ['sourceId' => $source->id, 'sourceName' => $source->name]);
    }

    public function create(): Response
    {
        return Inertia::render('SourceForm', $this->formProps(null));
    }

    public function edit(Source $source): Response
    {
        return Inertia::render('SourceForm', $this->formProps($source));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request, null);
        $source = DB::transaction(function () use ($validated) {
            $source = Source::create($this->attributes($validated));
            $this->saveAssociations($source, $validated['associations'] ?? []);

            return $source;
        });

        return redirect("/sources/{$source->id}");
    }

    public function update(Request $request, Source $source): RedirectResponse
    {
        $validated = $this->validated($request, $source);
        DB::transaction(function () use ($validated, $source) {
            $source->update($this->attributes($validated));
            $source->sourceProviderCompanies()->delete();
            $this->saveAssociations($source, $validated['associations'] ?? []);
        });

        return redirect("/sources/{$source->id}");
    }

    /**
     * Répartition seule (éditeur rapide de la liste et de la fiche ; retour du propriétaire, 01/12) : la liste complète des
     * Provider · Company de la source, avec leur poids et leur tarif CA. Mêmes règles que le formulaire ; tout ou rien
     * (transaction). Les lignes gardées sont mises à jour (même id), les retirées supprimées, les nouvelles créées.
     */
    public function updateSplit(Request $request, Source $source): JsonResponse
    {
        $v = $request->validate(['associations' => 'present|array'] + self::SPLIT_RULES, self::SPLIT_MESSAGES);
        DB::transaction(function () use ($v, $source) {
            $want = collect($v['associations'])->keyBy('providers_companies_id');
            $have = $source->sourceProviderCompanies()->lockForUpdate()->get()->keyBy('providers_companies_id');
            $have->diffKeys($want)->each->delete();
            foreach ($want as $pcId => $a) {
                $row = ['weight' => $a['weight'], 'payout' => $a['payout'] ?? null];
                $have->has($pcId) ? $have[$pcId]->update($row) : SourceProviderCompany::create(['source_id' => $source->id, 'providers_companies_id' => $pcId] + $row);
            }
        });

        return response()->json(['ok' => true]);
    }

    /**
     * Liste complète (une dizaine de sources, sans pages) : solde, dernier paiement, reverse 7 jours, dernier appel,
     * numéros attribués et libres, réglages ; partenaires (libres distincts) et total.
     */
    public function data(Request $request): JsonResponse
    {
        $sources = Source::with(self::SPLIT_WITH)->orderBy('name')->get();
        $ids = $sources->pluck('id')->all();
        $now = $this->now($request);
        $reverse = $this->reverseWindows($now);
        $lastCall = $this->lastCalls($ids, $now);
        $lastPay = SourcePayment::lastPayments();
        $lastTo = SourcePayment::lastTransferDestinations();
        $lastFrom = SourcePayment::lastTransferOrigins();
        $held = $this->held($now, app()->isLocal() && $request->filled('at'))->get();
        $assigned = $held->groupBy('source_id')->map(fn ($g) => (int) $g->sum('n'))->all();
        $free = $this->freeNumbers($sources);
        $defaults = $this->assignmentDefaults();

        $items = $sources->map(fn (Source $s) => [
            'id' => $s->id,
            'name' => $s->name,
            'color' => $s->color,
            'api_key' => $s->api_key,
            'solde' => (float) $s->solde,
            'last_payment' => $lastPay[$s->id] ?? null,
            'last_transfer_to' => $lastTo[$s->id] ?? null,
            'reverse_7d' => $reverse[$s->id]['cur'] ?? 0.0,
            'reverse_prev_7d' => $reverse[$s->id]['prev'] ?? 0.0,
            'reverse_unvalued' => $reverse[$s->id]['unvalued'] ?? false,
            'last_call_at' => $lastCall[$s->id] ?? null,
            'assigned' => $assigned[$s->id] ?? 0,
            'free' => count($free['bySource'][$s->id]),
            'free_shared' => $free['shared'][$s->id],
            // Répartition, visible dans la liste et modifiable depuis elle (retour du propriétaire, 01/12)
            'split' => $this->splitOf($s, $sources, $free, $held),
            'last_transfer_from' => $lastFrom[$s->id] ?? null,
            'payout_call' => $s->payout_call !== null ? (float) $s->payout_call : null,
            'display_duration_minutes' => $s->display_duration_minutes,
            'real_duration_minutes' => $s->real_duration_minutes,
            'fingerprint' => (bool) $s->fingerprint,
            'only_dedicated_phonenumber' => (bool) $s->only_dedicated_phonenumber,
            'max_concurrent_numbers' => $s->max_concurrent_numbers,
            'partner' => $this->partnerOf($s->name, $sources),
            // Interne : solde jamais mis à jour, reverse non dû (réponse S2) : hors du total du reverse (revue O1)
            'balance_tracked' => $s->id !== SourcePayment::INTERNAL_SOURCE_ID,
        ])->values();

        // Libres distincts d'un partenaire et de toute la page : un même numéro ne compte qu'une fois
        // Dernier paiement du partenaire et reverse depuis : pour la fenêtre de paiement (revue O6), même calcul que la fiche
        $partners = $items->whereNotNull('partner')->groupBy('partner')->map(fn ($g, $name) => [
            'name' => $name,
            'ids' => $g->pluck('id')->values(),
            'names' => $g->pluck('name')->values(),
            ...$this->partnerSince($g->pluck('id')->all(), $lastPay),
            'shared' => $g->pluck('free_shared')->flatten()->unique()->sort()->values(),
            'free' => count(array_unique(array_merge(...$g->map(fn ($i) => $free['bySource'][$i['id']])->values()->all()))),
        ])->values();

        return response()->json([
            'items' => $items,
            'partners' => $partners,
            'free_total' => count(array_unique(array_merge([], ...array_values($free['bySource'])))),
            'pcs' => $this->pcCatalog(),
            'defaults' => $defaults,
            'now' => $now->toIso8601ZuluString(),
        ]);
    }

    /**
     * Fiche d'une source : solde (et celui du partenaire), dernier paiement, reverse depuis ce paiement et sur 7 jours,
     * dernier appel, répartition des numéros, réglages, accès.
     */
    public function detail(Request $request, Source $source): JsonResponse
    {
        $all = Source::with(self::SPLIT_WITH)->orderBy('name')->get();
        $now = $this->now($request);
        $reverse = $this->reverseWindows($now, $source->id);
        $payments = SourcePayment::lastPayments();
        $lastTo = SourcePayment::lastTransferDestinations();
        $lastFrom = SourcePayment::lastTransferOrigins();
        $lastPay = $payments[$source->id] ?? null;
        $free = $this->freeNumbers($all);
        $partner = $this->partnerOf($source->name, $all);
        $mates = $partner ? $all->filter(fn ($s) => $this->partnerOf($s->name, $all) === $partner)->values() : collect();

        $sinceLast = null;
        if ($lastPay) {
            $sinceLast = (float) Call::query()->where('source_id', $source->id)
                ->where('called_at', '>', CarbonImmutable::parse($lastPay['at']))->sum('payout_source');
        }
        // Partenaire : reverse de toutes ses sources depuis son dernier paiement (on paie un partenaire, revue A4)
        ['last_payment' => $partnerPay, 'reverse_since_payment' => $partnerSince] = $this->partnerSince($mates->pluck('id')->all(), $payments);

        // Répartition : un Provider · Company par ligne ; libres et « partagés avec » (autres sources du même couple)
        $held = $this->held($now, app()->isLocal() && $request->filled('at'), $source->id)->get();
        $split = $this->splitOf($all->firstWhere('id', $source->id), $all, $free, $held);

        return response()->json([
            'id' => $source->id,
            'name' => $source->name,
            'color' => $source->color,
            'api_key' => $source->api_key,
            'created_at' => $source->created_at?->toIso8601ZuluString(),
            'solde' => (float) $source->solde,
            'partner' => $partner ? [
                'name' => $partner,
                'names' => $mates->pluck('name')->values(),
                'ids' => $mates->pluck('id')->values(),
                'solde' => round((float) $mates->sum(fn ($s) => (float) $s->solde), 2),
                'url' => $this->partnerUrl($mates->pluck('id')->all()),
                'last_payment' => $partnerPay,
                'reverse_since_payment' => $partnerSince,
            ] : null,
            // Interne (id 1) est exclue du calcul du reverse : son solde ne bouge jamais (réponse S2), pas de vérification
            'balance_tracked' => $source->id !== SourcePayment::INTERNAL_SOURCE_ID,
            'last_payment' => $lastPay,
            'reverse_since_payment' => $sinceLast,
            'reverse_7d' => $reverse[$source->id]['cur'] ?? 0.0,
            'reverse_prev_7d' => $reverse[$source->id]['prev'] ?? 0.0,
            'reverse_unvalued' => $reverse[$source->id]['unvalued'] ?? false,
            'last_call_at' => $this->lastCalls([$source->id], $now)[$source->id] ?? null,
            'split' => $split,
            'pcs' => $this->pcCatalog(),
            'payout_call' => $source->payout_call !== null ? (float) $source->payout_call : null,
            'payout_minute' => $source->payout_minute !== null ? (float) $source->payout_minute : null,
            'display_duration_minutes' => $source->display_duration_minutes,
            'real_duration_minutes' => $source->real_duration_minutes,
            'fingerprint' => (bool) $source->fingerprint,
            'only_dedicated_phonenumber' => (bool) $source->only_dedicated_phonenumber,
            'max_concurrent_numbers' => $source->max_concurrent_numbers,
            'defaults' => $this->assignmentDefaults(),
            'urls' => [
                'doc' => url("/api-documentation/{$source->api_key}"),
                'stats' => $this->partnerUrl([$source->id]),
                'tester' => url("/api-tester?source_id={$source->id}"),
            ],
            // Toutes les sources, pour les fenêtres de mouvement (transfert, aperçu des soldes) et le lien de stats
            'sources' => $all->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'color' => $s->color,
                'solde' => (float) $s->solde,
                'last_payment' => $payments[$s->id] ?? null,
                'last_transfer_to' => $lastTo[$s->id] ?? null,
                'last_transfer_from' => $lastFrom[$s->id] ?? null,
                'balance_tracked' => $s->id !== SourcePayment::INTERNAL_SOURCE_ID,
            ])->values(),
        ]);
    }

    public function generatePartnerUrl(Request $request): JsonResponse
    {
        $request->validate(['source_ids' => 'required|array|min:1', 'source_ids.*' => 'integer|exists:sources,id']);

        return response()->json(['url' => $this->partnerUrl($request->input('source_ids'))]);
    }

    // ─── Calculs ─────────────────────────────────────────────────────────────

    /**
     * Maintenant ; en local seulement, ?at= le fige (état « charge » des captures : un jour chargé de la copie de la base,
     * revues N1, O1 de la finition 1). Jamais lu en production.
     */
    private function now(Request $request): CarbonImmutable
    {
        return app()->isLocal() && $request->filled('at') ? CarbonImmutable::parse($request->input('at'))->utc() : CarbonImmutable::now();
    }

    private function partnerUrl(array $ids): string
    {
        $ids = array_map('intval', $ids);
        sort($ids);
        $param = implode(',', $ids);

        return url("/partners/{$param}/".PartnerStatsController::generateHash($param));
    }

    /** Dernier paiement versé à l'une des sources d'un partenaire, et reverse de toutes ses sources depuis (revue A4) */
    private function partnerSince(array $ids, array $payments): array
    {
        // source_id : la source payée, nommée quand ce n'est pas celle de la fiche (revue D6, finition 2)
        $pay = collect($ids)->map(fn ($id) => isset($payments[$id]) ? [...$payments[$id], 'source_id' => $id] : null)->filter()->sortByDesc('at')->first();
        $since = $pay ? (float) Call::query()->whereIn('source_id', $ids)
            ->where('called_at', '>', CarbonImmutable::parse($pay['at']))->sum('payout_source') : null;

        return ['last_payment' => $pay, 'reverse_since_payment' => $since];
    }

    /** Nom du partenaire (nom sans chiffre final) s'il regroupe au moins deux sources, sinon null */
    private function partnerOf(string $name, $sources): ?string
    {
        $base = trim(preg_replace('/\s*\d+$/', '', $name));
        if ($base === '') {
            return null;
        }
        $n = $sources->filter(fn ($s) => trim(preg_replace('/\s*\d+$/', '', $s->name)) === $base)->count();

        return $n > 1 ? $base : null;
    }

    /**
     * Reverse par source : les 168 h jusqu'à il y a 50 min (cur) et les 168 h d'avant (prev). Les appels des 45 dernières
     * minutes n'ont pas encore de reverse (app:compute-source-payouts, toutes les 5 min, réponse S1) : sans ce décalage, la
     * fenêtre en cours perdrait jusqu'à 50 min d'appels face à une fenêtre d'avant complète (revue A7, finition 1).
     */
    private function reverseWindows(CarbonImmutable $now, ?int $sourceId = null): array
    {
        $now = $now->subMinutes(50);
        $w1 = $now->subDays(7);
        $w0 = $now->subDays(14);
        $q = DB::table('calls')->whereNotNull('source_id')->where('called_at', '>=', $w0)->where('called_at', '<=', $now)
            ->when($sourceId, fn ($q) => $q->where('source_id', $sourceId))
            ->selectRaw('source_id, SUM(CASE WHEN called_at >= ? THEN COALESCE(payout_source, 0) ELSE 0 END) cur, SUM(CASE WHEN called_at < ? THEN COALESCE(payout_source, 0) ELSE 0 END) prev, SUM(called_at >= ?) n, COUNT(CASE WHEN called_at >= ? THEN payout_source END) nv', [$w1, $w1, $w1, $w1])
            ->groupBy('source_id');

        // unvalued : reverse nul sur la fenêtre alors que des appels n'ont aucun reverse calculé (payout_source NULL : aucun reverse
        // fixé ; sur la copie au 19/10, les seuls appels valorisés de ces sources le sont à 0). La page écrit « — », pas « 0 € », qui se lirait « rien
        // gagné » (règle S4 : NULL s'affiche —, revue O1, finition 3). 118500 : 330 appels sur 14 jours, 25 valorisés.
        return Call::excludeTests($q)->get()->mapWithKeys(fn ($r) => [$r->source_id => ['cur' => round((float) $r->cur, 2), 'prev' => round((float) $r->prev, 2), 'unvalued' => (int) $r->nv < (int) $r->n && round((float) $r->cur, 2) == 0]])->all();
    }

    /**
     * Dernier appel par source. Les 30 derniers jours en une requête (index called_at). Une source sans appel récent garde
     * le même dernier appel tant qu'elle n'en reçoit pas d'autre (et un nouvel appel tombe dans les 30 jours) : sa date est
     * gardée un jour. Elle se cherche d'abord en remontant l'index called_at (rapide pour une source qui a beaucoup
     * d'appels, borné à 0,3 s), sinon par l'index source_id (rapide pour une source qui en a peu).
     */
    private function lastCalls(array $ids, CarbonImmutable $now): array
    {
        $since = $now->subDays(30);
        // Borné à maintenant : avec ?at= (état « charge »), pas d'appel postérieur au maintenant figé (revue O3, finition 2)
        $recent = Call::excludeTests(DB::table('calls')->where('called_at', '>=', $since)->where('called_at', '<=', $now)->whereIn('source_id', $ids)
            ->selectRaw('source_id, MAX(called_at) m')->groupBy('source_id'))->pluck('m', 'source_id')->all();
        $test = Call::excludeTests(DB::table('calls'))->toRawSql();
        $notTest = str_contains($test, 'is_test') ? ' AND is_test = 0' : '';
        $out = [];
        foreach ($ids as $id) {
            $m = $recent[$id] ?? Cache::remember("sources:last-call:{$id}:{$since->toDateString()}", 86400, function () use ($id, $since, $notTest) {
                try {
                    $r = DB::selectOne("SELECT /*+ MAX_EXECUTION_TIME(300) */ called_at m FROM calls WHERE source_id = ? AND called_at < ?{$notTest} ORDER BY called_at DESC LIMIT 1", [$id, $since]);
                    if ($r) {
                        return $r->m;
                    }
                } catch (\Throwable) {
                    // trop long : la source a peu d'appels, l'index source_id est plus court
                }

                return DB::selectOne("SELECT MAX(called_at) m FROM calls FORCE INDEX (calls_source_id_foreign) WHERE source_id = ? AND called_at < ?{$notTest}", [$id, $since])?->m;
            });
            $out[$id] = $m ? CarbonImmutable::parse($m, 'UTC')->toIso8601ZuluString() : null;
        }

        return $out;
    }

    /**
     * Numéros que chaque source détient en ce moment, par Provider · Company : source_id = S et fin réelle dans le futur.
     * Maintenant figé (?at=, local seulement, état « charge ») : phonenumbers ne garde que la dernière attribution, un numéro
     * attribué après l'instant figé y était compté (Interne : 4 numéros TelOn attribués le 19/10 de 20:21 à 21:22 comptaient
     * à 20:00) ; le journal des attributions (start_at <= instant < end_at) donne ce que chaque source détenait alors
     * (revue O4, finition 3).
     */
    private function held(CarbonImmutable $now, bool $frozen, ?int $sourceId = null)
    {
        $q = $frozen
            ? DB::table('assignment_history')->where('start_at', '<=', $now)->where('end_at', '>', $now)
            : DB::table('phonenumbers')->whereNull('deleted_at')->where('real_expires_at', '>', $now);

        return $q->whereNotNull('source_id')->when($sourceId, fn ($q) => $q->where('source_id', $sourceId))
            ->selectRaw('source_id, provider_id, company_id, COUNT(*) n')->groupBy('source_id', 'provider_id', 'company_id');
    }

    /**
     * Numéros libres (règle de l'API d'attribution, réponse S7 de voxnode118) : numéro d'un Provider · Company de la source,
     * libre (source_id NULL), enregistré sur le SIP, non supprimé, sans suppression prévue ; source « Seulement ses numéros
     * dédiés » : only_source_id = la source, sinon only_source_id NULL. Par source (ids distincts), par source et
     * Provider · Company, et « partagés » : un de ses Provider · Company sert aussi une source d'un autre partenaire
     * (les sources d'un même partenaire partagent leurs numéros par construction ; revue O10).
     */
    private function freeNumbers($sources): array
    {
        $pcs = ProviderCompany::all(['id', 'provider_id', 'company_id'])->keyBy('id');
        $nums = $this->attributable()->get(['id', 'provider_id', 'company_id', 'only_source_id']);
        $byKey = $nums->groupBy(fn ($n) => "{$n->provider_id}-{$n->company_id}");
        $usage = [];
        foreach ($sources as $s) {
            foreach ($s->sourceProviderCompanies as $spc) {
                $usage[$spc->providers_companies_id][$s->id] = $s->name;
            }
        }
        $family = fn ($name) => $this->partnerOf($name, $sources) ?? "#{$name}";
        $bySource = $byPc = $shared = [];
        foreach ($sources as $s) {
            $bySource[$s->id] = [];
            $shared[$s->id] = [];
            foreach ($s->sourceProviderCompanies as $spc) {
                $pc = $pcs[$spc->providers_companies_id] ?? null;
                if (! $pc) {
                    continue;
                }
                $ids = ($byKey["{$pc->provider_id}-{$pc->company_id}"] ?? collect())
                    ->filter(fn ($n) => $s->only_dedicated_phonenumber ? (int) $n->only_source_id === $s->id : $n->only_source_id === null)
                    ->pluck('id')->all();
                $byPc[$s->id][$pc->id] = $ids;
                $bySource[$s->id] = array_merge($bySource[$s->id], $ids);
                // Partagés : seulement là où la source a des libres à partager (TelOn : 0 libre ; revue A6, finition 1)
                if (! $ids) {
                    continue;
                }
                foreach ($usage[$pc->id] ?? [] as $oid => $oname) {
                    if ($oid !== $s->id && $family($oname) !== $family($s->name)) {
                        // Nommé par son partenaire (« Test » pour Test, Test 2, Test 3), sinon par la source (revue O5)
                        $shared[$s->id][$family($oname)] = $this->partnerOf($oname, $sources) ?? $oname;
                    }
                }
            }
            $bySource[$s->id] = array_values(array_unique($bySource[$s->id]));
            $shared[$s->id] = array_values($shared[$s->id]);
            sort($shared[$s->id]);
        }

        return ['bySource' => $bySource, 'byPc' => $byPc, 'shared' => $shared];
    }

    /**
     * Numéros que l'API d'attribution peut donner (réponse S7 de voxnode118) : libres (source_id NULL), enregistrés sur le SIP,
     * non supprimés, sans suppression prévue, hors TelOn (ignoré par l'API tant que notre serveur ne peut pas prendre l'appel ;
     * revue O2 du tour 3). Une seule requête de base pour la liste, la fiche et le formulaire.
     */
    private function attributable()
    {
        $telon = Provider::where('driver', Phonenumber::SELFHOSTED_DRIVER)->pluck('id')->all();

        return DB::table('phonenumbers')->whereNull('deleted_at')->where('will_be_deleted', 0)->whereNull('source_id')->where('sip_registered', 1)
            ->when($telon, fn ($q) => $q->whereNotIn('provider_id', $telon));
    }

    /**
     * Durées par défaut de l'API d'attribution. En cas d'échec : valeurs inconnues (null), jamais un chiffre inventé ;
     * une réponse réussie est gardée une heure, un échec 60 s.
     */
    private function assignmentDefaults(): array
    {
        $cached = Cache::get('assignment_defaults_v2');
        if ($cached) {
            return $cached;
        }
        try {
            $r = Http::timeout(3)->get('http://api.118.ae/api/assignment-defaults');
            if ($r->successful() && $r->json('display_duration_minutes')) {
                $v = ['display' => (int) $r->json('display_duration_minutes'), 'real' => (int) $r->json('real_duration_minutes')];
                Cache::put('assignment_defaults_v2', $v, 3600);

                return $v;
            }
        } catch (\Throwable $e) {
            Log::warning('Durées par défaut indisponibles : '.$e->getMessage());
        }
        // Échec gardé 60 s : sans cela, chaque chargement de Sources attend le délai de 3 s tant que l'API est tombée
        $v = ['display' => null, 'real' => null];
        Cache::put('assignment_defaults_v2', $v, 60);

        return $v;
    }

    // ─── Répartition ─────────────────────────────────────────────────────────

    private const SPLIT_WITH = ['sourceProviderCompanies.providerCompany.provider', 'sourceProviderCompanies.providerCompany.company'];

    private const SPLIT_RULES = [
        'associations.*.providers_companies_id' => 'required|distinct|exists:providers_companies,id',
        'associations.*.weight' => 'required|integer|min:1',
        'associations.*.payout' => 'nullable|numeric',
    ];

    private const SPLIT_MESSAGES = [
        'associations.present' => 'Répartition : liste des Provider · Company manquante.',
        'associations.*.providers_companies_id.exists' => 'Ce Provider · Company n\'existe plus.',
        'associations.*.providers_companies_id.distinct' => 'Ce Provider · Company est déjà dans la répartition.',
        'associations.*.providers_companies_id.required' => 'Choisir un Provider · Company.',
        'associations.*.weight.required' => 'Poids : un nombre entier, 1 au moins.',
        'associations.*.weight.integer' => 'Poids : un nombre entier, 1 au moins.',
        'associations.*.weight.min' => 'Poids : 1 au moins.',
        'associations.*.payout.numeric' => 'Tarif CA : un montant par heure, par exemple 12,50.',
    ];

    /**
     * Répartition d'une source, une ligne par Provider · Company (le plus lourd d'abord) : noms et couleurs du Provider et de
     * la company, poids, part, tarif CA (€/h, réponse S10), libres (règle S7, freeNumbers), attribués à la source en ce moment
     * (held), « partagés avec » : sources d'un autre partenaire qui utilisent le même Provider · Company (revue N3).
     */
    private function splitOf(Source $source, $all, array $free, $held): array
    {
        $assigned = $held->where('source_id', $source->id)->mapWithKeys(fn ($r) => ["{$r->provider_id}-{$r->company_id}" => (int) $r->n]);
        $weights = $source->sourceProviderCompanies->sum('weight');
        $family = fn ($name) => $this->partnerOf($name, $all) ?? "#{$name}";

        return $source->sourceProviderCompanies->filter(fn ($spc) => $spc->providerCompany)->map(function ($spc) use ($source, $all, $free, $weights, $assigned, $family) {
            $pc = $spc->providerCompany;

            return [
                'id' => $spc->id,
                'pc_id' => $pc->id,
                'label' => "{$pc->provider->name} · {$pc->company->name}",
                'provider' => ['name' => $pc->provider->name, 'color' => $pc->provider->color],
                'company' => ['name' => $pc->company->name, 'color' => $pc->company->color],
                'weight' => (int) $spc->weight,
                'share' => $weights ? $spc->weight / $weights * 100 : null,
                // Tarif CA (€/h), pas un reverse (réponse S10) : fixé pour ce couple, sinon celui du Provider · Company
                'ca_rate' => $spc->payout !== null ? (float) $spc->payout : null,
                'ca_rate_pc' => $pc->payout !== null ? (float) $pc->payout : null,
                'free' => count($free['byPc'][$source->id][$pc->id] ?? []),
                // TelOn : jamais attribué par l'API pour l'instant (réponse S7), ses libres valent 0 (revue O2 du tour 3)
                'telon' => $pc->provider->driver === Phonenumber::SELFHOSTED_DRIVER,
                'shared_with' => $all->filter(fn ($o) => $family($o->name) !== $family($source->name) && $o->sourceProviderCompanies->contains('providers_companies_id', $pc->id))
                    ->map(fn ($o) => $this->partnerOf($o->name, $all) ?? $o->name)->unique()->sort()->values(),
                'assigned' => $assigned["{$pc->provider_id}-{$pc->company_id}"] ?? 0,
            ];
        })->sortByDesc('weight')->values()->all();
    }

    /**
     * Tous les Provider · Company, pour l'ajout dans l'éditeur de répartition : noms, couleurs, tarif CA, libres (règle S7) sans
     * numéro dédié (free) et dédiés à chaque source (dedicated : { source_id: n }, pour une source « Seulement ses numéros dédiés »).
     */
    private function pcCatalog(): array
    {
        $counts = $this->attributable()->selectRaw('provider_id, company_id, only_source_id, COUNT(*) n')
            ->groupBy('provider_id', 'company_id', 'only_source_id')->get()->groupBy(fn ($r) => "{$r->provider_id}-{$r->company_id}");

        return ProviderCompany::with(['provider', 'company'])->get()->filter(fn ($pc) => $pc->provider && $pc->company)->map(function ($pc) use ($counts) {
            $c = $counts["{$pc->provider_id}-{$pc->company_id}"] ?? collect();

            return [
                'id' => $pc->id,
                'label' => "{$pc->provider->name} · {$pc->company->name}",
                'provider' => ['name' => $pc->provider->name, 'color' => $pc->provider->color],
                'company' => ['name' => $pc->company->name, 'color' => $pc->company->color],
                'payout' => $pc->payout !== null ? (float) $pc->payout : null,
                'free' => (int) $c->whereNull('only_source_id')->sum('n'),
                'dedicated' => $c->whereNotNull('only_source_id')->mapWithKeys(fn ($r) => [$r->only_source_id => (int) $r->n])->all() ?: (object) [],
                'telon' => $pc->provider->driver === Phonenumber::SELFHOSTED_DRIVER,
            ];
        })->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    // ─── Formulaire ──────────────────────────────────────────────────────────

    private function formProps(?Source $source): array
    {
        $all = Source::with('sourceProviderCompanies')->get();
        // Libres, même règle que la fiche (freeNumbers) : sans dédiés (free) et dédiés à cette source (free_dedicated, si
        // « Seulement ses numéros dédiés » est coché dans le formulaire)
        $free = $this->attributable()
            ->selectRaw('provider_id, company_id, SUM(only_source_id IS NULL) n, SUM(only_source_id = ?) d', [$source?->id ?? 0])
            ->groupBy('provider_id', 'company_id')->get()
            ->mapWithKeys(fn ($r) => ["{$r->provider_id}-{$r->company_id}" => ['n' => (int) $r->n, 'd' => (int) $r->d]]);
        // « avec … » : partenaires (ou sources seules) d'une autre famille qui utilisent ce Provider · Company, comme la fiche (revue O9)
        $family = fn ($name) => $this->partnerOf($name, $all) ?? "#{$name}";
        $mine = $source ? $family($source->name) : null;
        $users = [];
        foreach ($all as $o) {
            if ($family($o->name) === $mine) {
                continue;
            }
            foreach ($o->sourceProviderCompanies as $spc) {
                $users[$spc->providers_companies_id][$family($o->name)] = $this->partnerOf($o->name, $all) ?? $o->name;
            }
        }

        return [
            'source' => $source ? [
                'id' => $source->id,
                'name' => $source->name,
                'api_key' => $source->api_key,
                'color' => $source->color,
                'fingerprint' => (bool) $source->fingerprint,
                'only_dedicated_phonenumber' => (bool) $source->only_dedicated_phonenumber,
                'max_concurrent_numbers' => $source->max_concurrent_numbers,
                'payout_call' => $source->payout_call,
                'payout_minute' => $source->payout_minute,
                'display_duration_minutes' => $source->display_duration_minutes,
                'real_duration_minutes' => $source->real_duration_minutes,
                'associations' => $source->sourceProviderCompanies()->orderByDesc('weight')->get(['providers_companies_id', 'weight', 'payout'])
                    ->map(fn ($a) => ['providers_companies_id' => $a->providers_companies_id, 'weight' => $a->weight, 'payout' => $a->payout]),
            ] : null,
            'pcs' => ProviderCompany::with(['provider', 'company'])->get()->map(fn ($pc) => [
                'id' => $pc->id,
                'label' => "{$pc->provider->name} · {$pc->company->name}",
                'payout' => $pc->payout,
                'free' => $free["{$pc->provider_id}-{$pc->company_id}"]['n'] ?? 0,
                'free_dedicated' => $free["{$pc->provider_id}-{$pc->company_id}"]['d'] ?? 0,
                'shared' => collect($users[$pc->id] ?? [])->sort()->values(),
                'telon' => $pc->provider->driver === Phonenumber::SELFHOSTED_DRIVER,
            ])->sortBy('label')->values(),
            'defaults' => $this->assignmentDefaults(),
            'names' => $all->pluck('name'),
        ];
    }

    private function validated(Request $request, ?Source $source): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'api_key' => 'required|string|max:255|unique:sources,api_key'.($source ? ",{$source->id}" : ''),
            'fingerprint' => 'boolean',
            'only_dedicated_phonenumber' => 'boolean',
            'color' => 'nullable|string|max:50',
            'max_concurrent_numbers' => 'nullable|integer|min:1',
            'payout_call' => 'nullable|numeric',
            'payout_minute' => 'nullable|numeric',
            'display_duration_minutes' => 'nullable|integer|min:1',
            'real_duration_minutes' => 'nullable|integer|min:1',
            'associations' => 'nullable|array',
        ] + self::SPLIT_RULES, self::SPLIT_MESSAGES + [
            // Messages en français pour tout ce que le formulaire peut envoyer de faux (la langue de l'application est l'anglais)
            'name.required' => 'Nom : obligatoire.',
            'name.max' => 'Nom : 255 caractères au plus.',
            'api_key.required' => 'Clé API : obligatoire.',
            'api_key.max' => 'Clé API : 255 caractères au plus.',
            'max_concurrent_numbers.integer' => 'Numéros simultanés : un nombre entier, 1 au moins.',
            'max_concurrent_numbers.min' => 'Numéros simultanés : un nombre entier, 1 au moins.',
            'payout_call.numeric' => 'Reverse par appel : un montant, par exemple 3 ou 2,50.',
            'payout_minute.numeric' => 'Reverse par minute : un montant, par exemple 0,15.',
            'display_duration_minutes.integer' => 'Durée d\'affichage : un nombre entier de minutes.',
            'display_duration_minutes.min' => 'Durée d\'affichage : 1 minute au moins.',
            'real_duration_minutes.integer' => 'Durée réelle : un nombre entier de minutes.',
            'real_duration_minutes.min' => 'Durée réelle : 1 minute au moins.',
            'api_key.unique' => 'Cette clé API est déjà celle d\'une autre source.',
        ]);
    }

    private function attributes(array $v): array
    {
        return [
            'name' => $v['name'],
            'api_key' => $v['api_key'],
            'fingerprint' => $v['fingerprint'] ?? false,
            'only_dedicated_phonenumber' => $v['only_dedicated_phonenumber'] ?? false,
            'color' => $v['color'] ?? 'cyan',
            'max_concurrent_numbers' => $v['max_concurrent_numbers'] ?? null,
            'payout_call' => $v['payout_call'] ?? null,
            'payout_minute' => $v['payout_minute'] ?? null,
            'display_duration_minutes' => $v['display_duration_minutes'] ?? null,
            'real_duration_minutes' => $v['real_duration_minutes'] ?? null,
        ];
    }

    private function saveAssociations(Source $source, array $associations): void
    {
        foreach ($associations as $a) {
            SourceProviderCompany::create([
                'source_id' => $source->id,
                'providers_companies_id' => $a['providers_companies_id'],
                'weight' => $a['weight'],
                'payout' => $a['payout'] ?? null,
            ]);
        }
    }
}
