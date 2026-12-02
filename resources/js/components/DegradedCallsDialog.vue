<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import CallSheet from '@/components/calls/CallSheet.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import SearchField from '@/components/kit/SearchField.vue'
import SelectField from '@/components/kit/SelectField.vue'
import { useUrlParam } from '@/composables/useUrlParam'
import { dayTime, plural } from '@/lib/format'
import { agentFull } from '@/lib/calls'

/**
 * Appels dégradés du mois (score < 3,1), dans une fenêtre du kit : la liste à gauche (mêmes filtres que la page, plus
 * plateforme, agent et tri), la fiche de l'appel choisi à droite (components/calls/CallSheet.vue : déroulé, écoute, durées,
 * appelant, numéro appelé, qualité et score). Au-dessus de la fiche, ce qu'elle ne montre pas : cause probable, paquets perdus,
 * codec et nombre de mesures. Le lecteur est la barre commune (kit/AudioBar.vue, posée par la page).
 *
 * @prop {Boolean} open
 * @prop {Object}  filters  filtres de la page (mois, marques, agents...)
 * @prop {Object}  initial  { agent?, callId? } : filtre ou appel à ouvrir directement
 * @emits update:open
 */
const props = defineProps({
    open: Boolean,
    filters: { type: Object, default: () => ({}) },
    initial: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['update:open'])
const shown = computed({ get: () => props.open, set: (v) => emit('update:open', v) })

const platform = ref('')
const agent = ref('')
const sort = ref('recent')
const calls = ref([])
const total = ref(0)
const page = ref(1)
const lastPage = ref(1)
const loading = ref(false)
// Liste refaite (ouverture, filtre, ordre) : l'ancienne est atténuée et le sous-titre attend le nouveau compte
const reloading = ref(false)
const error = ref(null)
const selectedId = ref(null)
const selected = computed(() => calls.value.find((c) => c.id === selectedId.value) ?? null)
// Liste filtrée sur un agent et dont tous les appels sont les siens
const oneAgent = computed(() => !!agent.value.trim() && calls.value.length > 0 && calls.value.every((c) => c.agent === calls.value[0].agent))
// Date du jour à Paris (AAAA-MM-JJ), pour la fiche
const today = new Intl.DateTimeFormat('fr-CA', { timeZone: 'Europe/Paris', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date())

// Mêmes filtres que la page, au format attendu par l'API (listes séparées par des virgules)
function params(p) {
    const query = new URLSearchParams()
    for (const [key, value] of Object.entries(props.filters)) {
        if (Array.isArray(value) ? value.length : value !== '' && value !== false && value !== null && value !== undefined) {
            query.set(key, Array.isArray(value) ? value.join(',') : String(value))
        }
    }
    if (platform.value) query.set('platform', platform.value)
    if (agent.value.trim()) query.set('agent', agent.value.trim())
    query.set('sort', sort.value)
    query.set('page', p)
    return query
}

let seq = 0
let pinned = null
async function load(reset = true) {
    const n = ++seq
    loading.value = true
    reloading.value = reset
    error.value = null
    try {
        const p = reset ? 1 : page.value + 1
        const res = await fetch(`/data/audio-quality/degraded?${params(p)}`, { headers: { Accept: 'application/json' } })
        if (!res.ok) throw new Error(`HTTP ${res.status}`)
        const json = await res.json()
        if (n !== seq) return
        calls.value = reset ? json.data : [...calls.value, ...json.data]
        total.value = json.total
        page.value = json.current_page
        lastPage.value = json.last_page
        // Appel demandé à l'ouverture (rangée cliquée, lien copié) : gardé même s'il n'est pas dans la première page
        if (reset && !calls.value.some((c) => c.id === selectedId.value) && !(pinned && pinned === selectedId.value)) selectedId.value = calls.value[0]?.id ?? null
        pinned = null
    } catch (e) {
        if (n !== seq) return
        // Liste à refaire (filtre, ordre) : l'ancienne ne correspond plus, elle est retirée
        if (reset) calls.value = []
        error.value = e.message
    }
    loading.value = false
    reloading.value = false
}

// Ouverture : on repart des réglages demandés (agent cliqué, appel cliqué)
watch(
    () => props.open,
    (open) => {
        if (!open) return
        // Même plateforme que le filtre de la page, s'il y en a un ; la liste d'une autre ouverture est retirée
        opening = true
        platform.value = props.filters.platform ?? ''
        sort.value = 'recent'
        agent.value = props.initial.agent ?? ''
        selectedId.value = props.initial.callId ?? null
        pinned = selectedId.value
        calls.value = []
        total.value = 0
        load()
        nextTick(() => (opening = false))
    },
    { immediate: true },
)
// L'appel montré est dans l'adresse (?appel=) : un lien copié ou un rechargement rouvre la fenêtre sur lui (Quality.vue)
useUrlParam('appel', () => (props.open ? selectedId.value : null))
// Réglages posés à l'ouverture : déjà dans le premier chargement (pas de second chargement 300 ms plus tard)
let opening = false
let searchTimer = null
watch([platform, sort], () => props.open && !opening && load())
watch(agent, () => {
    if (opening) return
    clearTimeout(searchTimer)
    searchTimer = setTimeout(() => props.open && load(), 300)
})

// ─── Affichage ────────────────────────────────────────────────────────────────
const PLATFORMS = { selfhosted: 'Notre serveur', voxnode: 'Voxnode' }
const SORTS = [{ value: 'recent', label: "Plus récents d'abord" }, { value: 'worst', label: "Pires scores d'abord" }]
const monthLabel = computed(() => {
    const m = props.filters.month
    const date = m ? new Date(Number(m.slice(0, 4)), Number(m.slice(5, 7)) - 1, 1) : new Date()
    return date.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' })
})
const num = (v) => (v === null || v === undefined ? '—' : new Intl.NumberFormat('fr-FR').format(v))
const score = (v) => (v == null ? '—' : Number(v).toLocaleString('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }))

// Cause probable : la mesure la plus hors norme
function cause(c) {
    const n = c.network
    if (!n) return 'détail réseau indisponible'
    const parts = []
    // La mesure seulement : sa valeur est dans la fiche, sous Qualité audio (pas de chiffre répété)
    if (n.loss_pct >= 2) parts.push('pertes de paquets')
    if (n.jitter_max_ms >= 40) parts.push('gigue')
    if (n.rtt_avg_ms >= 250) parts.push('aller-retour')
    return parts.length ? parts.join(', ') : 'aucune mesure réseau hors norme'
}

// Pour les états déclarés par la page (captures et contrôles, développement seulement) : rien n'est écrit
defineExpose({
    get loading() { return loading.value },
    setSort: (v) => (sort.value = v),
    setState: (st) => {
        if ('calls' in st) calls.value = st.calls
        if ('loading' in st) loading.value = st.loading
        if ('error' in st) error.value = st.error
        if ('calls' in st && !st.calls.length) selectedId.value = null
    },
})
</script>

<template>
    <DetailDialog v-model:open="shown" fit wide link :title="`Appels dégradés · ${monthLabel}`" :sub="reloading ? 'Chargement des appels…' : `${plural(total, 'appel')}${agent.trim() ? ` de ${agent.trim()}` : ''} avec un score inférieur à 3,1, mêmes filtres que la page`">
        <div class="dg">
            <div class="dg-tools">
                <div class="ui-seg" role="group" aria-label="Plateforme">
                    <button v-for="(label, key) in { '': 'Toutes', selfhosted: 'Notre serveur', voxnode: 'Voxnode' }" :key="key" type="button" :class="platform === key && 'on'" @click="platform = key">{{ label }}</button>
                </div>
                <SearchField v-model="agent" placeholder="Agent (dedi014, prepose…)" label="Filtrer par agent" width="200px" />
                <SelectField v-model="sort" :options="SORTS" label="Ordre" width="190px" />
            </div>
            <div class="ui-split dg-split">
                <!-- Liste -->
                <div class="dg-list" :class="reloading && calls.length && 'ui-dim'">
                    <table class="ui-table">
                        <thead><tr><th class="l">Appel</th><th>Score</th></tr></thead>
                        <tbody v-if="error && !calls.length"><tr class="r-plain"><td colspan="2" class="l empty"><span class="ui-neg">Impossible de charger les appels.</span> <button type="button" class="ui-lnk" @click="load()">Réessayer</button></td></tr></tbody>
                        <tbody v-else-if="loading && !calls.length"><tr v-for="n in 8" :key="n" class="r-plain"><td colspan="2"><div class="ui-sk" /></td></tr></tbody>
                        <tbody v-else-if="!calls.length"><tr class="r-plain"><td colspan="2" class="l empty">Aucun appel dégradé.</td></tr></tbody>
                        <tbody v-else>
                            <tr v-for="c in calls" :key="c.id" class="r-link" :class="selectedId === c.id && 'r-sel'" @click="selectedId = c.id">
                                <!-- Liste d'un seul agent : la marque en tête (l'agent serait répété sur chaque rangée, N15) -->
                                <td class="l" :title="c.agent || undefined"><div class="lbl">{{ (oneAgent ? c.brand : agentFull(c.agent)) || '—' }}</div><div class="sub">{{ dayTime(c.called_at) }} · <i class="ui-pf" :class="c.platform === 'selfhosted' ? 'ours' : 'theirs'" />{{ PLATFORMS[c.platform] }}</div></td>
                                <td><div class="v">{{ score(c.mos) }}</div></td>
                            </tr>
                        </tbody>
                    </table>
                    <!-- Échec de « Afficher plus » : la liste déjà chargée reste -->
                    <div v-if="error && calls.length" class="dg-more"><span class="ui-neg">Impossible de charger la suite.</span> <button type="button" class="ui-lnk" @click="load(false)">Réessayer</button></div>
                    <div v-else-if="page < lastPage && !error" class="dg-more">
                        <button type="button" class="ui-btn" :disabled="loading" @click="load(false)">{{ loading ? 'Chargement…' : `Afficher plus (${num(total - calls.length)} restants)` }}</button>
                    </div>
                </div>

                <!-- Fiche de l'appel choisi -->
                <div class="dg-sheet">
                    <!-- Pendant le chargement : un squelette, jamais un volet blanc -->
                    <div v-if="!selectedId && loading" class="dg-none"><div v-for="n in 6" :key="n" class="ui-sk" /></div>
                    <p v-else-if="!selectedId" class="ui-note dg-none">{{ error ? '' : calls.length ? 'Choisissez un appel.' : '' }}</p>
                    <template v-else>
                        <!-- Titre de section comme ceux de la fiche (Déroulé, Qualité audio…) ; appel hors de la liste chargée (lien) : la fiche seule -->
                        <template v-if="selected">
                        <h4 class="ui-dlg-h4 dg-h4">Diagnostic</h4>
                        <dl class="ui-facts dg-facts">
                            <div><dt>Cause probable</dt><dd>{{ cause(selected) }}</dd></div>
                            <template v-if="selected.network">
                                <!-- Les nombres de paquets ; leur part (« 0,8 % à la réception ») est dans la fiche, sous Qualité audio -->
                                <div><dt>Paquets</dt><dd>{{ num(selected.network.packets_received) }} reçus, {{ num(selected.network.packets_lost) }} perdus</dd></div>
                                <div><dt>Codec</dt><dd :class="!selected.network.codec && 'nil'">{{ selected.network.codec ?? '—' }} · {{ num(selected.network.samples) }} mesures</dd></div>
                            </template>
                        </dl>
                        </template>
                        <CallSheet :id="selectedId" :key="selectedId" :centers="[]" :today="today" />
                    </template>
                </div>
            </div>
        </div>
    </DetailDialog>
</template>

<style scoped>
.dg { width: min(1240px, calc(100vw - 48px)); }
.dg-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; padding: 12px 20px; }
.dg-split { grid-template-columns: 320px minmax(0, 1fr); height: min(760px, calc(100vh - 300px)); }
.dg-list .ui-table th { top: 0; }
.dg-more { padding: 12px 20px; }
.dg-h4 { padding: 18px 20px 0; }
.dg-facts { --facts-lw: 120px; padding: 0 20px; }
.dg-none { padding: 28px 20px; }
@media (max-width: 900px) {
    .dg { width: auto; }
    .dg-tools { padding: 12px 14px; }
    .dg-split { grid-template-columns: minmax(0, 1fr); height: auto; }
    .dg-split > * { overflow: visible; }
    .dg-list { max-height: 320px; overflow-y: auto !important; border-bottom: 1px solid var(--line); }
    .dg-h4, .dg-facts, .dg-more { padding-left: 14px; padding-right: 14px; }
}
</style>
