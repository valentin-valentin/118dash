<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\Phonenumber as ParcNumber;
use App\Support\BrandIndex;
use App\Support\BrandName;
use App\Support\BrandPhone;
use App\Support\BrandTransfers;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Recherche globale (palette ⌘K de la barre du haut, components/kit/SearchPalette.vue). Lecture seule.
 * Plan : docs/refonte/recherche/plan.md.
 *
 * Selon la saisie :
 *   - un identifiant d'appel (1 à 9 chiffres sans 0 initial, « #123 », « n° 123 ») ou un identifiant voxnode → l'appel ;
 *   - un numéro (chiffres, espaces, +, points, tirets) :
 *       complet (PhoneNumber::normalizeFr) → le numéro du parc, les appels de cet appelant (nombre et dernier appel),
 *       sa fiche de liste noire, les marques dont c'est le numéro de transfert ;
 *       partiel (4 chiffres au moins) → les numéros du parc et les numéros de marques qui le contiennent, et un lien vers
 *       les appels dont le numéro le contient (jamais la liste des appelants : un appelant n'apparaît que si la saisie est
 *       son numéro complet) ;
 *   - un texte (2 signes au moins) → marques (nom, autres noms ; désactivées comprises), demandes de marque en attente,
 *     agents (identifiant, prénom), sources, companies et providers.
 * Chaque groupe : 5 résultats au plus, « total » pour le lien « tout voir », « rank » du meilleur résultat (0 identique,
 * 1 commence pareil, 2 contient) pour l'ordre des groupes. Les pages et vues du menu sont cherchées dans le navigateur.
 */
class SearchController extends Controller
{
    private const MAX = 5;

    public function index(Request $request): JsonResponse
    {
        $raw = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $out = ['q' => $raw];
        if ($raw === '') {
            return response()->json($out);
        }

        // ─── Appel ───────────────────────────────────────────────────────────
        if (($call = $this->call($raw)) !== null) {
            $out[isset($call['missing']) ? 'missing' : 'call'] = $call['missing'] ?? $call;
        }

        // ─── Numéro ──────────────────────────────────────────────────────────
        $digitsOnly = preg_match('/^[\d\s.+()\-]+$/', $raw) === 1;
        $digits = preg_replace('/\D/', '', $raw);
        if ($digitsOnly && strlen($digits) >= 4) {
            $full = PhoneNumber::normalizeFr($raw) ?? self::foreign($raw);
            if ($full) {
                $out += $this->fullNumber($full);
            } else {
                $out += $this->partialNumber($raw);
            }
        }

        // ─── Texte ───────────────────────────────────────────────────────────
        $key = BrandName::key($raw);
        // Chiffres seuls, pas un numéro complet : aussi les marques dont le nom les contient (1001Pneus), comme la page Marques
        if ($digitsOnly && strlen($key) >= 2 && !isset($out['number'])) {
            $byName = $this->brands($key);
            $all = array_values(array_reduce([...($byName['all'] ?? []), ...($out['brands']['all'] ?? [])], fn ($m, $b) => $m + [$b['id'] => $b], []));
            if ($all) {
                $out['brands'] = $this->page($all, min($byName['rank'] ?? 2, $out['brands']['rank'] ?? 2));
            }
        }
        if (!$digitsOnly && strlen($key) >= 2) {
            $out['brands'] = $this->brands($key);
            $out['requests'] = $this->requests($key);
            $out['sources'] = $this->named(DB::table('sources')->get(['id', 'name']), $key);
            $out['suppliers'] = $this->suppliers($key);
        }
        // Agents : aussi par les chiffres de l'identifiant (« 011 » trouve dedi011)
        if (strlen($key) >= 2 && (!$digitsOnly || (strlen($digits) <= 4 && !preg_match('/^0\d?$/', $digits) && !str_contains($raw, '+')))) {
            $out['agents'] = $this->agents($key);
        }

        $out = array_map(fn ($v) => is_array($v) ? array_diff_key($v, ['all' => 1]) : $v, $out);

        return response()->json(array_filter($out, fn ($v) => $v !== null && $v !== [] && ($v['items'] ?? true) !== []));
    }

