<?php

namespace App\Http\Controllers;

use App\Models\Phonenumber;
use App\Models\Provider;
use App\Models\RoutingLog;
use App\Support\JournalPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Journal de routage : vue « Routage » de la page Numéros. Un numéro cherché montre tout son historique (période ignorée).
 */
class RoutingLogController extends Controller
{
    private const ERROR = ['error', 'failed', 'failure'];

    /** Essais d'un job de routage au plus (N4) : après le 5e échec, le job abandonne et le numéro est repris tout seul. */
    public const MAX_ATTEMPTS = 5;

    /** Ancienne adresse /routing-logs/{id} : la vue Routage, fenêtre du routage ouverte. */
    public function redirectShow(int $id)
    {
        return redirect("/phonenumbers?vue=routage&routage={$id}");
    }

    /** Message d'échec ramené à sa cause (les millisecondes varient d'un message à l'autre), pour regrouper et lire. */
    public static function cause(?string $m): ?string
    {
        if ($m === null || $m === '') {
            return null;
        }
        if (preg_match('/cURL error 28/', $m)) {
            return 'Pas de réponse en 10 s';
        }
        // Connexion à l'API du provider impossible (api-routage.tel-on.fr pour TelOn, une adresse IP pour EvenMedia) : sans
        // l'adresse, que personne ne reconnaît ; elle reste dans le message d'origine (infobulle)
        if (preg_match('/cURL error 7: Failed to connect|connect EHOSTUNREACH/', $m)) {
            return 'Connexion impossible au provider';
        }
        // Réponses des providers (sens donné par voxnode118, plan.md N4) ; le texte d'origine reste en infobulle
        $known = [
            'Unknown error' => 'Réponse illisible du provider',
            'Phonenumber does not exist' => 'Numéro inconnu chez le provider',
            'Partner does not exist' => 'Partenaire inconnu chez le provider',
        ];
        if (isset($known[trim($m)])) {
            return $known[trim($m)];
        }

        return mb_strimwidth($m, 0, 90, '…');
    }

    public static function item(RoutingLog $l): array
    {
        $err = in_array(strtolower((string) $l->status), self::ERROR, true);

        return [
            'id' => $l->id,
            'at' => $l->created_at?->toIso8601String(),
            'reason' => $l->reason,
            'ok' => ! $err,
            'message' => $err ? $l->message : null,
            'cause' => $err ? self::cause($l->message) : null,
            'endpoint' => $l->endpoint,
            'platform' => self::platform($l->endpoint),
            'duration_ms' => $l->duration_ms,
            'attempt' => $l->attempt,
            'source' => $l->relationLoaded('source') ? $l->source?->name : null,
        ];
    }

    public static function platform(?string $endpoint): string
    {
        $e = config('services.sip_endpoints');

        return match ($endpoint) {
            null, '' => 'unknown',
            $e['selfhosted'] => 'selfhosted',
            $e['voxnode'] => 'voxnode',
            $e['free'] => 'free',
            default => 'other',
        };
    }

    private function base(Request $r, bool $withPeriod = true): Builder
    {
        $list = fn ($k) => array_values(array_filter(explode(',', (string) $r->input($k, '')), fn ($v) => $v !== ''));
        $q = RoutingLog::query();
        $search = trim((string) $r->input('q', ''));
        $number = $search !== '' && preg_match('/^[\d\s.+()-]+$/', $search);
        if ($r->filled('numero')) {
            $q->where('phonenumber_id', (int) $r->input('numero'));
        } elseif ($number) {
            $frag = Phonenumber::searchFragment($search);
            $q->whereIn('phonenumber_id', Phonenumber::withTrashed()->where('phonenumber', 'like', "%{$frag}%")->select('id'));
        } elseif ($search !== '') {
            $q->where(fn ($q) => $q->where('job_id', 'like', "%{$search}%")->orWhere('message', 'like', "%{$search}%"));
        }
        // Un numéro précis : tout son historique ; sinon la période choisie
        if ($withPeriod && ! $r->filled('numero') && ! $number) {
            $p = JournalPeriod::fromRequest($r);
            $q->where('created_at', '>=', $p->from)->where('created_at', '<', $p->to);
        }
        foreach (['source_id', 'company_id', 'provider_id'] as $k) {
            if ($v = $list($k)) {
                $q->whereIn($k, array_map('intval', $v));
            }
        }
        if ($v = $list('reason')) {
            $q->whereIn('reason', $v);
        }
        match ($r->input('result')) {
            'ok' => $q->whereNotIn('status', self::ERROR),
            'error' => $q->whereIn('status', self::ERROR),
            // Échec définitif : l'essai en échec après lequel le job abandonne (5e essai, ou forçage sans nouvel essai)
            'final' => $q->whereIn('status', self::ERROR)->where(fn ($q) => $q->whereNull('attempt')->orWhere('attempt', '>=', self::MAX_ATTEMPTS)),
            default => null,
        };

        return $q;
    }

