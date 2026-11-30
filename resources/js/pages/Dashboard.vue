<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import BrandRequestsNotice from '@/components/BrandRequestsNotice.vue'
import DataTable from '@/components/DataTable.vue'
import FilterBar from '@/components/FilterBar.vue'
import FilterSelect from '@/components/FilterSelect.vue'
import BrandTreemap from '@/components/BrandTreemap.vue'
import AudioQualityPanel from '@/components/AudioQualityPanel.vue'
import SourceDisplays from '@/components/SourceDisplays.vue'
import { SidebarTrigger } from '@/components/ui/sidebar'
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog'
import { useApi } from '@/composables/useApi'
import { useFilters } from '@/composables/useFilters'
import { useFilterOptions } from '@/composables/useFilterOptions'
import { QUALITY_SCALE, formatQuality, qualityClass } from '@/lib/quality'
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip'

// ─── Période pour les KPIs et graphiques ──────────────────────────────────────
const period = ref('today')

// ─── Stats ────────────────────────────────────────────────────────────────────
const stats = useApi('/data/stats')

// ─── Filter Options ───────────────────────────────────────────────────────────
const {
    options: filterOptions,
    isLoading: isLoadingOptions,
    load: loadFilterOptions,
} = useFilterOptions('/data/dashboard/filter-options', {
    brands: [],
    agents: [],
    callcenters: [],
    carriers: [],
    providers: [],
    companies: [],
    sources: [],
})

// ─── Month Selection ──────────────────────────────────────────────────────────
// Generate months from current month back to 12 months
const monthOptions = computed(() => {
    const months = []
    const now = new Date()
    for (let i = 0; i < 12; i++) {
        const date = new Date(now.getFullYear(), now.getMonth() - i, 1)
        const year = date.getFullYear()
        const month = date.getMonth() + 1
        const monthName = date.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' })
        months.push({
            value: `${year}-${month.toString().padStart(2, '0')}`,
            label: monthName.charAt(0).toUpperCase() + monthName.slice(1)
        })
    }
    return months
})

// ─── Daily Breakdown + Treemap + Filtres ─────────────────────────────────────
const daily = useApi('/data/daily-breakdown')
const audioQuality = useApi('/data/audio-quality')
const brandDistribution = useApi('/data/brand-distribution')
const companyBreakdown = useApi('/data/company-breakdown')
// Affichages des numéros par source (mois et sources seulement)
const sources = useApi('/data/overview/sources')
// Affichages et appels pour 100 affichages, par jour (colonnes du tableau jour par jour)
const displaysDaily = useApi('/data/overview/displays-daily')

// ─── Hourly Breakdown (détail d'un jour) ─────────────────────────────────────
const showHourlyModal = ref(false)
const selectedDate = ref(null)
const hourly = useApi('/data/hourly-breakdown')

const { filters, reset } = useFilters(
    {
        month: monthOptions.value[0].value, // Current month by default
        source_id: [],
        provider_id: [],
        company_id: [],
        brand_name: [],
        carrier: [],
        callcenter_id: [],
        agent_name: [],
        // Plateforme : '' = toutes, voxnode, selfhosted (notre serveur)
        platform: '',
        min_duration: false,
        with_rejected: false,
        // Colonne « Qualité audio » du tableau jour par jour, seulement sur demande
        with_quality: false,
        // Colonne « Perdus » (appels raccrochés avant qu'un agent décroche)
        with_loss: false,
        // Colonnes « Affichée totale » et « Affichée moy. » (durées montrées aux marques partenaires par l'API stats)
        with_displayed: false,
    },
    (f) => {
        daily.load(f)
        audioQuality.load(f)
        brandDistribution.load(f)
        companyBreakdown.load(f)
        sources.load(f)
        displaysDaily.load(f)
    },
)

const hasFilters = computed(() =>
    (filters.month !== monthOptions.value[0].value) ||
    (Array.isArray(filters.source_id) && filters.source_id.length > 0) ||
    (Array.isArray(filters.provider_id) && filters.provider_id.length > 0) ||
    (Array.isArray(filters.company_id) && filters.company_id.length > 0) ||
    (Array.isArray(filters.brand_name) && filters.brand_name.length > 0) ||
    (Array.isArray(filters.carrier) && filters.carrier.length > 0) ||
    (Array.isArray(filters.callcenter_id) && filters.callcenter_id.length > 0) ||
    (Array.isArray(filters.agent_name) && filters.agent_name.length > 0) ||
    !!filters.platform ||
    filters.min_duration ||
    filters.with_rejected ||
    filters.with_quality ||
    filters.with_loss ||
    filters.with_displayed
)

// % 30mn : « 2,4 % » (« - » sans appel, comme les autres colonnes) ; écart en points : « +0,4 pt »
const pctText = (v) => (v == null ? '-' : `${Number(v).toFixed(1).replace('.', ',')} %`)
const ptsText = (v) => `${v >= 0 ? '+' : ''}${Number(v).toFixed(1).replace('.', ',')} pt`

// Appels pour 100 affichages : « 1,9 » ; « - » sans affichages mesurés
const rateText = (v) => (v == null ? '-' : String(v).replace('.', ','))

// ─── Colonnes tableau avec comparaisons ───────────────────────────────────────
const columns = computed(() => [
    { key: 'date', label: 'Date', sortable: true },
    { key: 'calls', label: 'Appels', sortable: true, headerClass: 'text-right' },
    { key: 'displays', label: 'Affichages', sortable: true, headerClass: 'text-right' },
    { key: 'calls_per_100', label: 'Appels / 100 aff.', sortable: true, headerClass: 'text-right' },
    ...(filters.with_rejected ? [{ key: 'rejected_calls', label: 'Rejetés', sortable: true, headerClass: 'text-right' }] : []),
    { key: 'total_duration', label: 'Durée totale', sortable: true, headerClass: 'text-right' },
    { key: 'avg_duration', label: 'Durée moy.', sortable: true, headerClass: 'text-right' },
    // Part des appels d'au moins 29 min 45 s de durée totale
    { key: 'long_pct', label: '% 30mn', sortable: true, headerClass: 'text-right' },
    ...(filters.with_displayed
        ? [
              { key: 'displayed_total', label: 'Affichée totale', sortable: true, headerClass: 'text-right' },
              { key: 'displayed_avg', label: 'Affichée moy.', sortable: true, headerClass: 'text-right' },
          ]
        : []),
    { key: 'ca', label: 'CA (€)', sortable: true, headerClass: 'text-right' },
    { key: 'reverse', label: 'Reverse (€)', sortable: true, headerClass: 'text-right' },
    { key: 'benefice', label: 'Bénéfice (€)', sortable: true, headerClass: 'text-right' },
    ...(filters.with_loss ? [{ key: 'lost_calls', label: 'Perdus', sortable: true, headerClass: 'text-right' }] : []),
    ...(filters.with_quality ? [{ key: 'quality_mos', label: 'Qualité audio', sortable: true, headerClass: 'text-right', scale: true }] : []),
])

const sortKey = ref('date')
const sortDir = ref('desc')

function toggleSort(key) {
    if (sortKey.value === key) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc'
    } else {
        sortKey.value = key
        sortDir.value = 'asc'
    }
}

const sortedRows = computed(() => {
    if (!daily.data?.items) return []

    // Affichages du jour ajoutés à chaque ligne (requête à part)
    const rows = daily.data.items.map((r) => ({ ...r, ...(displaysDaily.data?.items?.[r.date] ?? {}) }))
    rows.sort((a, b) => {
        let aVal = a[sortKey.value]
        let bVal = b[sortKey.value]

        if (sortKey.value === 'date') {
            aVal = new Date(aVal).getTime()
            bVal = new Date(bVal).getTime()
        }

        // Jours sans valeur (ex. qualité non mesurée) toujours en bas
        if (aVal === null || aVal === undefined) return 1
        if (bVal === null || bVal === undefined) return -1

        if (sortDir.value === 'asc') {
            return aVal > bVal ? 1 : -1
        } else {
            return aVal < bVal ? 1 : -1
        }
    })

    return rows
})

// ─── Tableau companies ────────────────────────────────────────────────────────
const companyColumns = [
    { key: 'company_name', label: 'Company', sortable: true },
    { key: 'calls', label: 'Appels', sortable: true, headerClass: 'text-right' },
    { key: 'total_duration', label: 'Durée totale', sortable: true, headerClass: 'text-right' },
    { key: 'avg_duration', label: 'Durée moy.', sortable: true, headerClass: 'text-right' },
    { key: 'ca', label: 'CA (€)', sortable: true, headerClass: 'text-right' },
    { key: 'reverse', label: 'Reverse (€)', sortable: true, headerClass: 'text-right' },
    { key: 'benefice', label: 'Bénéfice (€)', sortable: true, headerClass: 'text-right' },
]

const companySortKey = ref('benefice')
const companySortDir = ref('desc')

