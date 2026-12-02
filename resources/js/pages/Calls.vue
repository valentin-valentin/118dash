<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import { ChevronDown, ChevronLeft, ChevronRight, Columns3, Download, FileText, Pause, Play, RotateCw, SlidersHorizontal, Undo2, X } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import AudioBar from '@/components/kit/AudioBar.vue'
import DayStepper from '@/components/kit/DayStepper.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FilterPills from '@/components/kit/FilterPills.vue'
import ListPager from '@/components/kit/ListPager.vue'
import MonthStepper from '@/components/kit/MonthStepper.vue'
import Notice from '@/components/kit/Notice.vue'
import RangePill from '@/components/kit/RangePill.vue'
import RangeStepper from '@/components/kit/RangeStepper.vue'
import SearchField from '@/components/kit/SearchField.vue'
import WeekStepper from '@/components/kit/WeekStepper.vue'
import { isNil } from '@/components/kit/table'
import CallSheet from '@/components/calls/CallSheet.vue'
import { useFilters } from '@/composables/useFilters'
import { useUrlParam, writeParam } from '@/composables/useUrlParam'
import { isOn, play, player, skip, toggle } from '@/composables/useAudioPlayer'
import { colorOf } from '@/lib/entityColor'
import { hm } from '@/lib/format'
import { OUTCOMES, agentFull, carrierName, centerOf, formatDuration, formatPhone, hourMinute, isMasked, longDateTime, parisDay, shortDateTime, sheetHead } from '@/lib/calls'

/**
 * Appels : retrouver un appel (recherche par identifiant ou numéro, période, filtres), l'écouter, ouvrir sa fiche,
 * compter la sélection (ligne Total) et l'exporter. Plan : docs/refonte/appels/plan.md.
 * Une seule carte : la liste, avec sa ligne Total en tête. Lecteur en bas de page (kit/AudioBar), fiche en fenêtre.
 * Heures de Paris ; le jour d'aujourd'hui vient du serveur.
 */
const props = defineProps({
    centers: { type: Array, default: () => [] },
    today: { type: String, required: true },
    // Prénom de chaque agent (table agents) : « dedi031 Léontine », comme Alertes agents et À vérifier
    agentNames: { type: Object, default: () => ({}) },
    // Tarif facturé à l'appelant, € la minute (config/calls.php) : écrit dans les infobulles de Facturé
    clientRate: { type: Number, required: true },
})
const TODAY = props.today
const YEAR = TODAY.slice(0, 4)

// ─── Dates ────────────────────────────────────────────────────────────────────
const pad = (n) => String(n).padStart(2, '0')
const parse = (s) => new Date(`${s}T12:00:00`)
const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const addDays = (s, n) => { const d = parse(s); d.setDate(d.getDate() + n); return ymd(d) }
function isoWeek(s) {
    const d = parse(s)
    const t = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()))
    t.setUTCDate(t.getUTCDate() + 4 - (t.getUTCDay() || 7))
    return `${t.getUTCFullYear()}-W${pad(Math.ceil(((t - new Date(Date.UTC(t.getUTCFullYear(), 0, 1))) / 86400000 + 1) / 7))}`
}
function weekMonday(w) {
    const [y, n] = w.split('-W').map(Number)
    const jan4 = new Date(y, 0, 4, 12)
    const d = new Date(jan4)
    d.setDate(jan4.getDate() - ((jan4.getDay() + 6) % 7) + (n - 1) * 7)
    return ymd(d)
}
const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
const MS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const WDL = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi']
const dayText = (s) => { const d = parse(s); return `${s === TODAY ? "aujourd'hui" : `${WDL[d.getDay()]} ${d.getDate() === 1 ? '1er' : d.getDate()} ${MONTHS[d.getMonth()]}`}${s.slice(0, 4) !== YEAR ? ` ${s.slice(0, 4)}` : ''}` }
const short = (s) => { const d = parse(s); return `${d.getDate() === 1 ? '1er' : d.getDate()} ${MS[d.getMonth()]}${s.slice(0, 4) !== YEAR ? ` ${s.slice(0, 4)}` : ''}` }

// ─── Formats ──────────────────────────────────────────────────────────────────
// Séparateur des milliers : espace insécable ; l'espace fine de fr-FR (U+202F) disparaît presque en gras (« 1391 »)
const nf = (n, d = 0) => (n == null || Number.isNaN(Number(n)) ? '—' : Number(n).toLocaleString('fr-FR', { minimumFractionDigits: d, maximumFractionDigits: d }).replace(/\u202f/g, '\u00a0'))
const eur0 = (n) => (n == null ? '—' : `${nf(n).replace('-', '−')} €`)
const eur2 = (n) => (n == null ? '—' : `${nf(n, 2).replace('-', '−')} €`)
// Ligne Total : à l'euro à partir de 100 €, sinon au centime comme les rangées (0,02 € ne s'affiche pas « 0 € »)
const eurT = (n) => (n != null && Math.abs(n) < 100 ? eur2(n) : eur0(n))
const pc = (n, of) => (of ? `${nf((n / of) * 100, 1)}\u00a0%` : '—')
const clock = formatDuration
const plural = (n, one, many) => `${nf(n)} ${n > 1 ? many : one}`
const RATE = `${nf(props.clientRate, 2)} € la minute`

// ─── Anciennes adresses : traduites avant la lecture des filtres (favoris, autres pages) ─────────────────────────
// period=today|yesterday|7d|30d|custom (+ from, to), date_from/date_to (Service), caller/called, blacklist_id, phone_* = yes,
// min_duration ; call_id à 9 chiffres = un numéro (recherche du haut)
;(function migrate() {
    const p = new URLSearchParams(window.location.search)
    const before = p.toString()
    const per = p.get('period')
    const setRange = (a, b) => {
        p.delete('from'); p.delete('to'); p.delete('date_from'); p.delete('date_to')
        if (a === b) { p.set('period', 'day'); p.set('date', a) } else { p.set('period', 'range'); p.set('from', a); p.set('to', b) }
    }
    if (per === 'today') setRange(TODAY, TODAY)
    else if (per === 'yesterday') setRange(addDays(TODAY, -1), addDays(TODAY, -1))
    else if (per === '7d') setRange(addDays(TODAY, -6), TODAY)
    else if (per === '30d') setRange(addDays(TODAY, -29), TODAY)
    else if (per === 'custom' || (!per && (p.get('date_from') || p.get('from')))) setRange(p.get('from') || p.get('date_from') || TODAY, p.get('to') || p.get('date_to') || p.get('from') || p.get('date_from') || TODAY)
    else if (per === 'month' && !p.get('month')) p.set('month', TODAY.slice(0, 7))
    for (const k of ['caller', 'called']) {
        if (p.get(k)) {
            p.set('q', p.get(k))
            if (k === 'caller' && !p.get('period')) p.set('period', 'all')
            p.delete(k)
        }
    }
    const cid = p.get('call_id')
    if (cid && /^[1-9]\d{8,}$/.test(cid)) { p.set('q', cid); p.set('period', 'all'); p.delete('call_id') }
    const bl = p.get('blacklist_id')
    if (bl) { p.set('blacklisted', bl === 'none' ? 'no' : 'yes'); p.delete('blacklist_id') }
    const rem = { phone_agent_hangup: 'hangup', phone_reported_by_agent: 'reported', phone_cant_provide_service: 'cant' }
    const picked = Object.entries(rem).filter(([k]) => p.get(k) === 'yes').map(([, v]) => v)
    Object.keys(rem).forEach((k) => p.delete(k))
    if (picked.length) p.set('remark', picked.join(','))
    if (p.get('min_duration') === 'true') { p.set('duration_min', '10'); p.delete('min_duration') }
    if (p.get('has_recording') && p.get('has_recording') !== 'yes') p.delete('has_recording')
    if (p.toString() !== before) window.history.replaceState(window.history.state, '', `${window.location.pathname}${p.toString() ? `?${p}` : ''}`)
})()

// ─── Filtres (dans l'adresse) ─────────────────────────────────────────────────
const OUTCOME_OPTS = [
    // « Tous » : les transférés compris (court : la pastille l'écrit en entier, sans « … »)
    { value: 'answered', label: 'Tous les décrochés' },
    { value: 'lost', label: 'Non décrochés' },
    { value: 'transferred', label: 'Transférés' },
    { value: 'to_brand', label: 'Transférés à la marque' },
    { value: 'to_backup', label: 'Transférés au Backup' },
]
// Madagascar Remote compris (centre facultatif : ses agents comptent aussi dans Madagascar)
const CENTER_OPTS = computed(() => [...props.centers.map((c) => ({ value: c.key, label: c.label })), { value: 'none', label: 'Sans centre' }])
// Sur la ligne, par fréquence d'usage ; les autres dans « Plus de filtres »
const MAIN = computed(() => [
    { k: 'outcome', label: 'Résultat', fixed: OUTCOME_OPTS, single: true },
    { k: 'agent_name', label: 'Agent', opt: 'agents', search: true },
    { k: 'brand_name', label: 'Marque', opt: 'brands', search: true },
    { k: 'source_id', label: 'Source', opt: 'sources', groups: true },
    { k: 'center', label: 'Centre', fixed: CENTER_OPTS.value, single: true },
])
// Qualité audio : on y arrive surtout depuis la page Qualité (filtre déjà posé, donc visible) ; rangée sur une ligne à 1440 et 1280
const MORE = [
    { k: 'audio_quality', label: 'Qualité audio', fixed: [{ value: 'degraded', label: 'Dégradés (sous 3,1)' }, { value: 'measured', label: 'Mesurés' }, { value: 'unmeasured', label: 'Non mesurés' }], single: true },
    { k: 'carrier', label: 'Opérateur', opt: 'carriers' },
    { k: 'provider_id', label: 'Provider', opt: 'providers' },
    { k: 'company_id', label: 'Company', opt: 'companies' },
    { k: 'platform', label: 'Plateforme', fixed: [{ value: 'selfhosted', label: 'Notre serveur' }, { value: 'voxnode', label: 'Voxnode' }], single: true },
    { k: 'remark', label: "Remarque de l'agent", fixed: [{ value: 'hangup', label: "Raccroché par l'agent" }, { value: 'reported', label: "Signalé par l'agent" }, { value: 'cant', label: 'Service impossible à rendre' }] },
    { k: 'has_recording', label: 'Enregistrement', fixed: [{ value: 'yes', label: 'Avec enregistrement' }], single: true },
    { k: 'blacklisted', label: 'Liste noire', fixed: [{ value: 'yes', label: 'Appelant inscrit' }, { value: 'no', label: 'Appelant non inscrit' }], single: true },
]
const PILLS = [...['outcome', 'agent_name', 'brand_name', 'source_id', 'center'], ...MORE.map((x) => x.k)]
const DEFAULTS = {
    period: 'day', date: TODAY, week: isoWeek(TODAY), month: TODAY.slice(0, 7), from: addDays(TODAY, -6), to: TODAY,
    q: '', time_from: '', time_to: '',
    outcome: [], agent_name: [], brand_name: [], source_id: [], center: [], audio_quality: [],
    provider_id: [], company_id: [], carrier: [], platform: [], remark: [], has_recording: [], blacklisted: [],
    duration_min: '', duration_max: '',
    sort: 'called_at', dir: 'desc', page: 1, per_page: 50, cols: [],
}
const { filters: f } = useFilters(DEFAULTS, () => reload(), 250)
// Les identifiants et numéros restent des chaînes (useFilters lit « 0612 » ou « 12 » comme des nombres dans les listes)
PILLS.forEach((k) => (f[k] = f[k].map((v) => (k.endsWith('_id') ? Number(v) : String(v)))))
const options = reactive({ agents: [], brands: [], sources: [], providers: [], companies: [], carriers: [] })
const moreOpen = ref(false)
const moreActive = computed(() => MORE.filter((x) => f[x.k].length).length)
// Les pastilles de base restent à leur place (Durée juste après Centre) ; les autres viennent après
const MORE_FIELDS = computed(() => MORE.filter((x) => moreOpen.value || f[x.k].length))
const activeCount = computed(() => PILLS.filter((k) => f[k].length).length + (f.duration_min || f.duration_max ? 1 : 0) + (f.time_from ? 1 : 0))
function clearFilters() {
    PILLS.forEach((k) => (f[k] = []))
    f.duration_min = ''
    f.duration_max = ''
    f.time_from = ''
    f.time_to = ''
}

