<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { Plus, X } from 'lucide-vue-next'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue'
import UndoBar from '@/components/kit/UndoBar.vue'
import Notice from '@/components/kit/Notice.vue'
import PcTags from '@/components/sources/PcTags.vue'
import { useScrollFade } from '@/composables/useScrollFade'
import { de, nf, pcFree, pcTagWidths, send, sendFailure, serverDown, serverOnly } from '@/lib/sources'

/**
 * Éditeur rapide de la répartition d'une source (retour du propriétaire, 01/12 : geste de tous les jours), ouvert depuis la
 * liste (clic sur la répartition d'une source) et depuis la fiche. Une rangée par Provider · Company : poids au clavier
 * (↑ ↓ : ±1, Maj : ±10), part recalculée en direct, attribués, libres, tarif CA (€/h, en second plan, réponse S10), retrait
 * (confirmation seulement si des numéros de ce Provider · Company sont attribués à la source en ce moment). Ajout : recherche
 * dans tous les Provider · Company (↑ ↓, Entrée), le poids du nouveau prend le focus.
 * Entrée (dans un poids, un tarif ou la recherche vide) ou ⌘↵ : enregistre (route dédiée, validée par le serveur, tout ou
 * rien) ; Échap : annule. Après l'enregistrement : fenêtre fermée, la page met sa répartition à jour (« saved »), UndoBar
 * « Annuler » qui remet la répartition d'avant.
 *   openFor(source, split, focusPc) ; source : { id, name, only_dedicated_phonenumber } ; split : lignes de la répartition
 *   (SourceController::splitOf) ; pcs : catalogue de tous les Provider · Company (pcCatalog) ; server : état de notre serveur
 *   (SourceController::ourServer).
 * Répartition en cours d'édition faite seulement de Provider static_routing : avertissement en haut, mis à jour à chaque ajout
 * ou retrait ; il n'empêche pas d'enregistrer (décision du propriétaire, 02/12).
 */
const props = defineProps({ pcs: { type: Array, default: () => [] }, server: { type: Object, default: null } })
const emit = defineEmits(['saved'])

const open = ref(false)
const src = ref(null)
const rows = ref([])
const error = ref('')
const busy = ref(false)
let initial = []
// Lignes d'avant, pour remettre l'affichage de la page en place à l'annulation
let previous = []
const mac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform)

const dec = (v) => (v == null || v === '' ? '' : String(v).replace('.', ','))
const toInt = (v) => (/^\s*\d+\s*$/.test(String(v ?? '')) ? Number(v) : null)
const toNum = (v) => {
    const t = String(v ?? '').trim().replace(/\s/g, '').replace(',', '.')
    if (!t) return null
    return /^\d+(\.\d+)?$/.test(t) ? Number(t) : NaN
}
const rowOf = (r) => ({ pc_id: r.pc_id, provider: r.provider, company: r.company, weight: String(r.weight), payout: dec(r.ca_rate), ca_rate_pc: r.ca_rate_pc, assigned: r.assigned ?? 0, free: r.free ?? 0, shared_with: r.shared_with ?? [], added: false })
const assoc = (list) => list.map((r) => ({ providers_companies_id: r.pc_id, weight: toInt(r.weight), payout: Number.isNaN(toNum(r.payout)) ? r.payout : toNum(r.payout) }))
const key = (a) => JSON.stringify([...a].sort((x, y) => x.providers_companies_id - y.providers_companies_id))

const wRefs = ref({})
const searchEl = ref(null)
async function focusWeight(pcId) {
    await nextTick()
    const el = wRefs.value[pcId] ?? wRefs.value[rows.value[0]?.pc_id]
    if (el) {
        el.focus()
        el.select()
    } else searchEl.value?.focus()
}
function openFor(source, split, focusPc = null) {
    src.value = source
    rows.value = split.map(rowOf)
    initial = assoc(rows.value)
    previous = splitOf(rows.value)
    error.value = ''
    q.value = ''
    searchOpen.value = false
    confirmRow.value = null
    open.value = true
    focusWeight(focusPc)
}

