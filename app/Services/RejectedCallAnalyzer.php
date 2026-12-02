<?php

namespace App\Services;

use App\Models\Call;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Analyse des appels rejetés (disabled_calls).
 *
 * Règles communes avec le dashboard :
 * - retries opérateurs dédupliqués sur le couple from/to (fenêtre glissante de 5 mn)
 * - seuls les appels entre 8h et 20h (Europe/Paris) hors dimanche sont comptés ;
 * - « Rejets de la nuit » (page Service) : même analyse, plage 'night' = de 20:00 à 08:00, tous les jours. Les deux plages ne
 *   se recouvrent pas ; le dimanche de 08:00 à 20:00 n'est dans aucune. La réunion des répétitions et les raisons ne dépendent
 *   pas de la plage : 'day' (par défaut) rend exactement ce qu'elle rendait.
 */
class RejectedCallAnalyzer
{
    // Fenêtre de déduplication des retries opérateurs (secondes)
    public const RETRY_GAP = 300;

    // Raisons possibles, dans l'ordre d'affichage
    public const REASONS = [
        'expired_lt_5',
        'expired_5_10',
        'expired_10_15',
        'expired_15_20',
        'expired_20_30',
        'expired_30_45',
        'expired_45_60',
        'expired_1h_2h',
        'expired_2h_4h',
        'expired_4h_8h',
        'expired_8h_24h',
        'expired_gt_24h',
        'never_assigned',
        'active_assignment',
    ];

    /**
     * Appels rejetés dédupliqués sur [start, end] (bornes en Europe/Paris).
     * Chaque entrée : id, from, to, phonenumber_id, called_at (Carbon UTC),
     * paris_at (Carbon Europe/Paris), retries (nb d'occurrences supprimées).
     */
    public function dedupedCalls(Request $request, Carbon $start, Carbon $end, string $hours = 'day'): array
    {
        $startUtc = $start->copy()->utc();

        $query = DB::table('disabled_calls')
            // marge avant le début pour détecter les retries qui chevauchent la borne
            ->whereBetween('called_at', [$startUtc->copy()->subMinutes(10), $end->copy()->utc()]);

        // Seuls les filtres portés par le phonenumber sont applicables aux rejetés
        foreach (['provider_id', 'company_id', 'source_id'] as $field) {
            if ($request->filled($field)) {
                $ids = array_map('intval', $this->parseMultiSelect($request->input($field)));
                $query->whereIn('phonenumber_id', function ($q) use ($field, $ids) {
                    $q->select('id')->from('phonenumbers')->whereIn($field, $ids);
                });
            }
        }

        $rows = $query->orderBy('called_at')->orderBy('id')
            ->get(['id', 'from', 'to', 'phonenumber_id', 'called_at']);

        $lastSeen = [];
        $kept = [];
        $keptIndexByPair = [];

        $startTs = $startUtc->timestamp;
        foreach ($rows as $row) {
            // Secondes UTC (plusieurs mois : des dizaines de milliers d'appels, une date objet seulement pour ceux gardés)
            $ts = Carbon::parse($row->called_at, 'UTC')->timestamp;
            $key = $row->from . '|' . $row->to;

            $isRetry = isset($lastSeen[$key]) && $ts - $lastSeen[$key] <= self::RETRY_GAP;
            $lastSeen[$key] = $ts;

            if ($isRetry) {
                if (isset($keptIndexByPair[$key])) {
                    $kept[$keptIndexByPair[$key]]['retries']++;
                }
                continue;
            }

            // Nouvel appel : s'il est hors périmètre, ses retries ne comptent pour personne
            unset($keptIndexByPair[$key]);

            if ($ts < $startTs) {
                continue;
            }

            $calledAt = Carbon::createFromTimestamp($ts, 'UTC');
            $parisAt = $calledAt->copy()->setTimezone('Europe/Paris');
            // Plage : 'day' = 08:00-20:00 hors dimanche (règle de l'analyse) ; 'night' = 20:00-08:00 ; 'all' = tout (vérification)
            $inDay = $parisAt->hour >= 8 && $parisAt->hour < 20;
            if ($hours === 'day' ? (!$inDay || $parisAt->isSunday()) : ($hours === 'night' && $inDay)) {
                continue;
            }

            $kept[] = [
                'id' => $row->id,
                'from' => $row->from,
                'to' => $row->to,
                'phonenumber_id' => $row->phonenumber_id,
                'called_at' => $calledAt,
                'paris_at' => $parisAt,
                'retries' => 0,
            ];
            $keptIndexByPair[$key] = count($kept) - 1;
        }

        return $kept;
    }

