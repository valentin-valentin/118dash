<script setup>
/**
 * Affichages des numéros par source (dashboard, sous le tableau jour par jour) : mois choisi et filtre Sources,
 * comparés au mois précédent à jour égal. Même présentation que le tableau jour par jour.
 *   Mode : d'où viennent la plupart des demandes de la source (navigateur du visiteur, serveur du site avec l'IP du
 *   visiteur, serveur du site) ; visiteurs : IP différentes, seulement quand l'IP est celle du visiteur.
 */
defineProps({
    data: { type: Object, default: null },
    loading: { type: Boolean, default: false },
})

const MODES = {
    browser: { label: 'Navigateur', class: 'bg-blue-100 text-blue-700' },
    server_ip: { label: 'Serveur + IP visiteur', class: 'bg-gray-100 text-gray-700' },
    server: { label: 'Serveur', class: 'bg-gray-100 text-gray-700' },
}
const COLUMNS = ['Source', "Mode d'appel", 'Affichages', 'Visiteurs', 'Appels', 'Appels pour 100 affichages', 'Pendant la fermeture', 'Sans numéro']

const formatNumber = (v) => (v == null ? '-' : new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(v).replace(/,/g, ' '))
const formatRate = (v) => (v == null ? '-' : String(v).replace('.', ','))
const share = (n, of) => (n != null && of ? `${(Math.round((n / of) * 1000) / 10).toString().replace('.', ',')} %` : null)
const perVisitor = (r) => (r.visitors ? `${formatRate(Math.round((r.visitor_displays / r.visitors) * 10) / 10)} affichage${r.visitor_displays / r.visitors >= 2 ? 's' : ''} par visiteur` : null)
const variationClass = (v) => (v >= 0 ? 'text-green-600' : 'text-red-600')
</script>

<template>
    <section>
        <h2 class="mb-1 text-sm font-semibold text-gray-900">Affichages des numéros, par source</h2>
        <p class="mb-2 text-sm text-gray-500">
            Un affichage : une demande de numéro d'un site, servie par un numéro. Mois et sources choisis, comparés au mois précédent à jour égal. Visiteurs : adresses IP
            différentes, quand l'IP est celle du visiteur.
        </p>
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
                                {{ label }}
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

                        <tr v-for="row in data?.rows || []" :key="row.source_id" class="border-b border-gray-50 hover:bg-gray-100/80">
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
    </section>
</template>
