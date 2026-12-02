// Centres (page et rapport) : formats, dates, mesures calculées sur les sommes du serveur (CallcenterController::sumsSql),
// colonnes de chaque tableau. Une seule définition par chiffre : la page et le rapport lisent les mêmes.
// Règles : docs/refonte/centres/plan.md (§ 4, § 6) et resources/assistant/glossaire.md (section Centres).
import { gapTone } from '@/components/kit/table'

// ─── Formats ──────────────────────────────────────────────────────────────────
// Signe moins typographique « − » (conventions § 2)
export const nf = (n, dec = 0) => (n == null || !Number.isFinite(n) ? '—' : Number(n).toLocaleString('fr-FR', { minimumFractionDigits: dec, maximumFractionDigits: dec }).replace('-', '−'))
export const n1 = (v) => nf(v, 1)
// Entier s'il l'est, sinon une décimale (agents par jour)
export const n01 = (v) => (v == null ? '—' : nf(v, Number.isInteger(v) ? 0 : 1))
export const eur = (n) => (n == null || !Number.isFinite(n) ? '—' : `${nf(n)} €`)
export const eur2 = (n) => (n == null || !Number.isFinite(n) ? '—' : `${nf(n, 2)} €`)
export const pc = (v) => (v == null || !Number.isFinite(v) ? '—' : `${nf(v, 1)} %`)
export const sc = (v) => (v == null ? '—' : nf(v, 2))
// Durée moyenne « 3:07 » (Dashboard) ; négative possible (attente des durées incohérentes) ; « — » sans mesure
export const ms = (s) => {
    if (s == null || !Number.isFinite(s)) return '—'
    const r = Math.round(Math.abs(s))
    return `${s < 0 && r ? '−' : ''}${Math.floor(r / 60)}:${String(r % 60).padStart(2, '0')}`
}
// Durée totale « 2 864 h 05 » (Dashboard)
export const hm = (s) => (s == null ? '—' : `${nf(Math.floor(s / 3600))} h ${String(Math.floor((s % 3600) / 60)).padStart(2, '0')}`)
// Durée donnée en minutes (conversation) : même forme que les heures, « 2 h 03 » (D10, tour 3 : « 123 » sans unité)
export const hmin = (m) => (m == null || !Number.isFinite(m) ? '—' : hm(Math.round(m) * 60))

// ─── Dates (jours de Paris, « AAAA-MM-JJ ») ──────────────────────────────────
export const WD = ['Dim', 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam']
export const WDL = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi']
export const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
export const MS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
export const cap = (s) => s.charAt(0).toUpperCase() + s.slice(1)
const pad = (n) => String(n).padStart(2, '0')
export const parse = (s) => new Date(`${s}T12:00:00`)
export const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
export const addDays = (s, n) => { const d = parse(s); d.setDate(d.getDate() + n); return ymd(d) }
export const daysBetween = (a, b) => Math.round((parse(b) - parse(a)) / 86400000)
export const dn = (d) => (d.getDate() === 1 ? '1er' : String(d.getDate()))
export function isoWeek(s) {
    const d = parse(s)
    const t = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()))
    t.setUTCDate(t.getUTCDate() + 4 - (t.getUTCDay() || 7))
    return `${t.getUTCFullYear()}-W${pad(Math.ceil(((t - new Date(Date.UTC(t.getUTCFullYear(), 0, 1))) / 86400000 + 1) / 7))}`
}
export function mondayOf(w) {
    const [y, n] = w.split('-W').map(Number)
    const jan4 = new Date(y, 0, 4, 12)
    const d = new Date(jan4)
    d.setDate(jan4.getDate() - ((jan4.getDay() + 6) % 7) + (n - 1) * 7)
    return ymd(d)
}
export const mondayOfDate = (s) => addDays(s, -((parse(s).getDay() + 6) % 7))
export const monthEnd = (m) => { const [y, mo] = m.split('-').map(Number); return ymd(new Date(y, mo, 0, 12)) }
export const prevMonth = (m) => { const [y, mo] = m.split('-').map(Number); const d = new Date(y, mo - 2, 1, 12); return `${d.getFullYear()}-${pad(d.getMonth() + 1)}` }
export const monthName = (m) => MONTHS[Number(m.slice(5, 7)) - 1]
export const monthLabel = (m) => `${cap(monthName(m))} ${m.slice(0, 4)}`
export const longDate = (s) => { const d = parse(s); return `${WDL[d.getDay()]} ${dn(d)} ${MONTHS[d.getMonth()]}` }
export const shortDate = (s) => { const d = parse(s); return `${dn(d)} ${MS[d.getMonth()]}` }
// « 23 – 29 nov. », « 30 nov. – 6 déc. »
export function spanLabel(a, b) {
    const x = parse(a)
    const y = parse(b)
    if (a === b) return shortDate(a)
    return x.getMonth() === y.getMonth() ? `${dn(x)} – ${dn(y)} ${MS[y.getMonth()]}` : `${shortDate(a)} – ${shortDate(b)}`
}

