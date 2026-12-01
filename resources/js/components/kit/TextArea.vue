<script setup>
/**
 * Zone de texte du kit : textarea .ui-input (theme.css), même bord et même focus que les champs. Pour une saisie de
 * plusieurs lignes (liste collée, note longue). rows : hauteur en lignes (20 px chacune) ; invalid : bord rouge.
 */
const v = defineModel({ type: [String, null], default: '' })
defineProps({
    id: { type: String, default: undefined },
    rows: { type: Number, default: 4 },
    placeholder: { type: String, default: '' },
    maxlength: { type: Number, default: undefined },
    invalid: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    label: { type: String, default: undefined },
})
</script>

<template>
    <textarea :id="id" v-model="v" class="ui-input kit-ta" :class="invalid && 'bad'" :rows="rows" :placeholder="placeholder" :maxlength="maxlength" :disabled="disabled" :aria-label="label" :aria-invalid="invalid || undefined" spellcheck="false" />
</template>
