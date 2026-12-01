<script setup>
import { ref } from 'vue'
import { Check, Link2 } from 'lucide-vue-next'

/**
 * « Copier le lien » d'une fenêtre (DetailDialog link) : copie l'adresse complète de la page, fenêtre comprise
 * (useUrlParam), et dit « Lien copié » 1,5 s à côté de l'icône ; si la copie échoue, « Copie impossible ». Rien qui bloque.
 */
const state = ref('')
let timer = null
async function copy() {
    try {
        await navigator.clipboard.writeText(window.location.href)
        state.value = 'ok'
    } catch {
        state.value = 'ko'
    }
    clearTimeout(timer)
    timer = setTimeout(() => (state.value = ''), 1500)
}
</script>

<template>
    <button type="button" class="ui-btn" :class="[!state && 'icon', state]" aria-label="Copier le lien" :title="state ? '' : 'Copier le lien de cette fenêtre'" data-copy-link @click="copy">
        <Check v-if="state === 'ok'" :size="14" :stroke-width="2.4" />
        <Link2 v-else :size="14" :stroke-width="2" />
        <span v-if="state" aria-live="polite">{{ state === 'ok' ? 'Lien copié' : 'Copie impossible' }}</span>
    </button>
</template>

<style scoped>
.ok { color: var(--pos); }
.ko { color: var(--neg); }
</style>
