<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import { Check, ChevronLeft, ChevronRight, ExternalLink, Pause, Play } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import AudioBar from '@/components/kit/AudioBar.vue'
import BlacklistEnroll from '@/components/calls/BlacklistEnroll.vue'
import DayStepper from '@/components/kit/DayStepper.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FilterPills from '@/components/kit/FilterPills.vue'
import ListTable from '@/components/kit/ListTable.vue'
import Notice from '@/components/kit/Notice.vue'
import ScrollBox from '@/components/kit/ScrollBox.vue'
import SearchField from '@/components/kit/SearchField.vue'
import WeekStepper from '@/components/kit/WeekStepper.vue'
import { isNil } from '@/components/kit/table'
import { useCallPlayer } from '@/composables/useCallPlayer'
import { useFilters } from '@/composables/useFilters'
import { useUrlParam } from '@/composables/useUrlParam'
import { agentFull, agentLabel, durationParts, formatDuration, formatPhone, longDateTime, parisDay } from '@/lib/calls'
import { motifCode, motifLabel } from '@/lib/motifs'

/**
 * Appels à vérifier (plan docs/refonte/a-verifier/plan.md, §7) : quels appels réécouter, et quels agents reviennent.
 *   Cas : chaque cas sur la période, écart de sa part (des décrochés, des mesurés en Audio) avec la période comparée, en points ;
 *   lecture seule, suit Centre et Agent.
 *   Appels / Par agent : la liste de travail (figée à son chargement) ou le classement, en Comportement ou en Audio.
 *   Fenêtre d'un appel (dans l'adresse : call=) : cas et motifs entiers, journée de l'agent, déroulé, appelant.
 *   Lecteur commun en bas (kit/AudioBar.vue). Raccourcis : J / K appel précédent / suivant, espace, ← / →.
 */

// ─── Formats ──────────────────────────────────────────────────────────────────
const nf = (n, dec = 0) => (n == null || Number.isNaN(n) ? '—' : Number(n).toLocaleString('fr-FR', { minimumFractionDigits: dec, maximumFractionDigits: dec }))
const pad = (n) => String(n).padStart(2, '0')
const TZ = 'Europe/Paris'
const WDL = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi']
const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
const MS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const parse = (s) => new Date(`${s}T12:00:00`)
const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const addDays = (s, n) => { const d = parse(s); d.setDate(d.getDate() + n); return ymd(d) }
const dn = (d) => (d === 1 ? '1er' : d)
const longDate = (s) => { const d = parse(s); return `${WDL[d.getDay()]} ${dn(d.getDate())} ${MONTHS[d.getMonth()]}` }
function isoWeek(s) {
    const d = parse(s)
    const t = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()))
    t.setUTCDate(t.getUTCDate() + 4 - (t.getUTCDay() || 7))
    return `${t.getUTCFullYear()}-W${pad(Math.ceil(((t - new Date(Date.UTC(t.getUTCFullYear(), 0, 1))) / 86400000 + 1) / 7))}`
}
// Heure de Paris d'un instant ISO : { y, m, d, wd, hm }
function paris(iso) {
    const p = Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: TZ, year: 'numeric', month: 'numeric', day: 'numeric', weekday: 'short', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' }).formatToParts(new Date(iso)).map((x) => [x.type, x.value]))
    return { y: Number(p.year), m: Number(p.month) - 1, d: Number(p.day), wd: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].indexOf(p.weekday), hm: `${p.hour}:${p.minute}`, s: p.second }
}
// « 12 oct. 14:05 » ; l'année seulement si ce n'est pas l'année en cours (format de Qualité, C7)
const dateTime = (iso, sec = false) => { const p = paris(iso); return `${dn(p.d)} ${MS[p.m]}${p.y !== thisYear.value ? ` ${p.y}` : ''} ${p.hm}${sec ? `:${p.s}` : ''}` }
const sameDay = (a, b) => { const x = paris(a); const y = paris(b); return x.y === y.y && x.m === y.m && x.d === y.d }
const plural = (n, one, many) => `${nf(n)} ${n > 1 ? many : one}`
// Un score d'appel est enregistré à 1 décimale (decimal(2,1)) : affiché tel quel ; les moyennes à 2 décimales (comme Qualité)
const score1 = (v) => (v == null ? '—' : nf(v, 1))
const level = (mos) => (mos < 3.1 ? 'Dégradé' : 'Médiocre')
const ms = (v) => (v == null ? '—' : `${nf(Math.round(v))} ms`)
const pct = (v) => (v == null ? '—' : `${nf(Number(v), 1)} %`)
const CALLED = { 118500: '118 500', '+33118500': '118 500', 11876: '11876', RTBE: 'RTBE' }
const calledLabel = (n) => CALLED[n] ?? 'Support'

// ─── Cas ──────────────────────────────────────────────────────────────────────
// label : libellé entier (fenêtre, filtre) ; one : libellé court d'une rangée de la liste ; short : en-tête de colonne (« \n » :
// coupure voulue) ; against / recall : mots du poste agent (voxnode118, R3)
const NEVER = 'Jamais sur Backup, une marque non transférable ou le 118 500'
const CASES = {
    reported: { label: "Signalé par l'agent", one: 'Signalé', short: 'Signalés', tip: "L'agent a signalé l'appel depuis son poste, avec un motif" },
    hangup: { label: "Raccroché par l'agent", one: 'Raccroché', short: 'Raccrochés', tip: "L'agent a raccroché lui-même, avec un motif" },
    blacklist: { label: 'Liste noire', one: 'Liste noire', short: 'Liste noire', tip: 'Appelant sur liste noire, appel décroché par un agent' },
    against: { label: 'Transféré à la marque au 1er appel (Backup conseillé)', one: 'Transféré au 1er appel', short: 'Transférés\nau 1er appel', tip: `Backup était conseillé (premier appel de ce client pour la marque, ou numéro masqué) et l'agent a transféré quand même. ${NEVER}` },
    recall: { label: 'Rappel sous 48 h transféré à la marque', one: 'Rappel sous 48 h', short: 'Rappels\nsous 48 h', tip: `Le client avait déjà appelé pour cette marque dans les 48 h ; le poste autorise alors le transfert. ${NEVER}` },
    audio: { label: 'Audio', one: 'Audio', short: 'Audio', tip: 'Score audio inférieur à 3,6 sur 4,4 : médiocre de 3,1 à 3,5, dégradé sous 3,1' },
}
const caseTip = (k) => `${CASES[k].label} : ${CASES[k].tip.charAt(0).toLowerCase()}${CASES[k].tip.slice(1)}`
// En-tête coupé là où le libellé le dit (« \n »)
const hl = (s) => String(s).split('\n')
const BEHAVIOUR = ['reported', 'hangup', 'blacklist', 'against', 'recall']
// Motifs du signalement et du raccroché : codes du poste agent traduits avec les libellés du poste (lib/motifs, comme la fiche
// d'appel et l'export) ; un motif tapé par l'agent reste tel quel, le code brut en infobulle
function motif(c, call) {
    if (c.key === 'reported' || c.key === 'hangup') return motifLabel(c.detail) ?? '—'
    if (c.key === 'blacklist') return c.detail?.trim() || '—'
    if (c.key === 'against') return `Vers ${call.brand || '—'}${c.toInternal ? ' · renvoyé au service interne' : ''}`
    if (c.key === 'recall') return `Vers ${call.brand || '—'}`
    if (c.key === 'audio') return `${level(c.mos)} · ${score1(c.mos)}`
    return '—'
}

// ─── Période et filtres (dans l'adresse) ──────────────────────────────────────
const props = defineProps({ today: { type: String, required: true }, centers: { type: Array, default: () => [] }, agentNames: { type: Object, default: () => ({}) } })
// Un agent partout de la même façon : identifiant et prénom (« dedi031 Léontine », table agents, comme Appels et Alertes agents)
const ag = (a) => agentFull(a, props.agentNames)
const today = ref(props.today)
const thisYear = computed(() => Number(today.value.slice(0, 4)))
const thisWeek = computed(() => isoWeek(today.value))
const lastDoneWeek = computed(() => isoWeek(addDays(today.value, -((parse(today.value).getDay() + 6) % 7) - 1)))
const { filters: f } = useFilters({
    period: 'day', date: props.today, week: isoWeek(props.today), end: lastDoneWeek.value,
    view: 'behaviour', tab: 'calls', case: [], center: [], agent: [], q: '', page: 1, per_page: 50, sort: '',
})
// Pastille du menu : /calls-to-review?case=reported
const centerName = Object.fromEntries(props.centers.map((c) => [c.value, c.label]))