// ─── Calculs ─────────────────────────────────────────────────────────────────
const badW = (r) => toInt(r.weight) == null || toInt(r.weight) < 1
const badP = (r) => Number.isNaN(toNum(r.payout))
const invalid = computed(() => rows.value.some((r) => badW(r) || badP(r)))
const total = computed(() => rows.value.reduce((a, r) => a + (badW(r) ? 0 : toInt(r.weight)), 0))
const share = (r) => (!badW(r) && total.value ? `${nf((toInt(r.weight) / total.value) * 100, 0)} %` : '—')
const dirty = computed(() => key(assoc(rows.value)) !== key(initial))
const only = computed(() => serverOnly(rows.value))
const down = computed(() => serverDown(props.server))
const widths = computed(() => pcTagWidths([...rows.value, ...props.pcs]))
// Téléphone : le tableau défile dans la fenêtre, les colonnes hors de l'écran sont signalées par le fondu du kit
const { box, table, more } = useScrollFade()
// « avec … » dans l'infobulle seulement : une rangée de champs reste sur une ligne (comme le formulaire, revue N5, finition 2)
const tipFree = (r) => (r.shared_with.length ? `Partagés avec ${r.shared_with.join(', ')}` : undefined)
const status = computed(() => {
    if (error.value) return { t: error.value, err: true }
    if (invalid.value) return { t: rows.value.some(badW) ? 'Poids : un nombre entier, 1 au moins.' : 'Tarif CA : un montant par heure, par exemple 12,50.', err: true }
    if (dirty.value) return { t: 'Modifié, pas encore enregistré' }
    return { t: '' }
})

// ─── Clavier ─────────────────────────────────────────────────────────────────
// Tab : d'un poids au poids suivant (Maj : au précédent) ; après le dernier, l'ordre de la page (tarif CA, retrait). Changer
// deux poids : clic, chiffre, Tab, chiffre, Entrée (5 gestes ; relecture nuit 2)
function weightKey(e, r) {
    if (e.key === 'Tab') {
        const i = rows.value.indexOf(r) + (e.shiftKey ? -1 : 1)
        const next = rows.value[i] && wRefs.value[rows.value[i].pc_id]
        if (next) {
            e.preventDefault()
            next.focus()
        }
    } else if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
        e.preventDefault()
        const step = (e.shiftKey ? 10 : 1) * (e.key === 'ArrowUp' ? 1 : -1)
        r.weight = String(Math.max(1, (toInt(r.weight) ?? 0) + step))
        nextTick(() => e.target.select())
    } else if (e.key === 'Enter') {
        e.preventDefault()
        save()
    }
}
function onKey(e) {
    if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) {
        save()
        return true
    }
    if (e.key === 'Escape' && searchOpen.value && q.value) {
        q.value = ''
        searchOpen.value = false
        return true
    }
    return false
}

// ─── Ajout ───────────────────────────────────────────────────────────────────
const q = ref('')
const searchOpen = ref(false)
const hi = ref(0)
const fold = (t) => String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const options = computed(() => {
    const used = new Set(rows.value.map((r) => r.pc_id))
    const words = fold(q.value).split(/[\s·]+/).filter(Boolean)
    // Company désactivée : pas proposée à l'ajout (une ligne déjà dans la répartition reste, modifiable)
    return props.pcs.filter((p) => !p.off && !used.has(p.id) && words.every((w) => fold(p.label).includes(w)))
})
watch(q, (v) => {
    hi.value = 0
    if (v) searchOpen.value = true
})
function pick(p) {
    rows.value.push({ ...rowOf({ pc_id: p.id, provider: p.provider, company: p.company, weight: 1, ca_rate: null, ca_rate_pc: p.payout, free: pcFree(p, src.value) }), added: true })
    q.value = ''
    searchOpen.value = false
    focusWeight(p.id)
}
function searchKey(e) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault()
        searchOpen.value = true
        const n = options.value.length
        if (n) hi.value = (hi.value + (e.key === 'ArrowDown' ? 1 : n - 1)) % n
    } else if (e.key === 'Enter') {
        e.preventDefault()
        if (searchOpen.value && q.value && options.value.length) pick(options.value[hi.value])
        else if (!q.value) save()
    }
}

// ─── Retrait ─────────────────────────────────────────────────────────────────
const confirmRow = ref(null)
const confirmOpen = computed({ get: () => !!confirmRow.value, set: (v) => !v && (confirmRow.value = null) })
function remove(r, force = false) {
    if (!force && !r.added && r.assigned > 0) {
        confirmRow.value = r
        return
    }
    rows.value = rows.value.filter((x) => x !== r)
    confirmRow.value = null
    nextTick(() => searchEl.value?.focus())
}

