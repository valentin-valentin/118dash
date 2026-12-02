<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Support\Agents;
use App\Support\CallCases;
use App\Support\Motifs;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Appels à vérifier (plan docs/refonte/a-verifier/plan.md) : les appels à réécouter, un appel par ligne avec tous ses cas.
 * Les cas et leur définition : App\Support\CallCases (la fiche d'un appel les montre aussi, section « Cas »).
 * Période : jour, semaine civile ou 4 semaines, jours de Paris sur called_at ; comparée à J-7, S-1 ou aux 4 semaines
 * d'avant, coupée à la même heure quand la période est en cours. Un appel s'ouvre dans la fiche commune
 * (CallSheet, /data/calls/{id}/detail).
 */
class CallReviewController extends Controller
{
    private const BEHAVIOUR = CallCases::BEHAVIOUR;

    private const CASES = CallCases::CASES;

    private const AUDIO_BAD = CallCases::AUDIO_BAD;

    private const AUDIO_DEGRADED = CallCases::AUDIO_DEGRADED;

    private const PER_PAGES = [50, 100, 250];

    private const TZ = 'Europe/Paris';

    public function index(): Response
    {
        return Inertia::render('CallReview', [
            'today' => CarbonImmutable::now(self::TZ)->format('Y-m-d'),
            'centers' => collect(config('callcenters'))->reject(fn ($c) => $c['optional'] ?? false)
                ->map(fn ($c, $k) => ['value' => $k, 'label' => $c['label']])->values(),
            // Centres pour la fiche d'un appel (CallSheet : centre de l'agent, par noms et préfixes), comme Appels
            'sheetCenters' => collect(config('callcenters'))->map(fn ($c, $key) => ['key' => $key, 'label' => $c['label'], 'agents' => $c['agents'] ?? [], 'prefixes' => $c['prefixes'] ?? [], 'optional' => (bool) ($c['optional'] ?? false)])->values()->all(),
            // Prénom de chaque agent (« dedi031 Léontine », même source qu'Alertes agents)
            'agentNames' => Agents::names(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $available = $this->availableCases();
        $now = CarbonImmutable::now(self::TZ);
        [$from, $to, $prevFrom, $prevTo, $running] = $this->period($request, $now);
        $view = $request->input('view') === 'audio' ? 'audio' : 'behaviour';
        $picked = array_values(array_intersect(self::BEHAVIOUR, $available, $this->csv($request->input('case'))));
        $behaviour = array_values(array_intersect(self::BEHAVIOUR, $available));
        $groupCases = $view === 'audio' ? ['audio'] : ($picked ?: $behaviour);
        $agents = $this->csv($request->input('agent'));
        $centers = $this->csv($request->input('center'));
        $inPeriod = fn ($f, $t) => Call::excludeTests(DB::table('calls'))->where('calls.called_at', '>=', $f->utc())->where('calls.called_at', '<', $t->utc());

        // ─── Une seule lecture des deux périodes, par agent : le bloc Cas, le classement et la liste des agents en sortent ───
        // (lire les appels de 4 semaines coûte plusieurs secondes : on ne le fait qu'une fois)
        $sum = fn ($cond) => "SUM(CASE WHEN {$cond} THEN 1 ELSE 0 END)";
        $groups = Call::excludeTests(DB::table('calls'))
            ->where('calls.called_at', '>=', $prevFrom->utc())->where('calls.called_at', '<', $to->utc())
            ->where(fn ($q) => $q->where('calls.called_at', '>=', $from->utc())->orWhere('calls.called_at', '<', $prevTo->utc()))
            ->groupBy('calls.agent_name', 'cur')
            ->selectRaw('calls.agent_name AS agent, (calls.called_at >= ?) AS cur, '.implode(', ', [
                ...array_map(fn ($c) => "{$sum($this->condition($c))} AS `{$c}`", $available),
                "{$sum($this->any($behaviour))} AS behaviour",
                "{$sum($this->any($available))} AS total",
                "{$sum($this->any($groupCases))} AS review",
                $sum('calls.audio_quality >= '.self::AUDIO_DEGRADED.' AND calls.audio_quality < '.self::AUDIO_BAD).' AS mediocre',
                $sum('calls.audio_quality < '.self::AUDIO_DEGRADED).' AS degraded',
                $sum('calls.phone_answered_at IS NOT NULL').' AS answered',
                'COUNT(calls.audio_quality) AS measured',
                'COALESCE(SUM(calls.audio_quality), 0) AS mos_sum',
            ]), [$from->utc()])->get()
            ->map(fn ($r) => (array) $r + ['center' => $this->centerOf($r->agent)]);

        // Centre : préfixe de l'agent (config/callcenters.php) ; un appel sans agent n'a pas de centre
        $inCenter = fn ($g) => !$centers || in_array($g['center'], $centers, true);
        $scoped = $groups->filter($inCenter);
        $filtered = $scoped->filter(fn ($g) => !$agents || in_array($g['agent'], $agents, true));
        // Décrochés et mesurés : la base de chaque groupe du bloc Cas (un écart de cas se lit avec l'écart de volume)
        $keys = [...$available, 'behaviour', 'total', 'mediocre', 'degraded', 'answered', 'measured'];
        $summary = fn ($cur) => collect($keys)->mapWithKeys(fn ($k) => [$k => (int) $filtered->where('cur', $cur ? 1 : 0)->sum($k)])->all();

        // Par agent : ignore le filtre Agent, suit Centre, Cas et la vue. Les agents qui ont un cas sur l'une OU l'autre période :
        // un agent qui n'en a plus garde sa rangée (0, écart négatif), et la somme des écarts est celle du bloc Cas.
        // prev = la colonne clé sur la période comparée ; prevBase = ses décrochés (ou mesurés, en Audio) sur cette période :
        // 0 = l'agent n'y a pas travaillé, l'écart ne se calcule pas
        $byAgent = fn ($cur) => $scoped->where('cur', $cur)->filter(fn ($g) => $g['agent'] !== null)->keyBy('agent');
        [$curA, $prevA] = [$byAgent(1), $byAgent(0)];
        $base = $view === 'audio' ? 'measured' : 'answered';
        $ranking = $curA->keys()->merge($prevA->keys())->unique()
            ->filter(fn ($a) => (int) ($curA[$a]['review'] ?? 0) > 0 || (int) ($prevA[$a]['review'] ?? 0) > 0)
            ->map(fn ($a) => ($curA[$a] ?? ['agent' => $a, 'center' => $this->centerOf($a)]) + array_fill_keys([...self::CASES, 'review', 'answered', 'measured', 'mos_sum', 'mediocre', 'degraded'], 0))
            ->map(fn ($r) => [
                'agent' => $r['agent'],
                'center' => $r['center'],
                'counts' => collect(self::CASES)->mapWithKeys(fn ($c) => [$c => in_array($c, $available, true) ? (int) $r[$c] : null]),
                'review' => (int) $r['review'],
                'prev' => (int) ($prevA[$r['agent']]['review'] ?? 0),
                'prevBase' => (int) ($prevA[$r['agent']][$base] ?? 0),
                'answered' => (int) $r['answered'],
                'measured' => (int) $r['measured'],
                'mos' => $r['measured'] ? round((float) $r['mos_sum'] / (int) $r['measured'], 2) : null,
                'mediocre' => (int) $r['mediocre'],
                'degraded' => (int) $r['degraded'],
            ])->sortBy(fn ($r) => [-$r['review'], $r['agent']])->values();

        // Agents proposés : ceux qui ont un cas sur la période (et le centre), plus ceux de l'adresse
        $options = $scoped->where('cur', 1)->filter(fn ($g) => $g['agent'] !== null && (int) $g['total'] > 0)->pluck('agent')
            ->merge($agents)->unique()->sort()->values();

        // ─── Liste : figée à sa borne (upto), pour que rien ne bouge pendant l'écoute ───
        $upto = $this->upto($request->input('upto'), $now, $to);
        $search = $this->search($request->input('q'));
        $centerAgents = $centers ? $groups->where('cur', 1)->filter($inCenter)->pluck('agent')->filter()->values()->all() : null;
        $listed = function (bool $searched = true) use ($inPeriod, $from, $to, $groupCases, $search, $centerAgents, $agents) {
            $q = $inPeriod($from, $to)->whereRaw($this->any($groupCases))
                ->when($centerAgents !== null, fn ($q) => $q->whereIn('calls.agent_name', $centerAgents))
                ->when($agents, fn ($q) => $q->whereIn('calls.agent_name', $agents));

            return $search && $searched ? $search($q) : $q;
        };
        // Compte de la période (sans la recherche) : la somme du classement suffit hors période en cours (pas de deuxième lecture)
        $all = !$running ? (int) $filtered->where('cur', 1)->sum('review') : $listed(false)->where('calls.called_at', '<', $upto->utc())->count();
        $total = !$search ? $all : $listed()->where('calls.called_at', '<', $upto->utc())->count();
        $perPage = in_array((int) $request->input('per_page'), self::PER_PAGES, true) ? (int) $request->input('per_page') : self::PER_PAGES[0];
        $page = max(1, min((int) $request->input('page', 1), max(1, (int) ceil($total / $perPage))));
        $items = $total ? $listed()->where('calls.called_at', '<', $upto->utc())
            ->leftJoin('blacklist', 'blacklist.id', '=', 'calls.blacklist_id')
            // Comportement : les signalés en tête (le seul cas urgent), puis du plus récent au plus ancien ; Audio : par score, le pire
            // d'abord, si on le demande
            ->when($view === 'behaviour' && in_array('reported', $groupCases, true), fn ($q) => $q->orderByRaw('('.$this->condition('reported').') DESC'))
            ->when($view === 'audio' && $request->input('sort') === 'score', fn ($q) => $q->orderBy('calls.audio_quality'))
            ->orderByDesc('calls.called_at')->orderByDesc('calls.id')
            ->offset(($page - 1) * $perPage)->limit($perPage)->get($this->columns($available)) : collect();
        // Appelants de la page qui sont sur liste noire (même ajoutés après l'appel)
        $listedCallers = $items->pluck('caller')->filter()->unique()->values();
        $blacklisted = $listedCallers->isEmpty() ? collect() : DB::table('blacklist')->whereIn('phonenumber', $listedCallers)->pluck('phonenumber')->flip();
        $newer = $running ? $listed()->where('calls.called_at', '>=', $upto->utc())->count() : 0;

        return response()->json([
            'available' => $available,
            'range' => [
                'from' => $from->format('Y-m-d'), 'to' => $to->subDay()->format('Y-m-d'),
                'prevFrom' => $prevFrom->format('Y-m-d'), 'prevTo' => $prevTo->format('Y-m-d H:i'),
                'running' => $running, 'today' => $now->format('Y-m-d'),
            ],
            'summary' => ['cur' => $summary(true), 'prev' => $summary(false)],
            'since' => CallCases::RECORDED_SINCE,
            'ranking' => $ranking,
            'agents' => $options,
            'list' => [
                'items' => $items->map(fn ($r) => $this->row($r, $available) + ['callerBlacklisted' => $r->caller !== null && isset($blacklisted[$r->caller])]),
                'page' => $page,
                'lastPage' => max(1, (int) ceil($total / $perPage)),
                'perPage' => $perPage,
                'total' => $total,
                'all' => $all,
                'upto' => $upto->utc()->toIso8601String(),
                'newer' => $newer,
            ],
        ]);
    }

    /** Appels signalés par l'agent aujourd'hui (pastille du menu). */
    public function reportedToday(): JsonResponse
    {
        $day = CarbonImmutable::now(self::TZ)->startOfDay();

        return response()->json(['count' => Call::excludeTests(DB::table('calls'))
            ->where('called_at', '>=', $day->utc())->where('called_at', '<', $day->addDay()->utc())
            ->whereRaw($this->condition('reported'))->count()]);
    }

    // ─── Outils ───────────────────────────────────────────────────────────────────

    /**
     * Période en jours de Paris : [début, fin, début comparé, fin comparée, en cours].
     * Jour : J-7 ; semaine (ISO) : S-1 ; 4 semaines (finissant par la semaine `end`) : les 4 d'avant.
     * Période en cours : la comparée s'arrête à la même durée écoulée (même heure).
     */
    private function period(Request $request, CarbonImmutable $now): array
    {
        $today = $now->startOfDay();
        $kind = $request->input('period');
        $week = fn ($w) => preg_match('/^(\d{4})-W(\d{2})$/', (string) $w, $m) ? $today->setISODate((int) $m[1], (int) $m[2])->startOfDay() : $today->startOfWeek();
        if ($kind === 'week') {
            $from = $week($request->input('week'));
            $span = 7;
        } elseif ($kind === 'weeks') {
            $from = $week($request->input('end'))->subWeeks(3);
            $span = 28;
        } else {
            $date = (string) $request->input('date');
            $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? CarbonImmutable::parse($date, self::TZ)->startOfDay() : $today;
            $span = 1;
        }
        if ($from->greaterThan($today)) { // jour à venir : aujourd'hui
            $from = $today;
        }
        $to = $from->addDays($span);
        $running = $to->greaterThan($now);
        // Décalage de la comparaison : J-7 pour un jour (même jour de la semaine), sinon la durée de la période
        $shift = $span === 1 ? 7 : $span;
        $prevFrom = $from->subDays($shift);
        $prevTo = $running ? $now->subDays($shift) : $to->subDays($shift);

        return [$from, $to, $prevFrom, $prevTo, $running];
    }

    /** Borne de la liste : celle demandée (page suivante, liste figée), sinon maintenant ; jamais après la fin de la période. */
    private function upto(?string $iso, CarbonImmutable $now, CarbonImmutable $to): CarbonImmutable
    {
        try {
            $u = $iso ? CarbonImmutable::parse($iso) : $now;
        } catch (\Throwable) {
            $u = $now;
        }

        return $u->greaterThan($to) ? $to : $u;
    }

    /** Recherche : un numéro (règle de la page Appels : chiffres seuls, +33 / 0033 / 0 retirés) ou un texte (marque, motifs). */
    private function search(?string $q): ?\Closure
    {
        $q = trim((string) $q);
        if ($q === '') {
            return null;
        }
        $digits = preg_replace('/[^\d+]/', '', $q);
        if (preg_match('/^[\d\s.+()-]+$/', $q) && strlen(preg_replace('/\D/', '', $digits)) >= 3) {
            $n = preg_replace('/^(\+33|0033|0)/', '', $digits);

            return fn (Builder $b) => $b->where('calls.caller', 'like', "%{$n}%");
        }
        $like = '%'.addcslashes($q, '%_\\').'%';
        // Motifs affichés avec les libellés du poste : chercher « oublié » trouve aussi le code client_forgot_to_hangup
        $codes = array_keys(array_filter(Motifs::LABELS, fn ($l) => mb_stripos($l, $q) !== false));

        return fn (Builder $b) => $b->where(fn ($w) => $w->where('calls.brand_name', 'like', $like)
            ->orWhere('calls.phone_agent_hangup_reason', 'like', $like)
            ->orWhere('calls.phone_reported_by_agent_reason', 'like', $like)
            ->when($codes, fn ($w) => $w->orWhereIn('calls.phone_agent_hangup_reason', $codes)->orWhereIn('calls.phone_reported_by_agent_reason', $codes))
            ->orWhere('calls.agent_name', 'like', $like));
    }

    private function csv(mixed $v): array
    {
        return array_values(array_filter(array_map('trim', is_array($v) ? $v : explode(',', (string) $v)), fn ($x) => $x !== ''));
    }

    /** Centre d'un agent : noms exacts d'abord, puis le préfixe le plus long (config/callcenters.php, sans les centres optionnels). */
    private function centerOf(?string $name): ?string
    {
        if (!$name) {
            return null;
        }
        static $centers = null;
        $centers ??= collect(config('callcenters'))->reject(fn ($c) => $c['optional'] ?? false);
        foreach ($centers as $key => $c) {
            if (in_array($name, $c['agents'] ?? [], true)) {
                return $key;
            }
        }
        $best = null;
        $length = 0;
        foreach ($centers as $key => $c) {
            foreach ($c['prefixes'] ?? [] as $prefix) {
                if (str_starts_with($name, $prefix) && strlen($prefix) > $length) {
                    [$best, $length] = [$key, strlen($prefix)];
                }
            }
        }

        return $best;
    }

    private function columns(array $available): array
    {
        return [
            'calls.id', 'calls.called_at', 'calls.agent_name', 'calls.called', 'calls.caller', 'calls.brand_name',
            'calls.duration_agent', 'calls.duration_transfer', 'calls.total_duration', 'calls.phone_answered_at', 'calls.record_agent', 'calls.record_transfer',
            ...CallCases::columns($available),
        ];
    }

    /** Un appel et ses cas, dans l'ordre du métier (comportement, puis audio). */
    private function row(object $r, array $available): array
    {
        return [
            'id' => $r->id,
            'at' => Carbon::parse($r->called_at, 'UTC')->toIso8601String(),
            'agent' => $r->agent_name,
            'center' => $this->centerOf($r->agent_name),
            'called' => $r->called,
            'caller' => $r->caller,
            'brand' => $r->brand_name,
            'duration_agent' => $r->duration_agent === null ? null : (int) $r->duration_agent,
            'total_duration' => $r->total_duration === null ? null : (int) $r->total_duration,
            // Décroché sans durée totale : appel pas encore terminé (ou durée jamais écrite) : ses durées ne sont pas finales
            'unfinished' => $r->phone_answered_at !== null && !$r->total_duration,
            'record_agent' => $r->record_agent ?: null,
            'record_transfer' => $r->record_transfer ?: null,
            'cases' => CallCases::list($r, $available),
        ];
    }

    private function condition(string $case): string
    {
        return CallCases::condition($case);
    }

    private function any(array $cases): string
    {
        return CallCases::any($cases);
    }

    private function availableCases(): array
    {
        return CallCases::available();
    }
}
