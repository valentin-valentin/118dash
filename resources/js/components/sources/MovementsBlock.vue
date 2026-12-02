<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useMediaQuery } from '@vueuse/core'
import { CalendarDays, ChevronDown, X } from 'lucide-vue-next'
import ListTable from '@/components/kit/ListTable.vue'
import Notice from '@/components/kit/Notice.vue'
import SearchField from '@/components/kit/SearchField.vue'
import SelectField from '@/components/kit/SelectField.vue'
import TextField from '@/components/kit/TextField.vue'
import MotifDialog from './MotifDialog.vue'
import EntityName from '@/components/kit/EntityName.vue'
import { KIND, dateTime, day, de, eur2, eurSigned, getJson, nf, partnerBase, signedOf } from '@/lib/sources'

/**
 * Bloc « Mouvements » (question 3 du plan) : débits (paiements versés), crédits, transferts, avec leurs motifs.
 *   - liste (sourceId absent) : un transfert = une ligne « de → vers », sans signe ; colonne Source ; menu Source (groupes) ;
 *   - fiche (sourceId) : la ligne signée de la source (un transfert : « Transfert vers Mehdi », −17 940,00 €).
 * Filtres (objet réactif de la page, dans l'adresse) : mv_kind, mv_source, mv_q, mv_from, mv_to, mv_sort, mv_dir.
 * Colonnes : Date, Montant (juste après la date, visible sans défiler sur téléphone : revues D3, N7), Mouvement, Source, Motif.
 * Liste du kit (ListTable : tri serveur, squelette, pied ListPager « 1–10 sur 27 » dans la carte ; revues D3, N2, finition 1) :
 * 50 lignes par page (fiche : 10, revue O3 : la répartition des numéros reste proche du haut).
 * Sous-titre : nombre de lignes, et leur somme quand la vue porte sur une sorte (revue A1, finition 1) :
 * « 9 débits · −1 162 245,00 € » ; transferts de la liste sans source : montant passé, sans signe. Sans sorte choisie, le
 * nombre seul : le net de toutes les sortes ne se lit qu'en second solde (revue O2, finition 3).
 * Source au solde non suivi (Interne) : « Aucun mouvement : le solde d'Interne n'est pas suivi. » (revue N7, finition 3).
 * Clic sur une ligne : modifier son motif. Sans aucun mouvement : le message seul, sans outils ni tri (revue N13).
 */
const props = defineProps({
    f: { type: Object, required: true },
    sourceId: { type: Number, default: null },
    sources: { type: Array, default: () => [] },
    reloadKey: { type: Number, default: 0 },
    first: { type: Number, default: 50 },
    // Nom d'une source dont le solde n'est pas suivi (aucun mouvement ne s'y enregistre)
    untracked: { type: String, default: '' },
})
const emit = defineEmits(['changed'])
const signed = computed(() => !!props.sourceId)

const items = ref(null)
const total = ref(0)
const sum = ref(null)
const page = ref(1)
const perPage = ref(props.first)
const loading = ref(false)
const error = ref('')
let seq = 0
async function load() {
    const my = ++seq
    loading.value = true
    try {
        const q = new URLSearchParams({ limit: String(perPage.value), offset: String((page.value - 1) * perPage.value), sort: props.f.mv_sort, dir: props.f.mv_dir })
        if (signed.value) q.set('source_id', String(props.sourceId))
        else {
            q.set('collapse', '1')
            if (props.f.mv_source) q.set('source_id', props.f.mv_source)
        }
        if (props.f.mv_kind) q.set('kind', props.f.mv_kind)
        if (props.f.mv_q.trim()) q.set('search', props.f.mv_q.trim())
        if (props.f.mv_from) q.set('from', props.f.mv_from)
        if (props.f.mv_to) q.set('to', props.f.mv_to)
        const j = await getJson(`/data/source-payments?${q}`)
        if (my !== seq) return
        items.value = j.items
        total.value = j.total
        sum.value = j.sum
        error.value = ''
    } catch (e) {
        if (my === seq) error.value = e.message
    } finally {
        if (my === seq) loading.value = false
    }
}
let t = null
watch(() => [props.f.mv_kind, props.f.mv_source, props.f.mv_q, props.f.mv_from, props.f.mv_to, props.f.mv_sort, props.f.mv_dir], () => {
    page.value = 1
    clearTimeout(t)
    t = setTimeout(load, 250)
})
watch(() => props.reloadKey, load)
onMounted(load)
function go(n) {
    page.value = n
    load()
}
function setPerPage(n) {
    perPage.value = n
    page.value = 1
    load()
}
const pager = computed(() => ({ page: page.value, last_page: Math.max(1, Math.ceil(total.value / perPage.value)), total: total.value, per_page: perPage.value }))
const PER_PAGES = [10, 50, 100, 250]

