<?php

namespace App\Support;

use App\Models\Call;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Transferts des 30 derniers jours vers des fiches : une seule règle pour le tableau des Marques, la palette et les
 * candidates des Marques demandées (A6, règle A12 du plan ; A1 et A3 du tour 2 de la page réelle).
 *   - appels transférés (duration_transfer > 0) **arrivés à la marque** : brand_phonenumber non vide et différent du
 *     service interne (BACKUP, RIGHT(brand_phonenumber, 9) = BrandPhone::BACKUP_TAIL), tests exclus ; la même base que
 *     la durée (durations) ;
 *   - attribués par clé de nom (BrandName::key) : « FNAC » sur l'appel compte pour la fiche « Fnac », « Booking » pour
 *     « Booking.com » ; les fiches de même clé sont les fiches jumelles ;
 *   - une fiche seule sous sa clé : tous les transferts de cette clé ;
 *   - plusieurs fiches de même clé : par clé et numéro normalisé ; si plusieurs ont aussi le même numéro, les transferts
 *     leur sont communs (shared = nombre de fiches qui se les partagent).
 * Fenêtre : les 30 derniers jours de Paris, aujourd'hui compris (depuis minuit, il y a 29 jours), la période « Dates » de la
 * page Appels : le lien de la fiche marque vers ses appels transférés y retrouve le même nombre.
 * Renvoie [id => ['n', 'last', 'shared', 'names' : noms de marque des appels comptés]].
 */
final class BrandTransfers
{
    public const DAYS = 30;

    private const TZ = 'Europe/Paris';

    /**
     * Pour quelques fiches (une page du tableau, les candidates d'un dossier, la fiche marque). $brands : [{id, name,
     * phonenumber}]. $before : fenêtre décalée d'autant de jours (30 : les 30 jours d'avant, comparaison de la fiche).
     */
    public static function forBrands(iterable $brands, int $before = 0): array
    {
        [$brands, $twins, $names] = self::prepare($brands);
        if (!$names) {
            return [];
        }

        return self::compute($brands, self::query($before)->whereIn('brand_name', $names)->get(), $twins);
    }

    /** Début de la fenêtre (UTC) : minuit à Paris, il y a 29 jours (+ $before jours). */
    public static function since(int $before = 0): Carbon
    {
        return Carbon::now(self::TZ)->startOfDay()->subDays(self::DAYS - 1 + $before)->utc();
    }

    /**
     * Durée des transferts arrivés à la marque, moyenne et médiane en secondes, avec la même attribution aux fiches que
     * les comptes : [id => ['avg', 'median']] (fiches sans transfert absentes).
     */
    public static function durations(iterable $brands): array
    {
        [$brands, $twins, $names] = self::prepare($brands);
        if (!$names) {
            return [];
        }
        return self::stats($brands, self::durationRows()->whereIn('brand_name', $names)->get(), $twins);
    }

    /** Pour toutes les fiches (palette, tri du tableau des Marques), gardé 5 min. */
    public static function all(): array
    {
        return Cache::remember('brand-transfers:30:all:v3', 300, function () {
            $all = self::normalize(DB::table('brands')->get(['id', 'name', 'phonenumber']));

            return self::compute($all, self::query()->get(), $all->groupBy('key'));
        });
    }

    /** Durées de toutes les fiches (tri du tableau des Marques sur toute la liste filtrée), gardées 5 min comme all(). */
    public static function allDurations(): array
    {
        return Cache::remember('brand-transfers:30:durations:v2', 300, function () {
            $all = self::normalize(DB::table('brands')->get(['id', 'name', 'phonenumber']));

            return self::stats($all, self::durationRows()->get(), $all->groupBy('key'));
        });
    }

    /** Transferts arrivés à la marque comptés par nom, numéro et durée : la moyenne et la médiane sans lire chaque appel. */
    private static function durationRows()
    {
        return self::arrived()->groupBy('brand_name', 'brand_phonenumber', 'duration_transfer')->selectRaw('brand_name, brand_phonenumber, duration_transfer, COUNT(*) AS n');
    }

