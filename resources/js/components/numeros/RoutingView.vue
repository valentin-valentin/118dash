<script setup>
/**
 * Vue Routage de la page Numéros : par provider (routages, échecs et leurs causes), puis le journal des routages.
 * Un numéro cherché (ou « Tout voir » depuis sa fiche) montre tout son historique, période ignorée.
 */
import { computed, inject, onMounted, reactive, ref, watch } from 'vue'
import { Columns3 } from 'lucide-vue-next'
import ListTable from '@/components/kit/ListTable.vue'
import ModelTable from '@/components/kit/ModelTable.vue'
import SearchField from '@/components/kit/SearchField.vue'
import Notice from '@/components/kit/Notice.vue'
import { gapTone } from '@/components/kit/table'
import { PF_CLS, PLATFORMS, REASON_TIP, deletedOn, delta, dts, fmtNum, getJson, hms, nf, pct, qs, reason, secs, when } from '@/lib/numeros'
import { until } from '@/lib/marques'
import { useCmpLabel } from '@/components/numeros/period'
import EntityName from '@/components/kit/EntityName.vue'
import PcTags from '@/components/sources/PcTags.vue'
import { ent } from '@/lib/entityColor'

const { f, act, tick, byNumber } = inject('numeros')
const sort = ref({ k: 'time', dir: 'desc' })
const page = ref(1)
const perPage = ref(50)
const cause = ref('')
const list = reactive({ rows: null, pager: null, retries: 0, busy: false, error: '' })
const sum = reactive({ data: null, error: '' })

const params = computed(() => ({
    period: f.period, date: f.date, week: f.week, month: f.month, q: f.nlog ? '' : f.q.trim(), numero: f.nlog,
    source_id: f.source_id.filter((x) => x !== 'none'), company_id: f.company_id, provider_id: f.provider_id,
    reason: f.reason, result: f.result[0] ?? '',
}))
async function load() {
    list.busy = true
    try {
        const r = await getJson(`/data/routing-logs?${qs({ ...params.value, cause: cause.value, sort: sort.value.k === 'duration' ? 'duration' : '', dir: sort.value.dir, page: page.value, per_page: perPage.value })}`)
        Object.assign(list, { rows: r.items, pager: { page: r.page, last_page: r.last_page, total: r.total, per_page: r.per_page }, retries: r.retries ?? 0, error: '' })
    } catch (e) {
        list.error = e.message
    } finally {
        list.busy = false
    }
}
async function loadSum() {
    if (byNumber.value) return (sum.data = null)
    try {
        sum.data = await getJson(`/data/routing-logs/summary?${qs(params.value)}`)
        sum.error = ''
    } catch (e) {
        sum.error = e.message
    }
}
onMounted(() => (load(), loadSum()))
watch(tick, () => ((page.value = 1), load(), loadSum()))
watch([sort, perPage, cause], () => ((page.value = 1), load()))
watch(page, load)

