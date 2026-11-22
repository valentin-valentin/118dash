<script setup>
import { computed, ref, watch } from 'vue'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip'

/**
 * Affichages des numéros par source (dashboard complet, sous le tableau jour par jour) : mois choisi et filtre Sources,
 * comparés au mois précédent à jour égal. Même présentation que le tableau jour par jour.
 *   Mode : d'où viennent la plupart des demandes de la source (navigateur du visiteur, serveur du site avec l'IP du
 *   visiteur, serveur du site) ; visiteurs : IP différentes, seulement quand l'IP est celle du visiteur ; robots (moteurs de
 *   recherche, contrôle des annonces, robots d'IA) : comptés à part, hors des affichages, et vus seulement quand le
 *   navigateur demande lui-même (« - » pour une source qui demande depuis son serveur).
 *   Clic sur une source : fenêtre avec ses chiffres jour par jour sur le mois, chaque jour comparé à J-7.
 */
const props = defineProps({
    data: { type: Object, default: null },
    loading: { type: Boolean, default: false },
    // Mois choisi (AAAA-MM), pour les jours d'une source
    month: { type: String, default: '' },
})

const MODES = {
    browser: { label: 'Navigateur', class: 'bg-blue-100 text-blue-700' },
    server_ip: { label: 'Serveur + IP visiteur', class: 'bg-gray-100 text-gray-700' },
    server: { label: 'Serveur', class: 'bg-gray-100 text-gray-700' },
}
// (intitulés courts : le tableau tient dans la largeur du dashboard complet, à côté du menu)
const COLUMNS = ['Source', 'Mode', 'Affichages', 'Visiteurs', 'Robots', 'Appels', 'Appels / 100 aff.', 'Service fermé', 'Sans numéro']
// Définitions, dans l'infobulle de l'en-tête (intitulé souligné en pointillé, comme « Qualité audio »)
const HINTS = {
    Mode: "D'où viennent la plupart des demandes : navigateur du visiteur, serveur du site avec l'IP du visiteur, ou serveur du site.",
    Affichages: "Demandes de numéro d'un site servies par un numéro.",
    Visiteurs: "Adresses IP différentes, quand l'IP est celle du visiteur.",
    Robots: "Moteurs de recherche, contrôle des annonces Google, robots d'IA : comptés à part. Vus seulement quand la source demande depuis le navigateur du visiteur.",
    Appels: 'Appels de 10 s et plus.',
    'Appels / 100 aff.': 'Appels de 10 s et plus pour 100 affichages service ouvert.',
    'Service fermé': "Affichages hors des horaires d'ouverture.",
    'Sans numéro': 'Demandes sans numéro libre.',
}

const formatNumber = (v) => (v == null ? '-' : new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(v).replace(/,/g, ' '))
const formatRate = (v) => (v == null ? '-' : String(v).replace('.', ','))
const share = (n, of) => (n != null && of ? `${(Math.round((n / of) * 1000) / 10).toString().replace('.', ',')} %` : null)
const perVisitor = (r) => (r.visitors ? `${formatRate(Math.round((r.visitor_displays / r.visitors) * 10) / 10)} affichage${r.visitor_displays / r.visitors >= 2 ? 's' : ''} par visiteur` : null)
const variationClass = (v) => (v >= 0 ? 'text-green-600' : 'text-red-600')

