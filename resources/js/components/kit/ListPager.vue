<script setup>
/**
 * Pied d'une liste paginée côté serveur : « 1–50 sur 4 823 », nombre par page (SelectField), page précédente / suivante.
 * Celui de ListTable ; aussi pour une liste écrite à la main (Appels), placé sous le tableau, dans la carte.
 *   page, lastPage, total, perPage ; perPages : choix du nombre par page. Émet « page » (numéro) et « perPage » (nombre).
 *   Masqué quand tout tient sur une page au plus petit choix (sous 50 rangées par défaut) : rien à paginer ni à choisir.
 *   Règle commune à toutes les listes : les pages n'ont pas à la refaire.
 */
import { computed } from 'vue'
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'
import SelectField from './SelectField.vue'

const props = defineProps({
    page: { type: Number, required: true },
    lastPage: { type: Number, required: true },
    total: { type: Number, required: true },
    perPage: { type: Number, required: true },
    perPages: { type: Array, default: () => [50, 100, 250, 500, 1000] },
})
const emit = defineEmits(['page', 'perPage'])
const nf = (n) => Number(n).toLocaleString('fr-FR')
const from = computed(() => (props.page - 1) * props.perPage + 1)
const to = computed(() => Math.min(props.total, props.page * props.perPage))
const shown = computed(() => props.page > 1 || props.lastPage > 1 || props.total > Math.min(...props.perPages))
const opts = computed(() => props.perPages.map((n) => ({ value: n, label: `${n} par page` })))
</script>

<template>
    <div v-if="shown" class="pager">
        <span class="pg-n">{{ nf(from) }}–{{ nf(to) }} sur {{ nf(total) }}</span>
        <span class="pg-pp"><SelectField :model-value="perPage" :options="opts" label="Lignes par page" width="128px" @update:model-value="emit('perPage', Number($event))" /></span>
        <span class="pg-nav">
            <button type="button" class="ui-btn icon" :disabled="page <= 1" aria-label="Page précédente" @click="emit('page', page - 1)"><ChevronLeft :size="15" :stroke-width="2" /></button>
            <button type="button" class="ui-btn icon" :disabled="page >= lastPage" aria-label="Page suivante" @click="emit('page', page + 1)"><ChevronRight :size="15" :stroke-width="2" /></button>
        </span>
    </div>
</template>

<style scoped>
.pager { display: flex; align-items: center; gap: 12px; height: 48px; padding: 0 var(--edge-x, 20px) 0 20px; border-top: 1px solid var(--line); font-size: 13px; color: var(--tx-3); font-variant-numeric: tabular-nums; }
.pg-pp { margin-left: auto; }
.pg-nav { display: inline-flex; gap: 6px; }
@media (max-width: 900px) {
    .pager { padding: 0 14px; }
}
</style>
