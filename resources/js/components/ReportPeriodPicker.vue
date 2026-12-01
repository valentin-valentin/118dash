<script setup>
import { formatRange } from '@/lib/performance'

/**
 * Choix de la période d'un export (semaine dernière, mois dernier, période affichée) : Performance CC.
 *
 * @prop {Array}  periods     [{ key, label, range: { from, to } }]
 * @prop {String} modelValue  Clé sélectionnée
 */
defineProps({
    periods: { type: Array, required: true },
    modelValue: { type: String, required: true },
})
const emit = defineEmits(['update:modelValue'])
</script>

<template>
    <div class="picks" role="radiogroup" aria-label="Période">
        <button
            v-for="p in periods"
            :key="p.key"
            type="button"
            role="radio"
            class="pick"
            :class="modelValue === p.key && 'on'"
            :aria-checked="modelValue === p.key"
            @click="emit('update:modelValue', p.key)"
        >
            <span class="pick-l">{{ p.label }}</span>
            <span class="pick-s">{{ formatRange(p.range.from, p.range.to) }}</span>
        </button>
    </div>
</template>

<style scoped>
.picks { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
.pick { display: flex; flex-direction: column; gap: 1px; min-width: 0; padding: 7px 10px; border: 1px solid var(--line-2); border-radius: 7px; background: var(--bg); box-shadow: var(--shadow-1); color: var(--tx); font: inherit; text-align: left; cursor: pointer; }
.pick:hover { border-color: var(--line-3); }
.pick.on { border-color: var(--acc-line); background: var(--acc-bg); box-shadow: 0 0 0 1px var(--acc-line); }
.pick:focus-visible { outline: 0; box-shadow: 0 0 0 3px var(--acc-bg), 0 0 0 1px var(--acc-line); }
.pick-l { font-size: 13px; font-weight: 500; line-height: 18px; }
.pick.on .pick-l { color: var(--acc-ink); }
.pick-s { font-size: 12px; line-height: 16px; color: var(--tx-3); }
@media (max-width: 600px) { .picks { grid-template-columns: minmax(0, 1fr); } }
</style>
