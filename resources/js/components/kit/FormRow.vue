<script setup>
/**
 * Une rangée de fiche en saisie : libellé à gauche (140 px, comme les faits en lecture), champ à droite, aide puis erreur dessous.
 * Sur téléphone, le libellé passe au-dessus du champ. Le champ vient dans le slot (TextField, SelectField, Toggle…).
 */
defineProps({
    label: { type: String, default: '' },
    hint: { type: String, default: '' },
    error: { type: String, default: '' },
    for: { type: String, default: undefined },
})
</script>

<template>
    <div class="kit-fr" :class="error && 'bad'">
        <label class="lab" :for="$props.for">{{ label }}</label>
        <div class="ctl">
            <slot />
            <p v-if="hint" class="hint">{{ hint }}</p>
            <p v-if="error" class="err" role="alert">{{ error }}</p>
        </div>
    </div>
</template>

<style scoped>
.kit-fr { display: grid; grid-template-columns: 140px minmax(0, 1fr); gap: 4px 16px; align-items: start; font-size: 13px; }
/* Libellé centré sur la hauteur d'un champ (30 px) */
.lab { padding-top: 6px; line-height: 18px; color: var(--tx-3); }
.ctl { min-width: 0; display: flex; flex-direction: column; align-items: flex-start; gap: 5px; }
.hint { margin: 0; font-size: 12px; line-height: 16px; color: var(--tx-3); }
.err { margin: 0; font-size: 12.5px; line-height: 16px; color: var(--neg); }
@media (max-width: 600px) {
    .kit-fr { grid-template-columns: minmax(0, 1fr); }
    .lab { padding-top: 0; }
}
</style>