// ─── Une source jour par jour ─────────────────────────────────────────────────
const DAY_COLUMNS = ['Date', 'Affichages', 'Visiteurs', 'Robots', 'Appels', 'Appels / 100 aff.', 'Service fermé', 'Sans numéro']
const openId = ref(null)
const lastOpenedId = ref(null)
const days = ref(null)
const daysError = ref(null)
const open = computed({
    get: () => openId.value !== null,
    set: (value) => !value && (openId.value = null),
})
const openRow = computed(() => (props.data?.rows ?? []).find((r) => r.source_id === openId.value) ?? null)
function openSource(row) {
    lastOpenedId.value = row.source_id
    openId.value = row.source_id
}
// Réponses dans le désordre (sources ouvertes vite l'une après l'autre) : seule la dernière est affichée
let lastRequest = 0
watch([openId, () => props.month], async ([id]) => {
    const request = ++lastRequest
    days.value = null
    daysError.value = null
    if (id === null) return
    try {
        const res = await fetch(`/data/overview/sources/${id}/daily?${new URLSearchParams({ month: props.month || '' })}`, { headers: { Accept: 'application/json' } })
        if (!res.ok) throw new Error(`Erreur HTTP ${res.status}`)
        const json = await res.json()
        if (request === lastRequest) days.value = json
    } catch (e) {
        if (request === lastRequest) daysError.value = e.message
    }
})
const monthLabel = computed(() => {
    if (!props.month) return ''
    const [y, m] = props.month.split('-').map(Number)
    const label = new Date(y, m - 1, 1).toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' })
    return label.charAt(0).toUpperCase() + label.slice(1)
})
</script>

