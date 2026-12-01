<script setup>
import { reactive } from 'vue'
import { Plus, X } from 'lucide-vue-next'
import TextField from './TextField.vue'

/**
 * Configuration clé → valeur, en lecture ou en saisie.
 * Rangée : { k, v, secret, tail, keep }. Un secret arrive sans sa valeur (seulement ses 4 derniers signes, « tail ») :
 *   - en lecture : « •••• 4f2a » et « Afficher », qui demande la valeur au serveur (prop reveal(k) → Promise<string>) ;
 *   - en saisie : gardé tel quel (keep) tant qu'on ne clique pas « Remplacer », qui ouvre un champ vide pour la nouvelle valeur.
 * Lecture : émet la liste de faits du kit (dl.ui-facts : pas de 20 px, libellé --tx-3 dans la police du texte), valeur à chasse fixe.
 * inherit : rangées héritées (configuration du provider), montrées en gris pour les clés que la liste ne redéfinit pas.
 * errors : { index: message } sous la rangée concernée.
 */
const rows = defineModel({ type: Array, default: () => [] })
const props = defineProps({
    readonly: { type: Boolean, default: false },
    reveal: { type: Function, default: null },
    inherit: { type: Array, default: () => [] },
    inheritLabel: { type: String, default: '' },
    empty: { type: String, default: 'Aucune clé.' },
    errors: { type: Object, default: () => ({}) },
})
const shown = reactive({})
const busy = reactive({})
async function show(k) {
    if (shown[k] != null) { delete shown[k]; return }
    if (!props.reveal) return
    busy[k] = true
    try { shown[k] = await props.reveal(k) } catch { shown[k] = '(illisible)' } finally { busy[k] = false }
}
const inherited = () => props.inherit.filter((i) => !rows.value.some((r) => r.k === i.k))
const mask = (r) => `•••• ${r.tail ?? ''}`
const add = () => rows.value.push({ k: '', v: '', secret: false, keep: false })
const remove = (i) => rows.value.splice(i, 1)
const replace = (r) => { r.keep = false; r.v = '' }
// Valeur longue (URL) : coupure permise après « / . ? & = » (<wbr>, rien de copié en plus) plutôt qu'en plein mot
const cuts = (v) => String(v ?? '').split(/(?<=[/.?&=])/)
</script>

<template>
    <p v-if="readonly && !rows.length && !inherited().length" class="kit-kv none">{{ empty }}</p>
    <dl v-else-if="readonly" class="ui-facts kit-kv ro">
        <div v-for="r in rows" :key="r.k">
            <dt>{{ r.k }}</dt>
            <dd>
                <template v-if="r.secret">
                    <span class="m">{{ shown[r.k] ?? mask(r) }}</span>
                    <button v-if="reveal" type="button" class="ui-more sh" :disabled="busy[r.k]" @click="show(r.k)">{{ shown[r.k] != null ? 'Masquer' : 'Afficher' }}</button>
                </template>
                <span v-else class="m"><template v-if="r.v === ''">(vide)</template><template v-for="(x, j) in cuts(r.v)" v-else :key="j"><wbr v-if="j" />{{ x }}</template></span>
            </dd>
        </div>
        <div v-for="r in inherited()" :key="`i-${r.k}`" class="inh">
            <dt>{{ r.k }}</dt>
            <dd><span class="m"><template v-if="r.secret">{{ mask(r) }}</template><template v-for="(x, j) in cuts(r.v)" v-else :key="j"><wbr v-if="j" />{{ x }}</template></span><span v-if="inheritLabel" class="from">{{ inheritLabel }}</span></dd>
        </div>
    </dl>
    <div v-else class="kit-kv">
        <div v-for="(r, i) in rows" :key="i" class="r edit">
            <TextField v-model="r.k" mono :readonly="r.secret && r.keep" :invalid="!!errors[i]" placeholder="clé" label="Clé" />
            <span v-if="r.secret && r.keep" class="kept">
                <span class="m">{{ mask(r) }}</span>
                <button type="button" class="ui-more" @click="replace(r)">Remplacer</button>
            </span>
            <TextField v-else v-model="r.v" mono placeholder="valeur" label="Valeur" />
            <button type="button" class="ui-btn icon rm" :aria-label="`Retirer ${r.k}`" @click="remove(i)"><X :size="14" :stroke-width="2" /></button>
            <p v-if="errors[i]" class="err">{{ errors[i] }}</p>
        </div>
        <div v-for="r in inherited()" :key="`i-${r.k}`" class="r edit inh">
            <span class="k-i">{{ r.k }}</span>
            <span class="m">{{ r.secret ? mask(r) : r.v }}<span v-if="inheritLabel" class="from">{{ inheritLabel }}</span></span>
            <span />
        </div>
        <button type="button" class="ui-more add" @click="add"><Plus :size="13" :stroke-width="2.2" />Ajouter une clé</button>
    </div>
</template>

<style scoped>
.kit-kv { min-width: 0; font-size: 13px; }
div.kit-kv { display: flex; flex-direction: column; gap: 6px; width: 100%; }
.none { margin: 0; color: var(--tx-3); }
.r { display: grid; grid-template-columns: 140px minmax(0, 1fr); gap: 4px 16px; align-items: baseline; min-width: 0; }
.m { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; color: var(--tx); overflow-wrap: anywhere; }
.inh .m, .inh dt, .k-i { color: var(--tx-3); }
/* Clé héritée en saisie : non modifiable, écrite comme en lecture (police du texte) ; la chasse fixe reste aux champs qu'on tape */
.k-i { overflow-wrap: anywhere; }
/* « du provider » : jamais coupé (étiquette d'héritage) */
.from { margin-left: 8px; font-family: var(--ui-font); font-size: 12px; color: var(--tx-3); white-space: nowrap; }
/* « Afficher » : lien du kit, à la hauteur d'une ligne de faits (20 px) */
.sh { height: 20px; margin-left: 10px; font-size: 12.5px; vertical-align: top; }
.ui-more:disabled { color: var(--tx-3); cursor: default; }
.edit { grid-template-columns: 150px minmax(0, 1fr) 30px; align-items: center; gap: 4px 8px; }
/* Rangée héritée : hauteur d’un champ (30 px), clé au x du texte saisi dans les champs (bord + 11 px) */
.edit.inh { min-height: 30px; padding-left: 11px; }
.kept { display: flex; align-items: center; gap: 12px; height: 30px; padding: 0 10px; box-sizing: border-box; border: 1px dashed var(--line-2); border-radius: 7px; }
.kept .ui-more, .add { font-size: 12.5px; }
.err { grid-column: 1 / -1; margin: 0; font-size: 12.5px; color: var(--neg); }
.add { align-self: flex-start; gap: 4px; margin-top: 2px; height: 24px; }
@media (max-width: 600px) {
    .r { grid-template-columns: minmax(0, 1fr); }
    .edit { grid-template-columns: minmax(0, 1fr) 30px; }
    .edit > :first-child { grid-column: 1 / -1; }
    .edit.inh { grid-template-columns: minmax(0, 1fr); }
}
</style>
