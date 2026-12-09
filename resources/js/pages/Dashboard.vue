<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import { ChevronDown, ChevronRight, Columns3 } from 'lucide-vue-next'
import { palette, pushRecent } from '@/lib/search'
import AppLayout from '@/layouts/AppLayout.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import EntityName from '@/components/kit/EntityName.vue'
import FilterPills from '@/components/kit/FilterPills.vue'
import MonthStepper from '@/components/kit/MonthStepper.vue'
import Notice from '@/components/kit/Notice.vue'
import ScrollBox from '@/components/kit/ScrollBox.vue'
import Treemap from '@/components/kit/Treemap.vue'
import { gapTone, isNil } from '@/components/kit/table'
import { useFilters } from '@/composables/useFilters'
import { useUrlParam } from '@/composables/useUrlParam'
import { hm, hourRange, loadError, money, plural } from '@/lib/format'

/**
 * Dashboard : le mois jour par jour (avec chaque semaine), les marques (volume et rentabilité), les affichages par source,
 * les companies. Clic sur un jour : heure par heure ; clic sur une source : jour par jour.
 */

// ─── Formats ──────────────────────────────────────────────────────────────────
const nf = (n, dec = 0) => (n == null || Number.isNaN(n) ? '—' : Number(n).toLocaleString('fr-FR', { minimumFractionDigits: dec, maximumFractionDigits: dec }))
// Montant d'une synthèse : à l'euro, au centime sous 1 € (« 0,40 € », plus « 0 € » au-dessus d'un écart de −50 %) ; même
// fonction que Live (lib/format, O8)
const eur = money
const eur2 = (n) => (n == null ? '—' : `${nf(n, 2)} €`)
// Durée nulle : « 0 h 00 » (hm, lib/format, commun aux trois pages) / « 0:00 » (grisée, avec son écart) ; « — » seulement
// sans valeur (moyenne sur 0 appel)
const ms = (s) => (s == null ? '—' : `${Math.floor(Math.round(s) / 60)}:${String(Math.round(s) % 60).padStart(2, '0')}`)
// Moyenne d'une période : rien à moyenner sans appel
const avgOf = (avg, n) => (n ? avg : null)
const pc = (v, d = 1) => (v == null ? '—' : `${nf(v, d)} %`)
const share = (n, of) => (n != null && of ? pc((n / of) * 100) : '')
const WD = ['Dim', 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam']
const WDL = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi']
const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
const MS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const cap = (s) => s.charAt(0).toUpperCase() + s.slice(1)
const ymd = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
const parse = (s) => new Date(`${s}T12:00:00`)
const back7 = (d) => new Date(d.getFullYear(), d.getMonth(), d.getDate() - 7, 12)
const TODAY = ymd(new Date())

function variation(cur, prev, kind = 'pct') {
    // Pas d'écart pour 0 contre 0 (T16), ni sans valeur comparée
    if (cur == null || prev == null || (kind === 'pct' && !prev) || (!cur && !prev)) return null
    const diff = kind === 'pt' ? cur - prev : ((cur - prev) / prev) * 100
    const flat = Math.abs(diff) < 0.05
    return { diff, text: `${flat ? '' : diff > 0 ? '+' : '−'}${nf(Math.abs(diff), 1)}${kind === 'pt' ? ' pt' : ' %'}` }
}
// Une valeur et sa comparaison, écrite dessous. Couleur de l'écart (gapTone) : volumes et argent en vert quand ils montent, en rouge quand
// ils baissent (« bad-down », par défaut : décision du propriétaire du 03/12, « voir d'un coup d'œil si la journée se passe bien ») ;
// attente d'un agent « bad-up » ; non décrochés gris (ils mêlent capacité et comportement de l'appelant, voxnode118)
const cmpMode = ref('delta')
function cell(fmt, v, p, kind, sense = 'bad-down') {
    const vr = kind ? variation(v, p, kind) : null
    return {
        v: fmt(v),
        c: vr ? (cmpMode.value === 'delta' ? vr.text : fmt(p)) : '',
        tone: vr && cmpMode.value === 'delta' ? gapTone(sense, v, p, { pt: kind === 'pt', good: true }) : '',
        gap: kind ? sense : undefined,
        tip: vr ? `Comparé : ${fmt(p)} (${vr.text})` : undefined,
    }
}

// ─── Filtres (dans l'adresse de la page) ─────────────────────────────────────
const FIELDS = [
    { k: 'source_id', label: 'Source', opt: 'sources', groups: true },
    { k: 'provider_id', label: 'Provider', opt: 'providers' },
    { k: 'company_id', label: 'Company', opt: 'companies' },
    { k: 'brand_name', label: 'Marque', opt: 'brands', search: true },
    { k: 'carrier', label: 'Opérateur', opt: 'carriers' },
    // Centre d'après le nom de l'agent (config/callcenters.php), comme les centres affichés partout
    { k: 'center', label: 'Centre', opt: 'centers' },
    { k: 'agent_name', label: 'Agent', opt: 'agents', search: true },
    { k: 'platform', label: 'Plateforme', fixed: [{ value: 'selfhosted', label: 'Notre serveur' }, { value: 'voxnode', label: 'Voxnode' }], single: true },
]
const EXTRA = [
    { k: 'with_rejected', label: 'Rejetés' },
    { k: 'with_loss', label: 'Non décrochés et attente' },
    { k: 'with_per_call', label: 'CA par appel' },
    { k: 'with_displayed', label: 'Durées affichées aux marques' },
    { k: 'with_quality', label: 'Qualité audio' },
]
const { filters: f } = useFilters(
    {
        month: TODAY.slice(0, 7),
        source_id: [], provider_id: [], company_id: [], brand_name: [], carrier: [], center: [], agent_name: [], platform: [],
        min_duration: false,
        with_rejected: false, with_loss: false, with_per_call: false, with_displayed: false, with_quality: false,
    },
    () => load(),
)
const options = reactive({ sources: [], providers: [], companies: [], brands: [], carriers: [], centers: [], agents: [] })
// Un texte vide ne parle de filtres que s'il y en a un
const hasFilters = computed(() => FIELDS.some((fd) => f[fd.k].length) || f.min_duration)
const emptyCalls = (when) => (hasFilters.value ? `Aucun appel ${when ? `${when} ` : ''}avec ces filtres.` : `Aucun appel ${when || 'sur cette période'}.`)
const extraCount = computed(() => EXTRA.filter((x) => f[x.k]).length)
const colsOpen = ref(false)
const onDoc = (e) => !e.target.closest('.cols') && (colsOpen.value = false)

// ─── Période ──────────────────────────────────────────────────────────────────
const cur = computed(() => ({ y: Number(f.month.slice(0, 4)), m: Number(f.month.slice(5)) - 1 }))
const prevMonthName = computed(() => MONTHS[(cur.value.m + 11) % 12])
const periodLabel = computed(() => `${cap(MONTHS[cur.value.m])} ${cur.value.y}`)
// Mois en cours : chiffres jusqu'à maintenant − 45 min (le CA d'un appel est calculé 45 min après lui), comparés à jour et heure égaux
const cutoff = computed(() => D.daily?.cutoff ?? null)
const vsPrev = computed(() => `vs ${prevMonthName.value}, ${cutoff.value ? 'à jour et heure égaux' : 'à jour égal'}`)

// ─── Données ─────────────────────────────────────────────────────────────────
const D = reactive({ daily: null, disp: null, brands: null, sources: null, companies: null })
const loading = ref(false)
const error = ref(null)
// Heure du dernier chargement réussi : dite dans le message d'échec d'une mise à jour (« Ceux affichés datent de 10:42 »)
const loadedAt = ref(null)
function qs(more = {}) {
    const p = new URLSearchParams()
    FIELDS.forEach((fd) => f[fd.k].length && p.set(fd.k, fd.single ? f[fd.k][0] : f[fd.k].join(',')))
    if (f.min_duration) p.set('min_duration', 'true')
    Object.entries(more).forEach(([k, v]) => v != null && v !== false && p.set(k, v))
    return p.toString()
}
const get = (url) => fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then((r) => {
    if (!r.ok) throw new Error(`HTTP ${r.status}`)
    return r.json()
})
let seq = 0
// En cas d'échec, les derniers chiffres reçus restent affichés, avec le message et « Réessayer »
async function load() {
    const n = ++seq
    loading.value = true
    const m = f.month
    try {
        const r = await Promise.all([
            get(`/data/daily-breakdown?${qs({ month: m, with_rejected: f.with_rejected ? 'true' : null })}`),
            get(`/data/overview/displays-daily?${qs({ month: m })}`),
            get(`/data/brand-distribution?${qs({ month: m })}`),
            get(`/data/overview/sources?${qs({ month: m })}`),
            get(`/data/company-breakdown?${qs({ month: m })}`),
        ])
        if (n !== seq) return
        ;[D.daily, D.disp, D.brands, D.sources, D.companies] = r
        loadedAt.value = Date.now()
        error.value = null
    } catch (e) {
        if (n !== seq) return
        error.value = e.message
    }
    loading.value = false
}
onMounted(async () => {
    document.addEventListener('mousedown', onDoc)
    load()
    Object.assign(options, await get('/data/dashboard/filter-options').catch(() => ({})))
})

// ─── Jour par jour : le mois, chaque semaine (vs S-1), chaque jour (vs J-7) ────
// Aucun affichage enregistré sur la période : les colonnes d'affichages ne montreraient que des « — » (P5) ; elles sont
// retirées d'Affichages par source et de la fenêtre d'une source (6 colonnes sur 8), et le sous-titre le dit. Jour par jour
// les garde : ses autres colonnes ont des chiffres, et ses colonnes restent ainsi au même endroit que Par company (T10)
const noDisp = computed(() => !!D.disp && !(D.disp.totals?.displays > 0) && !(D.sources?.total?.displays > 0))
const DISP_KEYS = ['displays', 'per100', 'visitors', 'robots', 'closed', 'noNumber']
const COLS = computed(() => [
    { k: 'calls', label: 'Appels', f: (v) => nf(v), cmp: 'pct' },
    ...(f.with_rejected ? [{ k: 'rejected', label: 'Rejetés', f: (v) => nf(v) }] : []),
    // Attente d'un agent : une hausse est une dégradation (sense 'bad-up'). Non décrochés : gris, ils mêlent les perdus en attendant
    // un agent (notre capacité) et les raccrochés avant la file ou à un moment inconnu (comportement de l'appelant) : quatre faits
    // distincts, jamais mélangés dans une couleur (décision du propriétaire, 03/12) ; le détail est dans Service
    ...(f.with_loss ? [
        { k: 'lost', label: 'Non décrochés', f: (v) => nf(v), cmp: 'pct', sense: 'neutral', tip: 'Appels sans agent : raccrochés avant la file (accueil, attente imposée), en attendant un agent ou à un moment inconnu, et appels refusés avant la sonnerie. Les perdus en attendant un agent sont dans Service' },
        { k: 'lostPct', label: 'Part non décr.', f: (v) => pc(v), cmp: 'pt', sense: 'neutral', tip: 'Part des appels sans agent (non décrochés / appels)' },
        { k: 'wait', label: "Attente d'un agent", f: ms, cmp: 'pct', sense: 'bad-up', tip: "Attente moyenne d'un agent, sonnerie comprise, sans l'accueil ni l'attente imposée (même mesure que Service), sur les appels décrochés où elle est mesurée" },
    ] : []),
    { k: 'displays', label: 'Affichages', f: (v) => nf(v), cmp: 'pct', tip: 'Numéros affichés, robots exclus en mode Navigateur, service fermé inclus' },
    { k: 'per100', label: 'App. / 100 aff.', f: (v) => nf(v, 1), tip: 'Appels de 10 s et plus pour 100 affichages service ouvert' },
    { k: 'total', label: 'Durée totale', f: hm, cmp: 'pct', gs: true },
    { k: 'avg', label: 'Durée moy.', f: ms, cmp: 'pct' },
    { k: 'p30', label: '≥ 30 min', f: (v) => pc(v), cmp: 'pt', tip: 'Part des appels d’au moins 29 min 45 s de durée totale' },
    ...(f.with_displayed ? [
        { k: 'dispTot', label: 'Affichée tot.', f: hm, cmp: 'pct', tip: 'Durée totale montrée aux marques partenaires (API stats)' },
        { k: 'dispAvg', label: 'Affichée moy.', f: ms, cmp: 'pct', tip: 'Durée moyenne montrée aux marques partenaires' },
    ] : []),
    ...(f.with_quality ? [{ k: 'quality', label: 'Qualité', f: (v) => (v ? nf(v, 2) : '—'), tip: 'Score audio moyen, sur 4,4' }] : []),
    { k: 'ca', label: 'CA', f: eur, cmp: 'pct', gs: true },
    ...(f.with_per_call ? [{ k: 'caCall', label: 'CA / appel', f: eur2, cmp: 'pct', tip: 'CA divisé par le nombre d’appels (tous les appels, comme la colonne Appels)' }] : []),
    { k: 'rev', label: 'Reverse', f: eur, cmp: 'pct' },
    { k: 'ben', label: 'Bénéfice', f: eur, cmp: 'pct', strong: true },
])
// Squelette : une valeur type par colonne (largeur d'un mois chargé), pour que les colonnes ne bougent pas à l'arrivée des chiffres
const PH = { calls: '00 000', rejected: '0 000', lost: '0 000', lostPct: '00,0 %', wait: '0:00', caCall: '00,00 €', displays: '000 000', per100: '00,0', total: '0 000 h 00', avg: '0:00', p30: '00,0 %', dispTot: '0 000 h 00', dispAvg: '0:00', quality: '0,00', ca: '000 000 €', rev: '000 000 €', ben: '000 000 €', total_duration: '0 000 h 00', avg_duration: '0:00', reverse: '000 000 €', benefice: '000 000 €' }
const rowCells = (c, p) => COLS.value.map((col) => ({ ...cell(col.f, c?.[col.k], p?.[col.k], col.cmp, col.sense), gs: col.gs, strong: col.strong }))
// Part non décrochés, attente d'un agent (sur les décrochés où elle est mesurée), CA par appel : rapports des sommes (une semaine, le mois)
const ratios = (calls, lost, ans, ws, ca) => ({ lostPct: calls && lost != null ? (lost / calls) * 100 : null, wait: ans ? ws / ans : null, caCall: calls && ca != null ? ca / calls : null })
function dayVals(it, ds) {
    return [
        // long, dn, c10, dopen : les nombres sous les parts et les moyennes, pour qu'une semaine fasse le rapport des sommes
        { calls: it.calls, rejected: it.rejected_calls, lost: it.lost_calls, ans: it.wait_n ?? 0, ws: it.wait_sum ?? 0, ...ratios(it.calls, it.lost_calls, it.wait_n, it.wait_sum, it.ca), displays: ds?.displays ?? null, per100: ds?.calls_per_100 ?? null, total: it.total_duration, avg: avgOf(it.avg_duration, it.calls), p30: it.long_pct, dispTot: it.displayed_total, dispAvg: avgOf(it.displayed_avg, it.displayed_calls), quality: it.quality_calls ? it.quality_mos : null, ca: it.ca, rev: it.reverse, ben: it.benefice, long: it.long_calls ?? 0, dn: it.displayed_calls ?? 0, qn: it.quality_calls ?? 0, c10: ds?.calls_10s ?? null, dopen: ds?.displays_open ?? null },
        { calls: it.prev_calls, lost: it.prev_lost_calls, ans: it.prev_wait_n ?? 0, ws: it.prev_wait_sum ?? 0, ...ratios(it.prev_calls, it.prev_lost_calls, it.prev_wait_n, it.prev_wait_sum, it.prev_ca), displays: ds?.prev_displays ?? null, total: it.prev_total_duration, avg: avgOf(it.prev_avg_duration, it.prev_calls), p30: it.prev_long_pct, dispTot: it.prev_displayed_total, dispAvg: avgOf(it.prev_displayed_avg, it.prev_displayed_calls), ca: it.prev_ca, rev: it.prev_reverse, ben: it.prev_benefice, long: it.prev_long_calls ?? 0, dn: it.prev_displayed_calls ?? 0 },
    ]
}
function sum(list) {
    const s = (k) => list.reduce((a, x) => a + (x[k] ?? 0), 0)
    const calls = s('calls')
    const disp = list.every((x) => x.displays == null) ? null : s('displays')
    const qn = s('qn')
    const dn = s('dn')
    // App. / 100 aff. : appels de 10 s et plus sur les affichages service ouvert de la semaine (rapport des sommes)
    const open = list.every((x) => x.dopen == null) ? null : s('dopen')
    return {
        calls, rejected: s('rejected'), lost: s('lost'), displays: disp,
        ...ratios(calls, s('lost'), s('ans'), s('ws'), s('ca')),
        per100: open ? (s('c10') / open) * 100 : null,
        total: s('total'), avg: calls ? s('total') / calls : null, p30: calls ? (s('long') / calls) * 100 : null,
        // Affichée moy. : sur les seuls appels qui ont une durée affichée, comme pour un jour et le mois
        dispTot: s('dispTot'), dispAvg: dn ? s('dispTot') / dn : null,
        quality: qn ? list.reduce((a, x) => a + (x.quality ?? 0) * (x.qn ?? 0), 0) / qn : null,
        ca: s('ca'), rev: s('rev'), ben: s('ben'),
    }
}
function isoWeek(date) {
    const t = new Date(Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()))
    t.setUTCDate(t.getUTCDate() + 4 - (t.getUTCDay() || 7))
    return Math.ceil(((t - new Date(Date.UTC(t.getUTCFullYear(), 0, 1))) / 86400000 + 1) / 7)
}
const table = computed(() => {
    if (!D.daily?.items) return null
    const disp = D.disp?.items ?? {}
    const t = D.daily.totals
    const dt = D.disp?.totals ?? {}
    const weeks = new Map()
    // Les jours à venir du mois en cours n'ont pas encore de chiffres
    D.daily.items.filter((it) => it.date <= TODAY).sort((a, b) => a.date.localeCompare(b.date)).forEach((it) => {
        const date = parse(it.date)
        const w = isoWeek(date)
        if (!weeks.has(w)) weeks.set(w, [])
        weeks.get(w).push({ it, date })
    })
    const curT = { calls: t.calls, rejected: t.rejected_calls, lost: t.lost_calls, ...ratios(t.calls, t.lost_calls, t.wait_n, t.wait_sum, t.ca), displays: dt.displays, per100: dt.calls_per_100, total: t.total_duration, avg: avgOf(t.avg_duration, t.calls), p30: t.long_pct, dispTot: t.displayed_total, dispAvg: avgOf(t.displayed_avg, t.displayed_calls), quality: t.quality_calls ? t.quality_mos : null, ca: t.ca, rev: t.reverse, ben: t.benefice }
    const prevT = { calls: t.prev_calls, lost: t.prev_lost_calls, ...ratios(t.prev_calls, t.prev_lost_calls, t.prev_wait_n, t.prev_wait_sum, t.prev_ca), displays: dt.prev_displays, total: t.prev_total_duration, avg: avgOf(t.prev_avg_duration, t.prev_calls), p30: t.prev_long_pct, dispTot: t.prev_displayed_total, dispAvg: avgOf(t.prev_displayed_avg, t.prev_displayed_calls), ca: t.prev_ca, rev: t.prev_reverse, ben: t.prev_benefice }
    return {
        // Aucun appel sur la période (mois vide, ou filtres sans résultat) : le texte vide, jamais un tableau de zéros (P5)
        empty: !t.calls,
        month: { label: periodLabel.value, sub: vsPrev.value, cells: rowCells(curT, prevT) },
        weeks: [...weeks.entries()].reverse().map(([w, list]) => {
            const v = list.map(({ it }) => dayVals(it, disp[it.date]))
            const a = list[0].date
            const b = list[list.length - 1].date
            return {
                key: w,
                label: `Semaine ${w}`,
                range: `${a.getDate() === b.getDate() ? '' : `${a.getDate()}–`}${b.getDate()} ${MS[b.getMonth()]}${list.length < 7 && list.length > 1 ? ` · ${list.length} j` : ''}`,
                cells: rowCells(sum(v.map((x) => x[0])), sum(v.map((x) => x[1]))),
                days: [...list].reverse().map(({ it, date }) => {
                    const [x, y] = dayVals(it, disp[it.date])
                    return { key: it.date, date, today: it.date === TODAY, sun: date.getDay() === 0, has: it.calls > 0, wd: WD[date.getDay()], d: date.getDate(), cells: rowCells(x, y) }
                }),
            }
        }),
    }
})

