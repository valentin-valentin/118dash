<script setup>
/**
 * Vue Assignations de la page Numéros : qui a reçu quels numéros sur la période (synthèse par source), puis le journal.
 * Un numéro cherché (ou « Tout voir » depuis sa fiche) montre tout son historique, période ignorée.
 */
import { computed, inject, onMounted, reactive, ref, watch } from 'vue'
import ListTable from '@/components/kit/ListTable.vue'
import ModelTable from '@/components/kit/ModelTable.vue'
import SearchField from '@/components/kit/SearchField.vue'
import Notice from '@/components/kit/Notice.vue'
import { PLATFORMS, deletedOn, delta, dt, endAt, fmtNum, getJson, hm, minutes, nf, qs, span } from '@/lib/numeros'
import { until } from '@/lib/marques'
import { useCmpLabel } from '@/components/numeros/period'
import EntityName from '@/components/kit/EntityName.vue'
import PcTags from '@/components/sources/PcTags.vue'
import { ent } from '@/lib/entityColor'

const { f, act, tick, byNumber, today, thisWeek } = inject('numeros')
const current = ref(false)
const sort = ref({ k: 'start', dir: 'desc' })
const page = ref(1)
const perPage = ref(50)
const list = reactive({ rows: null, pager: null, busy: false, error: '' })
const sum = reactive({ data: null, error: '' })

const params = computed(() => ({
    period: f.period, date: f.date, week: f.week, month: f.month, q: f.nlog ? '' : f.q.trim(), numero: f.nlog,
    source_id: f.source_id.filter((x) => x !== 'none'), company_id: f.company_id, provider_id: f.provider_id,
}))
async function load() {
    list.busy = true
    try {
        const r = await getJson(`/data/assignment-history?${qs({ ...params.value, current: current.value ? 1 : '', sort: sort.value.k, dir: sort.value.dir, page: page.value, per_page: perPage.value })}`)
        Object.assign(list, { rows: r.items, pager: { page: r.page, last_page: r.last_page, total: r.total, per_page: r.per_page }, error: '' })
    } catch (e) {
        list.error = e.message
    } finally {
        list.busy = false
    }
}
async function loadSum() {
    if (byNumber.value || current.value) return (sum.data = null)
    try {
        sum.data = await getJson(`/data/assignment-history/summary?${qs(params.value)}`)
        sum.error = ''
    } catch (e) {
        sum.error = e.message
    }
}
onMounted(() => (load(), loadSum()))
watch(tick, () => ((page.value = 1), load(), loadSum()))
watch([sort, perPage, current], () => ((page.value = 1), load(), loadSum()))
watch(page, load)

const cmpLabel = useCmpLabel(f)
const sumT = computed(() => {
    const d = sum.data
    if (!d) return null
    const row = (x) => [
        { v: nf(x.n), c: delta(x.n, x.prev_n) || (x.prev_n === 0 && x.n ? 'nouveau' : ''), tip: `Comparé : ${nf(x.prev_n)}` },
        { v: nf(x.numbers) },
        { v: x.avg == null ? '—' : span(x.avg), tip: 'Durée moyenne des affichages terminés (affichage + appels)' },
    ]
    return {
        first: 'Source',
        lw: '340px',
        w2: false,
        cols: [{ label: 'Assignations', tip: 'Affichages commencés sur la période ; dessous, écart avec la période comparée' }, { label: 'Numéros', tip: "Numéros différents affichés ; ce n'est pas une somme : un numéro affiché à deux sources compte une fois dans le Total" }, { label: 'Durée moy.', tip: "Durée moyenne d'une assignation terminée, de l'attribution à la fin des appels (fin réelle), calculée comme les durées du journal (à la minute) ; plus longue quand l'affichage est prolongé" }],
        rows: [{ key: 'total', cls: 'r-total', label: 'Total', strong: true, cells: row(d.total) }, ...d.rows.map((x) => ({ key: String(x.source_id), label: x.source, ent: x.source ? ['source', x.source] : null, link: x.source_id, cells: row(x) }))],
        empty: 'Aucune assignation.',
    }
})
const isNow = computed(() => (f.period === 'day' ? f.date === today : f.period === 'week' ? f.week === thisWeek : f.month === today.slice(0, 7)))
const emptyText = computed(() => (byNumber.value ? 'Aucune assignation pour ce numéro.' : current.value ? 'Aucun numéro affiché en ce moment.'
    : f.period === 'day' ? (isNow.value ? "Aucune assignation aujourd'hui." : 'Aucune assignation ce jour-là.')
    : f.period === 'week' ? (isNow.value ? 'Aucune assignation cette semaine.' : 'Aucune assignation cette semaine-là.')
    : isNow.value ? 'Aucune assignation ce mois-ci.' : 'Aucune assignation ce mois-là.'))
