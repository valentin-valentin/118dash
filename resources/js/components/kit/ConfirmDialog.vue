<script setup>
import { onBeforeUnmount, watch } from 'vue'
import { pushKeys } from './keys'

/**
 * Petite fenêtre de confirmation (remplace confirm()) : titre, texte qui dit l'effet réel, bouton d'action et Annuler.
 *   v-model:open ; title ; text (une ou plusieurs phrases ; tableau = un paragraphe par élément) ; action : libellé du bouton ;
 *   danger : bouton d'action rouge (.ui-btn.primary.danger : suppression) ; busy : action en cours. Émet « confirm ».
 *   cancel : libellé du bouton de retrait (« Annuler » par défaut). Posée sur une saisie dont le pied dit déjà « Annuler »
 *   (« Abandonner les modifications ? »), elle dit ce qu'il fait : « Continuer la saisie » (un mot, un seul sens par vue).
 * Boutons du thème (.ui-btn, .primary). Échap ou clic sur le voile : annule ; Échap passe par la pile des touches du kit
 * (kit/keys.js) : posée au-dessus d'une fenêtre, elle seule se ferme.
 */
const open = defineModel('open', { type: Boolean, default: false })
const props = defineProps({
    title: { type: String, required: true },
    text: { type: [String, Array], default: '' },
    action: { type: String, required: true },
    danger: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
    cancel: { type: String, default: 'Annuler' },
})
const emit = defineEmits(['confirm'])
let off = null
watch(open, (o) => {
    off?.()
    off = o ? pushKeys((e) => {
        if (e.key !== 'Escape') return false
        if (!props.busy) open.value = false
        return true
    }, { modal: true }) : null
}, { immediate: true })
onBeforeUnmount(() => off?.())
</script>

<template>
    <div v-if="open" class="cf-ov" @mousedown.self="!busy && (open = false)">
        <div class="cf" role="alertdialog" aria-modal="true" :aria-label="title">
            <h3>{{ title }}</h3>
            <p v-for="(t, i) in [].concat(text).filter(Boolean)" :key="i">{{ t }}</p>
            <slot />
            <div class="cf-a">
                <button type="button" class="ui-btn" :disabled="busy" @click="open = false">{{ cancel }}</button>
                <button type="button" class="ui-btn primary" :class="danger && 'danger'" :disabled="busy" @click="emit('confirm')">{{ action }}</button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.cf-ov { position: fixed; inset: 0; z-index: 60; display: flex; align-items: flex-start; justify-content: center; padding: 120px 16px 16px; background: var(--overlay); }
.cf { width: min(440px, 100%); padding: 20px; box-sizing: border-box; border-radius: 12px; background: var(--bg); color: var(--tx); box-shadow: 0 0 0 1px var(--line-2), 0 24px 60px -12px rgba(0, 0, 0, 0.35); font-family: var(--ui-font); font-size: 13.5px; }
h3 { margin: 0 0 8px; font-size: 16px; font-weight: 600; }
p { margin: 0 0 8px; color: var(--tx-2); line-height: 1.5; }
.cf-a { display: flex; justify-content: flex-end; gap: 8px; margin-top: 18px; }
</style>