// ─── Fenêtre : un jour heure par heure, une source jour par jour ─────────────
const modal = reactive({ open: false, kind: '', title: '', sub: '', rows: null, total: null, cols: [], error: null, retry: null, missing: '', sun: false })
// Sous-titre de comparaison seulement quand il y a des rangées à comparer
const modalSub = computed(() => (modal.rows && !modal.rows.length ? '' : modal.sub))
// Un jour heure par heure : les colonnes de Jour par jour (COLS : mêmes options, formats, comparaison et couleurs), chaque heure
// vs la même heure à J-7 ; la journée = la rangée du jour. Affichages par heure : seulement quand les demandes enregistrées une
// à une refont le total du jour (sinon « — » par heure, le total du jour reste, et l'en-tête le dit)
const hourData = ref(null)
const hourCols = computed(() => {
    const h = hourData.value
    const noHourDisp = h && h.total.displays != null && h.rows.every((r) => r.x.displays == null)
    return COLS.value.map((c) => (noHourDisp && (c.k === 'displays' || c.k === 'per100') ? { ...c, tip: `${c.tip}. Pas de détail par heure ce jour-là : seul le total du jour est enregistré` } : c))
})
// Cases recalculées avec COLS (options cochées) et le mode Écart / Valeur comparée
const hourView = computed(() => (hourData.value ? { total: rowCells(...hourData.value.total), rows: hourData.value.rows.map((r) => ({ ...r, cells: rowCells(r.x, r.y) })) } : null))
async function openDay(d) {
    const p = back7(d.date)
    // Même formule que la page (« jour vs J-7 »), la date comparée dite
    const vs = `Chaque heure vs J-7 (${WDL[p.getDay()]} ${p.getDate()} ${MONTHS[p.getMonth()]})`
    hourData.value = null
    Object.assign(modal, { open: true, missing: '', kind: 'hour', key: d.key, sun: d.sun, title: `${cap(WDL[d.date.getDay()])} ${d.d} ${MONTHS[d.date.getMonth()]} · heure par heure`, sub: vs, rows: null, total: null, error: null, retry: () => openDay(d) })
    // Rejetés : comptés seulement avec l'option (plus coûteux), comme Jour par jour
    const r = await get(`/data/hourly-breakdown?${qs({ date: d.key, with_rejected: f.with_rejected ? 'true' : null })}`).catch((e) => ({ error: e.message }))
    if (modal.key !== d.key) return
    if (r.error) return (modal.error = r.error)
    // Aujourd'hui : chiffres jusqu'à maintenant − 45 min, J-7 au même moment
    if (r.cutoff) modal.sub = `${vs}, jusqu'à ${r.cutoff}`
    // Mêmes valeurs que la rangée d'un jour (dayVals) : le serveur rend les champs du jour et des affichages sous les mêmes noms.
    // Heure écrite en plage (« 10–11 »), comme Live (hourRange, lib/format) ; toutes les heures qui ont un chiffre
    const rows = (r.items ?? []).filter((h) => h.calls || h.prev_calls || h.rejected_calls || h.displays).map((h) => {
        const [x, y] = dayVals(h, h)
        return { key: h.hour, label: hourRange(h.hour), x, y }
    })
    hourData.value = { rows, total: dayVals(r.totals ?? {}, r.totals ?? {}) }
    modal.rows = rows
}
// Définitions dans l'infobulle des en-têtes (P4), plus de note sous le tableau
const SOURCE_COLS = [
    { k: 'displays', label: 'Affichages', tip: 'Numéros affichés ; robots exclus seulement en mode Navigateur ; dessous, l’écart' },
    { k: 'visitors', label: 'Visiteurs', tip: 'Visiteurs différents (adresse IP du visiteur) ; dessous, affichages par visiteur' },
    { k: 'robots', label: 'Robots', tip: 'Demandes reconnues comme venant d’un robot ; dessous, leur part' },
    { k: 'calls', label: 'Appels ≥ 10 s', gs: true, tip: 'Appels de 10 s et plus de la source (seul le filtre Source s’applique) ; dessous, l’écart' },
    { k: 'per100', label: 'App. / 100 aff.', tip: 'Appels de 10 s et plus pour 100 affichages service ouvert' },
    { k: 'closed', label: 'Service fermé', gs: true, tip: 'Affichages hors des heures d’ouverture ; dessous, leur part' },
    { k: 'noNumber', label: 'Sans numéro', tip: 'Demandes restées sans numéro libre ; dessous, leur part des demandes' },
]
const srcCols = computed(() => (noDisp.value ? SOURCE_COLS.filter((c) => !DISP_KEYS.includes(c.k)) : SOURCE_COLS))
function sourceCells(r) {
    return {
        displays: cell((v) => nf(v), r.displays, r.prev_displays, 'pct'),
        visitors: { v: nf(r.visitors), c: r.visitors && r.visitor_displays ? `${nf(r.visitor_displays / r.visitors, 1)} aff. / visiteur` : '' },
        robots: { v: nf(r.robots), c: r.robots ? share(r.robots, r.robots + r.displays) : '' },
        calls: { ...cell((v) => nf(v), r.calls, r.prev_calls, 'pct'), gs: true },
        per100: { v: nf(r.calls_per_100, 1), c: '' },
        closed: { v: nf(r.displays_closed), c: share(r.displays_closed, r.displays), gs: true },
        noNumber: { v: nf(r.no_number), c: share(r.no_number, r.requests) },
    }
}
// Même forme que Jour par jour : rangée du mois en tête (la rangée de la source sur la page), jour gris et numéro foncé
async function openSource(s) {
    Object.assign(modal, { open: true, missing: '', kind: 'source', key: `s${s.id}`, title: `${s.name} · jour par jour`, sub: 'Chaque jour vs J-7', rows: null, total: { label: periodLabel.value, sub: `vs ${prevMonthName.value}, à jour égal`, c: s.c }, cols: srcCols.value, error: null, retry: () => openSource(s) })
    const r = await get(`/data/overview/sources/${s.id}/daily?${qs({ month: f.month })}`).catch((e) => ({ error: e.message }))
    if (modal.key !== `s${s.id}`) return
    if (r.error) return (modal.error = r.error)
    const items = (r.items ?? []).filter((it) => it.date <= TODAY)
    // Aucun affichage enregistré pour cette source sur le mois : seulement les appels (P5)
    if (!items.some((it) => it.displays > 0)) modal.cols = SOURCE_COLS.filter((c) => !DISP_KEYS.includes(c.k))
    // Du plus récent au plus ancien, comme Jour par jour
    modal.rows = [...items].sort((x, y) => y.date.localeCompare(x.date)).map((it) => {
        const d = parse(it.date)
        return { key: it.date, wd: WD[d.getDay()], d: d.getDate(), sun: d.getDay() === 0, c: sourceCells(it) }
    })
}

