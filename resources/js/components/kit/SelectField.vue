<script setup>
/**
 * Liste de choix du kit : select natif .ui-input (theme.css : chevron, texte d'attente en gris tant que rien n'est choisi).
 * options : [{ value, label, disabled }] ; placeholder : première ligne, non choisissable ; width : largeur (« 160px »).
 */
const v = defineModel({ type: [String, Number, null], default: null })
defineProps({
    id: { type: String, default: undefined },
    options: { type: Array, required: true },
    placeholder: { type: String, default: '' },
    width: { type: String, default: '' },
    invalid: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    label: { type: String, default: undefined },
})
</script>

<template>
    <select :id="id" v-model="v" class="ui-input kit-sel" :class="invalid && 'bad'" :style="width ? { width } : null" :disabled="disabled" :aria-label="label" :aria-invalid="invalid || undefined">
        <option v-if="placeholder" :value="null" disabled>{{ placeholder }}</option>
        <option v-for="o in options" :key="o.value" :value="o.value" :disabled="o.disabled">{{ o.label }}</option>
    </select>
</template>
