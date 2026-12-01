<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import { ArrowDown, ArrowUp, ChevronDown, ChevronRight, Download, FileText, Info } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import ReportPeriodPicker from '@/components/ReportPeriodPicker.vue'
import TrendChart from '@/components/TrendChart.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FormRow from '@/components/kit/FormRow.vue'
import Notice from '@/components/kit/Notice.vue'
import SearchField from '@/components/kit/SearchField.vue'
import SelectField from '@/components/kit/SelectField.vue'
import { isNil } from '@/components/kit/table.js'
import {
    addDays, addSums, daysBetween, fmt, formatRange, iso, metrics, parseIso, variation, weekStart,
} from '@/lib/performance'
import { QUALITY_SCALE } from '@/lib/quality'

/**
 * Performance CC : l'ancienne page « Performance call centers », reprise telle quelle (mêmes blocs, calculs, filtres, exports
 * et rapport) et habillée avec le kit (theme.css, classes ui-*, clair et sombre). Chiffres : GET /data/callcenter-performance
 * (CallcenterPerformanceController). La page Centres (/callcenters) en est la refonte, à part.
 */

// Zéro ou « — » : gris (kit/table.js, règle commune des tableaux)
const zero = (text) => isNil(String(text ?? '—').replace(/ /g, ' '))

// Coût effectif d'une minute où l'agent parle vraiment avec un client
const TALK_COST_HINT =
    'Coût du centre sur la période divisé par les minutes de conversation (pause et transfert exclus). ' +
    'Pour un agent : part du coût du centre au prorata de ses jours travaillés.'

const NET_MARGIN_HINT = 'Payout − coût sources − coût du centre'

// ─── Période ──────────────────────────────────────────────────────────────────
const PRESETS = [
    { key: 'today', label: "Aujourd'hui" },
    { key: 'yesterday', label: 'Hier' },
    { key: '7d', label: '7 derniers jours' },
    { key: 'this_month', label: 'Mois en cours' },
    { key: 'last_month', label: 'Mois précédent' },
    { key: 'custom', label: 'Personnalisée' },
]

const preset = ref('7d')
const customFrom = ref(iso(addDays(new Date(), -30)))
const customTo = ref(iso(new Date()))
const compare = ref(true)
// dedi005 / dedi015 dans un groupe à part (config/callcenters.php)
const splitRemote = ref(false)

// Centres : ceux de la config cochés par défaut, les autres décochés.
// overrides garde les choix manuels d'un chargement à l'autre.
const overrides = ref({})

const period = computed(() => {
    const today = new Date()
    const y = today.getFullYear()
    const m = today.getMonth()
    switch (preset.value) {
        case 'today':
            return { from: iso(today), to: iso(today) }
        case 'yesterday':
            return { from: iso(addDays(today, -1)), to: iso(addDays(today, -1)) }
        case '7d':
            return { from: iso(addDays(today, -6)), to: iso(today) }
        case 'this_month':
            return { from: iso(new Date(y, m, 1)), to: iso(today) }
        case 'last_month':
            return { from: iso(new Date(y, m - 1, 1)), to: iso(new Date(y, m, 0)) }
        default:
            return { from: customFrom.value, to: customTo.value }
    }
})

// Période de comparaison : mois précédent pour les mois, sinon la même durée juste avant
const previousPeriod = computed(() => {
    const { from, to } = period.value
    const f = parseIso(from)
    if (preset.value === 'last_month') {
        return { from: iso(new Date(f.getFullYear(), f.getMonth() - 1, 1)), to: iso(new Date(f.getFullYear(), f.getMonth(), 0)) }
    }
    if (preset.value === 'this_month') {
        const t = parseIso(to)
        const lastDay = new Date(t.getFullYear(), t.getMonth(), 0).getDate()
        return {
            from: iso(new Date(f.getFullYear(), f.getMonth() - 1, 1)),
            to: iso(new Date(t.getFullYear(), t.getMonth() - 1, Math.min(t.getDate(), lastDay))),
        }
    }
    const length = daysBetween(from, to)
    return { from: iso(addDays(f, -length)), to: iso(addDays(f, -1)) }
})

// Filtres modifiés par rapport aux valeurs par défaut
const hasActiveFilters = computed(() => preset.value !== '7d' || !compare.value || splitRemote.value || Object.keys(overrides.value).length > 0)
function resetFilters() {
    preset.value = '7d'
    compare.value = true
    splitRemote.value = false
    overrides.value = {}
}

const periodValid = computed(() => period.value.from && period.value.to && period.value.from <= period.value.to)

// ─── Chargement ───────────────────────────────────────────────────────────────
const data = ref(null)
const loading = ref(false)
const error = ref(null)

async function load() {
    if (!periodValid.value) return
    loading.value = true
    error.value = null
    expandedAgent.value = null
    const params = new URLSearchParams(period.value)
    if (splitRemote.value) params.set('split_remote', '1')
    if (compare.value) {
        params.set('prev_from', previousPeriod.value.from)
        params.set('prev_to', previousPeriod.value.to)
        // Graphiques : chaque jour comparé au même jour de la semaine précédente
        params.set('cmp_from', iso(addDays(parseIso(period.value.from), -7)))
        params.set('cmp_to', iso(addDays(parseIso(period.value.to), -7)))
    }
    try {
        const res = await fetch(`/data/callcenter-performance?${params}`, { headers: { Accept: 'application/json' } })
        if (!res.ok) throw new Error(`Erreur HTTP ${res.status}`)
        data.value = await res.json()
    } catch (e) {
        error.value = e.message
    } finally {
        loading.value = false
    }
}

// ─── Centres ──────────────────────────────────────────────────────────────────
const isSelected = (c) => overrides.value[c.id] ?? c.tracked
const selected = computed(() => (data.value?.centers ?? []).filter(isSelected).map((c) => c.id))
function toggleCenter(c) {
    overrides.value = { ...overrides.value, [c.id]: !isSelected(c) }
}

const centersById = computed(() => Object.fromEntries((data.value?.centers ?? []).map((c) => [c.id, c])))

// Indicateurs propres à la page, en plus de metrics()
function centerMetrics(s) {
    const m = metrics(s)
    return { ...m, agents_per_day: m.days ? m.agent_days / m.days : null, calls_per_day: m.days ? m.calls / m.days : null }
}

const centers = computed(() =>
    (data.value?.centers ?? [])
        .filter((c) => selected.value.includes(c.id))
        .map((c) => {
            const prev = data.value.previous?.find((p) => p.id === c.id)
            return { ...c, m: centerMetrics(c), prev: prev ? centerMetrics(prev) : null }
        }),
)

// Jours avec au moins un appel, tous centres sélectionnés confondus
const activeDays = computed(
    () => new Set((data.value?.daily ?? []).filter((r) => selected.value.includes(r.id)).map((r) => r.date)).size,
)

const totals = computed(() => {
    const m = metrics(addSums(centers.value))
    return { ...m, calls_per_day: activeDays.value ? m.calls / activeDays.value : null, payout_per_day: activeDays.value ? m.payout / activeDays.value : null }
})
const previousTotals = computed(() => {
    if (!data.value?.previous) return null
    const rows = data.value.previous.filter((p) => selected.value.includes(p.id))
    return rows.length ? metrics(addSums(rows)) : null
})

// 4 centres ou plus : cartes plus étroites sur grand écran
const compactCards = computed(() => centers.value.length >= 4)

const costEstimated = computed(() => centers.value.some((c) => c.cost_estimated))
const costMissing = computed(() => centers.value.some((c) => c.cost === null))

// Meilleur centre sur un indicateur ('max' ou 'min'), seulement s'il y a de quoi comparer
function bestId(key, direction) {
    if (!direction || centers.value.length < 2) return null
    const values = centers.value.filter((c) => c.m[key] !== null && c.m[key] !== undefined)
    if (values.length < 2) return null
    return values.reduce((a, b) => ((direction === 'max' ? b.m[key] > a.m[key] : b.m[key] < a.m[key]) ? b : a)).id
}

// Écarts affichés en gris, sans jugement bon / mauvais (choix volontaire, à revoir plus tard).
// `better` indique quand même le sens favorable de chaque indicateur.
function variationClass() {
    return 'vn'
}

// ─── Synthèse ─────────────────────────────────────────────────────────────────
// better : sens dans lequel une hausse est positive
const KPIS = [
    { key: 'calls', label: 'Appels', format: fmt.int, better: 'up', sub: (t) => `${fmt.int(t.calls_per_day)} par jour` },
    { key: 'payout', label: 'Payout', format: (v) => fmt.eur(v), better: 'up', sub: (t) => `${fmt.eur(t.payout_per_day)} par jour` },
    { key: 'net_margin', label: 'Marge nette', format: (v) => fmt.eur(v), better: 'up', sub: (t) => (t.cost === null ? 'coût non renseigné' : `${fmt.pct(t.net_margin_rate)} du payout · ${fmt.eur(t.margin)} hors sources${t.cost_estimated ? ' · coût estimé' : ''}`) },
    { key: 'payout_per_agent_day', label: 'Payout / journée-agent', format: (v) => fmt.eur(v), better: 'up', sub: (t) => `${fmt.dec(t.calls_per_agent_day)} appels par journée-agent` },
    { key: 'payout_per_agent_hour', label: 'Payout / heure agent', format: (v) => fmt.eur(v, 2), better: 'up', sub: (t) => `${fmt.hours(t.agent_hours)} de temps agent` },
    { key: 'agent_ratio', label: 'Ratio temps agent', format: (v) => fmt.pct(v), better: 'down', sub: (t) => `agent ${fmt.dur(t.avg_agent)} sur ${fmt.dur(t.avg_total)} par appel` },
]

