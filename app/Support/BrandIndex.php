<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Index des fiches de marques pour les correspondances des Marques demandées (activées ou non, hors
 * config('brands.exclude_from_matching')) :
 *   byKey   clé du nom ou d'un autre nom (BrandName::key) → fiches
 *   byPhone numéro normalisé (BrandPhone::normalize) → fiches
 *   index inversé pour les noms proches : mots significatifs, 5 premières lettres de la clé, première et dernières lettres
 *   avec la longueur (fautes de frappe).
 * Construit une fois puis gardé en cache sous une clé faite de MAX(updated_at), COUNT(*) et MAX(id) de brands : il change
 * dès qu'une fiche change. Les vérifications d'intégrité (garde de clé à la création, autres noms) ne s'en servent jamais :
 * elles relisent la base (BrandRequestController).
 */
final class BrandIndex
{
    /** @var array<int, array> id → fiche */
    public array $brands = [];

    public array $byKey = [];

    public array $byPhone = [];

    private array $byWord = [];

    private array $byPrefix = [];

    private array $byEdge = [];

    /** Clés des fiches exclues des correspondances (BACKUP, essais) : elles restent prises pour les autres noms (A11). */
    public array $excludedKeys = [];

    public string $version = '';

    public static function version(): string
    {
        $v = DB::table('brands')->selectRaw('MAX(updated_at) AS u, COUNT(*) AS c, MAX(id) AS i')->first();

        // « 3| » : forme de l'index (excludedKeys, few, norm) ; à changer quand build() change
        return md5('3|' . ($v->u ?? '') . '|' . ($v->c ?? 0) . '|' . ($v->i ?? 0) . '|' . implode(',', config('brands.exclude_from_matching', [])));
    }

    public static function load(): self
    {
        $version = self::version();
        $data = Cache::remember("brand-index:{$version}", 3600, fn () => self::build());
        $index = new self();
        foreach ($data as $k => $v) {
            $index->{$k} = $v;
        }
        $index->version = $version;

        return $index;
    }

    private static function build(): array
    {
        $out = ['brands' => [], 'byKey' => [], 'byPhone' => [], 'byWord' => [], 'byPrefix' => [], 'byEdge' => [], 'excludedKeys' => []];
        foreach (DB::table('brands')->whereIn('id', config('brands.exclude_from_matching', []))->get(['id', 'name', 'aliases']) as $b) {
            foreach ([(string) $b->name, ...BrandName::aliases($b->aliases)] as $n) {
                if (($k = BrandName::key($n)) !== '') {
                    $out['excludedKeys'][$k][] = (int) $b->id;
                }
            }
        }
        $rows = DB::table('brands')->whereNotIn('id', config('brands.exclude_from_matching', []))
            ->get(['id', 'name', 'aliases', 'enabled', 'phonenumber', 'can_transfer', 'transfer_announcement', 'type', 'updated_at']);
        foreach ($rows as $b) {
            $names = [];
            foreach ([(string) $b->name, ...BrandName::aliases($b->aliases)] as $n) {
                $key = BrandName::key($n);
                if ($key === '') {
                    continue;
                }
                $names[] = ['name' => $n, 'key' => $key, 'words' => BrandName::words($n), 'norm' => BrandName::normalize($n)];
            }
            $norm = BrandPhone::normalize($b->phonenumber);
            $out['brands'][$b->id] = [
                'id' => (int) $b->id,
                'name' => (string) $b->name,
                'key' => BrandName::key($b->name),
                'aliases' => BrandName::aliases($b->aliases),
                'enabled' => (bool) $b->enabled,
                'phone' => $b->phonenumber,
                'norm' => $norm,
                'can_transfer' => (bool) $b->can_transfer,
                'announce' => (bool) $b->transfer_announcement,
                'type' => $b->type,
                'updated_at' => $b->updated_at,
                'names' => $names,
            ];
            foreach ($names as $n) {
                $out['byKey'][$n['key']][$b->id] = true;
                foreach ($n['words'] as $w) {
                    $out['byWord'][$w][$b->id] = true;
                }
                if (strlen($n['key']) >= 5) {
                    $out['byPrefix'][substr($n['key'], 0, 5)][$b->id] = true;
                }
                $len = strlen($n['key']);
                $out['byEdge']['f' . $n['key'][0] . $len][$b->id] = true;
                $out['byEdge']['l' . substr($n['key'], -2) . $len][$b->id] = true;
            }
            if ($norm) {
                $out['byPhone'][$norm][$b->id] = true;
            }
        }
        foreach (['byKey', 'byPhone', 'byWord', 'byPrefix', 'byEdge'] as $m) {
            $out[$m] = array_map('array_keys', $out[$m]);
        }

        return $out;
    }

