<script setup>
import { computed } from 'vue'
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'

/**
 * Pages d'une liste paginée côté serveur : « 1–50 sur 2 426 » (avec total et perPage, le texte du pied de ListTable) ou
 * « Page 2 sur 6 », et les flèches page précédente / suivante.
 * v-model : numéro de page (à partir de 1) ; last : dernière page ; total, perPage (facultatifs) : lignes en tout, par page.
 * Rien n'est affiché s'il n'y a qu'une page.
 */
const page = defineModel({ type: Number, required: true })
const props = defineProps({
    last: { type: Number, required: true },
    total: { type: Number, default: null },
    perPage: { type: Number, default: null },
})
const nf = (n) => Number(n).toLocaleString('fr-FR')
const label = computed(() => {
    if (props.total == null || !props.perPage) return `Page ${nf(page.value)} sur ${nf(props.last)}`
    const from = (page.value - 1) * props.perPage + 1
    return `${nf(from)}–${nf(Math.min(props.total, page.value * props.perPage))} sur ${nf(props.total)}`
})
</script>

<template>
    <nav v-if="last > 1" class="pager" aria-label="Pages">
        <span class="pg-l">{{ label }}</span>
        <button type="button" class="ui-btn icon" :disabled="page <= 1" title="Page précédente" aria-label="Page précédente" @click="page = page - 1"><ChevronLeft :size="15" :stroke-width="2" /></button>
        <button type="button" class="ui-btn icon" :disabled="page >= last" title="Page suivante" aria-label="Page suivante" @click="page = page + 1"><ChevronRight :size="15" :stroke-width="2" /></button>
    </nav>
</template>

<style scoped>
.pager { display: flex; align-items: center; justify-content: flex-end; gap: 8px; font-size: 13px; color: var(--tx-3); font-variant-numeric: tabular-nums; }
.pg-l { margin-right: 4px; }
</style>
