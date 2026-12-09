<?php

namespace App\Http\Controllers;

use App\Models\Call;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard mini : appels de 10 s et plus seulement, sans les montants payout / reverse.
 *   Jour par jour : appels, qualité audio, attente avant décroché, perdus, durée affichée moyenne et revenu par appel
 *   (durée affichée moyenne × 0,45 € la minute), comparés à J-7 et, pour le total, au mois précédent à jour égal.
 *   Affichages des numéros (demandes des sites servies par un numéro, tables number_displays / number_display_stats de la
 *   téléphonie) : par jour dans le tableau.
 *   Répartition par marque : nombre d'appels.
 * La page du dashboard mini a été retirée (refonte) ; ses données (daily, brands) restent disponibles.
 * Les affichages par source (sources, sourceDaily) et par jour (displaysDaily) sont affichés sur le Dashboard.
 */
class OverviewController extends Controller
{
    // Revenu : 0,45 € par minute de durée affichée
    private const RATE_PER_MINUTE = 0.45;

    // Durée affichée = total_duration × multiplicateur du mois de l'appel (heure de Paris) ; les mois absents : DEFAULT_MULTIPLIER
    private const MULTIPLIERS = ['2026-11' => 0.75, '2026-10' => 0.85, '2026-09' => 0.80];

    private const DEFAULT_MULTIPLIER = 0.8;

    private const MIN_DURATION = 10;

    private const TZ = 'Europe/Paris';

    public function daily(Request $request): JsonResponse
    {
        [$start, $end] = $this->month($request);
        // Carbon (modifiable) : now() de l'application renvoie une date immuable
        $now = Carbon::now(self::TZ);
        $last = $end->lessThan($now) ? $end : $now;

        $items = [];
        for ($day = $start->copy(); $day->lessThanOrEqualTo($last); $day->addDay()) {
            // Aujourd'hui s'arrête à maintenant, et J-7 à la même heure
            $to = $day->isSameDay($now) ? $now->copy() : $day->copy()->endOfDay();
            $current = $this->aggregate($request, $day->copy()->startOfDay(), $to);
            $previous = $this->aggregate($request, $day->copy()->subDays(7)->startOfDay(), $to->copy()->subDays(7));
            $current->displays = $this->displays($request, $day->copy()->startOfDay(), $to);
            $previous->displays = $this->displays($request, $day->copy()->subDays(7)->startOfDay(), $to->copy()->subDays(7), true);
            $comparison = $day->copy()->subDays(7);
            $items[] = [
                'date' => $day->toDateString(),
                'date_label' => ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'][$day->dayOfWeek].' '.$day->format('d/m'),
                // J-7 tombe le même jour de la semaine que la ligne : la date suffit
                'comparison_label' => 'vs. '.$comparison->format('d/m'),
            ] + $this->compare($current, $previous);
        }

        // Total du mois, comparé au mois précédent sur la même durée (jusqu'au même jour, à la même heure)
        $currentMonth = $this->aggregate($request, $start, $last);
        $currentMonth->displays = $this->displays($request, $start, $last);
        $previousMonth = $this->aggregate($request, $start->copy()->subMonthNoOverflow(), $last->copy()->subMonthNoOverflow());
        $previousMonth->displays = $this->displays($request, $start->copy()->subMonthNoOverflow(), $last->copy()->subMonthNoOverflow(), true);
        $totals = $this->compare($currentMonth, $previousMonth);

        return response()->json(['items' => array_reverse($items), 'totals' => $totals]);
    }

    /** Répartition par marque : nombre d'appels de 10 s et plus du mois (marques d'au moins 5 appels). */
    public function brands(Request $request): JsonResponse
    {
        [$start, $end] = $this->month($request);
        $base = fn () => $this->filtered($request)->whereBetween('called_at', [$start->copy()->utc(), $end->copy()->utc()])
            ->whereNotNull('brand_name')->where('brand_name', '!=', '');

        $brands = $base()->selectRaw('brand_name AS name, COUNT(*) AS calls')
            ->groupBy('brand_name')->havingRaw('COUNT(*) >= 5')->orderByDesc('calls')->get()
            ->map(fn ($b) => ['name' => $b->name, 'calls' => (int) $b->calls]);

        return response()->json(['brands' => $brands, 'total_count' => (int) $base()->distinct()->count('brand_name')]);
    }