// Fenêtre ouverte dans l'adresse (?jour=AAAA-MM-JJ, ?source=id) : un lien copié ou un rechargement la rouvre sur le même mois
// et les mêmes filtres, dès les chiffres reçus ; jour ou source absent du tableau : la fenêtre le dit
const urlDay = useUrlParam('jour', () => (modal.open && modal.kind === 'hour' ? modal.key : null))
const urlSource = useUrlParam('source', () => (modal.open && modal.kind === 'source' ? String(modal.key).slice(1) : null))
const ofMonth = () => { const m = periodLabel.value.toLowerCase(); return /^[aeiou]/.test(m) ? `d'${m}` : `de ${m}` }
const missing = (title, text) => Object.assign(modal, { open: true, kind: 'missing', key: null, title, sub: '', rows: [], total: null, error: null, missing: text })
if (urlDay || urlSource) {
    const stop = watch(() => !loading.value && D.daily, (ok) => {
        if (!ok) return
        stop()
        if (urlDay) {
            const d = table.value?.weeks.flatMap((w) => w.days).find((x) => x.key === urlDay)
            if (d) openDay(d)
            else missing('Jour', `${/^\d{4}-\d{2}-\d{2}$/.test(urlDay) ? `Le ${Number(urlDay.slice(8)) === 1 ? '1er' : Number(urlDay.slice(8))} ${MONTHS[Number(urlDay.slice(5, 7)) - 1] ?? ''} ${urlDay.slice(0, 4)}` : `Le jour « ${urlDay} »`} n'est pas dans le tableau ${ofMonth()}.`)
        } else {
            const r = sourceRows.value?.rows.find((x) => String(x.id) === urlSource)
            if (r) openSource(r)
            else missing('Source', `La source n° ${urlSource} n'est pas dans Affichages par source ${ofMonth()}.`)
        }
    })
}