// ─── Cartes des centres ───────────────────────────────────────────────────────
const CARD_GROUPS = [
    {
        title: 'Volume',
        rows: [
            { key: 'calls', label: 'Appels', format: fmt.int },
            { key: 'calls_per_day', label: 'Appels par jour', format: fmt.int },
            { key: 'agents', label: 'Agents actifs', format: fmt.int },
            { key: 'agents_per_day', label: 'Agents par jour (moy.)', format: (v) => fmt.dec(v) },
            { key: 'calls_per_agent_day', label: 'Appels / agent / jour', format: (v) => fmt.dec(v), best: 'max' },
        ],
    },
    {
        title: 'Finance',
        rows: [
            { key: 'payout', label: 'Payout', format: (v) => fmt.eur(v) },
            { key: 'source_cost', label: 'Coût sources', format: (v) => fmt.eur(v) },
            { key: 'cost', label: 'Coût centre', format: (v) => fmt.eur(v) },
            { key: 'net_margin', label: 'Marge nette', format: (v) => fmt.eur(v), best: 'max', hint: NET_MARGIN_HINT },
            { key: 'net_margin_rate', label: 'Taux de marge nette', format: (v) => fmt.pct(v), best: 'max' },
            { key: 'margin', label: 'Marge après coût centre (hors sources)', format: (v) => fmt.eur(v), best: 'max' },
            { key: 'margin_rate', label: 'Taux de marge (hors sources)', format: (v) => fmt.pct(v), best: 'max' },
            { key: 'cost_per_talk_minute', label: 'Coût / minute parlée', format: (v) => fmt.eur(v, 3), best: 'min', hint: TALK_COST_HINT },
        ],
    },
    {
        title: 'Efficacité',
        rows: [
            { key: 'payout_per_agent_hour', label: 'Payout / heure agent', format: (v) => fmt.eur(v, 2), best: 'max' },
            { key: 'payout_per_call', label: 'Payout / appel', format: (v) => fmt.eur(v, 2), best: 'max' },
            { key: 'avg_total', label: 'Durée moy. d\'un appel', format: fmt.dur },
            { key: 'transfer_ratio', label: 'Part en transfert', format: (v) => fmt.pct(v), best: 'max' },
        ],
    },
    {
        title: 'Qualité audio',
        rows: [
            { key: 'quality_mos', label: 'Qualité moyenne', format: fmt.quality, best: 'max', hint: QUALITY_SCALE },
            { key: 'quality_degraded', label: 'Appels dégradés', format: fmt.int, hint: 'Appels mesurés avec un score inférieur à 3,1 (mauvais).' },
            { key: 'quality_calls', label: 'Appels mesurés', format: fmt.int, hint: 'Appels décrochés d\'au moins 5 s dont la qualité a été mesurée.' },
        ],
    },
]

// ─── Comparatif détaillé ──────────────────────────────────────────────────────
const TABLE = [
    {
        title: 'Activité',
        rows: [
            { key: 'calls', label: 'Appels', format: fmt.int },
            { key: 'calls_per_day', label: 'Appels par jour d\'activité', format: fmt.int },
            { key: 'agents', label: 'Agents actifs', format: fmt.int },
            { key: 'agents_per_day', label: 'Agents par jour (moyenne)', format: (v) => fmt.dec(v) },
            { key: 'agent_days', label: 'Journées-agent', format: fmt.int, secondary: true },
            { key: 'days', label: 'Jours d\'activité', format: fmt.int, secondary: true },
            { key: 'calls_per_agent_day', label: 'Appels par agent et par jour', format: (v) => fmt.dec(v), best: 'max' },
        ],
    },
    {
        title: 'Durées moyennes par appel',
        rows: [
            { key: 'avg_total', label: 'Durée totale', format: fmt.dur },
            { key: 'avg_wait', label: 'Attente initiale', format: fmt.dur },
            { key: 'avg_agent', label: 'Durée agent', format: fmt.dur },
            { key: 'avg_talk', label: 'dont conversation', format: fmt.dur, indent: true },
            { key: 'avg_pause', label: 'dont pause', format: fmt.dur, indent: true },
            { key: 'avg_transfer', label: 'Durée transfert', format: fmt.dur },
            { key: 'agent_ratio', label: 'Ratio temps agent', format: (v) => fmt.pct(v), best: 'min' },
            { key: 'transfer_ratio', label: 'Ratio transfert', format: (v) => fmt.pct(v), best: 'max' },
            { key: 'wait_ratio', label: 'Ratio attente', format: (v) => fmt.pct(v), secondary: true },
            { key: 'agent_hours', label: 'Temps agent total', format: fmt.hours, secondary: true },
        ],
    },
    {
        title: 'Financier',
        rows: [
            { key: 'payout', label: 'Payout', format: (v) => fmt.eur(v) },
            { key: 'payout_per_call', label: 'Payout par appel', format: (v) => fmt.eur(v, 2), best: 'max' },
            { key: 'source_cost', label: 'Coût sources', format: (v) => fmt.eur(v) },
            { key: 'cost', label: 'Coût du centre', format: (v) => fmt.eur(v), cost: true },
            { key: 'net_margin', label: 'Marge nette', format: (v) => fmt.eur(v), best: 'max', cost: true, hint: NET_MARGIN_HINT },
            { key: 'net_margin_rate', label: 'Taux de marge nette', format: (v) => fmt.pct(v), best: 'max', cost: true },
            { key: 'margin', label: 'Marge après coût centre (hors sources)', format: (v) => fmt.eur(v), best: 'max', cost: true },
            { key: 'margin_rate', label: 'Taux de marge (hors sources)', format: (v) => fmt.pct(v), best: 'max', cost: true },
            { key: 'payout_over_cost', label: 'Payout / coût', format: fmt.mult, best: 'max', secondary: true },
            { key: 'cost_per_call', label: 'Coût par appel', format: (v) => fmt.eur(v, 2), best: 'min', secondary: true },
            { key: 'net_margin_per_call', label: 'Marge nette par appel', format: (v) => fmt.eur(v, 2), best: 'max', secondary: true },
            { key: 'margin_per_call', label: 'Marge par appel (hors sources)', format: (v) => fmt.eur(v, 2), best: 'max', secondary: true },
            { key: 'cost_per_talk_minute', label: 'Coût par minute parlée', format: (v) => fmt.eur(v, 3), best: 'min', cost: true, hint: TALK_COST_HINT },
            { key: 'talk_minutes_per_agent_day', label: 'Minutes parlées par journée-agent', format: (v) => fmt.int(v), best: 'max', secondary: true },
            { key: 'payout_per_agent_hour', label: 'Payout / heure agent', format: (v) => fmt.eur(v, 2), best: 'max' },
            { key: 'payout_per_agent_day', label: 'Payout / journée-agent', format: (v) => fmt.eur(v), best: 'max' },
        ],
    },
    {
        title: 'Qualité audio',
        rows: [
            { key: 'quality_mos', label: 'Qualité moyenne', format: fmt.quality, best: 'max', hint: QUALITY_SCALE },
            { key: 'quality_degraded', label: 'Appels dégradés (score < 3,1)', format: fmt.int, best: 'min' },
            { key: 'quality_calls', label: 'Appels mesurés', format: fmt.int },
            { key: 'quality_coverage', label: 'Part des appels mesurés', format: (v) => fmt.pct(v), secondary: true },
        ],
    },
]

const showSecondary = ref(false)

// Colonne « Ensemble » : les moyennes par jour d'un centre ne s'additionnent pas
function totalValue(key) {
    if (key === 'agents_per_day' || key === 'days') return null
    return totals.value[key]
}

// ─── Évolution ────────────────────────────────────────────────────────────────
const TREND_METRICS = [
    { key: 'payout', label: 'Payout', format: (v) => fmt.eur(v) },
    { key: 'calls', label: 'Appels', format: fmt.int },
    { key: 'agents_per_day', label: 'Agents actifs', format: (v) => fmt.dec(v) },
    { key: 'calls_per_agent_day', label: 'Appels / agent', format: (v) => fmt.dec(v) },
    { key: 'payout_per_agent_day', label: 'Payout / journée-agent', format: (v) => fmt.eur(v) },
    { key: 'payout_per_agent_hour', label: 'Payout / h agent', format: (v) => fmt.eur(v) },
    { key: 'agent_ratio', label: 'Ratio temps agent', format: (v) => fmt.pct(v, 0) },
]

const trendMetric = ref('payout_per_agent_day')
const granularity = ref('auto')
const trendFormat = computed(() => TREND_METRICS.find((t) => t.key === trendMetric.value).format)

const bucketByWeek = computed(() =>
    granularity.value === 'week' || (granularity.value === 'auto' && daysBetween(period.value.from, period.value.to) > 62),
)

// Regroupe des lignes journalières (date + sommes) par jour ou semaine sur une période.
// Par jour, les dimanches sont ignorés : les centres sont fermés, ils feraient plonger les courbes.
function buildBuckets(rows, from = period.value.from, to = period.value.to) {
    const keyOf = (date) => (bucketByWeek.value ? weekStart(date) : date)
    const keys = []
    for (let d = parseIso(from); iso(d) <= to; d = addDays(d, 1)) {
        if (!bucketByWeek.value && d.getDay() === 0) continue
        const k = keyOf(iso(d))
        if (keys[keys.length - 1] !== k) keys.push(k)
    }
    const grouped = Object.fromEntries(keys.map((k) => [k, []]))
    for (const r of rows) grouped[keyOf(r.date)]?.push(r)
    return keys.map((k) => {
        if (!grouped[k].length) return { key: k, m: null }
        const m = metrics(addSums(grouped[k]))
        // Une ligne = un jour : agents par jour = journées-agent / jours avec activité
        return { key: k, m: { ...m, agents_per_day: m.agent_days / grouped[k].length } }
    })
}

function bucketLabel(key) {
    const label = parseIso(key).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' })
    return bucketByWeek.value ? `sem. ${label}` : label
}

function bucketTitle(key) {
    const d = parseIso(key)
    if (bucketByWeek.value) return `Semaine du ${d.toLocaleDateString('fr-FR', { day: 'numeric', month: 'long' })}`
    return d.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })
}

// Pas d'activité (centre fermé ce jour-là) : point vide plutôt qu'une chute à 0
function bucketValue(b, key) {
    if (!b.m) return null
    const v = b.m[key]
    return v === null || v === undefined ? null : Math.round(v * 10000) / 10000
}