<template>
    <section>
        <h2 class="mb-2 text-sm font-semibold text-gray-900">Affichages des numéros, par source</h2>
        <div class="overflow-hidden rounded-lg border border-gray-200 bg-white">
            <div class="overflow-x-auto">
                <table class="w-full text-sm whitespace-nowrap">
                    <thead>
                        <tr class="border-b border-gray-200">
                            <th
                                v-for="(label, i) in COLUMNS"
                                :key="label"
                                class="px-1.5 py-1.5 text-xs font-medium tracking-wide text-gray-400 uppercase"
                                :class="i < 2 ? 'text-left' : 'text-right'"
                            >
                                <Tooltip v-if="HINTS[label]">
                                    <TooltipTrigger as-child>
                                        <span class="cursor-help underline decoration-dotted underline-offset-2">{{ label }}</span>
                                    </TooltipTrigger>
                                    <TooltipContent class="max-w-xs text-left tracking-normal normal-case">{{ HINTS[label] }}</TooltipContent>
                                </Tooltip>
                                <template v-else>{{ label }}</template>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="data?.rows?.length" class="border-y border-gray-200 bg-gray-50">
                            <td class="px-1.5 py-2 text-left font-bold text-gray-900">Total</td>
                            <td class="px-1.5 py-2" />
                            <td class="px-1.5 py-2 text-right">
                                <div class="font-semibold text-gray-900">{{ formatNumber(data.total.displays) }}</div>
                                <div v-if="data.total.prev_displays != null" class="text-xs text-gray-500">
                                    {{ formatNumber(data.total.prev_displays) }}
                                    <span v-if="data.total.displays_var != null" :class="variationClass(data.total.displays_var)">({{ data.total.displays_var >= 0 ? '+' : '' }}{{ data.total.displays_var }}%)</span>
                                </div>
                            </td>
                            <td class="px-1.5 py-2 text-right text-gray-900">-</td>
                            <td class="px-1.5 py-2 text-right font-semibold text-gray-900">{{ formatNumber(data.total.robots) }}</td>
                            <td class="px-1.5 py-2 text-right">
                                <div class="font-semibold text-gray-900">{{ formatNumber(data.total.calls) }}</div>
                                <div class="text-xs text-gray-500">
                                    {{ formatNumber(data.total.prev_calls) }}
                                    <span v-if="data.total.calls_var != null" :class="variationClass(data.total.calls_var)">({{ data.total.calls_var >= 0 ? '+' : '' }}{{ data.total.calls_var }}%)</span>
                                </div>
                            </td>
                            <td class="px-1.5 py-2 text-right font-semibold text-gray-900">{{ formatRate(data.total.calls_per_100) }}</td>
                            <td class="px-1.5 py-2 text-right">
                                <div class="font-semibold text-gray-900">{{ formatNumber(data.total.displays_closed) }}</div>
                                <div v-if="share(data.total.displays_closed, data.total.displays)" class="text-xs text-gray-500">{{ share(data.total.displays_closed, data.total.displays) }} des affichages</div>
                            </td>
                            <td class="px-1.5 py-2 text-right">
                                <div class="font-semibold text-gray-900">{{ formatNumber(data.total.no_number) }}</div>
                                <div v-if="share(data.total.no_number, data.total.requests)" class="text-xs text-gray-500">{{ share(data.total.no_number, data.total.requests) }} des demandes</div>
                            </td>
                        </tr>

                        <template v-if="loading && !data">
                            <tr v-for="n in 4" :key="n" class="border-b border-gray-50">
                                <td v-for="c in COLUMNS" :key="c" class="px-1.5 py-2"><div class="h-4 w-2/3 animate-pulse rounded bg-gray-50" /></td>
                            </tr>
                        </template>

                        <tr
                            v-for="row in data?.rows || []"
                            :key="row.source_id"
                            class="cursor-pointer border-b border-gray-50 hover:bg-gray-100/80"
                            :class="row.source_id === lastOpenedId && 'bg-gray-50 shadow-[inset_2px_0_0_var(--color-gray-900)]'"
                            @click="openSource(row)"
                        >
                            <td class="px-1.5 py-1.5 font-medium text-gray-900">{{ row.name }}</td>
                            <td class="px-1.5 py-1.5">
                                <span v-if="row.mode" class="inline-flex rounded-full px-2 py-1 text-xs font-medium" :class="MODES[row.mode].class">{{ MODES[row.mode].label }}</span>
                                <span v-else class="text-gray-900">-</span>
                            </td>
                            <td class="px-1.5 py-1.5 text-right">
                                <div class="text-gray-900">{{ formatNumber(row.displays) }}</div>
                                <div v-if="row.prev_displays != null" class="text-xs text-gray-500">
                                    {{ formatNumber(row.prev_displays) }}
                                    <span v-if="row.displays_var != null" :class="variationClass(row.displays_var)">({{ row.displays_var >= 0 ? '+' : '' }}{{ row.displays_var }}%)</span>
                                </div>
                            </td>
                            <td class="px-1.5 py-1.5 text-right">
                                <div class="text-gray-900">{{ formatNumber(row.visitors) }}</div>
                                <div v-if="perVisitor(row)" class="text-xs text-gray-500">{{ perVisitor(row) }}</div>
                            </td>
                            <td class="px-1.5 py-1.5 text-right">
                                <div class="text-gray-900">{{ formatNumber(row.robots) }}</div>
                                <div v-if="row.robots && share(row.robots, row.robots + row.displays)" class="text-xs text-gray-500">{{ share(row.robots, row.robots + row.displays) }}</div>
                            </td>
                            <td class="px-1.5 py-1.5 text-right">
                                <div class="text-gray-900">{{ formatNumber(row.calls) }}</div>
                                <div class="text-xs text-gray-500">
                                    {{ formatNumber(row.prev_calls) }}
                                    <span v-if="row.calls_var != null" :class="variationClass(row.calls_var)">({{ row.calls_var >= 0 ? '+' : '' }}{{ row.calls_var }}%)</span>
                                </div>
                            </td>
                            <td class="px-1.5 py-1.5 text-right text-gray-900">{{ formatRate(row.calls_per_100) }}</td>
                            <td class="px-1.5 py-1.5 text-right">
                                <div class="text-gray-900">{{ formatNumber(row.displays_closed) }}</div>
                                <div v-if="share(row.displays_closed, row.displays)" class="text-xs text-gray-500">{{ share(row.displays_closed, row.displays) }}</div>
                            </td>
                            <td class="px-1.5 py-1.5 text-right">
                                <div class="text-gray-900">{{ formatNumber(row.no_number) }}</div>
                                <div v-if="share(row.no_number, row.requests)" class="text-xs text-gray-500">{{ share(row.no_number, row.requests) }}</div>
                            </td>
                        </tr>

                        <tr v-if="!loading && !data?.rows?.length">
                            <td :colspan="COLUMNS.length" class="px-1.5 py-8 text-center text-sm text-gray-300">Aucune donnée</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Une source jour par jour : mêmes colonnes que sa ligne (sans le mode), chaque jour comparé à J-7 -->
        <Dialog v-model:open="open">
            <DialogContent class="max-h-[calc(100vh-6rem)] overflow-y-auto sm:max-w-5xl">
                <DialogHeader>
                    <DialogTitle>{{ openRow?.name ?? days?.source?.name ?? 'Source' }}</DialogTitle>
                    <DialogDescription>Jour par jour, {{ monthLabel }}</DialogDescription>
                </DialogHeader>

                <p v-if="daysError" class="rounded-md bg-red-50 p-3 text-sm text-red-700">Chargement impossible : {{ daysError }}</p>
                <div v-else class="overflow-hidden rounded-lg border border-gray-200 bg-white">
                    <table class="w-full text-sm whitespace-nowrap">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th
                                    v-for="(label, i) in DAY_COLUMNS"
                                    :key="label"
                                    class="px-1.5 py-1.5 text-xs font-medium tracking-wide text-gray-400 uppercase"
                                    :class="i ? 'text-right' : 'text-left'"
                                >
                                    <Tooltip v-if="HINTS[label]">
                                        <TooltipTrigger as-child>
                                            <span class="cursor-help underline decoration-dotted underline-offset-2">{{ label }}</span>
                                        </TooltipTrigger>
                                        <TooltipContent class="max-w-xs text-left tracking-normal normal-case">{{ HINTS[label] }}</TooltipContent>
                                    </Tooltip>
                                    <template v-else>{{ label }}</template>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-if="!days">
                                <tr v-for="n in 6" :key="n" class="border-b border-gray-50">
                                    <td v-for="c in DAY_COLUMNS" :key="c" class="px-1.5 py-2"><div class="h-4 w-2/3 animate-pulse rounded bg-gray-50" /></td>
                                </tr>
                            </template>
                            <tr v-for="d in days?.items || []" :key="d.date" class="border-b border-gray-50 hover:bg-gray-100/80">
                                <td class="px-1.5 py-1.5">
                                    <div class="font-medium text-gray-900">{{ d.date_label }}</div>
                                    <div class="text-xs text-gray-500">{{ d.comparison_label }}</div>
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    <div class="text-gray-900">{{ formatNumber(d.displays) }}</div>
                                    <div v-if="d.prev_displays != null" class="text-xs text-gray-500">
                                        {{ formatNumber(d.prev_displays) }}
                                        <span v-if="d.displays_var != null" :class="variationClass(d.displays_var)">({{ d.displays_var >= 0 ? '+' : '' }}{{ d.displays_var }}%)</span>
                                    </div>
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    <div class="text-gray-900">{{ formatNumber(d.visitors) }}</div>
                                    <div v-if="perVisitor(d)" class="text-xs text-gray-500">{{ perVisitor(d) }}</div>
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    <div class="text-gray-900">{{ formatNumber(d.robots) }}</div>
                                    <div v-if="d.robots && share(d.robots, d.robots + d.displays)" class="text-xs text-gray-500">{{ share(d.robots, d.robots + d.displays) }}</div>
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    <div class="text-gray-900">{{ formatNumber(d.calls) }}</div>
                                    <div class="text-xs text-gray-500">
                                        {{ formatNumber(d.prev_calls) }}
                                        <span v-if="d.calls_var != null" :class="variationClass(d.calls_var)">({{ d.calls_var >= 0 ? '+' : '' }}{{ d.calls_var }}%)</span>
                                    </div>
                                </td>
                                <td class="px-1.5 py-1.5 text-right text-gray-900">{{ formatRate(d.calls_per_100) }}</td>
                                <td class="px-1.5 py-1.5 text-right">
                                    <div class="text-gray-900">{{ formatNumber(d.displays_closed) }}</div>
                                    <div v-if="share(d.displays_closed, d.displays)" class="text-xs text-gray-500">{{ share(d.displays_closed, d.displays) }}</div>
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    <div class="text-gray-900">{{ formatNumber(d.no_number) }}</div>
                                    <div v-if="share(d.no_number, d.requests)" class="text-xs text-gray-500">{{ share(d.no_number, d.requests) }}</div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </DialogContent>
        </Dialog>
    </section>
</template>