/**
 * Période affichée et période comparée.
 *   day : J-7 ; week : S-1 ; month : mois précédent (à jour et heure égaux si en cours, coupe faite par le serveur) ;
 *   range : même nombre de jours juste avant. Les jours après aujourd'hui ne sont pas demandés.
 */
export function periodOf(f, today) {
    let from
    let to
    let pfrom
    let pto
    if (f.period === 'day') {
        from = to = f.date
        pfrom = pto = addDays(f.date, -7)
    } else if (f.period === 'week') {
        from = mondayOf(f.week)
        to = addDays(from, 6)
        pfrom = addDays(from, -7)
        pto = addDays(to, -7)
    } else if (f.period === 'month') {
        from = `${f.month}-01`
        to = monthEnd(f.month)
        const pm = prevMonth(f.month)
        pfrom = `${pm}-01`
        pto = monthEnd(pm)
    } else {
        from = f.from
        to = f.to
        const n = daysBetween(from, to) + 1
        pfrom = addDays(from, -n)
        pto = addDays(from, -1)
    }
    const last = to > today ? today : to
    return { from, to, last, pfrom, pto, days: daysBetween(from, last) + 1, live: to >= today && from <= today }
}

// ─── Mesures (sur les sommes du serveur) ──────────────────────────────────────
const div = (a, b) => (b ? a / b : null)
/**
 * Toutes les mesures d'une rangée à partir de ses sommes s, du coût alloué (null : non renseigné) et de l'absence de reverse
 * sur la période (noRev : Reverse, Bénéfice et ce qui en dépend valent « — »).
 */
export function metrics(s, { cost = null, noRev = false } = {}) {
    if (!s) return null
    const share = s.talk_s + s.pause_s > 0 ? s.talk_s / (s.talk_s + s.pause_s) : null
    const hours = s.agent_s / 3600
    const talkMin = share == null ? null : (s.agent_s * share) / 60
    const reverse = noRev ? null : s.reverse
    const benefit = noRev ? null : s.payout - s.reverse
    const after = benefit == null || cost == null ? null : benefit - cost
    const avgAgent = div(s.agent_s, s.n_fin)
    return {
        calls: s.calls,
        payout: s.payout,
        reverse,
        benefit,
        cost,
        after,
        afterPct: after == null ? null : div(after, s.payout) == null ? null : (after / s.payout) * 100,
        caPerCall: div(s.payout, s.calls),
        costPerCall: cost == null ? null : div(cost, s.calls),
        caOverCost: cost ? s.payout / cost : null,
        afterPerCall: after == null ? null : div(after, s.calls),
        agents: s.agents,
        agentDays: s.agent_days,
        days: s.days,
        agentsPerDay: div(s.agent_days, s.days),
        agentHours: s.agent_s,
        callsPerAgentDay: div(s.calls, s.agent_days),
        caPerAgentDay: div(s.payout, s.agent_days),
        talkMin,
        talkMinPerAgentDay: talkMin == null ? null : div(talkMin, s.agent_days),
        callsPerHour: hours ? s.calls / hours : null,
        caPerHour: hours ? s.payout / hours : null,
        costPerTalkMin: cost == null || !talkMin ? null : cost / talkMin,
        avgWait: div(s.wait_s, s.n_tot),
        avgAgent,
        avgTalk: avgAgent == null || share == null ? null : avgAgent * share,
        avgPause: avgAgent == null || share == null ? null : avgAgent * (1 - share),
        avgTransfer: div(s.transfer_s, s.n_fin),
        avgTotal: div(s.total_s, s.n_tot),
        agentShare: s.total_s ? (s.agent_t / s.total_s) * 100 : null,
        waitShare: s.total_s ? (s.wait_s / s.total_s) * 100 : null,
        transferShare: s.total_s ? (s.transfer_t / s.total_s) * 100 : null,
        score: s.q_n ? s.q_sum / s.q_n : null,
        degraded: s.q_n ? s.q_bad : null,
        degradedShare: s.q_n ? (s.q_bad / s.q_n) * 100 : null,
        measured: s.q_n,
        measuredShare: s.calls ? (s.q_n / s.calls) * 100 : null,
        coverage: s.answered ? (s.phone_n / s.answered) * 100 : null,
        // Appels dont le CA, ou le reverse, n'est pas encore calculé : leurs montants sont incomplets (pas comparés)
        caWait: s.ca_wait ?? 0,
        revWait: s.rev_wait ?? 0,
    }
}
// Somme de plusieurs rangées de sommes (jours d'une semaine, Total d'un agent…)
const SUM_KEYS = ['calls', 'answered', 'pending', 'payout', 'reverse', 'reverse_n', 'ca_wait', 'rev_wait', 'n_fin', 'n_tot', 'total_s', 'wait_s', 'agent_t', 'transfer_t', 'agent_s', 'transfer_s', 'phone_n', 'talk_s', 'pause_s', 'anomalies', 'q_n', 'q_sum', 'q_bad', 'agents', 'agent_days', 'days']
export function addSums(list) {
    const o = Object.fromEntries(SUM_KEYS.map((k) => [k, 0]))
    for (const x of list) if (x) for (const k of SUM_KEYS) o[k] += Number(x[k] ?? 0)
    return o
}
export const ZERO = addSums([])