const cmpLabel = useCmpLabel(f)
// Écart d'une part en points (« +1,2 pt »), comme le Dashboard pour un taux
function ptDelta(cur, prev) {
    if (cur == null || prev == null) return ''
    const v = Math.round((cur - prev) * 1000) / 10
    if (Math.abs(v) < 0.05) return '0,0 pt'
    return `${v > 0 ? '+' : '−'}${Math.abs(v).toLocaleString('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} pt`
}
// 0 contre 0 : un écart nul, que le tableau montre « — » (T16), comme le taux d'échec à côté ; « nouveau » sans base ; « — » sans comparaison
const cmpD = (n, prev) => delta(n, prev) || (prev === 0 ? (n ? 'nouveau' : '0,0 %') : '—')
// Couleur de l'écart : règle commune du kit (gapTone, 03/12) : échecs, essais en échec et taux d'échec en hausse (+10 %, +2 pt) en
// rouge ; Routages, un volume, jamais en couleur ; pas de vert. Taux : l'écart en points arrondi comme ptDelta l'écrit
const bad = (n, prev) => ({ tone: gapTone('bad-up', n, prev), gap: 'bad-up' })
const badPt = (a, b) => ({ tone: a == null || b == null ? '' : gapTone('bad-up', Math.round((a - b) * 1000) / 10, 0, { pt: true }), gap: 'bad-up' })
const sumT = computed(() => {
    const d = sum.data
    if (!d) return null
    const share = (e, n) => (n ? e / n : null)
    const cells = (x, base) => [
        { v: nf(x.n), c: cmpD(x.n, x.prev_n), tip: `Comparé : ${nf(x.prev_n)}` },
        { v: nf(x.e), c: cmpD(x.e, x.prev_e), ...bad(x.e, x.prev_e), tip: `Comparé : ${nf(x.prev_e)}` },
        // Essais en échec, nouveaux essais compris : chacun retarde l'arrivée du numéro sur sa plateforme (revue O3, finition 3)
        { v: nf(x.tries), c: cmpD(x.tries, x.prev_tries), ...bad(x.tries, x.prev_tries), tip: `Comparé : ${nf(x.prev_tries)}` },
        { v: x.n ? pct(x.e, x.n) : '—', c: x.n && x.prev_n ? ptDelta(share(x.e, x.n), share(x.prev_e, x.prev_n)) : '—', ...(x.n && x.prev_n ? badPt(share(x.e, x.n), share(x.prev_e, x.prev_n)) : {}), tip: x.prev_n ? `Comparé : ${pct(x.prev_e, x.prev_n)}` : null },
        { v: x.last ? when(x.last) : '—' },
    ]
    const rows = [{ key: 'total', cls: 'r-total', label: 'Total', strong: true, cells: cells(d.total) }]
    for (const p of d.rows) {
        // Une rangée par cause d'échec, en retrait sous son provider, avec son nombre et sa part. Une seule cause : ses chiffres
        // seraient ceux du provider (mêmes échecs) ; la rangée ne porte que son nom, sans répéter les chiffres
        rows.push({ key: `p${p.provider_id}`, label: p.provider, ent: p.provider ? ['provider', p.provider] : null, link: { provider: p.provider_id, cause: null }, cells: cells(p) })
        if (p.causes.length === 1) {
            const c = p.causes[0]
            rows.push({ key: `p${p.provider_id}-${c.cause}`, label: c.cause, lcls: 'in', ltip: `${c.cause} : seule cause des échecs de ${p.provider}`, link: { provider: p.provider_id, cause: c.cause }, cells: [{ v: '\u00a0', span: 5 }] })
            continue
        }
        for (const c of p.causes) {
            rows.push({ key: `p${p.provider_id}-${c.cause}`, label: c.cause, lcls: 'in', ltip: c.cause, link: { provider: p.provider_id, cause: c.cause }, cells: [
                { v: '' }, { v: nf(c.n), c: cmpD(c.n, c.prev_n), ...bad(c.n, c.prev_n), tip: `Comparé : ${nf(c.prev_n)}` }, { v: '' }, { v: pct(c.n, p.n), c: p.prev_n ? ptDelta(share(c.n, p.n), share(c.prev_n, p.prev_n)) : '—', ...(p.prev_n ? badPt(share(c.n, p.n), share(c.prev_n, p.prev_n)) : {}) }, { v: when(c.last) },
            ] })
        }
    }
    return {
        first: 'Provider',
        lw: '340px',
        w2: false,
        cols: [
            { label: 'Routages', tip: "Demandes de routage de la période (premiers essais : un routage réessayé compte une fois ; ses nouveaux essais sont des lignes du journal) ; dessous, écart avec la période comparée" },
            { label: 'Échecs', tip: "Routages abandonnés : en échec au dernier essai (5 au plus ; un forçage n'est pas réessayé) ; dessous, écart" },
            { label: 'Essais en échec', tip: "Tous les essais en échec de la période, nouveaux essais compris (un routage réessayé 3 fois en compte 3) : chacun retarde l'arrivée du numéro sur sa plateforme ; dessous, écart" },
            { label: "Taux d'échec", tip: "Échecs sur routages ; une cause : sa part des routages du provider ; dessous, écart en points" },
            { label: 'Dernier échec' },
        ],
        rows,
    }
})
function pickRow(l) {
    f.provider_id = l.provider ? [l.provider] : []
    cause.value = l.cause ?? ''
    if (l.cause) f.result = ['final']
}
const emptyText = computed(() => (byNumber.value ? 'Aucun routage pour ce numéro.' : f.period === 'day' ? 'Aucun routage ce jour-là.' : f.period === 'week' ? 'Aucun routage cette semaine-là.' : 'Aucun routage ce mois-là.'))
// Échec définitif : 5e essai, ou forçage (pas de nouvel essai) ; les autres essais ratés sont réessayés
const final = (r) => r.attempt == null || r.attempt >= 5
const showDate = computed(() => byNumber.value || f.period !== 'day')

