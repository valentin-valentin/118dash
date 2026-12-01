<script setup>
/**
 * Barre d'actions d'une sélection, collée en bas de l'écran tant qu'au moins une ligne est cochée.
 * La page réserve sa hauteur (un bloc vide de même hauteur sous la liste) pour qu'elle ne cache pas la pagination.
 *   count : nombre de lignes visées ; label : texte (« 3 numéros sélectionnés ») ; busy : texte pendant l'action (boutons désactivés)
 * Emplacement par défaut : les boutons d'action ; émet « clear ».
 */
defineProps({
    count: { type: Number, required: true },
    label: { type: String, required: true },
    busy: { type: String, default: '' },
})
const emit = defineEmits(['clear'])
</script>

<template>
    <div v-if="count" class="sel-space" aria-hidden="true" />
    <div v-if="count" class="sel-bar" role="region" aria-label="Actions sur la sélection">
        <span class="sel-l">{{ busy || label }}</span>
        <button v-if="!busy" type="button" class="sel-clear" @click="emit('clear')">Tout désélectionner</button>
        <div class="sel-a" :class="busy && 'off'"><slot /></div>
    </div>
</template>

<style scoped>
.sel-space { height: 64px; margin-top: -44px; }
.sel-bar { position: fixed; left: calc(var(--side-w) + 32px); right: 32px; bottom: 16px; z-index: 40; display: flex; align-items: center; gap: 14px; min-height: 48px; padding: 8px 10px 8px 16px; box-sizing: border-box; border-radius: 10px; background: var(--bg); box-shadow: var(--shadow-pop); font-size: 13px; color: var(--tx); font-family: var(--ui-font); }
.sel-l { font-weight: 500; font-variant-numeric: tabular-nums; white-space: nowrap; }
.sel-clear { padding: 0; border: 0; background: transparent; color: var(--acc); font: inherit; font-weight: 500; cursor: pointer; white-space: nowrap; }
.sel-a { margin-left: auto; display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; }
.sel-a.off { pointer-events: none; opacity: 0.5; }
@media (max-width: 1024px) {
    .sel-bar { left: 14px; right: 14px; bottom: 10px; flex-wrap: wrap; gap: 8px 12px; }
    .sel-a { margin-left: 0; justify-content: flex-start; }
    .sel-space { height: 110px; }
}
</style>