// ─── Écarts ───────────────────────────────────────────────────────────────────
// (cur − prev) / prev en %, 1 décimale, rien si prev ≤ 0 ; points pour une part ; différence à 2 décimales pour un score
export function variation(cur, prev, kind) {
    if (!kind || cur == null || prev == null || !Number.isFinite(cur) || !Number.isFinite(prev)) return null
    if (kind === 'pct' && prev <= 0) return null
    const diff = kind === 'pct' ? ((cur - prev) / prev) * 100 : cur - prev
    const dec = kind === 'abs2' ? 2 : 1
    const flat = Math.abs(diff) < 0.5 * 10 ** -dec
    return `${flat ? '' : diff > 0 ? '+' : '−'}${nf(Math.abs(diff), dec)}${kind === 'pt' ? ' pt' : kind === 'pct' ? ' %' : ''}`
}
// Montant dont la base est négative ou nulle (Bénéfice de Sans centre, Après coût…), ou qui change de signe (base positive,
// valeur négative : « −105,1 % » ne se lit pas, N5 du tour 3) : l'écart en euros avec son signe (« −10 091 € »), dans l'infobulle ;
// rien pour 0 contre 0 (T16)
function euroGap(v, p) {
    if (v == null || p == null || !Number.isFinite(v) || !Number.isFinite(p) || (p > 0 && v >= 0) || (v === 0 && p === 0)) return null
    const diff = Math.round(v - p)
    return `${diff > 0 ? '+' : diff < 0 ? '−' : ''}${nf(Math.abs(diff))} €`
}
// Mesures qui dépendent du CA (le reverse : colonnes marquées rev)
const CA_DEP = new Set(['payout', 'caPerCall', 'benefit', 'after', 'afterPct', 'afterPerCall', 'caOverCost', 'caPerAgentDay', 'caPerHour'])
const waitTxt = (z, col) => {
    const ca = CA_DEP.has(col.k) ? z?.caWait ?? 0 : 0
    const rev = col.rev ? z?.revWait ?? 0 : 0
    const n = (x) => `${nf(x)} appel${x > 1 ? 's' : ''}`
    return ca && rev ? `CA en attente de calcul pour ${n(ca)}, reverse pour ${n(rev)}` : ca ? `CA en attente de calcul pour ${n(ca)}` : rev ? `reverse en attente de calcul pour ${n(rev)}` : ''
}
/**
 * Une case : la valeur, et dessous l'écart (mode 'delta') ou la valeur comparée (mode 'prev') ; l'infobulle donne les deux.
 * kind 'value' : pas d'écart (montant fixé par contrat), seulement la valeur comparée.
 * same : comparaison sur la même période (agent moyen du centre) ; sinon, un montant incomplet d'un côté ou de l'autre (CA ou
 * reverse pas encore calculé pour une partie des appels) n'est pas comparé : la valeur reste, l'infobulle dit pourquoi (O1).
 * 0 contre 0 : « — » sous la valeur (règle des zéros du kit, N7).
 */
