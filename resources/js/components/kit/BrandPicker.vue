<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { ExternalLink, Plus } from 'lucide-vue-next'
import DetailDialog from './DetailDialog.vue'
import { brandKey } from '@/lib/brandName'
import { formatPhone } from '@/lib/calls'
import { typeLabel } from '@/lib/marques'

/**
 * Palette de recherche d'une marque (640 px) : nom, autre nom ou numéro, comme le softphone (accents, casse, espaces ignorés).
 * Ordre : clé identique, nom qui commence pareil, autre nom qui commence pareil, nom qui contient, autre nom qui contient,
 * numéro ; à égalité, fiches activées d'abord, puis le plus de transferts sur 30 jours. « Créer « X » » en dernière ligne, sauf si une fiche porte déjà ce nom.
 * ↑ / ↓ : résultat précédent / suivant ; Entrée : choisit (émet « pick » avec la fiche, ou « create » avec le texte).
 * Sans aucune fiche trouvée, rien n'est en surbrillance : « Créer « X » » se choisit d'une flèche ou d'un clic, jamais par
 * un Entrée réflexe (O1 du tour 2).
 *   brands : [{ id, name, aliases, keys, enabled, phone, norm, type, country, t30 }] (null = chargement) ; error : message.
 */
const open = defineModel('open', { type: Boolean, default: false })
const props = defineProps({
    brands: { type: Array, default: null },
    error: { type: String, default: '' },
    query: { type: String, default: '' },
    createLabel: { type: Boolean, default: true },
})
const emit = defineEmits(['pick', 'create'])

const q = ref('')
const active = ref(0)
const input = ref(null)
const listEl = ref(null)
watch(open, async (o) => {
    if (!o) return
    q.value = props.query
    await nextTick()
    resetActive()
    input.value?.focus()
    input.value?.select()
})
// Premier résultat en surbrillance ; aucun s'il n'y a que « Créer »
const resetActive = () => (active.value = results.value.length ? 0 : -1)
watch(q, () => nextTick(resetActive))
watch(() => props.brands, () => nextTick(resetActive))

const nf = (n) => Number(n).toLocaleString('fr-FR').replace(/\u202f/g, '\u00a0')
const results = computed(() => {
    const list = props.brands ?? []
    const k = brandKey(q.value)
    const digits = q.value.replace(/\D/g, '').replace(/^(33|0)/, '')
    if (!k && digits.length < 4) return list.slice().sort((a, b) => b.t30 - a.t30 || a.name.localeCompare(b.name, 'fr')).slice(0, 30).map((b) => ({ b, via: null }))
    const out = []
    for (const b of list) {
        const nameKey = b.keys[0] ?? ''
        const aliasKeys = b.keys.slice(1)
        let tier = null
        let via = null
        if (k && b.keys.includes(k)) {
            tier = 0
            if (nameKey !== k) via = b.aliases[aliasKeys.indexOf(k)] ?? null
        } else if (k && nameKey.startsWith(k)) tier = 1
        else if (k && aliasKeys.some((x) => x.startsWith(k))) {
            tier = 2
            via = b.aliases[aliasKeys.findIndex((x) => x.startsWith(k))]
        } else if (k.length >= 2 && nameKey.includes(k)) tier = 3
        else if (k.length >= 2 && aliasKeys.some((x) => x.includes(k))) {
            tier = 4
            via = b.aliases[aliasKeys.findIndex((x) => x.includes(k))]
        } else if (digits.length >= 4 && String(b.phone ?? '').replace(/\D/g, '').includes(digits)) tier = 5
        if (tier !== null) out.push({ b, via, tier })
    }
    out.sort((x, y) => x.tier - y.tier || Number(y.b.enabled) - Number(x.b.enabled) || y.b.t30 - x.b.t30 || x.b.name.localeCompare(y.b.name, 'fr'))
    return out.slice(0, 30)
})
// « Créer » seulement si aucune fiche ne porte déjà ce nom (nom ou autre nom, même clé) : le serveur refuserait la création (N7)
const taken = computed(() => results.value.some((r) => r.tier === 0))
const rows = computed(() => [...results.value, ...(props.createLabel && q.value.trim() && !taken.value ? [{ create: q.value.trim() }] : [])])

function choose(i = active.value) {
    const r = i >= 0 ? rows.value[i] : null
    if (!r) return
    if (r.create) emit('create', r.create)
    else emit('pick', r.b)
    open.value = false
}
function move(d) {
    const n = rows.value.length
    if (!n) return
    active.value = active.value < 0 ? (d > 0 ? 0 : n - 1) : (active.value + d + n) % n
    nextTick(() => listEl.value?.querySelector('.bp-o.act')?.scrollIntoView({ block: 'nearest' }))
}
function onKey(e) {
    if (e.key === 'ArrowDown') return move(1), true
    if (e.key === 'ArrowUp') return move(-1), true
    if (e.key === 'Enter' && !e.metaKey && !e.ctrlKey) {
        if (!e.repeat) choose()
        return true
    }
    return false
}
// Fiches au même nom (même clé) : le pays, le type et le n° de fiche en tête de la seconde ligne pour les distinguer
// (« désactivée » est déjà à côté du nom), comme « 2 fiches · FR / BE » du dossier
const twins = computed(() => {
    const n = new Map()
    for (const b of props.brands ?? []) if (b.keys[0]) n.set(b.keys[0], (n.get(b.keys[0]) ?? 0) + 1)
    return n
})
const twinText = (b) => ((twins.value.get(b.keys[0]) ?? 0) > 1 ? [b.country || 'sans pays', typeLabel(b.type) || null, `n° ${b.id}`].filter(Boolean).join(' · ') : null)
const sub = (r) => [twinText(r.b), r.via && `autre nom : ${r.via}`, r.b.phone ? formatPhone(r.b.phone) : 'sans numéro', r.b.t30 ? `${nf(r.b.t30)} transferts sur 30 j${r.b.t30_shared > 1 ? ` (communs à ${r.b.t30_shared} fiches)` : ''}` : null].filter(Boolean).join(' · ')
</script>