    public function data(Request $r): JsonResponse
    {
        $q = $this->base($r)->with(['phonenumber' => fn ($q) => $q->withTrashed()->select('id', 'phonenumber', 'deleted_at'), 'source:id,name', 'company:id,name', 'provider:id,name']);
        if ($r->filled('cause') && $r->input('result') !== 'final') {
            // Une cause regroupée (« Pas de réponse en 10 s ») : filtrée après lecture, sur les échecs seulement
            $q->whereIn('status', self::ERROR);
        }
        $q->orderBy($r->input('sort') === 'duration' ? 'duration_ms' : 'id', $r->input('dir') === 'asc' ? 'asc' : 'desc');
        if ($r->filled('cause')) {
            $all = $q->get()->filter(fn ($l) => self::cause($l->message) === $r->input('cause'))->values();
            $perPage = 50;
            $page = max(1, (int) $r->input('page', 1));

            return response()->json([
                'items' => $all->slice(($page - 1) * $perPage, $perPage)->map(fn ($l) => $this->listItem($l))->values(),
                'total' => $all->count(), 'page' => $page, 'last_page' => max(1, (int) ceil($all->count() / $perPage)), 'per_page' => $perPage,
                'retries' => $all->filter(fn ($l) => $l->attempt >= 2)->count(),
            ]);
        }
        $perPage = in_array((int) $r->input('per_page'), [50, 100, 250, 500, 1000], true) ? (int) $r->input('per_page') : 50;
        // Nouveaux essais (attempt ≥ 2) parmi les lignes : le journal compte des essais, la synthèse des routages (premiers essais)
        $retries = (clone $q)->reorder()->where('attempt', '>=', 2)->count();
        $p = $q->paginate($perPage);

        return response()->json([
            'items' => collect($p->items())->map(fn ($l) => $this->listItem($l)),
            'total' => $p->total(), 'page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'per_page' => $perPage,
            'retries' => $retries,
        ]);
    }

    private function listItem(RoutingLog $l): array
    {
        return [
            ...self::item($l),
            'number_id' => $l->phonenumber_id,
            'number' => $l->phonenumber?->phonenumber,
            'deleted' => $l->phonenumber?->deleted_at !== null,
            'deleted_at' => $l->phonenumber?->deleted_at?->toIso8601String(),
            'company' => $l->company?->name,
            'provider' => $l->provider?->name,
            'job' => $l->job_id,
        ];
    }