// ─── Période ──────────────────────────────────────────────────────────────────
const PERIODS = [{ k: 'day', label: 'Jour' }, { k: 'week', label: 'Semaine' }, { k: 'month', label: 'Mois' }, { k: 'range', label: 'Dates' }, { k: 'all', label: 'Toutes' }]
const period = computed(() => (f.period === 'all' && !f.q ? 'day' : f.period))
const range = computed(() => {
    switch (period.value) {
        case 'week': { const a = weekMonday(f.week); return { from: a, to: addDays(a, 6) } }
        case 'month': { const [y, m] = f.month.split('-').map(Number); return { from: `${f.month}-01`, to: ymd(new Date(y, m, 0, 12)) } }
        case 'range': return { from: f.from <= f.to ? f.from : f.to, to: f.to >= f.from ? f.to : f.from }
        case 'all': return null
        default: return { from: f.date, to: f.date }
    }
})
const periodText = computed(() => {
    const r = range.value
    if (!r) return 'toutes les dates'
    if (period.value === 'day') return dayText(r.from)
    if (period.value === 'month') return `${MONTHS[Number(f.month.slice(5)) - 1]} ${f.month.slice(0, 4)}`
    if (period.value === 'week') return `semaine du ${short(r.from)}`
    return `du ${short(r.from)} au ${short(r.to)}`
})
const isToday = computed(() => period.value === 'day' && f.date === TODAY)
let periodBeforeSearch = null
function choosePeriod(k) {
    if (k === 'all' && !f.q) return
    periodBeforeSearch = null
    f.period = k
}

