<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { Head } from '@inertiajs/vue3'
import { Check, ChevronLeft, Link2 } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import AudioBar from '@/components/kit/AudioBar.vue'
import CallSheet from '@/components/calls/CallSheet.vue'
import { agentLabel, formatPhone, isMasked, longDateTime } from '@/lib/calls'

/**
 * Page d'un appel (lien partagé, autres pages) : la même fiche que la fenêtre de la page Appels, en pleine page.
 * « ‹ Appels » revient à la liste d'où l'on vient (historique), sinon à la liste du jour de l'appel.
 */
const props = defineProps({
    callId: { type: Number, required: true },
    centers: { type: Array, default: () => [] },
    today: { type: String, required: true },
})
const id = ref(props.callId)
const title = ref(`Appel n° ${props.callId}`)
const sub = ref('')
const listUrl = ref('/calls')
function onLoaded(d) {
    const c = d.call
    title.value = `${isMasked(c.caller) ? 'Numéro masqué' : formatPhone(c.caller)}, ${longDateTime(c.called_at)}`
    sub.value = [c.brand_name, agentLabel(c.agent_name), `n° ${c.id}`].filter(Boolean).join(' · ')
    listUrl.value = `/calls?period=day&date=${new Date(c.called_at).toLocaleDateString('en-CA', { timeZone: 'Europe/Paris' })}`
}
function back(e) {
    // Venue de la liste des appels : on y revient telle qu'elle était
    if (document.referrer && new URL(document.referrer).pathname === '/calls' && window.history.length > 1) {
        e.preventDefault()
        window.history.back()
    }
}
function open(other) {
    id.value = other
    window.history.pushState(window.history.state, '', `/calls/${other}`)
    window.scrollTo(0, 0)
}
// États pour les captures et les contrôles (ui:shots, ui:check), hors production : chargement, erreur, appel introuvable
const sheetEl = ref(null)
if (import.meta.env.DEV) {
    onMounted(() => {
        window.__uiStates = ['chargement', 'erreur', 'introuvable']
        window.__uiSetState = async (name) => {
            title.value = `Appel n° ${id.value}`
            sub.value = ''
            sheetEl.value.uiState(name)
            await nextTick()
        }
    })
    onBeforeUnmount(() => {
        delete window.__uiStates
        delete window.__uiSetState
    })
}
const copied = ref(false)
async function copyLink() {
    try {
        await navigator.clipboard.writeText(`${window.location.origin}/calls/${id.value}`)
        copied.value = true
        setTimeout(() => (copied.value = false), 1500)
    } catch {
        // presse-papiers indisponible
    }
}
</script>

<template>
    <Head :title="title" />
    <AppLayout>
        <div class="ui-page">
            <div class="top">
                <a :href="listUrl" class="ui-more" @click="back"><ChevronLeft :size="14" :stroke-width="2" />Appels</a>
                <div class="ui-head">
                    <div>
                        <h1 class="ui-h1">{{ title }}</h1>
                        <p class="hsub">{{ sub || ' ' }}</p>
                    </div>
                    <div class="ui-head-aside">
                        <button type="button" class="ui-btn" @click="copyLink"><Check v-if="copied" :size="14" :stroke-width="2.4" /><Link2 v-else :size="14" :stroke-width="2" />{{ copied ? 'Copié' : 'Copier le lien' }}</button>
                    </div>
                </div>
            </div>
            <div class="ui-card sheet">
                <CallSheet ref="sheetEl" :id="id" :centers="centers" :today="today" @loaded="onLoaded" @open="open" />
            </div>
        </div>
        <AudioBar />
    </AppLayout>
</template>

<style scoped>
.top { display: flex; flex-direction: column; gap: 10px; margin-bottom: -28px; }
.top > .ui-more { align-self: flex-start; }
.top .ui-head { margin-bottom: 0; align-items: flex-start; }
.hsub { margin: 2px 0 0; font-size: 13px; color: var(--tx-3); }

.sheet :deep(.ui-sk) { margin: 20px; height: 320px; }
@media (max-width: 900px) {
    .top { margin-bottom: -18px; }
}
</style>