// ─── Enregistrement et annulation ────────────────────────────────────────────
const bar = ref(null)
let barTimer = null
function flash(b) {
    clearTimeout(barTimer)
    bar.value = b
    barTimer = setTimeout(() => (bar.value = null), 12000)
}
onBeforeUnmount(() => clearTimeout(barTimer))
// Lignes de la répartition après l'enregistrement, pour que la page se mette à jour sans attendre son rechargement
const splitOf = (list) => {
    const t = list.reduce((a, r) => a + toInt(r.weight), 0)
    return [...list].sort((a, b) => toInt(b.weight) - toInt(a.weight)).map((r) => ({ pc_id: r.pc_id, provider: r.provider, company: r.company, label: `${r.provider.name} · ${r.company.name}`, weight: toInt(r.weight), share: t ? (toInt(r.weight) / t) * 100 : null, ca_rate: toNum(r.payout), ca_rate_pc: r.ca_rate_pc, free: r.free, assigned: r.assigned, shared_with: r.shared_with }))
}
async function put(sourceId, associations) {
    await send('PUT', `/data/sources/${sourceId}/split`, { associations })
}
async function save() {
    if (busy.value || confirmRow.value) return
    if (invalid.value) {
        const bad = rows.value.find((r) => badW(r))
        if (bad) focusWeight(bad.pc_id)
        return
    }
    if (!dirty.value) {
        open.value = false
        return
    }
    busy.value = true
    error.value = ''
    const s = src.value
    const before = initial
    const prev = previous
    try {
        await put(s.id, assoc(rows.value))
        open.value = false
        emit('saved', { sourceId: s.id, split: splitOf(rows.value) })
        flash({ text: `Répartition ${de(s.name)} enregistrée`, undo: { s, before, prev } })
    } catch (e) {
        error.value = sendFailure('la répartition', e, 'enregistrée')
    } finally {
        busy.value = false
    }
}
async function undo() {
    const u = bar.value?.undo
    if (!u) return
    bar.value = null
    try {
        await put(u.s.id, u.before)
        emit('saved', { sourceId: u.s.id, split: u.prev })
        flash({ text: `Répartition ${de(u.s.name)} rétablie` })
    } catch (e) {
        flash({ text: sendFailure('la répartition', e, 'rétablie'), tone: 'error' })
    }
}

// États déclarés (lib/sourcesStates.js) : premier Provider · Company proposé à l'ajout
const addFirst = () => options.value.length && pick(options.value[0])
defineExpose({ openFor, src, rows, error, confirmRow, bar, q, searchOpen, open, flash, remove, addFirst })
</script>

