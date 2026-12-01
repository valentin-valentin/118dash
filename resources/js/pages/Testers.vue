<script setup>
/**
 * Testeurs (Téléphonie › Testeurs) : le testeur d'appel et le testeur d'API des sources réunis, en deux vues de la même page
 * (?vue=appel, défaut ; ?vue=api, imposée quand l'adresse porte source_id). Plan et décisions : docs/refonte/testeurs/plan.md.
 * Remplace SoftphoneTester.vue et ApiTester.vue (anciennes adresses redirigées, routes/web.php).
 */
import { Head } from '@inertiajs/vue3'
import { computed, nextTick, onBeforeUnmount, onMounted, provide, ref } from 'vue'
import ApiView from '@/components/testeurs/ApiView.vue'
import CallView from '@/components/testeurs/CallView.vue'
import { run } from '@/components/testeurs/run'
import AppLayout from '@/layouts/AppLayout.vue'

const params = new URLSearchParams(window.location.search)
const VIEWS = [['appel', 'Appel de test'], ['api', 'API des sources']]
const vue = ref(params.get('vue') === 'api' || (!params.get('vue') && params.get('source_id')) ? 'api' : 'appel')
function setView(v) {
    vue.value = v
    const u = new URL(window.location.href)
    u.searchParams.set('vue', v)
    if (v !== 'api') u.searchParams.delete('source_id')
    window.history.replaceState(window.history.state, '', u)
}
// Un appel de test en cours se voit depuis la vue API : compteur .n du kit (« 1 »), seulement hors de la vue Appel, qui le
// montre déjà (N8, D12)
const calling = computed(() => !!run.current && !run.current.ended)

// ─── États (contrôles ui:check et captures ; jamais en production) ──────────
// Chaque vue remplit son registre ; les noms « appel-… » ouvrent la vue Appel, « api-… » la vue API.
const registry = { call: {}, api: {}, reset: {}, softphoneOff: ref(false) }
provide('testeursStates', registry)
if (import.meta.env.DEV) {
    const STATES = [
        'appel-chargement', 'appel-erreur-comptes', 'appel-relecture-erreur', 'appel-sip-erreur', 'appel-sans-compte', 'appel-aucun-libre', 'appel-repos',
        'appel-sans-softphone', 'appel-micro-refuse', 'appel-softphone-occupe', 'appel-raccourcis-indisponibles', 'appel-numero-interdit',
        'appel-confirmer-transfert', 'appel-connexion', 'appel-en-cours', 'appel-en-ligne', 'appel-agent-ia', 'appel-etape-inconnue',
        'appel-plusieurs-serveur', 'appel-refuse', 'appel-termine', 'appel-encore-ouvert', 'appel-repris', 'appel-orphelin',
        'appel-vue-api-en-cours', 'appel-suivi-erreur', 'appel-canaux', 'appel-historique-plein', 'appel-stockage-indisponible', 'appel-effacer',
        'api-chargement', 'api-erreur-sources', 'api-sans-source', 'api-repos', 'api-source-fingerprint', 'api-ip-invalide', 'api-fingerprint-trop-long',
        'api-envoi', 'api-200-nouveau', 'api-200-en-cours', 'api-401', 'api-422', 'api-503', 'api-non-json', 'api-injoignable', 'api-historique-plein', 'api-effacer',
    ]
    const until = async (ok) => {
        for (let i = 0; i < 100 && !ok(); i++) await new Promise((r) => setTimeout(r, 30))
    }
    async function setState(name) {
        Object.values(registry.reset).forEach((f) => f())
        if (name === 'appel-vue-api-en-cours') {
            setView('appel')
            await nextTick()
            await until(() => registry.call['appel-en-cours'])
            registry.call['appel-en-cours']()
            setView('api')
            await nextTick()
            await until(() => registry.api['api-repos'])
            registry.api['api-repos']()
            return nextTick()
        }
        const api = name.startsWith('api-')
        setView(api ? 'api' : 'appel')
        await nextTick()
        const reg = api ? registry.api : registry.call
        await until(() => reg[name])
        await reg[name]()
        await nextTick()
        await new Promise((r) => setTimeout(r, 60))
    }
    onMounted(() => {
        window.__uiStates = STATES
        window.__uiSetState = setState
    })
    onBeforeUnmount(() => {
        delete window.__uiStates
        delete window.__uiSetState
        run.frozen = false
    })
}
</script>

<template>
    <Head title="Testeurs" />
    <AppLayout>
        <div class="ui-page">
            <!-- En-tête identique dans les deux vues : le lien propre à chaque vue est dans le titre de son bloc (N6) -->
            <div class="ui-head">
                <h1 class="ui-h1">Testeurs</h1>
            </div>
            <div class="ui-seg ui-views" role="tablist" aria-label="Vues">
                <button v-for="[k, l] in VIEWS" :key="k" type="button" role="tab" :aria-selected="vue === k" :class="vue === k && 'on'" @click="setView(k)">
                    {{ l }}<span v-if="k === 'appel' && calling && vue !== 'appel'" class="n" title="1 appel de test en cours">1</span>
                </button>
            </div>
            <KeepAlive>
                <CallView v-if="vue === 'appel'" key="appel" />
                <ApiView v-else key="api" />
            </KeepAlive>
        </div>
    </AppLayout>
</template>
