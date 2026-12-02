<?php

namespace App\Http\Controllers;

use Carbon\CarbonInterface as Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon as Date;
use Illuminate\Support\Collection;
use App\Models\Call;
use App\Support\Agents;
use App\Support\CallCases;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Alertes agents : quel agent pose problème, et de quelle façon. Deux familles :
 *   behaviour  ce que l'agent aurait pu éviter : missed, reload, closed, phone, pin, hangup, transfer, hold ; un événement
 *              comportement inconnu va dans other (jamais perdu)
 *   technical  ce qui ne vient pas de lui (réseau, navigateur, serveurs), jamais reproché : lost, breaker, ghost,
 *              restart, net, page, mic, unpause, unverified ; plus les incidents collectifs (tous les agents à la fois)
 * Source : presence_events (voxnode118, docs/presence.md), une ligne par fait de présence ; family = 'info' jamais
 * affiché ; phone et pin sont calculés sur les changements d'état (state_from ≠ state_to) qui durent 2 min ou plus.
 * Avant la première ligne de presence_events (et tant que la table n'existe pas) : l'ancienne lecture d'agent_logs,
 * rangée dans les mêmes sortes ; un même jour n'a qu'une source.
 * Raccroché par l'agent (hangup) : une seule source, l'appel (calls.phone_agent_hangup = 1, hors appels de test, jour de Paris
 * sur called_at), même définition qu'À vérifier (App\Support\CallCases) ; l'événement agent_hangup du journal de présence
 * ne donne que l'heure exacte et la durée écoulée, quand il existe (voir hangups).
 * Les comptes de test (test01…, testeur de softphone) sont rangés dans le centre « Test ».
 */
class AgentAlertController extends Controller
{
    private const KINDS = [
        'behaviour' => ['missed', 'reload', 'closed', 'phone', 'pin', 'hangup', 'transfer', 'hold', 'other'],
        'technical' => ['lost', 'breaker', 'ghost', 'restart', 'net', 'page', 'mic', 'unpause', 'unverified'],
    ];

    // Événements techniques par sorte ; toute autre ligne technique va dans « page » (rien n'est perdu)
    private const TECHNICAL_EVENTS = [
        'lost' => ['ring_not_received', 'ring_late', 'ring_end_not_seen', 'ring_too_long', 'ring_refused_busy'],
        'breaker' => ['technical_circuit_breaker'],
        'ghost' => ['ghost_call_released'],
        'restart' => ['phone_not_registered'],
        'net' => ['silent_while_working', 'silent_on_pin', 'phone_down'],
        // page_left_in_call en technique : la page tenait un appel et le navigateur a planté (detail.crashed)
        'page' => ['js_error', 'stalled', 'frozen', 'ring_lost_page_crashed', 'page_reloaded_after_crash', 'page_left_in_call'],
        'mic' => ['microphone_unavailable', 'ringtone_blocked', 'answer_failed'],
        // Échec de pause sur le serveur : pause pas levée, fin pas enregistrée, ou fin d'une pause dont le serveur n'avait pas reçu le début
        'unpause' => ['unpause_failed', 'break_end_without_break'],
        'unverified' => ['ring_unverifiable', 'missed_ring_not_seen'],
    ];

    // Types que l'ancienne source (agent_logs) relève : les autres n'y existent pas (« — », pas « 0 »)
    private const LEGACY_KINDS = ['missed', 'reload', 'page', 'unpause', 'unverified', 'hangup'];

    // Types lus sur les appels, pas dans le journal de présence : relevés quelle que soit la source de la période
    private const CALL_KINDS = ['hangup'];

    private const COLLECTIVE = ['collective_silence', 'collective_ring_failure'];

    // Durée à partir de laquelle un téléphone laissé éteint ou un écran PIN non retapé devient une alerte
    private const LONG_STATE = 120;

    private const PER_PAGES = [50, 100, 250, 500, 1000];

    public function index(): Response
    {
        return Inertia::render('AgentAlerts', [
            'today' => now('Europe/Paris')->format('Y-m-d'),
            // Début du journal de présence : le squelette de la page prévoit avec lui les colonnes et la comparaison de la
            // période (revue D2 de la finition 3)
            'presenceFrom' => $this->presenceStart()?->copy()->setTimezone('Europe/Paris')->toDateString(),
            'centers' => collect(config('callcenters'))->reject(fn ($c) => $c['optional'] ?? false)
                ->map(fn ($c, $key) => ['value' => $key, 'label' => $c['label']])->values()
                ->push(['value' => 'test', 'label' => 'Test']),
            // Pastille Agent : identifiant et prénom (la page écrit « dedi031 Léontine », lib/calls.js agentFull)
            'agents' => collect(Agents::names())->sortKeys()
                ->map(fn ($name, $id) => ['value' => $id, 'name' => $name])->values(),
        ]);
    }

    /**
     * La page, pour la période et les filtres de l'adresse :
     *   kinds    chaque type des deux familles : nombre, nombre de la période comparée, agents touchés (filtres Centre et
     *            Agent, jamais le filtre Alerte) ; workers : agents ayant travaillé (au moins une période de travail)
     *   ranking  agents ayant au moins une alerte de la famille (ou des types filtrés) : chaque type, total de chaque
     *            famille, total comparé de la famille, décrochés, travail, pauses
     *   items    liste de la famille (et des types filtrés), 50 par page ; incidents : collectifs, tous centres
     * Sans choix de centre, les comptes de test sont exclus (« Test » se choisit).
     */
    public function data(Request $request): JsonResponse
    {
        // 4 semaines d'avant presence_events : l'ancienne lecture d'agent_logs (période et période comparée) dépasse 30 s
        set_time_limit(120);
        $p = $this->range($request);
        $family = $request->input('family') === 'technical' ? 'technical' : 'behaviour';
        $kinds = array_values(array_intersect(self::KINDS[$family], $this->list($request, 'kinds')));
        $keep = $this->keeper($request);

        $all = $this->alerts($p['from'], $p['to']);
        $alerts = $all['alerts']->filter($keep)->values();
        // Période comparée coupée à la même heure ; un téléphone éteint ou un écran PIN n'y compte que s'il atteignait
        // déjà 2 min à cette heure (comme aujourd'hui, où un état plus court n'est pas encore une alerte ; revue A7)
        $cut = $p['cmpCut']->getTimestamp();
        $cmp = $p['comparable'] ? $this->alerts($p['cmpFrom'], $p['cmpTo'])['alerts']
            ->filter(fn ($a) => strtotime($a['cutAt'] ?? $a['at']) < $cut)
            ->filter(fn ($a) => !in_array($a['kind'], ['phone', 'pin'], true) || min((int) ($a['detail']['seconds'] ?? 0), $cut - strtotime($a['at'])) >= self::LONG_STATE)
            ->filter($keep)->values() : null;

        $workerNames = $this->workers($p['from'], $p['to'], $keep, $alerts->pluck('agent')->unique()->values()->all());
        $workers = $workerNames->count();
        $kindStats = collect(self::KINDS)->flatten()->mapWithKeys(fn ($k) => [$k => [
            'n' => $alerts->where('kind', $k)->count(),
            'cmp' => $cmp?->where('kind', $k)->count(),
            'agents' => $alerts->where('kind', $k)->pluck('agentId')->unique()->count(),
        ]]);
        $famStats = collect(self::KINDS)->map(fn ($list, $f) => [
            'n' => $alerts->where('family', $f)->count(),
            'cmp' => $cmp?->where('family', $f)->count(),
            'agents' => $alerts->where('family', $f)->pluck('agentId')->unique()->count(),
        ]);

        // Classement : agents ayant au moins une alerte de la famille (ou des types filtrés)
        $shown = $alerts->where('family', $family)->when($kinds, fn ($c) => $c->whereIn('kind', $kinds))->values();
        $ids = $shown->pluck('agentId')->unique()->values()->all();
        $byAgent = $alerts->groupBy('agentId');
        $cmpBy = $cmp?->where('family', $family)->groupBy('agentId');
        $answered = $this->answered($ids, $p['from'], $p['to']);
        [$work, $breaks] = $this->workAndBreaks($ids, $p['from'], $p['to']);
        // Période comparée : un agent qui n'y a ni travaillé ni eu d'alerte n'a pas de valeur comparée (« — », pas 0 ; revue A6)
        $cmpWork = $cmpBy === null ? [] : $this->workAndBreaks($ids, $p['cmpFrom'], $p['cmpCut'], false)[0];
        $names = $ids ? DB::table('agents')->whereIn('id', $ids)->pluck('name', 'id') : collect();
        $ranking = collect($ids)->map(function ($id) use ($byAgent, $cmpBy, $cmpWork, $family, $answered, $work, $breaks, $names) {
            $list = $byAgent[$id];
            $first = $list->first();

            return [
                'agent' => $first['agent'],
                'name' => $names[$id] ?? null,
                'center' => $first['center'],
                'counts' => collect(self::KINDS[$family])->mapWithKeys(fn ($k) => [$k => $list->where('kind', $k)->count()]),
                'behaviour' => $list->where('family', 'behaviour')->count(),
                'technical' => $list->where('family', 'technical')->count(),
                'cmp' => $cmpBy === null || (!isset($cmpBy[$id]) && !($cmpWork[$id] ?? 0)) ? null : ($cmpBy[$id] ?? collect())->count(),
                'answered' => $answered[$id] ?? 0,
                'workSec' => $work[$id] ?? 0,
                'breakSec' => $breaks[$id] ?? 0,
            ];
        })->values();

        // Par centre (rangées sous la ligne Total du classement, revue O2 de la finition 3) : agents ayant travaillé et
        // alertes de la famille sur la période comparée (tous les agents du centre, comme Par type d'alerte filtré)
        $byCenter = $workerNames->groupBy(fn ($name) => $this->centerOf((string) $name) ?? '')
            ->map(fn ($names, $c) => ['center' => $c ?: null, 'workers' => $names->count(), 'cmp' => $cmp?->where('family', $family)->where('center', $c ?: null)->count()])
            ->sortBy('center')->values();

        // Liste : la plus récente d'abord (revue N3 du tour 3, finition 1 : D1) ; nombre par page au choix (ListPager)
        $per = in_array((int) $request->input('per_page'), self::PER_PAGES, true) ? (int) $request->input('per_page') : self::PER_PAGES[0];
        $page = max(1, (int) $request->input('page', 1));
        $list = $shown->sortByDesc(fn ($a) => [$a['at'], (string) $a['id']])->values();
        $names = $names->union(DB::table('agents')->whereIn('id', $list->slice(($page - 1) * $per, $per)->pluck('agentId')->unique()->values())->pluck('name', 'id'));

        return response()->json([
            'meta' => [
                'from' => $p['from']->copy()->setTimezone('Europe/Paris')->toDateString(),
                'to' => $p['to']->copy()->setTimezone('Europe/Paris')->subDay()->toDateString(),
                'cmpFrom' => $p['cmpFrom']->copy()->setTimezone('Europe/Paris')->toDateString(),
                'cmpTo' => $p['cmpTo']->copy()->setTimezone('Europe/Paris')->subSecond()->toDateString(),
                'until' => $p['cut'] ? $p['cut']->copy()->setTimezone('Europe/Paris')->format('H:i') : null,
                'comparable' => $p['comparable'],
                'today' => $p['today'],
                // Types relevés sur la période (ancienne source : une partie seulement) ; début du journal de présence
                'measured' => $p['source'] === 'legacy' ? self::LEGACY_KINDS : collect(self::KINDS)->flatten()->all(),
                // Période qui contient le jour de bascule : types que l'ancien journal ne relevait pas (comptés à partir de presenceFrom)
                'partial' => $p['source'] === 'mixed' ? array_values(array_diff(collect(self::KINDS)->flatten()->all(), self::LEGACY_KINDS, self::CALL_KINDS)) : [],
                'presenceFrom' => $this->presenceStart()?->copy()->setTimezone('Europe/Paris')->toDateString(),
            ],
            'workers' => $workers,
            'centers' => $byCenter,
            'kinds' => $kindStats,
            'families' => $famStats,
            'ranking' => $ranking,
            'incidents' => $all['incidents'],
            'items' => $list->slice(($page - 1) * $per, $per)->map(fn ($a) => $a + ['name' => $names[$a['agentId']] ?? null])->values(),
            'page' => $page,
            'perPage' => $per,
            'lastPage' => max(1, (int) ceil($list->count() / $per)),
            'total' => $list->count(),
        ]);
    }

    /**
     * Fenêtre d'un agent : la période en chiffres (travail, dont en appel, pauses par type, décrochés, manqués, alertes
     * par famille), jour par jour (sur plusieurs jours), et le fil d'un jour (alertes des deux familles, pauses, début
     * de journée), le plus récent d'abord, au plus 200 lignes.
     */
    public function agent(Request $request): JsonResponse
    {
        $name = (string) $request->input('agent');
        abort_unless(preg_match('/^[A-Za-z0-9_-]{1,40}$/', $name), 422);
        $p = $this->range($request);
        $agent = DB::table('agents')->where('voxnode_username', $name)->first(['id', 'name']);
        abort_unless($agent, 404);
        $agentId = (int) $agent->id;
        [$from, $to] = [$p['from'], $p['to']];

        $alerts = $this->read($from, $to, $agentId)['alerts'];
        $seconds = fn ($a) => $this->periodSeconds($a, $to);
        $breaks = $this->attendanceRows([$agentId], $from, $to, 'break');
        $works = $this->attendanceRows([$agentId], $from, $to, 'work');
        // Travail et pauses : périodes coupées à minuit et fusionnées (voir spans) ; une pause ne compte pas pendant le travail
        $workSpans = $this->spans($works, $from, $to);
        $breakSpans = $this->minus($this->spans($breaks, $from, $to), $workSpans);
        $calls = $this->callsQuery([$agentId], $from, $to)->get(['phone_answered_at', 'phone_duration_agent', 'duration_agent']);
        $dayOf = fn ($utc) => Date::parse($utc, 'UTC')->setTimezone('Europe/Paris')->toDateString();

        // Jour par jour (plusieurs jours) : chaque jour de la période jusqu'à aujourd'hui, même vide
        $days = [];
        if ($p['kind'] !== 'day') {
            $byDay = $alerts->groupBy(fn ($a) => $dayOf($a['at']));
            $last = min($to->getTimestamp(), time());
            for ($d = $from->copy()->setTimezone('Europe/Paris'); $d->getTimestamp() < $last; $d = $d->addDay()) {
                $key = $d->toDateString();
                $list = $byDay[$key] ?? collect();
                [$a, $b] = [$d->getTimestamp(), $d->copy()->addDay()->getTimestamp()];
                $days[] = [
                    'date' => $key,
                    'counts' => collect(self::KINDS)->flatten()->mapWithKeys(fn ($k) => [$k => $list->where('kind', $k)->count()]),
                    'answered' => $calls->filter(fn ($c) => $dayOf($c->phone_answered_at) === $key)->count(),
                    'workSec' => $this->spanSeconds($workSpans, $a, $b),
                    'breakSec' => $this->spanSeconds($breakSpans, $a, $b),
                ];
            }
        }

        // Déroulé d'un jour : le jour demandé (plusieurs jours) ou la période (un jour), dans l'ordre chronologique (revue N3, tour 3)
        $day = $p['kind'] === 'day' ? $dayOf($from->toDateTimeString()) : (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('day')) ? $request->input('day') : null);
        $items = collect();
        $count = 0;
        if ($day) {
            $info = collect();
            // Période de travail ou pause commencée la veille et finie après minuit : sa partie de ce jour, comptée dans
            // Travail ou Pauses, en tête du déroulé (« Suite de la veille », jusqu'à 00:05 ; revue O1, finition 2)
            $d0 = Date::parse($day, 'Europe/Paris')->startOfDay();
            $d1 = $d0->copy()->addDay();
            $carry = function ($rows, string $kind) use ($info, $dayOf, $day, $d0, $d1) {
                foreach ($rows as $i => $r) {
                    if ($dayOf($r->created_at) >= $day) {
                        continue;
                    }
                    $end = $r->ended_at ? Date::parse($r->ended_at, 'UTC') : null;
                    if ($end !== null && $end->lessThanOrEqualTo($d0)) {
                        continue;
                    }
                    $until = $end === null ? null : ($end->greaterThan($d1) ? $d1 : $end);
                    $info->push(['id' => "carry-{$kind}-{$i}", 'family' => 'info', 'kind' => $kind, 'at' => $d0->copy()->utc()->toIso8601String(), 'detail' => [
                        'carry' => true, 'type' => $r->type, 'until' => $until?->copy()->utc()->toIso8601String(),
                        'seconds' => $until ? $until->getTimestamp() - $d0->getTimestamp() : null,
                    ]]);
                }
            };
            $carry($works, 'carry');
            $carry($breaks, 'break');
            $first = $works->first(fn ($w) => $dayOf($w->created_at) === $day);
            if ($first) {
                $info->push(['id' => 'start-'.$day, 'family' => 'info', 'kind' => 'start', 'at' => $this->iso($first->created_at), 'detail' => []]);
            }
            // Fin de journée : fin de la dernière période de travail commencée ce jour-là, si elle est fermée (nextDay : après minuit)
            $lastWork = $works->filter(fn ($w) => $dayOf($w->created_at) === $day)->last();
            if ($lastWork?->ended_at) {
                $info->push(['id' => 'end-'.$day, 'family' => 'info', 'kind' => 'end', 'at' => $this->iso($lastWork->ended_at), 'detail' => ['nextDay' => $dayOf($lastWork->ended_at) !== $day]]);
            }
            foreach ($breaks as $i => $b) {
                if ($dayOf($b->created_at) === $day) {
                    $info->push(['id' => 'break-'.$i, 'family' => 'info', 'kind' => 'break', 'at' => $this->iso($b->created_at), 'detail' => [
                        'type' => $b->type, 'until' => $b->ended_at ? $this->iso($b->ended_at) : null, 'seconds' => $seconds($b),
                    ]]);
                }
            }
            $all = $alerts->filter(fn ($a) => $dayOf($a['at']) === $day)->concat($info)->sortBy(fn ($a) => [$a['at'], (string) $a['id']])->values();
            $count = $all->where('family', '!=', 'info')->count();
            $items = $all->take(200)->values();
        }

        return response()->json([
            'agent' => $name,
            'name' => $agent->name,
            'center' => $this->centerOf($name),
            'workSec' => $this->spanSeconds($workSpans),
            'inCallSec' => (int) $calls->sum(fn ($c) => (int) ($c->phone_duration_agent ?? $c->duration_agent ?? 0)),
            'breakSec' => $this->breakTypes($breaks, $workSpans, $from, $to),
            'answered' => $calls->count(),
            'counts' => collect(self::KINDS)->flatten()->mapWithKeys(fn ($k) => [$k => $alerts->where('kind', $k)->count()]),
            'days' => $days,
            'day' => $day,
            'items' => $items,
            'itemsTotal' => $count,
        ]);
    }

    // ─── Période et filtres ───────────────────────────────────────────────────────

    /**
     * Période de l'adresse, en jours de Paris (bornes UTC) : day (date), week (semaine ISO), weeks (4 semaines finissant
     * par end). Période comparée : J-7, S-1 ou les 4 semaines d'avant, coupée à la même heure quand la période contient
     * maintenant (cut, à la minute). comparable : les deux périodes ont la même source (agent_logs ou presence_events).
     */
    private function range(Request $request): array
    {
        $tz = 'Europe/Paris';
        $now = now($tz);
        $kind = in_array($request->input('period'), ['week', 'weeks'], true) ? $request->input('period') : 'day';
        $isoMonday = function (?string $w) use ($now, $tz) {
            if (preg_match('/^(\d{4})-W(\d{2})$/', (string) $w, $m)) {
                return Date::now($tz)->setISODate((int) $m[1], (int) $m[2])->startOfDay();
            }

            return $now->copy()->startOfWeek()->startOfDay();
        };
        if ($kind === 'week') {
            $from = $isoMonday($request->input('week'));
            $to = $from->copy()->addDays(7);
            $shift = 7;
        } elseif ($kind === 'weeks') {
            $end = $isoMonday($request->input('end'));
            $from = $end->copy()->subDays(21);
            $to = $end->copy()->addDays(7);
            $shift = 28;
        } else {
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('date')) ? $request->input('date') : $now->toDateString();
            $from = Date::parse($date, $tz)->startOfDay();
            $to = $from->copy()->addDay();
            $shift = 7;
        }
        $cut = $to->greaterThan($now) ? $now->copy()->startOfMinute() : null;
        $cmpFrom = $from->copy()->subDays($shift);
        $cmpTo = $to->copy()->subDays($shift);
        $cmpCut = $cut ? $cut->copy()->subDays($shift) : $cmpTo;

        return [
            'kind' => $kind,
            'from' => $from->utc(), 'to' => $to->utc(), 'cut' => $cut?->utc(),
            'cmpFrom' => $cmpFrom->utc(), 'cmpTo' => $cmpTo->utc(), 'cmpCut' => $cmpCut->utc(),
            'today' => $cut !== null,
            'source' => $this->source($from, $to),
            'comparable' => $this->source($from, $to) === $this->source($cmpFrom, $cmpTo) && $this->source($from, $to) !== 'mixed',
        ];
    }

    /** Source des alertes d'une période : presence_events, agent_logs, ou les deux (jour de bascule dedans). */
    private function source(Carbon $from, Carbon $to): string
    {
        $start = $this->presenceStart();
        if ($start === null || !$start->lessThan($to)) {
            return 'legacy';
        }

        return $start->lessThanOrEqualTo($from) ? 'presence' : 'mixed';
    }

    /** Liste « a,b,c » de l'adresse. */
    private function list(Request $request, string $key): array
    {
        return array_values(array_filter(explode(',', (string) $request->input($key, ''))));
    }

    /** Filtres Centre (sans choix : tous sauf Test) et Agent, appliqués à une alerte. */
    private function keeper(Request $request): \Closure
    {
        $centers = $this->list($request, 'centers');
        $agents = $this->list($request, 'agents');

        return fn ($a) => ($centers ? in_array($a['center'], $centers, true) : $a['center'] !== 'test')
            && (!$agents || in_array($a['agent'], $agents, true));
    }

    /**
     * Agents ayant travaillé sur la période, avec les filtres Centre et Agent : une période de travail qui chevauche la
     * période (commencée la veille au soir comprise), plus les agents qui ont eu une alerte (la part ne dépasse jamais 100 %).
     * Rend leurs identifiants (comptés en tout et par centre).
     */
    private function workers(Carbon $from, Carbon $to, \Closure $keep, array $alerted): Collection
    {
        return DB::table('agent_attendances as t')->join('agents as a', 'a.id', '=', 't.agent_id')
            ->where('t.action', 'work')->whereNull('t.deleted_at')
            ->where('t.created_at', '<', $to)->where('t.created_at', '>=', $from->copy()->subDay())
            ->where(fn ($q) => $q->whereNull('t.ended_at')->orWhere('t.ended_at', '>', $from))
            ->get(['a.voxnode_username', 't.created_at', 't.ended_at'])
            // Au moins 1 min de travail dans la période : la fin, après minuit, d'une période de la veille ne compte pas (revue A9)
            ->filter(fn ($r) => $this->spanSeconds($this->spans(collect([$r]), $from, $to)) >= 60)
            ->pluck('voxnode_username')
            ->filter(fn ($name) => $keep(['agent' => $name, 'center' => $this->centerOf((string) $name)]))
            ->concat($alerted)->unique()->values();
    }

    // ─── Lecture ──────────────────────────────────────────────────────────────────

    /** Alertes de [$from, $to), tous agents : relues au plus une fois par minute et par période. */
    private function alerts(Carbon $from, Carbon $to): array
    {
        $read = Cache::remember("agent_alerts:v5:{$from->timestamp}:{$to->timestamp}", 60, function () use ($from, $to) {
            $r = $this->read($from, $to);

            return ['alerts' => $r['alerts']->all(), 'incidents' => $r['incidents']];
        });

        return ['alerts' => collect($read['alerts']), 'incidents' => $read['incidents']];
    }

    /**
     * Alertes de [$from, $to) (d'un seul agent si $agentId) : presence_events à partir du jour de sa première ligne,
     * agent_logs avant ; un même jour n'a qu'une source.
     */
    private function read(Carbon $from, Carbon $to, ?int $agentId = null): array
    {
        $start = $this->presenceStart();
        // Jour de bascule ramené dans [$from, $to]
        $split = $start === null ? $to : ($start->lessThan($from) ? $from : ($start->greaterThan($to) ? $to : $start));
        $legacy = $from->lessThan($split) ? $this->readLogs($from, $split, $agentId) : collect();
        $presence = $split->lessThan($to) ? $this->readPresence($split, $to, $agentId) : ['alerts' => collect(), 'incidents' => []];

        $alerts = $legacy->concat($presence['alerts']);
        $hangups = $this->hangups($from, $to, $agentId, $alerts->where('kind', 'hangup'));

        return ['alerts' => $alerts->where('kind', '!=', 'hangup')->concat($hangups)->values(), 'incidents' => $presence['incidents']];
    }

    /**
     * Raccrochés par l'agent de [$from, $to) : les appels (calls.phone_agent_hangup = 1, hors appels de test, sur called_at),
     * comme À vérifier (App\Support\CallCases::condition('hangup')). Heure : celle de l'événement agent_hangup du journal de
     * présence relié à l'appel, sinon le début de l'appel ; durée écoulée : celle de
     * l'événement, sinon la durée avec l'agent. Motif : calls.phone_agent_hangup_reason.
     */
    private function hangups(Carbon $from, Carbon $to, ?int $agentId, Collection $events): Collection
    {
        $byCall = $events->filter(fn ($a) => $a['callId'] !== null)->keyBy('callId');

        return Call::excludeTests(DB::table('calls'))
            ->join('agents as a', 'a.voxnode_username', '=', 'calls.agent_name')
            ->where('calls.called_at', '>=', $from)->where('calls.called_at', '<', $to)
            ->whereRaw(CallCases::condition('hangup'))
            ->when($agentId !== null, fn ($q) => $q->where('a.id', $agentId))
            ->orderBy('calls.called_at')
            ->get(['calls.id', 'calls.called_at', 'calls.phone_ended_at', 'calls.duration_agent', 'calls.phone_agent_hangup_reason', 'a.id as agent_id', 'a.voxnode_username'])
            ->map(function ($c) use ($byCall) {
                $e = $byCall[$c->id] ?? null;
                $at = $e ? Date::parse($e['at'])->utc()->format('Y-m-d H:i:s') : $c->called_at;
                $alert = $this->alert('call-'.$c->id, (int) $c->agent_id, $c->voxnode_username, 'hangup', $at, [
                    'event' => 'agent_hangup',
                    'after_s' => $e['detail']['after_s'] ?? ($c->duration_agent === null ? null : (int) $c->duration_agent),
                    'reason' => $c->phone_agent_hangup_reason,
                ]);
                $alert['callId'] = $c->id;
                // Période comparée coupée à la même heure : sur le début de l'appel, comme À vérifier
                $alert['cutAt'] = $this->iso($c->called_at);

                return $alert;
            });
    }

    /** Début (UTC) du jour de Paris de la première ligne de presence_events ; null tant que la table est absente ou vide. */
    private function presenceStart(): ?Carbon
    {
        $first = Cache::remember('presence_events:first_day', 3600, function () {
            if (!Schema::hasTable('presence_events')) {
                return null;
            }
            $at = DB::table('presence_events')->min('at');

            return $at ? Date::parse($at, 'UTC')->setTimezone('Europe/Paris')->startOfDay()->utc()->toIso8601String() : null;
        });

        return $first ? Date::parse($first) : null;
    }

    private function readPresence(Carbon $from, Carbon $to, ?int $agentId): array
    {
        $events = DB::table('presence_events as e')
            ->join('agents as a', 'a.id', '=', 'e.agent_id')
            ->when($agentId !== null, fn ($q) => $q->where('e.agent_id', $agentId))
            ->where('e.at', '>=', $from)->where('e.at', '<', $to)
            ->whereIn('e.family', ['behaviour', 'technical'])
            ->orderBy('e.at')
            ->get(['e.id', 'e.agent_id', 'e.at', 'e.event', 'e.family', 'e.detail', 'a.voxnode_username']);

        // Une même sonnerie écrite deux fois (voxnode118, réponse L1) : un ring_late qui porte l'identifiant d'appel d'un
        // answer_failed du même agent n'est pas compté ; l'answer_failed reste (Micro ou sonnerie)
        $refs = fn (array $d) => array_values(array_filter(array_map(fn ($k) => isset($d[$k]) && is_scalar($d[$k]) && $d[$k] !== '' ? (string) $d[$k] : null, ['call_id', 'uid', 'call'])));
        $failed = [];
        foreach ($events as $e) {
            if ($e->event === 'answer_failed') {
                foreach ($refs(json_decode((string) $e->detail, true) ?: []) as $r) {
                    $failed[$e->agent_id.'|'.$r] = true;
                }
            }
        }

        $alerts = collect();
        $collective = collect();
        foreach ($events as $e) {
            $detail = json_decode((string) $e->detail, true) ?: [];
            if (in_array($e->event, self::COLLECTIVE, true)) {
                $collective->push(['at' => strtotime($e->at), 'event' => $e->event, 'detail' => $detail]);

                continue;
            }
            if ($e->event === 'ring_late' && collect($refs($detail))->contains(fn ($r) => isset($failed[$e->agent_id.'|'.$r]))) {
                continue;
            }
            $alerts->push($this->alert($e->id, $e->agent_id, $e->voxnode_username, $this->presenceKind($e->event, $e->family, $detail), $e->at,
                ['event' => $e->event] + array_intersect_key($detail, array_flip([
                    'ring_s', 'from', 'how', 'value', 'state', 'reason', 'after_s', 'brand', 'number', 'page_ring_s', 'ring_ms', 'misses', 'hold_s', 'by', 'crashed', 'key', 'during',
                ]))));
        }

        return ['alerts' => $this->withCalls($alerts, $events)->concat($this->longStates($from, $to, $agentId)), 'incidents' => $this->incidents($collective)];
    }

    /**
     * Appel concerné par chaque alerte (callId, lien vers la fiche de l'appel), en trois requêtes pour toute la liste :
     *   1. detail.call_id → calls.id ;
     *   2. sinon detail.uid ou detail.call → calls.voxnode_id = uid ou 'pbx-' || uid (notre serveur préfixe, Voxnode non),
     *      le plus récent ;
     *   3. sinon, pour page_left_in_call et reload_blocked pendant un appel (événements d'avant l'identifiant) : l'appel de
     *      l'agent décroché avant l'alerte et pas fini plus de 5 s avant, le plus récent, dans les 2 h.
     * Rien de trouvé : pas de lien (jamais deviné).
     */
    private function withCalls(Collection $alerts, Collection $events): Collection
    {
        $details = $events->mapWithKeys(fn ($e) => [$e->id => json_decode((string) $e->detail, true) ?: []]);
        $ref = fn ($a, $field) => isset($details[$a['id']][$field]) && is_scalar($details[$a['id']][$field]) ? (string) $details[$a['id']][$field] : null;

        $ids = $alerts->map(fn ($a) => $ref($a, 'call_id'))->filter(fn ($v) => ctype_digit((string) $v))->unique()->values();
        $known = $ids->isEmpty() ? collect() : DB::table('calls')->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (string) $id)->flip();

        $uids = $alerts->map(fn ($a) => $ref($a, 'uid') ?? $ref($a, 'call'))->filter()->unique()->values();
        $byUid = [];
        if ($uids->isNotEmpty()) {
            DB::table('calls')->whereIn('voxnode_id', $uids->concat($uids->map(fn ($u) => 'pbx-'.$u)))->orderBy('id')
                ->get(['id', 'voxnode_id'])->each(function ($c) use (&$byUid) {
                    $byUid[preg_replace('/^pbx-/', '', $c->voxnode_id)] = $c->id;
                });
        }

        $inCall = fn ($a) => $a['detail']['event'] === 'page_left_in_call' || ($a['detail']['event'] === 'reload_blocked' && ($a['detail']['during'] ?? null) === 'call');
        $guess = $alerts->filter(fn ($a) => $inCall($a) && !$ref($a, 'call_id') && !$ref($a, 'uid') && !$ref($a, 'call'));
        $guessIds = $guess->pluck('id')->flip();
        $answered = collect();
        if ($guess->isNotEmpty()) {
            $first = Date::parse($guess->min('at'))->subHours(2);
            $days = max(1, (int) ceil($first->diffInHours(now(), true) / 24));
            $answered = DB::table('calls')->where('id', '>', (int) DB::table('calls')->max('id') - 15000 * $days)
                ->whereIn('agent_id', $guess->pluck('agentId')->unique()->values())
                ->where('phone_answered_at', '>=', $first)->where('phone_answered_at', '<=', Date::parse($guess->max('at')))
                ->orderByDesc('phone_answered_at')->get(['id', 'agent_id', 'phone_answered_at', 'phone_ended_at']);
        }

        return $alerts->map(function ($a) use ($ref, $known, $byUid, $guessIds, $answered) {
            $callId = $ref($a, 'call_id');
            $uid = $ref($a, 'uid') ?? $ref($a, 'call');
            if ($callId !== null && $known->has($callId)) {
                $a['callId'] = (int) $callId;
            } elseif ($uid !== null && isset($byUid[$uid])) {
                $a['callId'] = $byUid[$uid];
            } elseif ($guessIds->has($a['id'])) {
                $at = strtotime($a['at']);
                $call = $answered->first(fn ($c) => $c->agent_id === $a['agentId'] && strtotime($c->phone_answered_at.' UTC') <= $at
                    && strtotime($c->phone_answered_at.' UTC') >= $at - 7200 && ($c->phone_ended_at === null || strtotime($c->phone_ended_at.' UTC') >= $at - 5));
                $a['callId'] = $call?->id;
            }

            return $a;
        });
    }

    /**
     * Type d'une ligne de presence_events. Manqués = définition de Live (réponse L3) : missed_call et
     * missed_reload_during_ring (écrit à la place de missed_call). page_left_in_call quand l'onglet a été mis en veille par
     * le navigateur ou que le navigateur a planté : technique (« Page bloquée ou plantée »), quelle que soit la famille écrite.
     */
    private function presenceKind(string $event, string $family, array $detail = []): string
    {
        if ($event === 'page_left_in_call' && (in_array($detail['how'] ?? null, ['discarded', 'crash'], true) || !empty($detail['crashed']))) {
            return 'page';
        }
        if ($family === 'behaviour') {
            return match ($event) {
                'missed_call', 'missed_reload_during_ring' => 'missed',
                'reload_blocked', 'page_left_in_call' => 'reload',
                'page_closed_while_working', 'page_closed_on_pin', 'logout_on_pin', 'page_taken_over', 'old_page_still_open' => 'closed',
                'agent_hangup' => 'hangup',
                'transfer_within_10s' => 'transfer',
                'hold_too_long' => 'hold',
                default => 'other',
            };
        }
        foreach (self::TECHNICAL_EVENTS as $kind => $list) {
            if (in_array($event, $list, true)) {
                return $kind;
            }
        }

        return 'page';
    }

    /**
     * Téléphone laissé éteint et PIN pas retapé : un passage à phone_off (par un événement d'information, pas une coupure
     * technique) ou à missed, dont la partie dans les heures d'ouverture dure 2 min ou plus.
     *   fin : le changement d'état suivant de l'agent ; pour phone_off, aussi le prochain phone_started_outside_service
     *         (téléphone allumé hors service : l'état reste phone_off, « pas de travail compté », mais il est allumé) ;
     *         aucune fin et l'agent toujours dans cet état : jusqu'à maintenant ; sinon fin inconnue, pas d'alerte
     *   heures d'ouverture : settings.opening_hours, jour par jour en heure de Paris (une page ouverte avant l'ouverture
     *         ou le soir ne compte pas)
     */
    private function longStates(Carbon $from, Carbon $to, ?int $agentId): Collection
    {
        $rows = DB::table('presence_events as e')
            ->join('agents as a', 'a.id', '=', 'e.agent_id')
            ->when($agentId !== null, fn ($q) => $q->where('e.agent_id', $agentId))
            ->where('e.at', '>=', $from)->where('e.at', '<', $to->copy()->addDay())
            ->where(fn ($q) => $q->whereColumn('e.state_from', '!=', 'e.state_to')->orWhere('e.event', 'phone_started_outside_service'))
            ->orderBy('e.agent_id')->orderBy('e.at')->orderBy('e.id')
            ->get(['e.id', 'e.agent_id', 'e.at', 'e.event', 'e.family', 'e.state_from', 'e.state_to', 'a.voxnode_username'])
            ->groupBy('agent_id');
        $current = Schema::hasColumn('agents', 'presence_state')
            ? DB::table('agents')->whereIn('id', $rows->keys())->pluck('presence_state', 'id') : collect();
        $hours = $this->openingHours();

        $alerts = collect();
        foreach ($rows as $id => $list) {
            $list = $list->values();
            foreach ($list as $i => $c) {
                if ($c->state_from === $c->state_to) {
                    continue; // phone_started_outside_service : ne commence rien, peut seulement finir une période
                }
                $phone = $c->state_to === 'phone_off' && $c->family === 'info' && !in_array($c->event, ['phone_down', 'phone_started_outside_service'], true);
                if (strtotime($c->at) >= $to->getTimestamp() || (!$phone && $c->state_to !== 'missed')) {
                    continue;
                }
                $next = $list->slice($i + 1)->first(fn ($n) => $n->state_from !== $n->state_to || ($phone && $n->event === 'phone_started_outside_service'));
                if (!$next && ($current[$id] ?? null) !== $c->state_to) {
                    continue; // fin inconnue : pas d'alerte inventée
                }
                $open = $this->withinOpening(strtotime($c->at), $next ? strtotime($next->at) : time(), $hours);
                if ($open && $open['seconds'] >= self::LONG_STATE) {
                    $alerts->push($this->alert('s'.$c->id, $c->agent_id, $c->voxnode_username, $phone ? 'phone' : 'pin', date('Y-m-d H:i:s', $open['start']), [
                        'event' => $phone ? 'phone_left_off' : 'pin_not_typed',
                        'until' => $next ? Date::createFromTimestamp($open['end'], 'UTC')->toIso8601String() : null,
                        'seconds' => $open['seconds'],
                    ]));
                }
            }
        }

        return $alerts;
    }

    /**
     * Partie de [$start, $end] (timestamps) comprise dans les heures d'ouverture, jour par jour en heure de Paris :
     * [start, end, seconds] du premier au dernier moment ouvert, seconds = la somme ; null si rien n'est ouvert.
     */
    private function withinOpening(int $start, int $end, array $hours): ?array
    {
        $seconds = 0;
        $first = $last = null;
        $day = Date::createFromTimestamp($start, 'UTC')->setTimezone('Europe/Paris')->startOfDay();
        while ($day->getTimestamp() < $end) {
            $h = $hours[strtolower($day->englishDayOfWeek)] ?? null;
            if ($h && isset($h['open'], $h['close'])) {
                $o = $day->copy()->setTimeFromTimeString($h['open'])->getTimestamp();
                $c = $day->copy()->setTimeFromTimeString($h['close'])->getTimestamp();
                $a = max($start, $o);
                $b = min($end, $c);
                if ($b > $a) {
                    $seconds += $b - $a;
                    $first ??= $a;
                    $last = $b;
                }
            }
            $day = $day->addDay();
        }

        return $first === null ? null : ['start' => $first, 'end' => $last, 'seconds' => $seconds];
    }

    /** Heures d'ouverture (settings.opening_hours, voxnode118), par jour : {monday: {open, close}, …, sunday: null}. */
    private function openingHours(): array
    {
        $saved = json_decode((string) DB::table('settings')->where('key', 'opening_hours')->value('value'), true);
        $weekday = ['open' => '07:59', 'close' => '20:00'];

        return is_array($saved) ? $saved : [
            'monday' => $weekday, 'tuesday' => $weekday, 'wednesday' => $weekday, 'thursday' => $weekday, 'friday' => $weekday,
            'saturday' => ['open' => '08:59', 'close' => '19:00'], 'sunday' => null,
        ];
    }

    /** Incidents collectifs : événements à moins de 2 min l'un de l'autre = un incident (heure, nombre d'agents). */
    private function incidents(Collection $events): array
    {
        $groups = [];
        foreach ($events->sortBy('at') as $e) {
            $last = array_key_last($groups);
            if ($last !== null && $e['at'] - $groups[$last]['end'] < 120) {
                $groups[$last]['end'] = $e['at'];
                $groups[$last]['events'][] = $e;
            } else {
                $groups[] = ['start' => $e['at'], 'end' => $e['at'], 'events' => [$e]];
            }
        }

        return array_map(function ($g) {
            $max = fn ($event, $field) => (int) collect($g['events'])->where('event', $event)->max(fn ($e) => (int) ($e['detail'][$field] ?? 0));

            return [
                'at' => Date::createFromTimestamp($g['start'], 'UTC')->toIso8601String(),
                'seconds' => $g['end'] - $g['start'],
                'silent' => $max('collective_silence', 'silent') ?: null,
                'active' => $max('collective_silence', 'active') ?: null,
                'noRing' => $max('collective_ring_failure', 'agents') ?: null,
                'onPbx' => $max('collective_ring_failure', 'on_pbx') ?: null,
            ];
        }, array_reverse($groups));
    }

    /**
     * Ancienne source (jours avant presence_events) : agent_logs, rangé dans les nouvelles sortes. Très grosse table
     * (pings), sans index sur created_at : plage d'id trouvée par recherche dichotomique sur la clé primaire.
     *   reload_during_ring : clavier ou départ de la page → reload, sinon plantage → page (technique)
     *   call_timeout : null → missed, 'server' → unverified ; 'reload' = l'écran PIN du rechargement, pas compté
     *   end_work_failed → page, end_break_failed → unpause (technique)
     */
    private function readLogs(Carbon $from, Carbon $to, ?int $agentId): Collection
    {
        $first = $this->firstIdSince($from);
        $last = $to->isFuture() ? null : $this->firstIdSince($to);
        if ($first === null) {
            return collect();
        }

        // Lecture par plage d'id : sans l'index forcé, MySQL part d'agents et relit agent_logs agent par agent (6 s sur 7 jours)
        $rows = DB::table('agent_logs as l')->forceIndex('primary')
            ->join('agents as a', 'a.id', '=', 'l.agent_id')
            ->where('l.id', '>=', $first)
            ->when($last !== null, fn ($q) => $q->where('l.id', '<=', $last + 2000))
            ->when($agentId !== null, fn ($q) => $q->where('l.agent_id', $agentId))
            ->where('l.created_at', '>=', $from)->where('l.created_at', '<', $to)
            ->where(fn ($q) => $q->where('l.type', 'danger')->whereIn('l.action', ['call_timeout', 'reload_during_ring'])
                ->orWhere(fn ($q) => $q->where('l.type', 'warning')->whereIn('l.action', ['end_work_failed', 'end_break_failed'])))
            ->get(['l.id', 'l.agent_id', 'l.action', 'l.value', 'l.created_at', 'a.voxnode_username'])
            // Ordre agent puis id, comme avant l'index forcé : le classement en dépend
            ->sortBy([['agent_id', 'asc'], ['id', 'asc']])->values();

        // L'écran PIN qui suit un rechargement (call_timeout 'reload', même agent, à 2 min près) : « PIN demandé »
        $pins = $rows->filter(fn ($r) => $r->action === 'call_timeout' && $r->value === 'reload')
            ->map(fn ($r) => [$r->agent_id, strtotime($r->created_at)])->values();
        $pinFor = fn ($r) => $pins->contains(fn ($p) => $p[0] === $r->agent_id && abs($p[1] - strtotime($r->created_at)) <= 120);

        return $rows->map(function ($r) use ($pinFor) {
            if ($r->action === 'reload_during_ring') {
                $v = json_decode((string) $r->value, true) ?: [];
                $voluntary = !empty($v['key']) || !empty($v['left_page']);

                return $this->alert($r->id, $r->agent_id, $r->voxnode_username, $voluntary ? 'reload' : 'page', $r->created_at, [
                    'event' => $voluntary ? 'legacy_reload' : 'legacy_crash', 'value' => $v['key'] ?? null, 'ring_s' => $v['ring_s'] ?? null, 'pin' => $pinFor($r),
                ]);
            }
            if ($r->action === 'call_timeout') {
                return $r->value === 'reload' ? null : $this->alert($r->id, $r->agent_id, $r->voxnode_username,
                    $r->value === 'server' ? 'unverified' : 'missed', $r->created_at, ['event' => $r->value === 'server' ? 'legacy_missed_server' : 'legacy_missed']);
            }

            // Fin de pause pas enregistrée : « Échec de pause sur le serveur » ; fin de journée pas enregistrée : erreur de la page
            return $this->alert($r->id, $r->agent_id, $r->voxnode_username, $r->action === 'end_break_failed' ? 'unpause' : 'page', $r->created_at,
                ['event' => $r->action === 'end_break_failed' ? 'legacy_end_break_failed' : 'legacy_end_work_failed']);
        })->filter()->values();
    }

    private function alert(int|string $id, int $agentId, ?string $name, string $kind, string $at, array $detail): array
    {
        return [
            'id' => $id,
            'agentId' => $agentId,
            'agent' => $name,
            'center' => $this->centerOf((string) $name),
            'family' => in_array($kind, self::KINDS['behaviour'], true) ? 'behaviour' : 'technical',
            'kind' => $kind,
            'detail' => $detail,
            'at' => $this->iso($at),
            // Appel concerné (fiche de l'appel), quand on peut le retrouver : voir withCalls
            'callId' => null,
        ];
    }

    // ─── Chiffres ─────────────────────────────────────────────────────────────────

    /**
     * Appels décrochés par ces agents sur la période (pour situer leurs alertes). Sans exclure les appels de test :
     * ce sont ceux des comptes de test, affichés ici dans le centre « Test ».
     */
    private function answered(array $agentIds, Carbon $from, Carbon $to): array
    {
        return $agentIds ? $this->callsQuery($agentIds, $from, $to)->groupBy('agent_id')
            ->pluck(DB::raw('COUNT(*)'), 'agent_id')->map(fn ($n) => (int) $n)->all() : [];
    }

    /**
     * Appels décrochés : sur phone_answered_at (écrit au décroché ; called_at n'est rempli qu'à l'import, jamais pour
     * le testeur). Sans index : d'abord une plage d'id (au plus 15 000 appels par jour depuis le début de la période).
     */
    private function callsQuery(array $agentIds, Carbon $from, Carbon $to)
    {
        $days = max(1, (int) ceil($from->diffInHours(now(), true) / 24));
        $minId = (int) DB::table('calls')->max('id') - 15000 * $days;

        return DB::table('calls')->where('id', '>', $minId)->whereIn('agent_id', $agentIds)
            ->where('phone_answered_at', '>=', $from)->where('phone_answered_at', '<', $to);
    }

    /**
     * Travail et pauses (toutes sortes) de ces agents, en secondes : [travail par agent, pauses par agent] (voir spans).
     * Une pause ne compte que hors des périodes de travail : une pause dont la fin n'a été écrite qu'à la pause suivante
     * couvrirait sinon des heures d'appels (dedi009 le 16/10 : 7 h 05 de « pause » avec 37 décrochés dedans ; revue A1).
     */
    private function workAndBreaks(array $agentIds, Carbon $from, Carbon $to, bool $withBreaks = true): array
    {
        if (!$agentIds) {
            return [[], []];
        }
        $works = $this->attendanceRows($agentIds, $from, $to, 'work')->groupBy('agent_id');
        $breaks = $withBreaks ? $this->attendanceRows($agentIds, $from, $to, 'break')->groupBy('agent_id') : collect();
        $workSpans = $works->map(fn ($list) => $this->spans($list, $from, $to));

        return [
            $workSpans->map(fn ($s) => $this->spanSeconds($s))->all(),
            $breaks->map(fn ($list, $id) => $this->spanSeconds($this->minus($this->spans($list, $from, $to), $workSpans[$id] ?? [])))->all(),
        ];
    }

    /** Périodes de $a privées des parties couvertes par $b (deux listes fusionnées et triées, en timestamps). */
    private function minus(array $a, array $b): array
    {
        $out = [];
        foreach ($a as [$s, $e]) {
            foreach ($b as [$bs, $be]) {
                if ($be <= $s || $bs >= $e) {
                    continue;
                }
                if ($bs > $s) {
                    $out[] = [$s, $bs];
                }
                $s = max($s, $be);
                if ($s >= $e) {
                    break;
                }
            }
            if ($s < $e) {
                $out[] = [$s, $e];
            }
        }

        return $out;
    }

    /**
     * Pauses par sorte (pause, lunch, manager, other), en secondes, hors travail : chaque seconde va à une seule sorte,
     * celle de la pause commencée le plus récemment parmi celles qui la couvrent ; la somme égale le total fusionné (revue A2).
     */
    private function breakTypes(Collection $breaks, array $workSpans, Carbon $from, Carbon $to): array
    {
        $out = ['pause' => 0, 'lunch' => 0, 'manager' => 0, 'other' => 0];
        $rows = $breaks->map(fn ($b) => [$this->spans(collect([$b]), $from, $to)[0] ?? null, in_array($b->type, ['pause', 'lunch', 'manager'], true) ? $b->type : 'other'])
            ->filter(fn ($r) => $r[0] !== null)->values();
        $cuts = $rows->flatMap(fn ($r) => $r[0])->unique()->sort()->values();
        for ($i = 0; $i + 1 < $cuts->count(); $i++) {
            [$a, $b] = [$cuts[$i], $cuts[$i + 1]];
            $top = $rows->filter(fn ($r) => $r[0][0] <= $a && $r[0][1] >= $b)->sortByDesc(fn ($r) => $r[0][0])->first();
            if ($top) {
                $out[$top[1]] += ($b - $a) - $this->spanSeconds($workSpans, $a, $b);
            }
        }

        return $out;
    }

    /** Périodes (work ou break) de ces agents qui chevauchent [$from, $to), commencées au plus tôt la veille. */
    private function attendanceRows(array $agentIds, Carbon $from, Carbon $to, string $action): Collection
    {
        return DB::table('agent_attendances')->where('action', $action)->whereNull('deleted_at')->whereIn('agent_id', $agentIds)
            ->where('created_at', '<', $to)->where('created_at', '>=', $from->copy()->subDay())
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $from))
            ->orderBy('created_at')->get(['agent_id', 'type', 'created_at', 'ended_at']);
    }

    /**
     * Périodes ramenées à [$from, $to) et fusionnées quand elles se chevauchent, comme Production dans Live (réponse L5) :
     * une période qui passe minuit compte pour chaque jour sa partie ; une période pas encore fermée court jusqu'à
     * maintenant, sans dépasser la fin de son jour (heure de Paris). Liste de [début, fin] en timestamps.
     */
    private function spans(Collection $rows, Carbon $from, Carbon $to): array
    {
        $list = $rows->map(function ($a) use ($from, $to) {
            $start = strtotime($a->created_at.' UTC');
            $end = $a->ended_at ? strtotime($a->ended_at.' UTC')
                : min(time(), Date::createFromTimestamp($start, 'UTC')->setTimezone('Europe/Paris')->endOfDay()->getTimestamp());

            return [max($start, $from->getTimestamp()), min($end, $to->getTimestamp(), time())];
        })->filter(fn ($s) => $s[1] > $s[0])->sortBy(fn ($s) => $s[0])->values();

        $out = [];
        foreach ($list as [$a, $b]) {
            $last = array_key_last($out);
            if ($last !== null && $a <= $out[$last][1]) {
                $out[$last][1] = max($out[$last][1], $b);
            } else {
                $out[] = [$a, $b];
            }
        }

        return $out;
    }

    /** Secondes des périodes comprises dans [$a, $b) (toute la liste sans bornes). */
    private function spanSeconds(array $spans, ?int $a = null, ?int $b = null): int
    {
        return (int) array_sum(array_map(fn ($s) => max(0, min($s[1], $b ?? $s[1]) - max($s[0], $a ?? $s[0])), $spans));
    }

    /**
     * Durée d'une période de travail ou de pause (agent_attendances). Une période pas encore fermée court jusqu'à
     * maintenant, sans dépasser la fin de la période affichée ni la fin de son jour (heure de Paris) : une page partie
     * sans fermer sa période ne compte pas des jours entiers.
     */
    private function periodSeconds(object $a, Carbon $to): int
    {
        $start = strtotime($a->created_at);
        $end = $a->ended_at ? strtotime($a->ended_at)
            : min(time(), $to->getTimestamp(), Date::createFromTimestamp($start, 'UTC')->setTimezone('Europe/Paris')->endOfDay()->getTimestamp());

        return max(0, $end - $start);
    }

    // ─── Outils ───────────────────────────────────────────────────────────────────

    /**
     * Centre d'un agent par son nom : les comptes de test (test + chiffres, testeur de softphone) dans « Test », pour
     * vérifier la chaîne de bout en bout ; sinon noms exacts d'abord, puis le préfixe le plus long (config/callcenters.php).
     */
    private function centerOf(string $name): ?string
    {
        // Comptes de test : la règle commune (App\Support\Agents::isTest)
        if (Agents::isTest($name)) {
            return 'test';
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

    private function iso(string $utc): string
    {
        return Date::parse($utc, 'UTC')->toIso8601String();
    }

    /**
     * Premier id de agent_logs créé à partir de $since (moins une marge de 1 000 lignes), par recherche dichotomique
     * sur la clé primaire ; gardé 1 h. null si $since est dans le futur.
     */
    private function firstIdSince(Carbon $since): ?int
    {
        if ($since->isFuture()) {
            return null;
        }

        return Cache::remember('agent_logs_first_id:' . $since->timestamp, 3600, function () use ($since) {
            $lo = (int) DB::table('agent_logs')->min('id');
            $hi = (int) DB::table('agent_logs')->max('id');
            $at = $since->format('Y-m-d H:i:s');
            while ($lo < $hi) {
                $mid = intdiv($lo + $hi, 2);
                $created = DB::table('agent_logs')->where('id', '>=', $mid)->orderBy('id')->value('created_at');
                if ($created !== null && $created >= $at) {
                    $hi = $mid;
                } else {
                    $lo = $mid + 1;
                }
            }

            return max(0, $lo - 1000);
        });
    }
}