// Choix
const KINDS = [{ v: '', l: 'Tous' }, { v: 'payment', l: 'Débits' }, { v: 'credit', l: 'Crédits' }, { v: 'transfer', l: 'Transferts' }]
const NOUN = { '': 'mouvement', payment: 'débit', credit: 'crédit', transfer: 'transfert' }
const sourceOptions = computed(() => {
    const groups = new Map()
    props.sources.forEach((s) => { const b = partnerBase(s.name); if (!b) return; if (!groups.has(b)) groups.set(b, []); groups.get(b).push(s) })
    const g = [...groups.entries()].filter(([, l]) => l.length > 1).map(([, l]) => ({ value: l.map((s) => s.id).join(','), label: l.map((s) => s.name).join(' et ') }))
    return [{ value: '', label: 'Toutes les sources' }, ...g, ...[...props.sources].sort((a, b) => a.name.localeCompare(b.name, 'fr')).map((s) => ({ value: String(s.id), label: s.name }))]
})
const filtered = computed(() => !!(props.f.mv_kind || props.f.mv_source || props.f.mv_q.trim() || props.f.mv_from || props.f.mv_to))
const none = computed(() => !!items.value && total.value === 0 && !filtered.value)
// Aucun résultat avec les filtres : le message seul dans la carte, sans en-têtes (des colonnes vides se réduiraient à leur libellé
// et les en-têtes sauteraient) ni sous-titre « 0 mouvement » qui le redirait (revues N1, N10, D9, finition 2)
const noHit = computed(() => !!items.value && total.value === 0 && filtered.value)
// Somme des lignes : signée (effet sur le solde) ; transferts de la liste sans source : montant passé d'une source à l'autre
const unsignedSum = computed(() => !signed.value && !props.f.mv_source && props.f.mv_kind === 'transfer')
const subtitle = computed(() => {
    if (!items.value) return ''
    const n = `${nf(total.value)} ${NOUN[props.f.mv_kind] ?? 'mouvement'}${total.value > 1 ? 's' : ''}`
    return sum.value != null && total.value && props.f.mv_kind ? `${n} · ${unsignedSum.value ? eur2(sum.value) : eurSigned(sum.value)}` : n
})
const sort = computed({
    get: () => ({ k: props.f.mv_sort, dir: props.f.mv_dir }),
    set: (v) => Object.assign(props.f, { mv_sort: v.k, mv_dir: v.dir }),
})

// Période (Du / Au) : un bouton, les deux dates dans un menu
const periodOpen = ref(false)
const periodText = computed(() => {
    const { mv_from: a, mv_to: b } = props.f
    const d = (s) => day(`${s}T12:00:00Z`)
    if (a && b) return `${d(a)} – ${d(b)}`
    if (a) return `depuis le ${d(a)}`
    if (b) return `jusqu'au ${d(b)}`
    return ''
})
const onDoc = (e) => !e.target.closest('[data-period]') && (periodOpen.value = false)
onMounted(() => document.addEventListener('mousedown', onDoc))
onBeforeUnmount(() => document.removeEventListener('mousedown', onDoc))

