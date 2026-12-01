<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'

/**
 * Choix du mois : flèches mois précédent / suivant et, au clic sur le mois, la liste des 13 derniers mois.
 * v-model : « AAAA-MM ». Le mois en cours est le dernier proposé.
 */
const model = defineModel({ type: String, required: true })

const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
const cap = (s) => s.charAt(0).toUpperCase() + s.slice(1)
const list = (() => {
    const out = []
    const d = new Date()
    d.setDate(1)
    for (let i = 0; i < 13; i++) {
        out.push({ value: `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`, label: `${cap(MONTHS[d.getMonth()])} ${d.getFullYear()}` })
        d.setMonth(d.getMonth() - 1)
    }
    return out
})()
const idx = computed(() => list.findIndex((m) => m.value === model.value))
const label = computed(() => list[idx.value]?.label ?? model.value)
const shift = (n) => {
    const i = idx.value + n
    if (i >= 0 && i < list.length) model.value = list[i].value
}

const open = ref(false)
const onDoc = (e) => !e.target.closest('.stepper') && (open.value = false)
onMounted(() => document.addEventListener('mousedown', onDoc))
onBeforeUnmount(() => document.removeEventListener('mousedown', onDoc))
</script>

<template>
    <div class="stepper">
        <button type="button" class="arr" :disabled="idx >= list.length - 1" aria-label="Mois précédent" @click="shift(1)"><ChevronLeft :size="15" :stroke-width="2" /></button>
        <button type="button" class="mv" :aria-expanded="open" @click="open = !open">{{ label }}</button>
        <button type="button" class="arr" :disabled="idx <= 0" aria-label="Mois suivant" @click="shift(-1)"><ChevronRight :size="15" :stroke-width="2" /></button>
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
.mv { height: 100%; min-width: 136px; padding: 0 4px; border: 0; border-left: 1px solid var(--line); border-right: 1px solid var(--line); background: transparent; color: var(--tx); font-weight: 600; font-size: 14px; }
.mv:hover { background: var(--bg-hover); }
</style>
