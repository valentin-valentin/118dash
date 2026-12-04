<script setup>
/**
 * Détail d'un routage (fenêtre de la page Numéros) : faits, puis données envoyées au provider et reçues, telles quelles (jetons compris).
 */
import { computed, inject, onMounted, reactive, watch } from 'vue'
import Notice from '@/components/kit/Notice.vue'
import { PF_CLS, PLATFORMS, deletedOn, dts, fmtNum, getJson, reason, secs } from '@/lib/numeros'
import EntityName from '@/components/kit/EntityName.vue'

const props = defineProps({ id: { type: Number, required: true } })
const emit = defineEmits(['title'])
const { act } = inject('numeros')
const s = reactive({ d: null, error: '', missing: false })
async function load() {
    s.error = ''
    try {
        s.d = await getJson(`/data/routing-logs/${props.id}`)
        // Sous-titre : le couple Provider · Company (le résultat, le motif et la source sont dans les faits, pas répétés)
        // Titre sans le numéro : il est dans le fait Numéro, en lien vers sa fiche
        // À la seconde, comme le journal de routage d'où on l'ouvre
        emit('title', `Routage du ${dts(s.d.at)}`, [s.d.provider, s.d.company].filter(Boolean).join(' · '))
    } catch (e) {
        s.missing = e.message.includes('404')
        s.error = e.message
    }
}
onMounted(load)
watch(() => props.id, load)
// Essai n sur 5 ; un forçage (attempt nul) n'est pas réessayé. Un succès du premier coup (ou d'un forçage) : pas de fait Essai
const final = computed(() => s.d && (s.d.attempt == null || s.d.attempt >= 5))
const attemptText = computed(() => {
    const d = s.d
    if (d.ok) return d.attempt > 1 ? `Réussi au ${d.attempt}e essai` : ''
    if (d.attempt == null) return 'Unique (forçage, sans nouvel essai) : abandon'
    return `${d.attempt} sur 5, ${d.attempt >= 5 ? 'abandon' : 'nouvel essai ensuite'}`
})
const json = (v) => (v == null ? '—' : JSON.stringify(v, null, 2))
</script>

<template>
    <p v-if="s.missing" class="ui-note pad">Ce routage n'existe pas.</p>
    <div v-else-if="s.error" class="pad"><Notice tone="error" text="Impossible de charger le routage." action="Réessayer" :closable="false" :title="`Réponse du serveur : ${s.error}`" @act="load" /></div>
    <div v-else-if="!s.d" class="ui-sk" />
    <div v-else class="rd">
        <dl class="ui-facts stack">
            <!-- Mêmes mots que le filtre Résultat et le journal : « Échec » (rouge) pour l'abandon, « Essai en échec » quand un nouvel essai suit -->
            <div><dt>Résultat</dt><dd><span :class="!s.d.ok && final && 'ui-neg'">{{ s.d.ok ? 'Réussi' : final ? 'Échec' : 'Essai en échec' }}</span></dd></div>
            <div v-if="attemptText"><dt>Essai</dt><dd title="Un routage en échec est réessayé jusqu'à 5 fois ; après le 5e échec, le job abandonne et le numéro est repris tout seul"><span :class="!s.d.ok && final && 'ui-neg'">{{ attemptText }}</span></dd></div>
            <div v-if="s.d.message"><dt>Message</dt><dd><span :class="!s.d.ok && final && 'ui-neg'">{{ s.d.cause }}</span><span v-if="s.d.cause !== s.d.message" class="ui-muted"> · {{ s.d.message }}</span></dd></div>
            <div><dt>Motif</dt><dd>{{ reason(s.d.reason) }}</dd></div>
            <!-- Carré de plateforme devant le nom, comme partout (revue D7, finition 3) ; la plateforme demandée par ce routage -->
            <div><dt>Plateforme</dt><dd title="Plateforme demandée par ce routage ; en échec, le numéro n'y est pas arrivé"><i v-if="PF_CLS[s.d.platform]" class="ui-pf" :class="PF_CLS[s.d.platform]" />{{ PLATFORMS[s.d.platform] }}<span class="ui-muted"> · {{ s.d.endpoint ?? 'aucune adresse' }}</span></dd></div>
            <div><dt>Numéro</dt><dd><button type="button" class="ui-lnk" @click="act.openSheet(s.d.number_id)">{{ fmtNum(s.d.number) }}</button><span v-if="s.d.deleted" class="ui-muted"> · {{ deletedOn(s.d.deleted_at) }}</span></dd></div>
            <div><dt>Source</dt><dd :class="!s.d.source && 'nil'"><EntityName kind="source" :name="s.d.source" /></dd></div>
            <div><dt>Temps de réponse</dt><dd>{{ secs(s.d.duration_ms) }}</dd></div>
            <div><dt>Job</dt><dd class="mono" :class="!s.d.job && 'nil'">{{ s.d.job ?? '—' }}</dd></div>
        </dl>
        <div><h4 class="ui-dlg-h4">Envoyé au provider</h4><pre>{{ json(s.d.request) }}</pre></div>
        <div><h4 class="ui-dlg-h4">Reçu</h4><pre>{{ json(s.d.response) }}</pre></div>
    </div>
</template>

<style scoped>
.pad { padding: 20px; }
.rd { display: flex; flex-direction: column; gap: 20px; padding: 18px 20px 24px; max-width: 720px; }
.ui-facts { --facts-lw: 150px; }
pre { margin: 0; padding: 12px 14px; max-height: 260px; overflow: auto; border: 1px solid var(--line); border-radius: 8px; background: var(--bg-sub); font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; line-height: 1.5; white-space: pre-wrap; overflow-wrap: anywhere; }
.mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; }
@media (max-width: 900px) {
    .rd { padding: 14px; }
}
</style>
