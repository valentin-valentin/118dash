<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import { ChevronRight } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import DegradedCallsDialog from '@/components/DegradedCallsDialog.vue'
import AudioBar from '@/components/kit/AudioBar.vue'
import FilterPills from '@/components/kit/FilterPills.vue'
import MonthStepper from '@/components/kit/MonthStepper.vue'
import Notice from '@/components/kit/Notice.vue'
import ScrollBox from '@/components/kit/ScrollBox.vue'
import { gapTone, isNil } from '@/components/kit/table'
import { useFilters } from '@/composables/useFilters'
import { readParam, writeParam } from '@/composables/useUrlParam'
import { dayTime, loadError } from '@/lib/format'
import { agentFull } from '@/lib/calls'

/**
 * Qualité audio du mois : score moyen et répartition par niveau, par plateforme ; derniers appels dégradés
 * et agents avec le plus de dégradés. Clic sur un appel ou un agent : les appels dégradés avec leurs enregistrements.
 * Dégradé : score inférieur à 3,1 sur 4,4.
 */
const nf = (n, dec = 0) => (n == null || Number.isNaN(n) ? '—' : Number(n).toLocaleString('fr-FR', { minimumFractionDigits: dec, maximumFractionDigits: dec }))
// Espace insécable ordinaire dans une phrase : l'espace fine de fr-FR n'a presque pas de chasse hors des chiffres tabulaires
const nb = (t) => String(t).replace(/\u202f/g, '\u00a0')
const pc = (v, d = 1) => (v == null ? '—' : `${nf(v, d)} %`)
// Écart signé, 1 décimale pour une part (« +0,4 pt »), 2 pour un score (« −0,04 ») ; rien si l'une des deux valeurs manque
const signed = (v, d, unit = '') => (v == null ? '' : `${Math.abs(v) < 0.5 * 10 ** -d ? '' : v > 0 ? '+' : '−'}${nf(Math.abs(v), d)}${unit}`)
const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
const now = new Date()

const FIELDS = [
    { k: 'source_id', label: 'Source', opt: 'sources', groups: true },
    { k: 'provider_id', label: 'Provider', opt: 'providers' },
    { k: 'company_id', label: 'Company', opt: 'companies' },
    { k: 'brand_name', label: 'Marque', opt: 'brands', search: true },
    { k: 'carrier', label: 'Opérateur', opt: 'carriers' },
    // Centre d'après le nom de l'agent (config/callcenters.php), comme la colonne Centre
    { k: 'center', label: 'Centre', opt: 'centers' },
    { k: 'agent_name', label: 'Agent', opt: 'agents', search: true },
]
const { filters: f } = useFilters(
    {
        month: `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`,
        source_id: [], provider_id: [], company_id: [], brand_name: [], carrier: [], center: [], agent_name: [],
    },
    () => load(),
)
const options = reactive({ sources: [], providers: [], companies: [], brands: [], carriers: [], centers: [], agents: [] })

const report = ref(null)
const loading = ref(false)
const error = ref(null)
// Heure du dernier chargement réussi, dite dans le message d'échec d'une mise à jour (comme Dashboard et Live)
const loadedAt = ref(null)
const get = (url) => fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then((r) => {
    if (!r.ok) throw new Error(`HTTP ${r.status}`)
    return r.json()
})
function qs() {
    const p = new URLSearchParams({ month: f.month })
    FIELDS.forEach((fd) => f[fd.k].length && p.set(fd.k, f[fd.k].join(',')))
    return p.toString()
}
let seq = 0
// En cas d'échec, les derniers chiffres reçus restent affichés, avec le message et « Réessayer »
async function load() {
    const n = ++seq
    loading.value = true
    try {
        const r = await get(`/data/audio-quality?${qs()}`)
        if (n !== seq) return
        report.value = r
        loadedAt.value = Date.now()
        error.value = null
    } catch (e) {
        if (n !== seq) return
        error.value = e.message
    }
    loading.value = false
}
onMounted(async () => {
    load()
    Object.assign(options, await get('/data/dashboard/filter-options').catch(() => ({})))
})