function toggleCompanySort(key) {
    if (companySortKey.value === key) {
        companySortDir.value = companySortDir.value === 'asc' ? 'desc' : 'asc'
    } else {
        companySortKey.value = key
        companySortDir.value = key === 'company_name' ? 'asc' : 'desc'
    }
}

const sortedCompanyRows = computed(() => {
    if (!companyBreakdown.data?.items) return []

    const rows = [...companyBreakdown.data.items]
    rows.sort((a, b) => {
        let aVal = a[companySortKey.value]
        let bVal = b[companySortKey.value]

        if (companySortKey.value === 'company_name') {
            aVal = (aVal ?? '').toString().toLowerCase()
            bVal = (bVal ?? '').toString().toLowerCase()
        }

        if (companySortDir.value === 'asc') {
            return aVal > bVal ? 1 : -1
        } else {
            return aVal < bVal ? 1 : -1
        }
    })

    return rows
})

// ─── No processed data needed - ApexCharts handles this ──────────────────────

// ─── Helpers stats ────────────────────────────────────────────────────────────
const compLabels = computed(() => {
    if (period.value === 'today') {
        return { comp1: 'Hier', comp1Key: 'yesterday', comp2: 'S-1', comp2Key: 'last_week' }
    } else if (period.value === 'this_week') {
        return { comp1: 'Sem. dern.', comp1Key: 'last_week', comp2: 'S-2', comp2Key: 'two_weeks_ago' }
    } else {
        return { comp1: 'Mois dern.', comp1Key: 'last_month', comp2: 'M-2', comp2Key: 'two_months_ago' }
    }
})

// ─── Qualité audio (colonne du tableau jour par jour) ─────────────────────────
const SCALE_LINES = QUALITY_SCALE.split('\n')
// Taux d'appels perdus d'une ligne (détail sur la page Attente et pertes)
const lostRate = (r) => (r?.calls ? `${((r.lost_calls / r.calls) * 100).toFixed(1).replace('.', ',')} %` : '—')
const measuredText = (n, degraded) => `${formatNumber(n)} mesuré${n > 1 ? 's' : ''} · ${formatNumber(degraded)} dégradé${degraded > 1 ? 's' : ''}`

// ─── Helpers ──────────────────────────────────────────────────────────────────
function formatDayName(dateString) {
    const date = new Date(dateString)
    const dayName = date.toLocaleDateString('fr-FR', { weekday: 'long' })
    return dayName.charAt(0).toUpperCase() + dayName.slice(1)
}

function formatDateShort(dateString) {
    const date = new Date(dateString)
    return date.toLocaleDateString('fr-FR', {
        day: '2-digit',
        month: '2-digit',
    })
}

function isSunday(dateString) {
    const date = new Date(dateString)
    return date.getDay() === 0
}

function formatDurationTotal(seconds) {
    if (!seconds) return '-'
    const hours = Math.floor(seconds / 3600)
    const mins = Math.floor((seconds % 3600) / 60)
    const secs = seconds % 60
    return `${hours.toString().padStart(2, '0')}:${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`
}

function formatDuration(seconds) {
    if (!seconds) return '-'
    const mins = Math.floor(seconds / 60)
    const secs = seconds % 60
    return `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`
}

