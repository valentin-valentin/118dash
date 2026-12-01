<script setup>
/**
 * Champ de texte du kit : émet .ui-field (theme.css). suffix : unité écrite dans le champ, à droite (« € / h ») ; avec une
 * unité ou inputmode="decimal", le montant est à droite, en chiffres tabulaires. mono : valeurs techniques (adresses, clés).
 * invalid : bord rouge (erreur écrite dessous par FormRow).
 */
const v = defineModel({ type: [String, Number, null], default: '' })
defineProps({
    id: { type: String, default: undefined },
    type: { type: String, default: 'text' },
    placeholder: { type: String, default: '' },
    suffix: { type: String, default: '' },
    width: { type: String, default: '' },
    mono: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    readonly: { type: Boolean, default: false },
    inputmode: { type: String, default: undefined },
    label: { type: String, default: undefined },
})
</script>

<template>
    <span class="ui-field kit-tf" :class="[invalid && 'bad', disabled && 'off', mono && 'mono', (suffix || inputmode === 'decimal') && 'num']" :style="width ? { width } : null">
        <input :id="id" v-model="v" :type="type" :placeholder="placeholder" :disabled="disabled" :readonly="readonly" :inputmode="inputmode" :aria-label="label" :aria-invalid="invalid || undefined" autocomplete="off" spellcheck="false" />
        <span v-if="suffix" class="sfx">{{ suffix }}</span>
    </span>
</template>
