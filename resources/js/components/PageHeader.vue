<script setup>
import Breadcrumbs from '@/components/Breadcrumbs.vue'

/**
 * En-tête des pages pas encore refaites : le fil d'Ariane à gauche, les boutons de la page à droite.
 * Une ligne en tête du contenu (la barre fixe du haut appartient maintenant au cadre, AppLayout).
 */
defineProps({
    breadcrumbs: {
        type: Array,
        default: () => [],
    },
})
</script>

<template>
    <!-- data-ui-ok : sur petit écran, les boutons passent sous le fil d'Ariane -->
    <div data-ui-ok class="flex min-h-9 flex-wrap items-center justify-between gap-3">
        <Breadcrumbs v-if="breadcrumbs.length > 0" :breadcrumbs="breadcrumbs" />
        <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
