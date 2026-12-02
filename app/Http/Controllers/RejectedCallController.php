<?php

namespace App\Http\Controllers;

use App\Services\RejectedCallAnalyzer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Appels rejetés (table disabled_calls) : appels arrivés sur un de nos numéros pendant qu'il était inactif, de 8:00 à 20:00
 * hors dimanche, répétitions de l'opérateur réunies (RejectedCallAnalyzer). Bloc « Appels rejetés » de la page Service
 * (l'ancienne page /rejected-calls y redirige).
 */
class RejectedCallController extends Controller
{
    private const TZ = 'Europe/Paris';

    /** Filtres Source, Company, Provider (ids séparés par des virgules), portés par le numéro (RejectedCallAnalyzer) */
    private const FILTER_RULES = [
        'source_id' => ['nullable', 'regex:/^\d+(,\d+)*$/'],
        'company_id' => ['nullable', 'regex:/^\d+(,\d+)*$/'],
        'provider_id' => ['nullable', 'regex:/^\d+(,\d+)*$/'],
    ];

    public function __construct(private RejectedCallAnalyzer $analyzer)
    {
    }

    /**
     * La période et la période comparée : total, appelants qui avaient déjà appelé ou nouveaux, temps depuis la fin de
     * l'assignation, jour par jour, et numéro par numéro (avec la company, la source et la fin de l'assignation qui précède
     * son dernier rejet, et sa réassignation éventuelle). last_at : dernier rejet enregistré (table disabled_calls).
     * until (HH:MM) coupe le dernier jour de chaque période à la même heure (aujourd'hui, semaine en cours).
     */
    public function service(Request $request): JsonResponse
    {
        $v = $request->validate([
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'prev_from' => 'nullable|date_format:Y-m-d',
            'prev_to' => 'nullable|date_format:Y-m-d|after_or_equal:prev_from',
            'until' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ] + self::FILTER_RULES);
        $until = $v['until'] ?? null;
        $f = $this->filters($request);
        $cur = $this->summary($this->calls($v['from'], $v['to'], $until, $f), $v['from'], $v['to']);
        $prev = isset($v['prev_from']) ? $this->summary($this->calls($v['prev_from'], $v['prev_to'] ?? $v['prev_from'], $until, $f), $v['prev_from'], $v['prev_to'] ?? $v['prev_from']) : null;
        // Rejetés du même numéro sur la période comparée
        if ($prev) {
            $byKey = collect($prev['numbers'])->keyBy('key');
            foreach ($cur['numbers'] as &$n) {
                $n['prev'] = $byKey[$n['key']]['total'] ?? 0;
            }
            unset($n);
            $prev['numbers'] = [];
        }

        // Rejets de la nuit : les nuits qui précèdent chaque jour de la période, même découpage pour la période comparée
        $night = ['cur' => $this->nightSummary($v['from'], $v['to'], $until, $f), 'prev' => isset($v['prev_from']) ? $this->nightSummary($v['prev_from'], $v['prev_to'] ?? $v['prev_from'], $until, $f) : null];

        $last = DB::table('disabled_calls')->max('called_at');
        $lastAt = $last ? Carbon::parse($last, 'UTC')->setTimezone(self::TZ)->format('Y-m-d H:i') : null;

        return response()->json(['ok' => true, 'data' => ['cur' => $cur, 'prev' => $prev, 'night' => $night, 'last_at' => $lastAt]]);
    }

    /**
     * Rejets de la nuit : de 20:00 la veille à 08:00, pour chaque jour de [from, to] (la nuit est rangée au jour où elle finit).
     * until (HH:MM) coupe la nuit du dernier jour à cette heure si elle tombe avant 08:00 (aujourd'hui avant l'ouverture : la
     * nuit en cours). Même analyse que le jour (RejectedCallAnalyzer, plage 'night') : aucun rejet compté deux fois.
     */
    private function nightSummary(string $from, string $to, ?string $until, Request $filters): array
    {
        $start = Carbon::parse($from, self::TZ)->subDay()->setTime(20, 0);
        $end = Carbon::parse($to, self::TZ)->setTime(8, 0)->subSecond();
        if ($until !== null && $until < '08:00') {
            $end = Carbon::parse("{$to} {$until}", self::TZ)->subSecond();
        }
        $reasons = array_fill_keys(RejectedCallAnalyzer::REASONS, 0);
        $total = ['total' => 0, 'existing' => 0, 'new' => 0] + $reasons;
        $days = [];
        for ($d = Carbon::parse($from, self::TZ); $d->format('Y-m-d') <= $to; $d->addDay()) {
            $days[$d->format('Y-m-d')] = ['date' => $d->format('Y-m-d'), 'total' => 0, 'existing' => 0, 'new' => 0] + $reasons;
        }
        $callers = ['callers' => [], 'existing' => [], 'new' => []];
        $calls = $end->lt($start) ? [] : $this->analyzer->withCallerKind($this->analyzer->withReasons($this->analyzer->dedupedCalls($filters, $start, $end, 'night')));
        foreach ($calls as $c) {
            $kind = $c['existing_caller'] ? 'existing' : 'new';
            if ($c['from']) {
                $callers['callers'][$c['from']] = true;
                $callers[$kind][$c['from']] = true;
            }
            // Nuit rangée au jour où elle finit : après 20:00, le lendemain
            $day = ($c['paris_at']->hour >= 20 ? $c['paris_at']->copy()->addDay() : $c['paris_at'])->format('Y-m-d');
            foreach (['total', $kind, $c['reason']] as $k) {
                $total[$k]++;
                if (isset($days[$day])) {
                    $days[$day][$k]++;
                }
            }
        }
        $total['callers'] = count($callers['callers']);
        $total['callers_existing'] = count($callers['existing']);
        $total['callers_new'] = count($callers['new']);

        return ['from' => $from, 'to' => $to, 'end' => $end->copy()->addSecond()->format('Y-m-d H:i'), 'total' => $total, 'days' => array_values($days)];
    }

    /**
     * Les appels rejetés d'une période, d'un numéro (number = clé du numéro : son id, ou « to:+33… » pour un numéro inconnu
     * de 118dash) ou de tous, un par un ; company et source de l'assignation qui précède chaque appel.
     */
    public function serviceCalls(Request $request): JsonResponse
    {
        $v = $request->validate([
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'until' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'number' => 'nullable|string|max:40',
        ] + self::FILTER_RULES);
        $calls = $this->calls($v['from'], $v['to'], $v['until'] ?? null, $this->filters($request));
        if (isset($v['number'])) {
            $calls = array_values(array_filter($calls, fn ($c) => $this->keyOf($c) === $v['number']));
        }
        $phones = DB::table('phonenumbers')->whereIn('id', array_filter(array_column($calls, 'phonenumber_id')))->get(['id', 'phonenumber', 'company_id', 'source_id'])->keyBy('id');
        $companies = DB::table('companies')->pluck('name', 'id');
        $sources = DB::table('sources')->pluck('name', 'id');
        $items = array_map(function ($c) use ($phones, $companies, $sources) {
            $p = $phones[$c['phonenumber_id']] ?? null;

            return [
                'at' => $c['paris_at']->format('Y-m-d H:i:s'),
                'from' => $c['from'],
                'to' => $c['to'],
                'number' => $this->keyOf($c),
                'phonenumber' => $p?->phonenumber,
                'company' => $companies[$c['company_id'] ?? $p?->company_id] ?? null,
                'source' => $sources[$c['source_id'] ?? $p?->source_id] ?? null,
                'reason' => $c['reason'],
                'delay_minutes' => $c['delay_minutes'],
                'ended_at' => $c['ended_at'],
                'retries' => $c['retries'],
                'existing_caller' => $c['existing_caller'],
                'first_call_at' => $c['first_call_at']?->copy()->setTimezone(self::TZ)->format('Y-m-d'),
            ];
        }, $calls);

        return response()->json(['ok' => true, 'data' => ['items' => $items]]);
    }

    /** Clé d'un numéro : son id, ou le numéro appelé quand disabled_calls n'a pas de phonenumber_id. */
    private function keyOf(array $c): string
    {
        return $c['phonenumber_id'] ? (string) $c['phonenumber_id'] : 'to:'.$c['to'];
    }

    private function end(string $to, ?string $until): Carbon
    {
        return $until ? Carbon::parse("{$to} {$until}", self::TZ)->subSecond() : Carbon::parse($to, self::TZ)->endOfDay();
    }

    /** Les filtres de la requête, seuls lus par l'analyse (source_id, company_id, provider_id). */
    private function filters(Request $request): Request
    {
        return new Request(array_filter($request->only(['source_id', 'company_id', 'provider_id']), fn ($x) => is_string($x) && $x !== ''));
    }

    /** Rejetés dédupliqués de la période (bornes en heure de Paris), avec la raison et le type d'appelant. */
    private function calls(string $from, string $to, ?string $until, ?Request $filters = null): array
    {
        $start = Carbon::parse($from, self::TZ)->startOfDay();

        return $this->callsBetween($start, $this->end($to, $until), $filters);
    }

    private function callsBetween(Carbon $start, Carbon $end, ?Request $filters = null): array
    {
        return $this->analyzer->withCallerKind($this->analyzer->withReasons($this->analyzer->dedupedCalls($filters ?? new Request(), $start, $end)));
    }

    /**
     * Les 12 derniers mois civils (le mois en cours compris, jusqu'à aujourd'hui, coupé à until), du plus ancien au plus récent :
     * rejetés, connus et nouveaux, et les raisons, avec le mois précédent à jour égal (règle du Dashboard, monthWindows : jusqu'au
     * même jour du mois, et pour le mois en cours jusqu'à la même heure). Un mois à la fois (la mémoire reste petite).
     */
    public function serviceMonths(Request $request): JsonResponse
    {
        $v = $request->validate([
            'until' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ] + self::FILTER_RULES);
        $f = $this->filters($request);
        $now = Carbon::now(self::TZ);
        // Fin du mois en cours : aujourd'hui, coupé à until comme le reste du bloc
        $cut = $this->end($now->format('Y-m-d'), $v['until'] ?? null);
        $empty = ['total' => 0, 'existing' => 0, 'new' => 0] + array_fill_keys(RejectedCallAnalyzer::REASONS, 0);
        $count = function (array $calls, ?string $until = null) use ($empty): array {
            $t = $empty;
            foreach ($calls as $c) {
                if ($until !== null && $c['at'] > $until) {
                    continue;
                }
                $t['total']++;
                $t[$c['kind']]++;
                $t[$c['reason']]++;
            }

            return $t;
        };
        // 13 mois, un à la fois (le premier sert de comparaison au deuxième) ; du mois précédent, on garde l'heure, le type
        // d'appelant et la raison de chaque rejet, pour le compter à jour égal
        $out = [];
        $prev = null;
        for ($m = $now->copy()->startOfMonth()->subMonthsNoOverflow(12); $m->lte($now); $m->addMonthNoOverflow()) {
            $start = $m->copy()->startOfMonth();
            $isNow = $start->isSameMonth($now);
            $end = $isNow ? $cut : $start->copy()->endOfMonth();
            // Par tranches de 10 jours (même résultat : la réunion des répétitions regarde 10 min avant chaque tranche)
            $calls = [];
            for ($a = $start->copy(); $a->lte($end); $a->addDays(10)) {
                $b = $a->copy()->addDays(10)->subSecond()->min($end);
                foreach ($this->callsBetween($a, $b, $f) as $c) {
                    $calls[] = ['at' => $c['paris_at']->format('Y-m-d H:i:s'), 'kind' => $c['existing_caller'] ? 'existing' : 'new', 'reason' => $c['reason']];
                }
            }
            if ($prev) {
                // Mois précédent à jour égal : jusqu'au même jour (et pour le mois en cours, la même heure)
                $pStart = $prev['start'];
                $pEnd = $isNow
                    ? $pStart->copy()->day(min($end->day, $pStart->daysInMonth))->setTime($end->hour, $end->minute, $end->second)
                    : $pStart->copy()->day(min($start->daysInMonth, $pStart->daysInMonth))->endOfDay();
                $out[] = ['month' => $start->format('Y-m'), 'from' => $start->format('Y-m-d'), 'to' => $end->format('Y-m-d'), 'current' => $isNow,
                    'cur' => $count($calls), 'prev' => $count($prev['calls'], $pEnd->format('Y-m-d H:i:s')), 'prev_to' => $pEnd->format('Y-m-d')];
            }
            $prev = ['start' => $start, 'calls' => $calls];
        }

        return response()->json(['ok' => true, 'data' => ['months' => $out]]);
    }

    private function summary(array $calls, string $from, string $to): array
    {
        $reasons = array_fill_keys(RejectedCallAnalyzer::REASONS, 0);
        $total = ['total' => 0, 'existing' => 0, 'new' => 0] + $reasons;
        $days = [];
        for ($d = Carbon::parse($from, self::TZ); $d->format('Y-m-d') <= $to; $d->addDay()) {
            $days[$d->format('Y-m-d')] = ['date' => $d->format('Y-m-d'), 'total' => 0, 'existing' => 0, 'new' => 0] + $reasons;
        }
        $byNumber = [];
        // Appelants distincts (numéros masqués exclus), en tout et par type au moment du rejet (A1, tour 6)
        $callers = ['callers' => [], 'existing' => [], 'new' => []];
        foreach ($calls as $c) {
            $kind = $c['existing_caller'] ? 'existing' : 'new';
            if ($c['from']) {
                $callers['callers'][$c['from']] = true;
                $callers[$kind][$c['from']] = true;
            }
            $total['total']++;
            $total[$kind]++;
            $total[$c['reason']]++;
            $day = $c['paris_at']->format('Y-m-d');
            if (isset($days[$day])) {
                $days[$day]['total']++;
                $days[$day][$kind]++;
                $days[$day][$c['reason']]++;
            }
            $key = $this->keyOf($c);
            $byNumber[$key] ??= ['key' => $key, 'id' => (int) $c['phonenumber_id'], 'to' => $c['to'], 'total' => 0, 'existing' => 0, 'new' => 0] + $reasons;
            $byNumber[$key]['total']++;
            $byNumber[$key][$kind]++;
            $byNumber[$key][$c['reason']]++;
            // Les appels sont dans l'ordre : l'assignation qui précède le dernier rejet du numéro (A1)
            $byNumber[$key]['last'] = $c;
            // Fins d'assignation qui datent les rejets du numéro (O4, tour 6) : plusieurs si un rejet précède une réassignation
            if ($c['ended_at']) {
                $byNumber[$key]['ends'][$c['ended_at']] = true;
            }
        }
        $total['callers'] = count($callers['callers']);
        $total['callers_existing'] = count($callers['existing']);
        $total['callers_new'] = count($callers['new']);
        $numbers = $this->numbers($byNumber);
        // À égalité de rejets : appelants connus d'abord, puis la fin d'assignation la plus ancienne (N7, tour 6)
        usort($numbers, fn ($a, $b) => $b['total'] <=> $a['total'] ?: $b['existing'] <=> $a['existing']
            ?: ($a['ended_at'] ?? '9999') <=> ($b['ended_at'] ?? '9999') ?: strcmp($a['key'], $b['key']));

        return ['from' => $from, 'to' => $to, 'total' => $total, 'days' => array_values($days), 'numbers' => $numbers];
    }

    /**
     * Pour chaque numéro : le numéro, et la company, la source et la fin (heure de Paris) de l'assignation terminée avant son
     * dernier rejet de la période (à défaut, la company et la source du numéro) ; reassigned_at : début de la première
     * assignation après ce rejet, s'il y en a une.
     */
    private function numbers(array $byNumber): array
    {
        $ids = array_values(array_filter(array_column($byNumber, 'id')));
        $phones = $ids ? DB::table('phonenumbers')->whereIn('id', $ids)->get(['id', 'phonenumber', 'company_id', 'source_id'])->keyBy('id') : collect();
        $after = $ids ? DB::table('assignment_history')->whereIn('phonenumber_id', $ids)->where('start_at', '>=', min(array_map(fn ($n) => $n['last']['called_at'], $byNumber))->copy())
            ->orderBy('start_at')->get(['phonenumber_id', 'start_at'])->groupBy('phonenumber_id') : collect();
        $companies = DB::table('companies')->pluck('name', 'id');
        $sources = DB::table('sources')->pluck('name', 'id');
        $out = [];
        foreach ($byNumber as $n) {
            $c = $n['last'];
            $p = $phones[$n['id']] ?? null;
            $next = collect($after[$n['id']] ?? [])->first(fn ($a) => Carbon::parse($a->start_at, 'UTC')->gt($c['called_at']));
            // Autres fins d'assignation qui datent des rejets de ce numéro (la plus récente est ended_at)
            $others = array_values(array_filter(array_keys($n['ends'] ?? []), fn ($e) => $e !== $c['ended_at']));
            sort($others);
            unset($n['last'], $n['ends']);
            $out[] = $n + [
                'other_ends' => $others,
                'phonenumber' => $p?->phonenumber,
                'company' => $companies[$c['company_id'] ?? $p?->company_id] ?? null,
                'source' => $sources[$c['source_id'] ?? $p?->source_id] ?? null,
                'ended_at' => $c['ended_at'],
                'reassigned_at' => $next ? Carbon::parse($next->start_at, 'UTC')->setTimezone(self::TZ)->format('Y-m-d H:i') : null,
            ];
        }

        return $out;
    }
}