// Bornes exactes dans l'infobulle de l'en-tête : la borne basse comprise, la haute exclue
const LEVELS = [
    { k: 'excellent', label: 'Excellent', range: '≥ 4,3', tip: 'Score de 4,3 et plus' },
    { k: 'very_good', label: 'Très bon', range: '4,0–4,3', tip: 'Score de 4,0 à moins de 4,3' },
    { k: 'fair', label: 'Correct', range: '3,6–4,0', tip: 'Score de 3,6 à moins de 4,0' },
    { k: 'poor', label: 'Médiocre', range: '3,1–3,6', tip: 'Score de 3,1 à moins de 3,6' },
    { k: 'bad', label: 'Dégradé', range: '< 3,1', tip: 'Score inférieur à 3,1' },
]
const prevMonthName = computed(() => {
    // Seulement s'il y a des mesures le mois précédent (sinon aucun écart n'est affiché)
    const m = report.value?.prev_month
    const p = report.value?.platforms ?? {}
    return m && Object.values(p).some((x) => x.prev?.measured) ? MONTHS[Number(m.slice(5, 7)) - 1] : ''
})
const quality = computed(() => {
    const p = report.value?.platforms
    if (!p) return null
    const sumOf = (list, f) => list.reduce((a, x) => a + (f(x) ?? 0), 0)
    const row = (name, list) => {
        const measured = sumOf(list, (x) => x.measured)
        const eligible = sumOf(list, (x) => x.eligible)
        const sum = sumOf(list, (x) => x.sum)
        // Mois précédent, au même rang de jour : écart du score (2 décimales) et de la part de dégradés (en points)
        const pm = sumOf(list, (x) => x.prev?.measured)
        const mos = measured ? sum / measured : null
        const pmos = pm ? sumOf(list, (x) => x.prev?.sum) / pm : null
        const bad = sumOf(list, (x) => x.levels.bad)
        const badPct = measured ? (bad / measured) * 100 : null
        const pBadPct = pm ? (sumOf(list, (x) => x.prev?.bad) / pm) * 100 : null
        return {
            name,
            pf: list.length === 1 ? (list[0] === p.selfhosted ? 'ours' : 'theirs') : '',
            n: measured,
            mos: mos == null ? '—' : nf(mos, 2),
            mosD: mos != null && pmos != null ? signed(Number(nf(mos, 2).replace(',', '.')) - Number(nf(pmos, 2).replace(',', '.')), 2) : '',
            // Couleur de l'écart : règle commune du kit (gapTone, 03/12) : score en baisse de 10 % ou plus en rouge, jamais de vert
            mosT: mos != null && pmos != null ? gapTone('bad-down', mos, pmos) : '',
            measured: nf(measured),
            coverage: eligible ? `${pc((measured / eligible) * 100)} des appels avec agent` : '',
            levels: LEVELS.map((l) => {
                const n = sumOf(list, (x) => x.levels[l.k])
                const share = measured ? pc((n / measured) * 100) : ''
                // Dégradés : l'écart de leur part, en points, rouge à partir de +2 pt (gapTone, sur les parts arrondies comme l'écart écrit)
                const cmp = l.k === 'bad' && badPct != null && pBadPct != null
                const r1 = (z) => Math.round(z * 10) / 10
                return { k: l.k, v: nf(n), c: share, dc: cmp ? signed(badPct - pBadPct, 1, ' pt') : '', dt: cmp ? gapTone('bad-up', r1(badPct), r1(pBadPct), { pt: true }) : '' }
            }),
            degraded: bad,
        }
    }
    const all = row('Total', [p.voxnode, p.selfhosted])
    return {
        empty: !all.n,
        degradedCount: all.degraded,
        // Même ordre que partout : Total, Notre serveur, Voxnode
        rows: [all, row('Notre serveur', [p.selfhosted]), row('Voxnode', [p.voxnode])],
        calls: (report.value.degraded_calls ?? []).map((c) => ({ id: c.id, at: dayTime(c.called_at), agent: agentFull(c.agent) ?? '—', center: c.center || '', brand: c.brand || '—', platform: c.platform === 'selfhosted' ? 'Notre serveur' : 'Voxnode', pf: c.platform === 'selfhosted' ? 'ours' : 'theirs', mos: nf(c.mos, 1), loss: pc(c.loss_pct), jitter: c.jitter_ms == null ? '—' : `${c.jitter_ms} ms`, rtt: c.rtt_ms == null ? '—' : `${c.rtt_ms} ms` })),
        // Part de dégradés sous le nombre, comme Par plateforme
        agents: (report.value.agents ?? []).map((a) => ({ agent: a.agent, label: agentFull(a.agent), center: a.center || '', mos: a.mos == null ? '—' : nf(a.mos, 2), degraded: nf(a.degraded), measured: nf(a.measured), pct: `${pc((a.degraded / a.measured) * 100)} des mesurés` })),
    }
})

