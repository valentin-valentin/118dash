<script setup>
/**
 * Liste paginée côté serveur (numéros, journaux, et toute page « liste ») : mêmes styles que les autres tableaux (ui-table).
 *   cols    : [{ k, label, tip, sort (clé de tri envoyée au serveur), l (aligné à gauche), gs (filet de groupe), w (largeur), cls,
 *               sub (la case a une seconde ligne .sub : le squelette en a une aussi) }]
 *   rows    : lignes (null = premier chargement : squelettes, un par case, à la hauteur des rangées chargées) ; key : nom du champ
 *             identifiant (« id »)
 *   v-model:selected : identifiants cochés (case dans la première colonne, figée avec elle sur téléphone : .pin)
 *   v-model:sort     : { k, dir: 'asc' | 'desc' } ; un clic sur l'en-tête trie, un second inverse
 *   pager   : { page, last_page, total, per_page } ; émet « page » et « perPage »
 *   link    : lignes cliquables (émet « row ») ; busy : rechargement (.ui-dim) ; error : message d'erreur ; empty : texte du vide
 * Contenu d'une case : emplacement « c-<k> » ({ r }), qui écrit lui-même .v et .d ; sinon la valeur r[k] (« — » si vide).
 * Une valeur (.v) dont le texte est « — » ou un zéro est grisée (T8, règle NIL de kit/table.js, la même que ModelTable),
 * emplacements compris ; cellCls(r) d'une colonne ajoute des classes à la case.
 * fixed : largeurs de colonnes imposées (table-layout: fixed, largeur minimale = somme des w), texte trop long coupé par « … » ;
 *   classe .fixcols, jamais .fixed (l'utilitaire Tailwind .fixed poserait position: fixed).
 * Tri : chevron après le libellé d'une colonne alignée à gauche ; avant le libellé, dans la marge, pour une colonne de chiffres
 * (le libellé garde le bord droit de ses valeurs, T6 ; la règle d'Appels).
 * label : « \n » marque la coupure voulue d'un en-tête sur deux lignes (T5) ; les en-têtes passent alors à 48 px, en bas (th.w2),
 * comme ModelTable.
 * Quand l'utiliser : une liste d'enregistrements (une ligne = un numéro, un appel…) ; pour un tableau de chiffres calculés
 * (totaux, comparaisons, groupes), ModelTable.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, onUpdated, ref } from 'vue'
import { ChevronDown } from 'lucide-vue-next'
import ListPager from './ListPager.vue'
import { isNil } from './table'

const props = defineProps({
    cols: { type: Array, required: true },
    rows: { type: Array, default: null },
    rowKey: { type: String, default: 'id' },
    selectable: { type: Boolean, default: false },
    pager: { type: Object, default: null },
    perPages: { type: Array, default: () => [50, 100, 250, 500, 1000] },
    link: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
    error: { type: String, default: '' },
    empty: { type: String, default: 'Aucune ligne.' },
    skeleton: { type: Number, default: 10 },
    rowCls: { type: Function, default: null },
    rowTip: { type: Function, default: null },
    fixed: { type: Boolean, default: false },
})
const selected = defineModel('selected', { type: Array, default: () => [] })
const sort = defineModel('sort', { type: Object, default: null })
const emit = defineEmits(['row', 'page', 'perPage', 'retry'])

const ids = computed(() => (props.rows ?? []).map((r) => r[props.rowKey]))
const allOn = computed(() => ids.value.length > 0 && ids.value.every((id) => selected.value.includes(id)))
const someOn = computed(() => !allOn.value && ids.value.some((id) => selected.value.includes(id)))
const togglePage = () => (selected.value = allOn.value ? selected.value.filter((id) => !ids.value.includes(id)) : [...new Set([...selected.value, ...ids.value])])
const toggle = (id) => (selected.value = selected.value.includes(id) ? selected.value.filter((x) => x !== id) : [...selected.value, id])

function sortBy(c) {
    if (!c.sort) return
    sort.value = sort.value?.k === c.sort ? { k: c.sort, dir: sort.value.dir === 'asc' ? 'desc' : 'asc' } : { k: c.sort, dir: c.dir0 ?? 'desc' }
}
// En-têtes sur deux lignes dès qu'un libellé a une coupure voulue (« \n ») ; chaque morceau reste sur une ligne
const w2 = computed(() => props.cols.some((c) => String(c.label ?? '').includes('\n')))
const parts = (l) => String(l ?? '').split('\n').map((p) => p.replace(/ /g, '\u00a0'))
const cellCls = (c, r, i) => [c.l && 'l', c.gs && i > 0 && 'gs', c.cls, c.cellCls?.(r), !c.raw && !hasSlot(c) && isNil(r[c.k]) && 'zero']
const slots = defineSlots()
const hasSlot = (c) => !!slots[`c-${c.k}`]

// Défilement horizontal : ombre de la colonne figée, fondu à droite tant qu'il reste du contenu
const box = ref(null)
const scrolled = ref(false)
const more = ref(false)
const onScroll = () => {
    const b = box.value
    if (!b) return
    scrolled.value = b.scrollLeft > 0
    more.value = b.scrollLeft + b.clientWidth < b.scrollWidth - 1
}
let ro = null
onMounted(() => {
    box.value?.addEventListener('scroll', onScroll, { passive: true })
    ro = new ResizeObserver(onScroll)
    if (box.value) ro.observe(box.value)
    onScroll()
})
onBeforeUnmount(() => ro?.disconnect())
// « — » et zéro en gris (--tx-4), comme ModelTable : aussi dans les cases écrites par la page (emplacements)
const nil = () => box.value?.querySelectorAll('td .v').forEach((v) => v.classList.toggle('nil', isNil(v.textContent)))
// Largeur minimale d'un tableau à colonnes imposées : la somme des largeurs données (px), plus 120 px par colonne libre
const minW = computed(() => (props.fixed ? `${props.cols.reduce((t, c) => t + (parseInt(c.w) || 120), 0)}px` : null))
onMounted(nil)
onUpdated(() => nextTick(nil))
</script>

<template>
    <div :class="busy && rows && 'ui-dim'">
        <div class="ui-twrap" :class="more && 'more'">
            <div ref="box" class="ui-tscroll">
                <table class="ui-table pin lt" :class="[scrolled && 'scrolled', fixed && 'fixcols']" :style="minW ? { minWidth: minW } : null">
                    <colgroup><col v-for="c in cols" :key="c.k" :style="c.w ? { width: c.w } : null" /></colgroup>
                    <thead>
                        <tr>
                            <th v-for="(c, i) in cols" :key="c.k" :class="[c.l && 'l', c.gs && i > 0 && 'gs', c.sort && 'sortable', sort?.k === c.sort && c.sort && 'sorted', w2 && 'w2', c.cls]" :title="c.tip" @click="sortBy(c)">
                                <span class="th-in">
                                    <input v-if="selectable && i === 0" type="checkbox" class="ck ui-check" :checked="allOn" :indeterminate.prop="someOn" :disabled="!ids.length" aria-label="Cocher toute la page" @click.stop @change="togglePage" />
                                    <ChevronDown v-if="c.sort && sort?.k === c.sort && !c.l" :size="12" :stroke-width="2.4" class="sort-i pre" :class="sort.dir === 'asc' && 'up'" />
                                    <span><template v-for="(p, j) in parts(c.label)" :key="j"><br v-if="j" />{{ p }}</template></span>
                                    <ChevronDown v-if="c.sort && sort?.k === c.sort && c.l" :size="12" :stroke-width="2.4" class="sort-i" :class="sort.dir === 'asc' && 'up'" />
                                </span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-if="!rows && !error">
                            <tr v-for="n in skeleton" :key="n" class="r-plain lt-skr">
                                <td v-for="(c, i) in cols" :key="c.k" :class="[c.l && 'l', c.gs && i > 0 && 'gs', c.cls]"><div class="ui-sk" /><div v-if="c.sub" class="ui-sk s" /></td>
                            </tr>
                        </template>
                        <tr v-else-if="error" class="r-plain">
                            <td :colspan="cols.length" class="l empty"><span class="ui-neg">{{ error }}</span> <button type="button" class="retry" @click="emit('retry')">Réessayer</button></td>
                        </tr>
                        <tr v-else-if="!rows.length" class="r-plain"><td :colspan="cols.length" class="l empty">{{ empty }}</td></tr>
                        <template v-else>
                        <tr v-for="r in rows" :key="r[rowKey]" :class="[link ? 'r-link' : 'r-plain', rowCls?.(r)]" :title="rowTip?.(r)" @click="link && emit('row', r)">
                            <td v-for="(c, i) in cols" :key="c.k" :class="cellCls(c, r, i)">
                                <div v-if="selectable && i === 0" class="first">
                                    <input type="checkbox" class="ck ui-check" :checked="selected.includes(r[rowKey])" :aria-label="`Cocher la ligne`" @click.stop @change="toggle(r[rowKey])" />
                                    <div class="first-c"><slot :name="`c-${c.k}`" :r="r"><div class="v">{{ r[c.k] ?? '—' }}</div></slot></div>
                                </div>
                                <slot v-else :name="`c-${c.k}`" :r="r"><div class="v">{{ r[c.k] ?? '—' }}</div></slot>
                            </td>
                        </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
        <ListPager v-if="pager && rows && rows.length" :page="pager.page" :last-page="pager.last_page" :total="pager.total" :per-page="pager.per_page" :per-pages="perPages" @page="emit('page', $event)" @per-page="emit('perPage', $event)" />
    </div>
</template>

<style scoped>
.lt td { vertical-align: top; }
.lt :deep(.v.nil) { color: var(--tx-4); }
.lt.fixcols { table-layout: fixed; }
.lt.fixcols :deep(td .v) { overflow: hidden; text-overflow: ellipsis; }
/* Libellé sur la ligne de base des autres en-têtes ; la case à cocher centrée */
.th-in { display: inline-flex; align-items: baseline; gap: 4px; }
/* Deux lignes : la flèche de tri sur la dernière, au pied de l'en-tête */
.w2 .th-in { align-items: last baseline; }
th .ck { align-self: center; }
.sort-i { flex: none; transition: transform 0.12s; }
.sort-i.up { transform: rotate(180deg); }
/* Colonne de chiffres : chevron dans la marge, à gauche du libellé, sans le décaler (12 px + 4 px d'écart) */
.sort-i.pre { margin-left: -16px; }
/* Squelette : un bloc par case, de la hauteur d'une ligne (19 px) ; .s : la seconde ligne (.sub, 16 px). Rangée de même hauteur
   que les rangées chargées (marges qui se fondent : 3 px sous la ligne, 6 px au-dessus de la seconde, soit 19 + 16 px) */
.lt .lt-skr .ui-sk { height: 13px; margin: 3px 0; }
.lt .lt-skr td:not(.l) .ui-sk { width: 60%; max-width: 64px; margin-left: auto; }
.lt .lt-skr .ui-sk.s { width: 50%; height: 10px; margin-top: 6px; }
.first { display: flex; align-items: flex-start; gap: 10px; }
.first-c { min-width: 0; }
.ck { margin: 2px 0 0; }
th .ck { margin: 0 6px 0 0; }
.retry { padding: 0; border: 0; background: transparent; color: var(--acc); font: inherit; font-weight: 500; cursor: pointer; }
</style>
