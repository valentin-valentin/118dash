<?php

namespace App\Http\Controllers;

use App\Models\Call;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Centres : ce que rapporte chaque centre une fois son coût payé, ce qu'il produit par agent, comment se passe un appel,
 * ses agents, jour par jour et heure par heure ; rapport envoyé aux centres et export CSV.
 * Règles (docs/refonte/centres/plan.md, resources/assistant/glossaire.md, section Centres) :
 *   - centre déduit de calls.agent_name (config/callcenters.php : noms exacts, puis préfixe le plus long), jamais callcenter_id ;
 *     Madagascar Remote (dedi005, dedi015) reste dans Madagascar, sauf « à part » (export et rapport) ;
 *   - jours et heures de Paris ; appels de test exclus ;
 *   - agents, journées-agent et jours travaillés comptés sur les appels décrochés (duration_agent > 0) ;
 *   - appels en cours (durée totale pas encore écrite, commencés il y a moins de 30 min) : comptés dans Appels, hors des
 *     moyennes et des parts ; décroché sans durée totale reçue : hors des moyennes d'attente et de durée totale (comme Appels) ;
 *   - conversation et pause : part parlée mesurée sur les seuls appels qui ont les deux valeurs, appliquée au temps avec l'agent ;
 *   - période qui contient aujourd'hui : coupée à maintenant − 45 min (le CA et le reverse d'un appel ne sont calculés
 *     qu'à partir de 45 min après lui, voxnode118 V3), et la période comparée au même jour et à la même heure ; une seule
 *     coupe pour tous les chiffres, pour que chaque rapport (CA par appel, par heure…) porte sur les mêmes appels ;
 *   - ca_wait, rev_wait : appels dont le CA, ou le reverse, n'est pas encore calculé (dits dans la page, jamais estimés ;
 *     un montant incomplet n'est pas comparé) ;
 *   - coût du centre : coût mensuel de la config, au prorata des jours du calendrier sur une partie de mois ;
 *   - reverse = SUM(payout_source), NULL compté 0, comme le Dashboard (Bénéfice = CA − reverse).
 * Toutes les durées renvoyées sont en secondes, les montants en €. La page fait les rapports et les écarts.
 */
class CallcenterController extends Controller
{
    private const TZ = 'Europe/Paris';

    // Score audio sous lequel un appel est dégradé (page Qualité)
    private const DEGRADED = 3.1;

    // Un appel dure au plus 29 min 58 : au-delà, une durée totale à 0 n'est plus un appel en cours (règle d'Appels)
    private const MAX_CALL_MINUTES = 30;

    // Jusqu'à 62 jours, Dans le temps se lit jour par jour ; au-delà, semaine par semaine
    private const MAX_DAYS = 62;

    // Le CA et le reverse d'un appel sont calculés à partir de 45 min après lui (ComputeProviderPayouts, voxnode118 V3) :
    // une période en cours s'arrête là ; fenêtres de calcul du CA (24 h) et du reverse (10 jours)
    private const AMOUNT_DELAY_MINUTES = 45;
    private const PAYOUT_WINDOW_HOURS = 24;
    private const REVERSE_WINDOW_DAYS = 10;

    public function index(Request $request): Response
    {
        $now = $this->now($request);

        return Inertia::render('Centres', [
            'today' => $now->toDateString(),
            // Hors production seulement : un « maintenant » simulé (?now=2026-10-19T17:24), pour relire une journée en cours
            'now' => $this->nowOverride($request),
            'centers' => $this->centerList(false),
            'remote' => $this->remoteAgents(),
        ]);
    }

