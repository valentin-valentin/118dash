<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Marques demandées : ce que 118dash calcule pour une demande (les appels en attente d'un même name_key), à partir de la
 * base seule (plan docs/refonte/marques/plan.md § 8.1) :
 *   - marques visées par le numéro trouvé, le nom tapé et le nom entendu principal ; désaccord ;
 *   - pile (la première qui s'applique) : 1 Numéro déjà connu, 2 Nom déjà connu, 3 Nom proche, 4 Pas encore analysée,
 *     5 Numéro trouvé, 6 Sans numéro ;
 *   - proposition (une seule fiche visée, activée) et admissibilité au lot, avec la raison quand elle ne l'est pas ;
 *   - autres noms proposés pour une fiche, cochés ou non.
 */
final class BrandRequestTriage
{
    public const PILES = [
        1 => 'Numéro déjà connu',
        2 => 'Nom déjà connu',
        3 => 'Nom proche',
        4 => 'Pas encore analysée',
        5 => 'Numéro trouvé',
        6 => 'Sans numéro',
    ];

    // Fenêtre de la transcription (voxnode118, app:transcribe-brand-requests) : au-delà, une demande ne sera plus analysée
    public const ANALYSIS_DAYS = 7;

    public function __construct(public BrandIndex $index, private array $typedCounts = [])
    {
    }

    /**
     * Une demande. $rows : ses appels en attente (id, name, called, created_at, transcript, heard_names, audio_at) ;
     * $search : sa recherche de numéro (self::search) ou null.
     */
    public function group(string $key, Collection $rows, ?array $search): array
    {
        $names = self::rankNames($rows->countBy('name'));
        $typed = (string) array_key_first($names);
        $heard = self::heard($rows);
        $transcribed = $rows->contains(fn ($r) => $r->transcript !== null);
        $firstAt = $rows->min('created_at');
        $lastAt = $rows->max('created_at');
        $young = Carbon::parse($lastAt, 'UTC')->greaterThan(now()->subDays(self::ANALYSIS_DAYS));
        $idx = $this->index;

        // Marques visées : numéro (un des numéros trouvés, normalisé), nom tapé (clé du groupe), nom entendu principal
        $byNum = [];
        foreach ($search['suggestions'] ?? [] as $i => $s) {
            foreach ($idx->forPhone($s['norm']) as $id) {
                $byNum[$id] ??= $i;
            }
        }
        $byTyped = $idx->forKey($key);
        $heardKey = $heard['main'] !== null ? BrandName::key($heard['main']) : '';
        $byHeard = $heardKey !== '' ? $idx->forKey($heardKey) : [];
        $byName = array_values(array_unique([...$byTyped, ...$byHeard]));
        $all = array_values(array_unique([...array_keys($byNum), ...$byName]));
        $marques = fn (array $ids) => array_unique(array_map(fn ($id) => $idx->brandKey($id), $ids));
        $disagree = $byNum && $byName && !array_intersect($marques(array_keys($byNum)), $marques($byName));

        $pile = null;
        $designated = null;
        $reason = null;
        $sub = '';
        $lot = null;
        $sure = false;
        $near = [];
        $motif = null;

        if ($all) {
            $pile = $byNum && !$disagree ? 1 : 2;
            $one = count($all) === 1 ? $idx->brands[$all[0]] : null;
            // Même motif que les candidates du dossier (A8) : « même numéro et même nom » quand le nom vise aussi la fiche
            // Le nom qui correspond est dit (A2 : « même nom » au-dessus de « Coifca Bail → Cofica Bail » se contredisait)
            $motif = $pile === 1
                ? (count($all) === 1 && in_array($all[0], $byName, true) ? self::numberAndName(in_array($all[0], $byTyped, true), in_array($all[0], $byHeard, true)) : 'même numéro')
                : (in_array($all[0], $byTyped, true) ? 'nom tapé' : 'nom entendu');
            if ($disagree) {
                $a = $idx->brands[$byName[0]]['name'];
                $b = $idx->brands[array_key_first($byNum)]['name'];
                $reason = 'désaccord';
                // Numéro relevé sur le site d'une autre marque (self::otherSite) : la fiche du nom passe en 1 et celle du numéro
                // en 2 (O1 de la finition 3). Ni la pile ni le lot ne changent (question à voxnode118, finition 2)
                $numOther = collect(array_unique($byNum))->every(fn ($i) => self::otherSite($search['suggestions'][$i], $search['searched_name'] ?? null));
                if ($numOther) {
                    $all = array_values(array_unique([...$byName, ...array_keys($byNum)]));
                }
                // Dans l'ordre des candidates (touche 1, touche 2), court pour tenir dans la liste (O4) ; le détail est au dossier
                $sub = $numOther ? "désaccord : {$a} / {$b} (autre site)" : "désaccord : {$b} / {$a}";
            } elseif (!$one) {
                // Deux fiches d'une même marque en double, ou deux marques qui partagent un numéro (A9)
                $reason = count($all) . (count($marques($all)) > 1 ? ' marques' : ' fiches');
                $names2 = array_values(array_unique(array_map(fn ($id) => $idx->brands[$id]['name'], $all)));
                $sub = $reason . ' : ' . implode(', ', array_slice($names2, 0, 2)) . (count($names2) > 2 ? '…' : '');
            } else {
                if ($one['enabled']) {
                    $designated = $one['id'];
                } else {
                    $reason = 'désactivée';
                }
                if (!$reason && $pile === 1) {
                    $s = $search['suggestions'][$byNum[$one['id']]];
                    $reason = match (true) {
                        $s['premium'] => 'surtaxé',
                        !$s['official_source'] => 'autre source',
                        $s['confidence'] !== 'haute' => "confiance {$s['confidence']}",
                        !$this->nameLinked($names, $heard['main'], $one) => 'nom différent',
                        default => null,
                    };
                }
                // Motif écrit seulement s'il diffère du motif ordinaire de la pile (D15, N8) : « → Primagaz » suffit en pile 1
                // quand numéro et nom désignent la fiche ; le motif complet reste dans le dossier et le récapitulatif
                $plain = !$reason && ($pile === 1 ? $motif !== 'même numéro' : $motif === 'nom tapé');
                $sub = '→ ' . $one['name'] . ($plain ? '' : ' · ' . ($reason ?? $motif));
            }
            if (!$reason && $designated) {
                $lot = [
                    'brand' => ['id' => $designated, 'name' => $idx->brands[$designated]['name']],
                    'motif' => $motif,
                    'confidence' => $pile === 1 ? $search['suggestions'][$byNum[$designated]]['confidence'] : null,
                    'heard' => $motif === 'nom entendu',
                    'aliases' => $this->aliasOptions($names, $heard, $idx->brands[$designated]),
                ];
            }
        } else {
            // Proches : forts (mêmes mots, commence pareil, faute de frappe) depuis les noms tapés et le nom entendu principal
            foreach ([...array_keys($names), ...($heard['main'] !== null ? [$heard['main']] : [])] as $n) {
                foreach ($idx->near((string) $n) as $id => $hit) {
                    if ($idx->strong($hit) && (!isset($near[$id]) || $hit['rank'] < $near[$id]['rank'])) {
                        $near[$id] = $hit;
                    }
                }
            }
            uasort($near, fn ($a, $b) => $a['rank'] <=> $b['rank']);
            $analysed = $transcribed && $search !== null;
            if ($near) {
                $pile = 3;
                $first = $idx->brands[array_key_first($near)];
                // La pile dit déjà « Nom proche » : la fiche et le motif seulement, comme « → Primagaz » des piles 1 et 2 (O3)
                $sub = '→ ' . $first['name'] . ' · ' . reset($near)['reason'];
            } elseif ((!$transcribed && $young) || ($transcribed && $search === null)) {
                // Pas encore transcrite (fenêtre de 7 jours), ou transcrite et numéro pas encore cherché : la recherche n'a
                // pas de limite d'âge (voxnode118 FindBrandNumbers), elle viendra quel que soit l'âge (A5)
                $pile = 4;
                $sub = !$transcribed ? 'pas encore transcrite' : 'numéro pas encore cherché';
            } elseif ($analysed && $search['status'] === 'done' && $search['found'] && $search['suggestions']) {
                $pile = 5;
                $s = $search['suggestions'][0];
                // Même raison que le formulaire de création (O3) : « site officiel » pour un numéro sûr, sinon ce qui l'empêche
                $doubt = self::numberDoubt($s);
                $sure = $doubt === null;
                $sub = BrandPhone::display($s['number']) . ' · ' . ($doubt ?? 'site officiel') . (count($search['suggestions']) > 1 ? ' · ' . count($search['suggestions']) . ' numéros' : '');
            } else {
                $pile = 6;
                $sub = match (true) {
                    !$analysed => 'non analysée',
                    $heard['state'] === 'never' => 'jamais nommée',
                    $search['status'] === 'failed' => 'recherche impossible',
                    default => 'aucun numéro trouvé',
                };
                $reason = !$analysed ? 'non analysée' : null;
            }
        }

        return [
            'key' => $key,
            'name' => $typed,
            'names' => $names,
            'heard' => $heard,
            'calls' => $rows->count(),
            'support' => $rows->filter(fn ($r) => !preg_match('/^118/', (string) $r->called))->count(),
            'first_at' => $firstAt,
            'last_at' => $lastAt,
            'transcribed' => $transcribed,
            'search' => $search,
            'by_num' => $byNum,
            'by_typed' => $byTyped,
            'by_heard' => $byHeard,
            'all' => $all,
            'disagree' => $disagree,
            'pile' => $pile,
            'designated' => $designated,
            'reason' => $reason,
            'motif' => $motif,
            'near' => $near,
            'sub' => $sub,
            'lot' => $lot,
            // Pile 5 : premier numéro sûr (officiel, confiance haute, non surtaxé), placé en tête de la pile (O3)
            'sure' => $sure,
        ];
    }

    /** Ce qui empêche d'activer le transfert d'office vers un numéro trouvé, dans les mots de la liste ; null s'il est sûr. */
    public static function numberDoubt(array $s): ?string
    {
        return match (true) {
            $s['premium'] => 'surtaxé',
            !$s['official_source'] => 'autre source',
            $s['confidence'] !== 'haute' => "confiance {$s['confidence']}",
            default => null,
        };
    }

    // Mots qui ne disent rien d'une marque dans une adresse de site (otherSite), en plus des mots de moins de 3 lettres
    private const SITE_GENERIC = ['service', 'services', 'client', 'clients', 'france', 'assurance', 'assurances', 'assistance', 'groupe', 'group',
        'banque', 'les', 'des', 'pro', 'sas', 'and', 'contact', 'numero', 'support', 'direct', 'online', 'mon', 'votre'];

    /**
     * Numéro donné « site officiel » par la recherche, mais trouvé sur un site dont l'adresse ne contient aucun mot du nom cherché
     * (mots de 3 lettres et plus, hors mots génériques) : c'est le site d'une autre marque (O3 de la finition 2 : Selectour sur
     * francetoner.fr, Domofinance sur alsaair.fr). Vérifié sur la base de dev : 14 sources sur 246 « officielles », toutes d'une
     * autre marque, aucune fausse alerte. Affichage et ordre des candidates seulement : ni la pile ni le lot.
     */
    public static function otherSite(array $s, ?string $searched): bool
    {
        if (!$s['official_source'] || !$s['source_url'] || !$searched) {
            return false;
        }
        $host = explode('.', preg_replace('/^www\./', '', (string) parse_url($s['source_url'], PHP_URL_HOST)));
        array_pop($host);
        $dk = BrandName::key(implode(' ', $host));
        $nk = BrandName::key($searched);
        if ($dk === '' || $nk === '' || str_contains($dk, $nk) || str_contains($nk, $dk)) {
            return false;
        }
        foreach (preg_split('/[^\p{L}\p{N}]+/u', $searched) as $w) {
            $wk = BrandName::key($w);
            if (strlen($wk) >= 3 && !in_array($wk, self::SITE_GENERIC, true) && str_contains($dk, $wk)) {
                return false;
            }
        }

        return true;
    }

    /** Motif d'une fiche visée par le numéro et par un nom : lequel des noms (tapé, entendu ou les deux) est identique (A2). */
    public static function numberAndName(bool $typed, bool $heard): string
    {
        return $typed && $heard ? 'même numéro, nom tapé et entendu' : ($typed ? 'même numéro et nom tapé' : 'même numéro et nom entendu');
    }

    /** Pile 1 : le nom de la fiche a un lien avec le nom tapé ou le nom entendu principal (motif de match ou 70 %). */
    private function nameLinked(array $names, ?string $heardMain, array $brand): bool
    {
        foreach ([...array_keys($names), ...($heardMain !== null ? [$heardMain] : [])] as $n) {
            foreach ($brand['names'] as $bn) {
                if (BrandIndex::related((string) $n, $bn['name'])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Autres noms proposés pour une fiche : nom tapé (le mieux écrit), nom entendu principal, autres formes entendues.
     * Pas proposé : une clé vide, déjà sur la fiche, ou prise par une autre fiche (nom ou autre nom, activée ou non, fiches
     * exclues des correspondances comprises, A11).
     * Coché d'office :
     *   - le nom tapé, seulement quand la fiche est désignée par le numéro ou par un nom identique ($designated : piles 1
     *     et 2, O2) et s'il a le motif « mêmes mots » ou « commence pareil » avec elle ou lui ressemble à 70 % ou plus ;
     *     une fiche venue d'un nom proche ou de la palette n'a rien de coché : une erreur ne se répète pas à chaque appel ;
     *   - une forme entendue, seulement si elle ressemble à 70 % ou plus et qu'un agent l'a déjà tapée (O6) : une forme mal
     *     transcrite que personne ne tape n'aide pas le softphone.
     * Le fait compte des appels (une demande = les appels d'un même nom tapé, A2).
     */
    public function aliasOptions(array $names, array $heard, array $brand, bool $designated = true): array
    {
        $own = array_column($brand['names'], 'key');
        $opts = [];
        $seen = [];
        $push = function (string $n, string $source) use (&$opts, &$seen, $own, $brand, $designated) {
            $k = BrandName::key($n);
            if ($k === '' || isset($seen[$k]) || in_array($k, $own, true)) {
                return;
            }
            $seen[$k] = true;
            if (array_diff($this->index->takenBy($k), [$brand['id']])) {
                return; // clé prise par une autre fiche
            }
            $typed = $this->typedCounts[$k] ?? 0;
            $checked = false;
            foreach ($brand['names'] as $bn) {
                $checked = $checked || ($source === 'tapé'
                    ? $designated && BrandIndex::related($n, $bn['name'], [2, 3])
                    : $typed > 0 && BrandIndex::similarity($n, $bn['name']) >= 0.7);
            }
            $words = BrandName::words($n);
            $fact = $source === 'tapé'
                ? 'tapé dans ' . self::plural(max(1, $typed), 'appel', 'appels')
                : 'entendu' . ($typed ? ' · tapé dans ' . self::plural($typed, 'appel', 'appels') : '');
            // Marques distinctes (fiches jumelles comptées une fois, A8)
            if (count($words) === 1 && ($c = $this->index->wordBrands($words[0])) >= 2) {
                $fact .= ' · ' . $c . ' marques ont ce mot';
            }
            $opts[] = ['name' => $n, 'source' => $source, 'checked' => $checked, 'fact' => $fact];
        };
        $push((string) array_key_first($names), 'tapé');
        if ($heard['main'] !== null) {
            $push($heard['main'], 'entendu');
        }
        foreach ($heard['others'] as $h) {
            $push((string) $h, 'entendu');
        }

        return $opts;
    }

    // ─── Outils ───────────────────────────────────────────────────────────────

    /**
     * Nom compris dans les appels (heard_names : le plus probable d'abord, puis d'autres formes) :
     *   main = le premier nom le plus fréquent parmi les appels ; others = les autres formes, sans doublon de clé ;
     *   state = names | never (transcrits, marque jamais nommée) | null (pas encore transcrit).
     */
    public static function heard(Collection $rows): array
    {
        $lists = $rows->map(fn ($r) => $r->heard_names === null ? null : (json_decode($r->heard_names, true) ?: []));
        $named = $lists->filter(fn ($l) => is_array($l) && $l)->values();
        if ($named->isEmpty()) {
            return ['main' => null, 'others' => [], 'state' => $lists->contains(fn ($l) => $l === []) ? 'never' : null];
        }
        $main = (string) $named->map(fn ($l) => (string) $l[0])->countBy()->sortDesc()->keys()->first();
        $all = collect([$main])->concat($named->flatten()->map(fn ($n) => (string) $n))->unique(fn ($n) => BrandName::key($n))->values();

        return ['main' => $main, 'others' => $all->slice(1)->values()->all(), 'state' => 'names'];
    }

    /** Noms tapés [nom => appels], du plus fréquent au moins fréquent ; à égalité, celui écrit avec majuscules ou espaces. */
    public static function rankNames(Collection $counts): array
    {
        $styled = fn ($name) => (int) (preg_match('/[A-ZÀ-Ý]/u', (string) $name) === 1) + (int) str_contains((string) $name, ' ');
        $out = [];
        foreach ($counts->sortBy(fn ($count, $name) => [-$count, -$styled($name)]) as $name => $count) {
            $out[(string) $name] = $count;
        }

        return $out;
    }

    /**
     * Recherche de numéro (brand_number_searches) : numéros normalisés ; les payants (+3381, +3382, +3389) après les autres,
     * l'ordre de ChatGPT gardé dans chaque groupe ; premium recalculé.
     */
    public static function search(object $r): array
    {
        $list = $r->suggestions === null ? [] : (json_decode($r->suggestions, true) ?: []);
        $list = array_map(fn ($s) => [
            'number' => (string) ($s['number'] ?? ''),
            'norm' => BrandPhone::normalize($s['number'] ?? null),
            'service' => $s['service'] ?? null,
            'source_url' => $s['source_url'] ?? null,
            'official_source' => (bool) ($s['official_source'] ?? false),
            'other_site' => self::otherSite(['official_source' => (bool) ($s['official_source'] ?? false), 'source_url' => $s['source_url'] ?? null], $r->searched_name),
            'justification' => $s['justification'] ?? null,
            'confidence' => $s['confidence'] ?? 'faible',
            'premium' => BrandPhone::premium($s['number'] ?? null),
        ], $list);
        $list = [...array_values(array_filter($list, fn ($s) => !$s['premium'])), ...array_values(array_filter($list, fn ($s) => $s['premium']))];

        return [
            'status' => $r->status,
            'found' => (bool) $r->found,
            'summary' => $r->summary,
            'searched_name' => $r->searched_name,
            'suggestions' => $list,
        ];
    }

    public static function plural(int $n, string $one, string $many): string
    {
        return number_format($n, 0, ',', ' ') . ' ' . ($n > 1 ? $many : $one);
    }
}