// ─── Recherche : identifiant ou numéro (règles : CallController::lookup) ─────────
const text = ref(f.q)
const searchEl = ref(null)
const searchInfo = ref(null) // { kind, number?, digits? } : ce qui est cherché, pour le sous-titre
const searchMsg = ref('')
const searchErr = ref('')
const get = (url) => fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then((r) => {
    if (!r.ok) throw new Error(`HTTP ${r.status}`)
    return r.json()
})
const lookup = (q) => get(`/data/calls/lookup?q=${encodeURIComponent(q)}`)
async function submit() {
    clearTimeout(autoTimer)
    const v = text.value.trim()
    searchMsg.value = ''
    searchErr.value = ''
    if (!v) return clearSearch()
    let r
    try {
        r = await lookup(v)
    } catch (e) {
        searchErr.value = e.message
        return
    }
    if (r.kind === 'id') {
        text.value = ''
        if (f.q) clearSearch()
        f.period = 'day'
        f.date = r.day
        openCall(r.id, { fromSearch: true })
        searchMsg.value = ''
        return
    }
    if (r.kind === 'id_unknown') {
        searchMsg.value = r.voxnode ? "Aucun appel avec cet identifiant Voxnode : appel en cours ou pas encore enregistré, réessayez à la fin de l'appel." : `Aucun appel n° ${r.value}.`
        return
    }
    if (r.kind === 'short') {
        searchMsg.value = 'Tapez au moins 4 chiffres, un numéro complet ou un identifiant.'
        return
    }
    searchInfo.value = r
    showNumber(r)
    if (r.kind !== 'called' && f.period !== 'all') {
        periodBeforeSearch = f.period
        f.period = 'all'
    }
    f.q = v
}
// Numéro trouvé : écrit dans le champ comme dans la liste et la fiche (« 06 12 34 56 78 »), pas sous la forme saisie ou de l'adresse
function showNumber(r) {
    if ((r?.kind === 'caller' || r?.kind === 'called') && r.number) {
        clearTimeout(autoTimer)
        text.value = formatPhone(r.number)
    }
}
function clearSearch() {
    text.value = ''
    searchInfo.value = null
    searchMsg.value = ''
    searchErr.value = ''
    f.q = ''
    if (f.period === 'all') f.period = periodBeforeSearch ?? 'day'
    periodBeforeSearch = null
}
// Numéro complet ou identifiant Voxnode : la recherche part seule ; le reste sur Entrée
let autoTimer = null
watch(text, (v) => {
    clearTimeout(autoTimer)
    const s = v.trim()
    // Numéro de la recherche en cours, remis en forme : rien à relancer
    if (f.q && searchInfo.value?.number && s === formatPhone(searchInfo.value.number)) return
    searchMsg.value = ''
    searchErr.value = ''
    const d = s.replace(/[\s.\-()]/g, '')
    if (/^(0\d{9}|\+33\d{9}|0033\d{9})$/.test(d) || /^(pbx-)?[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(s)) autoTimer = setTimeout(submit, 400)
    if (!s && f.q) clearSearch()
})
const searchText = computed(() => {
    const s = searchInfo.value
    if (!f.q || !s) return ''
    if (s.kind === 'caller') return `appelant ${formatPhone(s.number)}`
    if (s.kind === 'called') return `numéro appelé ${formatPhone(s.number)}`
    if (s.kind === 'masked') return 'numéros masqués'
    if (s.kind === 'partial') return `numéros contenant ${s.digits}`
    return ''
})

// ─── Données ──────────────────────────────────────────────────────────────────
const list = reactive({ items: null, total: null, lastPage: 1, error: null, loading: false, at: null })
const sum = reactive({ data: null, error: null, loading: false })
function params(extra = {}) {
    const p = new URLSearchParams()
    const r = range.value
    if (r) { p.set('date_from', r.from); p.set('date_to', r.to) }
    if (r && f.time_from) { p.set('time_from', f.time_from); p.set('time_to', f.time_to) }
    if (f.q) p.set('q', f.q)
    PILLS.forEach((k) => f[k].length && p.set(k, f[k].join(',')))
    if (f.duration_min) p.set('duration_min', f.duration_min)
    if (f.duration_max) p.set('duration_max', f.duration_max)
    Object.entries(extra).forEach(([k, v]) => v != null && p.set(k, v))
    return p
}
let lastKey = ''
// Liste demandée en dernier (filtres, tri, page) : un changement qui ne la touche pas (colonnes) ne la relit pas
let listKey = ''
let seqL = 0
let seqS = 0
let pendingOpen = null
// Fiche ouverte par un lien (?appel=) : le serveur renvoie la page de la liste qui contient l'appel (CallController::data)
let locate = null
const listParams = () => params({ sort: f.sort, dir: f.dir, page: f.page, per_page: f.per_page }).toString()
function reload(force = false) {
    const key = params().toString()
    const changed = key !== lastKey
    if (changed && lastKey && f.page !== 1) {
        lastKey = key
        f.page = 1
        loadSummary()
        return
    }
    lastKey = key
    if (changed || force || listParams() !== listKey) loadList()
    if (changed || force) loadSummary()
}
async function loadList() {
    const n = ++seqL
    list.loading = true
    list.error = null
    listKey = listParams()
    const loc = locate
    try {
        const r = await get(`/data/calls?${params({ sort: f.sort, dir: f.dir, page: f.page, per_page: f.per_page, locate: loc })}`)
        if (n !== seqL) return
        if (loc) {
            locate = null
            // Page de l'appel : écrite dans les filtres sans relire la liste
            if (r.current_page !== f.page) { f.page = r.current_page; listKey = listParams() }
        }
        Object.assign(list, { items: r.items, total: r.total, lastPage: r.last_page ?? r.current_page, at: new Date() })
        nextTick(measurePads)
        if (loc) nextTick(() => document.querySelector(`tbody.rows tr[data-id="${loc}"]`)?.scrollIntoView({ block: 'center' }))
        if (pendingOpen && r.items.length) {
            const it = pendingOpen === 'first' ? r.items[0] : r.items[r.items.length - 1]
            pendingOpen = null
            openCall(it.id)
        }
    } catch (e) {
        if (n === seqL) { list.error = e.message; listKey = '' }
    } finally {
        if (n === seqL) list.loading = false
    }
}
async function loadSummary() {
    const n = ++seqS
    sum.loading = true
    sum.error = null
    try {
        const r = await get(`/data/calls/summary?${params()}`)
        if (n === seqS) sum.data = r
    } catch (e) {
        if (n === seqS) sum.error = e.message
    } finally {
        if (n === seqS) sum.loading = false
    }
}
const refresh = () => reload(true)
// Heure de Paris, comme toutes les heures de la page (un poste à Madagascar ou au Maroc n'est pas à l'heure de Paris)
const refreshedAt = computed(() => (list.at ? list.at.toLocaleTimeString('fr-FR', { timeZone: 'Europe/Paris', hour: '2-digit', minute: '2-digit' }) : ''))

// ─── Colonnes ─────────────────────────────────────────────────────────────────
const multiDay = computed(() => period.value !== 'day')
// g : groupe (filet .gs devant le premier visible des groupes 2 et suivants) ; opt : facultative (bouton Colonnes)
const COLS = [
    { k: 'time', label: 'Heure', g: 0, l: true, sort: 'called_at', tip: "Heure de Paris, début de l'appel ; la date complète en survolant" },
    { k: 'caller', label: 'Appelant', g: 0, l: true, sort: 'caller', tip: "Numéro du client ; dessous, son opérateur et s'il est inscrit à la liste noire" },
    { k: 'carrier', label: 'Opérateur', g: 0, l: true, opt: true, tip: "Opérateur de l'appelant" },
    { k: 'called', label: 'Numéro appelé', g: 0, l: true, tip: 'Numéro composé par le client ; dessous, sa source' },
    { k: 'provider', label: 'Provider', g: 0, l: true, opt: true },
    { k: 'company', label: 'Company', g: 0, l: true, opt: true },
    { k: 'outcome', label: 'Résultat', g: 0, l: true, tip: "Non décroché : aucun agent n'a décroché · Transféré au Backup : vers le service interne (01 84 13 15 72) · Transféré à la marque : vers le numéro de la marque · Décroché, durée totale non reçue : la plateforme n'a pas envoyé la durée totale (attente et durée totale inconnues) · En cours : appel pas encore fini, ou fini et pas encore compté" },
    { k: 'brand', label: 'Marque', g: 0, l: true, sort: 'brand_name', tip: "Marque demandée par le client, choisie par l'agent" },
    { k: 'agent', label: 'Agent', g: 0, l: true, sort: 'agent_name', tip: "Agent qui a décroché ; dessous, son centre (d'après son nom)" },
    { k: 'platform', label: 'Plateforme', g: 0, l: true, opt: true },
    { k: 'wait', label: 'Attente', g: 1, sort: 'wait', opt: true, tip: "Avant le décroché, accueil et attente imposée compris ; tout l'appel s'il n'est pas décroché. Total : moyenne des décrochés (des non décrochés si la sélection n'a qu'eux)" },
    { k: 'agentd', label: "Avec l'agent", g: 1, sort: 'duration_agent', tip: "Temps avec l'agent, mises en attente comprises ; ▶ : écouter (l'enregistrement ne contient pas les mises en attente). Total : moyenne des décrochés" },
    { k: 'transfer', label: 'Transfert', g: 1, sort: 'duration_transfer', opt: true, tip: "Temps après le transfert. Notre serveur : depuis le décroché de la marque, ou depuis la demande pour le Backup ; Voxnode : environ 75 s d'attente de mise en relation comprises. Total : moyenne des transférés" },
    { k: 'total', label: 'Durée totale', g: 1, sort: 'total_duration', tip: "Durée de tout l'appel, de l'arrivée au raccroché ; « — » : appel en cours, ou durée totale non reçue. Total : somme des durées, et dessous leur moyenne" },
    { k: 'billed', label: 'Facturé', g: 2, sort: 'billed', tip: `Montant facturé à l'appelant : ${RATE}, à la seconde, sur la durée totale de l'appel ; « — » : appel en cours, ou durée totale non reçue (hors du total). Total : somme facturée` },
    { k: 'ca', label: 'CA', g: 2, sort: 'payout', opt: true, tip: 'Ce que rapporte l’appel (un appel non décroché rapporte aussi)' },
    { k: 'reverse', label: 'Reverse', g: 2, sort: 'payout_source', opt: true, tip: 'Part reversée à la source ; « — » : aucun reverse enregistré (pas encore calculé, ou source sans reverse)' },
    { k: 'benefit', label: 'Bénéfice', g: 2, sort: 'benefit', tip: 'CA moins le reverse (un reverse pas encore enregistré compte pour 0, comme au Dashboard)' },
    { k: 'quality', label: 'Qualité audio', g: 3, sort: 'audio_quality', opt: true, tip: "Score audio du poste de l'agent, de 1 à 5 ; dégradé sous 3,1 (en rouge). Total : moyenne des mesurés" },
    { k: 'id', label: 'N°', g: 3, sort: 'id', opt: true, tip: "Identifiant de l'appel dans le panel" },
]
const OPT = COLS.filter((c) => c.opt)
// Menu Colonnes : mêmes groupes et même ordre que la fenêtre d'export (EXPORT_GROUPS)
const OPT_GROUPS = [
    { label: "L'appel", ks: ['id', 'platform'] },
    { label: 'Numéros', ks: ['carrier', 'provider', 'company'] },
    // Attente et Transfert : facultatives depuis l'ajout de Durée totale et Facturé (02/12), faute de place à 1 440 px ; Durée
    // totale = attente + avec l'agent + transfert, et le Résultat dit si l'appel a été transféré
    { label: 'Durées', ks: ['wait', 'transfer'] },
    { label: 'Argent', ks: ['ca', 'reverse'] },
    { label: 'Enregistrements et qualité', ks: ['quality'] },
].map((g) => ({ ...g, cols: g.ks.map((k) => OPT.find((c) => c.k === k)) }))
const narrow = ref(window.matchMedia('(max-width: 900px)').matches)
const mqNarrow = window.matchMedia('(max-width: 900px)')
const onNarrow = (e) => (narrow.value = e.matches)
const colsOpen = ref(false)
// Sélection de non décrochés seulement : Avec l'agent et Transfert y sont vides par définition ; CA et Reverse prennent
// leur place (ils expliquent le Bénéfice, souvent négatif : le 12/10, 934 € de CA pour 3 722 € de reverse)
const lostOnly = computed(() => f.outcome.length === 1 && f.outcome[0] === 'lost')
// Filtre Résultat qui ne garde qu'un résultat (Non décrochés, Transférés à la marque, au Backup) : la colonne redirait le filtre (P3)
const oneOutcome = computed(() => f.outcome.length === 1 && ['lost', 'to_brand', 'to_backup'].includes(f.outcome[0]))
// Recherche d'un appelant : son numéro (et son opérateur) est le même sur chaque ligne, déjà écrit dans le champ et au-dessus (P3)
const oneCaller = computed(() => !!f.q && searchInfo.value?.kind === 'caller')
const shown = computed(() => {
    // Qualité : affichée d'office quand le filtre Qualité audio est actif
    const on = COLS.filter((c) => {
        // Un non décroché n'a ni agent ni marque (vérifié : octobre, 17 010 non décrochés, aucun nom d'agent ni de marque)
        if (lostOnly.value && (c.k === 'agentd' || c.k === 'transfer' || c.k === 'agent' || c.k === 'brand')) return false
        if (oneOutcome.value && c.k === 'outcome') return false
        if (oneCaller.value && (c.k === 'caller' || c.k === 'carrier')) return false
        // Téléphone : l'appelant passe sous l'heure (sous-ligne de la colonne Heure), sa colonne n'est pas rendue
        if (narrow.value && c.k === 'caller') return false
        if (lostOnly.value && (c.k === 'ca' || c.k === 'reverse')) return true
        return !c.opt || f.cols.includes(c.k) || (c.k === 'quality' && f.audio_quality.length)
    })
    return on.map((c, i) => ({ ...c, gs: i > 0 && c.g !== on[i - 1].g, label: c.k === 'time' && multiDay.value ? 'Date' : c.label }))
})
// Colonnes facultatives qui élargissent le tableau au-delà de la largeur prévue (1 280 px)
// (seulement les facultatives : une ancienne adresse avec cols=total, colonne affichée d'office depuis le 02/12, n'élargit rien)
const extraWide = computed(() => f.cols.some((k) => OPT.some((c) => c.k === k) && k !== 'quality' && !(lostOnly.value && (k === 'ca' || k === 'reverse'))))

// Largeurs fixes (table-layout: fixed) : les colonnes ne bougent ni à l'arrivée des données, ni d'une page, d'un filtre ou
// d'une période à l'autre. Largeur du texte le plus long de chaque colonne, plus les retraits de la case, lus sur l'en-tête
// (ils changent sous 1 320 px). Heure : « 23:59 », le jour dessous (« 30 sept. 2025 » hors de l'année). Agent et prénom : « prepose994 Zouhour ». Numéro
// appelé : 10 chiffres, le plus long de la base (« 08 00 00 00 00 », 100,3 px). Attente : ses chiffres et son en-tête ;
// « moy. décrochés » de la ligne Total prend aussi la case d'Agent, toujours vide (totalCols) ; non décrochés seuls (ni
// Agent ni Marque) : la largeur de « moy. non décrochés ». Avec l'agent et Transfert : en-tête et « ▶ 29:58 » (bouton de 26 px, 6 px, 5 ch : 75 px, mesuré).
// Bénéfice : « CA 1 328 649 € », sous-ligne du Total (les appels sans reverse sont dans son infobulle depuis la finition :
// « 99 999 sans reverse » n'y est plus écrit), et « −1 234,56 € » en gras. Durée totale : en-tête, somme d'un mois
// (« 11 960 h 05 », octobre 2026) et « moy. 12:19 » dessous. Facturé : « 574 085 € » (octobre 2026) et « 23,97 € ». Marque n'a pas de largeur : elle prend le reste (revues.md,
// tour 3 de la page réelle ; mesures t4/widths.mjs).
const TEXT_W = { time: [52, 96, 80], caller: 108, called: 104, outcome: 140, agent: 136, wait: [46, 117], agentd: 76, transfer: 76, benefit: 96, quality: 104, ca: 64, reverse: 68, total: 84, billed: 72 }
const BRAND_MIN = 64
const cardW = ref(0)
const pads = ref({})
function measurePads() {
    const t = cardEl.value?.querySelector('table.calls')
    if (!t) return
    const p = {}
    for (const th of t.querySelectorAll('thead th')) {
        const k = th.className.match(/\bc-(\w+)/)?.[1]
        const cs = getComputedStyle(th)
        if (k) p[k] = parseFloat(cs.paddingLeft) + parseFloat(cs.paddingRight) + parseFloat(cs.borderLeftWidth)
    }
    const v = t.querySelector('tbody.rows td.c-agent .v'), d = t.querySelector('tbody.rows td.c-caller .d')
    // Police écrite en entier (la propriété raccourcie « font » est vide dans Chrome quand des variantes sont posées)
    const font = (el) => { const cs = getComputedStyle(el); return `${cs.fontStyle} ${cs.fontWeight} ${cs.fontSize} ${cs.fontFamily}` }
    if (v && !fonts.v) fonts.v = font(v)
    if (d && !fonts.d) fonts.d = font(d)
    if (JSON.stringify(p) !== JSON.stringify(pads.value)) pads.value = p
}
const colW = computed(() => {
    if (narrow.value || extraWide.value || !cardW.value) return null
    const out = {}
    let used = 0
    // Marque prend le reste ; sans Marque (non décrochés seulement), le Numéro appelé
    const rest = shown.value.some((c) => c.k === 'brand') ? 'brand' : 'called'
    for (const c of shown.value) {
        if (c.k === rest) continue
        const t = TEXT_W[c.k]
        // Heure : celle d'une heure (le jour est dessous) ; « 30 sept. 2025 » dessous quand la période sort de l'année en cours ;
        // appelant cherché (colonne Appelant masquée) : « 4 823 appels » du Total tient dans la case
        const w = c.k === 'time' ? t[oneCaller.value ? 1 : multiDay.value && !(range.value?.from.startsWith(YEAR) && range.value?.to.startsWith(YEAR)) ? 2 : 0] : c.k === 'wait' ? t[lostOnly.value ? 1 : 0] : t
        out[c.k] = w == null ? null : w + (pads.value[c.k] ?? 18)
        used += out[c.k] ?? 0
    }
    // Pas assez de place (colonne Qualité audio ajoutée, écran entre 1 320 et 1 440 px sur plusieurs jours) : Marque garde
    // sa largeur minimale et le tableau défile dans sa carte, comme avec les colonnes facultatives
    out[rest] = Math.max(BRAND_MIN + (pads.value[rest] ?? 18), Math.floor(cardW.value - used))
    out.over = used + out[rest] > cardW.value + 0.5
    return out
})
watch(shown, () => nextTick(measurePads))
const toggleCol = (k) => (f.cols = f.cols.includes(k) ? f.cols.filter((x) => x !== k) : [...f.cols, k])
function sortBy(c) {
    if (!c.sort) return
    if (f.sort === c.sort) f.dir = f.dir === 'asc' ? 'desc' : 'asc'
    else Object.assign(f, { sort: c.sort, dir: c.sort === 'brand_name' || c.sort === 'agent_name' || c.sort === 'caller' ? 'asc' : 'desc' })
}

// Défilement en largeur (colonnes ajoutées, petits écrans) : ombre de la colonne figée, fondu au bord droit
const cardEl = ref(null)
const scroll = reactive({ left: false, more: false })
function onScroll() {
    const b = cardEl.value
    if (!b) return
    // Seulement quand la carte défile vraiment (sur grand écran elle ne défile pas : overflow clip)
    cardW.value = b.clientWidth
    measurePads()
    const scrolls = /auto|scroll/.test(getComputedStyle(b).overflowX)
    scroll.left = scrolls && b.scrollLeft > 0
    scroll.more = scrolls && b.scrollLeft + b.clientWidth < b.scrollWidth - 1
}
let ro = null

// ─── Lignes ───────────────────────────────────────────────────────────────────
function rowOf(c) {
    const agent = Number(c.duration_agent) || 0
    const transfer = Number(c.duration_transfer) || 0
    const total = Number(c.total_duration) || 0
    const benefit = (Number(c.payout) || 0) - (Number(c.payout_source) || 0)
    const center = centerOf(c.agent_name, props.centers)
    const pending = c.outcome === 'pending'
    // Décroché dont la durée totale n'a jamais été reçue : ni attente ni durée totale
    const noTotal = !!c.no_total
    // 70 sur 70 le 19/10 : CA à 0 et reverse vide (CallController::moneyUncounted)
    const noMoney = noTotal && !Number(c.payout)
    const masked = isMasked(c.caller)
    const phone = masked ? 'Numéro masqué' : formatPhone(c.caller)
    return {
        id: c.id,
        c,
        phone,
        cells: {
            // Plusieurs jours : l'heure, le jour dessous en gris (« 14:05 » / « 12 oct. »), la colonne garde la largeur d'une heure
            // et la Marque la sienne. Téléphone : la date entière sur la ligne, la sous-ligne est le numéro de l'appelant
            time: narrow.value
                ? { v: multiDay.value ? `${dayTime(c.called_at)}${yearOf(c.called_at) ? ` ${yearOf(c.called_at)}` : ''}` : hourMinute(c.called_at), y: '', d: phone, tip: longDateTime(c.called_at) }
                : { v: hourMinute(c.called_at), y: multiDay.value ? `${dayOf(c.called_at)}${yearOf(c.called_at) ? ` ${yearOf(c.called_at)}` : ''}` : yearOf(c.called_at), d: phone, tip: longDateTime(c.called_at) },
            caller: { v: phone, d: f.cols.includes('carrier') ? '' : carrierName(c.carrier) ?? '', bl: c.blacklisted },
            // La source n'est pas redite quand elle porte le nom du numéro (« 118500 » sous « 118500 »)
            // La source dessous, la company et le provider portent leur couleur (carré .ui-sw), relevée avant toute coupe du nom
            called: { v: formatPhone(c.called), d: c.source && c.source.replace(/\s/g, '') !== formatPhone(c.called).replace(/\s/g, '') ? c.source : '', de: 'source', dc: colorOf('source', c.source) },
            company: { v: c.company ?? '—', e: c.company ? 'company' : null, ec: colorOf('company', c.company) },
            provider: { v: c.provider ?? '—', e: c.provider ? 'provider' : null, ec: colorOf('provider', c.provider) },
            outcome: pending
                // Fini mais pas encore compté : « décroché » si une durée avec l'agent est déjà là (la case d'à côté la montre)
                ? { v: 'En cours', d: c.live === 'ended' && agent ? LIVE_SUB.agent : LIVE_SUB[c.live] ?? '', tip: c.live === 'ended' ? 'Appel fini, durée totale pas encore reçue' : '' }
                // Décroché (phone_answered_at) dont la durée totale n'a pas été reçue : même mot dans la liste, la fiche et l'export
                : noTotal
                    ? c.outcome === 'kept'
                        ? { v: 'Décroché', d: NO_TOTAL, tip: NO_TOTAL_TIP }
                        : { v: OUTCOME_SHORT[c.outcome], d: OUTCOME_SUB[c.outcome], tip: `${OUTCOMES[c.outcome]} ; ${NO_TOTAL_TIP.toLowerCase()}` }
                    : { v: OUTCOME_SHORT[c.outcome], d: OUTCOME_SUB[c.outcome] || (c.phone_agent_hangup ? "raccroché par l'agent" : ''), tip: c.phone_agent_hangup && OUTCOME_SUB[c.outcome] ? "Raccroché par l'agent" : '' },
            // Transfert sans nom de marque enregistré : le numéro composé, pour savoir vers où
            brand: c.brand_name || !(c.outcome === 'brand' && c.brand_phonenumber)
                ? { v: c.brand_name || '—', tip: c.brand_name || '' }
                : { v: formatPhone(c.brand_phonenumber), num: true, tip: 'Nom de la marque non enregistré : numéro composé pour le transfert' },
            // Décroché (ou durée avec l'agent) sans nom d'agent : quelqu'un a répondu, « — » dirait le contraire
            agent: c.agent_name ? { v: agentFull(c.agent_name, props.agentNames), d: center?.label ?? '', tip: agentFull(c.agent_name, props.agentNames) } : answeredCall(c) ? { v: NO_AGENT, muted: true, tip: NO_AGENT_TIP } : { v: '—' },
            carrier: { v: carrierName(c.carrier) ?? '—' },
            platform: { v: c.platform === 'selfhosted' ? 'Notre serveur' : 'Voxnode', pf: c.platform === 'selfhosted' ? 'ours' : 'theirs' },
            wait: { v: pending || noTotal ? '—' : clock(Math.max(0, total - agent - transfer)), tip: noTotal ? NO_TOTAL_TIP : '' },
            // Une durée sans enregistrement : la case le dit au survol (tous les décrochés sont en principe enregistrés)
            agentd: { v: agent ? clock(agent) : '—', rec: agent && c.record_agent ? 'agent' : null, tip: agent && !c.record_agent ? "Pas d'enregistrement" : '' },
            transfer: { v: transfer ? clock(transfer) : '—', rec: transfer && c.record_transfer ? 'transfer' : null, tip: transfer && !c.record_transfer ? "Pas d'enregistrement" : '' },
            total: { v: pending || noTotal ? '—' : clock(total), tip: noTotal ? NO_TOTAL_TIP : '' },
            // Calculé par le serveur (CallController::billedOf) ; sans durée totale (en cours, non reçue) : « — »
            billed: { v: c.billed == null ? '—' : eur2(c.billed), tip: noTotal ? NO_TOTAL_TIP : '' },
            // En cours, ou décroché sans durée totale reçue et sans CA : l'argent n'est pas compté (comme les durées)
            ca: { v: pending || noMoney ? '—' : eur2(c.payout), tip: noMoney ? NO_MONEY_TIP : '' },
            reverse: { v: pending || noMoney || c.payout_source == null ? '—' : eur2(c.payout_source), tip: noMoney ? NO_MONEY_TIP : !pending && c.payout_source == null ? 'Aucun reverse enregistré (pas encore calculé, ou source sans reverse)' : '' },
            benefit: { v: pending || noMoney ? '—' : eur2(benefit), strong: !pending && !noMoney, tip: noMoney ? NO_MONEY_TIP : '' },
            quality: { v: c.audio_quality == null ? '—' : nf(c.audio_quality, 1), neg: c.audio_quality != null && Number(c.audio_quality) < 3.1 },
            id: { v: String(c.id) },
        },
    }
}
// Résultat sur deux lignes, pour une colonne étroite : « Transféré » et dessous « au Backup » / « à la marque »
const OUTCOME_SHORT = { lost: 'Non décroché', kept: 'Décroché', brand: 'Transféré', backup: 'Transféré' }
const OUTCOME_SUB = { brand: 'à la marque', backup: 'au Backup', kept: 'sans transfert' }
const NO_TOTAL = 'durée totale non reçue'
const NO_AGENT = 'Nom non reçu'
const NO_AGENT_TIP = "Nom de l'agent non enregistré par la plateforme (l'appel a été décroché)"
const answeredCall = (c) => ['kept', 'brand', 'backup'].includes(c.outcome) || Number(c.duration_agent) > 0
const NO_TOTAL_TIP = "Durée totale non reçue de la plateforme : attente et durée totale inconnues, hors des moyennes du Total"
const NO_MONEY_TIP = 'Durée totale non reçue de la plateforme : CA pas compté'
// En cours (CallController::live) : avec l'agent, en attente, ou fini et pas encore compté
const LIVE_SUB = { agent: 'décroché', waiting: 'en attente', ended: 'durées à venir' }
// Plusieurs jours : « 12 oct. 14:05 » (Qualité) ; hors de l'année en cours, l'année dessous, en gris (même largeur de colonne)
const dayOf = (v) => new Date(v).toLocaleDateString('fr-FR', { timeZone: 'Europe/Paris', day: 'numeric', month: 'short' })
const dayTime = (v) => `${dayOf(v)} ${hourMinute(v)}`
const yearOf = (v) => {
    const y = new Date(v).toLocaleDateString('fr-FR', { timeZone: 'Europe/Paris', year: 'numeric' })
    return y !== YEAR ? y : ''
}
// Largeurs fixes : un nom trop long est coupé « … » à la largeur de sa colonne (mesuré, police de la case), entier dans
// l'infobulle. Sans largeurs fixes (téléphone, colonnes ajoutées) : coupé au nombre de signes, comme avant.
const fonts = reactive({ v: '', d: '' })
const cv2d = document.createElement('canvas').getContext('2d')
function fit(s, px, font) {
    if (!s || !px || !font) return s
    cv2d.font = font
    if (cv2d.measureText(s).width <= px) return s
    let n = s.length
    while (n > 1 && cv2d.measureText(`${s.slice(0, n).trimEnd()}…`).width > px) n--
    return `${s.slice(0, n).trimEnd()}…`
}
function splitNumber(s, px, font) {
    cv2d.font = font
    if (cv2d.measureText(s).width <= px) return [s, '']
    const g = s.split(' ')
    let n = g.length - 1
    while (n > 1 && cv2d.measureText(g.slice(0, n).join(' ')).width > px) n--
    return [g.slice(0, n).join(' '), g.slice(n).join(' ')]
}
// Carré de couleur devant un nom de source (.ui-sw : 8 px + 9 px d'écart), retiré de la place du nom
const SW_W = 17
const cut = (s, n) => (s && s.length > n ? `${s.slice(0, n - 1).trimEnd()}…` : s)
const rows = computed(() => {
    const w = colW.value
    const inner = (k) => (w?.[k] ? w[k] - (pads.value[k] ?? 18) - 2 : 0)
    return (list.items ?? []).map((c) => {
        const r = rowOf(c)
        const x = r.cells
        if (w && fonts.v) {
            // Un numéro n'est jamais coupé : trop long pour la case, il passe à la ligne entre deux groupes de chiffres
            if (x.brand.num) {
                const [a, b] = splitNumber(x.brand.v, inner('brand'), fonts.v)
                x.brand.v = a
                x.brand.d = b
                x.brand.cont = !!b
            } else x.brand.v = fit(x.brand.v, inner('brand'), fonts.v)
            x.agent.v = fit(x.agent.v, inner('agent'), fonts.v)
            x.called.v = fit(x.called.v, inner('called'), fonts.v)
            x.agent.d = fit(x.agent.d, inner('agent'), fonts.d)
            x.called.d = fit(x.called.d, inner('called') - SW_W, fonts.d)
            cv2d.font = fonts.d
            x.caller.d = fit(x.caller.d, inner('caller') - (x.caller.bl ? cv2d.measureText(`${x.caller.d ? ' · ' : ''}liste noire`).width : 0), fonts.d)
        } else if (fonts.v) {
            // Sans largeurs fixes (téléphone, colonnes ajoutées), le tableau défile en largeur : l'agent reste entier, la
            // marque est coupée à 115 px (mesurée, police de la case), entière dans l'infobulle ; un numéro n'est pas coupé
            if (!x.brand.num) x.brand.v = fit(x.brand.v, 115, fonts.v)
        } else {
            x.brand.v = cut(x.brand.v, 17)
        }
        return r
    })
})

// ─── Ligne Total ──────────────────────────────────────────────────────────────
const totals = computed(() => {
    const s = sum.data
    if (!s) return null
    const byOutcome = f.outcome.length > 0
    const live = s.pending ? ` ; ${plural(s.pending, 'appel en cours', 'appels en cours')}, sans résultat encore` : ''
    // Attente : moyenne des décrochés ; une sélection de non décrochés seulement (filtre Non décrochés, lien de Service) : la leur
    const onlyLost = !s.answered && s.lost > 0
    // Décrochés sans durée totale reçue : hors des moyennes d'attente et de durée totale (CallController::SQL_NO_TOTAL)
    const noTot = s.no_total ? ` (${plural(s.no_total, 'appel décroché', 'appels décrochés')} sans durée totale reçue n'y ${s.no_total > 1 ? 'sont' : 'est'} pas)` : ''
    const noRev = s.no_reverse ? `${plural(s.no_reverse, 'appel', 'appels')} sans reverse enregistré, compté${s.no_reverse > 1 ? 's' : ''} à 0 (pas encore calculé, ou source sans reverse)` : ''
    const noMoney = s.no_total ? `${plural(s.no_total, 'décroché', 'décrochés')} sans durée totale reçue : CA pas compté` : ''
    // Sous-ligne du Bénéfice : le CA (montré d'office, réponse à « combien ça a rapporté »), sauf si sa colonne est affichée ;
    // les appels sans reverse (comptés à 0) sont dans l'infobulle, avec la définition
    const benefitSub = shown.value.some((c) => c.k === 'ca') ? '' : `CA ${eurT(s.payout)}`
    const rounded = [s.payout, s.payout_source].some((n) => Math.abs(n ?? 0) >= 100)
    // Les trois durées : « moy. » sous chacune. La base n'est écrite que sous Attente, la seule durée qu'ont aussi les non
    // décrochés ; Avec l'agent n'existe que pour les décrochés, Transfert que pour les transférés (« — » sur les autres lignes)
    return {
        time: { v: 'Total', d: plural(s.calls, 'appel', 'appels') },
        // Filtre Résultat actif : la case redirait le filtre (P3), elle reste vide
        // Filtre Tous les décrochés : combien ont été transférés ; filtre Transférés : combien à la marque (le détail en infobulle)
        outcome: f.outcome[0] === 'answered'
            ? { v: nf(s.transferred), d: `transféré${s.transferred > 1 ? 's' : ''}\u00a0· ${pc(s.transferred, s.answered)}`, tip: `${nf(s.transferred)} transférés sur ${nf(s.answered)} décrochés : ${nf(s.transferred - s.backup)} à la marque, ${nf(s.backup)} au Backup${live}` }
            : f.outcome[0] === 'transferred'
                ? { v: nf(s.transferred - s.backup), d: `à\u00a0la\u00a0marque\u00a0· ${pc(s.transferred - s.backup, s.transferred)}`, tip: `${nf(s.transferred)} transférés : ${nf(s.transferred - s.backup)} à la marque, ${nf(s.backup)} au Backup${live}` }
                : byOutcome ? { v: '', d: '', tip: live.slice(3) } : { v: nf(s.lost), d: `non\u00a0décroché${s.lost > 1 ? 's' : ''}\u00a0· ${pc(s.lost, s.calls)}`, tip: `${nf(s.answered)} décrochés (${pc(s.answered, s.calls)} des appels)${s.no_total ? `, dont ${nf(s.no_total)} sans durée totale reçue` : ''}${live}` },
        wait: onlyLost
            ? { v: clock(s.avg_wait_lost), d: 'moy. non décrochés', tip: `Moyenne des ${nf(s.lost)} non décrochés : temps avant de raccrocher${noTot}` }
            : s.answered ? { v: clock(s.avg_wait_answered), d: 'moy. décrochés', tip: `Moyenne des ${nf(s.answered)} décrochés${noTot}${s.lost ? ` ; non décrochés : ${clock(s.avg_wait_lost)} en moyenne avant de raccrocher` : ''}` } : { v: '—', d: '' },
        // Base réelle : les décrochés qui ont une durée avec l'agent (2 455 des 2 467 le 19/10)
        agentd: s.with_agent ? { v: clock(s.avg_agent), d: 'moy.', tip: s.with_agent === s.answered ? `Moyenne des ${nf(s.answered)} décrochés` : `Moyenne des ${nf(s.with_agent)} décrochés qui ont une durée avec l'agent (sur ${nf(s.answered)})` } : { v: '—', d: '' },
        transfer: s.transferred
            ? { v: clock(s.avg_transfer), d: 'moy.', tip: `Moyenne des ${nf(s.transferred)} transférés, ${pc(s.transferred, s.answered)} des ${nf(s.answered)} décrochés : ${nf(s.backup)} au Backup, ${nf(s.transferred - s.backup)} à la marque` }
            : { v: '—', d: '' },
        // Somme des durées (« 216 h 40 », format des durées cumulées du kit), la moyenne dessous
        total: s.calls > (s.pending || 0) ? { v: hm(s.sum_total), d: `moy. ${clock(s.avg_total)}`, tip: `Somme des durées totales ; dessous, ${s.pending ? 'moyenne des appels finis' : 'moyenne des appels'}${noTot}` } : { v: '—', d: '' },
        billed: { v: eurT(s.billed), tip: `${hm(s.sum_total)} facturées à ${RATE}, à la seconde${Math.abs(s.billed) >= 100 ? ", montant arrondi à l'euro" : ''}${s.no_total || s.pending ? ` ; ${[s.no_total ? plural(s.no_total, 'décroché', 'décrochés') + ' sans durée totale reçue' : '', s.pending ? plural(s.pending, 'appel en cours', 'appels en cours') : ''].filter(Boolean).join(' et ')} : pas comptés` : ''}` },
        ca: { v: eurT(s.payout), tip: noMoney },
        reverse: { v: eurT(s.payout_source), tip: noRev },
        // Le Bénéfice dit d'où il vient, même quand CA et Reverse ne sont pas affichés ; infobulle : le calcul, puis les appels
        // sans reverse (comptés à 0 : 928 sur 3 501 le 19/10, 42 sur 4 823 le 12/10)
        benefit: { v: eurT(s.payout - s.payout_source), d: benefitSub, strong: true, tip: `CA ${eurT(s.payout)} − reverse ${eurT(s.payout_source)}${rounded ? ", montants arrondis à l'euro" : ''}${s.no_reverse ? ` ; ${noRev}` : ''}${noMoney ? ` ; ${noMoney}` : ''}` },
        quality: { v: s.avg_quality == null ? '—' : nf(s.avg_quality, 2), d: s.measured ? plural(s.degraded, 'dégradé', 'dégradés') : '', tip: `Moyenne des ${nf(s.measured)} appels mesurés` },
    }
})

// Cases qui portent un chiffre dans la ligne Total : seules à avoir une barre dans son squelette (les autres restent vides)
const TOTAL_KEYS = new Set(['time', 'outcome', 'wait', 'agentd', 'transfer', 'total', 'billed', 'ca', 'reverse', 'benefit', 'quality'])
// Filtre Résultat actif (sauf Décrochés et Transférés, qui y comptent les transferts) : la case Résultat du Total reste vide
const inTotal = (k) => TOTAL_KEYS.has(k) && !(k === 'outcome' && f.outcome.length && !['answered', 'transferred'].includes(f.outcome[0]))

// « Total / 4 823 appels » prend aussi la case vide de la colonne Appelant : la colonne Heure garde la largeur d'une heure
// (sur téléphone, la colonne Appelant est cachée : rien à fusionner)
const totalCols = computed(() => {
    const cols = shown.value.map((c) => ({ ...c, span: 1 }))
    if (!narrow.value && cols[1]?.k === 'caller') { cols[0].span = 2; cols.splice(1, 1) }
    // La moyenne d'attente et sa base (« moy. décrochés ») prennent aussi la case d'Agent, toujours vide dans le Total :
    // la colonne Attente garde la largeur de ses chiffres
    const a = cols.findIndex((c) => c.k === 'agent')
    if (a >= 0 && cols[a + 1]?.k === 'wait') { cols[a + 1] = { ...cols[a + 1], span: 2, gs: false }; cols.splice(a, 1) }
    return cols
})

// ─── Pagination ───────────────────────────────────────────────────────────────
const PER_PAGES = [50, 100, 250, 500]
const firstRow = computed(() => (f.page - 1) * f.per_page + 1)
const goPage = (n) => n >= 1 && n <= list.lastPage && (f.page = n)
// Pied (kit/ListPager) : seulement quand la liste est là ; sous le plus petit choix, ListPager se masque lui-même
const showPager = computed(() => !list.error && rows.value.length > 0)

// ─── Écoute depuis la liste ───────────────────────────────────────────────────
function listen(r, part) {
    const c = r.c
    const when = shortDateTime(c.called_at, YEAR)
    const title = `${r.phone} · ${agentFull(c.agent_name, props.agentNames) ?? ''}`
    const a = c.record_agent ? { key: `${c.id}-agent`, url: c.record_agent, title, sub: `${when} · ${Number(c.phone_duration_pause) > 0 ? 'sans mise en attente' : "avec l'agent"}`, callId: c.id } : null
    const t = c.record_transfer && Number(c.duration_transfer) > 0 ? { key: `${c.id}-transfer`, url: c.record_transfer, title, sub: `${when} · transfert`, callId: c.id } : null
    if (a && t) {
        a.alt = { label: 'Transfert', item: t }
        t.alt = { label: "Avec l'agent", item: a }
        a.next = t
    }
    play(part === 'agent' ? a : t)
}

// ─── Fiche d'un appel (fenêtre) ───────────────────────────────────────────────
const sheet = reactive({ open: false, id: null, title: 'Appel', sub: '', back: null, others: [] })
const sheetEl = ref(null)
// La fiche ouverte est dans l'adresse (?appel=, ancien nom call_id) : un lien copié ou un rechargement la rouvre, la liste
// montre son jour (identifiant inconnu : dans le champ de recherche, avec le message)
const urlCallId = useUrlParam('appel', () => (sheet.open ? sheet.id : null), { aliases: ['call_id'] })
function openCall(id, opts = {}) {
    if (opts.from) sheet.back = opts.from
    else if (!opts.keepBack) sheet.back = null
    Object.assign(sheet, { open: true, id, title: 'Appel', sub: '' })
    nextTick(() => document.querySelector('[role=dialog] .dlg-b')?.scrollTo(0, 0))
}
function onLoaded(d) {
    const c = d.call
    Object.assign(sheet, sheetHead(c, props.agentNames))
    // Avec les secondes, comme le titre : plusieurs appels de la même minute se suivent
    sheet.when = new Date(c.called_at).toLocaleTimeString('fr-FR', { timeZone: 'Europe/Paris' })
    sheet.others = (d.caller_calls ?? []).map((o) => o.id)
}
const idx = computed(() => (list.items ?? []).findIndex((c) => c.id === sheet.id))
const posText = computed(() => (idx.value >= 0 && list.total != null ? `${nf(firstRow.value + idx.value)} sur ${nf(list.total)}` : ''))
const canPrev = computed(() => idx.value > 0 || (idx.value === 0 && f.page > 1))
const canNext = computed(() => idx.value >= 0 && (idx.value < list.items.length - 1 || f.page < list.lastPage))
function step(d) {
    if (idx.value < 0) return
    const j = idx.value + d
    if (j >= 0 && j < list.items.length) return openCall(list.items[j].id)
    if (d > 0 && f.page < list.lastPage) { pendingOpen = 'first'; f.page++ }
    if (d < 0 && f.page > 1) { pendingOpen = 'last'; f.page-- }
}
function openOther(id) {
    openCall(id, { from: sheet.back ?? { id: sheet.id, when: sheet.when } })
}
function goBack() {
    const b = sheet.back
    sheet.back = null
    if (b) openCall(b.id, { keepBack: true })
}
function onRowClick(e, r) {
    if (e.target.closest('a, button')) return
    openCall(r.id)
}
function onTimeClick(e, r) {
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1) return // nouvel onglet : le navigateur s'en charge
    e.preventDefault()
    openCall(r.id)
}
watch(() => sheet.open, (o) => !o && (sheet.back = null))

