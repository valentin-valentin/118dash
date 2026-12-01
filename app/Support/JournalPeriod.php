<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Période d'un journal (page Numéros, vues Assignations et Routage), en heure de Paris, convertie en UTC pour la base.
 *   period=day&date=AAAA-MM-JJ   → le jour, comparé au même jour de la semaine précédente (J-7) ;
 *   period=week&week=AAAA-Wss    → la semaine ISO, comparée à la précédente (S-1) ;
 *   period=month&month=AAAA-MM   → le mois, comparé au mois précédent à jour égal (même durée écoulée si le mois est en cours).
 * Une période en cours est coupée à maintenant, et sa comparaison à la même durée.
 */
class JournalPeriod
{
    public const TZ = 'Europe/Paris';

    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public CarbonImmutable $cmpFrom,
        public CarbonImmutable $cmpTo,
    ) {}

    public static function fromRequest(Request $r): self
    {
        $now = CarbonImmutable::now(self::TZ);
        switch ($r->input('period')) {
            case 'week':
                $w = (string) $r->input('week');
                $from = preg_match('/^(\d{4})-W(\d{2})$/', $w, $m)
                    ? CarbonImmutable::now(self::TZ)->setISODate((int) $m[1], (int) $m[2])->startOfDay()
                    : $now->startOfWeek();
                $to = $from->addWeek();
                $cmpFrom = $from->subWeek();
                break;
            case 'month':
                $mo = (string) $r->input('month');
                $from = preg_match('/^\d{4}-\d{2}$/', $mo) ? CarbonImmutable::parse("{$mo}-01", self::TZ)->startOfDay() : $now->startOfMonth();
                $to = $from->addMonth();
                $cmpFrom = $from->subMonth();
                break;
            default:
                $d = (string) $r->input('date');
                $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? CarbonImmutable::parse($d, self::TZ)->startOfDay() : $now->startOfDay();
                $to = $from->addDay();
                $cmpFrom = $from->subWeek();
        }
        // Période en cours : coupée à maintenant ; la comparaison prend la même durée (mois : à jour égal)
        $end = $to->min($now);
        $cmpTo = $cmpFrom->add($from->diff($end));
        if ($r->input('period') === 'month' && $end->eq($to)) {
            $cmpTo = $from;
        }

        return new self($from->utc(), $end->utc(), $cmpFrom->utc(), $cmpTo->min($from)->utc());
    }
}