    /**
     * Page du rapport envoyé aux centres (PDF A4 paysage, créé dans le navigateur). Paramètres validés : un destinataire centre
     * ne reçoit que ses agents.
     */
    public function report(Request $request): Response|RedirectResponse
    {
        $keys = array_keys($this->centerList(false));
        $validator = Validator::make($request->query(), [
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'prev_from' => 'required|date_format:Y-m-d',
            'prev_to' => 'required|date_format:Y-m-d|after_or_equal:prev_from',
            'for' => 'required|in:'.implode(',', [...$keys, 'internal']),
            'mode' => 'required|in:indices,no-amounts,complete',
            'centers' => 'required|string',
            'agents' => 'required|string',
            'split_remote' => 'nullable|boolean',
            'download' => 'nullable|boolean',
        ]);
        // Paramètres manquants ou invalides : retour à Centres (pas de « back », qui boucle quand on arrive par une redirection)
        if ($validator->fails()) {
            $keep = array_filter($request->only(['from', 'to']), fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v));

            return redirect('/callcenters'.($keep ? '?'.http_build_query($keep) : ''));
        }
        $q = $validator->validated();
        $centers = array_values(array_unique(array_filter(explode(',', $q['centers']))));
        abort_if(!$centers || array_diff($centers, $keys), 422, 'Centres inconnus');
        $allowed = $q['for'] === 'internal' ? ['none', 'all', ...$centers] : ['none', $q['for']];
        abort_unless(in_array($q['agents'], $allowed, true), 422, 'Détail des agents non permis pour ce destinataire');
        abort_if($q['for'] !== 'internal' && !in_array($q['for'], $centers, true), 422, 'Le centre destinataire doit être inclus');

        $now = $this->now($request);