// Appels dégradés avec leurs enregistrements : tous, ceux d'un agent, ou un appel précis
const dialogOpen = ref(false)
const dialog = ref(null)
const dialogInitial = ref({})
function openDegraded(initial = {}) {
    dialogInitial.value = initial
    dialogOpen.value = true
}
// Lien copié de la fenêtre (?appel=, posé par la fenêtre) : elle se rouvre sur cet appel
onMounted(() => {
    const id = readParam('appel')
    if (id && /^\d+$/.test(id)) openDegraded({ callId: Number(id) })
    else if (id) writeParam('appel', null)
})
// ─── États de la page, pour les contrôles et les captures (ui:check, ui:shots) : développement seulement ─────────
// Rien n'est écrit : les états posent des filtres (relus au serveur) ou des valeurs locales (chargement, erreur).
// Mois sans mesure (vide) : chargement et erreur seulement.
if (import.meta.env.DEV) {
    const sleep = (ms) => new Promise((r) => setTimeout(r, ms))
    const until = async (ok, ms = 60000) => { for (let t = 0; !ok(); t += 50) { if (t > ms) throw new Error('délai dépassé'); await sleep(50) } }
    const ready = () => until(() => report.value && !loading.value)
    const settle = async () => { await sleep(400); await ready(); await nextTick() }
    const dlg = async (initial = {}) => { await ready(); openDegraded(initial); await nextTick(); await until(() => dialog.value && !dialog.value.loading); await nextTick() }
    const STATES = {
        chargement: async () => { await ready(); seq++; report.value = null; loading.value = true; await nextTick() },
        erreur: async () => { await ready(); seq++; report.value = null; error.value = 'HTTP 500'; await nextTick() },
        rechargement: async () => { await ready(); seq++; loading.value = true; await nextTick() },
        'erreur-rechargement': async () => { await ready(); seq++; error.value = 'HTTP 500'; await nextTick() },
        filtres: async () => { await ready(); f.agent_name = [report.value.agents?.[0]?.agent ?? 'dedi001']; await settle() },
        'filtres-vide': async () => { await ready(); f.agent_name = ['aucun-agent-de-ce-nom']; await settle() },
        'fenetre-agent': async () => { await dlg({ agent: report.value.agents?.[0]?.agent }) },
        'fenetre-pires-scores': async () => { await dlg(); dialog.value.setSort('worst'); await sleep(100); await until(() => !dialog.value.loading) },
        'fenetre-chargement': async () => { await dlg(); dialog.value.setState({ calls: [], loading: true }) },
        'fenetre-erreur': async () => { await dlg(); dialog.value.setState({ calls: [], error: 'HTTP 500' }) },
        'fenetre-erreur-suite': async () => { await dlg(); dialog.value.setState({ error: 'HTTP 500' }) },
        'fenetre-vide': async () => { await dlg({ agent: 'aucun-agent-de-ce-nom' }) },
    }
    const names = computed(() => (report.value && !quality.value?.empty ? Object.keys(STATES) : ['chargement', 'erreur']))
    onMounted(() => {
        window.__uiStates = names.value
        window.__uiSetState = async (name) => { await STATES[name](); await nextTick() }
    })
    // La liste dépend des données reçues : relue à chaque chargement
    watch(names, (n) => { window.__uiStates = n })
    onBeforeUnmount(() => {
        delete window.__uiStates
        delete window.__uiSetState
    })
}
</script>

