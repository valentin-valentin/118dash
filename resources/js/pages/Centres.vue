<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { ChevronRight, Download, FileText, RotateCw } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import DayStepper from '@/components/kit/DayStepper.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FormRow from '@/components/kit/FormRow.vue'
import ListTable from '@/components/kit/ListTable.vue'
import ModelTable from '@/components/kit/ModelTable.vue'
import MonthStepper from '@/components/kit/MonthStepper.vue'
import Notice from '@/components/kit/Notice.vue'
import RangeStepper from '@/components/kit/RangeStepper.vue'
import SearchField from '@/components/kit/SearchField.vue'
import SelectField from '@/components/kit/SelectField.vue'
import WeekStepper from '@/components/kit/WeekStepper.vue'
import ColumnsMenu from '@/components/centres/ColumnsMenu.vue'
import SkeletonTable from '@/components/centres/SkeletonTable.vue'
import { useFilters } from '@/composables/useFilters'
import { useUrlParam } from '@/composables/useUrlParam'
import { agentFull } from '@/lib/calls'
import {
    AD, AG, B1, B2, B3, TM, WD, ZERO, addDays, addSums, averageAgent, cellOf, groupsOf, isoWeek, longDate, metrics,
    mondayOf, mondayOfDate, monthName, nf, parse, periodOf, prevMonth, monthEnd, spanLabel,
} from '@/lib/centres'

/**
 * Centres : ce que rapporte chaque centre une fois son coût payé (Rentabilité), ce qu'il produit par agent (Productivité),
 * comment se passe un appel (Déroulé d'un appel), ses agents comparés à l'agent moyen du centre (Agents), jour par jour et
 * heure par heure (Dans le temps) ; rapport PDF pour les centres et export CSV.
 * Plan : docs/refonte/centres/plan.md. Chiffres : GET /data/callcenters (sommes) ; la page fait les rapports et les écarts.
 */

// ─── Période et réglages (dans l'adresse) ────────────────────────────────────
const props = defineProps({
    today: { type: String, required: true },
    now: { type: String, default: null },
    centers: { type: Object, required: true },
    remote: { type: Array, required: true },
})
const today = props.today
const KEYS = Object.keys(props.centers)
const LBL = props.centers
const { filters: f } = useFilters(
    { period: 'month', date: today, week: isoWeek(today), month: today.slice(0, 7), from: addDays(today, -27), to: today, cmp: 'delta', centre: '', q: '', sort: 'calls', dir: 'desc', cols: [], time: 'day', now: '' },
    () => load(),
)
const P = computed(() => periodOf(f, today))
const setPeriod = (p) => {
    if (p === f.period) return
    // Le pas à pas garde le moment affiché : la semaine ou le mois du jour choisi, et inversement
    const anchor = f.period === 'day' ? f.date : f.period === 'week' ? mondayOf(f.week) : f.period === 'month' ? `${f.month}-01` : f.from
    const a = anchor > today ? today : anchor
    if (p === 'day') f.date = f.period === 'day' ? f.date : P.value.last
    if (p === 'week') f.week = isoWeek(a)
    if (p === 'month') f.month = a.slice(0, 7)
    if (p === 'range') { f.from = P.value.from; f.to = P.value.last }
    f.period = p
}