// ─── Export CSV ───────────────────────────────────────────────────────────────
// Par thème, dans l'ordre de la liste ; mêmes mots que la liste et la fiche (en-têtes du fichier : CallController::EXPORT_COLUMNS)
const EXPORT_GROUPS = [
    { label: "L'appel", cols: [['id', 'N°'], ['called_at', 'Date'], ['outcome', 'Résultat'], ['platform', 'Plateforme'], ['voxnode_id', 'Identifiant de la plateforme'], ['who_hangup', 'Raccroché par'], ['remark', "Remarque de l'agent"], ['remark_reason', 'Motif']] },
    { label: 'Numéros', cols: [['caller', 'Appelant'], ['carrier', 'Opérateur'], ['blacklist', 'Liste noire'], ['called', 'Numéro appelé'], ['source', 'Source'], ['provider', 'Provider'], ['company', 'Company']] },
    { label: 'Agent et marque', cols: [['agent_name', 'Agent'], ['center', 'Centre'], ['brand_name', 'Marque'], ['brand_phonenumber', 'Numéro de transfert']] },
    { label: 'Durées', cols: [['wait', 'Attente'], ['duration_agent', "Avec l'agent"], ['duration_transfer', 'Transfert'], ['total_duration', 'Durée totale']] },
    { label: 'Argent', cols: [['billed', 'Facturé'], ['payout', 'CA'], ['payout_source', 'Reverse'], ['benefit', 'Bénéfice']] },
    { label: 'Enregistrements et qualité', cols: [['record_agent', 'Enregistrement agent'], ['record_transfer', 'Enregistrement transfert'], ['audio_quality', 'Qualité audio']] },
]
const EXPORT_COLS = EXPORT_GROUPS.flatMap((g) => g.cols)
const EXPORT_KEY = 'calls.export.v2'
const exp = reactive({ open: false, cols: EXPORT_COLS.map(([k]) => k) })
try {
    const saved = JSON.parse(localStorage.getItem(EXPORT_KEY) ?? 'null')
    if (Array.isArray(saved) && saved.length) exp.cols = saved.filter((k) => EXPORT_COLS.some(([x]) => x === k))
} catch {
    // stockage indisponible : toutes les colonnes
}
function setExport(cols) {
    exp.cols = cols
    try { localStorage.setItem(EXPORT_KEY, JSON.stringify(exp.cols)) } catch { /* sans stockage */ }
}
const toggleExport = (k) => setExport(exp.cols.includes(k) ? exp.cols.filter((x) => x !== k) : [...exp.cols, k])
// Exporter : seulement quand le Total est lu et non nul (on sait alors qu'il y a des appels)
// Liste ou total en erreur : le nombre d'appels exportés n'est pas sûr, Exporter attend un rechargement réussi
const canExport = computed(() => !!sum.data && !list.error && !sum.error && sum.data.calls > 0)
const exportSub = computed(() => [sum.data ? plural(sum.data.calls, 'appel', 'appels') : '', searchText.value, periodText.value, activeCount.value ? plural(activeCount.value, 'filtre', 'filtres') : ''].filter(Boolean).join(' · '))
function doExport() {
    const p = params({ columns: EXPORT_COLS.map(([k]) => k).filter((k) => exp.cols.includes(k)).join(',') })
    window.location.href = `/calls/export?${p}`
    exp.open = false
}