// Période sans aucune assignation : un seul message, celui de la liste ; la synthèse n'est pas montrée
const emptyPeriod = computed(() => !byNumber.value && !current.value && sum.data && !sum.data.total.n && !sum.data.total.prev_n)
const showDate = computed(() => byNumber.value || current.value || f.period !== 'day')
const cols = computed(() => [
    // Le temps groupé à gauche (début, fin, durée côte à côte), puis le numéro et où il était affiché
    { k: 'start', label: 'Début', l: true, sort: 'start', tip: "Début de l'affichage (attribution du numéro à la source)" },
    { k: 'end', label: 'Fin des appels', l: true, tip: "Fin réelle : les appels arrivent jusque-là (l'affichage s'arrête avant, la fin d'affichage n'est pas gardée) ; la date quand c'est un autre jour que le début ; « en cours » si elle est à venir" },
    { k: 'dur', label: 'Durée', sort: 'duration', tip: "De l'attribution à la fin des appels, d'après les heures affichées (à la minute)" },
    // Un numéro cherché : la colonne Numéro répéterait le même numéro sur chaque ligne (il est dans le sous-titre)
    ...(byNumber.value ? [] : [{ k: 'number', label: 'Numéro', l: true, gs: true }]),
    { k: 'source', label: 'Affiché à', l: true, gs: byNumber.value },
    { k: 'pair', label: 'Provider · Company', l: true, gs: true },
])
// Durée tirée des heures affichées (tronquées à la minute) : 23:56 → 01:07 se lit 1 h 11, jamais 1 h 10
const dur = (r) => (!r.end && !r.ongoing ? '—' : span(minutes(r.start, r.end && new Date(r.end) < new Date() ? r.end : new Date().toISOString()) * 60))
const first = computed(() => list.rows?.[0])
const sub = computed(() => (byNumber.value ? `toutes dates${first.value ? ` · ${fmtNum(first.value.number)}${first.value.deleted ? ` · ${deletedOn(first.value.deleted_at)}` : ''}` : ''}` : current.value ? 'affichages en cours' : cmpLabel.value))
// Sous-titre du journal, comme celui du Routage : son nombre de lignes (une ligne = une assignation), « N en cours » en mode En cours
const lines = computed(() => (!list.pager ? '' : current.value ? `${nf(list.pager.total)} en cours` : `${nf(list.pager.total)} ligne${list.pager.total > 1 ? 's' : ''}`))
// Période vide : la phrase « Aucune assignation … » seule, sans « 0 ligne » au-dessus (relecture nuit 2)
const journalSub = computed(() => (emptyPeriod.value ? '' : [byNumber.value ? sub.value : '', lines.value].filter(Boolean).join(' · ')))
// Plateforme relevée à l'attribution : en infobulle de la ligne, pas en colonne (Voxnode sur toutes les lignes de la base, même
// pour un numéro attendu sur notre serveur : valeur à confirmer par voxnode118, plan.md §5.4)
const rowTip = (r) => `Plateforme relevée à l'attribution : ${PLATFORMS[r.platform] ?? '—'}${r.endpoint ? ` (${r.endpoint})` : ''}`
const pickSource = (id) => id && (f.source_id = [id])

