<script setup>
import { ref } from 'vue'
import { Check, Copy } from 'lucide-vue-next'

/**
 * Icône « Copier » : copie le texte, devient une coche « Copié » 1,5 s ; si la copie échoue, « Copie impossible ».
 * Aucun message qui bloque (pas d'alert).
 */
const props = defineProps({ text: { type: String, required: true }, label: { type: String, default: 'Copier' } })
const state = ref('')
let timer = null
async function copy() {
    try {
        await navigator.clipboard.writeText(props.text)
        state.value = 'ok'
    } catch {
        state.value = 'ko'
    }
    clearTimeout(timer)
    timer = setTimeout(() => (state.value = ''), 1500)
}
</script>

<template>
    <button type="button" class="cp" :class="state" :title="state === 'ok' ? 'Copié' : state === 'ko' ? 'Copie impossible' : label" :aria-label="label" @click.stop="copy">
        <Check v-if="state === 'ok'" :size="14" :stroke-width="2.2" />
        <Copy v-else :size="14" :stroke-width="2" />
        <span v-if="state" class="cp-t">{{ state === 'ok' ? 'Copié' : 'Copie impossible' }}</span>
    </button>
</template>

<style scoped>
.cp { display: inline-flex; align-items: center; gap: 5px; height: 24px; min-width: 24px; padding: 0 5px; border: 0; border-radius: 6px; background: transparent; color: var(--tx-3); font-size: 12px; font-weight: 500; cursor: pointer; vertical-align: middle; }
.cp:hover { background: var(--bg-muted); color: var(--tx); }
.cp.ok { color: var(--pos); }
.cp.ko { color: var(--neg); }
.cp-t { white-space: nowrap; }
</style>