// ─── Sous-titre et états ──────────────────────────────────────────────────────
const blockSub = computed(() => {
    const parts = []
    if (searchText.value) parts.push(searchText.value)
    // Appelant cherché : son opérateur et la liste noire, dits une fois (colonne Appelant masquée)
    const it = list.items ?? []
    if (oneCaller.value && it.length) {
        const op = carrierName(it[0].carrier)
        if (op && it.every((c) => c.carrier === it[0].carrier)) parts.push(op)
        if (it[0].blacklisted) parts.push('liste noire')
    }
    // La période est dans le sélecteur ; elle n'est redite que pour qualifier une recherche
    if (searchText.value) parts.push(periodText.value)
    if (f.time_from && range.value) parts.push(`de ${f.time_from} à ${f.time_to}`)
    return parts.join(' · ')
})
const emptyText = computed(() => {
    if (searchInfo.value?.kind === 'masked') return 'Aucun appel masqué.'
    if (f.q) return `Aucun appel de ou vers ce numéro ${period.value === 'all' ? '' : periodText.value === "aujourd'hui" ? "aujourd'hui" : `(${periodText.value})`}.`.replace(' .', '.')
    if (activeCount.value) return 'Aucun appel avec ces filtres.'
    return { day: isToday.value ? "Aucun appel aujourd'hui." : 'Aucun appel ce jour.', week: 'Aucun appel cette semaine.', month: 'Aucun appel ce mois.', range: 'Aucun appel sur ces dates.' }[period.value] ?? 'Aucun appel.'
})