    /**
     * Synthèse de la période par provider ; même calcul sur la période comparée (J-7, S-1, mois précédent à jour égal).
     * Les filtres de la liste s'appliquent, sauf Provider et Résultat. Un job réessaie un routage en échec jusqu'à 5 fois
     * (attempt = compteur d'essais, N4) : chaque essai est une ligne du journal. Donc :
     *   n     : routages = premiers essais (attempt 1, ou nul pour un forçage, qui n'est pas réessayé) ;
     *   e     : échecs = routages abandonnés (essai en échec avec attempt ≥ 5 ou nul) ; causes : celle de ce dernier essai ;
     *   tries : essais en échec, nouveaux essais compris (l'ancien chiffre « Échecs »).
     */
    public function summary(Request $r): JsonResponse
    {
        $p = JournalPeriod::fromRequest($r);
        $err = "status in ('".implode("','", self::ERROR)."')";
        $final = "({$err} and (attempt is null or attempt >= ".self::MAX_ATTEMPTS.'))';
        $base = fn ($from, $to) => $this->base($r->merge(['provider_id' => null, 'result' => null]), false)
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)->toBase();
        // Lu en base, groupé : par provider, puis les messages des échecs définitifs (regroupés en causes ici)
        $count = function ($from, $to) use ($base, $err, $final) {
            $out = [];
            $add = function ($k, $x) use (&$out) {
                $out[$k] ??= ['n' => 0, 'e' => 0, 'tries' => 0, 'last' => null];
                $out[$k]['n'] += (int) $x->n;
                $out[$k]['e'] += (int) $x->e;
                $out[$k]['tries'] += (int) $x->tries;
                $out[$k]['last'] = max($out[$k]['last'] ?? '', (string) $x->last) ?: null;
            };
            $groups = $base($from, $to)->groupBy('provider_id')
                ->selectRaw("provider_id, sum(attempt is null or attempt <= 1) as n, sum({$final}) as e, sum({$err}) as tries, max(case when {$final} then created_at end) as last")->get();
            foreach ($groups as $x) {
                $add($x->provider_id ?? 0, $x);
                $add('all', $x);
            }
            $out['all'] ??= ['n' => 0, 'e' => 0, 'tries' => 0, 'last' => null];
            foreach ($base($from, $to)->whereRaw($final)->groupBy('provider_id', 'message')->selectRaw('provider_id, message, count(*) as n, max(created_at) as last')->get() as $x) {
                $c = self::cause($x->message) ?? 'Sans message';
                $k = $x->provider_id ?? 0;
                $out[$k]['causes'][$c]['n'] = ($out[$k]['causes'][$c]['n'] ?? 0) + (int) $x->n;
                $out[$k]['causes'][$c]['last'] = max($out[$k]['causes'][$c]['last'] ?? '', (string) $x->last);
            }
            // Heures lues en base (UTC) → ISO
            $iso = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v, 'UTC')->toIso8601String() : null;
            foreach ($out as $k => $v) {
                $out[$k]['last'] = $iso($v['last']);
                foreach ($v['causes'] ?? [] as $cc => $x) {
                    $out[$k]['causes'][$cc]['last'] = $iso($x['last']);
                }
            }

            return $out;
        };
        $c = $count($p->from, $p->to);
        $pv = $count($p->cmpFrom, $p->cmpTo);
        $names = Provider::pluck('name', 'id');
        foreach (array_keys($pv) as $k) {
            $c[$k] ??= ['n' => 0, 'e' => 0, 'tries' => 0, 'last' => null];
        }
        $item = fn ($v, $k) => [
            'n' => $v['n'], 'e' => $v['e'], 'tries' => $v['tries'], 'last' => $v['last'],
            'prev_n' => $pv[$k]['n'] ?? 0, 'prev_e' => $pv[$k]['e'] ?? 0, 'prev_tries' => $pv[$k]['tries'] ?? 0,
        ];
        $rows = collect($c)->except('all')->map(fn ($v, $k) => [
            'provider_id' => $k ?: null,
            'provider' => $names[$k] ?? 'Sans provider',
            ...$item($v, $k),
            'causes' => collect($v['causes'] ?? [])->map(fn ($x, $cause) => [
                'cause' => $cause, 'n' => $x['n'], 'last' => $x['last'], 'prev_n' => $pv[$k]['causes'][$cause]['n'] ?? 0,
            ])->sortByDesc('n')->values(),
        ])->sortByDesc('n')->values();

        return response()->json([
            'rows' => $rows,
            'total' => $item($c['all'], 'all'),
            'cmp' => ['from' => $p->cmpFrom->toIso8601String(), 'to' => $p->cmpTo->toIso8601String()],
        ]);
    }

    /** Détail d'un routage : faits, données envoyées et reçues (jetons masqués). */
    public function show(int $id): JsonResponse
    {
        $l = RoutingLog::with(['phonenumber' => fn ($q) => $q->withTrashed(), 'source:id,name', 'company:id,name', 'provider:id,name'])->find($id);
        if (! $l) {
            return response()->json(['message' => 'Ce routage n\'existe pas.'], 404);
        }

        return response()->json([
            ...$this->listItem($l),
            'request' => self::mask($l->request_data),
            'response' => self::mask($l->response_data),
        ]);
    }

    /** Jetons, mots de passe et clés remplacés par « •••• » (ils sont stockés en clair dans routing_logs). */
    public static function mask($data)
    {
        if (! is_array($data)) {
            return $data;
        }
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = self::mask($v);
            } elseif (is_string($k) && preg_match('/token|password|secret|api_?key|authorization/i', $k)) {
                $data[$k] = '••••';
            }
        }

        return $data;
    }

    /** Erreurs de routage des dernières 24 h (compteur rouge du menu « Routage », tant que le menu n'a pas changé). */
    public function hasErrors(): JsonResponse
    {
        $count = RoutingLog::whereIn('status', self::ERROR)->where('created_at', '>=', now()->subDay())->count();

        return response()->json(['has_errors' => $count > 0, 'count' => $count]);
    }
}
