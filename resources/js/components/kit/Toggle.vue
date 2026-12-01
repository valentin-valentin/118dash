<script setup>
/**
 * Interrupteur du kit (oui / non) avec son libellé à droite : émet .ui-switch (theme.css), sans style propre.
 * Pour un réglage de fiche, enregistré avec le reste de la fiche (ou seul, dans un tableau). ariaLabel : nom sans libellé visible. idle : réglage sans effet pour l'instant (piste neutre).
 */
const on = defineModel({ type: Boolean, default: false })
defineProps({ id: { type: String, default: undefined }, disabled: { type: Boolean, default: false }, idle: { type: Boolean, default: false }, ariaLabel: { type: String, default: undefined } })
</script>

<template>
    <label class="kit-tg" :class="disabled && 'off'">
        <span class="ui-switch" :class="idle && 'idle'"><input :id="id" v-model="on" type="checkbox" role="switch" :disabled="disabled" :aria-label="ariaLabel" /><i /></span>
        <span v-if="$slots.default" class="txt"><slot /></span>
    </label>
</template>

<style scoped>
/* Mise en page seulement : l'interrupteur, puis son libellé */
.kit-tg { display: inline-flex; align-items: center; gap: 8px; min-height: 30px; font-size: 13px; color: var(--tx); cursor: pointer; }
.kit-tg .ui-switch { min-width: 28px; }
.kit-tg.off { cursor: not-allowed; color: var(--tx-3); }
.txt { line-height: 18px; }
</style>