export function cellOf(col, x, y, mode, base = 'Comparé', same = false) {
    const v = x?.[col.k]
    const p = y?.[col.k]
    const fmt = col.f
    if (!y || !col.kind) return { v: fmt(v), c: '' }
    // Montant du contrat : sa valeur comparée telle quelle, « 0 € » compris (la règle 0 contre 0 du kit vise un écart, D6)
    if (col.kind === 'value') return { v: fmt(v), c: mode === 'prev' ? fmt(p).replace(/^0 €$/, '0\u00a0€') : '', tip: p != null ? `${base} : ${fmt(p)}` : undefined }
    // Montant incomplet (CA ou reverse pas encore calculé pour une partie des appels) : comparé quand même, l'écart marqué « ≈ »
    // et l'infobulle dit pourquoi ; rien n'est estimé (O1, tour 3 : sans comparaison, la période en cours ne répondait jamais)
    const wait = same ? '' : waitTxt(x, col) || waitTxt(y, col)
    const money = col.kind === 'pct' && col.f === eur
    // Écart en euros (base négative ou nulle, changement de signe) : « — » dans la colonne d'écarts en %, l'écart en euros dans
    // l'infobulle (un montant au milieu de pourcentages se lisait comme un %, relecture du 2/12)
    const eg = money ? euroGap(v, p) : null
    const vr = eg ? '—' : variation(v, p, col.kind) ?? (v === 0 && p === 0 ? '—' : null)
    const approx = wait && vr && vr !== '—' ? `≈\u00a0${vr}` : vr
    const c = mode === 'prev' ? fmt(p) : approx ?? ''
    const gap = eg ? `écart ${eg}` : vr && vr !== '—' ? vr : ''
    const tip = p != null ? `${base} : ${fmt(p)}${gap ? ` (${gap})` : ''}` : undefined
    // Couleur de l'écart : règle commune du kit (gapTone, 03/12) ; col.sense : 'bad-up' (attente, dégradés), 'bad-down' (score) ;
    // les autres colonnes (volumes, argent, durées, parts) sont 'neutral' : jamais en couleur. Pas de vert sur cette page
    const sense = col.sense ?? 'neutral'
    const tone = mode === 'delta' && vr && vr !== '—' ? gapTone(sense, v, p, { pt: col.kind === 'pt' }) : ''
    return { v: fmt(v), c, tone, gap: sense, tip: wait ? `${tip ? `${tip} · ` : ''}montant incomplet, ${wait}` : tip }
}