// ─── Clavier : « / » recherche ; Espace lecture ; ← → appel précédent / suivant (fiche ouverte) ; Maj + ← → ±10 s ─
function onKey(e) {
    const t = e.target
    const typing = t instanceof HTMLElement && (t.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName))
    if (typing) return
    // Petite fenêtre posée sur la fiche (inscription à la liste noire) : la page ne change pas d'appel derrière elle
    if (document.querySelector('[role=alertdialog]')) return
    if (e.key === '/' && !sheet.open) { e.preventDefault(); searchEl.value?.focus(); return }
    if (e.key === ' ' && player.item && (t === document.body || t?.tagName === 'TR')) { e.preventDefault(); toggle(); return }
    if ((e.key === 'ArrowLeft' || e.key === 'ArrowRight') && e.shiftKey && player.item) { e.preventDefault(); skip(e.key === 'ArrowLeft' ? -10 : 10); return }
    if ((e.key === 'ArrowLeft' || e.key === 'ArrowRight') && sheet.open && !e.metaKey && !e.altKey) { e.preventDefault(); step(e.key === 'ArrowLeft' ? -1 : 1) }
}
const onDoc = (e) => !e.target.closest('.cols') && (colsOpen.value = false)

onMounted(async () => {
    mqNarrow.addEventListener('change', onNarrow)
    ro = new ResizeObserver(onScroll)
    // Le cadre est retiré pendant une erreur de la liste : suivi à nouveau quand il revient
    watch(cardEl, (el, old) => {
        if (old) ro.unobserve(old)
        if (el) {
            ro.observe(el)
            if (el.firstElementChild) ro.observe(el.firstElementChild)
        }
    }, { immediate: true })
    document.addEventListener('keydown', onKey)
    document.addEventListener('mousedown', onDoc)
    if (f.q) lookup(f.q).then((r) => { searchInfo.value = r; showNumber(r) }).catch(() => {})
    if (urlCallId) {
        try {
            // « # » devant des chiffres : toujours un identifiant (9 chiffres et plus seraient lus comme un numéro)
            const r = await lookup(/^\d+$/.test(urlCallId) ? `#${urlCallId}` : urlCallId)
            if (r.kind === 'id') {
                f.period = 'day'
                f.date = r.day
                locate = r.id
                openCall(r.id)
            } else {
                // Dans le champ, comme une saisie : on voit ce qui a été cherché et on peut le corriger
                text.value = urlCallId
                await nextTick()
                clearTimeout(autoTimer)
                searchMsg.value = r.voxnode ? "Aucun appel avec cet identifiant Voxnode : appel en cours ou pas encore enregistré, réessayez à la fin de l'appel." : `Aucun appel n° ${urlCallId}.`
                writeParam('appel', null)
            }
        } catch { writeParam('appel', null) /* liste du jour */ }
    }
    reload(true)
    Object.assign(options, await get('/data/calls/filter-options').catch(() => ({})))
})
// ─── États de la page, pour les captures et les contrôles (ui:shots, ui:check) : hors production seulement ──────
// Rien n'est écrit en base. Jeu complet sur un jour passé sans recherche ni filtre (12/10, 19/10) ; aujourd'hui sans
// appel : chargement et erreur ; les autres adresses sont elles-mêmes des états (filtres, recherche, n° inconnu).
if (import.meta.env.DEV) {
    const sleep = (ms) => new Promise((r) => setTimeout(r, ms))
    const until = async (ok, ms = 60000) => { for (let t = 0; !ok(); t += 50) { if (t > ms) throw new Error('délai dépassé'); await sleep(50) } }
    // Après un changement de filtre (useFilters attend 250 ms) : liste et total relus
    const settle = async () => { await sleep(400); await until(() => !list.loading && !sum.loading); await nextTick() }
    const ready = () => until(() => list.items && sum.data && !list.loading)
    const firstWith = (pred) => { const r = rows.value.find(pred); if (!r) throw new Error('aucun appel pour cet état'); return r }
    const sheetLoaded = () => until(() => sheet.title !== 'Appel' && !document.querySelector('[role=dialog] .ui-sk'))
    const STATES = {
        chargement: async () => { await until(() => list.items); seqL++; seqS++; Object.assign(list, { items: null, loading: true }); Object.assign(sum, { data: null, loading: true }); await nextTick() },
        rechargement: async () => { await ready(); seqL++; list.loading = true; await nextTick() },
        erreur: async () => { await until(() => list.items); seqL++; Object.assign(list, { error: 'HTTP 500', loading: false }); await nextTick() },
        'erreur-total': async () => { await ready(); seqS++; Object.assign(sum, { data: null, error: 'HTTP 500', loading: false }); await nextTick() },
        filtres: async () => { await ready(); Object.assign(f, { outcome: ['answered'], center: [CENTER_OPTS.value[0].value], duration_min: '60' }); await settle() },
        'filtres-vide': async () => { await ready(); f.duration_min = '100000'; await settle() },
        'plus-de-filtres': async () => { await ready(); moreOpen.value = true; await nextTick() },
        colonnes: async () => { await ready(); colsOpen.value = true; await nextTick() },
        'colonnes-ajoutees': async () => { await ready(); f.cols = OPT.map((c) => c.k); await settle() },
        'tranche-horaire': async () => { await ready(); Object.assign(f, { time_from: '14:00', time_to: '14:30' }); await settle() },
        'recherche-numero': async () => { await ready(); text.value = firstWith((r) => !isMasked(r.c.caller)).c.caller; await nextTick(); await submit(); await settle() },
        // Le serveur ne répond pas à la recherche : rien n'est envoyé, l'erreur est posée comme après un échec réel
        'recherche-erreur': async () => { await ready(); text.value = '06 12 34'; await nextTick(); searchErr.value = 'HTTP 500'; await nextTick() },
        'recherche-inconnue': async () => { await ready(); text.value = '98765432'; await nextTick(); await submit(); await nextTick() },
        lecteur: async () => { await ready(); listen(rows.value.find((r) => r.c.record_agent && r.c.record_transfer && Number(r.c.duration_transfer) > 0) ?? firstWith((r) => r.c.record_agent), 'agent'); await until(() => player.item); await sleep(800) },
        // Le parcours réel : un appel, puis un autre de « Appels de ce numéro », puis le bouton de retour
        'fiche-retour': async () => {
            await ready()
            for (const r of rows.value.slice(0, 15)) {
                openCall(r.id)
                await sheetLoaded()
                if (sheet.others.length) break
            }
            if (!sheet.others.length) throw new Error('aucun appel avec d\'autres appels du numéro')
            const back = sheet.title
            openOther(sheet.others[0])
            await until(() => sheet.title !== back && sheet.title !== 'Appel')
            await sheetLoaded()
        },
        // Fiche en chargement, en erreur, appel supprimé entre la liste et l'ouverture (CallSheet.uiState)
        ...Object.fromEntries(['chargement', 'erreur', 'introuvable'].map((n) => [`fiche-${n}`, async () => { await ready(); openCall(rows.value[0].id); await sheetLoaded(); Object.assign(sheet, { title: 'Appel', sub: '' }); sheetEl.value.uiState(n); await nextTick() }])),
        'fiche-lecteur': async () => { await ready(); const r = firstWith((x) => x.c.record_agent); listen(r, 'agent'); openCall(r.id); await sheetLoaded(); await sleep(800) },
        // Inscrire l'appelant à la liste noire depuis la fiche : la petite fenêtre ouverte, rien d'envoyé
        'fiche-inscrire': async () => { await ready(); const r = firstWith((x) => !x.c.blacklisted && !isMasked(x.c.caller)); openCall(r.id); await sheetLoaded(); sheetEl.value.uiState('inscrire'); await nextTick() },
        // Fiche d'un appel qui a des cas à vérifier : la section « Cas » en tête (raccroché par l'agent, sinon audio ou liste noire)
        'fiche-cas': async () => { await ready(); const r = rows.value.find((x) => x.c.phone_agent_hangup) ?? firstWith((x) => x.c.blacklisted || (x.c.audio_quality != null && x.c.audio_quality < 3.6)); openCall(r.id); await sheetLoaded(); await until(() => document.querySelector('[role=dialog] [data-sheet-cases]')) },
        'export-rien-coche': async () => { await ready(); exp.cols = []; exp.open = true; await nextTick() },
    }
    onMounted(() => {
        const full = period.value === 'day' && f.date !== TODAY && !f.q && !activeCount.value && !urlCallId
        const set = full ? STATES : isToday.value && !f.q && !activeCount.value && !urlCallId ? { chargement: STATES.chargement, erreur: STATES.erreur } : {}
        window.__uiStates = Object.keys(set)
        window.__uiSetState = (name) => set[name]()
    })
    onBeforeUnmount(() => {
        delete window.__uiStates
        delete window.__uiSetState
    })
}
onBeforeUnmount(() => {
    ro?.disconnect()
    mqNarrow.removeEventListener('change', onNarrow)
    document.removeEventListener('keydown', onKey)
    document.removeEventListener('mousedown', onDoc)
})
</script>