    /** Appel désigné par la saisie : identifiant 118dash (1 à 9 chiffres) ou identifiant voxnode (uuid, pbx-…). */
    private function call(string $raw): ?array
    {
        $v = preg_replace('/^(#|n°\s*|no\s*)/iu', '', $raw);
        $q = Call::query()->select(['id', 'called_at', 'caller', 'brand_name', 'agent_name']);
        if (preg_match('/^[1-9]\d{0,8}$/', $v)) {
            $c = $q->find((int) $v);
        } elseif (preg_match('/^(pbx-)?[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $raw) || preg_match('/^pbx-\S+$/i', $raw)) {
            $bare = preg_replace('/^pbx-/i', '', strtolower($raw));
            $c = $q->whereIn('voxnode_id', array_values(array_unique([strtolower($raw), $bare, "pbx-{$bare}"])))->first();
        } else {
            return null;
        }

        return $c ? [
            'id' => $c->id,
            'called_at' => $c->called_at?->toIso8601String(),
            'brand' => $c->brand_name ?: null,
            'agent' => $c->agent_name ?: null,
        ] : ['missing' => preg_replace('/^(#|n°\s*|no\s*)/iu', '', $raw)];
    }

    /** Numéro étranger complet (« +32 2 745 95 00 », « 0032… ») au format international, sinon null. */
    private static function foreign(string $raw): ?string
    {
        $n = preg_replace('/^00/', '+', preg_replace('/[^\d+]/', '', $raw));

        return preg_match('/^\+(?!33)[1-9]\d{7,14}$/', $n) ? $n : null;
    }

    /** Numéro de marque comparable : français normalisé, sinon le numéro sans espaces s'il est au format international. */
    private static function brandE164(?string $phone): ?string
    {
        return BrandPhone::normalize($phone) ?? self::foreign((string) $phone);
    }

    /** Numéro complet : du parc, appelant (appels), liste noire, numéro de transfert d'une marque. */
    private function fullNumber(string $full): array
    {
        $out = ['number' => $full];
        $ours = DB::table('phonenumbers')->where('phonenumber', $full)->orderByRaw('deleted_at IS NOT NULL')->orderByDesc('id')->limit(self::MAX)->pluck('id');
        if ($ours->isNotEmpty()) {
            $out['numbers'] = ['items' => $this->parc($ours->all()), 'total' => $ours->count(), 'rank' => 0];
            // Appels vers ce numéro : lien seulement (calls.called n'a pas d'index : pas de compte à chaque frappe)
            $out['called'] = $full;
        }
        // Appels de cet appelant : index calls_caller_index (égalité seulement), comptés comme la page Appels (appels de test compris). Pas pour un de nos numéros : la page Appels
        // cherche alors le numéro appelé (lien « Appels vers »)
        // Numéro étranger : pas de ligne appelant, la page Appels ne sait pas le chercher (CallController::numberSearch)
        $c = $ours->isEmpty() && str_starts_with($full, '+33') ? DB::table('calls')->where('caller', $full)->selectRaw('COUNT(*) n, MAX(called_at) last_at')->first() : null;
        if ($c && $c->n) {
            $out['caller'] = ['number' => $full, 'calls' => (int) $c->n, 'last_at' => $c->last_at ? Carbon::parse($c->last_at)->toIso8601String() : null];
        }
        $bl = DB::table('blacklist')->where('phonenumber', $full)->orderBy('id')->first(['id', 'note', 'source', 'created_at']);
        if ($bl) {
            $out['blacklist'] = ['number' => $full, 'count' => DB::table('blacklist')->where('phonenumber', $full)->count(), 'note' => $bl->note, 'source' => $bl->source, 'created_at' => $bl->created_at ? Carbon::parse($bl->created_at)->toIso8601String() : null];
        }
        $brands = array_values(array_filter($this->brandList(), fn ($b) => $b['e164'] === $full));
        if ($brands) {
            $out['brands'] = $this->page(array_map(fn ($b) => $this->brandItem($b, null, 'phone'), $brands), 0);
        }

        return $out;
    }

    /**
     * Numéro partiel (4 chiffres au moins) : numéros du parc comme la recherche de la page Numéros (Phonenumber::searchFragment :
     * « 0893 » = commence par +33893 ; numéros actifs, comme la page), numéros de marques qui contiennent ces chiffres ; lien
     * vers les appels (règle de la page Appels : chiffres sans 0 ni +33, contenus dans l'appelant ou le numéro appelé).
     */
    private function partialNumber(string $raw): array
    {
        $out = [];
        $digits = preg_replace('/^(\+33|0033|0)/', '', preg_replace('/[^\d+]/', '', $raw));
        // Pas pour 1 à 8 chiffres sans 0 initial : la page Appels les lit comme un identifiant d'appel (CallController::idOf)
        if (strlen($digits) >= 3 && ctype_digit($digits) && !preg_match('/^[1-9]\d{0,7}$/', $raw)) {
            $out['partial'] = $digits;
        }
        $frag = ParcNumber::searchFragment($raw);
        if (strlen(preg_replace('/^\+33/', '', $frag)) < 3) {
            return $out;
        }
        $like = DB::table('phonenumbers')->whereNull('deleted_at')->where('phonenumber', 'like', '%'.addcslashes($frag, '%_\\').'%');
        $total = (clone $like)->count();
        if ($total) {
            $ids = $like->orderBy('phonenumber')->limit(self::MAX)->pluck('id')->all();
            $out['numbers'] = ['items' => $this->parc($ids), 'total' => $total, 'rank' => 2, 'q' => $raw];
        }
        // Numéros de marques : règle de la page Marques (BrandController::data), pour que « Voir les N marques » y montre N
        $bfrag = ltrim(preg_replace('/^(33|32|49)/', '', preg_replace('/\D/', '', $raw)), '0');
        // Préfixe pays seul (« 0033 », « +33 7 ») : trop peu de chiffres pour chercher
        $brands = strlen($bfrag) < 3 ? [] : array_values(array_filter($this->brandList(), fn ($b) => str_contains((string) $b['phone'], $bfrag)));
        if ($brands) {
            $out['brands'] = $this->page(array_map(fn ($b) => $this->brandItem($b, null, 'phone'), $brands), 2);
        }

        return $out;
    }

    /** Numéros du parc (ids) avec leur source, company et provider. */
    private function parc(array $ids): array
    {
        $rows = DB::table('phonenumbers as p')->whereIn('p.id', $ids)
            ->leftJoin('sources as s', 's.id', '=', 'p.source_id')
            ->leftJoin('companies as c', 'c.id', '=', 'p.company_id')
            ->leftJoin('providers as v', 'v.id', '=', 'p.provider_id')
            ->get(['p.id', 'p.phonenumber', 'p.deleted_at', 'p.assigned_at', 'p.real_expires_at', 's.name as source', 'c.name as company', 'v.name as provider'])
            ->keyBy('id');

        return array_values(array_filter(array_map(fn ($id) => ($r = $rows[$id] ?? null) ? [
            'id' => $r->id, 'number' => $r->phonenumber, 'deleted' => $r->deleted_at !== null,
            // Source affichée : règle de la page Numéros (PhonenumberController::row) : attribué, fin réelle à venir, non supprimé
            'source' => $r->assigned_at !== null && ($r->real_expires_at === null || Carbon::parse($r->real_expires_at)->isFuture()) && $r->deleted_at === null ? $r->source : null,
            'company' => $r->company, 'provider' => $r->provider,
        ] : null, $ids)));
    }

    /** Fiches de marques (toutes, désactivées et exclues des correspondances comprises), gardées tant que la table ne change pas. */
    private function brandList(): array
    {
        return Cache::remember('search:brands:3:' . BrandIndex::version(), 3600, function () {
            return DB::table('brands')->get(['id', 'name', 'aliases', 'enabled', 'phonenumber'])->map(function ($b) {
                $aliases = BrandName::aliases($b->aliases);

                return [
                    'id' => (int) $b->id, 'name' => (string) $b->name, 'enabled' => (bool) $b->enabled,
                    'phone' => $b->phonenumber, 'e164' => self::brandE164($b->phonenumber),
                    'aliases' => $aliases,
                ];
            })->all();
        });
    }

    /** Marques par nom ou autre nom : identique, commence pareil (ou un de ses mots), contient ; nom avant autre nom ; activées d'abord. */
    private function brands(string $key): array
    {
        $hits = [];
        foreach ($this->brandList() as $b) {
            $best = ($t = self::tier($key, $b['name'])) !== null ? [2 * $t, null] : null;
            foreach ($b['aliases'] as $a) {
                if (($t = self::tier($key, $a)) !== null && (!$best || 2 * $t + 1 < $best[0])) {
                    $best = [2 * $t + 1, $a];
                }
            }
            if ($best) {
                $hits[] = ['rank' => $best[0], 'b' => $b, 'via' => $best[1]];
            }
        }
        // À rang égal : activées, puis le plus de transferts sur 30 jours (BrandTransfers, cache 5 min : même ordre que la
        // palette des marques), puis le nom sans accents
        $t30 = $hits ? BrandTransfers::all() : [];
        $sort = fn ($h) => [$h['rank'], !$h['b']['enabled'], -($t30[$h['b']['id']]['n'] ?? 0), BrandName::key($h['b']['name'])];
        usort($hits, fn ($x, $y) => $sort($x) <=> $sort($y));

        return $this->page(array_map(fn ($h) => $this->brandItem($h['b'], $h['via'], 'name'), $hits), self::grp($hits ? intdiv($hits[0]['rank'], 2) : null));
    }

    /**
     * Rang d'un nom pour une clé cherchée : 0 identique, 1 le nom commence par la clé, 2 un autre de ses mots commence par
     * la clé (« poste » → « La Poste »), 3 le nom la contient ; null sinon. Rang du groupe : grp(). Mêmes règles de comparaison que les marques (BrandName::key).
     */
    public static function tier(string $key, ?string $name): ?int
    {
        $k = BrandName::key($name);
        if ($k === '' || !str_contains($k, $key)) {
            return null;
        }
        if ($k === $key) {
            return 0;
        }
        $at = 0;
        foreach (explode(' ', BrandName::normalize($name)) as $w) {
            if (str_starts_with(substr($k, $at), $key)) {
                return $at === 0 ? 1 : 2;
            }
            $at += strlen($w);
        }

        return 3;
    }

    /** Rang d'un groupe (ordre des groupes) d'après le rang de son meilleur nom : 0 identique, 1 commence, 2 contient. */
    private static function grp(?int $tier): int
    {
        return [0, 1, 1, 2][$tier ?? 3];
    }

    private function brandItem(array $b, ?string $via, string $by): array
    {
        return ['id' => $b['id'], 'name' => $b['name'], 'via' => $via, 'enabled' => $b['enabled'], 'phone' => $b['e164'] ?? $b['phone'], 'by' => $by];
    }

    /** Demandes de marque en attente, regroupées par nom (clé), comme la page Marques demandées. */
    private function requests(string $key): array
    {
        $rows = DB::table('brand_requests')->where('status', 'pending')->where('name_key', 'like', '%'.addcslashes($key, '%_\\').'%')
            ->get(['name', 'name_key', 'created_at']);
        $index = BrandIndex::load();
        $groups = [];
        foreach ($rows as $r) {
            $k = (string) $r->name_key;
            if ($k === '') {
                continue;
            }
            $g = $groups[$k] ??= ['key' => $k, 'names' => [], 'calls' => 0, 'first_at' => $r->created_at];
            $g['calls']++;
            $g['names'][$r->name] = ($g['names'][$r->name] ?? 0) + 1;
            $g['first_at'] = min($g['first_at'], $r->created_at);
            $groups[$k] = $g;
        }
        $items = array_map(function ($g) use ($key, $index) {
            arsort($g['names']);

            // exists : une fiche porte déjà ce nom (nom ou autre nom) : la demande se rattache plutôt qu'elle ne se crée
            return ['key' => $g['key'], 'name' => (string) array_key_first($g['names']), 'calls' => $g['calls'], 'exists' => $index->takenBy($g['key']) !== [],
                'first_at' => Carbon::parse($g['first_at'])->toIso8601String(), 'tier' => min(self::tier($key, (string) array_key_first($g['names'])) ?? 3, $g['key'] === $key ? 0 : 3)];
        }, array_values($groups));
        usort($items, fn ($a, $b) => [$a['tier'], -$a['calls']] <=> [$b['tier'], -$b['calls']]);

        return $this->page($items, self::grp($items[0]['tier'] ?? null));
    }

    /** Agents (table agents) : identifiant voxnode (dedi…, prepose…) ou prénom ; centre d'après l'identifiant. */
    private function agents(string $key): array
    {
        $items = [];
        foreach (DB::table('agents')->whereNotNull('voxnode_username')->where('voxnode_username', '!=', '')->get(['voxnode_username', 'name', 'enabled']) as $a) {
            $tiers = array_filter([self::tier($key, $a->voxnode_username), self::tier($key, $a->name)], fn ($t) => $t !== null);
            $tier = $tiers ? min($tiers) : null;
            if ($tier !== null) {
                $items[] = ['id' => $a->voxnode_username, 'name' => trim((string) $a->name), 'enabled' => (bool) $a->enabled, 'center' => $this->center($a->voxnode_username), 'tier' => $tier];
            }
        }
        // Comptes de test (test01, prénom « Test », règle d'AgentAlertController::centerOf) en dernier
        $test = fn ($a) => preg_match('/^test\d+$/', $a['id']) || strtolower($a['name']) === 'test';
        usort($items, fn ($a, $b) => [$test($a), $a['tier'], !$a['enabled'], $a['id']] <=> [$test($b), $b['tier'], !$b['enabled'], $b['id']]);

        // ids : les agents trouvés, activés et hors test, pour « Appels du jour de ces N agents » (filtre Agent de la page Appels)
        return $this->page($items, self::grp($items[0]['tier'] ?? null)) + ['ids' => array_column(array_filter($items, fn ($a) => $a['enabled'] && !$test($a)), 'id')];
    }

    /** Companies et providers (page Fournisseurs). */
    private function suppliers(string $key): array
    {
        $c = DB::table('companies')->get(['id', 'name', 'enabled'])->map(fn ($r) => (array) $r + ['kind' => 'company']);
        $p = DB::table('providers')->get(['id', 'name', 'enabled'])->map(fn ($r) => (array) $r + ['kind' => 'provider']);

        return $this->named($c->concat($p)->map(fn ($r) => (object) $r), $key);
    }

    /** Lignes (id, name…) dont le nom contient la clé, triées identique / commence / contient. */
    private function named($rows, string $key): array
    {
        $items = [];
        foreach ($rows as $r) {
            $tier = self::tier($key, $r->name);
            if ($tier !== null) {
                $items[] = array_filter(['id' => $r->id, 'name' => $r->name, 'kind' => $r->kind ?? null, 'enabled' => isset($r->enabled) ? (bool) $r->enabled : null, 'tier' => $tier], fn ($v) => $v !== null);
            }
        }
        usort($items, fn ($a, $b) => [$a['tier'], !($a['enabled'] ?? true), mb_strtolower($a['name'])] <=> [$b['tier'], !($b['enabled'] ?? true), mb_strtolower($b['name'])]);

        return $this->page($items, self::grp($items[0]['tier'] ?? null));
    }

    private function page(array $items, int $rank): array
    {
        // all : liste entière, pour réunir deux recherches (retirée de la réponse)
        return ['items' => array_slice($items, 0, self::MAX), 'total' => count($items), 'rank' => min($rank, 2), 'all' => $items];
    }

    /** Centre d'un agent d'après son identifiant (config/callcenters.php : noms exacts, puis préfixe le plus long). */
    private function center(string $name): ?string
    {
        $centers = collect(config('callcenters'))->reject(fn ($c) => $c['optional'] ?? false);
        foreach ($centers as $c) {
            if (in_array($name, $c['agents'] ?? [], true)) {
                return $c['label'];
            }
        }
        [$best, $len] = [null, 0];
        foreach ($centers as $c) {
            foreach ($c['prefixes'] ?? [] as $p) {
                if (str_starts_with($name, $p) && strlen($p) > $len) {
                    [$best, $len] = [$c['label'], strlen($p)];
                }
            }
        }

        return $best;
    }
}
