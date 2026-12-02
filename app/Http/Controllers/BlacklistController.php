<?php

namespace App\Http\Controllers;

use App\Models\Blacklist;
use App\Models\Call;
use App\Support\Agents;
use App\Services\RejectedCallAnalyzer;
use App\Support\PhoneNumber;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Liste noire (table blacklist de voxnode118). Un numéro inscrit n'est pas bloqué : il est prioritaire, jamais confié à
 * l'agent IA, jamais transféré à une marque, plafonné à 180 s avec un agent, et chaque appel décroché ou rejeté déclenche
 * un SMS « URGENT ». Plan : docs/refonte/blacklist/plan.md.
 *
 * Appels d'un numéro : calls.caller = blacklist.phonenumber (les deux en +33…), tests exclus. calls.blacklist_id n'est
 * rempli qu'au décroché par un agent humain : il ne sert pas à compter.
 * Rejets : disabled_calls.from = numéro, tentatives répétées du même couple appelant/appelé à 5 min au plus comptées une
 * fois (RejectedCallAnalyzer::RETRY_GAP, comme la page Rejetés).
 * « Depuis l'inscription » : appel ou rejet arrivé à partir de la plus ancienne inscription du numéro (un numéro inscrit deux
 * fois est traité « liste noire » dès la première : les deux lignes comptent les mêmes appels).
 */
class BlacklistController extends Controller
{
    // Lignes par page : le choix du pied de liste (kit/ListPager), 50 par défaut
    private const PER_PAGES = [50, 100];

    // Service interne (Backup) : fin du numéro composé pour le transfert, même valeur que CallController::BACKUP_NUMBER
    private const BACKUP_NUMBER = '184131572';

    private const SORTS = ['numero', 'appels', 'rejetes', 'dernier', 'total', 'inscrit', 'origine', 'note'];

    public function index(): Response
    {
        return Inertia::render('Blacklist', [
            'today' => now('Europe/Paris')->toDateString(),
            // Fiche d'un appel (CallSheet) : centres et prénoms des agents, comme la page Appels
            'centers' => collect(config('callcenters'))->map(fn ($c, $key) => ['key' => $key, 'label' => $c['label'], 'agents' => $c['agents'] ?? [], 'prefixes' => $c['prefixes'] ?? [], 'optional' => (bool) ($c['optional'] ?? false)])->values()->all(),
            'agentNames' => Agents::names(),
        ]);
    }

    // Anciennes adresses : l'inscription et la modification se font dans la page
    public function create(): RedirectResponse
    {
        return redirect('/blacklists?inscrire=');
    }

    public function edit(Blacklist $blacklist): RedirectResponse
    {
        return redirect('/blacklists?numero='.ltrim($blacklist->phonenumber, '+'));
    }