const EXTRA = [['pair', 'Provider · Company'], ['job', 'Job']]
const colsOpen = ref(false)
const has = (k) => f.cols.includes(`r_${k}`)
const toggleCol = (k) => (f.cols = has(k) ? f.cols.filter((x) => x !== `r_${k}`) : [...f.cols, `r_${k}`])
const extraCount = computed(() => f.cols.filter((x) => x.startsWith?.('r_')).length)
const cols = computed(() => [
    { k: 'time', label: 'Heure', l: true, sort: 'time', tip: "À la seconde : les routages d'un même numéro se suivent parfois à quelques secondes (ailleurs dans la page, les heures sont à la minute)" },
    // Un numéro cherché : la colonne Numéro répéterait le même numéro sur chaque ligne (il est dans le sous-titre)
    ...(byNumber.value ? [] : [{ k: 'number', label: 'Numéro', l: true, tip: 'Numéro routé ; « supprimé le » : retiré du parc depuis ce routage' }]),
    { k: 'reason', label: 'Motif', l: true, tip: REASON_TIP },
    { k: 'pf', label: 'Plateforme', l: true, tip: 'Vers où le numéro a été routé (adresse en infobulle)' },
    { k: 'res', label: 'Résultat', l: true, gs: true, tip: "Mêmes mots que le filtre Résultat : Réussi ; Échec (en rouge) : abandonné au dernier essai ou forçage, compté dans Échecs ; Essai en échec : un nouvel essai suit" },
    { k: 'msg', label: 'Message', l: true, tip: "Message d'échec renvoyé par le provider (texte complet en infobulle)" },
    { k: 'dur', label: 'Temps de réponse', sort: 'duration', tip: 'Durée de la demande de routage au provider' },
    { k: 'source', label: 'Source', l: true, gs: true },
    ...(has('pair') ? [{ k: 'pair', label: 'Provider · Company', l: true }] : []),
    ...(has('job') ? [{ k: 'job', label: 'Job', l: true }] : []),
])
// Un numéro cherché : son nom dans le sous-titre (le premier routage de la liste le donne)
const first = computed(() => list.rows?.[0])
// Le journal compte des essais ; Routages (Par provider) compte les premiers essais : le lien entre les deux se lit ici
const tries = computed(() => (list.pager && list.retries ? `${nf(list.pager.total)} lignes · ${nf(list.pager.total - list.retries)} routage${list.pager.total - list.retries > 1 ? 's' : ''} et ${nf(list.retries)} nouvel${list.retries > 1 ? 's' : ''} essai${list.retries > 1 ? 's' : ''}` : ''))
const sub = computed(() => [byNumber.value ? `toutes dates${first.value ? ` · ${fmtNum(first.value.number)}${first.value.deleted ? ` · ${deletedOn(first.value.deleted_at)}` : ''}` : ''}` : '', tries.value].filter(Boolean).join(' · '))

