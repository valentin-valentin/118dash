<script setup>
/**
 * Squelette du premier chargement d'un tableau de Centres : les vrais en-têtes (colonnes, groupes, largeurs) et les libellés de
 * rangée connus avant les chiffres ; une barre courte par case, à droite comme les chiffres (D11).
 * Même balisage que ModelTable (ui-table, tr.grp, th.w2, .gs / .ge, .lbl / .d), rangées à la hauteur des vraies (54 px).
 *   t = { cls, lw, first, groups, cols: [{ label, w, cls }], rows: [{ label, cls, lcls }] } ; rangée sans libellé : barre.
 */
const props = defineProps({ t: { type: Object, required: true } })
const NB = (x) => x.replace(/ /g, '\u00a0')
const lines = (s) => {
    const p = String(s ?? '').split('\n')
    if (p.length > 1) return p.map(NB)
    return p[0].trim().split(/\s+/).length <= 2 ? [NB(p[0])] : p
}
const hasGs = (x) => String(x ?? '').split(' ').includes('gs')
const gsAt = (i) => !!props.t.groups && (i === 0 || hasGs(props.t.cols[i]?.cls))
const sep = (i) => [gsAt(i) && 'gs', gsAt(i + 1) && 'ge']
</script>

<template>
    <div class="ui-twrap">
        <div class="ui-tscroll">
            <table class="ui-table even sk" :class="[t.cls, t.groups && 'grouped']" aria-busy="true">
                <colgroup><col :style="{ width: t.lw }" /><col v-for="(c, i) in t.cols" :key="i" :style="c.w ? { width: c.w } : null" /></colgroup>
                <thead>
                    <tr v-if="t.groups" class="grp">
                        <th class="ge" />
                        <th v-for="(g, i) in t.groups" :key="i" :colspan="g.span" :class="[g.label && 'g', (g.gs || i === 0) && 'gs', i === t.groups.length - 1 && 'gl']"><span v-if="g.label" class="gl-t">{{ g.label }}</span></th>
                    </tr>
                    <tr>
                        <th class="l w2" :class="t.groups && 'ge'">{{ t.first }}</th>
                        <th v-for="(c, i) in t.cols" :key="i" class="w2" :class="[c.cls, ...sep(i)]">
                            <template v-for="(l, j) in lines(c.label)" :key="j">{{ j ? ' ' : '' }}<span class="hp">{{ l }}</span></template>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(r, k) in t.rows" :key="k" :class="r.cls ?? 'r-plain'">
                        <td class="l" :class="[r.lcls, t.groups && 'ge']">
                            <div v-if="r.label" class="lbl">{{ r.label }}</div>
                            <div v-else class="ui-sk lb" />
                            <div class="d" />
                        </td>
                        <td v-for="(c, i) in t.cols" :key="i" :class="sep(i)"><div class="ui-sk" /><div class="d" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<style scoped>
/* Barre de 19 px de haut (14 + 2 × 2,5) : la rangée garde la hauteur d'une vraie (valeur 19 px + seconde ligne 16 px) */
/* .ui-table.sk : plus fort que la règle du bloc d'attente de DetailDialog (320 px de haut), le squelette sert aussi dans une fenêtre */
.ui-table.sk .ui-sk { width: 48px; max-width: 70%; height: 14px; margin: 2.5px 0 2.5px auto; }
.ui-table.sk .ui-sk.lb { width: 72px; margin-left: 0; }
</style>
