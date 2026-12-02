<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Support\Agents;
use App\Support\Motifs;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Appels à vérifier (plan docs/refonte/a-verifier/plan.md) : les appels à réécouter, un appel par ligne avec tous ses cas.
 * Cas de comportement (ce que l'agent a fait, à juger) :
 *   reported  signalé par l'agent (motif)
 *   hangup    raccroché par l'agent (motif obligatoire)
 *   blacklist appelant sur liste noire
 *   against   transféré à la marque au 1er appel, Backup conseillé (calls.transfer_against_advice, voxnode118 R3) : Backup
 *             était conseillé (premier appel de ce client pour la marque, ou numéro masqué), l'agent a transféré quand même
 *   recall    rappel sous 48 h transféré à la marque (calls.transfer_recall_to_brand, voxnode118 R3) : le client avait déjà
 *             appelé pour cette marque dans les 48 h ; le poste autorise alors le transfert. Les deux cas sont exclusifs et
 *             valent 0 sur Backup, une marque non transférable ou le 118 500
 * Audio (technique, rien n'est reproché à l'agent) : score < 3,6 ; médiocre de 3,1 à 3,5, dégradé sous 3,1 (Qualité ; le
 * score est enregistré à une décimale).
 * Période : jour, semaine civile ou 4 semaines, jours de Paris sur called_at ; comparée à J-7, S-1 ou aux 4 semaines
 * d'avant, coupée à la même heure quand la période est en cours.
 */
class CallReviewController extends Controller
{
    private const BEHAVIOUR = ['reported', 'hangup', 'blacklist', 'against', 'recall'];

    private const CASES = [...self::BEHAVIOUR, 'audio'];

    // Cas portés par une colonne que voxnode118 ajoute : absents tant que sa migration n'est pas passée
    private const OPTIONAL_COLUMNS = ['against' => 'transfer_against_advice', 'recall' => 'transfer_recall_to_brand'];

    // Premier jour où chaque cas est enregistré (jour de Paris) : avant, une comparaison mesurerait l'arrivée de la mesure,
    // pas les appels. Audio : premier appel noté (01/10 01:23) ; against / recall : colonnes de voxnode118 (R3, plan.md)
    private const RECORDED_SINCE = ['audio' => '2026-10-01', 'against' => '2026-11-09', 'recall' => '2026-11-07'];

    private const AUDIO_BAD = 3.6;

    private const AUDIO_DEGRADED = 3.1;

    private const PER_PAGES = [50, 100, 250];

    private const TZ = 'Europe/Paris';

    public function index(): Response
    {
        return Inertia::render('CallReview', [
            'today' => CarbonImmutable::now(self::TZ)->format('Y-m-d'),
            'centers' => collect(config('callcenters'))->reject(fn ($c) => $c['optional'] ?? false)
                ->map(fn ($c, $k) => ['value' => $k, 'label' => $c['label']])->values(),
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
            'since' => self::RECORDED_SINCE,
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

    /**
     * Fenêtre d'un appel : ses cas, son déroulé, le réseau (audio), l'appel précédent pour la même marque (rappel),
     * la journée de l'agent pour chacun de ses cas, l'appelant (liste noire, ses autres appels).
     */
    public function detail(int $id): JsonResponse
    {
        $available = $this->availableCases();
        $select = fn () => Call::excludeTests(DB::table('calls'))->leftJoin('blacklist', 'blacklist.id', '=', 'calls.blacklist_id');

        $call = $select()->where('calls.id', $id)->first([...$this->columns($available), 'calls.who_hangup', 'calls.platform']);
        abort_unless($call, 404);
        $row = $this->row($call, $available);
        $at = CarbonImmutable::parse($call->called_at, 'UTC');

        $history = $call->caller
            ? $select()->where('calls.caller', $call->caller)->where('calls.id', '!=', $id)->orderByDesc('calls.called_at')->limit(20)->get($this->columns($available))
                ->map(fn ($r) => $this->row($r, $available))
            : collect();

        // Rappel : l'appel précédent de cet appelant pour la même marque, dans les 48 h
        $previous = null;
        if (collect($row['cases'])->contains('key', 'recall') && $call->caller && $call->brand_name) {
            $p = $select()->where('calls.caller', $call->caller)->where('calls.brand_name', $call->brand_name)
                ->where('calls.called_at', '<', $at)->where('calls.called_at', '>=', $at->subHours(48))
                ->orderByDesc('calls.called_at')->first($this->columns($available));
            $previous = $p ? $this->row($p, $available) : null;
        }

        // Journée de l'agent (jour de Paris) : chaque cas, les décrochés, les mesurés et le score moyen
        $agentDay = null;
        if ($call->agent_name) {
            $day = $at->setTimezone(self::TZ)->startOfDay();
            $s = Call::excludeTests(DB::table('calls'))->where('agent_name', $call->agent_name)
                ->where('called_at', '>=', $day->utc())->where('called_at', '<', $day->addDay()->utc())
                ->selectRaw(implode(', ', [
                    ...array_map(fn ($c) => "SUM(CASE WHEN {$this->condition($c)} THEN 1 ELSE 0 END) AS `{$c}`", $available),
                    'SUM(CASE WHEN calls.phone_answered_at IS NOT NULL THEN 1 ELSE 0 END) AS answered',
                    'COUNT(calls.audio_quality) AS measured', 'AVG(calls.audio_quality) AS mos',
                ]))->first();
            $agentDay = collect($s)->map(fn ($v, $k) => $k === 'mos' ? ($v === null ? null : round((float) $v, 2)) : (int) $v)->all()
                + ['date' => $day->format('Y-m-d')];
        }

        return response()->json([
            'call' => $row + [
                'duration_transfer' => $call->duration_transfer === null ? null : (int) $call->duration_transfer,
                'who_hangup' => $call->who_hangup,
                'platform' => $call->platform === 'selfhosted' ? 'server' : 'voxnode',
                'answered' => $call->phone_answered_at !== null,
            ],
            'quality' => DB::table('call_quality')->where('call_id', $id)->first(['loss_pct', 'sent_loss_pct', 'jitter_median_ms', 'jitter_max_ms', 'rtt_avg_ms', 'rtt_max_ms']),
            'agentDay' => $agentDay,
            'previous' => $previous,
            'blacklist' => $this->blacklist($call->caller),
            'callerTotal' => $call->caller ? Call::excludeTests(DB::table('calls'))->where('caller', $call->caller)->count() : 0,
            'history' => $history,
        ]);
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

    /** Entrée de liste noire de l'appelant (la plus ancienne inscription : « depuis le … », glossaire) ; date en ISO (UTC). */
    private function blacklist(?string $caller): ?array
    {
        $entry = $caller ? DB::table('blacklist')->where('phonenumber', $caller)->orderBy('created_at')->orderBy('id')->first(['note', 'source', 'created_at']) : null;

        return $entry ? [
            'note' => $entry->note,
            'source' => $entry->source,
            'created_at' => $entry->created_at ? Carbon::parse($entry->created_at, 'UTC')->toIso8601String() : null,
        ] : null;
    }

    private function columns(array $available): array
    {
        return [
            'calls.id', 'calls.called_at', 'calls.agent_name', 'calls.called', 'calls.caller', 'calls.brand_name', 'calls.brand_phonenumber',
            'calls.duration_agent', 'calls.duration_transfer', 'calls.total_duration', 'calls.phone_answered_at', 'calls.record_agent', 'calls.record_transfer', 'calls.audio_quality',
            'calls.phone_reported_by_agent', 'calls.phone_reported_by_agent_reason', 'calls.phone_agent_hangup', 'calls.phone_agent_hangup_reason',
            'calls.blacklist_id', 'blacklist.note as blacklist_note',
            ...collect(self::OPTIONAL_COLUMNS)->only($available)->map(fn ($column) => "calls.{$column}")->values()->all(),
        ];
    }

    /** Un appel et ses cas, dans l'ordre du métier (comportement, puis audio). */
    private function row(object $r, array $available): array
    {
        $backup = $this->backupNumber();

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
            'cases' => array_values(array_filter([
                $r->phone_reported_by_agent ? ['key' => 'reported', 'detail' => $r->phone_reported_by_agent_reason] : null,
                $r->phone_agent_hangup ? ['key' => 'hangup', 'detail' => $r->phone_agent_hangup_reason] : null,
                $r->blacklist_id ? ['key' => 'blacklist', 'detail' => $r->blacklist_note] : null,
                // Renvoyé au service interne quand la marque n'était pas joignable par notre serveur (numéro de BACKUP)
                in_array('against', $available, true) && $r->transfer_against_advice
                    ? ['key' => 'against', 'toInternal' => $backup !== null && str_ends_with((string) $r->brand_phonenumber, $backup)]
                    : null,
                in_array('recall', $available, true) && $r->transfer_recall_to_brand ? ['key' => 'recall'] : null,
                $r->audio_quality !== null && $r->audio_quality < self::AUDIO_BAD ? ['key' => 'audio', 'mos' => (float) $r->audio_quality] : null,
            ])),
        ];
    }

    private function condition(string $case): string
    {
        return match ($case) {
            'reported' => 'calls.phone_reported_by_agent = 1',
            'hangup' => 'calls.phone_agent_hangup = 1',
            'blacklist' => 'calls.blacklist_id IS NOT NULL',
            'against' => 'calls.transfer_against_advice = 1',
            'recall' => 'calls.transfer_recall_to_brand = 1',
            'audio' => 'calls.audio_quality < '.self::AUDIO_BAD,
        };
    }

    /** Au moins un des cas ; aucun cas = aucun appel. */
    private function any(array $cases): string
    {
        return $cases ? '('.implode(' OR ', array_map(fn ($c) => $this->condition($c), $cases)).')' : '0 = 1';
    }

    /** Cas proposés : tous, sauf ceux dont la colonne (ajoutée par voxnode118) n'existe pas encore ; vérifié une fois par heure. */
    private function availableCases(): array
    {
        return array_values(array_filter(self::CASES, fn ($c) => !isset(self::OPTIONAL_COLUMNS[$c])
            || Cache::remember('calls:has-'.self::OPTIONAL_COLUMNS[$c], 3600, fn () => Schema::hasColumn('calls', self::OPTIONAL_COLUMNS[$c]))));
    }

    /** Numéro de la marque BACKUP, sans indicatif, pour reconnaître un transfert vers elle (fin du numéro). */
    private function backupNumber(): ?string
    {
        static $n = false;
        if ($n === false) {
            $number = DB::table('brands')->where('name', 'BACKUP')->value('phonenumber');
            $n = $number ? substr(preg_replace('/\D/', '', $number), -9) : null;
        }

        return $n;
    }
}