// ─── Marques : taille = appels, couleur = bénéfice par appel ─────────────────
// 5 niveaux de rentabilité de même effectif parmi les 100 premières marques, une seule teinte du clair au foncé
const brandSort = ref('calls')
const BRAND_COLS = [
    { k: 'calls', label: 'Appels', f: (v) => nf(v) },
    { k: 'avg_duration', label: 'Durée moy.', f: ms },
    { k: 'ca', label: 'CA', f: eur, gs: true },
    { k: 'reverse', label: 'Reverse', f: eur },
    { k: 'benefice', label: 'Bénéfice', f: eur, strong: true },
    { k: 'per_call', label: 'Bénéfice / appel', f: eur2, gs: true, tip: 'Bénéfice divisé par le nombre d’appels' },
]
const brandView = computed(() => {
    const list = D.brands?.brands
    if (!list) return null
    const rows = list.filter((b) => b.calls > 0).map((b) => ({ ...b, per_call: b.benefice / b.calls }))
    const top = [...rows].sort((a, b) => b.calls - a.calls).slice(0, 100)
    // Marques avec au moins un appel (le serveur ne renvoie que celles de 5 appels et plus) ; part sur tous les appels du mois
    const count = D.brands.total_count ?? rows.length
    const allCalls = D.brands.calls_total ?? 0
    if (!top.length) return { items: [], legend: [], table: [], count, allCalls, topShare: 0 }
    const totalCalls = allCalls || rows.reduce((a, b) => a + b.calls, 0)
    // Niveaux sur le bénéfice par appel au centime (la précision affichée) : bornes de la légende sans chevauchement
    // (« ≤ 4,22 € », « 4,23 € – 4,88 € »… « ≥ 6,10 € ») ; un niveau vide (deux bornes égales) n'est pas dans la légende
    const cents = (v) => Math.round(v * 100)
    const sortedPc = top.map((b) => cents(b.per_call)).sort((a, b) => a - b)
    const q = [0.2, 0.4, 0.6, 0.8].map((p) => sortedPc[Math.floor(p * (sortedPc.length - 1))])
    const level = (v) => q.filter((x) => cents(v) > x).length
    const legend = [0, 1, 2, 3, 4].filter((i) => i === 0 || i === 4 || q[i - 1] < q[i]).map((i) => ({ i, label: i === 0 ? `≤ ${eur2(q[0] / 100)}` : i === 4 ? `≥ ${eur2((q[3] + 1) / 100)}` : `${eur2((q[i - 1] + 1) / 100)} – ${eur2(q[i] / 100)}` }))
    const items = top.map((b) => {
        const l = level(b.per_call)
        return {
            key: b.name,
            label: b.name,
            value: b.calls,
            bg: `var(--rk-${l})`,
            ink: `var(--rk-${l}-ink)`,
            // plural : espace insécable ordinaire (l'espace fine de fr-FR n'a presque pas de chasse hors des chiffres tabulaires)
            lines: [`${eur2(b.per_call)} / appel`, plural(b.calls, 'appel')],
            href: b.id ? brandHref(b) : null,
            tip: [['Appels', nf(b.calls)], ['Bénéfice', eur(b.benefice)], ['Bénéfice / appel', eur2(b.per_call)], ['CA', eur(b.ca)], ['Durée moyenne', ms(b.avg_duration)]],
        }
    })
    const k = brandSort.value
    const table = [...rows].sort((a, b) => (b[k] ?? 0) - (a[k] ?? 0)).slice(0, 15)
    return { items, legend, table, count, allCalls, topCount: top.length, topShare: totalCalls ? (top.reduce((a, b) => a + b.calls, 0) / totalCalls) * 100 : 0 }
})

