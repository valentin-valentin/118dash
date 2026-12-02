<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { ChevronDown, X } from 'lucide-vue-next'
import { colorOf } from '@/lib/entityColor'

/**
 * Filtres de page : une pastille par filtre, toutes visibles.
 * Inactive : son nom (bord pointillé). Active : son nom, la valeur choisie en couleur et une croix pour l'effacer.
 * Chaque pastille ouvre une liste à cocher (avec recherche pour les longues listes). Pour les sources, des groupes en tête :
 * même nom sans le numéro final (Franck, Franck 2, Franck 3 → Franck).
 *   filters : objet réactif de la page (valeurs en tableaux ; min_duration en booléen, faux par défaut), modifié directement
 *   fields  : [{ k, label, opt (clé dans options) | fixed (liste), search, single, groups }]
 *   options : listes de choix (sources, providers…), comme renvoyées par /data/dashboard/filter-options ; un choix { off: true }
 *             (company désactivée) porte l'étiquette « désactivée »
 */
const props = defineProps({
    filters: { type: Object, required: true },
    fields: { type: Array, required: true },
    options: { type: Object, required: true },
    duration: { type: Boolean, default: true },
})

// Sources, providers, companies : chaque choix porte le carré de sa couleur (fd.entity, sinon d'après la liste d'options)
const ENTITY = { sources: 'source', providers: 'provider', companies: 'company' }
const entityOf = (fd) => fd.entity ?? ENTITY[fd.opt] ?? null
const swOf = (fd, label) => colorOf(entityOf(fd), label)
const optsOf = (fd) => (fd.fixed ?? props.options[fd.opt] ?? []).map((o) => (typeof o === 'object' ? o : { value: o, label: o }))
const labelOf = (fd, v) => optsOf(fd).find((o) => o.value === v)?.label ?? v
const summary = (fd) => {
    const v = props.filters[fd.k]
    return v.length > 1 ? `${labelOf(fd, v[0])} +${v.length - 1}` : labelOf(fd, v[0])
}

const sourceGroups = computed(() => {
    const map = new Map()
    ;(props.options.sources ?? []).forEach((o) => {
        const base = String(o.label).replace(/\s*\d+$/, '').trim()
        if (!base) return
        if (!map.has(base)) map.set(base, [])
        map.get(base).push(o.value)
    })
    return [...map.entries()].filter(([, ids]) => ids.length > 1).map(([label, ids]) => ({ label, ids }))
})
const groupOn = (g) => props.filters.source_id.length === g.ids.length && g.ids.every((id) => props.filters.source_id.includes(id))
const pickGroup = (g) => (props.filters.source_id = groupOn(g) ? [] : [...g.ids])

const open = ref(null)
const query = ref('')
const vFocus = { mounted: (el) => el.focus() }
function toggleOpen(k) {
    open.value = open.value === k ? null : k
    query.value = ''
}
const onDoc = (e) => !e.target.closest('[data-pop]') && (open.value = null)
const onKey = (e) => e.key === 'Escape' && (open.value = null)
onMounted(() => {
    document.addEventListener('mousedown', onDoc)
    document.addEventListener('keydown', onKey)
})
onBeforeUnmount(() => {
    document.removeEventListener('mousedown', onDoc)
    document.removeEventListener('keydown', onKey)
})

function shownOpts(fd) {
    const q = query.value.trim().toLowerCase()
    const list = optsOf(fd).filter((o) => !q || String(o.label).toLowerCase().includes(q))
    // Les choix faits d'abord ; les longues listes sont coupées à 200 (on cherche)
    return [...list.filter((o) => props.filters[fd.k].includes(o.value)), ...list.filter((o) => !props.filters[fd.k].includes(o.value))].slice(0, 200)
}
function toggleValue(fd, v) {
    const cur = props.filters[fd.k]
    if (fd.single) props.filters[fd.k] = cur[0] === v ? [] : [v]
    else props.filters[fd.k] = cur.includes(v) ? cur.filter((x) => x !== v) : [...cur, v]
}
const dirty = computed(() => props.fields.some((fd) => props.filters[fd.k].length) || (props.duration && props.filters.min_duration))
function resetAll() {
    props.fields.forEach((fd) => (props.filters[fd.k] = []))
    if (props.duration) props.filters.min_duration = false
}
</script>