    /**
     * Liste filtrée, triée et paginée, avec l'activité de chaque numéro depuis son inscription.
     * Les 2 500 lignes et leurs compteurs tiennent en mémoire : filtre, tri et pages se font ici.
     */
    public function data(Request $request): JsonResponse
    {
        $rows = Blacklist::orderBy('id')->get(['id', 'phonenumber', 'source', 'note', 'created_at', 'updated_at']);
        $activity = $this->activity();
        // Un même numéro peut être inscrit deux fois (5 cas, deux origines) : nombre d'inscriptions du numéro
        $perNumber = $rows->countBy('phonenumber');

        $all = $rows->map(function ($b) use ($activity, $perNumber) {
            $a = $activity[$b->id] ?? [];

            return [
                'id' => $b->id,
                'phonenumber' => $b->phonenumber,
                'inscriptions' => $perNumber[$b->phonenumber] ?? 1,
                'source' => $b->source,
                'note' => $b->note,
                'created_at' => $b->created_at?->toIso8601String(),
                'calls_total' => $a['calls_total'] ?? 0,
                'calls_since' => $a['calls_since'] ?? 0,
                'rejected_since' => $a['rejected_since'] ?? 0,
                'last_at' => $a['last_at'] ?? null,
                'last_kind' => $a['last_kind'] ?? null,
            ];
        });

        $count = fn ($list, $key) => $list->groupBy(fn ($r) => $r[$key] ?? '')->map->count()->sortDesc();
        $options = [
            'origins' => $count($all, 'source')->filter(fn ($n, $k) => $k !== '')->map(fn ($n, $k) => ['value' => $k, 'label' => $k, 'count' => $n])->values(),
            'notes' => $count($all, 'note')->filter(fn ($n, $k) => $k !== '')->map(fn ($n, $k) => ['value' => $k, 'label' => $k, 'count' => $n])->values(),
        ];

        // Recherche : un numéro complet (toute forme) est comparé exactement ; sinon chiffres partiels du numéro, origine, note
        $q = trim((string) $request->input('q', ''));
        $searched = $q !== '' ? PhoneNumber::normalizeFr($q) : null;
        $filtered = $all;
        if ($searched) {
            $filtered = $filtered->where('phonenumber', $searched);
        } elseif ($q !== '') {
            $digits = preg_replace('/\D/', '', $q);
            $digits = strlen($digits) >= 2 ? preg_replace('/^(0033|33|0)/', '', $digits) : '';
            $needle = mb_strtolower($q);
            $filtered = $filtered->filter(fn ($r) => ($digits !== '' && preg_replace('/^\+33/', '', $r['phonenumber']) !== null && str_contains(preg_replace('/^\+33/', '', $r['phonenumber']), $digits))
                || str_contains(mb_strtolower((string) $r['source']), $needle)
                || str_contains(mb_strtolower((string) $r['note']), $needle));
        }
        $origins = $this->listParam($request->input('source'));
        if ($origins) {
            $filtered = $filtered->filter(fn ($r) => in_array($r['source'], $origins, true));
        }
        $notes = $this->listParam($request->input('note'));
        if ($notes) {
            $filtered = $filtered->filter(fn ($r) => in_array($r['note'], $notes, true));
        }

        // Tri : par défaut, le plus récent appel ou rejet depuis l'inscription, puis les autres par inscription la plus récente
        $sort = in_array($request->input('sort'), self::SORTS, true) ? $request->input('sort') : 'dernier';
        $dir = $request->input('dir') === 'asc' ? 1 : -1;
        $key = fn ($r) => match ($sort) {
            'numero' => $r['phonenumber'],
            'appels' => [$r['calls_since'], $r['calls_total']],
            'total' => [$r['calls_total'], $r['calls_since']],
            'rejetes' => $r['rejected_since'],
            'dernier' => $r['last_at'] ?? '',
            'inscrit' => $r['created_at'] ?? '',
            'origine' => mb_strtolower((string) $r['source']),
            'note' => mb_strtolower((string) $r['note']),
        };
        $sorted = $filtered->values()->all();
        usort($sorted, function ($a, $b) use ($key, $dir, $sort) {
            // Sans appel (« — ») : toujours en fin de liste, quel que soit le sens
            if ($sort === 'dernier' && ($a['last_at'] === null) !== ($b['last_at'] === null)) {
                return $a['last_at'] === null ? 1 : -1;
            }

            return ($dir * ($key($a) <=> $key($b))) ?: (($b['created_at'] ?? '') <=> ($a['created_at'] ?? '')) ?: ($b['id'] <=> $a['id']);
        });

        $total = count($sorted);
        $perPage = in_array((int) $request->input('per_page'), self::PER_PAGES, true) ? (int) $request->input('per_page') : self::PER_PAGES[0];
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($lastPage, max(1, (int) $request->input('page', 1)));

        // Numéro cherché, non inscrit : a-t-il appelé, a-t-il été rejeté ? (« Ses N appels › », « N rejets »)
        $searchedCalls = null;
        $searchedFirst = null;
        $searchedRejects = null;
        if ($searched && $total === 0) {
            $s = Call::where('caller', $searched)->selectRaw('COUNT(*) n, MIN(called_at) first')->first();
            $searchedCalls = (int) $s->n;
            $searchedFirst = $s->first ? Carbon::parse($s->first, 'UTC')->setTimezone('Europe/Paris')->toDateString() : null;
            $searchedRejects = count($this->dedupedRejects([$searched]));
        }
        $list = collect($sorted);

        return response()->json([
            'items' => array_slice($sorted, ($page - 1) * $perPage, $perPage),
            'total' => $total,
            'all' => $all->count(),
            // Inscriptions (lignes) et numéros distincts : un numéro inscrit deux fois ne compte qu'une fois
            'numbers' => $list->pluck('phonenumber')->unique()->count(),
            'active_numbers' => $list->filter(fn ($r) => $r['last_at'] !== null)->pluck('phonenumber')->unique()->count(),
            // Parmi eux, ceux qui n'ont que des rejets depuis leur inscription (colonne Appels à 0)
            'rejected_only_numbers' => $list->filter(fn ($r) => $r['last_at'] !== null && ! $r['calls_since'])->pluck('phonenumber')->unique()->count(),
            'origins_in_list' => $count($list, 'source')->map(fn ($n, $k) => ['label' => $k === '' ? 'sans origine' : $k, 'count' => $n])->values(),
            'page' => $page,
            'per_page' => $perPage,
            'options' => $options,
            'searched' => $searched,
            'searched_calls' => $searchedCalls,
            'searched_first' => $searchedFirst,
            'searched_rejects' => $searchedRejects,
        ]);
    }

