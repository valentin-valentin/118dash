<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import VueApexCharts from 'vue3-apexcharts'
import { isDark } from '@/composables/useTheme'

/**
 * Courbes d'un seul indicateur (un seul axe), une courbe par série (page Performance CC et son rapport).
 * Axes, grille, légende et infobulle prennent les couleurs du thème (clair ou sombre), relues à chaque changement de thème ;
 * le rapport PDF (feuilles blanches) demande `paper` : couleurs du thème clair, quel que soit le thème de l'écran.
 *
 * @prop {Array}    categories  Libellés de l'axe X
 * @prop {Array}    titles      Titres de l'infobulle (libellé complet de chaque point), facultatif
 * @prop {Array}    series      [{ name, color, data: [number|null], dashed? }]
 *                              dashed : série de comparaison (période précédente), en pointillés plus pâles
 * @prop {Function} format      Formate une valeur (axe + infobulle)
 * @prop {Number}   height
 * @prop {Boolean}  legend      Légende Apex (désactivée quand la légende est faite à côté en HTML)
 * @prop {String}   fontFamily  Police des axes (par défaut celle de la page)
 * @prop {Boolean}  dataLabels  Valeur affichée sur chaque point (séries pleines uniquement)
 * @prop {Number}   ticks       Nombre maximum de libellés sur l'axe X (moins pour un graphique étroit)
 * @prop {Boolean}  paper       Couleurs fixes du thème clair (rapport imprimé)
 */
const props = defineProps({
    categories: { type: Array, default: () => [] },
    titles: { type: Array, default: null },
    series: { type: Array, default: () => [] },
    format: { type: Function, default: (v) => v },
    height: { type: Number, default: 300 },
    legend: { type: Boolean, default: true },
    fontFamily: { type: String, default: 'inherit' },
    dataLabels: { type: Boolean, default: false },
    ticks: { type: Number, default: 12 },
    paper: { type: Boolean, default: false },
})

// Couleurs du thème (variables de theme.css), relues après chaque changement de thème
const PAPER = { tx2: '#4d535c', tx3: '#6a717b', line: '#edeff2', line2: '#e1e4e8', bg: '#ffffff' }
function themeColors() {
    if (props.paper) return PAPER
    const s = getComputedStyle(document.documentElement)
    const v = (k, d) => s.getPropertyValue(k).trim() || d
    return { tx2: v('--tx-2', PAPER.tx2), tx3: v('--tx-3', PAPER.tx3), line: v('--line', PAPER.line), line2: v('--line-2', PAPER.line2), bg: v('--bg', PAPER.bg) }
}
// Lu dès la création (pas au montage : un second rendu juste après le premier fait échouer Apex, « Element not found »)
const theme = ref(themeColors())
watch(isDark, async () => {
    await nextTick()
    const t = themeColors()
    if (JSON.stringify(t) !== JSON.stringify(theme.value)) theme.value = t
})

// ApexCharts perd les formateurs de l'axe lors d'une mise à jour : on recrée le graphique
const renderKey = ref(0)
watch(() => [props.categories, props.series, props.format, props.titles, theme.value], () => renderKey.value++)

const options = computed(() => ({
    chart: {
        type: 'line',
        toolbar: { show: false },
        zoom: { enabled: false },
        animations: { enabled: false },
        fontFamily: props.fontFamily,
        background: 'transparent',
        foreColor: theme.value.tx3,
    },
    theme: { mode: 'light' },
    // Même couleur que la série d'origine, en plus pâle, pour la comparaison
    colors: props.series.map((s) => (s.dashed ? `${s.color}80` : s.color)),
    stroke: {
        width: props.series.map((s) => (s.dashed ? 1.5 : 2)),
        dashArray: props.series.map((s) => (s.dashed ? 4 : 0)),
        curve: 'straight',
    },
    markers: {
        size: props.series.map((s) => (s.dashed || props.categories.length > 31 ? 0 : 3)),
        strokeWidth: 2,
        strokeColors: theme.value.bg,
        hover: { size: 5 },
    },
    dataLabels: {
        enabled: props.dataLabels,
        enabledOnSeries: props.series.map((s, i) => (s.dashed ? null : i)).filter((i) => i !== null),
        formatter: (v) => (v === null || v === undefined ? '' : props.format(v)),
        offsetY: -6,
        style: { fontSize: '8px', fontWeight: 500, colors: [theme.value.tx2] },
        background: { enabled: false },
    },
    grid: {
        borderColor: theme.value.line,
        strokeDashArray: 0,
        xaxis: { lines: { show: false } },
        padding: { left: 8, right: 8 },
    },
    xaxis: {
        categories: props.categories,
        tickAmount: Math.min(props.categories.length, props.ticks),
        labels: { rotate: 0, hideOverlappingLabels: true, style: { colors: theme.value.tx3, fontSize: '11px' } },
        axisBorder: { color: theme.value.line2 },
        axisTicks: { show: false },
        tooltip: { enabled: false },
    },
    // Un seul axe : chaque série s'y rattache (seriesName), seul le premier est affiché
    yaxis: (props.series.length ? props.series : [{}]).map((_, i) => ({
        seriesName: props.series[0]?.name,
        show: i === 0,
        min: 0,
        forceNiceScale: true,
        labels: {
            formatter: (v) => (v === null || v === undefined ? '' : props.format(v)),
            style: { colors: theme.value.tx3, fontSize: '11px' },
        },
    })),
    legend: {
        show: props.legend && props.series.length > 1,
        position: 'top',
        horizontalAlign: 'left',
        fontSize: '12px',
        labels: { colors: theme.value.tx2 },
        markers: { size: 5, shape: 'circle' },
        itemMargin: { horizontal: 10 },
    },
    tooltip: {
        shared: true,
        intersect: false,
        x: { formatter: (v, { dataPointIndex }) => props.titles?.[dataPointIndex] ?? v },
        y: { formatter: (v) => (v === null || v === undefined ? '—' : props.format(v)) },
    },
}))
</script>

<template>
    <div class="trend">
        <VueApexCharts :key="renderKey" type="line" :height="height" :options="options" :series="series" />
    </div>
</template>

<style scoped>
/* Infobulle d'Apex aux couleurs du thème (clair et sombre) */
.trend :deep(.apexcharts-tooltip.apexcharts-theme-light) { border: 0; border-radius: 8px; background: var(--bg); color: var(--tx); box-shadow: var(--shadow-pop); }
.trend :deep(.apexcharts-tooltip.apexcharts-theme-light .apexcharts-tooltip-title) { margin-bottom: 2px; border-bottom: 1px solid var(--line); background: var(--bg-sub); color: var(--tx); font-weight: 500; }
.trend :deep(.apexcharts-xaxistooltip), .trend :deep(.apexcharts-yaxistooltip) { border-color: var(--line-2); background: var(--bg); color: var(--tx); }
.trend :deep(.apexcharts-xaxistooltip-bottom::before) { border-bottom-color: var(--line-2); }
.trend :deep(.apexcharts-xaxistooltip-bottom::after) { border-bottom-color: var(--bg); }
.trend :deep(.apexcharts-tooltip-text-y-value) { font-variant-numeric: tabular-nums; }
</style>