const trend = computed(() => {
    const daily = data.value?.daily ?? []
    // Comparaison seulement par jour (par semaine, la semaine précédente est déjà le point d'avant)
    const compareDaily = compare.value && !bucketByWeek.value ? data.value?.compare_daily : null
    const perCenter = centers.value.map((c) => ({ center: c, buckets: buildBuckets(daily.filter((r) => r.id === c.id)) }))
    const keys = perCenter[0]?.buckets.map((b) => b.key) ?? []
    const series = perCenter.map(({ center, buckets }) => ({
        name: center.label,
        color: center.color,
        data: buckets.map((b) => bucketValue(b, trendMetric.value)),
    }))
    // En pointillés : le même jour de la semaine précédente (lundi avec le lundi d'avant)
    if (compareDaily) {
        for (const { center } of perCenter) {
            const rows = compareDaily.filter((r) => r.id === center.id)
            series.push({
                name: `${center.label} (sem. préc.)`,
                color: center.color,
                dashed: true,
                data: keys.map((key) => {
                    const row = rows.find((r) => r.date === iso(addDays(parseIso(key), -7)))
                    return row ? bucketValue({ m: { ...metrics(row), agents_per_day: Number(row.agent_days) } }, trendMetric.value) : null
                }),
            })
        }
    }
    return { categories: keys.map(bucketLabel), titles: keys.map(bucketTitle), series }
})

// ─── Activité par heure ───────────────────────────────────────────────────────
const decAuto = (v) => fmt.dec(v, Math.abs(v) >= 10 ? 0 : 1)
const HOUR_METRICS = [
    { key: 'calls', label: 'Appels par jour', format: decAuto },
    { key: 'agents', label: 'Agents en ligne', format: decAuto },
    { key: 'calls_per_agent', label: 'Appels par agent', format: (v) => fmt.dec(v) },
]
const hourMetric = ref('calls')

const hourly = computed(() => {
    const rows = (data.value?.hourly ?? []).filter((r) => selected.value.includes(r.id) && Number(r.calls) > 0)
    if (!rows.length) return null
    // Heures utiles : au moins 1 % de l'heure la plus chargée (évite une matinée vide pour quelques appels isolés)
    const perHour = {}
    for (const r of rows) perHour[r.hour] = (perHour[r.hour] ?? 0) + Number(r.calls)
    const peak = Math.max(...Object.values(perHour))
    const hours = Object.keys(perHour).map(Number).filter((h) => perHour[h] >= peak * 0.01)
    const range = []
    for (let h = Math.min(...hours); h <= Math.max(...hours); h++) range.push(h)

    // Moyennes par jour d'activité du centre
    const value = (c, r) => {
        if (!r || !c.m.days) return hourMetric.value === 'calls_per_agent' ? null : 0
        const calls = Number(r.calls) / c.m.days
        const agents = Number(r.agent_hours) / c.m.days
        if (hourMetric.value === 'calls') return calls
        if (hourMetric.value === 'agents') return agents
        return agents ? calls / agents : null
    }

    return {
        categories: range.map((h) => `${h}h`),
        titles: range.map((h) => `De ${h}h à ${h + 1}h`),
        series: centers.value.map((c) => ({
            name: c.label,
            color: c.color,
            data: range.map((h) => {
                const v = value(c, rows.find((r) => r.id === c.id && r.hour === h))
                return v === null ? null : Math.round(v * 100) / 100
            }),
        })),
        format: HOUR_METRICS.find((m) => m.key === hourMetric.value).format,
    }
})

// ─── Composition d'un appel ───────────────────────────────────────────────────
const PHASES = [
    { key: 'avg_wait', label: 'Attente initiale', color: '#e87ba4' },
    { key: 'avg_talk', label: 'Agent : conversation', color: '#4a3aa7' },
    { key: 'avg_pause', label: 'Agent : pause', color: '#9085e9' },
    { key: 'avg_transfer', label: 'Transfert', color: '#008300' },
]
const maxAvgTotal = computed(() => Math.max(...centers.value.map((c) => c.m.avg_total ?? 0), 1))
const phaseShare = (c, key) => Math.max(c.m[key] ?? 0, 0) / maxAvgTotal.value

// ─── Productivité ─────────────────────────────────────────────────────────────
const PRODUCTIVITY = [
    { key: 'payout_per_agent_hour', label: 'Payout par heure agent', hint: 'Une heure passée en ligne par un agent.', format: (v) => fmt.eur(v, 2) },
    { key: 'payout_per_agent_day', label: 'Payout par journée-agent', hint: 'Un agent sur une journée où il a pris des appels.', format: (v) => fmt.eur(v) },
    { key: 'calls_per_agent_day', label: 'Appels par agent et par jour', hint: 'Nombre d\'appels pris par un agent dans sa journée.', format: (v) => fmt.dec(v) },
]
const maxOf = (key) => Math.max(...centers.value.map((c) => c.m[key] ?? 0), 1)

// ─── Agents ───────────────────────────────────────────────────────────────────
const agentFilters = reactive({ search: '', center: '', hideSmall: true })
const agentSort = reactive({ key: 'calls', dir: 'desc' })

const AGENT_COLUMNS = [
    { key: 'calls', label: 'Appels', format: fmt.int },
    { key: 'days', label: 'Jours', format: fmt.int },
    { key: 'calls_per_day', label: 'Appels par jour', format: (v) => fmt.dec(v) },
    { key: 'payout', label: 'Payout', format: (v) => fmt.eur(v) },
    { key: 'payout_per_day', label: '€/jour', format: (v) => fmt.eur(v) },
    { key: 'net_margin', label: 'Marge nette', format: (v) => fmt.eur(v), hint: 'Payout − coût sources − part du coût du centre (au prorata des jours travaillés)' },
    { key: 'vs_center', label: 'vs centre', format: (v) => fmt.variation(v), hint: '€ / jour de l\'agent comparé au payout / journée-agent de son centre' },
    { key: 'payout_per_agent_hour', label: '€/h agent', format: (v) => fmt.eur(v, 2) },
    { key: 'payout_per_call', label: '€/appel', format: (v) => fmt.eur(v, 2) },
    { key: 'avg_agent', label: 'Durée agent', format: fmt.dur, hint: 'Moyenne par appel' },
    { key: 'avg_pause', label: 'Durée pause', format: fmt.dur, hint: 'Moyenne par appel : temps où l\'agent a mis le client en pause (compris dans la durée agent)' },
    { key: 'avg_transfer', label: 'Durée transfert', format: fmt.dur, hint: 'Moyenne par appel' },
    { key: 'agent_ratio', label: 'Ratio agent', format: (v) => fmt.pct(v) },
    { key: 'cost_per_talk_minute', label: 'Coût / min parlée', format: (v) => fmt.eur(v, 3), hint: TALK_COST_HINT },
    { key: 'quality_mos', label: 'Qualité audio', format: fmt.quality, hint: QUALITY_SCALE },
    { key: 'quality_degraded', label: 'Appels dégradés', format: fmt.int, hint: 'Appels mesurés avec un score inférieur à 3,1 (mauvais)' },
]

const agentKey = (a) => `${a.id}-${a.callcenter_id}`

// Part du coût du centre portée par un agent : au prorata de ses jours travaillés (journées-agent)
function agentCost(a) {
    const center = centersById.value[a.callcenter_id]
    if (!center || center.cost === null || center.cost === undefined || !Number(center.agent_days)) return null
    return (Number(center.cost) * Number(a.days)) / Number(center.agent_days)
}

function agentMetrics(a) {
    const m = metrics(a)
    const center = centersById.value[a.callcenter_id]
    const centerPerDay = center ? metrics(center).payout_per_agent_day : null
    const perDay = m.days ? m.payout / m.days : null
    return {
        ...m,
        calls_per_day: m.days ? m.calls / m.days : null,
        payout_per_day: perDay,
        talk_minutes_per_day: m.talk_minutes === null || !m.days ? null : m.talk_minutes / m.days,
        vs_center: perDay !== null && centerPerDay ? perDay / centerPerDay - 1 : null,
    }
}

const agentsInScope = computed(() =>
    (data.value?.agents ?? [])
        .filter((a) => selected.value.includes(a.callcenter_id))
        .filter((a) => !agentFilters.center || a.callcenter_id === agentFilters.center),
)

// Petit volume : moins de 10 % du nombre d'appels médian des agents affichés
const smallThreshold = computed(() => {
    const calls = agentsInScope.value.map((a) => Number(a.calls)).sort((x, y) => x - y)
    if (!calls.length) return 0
    return Math.max(1, Math.round(calls[Math.floor(calls.length / 2)] * 0.1))
})

const agents = computed(() => {
    const q = agentFilters.search.trim().toLowerCase()
    const rows = agentsInScope.value
        .filter((a) => !agentFilters.hideSmall || Number(a.calls) >= smallThreshold.value)
        .filter((a) => !q || (a.username ?? '').toLowerCase().includes(q))
        .map((a) => ({ ...a, cost: agentCost(a) }))
        .map((a) => ({ ...a, center: centersById.value[a.callcenter_id], m: agentMetrics(a) }))

    const dir = agentSort.dir === 'asc' ? 1 : -1
    const val = (a) => (agentSort.key === 'name' ? agentName(a).toLowerCase() : a.m[agentSort.key])
    return rows.sort((a, b) => {
        const va = val(a)
        const vb = val(b)
        if (va === null) return 1
        if (vb === null) return -1
        return (va > vb ? 1 : va < vb ? -1 : 0) * dir
    })
})

const hiddenSmallAgents = computed(() => agentsInScope.value.filter((a) => Number(a.calls) < smallThreshold.value).length)

// Ligne de total des agents affichés
const agentsTotal = computed(() => {
    const m = metrics(addSums(agents.value))
    return {
        ...m,
        calls_per_day: m.days ? m.calls / m.days : null,
        payout_per_day: m.days ? m.payout / m.days : null,
        talk_minutes_per_day: m.talk_minutes === null || !m.days ? null : m.talk_minutes / m.days,
        vs_center: null,
    }
})