    /**
     * Fiche d'un numéro : faits, autre inscription du même numéro, ses appels (10 derniers) et ses rejets,
     * et ce que le retrait changerait : ses appels sortent du filtre Liste noire d'Appels (calls_total, lu par le numéro) ;
     * ses appels décrochés marqués par cet ID (calls.blacklist_id, mis à NULL par la base) sortent d'À vérifier.
     */
    public function show(Blacklist $blacklist): JsonResponse
    {
        $number = $blacklist->phonenumber;
        // Plus ancienne inscription du numéro (la sienne, ou celle de l'autre ligne si le numéro est inscrit deux fois)
        $since = Carbon::parse(Blacklist::where('phonenumber', $number)->min('created_at'), 'UTC');

        $others = Blacklist::where('phonenumber', $number)->where('id', '!=', $blacklist->id)->orderBy('id')
            ->get(['id', 'source', 'note', 'created_at']);

        $counts = Call::where('caller', $number)
            ->selectRaw('COUNT(*) n, SUM(called_at >= ?) since, MIN(called_at) first', [$since])
            ->first();
        $calls = Call::where('caller', $number)->orderByDesc('called_at')->limit(10)
            ->get(['id', 'called_at', 'called', 'agent_name', 'brand_name', 'brand_phonenumber', 'duration_agent', 'duration_transfer', 'total_duration', 'phone_answered_at', 'record_agent', 'record_transfer'])
            ->map(fn ($c) => [
                'id' => $c->id,
                'called_at' => Carbon::parse($c->called_at)->toIso8601String(),
                'since' => Carbon::parse($c->called_at)->gte($since),
                'called' => $c->called,
                'agent_name' => $c->agent_name,
                // Marque demandée par le client, choisie par l'agent (comme Appels), transfert ou non
                'brand_name' => $c->brand_name ?: null,
                // Transfert (même règle qu'Appels) : vers le Backup (service interne) ou vers la marque
                'transfer_to' => $c->duration_transfer > 0 && $c->brand_phonenumber
                    ? (str_ends_with($c->brand_phonenumber, self::BACKUP_NUMBER) ? 'backup' : 'brand')
                    : null,
                // Résultat de l'appel, la règle de la page Appels (CallController::outcome, mêmes mots dans la page)
                'outcome' => CallController::outcome($c),
                'no_total' => CallController::noTotal($c),
                'duration_agent' => $c->duration_agent,
                'duration_transfer' => $c->duration_transfer,
                'total_duration' => $c->total_duration,
                'record_agent' => $c->record_agent ?: null,
                'record_transfer' => $c->record_transfer ?: null,
            ]);

        $rejected = collect($this->dedupedRejects([$number]))
            ->sortByDesc('last')
            ->values();

        $marked = DB::table('calls')->where('blacklist_id', $blacklist->id)->count();

        return response()->json([
            'id' => $blacklist->id,
            'phonenumber' => $number,
            'source' => $blacklist->source,
            'note' => $blacklist->note,
            'created_at' => $blacklist->created_at?->toIso8601String(),
            'since' => $since->toIso8601String(),
            'updated_at' => $blacklist->updated_at?->toIso8601String(),
            'others' => $others->map(fn ($o) => ['id' => $o->id, 'source' => $o->source, 'note' => $o->note, 'created_at' => $o->created_at?->toIso8601String()]),
            'calls_total' => (int) $counts->n,
            'calls_since' => (int) $counts->since,
            'first_call' => $counts->first ? Carbon::parse($counts->first, 'UTC')->setTimezone('Europe/Paris')->toDateString() : null,
            'calls' => $calls,
            'rejected_total' => $rejected->count(),
            'rejected_since' => $rejected->filter(fn ($r) => $r['at'] >= $since->toIso8601String())->count(),
            // Date affichée : la dernière tentative de la rafale (même heure que Dernier appel dans la liste)
            'rejected' => $rejected->take(50)->map(fn ($r) => ['at' => $r['last'], 'to' => $r['to'], 'since' => Carbon::parse($r['at'])->gte($since)])->values(),
            'calls_marked' => $marked,
        ]);
    }