// ─── Données ─────────────────────────────────────────────────────────────────
// snap : la période des chiffres affichés (pendant un chargement, la page garde les chiffres d'avant sous leur propre période)
const R = reactive({ data: null, snap: null, error: '', loading: false, key: '' })
let seq = 0
const keyOf = () => [P.value.from, P.value.to, f.now].join('|')
const q0 = () => (f.now ? { now: f.now } : {})
async function getJson(url, q) {
    const r = await fetch(`${url}?${new URLSearchParams(q)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
    if (!r.ok) throw new Error(`HTTP ${r.status}`)
    return r.json()
}
async function load(force = false) {
    const key = keyOf()
    if (!force && key === R.key && R.data) return
    const n = ++seq
    R.loading = true
    R.error = ''
    try {
        const p = P.value
        const j = await getJson('/data/callcenters', { from: p.from, to: p.to, prev_from: p.pfrom, prev_to: p.pto, ...q0() })
        if (n !== seq) return
        R.data = j
        R.snap = { ...p, kind: f.period, month: f.month, date: f.date }
        R.key = key
    } catch (e) {
        if (n !== seq) return
        R.error = e.message || 'erreur inconnue'
        console.error('Centres : chargement des chiffres', e)
        // Autre période que celle affichée : ses chiffres ne restent pas sous le nom de la nouvelle
        if (R.key !== key) Object.assign(R, { data: null, snap: null, key: '' })
    } finally {
        if (n === seq) R.loading = false
    }
}
onMounted(() => load())
const refresh = () => load(true)

// ─── Libellés de période et de comparaison (période des chiffres affichés) ──
const Q = computed(() => R.snap ?? { ...P.value, kind: f.period, month: f.month, date: f.date })
const isDay = computed(() => Q.value.kind === 'day')
const until = computed(() => R.data?.until ?? null)
const vsLabel = computed(() => {
    const p = Q.value
    // Premier chargement d'une période en cours : la coupe n'est pas encore connue, la comparaison l'est
    const live = !!until.value || (!R.data && P.value.live)
    if (p.kind === 'day') return `vs ${longDate(p.pfrom)}${until.value ? `, jusqu'à ${until.value}` : ''}`
    const egal = live ? ', à jour et heure égaux' : ''
    if (p.kind === 'week') return `vs semaine du ${longDate(p.pfrom).split(' ').slice(1).join(' ')}${egal}`
    if (p.kind === 'month') return `vs ${monthName(prevMonth(p.month))}${egal}`
    return `vs ${spanLabel(p.pfrom, p.pto)}${egal}`
})

// Période d'une fenêtre (sous-titre, en minuscules, une seule forme) : « lundi 19 octobre », « octobre 2026 », « 12 – 18 oct. » ;
// période en cours : jusqu'où vont les chiffres, « 1er – 19 oct., jusqu'à 16:39 » (D12, O8)
function periodTxt(from, to) {
    const live = to >= today && from <= today
    const last = to > today ? today : to
    const cut = live && until.value ? `, jusqu'à ${until.value}` : ''
    if (from === to) return `${longDate(from)}${cut}`
    if (!live && from.slice(8) === '01' && to === monthEnd(from.slice(0, 7))) return `${monthName(from)} ${from.slice(0, 4)}`
    return `${spanLabel(from, last)}${cut}`
}

// Nombre dans une phrase : espace insécable ordinaire entre les milliers (l'espace fine de toLocaleString ne se voit pas en
// chiffres proportionnels : « 1055 » au lieu de « 1 055 », D4, O3)
const nt = (n) => nf(n).replace(/\u202f/g, '\u00a0')

// Période comparée sans aucun appel : dit dans le sous-titre (pas d'écart)
const vsTxt = computed(() => (V.value && V.value.prev.s.total.calls + V.value.prev.s.none.calls === 0 ? `${vsLabel.value} : aucun appel` : vsLabel.value))

// ─── Vue : sommes → mesures ───────────────────────────────────────────────────
const V = computed(() => {
    const d = R.data
    if (!d) return null
    const mk = (side) => {
        const s = d[side]
        const noRev = s.total.reverse_n + s.none.reverse_n === 0 && s.total.calls + s.none.calls > 0
        const cost = (k) => s.costs[k]?.amount ?? null
        const costs = KEYS.map(cost)
        const total = costs.every((c) => c != null) ? costs.reduce((a, c) => a + c, 0) : null
        const c = Object.fromEntries(KEYS.map((k) => [k, metrics(s.centers[k], { cost: cost(k), noRev })]))
        return {
            s, noRev, c,
            total: metrics(s.total, { cost: total, noRev }),
            // Remote coûte 0 € (config), sauf si le coût de Madagascar n'est pas renseigné : « — » comme lui (A8)
            remote: s.remote ? metrics(s.remote, { cost: cost('madagascar') == null ? null : 0, noRev }) : null,
            none: metrics(s.none, { noRev }),
            estimated: KEYS.some((k) => s.costs[k]?.estimated),
            costMissing: KEYS.some((k) => !s.costs[k]),
        }
    }
    const cur = mk('cur')
    const prev = mk('prev')
    const v = {
        cur, prev,
        empty: cur.s.total.calls + cur.s.none.calls === 0,
        noCentre: cur.s.total.calls === 0,
        talk: cur.s.total.phone_n > 0,
        quality: cur.s.total.q_n > 0,
        prevQuality: prev.s.total.q_n > 0,
        coverage: cur.total.coverage,
        // Appels des centres dont le CA, ou le reverse, n'est pas encore calculé (fenêtres de voxnode118) : dit avec sa base,
        // jamais estimé ; leurs montants ne sont pas comparés (cellOf). Sans centre n'y est pas (N10)
        caWait: cur.s.total.ca_wait,
        revWait: cur.s.total.rev_wait,
    }
    return v
})

// Colonnes facultatives choisies, par bloc (« b1:caPerCall » dans l'adresse)
const colsOf = (b) => computed({ get: () => f.cols.filter((x) => x.startsWith(`${b}:`)).map((x) => x.slice(b.length + 1)), set: (v) => { f.cols = [...f.cols.filter((x) => !x.startsWith(`${b}:`)), ...v.map((x) => `${b}:${x}`)] } })
const cols1 = colsOf('b1')
const cols3 = colsOf('b3')
const colsA = colsOf('ag')
const colsT = colsOf('tm')
const menus = reactive({ b1: false, b3: false, ag: false, tm: false })
const optItems = (list, ok = () => true) => list.filter((c) => c.opt && ok(c)).map((c) => ({ k: c.k, label: c.label.replace('\n', ' ') }))
const shown = (list, chosen, ok = () => true) => list.filter((c) => ok(c) && (!c.opt || chosen.includes(c.k)))

// Téléphone (≤ 900 px) : Rentabilité met sa réponse juste après le nom ; Dans le temps montre un centre à la fois
const narrow = ref(false)
// Fenêtres au téléphone (≤ 600 px, libellés au-dessus) : un choix qui ne tient pas sur la largeur (Période, Agents) passe en
// liste, aucune option n'est coupée ni cachée (O2)
const phone = ref(false)
let mq = null
let mq6 = null
const onMq = () => { narrow.value = !!mq?.matches; phone.value = !!mq6?.matches }
onMounted(() => { mq = window.matchMedia('(max-width: 900px)'); mq6 = window.matchMedia('(max-width: 600px)'); onMq(); mq.addEventListener('change', onMq); mq6.addEventListener('change', onMq) })
onBeforeUnmount(() => { mq?.removeEventListener('change', onMq); mq6?.removeEventListener('change', onMq) })

// État vide : la période d'avant, dans la phrase (kit : lien dans une phrase, sans chevron, N3)
const backLabel = computed(() => ({ day: 'Jour précédent', week: 'Semaine précédente', month: 'Mois précédent' })[f.period] ?? 'Période précédente')
function stepBack() {
    if (f.period === 'day') f.date = addDays(f.date, -1)
    else if (f.period === 'week') f.week = isoWeek(addDays(mondayOf(f.week), -7))
    else if (f.period === 'month') f.month = prevMonth(f.month)
    else { const p = P.value; f.to = addDays(p.from, -1); f.from = p.pfrom }
}

// ─── Blocs 1 à 3 : une rangée par centre ─────────────────────────────────────
// Colonne Centre de même largeur dans les trois tableaux empilés (T10) ; colonnes de chiffres de même largeur, qui ne dépendent
// pas des valeurs : rien ne bouge en changeant de période, de mode ou pendant un chargement (D5, D8)
const LW = '180px'
// Largeur de chaque colonne de chiffres (px) : le plus large des deux, en-tête coupé à l'endroit voulu ou valeur du pire cas
// (montant à 7 chiffres sur des dates longues) ; 108 px par défaut. Si le tableau est plus étroit que la carte, le reste se
// partage au prorata ; plus large, il défile dans sa carte.
const CW = {
    costPerTalkMin: 132, measuredShare: 132, caOverCost: 116,
    agents: 80, agentsPerDay: 96, agentHours: 116, callsPerAgentDay: 92, caPerAgentDay: 96, talkMinPerAgentDay: 112, caPerHour: 116,
    avgWait: 88, avgAgent: 104, avgTalk: 108, avgPause: 100, avgTransfer: 92, avgTotal: 80, agentShare: 100, waitShare: 96, transferShare: 96, score: 80, degraded: 92, degradedShare: 88, measured: 92,
}
// Largeur des cartes (toutes de la même largeur) : un tableau plus étroit que sa carte élargit ses colonnes de chiffres au
// prorata, la colonne Centre garde sa largeur (le navigateur, lui, élargirait aussi la 1re colonne : T10)
const cardEl = ref(null)
const cardW = ref(0)
let cro = null
onMounted(() => { cro = new ResizeObserver(([e]) => (cardW.value = e.contentRect.width)); watch(cardEl, (el) => { cro.disconnect(); if (el) cro.observe(el) }, { immediate: true }) })
onBeforeUnmount(() => cro?.disconnect())
function fitW(ws, lw) {
    const sum = ws.reduce((a, w) => a + w, 0)
    const k = cardW.value > lw + sum ? (cardW.value - lw) / sum : 1
    return ws.map((w) => `${Math.floor(w * k * 10) / 10}px`)
}
const colW = (c) => CW[c.k] ?? 108
const daysTxt = (n) => (isDay.value ? undefined : n ? `${nf(n)} jour${n > 1 ? 's' : ''} travaillé${n > 1 ? 's' : ''}` : 'aucun jour travaillé')
const FIRST_TIP = 'Jour travaillé : jour avec au moins un appel décroché par le centre'
function centreRows(cols, { withNone = false, onlyNone = new Set() } = {}) {
    const v = V.value
    const mode = f.cmp
    // Période comparée sans aucun appel : pas d'écart, mais la seconde ligne reste réservée (rangées de même hauteur, T17)
    const none = v.prev.s.total.calls + v.prev.s.none.calls === 0 ? ' ' : ''
    const cells = (x, y, opts = {}) => cols.map((c) => {
        if (opts.only && !opts.only.has(c.k)) return { v: '—', c: none, cls: c.gs ? 'gs' : '' }
        const cc = cellOf(c, x, y, mode)
        return { ...cc, c: cc.c || none, cls: [c.gs && 'gs', c.strong && 'strong'].filter(Boolean).join(' ') }
    })
    // Total des trois centres : Sans centre n'y est pas, le libellé le dit (N4)
    const rows = [{ key: 'total', cls: 'r-total', label: 'Total des centres', ltip: 'Madagascar, Lamia et Maroc ensemble, sans Sans centre', strong: true, cells: cells(v.cur.total, v.prev.total) }]
    for (const k of KEYS) {
        rows.push({ key: k, label: LBL[k], sub: daysTxt(v.cur.s.centers[k].days), ltip: `${LBL[k]} · ${FIRST_TIP}`, link: k, cells: cells(v.cur.c[k], v.prev.c[k]) })
        // Sous-ligne : les agents de Remote actifs sur la période (la colonne Agents les compte) ; la liste de la configuration
        // est dans l'infobulle (D11, tour 3 : « dedi005, dedi015 » sous « 1 agent »)
        if (k === 'madagascar' && v.cur.remote) rows.push({ key: 'remote', label: 'dont Remote', sub: remoteOn.value.join(', ') || undefined, ltip: `Agents à distance de Madagascar : ${props.remote.join(', ')}`, lcls: 'in', link: 'madagascar', cells: cells(v.cur.remote, v.prev.remote) })
    }
    if (withNone) rows.push({ key: 'none', cls: 'r-plain sun', label: 'Sans centre', sub: 'appels sans agent d\'un centre', ltip: 'Appels sans agent d\'un centre (non décrochés, numéro court), hors du Total des centres. Total des centres + Sans centre = Total du tableau jour par jour du Dashboard', cells: cells(v.cur.none, v.prev.none, { only: onlyNone }) })
    return rows
}
const remoteOn = computed(() => (V.value?.cur.s.agents ?? []).filter((a) => props.remote.includes(a.agent) && a.answered > 0).map((a) => a.agent).sort())
// Colonnes de chaque bloc, connues avant les chiffres : le squelette du chargement a les vrais en-têtes (D11)
const headOf = (cols, wOf, lw) => cols.map((c, i, a) => ({ label: c.label, w: fitW(a.map(wOf), parseInt(lw))[i], tip: c.tip, cls: c.gs ? 'gs' : '' }))
const b1Cols = computed(() => {
    const cols = shown(B1, cols1.value)
    // Téléphone : la réponse à la question 1 (Après coût du centre, En % du CA) juste après le nom, sans retirer de colonne (O10)
    const first = (c) => c.k === 'after' || c.k === 'afterPct'
    return narrow.value ? [...cols.filter(first), ...cols.filter((c) => !first(c))] : cols
})
const b2Cols = computed(() => {
    const v = V.value
    const cols = B2.filter((c) => (!c.multi || !isDay.value) && (!c.talk || !v || v.talk))
    // Téléphone : les groupes (par agent et par jour, par heure) d'abord, leur nom visible sans défiler (D10)
    return narrow.value ? [...cols.filter((c) => c.grp), ...cols.filter((c) => !c.grp)] : cols
})
const b2Groups = computed(() => groupsOf(b2Cols.value, { day: isDay.value ? 'Par agent' : 'Par agent et par jour', hour: 'Par heure avec l\'agent' }))
const b3Ok = (c) => !V.value || ((!c.talk || V.value.talk) && (!c.q || V.value.quality))
// Téléphone : le groupe Qualité audio est hors de l'écran au départ ; pas de rangée de groupe (en-tête de 48 px), « Score » devient
// « Score audio » (N6, tour 3, comme Productivité au tour 2)
const b3Cols = computed(() => shown(B3, cols3.value, b3Ok).map((c) => (narrow.value && c.k === 'score' ? { ...c, label: 'Score\naudio' } : c)))
const b3Groups = computed(() => (narrow.value ? null : groupsOf(b3Cols.value, { q: 'Qualité audio' })))
const CENTRE_SK = [{ label: 'Total des centres', cls: 'r-total' }, ...KEYS.flatMap((k) => (k === 'madagascar' && props.remote.length ? [{ label: LBL[k] }, { label: 'dont Remote', lcls: 'in' }] : [{ label: LBL[k] }]))]
const sk1 = computed(() => ({ cls: 'nwl pin', lw: LW, first: 'Centre', groups: null, cols: headOf(b1Cols.value, colW, LW), rows: [...CENTRE_SK, { label: 'Sans centre', cls: 'r-plain sun' }] }))
const sk2 = computed(() => ({ cls: 'nwl pin', lw: LW, first: 'Centre', groups: b2Groups.value, cols: headOf(b2Cols.value, colW, LW), rows: CENTRE_SK }))
const sk3 = computed(() => ({ cls: 'nwl pin', lw: LW, first: 'Centre', groups: b3Groups.value, cols: headOf(b3Cols.value, colW, LW), rows: CENTRE_SK }))
// Coût d'une partie de mois : le calcul de chaque centre dans l'infobulle de Coût du centre (même règle pour la période comparée)
function costTip(s) {
    const parts = KEYS.filter((k) => s.costs[k]?.estimated && s.costs[k].parts?.some((p) => p.monthly))
    if (!parts.length) return null
    const calc = (k) => s.costs[k].parts.map((p) => `${nt(p.monthly)} € × ${nf(p.days, p.days % 1 ? 1 : 0)} / ${p.month_days} j`).join(' + ')
    return `Coût de la période au prorata du temps écoulé (jours du calendrier, travaillés ou non) : ${parts.map((k) => `${LBL[k]} ${calc(k)}`).join(' ; ')}`
}
const block1 = computed(() => {
    const v = V.value
    if (!v || v.empty) return null
    const cols = b1Cols.value
    // Montants en attente : sur les appels des centres, avec leur base (O1, N10) ; rien si les centres n'ont aucun appel
    const n = v.cur.s.total.calls
    const ap = (x) => `${nt(x)} appel${x > 1 ? 's' : ''}`
    const ca = n ? v.caWait : 0
    const rev = n ? v.revWait : 0
    // Sous le tableau, pas dans le sous-titre : le titre du bloc tient sur une ligne à 1 280 px (D4, tour 3)
    const wait = ca && rev ? `CA en attente de calcul pour ${ap(ca)}, reverse pour ${nt(rev)}, sur ${nt(n)} : leurs écarts sont marqués « ≈ ».` : ca || rev ? `${ca ? 'CA' : 'Reverse'} en attente de calcul pour ${ap(ca || rev)} sur ${nt(n)} : leurs écarts sont marqués « ≈ ».` : ''
    return {
        // Coût au prorata d'une partie de mois : dit dans l'infobulle de Coût du centre (P4), pas dans le sous-titre
        sub: vsTxt.value,
        t: { cols: headOf(cols, colW, LW).map((h, i) => (cols[i].k !== 'cost' ? h : { ...h, tip: v.cur.costMissing ? 'Coût non renseigné pour ce mois' : costTip(v.cur.s) ?? h.tip })), first: 'Centre', cls: 'nwl pin', lw: LW, groups: null, rows: centreRows(cols, { withNone: true, onlyNone: new Set(['calls', 'payout', 'reverse', 'benefit']) }) },
        note: v.cur.noRev ? 'Reverse non renseigné sur cette période.' : wait,
    }
})
const block2 = computed(() => {
    const v = V.value
    if (!v || v.noCentre) return null
    return { t: { cls: 'nwl pin', lw: LW, cols: headOf(b2Cols.value, colW, LW), first: 'Centre', groups: b2Groups.value, rows: centreRows(b2Cols.value) } }
})
const block3 = computed(() => {
    const v = V.value
    if (!v || v.noCentre) return null
    const cols = b3Cols.value
    return {
        sub: `${vsTxt.value}${v.talk ? ` · conversation et pause mesurées sur ${nf(v.coverage, 1)} % des appels décrochés` : ''}`,
        t: { cols: headOf(cols, colW, LW), first: 'Centre', cls: 'nwl pin', lw: LW, groups: b3Groups.value, rows: centreRows(cols) },
        menu: optItems(B3, b3Ok),
    }
})
// Note des mesures absentes (D12) : une phrase qui tient en une ligne
const missNote = computed(() => {
    const v = V.value
    if (!v || v.noCentre) return ''
    if (!v.quality && !v.talk) return 'Qualité audio, conversation et pause non mesurées sur cette période.'
    if (!v.quality) return 'Qualité audio non mesurée sur cette période.'
    if (!v.talk) return 'Conversation et pause non mesurées sur cette période.'
    // Sorti du sous-titre (D4, tour 3) : le titre du bloc tient sur une ligne
    if (!v.prevQuality) return 'Qualité audio non mesurée sur la période comparée : pas d\'écart.'
    return ''
})
const agentsEl = ref(null)
function pickCentre(k, instant = false) {
    f.centre = k
    nextTick(() => agentsEl.value?.scrollIntoView({ behavior: instant ? 'auto' : 'smooth', block: 'start' }))
}

// ─── Bloc 4 : agents ──────────────────────────────────────────────────────────
const sort = computed({ get: () => ({ k: f.sort, dir: f.dir }), set: (s) => { f.sort = s.k; f.dir = s.dir } })
const DAY_OFF = new Set(['days', 'callsPerAgentDay', 'caPerAgentDay', 'talkMinPerAgentDay'])
const agentCols = computed(() => {
    const v = V.value
    const ok = (c) => (!c.talk || v?.talk) && (!c.q || v?.quality)
    // Vue Jour (D8) : Jours vaut 1 et « par jour » répète la journée : colonnes retirées (CA de la journée : facultatif)
    const cols = shown(AG, colsA.value, (c) => ok(c) && !(isDay.value && DAY_OFF.has(c.k)))
    // Téléphone : Jours (presque toujours le même nombre) après les chiffres, la colonne triée visible sans défiler (D12)
    return narrow.value ? [...cols.filter((c) => c.k !== 'days'), ...cols.filter((c) => c.k === 'days')] : cols
})
const agentRows = computed(() => {
    const v = V.value
    if (!v) return null
    const s = v.cur.s
    const remote = new Set(props.remote)
    const rows = (s.agents ?? []).map((a) => {
        const ck = a.ck
        const c = s.centers[ck]
        const cost = s.costs[ck]?.amount ?? null
        const base = c ? c.agent_days - (ck === 'madagascar' && s.remote ? s.remote.agent_days : 0) : 0
        const myCost = cost == null ? null : remote.has(a.agent) ? 0 : base ? (cost * a.agent_days) / base : null
        const m = metrics(a, { cost: myCost, noRev: v.cur.noRev })
        m.days = a.days
        // Seul agent de son centre : l'agent moyen, c'est lui ; pas d'écart (N9, O6)
        const alone = (c?.agents ?? 0) <= 1
        return { agent: a.agent, ck, remote: remote.has(a.agent), m, alone, avg: alone ? null : averageAgent(v.cur.c[ck], AG) }
    })
    const needle = f.q.trim().toLowerCase()
    const list = rows.filter((r) => (!f.centre || r.ck === f.centre) && (!needle || agentFull(r.agent).toLowerCase().includes(needle)))
    const dir = f.dir === 'asc' ? 1 : -1
    const val = (r) => (f.sort === 'agent' ? r.agent : r.m[f.sort])
    // « Tous » : tous les agents triés ensemble (le centre est dans la sous-ligne) : un tri qui saute d'un centre à l'autre
    // paraîtrait faux (O2) ; chaque écart reste celui de l'agent à son propre centre
    list.sort((a, b) => {
        const x = val(a)
        const y = val(b)
        if (x == null && y == null) return a.agent.localeCompare(b.agent)
        if (x == null) return 1
        if (y == null) return -1
        return (typeof x === 'string' ? x.localeCompare(y) : x - y) * dir || a.agent.localeCompare(b.agent)
    })
    const cols = agentCols.value
    return list.map((r) => ({
        ...r,
        // Remote : agent de Madagascar, comparé à l'agent moyen de Madagascar, dit sur la rangée (N9, O4) ; « Remote » seul quand
        // le filtre dit déjà Madagascar, et au téléphone (une ligne, R4)
        sub: r.remote ? (f.centre || narrow.value ? 'Remote' : `${LBL[r.ck]} · Remote`) : !f.centre ? LBL[r.ck] : '',
        cells: Object.fromEntries(cols.map((c) => {
            const x = cellOf(c, r.m, r.avg, f.cmp, 'Agent moyen du centre', true)
            return [c.k, { ...x, c: x.v === '—' ? '' : x.c, tip: r.alone && c.kind ? 'Seul agent du centre : pas d\'agent moyen à qui le comparer' : x.tip }]
        })),
    }))
})
// Largeurs imposées (rien ne bouge d'une période à l'autre) ; en-têtes sur deux lignes voulues, comme les autres tableaux (D9)
const AGW = { agent: '180px', days: '80px', talkMinPerAgentDay: '112px', caPerHour: '116px', costPerTalkMin: '132px', avgAgent: '112px', avgTalk: '112px', avgPause: '104px', agentShare: '112px', after: '108px' }
// Agent à 180 px comme Centre, colonnes de chiffres à leur largeur ; carte plus large que le tableau (vue Jour) : le reste va à
// une colonne vide à droite, pas au nom ni aux chiffres (N2 : 426 px de vide entre un nom et son premier chiffre, puis des
// colonnes de 200 px) ; téléphone : Agent à 132 px, comme la colonne figée des centres
const agentTable = computed(() => {
    const lw = narrow.value ? 132 : 180
    // Base de comparaison des agents (pas la période comparée de la page) : dite dans l'infobulle de chaque colonne comparée
    const vsAvg = `l'agent moyen de ${f.centre ? LBL[f.centre] : 'son centre'}`
    const under = (c) => (!c.kind ? c.tip : `${c.tip} · ${f.cmp === 'prev' ? `sous la valeur : ${vsAvg}` : `écart vs ${vsAvg}`}`)
    const cols = [{ k: 'agent', label: 'Agent', l: true, sort: 'agent', dir0: 'asc', w: `${lw}px` }, ...agentCols.value.map((c) => ({ k: c.k, label: c.label, tip: under(c), sort: c.k, w: AGW[c.k] ?? '96px', cls: c.strong ? 'strong' : undefined }))]
    return cols
})
// Carte plus large que le tableau (vue Jour : 5 colonnes) : la carte prend la largeur du tableau (comme la grille de Service), sans colonne vide ni bande blanche à droite (D1, tour 3) ; sans rangée, la carte garde sa largeur pour le message
const agentFit = computed(() => !!agentRows.value?.length && cardW.value > agentTable.value.reduce((t, c) => t + parseInt(c.w), 0))
// Nombre d'agents de chaque choix de la bascule (.n du kit, N9)
const agentCount = (k) => (V.value ? (k ? V.value.cur.s.centers[k]?.agents ?? 0 : KEYS.reduce((t, x) => t + (V.value.cur.s.centers[x]?.agents ?? 0), 0)) : null)
const agentSub = computed(() => {
    const v = V.value
    if (f.centre && v) {
        const n = v.cur.s.centers[f.centre]?.agents ?? 0
        return `${nf(n)} agent${n > 1 ? 's' : ''} · vs l'agent moyen de ${LBL[f.centre]}`
    }
    return 'vs l\'agent moyen de son centre'
})
// Bascule de toute la page : la base de chaque bloc (les agents se comparent à l'agent moyen de leur centre)
const cmpTip = computed(() => `Sous chaque valeur, ${f.cmp === 'prev' ? 'la valeur comparée' : 'l\'écart'} : ${vsLabel.value} ; dans le bloc Agents, vs l'agent moyen de ${f.centre ? LBL[f.centre] : 'son centre'}`)
const agentEmpty = computed(() => (f.q.trim() ? `Aucun agent pour « ${f.q.trim()} ».` : 'Aucun agent sur cette période.'))

// ─── Bloc 5 : dans le temps ───────────────────────────────────────────────────
// Largeurs de chaque colonne d'un groupe de centre (en-tête coupé, CA d'une semaine ou écart « +248,6 % ») : les mêmes dans
// les trois groupes. 1re colonne à 134 px (« 28 – 30 sept. · 3 j ») : les 12 colonnes prennent 1 041 px, 180 px ne tiendraient pas dans la carte (N6)
// Agents à 87 px : « −100,0 % » sous un centre sans appel sur la rangée (zéros, D7 du tour 3), pris sur la 1re colonne, CA et Avec
// l'agent (somme inchangée : 1 176 px, la carte à 1 440)
const TLW = '134px'
const TW = { agentsPerDay: 87, calls: 84, payout: 94, avgAgent: 82, callsPerAgentDay: 92, caPerAgentDay: 92, caPerHour: 112, agentShare: 108 }
const tmCentre = ref(KEYS[0])
const timeView = computed(() => (isDay.value || f.time === 'hour' ? 'hours' : Q.value.days > 62 ? 'weeks' : 'days'))
const tmDef = computed(() => {
    // Agents : moyenne par jour travaillé, une décimale toujours ; un seul jour : un compte (A9)
    const tcols = shown(TM, colsT.value).map((c) => (c.k === 'agentsPerDay' && isDay.value ? { ...c, f: nf } : c))
    const centres = narrow.value ? [tmCentre.value] : KEYS
    const cols = centres.flatMap((k) => tcols.map((c, j) => ({ ...c, ck: k, gs: j === 0, grp: k })))
    // Téléphone : un centre à la fois, nommé par le sélecteur au-dessus : pas de rangée de groupe (O5)
    const groups = narrow.value ? null : centres.map((k) => ({ label: LBL[k], span: tcols.length, gs: true }))
    const first = timeView.value === 'hours' ? 'Heure' : timeView.value === 'weeks' ? 'Semaine' : 'Jour'
    return { cols, groups, head: { cls: 'pin nwl', lw: TLW, first, groups, cols: headOf(cols, (x) => TW[x.k] ?? 96, TLW) } }
})
const sk5 = computed(() => ({ ...tmDef.value.head, rows: Array.from({ length: 12 }, () => ({})) }))
const block5 = computed(() => {
    const v = V.value
    const d = R.data
    if (!v || v.noCentre || !d) return null
    const { cols } = tmDef.value
    const mode = f.cmp
    // Avec l'agent en gras sur toutes les rangées, comme dans les autres blocs (D5, N1). Centre sans appel sur la rangée : des
    // zéros (« 0 » gris, écart si la base en a), « — » seulement pour une mesure absente (règle des zéros du kit, D7, tour 3)
    const hourRow = timeView.value === 'hours' && isDay.value
    // one : rangée d'un seul jour, Agents y est un compte (un entier) ; une décimale seulement pour une moyenne (semaine, heures)
    const mkCells = (get, one = false) => cols.map((c0) => {
        const c = one && c0.k === 'agentsPerDay' ? { ...c0, f: nf } : c0
        const [x0, y] = get(c.ck)
        const x = x0 ?? { ...metrics(ZERO), agentsPerDay: 0 }
        // Une heure d'une seule journée : le CA par heure avec l'agent se calcule sur quelques minutes d'appel (bruit, O6)
        if (hourRow && c.k === 'caPerHour') return { v: '—', c: '', tip: 'Par heure : seulement sur la journée (bloc Productivité)' }
        const cc = cellOf(c, x, y, mode)
        return { ...cc, c: cc.v === '—' ? '' : cc.c, cls: c.strong ? 'strong' : undefined }
    })
    const by = (list, key) => {
        const m = new Map()
        for (const r of list) m.set(`${r[key]}|${r.ck}`, r)
        return m
    }
    const rows = []
    let sub
    let link = null
    if (timeView.value === 'hours') {
        const cur = by(d.cur.hours, 'hour')
        const prev = by(d.prev.hours, 'hour')
        const hours = [...new Set([...d.cur.hours, ...(isDay.value ? [] : d.prev.hours)].map((h) => h.hour))].sort((a, b) => a - b)
        const nowH = until.value && isDay.value ? Number(until.value.slice(0, 2)) : null
        const hm = (s, D) => {
            if (!s || !D) return null
            const m = metrics(s)
            return { ...m, agentsPerDay: s.agent_days / D, calls: s.calls / D, payout: s.payout / D }
        }
        for (const h of hours) {
            rows.push({
                // Heure en cours : comparée à la même heure de J-7, coupée à la même minute (le serveur coupe les deux, N5)
                key: `h${h}`, label: `${h} h`, ltip: h === nowH ? `${h} h – ${until.value}, comparé à J-7 jusqu'à ${until.value}` : `${h} h – ${h + 1} h`, now: h === nowH ? 'en cours' : undefined,
                cells: mkCells((k) => {
                    const D = isDay.value ? 1 : d.cur.centers[k].days
                    const Dp = isDay.value ? 1 : d.prev.centers[k].days
                    return [hm(cur.get(`${h}|${k}`), D), hm(prev.get(`${h}|${k}`), Dp)]
                }),
            })
        }
        sub = isDay.value ? `chaque heure vs ${longDate(Q.value.pfrom)}${until.value ? `, jusqu'à ${until.value}` : ''}` : `jour travaillé moyen · ${vsLabel.value}`
        link = { href: isDay.value ? `/service?period=day&date=${Q.value.date}` : '/service', label: 'Présence, dans Service' }
    } else {
        const cur = by(d.cur.days, 'date')
        const sh = by(d.shifted.days, 'date')
        const days = []
        for (let x = Q.value.from; x <= Q.value.last; x = addDays(x, 1)) days.push(x)
        const sumOf = (map, list, k) => { const xs = list.map((x) => map.get(`${x}|${k}`)).filter(Boolean); return xs.length ? metrics(addSums(xs)) : null }
        const dayRow = (x) => {
            const dt = parse(x)
            const any = KEYS.some((k) => cur.get(`${x}|${k}`))
            return {
                key: x, label: `${WD[dt.getDay()]} ${dt.getDate()}`, now: x === today && until.value ? 'en cours' : undefined,
                cls: dt.getDay() === 0 || !any ? 'sun' : undefined, link: `d:${x}`,
                cells: mkCells((k) => [sumOf(cur, [x], k), sumOf(sh, [addDays(x, -7)], k)], true),
            }
        }
        const weeks = new Map()
        for (const x of days) { const w = isoWeek(x); if (!weeks.has(w)) weeks.set(w, []); weeks.get(w).push(x) }
        const weekRow = (w, list, asLink) => ({
            key: w, cls: asLink ? undefined : 'r-week', label: `Semaine ${Number(w.slice(6))}`,
            sub: `${spanLabel(list[0], list[list.length - 1])}${list.length < 7 ? ` · ${list.length} j` : ''}`,
            link: asLink ? `w:${w}` : undefined,
            cells: mkCells((k) => [sumOf(cur, list, k), sumOf(sh, list.map((x) => addDays(x, -7)), k)]),
        })
        if (timeView.value === 'weeks') {
            for (const [w, list] of [...weeks.entries()].reverse()) rows.push(weekRow(w, list, true))
            sub = `chaque semaine vs S-1${until.value ? `, à jour et heure égaux` : ''}`
        } else if (Q.value.kind === 'week') {
            for (const x of [...days].reverse()) rows.push(dayRow(x))
            sub = 'chaque jour vs J-7'
        } else {
            for (const [w, list] of [...weeks.entries()].reverse()) {
                // Semaine d'un seul jour sur la période : la rangée de semaine répéterait celle du jour, chiffre pour chiffre ; seul
                // le jour reste (son lien, sa pastille « en cours ») (D9)
                if (list.length > 1) rows.push(weekRow(w, list, false))
                for (const x of [...list].reverse()) rows.push(dayRow(x))
            }
            sub = 'chaque jour vs J-7, chaque semaine vs S-1'
        }
    }
    // Mêmes largeurs dans chaque groupe de centre : une colonne tombe au même endroit d'un centre à l'autre (N3)
    return { sub, link, t: { ...tmDef.value.head, rows, empty: 'Aucun appel sur cette période.' } }
})
function onTimeRow(k) {
    if (k.startsWith('d:')) router.visit(urlWith({ period: 'day', date: k.slice(2) }))
    else if (k.startsWith('w:')) router.visit(urlWith({ period: 'week', week: k.slice(2) }))
}
// Adresse de la page avec d'autres réglages (Retour ramène à la vue d'avant, D17)
function urlWith(o) {
    const q = new URLSearchParams(window.location.search)
    for (const [k, v] of Object.entries(o)) q.set(k, v)
    return `/callcenters?${q}`
}

// ─── Fenêtre d'un agent ───────────────────────────────────────────────────────
// Une seule base de comparaison dans la fenêtre : la période comparée de la page (vue Jour : J-7 pour la journée et chaque
// heure) ; la comparaison à l'agent moyen reste dans le tableau Agents, d'où l'on vient (D5, tour 3). Titre et sous-titre tirés
// de la période de la page : mêmes mots en chargement, en erreur et une fois chargée (N1, tour 3).
const AW = reactive({ open: false, agent: '', ck: '', remote: false, data: null, error: '', missing: false })
let aseq = 0
async function openAgent(r) {
    const q = Q.value
    Object.assign(AW, { open: true, agent: r.agent, ck: r.ck, remote: r.remote, data: null, error: '', missing: false })
    const n = ++aseq
    try {
        const j = await getJson('/data/callcenters/agent', { agent: r.agent, from: q.from, to: q.to, prev_from: q.pfrom, prev_to: q.pto, grain: isDay.value ? 'hour' : 'day', ...q0() })
        if (n === aseq) AW.data = j
    } catch (e) {
        if (n === aseq) AW.error = e.message || 'erreur inconnue'
    }
}
const retryAgent = () => openAgent({ agent: AW.agent, ck: AW.ck, remote: AW.remote })
// L'agent ouvert est dans l'adresse (?agent=) : un lien copié ou un rechargement rouvre sa fenêtre sur la même période, dès
// la première lecture des chiffres ; agent absent du tableau : la fenêtre le dit
const urlAgent = useUrlParam('agent', () => (AW.open ? AW.agent : null))
if (urlAgent) {
    const stop = watch(agentRows, (rows) => {
        if (!rows) return
        stop()
        const r = rows.find((x) => x.agent === urlAgent)
        if (r) openAgent(r)
        else Object.assign(AW, { open: true, agent: urlAgent, ck: '', remote: false, data: null, error: '', missing: true })
    })
}
// Largeurs fixes : le squelette du chargement a les mêmes colonnes, la fenêtre ne change pas de forme à l'arrivée (N8, tour 3)
const ADW = { calls: 80, payout: 88, caPerHour: 116, avgAgent: 112, avgTalk: 112, avgPause: 104, avgTransfer: 92, agentShare: 112, talkMin: 120, score: 80, degraded: 92 }
const ALW = '132px'
const winCols = computed(() => {
    const v = V.value
    return AD.filter((c) => (!c.talk || !v || v.talk) && (!c.q || !v || v.quality))
})
const agentHead = computed(() => {
    const hour = isDay.value
    const weeks = !hour && Q.value.days > 62
    const step = hour ? 'heure par heure' : weeks ? 'semaine par semaine' : 'jour par jour'
    const base = hour ? `journée et chaque heure ${vsLabel.value}` : `total ${vsLabel.value} · ${weeks ? 'chaque semaine vs S-1' : 'chaque jour vs J-7'}`
    // Pas de filet : la fenêtre n'a pas de groupes (R3)
    const cols = winCols.value.map((c) => ({ label: c.label, tip: c.tip, w: `${ADW[c.k] ?? 96}px` }))
    return { title: `${agentFull(AW.agent)}, ${step}`, sub: `${LBL[AW.ck] ?? ''}${AW.remote ? ' · Remote' : ''} · ${periodTxt(Q.value.from, Q.value.to)}\n${base}`, first: hour ? 'Heure' : weeks ? 'Semaine' : 'Jour', cols }
})
const agentSk = computed(() => ({ cls: 'pin', lw: ALW, first: agentHead.value.first, groups: null, cols: agentHead.value.cols, rows: [{ label: isDay.value ? 'Journée' : 'Total', cls: 'r-total' }, ...Array.from({ length: 10 }, () => ({}))] }))
const agentWin = computed(() => {
    const v = V.value
    const head = agentHead.value
    if (!AW.data || !v) return { ...head, t: null }
    const cols = winCols.value
    const mode = f.cmp
    const hour = isDay.value
    const mk = (x, y, base, perHour = false) => cols.map((c) => {
        // Une heure : le CA par heure avec l'agent se calcule sur quelques minutes d'appel (248 € pour 4 €) : seulement sur la
        // journée (O6, tour 3)
        if (perHour && c.k === 'caPerHour') return { v: '—', c: '', tip: 'Par heure : seulement sur la journée' }
        const cc = cellOf(c, x, y, mode, base)
        return { ...cc, c: cc.v === '—' ? '' : cc.c, cls: c.strong ? 'strong' : undefined }
    })
    const cur = AW.data.cur
    const sh = AW.data.shifted
    const tot = metrics(addSums(cur))
    const prevTot = AW.data.prev ? metrics(AW.data.prev) : null
    const rows = [{ key: 'tot', cls: 'r-total', label: hour ? 'Journée' : 'Total', strong: true, cells: mk(tot, prevTot, hour ? 'J-7' : 'Comparé') }]
    const get = (list, k) => list.find((r) => String(r.k) === String(k))
    if (hour) {
        // Toutes les heures entre la première et la dernière heure d'activité du centre ce jour-là : une heure sans appel de
        // l'agent (sa pause, son absence) se voit, avec des zéros, comme dans « Dans le temps » (N3, tour 3)
        const ck = AW.ck
        const hs = [...(R.data?.cur.hours ?? []).filter((h) => h.ck === ck).map((h) => h.hour), ...cur.map((r) => Number(r.k))]
        const nowH = until.value ? Number(until.value.slice(0, 2)) : null
        if (hs.length) {
            for (let h = Math.min(...hs); h <= Math.max(...hs); h++) {
                const r = get(cur, h)
                const p = get(sh, h)
                rows.push({ key: `h${h}`, label: `${h} h`, cls: r ? undefined : 'sun', ltip: h === nowH ? `${h} h – ${until.value}, comparé à J-7 jusqu'à ${until.value}` : `${h} h – ${h + 1} h`, now: h === nowH ? 'en cours' : undefined, cells: mk(metrics(r ?? ZERO), metrics(p ?? ZERO), 'J-7', true) })
            }
        }
    } else if (Q.value.days > 62) {
        const wk = new Map()
        const add = (list, shift) => { for (const r of list) { const w = isoWeek(addDays(r.k, shift)); if (!wk.has(w)) wk.set(w, { c: [], s: [] }); wk.get(w)[shift ? 's' : 'c'].push(r) } }
        add(cur, 0)
        add(sh, 7)
        for (const [w, g] of [...wk.entries()].sort((a, b) => b[0].localeCompare(a[0]))) {
            if (!g.c.length) continue
            rows.push({ key: w, label: `Semaine ${Number(w.slice(6))}`, sub: spanLabel(mondayOf(w), addDays(mondayOf(w), 6)), cells: mk(metrics(addSums(g.c)), g.s.length ? metrics(addSums(g.s)) : null, 'S-1') })
        }
    } else {
        for (let x = Q.value.last; x >= Q.value.from; x = addDays(x, -1)) {
            const r = get(cur, x)
            const p = get(sh, addDays(x, -7))
            const dt = parse(x)
            rows.push({ key: x, label: `${WD[dt.getDay()]} ${dt.getDate()}`, cls: !r || dt.getDay() === 0 ? 'sun' : undefined, now: x === today && until.value ? 'en cours' : undefined, cells: mk(metrics(r ?? ZERO), metrics(p ?? ZERO), 'J-7') })
        }
    }
    return { ...head, t: { cls: 'pin', lw: ALW, cols: head.cols, first: head.first, groups: null, rows } }
})
const agentLinks = computed(() => {
    const p = Q.value
    const calls = `/calls?${new URLSearchParams({ period: 'range', from: p.from, to: p.last, agent_name: AW.agent })}`
    const aq = { agent: AW.agent }
    if (p.kind === 'day') Object.assign(aq, { period: 'day', date: p.date })
    else if (p.kind === 'week') Object.assign(aq, { period: 'week', week: isoWeek(p.from) })
    // Mois et dates : les 4 semaines qui finissent avec la période (la plus longue vue d'Alertes agents)
    else Object.assign(aq, { period: 'weeks', end: isoWeek(p.last) })
    return { calls, alerts: `/agent-alerts?${new URLSearchParams(aq)}` }
})

// ─── Exporter (CSV) et Rapport (PDF) ─────────────────────────────────────────
const lastWeek = () => { const m = addDays(mondayOfDate(today), -7); return { from: m, to: addDays(m, 6), pfrom: addDays(m, -7), pto: addDays(m, -1) } }
const lastMonth = () => { const m = prevMonth(today.slice(0, 7)); const pm = prevMonth(m); return { from: `${m}-01`, to: monthEnd(m), pfrom: `${pm}-01`, pto: monthEnd(pm) } }
const rangeOf = (k) => (k === 'week' ? lastWeek() : k === 'month' ? lastMonth() : { from: P.value.from, to: P.value.to, pfrom: P.value.pfrom, pto: P.value.pto })
const rangeTxt = (k) => { const r = rangeOf(k); return periodTxt(r.from, r.to) }
const PERIODS = [['shown', 'Période affichée'], ['week', 'Semaine dernière'], ['month', 'Mois dernier']]
const EX = reactive({ open: false, period: 'shown', remote: 'with' })
function doExport() {
    const r = rangeOf(EX.period)
    window.location.href = `/data/callcenters/csv?${new URLSearchParams({ from: r.from, to: r.to, split_remote: EX.remote === 'apart' ? 1 : 0, ...q0() })}`
    EX.open = false
}
const RP = reactive({ open: false, for: '', period: 'shown', mode: 'indices', centers: [...KEYS], remote: 'with', agents: '', confirm: false })
const MODES = [['indices', 'Indices', 'indices', 'Chiffres en indices (100 = les trois centres ensemble), sans aucun montant.'], ['no-amounts', 'Sans montants', 'sans montants', 'Volumes, durées et qualité, sans aucun montant.'], ['complete', 'Complet', 'avec montants', 'Tous les chiffres, montants compris (CA, reverse, coût du centre).']]
const FOR = [...KEYS.map((k) => [k, LBL[k]]), ['internal', 'Interne']]
watch(() => RP.for, (k) => {
    if (!k) return
    RP.centers = k === 'internal' ? [...KEYS] : [k]
    RP.agents = ''
    RP.confirm = false
})
watch(() => RP.mode, () => (RP.confirm = false))
const AGENT_OPTS = [['none', 'Aucun'], ['all', 'Tous les centres'], ...KEYS.map((x) => [x, LBL[x]])]
const rpAgents = computed({ get: () => RP.agents || null, set: (v) => (RP.agents = v ?? '') })
const agentOk = (a) => (a === 'none' ? !!RP.for : RP.for === 'internal' ? a === 'all' || RP.centers.includes(a) : a === RP.for)
const toggleCentre = (k) => {
    RP.centers = RP.centers.includes(k) ? RP.centers.filter((x) => x !== k) : KEYS.filter((x) => x === k || RP.centers.includes(x))
    if (RP.agents && RP.agents !== 'none' && RP.agents !== 'all' && !RP.centers.includes(RP.agents)) RP.agents = ''
    if (RP.agents === 'all' && !RP.centers.length) RP.agents = ''
}
const rpLabel = computed(() => {
    const m = MODES.find((x) => x[0] === RP.mode)[2]
    if (!RP.for) return 'Ouvrir le rapport'
    return RP.for === 'internal' ? `Ouvrir le rapport interne (${m})` : `Ouvrir le rapport pour ${LBL[RP.for]} (${m})`
})
const rpReady = computed(() => !!RP.for && !!RP.agents && RP.centers.length > 0 && (RP.for === 'internal' || RP.centers.includes(RP.for)) && (RP.mode !== 'complete' || RP.confirm))
function openReport() {
    const r = rangeOf(RP.period)
    const q = { from: r.from, to: r.to, prev_from: r.pfrom, prev_to: r.pto, for: RP.for, mode: RP.mode, centers: RP.centers.join(','), agents: RP.agents, split_remote: RP.remote === 'apart' ? 1 : 0, download: 1, ...q0() }
    window.open(`/callcenters/report?${new URLSearchParams(q)}`, '_blank')
    RP.open = false
}

// Lien vers le Dashboard (mois de la période) : d'où vient le CA, marque par marque
const dashHref = computed(() => `/dashboard?month=${P.value.from.slice(0, 7)}`)


// ─── États pour ui:check et ui:shots (hors production) ──────────────────────
if (import.meta.env.DEV) {
    const later = (ms) => new Promise((r) => setTimeout(r, ms))
    const settle = async () => { await later(450); for (let i = 0; i < 300 && R.loading; i++) await later(100); await nextTick() }
    const tweak = (side, fn) => { const d = JSON.parse(JSON.stringify(R.data)); fn(d[side], d); R.data = d }
    const zero = (s, keys) => { for (const x of [s.total, s.none, s.remote, ...Object.values(s.centers), ...(s.agents ?? [])]) if (x) for (const k of keys) x[k] = 0 }
    const SET = {
        chargement: () => { seq++; Object.assign(R, { data: null, error: '', loading: true, key: '' }) },
        erreur: () => { seq++; Object.assign(R, { data: null, error: 'HTTP 500', loading: false, key: '' }) },
        // Période sans aucun appel ; jour fermé (seulement des appels Sans centre) ; samedi (Lamia sans appel, coût affiché)
        vide: () => tweak('cur', (s) => zero(s, Object.keys(s.total))),
        'jour-ferme': () => tweak('cur', (s) => { for (const x of [s.total, s.remote, ...Object.values(s.centers)]) if (x) for (const k of Object.keys(x)) if (typeof x[k] === 'number') x[k] = 0; s.agents = [] }),
        samedi: () => tweak('cur', (s, d) => { for (const k of Object.keys(s.centers.lamia)) if (typeof s.centers.lamia[k] === 'number') s.centers.lamia[k] = 0; s.agents = s.agents.filter((a) => a.ck !== 'lamia'); d.cur.days = d.cur.days.filter((x) => x.ck !== 'lamia'); d.cur.hours = d.cur.hours.filter((x) => x.ck !== 'lamia') }),
        'montants-en-attente': () => tweak('cur', (s) => { s.total.rev_wait = 421; s.total.ca_wait = 37; s.centers.madagascar.rev_wait = 300; s.centers.madagascar.ca_wait = 37; s.centers.lamia.rev_wait = 121; s.none.rev_wait = 12 }),
        actualisation: () => { R.loading = true },
        'valeur-comparee': () => { f.cmp = 'prev' },
        'sans-comparaison': () => tweak('prev', (s) => { for (const x of [s.total, s.none, s.remote, ...Object.values(s.centers)]) if (x) for (const k of Object.keys(x)) if (typeof x[k] === 'number') x[k] = 0 }),
        'reverse-absent': () => tweak('cur', (s) => zero(s, ['reverse', 'reverse_n'])),
        'qualite-non-mesuree': () => tweak('cur', (s) => zero(s, ['q_n', 'q_sum', 'q_bad'])),
        'conversation-non-mesuree': () => tweak('cur', (s) => zero(s, ['phone_n', 'talk_s', 'pause_s'])),
        'cout-absent': () => tweak('cur', (s) => { for (const k of KEYS) s.costs[k] = null }),
        'heure-par-heure': async () => { f.time = 'hour'; await settle() },
        'colonnes-rentabilite': () => { menus.b1 = true },
        'colonnes-deroule': () => { menus.b3 = true },
        'colonnes-agents': () => { menus.ag = true },
        'colonnes-temps': () => { menus.tm = true },
        'toutes-colonnes': async () => { f.cols = [...B1, ...B3].filter((c) => c.opt).map((c) => `${B1.includes(c) ? 'b1' : 'b3'}:${c.k}`).concat(AG.filter((c) => c.opt).map((c) => `ag:${c.k}`), TM.filter((c) => c.opt).map((c) => `tm:${c.k}`)); await settle() },
        'agents-lamia': async () => { f.centre = 'lamia'; await settle() },
        'agents-tri-ca': async () => { f.sort = 'caPerAgentDay'; f.dir = 'desc'; await settle() },
        'agents-recherche-vide': async () => { f.q = 'zzz'; await settle() },
        export: () => { EX.open = true },
        'export-mois-dernier': () => { Object.assign(EX, { open: true, period: 'month', remote: 'apart' }) },
        rapport: () => { RP.open = true },
        'rapport-lamia': async () => { RP.open = true; RP.for = 'lamia'; await nextTick(); RP.agents = 'lamia' },
        'rapport-interne': async () => { RP.open = true; RP.for = 'internal'; await nextTick(); RP.agents = 'all' },
        'rapport-complet': async () => { RP.open = true; RP.for = 'lamia'; await nextTick(); RP.mode = 'complete'; RP.agents = 'none' },
        'fenetre-agent-chargement': () => { const r = agentRows.value?.[0]; Object.assign(AW, { open: true, agent: r?.agent ?? 'dedi014', ck: r?.ck ?? 'madagascar', remote: !!r?.remote, data: null, error: '' }); aseq++ },
        'fenetre-agent-erreur': () => { const r = agentRows.value?.[0]; Object.assign(AW, { open: true, agent: r?.agent ?? 'dedi014', ck: r?.ck ?? 'madagascar', remote: !!r?.remote, data: null, error: 'HTTP 500' }); aseq++ },
        'fenetre-agent-maroc': async () => { const r = agentRows.value?.find((x) => x.ck === 'maroc'); if (r) { await openAgent(r); for (let i = 0; i < 100 && !AW.data && !AW.error; i++) await later(100) } },
        'telephone-temps-lamia': () => { tmCentre.value = 'lamia' },
    }
    const names = computed(() => {
        const out = ['chargement', 'erreur']
        const v = V.value
        if (!v || v.empty) return out
        out.push('vide', 'jour-ferme', 'montants-en-attente', 'actualisation', 'valeur-comparee', 'sans-comparaison', 'reverse-absent', 'cout-absent', 'colonnes-rentabilite', 'export', 'export-mois-dernier', 'rapport', 'rapport-lamia', 'rapport-interne', 'rapport-complet')
        if (!v.noCentre) out.push('qualite-non-mesuree', 'conversation-non-mesuree', 'colonnes-deroule', 'colonnes-agents', 'colonnes-temps', 'toutes-colonnes', 'agents-lamia', 'agents-tri-ca', 'agents-recherche-vide', 'fenetre-agent-chargement', 'fenetre-agent-erreur', 'telephone-temps-lamia')
        if (!v.noCentre && v.cur.s.centers.lamia?.calls) out.push('samedi')
        if (!v.noCentre && v.cur.s.centers.maroc?.agents === 1) out.push('fenetre-agent-maroc')
        if (!v.noCentre && !isDay.value) out.push('heure-par-heure')
        return out
    })
    watch(names, (n) => { window.__uiStates = n }, { immediate: true })
    window.__uiSetState = async (name) => {
        if (!SET[name]) throw new Error(`état inconnu : ${name}`)
        for (let i = 0; i < 300 && R.loading; i++) await later(100)
        await SET[name]()
        await nextTick()
    }
    onBeforeUnmount(() => { delete window.__uiStates; delete window.__uiSetState })
}
</script>

<template>
    <Head title="Centres" />
    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <h1 class="ui-h1">Centres</h1>
                <div class="ui-seg" role="group" aria-label="Période">
                    <button v-for="[k, l] in [['day', 'Jour'], ['week', 'Semaine'], ['month', 'Mois'], ['range', 'Dates']]" :key="k" type="button" :class="f.period === k && 'on'" @click="setPeriod(k)">{{ l }}</button>
                </div>
                <div class="step">
                    <DayStepper v-if="f.period === 'day'" v-model="f.date" :max="today" />
                    <WeekStepper v-else-if="f.period === 'week'" v-model="f.week" :max="isoWeek(today)" />
                    <MonthStepper v-else-if="f.period === 'month'" v-model="f.month" />
                    <RangeStepper v-else v-model:from="f.from" v-model:to="f.to" :max="today" />
                </div>
                <!-- Règle de toute la page : sous chaque valeur, l'écart ou la valeur comparée ; dans l'en-tête après le pas à pas,
                     comme Service (D3, tour 3) ; en place pendant le chargement -->
                <div v-if="!narrow && !V?.empty && !R.error" class="ui-seg" role="group" aria-label="Sous chaque valeur" :title="cmpTip">
                    <button type="button" :class="f.cmp === 'delta' && 'on'" :disabled="!V" @click="f.cmp = 'delta'">Écart</button>
                    <button type="button" :class="f.cmp === 'prev' && 'on'" :disabled="!V" @click="f.cmp = 'prev'">Valeur comparée</button>
                </div>
                <!-- Toujours en place (chargement et erreur compris) : l'en-tête ne change pas de largeur (D7, D15) -->
                <div class="ui-head-aside">
                    <!-- Téléphone : la bascule rejoint la rangée des boutons (une rangée de moins avant le premier bloc, D14) -->
                    <div v-if="narrow && !V?.empty && !R.error" class="ui-seg cmp-in" role="group" aria-label="Sous chaque valeur" :title="cmpTip">
                        <button type="button" :class="f.cmp === 'delta' && 'on'" :disabled="!V" @click="f.cmp = 'delta'">Écart</button>
                        <button type="button" :class="f.cmp === 'prev' && 'on'" :disabled="!V" @click="f.cmp = 'prev'">Valeur comparée</button>
                    </div>
                    <!-- « Chiffres jusqu'à » retiré : l'heure est dans le sous-titre de chaque bloc et de chaque fenêtre (D3, tour 3) -->
                    <template v-if="P.live">
                        <button type="button" class="ui-btn" aria-label="Actualiser" title="Actualiser" :disabled="R.loading" @click="refresh"><RotateCw :size="14" :stroke-width="2" /><span class="bl">Actualiser</span></button>
                    </template>
                    <button type="button" class="ui-btn" data-shot="rapport" aria-label="Rapport" title="Rapport" :disabled="!V || V.empty" @click="RP.open = true"><FileText :size="14" :stroke-width="2" /><span class="bl">Rapport</span></button>
                    <button type="button" class="ui-btn" data-shot="exporter" aria-label="Exporter" title="Exporter" :disabled="!V || V.empty" @click="EX.open = true"><Download :size="14" :stroke-width="2" /><span class="bl">Exporter</span></button>
                </div>
            </div>

            <Notice v-if="R.error" tone="error" :closable="false" action="Réessayer" :busy="R.loading" :title="`Erreur : ${R.error}`" @act="refresh">Impossible de charger les chiffres des centres.</Notice>

            <p v-else-if="V?.empty" class="ui-note">Aucun appel sur cette période. <button type="button" class="ui-more" @click="stepBack">{{ backLabel }}</button></p>

            <template v-else>
                <!-- Jour fermé (seulement des appels Sans centre) : la phrase d'abord, avant le seul bloc qui a des faits (D6, tour 3) -->
                <p v-if="V?.noCentre" class="ui-note">Aucun appel rattaché à un centre sur cette période. <button type="button" class="ui-more" @click="stepBack">{{ backLabel }}</button></p>

                <!-- ═══ 1. Rentabilité ═══ -->
                <section class="ui-block" :class="R.loading && V && 'ui-dim'">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Rentabilité</h2>
                        <span class="ui-sec-sub" :title="until ? 'Le CA et le reverse d\'un appel sont calculés 45 min après lui : une période en cours s\'arrête là, et la période comparée au même moment' : undefined">{{ block1?.sub ?? vsLabel }}</span>
                        <div class="ui-sec-tools">
                            <a :href="dashHref" class="ui-more nw">Par marque, dans le Dashboard<ChevronRight :size="14" :stroke-width="2" /></a>
                            <ColumnsMenu v-model="cols1" v-model:open="menus.b1" class="push" :items="optItems(B1)" />
                        </div>
                    </div>
                    <div ref="cardEl" class="ui-card">
                        <ModelTable v-if="block1" :t="block1.t" @row="pickCentre" />
                        <SkeletonTable v-else :t="sk1" />
                    </div>
                    <p v-if="block1?.note" class="ui-note">{{ block1.note }}</p>
                </section>

                <template v-if="!V?.noCentre">
                    <!-- ═══ 2. Productivité ═══ -->
                    <section class="ui-block" :class="R.loading && V && 'ui-dim'">
                        <div class="ui-sec">
                            <h2 class="ui-h2">Productivité</h2>
                            <span class="ui-sec-sub">{{ V ? vsTxt : vsLabel }}</span>
                        </div>
                        <div class="ui-card">
                            <ModelTable v-if="block2" :t="block2.t" @row="pickCentre" />
                            <SkeletonTable v-else :t="sk2" />
                        </div>
                    </section>

                    <!-- ═══ 3. Déroulé d'un appel ═══ -->
                    <section class="ui-block" :class="R.loading && V && 'ui-dim'">
                        <div class="ui-sec">
                            <h2 class="ui-h2">Déroulé d'un appel</h2>
                            <span class="ui-sec-sub">{{ block3?.sub ?? vsLabel }}</span>
                            <div class="ui-sec-tools"><ColumnsMenu v-model="cols3" v-model:open="menus.b3" class="push" :items="block3?.menu ?? optItems(B3)" /></div>
                        </div>
                        <div class="ui-card">
                            <ModelTable v-if="block3" :t="block3.t" @row="pickCentre" />
                            <SkeletonTable v-else :t="sk3" />
                        </div>
                        <p v-if="missNote" class="ui-note">{{ missNote }}</p>
                    </section>

                    <!-- ═══ 4. Agents ═══ -->
                    <section ref="agentsEl" class="ui-block" :class="[R.loading && V && 'ui-dim', agentFit && 'hug-b']">
                        <div class="ui-sec">
                            <h2 class="ui-h2">Agents</h2>
                            <span class="ui-sec-sub">{{ agentSub }}</span>
                            <div class="ui-sec-tools">
                                <div class="ui-seg" role="group" aria-label="Centre">
                                    <button type="button" :class="!f.centre && 'on'" @click="f.centre = ''">Tous<span v-if="V" class="n">{{ nt(agentCount('')) }}</span></button>
                                    <button v-for="k in KEYS" :key="k" type="button" :class="f.centre === k && 'on'" @click="f.centre = k">{{ LBL[k] }}<span v-if="V" class="n">{{ nt(agentCount(k)) }}</span></button>
                                </div>
                                <SearchField v-model="f.q" placeholder="Agent" label="Chercher un agent" width="140px" />
                                <ColumnsMenu v-model="colsA" v-model:open="menus.ag" class="push" :items="optItems(AG, (c) => (!c.talk || V?.talk) && (!c.q || V?.quality) && !(isDay && DAY_OFF.has(c.k)))" />
                            </div>
                        </div>
                        <div class="ui-card agents" :class="agentFit && 'hug'" data-shot="agent" data-shot-click="tr.r-link >> nth=0">
                            <ListTable v-model:sort="sort" :cols="agentTable" :rows="agentRows" row-key="agent" link fixed :empty="agentEmpty" @row="openAgent">
                                <template #c-agent="{ r }"><div class="lbl">{{ agentFull(r.agent) }}</div><div v-if="r.sub" class="sub">{{ r.sub }}</div></template>
                                <template v-for="c in agentCols" :key="c.k" #[`c-${c.k}`]="{ r }"><div class="v" :title="r.cells[c.k].tip">{{ r.cells[c.k].v }}</div><div class="d" :class="r.cells[c.k].c === '—' ? 'nil' : r.cells[c.k].tone" :data-gap="r.cells[c.k].gap">{{ r.cells[c.k].c }}</div></template>
                            </ListTable>
                        </div>
                    </section>

                    <!-- ═══ 5. Dans le temps ═══ -->
                    <section class="ui-block" :class="R.loading && V && 'ui-dim'">
                        <div class="ui-sec">
                            <h2 class="ui-h2">Dans le temps</h2>
                            <span class="ui-sec-sub">{{ block5?.sub ?? vsLabel }}</span>
                            <div class="ui-sec-tools">
                                <div v-if="!isDay" class="ui-seg" role="group" aria-label="Découpage">
                                    <button type="button" :class="f.time !== 'hour' && 'on'" @click="f.time = 'day'">{{ Q.days > 62 ? 'Semaine par semaine' : 'Jour par jour' }}</button>
                                    <button type="button" :class="f.time === 'hour' && 'on'" @click="f.time = 'hour'">Heure par heure</button>
                                </div>
                                <a v-if="block5?.link" :href="block5.link.href" class="ui-more nw">{{ block5.link.label }}<ChevronRight :size="14" :stroke-width="2" /></a>
                                <ColumnsMenu v-model="colsT" v-model:open="menus.tm" class="push" :items="optItems(TM)" />
                            </div>
                        </div>
                        <div v-if="narrow" class="ui-seg" role="group" aria-label="Centre affiché">
                            <button v-for="k in KEYS" :key="k" type="button" :class="tmCentre === k && 'on'" @click="tmCentre = k">{{ LBL[k] }}</button>
                        </div>
                        <div class="ui-card">
                            <ModelTable v-if="block5" :t="block5.t" @row="onTimeRow" />
                            <SkeletonTable v-else :t="sk5" />
                        </div>
                    </section>
                </template>
            </template>
        </div>

        <!-- ═══ Fenêtre d'un agent ═══ -->
        <DetailDialog v-model:open="AW.open" :title="agentWin.title" :sub="agentWin.sub" fit wide link>
            <Notice v-if="AW.missing" class="dlg-msg" :closable="false">Aucun chiffre de {{ agentFull(AW.agent) }} sur cette période.</Notice>
            <Notice v-else-if="AW.error" class="dlg-msg" tone="error" :closable="false" action="Réessayer" :title="`Erreur : ${AW.error}`" @act="retryAgent">Impossible de charger les chiffres de {{ agentFull(AW.agent) }}.</Notice>
            <SkeletonTable v-else-if="!agentWin.t" :t="agentSk" />
            <ModelTable v-else :t="agentWin.t" />
            <template #foot>
                <a :href="agentLinks.calls" class="ui-more">Ses appels<ChevronRight :size="14" :stroke-width="2" /></a>
                <a :href="agentLinks.alerts" class="ui-more">Ses alertes<ChevronRight :size="14" :stroke-width="2" /></a>
            </template>
        </DetailDialog>

        <!-- ═══ Exporter ═══ -->
        <DetailDialog v-model:open="EX.open" title="Exporter les chiffres" :sub="rangeTxt(EX.period)" fit>
            <div class="form dlg-w">
                <FormRow label="Période">
                    <SelectField v-if="phone" v-model="EX.period" label="Période" :options="PERIODS.map(([k, l]) => ({ value: k, label: l }))" />
                    <div v-else class="ui-seg" role="group" aria-label="Période"><button v-for="[k, l] in PERIODS" :key="k" type="button" :class="EX.period === k && 'on'" :title="rangeTxt(k)" @click="EX.period = k">{{ l }}</button></div>
                </FormRow>
                <FormRow label="Remote">
                    <div class="ui-seg" role="group" aria-label="Madagascar Remote"><button type="button" :class="EX.remote === 'with' && 'on'" @click="EX.remote = 'with'">Avec Madagascar</button><button type="button" :class="EX.remote === 'apart' && 'on'" @click="EX.remote = 'apart'">À part</button></div>
                </FormRow>
            </div>
            <template #foot>
                <span class="ui-muted foot-t">Tous les montants sont inclus : fichier à usage interne.</span>
                <button type="button" class="ui-btn primary" @click="doExport"><Download :size="14" :stroke-width="2" />Exporter</button>
            </template>
        </DetailDialog>

        <!-- ═══ Rapport ═══ -->
        <DetailDialog v-model:open="RP.open" title="Rapport" :sub="rangeTxt(RP.period)" fit>
            <div class="form dlg-w">
                <FormRow label="Pour">
                    <div class="ui-seg" role="group" aria-label="Destinataire"><button v-for="[k, l] in FOR" :key="k" type="button" :class="RP.for === k && 'on'" @click="RP.for = k">{{ l }}</button></div>
                </FormRow>
                <FormRow label="Période">
                    <SelectField v-if="phone" v-model="RP.period" label="Période" :options="PERIODS.map(([k, l]) => ({ value: k, label: l }))" />
                    <div v-else class="ui-seg" role="group" aria-label="Période"><button v-for="[k, l] in PERIODS" :key="k" type="button" :class="RP.period === k && 'on'" :title="rangeTxt(k)" @click="RP.period = k">{{ l }}</button></div>
                </FormRow>
                <FormRow label="Contenu" :hint="MODES.find((m) => m[0] === RP.mode)[3]">
                    <div class="ui-seg" role="group" aria-label="Contenu"><button v-for="[k, l] in MODES" :key="k" type="button" :class="RP.mode === k && 'on'" @click="RP.mode = k">{{ l }}</button></div>
                </FormRow>
                <!-- Ce qui dépend du destinataire n'apparaît qu'une fois celui-ci choisi : pas de contrôle inactif à l'ouverture (D8, N8) -->
                <template v-if="RP.for">
                    <FormRow label="Centres">
                        <div class="opts">
                            <label v-for="k in KEYS" :key="k" class="ui-opt"><input type="checkbox" class="ui-check" :checked="RP.centers.includes(k)" @change="toggleCentre(k)" /><span>{{ LBL[k] }}</span></label>
                        </div>
                    </FormRow>
                    <!-- Remote : seulement si Madagascar est dans le rapport (N4, tour 3) -->
                    <FormRow v-if="RP.centers.includes('madagascar')" label="Remote">
                        <div class="ui-seg" role="group" aria-label="Madagascar Remote"><button type="button" :class="RP.remote === 'with' && 'on'" @click="RP.remote = 'with'">Avec Madagascar</button><button type="button" :class="RP.remote === 'apart' && 'on'" @click="RP.remote = 'apart'">À part</button></div>
                    </FormRow>
                    <FormRow label="Agents">
                        <SelectField v-if="phone" v-model="rpAgents" label="Détail des agents" placeholder="Choisir" :options="AGENT_OPTS.map(([k, l]) => ({ value: k, label: l, disabled: !agentOk(k) }))" />
                        <div v-else class="ui-seg" role="group" aria-label="Détail des agents">
                            <button v-for="[k, l] in AGENT_OPTS" :key="k" type="button" :class="RP.agents === k && 'on'" :disabled="!agentOk(k)" @click="RP.agents = k">{{ l }}</button>
                        </div>
                    </FormRow>
                    <FormRow v-if="RP.mode === 'complete'" label="">
                        <label class="ui-opt conf"><input v-model="RP.confirm" type="checkbox" class="ui-check" /><span>{{ RP.for === 'internal' ? 'Montants inclus' : `Envoyer les montants à ${LBL[RP.for]}` }}</span></label>
                    </FormRow>
                </template>
            </div>
            <template #foot>
                <span class="ui-muted foot-t">{{ !RP.for ? 'Choisissez le destinataire.' : !RP.agents ? 'Choisissez le détail des agents.' : '' }}</span>
                <button type="button" class="ui-btn primary" :disabled="!rpReady" @click="openReport"><FileText :size="14" :stroke-width="2" />{{ rpLabel }}</button>
            </template>
        </DetailDialog>
    </AppLayout>
</template>

<style scoped>
/* Lien de titre de bloc : jamais sur deux lignes (D4, tour 3 ; demandé au thème pour a.ui-more) */
.ui-more.nw { white-space: nowrap; }
/* Agents en vue Jour : la carte prend la largeur du tableau (pas de colonne vide, D1 du tour 3) ; pas .fit, qui change les
   retraits des cellules */
.agents.hug :deep(.ui-table) { width: 100%; }
/* Le bloc entier (titre, outils, carte) prend la largeur du tableau : le bouton Colonnes reste calé sur le bord de la carte
   (relecture du 2/12 : il dépassait la carte rétrécie en vue Mois) */
.hug-b { width: fit-content; max-width: 100%; }
/* Rapport et Exporter, fenêtres sœurs : une seule largeur (D9, tour 3) */
.dlg-w { width: 624px; max-width: 100%; }
.form { display: flex; flex-direction: column; gap: 14px; padding: 18px 20px 20px; }
.opts { display: flex; flex-wrap: wrap; gap: 0 4px; margin: 0 -9px; }
.opts .ui-opt { width: auto; }
.conf { width: auto; margin: -4px -9px 0; }
.foot-t { flex: 1; font-size: 13px; }
.dlg-msg { margin: 20px; }
/* Grand écran : le libellé d'une rangée et sa sous-ligne restent sur une ligne (le tableau défile plutôt) ; au téléphone, la
   colonne figée les laisse passer à la ligne */
:deep(.ui-table.nwl td.l), :deep(.ui-table.nwl td.l .sub), .agents :deep(td.l .sub) { white-space: nowrap; }
/* Libellé en gras d'une rangée (Total des centres, Madagascar…) posé sur la ligne de la cellule, comme une valeur : la cellule
   n'a pas de ligne vide avant lui (sinon un repère inséré au début de la cellule la grandit de 3 px) */
:deep(.ui-table.nwl td.l > .lbl) { display: inline-block; }
@media (max-width: 900px) { :deep(.ui-table.nwl td.l:first-child) { min-width: 132px; } }
/* En-tête sur une ligne jusqu'à 1 280 px (titre, période, pas à pas, bascule, trois boutons) : sous 1 360 px, les boutons gardent
   leur icône, leur nom en infobulle, comme au téléphone (mesuré : 42 px de trop à 1 280 avec les noms) */
@media (max-width: 1360px) {
    .ui-head-aside .bl { display: none; }
    .ui-head-aside .ui-btn { min-width: 34px; padding: 0 9px; justify-content: center; }
}
@media (max-width: 900px) {
    /* Téléphone : pas à pas sur toute la largeur ; bascule à gauche et boutons à droite sur une rangée */
    .step { flex: 1 1 100%; }
    .step > :deep(.stepper) { display: flex; width: 100%; }
    .step :deep(.dv) { flex: 1; min-width: 0; }
    .ui-head-aside { flex: 1 1 100%; justify-content: flex-end; }
    .cmp-in { margin-right: auto; }
    /* Bouton Colonnes toujours calé à droite des outils d'un bloc, qu'il y ait un lien ou non (N13) */
    .ui-sec-tools .push { margin-left: auto; }
    .form { padding: 14px; }
}
</style>