function sortAgents(key) {
    if (agentSort.key === key) agentSort.dir = agentSort.dir === 'asc' ? 'desc' : 'asc'
    else Object.assign(agentSort, { key, dir: key === 'name' ? 'asc' : 'desc' })
}

// Détail quotidien d'un agent
const expandedAgent = ref(null)
const agentDaily = ref(null)
const agentDailyLoading = ref(false)
const agentMetric = ref('calls')

async function toggleAgent(agent) {
    if (expandedAgent.value === agentKey(agent)) {
        expandedAgent.value = null
        return
    }
    expandedAgent.value = agentKey(agent)
    agentDaily.value = null
    agentDailyLoading.value = true
    try {
        const params = new URLSearchParams({ ...period.value, agent: agent.id })
        const res = await fetch(`/data/callcenter-performance/agent?${params}`, { headers: { Accept: 'application/json' } })
        agentDaily.value = await res.json()
    } finally {
        agentDailyLoading.value = false
    }
}

const AGENT_TREND_METRICS = [
    { key: 'calls', label: 'Appels', format: fmt.int },
    { key: 'payout', label: 'Payout', format: (v) => fmt.eur(v) },
    { key: 'payout_per_agent_hour', label: 'Payout / h agent', format: (v) => fmt.eur(v) },
    { key: 'agent_ratio', label: 'Ratio temps agent', format: (v) => fmt.pct(v, 0) },
]

const agentTrend = computed(() => {
    const agent = agents.value.find((a) => agentKey(a) === expandedAgent.value)
    if (!agent || !agentDaily.value) return null
    const buckets = buildBuckets(agentDaily.value)
    return {
        categories: buckets.map((b) => bucketLabel(b.key)),
        titles: buckets.map((b) => bucketTitle(b.key)),
        series: [{
            name: agentName(agent),
            color: agent.center?.color ?? '#2a78d6',
            data: buckets.map((b) => bucketValue(b, agentMetric.value)),
        }],
        format: AGENT_TREND_METRICS.find((t) => t.key === agentMetric.value).format,
    }
})

// L'agent comparé à la moyenne de son centre
const AGENT_COMPARE = [
    { key: 'calls_per_day', centerKey: 'calls_per_agent_day', label: 'Appels par jour', format: (v) => fmt.dec(v), better: 'up' },
    { key: 'payout_per_day', centerKey: 'payout_per_agent_day', label: 'Payout par jour', format: (v) => fmt.eur(v), better: 'up' },
    { key: 'payout_per_agent_hour', centerKey: 'payout_per_agent_hour', label: 'Payout / heure agent', format: (v) => fmt.eur(v, 2), better: 'up' },
    { key: 'avg_agent', centerKey: 'avg_agent', label: 'Durée agent par appel', format: fmt.dur, better: 'down' },
    { key: 'avg_talk', centerKey: 'avg_talk', label: 'dont conversation', format: fmt.dur, better: 'down', indent: true },
    { key: 'avg_pause', centerKey: 'avg_pause', label: 'dont pause', format: fmt.dur, better: 'down', indent: true },
    { key: 'avg_transfer', centerKey: 'avg_transfer', label: 'Transfert par appel', format: fmt.dur, better: 'up' },
    { key: 'agent_ratio', centerKey: 'agent_ratio', label: 'Ratio temps agent', format: (v) => fmt.pct(v), better: 'down' },
    { key: 'talk_minutes_per_day', centerKey: 'talk_minutes_per_agent_day', label: 'Minutes parlées par jour', format: (v) => fmt.int(v), better: 'up' },
    { key: 'cost_per_talk_minute', centerKey: 'cost_per_talk_minute', label: 'Coût par minute parlée', format: (v) => fmt.eur(v, 3), better: 'down' },
    { key: 'quality_mos', centerKey: 'quality_mos', label: 'Qualité audio', format: fmt.quality, better: 'up' },
]

// Identifiant de ligne (dedi003, prepose995...) : les noms des agents ne sont plus tenus à jour
const agentName = (a) => a.username ?? a.name ?? `#${a.id}`

// Le détail d'un agent prend la largeur visible du tableau, pas sa largeur totale
const agentsScroll = ref(null)
const detailWidth = ref(900)
watch(expandedAgent, () => {
    if (agentsScroll.value) detailWidth.value = agentsScroll.value.clientWidth
})

// ─── Exports CSV et PDF ───────────────────────────────────────────────────────
function lastWeek() {
    const today = new Date()
    const monday = addDays(today, -((today.getDay() + 6) % 7) - 7)
    return { from: iso(monday), to: iso(addDays(monday, 6)), prev_from: iso(addDays(monday, -7)), prev_to: iso(addDays(monday, -1)) }
}
function lastMonth() {
    const t = new Date()
    return {
        from: iso(new Date(t.getFullYear(), t.getMonth() - 1, 1)),
        to: iso(new Date(t.getFullYear(), t.getMonth(), 0)),
        prev_from: iso(new Date(t.getFullYear(), t.getMonth() - 2, 1)),
        prev_to: iso(new Date(t.getFullYear(), t.getMonth() - 1, 0)),
    }
}

const exportPeriods = computed(() => [
    { key: 'last_week', label: 'Semaine dernière', range: lastWeek() },
    { key: 'last_month', label: 'Mois dernier', range: lastMonth() },
    { key: 'current', label: 'Période affichée', range: { ...period.value, prev_from: previousPeriod.value.from, prev_to: previousPeriod.value.to } },
])
const rangeOf = (key) => exportPeriods.value.find((p) => p.key === key).range

// En début de mois on sort le mois précédent, sinon la semaine précédente
const defaultExportPeriod = () => (new Date().getDate() <= 3 ? 'last_month' : 'last_week')

function exportParams(range, splitRemoteValue, extra = {}) {
    const params = new URLSearchParams({ ...range, ...extra })
    if (splitRemoteValue) params.set('split_remote', '1')
    return params
}

// CSV : toujours complet
const showCsv = ref(false)
const csvForm = reactive({ period: 'last_week', splitRemote: false })
function openCsv() {
    Object.assign(csvForm, { period: defaultExportPeriod(), splitRemote: splitRemote.value })
    showCsv.value = true
}
function downloadCsv() {
    const { from, to } = rangeOf(csvForm.period)
    window.location.href = `/data/callcenter-performance/csv?${exportParams({ from, to }, csvForm.splitRemote)}`
    showCsv.value = false
}

// PDF : indices par défaut, le complet demande une confirmation
const PDF_MODES = [
    { key: 'indices', label: 'Indices', hint: 'Montants remplacés par des indices : 100 = moyenne de l\'ensemble des centres.' },
    { key: 'no_money', label: 'Sans montants', hint: 'Volumes, durées et ratios uniquement.' },
    { key: 'full', label: 'Complet', hint: 'Tous les montants bruts : payout, coûts, marges.' },
]
const showPdf = ref(false)
// agents : détail par agent à choisir à chaque fois ('none', 'all' ou l'id d'un centre), rien par défaut
const pdfForm = reactive({ period: 'last_week', mode: 'indices', agents: null, splitRemote: false, confirmFull: false, centers: [] })
watch(() => pdfForm.mode, () => (pdfForm.confirmFull = false))

// Centres proposés : ceux de la config, Madagascar Remote seulement si on le sépare
const pdfCenterOptions = computed(() => (data.value?.config_centers ?? []).filter((c) => !c.optional || pdfForm.splitRemote))
watch(() => pdfForm.splitRemote, (split) => {
    const optional = (data.value?.config_centers ?? []).filter((c) => c.optional).map((c) => c.id)
    pdfForm.centers = split ? [...new Set([...pdfForm.centers, ...optional])] : pdfForm.centers.filter((id) => !optional.includes(id))
})
function togglePdfCenter(id) {
    pdfForm.centers = pdfForm.centers.includes(id) ? pdfForm.centers.filter((x) => x !== id) : [...pdfForm.centers, id]
}
// Un centre retiré du rapport ne peut plus être choisi pour le détail des agents
watch(() => pdfForm.centers, (list) => {
    if (pdfForm.agents && !['none', 'all'].includes(pdfForm.agents) && !list.includes(pdfForm.agents)) pdfForm.agents = null
})
const pdfAgentOptions = computed(() => [
    { key: 'none', label: 'Aucun' },
    { key: 'all', label: 'Tous les centres' },
    ...pdfCenterOptions.value.filter((c) => pdfForm.centers.includes(c.id)).map((c) => ({ key: c.id, label: c.label, color: c.color })),
])

const pdfBlocked = computed(() => (pdfForm.mode === 'full' && !pdfForm.confirmFull) || pdfForm.centers.length === 0 || !pdfForm.agents)

function openPdfDialog() {
    Object.assign(pdfForm, { period: defaultExportPeriod(), mode: 'indices', agents: null, splitRemote: splitRemote.value, confirmFull: false })
    // Par défaut : les centres cochés sur la page
    const options = pdfCenterOptions.value.map((c) => c.id)
    const onPage = options.filter((id) => selected.value.includes(id))
    pdfForm.centers = onPage.length ? onPage : options
    showPdf.value = true
}
function openPdf() {
    if (pdfBlocked.value) return
    const params = exportParams(rangeOf(pdfForm.period), pdfForm.splitRemote, {
        mode: pdfForm.mode,
        agents: pdfForm.agents,
        centers: pdfForm.centers.join(','),
        download: '1',
    })
    // Le rapport s'ouvre dans un onglet (aperçu) et le PDF se télécharge tout seul
    window.open(`/callcenter-performance/report?${params}`, '_blank')
    showPdf.value = false
}

// Rechargement à chaque changement de période
watch([period, compare, splitRemote], load, { immediate: true, deep: true })