    /**
     * Inscription d'un ou plusieurs numéros (une colonne de tableur collée, ou un seul numéro).
     * Séparateurs : saut de ligne, virgule, point-virgule, tabulation ; guillemets retirés ; doublons du texte et numéros
     * déjà inscrits ignorés.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'numbers' => 'required|string|max:1000000',
            'source' => 'nullable|string|max:255',
            // 255 : la taille de la colonne blacklist.note
            'note' => 'nullable|string|max:255',
        ], [
            'numbers.required' => 'Indiquez au moins un numéro.',
            'note.max' => 'La note fait 255 caractères au plus.',
            'source.max' => "L'origine fait 255 caractères au plus.",
        ]);

        $lines = preg_split('/[\r\n,;\t]+/', $validated['numbers']);
        $valid = [];
        $invalid = [];
        $duplicatesInBatch = 0;
        foreach ($lines as $line) {
            $line = trim($line, " \t\"'");
            if ($line === '') {
                continue;
            }
            $normalized = PhoneNumber::normalizeFr($line);
            if ($normalized === null) {
                $invalid[] = $line;
            } elseif (isset($valid[$normalized])) {
                $duplicatesInBatch++;
            } else {
                $valid[$normalized] = true;
            }
        }
        $numbers = array_keys($valid);

        // Déjà inscrits : numéro, origine et note (la plus ancienne inscription), listés dans le résultat
        $existingRows = collect($numbers)->chunk(1000)
            ->flatMap(fn ($chunk) => Blacklist::whereIn('phonenumber', $chunk->all())->orderBy('id')->get(['phonenumber', 'source', 'note']))
            ->unique('phonenumber')->values();
        $existing = $existingRows->pluck('phonenumber')->all();
        $toCreate = array_values(array_diff($numbers, $existing));

        $source = isset($validated['source']) ? trim($validated['source']) : null;
        $note = isset($validated['note']) ? trim($validated['note']) : null;
        $now = now();
        $created = 0;
        DB::transaction(function () use ($toCreate, $source, $note, $now, &$created) {
            foreach (array_chunk($toCreate, 500) as $chunk) {
                $created += Blacklist::insertOrIgnore(array_map(fn ($phonenumber) => [
                    'phonenumber' => $phonenumber,
                    'source' => $source ?: null,
                    'note' => $note ?: null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
            }
        });
        if ($created) {
            Log::info("[Blacklist] {$created} numéro(s) inscrit(s)", ['user' => auth()->user()?->email, 'source' => $source]);
        }

        // Un seul numéro : sa fiche (inscrit à l'instant ou déjà inscrit)
        $one = count($numbers) === 1 ? Blacklist::where('phonenumber', $numbers[0])->orderBy('id')->value('id') : null;

        return response()->json([
            'created' => $created,
            'already_exists' => count($existing),
            // Inscrits à l'instant, listés dans le résultat pour une petite liste (100 au plus) ; au-delà, le nombre seul
            'created_numbers' => $created && count($toCreate) <= 100 ? $toCreate : [],
            'existing' => $existingRows->map(fn ($b) => ['phonenumber' => $b->phonenumber, 'source' => $b->source, 'note' => $b->note])->all(),
            'duplicates_in_batch' => $duplicatesInBatch,
            'invalid' => $invalid,
            'one' => $one ? ['id' => $one, 'phonenumber' => $numbers[0], 'existed' => in_array($numbers[0], $existing, true)] : null,
        ]);
    }

    /**
     * Origine et note seulement : changer le numéro reviendrait à retirer l'un et inscrire l'autre, chacun avec ses effets.
     */
    public function update(Request $request, Blacklist $blacklist): JsonResponse
    {
        $validated = $request->validate([
            'source' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:255',
        ], [
            'note.max' => 'La note fait 255 caractères au plus.',
            'source.max' => "L'origine fait 255 caractères au plus.",
        ]);
        $blacklist->update([
            'source' => trim((string) ($validated['source'] ?? '')) ?: null,
            'note' => trim((string) ($validated['note'] ?? '')) ?: null,
        ]);

        return response()->json(['ok' => true]);
    }