<template>
    <DetailDialog v-model:open="open" title="Chercher une marque" sub="nom, autre nom ou numéro" fit :on-key="onKey">
        <div class="bp">
            <input ref="input" v-model="q" class="ui-input bp-q" type="search" placeholder="Darty, 01 23 45 67 89…" aria-label="Chercher une marque" aria-controls="bp-list" autocomplete="off" spellcheck="false" />
            <div id="bp-list" ref="listEl" class="bp-l" role="listbox" aria-label="Marques">
                <p v-if="error" class="ui-note ui-neg bp-e">Impossible de charger les marques. Erreur : {{ error }}</p>
                <template v-else-if="!brands"><div v-for="n in 6" :key="n" class="ui-sk" /></template>
                <template v-else>
                    <div v-for="(r, i) in rows" :key="r.create ? 'create' : r.b.id" class="bp-o" :class="i === active && 'act'" role="option" :aria-selected="i === active" @mousemove="active = i" @click="choose(i)">
                        <template v-if="r.create">
                            <!-- Texte au x des noms des résultats ; le + à droite, à la place de l'icône de fiche (D18) -->
                            <div class="bp-t"><div class="bp-n">Créer « {{ r.create }} »</div></div>
                            <span class="bp-pl"><Plus :size="14" :stroke-width="2.2" /></span>
                        </template>
                        <template v-else>
                            <div class="bp-t">
                                <div class="bp-n">{{ r.b.name }}<span v-if="!r.b.enabled" class="ui-tag bp-tag">désactivée</span></div>
                                <div class="bp-s">{{ sub(r) }}</div>
                            </div>
                            <a :href="`/brands/${r.b.id}/edit`" target="_blank" class="bp-f" title="Ouvrir la fiche dans un nouvel onglet" aria-label="Ouvrir la fiche" @click.stop><ExternalLink :size="13" :stroke-width="2" /></a>
                        </template>
                    </div>
                    <p v-if="!results.length && !q.trim()" class="ui-note bp-e">Aucune marque.</p>
                </template>
            </div>
            <div class="bp-h"><span class="ui-kbd">↑</span><span class="ui-kbd">↓</span> choisir <span class="ui-kbd">↵</span> désigner <span class="ui-kbd">Échap</span> fermer</div>
        </div>
    </DetailDialog>
</template>

<style scoped>
.bp { width: 640px; max-width: 100%; display: flex; flex-direction: column; }
/* Texte du champ et texte des résultats au même x (16 px du bord) */
.bp-q { margin: 14px 8px 8px; width: auto; height: 34px; padding-left: 7px; font-size: 14px; }
.bp-l { max-height: min(420px, calc(100vh - 300px)); overflow-y: auto; padding: 0 0 8px; }
.bp-l .ui-sk { margin: 14px 16px; }
/* Résultat sous le curseur clavier : même style que la ligne ouverte des listes (.r-sel) */
.bp-o { display: flex; align-items: center; gap: 10px; min-height: 48px; padding: 6px 12px 6px 16px; cursor: pointer; }
.bp-o.act { background: var(--acc-bg); box-shadow: inset 2px 0 0 var(--acc); }
.bp-f { visibility: hidden; }
.bp-o.act .bp-f, .bp-o:hover .bp-f { visibility: visible; }
.bp-t { flex: 1; min-width: 0; }
.bp-n { display: flex; align-items: center; gap: 8px; font-weight: 500; line-height: 19px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.bp-s { font-size: 12px; line-height: 16px; color: var(--tx-3); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.bp-tag { height: 18px; font-size: 11px; }
.bp-pl { flex: none; display: inline-flex; width: 26px; height: 26px; align-items: center; justify-content: center; color: var(--acc); }
.bp-f { flex: none; display: inline-flex; width: 26px; height: 26px; align-items: center; justify-content: center; border-radius: 6px; color: var(--tx-3); }
.bp-f:hover { background: var(--bg-muted); color: var(--tx); }
.bp-e { padding: 14px 16px; }
.bp-h { display: flex; align-items: center; gap: 5px; padding: 10px 16px; border-top: 1px solid var(--line); font-size: 12px; color: var(--tx-3); }
.bp-h .ui-kbd:not(:first-child) { margin-left: 10px; }
.bp-h .ui-kbd + .ui-kbd { margin-left: 2px; }
@media (max-width: 900px) {
    .bp-h { display: none; }
}
</style>