// ─── États de la page, pour les contrôles et les captures (ui:check, ui:shots) : développement seulement ─────────
// Rien n'est écrit : les états posent une période ou des réglages (relus au serveur) ou des valeurs locales (chargement, erreur).
// La base de développement a des appels jusqu'au 19 octobre 2026 : la période pleine est octobre 2026.
if (import.meta.env.DEV) {
    const sleep = (ms) => new Promise((r) => setTimeout(r, ms))
    const until = async (ok, ms = 60000) => { for (let t = 0; !ok(); t += 50) { if (t > ms) throw new Error('délai dépassé'); await sleep(50) } }
    const settle = async () => { await nextTick(); await sleep(50); await until(() => !loading.value); await nextTick() }
    const range = async (from, to) => { preset.value = 'custom'; customFrom.value = from; customTo.value = to; await settle() }
    const full = () => range('2026-10-01', '2026-10-31')
    const STATES = {
        'mois-octobre': full,
        semaine: () => range('2026-10-12', '2026-10-18'),
        jour: () => range('2026-10-13', '2026-10-13'),
        'mois-precedent': async () => { preset.value = 'last_month'; await settle() },
        trimestre: () => range('2026-08-01', '2026-10-31'),
        vide: () => range('2026-11-20', '2026-11-20'),
        'sans-comparaison': async () => { await full(); compare.value = false; await settle() },
        'madagascar-remote': async () => { await full(); splitRemote.value = true; await settle() },
        'centre-decoche': async () => { await full(); toggleCenter(data.value.centers[0]); await nextTick() },
        'tous-les-indicateurs': async () => { await full(); showSecondary.value = true; await nextTick() },
        'evolution-semaine': async () => { await full(); granularity.value = 'week'; trendMetric.value = 'calls'; await nextTick() },
        'heure-par-agent': async () => { await full(); hourMetric.value = 'calls_per_agent'; await nextTick() },
        'agent-ouvert': async () => { await full(); await toggleAgent(agents.value[0]); await nextTick() },
        'agents-un-centre': async () => { await full(); agentFilters.center = centers.value[0].id; agentFilters.hideSmall = false; await nextTick() },
        'agents-aucun': async () => { await full(); agentFilters.search = 'aucun-agent-de-ce-nom'; await nextTick() },
        'export-csv': async () => { await full(); openCsv(); await nextTick() },
        'export-pdf': async () => { await full(); openPdfDialog(); await nextTick() },
        'export-pdf-complet': async () => { await full(); openPdfDialog(); pdfForm.mode = 'full'; await nextTick(); pdfForm.agents = 'all'; await nextTick() },
        chargement: async () => { await until(() => !loading.value); data.value = null; loading.value = true; await nextTick() },
        erreur: async () => { await until(() => !loading.value); data.value = null; error.value = 'Erreur HTTP 500'; await nextTick() },
    }
    onMounted(() => {
        window.__uiStates = Object.keys(STATES)
        window.__uiSetState = async (name) => { await STATES[name](); await nextTick() }
    })
    onBeforeUnmount(() => {
        delete window.__uiStates
        delete window.__uiSetState
    })
}
</script>

