<?php

namespace App\Http\Controllers;

use App\Jobs\DashboardRoutePhoneNumber;
use App\Models\AssignmentHistory;
use App\Models\Company;
use App\Models\Phonenumber;
use App\Models\Provider;
use App\Models\RoutingLog;
use App\Models\Source;
use App\Support\PhoneNumber as FrNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Page Numéros : le parc (vue Parc), avec en vues de la même page les journaux d'assignations et de routage
 * (AssignmentHistoryController, RoutingLogController) et l'audit RSVA (RsvaAuditController).
 */
class PhonenumberController extends Controller
{
    /**
     * Captures seulement (en local, jamais en production) : un cookie « ui_now » fixe « maintenant » pour lire la copie de la
     * base, qui s'arrête au 19/10, comme un jour d'activité (Répartition et « Assignations 30 j » avec des données, revue O5,
     * finition 3). Le cookie est posé par le script de mesure, jamais par la page. Appelé au début des lectures seulement (liste,
     * répartition) : la session et l'authentification gardent l'heure réelle.
     */
    private static function captureNow(): void
    {
        if (app()->environment('local') && isset($_COOKIE['ui_now']) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $_COOKIE['ui_now'])) {
            \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse($_COOKIE['ui_now'], 'Europe/Paris'));
        }
    }

    public function index(): Response
    {
        return Inertia::render('Phonenumbers', [
            'today' => now('Europe/Paris')->format('Y-m-d'),
            'options' => [
                // Désactivées en fin de liste (off) : gardées dans le filtre, retirées du choix d'Ajouter (AddNumbers, EditNumbers)
                'companies' => Company::orderByDesc('enabled')->orderBy('name')->get(['id', 'name', 'enabled'])->map(fn ($c) => ['value' => $c->id, 'label' => $c->name] + ($c->enabled ? [] : ['off' => true])),
                'providers' => Provider::orderBy('name')->get(['id', 'name'])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name]),
                'sources' => Source::orderBy('name')->get(['id', 'name'])->map(fn ($s) => ['value' => $s->id, 'label' => $s->name]),
                // Couples company-provider et sources qui y ont droit : listes des fenêtres Ajouter et Modifier
                'pairs' => DB::table('providers_companies')->get(['id', 'provider_id', 'company_id']),
                'pairSources' => DB::table('sources_providers_companies')->get(['source_id', 'providers_companies_id']),
            ],
        ]);
    }

    // ─── Lecture ─────────────────────────────────────────────────────────────

    /** Liste du parc (vue Parc, bloc Numéros), paginée côté serveur. */
    public function data(Request $request): JsonResponse
    {
        self::captureNow();
        $since30 = now()->subDays(30);
        $query = Phonenumber::query()->filter($request->all())
            ->with(['company:id,name', 'provider:id,name,driver', 'onlySource:id,name', 'source:id,name'])
            ->withCount(['assignments as assign_30' => fn ($q) => $q->where('start_at', '>=', $since30)]);

        $sorts = [
            'number' => 'phonenumber', 'company' => 'company_name', 'provider' => 'provider_name', 'assigned' => 'assigned_at',
            'assign_30' => 'assign_30', 'total' => 'total_assignments', 'calls' => 'total_calls', 'calls_dur' => 'total_duration', 'created' => 'created_at', 'deleted' => 'deleted_at', 'routed' => 'last_routed_at',
        ];
        $sort = $sorts[$request->input('sort')] ?? 'phonenumber';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';
        if ($sort === 'company_name') {
            // Colonne « Provider · Company » (clé de tri « company » gardée pour les liens) : par provider, puis par company
            $query->addSelect(['company_name' => Company::select('name')->whereColumn('companies.id', 'phonenumbers.company_id'),
                'provider_name' => Provider::select('name')->whereColumn('providers.id', 'phonenumbers.provider_id')]);
            $query->orderBy('provider_name', $dir)->orderBy('company_name', $dir);
        } elseif ($sort === 'provider_name') {
            $query->addSelect(['provider_name' => Provider::select('name')->whereColumn('providers.id', 'phonenumbers.provider_id')]);
        }
        $query->orderBy($sort, $dir)->orderBy('phonenumber');

        $perPage = in_array((int) $request->input('per_page'), [50, 100, 250, 500, 1000], true) ? (int) $request->input('per_page') : 50;
        $page = $query->paginate($perPage);
        $items = collect($page->items());
        $last = $this->lastLogs($items->pluck('id')->all());

        return response()->json([
            'items' => $items->map(fn (Phonenumber $p) => $this->row($p, $last[$p->id] ?? null)),
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $perPage,
            // Tout le parc actif (sous-titre « 12 numéros sur 526 » quand un filtre est actif)
            'parc' => Phonenumber::count(),
        ]);
    }

    /** Bloc « À corriger » : les numéros dont le routage est à corriger, avec leur dernier routage. */
    public function issues(): JsonResponse
    {
        $list = Phonenumber::query()->where(fn ($q) => Phonenumber::issueConstraint($q))
            ->with(['company:id,name', 'provider:id,name,driver', 'source:id,name'])->get();
        $last = $this->lastLogs($list->pluck('id')->all());

        return response()->json([
            'items' => $list->map(fn (Phonenumber $p) => $this->row($p, $last[$p->id] ?? null))
                ->sortBy(fn ($r) => $r['issue']['since'] ?? '')->values(),
            'checked_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * Bloc « Affichés maintenant » (relu toutes les 7 s) : les numéros attribués dont la fin réelle est à venir (même règle que
     * « Affichés » de Répartition), fin d'affichage la plus proche d'abord, avec les appels reçus depuis le début de l'assignation
     * (hors tests, rapprochés par le numéro appelé, N2) et ceux en cours (règle d'Appels : durée totale pas encore écrite, appel
     * commencé il y a moins de 30 min). phonenumbers n'a pas d'index sur real_expires_at, mais la table est petite (un peu plus
     * de 1 000 lignes, suppressions comprises) ; les appels sont lus par l'index calls.called_at, sur la seule durée des
     * assignations en cours.
     */
    public function live(): JsonResponse
    {
        $now = now();
        $list = Phonenumber::query()->whereNotNull('assigned_at')->where('real_expires_at', '>', $now)
            ->with(['company:id,name,color', 'provider:id,name,driver,color', 'source:id,name'])
            ->orderBy('display_expires_at')->orderBy('phonenumber')->get();
        $calls = $list->isEmpty() ? collect() : DB::table('calls')
            ->join('phonenumbers as p', 'p.phonenumber', '=', 'calls.called')
            ->whereIn('p.id', $list->pluck('id'))
            ->whereBetween('calls.called_at', [$list->min('assigned_at'), $now])
            ->whereColumn('calls.called_at', '>=', 'p.assigned_at')
            ->where('calls.is_test', 0)
            ->groupBy('p.id')
            ->selectRaw('p.id, count(*) as n, max(calls.called_at) as last_at')
            ->selectRaw('sum(coalesce(calls.total_duration, 0) = 0 and calls.called_at >= ?) as ongoing', [$now->copy()->subMinutes(30)->utc()->format('Y-m-d H:i:s')])
            ->get()->keyBy('id');
        $iso = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d, 'UTC')->format(DATE_ATOM) : null;

        return response()->json([
            'items' => $list->map(function (Phonenumber $p) use ($calls, $iso) {
                $issue = $p->issue();
                $c = $calls[$p->id] ?? null;

                return [
                    'id' => $p->id,
                    'number' => $p->phonenumber,
                    'source' => $p->source?->name,
                    'company' => $p->company ? ['name' => $p->company->name, 'color' => $p->company->color] : null,
                    'provider' => $p->provider ? ['name' => $p->provider->name, 'color' => $p->provider->color] : null,
                    'platform' => $p->platformState(),
                    'expected' => $p->expectedPlatform(),
                    'issue' => $issue ? [...$issue, 'since' => $iso($issue['since']), 'cause' => RoutingLogController::cause($issue['message'] ?? null)] : null,
                    'assigned_at' => $iso($p->assigned_at),
                    'display_end' => $iso($p->display_expires_at),
                    'real_end' => $iso($p->real_expires_at),
                    'will_be_deleted' => (bool) $p->will_be_deleted,
                    'calls' => (int) ($c->n ?? 0),
                    'ongoing' => (int) ($c->ongoing ?? 0),
                    'last_call' => $iso($c->last_at ?? null),
                ];
            })->values(),
            'at' => $now->toIso8601String(),
        ]);
    }

    /** Pastille du menu : même règle que le bloc « À corriger ». */
    public function hasInvalidRouting(): JsonResponse
    {
        $count = Phonenumber::query()->where(fn ($q) => Phonenumber::issueConstraint($q))->count();

        return response()->json(['has_invalid_routing' => $count > 0, 'count' => $count]);
    }

    /**
     * Répartition du parc par couple company-provider (numéros actifs) : affichés maintenant, source dédiée,
     * et sur 30 jours : assignations, maximum de numéros affichés en même temps, numéros sans aucune assignation,
     * appels et numéros sans appel.
     */
    public function breakdown(): JsonResponse
    {
        self::captureNow();
        $since = now()->subDays(30);
        $pairs = Phonenumber::query()
            ->selectRaw('company_id, provider_id, count(*) as numbers')
            ->selectRaw('sum(assigned_at is not null and (real_expires_at is null or real_expires_at > ?)) as displayed', [now()])
            ->selectRaw('sum(only_source_id is not null) as dedicated')
            ->selectRaw('sum(not exists (select 1 from assignment_history a where a.phonenumber_id = phonenumbers.id and a.start_at >= ?)) as idle', [$since])
            ->groupBy('company_id', 'provider_id')->get();

        // Assignations des 30 jours (numéros supprimés compris : ils ont été affichés) et maximum simultané par couple.
        // Une assignation sans fin (end_at nul : 20 lignes jamais fermées, la plus vieille du 05/03) ne compte comme en cours
        // que si son numéro est encore affiché à cette source (même règle que « Affichés maintenant ») ; sinon elle est ignorée.
        $shownNow = Phonenumber::whereNotNull('assigned_at')->where('real_expires_at', '>', now())->pluck('source_id', 'id');
        $rows = AssignmentHistory::query()->where(fn ($q) => $q->where('start_at', '>=', $since)->orWhere('end_at', '>=', $since)->orWhereNull('end_at'))
            ->where('start_at', '<=', now())
            ->get(['phonenumber_id', 'source_id', 'company_id', 'provider_id', 'start_at', 'end_at']);
        $assign = [];
        $events = [];
        foreach ($rows as $a) {
            $k = "{$a->company_id}-{$a->provider_id}";
            if ($a->start_at >= $since) {
                $assign[$k] = ($assign[$k] ?? 0) + 1;
            }
            if ($a->end_at === null && ($shownNow[$a->phonenumber_id] ?? null) !== $a->source_id) {
                continue;
            }
            $start = max($a->start_at->getTimestamp(), $since->getTimestamp());
            $end = $a->end_at ? min($a->end_at->getTimestamp(), now()->getTimestamp()) : now()->getTimestamp();
            if ($end > $start) {
                $events[$k][] = [$start, 1];
                $events[$k][] = [$end, -1];
            }
        }
        // Tout le parc : même balayage sur l'ensemble des couples (ligne Total)
        $events['all'] = array_merge(...array_values($events ?: [[]]));
        $peak = [];
        foreach ($events as $k => $ev) {
            // Fins avant débuts à la même seconde : un numéro rendu et repris aussitôt ne compte pas deux fois
            usort($ev, fn ($a, $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);
            $cur = $max = 0;
            foreach ($ev as [, $d]) {
                $cur += $d;
                $max = max($max, $cur);
            }
            $peak[$k] = $max;
        }

        // Appels des 30 jours (hors tests), rapprochés par le numéro appelé (calls.called = phonenumbers.phonenumber, N2) :
        // les numéros actifs seulement (un numéro en double, supprimé et vivant, compte pour le vivant)
        $calls = DB::table('calls')->join('phonenumbers as p', fn ($j) => $j->on('p.phonenumber', '=', 'calls.called')->whereNull('p.deleted_at'))
            ->where('calls.called_at', '>=', $since)->where('calls.is_test', 0)
            ->groupBy('p.company_id', 'p.provider_id')
            ->selectRaw('p.company_id, p.provider_id, count(*) as calls, count(distinct p.id) as used')
            ->get()->keyBy(fn ($r) => "{$r->company_id}-{$r->provider_id}");

        $names = fn ($m) => $m::pluck('name', 'id');
        [$companies, $providers] = [$names(Company::class), $names(Provider::class)];

        $list = $pairs->map(function ($p) use ($assign, $peak, $calls, $companies, $providers) {
            $k = "{$p->company_id}-{$p->provider_id}";

            return [
                'company_id' => $p->company_id, 'provider_id' => $p->provider_id,
                'company' => $companies[$p->company_id] ?? null, 'provider' => $providers[$p->provider_id] ?? null,
                'numbers' => (int) $p->numbers, 'displayed' => (int) $p->displayed, 'dedicated' => (int) $p->dedicated, 'idle' => (int) $p->idle,
                'assign' => $assign[$k] ?? 0,
                'peak' => $peak[$k] ?? 0,
                'calls' => (int) ($calls[$k]->calls ?? 0),
                'no_call' => (int) $p->numbers - (int) ($calls[$k]->used ?? 0),
            ];
        })->sortByDesc('numbers')->values();

        return response()->json(['rows' => $list, 'peak_all' => $peak['all'] ?? 0]);
    }

    /** Fiche d'un numéro (supprimé compris) : faits, dernières assignations, derniers routages. */
    public function sheet(int $id): JsonResponse
    {
        $p = Phonenumber::withTrashed()->with(['company:id,name', 'provider:id,name,driver', 'onlySource:id,name', 'source:id,name'])
            ->withCount(['assignments as assign_30' => fn ($q) => $q->where('start_at', '>=', now()->subDays(30))])->find($id);
        if (! $p) {
            return response()->json(['message' => 'Ce numéro n\'existe pas.'], 404);
        }
        // Lignes identiques dans la même minute, celle qui s'affiche (même motif, résultat, plateforme : réactivations en rafale,
        // question 20 à voxnode118) : une seule ligne « ×6 » ; les 10 derniers routages après regroupement
        $logs = RoutingLog::where('phonenumber_id', $id)->orderByDesc('id')->limit(200)->with('source:id,name')->get();
        $routings = [];
        foreach ($logs as $l) {
            $item = RoutingLogController::item($l);
            $prev = $routings ? $routings[count($routings) - 1] : null;
            $sig = fn ($x) => [substr((string) $x['at'], 0, 16), $x['reason'], $x['ok'], $x['endpoint'], $x['message']];
            if ($prev && $sig($prev) === $sig($item)) {
                $routings[count($routings) - 1]['repeat']++;

                continue;
            }
            if (count($routings) === 10) {
                break;
            }
            $routings[] = [...$item, 'repeat' => 1];
        }

        return response()->json([
            ...$this->row($p, $logs->first()),
            'endpoint' => $p->current_endpoint,
            'target' => $p->target,
            'assignments' => AssignmentHistory::where('phonenumber_id', $id)->orderByDesc('start_at')->limit(10)->with('source:id,name')->get()
                ->map(fn ($a) => ['start' => $a->start_at?->toIso8601String(), 'end' => $a->end_at?->toIso8601String(), 'source' => $a->source?->name,
                    'platform' => RoutingLogController::platform($a->endpoint), 'endpoint' => $a->endpoint,
                    // en cours : fin réelle à venir, ou sans fin et numéro encore affiché à cette source (sinon : fin inconnue)
                    'ongoing' => ($a->end_at && $a->end_at->isFuture()) || (! $a->end_at && $p->assigned_at && $p->real_expires_at?->isFuture() && $p->source_id === $a->source_id)]),
            'routings' => $routings,
        ]);
    }

    // ─── Actions (sur des identifiants, ou sur tous les numéros d'un filtre) ────

    /** Numéros visés : « ids » (liste) ou « filter » (mêmes clés que la liste, état compris). */
    private function targets(Request $request): Builder
    {
        $request->validate(['ids' => 'array', 'ids.*' => 'integer', 'filter' => 'array']);
        if ($request->has('filter')) {
            return Phonenumber::query()->filter($request->input('filter'));
        }

        return Phonenumber::withTrashed()->whereIn('id', $request->input('ids', []));
    }

    public function manualRoute(Request $request): JsonResponse
    {
        $ids = $this->targets($request)->whereNull('deleted_at')->pluck('id');
        foreach ($ids as $id) {
            DashboardRoutePhoneNumber::dispatch($id);
        }

        return response()->json(['count' => $ids->count(), 'ids' => $ids, 'at' => now()->toIso8601String()]);
    }

    /** Numéro libre : supprimé tout de suite. Numéro affiché : marqué, il part à la fin de son affichage. */
    public function bulkDelete(Request $request): JsonResponse
    {
        $list = $this->targets($request)->whereNull('deleted_at')->get();
        $marked = 0;
        $deleted = 0;
        foreach ($list as $p) {
            if ($p->assigned_at !== null) {
                $p->update(['will_be_deleted' => true]);
                $marked++;
            } else {
                $p->delete();
                $deleted++;
            }
        }

        return response()->json(['marked' => $marked, 'deleted' => $deleted]);
    }

    public function bulkRestore(Request $request): JsonResponse
    {
        // Numéros relevés avant la restauration : un filtre recalculé après ne viserait plus les mêmes (« Router ces numéros »)
        $ids = $this->targets($request)->whereNotNull('deleted_at')->pluck('id');
        $count = $ids->isEmpty() ? 0 : Phonenumber::onlyTrashed()->whereIn('id', $ids)->restore();

        return response()->json(['count' => $count, 'ids' => $ids]);
    }

    /** Company, provider, source dédiée d'un ou plusieurs numéros (seuls les champs envoyés changent). */
    public function bulkUpdate(Request $request): JsonResponse
    {
        $v = $request->validate([
            'updates' => 'required|array',
            'updates.company_id' => 'sometimes|exists:companies,id',
            'updates.provider_id' => 'sometimes|exists:providers,id',
            'updates.only_source_id' => 'sometimes|nullable|exists:sources,id',
        ]);
        // Numéros relevés avant la modification : un filtre recalculé après ne viserait plus les mêmes (« Router ces numéros »)
        $ids = $this->targets($request)->pluck('id');
        $count = $ids->isEmpty() ? 0 : Phonenumber::withTrashed()->whereIn('id', $ids)->update($v['updates']);

        return response()->json(['count' => $count, 'ids' => $ids]);
    }

    public function cancelDeletion(Request $request): JsonResponse
    {
        $request->validate(['id' => 'required|integer']);
        Phonenumber::findOrFail($request->input('id'))->update(['will_be_deleted' => false]);

        return response()->json(['ok' => true]);
    }

    public function forceDelete(Request $request): JsonResponse
    {
        $request->validate(['id' => 'required|integer']);
        $p = Phonenumber::findOrFail($request->input('id'));
        $p->will_be_deleted = false;
        $p->save();
        $p->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Ajout d'une liste de numéros (08… ou +33…, espaces et points acceptés). Avec « check », rien n'est créé :
     * la réponse dit, ligne par ligne, ce qui serait ajouté, ce qui est déjà dans le parc, ce qui est illisible.
     * Avec « reactivate », un numéro dont toutes les lignes sont supprimées est remis dans le parc :
     *  - même company ET même provider que le formulaire : sa dernière ligne supprimée (une seule, pour garder son historique
     *    sans créer deux lignes actives) est restaurée, libérée, puis routée ;
     *  - company ou provider différent : une ligne neuve est créée comme un numéro neuf ; l'ancienne reste supprimée, rattachée à
     *    son ancienne company. Plusieurs écrans rattachent les appels à la company ACTUELLE du numéro (Dashboard, Appels) : restaurer
     *    l'ancienne ligne sous une autre company y ferait passer ses anciens appels (demande du propriétaire, 15/12).
     * sip_registered n'est pas touché à la restauration (voxnode118 le pose après la réinscription chez Voxnode) ; une ligne
     * recréée part à 0, comme toute création.
     */
    public function bulkImport(Request $request): JsonResponse
    {
        $v = $request->validate([
            'lines' => 'required|array|max:5000',
            'lines.*' => 'nullable|string|max:100',
            'check' => 'boolean',
            'company_id' => 'required_unless:check,true|nullable|exists:companies,id',
            'provider_id' => 'required_unless:check,true|nullable|exists:providers,id',
            'only_source_id' => 'nullable|exists:sources,id',
            'reactivate' => 'boolean',
        ]);
        $numbers = [];
        $unreadable = [];
        $duplicates = [];
        foreach ($v['lines'] as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            $n = FrNumber::normalizeFr($line);
            if ($n && isset($numbers[$n])) {
                $duplicates[] = $n;
            }
            $n ? $numbers[$n] = true : $unreadable[] = $line;
        }
        $numbers = array_keys($numbers);
        $companyId = isset($v['company_id']) ? (int) $v['company_id'] : null;
        $providerId = isset($v['provider_id']) ? (int) $v['provider_id'] : null;
        // Un numéro présent deux fois (supprimé puis remis dans le parc, N2) : une seule ligne, « déjà dans le parc »
        // Avec sa company, son provider et sa fiche (le numéro actif, sinon le dernier supprimé) : une erreur d'import se voit (revue O9)
        // Numéro sans ligne active : « restore » si sa dernière ligne a la company et le provider du formulaire, sinon « recreate »
        // (null tant que le formulaire n'a pas les deux, en vérification)
        $existing = Phonenumber::withTrashed()->with(['company:id,name', 'provider:id,name'])->whereIn('phonenumber', $numbers)
            ->get(['id', 'phonenumber', 'deleted_at', 'company_id', 'provider_id'])
            ->groupBy('phonenumber')
            ->map(function ($g, $n) use ($companyId, $providerId) {
                $p = $g->firstWhere('deleted_at', null) ?? $g->sortByDesc('deleted_at')->first();
                $deleted = $p->deleted_at !== null;
                $same = (int) $p->company_id === $companyId && (int) $p->provider_id === $providerId;

                return ['number' => $n, 'deleted' => $deleted, 'id' => $p->id, 'company' => $p->company?->name, 'provider' => $p->provider?->name,
                    'action' => ! $deleted || ! $companyId || ! $providerId ? null : ($same ? 'restore' : 'recreate')];
            })->values();
        $new = array_values(array_diff($numbers, $existing->pluck('number')->all()));
        $restorable = $existing->where('action', 'restore');
        $recreatable = $existing->where('action', 'recreate');

        if ($request->boolean('check')) {
            return response()->json(['new' => $new, 'existing' => $existing, 'deleted' => $existing->where('deleted', true)->count(),
                'restorable' => $restorable->count(), 'recreatable' => $recreatable->count(), 'unreadable' => $unreadable, 'duplicates' => $duplicates]);
        }
        $reactivate = $request->boolean('reactivate');
        $restore = $reactivate ? $restorable->pluck('id')->values() : collect();
        $recreate = $reactivate ? $recreatable->pluck('number')->values() : collect();
        $set = ['company_id' => $companyId, 'provider_id' => $providerId, 'only_source_id' => $v['only_source_id'] ?? null];
        [$ids, $restored, $recreated] = DB::transaction(function () use ($new, $restore, $recreate, $set) {
            // Création, numéro neuf ou recréé : le même code (sip_registered à 0 par défaut, comme toute création)
            $create = fn ($n) => Phonenumber::create(['phonenumber' => $n, ...$set])->id;
            $ids = collect($new)->map($create);
            $recreated = $recreate->map($create);
            $restored = Phonenumber::onlyTrashed()->whereIn('id', $restore)->get()->each(function ($p) use ($set) {
                $p->restore();
                // La ligne repart libre : mêmes champs que voxnode118 remet à null en libérant un numéro (UnassignPhoneNumber.php,
                // l.103-109) ; last_assigned_at et les compteurs (total_calls, total_duration) restent, c'est l'historique gardé
                // forceFill : « target » n'est pas dans $fillable, un update() l'ignorerait sans rien dire
                $p->forceFill([...$set, 'will_be_deleted' => false,
                    'source_id' => null, 'target' => null, 'assigned_at' => null, 'display_expires_at' => null, 'real_expires_at' => null])->save();
            })->pluck('id');

            return [$ids, $restored, $recreated];
        });
        foreach ($ids->concat($restored)->concat($recreated) as $id) {
            DashboardRoutePhoneNumber::dispatch($id);
        }

        return response()->json(['created' => $ids->count(), 'ids' => $ids, 'restored' => $restored->count(), 'restored_ids' => $restored,
            'recreated' => $recreated->count(), 'recreated_ids' => $recreated,
            'existing' => $existing->count() - $restored->count() - $recreated->count(), 'unreadable' => count($unreadable)]);
    }

    // ─── Outils ──────────────────────────────────────────────────────────────

    /** Dernier routage de chaque numéro donné (une requête). */
    private function lastLogs(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $maxIds = RoutingLog::whereIn('phonenumber_id', $ids)->groupBy('phonenumber_id')->selectRaw('max(id) as id')->pluck('id');

        return RoutingLog::whereIn('id', $maxIds)->get()->keyBy('phonenumber_id')->all();
    }

    private function row(Phonenumber $p, ?RoutingLog $last): array
    {
        $iso = fn (?\DateTimeInterface $d) => $d?->format(DATE_ATOM);
        $issue = $p->issue();
        // Affiché : attribué et fin réelle à venir (assigned_at peut rester rempli après la fin, sans retour sur la ligne libre)
        $shown = $p->assigned_at !== null && ($p->real_expires_at === null || $p->real_expires_at->isFuture()) && ! $p->trashed();

        return [
            'id' => $p->id,
            'number' => $p->phonenumber,
            'company' => $p->company?->name,
            'provider' => $p->provider?->name,
            'company_id' => $p->company_id,
            'provider_id' => $p->provider_id,
            'dedicated' => $p->onlySource?->name,
            'dedicated_id' => $p->only_source_id,
            'source' => $shown ? $p->source?->name : null,
            'last_source' => $p->source?->name,
            'assigned_at' => $iso($p->assigned_at),
            'display_end' => $iso($p->display_expires_at),
            'real_end' => $iso($p->real_expires_at),
            'platform' => $p->platformState(),
            // Cause lisible du message du provider ; « Numéro inconnu chez le provider » : relancer le routage échouerait encore
            'issue' => $issue ? [...$issue, 'since' => $iso($issue['since']),
                'cause' => RoutingLogController::cause($issue['message'] ?? null),
                'unknown' => trim((string) ($issue['message'] ?? '')) === 'Phonenumber does not exist'] : null,
            'assign_30' => $p->assign_30 ?? null,
            'total_assignments' => $p->total_assignments,
            // Compteurs du numéro (CountCallsToPhoneNumbers, voxnode118), affichés tels quels comme sur l'ancienne page (décision du propriétaire, 01/12)
            'total_calls' => (int) $p->total_calls,
            'total_duration' => (int) $p->total_duration,
            'created_at' => $iso($p->created_at),
            'deleted_at' => $iso($p->deleted_at),
            'will_be_deleted' => (bool) $p->will_be_deleted && ! $p->trashed(),
            'sip_registered' => (bool) $p->sip_registered,
            'last_routed_at' => $iso($p->last_routed_at),
            'last_log' => $last ? RoutingLogController::item($last) : null,
        ];
    }
}
