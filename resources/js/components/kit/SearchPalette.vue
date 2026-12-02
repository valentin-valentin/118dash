<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import {
    Ban, Briefcase, Building2, ChevronRight, Clock, Hash, LoaderCircle, Headphones, Inbox, Phone, PhoneIncoming, Radio, Search, Tag, TriangleAlert, UserRound,
} from 'lucide-vue-next'
import EntityName from './EntityName.vue'
import PcTags from '@/components/sources/PcTags.vue'
import { ent } from '@/lib/entityColor'
import { pushKeys } from './keys'
import { formatPhone } from '@/lib/calls'
import { findPages, groupsOf, palette, pushRecent, readRecent } from '@/lib/search'

/**
 * Recherche globale : le champ de la barre du haut et sa palette de résultats (⌘K / Ctrl+K l'ouvre, voir AppLayout).
 * Le serveur (GET /data/search?q=, SearchController) cherche appels, numéros, appelants, liste noire, marques, demandes,
 * agents, sources et fournisseurs ; les pages et vues (props.pages) sont cherchées ici. Groupes de 5 au plus, « Voir les N… »
 * vers la page filtrée. Champ vide : recherches récentes (ce navigateur) et vues hors menu (« Aller à »).
 * Clavier (pile kit/keys.js, au-dessus de la page tant que la palette est ouverte) : ↑ / ↓ choisir, Entrée ouvrir
 * (attend la réponse en cours si on tape vite), Échap fermer. ⌘ / Ctrl + clic : nouvel onglet.
 * Saisie envoyée 150 ms après la dernière touche ; une réponse dépassée est annulée (AbortController).
 * Accessibilité : champ role=combobox, liste role=listbox, résultat actif par aria-activedescendant.
 *   pages : [{ label, sub, href, icon, words }] (menu et vues) ; placeholder.
 */
const props = defineProps({
    pages: { type: Array, required: true },
    placeholder: { type: String, default: 'Rechercher' },
})

const input = ref(null)
const root = ref(null)
const listEl = ref(null)
const active = ref(0)
const data = ref(null) // dernière réponse du serveur
const dataQ = ref('') // saisie de cette réponse ('' : réponse attendue)
const shownQ = ref('') // saisie de la réponse affichée (gardée pendant l'attente : la liste ne change pas de forme)
const error = ref('')
const recent = ref([])
let ctrl = null
let timer = null
let pendingEnter = false // Entrée tapée avant la réponse : ouvre le premier résultat à l'arrivée (ou rien en cas d'erreur, délai 10 s)

const ICONS = { call: Phone, caller: PhoneIncoming, number: Hash, blacklist: Ban, 'blacklist-add': Ban, brand: Tag, request: Inbox, agent: UserRound, 'agent-alerts': TriangleAlert, 'brand-calls': PhoneIncoming, 'agent-review': Headphones, 'agent-centre': Building2, source: Radio, company: Briefcase, provider: Briefcase }
const pageIcon = (href) => props.pages.find((p) => p.href === href)?.icon ?? Search
const iconOf = (r) => (r.kind === 'page' ? r.icon ?? pageIcon(r.href) : ICONS[r.kind] ?? Search)

const q = computed(() => palette.q.trim())
// Groupes : réponse du serveur (gardée jusqu'à la suivante, sans clignotement) et pages cherchées ici
const groups = computed(() => {
    if (!q.value) {
        const g = []
        if (recent.value.length) g.push({ key: 'recent', label: 'Récents', rows: recent.value.map((r) => ({ ...r, recent: true })) })
        // Aller à : les vues hors menu (le menu est déjà à gauche), sans celles déjà dans les récents
        const seen = new Set(recent.value.map((r) => r.href))
        g.push({ key: 'views', label: 'Aller à', rows: props.pages.filter((p) => !p.menu && !seen.has(p.href)).map((p) => ({ kind: 'page', icon: p.icon, title: p.label, sub: p.sub, href: p.href })) })
        return g
    }
    const shown = stale.value && data.value ? shownQ.value : q.value
    return groupsOf(data.value, findPages(shown, props.pages), shown)
})
// Résultats à la suite (clavier) : lignes, puis « Voir les N… » de chaque groupe
const rows = computed(() => groups.value.flatMap((g) => [...g.rows, ...(g.more ? [{ kind: 'more', title: g.more.label, href: g.more.href }] : [])]))
const indexed = computed(() => {
    let i = 0
    return groups.value.map((g) => ({ ...g, rows: g.rows.map((r) => ({ ...r, i: i++ })), more: g.more ? { ...g.more, i: i++ } : null }))
})
const stale = computed(() => !!q.value && dataQ.value !== q.value)
const empty = computed(() => q.value.length >= 2 && !stale.value && !error.value && !rows.value.length)