// ─── États pour les captures et les contrôles (ui:shots, ui:check), hors production ─────────────────────────────
const UI = {}
if (import.meta.env.DEV) {
    const ready = () => until(() => (list.rows || list.error) && !list.busy && (sum.data || sum.error || byNumber.value || current.value), 15000)
    const settle = async () => (await new Promise((r) => setTimeout(r, 400)), await ready())
    Object.assign(UI, {
        'en-cours-seulement': async () => (await ready(), (current.value = true), await settle()),
        // Jour sans aucune assignation (avant la mise en service du journal)
        vide: async () => (await ready(), (f.period = 'day'), (f.date = '2024-01-01'), await settle()),
        'recherche-vide': async () => (await ready(), (f.q = '99999999'), await settle()),
        chargement: async () => {
            await ready()
            Object.assign(list, { rows: null, pager: null, error: '' })
            sum.data = null
        },
        erreur: async () => {
            await ready()
            Object.assign(list, { rows: null, pager: null, error: 'HTTP 500' })
            Object.assign(sum, { data: null, error: 'HTTP 500' })
        },
    })
}
defineExpose({ uiStates: UI })
</script>

<template>
    <section v-if="!byNumber && !current && !emptyPeriod" class="ui-block">
        <div class="ui-sec">
            <h2 class="ui-h2">Par source</h2>
            <span class="ui-sec-sub">{{ sub }}</span>
        </div>
        <Notice v-if="sum.error" tone="error" text="Impossible de charger la synthèse." action="Réessayer" :closable="false" :title="`Réponse du serveur : ${sum.error}`" @act="loadSum" />
        <div v-else-if="!sumT" class="ui-card"><table class="ui-table"><tbody><tr v-for="n in 3" :key="n"><td><div class="ui-sk" /></td></tr></tbody></table></div>
        <div v-else class="ui-card"><ModelTable :t="sumT" @row="pickSource" /></div>
    </section>

    <section class="ui-block">
        <div class="ui-sec">
            <h2 class="ui-h2">Journal</h2>
            <span v-if="journalSub" class="ui-sec-sub">{{ journalSub }}</span>
            <div class="ui-sec-tools">
                <SearchField v-model="f.q" data-search placeholder="Numéro" kbd="/" label="Chercher un numéro, en entier ou en partie" />
                <div>
                    <div class="ui-seg" role="group" aria-label="Affichages">
                        <button type="button" :class="!current && 'on'" @click="current = false">Sur la période</button>
                        <button type="button" :class="current && 'on'" @click="current = true">En cours seulement</button>
                    </div>
                </div>
            </div>
        </div>
        <p v-if="f.nlog" class="ui-note">Historique d'un seul numéro. <button type="button" class="ui-lnk" @click="f.nlog = ''">Revenir à la période</button></p>
        <p v-if="emptyPeriod" class="ui-note">{{ emptyText }}</p>
        <Notice v-else-if="list.error" tone="error" text="Impossible de charger les assignations." action="Réessayer" :busy="list.busy" :closable="false" :title="`Réponse du serveur : ${list.error}`" @act="load" />
        <div v-else class="ui-card" data-shot="sheet" data-shot-click="tbody tr.r-link >> nth=0">
            <ListTable v-model:sort="sort" :cols="cols" :rows="list.rows" :pager="list.pager" :busy="list.busy" :empty="emptyText" :row-tip="rowTip" link @row="(r) => act.openSheet(r.number_id)" @page="(p) => (page = p)" @per-page="(n) => (perPage = n)">
                <template #c-start="{ r }"><div class="v num">{{ showDate ? dt(r.start) : hm(r.start) }}</div></template>
                <template #c-number="{ r }"><div class="v num">{{ fmtNum(r.number) }}<span v-if="r.deleted" class="gone"> · {{ deletedOn(r.deleted_at) }}</span></div></template>
                <template #c-source="{ r }"><div class="v"><EntityName kind="source" :name="r.source" /></div></template>
                <template #c-end="{ r }"><div class="v num"><span v-if="r.ongoing" class="ui-now">en cours</span><span v-else-if="!r.end" class="ui-muted" title="Aucune fin enregistrée, et le numéro n'est plus affiché à cette source">fin inconnue</span><template v-else>{{ endAt(r.start, r.end, showDate) }}</template></div></template>
                <template #c-dur="{ r }"><div class="v">{{ dur(r) }}</div></template>
                <template #c-pair="{ r }"><div class="v"><PcTags :p="{ company: ent('company', r.company), provider: ent('provider', r.provider) }" /></div></template>
            </ListTable>
        </div>
    </section>
</template>

<style scoped>
.num { white-space: nowrap; font-variant-numeric: tabular-nums; }
.gone { color: var(--tx-3); font-size: 12.5px; }
.ui-now { margin-left: 0; }
</style>