    /**
     * Affichages des numéros par source sur le mois choisi (filtres Mois et Sources seulement : un affichage n'a ni marque,
     * ni agent, ni opérateur), comparés au mois précédent à jour égal :
     *   affichages = demandes servies par un numéro ; pendant la fermeture = hors horaires d'ouverture à l'instant de la
     *   demande ; sans numéro = aucun numéro libre ; visiteurs = IP différentes quand l'IP est celle du visiteur (demande
     *   depuis son navigateur, ou IP transmise par le site), sur le mois ; mode = d'où viennent la plupart des demandes ;
     *   appels = appels de 10 s et plus de la source (comme le tableau).
     */
    public function sources(Request $request): JsonResponse
    {
        [$start, $end] = $this->month($request);
        $now = Carbon::now(self::TZ);
        $last = $end->lessThan($now) ? $end : $now;
        $prevStart = $start->copy()->subMonthNoOverflow();
        $prevLast = $last->copy()->subMonthNoOverflow();
        $only = $request->filled('source_id') ? array_map('intval', $this->listParam($request, 'source_id')) : null;

        $cur = $this->displaysBySource($start, $last, $only);
        $prev = $this->displaysBySource($prevStart, $prevLast, $only);
        $month = DB::table('number_display_stats')->where('period', 'month')->where('period_start', $start->toDateString())
            ->when($only, fn ($q) => $q->whereIn('source_id', $only))->get()->keyBy('source_id');
        $calls = fn ($from, $to) => Call::query()->where('total_duration', '>=', self::MIN_DURATION)->whereNotNull('source_id')
            ->whereBetween('called_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->when($only, fn ($q) => $q->whereIn('source_id', $only))
            ->selectRaw('source_id, COUNT(*) AS n')->groupBy('source_id')->pluck('n', 'source_id');
        $curCalls = $calls($start, $last);
        $prevCalls = $calls($prevStart, $prevLast);
        // Appels pour 100 affichages : appels de la même période que les affichages (depuis la première demande
        // enregistrée quand le mois a commencé avant), pas du mois entier, pour 100 affichages service ouvert (un numéro
        // affiché service fermé ne peut pas donner d'appel pris)
        $startAt = $this->displaysStartAt();
        $ratioFrom = $startAt && $startAt->greaterThan($start) ? $startAt : $start;
        $ratioCalls = $startAt && $ratioFrom->lessThanOrEqualTo($last) ? $calls($ratioFrom, $last) : collect();
        $names = DB::table('sources')->pluck('name', 'id');

        $ids = collect($cur['by'])->keys()->merge($curCalls->keys())->unique();
        $variation = fn ($a, $b) => $a !== null && $b ? round(($a - $b) / $b * 100, 1) : null;
        $rows = $ids->map(function ($id) use ($cur, $prev, $month, $curCalls, $prevCalls, $ratioCalls, $names, $variation) {
            $d = $cur['by'][$id] ?? null;
            $p = $prev['by'][$id] ?? null;
            $m = $month[$id] ?? null;
            $displays = $d ? (int) $d->displays : ($cur['measured'] ? 0 : null);
            // (comparison only with a previous month measured in full)
            $prevDisplays = ! $prev['complete'] ? null : ($p ? (int) $p->displays : 0);
            $calls = (int) ($curCalls[$id] ?? 0);
            $prevCallsN = (int) ($prevCalls[$id] ?? 0);

            return [
                'source_id' => (int) $id,
                'name' => $names[$id] ?? "Source $id",
                'mode' => $mode = $this->mode($m),
                'displays' => $displays,
                'prev_displays' => $prevDisplays,
                'displays_var' => $variation($displays, $prevDisplays),
                // (with the displays: "-" while they are)
                'visitors' => $displays !== null && $m && $m->visitors ? (int) $m->visitors : null,
                'visitor_displays' => $displays !== null && $m ? (int) $m->visitor_displays : null,
                'calls' => $calls,
                'prev_calls' => $prevCallsN,
                'calls_var' => $variation($calls, $prevCallsN),
                'calls_per_100' => $displays && $displays > (int) ($d->displays_closed ?? 0) ? round((int) ($ratioCalls[$id] ?? 0) / ($displays - (int) $d->displays_closed) * 100, 1) : null,
                'ratio_calls' => (int) ($ratioCalls[$id] ?? 0),
                'displays_closed' => $d ? (int) $d->displays_closed : null,
                'no_number' => $d ? (int) $d->no_number : null,
                'requests' => $d ? (int) $d->requests : null,
                // Robots: seen only when the visitor's browser asks itself; a site's server asks with its own ("-")
                'robots' => $mode === 'browser' && $displays !== null ? (int) ($d->robot_displays ?? 0) : null,
            ];
        })->sortByDesc(fn ($r) => [$r['displays'] ?? -1, $r['calls']])->values();

        $sum = fn ($key) => $rows->every(fn ($r) => $r[$key] === null) ? null : $rows->sum(fn ($r) => $r[$key] ?? 0);
        $total = [
            'displays' => $sum('displays'), 'prev_displays' => $sum('prev_displays'),
            'calls' => $rows->sum('calls'), 'prev_calls' => $rows->sum('prev_calls'),
            'displays_closed' => $sum('displays_closed'), 'no_number' => $sum('no_number'), 'requests' => $sum('requests'),
            'visitor_displays' => $sum('visitor_displays'), 'robots' => $sum('robots'),
        ];
        $total['displays_var'] = $variation($total['displays'], $total['prev_displays']);
        $total['calls_var'] = $variation($total['calls'], $total['prev_calls']);
        $openDisplays = ($total['displays'] ?? 0) - ($total['displays_closed'] ?? 0);
        $total['calls_per_100'] = $openDisplays > 0 ? round($rows->sum('ratio_calls') / $openDisplays * 100, 1) : null;

        return response()->json(['rows' => $rows, 'total' => $total]);
    }

    /**
     * Une source jour par jour sur le mois choisi (clic sur sa ligne du tableau par source) : mêmes chiffres que sa ligne,
     * chaque jour comparé à J-7 (affichages seulement si J-7 est mesuré en entier) ; aujourd'hui s'arrête à maintenant.
     * Visiteurs : totaux du jour (number_display_stats), « - » pour aujourd'hui, pas encore calculé.
     */
    public function sourceDaily(Request $request, int $source): JsonResponse
    {
        [$start, $end] = $this->month($request);
        $now = Carbon::now(self::TZ);
        $last = $end->lessThan($now) ? $end : $now;
        $calls = fn ($from, $to) => Call::query()->where('total_duration', '>=', self::MIN_DURATION)->where('source_id', $source)
            ->whereBetween('called_at', [$from->copy()->utc(), $to->copy()->utc()])->count();
        $visitors = DB::table('number_display_stats')->where('period', 'day')->where('source_id', $source)
            ->whereBetween('period_start', [$start->toDateString(), $last->toDateString()])->get()->keyBy('period_start');
        $variation = fn ($a, $b) => $a !== null && $b ? round(($a - $b) / $b * 100, 1) : null;
        $mode = $this->mode(DB::table('number_display_stats')->where('period', 'month')->where('period_start', $start->toDateString())
            ->where('source_id', $source)->first());
        $startAt = $this->displaysStartAt();

        $items = [];
        for ($day = $start->copy(); $day->lessThanOrEqualTo($last); $day->addDay()) {
            $to = $day->isSameDay($now) ? $now->copy() : $day->copy()->endOfDay();
            $cur = $this->displaysBySource($day->copy()->startOfDay(), $to, [$source]);
            $prev = $this->displaysBySource($day->copy()->subDays(7)->startOfDay(), $to->copy()->subDays(7), [$source]);
            $d = $cur['by'][$source] ?? null;
            $displays = $cur['measured'] ? (int) ($d->displays ?? 0) : null;
            $prevDisplays = $prev['complete'] ? (int) ($prev['by'][$source]->displays ?? 0) : null;
            $n = $calls($day->copy()->startOfDay(), $to);
            $prevN = $calls($day->copy()->subDays(7)->startOfDay(), $to->copy()->subDays(7));
            // Aujourd'hui : affichages comptés jusqu'à maintenant, les totaux du jour (visiteurs) ne sont pas encore faits
            $v = $day->isSameDay($now) ? null : ($visitors[$day->toDateString()] ?? null);
            $items[] = [
                'date' => $day->toDateString(),
                'date_label' => ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'][$day->dayOfWeek].' '.$day->format('d/m'),
                'comparison_label' => 'vs. '.$day->copy()->subDays(7)->format('d/m'),
                'displays' => $displays,
                'prev_displays' => $prevDisplays,
                'displays_var' => $variation($displays, $prevDisplays),
                'visitors' => $displays !== null && $v && $v->visitors ? (int) $v->visitors : null,
                'visitor_displays' => $displays !== null && $v ? (int) $v->visitor_displays : null,
                'calls' => $n,
                'prev_calls' => $prevN,
                'calls_var' => $variation($n, $prevN),
                // (appels de la même période que les affichages — le premier jour, depuis la première demande enregistrée —
                // pour 100 affichages service ouvert)
                'calls_per_100' => $displays && $displays > (int) ($d->displays_closed ?? 0)
                    ? round(($startAt && $startAt->greaterThan($day->copy()->startOfDay()) ? $calls($startAt, $to) : $n) / ($displays - (int) $d->displays_closed) * 100, 1) : null,
                'displays_closed' => $d ? (int) $d->displays_closed : null,
                'no_number' => $d ? (int) $d->no_number : null,
                'requests' => $d ? (int) $d->requests : null,
                'robots' => $mode === 'browser' && $displays !== null ? (int) ($d->robot_displays ?? 0) : null,
            ];
        }

        return response()->json([
            'source' => ['id' => $source, 'name' => DB::table('sources')->where('id', $source)->value('name') ?? "Source $source", 'mode' => $mode],
            'items' => array_reverse($items),
        ]);
    }

    /**
     * Affichages et appels pour 100 affichages, jour par jour, pour le tableau du dashboard complet (mêmes calculs que le
     * tableau par source) : affichages comparés à J-7 (le total au mois précédent à jour égal) ; appels pour 100 affichages =
     * appels de 10 s et plus des sources, sur la période où les affichages sont mesurés, pour 100 affichages service ouvert.
     * « - » avec un filtre qui ne s'applique pas aux affichages (fournisseur, marque, agent…).
     */
    public function displaysDaily(Request $request): JsonResponse
    {
        [$start, $end] = $this->month($request);
        $now = Carbon::now(self::TZ);
        $last = $end->lessThan($now) ? $end : $now;
        $variation = fn ($a, $b) => $a !== null && $b ? round(($a - $b) / $b * 100, 1) : null;

        $items = [];
        for ($day = $start->copy(); $day->lessThanOrEqualTo($last); $day->addDay()) {
            $to = $day->isSameDay($now) ? $now->copy() : $day->copy()->endOfDay();
            $cur = $this->displayFigures($request, $day->copy()->startOfDay(), $to);
            $prev = $this->displays($request, $day->copy()->subDays(7)->startOfDay(), $to->copy()->subDays(7), true);
            $items[$day->toDateString()] = $cur + ['prev_displays' => $prev, 'displays_var' => $variation($cur['displays'], $prev)];
        }
        $cur = $this->displayFigures($request, $start, $last);
        $prev = $this->displays($request, $start->copy()->subMonthNoOverflow(), $last->copy()->subMonthNoOverflow(), true);

        return response()->json([
            'items' => $items,
            'totals' => $cur + ['prev_displays' => $prev, 'displays_var' => $variation($cur['displays'], $prev)],
        ]);
    }

    /**
     * Un jour heure par heure (fenêtre d'un jour du Dashboard, DashboardController::hourlyBreakdown).
     * total : exactement la rangée du jour de displaysDaily (mêmes bornes : jusqu'à maintenant aujourd'hui ; J-7 mesuré en entier).
     * hours / prev_hours : par heure depuis les demandes enregistrées une à une (number_displays, mêmes comptes que le dernier
     * jour incomplet de displaysBySource), clé = rang de l'heure depuis le début du jour ; null quand elles ne refont pas le
     * total du jour (demandes plus enregistrées, filtre non applicable) : le détail ne contredit jamais le jour.
     */
    public function hourlyDisplays(Request $request, CarbonInterface $day): array
    {
        $now = Carbon::now(self::TZ);
        $from = Carbon::instance($day)->setTimezone(self::TZ)->startOfDay();
        $to = $from->isSameDay($now) ? $now->copy() : $from->copy()->endOfDay();
        $total = $this->displayFigures($request, $from, $to);
        $prevTotal = $this->displays($request, $from->copy()->subDays(7), $to->copy()->subDays(7), true);
        $only = $request->filled('source_id') ? array_map('intval', $this->listParam($request, 'source_id')) : null;

        return [
            'total' => $total + ['prev_displays' => $prevTotal],
            'hours' => $this->displaysByHour($from, $to, $only, $total['displays'], true),
            'prev_hours' => $this->displaysByHour($from->copy()->subDays(7), $to->copy()->subDays(7), $only, $prevTotal, false),
        ];
    }

    /** Affichages par heure de [$from, $to] (et appels pour 100 affichages service ouvert si $ratio), ou null (voir hourlyDisplays). */
    private function displaysByHour(Carbon $from, Carbon $to, ?array $only, ?int $expected, bool $ratio): ?array
    {
        if ($expected === null) {
            return null;
        }
        $fromUtc = $from->copy()->utc()->format('Y-m-d H:i:s');
        $rank = 'FLOOR(TIMESTAMPDIFF(SECOND, ?, %s) / 3600)';
        try {
            $rows = DB::table('number_displays')
                ->where('at', '>=', $fromUtc)->where('at', '<=', $to->copy()->utc()->format('Y-m-d H:i:s.v'))
                ->when($only, fn ($q) => $q->whereIn('source_id', $only))
                ->selectRaw(sprintf($rank, 'at').' h, SUM(NOT robot AND phonenumber_id IS NOT NULL) displays, SUM(NOT robot AND phonenumber_id IS NOT NULL AND closed) displays_closed', [$fromUtc])
                ->groupBy('h')->get();
        } catch (\Throwable $e) {
            return null;
        }
        if ((int) $rows->sum('displays') !== $expected) {
            return null;
        }
        $calls = [];
        if ($ratio) {
            // Appels de 10 s et plus des sources, depuis la première demande enregistrée (comme displayFigures)
            $startAt = $this->displaysStartAt();
            $callsFrom = $startAt && $startAt->greaterThan($from) ? $startAt : $from;
            $calls = Call::query()->where('total_duration', '>=', self::MIN_DURATION)->whereNotNull('source_id')
                ->whereBetween('called_at', [$callsFrom->copy()->utc(), $to->copy()->utc()])
                ->when($only, fn ($q) => $q->whereIn('source_id', $only))
                ->selectRaw(sprintf($rank, 'called_at').' h, COUNT(*) n', [$fromUtc])
                ->groupBy('h')->toBase()->pluck('n', 'h')->all();
        }
        // Rang de l'heure → heure de Paris (0-23), comme DashboardController::hourlyBreakdown
        $paris = fn ($rank) => (int) $from->copy()->utc()->addHours((int) $rank)->setTimezone(self::TZ)->format('G');
        $out = [];
        foreach ($rows as $r) {
            $h = $paris($r->h);
            $o = $out[$h] ?? ['displays' => 0, 'displays_open' => 0, 'calls_10s' => 0];
            $o['displays'] += (int) $r->displays;
            $o['displays_open'] += (int) $r->displays - (int) $r->displays_closed;
            $out[$h] = $o;
        }
        foreach ($calls as $rank => $n) {
            if (isset($out[$h = $paris($rank)])) {
                $out[$h]['calls_10s'] += (int) $n;
            }
        }
        foreach ($out as &$o) {
            $o['calls_per_100'] = $ratio && $o['displays_open'] > 0 ? round($o['calls_10s'] / $o['displays_open'] * 100, 1) : null;
        }

        return $out;
    }

    /** Affichages de [$from, $to] et appels pour 100 affichages service ouvert (null : pas mesuré ou filtre non applicable). */
    private function displayFigures(Request $request, CarbonInterface $from, CarbonInterface $to): array
    {
        $none = ['displays' => null, 'calls_per_100' => null, 'calls_10s' => null, 'displays_open' => null];
        foreach (['provider_id', 'company_id', 'brand_name', 'carrier', 'center', 'agent_name', 'platform'] as $key) {
            if ($request->filled($key)) {
                return $none;
            }
        }
        $only = $request->filled('source_id') ? array_map('intval', $this->listParam($request, 'source_id')) : null;
        $result = $this->displaysBySource($from, $to, $only);
        if (! $result['measured']) {
            return $none;
        }
        $by = collect($result['by']);
        $open = $by->sum('displays') - $by->sum('displays_closed');
        // Appels de la période mesurée seulement (depuis la première demande enregistrée si elle est dans la période)
        $startAt = $this->displaysStartAt();
        $ratioFrom = $startAt && $startAt->greaterThan($from) ? $startAt : $from;
        $calls = Call::query()->where('total_duration', '>=', self::MIN_DURATION)->whereNotNull('source_id')
            ->whereBetween('called_at', [$ratioFrom->copy()->utc(), Carbon::instance($to)->utc()])
            ->when($only, fn ($q) => $q->whereIn('source_id', $only))->count();

        // calls_10s et displays_open : pour qu'une semaine fasse le rapport des sommes (pas la moyenne des rapports)
        return ['displays' => (int) $by->sum('displays'), 'calls_per_100' => $open > 0 ? round($calls / $open * 100, 1) : null, 'calls_10s' => $calls, 'displays_open' => (int) $open];
    }

    // ─── Calculs ──────────────────────────────────────────────────────────────

    /**
     * D'où viennent la plupart des demandes d'une source (totaux du mois, robots exclus) : navigateur du visiteur,
     * serveur du site avec l'IP du visiteur, serveur du site ; null sans demande.
     */
    private function mode(?object $m): ?string
    {
        if (! $m || ! $m->requests) {
            return null;
        }

        return $m->browser_requests * 2 >= $m->requests ? 'browser' : ($m->ip_param_requests * 2 >= $m->requests ? 'server_ip' : 'server');
    }

    /**
     * First day recorded (Paris time; that one only from the deploy on: its figures are shown, but no comparison is made with
     * it, see displaysBySource); null if nothing is recorded yet or the tables are not there (téléphonie not deployed yet:
     * "-", never an error).
     */
    /** Moment of the first request recorded (Paris time), else the start of the first day recorded (rows purged). */
    private function displaysStartAt(): ?Carbon
    {
        static $at = false;
        if ($at === false) {
            try {
                $first = DB::table('number_displays')->min('at');
            } catch (\Throwable $e) {
                $first = null;
            }
            $at = $first ? Carbon::parse($first, 'UTC')->setTimezone(self::TZ) : $this->displaysStart();
        }

        return $at;
    }

    private function displaysStart(): ?Carbon
    {
        static $start = false;
        if ($start === false) {
            try {
                $first = DB::table('number_display_stats')->where('period', 'day')->min('period_start');
            } catch (\Throwable $e) {
                $first = null;
            }
            $start = $first ? Carbon::createFromFormat('Y-m-d', $first, self::TZ)->startOfDay() : null;
        }

        return $start;
    }

    /**
     * Affichages de [$from, $to] (heure de Paris, $from en début de jour) : les jours complets depuis les totaux par jour,
     * un dernier jour incomplet (aujourd'hui, ou J-7 / le mois précédent à la même heure) depuis les demandes elles-mêmes.
     * Null : un filtre qui ne s'applique pas aux affichages, rien de mesuré sur la période, ou — $whole, pour une période
     * de comparaison — la période pas mesurée en entier (sinon une hausse de plusieurs centaines de % qui n'existe pas).
     */
    private function displays(Request $request, CarbonInterface $from, CarbonInterface $to, bool $whole = false): ?int
    {
        foreach (['provider_id', 'company_id', 'brand_name', 'carrier', 'center', 'agent_name', 'platform'] as $key) {
            if ($request->filled($key)) {
                return null;
            }
        }
        $only = $request->filled('source_id') ? array_map('intval', $this->listParam($request, 'source_id')) : null;
        $result = $this->displaysBySource($from, $to, $only);

        return $result['measured'] && (! $whole || $result['complete']) ? (int) collect($result['by'])->sum('displays') : null;
    }

    /**
     * Par source : requests, displays, displays_closed, no_number de [$from, $to], comptés depuis la première demande
     * enregistrée ; measured = une partie de la période est mesurée, complete = toute la période l'est (elle commence au
     * plus tôt le lendemain du premier jour enregistré, qui ne l'est qu'en partie).
     */
    private function displaysBySource(CarbonInterface $from, CarbonInterface $to, ?array $only): array
    {
        $start = $this->displaysStart();
        if (! $start || $to->lessThan($start)) {
            return ['measured' => false, 'complete' => false, 'by' => []];
        }
        $complete = ! $from->lessThan($start->copy()->addDay());
        $from = $from->lessThan($start) ? $start->copy() : $from;
        $lastDay = Carbon::instance($to)->setTimezone(self::TZ)->startOfDay();
        $partial = Carbon::instance($to)->setTimezone(self::TZ)->lessThan($lastDay->copy()->endOfDay()->subSecond());
        $fullEnd = $partial ? $lastDay->copy()->subDay() : $lastDay;
        $by = [];
        $add = function ($rows) use (&$by) {
            foreach ($rows as $r) {
                $b = $by[$r->source_id] ?? (object) ['requests' => 0, 'displays' => 0, 'displays_closed' => 0, 'no_number' => 0, 'robot_displays' => 0];
                foreach (['requests', 'displays', 'displays_closed', 'no_number', 'robot_displays'] as $k) {
                    $b->$k += (int) $r->$k;
                }
                $by[$r->source_id] = $b;
            }
        };
        // (téléphonie not deployed yet with these columns: "-", never an error on the dashboard)
        try {
            if ($fullEnd->greaterThanOrEqualTo(Carbon::instance($from)->setTimezone(self::TZ)->startOfDay())) {
                $add(DB::table('number_display_stats')->where('period', 'day')
                    ->whereBetween('period_start', [Carbon::instance($from)->setTimezone(self::TZ)->toDateString(), $fullEnd->toDateString()])
                    ->when($only, fn ($q) => $q->whereIn('source_id', $only))
                    ->selectRaw('source_id, SUM(requests) requests, SUM(displays) displays, SUM(displays_closed) displays_closed, SUM(no_number) no_number, SUM(robot_displays) robot_displays')
                    ->groupBy('source_id')->get());
            }
            if ($partial) {
                $add(DB::table('number_displays')
                    ->where('at', '>=', $lastDay->copy()->utc()->format('Y-m-d H:i:s'))->where('at', '<=', Carbon::instance($to)->utc()->format('Y-m-d H:i:s.v'))
                    ->when($only, fn ($q) => $q->whereIn('source_id', $only))
                    ->selectRaw('source_id, SUM(NOT robot) requests, SUM(NOT robot AND phonenumber_id IS NOT NULL) displays, SUM(NOT robot AND phonenumber_id IS NOT NULL AND closed) displays_closed, SUM(NOT robot AND phonenumber_id IS NULL) no_number, SUM(robot AND phonenumber_id IS NOT NULL) robot_displays')
                    ->groupBy('source_id')->get());
            }
        } catch (\Throwable $e) {
            return ['measured' => false, 'complete' => false, 'by' => []];
        }

        return ['measured' => true, 'complete' => $complete, 'by' => $by];
    }

    private function listParam(Request $request, string $key): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $request->input($key))), fn ($v) => $v !== ''));
    }

    /** Mois choisi (AAAA-MM), en heure de Paris ; le mois courant par défaut. */
    private function month(Request $request): array
    {
        $start = preg_match('/^(\d{4})-(\d{2})$/', (string) $request->input('month'), $m)
            ? Carbon::createFromDate((int) $m[1], (int) $m[2], 1, self::TZ)->startOfMonth()
            : Carbon::now(self::TZ)->startOfMonth();

        return [$start, $start->copy()->endOfMonth()];
    }

    /**
     * Sommes d'une période [$from, $to] (heure de Paris) :
     *   attente = appels décrochés : total_duration - duration_agent - duration_transfer (au moins 0), comme la page Attente et pertes ;
     *   perdus = aucun agent n'a décroché ;
     *   durée affichée = total_duration × multiplicateur du mois de l'appel (MULTIPLIERS, sinon DEFAULT_MULTIPLIER).
     */
    private function aggregate(Request $request, CarbonInterface $from, CarbonInterface $to): object
    {
        $displayed = 'ROUND(total_duration * '.$this->multiplierSql().')';

        return $this->filtered($request)
            ->whereBetween('called_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->selectRaw("
                COUNT(*) AS calls,
                COUNT(audio_quality) AS quality_calls,
                COALESCE(SUM(audio_quality), 0) AS quality_sum,
                COALESCE(SUM(audio_quality < 3.1), 0) AS quality_degraded,
                COALESCE(SUM(COALESCE(duration_agent, 0) = 0), 0) AS lost_calls,
                COUNT(CASE WHEN duration_agent > 0 THEN 1 END) AS answered,
                COALESCE(SUM(CASE WHEN duration_agent > 0 THEN GREATEST(0, total_duration - duration_agent - COALESCE(duration_transfer, 0)) END), 0) AS wait_sum,
                COALESCE(SUM($displayed), 0) AS displayed_sum
            ")
            ->toBase()->first();
    }

    /** Valeurs d'une période et de la période comparée, avec les écarts en % (appels, attente, durée affichée, revenu). */
    private function compare(object $cur, object $prev): array
    {
        $values = fn ($a) => [
            'calls' => (int) $a->calls,
            'avg_wait' => $a->answered ? (int) round($a->wait_sum / $a->answered) : null,
            'displayed_avg' => $a->calls ? (int) round($a->displayed_sum / $a->calls) : null,
            'revenue' => $a->calls ? round($a->displayed_sum / $a->calls / 60 * self::RATE_PER_MINUTE, 2) : null,
            'displays' => $a->displays ?? null,
        ];
        $now = $values($cur);
        $before = $values($prev);
        $variation = fn ($a, $b) => $a !== null && $b ? round(($a - $b) / $b * 100, 1) : null;

        $row = $now + [
            'quality_calls' => (int) $cur->quality_calls,
            'quality_mos' => $cur->quality_calls ? round($cur->quality_sum / $cur->quality_calls, 2) : null,
            'quality_degraded' => (int) $cur->quality_degraded,
            'lost_calls' => (int) $cur->lost_calls,
            'lost_pct' => $cur->calls ? round($cur->lost_calls / $cur->calls * 100, 1) : null,
        ];
        foreach ($before as $key => $value) {
            $row["prev_$key"] = $value;
            $row["{$key}_var"] = $variation($now[$key], $value);
        }

        return $row;
    }

    /** Appels de 10 s et plus, avec les filtres de la page (mêmes règles que le dashboard complet). */
    private function filtered(Request $request)
    {
        $list = fn ($key) => array_values(array_filter(array_map('trim', explode(',', (string) $request->input($key))), fn ($v) => $v !== ''));
        $query = Call::query()->where('total_duration', '>=', self::MIN_DURATION);

        if ($request->filled('brand_name')) {
            $query->whereIn('brand_name', $list('brand_name'));
        }
        if ($request->filled('agent_name')) {
            $query->whereIn('agent_name', $list('agent_name'));
        }
        // Centre : d'après le nom de l'agent (config/callcenters.php), comme le dashboard
        if ($request->filled('center')) {
            DashboardController::applyCenters($query, $list('center'), 'agent_name');
        }
        if ($request->filled('carrier')) {
            $query->whereIn('carrier', $list('carrier'));
        }
        // Plateforme : selfhosted = notre serveur ; NULL ou voxnode = Voxnode
        if ($request->filled('platform')) {
            $request->platform === 'selfhosted'
                ? $query->where('platform', 'selfhosted')
                : $query->where(fn ($q) => $q->whereNull('platform')->orWhere('platform', '!=', 'selfhosted'));
        }
        if ($request->filled('provider_id')) {
            $providers = array_map('intval', $list('provider_id'));
            $query->whereHas('phonenumber', fn ($q) => $q->withTrashed()->whereIn('provider_id', $providers));
        }
        if ($request->filled('company_id')) {
            $companies = array_map('intval', $list('company_id'));
            $query->whereHas('phonenumber', fn ($q) => $q->withTrashed()->whereIn('company_id', $companies));
        }
        if ($request->filled('source_id')) {
            $sources = array_map('intval', $list('source_id'));
            $query->where(fn ($q) => $q->whereIn('source_id', $sources)
                ->orWhere(fn ($sq) => $sq->whereNull('source_id')
                    ->whereHas('phonenumber', fn ($psq) => $psq->withTrashed()->whereIn('source_id', $sources))));
        }

        return $query;
    }

    /** Multiplicateur de chaque appel selon son mois (bornes du mois de Paris en UTC, comme les autres requêtes). */
    private function multiplierSql(): string
    {
        $cases = '';
        foreach (self::MULTIPLIERS as $month => $multiplier) {
            $start = Carbon::createFromFormat('Y-m-d', $month.'-01', self::TZ)->startOfMonth();
            $cases .= sprintf(" WHEN called_at >= '%s' AND called_at < '%s' THEN %s", $start->copy()->utc()->toDateTimeString(), $start->copy()->addMonthNoOverflow()->utc()->toDateTimeString(), $multiplier);
        }

        return $cases ? 'CASE'.$cases.' ELSE '.self::DEFAULT_MULTIPLIER.' END' : (string) self::DEFAULT_MULTIPLIER;
    }
}