// Colonnes (ListTable) : Date, Montant, Mouvement, Source à la largeur de leur contenu (w 1 %), Motif prend le reste (revue D6).
// Sous 900 px, la liste n'a pas de colonne Source : la source est écrite sous la date (sinon elle paraît deux fois en faisant
// défiler ; revues D3, N2, finition 2).
// Chargement (squelette) : chaque colonne garde la largeur mesurée sur la liste chargée, les en-têtes ne sautent pas (revue N1,
// finition 2) ; au tout premier chargement, rien à garder.
const narrow = useMediaQuery('(max-width: 900px)')
const card = ref(null)
const widths = ref({})
watch(() => items.value?.length, (n) => n && nextTick(() => {
    const ths = card.value?.querySelectorAll('thead th')
    if (ths?.length) widths.value = Object.fromEntries(cols.value.map((c, i) => [c.k, ths[i]?.offsetWidth]))
}))
const keep = (c) => (items.value == null && widths.value[c.k] && c.k !== 'motif' ? { ...c, w: `${widths.value[c.k]}px` } : c)
const cols = computed(() => [
    { k: 'at', label: 'Date', sort: 'date', l: true, w: '1%' },
    { k: 'amount', label: 'Montant', sort: 'amount', w: '1%', tip: signed.value ? 'Effet sur le solde : − débit (paiement versé) ou transfert vers une autre source, + crédit ou transfert reçu' : 'Débit (paiement versé) : − ; crédit : + ; transfert : montant passé d\'une source à l\'autre' },
    { k: 'label', label: 'Mouvement', l: true, w: '1%' },
    ...(signed.value || narrow.value ? [] : [{ k: 'source', label: 'Source', l: true, w: '1%', cls: 'src' }]),
    { k: 'motif', label: 'Motif', l: true, cls: 'motif', tip: 'Texte saisi avec le mouvement ; visible sur la page du partenaire' },
].map(keep))
const rows = computed(() => (items.value == null ? null : items.value.map((m) => ({
    id: m.id,
    m,
    at: dateTime(m.at),
    by: m.by ?? '',
    source: m.source?.name ?? '—',
    color: m.source?.color,
    // Transfert « de → vers » : chaque source avec sa couleur
    to: m.kind === 'transfer' && !signed.value ? m.other?.name ?? null : null,
    label: m.kind === 'transfer' && signed.value ? `Transfert ${m.type === 'debit' ? 'vers' : 'depuis'} ${m.other?.name}` : KIND[m.kind],
    amount: m.kind === 'transfer' && !signed.value ? eur2(m.amount) : eurSigned(signedOf(m)),
    motif: m.motif || '—',
}))))

const edit = ref(null)
const editOpen = ref(false)
function openEdit(m) {
    edit.value = m
    editOpen.value = true
}
function saved() {
    load()
    emit('changed')
}

// États de capture (lib/sourcesStates.js, développement seulement)
const motifDlg = ref(null)
defineExpose({ items, total, error, loading, periodOpen, sourceOptions, go, pager, openEdit, motifDlg })
</script>

