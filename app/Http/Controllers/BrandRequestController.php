<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Call;
use App\Support\ActionConflict;
use App\Support\ActionRefused;
use App\Support\BrandIndex;
use App\Support\BrandName;
use App\Support\BrandPhone;
use App\Support\BrandRequestTriage;
use App\Support\BrandTransfers;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Marques demandées : les marques que les agents n'ont pas trouvées dans le softphone (table brand_requests de voxnode118,
 * une ligne par appel). Une demande = les appels en attente d'un même name_key (BrandName::key du nom tapé).
 * Plan et décisions : docs/refonte/marques/plan.md (§ 8) et revues.md. Calculs : App\Support\BrandRequestTriage.
 *
 * Intégrité (plan § 8.6) : chaque action est une transaction qui verrouille d'abord les demandes et vérifie leur état
 * (sinon 409 avec l'état actuel), puis la marque (lockForUpdate). Les créations sont sérialisées (GET_LOCK) et la garde de
 * clé relit la base, jamais un cache. Le numéro de l'appelant n'est jamais renvoyé au navigateur.
 */
class BrandRequestController extends Controller
{
    private const HOLD_SECONDS = 90;

    public function index(Request $request): Response
    {
        return Inertia::render('BrandRequests', [
            'types' => Brand::query()->whereNotNull('type')->where('type', '!=', '')->distinct()->orderBy('type')->pluck('type'),
            'openKey' => $request->filled('key') ? BrandName::key($request->input('key')) : null,
        ]);
    }

    /** Anciennes adresses : la liste de tri et la page d'une demande mènent à la page unique. */
    public function triagePage(): RedirectResponse
    {
        return redirect('/brands/requests');
    }

    public function show(string $key): RedirectResponse
    {
        return redirect('/brands/requests?key=' . rawurlencode($key));
    }

    /** Demandes à traiter (nombre de noms et d'appels) : pastille du menu Marques. Inchangé. */
    public function count(): JsonResponse
    {
        $row = DB::table('brand_requests')->where('status', 'pending')
            ->selectRaw('COUNT(DISTINCT name_key) AS brands, COUNT(*) AS calls')->first();

        return response()->json(['brands' => (int) ($row->brands ?? 0), 'calls' => (int) ($row->calls ?? 0)]);
    }

    // ─── Liste « À traiter » ──────────────────────────────────────────────────

    /**
     * Toutes les demandes en attente, avec leur pile, leur proposition, leur admissibilité au lot et leurs semblables.
     * Calcul gardé en cache tant que rien ne change (demandes, recherches de numéro, fiches) ; la réservation (« ouverte sur
     * un autre poste ») est lue à chaque appel.
     */
    public function list(Request $request): JsonResponse
    {
        $token = (string) $request->input('token', '');
        $index = BrandIndex::load();
        $req = DB::table('brand_requests')->selectRaw('MAX(updated_at) AS u, COUNT(*) AS c, MAX(id) AS i, SUM(status = "pending") AS p')->first();
        $srch = $this->hasSearches() ? DB::table('brand_number_searches')->selectRaw('MAX(updated_at) AS u, COUNT(*) AS c')->first() : null;
        $version = md5(json_encode([$index->version, $req, $srch, now()->format('Y-m-d H'), 'motif-4']));

        $data = Cache::remember("brand-requests:list:{$version}", 600, fn () => $this->computeList($index));

        $held = $this->held(array_column($data['items'], 'key'), $token);
        foreach ($data['items'] as &$it) {
            $it['held'] = isset($held[$it['key']]);
        }
        unset($it);

        return response()->json($data + ['version' => $version]);
    }

    private function computeList(BrandIndex $index): array
    {
        $rows = DB::table('brand_requests')->where('status', 'pending')
            ->get(['id', 'name', 'name_key', 'called', 'created_at', 'heard_names', 'audio_at', DB::raw('CASE WHEN transcript IS NULL THEN NULL ELSE 1 END AS transcript')]);
        $groups = $rows->groupBy(fn ($r) => (string) $r->name_key);
        $searches = $this->searches($groups->keys()->all());
        $triage = new BrandRequestTriage($index, $this->typedCounts());

        $items = [];
        $analysed = [];
        foreach ($groups as $key => $group) {
            $g = $triage->group((string) $key, $group, $searches[$key] ?? null);
            $analysed[$key] = $g;
            $items[$key] = [
                'key' => (string) $key,
                'ids' => $group->pluck('id')->map(fn ($v) => (int) $v)->values()->all(),
                'name' => $g['name'],
                'heard' => $g['heard']['main'],
                // Recherche dans la liste : clés du nom tapé, de ses variantes et des noms entendus
                'find' => implode(' ', array_unique(array_filter([$key, ...array_map([BrandName::class, 'key'], array_keys($g['names'])), ...array_map([BrandName::class, 'key'], array_filter([$g['heard']['main'], ...$g['heard']['others']]))]))),
                'calls' => $g['calls'],
                'first_at' => $this->iso($g['first_at']),
                'last_at' => $this->iso($g['last_at']),
                'pile' => $g['pile'],
                'sub' => $g['sub'],
                'sure' => $g['sure'],
                'reason' => $g['reason'],
                'designated' => $g['designated'] ? ['id' => $g['designated'], 'name' => $index->brands[$g['designated']]['name']] : null,
                'lot' => $g['lot'],
                'similar' => [],
            ];
        }

        // Réplique et enregistrement pour les lignes de lot trouvées par le nom entendu (▶ dans le récapitulatif)
        $heardLot = array_keys(array_filter($items, fn ($i) => $i['lot']['heard'] ?? false));
        if ($heardLot) {
            $listen = DB::table('brand_requests')->where('status', 'pending')->whereIn('name_key', $heardLot)->whereNotNull('audio_at')
                ->leftJoin('calls', 'calls.id', '=', 'brand_requests.call_id')
                ->get(['brand_requests.name_key', 'brand_requests.transcript', 'brand_requests.audio_at', 'calls.record_agent'])->groupBy('name_key');
            foreach ($listen as $key => $ls) {
                $l = $ls->first();
                $items[$key]['lot']['listen'] = ['record' => $l->record_agent, 'audio_at' => (float) $l->audio_at, 'quote' => $this->quote($l->transcript, (float) $l->audio_at)];
            }
        }

        $this->similar($items, $analysed);

        // Ordre dans chaque pile : le plus d'appels, puis la plus ancienne ; en « Numéro trouvé », les numéros sûrs d'abord (O3)
        $items = array_values($items);
        $first = fn ($i) => $i['pile'] === 5 && !$i['sure'] ? 1 : 0;
        usort($items, fn ($a, $b) => [$a['pile'], $first($a), -$a['calls'], $a['first_at'], $a['key']] <=> [$b['pile'], $first($b), -$b['calls'], $b['first_at'], $b['key']]);

        $piles = [];
        foreach (BrandRequestTriage::PILES as $n => $label) {
            $piles[] = ['n' => $n, 'label' => $label, 'count' => count(array_filter($items, fn ($i) => $i['pile'] === $n))];
        }
        // Stock par ancienneté de la demande (son premier appel)
        $stock = ['lt1' => 0, 'd1_7' => 0, 'd7_14' => 0, 'gt14' => 0];
        $now = now();
        foreach ($items as $i) {
            $days = Carbon::parse($i['first_at'])->diffInHours($now) / 24;
            $stock[$days < 1 ? 'lt1' : ($days < 7 ? 'd1_7' : ($days < 14 ? 'd7_14' : 'gt14'))]++;
        }

        return [
            'items' => $items,
            'piles' => $piles,
            'stock' => $stock,
            'oldest' => $items ? min(array_column($items, 'first_at')) : null,
            'calls' => array_sum(array_column($items, 'calls')),
            'searchesAvailable' => $this->hasSearches(),
        ];
    }

    /**
     * Semblables (plan § 8.1, A5 ; A2 et O8 du tour 2), jamais fusionnés : même clé du nom entendu principal, même premier
     * numéro trouvé, noms tapés liés par « commence pareil » (sur une fin de mot) ou « mêmes mots » (deux mots, ou un mot de
     * marque), ou qui se ressemblent à 70 % ou plus sur ce qui les distingue (mots communs retirés).
     */
    private function similar(array &$items, array $analysed): void
    {
        $keys = array_keys($items);
        $add = function ($a, $b, string $why) use (&$items) {
            foreach ([[$a, $b], [$b, $a]] as [$x, $y]) {
                if (!isset($items[$x]['similar'][$y])) {
                    $items[$x]['similar'][$y] = ['key' => (string) $y, 'name' => $items[$y]['name'], 'calls' => $items[$y]['calls'], 'ids' => $items[$y]['ids'], 'why' => $why];
                }
            }
        };
        $byHeard = [];
        $byNumber = [];
        foreach ($analysed as $key => $g) {
            if ($g['heard']['main'] !== null && ($hk = BrandName::key($g['heard']['main'])) !== '') {
                $byHeard[$hk][] = $key;
            }
            if ($n = $g['search']['suggestions'][0]['norm'] ?? null) {
                $byNumber[$n][] = $key;
            }
        }
        foreach ([[$byHeard, 'même nom entendu'], [$byNumber, 'même numéro trouvé']] as [$map, $why]) {
            foreach ($map as $list) {
                for ($i = 0; $i < count($list); $i++) {
                    for ($j = $i + 1; $j < count($list); $j++) {
                        $add($list[$i], $list[$j], $why);
                    }
                }
            }
        }
        $info = [];
        $freq = [];
        foreach ($keys as $k) {
            $words = BrandName::words($items[$k]['name']);
            $info[$k] = ['key' => (string) $k, 'words' => $words, 'norm' => BrandName::normalize($items[$k]['name']), 'sig' => implode('', $words) ?: (string) $k];
            foreach (array_unique($words) as $w) {
                $freq[$w] = ($freq[$w] ?? 0) + 1;
            }
        }
        // « Mêmes mots » avec un seul mot (A2, O8) : seulement un mot de marque, que porte une seule fiche, ou que ne portent
        // que ces deux demandes et aucune fiche. « mutuelle », « assistance », « boulangerie » ne rapprochent pas à eux seuls
        $index = BrandIndex::load();
        $strongWords = fn (array $few) => count($few) >= 2 || (count($few) === 1 && ($index->wordCount($few[0]) === 1 || ($index->wordCount($few[0]) === 0 && ($freq[$few[0]] ?? 0) <= 2)));
        // Ressemblance de 70 % sur ce qui distingue les deux noms : leurs mots communs retirés des deux côtés
        // (« Électricité Martin et Fils » ~ « Électricité Garnier et Fils » compare « martin » et « garnier »)
        $close = function (array $a, array $b) {
            if ($a['sig'] === $b['sig']) {
                return true;
            }
            $common = array_intersect($a['words'], $b['words']);
            $ra = implode('', array_diff($a['words'], $common)) ?: ($common ? '' : $a['sig']);
            $rb = implode('', array_diff($b['words'], $common)) ?: ($common ? '' : $b['sig']);
            // Nom tapé d'un seul mot collé (« assurancesguérin ») contre un nom de plusieurs mots (« Assurances Laurent ») : le
            // mot commun collé en tête est retiré aussi, on compare « guerin » et « laurent » (O11)
            if ((count($a['words']) === 1) !== (count($b['words']) === 1)) {
                [$one, $multi] = count($a['words']) === 1 ? [$a, $b] : [$b, $a];
                foreach ($multi['words'] as $w) {
                    if (strlen($w) >= 4 && strlen($one['sig']) > strlen($w) && str_starts_with($one['sig'], $w)) {
                        $ra = substr($one['sig'], strlen($w));
                        $rb = implode('', array_diff($multi['words'], [$w]));
                        break;
                    }
                }
            }
            $max = max(strlen($ra), strlen($rb));
            if ($ra === '' || $rb === '' || $max < 4 || abs(strlen($ra) - strlen($rb)) > 0.3 * $max) {
                return false;
            }

            return 1 - levenshtein(substr($ra, 0, 255), substr($rb, 0, 255)) / $max >= 0.7;
        };
        $n = count($keys);
        for ($i = 0; $i < $n; $i++) {
            $a = $info[$keys[$i]];
            for ($j = $i + 1; $j < $n; $j++) {
                $b = $info[$keys[$j]];
                if ($close($a, $b)) {
                    $add($keys[$i], $keys[$j], 'nom ressemblant');
                    continue;
                }
                $hit = BrandIndex::match($a['key'], $a['words'], $b, $a['norm']);
                if ($hit && ($hit['rank'] === 3 || ($hit['rank'] === 2 && $strongWords($hit['few'] ?? [])))) {
                    $add($keys[$i], $keys[$j], $hit['reason']);
                }
            }
        }
        foreach ($items as &$it) {
            $it['similar'] = array_values($it['similar']);
        }
    }

    /** Fiches de marques pour la palette de recherche : noms, autres noms, numéro, transferts sur 30 jours (BrandTransfers, cache 5 min). */
    public function brands(): JsonResponse
    {
        $transfers = BrandTransfers::all();
        $items = DB::table('brands')->orderBy('name')->get(['id', 'name', 'aliases', 'enabled', 'phonenumber', 'type', 'country'])
            ->map(function ($b) use ($transfers) {
                $aliases = BrandName::aliases($b->aliases);

                return [
                    'id' => $b->id,
                    'name' => (string) $b->name,
                    'aliases' => $aliases,
                    // Clés du nom et des autres noms, pour chercher comme le softphone (accents, casse, espaces ignorés)
                    'keys' => array_values(array_unique(array_filter(array_map([BrandName::class, 'key'], [(string) $b->name, ...$aliases])))),
                    'enabled' => (bool) $b->enabled,
                    'phone' => $b->phonenumber,
                    'norm' => BrandPhone::normalize($b->phonenumber),
                    'type' => $b->type,
                    // Pays : distingue des fiches au même nom dans la palette (« FR · Service · n° 37 »)
                    'country' => $b->country,
                    't30' => $transfers[$b->id]['n'] ?? 0,
                    't30_shared' => $transfers[$b->id]['shared'] ?? 1,
                ];
            });

        return response()->json(['items' => $items]);
    }

    // ─── Dossier d'une demande ────────────────────────────────────────────────

    /**
     * Le dossier d'une demande : ?key= (les appels en attente de ce nom) ou ?ids= (un groupe traité, en lecture seule).
     * ?brand= : une fiche choisie dans la palette, ajoutée en tête des candidates avec ses autres noms proposés.
     */
    public function dossier(Request $request): JsonResponse
    {
        $data = $request->validate([
            'key' => 'nullable|string|max:120',
            'ids' => 'nullable|string|max:2000',
            'brand' => 'nullable|integer',
        ]);
        $ids = isset($data['ids']) ? array_values(array_filter(array_map('intval', explode(',', $data['ids'])))) : [];
        $key = isset($data['key']) ? (string) $data['key'] : null;
        if (!$ids && $key === null) {
            return response()->json(['message' => 'Demande inconnue.'], 404);
        }

        $q = DB::table('brand_requests')
            ->leftJoin('calls', 'calls.id', '=', 'brand_requests.call_id')
            ->leftJoin('agents', 'agents.id', '=', 'brand_requests.agent_id')
            ->orderByDesc('brand_requests.created_at');
        $ids ? $q->whereIn('brand_requests.id', $ids) : $q->where('brand_requests.name_key', $key)->where('brand_requests.status', 'pending');
        $rows = $q->get([
            'brand_requests.id', 'brand_requests.call_id', 'brand_requests.name', 'brand_requests.name_key', 'brand_requests.called', 'brand_requests.created_at',
            'brand_requests.transcript', 'brand_requests.audio_at', 'brand_requests.heard_names', 'brand_requests.status', 'brand_requests.brand_id',
            'brand_requests.added_aliases', 'brand_requests.handled_at', 'brand_requests.handled_by',
            'calls.record_agent', 'calls.duration_agent', 'calls.agent_name', 'calls.brand_name AS call_brand', 'calls.brand_phonenumber AS call_phone',
            'calls.duration_transfer', 'calls.called_at', 'calls.caller AS call_caller', 'agents.voxnode_username',
        ]);
        if ($rows->isEmpty()) {
            // Plus rien en attente sous ce nom : traitée ailleurs (ou rouverte puis retraitée)
            return response()->json(['gone' => $key !== null ? $this->state($key) : null]);
        }
        $key = (string) $rows->first()->name_key;

        $index = BrandIndex::load();
        $typedCounts = $this->typedCounts();
        $triage = new BrandRequestTriage($index, $typedCounts);
        $search = $this->searches([$key])[$key] ?? null;
        $g = $triage->group($key, $rows, $search);

        $forced = isset($data['brand']) ? (int) $data['brand'] : null;
        $candidates = $this->candidates($g, $index, $triage, $forced);

        $handled = null;
        if ($ids) {
            $first = $rows->first();
            $handled = [
                'status' => $first->status,
                'brand' => $first->brand_id ? DB::table('brands')->where('id', $first->brand_id)->first(['id', 'name', 'enabled']) : null,
                'at' => $this->iso($first->handled_at),
                'by' => $first->handled_by,
                // Associée par le softphone : le nom de la fiche qui a la clé du nom tapé (O5 de la finition 3)
                'via' => $first->status === 'linked' && $first->handled_by === 'softphone' && $first->brand_id
                    ? (string) self::matchedName(DB::table('brands')->where('id', $first->brand_id)->first(['name', 'aliases']), $key) : null,
                'added' => BrandName::aliases($first->added_aliases),
                // Autres noms ajoutés qui ont servi depuis : demandes associées par le softphone sur ces noms
                'used_since' => $first->brand_id && $first->added_aliases ? DB::table('brand_requests')->where('brand_id', $first->brand_id)
                    ->where('handled_by', 'softphone')->where('created_at', '>', $first->handled_at)
                    ->whereIn('name_key', array_map([BrandName::class, 'key'], BrandName::aliases($first->added_aliases)))->count() : 0,
                // Marque créée par ce groupe : ce que Rouvrir en fera (supprimée si elle n'a pas servi, O5)
                'created' => $first->status === 'created' && $first->brand_id ? $this->createdUse((int) $first->brand_id, $rows->pluck('id')->all(), $first->handled_at) : null,
            ];
        }

        return response()->json([
            'key' => $key,
            'ids' => $rows->pluck('id')->map(fn ($v) => (int) $v)->values(),
            'name' => $g['name'],
            'names' => collect($g['names'])->map(fn ($n, $name) => ['name' => (string) $name, 'calls' => $n])->values(),
            'heard' => $g['heard'],
            'pile' => $g['pile'],
            'pile_label' => BrandRequestTriage::PILES[$g['pile']] ?? null,
            'sub' => $g['sub'],
            'reason' => $g['reason'],
            'disagree' => $g['disagree'],
            'designated' => $g['designated'],
            'support' => $g['support'],
            'first_at' => $this->iso($g['first_at']),
            'last_at' => $this->iso($g['last_at']),
            'calls' => $this->callsOf($rows),
            'candidates' => $candidates,
            'search' => $search ? $this->searchView($search, $index) : null,
            'searchesAvailable' => $this->hasSearches(),
            'history' => $this->history($key, $rows->pluck('id')->all()),
            'create' => $this->createDefaults($g, $index, $typedCounts),
            'handled' => $handled,
        ]);
    }

    /** Candidates (≤ 5, plus la fiche choisie) : fiches visées, puis noms proches ; avec réglages, transferts et autres noms proposés. */
    private function candidates(array $g, BrandIndex $index, BrandRequestTriage $triage, ?int $forced): array
    {
        $list = [];
        foreach ($g['all'] as $id) {
            $num = array_key_exists($id, $g['by_num']);
            $name = in_array($id, $g['by_typed'], true) || in_array($id, $g['by_heard'], true);
            // Ce qui retient le numéro (confiance, autre source, surtaxé) écrit sous la candidate, comme dans la liste (N7)
            $doubt = $num ? BrandRequestTriage::numberDoubt($g['search']['suggestions'][$g['by_num'][$id]]) : null;
            $list[$id] = [
                'motif' => ($num && $name ? BrandRequestTriage::numberAndName(in_array($id, $g['by_typed'], true), in_array($id, $g['by_heard'], true)) : ($num ? 'même numéro' : (in_array($id, $g['by_typed'], true) ? 'nom tapé identique' : 'nom entendu identique'))) . ($doubt ? " · {$doubt}" : ''),
                'rank' => 0,
                'via' => null,
            ];
            if (!$num) {
                $k = in_array($id, $g['by_typed'], true) ? $g['key'] : BrandName::key($g['heard']['main']);
                foreach ($index->brands[$id]['names'] as $bn) {
                    if ($bn['key'] === $k && $bn['name'] !== $index->brands[$id]['name']) {
                        $list[$id]['via'] = $bn['name'];
                    }
                }
            }
        }
        $near = [];
        foreach ([...array_map(fn ($n) => [(string) $n, 'tapé'], array_keys($g['names'])), ...array_map(fn ($n) => [(string) $n, 'entendu'], array_filter([$g['heard']['main'], ...$g['heard']['others']]))] as [$n, $src]) {
            foreach ($index->near($n) as $id => $hit) {
                if (!isset($near[$id]) || $hit['rank'] < $near[$id]['rank']) {
                    $near[$id] = ['motif' => $hit['reason'] . ($src === 'entendu' ? ' (nom entendu)' : ''), 'rank' => $hit['rank'], 'via' => $hit['via']];
                }
            }
        }
        uasort($near, fn ($a, $b) => $a['rank'] <=> $b['rank']);
        foreach ($near as $id => $c) {
            $list[$id] ??= $c;
        }
        $list = array_slice($list, 0, 5, true);
        if ($forced && !isset($list[$forced])) {
            if (!isset($index->brands[$forced])) {
                $b = DB::table('brands')->where('id', $forced)->first();
                if (!$b) {
                    $forced = null;
                }
            }
            if ($forced) {
                $list = [$forced => ['motif' => 'choisie', 'rank' => 0, 'via' => null]] + $list;
            }
        }

        $brands = [];
        foreach (array_keys($list) as $id) {
            $brands[$id] = $index->brands[$id] ?? $this->brandRow($id);
        }
        $transfers = BrandTransfers::forBrands(array_map(fn ($b) => (object) ['id' => $b['id'], 'name' => $b['name'], 'phonenumber' => $b['phone']], array_values($brands)));
        // Pays : ce qui distingue le plus souvent des fiches au même nom (FR, BE, DE), écrit avec « 3 fiches » (A5)
        $countries = DB::table('brands')->whereIn('id', array_keys($brands))->pluck('country', 'id');

        $out = [];
        foreach ($list as $id => $c) {
            $b = $brands[$id];
            // « Remplacer le numéro » (A1) : seulement si aucun numéro trouvé n'est déjà celui de la fiche, et jamais par un
            // numéro surtaxé ; le premier numéro trouvé qui reste
            $replace = null;
            $found = $g['search']['suggestions'] ?? [];
            if (!in_array($b['norm'], array_column($found, 'norm'), true) || $b['norm'] === null) {
                foreach ($found as $s) {
                    if ($s['norm'] && $s['norm'] !== $b['norm'] && !$s['premium']) {
                        $replace = ['from' => $b['phone'], 'to' => $s['norm']];
                        break;
                    }
                }
            }
            $out[] = [
                'id' => $id,
                'name' => $b['name'],
                'enabled' => $b['enabled'],
                'fiches' => max(1, count($index->forKey($b['key']))),
                'country' => $countries[$id] ?? null,
                'phone' => $b['phone'],
                'norm' => $b['norm'],
                'can_transfer' => $b['can_transfer'],
                // Transfert peut passer à oui (BrandPhone::transferable, même règle que le serveur, A3)
                'transferable' => BrandPhone::transferable($b['phone']),
                'announce' => $b['announce'],
                'type' => $b['type'],
                'aliases' => $b['aliases'],
                'updated_at' => $b['updated_at'],
                'motif' => $c['motif'],
                'via' => $c['via'],
                'transfers' => $transfers[$id] ?? ['n' => 0, 'last' => null, 'shared' => 1],
                // Nom tapé coché d'office seulement pour une fiche désignée par le numéro ou un nom identique (O2)
                'aliasOptions' => $triage->aliasOptions($g['names'], $g['heard'], $b, in_array($id, $g['all'], true)),
                // Un numéro trouvé différent du sien : « Remplacer le numéro de la marque »
                'replace' => $replace,
            ];
        }

        return $out;
    }

    /** Fiche hors index (exclue des correspondances), au même format. */
    private function brandRow(int $id): array
    {
        $b = DB::table('brands')->where('id', $id)->first();
        $names = array_map(fn ($n) => ['name' => $n, 'key' => BrandName::key($n), 'words' => BrandName::words($n), 'norm' => BrandName::normalize($n)], [(string) $b->name, ...BrandName::aliases($b->aliases)]);

        return [
            'id' => (int) $b->id, 'name' => (string) $b->name, 'key' => BrandName::key($b->name), 'aliases' => BrandName::aliases($b->aliases),
            'enabled' => (bool) $b->enabled, 'phone' => $b->phonenumber, 'norm' => BrandPhone::normalize($b->phonenumber),
            'can_transfer' => (bool) $b->can_transfer, 'announce' => (bool) $b->transfer_announcement, 'type' => $b->type,
            'updated_at' => $b->updated_at, 'names' => array_values(array_filter($names, fn ($n) => $n['key'] !== '')),
        ];
    }

    /** Appels de la demande : ce que le client a dit, l'agent, la ligne, la durée, ce qu'est devenu l'appel, l'appelant (sans son numéro). */
    private function callsOf(Collection $rows): array
    {
        return $rows->map(function ($r) {
            $outcome = match (true) {
                (int) $r->duration_transfer > 0 && BrandPhone::isBackup($r->call_phone) => ['kind' => 'backup'],
                (int) $r->duration_transfer > 0 => ['kind' => 'transfer', 'brand' => $r->call_brand, 'duration' => (int) $r->duration_transfer],
                $r->call_id === null => null,
                default => ['kind' => 'none', 'brand' => $r->call_brand ?: null],
            };

            return [
                'id' => (int) $r->id,
                'name' => $r->name,
                'called' => $r->called,
                'agent' => $r->voxnode_username ?? $r->agent_name,
                'at' => $this->iso($r->created_at),
                'record' => $r->record_agent,
                'duration' => $r->duration_agent ? (int) $r->duration_agent : null,
                // Transcription (voxnode118) : [{s, who: agent|client, t}] ; null = pas encore faite, [] = pas d'enregistrement exploitable
                'transcript' => $r->transcript === null ? null : (json_decode($r->transcript, true) ?: []),
                'audio_at' => $r->audio_at !== null ? (float) $r->audio_at : null,
                'heard' => $r->heard_names === null ? null : (json_decode($r->heard_names, true) ?: []),
                'outcome' => $outcome,
                'caller' => $this->callerHistory($r),
            ];
        })->values()->all();
    }

    /**
     * Autres appels du même appelant (format ^\+\d{8,}$, jamais anonymous) dans les 7 jours avant ou après l'appel ; le
     * numéro n'est pas renvoyé. Référence : la date affichée pour l'appel (brand_requests.created_at), la même partout (N6).
     */
    private function callerHistory(object $r): ?array
    {
        if (!$r->call_caller || !preg_match('/^\+\d{8,}$/', $r->call_caller) || !$r->created_at) {
            return null;
        }
        $at = Carbon::parse($r->created_at, 'UTC');
        $q = Call::excludeTests(DB::table('calls'))->where('caller', $r->call_caller)->where('id', '!=', $r->call_id)
            ->whereBetween('called_at', [$at->copy()->subDays(7), $at->copy()->addDays(7)]);
        $n = (clone $q)->count();
        $list = $n ? $q->orderBy('called_at')->limit(5)->get(['id', 'called_at', 'brand_name', 'duration_transfer'])->map(fn ($c) => [
            'id' => $c->id, 'at' => $this->iso($c->called_at), 'brand' => $c->brand_name ?: null, 'transferred' => (int) $c->duration_transfer > 0,
        ])->all() : [];

        return ['n' => $n, 'list' => $list];
    }

    /** Numéros trouvés : fiches qui ont déjà ce numéro (au plus 5 numéros). Transferts vers ces numéros : numberTransfers. */
    private function searchView(array $search, BrandIndex $index): array
    {
        $search['suggestions'] = array_map(function ($s) use ($index) {
            $owners = array_map(fn ($id) => ['id' => $id, 'name' => $index->brands[$id]['name'], 'enabled' => $index->brands[$id]['enabled']], $index->forPhone($s['norm']));

            return $s + [
                'doubt' => self::numberDoubt($s),
                'display' => BrandPhone::display($s['number']),
                'domain' => $s['source_url'] ? preg_replace('/^www\./', '', (string) parse_url($s['source_url'], PHP_URL_HOST)) : null,
                'owners' => $owners,
            ];
        }, array_slice($search['suggestions'], 0, 5));

        return $search;
    }

    /**
     * Transferts des 30 derniers jours vers des numéros (au plus 5, ceux d'un dossier), tous noms de marque confondus, tests
     * exclus : [numéro normalisé => {n, name : le nom de marque le plus fréquent}]. Même fenêtre que les transferts des
     * candidates et du tableau des Marques (N5 : une seule fenêtre dans la page). calls.brand_phonenumber n'a pas d'index :
     * un seul passage pour tous les numéros, gardé 10 min, demandé à part pour ne pas retarder le dossier.
     */
    public function numberTransfers(Request $request): JsonResponse
    {
        $d = $request->validate(['numbers' => 'required|array|max:5', 'numbers.*' => 'string|max:32']);
        $map = Cache::remember('brand-requests:t30', 600, function () {
            $out = [];
            $rows = Call::excludeTests(DB::table('calls'))->where('called_at', '>=', now()->subDays(BrandTransfers::DAYS))->where('duration_transfer', '>', 0)
                ->whereNotNull('brand_phonenumber')->groupBy('brand_phonenumber', 'brand_name')->selectRaw('brand_phonenumber, brand_name, COUNT(*) AS n')->get();
            foreach ($rows as $r) {
                if ($n = BrandPhone::normalize($r->brand_phonenumber)) {
                    $out[$n]['n'] = ($out[$n]['n'] ?? 0) + (int) $r->n;
                    $out[$n]['names'][(string) $r->brand_name] = ($out[$n]['names'][(string) $r->brand_name] ?? 0) + (int) $r->n;
                }
            }
            foreach ($out as &$o) {
                arsort($o['names']);
                $o = ['n' => $o['n'], 'name' => array_key_first($o['names'])];
            }

            return $out;
        });
        $res = [];
        foreach ($d['numbers'] as $n) {
            $norm = BrandPhone::normalize($n);
            $res[$n] = $norm ? ($map[$norm] ?? ['n' => 0, 'name' => null]) : null;
        }

        return response()->json(['items' => $res]);
    }

    /** Déjà traitée pour ce nom (autres appels du même name_key) : associée, créée, sans marque, par le softphone. */
    private function history(string $key, array $exclude): array
    {
        return DB::table('brand_requests')->where('name_key', $key)->where('status', '!=', 'pending')->whereNotIn('brand_requests.id', $exclude)
            ->leftJoin('brands', 'brands.id', '=', 'brand_requests.brand_id')
            ->groupBy('brand_requests.status', 'brands.name', DB::raw("brand_requests.handled_by = 'softphone'"))
            ->selectRaw("brand_requests.status, brands.name AS brand, brand_requests.handled_by = 'softphone' AS softphone, COUNT(*) AS n, MAX(brand_requests.handled_at) AS at")
            ->get()->map(fn ($r) => ['status' => $r->status, 'brand' => $r->brand, 'softphone' => (bool) $r->softphone, 'n' => (int) $r->n, 'at' => $this->iso($r->at)])->all();
    }

    /**
     * Formulaire de création prérempli : le nom entendu s'il ressemble au nom tapé (70 %, mêmes mots ou commence pareil),
     * sinon le nom tapé le mieux écrit ; l'autre en pastille. Numéro : le premier trouvé. Type : service (le plus fréquent).
     * Transfert à oui d'office seulement si ce numéro remplit la règle du lot (site officiel, confiance haute, non surtaxé) ;
     * sinon à non, avec la raison dans les mots de la liste (O3).
     */
    private function createDefaults(array $g, BrandIndex $index, array $typedCounts = []): array
    {
        $typed = $g['name'];
        $heard = $g['heard']['main'];
        $useHeard = $heard !== null && BrandIndex::related($typed, $heard, [2, 3]);
        $name = $useHeard ? $heard : $typed;
        $alt = $useHeard ? ($typed !== $heard ? $typed : null) : $heard;
        $first = $g['search']['suggestions'][0] ?? null;
        $number = $first['number'] ?? null;
        $why = $first ? self::numberDoubt($first) : null;
        $aliases = [];
        $seen = [BrandName::key($name) => true];
        foreach ([[$typed, 'tapé'], ...array_map(fn ($h) => [(string) $h, 'entendu'], array_filter([$heard, ...$g['heard']['others']]))] as [$n, $src]) {
            $k = BrandName::key($n);
            if ($k === '' || isset($seen[$k]) || $index->takenBy($k)) {
                continue;
            }
            $seen[$k] = true;
            // Même règle que le dossier et le lot (O6) : une forme entendue n'est cochée que si elle ressemble à 70 % et qu'un
            // agent l'a déjà tapée (A1, O2 du tour 3 : « Centre errin » n'est plus cochée pour Centre Perrin)
            $aliases[] = ['name' => $n, 'source' => $src, 'checked' => $src === 'tapé' ? BrandIndex::related($n, $name, [2, 3]) : ($typedCounts[$k] ?? 0) > 0 && BrandIndex::similarity($n, $name) >= 0.7];
        }

        return [
            'name' => $name,
            'alt' => $alt,
            'phonenumber' => $number,
            'transfer' => $number !== null && $why === null,
            'transfer_why' => $why,
            'type' => 'service',
            'country' => $number && str_starts_with($number, '+32') ? 'BE' : ($number && str_starts_with($number, '+49') ? 'DE' : 'FR'),
            'aliases' => $aliases,
        ];
    }

    /** Ce qui empêche d'activer le transfert d'office vers un numéro trouvé, dans les mots de la liste ; null s'il est sûr. */
    public static function numberDoubt(array $s): ?string
    {
        return BrandRequestTriage::numberDoubt($s);
    }

    // ─── Traitées ─────────────────────────────────────────────────────────────

    /** Demandes traitées, une ligne par groupe (même nom, résultat, marque et moment), les plus récentes d'abord, paginées. */
    public function handled(Request $request): JsonResponse
    {
        $f = $request->validate(['q' => 'nullable|string|max:120', 'result' => 'nullable|string', 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|in:50,100,250,500']);
        $per = (int) ($f['per_page'] ?? 50);
        $q = DB::table('brand_requests')->where('brand_requests.status', '!=', 'pending')
            ->leftJoin('brands', 'brands.id', '=', 'brand_requests.brand_id');
        if (!empty($f['q']) && ($k = BrandName::key($f['q'])) !== '') {
            $q->where(fn ($w) => $w->where('brand_requests.name_key', 'like', "%{$k}%")->orWhere('brands.name', 'like', '%' . $f['q'] . '%'));
        }
        $results = array_filter(explode(',', (string) ($f['result'] ?? '')));
        if ($results) {
            $q->where(function ($w) use ($results) {
                foreach ($results as $r) {
                    match ($r) {
                        'created' => $w->orWhere('brand_requests.status', 'created'),
                        'linked' => $w->orWhere(fn ($x) => $x->where('brand_requests.status', 'linked')->where(fn ($y) => $y->whereNull('brand_requests.handled_by')->orWhere('brand_requests.handled_by', '!=', 'softphone'))),
                        'softphone' => $w->orWhere(fn ($x) => $x->where('brand_requests.status', 'linked')->where('brand_requests.handled_by', 'softphone')),
                        'ignored' => $w->orWhere('brand_requests.status', 'ignored'),
                        default => null,
                    };
                }
            });
        }
        $grouped = $q->groupBy('brand_requests.name_key', 'brand_requests.status', 'brand_requests.brand_id', 'brand_requests.handled_at', 'brands.name', 'brand_requests.handled_by')
            ->selectRaw('brand_requests.name_key, brand_requests.status, brand_requests.brand_id, brand_requests.handled_at, brand_requests.handled_by, brands.name AS brand_name,
                GROUP_CONCAT(brand_requests.id ORDER BY brand_requests.id) AS ids, COUNT(*) AS n, GROUP_CONCAT(brand_requests.name SEPARATOR \'\\n\') AS names,
                GROUP_CONCAT(DISTINCT brand_requests.called) AS called, MAX(brand_requests.added_aliases) AS added, MAX(brand_requests.created_at) AS created');
        $total = DB::query()->fromSub($grouped, 'g')->count();
        $last = max(1, (int) ceil($total / $per));
        $page = min((int) ($f['page'] ?? 1), $last);
        $rows = (clone $grouped)->orderByDesc('brand_requests.handled_at')->orderBy('brand_requests.name_key')->offset(($page - 1) * $per)->limit($per)->get();
        // Associée par le softphone : le nom (ou l'autre nom) de la fiche qui a la clé du nom tapé, pour vérifier le lien (O5)
        $soft = fn ($r) => $r->status === 'linked' && $r->handled_by === 'softphone' && $r->brand_id;
        $softBrands = DB::table('brands')->whereIn('id', $rows->filter($soft)->pluck('brand_id')->unique()->all() ?: [0])->get(['id', 'name', 'aliases'])->keyBy('id');
        // Colonne « Par » : le nom du compte (users.name) de l'adresse enregistrée dans handled_by
        $userNames = DB::table('users')->whereIn('email', $rows->pluck('handled_by')->filter()->unique()->all() ?: [''])->pluck('name', 'email');

        return response()->json([
            'items' => $rows->map(fn ($r) => [
                'key' => (string) $r->name_key,
                'ids' => $r->ids,
                // Nom principal choisi comme dans « À traiter » (rankNames : le plus tapé, puis le mieux écrit), O12
                'name' => (string) array_key_first(BrandRequestTriage::rankNames(collect(explode("\n", (string) $r->names))->countBy())),
                'calls' => (int) $r->n,
                'called' => $r->called,
                'result' => $r->status === 'linked' && $r->handled_by === 'softphone' ? 'softphone' : $r->status,
                'brand' => $r->brand_id ? ['id' => $r->brand_id, 'name' => $r->brand_name] : null,
                'at' => $this->iso($r->handled_at ?? $r->created),
                'added' => BrandName::aliases($r->added),
                // « » : aucun nom de la fiche n'a aujourd'hui la clé du nom tapé (nom ou autre nom changé depuis)
                'via' => $soft($r) ? (string) self::matchedName($softBrands[$r->brand_id] ?? null, (string) $r->name_key) : null,
                // Qui l'a traitée (handled_by : nom du compte, ou « softphone »), A4
                'by' => $r->handled_by,
                'by_name' => $r->handled_by && $r->handled_by !== 'softphone' ? ($userNames[$r->handled_by] ?? $r->handled_by) : null,
            ]),
            'total' => $total,
            'page' => $page,
            'last_page' => $last,
            'per_page' => $per,
        ]);
    }

    /** Nom ou autre nom d'une fiche dont la clé est $key (la règle du softphone : clé exacte), sinon null. */
    private static function matchedName(?object $brand, string $key): ?string
    {
        foreach ($brand ? [$brand->name, ...BrandName::aliases($brand->aliases)] : [] as $n) {
            if (BrandName::key($n) === $key) {
                return $n;
            }
        }

        return null;
    }

    // ─── Réservation légère ───────────────────────────────────────────────────

    /** Dossier ouvert sur ce poste : réservé 90 s (renouvelé toutes les 60 s). Ce n'est pas un verrou : le 409 reste la garantie. */
    public function hold(Request $request): JsonResponse
    {
        $d = $request->validate(['key' => 'required|string|max:120', 'token' => 'required|string|max:64', 'release' => 'nullable|boolean']);
        $ck = "brand-request-open:{$d['key']}";
        if (!empty($d['release'])) {
            if (Cache::get($ck) === $d['token']) {
                Cache::forget($ck);
            }
        } else {
            Cache::put($ck, $d['token'], self::HOLD_SECONDS);
        }

        return response()->json(['ok' => true]);
    }

    private function held(array $keys, string $token): array
    {
        if (!$keys) {
            return [];
        }
        $values = Cache::many(array_map(fn ($k) => "brand-request-open:{$k}", $keys));
        $out = [];
        foreach ($keys as $k) {
            $v = $values["brand-request-open:{$k}"] ?? null;
            if ($v !== null && $v !== $token) {
                $out[$k] = true;
            }
        }

        return $out;
    }

    // ─── Actions ──────────────────────────────────────────────────────────────

    /** Associer les appels choisis à une fiche, avec les autres noms cochés ; Transfert, numéro et réactivation au besoin. */
    public function link(Request $request): JsonResponse
    {
        $d = $request->validate([
            'ids' => 'required|array|min:1', 'ids.*' => 'integer',
            'brand_id' => 'required|integer|exists:brands,id',
            'aliases' => 'array', 'aliases.*' => ['string', 'max:120', 'not_regex:/\R/'],
            'can_transfer' => 'nullable|boolean',
            'phonenumber' => ['nullable', 'string', 'regex:/^\+(33|32|49)\d{3,11}$/'],
            'enable' => 'nullable|boolean',
        ]);

        return $this->respond(fn () => $this->doLink($d['ids'], (int) $d['brand_id'], $d['aliases'] ?? [], $d));
    }

    /**
     * Lot : chaque demande est revérifiée (admissible au lot, même fiche proposée) puis associée dans sa propre transaction.
     * Réponse ligne par ligne : fait, déjà traitée, refusée (et pourquoi).
     */
    public function linkBatch(Request $request): JsonResponse
    {
        $d = $request->validate([
            'items' => 'required|array|min:1|max:500',
            'items.*.key' => 'required|string|max:120',
            'items.*.ids' => 'required|array|min:1', 'items.*.ids.*' => 'integer',
            'items.*.brand_id' => 'required|integer',
            'items.*.aliases' => 'array', 'items.*.aliases.*' => ['string', 'max:120', 'not_regex:/\R/'],
        ]);
        $index = BrandIndex::load();
        $triage = new BrandRequestTriage($index, $this->typedCounts());
        $keys = array_column($d['items'], 'key');
        $searches = $this->searches($keys);
        $pending = DB::table('brand_requests')->where('status', 'pending')->whereIn('name_key', $keys)
            ->get(['id', 'name', 'name_key', 'called', 'created_at', 'heard_names', 'audio_at', DB::raw('CASE WHEN transcript IS NULL THEN NULL ELSE 1 END AS transcript')])
            ->groupBy(fn ($r) => (string) $r->name_key);

        $results = [];
        foreach ($d['items'] as $it) {
            $key = (string) $it['key'];
            $rows = $pending[$key] ?? collect();
            $state = ['key' => $key];
            $g = $rows->isNotEmpty() ? $triage->group($key, $rows, $searches[$key] ?? null) : null;
            if (!$g || array_diff($it['ids'], $rows->pluck('id')->map(fn ($v) => (int) $v)->all())) {
                $results[] = $state + ['state' => 'handled', 'conflict' => $this->state($key, $it['ids'])];
                continue;
            }
            if (!$g['lot'] || $g['lot']['brand']['id'] !== (int) $it['brand_id']) {
                // La raison dit le fait et quoi faire (O5) : la demande se revoit seule, dans sa pile
                $why = $g['lot'] ? "la proposition est maintenant {$g['lot']['brand']['name']}" : ($g['reason'] ?? 'plus admissible au lot');
                $results[] = $state + ['state' => 'refused', 'reason' => "{$why} : à revoir seule"];
                continue;
            }
            try {
                $results[] = $state + ['state' => 'done'] + $this->doLink($it['ids'], (int) $it['brand_id'], $it['aliases'] ?? [], []);
            } catch (ActionConflict $e) {
                $results[] = $state + ['state' => 'handled', 'conflict' => $e->payload];
            } catch (ActionRefused $e) {
                $results[] = $state + ['state' => 'refused', 'reason' => $e->getMessage()];
            }
        }
        Log::info('[Marques demandées] lot', ['n' => count($results), 'done' => count(array_filter($results, fn ($r) => $r['state'] === 'done')), 'user' => $this->user()]);

        return response()->json(['results' => $results]);
    }

    private function doLink(array $ids, int $brandId, array $aliases, array $opts): array
    {
        // Des autres noms ajoutés : même verrou que les créations, pour qu'une création du même nom sur un autre poste ne
        // passe pas entre la garde et l'écriture (A15)
        return $aliases ? $this->withNameLock(fn () => $this->linkTx($ids, $brandId, $aliases, $opts)) : $this->linkTx($ids, $brandId, $aliases, $opts);
    }

    private function linkTx(array $ids, int $brandId, array $aliases, array $opts): array
    {
        return DB::transaction(function () use ($ids, $brandId, $aliases, $opts) {
            $this->lockPending($ids);
            $brand = Brand::whereKey($brandId)->lockForUpdate()->firstOrFail();
            // État d'avant, pays compris (le remplacement du numéro change le pays, A4)
            $before = ['can_transfer' => (bool) $brand->can_transfer, 'phonenumber' => $brand->phonenumber, 'enabled' => (bool) $brand->enabled, 'country' => $brand->country, 'updated_at' => $brand->updated_at?->toDateTimeString()];

            $added = $this->addAliases($brand, $aliases);
            $changes = [];
            if (!empty($opts['phonenumber'])) {
                $changes['phonenumber'] = $opts['phonenumber'];
                $changes['country'] = str_starts_with($opts['phonenumber'], '+32') ? 'BE' : (str_starts_with($opts['phonenumber'], '+49') ? 'DE' : 'FR');
            }
            if (array_key_exists('can_transfer', $opts) && $opts['can_transfer'] !== null) {
                // Transfert à oui seulement avec un numéro valide (une seule règle, BrandPhone::transferable, A3)
                $changes['can_transfer'] = $opts['can_transfer'] && BrandPhone::transferable($changes['phonenumber'] ?? $brand->phonenumber);
            }
            if (!empty($opts['enable'])) {
                $changes['enabled'] = true;
            }
            $brand->fill($changes);
            // L'action a-t-elle changé Transfert, numéro, activation ou pays ? Sinon l'annulation n'a rien à remettre (A7)
            $changed = $brand->isDirty(['can_transfer', 'phonenumber', 'enabled', 'country']);
            if ($brand->isDirty()) {
                $brand->save();
            }
            $at = now();
            $this->markHandled($ids, ['status' => 'linked', 'brand_id' => $brandId, 'added_aliases' => $added ? implode("\n", $added) : null], $at);
            Log::info('[Marques demandées] associée', ['ids' => $ids, 'brand_id' => $brandId, 'aliases' => $added, 'changes' => $changes, 'user' => $this->user()]);

            return [
                'brand' => ['id' => $brand->id, 'name' => $brand->name],
                'added' => $added,
                'before' => $before,
                'changed' => $changed,
                'updated_at' => $brand->fresh()->updated_at?->toDateTimeString(),
                'handled_at' => $at->toIso8601String(),
            ];
        });
    }

    /** Créer la marque (activée, visible des agents tout de suite) et y associer les appels choisis. */
    public function create(Request $request): JsonResponse
    {
        $d = $request->validate([
            'ids' => 'required|array|min:1', 'ids.*' => 'integer',
            'name' => ['required', 'string', 'max:255', 'not_regex:/\R/'],
            // Numéros courts acceptés (+333646 : le 3646)
            'phonenumber' => ['nullable', 'string', 'regex:/^\+(33|32|49)\d{3,11}$/'],
            'country' => 'required|in:FR,BE,DE',
            'type' => 'required|string|max:255',
            'can_transfer' => 'boolean',
            'transfer_announcement' => 'boolean',
            'note' => 'nullable|string',
            'scenario' => 'nullable|string',
            'aliases' => 'array', 'aliases.*' => ['string', 'max:120', 'not_regex:/\R/'],
        ], [
            'phonenumber.regex' => 'Numéro français, belge ou allemand au format international, par exemple +33123456789 ou +333646 (numéro court).',
        ]);
        if (BrandName::key($d['name']) === '') {
            return response()->json(['message' => 'Nom vide.', 'errors' => ['name' => ['Le nom doit contenir des lettres ou des chiffres.']]], 422);
        }

        // Créations sérialisées : deux postes ne créent jamais deux fois la même marque
        return $this->respond(fn () => $this->withNameLock(function () use ($d) {
                return DB::transaction(function () use ($d) {
                    $this->lockPending($d['ids']);
                    // Garde de clé, lue dans la base : aucune fiche (activée ou non) n'a déjà ce nom comme nom ou autre nom
                    $key = BrandName::key($d['name']);
                    $owner = $this->keyOwners([$key])[$key] ?? null;
                    if ($owner) {
                        throw new ActionConflict(['exists' => $owner], 'Cette marque existe déjà.');
                    }
                    $brand = Brand::create([
                        'name' => trim($d['name']),
                        'phonenumber' => $d['phonenumber'] ?? null,
                        'country' => $d['country'],
                        'type' => $d['type'],
                        'note' => $d['note'] ?? null,
                        'scenario' => $d['scenario'] ?? null,
                        'enabled' => true,
                        'can_transfer' => BrandPhone::transferable($d['phonenumber'] ?? null) && ($d['can_transfer'] ?? true),
                        'can_offer_callback' => false,
                        // Décision 1 (plan § 11) : « Message avant transfert » à oui par défaut, comme la fiche marque
                        'transfer_announcement' => $d['transfer_announcement'] ?? true,
                        'display_118500' => false,
                        'display_time' => true,
                    ]);
                    $added = $this->addAliases($brand, $d['aliases'] ?? []);
                    $at = now();
                    $this->markHandled($d['ids'], ['status' => 'created', 'brand_id' => $brand->id, 'added_aliases' => $added ? implode("\n", $added) : null], $at);
                    Log::info('[Marques demandées] marque créée', ['brand_id' => $brand->id, 'name' => $brand->name, 'ids' => $d['ids'], 'user' => $this->user()]);

                    return ['brand' => ['id' => $brand->id, 'name' => $brand->name], 'added' => $added, 'handled_at' => $at->toIso8601String()];
                });
        }));
    }

    /** Verrou nommé des noms de marque : créations et ajouts d'autres noms passent un par un (garde de clé, A15). */
    private function withNameLock(callable $fn)
    {
        $lock = DB::selectOne("SELECT GET_LOCK('brand-create', 5) AS l")->l ?? 0;
        if (!$lock) {
            throw new ActionRefused('Une autre création est en cours. Réessayez.');
        }
        try {
            return $fn();
        } finally {
            DB::select("SELECT RELEASE_LOCK('brand-create')");
        }
    }

    /** Classer sans marque (personne, catégorie, appel inexploitable). */
    public function ignore(Request $request): JsonResponse
    {
        $d = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer']);

        return $this->respond(fn () => DB::transaction(function () use ($d) {
            $this->lockPending($d['ids']);
            $at = now();
            $this->markHandled($d['ids'], ['status' => 'ignored'], $at);
            Log::info('[Marques demandées] sans marque', ['ids' => $d['ids'], 'user' => $this->user()]);

            return ['handled_at' => $at->toIso8601String()];
        }));
    }

    /**
     * Annuler une action de la séance (plan § 8.5) :
     *   - associée : demandes rouvertes, autres noms ajoutés retirés ; Transfert, numéro et activation remis si la fiche n'a
     *     pas changé depuis (updated_at renvoyé après l'action), sinon seuls les autres noms ;
     *   - créée : la fiche est supprimée si elle n'a eu aucun transfert depuis et aucune autre demande associée ; sinon elle
     *     reste active et seul le groupe est rouvert ;
     *   - sans marque : demandes rouvertes.
     */
    public function undo(Request $request): JsonResponse
    {
        $d = $request->validate([
            'kind' => 'required|in:link,create,ignore',
            'ids' => 'required|array|min:1', 'ids.*' => 'integer',
            'brand_id' => 'nullable|integer',
            'updated_at' => 'nullable|string|max:32',
            'changed' => 'nullable|boolean',
            'before' => 'nullable|array',
            'before.can_transfer' => 'nullable|boolean',
            'before.phonenumber' => ['nullable', 'string', 'max:32'],
            'before.enabled' => 'nullable|boolean',
            'before.country' => 'nullable|string|max:8',
            'before.updated_at' => 'nullable|string|max:32',
        ]);
        $status = ['link' => 'linked', 'create' => 'created', 'ignore' => 'ignored'][$d['kind']];

        return $this->respond(fn () => DB::transaction(function () use ($d, $status) {
            $rows = DB::table('brand_requests')->whereIn('id', $d['ids'])->lockForUpdate()->get();
            if ($rows->count() !== count(array_unique($d['ids'])) || $rows->contains(fn ($r) => $r->status !== $status || ($d['brand_id'] ?? null) !== ($r->brand_id ? (int) $r->brand_id : null))) {
                throw new ActionConflict($this->state((string) $rows->first()?->name_key, $d['ids']), "L'état de la demande a changé.");
            }
            $out = ['restored' => true];
            if ($d['kind'] === 'link') {
                $brand = Brand::whereKey($d['brand_id'])->lockForUpdate()->first();
                if ($brand) {
                    $unchanged = !empty($d['updated_at']) && $brand->updated_at?->toDateTimeString() === $d['updated_at'];
                    $this->removeAliases($brand, $rows->flatMap(fn ($r) => BrandName::aliases($r->added_aliases))->all());
                    if ($unchanged && isset($d['before'])) {
                        $brand->fill(array_intersect_key($d['before'], array_flip(['can_transfer', 'phonenumber', 'enabled', 'country'])));
                    }
                    // « non remis » seulement si l'action avait vraiment changé Transfert, numéro, activation ou pays (A7) ;
                    // sans l'information (ancien client), on garde la prudence
                    $out['restored'] = $unchanged || (array_key_exists('changed', $d) && $d['changed'] === false);
                    // Fiche inchangée depuis l'action : elle retrouve aussi sa date de modification (O10), « modifiée le » ne ment pas
                    if ($unchanged && !empty($d['before']['updated_at'])) {
                        $brand->timestamps = false;
                        $brand->updated_at = $d['before']['updated_at'];
                    }
                    if ($brand->isDirty()) {
                        $brand->save();
                    }
                }
            } elseif ($d['kind'] === 'create') {
                $out += $this->dropCreated((int) $d['brand_id'], $d['ids'], $rows->min('handled_at'));
                // Fiche gardée (elle a servi depuis) : ses autres noms ajoutés sont retirés, comme Rouvrir (A4)
                if (($out['deleted'] ?? true) === false && ($brand = Brand::whereKey($d['brand_id'])->lockForUpdate()->first())) {
                    $this->removeAliases($brand, $rows->flatMap(fn ($r) => BrandName::aliases($r->added_aliases))->all());
                    if ($brand->isDirty()) {
                        $brand->save();
                    }
                }
            }
            $this->reopenRows($d['ids']);
            Log::info('[Marques demandées] annulée', ['kind' => $d['kind'], 'ids' => $d['ids'], 'out' => $out, 'user' => $this->user()]);

            return $out;
        }));
    }

    /**
     * Rouvrir un groupe traité (Traitées) : autres noms ajoutés retirés de la fiche ; Transfert, numéro et activation non
     * remis. Groupe « créée » : la marque est supprimée si elle n'a eu ni transfert ni autre demande depuis, comme « u »
     * (O5) ; sinon elle reste active, et la réponse le dit.
     */
    public function reopen(Request $request): JsonResponse
    {
        $d = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer']);

        return $this->respond(fn () => DB::transaction(function () use ($d) {
            $rows = DB::table('brand_requests')->whereIn('id', $d['ids'])->lockForUpdate()->get();
            if ($rows->isEmpty() || $rows->contains(fn ($r) => $r->status === 'pending')) {
                throw new ActionConflict($this->state((string) $rows->first()?->name_key, $d['ids']), 'Déjà rouverte.');
            }
            $out = ['ok' => true];
            $first = $rows->first();
            if ($first->status === 'created' && $first->brand_id && $rows->every(fn ($r) => $r->status === 'created' && (int) $r->brand_id === (int) $first->brand_id)) {
                $out += $this->dropCreated((int) $first->brand_id, $d['ids'], $rows->min('handled_at'));
            }
            // A17 : sans fiche, added_aliases est ignoré
            foreach ($rows->whereNotNull('brand_id')->groupBy('brand_id') as $brandId => $group) {
                $brand = Brand::whereKey($brandId)->lockForUpdate()->first();
                if ($brand) {
                    $this->removeAliases($brand, $group->flatMap(fn ($r) => BrandName::aliases($r->added_aliases))->all());
                    if ($brand->isDirty()) {
                        $brand->save();
                    }
                }
            }
            $this->reopenRows($d['ids']);
            Log::info('[Marques demandées] rouverte', ['ids' => $d['ids'], 'out' => $out, 'user' => $this->user()]);

            return $out;
        }));
    }

    /**
     * Une marque créée par une demande a-t-elle servi depuis ? Transferts sous son nom depuis la création (tests exclus) et
     * autres demandes associées à elle (hors ce groupe). Plan § 8.5, A9.
     */
    private function createdUse(int $brandId, array $ids, $since): ?array
    {
        $brand = DB::table('brands')->where('id', $brandId)->first(['id', 'name']);
        if (!$brand) {
            return null;
        }
        $transfers = Call::excludeTests(DB::table('calls'))->where('brand_name', $brand->name)->where('duration_transfer', '>', 0)->where('called_at', '>=', $since)->count();
        // Autres demandes associées depuis la création : la même action (semblables incluses, même handled_at) n'en est pas une (A7)
        $others = DB::table('brand_requests')->where('brand_id', $brandId)->whereNotIn('id', $ids)->where('handled_at', '>', $since)->count();

        return ['name' => $brand->name, 'transfers' => $transfers, 'others' => $others, 'deletable' => !$transfers && !$others];
    }

    /** Défaire une création (u ou Rouvrir) : la fiche est supprimée si elle n'a pas servi, sinon elle reste active. */
    private function dropCreated(int $brandId, array $ids, $since): array
    {
        $brand = Brand::whereKey($brandId)->lockForUpdate()->first();
        $use = $brand ? $this->createdUse($brandId, $ids, $since) : null;
        if (!$use) {
            return [];
        }
        if ($use['deletable']) {
            $brand->delete();

            return ['deleted' => true, 'name' => $use['name']];
        }

        return ['deleted' => false, 'transfers' => $use['transfers'], 'others' => $use['others'], 'name' => $use['name']];
    }

    // ─── Outils ───────────────────────────────────────────────────────────────

    /** Exécute une action ; 409 avec l'état actuel si la demande a été traitée ailleurs ; 422 si refusée. */
    private function respond(callable $fn): JsonResponse
    {
        try {
            return response()->json(['ok' => true] + $fn());
        } catch (ActionConflict $e) {
            return response()->json(['message' => $e->getMessage(), 'conflict' => $e->payload], 409);
        } catch (ActionRefused $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** Verrouille les demandes et vérifie qu'elles sont toutes encore en attente, sinon ActionConflict avec l'état actuel. */
    private function lockPending(array $ids): void
    {
        $rows = DB::table('brand_requests')->whereIn('id', $ids)->lockForUpdate()->get(['id', 'status', 'name_key']);
        if ($rows->count() !== count(array_unique($ids)) || $rows->contains(fn ($r) => $r->status !== 'pending')) {
            throw new ActionConflict($this->state((string) $rows->first()?->name_key, $ids), 'Déjà traitée.');
        }
    }

    /** État actuel d'une demande pour un 409 : « déjà traitée à 14:05 : associée à Darty ». */
    private function state(string $key, array $ids = []): ?array
    {
        $q = DB::table('brand_requests')->leftJoin('brands', 'brands.id', '=', 'brand_requests.brand_id')->where('brand_requests.status', '!=', 'pending');
        $ids ? $q->whereIn('brand_requests.id', $ids) : $q->where('brand_requests.name_key', $key);
        $r = $q->orderByDesc('brand_requests.handled_at')->first(['brand_requests.status', 'brand_requests.handled_at', 'brand_requests.handled_by', 'brands.name AS brand']);

        return $r ? ['status' => $r->status, 'at' => $this->iso($r->handled_at), 'by' => $r->handled_by, 'brand' => $r->brand] : null;
    }

    private function markHandled(array $ids, array $values, \Carbon\CarbonInterface $at): void
    {
        DB::table('brand_requests')->whereIn('id', $ids)->where('status', 'pending')->update($values + [
            'handled_by' => auth()->user()?->name ?? auth()->user()?->email,
            'handled_at' => $at,
            'updated_at' => $at,
        ]);
    }

    private function reopenRows(array $ids): void
    {
        DB::table('brand_requests')->whereIn('id', $ids)->update([
            'status' => 'pending', 'brand_id' => null, 'handled_by' => null, 'handled_at' => null, 'added_aliases' => null, 'updated_at' => now(),
        ]);
    }

    /**
     * Ajoute à la fiche (verrouillée) les autres noms qu'elle n'a pas déjà ; renvoie ceux ajoutés. Une clé déjà sur la fiche
     * est ignorée ; une clé prise par une autre fiche (nom ou autre nom, activée ou non, lue dans la base) est refusée.
     */
    private function addAliases(Brand $brand, array $aliases): array
    {
        $current = BrandName::aliases($brand->aliases);
        $keys = array_map([BrandName::class, 'key'], [(string) $brand->name, ...$current]);
        $added = [];
        $wanted = [];
        foreach ($aliases as $alias) {
            // Espaces en trop retirés (noms cochés comme noms tapés dans « Autres noms »)
            $alias = trim(preg_replace('/\s+/u', ' ', $alias));
            $k = BrandName::key($alias);
            if ($k === '' || in_array($k, $keys, true)) {
                continue;
            }
            $keys[] = $k;
            $wanted[$k] = $alias;
        }
        if ($wanted) {
            $owners = $this->keyOwners(array_keys($wanted), $brand->id);
            if ($owners) {
                $k = array_key_first($owners);
                throw new ActionRefused("« {$wanted[$k]} » est déjà un nom de {$owners[$k]['name']}.");
            }
            $added = array_values($wanted);
            $brand->aliases = implode("\n", [...$current, ...$added]);
            $brand->save();
        }

        return $added;
    }

    private function removeAliases(Brand $brand, array $remove): void
    {
        if (!$remove) {
            return;
        }
        $keep = array_values(array_filter(BrandName::aliases($brand->aliases), fn ($a) => !in_array($a, $remove, true)));
        $brand->aliases = $keep ? implode("\n", $keep) : null;
    }

    /** Fiches (lues dans la base, jamais dans le cache) qui portent ces clés comme nom ou autre nom : [clé => {id, name, enabled}]. */
    private function keyOwners(array $keys, ?int $except = null): array
    {
        $keys = array_flip($keys);
        $out = [];
        foreach (DB::table('brands')->when($except, fn ($q) => $q->where('id', '!=', $except))->get(['id', 'name', 'aliases', 'enabled']) as $b) {
            foreach ([(string) $b->name, ...BrandName::aliases($b->aliases)] as $n) {
                $k = BrandName::key($n);
                if (isset($keys[$k]) && !isset($out[$k])) {
                    $out[$k] = ['id' => $b->id, 'name' => $b->name, 'enabled' => (bool) $b->enabled];
                }
            }
        }

        return $out;
    }

    /** Appels par clé de nom tapé, tous états : le fait « tapé dans N appels » d'un autre nom proposé (A2). */
    private function typedCounts(): array
    {
        return DB::table('brand_requests')->groupBy('name_key')->selectRaw('name_key, COUNT(*) AS n')->pluck('n', 'name_key')->map(fn ($n) => (int) $n)->all();
    }

    /** Table brand_number_searches (voxnode118) : absente avant sa migration ; vérifiée une fois par heure. */
    private function hasSearches(): bool
    {
        return Cache::remember('brand_number_searches:exists', 3600, fn () => Schema::hasTable('brand_number_searches'));
    }

    private function searches(array $keys): array
    {
        if (!$keys || !$this->hasSearches()) {
            return [];
        }
        $out = [];
        foreach (array_chunk(array_map('strval', $keys), 500) as $chunk) {
            foreach (DB::table('brand_number_searches')->whereIn('name_key', $chunk)->get() as $r) {
                $out[(string) $r->name_key] = BrandRequestTriage::search($r);
            }
        }

        return $out;
    }

    /** Réplique du client où la marque est dite (à la seconde audio_at). */
    private function quote(?string $transcript, float $at): ?string
    {
        foreach (json_decode((string) $transcript, true) ?: [] as $l) {
            if (abs((float) ($l['s'] ?? -99) - $at) < 0.05) {
                return $l['t'] ?? null;
            }
        }

        return null;
    }

    private function user(): ?string
    {
        return auth()->user()?->email;
    }

    private function iso($value): ?string
    {
        return $value ? Carbon::parse($value, 'UTC')->toIso8601String() : null;
    }
}