// Fiche d'une marque : lien réel (⌘-clic, clic du milieu : nouvel onglet) ; clic sur la rangée hors du nom : même fiche
const brandHref = (b) => `/brands/${b.id}/edit`
function openBrand(e, b) {
    if (!b.id || e.target.closest('a')) return
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1) window.open(brandHref(b), '_blank')
    else if (e.button === 0) window.location.assign(brandHref(b))
}

// ─── Sources ──────────────────────────────────────────────────────────────────
const MODES = { browser: 'Navigateur', server_ip: 'Serveur + IP', server: 'Serveur' }
const sourceRows = computed(() => {
    const s = D.sources
    if (!s?.rows) return null
    return { total: sourceCells(s.total), rows: s.rows.map((r) => ({ id: r.source_id, name: r.name, mode: MODES[r.mode] ?? '', c: sourceCells(r) })) }
})

// ─── Companies ────────────────────────────────────────────────────────────────
const COMPANY_COLS = [
    { k: 'calls', label: 'Appels', f: (v) => nf(v) },
    { k: 'total_duration', label: 'Durée totale', f: hm, gs: true },
    { k: 'avg_duration', label: 'Durée moy.', f: ms },
    { k: 'ca', label: 'CA', f: eur, gs: true },
    { k: 'reverse', label: 'Reverse', f: eur },
    { k: 'benefice', label: 'Bénéfice', f: eur, strong: true },
]
const companyRows = computed(() => {
    const items = D.companies?.items
    if (!items) return null
    const s = (k) => items.reduce((a, x) => a + (x[k] ?? 0), 0)
    const tot = Object.fromEntries(['calls', 'total_duration', 'ca', 'reverse', 'benefice'].flatMap((k) => [[k, s(k)], [`prev_${k}`, s(`prev_${k}`)]]))
    tot.avg_duration = tot.calls ? tot.total_duration / tot.calls : null
    tot.prev_avg_duration = tot.prev_calls ? tot.prev_total_duration / tot.prev_calls : null
    const val = (r, k, pre = '') => (k === 'avg_duration' ? avgOf(r[`${pre}avg_duration`], r[`${pre}calls`]) : r[`${pre}${k}`])
    const cells = (r) => COMPANY_COLS.map((c) => ({ ...cell(c.f, val(r, c.k), val(r, c.k, 'prev_'), 'pct'), gs: c.gs, strong: c.strong }))
    const rows = items.map((r) => ({ name: r.company_name, color: r.company_color, cells: cells(r) }))
    // « Sans company » : ce que Jour par jour compte hors des companies (mêmes appels, mêmes filtres, même coupe), pour que
    // la somme des rangées fasse le mois (comme « Sans centre » sur Centres et Live)
    const t = D.daily?.totals
    if (t) {
        const KEYS = ['calls', 'total_duration', 'ca', 'reverse', 'benefice']
        // Au centime (une différence de sommes en virgule flottante laisse des « −0 € »)
        const r2 = (x) => (x == null ? null : Math.round(x * 100) / 100 || 0)
        const rest = Object.fromEntries(KEYS.flatMap((k) => [[k, r2((t[k] ?? 0) - tot[k])], [`prev_${k}`, t[`prev_${k}`] == null ? null : r2(t[`prev_${k}`] - tot[`prev_${k}`])]]))
        if (rest.calls > 0) {
            rest.avg_duration = rest.total_duration / rest.calls
            rest.prev_avg_duration = rest.prev_calls ? rest.prev_total_duration / rest.prev_calls : null
            rows.push({ name: 'Sans company', none: true, cells: COMPANY_COLS.map((c) => ({ ...cell(c.f, rest[c.k], rest[`prev_${c.k}`], 'pct'), gs: c.gs, strong: c.strong })) })
            Object.assign(tot, Object.fromEntries(KEYS.flatMap((k) => [[k, tot[k] + rest[k]], [`prev_${k}`, rest[`prev_${k}`] == null ? tot[`prev_${k}`] : tot[`prev_${k}`] + rest[`prev_${k}`]]])))
            tot.avg_duration = tot.calls ? tot.total_duration / tot.calls : null
            tot.prev_avg_duration = tot.prev_calls ? tot.prev_total_duration / tot.prev_calls : null
        }
    }
    return { total: cells(tot), rows }
})
// ─── États de la page, pour les contrôles et les captures (ui:check, ui:shots) : développement seulement ─────────
// Rien n'est écrit : les états posent des filtres (relus au serveur) ou des valeurs locales (chargement, erreur).
if (import.meta.env.DEV) {
    const sleep = (ms) => new Promise((r) => setTimeout(r, ms))
    const until = async (ok, ms = 60000) => { for (let t = 0; !ok(); t += 50) { if (t > ms) throw new Error('délai dépassé'); await sleep(50) } }
    const ready = () => until(() => D.daily && !loading.value)
    // Après un changement de filtre (useFilters attend 250 ms) : chiffres relus
    const settle = async () => { await sleep(400); await ready(); await nextTick() }
    const firstDay = () => table.value?.weeks[0]?.days[0]
    async function openBusiest() {
        await ready()
        const top = [...(D.daily?.items ?? [])].sort((a, b) => b.calls - a.calls)[0]
        const d = top && table.value?.weeks.flatMap((w) => w.days).find((x) => x.key === top.date)
        if (!d) throw new Error('aucun jour')
        openDay(d)
        await until(() => hourView.value || modal.error)
        await nextTick()
    }
    const STATES = {
        chargement: async () => { await ready(); seq++; Object.assign(D, { daily: null, disp: null, brands: null, sources: null, companies: null }); loading.value = true; await nextTick() },
        rechargement: async () => { await ready(); seq++; loading.value = true; await nextTick() },
        erreur: async () => { await ready(); seq++; Object.assign(D, { daily: null, disp: null, brands: null, sources: null, companies: null }); error.value = 'HTTP 500'; loading.value = false; await nextTick() },
        'erreur-rechargement': async () => { await ready(); seq++; error.value = 'HTTP 500'; await nextTick() },
        filtres: async () => { await ready(); f.platform = ['selfhosted']; await settle() },
        'filtres-vide': async () => { await ready(); f.agent_name = ['aucun-agent-de-ce-nom']; await settle() },
        colonnes: async () => { await ready(); colsOpen.value = true; await nextTick() },
        'colonnes-ajoutees': async () => { await ready(); EXTRA.forEach((x) => (f[x.k] = true)); await settle() },
        'valeur-comparee': async () => { await ready(); cmpMode.value = 'prev'; await nextTick() },
        'marques-par-benefice': async () => { await ready(); brandSort.value = 'benefice'; await nextTick() },
        'fenetre-chargement': async () => { await ready(); const d = firstDay(); if (!d) throw new Error('aucun jour'); openDay(d); modal.key = null; await nextTick() },
        // Fenêtre heure par heure du jour le plus chargé du mois, sans puis avec toutes les options de colonnes
        'fenetre-heures': () => openBusiest(),
        'fenetre-heures-options': async () => { await ready(); EXTRA.forEach((x) => (f[x.k] = true)); await settle(); await openBusiest() },
        'fenetre-erreur': async () => { await ready(); const d = firstDay(); if (!d) throw new Error('aucun jour'); openDay(d); modal.key = null; modal.error = 'HTTP 500'; await nextTick() },
        // Recherche globale (palette de la barre du haut, AppLayout) : valeurs de la base de dev
        recherche: () => search(''),
        'recherche-recents': () => {
            ;[{ kind: 'page', title: 'Routage', sub: 'Numéros', href: '/phonenumbers?vue=routage' }, { kind: 'brand', title: 'Orange', sub: '09 69 39 39 00', href: '/brands/410/edit' }, { kind: 'call', title: 'Appel n° 1808095', sub: '19 oct. 21:23 · GLS (principal) · dedi016', href: '/calls?appel=1808095' }].forEach(pushRecent)
            return search('')
        },
        'recherche-appel': () => search('1808095'),
        'recherche-numero-du-parc': () => search('08 93 04 06 75'),
        'recherche-numero-partiel': () => search('0893'),
        // Appelant et numéro en liste noire lus dans la base au moment de l'état (aucun numéro réel écrit dans le code)
        'recherche-appelant': async () => search(await blacklisted('total')),
        'recherche-liste-noire': async () => search(await blacklisted('dernier')),
        'recherche-marque': () => search('orange'),
        'recherche-nom-long': () => search('vitalaire'),
        'recherche-desactivee': () => search('telekom'),
        'recherche-numero-etranger': () => search('+32 2 745 95 00'),
        'recherche-agent': () => search('dedi003'),
        'recherche-agents': () => search('dedi01'),
        'recherche-page': () => search('rout'),
        'recherche-aucun': () => search('zzqx'),
        'recherche-erreur': () => search('orange', true),
        'recherche-numero-inconnu': () => search('06 00 00 00 01'),
        'recherche-appel-inconnu': () => search('9999999'),
        // Saisie en cours : réponse précédente en retrait, loupe qui tourne (la nouvelle réponse est retenue)
        'recherche-chargement': async () => { await search('orange'); palette.hold = true; palette.q = 'orange b'; await sleep(300) },
    }
    // Numéro inscrit sur la liste noire, écrit comme on le tape : « total » = l'appelant qui a le plus d'appels, « dernier » = le plus récent
    async function blacklisted(sort) {
        const j = await get(`/data/blacklists?${new URLSearchParams({ sort, dir: 'desc' })}`)
        const n = j.items?.[0]?.phonenumber
        if (!n) throw new Error('liste noire vide')
        return String(n).replace(/^\+33(\d{9})$/, '0$1').replace(/(\d{2})(?=\d)/g, '$1 ')
    }
    async function search(text, fail = false) {
        await ready()
        palette.fail = fail
        palette.hold = false
        palette.open = true
        palette.q = text
        await sleep(50)
        await until(() => !palette.busy)
        await nextTick()
    }
    onMounted(() => {
        window.__uiStates = Object.keys(STATES)
        window.__uiSetState = (name) => STATES[name]()
    })
    onBeforeUnmount(() => {
        delete window.__uiStates
        delete window.__uiSetState
        Object.assign(palette, { open: false, q: '', fail: false, hold: false })
    })
}
</script>