// ─── États pour les captures et les contrôles (ui:shots, ui:check), hors production ─────────────────────────────
const UI = {}
if (import.meta.env.DEV) {
    const ready = () => until(() => (list.rows || list.error) && !list.busy && (sum.data || sum.error || byNumber.value), 15000)
    const settle = async () => (await new Promise((r) => setTimeout(r, 400)), await ready())
    Object.assign(UI, {
        // Clic dans « Par provider » : une cause d'échec (journal filtré sur ses échecs), sinon un provider
        'clic-par-provider': async () => {
            await ready()
            const p = sum.data?.rows.find((x) => x.causes.length) ?? sum.data?.rows[0]
            if (!p) throw new Error('aucun routage sur la période')
            pickRow({ provider: p.provider_id, cause: p.causes[0]?.cause ?? null })
            await settle()
        },
        colonnes: async () => (await ready(), (colsOpen.value = true)),
        'toutes-colonnes': async () => (await ready(), (f.cols = [...f.cols, 'r_pair', 'r_job']), await settle()),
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
// Un numéro cherché : pas de « Par provider »
if (byNumber.value) delete UI['clic-par-provider']
defineExpose({ uiStates: UI })
</script>

<template>
    <section v-if="!byNumber" class="ui-block">
        <div class="ui-sec">
            <h2 class="ui-h2">Par provider</h2>
            <span class="ui-sec-sub">{{ cmpLabel }}</span>
        </div>
        <Notice v-if="sum.error" tone="error" text="Impossible de charger la synthèse." action="Réessayer" :closable="false" :title="`Réponse du serveur : ${sum.error}`" @act="loadSum" />
        <div v-else-if="!sumT" class="ui-card"><table class="ui-table"><tbody><tr v-for="n in 3" :key="n"><td><div class="ui-sk" /></td></tr></tbody></table></div>
        <p v-else-if="!sum.data.total.n" class="ui-note">{{ emptyText }}</p>
        <div v-else class="ui-card"><ModelTable :t="sumT" @row="pickRow" /></div>
    </section>

    <section class="ui-block">
        <div class="ui-sec">
            <h2 class="ui-h2">Journal</h2>
            <span v-if="sub || cause" class="ui-sec-sub">{{ [sub, cause ? `échecs « ${cause} »` : ''].filter(Boolean).join(' · ') }}</span>
            <div class="ui-sec-tools">
                <button v-if="cause" type="button" class="ui-more" @click="cause = ''">Toutes les causes</button>
                <SearchField v-model="f.q" data-search placeholder="Numéro, adresse, message, job" kbd="/" label="Chercher un routage : numéro (en entier ou en partie), adresse de routage, message ou job" />
                <div class="cols">
                    <button type="button" class="ui-btn" :aria-expanded="colsOpen" @click="colsOpen = !colsOpen"><Columns3 :size="14" :stroke-width="2" />Colonnes<span v-if="extraCount" class="ui-cnt">{{ extraCount }}</span></button>
                    <div v-if="colsOpen" class="ui-pop right">
                        <div class="ui-pop-l"><label v-for="[k, l] in EXTRA" :key="k" class="ui-opt"><input type="checkbox" :checked="has(k)" @change="toggleCol(k)" /><span>{{ l }}</span></label></div>
                    </div>
                </div>
            </div>
        </div>
        <p v-if="f.nlog" class="ui-note">Historique d'un seul numéro. <button type="button" class="ui-lnk" @click="f.nlog = ''">Revenir à la période</button></p>
        <Notice v-if="list.error" tone="error" text="Impossible de charger les routages." action="Réessayer" :busy="list.busy" :closable="false" :title="`Réponse du serveur : ${list.error}`" @act="load" />
        <div v-else class="ui-card" data-shot="routing" data-shot-click="tbody tr.r-link >> nth=0">
            <ListTable v-model:sort="sort" :cols="cols" :rows="list.rows" :pager="list.pager" :busy="list.busy" :empty="emptyText" link @row="(r) => act.openRouting(r.id)" @page="(p) => (page = p)" @per-page="(n) => (perPage = n)">
                <template #c-time="{ r }"><div class="v num">{{ showDate ? dts(r.at) : hms(r.at) }}</div></template>
                <template #c-number="{ r }"><div class="v num">{{ fmtNum(r.number) }}<span v-if="r.deleted" class="gone"> · {{ deletedOn(r.deleted_at) }}</span></div></template>
                <template #c-reason="{ r }"><div class="v">{{ reason(r.reason) }}</div></template>
                <template #c-pf="{ r }"><div class="v" :title="r.endpoint"><i v-if="PF_CLS[r.platform]" class="ui-pf" :class="PF_CLS[r.platform]" />{{ PLATFORMS[r.platform] }}</div></template>
                <template #c-res="{ r }"><div class="v"><template v-if="r.ok">Réussi<span v-if="r.attempt > 1" class="gone"> · essai {{ r.attempt }} sur 5</span></template><template v-else-if="final(r)"><span class="ui-neg">Échec</span><span v-if="r.attempt" class="gone"> · essai {{ r.attempt }} sur 5</span></template><template v-else>Essai en échec<span class="gone"> · {{ r.attempt }} sur 5</span></template></div></template>
                <template #c-msg="{ r }"><div class="v clip" :title="r.message">{{ r.cause ?? '—' }}</div></template>
                <template #c-dur="{ r }"><div class="v">{{ secs(r.duration_ms) }}</div></template>
                <template #c-source="{ r }"><div class="v"><EntityName kind="source" :name="r.source" /></div></template>
                <template #c-pair="{ r }"><div class="v"><PcTags :p="{ company: ent('company', r.company), provider: ent('provider', r.provider) }" /></div></template>
                <template #c-job="{ r }"><div class="v mono">{{ r.job ?? '—' }}</div></template>
            </ListTable>
        </div>
    </section>
</template>

<style scoped>
.num { white-space: nowrap; font-variant-numeric: tabular-nums; }
.gone { color: var(--tx-3); font-size: 12.5px; }
.clip { max-width: 320px; overflow: hidden; text-overflow: ellipsis; }
.mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; }
.cols { position: relative; }
</style>