    /** Moyenne et médiane (secondes, arrondies) par fiche, à partir des lignes [durée, nombre] de durationRows(). */
    private static function stats($brands, $rows, $twins): array
    {
        $byKey = $rows->groupBy(fn ($r) => BrandName::key($r->brand_name));
        $out = [];
        foreach ($brands as $b) {
            if ($b->key === '') {
                continue;
            }
            $v = self::mine($b, $byKey, $twins)->map(fn ($r) => [(int) $r->duration_transfer, (int) $r->n])->sortBy(fn ($x) => $x[0])->values();
            $n = $v->sum(fn ($x) => $x[1]);
            if (!$n) {
                continue;
            }
            // Médiane : valeurs aux rangs (n-1)/2 et n/2 (à partir de 0), lues sur les nombres cumulés
            $at = function (int $rank) use ($v) {
                $c = 0;
                foreach ($v as [$d, $k]) {
                    $c += $k;
                    if ($rank < $c) {
                        return $d;
                    }
                }

                return 0;
            };
            $out[$b->id] = ['avg' => (int) round($v->sum(fn ($x) => $x[0] * $x[1]) / $n), 'median' => (int) round(($at(intdiv($n - 1, 2)) + $at(intdiv($n, 2))) / 2)];
        }

        return $out;
    }

    /** Fiches demandées, leurs fiches jumelles (même clé de nom, toutes les fiches) et les noms à chercher sur les appels. */
    private static function prepare(iterable $brands): array
    {
        $brands = self::normalize($brands);
        $keys = $brands->pluck('key')->filter()->unique()->flip();
        $twins = self::normalize(DB::table('brands')->get(['id', 'name', 'phonenumber']))->filter(fn ($b) => isset($keys[$b->key]))->groupBy('key');
        $names = $twins->flatten(1)->pluck('name')->concat($brands->pluck('name'))->unique()->values()->all();

        return [$brands, $twins, $names];
    }

    private static function normalize(iterable $brands): Collection
    {
        return collect($brands)->map(fn ($b) => (object) ['id' => (int) $b->id, 'name' => (string) $b->name, 'phonenumber' => $b->phonenumber, 'key' => BrandName::key($b->name)]);
    }

    /** Transferts arrivés à la marque : jamais ceux renvoyés au service interne (BACKUP). */
    private static function arrived(int $before = 0)
    {
        return Call::excludeTests(DB::table('calls'))->where('called_at', '>=', self::since($before))
            ->when($before > 0, fn ($q) => $q->where('called_at', '<', self::since($before - self::DAYS)))->where('duration_transfer', '>', 0)
            ->whereNotNull('brand_name')->where('brand_phonenumber', '!=', '')->whereRaw("RIGHT(brand_phonenumber, 9) <> '" . BrandPhone::BACKUP_TAIL . "'");
    }

    private static function query(int $before = 0)
    {
        return self::arrived($before)->groupBy('brand_name', 'brand_phonenumber')->selectRaw('brand_name, brand_phonenumber, COUNT(*) AS n, MAX(called_at) AS last');
    }

    /** Lignes d'appels d'une fiche : celles de sa clé ; avec des fiches jumelles, seulement celles de son numéro. */
    private static function mine(object $b, $byKey, $twins): Collection
    {
        $mine = $byKey[$b->key] ?? collect();
        if (($twins[$b->key] ?? collect())->count() > 1) {
            $norm = BrandPhone::normalize($b->phonenumber);
            $mine = $norm ? $mine->filter(fn ($r) => BrandPhone::normalize($r->brand_phonenumber) === $norm) : collect();
        }

        return $mine;
    }

    private static function compute($brands, $rows, $twins): array
    {
        $byKey = $rows->groupBy(fn ($r) => BrandName::key($r->brand_name));
        $out = [];
        foreach ($brands as $b) {
            $mine = $b->key === '' ? collect() : self::mine($b, $byKey, $twins);
            $shared = 1;
            $same = $twins[$b->key] ?? collect();
            if ($same->count() > 1 && ($norm = BrandPhone::normalize($b->phonenumber))) {
                $shared = $same->filter(fn ($t) => BrandPhone::normalize($t->phonenumber) === $norm)->count();
            }
            $last = $mine->max('last');
            $out[(int) $b->id] = ['n' => (int) $mine->sum('n'), 'last' => $last ? \Carbon\Carbon::parse($last, 'UTC')->toIso8601String() : null, 'shared' => max(1, $shared),
                'names' => $mine->pluck('brand_name')->unique()->values()->all()];
        }

        return $out;
    }
}
