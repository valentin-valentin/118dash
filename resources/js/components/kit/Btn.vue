<script setup>
/**
 * Bouton du kit : émet .ui-btn (theme.css), sans style propre. Écrire <button class="ui-btn primary"> revient au même ;
 * Btn sert surtout pour busy (envoi en cours : désactivé, libellé d'attente).
 *   primary : l'action principale de la vue (une seule ; fond --acc) ; danger : retirer, abandonner (texte rouge ; avec
 *   primary : fond rouge, confirmation d'une suppression) ; busy, busyLabel, type, disabled.
 */
defineProps({
    primary: { type: Boolean, default: false },
    danger: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
    busyLabel: { type: String, default: 'Enregistrement…' },
    type: { type: String, default: 'button' },
    disabled: { type: Boolean, default: false },
})
</script>

<template>
    <button :type="type" class="ui-btn" :class="[primary && 'primary', danger && 'danger']" :disabled="disabled || busy" :aria-busy="busy">
        <template v-if="busy">{{ busyLabel }}</template>
        <slot v-else />
    </button>
</template>
