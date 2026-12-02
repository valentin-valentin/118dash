<script setup>
/**
 * Tableau décrit par un modèle (pages à plusieurs tableaux de même forme : Service).
 * t = {
 *   cls : classes de la table (dense, pin, ui-heat…), cols : [{ label, sub, tip, cls }], first : en-tête de la 1re colonne,
 *   groups : [{ label, span, tip, gs }] ou null (tr.grp ; libellé vide = colonnes sans groupe), widths : ['92px', null…],
 *   lw : largeur de la 1re colonne → colonnes de chiffres de même largeur (cw : largeur fixe de chacune, pour une carte ajustée ;
 *        cols[i].w : largeur d'une colonne dont l'en-tête d'un ou deux mots ne tient pas dans la largeur commune),
 *   tw : largeur du tableau (px) ; les colonnes de chiffres se partagent ce qui reste après lw (tableaux d'une même fenêtre),
 *   slot « label » (facultatif, { r }) : contenu de la 1re case d'une rangée (pastilles colorées…), à la place du libellé.
 *   rows : [{ key, cls, label, sub, lcls, ltip, strong, now, link, sw, cells: [{ v, c, tone, gap, tip, cls, span, key }] }], empty
 *   sw (rangée ou colonne) : couleur d'identité d'une catégorie (« orange »…, palette .ui-sw du thème) : carré devant le libellé
 *   d'une rangée ; au-dessus du libellé d'une colonne (.ui-sw.top : il n'élargit pas une colonne de chiffres)
 *   (tone : couleur de l'écart, gapTone de kit/table.js ; gap : sens déclaré de la colonne, posé en data-gap pour ui:check)
 *   Noms de sources, providers, companies : sub (rangée) ou v (case) en liste [[kind, nom], …] ; chacun porte le carré de sa
 *   couleur (EntityName), séparés par « · ». Libellé d'une rangée : ent [kind, nom] (carré de couleur) ou pc
 *   { company, provider } (pastilles d'une paire, Provider · Company : PcTags).
 * }
 * En-tête : un libellé d'un ou deux mots ne passe jamais à la ligne ; un libellé plus long ne se coupe qu'à l'endroit marqué
 * « \n », et chaque morceau reste sur une ligne. La sous-ligne d'en-tête (sub) n'existe que si une colonne en a une.
 * Seconde ligne (.d) : réservée dans toutes les rangées dès qu'une case du tableau a une comparaison ; vide dans une colonne
 * qui n'en a aucune, et sous un « — ». Clic sur une ligne .link : « row » ; sur une case avec key : « cell ».
 * Le tableau défile dans son cadre (.ui-tscroll) ; un fondu sur le bord droit dit qu'il reste du contenu à faire défiler.
 * Nom de groupe dans un <span class="gl-t"> : une page peut le garder visible au défilement sur téléphone.
 * Quand l'utiliser : un tableau de chiffres calculés (totaux, comparaisons, groupes) ; pour une liste d'enregistrements
 * (pagination, cases, tri, emplacements), ListTable. Règle des zéros commune : kit/table.js.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { NIL } from './table'
import EntityName from './EntityName.vue'
import PcTags from '@/components/sources/PcTags.vue'
import { ent as entOf } from '@/lib/entityColor'

const props = defineProps({ t: { type: Object, required: true } })
const emit = defineEmits(['row', 'cell'])
// Défilement : ombre de la colonne figée dès que le tableau a défilé, fondu à droite tant qu'il en reste
const el = ref(null)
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
    if (el.value) ro.observe(el.value)
    onScroll()
})
onBeforeUnmount(() => {
    box.value?.removeEventListener('scroll', onScroll)
    ro?.disconnect()
})
// En-tête : un ou deux mots sans « \n » restent sur une ligne ; chaque morceau marqué par « \n » aussi
const NB = (x) => x.replace(/ /g, ' ')
const lines = (s) => {
    const p = String(s ?? '').split('\n')
    if (p.length > 1) return p.map(NB)
    return p[0].trim().split(/\s+/).length <= 2 ? [NB(p[0])] : p
}
// « — » (absence) et zéro, quel que soit le format (0, 0,0, 0,0 %, 0 s, 0 h 00) : en gris (--tx-4), partout, ligne Total comprise
const cellCls = (c) => [c.cls, NIL.test(String(c.v ?? '')) && 'zero']
// Seconde ligne : réservée partout si une case en a une ; vide dans une colonne sans aucune comparaison et sous un « — »
const hasD = computed(() => props.t.rows.some((r) => r.cells?.some((c) => c.c)))
const colNil = computed(() => {
    const n = Math.max(0, ...props.t.rows.map((r) => r.cells?.length ?? 0))
    return Array.from({ length: n }, (_, i) => props.t.rows.every((r) => !r.cells?.[i]?.c || r.cells[i].c === '—'))
})
// 0 contre 0 (valeur et comparaison nulles au format affiché) : pas d'écart, « — » (règle A14 de Service, partout)
const dOf = (c, i) => (colNil.value[i] || c.v === '—' ? '' : c.c && NIL.test(String(c.v ?? '')) && NIL.test(String(c.c)) ? '—' : c.c ?? '')
// Tableau à groupes : filet devant chaque groupe, le premier compris (.gs), même espace avant le filet (.ge sur la colonne précédente)
const hasGs = (x) => String(x ?? '').split(' ').includes('gs')
const gsAt = (t, i) => !!t.groups && (i === 0 || hasGs(t.cols[i]?.cls))
const sepCls = (t, i) => [gsAt(t, i) && 'gs', gsAt(t, i + 1) && 'ge']
// En-têtes sur deux lignes (w2) : par défaut, et toujours dès qu'un libellé a une coupure voulue (« \n »)
const w2 = computed(() => props.t.w2 !== false || props.t.cols.some((c) => String(c.label ?? '').includes('\n')))
</script>

<template>
    <div class="ui-twrap" :class="more && 'more'">
        <div ref="box" class="ui-tscroll">
            <table ref="el" class="ui-table" :class="[t.cls, t.groups && 'grouped', (t.lw || t.widths) && 'even', t.tw && 'tw', scrolled && 'scrolled']" :style="t.tw ? { '--tw': `${t.tw}px` } : null">
                <colgroup v-if="t.widths"><col v-for="(w, i) in t.widths" :key="i" :style="w ? { width: w } : null" /></colgroup>
                <colgroup v-else-if="t.lw"><col :style="{ width: t.lw }" /><col v-for="(c, i) in t.cols" :key="i" :style="c.w ? { width: c.w } : t.cw ? { width: t.cw } : null" /></colgroup>
                <thead>
                    <tr v-if="t.groups" class="grp">
                        <th :class="t.groups && 'ge'" />
                        <th v-for="(g, i) in t.groups" :key="i" :colspan="g.span" :class="[g.label && 'g', (g.gs || i === 0) && 'gs', i === t.groups.length - 1 && 'gl']" :title="g.tip"><span v-if="g.label" class="gl-t">{{ g.label }}</span></th>
                    </tr>
                    <tr>
                        <th class="l" :class="[w2 && 'w2', t.groups && 'ge']">{{ t.first }}<div v-if="t.cols.some((c) => c.sub)" class="ui-thsub">&nbsp;</div></th>
                        <th v-for="(c, i) in t.cols" :key="i" :class="[w2 && 'w2', c.cls, c.sw && 'has-sw', ...sepCls(t, i)]" :title="c.tip">
                            <i v-if="c.sw" class="ui-sw top" :class="`c-${c.sw}`" />
                            <template v-for="(l, j) in lines(c.label)" :key="j">{{ j ? ' ' : '' }}<span class="hp">{{ l }}</span></template>
                            <div v-if="t.cols.some((x) => x.sub)" class="ui-thsub">{{ c.sub || ' ' }}</div>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="!t.rows.length"><td :colspan="t.cols.length + 1" class="l empty">{{ t.empty ?? 'Aucune donnée.' }}</td></tr>
                    <tr v-for="r in t.rows" :key="r.key ?? r.label" :class="[r.cls ?? 'r-plain', r.link && 'r-link']" @click="r.link && emit('row', r.link)">
                        <td v-if="r.grp" class="l ui-grp-row" :colspan="t.cols.length + 1">{{ r.label }}</td>
                        <template v-else>
                            <td class="l" :class="[r.lcls, t.groups && 'ge']" :title="r.ltip ?? r.label">
                                <slot name="label" :r="r"><PcTags v-if="r.pc" :p="{ company: entOf('company', r.pc.company), provider: entOf('provider', r.pc.provider) }" />
                                <div v-else-if="r.strong || r.sub" class="lbl"><EntityName v-if="r.ent" :kind="r.ent[0]" :name="r.ent[1]" /><template v-else>{{ r.label }}</template></div>
                                <EntityName v-else-if="r.ent" :kind="r.ent[0]" :name="r.ent[1]" />
                                <span v-else-if="r.sw" class="ui-ent"><i class="ui-sw" :class="`c-${r.sw}`" />{{ r.label }}</span>
                                <template v-else>{{ r.label }}</template></slot>
                                <div v-if="Array.isArray(r.sub) ? r.sub.length : r.sub" class="sub"><template v-if="Array.isArray(r.sub)"><template v-for="([k, n], j) in r.sub" :key="j">{{ j ? ' · ' : '' }}<EntityName :kind="k" :name="n" /></template></template><template v-else>{{ r.sub }}</template></div>
                                <span v-if="r.now" class="ui-now">{{ r.now }}</span>
                            </td>
                            <td v-for="(c, i) in r.cells" :key="i" :colspan="c.span" :class="[cellCls(c), ...sepCls(t, i)]" :title="c.tip" @click="c.key && (emit('cell', c.key), $event.stopPropagation())">
                                <div class="v"><template v-if="Array.isArray(c.v)"><template v-for="([k, n], j) in c.v" :key="j">{{ j ? ' · ' : '' }}<EntityName :kind="k" :name="n" /></template></template><template v-else>{{ c.v }}</template></div>
                                <div v-if="hasD" class="d" :class="[dOf(c, i) !== '—' && c.tone, dOf(c, i) === '—' && 'nil']" :data-gap="c.gap || null">{{ dOf(c, i) }}</div>
                            </td>
                        </template>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