<template>
    <DetailDialog v-model:open="open" :title="src ? `Répartition ${de(src.name)}` : 'Répartition'" fit link :on-key="onKey">
        <div v-if="src" class="se" :style="widths">
            <div v-if="only" class="warn">
                <Notice tone="warn" :closable="false"><span class="l">Aucun numéro ne sera affiché si notre serveur est désactivé ou en panne. Ajoutez un fournisseur qui passe par Voxnode.</span><span v-if="down" class="l now">{{ down[0].toUpperCase() + down.slice(1) }} en ce moment : cette source n'affiche aucun numéro.</span></Notice>
            </div>
            <div class="ui-twrap" :class="more && 'more'"><div ref="box" class="ui-tscroll">
                <table ref="table" class="ui-table se-t">
                    <thead>
                        <tr>
                            <th class="l">Provider · Company</th>
                            <th class="w" title="Ordre d'essai : les Provider · Company sont essayés dans un ordre tiré au hasard selon leur poids ; un Provider · Company sans numéro libre passe au suivant. Le poids n'est pas une exclusivité. ↑ ↓ : plus ou moins 1 (Maj : 10)">Poids<span class="sh ph hd">&nbsp;· Part</span></th>
                            <th class="sh" title="Poids / somme des poids de la source : part des tirages où ce Provider · Company est essayé en premier">Part</th>
                            <th title="Numéros de ce Provider · Company que la source détient en ce moment">Attribués</th>
                            <th title="Numéros libres de ce Provider · Company (ni attribués, ni dédiés à une autre source) ; « avec … » : les mêmes numéros servent aussi une source d'un autre partenaire">Libres</th>
                            <th class="ca" title="Notre chiffre d'affaires par heure de communication sur ce Provider · Company, pour cette source ; vide : celui du Provider · Company. Sans effet sur le reverse versé à la source">Tarif CA</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="!rows.length"><td colspan="6" class="l empty">Aucun Provider · Company : la source ne recevra pas de numéro.</td></tr>
                        <!-- Total en haut, part « — » (la somme des parts vaut toujours 100 %) : la convention de la fiche -->
                        <tr v-if="rows.length > 1" class="r-total">
                            <td class="l"><span class="lbl">Total</span></td>
                            <td class="ro tw"><span class="v">{{ nf(total) }}</span><span class="sh ph zero">—</span></td>
                            <td class="ro zero sh"><span class="v">—</span></td>
                            <td class="ro" :class="!rows.reduce((a, r) => a + r.assigned, 0) && 'zero'"><span class="v">{{ nf(rows.reduce((a, r) => a + r.assigned, 0)) }}</span></td>
                            <td class="ro"><span class="v">{{ nf(rows.reduce((a, r) => a + r.free, 0)) }}</span></td>
                            <td class="ro zero"><span class="v">—</span></td>
                        </tr>
                        <tr v-for="r in rows" :key="r.pc_id" class="r-plain" :class="r.added && 'r-new'">
                            <td class="l"><div class="pc v"><PcTags :p="r" /><button type="button" class="ui-btn icon sm" :title="`Retirer ${r.provider.name} · ${r.company.name}`" :aria-label="`Retirer ${r.provider.name} · ${r.company.name}`" @click="remove(r)"><X :size="14" :stroke-width="2" /></button></div></td>
                            <td class="w"><span class="ui-field num" :class="badW(r) && 'bad'"><input :ref="(el) => (wRefs[r.pc_id] = el)" v-model="r.weight" inputmode="numeric" autocomplete="off" :aria-label="`Poids de ${r.provider.name} · ${r.company.name}`" @keydown="weightKey($event, r)" @focus="$event.target.select()" /></span><span class="sh ph" :class="share(r) === '—' && 'zero'">{{ share(r) }}</span></td>
                            <td class="ro sh" :class="share(r) === '—' && 'zero'"><span class="v">{{ share(r) }}</span></td>
                            <td class="ro" :class="!r.assigned && 'zero'"><span class="v">{{ nf(r.assigned) }}</span></td>
                            <td class="ro" :class="!r.free && 'zero'" :title="tipFree(r)"><span class="v">{{ nf(r.free) }}</span></td>
                            <td class="ca"><span class="ui-field num" :class="badP(r) && 'bad'"><input v-model="r.payout" inputmode="decimal" autocomplete="off" :placeholder="r.ca_rate_pc != null ? nf(r.ca_rate_pc, 2) : ''" :aria-label="`Tarif CA de ${r.provider.name} · ${r.company.name}`" @keydown.enter.prevent="save" /><span class="sfx">€/h</span></span></td>
                        </tr>
                    </tbody>
                </table>
            </div></div>
            <div class="add">
                <label class="ui-find full"><Plus :size="14" :stroke-width="2" /><input ref="searchEl" v-model="q" type="search" placeholder="Ajouter un Provider · Company" aria-label="Ajouter un Provider · Company" autocomplete="off" @keydown="searchKey" @focus="searchOpen = true" @click="searchOpen = true" @blur="searchOpen = false" /></label>
                <div v-if="searchOpen && (q || options.length)" class="opts" role="listbox" aria-label="Provider · Company">
                    <button v-for="(p, i) in options" :key="p.id" type="button" role="option" class="ui-opt" :class="i === hi && 'hi'" :aria-selected="i === hi" @mousedown.prevent="pick(p)" @mousemove="hi = i">
                        <PcTags :p="p" /><span class="of" :class="!pcFree(p, src) && 'nil'">{{ nf(pcFree(p, src)) }} libre{{ pcFree(p, src) > 1 ? 's' : '' }}</span>
                    </button>
                    <p v-if="!options.length" class="none">Aucun Provider · Company pour « {{ q }} ».</p>
                </div>
            </div>
        </div>
        <template #foot>
            <span class="st" :class="status.err ? 'ui-neg' : 'ui-muted'" :role="status.err ? 'alert' : undefined">{{ status.t }}</span>
            <button type="button" class="ui-btn" @click="open = false">Annuler</button>
            <button type="button" class="ui-btn primary" :disabled="busy || invalid" @click="save">{{ busy ? 'Enregistrement…' : 'Enregistrer' }}<span v-if="!busy" class="ui-kbd">{{ mac ? '⌘↵' : 'Ctrl ↵' }}</span></button>
        </template>
    </DetailDialog>

    <ConfirmDialog
        v-model:open="confirmOpen"
        :title="confirmRow ? `Retirer ${confirmRow.provider.name} · ${confirmRow.company.name} ?` : ''"
        :text="confirmRow ? `${nf(confirmRow.assigned)} numéro${confirmRow.assigned > 1 ? 's' : ''} de ce Provider · Company ${confirmRow.assigned > 1 ? 'sont attribués' : 'est attribué'} ${src ? `à ${src.name}` : ''} en ce moment. Le retrait sera fait à l'enregistrement de la répartition.` : ''"
        action="Retirer"
        danger
        @confirm="remove(confirmRow, true)"
    />

    <UndoBar :text="bar?.text ?? ''" :tone="bar?.tone ?? 'ok'" :action="bar?.undo ? 'Annuler' : ''" @act="undo" @close="bar = null" />
