<script setup>
import { computed } from 'vue'
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'

/**
 * Choix de deux dates (du … au …) : même aspect et même hauteur que DayStepper. Chaque date ouvre le calendrier du navigateur ;
 * les flèches décalent la plage de sa propre durée. v-model:from et v-model:to : « AAAA-MM-JJ » ; max : dernier jour possible.
 */
const from = defineModel('from', { type: String, required: true })
const to = defineModel('to', { type: String, required: true })
const props = defineProps({ max: { type: String, required: true } })

const MS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const parse = (s) => new Date(`${s}T12:00`)
const ymd = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
const year = computed(() => props.max.slice(0, 4))
const label = (s) => {
    const d = parse(s)
    return `${d.getDate() === 1 ? '1er' : d.getDate()} ${MS[d.getMonth()]}${s.slice(0, 4) !== year.value ? ` ${d.getFullYear()}` : ''}`
}
const days = computed(() => Math.round((parse(to.value) - parse(from.value)) / 86400000) + 1)
function shift(n) {
    const a = parse(from.value)
    const b = parse(to.value)
    a.setDate(a.getDate() + n * days.value)
    b.setDate(b.getDate() + n * days.value)
    if (ymd(b) > props.max) return
    from.value = ymd(a)
    to.value = ymd(b)
}
const setFrom = (v) => {
    if (!v) return
    from.value = v
    if (to.value < v) to.value = v
}
const setTo = (v) => {
    if (!v) return
    to.value = v > props.max ? props.max : v
    if (from.value > to.value) from.value = to.value
}
</script>

<template>
    <div class="stepper">
        <button type="button" class="arr" aria-label="Période précédente" @click="shift(-1)"><ChevronLeft :size="15" :stroke-width="2" /></button>
        <div class="dv">
            <!-- data-ui-ok : champs de date invisibles posés sur chaque date (ouvrent le calendrier du navigateur) -->
            <label class="d" data-ui-ok>{{ label(from) }}<input :value="from" type="date" :max="max" aria-label="Du" @change="setFrom($event.target.value)" /></label>
            <span class="sep">–</span>
            <label class="d" data-ui-ok>{{ label(to) }}<input :value="to" type="date" :min="from" :max="max" aria-label="Au" @change="setTo($event.target.value)" /></label>
        </div>
        <button type="button" class="arr" :disabled="to >= max" aria-label="Période suivante" @click="shift(1)"><ChevronRight :size="15" :stroke-width="2" /></button>
    </div>
</template>

<style scoped>
.stepper { display: inline-flex; align-items: center; height: 34px; box-sizing: border-box; border: 1px solid var(--line-2); border-radius: 8px; background: var(--bg); box-shadow: var(--shadow-1); color: var(--tx); }
.arr { width: 32px; height: 100%; border: 0; background: transparent; color: var(--tx-2); display: inline-flex; align-items: center; justify-content: center; }
.arr:hover:not(:disabled) { color: var(--tx); background: var(--bg-hover); }
.arr:disabled { color: var(--tx-4); cursor: default; }
.dv { display: inline-flex; align-items: center; height: 100%; min-width: 176px; justify-content: center; border-left: 1px solid var(--line); border-right: 1px solid var(--line); font-weight: 600; font-size: 14px; white-space: nowrap; }
.d { position: relative; display: inline-flex; align-items: center; height: 100%; padding: 0 8px; cursor: pointer; }
.d:hover { background: var(--bg-hover); }
.d input { position: absolute; inset: 0; width: 100%; opacity: 0; cursor: pointer; }
.d input::-webkit-calendar-picker-indicator { position: absolute; inset: 0; width: 100%; height: 100%; cursor: pointer; }
.sep { color: var(--tx-3); font-weight: 400; }
</style>
