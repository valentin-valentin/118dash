<script setup>
import { computed } from 'vue'
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'

/**
 * Choix du jour : flèches jour précédent / suivant et, au clic sur le jour, le calendrier du navigateur.
 * Même aspect que le choix du mois (MonthStepper). v-model : « AAAA-MM-JJ » ; max : dernier jour possible (aujourd'hui).
 */
const model = defineModel({ type: String, required: true })
const props = defineProps({ max: { type: String, required: true } })

const shift = (n) => {
    const d = new Date(`${model.value}T12:00`)
    d.setDate(d.getDate() + n)
    const v = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
    if (v <= props.max) model.value = v
}
const label = computed(() => {
    if (model.value === props.max) return "Aujourd'hui"
    const s = new Date(`${model.value}T12:00`).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })
    return s.charAt(0).toUpperCase() + s.slice(1)
})
</script>

<template>
    <div class="stepper">
        <button type="button" class="arr" aria-label="Jour précédent" @click="shift(-1)"><ChevronLeft :size="15" :stroke-width="2" /></button>
        <!-- data-ui-ok : champ de date invisible posé sur le libellé (ouvre le calendrier du navigateur) -->
        <label class="dv" data-ui-ok>{{ label }}<input v-model="model" type="date" :max="max" aria-label="Choisir un jour" /></label>
        <button type="button" class="arr" :disabled="model >= max" aria-label="Jour suivant" @click="shift(1)"><ChevronRight :size="15" :stroke-width="2" /></button>
    </div>
</template>

<style scoped>
.stepper { display: inline-flex; align-items: center; height: 34px; box-sizing: border-box; border: 1px solid var(--line-2); border-radius: 8px; background: var(--bg); box-shadow: var(--shadow-1); color: var(--tx); }
.arr { width: 32px; height: 100%; border: 0; background: transparent; color: var(--tx-2); display: inline-flex; align-items: center; justify-content: center; }
.arr:hover:not(:disabled) { color: var(--tx); background: var(--bg-hover); }
.arr:disabled { color: var(--tx-4); cursor: default; }
.dv { position: relative; display: inline-flex; align-items: center; justify-content: center; height: 100%; min-width: 200px; padding: 0 10px; border-left: 1px solid var(--line); border-right: 1px solid var(--line); font-weight: 600; font-size: 14px; cursor: pointer; }
.dv:hover { background: var(--bg-hover); }
.dv input { position: absolute; inset: 0; width: 100%; opacity: 0; cursor: pointer; }
.dv input::-webkit-calendar-picker-indicator { position: absolute; inset: 0; width: 100%; height: 100%; cursor: pointer; }
</style>
