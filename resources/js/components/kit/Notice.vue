<script setup>
import { X } from 'lucide-vue-next'

/**
 * Message dans la page (remplace alert()) : erreur de chargement, conflit, avertissement. Reste affiché jusqu'à sa fermeture
 * ou jusqu'à ce que la page le retire. Émet .ui-alert (theme.css).
 *   tone : 'ok' (neutre) | 'warn' (avertissement, ambre) | 'error' (rouge) ; text (ou slot) ; action : libellé d'un bouton secondaire .ui-btn à droite (émet « act », ex. « Réessayer ») ;
 *   closable : croix de fermeture (émet « close »), oui par défaut. Slot « icon » : icône devant le texte.
 */
defineProps({
    text: { type: String, default: '' },
    tone: { type: String, default: 'ok' },
    action: { type: String, default: '' },
    busy: { type: Boolean, default: false },
    closable: { type: Boolean, default: true },
})
const emit = defineEmits(['close', 'act'])
</script>

<template>
    <div class="ui-alert" :class="tone" :role="tone === 'error' ? 'alert' : 'status'">
        <slot name="icon" />
        <span class="t"><slot>{{ text }}</slot></span>
        <span v-if="action" class="act"><button type="button" class="ui-btn" :disabled="busy" @click="emit('act')">{{ action }}</button></span>
        <button v-if="closable" type="button" class="x" aria-label="Fermer le message" @click="emit('close')"><X :size="14" :stroke-width="2" /></button>
    </div>
</template>