    /** Fiches dont le nom ou un autre nom a cette clé. */
    public function forKey(?string $key): array
    {
        return $key ? ($this->byKey[$key] ?? []) : [];
    }

    /** Toutes les fiches qui portent cette clé, exclues des correspondances comprises : une clé prise ne se propose pas (A11). */
    public function takenBy(?string $key): array
    {
        return $key ? [...$this->forKey($key), ...($this->excludedKeys[$key] ?? [])] : [];
    }

    /** Fiches qui ont ce numéro (normalisé). */
    public function forPhone(?string $norm): array
    {
        return $norm ? ($this->byPhone[$norm] ?? []) : [];
    }

    /** Clé du nom d'une fiche (marque) : deux fiches de même clé sont la même marque en double. */
    public function brandKey(int $id): string
    {
        return $this->brands[$id]['key'] ?? '';
    }

    /**
     * Fiches proches d'un nom : [id => ['rank', 'reason', 'via']], la meilleure raison par fiche (rang 1 = nom identique,
     * 2 mêmes mots, 3 commence pareil, 4 mots en commun, 5 faute de frappe, 6 même premier mot).
     */
    public function near(?string $name): array
    {
        $key = BrandName::key($name);
        if ($key === '') {
            return [];
        }
        $words = BrandName::words($name);
        $norm = BrandName::normalize($name);
        $cand = $this->forKey($key);
        foreach ($words as $w) {
            array_push($cand, ...($this->byWord[$w] ?? []));
        }
        if (strlen($key) >= 5) {
            array_push($cand, ...($this->byPrefix[substr($key, 0, 5)] ?? []));
        }
        $len = strlen($key);
        if ($len >= 4) {
            for ($l = $len - 2; $l <= $len + 2; $l++) {
                array_push($cand, ...($this->byEdge['f' . $key[0] . $l] ?? []), ...($this->byEdge['l' . substr($key, -2) . $l] ?? []));
            }
        }
        $out = [];
        foreach (array_unique($cand) as $id) {
            $b = $this->brands[$id];
            $best = null;
            foreach ($b['names'] as $n) {
                $hit = self::match($key, $words, $n, $norm);
                if ($hit && (!$best || $hit['rank'] < $best['rank'])) {
                    $best = $hit + ['via' => $n['name'] !== $b['name'] ? $n['name'] : null];
                }
            }
            if ($best) {
                $out[$id] = $best;
            }
        }
        uasort($out, fn ($a, $b) => $a['rank'] <=> $b['rank']);

        return $out;
    }