async function fetchNow(text) {
    ctrl?.abort()
    ctrl = new AbortController()
    const signal = ctrl.signal
    error.value = ''
    // En attente de cette réponse : ni « Aucun résultat » ni ancienne erreur
    dataQ.value = ''
    palette.busy = true
    if (palette.hold) return // état de contrôle « chargement » (Dashboard) : la réponse n'arrive pas
    const c = ctrl
    const timeout = setTimeout(() => c.abort('timeout'), 10000)
    try {
        if (palette.fail) throw new Error('HTTP 500')
        const r = await fetch(`/data/search?q=${encodeURIComponent(text)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal })
        if (r.status === 401 || r.status === 419) throw new Error('session')
        if (!r.ok) throw new Error(`HTTP ${r.status}`)
        const j = await r.json()
        // Réponse dépassée (on a retapé entre-temps) : ignorée
        if (signal.aborted || text !== q.value) return
        data.value = j
        dataQ.value = text
        shownQ.value = text
    } catch (e) {
        if (text !== q.value) return
        // Pas de réponse en 10 s : erreur (une annulation par la frappe, elle, se tait)
        if (e.name === 'AbortError' && signal.reason !== 'timeout') return
        data.value = null
        dataQ.value = text
        error.value = signal.reason === 'timeout' ? 'délai dépassé' : e.message || 'erreur'
    } finally {
        clearTimeout(timeout)
    }
    palette.busy = false
    active.value = first()
    if (error.value) pendingEnter = false // en erreur, l'Entrée en attente n'ouvre rien
    if (pendingEnter) {
        pendingEnter = false
        choose(active.value < 0 && touch ? 0 : active.value)
    }
}
watch(q, (text) => {
    clearTimeout(timer)
    ctrl?.abort() // la réponse en vol ne sert plus
    pendingEnter = false
    error.value = ''
    active.value = text && !touch ? 0 : -1
    if (!text) {
        ctrl?.abort()
        data.value = null
        dataQ.value = ''
        error.value = ''
        palette.busy = false
        return
    }
    // Un seul signe : trop court pour chercher (rien d'affiché, pas de « Aucun résultat »)
    if (text.length < 2) {
        ctrl?.abort()
        data.value = null
        dataQ.value = text
        error.value = ''
        palette.busy = false
        return
    }
    palette.busy = true
    timer = setTimeout(() => fetchNow(text), 150)
})
watch(() => palette.fail, () => {
    if (!q.value) return
    palette.busy = true
    fetchNow(q.value)
})

// ─── Ouverture, fermeture ───────────────────────────────────────────────────
let offKeys = null
watch(() => palette.open, async (o) => {
    offKeys?.()
    offKeys = o ? pushKeys(onKey, { modal: true }) : null
    if (o) {
        recent.value = readRecent()
        active.value = first()
        await nextTick()
        if (document.activeElement !== input.value) {
            input.value?.focus()
            input.value?.select()
        }
    }
})
const close = () => {
    palette.open = false
    pendingEnter = false
}
const outside = (e) => palette.open && !root.value?.contains(e.target) && close()
onMounted(() => document.addEventListener('mousedown', outside))
onBeforeUnmount(() => {
    document.removeEventListener('mousedown', outside)
    offKeys?.()
    ctrl?.abort()
    clearTimeout(timer)
})

function choose(i, e) {
    const r = rows.value[i]
    if (!r) return
    if (e && (e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1)) return // nouvel onglet : le lien fait le travail
    e?.preventDefault()
    if (r.kind !== 'more') pushRecent(r)
    close()
    palette.q = ''
    input.value?.blur()
    router.visit(r.href)
}
function move(d) {
    const n = rows.value.length
    // Liste pas à jour (réponse attendue) : les flèches attendent la nouvelle liste
    if (!n || stale.value) return
    active.value = active.value < 0 ? (d > 0 ? 0 : n - 1) : (active.value + d + n) % n
    nextTick(() => listEl.value?.querySelector('.sp-o.act')?.scrollIntoView({ block: 'nearest' }))
}
function onKey(e) {
    if (e.key === 'ArrowDown') return move(1), true
    if (e.key === 'ArrowUp') return move(-1), true
    if (e.key === 'Enter' && !e.isComposing) {
        if (e.repeat) return true
        // Saisie pas encore partie ou réponse attendue : Entrée ouvre le premier résultat de la réponse
        // Écran tactile (aucune ligne surlignée) : la touche OK du clavier ouvre la première ligne
        if (error.value === 'session') reload()
        else if (error.value) fetchNow(q.value) // en erreur, Entrée relance la recherche
        else if (stale.value) pendingEnter = true
        else choose(active.value < 0 && touch && q.value ? 0 : active.value)
        return true
    }
    if (e.key === 'Escape') {
        close()
        input.value?.blur()
        return true
    }
    if (e.key === 'Tab') close()
    return false
}
const optId = (i) => `sp-o-${i}`
const reload = () => window.location.reload()
// Champ vide : aucune ligne active tant qu'on n'a pas pressé ↓ (Entrée ne change pas de page par réflexe)
// Écran tactile : pas de ligne active (sans clavier, elle se lirait comme une ligne choisie)
const touch = typeof matchMedia !== 'undefined' && matchMedia('(hover: none)').matches
// « Inscrire sur la liste noire » seul : pas actif (un Entrée réflexe n'ouvre pas l'inscription ; le fait est dans le sous-titre)
const first = () => (q.value && !touch && !(rows.value.length === 1 && rows.value[0].kind === 'blacklist-add') ? 0 : -1)
// Raccourci rappelé dans le champ : ⌘K sur Mac, Ctrl K ailleurs
const kbdLabel = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent) ? '⌘K' : 'Ctrl K'
defineExpose({ focus: () => input.value?.focus() })
</script>

<template>
    <div ref="root" class="sp" :class="palette.open && 'open'">
        <div class="search">
            <!-- Recherche en cours : la loupe tourne (la réponse précédente reste affichée, en retrait) -->
            <LoaderCircle v-if="palette.busy && q" class="sp-spin" :size="15" :stroke-width="2" />
            <Search v-else :size="15" :stroke-width="2" />
            <input
                ref="input"
                v-model="palette.q"
                type="search"
                role="combobox"
                :placeholder="placeholder"
                aria-label="Rechercher"
                aria-autocomplete="list"
                aria-controls="sp-list"
                :aria-expanded="palette.open && !!(rows.length || error || empty)"
                :aria-activedescendant="palette.open && active >= 0 && rows.length ? optId(active) : undefined"
                autocomplete="off"
                spellcheck="false"
                @focus="palette.open = true"
                @click="palette.open = true"
            />
            <kbd>{{ kbdLabel }}</kbd>
        </div>
        <div v-if="palette.open && (rows.length || error || empty)" class="sp-pop" data-ui-ok>
            <div id="sp-list" ref="listEl" class="sp-l" :class="stale && 'stale'" role="listbox" aria-label="Résultats de la recherche" :aria-busy="stale">
                <div v-for="g in indexed" :key="g.key" role="group" :aria-labelledby="`sp-g-${g.key}`">
                    <div :id="`sp-g-${g.key}`" class="ui-pop-sec sp-sec">
                        <Clock v-if="g.key === 'recent'" :size="12" :stroke-width="2" />{{ g.label }}
                    </div>
                    <a
                        v-for="r in g.rows"
                        :id="optId(r.i)"
                        :key="r.i"
                        :href="r.href"
                        class="sp-o"
                        :class="[r.i === active && 'act', (r.kind === 'page' || !r.sub) && 'one', r.kind === 'blacklist' && 'bad', r.kind === 'blacklist-add' && 'add']"
                        role="option"
                        :aria-selected="r.i === active"
                        tabindex="-1"
                        @mousemove="active = r.i"
                        @click="choose(r.i, $event)"
                    >
                        <component :is="iconOf(r)" class="sp-i" :size="16" :stroke-width="1.75" />
                        <span class="sp-t">
                            <span class="sp-n"><span class="sp-nt"><EntityName v-if="r.ent" :kind="r.ent" :name="r.title" /><template v-else>{{ r.title }}</template></span><span v-if="r.tag" class="ui-tag sp-tag" :class="r.bad && 'bad'">{{ r.tag }}</span></span>
                            <!-- Numéro : company, provider et source en couleur, comme dans Numéros (PcTags : la company d'abord) -->
                            <span v-if="r.pc || r.src" class="sp-s sp-ents" :aria-label="r.sub"><PcTags v-if="r.pc" :p="{ provider: ent('provider', r.pc.provider), company: ent('company', r.pc.company) }" /><template v-if="r.src"><template v-if="r.pc"> · </template>affiché à <EntityName kind="source" :name="r.src" /></template></span>
                            <span v-else-if="r.sub" class="sp-s">{{ r.sub }}</span>
                        </span>
                    </a>
                    <a
                        v-if="g.more"
                        :id="optId(g.more.i)"
                        :href="g.more.href"
                        class="sp-o sp-more"
                        :class="g.more.i === active && 'act'"
                        role="option"
                        :aria-selected="g.more.i === active"
                        tabindex="-1"
                        @mousemove="active = g.more.i"
                        @click="choose(g.more.i, $event)"
                    >{{ g.more.label }}<ChevronRight :size="14" :stroke-width="2" /></a>
                </div>
                <p v-if="error === 'session'" role="status" class="ui-note ui-neg sp-e">Session expirée. <button type="button" class="ui-more" @click="reload">Recharger la page</button></p>
                <p v-else-if="error" role="status" class="ui-note ui-neg sp-e" :title="`Erreur : ${error}`">Impossible de chercher. <button type="button" class="ui-more" @click="fetchNow(q)">Réessayer</button></p>
                <p v-else-if="empty && data?.number" role="status" class="ui-note sp-e">{{ formatPhone(data.number) }} : {{ data.number.startsWith('+33') ? 'aucun appel, ni' : 'pas' }} dans le parc, ni sur la liste noire, ni comme numéro de transfert.</p>
                <p v-else-if="empty && data?.missing" role="status" class="ui-note sp-e">Aucun appel {{ /^\d+$/.test(data.missing) ? 'n° ' : '' }}{{ data.missing }}.</p>
                <p v-else-if="empty" role="status" class="ui-note sp-e">Aucun résultat pour « {{ q }} ».</p>
            </div>
            <div v-if="rows.length" class="sp-h"><span class="ui-kbd">↑</span><span class="ui-kbd">↓</span> choisir <template v-if="active >= 0"><span class="ui-kbd">↵</span> ouvrir </template><span class="ui-kbd">Échap</span> fermer</div>
        </div>
    </div>
</template>

<style scoped>
.sp { position: relative; flex: 0 1 440px; min-width: 0; }
.search { display: flex; align-items: center; gap: 9px; height: 34px; padding: 0 11px; box-sizing: border-box; border-radius: 8px; background: var(--bg-muted); color: var(--tx-3); border: 1px solid transparent; }
.search:focus-within { background: var(--bg); border-color: var(--acc-line); box-shadow: 0 0 0 3px var(--acc-bg); }
.search input { flex: 1; min-width: 0; border: 0; outline: 0; background: transparent; color: var(--tx); font: inherit; }
.search input::placeholder { color: var(--tx-3); }
.search input::-webkit-search-cancel-button { display: none; }
kbd { font: 500 11px Inter, sans-serif; color: var(--tx-3); padding: 1px 6px; border-radius: 5px; background: var(--bg); box-shadow: 0 0 0 1px var(--line-2); }
.sp.open kbd { visibility: hidden; }

/* Palette : sous le champ, 640 px (comme la palette des marques) */
.sp-pop { position: absolute; top: calc(100% + 6px); left: 0; z-index: 30; width: min(640px, calc(100vw - var(--side-w) - 48px)); display: flex; flex-direction: column; border-radius: 10px; background: var(--bg); box-shadow: var(--shadow-pop); color: var(--tx); font-size: 13.5px; overflow: hidden; }
.sp-l { max-height: min(480px, calc(100vh - var(--top-h) - 72px)); overflow-y: auto; padding: 4px 0 6px; }
.sp-sec { display: flex; align-items: center; gap: 5px; padding-left: 16px; padding-right: 16px; }
.sp-l > div:first-child .sp-sec { margin-top: 0; border-top: 0; }
/* Résultat sous le curseur clavier : même style que la palette des marques (.bp-o) */
.sp-o { display: flex; align-items: center; gap: 12px; min-height: 44px; padding: 5px 16px; box-sizing: border-box; color: var(--tx); text-decoration: none; cursor: pointer; }
.sp-o.act { background: var(--acc-bg); box-shadow: inset 2px 0 0 var(--acc); }
.sp-i { flex: none; color: var(--tx-3); }
.sp-o.act .sp-i { color: var(--acc); }
.sp-t { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.sp-n { display: flex; align-items: center; gap: 8px; min-width: 0; font-weight: 500; line-height: 19px; }
/* Titre long : « … » dans son propre élément (text-overflow ne coupe pas le texte posé directement dans un flex), l'étiquette reste */
.sp-nt { min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sp-s { font-size: 12px; line-height: 16px; color: var(--tx-3); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sp-ents { display: block; }
/* Page du menu ou vue : une ligne, la rubrique à droite (liste courte à parcourir) */
.sp-o.one { min-height: 34px; }
.sp-o.one .sp-t { flex-direction: row; align-items: baseline; gap: 12px; }
.sp-o.one .sp-s { margin-left: auto; flex: none; }
.sp-tag { flex: none; height: 18px; font-size: 11px; }
/* Numéro inscrit sur la liste noire : mis en avant (fond et filet rouges, titre rouge) ; « Inscrire » reste une action discrète */
.sp-o.bad { background: color-mix(in srgb, var(--neg) 8%, var(--bg)); box-shadow: inset 3px 0 0 var(--neg); }
.sp-o.bad.act { background: color-mix(in srgb, var(--neg) 14%, var(--bg)); box-shadow: inset 3px 0 0 var(--neg); }
.sp-o.bad .sp-i, .sp-o.bad .sp-nt { color: var(--neg); }
.sp-o.bad .sp-nt { font-weight: 600; }
.sp-tag.bad { background: color-mix(in srgb, var(--neg) 14%, var(--bg)); color: var(--neg); }
.sp-o.add .sp-nt { font-weight: 400; color: var(--tx-2); }
/* « Voir les N… » : lien d'une ligne, au x des titres */
.sp-l.stale .sp-o { opacity: 0.55; pointer-events: none; }
@media (hover: none) {
    .sp-h { display: none; }
}
.sp-spin { flex: none; color: var(--acc); animation: sp-spin 0.8s linear infinite; }
@keyframes sp-spin { to { transform: rotate(360deg); } }
.sp-more { min-height: 32px; gap: 2px; padding-left: 44px; font-size: 13px; font-weight: 500; color: var(--acc-ink); }
.sp-e { padding: 12px 16px; }
.sp-h { display: flex; align-items: center; gap: 5px; padding: 9px 16px; border-top: 1px solid var(--line); font-size: 12px; color: var(--tx-3); }
.sp-h .ui-kbd:not(:first-child) { margin-left: 10px; }
.sp-h .ui-kbd + .ui-kbd { margin-left: 2px; }
@media (max-width: 900px) {
    .sp { flex: 1 1 auto; }
    kbd, .sp-h { display: none; }
    /* Téléphone : toute la largeur sous la barre du haut */
    .sp-pop { position: fixed; top: calc(var(--top-h) + 4px); left: 8px; right: 8px; width: auto; }
    .sp-l { max-height: calc(100vh - var(--top-h) - 24px); }
}
</style>
