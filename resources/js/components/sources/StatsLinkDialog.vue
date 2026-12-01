<script setup>
import { computed, ref, watch } from 'vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import { partnerBase, send, sendFailure } from '@/lib/sources'

/**
 * Lien de la page de stats d'un partenaire (/partners/{ids}/{hash}) pour une ou plusieurs sources (ancienne « URL Partenaire »).
 * Toutes les sources à cocher, partenaires (même nom sans chiffre final) en tête. Le lien est toujours le même pour les mêmes
 * sources ; il ne se révoque pas.
 */
const open = defineModel('open', { type: Boolean, default: false })
const props = defineProps({ sources: { type: Array, required: true }, preselect: { type: Array, default: () => [] } })
const picked = ref([])
const url = ref('')
const busy = ref(false)
const error = ref('')
watch(open, (o) => {
    if (!o) return
    picked.value = [...props.preselect]
    url.value = ''
    error.value = ''
})
watch(picked, () => (url.value = ''), { deep: true })
// Lien créé : le bouton principal le copie (« Copié », ou « Copie impossible » : le lien reste sélectionnable au-dessus) ;
// le secondaire passe d'« Annuler » à « Fermer » (revues D7, N9, finition 2)
const copied = ref('')
let ct = null
watch(url, () => (copied.value = ''))
async function copy() {
    try {
        await navigator.clipboard.writeText(url.value)
        copied.value = 'Copié'
    } catch {
        copied.value = 'Copie impossible'
    }
    clearTimeout(ct)
    ct = setTimeout(() => (copied.value = ''), 1500)
}
const sorted = computed(() => [...props.sources].sort((a, b) => a.name.localeCompare(b.name, 'fr')))
const groups = computed(() => {
    const m = new Map()
    sorted.value.forEach((s) => { const b = partnerBase(s.name); if (!b) return; if (!m.has(b)) m.set(b, []); m.get(b).push(s.id) })
    // Libellé : les noms des sources (« Mehdi et Mehdi 2 »), pour qu'une pastille ne se lise pas comme une source (revues D10, N6)
    return [...m.entries()].filter(([, ids]) => ids.length > 1).map(([, ids]) => ({ label: names(ids), ids }))
})
const names = (ids) => { const n = ids.map((id) => sorted.value.find((s) => s.id === id).name); return n.length > 1 ? `${n.slice(0, -1).join(', ')} et ${n.at(-1)}` : n[0] }
const groupOn = (g) => picked.value.length === g.ids.length && g.ids.every((id) => picked.value.includes(id))
const toggle = (id) => (picked.value = picked.value.includes(id) ? picked.value.filter((x) => x !== id) : [...picked.value, id])
// États de capture (lib/sourcesStates.js, développement seulement)
defineExpose({ picked, groups, make })
async function make() {
    if (!picked.value.length) {
        error.value = 'Cocher au moins une source.'
        return
    }
    busy.value = true
    error.value = ''
    try {
        url.value = (await send('POST', '/data/sources/generate-partner-url', { source_ids: picked.value })).url
    } catch (e) {
        error.value = sendFailure('le lien', e, 'créé')
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <DetailDialog v-model:open="open" title="Lien de stats" sub="page des stats, des soldes et des mouvements des sources cochées" fit>
        <form id="link-form" class="frm" novalidate @submit.prevent="url ? copy() : make()">
            <div v-if="groups.length" class="grp">
                <span class="grp-l">Partenaires</span>
                <button v-for="g in groups" :key="g.label" type="button" class="ui-chip" :class="groupOn(g) && 'on'" @click="picked = groupOn(g) ? [] : [...g.ids]">{{ g.label }}</button>
            </div>
            <div class="list" :style="{ '--rows': Math.ceil(sorted.length / 3) }">
                <label v-for="s in sorted" :key="s.id" class="ui-opt"><input type="checkbox" class="ui-check" :checked="picked.includes(s.id)" @change="toggle(s.id)" /><i class="ui-sw" :class="`c-${s.color}`" /><span>{{ s.name }}</span></label>
            </div>
            <!-- Le lien sur une ligne, coupé par « … » s'il est trop long, entier dans l'infobulle -->
            <dl v-if="url" class="ui-facts"><div><dt>Lien</dt><dd><a :href="url" target="_blank" rel="noopener" class="ui-lnk url" :title="url"><span class="ui-mono">{{ url }}</span></a></dd></div></dl>
        </form>
        <template #foot>
            <span class="ferr ui-neg" role="alert">{{ error }}</span>
            <button type="button" class="ui-btn" @click="open = false">{{ url ? 'Fermer' : 'Annuler' }}</button>
            <button type="submit" form="link-form" class="ui-btn primary" :disabled="busy || !picked.length">{{ busy ? 'Création…' : url ? copied || 'Copier le lien' : 'Créer le lien' }}</button>
        </template>
    </DetailDialog>
</template>

<style scoped src="./dialogs.css"></style>
<style scoped>
.grp { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.grp-l { margin-right: 4px; font-size: 12.5px; color: var(--tx-3); }
/* Rangées remplies colonne par colonne : les sources d'un même partenaire restent l'une sous l'autre (revue D21) */
.list { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); grid-template-rows: repeat(var(--rows), auto); grid-auto-flow: column; gap: 0 8px; }
.list .ui-sw { margin: 0; }
/* Cases au bord du contenu (x du libellé « Partenaires »), le survol de .ui-opt (9 px) déborde dans la marge (revue D6, tour 3) */
.list { margin: 0 -9px; }
.url { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
@media (max-width: 600px) { .list { grid-template-columns: minmax(0, 1fr); grid-template-rows: none; grid-auto-flow: row; } }
</style>
