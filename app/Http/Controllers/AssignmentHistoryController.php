<?php

namespace App\Http\Controllers;

use App\Models\AssignmentHistory;
use App\Models\Phonenumber;
use App\Models\Source;
use App\Support\JournalPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Journal des assignations (un numéro affiché à une source, de start_at à end_at) : vue « Assignations » de la page Numéros.
 * Un numéro cherché montre tout son historique (période ignorée).
 */
class AssignmentHistoryController extends Controller
{
    private function base(Request $r, bool $withPeriod = true): Builder
    {
        $list = fn ($k) => array_values(array_filter(explode(',', (string) $r->input($k, '')), fn ($v) => $v !== ''));
        $q = AssignmentHistory::query();
        $search = trim((string) $r->input('q', ''));
        if ($r->filled('numero')) {
            $q->where('phonenumber_id', (int) $r->input('numero'));
        } elseif ($search !== '') {
            $frag = Phonenumber::searchFragment($search);
            $q->whereIn('phonenumber_id', Phonenumber::withTrashed()->where('phonenumber', 'like', "%{$frag}%")->select('id'));
        }
        if ($r->input('current') === '1') {
            // Affichages en cours : commencés, fin réelle à venir ; sans fin enregistrée, seulement si le numéro est encore
            // affiché à cette source (20 lignes jamais fermées, depuis mars, ne sont pas « en cours »)
            $q->where('start_at', '<=', now())->where(fn ($q) => $q->where('end_at', '>', now())
                ->orWhere(fn ($q) => $q->whereNull('end_at')->whereExists(fn ($q) => self::shownNow($q))));
        } elseif ($withPeriod && ! $r->filled('numero') && $search === '') {
            $p = JournalPeriod::fromRequest($r);
            $q->where('start_at', '>=', $p->from)->where('start_at', '<', $p->to);
        }
        foreach (['source_id', 'company_id', 'provider_id'] as $k) {
            if ($v = $list($k)) {
                $q->whereIn($k, array_map('intval', $v));
            }
        }

        return $q;
    }

    /** Le numéro de l'assignation est affiché en ce moment à la même source (assignation sans fin encore en cours). */
    private static function shownNow($q)
    {
        return $q->from('phonenumbers as pn')->whereColumn('pn.id', 'assignment_history.phonenumber_id')
            ->whereColumn('pn.source_id', 'assignment_history.source_id')
            ->whereNotNull('pn.assigned_at')->where('pn.real_expires_at', '>', now());
    }

    public function data(Request $r): JsonResponse
    {
        $q = $this->base($r)->select('assignment_history.*')
            ->selectRaw('exists('.AssignmentHistory::query()->toBase()->newQuery()->selectRaw('1')->tap(fn ($q) => self::shownNow($q))->toSql().') as shown_now', [now()])
            ->with(['phonenumber' => fn ($q) => $q->withTrashed()->select('id', 'phonenumber', 'deleted_at'), 'source:id,name', 'company:id,name', 'provider:id,name']);
        $dir = $r->input('dir') === 'asc' ? 'asc' : 'desc';
        $r->input('sort') === 'duration'
            ? $q->orderByRaw('timestampdiff(second, start_at, coalesce(end_at, utc_timestamp())) '.$dir)
            : $q->orderBy('start_at', $dir);
        $perPage = in_array((int) $r->input('per_page'), [50, 100, 250, 500, 1000], true) ? (int) $r->input('per_page') : 50;
        $p = $q->paginate($perPage);

        return response()->json([
            'items' => collect($p->items())->map(fn ($a) => [
                'id' => $a->id,
                'number_id' => $a->phonenumber_id,
                'number' => $a->phonenumber?->phonenumber,
                'deleted' => $a->phonenumber?->deleted_at !== null,
                'deleted_at' => $a->phonenumber?->deleted_at?->toIso8601String(),
                'source' => $a->source?->name,
                'company' => $a->company?->name,
                'provider' => $a->provider?->name,
                'start' => $a->start_at?->toIso8601String(),
                'end' => $a->end_at?->toIso8601String(),
                // en cours : fin réelle à venir, ou sans fin et numéro encore affiché ; sans fin sinon : fin inconnue
                'ongoing' => ($a->end_at && $a->end_at->isFuture()) || (! $a->end_at && $a->shown_now),
                'endpoint' => $a->endpoint,
                'platform' => RoutingLogController::platform($a->endpoint),
            ]),
            'total' => $p->total(), 'page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'per_page' => $perPage,
        ]);
    }

    /**
     * Synthèse par source sur la période : assignations, numéros distincts, durée moyenne (affichages finis),
     * et assignations de la période comparée (J-7, S-1, mois précédent à jour égal). Le filtre Source ne s'applique pas.
     */
    public function summary(Request $r): JsonResponse
    {
        $p = JournalPeriod::fromRequest($r);
        $read = fn ($from, $to) => $this->base($r->merge(['source_id' => null]), false)
            ->where('start_at', '>=', $from)->where('start_at', '<', $to)
            ->get(['source_id', 'phonenumber_id', 'start_at', 'end_at']);
        $cur = $read($p->from, $p->to);
        $prev = $read($p->cmpFrom, $p->cmpTo)->countBy('source_id');
        $names = Source::pluck('name', 'id');
        // Moyenne des durées telles que le journal les affiche (minutes entières de fin moins minutes entières de début),
        // arrondie à la minute : une liste de « 1 h 11 » donne une moyenne de 1 h 11 (en secondes, pour span())
        $avg = function ($rows) {
            $d = $rows->filter(fn ($a) => $a->end_at && $a->end_at <= now())
                ->map(fn ($a) => intdiv($a->end_at->getTimestamp(), 60) - intdiv($a->start_at->getTimestamp(), 60));

            return $d->count() ? (int) round($d->avg()) * 60 : null;
        };
        $groups = $cur->groupBy('source_id');
        // Les sources de la période comparée restent visibles à 0 (une baisse à zéro se voit)
        foreach ($prev->keys() as $sid) {
            $groups[$sid] ??= collect();
        }
        $rows = $groups->map(fn ($g, $sid) => [
            'source_id' => $sid ?: null,
            'source' => $names[$sid] ?? 'Sans source',
            'n' => $g->count(),
            'numbers' => $g->pluck('phonenumber_id')->unique()->count(),
            'avg' => $avg($g),
            'prev_n' => $prev[$sid] ?? 0,
        ])->sortByDesc('n')->values();

        return response()->json([
            'rows' => $rows,
            'total' => ['n' => $cur->count(), 'numbers' => $cur->pluck('phonenumber_id')->unique()->count(), 'avg' => $avg($cur), 'prev_n' => $prev->sum()],
            'cmp' => ['from' => $p->cmpFrom->toIso8601String(), 'to' => $p->cmpTo->toIso8601String()],
        ]);
    }
}