<template>
    <Head title="Dashboard" />
    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <h1 class="ui-h1">Dashboard</h1>
                <MonthStepper v-model="f.month" />
                <!-- Mois en cours : l'heure des chiffres (maintenant − 45 min, le CA d'un appel est calculé 45 min après lui) -->
                <div class="ui-head-aside"><span v-if="cutoff" class="ui-note">Chiffres jusqu'à {{ cutoff }}</span></div>
            </div>

            <FilterPills :filters="f" :fields="FIELDS" :options="options" />

            <!-- Le code d'erreur (« HTTP 500 ») en infobulle seulement -->
            <div v-if="error" :title="`Erreur : ${error}`"><Notice tone="error" :text="loadError(D.daily && loadedAt)" action="Réessayer" :busy="loading" :closable="false" @act="load" /></div>

            <template v-if="D.daily || !error">
            <!-- ═══ Jour par jour ═══ -->
            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">Jour par jour</h2>
                    <!-- La base de comparaison en sous-titre (comme les autres blocs) ; la règle de couleur dans l'infobulle d'« Écart » (P4) -->
                    <span class="ui-sec-sub">jour vs J-7, semaine vs S-1</span>
                    <div class="ui-sec-tools">
                        <div class="ui-seg" role="group" aria-label="Sous chaque valeur">
                            <button type="button" :class="cmpMode === 'delta' && 'on'" title="Écart de 10 % ou plus : en vert quand les volumes et les montants montent ou que l'attente d'un agent baisse, en rouge dans l'autre sens ; non décrochés en gris ; pas de couleur le dimanche" @click="cmpMode = 'delta'">Écart</button>
                            <button type="button" :class="cmpMode === 'prev' && 'on'" @click="cmpMode = 'prev'">Valeur comparée</button>
                        </div>
                        <div class="cols">
                            <button type="button" class="ui-btn" :aria-expanded="colsOpen" @click="colsOpen = !colsOpen"><Columns3 :size="14" :stroke-width="2" />Colonnes<span v-if="extraCount" class="ui-cnt">{{ extraCount }}</span></button>
                            <div v-if="colsOpen" class="ui-pop right">
                                <div class="ui-pop-l">
                                    <label v-for="x in EXTRA" :key="x.k" class="ui-opt"><input v-model="f[x.k]" type="checkbox" /><span>{{ x.label }}</span></label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="ui-card" :class="loading && 'ui-dim'" :data-shot="table?.weeks.some((w) => w.days.some((d) => d.has)) ? 'jour' : undefined" data-shot-click="tbody tr.r-link.has >> nth=0">
                    <ScrollBox>
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th class="l">Date</th>
                                <th v-for="c in COLS" :key="c.k" :class="c.gs && 'gs'" :title="c.tip">{{ c.label }}</th>
                            </tr>
                        </thead>
                        <tbody v-if="!table"><tr v-for="n in 10" :key="n"><td class="l"><div class="ui-sk ph sm">{{ vsPrev }}</div></td><td v-for="c in COLS" :key="c.k" :class="c.gs && 'gs'"><div class="ui-sk ph">{{ PH[c.k] }}</div></td></tr></tbody>
                        <tbody v-else-if="table.empty"><tr><td :colspan="COLS.length + 1" class="l empty">{{ emptyCalls() }}</td></tr></tbody>
                        <template v-else>
                            <tbody>
                                <tr class="r-total">
                                    <td class="l"><span class="lbl">{{ table.month.label }}</span><div class="sub">{{ table.month.sub }}</div></td>
                                    <td v-for="(c, i) in table.month.cells" :key="i" :class="[c.gs && 'gs', c.strong && 'strong', isNil(c.v) && 'zero']" :title="c.tip"><div class="v">{{ c.v }}</div><div class="d" :class="c.tone" :data-gap="c.gap">{{ c.c }}</div></td>
                                </tr>
                            </tbody>
                            <tbody v-for="w in table.weeks" :key="w.key">
                                <tr class="r-week">
                                    <td class="l"><span class="lbl">{{ w.label }}</span><div class="sub">{{ w.range }}</div></td>
                                    <td v-for="(c, i) in w.cells" :key="i" :class="[c.gs && 'gs', c.strong && 'strong', isNil(c.v) && 'zero']" :title="c.tip"><div class="v">{{ c.v }}</div><div class="d" :class="c.tone" :data-gap="c.gap">{{ c.c }}</div></td>
                                </tr>
                                <tr v-for="d in w.days" :key="d.key" class="r-link" :class="[d.sun && 'sun', d.has && 'has']" @click="openDay(d)">
                                    <td class="l" :title="d.sun ? 'Dimanche : écarts sans couleur' : undefined"><span class="wd">{{ d.wd }}</span><span class="dn">{{ d.d }}</span><span v-if="d.today" class="ui-now">en cours</span></td>
                                    <td v-for="(c, i) in d.cells" :key="i" :class="[c.gs && 'gs', c.strong && 'strong', isNil(c.v) && 'zero']" :title="c.tip"><div class="v">{{ c.v }}</div><div class="d" :class="c.tone" :data-gap="c.gap">{{ c.c }}</div></td>
                                </tr>
                            </tbody>
                        </template>
                    </table>
                    </ScrollBox>
                </div>
            </section>

            <!-- ═══ Marques ═══ -->
            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">Marques</h2>
                    <span class="ui-sec-sub">{{ brandView?.count ? `${plural(brandView.count, 'marque')} avec au moins un appel` : '' }}</span>
                    <div class="ui-sec-tools"><a href="/brands" class="ui-more">Toutes les marques<ChevronRight :size="14" :stroke-width="2" /></a></div>
                </div>
                <!-- Sans marque à montrer : pas de mosaïque vide, le tableau garde son en-tête et dit pourquoi, comme les autres blocs
                     (même texte vide du kit, td.empty : D20, N7) -->
                <div v-if="!brandView || brandView.items.length" class="ui-card pad" :class="loading && 'ui-dim'">
                    <div class="tm-head">
                        <span class="ui-muted">Taille : nombre d'appels · couleur : bénéfice par appel</span>
                        <span class="tm-legend">
                            <span v-for="l in brandView?.legend ?? []" :key="l.i" class="lg-item"><i :style="{ background: `var(--rk-${l.i})` }" />{{ l.label }}</span>
                        </span>
                    </div>
                    <Treemap v-if="brandView?.items.length" :items="brandView.items" :height="380" />
                    <div v-else class="ui-sk" style="height: 380px" />
                    <div v-if="brandView?.items.length" class="ui-note">Les {{ brandView.topCount }} marques qui reçoivent le plus d'appels ({{ nf(brandView.topShare, 0) }} % des appels), en cinq niveaux de même taille.</div>
                </div>
                <div class="ui-card" :class="loading && 'ui-dim'">
                    <ScrollBox>
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th class="l">Marque</th>
                                <th v-for="c in BRAND_COLS" :key="c.k" :class="[c.gs && 'gs', 'sortable', brandSort === c.k && 'sorted']" :title="c.tip" @click="brandSort = c.k">{{ c.label }}<ChevronDown v-if="brandSort === c.k" :size="12" :stroke-width="2.4" class="sort-i" /></th>
                            </tr>
                        </thead>
                        <tbody v-if="!brandView"><tr v-for="n in 5" :key="n"><td :colspan="BRAND_COLS.length + 1"><div class="ui-sk" /></td></tr></tbody>
                        <tbody v-else-if="!brandView.table.length"><tr><td :colspan="BRAND_COLS.length + 1" class="l empty">{{ brandView.allCalls ? (brandView.allCalls > 1 ? `Aucun des ${nf(brandView.allCalls)} appels n'a de marque.` : `L'appel n'a pas de marque.`) : emptyCalls() }}</td></tr></tbody>
                        <tbody v-else>
                            <!-- Rangée : la fiche de la marque (vrai lien sur le nom : ⌘-clic, nouvel onglet) ; sans fiche, rien ne s'ouvre -->
                            <tr v-for="(b, i) in brandView.table" :key="b.name" :class="b.id ? 'r-link' : 'r-plain'" @click="openBrand($event, b)" @auxclick="openBrand($event, b)">
                                <td class="l"><span class="rank">{{ i + 1 }}</span><a v-if="b.id" :href="brandHref(b)" class="bl">{{ b.name }}</a><template v-else>{{ b.name }}</template></td>
                                <td v-for="c in BRAND_COLS" :key="c.k" :class="[c.gs && 'gs', c.strong && 'strong', isNil(c.f(b[c.k])) && 'zero']"><div class="v">{{ c.f(b[c.k]) }}</div></td>
                            </tr>
                        </tbody>
                    </table>
                    </ScrollBox>
                </div>
            </section>

            <!-- ═══ Affichages des numéros, par source ═══ -->
            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">Affichages des numéros, par source</h2>
                    <!-- « aucun affichage enregistré » seulement quand le tableau a des rangées : sinon le corps le dit (N8) -->
                    <span class="ui-sec-sub">vs {{ prevMonthName }}, à jour égal{{ noDisp && sourceRows?.rows.length ? ' · aucun affichage enregistré' : '' }}</span>
                </div>
                <!-- Sans affichage enregistré (Source et Appels seulement) : carte ajustée au tableau (.fit, petit tableau), pas 1 000 px de vide -->
                <div class="ui-card" :class="[loading && 'ui-dim', (noDisp || (sourceRows && !sourceRows.rows.length)) && 'fit']" :data-shot="sourceRows?.rows.length ? 'source' : undefined" data-shot-click="tbody tr.r-link >> nth=0">
                    <ScrollBox>
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th class="l">Source</th>
                                <th v-if="!noDisp" class="l" title="D'où viennent la plupart des demandes d'affichage">Mode</th>
                                <th v-for="c in srcCols" :key="c.k" :class="c.gs && 'gs'" :title="c.tip">{{ c.label }}</th>
                            </tr>
                        </thead>
                        <tbody v-if="!sourceRows"><tr v-for="n in 5" :key="n"><td :colspan="srcCols.length + 2"><div class="ui-sk" /></td></tr></tbody>
                        <tbody v-else-if="!sourceRows.rows.length"><tr><td :colspan="srcCols.length + 2" class="l empty">{{ hasFilters ? 'Aucun affichage ni appel de source avec ces filtres.' : 'Aucun affichage ni appel de source sur cette période.' }}</td></tr></tbody>
                        <tbody v-else>
                            <tr class="r-total">
                                <td class="l"><span class="lbl">Total</span></td>
                                <td v-if="!noDisp" class="l" />
                                <td v-for="c in srcCols" :key="c.k" :class="[sourceRows.total[c.k].gs && 'gs', isNil(sourceRows.total[c.k].v) && 'zero']" :title="sourceRows.total[c.k].tip"><div class="v">{{ sourceRows.total[c.k].v }}</div><div class="d" :class="sourceRows.total[c.k].tone" :data-gap="sourceRows.total[c.k].gap">{{ sourceRows.total[c.k].c }}</div></td>
                            </tr>
                            <tr v-for="r in sourceRows.rows" :key="r.id" class="r-link" @click="openSource(r)">
                                <td class="l"><span class="lbl"><EntityName kind="source" :name="r.name" /></span></td>
                                <td v-if="!noDisp" class="l" :class="!r.mode && 'zero'"><span v-if="r.mode" class="ui-tag">{{ r.mode }}</span><template v-else>—</template></td>
                                <td v-for="c in srcCols" :key="c.k" :class="[r.c[c.k].gs && 'gs', isNil(r.c[c.k].v) && 'zero']" :title="r.c[c.k].tip"><div class="v">{{ r.c[c.k].v }}</div><div class="d" :class="r.c[c.k].tone" :data-gap="r.c[c.k].gap">{{ r.c[c.k].c }}</div></td>
                            </tr>
                        </tbody>
                    </table>
                    </ScrollBox>
                </div>
            </section>

            <!-- ═══ Par company ═══ -->
            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">Par company</h2>
                    <span class="ui-sec-sub">{{ vsPrev }}</span>
                </div>
                <div class="ui-card" :class="loading && 'ui-dim'">
                    <ScrollBox>
                    <table class="ui-table">
                        <!-- Trié par bénéfice : l'en-tête le montre, comme Marques -->
                        <thead><tr><th class="l">Company</th><th v-for="c in COMPANY_COLS" :key="c.k" :class="[c.gs && 'gs', c.k === 'benefice' && 'sorted']" :title="c.k === 'benefice' ? 'Trié par bénéfice' : undefined">{{ c.label }}<ChevronDown v-if="c.k === 'benefice'" :size="12" :stroke-width="2.4" class="sort-i" /></th></tr></thead>
                        <tbody v-if="!companyRows"><tr v-for="n in 4" :key="n"><td class="l"><div class="ui-sk ph">Vantage Conseil</div></td><td v-for="c in COMPANY_COLS" :key="c.k" :class="c.gs && 'gs'"><div class="ui-sk ph">{{ PH[c.k] }}</div></td></tr></tbody>
                        <tbody v-else-if="!companyRows.rows.length"><tr><td :colspan="COMPANY_COLS.length + 1" class="l empty">{{ emptyCalls() }}</td></tr></tbody>
                        <tbody v-else>
                            <tr class="r-total">
                                <td class="l"><span class="lbl">Total</span></td>
                                <td v-for="(c, i) in companyRows.total" :key="i" :class="[c.gs && 'gs', c.strong && 'strong', isNil(c.v) && 'zero']" :title="c.tip"><div class="v">{{ c.v }}</div><div class="d" :class="c.tone" :data-gap="c.gap">{{ c.c }}</div></td>
                            </tr>
                            <tr v-for="r in companyRows.rows" :key="r.name" class="r-plain">
                                <td v-if="r.none" class="l" title="Appels sans company (Jour par jour − somme des companies)"><span class="lbl ui-muted">{{ r.name }}</span></td>
                                <td v-else class="l"><span class="lbl"><EntityName kind="company" :name="r.name" :color="r.color" /></span></td>
                                <td v-for="(c, i) in r.cells" :key="i" :class="[c.gs && 'gs', c.strong && 'strong', isNil(c.v) && 'zero']" :title="c.tip"><div class="v">{{ c.v }}</div><div class="d" :class="c.tone" :data-gap="c.gap">{{ c.c }}</div></td>
                            </tr>
                        </tbody>
                    </table>
                    </ScrollBox>
                </div>
            </section>
            </template>
        </div>

        <!-- ═══ Fenêtre de détail ═══ -->
        <!-- Fenêtre d'une source sans affichage enregistré (Date et Appels seulement) : ajustée à son contenu, pas 1 000 px de vide -->
        <DetailDialog v-model:open="modal.open" :title="modal.title" :sub="modalSub" :fit="(modal.kind === 'source' && modal.cols.length < 3) || modal.kind === 'missing' || modal.kind === 'hour'" :wide="modal.kind === 'hour'" :link="modal.kind !== 'missing'">
            <p v-if="modal.missing" class="ui-note dlg-msg">{{ modal.missing }}</p>
            <div v-else-if="modal.error" class="dlg-msg" :title="`Erreur : ${modal.error}`"><Notice tone="error" text="Impossible de charger le détail." action="Réessayer" :closable="false" @act="modal.retry?.()" /></div>
            <div v-else-if="!modal.rows" class="ui-sk" />
            <p v-else-if="!modal.rows.length" class="ui-note dlg-msg">{{ modal.kind === 'hour' ? emptyCalls('ce jour-là') : hasFilters ? 'Aucun affichage ce mois-ci avec ces filtres.' : 'Aucun affichage ce mois-ci.' }}</p>
            <table v-else-if="modal.kind === 'hour' && hourView" class="ui-table">
                <thead><tr><th class="l">Heure</th><th v-for="c in hourCols" :key="c.k" :class="c.gs && 'gs'" :title="c.tip">{{ c.label }}</th></tr></thead>
                <tbody>
                    <!-- Dimanche : écarts sans couleur, comme la rangée du jour -->
                    <tr class="r-total" :class="modal.sun && 'sun'">
                        <td class="l"><span class="lbl">Journée</span></td>
                        <td v-for="(c, i) in hourView.total" :key="i" :class="[c.gs && 'gs', c.strong && 'strong', isNil(c.v) && 'zero']" :title="c.tip"><div class="v">{{ c.v }}</div><div class="d" :class="c.tone" :data-gap="c.gap">{{ c.c }}</div></td>
                    </tr>
                    <tr v-for="r in hourView.rows" :key="r.key" class="r-plain" :class="modal.sun && 'sun'">
                        <td class="l dim-l">{{ r.label }}</td>
                        <td v-for="(c, i) in r.cells" :key="i" :class="[c.gs && 'gs', c.strong && 'strong', isNil(c.v) && 'zero']" :title="c.tip"><div class="v">{{ c.v }}</div><div class="d" :class="c.tone" :data-gap="c.gap">{{ c.c }}</div></td>
                    </tr>
                </tbody>
            </table>
            <table v-else class="ui-table">
                <thead><tr><th class="l">Date</th><th v-for="c in modal.cols" :key="c.k" :class="c.gs && 'gs'" :title="c.tip">{{ c.label }}</th></tr></thead>
                <tbody>
                    <!-- Rangée du mois en tête, comme Jour par jour -->
                    <tr class="r-total">
                        <td class="l"><span class="lbl">{{ modal.total.label }}</span><div class="sub">{{ modal.total.sub }}</div></td>
                        <td v-for="c in modal.cols" :key="c.k" :class="[modal.total.c[c.k].gs && 'gs', isNil(modal.total.c[c.k].v) && 'zero']" :title="modal.total.c[c.k].tip"><div class="v">{{ modal.total.c[c.k].v }}</div><div class="d" :class="modal.total.c[c.k].tone" :data-gap="modal.total.c[c.k].gap">{{ modal.total.c[c.k].c }}</div></td>
                    </tr>
                    <tr v-for="r in modal.rows" :key="r.key" class="r-plain" :class="r.sun && 'sun'">
                        <td class="l"><span class="wd">{{ r.wd }}</span><span class="dn">{{ r.d }}</span></td>
                        <td v-for="c in modal.cols" :key="c.k" :class="[r.c[c.k].gs && 'gs', isNil(r.c[c.k].v) && 'zero']" :title="r.c[c.k].tip"><div class="v">{{ r.c[c.k].v }}</div><div class="d" :class="r.c[c.k].tone" :data-gap="r.c[c.k].gap">{{ r.c[c.k].c }}</div></td>
                    </tr>
                </tbody>
            </table>
        </DetailDialog>
    </AppLayout>
