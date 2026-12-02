<script setup>
/**
 * Un Provider · Company en deux pastilles colorées (couleurs enregistrées des providers et des companies, classe .ui-ctag du
 * thème) : la répartition se lit d'un coup d'œil par ses couleurs (retour du propriétaire, 01/12). Les largeurs --pc-pw et
 * --pc-cw (posées par la page, mesurées sur les noms : pcTagWidths) alignent les pastilles d'une rangée à l'autre.
 * Toujours dans l'ordre « Provider · Company », dans toute l'application (relecture nuit 2). Noms seuls : ent() de
 * lib/entityColor.
 */
defineProps({ p: { type: Object, required: true } })
</script>

<template>
    <span class="pct"><span class="ui-ctag pw" data-entity="provider" :class="`c-${p.provider.color}`">{{ p.provider.name }}</span><span class="ui-ctag cw" data-entity="company" :class="`c-${p.company.color}`">{{ p.company.name }}</span></span>
</template>

<style scoped>
.pct { display: inline-flex; align-items: baseline; gap: 4px; vertical-align: baseline; }
.pw { min-width: var(--pc-pw, 0); }
.cw { min-width: var(--pc-cw, 0); }
</style>
