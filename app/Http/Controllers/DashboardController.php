<?php

namespace App\Http\Controllers;

use App\Helpers\CarrierHelper;
use App\Models\Call;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    // « % 30mn » : appels d'au moins 29 min 45 s de durée totale
    private const LONG_CALL = 1785;

    // Le CA et le reverse d'un appel sont calculés à partir de 45 min après lui (voxnode118 V3) : une période qui contient
    // aujourd'hui s'arrête à maintenant − 45 min, tous les chiffres compris (glossaire, « Comparaisons », comme Centres)
    private const AMOUNT_DELAY_MINUTES = 45;

    /** Fin des chiffres d'une période en cours (heure de Paris). */
    private function cutoff(): \Carbon\Carbon
    {
        return \Carbon\Carbon::now('Europe/Paris')->subMinutes(self::AMOUNT_DELAY_MINUTES);
    }

    /** Début du mois demandé (YYYY-MM), à Paris ; le mois en cours sinon. */
    private function monthStart(Request $request): \Carbon\Carbon
    {
        if ($request->filled('month')) {
            [$year, $month] = explode('-', $request->month);

            return \Carbon\Carbon::createFromDate((int) $year, (int) $month, 1, 'Europe/Paris')->startOfMonth();
        }

        return \Carbon\Carbon::now('Europe/Paris')->startOfMonth();
    }

    /**
     * Bornes UTC d'un mois de Paris et de sa période comparée : le mois précédent au même rang de jour (borné à sa fin) ;
     * si le mois contient aujourd'hui, les deux s'arrêtent à maintenant − 45 min, au même jour et à la même heure.
     * Une seule règle pour Jour par jour, Par company, Marques et Qualité.
     *
     * @return array{0: array, 1: array, 2: ?\Carbon\Carbon} [mois, mois précédent, coupe (null pour un mois passé)]
     */
    private function monthWindows(\Carbon\Carbon $start): array
    {
        $cut = $this->cutoff();
        $end = $start->copy()->endOfMonth();
        $current = $cut->between($start, $end);
        $prevStart = $start->copy()->subMonthNoOverflow()->startOfMonth();
        if ($current) {
            $prevEnd = $prevStart->copy()->day(min($cut->day, $prevStart->daysInMonth))->setTime($cut->hour, $cut->minute, $cut->second);
        } else {
            $prevEnd = $prevStart->copy()->day(min($start->daysInMonth, $prevStart->daysInMonth))->endOfDay();
        }
        $curEnd = $current ? $cut : $end->copy()->min(\Carbon\Carbon::now('Europe/Paris'));

        return [
            [$start->copy()->utc(), $curEnd->copy()->utc()],
            [$prevStart->copy()->utc(), $prevEnd->copy()->utc()],
            $current ? $cut : null,
        ];
    }

    /**
     * Filtre Centre : par le nom de l'agent (config/callcenters.php, comme centerLabel), jamais par calls.callcenter_id (périmé).
     * Valeurs : clés de la config (madagascar, lamia, maroc). Noms exacts d'un centre, puis préfixes ; un préfixe ne prend pas
     * les noms exacts ni les préfixes plus longs d'un autre centre.
     */
    public static function applyCenters($query, array $keys, string $col = 'calls.agent_name')
    {
        $conf = collect(config('callcenters'))->reject(fn ($c) => !empty($c['optional']));
        $query->where(function ($q) use ($conf, $keys, $col) {
            $q->whereRaw('1 = 0');
            foreach ($keys as $key) {
                $c = $conf->get($key);
                if (!$c) {
                    continue;
                }
                $others = $conf->except($key);
                $otherAgents = $others->flatMap(fn ($o) => $o['agents'] ?? [])->values()->all();
                if (!empty($c['agents'])) {
                    $q->orWhereIn($col, $c['agents']);
                }
                foreach ($c['prefixes'] ?? [] as $prefix) {
                    $longer = $others->flatMap(fn ($o) => $o['prefixes'] ?? [])->filter(fn ($p) => strlen($p) > strlen($prefix) && str_starts_with($p, $prefix))->values()->all();
                    $q->orWhere(function ($w) use ($col, $prefix, $longer, $otherAgents) {
                        $w->where($col, 'like', addcslashes($prefix, '%_\\') . '%');
                        if ($otherAgents) {
                            $w->whereNotIn($col, $otherAgents);
                        }
                        foreach ($longer as $p) {
                            $w->where($col, 'not like', addcslashes($p, '%_\\') . '%');
                        }
                    });
                }
            }
        });

        return $query;
    }

    /**
     * Hero KPIs avec comparaisons multiples (hier + même jour semaine dernière)
     */
    public function stats(Request $request): JsonResponse
    {
        $period = $request->input('period', 'today');
        $now = now();

        // Définir les périodes selon la sélection
        if ($period === 'today') {
            // Aujourd'hui jusqu'à maintenant
            $currentStart = today()->startOfDay();
            $currentEnd = $now;

            // Hier à la même heure
            $comp1Start = today()->subDay()->startOfDay();
            $comp1End = today()->subDay()->setTime($now->hour, $now->minute, $now->second);
            $comp1Label = 'yesterday';

            // S-1 à la même heure
            $comp2Start = today()->subWeek()->startOfDay();
            $comp2End = today()->subWeek()->setTime($now->hour, $now->minute, $now->second);
            $comp2Label = 'last_week';
        } elseif ($period === 'this_week') {
            // Cette semaine depuis le début jusqu'à maintenant
            $currentStart = now()->startOfWeek();
            $currentEnd = $now;

            // Même nombre de jours la semaine dernière
            $daysIntoWeek = $now->dayOfWeek; // 0 = dimanche, 1 = lundi, etc.
            $comp1Start = now()->subWeek()->startOfWeek();
            $comp1End = now()->subWeek()->startOfWeek()->addDays($daysIntoWeek)->setTime($now->hour, $now->minute, $now->second);
            $comp1Label = 'last_week';

            // 2 semaines avant (même durée)
            $comp2Start = now()->subWeeks(2)->startOfWeek();
            $comp2End = now()->subWeeks(2)->startOfWeek()->addDays($daysIntoWeek)->setTime($now->hour, $now->minute, $now->second);
            $comp2Label = 'two_weeks_ago';
        } else { // this_month
            // Ce mois depuis le début jusqu'à maintenant
            $currentStart = now()->startOfMonth();
            $currentEnd = $now;

            // Même nombre de jours du mois précédent
            $dayOfMonth = $now->day;
            $comp1Start = now()->subMonth()->startOfMonth();
            $comp1End = now()->subMonth()->startOfMonth()->addDays($dayOfMonth - 1)->endOfDay();
            $comp1Label = 'last_month';

            // Mois d'avant (même durée)
            $comp2Start = now()->subMonths(2)->startOfMonth();
            $comp2End = now()->subMonths(2)->startOfMonth()->addDays($dayOfMonth - 1)->endOfDay();
            $comp2Label = 'two_months_ago';
        }

        // Période actuelle
        $current = Call::whereBetween('called_at', [$currentStart, $currentEnd])
            ->selectRaw('
                COUNT(*) as calls,
                COALESCE(SUM(payout), 0) as ca,
                COALESCE(SUM(payout_source), 0) as reverse,
                COALESCE(SUM(COALESCE(payout, 0) - COALESCE(payout_source, 0)), 0) as benefice,
                COALESCE(SUM(total_duration), 0) as total_duration,
                COALESCE(AVG(total_duration), 0) as avg_duration
            ')
            ->first();

        // Comparaison 1
        $comp1 = Call::whereBetween('called_at', [$comp1Start, $comp1End])
            ->selectRaw('
                COUNT(*) as calls,
                COALESCE(SUM(payout), 0) as ca,
                COALESCE(SUM(payout_source), 0) as reverse,
                COALESCE(SUM(COALESCE(payout, 0) - COALESCE(payout_source, 0)), 0) as benefice,
                COALESCE(SUM(total_duration), 0) as total_duration,
                COALESCE(AVG(total_duration), 0) as avg_duration
            ')
            ->first();

        // Comparaison 2
        $comp2 = Call::whereBetween('called_at', [$comp2Start, $comp2End])
            ->selectRaw('
                COUNT(*) as calls,
                COALESCE(SUM(payout), 0) as ca,
                COALESCE(SUM(payout_source), 0) as reverse,
                COALESCE(SUM(COALESCE(payout, 0) - COALESCE(payout_source, 0)), 0) as benefice,
                COALESCE(SUM(total_duration), 0) as total_duration,
                COALESCE(AVG(total_duration), 0) as avg_duration
            ')
            ->first();

        return response()->json([
            'current' => [
                'calls' => (int) $current->calls,
                'ca' => round((float) $current->ca, 2),
                'reverse' => round((float) $current->reverse, 2),
                'benefice' => round((float) $current->benefice, 2),
                'total_duration' => round((float) $current->total_duration),
                'avg_duration' => round((float) $current->avg_duration),
            ],
            $comp1Label => [
                'calls' => (int) $comp1->calls,
                'ca' => round((float) $comp1->ca, 2),
                'reverse' => round((float) $comp1->reverse, 2),
                'benefice' => round((float) $comp1->benefice, 2),
                'total_duration' => round((float) $comp1->total_duration),
                'avg_duration' => round((float) $comp1->avg_duration),
            ],
            $comp2Label => [
                'calls' => (int) $comp2->calls,
                'ca' => round((float) $comp2->ca, 2),
                'reverse' => round((float) $comp2->reverse, 2),
                'benefice' => round((float) $comp2->benefice, 2),
                'total_duration' => round((float) $comp2->total_duration),
                'avg_duration' => round((float) $comp2->avg_duration),
            ],
        ]);
    }

    /**
     * Qualité audio du mois (mêmes filtres que le tableau jour par jour), toujours affichée sous le tableau.
     *
     * calls.audio_quality : score MOS 1-5 estimé par le softphone agent, NULL si l'appel n'a pas été mesuré.
     * Plateforme : selfhosted = notre serveur, NULL ou voxnode = Voxnode.
     * Mesurables = appels où un agent a été en ligne au moins 5 s (ce que mesure le softphone).
     * Dégradé = score < 3,1. Cause d'un appel dégradé : détail réseau de call_quality.
     */
    public function audioQualityReport(Request $request): JsonResponse
    {
        // Mois de Paris jusqu'à maintenant (la qualité ne dépend pas du calcul des montants : pas de coupe à − 45 min) ;
        // comparé au mois précédent au même rang de jour et à la même heure (même règle que le Dashboard)
        $start = $this->monthStart($request);
        $now = \Carbon\Carbon::now('Europe/Paris');
        $end = $start->copy()->endOfMonth()->min($now);
        $range = [$start->copy()->utc(), $end->copy()->utc()];
        $prevStart = $start->copy()->subMonthNoOverflow()->startOfMonth();
        $prevEnd = $now->between($start, $start->copy()->endOfMonth())
            ? $prevStart->copy()->day(min($now->day, $prevStart->daysInMonth))->setTime($now->hour, $now->minute, $now->second)
            : $prevStart->copy()->day(min($start->daysInMonth, $prevStart->daysInMonth))->endOfDay();
        $prevRange = [$prevStart->copy()->utc(), $prevEnd->copy()->utc()];

        // Requête de base : appels du mois avec les filtres de la page
        $base = fn () => $this->filterCalls($request, Call::query())->whereBetween('calls.called_at', $range);
        $platform = "CASE WHEN calls.platform = 'selfhosted' THEN 'selfhosted' ELSE 'voxnode' END";

        $eligible = $base()->where('calls.duration_agent', '>=', 5)
            ->selectRaw("$platform AS quality_platform, COUNT(*) AS n")
            ->groupByRaw($platform)
            ->pluck('n', 'quality_platform');

        // Répartition en 5 niveaux (barème : excellent ≥ 4,3 ; très bon ≥ 4,0 ; correct ≥ 3,6 ; médiocre ≥ 3,1 ; mauvais)
        $measured = $base()->whereNotNull('calls.audio_quality')
            ->selectRaw("
                $platform AS quality_platform,
                COUNT(*) AS measured,
                SUM(calls.audio_quality) AS total,
                SUM(calls.audio_quality >= 4.3) AS excellent,
                SUM(calls.audio_quality >= 4.0 AND calls.audio_quality < 4.3) AS very_good,
                SUM(calls.audio_quality >= 3.6 AND calls.audio_quality < 4.0) AS fair,
                SUM(calls.audio_quality >= 3.1 AND calls.audio_quality < 3.6) AS poor,
                SUM(calls.audio_quality < 3.1) AS bad
            ")
            ->groupByRaw($platform)
            ->get()
            ->keyBy('quality_platform');

        $platforms = [];
        foreach (['voxnode', 'selfhosted'] as $key) {
            $r = $measured->get($key);
            $n = (int) ($r->measured ?? 0);
            $platforms[$key] = [
                'eligible' => (int) ($eligible[$key] ?? 0),
                'measured' => $n,
                'mos' => $n ? round($r->total / $n, 2) : null,
                // Somme des scores : pour recalculer la moyenne de l'ensemble
                'sum' => (float) ($r->total ?? 0),
                'levels' => [
                    'excellent' => (int) ($r->excellent ?? 0),
                    'very_good' => (int) ($r->very_good ?? 0),
                    'fair' => (int) ($r->fair ?? 0),
                    'poor' => (int) ($r->poor ?? 0),
                    'bad' => (int) ($r->bad ?? 0),
                ],
            ];
        }

        // Mois précédent : score moyen et appels dégradés par plateforme, pour l'écart
        $prev = $this->filterCalls($request, Call::query())->whereBetween('calls.called_at', $prevRange)
            ->whereNotNull('calls.audio_quality')
            ->selectRaw("$platform AS quality_platform, COUNT(*) AS measured, SUM(calls.audio_quality) AS total, SUM(calls.audio_quality < 3.1) AS bad")
            ->groupByRaw($platform)
            ->get()
            ->keyBy('quality_platform');
        foreach (['voxnode', 'selfhosted'] as $key) {
            $r = $prev->get($key);
            $platforms[$key]['prev'] = ['measured' => (int) ($r->measured ?? 0), 'sum' => (float) ($r->total ?? 0), 'bad' => (int) ($r->bad ?? 0)];
        }

        // Derniers appels dégradés, avec leur détail réseau
        $degraded = $base()->where('calls.audio_quality', '<', 3.1)
            ->leftJoin('call_quality', 'call_quality.call_id', '=', 'calls.id')
            ->orderByDesc('calls.called_at')
            ->limit(10)
            ->get([
                'calls.id', 'calls.called_at', 'calls.agent_name', 'calls.brand_name', 'calls.audio_quality',
                \DB::raw("$platform AS quality_platform"),
                'call_quality.loss_pct', 'call_quality.jitter_max_ms', 'call_quality.rtt_avg_ms',
            ])
            ->map(fn ($c) => [
                'id' => $c->id,
                'called_at' => $c->called_at,
                'agent' => $c->agent_name,
                'center' => $this->centerLabel($c->agent_name),
                'brand' => $c->brand_name,
                'platform' => $c->quality_platform,
                'mos' => (float) $c->audio_quality,
                'loss_pct' => $c->loss_pct !== null ? (float) $c->loss_pct : null,
                'jitter_ms' => $c->jitter_max_ms !== null ? (int) $c->jitter_max_ms : null,
                'rtt_ms' => $c->rtt_avg_ms !== null ? (int) $c->rtt_avg_ms : null,
            ]);

        // Agents avec le plus d'appels dégradés (rapportés à leurs appels mesurés)
        $agents = $base()->whereNotNull('calls.audio_quality')->whereNotNull('calls.agent_name')
            ->selectRaw('calls.agent_name AS agent, COUNT(*) AS measured, SUM(calls.audio_quality) AS total, SUM(calls.audio_quality < 3.1) AS degraded')
            ->groupBy('calls.agent_name')
            ->havingRaw('degraded > 0')
            // Ex aequo : la plus forte part de dégradés, puis le nom (sinon l'ordre de la base décide)
            ->orderByDesc('degraded')
            ->orderByRaw('degraded / measured DESC')
            ->orderBy('agent')
            ->limit(5)
            ->get()
            ->map(fn ($a) => [
                'agent' => $a->agent,
                'center' => $this->centerLabel($a->agent),
                'measured' => (int) $a->measured,
                // Score moyen de l'agent sur ses appels mesurés (2 décimales, comme Par plateforme)
                'mos' => $a->measured ? round($a->total / $a->measured, 2) : null,
                'degraded' => (int) $a->degraded,
            ]);

        return response()->json([
            'month' => $start->format('Y-m'),
            'prev_month' => $prevStart->format('Y-m'),
            'platforms' => $platforms,
            'degraded_calls' => $degraded,
            'agents' => $agents,
        ]);
    }

    /**
     * Appels dégradés du mois (score < 3,1), mêmes filtres que le tableau, pour la fenêtre de détail :
     * enregistrements, durées, détail réseau. 30 par page.
     * Filtres en plus : platform (voxnode / selfhosted), agent (début du nom), sort (recent / worst).
     */
    public function degradedCalls(Request $request): JsonResponse
    {
        $request->validate([
            'platform' => 'nullable|in:voxnode,selfhosted',
            'agent' => 'nullable|string|max:100',
            'sort' => 'nullable|in:recent,worst',
            'page' => 'nullable|integer|min:1',
        ]);

        if ($request->filled('month')) {
            [$year, $month] = explode('-', $request->month);
            $start = \Carbon\Carbon::createFromDate($year, $month, 1, 'Europe/Paris')->startOfMonth();
        } else {
            $start = now('Europe/Paris')->startOfMonth();
        }
        $end = $start->copy()->endOfMonth()->min(now('Europe/Paris'));

        $query = $this->filterCalls($request, Call::query())
            ->whereBetween('calls.called_at', [$start->copy()->utc(), $end->copy()->utc()])
            ->where('calls.audio_quality', '<', 3.1)
            ->leftJoin('call_quality', 'call_quality.call_id', '=', 'calls.id');

        if ($request->platform === 'selfhosted') {
            $query->where('calls.platform', 'selfhosted');
        } elseif ($request->platform === 'voxnode') {
            $query->where(fn ($q) => $q->whereNull('calls.platform')->orWhere('calls.platform', '!=', 'selfhosted'));
        }
        if ($request->filled('agent')) {
            // Début du nom : « dedi01 » trouve dedi010, dedi014...
            $query->where('calls.agent_name', 'like', addcslashes($request->agent, '%_\\') . '%');
        }
        if ($request->sort === 'worst') {
            $query->orderBy('calls.audio_quality')->orderByDesc('calls.called_at');
        } else {
            $query->orderByDesc('calls.called_at');
        }

        $page = $query->paginate(30, [
            'calls.id', 'calls.called_at', 'calls.caller', 'calls.called', 'calls.brand_name', 'calls.agent_name',
            'calls.platform', 'calls.audio_quality', 'calls.total_duration', 'calls.duration_agent', 'calls.duration_transfer',
            'calls.phone_duration_agent', 'calls.phone_duration_pause', 'calls.who_hangup',
            'calls.record_agent', 'calls.record_transfer',
            'call_quality.packets_received', 'call_quality.packets_lost', 'call_quality.loss_pct',
            'call_quality.jitter_max_ms', 'call_quality.rtt_avg_ms', 'call_quality.rtt_max_ms',
            'call_quality.codec', 'call_quality.samples',
        ]);

        $page->getCollection()->transform(fn ($c) => [
            'id' => $c->id,
            'called_at' => $c->called_at,
            'caller' => $c->caller,
            'called' => $c->called,
            'brand' => $c->brand_name,
            'agent' => $c->agent_name,
            'center' => $this->centerLabel($c->agent_name),
            'platform' => $c->platform === 'selfhosted' ? 'selfhosted' : 'voxnode',
            'mos' => (float) $c->audio_quality,
            'total_s' => (int) $c->total_duration,
            'agent_s' => (int) $c->duration_agent,
            'transfer_s' => (int) $c->duration_transfer,
            'talk_s' => $c->phone_duration_agent !== null ? (int) $c->phone_duration_agent : null,
            'pause_s' => $c->phone_duration_pause !== null ? (int) $c->phone_duration_pause : null,
            'who_hangup' => $c->who_hangup,
            'record_agent' => $c->record_agent ?: null,
            'record_transfer' => $c->record_transfer ?: null,
            'network' => $c->packets_received === null ? null : [
                'packets_received' => (int) $c->packets_received,
                'packets_lost' => (int) $c->packets_lost,
                'loss_pct' => $c->loss_pct !== null ? (float) $c->loss_pct : null,
                'jitter_max_ms' => $c->jitter_max_ms !== null ? (int) $c->jitter_max_ms : null,
                'rtt_avg_ms' => $c->rtt_avg_ms !== null ? (int) $c->rtt_avg_ms : null,
                'rtt_max_ms' => $c->rtt_max_ms !== null ? (int) $c->rtt_max_ms : null,
                'codec' => $c->codec,
                'samples' => (int) $c->samples,
            ],
        ]);

        return response()->json($page);
    }

    /**
     * Centre d'un agent d'après son nom (config/callcenters.php) : noms exacts, puis préfixe le plus long.
     * Les centres optionnels (Madagascar Remote) restent dans leur centre d'origine.
     */
    private function centerLabel(?string $agent): ?string
    {
        if (!$agent) {
            return null;
        }
        $best = null;
        $bestLength = -1;
        foreach (config('callcenters') as $conf) {
            if (!empty($conf['optional'])) {
                continue;
            }
            if (in_array($agent, $conf['agents'] ?? [], true)) {
                return $conf['label'];
            }
            foreach ($conf['prefixes'] ?? [] as $prefix) {
                if (str_starts_with($agent, $prefix) && strlen($prefix) > $bestLength) {
                    [$best, $bestLength] = [$conf['label'], strlen($prefix)];
                }
            }
        }

        return $best;
    }

    /**
     * Filtres de la page (mêmes règles que le tableau jour par jour).
     */
    private function filterCalls(Request $request, $query)
    {
        if ($request->filled('brand_name')) {
            $query->whereIn('calls.brand_name', $this->parseMultiSelect($request->brand_name));
        }
        if ($request->filled('agent_name')) {
            $query->whereIn('calls.agent_name', $this->parseMultiSelect($request->agent_name));
        }
        if ($request->filled('center')) {
            $this->applyCenters($query, $this->parseMultiSelect($request->center));
        }
        if ($request->filled('carrier')) {
            $query->whereIn('calls.carrier', $this->parseMultiSelect($request->carrier));
        }
        // Plateforme : selfhosted = notre serveur ; NULL ou voxnode = Voxnode
        if ($request->filled('platform')) {
            $request->platform === 'selfhosted'
                ? $query->where('calls.platform', 'selfhosted')
                : $query->where(fn ($q) => $q->whereNull('calls.platform')->orWhere('calls.platform', '!=', 'selfhosted'));
        }
        if ($request->filled('provider_id')) {
            $providers = array_map('intval', $this->parseMultiSelect($request->provider_id));
            $query->whereHas('phonenumber', fn ($q) => $q->withTrashed()->whereIn('provider_id', $providers));
        }
        if ($request->filled('company_id')) {
            $companies = array_map('intval', $this->parseMultiSelect($request->company_id));
            $query->whereHas('phonenumber', fn ($q) => $q->withTrashed()->whereIn('company_id', $companies));
        }
        if ($request->filled('source_id')) {
            $sources = array_map('intval', $this->parseMultiSelect($request->source_id));
            $query->where(function ($q) use ($sources) {
                $q->whereIn('calls.source_id', $sources)
                    ->orWhere(fn ($sq) => $sq->whereNull('calls.source_id')
                        ->whereHas('phonenumber', fn ($psq) => $psq->withTrashed()->whereIn('source_id', $sources)));
            });
        }
        if ($request->filled('min_duration') && $request->min_duration == 'true') {
            $query->where('calls.total_duration', '>=', 10);
        }

        return $query;
    }

    /**
     * Parse multi-select filter value
     */
    /** Part des appels d'au moins LONG_CALL secondes, et celle de la période comparée ; écart en points. */
    private function longFields(int $long, int $calls, ?object $prev): array
    {
        $pct = $calls ? round($long / $calls * 100, 1) : null;
        $prevCalls = $prev ? (int) $prev->calls : 0;
        $prevPct = $prevCalls ? round((int) $prev->long_calls / $prevCalls * 100, 1) : null;

        return [
            'long_calls' => $long,
            'long_pct' => $pct,
            'prev_long_pct' => $prevPct,
            // Nombres d'appels longs : la semaine fait le rapport des sommes (pas des parts arrondies)
            'prev_long_calls' => $prev ? (int) $prev->long_calls : null,
            'long_pct_diff' => $pct !== null && $prevPct !== null ? round($pct - $prevPct, 1) : null,
        ];
    }

    /**
     * Durée affichée d'un jour (ou du mois) et sa comparaison, mêmes calculs que total_duration / avg_duration :
     * totale, moyenne sur les appels qui en ont une, valeurs de la période comparée et écarts en %.
     */
    private function displayedFields(int $total, int $calls, ?object $prev): array
    {
        $avg = $calls ? round($total / $calls) : 0;
        $prevTotal = $prev && isset($prev->displayed_total) ? (int) $prev->displayed_total : null;
        $prevAvg = $prev && isset($prev->displayed_calls) ? ((int) $prev->displayed_calls ? round($prev->displayed_total / $prev->displayed_calls) : 0) : null;

        return [
            'displayed_total' => $total,
            'displayed_avg' => $avg,
            'displayed_calls' => $calls,
            'prev_displayed_total' => $prevTotal,
            'prev_displayed_avg' => $prevAvg,
            'prev_displayed_calls' => $prev && isset($prev->displayed_calls) ? (int) $prev->displayed_calls : null,
            'displayed_total_var' => $prevTotal ? round(($total - $prevTotal) / $prevTotal * 100, 1) : null,
            'displayed_avg_var' => $prevAvg ? round(($avg - $prevAvg) / $prevAvg * 100, 1) : null,
        ];
    }

    /** Colonne calls.total_duration_displayed (migration voxnode118) : vérifiée une fois par heure. */
    private function hasDisplayedDuration(): bool
    {
        return Cache::remember('calls:has-total-duration-displayed', 3600, fn () => Schema::hasColumn('calls', 'total_duration_displayed'));
    }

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
     * Graphique avec mois en cours + mois précédent + filtres
     */
    public function chartData(Request $request): JsonResponse
    {
        // Parse month filter (format: YYYY-MM)
        if ($request->filled('month')) {
            [$year, $month] = explode('-', $request->month);
            $currentStart = \Carbon\Carbon::createFromDate($year, $month, 1)->startOfMonth();
            $currentEnd = \Carbon\Carbon::createFromDate($year, $month, 1)->endOfMonth();
            $previousStart = \Carbon\Carbon::createFromDate($year, $month, 1)->subMonth()->startOfMonth();
            $previousEnd = \Carbon\Carbon::createFromDate($year, $month, 1)->subMonth()->endOfMonth();
        } else {
            $currentStart = now()->startOfMonth();
            $currentEnd = now()->endOfMonth();
            $previousStart = now()->subMonth()->startOfMonth();
            $previousEnd = now()->subMonth()->endOfMonth();
        }

        // Fonction pour construire la query avec les filtres
        $applyFilters = function ($query) use ($request) {
            if ($request->filled('brand_name')) {
                $brands = $this->parseMultiSelect($request->brand_name);
                $query->whereIn('brand_name', $brands);
            }

            if ($request->filled('agent_name')) {
                $agents = $this->parseMultiSelect($request->agent_name);
                $query->whereIn('agent_name', $agents);
            }

            if ($request->filled('center')) {
                $this->applyCenters($query, $this->parseMultiSelect($request->center), 'agent_name');
            }

            if ($request->filled('carrier')) {
                $carriers = $this->parseMultiSelect($request->carrier);
                $query->whereIn('carrier', $carriers);
            }
            // Plateforme : selfhosted = notre serveur ; NULL ou voxnode = Voxnode
            if ($request->filled('platform')) {
                $request->platform === 'selfhosted'
                    ? $query->where('platform', 'selfhosted')
                    : $query->where(fn ($q) => $q->whereNull('platform')->orWhere('platform', '!=', 'selfhosted'));
            }

            if ($request->filled('provider_id')) {
                $providers = array_map('intval', $this->parseMultiSelect($request->provider_id));
                $query->whereHas('phonenumber', function ($q) use ($providers) {
                    $q->withTrashed()->whereIn('provider_id', $providers);
                });
            }

            if ($request->filled('company_id')) {
                $companies = array_map('intval', $this->parseMultiSelect($request->company_id));
                $query->whereHas('phonenumber', function ($q) use ($companies) {
                    $q->withTrashed()->whereIn('company_id', $companies);
                });
            }

            if ($request->filled('source_id')) {
                $sources = array_map('intval', $this->parseMultiSelect($request->source_id));
                $query->where(function ($q) use ($sources) {
                    $q->whereIn('source_id', $sources)
                      ->orWhere(function ($sq) use ($sources) {
                          $sq->whereNull('source_id')
                             ->whereHas('phonenumber', function ($psq) use ($sources) {
                                 $psq->withTrashed()->whereIn('source_id', $sources);
                             });
                      });
                });
            }
        };

        // Données mois en cours
        $currentQuery = Call::query();
        $applyFilters($currentQuery);
        $currentData = $currentQuery->whereBetween('called_at', [$currentStart, $currentEnd])
            ->selectRaw('
                DATE(called_at) as date,
                COUNT(*) as calls,
                COALESCE(SUM(payout), 0) as ca,
                COALESCE(SUM(payout_source), 0) as reverse,
                COALESCE(SUM(COALESCE(payout, 0) - COALESCE(payout_source, 0)), 0) as benefice,
                COALESCE(SUM(total_duration), 0) as total_duration,
                COALESCE(AVG(total_duration), 0) as avg_duration
            ')
            ->groupBy('date')
            ->orderBy('date', 'asc')
            ->get()
            ->map(function ($row) {
                return [
                    'date' => $row->date,
                    'calls' => (int) $row->calls,
                    'ca' => round((float) $row->ca, 2),
                    'reverse' => round((float) $row->reverse, 2),
                    'benefice' => round((float) $row->benefice, 2),
                    'total_duration_hours' => round((float) $row->total_duration / 3600, 1),
                    'avg_duration_minutes' => round((float) $row->avg_duration / 60, 1),
                ];
            });

        // Données mois précédent
        $previousQuery = Call::query();
        $applyFilters($previousQuery);
        $previousData = $previousQuery->whereBetween('called_at', [$previousStart, $previousEnd])
            ->selectRaw('
                DATE(called_at) as date,
                COUNT(*) as calls,
                COALESCE(SUM(payout), 0) as ca,
                COALESCE(SUM(payout_source), 0) as reverse,
                COALESCE(SUM(COALESCE(payout, 0) - COALESCE(payout_source, 0)), 0) as benefice,
                COALESCE(SUM(total_duration), 0) as total_duration,
                COALESCE(AVG(total_duration), 0) as avg_duration
            ')
            ->groupBy('date')
            ->orderBy('date', 'asc')
            ->get()
            ->map(function ($row) {
                return [
                    'date' => $row->date,
                    'calls' => (int) $row->calls,
                    'ca' => round((float) $row->ca, 2),
                    'reverse' => round((float) $row->reverse, 2),
                    'benefice' => round((float) $row->benefice, 2),
                    'total_duration_hours' => round((float) $row->total_duration / 3600, 1),
                    'avg_duration_minutes' => round((float) $row->avg_duration / 60, 1),
                ];
            });

        return response()->json([
            'current' => $currentData,
            'previous' => $previousData,
        ]);
    }

    /**
     * Répartition par marques (mois en cours + filtres)
     */
    public function brandDistribution(Request $request): JsonResponse
    {
        // Mêmes appels que Jour par jour : mois de Paris (coupé à maintenant − 45 min s'il est en cours), mêmes filtres,
        // « Appels de 10 s et plus » compris
        [[$start, $end]] = $this->monthWindows($this->monthStart($request));
        $query = $this->filterCalls($request, Call::query());

        // Tous les appels de la période (avec ou sans marque) : base de la part des appels et du texte vide
        $callsTotal = (clone $query)->whereBetween('called_at', [$start, $end])->count();

        // Compter toutes les marques avec au moins un appel (pour le compteur)
        $totalBrandsCount = (clone $query)->whereBetween('called_at', [$start, $end])
            ->whereNotNull('brand_name')
            ->where('brand_name', '!=', '')
            ->distinct('brand_name')
            ->count('brand_name');

        // Ne pas filtrer par brand_name pour le camembert (on veut toutes les marques avec minimum 3 appels)
        $brands = $query->whereBetween('called_at', [$start, $end])
            ->whereNotNull('brand_name')
            ->where('brand_name', '!=', '')
            ->selectRaw('
                brand_name,
                COUNT(*) as calls,
                COALESCE(SUM(payout), 0) as ca,
                COALESCE(SUM(payout_source), 0) as reverse,
                COALESCE(SUM(COALESCE(payout, 0) - COALESCE(payout_source, 0)), 0) as benefice,
                COALESCE(SUM(total_duration), 0) as total_duration,
                COALESCE(AVG(total_duration), 0) as avg_duration
            ')
            ->groupBy('brand_name')
            ->havingRaw('COUNT(*) >= 5')
            ->orderByDesc('benefice')
            ->get()
            ->map(function ($row) {
                $totalSeconds = (int) $row->total_duration;
                $totalHours = floor($totalSeconds / 3600);
                $totalMinutes = floor(($totalSeconds % 3600) / 60);

                return [
                    'name' => $row->brand_name,
                    'calls' => (int) $row->calls,
                    'ca' => round((float) $row->ca, 2),
                    'reverse' => round((float) $row->reverse, 2),
                    'benefice' => round((float) $row->benefice, 2),
                    'total_duration_formatted' => sprintf('%dh%02dm', $totalHours, $totalMinutes),
                    'avg_duration' => round((float) $row->avg_duration),
                ];
            });

        // Fiche de chaque marque (id) : les appels ne gardent que le nom ; un nom porté par plusieurs fiches (Amazon : 3) prend
        // celle dont le numéro est le plus appelé sous ce nom sur la période, à défaut la fiche active de plus petit id
        $names = $brands->pluck('name')->all();
        $byName = DB::table('brands')->whereIn('name', $names)->orderByDesc('enabled')->orderBy('id')->get(['id', 'name', 'phonenumber'])->groupBy('name');
        $dup = $byName->filter(fn ($g) => $g->count() > 1)->keys()->all();
        $topPhone = $dup ? $this->filterCalls($request, Call::query())->whereBetween('called_at', [$start, $end])->whereIn('brand_name', $dup)
            ->whereNotNull('brand_phonenumber')->where('brand_phonenumber', '!=', '')
            ->groupBy('brand_name', 'brand_phonenumber')->selectRaw('brand_name, brand_phonenumber, COUNT(*) AS n')->orderByDesc('n')->get()
            ->unique('brand_name')->pluck('brand_phonenumber', 'brand_name') : collect();
        $brands = $brands->map(function ($b) use ($byName, $topPhone) {
            $g = $byName->get($b['name']);
            $phone = $topPhone[$b['name']] ?? null;
            $hit = ($phone ? $g?->firstWhere('phonenumber', $phone) : null) ?? $g?->first();

            return $b + ['id' => $hit?->id];
        });

        return response()->json([
            'brands' => $brands,
            'total_count' => $totalBrandsCount,
            'calls_total' => $callsTotal,
        ]);
    }

    /**
     * Tableau jour par jour (toujours le mois en cours) avec filtres + comparaisons
     */
    public function dailyBreakdown(Request $request): JsonResponse
    {
        // Mois de Paris ; mois en cours : aujourd'hui et le mois s'arrêtent à maintenant − 45 min (glossaire, « Comparaisons »)
        $start = $this->monthStart($request);
        $end = $start->copy()->endOfMonth();
        [, $prevWindow, $cut] = $this->monthWindows($start);

        // Créer une closure pour appliquer les filtres (réutilisable)
        $applyFilters = function($query) use ($request) {
            if ($request->filled('brand_name')) {
                $brands = $this->parseMultiSelect($request->brand_name);
                $query->whereIn('brand_name', $brands);
            }

            if ($request->filled('agent_name')) {
                $agents = $this->parseMultiSelect($request->agent_name);
                $query->whereIn('agent_name', $agents);
            }

            if ($request->filled('center')) {
                $this->applyCenters($query, $this->parseMultiSelect($request->center), 'agent_name');
            }

            if ($request->filled('carrier')) {
                $carriers = $this->parseMultiSelect($request->carrier);
                $query->whereIn('carrier', $carriers);
            }
            // Plateforme : selfhosted = notre serveur ; NULL ou voxnode = Voxnode
            if ($request->filled('platform')) {
                $request->platform === 'selfhosted'
                    ? $query->where('platform', 'selfhosted')
                    : $query->where(fn ($q) => $q->whereNull('platform')->orWhere('platform', '!=', 'selfhosted'));
            }

            if ($request->filled('provider_id')) {
                $providers = array_map('intval', $this->parseMultiSelect($request->provider_id));
                $query->whereHas('phonenumber', function ($q) use ($providers) {
                    $q->withTrashed()->whereIn('provider_id', $providers);
                });
            }

            if ($request->filled('company_id')) {
                $companies = array_map('intval', $this->parseMultiSelect($request->company_id));
                $query->whereHas('phonenumber', function ($q) use ($companies) {
                    $q->withTrashed()->whereIn('company_id', $companies);
                });
            }

            if ($request->filled('source_id')) {
                $sources = array_map('intval', $this->parseMultiSelect($request->source_id));
                $query->where(function ($q) use ($sources) {
                    $q->whereIn('source_id', $sources)
                      ->orWhere(function ($sq) use ($sources) {
                          $sq->whereNull('source_id')
                             ->whereHas('phonenumber', function ($psq) use ($sources) {
                                 $psq->withTrashed()->whereIn('source_id', $sources);
                             });
                      });
                });
            }

            // Filtre optionnel : appels >= 10 secondes
            if ($request->filled('min_duration') && $request->min_duration == 'true') {
                $query->where('total_duration', '>=', 10);
            }

            return $query;
        };

        $today = \Carbon\Carbon::now('Europe/Paris');
        $now = $this->cutoff();

        // Générer les jours du mois jusqu'à aujourd'hui (pas au-delà)
        $lastDay = $today->lt($end) ? $today : $end;
        $allDays = collect();
        $currentDay = $start->copy();
        while ($currentDay->lte($lastDay)) {
            $allDays->push($currentDay->format('Y-m-d'));
            $currentDay->addDay();
        }

        // Récupérer les données pour chaque jour
        // Durée affichée aux marques partenaires (calls.total_duration_displayed, écrite par l'API stats de voxnode118) :
        // seulement si la colonne existe
        $displayed = $this->hasDisplayedDuration();

        $daily = $allDays->map(function($dateStr) use ($applyFilters, $today, $now, $displayed) {
            // Parser la date en timezone Europe/Paris puis convertir en UTC pour la requête
            $date = \Carbon\Carbon::parse($dateStr, 'Europe/Paris');

            $dayQuery = Call::query();
            $applyFilters($dayQuery);

            // Si c'est aujourd'hui, limiter à maintenant − 45 min (rien si la coupe tombe la veille)
            if ($date->isSameDay($today)) {
                $dayStart = $date->copy()->startOfDay()->utc();
                $dayEnd = $now->copy()->utc();
            } else {
                $dayStart = $date->copy()->startOfDay()->utc();
                $dayEnd = $date->copy()->endOfDay()->utc();
            }

            $data = $dayQuery->whereBetween('called_at', [$dayStart, $dayEnd])
                ->selectRaw('
                    COUNT(*) as calls,
                    COALESCE(SUM(payout), 0) as ca,
                    COALESCE(SUM(payout_source), 0) as reverse,
                    COALESCE(SUM(COALESCE(payout, 0) - COALESCE(payout_source, 0)), 0) as benefice,
                    COALESCE(SUM(total_duration), 0) as total_duration,
                    COALESCE(AVG(total_duration), 0) as avg_duration,
                    COUNT(audio_quality) as quality_calls,
                    COALESCE(SUM(audio_quality), 0) as quality_sum,
                    COALESCE(SUM(audio_quality < 3.1), 0) as quality_degraded,
                    COALESCE(SUM(COALESCE(duration_agent, 0) = 0), 0) as lost_calls,
                    COUNT(CASE WHEN duration_agent > 0 THEN 1 END) as answered,
                    COALESCE(SUM(CASE WHEN duration_agent > 0 AND queue_wait IS NOT NULL THEN LEAST(queue_wait, 1800) END), 0) as wait_sum,
                    COUNT(CASE WHEN duration_agent > 0 AND queue_wait IS NOT NULL THEN 1 END) as wait_n,
                    COALESCE(SUM(total_duration >= ' . self::LONG_CALL . '), 0) as long_calls
                ' . ($displayed ? ',
                    COALESCE(SUM(total_duration_displayed), 0) as displayed_total,
                    COUNT(total_duration_displayed) as displayed_calls
                ' : ''))
                ->first();

            return (object)[
                'date' => $dateStr,
                'calls' => $data ? (int) $data->calls : 0,
                'ca' => $data ? (float) $data->ca : 0,
                'reverse' => $data ? (float) $data->reverse : 0,
                'benefice' => $data ? (float) $data->benefice : 0,
                'total_duration' => $data ? (int) $data->total_duration : 0,
                'avg_duration' => $data ? (float) $data->avg_duration : 0,
                'quality_calls' => $data ? (int) $data->quality_calls : 0,
                'quality_sum' => $data ? (float) $data->quality_sum : 0,
                'quality_degraded' => $data ? (int) $data->quality_degraded : 0,
                // Perdus : le client a raccroché avant qu'un agent décroche
                'lost_calls' => $data ? (int) $data->lost_calls : 0,
                // Attente d'un agent (même mesure que Service : queue_wait, sonnerie comprise, sans l'accueil ni l'attente imposée,
                // plafonnée à 30 min) : décrochés dont elle est mesurée et somme de leurs attentes
                'answered' => $data ? (int) $data->answered : 0,
                'wait_sum' => $data ? (int) $data->wait_sum : 0,
                'wait_n' => $data ? (int) $data->wait_n : 0,
                'long_calls' => $data ? (int) $data->long_calls : 0,
                'displayed_total' => $displayed && $data ? (int) $data->displayed_total : 0,
                'displayed_calls' => $displayed && $data ? (int) $data->displayed_calls : 0,
            ];
        });

        // Données semaine précédente (7 jours avant, mêmes filtres)
        // On récupère pour chaque date du mois actuel, la date -7 jours
        $previousWeekData = [];

        // Pour chaque jour, récupérer les données de 7 jours avant
        foreach ($daily as $dayData) {
            // Parser en timezone Europe/Paris
            $currentDate = \Carbon\Carbon::parse($dayData->date, 'Europe/Paris');
            $previousWeekDate = $currentDate->copy()->subDays(7);

            $prevQuery = Call::query();
            $applyFilters($prevQuery);

            // Si c'est aujourd'hui, comparer jusqu'à la même heure (maintenant − 45 min, 7 jours avant) ; bornes en UTC
            if ($currentDate->isSameDay($today)) {
                $prevQuery->whereBetween('called_at', [
                    $previousWeekDate->copy()->startOfDay()->utc(),
                    $now->copy()->subDays(7)->utc(),
                ]);
            } else {
                $prevQuery->whereBetween('called_at', [
                    $previousWeekDate->copy()->startOfDay()->utc(),
                    $previousWeekDate->copy()->endOfDay()->utc(),
                ]);
            }

            $prevData = $prevQuery->selectRaw('
                COUNT(*) as calls,
                COALESCE(SUM(payout), 0) as ca,
                COALESCE(SUM(payout_source), 0) as reverse,
                COALESCE(SUM(COALESCE(payout, 0) - COALESCE(payout_source, 0)), 0) as benefice,
                COALESCE(SUM(total_duration), 0) as total_duration,
                COALESCE(AVG(total_duration), 0) as avg_duration,
                COALESCE(SUM(COALESCE(duration_agent, 0) = 0), 0) as lost_calls,
                COUNT(CASE WHEN duration_agent > 0 THEN 1 END) as answered,
                COALESCE(SUM(CASE WHEN duration_agent > 0 AND queue_wait IS NOT NULL THEN LEAST(queue_wait, 1800) END), 0) as wait_sum,
                    COUNT(CASE WHEN duration_agent > 0 AND queue_wait IS NOT NULL THEN 1 END) as wait_n,
                COALESCE(SUM(total_duration >= ' . self::LONG_CALL . '), 0) as long_calls
            ' . ($displayed ? ',
                    COALESCE(SUM(total_duration_displayed), 0) as displayed_total,
                    COUNT(total_duration_displayed) as displayed_calls
                ' : ''))->first();

            $previousWeekData[$dayData->date] = $prevData;
        }

        // Appels rejetés (optionnel, plus coûteux) : comptés par jour depuis disabled_calls
        $rejectedByDay = null;
        if ($request->input('with_rejected') == 'true') {
            $rejectedByDay = $this->rejectedCallsByDay($request, $start, $end);
        }

        // Mapper avec comparaisons
        $daily = $daily->map(function ($row) use ($previousWeekData) {
            $currentDate = \Carbon\Carbon::parse($row->date);
            $comparisonDate = $currentDate->copy()->subDays(7);

            // Récupérer les données de 7 jours avant
            $prev = $previousWeekData[$row->date] ?? null;

            $calls = (int) $row->calls;
            $ca = round((float) $row->ca, 2);
            $reverse = round((float) $row->reverse, 2);
            $benefice = round((float) $row->benefice, 2);
            $totalDuration = (int) $row->total_duration;
            $avgDuration = round((float) $row->avg_duration);

            $prevCalls = $prev ? (int) $prev->calls : null;
            $prevCa = $prev ? round((float) $prev->ca, 2) : null;
            $prevReverse = $prev ? round((float) $prev->reverse, 2) : null;
            $prevBenefice = $prev ? round((float) $prev->benefice, 2) : null;
            $prevTotalDuration = $prev ? (int) $prev->total_duration : null;
            $prevAvgDuration = $prev ? round((float) $prev->avg_duration) : null;

            // Calcul des variations
            $callsVar = ($prevCalls && $prevCalls > 0) ? round((($calls - $prevCalls) / $prevCalls) * 100, 1) : null;
            $caVar = ($prevCa && $prevCa > 0) ? round((($ca - $prevCa) / $prevCa) * 100, 1) : null;
            $reverseVar = ($prevReverse && $prevReverse > 0) ? round((($reverse - $prevReverse) / $prevReverse) * 100, 1) : null;
            $beneficeVar = ($prevBenefice && $prevBenefice > 0) ? round((($benefice - $prevBenefice) / $prevBenefice) * 100, 1) : null;
            $totalDurationVar = ($prevTotalDuration && $prevTotalDuration > 0) ? round((($totalDuration - $prevTotalDuration) / $prevTotalDuration) * 100, 1) : null;
            $avgDurationVar = ($prevAvgDuration && $prevAvgDuration > 0) ? round((($avgDuration - $prevAvgDuration) / $prevAvgDuration) * 100, 1) : null;

            // Formater les dates avec jour de la semaine en français
            $dayName = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'][$currentDate->dayOfWeek];

            return [
                'date' => $row->date,
                'date_label' => $dayName . ' ' . $currentDate->format('d/m'),
                'comparison_date' => $comparisonDate->format('Y-m-d'),
                // J-7 tombe le même jour de la semaine que la ligne : la date suffit
                'comparison_label' => 'vs. ' . $comparisonDate->format('d/m'),
                'calls' => $calls,
                'ca' => $ca,
                'reverse' => $reverse,
                'benefice' => $benefice,
                'total_duration' => $totalDuration,
                'avg_duration' => $avgDuration,
                // Qualité audio : appels mesurés, score moyen, appels dégradés (score < 3,1)
                'quality_calls' => $row->quality_calls,
                'quality_sum' => $row->quality_sum,
                'quality_mos' => $row->quality_calls ? round($row->quality_sum / $row->quality_calls, 2) : null,
                'quality_degraded' => $row->quality_degraded,
                'lost_calls' => $row->lost_calls,
                'answered' => $row->answered,
                'wait_sum' => $row->wait_sum,
                'wait_n' => $row->wait_n,
                'prev_lost_calls' => $prev ? (int) $prev->lost_calls : null,
                'prev_answered' => $prev ? (int) $prev->answered : null,
                'prev_wait_sum' => $prev ? (int) $prev->wait_sum : null,
                'prev_wait_n' => $prev ? (int) $prev->wait_n : null,
                // Durée affichée : totale, et moyenne sur les appels qui en ont une ; comparées à J-7 comme les durées
                ...$this->displayedFields($row->displayed_total, $row->displayed_calls, $prev),
                // % 30mn : part des appels d'au moins 29 min 45 s ; écart avec J-7 en points
                ...$this->longFields($row->long_calls, $calls, $prev),
                'prev_calls' => $prevCalls,
                'prev_ca' => $prevCa,
                'prev_reverse' => $prevReverse,
                'prev_benefice' => $prevBenefice,
                'prev_total_duration' => $prevTotalDuration,
                'prev_avg_duration' => $prevAvgDuration,
                'calls_var' => $callsVar,
                'ca_var' => $caVar,
                'reverse_var' => $reverseVar,
                'benefice_var' => $beneficeVar,
                'total_duration_var' => $totalDurationVar,
                'avg_duration_var' => $avgDurationVar,
            ];
        });

        if ($rejectedByDay !== null) {
            $daily = $daily->map(function ($row) use ($rejectedByDay) {
                $row['rejected_calls'] = $rejectedByDay[$row['date']] ?? 0;
                return $row;
            });
        }

        // Calculer les totaux du mois actuel
        $totalCalls = $daily->sum('calls');
        $totalCa = round($daily->sum('ca'), 2);
        $totalReverse = round($daily->sum('reverse'), 2);
        $totalBenefice = round($daily->sum('benefice'), 2);
        $totalDuration = $daily->sum('total_duration');
        // Moyenne de tous les appels du mois (comme le mois précédent), pas la moyenne des moyennes de chaque jour
        $avgDuration = $totalCalls > 0 ? round($totalDuration / $totalCalls) : 0;

        // Mois précédent au même rang de jour (à la même heure si le mois est en cours), bornes en UTC (monthWindows)
        $prevMonthQuery = Call::query();
        $applyFilters($prevMonthQuery);

        $prevMonthData = $prevMonthQuery->whereBetween('called_at', $prevWindow)
            ->selectRaw('
                COUNT(*) as calls,
                COALESCE(SUM(payout), 0) as ca,
                COALESCE(SUM(payout_source), 0) as reverse,
                COALESCE(SUM(COALESCE(payout, 0) - COALESCE(payout_source, 0)), 0) as benefice,
                COALESCE(SUM(total_duration), 0) as total_duration,
                COALESCE(AVG(total_duration), 0) as avg_duration,
                COALESCE(SUM(COALESCE(duration_agent, 0) = 0), 0) as lost_calls,
                COUNT(CASE WHEN duration_agent > 0 THEN 1 END) as answered,
                COALESCE(SUM(CASE WHEN duration_agent > 0 AND queue_wait IS NOT NULL THEN LEAST(queue_wait, 1800) END), 0) as wait_sum,
                    COUNT(CASE WHEN duration_agent > 0 AND queue_wait IS NOT NULL THEN 1 END) as wait_n,
                COALESCE(SUM(total_duration >= ' . self::LONG_CALL . '), 0) as long_calls
            ' . ($displayed ? ',
                    COALESCE(SUM(total_duration_displayed), 0) as displayed_total,
                    COUNT(total_duration_displayed) as displayed_calls
                ' : ''))
            ->first();

        $prevTotalCalls = $prevMonthData ? (int) $prevMonthData->calls : 0;
        $prevTotalCa = $prevMonthData ? round((float) $prevMonthData->ca, 2) : 0;
        $prevTotalReverse = $prevMonthData ? round((float) $prevMonthData->reverse, 2) : 0;
        $prevTotalBenefice = $prevMonthData ? round((float) $prevMonthData->benefice, 2) : 0;
        $prevTotalDuration = $prevMonthData ? (int) $prevMonthData->total_duration : 0;
        $prevAvgDuration = $prevMonthData ? round((float) $prevMonthData->avg_duration) : 0;

        // Calculer les variations
        $callsVar = ($prevTotalCalls > 0) ? round((($totalCalls - $prevTotalCalls) / $prevTotalCalls) * 100, 1) : null;
        $caVar = ($prevTotalCa > 0) ? round((($totalCa - $prevTotalCa) / $prevTotalCa) * 100, 1) : null;
        $reverseVar = ($prevTotalReverse > 0) ? round((($totalReverse - $prevTotalReverse) / $prevTotalReverse) * 100, 1) : null;
        $beneficeVar = ($prevTotalBenefice > 0) ? round((($totalBenefice - $prevTotalBenefice) / $prevTotalBenefice) * 100, 1) : null;
        $totalDurationVar = ($prevTotalDuration > 0) ? round((($totalDuration - $prevTotalDuration) / $prevTotalDuration) * 100, 1) : null;
        $avgDurationVar = ($prevAvgDuration > 0) ? round((($avgDuration - $prevAvgDuration) / $prevAvgDuration) * 100, 1) : null;

        $totals = [
            'calls' => $totalCalls,
            'ca' => $totalCa,
            'reverse' => $totalReverse,
            'benefice' => $totalBenefice,
            'total_duration' => $totalDuration,
            'avg_duration' => $avgDuration,
            'prev_calls' => $prevTotalCalls,
            'prev_ca' => $prevTotalCa,
            'prev_reverse' => $prevTotalReverse,
            'prev_benefice' => $prevTotalBenefice,
            'prev_total_duration' => $prevTotalDuration,
            'prev_avg_duration' => $prevAvgDuration,
            'calls_var' => $callsVar,
            'ca_var' => $caVar,
            'reverse_var' => $reverseVar,
            'benefice_var' => $beneficeVar,
            'total_duration_var' => $totalDurationVar,
            'avg_duration_var' => $avgDurationVar,
        ];

        if ($rejectedByDay !== null) {
            $totals['rejected_calls'] = array_sum($rejectedByDay);
        }

        // Qualité audio du mois : total, puis par plateforme (mêmes filtres que le tableau)
        $qualityCalls = $daily->sum('quality_calls');
        $totals['quality_calls'] = $qualityCalls;
        $totals['quality_mos'] = $qualityCalls ? round($daily->sum('quality_sum') / $qualityCalls, 2) : null;
        $totals['quality_degraded'] = $daily->sum('quality_degraded');
        $totals['lost_calls'] = $daily->sum('lost_calls');
        // Non décrochés et attente d'un agent du mois, comparés au mois précédent à jour égal
        $totals['answered'] = $daily->sum('answered');
        $totals['wait_sum'] = $daily->sum('wait_sum');
        $totals['wait_n'] = $daily->sum('wait_n');
        $totals['prev_lost_calls'] = $prevMonthData ? (int) $prevMonthData->lost_calls : null;
        $totals['prev_answered'] = $prevMonthData ? (int) $prevMonthData->answered : null;
        $totals['prev_wait_sum'] = $prevMonthData ? (int) $prevMonthData->wait_sum : null;
        $totals['prev_wait_n'] = $prevMonthData ? (int) $prevMonthData->wait_n : null;
        // Durée affichée du mois, comparée au mois précédent à jour égal
        $totals += $this->displayedFields($daily->sum('displayed_total'), $daily->sum('displayed_calls'), $prevMonthData);
        $totals += $this->longFields($daily->sum('long_calls'), $totalCalls, $prevMonthData);

        return response()->json([
            'items' => $daily,
            'totals' => $totals,
            // Mois en cours : chiffres jusqu'à cette heure de Paris (« HH:MM »)
            'cutoff' => $cut?->format('H:i'),
        ]);
    }

    /**
     * Compte les appels rejetés (disabled_calls) par jour (Europe/Paris).
     * Règles (dédup retries, plage 8h-20h, hors dimanche) : voir RejectedCallAnalyzer.
     */
    private function rejectedCallsByDay(Request $request, \Carbon\Carbon $start, \Carbon\Carbon $end): array
    {
        $analyzer = app(\App\Services\RejectedCallAnalyzer::class);

        return $analyzer->countsByDay($analyzer->dedupedCalls($request, $start, $end));
    }

    /**
     * Tableau par company sur tout le mois (mêmes chiffres que dailyBreakdown
     * mais agrégés par company, avec comparaison au mois précédent à la même
     * période).
     */
    public function companyBreakdown(Request $request): JsonResponse
    {
        // Même fenêtre que Jour par jour (monthWindows) et mêmes filtres (filterCalls)
        [$curWindow, $prevWindow] = $this->monthWindows($this->monthStart($request));

        // Agrégation par company sur une période : la company de l'appel (calls.company_id), jamais une jointure sur le numéro
        // appelé (un numéro présent deux fois dans phonenumbers, dont un supprimé, comptait ses appels deux fois)
        $aggregate = function (array $window) use ($request) {
            return $this->filterCalls($request, Call::query())
                ->leftJoin('companies', 'companies.id', '=', 'calls.company_id')
                ->whereBetween('calls.called_at', $window)
                ->whereNotNull('calls.company_id')
                ->selectRaw('
                    calls.company_id as company_id,
                    companies.name as company_name,
                    companies.color as company_color,
                    COUNT(*) as calls,
                    COALESCE(SUM(calls.payout), 0) as ca,
                    COALESCE(SUM(calls.payout_source), 0) as reverse,
                    COALESCE(SUM(COALESCE(calls.payout, 0) - COALESCE(calls.payout_source, 0)), 0) as benefice,
                    COALESCE(SUM(calls.total_duration), 0) as total_duration,
                    COALESCE(AVG(calls.total_duration), 0) as avg_duration
                ')
                ->groupBy('calls.company_id', 'companies.name', 'companies.color')
                ->get()
                ->keyBy('company_id');
        };

        $currentByCompany = $aggregate($curWindow);
        $previousByCompany = $aggregate($prevWindow);

        // Union des company_id présents dans l'une ou l'autre période
        $companyIds = $currentByCompany->keys()->merge($previousByCompany->keys())->unique();

        $items = $companyIds->map(function ($companyId) use ($currentByCompany, $previousByCompany) {
            $c = $currentByCompany->get($companyId);
            $p = $previousByCompany->get($companyId);

            $calls = $c ? (int) $c->calls : 0;
            $ca = $c ? round((float) $c->ca, 2) : 0;
            $reverse = $c ? round((float) $c->reverse, 2) : 0;
            $benefice = $c ? round((float) $c->benefice, 2) : 0;
            $totalDuration = $c ? (int) $c->total_duration : 0;
            $avgDuration = $c ? round((float) $c->avg_duration) : 0;

            $prevCalls = $p ? (int) $p->calls : null;
            $prevCa = $p ? round((float) $p->ca, 2) : null;
            $prevReverse = $p ? round((float) $p->reverse, 2) : null;
            $prevBenefice = $p ? round((float) $p->benefice, 2) : null;
            $prevTotalDuration = $p ? (int) $p->total_duration : null;
            $prevAvgDuration = $p ? round((float) $p->avg_duration) : null;

            $callsVar = ($prevCalls && $prevCalls > 0) ? round((($calls - $prevCalls) / $prevCalls) * 100, 1) : null;
            $caVar = ($prevCa && $prevCa > 0) ? round((($ca - $prevCa) / $prevCa) * 100, 1) : null;
            $reverseVar = ($prevReverse && $prevReverse > 0) ? round((($reverse - $prevReverse) / $prevReverse) * 100, 1) : null;
            $beneficeVar = ($prevBenefice && $prevBenefice > 0) ? round((($benefice - $prevBenefice) / $prevBenefice) * 100, 1) : null;
            $totalDurationVar = ($prevTotalDuration && $prevTotalDuration > 0) ? round((($totalDuration - $prevTotalDuration) / $prevTotalDuration) * 100, 1) : null;
            $avgDurationVar = ($prevAvgDuration && $prevAvgDuration > 0) ? round((($avgDuration - $prevAvgDuration) / $prevAvgDuration) * 100, 1) : null;

            $row = $c ?: $p;

            return [
                'company_id' => (int) $companyId,
                'company_name' => $row->company_name ?? 'Inconnu',
                'company_color' => $row->company_color ?? null,
                'calls' => $calls,
                'ca' => $ca,
                'reverse' => $reverse,
                'benefice' => $benefice,
                'total_duration' => $totalDuration,
                'avg_duration' => $avgDuration,
                'prev_calls' => $prevCalls,
                'prev_ca' => $prevCa,
                'prev_reverse' => $prevReverse,
                'prev_benefice' => $prevBenefice,
                'prev_total_duration' => $prevTotalDuration,
                'prev_avg_duration' => $prevAvgDuration,
                'calls_var' => $callsVar,
                'ca_var' => $caVar,
                'reverse_var' => $reverseVar,
                'benefice_var' => $beneficeVar,
                'total_duration_var' => $totalDurationVar,
                'avg_duration_var' => $avgDurationVar,
            ];
        })
        ->sortByDesc('benefice')
        ->values();

        // Totaux (sommes des companies)
        $totalCalls = (int) $items->sum('calls');
        $totalCa = round((float) $items->sum('ca'), 2);
        $totalReverse = round((float) $items->sum('reverse'), 2);
        $totalBenefice = round((float) $items->sum('benefice'), 2);
        $totalDuration = (int) $items->sum('total_duration');
        $avgDuration = $totalCalls > 0 ? (int) round($totalDuration / $totalCalls) : 0;

        $prevTotalCalls = (int) $previousByCompany->sum('calls');
        $prevTotalCa = round((float) $previousByCompany->sum('ca'), 2);
        $prevTotalReverse = round((float) $previousByCompany->sum('reverse'), 2);
        $prevTotalBenefice = round((float) $previousByCompany->sum('benefice'), 2);
        $prevTotalDuration = (int) $previousByCompany->sum('total_duration');
        $prevAvgDuration = $prevTotalCalls > 0 ? (int) round($prevTotalDuration / $prevTotalCalls) : 0;

        $callsVar = ($prevTotalCalls > 0) ? round((($totalCalls - $prevTotalCalls) / $prevTotalCalls) * 100, 1) : null;
        $caVar = ($prevTotalCa > 0) ? round((($totalCa - $prevTotalCa) / $prevTotalCa) * 100, 1) : null;
        $reverseVar = ($prevTotalReverse > 0) ? round((($totalReverse - $prevTotalReverse) / $prevTotalReverse) * 100, 1) : null;
        $beneficeVar = ($prevTotalBenefice > 0) ? round((($totalBenefice - $prevTotalBenefice) / $prevTotalBenefice) * 100, 1) : null;
        $totalDurationVar = ($prevTotalDuration > 0) ? round((($totalDuration - $prevTotalDuration) / $prevTotalDuration) * 100, 1) : null;
        $avgDurationVar = ($prevAvgDuration > 0) ? round((($avgDuration - $prevAvgDuration) / $prevAvgDuration) * 100, 1) : null;

        return response()->json([
            'items' => $items,
            'totals' => [
                'calls' => $totalCalls,
                'ca' => $totalCa,
                'reverse' => $totalReverse,
                'benefice' => $totalBenefice,
                'total_duration' => $totalDuration,
                'avg_duration' => $avgDuration,
                'prev_calls' => $prevTotalCalls,
                'prev_ca' => $prevTotalCa,
                'prev_reverse' => $prevTotalReverse,
                'prev_benefice' => $prevTotalBenefice,
                'prev_total_duration' => $prevTotalDuration,
                'prev_avg_duration' => $prevAvgDuration,
                'calls_var' => $callsVar,
                'ca_var' => $caVar,
                'reverse_var' => $reverseVar,
                'benefice_var' => $beneficeVar,
                'total_duration_var' => $totalDurationVar,
                'avg_duration_var' => $avgDurationVar,
            ],
        ]);
    }

    /**
     * Breakdown heure par heure pour un jour donné (9h-20h FR)
     * avec comparaison avec le même jour de la semaine précédente
     */
    public function hourlyBreakdown(Request $request): JsonResponse
    {
        $date = $request->input('date'); // Format: YYYY-MM-DD
        if (!$date) {
            return response()->json(['error' => 'Date requise'], 400);
        }

        $currentDate = \Carbon\Carbon::parse($date)->setTimezone('Europe/Paris');
        $previousWeekDate = $currentDate->copy()->subDays(7);

        // Créer une closure pour appliquer les filtres (réutilisable)
        $applyFilters = function($query) use ($request) {
            if ($request->filled('brand_name')) {
                $brands = $this->parseMultiSelect($request->brand_name);
                $query->whereIn('brand_name', $brands);
            }

            if ($request->filled('agent_name')) {
                $agents = $this->parseMultiSelect($request->agent_name);
                $query->whereIn('agent_name', $agents);
            }

            if ($request->filled('center')) {
                $this->applyCenters($query, $this->parseMultiSelect($request->center), 'agent_name');
            }

            if ($request->filled('carrier')) {
                $carriers = $this->parseMultiSelect($request->carrier);
                $query->whereIn('carrier', $carriers);
            }
            // Plateforme : selfhosted = notre serveur ; NULL ou voxnode = Voxnode
            if ($request->filled('platform')) {
                $request->platform === 'selfhosted'
                    ? $query->where('platform', 'selfhosted')
                    : $query->where(fn ($q) => $q->whereNull('platform')->orWhere('platform', '!=', 'selfhosted'));
            }

            if ($request->filled('provider_id')) {
                $providers = array_map('intval', $this->parseMultiSelect($request->provider_id));
                $query->whereHas('phonenumber', function ($q) use ($providers) {
                    $q->withTrashed()->whereIn('provider_id', $providers);
                });
            }

            if ($request->filled('company_id')) {
                $companies = array_map('intval', $this->parseMultiSelect($request->company_id));
                $query->whereHas('phonenumber', function ($q) use ($companies) {
                    $q->withTrashed()->whereIn('company_id', $companies);
                });
            }

            if ($request->filled('source_id')) {
                $sources = array_map('intval', $this->parseMultiSelect($request->source_id));
                $query->where(function ($q) use ($sources) {
                    $q->whereIn('source_id', $sources)
                      ->orWhere(function ($sq) use ($sources) {
                          $sq->whereNull('source_id')
                             ->whereHas('phonenumber', function ($psq) use ($sources) {
                                 $psq->withTrashed()->whereIn('source_id', $sources);
                             });
                      });
                });
            }

            // Filtre optionnel : appels >= 10 secondes
            if ($request->filled('min_duration') && $request->min_duration == 'true') {
                $query->where('total_duration', '>=', 10);
            }

            return $query;
        };

        // Aujourd'hui : chaque heure et la journée s'arrêtent à maintenant − 45 min, J-7 au même moment (glossaire, « Comparaisons »)
        $cut = $currentDate->isSameDay(\Carbon\Carbon::now('Europe/Paris')) ? $this->cutoff() : null;
        $clip = fn (\Carbon\Carbon $end, int $daysBack = 0) => $cut ? $end->copy()->min($cut->copy()->subDays($daysBack)->utc()) : $end;

        // Générer les heures de 8h à 21h (heures d'ouverture)
        $hours = range(8, 21);
        $hourlyData = [];

        foreach ($hours as $hour) {
            // Période actuelle (heure spécifique du jour sélectionné)
            // Créer les dates en Europe/Paris puis convertir en UTC pour la requête
            $hourStart = $currentDate->copy()->setTime($hour, 0, 0)->utc();
            $hourEnd = $clip($currentDate->copy()->setTime($hour, 59, 59)->utc());

            $currentQuery = Call::query();
            $applyFilters($currentQuery);
            $currentStats = $currentQuery->whereBetween('called_at', [$hourStart, $hourEnd])
                ->selectRaw('
                    COUNT(*) as calls,
                    COALESCE(SUM(payout), 0) as ca,
                    COALESCE(SUM(payout_source), 0) as reverse,
                    COALESCE(SUM(COALESCE(payout, 0) - COALESCE(payout_source, 0)), 0) as benefice,
                    COALESCE(SUM(total_duration), 0) as total_duration,
                    COALESCE(AVG(total_duration), 0) as avg_duration
                ')
                ->first();

            // Même heure, 7 jours avant (convertir en UTC)
            $prevHourStart = $previousWeekDate->copy()->setTime($hour, 0, 0)->utc();
            $prevHourEnd = $clip($previousWeekDate->copy()->setTime($hour, 59, 59)->utc(), 7);

            $prevQuery = Call::query();
            $applyFilters($prevQuery);
            $prevStats = $prevQuery->whereBetween('called_at', [$prevHourStart, $prevHourEnd])
                ->selectRaw('
                    COUNT(*) as calls,
                    COALESCE(SUM(payout), 0) as ca,
                    COALESCE(SUM(payout_source), 0) as reverse,
                    COALESCE(SUM(COALESCE(payout, 0) - COALESCE(payout_source, 0)), 0) as benefice,
                    COALESCE(SUM(total_duration), 0) as total_duration,
                    COALESCE(AVG(total_duration), 0) as avg_duration
                ')
                ->first();

            $calls = $currentStats ? (int) $currentStats->calls : 0;
            $ca = $currentStats ? round((float) $currentStats->ca, 2) : 0;
            $reverse = $currentStats ? round((float) $currentStats->reverse, 2) : 0;
            $benefice = $currentStats ? round((float) $currentStats->benefice, 2) : 0;
            $totalDuration = $currentStats ? (int) $currentStats->total_duration : 0;
            $avgDuration = $currentStats ? round((float) $currentStats->avg_duration) : 0;

            $prevCalls = $prevStats ? (int) $prevStats->calls : 0;
            $prevCa = $prevStats ? round((float) $prevStats->ca, 2) : 0;
            $prevReverse = $prevStats ? round((float) $prevStats->reverse, 2) : 0;
            $prevBenefice = $prevStats ? round((float) $prevStats->benefice, 2) : 0;
            $prevTotalDuration = $prevStats ? (int) $prevStats->total_duration : 0;
            $prevAvgDuration = $prevStats ? round((float) $prevStats->avg_duration) : 0;

            // Calcul des variations
            $callsVar = ($prevCalls > 0) ? round((($calls - $prevCalls) / $prevCalls) * 100, 1) : null;
            $caVar = ($prevCa > 0) ? round((($ca - $prevCa) / $prevCa) * 100, 1) : null;
            $reverseVar = ($prevReverse > 0) ? round((($reverse - $prevReverse) / $prevReverse) * 100, 1) : null;
            $beneficeVar = ($prevBenefice > 0) ? round((($benefice - $prevBenefice) / $prevBenefice) * 100, 1) : null;
            $totalDurationVar = ($prevTotalDuration > 0) ? round((($totalDuration - $prevTotalDuration) / $prevTotalDuration) * 100, 1) : null;
            $avgDurationVar = ($prevAvgDuration > 0) ? round((($avgDuration - $prevAvgDuration) / $prevAvgDuration) * 100, 1) : null;

            $hourlyData[] = [
                'hour' => sprintf('%02d:00', $hour),
                'calls' => $calls,
                'ca' => $ca,
                'reverse' => $reverse,
                'benefice' => $benefice,
                'total_duration' => $totalDuration,
                'avg_duration' => $avgDuration,
                'prev_calls' => $prevCalls,
                'prev_ca' => $prevCa,
                'prev_reverse' => $prevReverse,
                'prev_benefice' => $prevBenefice,
                'prev_total_duration' => $prevTotalDuration,
                'prev_avg_duration' => $prevAvgDuration,
                'calls_var' => $callsVar,
                'ca_var' => $caVar,
                'reverse_var' => $reverseVar,
                'benefice_var' => $beneficeVar,
                'total_duration_var' => $totalDurationVar,
                'avg_duration_var' => $avgDurationVar,
            ];
        }

        // Calculer les totaux de la journée (0h-23h59) en interrogeant directement la base
        // Convertir en UTC pour la requête
        $dayStart = $currentDate->copy()->startOfDay()->utc();
        $dayEnd = $clip($currentDate->copy()->endOfDay()->utc());

        $totalQuery = Call::query();
        $applyFilters($totalQuery);
        $totalStats = $totalQuery->whereBetween('called_at', [$dayStart, $dayEnd])
            ->selectRaw('
                COUNT(*) as calls,
                COALESCE(SUM(payout), 0) as ca,
                COALESCE(SUM(payout_source), 0) as reverse,
                COALESCE(SUM(COALESCE(payout, 0) - COALESCE(payout_source, 0)), 0) as benefice,
                COALESCE(SUM(total_duration), 0) as total_duration,
                COALESCE(AVG(total_duration), 0) as avg_duration
            ')
            ->first();

        $totalCalls = $totalStats ? (int) $totalStats->calls : 0;
        $totalCa = $totalStats ? round((float) $totalStats->ca, 2) : 0;
        $totalReverse = $totalStats ? round((float) $totalStats->reverse, 2) : 0;
        $totalBenefice = $totalStats ? round((float) $totalStats->benefice, 2) : 0;
        $totalDuration = $totalStats ? (int) $totalStats->total_duration : 0;
        $avgDuration = $totalStats ? round((float) $totalStats->avg_duration) : 0;

        // Totaux semaine précédente (0h-23h59) - convertir en UTC
        $prevDayStart = $previousWeekDate->copy()->startOfDay()->utc();
        $prevDayEnd = $clip($previousWeekDate->copy()->endOfDay()->utc(), 7);

        $prevTotalQuery = Call::query();
        $applyFilters($prevTotalQuery);
        $prevTotalStats = $prevTotalQuery->whereBetween('called_at', [$prevDayStart, $prevDayEnd])
            ->selectRaw('
                COUNT(*) as calls,
                COALESCE(SUM(payout), 0) as ca,
                COALESCE(SUM(payout_source), 0) as reverse,
                COALESCE(SUM(COALESCE(payout, 0) - COALESCE(payout_source, 0)), 0) as benefice,
                COALESCE(SUM(total_duration), 0) as total_duration,
                COALESCE(AVG(total_duration), 0) as avg_duration
            ')
            ->first();

        $prevTotalCalls = $prevTotalStats ? (int) $prevTotalStats->calls : 0;
        $prevTotalCa = $prevTotalStats ? round((float) $prevTotalStats->ca, 2) : 0;
        $prevTotalReverse = $prevTotalStats ? round((float) $prevTotalStats->reverse, 2) : 0;
        $prevTotalBenefice = $prevTotalStats ? round((float) $prevTotalStats->benefice, 2) : 0;
        $prevTotalDuration = $prevTotalStats ? (int) $prevTotalStats->total_duration : 0;
        $prevAvgDuration = $prevTotalStats ? round((float) $prevTotalStats->avg_duration) : 0;

        // Variations totales
        $callsVar = ($prevTotalCalls > 0) ? round((($totalCalls - $prevTotalCalls) / $prevTotalCalls) * 100, 1) : null;
        $caVar = ($prevTotalCa > 0) ? round((($totalCa - $prevTotalCa) / $prevTotalCa) * 100, 1) : null;
        $reverseVar = ($prevTotalReverse > 0) ? round((($totalReverse - $prevTotalReverse) / $prevTotalReverse) * 100, 1) : null;
        $beneficeVar = ($prevTotalBenefice > 0) ? round((($totalBenefice - $prevTotalBenefice) / $prevTotalBenefice) * 100, 1) : null;
        $totalDurationVar = ($prevTotalDuration > 0) ? round((($totalDuration - $prevTotalDuration) / $prevTotalDuration) * 100, 1) : null;
        $avgDurationVar = ($prevAvgDuration > 0) ? round((($avgDuration - $prevAvgDuration) / $prevAvgDuration) * 100, 1) : null;

        $dayName = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'][$currentDate->dayOfWeek];
        $prevDayName = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'][$previousWeekDate->dayOfWeek];

        // Heure actuelle en France pour le highlighting
        $nowInFrance = \Carbon\Carbon::now('Europe/Paris');
        $currentHour = $nowInFrance->hour;

        return response()->json([
            'date' => $date,
            'date_label' => $dayName . ' ' . $currentDate->format('d/m/Y'),
            'comparison_date' => $previousWeekDate->format('Y-m-d'),
            'comparison_label' => $prevDayName . ' ' . $previousWeekDate->format('d/m/Y'),
            'current_hour' => $currentHour,
            // Aujourd'hui : chiffres jusqu'à cette heure de Paris
            'cutoff' => $cut?->format('H:i'),
            'items' => $hourlyData,
            'totals' => [
                'calls' => $totalCalls,
                'ca' => $totalCa,
                'reverse' => $totalReverse,
                'benefice' => $totalBenefice,
                'total_duration' => $totalDuration,
                'avg_duration' => $avgDuration,
                'prev_calls' => $prevTotalCalls,
                'prev_ca' => $prevTotalCa,
                'prev_reverse' => $prevTotalReverse,
                'prev_benefice' => $prevTotalBenefice,
                'prev_total_duration' => $prevTotalDuration,
                'prev_avg_duration' => $prevAvgDuration,
                'calls_var' => $callsVar,
                'ca_var' => $caVar,
                'reverse_var' => $reverseVar,
                'benefice_var' => $beneficeVar,
                'total_duration_var' => $totalDurationVar,
                'avg_duration_var' => $avgDurationVar,
            ],
        ]);
    }

    /**
     * Options de filtres
     */
    public function filterOptions(): JsonResponse
    {
        return response()->json(\Cache::remember('dashboard_filter_options_v3', 3600, function () {
            return [
                // Centres d'après le nom de l'agent (config/callcenters.php), comme les centres affichés sur les pages
                'centers' => collect(config('callcenters'))->reject(fn ($c) => !empty($c['optional']))
                    ->map(fn ($c, $key) => ['value' => $key, 'label' => $c['label']])->values()->toArray(),
                'brands' => Call::select('brand_name')
                    ->distinct()
                    ->whereNotNull('brand_name')
                    ->where('brand_name', '!=', '')
                    ->orderBy('brand_name')
                    ->pluck('brand_name'),
                'agents' => Call::select('agent_name')
                    ->distinct()
                    ->whereNotNull('agent_name')
                    ->where('agent_name', '!=', '')
                    ->orderBy('agent_name')
                    ->pluck('agent_name'),
                'callcenters' => \App\Models\Callcenter::select('id', 'name')
                    ->where('enabled', true)
                    ->orderBy('name')
                    ->get()
                    ->map(fn($c) => ['value' => $c->id, 'label' => $c->name])
                    ->values()
                    ->toArray(),
                'carriers' => Call::select('carrier')
                    ->distinct()
                    ->whereNotNull('carrier')
                    ->where('carrier', '!=', '')
                    ->pluck('carrier')
                    ->map(function ($code) {
                        return [
                            'value' => $code,
                            'label' => CarrierHelper::getDisplayName($code),
                            'isDefined' => CarrierHelper::isDefined($code),
                        ];
                    })
                    ->sortBy(function ($carrier) {
                        // Les carriers définis en premier, puis par label alphabétique
                        return [
                            $carrier['isDefined'] ? 0 : 1,
                            $carrier['label'],
                        ];
                    })
                    ->values(),
                'providers' => \App\Models\Provider::select('id', 'name', 'color')
                    ->orderBy('name')
                    ->get()
                    ->map(fn($p) => ['value' => $p->id, 'label' => $p->name, 'color' => $p->color])
                    ->values()
                    ->toArray(),
                // Désactivées gardées (historique d'une company arrêtée), en fin de liste avec « désactivée » (off)
                'companies' => \App\Models\Company::select('id', 'name', 'color', 'enabled')
                    ->orderByDesc('enabled')
                    ->orderBy('name')
                    ->get()
                    ->map(fn($c) => ['value' => $c->id, 'label' => $c->name, 'color' => $c->color] + ($c->enabled ? [] : ['off' => true]))
                    ->values()
                    ->toArray(),
                'sources' => \App\Models\Source::select('id', 'name', 'color')
                    ->orderBy('name')
                    ->get()
                    ->map(fn($s) => ['value' => $s->id, 'label' => $s->name, 'color' => $s->color])
                    ->values()
                    ->toArray(),
            ];
        }));
    }

}