<template>
    <div class="filters">
        <div v-for="fd in fields" :key="fd.k" class="pill" :class="filters[fd.k].length && 'act'" data-pop>
            <button type="button" class="pb" :aria-expanded="open === fd.k" @click="toggleOpen(fd.k)">
                <span class="pl">{{ fd.label }}</span>
                <template v-if="filters[fd.k].length"><span class="psep" /><span class="pv"><i v-if="entityOf(fd)" class="ui-sw" :class="swOf(fd, labelOf(fd, filters[fd.k][0])) && `c-${swOf(fd, labelOf(fd, filters[fd.k][0]))}`" />{{ summary(fd) }}</span></template>
                <ChevronDown v-else :size="13" :stroke-width="2" class="chev" />
            </button>
            <button v-if="filters[fd.k].length" type="button" class="px" :aria-label="`Effacer le filtre ${fd.label}`" @click="filters[fd.k] = []"><X :size="12" :stroke-width="2.2" /></button>
            <div v-if="open === fd.k" class="ui-pop" :class="fd.search && 'wide'">
                <input v-if="fd.search || optsOf(fd).length > 12" v-model="query" v-focus class="ui-input pop-q" type="search" :placeholder="`Chercher : ${fd.label.toLowerCase()}`" />
                <div v-if="fd.groups && sourceGroups.length && !query" class="pop-g">
                    <span class="pop-gl">Groupes</span>
                    <button v-for="g in sourceGroups" :key="g.label" type="button" class="gchip" :class="groupOn(g) && 'on'" @click="pickGroup(g)">{{ g.label }}<span>{{ g.ids.length }}</span></button>
                </div>
                <div class="ui-pop-l">
                    <label v-for="o in shownOpts(fd)" :key="o.value" class="ui-opt">
                        <input :type="fd.single ? 'radio' : 'checkbox'" :checked="filters[fd.k].includes(o.value)" @change="toggleValue(fd, o.value)" />
                        <span v-if="entityOf(fd)" class="ui-ent" :data-entity="entityOf(fd)"><i class="ui-sw" :class="swOf(fd, o.label) && `c-${swOf(fd, o.label)}`" />{{ o.label }}</span>
                        <!-- Catégorie à couleur d'identité (type d'alerte : o.sw) : le même carré que dans la page -->
                        <span v-else-if="o.sw" class="ui-ent"><i class="ui-sw" :class="`c-${o.sw}`" />{{ o.label }}</span>
                        <span v-else>{{ o.label }}</span>
                        <!-- Choix désactivé (company arrêtée) : gardé pour lire son historique, en fin de liste, étiquette grise comme les marques -->
                        <span v-if="o.off" class="ui-tag off">désactivée</span>
                    </label>
                    <div v-if="!shownOpts(fd).length" class="ui-opt empty">Aucun résultat</div>
                </div>
            </div>
        </div>
        <button v-if="duration" type="button" class="pill pb solo" :class="filters.min_duration && 'act'" :aria-pressed="filters.min_duration" @click="filters.min_duration = !filters.min_duration">
            <span class="pl" :class="filters.min_duration && 'on'">Appels de 10 s et plus</span>
        </button>
        <button v-if="dirty" type="button" class="reset" @click="resetAll">Effacer les filtres</button>
    </div>
</template>

<style scoped>
.filters { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; font-size: 13px; }
.pill { position: relative; display: inline-flex; align-items: center; height: 30px; box-sizing: border-box; border: 1px dashed var(--line-3); border-radius: 15px; background: var(--bg); white-space: nowrap; }
.pill:hover { background: var(--bg-hover); border-color: var(--tx-4); }
.pill.act { border-style: solid; border-color: var(--line-2); box-shadow: var(--shadow-1); }
.pb { display: inline-flex; align-items: center; gap: 6px; height: 100%; padding: 0 12px; border: 0; border-radius: 15px; background: transparent; color: var(--tx-2); font-weight: 500; }
.pill.act .pb { padding-right: 4px; }
.pb.solo { height: 30px; padding: 0 12px; border: 1px dashed var(--line-3); }
.pb.solo.act { padding-right: 12px; border: 1px solid var(--line-2); }
.pl.on { color: var(--acc); }
.psep { width: 1px; height: 13px; background: var(--line-2); }
.pv { color: var(--acc); max-width: 160px; overflow: hidden; text-overflow: ellipsis; }
.chev { color: var(--tx-3); margin-right: -3px; }
.px { width: 26px; height: 100%; padding: 0; border: 0; border-radius: 0 15px 15px 0; background: transparent; color: var(--tx-3); display: inline-flex; align-items: center; justify-content: center; }
.px:hover { color: var(--tx); }
.reset { height: 30px; padding: 0 6px; border: 0; background: transparent; color: var(--acc); font-size: 13px; font-weight: 500; }
.reset:hover { color: var(--acc-ink); }
.ui-opt .ui-tag.off { flex: none; height: 17px; padding: 0 6px; margin-left: -4px; font-size: 11px; overflow: visible; }
.pop-q { flex: none; width: auto; height: 32px; margin: 2px 2px 5px; }
.pop-g { flex: none; display: flex; flex-wrap: wrap; gap: 5px; padding: 6px 7px 9px; margin-bottom: 4px; border-bottom: 1px solid var(--line); }
.pop-gl { width: 100%; padding-bottom: 2px; font-size: 11.5px; font-weight: 500; color: var(--tx-3); }
.gchip { display: inline-flex; align-items: center; gap: 5px; height: 26px; padding: 0 10px; border: 1px solid var(--line-2); border-radius: 13px; background: var(--bg); font-size: 12.5px; font-weight: 500; color: var(--tx-2); }
.gchip span { color: var(--tx-3); font-weight: 400; }
.gchip:hover { border-color: var(--line-3); color: var(--tx); }
.gchip.on { border-color: var(--acc-line); background: var(--acc-bg); color: var(--acc-ink); }
/* Petits écrans : les filtres sur une ligne qui défile, au lieu de dix lignes */
@media (max-width: 900px) {
    /* Fondu au bord droit : signe que la rangée défile (règle P6) */
    .filters { flex-wrap: nowrap; overflow-x: auto; margin: 0 -14px; padding: 0 14px 4px; scrollbar-width: none; mask-image: linear-gradient(to right, #000 calc(100% - 36px), transparent); }
    .pill, .reset { flex: none; }
    .ui-pop { position: fixed; top: auto; left: 14px; right: 14px; width: auto; max-width: none; margin-top: 6px; }
}
</style>