<template>
    <section id="mouvements" class="ui-block" :data-shot="rows?.length ? 'motif' : undefined" data-shot-click="tbody tr.r-link >> nth=0">
        <div class="ui-sec">
            <h2 class="ui-h2">Mouvements</h2>
            <!-- Sans aucun mouvement : « Aucun mouvement. » seul, pas de « 0 mouvement » au-dessus (revues N10, O4, tour 3) -->
            <span v-if="!none && !noHit" class="ui-sec-sub">{{ subtitle }}</span>
            <div v-if="!none" class="ui-sec-tools">
                <div class="ui-seg" role="group" aria-label="Type de mouvement">
                    <button v-for="k in KINDS" :key="k.v" type="button" :class="f.mv_kind === k.v && 'on'" @click="f.mv_kind = k.v">{{ k.l }}</button>
                </div>
                <SelectField v-if="!signed" v-model="f.mv_source" :options="sourceOptions" width="170px" label="Source" />
                <div class="per" data-period>
                    <button type="button" class="ui-btn" :class="periodText && 'act'" :aria-expanded="periodOpen" @click="periodOpen = !periodOpen">
                        <CalendarDays :size="14" :stroke-width="2" />{{ periodText || 'Période' }}<ChevronDown v-if="!periodText" :size="13" :stroke-width="2" class="chev" />
                    </button>
                    <button v-if="periodText" type="button" class="per-x" aria-label="Effacer la période" @click="Object.assign(f, { mv_from: '', mv_to: '' })"><X :size="12" :stroke-width="2.2" /></button>
                    <div v-if="periodOpen" class="ui-pop right per-pop">
                        <label class="per-r"><span>Du</span><TextField v-model="f.mv_from" type="date" label="Du" /></label>
                        <label class="per-r"><span>Au</span><TextField v-model="f.mv_to" type="date" label="Au" /></label>
                    </div>
                </div>
                <div class="mv-find-w"><SearchField v-model="f.mv_q" class="mv-find" width="150px" placeholder="Motif" label="Chercher dans les motifs" /></div>
            </div>
        </div>
        <Notice v-if="error" tone="error" :closable="false" action="Réessayer" :busy="loading" :text="`Impossible de charger les mouvements : ${error}.`" @act="load" />
        <div v-if="none || noHit" class="ui-card pad"><p class="ui-note">{{ noHit ? 'Aucun mouvement avec ces filtres.' : untracked ? `Aucun mouvement : le solde ${de(untracked)} n'est pas suivi.` : 'Aucun mouvement.' }}</p></div>
        <div v-else-if="items || !error" ref="card" class="ui-card mv">
            <ListTable v-model:sort="sort" :cols="cols" :rows="rows" :pager="pager" :per-pages="PER_PAGES" :busy="loading" :skeleton="Math.min(perPage, 6)" link :row-tip="() => 'Modifier le motif'" :empty="filtered ? 'Aucun mouvement avec ces filtres.' : 'Aucun mouvement.'" @row="openEdit($event.m)" @page="go" @per-page="setPerPage">
                <template #c-at="{ r }"><div class="v dt">{{ r.at }}</div><div v-if="r.by" class="sub">{{ r.by }}</div><div v-if="!signed && narrow" class="sub"><EntityName kind="source" :name="r.source" :color="r.color" /><template v-if="r.to"> → <EntityName kind="source" :name="r.to" /></template></div></template>
                <template #c-source="{ r }"><div class="v"><EntityName kind="source" :name="r.source" :color="r.color" /><template v-if="r.to"> → <EntityName kind="source" :name="r.to" /></template></div></template>
            </ListTable>
        </div>
        <MotifDialog ref="motifDlg" v-model:open="editOpen" :m="edit" :signed="signed" @saved="saved" />
    </section>
</template>

<style scoped>
/* Champ du kit (SearchField, 150 px) : plus court que celui de la page, il partage la rangée avec trois autres outils */
.mv-find-w { display: flex; }
@media (max-width: 900px) { .mv-find-w { flex: 1 1 160px; } .mv-find-w .mv-find { flex: 1 1 auto; } }
/* Période : filtre de dates facultatif ; le kit n'a pas de filtre de dates facultatif (RangePill : nombres ; RangeStepper :
   plage obligatoire), demande au coordinateur (revues D5, N4, finition 1) */
.per { position: relative; display: inline-flex; }
.per .ui-btn.act { color: var(--acc-ink); padding-right: 30px; }
.per-x { position: absolute; right: 4px; top: 4px; width: 22px; height: 22px; padding: 0; border: 0; border-radius: 5px; background: transparent; color: var(--tx-3); display: inline-flex; align-items: center; justify-content: center; cursor: pointer; }
.per-x:hover { color: var(--tx); background: var(--bg-muted); }
.chev { color: var(--tx-3); margin-right: -3px; }
.per-pop { gap: 8px; padding: 12px; width: 250px; }
.per-r { display: grid; grid-template-columns: 28px minmax(0, 1fr); align-items: center; gap: 8px; font-size: 13px; color: var(--tx-3); }
/* Mise en page des colonnes : Date et les trois suivantes sur une ligne, le motif passe à la ligne */
.mv :deep(td.l:not(.motif)) { white-space: nowrap; }
.mv :deep(td.motif) { white-space: normal; }
.mv :deep(.dt) { font-weight: 400; }
/* Sous 900 px : « Mehdi 2 → Mehdi » sous la date, sur une ligne, toutes les rangées à la même hauteur (revues D2, N2, tour 3) */
.mv :deep(td.l .sub) { white-space: nowrap; }
@media (max-width: 900px) {
    .mv :deep(td.motif) { min-width: 220px; }
}
</style>