<template>
    <Head title="Appels" />
    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <h1 class="ui-h1">Appels</h1>
                <div class="ui-seg" role="group" aria-label="Période">
                    <button v-for="p in PERIODS" :key="p.k" type="button" :class="period === p.k && 'on'" :disabled="p.k === 'all' && !f.q" :title="p.k === 'all' && !f.q ? 'Avec une recherche par numéro seulement' : undefined" @click="choosePeriod(p.k)">{{ p.label }}</button>
                </div>
                <DayStepper v-if="period === 'day'" v-model="f.date" :max="TODAY" />
                <WeekStepper v-else-if="period === 'week'" v-model="f.week" :max="isoWeek(TODAY)" />
                <MonthStepper v-else-if="period === 'month'" v-model="f.month" />
                <RangeStepper v-else-if="period === 'range'" v-model:from="f.from" v-model:to="f.to" :max="TODAY" />
                <!-- Outils de la liste (la page n'a qu'un bloc) : fraîcheur et Actualiser sur aujourd'hui, Colonnes, Exporter -->
                <div class="ui-head-aside">
                    <template v-if="isToday && refreshedAt">
                        <span v-if="list.error" class="ui-fresh err">Non actualisé depuis {{ refreshedAt }}</span>
                        <span v-else class="ui-fresh">Actualisé à {{ refreshedAt }}</span>
                        <button type="button" class="ui-btn" aria-label="Actualiser" @click="refresh"><RotateCw :size="14" :stroke-width="2" /><span class="bl">Actualiser</span></button>
                    </template>
                    <div class="cols">
                        <button type="button" class="ui-btn" aria-label="Colonnes" :aria-expanded="colsOpen" @click="colsOpen = !colsOpen"><Columns3 :size="14" :stroke-width="2" /><span class="bl">Colonnes</span><span v-if="f.cols.length" class="ui-cnt">{{ f.cols.length }}</span></button>
                        <div v-if="colsOpen" class="ui-pop right">
                            <div class="ui-pop-l">
                                <template v-for="g in OPT_GROUPS" :key="g.label">
                                    <div class="ui-pop-sec">{{ g.label }}</div>
                                    <label v-for="c in g.cols" :key="c.k" class="ui-opt"><input type="checkbox" class="ui-check" :checked="f.cols.includes(c.k)" @change="toggleCol(c.k)" /><span>{{ c.label }}</span></label>
                                </template>
                            </div>
                        </div>
                    </div>
                    <button type="button" class="ui-btn" :data-shot="canExport ? 'export' : undefined" :disabled="!canExport" :title="canExport ? undefined : sum.error || list.error ? 'Rechargez la liste pour exporter' : sum.data ? 'Aucun appel à exporter' : 'Exporter : dès que le total est calculé'" aria-label="Exporter" @click="exp.open = true"><Download :size="14" :stroke-width="2" /><span class="bl">Exporter</span></button>
                </div>
            </div>

            <!-- Recherche, puis filtres -->
            <div class="bar">
                <SearchField ref="searchEl" v-model="text" role="search" kbd="/" placeholder="Numéro ou n° d'appel" label="Chercher un numéro ou un identifiant d'appel" @enter="submit" @clear="clearSearch" @keydown.esc="clearSearch" />
                <FilterPills :filters="f" :fields="MAIN" :options="options" :duration="false" />
                <RangePill v-model:min="f.duration_min" v-model:max="f.duration_max" label="Durée totale" time />
                <FilterPills v-if="MORE_FIELDS.length" :filters="f" :fields="MORE_FIELDS" :options="options" :duration="false" />
                <!-- Les deux liens passent à la ligne ensemble : jamais « Effacer les filtres » seul sur une rangée -->
                <span class="links">
                    <button type="button" class="ui-lnk more-f" :aria-expanded="moreOpen" @click="moreOpen = !moreOpen"><SlidersHorizontal :size="13" :stroke-width="2" />{{ moreOpen ? 'Moins de filtres' : 'Plus de filtres' }}<span v-if="moreActive" class="ui-cnt">{{ moreActive }}</span></button>
                    <!-- En dernier, et il efface tout (Durée et tranche horaire comprises) : celui de FilterPills est masqué -->
                    <button v-if="activeCount" type="button" class="ui-lnk reset" title="Effacer tous les filtres (la recherche et la période restent)" @click="clearFilters"><X :size="13" :stroke-width="2.2" />Effacer les filtres</button>
                </span>
            </div>

            <section class="ui-block">
                <!-- Ce que montre la liste, quand ce n'est pas déjà dit par la période et les filtres : recherche, tranche horaire -->
                <div v-if="searchMsg || blockSub" class="ui-sec lead-row">
                    <span class="ui-sec-sub lead">{{ searchMsg || blockSub }}</span>
                    <button v-if="f.time_from && !searchMsg" type="button" class="ui-lnk day-all" @click="f.time_from = ''; f.time_to = ''">Toute la journée</button>
                </div>
                <Notice v-if="searchErr" tone="error" text="Impossible de chercher." action="Réessayer" :closable="false" :title="`Réponse du serveur : ${searchErr}`" @act="submit" />
                <!-- Erreur : le message et Réessayer seuls, sans carte ni pied (aucun chiffre à montrer ; comme Live et Service) -->
                <Notice v-if="list.error" tone="error" text="Impossible de charger les appels." action="Réessayer" :busy="list.loading" :closable="false" :title="`Réponse du serveur : ${list.error}`" @act="refresh" />
                <div v-else class="ui-card" :class="list.loading && list.items && 'ui-dim'" :data-shot="rows.length ? 'fiche' : undefined" data-shot-click="tbody.rows tr.r-link >> nth=0 >> td.c-total">
                <!-- Colonnes facultatives ajoutées : le tableau peut dépasser la largeur et défile dans son cadre (voulu, data-ui-ok) ;
                     fondu au bord droit tant qu'il peut défiler (.ui-twrap.more), ombre de la colonne figée ; le pied reste fixe -->
                <div class="ui-twrap" :class="scroll.more && 'more'">
                <div ref="cardEl" class="ui-tscroll" :class="(extraWide || colW?.over) && 'scrollx'" :data-ui-ok="extraWide || colW?.over ? '' : undefined" @scroll.passive="onScroll">
                    <table class="ui-table calls dense pin" :class="[scroll.left && 'scrolled', colW && 'colfix']">
                        <colgroup v-if="colW"><col v-for="c in shown" :key="c.k" :style="colW[c.k] ? { width: `${colW[c.k]}px` } : undefined" /></colgroup>
                        <thead>
                            <tr>
                                <th v-for="c in shown" :key="c.k" :class="[c.l && 'l', c.gs && 'gs', c.sort && 'sortable', f.sort === c.sort && 'sorted', `c-${c.k}`]" :title="c.tip" @click="sortBy(c)"><ChevronDown v-if="c.sort && f.sort === c.sort && !c.l" :size="12" :stroke-width="2.4" class="sort-i pre" :class="f.dir === 'asc' && 'up'" />{{ c.label }}<ChevronDown v-if="c.sort && f.sort === c.sort && c.l" :size="12" :stroke-width="2.4" class="sort-i" :class="f.dir === 'asc' && 'up'" /></th>
                            </tr>
                        </thead>
                        <!-- Chargement : une barre par case, alignée comme la donnée, dans les colonnes réelles -->
                        <!-- Rangées à la hauteur réelle (valeur et sous-ligne), ligne Total comprise : rien ne saute à l'arrivée -->
                        <template v-if="!list.items">
                            <tbody><tr class="r-total"><td v-for="c in shown" :key="c.k" :class="[c.l && 'l', c.gs && 'gs', `c-${c.k}`]"><template v-if="c.k === 'time'"><div class="lbl">Total</div><div class="d sk-box"><div class="ui-sk sk sk-d" /></div></template><template v-else-if="inTotal(c.k)"><div class="v"><div class="ui-sk sk" /></div><div class="d"><div class="ui-sk sk sk-d" /></div></template></td></tr></tbody>
                            <tbody class="rows"><tr v-for="n in 10" :key="n"><td v-for="c in shown" :key="c.k" :class="[c.l && 'l', c.gs && 'gs', `c-${c.k}`]"><div class="v"><div class="ui-sk sk" /></div><div class="d"><div class="ui-sk sk sk-d" /></div></td></tr></tbody>
                        </template>
                        <template v-else>
                            <tbody v-if="rows.length">
                                <tr class="r-total">
                                    <template v-if="totals">
                                        <td v-for="c in totalCols" :key="c.k" :colspan="c.span > 1 ? c.span : undefined" :class="[c.l && 'l', c.gs && 'gs', totals[c.k]?.strong && 'strong', c.k !== 'time' && totals[c.k]?.v && isNil(totals[c.k].v) && 'zero', `c-${c.k}`]" :title="totals[c.k]?.tip || undefined">
                                            <template v-if="c.k === 'time'"><div class="lbl">Total</div><div class="sub">{{ totals.time.d }}</div></template>
                                            <template v-else><div class="v">{{ totals[c.k]?.v ?? '' }}</div><div class="d">{{ totals[c.k]?.d ?? '' }}</div></template>
                                        </td>
                                    </template>
                                    <!-- Erreur du total : dans la rangée, à la hauteur d'une rangée Total (valeur et sous-ligne) -->
                                    <td v-else-if="sum.error" :colspan="shown.length" class="l tot-err" :title="`Réponse du serveur : ${sum.error}`"><div class="v"><span class="ui-neg">Impossible de calculer le total.</span> <button type="button" class="ui-lnk" @click="loadSummary">Réessayer</button></div></td>
                                    <template v-else><td v-for="c in shown" :key="c.k" :class="[c.l && 'l', c.gs && 'gs', `c-${c.k}`]"><template v-if="c.k === 'time'"><div class="lbl">Total</div><div class="d sk-box"><div class="ui-sk sk sk-d" /></div></template><template v-else-if="inTotal(c.k)"><div class="v"><div class="ui-sk sk" /></div><div class="d"><div class="ui-sk sk sk-d" /></div></template></td></template>
                                </tr>
                            </tbody>
                            <tbody class="rows">
                                <tr v-if="!rows.length"><td :colspan="shown.length" class="l empty">{{ emptyText }} <button v-if="activeCount" type="button" class="ui-lnk" @click="clearFilters">Effacer les filtres</button><button v-else-if="isToday && !f.q" type="button" class="ui-more" @click="f.date = addDays(TODAY, -1)">Jour précédent</button></td></tr>
                                <tr v-for="r in rows" :key="r.id" class="r-link" :data-id="r.id" @click="onRowClick($event, r)">
                                    <td v-for="c in shown" :key="c.k" :class="[c.l && 'l', c.gs && 'gs', r.cells[c.k].strong && 'strong', c.k !== 'time' && isNil(r.cells[c.k].v) && 'zero', `c-${c.k}`]" :title="r.cells[c.k].tip || undefined">
                                        <template v-if="c.k === 'time'">
                                            <a :href="`/calls?appel=${r.id}`" class="tl" :title="r.cells.time.tip" @click="onTimeClick($event, r)">{{ r.cells.time.v }}</a>
                                            <div class="d ph">{{ r.cells.time.d }}</div>
                                            <div v-if="r.cells.time.y" class="d yr">{{ r.cells.time.y }}</div>
                                        </template>
                                        <template v-else-if="r.cells[c.k].rec !== undefined">
                                            <div class="v rec"><button v-if="r.cells[c.k].rec" type="button" class="ui-btn icon sm" :class="isOn(`${r.id}-${r.cells[c.k].rec}`) && 'on'" :aria-label="isOn(`${r.id}-${r.cells[c.k].rec}`) ? 'Pause' : c.k === 'agentd' ? 'Écouter la partie agent' : 'Écouter le transfert'" @click.stop="listen(r, r.cells[c.k].rec)"><Pause v-if="isOn(`${r.id}-${r.cells[c.k].rec}`)" :size="13" :stroke-width="2.4" /><Play v-else :size="13" :stroke-width="2.4" /></button><span class="n">{{ r.cells[c.k].v }}</span></div>
                                            <div class="d" />
                                        </template>
                                        <template v-else>
                                            <!-- Nom long : coupé « … » avant le rendu (fit, mesuré), entier dans l'infobulle de la case -->
                                            <!-- Numéro appelé : un numéro (« 118500 » sans +33), pas le nom de la source 118500 (data-ui-ok pour ui:check) -->
                                            <div class="v" :class="[r.cells[c.k].neg && 'ui-neg', r.cells[c.k].num && 'num', r.cells[c.k].muted && 'muted']" :data-ui-ok="c.k === 'called' ? '' : undefined"><i v-if="r.cells[c.k].pf" class="ui-pf" :class="r.cells[c.k].pf" /><span v-if="r.cells[c.k].e" class="ui-ent" :data-entity="r.cells[c.k].e"><i class="ui-sw" :class="r.cells[c.k].ec && `c-${r.cells[c.k].ec}`" />{{ r.cells[c.k].v }}</span><template v-else>{{ r.cells[c.k].v }}</template></div>
                                            <div class="d" :class="r.cells[c.k].cont && 'cont'" :title="colW && r.cells[c.k].d && !r.cells[c.k].cont ? r.cells[c.k].d : undefined" :data-ui-ok="colW && r.cells[c.k].d && !r.cells[c.k].cont ? '' : undefined"><span v-if="r.cells[c.k].de && r.cells[c.k].d" class="ui-ent" :data-entity="r.cells[c.k].de"><i class="ui-sw" :class="r.cells[c.k].dc && `c-${r.cells[c.k].dc}`" />{{ r.cells[c.k].d }}</span><template v-else>{{ r.cells[c.k].d }}</template><template v-if="r.cells[c.k].bl">{{ r.cells[c.k].d ? ' · ' : '' }}<span class="blk">liste noire</span></template></div>
                                        </template>
                                    </td>
                                </tr>
                            </tbody>
                        </template>
                    </table>
                </div>
                </div>
                <ListPager v-if="showPager" :page="f.page" :last-page="list.lastPage" :total="list.total" :per-page="f.per_page" :per-pages="PER_PAGES" @page="goPage" @per-page="(n) => (f.per_page = n)" />
                </div>
            </section>
        </div>

        <!-- ═══ Fiche d'un appel ═══ -->
        <DetailDialog v-model:open="sheet.open" :title="sheet.title" :sub="sheet.sub" link>
            <template #actions>
                <button v-if="sheet.back" type="button" class="ui-btn" @click="goBack"><Undo2 :size="14" :stroke-width="2" />Appel de {{ sheet.back.when }}</button>
                <template v-else-if="idx >= 0">
                    <button type="button" class="ui-btn icon" :disabled="!canPrev" aria-label="Appel précédent" :title="posText ? `Appel précédent · ${posText}` : 'Appel précédent'" @click="step(-1)"><ChevronLeft :size="15" :stroke-width="2" /></button>
                    <button type="button" class="ui-btn icon" :disabled="!canNext" aria-label="Appel suivant" :title="posText ? `Appel suivant · ${posText}` : 'Appel suivant'" @click="step(1)"><ChevronRight :size="15" :stroke-width="2" /></button>
                </template>
            </template>
            <CallSheet v-if="sheet.id" ref="sheetEl" :id="sheet.id" :centers="centers" :today="TODAY" :agent-names="agentNames" @loaded="onLoaded" @open="openOther" />
        </DetailDialog>

        <!-- ═══ Export ═══ -->
        <DetailDialog v-model:open="exp.open" title="Exporter les appels" :sub="exportSub" fit>
            <div class="exp-cols">
                <div v-for="g in EXPORT_GROUPS" :key="g.label" class="exp-g">
                    <div class="ui-pop-sec">{{ g.label }}</div>
                    <label v-for="[k, l] in g.cols" :key="k" class="ui-opt"><input type="checkbox" class="ui-check" :checked="exp.cols.includes(k)" @change="toggleExport(k)" /><span>{{ l }}</span></label>
                </div>
            </div>
            <!-- Pied fixe de la fenêtre : Exporter reste visible quand la liste des colonnes défile (écran bas, téléphone) -->
            <template #foot>
                <span class="exp-all">
                    <button type="button" class="ui-lnk" :disabled="exp.cols.length === EXPORT_COLS.length" @click="setExport(EXPORT_COLS.map(([k]) => k))">Tout cocher</button>
                    <button type="button" class="ui-lnk" :disabled="!exp.cols.length" @click="setExport([])">Tout décocher</button>
                </span>
                <span v-if="sum.data && !sum.data.calls" class="ui-muted">Aucun appel à exporter.</span>
                <button type="button" class="ui-btn primary" :disabled="!exp.cols.length || (sum.data && !sum.data.calls)" @click="doExport"><Download :size="14" :stroke-width="2" />Exporter</button>
            </template>
        </DetailDialog>

        <AudioBar>
            <template #actions>
                <button v-if="player.item?.callId" type="button" class="ui-btn fiche" aria-label="Ouvrir la fiche de l'appel" @click="openCall(player.item.callId)"><FileText :size="14" :stroke-width="2" /><span>Fiche</span></button>
            </template>
        </AudioBar>
    </AppLayout>
