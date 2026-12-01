<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'

/**
 * Choix d'une semaine civile (lundi au dimanche) ou de N semaines qui finissent par elle : flèches semaine précédente /
 * suivante et, au clic, la liste des 26 dernières. Même aspect que MonthStepper.
 * v-model : « AAAA-Wss » (ISO) ; span : 1 (« Semaine du 23 novembre ») ou N (« 2 nov. – 29 nov. ») ;
 * max : dernière semaine proposée (la semaine en cours, ou la dernière terminée).
 */
const model = defineModel({ type: String, required: true })
const props = defineProps({
    span: { type: Number, default: 1 },
    max: { type: String, required: true },
})

const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
const MS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const dn = (d) => (d.getDate() === 1 ? '1er' : d.getDate())
// Lundi d'une semaine ISO
function monday(w) {
    const [y, n] = w.split('-W').map(Number)
    const jan4 = new Date(y, 0, 4, 12)
    const d = new Date(jan4)
    d.setDate(jan4.getDate() - ((jan4.getDay() + 6) % 7) + (n - 1) * 7)
    return d
}
function isoWeek(d) {
    const t = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()))
    t.setUTCDate(t.getUTCDate() + 4 - (t.getUTCDay() || 7))
    const n = Math.ceil(((t - new Date(Date.UTC(t.getUTCFullYear(), 0, 1))) / 86400000 + 1) / 7)
    return `${t.getUTCFullYear()}-W${String(n).padStart(2, '0')}`
}
function labelOf(w) {
    const end = monday(w)
    end.setDate(end.getDate() + 6)
    if (props.span === 1) {
        const m = monday(w)
        return `Semaine du ${dn(m)} ${MONTHS[m.getMonth()]}`
    }
    const start = monday(w)
    start.setDate(start.getDate() - (props.span - 1) * 7)
    return `${dn(start)} ${MS[start.getMonth()]} – ${dn(end)} ${MS[end.getMonth()]}`
}
const list = computed(() => {
    const out = []
    const d = monday(props.max)
    for (let i = 0; i < 26; i++) {
        const w = isoWeek(d)
        out.push({ value: w, label: labelOf(w) })
        d.setDate(d.getDate() - 7)
    }
    return out
})
const idx = computed(() => list.value.findIndex((m) => m.value === model.value))
const label = computed(() => list.value[idx.value]?.label ?? labelOf(model.value))
const shift = (n) => {
    const i = idx.value + n
    if (i >= 0 && i < list.value.length) model.value = list.value[i].value
}

const open = ref(false)
const onDoc = (e) => !e.target.closest('.stepper') && (open.value = false)
onMounted(() => document.addEventListener('mousedown', onDoc))
onBeforeUnmount(() => document.removeEventListener('mousedown', onDoc))
</script>

<template>
    <div class="stepper">
        <button type="button" class="arr" :disabled="idx >= list.length - 1" aria-label="Semaine précédente" @click="shift(1)"><ChevronLeft :size="15" :stroke-width="2" /></button>
        <button type="button" class="mv" :aria-expanded="open" @click="open = !open">{{ label }}</button>
        <button type="button" class="arr" :disabled="idx <= 0" aria-label="Semaine suivante" @click="shift(-1)"><ChevronRight :size="15" :stroke-width="2" /></button>
        <div v-if="open" class="ui-pop">
            <div class="ui-pop-l">
                <button v-for="m in list" :key="m.value" type="button" class="ui-opt" :class="m.value === model && 'sel'" @click="model = m.value; open = false">{{ m.label }}</button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.stepper { position: relative; display: inline-flex; align-items: center; height: 34px; box-sizing: border-box; border: 1px solid var(--line-2); border-radius: 8px; background: var(--bg); box-shadow: var(--shadow-1); color: var(--tx); }
.arr { width: 32px; height: 100%; border: 0; background: transparent; color: var(--tx-2); display: inline-flex; align-items: center; justify-content: center; }
.arr:hover:not(:disabled) { color: var(--tx); background: var(--bg-hover); }
.arr:disabled { color: var(--tx-4); cursor: default; }
.mv { height: 100%; min-width: 196px; padding: 0 10px; border: 0; border-left: 1px solid var(--line); border-right: 1px solid var(--line); background: transparent; color: var(--tx); font-weight: 600; font-size: 14px; }
.mv:hover { background: var(--bg-hover); }
</style>