        return Inertia::render('CentresReport', [
            'query' => [...$q, 'centers' => $centers, 'split_remote' => $request->boolean('split_remote'), 'download' => $request->boolean('download')],
            'today' => $now->toDateString(),
            'now' => $this->nowOverride($request),
            'centers' => $this->centerList(true),
            'remote' => $this->remoteAgents(),
        ]);
    }

    /**
     * Chiffres de la page (et du rapport) : la période, la période comparée, les agents, jour par jour (et la même suite décalée
     * de 7 jours, pour J-7 et S-1), heure par heure. Une seule lecture de la table des appels (scan()), puis des sommes en PHP.
     */
    public function data(Request $request): JsonResponse
    {
        $this->utcSession();
        $request->validate([
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'prev_from' => 'required|date_format:Y-m-d',
            'prev_to' => 'required|date_format:Y-m-d|after_or_equal:prev_from',
            'split_remote' => 'nullable|boolean',
        ]);
        $split = $request->boolean('split_remote');
        $now = $this->now($request);
        $at = $this->figuresAt($now);
        [$from, $to, $cut] = $this->bounds($request->from, $request->to, $at);
        [$pFrom, $pTo] = $this->range($request->prev_from, $request->prev_to);
        // Période en cours : la période comparée s'arrête au même jour (rang dans la période) et à la même heure
        if ($cut) {
            $pTo = min($pTo, $this->sameMoment($pFrom, $from, $at));
        }
        // Jour par jour comparé à J-7 : la même suite décalée de 7 jours, coupée au même moment
        $sFrom = $from->copy()->tz(self::TZ)->subDays(7)->utc();
        $sTo = $cut ? Carbon::instance($at)->utc()->subDays(7) : $to->copy()->tz(self::TZ)->subDays(7)->utc();

        $rows = $this->scan($split, ['cur' => [$from, $to], 'prev' => [$pFrom, $pTo], 'sh' => [$sFrom, $sTo]], $now, ['date', 'hour', 'agent']);
        $cur = $rows->filter(fn ($r) => $r->w_cur);
        $prev = $rows->filter(fn ($r) => $r->w_prev);

        return response()->json([
            'cut' => $cut,
            'until' => $cut ? Carbon::instance($at)->tz(self::TZ)->format('H:i') : null,
            'today' => Carbon::instance($now)->tz(self::TZ)->toDateString(),
            'cur' => [
                ...$this->summary($cur, $from, $to, $split),
                'agents' => $this->group($cur->filter(fn ($r) => $r->ck), fn ($r) => [$r->agent, $r->ck], ['agent', 'ck']),
                'days' => $this->group($cur->filter(fn ($r) => $r->ck), fn ($r) => [$r->date, $r->ck], ['date', 'ck']),
                'hours' => $this->group($cur->filter(fn ($r) => $r->ck), fn ($r) => [(int) $r->hour, $r->ck], ['hour', 'ck']),
            ],
            'prev' => [
                ...$this->summary($prev, $pFrom, $pTo, $split),
                'hours' => $this->group($prev->filter(fn ($r) => $r->ck), fn ($r) => [(int) $r->hour, $r->ck], ['hour', 'ck']),
            ],
            'shifted' => ['days' => $this->group($rows->filter(fn ($r) => $r->w_sh && $r->ck), fn ($r) => [$r->date, $r->ck], ['date', 'ck'])],
            'prevUntil' => $cut ? $pTo->copy()->tz(self::TZ)->format('Y-m-d H:i') : null,
        ]);
    }

    /**
     * Un agent jour par jour (ou heure par heure en vue Jour), la même suite décalée de 7 jours (J-7), et ses sommes sur la
     * période comparée de la page (rangée Journée ou Total de la fenêtre : une seule base, celle de la page, D5 du tour 3).
     */
    public function agent(Request $request): JsonResponse
    {
        $this->utcSession();
        $request->validate([
            'agent' => 'required|string|max:64',
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'grain' => 'required|in:day,hour',
            'prev_from' => 'required|date_format:Y-m-d',
            'prev_to' => 'required|date_format:Y-m-d|after_or_equal:prev_from',
        ]);
        $now = $this->now($request);
        $at = $this->figuresAt($now);
        [$from, $to, $cut] = $this->bounds($request->from, $request->to, $at);
        [$pFrom, $pTo] = $this->range($request->prev_from, $request->prev_to);
        // Comme data() : période en cours, la période comparée s'arrête au même jour et à la même heure
        if ($cut) {
            $pTo = min($pTo, $this->sameMoment($pFrom, $from, $at));
        }
        $sFrom = $from->copy()->tz(self::TZ)->subDays(7)->utc();
        $sTo = $cut ? Carbon::instance($at)->utc()->subDays(7) : $to->copy()->tz(self::TZ)->subDays(7)->utc();
        $rows = $this->scan(false, ['cur' => [$from, $to], 'sh' => [$sFrom, $sTo], 'prev' => [$pFrom, $pTo]], $now, ['date', 'hour', 'agent'], $request->agent);
        $key = $request->grain === 'hour' ? fn ($r) => [(int) $r->hour] : fn ($r) => [$r->date];

        return response()->json([
            'cur' => $this->group($rows->filter(fn ($r) => $r->w_cur), $key, ['k']),
            'shifted' => $this->group($rows->filter(fn ($r) => $r->w_sh), $key, ['k']),
            'prev' => $this->total($rows->filter(fn ($r) => $r->w_prev)),
            'until' => $cut ? Carbon::instance($at)->tz(self::TZ)->format('H:i') : null,
        ]);
    }

    /**
     * Export CSV complet (centres, agents, jour par jour), montants compris. Une seule table : la colonne « niveau » dit le type
     * de ligne. Colonnes et format inchangés depuis l'ancienne page (un tableur peut en dépendre).
     */
    public function csv(Request $request): StreamedResponse
    {
        $this->utcSession();
        $request->validate([
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'split_remote' => 'nullable|boolean',
        ]);
        $split = $request->boolean('split_remote');
        $now = $this->now($request);
        [$from, $to] = $this->bounds($request->from, $request->to, $this->figuresAt($now));
        $labels = collect(config('callcenters'))->map(fn ($c) => $c['label']);
        $all = $this->scan($split, ['cur' => [$from, $to]], $now, ['date', 'agent']);
        $sum = $this->summary($all, $from, $to, $split);
        $att = $all->filter(fn ($r) => $r->ck);

        $rows = [];
        foreach ($sum['centers'] as $key => $c) {
            $rows[] = ['niveau' => 'centre', 'date' => '', 'centre' => $labels[$key], 'agent' => '', ...$this->csvValues((object) $c, $sum['costs'][$key]['amount'] ?? null)];
        }
        // Coût d'un agent : coût de son centre au prorata de ses journées (Remote : 0 € dans la config)
        $remote = $this->remoteAgents();
        foreach ($this->group($att, fn ($r) => [$r->agent, $r->ck], ['agent', 'ck']) as $a) {
            $c = $sum['centers'][$a['ck']] ?? null;
            $cost = $sum['costs'][$a['ck']]['amount'] ?? null;
            $base = $c ? $c['agent_days'] - (!$split && $a['ck'] === 'madagascar' ? ($sum['remote']['agent_days'] ?? 0) : 0) : 0;
            // Coût de Madagascar non renseigné : celui de Remote non plus (pas de 0 € au milieu de « — »)
            $share = $cost === null ? null : (in_array($a['agent'], $remote, true) ? 0.0 : ($base ? $cost * $a['agent_days'] / $base : null));
            $rows[] = ['niveau' => 'agent', 'date' => '', 'centre' => $labels[$a['ck']], 'agent' => $a['agent'], ...$this->csvValues((object) $a, $share)];
        }
        foreach ($this->group($att, fn ($r) => [$r->date, $r->ck], ['date', 'ck']) as $d) {
            $rows[] = ['niveau' => 'centre_jour', 'date' => $d['date'], 'centre' => $labels[$d['ck']], 'agent' => '', ...$this->csvValues((object) $d, null)];
        }
        $agentDays = $this->group($att, fn ($r) => [$r->date, $r->agent, $r->ck], ['date', 'agent', 'ck']);
        usort($agentDays, fn ($x, $y) => [$x['date'], $x['agent']] <=> [$y['date'], $y['agent']]);
        foreach ($agentDays as $d) {
            $rows[] = ['niveau' => 'agent_jour', 'date' => $d['date'], 'centre' => $labels[$d['ck']], 'agent' => $d['agent'], ...$this->csvValues((object) $d, null)];
        }

        $filename = "centres_{$request->from}_{$request->to}.csv";

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM : accents corrects dans Excel
            fputcsv($out, array_keys($rows[0] ?? ['niveau' => '']), ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ─── Lecture et sommes ────────────────────────────────────────────────────

    private const SUM_KEYS = ['calls', 'answered', 'pending', 'payout', 'reverse', 'reverse_n', 'ca_wait', 'rev_wait', 'n_fin', 'n_tot', 'total_s', 'wait_s', 'agent_t', 'transfer_t', 'agent_s', 'transfer_s', 'phone_n', 'talk_s', 'pause_s', 'anomalies', 'q_n', 'q_sum', 'q_bad'];

    /**
     * Une seule lecture des appels (la table est large : chaque lecture d'un mois coûte environ 1,5 s en local), regroupés au
     * grain demandé (jour, heure de Paris, agent) avec, pour chaque fenêtre (période, période comparée, suite décalée), une
     * colonne qui dit si le groupe en fait partie. Les comptes distincts (agents, journées-agent, jours travaillés) se font
     * ensuite en PHP sur ce grain.
     *
     * @param  array<string, array{0: Carbon, 1: Carbon}>  $windows
     */
    private function scan(bool $split, array $windows, CarbonInterface $now, array $grain, ?string $agent = null): \Illuminate\Support\Collection
    {
        $a = min(array_map(fn ($w) => $w[0], $windows));
        $b = max(array_map(fn ($w) => $w[1], $windows));
        $local = $this->parisDateTimeSql($a, $b);
        $center = $this->centerSql($split);
        $sel = ["$center AS ck"];
        $grp = [$center];
        $flags = [];
        foreach ($windows as $k => [$x, $y]) {
            $sel[] = "(calls.called_at BETWEEN '{$x->format('Y-m-d H:i:s')}' AND '{$y->format('Y-m-d H:i:s')}') AS w_$k";
            $grp[] = "w_$k";
            $flags[] = "w_$k";
        }
        if (in_array('date', $grain, true)) { $sel[] = "DATE($local) AS date"; $grp[] = 'date'; }
        if (in_array('hour', $grain, true)) { $sel[] = "HOUR($local) AS hour"; $grp[] = 'hour'; }
        if (in_array('agent', $grain, true)) { $sel[] = 'calls.agent_name AS agent'; $grp[] = 'calls.agent_name'; }
        $q = Call::excludeTests(DB::table('calls'))
            ->whereBetween('called_at', [$a, $b])
            ->whereRaw('('.implode(' OR ', array_map(fn ($w) => "calls.called_at BETWEEN '{$w[0]->format('Y-m-d H:i:s')}' AND '{$w[1]->format('Y-m-d H:i:s')}'", $windows)).')');
        if ($agent !== null) {
            $q->where('agent_name', $agent);
        }

        return $q->selectRaw(implode(', ', $sel).', '.$this->sumsSql($now))
            ->groupByRaw(implode(', ', $grp))
            ->get()
            ->map(function ($r) use ($flags) {
                foreach (self::SUM_KEYS as $k) {
                    $r->$k = in_array($k, ['payout', 'reverse', 'q_sum'], true) ? (float) $r->$k : (int) $r->$k;
                }
                foreach ($flags as $f) {
                    $r->$f = (bool) $r->$f;
                }

                return $r;
            });
    }

    /**
     * Sommes d'un ensemble de groupes : additions, et comptes distincts sur les appels décrochés (agents, journées-agent,
     * jours travaillés).
     */
    private function total(iterable $rows): array
    {
        $o = array_fill_keys(self::SUM_KEYS, 0);
        $agents = $agentDays = $days = [];
        foreach ($rows as $r) {
            foreach (self::SUM_KEYS as $k) {
                $o[$k] += $r->$k;
            }
            if ($r->answered > 0) {
                if (isset($r->agent)) {
                    $agents[$r->agent] = true;
                    if (isset($r->date)) {
                        $agentDays[$r->agent.'|'.$r->date] = true;
                    }
                }
                if (isset($r->date)) {
                    $days[$r->date] = true;
                }
            }
        }
        $o['payout'] = round($o['payout'], 2);
        $o['reverse'] = round($o['reverse'], 2);
        $o['q_sum'] = round($o['q_sum'], 2);

        return [...$o, 'agents' => count($agents), 'agent_days' => count($agentDays), 'days' => count($days)];
    }

    /** Sommes par clé ($key renvoie les valeurs des champs $names), dans l'ordre des clés. */
    private function group(\Illuminate\Support\Collection $rows, callable $key, array $names): array
    {
        $g = [];
        foreach ($rows as $r) {
            $k = $key($r);
            $g[implode('|', $k)] ??= ['k' => $k, 'rows' => []];
            $g[implode('|', $k)]['rows'][] = $r;
        }
        ksort($g);

        return array_values(array_map(fn ($x) => [...array_combine($names, $x['k']), ...$this->total($x['rows'])], $g));
    }

    /**
     * Totaux d'une période : chaque centre (toujours présent, même sans appel), dont Remote, Total des centres, Sans centre,
     * et le coût de chaque centre.
     */
    private function summary(\Illuminate\Support\Collection $rows, Carbon $from, Carbon $to, bool $split): array
    {
        $remote = $this->remoteAgents();
        $centers = [];
        $costs = [];
        foreach ($this->centerList($split) as $key => $label) {
            $centers[$key] = $this->total($rows->filter(fn ($r) => $r->ck === $key));
            $costs[$key] = $this->allocatedCost(config("callcenters.$key.costs"), $from, $to);
        }

        return [
            'centers' => $centers,
            'costs' => $costs,
            'remote' => $split ? null : $this->total($rows->filter(fn ($r) => $r->ck && in_array($r->agent, $remote, true))),
            'total' => $this->total($rows->filter(fn ($r) => $r->ck)),
            'none' => $this->total($rows->filter(fn ($r) => !$r->ck)),
        ];
    }

    /**
     * Sommes de chaque groupe (les rapports se calculent après, sur les sommes) :
     *   P = appel en cours, N = décroché sans durée totale reçue (règles d'Appels) ;
     *   attente = total − agent − transfert, gardée négative pour les durées incohérentes (anomalies, effet < 1 s) ;
     *   *_t : sur les appels finis qui ont une durée totale (base des parts de la durée totale) ;
     *   conversation et pause : seulement sur les appels qui ont les deux valeurs (phone_n).
     */
    private function sumsSql(CarbonInterface $now): string
    {
        $since = Carbon::instance($now)->utc()->subMinutes(self::MAX_CALL_MINUTES)->format('Y-m-d H:i:s');
        $P = "(COALESCE(calls.total_duration, 0) = 0 AND calls.called_at >= '$since')";
        $N = '(COALESCE(calls.total_duration, 0) = 0 AND calls.phone_answered_at IS NOT NULL)';
        $T = "(NOT $P AND NOT $N)";
        $B = '(calls.phone_duration_agent IS NOT NULL AND calls.phone_duration_pause IS NOT NULL)';
        // Montants pas encore calculés : appel calculable (source, provider et company), encore dans la fenêtre de calcul, et
        // CA (payout_computed) ou reverse (payout_source NULL, payout_source_computed) pas encore écrit (voxnode118 V3)
        $u = Carbon::instance($now)->utc();
        $payWin = $u->copy()->subHours(self::PAYOUT_WINDOW_HOURS)->format('Y-m-d H:i:s');
        $revWin = $u->copy()->subDays(self::REVERSE_WINDOW_DAYS)->format('Y-m-d H:i:s');
        $E = '(calls.source_id IS NOT NULL AND calls.provider_id IS NOT NULL AND calls.company_id IS NOT NULL)';
        $Wca = "($E AND calls.payout_computed = 0 AND calls.called_at >= '$payWin')";
        $Wrev = "($E AND calls.payout_source IS NULL AND calls.payout_source_computed = 0 AND calls.called_at >= '$revWin')";

        return "
            COUNT(*) AS calls,
            COALESCE(SUM(calls.duration_agent > 0), 0) AS answered,
            COALESCE(SUM($P), 0) AS pending,
            COALESCE(SUM(calls.payout), 0) AS payout,
            COALESCE(SUM(calls.payout_source), 0) AS reverse,
            COUNT(calls.payout_source) AS reverse_n,
            COALESCE(SUM($Wca), 0) AS ca_wait,
            COALESCE(SUM($Wrev), 0) AS rev_wait,
            COALESCE(SUM(NOT $P), 0) AS n_fin,
            COALESCE(SUM($T), 0) AS n_tot,
            COALESCE(SUM(CASE WHEN $T THEN calls.total_duration END), 0) AS total_s,
            COALESCE(SUM(CASE WHEN $T THEN calls.total_duration - COALESCE(calls.duration_agent, 0) - COALESCE(calls.duration_transfer, 0) END), 0) AS wait_s,
            COALESCE(SUM(CASE WHEN $T THEN calls.duration_agent END), 0) AS agent_t,
            COALESCE(SUM(CASE WHEN $T THEN calls.duration_transfer END), 0) AS transfer_t,
            COALESCE(SUM(CASE WHEN NOT $P THEN calls.duration_agent END), 0) AS agent_s,
            COALESCE(SUM(CASE WHEN NOT $P THEN calls.duration_transfer END), 0) AS transfer_s,
            COALESCE(SUM($B), 0) AS phone_n,
            COALESCE(SUM(CASE WHEN $B THEN calls.phone_duration_agent END), 0) AS talk_s,
            COALESCE(SUM(CASE WHEN $B THEN calls.phone_duration_pause END), 0) AS pause_s,
            COALESCE(SUM(calls.total_duration < calls.duration_agent + calls.duration_transfer), 0) AS anomalies,
            COUNT(calls.audio_quality) AS q_n,
            COALESCE(SUM(calls.audio_quality), 0) AS q_sum,
            COALESCE(SUM(calls.audio_quality < ".self::DEGRADED.'), 0) AS q_bad
        ';
    }

    /**
     * Valeurs d'une ligne CSV (colonnes de l'ancien export, gardées telles quelles) : sommes brutes et rapports calculés sur les
     * sommes. Conversation et pause : part parlée mesurée sur les appels qui ont les deux valeurs.
     */
    private function csvValues(object $r, ?float $cost): array
    {
        $calls = (int) $r->calls;
        $payout = (float) $r->payout;
        $reverse = (float) $r->reverse;
        $agentS = (int) $r->agent_s;
        $totalS = (int) $r->total_s;
        $phone = (int) $r->talk_s + (int) $r->pause_s;
        $talkShare = $phone ? (int) $r->talk_s / $phone : null;
        $agentDays = (int) $r->agent_days;
        $div = fn ($a, $b, $d = 2) => $b ? round($a / $b, $d) : '';
        $talkMinutes = $talkShare === null ? null : $agentS * $talkShare / 60;
        $qn = (int) $r->q_n;
        $mos = $qn ? (float) $r->q_sum / $qn : null;

        return [
            'appels' => $calls,
            'agents_actifs' => $r->agents,
            'journees_agent' => $agentDays,
            'jours_actifs' => $r->days,
            'payout_eur' => round($payout, 2),
            'cout_eur' => $cost === null ? '' : round($cost, 2),
            'cout_sources' => round($reverse, 2),
            'marge_nette' => $cost === null ? '' : round($payout - $reverse - $cost, 2),
            'taux_marge_nette' => $cost === null ? '' : $div($payout - $reverse - $cost, $payout, 4),
            'marge_eur' => $cost === null ? '' : round($payout - $cost, 2),
            'duree_totale_s' => $totalS,
            'attente_s' => (int) $r->wait_s,
            'duree_agent_s' => $agentS,
            'conversation_s' => $talkShare === null ? '' : round($agentS * $talkShare),
            'pause_s' => $talkShare === null ? '' : round($agentS * (1 - $talkShare)),
            'transfert_s' => (int) $r->transfer_s,
            'payout_par_appel' => $div($payout, $calls),
            'payout_par_heure_agent' => $div($payout, $agentS / 3600),
            'payout_par_journee_agent' => $agentDays ? $div($payout, $agentDays) : '',
            'appels_par_journee_agent' => $agentDays ? $div($calls, $agentDays, 1) : '',
            'duree_moyenne_s' => $div($totalS, (int) $r->n_tot, 0),
            'duree_agent_moyenne_s' => $div($agentS, (int) $r->n_fin, 0),
            'ratio_temps_agent' => $div((int) $r->agent_t, $totalS, 4),
            'ratio_transfert' => $div((int) $r->transfer_t, $totalS, 4),
            'minutes_parlees' => $talkMinutes === null ? '' : round($talkMinutes),
            'cout_par_minute_parlee' => $cost === null || !$talkMinutes ? '' : round($cost / $talkMinutes, 4),
            'qualite_audio_pct' => $mos === null ? '' : min(100, round($mos / 4.4 * 100)),
            'qualite_audio_mos' => $mos === null ? '' : round($mos, 2),
            'appels_qualite_mesuree' => $qn,
            'appels_degrades' => (int) $r->q_bad,
        ];
    }

    // ─── Centres ──────────────────────────────────────────────────────────────

    /** Centres affichés, dans l'ordre de la config (clé => libellé) ; Madagascar Remote seulement « à part ». */
    private function centerList(bool $split): array
    {
        return collect(config('callcenters'))
            ->reject(fn ($c) => !$split && !empty($c['optional']))
            ->map(fn ($c) => $c['label'])
            ->all();
    }

    /** @return string[] agents de Madagascar Remote (dedi005, dedi015) */
    private function remoteAgents(): array
    {
        return collect(config('callcenters'))->filter(fn ($c) => !empty($c['optional']))->flatMap(fn ($c) => $c['agents'] ?? [])->values()->all();
    }

    /**
     * Centre d'un appel en SQL, d'après agent_name et la config : noms exacts d'abord, puis préfixes du plus long au plus court.
     * NULL si aucun centre. Avec $splitRemote, Madagascar Remote est un centre à part.
     */
    private function centerSql(bool $splitRemote): string
    {
        $pdo = DB::getPdo();
        $exact = [];
        $prefixes = [];
        foreach (config('callcenters') as $key => $conf) {
            if (!empty($conf['optional']) && !$splitRemote) {
                continue;
            }
            foreach ($conf['agents'] ?? [] as $name) {
                $exact[] = 'WHEN calls.agent_name = '.$pdo->quote($name).' THEN '.$pdo->quote($key);
            }
            foreach ($conf['prefixes'] ?? [] as $prefix) {
                $prefixes[$prefix] = 'WHEN calls.agent_name LIKE '.$pdo->quote(addcslashes($prefix, '%_\\').'%').' THEN '.$pdo->quote($key);
            }
        }
        uksort($prefixes, fn ($a, $b) => strlen($b) <=> strlen($a));

        return '(CASE '.implode(' ', [...$exact, ...array_values($prefixes)]).' END)';
    }

    /**
     * Coût du centre sur la période : le coût du mois pour un mois entier ; sinon, au prorata du temps de la période dans le mois
     * (jours du calendrier, et part écoulée du dernier jour quand la période en cours s'arrête à maintenant, comme le CA ; la
     * période comparée, coupée au même jour et à la même heure, suit la même règle). parts : le calcul, pour l'infobulle.
     * null si aucun coût n'est renseigné pour un des mois.
     */
    private function allocatedCost(array $costs, Carbon $from, Carbon $to): ?array
    {
        ksort($costs);
        $start = $from->copy()->tz(self::TZ)->startOfDay();
        // Fin exclue : minuit suivant pour une période finie (fin de journée), l'instant de la coupe pour une période en cours
        $end = $to->copy()->tz(self::TZ);
        if ($end->format('H:i:s') === '23:59:59') {
            $end = $end->startOfDay()->addDay();
        }
        $amount = 0;
        $estimated = false;
        $parts = [];
        $month = $start->copy()->startOfMonth();
        while ($month < $end) {
            $monthly = null;
            foreach ($costs as $effective => $value) {
                if ($effective <= $month->format('Y-m')) {
                    $monthly = $value;
                }
            }
            if ($monthly === null) {
                return null;
            }
            $next = $month->copy()->addMonth();
            $first = max($start, $month);
            $last = min($end, $next);
            $midnight = $last->copy()->startOfDay();
            // Jours entiers, puis part écoulée du jour en cours (heure de Paris)
            $days = (int) round($first->diffInDays($midnight)) + $midnight->diffInSeconds($last) / 86400;
            if (abs($days - $month->daysInMonth) > 1e-6) {
                $estimated = true;
            }
            $amount += $monthly * $days / $month->daysInMonth;
            $parts[] = ['monthly' => $monthly, 'days' => round($days, 1), 'month_days' => $month->daysInMonth];
            $month = $next;
        }

        return ['amount' => round($amount, 2), 'estimated' => $estimated, 'parts' => $parts];
    }

    // ─── Temps ────────────────────────────────────────────────────────────────

    /**
     * Session MySQL en UTC : called_at est un TIMESTAMP, lu et comparé dans le fuseau de la session. En prod la session est déjà
     * en UTC ; une machine locale en SYSTEM (UTC+4 ici) décalerait toutes les heures (plan § 11, C4).
     */
    private function utcSession(): void
    {
        DB::statement("SET time_zone = '+00:00'");
    }

    /** Moment des chiffres d'une période en cours : maintenant − 45 min (montants calculés jusque-là). */
    private function figuresAt(CarbonInterface $now): CarbonInterface
    {
        return Carbon::instance($now)->subMinutes(self::AMOUNT_DELAY_MINUTES);
    }

    /** Maintenant, à Paris ; hors production, ?now=AAAA-MM-JJTHH:MM le remplace (relire une journée en cours de la copie). */
    private function now(Request $request): CarbonInterface
    {
        $o = $this->nowOverride($request);

        return $o ? Carbon::parse($o, self::TZ) : Carbon::now(self::TZ);
    }

    private function nowOverride(Request $request): ?string
    {
        $v = (string) $request->query('now', '');

        return !app()->isProduction() && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $v) ? $v : null;
    }

    /**
     * Bornes UTC d'une période en jours de Paris, coupée à maintenant si elle contient aujourd'hui (ou le dépasse).
     *
     * @return array{0: Carbon, 1: Carbon, 2: bool}
     */
    private function bounds(string $from, string $to, CarbonInterface $now): array
    {
        [$a, $b] = $this->range($from, $to);
        $n = Carbon::instance($now)->utc();
        $cut = $b->greaterThanOrEqualTo($n);

        return [$a, $cut ? $n : $b, $cut];
    }

    /** Même moment dans la période comparée : même rang de jour depuis le début, même heure de Paris. */
    private function sameMoment(Carbon $pFrom, Carbon $from, CarbonInterface $now): Carbon
    {
        $start = $from->copy()->tz(self::TZ)->startOfDay();
        $n = Carbon::instance($now)->tz(self::TZ);
        $days = (int) $start->diffInDays($n->copy()->startOfDay());

        return $pFrom->copy()->tz(self::TZ)->startOfDay()->addDays($days)->setTimeFrom($n)->utc();
    }

    private function range(string $from, string $to): array
    {
        return [
            Carbon::parse($from, self::TZ)->startOfDay()->utc(),
            Carbon::parse($to, self::TZ)->endOfDay()->utc(),
        ];
    }

    /**
     * Date et heure de Paris d'un appel en SQL. Les tables de fuseaux MySQL ne sont pas forcément chargées : le décalage
     * (heure d'été / d'hiver) est calculé à partir des changements d'heure de la période.
     */
    private function parisDateTimeSql(Carbon $from, Carbon $to): string
    {
        $transitions = (new DateTimeZone(self::TZ))->getTransitions($from->timestamp - 86400, $to->timestamp + 86400);
        $offset = (string) $transitions[0]['offset'];
        foreach (array_slice($transitions, 1) as $t) {
            $at = gmdate('Y-m-d H:i:s', $t['ts']);
            $offset = "IF(calls.called_at >= '$at', {$t['offset']}, $offset)";
        }

        return "DATE_ADD(calls.called_at, INTERVAL $offset SECOND)";
    }
}