<template>
    <Head title="Qualité" />
    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <h1 class="ui-h1">Qualité</h1>
                <MonthStepper v-model="f.month" />
                <div class="ui-head-aside" />
            </div>

            <FilterPills :filters="f" :fields="FIELDS" :options="options" :duration="false" />

            <!-- Le code d'erreur (« HTTP 500 ») en infobulle seulement -->
            <div v-if="error" :title="`Erreur : ${error}`"><Notice tone="error" :text="loadError(report && loadedAt)" action="Réessayer" :busy="loading" :closable="false" @act="load" /></div>

            <template v-if="report || !error">
                <section class="ui-block">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Par plateforme</h2>
                        <span class="ui-sec-sub">score audio sur 4,4{{ prevMonthName ? ` · vs ${prevMonthName}, à jour égal` : '' }}</span>
                    </div>
                    <div class="ui-card" :class="loading && 'ui-dim'">
                        <ScrollBox>
                        <!-- Mêmes largeurs que Agents avec le plus de dégradés : Score moyen et Mesurés au même endroit (T10) -->
                        <table class="ui-table qgrid">
                            <colgroup><col class="q1" /><col class="q2" /><col class="q3" /><col v-for="l in LEVELS" :key="l.k" /></colgroup>
                            <thead><tr><th class="l">Plateforme</th><th title="Score audio moyen des appels mesurés ; dessous, l'écart avec le mois précédent">Score moyen</th><th title="Appels mesurés par le softphone ; dessous, leur part des appels où un agent a été en ligne au moins 5 s">Mesurés</th><th v-for="(l, i) in LEVELS" :key="l.k" :class="i === 0 && 'gs'" :title="l.tip"><span class="nw">{{ l.label }}</span> <span class="th-r nw">{{ l.range }}</span></th></tr></thead>
                            <tbody v-if="!quality"><tr v-for="n in 3" :key="n"><td :colspan="LEVELS.length + 3"><div class="ui-sk" /></td></tr></tbody>
                            <tbody v-else-if="quality.empty"><tr><td :colspan="LEVELS.length + 3" class="l empty">Aucun appel mesuré sur cette période.</td></tr></tbody>
                            <tbody v-else>
                                <tr v-for="(r, ri) in quality.rows" :key="r.name" :class="ri === 0 ? 'r-total' : 'r-plain'">
                                    <!-- Plateforme : carré de couleur puis le nom, comme Live et la fiche d'appel -->
                                    <td class="l"><span class="lbl"><i v-if="r.pf" class="ui-pf" :class="r.pf" />{{ r.name }}</span></td>
                                    <td :class="isNil(r.mos) && 'zero'"><div class="v">{{ r.mos }}</div><div class="d" :class="r.mosT" :data-gap="r.mosD ? 'bad-down' : null">{{ r.mosD }}</div></td>
                                    <td :class="isNil(r.measured) && 'zero'"><div class="v">{{ r.measured }}</div><div class="d">{{ r.coverage }}</div></td>
                                    <td v-for="(l, i) in r.levels" :key="l.k" :class="[i === 0 && 'gs', isNil(l.v) && 'zero']"><div class="v" :class="l.k === 'bad' && !isNil(l.v) && 'ui-neg'">{{ l.v }}</div><div class="d">{{ l.c }}<template v-if="l.dc">{{ l.c ? ' · ' : '' }}<span :class="l.dt" data-gap="bad-up">{{ l.dc }}</span></template></div></td>
                                </tr>
                            </tbody>
                        </table>
                        </ScrollBox>
                    </div>
                </section>

                <section class="ui-block">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Derniers appels dégradés</h2>
                        <div class="ui-sec-tools">
                            <button v-if="quality?.degradedCount" type="button" class="ui-more" data-shot="degrades" @click="openDegraded()">Les {{ nb(nf(quality.degradedCount)) }} appels dégradés, avec les enregistrements<ChevronRight :size="14" :stroke-width="2" /></button>
                        </div>
                    </div>
                    <div class="ui-card" :class="loading && 'ui-dim'" :data-shot="quality?.calls.length ? 'appel' : undefined" data-shot-click="tbody tr.r-link >> nth=0">
                        <ScrollBox>
                        <table class="ui-table">
                            <thead><tr><th class="l">Date</th><th class="l">Agent</th><th class="l">Plateforme</th><th class="l">Marque</th><th>Score</th><th class="gs" title="Paquets perdus à la réception">Pertes</th><th title="Gigue la plus forte de l'appel">Gigue</th><th title="Temps d'aller-retour moyen (latence)">Aller-retour</th></tr></thead>
                            <tbody v-if="!quality"><tr v-for="n in 3" :key="n"><td colspan="8"><div class="ui-sk" /></td></tr></tbody>
                            <tbody v-else-if="!quality.calls.length"><tr><td colspan="8" class="l empty">Aucun appel dégradé.</td></tr></tbody>
                            <tbody v-else>
                                <tr v-for="c in quality.calls" :key="c.id" class="r-link" title="Écouter et voir le détail" @click="openDegraded({ callId: c.id })">
                                    <td class="l ui-muted"><div class="v">{{ c.at }}</div></td>
                                    <!-- Agent et son centre dessous en gris, comme Appels (conventions) -->
                                    <td class="l"><div class="v">{{ c.agent }}</div><div class="d">{{ c.center }}</div></td>
                                    <td class="l"><div class="v"><i class="ui-pf" :class="c.pf" />{{ c.platform }}</div></td>
                                    <td class="l" :class="isNil(c.brand) && 'zero'"><div class="v">{{ c.brand }}</div></td>
                                    <!-- Liste de dégradés seulement : le rouge n'y distinguerait rien (D18) -->
                                    <td><div class="v">{{ c.mos }}</div></td>
                                    <td class="gs" :class="isNil(c.loss) && 'zero'"><div class="v">{{ c.loss }}</div></td>
                                    <td :class="isNil(c.jitter) && 'zero'"><div class="v">{{ c.jitter }}</div></td>
                                    <td :class="isNil(c.rtt) && 'zero'"><div class="v">{{ c.rtt }}</div></td>
                                </tr>
                            </tbody>
                        </table>
                        </ScrollBox>
                    </div>
                </section>

                <section class="ui-block">
                    <!-- Classés au nombre de dégradés (qui suit le volume) : le titre dit ce classement, pas « les plus touchés » (O7) -->
                    <!-- Tous les agents : la fenêtre des appels dégradés (tous les agents, triables) -->
                    <div class="ui-sec">
                        <h2 class="ui-h2">Agents avec le plus de dégradés</h2>
                        <div class="ui-sec-tools">
                            <button v-if="quality?.agents.length" type="button" class="ui-more" @click="openDegraded()">Tous les agents<ChevronRight :size="14" :stroke-width="2" /></button>
                        </div>
                    </div>
                    <!-- Carte ajustée au tableau : Dégradés juste après Mesurés, pas au bord droit de la page (900 px de vide) -->
                    <div class="ui-card fit" :class="loading && 'ui-dim'" :data-shot="quality?.agents.length ? 'agent' : undefined" data-shot-click="tbody tr.r-link >> nth=0">
                        <ScrollBox>
                        <table class="ui-table qgrid">
                            <colgroup><col class="q1" /><col class="q2" /><col class="q3" /><col class="q4" /></colgroup>
                            <!-- Même ordre et mêmes mots que Par plateforme : Score moyen, Mesurés, puis les dégradés avec leur part dessous -->
                            <thead><tr><th class="l">Agent</th><th title="Score audio moyen des appels mesurés de l'agent">Score moyen</th><th>Mesurés</th><th class="gs" title="Appels dégradés de l'agent (score inférieur à 3,1) ; dessous, leur part de ses appels mesurés">Dégradés</th></tr></thead>
                            <tbody v-if="!quality"><tr v-for="n in 3" :key="n"><td colspan="4"><div class="ui-sk" /></td></tr></tbody>
                            <tbody v-else-if="!quality.agents.length"><tr><td colspan="4" class="l empty">Aucun agent avec un appel dégradé.</td></tr></tbody>
                            <tbody v-else>
                                <tr v-for="a in quality.agents" :key="a.agent" class="r-link" :title="`Voir les appels dégradés de ${a.label}`" @click="openDegraded({ agent: a.agent })">
                                    <!-- Agent et son centre dessous en gris, comme Derniers appels dégradés -->
                                    <td class="l"><div class="v lbl">{{ a.label }}</div><div class="d">{{ a.center }}</div></td>
                                    <td :class="isNil(a.mos) && 'zero'"><div class="v">{{ a.mos }}</div></td>
                                    <td><div class="v">{{ a.measured }}</div></td>
                                    <td class="gs"><div class="v">{{ a.degraded }}</div><div class="d">{{ a.pct }}</div></td>
                                </tr>
                            </tbody>
                        </table>
                        </ScrollBox>
                    </div>
                </section>
            </template>
        </div>
        <DegradedCallsDialog ref="dialog" v-model:open="dialogOpen" :filters="f" :initial="dialogInitial" />
        <AudioBar />
    </AppLayout>
</template>

<style scoped>
.th-r { color: var(--tx-4); font-weight: 400; }
.nw { white-space: nowrap; }
/* Par plateforme et Agents avec le plus de dégradés : les trois premières colonnes de même largeur, Dégradés au bord droit des deux */
.qgrid { table-layout: fixed; }
.qgrid .q1 { width: 150px; }
.qgrid .q2 { width: 110px; }
.qgrid .q3 { width: 210px; }
.qgrid .q4 { width: 170px; }
@media (max-width: 900px) {
    .qgrid { table-layout: auto; }
    .qgrid col { width: auto !important; }
}
</style>
