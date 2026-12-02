<script setup>
import { computed } from 'vue'
import { colorOf } from '@/lib/entityColor'

/**
 * Nom d'une source, d'un provider ou d'une company affiché comme donnée : le carré de sa couleur enregistrée (.ui-sw du
 * thème, comme sur les pages Sources et Fournisseurs) devant le nom, pour l'identifier d'un coup d'œil. Une paire
 * Provider · Company s'écrit en pastilles (PcTags, .ui-ctag). Le carré et le nom ne sont jamais séparés.
 *   kind  : 'source' | 'provider' | 'company'
 *   name  : le nom ; vide : « — » sans carré
 *   color : la couleur si la page l'a déjà (sinon retrouvée par le nom)
 */
const props = defineProps({
    kind: { type: String, required: true },
    name: { type: [String, Number], default: null },
    color: { type: String, default: null },
})
const c = computed(() => props.color ?? colorOf(props.kind, props.name))
</script>

<template>
    <span v-if="name != null && name !== ''" class="ui-ent" :data-entity="kind"><i class="ui-sw" :class="c && `c-${c}`" />{{ name }}</span>
    <template v-else>—</template>
</template>