function formatNumber(value) {
    if (value === null || value === undefined) return '-'
    // Format personnalisé : espace pour milliers, pas de décimales
    const formatted = new Intl.NumberFormat('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 }).format(value)
    // Remplacer les virgules par des espaces
    return formatted.replace(/,/g, ' ')
}

// Part des rejetés sur le total appels + rejetés
function rejectedPercent(calls, rejected) {
    if (rejected === null || rejected === undefined) return null
    const total = (calls || 0) + rejected
    if (total === 0) return null
    return ((rejected / total) * 100).toFixed(1)
}

function formatCurrency(value) {
    if (value === null || value === undefined) return '-'
    // Format personnalisé : espace pour milliers, point pour décimales
    const formatted = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(value)
    // Remplacer les virgules par des espaces
    return formatted.replace(/,/g, ' ')
}

function getVariation(current, previous) {
    // Gérer le cas où previous = 0 (dimanche fermé par exemple)
    if (!previous || previous === 0) {
        if (current === 0) return null // Les deux à 0
        return null // On affiche rien si on compare avec 0
    }
    return ((current - previous) / previous) * 100
}

function getVariationClass(variation) {
    if (variation === null) return 'text-gray-400'
    if (variation > 0) return 'text-green-600'
    if (variation < 0) return 'text-red-600'
    return 'text-gray-500'
}

function getVariationSymbol(variation) {
    if (variation === null) return '-'
    if (variation > 0) return '↗'
    if (variation < 0) return '↘'
    return '→'
}

function formatVariation(variation) {
    if (variation === null) return '-'
    return Math.abs(variation).toFixed(1) + '%'
}

// ─── Handle day click ─────────────────────────────────────────────────────────
function selectDay(date) {
    // Ne pas permettre de sélectionner un dimanche
    if (isSunday(date)) return

    selectedDate.value = date
    showHourlyModal.value = true
    // Charger les données horaires avec les mêmes filtres
    hourly.load({ ...filters, date })
}

function closeHourlyView() {
    showHourlyModal.value = false
    selectedDate.value = null
}

// ─── Check if hour is current/future (basé sur l'heure FR du backend) ────────
function isToday(dateString) {
    const date = new Date(dateString)
    const today = new Date()
    return date.toDateString() === today.toDateString()
}

function isCurrentHour(hourString, currentHourFR) {
    if (currentHourFR === undefined || currentHourFR === null) return false
    const hour = parseInt(hourString.split('h')[0])
    return hour === currentHourFR
}

function isFutureHour(hourString, currentHourFR) {
    if (currentHourFR === undefined || currentHourFR === null) return false
    const hour = parseInt(hourString.split('h')[0])
    return hour > currentHourFR
}

// ─── Watch period changes (KPIs only) ─────────────────────────────────────────
watch(period, () => {
    stats.load({ period: period.value })
})

// ─── Init ─────────────────────────────────────────────────────────────────────
onMounted(() => {
    stats.load({ period: period.value })
    loadFilterOptions()
    daily.load(filters)
    audioQuality.load(filters)
    brandDistribution.load(filters)
    sources.load(filters)
    displaysDaily.load(filters)
    companyBreakdown.load(filters)
})
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout>
        <div class="space-y-6 p-6">
            <!-- En-tête -->
            <div class="flex items-center gap-3">
                <SidebarTrigger class="lg:hidden" />
                <h1 class="text-2xl font-bold text-gray-900">Dashboard</h1>
            </div>

            <BrandRequestsNotice />

            <!-- Sélecteur de période + Hero KPIs -->
            <div class="lg:flex items-start gap-4">
                <!-- Sélecteur de période -->
                <div class="flex lg:shrink-0 lg:flex-col gap-1.5 mb-4 lg:mb-0">
                    <button
                        v-for="p in [
                            { value: 'today', label: 'Aujourd\'hui' },
                            { value: 'this_week', label: 'Cette semaine' },
                            { value: 'this_month', label: 'Ce mois' }
                        ]"
                        :key="p.value"
                        @click="period = p.value"
                        :class="[
                            'rounded-md px-3 py-2 text-xs font-medium transition-all min-w-[110px] w-full',
                            period === p.value
                                ? 'bg-gray-900 text-white'
                                : 'bg-white text-gray-600 hover:bg-gray-100 border border-gray-200'
                        ]"
                    >
                        {{ p.label }}
                    </button>
                </div>

                <!-- Hero KPIs -->
                <div class="grid flex-1 grid-cols-1 gap-4 md: grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6">
                    <!-- Appels -->
                    <div class="rounded-lg border border-gray-200 bg-white p-4" style="min-height: 134px;">
                        <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Appels</div>
                        <div v-if="stats.loading" class="mt-2 h-8 animate-pulse rounded bg-gray-100"></div>
                        <template v-else>
                            <div class="mt-2 text-2xl font-bold text-gray-900">
                                {{ formatNumber(stats.data?.current.calls) }}
                            </div>
                            <div v-if="!stats.loading && stats.data && stats.data[compLabels.comp1Key] && stats.data[compLabels.comp2Key]" class="mt-2 space-y-1 text-xs">
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500">{{ compLabels.comp1 }}: {{ formatNumber(stats.data[compLabels.comp1Key].calls) }}</span>
                                    <span :class="getVariationClass(getVariation(stats.data.current.calls, stats.data[compLabels.comp1Key].calls))">
                                        {{ getVariationSymbol(getVariation(stats.data.current.calls, stats.data[compLabels.comp1Key].calls)) }} {{ formatVariation(getVariation(stats.data.current.calls, stats.data[compLabels.comp1Key].calls)) }}
                                    </span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500">{{ compLabels.comp2 }}: {{ formatNumber(stats.data[compLabels.comp2Key].calls) }}</span>
                                    <span :class="getVariationClass(getVariation(stats.data.current.calls, stats.data[compLabels.comp2Key].calls))">
                                        {{ getVariationSymbol(getVariation(stats.data.current.calls, stats.data[compLabels.comp2Key].calls)) }} {{ formatVariation(getVariation(stats.data.current.calls, stats.data[compLabels.comp2Key].calls)) }}
                                    </span>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Durée totale -->
                    <div class="rounded-lg border border-gray-200 bg-white p-4" style="min-height: 134px;">
                        <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Durée totale</div>
                        <div v-if="stats.loading" class="mt-2 h-8 animate-pulse rounded bg-gray-100"></div>
                        <template v-else>
                            <div class="mt-2 text-2xl font-bold text-gray-900">
                                {{ formatDurationTotal(stats.data?.current.total_duration) }}
                            </div>
                            <div v-if="!stats.loading && stats.data && stats.data[compLabels.comp1Key] && stats.data[compLabels.comp2Key]" class="mt-2 space-y-1 text-xs">
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500">{{ compLabels.comp1 }}: {{ formatDurationTotal(stats.data[compLabels.comp1Key].total_duration) }}</span>
                                    <span :class="getVariationClass(getVariation(stats.data.current.total_duration, stats.data[compLabels.comp1Key].total_duration))">
                                        {{ getVariationSymbol(getVariation(stats.data.current.total_duration, stats.data[compLabels.comp1Key].total_duration)) }} {{ formatVariation(getVariation(stats.data.current.total_duration, stats.data[compLabels.comp1Key].total_duration)) }}
                                    </span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500">{{ compLabels.comp2 }}: {{ formatDurationTotal(stats.data[compLabels.comp2Key].total_duration) }}</span>
                                    <span :class="getVariationClass(getVariation(stats.data.current.total_duration, stats.data[compLabels.comp2Key].total_duration))">
                                        {{ getVariationSymbol(getVariation(stats.data.current.total_duration, stats.data[compLabels.comp2Key].total_duration)) }} {{ formatVariation(getVariation(stats.data.current.total_duration, stats.data[compLabels.comp2Key].total_duration)) }}
                                    </span>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Durée moyenne -->
                    <div class="rounded-lg border border-gray-200 bg-white p-4" style="min-height: 134px;">
                        <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Durée moy.</div>
                        <div v-if="stats.loading" class="mt-2 h-8 animate-pulse rounded bg-gray-100"></div>
                        <template v-else>
                            <div class="mt-2 text-2xl font-bold text-gray-900">
                                {{ formatDuration(stats.data?.current.avg_duration) }}
                            </div>
                            <div v-if="!stats.loading && stats.data && stats.data[compLabels.comp1Key] && stats.data[compLabels.comp2Key]" class="mt-2 space-y-1 text-xs">
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500">{{ compLabels.comp1 }}: {{ formatDuration(stats.data[compLabels.comp1Key].avg_duration) }}</span>
                                    <span :class="getVariationClass(getVariation(stats.data.current.avg_duration, stats.data[compLabels.comp1Key].avg_duration))">
                                        {{ getVariationSymbol(getVariation(stats.data.current.avg_duration, stats.data[compLabels.comp1Key].avg_duration)) }} {{ formatVariation(getVariation(stats.data.current.avg_duration, stats.data[compLabels.comp1Key].avg_duration)) }}
                                    </span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500">{{ compLabels.comp2 }}: {{ formatDuration(stats.data[compLabels.comp2Key].avg_duration) }}</span>
                                    <span :class="getVariationClass(getVariation(stats.data.current.avg_duration, stats.data[compLabels.comp2Key].avg_duration))">
                                        {{ getVariationSymbol(getVariation(stats.data.current.avg_duration, stats.data[compLabels.comp2Key].avg_duration)) }} {{ formatVariation(getVariation(stats.data.current.avg_duration, stats.data[compLabels.comp2Key].avg_duration)) }}
                                    </span>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- CA -->
                    <div class="rounded-lg border border-gray-200 bg-white p-4" style="min-height: 134px;">
                        <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">CA</div>
                        <div v-if="stats.loading" class="mt-2 h-8 animate-pulse rounded bg-gray-100"></div>
                        <template v-else>
                            <div class="mt-2 text-2xl font-bold text-gray-900">
                                {{ formatCurrency(stats.data?.current.ca) }} €
                            </div>
                            <div v-if="!stats.loading && stats.data && stats.data[compLabels.comp1Key] && stats.data[compLabels.comp2Key]" class="mt-2 space-y-1 text-xs">
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500">{{ compLabels.comp1 }}: {{ formatCurrency(stats.data[compLabels.comp1Key].ca) }} €</span>
                                    <span :class="getVariationClass(getVariation(stats.data.current.ca, stats.data[compLabels.comp1Key].ca))">
                                        {{ getVariationSymbol(getVariation(stats.data.current.ca, stats.data[compLabels.comp1Key].ca)) }} {{ formatVariation(getVariation(stats.data.current.ca, stats.data[compLabels.comp1Key].ca)) }}
                                    </span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500">{{ compLabels.comp2 }}: {{ formatCurrency(stats.data[compLabels.comp2Key].ca) }} €</span>
                                    <span :class="getVariationClass(getVariation(stats.data.current.ca, stats.data[compLabels.comp2Key].ca))">
                                        {{ getVariationSymbol(getVariation(stats.data.current.ca, stats.data[compLabels.comp2Key].ca)) }} {{ formatVariation(getVariation(stats.data.current.ca, stats.data[compLabels.comp2Key].ca)) }}
                                    </span>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Reverse -->
                    <div class="rounded-lg border border-gray-200 bg-white p-4" style="min-height: 134px;">
                        <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Reverse</div>
                        <div v-if="stats.loading" class="mt-2 h-8 animate-pulse rounded bg-gray-100"></div>
                        <template v-else>
                            <div class="mt-2 text-2xl font-bold text-gray-900">
                                {{ formatCurrency(stats.data?.current.reverse) }} €
                            </div>
                            <div v-if="!stats.loading && stats.data && stats.data[compLabels.comp1Key] && stats.data[compLabels.comp2Key]" class="mt-2 space-y-1 text-xs">
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500">{{ compLabels.comp1 }}: {{ formatCurrency(stats.data[compLabels.comp1Key].reverse) }} €</span>
                                    <span :class="getVariationClass(getVariation(stats.data.current.reverse, stats.data[compLabels.comp1Key].reverse))">
                                        {{ getVariationSymbol(getVariation(stats.data.current.reverse, stats.data[compLabels.comp1Key].reverse)) }} {{ formatVariation(getVariation(stats.data.current.reverse, stats.data[compLabels.comp1Key].reverse)) }}
                                    </span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500">{{ compLabels.comp2 }}: {{ formatCurrency(stats.data[compLabels.comp2Key].reverse) }} €</span>
                                    <span :class="getVariationClass(getVariation(stats.data.current.reverse, stats.data[compLabels.comp2Key].reverse))">
                                        {{ getVariationSymbol(getVariation(stats.data.current.reverse, stats.data[compLabels.comp2Key].reverse)) }} {{ formatVariation(getVariation(stats.data.current.reverse, stats.data[compLabels.comp2Key].reverse)) }}
                                    </span>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Bénéfice -->
                    <div class="rounded-lg border border-gray-200 bg-white p-4" style="min-height: 134px;">
                        <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Bénéfice</div>
                        <div v-if="stats.loading" class="mt-2 h-8 animate-pulse rounded bg-gray-100"></div>
                        <template v-else>
                            <div class="mt-2 text-2xl font-bold text-gray-900">
                                {{ formatCurrency(stats.data?.current.benefice) }} €
                            </div>
                            <div v-if="!stats.loading && stats.data && stats.data[compLabels.comp1Key] && stats.data[compLabels.comp2Key]" class="mt-2 space-y-1 text-xs">
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500">{{ compLabels.comp1 }}: {{ formatCurrency(stats.data[compLabels.comp1Key].benefice) }} €</span>
                                    <span :class="getVariationClass(getVariation(stats.data.current.benefice, stats.data[compLabels.comp1Key].benefice))">
                                        {{ getVariationSymbol(getVariation(stats.data.current.benefice, stats.data[compLabels.comp1Key].benefice)) }} {{ formatVariation(getVariation(stats.data.current.benefice, stats.data[compLabels.comp1Key].benefice)) }}
                                    </span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500">{{ compLabels.comp2 }}: {{ formatCurrency(stats.data[compLabels.comp2Key].benefice) }} €</span>
                                    <span :class="getVariationClass(getVariation(stats.data.current.benefice, stats.data[compLabels.comp2Key].benefice))">
                                        {{ getVariationSymbol(getVariation(stats.data.current.benefice, stats.data[compLabels.comp2Key].benefice)) }} {{ formatVariation(getVariation(stats.data.current.benefice, stats.data[compLabels.comp2Key].benefice)) }}
                                    </span>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <!-- Filtres -->
            <FilterBar
                :has-active-filters="hasFilters"
                :is-loading="isLoadingOptions"
                @reset="reset"
            >
                <div class="grid grid-cols-2 gap-3 md:grid-cols-4 lg:grid-cols-8">
                    <!-- 1. Mois : deux colonnes, pour que « Septembre 2026 » tienne en entier -->
                    <FilterSelect
                        v-model="filters.month"
                        class="lg:col-span-2"
                        :options="monthOptions"
                        placeholder="Mois"
                        :searchable="false"
                    />

                    <!-- 2. Sources -->
                    <FilterSelect
                        v-model="filters.source_id"
                        :options="filterOptions.sources"
                        placeholder="Sources"
                        multiple
                    />

                    <!-- 3. Providers -->
                    <FilterSelect
                        v-model="filters.provider_id"
                        :options="filterOptions.providers"
                        placeholder="Providers"
                        multiple
                    />

                    <!-- 4. Companies -->
                    <FilterSelect
                        v-model="filters.company_id"
                        :options="filterOptions.companies"
                        placeholder="Companies"
                        multiple
                    />

                    <!-- 5. Marques -->
                    <FilterSelect
                        v-model="filters.brand_name"
                        :options="filterOptions.brands"
                        placeholder="Marques"
                        searchable
                        multiple
                    />

                    <!-- 6. Opérateurs -->
                    <FilterSelect
                        v-model="filters.carrier"
                        :options="filterOptions.carriers"
                        placeholder="Opérateurs"
                        multiple
                    />

                    <!-- 7. Call Centers -->
                    <FilterSelect
                        v-model="filters.callcenter_id"
                        :options="filterOptions.callcenters"
                        placeholder="Call Centers"
                        multiple
                    />

                    <!-- 8. Agents -->
                    <FilterSelect
                        v-model="filters.agent_name"
                        :options="filterOptions.agents"
                        placeholder="Agents"
                        searchable
                        multiple
                    />

                    <!-- Plateforme -->
                    <FilterSelect
                        v-model="filters.platform"
                        :options="[
                            { value: 'voxnode', label: 'Voxnode' },
                            { value: 'selfhosted', label: 'Notre serveur' },
                        ]"
                        placeholder="Plateforme"
                        :searchable="false"
                    />

                    <!-- Filtre durée minimum -->
                    <div class="flex items-center gap-2 px-3 py-2 bg-white rounded-md border border-gray-200">
                        <input
                            type="checkbox"
                            id="min-duration"
                            v-model="filters.min_duration"
                            class="h-4 w-4 rounded border-gray-300"
                        />
                        <label for="min-duration" class="text-sm text-gray-700 cursor-pointer select-none">
                            ≥ 10 secondes
                        </label>
                    </div>

                    <!-- Filtre appels rejetés -->
                    <div class="flex items-center gap-2 px-3 py-2 bg-white rounded-md border border-gray-200">
                        <input
                            type="checkbox"
                            id="with-rejected"
                            v-model="filters.with_rejected"
                            class="h-4 w-4 rounded border-gray-300"
                        />
                        <label for="with-rejected" class="text-sm text-gray-700 cursor-pointer select-none">
                            Rejetés
                        </label>
                    </div>

                    <!-- Qualité audio : colonne du tableau et répartition par plateforme -->
                    <div class="flex items-center gap-2 px-3 py-2 bg-white rounded-md border border-gray-200">
                        <input
                            type="checkbox"
                            id="with-quality"
                            v-model="filters.with_quality"
                            class="h-4 w-4 rounded border-gray-300"
                        />
                        <label for="with-quality" class="text-sm text-gray-700 cursor-pointer select-none">
                            Qualité audio
                        </label>
                    </div>

                    <!-- Appels perdus : colonne du tableau -->
                    <div class="flex items-center gap-2 px-3 py-2 bg-white rounded-md border border-gray-200">
                        <input
                            type="checkbox"
                            id="with-loss"
                            v-model="filters.with_loss"
                            class="h-4 w-4 rounded border-gray-300"
                        />
                        <label for="with-loss" class="text-sm text-gray-700 cursor-pointer select-none">
                            Attente/pertes
                        </label>
                    </div>

                    <!-- Durées affichées aux marques partenaires : deux colonnes du tableau (totale, moyenne) -->
                    <div class="flex items-center gap-2 px-3 py-2 bg-white rounded-md border border-gray-200">
                        <input
                            type="checkbox"
                            id="with-displayed"
                            v-model="filters.with_displayed"
                            class="h-4 w-4 rounded border-gray-300"
                        />
                        <label for="with-displayed" class="text-sm text-gray-700 cursor-pointer select-none">
                            Durées affichées
                        </label>
                    </div>
                </div>
            </FilterBar>

            <!-- Tableau jour par jour -->
            <section>
                <h2 class="mb-2 text-sm font-semibold text-gray-900">Jour par jour</h2>
                    <div class="rounded-lg border border-gray-200 bg-white overflow-hidden">
                    <div class="overflow-x-auto">
                        <!-- Valeurs et comparaisons sur une ligne : le tableau garde sa hauteur quand on ajoute des colonnes ; seuls les
                             en-têtes passent sur deux lignes s'il manque de la place ; cellules px-1.5
                             (comme DataTable) pour que les colonnes optionnelles tiennent -->
                        <table class="w-full text-sm whitespace-nowrap">
                            <thead>
                                <tr class="border-b border-gray-200">
                                    <th
                                        v-for="col in columns"
                                        :key="col.key"
                                        class="px-1.5 py-1.5 align-bottom text-xs font-medium uppercase tracking-wide whitespace-normal text-gray-400"
                                        :class="[col.headerClass || 'text-left', col.sortable && 'cursor-pointer select-none hover:text-gray-700']"
                                        @click="col.sortable && toggleSort(col.key)"
                                    >
                                        <Tooltip v-if="col.scale">
                                            <TooltipTrigger as-child>
                                                <span class="cursor-help underline decoration-dotted underline-offset-2" @click.stop>{{ col.label }}</span>
                                            </TooltipTrigger>
                                            <TooltipContent class="max-w-xs text-left normal-case tracking-normal">
                                                <p v-for="line in SCALE_LINES" :key="line" class="leading-relaxed">{{ line }}</p>
                                            </TooltipContent>
                                        </Tooltip>
                                        <template v-else>{{ col.label }}</template>
                                        <template v-if="col.sortable">
                                            <span v-if="sortKey === col.key && sortDir === 'asc'">↑</span>
                                            <span v-else-if="sortKey === col.key && sortDir === 'desc'">↓</span>
                                            <span v-else class="opacity-20">⇅</span>
                                        </template>
                                    </th>
                                </tr>
                            </thead>

                            <tbody>
                                <!-- Total en haut -->
                                <tr v-if="daily.data?.totals" class="border-t border-b border-gray-200 bg-gray-50">
                                    <td class="px-1.5 py-2 text-left font-bold text-gray-900">Total</td>
                                    <td class="px-1.5 py-2 text-right text-sm">
                                        <div class="text-gray-900 font-semibold">{{ formatNumber(daily.data.totals.calls) }}</div>
                                        <div v-if="daily.data.totals.prev_calls !== null" class="text-xs text-gray-500">
                                            {{ formatNumber(daily.data.totals.prev_calls) }}
                                            <span v-if="daily.data.totals.calls_var !== null" :class="daily.data.totals.calls_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ daily.data.totals.calls_var >= 0 ? '+' : '' }}{{ daily.data.totals.calls_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-1.5 py-2 text-right text-sm">
                                        <div class="text-gray-900 font-semibold">{{ formatNumber(displaysDaily.data?.totals?.displays) }}</div>
                                        <div v-if="displaysDaily.data?.totals?.prev_displays != null" class="text-xs text-gray-500">
                                            {{ formatNumber(displaysDaily.data.totals.prev_displays) }}
                                            <span v-if="displaysDaily.data.totals.displays_var !== null" :class="displaysDaily.data.totals.displays_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ displaysDaily.data.totals.displays_var >= 0 ? '+' : '' }}{{ displaysDaily.data.totals.displays_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-1.5 py-2 text-right text-sm font-semibold text-gray-900">{{ rateText(displaysDaily.data?.totals?.calls_per_100) }}</td>
                                    <td v-if="filters.with_rejected" class="px-1.5 py-2 text-right text-sm">
                                        <div class="text-gray-900 font-semibold">{{ formatNumber(daily.data.totals.rejected_calls) }}</div>
                                        <div v-if="rejectedPercent(daily.data.totals.calls, daily.data.totals.rejected_calls) !== null" class="text-xs text-gray-500">
                                            soit {{ rejectedPercent(daily.data.totals.calls, daily.data.totals.rejected_calls) }}%
                                        </div>
                                    </td>
                                    <td class="px-1.5 py-2 text-right text-sm">
                                        <div class="text-gray-900 font-semibold">{{ formatDurationTotal(daily.data.totals.total_duration) }}</div>
                                        <div v-if="daily.data.totals.prev_total_duration !== null" class="text-xs text-gray-500">
                                            {{ formatDurationTotal(daily.data.totals.prev_total_duration) }}
                                            <span v-if="daily.data.totals.total_duration_var !== null" :class="daily.data.totals.total_duration_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ daily.data.totals.total_duration_var >= 0 ? '+' : '' }}{{ daily.data.totals.total_duration_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-1.5 py-2 text-right text-sm">
                                        <div class="text-gray-900 font-semibold">{{ formatDuration(daily.data.totals.avg_duration) }}</div>
                                        <div v-if="daily.data.totals.prev_avg_duration !== null" class="text-xs text-gray-500">
                                            {{ formatDuration(daily.data.totals.prev_avg_duration) }}
                                            <span v-if="daily.data.totals.avg_duration_var !== null" :class="daily.data.totals.avg_duration_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ daily.data.totals.avg_duration_var >= 0 ? '+' : '' }}{{ daily.data.totals.avg_duration_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <!-- % 30mn : part des appels d'au moins 29 min 45 s ; écart avec le mois précédent en points -->
                                    <td class="px-1.5 py-2 text-right text-sm">
                                        <div class="text-gray-900 font-semibold">{{ pctText(daily.data.totals.long_pct) }}</div>
                                        <div v-if="daily.data.totals.prev_long_pct !== null" class="text-xs text-gray-500">
                                            {{ pctText(daily.data.totals.prev_long_pct) }}
                                            <span v-if="daily.data.totals.long_pct_diff !== null" :class="daily.data.totals.long_pct_diff >= 0 ? 'text-green-600' : 'text-red-600'">({{ ptsText(daily.data.totals.long_pct_diff) }})</span>
                                        </div>
                                    </td>
                                    <!-- Durée affichée : mêmes cellules que Durée totale et Durée moy. -->
                                    <template v-if="filters.with_displayed">
                                        <td class="px-1.5 py-2 text-right text-sm">
                                            <div class="text-gray-900 font-semibold">{{ formatDurationTotal(daily.data.totals.displayed_total) }}</div>
                                            <div v-if="daily.data.totals.prev_displayed_total !== null" class="text-xs text-gray-500">
                                                {{ formatDurationTotal(daily.data.totals.prev_displayed_total) }}
                                                <span v-if="daily.data.totals.displayed_total_var !== null" :class="daily.data.totals.displayed_total_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                    ({{ daily.data.totals.displayed_total_var >= 0 ? '+' : '' }}{{ daily.data.totals.displayed_total_var }}%)
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-1.5 py-2 text-right text-sm">
                                            <div class="text-gray-900 font-semibold">{{ formatDuration(daily.data.totals.displayed_avg) }}</div>
                                            <div v-if="daily.data.totals.prev_displayed_avg !== null" class="text-xs text-gray-500">
                                                {{ formatDuration(daily.data.totals.prev_displayed_avg) }}
                                                <span v-if="daily.data.totals.displayed_avg_var !== null" :class="daily.data.totals.displayed_avg_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                    ({{ daily.data.totals.displayed_avg_var >= 0 ? '+' : '' }}{{ daily.data.totals.displayed_avg_var }}%)
                                                </span>
                                            </div>
                                        </td>
                                    </template>
                                    <td class="px-1.5 py-2 text-right text-sm">
                                        <div class="text-gray-900 font-semibold">{{ formatCurrency(daily.data.totals.ca) }} €</div>
                                        <div v-if="daily.data.totals.prev_ca !== null" class="text-xs text-gray-500">
                                            {{ formatCurrency(daily.data.totals.prev_ca) }} €
                                            <span v-if="daily.data.totals.ca_var !== null" :class="daily.data.totals.ca_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ daily.data.totals.ca_var >= 0 ? '+' : '' }}{{ daily.data.totals.ca_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-1.5 py-2 text-right text-sm">
                                        <div class="text-gray-900 font-semibold">{{ formatCurrency(daily.data.totals.reverse) }} €</div>
                                        <div v-if="daily.data.totals.prev_reverse !== null" class="text-xs text-gray-500">
                                            {{ formatCurrency(daily.data.totals.prev_reverse) }} €
                                            <span v-if="daily.data.totals.reverse_var !== null" :class="daily.data.totals.reverse_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ daily.data.totals.reverse_var >= 0 ? '+' : '' }}{{ daily.data.totals.reverse_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-1.5 py-2 text-right text-sm">
                                        <div class="text-gray-900 font-bold">{{ formatCurrency(daily.data.totals.benefice) }} €</div>
                                        <div v-if="daily.data.totals.prev_benefice !== null" class="text-xs text-gray-500">
                                            {{ formatCurrency(daily.data.totals.prev_benefice) }} €
                                            <span v-if="daily.data.totals.benefice_var !== null" :class="daily.data.totals.benefice_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ daily.data.totals.benefice_var >= 0 ? '+' : '' }}{{ daily.data.totals.benefice_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td v-if="filters.with_loss" class="px-1.5 py-2 text-right text-sm">
                                        <div class="font-semibold text-gray-900">{{ lostRate(daily.data.totals) }}</div>
                                        <div class="text-xs text-gray-500">{{ formatNumber(daily.data.totals.lost_calls) }} appels</div>
                                    </td>
                                    <td v-if="filters.with_quality" class="px-1.5 py-2 text-right text-sm">
                                        <div class="font-semibold" :class="qualityClass(daily.data.totals.quality_mos) || 'text-gray-900'">{{ formatQuality(daily.data.totals.quality_mos) }}</div>
                                        <div v-if="daily.data.totals.quality_calls" class="text-xs text-gray-500">{{ measuredText(daily.data.totals.quality_calls, daily.data.totals.quality_degraded) }}</div>
                                    </td>
                                </tr>

                                <!-- Skeleton loading -->
                                <template v-if="daily.loading">
                                    <tr v-for="n in 8" :key="n" class="border-b border-gray-50">
                                        <td v-for="col in columns" :key="col.key" class="px-1.5 py-2">
                                            <div class="h-4 animate-pulse rounded bg-gray-50" style="width: 65%" />
                                        </td>
                                    </tr>
                                </template>

                                <!-- Lignes -->
                                <template v-else-if="sortedRows.length > 0">
                                    <tr
                                        v-for="(row, i) in sortedRows"
                                        :key="i"
                                        :class="[
                                            'border-b border-gray-50 transition-colors',
                                            isSunday(row.date)
                                                ? 'bg-gray-50'
                                                : 'hover:bg-gray-100/80 cursor-pointer'
                                        ]"
                                        @click="!isSunday(row.date) && selectDay(row.date)"
                                    >
                                        <td class="px-1.5 py-1.5 text-sm">
                                            <div class="whitespace-nowrap" :class="isSunday(row.date) ? 'font-medium text-gray-400' : 'font-medium text-gray-900'">{{ row.date_label }}</div>
                                            <div class="whitespace-nowrap" :class="isSunday(row.date) ? 'text-xs text-gray-400' : 'text-xs text-gray-500'">{{ row.comparison_label }}</div>
                                        </td>
                                        <td class="px-1.5 py-1.5 text-right text-sm">
                                            <div :class="isSunday(row.date) ? 'text-gray-400' : 'text-gray-900'">{{ formatNumber(row.calls) }}</div>
                                            <div v-if="row.prev_calls !== null && !isSunday(row.date)" class="text-xs text-gray-500">
                                                {{ formatNumber(row.prev_calls) }}
                                                <span :class="row.calls_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                    ({{ row.calls_var >= 0 ? '+' : '' }}{{ row.calls_var }}%)
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-1.5 py-1.5 text-right text-sm">
                                            <div :class="isSunday(row.date) ? 'text-gray-400' : 'text-gray-900'">{{ formatNumber(row.displays) }}</div>
                                            <div v-if="row.prev_displays != null && !isSunday(row.date)" class="text-xs text-gray-500">
                                                {{ formatNumber(row.prev_displays) }}
                                                <span v-if="row.displays_var != null" :class="row.displays_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                    ({{ row.displays_var >= 0 ? '+' : '' }}{{ row.displays_var }}%)
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-1.5 py-1.5 text-right text-sm" :class="isSunday(row.date) ? 'text-gray-400' : 'text-gray-900'">{{ rateText(row.calls_per_100) }}</td>
                                        <td v-if="filters.with_rejected" class="px-1.5 py-1.5 text-right text-sm">
                                            <div :class="isSunday(row.date) ? 'text-gray-400' : 'text-gray-900'">{{ formatNumber(row.rejected_calls) }}</div>
                                            <div v-if="!isSunday(row.date) && rejectedPercent(row.calls, row.rejected_calls) !== null" class="text-xs text-gray-500">
                                                soit {{ rejectedPercent(row.calls, row.rejected_calls) }}%
                                            </div>
                                        </td>
                                        <td class="px-1.5 py-1.5 text-right text-sm">
                                            <div :class="isSunday(row.date) ? 'text-gray-400' : 'text-gray-900'">{{ formatDurationTotal(row.total_duration) }}</div>
                                            <div v-if="row.prev_total_duration !== null && !isSunday(row.date)" class="text-xs text-gray-500">
                                                {{ formatDurationTotal(row.prev_total_duration) }}
                                                <span :class="row.total_duration_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                    ({{ row.total_duration_var >= 0 ? '+' : '' }}{{ row.total_duration_var }}%)
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-1.5 py-1.5 text-right text-sm">
                                            <div :class="isSunday(row.date) ? 'text-gray-400' : 'text-gray-900'">{{ formatDuration(row.avg_duration) }}</div>
                                            <div v-if="row.prev_avg_duration !== null && !isSunday(row.date)" class="text-xs text-gray-500">
                                                {{ formatDuration(row.prev_avg_duration) }}
                                                <span :class="row.avg_duration_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                    ({{ row.avg_duration_var >= 0 ? '+' : '' }}{{ row.avg_duration_var }}%)
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-1.5 py-1.5 text-right text-sm">
                                            <div :class="isSunday(row.date) ? 'text-gray-400' : 'text-gray-900'">{{ pctText(row.long_pct) }}</div>
                                            <div v-if="row.prev_long_pct !== null && !isSunday(row.date)" class="text-xs text-gray-500">
                                                {{ pctText(row.prev_long_pct) }}
                                                <span v-if="row.long_pct_diff !== null" :class="row.long_pct_diff >= 0 ? 'text-green-600' : 'text-red-600'">({{ ptsText(row.long_pct_diff) }})</span>
                                            </div>
                                        </td>
                                        <template v-if="filters.with_displayed">
                                            <td class="px-1.5 py-1.5 text-right text-sm">
                                                <div :class="isSunday(row.date) ? 'text-gray-400' : 'text-gray-900'">{{ formatDurationTotal(row.displayed_total) }}</div>
                                                <div v-if="row.prev_displayed_total !== null && !isSunday(row.date)" class="text-xs text-gray-500">
                                                    {{ formatDurationTotal(row.prev_displayed_total) }}
                                                    <span :class="row.displayed_total_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                        ({{ row.displayed_total_var >= 0 ? '+' : '' }}{{ row.displayed_total_var }}%)
                                                    </span>
                                                </div>
                                            </td>
                                            <td class="px-1.5 py-1.5 text-right text-sm">
                                                <div :class="isSunday(row.date) ? 'text-gray-400' : 'text-gray-900'">{{ formatDuration(row.displayed_avg) }}</div>
                                                <div v-if="row.prev_displayed_avg !== null && !isSunday(row.date)" class="text-xs text-gray-500">
                                                    {{ formatDuration(row.prev_displayed_avg) }}
                                                    <span :class="row.displayed_avg_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                        ({{ row.displayed_avg_var >= 0 ? '+' : '' }}{{ row.displayed_avg_var }}%)
                                                    </span>
                                                </div>
                                            </td>
                                        </template>
                                        <td class="px-1.5 py-1.5 text-right text-sm">
                                            <div :class="isSunday(row.date) ? 'text-gray-400' : 'text-gray-900'">{{ formatCurrency(row.ca) }} €</div>
                                            <div v-if="row.prev_ca !== null && !isSunday(row.date)" class="text-xs text-gray-500">
                                                {{ formatCurrency(row.prev_ca) }} €
                                                <span :class="row.ca_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                    ({{ row.ca_var >= 0 ? '+' : '' }}{{ row.ca_var }}%)
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-1.5 py-1.5 text-right text-sm">
                                            <div :class="isSunday(row.date) ? 'text-gray-400' : 'text-gray-900'">{{ formatCurrency(row.reverse) }} €</div>
                                            <div v-if="row.prev_reverse !== null && !isSunday(row.date)" class="text-xs text-gray-500">
                                                {{ formatCurrency(row.prev_reverse) }} €
                                                <span :class="row.reverse_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                    ({{ row.reverse_var >= 0 ? '+' : '' }}{{ row.reverse_var }}%)
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-1.5 py-1.5 text-right text-sm">
                                            <div :class="isSunday(row.date) ? 'font-bold text-gray-400' : 'font-bold text-gray-900'">{{ formatCurrency(row.benefice) }} €</div>
                                            <div v-if="row.prev_benefice !== null && !isSunday(row.date)" class="text-xs text-gray-500">
                                                {{ formatCurrency(row.prev_benefice) }} €
                                                <span :class="row.benefice_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                    ({{ row.benefice_var >= 0 ? '+' : '' }}{{ row.benefice_var }}%)
                                                </span>
                                            </div>
                                        </td>
                                        <td v-if="filters.with_loss" class="px-1.5 py-1.5 text-right text-sm">
                                            <div :class="isSunday(row.date) ? 'text-gray-400' : 'text-gray-900'">{{ lostRate(row) }}</div>
                                            <div v-if="row.calls && !isSunday(row.date)" class="text-xs text-gray-500">{{ formatNumber(row.lost_calls) }} appels</div>
                                        </td>
                                        <td v-if="filters.with_quality" class="px-1.5 py-1.5 text-right text-sm">
                                            <div :class="isSunday(row.date) ? 'text-gray-400' : qualityClass(row.quality_mos) || 'text-gray-900'">{{ formatQuality(row.quality_mos) }}</div>
                                            <div v-if="row.quality_calls && !isSunday(row.date)" class="text-xs text-gray-500">{{ measuredText(row.quality_calls, row.quality_degraded) }}</div>
                                        </td>
                                    </tr>
                                </template>

                                <!-- Vide -->
                                <template v-else>
                                    <tr>
                                        <td :colspan="columns.length" class="px-1.5 py-8 text-center text-sm text-gray-300">
                                            Aucune donnée
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- Qualité audio du mois (mêmes filtres que le tableau), toujours affichée -->
            <!-- Affichages des numéros par source : mois et sources seulement ; un clic sur une source donne ses jours -->
            <SourceDisplays :data="sources.data" :loading="sources.loading" :month="filters.month" />

            <AudioQualityPanel :report="audioQuality.data" :loading="audioQuality.loading" :filters="filters" />

            <!-- Modal de détail heure par heure -->
            <Dialog :open="showHourlyModal" @update:open="closeHourlyView">
                <DialogContent class="!w-[95vw] md:!w-[85vw] lg:!w-[75vw] xl:!w-[65vw] !max-w-none max-h-[90vh] overflow-y-auto !p-0">
                    <div class="px-6 pt-4">
                        <DialogTitle class="text-base font-bold">
                            {{ hourly.data?.date_label || 'Détail de la journée' }}
                        </DialogTitle>
                        <p class="text-xs text-gray-500">
                            Comparaison avec {{ hourly.data?.comparison_label || '' }}
                        </p>
                    </div>

                <!-- Totals de la journée -->
                <div v-if="hourly.data?.totals" class="border-y border-gray-200 bg-gray-50 px-6 py-2 mb-0">
                    <div class="grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-6">
                        <div>
                            <div class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Appels</div>
                            <div class="text-base font-bold text-gray-900 mt-0.5">{{ formatNumber(hourly.data.totals.calls) }}</div>
                            <div v-if="hourly.data.totals.prev_calls !== null" class="text-[11px] text-gray-500">
                                {{ formatNumber(hourly.data.totals.prev_calls) }}
                                <span v-if="hourly.data.totals.calls_var !== null" :class="hourly.data.totals.calls_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                    ({{ hourly.data.totals.calls_var >= 0 ? '+' : '' }}{{ hourly.data.totals.calls_var }}%)
                                </span>
                            </div>
                        </div>
                        <div>
                            <div class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Durée totale</div>
                            <div class="text-base font-bold text-gray-900 mt-0.5">{{ formatDurationTotal(hourly.data.totals.total_duration) }}</div>
                            <div v-if="hourly.data.totals.prev_total_duration !== null" class="text-[11px] text-gray-500">
                                {{ formatDurationTotal(hourly.data.totals.prev_total_duration) }}
                                <span v-if="hourly.data.totals.total_duration_var !== null" :class="hourly.data.totals.total_duration_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                    ({{ hourly.data.totals.total_duration_var >= 0 ? '+' : '' }}{{ hourly.data.totals.total_duration_var }}%)
                                </span>
                            </div>
                        </div>
                        <div>
                            <div class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Durée moy.</div>
                            <div class="text-base font-bold text-gray-900 mt-0.5">{{ formatDuration(hourly.data.totals.avg_duration) }}</div>
                            <div v-if="hourly.data.totals.prev_avg_duration !== null" class="text-[11px] text-gray-500">
                                {{ formatDuration(hourly.data.totals.prev_avg_duration) }}
                                <span v-if="hourly.data.totals.avg_duration_var !== null" :class="hourly.data.totals.avg_duration_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                    ({{ hourly.data.totals.avg_duration_var >= 0 ? '+' : '' }}{{ hourly.data.totals.avg_duration_var }}%)
                                </span>
                            </div>
                        </div>
                        <div>
                            <div class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">CA</div>
                            <div class="text-base font-bold text-gray-900 mt-0.5">{{ formatCurrency(hourly.data.totals.ca) }} €</div>
                            <div v-if="hourly.data.totals.prev_ca !== null" class="text-[11px] text-gray-500">
                                {{ formatCurrency(hourly.data.totals.prev_ca) }} €
                                <span v-if="hourly.data.totals.ca_var !== null" :class="hourly.data.totals.ca_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                    ({{ hourly.data.totals.ca_var >= 0 ? '+' : '' }}{{ hourly.data.totals.ca_var }}%)
                                </span>
                            </div>
                        </div>
                        <div>
                            <div class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Reverse</div>
                            <div class="text-base font-bold text-gray-900 mt-0.5">{{ formatCurrency(hourly.data.totals.reverse) }} €</div>
                            <div v-if="hourly.data.totals.prev_reverse !== null" class="text-[11px] text-gray-500">
                                {{ formatCurrency(hourly.data.totals.prev_reverse) }} €
                                <span v-if="hourly.data.totals.reverse_var !== null" :class="hourly.data.totals.reverse_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                    ({{ hourly.data.totals.reverse_var >= 0 ? '+' : '' }}{{ hourly.data.totals.reverse_var }}%)
                                </span>
                            </div>
                        </div>
                        <div>
                            <div class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Bénéfice</div>
                            <div class="text-base font-bold text-gray-900 mt-0.5">{{ formatCurrency(hourly.data.totals.benefice) }} €</div>
                            <div v-if="hourly.data.totals.prev_benefice !== null" class="text-[11px] text-gray-500">
                                {{ formatCurrency(hourly.data.totals.prev_benefice) }} €
                                <span v-if="hourly.data.totals.benefice_var !== null" :class="hourly.data.totals.benefice_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                    ({{ hourly.data.totals.benefice_var >= 0 ? '+' : '' }}{{ hourly.data.totals.benefice_var }}%)
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Table heure par heure -->
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 border-t border-gray-200">
                            <tr>
                                <th class="whitespace-nowrap px-6 py-1.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">Heure</th>
                                <th class="whitespace-nowrap px-3 py-1.5 text-right text-xs font-semibold uppercase tracking-wide text-gray-600">Appels</th>
                                <th class="whitespace-nowrap px-3 py-1.5 text-right text-xs font-semibold uppercase tracking-wide text-gray-600">Durée totale</th>
                                <th class="whitespace-nowrap px-3 py-1.5 text-right text-xs font-semibold uppercase tracking-wide text-gray-600">Durée moy.</th>
                                <th class="whitespace-nowrap px-3 py-1.5 text-right text-xs font-semibold uppercase tracking-wide text-gray-600">CA (€)</th>
                                <th class="whitespace-nowrap px-3 py-1.5 text-right text-xs font-semibold uppercase tracking-wide text-gray-600">Reverse (€)</th>
                                <th class="whitespace-nowrap px-6 py-1.5 text-right text-xs font-semibold uppercase tracking-wide text-gray-600">Bénéfice (€)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- Loading -->
                            <template v-if="hourly.loading">
                                <tr v-for="n in 12" :key="n" class="border-b border-gray-50">
                                    <td v-for="col in 7" :key="col" class="px-4 py-1">
                                        <div class="h-3 animate-pulse rounded bg-gray-100" style="width: 65%" />
                                    </td>
                                </tr>
                            </template>

                            <!-- Lignes horaires -->
                            <template v-else-if="hourly.data?.items && hourly.data.items.length > 0">
                                <tr
                                    v-for="(row, i) in hourly.data.items"
                                    :key="i"
                                    :class="[
                                        'border-b border-gray-50 transition-colors',
                                        isToday(hourly.data.date) && isCurrentHour(row.hour, hourly.data.current_hour)
                                            ? 'bg-blue-50 hover:bg-blue-100'
                                            : isToday(hourly.data.date) && isFutureHour(row.hour, hourly.data.current_hour)
                                            ? 'bg-gray-50 opacity-50'
                                            : 'hover:bg-gray-100/80'
                                    ]"
                                >
                                    <td class="px-6 py-1 text-sm font-semibold" :class="isToday(hourly.data.date) && isCurrentHour(row.hour, hourly.data.current_hour) ? 'text-blue-900' : 'text-gray-900'">
                                        {{ row.hour }}
                                    </td>
                                    <td class="px-3 py-1 text-right text-sm">
                                        <div class="text-gray-900">{{ formatNumber(row.calls) }}</div>
                                        <div v-if="row.prev_calls !== null" class="text-xs text-gray-500">
                                            {{ formatNumber(row.prev_calls) }}
                                            <span v-if="row.calls_var !== null && !(isToday(hourly.data.date) && isFutureHour(row.hour, hourly.data.current_hour))" :class="row.calls_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ row.calls_var >= 0 ? '+' : '' }}{{ row.calls_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-1 text-right text-sm">
                                        <div class="text-gray-900">{{ formatDurationTotal(row.total_duration) }}</div>
                                        <div v-if="row.prev_total_duration !== null" class="text-xs text-gray-500">
                                            {{ formatDurationTotal(row.prev_total_duration) }}
                                            <span v-if="row.total_duration_var !== null && !(isToday(hourly.data.date) && isFutureHour(row.hour, hourly.data.current_hour))" :class="row.total_duration_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ row.total_duration_var >= 0 ? '+' : '' }}{{ row.total_duration_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-1 text-right text-sm">
                                        <div class="text-gray-900">{{ formatDuration(row.avg_duration) }}</div>
                                        <div v-if="row.prev_avg_duration !== null" class="text-xs text-gray-500">
                                            {{ formatDuration(row.prev_avg_duration) }}
                                            <span v-if="row.avg_duration_var !== null && !(isToday(hourly.data.date) && isFutureHour(row.hour, hourly.data.current_hour))" :class="row.avg_duration_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ row.avg_duration_var >= 0 ? '+' : '' }}{{ row.avg_duration_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-1 text-right text-sm">
                                        <div class="text-gray-900">{{ formatCurrency(row.ca) }} €</div>
                                        <div v-if="row.prev_ca !== null" class="text-xs text-gray-500">
                                            {{ formatCurrency(row.prev_ca) }} €
                                            <span v-if="row.ca_var !== null && !(isToday(hourly.data.date) && isFutureHour(row.hour, hourly.data.current_hour))" :class="row.ca_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ row.ca_var >= 0 ? '+' : '' }}{{ row.ca_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-1 text-right text-sm">
                                        <div class="text-gray-900">{{ formatCurrency(row.reverse) }} €</div>
                                        <div v-if="row.prev_reverse !== null" class="text-xs text-gray-500">
                                            {{ formatCurrency(row.prev_reverse) }} €
                                            <span v-if="row.reverse_var !== null && !(isToday(hourly.data.date) && isFutureHour(row.hour, hourly.data.current_hour))" :class="row.reverse_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ row.reverse_var >= 0 ? '+' : '' }}{{ row.reverse_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-1 text-right text-sm">
                                        <div class="font-bold text-gray-900">{{ formatCurrency(row.benefice) }} €</div>
                                        <div v-if="row.prev_benefice !== null" class="text-xs text-gray-500">
                                            {{ formatCurrency(row.prev_benefice) }} €
                                            <span v-if="row.benefice_var !== null && !(isToday(hourly.data.date) && isFutureHour(row.hour, hourly.data.current_hour))" :class="row.benefice_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ row.benefice_var >= 0 ? '+' : '' }}{{ row.benefice_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                </DialogContent>
            </Dialog>

            <!-- Treemap des marques (après le tableau) -->
            <BrandTreemap
                :brands="brandDistribution.data?.brands || []"
                :total-count="brandDistribution.data?.total_count || 0"
                :loading="brandDistribution.loading"
            />

            <!-- Tableau par company (mois complet) -->
            <section>
                <h2 class="mb-2 text-sm font-semibold text-gray-900">Par company</h2>
                    <div class="rounded-lg border border-gray-200 bg-white overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-gray-200">
                                    <th
                                        v-for="col in companyColumns"
                                        :key="col.key"
                                        class="whitespace-nowrap px-3 py-1.5 text-xs font-medium uppercase tracking-wide text-gray-400"
                                        :class="[col.headerClass || 'text-left', col.sortable && 'cursor-pointer select-none hover:text-gray-700']"
                                        @click="col.sortable && toggleCompanySort(col.key)"
                                    >
                                        {{ col.label }}
                                        <template v-if="col.sortable">
                                            <span v-if="companySortKey === col.key && companySortDir === 'asc'">↑</span>
                                            <span v-else-if="companySortKey === col.key && companySortDir === 'desc'">↓</span>
                                            <span v-else class="opacity-20">⇅</span>
                                        </template>
                                    </th>
                                </tr>
                            </thead>

                            <tbody>
                                <!-- Total -->
                                <tr v-if="companyBreakdown.data?.totals" class="border-t border-b border-gray-200 bg-gray-50">
                                    <td class="px-3 py-2 text-left font-bold text-gray-900">Total</td>
                                    <td class="px-3 py-2 text-right text-sm">
                                        <div class="text-gray-900 font-semibold">{{ formatNumber(companyBreakdown.data.totals.calls) }}</div>
                                        <div v-if="companyBreakdown.data.totals.prev_calls !== null" class="text-xs text-gray-500">
                                            {{ formatNumber(companyBreakdown.data.totals.prev_calls) }}
                                            <span v-if="companyBreakdown.data.totals.calls_var !== null" :class="companyBreakdown.data.totals.calls_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ companyBreakdown.data.totals.calls_var >= 0 ? '+' : '' }}{{ companyBreakdown.data.totals.calls_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-right text-sm">
                                        <div class="text-gray-900 font-semibold">{{ formatDurationTotal(companyBreakdown.data.totals.total_duration) }}</div>
                                        <div v-if="companyBreakdown.data.totals.prev_total_duration !== null" class="text-xs text-gray-500">
                                            {{ formatDurationTotal(companyBreakdown.data.totals.prev_total_duration) }}
                                            <span v-if="companyBreakdown.data.totals.total_duration_var !== null" :class="companyBreakdown.data.totals.total_duration_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ companyBreakdown.data.totals.total_duration_var >= 0 ? '+' : '' }}{{ companyBreakdown.data.totals.total_duration_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-right text-sm">
                                        <div class="text-gray-900 font-semibold">{{ formatDuration(companyBreakdown.data.totals.avg_duration) }}</div>
                                        <div v-if="companyBreakdown.data.totals.prev_avg_duration !== null" class="text-xs text-gray-500">
                                            {{ formatDuration(companyBreakdown.data.totals.prev_avg_duration) }}
                                            <span v-if="companyBreakdown.data.totals.avg_duration_var !== null" :class="companyBreakdown.data.totals.avg_duration_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ companyBreakdown.data.totals.avg_duration_var >= 0 ? '+' : '' }}{{ companyBreakdown.data.totals.avg_duration_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-right text-sm">
                                        <div class="text-gray-900 font-semibold">{{ formatCurrency(companyBreakdown.data.totals.ca) }} €</div>
                                        <div v-if="companyBreakdown.data.totals.prev_ca !== null" class="text-xs text-gray-500">
                                            {{ formatCurrency(companyBreakdown.data.totals.prev_ca) }} €
                                            <span v-if="companyBreakdown.data.totals.ca_var !== null" :class="companyBreakdown.data.totals.ca_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ companyBreakdown.data.totals.ca_var >= 0 ? '+' : '' }}{{ companyBreakdown.data.totals.ca_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-right text-sm">
                                        <div class="text-gray-900 font-semibold">{{ formatCurrency(companyBreakdown.data.totals.reverse) }} €</div>
                                        <div v-if="companyBreakdown.data.totals.prev_reverse !== null" class="text-xs text-gray-500">
                                            {{ formatCurrency(companyBreakdown.data.totals.prev_reverse) }} €
                                            <span v-if="companyBreakdown.data.totals.reverse_var !== null" :class="companyBreakdown.data.totals.reverse_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ companyBreakdown.data.totals.reverse_var >= 0 ? '+' : '' }}{{ companyBreakdown.data.totals.reverse_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-right text-sm">
                                        <div class="text-gray-900 font-bold">{{ formatCurrency(companyBreakdown.data.totals.benefice) }} €</div>
                                        <div v-if="companyBreakdown.data.totals.prev_benefice !== null" class="text-xs text-gray-500">
                                            {{ formatCurrency(companyBreakdown.data.totals.prev_benefice) }} €
                                            <span v-if="companyBreakdown.data.totals.benefice_var !== null" :class="companyBreakdown.data.totals.benefice_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                ({{ companyBreakdown.data.totals.benefice_var >= 0 ? '+' : '' }}{{ companyBreakdown.data.totals.benefice_var }}%)
                                            </span>
                                        </div>
                                    </td>
                                </tr>

                                <!-- Skeleton loading -->
                                <template v-if="companyBreakdown.loading">
                                    <tr v-for="n in 6" :key="n" class="border-b border-gray-50">
                                        <td v-for="col in companyColumns" :key="col.key" class="px-3 py-2">
                                            <div class="h-4 animate-pulse rounded bg-gray-50" style="width: 65%" />
                                        </td>
                                    </tr>
                                </template>

                                <!-- Lignes -->
                                <template v-else-if="sortedCompanyRows.length > 0">
                                    <tr
                                        v-for="row in sortedCompanyRows"
                                        :key="row.company_id"
                                        class="border-b border-gray-50 transition-colors hover:bg-gray-100/80"
                                    >
                                        <td class="px-3 py-1.5 text-sm">
                                            <div class="flex items-center gap-2">
                                                <span
                                                    v-if="row.company_color"
                                                    class="inline-block h-2.5 w-2.5 rounded-full shrink-0"
                                                    :style="{ backgroundColor: row.company_color }"
                                                />
                                                <span class="font-medium text-gray-900">{{ row.company_name }}</span>
                                            </div>
                                        </td>
                                        <td class="px-3 py-1.5 text-right text-sm">
                                            <div class="text-gray-900">{{ formatNumber(row.calls) }}</div>
                                            <div v-if="row.prev_calls !== null" class="text-xs text-gray-500">
                                                {{ formatNumber(row.prev_calls) }}
                                                <span v-if="row.calls_var !== null" :class="row.calls_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                    ({{ row.calls_var >= 0 ? '+' : '' }}{{ row.calls_var }}%)
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-3 py-1.5 text-right text-sm">
                                            <div class="text-gray-900">{{ formatDurationTotal(row.total_duration) }}</div>
                                            <div v-if="row.prev_total_duration !== null" class="text-xs text-gray-500">
                                                {{ formatDurationTotal(row.prev_total_duration) }}
                                                <span v-if="row.total_duration_var !== null" :class="row.total_duration_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                    ({{ row.total_duration_var >= 0 ? '+' : '' }}{{ row.total_duration_var }}%)
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-3 py-1.5 text-right text-sm">
                                            <div class="text-gray-900">{{ formatDuration(row.avg_duration) }}</div>
                                            <div v-if="row.prev_avg_duration !== null" class="text-xs text-gray-500">
                                                {{ formatDuration(row.prev_avg_duration) }}
                                                <span v-if="row.avg_duration_var !== null" :class="row.avg_duration_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                    ({{ row.avg_duration_var >= 0 ? '+' : '' }}{{ row.avg_duration_var }}%)
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-3 py-1.5 text-right text-sm">
                                            <div class="text-gray-900">{{ formatCurrency(row.ca) }} €</div>
                                            <div v-if="row.prev_ca !== null" class="text-xs text-gray-500">
                                                {{ formatCurrency(row.prev_ca) }} €
                                                <span v-if="row.ca_var !== null" :class="row.ca_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                    ({{ row.ca_var >= 0 ? '+' : '' }}{{ row.ca_var }}%)
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-3 py-1.5 text-right text-sm">
                                            <div class="text-gray-900">{{ formatCurrency(row.reverse) }} €</div>
                                            <div v-if="row.prev_reverse !== null" class="text-xs text-gray-500">
                                                {{ formatCurrency(row.prev_reverse) }} €
                                                <span v-if="row.reverse_var !== null" :class="row.reverse_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                    ({{ row.reverse_var >= 0 ? '+' : '' }}{{ row.reverse_var }}%)
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-3 py-1.5 text-right text-sm">
                                            <div class="font-bold text-gray-900">{{ formatCurrency(row.benefice) }} €</div>
                                            <div v-if="row.prev_benefice !== null" class="text-xs text-gray-500">
                                                {{ formatCurrency(row.prev_benefice) }} €
                                                <span v-if="row.benefice_var !== null" :class="row.benefice_var >= 0 ? 'text-green-600' : 'text-red-600'">
                                                    ({{ row.benefice_var >= 0 ? '+' : '' }}{{ row.benefice_var }}%)
                                                </span>
                                            </div>
                                        </td>
                                    </tr>
                                </template>

                                <!-- Vide -->
                                <template v-else>
                                    <tr>
                                        <td :colspan="companyColumns.length" class="px-3 py-8 text-center text-sm text-gray-300">
                                            Aucune donnée
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
