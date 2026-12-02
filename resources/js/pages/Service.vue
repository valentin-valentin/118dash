<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import { ChevronDown, ChevronRight } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import CopyButton from '@/components/kit/CopyButton.vue'
import DayStepper from '@/components/kit/DayStepper.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FilterPills from '@/components/kit/FilterPills.vue'
import ModelTable from '@/components/kit/ModelTable.vue'
import { gapTone } from '@/components/kit/table'
import Notice from '@/components/kit/Notice.vue'
import WeekStepper from '@/components/kit/WeekStepper.vue'
import { useFilters } from '@/composables/useFilters'
import { useUrlParam } from '@/composables/useUrlParam'
import { agentFull } from '@/lib/calls'
import { phone as fmtPhone } from '@/lib/format'

/**
 * Service : le service a-t-il été bon (Le service), quand ça a coincé (demi-heure par demi-heure, jour par jour,
 * semaine par semaine, semaine type), pourquoi (appels mis en file par première cause), combien d'agents prévoir
 * (grille des agents manquants, équipes). Chiffres de GET /pilotage (voxnode118) ; la page ne fait que sommes et écarts.
 * Règles (plan docs/refonte/service/plan.md, revues du prototype) :
 *   - attentes et agents libres : toujours par plateforme, jamais cumulés ; Total = somme des lignes, taux = somme / somme ;
 *   - écart seulement si la mesure couvre tous les jours des deux périodes (sinon ligne d'écart vide, raison en infobulle) ;
 *   - colonnes sans donnée (classement de notre serveur, sonneries) : non affichées.
 */

// ─── Formats ──────────────────────────────────────────────────────────────────
const nf = (n, dec = 0) => (n == null || Number.isNaN(n) ? '—' : Number(n).toLocaleString('fr-FR', { minimumFractionDigits: dec, maximumFractionDigits: dec }))
const pc = (v, d = 1) => (v == null ? '—' : v > 0 && v < 0.05 * 10 ** (1 - d) ? `< ${nf(10 ** -d, d)} %` : `${nf(v, d)} %`)
const pad = (n) => String(n).padStart(2, '0')
// « 1 min 12 », « 45 s » (Live)
const wait = (sec) => { if (sec == null) return '—'; const s = Math.round(sec); const m = Math.floor(s / 60); return m ? `${m} min ${pad(s % 60)}` : `${s % 60} s` }
const w10 = (sec) => (sec == null ? '—' : wait(Math.round(sec / 10) * 10)) // Voxnode : à 10 s près
const waitOf = (p) => (p === 'voxnode' ? w10 : wait)
const hh = (h) => { if (h == null) return '—'; const m = Math.round(h * 60); return `${nf(Math.floor(m / 60))} h ${pad(m % 60)}` }
const ag1 = (v) => (v == null ? '—' : nf(v, 1)) // agents en moyenne
const agi = (v) => (v == null ? '—' : nf(v, 0)) // agents comptés (9 min sur 10, le plus fort)
const n01 = (v) => (v == null ? '—' : nf(v, Number.isInteger(v) ? 0 : 1))
const avgV = (v) => (v == null ? '—' : nf(Math.round(v))) // volumes par jour (semaine type) : arrondis
// Une décimale ; une valeur non nulle qui s'arrondit à 0 s'écrit « < 0,1 » (comme les parts, D22 ; O6)
const d1 = (v) => (v == null ? '—' : v > 0 && v < 0.05 ? '< 0,1' : nf(v, 1))
const rng = (a, b) => {
    const u = (s) => (s >= 60 ? `${s / 60} min` : `${s} s`)
    if (b == null) return `${u(a)} et plus`
    if (a === 0) return `moins de ${u(b)}`
    // Unité des deux côtés, comme les tranches des rejets (D6, tour 6)
    if (a < 60 && b < 60) return `${a} s à ${b} s`
    if (a >= 60) return `${a / 60} min à ${b / 60} min`
    return `${u(a)} à ${u(b)}`
}
const WD = ['Dim', 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam']
const WDL = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi']
const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
const MS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const cap = (s) => s.charAt(0).toUpperCase() + s.slice(1)
const parse = (s) => new Date(`${s}T12:00:00`)
const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const addDays = (s, n) => { const d = parse(s); d.setDate(d.getDate() + n); return ymd(d) }
const longDate = (s) => { const d = parse(s); return `${WDL[d.getDay()]} ${d.getDate() === 1 ? '1er' : d.getDate()} ${MONTHS[d.getMonth()]}` }
const shortDate = (s) => { const d = parse(s); return `${d.getDate() === 1 ? '1er' : d.getDate()} ${MS[d.getMonth()]}` }
const slotEnd = (s) => { const [h, m] = s.split(':').map(Number); const t = h * 60 + m + 30; return `${pad(Math.floor(t / 60))}:${pad(t % 60)}` }
function isoWeek(s) {
    const d = parse(s)
    const t = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()))
    t.setUTCDate(t.getUTCDate() + 4 - (t.getUTCDay() || 7))
    return `${t.getUTCFullYear()}-W${pad(Math.ceil(((t - new Date(Date.UTC(t.getUTCFullYear(), 0, 1))) / 86400000 + 1) / 7))}`
}
const weekNo = (s) => Number(isoWeek(s).slice(6))
const jours = (n) => `${nf(n)} jour${n > 1 ? 's' : ''}`
const NB = (x) => x.replace(/ /g, '\u00a0') // insécable : un groupe de mots qui ne se coupe pas
// « , jusqu'à 08:30 » : l'heure ne se sépare jamais de « jusqu'à » (N7, finition 3)
const upTo = (u) => (u ? `, jusqu'à\u00a0${u}` : '')
const PF = { server: 'Notre serveur', voxnode: 'Voxnode', both: 'Tout le centre' }
const PFL = { server: 'notre serveur', voxnode: 'Voxnode' }
// Notre serveur : la plateforme d'un appel (calls.platform) est écrite depuis le 3/11 (avant : vide, compté chez Voxnode ; seuls
// quelques appels de test les 19, 20 et 24/10). L'API ne donne pas cette date (coverage dit 0 jour avec appels, comme un vrai 0) :
// avant, « — » et non 0. Les autres débuts de mesure viennent de l'API : pertes de Voxnode (lossMeasured, 9/11), liste de
// Voxnode (listDays, 18/11)
const SERVER_SINCE = '2026-11-03'
const SRV_NONE = "Notre serveur n'est pas mesuré avant le 3/11"
const srvNone = (p, to) => p === 'server' && !!to && to < SERVER_SINCE
const srvDash = (cells) => cells.map((c) => ({ ...c, v: '—', c: c.c === '' ? '' : '—', tip: SRV_NONE, cls: (c.cls ?? '').replace(/\bzero\b/, '').trim() }))

// ─── Période (dans l'adresse) ─────────────────────────────────────────────────
// Le jour vient du serveur (heure de Paris), jamais de l'horloge du navigateur ; il avance si la page reste ouverte après minuit
const props = defineProps({ today: { type: String, required: true }, hours: { type: Object, default: null } })
// Heure d'ouverture d'un jour : le réglage (settings.opening_hours, comme Live), à défaut la première demi-heure ouverte
const DAY_KEYS = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday']
const openOf = (date, slot) => props.hours?.[DAY_KEYS[parse(date).getDay()]]?.open ?? slot
const today = ref(props.today)
const thisWeek = computed(() => isoWeek(today.value))
const lastDoneWeek = computed(() => isoWeek(addDays(today.value, -((parse(today.value).getDay() + 6) % 7) - 1)))
// rj : vue du bloc Appels rejetés (numéros, jours, mois) ; rj_month : mois ouvert dans sa fenêtre ; source_id, company_id,
// provider_id : filtres du bloc Appels rejetés (l'ancienne adresse /rejected-calls y mène). Seule la période recharge les chiffres
// du service (la plateforme et les filtres des rejetés ne les changent pas)
const { filters: f } = useFilters({ period: 'day', date: props.today, week: isoWeek(props.today), end: isoWeek(addDays(props.today, -((parse(props.today).getDay() + 6) % 7) - 1)), pf: 'server', rj: 'nums', rj_month: '', source_id: [], company_id: [], provider_id: [] }, () => { if (loadKey() !== R.key || R.error) load() })