</template>

<style scoped>
.se { min-width: 640px; }
/* Avertissement « notre serveur seulement » en haut de la fenêtre, aux marges du contenu (20 px, 14 sur téléphone) */
.warn { padding: 16px 20px 4px; }
.warn :deep(.ui-alert) { padding-top: 10px; padding-bottom: 10px; }
.warn .l { display: block; line-height: 19px; }
.warn .now { margin-top: 2px; color: var(--neg); font-weight: 500; }
.se-t td { vertical-align: middle; padding-top: 6px; padding-bottom: 6px; }
.se-t td.ro .v { line-height: 30px; }
.se-t td.w .ui-field { width: 72px; }
.se-t td.ca .ui-field { width: 108px; }
.se-t th.ca { color: var(--tx-4); }
.se-t .pc { line-height: 30px; white-space: nowrap; }
/* Retirer : au bout du Provider · Company, sur sa rangée (pas de colonne sans en-tête, T17) */
.se-t .pc .ui-btn { margin-left: 12px; vertical-align: middle; }
/* Rangée Total à la hauteur des rangées de champs (T17) */
.se-t .r-total td .lbl { line-height: 30px; }
.se-t tr.r-new td { background: var(--acc-bg); }
.add { position: relative; padding: 12px 20px 16px; border-top: 1px solid var(--line); }
.opts { display: flex; flex-direction: column; max-height: 232px; margin-top: 6px; padding: 4px; overflow-y: auto; border-radius: 8px; box-shadow: var(--shadow-pop); background: var(--bg); }
.opts .ui-opt { justify-content: space-between; flex: none; }
.opts .ui-opt.hi { background: var(--bg-muted); }
.opts .of { font-size: 12.5px; color: var(--tx-3); font-variant-numeric: tabular-nums; }
.opts .of.nil { color: var(--tx-4); }
.opts .none { margin: 0; padding: 8px 9px; color: var(--tx-3); font-size: 13px; }
.st { flex: 1 1 0; min-width: 0; font-size: 12.5px; }
/* Part dans la case du poids : téléphone seulement (la colonne Part y est masquée) */
.se-t .sh.ph { display: none; }
@media (max-width: 600px) {
    /* Pastilles à la largeur de leurs noms (pas celle du catalogue) : Provider · Company, poids et part tiennent à 390 px */
    .se { --pc-pw: 0px !important; --pc-cw: 0px !important; }
    .se-t .pc .ui-btn { margin-left: 6px; }
    .se-t td.w { white-space: nowrap; padding-left: 4px; }
    .se-t th.w, .se-t td.w { padding-right: 14px; }
    .se-t td.w .ui-field { width: 48px; }
    .se-t .sh.ph { display: inline-block; min-width: 34px; margin-left: 6px; text-align: right; line-height: 30px; font-variant-numeric: tabular-nums; }
    .se-t .sh.ph.zero { color: var(--tx-4); }
    .se-t th .sh.ph.hd { min-width: 0; margin-left: 0; line-height: inherit; }
    .se-t th.sh, .se-t td.sh { display: none; }
}
@media (max-width: 900px) {
    .se { min-width: 0; }
    .add { padding: 12px 14px 14px; }
    .warn { padding: 14px 14px 4px; }
}
</style>
