<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { Columns3 } from 'lucide-vue-next'

/**
 * Bouton « Colonnes » d'un bloc de Centres : le menu du Dashboard (D:339-346), cases du kit (.ui-check) dans .ui-opt, compteur .ui-cnt.
 *   items : [{ k, label }] colonnes facultatives ; v-model : clés cochées. Le menu se ferme au clic dehors.
 */
const model = defineModel({ type: Array, default: () => [] })
const open = defineModel('open', { type: Boolean, default: false })
defineProps({ items: { type: Array, required: true } })
const el = ref(null)
const toggle = (k) => (model.value = model.value.includes(k) ? model.value.filter((x) => x !== k) : [...model.value, k])
const onDoc = (e) => el.value && !el.value.contains(e.target) && (open.value = false)
onMounted(() => document.addEventListener('mousedown', onDoc))
onBeforeUnmount(() => document.removeEventListener('mousedown', onDoc))
</script>

<template>
    <div ref="el" class="cols">
        <button type="button" class="ui-btn" :aria-expanded="open" @click="open = !open"><Columns3 :size="14" :stroke-width="2" />Colonnes<span v-if="model.length" class="ui-cnt">{{ model.length }}</span></button>
        <div v-if="open" class="ui-pop right">
            <div class="ui-pop-l">
                <label v-for="x in items" :key="x.k" class="ui-opt"><input type="checkbox" class="ui-check" :checked="model.includes(x.k)" @change="toggle(x.k)" /><span>{{ x.label }}</span></label>
            </div>
        </div>
    </div>
</template>

<style scoped>
.cols { position: relative; }
.cols .ui-pop { max-height: none; }
</style>