    /**
     * Retire un numéro : ses prochains appels ne sont plus prioritaires ni surveillés (ils n'ont jamais été bloqués).
     * Les appels passés perdent le lien vers cette inscription (calls : SET NULL par la base ; disabled_calls n'a pas de
     * règle de suppression, on retire le lien ici).
     */
    public function destroy(Blacklist $blacklist): JsonResponse
    {
        DB::transaction(function () use ($blacklist) {
            DB::table('disabled_calls')->where('blacklist_id', $blacklist->id)->update(['blacklist_id' => null]);
            $blacklist->delete();
        });
        Log::info('[Blacklist] Numéro retiré : '.$blacklist->phonenumber, ['user' => auth()->user()?->email]);

        return response()->json(['deleted' => true]);
    }

    /**
     * Activité de chaque inscription, par ID : appels (total et depuis l'inscription), rejets depuis l'inscription,
     * et le plus récent des deux depuis l'inscription (date ISO, « call » ou « rejet »).
     */
    private function activity(): array
    {
        $out = [];
        $first = DB::table('blacklist')->groupBy('phonenumber')->selectRaw('phonenumber, MIN(created_at) since');
        $calls = Call::excludeTests(DB::table('calls'))
            ->join('blacklist as b', 'b.phonenumber', '=', 'calls.caller')
            ->joinSub($first, 'm', 'm.phonenumber', '=', 'b.phonenumber')
            ->groupBy('b.id')
            ->selectRaw('b.id, COUNT(*) total, SUM(calls.called_at >= m.since) since, MAX(CASE WHEN calls.called_at >= m.since THEN calls.called_at END) last')
            ->get();
        foreach ($calls as $c) {
            $out[$c->id] = [
                'calls_total' => (int) $c->total,
                'calls_since' => (int) $c->since,
                'last_at' => $c->last ? Carbon::parse($c->last, 'UTC')->toIso8601String() : null,
                'last_kind' => $c->last ? 'call' : null,
            ];
        }

        $inscriptions = Blacklist::get(['id', 'phonenumber', 'created_at'])->groupBy('phonenumber');
        $firstAt = $inscriptions->map(fn ($g) => $g->min('created_at')->toIso8601String());
        foreach ($this->dedupedRejects() as $r) {
            if ($r['at'] < ($firstAt[$r['from']] ?? '')) {
                continue;
            }
            foreach ($inscriptions[$r['from']] ?? [] as $b) {
                $o = $out[$b->id] ?? ['calls_total' => 0, 'calls_since' => 0, 'last_at' => null, 'last_kind' => null];
                $o['rejected_since'] = ($o['rejected_since'] ?? 0) + 1;
                if ($o['last_at'] === null || $r['last'] > $o['last_at']) {
                    $o['last_at'] = $r['last'];
                    $o['last_kind'] = 'rejet';
                }
                $out[$b->id] = $o;
            }
        }

        return $out;
    }

    /**
     * Rejets des numéros inscrits (ou des numéros donnés), dédoublonnés comme la page Rejetés : une tentative du même
     * couple appelant/appelé à RETRY_GAP secondes au plus de la précédente ne compte pas. Dates ISO (UTC) : at = première
     * tentative (sert à compter « depuis l'inscription »), last = dernière tentative de la rafale (date affichée, Dernier appel).
     */
    private function dedupedRejects(?array $numbers = null): array
    {
        $query = DB::table('disabled_calls')->whereNotNull('called_at')->orderBy('called_at')->orderBy('id');
        $numbers === null
            ? $query->whereIn('from', Blacklist::select('phonenumber'))
            : $query->whereIn('from', $numbers);

        $last = [];
        $keptAt = [];
        $kept = [];
        foreach ($query->get(['from', 'to', 'called_at']) as $row) {
            $at = Carbon::parse($row->called_at, 'UTC');
            $pair = $row->from.'|'.$row->to;
            $retry = isset($last[$pair]) && $last[$pair]->diffInSeconds($at) <= RejectedCallAnalyzer::RETRY_GAP;
            $last[$pair] = $at;
            if ($retry) {
                // Tentative répétée : comptée avec la première, mais son heure devient celle de la dernière tentative
                $kept[$keptAt[$pair]]['last'] = $at->toIso8601String();
            } else {
                $keptAt[$pair] = count($kept);
                $kept[] = ['from' => $row->from, 'to' => $row->to, 'at' => $at->toIso8601String(), 'last' => $at->toIso8601String()];
            }
        }

        return $kept;
    }

    private function listParam($value): array
    {
        if (is_array($value)) {
            return array_values(array_filter($value, fn ($v) => $v !== ''));
        }

        return $value === null || $value === '' ? [] : array_values(array_filter(explode(',', (string) $value), fn ($v) => $v !== ''));
    }
}
