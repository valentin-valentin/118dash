<script setup>
import { onMounted, ref } from 'vue'
import { Search, X } from 'lucide-vue-next'

/**
 * Champ de recherche d'une page ou d'un bloc : émet .ui-find (theme.css) : loupe, texte, croix d'effacement, 30 px.
 *   v-model : le texte ; placeholder ; label (lecteurs d'écran) ; autofocus ; kbd : touche rappelée à droite tant que le champ
 *   n'a pas le focus (« / ») ; width : largeur du champ (« 210px », 240 px par défaut) ; block : toute la largeur.
 *   Événements : « enter » (touche Entrée : recherche envoyée au serveur), « clear » (croix). focus() exposé.
 */
const model = defineModel({ type: String, default: '' })
const props = defineProps({
    placeholder: { type: String, default: 'Rechercher' },
    label: { type: String, default: 'Rechercher' },
    autofocus: { type: Boolean, default: false },
    kbd: { type: String, default: '' },
    width: { type: String, default: '' },
    block: { type: Boolean, default: false },
})
const emit = defineEmits(['enter', 'clear'])
const input = ref(null)
onMounted(() => props.autofocus && input.value?.focus())
defineExpose({ focus: () => input.value?.focus(), el: input })
function clear() {
    model.value = ''
    emit('clear')
    input.value?.focus()
}
</script>

<template>
    <label class="ui-find" :class="block && 'full'" :style="width ? { '--find-w': width } : null">
        <Search :size="14" :stroke-width="2" />
        <input ref="input" v-model="model" type="search" :placeholder="placeholder" :aria-label="label" @keydown.enter="emit('enter')" />
        <!-- La croix garde sa place quand le champ est vide (sans touche rappelée) : le champ ne s'élargit pas à la frappe -->
        <button v-if="model || !kbd" type="button" class="clr" :style="model ? null : { visibility: 'hidden' }" :tabindex="model ? null : -1" aria-label="Effacer" @click.prevent="clear"><X :size="14" :stroke-width="2" /></button>
        <kbd v-else class="ui-kbd">{{ kbd }}</kbd>
    </label>
</template>