// ─── Données ─────────────────────────────────────────────────────────────────
const R = reactive({ data: null, loading: false, error: false, at: 0 })
const upto = ref(null) // borne de la liste : figée tant qu'on ne demande pas les nouveaux appels
function params(withUpto = true) {
    const q = { period: f.period, date: f.date, week: f.week, end: f.end, view: f.view, page: f.page, per_page: f.per_page }
    if (f.view === 'audio' && f.sort === 'score') q.sort = 'score'
    if (f.case.length) q.case = f.case.join(',')
    if (f.center.length) q.center = f.center.join(',')
    if (f.agent.length) q.agent = f.agent.join(',')
    if (f.q.trim()) q.q = f.q.trim()
    if (withUpto && upto.value) q.upto = upto.value
    return new URLSearchParams(q)
}
async function fetchData(withUpto = true) {
    const r = await fetch(`/data/calls-to-review?${params(withUpto)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
    const j = r.ok ? await r.json().catch(() => null) : null
    if (!j?.list) throw new Error('calls-to-review')
    return j
}
let seq = 0
let afterLoad = null // Suivant / Précédent d'une page à l'autre : l'appel à ouvrir une fois la page chargée
async function load() {
    const n = ++seq
    R.loading = true
    R.error = false
    try {
        const j = await fetchData()
        if (n !== seq) return
        R.data = j
        upto.value = j.list.upto
        R.at = Date.now()
        if (j.range.today !== today.value) today.value = j.range.today
        if (afterLoad) {
            const it = afterLoad === 'first' ? j.list.items[0] : j.list.items[j.list.items.length - 1]
            afterLoad = null
            if (it) openCall(it.id)
        }
    } catch {
        if (n === seq) R.error = true
    } finally {
        if (n === seq) R.loading = false
    }
}
// Relecture silencieuse (période en cours, toutes les 60 s) : les compteurs et le classement ; la liste ne bouge pas,
// seul le nombre de nouveaux appels change
async function refresh() {
    if (R.loading || !R.data?.range.running) return
    const n = seq
    try {
        const j = await fetchData()
        if (n !== seq) return
        // Liste figée vide : rien à protéger sous les yeux, les nouveaux appels y entrent directement (pas de lien)
        if (!R.data.list.items.length && j.list.newer && f.page === 1) {
            const k = await fetchData(false)
            if (n !== seq) return
            R.data = k
            upto.value = k.list.upto
        } else R.data = { ...j, list: { ...R.data.list, newer: j.list.newer } }
        R.at = Date.now()
    } catch {
        // la prochaine relecture réessaiera
    }
}
function showNewer() {
    upto.value = null
    if (f.page !== 1) f.page = 1
    else load()
}
let qTimer
const qInput = ref(f.q)
watch(qInput, (v) => { clearTimeout(qTimer); qTimer = setTimeout(() => (f.q = v), 300) })
watch(() => [f.period, f.date, f.week, f.end, f.view, f.case.join(), f.center.join(), f.agent.join(), f.q, f.sort, f.per_page], () => {
    upto.value = null
    if (f.page !== 1) f.page = 1
    else load()
})
watch(() => f.page, () => load())
// Choisir un cas : vue Comportement ; passer en Audio : le filtre Cas n'a plus d'objet
watch(() => f.case.length, (n) => n && f.view !== 'behaviour' && (f.view = 'behaviour'))
watch(() => f.view, (v) => { if (v === 'audio' && f.case.length) f.case = []; if (v !== 'audio' && f.sort) f.sort = '' })

const now = ref(Date.now())
let timer
onMounted(() => {
    load()
    if (urlCall) openCall(Number(urlCall))
    timer = setInterval(() => {
        now.value = Date.now()
        if (R.data?.range.running && Date.now() - R.at > 60000) refresh()
    }, 1000)
})
onBeforeUnmount(() => clearInterval(timer))
// Erreur d'un rechargement : les chiffres affichés restent ; l'en-tête dit « Non actualisé depuis HH:MM » avec « Réessayer »
// (.ui-fresh.err, comme Service et Alertes agents). Sans données : le message seul, dans la page
const atTxt = computed(() => { const d = new Date(R.at); return `${pad(d.getHours())}:${pad(d.getMinutes())}` })
const fresh = computed(() => { const a = Math.max(0, Math.round((now.value - R.at) / 1000)); return a < 5 ? "Actualisé à l'instant" : `Actualisé il y a ${a} s` })
const D = computed(() => R.data)
const avail = computed(() => D.value?.available ?? ['reported', 'hangup', 'blacklist', 'audio'])

// ─── Filtres ─────────────────────────────────────────────────────────────────
const options = computed(() => ({ agents: (D.value?.agents ?? f.agent).map((a) => ({ value: a, label: ag(a) ?? a })) }))
const fields = computed(() => [
    { k: 'center', label: 'Centre', fixed: props.centers },
    { k: 'agent', label: 'Agent', opt: 'agents', search: true },
    { k: 'case', label: 'Cas', fixed: BEHAVIOUR.filter((k) => avail.value.includes(k)).map((k) => ({ value: k, label: CASES[k].label })) },
])

// ─── Bloc Cas ────────────────────────────────────────────────────────────────
// Période comparée, tirée de l'adresse (connue avant la réponse : le sous-titre ne change pas au chargement). Jour : J-7 ;
// semaine : S-1 ; 4 semaines : les 4 d'avant (règle du contrôleur, period())
const isoMonday = (w) => { const [y, n] = w.split('-W').map(Number); const d = new Date(y, 0, 4); d.setDate(d.getDate() - ((d.getDay() + 6) % 7) + (n - 1) * 7); return ymd(d) }
const prevFrom = computed(() => (f.period === 'week' ? addDays(isoMonday(f.week), -7) : f.period === 'weeks' ? addDays(isoMonday(f.end), -49) : addDays(f.date, -7)))
const running = computed(() => D.value?.range.running ?? (f.period === 'week' ? f.week === thisWeek.value : f.period === 'weeks' ? f.end === thisWeek.value : f.date === today.value))
// « lundi 12 octobre » / « semaine du 5 octobre » / « 4 semaines précédentes » ; avec article pour une phrase (infobulles)
const prevName = computed(() => (f.period === 'weeks' ? '4 semaines précédentes' : f.period === 'week' ? `semaine du ${dayLabel(prevFrom.value)}` : longDate(prevFrom.value)))
const prevThe = computed(() => (f.period === 'weeks' ? 'les 4 semaines précédentes' : f.period === 'week' ? `la semaine du ${dayLabel(prevFrom.value)}` : `le ${longDate(prevFrom.value)}`))
const cmpSub = computed(() => `vs ${f.period === 'weeks' ? 'les ' : ''}${prevName.value}${running.value ? ', à la même heure' : ''}`)
function cnt(cur, prev, ok = true, why = '') {
    if (cur == null) return { v: '—', c: '', tip: 'Pas encore enregistré dans cette base' }
    if (!ok) return { v: nf(cur), c: '—', tip: why }
    if (!cur && !prev) return { v: nf(cur), c: '—', tip: "0 contre 0 : pas d'écart" }
    const d = cur - prev
    return { v: nf(cur), c: d === 0 ? '0' : `${d > 0 ? '+' : '−'}${nf(Math.abs(d))}`, tip: `Comparé : ${nf(prev)} (${d > 0 ? '+' : d < 0 ? '−' : ''}${nf(Math.abs(d))})` }
}
// Écart d'une part, en points (forme du Dashboard : « +1,2 pt ») ; sous un demi-pas, sans signe. Nombres différents dont l'écart
// s'arrondirait à zéro (1 liste noire contre 0 sur 4 semaines, 55 000 décrochés) : une ou deux décimales de plus (« −0,002 pt »),
// pour ne pas écrire « pas de changement » quand il y en a un
function ptf(x, dec, differ = false) {
    let k = dec
    while (differ && k < dec + 2 && Math.abs(x) < 0.5 / 10 ** k) k++
    return Math.abs(x) < 0.5 / 10 ** k ? `${nf(0, dec)} pt` : `${x > 0 ? '+' : '−'}${nf(Math.abs(x), k)} pt`
}
// Décimales d'une part et de son écart en points, la même règle dans le bloc Cas et dans Par agent : 1 (conventions, « +1,2 pt ») ;
// 2 quand la part est sous 1 % sur l'une ou l'autre période (à 1 décimale, l'écart des parts de comportement se lirait « 0,0 pt »)
const decOf = (a, b = a) => (Math.max(a, b) < 1 ? 2 : 1)
// Part affichée : « 0,73 % » ; rien pour 0 appel (le 0 le dit) ni sans base. dec : décimales imposées (une rangée du bloc Cas)
function partOf(cur, prev, base, pbase, dec = null) {
    if (!cur || !base) return ''
    const a = (cur / base) * 100
    return `${nf(a, dec ?? decOf(a, pbase ? (prev / pbase) * 100 : a))} %`
}
// Comparaison d'un nombre de cas par sa part de la base (décrochés, ou mesurés en Audio) : l'écart en nombre change de signe
// quand le volume change (19/10 : audio 166 (−64) alors que la part monte de 7,21 à 7,30 %) ; le nombre comparé reste dans
// l'infobulle. p : la part, affichée entre le nombre et son écart (l'écart se rattache à un chiffre visible, comme dans Par agent)
// pv : la valeur brute de la période comparée (sous la part dans le bloc Cas, comme Alertes agents et le Dashboard) ; « — » quand
// elle ne se compare pas, rien pour un cas pas encore enregistré. d : décimales imposées (une seule précision par rangée)
function cmpRate(cur, prev, base, pbase, { ok = true, why = '', of = 'décrochés', d = null } = {}) {
    if (cur == null) return { ...cnt(null), p: '', pv: '' }
    const p = partOf(cur, prev, base, pbase, d)
    if (!ok) return { ...cnt(cur, prev, ok, why), p, pv: '—' }
    // 0 contre 0 : rien dessous (règle A14 de Service : pas de comparaison entre deux zéros)
    if (!cur && !prev) return { ...cnt(cur, prev, ok, why), p, pv: '' }
    const n = cnt(cur, prev)
    if (!base || !pbase) return { v: nf(cur), p, pv: nf(prev), c: '—', tip: `Aucun appel ${of === 'mesurés' ? 'mesuré' : 'décroché'} ${base ? prevThe.value : 'sur la période'} : pas de part à comparer\n${n.tip}` }
    const a = (cur / base) * 100
    const b = (prev / pbase) * 100
    const dec = d ?? decOf(a, b)
    const c = ptf(a - b, dec, cur !== prev)
    return { v: nf(cur), p, pv: nf(prev), c, tip: `${nf(a, dec)} % des ${nf(base)} ${of}\nComparé : ${nf(prev)} (${n.c}), ${nf(b, dec)} % des ${nf(pbase)} ${of}\nÉcart de la part : ${c}` }
}
const dayLabel = (s) => { const d = parse(s); return `${dn(d.getDate())} ${MONTHS[d.getMonth()]}` }
// Colonnes : À vérifier, puis deux groupes à filet (Comportement, Audio), chacun avec son total en tête (T2, P3)
const caseCols = computed(() => [
    { k: 'total', label: 'À vérifier', tip: "Appels distincts ayant au moins un cas : un appel à deux cas compte une fois. Dessous, dans chaque colonne : la part (des décrochés ; des mesurés pour l'audio), puis le nombre de la période comparée ; l'écart de la part, en points, en survolant", cls: 'strong ge' },
    { k: 'behaviour', label: 'Total', tip: "Appels distincts ayant au moins un cas de comportement : ce que l'agent a fait, à écouter pour juger (la vue Comportement de la liste)", cls: 'strong gs' },
    ...BEHAVIOUR.map((k, i) => ({ k, label: CASES[k].short, tip: caseTip(k), cls: i === BEHAVIOUR.length - 1 ? 'ge' : '' })),
    { k: 'audio', label: 'Total', tip: "Appels au score audio inférieur à 3,6 sur 4,4 (technique : rien n'est reproché à l'agent ; la vue Audio de la liste)", cls: 'strong gs' },
    { k: 'mediocre', label: 'Médiocres', tip: 'Score de 3,1 à 3,5' },
    { k: 'degraded', label: 'Dégradés', tip: 'Score inférieur à 3,1' },
])
// Un tableau (téléphone : un par groupe) ; i : rang de la colonne dans caseCells
const caseTables = computed(() => {
    const cols = caseCols.value.map((c, i) => ({ ...c, i }))
    const n = BEHAVIOUR.length + 2
    return narrow.value ? [{ key: 'b', cols: cols.slice(0, n) }, { key: 'a', cols: cols.slice(n) }] : [{ key: 'all', cols }]
})
const caseCells = computed(() => {
    const s = D.value?.summary
    if (!s) return null
    const { cur, prev } = s
    const since = D.value.since ?? {}
    const from = D.value.range.prevFrom
    const has = (k) => avail.value.includes(k)
    // Un cas ne se compare que s'il était enregistré pendant toute la période comparée (sinon l'écart mesure l'arrivée de la mesure)
    const okK = (k) => !has(k) || !since[k] || from >= since[k]
    const whyK = (k) => `${k === 'audio' ? 'Audio mesuré' : `« ${CASES[k].one} » enregistré`} depuis le ${dayLabel(since[k])} : pas de comparaison avec une période qui commence avant`
    const grp = (ks) => ({ ok: ks.every(okK), why: ks.filter((k) => !okK(k)).map(whyK).join('\n') })
    const parts = { total: grp([...BEHAVIOUR, 'audio']), behaviour: grp(BEHAVIOUR), audio: grp(['audio']), mediocre: grp(['audio']), degraded: grp(['audio']) }
    // Audio mesuré depuis une date dans la période : la valeur ne couvre qu'une partie des jours (4 semaines du 21/09 : 18 sur 28)
    const r = D.value.range
    const days = (a, b) => Math.round((parse(b) - parse(a)) / 86400000) + 1
    const partial = since.audio && r.from < since.audio && r.to >= since.audio ? `Audio mesuré depuis le ${dayLabel(since.audio)} : ${days(since.audio, r.to)} jours sur ${days(r.from, r.to)}` : ''
    // Base de la part : les mesurés pour l'audio, les décrochés pour le reste (À vérifier compris : un appel mesuré est décroché)
    const isAudio = (k) => ['audio', 'mediocre', 'degraded'].includes(k)
    // Une seule précision dans la rangée : 2 décimales dès qu'une part y est sous 1 % (sur l'une ou l'autre période), sinon 1
    const pc = (n, b) => (n && b ? (n / b) * 100 : null)
    const d = caseCols.value.some(({ k }) => [pc(cur[k], isAudio(k) ? cur.measured : cur.answered), pc(prev[k], isAudio(k) ? prev.measured : prev.answered)].some((x) => x != null && x < 1)) ? 2 : 1
    const rate = (k, ok, why) => (isAudio(k)
        ? cmpRate(cur[k], prev[k], cur.measured, prev.measured, { ok, why, of: 'mesurés', d })
        : cmpRate(cur[k], prev[k], cur.answered, prev.answered, { ok, why, d }))
    return caseCols.value.map(({ k }) => {
        if (BEHAVIOUR.includes(k)) return has(k) ? rate(k, okK(k), okK(k) ? '' : whyK(k)) : { ...cnt(null), p: '', pv: '' }
        const x = rate(k, parts[k].ok, parts[k].why)
        return partial && ['total', 'audio', 'mediocre', 'degraded'].includes(k) ? { ...x, tip: `${partial}\n${x.tip}` } : x
    })
})
// Base des écarts, dans le sous-titre (comme Live : « hier à la même heure : N appels… ») : un écart de cas se lit avec l'écart
// de volume (19/10 : −64 en audio, mais −918 mesurés ; le taux est le même). Écart seulement si la période comparée est mesurée
const baseSub = computed(() => {
    const s = D.value?.summary
    if (!s) return null
    const since = D.value.since ?? {}
    const okAudio = !since.audio || D.value.range.prevFrom >= since.audio
    const one = (k, w, ok) => { const x = cnt(s.cur[k], s.prev[k], ok); return { t: `${x.v}\u00a0${w}${x.c && x.c !== '—' ? `\u00a0(${x.c})` : ''}`, tip: ok ? `Comparé : ${nf(s.prev[k])} ${w}` : '' } }
    const a = one('answered', 'décrochés', true)
    const m = one('measured', 'mesurés', okAudio)
    return { t: `${a.t} · ${m.t}`, tip: [a.tip, m.tip].filter(Boolean).join('\n') }
})

// ─── Liste ───────────────────────────────────────────────────────────────────
const L = computed(() => D.value?.list)
const isDay = computed(() => f.period === 'day')
const when = (iso) => (isDay.value ? paris(iso).hm : dateTime(iso))
function mainCase(call) {
    const list = f.view === 'audio' ? call.cases.filter((c) => c.key === 'audio') : call.cases.filter((c) => c.key !== 'audio')
    const main = list[0] ?? call.cases[0]
    const others = call.cases.filter((c) => c !== main)
    return { main, others, more: others.map((c) => `${CASES[c.key].label} : ${motif(c, call)}`).join('\n') }
}
// Rangée de la liste : en Comportement, le cas court puis son motif (seule information propre à la rangée) ; en Audio, le niveau
// et le score. Dessous, les autres cas de l'appel. against / recall : la marque est dans sa colonne, pas de motif à répéter
function caseLine(c) {
    const m = c.mc.main
    if (!m) return { k: '', m: '' }
    if (m.key === 'audio') return { k: '', m: motif(m, c) }
    if (m.key === 'against') return { k: CASES.against.one, m: m.toInternal ? 'renvoyé au service interne' : '' }
    if (m.key === 'recall') return { k: CASES.recall.one, m: '' }
    const t = motif(m, c)
    // Un seul cas choisi (le sous-titre le nomme : « 157 raccrochés par l'agent ») : le motif seul, il a toute la place
    if (t !== '—' && f.case.length === 1 && f.case[0] === m.key) return { k: '', m: t }
    return { k: CASES[m.key].one, m: t === '—' ? '' : t }
}
// Court (« + Médiocre 3,4 », le libellé de la vue Audio) : le motif passe avant ; téléphone : « +1 », le détail dans l'infobulle et
// la fenêtre
const otherCases = (c) => (!c.mc.others.length ? '' : narrow.value ? `${c.mc.others.length}` : c.mc.others.map((x) => (x.key === 'audio' ? `${level(x.mos)} ${score1(x.mos)}` : CASES[x.key].one)).join(' · '))
// Rangées d'une ligne : les autres cas de l'appel suivent le cas principal (« + Audio médiocre 3,4 »), le centre suit l'agent
// Vue Comportement : les signalés sont en tête (contrôleur), l'infobulle de l'en-tête Heure / Date le dit
const rows = computed(() => (L.value?.items ?? []).map((c) => {
    const r = { ...c, mc: mainCase(c) }
    r.others = otherCases(r)
    return r
}))
// Avec l'agent : « — » quand l'appel n'a pas d'agent (non décroché), et tant que l'appel n'est pas terminé (décroché sans durée
// totale : la durée écrite n'est pas finale)
const durAgent = (c) => (c.agent && c.duration_agent != null && !c.unfinished ? formatDuration(c.duration_agent) : '—')
// Mots de la fiche d'Appels : appel du jour « durées à la fin de l'appel » ; plus ancien « durée totale non reçue »
const NO_TOTAL_TIP = 'Durée totale non reçue de la plateforme : attente et durée totale inconnues'
const isToday = (c) => sameDay(c.at, new Date().toISOString())
const unfinishedTip = (c) => (isToday(c) ? "Durées à la fin de l'appel" : NO_TOTAL_TIP)
const durTip = (c) => (c.unfinished ? unfinishedTip(c) : undefined)
// Téléphone : la colonne Agent est retirée ; l'agent et son centre passent sous l'heure (« dedi036 · Madagascar »), pour que le cas
// et son motif entrent dans l'écran
const mq = typeof window !== 'undefined' ? window.matchMedia('(max-width: 600px)') : null
const narrow = ref(!!mq?.matches)
const onMq = (e) => (narrow.value = e.matches)
onMounted(() => mq?.addEventListener('change', onMq))
onBeforeUnmount(() => mq?.removeEventListener('change', onMq))
const oneCenter = computed(() => f.center.length === 1)
// Vue Audio : tri par heure (défaut) ou par score, le pire d'abord
const sortScore = computed(() => f.view === 'audio' && f.sort === 'score')
// Vide : dit ce qui manque (le cas de la vue) et pourquoi (la période, ou les filtres seulement s'il y en a)
const emptyText = computed(() => {
    const what = f.view === 'audio' ? "Aucun appel à l'audio médiocre ou dégradé" : 'Aucun cas de comportement'
    if (f.q.trim()) return `Aucun appel ne correspond à « ${f.q.trim()} ».`
    const filtered = f.case.length || f.center.length || f.agent.length > 1
    if (filtered) return `${what} avec ces filtres.`
    const who = f.agent.length === 1 ? ` pour ${ag(f.agent[0])}` : ''
    if (f.period !== 'day') return `${what}${who} sur cette période.`
    return `${what}${who} ${f.date === today.value ? "aujourd'hui" : 'ce jour-là'}.`
})
// Liste vide : l'autre vue, si elle a des appels (le bloc Cas suit les mêmes Centre et Agent ; pas avec une recherche) : lien
// dans les outils du bloc, à la place des nouveaux appels
const otherView = computed(() => {
    const s = D.value?.summary?.cur
    if (!s || f.q.trim() || rows.value.length || R.loading) return null
    const n = f.view === 'audio' ? s.behaviour : s.audio
    return n ? { n, text: f.view === 'audio' ? `${nf(n)} en comportement` : `${nf(n)} en audio`, view: f.view === 'audio' ? 'behaviour' : 'audio' } : null
})
// Sous-titre : le nombre de la période et ce qu'il compte (forme du Dashboard : « N marques avec au moins un appel »), sans
// répéter le titre ; une recherche ne le change pas (le pied de la liste donne le nombre trouvé)
const what = computed(() => (f.view === 'audio' ? "à l'audio médiocre ou dégradé" : 'avec un cas de comportement'))
// Un seul cas choisi : le nom du cas (« 157 raccrochés par l'agent »)
const ONE_CASE = {
    reported: (n) => `${plural(n, 'signalé', 'signalés')} par l'agent`,
    hangup: (n) => `${plural(n, 'raccroché', 'raccrochés')} par l'agent`,
    blacklist: (n) => `${plural(n, 'appel', 'appels')} sur liste noire`,
    against: (n) => `${plural(n, 'transfert', 'transferts')} à la marque au 1er appel`,
    recall: (n) => `${plural(n, 'rappel', 'rappels')} sous 48 h ${n > 1 ? 'transférés' : 'transféré'} à la marque`,
}
const listSub = computed(() => {
    const n = L.value?.all ?? L.value?.total
    if (!n) return ''
    return f.view === 'behaviour' && f.case.length === 1 && ONE_CASE[f.case[0]] ? ONE_CASE[f.case[0]](n) : `${nf(n)} ${what.value}`
})

// Écouté sur ce poste (navigateur) : après une vraie écoute (moitié de la partie agent, ou 30 s)
const HEARD_KEY = 'callReview.heard'
const heard = ref(new Set())
try { heard.value = new Set(JSON.parse(localStorage.getItem(HEARD_KEY) || '[]')) } catch { /* stockage indisponible */ }
const player = useCallPlayer()
const offListened = player.onListened((id) => {
    const s = new Set(heard.value)
    s.add(id)
    heard.value = s
    try { localStorage.setItem(HEARD_KEY, JSON.stringify([...s].slice(-3000))) } catch { /* stockage indisponible */ }
})
onBeforeUnmount(() => { offListened(); player.close() })
// Sous-titre du lecteur : la date, puis ce qu'on vérifie (« Raccroché · y a personne », « Dégradé · 2,6 ») : le motif reste sous les
// yeux pendant l'écoute, quand la liste a défilé ou qu'on enchaîne avec J / K
function why(c) {
    const m = c.cases?.length ? mainCase(c).main : null
    if (!m) return ''
    if (m.key === 'audio') return motif(m, c)
    const t = ['hangup', 'blacklist', 'reported'].includes(m.key) ? motif(m, c) : ''
    return t && t !== '—' ? `${CASES[m.key].one} · ${t}` : CASES[m.key].one
}
const forPlayer = (c) => ({ id: c.id, record_agent: c.record_agent, record_transfer: c.record_transfer, title: `${formatPhone(c.caller)} · ${ag(c.agent) ?? '—'}`, sub: [dateTime(c.at), why(c)].filter(Boolean).join(' · ') })
const hasRecord = (c) => !!(c.record_agent || c.record_transfer)
const listen = (c) => player.play(forPlayer(c), player.isCurrent(c.id) ? player.state.part : 'agent')

// Colonnes de la liste (ListTable, largeurs fixes : chaque colonne au même x dans les deux vues). Vue Audio : tri par heure
// (défaut) ou par score, le pire d'abord (serveur)
const audioView = computed(() => f.view === 'audio')
const listCols = computed(() => [
    // Téléphone : ▶ à 52 px (bouton de 26 px et ses marges), pour laisser 136 px à l'heure, l'agent et son centre
    { k: 'play', label: '', l: true, w: narrow.value ? '52px' : '64px', cls: 'c-play' },
    { k: 'at', label: isDay.value ? 'Heure' : 'Date', l: true, w: isDay.value ? (narrow.value ? '136px' : '92px') : '148px', sort: audioView.value ? 'at' : undefined, sub: narrow.value,
        tip: audioView.value ? 'Du plus récent au plus ancien' : (avail.value.includes('reported') && !f.case.length) || f.case.includes('reported') ? "Signalés d'abord, puis du plus récent au plus ancien" : 'Du plus récent au plus ancien' },
    ...(narrow.value ? [] : [{ k: 'agent', label: 'Agent', l: true, w: '180px', sub: !oneCenter.value, tip: oneCenter.value ? undefined : 'Agent ; dessous, son centre (d\'après son nom)' }]),
    // Téléphone : Cas prend le reste de l'écran (52 + 136 + 170 = 358 px à 390) ; le motif y passe à la ligne, en entier
    audioView.value
        ? { k: 'case', label: 'Audio', l: true, w: narrow.value ? '170px' : undefined, sort: 'score', dir0: 'asc', tip: `${CASES.audio.tip}. Trier par score, le pire d'abord` }
        : { k: 'case', label: 'Cas', l: true, w: narrow.value ? '170px' : undefined, sub: narrow.value, tip: "Le cas et son motif ; à droite, les autres cas de l'appel" },
    { k: 'caller', label: 'Appelant', l: true, w: '150px' },
    { k: 'brand', label: 'Marque', l: true, w: '160px' },
    { k: 'dur', label: "Avec l'agent", w: '112px', tip: "Durée de la conversation avec l'agent" },
])
const listSort = computed({
    get: () => (audioView.value ? (sortScore.value ? { k: 'score', dir: 'asc' } : { k: 'at', dir: 'desc' }) : null),
    set: (v) => (f.sort = v?.k === 'score' ? 'score' : ''),
})
// Pied de liste : seulement au-delà du plus petit choix (50), comme Appels (sinon une page, rien à choisir)
const listPager = computed(() => (L.value ? { page: L.value.page, last_page: L.value.lastPage, total: L.value.total, per_page: L.value.perPage ?? f.per_page } : null))
const searchHint = computed(() => (audioView.value ? ['Appelant, agent ou marque', 'Rechercher un appelant, un agent ou une marque'] : ['Appelant, agent, marque ou motif', 'Rechercher un appelant, un agent, une marque ou un motif']))

// ─── Par agent ───────────────────────────────────────────────────────────────
// ListTable, tri côté navigateur. Les agents qui ont un cas sur la période OU sur la période comparée (contrôleur) : un agent qui
// n'en a plus garde sa rangée (0, écart négatif), la somme des écarts est celle du bloc Cas
const rankSort = ref({ k: 'review', dir: 'desc' })
watch(() => f.view, () => (rankSort.value = { k: 'review', dir: 'desc' }))
const NUM_W = '96px'
// Ordre : la colonne clé, sa part et l'écart de la part (la réponse du bloc), puis la base, puis le détail ; au téléphone, la
// réponse se voit sans défiler
const agentCols = computed(() => {
    if (f.view === 'audio') {
        return [
            { k: 'review', label: 'Audio', tip: 'Appels au score audio inférieur à 3,6 sur 4,4 (médiocres ou dégradés)', v: (r) => r.review, strong: true },
            { k: 'part', label: 'Part', tip: "Part des appels mesurés (comme Qualité). Dessous : l'écart avec la période comparée, en points", v: (r) => (r.measured ? r.review / r.measured : null), f: (v, r) => (v == null ? '—' : partOf(r.review, r.prev, r.measured, r.prevBase) || '0 %') },
            { k: 'measured', label: 'Mesurés', tip: 'Appels de l\'agent dont l\'audio a été mesuré', v: (r) => r.measured },
            { k: 'mediocre', label: 'Médiocres', tip: 'Score de 3,1 à 3,5', v: (r) => r.mediocre },
            { k: 'degraded', label: 'Dégradés', tip: 'Score inférieur à 3,1', v: (r) => r.degraded },
            { k: 'mos', label: 'Score moyen', tip: 'Moyenne des scores des appels mesurés de l\'agent, sur 4,4', v: (r) => r.mos, f: (v) => nf(v, 2), w: '112px' },
        ]
    }
    return [
        { k: 'review', label: 'Comportement', tip: f.case.length ? 'Appels ayant au moins un des cas choisis' : 'Appels ayant au moins un cas de comportement', v: (r) => r.review, strong: true, w: '128px' },
        { k: 'part', label: 'Part', tip: "Part des décrochés de l'agent : pour comparer des agents qui n'ont pas le même nombre d'appels. Dessous : l'écart avec la période comparée, en points", v: (r) => (r.answered ? r.review / r.answered : null), f: (v, r) => (v == null ? '—' : partOf(r.review, r.prev, r.answered, r.prevBase) || '0 %') },
        { k: 'answered', label: 'Décrochés', tip: "Appels décrochés par l'agent sur la période", v: (r) => r.answered },
        // Tous les cas, comme le bloc Cas : « — » pour un cas pas encore enregistré dans cette base
        ...BEHAVIOUR.map((k) => ({ k, label: CASES[k].short, tip: avail.value.includes(k) ? caseTip(k) : `${caseTip(k)}. Pas encore enregistré dans cette base`, v: (r) => r.counts[k] })),
    ]
})
const rankCols = computed(() => [
    // Téléphone : le centre est sous l'agent, 120 px suffisent (« prepose995 ») ; Comportement et Part se voient sans défiler
    { k: 'agent', label: 'Agent', l: true, sort: 'agent', dir0: 'asc', w: narrow.value ? '120px' : '220px', sub: !oneCenter.value, tip: oneCenter.value ? undefined : 'Agent ; dessous, son centre (d\'après son nom)' },
    ...agentCols.value.map((c) => ({ k: c.k, label: c.label, tip: c.tip, sort: c.k, w: c.w ?? NUM_W, cls: c.strong ? 'strong' : undefined, cellCls: c.strong ? (r) => (r.raw.review ? null : 'zero') : undefined })),
])
// Écart de la colonne clé avec la période comparée (même forme et même règle que le bloc Cas) ; un agent qui n'a pas travaillé
// pendant la période comparée (aucun décroché, ou aucun mesuré en Audio) n'a pas d'écart : « — »
const rankOk = computed(() => {
    const since = D.value?.since ?? {}
    const from = D.value?.range.prevFrom
    const ks = f.view === 'audio' ? ['audio'] : (f.case.length ? f.case : BEHAVIOUR).filter((k) => avail.value.includes(k))
    const bad = ks.filter((k) => since[k] && from < since[k])
    return { ok: !bad.length, why: bad.map((k) => `${k === 'audio' ? 'Audio mesuré' : `« ${CASES[k].one} » enregistré`} depuis le ${dayLabel(since[k])} : pas de comparaison avec une période qui commence avant`).join('\n') }
})
// Sous la Part (même règle que le bloc Cas : écart de la part, en points, décimales de decOf comme la part)
const rankD = (r) => {
    const audio = f.view === 'audio'
    if (rankOk.value.ok && !r.prevBase) return { c: '—', tip: `Aucun appel ${audio ? 'mesuré' : 'décroché'} ${prevThe.value}` }
    return cmpRate(r.review, r.prev, audio ? r.measured : r.answered, r.prevBase, { ok: rankOk.value.ok, why: rankOk.value.why, of: audio ? 'mesurés' : 'décrochés' })
}
// Recherche d'un agent dans le classement (côté navigateur ; ne touche pas au filtre Agent de la page)
const agentQ = ref('')
const ranking = computed(() => {
    const q = agentQ.value.trim().toLowerCase()
    const cols = agentCols.value
    const list = (D.value?.ranking ?? []).filter((r) => !q || (ag(r.agent) ?? r.agent).toLowerCase().includes(q))
        .map((r) => ({ id: r.agent, agent: r.agent, center: r.center, src: r, raw: Object.fromEntries(cols.map((c) => [c.k, c.v(r)])), ...Object.fromEntries(cols.map((c) => [c.k, c.f ? c.f(c.v(r), r) : nf(c.v(r))])) }))
    const { k, dir } = rankSort.value
    const val = (r) => (k === 'agent' ? r.agent : r.raw[k] ?? -1)
    return list.sort((a, b) => {
        const x = val(a)
        const y = val(b)
        if (x === y) return a.agent.localeCompare(b.agent)
        return (x > y ? 1 : -1) * (dir === 'asc' ? 1 : -1)
    })
})
// Sous-titre : le nombre d'agents de la période (une recherche ne le change pas)
const rankSub = computed(() => (D.value ? `${nf(D.value.ranking.filter((r) => r.review > 0).length)} ${what.value}` : ''))
const rankEmpty = computed(() => (agentQ.value.trim() ? `Aucun agent ne correspond à « ${agentQ.value.trim()} ».` : 'Aucun agent avec ces filtres.'))
function pickAgent(a) {
    f.agent = [a]
    f.tab = 'calls'
}

// ─── Fenêtre d'un appel ──────────────────────────────────────────────────────
const dlg = reactive({ open: false, id: null, row: null, data: null, error: false, missing: false })
let dseq = 0
async function openCall(id) {
    if (!id) return
    const n = ++dseq
    // La rangée cliquée donne déjà le titre et le sous-titre : l'en-tête ne change pas au chargement
    const row = rows.value.find((r) => r.id === id) ?? (dlg.id === id ? dlg.row : null)
    Object.assign(dlg, { open: true, id, row, data: dlg.id === id ? dlg.data : null, error: false, missing: false })
    try {
        const r = await fetch(`/data/calls-to-review/${id}`, { headers: { Accept: 'application/json' } })
        // Identifiant inconnu (lien copié, adresse tapée) : dit tel quel, sans « Réessayer »
        if (r.status === 404) {
            if (n === dseq) dlg.missing = true
            return
        }
        const j = r.ok ? await r.json().catch(() => null) : null
        if (!j?.call) throw new Error('detail')
        if (n === dseq) dlg.data = j
    } catch {
        if (n === dseq) dlg.error = true
    }
}
watch(() => dlg.open, (o) => { if (!o) { dlg.id = null; dlg.row = null; dlg.data = null } })
// L'appel ouvert est dans l'adresse (?appel=, ancien nom call) : un lien copié ou un rechargement rouvre la fenêtre
const urlCall = useUrlParam('appel', () => (dlg.open ? dlg.id : null), { aliases: ['call'] })
const C = computed(() => dlg.data?.call)
const head = computed(() => C.value ?? dlg.row)
// Date et heure de la fiche d'appel d'Appels (longDateTime : « lundi 19 octobre 2026, 20:26:42 ») ; le sujet reste l'agent
const dlgTitle = computed(() => (head.value ? `${ag(head.value.agent) ?? 'Sans agent'}, ${longDateTime(head.value.at)}` : 'Appel'))
// Segments insécables, « · » collé au segment qui le précède : une ligne ne commence jamais par « · » (téléphone)
const NBSP = (t) => t.replace(/ /g, '\u00a0')
const dlgSub = computed(() => {
    const c = head.value
    if (!c) return ''
    // Marque absente : « sans marque » en toutes lettres (un « — » entre deux « · » se lirait comme une ponctuation) ; la
    // plateforme arrive avec la fiche
    const segs = [formatPhone(c.caller), c.brand || 'sans marque', `appelé : ${calledLabel(c.called)}`, C.value ? (C.value.platform === 'server' ? 'Notre serveur' : 'Voxnode') : null]
    return segs.filter(Boolean).map(NBSP).join('\u00a0· ')
})
const idx = computed(() => rows.value.findIndex((r) => r.id === dlg.id))
const canPrev = computed(() => idx.value > 0 || (idx.value === 0 && (L.value?.page ?? 1) > 1))
const canNext = computed(() => idx.value >= 0 && (idx.value < rows.value.length - 1 || (L.value?.page ?? 1) < (L.value?.lastPage ?? 1)))
function step(d) {
    if (d > 0 ? !canNext.value : !canPrev.value) return
    const i = idx.value + d
    if (i >= 0 && i < rows.value.length) return openCall(rows.value[i].id)
    afterLoad = d > 0 ? 'first' : 'last'
    f.page += d
}
// Faits de la fenêtre : la journée de l'agent pour chacun des cas de l'appel
const DAY_TEXT = {
    reported: (n) => plural(n, 'signalé', 'signalés'),
    hangup: (n) => plural(n, 'raccroché', 'raccrochés'),
    blacklist: (n) => `${plural(n, 'appel', 'appels')} sur liste noire`,
    against: (n) => `${plural(n, 'transfert', 'transferts')} à la marque au 1er appel`,
    recall: (n) => `${plural(n, 'rappel', 'rappels')} sous 48 h ${n > 1 ? 'transférés' : 'transféré'} à la marque`,
}
const agentDay = computed(() => {
    const a = dlg.data?.agentDay
    const c = C.value
    if (!a || !c) return []
    return c.cases.map((x) => (x.key === 'audio'
        ? `${plural(a.audio, 'médiocre ou dégradé', 'médiocres ou dégradés')} sur ${plural(a.measured, 'mesuré', 'mesurés')} · score moyen ${a.mos == null ? '—' : nf(a.mos, 2)}`
        : `${DAY_TEXT[x.key](a[x.key] ?? 0)} sur ${plural(a.answered, 'décroché', 'décrochés')}`))
})
const parts = computed(() => (C.value ? durationParts(C.value) : null))
const blacklistSince = computed(() => {
    const b = dlg.data?.blacklist
    if (!b) return ''
    return [b.created_at ? `depuis le ${dateTime(b.created_at).replace(/ \d\d:\d\d$/, '')}` : null, b.note, b.source].filter(Boolean).join(' · ')
})
const enc = encodeURIComponent
// Historique de l'appelant : cet appel à sa place (rangée grisée, sans ▶) ; heure à la seconde seulement quand un autre appel de
// l'historique tombe le même jour, pour voir deux appels simultanés du même numéro (l'appelant déjà en ligne avec un autre agent)
const hist = computed(() => {
    const h = dlg.data?.history ?? []
    const c = C.value
    if (!c || !h.length) return []
    const all = h.length < 20 || c.at >= h[h.length - 1].at ? [...h, { ...c, self: true }].sort((a, b) => (a.at < b.at ? 1 : a.at > b.at ? -1 : 0)) : h
    const day = (x) => { const p = paris(x.at); return `${p.y}-${p.m}-${p.d}` }
    const n = all.reduce((m, x) => m.set(day(x), (m.get(day(x)) ?? 0) + 1), new Map())
    return all.map((x) => ({ ...x, when: dateTime(x.at, n.get(day(x)) > 1), agentL: ag(x.agent) ?? '—' }))
})
// Largeurs fixes : Date, Agent, Marque à la mesure de leur contenu (Date : « 11 déc. 2023 15:42 », « 22 sept. 22:06:41 ») ;
// Cas (les motifs) prend le reste
const histCols = [
    { k: 'play', label: '', l: true, w: '60px', cls: 'c-play' },
    { k: 'when', label: 'Date', l: true, w: '164px' },
    { k: 'agentL', label: 'Agent', l: true, w: '140px' },
    { k: 'brand', label: 'Marque', l: true, w: '160px' },
    { k: 'dur', label: "Avec l'agent", w: '112px', tip: "Durée de la conversation avec l'agent" },
    { k: 'cases', label: 'Cas', l: true },
]
// Réseau pendant l'appel : seulement les mesures enregistrées (une mesure absente n'est pas écrite : un « — » au milieu d'une
// phrase se lirait comme une ponctuation) ; aucune : « — »
const network = computed(() => {
    const q = dlg.data?.quality
    if (!q) return []
    const line = (name, parts) => { const p = parts.filter(([, v]) => v != null); return p.length ? `${name} ${p.map(([l, v]) => `${l} ${v}`).join(' · ')}` : null }
    return [
        line('Pertes', [['reçues', q.loss_pct == null ? null : pct(q.loss_pct)], ['envoyées', q.sent_loss_pct == null ? null : pct(q.sent_loss_pct)]]),
        line('Gigue', [['médiane', q.jitter_median_ms == null ? null : ms(q.jitter_median_ms)], ['max', q.jitter_max_ms == null ? null : ms(q.jitter_max_ms)]]),
        line('Aller-retour', [['moyen', q.rtt_avg_ms == null ? null : ms(q.rtt_avg_ms)], ['max', q.rtt_max_ms == null ? null : ms(q.rtt_max_ms)]]),
    ].filter(Boolean)
})
// Qui a raccroché, dans les mots de l'écran : côté appelé = l'agent, ou la marque après un transfert
const whoHangup = computed(() => {
    const c = C.value
    if (!c) return null
    return { caller: "L'appelant", callee: c.duration_transfer ? 'La marque' : "L'agent", 'call rejected': 'Appel rejeté' }[c.who_hangup] ?? null
})
const isHangup = computed(() => !!C.value?.cases.some((x) => x.key === 'hangup'))
// Squelette du Déroulé : ses rangées (sans « Raccroché par » pour un raccroché par l'agent), connues par la rangée cliquée
const flowRows = computed(() => (dlg.row?.cases?.some((x) => x.key === 'hangup') ? 4 : 5))
// Squelette : barres de valeur à la largeur des valeurs réelles (« y a personne » 80 px, « 1 raccroché sur 65 décrochés » 182 px)
const SK_W = [160, 120, 140, 90, 120]
// Inscrire l'appelant sur place (BlacklistEnroll, comme la fiche d'Appels) : la fenêtre et l'écoute restent ; l'inscription est
// ensuite relue en base (« Liste noire : depuis le … »)
const enrolling = ref(false)
async function onEnrolled() {
    const id = dlg.id
    try {
        const r = await fetch(`/data/calls-to-review/${id}`, { headers: { Accept: 'application/json' } })
        const j = r.ok ? await r.json().catch(() => null) : null
        if (j?.call && dlg.id === id && dlg.data) dlg.data = { ...dlg.data, blacklist: j.blacklist }
    } catch {
        // la fenêtre garde « Inscrire » ; un rechargement montrera l'inscription
    }
}
// Appelant sur liste noire : connu par la rangée cliquée, puis par l'appel chargé (même table, même numéro)
const callerListed = computed(() => (C.value ? !!dlg.data?.blacklist : !!head.value?.callerBlacklisted))
// Déroulé sans aucune valeur (durée totale, attente, avec l'agent, transfert, qui a raccroché) : une phrase à la place du cadre
const noFlow = computed(() => !!C.value && !C.value.total_duration && !parts.value?.total && durAgent(C.value) === '—' && !C.value.duration_transfer && (isHangup.value || !whoHangup.value))

// ─── Raccourcis : J / K (fenêtre), espace, ← / → (lecteur) ───────────────────
function onKey(e) {
    const t = e.target
    if (e.metaKey || e.ctrlKey || e.altKey || t?.closest?.('input, textarea, select, [contenteditable]')) return
    // Petite fenêtre posée sur la fiche (inscription à la liste noire) : la page ne change pas d'appel derrière elle
    if (document.querySelector('[role=alertdialog]')) return
    const k = e.key
    if (dlg.open && (k === 'j' || k === 'J')) { e.preventDefault(); step(-1) }
    else if (dlg.open && (k === 'k' || k === 'K')) { e.preventDefault(); step(1) }
    else if (k === ' ' && !t?.closest?.('button, a')) {
        if (player.state.call) { e.preventDefault(); player.toggle() }
        else if (dlg.open && head.value && hasRecord(head.value)) { e.preventDefault(); listen(head.value) }
    } else if ((k === 'ArrowLeft' || k === 'ArrowRight') && player.state.call) { e.preventDefault(); player.skip(k === 'ArrowLeft' ? -10 : 10) }
}
onMounted(() => document.addEventListener('keydown', onKey))
onBeforeUnmount(() => document.removeEventListener('keydown', onKey))
const periodSeg = computed({ get: () => f.period, set: (p) => (f.period = p) })

// ─── États de la page pour ui:check et ui:shots (hors production ; rien n'est écrit, ni en base ni dans le navigateur) ──
// Les états qui ont besoin d'un appel ne sont déclarés que si la vue en montre (jour vide : seulement les autres)
if (import.meta.env.DEV) {
    const later = (ms) => new Promise((r) => setTimeout(r, ms))
    const until = async (fn, ms = 60000) => { const t0 = Date.now(); while (!fn()) { if (Date.now() - t0 > ms) throw new Error('état non atteint'); await later(50) } }
    const ready = () => until(() => D.value && !R.loading)
    const firstRec = () => rows.value.find(hasRecord)
    // Fenêtre ouverte sans requête (chargement, erreur) : le premier appel de la liste
    const fakeDlg = (s) => { dseq++; Object.assign(dlg, { open: true, id: rows.value[0].id, row: rows.value[0], data: null, error: false, ...s }) }
    const SET = {
        chargement: async () => { await ready(); seq++; Object.assign(R, { data: null, loading: true, error: false }) },
        erreur: async () => { await ready(); seq++; Object.assign(R, { data: null, loading: false, error: true }) },
        // Erreur d'un rechargement : le message au-dessus des données déjà affichées
        'erreur-rechargement': async () => { await ready(); R.error = true },
        // Liste vide sans filtre, avec le lien vers l'autre vue quand elle a des appels (compte réel du bloc Cas). Vide avec des
        // filtres, et filtres actifs : ce sont des adresses (?q=…, ?center=…, ?case=…), relues comme telles
        // Jour sans cas de comportement : liste et compteurs de comportement à 0 (écarts calculés contre la période comparée),
        // l'audio gardé (le lien vers la vue Audio)
        vide: async () => {
            await ready()
            const cur = { ...R.data.summary.cur, ...Object.fromEntries(BEHAVIOUR.filter((k) => k in R.data.summary.cur).map((k) => [k, 0])), behaviour: 0, total: R.data.summary.cur.audio }
            R.data = { ...R.data, summary: { ...R.data.summary, cur }, ranking: R.data.ranking.map((r) => ({ ...r, review: 0 })), list: { ...R.data.list, items: [], total: 0, all: 0 } }
        },
        // Période en cours : « Actualisé… » et le lien des nouveaux appels, simulés avec des chiffres cohérents : les 7 premiers appels
        // de la liste deviennent les « nouveaux » (sortis de la liste et de son nombre ; le bloc Cas, à jour, les compte). Liste vide :
        // pas de lien (les nouveaux appels y entrent directement)
        'en-cours': async () => {
            await ready()
            const l = R.data.list
            const n = Math.min(7, l.items.length - 1)
            const list = n > 0 ? { ...l, items: l.items.slice(n), total: l.total - n, all: (l.all ?? l.total) - n, newer: n } : { ...l, newer: 0 }
            R.data = { ...R.data, range: { ...R.data.range, running: true }, list }
            R.at = Date.now()
        },
        'par-agent-introuvable': async () => { await ready(); f.tab = 'agents'; agentQ.value = 'zzqxw' },
    }
    const ROW = {
        ecoutes: async () => { const s = new Set(heard.value); rows.value.slice(0, 3).forEach((r) => s.add(r.id)); heard.value = s },
        lecteur: async () => { const c = firstRec(); if (!c) throw new Error('aucun enregistrement'); listen(c); await later(1500) },
        'fenetre-chargement': async () => fakeDlg({}),
        // Inscrire l'appelant à la liste noire depuis la fenêtre : la petite fenêtre ouverte, rien d'envoyé
        'fenetre-inscrire': async () => { const r = rows.value.find((x) => !x.callerBlacklisted && x.caller); if (!r) throw new Error('aucun appelant hors liste noire'); await openCall(r.id); await until(() => dlg.data); enrolling.value = true },
        'fenetre-erreur': async () => fakeDlg({ error: true }),
        'fenetre-lien-copie': async () => { await openCall(rows.value[0].id); await until(() => dlg.data); const cb = navigator.clipboard; const w = cb?.writeText; if (cb) cb.writeText = () => Promise.resolve(); document.querySelector('[role=dialog] [data-copy-link]')?.click(); await later(100); if (cb) cb.writeText = w },
    }
    const LIST = new Set(['vide', 'en-cours'])
    const names = computed(() => [...Object.keys(SET).filter((k) => f.tab === 'calls' || !LIST.has(k)), ...(rows.value.length && f.tab === 'calls' ? Object.keys(ROW) : [])])
    watch(names, (n) => { window.__uiStates = n }, { immediate: true })
    window.__uiSetState = async (name) => {
        const fn = SET[name] ?? ROW[name]
        if (!fn) throw new Error(`état inconnu : ${name}`)
        await ready()
        if (ROW[name] && !rows.value.length) throw new Error('aucun appel dans cette vue')
        await fn()
        await later(300)
    }
    onBeforeUnmount(() => { delete window.__uiStates; delete window.__uiSetState })
}
</script>

<template>
    <Head title="À vérifier" />
    <AppLayout>
        <div class="ui-page" :class="player.state.call && 'with-player'">
            <div class="ui-head">
                <h1 class="ui-h1">Appels à vérifier</h1>
                <div class="ui-seg" role="group" aria-label="Période">
                    <button v-for="[k, l] in [['day', 'Jour'], ['week', 'Semaine'], ['weeks', '4 semaines']]" :key="k" type="button" :class="periodSeg === k && 'on'" @click="periodSeg = k">{{ l }}</button>
                </div>
                <DayStepper v-if="f.period === 'day'" v-model="f.date" :max="today" />
                <WeekStepper v-else-if="f.period === 'week'" v-model="f.week" :max="thisWeek" />
                <WeekStepper v-else v-model="f.end" :span="4" :max="lastDoneWeek" />
                <div class="ui-head-aside">
                    <template v-if="R.error && D"><span class="ui-fresh err">Non actualisé depuis {{ atTxt }}</span><button type="button" class="ui-btn" :disabled="R.loading" @click="load">Réessayer</button></template>
                    <span v-else-if="D?.range.running && R.at" class="ui-fresh">{{ fresh }}</span>
                </div>
            </div>

            <FilterPills :filters="f" :fields="fields" :options="options" :duration="false" />

            <!-- Sans données : le message seul (pas de croix : la fermer laisserait une page vide) ; avec des chiffres affichés, l'en-tête -->
            <Notice v-if="R.error && !D" tone="error" text="Impossible de charger les appels à vérifier." action="Réessayer" :busy="R.loading" :closable="false" @act="load" />

            <!-- ═══ Cas : une seule rangée sans libellé (la période est dans l'en-tête) : ModelTable impose une colonne de libellés,
                 d'où un tableau écrit à la main, avec les classes du thème et la règle NIL du kit. Téléphone : un tableau par groupe
                 (Comportement, puis Audio), chacun avec son Total en tête : les deux totaux se voient sans défiler ═══ -->
            <section v-if="caseCells || !R.error" class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">Cas</h2>
                    <span class="ui-sec-sub" :title="baseSub?.tip || undefined">{{ cmpSub }}<template v-if="baseSub"> · {{ baseSub.t }}</template><template v-if="f.case.length"> · tous les cas</template></span>
                </div>
                <div v-for="t in caseTables" :key="t.key" class="ui-card" :class="R.loading && caseCells && 'ui-dim'">
                    <ScrollBox>
                        <table class="ui-table grouped cases-t" :style="narrow ? { minWidth: `${t.cols.length * 98}px` } : null">
                            <thead>
                                <tr class="grp">
                                    <th v-if="t.cols[0].k === 'total'" class="ge" />
                                    <th v-if="t.cols.some((c) => c.k === 'behaviour')" class="g gs" :colspan="BEHAVIOUR.length + 1" title="Ce que l'agent a fait, à écouter pour juger"><span class="gl-t">Comportement</span></th>
                                    <th v-if="t.cols.some((c) => c.k === 'audio')" class="g gs gl" colspan="3" :title="CASES.audio.tip"><span class="gl-t">Audio</span></th>
                                </tr>
                                <tr>
                                    <!-- Filtre Cas actif : la colonne du cas choisi en --tx (celle qui correspond à la liste) -->
                                    <th v-for="col in t.cols" :key="col.k" class="w2" :class="[col.cls, f.case.includes(col.k) && 'on']" :title="col.tip"><template v-for="(l, j) in hl(col.label)" :key="j">{{ j ? ' ' : '' }}<span class="hp">{{ l }}</span></template></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="r-plain">
                                    <template v-if="caseCells">
                                        <td v-for="col in t.cols" :key="col.k" :class="[col.cls, isNil(caseCells[col.i].v) && 'zero']" :title="caseCells[col.i].tip">
                                            <!-- Le nombre, sa part, puis la valeur brute de la période comparée (l'écart de la part : infobulle) ;
                                                 chaque ligne garde sa hauteur, vide ou non : les trois lignes au même y dans toutes les colonnes -->
                                            <div class="v">{{ caseCells[col.i].v }}</div>
                                            <div class="sub">{{ caseCells[col.i].p || ' ' }}</div>
                                            <div class="d" :class="isNil(caseCells[col.i].pv) && 'nil'">{{ caseCells[col.i].pv || ' ' }}</div>
                                        </td>
                                    </template>
                                    <td v-for="col in t.cols" v-else :key="col.k" :class="col.cls"><div class="v"><div class="ui-sk sk-v" /></div><div class="sub">&nbsp;</div><div class="d" /></td>
                                </tr>
                            </tbody>
                        </table>
                    </ScrollBox>
                </div>
            </section>

            <!-- ═══ Appels : la liste ou le classement, en Comportement ou en Audio (erreur sans données : le message seul) ═══ -->
            <section v-if="D || !R.error" class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">{{ f.tab === 'agents' ? 'Agents' : 'Appels' }}</h2>
                    <span class="ui-sec-sub">{{ f.tab === 'agents' ? rankSub : listSub }}</span>
                    <div class="ui-sec-tools">
                        <button v-if="f.tab === 'calls' && L?.newer" type="button" class="ui-more" :title="`Arrivés depuis le chargement de la liste, ${what} ; pas encore dans la liste ni dans son nombre (le bloc Cas, lui, est à jour)`" @click="showNewer">{{ plural(L.newer, 'nouvel appel', 'nouveaux appels') }}<ChevronRight :size="14" :stroke-width="2" /></button>
                        <button v-else-if="f.tab === 'calls' && otherView" type="button" class="ui-more" @click="f.view = otherView.view">{{ otherView.text }}<ChevronRight :size="14" :stroke-width="2" /></button>
                        <SearchField v-if="f.tab === 'calls'" v-model="qInput" class="q" :placeholder="searchHint[0]" :label="searchHint[1]" />
                        <SearchField v-else v-model="agentQ" class="q" placeholder="Agent" label="Rechercher un agent dans le classement" />
                        <div class="segs">
                            <div class="ui-seg" role="group" aria-label="Cas">
                                <button type="button" :class="f.view === 'behaviour' && 'on'" title="Signalé, raccroché, liste noire, transferts : ce que l'agent a fait" @click="f.view = 'behaviour'">Comportement</button>
                                <button type="button" :class="f.view === 'audio' && 'on'" :title="CASES.audio.tip" @click="f.view = 'audio'">Audio</button>
                            </div>
                            <div class="ui-seg" role="group" aria-label="Affichage">
                                <button type="button" :class="f.tab === 'calls' && 'on'" title="Un appel par rangée" @click="f.tab = 'calls'">Liste</button>
                                <button type="button" :class="f.tab === 'agents' && 'on'" title="Les agents qui reviennent le plus" @click="f.tab = 'agents'">Par agent</button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Liste des appels : mêmes colonnes au même endroit dans les deux vues (largeurs fixes) -->
                <div v-if="f.tab === 'calls'" class="ui-card" :data-shot="rows.length ? 'appel' : null" data-shot-click="tr.r-link >> nth=0">
                    <ListTable v-model:sort="listSort" :cols="listCols" :rows="D ? rows : null" fixed link :busy="R.loading" :empty="emptyText" :skeleton="8" :pager="listPager" :per-pages="[50, 100, 250]" @row="openCall($event.id)" @page="(n) => (f.page = n)" @per-page="(n) => (f.per_page = n)">
                        <template #c-play="{ r: c }">
                            <div class="rec">
                                <button v-if="hasRecord(c)" type="button" class="ui-btn icon sm" :class="player.isCurrent(c.id) && 'on'" :title="player.isPlaying(c.id) ? 'Pause (espace)' : 'Écouter'" :aria-label="player.isPlaying(c.id) ? 'Pause' : 'Écouter'" @click.stop="listen(c)">
                                    <Pause v-if="player.isPlaying(c.id)" :size="13" :stroke-width="2.4" />
                                    <Play v-else :size="13" :stroke-width="2.4" />
                                </button>
                                <span v-else class="v" title="Pas d'enregistrement">—</span>
                            </div>
                        </template>
                        <template #c-at="{ r: c }">
                            <div class="v num" :title="heard.has(c.id) ? 'Écouté sur ce poste' : undefined">{{ when(c.at) }}<Check v-if="heard.has(c.id)" :size="12" :stroke-width="2.4" class="heard" aria-label="Écouté sur ce poste" /></div>
                            <!-- Téléphone : l'agent dessous, puis son centre sur sa ligne, jamais coupé (comme la colonne Agent) -->
                            <template v-if="narrow">
                                <div class="sub cut" data-ui-ok :title="ag(c.agent) || undefined">{{ ag(c.agent) ?? '—' }}</div>
                                <div v-if="!oneCenter && c.agent && centerName[c.center]" class="sub">{{ centerName[c.center] }}</div>
                            </template>
                        </template>
                        <template #c-agent="{ r: c }">
                            <div class="v cut" data-ui-ok>{{ ag(c.agent) ?? '—' }}</div>
                            <div v-if="!oneCenter && c.agent" class="sub cut" data-ui-ok>{{ centerName[c.center] ?? '' }}</div>
                        </template>
                        <template #c-case="{ r: c }">
                            <!-- Téléphone : le cas (seulement s'il diffère du filtre) et les autres cas, puis le motif seul, en entier, dessous -->
                            <template v-if="narrow">
                                <div class="v wrap" :title="c.mc.more || undefined"><template v-if="caseLine(c).k"><span class="ck">{{ caseLine(c).k }}</span></template><template v-else>{{ caseLine(c).m || '—' }}</template><span v-if="c.others" class="oth-n"> +{{ c.others }}</span></div>
                                <div v-if="caseLine(c).k && caseLine(c).m" class="sub wrap">{{ caseLine(c).m }}</div>
                            </template>
                            <div v-else class="v" :title="[c.mc.main && c.mc.main.key !== 'audio' ? `${CASES[c.mc.main.key].label} : ${motif(c.mc.main, c)}` : '', c.mc.more].filter(Boolean).join('\n') || undefined"><span class="one"><span class="cut" data-ui-ok><span v-if="caseLine(c).k" class="ck">{{ caseLine(c).k }}</span><template v-if="caseLine(c).k && caseLine(c).m"> · </template>{{ caseLine(c).m }}</span><span v-if="c.others" class="oth cut" data-ui-ok>{{ narrow ? `+${c.others}` : `+ ${c.others}` }}</span></span></div>
                        </template>
                        <template #c-caller="{ r: c }">
                            <div class="v num cut" data-ui-ok :title="c.callerBlacklisted ? 'Inscrit sur la liste noire aujourd\'hui' : undefined">{{ formatPhone(c.caller) }}<span v-if="c.callerBlacklisted" class="ui-muted"> · liste noire</span></div>
                        </template>
                        <template #c-brand="{ r: c }">
                            <div class="v cut" data-ui-ok :title="c.brand || undefined">{{ c.brand || '—' }}</div>
                        </template>
                        <template #c-dur="{ r: c }">
                            <div class="v" :title="durTip(c)">{{ durAgent(c) }}</div>
                        </template>
                    </ListTable>
                </div>

                <!-- Classement des agents : pleine largeur, comme la liste (le bloc ne change pas de largeur à la bascule) -->
                <div v-else class="ui-card">
                    <ListTable v-model:sort="rankSort" :cols="rankCols" :rows="D ? ranking : null" fixed link :busy="R.loading" :empty="rankEmpty" :skeleton="8" :row-tip="(r) => `Voir les appels de ${ag(r.agent)}`" @row="pickAgent($event.agent)">
                        <template #c-agent="{ r }">
                            <div class="v cut" data-ui-ok>{{ ag(r.agent) }}</div>
                            <div v-if="!oneCenter" class="sub cut" data-ui-ok>{{ centerName[r.center] ?? '' }}</div>
                        </template>
                        <template #c-part="{ r }">
                            <div class="v" :title="rankD(r.src).tip">{{ r.part }}</div>
                            <div class="d" :class="rankD(r.src).c === '—' && 'nil'" :title="rankD(r.src).tip">{{ rankD(r.src).c }}</div>
                        </template>
                    </ListTable>
                </div>
            </section>
        </div>

        <!-- ═══ Fenêtre d'un appel ═══ -->
        <DetailDialog v-model:open="dlg.open" :title="dlgTitle" :sub="dlgSub" link>
            <template #actions>
                <!-- Ordre et forme de la fiche d'Appels : ‹ ›, Copier le lien, Ouvrir la page (icônes) ; Écouter, l'action propre à la page,
                     avant, en largeur fixe (« Écouter » / « Pause ») : ‹ › ne bougent jamais d'un appel à l'autre. L'enregistrement est connu
                     par la rangée cliquée : Écouter marche dès l'ouverture, en chargement et en erreur -->
                <button type="button" class="ui-btn" :disabled="!head || !hasRecord(head)" :aria-label="head && player.isPlaying(head.id) ? 'Pause' : 'Écouter'" :class="head && player.isCurrent(head.id) && 'on'" :title="head && !hasRecord(head) ? 'Pas d\'enregistrement' : 'Écouter (espace)'" @click="listen(head)">
                    <Pause v-if="head && player.isPlaying(head.id)" :size="14" :stroke-width="2.2" /><Play v-else :size="14" :stroke-width="2.2" /><span class="swap"><span :class="head && player.isPlaying(head.id) && 'off'">Écouter</span><span :class="!(head && player.isPlaying(head.id)) && 'off'">Pause</span></span>
                </button>
                <button type="button" class="ui-btn icon" :disabled="!canPrev" title="Appel précédent (J)" aria-label="Appel précédent" @click="step(-1)"><ChevronLeft :size="15" :stroke-width="2" /></button>
                <button type="button" class="ui-btn icon" :disabled="!canNext" title="Appel suivant (K)" aria-label="Appel suivant" @click="step(1)"><ChevronRight :size="15" :stroke-width="2" /></button>
                <a v-if="dlg.id" :href="`/calls?appel=${dlg.id}`" class="ui-btn icon" aria-label="Ouvrir la page de l'appel" title="Ouvrir la page de l'appel"><ExternalLink :size="14" :stroke-width="2" /></a>
            </template>
            <div v-if="dlg.missing" class="dlg-err"><Notice :text="`Aucun appel n° ${dlg.id}.`" :closable="false" /></div>
            <div v-else-if="dlg.error" class="dlg-err"><Notice tone="error" text="Impossible de charger l'appel." action="Réessayer" :closable="false" @act="openCall(dlg.id)" /></div>
            <!-- Deux colonnes, comme la fiche d'Appels (même largeur de fenêtre) : Cas et Déroulé côte à côte, Appelant dessous sur toute
                 la largeur. Titres et liens de section connus par la rangée cliquée : présents dès l'ouverture ; en chargement, des
                 lignes de faits à la forme du contenu -->
            <div v-else class="ui-dlg-cols" :aria-busy="!C || undefined">
                <!-- Cas -->
                <div class="part">
                    <h4 class="ui-dlg-h4">Cas
                        <span v-if="head?.agent" class="links">
                            <button type="button" class="ui-more" @click="pickAgent(head.agent); dlg.open = false">Appels à vérifier de {{ agentLabel(head.agent) }}<ChevronRight :size="14" :stroke-width="2" /></button>
                            <a class="ui-more" :href="`/agent-alerts?agent=${enc(head.agent)}&date=${parisDay(head.at)}`">Alertes de {{ agentLabel(head.agent) }}<ChevronRight :size="14" :stroke-width="2" /></a>
                        </span>
                    </h4>
                    <dl v-if="!C" class="ui-facts boxed stack">
                        <template v-for="n in 2" :key="n"><dt><div class="ui-sk sk-l" /></dt><dd><div class="ui-sk sk-f" :style="{ width: `${SK_W[n - 1]}px` }" /></dd></template>
                    </dl>
                    <dl v-else class="ui-facts boxed stack">
                        <template v-for="x in C.cases" :key="x.key">
                            <dt :title="CASES[x.key].tip">{{ CASES[x.key].label }}</dt>
                            <dd :class="motif(x, C) === '—' && 'nil'" :title="x.key === 'reported' || x.key === 'hangup' ? motifCode(x.detail) : undefined">{{ motif(x, C) }}<template v-if="x.key === 'against' && C.duration_transfer != null"> · transfert de {{ formatDuration(C.duration_transfer) }}</template></dd>
                            <template v-if="x.key === 'recall'">
                                <dt>Appel précédent</dt>
                                <dd v-if="dlg.data.previous" class="prev">
                                    <span>{{ dateTime(dlg.data.previous.at) }} · {{ ag(dlg.data.previous.agent) ?? '—' }}</span>
                                    <button v-if="hasRecord(dlg.data.previous)" type="button" class="ui-btn icon sm" :class="player.isCurrent(dlg.data.previous.id) && 'on'" title="Écouter" @click="listen(dlg.data.previous)"><Pause v-if="player.isPlaying(dlg.data.previous.id)" :size="13" :stroke-width="2.4" /><Play v-else :size="13" :stroke-width="2.4" /></button>
                                </dd>
                                <dd v-else class="ui-muted">Aucun appel de ce numéro pour cette marque dans les 48 h</dd>
                            </template>
                            <template v-if="x.key === 'audio' && dlg.data.quality">
                                <dt>Réseau pendant l'appel</dt>
                                <dd v-if="network.length"><template v-for="(t, i) in network" :key="i"><br v-if="i" />{{ t }}</template></dd>
                                <dd v-else class="nil">—</dd>
                            </template>
                        </template>
                        <template v-if="agentDay.length">
                            <dt>{{ ag(C.agent) }} ce jour‑là</dt>
                            <dd><template v-for="(t, i) in agentDay" :key="i"><br v-if="i" />{{ t }}</template></dd>
                        </template>
                    </dl>
                </div>

                <!-- Déroulé : ordre et mots de la fiche d'Appels (Attente, Avec l'agent, Transfert, Durée totale, Raccroché par) -->
                <div class="part">
                    <h4 class="ui-dlg-h4">Déroulé</h4>
                    <dl v-if="!C" class="ui-facts boxed stack">
                        <template v-for="n in flowRows" :key="n"><dt><div class="ui-sk sk-l" /></dt><dd><div class="ui-sk sk-f" :style="{ width: `${SK_W[n - 1]}px` }" /></dd></template>
                    </dl>
                    <!-- Aucune durée ni fin enregistrée : une phrase, pas un cadre de « — » (P5) -->
                    <p v-else-if="noFlow" class="ui-note none" :title="C.unfinished && !isToday(C) ? NO_TOTAL_TIP : undefined">{{ C.unfinished && isToday(C) ? "Durées à la fin de l'appel." : 'Durée totale non reçue.' }}</p>
                    <dl v-else class="ui-facts boxed stack">
                        <dt>Attente</dt><dd :class="!parts.total && 'nil'" :title="!parts.total && C.unfinished ? unfinishedTip(C) : undefined">{{ parts.total ? formatDuration(parts.wait) : '—' }}</dd>
                        <dt>Avec l'agent</dt><dd :class="durAgent(C) === '—' && 'nil'" :title="durTip(C)">{{ durAgent(C) }}</dd>
                        <dt>Transfert</dt><dd :class="!C.duration_transfer && 'nil'">{{ C.duration_transfer ? formatDuration(C.duration_transfer) : '—' }}</dd>
                        <dt>Durée totale</dt><dd :class="!C.total_duration && 'nil'" :title="!C.total_duration && C.unfinished ? unfinishedTip(C) : undefined">{{ C.total_duration ? formatDuration(C.total_duration) : '—' }}</dd>
                        <!-- Raccroché par l'agent : le cas le dit déjà, et phone_agent_hangup fait foi (voxnode118, R4) ; le journal de l'appel
                             reste dans la page de l'appel -->
                        <template v-if="!isHangup"><dt>Raccroché par</dt><dd :class="!whoHangup && 'nil'">{{ whoHangup ?? '—' }}</dd></template>
                    </dl>
                </div>

                <!-- Appelant : mêmes liens et mêmes mots que la fiche d'Appels -->
                <div class="part wide">
                    <h4 class="ui-dlg-h4" :class="(!C || (C.caller && !dlg.data.blacklist && !hist.length)) && 'solo'">Appelant
                        <span v-if="!C" class="h4-sub"><span class="ui-sk sk-h" /></span>
                        <span v-else-if="C.caller" class="h4-sub">{{ plural(dlg.data.callerTotal, 'appel', 'appels') }} au total</span>
                        <span v-if="head?.caller" class="links">
                            <a class="ui-more" :href="`/calls?caller=${enc(head.caller)}`">Tous ses appels<ChevronRight :size="14" :stroke-width="2" /></a>
                            <a v-if="callerListed" class="ui-more" :href="`/blacklists?q=${enc(head.caller)}`" target="_blank" rel="noopener">Liste noire<ChevronRight :size="14" :stroke-width="2" /></a>
                            <button v-else-if="C" type="button" class="ui-more" @click="enrolling = true">Inscrire à la liste noire<ChevronRight :size="14" :stroke-width="2" /></button>
                        </span>
                    </h4>
                    <template v-if="C">
                        <dl v-if="dlg.data.blacklist" class="ui-facts boxed stack"><dt>Liste noire</dt><dd>{{ blacklistSince || 'oui' }}</dd></dl>
                        <p v-if="!C.caller" class="ui-note none">Numéro de l'appelant absent.</p>
                        <div v-else-if="hist.length" class="ui-tbox hist">
                            <ListTable :cols="histCols" :rows="hist" fixed :row-cls="(h) => h.self && 'self'">
                                <template #c-play="{ r: h }">
                                    <div class="rec">
                                        <button v-if="hasRecord(h)" type="button" class="ui-btn icon sm" :class="player.isCurrent(h.id) && 'on'" :title="player.isPlaying(h.id) ? 'Pause' : 'Écouter'" :aria-label="player.isPlaying(h.id) ? 'Pause' : 'Écouter'" @click="listen(h)"><Pause v-if="player.isPlaying(h.id)" :size="13" :stroke-width="2.4" /><Play v-else :size="13" :stroke-width="2.4" /></button>
                                        <span v-else class="v" title="Pas d'enregistrement">—</span>
                                    </div>
                                </template>
                                <template #c-when="{ r: h }"><div class="v num cut" data-ui-ok>{{ h.when }}</div></template>
                                <template #c-agentL="{ r: h }"><div class="v cut" data-ui-ok>{{ h.agentL }}</div></template>
                                <template #c-brand="{ r: h }"><div class="v cut" data-ui-ok :title="h.brand || undefined">{{ h.brand || '—' }}</div></template>
                                <template #c-dur="{ r: h }"><div class="v" :title="durTip(h)">{{ durAgent(h) }}</div></template>
                                <template #c-cases="{ r: h }">
                                    <div v-if="h.self" class="v">Cet appel</div>
                                    <div v-else class="v cut" data-ui-ok :title="h.cases.map((x) => `${CASES[x.key].label} : ${motif(x, h)}`).join('\n') || undefined">{{ h.cases.map((x) => CASES[x.key].one).join(', ') || '—' }}</div>
                                </template>
                            </ListTable>
                        </div>
                    </template>
                </div>
            </div>
        </DetailDialog>
        <BlacklistEnroll v-if="C?.caller" v-model:open="enrolling" :number="C.caller" @enrolled="onEnrolled" />

        <AudioBar>
            <template #actions>
                <button v-if="player.state.call && !(dlg.open && dlg.id === player.state.call.id)" type="button" class="ui-btn" data-shot="detail-lecteur" @click="openCall(player.state.call.id)">Détail</button>
            </template>
        </AudioBar>
    </AppLayout>
</template>

<style scoped>
.dlg-err { margin: 20px; }
.segs { display: flex; gap: 8px; }
/* En-tête coupé seulement là où le libellé le dit ; chaque morceau sur une ligne */
.hp { white-space: nowrap; }
/* Texte coupé sur une ligne, entier en infobulle : le texte passe à la ligne dans sa case et seule la première ligne se voit, terminée
   par « … » (rien ne déborde de la case, même pour la mesure) ; coupé au caractère, pas au mot, pour ne pas laisser de vide */
.cut { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 1; line-clamp: 1; overflow: hidden; white-space: normal; overflow-wrap: anywhere; word-break: break-all; }

/* Bloc Cas : colonnes de même largeur ; squelette à la forme du bloc chargé (valeur sur une ligne, écart dessous) */
.cases-t { table-layout: fixed; min-width: 900px; }
/* Filtre Cas actif : l'en-tête du cas choisi en --tx, les autres restent en --tx-3 */
.cases-t th.on { color: var(--tx); }
/* Téléphone : le tableau Audio sous celui du Comportement */
.ui-card + .ui-card { margin-top: 12px; }
.sk-v { width: 40px; height: 13px; margin: 3px 0 3px auto; }

/* Bouton ▶ d'une rangée : centré sur la première ligne (19 px), comme Appels ; hors de .v (coupé par « … » dans un tableau fixe) */
.rec { display: flex; align-items: center; height: 19px; }
/* Sans enregistrement : « — » centré dans la largeur du bouton (26 px), sur l'axe des ▶ voisins */
.rec > .v { width: 26px; text-align: center; }
/* Squelette de la colonne ▶ : la largeur du bouton */
.ui-card :deep(.lt-skr td.c-play .ui-sk) { width: 26px; }
/* Cas : le motif prend la place ; les autres cas de l'appel, en forme courte (« + Audio 3,4 »), calés à droite de la colonne, ne se
   coupent pas (« + Audi… » ne se lirait plus) */
.one { display: inline-flex; justify-content: space-between; gap: 12px; width: 100%; }
.one > .cut { flex: 0 1 auto; min-width: 0; }
.one > .oth { flex: none; max-width: 70%; color: var(--tx-3); }
/* Téléphone : cas et motif en entier, sur autant de lignes qu'il faut (fixcols coupe sinon par « … ») */
.ui-card :deep(td .v.wrap), .ui-card :deep(td .sub.wrap) { white-space: normal; overflow: visible; text-overflow: clip; overflow-wrap: anywhere; }
.oth-n { color: var(--tx-3); }
/* Écouté sur ce poste : une coche après l'heure, dans le gris des repères (l'heure garde sa couleur) */
.heard { display: inline; margin-left: 4px; vertical-align: -1px; color: var(--tx-3); }
:deep(td .v:has(> .heard)) { white-space: nowrap; }
.num { font-variant-numeric: tabular-nums; }

/* Fenêtre */
.ui-dlg-h4 .links { margin-left: auto; display: inline-flex; gap: 16px; }
.ui-dlg-h4 .links .ui-more { margin-left: 0; white-space: nowrap; }
.h4-sub { font-weight: 400; color: var(--tx-3); font-size: 13px; }
/* Deux colonnes de 488 px (comme la fiche d'Appels) : libellés à 170 px, la valeur garde 280 px */
.ui-facts { --facts-lw: 170px; }
.ui-facts + .ui-tbox, .ui-facts + .none { margin-top: 10px; }
/* Squelette de la fenêtre : un libellé et une valeur par ligne de fait (20 px) ; plus précis que le bloc unique de DetailDialog */
.ui-facts .ui-sk.sk-l { width: 60%; height: 12px; margin: 4px 0; }
.ui-facts .ui-sk.sk-f { max-width: 100%; height: 12px; margin: 4px 0; }
.h4-sub .ui-sk.sk-h { display: inline-block; width: 90px; height: 12px; margin: 0; vertical-align: -1px; }
/* Libellé réservé au plus long des deux (« Écouter » / « Pause », « Copier le lien » / « Lien copié ») : le bouton ne change pas de largeur */
.swap { display: inline-grid; justify-items: start; }
.swap > span { grid-area: 1 / 1; }
.swap > .off { visibility: hidden; }
/* Appelant sans historique ni liste noire : rien sous le titre, pas de marge réservée */
.ui-dlg-h4.solo { margin-bottom: 0; }
/* Historique : cet appel, grisé */
.hist :deep(tr.self td .v:not(.nil)) { color: var(--tx-3); }
.hist :deep(.ui-table) { width: 100%; }
.ui-facts .prev { display: flex; align-items: center; gap: 10px; }
@media (max-width: 900px) {
    .q { flex: 1 1 100%; }
    .ui-dlg-h4 { flex-wrap: wrap; }
    /* Liens de section : chacun sur une ligne entière, quitte à passer à la ligne entre eux */
    .ui-dlg-h4 .links { margin-left: 0; flex-basis: 100%; flex-wrap: wrap; row-gap: 6px; }
    /* Nom de groupe calé à gauche de sa plage et gardé visible au défilement (la plage dépasse l'écran) */
    /* Colonnes égales assez larges pour « Raccrochés » et « Transférés » (le tableau défile dans sa carte) */
    .cases-t { min-width: 980px; }
    .cases-t thead tr.grp th.g { text-align: left; }
    .cases-t thead tr.grp th.g .gl-t { position: sticky; left: var(--cell-x); display: inline-block; }
}
</style>