// ─── Données ─────────────────────────────────────────────────────────────────
const R = reactive({ cur: null, prev: null, until: null, error: false, loading: false, at: 0, key: '' })
// Toute réponse qui n'est pas { ok: true } (HTML, 422, API coupée) devient une erreur de la page, jamais un texte brut
async function get(q) {
    const r = await fetch(`/data/pilotage?${new URLSearchParams(q)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
    const j = r.ok ? await r.json().catch(() => null) : null
    if (!j?.ok) throw new Error('pilotage')
    return j
}
let seq = 0
// Période demandée (la plateforme ne change pas les chiffres reçus)
const loadKey = () => [f.period, f.period === 'day' ? f.date : f.period === 'week' ? f.week : f.end].join('|')
async function load() {
    const n = ++seq
    const key = loadKey()
    R.loading = true
    R.error = false
    try {
        let cur
        let prev = null
        let until = null
        if (f.period === 'week') {
            // Semaine en cours : le serveur coupe aujourd'hui (meta.until) et la semaine d'avant sur les mêmes jours
            cur = await get({ period: 'week', week: f.week })
            until = cur.meta?.until ?? null
        } else if (f.period === 'weeks') {
            cur = await get({ period: 'weeks', weeks: 4, end: f.end })
        } else if (f.date >= today.value) {
            // Aujourd'hui : le serveur donne la coupure et la date de J-7 ; J-7 est demandé avec la même coupure
            cur = await get({ period: 'today' })
            const m = cur.meta ?? {}
            if (m.today && m.today !== today.value) {
                // Passage à minuit pendant que la page est ouverte : on passe au jour suivant
                const was = today.value
                today.value = m.today
                if (f.date === was) { f.date = m.today; return }
            }
            until = m.until ?? null
            prev = await get({ period: 'day', date: m.prevDate ?? addDays(today.value, -7), ...(until ? { until } : {}) }).catch(() => null)
        } else {
            ;[cur, prev] = await Promise.all([get({ period: 'day', date: f.date }), get({ period: 'day', date: addDays(f.date, -7) }).catch(() => null)])
        }
        if (n !== seq) return
        R.cur = fixVoxList(cur.data)
        R.prev = f.period === 'day' ? fixVoxList(prev?.data ?? null) : cur.data.previous ?? null
        R.until = until
        R.at = Date.now()
        R.key = key
    } catch {
        if (n !== seq) return
        R.error = true
        // Autre période que celle affichée : ses chiffres ne restent pas sous le nom de la nouvelle (D3, tour 7)
        if (R.key !== key) Object.assign(R, { cur: null, prev: null, until: null, key: '' })
    } finally {
        if (n === seq) R.loading = false
    }
}
const now = ref(Date.now())
let timer
onMounted(() => {
    load()
    timer = setInterval(() => {
        now.value = Date.now()
        // Aujourd'hui : relu toutes les 5 min
        if (V.value?.today && Date.now() - R.at > 300000) load()
    }, 1000)
})
onBeforeUnmount(() => clearInterval(timer))
const fresh = computed(() => { const a = Math.round((now.value - R.at) / 1000); return a < 5 ? "Actualisé à l'instant" : `Actualisé il y a ${a} s` })
// Heure de Paris, comme la coupure (« jusqu'à 08:30 », calculée par le serveur) : un navigateur réglé sur une autre heure
// (Madagascar, Maroc) ne doit pas afficher deux horloges (N4, finition 3)
const atTxt = computed(() => (R.at ? new Date(R.at).toLocaleTimeString('fr-FR', { timeZone: 'Europe/Paris', hour: '2-digit', minute: '2-digit' }) : ''))

const V = computed(() => {
    const cur = R.cur
    if (!cur) return null
    const kind = cur.period === 'week' ? 'week' : cur.period === 'weeks' ? 'weeks' : 'day'
    const closed = kind === 'day' && !cur.open
    // Aucune demi-heure commencée (aujourd'hui avant l'ouverture, semaine pas encore ouverte) : un message, pas de tableaux de zéros
    const notYet = !closed && (cur.rows ?? []).every((r) => r.cells.every((c) => c.state !== 'open'))
    const opens = notYet ? openOf(cur.from, cur.rows?.[0]?.cells.find((c) => c.state !== 'closed')?.slot ?? null) : null
    return { kind, cur, prev: R.prev, date: cur.from, today: cur.period === 'today', until: R.until, closed, notYet, opens }
})

// ─── Choix de la page ────────────────────────────────────────────────────────
const cmp = reactive({ b1: 'delta', dd: 'delta', tm: 'delta' })
const b2Team = ref('all')
const gridM = ref('shortHigh')
const gridPf = ref(null) // null : la plateforme de la page ; 'both' : Tout le centre (grille seulement)
const gridTeam = ref('all')
const menuOpen = ref(false)
const onDoc = (e) => !e.target.closest('.mm') && (menuOpen.value = false)
onMounted(() => document.addEventListener('mousedown', onDoc))
onBeforeUnmount(() => document.removeEventListener('mousedown', onDoc))
watch(() => f.pf, () => gridPf.value !== 'both' && (gridPf.value = null))
const setPeriod = (p) => { f.period = p }
const teams = computed(() => (V.value?.cur.teamSummary ?? []).filter((t) => t.id !== 'none'))

// ─── Classement des appels mis en file (queueCauses) ─────────────────────────
// null : non mesurable ; les champs qui ne sont pas des catégories (days, listDays, listQueued) sont ignorés dans les sommes
const RANG = 'rang'
const qcObj = (x) => { const q = x?.queueCauses; return q && typeof q === 'object' && !Array.isArray(q) ? q : null }
const qcCats = (qc) => Object.entries(qc).filter(([, n]) => n && typeof n === 'object' && 'calls' in n)
const qcGet = (qc, k) => (!(k in qc) ? { calls: 0, lost: 0 } : qc[k] && typeof qc[k] === 'object' ? qc[k] : null)
// Liste de Voxnode (ou relevé des agents de notre serveur) lue aucun jour : « non distribué » n'est pas mesuré (O1, tour 6)
const listNone = (qc) => qc?.listDays === 0
const qcFree = (qc) => {
    if (!qc) return null
    const nd = listNone(qc) ? null : qcGet(qc, 'not_distributed')
    const rg = qc[RANG] && typeof qc[RANG] === 'object' ? qc[RANG] : null
    if (!nd && !rg) return null
    return { calls: (nd?.calls ?? 0) + (rg?.calls ?? 0), lost: (nd?.lost ?? 0) + (rg?.lost ?? 0), partial: !nd }
}
const NOT_ND = (when) => `agent libre, non distribué : non mesuré ${when}`
// Liste de Voxnode déclarée lue un jour où des appels mis en file n'ont pas pu être classés faute de liste (30/11 : listDays 1,
// 384 Agents non mesurés, 0 non distribué) : le jour compte comme non relevé, dans le jour, ses demi-heures et la période (O1, A2,
// tour 7). listGap : ces appels. Un jour non relevé se reconnaît à « non distribué » à 0 avec des Agents non mesurés : le 1/12
// (483 non distribués, 1 non mesuré) est un jour relevé ; le compter comme non relevé retirait ses 483 non distribués de la
// semaine sans les reporter, et les causes ne faisaient plus le Total (2 245 sur 2 728, relecture nuit 2). Aucun appel n'est
// retiré d'une cause : seuls les jours de liste lue (listDays, listQueued) changent, la colonne fait toujours son Total
function fixVoxList(d) {
    if (!d) return d
    const gaps = new Map()
    for (const day of d.days ?? []) {
        const q = qcObj(day.voxnode)
        const nm = q?.not_measured?.calls ?? 0
        if (q && q.listDays > 0 && nm > 0 && !(q.not_distributed?.calls > 0)) {
            gaps.set(day.date, { nm, queued: day.voxnode.queued ?? 0 })
            Object.assign(q, { listDays: 0, listQueued: 0, listGap: nm })
        }
    }
    if (gaps.size) {
        for (const r of d.rows ?? []) {
            const n = (r.dates ?? [r.key]).filter((x) => gaps.has(x)).length
            if (n) for (const c of r.cells ?? []) { const q = qcObj(c.voxnode); if (q?.listDays > 0) q.listDays = Math.max(0, q.listDays - n) }
        }
        const q = qcObj(d.fate?.voxnode)
        if (q?.listDays > 0) {
            const g = [...gaps.values()]
            const sum = (fn) => g.reduce((a, x) => a + fn(x), 0)
            q.listDays = Math.max(0, q.listDays - gaps.size)
            if (q.listQueued != null) q.listQueued = Math.max(0, q.listQueued - sum((x) => x.queued))
            q.listGap = sum((x) => x.nm)
        }
    }
    fixSlotLoss(d)
    if (d.previous) fixVoxList(d.previous)
    return d
}
// Demi-heure d'un jour où les pertes d'une plateforme ne sont pas mesurées : l'API laisse ses pertes à null et la case « all »
// ne compte que l'autre plateforme. Même règle que le jour (fate) : tous ses non décrochés en moment inconnu ; les autres pertes
// et les mis en file de « all » à null (pas une somme), sauf « moment inconnu » = somme des deux (A1, finition 1)
const LOSS_KEYS = ['queued', 'lostQueue', 'lostForced', 'lostIntro', 'lostForcedWait']
function fixSlotLoss(d) {
    for (const r of d.rows ?? []) {
        for (const c of r.cells ?? []) {
            if (!c.all) continue
            const miss = ['server', 'voxnode'].filter((p) => c[p]?.calls > 0 && c[p].lostQueue == null && c[p].answered != null)
            if (!miss.length) continue
            for (const p of miss) c[p].lostUnknown = Math.max(0, c[p].calls - c[p].answered)
            for (const k of LOSS_KEYS) c.all[k] = null
            c.all.lostUnknown = (c.server?.lostUnknown ?? 0) + (c.voxnode?.lostUnknown ?? 0)
            c.lossGap = miss
        }
    }
}
// « Liste de Voxnode non relevée » (avec le nombre d'appels non classés quand la liste a manqué une partie du jour)
const noListTxt = (qc, p, when) => `${p === 'voxnode' ? 'Liste de Voxnode non relevée' : 'Relevé des agents non gardé'}${when ? ` ${when}` : ''}${qc?.listGap ? ` (${nf(qc.listGap)} appels mis en file en Agents non mesurés)` : ''}`
const hasQc = (P, p) => !!qcObj(P?.fate?.[p])

// ─── Écart : valeur, et dessous l'écart (ou la valeur comparée) ──────────────
function variation(cur, prev, kind) {
    if (cur == null || prev == null || (kind === 'pct' && !prev)) return null
    if (kind === 'pt' || kind === 'n') { cur = Math.round(cur * 10) / 10; prev = Math.round(prev * 10) / 10 }
    const diff = kind === 'pct' ? ((cur - prev) / prev) * 100 : cur - prev
    if (kind === 's') { const d = Math.round(diff); return { diff: d, text: d === 0 ? '0 s' : `${d > 0 ? '+' : '−'}${wait(Math.abs(d))}` } }
    const flat = Math.abs(diff) < 0.05
    if (kind === 'n') return { diff, text: `${flat ? '' : diff > 0 ? '+' : '−'}${nf(Math.abs(diff), 1)}` }
    return { diff, text: `${flat ? '' : diff > 0 ? '+' : '−'}${nf(Math.abs(diff), 1)}${kind === 'pt' ? ' pt' : ' %'}` }
}
// Couleur de l'écart : règle commune du kit (gapTone, décidée le 03/12) ; sense : sens déclaré du chiffre ('bad-up' : perdus en
// attendant un agent, attente d'un agent, sonneries non décrochées ; défaut 'neutral' : volumes, heures, parts d'une répartition,
// avant la file, moment inconnu, rejets : jamais en couleur ; quatre faits distincts, décision du propriétaire du 03/12).
// Pas de vert sur cette page (elle n'en avait pas). Parts et sonneries / 100 : couleur sur les valeurs arrondies, comme l'écart écrit
// Ligne de comparaison toujours réservée : « — » quand il n'y a pas d'écart (raison en infobulle)
function cell(fmt, v, p, kind, mode, comp = { ok: true }, tipMore = '', sense = 'neutral') {
    const tip = (...a) => a.filter(Boolean).join(' · ') || undefined
    if (v == null) return { v: '—', c: kind ? '—' : '', tip: tip(tipMore) }
    if (!kind) return { v: fmt(v), c: '', tip: tip(tipMore) }
    // Écart refusé (plateformes ou mesures différentes) : en Valeur comparée, la valeur de J-7 reste un fait et s'affiche ;
    // « — » seulement si elle manque, ou pour 0 contre 0 (N1, finition 3)
    if (!comp.ok) return mode !== 'delta' && p != null && !(v === 0 && p === 0) ? { v: fmt(v), c: fmt(p), tip: tip(tipMore, `Comparé : ${fmt(p)}`, comp.why?.replace(/ : pas d'écart.*$/, " : écart non calculé")) } : { v: fmt(v), c: '—', tip: tip(tipMore, comp.why) }
    if (v === 0 && p === 0) return { v: fmt(v), c: '—', tip: tip(tipMore, "0 contre 0 : pas d'écart") }
    const vr = variation(v, p, kind)
    if (!vr) return { v: fmt(v), c: '—', tip: tip(tipMore, 'Pas de valeur à comparer') }
    const r1 = (z) => (kind === 'pt' || kind === 'n' ? Math.round(z * 10) / 10 : z)
    return { v: fmt(v), c: mode === 'delta' ? vr.text : fmt(p), tone: mode === 'delta' ? gapTone(sense, r1(v), r1(p), { pt: kind === 'pt' }) : '', gap: sense, tip: tip(tipMore, `Comparé : ${fmt(p)} (${vr.text})`) }
}
// Zéro, quel que soit le format (0, 0,0, 0,0 %, 0 s, 0 h 00) : toujours grisé
const isZero = (v) => /^0(,0+)?( %| pt| s| h 00)?$/.test(String(v))
const withCls = (c, ...cls) => ({ ...c, cls: [...cls, isZero(c.v) && 'zero'].filter(Boolean).join(' ') })
const plain = (v, ...cls) => withCls({ v, c: '' }, ...cls)

// ─── Chiffres d'une plateforme : fate (période), weeksSummary[i] (semaine), days[i] (jour) ──
// cov : jours ouverts (open) ; appels tous les jours (v) ; pertes mesurées tous les jours (q, qn jours) ; les deux plateformes (pf)
function pfFacts(x, cov) {
    if (!x) return null
    const qc = qcObj(x)
    const q = cov.qn > 0
    return {
        calls: x.calls, answered: x.answered, lost: x.lost, other: x.other,
        pct: q && x.queued ? (x.lostQueue / x.queued) * 100 : null, pctN: { lq: x.lostQueue, mis: x.queued },
        lq: q ? x.lostQueue : null, ns: q ? x.lostNotServed : null, intro: q ? x.lostForced : null, unk: x.lostUnknown,
        p90: x.realWait?.p90 ?? null, med: x.realWait?.median ?? null, max: x.realWait?.max ?? null, n: x.realWait?.n ?? null,
        free: qc ? qcFree(qc)?.calls ?? null : null, freePartial: !!qcFree(qc)?.partial, cov,
        // Appels = décrochés + ces trois + ni décrochés ni perdus (lost de l'API = leur somme, jamais affiché comme « perdus »)
        raw: { lq: x.lostQueue ?? 0, intro: x.lostForced ?? 0, unk: x.lostUnknown ?? 0 },
    }
}
// Présence des plateformes sur une période : par plateforme, appels tous les jours (a), aucun jour (n) ou certains jours (s).
// Une plateforme se compare si la répartition est la même des deux côtés et sans jour partiel (N3 : Voxnode seul les deux fois)
const pfSig = (s, x, o) => [s, x].map((n) => (n === o ? 'a' : n ? 's' : 'n')).join('')
function periodCov(C, p) {
    const pf = pfSig(C.server.withCalls, C.voxnode.withCalls, C.days)
    if (p === 'all') return { open: C.days, v: true, q: C.server.lossMeasured === C.days && C.voxnode.lossMeasured === C.days, qn: Math.max(C.server.lossMeasured, C.voxnode.lossMeasured), pf }
    return { open: C.days, v: C[p].withCalls === C.days, q: C[p].lossMeasured === C.days, qn: C[p].lossMeasured, pf }
}
function periodFacts(P, p) {
    if (!P?.coverage?.days) return null
    const x = pfFacts(P.fate[p], periodCov(P.coverage, p))
    if (p === 'all') {
        x.p90 = x.med = x.max = x.n = null
        // % des mis en file du Total : sur les seuls jours où les pertes des deux plateformes sont mesurées (O3)
        const both = (P.days ?? []).filter((d) => !d.closed && d.server?.lossMeasured && d.voxnode?.lossMeasured)
        const s = (k) => both.reduce((a, d) => a + (d.server?.[k] ?? 0) + (d.voxnode?.[k] ?? 0), 0)
        x.pctDays = both.length
        x.pct = both.length && s('queued') ? (s('lostQueue') / s('queued')) * 100 : null
        x.pctN = { lq: s('lostQueue'), mis: s('queued') }
    }
    return x
}
function weekFacts(w, p) {
    if (!w?.[p]) return null
    const dd = (q) => w[q].days ?? { calls: 0, loss: 0 }
    const o = w.openDays
    return pfFacts(w[p], { open: o, v: dd(p).calls === o, q: dd(p).loss === o, qn: dd(p).loss, pf: pfSig(dd('server').calls, dd('voxnode').calls, o) })
}
function dayFacts(d, p) {
    if (!d || d.closed) return null
    return pfFacts(d[p], { open: 1, v: d[p]?.calls > 0, q: !!d[p]?.realWait, qn: d[p]?.realWait ? 1 : 0, pf: pfSig(d.server?.calls > 0 ? 1 : 0, d.voxnode?.calls > 0 ? 1 : 0, 1) })
}
function compFor(c, x, y, p) {
    if (!y) return { ok: false, why: 'Pas de période comparée' }
    if (x.cov.open !== y.cov.open) return { ok: false, why: `${x.cov.open} jours ouverts contre ${y.cov.open} : pas d'écart` }
    const need = [...(c.need ?? []), ...(p !== 'all' && c.pfNeed ? ['pf'] : [])]
    const miss = need.filter((k) => (k === 'pf' ? x.cov.pf !== y.cov.pf || x.cov.pf.includes('s') : k === 'qs' ? x.cov.qn !== y.cov.qn || x.cov.q !== y.cov.q : !x.cov[k] || !y.cov[k]))
    if (!miss.length) return { ok: true }
    return { ok: false, why: miss.includes('qs') && !miss.includes('pf') ? `Pertes mesurées ${jours(x.cov.qn)} contre ${jours(y.cov.qn)} : pas d'écart` : miss.includes('pf') ? "Plateformes présentes différemment d'une période à l'autre (ou certains jours seulement) : pas d'écart" : miss.includes('q') ? "Mesure absente certains jours d'une des deux périodes : pas d'écart" : "Plateforme sans appels certains jours : pas d'écart" }
}

// ─── Colonnes du bloc 1 (et de Jour par jour / Semaine par semaine) ─────────
const VOX_MED = "Chez Voxnode : attente en deux temps : une partie des appels est prise aussitôt, les autres restent 1 à 3 min en file ; la médiane peut valoir 0 s"
const B1_COLS = [
    { k: 'calls', label: 'Appels', f: (v) => nf(v), kind: 'pct', need: ['v'], pfNeed: true, tip: "Appels aux heures d'ouverture, sans les tests ni l'agent IA (donc différents du Dashboard) = décrochés + perdus en attendant un agent + avant la file + moment inconnu + ni décrochés ni perdus" },
    { k: 'answered', label: 'Décrochés', f: (v) => nf(v), kind: 'pct', need: ['v'], pfNeed: true, tip: 'Appels décrochés par un agent' },
    { k: 'pct', label: '% des\nmis en file', sense: 'bad-up', f: (v) => pc(v), kind: 'pt', need: ['q'], gs: true, strong: true, grp: 'lq', tip: "Perdus en attendant un agent / mis en file (passés en file d'attente d'un agent, agent sonné aussitôt compris). Moment inconnu hors du calcul. Total : les deux plateformes, sur les seuls jours où leurs pertes sont mesurées" },
    { k: 'lq', label: 'Appels', sense: 'bad-up', f: (v) => nf(v), kind: 'pct', need: ['q'], pfNeed: true, grp: 'lq', tip: "Raccrochés en attendant un agent (après l'attente imposée, s'il y en a une)" },
    { k: 'ns', label: 'Jamais servis', sense: 'bad-up', f: (v) => nf(v), kind: 'pct', need: ['q'], pfNeed: true, grp: 'lq', tip: "Parmi les perdus en attendant un agent : aucun appel du même numéro décroché après lui dans la journée, sur les deux plateformes (vue coupée : avant l'heure de coupe) ; numéros masqués exclus." },
    { k: 'p90', label: '9 sur 10', sense: 'bad-up', f: wait, kind: 's', need: ['q'], gs: true, grp: 'wait', tip: "Attente d'un agent, sonnerie comprise, que 9 décrochés sur 10 n'ont pas dépassée. Décrochés seulement ; Voxnode à 10 s près" },
    { k: 'med', label: 'Médiane', sense: 'bad-up', f: wait, kind: 's', need: ['q'], grp: 'wait', tip: "Attente d'un agent, sonnerie comprise, que la moitié des décrochés n'a pas dépassée. Voxnode à 10 s près" },
    // Comportement de l'appelant (décision du propriétaire, 03/12) : hors des perdus, comptés dans aucun total de perdus, toujours gris
    { k: 'intro', label: 'Avant la file', f: (v) => nf(v), kind: 'pct', need: ['q'], pfNeed: true, gs: true, grp: 'other', tip: "Raccrochés pendant le message d'accueil ou l'attente imposée (voulue), avant de demander un agent : comportement de l'appelant, pas faute d'agents ; compté dans aucun total de perdus" },
    // A4, tour 7 : même couverture des pertes des deux côtés (aucun jour mesuré des deux côtés compris : même définition)
    { k: 'unk', label: 'Moment inconnu', w: '120px', f: (v) => nf(v), kind: 'pct', need: ['qs'], pfNeed: true, grp: 'other', tip: "Raccrochés sans agent dont le moment n'est pas mesuré, jours non mesurés compris ; compté dans aucun total de perdus" },
]
const B1_GRPS = { lq: ['Perdus en attendant un agent', "Raccrochés en attendant un agent (après l'attente imposée, s'il y en a une)"], other: ['Autres non décrochés', "Raccrochés avant de demander un agent (accueil, attente imposée) ou à un moment non mesuré : comportement de l'appelant, pas une perte faute d'agents ; comptés dans aucun total de perdus"], wait: ["Attente d'un agent", 'Décrochés seulement, sonnerie comprise ; Voxnode à 10 s près ; jamais cumulée entre plateformes'], free: ['', ''], res: ['Première cause', 'Chaque appel mis en file compté dans sa première cause, comme au bloc Appels mis en file (trois des causes ici)'] }
// En-têtes de groupe d'une liste de colonnes (grp, gs)
function groupsOf(cols, names) {
    const out = []
    let i = 0
    while (i < cols.length) {
        const c = cols[i]
        let n = 1
        if (c.grp) while (cols[i + n]?.grp === c.grp) n++
        out.push({ label: c.grp ? names[c.grp]?.[0] ?? '' : '', tip: c.grp ? names[c.grp]?.[1] : undefined, span: n, gs: c.gs })
        i += n
    }
    return out
}
const colsOf = (cols) => cols.map((c) => ({ label: c.label, sub: c.sub, tip: c.tip, cls: c.gs ? 'gs' : '', w: c.w }))
// Cellules d'une ligne : x (période), y (comparée), p (plateforme ou all), comps (écarts des plateformes, pour le Total)
// Téléphone (≤ 600 px) : la réponse à « le service a-t-il été bon ? » dans le premier écran : groupes Perdus en attendant un agent
// (% des mis en file en tête) et Attente d'un agent juste après Plateforme, puis Appels, Décrochés, Autres perdus. Groupes gardés
// entiers ; ordre inchangé au-delà (O3, finition 2 ; même règle que le bloc 2, N2 finition 1)
const B1_PHONE = ['lq', 'wait', undefined, 'other']
const b1Cols = () => (narrow.value ? B1_PHONE.flatMap((g) => B1_COLS.filter((c) => c.grp === g)).map((c, i, a) => ({ ...c, gs: i > 0 && a[i - 1].grp !== c.grp && !!(c.grp || a[i - 1].grp) })) : B1_COLS)
function b1Cells(x, y, mode, p, comps, hold, cols = B1_COLS) {
    return cols.map((c) => {
        const cls = [c.gs && 'gs', c.strong && 'strong']
        if (!x) return plain('—', ...cls)
        let more = ''
        if (c.k === 'pct' && x.pctN?.mis) more = `${nf(x.pctN.lq)} perdus / ${nf(x.pctN.mis)} mis en file${p === 'all' ? ` (deux plateformes, sur ${jours(x.pctDays)} où leurs pertes sont mesurées)` : ''}${x.ring != null ? ` ; ${x.ringTxt}` : ''}`
        if (c.k === 'pct' && p === 'all' && !x.pctN?.mis) more = 'Aucun jour où les pertes des deux plateformes sont mesurées'
        if (c.k === 'lq' && x.fast) more = `Dont ${nf(x.fast)} perdus en moins de 5 s, surtout des appels sans attente imposée (prioritaires)`
        if (c.k === 'p90' && x.n) more = `Sur ${nf(x.n)} décrochés mesurés · la plus longue : ${waitOf(p)(x.max)}`
        if (c.k === 'med' && p === 'voxnode') more = VOX_MED
        if (c.k === 'unk' && x.unk30) more = `Dont ${nf(x.unk30)} raccrochés en moins de 30 s`
        if (c.k === 'unk' && p === 'voxnode') more = [more, "Chez Voxnode : raccrochés avant d'apparaître chez Voxnode (en général pendant l'accueil), et tous les perdus des jours non mesurés"].filter(Boolean).join(' · ')
        if ((c.k === 'p90' || c.k === 'med') && p === 'voxnode') more = [more, "Chez Voxnode : attente dans leur file après l'attente imposée ; valeur et écart à 10 s près"].filter(Boolean).join(' · ')
        // O3, tour 7 : part des appels de la perte « Avant la file », comme la case Appels
        if (c.k === 'intro' && x.intro != null && x.calls) more = `${pc((x.intro / x.calls) * 100)} des appels`
        if (c.k === 'calls' && x.share != null) more = `${pc(x.share)} des appels · ${nf(x.answered)} décrochés + ${nf(x.raw.lq)} perdus en attendant un agent + ${nf(x.raw.intro)} avant la file + ${nf(x.raw.unk)} moment inconnu + ${nf(x.other)} ni décrochés ni perdus`
        let comp = hold ? { ok: false, why: hold, dash: true } : compFor(c, x, y, p)
        if (comps?.out) comps.out[c.k] = comp
        // Appels et décrochés d'une plateforme présente certains jours seulement : pas d'écart sur sa ligne, mais le Total couvre
        // tout le centre chaque jour, des deux côtés : son écart reste juste, et l'infobulle le dit (N3, finition 2)
        if (comps?.out && !comp.ok && c.need?.includes('v') && comp.why?.startsWith('Plateformes présentes')) comp = { ...comp, why: `${comp.why} sur cette ligne ; le Total (tout le centre, tous les jours) se compare` }
        // % du Total : écart seulement sur le même nombre de jours mesurés des deux côtés (O3)
        if (p === 'all' && c.k === 'pct') comp = !y ? { ok: false, why: 'Pas de période comparée' } : x.pctDays && x.pctDays === y.pctDays ? { ok: true } : { ok: false, why: `Pertes des deux plateformes mesurées ${jours(x.pctDays ?? 0)} contre ${jours(y.pctDays ?? 0)} : pas d'écart` }
        // Total : pas d'écart si une plateforme n'est pas mesurée sur toute la période comparée (un 0 contre 0 ne l'annule pas) ;
        // les appels et décrochés du Total couvrent tout le centre quelle que soit la répartition entre plateformes : écart gardé
        if (p === 'all' && c.k !== 'pct' && comp.ok && !c.need?.includes('v') && comps?.of && !comps.of.every((o) => o[c.k]?.ok)) comp = { ok: false, why: "Une plateforme n'est pas mesurée sur toute la période comparée : pas d'écart sur le Total" }
        if (comp.ok && variation(x[c.k], y?.[c.k], c.kind) == null) comp = { ok: false, why: x[c.k] === 0 && y?.[c.k] === 0 ? "0 contre 0 : pas d'écart" : 'Pas de valeur à comparer' }
        // Voxnode : attentes et écarts sur les valeurs à 10 s près
        const r10 = (z) => (z == null || p !== 'voxnode' || c.kind !== 's' ? z : Math.round(z / 10) * 10)
        return withCls(cell(c.f, r10(x[c.k]), r10(y?.[c.k]), c.kind, mode, comp, more, c.sense), ...cls)
    })
}
// La période affichée, au même format que « vs … » : « jeudi 15 octobre », « semaine du 12 octobre », « 2 nov. – 29 nov. » (N6, D7, tour 6)
function periodName(v) {
    const wk = (s) => `${parse(s).getDate() === 1 ? '1er' : parse(s).getDate()} ${MONTHS[parse(s).getMonth()]}`
    if (v.kind === 'day') return NB(longDate(v.cur.from))
    if (v.kind === 'week') return `semaine du ${NB(wk(v.cur.from))}`
    return `${NB(shortDate(v.cur.from))} – ${NB(shortDate(v.cur.to))}`
}
// « vs … » : la période réellement comparée ; semaine en cours : les mêmes jours de la semaine précédente (O1)
function vsOf(v) {
    if (!v?.prev) return ''
    // La date ne se coupe jamais (D9, tour 6)
    if (v.kind === 'day') return NB(`vs ${longDate(v.prev.from)}`)
    if (v.kind === 'week') {
        const n = v.cur.days.filter((d) => !d.closed).length
        const wk = `${parse(v.prev.from).getDate() === 1 ? '1er' : parse(v.prev.from).getDate()} ${MONTHS[parse(v.prev.from).getMonth()]}`
        // Semaine commencée : coupée aujourd'hui (until), ou arrêtée à hier avant l'ouverture du jour (O1)
        const partial = !!v.until || v.cur.to < addDays(v.cur.from, 5)
        if (partial && n === 1) return NB(`vs ${longDate(v.prev.from)}`)
        if (partial) return `vs les mêmes jours de la semaine du ${NB(wk)} (${NB(`${n} j`)})`
        return NB(`vs semaine du ${wk}`)
    }
    return `${NB(`vs ${shortDate(v.prev.from)}`)} – ${NB(shortDate(v.prev.to))}`
}
const subOf = (v, compared, lead = "aux heures d'ouverture") => [`${lead}${upTo(v.until)}`, compared ? vsOf(v) : ''].filter(Boolean).join(' · ')
// Aujourd'hui : le pas à pas dit « Aujourd'hui », le sous-titre du premier bloc donne la date (O6, finition 2)
const subVs = computed(() => subOf(V.value, !!V.value?.prev && block1.value?.compared !== false, V.value?.today ? `${NB(longDate(V.value.date))}, aux heures d'ouverture` : undefined))

// ─── Bloc 1. Le service ─────────────────────────────────────────────────────
const block1 = computed(() => {
    const v = V.value
    if (!v || v.closed || v.notYet) return null
    // Aucun appel dans tout le centre (aujourd'hui en début de journée) : un message comme les autres blocs, pas un tableau de
    // « — » ; la comparaison reste dite, avec le même jour de J-7 à la même heure (D1, finition 3)
    if (!v.cur.fate?.all?.calls) {
        const n = v.kind === 'day' ? v.prev?.fate?.all?.calls : null
        const was = n ? ` ${cap(longDate(v.prev.from))}${v.today ? ' à la même heure' : ''} : ${nf(n)} appel${n > 1 ? 's' : ''}.` : ''
        return { t: null, none: `Aucun appel ${v.today ? "pour l'instant" : v.kind === 'day' ? 'ce jour-là' : 'sur cette période'}.${was}`, compared: false }
    }
    const H = v.cur.hangups
    const fast = (p) => (H ? (p === 'all' ? H.server[0].queue + H.voxnode[0].queue : H[p][0].queue) : null)
    const comps = { server: {}, voxnode: {} }
    const rows = {}
    const cols = b1Cols()
    for (const [p, label] of [['server', 'Notre serveur'], ['voxnode', 'Voxnode'], ['all', 'Total']]) {
        const x = periodFacts(v.cur, p)
        // Période comparée d'avant le 3/11 : notre serveur n'y est pas mesuré, pas de valeur comparée (pas un 0)
        const y = v.prev && !srvNone(p, v.prev.to) ? periodFacts(v.prev, p) : null
        if (x) x.fast = fast(p)
        // O4, finition 2 : moment inconnu raccroché en moins de 30 s (tranches de Détail des appels)
        if (x && H?.buckets) { const u30 = (q) => H.buckets.reduce((a, b, i) => a + (b.to != null && b.to <= 30 ? H[q][i]?.unknown ?? 0 : 0), 0); x.unk30 = p === 'all' ? u30('server') + u30('voxnode') : u30(p) }
        if (x && p !== 'all') x.share = v.cur.fate.all.calls ? (x.calls / v.cur.fate.all.calls) * 100 : null
        // O6 : perdus pendant la toute première sonnerie (notre serveur) ou dans les 10 premières secondes de file (Voxnode)
        const ao = p !== 'all' ? qcObj(v.cur.fate[p])?.at_once : null
        if (x && ao) { x.ring = ao.lost; x.ringTxt = p === 'server' ? `dont ${nf(ao.lost)} pendant la première sonnerie` : `dont ${nf(ao.lost)} perdus pendant que l'agent sonnait (10 s de file au plus)` }
        const C = v.cur.coverage
        // Vue Jour : une plateforme sans appel n'a pas de pertes à mesurer (« pertes non mesurées » seulement si elle a eu des
        // appels sans mesure des pertes, D1, finition 3)
        const partial = p !== 'all' && C && (v.kind === 'day' ? C[p].lossMeasured < C[p].withCalls : C[p].lossMeasured < C.days)
        const noCalls = partial && C[p].withCalls < C.days && C[p].lossMeasured === C[p].withCalls
        // Total : son % des mis en file ne porte que sur les jours où les deux plateformes sont mesurées ; dit sur la rangée,
        // comme la couverture des plateformes (A3, finition 1)
        const allPart = p === 'all' && v.kind !== 'day' && x?.pctDays != null && C && x.pctDays < C.days
        if (srvNone(p, v.cur.to)) {
            rows[p] = { key: p, label, strong: true, cls: 'r-plain', ltip: SRV_NONE, cells: [...srvDash(b1Cells(x, null, cmp.b1, p, { out: comps[p] }, null, cols)), ...(v.kind === 'day' ? [] : [{ ...plain('—', 'gs'), tip: 'Hors horaires : tout le centre seulement (rangée Total)' }])] }
            continue
        }
        rows[p] = {
            key: p, label, strong: true, cls: p === 'all' ? 'r-total' : 'r-plain',
            // « 23 j sur 24 » sur une ligne (D4, N4) ; le sens est dans l'infobulle
            // Vue Jour : « pertes non mesurées » plutôt que « 0 j sur 1 » (N10, O11)
            // O2, finition 2 : ce que couvre le nombre de jours, dit en un mot (« pertes sur 18 j » : appels et décrochés couvrent
            // toute la période ; « appels sur 23 j » : plateforme sans appels certains jours), même forme que « % sur 18 j »
            sub: partial ? NB(v.kind === 'day' ? 'pertes non mesurées' : noCalls ? `appels sur ${C[p].withCalls} j` : `pertes sur ${C[p].lossMeasured} j`) : allPart ? NB(`% sur ${x.pctDays} j`) : undefined,
            ltip: partial ? `${noCalls ? `Appels ${jours(C[p].withCalls)} sur ${C.days} ; ` : ''}Pertes mesurées ${jours(C[p].lossMeasured)} sur ${C.days} ; appels et décrochés : tous les jours où la plateforme a des appels ; les perdus des jours non mesurés sont comptés en moment inconnu` : allPart ? `% des mis en file : sur les ${jours(x.pctDays)} où les pertes des deux plateformes sont mesurées ; les autres colonnes additionnent les plateformes sur leurs jours mesurés` : undefined,
            cells: [...b1Cells(x, y, cmp.b1, p, p === 'all' ? { of: [comps.server, comps.voxnode] } : { out: comps[p] }, null, cols), ...(v.kind === 'day' ? [] : [p === 'all' ? outTotal(v, x, y) : { ...plain('—', 'gs'), tip: 'Hors horaires : tout le centre seulement (rangée Total)' }])],
        }
    }
    const list = [rows.all, rows.server, rows.voxnode]
    const compared = list.some((r) => r.cells.some((c) => c.c && c.c !== '—'))
    // Vue Jour : « Moment inconnu » est la dernière colonne (retrait de bord à droite) : un peu plus large pour tenir sur une ligne
    return { t: { cls: 'dense pin', lw: 'var(--ui-lw)', first: 'Plateforme', cols: [...colsOf(cols).map((c, i, a) => (v.kind === 'day' && i === a.length - 1 && c.w ? { ...c, w: '132px' } : c)), ...(v.kind === 'day' ? [] : [OUT_COL(v.kind)])], groups: [...groupsOf(cols, B1_GRPS), ...(v.kind === 'day' ? [] : [{ label: '', span: 1, gs: true }])], rows: list }, compared }
})

// ─── Bloc 2. Demi-heure par demi-heure (vue Jour) ───────────────────────────
// Rampe sur Perdus et Agents manquants (mêmes niveaux que la grille)
const BINS = [1, 2, 3, 5, 10]
const binLevel = (bins, v) => (v > 0 ? Math.max(1, bins.filter((b) => v >= b).length) : 0)
const binLabels = (bins, fmt, int) => bins.map((b, i) => (i === bins.length - 1 ? `${fmt(b)} et plus` : int ? (bins[i + 1] - b === 1 ? fmt(b) : `${fmt(b)} à ${fmt(bins[i + 1] - 1)}`) : i === 0 ? `moins de ${fmt(bins[1])}` : `${fmt(b)} à ${fmt(bins[i + 1] - 0.1)}`))
const SHORT_TIP = "Agents manquants, 1 min sur 10 : au moins une minute sur dix de la demi-heure, il manquait au moins ce nombre d'agents libres pour les clients en attente. Un agent qui sonne pour un client n'est disponible pour personne d'autre"
const VOX_SHORT = "Chez Voxnode, un client laissé en file alors qu'un agent est libre compte aussi parmi les clients en attente."
const WORST_TIP = "Manque au pire moment : le plus grand nombre de clients en attente au-delà des agents libres, sur une minute de la demi-heure (moyenne par jour sur plusieurs jours)"
const worstTip = (sh) => (sh ? `Pire moment : ${n01(sh.maxAvg)} clients sans agent libre${sh.maxDays > 1 ? ` en moyenne sur ${sh.maxDays} jours ; record sur la période : ${nf(sh.max)}` : ''} · ${n01(sh.minutes)} minutes en manque${sh.maxDays > 1 ? ' par jour' : ''}` : '')
function slotFacts(c, p) {
    const x = c[p]
    const qc = qcObj(x)
    return {
        calls: x.calls ?? null, before: x.lostForced ?? null, mis: x.queued ?? null, lost: x.lostQueue ?? null, p90: x.realWait?.p90 ?? null,
        free: qc ? qcFree(qc)?.calls ?? null : null, freePartial: !!qcFree(qc)?.partial, other: qc ? qcGet(qc, 'other_free')?.calls ?? null : null, short: qc ? qcGet(qc, 'short')?.calls ?? null : null,
        sh: c.live?.[p]?.shortHigh?.value ?? null, sl: c.live?.[p]?.surplusLow?.value ?? null, rec: c.live?.[p]?.short ?? null,
    }
}
const FREE_TIP_SRV = "Agent libre, client resté en file : agent sonné, pas décroché + agent libre, non distribué. Le détail (agent sonné / agent libre non distribué) est au bloc Appels mis en file."
const FREE_TIP_VOX = "Agent libre, client resté en file : agents libres selon nous et sans appel selon Voxnode plus nombreux que les clients en file (les sonneries de Voxnode ne sont pas visibles)"
// En-têtes sur deux lignes au plus (décision 2) : la précision passe en sous-ligne grise, le libellé complet en infobulle
const B2_COLS = [
    { k: 'calls', grp: 'all', label: 'Appels', f: (v) => nf(v), tip: "Tous les appels de la demi-heure (heure d'appel)" },
    { k: 'before', grp: 'all', label: 'Avant\nla file', f: (v) => nf(v), tip: "Avant la file : raccrochés pendant le message d'accueil ou l'attente imposée, avant de demander un agent ; comportement de l'appelant, compté dans aucun total de perdus" },
    { k: 'mis', grp: 'mis', gs: true, label: 'Appels', f: (v) => nf(v), tip: "Passés en file d'attente d'un agent (agent sonné aussitôt compris), par demi-heure d'entrée en file ; peut dépasser les appels de la demi-heure" },
    { k: 'lost', grp: 'mis', label: 'Perdus', f: (v) => nf(v), ink: true, tip: 'Perdus en attendant un agent' },
    { k: 'p90', grp: 'mis', label: 'Attente\n9 sur 10', f: wait, wt: true, tip: "Attente d'un agent que 9 décrochés sur 10 n'ont pas dépassée, sonnerie comprise" },
    { k: 'free', grp: 'res', gs: true, res: true, label: (p) => (p === 'voxnode' ? 'Agent libre' : 'Agent sonné\nou libre'), f: (v) => nf(v), tip: (p) => (p === 'voxnode' ? FREE_TIP_VOX : FREE_TIP_SRV) },
    { k: 'other', grp: 'res', res: true, label: "Libres sur\nl'autre", f: (v) => nf(v), tip: "Libres seulement sur l'autre plateforme : à au moins une minute de l'attente, manque sur sa plateforme, agents libres sur l'autre" },
    { k: 'short', grp: 'res', res: true, label: "Pas assez\nd'agents", f: (v) => nf(v), tip: "Pas assez d'agents libres : à au moins une minute de l'attente, manque sur sa plateforme et aucun agent libre de trop sur l'autre" },
    { k: 'sh', grp: 'ag', gs: true, label: 'Agents\nmanquants', sub: '1 min sur 10', f: agi, ink: true, tip: "Agents manquants, 1 min sur 10 : au moins une minute sur dix de la demi-heure, il manquait au moins ce nombre d'agents libres pour les clients en attente" },
    { k: 'sl', grp: 'ag', label: 'Libres\nsans client', sub: '9 min sur 10', f: agi, tip: "Libres sans client, 9 min sur 10 : neuf minutes sur dix de la demi-heure, au moins ce nombre d'agents était libre sans client en attente" },
    { k: 'present', grp: 'team', gs: true, label: 'En poste', f: ag1, tip: 'Agents en poste en moyenne (feuille de présence), pauses et déjeuners exclus ; les deux plateformes (la feuille de présence ne dit pas la plateforme)' },
    { k: 'pause', grp: 'team', label: 'En pause', f: ag1, tip: 'Agents en pause en moyenne (feuille de présence) ; les deux plateformes (la feuille de présence ne dit pas la plateforme)' },
    { k: 'lunch', grp: 'team', label: 'En déjeuner', f: ag1, tip: 'Agents en déjeuner en moyenne (feuille de présence) ; les deux plateformes (la feuille de présence ne dit pas la plateforme)' },
]
// Téléphone (≤ 600 px, comme le thème)
const narrow = ref(false)
// Portable (901 à 1 320 px, retraits serrés du thème) : le bloc 2 tient dans sa carte (D2, finition 2)
const mid = ref(false)
let mq = null
let mq2 = null
const onMq = () => { narrow.value = !!mq?.matches; mid.value = !!mq2?.matches }
onMounted(() => { mq = window.matchMedia('(max-width: 600px)'); mq2 = window.matchMedia('(min-width: 901px) and (max-width: 1320px)'); onMq(); mq.addEventListener('change', onMq); mq2.addEventListener('change', onMq) })
onBeforeUnmount(() => { mq?.removeEventListener('change', onMq); mq2?.removeEventListener('change', onMq) })
// Une demi-heure sans donnée (aucun appel dans tout le centre, aucun relevé des téléphones) : « — » dans toute la rangée (décision 9)
const noData = (c) => !c.all?.calls && !c.live
const block2 = computed(() => {
    const v = V.value
    if (!v || v.kind !== 'day' || v.closed || v.notYet) return null
    const row = v.cur.rows[0]
    const p = f.pf
    const sub = `aux heures d'ouverture${upTo(v.until)}`
    // Hors horaires du jour : sous les demi-heures, avec ses décrochés et ses perdus (tout le centre ; aujourd'hui, ceux d'avant
    // l'ouverture). Une note : la colonne Heure (72 px) ne tient pas « Hors horaires » sur une ligne
    const oh = v.cur.fate?.outsideHours
    const ohN = v.cur.days?.[0]?.outsideHours ?? oh?.calls ?? 0
    const outNote = ohN ? `Hors horaires, tout le centre : ${nf(ohN)} appel${ohN > 1 ? 's' : ''}${oh ? `, dont ${nf(oh.answered)} décroché${oh.answered > 1 ? 's' : ''} et ${nf(oh.lost)} non décroché${oh.lost > 1 ? 's' : ''}` : ''}.` : ''
    // Plateforme choisie sans aucun appel ni relevé ce jour-là : une note, pas 24 rangées de « — » (D4, P5, tour 6)
    if (srvNone(p, v.cur.to)) return { sub, outNote, t: null, none: `${SRV_NONE}.`, legends: [] }
    if (!v.cur.fate?.[p]?.calls && !row.cells.some((z) => z.state === 'open' && z.live?.[p])) return { sub, outNote, t: null, none: `Aucun appel sur ${PFL[p]} ${v.today ? "pour l'instant" : 'ce jour-là'}.`, legends: [] }
    // Colonnes « Client resté en file » : seulement si le classement existe pour la plateforme
    const cols0 = B2_COLS.filter((c) => !c.res || row.cells.some((z) => z.state === 'open' && qcObj(z[p])))
    // Téléphone : « Mis en file » (Perdus, la colonne colorée) juste après l'Heure, dans le premier écran (N2, finition 1)
    const cols = narrow.value ? [...cols0.filter((c) => c.grp === 'mis'), ...cols0.filter((c) => c.grp !== 'mis')].map((c, i, a) => ({ ...c, gs: i > 0 && a[i - 1].grp !== c.grp })) : cols0
    const team = b2Team.value
    const teamName = team === 'all' ? 'Toutes les équipes' : teams.value.find((t) => t.id === team)?.name ?? team
    // Le choix de chaque sélecteur se lit dans l'en-tête des colonnes sur lesquelles il agit (N2, N9, finition 2)
    const names = { all: ['Tous les appels', "Tous les appels de la demi-heure, à l'heure d'appel"], mis: ['Mis en file', "Passés en file d'attente d'un agent"], res: ['Première cause', 'Chaque appel mis en file compté dans sa première cause, comme au bloc Appels mis en file (trois des causes ici)'], ag: [`Agents, ${PFL[p]}`, `Agents libres face aux clients en attente, selon nos téléphones, minute par minute, sur ${PFL[p]}`], team: [team === 'all' ? 'Agents présents, toutes les équipes' : `Agents présents, ${teamName}`, `En moyenne sur la demi-heure, feuille de présence : ${teamName.toLowerCase()}, les deux plateformes (la feuille de présence ne dit pas la plateforme)`] }
    const rows = []
    for (const c of row.cells) {
        if (c.state === 'closed') continue
        // Aujourd'hui : rien après la dernière demi-heure terminée (until), ni « 0 » ni rangée
        if (c.state !== 'open' || (v.until && c.slot >= v.until)) break
        const ag = team === 'all' ? c.agents : c.agentsByTeam?.[team]
        if (noData(c)) {
            rows.push({ key: c.slot, label: c.slot, lcls: 'dim-l', ltip: 'Aucun appel ni relevé des téléphones sur cette demi-heure', cells: cols.map((col) => plain('—', col.gs && 'gs')) })
            continue
        }
        const x = { ...slotFacts(c, p), present: ag?.present ?? null, pause: ag?.pause ?? null, lunch: ag?.lunch ?? null }
        const qc = qcObj(c[p])
        const nm = qc ? qcGet(qc, 'not_measured')?.calls ?? 0 : 0
        const noL = x.free == null && listNone(qc) ? noListTxt(qcObj(v.cur.fate[p]), p, v.today ? "aujourd'hui" : 'ce jour-là') : ''
        const ao = qc?.at_once?.lost
        rows.push({
            key: c.slot, label: c.slot, lcls: 'dim-l', link: c.slot, ltip: nm ? `${c.slot} – ${slotEnd(c.slot)} · ${nf(nm)} appel${nm > 1 ? 's' : ''} mis en file non mesuré${nm > 1 ? 's' : ''} (agents non mesurés)` : undefined,
            cells: cols.map((col) => {
                const W = waitOf(p)
                const tip = col.k === 'sh' ? [worstTip(x.rec), p === 'voxnode' ? VOX_SHORT : ''].filter(Boolean).join(' · ') : col.k === 'p90' && c[p].realWait ? `Sur ${nf(c[p].realWait.n)} décrochés · médiane ${W(c[p].realWait.median)} · la plus longue ${W(c[p].realWait.max)}` : col.k === 'free' && noL ? noL : col.k === 'free' && x.freePartial ? NOT_ND('cette demi-heure') : col.k === 'lost' && ao ? (p === 'server' ? `Dont ${nf(ao)} pendant la première sonnerie` : `Dont ${nf(ao)} perdus pendant que l'agent sonnait (10 s de file au plus)`) : undefined
                const lv = col.ink ? binLevel(BINS, x[col.k]) : 0
                return withCls({ v: (col.wt ? W : col.f)(x[col.k]), c: '', tip }, col.gs && 'gs', col.ink && 'ink', lv && `ui-ramp-${lv}`)
            }),
        })
    }
    const colsH = cols.map((c) => { const tip = typeof c.tip === 'function' ? c.tip(p) : c.tip; return { label: typeof c.label === 'function' ? c.label(p) : c.label, sub: c.sub, tip: v.until && c.k === 'mis' ? `${tip}. Vue coupée : un appel arrivé avant la coupure et entré en file après est rangé dans la dernière demi-heure` : tip, cls: [c.gs && 'gs', c.ink && 'ink'].filter(Boolean).join(' ') } })
    // Colonnes aux en-têtes courts à leur largeur (en-tête sur une ligne, valeurs courtes) ; les six colonnes aux en-têtes sur
    // deux lignes se partagent le reste (« Agent sonné » tient sur une ligne : 73 px de texte à 12,5 px). Sans le groupe
    // « Client resté en file », toutes les colonnes de chiffres se partagent la largeur à parts égales (D4, tour 6)
    // Portable (≤ 1 320 px, retraits de 5 px) : chaque colonne à la largeur de son en-tête, le tableau (982 px) tient dans la carte
    // de 1 016 px à 1 280 ; en dessous, il défile (D2, finition 2)
    const res = cols.some((c) => c.res)
    const W = mid.value && res ? { calls: '56px', before: '82px', mis: '56px', lost: '56px', p90: '62px', free: '86px', other: '70px', short: '72px', sh: '80px', sl: '78px', present: '66px', pause: '66px', lunch: '96px' }
        : res ? { calls: '68px', mis: '76px', lost: '68px', p90: '76px', present: '76px', pause: '72px', lunch: '104px' } : {}
    const widths = [mid.value ? '56px' : '72px', ...cols.map((c) => W[c.k] ?? null)]
    // Légende d'une mesure seulement si une de ses cases est colorée (O8, N10, tour 6)
    const inked = (k) => { const i = cols.findIndex((c) => c.k === k); return rows.some((r) => /ui-ramp-[1-9]/.test(r.cells[i]?.cls ?? '')) }
    // Même échelle pour les deux mesures : une seule légende qui les nomme (O5, finition 2)
    const ln = [['lost', 'Perdus'], ['sh', 'agents manquants']].filter(([k]) => inked(k)).map(([, l]) => l)
    const legends = ln.length ? [cap(ln.join(' et '))] : []
    return { sub, outNote, t: { cls: `dense pin b2${mid.value ? (res ? ' b2-mid' : ' b2-mid0') : ''}`, widths, first: 'Heure', cols: colsH, groups: groupsOf(cols, names), rows }, legend: binLabels(BINS, (x) => nf(x), true), legends }
})

// ─── Jour par jour (Semaine) / Semaine par semaine (4 semaines) ─────────────
const blockDays = computed(() => {
    const v = V.value
    if (!v || v.kind === 'day' || !v.prev || v.notYet) return null
    const p = f.pf
    const mode = cmp.b1
    // Mêmes colonnes que le bloc 1, dans le même ordre (décision 1 ; téléphone : O3) : « Agent libre, client resté en file » est au bloc Appels mis en file
    const cols = b1Cols()
    let rows
    let notes = []
    // Hors horaires : appels des jours ouverts hors des heures d'ouverture (tout le centre), comparés comme leurs voisines
    const allDays = [...v.cur.days, ...(v.prev.days ?? [])]
    const outOf = (from, to) => allDays.filter((d) => !d.closed && d.date >= from && d.date <= to).reduce((a, d) => a + (d.outsideHours ?? 0), 0)
    const outCell = (x, y, why) => withCls(cell((z) => nf(z), x, y, 'pct', mode, y == null ? { ok: false, why: why ?? 'Pas de valeur à comparer' } : { ok: true }, x ? OUT_TIP_CELL : ''), 'gs')
    if (v.kind === 'week') {
        const byDate = Object.fromEntries(allDays.map((d) => [d.date, d]))
        rows = v.cur.days.filter((d) => !d.closed).map((d) => {
            const x = dayFacts(d, p)
            const date = parse(d.date)
            // Aujourd'hui : « en cours », comparé à J-7 coupé à la même heure
            const live = d.date === today.value && !!v.until
            const j7 = byDate[addDays(d.date, -7)]
            const b1 = b1Cells(x, srvNone(p, j7?.date) ? null : dayFacts(j7, p), mode, p, undefined, null, cols)
            return { key: d.date, label: `${WD[date.getDay()]} ${date.getDate()}`, now: live ? 'en cours' : null, link: { period: 'day', date: d.date }, cells: [...(srvNone(p, d.date) ? srvDash(b1) : b1), outCell(d.outsideHours ?? 0, j7 && !j7.closed ? j7.outsideHours ?? 0 : null, j7?.closed ? 'Jour fermé la semaine précédente' : undefined)] }
        })
        notes = v.cur.days.filter((d) => d.closed).map((d) => `${cap(longDate(d.date))} : fermé, ${nf(d.outsideHours)} appels hors heures d'ouverture.`)
        // Un seul jour commencé : sa rangée répète le bloc Le service au chiffre près (O3, tour 6)
        if (rows.length < 2 && !notes.length) return null
    } else {
        const all = [...(v.prev.weeksSummary ?? []), ...v.cur.weeksSummary]
        rows = v.cur.weeksSummary.map((w) => {
            const x = weekFacts(w, p)
            const b = parse(w.to)
            const o = w.openDays
            const dd = w[p]?.days ?? { calls: 0, loss: 0 }
            const cov = [dd.calls < o ? `appels ${jours(dd.calls)}` : '', dd.loss < o ? `pertes mesurées ${jours(dd.loss)}` : ''].filter(Boolean).join(', ')
            const range = `${parse(w.from).getDate()}–${b.getDate()} ${MS[b.getMonth()]}`
            // « 5 j sur 6 » sur une ligne (D4, N4) ; le sens est dans l'infobulle
            const pw = all.find((z) => z.from === addDays(w.from, -7))
            // Semaine comparée : même nombre de jours ouverts (règle des autres colonnes)
            const b1 = b1Cells(x, srvNone(p, pw?.to) ? null : weekFacts(pw, p), mode, p, undefined, null, cols)
            const out = !pw ? outCell(outOf(w.from, w.to), null) : pw.openDays !== o ? outCell(outOf(w.from, w.to), null, `${o} jours ouverts contre ${pw.openDays} : pas d'écart`) : outCell(outOf(w.from, w.to), outOf(pw.from, pw.to))
            return { key: w.from, label: `Semaine ${weekNo(w.from)}`, strong: true, sub: cov ? `${range} · ${NB(`${Math.min(dd.calls, dd.loss)} j sur ${o}`)}` : range, ltip: cov ? `${PF[p]} : ${cov} sur ${o} ; les perdus des jours non mesurés sont comptés en moment inconnu` : undefined, link: { period: 'week', week: isoWeek(w.from) }, cells: [...(srvNone(p, w.to) ? srvDash(b1) : b1), out] }
        })
    }
    return {
        title: v.kind === 'week' ? 'Jour par jour' : 'Semaine par semaine',
        sub: v.kind === 'week' ? 'vs le même jour de la semaine précédente' : 'vs la semaine précédente',
        t: { cls: 'dense pin', lw: 'var(--ui-lw)', first: v.kind === 'week' ? 'Jour' : 'Semaine', cols: [...colsOf(cols), { label: 'Hors\nhoraires', tip: v.kind === 'week' ? OUT_TIP : `${OUT_TIP} ; jours ouverts de la semaine`, cls: 'gs' }], groups: [...groupsOf(cols, B1_GRPS), { label: '', span: 1, gs: true }], rows },
        note: notes.join(' '),
    }
})
const goRow = (link) => Object.assign(f, link)
// Hors horaires (voxnode118 StaffingStats, équipe « closed ») : appels d'un jour ouvert avant l'ouverture ou après la fermeture,
// tests et agent IA exclus, tout le centre ; comptés dans aucune autre colonne
const OUT_TIP = "Appels reçus avant l'ouverture ou après la fermeture d'un jour ouvert, tout le centre (les deux plateformes) ; comptés dans aucune autre colonne. Dessous : écart avec la période comparée"
const OUT_TIP_CELL = "Tout le centre, quelle que soit la plateforme choisie"
const OUT_COL = (kind) => ({ label: 'Hors\nhoraires', tip: kind === 'day' ? OUT_TIP : `${OUT_TIP} ; jours ouverts de la période`, cls: 'gs' })
// Hors horaires d'une période (jours ouverts seulement ; les jours fermés sont dans la note de Jour par jour)
const outOfPeriod = (P) => (P?.days ?? []).filter((d) => !d.closed).reduce((a, d) => a + (d.outsideHours ?? 0), 0)
// Rangée Total du bloc Le service : décrochés et non décrochés hors horaires en infobulle (un jour) ; écart si autant de jours ouverts
function outTotal(v, x, y) {
    const oh = v.kind === 'day' ? v.cur.fate?.outsideHours : null
    const more = oh ? `${nf(oh.answered)} décroché${oh.answered > 1 ? 's' : ''}, ${nf(oh.lost)} non décroché${oh.lost > 1 ? 's' : ''}` : ''
    const comp = !v.prev ? { ok: false, why: 'Pas de période comparée' } : x && y && x.cov.open !== y.cov.open ? { ok: false, why: `${x.cov.open} jours ouverts contre ${y.cov.open} : pas d'écart` } : { ok: true }
    return withCls(cell((z) => nf(z), outOfPeriod(v.cur), v.prev ? outOfPeriod(v.prev) : null, 'pct', cmp.b1, comp, more), 'gs')
}

// ─── Grille sur plusieurs jours (Semaine : les dates ouvertes ; 4 semaines : semaine type) ──
const lvOf = (c, p) => (p === 'both' ? c.live?.both : c.live?.[p])
// A1, A4 : « agent libre, non distribué » lu une partie des jours seulement (liste de Voxnode ou relevé de notre serveur)
const listTip = (qc) => (qc?.listDays != null && qc.days != null && qc.listDays < qc.days ? `non distribué : sur ${NB(`${qc.listDays} j`)} (liste lue)` : '')
const avg1 = (v) => (v == null ? '—' : nf(v, V.value?.kind === 'weeks' ? 1 : Number.isInteger(v) ? 0 : 1))
const MEASURES = [
    { sec: 'Mis en file', scope: 'pf', items: [
        { k: 'q_mis', label: 'Mis en file', menu: 'Appels', full: 'Mis en file, appels par jour', f: avgV, bins: [1, 20, 50, 100, 200], get: (c, p) => slotFacts(c, p).mis },
        { k: 'q_lost', label: 'Perdus', full: 'Perdus en attendant un agent, par jour', f: avgV, bins: [1, 2, 3, 5, 10], get: (c, p) => slotFacts(c, p).lost },
        { k: 'q_p90', label: "Attente d'un agent, 9 sur 10", menu: 'Attente, 9 sur 10', full: "Attente d'un agent, 9 sur 10", f: wait, wt: true, bins: [1, 30, 60, 120, 180], get: (c, p) => c[p].realWait?.p90 ?? null, tip: (c, p) => { const r = c[p].realWait; const W = waitOf(p); return r ? `Sur ${nf(r.nTotal ?? r.n)} décrochés${r.nTotal ? ` (${n01(r.n)} par jour)` : ''} · médiane ${W(r.median)} · la plus longue ${W(r.max)}` : '' } },
    ] },
    { sec: 'Première cause', scope: 'pf', items: [
        // A1 : une seule définition, dans la grille et dans la fenêtre : moyenne simple sur les jours de la case (qcFree)
        { k: 'r_free', label: 'Agent libre, client resté en file', menu: (p) => (p === 'voxnode' ? 'Agent libre' : 'Agent sonné ou libre'), full: 'Agent libre, client resté en file, par jour', f: avgV, bins: [1, 5, 10, 20, 50], get: (c, p) => qcFree(qcObj(c[p]))?.calls ?? null, tip: (c, p) => listTip(qcObj(c[p])), none: (c, p) => (listNone(qcObj(c[p])) ? noListTxt(null, p, V.value?.kind === 'weeks' ? 'ces jours-là' : 'ce jour-là') : '') },
        { k: 'r_other', label: "Libres seulement sur l'autre plateforme", menu: "Libres sur l'autre", full: "Libres seulement sur l'autre plateforme, par jour", f: avgV, bins: [1, 5, 10, 20, 50], get: (c, p) => slotFacts(c, p).other },
        { k: 'r_short', label: "Pas assez d'agents libres", menu: "Pas assez d'agents", full: "Pas assez d'agents libres, par jour", f: avgV, bins: [1, 5, 10, 20, 50], get: (c, p) => slotFacts(c, p).short },
    ] },
    { sec: 'Agents', scope: 'pfAll', items: [
        { k: 'shortHigh', label: 'Agents manquants, 1 min sur 10', full: 'Agents manquants, 1 min sur 10', int: true, f: agi, bins: BINS, get: (c, p) => lvOf(c, p)?.shortHigh?.value ?? null, tip: (c, p) => (p === 'voxnode' ? VOX_SHORT : '') },
        { k: 'worst', label: 'Manque au pire moment', full: 'Manque au pire moment', f: avg1, fw: true, bins: BINS, get: (c, p) => lvOf(c, p)?.short?.maxAvg ?? null, tip: (c, p) => worstTip(lvOf(c, p)?.short) },
        { k: 'shortMin', label: 'Minutes en manque', full: 'Minutes en manque, par jour', f: avg1, fw: true, bins: [1, 5, 10, 20, 30], get: (c, p) => lvOf(c, p)?.short?.minutes ?? null },
        { k: 'surplusLow', label: 'Libres sans client, 9 min sur 10', full: 'Libres sans client, 9 min sur 10', int: true, f: agi, bins: BINS, get: (c, p) => lvOf(c, p)?.surplusLow?.value ?? null },
        { k: 'online', label: 'Clients à servir', full: 'Clients à servir, en moyenne', f: ag1, bins: [1, 5, 10, 20, 30], get: (c, p) => lvOf(c, p)?.online?.avg ?? null },
    ] },
    { sec: 'Feuille de présence', scope: 'team', items: [
        { k: 'present', label: 'En poste', full: 'En poste, en moyenne', f: ag1, bins: [1, 10, 20, 30, 40], get: (c, t) => (t === 'all' ? c.agents.present : c.agentsByTeam?.[t]?.present ?? null) },
        { k: 'pause', label: 'En pause', full: 'En pause, en moyenne', f: ag1, bins: BINS, get: (c, t) => (t === 'all' ? c.agents.pause : c.agentsByTeam?.[t]?.pause ?? null) },
        { k: 'lunch', label: 'En déjeuner', full: 'En déjeuner, en moyenne', f: ag1, bins: BINS, get: (c, t) => (t === 'all' ? c.agents.lunch : c.agentsByTeam?.[t]?.lunch ?? null) },
    ] },
]
const M_BY = Object.fromEntries(MEASURES.flatMap((s) => s.items.map((m) => [m.k, { ...m, scope: s.scope, sec: s.sec }])))
const curM = computed(() => M_BY[gridM.value])
const gridCols = computed(() => {
    const v = V.value
    if (!v || v.kind === 'day') return []
    if (v.kind === 'week') {
        // Une colonne par jour ouvert commencé : ni les jours à venir, ni aujourd'hui avant sa première demi-heure (relecture nuit 2)
        const mon = v.cur.from
        return Array.from({ length: 7 }, (_, i) => addDays(mon, i)).filter((date) => {
            const d = v.cur.days.find((x) => x.date === date)
            return d && !d.closed && !!v.cur.rows.find((r) => r.key === date)?.cells.some((c) => c.state === 'open')
        }).map((date) => {
            const dt = parse(date)
            return { key: date, head: `${WD[dt.getDay()]} ${dt.getDate()}`, row: v.cur.rows.find((r) => r.key === date), title: longDate(date), days: 1, future: !v.cur.days.some((x) => x.date === date) }
        })
    }
    return v.cur.rows.map((r) => ({ key: r.key, head: r.label, row: r, title: `les ${r.label.toLowerCase()}s`, days: r.days, dates: r.dates }))
})
const gridSel = computed(() => { const m = curM.value; return m.scope === 'team' ? gridTeam.value : m.scope === 'pf' ? f.pf : gridPf.value ?? f.pf })
const block3grid = computed(() => {
    const v = V.value
    if (!v || v.kind === 'day' || v.notYet) return null
    const m = curM.value
    const sel = gridSel.value
    const cols = gridCols.value
    const headCols = cols.map((col) => {
        const n = m.scope === 'pfAll' ? Math.max(0, ...(col.row?.cells.map((c) => (c.state === 'open' ? c.live?.days ?? 0 : 0)) ?? [0])) : col.days
        return { label: col.head, sub: v.kind === 'weeks' && n < col.days ? `sur ${n} jour${n > 1 ? 's' : ''}` : '', tip: v.kind === 'weeks' ? col.dates.map(shortDate).join(', ') : col.title }
    })
    const rows = v.cur.slots.map((s) => {
        const cells = cols.map((col) => {
            const c = col.row?.cells.find((x) => x.slot === s)
            if (col.future || (c && c.state !== 'open' && c.state !== 'closed') || (c && v.until && col.key === v.cur.to && s >= v.until)) return { v: '—', c: '', cls: 'c out', tip: 'Pas encore' }
            if (!c || c.state === 'closed') return { v: '—', c: '', cls: 'c out', tip: "Hors heures d'ouverture" }
            if (v.kind === 'week' && m.scope !== 'team' && srvNone(sel, col.key)) return { v: '—', c: '', cls: 'c out', tip: SRV_NONE }
            if (noData(c)) return { v: '—', c: '', cls: 'c out', tip: 'Aucun appel ni relevé des téléphones sur cette demi-heure' }
            const x = m.get(c, sel)
            if (x == null) return { v: '—', c: '', cls: 'c', key: `${col.key}|${s}`, tip: m.none?.(c, sel) || undefined }
            const fmt = m.wt ? waitOf(sel) : m.f
            const shown = fmt(x)
            // La couleur suit la valeur affichée (une moyenne affichée « 0 » n'est pas colorée)
            const num = Number(String(shown).replace(/[\s\u202f]/g, '').replace(',', '.'))
            const lv = binLevel(m.bins, Number.isNaN(num) ? x : num)
            const tip = `${cap(col.title)}, ${s} – ${slotEnd(s)} · ${m.full} : ${shown}${m.tip ? ` · ${m.tip(c, sel)}` : ''}`
            return withCls({ v: shown, c: '', tip, key: `${col.key}|${s}` }, 'c', lv && `ui-ramp-${lv}`)
        })
        // Demi-heure fermée tous les jours : pas de rangée
        return cells.every((c) => c.tip === "Hors heures d'ouverture") ? null : { key: s, label: s, lcls: 'dim-l', cells }
    }).filter(Boolean)
    const left = v.kind === 'weeks' ? v.cur.rows.reduce((a, r) => a + (r.datesLeft?.length ?? 0), 0) : 0
    // Même gabarit de sous-titre que les autres blocs (décision 5, O14)
    const sub = v.kind === 'weeks' ? `aux heures d'ouverture · sur ${v.cur.rows.reduce((a, r) => a + r.days, 0)} jours où les deux plateformes sont mesurées` : `aux heures d'ouverture${upTo(v.until)}`
    const subTip = v.kind === 'weeks' ? `En moyenne par jour · ${left} jours écartés (une plateforme sans appels ou sans pertes mesurées)${sel === 'both' ? " · Tout le centre n'est pas la somme des plateformes : solde des deux, minute par minute" : ''}` : ''
    // Mesure sans aucune valeur sur la période (relevés des téléphones avant le 7/11…) : une note, pas une grille de « — » ;
    // légende seulement si une case est colorée (N10, tour 6)
    const any = rows.some((r) => r.cells.some((c) => c.key && c.v !== '—'))
    const inked = rows.some((r) => r.cells.some((c) => /ui-ramp-[1-9]/.test(c.cls ?? '')))
    return {
        title: v.kind === 'week' ? 'Demi-heure par demi-heure' : 'Semaine type', sub, subTip,
        // Colonnes de jour à largeur fixe, la carte suit son contenu (D3, finition 2 ; comme Le service en Semaine et 4 semaines)
        // Semaine commencée (moins de six jours) : la carte garde la largeur d'une semaine pleine, ses colonnes s'élargissent
        t: any ? { cls: 'ui-heat dense pin', first: 'Heure', w2: true, widths: ['92px', ...cols.map(() => `${v.kind === 'week' ? Math.max(96, Math.floor(576 / cols.length)) : 96}px`)], cols: headCols, groups: null, rows } : null,
        none: `${m.full} : non mesuré sur cette période.`,
        legend: inked ? binLabels(m.bins, m.f, m.int) : null,
    }
})

// ─── Bloc 3. Appels mis en file ─────────────────────────────────────────────
const B3_LW = 310
const B3_ROWS = [
    { k: 'mis', label: 'Mis en file', total: true, tip: "Décrochés dont l'attente d'un agent est mesurée + perdus en attendant un agent ; somme des lignes sans le sous-total" },
    // « Distribué aussitôt » se lisait « servi » : deux tiers des perdus en attendant un agent du 26/11 chez nous sont dans cette
    // rangée (72 sur 107), perdus pendant la sonnerie ; le nom dit ce qui s'est passé, sa colonne Perdus le compte (O2, finition 3)
    { k: 'at_once', label: 'Agent sonné aussitôt', tip: "Un agent a sonné dès l'entrée en file ; un perdu de cette rangée a raccroché pendant que l'agent sonnait. Notre serveur : décroché à la première sonnerie (l'attente ne dépasse cette sonnerie que d'1 s au plus). Voxnode : attente de 10 s au plus (un agent qui sonne y est vu sans appel)." },
    { k: 'short', label: "Pas assez d'agents libres", tip: "À au moins une minute de l'attente : plus de clients en attente que d'agents libres sur sa plateforme, aucun agent libre de trop sur l'autre. Le relevé de la minute d'arrivée décrit l'état jusqu'à 59 s avant" },
    { k: 'other_free', label: "Libres seulement sur l'autre plateforme", tip: "À au moins une minute de l'attente : manque sur sa plateforme, agents libres de trop sur l'autre" },
    { k: 'free', label: 'Agent libre, client resté en file', sub: true, tip: "Sous-total, hors somme : appels qui n'ont jamais manqué d'agents. Chiffre prudent" },
    { k: RANG, label: 'dont agent sonné, pas décroché', indent: true, tip: 'Notre serveur : au moins une sonnerie complète ou refusée sans réponse (journal du serveur). Voxnode : non mesuré' },
    { k: 'not_distributed', label: 'dont agent libre, non distribué', indent: true, tip: "Notre serveur : pendant l'attente, un agent était libre sur sa page (relevé toutes les 30 s) mais retiré de la file par la pause automatique d'Asterisk après une sonnerie sans réponse. Voxnode : à au moins une lecture de leur liste, agents libres selon nous et sans appel selon Voxnode plus nombreux que les clients en file." },
    { k: 'unexplained', label: 'Attente sans cause trouvée', tip: "Aucune des causes précédentes, toutes les minutes mesurées. Les relevés des agents sont faits à la minute : un manque de quelques secondes peut leur échapper." },
    { k: 'not_measured', label: 'Agents non mesurés', tip: "Il manque une mesure pour classer l'appel : minute sans relevé complet des téléphones, liste de Voxnode ou relevé des agents non gardé ce jour-là, appel absent du journal de notre serveur. Décrochés sans attente mesurée exclus." },
]
function noFreeOf(list) {
    let m = 0
    const s = { inCall: 0, pause: 0, lunch: 0, unavailable: 0 }
    list.forEach((n) => {
        if (!n?.minutes) return
        m += n.minutes
        Object.keys(s).forEach((k) => (s[k] += (n[k] ?? 0) * n.minutes))
    })
    return m ? `${nf(s.inCall / m, 1)} en appel · ${nf(s.pause / m, 1)} en pause (téléphone) · ${nf(s.lunch / m, 1)} en déjeuner · ${nf(s.unavailable / m, 1)} injoignables, en moyenne sur ces ${nf(m)} minutes` : ''
}
// src[p] : fate de la période ou case d'une demi-heure ; avg : valeurs moyennes par jour (semaine type)
// cmpSrc[p] : classement de la période comparée (bloc 3 de la page seulement) → écart de la part, en points (N12)
// day : le jour, en mots (« ce jour-là », « aujourd'hui ») ; false sur plusieurs jours
function b3Model(src, tips = {}, avg = false, cmpSrc = null, mode = 'delta', day = false) {
    const dec = avg ? avgV : n01
    // Une plateforme sans classement n'a pas de colonnes (elles apparaissent quand la donnée arrive)
    const PFS = ['server', 'voxnode'].filter((p) => qcObj(src[p]))
    // Sous-lignes : seulement si une plateforme a les sonneries (Voxnode seul : elles répètent leur parent)
    const rangOk = PFS.some((p) => qcObj(src[p])?.[RANG] != null)
    // Part d'une ligne ; partielle : « non distribué » (et le sous-total qui le contient) lu une partie des jours → sur les mis en file
    // de ces jours-là (listQueued), la même base pour la ligne et son sous-total (A2) ; toujours sur les valeurs affichées (A6)
    const partOf = (x, qc, k, n) => {
        const mis = x?.queued
        if (!mis || n?.calls == null) return null
        const r = (z) => (avg ? Math.round(z) : z)
        const partial = (k === 'not_distributed' || (k === 'free' && qc?.[RANG] == null)) && qc?.listQueued && qc.listDays != null && qc.listDays < (qc.days ?? 0)
        // Toutes les parts sur les mis en file de la période (la colonne fait 100 %, les jours sans liste sont en Agents non
        // mesurés) ; la part sur les seuls jours où la liste est lue en infobulle (décision du prototype, tour 3 ; A2, finition 1)
        if (partial) return { v: r(mis) ? (r(n.calls) / r(mis)) * 100 : null, tip: `Liste lue ${NB(`${qc.listDays} j`)} sur ${NB(`${qc.days} j`)} : ${pc((r(n.calls) * (avg ? qc.days ?? 1 : 1)) / qc.listQueued * 100)} des ${nf(qc.listQueued)} appels mis en file de ces jours-là`, partial: true }
        return { v: r(mis) ? (r(n.calls) / r(mis)) * 100 : null }
    }
    const rows = B3_ROWS.filter((r) => !r.indent || rangOk).map((r) => ({
        key: r.k, label: r.total ? 'Total' : r.label, strong: !r.indent, lcls: r.indent ? 'in' : '', cls: r.total ? 'r-total' : r.sub ? 'r-plain r-sub' : 'r-plain',
        ltip: r.k === 'free' ? `${r.tip}. Notre serveur : agent sonné, pas décroché + agent libre, non distribué. Voxnode : agent libre, non distribué seulement (les sonneries n'y sont pas visibles)` : r.tip,
        cells: PFS.flatMap((p, i) => {
            const x = src[p]
            const qc = qcObj(x)
            const get = (X, Q) => (r.total ? { calls: X?.queued ?? null, lost: X?.queued != null ? X.lostQueue : null } : r.k === 'free' ? qcFree(Q) : r.k === RANG && Q?.[RANG] == null ? null : r.k === 'not_distributed' && listNone(Q) ? null : Q ? qcGet(Q, r.k) : null)
            const n = get(x, qc)
            const gs = i ? 'gs' : ''
            // Liste jamais lue sur la période : « non distribué » n'est pas mesuré, ni un 0 ni un écart (O1, tour 6)
            const ndRow = r.k === 'not_distributed' || r.k === 'free'
            const noList = ndRow && listNone(qc) ? noListTxt(qc, p, avg ? 'ces jours-là' : day || 'sur cette période') : ''
            // Non mesuré (Voxnode : agent sonné) : « — » dans les trois colonnes, Part comprise (D10, N13)
            if (n?.calls == null) return [{ ...plain('—', gs), tip: noList || undefined }, { ...plain('—', 'part'), tip: noList || undefined }, plain('—')]
            const pt = r.total ? (x?.queued ? { v: 100 } : null) : partOf(x, qc, r.k, n)
            const part = pt?.v == null ? '—' : pc(pt.v)
            // Écart de la part avec la période comparée, en points, sur les valeurs arrondies
            let pc2 = { c: '', tip: pt?.tip }
            if (cmpSrc && !r.total) {
                const y = cmpSrc[p]
                const qy = qcObj(y)
                const ny = qy ? get(y, qy) : null
                const py = qy && ny?.calls != null ? partOf(y, qy, r.k, ny) : null
                // Voxnode : les appels non classés faute de liste (Agents non mesurés) sont surtout ceux qui ont attendu ; si leur part
                // n'est pas la même des deux côtés, les autres parts ne se comparent pas (O1 tour 6 ; O1, A2 tour 7)
                const nmPart = (X, Q) => { const nm = qcGet(Q, 'not_measured')?.calls ?? 0; return X?.queued ? Math.round((nm / X.queued) * 1000) / 10 : 0 }
                const nmDiff = p === 'voxnode' && qy && r.k !== 'not_measured' && nmPart(x, qc) !== nmPart(y, qy)
                if (pt?.partial) pc2 = { c: '—', tip: pt.tip }
                else if (!qy || pt?.v == null) pc2 = { c: '—', tip: [pt?.tip, 'Pas de classement sur la période comparée'].filter(Boolean).join(' · ') }
                else if (py?.partial) pc2 = { c: mode !== 'delta' && py.v != null ? pc(py.v) : '—', tip: [pt?.tip, "Liste lue une partie des jours : pas d'écart"].filter(Boolean).join(' · ') }
                else if (nmDiff) pc2 = { c: mode !== 'delta' && py?.v != null ? pc(py.v) : '—', tip: [pt?.tip, `Agents non mesurés (liste de Voxnode non relevée) : ${pc(nmPart(x, qc))} des mis en file contre ${pc(nmPart(y, qy))} : pas d'écart`].filter(Boolean).join(' · ') }
                else if (py?.v == null) pc2 = { c: '—', tip: pt?.tip }
                else {
                    const vr = variation(pt.v, py.v, 'pt')
                    pc2 = { c: mode === 'delta' ? vr.text : pc(py.v), tip: [pt?.tip, `Comparé : ${pc(py.v)} (${vr.text})`].filter(Boolean).join(' · ') }
                }
            }
            const callTip = [r.k === 'short' ? tips[p] : '', (r.k === 'free' || r.k === 'not_distributed') ? listTip(qc) : '', r.k === 'free' && n.partial ? NOT_ND(avg ? 'ces jours-là' : day || 'sur cette période') : ''].filter(Boolean).join(' · ') || undefined
            // Part : la même couleur partout, Total compris (100 % par construction, en graisse normale : D8, finition 3)
            return [withCls({ v: dec(n.calls), c: '', tip: callTip }, gs), withCls({ v: part, c: pc2.c, tip: pc2.tip }, 'part'), withCls({ v: n.lost == null ? '—' : dec(n.lost), c: '', tip: r.k === 'at_once' ? r.tip : undefined })]
        }),
    }))
    const cols = PFS.flatMap((p, i) => [{ label: 'Appels', tip: 'Appels mis en file dans cette cause', cls: i ? 'gs' : '' }, { label: 'Part', tip: `Part des mis en file${cmpSrc ? ' ; dessous, écart avec la période comparée, en points' : ''}` }, { label: 'Perdus', tip: 'Perdus en attendant un agent' }])
    // Colonne des libellés : le plus long (« Libres seulement sur l'autre plateforme », 13,5 px, 500) + 48 px (D19)
    return { cls: 'dense pin b3', lw: `${B3_LW}px`, cw: '112px', first: 'Mis en file, par première cause', w2: false, cols, groups: PFS.map((p, i) => ({ label: PF[p], span: 3, gs: !!i, tip: p === 'voxnode' ? 'Voxnode à 10 s près' : undefined })), rows }
}
// Classement d'une période comparée de plusieurs jours (Semaine, 4 semaines) : somme des jours (fate de la période comparée sans classement)
function qcOfDays(days, p) {
    const list = (days ?? []).filter((d) => !d.closed && qcObj(d[p]))
    if (!list.length) return null
    const out = { days: list.length }
    for (const d of list) {
        const q = qcObj(d[p])
        for (const [k, n] of qcCats(q)) out[k] = { calls: (out[k]?.calls ?? 0) + n.calls, lost: (out[k]?.lost ?? 0) + (n.lost ?? 0) }
        if (q[RANG] === null && !(RANG in out)) out[RANG] = null
        if (q.listDays != null) out.listDays = (out.listDays ?? 0) + q.listDays
        if (q.listQueued != null) out.listQueued = (out.listQueued ?? 0) + q.listQueued
    }
    return out
}
const block3 = computed(() => {
    const v = V.value
    if (!v || v.closed || v.notYet) return null
    const P = v.cur
    const live = (p) => P.days.filter((d) => !d.closed).map((d) => d.live?.[p]?.noFree)
    const measured = ['server', 'voxnode'].filter((q) => qcObj(P.fate[q]))
    // Aucune plateforme classée : pas de tableau vide. Aucun appel mis en file (aujourd'hui en début de journée) n'est pas une
    // mesure absente ; « pour l'instant » aujourd'hui, comme le bloc 2 ; même sous-titre que les autres blocs (D2, N3, N6, O6, finition 3)
    const when = v.today ? "pour l'instant" : v.kind === 'day' ? 'ce jour-là' : 'sur cette période'
    const queued = (P.fate.server?.queued ?? 0) + (P.fate.voxnode?.queued ?? 0)
    if (!measured.length) return { sub: subOf(v, false), t: null, none: !P.fate.all?.calls || !queued ? `Aucun appel mis en file ${when}.` : `Classement des appels mis en file non mesuré ${when}.` }
    // Période comparée : J-7 (fate) ; Semaine, 4 semaines : somme des jours comparés, seulement si autant de jours classés
    let cmpSrc = null
    if (v.prev) {
        cmpSrc = {}
        for (const p of ['server', 'voxnode']) {
            const q = v.kind === 'day' ? qcObj(v.prev.fate?.[p]) : qcOfDays(v.prev.days, p)
            const qx = qcObj(P.fate[p])
            const same = q && qx && (v.kind === 'day' || (q.days ?? 0) === (qx.days ?? 0))
            const sum = v.kind === 'day' ? v.prev.fate?.[p] : { queued: (v.prev.days ?? []).filter((d) => !d.closed && qcObj(d[p])).reduce((a, d) => a + (d[p].queued ?? 0), 0) }
            cmpSrc[p] = same ? { ...sum, queueCauses: q } : null
        }
    }
    const compared = !!cmpSrc && measured.some((p) => cmpSrc[p])
    // Dans la carte pleine largeur : libellés à largeur fixe, les colonnes de chiffres se partagent le reste
    // Exemples Voxnode : seulement si leur liste a pu être lue sur la période (D1, O2, N1, tour 6)
    const vq = qcObj(P.fate.voxnode)
    // La fenêtre donne la liste entière d'un jour (le jour affiché, ou le dernier jour ouvert de la période) : son nombre, celui de
    // « dont agent libre, non distribué » de ce jour, dans le lien, comme « Les 92 appels non décrochés › » (D7, finition 3)
    const exDate = exDateOf(v)
    const exN = qcObj((v.kind === 'day' ? P.fate : P.days.find((d) => d.date === exDate))?.voxnode)?.not_distributed?.calls ?? null
    const exWhen = v.kind === 'day' ? '' : `, ${NB(shortDate(exDate))}`
    const exTxt = exN > 1 ? `Les ${nf(exN)} appels non distribués chez Voxnode${exWhen}` : exN === 1 ? `L'appel non distribué chez Voxnode${exWhen}` : `Appels non distribués chez Voxnode${exWhen}`
    return { sub: subOf(v, compared), ex: !!vq && !listNone(vq), exTxt, t: { ...b3Model(P.fate, { server: noFreeOf(live('server')), voxnode: noFreeOf(live('voxnode')) }, false, cmpSrc, cmp.b1, v.kind === 'day' && (v.today ? "aujourd'hui" : 'ce jour-là')), cw: null } }
})

// ─── Bloc 4. Équipes ────────────────────────────────────────────────────────
// Sonneries non décrochées (décision du propriétaire, 03/12) : pas une perte pour l'appelant, un signal sur les agents et leurs postes ;
// un groupe à part, jamais additionné aux perdus ; rouge quand elles montent
const RING_WHY = "Pas un perdu : l'appel reste en file et sonne chez un autre agent ; jusqu'à 15 s perdues par sonnerie complète"
const REFUSED_TIP = `Sonnerie refusée : moins de 14 s, rejetée par le poste de l'agent (micro refusé par le navigateur, refus de l'agent, poste occupé) ; l'agent est ensuite retiré de la file jusqu'à sa reprise. ${RING_WHY}`
const COMPLETE_TIP = `Sonnerie complète : sans réponse, 14 s et plus (journal de la file de notre serveur, Asterisk). ${RING_WHY}`
const TM_COLS = [
    { k: 'hours', label: "Heures d'agents", f: hh, kind: 'pct', tip: "Temps de travail sur la feuille de présence, pauses et déjeuners exclus, aux heures d'ouverture" },
    { k: 'answered', label: 'Décrochés', f: (v) => nf(v), kind: 'pct', tip: "Appels décrochés par les agents de l'équipe" },
    { k: 'perHour', label: "Décrochés par\nheure d'agent", f: (v) => nf(v, 1), kind: 'pct', strong: true, ratio: true, tip: "Décrochés / heures d'agents ; dépend de la plateforme où travaille l'équipe" },
    { k: 'talk', grp: 'pt', gs: true, label: 'En appel', f: (v) => pc(v), kind: 'pt', ratio: true, tip: 'Temps en appel / temps pointé' },
    { k: 'pause', grp: 'pt', label: 'En pause', f: (v) => pc(v), kind: 'pt', ratio: true, tip: 'Pauses / temps pointé' },
    { k: 'lunch', grp: 'pt', label: 'En déjeuner', f: (v) => pc(v), kind: 'pt', ratio: true, tip: 'Déjeuners / temps pointé' },
    { k: 'ringC', grp: 'ring', gs: true, rings: true, sense: 'bad-up', w: '144px', label: 'Complètes', sub: 'pour 100 décrochés', f: d1, kind: 'n', ratio: true, tip: `${COMPLETE_TIP}. Pour 100 décrochés de l'équipe sur notre serveur ; Total : toutes les sonneries / tous les décrochés sur notre serveur. Dessous : écart en sonneries pour 100 décrochés` },
    { k: 'ringR', grp: 'ring', rings: true, sense: 'bad-up', w: '144px', label: 'Refusées', sub: 'pour 100 décrochés', f: d1, kind: 'n', ratio: true, tip: `${REFUSED_TIP}. Pour 100 décrochés de l'équipe sur notre serveur ; Total : toutes les sonneries / tous les décrochés sur notre serveur. Dessous : écart en sonneries pour 100 décrochés` },
]
function teamVals(list) {
    if (!list?.length) return null
    const s = (k) => list.reduce((a, t) => a + (t[k] ?? 0), 0)
    const sec = list.every((t) => t.agentSec != null)
    const pointed = sec ? s('pointedSec') / 3600 : s('pointedHours')
    // Total = somme des heures affichées (arrondies à la minute), comme les parts (N9, tour 6)
    const hours = sec ? list.reduce((a, t) => a + Math.round(t.agentSec / 60), 0) / 60 : s('agentHours')
    const part = (k, kh) => (pointed ? ((sec ? s(k) / 3600 : s(kh)) / pointed) * 100 : null)
    const one = list.length === 1 ? list[0] : null
    const byPf = list.some((t) => t.answeredServer != null) ? `Décrochés : ${nf(s('answeredServer'))} sur notre serveur, ${nf(s('answeredVoxnode'))} chez Voxnode` : ''
    // Sonneries de notre serveur, pour 100 décrochés de l'équipe chez nous (null : aucun jour lu)
    const rd = list.some((t) => t.ringsDays)
    const srv = s('answeredServer')
    const ringC = rd && srv ? (s('ringsComplete') / srv) * 100 : null
    const ringR = rd && srv ? (s('ringsRefused') / srv) * 100 : null
    const ringTip = rd ? `${nf(s('ringsComplete'))} complètes, ${nf(s('ringsRefused'))} refusées, pour ${nf(srv)} décrochés sur notre serveur` : ''
    return { byPf, ringC, ringR, ringTip, ringsDays: Math.max(0, ...list.map((t) => t.ringsDays ?? 0)), hours, answered: s('answered'), perHour: hours ? s('answered') / hours : null, talk: one?.talkPct ?? part('talkSec', 'talkHours'), pause: one?.pausePct ?? part('pauseSec', 'pauseHours'), lunch: one?.lunchPct ?? part('lunchSec', 'lunchHours') }
}
const block4 = computed(() => {
    const v = V.value
    if (!v || v.closed || v.notYet) return null
    const mode = cmp.b1
    const cur = v.cur.teamSummary
    const prev = v.prev?.teamSummary ?? []
    const empty = { agentHours: 0, answered: 0, pointedHours: 0, talkHours: 0, pauseHours: 0, lunchHours: 0 }
    // Même règle qu'au bloc 1 pour les décrochés
    // Même répartition des plateformes des deux côtés, sans jour partiel (règle N3 du bloc 1) ; une plateforme sans appel les deux
    // fois ne bloque pas (A3, tour 7)
    const ansOk = !v.prev?.coverage || compFor({ pfNeed: true }, periodFacts(v.cur, 'server'), periodFacts(v.prev, 'server'), 'server').ok
    const noAns = { ok: false, why: "Plateformes présentes différemment d'une période à l'autre (ou certains jours seulement) : pas d'écart des décrochés par équipe" }
    // Sans sonneries lues sur la période, les colonnes n'existent pas
    const tmCols = TM_COLS.filter((c) => !c.rings || cur.some((t) => t.ringsDays))
    // Le Total des décrochés (et des décrochés par heure) couvre tout le centre : écart gardé, comme au bloc 1 (O2)
    const row = (key, label, x, y, cls, raw, tip) => ({
        // Fenêtre des sonneries seulement si l'équipe en a : une case « — » n'ouvre pas une fenêtre de zéros (N2, finition 3)
        key, label, strong: true, cls, ltip: tip, link: ringAgents.value?.some((a) => (key === 'all' || a.team === key) && (a.complete || a.refused)) ? `rings:${key}` : undefined,
        cells: tmCols.map((c) => {
            // Sonneries : écart seulement si les deux périodes ont le même nombre de jours lus
            const ringNo = c.rings && y && x.ringsDays !== y.ringsDays ? { ok: false, why: `Sonneries lues ${jours(x.ringsDays)} contre ${jours(y.ringsDays)} : pas d'écart` } : null
            // Sans équipe : ni écart ni rapport (X2)
            // Sonneries comprises (O7, tour 6) : les nombres bruts en infobulle
            if (raw) return withCls({ v: c.ratio ? '—' : c.f(x[c.k]), c: '', tip: c.ratio ? `Sans rapport : agents sans équipe et décrochés sans agent${c.rings && x.ringTip ? ` · ${x.ringTip}` : ''}` : 'Sans écart' }, c.gs && 'gs', c.strong && 'strong')
            const ce = cell(c.f, x[c.k], y?.[c.k], c.kind, mode, !y ? { ok: false, why: 'Pas de période comparée' } : ringNo ?? (!ansOk && key !== 'all' && (c.k === 'answered' || c.k === 'perHour') ? noAns : { ok: true }), c.k === 'perHour' ? x.byPf : c.rings ? x.ringTip : '', c.sense)
            return withCls(ce, c.gs && 'gs', c.strong && 'strong')
        }),
    })
    const none = cur.find((z) => z.id === 'none')
    const rows0 = [row('all', 'Total', teamVals(cur), prev.length ? teamVals(prev) : null, 'r-total'), ...teams.value.map((t) => {
        const b = prev.find((z) => z.id === t.id) ?? (prev.length ? { ...empty } : null)
        return row(t.id, t.name, teamVals([t]), b ? teamVals([b]) : null, 'r-plain')
    })]
    if (none && (none.agentHours || none.answered)) rows0.push(row('none', 'Sans équipe', teamVals([none]), null, 'r-plain', true, 'Tout le centre moins les équipes : agents sans équipe reconnue et décrochés sans agent. Sans écart ni rapport'))
    const rows = rows0
    const compared = rows.some((r) => r.cells.some((c) => c.c && c.c !== '—'))
    const sub = subOf(v, compared && !!v.prev)
    return { sub, t: { cls: 'dense pin', lw: 'var(--ui-lw)', first: 'Équipe', cols: colsOf(tmCols), groups: groupsOf(tmCols, { pt: ['Part du temps pointé', 'Temps pointé = travail + pauses + déjeuners'], ring: ['Sonneries non décrochées', `Notre serveur, journal de la file (Asterisk). ${RING_WHY} ; refusée : moins de 14 s, rejetée par le poste (micro refusé, refus, occupé). Signal sur les agents et leurs postes, jamais additionné aux perdus. Pour 100 décrochés de l'équipe sur notre serveur ; Total : toutes les sonneries / tous les décrochés sur notre serveur. Dessous : écart en sonneries pour 100 décrochés (« +2,2 » : 2,2 sonneries de plus pour 100 décrochés). Clic sur une équipe : agent par agent`] }), rows } }
})

// ─── Bloc 4, vue Par jour : les agents jour par jour (périodes de plusieurs jours) ───
// Chiffres du jour de GET /pilotage (days : agentHours, agentsAnswered, answeredPerHour, occupancyPct, breakHours, missed, écarts de
// planning et réel), pour toutes les équipes ou une seule (team) ; la rangée Total reprend celle de la vue Par équipe (teamSummary)
const tmView = ref('teams')
const tmTeam = ref('all')
const AG = reactive({ key: '', data: null, loading: false, error: false })
const agKey = () => (V.value && V.value.kind !== 'day' && tmView.value === 'days' && tmTeam.value !== 'all' ? `${loadKey()}|${tmTeam.value}` : '')
async function loadAgents(force = false) {
    const key = agKey()
    if (!key || (!force && key === AG.key && (AG.loading || (AG.data && !AG.error)))) return
    Object.assign(AG, { key, loading: true, error: false })
    try {
        const q = f.period === 'week' ? { period: 'week', week: f.week } : { period: 'weeks', weeks: 4, end: f.end }
        const j = await get({ ...q, team: tmTeam.value })
        if (AG.key === key) AG.data = j.data
    } catch {
        if (AG.key === key) Object.assign(AG, { error: true, data: null })
    } finally {
        if (AG.key === key) AG.loading = false
    }
}
watch([agKey, () => R.at], () => loadAgents(), { immediate: true })
// Heures « +3,5 h / −1,0 h » : en trop / manquantes (null : non mesuré)
const gapTxt = (o, sh) => (o == null || sh == null ? '—' : `+${nf(o, 1)} h / −${nf(sh, 1)} h`)
const TD_COLS = [
    { k: 'hours', label: "Heures d'agents", f: hh, kind: 'pct', tip: "Temps de travail sur la feuille de présence, pauses et déjeuners exclus, aux heures d'ouverture (comme la vue Par équipe)" },
    { k: 'answered', label: 'Décrochés', f: (v) => nf(v), kind: 'pct', tip: "Appels décrochés par les agents de l'équipe" },
    { k: 'perHour', label: "Décrochés par\nheure d'agent", f: (v) => nf(v, 1), kind: 'pct', strong: true, tip: "Décrochés / heures d'agents" },
    { k: 'occ', label: 'Occupation', f: (v) => pc(v, 0), kind: 'pt', tip: "Temps en appel / heures d'agents (pauses et déjeuners exclus). La vue Par équipe rapporte le temps en appel au temps pointé (pauses et déjeuners compris)" },
    { k: 'plan', grp: 'gap', gs: true, gap: true, label: 'De planning', tip: "Heures d'agents en trop / manquantes, demi-heure par demi-heure : agents présents sur la feuille − agents nécessaires" },
    { k: 'real', grp: 'gap', gap: true, label: 'Réel', tip: 'Heures en trop / manquantes : agents joignables (téléphone connecté) − agents nécessaires ; seulement les jours où les téléphones sont relevés' },
    { k: 'brk', gs: true, label: 'Pauses et\ndéjeuners', f: hh, kind: 'pct', tip: "Temps en pause et en déjeuner sur la feuille de présence, aux heures d'ouverture" },
    { k: 'missed', grp: 'ring', gs: true, w: '184px', label: 'Sonnés sans\nréponse', sense: 'bad-up', f: (v) => nf(v), kind: 'pct', tip: `Appels qui ont sonné chez un agent sans qu'il décroche, vus par la page de l'agent (sonnerie arrivée au bout ; source moins complète que le journal de la file). ${RING_WHY}` },
]
// Total d'une liste d'équipes (teamSummary) : mêmes heures, décrochés et décrochés par heure que la vue Par équipe (teamVals)
function tdTotal(list) {
    const t = teamVals(list)
    if (!t) return null
    const s = (k) => list.reduce((a, x) => a + (x[k] ?? 0), 0)
    const sec = list.every((x) => x.agentSec != null)
    const talk = sec ? s('talkSec') / 3600 : s('talkHours')
    return { hours: t.hours, answered: t.answered, perHour: t.perHour, occ: t.hours ? (talk / t.hours) * 100 : null, brk: sec ? (s('pauseSec') + s('lunchSec')) / 3600 : s('pauseHours') + s('lunchHours'), missed: s('missed'), plan: null, real: null }
}
const dayAg = (d) => (!d || d.closed ? null : { hours: d.agentHours, answered: d.agentsAnswered, perHour: d.answeredPerHour, occ: d.occupancyPct, brk: d.breakHours, missed: d.missed, plan: [d.plannedOverHours, d.plannedShortHours], real: [d.overHours, d.shortHours] })
const blockTmDays = computed(() => {
    const v = V.value
    if (!v || v.kind === 'day' || v.closed || v.notYet || tmView.value !== 'days') return null
    const team = tmTeam.value
    const src = team === 'all' ? { cur: v.cur, prev: v.prev } : AG.data && AG.key === agKey() ? { cur: AG.data, prev: AG.data.previous ?? null } : null
    if (!src) return { t: null, loading: AG.loading || !AG.error, error: AG.error }
    const mode = cmp.b1
    const days = src.cur.days ?? []
    const byDate = Object.fromEntries([...days, ...(src.prev?.days ?? [])].map((d) => [d.date, d]))
    // Écarts de planning et réel : seulement s'ils sont mesurés un jour de la période (sinon, colonnes absentes)
    const cols = TD_COLS.filter((c) => (c.k === 'plan' ? days.some((d) => d.plannedOverHours != null) : c.k === 'real' ? days.some((d) => d.overHours != null) : true))
        .map((c, i, a) => ({ ...c, gs: c.gs && i > 0 && !(c.k === 'real' && a[i - 1].k === 'plan') }))
    const gapCols = cols.some((c) => c.gap)
    // Sans écarts d'heures : seul le groupe des sonneries non décrochées garde son séparateur
    if (!gapCols) cols.forEach((c) => (c.gs = c.k === 'missed'))
    const cellsOf = (x, y, why) => cols.map((c) => {
        const cls = [c.gs && 'gs', c.strong && 'strong']
        if (!x) return plain('—', ...cls)
        if (c.gap) return plain(gapTxt(x[c.k]?.[0], x[c.k]?.[1]), ...cls)
        return withCls(cell(c.f, x[c.k], y?.[c.k] ?? null, c.kind, mode, y ? { ok: true } : { ok: false, why: why ?? 'Pas de valeur à comparer' }, '', c.sense), ...cls)
    })
    // Total : la rangée Total de la vue Par équipe (toutes les équipes) ou la rangée de l'équipe, comparées de même
    const cur = v.cur.teamSummary ?? []
    const prev = v.prev?.teamSummary ?? []
    const pick = (list) => (team === 'all' ? list : list.filter((t) => t.id === team))
    const T = tdTotal(pick(cur))
    const P = v.prev ? tdTotal(pick(prev)) : null
    const rows = [{ key: 'all', label: 'Total', strong: true, cls: 'r-total', ltip: v.prev ? `Comparé : ${vsOf(v).replace(/^vs /, '')}` : undefined, cells: cellsOf(T, P, 'Pas de période comparée') }]
    // Une rangée par jour de la période (jusqu'à aujourd'hui) ; jour fermé : « Fermé »
    for (let date = v.cur.from; date <= v.cur.to; date = addDays(date, 1)) {
        const d = byDate[date]
        const dt = parse(date)
        const label = `${WD[dt.getDay()]} ${dt.getDate()}`
        if (!d || d.closed) {
            rows.push({ key: date, label, cls: 'r-plain sun', ltip: `${cap(longDate(date))} : fermé`, cells: [{ v: 'Fermé', c: '', cls: 'txt', span: cols.length }] })
            continue
        }
        const j7 = byDate[addDays(date, -7)]
        const live = date === today.value && !!v.until
        rows.push({ key: date, label, ltip: cap(longDate(date)), now: live ? 'en cours' : null, link: { period: 'day', date }, cells: cellsOf(dayAg(d), dayAg(j7), j7?.closed ? 'Jour fermé la semaine précédente' : undefined) })
    }
    const teamName = team === 'all' ? '' : teams.value.find((t) => t.id === team)?.name ?? team
    return {
        t: { cls: 'dense pin', lw: 'var(--ui-lw)', first: 'Jour', cols: colsOf(cols), groups: groupsOf(cols, { gap: ['Écart (heures)', 'Heures en trop / manquantes'], ring: ['Sonneries non décrochées', `${RING_WHY}. Signal sur les agents et leurs postes, jamais additionné aux perdus`] }), rows },
        sub: [`aux heures d'ouverture${upTo(v.until)}`, teamName, v.prev ? 'vs le même jour de la semaine précédente' : ''].filter(Boolean).join(' · '),
    }
})

// ─── Appels rejetés (disabled_calls, base de 118dash) ───────────────────────
// Appels arrivés sur un de nos numéros pendant qu'il était inactif, de 8:00 à 20:00 hors dimanche, répétitions de
// l'opérateur réunies (5 min) ; numéro par numéro, avec la company et la source de sa dernière assignation
const RJ = reactive({ key: '', data: null, error: false, loading: false })
// Période des rejetés : tirée des filtres, sans attendre l'API de téléphonie (les rejetés viennent de notre base) ; de la
// réponse de l'API, seulement la coupure d'aujourd'hui et les jours fermés quand elle a répondu pour cette période
const monOf = (w) => { const [y, n] = w.split('-W').map(Number); const d = new Date(Date.UTC(y, 0, 4)); d.setUTCDate(d.getUTCDate() - ((d.getUTCDay() + 6) % 7) + (n - 1) * 7); return d.toISOString().slice(0, 10) }
// Coupure d'aujourd'hui, même règle que le serveur (PilotageController::cut) : demi-heure de maintenant − 30 min, heure de Paris
const parisCut = () => { const [h, m] = new Date(Date.now() - 1800000).toLocaleTimeString('fr-FR', { timeZone: 'Europe/Paris', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).split(':').map(Number); const c = `${pad(h)}:${m < 30 ? '00' : '30'}`; return c >= '20:00' ? null : c }
const RV = computed(() => {
    const t = today.value
    const kind = f.period === 'week' ? 'week' : f.period === 'weeks' ? 'weeks' : 'day'
    let from
    let to
    let back = 7
    if (kind === 'day') from = to = f.date > t ? t : f.date
    else if (kind === 'week') { from = monOf(f.week); to = addDays(from, 6) }
    else { to = addDays(monOf(f.end), 6); from = addDays(to, -27); back = 28 }
    if (to > t) to = t
    const api = V.value && R.key === loadKey() ? V.value : null
    const days = api?.cur.days ?? Array.from({ length: Math.round((parse(to) - parse(from)) / 86400000) + 1 }, (_, i) => { const d = addDays(from, i); return { date: d, closed: parse(d).getDay() === 0 } })
    const until = to === t ? (api ? api.until : parisCut()) : null
    return {
        kind, until, today: kind === 'day' && from === t,
        cur: { from, to, days }, prev: { from: addDays(from, -back), to: addDays(to, -back) },
        closed: api ? api.closed : kind === 'day' && parse(from).getDay() === 0, notYet: api?.notYet ?? false,
    }
})
// Filtres Source, Company, Provider du bloc (ids séparés par des virgules ; le numéro les porte, RejectedCallAnalyzer)
const RJ_FIELDS = [
    { k: 'source_id', label: 'Source', opt: 'sources', groups: true },
    { k: 'provider_id', label: 'Provider', opt: 'providers' },
    { k: 'company_id', label: 'Company', opt: 'companies' },
]
const rjOptions = reactive({ sources: [], companies: [], providers: [] })
onMounted(async () => {
    try {
        const r = await fetch('/data/dashboard/filter-options', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        if (r.ok) Object.assign(rjOptions, await r.json())
    } catch {
        // sans listes, les pastilles restent vides
    }
})
const rjFilterQ = computed(() => Object.fromEntries(RJ_FIELDS.map((x) => [x.k, (f[x.k] ?? []).join(',')]).filter(([, v]) => v)))
const rjFiltered = computed(() => Object.keys(rjFilterQ.value).length > 0)
const rjRange = computed(() => {
    const v = RV.value
    return { from: v.cur.from, to: v.cur.to, prev_from: v.prev.from, prev_to: v.prev.to, ...(v.until ? { until: v.until } : {}), ...rjFilterQ.value }
})
// force : Réessayer. Une erreur efface les chiffres reçus avant : ni lien ni « vs » d'une autre période (N1, N2, O2, D2, tour 7)
async function loadRejected(force = false) {
    const q = rjRange.value
    if (!q) return
    const key = new URLSearchParams(q).toString()
    if (!force && key === RJ.key && (RJ.loading || (RJ.data && !RJ.error))) return
    Object.assign(RJ, { key, loading: true, error: false })
    try {
        const r = await fetch(`/data/service/rejected?${key}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        const j = r.ok ? await r.json().catch(() => null) : null
        if (!j?.ok) throw new Error('rejected')
        if (RJ.key === key) RJ.data = j.data
    } catch {
        if (RJ.key === key) Object.assign(RJ, { error: true, data: null })
    } finally {
        if (RJ.key === key) RJ.loading = false
    }
}
watch(rjRange, () => loadRejected(), { immediate: true })
// « +33893040626 » → « 08 93 04 06 26 »
// Numéro : la forme commune (lib/format phone : « 01 70 81 46 02 », numéro court « 1044 », Belgique…)
const phone = fmtPhone
// « 5 févr. », avec l'année si elle n'est pas celle de la période (N8)
const dayYr = (s) => { const y = parse(RV.value?.cur.to ?? today.value).getFullYear(); const d = parse(s); return `${shortDate(s)}${d.getFullYear() !== y ? ` ${d.getFullYear()}` : ''}` }
// Fin de l'assignation : l'heure seule pour le jour affiché (D8), sinon le jour et l'heure
const endTxt = (s) => { if (!s) return '—'; const [d, t] = s.split(' '); return RV.value?.kind === 'day' && d === RV.value.cur.to ? t : `${dayYr(d)} ${t}` }
const endLong = (s) => NB(`${longDate(s.slice(0, 10))} à ${s.slice(11, 16)}`)
// Délai depuis la fin de l'assignation : « < 1 min » (N8, D4, A8), « 13 min », « 9 h 24 », « 2 j 3 h »
// Au-delà d'un jour, heures tronquées et sans zéro : « 9 j », « 9 j 1 h » ; le délai exact en infobulle (N4, tour 7)
const delayTxt = (m) => (m == null ? '—' : m < 1 ? '< 1 min' : m < 60 ? `${m} min` : m < 1440 ? `${Math.floor(m / 60)} h ${pad(m % 60)}` : `${Math.floor(m / 1440)} j${Math.floor((m % 1440) / 60) ? ` ${Math.floor((m % 1440) / 60)} h` : ''}`)
const delayExact = (m) => `${Math.floor(m / 1440)} j ${Math.floor((m % 1440) / 60)} h ${pad(m % 60)} min`
// Temps depuis la fin de l'assignation (quel que soit le jour, N2) : les 12 tranches de l'analyse, réunies en colonnes (le détail
// est dans la fenêtre du Total) ; « Sans assignation » et l'anomalie seulement s'il y en a. Les cinq tranches sur deux
// lignes, coupées au même endroit (N10, finition 2), jamais au milieu de « 15 min » (N7, D7)
const RJ_BUCKETS = [
    { k: 'b15', label: 'Moins de\n15 min', keys: ['expired_lt_5', 'expired_5_10', 'expired_10_15'], tip: "Rejetés moins de 15 min après la fin de l'assignation du numéro" },
    { k: 'b60', label: '15 min\nà 1 h', keys: ['expired_15_20', 'expired_20_30', 'expired_30_45', 'expired_45_60'], tip: "Rejetés entre 15 min et 1 h après la fin de l'assignation du numéro" },
    { k: 'b8h', label: '1 h\nà 8 h', keys: ['expired_1h_2h', 'expired_2h_4h', 'expired_4h_8h'], tip: "Rejetés entre 1 h et 8 h après la fin de l'assignation du numéro" },
    { k: 'b24', label: '8 h\nà 24 h', keys: ['expired_8h_24h'], tip: "Rejetés entre 8 h et 24 h après la fin de l'assignation du numéro" },
    { k: 'bday', label: "Plus\nd'un jour", keys: ['expired_gt_24h'], tip: "Rejetés plus de 24 h après la fin de l'assignation du numéro" },
    { k: 'never', opt: true, label: 'Sans\nassignation', keys: ['never_assigned'], tip: "Aucune assignation du numéro terminée avant l'appel dans l'historique des assignations (numéro inconnu de 118dash compris)" },
    { k: 'act', opt: true, label: 'Assigné\n(anomalie)', keys: ['active_assignment'], tip: "Le numéro était assigné au moment de l'appel : il n'aurait pas dû être rejeté" },
]
const RJ_REASONS = [
    // Unité des deux côtés, comme les colonnes du bloc (D6, tour 6)
    ['expired_lt_5', 'Moins de 5 min'], ['expired_5_10', '5 min à 10 min'], ['expired_10_15', '10 min à 15 min'], ['expired_15_20', '15 min à 20 min'], ['expired_20_30', '20 min à 30 min'],
    ['expired_30_45', '30 min à 45 min'], ['expired_45_60', '45 min à 1 h'], ['expired_1h_2h', '1 h à 2 h'], ['expired_2h_4h', '2 h à 4 h'], ['expired_4h_8h', '4 h à 8 h'],
    ['expired_8h_24h', '8 h à 24 h'], ['expired_gt_24h', "Plus d'un jour"], ['never_assigned', 'Sans assignation'], ['active_assignment', "Assigné au moment de l'appel (anomalie)"],
]
const rjSum = (x, keys) => keys.reduce((a, k) => a + (x?.[k] ?? 0), 0)
// Connu / Nouveau comptent des appels rejetés (un appelant qui rappelle compte à chaque rejet) ; les appelants distincts sont
// sous le Total (le nombre de numéros est dans le lien « Les N numéros » et l'infobulle) et dans la fenêtre du Total (A1, tour 6)
const RJ_WHO = {
    existing: ['Connu', "Rejets d'un appelant connu : au moins un appel reçu chez nous avant ce rejet, décroché ou non. Des appels, pas des appelants"],
    new: ['Nouveau', "Rejets d'un appelant nouveau : aucun appel reçu chez nous avant ce rejet (un appel déjà rejeté ne compte pas). Des appels, pas des appelants"],
}
const TOT_ONLY = 'Dessous : écart sur la rangée Total seulement (pas par numéro)'
const callersTxt = (n) => `${nf(n)} appelant${n > 1 ? 's' : ''}`
// Période comparée en toutes lettres (« jeudi 8 octobre »)
const prevName = (v) => (!v?.prev ? '' : vsOf(v).replace(/^vs /, ''))
// Sous-titre : la plage de la journée (A11, O12) ; aujourd'hui, jusqu'à la coupure
const rjSub = (v, compared) => [v.kind === 'day' && v.until ? `sur un numéro inactif, de 08:00 à\u00a0${v.until}` : `sur un numéro inactif, de 08:00 à 20:00${v.until ? `, aujourd'hui jusqu'à\u00a0${v.until}` : ''}`, compared ? vsOf(v) : ''].filter(Boolean).join(' · ')
// Bloc et fenêtre des numéros : le même modèle ; dans la fenêtre, une largeur fixe (colonnes de chiffres égales, D2)
function rjModel(list, inDlg) {
    const d = RJ.data
    const v = RV.value
    const T = d.cur.total
    const P = d.prev?.total ?? null
    const mode = cmp.b1
    const buckets = RJ_BUCKETS.filter((b) => !b.opt || rjSum(T, b.keys) > 0 || rjSum(P, b.keys) > 0)
    const cols = [
        { label: 'Rejetés', tip: "Appels rejetés, répétitions de l'opérateur réunies (même appelant, même numéro, moins de 5 min)" },
        // Écart sur le Total seulement : une rangée de numéro n'a pas de seconde ligne dans ces colonnes (D4, finition 2)
        { label: RJ_WHO.existing[0], gs: true, grp: 'who', tip: `${RJ_WHO.existing[1]}. ${TOT_ONLY}` },
        { label: RJ_WHO.new[0], grp: 'who', tip: `${RJ_WHO.new[1]}. ${TOT_ONLY}` },
        ...buckets.map((b, i) => ({ label: b.label, gs: i === 0, grp: 'since', tip: `${b.tip}. ${TOT_ONLY}` })),
        { label: "Fin de l'assignation", gs: true, w: '120px', tip: "Fin de l'assignation qui précède le dernier rejet du numéro sur la période ; réassignation éventuelle en infobulle" },
    ]
    const share = (n) => (T.total ? `${pc((n / T.total) * 100)} des rejetés` : '')
    const cmpCell = (x, y, more = '') => withCls(cell((z) => nf(z), x, y, 'pct', mode, y == null ? { ok: false, why: 'Pas de période comparée' } : { ok: true }, more, 'neutral'))
    const rows = [{
        key: 'all', label: 'Total', sub: NB(callersTxt(T.callers ?? 0)), strong: true, cls: 'r-total', link: 'rj:all',
        ltip: `${nf(T.total)} rejets de ${callersTxt(T.callers ?? 0)} distincts (numéros masqués exclus) sur ${nf(d.cur.numbers.length)} numéros`,
        cells: [
            withCls(cmpCell(T.total, P?.total), 'strong'),
            withCls(cmpCell(T.existing, P?.existing, share(T.existing)), 'gs'),
            cmpCell(T.new, P?.new, share(T.new)),
            ...buckets.map((b, i) => withCls(cmpCell(rjSum(T, b.keys), P ? rjSum(P, b.keys) : null, share(rjSum(T, b.keys))), i === 0 && 'gs')),
            plain('—', 'gs'),
        ],
    }]
    for (const n of list) {
        // Écart d'un numéro : ses rejetés de la période comparée ; aucun alors : pas d'écart en %, la valeur 0 en infobulle (A6, O7)
        const tot = !d.prev ? withCls(cell((z) => nf(z), n.total, null, 'pct', mode, { ok: false, why: 'Pas de période comparée' }))
            : n.prev ? withCls(cell((z) => nf(z), n.total, n.prev, 'pct', mode, { ok: true }, '', 'neutral'))
            : { v: nf(n.total), c: mode === 'delta' ? '—' : '0', cls: '', tip: `Aucun rejet ${prevName(v)} : pas d'écart en %` }
        const re = n.reassigned_at ? ` · réassigné le ${endLong(n.reassigned_at)}` : ' · pas réassigné depuis'
        // O4 : d'autres rejets du numéro sont datés d'une fin antérieure (rejets d'avant une réassignation)
        const oth = n.other_ends?.length ? ` · autre${n.other_ends.length > 1 ? 's' : ''} fin${n.other_ends.length > 1 ? 's' : ''} qui date${n.other_ends.length > 1 ? 'nt' : ''} des rejets de ce numéro : ${n.other_ends.map(endLong).join(', ')}` : ''
        const who = [n.company, n.source].filter(Boolean).join(' · ')
        rows.push({
            key: n.key, label: phone(n.phonenumber ?? n.to), sub: who ? [['company', n.company], ['source', n.source]].filter(([, x]) => x) : '—', strong: true, link: `rj:${n.key}`,
            ltip: n.id ? `${phone(n.phonenumber)}${who ? ` · ${who}` : ''}` : `${phone(n.to)} · numéro inconnu de 118dash`,
            cells: [
                withCls(tot, 'strong'),
                plain(nf(n.existing), 'gs'), plain(nf(n.new)),
                ...buckets.map((b, i) => plain(nf(rjSum(n, b.keys)), i === 0 && 'gs')),
                withCls({ v: endTxt(n.ended_at), c: '', tip: n.ended_at ? `Fin de l'assignation : ${endLong(n.ended_at)}${re}${oth}` : "Aucune assignation terminée avant ces rejets" }, 'gs'),
            ],
        })
    }
    const t = { cls: `dense pin${inDlg ? ' roll' : ''}`, lw: '190px', first: 'Numéro appelé', cols: cols.map((c) => ({ label: c.label, tip: c.tip, cls: c.gs ? 'gs' : '', w: c.w })), groups: groupsOf(cols, { who: ['Appelant', "Rejets selon l'appelant (des appels, pas des appelants) : connu, au moins un appel reçu chez nous avant ce rejet, décroché ou non ; nouveau, aucun"], since: ["Depuis la fin de l'assignation", "Temps entre la fin de la dernière assignation du numéro terminée avant l'appel, quel que soit le jour, et l'appel"] }), rows }
    // Fenêtre : colonnes de chiffres égales de 88 px, Fin de l'assignation à 120 px (D2) ; la fenêtre s'élargit (wide)
    return inDlg ? { ...t, tw: 190 + (cols.length - 1) * 88 + 120 } : t
}
const RJ_TOP = 10
const blockRj = computed(() => {
    const v = RV.value
    const d = RJ.data
    // Jour fermé ou pas encore ouvert : le bloc seulement si la base a des rejets, ou s'il montre les mois ou des filtres
    // Avant l'ouverture (aujourd'hui) : le bloc reste, avec le dernier rejet enregistré en base (relecture nuit 2)
    if (v.closed && !d?.cur.total.total && rjView.value !== 'mois' && !rjFiltered.value) return null
    if (RJ.error || !d) return { sub: rjSub(v, false), t: null }
    if (!d.cur.total.total && v.notYet && v.kind === 'day') return { sub: 'sur un numéro inactif, de 08:00 à 20:00', t: null, none: `Rejets comptés de 08:00 à 20:00 : aucun avant l'ouverture.${d.last_at ? ` Dernier rejet enregistré : ${endLong(d.last_at)}.` : ''}` }
    if (!d.cur.total.total) {
        // N9 : aucun rejet enregistré depuis avant la période → le relevé est arrêté, ce n'est pas « aucun rejet »
        const none = d.last_at && d.last_at.slice(0, 10) < v.cur.from ? `Aucun rejet enregistré depuis le ${endLong(d.last_at)}.` // date en toutes lettres dans une phrase (D5, finition 2)
            : d.prev?.total.total ? `Aucun appel rejeté (${prevName(v)} : ${nf(d.prev.total.total)}).` : 'Aucun appel rejeté.'
        return { sub: rjSub(v, false), t: null, none }
    }
    return { sub: rjSub(v, !!d.prev), t: rjModel(d.cur.numbers.slice(0, RJ_TOP), false), more: d.cur.numbers.length > RJ_TOP ? d.cur.numbers.length : 0 }
})

// Vues du bloc : numéro par numéro (période de la page), jour par jour (plusieurs jours), mois par mois (12 mois civils)
const rjView = computed(() => (f.rj === 'jours' && RV.value.kind !== 'day' ? 'jours' : f.rj === 'mois' ? 'mois' : 'nums'))
const RJ_VIEWS = computed(() => [['nums', 'Par numéro'], ...(RV.value.kind !== 'day' ? [['jours', 'Jour par jour']] : []), ['mois', 'Mois par mois']])
// En-têtes des raisons (libellés des tranches du bloc, RJ_REASONS en infobulle) : une colonne par raison, dans l'ordre de l'analyse
const RJ_HEAD = {
    expired_lt_5: 'Moins de\n5 min', expired_5_10: '5 min\nà 10 min', expired_10_15: '10 min\nà 15 min', expired_15_20: '15 min\nà 20 min', expired_20_30: '20 min\nà 30 min',
    expired_30_45: '30 min\nà 45 min', expired_45_60: '45 min\nà 1 h', expired_1h_2h: '1 h\nà 2 h', expired_2h_4h: '2 h\nà 4 h', expired_4h_8h: '4 h\nà 8 h',
    expired_8h_24h: '8 h\nà 24 h', expired_gt_24h: "Plus\nd'un jour", never_assigned: 'Sans\nassignation', active_assignment: 'Assigné\n(anomalie)',
}
const RJ_OPT = ['never_assigned', 'active_assignment']
const RJ_LONG = Object.fromEntries(RJ_REASONS)
const reasonTip = (k) => (k === 'never_assigned' ? RJ_BUCKETS[5].tip : k === 'active_assignment' ? RJ_BUCKETS[6].tip : `Rejetés ${RJ_LONG[k].toLowerCase()} après la fin de l'assignation du numéro`)
/**
 * Grille des rejetés par raison : Total puis une rangée par jour (ou par mois). rows : [{ key, label, x, y, link, now, ltip, sub }]
 * (x : comptes de la rangée, y : comptes comparés ou null). Rejetés, Connu et Nouveau avec leur écart ; chaque raison, son nombre
 * (part et valeur comparée en infobulle). « Sans assignation » et l'anomalie seulement s'il y en a.
 */
function rjGrid(total, rows, first, lw = '86px') {
    const mode = cmp.b1
    const keys = RejectedReasons.filter((k) => !RJ_OPT.includes(k) || [total, ...rows].some((r) => r.x?.[k] || r.y?.[k]))
    const cols = [
        { label: 'Rejetés', tip: "Appels rejetés, répétitions de l'opérateur réunies (même appelant, même numéro, moins de 5 min). Dessous : écart avec la période comparée" },
        { label: RJ_WHO.existing[0], gs: true, grp: 'who', tip: RJ_WHO.existing[1] },
        { label: RJ_WHO.new[0], grp: 'who', tip: RJ_WHO.new[1] },
        ...keys.map((k, i) => ({ label: RJ_HEAD[k], gs: i === 0 || k === 'never_assigned', grp: RJ_OPT.includes(k) ? undefined : 'since', tip: `${reasonTip(k)}. Part et valeur comparée en infobulle` })),
    ]
    const share = (x, n) => (x?.total ? `${pc((n / x.total) * 100)} des rejetés` : '')
    const cmpC = (x, y, k, why, cls) => withCls(cell((z) => nf(z), x?.[k] ?? 0, y ? y[k] ?? 0 : null, 'pct', mode, y ? { ok: true } : { ok: false, why }, k === 'total' ? '' : share(x, x?.[k] ?? 0), 'neutral'), cls)
    const cellsOf = (r, strong) => [
        cmpC(r.x, r.y, 'total', r.why, strong && 'strong'),
        cmpC(r.x, r.y, 'existing', r.why, 'gs'),
        cmpC(r.x, r.y, 'new', r.why),
        ...keys.map((k, i) => {
            const n = r.x?.[k] ?? 0
            const tip = [share(r.x, n), r.y ? `Comparé : ${nf(r.y[k] ?? 0)}` : ''].filter(Boolean).join(' · ') || undefined
            return withCls({ v: nf(n), c: '', tip }, (i === 0 || k === 'never_assigned') && 'gs')
        }),
    ]
    const out = [{ key: 'total', label: total.label ?? 'Total', sub: total.sub, strong: true, cls: 'r-total', ltip: total.ltip, cells: cellsOf(total, true) },
        ...rows.map((r) => ({ key: r.key, label: r.label, sub: r.sub, ltip: r.ltip, now: r.now, link: r.link, cls: r.cls, cells: cellsOf(r, true) }))]
    // Une colonne par raison : largeur de son en-tête (deux lignes), le tableau défile en dessous de sa largeur utile
    const w = (c) => (c.label === 'Sans\nassignation' ? '88px' : c.label === 'Assigné\n(anomalie)' ? '82px' : c.grp === 'since' ? '64px' : '72px')
    return { cls: 'dense pin rjg', lw, cw: '66px', first, cols: cols.map((c) => ({ label: c.label, tip: c.tip, cls: c.gs ? 'gs' : '', w: w(c) })), groups: groupsOf(cols, { who: ['Appelant', RJ_WHO.existing[1].replace(/^Rejets d'un appelant connu : /, "Rejets selon l'appelant ; connu : ")], since: ["Depuis la fin de l'assignation", "Temps entre la fin de la dernière assignation du numéro terminée avant l'appel, quel que soit le jour, et l'appel"] }), rows: out }
}
const RejectedReasons = RJ_REASONS.map(([k]) => k)
// Jours d'une réponse de /data/service/rejected (dimanche exclu : aucun rejet compté), comparés au même jour de la semaine précédente
function rjDayRows(d, link = true) {
    const byDate = Object.fromEntries([...d.cur.days, ...(d.prev?.days ?? [])].map((x) => [x.date, x]))
    return d.cur.days.filter((x) => parse(x.date).getDay() !== 0).map((x) => {
        const y = byDate[addDays(x.date, -7)] ?? null
        return { key: x.date, label: `${WD[parse(x.date).getDay()]} ${parse(x.date).getDate()}`, ltip: cap(longDate(x.date)), x, y, why: 'Pas de valeur à comparer', now: x.date === today.value && RV.value.until ? 'en cours' : null, link: link ? { period: 'day', date: x.date } : undefined }
    })
}
const blockRjDays = computed(() => {
    const d = RJ.data
    if (rjView.value !== 'jours' || !d) return null
    const T = { ...d.cur.total, y: d.prev?.total ?? null, why: 'Pas de période comparée' }
    return { sub: `${rjSub(RV.value, !!d.prev).replace(/ · vs .*$/, '')}${d.prev ? ' · vs le même jour de la semaine précédente' : ''}`, t: rjGrid({ x: d.cur.total, y: T.y, why: T.why, ltip: d.prev ? `Comparé : ${prevName(RV.value)}` : undefined }, rjDayRows(d), 'Jour') }
})

// ─── Rejets de la nuit (réponse 11 du propriétaire) ─────────────────────────
// De 20:00 la veille à 08:00, même analyse que le bloc Appels rejetés (plage « night » de RejectedCallAnalyzer) : aucun rejet
// compté deux fois. Vue Jour : la nuit qui précède le jour ; Semaine, 4 semaines : les nuits de la période, une rangée par nuit
// (rangée au jour où elle finit), comparée à la même nuit de la semaine précédente. Aujourd'hui avant 08:00 : la nuit en cours
// (night.cur.end, coupure du serveur). Même réponse que le bloc (/data/service/rejected) : son erreur est dite au-dessus.
const nightOf = (date) => {
    const p = addDays(date, -1)
    return NB(parse(p).getMonth() === parse(date).getMonth() ? `nuit du ${WDL[parse(p).getDay()]} ${parse(p).getDate() === 1 ? '1er' : parse(p).getDate()} au ${longDate(date)}` : `nuit du ${longDate(p)} au ${longDate(date)}`)
}
// « Jeu 15 → 16 » : la nuit du jeudi 15 au vendredi 16
const nightLabel = (date) => { const p = parse(addDays(date, -1)); return `${WD[p.getDay()]} ${p.getDate()} → ${parse(date).getDate()}` }
const blockNight = computed(() => {
    const v = RV.value
    if (RJ.error) return null
    const d = RJ.data?.night
    const cut = d && d.cur.end.slice(11) < '08:00' ? d.cur.end.slice(11) : null
    const range = v.kind === 'day'
        ? `sur un numéro inactif, de 20:00 la veille à\u00a0${cut ?? '08:00'}${cut ? ', en cours' : ''}`
        : `sur un numéro inactif, de 20:00 à 08:00${cut ? `, la dernière jusqu'à\u00a0${cut}` : ''}`
    if (!d) return { sub: range, t: null }
    const vs = !d.prev ? '' : v.kind === 'day' ? `vs ${nightOf(v.prev.to)}` : 'vs la même nuit de la semaine précédente'
    const sub = [range, d.cur.total.total || d.prev?.total.total ? vs : ''].filter(Boolean).join(' · ')
    if (!d.cur.total.total) return { sub: range, t: null, none: `Aucun appel rejeté la nuit${d.prev?.total.total ? ` (${vs.replace(/^vs /, '')} : ${nf(d.prev.total.total)})` : ''}.` }
    const total = { x: d.cur.total, y: d.prev?.total ?? null, why: 'Pas de période comparée', label: v.kind === 'day' ? nightLabel(v.cur.to) : 'Total', ltip: v.kind === 'day' ? cap(nightOf(v.cur.to)) : `${nf(d.cur.days.length)} nuits` }
    const byDate = Object.fromEntries([...d.cur.days, ...(d.prev?.days ?? [])].map((x) => [x.date, x]))
    const rows = v.kind === 'day' ? [] : d.cur.days.map((x, i) => {
        return { key: `n${x.date}`, label: nightLabel(x.date), ltip: cap(nightOf(x.date)), x, y: byDate[addDays(x.date, -7)] ?? null, why: 'Pas de valeur à comparer', now: cut && i === d.cur.days.length - 1 ? 'en cours' : null, link: { period: 'day', date: x.date } }
    })
    return { sub, t: rjGrid(total, rows, 'Nuit', v.kind === 'day' ? '86px' : '104px') }
})

// Mois par mois : les 12 derniers mois civils, chacun comparé au mois précédent à jour égal (/data/service/rejected/months)
const RM = reactive({ key: '', data: null, loading: false, error: false })
const rmQ = computed(() => ({ ...(RV.value.until && RV.value.cur.to === today.value ? { until: RV.value.until } : {}), ...rjFilterQ.value }))
async function loadMonths(force = false) {
    if (rjView.value !== 'mois') return
    const key = new URLSearchParams(rmQ.value).toString()
    if (!force && key === RM.key && (RM.loading || (RM.data && !RM.error))) return
    Object.assign(RM, { key, loading: true, error: false })
    try {
        const r = await fetch(`/data/service/rejected/months?${key}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        const j = r.ok ? await r.json().catch(() => null) : null
        if (!j?.ok) throw new Error('months')
        if (RM.key === key) RM.data = j.data
    } catch {
        if (RM.key === key) Object.assign(RM, { error: true, data: null })
    } finally {
        if (RM.key === key) RM.loading = false
    }
}
watch([rmQ, rjView], () => loadMonths(), { immediate: true })
const monthName = (m) => `${MONTHS[Number(m.slice(5, 7)) - 1]} ${m.slice(0, 4)}`
const prevMonthOf = (m) => { const d = parse(`${m}-01`); d.setMonth(d.getMonth() - 1); return `${d.getFullYear()}-${pad(d.getMonth() + 1)}` }
// « vs octobre, jusqu'au 30 » : le mois comparé et sa fin à jour égal
const monthVs = (r) => `vs ${monthName(prevMonthOf(r.month))}${r.current || Number(r.prev_to.slice(8)) < new Date(Number(r.prev_to.slice(0, 4)), Number(r.prev_to.slice(5, 7)), 0).getDate() ? `, jusqu'au ${Number(r.prev_to.slice(8)) === 1 ? '1er' : Number(r.prev_to.slice(8))}` : ''}`
const blockRjMonths = computed(() => {
    const d = RM.data
    if (rjView.value !== 'mois' || !d) return null
    const list = d.months
    const sum = Object.fromEntries(['total', 'existing', 'new', ...RejectedReasons].map((k) => [k, list.reduce((a, m) => a + (m.cur[k] ?? 0), 0)]))
    const rows = list.map((m) => ({ key: m.month, label: cap(monthName(m.month)), ltip: `${cap(monthName(m.month))}${m.current ? `, jusqu'au ${longDate(m.to)}` : ''} · ${monthVs(m)}`, x: m.cur, y: m.prev, now: m.current ? 'en cours' : null, link: `rjm:${m.month}` }))
    return { sub: `sur un numéro inactif, de 08:00 à 20:00 · 12 mois civils · chaque mois vs le précédent, à jour égal`, t: rjGrid({ x: sum, y: null, why: 'Pas de période comparée', label: 'Total', ltip: `${cap(monthName(list[0].month))} – ${monthName(list[list.length - 1].month)}` }, rows, 'Mois', '196px') }
})
// Fenêtre d'un mois : ses jours, raison par raison (comme l'ancienne page Appels rejetés) ; Total comparé au mois précédent à jour
// égal (sa rangée de Mois par mois), chaque jour au même jour de la semaine précédente
const RJM = reactive({ key: '', data: null, error: false })
async function openRjMonth(m) {
    if (!/^\d{4}-\d{2}$/.test(m)) return
    f.rj_month = m
    openDlg('rjm', m)
    const from = `${m}-01`
    const last = ymd(new Date(Number(m.slice(0, 4)), Number(m.slice(5, 7)), 0))
    const to = last > today.value ? today.value : last
    if (from > today.value) return
    const until = to === today.value ? RV.value.until : null
    const q = { from, to, prev_from: addDays(from, -7), prev_to: addDays(to, -7), ...(until ? { until } : {}), ...rjFilterQ.value }
    const k = new URLSearchParams(q).toString()
    if (RJM.key === k && RJM.data) return
    Object.assign(RJM, { key: k, data: null, error: false })
    try {
        const r = await fetch(`/data/service/rejected?${k}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        const j = r.ok ? await r.json().catch(() => null) : null
        if (!j?.ok) throw new Error('month')
        if (RJM.key === k) RJM.data = j.data
    } catch {
        if (RJM.key === k) RJM.error = true
    }
}
const rjmDlg = computed(() => {
    if (!dlg.open || dlg.kind !== 'rjm') return null
    const m = dlg.key
    const row = RM.data?.months.find((x) => x.month === m) ?? null
    const title = `Appels rejetés, ${monthName(m)}`
    const sub = [row?.current ? `jusqu'au ${longDate(row.to)}${RV.value.until ? `, ${RV.value.until}` : ''}` : '', row ? `Total ${monthVs(row)}` : '', 'chaque jour vs le même jour de la semaine précédente'].filter(Boolean).join(' · ')
    if (!RJM.data || RJM.key.indexOf(`from=${m}-01`) !== 0) return { title, sub, t: null }
    const d = RJM.data
    return { title, sub, t: rjGrid({ x: d.cur.total, y: row?.prev ?? null, why: 'Mois précédent pas encore lu' }, rjDayRows(d), 'Jour') }
})
// Adresse avec un mois (ancienne page /rejected-calls) : la vue Mois par mois et la fenêtre de ce mois
onMounted(() => { if (/^\d{4}-\d{2}$/.test(f.rj_month)) { f.rj = 'mois'; openRjMonth(f.rj_month) } })
// Fenêtres : tous les numéros ; un numéro ou le Total (appels un par un)
const rjCalls = reactive({ key: '', list: null, error: false })
async function openRj(key) {
    openDlg('rj', key)
    if (key === 'nums') return
    const q = { from: rjRange.value.from, to: rjRange.value.to, ...(rjRange.value.until ? { until: rjRange.value.until } : {}), ...rjFilterQ.value, ...(key !== 'all' ? { number: key } : {}) }
    // Total sur plusieurs jours : pas de liste (les appels se lisent numéro par numéro ou jour par jour)
    if (key === 'all' && q.from !== q.to) return
    const k = new URLSearchParams(q).toString()
    if (rjCalls.key === k && rjCalls.list) return
    Object.assign(rjCalls, { key: k, list: null, error: false })
    try {
        const r = await fetch(`/data/service/rejected/calls?${k}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        const j = r.ok ? await r.json().catch(() => null) : null
        if (!j?.ok) throw new Error('calls')
        if (rjCalls.key === k) rjCalls.list = j.data.items
    } catch {
        if (rjCalls.key === k) rjCalls.error = true
    }
}
// Valeur, part et leurs écarts (part en points, sur les valeurs affichées : A7)
function rjShareRows(T, P, items) {
    const mode = cmp.b1
    const comp = P ? { ok: true } : { ok: false, why: 'Pas de période comparée' }
    const sh = (X, n) => (X?.total ? Math.round((n / X.total) * 1000) / 10 : null)
    return items.map(({ label, ltip, x, y, more }) => ({
        label, ltip,
        cells: [withCls(cell((z) => nf(z), x, P ? y : null, 'pct', mode, comp, '', 'neutral')), withCls(cell((z) => pc(z), sh(T, x), P ? sh(P, y) : null, 'pt', mode, comp), 'part'), ...(more ?? [])],
    }))
}
// « Rejetés » partout, comme la colonne du bloc (O5, N5, tour 6)
const RJ_SHARE_COLS = [{ label: 'Rejetés' }, { label: 'Part', tip: 'Part des rejetés ; dessous, écart avec la période comparée, en points' }]
const rjDlg = computed(() => {
    const v = RV.value
    const d = RJ.data
    if (!dlg.open || dlg.kind !== 'rj' || !v || !d) return null
    // Même écriture que l'en-tête et que « vs … » (N6, D7, tour 6)
    const period = `${periodName(v)}${upTo(v.until)}`
    const when = [period, d.prev ? vsOf(v) : ''].filter(Boolean).join(' · ')
    if (dlg.key === 'nums') return { title: 'Appels rejetés, numéro par numéro', sub: when, t: rjModel(d.cur.numbers, true) }
    const multi = v.cur.from !== v.cur.to
    const comp = (P) => (P != null ? { ok: true } : { ok: false, why: 'Pas de période comparée' })
    const nCell = (x, y, cls, more = '') => withCls(cell((z) => nf(z), x, y ?? null, 'pct', cmp.b1, comp(y), more, 'neutral'), cls)
    if (dlg.key === 'all') {
        const T = d.cur.total
        const P = d.prev?.total
        const plainT = (first, cols, rows) => ({ cls: 'dense pin', first, w2: false, cols, groups: null, rows: rows.map((r, i) => ({ key: i, ...r })) })
        // « 100,0 % » : une décimale, comme toutes les parts (N3, D6, tour 7)
        const tot = (more = []) => ({ label: 'Total', strong: true, cls: 'r-total', cells: [nCell(T.total, P?.total, 'strong'), plain(pc(100), 'part'), ...more] })
        // Les 12 tranches et les deux autres raisons, avec leur part et l'écart
        const reasons = rjShareRows(T, P, RJ_REASONS.filter(([k]) => T[k] || P?.[k]).map(([k, l]) => ({ label: l, x: T[k], y: P?.[k] ?? 0 })))
        // Appelant : les rejets et les appelants distincts (A1, tour 6) ; Total en tête, comme la section voisine (D3, N8)
        const callers = (X, k) => (X ? X[k === 'existing' ? 'callers_existing' : 'callers_new'] : null)
        const who = rjShareRows(T, P, ['existing', 'new'].map((k) => ({ label: RJ_WHO[k][0], ltip: RJ_WHO[k][1], x: T[k], y: P?.[k] ?? 0, more: [nCell(callers(T, k), P ? callers(P, k) : null)] })))
        const whoCols = [...RJ_SHARE_COLS, { label: 'Appelants', tip: "Appelants distincts (numéros masqués exclus). Un appelant nouveau à un rejet puis connu à un autre compte dans les deux rangées, une seule fois dans le Total" }]
        const parts = [
            { h: "Depuis la fin de l'assignation", t: plainT('', RJ_SHARE_COLS, [tot(), ...reasons]) },
            { h: 'Appelant', r: true, t: plainT('', whoCols, [tot([nCell(T.callers, P?.callers, '', 'Appelants distincts ; un appelant peut être connu à un rejet et nouveau à un autre : pas la somme des deux rangées')]), ...who]) },
        ]
        // Plusieurs jours : jour par jour sous « Appelant », avec l'écart au même jour de la semaine précédente (A3) ; chaque jour
        // mène à sa vue Jour (A10). Un jour : les appels sous les deux colonnes. Même composition dans les deux cas (D7, tour 6)
        if (multi) {
            const byDate = Object.fromEntries([...d.cur.days, ...(d.prev?.days ?? [])].map((x) => [x.date, x]))
            const dayCols = [{ label: 'Rejetés', tip: 'Dessous, écart avec le même jour de la semaine précédente' }, { label: RJ_WHO.existing[0], tip: RJ_WHO.existing[1] }, { label: RJ_WHO.new[0], tip: RJ_WHO.new[1] }]
            const dayRows = d.cur.days.filter((x) => parse(x.date).getDay() !== 0).map((x) => {
                const y = byDate[addDays(x.date, -7)]
                return { label: cap(longDate(x.date)), link: { period: 'day', date: x.date }, cells: [nCell(x.total, y?.total), nCell(x.existing, y?.existing), nCell(x.new, y?.new)] }
            })
            parts.push({ h: 'Jour par jour', r: true, t: plainT('', dayCols, [{ label: 'Total', strong: true, cls: 'r-total', cells: [nCell(T.total, P?.total, 'strong'), nCell(T.existing, P?.existing), nCell(T.new, P?.new)] }, ...dayRows]) })
        }
        return { title: 'Appels rejetés', sub: when, parts, cols: true, list: !multi, count: T.total }
    }
    const n = d.cur.numbers.find((x) => String(x.key) === String(dlg.key))
    // D5, N3 : pas de « vs » (la fenêtre n'a pas de comparaison) ; la fin de l'assignation sur sa propre ligne
    const end = n?.ended_at ? `Fin de l'assignation : ${endLong(n.ended_at)}${n.reassigned_at ? ` · réassigné le ${endLong(n.reassigned_at)}` : ' · pas réassigné depuis'}` : ''
    const sub = [[n?.company, n?.source, period].filter(Boolean).join(' · '), end].filter(Boolean).join('\n')
    return { title: `Appels rejetés, ${phone(n?.phonenumber ?? n?.to)}`, sub, parts: [], list: true, count: n?.total ?? 0, link: n?.id ? `/phonenumbers?numero=${n.id}` : null }
})
// Les appels un par un : défilent en largeur sur téléphone (numéros sur une ligne), Heure figée (N5, D1, A5, O2)
// Le délai, mesure de la fenêtre, juste après l'appelant (N4, tour 6)
const rjList = computed(() => {
    if (!rjDlg.value?.list || !rjCalls.list) return null
    const all = dlg.key === 'all'
    const multi = RV.value.cur.from !== RV.value.cur.to
    const cols = [
        { label: 'Appelant', cls: 'txt' },
        { label: "Depuis la fin\nde l'assignation", tip: "Temps entre la fin de la dernière assignation du numéro terminée avant l'appel, quel que soit le jour, et l'appel" },
        { label: 'Premier appel', cls: 'txt', tip: `${RJ_WHO.existing[1]}. Date de ce premier appel ; « Nouveau » : aucun appel avant ce rejet` },
        ...(all ? [{ label: 'Numéro appelé', cls: 'txt' }, { label: 'Company · source', cls: 'txt', tip: "De l'assignation qui précède l'appel" }] : []),
        // O6, tour 6 : on ne sait pas qui répète (relance de l'opérateur ou rappel du client)
        { label: 'Rappels réunis', tip: "Appels du même appelant au même numéro moins de 5 min après le précédent : relances de l'opérateur ou rappels du client (on ne peut pas les distinguer), réunis dans ce rejet" },
    ]
    const rows = rjCalls.list.map((x, i) => ({
        key: i, label: multi ? `${shortDate(x.at.slice(0, 10))} ${x.at.slice(11, 16)}` : x.at.slice(11, 19), lcls: 'nw',
        cells: [
            plain(phone(x.from), 'txt'),
            x.reason === 'active_assignment' ? { v: 'Assigné', c: '', cls: 'ui-neg', tip: "Le numéro était assigné au moment de l'appel (anomalie)" }
                : x.delay_minutes == null ? { ...plain('—'), tip: "Sans assignation : aucune assignation du numéro terminée avant l'appel" }
                : { v: delayTxt(x.delay_minutes), c: '', cls: '', tip: [x.delay_minutes >= 1440 ? `Délai exact : ${delayExact(x.delay_minutes)}` : '', x.ended_at ? `Fin de l'assignation : ${endLong(x.ended_at)}` : ''].filter(Boolean).join(' · ') || undefined },
            plain(x.existing_caller ? dayYr(x.first_call_at) : 'Nouveau', 'txt'),
            ...(all ? [plain(phone(x.phonenumber || x.to), 'txt'), plain(x.company || x.source ? [['company', x.company], ['source', x.source]].filter(([, y]) => y) : '—', 'txt')] : []),
            plain(nf(x.retries)),
        ],
    }))
    return { cls: 'dense pin', first: multi ? 'Jour et heure' : 'Heure', cols, groups: null, rows }
})
const rjRow = (link) => { if (typeof link === 'object') { dlg.open = false; goRow(link) } }

// ─── Fenêtres ───────────────────────────────────────────────────────────────
const dlg = reactive({ open: false, kind: '', key: '' })
const openDlg = (kind, key = '') => Object.assign(dlg, { open: true, kind, key })
// Fermeture de la fenêtre d'un mois : le mois quitte l'adresse
watch(() => dlg.open, (o) => { if (!o && f.rj_month) f.rj_month = '' })
const PF3 = [{ label: 'Notre serveur' }, { label: 'Voxnode' }, { label: 'Total', tip: 'Somme des deux plateformes' }]
// « Tout le centre » quand ce n'est pas une somme (X1, N7, O9)
const PF3A = [{ label: 'Notre serveur' }, { label: 'Voxnode' }, { label: 'Tout le centre', tip: 'Les deux plateformes ensemble, minute par minute (minutes où les deux sont relevées complètes) : pas la somme des colonnes ; les libres d\'une plateforme comptent face aux clients de l\'autre' }]
const flat = (first, cols, rows, lw = '320px', cw = '112px') => ({ cls: 'dense pin', first, w2: false, lw, cw, cols, groups: null, rows: rows.map((r, i) => ({ key: i, ...r })) })
// Une fenêtre, une seule grille : libellés sur 330 px et colonnes de chiffres de 106 px dans toutes les sections, tableaux
// calés à gauche, chacun à la largeur de ses colonnes : la n-ième colonne de chiffres est au même x partout (T10) et la fenêtre
// (fit) prend la largeur du plus large. Le lien d'une section se cale sur le bord droit de son tableau. Remplace N1 de la
// finition 2 (tous à la largeur du plus large) : 700 px entre un libellé et sa première valeur (D5, finition 3).
// Téléphone : libellés sur une ligne, colonne figée, chiffres qui défilent (D1, finition 2)
const DLG_LW = 330
const DLG_CW = 106
function uniform(parts) {
    return parts.map((s) => ({ ...s, t: { ...s.t, cls: `${s.t.cls}${narrow.value ? ' roll' : ''}`, lw: `${DLG_LW}px`, cw: null, widths: undefined, tw: DLG_LW + s.t.cols.length * DLG_CW, rows: narrow.value ? s.t.rows.map((r) => (r.grp ? r : { ...r, lcls: [r.lcls, 'nw'].filter(Boolean).join(' '), ltip: [r.label, r.ltip].filter(Boolean).join(' · ') })) : s.t.rows } }))
}
// Perdus avant la file : la mesure sépare les appels sans attente imposée (forced = 0, en pratique les prioritaires) de ceux qui
// en ont une ; le message d'accueil n'est pas mesuré à part (le 26/11, 63 perdus avant la file en moins de 5 s chez nous, pour
// 1 seul « pendant l'accueil ») : les rangées disent ce qui est mesuré (O1, finition 3)
const INTRO_L = 'dont sans attente imposée'
const INTRO_TIP = "Raccrochés avant la file sans attente imposée (appels prioritaires, en pratique)"
const FORCED_L = 'dont accueil ou attente imposée'
const FORCED_TIP = "Raccrochés avant la file avec une attente imposée : le message d'accueil n'est pas mesuré à part, il est compris ici"
// Comportement de l'appelant : jamais dans un total de perdus (décision du propriétaire, 03/12)
const INTRO_ALL_TIP = "Raccrochés pendant le message d'accueil ou l'attente imposée, avant de demander un agent : comportement de l'appelant, pas faute d'agents ; compté dans aucun total de perdus"
const UNK_TIP = "Raccrochés sans agent dont le moment n'est pas mesuré ; compté dans aucun total de perdus"
// Les appels d'une demi-heure ou d'une case ; pcell : la même demi-heure à J-7 → écart sous chaque valeur, au format de la page (D18, N20)
function callRows(c, pcell, fmtN) {
    const P = ['server', 'voxnode', 'all']
    const row = (label, fn, kind = 'pct', ltip, lcls, sense = 'neutral') => ({
        label, ltip, lcls,
        cells: P.map((p) => {
            // La case entière (root) : Tout le centre se calcule sur elle, à J-7 comme sur la période (A1, D1, tour 7)
            const x = c[p] ? fn(c[p], p, c) : null
            const f = kind === 's' ? waitOf(p) : fmtN
            if (x == null) return plain('—')
            if (!pcell) return plain(f(x))
            const y = pcell[p] ? fn(pcell[p], p, pcell) : null
            return withCls(cell(f, x, y, kind, cmp.b1, { ok: true }, '', sense))
        }),
    })
    // Attentes : Voxnode à 10 s près, valeur et écart ; jamais cumulées (Total « — »)
    const rw = (k) => (x, p) => (p === 'all' || !x.realWait ? null : p === 'voxnode' ? Math.round(x.realWait[k] / 10) * 10 : x.realWait[k])
    return [
        row('Appels', (x) => x.calls),
        row('Mis en file', (x) => x.queued),
        // Notre capacité (rouge quand elle se dégrade) : perdus en attendant un agent et attente d'un agent
        row('Perdus en attendant un agent', (x) => x.lostQueue, 'pct', undefined, undefined, 'bad-up'),
        row("Attente d'un agent, médiane", rw('median'), 's', `Décrochés seulement, sonnerie comprise. ${VOX_MED}`, undefined, 'bad-up'),
        row("Attente d'un agent, 9 sur 10", rw('p90'), 's', 'Décrochés seulement, sonnerie comprise ; Voxnode à 10 s près', undefined, 'bad-up'),
        row("Attente d'un agent, la plus longue", rw('max'), 's', undefined, undefined, 'bad-up'),
        // Décrochés mesurés : moyenne par date dans une case (API), total sinon ; Tout le centre = somme
        row('Décrochés mesurés', (x, p, z) => (p === 'all' ? (z.server?.realWait?.n == null && z.voxnode?.realWait?.n == null ? null : (z.server?.realWait?.n ?? 0) + (z.voxnode?.realWait?.n ?? 0)) : x.realWait?.n ?? null), 'pct', "Décrochés dont l'attente d'un agent est mesurée, rangés à l'heure d'entrée en file : ils peuvent dépasser les décrochés de la demi-heure"),
        // Comportement de l'appelant (gris) : hors des perdus, décision du propriétaire du 03/12
        row('Avant la file', (x) => x.lostForced, 'pct', INTRO_ALL_TIP),
        row(INTRO_L, (x) => x.lostIntro, 'pct', INTRO_TIP, 'in'),
        row(FORCED_L, (x) => x.lostForcedWait, 'pct', FORCED_TIP, 'in'),
        row('Moment inconnu', (x) => x.lostUnknown, 'pct', [UNK_TIP, "Chez Voxnode : raccrochés avant d'apparaître chez Voxnode (en général pendant l'accueil)", c.lossGap ? `Pertes non mesurées ce jour-là sur ${c.lossGap.map((p) => PFL[p]).join(' et ')} : tous ses appels non décrochés sont comptés ici, comme pour le jour` : ''].filter(Boolean).join(' · ')),
    ]
}
function agentRows(c, avg) {
    const L = c.live
    // A8 : même format que la grille (Manque au pire moment, Minutes en manque)
    const fx = avg ? avg1 : n01
    const one = (label, ltip, fn, fmt, onlyAll, noAll, extra) => ({
        label, ltip, cells: ['server', 'voxnode', 'both'].map((p) => {
            if ((onlyAll && p !== 'both') || (noAll && p === 'both')) return plain('—')
            const x = L ? lvOf(c, p) : null
            const val = fn(x, p)
            return val == null ? plain('—') : withCls({ v: fmt(val), c: '', tip: extra ? extra(x, p) || undefined : undefined })
        }),
    })
    return [
        one('Clients à servir', 'Agents en appel + clients en attente au-delà des agents libres, en moyenne', (x) => x?.online?.avg, ag1, false, false, (x) => (x?.online ? `9 minutes sur 10 : ${nf(x.online.p90)} au plus · sur ${nf(x.online.minutes)} minutes` : '')),
        one('Joignables', 'Agents libres ou en appel, selon nos téléphones, en moyenne', (x, p) => (p === 'both' ? L?.reachable : x?.reachable), ag1),
        one('En appel', 'Agents en appel, selon nos téléphones, en moyenne', (x, p) => (p === 'both' ? (L ? (L.server?.inCall ?? 0) + (L.voxnode?.inCall ?? 0) : null) : x?.inCall), ag1),
        one('Libres', 'Agents libres selon nos téléphones, en moyenne ; jamais cumulés entre plateformes', (x) => x?.free, ag1, false, true),
        one('Injoignables', 'En ligne, téléphone non enregistré, en moyenne', (x, p) => (p === 'both' ? L?.unavailable : x?.unavailable), ag1),
        // O8 : téléphone en pause (livré) ; « pointés sans téléphone » : non livré par l'API (plan.md)
        one('Téléphone en pause, 9 min sur 10', 'Agents dont le téléphone est en pause : au plus ce nombre, 9 minutes sur 10', (x) => x?.nineOutOfTen?.pauseHigh?.value, agi, false, true),
        one('Agents manquants, 1 min sur 10', SHORT_TIP, (x) => x?.shortHigh?.value, agi, false, false, (x, p) => (p === 'voxnode' ? VOX_SHORT : '')),
        one('Manque au pire moment', WORST_TIP, (x) => x?.short?.maxAvg, fx),
        ...(c.live && ['server', 'voxnode', 'both'].some((p) => (lvOf(c, p)?.short?.maxDays ?? 1) > 1) ? [one('Manque au pire moment, record sur la période', 'Le plus grand nombre de clients en attente au-delà des agents libres, sur une minute, sur toute la période', (x) => x?.short?.max, agi)] : []),
        one('Minutes en manque', "Minutes avec plus de clients en attente que d'agents libres", (x) => x?.short?.minutes, fx),
        one('Libres sans client, 9 min sur 10', 'Agents libres au-delà des clients en attente, au moins 9 minutes sur 10', (x) => x?.surplusLow?.value, agi),
        // O10 : seulement si l'API la livre (plan §8)
        ...(c.agents?.talkAvgSec != null ? [one('Durée moyenne en appel', 'Par décroché, tout le centre (pas de détail par plateforme)', () => c.agents.talkAvgSec, wait, true)] : []),
    ]
}
function teamRows(c, avg) {
    const g = (id) => (id === 'all' ? c.agents : c.agentsByTeam?.[id])
    const R = c.ringsByTeam
    const ring = (id, k) => (R ? (id === 'all' ? Object.values(R).reduce((a, x) => a + (x?.[k] ?? 0), 0) : R[id]?.[k] ?? 0) : null)
    // A7 : une décimale pour toutes les moyennes par jour (agents et sonneries)
    const rf = avg ? d1 : n01
    return [['all', 'Total'], ...teams.value.map((t) => [t.id, t.name])].map(([id, label]) => ({
        label, strong: id === 'all', cls: id === 'all' ? 'r-total' : 'r-plain',
        cells: [...['present', 'pause', 'lunch'].map((k) => plain(ag1(g(id)?.[k]))), ...(R ? ['complete', 'refused'].map((k) => plain(rf(ring(id, k)))) : [])],
    }))
}
const TEAM_COLS = (c) => [{ label: 'En poste' }, { label: 'En pause' }, { label: 'En déjeuner' }, ...(c.ringsByTeam ? [{ label: 'Sonneries\ncomplètes', tip: `${COMPLETE_TIP}. Sonneries de la demi-heure ; un appel sonné pendant un manque d'agents est classé dans le manque` }, { label: 'Sonneries\nrefusées', tip: `${REFUSED_TIP}. Sonneries de la demi-heure ; un appel sonné pendant un manque d'agents est classé dans le manque` }] : [])]
function sections(c, pcell, avg) {
    const tips = { server: noFreeOf([c.live?.server?.noFree]), voxnode: noFreeOf([c.live?.voxnode?.noFree]) }
    return uniform([
        { h: `Les appels${avg ? ', par jour' : ''}`, t: flat('', PF3, callRows(c, pcell, avg ? avgV : n01)) },
        { h: 'Agents', t: flat('', PF3A, agentRows(c, avg)) },
        { h: `Appels mis en file${avg ? ', par jour' : ''}`, t: b3Model(c, tips, avg, null, 'delta', !avg && 'ce jour-là') },
        { h: `Par équipe${avg ? ', par jour' : ''}`, t: flat('', TEAM_COLS(c), teamRows(c, avg)) },
    ])
}
const slotDlg = computed(() => {
    const v = V.value
    if (!dlg.open || dlg.kind !== 'slot' || !v) return null
    const c = v.cur.rows[0].cells.find((x) => x.slot === dlg.key)
    const pcell = v.prev?.rows?.[0]?.cells.find((x) => x.slot === dlg.key && x.state === 'open')
    // O7 : les appels non décrochés de la demi-heure, à l'heure d'appel, sur les deux plateformes : le nombre de la liste ouverte (A4, finition 1)
    const lost = Math.max(0, (c.all?.calls ?? 0) - (c.all?.answered ?? 0))
    const link = lost ? `/calls?${new URLSearchParams({ period: 'custom', from: v.date, to: v.date, time_from: dlg.key, time_to: slotEnd(dlg.key), outcome: 'lost' })}` : null
    // La comparaison n'existe que pour « Les appels » : elle est dite là, pas sous le titre de la fenêtre (D8, finition 1)
    const parts = sections(c, pcell, false)
    if (pcell) parts[0] = { ...parts[0], vs: NB(`vs ${longDate(v.prev.from)}`) + ', même demi-heure' }
    return { title: `${cap(longDate(v.date))}, ${dlg.key} – ${slotEnd(dlg.key)}`, sub: '', parts, lost, link }
})
const cellDlg = computed(() => {
    const v = V.value
    if (!dlg.open || dlg.kind !== 'cell' || !v) return null
    const [col, slot] = dlg.key.split('|')
    const c0 = gridCols.value.find((x) => x.key === col)
    const c = c0?.row?.cells.find((x) => x.slot === slot)
    if (!c) return null
    const left = c0.row.datesLeft ?? []
    const sub = v.kind === 'week' ? '' : `moyenne de ${c0.dates.map(shortDate).join(', ')}${left.length ? ` · ${left.map(shortDate).join(', ')} écarté${left.length > 1 ? 's' : ''} (une plateforme sans appels ou sans pertes mesurées)` : ''}`
    return { title: `${cap(c0.title)}, ${slot} – ${slotEnd(slot)}`, sub, parts: sections(c, null, v.kind === 'weeks') }
})
// Détail des appels
const callsDlg = computed(() => {
    const v = V.value
    if (!dlg.open || dlg.kind !== 'calls' || !v) return null
    const F = v.cur.fate
    const P = ['server', 'voxnode', 'all']
    const share = (n, of) => (n != null && of ? pc((n / of) * 100) : '')
    const perPf = (fn) => P.map((p) => plain(fn(F[p], p) == null ? '—' : nf(fn(F[p], p))))
    // Attentes : Voxnode à 10 s près partout (A5) ; jamais cumulées
    const waitPfV = (k) => ['server', 'voxnode'].map((p) => plain(waitOf(p)(F[p][k]))).concat(plain('—'))
    // Section « Attentes » : deux plateformes seulement (une attente ne se cumule pas : pas de colonne Total vide, N4, finition 1)
    const waitPf2 = (k) => waitPfV(k).slice(0, 2)
    // Chaque attente porte sur ses propres appels : dit dans l'infobulle de la rangée, avec leur nombre quand l'API le donne ; les
    // moyennes ne s'additionnent donc pas (O5, finition 3)
    const nOf = (fn) => ['server', 'voxnode'].map((p) => `${PF[p]} : ${nf(fn(F[p]))}`).join(', ')
    const W_AGENT = `Sur les décrochés dont l'attente d'un agent est mesurée (${nOf((x) => x.realWait?.n)}), sonnerie comprise, après l'attente imposée`
    const W_TOTAL = `Sur tous les décrochés (${nOf((x) => x.answered)}), du début de l'appel au décroché : accueil, attente imposée et attente d'un agent`
    const W_FORCED = "Sur les décrochés et les perdus, alors que les autres attentes ne portent que sur des décrochés : les moyennes ne s'additionnent pas"
    // Tranches : parties du Total, sans retrait (un seul retrait, celui des « dont », D17). La part a sa colonne, comme dans
    // Appels mis en file et Appels rejetés : une sous-ligne grise reste un écart (D7, tour 7)
    const pair = (n, of, i) => [plain(n == null ? '—' : nf(n), i ? 'gs' : ''), withCls({ v: n == null ? '—' : share(n, of) || '—', c: '' }, 'part')]
    const byWait = (key, of) => (F.server[key] ?? F.voxnode[key] ?? []).map((b, i) => ({ label: cap(rng(b.from, b.to)), cells: P.flatMap((p, j) => { const x = F[p][key]?.[i]; return x ? pair(x.calls, of(p), j) : [plain('—', j ? 'gs' : ''), plain('—', 'part')] }) }))
    // Lignes à 0 partout masquées ; lignes entièrement vides masquées
    const keep = (rows) => rows.filter((r) => r.keep || !r.cells.every((x) => x.v === '0' || x.v === '—' || x.cls?.includes('part')))
    const unmeasured = (p) => (F[p].realWait ? F[p].answered - F[p].realWait.n : null)
    const totalP = (fn) => ({ label: 'Total', strong: true, keep: true, cls: 'r-total', cells: P.flatMap((p, j) => [plain(fn(F[p], p) == null ? '—' : nf(fn(F[p], p)), j ? 'gs' : ''), plain(fn(F[p], p) ? pc(100) : '—', 'part')]) })
    const byAgent = keep([
        totalP((x) => x.answered),
        ...byWait('realWaitByWait', (p) => F[p].answered),
        { label: 'Attente non mesurée', ltip: `Voxnode : appels non suivis. Attente d'un agent connue pour ${pc(F.server.realWaitMeasuredPct, 0)} des décrochés de notre serveur et ${pc(F.voxnode.realWaitMeasuredPct, 0)} de Voxnode`, cells: P.flatMap((p, j) => { const x = p === 'all' ? (unmeasured('server') ?? 0) + (unmeasured('voxnode') ?? 0) : unmeasured(p); return pair(x, F[p].answered, j) }) },
    ])
    const hasTotal = !!(F.server.answeredByWait || F.voxnode.answeredByWait)
    const byTotal = hasTotal ? keep([
        totalP((x) => x.answered),
        ...byWait('answeredByWait', (p) => F[p].answered),
    ]) : null
    // Les attentes, médiane et moyenne, dans leur propre section (sans part)
    const waits = keep([
        { label: "Attente d'un agent, médiane", ltip: W_AGENT, cells: waitPf2('realWaitMedianSec') },
        { label: "Attente d'un agent, moyenne", ltip: W_AGENT, cells: waitPf2('realWaitAvgSec') },
        ...(hasTotal ? [{ label: 'Attente totale, médiane', ltip: W_TOTAL, cells: waitPf2('answerWaitMedianSec') }, { label: 'Attente totale, moyenne', ltip: W_TOTAL, cells: waitPf2('answerWaitAvgSec') }] : []),
        { label: 'Attente imposée, médiane', ltip: W_FORCED, cells: waitPf2('forcedWaitMedianSec') },
        { label: 'Attente imposée, moyenne', ltip: W_FORCED, cells: waitPf2('forcedWaitAvgSec') },
    ])
    // Quatre faits distincts (décision du propriétaire, 03/12) : « Perdus » = perdus en attendant un agent seulement ; avant la
    // file et moment inconnu (comportement de l'appelant) dans leur section, sans total, jamais additionnés aux perdus
    const lost = keep([
        { label: 'Total', strong: true, keep: true, cls: 'r-total', ltip: "Raccrochés dans la file d'un agent, après l'attente imposée", cells: perPf((x) => x.lostQueue) },
        { label: 'dont numéros masqués', lcls: 'in', cells: perPf((x) => x.lostMasked) },
    ])
    const others = keep([
        { label: 'Avant la file', ltip: INTRO_ALL_TIP, cells: perPf((x) => x.lostForced) },
        { label: INTRO_L, ltip: INTRO_TIP, lcls: 'in', cells: perPf((x) => x.lostIntro) },
        { label: FORCED_L, ltip: FORCED_TIP, lcls: 'in', cells: perPf((x) => x.lostForcedWait) },
        { label: 'Moment inconnu', ltip: `${UNK_TIP} · Moment connu pour ${pc(F.server.lostMeasuredPct, 0)} des non décrochés de notre serveur et ${pc(F.voxnode.lostMeasuredPct, 0)} de Voxnode`, cells: perPf((x) => x.lostUnknown) },
        // N19 : une rangée, plus une section
        { label: 'Ni décrochés ni perdus', ltip: 'Appels sans durée (refusés avant la sonnerie) ou encore en cours', cells: perPf((x) => x.other) },
    ])
    // Temps avant de raccrocher : voxnode118 le calcule sur tous les non décrochés ensemble (avant la file, en attendant un agent,
    // moment inconnu) : dit tel quel, à part ; le détail par moment est dans « Temps avant de raccrocher » ci-dessous
    const LOST_WAIT_TIP = "Sur tous les raccrochés sans agent ensemble : avant la file, en attendant un agent et moment inconnu"
    const lostWait = keep([
        { label: 'Médiane', ltip: LOST_WAIT_TIP, cells: waitPf2('lostWaitMedianSec') },
        { label: 'Moyenne', ltip: LOST_WAIT_TIP, cells: waitPf2('lostWaitAvgSec') },
    ])
    const H = v.cur.hangups
    const hang = H ? {
        cls: 'dense pin', first: 'Temps avant de raccrocher', w2: true,
        cols: ['server', 'voxnode'].flatMap((p, i) => [{ label: 'Avant\nla file', tip: 'Accueil et attente imposée', cls: i ? 'gs' : '' }, { label: 'En attendant\nun agent' }, { label: 'Moment\ninconnu' }]),
        groups: [{ label: 'Notre serveur', span: 3 }, { label: 'Voxnode', span: 3, gs: true }],
        // Total en tête, comme les autres sections (N5, finition 1)
        rows: [
            { key: 'all', label: 'Total', strong: true, cls: 'r-total', cells: ['server', 'voxnode'].flatMap((p, j) => ['forced', 'queue', 'unknown'].map((k, m) => plain(nf(H[p].reduce((a, x) => a + (x[k] ?? 0), 0)), !m && j ? 'gs' : ''))) },
            ...H.buckets.map((b, i) => (['server', 'voxnode'].every((q) => !H[q][i].forced && !H[q][i].queue && !H[q][i].unknown) ? null : { key: i, label: cap(rng(b.from, b.to)), cells: ['server', 'voxnode'].flatMap((p, j) => [plain(nf(H[p][i].forced), j ? 'gs' : ''), plain(nf(H[p][i].queue)), plain(nf(H[p][i].unknown))]) })).filter(Boolean),
        ],
    } : null
    const when = periodName(v)
    // Colonne des libellés sans en-tête : la section le porte (D9, tour 7)
    const PF3P = { cols: P.flatMap((p, j) => [{ label: 'Décrochés', cls: j ? 'gs' : '' }, { label: 'Part', tip: 'Part des décrochés' }]), groups: [{ label: PF.server, span: 2 }, { label: 'Voxnode', span: 2, gs: true, tip: `${VOX_MED}. Attente dans leur file après l'attente imposée, à 10 s près` }, { label: 'Total', span: 2, gs: true, tip: 'Somme des deux plateformes' }] }
    const withPart = (rows) => ({ ...flat('', PF3P.cols, rows), groups: PF3P.groups })
    const parts = [{ h: "Décrochés selon l'attente d'un agent", t: withPart(byAgent) }]
    if (byTotal) parts.push({ h: "Décrochés selon l'attente totale", t: withPart(byTotal) })
    if (waits.length) parts.push({ h: 'Attentes', t: flat('', PF3.slice(0, 2), waits) })
    parts.push({ h: 'Perdus en attendant un agent', t: flat('', PF3, lost) })
    parts.push({ h: 'Autres non décrochés', t: flat('', PF3, others) })
    if (lostWait.length) parts.push({ h: 'Temps avant de raccrocher', t: flat('', PF3.slice(0, 2), lostWait) })
    if (hang?.rows.length > 1) parts.push({ h: 'Non décrochés selon le temps avant de raccrocher', t: hang })
    return { title: 'Détail des appels', sub: `${when} · aux heures d'ouverture${upTo(v.until)}`, parts: uniform(parts) }
})
// Exemples d'appels laissés en file chez Voxnode alors que des agents étaient libres (un jour)
const ex = reactive({ date: '', list: null, error: false })
// La liste de Voxnode a-t-elle été relevée ce jour-là ? (listDays du classement du jour) ; appels que l'absence de liste n'a pas permis de classer (O4)
const exDay = computed(() => qcObj(V.value?.cur.days?.find((x) => x.date === ex.date)?.voxnode))
const exListRead = computed(() => { const ld = exDay.value?.listDays; return ld == null ? null : ld > 0 })
const exUnmeasured = computed(() => exDay.value?.not_measured?.calls ?? 0)
// Semaine, 4 semaines : le dernier jour ouvert de la période
const exDateOf = (v) => (v.kind === 'day' ? v.date : [...v.cur.days].reverse().find((d) => !d.closed)?.date ?? v.cur.to)
const lostTxt = (n) => (n ? `dont ${nf(n)} perdu${n > 1 ? 's' : ''}` : 'aucun perdu')
async function openExamples() {
    const date = exDateOf(V.value)
    openDlg('examples')
    if (ex.date === date && ex.list) return
    Object.assign(ex, { date, list: null, error: false })
    try {
        const res = await fetch(`/data/pilotage/voxnode-examples?date=${date}`, { headers: { Accept: 'application/json' } })
        const r = res.ok ? await res.json().catch(() => null) : null
        if (!r?.ok) throw new Error('examples')
        ex.list = r.data.examples ?? []
    } catch (e) {
        ex.error = true
    }
}
const exGroups = computed(() => {
    const g = new Map()
    for (const x of ex.list ?? []) {
        const [h, m] = x.enteredAt.split(':').map(Number)
        const slot = `${pad(h)}:${m < 30 ? '00' : '30'}`
        if (!g.has(slot)) g.set(slot, [])
        g.get(slot).push(x)
    }
    return [...g.entries()].sort((a, b) => a[0].localeCompare(b[0])).map(([slot, list]) => ({ slot, list, lost: list.filter((x) => x.lost).length }))
})
// Copier tout : « Copié » ou « Copie impossible » 1,5 s, comme CopyButton (chaque demi-heure) (D2, finition 1)
const copyAll = ref('')
let copyTimer = null
const idsOf = (list) => list.map((x) => x.voxnodeId).join('\n')
async function copyAllIds() {
    try { await navigator.clipboard.writeText(idsOf(ex.list)); copyAll.value = 'ok' } catch { copyAll.value = 'ko' }
    clearTimeout(copyTimer)
    copyTimer = setTimeout(() => (copyAll.value = ''), 1500)
}
// Sonneries non décrochées, agent par agent (ringsByAgent, sur la période)
const ringAgents = computed(() => V.value?.cur.ringsByAgent?.agents ?? null)
const ringsDlg = computed(() => {
    if (!dlg.open || dlg.kind !== 'rings' || !ringAgents.value) return null
    const team = dlg.key
    const list = ringAgents.value.filter((a) => team === 'all' || a.team === team).map((a) => ({ ...a, n: (a.complete ?? 0) + (a.refused ?? 0) })).sort((a, b) => b.n - a.n || b.complete - a.complete)
    const name = team === 'all' ? 'toutes les équipes' : teams.value.find((t) => t.id === team)?.name ?? team
    const s = (k) => list.reduce((a, x) => a + (x[k] ?? 0), 0)
    // D10, tour 7 : « Toutes » en colonne, « Total » réservé à la rangée
    const cols = [{ label: 'Toutes', tip: 'Complètes + refusées ; tri du plus au moins sonné' }, { label: 'Complètes', tip: COMPLETE_TIP }, { label: 'Refusées', tip: REFUSED_TIP }]
    const rows = [{ label: 'Total', strong: true, cls: 'r-total', cells: [plain(nf(s('n'))), plain(nf(s('complete'))), plain(nf(s('refused')))] },
        ...list.map((a) => ({ label: agentFull(a.agent) ?? a.agent, ltip: teams.value.find((t) => t.id === a.team)?.name ?? a.team, cells: [plain(nf(a.n)), plain(nf(a.complete)), plain(nf(a.refused))] }))]
    const d = V.value.cur.ringsByAgent.days
    return { title: 'Sonneries non décrochées', sub: `${cap(name)} · notre serveur · ${periodName(V.value)}${V.value.kind !== 'day' && d ? ` · sur ${jours(d)}` : ''}`, t: flat('Agent', cols, rows, '220px', '120px') }
})
const dlgTitle = computed(() => (dlg.kind === 'examples' ? 'Appels non distribués chez Voxnode' : (slotDlg.value ?? cellDlg.value ?? callsDlg.value ?? ringsDlg.value ?? rjDlg.value ?? rjmDlg.value)?.title ?? ''))
const dlgSub = computed(() => {
    if (dlg.kind === 'examples') {
        const nm = exUnmeasured.value ? ` · liste de Voxnode non relevée pour ${nf(exUnmeasured.value)} appel${exUnmeasured.value > 1 ? 's' : ''} mis en file` : ''
        if (!ex.list?.length) return longDate(ex.date || today.value)
        const n = ex.list.length
        return `${longDate(ex.date)} · ${nf(n)} appel${n > 1 ? 's' : ''} resté${n > 1 ? 's' : ''} en file avec des agents libres, ${lostTxt(ex.list.filter((x) => x.lost).length)}${nm}`
    }
    return (slotDlg.value ?? cellDlg.value ?? callsDlg.value ?? ringsDlg.value ?? rjDlg.value ?? rjmDlg.value)?.sub ?? ''
})
// O4 : jamais « aucun » quand la liste de Voxnode manque pour une partie des appels du jour
const exEmpty = computed(() => (exUnmeasured.value ? `Liste de Voxnode non relevée pour ${nf(exUnmeasured.value)} appel${exUnmeasured.value > 1 ? 's' : ''} mis en file le ${longDate(ex.date)}.` : !exDay.value || exListRead.value === false ? 'Liste de Voxnode non relevée ce jour-là.' : `Aucun appel laissé en file avec des agents libres le ${longDate(ex.date)}.`))

// ─── En-tête ────────────────────────────────────────────────────────────────
const periodSeg = computed({ get: () => f.period, set: setPeriod })
// Réessayer : les chiffres, et les rejetés s'ils sont en erreur (N2, tour 7)
const retry = () => { load(); if (RJ.error) loadRejected(true) }
// Squelette du premier chargement : les blocs de la vue et leurs rangées
// Géométrie du tableau réel (N5, finition 2) : [titre, rangées, hauteur d'une rangée, hauteur de l'en-tête], mesurée à 1 440 px
// (comparés : 54 px, grilles : 38 px ; en-têtes à groupes : 82 px), pour que rien ne bouge à l'arrivée des chiffres
// Aujourd'hui : autant de demi-heures que d'écoulées depuis 08:00 jusqu'à la coupure (maintenant − 30 min, heure de Paris), une au
// moins : pas 24 rangées qui disparaissent à l'arrivée des chiffres le matin (N5, finition 3)
const slotsSoFar = () => {
    const [h, m] = new Date().toLocaleTimeString('fr-FR', { timeZone: 'Europe/Paris', hour: '2-digit', minute: '2-digit' }).split(':').map(Number)
    return Math.min(24, Math.max(1, Math.floor((h * 60 + m - 30 - 480) / 30)))
}
const skeleton = computed(() => [['Le service', 3, 54, 82], ...(f.period === 'day' ? [['Demi-heure par demi-heure', f.date >= today.value ? slotsSoFar() : 24, 38, 90]] : [[f.period === 'week' ? 'Jour par jour' : 'Semaine par semaine', f.period === 'week' ? 6 : 4, 54, 82], [f.period === 'week' ? 'Demi-heure par demi-heure' : 'Semaine type', 24, 38, 48]]), ['Appels mis en file', 9, 54, 74], ['Équipes', 4, 54, 82]])

// ─── Fenêtre dans l'adresse (« Copier le lien ») ──────────────────────────────
// ?fenetre=<sorte>[:<clé>] : calls, slot:10:30, cell:<mesure>|<créneau>, rings:<équipe>, rj:<numéro|all|nums>, examples.
// Le mois des rejetés a déjà le sien (rj_month). Rouverte une fois les chiffres chargés (les fenêtres les lisent).
const urlDlg = useUrlParam('fenetre', () => (dlg.open && dlg.kind !== 'rjm' ? (dlg.key ? `${dlg.kind}:${dlg.key}` : dlg.kind) : null))
if (urlDlg) {
    const i = urlDlg.indexOf(':')
    const [kind, key] = i < 0 ? [urlDlg, ''] : [urlDlg.slice(0, i), urlDlg.slice(i + 1)]
    let done = false
    watch(V, (v) => {
        if (!v || done) return
        done = true
        if (kind === 'rj') openRj(key)
        else if (kind === 'examples') openExamples()
        else if (['calls', 'slot', 'cell', 'rings'].includes(kind)) openDlg(kind, key)
    }, { immediate: true })
}

// ─── États pour ui:check et ui:shots (hors production) ──────────────────────
// window.__uiStates : les états que la vue affichée peut montrer ; window.__uiSetState(nom) : promesse résolue une fois l'état affiché
if (import.meta.env.DEV) {
    const later = (ms) => new Promise((r) => setTimeout(r, ms))
    // Un filtre changé recharge après 300 ms (useFilters) : on attend la fin des chargements
    const settle = async () => { await later(400); for (let i = 0; i < 300 && (R.loading || RJ.loading || AG.loading || RM.loading); i++) await later(100); await nextTick() }
    const lamia = () => (teams.value.find((t) => /lamia/i.test(t.name)) ?? teams.value[0])?.id
    const SET = {
        chargement: () => { seq++; Object.assign(R, { cur: null, prev: null, error: false, loading: true }) },
        erreur: () => { seq++; Object.assign(R, { cur: null, prev: null, error: true, loading: false }) },
        actualisation: () => { R.loading = true },
        'erreur-actualisation': () => { R.error = true },
        'valeur-comparee': () => { cmp.b1 = 'prev' },
        voxnode: async () => { f.pf = 'voxnode'; await settle() },
        'equipe-lamia': () => { if (V.value?.kind === 'day') b2Team.value = lamia(); else { gridM.value = 'present'; gridTeam.value = lamia() } },
        'menu-mesures': () => { menuOpen.value = true },
        'tout-le-centre': () => { gridM.value = 'shortHigh'; gridPf.value = 'both' },
        'rejetes-chargement': () => { RJ.data = null; RJ.loading = true },
        'equipes-par-jour': async () => { tmView.value = 'days'; await settle() },
        'equipes-par-jour-lamia': async () => { tmView.value = 'days'; tmTeam.value = lamia(); await settle() },
        'equipes-par-jour-chargement': () => { tmView.value = 'days'; tmTeam.value = lamia(); AG.data = null; AG.loading = true },
        'rejetes-jours': async () => { f.rj = 'jours'; await settle() },
        'rejetes-mois': async () => { f.rj = 'mois'; await settle() },
        'rejetes-mois-chargement': () => { f.rj = 'mois'; RM.data = null; RM.loading = true },
        'rejetes-mois-erreur': () => { f.rj = 'mois'; Object.assign(RM, { data: null, loading: false, error: true }) },
        'rejetes-mois-fenetre': async () => { f.rj = 'mois'; await settle(); const m = RM.data?.months.filter((x) => x.cur.total).pop()?.month ?? RM.data?.months.at(-1)?.month; await openRjMonth(m) },
        'rejetes-filtre': async () => { const s0 = rjOptions.sources[0]?.value; if (s0 != null) f.source_id = [s0]; await settle() },
        'rejetes-erreur': () => { Object.assign(RJ, { error: true, data: null, loading: false }) },
        // Rejets de la nuit : aucune ; nuit en cours (aujourd'hui avant 08:00, coupée à 06:30 comme par le serveur)
        'nuit-vide': async () => { await settle(); const n = RJ.data.night; const z = (t) => Object.fromEntries(Object.keys(t).map((k) => [k, 0])); RJ.data = { ...RJ.data, night: { ...n, cur: { ...n.cur, total: z(n.cur.total), days: n.cur.days.map((x) => ({ ...z(x), date: x.date })) } } } },
        'nuit-en-cours': async () => { await settle(); const n = RJ.data.night; RJ.data = { ...RJ.data, night: { ...n, cur: { ...n.cur, end: `${n.cur.to} 06:30` } } } },
        ...Object.fromEntries(Object.keys(M_BY).map((k) => [`mesure-${k}`, () => { gridM.value = k }])),
        // Fenêtres ouvertes dont la liste n'a pas pu être lue, ou est vide
        'fenetre-numero-erreur': async () => { await settle(); await openRj(String(RJ.data.cur.numbers[0].key)); Object.assign(rjCalls, { list: null, error: true }) },
        'fenetre-exemples-erreur': async () => { await openExamples(); Object.assign(ex, { list: null, error: true }) },
        'fenetre-exemples-vide': async () => { await openExamples(); Object.assign(ex, { list: [], error: false }) },
    }
    const names = computed(() => {
        const v = V.value
        const out = ['chargement', 'erreur']
        if (!v) return out
        if (!v.closed && !v.notYet) out.push('actualisation', 'erreur-actualisation', 'valeur-comparee')
        if (blockRj.value) out.push('rejetes-chargement', 'rejetes-erreur', 'rejetes-mois', 'rejetes-mois-chargement', 'rejetes-mois-erreur', 'rejetes-mois-fenetre', 'rejetes-filtre')
        if (blockRj.value && v.kind !== 'day') out.push('rejetes-jours')
        if (blockNight.value?.t) out.push('nuit-vide', 'nuit-en-cours')
        if (block4.value && v.kind !== 'day') out.push('equipes-par-jour', ...(teams.value.length ? ['equipes-par-jour-lamia', 'equipes-par-jour-chargement'] : []))
        if (block2.value || blockDays.value || block3grid.value) out.push('voxnode')
        if (teams.value.length && (block2.value?.t || block3grid.value)) out.push('equipe-lamia')
        if (block3grid.value) out.push('menu-mesures', 'tout-le-centre')
        if (blockRj.value?.t) out.push('fenetre-numero-erreur')
        if (block3.value?.ex) out.push('fenetre-exemples-erreur', 'fenetre-exemples-vide')
        // Chaque mesure de la Semaine type (vue 4 semaines)
        if (v.kind === 'weeks' && block3grid.value) out.push(...Object.keys(M_BY).map((k) => `mesure-${k}`))
        return out
    })
    watch(names, (n) => { window.__uiStates = n }, { immediate: true })
    window.__uiSetState = async (name) => {
        if (!SET[name]) throw new Error(`état inconnu : ${name}`)
        await SET[name]()
        await nextTick()
    }
    onBeforeUnmount(() => { delete window.__uiStates; delete window.__uiSetState })
}
</script>

<template>
    <Head title="Service" />
    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <h1 class="ui-h1">Service</h1>
                <div class="ui-seg" role="group" aria-label="Période">
                    <button v-for="[k, l] in [['day', 'Jour'], ['week', 'Semaine'], ['weeks', '4 semaines']]" :key="k" type="button" :class="periodSeg === k && 'on'" @click="periodSeg = k">{{ l }}</button>
                </div>
                <DayStepper v-if="f.period === 'day'" v-model="f.date" :max="today" />
                <WeekStepper v-else-if="f.period === 'week'" v-model="f.week" :max="thisWeek" />
                <WeekStepper v-else v-model="f.end" :span="4" :max="lastDoneWeek" />
                <!-- Règle toute la page (N11) : sous chaque valeur, l'écart ou la valeur comparée -->
                <!-- N11 : pas de bascule quand aucun bloc n'a de comparaison (jour fermé, pas encore ouvert) -->
                <!-- D4, tour 7 : ni en erreur sans chiffres -->
                <!-- N6, finition 2 : en erreur sans chiffres, la bascule reste en place, désactivée (l'en-tête ne change pas d'un état à l'autre) -->
                <!-- Les rejetés (notre base) gardent leur comparaison quand l'API ne répond pas ou un jour fermé -->
                <div v-if="V && (V.closed || V.notYet) ? !!blockRj?.t : true" class="ui-seg" role="group" aria-label="Sous chaque valeur">
                    <button type="button" :class="cmp.b1 === 'delta' && 'on'" :disabled="!V && R.error && !blockRj?.t" @click="cmp.b1 = 'delta'">Écart</button>
                    <button type="button" :class="cmp.b1 === 'prev' && 'on'" :disabled="!V && R.error && !blockRj?.t" @click="cmp.b1 = 'prev'">Valeur comparée</button>
                </div>
                <!-- D3, tour 7 : actualisation impossible, chiffres gardés : dans l'en-tête, avec leur heure, sans décaler la page -->
                <div class="ui-head-aside">
                    <template v-if="R.error && V"><span class="ui-fresh err">Non actualisé depuis {{ atTxt }}</span><button type="button" class="ui-btn" :disabled="R.loading" @click="retry">Réessayer</button></template>
                    <span v-else-if="V?.today && R.at && !V.notYet" class="ui-fresh">{{ fresh }}</span>
                </div>
            </div>

            <Notice v-if="R.error && !V" tone="error" text="Impossible de charger les chiffres du service." action="Réessayer" :busy="R.loading" :closable="false" @act="retry" />

            <!-- Premier chargement : les blocs et leurs lignes, comme le Dashboard -->
            <!-- Tous les blocs de la vue, dans leur ordre (D5, tour 7) -->
            <template v-if="!V && !R.error">
                <section v-for="[h, n, rh, hh] in skeleton" :key="h" class="ui-block">
                    <div class="ui-sec"><h2 class="ui-h2">{{ h }}</h2></div>
                    <div class="ui-card"><table class="ui-table sk"><thead><tr :style="{ height: `${hh}px` }"><th /></tr></thead><tbody><tr v-for="i in n" :key="i" :style="{ height: `${rh}px` }"><td><div class="ui-sk" /></td></tr></tbody></table></div>
                </section>
            </template>

            <template v-if="V">
                <!-- ═══ Le service ═══ -->
                <section class="ui-block" :class="R.loading && 'ui-dim'">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Le service</h2>
                        <span v-if="block1" class="ui-sec-sub">{{ subVs }}</span>
                        <!-- D9 : pas de détail quand il n'y a aucun appel -->
                        <div v-if="block1 && V.cur.fate?.all?.calls" class="ui-sec-tools">
                            <button type="button" class="ui-more" data-shot="calls" @click="openDlg('calls')">Détail des appels<ChevronRight :size="14" :stroke-width="2" /></button>
                        </div>
                    </div>
                    <p v-if="V.closed" class="ui-note">Service fermé ce jour-là : {{ nf(V.cur.days[0]?.outsideHours ?? V.cur.fate.outsideHours.calls) }} appels hors heures d'ouverture.</p>
                    <!-- N7, finition 1 : le bilan de la veille à un clic (même effet que la flèche ‹) -->
                    <p v-else-if="V.notYet" class="ui-note">{{ V.kind === 'day' ? `Service pas encore ouvert${V.opens ? ` : ouverture à ${V.opens}` : ''}.` : 'Aucune demi-heure commencée sur cette période.' }}<button v-if="V.kind === 'day'" type="button" class="ui-more prev-day" @click="f.date = addDays(V.date, -1)">{{ V.today ? cap(NB(longDate(addDays(V.date, -1)))) : 'Jour précédent' }}<ChevronRight :size="14" :stroke-width="2" /></button></p>
                    <p v-else-if="block1.none" class="ui-note">{{ block1.none }}</p>
                    <div v-else class="ui-card"><ModelTable :t="block1.t" /></div>
                </section>

                <!-- ═══ Demi-heure par demi-heure (Jour) ═══ -->
                <section v-if="block2" class="ui-block" :class="R.loading && 'ui-dim'">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Demi-heure par demi-heure</h2>
                        <span class="ui-sec-sub">{{ block2.sub }}</span>
                        <div class="ui-sec-tools">
                            <div class="ui-seg" role="group" aria-label="Plateforme">
                                <button v-for="[k, l] in [['server', 'Notre serveur'], ['voxnode', 'Voxnode']]" :key="k" type="button" :class="f.pf === k && 'on'" @click="f.pf = k">{{ l }}</button>
                            </div>
                            <div v-if="block2.t" class="ui-seg" role="group" aria-label="Équipe (feuille de présence)" title="Filtre seulement le groupe Agents présents">
                                <button v-for="[k, l] in [['all', 'Toutes les équipes'], ...teams.map((t) => [t.id, t.name])]" :key="k" type="button" :class="b2Team === k && 'on'" @click="b2Team = k">{{ l }}</button>
                            </div>
                        </div>
                    </div>
                    <div v-if="block2.t" class="ui-card" data-shot="slot" data-shot-click="tr.r-link >> nth=12"><ModelTable :t="block2.t" @row="(s) => openDlg('slot', s)" /></div>
                    <p v-else class="ui-note">{{ block2.none }}</p>
                    <p v-if="block2.outNote" class="ui-note">{{ block2.outNote }}</p>
                    <div v-if="block2.legends.length" class="ui-legends">
                        <div v-for="m in block2.legends" :key="m" class="ui-legend"><span>{{ m }} :</span><span><i class="ui-ramp-0" />0</span><span v-for="(l, i) in block2.legend" :key="i"><i :class="`ui-ramp-${i + 1}`" />{{ l }}</span></div>
                    </div>
                </section>

                <!-- ═══ Jour par jour / Semaine par semaine ═══ -->
                <section v-if="blockDays" class="ui-block" :class="R.loading && 'ui-dim'">
                    <div class="ui-sec">
                        <h2 class="ui-h2">{{ blockDays.title }}</h2>
                        <span class="ui-sec-sub">{{ blockDays.sub }}</span>
                        <div class="ui-sec-tools">
                            <div class="ui-seg" role="group" aria-label="Plateforme">
                                <button v-for="[k, l] in [['server', 'Notre serveur'], ['voxnode', 'Voxnode']]" :key="k" type="button" :class="f.pf === k && 'on'" @click="f.pf = k">{{ l }}</button>
                            </div>
                        </div>
                    </div>
                    <div class="ui-card"><ModelTable :t="blockDays.t" @row="goRow" /></div>
                    <p v-if="blockDays.note" class="ui-note">{{ blockDays.note }}</p>
                </section>

                <!-- ═══ Grille : demi-heure par demi-heure sur la semaine, ou semaine type ═══ -->
                <!-- La carte suit ses colonnes (fit) : le bloc prend sa largeur, les outils restent au-dessus de ce qu'ils règlent (D3, finition 3) -->
                <section v-if="block3grid" class="ui-block" :class="[R.loading && 'ui-dim', block3grid.t && 'fitb']">
                    <div class="ui-sec">
                        <h2 class="ui-h2">{{ block3grid.title }}</h2>
                        <span class="ui-sec-sub" :title="block3grid.subTip">{{ block3grid.sub }}</span>
                        <div class="ui-sec-tools">
                            <div v-if="curM.scope === 'team'" class="ui-seg" role="group" aria-label="Équipe">
                                <button v-for="[k, l] in [['all', 'Toutes les équipes'], ...teams.map((t) => [t.id, t.name])]" :key="k" type="button" :class="gridTeam === k && 'on'" @click="gridTeam = k">{{ l }}</button>
                            </div>
                            <div v-else class="ui-seg" role="group" aria-label="Plateforme">
                                <button v-for="[k, l] in [['server', 'Notre serveur'], ['voxnode', 'Voxnode']]" :key="k" type="button" :class="gridSel === k && 'on'" @click="curM.scope === 'pf' ? (f.pf = k) : ((gridPf = null), (f.pf = k))">{{ l }}</button>
                                <button v-if="curM.scope === 'pfAll'" type="button" :class="gridSel === 'both' && 'on'" title="Les deux plateformes ensemble, minute par minute : pas la somme de leurs chiffres" @click="gridPf = 'both'">Tout le centre</button>
                            </div>
                            <div class="mm">
                                <button type="button" class="ui-btn" :aria-expanded="menuOpen" @click="menuOpen = !menuOpen">{{ curM.label }}<ChevronDown :size="14" :stroke-width="2" /></button>
                                <div v-if="menuOpen" class="ui-pop menu right">
                                    <div class="ui-pop-l">
                                        <template v-for="s in MEASURES" :key="s.sec">
                                            <div class="ui-pop-sec">{{ s.sec }}</div>
                                            <button v-for="it in s.items" :key="it.k" type="button" class="ui-opt" :class="it.k === gridM && 'sel'" :title="it.menu ? it.label : undefined" @click="gridM = it.k; menuOpen = false"><span>{{ typeof it.menu === 'function' ? it.menu(f.pf) : it.menu ?? it.label }}</span></button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div v-if="block3grid.t" class="ui-card fit" data-shot="cell" data-shot-click="td.c[class*=ui-ramp-] >> nth=0"><ModelTable :t="block3grid.t" @cell="(k) => openDlg('cell', k)" /></div>
                    <p v-else class="ui-note">{{ block3grid.none }}</p>
                    <div v-if="block3grid.legend" class="ui-legend"><span>{{ curM.label }} :</span><span><i class="ui-ramp-0" />0</span><span v-for="(l, i) in block3grid.legend" :key="i"><i :class="`ui-ramp-${i + 1}`" />{{ l }}</span></div>
                </section>

                <!-- ═══ Appels mis en file ═══ -->
                <section v-if="block3" class="ui-block" :class="R.loading && 'ui-dim'">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Appels mis en file</h2>
                        <span class="ui-sec-sub">{{ block3.sub }}</span>
                        <div v-if="block3.ex" class="ui-sec-tools"><button type="button" class="ui-more" data-shot="ex" @click="openExamples">{{ block3.exTxt }}<ChevronRight :size="14" :stroke-width="2" /></button></div>
                    </div>
                    <div v-if="block3.t" class="ui-card"><ModelTable :t="block3.t" /></div>
                    <p v-else class="ui-note">{{ block3.none }}</p>
                </section>

                <!-- ═══ Équipes ═══ -->
                <section v-if="block4" class="ui-block" :class="(R.loading || (blockTmDays && AG.loading)) && 'ui-dim'">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Équipes</h2>
                        <span class="ui-sec-sub">{{ blockTmDays?.sub ?? block4.sub }}</span>
                        <!-- Plusieurs jours : les équipes sur la période, ou les agents jour par jour (toutes les équipes ou une) -->
                        <div v-if="V.kind !== 'day'" class="ui-sec-tools">
                            <div v-if="tmView === 'days'" class="ui-seg" role="group" aria-label="Équipe">
                                <button v-for="[k, l] in [['all', 'Toutes les équipes'], ...teams.map((t) => [t.id, t.name])]" :key="k" type="button" :class="tmTeam === k && 'on'" @click="tmTeam = k">{{ l }}</button>
                            </div>
                            <div class="ui-seg" role="group" aria-label="Vue">
                                <button v-for="[k, l] in [['teams', 'Par équipe'], ['days', 'Par jour']]" :key="k" type="button" :class="tmView === k && 'on'" @click="tmView = k">{{ l }}</button>
                            </div>
                        </div>
                    </div>
                    <template v-if="blockTmDays">
                        <Notice v-if="blockTmDays.error" tone="error" text="Impossible de charger les agents de cette équipe." action="Réessayer" :busy="AG.loading" :closable="false" @act="loadAgents(true)" />
                        <div v-else-if="!blockTmDays.t" class="ui-card"><table class="ui-table sk"><thead><tr style="height: 48px"><th /></tr></thead><tbody><tr v-for="n in 7" :key="n" style="height: 54px"><td><div class="ui-sk" /></td></tr></tbody></table></div>
                        <div v-else class="ui-card"><ModelTable :t="blockTmDays.t" @row="goRow" /></div>
                    </template>
                    <div v-else class="ui-card" :data-shot="block4.t.rows.some((r) => r.link) ? 'rings' : null" data-shot-click="tr.r-link >> nth=-1"><ModelTable :t="block4.t" @row="(k) => openDlg('rings', k.slice(6))" /></div>
                </section>
            </template>

            <!-- ═══ Appels rejetés ═══ -->
            <!-- Captures : fenêtres marquées seulement quand il y a une ligne à ouvrir -->
            <section v-if="blockRj" class="ui-block" :class="RJ.loading && RJ.data && 'ui-dim'" :data-shot="rjView === 'nums' && blockRj.t ? 'rjall' : null" data-shot-click="tr.r-total">
                <div class="ui-sec">
                    <h2 class="ui-h2">Appels rejetés</h2>
                    <span class="ui-sec-sub">{{ rjView === 'mois' ? blockRjMonths?.sub ?? 'sur un numéro inactif, de 08:00 à 20:00 · 12 mois civils' : rjView === 'jours' && blockRjDays?.t ? blockRjDays.sub : blockRj.sub }}</span>
                    <div class="ui-sec-tools">
                        <button v-if="rjView === 'nums' && blockRj.more && !RJ.error" type="button" class="ui-more" data-shot="rjnums" @click="openRj('nums')">Les {{ nf(blockRj.more) }} numéros<ChevronRight :size="14" :stroke-width="2" /></button>
                        <div class="ui-seg" role="group" aria-label="Vue des rejetés">
                            <button v-for="[k, l] in RJ_VIEWS" :key="k" type="button" :class="rjView === k && 'on'" @click="f.rj = k">{{ l }}</button>
                        </div>
                    </div>
                </div>
                <FilterPills class="rj-pills" :filters="f" :fields="RJ_FIELDS" :options="rjOptions" :duration="false" />
                <!-- Mois par mois : 12 mois civils, chacun mène à ses jours (fenêtre) -->
                <template v-if="rjView === 'mois'">
                    <Notice v-if="RM.error" tone="error" text="Impossible de charger les rejetés des 12 derniers mois." action="Réessayer" :busy="RM.loading" :closable="false" @act="loadMonths(true)" />
                    <div v-else-if="!blockRjMonths" class="ui-card"><table class="ui-table sk"><thead><tr style="height: 82px"><th /></tr></thead><tbody><tr v-for="n in 13" :key="n" style="height: 54px"><td><div class="ui-sk" /></td></tr></tbody></table></div>
                    <div v-else class="ui-card" :class="RM.loading && 'ui-dim'" data-shot="rjmonth" data-shot-click="tr.r-link >> nth=-3"><ModelTable :t="blockRjMonths.t" @row="(k) => openRjMonth(k.slice(4))" /></div>
                </template>
                <Notice v-else-if="RJ.error" tone="error" text="Impossible de charger les appels rejetés." action="Réessayer" :busy="RJ.loading" :closable="false" @act="loadRejected(true)" />
                <div v-else-if="!RJ.data" class="ui-card"><table class="ui-table sk"><thead><tr style="height: 82px"><th /></tr></thead><tbody><tr v-for="n in 4" :key="n" style="height: 54px"><td><div class="ui-sk" /></td></tr></tbody></table></div>
                <p v-else-if="!blockRj.t" class="ui-note">{{ blockRj.none }}</p>
                <div v-else-if="rjView === 'jours' && blockRjDays" class="ui-card"><ModelTable :t="blockRjDays.t" @row="goRow" /></div>
                <div v-else class="ui-card" data-shot="rjnum" data-shot-click="tr.r-link >> nth=1"><ModelTable :t="blockRj.t" @row="(k) => openRj(k.slice(3))" /></div>
            </section>

            <!-- ═══ Rejets de la nuit (20:00 → 08:00) ═══ -->
            <section v-if="blockNight" class="ui-block" :class="RJ.loading && RJ.data && 'ui-dim'">
                <div class="ui-sec">
                    <h2 class="ui-h2">Rejets de la nuit</h2>
                    <span class="ui-sec-sub">{{ blockNight.sub }}</span>
                </div>
                <div v-if="!RJ.data" class="ui-card"><table class="ui-table sk"><thead><tr style="height: 82px"><th /></tr></thead><tbody><tr v-for="n in (RV.kind === 'day' ? 1 : 7)" :key="n" style="height: 54px"><td><div class="ui-sk" /></td></tr></tbody></table></div>
                <p v-else-if="!blockNight.t" class="ui-note">{{ blockNight.none }}</p>
                <div v-else class="ui-card"><ModelTable :t="blockNight.t" @row="goRow" /></div>
            </section>
        </div>

        <!-- ═══ Fenêtres ═══ -->
        <DetailDialog v-model:open="dlg.open" link :title="dlgTitle" :sub="dlgSub" :fit="dlg.kind !== 'examples'" :wide="(dlg.kind === 'rj' && dlg.key === 'nums') || dlg.kind === 'rjm'">
            <template v-if="dlg.kind === 'examples' && ex.list?.length" #actions>
                <button type="button" class="ui-btn" title="Copie tous les identifiants, un par ligne" @click="copyAllIds">{{ copyAll === 'ok' ? 'Copié' : copyAll === 'ko' ? 'Copie impossible' : `Copier tout (${nf(ex.list.length)})` }}</button>
            </template>
            <!-- Total d'un jour : les deux tableaux côte à côte, la liste des appels sur leur largeur (N6, D3) -->
            <div v-if="rjDlg" :class="rjDlg.cols ? 'ui-dlg-cols' : 'ui-dlg-flat'">
                <div v-if="rjDlg.t"><div class="ui-tbox"><ModelTable :t="rjDlg.t" @row="(k) => openRj(k.slice(3))" /></div></div>
                <!-- Total : « Depuis la fin de l'assignation » à gauche ; « Appelant » et, sur plusieurs jours, « Jour par jour » à droite (D7, N8) -->
                <template v-if="rjDlg.cols">
                    <div v-for="side in [rjDlg.parts.filter((p) => !p.r), rjDlg.parts.filter((p) => p.r)]" :key="side[0]?.h" class="rj-side">
                        <div v-for="p in side" :key="p.h"><h4 class="ui-dlg-h4">{{ p.h }}</h4><div class="ui-tbox"><ModelTable :t="p.t" @row="rjRow" /></div></div>
                    </div>
                </template>
                <div v-if="rjDlg.list" class="rj-list" :class="rjDlg.cols && 'wide'">
                    <h4 class="ui-dlg-h4">{{ rjDlg.count > 1 ? `Les ${nf(rjDlg.count)} appels` : "L'appel" }}<a v-if="rjDlg.link" class="ui-more" :href="rjDlg.link">Fiche du numéro<ChevronRight :size="14" :stroke-width="2" /></a></h4>
                    <p v-if="rjCalls.error" class="ui-note ui-neg">Impossible de charger les appels rejetés.</p>
                    <div v-else-if="!rjList" class="ui-sk" />
                    <div v-else class="ui-tbox"><ModelTable :t="rjList" /></div>
                </div>
            </div>
            <div v-else-if="rjmDlg" class="ui-dlg-flat">
                <p v-if="RJM.error" class="ui-note ui-neg">Impossible de charger les appels rejetés de ce mois.</p>
                <div v-else-if="!rjmDlg.t" class="ui-sk rjm-sk" />
                <div v-else class="ui-tbox"><ModelTable :t="rjmDlg.t" @row="rjRow" /></div>
            </div>
            <div v-else-if="ringsDlg" class="ui-dlg-flat"><div><div class="ui-tbox"><ModelTable :t="ringsDlg.t" /></div></div></div>
            <div v-else-if="slotDlg ?? cellDlg" class="ui-dlg-flat">
                <div v-for="(s, i) in (slotDlg ?? cellDlg).parts" :key="i">
                    <h4 class="ui-dlg-h4">{{ s.h }}<span v-if="s.vs" class="ui-sec-sub vs">{{ s.vs }}</span><a v-if="i === 0 && slotDlg?.link" class="ui-more" :href="slotDlg.link" title="Liste des appels non décrochés de la demi-heure, à l'heure d'appel (perdus, et ni décrochés ni perdus)">{{ slotDlg.lost > 1 ? `Les ${nf(slotDlg.lost)} appels non décrochés` : "L'appel non décroché" }}<ChevronRight :size="14" :stroke-width="2" /></a></h4>
                    <div class="ui-tbox"><ModelTable :t="s.t" /></div>
                </div>
            </div>
            <div v-else-if="callsDlg" class="ui-dlg-flat">
                <div v-for="(s, i) in callsDlg.parts" :key="i"><h4 class="ui-dlg-h4">{{ s.h }}</h4><div class="ui-tbox"><ModelTable :t="s.t" /></div></div>
            </div>
            <!-- Même conteneur que les autres fenêtres (D15) -->
            <div v-else-if="dlg.kind === 'examples'" class="ex">
                <p v-if="ex.error" class="ui-note ui-neg">Impossible de charger les exemples.</p>
                <div v-else-if="!ex.list" class="ui-sk" />
                <p v-else-if="!ex.list.length" class="ui-note">{{ exEmpty }}</p>
                <div v-else class="ui-dlg-flat">
                    <div class="ui-tbox">
                        <table class="ui-table dense">
                            <thead>
                                <tr>
                                    <th class="l">Entrée en file</th><th>Attente</th><th class="l">Issue</th>
                                    <th class="gs" title="Agents libres au moment du relevé : libres selon nos téléphones et sans appel selon la liste de Voxnode">Agents libres</th>
                                    <th title="Clients dans la file de Voxnode, au relevé">Clients en file</th><th title="Heure du relevé de la liste de Voxnode">Relevé à</th><th class="l gs">Identifiant d'appel Voxnode</th>
                                </tr>
                            </thead>
                            <tbody v-for="g in exGroups" :key="g.slot">
                                <!-- Rangée de groupe du thème (ui-grp-row, comme ModelTable) ; copie par CopyButton du kit (D2, D9, finition 1) -->
                                <tr class="r-plain">
                                    <!-- La copie suit le texte qu'elle copie (N11, finition 2) -->
                                    <td class="l ui-grp-row" colspan="7">{{ g.slot }} – {{ slotEnd(g.slot) }} · {{ nf(g.list.length) }} appel{{ g.list.length > 1 ? 's' : '' }}, {{ lostTxt(g.lost) }}<CopyButton class="grp-cp" :text="idsOf(g.list)" :label="`Copier les ${nf(g.list.length)} identifiants de ${g.slot} – ${slotEnd(g.slot)}`" /></td>
                                </tr>
                                <tr v-for="x in g.list" :key="x.voxnodeId" class="r-plain">
                                    <td class="l">{{ x.enteredAt }}</td><td>{{ w10(x.waitSec) }}</td><td class="l">{{ x.lost ? 'Perdu' : 'Décroché' }}</td>
                                    <td class="gs" :class="!x.freeAgents && 'zero'">{{ nf(x.freeAgents) }}</td><td :class="!x.queued && 'zero'">{{ nf(x.queued) }}</td><td>{{ x.seenAt }}</td><td class="l gs ui-mono">{{ x.voxnodeId }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </DetailDialog>
    </AppLayout>
</template>

<style scoped>
.ui-more { cursor: pointer; white-space: nowrap; }
.mm { position: relative; }
/* Bloc dont la carte suit ses colonnes : en-tête (titre, sous-titre, outils) à la largeur de la carte, outils à sa droite,
   passés à la ligne si la place manque (D3, finition 3) */
.ui-block.fitb { width: min-content; max-width: 100%; }
.ui-block.fitb > .ui-sec { flex-wrap: wrap; row-gap: 8px; }
.prev-day { margin-left: 10px; vertical-align: baseline; }
/* Comparaison d'une section de fenêtre, à côté de son titre (D8, finition 1) */
.ui-dlg-h4 .vs { font-weight: 400; }
.ui-dlg-h4:has(.vs) { flex-wrap: wrap; row-gap: 2px; }
:deep(.dim-l) { color: var(--tx-2); }
/* Bloc 2 sur portable : largeur de la somme de ses colonnes (D2, finition 2) */
:deep(.ui-table.dense.b2.b2-mid) { min-width: 982px; }
:deep(.ui-table.dense.b2.b2-mid0) { min-width: 0; }
.ex > .ui-note { padding: 18px 20px 24px; }
/* Le tableau remplit le corps de la fenêtre (même marge des deux côtés) ; colonnes à leur largeur, l'identifiant prend le reste (D3, finition 1) */
.ex .ui-dlg-flat { align-items: stretch; }
.ex .ui-dlg-flat .ui-table { width: 100%; }
.ex .ui-table th:not(:last-child), .ex .ui-table td:not(:last-child) { width: 1%; }
.ex .grp-cp { margin: -3px 0 -2px 6px; }
.ex .ui-sk { margin: 20px; height: 240px; }
.rj-list { align-self: stretch; }
/* La liste remplit son cadre : filets d'un bord à l'autre (D2, N2, tour 6) */
.rj-list :deep(.ui-tbox .ui-table) { min-width: 100%; }
.rj-side { display: flex; flex-direction: column; gap: 22px; min-width: 0; }
.rj-list .ui-sk { height: 200px; }
.rjm-sk { height: 420px; margin: 20px; }
/* Grille des rejetés par raison (17 colonnes au plus) : chaque colonne à la largeur de son en-tête ; elle défile en dessous */
.ui-block :deep(.ui-table.rjg), .ui-dlg-flat :deep(.ui-tbox .ui-table.rjg) { width: max-content; min-width: 100%; }
.rj-pills { margin-bottom: 12px; }
/* Téléphone, fenêtres de chiffres (.roll) : libellé sur une ligne dans la colonne figée (55vw au plus), coupé par « … »,
   le libellé entier en infobulle ; les chiffres défilent en largeur sous le fondu (D1, finition 2) */
@media (max-width: 600px) {
    :deep(.ui-tbox .ui-table.roll td.l.nw:first-child), :deep(.ui-tbox .ui-table.roll td.l.nw:first-child .lbl) { max-width: 55vw; overflow: hidden; text-overflow: ellipsis; }
}
/* Téléphone : un libellé sur deux lignes (« Libres seulement sur l'autre plateforme ») = valeur + écart, toutes les rangées à la même hauteur (T17, tour 7) */
@media (max-width: 900px) { :deep(.ui-table.b3 td .d) { min-height: 19px; line-height: 19px; } }
</style>