// ─── Colonnes ─────────────────────────────────────────────────────────────────
// k : mesure ; f : format ; kind : écart (pct, pt, abs2, null = aucun) ; gs : filet devant ; grp : groupe ; opt : facultative
// (menu Colonnes) ; money : montant (retiré sans montants) ; rev : dépend du reverse ; talk : conversation mesurée ; q : qualité
export const B1 = [
    { k: 'calls', label: 'Appels', f: nf, kind: 'pct', tip: 'Appels rattachés au centre (nom de l\'agent), appels en cours compris' },
    { k: 'payout', label: 'CA', f: eur, kind: 'pct', money: true, tip: 'Ce que rapportent les appels' },
    { k: 'caPerCall', label: 'CA par\nappel', f: eur2, kind: 'pct', money: true, opt: true, tip: 'CA / appels' },
    { k: 'reverse', label: 'Reverse', f: eur, kind: 'pct', money: true, rev: true, tip: 'Reversé aux sources des numéros, dû par appel, décroché ou non' },
    { k: 'benefit', label: 'Bénéfice', f: eur, kind: 'pct', money: true, rev: true, tip: 'CA moins le reverse, comme au Dashboard' },
    { k: 'cost', label: 'Coût du\ncentre', f: eur, kind: 'value', money: true, tip: 'Coût mensuel du contrat ; sur une partie de mois, au prorata du temps de la période (jours du calendrier, travaillés ou non, et part écoulée du jour en cours)' },
    { k: 'costPerCall', label: 'Coût par\nappel', f: eur2, kind: 'pct', money: true, opt: true, tip: 'Coût du centre / appels' },
    { k: 'caOverCost', label: 'CA pour 1 €\nde coût', f: eur2, kind: 'pct', money: true, opt: true, tip: 'CA / coût du centre : combien d\'euros de CA pour 1 € de coût du centre' },
    { k: 'after', label: 'Après coût\ndu centre', f: eur, kind: 'pct', money: true, rev: true, strong: true, tip: 'Bénéfice moins le coût du centre' },
    { k: 'afterPerCall', label: 'Après coût\npar appel', f: eur2, kind: 'pct', money: true, rev: true, opt: true, tip: 'Après coût du centre / appels' },
    { k: 'afterPct', label: 'En %\ndu CA', f: pc, kind: 'pt', money: true, rev: true, tip: 'Après coût du centre, en part du CA' },
]
export const B2 = [
    { k: 'agents', label: 'Agents', f: nf, kind: 'pct', gs: true, tip: 'Agents qui ont décroché au moins un appel' },
    { k: 'agentsPerDay', label: 'Agents\npar jour', f: n1, kind: 'pct', multi: true, tip: 'Moyenne sur les jours travaillés du centre ; Total : journées-agent / jours où au moins un centre a travaillé' },
    { k: 'agentHours', label: 'Heures avec\nl\'agent', f: hm, kind: 'pct', tip: 'Temps passé en appel par les agents, pas le temps pointé' },
    // Seul chiffre gardé du groupe « Par heure avec l'agent », à côté des heures dont il dépend ; « Appels par heure » retiré : c'est
    // 3 600 s / « Avec l'agent » du Déroulé, le même fait montré deux fois (N2, tour 3)
    { k: 'caPerHour', label: 'CA par heure\navec l\'agent', f: eur, kind: 'pct', money: true, tip: 'CA / heures avec l\'agent' },
    { k: 'costPerTalkMin', label: 'Coût par minute\nde conversation', f: eur2, kind: 'pct', money: true, talk: true, tip: 'Coût du centre / minutes de conversation, pauses et transferts exclus' },
    { k: 'callsPerAgentDay', label: 'Appels', f: n1, kind: 'pct', grp: 'day', gs: true, tip: 'Appels / journées-agent (un agent, un jour où il a décroché au moins un appel)' },
    { k: 'caPerAgentDay', label: 'CA', f: eur, kind: 'pct', grp: 'day', money: true, tip: 'CA / journées-agent' },
    { k: 'talkMinPerAgentDay', label: 'Conversation', f: hmin, kind: 'pct', grp: 'day', talk: true, tip: 'Temps de conversation / journées-agent ; pauses et transferts exclus' },
]
export const B3 = [
    { k: 'avgWait', label: 'Attente', f: ms, kind: 'pct', sense: 'bad-up', gs: true, tip: 'Avant l\'agent : accueil et file ; attente négative gardée pour les durées incohérentes' },
    { k: 'avgAgent', label: 'Avec l\'agent', f: ms, kind: 'pct', strong: true, tip: 'Temps moyen avec l\'agent, par appel fini' },
    { k: 'avgTalk', label: 'dont\nconversation', f: ms, kind: 'pct', talk: true, tip: 'Temps avec l\'agent hors mise en attente' },
    { k: 'avgPause', label: 'dont client\nen pause', f: ms, kind: 'pct', talk: true, tip: 'Le client mis en pause par l\'agent pendant l\'appel' },
    { k: 'avgTransfer', label: 'Transfert', f: ms, kind: 'pct', tip: 'Vers la marque' },
    { k: 'avgTotal', label: 'Total', f: ms, kind: 'pct', tip: 'Durée moyenne d\'un appel fini' },
    { k: 'agentShare', label: 'Part\navec l\'agent', f: pc, kind: 'pt', tip: 'Temps avec l\'agent, en part de la durée totale' },
    { k: 'waitShare', label: 'Part en\nattente', f: pc, kind: 'pt', opt: true, tip: 'Attente, en part de la durée totale' },
    { k: 'transferShare', label: 'Part en\ntransfert', f: pc, kind: 'pt', opt: true, tip: 'Transfert, en part de la durée totale' },
    { k: 'score', label: 'Score', f: sc, kind: 'abs2', sense: 'bad-down', grp: 'q', gs: true, q: true, tip: 'Score audio moyen des appels mesurés, sur 4,4 ; écart en points de score' },
    { k: 'degraded', label: 'Dégradés', f: nf, kind: 'pct', sense: 'bad-up', grp: 'q', q: true, tip: 'Score inférieur à 3,1' },
    { k: 'degradedShare', label: 'En % des\nmesurés', f: pc, kind: 'pt', sense: 'bad-up', grp: 'q', q: true, tip: 'Dégradés / mesurés' },
    { k: 'measured', label: 'Mesurés', f: nf, kind: 'pct', grp: 'q', q: true, opt: true, tip: 'Appels dont la qualité audio est mesurée' },
    { k: 'measuredShare', label: 'Mesurés,\npart des appels', f: pc, kind: 'pt', grp: 'q', q: true, opt: true, tip: 'Mesurés / appels' },
]
// Agents : avg 'add' = valeur du centre / ses agents (colonnes qui s'additionnent) ; sinon la valeur du centre (par jour : par
// journée-agent ; moyennes, parts, score)
export const AG = [
    { k: 'days', label: 'Jours', f: nf, kind: null, tip: 'Jours où l\'agent a décroché au moins un appel' },
    { k: 'calls', label: 'Appels', f: nf, kind: 'pct', avg: 'add', tip: 'Appels de l\'agent' },
    { k: 'payout', label: 'CA', f: eur, kind: 'pct', avg: 'add', money: true, opt: true, tip: 'Ce que rapportent ses appels' },
    { k: 'after', label: 'Après coût\ndu centre', f: eur, kind: 'pct', avg: 'add', money: true, rev: true, opt: true, strong: true, tip: 'Bénéfice de ses appels moins le coût du centre au prorata de ses jours (Remote : 0 €)' },
    { k: 'callsPerAgentDay', label: 'Appels\npar jour', f: n1, kind: 'pct', tip: 'Appels / jours de l\'agent' },
    { k: 'caPerAgentDay', label: 'CA\npar jour', f: eur, kind: 'pct', money: true, tip: 'CA / jours de l\'agent' },
    { k: 'talkMinPerAgentDay', label: 'Conversation\npar jour', f: hmin, kind: 'pct', talk: true, opt: true, tip: 'Temps de conversation / jours de l\'agent' },
    { k: 'caPerHour', label: 'CA par heure\navec l\'agent', f: eur, kind: 'pct', money: true, tip: 'CA / heures en appel de l\'agent' },
    { k: 'costPerTalkMin', label: 'Coût par minute\nde conversation', f: eur2, kind: 'pct', money: true, talk: true, opt: true, tip: 'Sa part du coût du centre / ses minutes de conversation' },
    { k: 'caPerCall', label: 'CA par\nappel', f: eur2, kind: 'pct', money: true, opt: true, tip: 'CA / appels' },
    { k: 'avgAgent', label: 'Avec l\'agent', f: ms, kind: 'pct', strong: true, tip: 'Temps moyen avec l\'agent, par appel fini' },
    { k: 'avgTalk', label: 'dont\nconversation', f: ms, kind: 'pct', talk: true, opt: true, tip: 'Temps avec l\'agent hors mise en attente' },
    { k: 'avgPause', label: 'dont client\nen pause', f: ms, kind: 'pct', talk: true, tip: 'Le client mis en pause par l\'agent pendant l\'appel' },
    { k: 'avgTransfer', label: 'Transfert', f: ms, kind: 'pct', opt: true, tip: 'Vers la marque' },
    { k: 'agentShare', label: 'Part\navec l\'agent', f: pc, kind: 'pt', opt: true, tip: 'Temps avec l\'agent, en part de la durée totale' },
    { k: 'score', label: 'Score\naudio', f: sc, kind: 'abs2', sense: 'bad-down', q: true, tip: 'Score audio moyen de ses appels mesurés, sur 4,4 ; écart en points de score' },
    { k: 'degraded', label: 'Dégradés', f: nf, kind: 'pct', sense: 'bad-up', avg: 'add', q: true, opt: true, tip: 'Appels au score inférieur à 3,1' },
]
// Dans le temps : les mêmes colonnes pour chaque centre
export const TM = [
    { k: 'agentsPerDay', label: 'Agents', f: n1, kind: 'pct', tip: 'Agents qui ont décroché au moins un appel ; semaine et heure par heure sur plusieurs jours : moyenne par jour travaillé du centre' },
    { k: 'calls', label: 'Appels', f: nf, kind: 'pct', tip: 'Appels du centre ; heure par heure sur plusieurs jours : moyenne par jour travaillé du centre' },
    { k: 'callsPerAgentDay', label: 'Appels\npar agent', f: n1, kind: 'pct', opt: true, tip: 'Appels / agents (sur plusieurs jours : / journées-agent)' },
    { k: 'payout', label: 'CA', f: eur, kind: 'pct', money: true, tip: 'Ce que rapportent les appels ; heure par heure sur plusieurs jours : moyenne par jour travaillé du centre' },
    { k: 'avgAgent', label: 'Avec\nl\'agent', f: ms, kind: 'pct', strong: true, tip: 'Temps moyen avec l\'agent, par appel fini' },
    { k: 'caPerAgentDay', label: 'CA\npar agent', f: eur, kind: 'pct', money: true, opt: true, tip: 'CA / agents (sur plusieurs jours : / journées-agent)' },
    { k: 'caPerHour', label: 'CA par heure\navec l\'agent', f: eur, kind: 'pct', money: true, opt: true, tip: 'CA / heures avec l\'agent' },
    { k: 'agentShare', label: 'Part\navec l\'agent', f: pc, kind: 'pt', opt: true, tip: 'Temps avec l\'agent, en part de la durée totale' },
]
// Fenêtre d'un agent
export const AD = [
    { k: 'calls', label: 'Appels', f: nf, kind: 'pct', avg: 'add', gs: true },
    { k: 'payout', label: 'CA', f: eur, kind: 'pct', avg: 'add', money: true },
    { k: 'caPerHour', label: 'CA par heure\navec l\'agent', f: eur, kind: 'pct', gs: true, money: true, tip: 'CA / heures en appel' },
    { k: 'avgAgent', label: 'Avec l\'agent', f: ms, kind: 'pct', gs: true, strong: true },
    { k: 'avgTalk', label: 'dont\nconversation', f: ms, kind: 'pct', talk: true },
    { k: 'avgPause', label: 'dont client\nen pause', f: ms, kind: 'pct', talk: true },
    { k: 'avgTransfer', label: 'Transfert', f: ms, kind: 'pct' },
    { k: 'agentShare', label: 'Part\navec l\'agent', f: pc, kind: 'pt' },
    { k: 'talkMin', label: 'Conversation', f: hmin, kind: 'pct', avg: 'add', gs: true, talk: true, tip: 'Temps de conversation, pauses et transferts exclus' },
    { k: 'score', label: 'Score\naudio', f: sc, kind: 'abs2', sense: 'bad-down', gs: true, q: true, tip: 'Score audio moyen de ses appels mesurés, sur 4,4 ; écart en points de score' },
    { k: 'degraded', label: 'Dégradés', f: nf, kind: 'pct', sense: 'bad-up', avg: 'add', q: true },
]

/** Agent moyen d'un centre (base de l'écart d'un agent) : colonnes additives / agents, les autres = valeur du centre. */
export function averageAgent(cm, cols) {
    if (!cm) return null
    const o = { ...cm }
    // Jours d'un agent : ses journées-agent ; l'agent moyen a les journées-agent du centre / ses agents
    for (const c of cols) if (c.avg === 'add') o[c.k] = !cm.agents ? null : c.k === 'days' ? cm.agentDays / cm.agents : cm[c.k] == null ? null : cm[c.k] / cm.agents
    return o
}

/** En-têtes de groupe d'une liste de colonnes (tr.grp de ModelTable). */
export function groupsOf(cols, names) {
    const out = []
    let i = 0
    while (i < cols.length) {
        const g = cols[i].grp
        let n = 1
        if (g) while (cols[i + n]?.grp === g) n++
        out.push({ label: g ? names[g] ?? '' : '', span: n, gs: cols[i].gs })
        i += n
    }
    return out
}