</template>

<style scoped>
/* Recherche puis filtres, sur une rangée ; « Effacer les filtres » en dernier */
.bar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: -28px; }
.bar > :deep(.filters) { display: contents; }
.bar :deep(.filters > .reset) { display: none; }
/* « Plus de filtres » et « Effacer » : liens du thème (.ui-lnk), icône devant, à la hauteur des pastilles ; sans retrait (le
   texte à 8 px de la pastille, l'écart de la rangée) pour qu'« Effacer » tienne sur la rangée quand la place suffit */
.links { display: inline-flex; gap: 12px; }
.more-f, .reset { display: inline-flex; align-items: center; gap: 5px; height: 30px; padding: 0; font-size: 13px; white-space: nowrap; }
/* Recherche (SearchField) : largeur du champ */
.bar .ui-find { --find-w: 144px; }
.lead { min-height: 18px; }
/* Ligne sous la barre (recherche, tranche horaire) : posée comme une 2e rangée de la barre (30 px, 8 px sous la 1re, tableau
   au même y qu'avec « Effacer les filtres » passé à la ligne : rien ne saute d'un état à l'autre, N4) */
@media (min-width: 901px) {
    .lead-row { margin: -8px 0 4px; }
}
.cols { position: relative; }
/* Les neuf colonnes et leurs cinq titres tiennent sans défiler (le kit borne un menu à 392 px) */
.cols .ui-pop { max-height: none; }
/* Tableau plus large que la carte : il défile dans son cadre. L'en-tête se colle alors au haut du cadre (--top-h: 0, comme
   .ui-split), sinon il descendrait de la hauteur de la barre du haut et couvrirait la ligne Total */
.ui-tscroll.scrollx { overflow-x: auto; --top-h: 0px; }

/* Tableau */
.calls td { vertical-align: top; }
/* Largeurs fixes (colgroup, colW) : un texte trop long est coupé « … » dans sa colonne, entier dans l'infobulle */
.calls.colfix { table-layout: fixed; }
.calls.colfix td .v, .calls.colfix td .d { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
/* Suite d'un numéro trop long pour sa case (Marque) : même texte que la valeur, sur la seconde ligne */
.calls .d.cont { font-size: 13.5px; color: var(--tx); }
/* Chargement : une barre par case, à gauche ou à droite comme la donnée ; 19 + 16 px, la hauteur d'une vraie rangée (54 px) */
.calls .sk { width: 60%; max-width: 64px; height: 11px; margin: 4px 0; }
.calls .sk.sk-d { width: 45%; max-width: 48px; height: 9px; margin: 4px 0 3px; }
.calls td:not(.l) .sk { margin-left: auto; }
/* Sous « Total » (texte, sans marge) : la barre garde ses marges dans sa ligne de 16 px */
.calls .d.sk-box { display: flow-root; }
.calls .r-total td .v:has(.sk), .calls .r-total td .d:has(.sk) { overflow: visible; }
.calls td.l .v { white-space: nowrap; }
.calls td.c-time .sub { white-space: nowrap; }
.calls .tl { display: block; color: inherit; text-decoration: none; line-height: 19px; font-variant-numeric: tabular-nums; }
.calls .tl:hover { color: var(--acc); }
.calls .d.ph { display: none; }
.calls .r-total td.l .lbl { line-height: 19px; }
/* Erreur du total : à la hauteur d'une rangée Total (valeur 19 px + sous-ligne), le message centré dans cette hauteur, en
   graisse normale comme le message d'erreur de la liste (Notice) */
.calls .r-total td.tot-err .v { display: flex; align-items: center; gap: 4px; height: 35px; font-weight: 400; }
/* ▶ (bouton d'icône du thème, 26 px, tenu dans la ligne de 19 px) puis la durée ; la durée a la largeur de « 00:00 » (chiffres
   à chasse fixe) : les ▶ forment une colonne droite */
.calls .v.rec, .calls.colfix td .v.rec { height: 19px; white-space: nowrap; overflow: visible; }
.calls .v.rec .ui-btn { margin: -4px 6px -3px 0; vertical-align: top; }
.calls .v.rec .n { display: inline-block; min-width: 5ch; text-align: right; font-variant-numeric: tabular-nums; }
.calls .blk { color: var(--tx-2); font-weight: 500; }
/* Fait absent mais pas « n'a pas eu lieu » (nom de l'agent non reçu) : gris, en mots */
.calls .v.muted { color: var(--tx-3); }
.sort-i { display: inline-block; margin-left: 3px; vertical-align: -1px; }
.sort-i.up { transform: rotate(180deg); }
/* Colonne de chiffres : le chevron de tri devant le libellé, dans la marge (la colonne garde la largeur de son libellé) */
.sort-i.pre { margin: 0 3px 0 -15px; }
.day-all { font-size: 13px; }
/* Lien dans la phrase de l'état vide (« Jour précédent ») : à la taille de la phrase */
.calls td.empty .ui-more { font-size: inherit; }

/* Export : colonnes par thème, sur trois colonnes ; pied fixe de la fenêtre (DetailDialog #foot) */
.exp-cols { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px 8px; padding: 16px 11px 20px; }
.exp-all { display: inline-flex; gap: 14px; margin-right: auto; font-size: 13px; }

@media (max-width: 1320px) {
    .bar .ui-find { --find-w: 106px; }
}
@media (max-width: 900px) {
    /* Téléphone : les filtres passent à la ligne (rien de caché hors de l'écran) */
    .bar { margin-bottom: -18px; }
    .bar .ui-find { flex: 1 1 100%; }
    /* Outils de l'en-tête en icônes (nom dans l'infobulle et aria-label) : ils tiennent à côté du pas à pas */
    .ui-head-aside .bl { display: none; }
    .ui-head-aside .ui-btn { min-width: 34px; padding: 0 9px; justify-content: center; }
    /* Compteur de Colonnes posé sur le coin du bouton : le bouton garde 34 px, les outils restent à côté du pas à pas */
    .cols .ui-btn { position: relative; }
    .cols .ui-cnt { position: absolute; top: -6px; right: -6px; }
    .exp-cols { padding: 14px 5px 16px; }
    /* Lecteur : « Fiche » en icône, le numéro de l'appelant garde la place */
    .fiche { width: 30px; padding: 0; justify-content: center; }
    .fiche span { display: none; }
    .calls .d.ph { display: block; white-space: nowrap; }
    /* Téléphone : la part des non décrochés passe sous « non décrochés » (Total sur trois lignes) plutôt que sous le fondu
       du bord droit ; la colonne Résultat garde la largeur de ses rangées */
    .calls .r-total td.c-outcome .d { white-space: normal; }
    /* … et son squelette a la même hauteur (70 px) : rien ne saute à l'arrivée du total */
    .calls .r-total td.c-outcome .d:has(.sk) { padding-bottom: 20px; }
    .calls .d.yr { display: none; }
    .calls td.c-time .tl { white-space: nowrap; }
    .exp-cols { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
}
/* Téléphone étroit : une colonne, chaque libellé sur une ligne (« Identifiant de la plateforme » passait sur deux, D7/N1) */
@media (max-width: 600px) {
    .exp-cols { grid-template-columns: minmax(0, 1fr); }
}
</style>