<template>
    <Head title="Performance call centers" />

    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <h1 class="ui-h1">Performance call centers</h1>
                <div class="ui-head-aside">
                    <button type="button" class="ui-btn" data-shot="csv" @click="openCsv"><Download :size="14" :stroke-width="2" /><span class="bl">Export CSV</span></button>
                    <button type="button" class="ui-btn primary" data-shot="pdf" @click="openPdfDialog"><FileText :size="14" :stroke-width="2" /><span class="bl">Export PDF</span></button>
                </div>
            </div>

            <!-- ─── Filtres ─────────────────────────────────────────────────── -->
            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">Filtres</h2>
                    <div class="ui-sec-tools">
                        <label class="ui-opt"><input v-model="splitRemote" type="checkbox" class="ui-check" /><span>Séparer Madagascar Remote</span></label>
                        <label class="ui-opt"><input v-model="compare" type="checkbox" class="ui-check" /><span>Comparer à la période précédente</span></label>
                        <button v-if="hasActiveFilters" type="button" class="ui-more" @click="resetFilters">Réinitialiser</button>
                    </div>
                </div>
                <div class="ui-card pad filters">
                    <div class="f-row">
                        <div class="ui-seg" role="group" aria-label="Période">
                            <button v-for="p in PRESETS" :key="p.key" type="button" :class="preset === p.key && 'on'" @click="preset = p.key">{{ p.label }}</button>
                        </div>
                        <div v-if="preset === 'custom'" class="dates">
                            <input v-model="customFrom" type="date" class="ui-input date" aria-label="Du" />
                            <span class="ui-muted">→</span>
                            <input v-model="customTo" type="date" class="ui-input date" aria-label="Au" />
                        </div>
                    </div>
                    <div class="f-row">
                        <div class="chips">
                            <button
                                v-for="c in data?.centers ?? []"
                                :key="c.id"
                                type="button"
                                class="ui-chip"
                                :class="isSelected(c) && 'on'"
                                :aria-pressed="isSelected(c)"
                                @click="toggleCenter(c)"
                            >
                                <span class="dot" :style="{ background: isSelected(c) ? c.color : 'var(--line-3)' }" />
                                {{ c.label }}
                                <span class="fact">{{ fmt.int(c.calls) }}</span>
                            </button>
                        </div>
                        <span class="f-period">
                            <span class="strong">{{ formatRange(period.from, period.to) }}</span>
                            <template v-if="compare"> · comparé au {{ formatRange(previousPeriod.from, previousPeriod.to) }}</template>
                            <span v-if="loading" class="ui-muted"> · chargement…</span>
                        </span>
                    </div>
                </div>
            </section>

            <Notice v-if="error" tone="error" :closable="false" action="Réessayer" :busy="loading" @act="load">{{ error }}</Notice>

            <div v-if="loading && !data" class="kpis">
                <div v-for="i in 6" :key="i" class="ui-card pad kpi"><div class="ui-sk" style="width: 60%" /><div class="ui-sk" style="height: 26px; width: 80%" /><div class="ui-sk" style="width: 50%" /></div>
            </div>

            <p v-else-if="data && !centers.length" class="ui-note">Aucun appel sur cette période pour les centres sélectionnés.</p>

            <template v-else-if="data">
                <!-- ─── Synthèse ────────────────────────────────────────────── -->
                <div class="kpis" :class="loading && 'ui-dim'">
                    <div v-for="k in KPIS" :key="k.key" class="ui-card pad kpi">
                        <div class="kpi-l">{{ k.label }}</div>
                        <div class="kpi-v">{{ k.format(totals[k.key]) }}</div>
                        <div class="kpi-s">{{ k.sub(totals) }}</div>
                        <div v-if="previousTotals && variation(totals[k.key], previousTotals[k.key]) !== null" class="kpi-d">
                            <span class="kpi-var" :class="variationClass(variation(totals[k.key], previousTotals[k.key]), k.better)">
                                <ArrowUp v-if="variation(totals[k.key], previousTotals[k.key]) > 0" :size="12" :stroke-width="2" />
                                <ArrowDown v-else-if="variation(totals[k.key], previousTotals[k.key]) < 0" :size="12" :stroke-width="2" />
                                {{ fmt.variation(variation(totals[k.key], previousTotals[k.key])) }}
                            </span>
                            <span class="kpi-vs">vs {{ k.format(previousTotals[k.key]) }}</span>
                        </div>
                    </div>
                </div>

                <!-- ─── Centres ─────────────────────────────────────────────── -->
                <div class="cards" :class="[`n${Math.min(centers.length, 4)}`, loading && 'ui-dim']">
                    <div v-for="c in centers" :key="c.id" class="ui-card ccard">
                        <div class="strip" :style="{ background: c.color }" />
                        <div class="cc-in">
                            <div class="cc-h" :class="compactCards && 'compact'">
                                <h3 class="cc-t">{{ c.label }}</h3>
                                <span class="cc-s">
                                    <template v-if="c.label !== c.name">{{ c.name }} · </template>{{ c.m.days }} jour{{ c.m.days > 1 ? 's' : '' }} d'activité
                                </span>
                            </div>

                            <!-- Les deux indicateurs les plus parlants -->
                            <div class="cc-top">
                                <div>
                                    <div class="cc-top-l" :class="compactCards && 'compact'">Payout / journée-agent</div>
                                    <div class="cc-top-v">
                                        <span class="big" :class="compactCards && 'compact'">{{ fmt.eur(c.m.payout_per_agent_day) }}</span>
                                        <span v-if="bestId('payout_per_agent_day', 'max') === c.id" class="first">1er</span>
                                    </div>
                                    <div v-if="c.prev" class="cc-top-d" :class="variationClass(variation(c.m.payout_per_agent_day, c.prev.payout_per_agent_day), 'up')">
                                        {{ fmt.variation(variation(c.m.payout_per_agent_day, c.prev.payout_per_agent_day)) }}
                                        <span class="ui-muted">vs {{ fmt.eur(c.prev.payout_per_agent_day) }}</span>
                                    </div>
                                </div>
                                <div>
                                    <div class="cc-top-l" :class="compactCards && 'compact'">Ratio temps agent</div>
                                    <div class="cc-top-v">
                                        <span class="big" :class="compactCards && 'compact'">{{ fmt.pct(c.m.agent_ratio) }}</span>
                                        <span v-if="bestId('agent_ratio', 'min') === c.id" class="first">1er</span>
                                    </div>
                                    <div v-if="c.prev" class="cc-top-d" :class="variationClass(variation(c.m.agent_ratio, c.prev.agent_ratio), 'down')">
                                        {{ fmt.variation(variation(c.m.agent_ratio, c.prev.agent_ratio)) }}
                                        <span class="ui-muted">vs {{ fmt.pct(c.prev.agent_ratio) }}</span>
                                    </div>
                                </div>
                            </div>

                            <div v-for="g in CARD_GROUPS" :key="g.title" class="cc-g">
                                <div class="cc-g-t">{{ g.title }}</div>
                                <dl class="cc-dl">
                                    <div v-for="r in g.rows" :key="r.key" class="cc-r">
                                        <dt :class="r.hint && 'help'" :title="r.hint">{{ r.label }}</dt>
                                        <span class="lead" />
                                        <dd :class="[r.best && bestId(r.key, r.best) === c.id && 'best', zero(r.format(c.m[r.key])) && 'nil']">
                                            <span v-if="r.best && bestId(r.key, r.best) === c.id" class="bdot" title="Meilleur centre sur cet indicateur" />
                                            {{ r.format(c.m[r.key]) }}
                                            <span v-if="r.key === 'cost' && c.cost_estimated" class="ui-muted est">est.</span>
                                        </dd>
                                    </div>
                                </dl>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ─── Évolution ───────────────────────────────────────────── -->
                <section class="ui-block" :class="loading && 'ui-dim'">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Évolution</h2>
                        <div class="ui-sec-tools">
                            <div class="ui-seg" role="group" aria-label="Découpage">
                                <button v-for="g in [{ k: 'auto', l: 'Auto' }, { k: 'day', l: 'Jour' }, { k: 'week', l: 'Semaine' }]" :key="g.k" type="button" :class="granularity === g.k && 'on'" @click="granularity = g.k">{{ g.l }}</button>
                            </div>
                        </div>
                    </div>
                    <div class="ui-seg metric" role="group" aria-label="Indicateur">
                        <button v-for="t in TREND_METRICS" :key="t.key" type="button" :class="trendMetric === t.key && 'on'" @click="trendMetric = t.key">{{ t.label }}</button>
                    </div>
                    <div class="ui-card pad">
                        <div class="ui-legend">
                            <span v-for="c in centers" :key="c.id"><i class="round" :style="{ background: c.color }" />{{ c.label }}</span>
                            <span v-if="compare && data?.compare_daily && !bucketByWeek"><i class="dash" />même jour, semaine précédente</span>
                        </div>
                        <TrendChart :categories="trend.categories" :titles="trend.titles" :series="trend.series" :format="trendFormat" :height="320" :legend="false" />
                    </div>
                </section>

                <!-- ─── Activité par heure ──────────────────────────────────── -->
                <section v-if="hourly" class="ui-block" :class="loading && 'ui-dim'">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Activité par heure</h2>
                        <span class="ui-sec-sub">Moyenne sur les jours d'activité de chaque centre, heure de Paris.</span>
                        <div class="ui-sec-tools">
                            <div class="ui-seg" role="group" aria-label="Indicateur par heure">
                                <button v-for="t in HOUR_METRICS" :key="t.key" type="button" :class="hourMetric === t.key && 'on'" @click="hourMetric = t.key">{{ t.label }}</button>
                            </div>
                        </div>
                    </div>
                    <div class="ui-card pad">
                        <TrendChart :categories="hourly.categories" :titles="hourly.titles" :series="hourly.series" :format="hourly.format" :height="260" />
                    </div>
                </section>

                <!-- ─── Composition ─────────────────────────────────────────── -->
                <section class="ui-block" :class="loading && 'ui-dim'">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Composition moyenne d'un appel</h2>
                        <div class="ui-sec-tools">
                            <div class="ui-legend">
                                <span v-for="p in PHASES" :key="p.key"><i :style="{ background: p.color }" />{{ p.label }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="ui-card pad comp">
                        <div v-for="c in centers" :key="c.id" class="comp-r">
                            <div class="comp-h">
                                <span class="strong">{{ c.label }}</span>
                                <span class="ui-muted num">{{ fmt.dur(c.m.avg_total) }} au total</span>
                            </div>
                            <div class="bar">
                                <div v-for="p in PHASES" :key="p.key" class="seg" :style="{ width: `${phaseShare(c, p.key) * 100}%`, background: p.color }">
                                    <span v-if="phaseShare(c, p.key) > 0.14">{{ fmt.dur(c.m[p.key]) }}</span>
                                </div>
                            </div>
                            <div class="comp-f">
                                <span v-for="p in PHASES" :key="p.key">
                                    <i :style="{ background: p.color }" />
                                    {{ p.label }} <span class="strong num">{{ fmt.dur(c.m[p.key]) }}</span>
                                    <span class="ui-muted">({{ fmt.pct(c.m.avg_total ? c.m[p.key] / c.m.avg_total : null, 0) }})</span>
                                </span>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- ─── Productivité ────────────────────────────────────────── -->
                <section class="ui-block" :class="loading && 'ui-dim'">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Productivité</h2>
                    </div>
                    <div class="ui-card pad prod">
                        <div v-for="p in PRODUCTIVITY" :key="p.key">
                            <div class="prod-h">
                                <span class="strong">{{ p.label }}</span>
                                <span class="ui-muted">{{ p.hint }}</span>
                            </div>
                            <div class="prod-rows">
                                <div v-for="c in centers" :key="c.id" class="prod-r">
                                    <span class="prod-n">{{ c.label }}</span>
                                    <div class="prod-b"><div :style="{ width: `${((c.m[p.key] ?? 0) / maxOf(p.key)) * 100}%`, background: c.color }" /></div>
                                    <span class="prod-v" :class="zero(p.format(c.m[p.key])) && 'nil'">{{ p.format(c.m[p.key]) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- ─── Comparatif détaillé ─────────────────────────────────── -->
                <section class="ui-block" :class="loading && 'ui-dim'">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Comparatif détaillé</h2>
                        <div class="ui-sec-tools">
                            <label class="ui-opt"><input v-model="showSecondary" type="checkbox" class="ui-check" /><span>Tous les indicateurs</span></label>
                        </div>
                    </div>
                    <div class="ui-card">
                        <table class="ui-table cmp">
                            <thead>
                                <tr>
                                    <th class="l">Indicateur</th>
                                    <th v-for="c in centers" :key="c.id"><span class="th-c"><span class="dot" :style="{ background: c.color }" />{{ c.label }}</span></th>
                                    <th v-if="centers.length > 1" class="all">Ensemble</th>
                                </tr>
                            </thead>
                            <tbody v-for="section in TABLE" :key="section.title">
                                <tr>
                                    <td :colspan="centers.length + 2" class="l ui-grp-row">{{ section.title }}</td>
                                </tr>
                                <template v-for="r in section.rows" :key="r.key">
                                    <tr v-if="!r.secondary || showSecondary">
                                        <td class="l" :class="r.indent && 'in'" :title="r.hint">
                                            <span :class="r.hint && 'help'">{{ r.label }}</span>
                                            <span v-if="r.cost && costEstimated" class="ui-muted"> (estimé)</span>
                                        </td>
                                        <td v-for="c in centers" :key="c.id" :class="[bestId(r.key, r.best) === c.id && 'strong', zero(r.format(c.m[r.key])) && 'zero']">
                                            <div class="v"><span v-if="bestId(r.key, r.best) === c.id" class="bdot" />{{ r.format(c.m[r.key]) }}</div>
                                        </td>
                                        <td v-if="centers.length > 1" class="all" :class="zero(r.format(totalValue(r.key))) && 'zero'">
                                            <div class="v">{{ r.format(totalValue(r.key)) }}</div>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <p class="ui-note"><span class="bdot" />meilleur centre sur l'indicateur. Ratio temps agent : plus il est bas, moins un appel mobilise l'agent.</p>
                </section>

                <!-- ─── Agents ──────────────────────────────────────────────── -->
                <section class="ui-block" :class="loading && 'ui-dim'">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Agents</h2>
                        <span class="ui-sec-sub">{{ agents.length }} affiché{{ agents.length > 1 ? 's' : '' }}</span>
                        <div class="ui-sec-tools">
                            <SearchField v-model="agentFilters.search" placeholder="Rechercher un agent" label="Rechercher un agent" width="190px" />
                            <SelectField v-model="agentFilters.center" label="Centre" width="170px" :options="[{ value: '', label: 'Tous les centres' }, ...centers.map((c) => ({ value: c.id, label: c.label }))]" />
                            <label class="ui-opt">
                                <input v-model="agentFilters.hideSmall" type="checkbox" class="ui-check" />
                                <span>Masquer les petits volumes (&lt; {{ smallThreshold }} appels)<template v-if="agentFilters.hideSmall && hiddenSmallAgents"><span class="ui-muted"> · {{ hiddenSmallAgents }} masqué{{ hiddenSmallAgents > 1 ? 's' : '' }}</span></template></span>
                            </label>
                        </div>
                    </div>
                    <div class="ui-card">
                        <div ref="agentsScroll" class="ascroll">
                            <table class="ui-table dense ag">
                                <thead>
                                    <tr>
                                        <th class="l sortable" :class="agentSort.key === 'name' && 'sorted'" @click="sortAgents('name')">
                                            Agent<ChevronDown v-if="agentSort.key === 'name'" class="sort-i" :class="agentSort.dir === 'asc' && 'asc'" :size="12" :stroke-width="2" />
                                        </th>
                                        <th
                                            v-for="col in AGENT_COLUMNS"
                                            :key="col.key"
                                            class="sortable"
                                            :class="agentSort.key === col.key && 'sorted'"
                                            :title="col.hint"
                                            @click="sortAgents(col.key)"
                                        >
                                            <ChevronDown v-if="agentSort.key === col.key" class="sort-i pre" :class="agentSort.dir === 'asc' && 'asc'" :size="12" :stroke-width="2" />{{ col.label }}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template v-for="a in agents" :key="agentKey(a)">
                                        <tr class="r-link" :class="expandedAgent === agentKey(a) && 'r-open'" @click="toggleAgent(a)">
                                            <td class="l">
                                                <span class="a-n">
                                                    <ChevronDown v-if="expandedAgent === agentKey(a)" class="chev" :size="14" :stroke-width="2" />
                                                    <ChevronRight v-else class="chev" :size="14" :stroke-width="2" />
                                                    <span class="dot" :style="{ background: a.center?.color }" :title="a.center?.label" />
                                                    <span class="lbl v">{{ agentName(a) }}</span>
                                                </span>
                                            </td>
                                            <td
                                                v-for="col in AGENT_COLUMNS"
                                                :key="col.key"
                                                :class="[agentSort.key === col.key && 'sorted', col.key === 'vs_center' && a.m.vs_center !== null ? variationClass(a.m.vs_center, 'up') : '', zero(col.format(a.m[col.key])) && 'zero']"
                                            >
                                                {{ col.format(a.m[col.key]) }}
                                            </td>
                                        </tr>
                                        <tr v-if="expandedAgent === agentKey(a)" class="r-detail">
                                            <td :colspan="AGENT_COLUMNS.length + 1" class="l detail">
                                                <div class="detail-in" :style="{ width: `${detailWidth}px` }">
                                                    <!-- L'agent face à la moyenne de son centre -->
                                                    <div class="vs">
                                                        <div class="vs-t">{{ agentName(a) }} vs {{ a.center?.label }}</div>
                                                        <!-- Grille (pas un tableau dans le tableau : les règles de .ui-table ne s'y appliquent pas) -->
                                                        <div class="mini" role="table">
                                                            <div class="mini-r mini-h" role="row"><span /><span>Agent</span><span>Centre</span></div>
                                                            <div v-for="r in AGENT_COMPARE" :key="r.key" class="mini-r" role="row">
                                                                <span :class="r.indent && 'in'">{{ r.label }}</span>
                                                                <span class="num strong" :class="[a.center ? variationClass(variation(a.m[r.key], metrics(a.center)[r.centerKey]), r.better) : '', zero(r.format(a.m[r.key])) && 'nil']">{{ r.format(a.m[r.key]) }}</span>
                                                                <span class="num c" :class="zero(a.center ? r.format(metrics(a.center)[r.centerKey]) : '—') && 'nil'">{{ a.center ? r.format(metrics(a.center)[r.centerKey]) : '—' }}</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="vs-chart" @click.stop>
                                                        <div class="ui-seg" role="group" aria-label="Indicateur de l'agent">
                                                            <button v-for="t in AGENT_TREND_METRICS" :key="t.key" type="button" :class="agentMetric === t.key && 'on'" @click="agentMetric = t.key">{{ t.label }}</button>
                                                        </div>
                                                        <div v-if="agentDailyLoading" class="vs-load ui-muted">Chargement…</div>
                                                        <TrendChart
                                                            v-else-if="agentTrend"
                                                            :categories="agentTrend.categories"
                                                            :titles="agentTrend.titles"
                                                            :series="agentTrend.series"
                                                            :format="agentTrend.format"
                                                            :height="220"
                                                        />
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    </template>
                                    <tr v-if="!agents.length">
                                        <td :colspan="AGENT_COLUMNS.length + 1" class="l empty">Aucun agent</td>
                                    </tr>
                                </tbody>
                                <tbody v-if="agents.length > 1">
                                    <tr class="r-total">
                                        <td class="l"><span class="lbl">Total affiché</span></td>
                                        <td v-for="col in AGENT_COLUMNS" :key="col.key" :class="col.key !== 'vs_center' && zero(col.format(agentsTotal[col.key])) && 'zero'">
                                            <div class="v">{{ col.key === 'vs_center' ? '' : col.format(agentsTotal[col.key]) }}</div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <!-- ─── Notes ───────────────────────────────────────────────── -->
                <div class="notes">
                    <Info :size="14" :stroke-width="2" class="notes-i" />
                    <div>
                        <p>Journée-agent : un agent qui a pris au moins un appel dans la journée (heure de Paris). Ce n'est pas une présence RH.</p>
                        <p>Conversation / pause : répartition mesurée sur les appels où l'application agent l'a enregistrée, appliquée à toute la durée agent.</p>
                        <p>
                            Coût par minute parlée : coût du centre sur la période divisé par les minutes où l'agent parle vraiment avec un client (temps agent hors pause,
                            transfert exclu). Un agent porte la part du coût de son centre correspondant à ses jours travaillés : à coût égal, plus il parle par jour,
                            moins sa minute coûte.
                        </p>
                        <p>
                            Qualité audio : score estimé à partir du réseau du softphone agent (pertes, gigue, délai), affiché en % d'un appel parfait (score 4,4) avec le score
                            entre parenthèses. Mesurée sur les appels décrochés d'au moins 5 s. Dégradé : score inférieur à 3,1.
                        </p>
                        <p v-if="costEstimated">Période partielle : le coût mensuel est réparti au prorata des jours, la marge est une estimation.</p>
                        <p v-if="costMissing">Pas de coût renseigné pour certains centres : marge non calculée (config/callcenters.php).</p>
                        <p v-if="totals.anomalies">{{ fmt.int(totals.anomalies) }} appel(s) avec une durée totale inférieure à agent + transfert : attente négative, laissée telle quelle dans les calculs.</p>
                        <p v-if="Number(data.unattributed?.calls)">
                            {{ fmt.int(Number(data.unattributed.calls)) }} appels sans agent dedi… ou prepose… sur la période ({{ fmt.eur(Number(data.unattributed.payout)) }}), non comptés ici.
                        </p>
                    </div>
                </div>
            </template>
        </div>

        <!-- ─── Export CSV ──────────────────────────────────────────────── -->
        <DetailDialog v-model:open="showCsv" title="Export CSV" sub="Export complet, montants compris : totaux par centre et par agent, détail jour par jour." fit>
            <div class="form">
                <FormRow label="Période"><ReportPeriodPicker v-model="csvForm.period" :periods="exportPeriods" class="wide" /></FormRow>
                <FormRow label="">
                    <label class="ui-opt tight"><input v-model="csvForm.splitRemote" type="checkbox" class="ui-check" /><span>Séparer Madagascar Remote</span></label>
                </FormRow>
            </div>
            <template #foot>
                <button type="button" class="ui-btn primary" @click="downloadCsv"><Download :size="14" :stroke-width="2" />Télécharger le CSV</button>
            </template>
        </DetailDialog>

        <!-- ─── Export PDF ──────────────────────────────────────────────── -->
        <DetailDialog v-model:open="showPdf" title="Export PDF" sub="Rapport à envoyer aux centres." fit>
            <div class="form">
                <FormRow label="Période"><ReportPeriodPicker v-model="pdfForm.period" :periods="exportPeriods" class="wide" /></FormRow>

                <FormRow label="Contenu">
                    <div class="modes" role="radiogroup" aria-label="Contenu">
                        <label v-for="m in PDF_MODES" :key="m.key" class="mode" :class="pdfForm.mode === m.key && 'on'">
                            <input v-model="pdfForm.mode" type="radio" :value="m.key" class="radio" />
                            <span>
                                <span class="mode-l">{{ m.label }}</span>
                                <span class="mode-s">{{ m.hint }}</span>
                            </span>
                        </label>
                    </div>
                </FormRow>

                <!-- Complet : avertissement + confirmation obligatoire -->
                <FormRow v-if="pdfForm.mode === 'full'" label="">
                    <div class="full">
                        <Notice tone="error" :closable="false">
                            Ce PDF contient <strong>tous les montants bruts</strong> : payout, coût de chaque centre, marges, payout par agent. À ne pas envoyer aux centres.
                        </Notice>
                        <label class="ui-opt tight"><input v-model="pdfForm.confirmFull" type="checkbox" class="ui-check" /><span class="strong">J'ai compris, ce rapport contient les montants bruts</span></label>
                    </div>
                </FormRow>

                <FormRow label="Centres" :hint="pdfForm.mode === 'indices' ? 'Les indices sont calculés sur les centres inclus.' : ''">
                    <div class="chips">
                        <button v-for="c in pdfCenterOptions" :key="c.id" type="button" class="ui-chip" :class="pdfForm.centers.includes(c.id) && 'on'" :aria-pressed="pdfForm.centers.includes(c.id)" @click="togglePdfCenter(c.id)">
                            <span class="dot" :style="{ background: pdfForm.centers.includes(c.id) ? c.color : 'var(--line-3)' }" />
                            {{ c.label }}
                        </button>
                    </div>
                </FormRow>

                <FormRow label="Détail par agent">
                    <div class="chips" role="radiogroup" aria-label="Détail par agent">
                        <button v-for="o in pdfAgentOptions" :key="o.key" type="button" role="radio" class="ui-chip" :class="pdfForm.agents === o.key && 'on'" :aria-checked="pdfForm.agents === o.key" @click="pdfForm.agents = o.key">
                            <span v-if="o.color" class="dot" :style="{ background: o.color }" />{{ o.label }}
                        </button>
                    </div>
                    <p v-if="!pdfForm.agents" class="warn">À choisir pour pouvoir télécharger.</p>
                </FormRow>

                <FormRow label="">
                    <label class="ui-opt tight"><input v-model="pdfForm.splitRemote" type="checkbox" class="ui-check" /><span>Séparer Madagascar Remote</span></label>
                </FormRow>
            </div>
            <template #foot>
                <button type="button" class="ui-btn primary" :disabled="pdfBlocked" @click="openPdf"><Download :size="14" :stroke-width="2" />Télécharger le PDF</button>
            </template>
        </DetailDialog>
    </AppLayout>
</template>

<style scoped>
.strong { font-weight: 600; color: var(--tx); }
.num { font-variant-numeric: tabular-nums; }
.help { cursor: help; }
.dot { display: inline-block; flex: none; width: 8px; height: 8px; border-radius: 50%; }
/* Écarts : gris, sans jugement bon / mauvais (choix de l'ancienne page) */
.vn:not(.zero) { color: var(--tx-3); }
.nil { color: var(--tx-4) !important; font-weight: 400 !important; }
.bdot { display: inline-block; width: 6px; height: 6px; margin-right: 6px; border-radius: 50%; background: var(--tx); vertical-align: middle; }

/* En-tête : sous 900 px, les boutons gardent leur icône, leur nom en infobulle */
@media (max-width: 900px) {
    .ui-head-aside { flex: 1 1 100%; justify-content: flex-end; }
}

/* Filtres */
.filters { gap: 12px; }
.f-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; }
.dates { display: flex; align-items: center; gap: 8px; }
.date { width: 150px; font-variant-numeric: tabular-nums; }
.ui-opt { width: auto; height: 30px; }
.ui-opt.tight { margin-left: -9px; }
.chips { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.f-period { margin-left: auto; font-size: 12.5px; color: var(--tx-3); }
.f-period .strong { font-weight: 500; }

/* Synthèse */
.kpis { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 12px; }
.kpi { gap: 0; padding: 14px 16px; }
.kpi-l { min-height: 32px; font-size: 11.5px; font-weight: 600; line-height: 16px; letter-spacing: 0.04em; text-transform: uppercase; color: var(--tx-3); }
.kpi-v { margin-top: 4px; font-size: 24px; font-weight: 600; line-height: 30px; letter-spacing: -0.015em; font-variant-numeric: tabular-nums; white-space: nowrap; }
.kpi-s { margin: 4px 0 8px; font-size: 12px; line-height: 16px; color: var(--tx-3); }
.kpi-d { display: flex; align-items: center; gap: 6px; margin-top: auto; padding-top: 8px; border-top: 1px solid var(--line); font-size: 12px; line-height: 16px; white-space: nowrap; }
.kpi-var { display: inline-flex; align-items: center; gap: 2px; font-weight: 500; font-variant-numeric: tabular-nums; }
.kpi-vs { overflow: hidden; text-overflow: ellipsis; color: var(--tx-4); }
@media (max-width: 1280px) { .kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (max-width: 600px) { .kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }

/* Cartes des centres */
.cards { display: grid; gap: 12px; margin-top: -32px; }
.cards.n2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.cards.n3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.cards.n4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
@media (max-width: 1280px) { .cards.n3, .cards.n4 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 900px) { .cards.n2, .cards.n3, .cards.n4 { grid-template-columns: minmax(0, 1fr); } }
.ccard { display: flex; flex-direction: column; }
.strip { height: 3px; }
.cc-in { padding: 14px 16px 16px; }
.cc-h { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 8px; }
.cc-h.compact { flex-direction: column; }
.cc-t { margin: 0; font-size: 16px; font-weight: 600; line-height: 22px; letter-spacing: -0.012em; }
.cc-s { font-size: 12px; color: var(--tx-3); white-space: nowrap; }
.cc-top { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-top: 12px; padding: 10px 12px; border-radius: 8px; background: var(--bg-sub); }
.cc-top-l { font-size: 12px; line-height: 16px; color: var(--tx-3); }
.cc-top-l.compact { min-height: 32px; }
.cc-top-v { display: flex; align-items: center; gap: 8px; margin-top: 4px; }
.big { font-size: 22px; font-weight: 600; line-height: 28px; letter-spacing: -0.015em; font-variant-numeric: tabular-nums; white-space: nowrap; }
.big.compact { font-size: 19px; line-height: 26px; }
.first { padding: 1px 6px; border-radius: 4px; background: var(--tx); color: var(--bg); font-size: 11px; font-weight: 500; line-height: 15px; }
.cc-top-d { margin-top: 2px; font-size: 12px; line-height: 16px; font-variant-numeric: tabular-nums; }
.cc-g { margin-top: 14px; }
.cc-g-t { margin-bottom: 2px; font-size: 11px; font-weight: 600; line-height: 16px; letter-spacing: 0.05em; text-transform: uppercase; color: var(--tx-4); }
.cc-dl { margin: 0; font-size: 13px; }
.cc-r { display: flex; align-items: baseline; gap: 8px; margin: 0 -6px; padding: 3px 6px; border-radius: 5px; }
.cc-r:hover { background: var(--bg-hover); }
.cc-r dt { color: var(--tx-2); line-height: 19px; }
.cc-r .lead { flex: 1; min-width: 8px; transform: translateY(-4px); border-bottom: 1px dotted var(--line-2); }
.cc-r dd { display: flex; flex: none; align-items: center; height: 19px; margin: 0; line-height: 19px; white-space: nowrap; font-variant-numeric: tabular-nums; color: var(--tx); }
.cc-r dd.best { font-weight: 600; }
.est { margin-left: 4px; font-size: 12px; font-weight: 400; }

/* Évolution, activité par heure */
.ui-seg.metric { align-self: flex-start; max-width: 100%; overflow-x: auto; }
.ui-legend i.round { border-radius: 50%; }
.ui-legend i.dash { width: 18px; height: 0; border-radius: 0; border-top: 2px dashed var(--tx-4); }

/* Composition */
.comp { gap: 6px; }
.comp-r { padding: 6px 0; }
.comp-h { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin-bottom: 6px; font-size: 13px; }
.comp-h .strong { font-weight: 500; }
.bar { display: flex; gap: 2px; height: 26px; }
.seg { display: flex; align-items: center; justify-content: center; overflow: hidden; color: #fff; font-size: 11.5px; font-weight: 500; font-variant-numeric: tabular-nums; }
.seg:first-child { border-radius: 5px 0 0 5px; }
.seg:last-child { border-radius: 0 5px 5px 0; }
.seg span { overflow: hidden; padding: 0 4px; text-overflow: ellipsis; white-space: nowrap; }
.comp-f { display: flex; flex-wrap: wrap; gap: 4px 16px; margin-top: 6px; font-size: 12px; color: var(--tx-2); }
.comp-f > span { display: inline-flex; align-items: center; gap: 4px; }
.comp-f i { display: inline-block; width: 8px; height: 8px; border-radius: 2px; }
.comp-f .strong { font-weight: 500; }

/* Productivité */
.prod { gap: 18px; }
.prod-h { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 8px; font-size: 13px; }
.prod-h .strong { font-weight: 500; }
.prod-h .ui-muted { font-size: 12px; }
.prod-rows { display: flex; flex-direction: column; gap: 2px; margin-top: 6px; }
.prod-r { display: flex; align-items: center; gap: 12px; margin: 0 -6px; padding: 2px 6px; border-radius: 5px; font-size: 13px; }
.prod-r:hover { background: var(--bg-hover); }
.prod-n { flex: none; width: 140px; overflow: hidden; color: var(--tx-2); text-overflow: ellipsis; white-space: nowrap; }
.prod-b { flex: 1; height: 14px; }
.prod-b > div { height: 100%; border-radius: 0 4px 4px 0; }
.prod-v { flex: none; width: 96px; text-align: right; font-variant-numeric: tabular-nums; }

/* Comparatif détaillé */
.cmp th.all, .cmp td.all { border-left: 1px solid var(--line); color: var(--tx-3); }
.cmp th.all { padding-left: var(--cell-x); }
.cmp td.all.zero { color: var(--tx-4); }
.th-c { display: inline-flex; align-items: center; gap: 6px; }
.cmp td.strong .v { font-weight: 600; }

/* Agents */
.ascroll { overflow-x: auto; }
.ag th { position: static; }
.ag th:first-child, .ag td:first-child { position: sticky; top: auto; left: 0; z-index: 1; background: var(--bg); }
.ag .r-total td:first-child { background: var(--bg-total); }
.ag td.sorted { color: var(--tx); font-weight: 500; }
.ag td.sorted.zero { color: var(--tx-4); font-weight: 400; }
.sort-i { display: inline-block; margin-left: 2px; vertical-align: -1px; transition: transform 0.1s; }
.sort-i.pre { margin: 0 2px 0 0; }
.sort-i.asc { transform: rotate(180deg); }
.a-n { display: flex; align-items: center; gap: 7px; height: 19px; }
.chev { color: var(--tx-4); }
.ag tr.r-open > td { background: var(--acc-bg); }
.ag td.detail { padding: 14px 0; background: var(--bg-sub); white-space: normal; }
.ag tr.r-detail:hover > td { background-image: none; }
.detail-in { position: sticky; left: 0; display: flex; flex-wrap: wrap; align-items: flex-start; gap: 24px; box-sizing: border-box; padding: 0 20px; }
.vs { flex: none; width: 100%; max-width: 320px; }
.vs-t { margin-bottom: 6px; font-size: 11px; font-weight: 600; line-height: 16px; letter-spacing: 0.05em; text-transform: uppercase; color: var(--tx-4); }
/* L'agent face à son centre : grille libellé / agent / centre */
.mini { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; font-size: 13px; line-height: 19px; }
.mini-r { display: contents; }
.mini-r > span { padding: 3px 0; color: var(--tx-2); white-space: nowrap; }
.mini-r > span + span { padding-left: 12px; text-align: right; font-variant-numeric: tabular-nums; }
.mini-r > span.in { padding-left: 12px; color: var(--tx-3); }
.mini-h > span { padding-bottom: 4px; font-size: 11.5px; color: var(--tx-4); }
.mini-r > span.strong { font-weight: 500; color: var(--tx); }
.mini-r > span.c, .mini-r > span.strong.vn { color: var(--tx-3); }
.mini-r > span.nil { color: var(--tx-4); }
.vs-chart { flex: 1; min-width: 320px; }
.vs-load { display: flex; align-items: center; justify-content: center; height: 208px; font-size: 13px; }

/* Notes */
.notes { display: flex; gap: 8px; margin-top: -20px; font-size: 12px; line-height: 18px; color: var(--tx-3); }
.notes-i { flex: none; margin-top: 2px; }
.notes p { margin: 0 0 4px; }

/* Fenêtres d'export */
.form { display: flex; flex-direction: column; gap: 14px; width: 640px; max-width: 100%; box-sizing: border-box; padding: 18px 20px 20px; }
.wide { width: 100%; }
.modes { display: flex; flex-direction: column; gap: 6px; width: 100%; }
.mode { display: flex; align-items: flex-start; gap: 10px; padding: 7px 10px; border: 1px solid var(--line-2); border-radius: 7px; background: var(--bg); cursor: pointer; }
.mode:hover { border-color: var(--line-3); }
.mode.on { border-color: var(--acc-line); background: var(--acc-bg); }
.radio { flex: none; width: 14px; height: 14px; margin: 2px 0 0; accent-color: var(--acc); }
.mode-l { display: block; font-size: 13px; font-weight: 500; line-height: 18px; color: var(--tx); }
.mode.on .mode-l { color: var(--acc-ink); }
.mode-s { display: block; font-size: 12px; line-height: 16px; color: var(--tx-3); }
.full { display: flex; flex-direction: column; gap: 6px; width: 100%; }
.warn { margin: 0; font-size: 12px; line-height: 16px; color: var(--warn); }
@media (max-width: 600px) { .form { padding: 14px; } }
</style>