    /**
     * Deux noms proches ? Règles des Marques demandées : nom identique, mêmes mots (tous les mots significatifs du nom le
     * plus court dans le plus long), commence pareil (5 caractères au moins, et le nom le plus court finit sur une fin de mot
     * du plus long : « Boulanger » ne commence pas « Boulangerie Martin », O2 du tour 2), mots en commun (la moitié au
     * moins), faute de frappe (1 lettre jusqu'à 7, 2 au-delà), même premier mot (4 lettres au moins).
     * $norm et $n['norm'] : noms normalisés avec leurs espaces (BrandName::normalize), pour les fins de mot.
     */
    public static function match(string $key, array $words, array $n, ?string $norm = null): ?array
    {
        if ($n['key'] === '' || $key === '') {
            return null;
        }
        if ($n['key'] === $key) {
            return ['rank' => 1, 'reason' => 'nom identique'];
        }
        [$few, $many] = count($words) <= count($n['words']) ? [$words, $n['words']] : [$n['words'], $words];
        if ($few && !array_diff($few, $many)) {
            // few : les mots du nom le plus court (un seul mot courant ne fait pas une correspondance forte, A5)
            return ['rank' => 2, 'reason' => 'mêmes mots', 'few' => $few];
        }
        [$short, $long] = strlen($key) <= strlen($n['key']) ? [$key, $n['key']] : [$n['key'], $key];
        if (strlen($short) >= 5 && str_starts_with($long, $short)) {
            $longNorm = $long === $n['key'] ? ($n['norm'] ?? null) : $norm;
            if ($longNorm === null || self::wordEnd($longNorm, strlen($short))) {
                return ['rank' => 3, 'reason' => 'commence pareil'];
            }
        }
        $common = array_intersect($words, $n['words']);
        $all = array_unique([...$words, ...$n['words']]);
        if ($common && count($all) && count($common) / count($all) >= 0.5) {
            return ['rank' => 4, 'reason' => 'mots en commun'];
        }
        $len = max(strlen($key), strlen($n['key']));
        if ($len >= 4 && abs(strlen($key) - strlen($n['key'])) <= 2 && levenshtein($key, $n['key']) <= ($len <= 7 ? 1 : 2)) {
            return ['rank' => 5, 'reason' => 'faute de frappe'];
        }
        if (($words[0] ?? null) && strlen($words[0]) >= 4 && $words[0] === ($n['words'][0] ?? null)) {
            return ['rank' => 6, 'reason' => 'même premier mot'];
        }

        return null;
    }

    /** La position $len de la clé (sans espaces) tombe-t-elle sur une fin de mot du nom normalisé ? */
    private static function wordEnd(string $norm, int $len): bool
    {
        $at = 0;
        foreach (explode(' ', $norm) as $w) {
            $at += strlen($w);
            if ($at === $len) {
                return true;
            }
            if ($at > $len) {
                return false;
            }
        }

        return false;
    }

    /** Ressemblance de deux noms (clés), de 0 à 1 : même seuil de 70 % que voxnode118 (TranscribeBrandRequests::LOOKS_LIKE). */
    public static function similarity(?string $a, ?string $b): float
    {
        [$a, $b] = [BrandName::key($a), BrandName::key($b)];
        $max = max(strlen($a), strlen($b));

        return $max ? 1 - levenshtein(substr($a, 0, 255), substr($b, 0, 255)) / $max : 0.0;
    }

    /** Deux noms liés : un motif de match() (rangs donnés) ou une ressemblance de 70 % ou plus. */
    public static function related(?string $a, ?string $b, array $ranks = [1, 2, 3, 4, 5, 6]): bool
    {
        $ka = BrandName::key($a);
        $kb = BrandName::key($b);
        if ($ka === '' || $kb === '') {
            return false;
        }
        $hit = self::match($ka, BrandName::words($a), ['key' => $kb, 'words' => BrandName::words($b), 'norm' => BrandName::normalize($b)], BrandName::normalize($a));

        return ($hit && in_array($hit['rank'], $ranks, true)) || self::similarity($a, $b) >= 0.7;
    }

    /**
     * Correspondance forte (pile « Nom proche », A5) : commence pareil, faute de frappe, ou mêmes mots quand le nom le plus
     * court a au moins deux mots significatifs, ou un seul mot que n'a qu'une fiche. « la banque ~ Allianz Banque » ou
     * « Menuiserie Garnier ~ Garnier » (« garnier » sur plusieurs fiches) restent des candidates faibles.
     */
    public function strong(array $hit): bool
    {
        if ($hit['rank'] === 2) {
            $few = $hit['few'] ?? [];

            return count($few) >= 2 || (count($few) === 1 && $this->wordCount($few[0]) <= 1);
        }

        return in_array($hit['rank'], [3, 5], true);
    }

    /** Nombre de marques distinctes (clé du nom : fiches jumelles comptées une fois) qui ont ce mot (A8). */
    public function wordBrands(string $word): int
    {
        return count(array_unique(array_map(fn ($id) => $this->brands[$id]['key'] ?? (string) $id, $this->byWord[$word] ?? [])));
    }

    /** Nombre de fiches qui ont ce mot significatif dans leur nom ou un autre nom. */
    public function wordCount(string $word): int
    {
        return count($this->byWord[$word] ?? []);
    }
}