</template>

<style scoped>
.cols { position: relative; }
.wd { display: inline-block; width: 34px; color: var(--tx-3); }
.dn { color: var(--tx); }
.sun .dn { color: var(--tx-3); }
.dim-l { color: var(--tx-2); }
.dlg-msg { padding: 18px 20px; }
/* Période d'une semaine sur une ligne (téléphone compris) : toutes les rangées gardent la même hauteur */
.r-week .sub, .r-total .sub { white-space: nowrap; }
/* Squelette d'une case : la largeur d'une valeur type, texte invisible */
.ui-sk.ph { display: inline-block; height: 14px; color: transparent; font-size: 13.5px; line-height: 14px; vertical-align: top; user-select: none; }
/* Libellé de la ligne du mois : la largeur de son sous-titre (12 px), le plus long de la colonne */
.ui-sk.ph.sm { font-size: 12px; }
.rank { display: inline-block; width: 26px; color: var(--tx-4); }
.sort-i { display: inline-block; margin-left: 3px; vertical-align: -1px; }
.tm-head { display: flex; align-items: center; gap: 16px; font-size: 12.5px; }
.bl { color: inherit; text-decoration: none; }
.bl:hover { color: var(--acc); }
.tm-legend { margin-left: auto; display: flex; gap: 14px; color: var(--tx-2); white-space: nowrap; }
.lg-item { display: inline-flex; align-items: center; gap: 6px; }
.lg-item i { width: 12px; height: 12px; border-radius: 3px; box-shadow: inset 0 0 0 1px var(--line-2); }
@media (max-width: 1320px) {
    .tm-head { flex-direction: column; align-items: flex-start; gap: 8px; }
    .tm-legend { margin-left: 0; }
}
</style>