    /**
     * Ajoute à chaque appel si l'appelant est déjà client (existing_caller) : il a eu au moins
     * un appel abouti (table calls) avant ce rejet. first_call_at : date de son premier appel (UTC), sinon null.
     */
    public function withCallerKind(array $calls): array
    {
        $froms = array_values(array_unique(array_filter(array_column($calls, 'from'))));

        // Premier appel abouti de chaque appelant (index sur calls.caller)
        $firstCall = [];
        foreach (array_chunk($froms, 1000) as $chunk) {
            $rows = Call::excludeTests(DB::table('calls'))
                ->whereIn('caller', $chunk)
                ->whereNotNull('called_at')
                ->groupBy('caller')
                ->selectRaw('caller, MIN(called_at) AS first_at')
                ->get();
            foreach ($rows as $row) {
                $firstCall[$row->caller] = Carbon::parse($row->first_at, 'UTC');
            }
        }

        foreach ($calls as &$call) {
            $first = $firstCall[$call['from']] ?? null;
            $call['existing_caller'] = $first !== null && $first->lt($call['called_at']);
            $call['first_call_at'] = $call['existing_caller'] ? $first : null;
        }

        return $calls;
    }

    /**
     * Comptes par jour (clé Y-m-d en Europe/Paris).
     */
    public function countsByDay(array $calls): array
    {
        $byDay = [];
        foreach ($calls as $call) {
            $day = $call['paris_at']->format('Y-m-d');
            $byDay[$day] = ($byDay[$day] ?? 0) + 1;
        }

        return $byDay;
    }

    /**
     * Ajoute à chaque appel la raison du rejet (reason), le délai en minutes depuis la fin de la dernière assignation du
     * numéro terminée avant l'appel, quel que soit le jour (delay_minutes, null si aucune), et cette assignation :
     * ended_at (heure de Paris, « Y-m-d H:i »), company_id, source_id (null si aucune).
     */
    public function withReasons(array $calls): array
    {
        if (empty($calls)) {
            return [];
        }

        $phoneIds = array_values(array_unique(array_filter(array_column($calls, 'phonenumber_id'))));
        $maxAt = max(array_column($calls, 'called_at'));

        // Toutes les assignations commencées avant le dernier appel : la dernière fin peut dater de plusieurs jours.
        // Dates lues une fois en secondes (une période de plusieurs mois compte des millions de comparaisons)
        $assignments = [];
        foreach (DB::table('assignment_history')
            ->whereIn('phonenumber_id', $phoneIds)
            ->where('start_at', '<=', $maxAt)
            ->orderBy('start_at')
            ->get(['phonenumber_id', 'start_at', 'end_at', 'company_id', 'source_id']) as $a) {
            $a->start_ts = Carbon::parse($a->start_at, 'UTC')->timestamp;
            $a->end_ts = $a->end_at === null ? null : Carbon::parse($a->end_at, 'UTC')->timestamp;
            $assignments[$a->phonenumber_id][] = $a;
        }

        foreach ($calls as &$call) {
            [$reason, $delay, $a] = $this->classify($call, $assignments[$call['phonenumber_id']] ?? []);
            $call['reason'] = $reason;
            $call['delay_minutes'] = $delay;
            $call['ended_at'] = $a?->end_at ? Carbon::parse($a->end_at, 'UTC')->setTimezone('Europe/Paris')->format('Y-m-d H:i') : null;
            $call['company_id'] = $a?->company_id;
            $call['source_id'] = $a?->source_id;
        }
        unset($call);

        return $calls;
    }

    /**
     * Classe un rejet, avec l'assignation qui le date :
     * - active_assignment : une assignation couvre l'instant de l'appel (anomalie) ;
     * - never_assigned : aucune assignation du numéro terminée avant l'appel dans l'historique ;
     * - expired_* : délai entre la fin de la dernière assignation terminée avant l'appel et l'appel, quel que soit le jour.
     */
    private function classify(array $call, array $assignments): array
    {
        $t = $call['called_at']->timestamp;
        $last = null;
        $lastEnd = null;

        foreach ($assignments as $a) {
            if ($a->start_ts <= $t && ($a->end_ts === null || $a->end_ts > $t)) {
                return ['active_assignment', null, $a];
            }

            if ($a->end_ts !== null && $a->end_ts <= $t && ($lastEnd === null || $a->end_ts > $lastEnd)) {
                $lastEnd = $a->end_ts;
                $last = $a;
            }
        }

        if ($lastEnd === null) {
            return ['never_assigned', null, null];
        }

        $minutes = ($t - $lastEnd) / 60;
        $delay = (int) floor($minutes);

        return [match (true) {
            $minutes < 5 => 'expired_lt_5',
            $minutes < 10 => 'expired_5_10',
            $minutes < 15 => 'expired_10_15',
            $minutes < 20 => 'expired_15_20',
            $minutes < 30 => 'expired_20_30',
            $minutes < 45 => 'expired_30_45',
            $minutes < 60 => 'expired_45_60',
            $minutes < 120 => 'expired_1h_2h',
            $minutes < 240 => 'expired_2h_4h',
            $minutes < 480 => 'expired_4h_8h',
            $minutes < 1440 => 'expired_8h_24h',
            default => 'expired_gt_24h',
        }, $delay, $last];
    }

    private function parseMultiSelect($value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_string($value)) {
            return array_filter(explode(',', $value), fn ($v) => $v !== '');
        }

        return [];
    }
}
