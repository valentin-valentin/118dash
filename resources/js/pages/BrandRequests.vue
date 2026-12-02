<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import { useMediaQuery } from '@vueuse/core'
import { ArrowLeft, ChevronDown, ChevronLeft, ChevronRight, ExternalLink, Info, Keyboard, Pause, Phone, Play } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import AudioBar from '@/components/kit/AudioBar.vue'
import BrandPicker from '@/components/kit/BrandPicker.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FormRow from '@/components/kit/FormRow.vue'
import Notice from '@/components/kit/Notice.vue'
import SelectField from '@/components/kit/SelectField.vue'
import TextArea from '@/components/kit/TextArea.vue'
import ShortcutSheet from '@/components/kit/ShortcutSheet.vue'
import SearchField from '@/components/kit/SearchField.vue'
import UndoBar from '@/components/kit/UndoBar.vue'
import HandledTab from '@/components/marques/HandledTab.vue'
import { pushKeys } from '@/components/kit/keys'
import { player, play, seek, skip, toggle } from '@/composables/useAudioPlayer'
import { call as callNumber, isInCall, normalizeNumber } from '@/composables/useSoftphone'
import { refreshBrandRequests, useBrandRequests } from '@/composables/useBrandRequests'
import { brandKey } from '@/lib/brandName'
import { formatPhone } from '@/lib/calls'
import { xsrfToken } from '@/lib/csrf'
import { normalizeFr } from '@/lib/phone'
import { agentName, api, conflictText, day, dayTime, errText, lineLabel, ms, nf, plural, resultText, typeLabel, until, when } from '@/lib/marques'

/**
 * Marques demandées : les marques que les agents n'ont pas trouvées. Une demande = les appels en attente d'un même nom tapé.
 * Pour chacune : l'associer à une fiche, créer la marque, la classer sans marque ou la passer. Piles (ce qui est facile
 * d'abord), liste et dossier, barre de décision, clavier cloisonné, palette, lot avec récapitulatif, annulation.
 * Plan et décisions : docs/refonte/marques/plan.md (§ 8) et revues.md. Calculs : BrandRequestController, BrandRequestTriage.
 */
const props = defineProps({
    types: { type: Array, default: () => [] },
    openKey: { type: String, default: null },
})

const narrow = useMediaQuery('(max-width: 900px)')
// Jeton de ce poste (onglet) pour la réservation des dossiers ouverts : gardé dans sessionStorage (un par onglet), il
// survit à un rechargement, qui reprend donc sa propre demande au lieu de la trouver « ouverte sur un autre poste » (O4)
const TOKEN = (() => {
    const make = () => Math.random().toString(36).slice(2, 12)
    try {
        const t = sessionStorage.getItem('brand-requests-token') || make()
        sessionStorage.setItem('brand-requests-token', t)
        return t
    } catch {
        return make()
    }
})()

// ─── Onglet (dans l'adresse) ──────────────────────────────────────────────────
// « traitees » ; « handled » : ancienne adresse (favoris)
const tab = ref(['traitees', 'handled'].includes(new URLSearchParams(window.location.search).get('tab')) ? 'handled' : 'pending')
watch(tab, (t) => {
    const u = new URL(window.location.href)
    t === 'handled' ? u.searchParams.set('tab', 'traitees') : u.searchParams.delete('tab')
    u.searchParams.delete('key')
    u.searchParams.delete('demande')
    window.history.replaceState(window.history.state, '', u)
})

// ─── Liste « À traiter » ──────────────────────────────────────────────────────
const L = reactive({ data: null, error: null, loading: false })
const known = ref(new Set())
const pile = ref(null)
const q = ref('')
const sel = ref(null)
// Demandes traitées pendant la séance : restent barrées jusqu'au prochain rafraîchissement
const done = reactive({})
const checked = ref([])
const SKIP_KEY = 'brand-requests-skipped'
const readSkipped = () => {
    try {
        return JSON.parse(localStorage.getItem(SKIP_KEY) ?? '[]')
    } catch {
        return []
    }
}
const skipped = ref(readSkipped())
const showSkipped = ref(false)
watch(skipped, (v) => {
    try {
        localStorage.setItem(SKIP_KEY, JSON.stringify(v.slice(-500)))
    } catch {
        // stockage indisponible : les demandes passées ne sont gardées que pour la séance
    }
})

const items = computed(() => L.data?.items ?? [])
const byKey = computed(() => new Map(items.value.map((i) => [i.key, i])))
const skippedSet = computed(() => new Set(skipped.value))
const live = (i) => known.value.has(i.key)
const qKey = computed(() => brandKey(q.value))
const pileCount = (n) => items.value.filter((i) => i.pile === n && live(i) && !done[i.key]).length
// Pendant une recherche, chaque pile dit combien de résultats elle contient (N7)
const piles = computed(() => (L.data?.piles ?? []).map((p) => ({ ...p, count: pileCount(p.n), found: qKey.value ? items.value.filter((i) => i.pile === p.n && live(i) && !done[i.key] && i.find.includes(qKey.value)).length : null })))
const pileLabel = (n) => L.data?.piles.find((p) => p.n === n)?.label ?? ''
// Pendant une recherche : d'abord ce qui distingue la demande (proposition, écart), puis la pile ; « pas encore transcrite » ou
// « numéro pas encore cherché » disent déjà la pile 4 (O7)
const searchSub = (i) => {
    const p = i.pile === 4 && i.sub ? '' : pileLabel(i.pile)
    return i.sub ? (p ? `${i.sub} · ${p.charAt(0).toLowerCase()}${p.slice(1)}` : i.sub) : p
}
const incoming = computed(() => items.value.filter((i) => !live(i)))
const pileSkipped = computed(() => items.value.filter((i) => i.pile === pile.value && live(i) && skippedSet.value.has(i.key) && !done[i.key]))
const shown = computed(() => {
    if (qKey.value) return items.value.filter((i) => live(i) && i.find.includes(qKey.value))
    const list = items.value.filter((i) => i.pile === pile.value && live(i))
    // Demandes ouvertes sur un autre poste : en bas de la pile, avant les passées (D2)
    const main = [...list.filter((i) => !skippedSet.value.has(i.key) && !i.held), ...list.filter((i) => !skippedSet.value.has(i.key) && i.held)]
    return showSkipped.value ? [...main, ...list.filter((i) => skippedSet.value.has(i.key))] : main
})
const totalPending = computed(() => items.value.filter((i) => live(i) && !done[i.key]).length)
// Compteur de l'onglet « À traiter » dans tous les états (chargement, erreur, Traitées) : celui du menu tant que la liste
// n'est pas là, pour que les onglets ne changent pas de largeur (N11, D17)
const { count: menuCount } = useBrandRequests()
const tabCount = computed(() => (L.data ? totalPending.value : menuCount.value?.brands ?? null))
// Une seule source pour le même chiffre : dès que la liste est là, le menu et le lien de la page Marques prennent le compteur
// de l'onglet (après une action, une annulation, un lot, une demande traitée ailleurs), D5, N2
watch(() => (L.data ? totalPending.value : null), (n) => {
    if (n != null && menuCount.value?.brands !== n) menuCount.value = { calls: 0, ...menuCount.value, brands: n }
})
// Stock par ancienneté (premier appel), recalculé sur les demandes encore à traiter : la somme suit le compteur (A5)
const stockTip = computed(() => {
    if (!L.data) return ''
    const s = { lt1: 0, d1_7: 0, d7_14: 0, gt14: 0 }
    const now = Date.now()
    for (const i of items.value) {
        if (!live(i) || done[i.key]) continue
        const d = (now - new Date(i.first_at).getTime()) / 864e5
        s[d < 1 ? 'lt1' : d < 7 ? 'd1_7' : d < 14 ? 'd7_14' : 'gt14']++
    }
    return `Demandes en attente, selon leur premier appel : moins d'un jour ${nf(s.lt1)} · 1 à 7 jours ${nf(s.d1_7)} · 7 à 14 jours ${nf(s.d7_14)} · plus de 14 jours ${nf(s.gt14)}`
})
const lotable = (i) => !!i.lot && !done[i.key] && !i.held && !narrow.value
const pileLot = computed(() => shown.value.filter(lotable))

let listReq = 0
// keepDone : après une action de la page, les lignes traitées pendant la séance restent à leur place, barrées ; le
// rafraîchissement périodique (30 s, retour sur l'onglet) les retire
async function loadList({ keepDone = false } = {}) {
    const id = ++listReq
    L.loading = true
    try {
        const j = await api(`/data/brand-requests?token=${TOKEN}`)
        if (id !== listReq) return
        const first = !L.data
        if (keepDone && L.data) {
            const have = new Set(j.items.map((i) => i.key))
            const old = L.data.items
            old.forEach((it, n) => {
                if (!done[it.key] || have.has(it.key)) return
                const prev = old.slice(0, n).reverse().find((x) => have.has(x.key))
                const at = prev ? j.items.findIndex((x) => x.key === prev.key) + 1 : 0
                j.items.splice(at, 0, it)
                have.add(it.key)
            })
        }
        L.data = j
        L.error = null
        if (first) {
            known.value = new Set(j.items.map((i) => i.key))
            const want = props.openKey && j.items.find((i) => i.key === props.openKey)
            pile.value = want?.pile ?? j.piles.find((p) => p.count)?.n ?? 1
            if (!narrow.value || props.openKey) open(props.openKey ?? firstOf(shown.value))
        } else {
            // Les demandes traitées ailleurs sortent ; la demande ouverte qui a disparu dit qu'elle a été traitée ailleurs
            const keys = new Set(j.items.map((i) => i.key))
            known.value = new Set([...known.value].filter((k) => keys.has(k)))
            checked.value = checked.value.filter((k) => keys.has(k))
            for (const k of Object.keys(done)) if (!keys.has(k)) delete done[k]
            if (D.key && !keys.has(D.key) && !done[D.key] && D.data && !D.data.handled) checkGone(D.key)
        }
    } catch (e) {
        if (id === listReq) L.error = e.message
    } finally {
        if (id === listReq) L.loading = false
    }
}
function showIncoming() {
    known.value = new Set([...known.value, ...incoming.value.map((i) => i.key)])
}
function setPile(n) {
    pile.value = n
    q.value = ''
    showSkipped.value = false
    checked.value = []
    pileMenu.value = false
    if (!narrow.value) open(firstOf(shown.value))
}
const firstOf = (list) => list.find((i) => !done[i.key] && !i.held)?.key ?? null
// Pendant une recherche, le dossier montre une demande de la liste : la première trouvée, ou aucune (N7). Les touches
// n'agissent jamais sur une demande que la liste ne montre plus
let qTimer = null
watch(() => (qKey.value ? `${qKey.value}|${shown.value.map((i) => i.key).join()}` : ''), () => {
    clearTimeout(qTimer)
    if (!qKey.value || narrow.value) return
    qTimer = setTimeout(() => {
        if (qKey.value && !shown.value.some((i) => i.key === D.key)) open(firstOf(shown.value), { focus: false })
    }, 250)
})
const pileMenu = ref(false)

// ─── Sélection pour le lot ────────────────────────────────────────────────────
function toggleCheck(key) {
    const i = byKey.value.get(key)
    if (!i || !lotable(i)) return
    checked.value = checked.value.includes(key) ? checked.value.filter((k) => k !== key) : [...checked.value, key]
}
const allChecked = computed(() => pileLot.value.length > 0 && pileLot.value.every((i) => checked.value.includes(i.key)))
const toggleAll = () => (checked.value = allChecked.value ? [] : pileLot.value.map((i) => i.key))

// ─── Dossier ──────────────────────────────────────────────────────────────────
const D = reactive({ key: null, data: null, error: null, loading: false, gone: null, mode: 'L', des: null, aliases: {}, extra: '', transfer: false, replace: false, enable: false, call: 0, off: [], inc: [], full: false, t30: {} })
const cache = new Map()
const forms = new Map()
let lockUntil = 0
const locked = () => Date.now() < lockUntil
const dzEl = ref(null)
const listEl = ref(null)
const mobileDz = ref(false)

const fetchDossier = (key, brand = null) => api(`/data/brand-requests/dossier?${new URLSearchParams({ key, ...(brand ? { brand } : {}) })}`)
async function prefetch(key) {
    if (!key || cache.has(key)) return
    try {
        cache.set(key, { at: Date.now(), data: await fetchDossier(key) })
    } catch {
        // préchargement facultatif
    }
}
async function open(key, { focus = true } = {}) {
    if (D.key && D.key !== key) hold(D.key, true)
    D.key = key
    sel.value = key
    D.error = null
    D.gone = null
    if (!key) {
        D.data = null
        return
    }
    lockUntil = Date.now() + 300
    hold(key)
    // La demande ouverte est dans l'adresse : un rechargement la rouvre (O4)
    const u = new URL(window.location.href)
    u.searchParams.set('key', key)
    window.history.replaceState(window.history.state, '', u)
    const c = cache.get(key)
    if (c && Date.now() - c.at < 60000 && !c.data.gone) setData(c.data)
    else {
        D.data = null
        D.loading = true
        try {
            const d = await fetchDossier(key)
            cache.set(key, { at: Date.now(), data: d })
            if (D.key === key) setData(d)
        } catch (e) {
            if (D.key === key) D.error = e.message
        } finally {
            if (D.key === key) D.loading = false
        }
    }
    if (narrow.value) mobileDz.value = true
    const idx = shown.value.findIndex((i) => i.key === key)
    prefetch(shown.value[idx + 1]?.key)
    prefetch(shown.value[idx - 1]?.key)
    await nextTick()
    listEl.value?.querySelector(`[data-key="${CSS.escape(key)}"]`)?.scrollIntoView({ block: 'nearest' })
    if (focus && !narrow.value && !document.activeElement?.matches('input, textarea, select')) dzEl.value?.focus({ preventScroll: true })
}
function setData(d) {
    if (d.gone !== undefined) {
        D.data = null
        D.gone = d.gone ?? {}
        return
    }
    D.data = d
    D.call = Math.max(0, d.calls.findIndex((c) => c.audio_at != null))
    D.off = []
    D.inc = []
    D.full = false
    D.t30 = {}
    D.extra = ''
    D.mode = 'L'
    D.des = null
    if (d.designated && cand(d.designated)) designate(d.designated)
    const nums = (d.search?.suggestions ?? []).map((s) => s.number)
    if (nums.length) {
        const key = d.key
        api(`/data/brand-requests/number-transfers?${new URLSearchParams(nums.map((n) => ['numbers[]', n]))}`).then((j) => D.key === key && (D.t30 = j.items)).catch(() => {})
    }
}
async function checkGone(key) {
    try {
        const d = await fetchDossier(key)
        if (D.key === key && d.gone !== undefined) {
            D.data = null
            D.gone = d.gone ?? {}
            markGone(key, d.gone)
            say(`${byKey.value.get(key)?.name ?? key} : traitée ailleurs${d.gone?.at ? ` ${when(d.gone.at)}, ${resultText(d.gone)}` : ''}`, { action: 'Suivante', kbd: '↵', act: () => goNext(key) })
        }
    } catch {
        // pas d'information de plus
    }
}
// Demande traitée ailleurs : barrée dans la liste avec son résultat, comme une action de ce poste ; les compteurs baissent (N4)
function markGone(key, gone) {
    done[key] = { text: gone ? resultText(gone) : 'traitée ailleurs' }
}
const cand = (id) => D.data?.candidates.find((c) => c.id === id) ?? null
const desC = computed(() => cand(D.des))
function designate(id) {
    const c = cand(id)
    if (!c) return
    D.des = id
    D.aliases = Object.fromEntries(c.aliasOptions.map((o) => [o.name, o.checked]))
    // Valeur de la fiche, même « oui » sans numéro : rien n'est changé en silence ; seul un geste sur l'interrupteur est envoyé (A3)
    D.transfer = c.can_transfer
    D.replace = false
    D.enable = false
    D.mode = 'D'
}
function undesignate() {
    D.des = null
    D.mode = 'L'
}
// Fiche choisie dans la palette : désignée ; si elle n'est pas parmi les candidates, le dossier est relu avec elle
async function pickBrand(b) {
    if (cand(b.id)) return designate(b.id)
    const key = D.key
    try {
        const d = await fetchDossier(key, b.id)
        if (D.key !== key) return
        D.data.candidates = d.candidates
        designate(b.id)
    } catch (e) {
        say(`Impossible de charger ${b.name} : ${errText(e.message)}`, { tone: 'error' })
    }
}
const readOnly = computed(() => !!(D.key && done[D.key]))
const curItem = computed(() => byKey.value.get(D.key) ?? null)
const call = computed(() => D.data?.calls[D.call] ?? null)
const heardMain = computed(() => D.data?.heard?.main ?? null)
// Au-delà de 7 jours, un appel non transcrit ne le sera plus (fenêtre de la transcription, voxnode118) : « non transcrite » (O6)
const olderThan7 = (iso) => !!iso && Date.now() - new Date(iso).getTime() > 7 * 864e5
const stale = computed(() => olderThan7(D.data?.last_at))
// Au moins un appel transcrit (transcript non NULL, même règle que BrandRequestTriage : $transcribed)
const transcribed = computed(() => !!D.data?.calls.some((c) => c.transcript !== null))

// Appels de l'action : ceux du groupe encore cochés, et les semblables inclus
const actionIds = () => [
    ...(D.data?.ids ?? []).filter((id) => !D.off.includes(id)),
    ...D.inc.flatMap((k) => curItem.value?.similar.find((s) => s.key === k)?.ids ?? []),
]
const toggleOff = (id) => (D.off = D.off.includes(id) ? D.off.filter((x) => x !== id) : [...D.off, id])
const toggleInc = (k) => (D.inc = D.inc.includes(k) ? D.inc.filter((x) => x !== k) : [...D.inc, k])

// ─── Navigation ───────────────────────────────────────────────────────────────
function move(d) {
    const list = shown.value
    if (!list.length) return
    const i = list.findIndex((x) => x.key === D.key)
    let j = i + d
    while (j >= 0 && j < list.length && list[j].held) j += d
    if (j < 0 || j >= list.length) return
    open(list[j].key)
}
// Après une action : la suivante non traitée de la pile (en sautant celles ouvertes ailleurs), sinon depuis le haut
function goNext(from = D.key) {
    const list = shown.value
    const i = list.findIndex((x) => x.key === from)
    const free = (x) => !done[x.key] && !x.held && x.key !== from
    open((list.slice(i + 1).find(free) ?? list.slice(0, Math.max(0, i)).find(free))?.key ?? null)
}
const nextPile = computed(() => piles.value.find((p) => p.n !== pile.value && p.count) ?? null)

// ─── Bandeau des actions et annulation ────────────────────────────────────────
const UB = reactive({ text: '', action: '', kbd: '', tone: 'ok', act: null })
let ubTimer = null
function say(text, { action = '', kbd = '', tone = 'ok', act = null } = {}) {
    Object.assign(UB, { text, action, kbd, tone, act })
    clearTimeout(ubTimer)
    if (!action) ubTimer = setTimeout(() => (UB.text = ''), 8000)
}
const undoStack = reactive([])
const lastUndo = () => undoStack[undoStack.length - 1] ?? null
const sayUndo = (text, entry) => say(text, { action: entry.kind === 'lot' ? 'Annuler le lot' : 'Annuler', kbd: 'u', act: () => undo(entry) })

function afterAction(keys) {
    keys.forEach((k) => cache.delete(k))
    refreshBrandRequests(true)
    loadList({ keepDone: true })
}

// Action envoyée : affichée tout de suite ; l'entrée d'annulation est posée aussitôt (u attend la réponse du serveur)
async function send(kind, url, body, keys, name, okText, onOk) {
    keys.forEach((k) => (done[k] = { text: okText }))
    checked.value = checked.value.filter((k) => !keys.includes(k))
    say(`${name} : ${okText}`)
    const entry = { kind, name, groups: null }
    let settle
    entry.ready = new Promise((r) => (settle = r))
    undoStack.push(entry)
    const drop = () => {
        const i = undoStack.indexOf(entry)
        if (i >= 0) undoStack.splice(i, 1)
    }
    try {
        const r = await api(url, 'POST', body)
        if (r.status === 409) {
            // Une des demandes de l'action (la demande ouverte ou une semblable incluse) a été traitée ailleurs : rien n'a été
            // fait. Aucune n'est marquée : la liste relue retire celles qui ne sont plus en attente (A6)
            drop()
            keys.forEach((k) => delete done[k])
            say(`${name} : action non faite, ${keys.length > 1 ? 'une des demandes est ' : ''}${conflictText(r.conflict)}`)
            afterAction(keys)
            return null
        }
        Object.assign(entry, onOk(r))
        keys.forEach((k) => (done[k] = { text: okText, entry }))
        sayUndo(`${name} : ${okText}`, entry)
        afterAction(keys)
        return r
    } catch (e) {
        drop()
        keys.forEach((k) => delete done[k])
        say(`${name} : échec (${errText(e.message)})`, { tone: 'error', action: 'Réessayer', act: () => send(kind, url, body, keys, name, okText, onOk) })
        return null
    } finally {
        settle()
    }
}

function associate() {
    const c = desC.value
    const ids = actionIds()
    if (!c || !ids.length || readOnly.value) return
    const keys = [D.key, ...D.inc]
    const body = { ids, brand_id: c.id, aliases: [...dChecked.value, ...dTyped.value.add] }
    if (D.transfer !== c.can_transfer) body.can_transfer = D.transfer
    if (D.replace && c.replace) body.phonenumber = c.replace.to
    if (D.enable) body.enable = true
    const name = D.data.name
    goNext()
    send('link', '/data/brand-requests/link', body, keys, name, `associée à ${c.name}`, (r) => ({ kind: 'link', name, groups: [{ keys, ids, brand_id: c.id, before: r.before, changed: r.changed, updated_at: r.updated_at }] }))
    if (body.aliases.length) palette.stale = true
}
function ignore() {
    const ids = actionIds()
    if (!D.data || !ids.length || readOnly.value) return
    const keys = [D.key, ...D.inc]
    const name = D.data.name
    goNext()
    send('ignore', '/data/brand-requests/ignore', { ids }, keys, name, 'classée sans marque', () => ({ kind: 'ignore', name, groups: [{ keys, ids, brand_id: null }] }))
}
function skipRequest() {
    if (!D.key) return
    const key = D.key
    if (D.mode === 'F') closeForm()
    if (!skipped.value.includes(key)) skipped.value = [...skipped.value, key]
    say(`${D.data?.name ?? key} : passée, en bas de la pile`)
    goNext(key)
}

async function undo(entry = lastUndo()) {
    if (!entry) return say('Rien à annuler dans cette séance.')
    const i = undoStack.indexOf(entry)
    if (i >= 0) undoStack.splice(i, 1)
    if (entry.ready) await entry.ready
    if (!entry.groups) return
    const notes = []
    let failed = null
    for (const g of [...entry.groups].reverse()) {
        try {
            const r = await api('/data/brand-requests/undo', 'POST', { kind: entry.kind === 'lot' ? 'link' : entry.kind, ids: g.ids, brand_id: g.brand_id, before: g.before ?? null, updated_at: g.updated_at ?? null, ...(g.changed != null ? { changed: g.changed } : {}) })
            if (r.status === 409) {
                failed = conflictText(r.conflict)
                continue
            }
            g.keys.forEach((k) => {
                delete done[k]
                cache.delete(k)
            })
            if (entry.kind === 'link' && r.restored === false) notes.push('Transfert, numéro et activation non remis : la fiche a changé depuis')
            if (entry.kind === 'create') notes.push(r.deleted ? `fiche ${g.brand_name} supprimée` : `${plural(r.transfers ?? 0, 'transfert', 'transferts')} et ${plural(r.others ?? 0, 'demande', 'demandes')} depuis : ${r.name} reste active`)
        } catch (e) {
            failed = e.message
        }
    }
    const who = entry.kind === 'lot' ? `${plural(entry.groups.length, 'demande', 'demandes')}` : entry.name
    if (failed) say(`${who} : impossible d'annuler (${failed})`, { tone: 'error' })
    else say(`${who} : ${entry.kind === 'lot' ? 'rouvertes' : 'rouverte'}${notes.length ? ` · ${notes[0]}` : ''}`)
    if (entry.kind === 'create' || entry.kind === 'lot' || entry.kind === 'link') palette.stale = true
    afterAction(entry.groups.flatMap((g) => g.keys))
    if (entry.groups.length === 1 && !failed) {
        const k = entry.groups[0].keys[0]
        await loadList({ keepDone: true })
        if (byKey.value.get(k)) {
            if (byKey.value.get(k).pile !== pile.value && !qKey.value) pile.value = byKey.value.get(k).pile
            known.value = new Set([...known.value, k])
            open(k)
        }
    }
}

// ─── Créer ────────────────────────────────────────────────────────────────────
const F = reactive({ name: '', phonenumber: '', type: 'service', country: 'FR', countryTouched: false, can_transfer: true, why: null, transfer_announcement: true, aliases: [], extra: '', note: '', scenario: '', more: false, busy: false, errors: {}, err: '', exists: null })
function openForm({ number = null, name = null } = {}) {
    if (!D.data || readOnly.value) return
    const saved = forms.get(D.key)
    const def = D.data.create
    Object.assign(F, saved ?? {
        name: def.name, phonenumber: def.phonenumber ? formatPhone(def.phonenumber) : '', type: props.types.includes(def.type) ? def.type : props.types[0] ?? 'service',
        country: def.country, countryTouched: false, can_transfer: !!def.transfer, why: def.transfer_why, transfer_announcement: true,
        aliases: def.aliases.map((a) => ({ ...a })), extra: '', note: '', scenario: '', more: false,
    }, { busy: false, errors: {}, err: '', exists: null })
    if (name) F.name = name
    if (number) setNumber(number)
    D.des = null
    D.mode = 'F'
    // Verrou de 300 ms aussi à l'ouverture du formulaire : « ↵ ↵ » ne crée jamais une marque qu'on n'a pas vue (O1)
    lockUntil = Date.now() + 300
    nextTick(() => document.getElementById('f-name')?.focus())
}
function closeForm() {
    if (D.mode !== 'F') return
    forms.set(D.key, { ...F })
    D.mode = D.data?.designated && cand(D.data.designated) ? 'D' : 'L'
    if (D.mode === 'D') designate(D.data.designated)
    dzEl.value?.focus({ preventScroll: true })
}
// Numéro choisi parmi les numéros trouvés (n puis chiffre) : Transfert à oui seulement s'il est sûr (O3)
function setNumber(n) {
    const s = D.data?.search?.suggestions?.find((x) => x.number === n)
    F.phonenumber = formatPhone(n)
    F.why = s?.doubt ?? null
    F.can_transfer = !F.why
}
// Numéro saisi : converti au format international à la frappe (« 01 23… » → +33123…)
const fNorm = computed(() => {
    const v = F.phonenumber.trim()
    if (!v) return null
    return normalizeFr(v) ?? (/^\+(32|49)\d{6,11}$/.test(v.replace(/\s/g, '')) ? v.replace(/\s/g, '') : /^\+33\d{4,6}$/.test(v.replace(/\s/g, '')) ? v.replace(/\s/g, '') : null)
})
watch(fNorm, (n) => {
    if (!F.countryTouched && n) F.country = n.startsWith('+32') ? 'BE' : n.startsWith('+49') ? 'DE' : 'FR'
    if (!n) F.can_transfer = false
})
// Types existants en suggestions du champ Type (texte libre), libellé français à côté, comme la fiche d'une marque
const TYPES = computed(() => props.types.map((t) => ({ value: t, label: typeLabel(t) })).sort((x, y) => x.label.localeCompare(y.label, 'fr')))
const fGuard = computed(() => {
    const k = brandKey(F.name)
    if (!k) return null
    return (palette.brands ?? []).find((b) => b.keys.includes(k)) ?? F.exists
})
const fOwners = computed(() => (fNorm.value ? (palette.brands ?? []).filter((b) => b.norm && b.norm === fNorm.value) : []))
const fAliases = computed(() => F.aliases.filter((a) => brandKey(a.name) !== brandKey(F.name)))
const fTyped = computed(() => typedNames(F.extra, [F.name, ...fAliases.value.filter((a) => a.checked).map((a) => a.name)]))
async function submitCreate() {
    if (D.mode !== 'F' || F.busy || readOnly.value) return
    F.errors = {}
    F.err = ''
    if (!brandKey(F.name)) return (F.errors = { name: 'Le nom doit contenir des lettres ou des chiffres.' })
    if (F.phonenumber.trim() && !fNorm.value) return (F.errors = { phonenumber: 'Numéro non reconnu : 01 23 45 67 89, +33…, +32… ou +49….' })
    if (fGuard.value) return (F.errors = { name: `${fGuard.value.name} existe déjà.` })
    if (!String(F.type ?? '').trim()) return (F.errors = { type: 'Le type est obligatoire.' })
    const ids = actionIds()
    const keys = [D.key, ...D.inc]
    const name = D.data.name
    const body = {
        ids, name: F.name.trim(), phonenumber: fNorm.value, country: F.country, type: F.type.trim(), can_transfer: !!fNorm.value && F.can_transfer,
        transfer_announcement: F.transfer_announcement, aliases: [...fAliases.value.filter((a) => a.checked).map((a) => a.name), ...fTyped.value.add], note: F.note || null, scenario: F.scenario || null,
    }
    F.busy = true
    try {
        const r = await api('/data/brand-requests/create', 'POST', body)
        if (r.status === 409) {
            if (r.conflict?.exists) {
                F.exists = { ...r.conflict.exists, keys: [brandKey(F.name)] }
                F.errors = { name: `${r.conflict.exists.name} existe déjà.` }
            } else {
                keys.forEach((k) => (done[k] = { text: conflictText(r.conflict) }))
                say(`${name} : ${conflictText(r.conflict)}`)
                goNext()
            }
            return
        }
        const entry = { kind: 'create', name, groups: [{ keys, ids, brand_id: r.brand.id, brand_name: r.brand.name }] }
        undoStack.push(entry)
        keys.forEach((k) => (done[k] = { text: `marque ${r.brand.name} créée`, entry }))
        forms.delete(D.key)
        sayUndo(`${name} : marque ${r.brand.name} créée`, entry)
        palette.stale = true
        D.mode = 'L'
        goNext()
        afterAction(keys)
    } catch (e) {
        if (e.fields && Object.keys(e.fields).length) F.errors = e.fields
        else F.err = e.message
    } finally {
        F.busy = false
    }
}
// « Darty existe déjà · Associer plutôt » : la fiche est désignée (relue avec le dossier si besoin)
function associateInstead() {
    const g = fGuard.value
    if (!g) return
    forms.set(D.key, { ...F })
    D.mode = 'L'
    pickBrand(g).then(() => g.enabled === false && (D.enable = true))
}

// ─── Palette des marques ──────────────────────────────────────────────────────
const palette = reactive({ open: false, brands: null, error: '', stale: true, query: '' })
let brandsLoading = null
function loadBrands() {
    return (brandsLoading ??= fetchBrands().finally(() => (brandsLoading = null)))
}
async function fetchBrands() {
    try {
        palette.brands = (await api('/data/brand-requests/brands')).items
        palette.error = ''
        palette.stale = false
    } catch (e) {
        palette.error = e.message
    }
}
function openPalette() {
    if (!D.data || readOnly.value) return
    // Prérempli avec le nom entendu (sinon le nom tapé), sélectionné : les candidates viennent en premier, la frappe le remplace (D9)
    palette.query = heardMain.value ?? D.data.name ?? ''
    palette.open = true
    if (palette.stale || !palette.brands) loadBrands()
}
// ─── Autres noms tapés (un par ligne), en plus des noms cochés ──────────────────
// Espaces en trop retirés, lignes vides ignorées ; doublons retirés sur la clé du nom (brandKey, comme le serveur), entre
// les lignes et avec les noms déjà retenus (nom de la marque, ses autres noms, noms cochés). Un nom qui est déjà celui d'une
// autre fiche n'est pas envoyé (le serveur refuserait toute l'action) : il est signalé sous le champ. Le serveur garde sa
// propre garde de clé (addAliases).
function typedNames(text, taken, selfId = null) {
    const seen = new Set(taken.map(brandKey))
    const add = []
    const owned = []
    const long = []
    for (const line of String(text ?? '').split('\n')) {
        const n = line.replace(/\s+/g, ' ').trim()
        const k = brandKey(n)
        if (!k || seen.has(k)) continue
        seen.add(k)
        const o = (palette.brands ?? []).find((b) => b.id !== selfId && b.keys.includes(k))
        if (o) owned.push({ name: n, brand: o })
        else if (n.length > 120) long.push(n)
        else add.push(n)
    }
    return { add, owned, long }
}
const dChecked = computed(() => Object.entries(D.aliases).filter(([, v]) => v).map(([k]) => k))
const dTyped = computed(() => (desC.value ? typedNames(D.extra, [desC.value.name, ...desC.value.aliases, ...dChecked.value], desC.value.id) : { add: [], owned: [], long: [] }))
// Un nom tapé : les fiches sont lues pour signaler ceux qui sont déjà pris
watch(() => (D.mode === 'D' && D.extra.trim()) || (D.mode === 'F' && F.extra.trim()), (v) => v && (palette.stale || !palette.brands) && loadBrands())
const textRows = (t) => Math.min(8, Math.max(2, String(t ?? '').split('\n').length))
function focusExtra() {
    const el = document.getElementById(D.mode === 'F' ? 'f-extra' : 'd-extra')
    if (!el || readOnly.value) return
    el.focus()
}

function onPaletteCreate(name) {
    openForm({ name })
}

// ─── Lot : récapitulatif ──────────────────────────────────────────────────────
// Autres noms du récapitulatif : ceux cochés d'office et le nom tapé ; une forme seulement entendue et non cochée (mal
// transcrite, jamais tapée, règle O6) reste dans le dossier de la demande, où on la traite une à une (O6 de la finition 3)
const R = reactive({ open: false, rows: [], busy: false, sent: false, active: 0, openedAt: 0 })
function openRecap(all = false) {
    if (all && !checked.value.length) checked.value = pileLot.value.map((i) => i.key)
    const rows = checked.value.map((k) => byKey.value.get(k)).filter((i) => i?.lot)
    if (!rows.length) return
    R.rows = rows.map((i) => ({ key: i.key, ids: i.ids, name: i.name, heard: i.heard, calls: i.calls, lot: i.lot, on: true, aliases: i.lot.aliases.filter((a) => a.checked || a.source !== 'entendu').map((a) => ({ ...a })), state: null, reason: null }))
    // Aucune ligne marquée à l'ouverture : la première flèche marque la première (D13)
    Object.assign(R, { open: true, busy: false, sent: false, active: -1, openedAt: Date.now() })
}
const recapOn = computed(() => R.rows.filter((r) => r.on))
// Motif et confiance : sous la fiche s'ils varient d'une ligne à l'autre ; sinon dits une fois dans le sous-titre
const motifOf = (r) => [r.lot.motif, r.lot.confidence ? `confiance ${r.lot.confidence}` : null].filter(Boolean).join(' · ')
const recapMotif = computed(() => (new Set(R.rows.map(motifOf)).size === 1 ? motifOf(R.rows[0]) : null))
// Motifs qui varient : la partie commune (« même numéro », la confiance si elle est la même partout) dans le sous-titre, sous
// chaque fiche seulement ce qui change (« nom tapé », « nom entendu », « nom tapé et entendu »), A2
const PFX = /^même numéro(, | et )/
const recapConf = computed(() => {
    const c = new Set(R.rows.map((r) => r.lot.confidence ?? ''))
    return c.size === 1 ? [...c][0] : null
})
const recapPfx = computed(() => R.rows.length > 0 && R.rows.every((r) => PFX.test(r.lot.motif)))
const recapCommon = computed(() => recapMotif.value ?? [recapPfx.value ? 'même numéro' : null, recapConf.value ? `confiance ${recapConf.value}` : null].filter(Boolean).join(' · '))
// Sous-titre : « chaque demande à la fiche proposée par le nom tapé », « … par le même numéro · confiance haute » ; le motif
// se lit comme une phrase, la confiance reste après le point médian
const byPhrase = (m) => `le ${m.replace(/(, | et )nom /g, '$1le nom ')}`
const recapSub = computed(() => {
    const [first, ...rest] = recapCommon.value ? recapCommon.value.split(' · ') : []
    const motif = first && !first.startsWith('confiance') ? first : null
    const tail = [...(motif ? [] : first ? [first] : []), ...rest]
    return `chaque demande à la fiche proposée${motif ? ` par ${byPhrase(motif)}` : ''}${tail.length ? ` · ${tail.join(' · ')}` : ''}`
})
// Seconde ligne des rangées (nom entendu, extrait, motif, raison) : seulement si une rangée au moins en a une
const recap2 = computed(() => R.rows.some((r) => r.heard || (r.lot.heard && r.lot.listen?.quote) || recapEach(r) || r.reason))
const recapEach = (r) => (recapMotif.value ? '' : [recapPfx.value ? r.lot.motif.replace(PFX, '') : r.lot.motif, recapConf.value == null && r.lot.confidence ? `confiance ${r.lot.confidence}` : null].filter(Boolean).join(' · '))
async function applyLot() {
    if (R.busy || R.sent || !recapOn.value.length || Date.now() - R.openedAt < 300) return
    R.busy = true
    const rows = recapOn.value
    try {
        const j = await api('/data/brand-requests/link-batch', 'POST', { items: rows.map((r) => ({ key: r.key, ids: r.ids, brand_id: r.lot.brand.id, aliases: r.aliases.filter((a) => a.checked).map((a) => a.name) })) })
        const groups = []
        for (const res of j.results) {
            const r = rows.find((x) => x.key === res.key)
            r.state = res.state
            // « déjà traitée » est dans l'État : la raison n'en garde que le quand et le résultat
            r.reason = res.state === 'refused' ? res.reason : res.state === 'handled' ? conflictText(res.conflict).replace(/^déjà traitée /, '') : null
            // Compte rendu : les noms vraiment ajoutés, renvoyés par le serveur (O3)
            r.aliases = (res.state === 'done' ? res.added ?? [] : []).map((name) => ({ name, checked: true }))
            if (res.state === 'done') {
                done[r.key] = { text: `associée à ${r.lot.brand.name}` }
                groups.push({ keys: [r.key], ids: r.ids, brand_id: r.lot.brand.id, before: res.before, changed: res.changed, updated_at: res.updated_at })
            } else if (res.state === 'handled') done[r.key] = { text: conflictText(res.conflict) }
        }
        R.sent = true
        checked.value = []
        // Une ligne refusée n'est plus admissible : la liste relue la montre sans case, avec son nouveau motif (O4)
        if (!groups.length && j.results.some((res) => res.state !== 'done')) afterAction([])
        if (groups.length) {
            const entry = { kind: 'lot', name: `${groups.length} demandes`, groups }
            undoStack.push(entry)
            groups.forEach((g) => (done[g.keys[0]].entry = entry))
            sayUndo(`${plural(groups.length, 'demande associée', 'demandes associées')}`, entry)
            palette.stale = true
            afterAction(groups.flatMap((g) => g.keys))
            if (done[D.key]) goNext()
        }
    } catch (e) {
        say(`Lot : échec (${errText(e.message)})`, { tone: 'error' })
    } finally {
        R.busy = false
    }
}
function recapKey(e) {
    if (e.target.matches?.('input[type=text], input[type=search], textarea')) return false
    if (e.repeat) return false
    if (e.key === 'ArrowDown') return (R.active = Math.min(R.rows.length - 1, R.active + 1)), true
    if (e.key === 'ArrowUp') return (R.active = Math.max(0, R.active - 1)), true
    // x sans ligne marquée : marque la première (le x suivant la retire), plutôt que de ne rien faire
    if (e.key === 'x' && !R.sent && R.active < 0 && R.rows.length) return (R.active = 0), true
    if (e.key === 'x' && !R.sent && R.rows[R.active]) return (R.rows[R.active].on = !R.rows[R.active].on), true
    if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) return applyLot(), true
    return false
}
const STATE = { done: 'associée', handled: 'déjà traitée', refused: 'refusée' }

// ─── Écoute ───────────────────────────────────────────────────────────────────
const audioKey = (c) => `brq-${c.id}`
let seekTo = null
function listen(c = call.value, at = null) {
    if (!c?.record) return say('Enregistrement introuvable.')
    const start = at ?? (c.audio_at != null ? Math.max(0, c.audio_at - 2) : 0)
    if (player.item?.key === audioKey(c)) {
        seek(start)
        if (!player.playing) toggle()
        return
    }
    seekTo = start
    play({ key: audioKey(c), url: c.record, title: D.data?.name ?? c.name, sub: `${agentName(c.agent)} · ${dayTime(c.at)} · ${lineLabel(c.called)}` })
}
watch(() => player.duration, (d) => {
    if (d && seekTo != null) {
        seek(seekTo)
        seekTo = null
    }
})
function playPause() {
    const c = call.value
    if (!c) return
    if (player.item?.key === audioKey(c)) toggle()
    else listen(c)
}
function playLot(r) {
    seekTo = Math.max(0, r.lot.listen.audio_at - 2)
    play({ key: `lot-${r.key}`, url: r.lot.listen.record, title: r.name, sub: r.lot.listen.quote })
}
const playingCall = (c) => player.item?.key === audioKey(c) && player.playing
const backToName = () => call.value && listen(call.value)
function changeCall(d) {
    const n = D.data?.calls.length ?? 0
    if (n < 2) return
    D.call = (D.call + d + n) % n
}
const marker = computed(() => (call.value && player.item?.key === audioKey(call.value) ? call.value.audio_at : null))

// Extrait : la réplique du nom, une avant, deux après ; la transcription complète se déplie
const excerpt = computed(() => {
    const t = call.value?.transcript
    if (!t?.length) return []
    if (D.full) return t
    const i = Math.max(0, t.findIndex((l) => call.value.audio_at != null && Math.abs(l.s - call.value.audio_at) < 0.05))
    return t.slice(Math.max(0, i - 1), i + 3)
})
const isName = (l) => call.value?.audio_at != null && Math.abs(l.s - call.value.audio_at) < 0.05
const quote = computed(() => call.value?.transcript?.find(isName)?.t ?? null)

// ─── Textes du dossier ────────────────────────────────────────────────────────
const outcomeText = (o) => {
    if (!o) return '—'
    if (o.kind === 'transfer') return `transféré à ${o.brand ?? '—'} (${ms(o.duration)})`
    if (o.kind === 'backup') return 'renvoyé au service interne'
    return o.brand ? `non transféré · fiche ouverte : ${o.brand}` : 'non transféré'
}
const historyText = computed(() => (D.data?.history ?? []).map((h) => {
    if (h.status === 'ignored') return h.n > 1 ? `classée sans marque ${h.n} fois` : `classée sans marque le ${day(h.at)}`
    const what = h.status === 'created' ? `marque ${h.brand ?? '—'} créée` : `associée à ${h.brand ?? '—'}${h.softphone ? ' par le softphone' : ''}`
    return `${what} le ${day(h.at)}${h.n > 1 ? ` (${h.n} appels)` : ''}`
}).join(' · '))
const callerText = (c) => {
    if (!c?.caller) return null
    if (!c.caller.n) return 'aucun autre appel 7 jours avant ou après'
    return `${plural(c.caller.n, 'autre appel', 'autres appels')} 7 jours avant ou après : ${c.caller.list.map((x) => `${dayTime(x.at)}${x.brand ? ` → ${x.brand}${x.transferred ? '' : ' (non transféré)'}` : ''}`).join(' · ')}`
}
// Transferts vers un numéro trouvé : un chiffre, comme la colonne des candidates (D6, O6) ; le nom de la fiche en infobulle
const t30 = (s) => D.t30[s.number] ?? null
const t30Tip = (s) => {
    const t = t30(s)
    return t?.n && t.name ? `${plural(t.n, 'transfert', 'transferts')} vers ce numéro sur 30 jours, sous le nom ${t.name}` : ''
}
// Noms entendus dans cet appel autres que celui de l'en-tête (D10)
const alsoHeard = computed(() => (call.value?.heard ?? []).filter((h) => h !== heardMain.value))
const google = () => {
    const n = D.mode === 'F' ? F.name : heardMain.value ?? D.data?.name
    if (n) window.open(`https://www.google.com/search?q=${encodeURIComponent(`${n} service client téléphone`)}`, '_blank', 'noopener')
}
const openFiche = (id) => id && window.open(`/brands/${id}/edit`, '_blank', 'noopener')
const callable = (n) => !!normalizeNumber(n ?? '')
// Numéro que le softphone n'appelle pas (étranger) : la raison dans l'infobulle, comme la page Marques (D6, N8)
const FOREIGN = 'Numéro étranger : pas d\'appel depuis le softphone'
// Ligne du motif d'une candidate : motif, autre nom, puis ce que les étiquettes disaient à côté du nom (N1, O1)
// L'écart du numéro (« confiance moyenne », « autre source », « surtaxé ») avant le motif : c'est la mise en garde, elle ne doit
// pas tomber dans la coupe « … » (N4 de la finition 3)
const motifFirst = (m) => {
    const [base, ...doubt] = String(m ?? '').split(' · ')
    return [...doubt, base].filter(Boolean).join(' · ')
}
const candSub = (c) => [motifFirst(c.motif), c.via ? `autre nom « ${c.via} »` : null, c.enabled ? null : 'désactivée', c.fiches > 1 ? `${c.fiches} fiches${c.country ? ` · ${c.country}` : ''}` : null].filter(Boolean).join(' · ')
// Source donnée comme officielle dont l'adresse ne contient aucun mot du nom cherché : le site d'une autre marque (O3 de la
// finition 2). Calculé par le serveur (BrandRequestTriage::otherSite), qui s'en sert aussi pour l'ordre des candidates d'un
// désaccord (O1 de la finition 3)
const otherSite = (s) => !!s.other_site
// Désaccord : le site où le numéro a été trouvé, pour juger sans chercher (O3)
// Les fiches et leur motif sont dans le tableau : le sous-titre dit seulement d'où vient le numéro (O1 de la finition 3)
const disagreeSub = computed(() => {
    const s = (D.data?.search?.suggestions ?? []).find((x) => x.owners.length && x.domain)
    return s ? `désaccord · numéro trouvé sur ${s.domain}${otherSite(s) ? ", site d'une autre marque" : ''}` : 'désaccord'
})

// Barre de décision : bouton principal selon l'état
const primary = computed(() => {
    if (!D.data || readOnly.value) return null
    // Le nom tapé est déjà une fiche (« X existe déjà ») : le bouton principal associe à X, comme le lien ; Créer passe en
    // secondaire (le serveur refuse une fiche au même nom : il dit pourquoi sous le champ)
    if (D.mode === 'F' && fGuard.value) return { label: fGuard.value.enabled === false ? `Réactiver et associer à ${fGuard.value.name}` : `Associer à ${fGuard.value.name}`, kbd: '⌘↵', act: associateInstead }
    if (D.mode === 'F') return { label: `Créer ${F.name.trim() || 'la marque'}`, kbd: '⌘↵', act: submitCreate, busy: F.busy }
    const c = desC.value
    // Aucun nom coché alors qu'il y en a à proposer : le bouton le dit (O1) ; la touche a coche le premier
    const none = c && c.aliasOptions.length && !dChecked.value.length && !dTyped.value.add.length
    if (D.mode === 'D' && c) return { label: `Associer à ${c.name}${!c.enabled && !D.enable ? ' (désactivée, reste invisible des agents)' : none ? ', aucun nom ajouté' : ''}`, kbd: '↵', act: associate }
    // « Sans numéro » : le geste par défaut cherche le numéro (Google, comme g) ; créer une fiche sans numéro reste un geste
    // volontaire, le bouton secondaire Créer et sa touche c (réponse 9 du propriétaire)
    if (D.data.pile === 6) return { label: 'Chercher le numéro sur Google', kbd: '↵', act: google }
    if ((D.data.pile ?? 6) >= 4) return { label: 'Créer la marque', kbd: '↵', act: () => openForm() }
    return null
})

// ─── Clavier (plan § 8.3) ─────────────────────────────────────────────────────
let nPrefix = 0
function onKey(e) {
    if (tab.value !== 'pending' || narrow.value) return false
    const t = e.target
    if (t?.closest?.('.softphone')) return false
    if (e.key === ' ' && isInCall()) return false
    const mod = e.metaKey || e.ctrlKey
    if (t?.matches?.('input, textarea, select, [contenteditable=""], [contenteditable=true]')) {
        if (e.key === 'Escape') {
            t.blur()
            dzEl.value?.focus({ preventScroll: true })
            return true
        }
        if (mod && e.key === 'Enter' && D.mode === 'F' && t.closest('.rq-form')) {
            if (!e.repeat && !locked()) primary.value?.act()
            return true
        }
        // Autres noms tapés de l'association : Entrée va à la ligne, ⌘↵ associe
        if (mod && e.key === 'Enter' && D.mode === 'D' && t.id === 'd-extra') {
            if (!e.repeat && !locked() && !readOnly.value) associate()
            return true
        }
        // Entrée seule dans un champ du formulaire : rien (seul ⌘↵ crée, O1 du tour 2) ; touche prise pour que le navigateur
        // n'envoie pas le formulaire
        if (e.key === 'Enter' && t.closest('.rq-form') && t.matches('input')) return true
        return false
    }
    if (!(t === document.body || t === listEl.value || t === dzEl.value)) return false
    if (e.repeat) return false
    if (e.altKey) return false
    const code = e.code
    const digit = /^Digit[0-5]$/.test(code) ? Number(code.slice(5)) : null
    if (nPrefix && digit) {
        nPrefix = 0
        const s = D.data?.search?.suggestions?.[digit - 1]
        if (s && !readOnly.value) D.mode === 'F' ? setNumber(s.number) : openForm({ number: s.number })
        return true
    }
    nPrefix = 0
    // Symboles lus sur e.key, Maj comprise : sur AZERTY, « / » se tape Maj+: et « ? » Maj+, (O1)
    if (!mod && e.key === '/') return openPalette(), true
    if (!mod && e.key === '?') return (keysOpen.value = true), true
    if (mod) {
        if (e.key === 'Enter') {
            if (locked()) return true
            if (checked.value.length) openRecap()
            else if (D.mode === 'F') primary.value?.act()
            // Aucune case cochée : le lot de la pile, comme le lien « Récapitulatif » (seulement là où il est affiché)
            else if (!qKey.value && pileLot.value.length) openRecap(true)
            return true
        }
        return false
    }
    if (e.shiftKey) {
        // Maj J / Maj K : pile suivante / précédente (O8)
        if (e.code === 'KeyJ' || e.code === 'KeyK') return stepPile(e.code === 'KeyJ' ? 1 : -1), true
        if (e.key === 'ArrowLeft') return changeCall(-1), true
        if (e.key === 'ArrowRight') return changeCall(1), true
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            const cur = byKey.value.get(D.key)
            if (cur && lotable(cur) && !checked.value.includes(cur.key)) checked.value = [...checked.value, cur.key]
            move(e.key === 'ArrowDown' ? 1 : -1)
            nextTick(() => {
                const n = byKey.value.get(D.key)
                if (n && lotable(n) && !checked.value.includes(n.key)) checked.value = [...checked.value, n.key]
            })
            return true
        }
        return false
    }
    switch (e.key) {
        case 'ArrowDown':
        case 'j':
            if (D.mode !== 'F') move(1)
            return D.mode !== 'F'
        case 'ArrowUp':
        case 'k':
            if (D.mode !== 'F') move(-1)
            return D.mode !== 'F'
        case 'Enter':
            if (locked() || readOnly.value) return true
            if (D.mode === 'D') associate()
            else if (D.mode === 'L' && D.data?.pile === 6) google()
            else if (D.mode === 'L' && (D.data?.pile ?? 0) >= 4) openForm()
            else if (!D.key && !qKey.value && nextPile.value) setPile(nextPile.value.n)
            else if (D.gone) goNext()
            return true
        case 'c':
            openForm()
            return true
        case 'Backspace':
        case 'Delete':
            if (!readOnly.value) ignore()
            return true
        case 's':
            skipRequest()
            return true
        case 'u':
            undo()
            return true
        case 'x':
            if (D.mode !== 'F' && D.key) toggleCheck(D.key)
            return true
        case 'n':
            nPrefix = 1
            setTimeout(() => (nPrefix = 0), 1500)
            return true
        case 'Escape':
            if (D.mode === 'F') closeForm()
            else if (D.mode === 'D') undesignate()
            else checked.value = []
            return true
        case ' ':
            playPause()
            return true
        case 'ArrowLeft':
            skip(-5)
            return true
        case 'ArrowRight':
            skip(5)
            return true
        case 'g':
            google()
            return true
        case 'o':
            if (D.mode === 'D') openFiche(D.des)
            return true
        case 't':
            // Autres noms tapés : le champ sous les noms à cocher (association ou formulaire)
            if (D.mode === 'D' || D.mode === 'F') focusExtra()
            return true
        case 'a':
            // Premier nom proposé (le nom tapé) coché ou décoché, sans la souris (O1)
            if (D.mode === 'D' && desC.value?.aliasOptions[0] && !readOnly.value) {
                const n = desC.value.aliasOptions[0].name
                D.aliases[n] = !D.aliases[n]
            }
            return true
    }
    if (digit === 0) return backToName(), true
    if (digit && D.mode !== 'F' && !readOnly.value) {
        const c = D.data?.candidates[digit - 1]
        if (c) designate(c.id)
        return true
    }
    return false
}
function stepPile(d) {
    const ps = piles.value
    const i = ps.findIndex((p) => p.n === pile.value)
    const next = ps[(i + d + ps.length) % ps.length]
    if (next) setPile(next.n)
}
const keysOpen = ref(false)
const KEYS = [
    { title: 'Demandes', rows: [['↓ · j', 'demande suivante'], ['↑ · k', 'demande précédente'], ['Maj J · Maj K', 'pile suivante, précédente'], ['s', 'passer (en bas de la pile)'], ['x', 'cocher pour le lot'], ['Maj ↑ · Maj ↓', 'étendre la sélection'], ['⌘↵', 'récapitulatif du lot (lignes cochées, sinon toute la pile)'], ['u', 'annuler la dernière action'], ['Échap', 'décocher, retirer la marque, fermer']] },
    { title: 'Décider', rows: [['1 – 5', 'désigner la candidate'], ['↵', 'associer, ouvrir le formulaire ; en Sans numéro, chercher sur Google'], ['a', 'cocher le nom tapé'], ['t', 'taper d\'autres noms (dans le champ : ⌘↵ enregistre)'], ['/', 'chercher une marque'], ['c', 'créer la marque'], ['n puis 1 – 5', 'créer avec ce numéro'], ['⌫ · Suppr', 'classer sans marque'], ['o', 'fiche de la marque désignée'], ['g', 'chercher sur Google']] },
    { title: 'Écouter', rows: [['espace', 'écouter, pause'], ['← · →', '5 s avant, après'], ['0', 'revenir au nom'], ['Maj ← · Maj →', 'appel précédent, suivant']] },
    { title: 'Formulaire', rows: [['⌘↵', 'créer la marque'], ['Échap', 'sortir du champ, puis fermer']] },
]
// Après un clic sur un contrôle du dossier (bouton, case, pastille), le focus revient au dossier : les touches restent actives
function refocus(e) {
    if (narrow.value) return
    if (e.target.closest('input[type=text], input[type=search], input:not([type]), textarea, select, a')) return
    nextTick(() => dzEl.value?.focus({ preventScroll: true }))
}
function clickRow(i) {
    open(i.key, { focus: false })
    nextTick(() => !narrow.value && listEl.value?.focus({ preventScroll: true }))
}

// ─── Réservation et rafraîchissement ──────────────────────────────────────────
function hold(key, release = false) {
    api('/data/brand-requests/hold', 'POST', { key, token: TOKEN, release }).catch(() => {})
}
// Onglet fermé ou rechargé : la réservation est libérée tout de suite (keepalive : la requête part même si la page s'en va)
function releaseOnLeave() {
    if (!D.key) return
    fetch('/data/brand-requests/hold', {
        method: 'POST', keepalive: true,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken() },
        body: JSON.stringify({ key: D.key, token: TOKEN, release: true }),
    }).catch(() => {})
}
let offKeys = null
const timers = []
const onVisible = () => document.visibilityState === 'visible' && tab.value === 'pending' && loadList()
onMounted(() => {
    offKeys = pushKeys(onKey)
    loadBrands()
    timers.push(setInterval(() => document.visibilityState === 'visible' && tab.value === 'pending' && loadList(), 30000))
    // Réservation renouvelée seulement quand l'onglet est visible : un onglet oublié derrière les autres la laisse expirer
    // (90 s, BrandRequestController::hold), la demande redevient libre pour les autres postes. Au retour, onVisible relit la
    // liste ; prise entre-temps par un autre poste, la demande n'est pas reprise
    timers.push(setInterval(() => document.visibilityState === 'visible' && D.key && tab.value === 'pending' && !byKey.value.get(D.key)?.held && hold(D.key), 60000))
    document.addEventListener('visibilitychange', onVisible)
    window.addEventListener('pagehide', releaseOnLeave)
})
onBeforeUnmount(() => {
    offKeys?.()
    timers.forEach(clearInterval)
    document.removeEventListener('visibilitychange', onVisible)
    window.removeEventListener('pagehide', releaseOnLeave)
    if (D.key) hold(D.key, true)
})
// ─── États de la page, pour les captures et les contrôles (ui:shots, ui:check) : hors production seulement ──────
// Chaque état part de la page chargée et s'affiche sans rien écrire en base (bandeau et ligne barrée sont simulés).
// Les vraies demandes en attente : chaque état prend la première qui convient, de la plus précise à la plus large (« Numéro
// déjà connu » peut être vide, la marque désignée est alors celle d'un nom connu) ; une situation absente de la base
// (désaccord, enregistrement) est simulée dans le navigateur.
const handledEl = ref(null)
if (import.meta.env.DEV) {
    const wait = () => until(() => L.data && !L.loading)
    const designated = (x) => !!x.designated
    const withLot = (x) => !!x.designated && !!x.lot
    // Ouvre la première demande qui convient (premier critère qui en trouve une, dans sa pile) et attend son dossier
    const openWhere = async (...preds) => {
        await wait()
        const free = items.value.filter((x) => live(x) && !x.held)
        const i = preds.reduce((hit, p) => hit ?? free.find(p), null)
        if (!i) throw new Error('aucune demande pour cet état')
        q.value = ''
        pile.value = i.pile
        await open(i.key)
        await until(() => D.key === i.key && D.data)
        return i
    }
    // 20 s de silence (WAV 8 kHz, 8 bits) : le lecteur a une durée sans rien demander au serveur
    const silentWav = () => {
        const n = 8000 * 20, b = new DataView(new ArrayBuffer(44 + n))
        const str = (o, t) => [...t].forEach((ch, k) => b.setUint8(o + k, ch.charCodeAt(0)))
        str(0, 'RIFF'); b.setUint32(4, 36 + n, true); str(8, 'WAVEfmt '); b.setUint32(16, 16, true); b.setUint16(20, 1, true); b.setUint16(22, 1, true)
        b.setUint32(24, 8000, true); b.setUint32(28, 8000, true); b.setUint16(32, 1, true); b.setUint16(34, 8, true); str(36, 'data'); b.setUint32(40, n, true)
        for (let k = 0; k < n; k++) b.setUint8(44 + k, 128)
        return URL.createObjectURL(new Blob([b], { type: 'audio/wav' }))
    }
    const fakeDone = async () => {
        const i = await openWhere((x) => x.pile === 1 && withLot(x), withLot)
        const entry = { kind: 'link', name: i.name, groups: null }
        done[i.key] = { text: `associée à ${i.designated.name}`, entry }
        return { i, entry }
    }
    const PENDING = {
        'marque-designee': async () => {
            await openWhere((x) => x.pile === 1 && x.designated && x.calls > 1, (x) => x.designated && x.calls > 1, designated)
            if (D.mode !== 'D' && D.data.candidates[0]) designate(D.data.candidates[0].id)
        },
        // Autres noms tapés sous les cases : deux nouveaux, un doublon d'un nom coché (retiré), un nom d'une autre fiche (signalé)
        'noms-tapes': async () => {
            await openWhere((x) => x.pile === 1 && x.designated && x.calls > 1, (x) => x.designated && x.calls > 1, designated)
            if (D.mode !== 'D' && D.data.candidates[0]) designate(D.data.candidates[0].id)
            await loadBrands()
            const other = palette.brands.find((b) => b.id !== D.des && b.enabled && b.name.length < 24)
            D.extra = ['Service clients Exemple', '  Exemple   assistance ', dChecked.value[0] ?? '', other?.name ?? ''].join('\n')
            await nextTick()
        },
        formulaire: async () => {
            await openWhere((x) => x.pile === 5, (x) => !x.designated)
            openForm()
            await until(() => document.getElementById('f-name'))
        },
        // Formulaire dont le nom est déjà une fiche : « X existe déjà · Associer plutôt », bouton principal « Associer à X »
        'associer-plutot': async () => {
            await openWhere((x) => x.pile === 5, (x) => !x.designated)
            openForm()
            await until(() => palette.brands && document.getElementById('f-name'))
            F.name = palette.brands.find((b) => b.enabled && b.keys[0] && b.name.length < 24).name
            await nextTick()
        },
        // Palette sur un nom porté par plusieurs fiches : pays, type et n° distinguent les homonymes
        'palette-homonymes': async () => {
            await openWhere(() => true)
            await until(() => palette.brands)
            const seen = new Map()
            const name = palette.brands.find((b) => b.keys[0] && (seen.has(b.keys[0]) || !seen.set(b.keys[0], b)))?.name
            if (!name) throw new Error('aucune fiche en double')
            palette.query = name
            palette.open = true
            await nextTick()
        },
        // Sans désaccord en base : une demande à plusieurs candidates, lue comme un désaccord (numéro → l'une, nom → l'autre)
        desaccord: async () => {
            const i = await openWhere((x) => x.reason === 'désaccord', (x) => !x.designated && x.pile <= 2)
            if (D.data.disagree) return
            const [a, b] = D.data.candidates
            if (!b) throw new Error('aucune demande à deux candidates')
            const sub = `désaccord : ${a.name} / ${b.name}`
            Object.assign(i, { reason: 'désaccord', sub })
            D.data = { ...D.data, disagree: true, reason: 'désaccord', sub, designated: null }
            await nextTick()
        },
        'nom-proche': () => openWhere((x) => x.pile === 3),
        // « Sans numéro » : bouton principal « Chercher le numéro sur Google » (↵), Créer en secondaire (c)
        'sans-numero': () => openWhere((x) => x.pile === 6),
        'lignes-cochees': async () => {
            await openWhere((x) => x.pile === 1 && x.lot, (x) => !!x.lot)
            checked.value = pileLot.value.slice(0, 3).map((x) => x.key)
        },
        // Récapitulatif après l'envoi : une ligne faite, une refusée, une déjà traitée (réponse simulée, rien n'est envoyé)
        'lot-envoye': async () => {
            await openWhere((x) => x.pile === 1 && x.lot, (x) => !!x.lot)
            checked.value = pileLot.value.slice(0, 3).map((x) => x.key)
            openRecap()
            const conflict = { at: new Date(Date.now() - 36e5).toISOString(), status: 'linked', brand: R.rows.at(-1)?.lot.brand.name }
            const res = [
                { state: 'done', reason: null },
                { state: 'refused', reason: 'désactivée : à revoir seule' },
                { state: 'handled', reason: conflictText(conflict).replace(/^déjà traitée /, '') },
            ]
            // Comme applyLot (A6) : noms ajoutés = ceux cochés dans le récapitulatif ; ligne faite ou déjà traitée barrée dans la liste
            R.rows.forEach((r, k) => {
                Object.assign(r, res[k] ?? res[0])
                r.aliases = r.state === 'done' ? r.aliases.filter((a) => a.checked) : []
                if (r.state === 'done') done[r.key] = { text: `associée à ${r.lot.brand.name}` }
                else if (r.state === 'handled') done[r.key] = { text: conflictText(conflict) }
            })
            // Ligne refusée : comme la liste relue après un vrai refus (fiche désactivée entre-temps), sans case ni proposition (O4)
            const ref = R.rows.find((r) => r.state === 'refused')
            const it = ref && byKey.value.get(ref.key)
            if (it) Object.assign(it, { lot: null, designated: null, sub: `→ ${ref.lot.brand.name} · désactivée` })
            R.sent = true
            checked.value = []
            await nextTick()
        },
        'bandeau-annulation': async () => {
            const { i, entry } = await fakeDone()
            goNext(i.key)
            sayUndo(`${i.name} : associée à ${i.designated.name}`, entry)
            await until(() => D.key !== i.key && D.data)
        },
        'ligne-traitee': async () => {
            const { i } = await fakeDone()
            await open(i.key)
        },
        recherche: async () => {
            await wait()
            // Un mot d'une vraie demande (4 lettres au moins) : la liste filtrée n'est jamais vide
            const word = items.value.filter((x) => live(x) && !x.held && !done[x.key]).flatMap((x) => x.name.split(/[^\p{L}]+/u)).find((w) => w.length >= 4 && brandKey(w) && items.value.some((x) => !x.held && x.find.includes(brandKey(w))))
            if (!word) throw new Error('aucune demande à chercher')
            q.value = word.toLowerCase()
            // Téléphone : la liste seule, le dossier ne s'ouvre qu'au toucher
            await (narrow.value ? nextTick() : until(() => D.key && shown.value.some((i) => i.key === D.key) && D.data))
        },
        'recherche-vide': async () => {
            await wait()
            q.value = 'zzqxw'
            await until(() => !D.key)
        },
        'pile-vide': async () => {
            await wait()
            L.data = { ...L.data, items: L.data.items.filter((x) => x.pile !== 4) }
            setPile(4)
            await nextTick()
        },
        'aucune-demande': async () => {
            await wait()
            L.data = { ...L.data, items: [] }
            await open(null)
        },
        chargement: async () => {
            const i = await openWhere(() => true)
            Object.assign(L, { data: null, error: null })
            Object.assign(D, { key: i.key, data: null, error: null, gone: null })
            await nextTick()
        },
        'erreur-liste': async () => {
            await wait()
            await open(null)
            Object.assign(L, { data: null, error: 'HTTP 500' })
            await nextTick()
        },
        'erreur-dossier': async () => {
            await openWhere(() => true)
            Object.assign(D, { data: null, error: 'HTTP 500' })
            await nextTick()
        },
        'traitee-ailleurs': async () => {
            const i = await openWhere((x) => x.pile === 1 && x.designated, designated)
            const gone = { at: new Date(Date.now() - 864e5).toISOString(), status: 'linked', brand: i.designated.name }
            Object.assign(D, { data: null, gone })
            markGone(i.key, gone)
            await nextTick()
        },
        // Lecteur ouvert sur l'enregistrement de l'appel ; sans enregistrement en base, un fichier audio du navigateur (silence)
        lecteur: async () => {
            await openWhere((x) => x.pile === 1 && x.designated && x.calls > 1, (x) => x.designated && x.calls > 1, designated)
            if (!call.value) throw new Error('aucun appel')
            if (!call.value.record) call.value.record = silentWav()
            listen()
            await until(() => player.item)
        },
    }
    // Téléphone : le dossier en plein écran, puis le formulaire
    const PHONE = {
        'dossier-telephone': () => openWhere((x) => x.pile === 1 && x.designated, designated),
        'formulaire-telephone': async () => {
            await openWhere((x) => x.pile === 5, (x) => !x.designated)
            openForm()
            await until(() => document.getElementById('f-name'))
        },
    }
    onMounted(() => {
        const set = tab.value === 'pending' ? { ...PENDING, ...(narrow.value ? PHONE : {}) } : null
        window.__uiStates = set ? Object.keys(set) : handledEl.value?.uiStates ?? []
        window.__uiSetState = (name) => (set ? set[name]() : handledEl.value.setUiState(name))
    })
    onBeforeUnmount(() => {
        delete window.__uiStates
        delete window.__uiSetState
    })
}

if (tab.value === 'pending') loadList()
watch(tab, (t) => t === 'pending' && !L.data && loadList())
watch(narrow, (n) => !n && (mobileDz.value = false))
</script>

<template>
    <Head title="Marques demandées" />
    <AppLayout>
        <div class="ui-page rq" :class="[tab === 'pending' && 'split', player.item && 'with-player', mobileDz && 'm-dz']">
            <div class="ui-head">
                <h1 class="ui-h1">Marques demandées</h1>
                <div class="ui-head-aside">
                    <!-- Seulement s'il reste une demande en attente : « plus ancienne » sous « À traiter 0 » se contredisait (N2, O4) -->
                    <span v-if="tab === 'pending' && L.data?.oldest && totalPending" class="ui-muted">plus ancienne : {{ day(L.data.oldest) }}</span>
                    <button v-if="tab === 'pending'" type="button" class="ui-btn icon hide-m" title="Raccourcis clavier (?)" aria-label="Raccourcis clavier" :data-shot="narrow ? null : 'touches'" @click="keysOpen = true"><Keyboard :size="15" :stroke-width="2" /></button>
                </div>
            </div>
            <!-- Sous-vues sous l'en-tête, comme les autres pages (kit : .ui-views), A3 -->
            <div class="ui-seg ui-views" role="tablist" aria-label="Demandes">
                <button type="button" role="tab" :aria-selected="tab === 'pending'" :class="tab === 'pending' && 'on'" :title="stockTip" @click="tab = 'pending'">À traiter<span class="n">{{ nf(tabCount) }}</span></button>
                <button type="button" role="tab" :aria-selected="tab === 'handled'" :class="tab === 'handled' && 'on'" @click="tab = 'handled'">Traitées</button>
            </div>

            <!-- ═══ À traiter : liste et dossier ═══ -->
            <div v-if="tab === 'pending'" class="ui-split rq-split">
                <aside class="rq-l" aria-label="Demandes">
                    <div class="rq-lh">
                        <SearchField v-model="q" block placeholder="Chercher une demande : nom tapé ou entendu" label="Chercher une demande" />
                        <!-- Chargement : les six piles en squelette, à leur hauteur, pour que la liste ne saute pas à l'arrivée (D2, N3) -->
                        <div v-if="!L.data && !L.error" class="rq-piles" aria-hidden="true"><div v-for="n in 6" :key="n" class="rq-pile sk"><div class="ui-sk" /><div class="ui-sk c" /></div></div>
                        <div v-else class="rq-piles" role="tablist" aria-label="Piles">
                            <button v-for="p in piles" :key="p.n" type="button" role="tab" class="rq-pile" :class="[p.n === pile && !qKey && items.length && 'r-sel', !p.count && 'nil']" :aria-selected="p.n === pile" @click="setPile(p.n)">
                                <span>{{ p.label }}</span><span class="c" :title="qKey ? `${plural(p.found, 'demande trouvée', 'demandes trouvées')} sur ${nf(p.count)}` : ''">{{ nf(qKey ? p.found : p.count) }}</span>
                            </button>
                        </div>
                        <div class="rq-pmenu" data-pop>
                            <button type="button" class="ui-btn rq-pbtn" :aria-expanded="pileMenu" @click="pileMenu = !pileMenu">
                                <span>{{ qKey ? 'Recherche' : pileLabel(pile) }}</span><span class="c">{{ qKey ? nf(shown.length) : nf(pileCount(pile)) }}</span><ChevronDown :size="14" :stroke-width="2" />
                            </button>
                            <div v-if="pileMenu" class="ui-pop wide">
                                <button v-for="p in piles" :key="p.n" type="button" class="ui-opt" :class="p.n === pile && 'sel'" @click="setPile(p.n)"><span>{{ p.label }}</span><span class="c">{{ nf(p.count) }}</span></button>
                            </div>
                        </div>
                    </div>
                    <!-- Sous les piles : le lot seulement (le nom de la pile est déjà en surbrillance au-dessus) ; pendant une recherche, le compte -->
                    <div v-if="!L.data && !L.error" class="rq-lt" aria-hidden="true"><div class="ui-sk rq-lt-sk" /></div>
                    <div v-else-if="qKey || pileLot.length" class="rq-lt">
                        <span v-if="qKey" class="rq-lt-t">{{ plural(shown.length, 'demande trouvée', 'demandes trouvées') }}, toutes piles</span>
                        <template v-else>
                            <label class="rq-all" title="Cocher toutes les lignes admissibles au lot"><input type="checkbox" class="ck ui-check" :checked="allChecked" :indeterminate.prop="checked.length > 0 && !allChecked" @change="toggleAll" />{{ checked.length ? `${plural(checked.length, 'cochée', 'cochées')} sur ${nf(pileLot.length)}` : `Cocher les ${nf(pileLot.length)}` }}</label>
                            <span class="rq-lt-sp" />
                            <span :data-shot="narrow ? null : 'recap'" data-shot-click="button"><button type="button" class="ui-lnk" @click="openRecap(true)">Récapitulatif<span class="ui-kbd">⌘↵</span></button></span>
                        </template>
                    </div>
                    <div ref="listEl" class="rq-rows" tabindex="0" aria-label="Liste des demandes">
                        <button v-if="incoming.length && !qKey" type="button" class="ui-lnk rq-new" @click="showIncoming">{{ plural(incoming.length, 'nouvelle demande', 'nouvelles demandes') }}</button>
                        <template v-if="!L.data && !L.error"><div v-for="n in 8" :key="n" class="rq-sk"><div class="ui-sk" /><div class="ui-sk short" /></div></template>
                        <!-- Erreur : le message du kit (Notice, Réessayer), comme le dossier et les autres pages (D4, O2) -->
                        <div v-else-if="L.error && !L.data" class="rq-msg"><Notice tone="error" text="Impossible de charger les demandes." action="Réessayer" :busy="L.loading" :closable="false" :title="`Réponse du serveur : ${errText(L.error)}`" @act="loadList()" /></div>
                        <p v-else-if="!items.length" class="rq-empty">Aucune demande en attente.</p>
                        <p v-else-if="!shown.length && qKey" class="rq-empty">Aucune demande pour « {{ q }} ».</p>
                        <!-- Le lien vers la pile suivante est dans le dossier seulement (D3) -->
                        <p v-else-if="!shown.length" class="rq-empty">Aucune demande dans cette pile.</p>
                        <div v-for="i in shown" :key="i.key" class="rq-row" :class="[i.key === sel && 'r-sel', done[i.key] && 'done', i.held && 'held']" :data-key="i.key" @click="clickRow(i)">
                            <input v-if="lotable(i)" type="checkbox" class="ck ui-check" :checked="checked.includes(i.key)" :aria-label="`Cocher ${i.name}`" @click.stop @change="toggleCheck(i.key)" />
                            <!-- Place de la case seulement dans une liste qui a des lignes admissibles au lot (N8) -->
                            <span v-else-if="pileLot.length" class="ck-sp" />
                            <div class="rq-rt" data-ui-ok :title="`${i.name} — ${i.sub}`">
                                <div class="rq-r1"><span class="lbl">{{ i.name }}</span><span class="n">{{ plural(i.calls, 'appel', 'appels') }}</span></div>
                                <div class="rq-r2">
                                    <span class="sub">{{ done[i.key] ? done[i.key].text : i.held ? 'ouverte sur un autre poste' : qKey ? searchSub(i) : i.sub }}</span>
                                    <span class="age" :title="`Premier appel le ${day(i.first_at)}`">{{ day(i.first_at) }}</span>
                                </div>
                            </div>
                        </div>
                        <button v-if="!qKey && pileSkipped.length" type="button" class="ui-lnk rq-skip" @click="showSkipped = !showSkipped">{{ showSkipped ? 'Masquer les passées' : plural(pileSkipped.length, 'passée', 'passées') }}</button>
                    </div>
                </aside>

                <section ref="dzEl" class="rq-dz" tabindex="-1" aria-label="Dossier de la demande" @mouseup="refocus">
                    <div v-if="!D.key && (L.data || L.error)" class="rq-blank">
                        <!-- Aucune demande : dit une fois, dans la liste ; le dossier reste vide (N2, O4) -->
                        <template v-if="L.data && !items.length" />
                        <p v-else-if="L.data && qKey && !shown.length">Aucune demande pour « {{ q }} ».</p>
                        <p v-else-if="L.data && !shown.length">
                            Aucune demande dans cette pile.
                            <button v-if="nextPile" type="button" class="ui-lnk" @click="setPile(nextPile.n)">Passer à « {{ nextPile.label }} » ({{ nf(nextPile.count) }})<span class="ui-kbd">↵</span></button>
                        </p>
                        <p v-else-if="L.data">Choisir une demande dans la liste.</p>
                    </div>
                    <div v-else-if="D.error" class="rq-blank"><Notice tone="error" text="Impossible de charger la demande." action="Réessayer" :busy="D.loading" :closable="false" :title="`Réponse du serveur : ${errText(D.error)}`" @act="open(D.key)" /></div>
                    <div v-else-if="D.gone" class="rq-blank">
                        <p>{{ D.gone.at ? `Traitée ailleurs ${when(D.gone.at)} : ${resultText(D.gone)}.` : 'Cette demande n\'est plus en attente.' }}</p>
                        <button type="button" class="ui-btn primary" @click="goNext()">Suivante<span class="ui-kbd">↵</span></button>
                    </div>
                    <!-- Chargement : la barre de décision réservée (même hauteur), puis le dossier en squelette (N3) -->
                    <template v-else-if="!D.data">
                        <div class="ui-bar rq-bar" aria-hidden="true"><div class="ui-sk rq-bar-sk" /></div>
                        <div class="rq-body">
                        <div class="ui-sk" style="width: 40%; height: 22px" /><div class="ui-sk" style="width: 70%" /><div class="ui-sk" style="height: 160px; margin-top: 24px" /><div class="ui-sk" style="height: 120px; margin-top: 24px" />
                        </div>
                    </template>
                    <template v-else>
                        <!-- Barre de décision : elle ne parle que de la demande ouverte -->
                        <div class="ui-bar rq-bar" :class="D.loading && 'ui-dim'">
                            <button v-if="narrow" type="button" class="ui-btn icon rq-back" aria-label="Retour à la liste" @click="mobileDz = false"><ArrowLeft :size="15" :stroke-width="2" /></button>
                            <template v-if="readOnly">
                                <span class="rq-ro">Traitée pendant la séance : {{ done[D.key].text }}</span>
                                <button v-if="done[D.key].entry" type="button" class="ui-btn" @click="undo(done[D.key].entry)">Annuler<span class="ui-kbd">u</span></button>
                            </template>
                            <template v-else>
                                <button v-if="primary" type="button" class="ui-btn primary rq-pri" :disabled="primary.busy" :title="primary.label" @click="primary.act()"><span class="cut">{{ primary.busy ? 'Création…' : primary.label }}</span><span class="ui-kbd">{{ primary.kbd }}</span></button>
                                <!-- Touches des candidates réellement affichées (D2) -->
                                <span v-else class="rq-hint">Choisir une marque :<template v-if="D.data.candidates.length"> <span class="ui-kbd">1</span><template v-if="D.data.candidates.length > 1">–<span class="ui-kbd">{{ Math.min(5, D.data.candidates.length) }}</span></template> ou</template> <span class="ui-kbd">/</span></span>
                                <!-- Actions secondaires : libellé et touche ; quand la barre manque de place, la touche seule (le libellé
                                     reste dans l'infobulle), le bouton principal garde le sien (N1, D1) -->
                                <span class="rq-acts">
                                    <button type="button" class="ui-btn" title="Chercher une marque (/)" data-shot="palette" @click="openPalette"><span class="bl">Chercher</span><span class="ui-kbd">/</span></button>
                                    <button v-if="D.mode !== 'F'" type="button" class="ui-btn" :title="D.data.pile === 6 ? 'Créer la marque sans numéro (c)' : 'Créer la marque (c)'" @click="openForm()"><span class="bl">Créer</span><span class="ui-kbd">c</span></button>
                                    <button v-if="D.mode === 'F' && fGuard" type="button" class="ui-btn" :title="`${fGuard.name} existe déjà : une autre fiche à ce nom sera refusée`" @click="submitCreate"><span class="bl">Créer</span></button>
                                    <button v-if="D.mode === 'F'" type="button" class="ui-btn" title="Fermer le formulaire (Échap)" @click="closeForm"><span class="bl">Fermer<span v-if="!fGuard" class="hide-m"> le formulaire</span></span><span class="ui-kbd">Échap</span></button>
                                    <button type="button" class="ui-btn" title="Classer sans marque (⌫)" @click="ignore"><span class="bl">Sans marque</span><span class="ui-kbd">⌫</span></button>
                                    <button type="button" class="ui-btn" title="Passer, en bas de la pile (s)" @click="skipRequest"><span class="bl">Passer</span><span class="ui-kbd">s</span></button>
                                </span>
                            </template>
                        </div>

                        <div class="rq-body" :class="readOnly && 'ro'">
                            <!-- En-tête de la demande -->
                            <header class="rq-hd">
                                <div class="rq-h2" role="heading" aria-level="2">{{ D.data.name }}</div>
                                <p class="rq-meta">
                                    <span v-if="heardMain">entendu <b>{{ heardMain }}</b></span>
                                    <span v-else-if="D.data.heard.state === 'never'">marque jamais nommée dans l'appel</span>
                                    <!-- heard_names NULL : sans transcription, « non transcrite » ou « pas encore transcrite » ; transcrite mais
                                         sans nom enregistré (heard_names NULL à côté d'une transcription), « aucun nom repéré » -->
                                    <span v-else>{{ transcribed ? 'aucun nom repéré' : stale ? 'non transcrite' : 'pas encore transcrite' }}</span>
                                    · {{ plural(D.data.calls.length, 'appel', 'appels') }}
                                    · {{ D.data.support ? (D.data.support === D.data.calls.length ? 'Support' : `118 500 : ${nf(D.data.calls.length - D.data.support)} · Support : ${nf(D.data.support)}`) : '118 500' }}
                                    · {{ day(D.data.first_at) === day(D.data.last_at) ? day(D.data.first_at) : `${day(D.data.first_at)}\u00a0–\u00a0${day(D.data.last_at)}` }}
                                    <template v-if="D.data.names.length > 1"> · tapé aussi {{ D.data.names.slice(1).map((n) => `« ${n.name} »`).join(', ') }}</template>
                                </p>
                                <p v-if="quote" class="rq-quote">
                                    <button type="button" class="ui-btn icon sm" :class="playingCall(call) && 'on'" :aria-label="playingCall(call) ? 'Pause' : 'Écouter le client dire le nom'" @click="playingCall(call) ? toggle() : listen()"><Pause v-if="playingCall(call)" :size="13" /><Play v-else :size="13" /></button>
                                    <span>«&nbsp;{{ quote }}&nbsp;»</span><span v-if="call.record" class="ui-kbd">espace</span>
                                </p>
                                <!-- Libellés sur la colonne des réglages et des faits (132 px), pastilles à la colonne des valeurs (D5) ; l'appel
                                     montré par « Ce qu'a dit le client » a un filet sous sa date (D4) -->
                                <div v-if="D.data.calls.length > 1" class="rq-asr rq-hrow" aria-label="Appels de la demande">
                                    <span class="rq-asl">Appels</span>
                                    <div class="rq-chips">
                                        <button v-for="(c, k) in D.data.calls" :key="c.id" type="button" class="ui-chip" :class="[!D.off.includes(c.id) && 'on', k === D.call && 'cur']" :aria-current="k === D.call ? 'true' : null" :title="`${c.name !== D.data.name ? `Tapé « ${c.name} » · ` : ''}${D.off.includes(c.id) ? 'Appel retiré de l\'action' : 'Appel compris dans l\'action'}${k === D.call ? ' · montré dessous' : ''}`" @click="toggleOff(c.id)"><span class="dt">{{ dayTime(c.at) }}</span><span class="fact">{{ agentName(c.agent) }}</span></button>
                                    </div>
                                </div>
                                <div v-if="curItem?.similar.length" class="rq-asr rq-hrow">
                                    <span class="rq-asl">Semblables</span>
                                    <div class="rq-chips">
                                        <button v-for="s in curItem.similar.slice(0, 6)" :key="s.key" type="button" class="ui-chip" :class="D.inc.includes(s.key) && 'on'" :title="`${s.why} · ${D.inc.includes(s.key) ? 'comprise dans l\'action' : 'cliquer pour l\'inclure dans l\'action'}`" @click="toggleInc(s.key)">{{ s.name }}<span class="fact">{{ plural(s.calls, 'appel', 'appels') }}</span></button>
                                        <span v-if="curItem.similar.length > 6" class="ui-muted">+{{ curItem.similar.length - 6 }}</span>
                                    </div>
                                </div>
                            </header>

                            <!-- Candidates -->
                            <section v-if="D.mode !== 'F'" class="rq-sec">
                                <h3 class="ui-dlg-h4">Marques candidates<span class="h-sub">{{ D.data.disagree ? disagreeSub : D.data.reason && D.data.pile <= 2 && D.data.candidates.length > 1 ? D.data.sub : '' }}</span></h3>
                                <div class="ui-tbox">
                                    <div class="ui-tscroll">
                                        <table class="ui-table rq-cand">
                                            <thead><tr><th class="l">Marque</th><th class="l">Numéro</th><th class="l" title="Transfert possible ; dessous : message avant transfert et type de la fiche">Réglages</th><th title="Transferts des 30 derniers jours arrivés à cette marque (sans ceux renvoyés au service interne), tests exclus ; dessous : le dernier">Transferts 30 j</th></tr></thead>
                                            <tbody v-if="!D.data.candidates.length"><tr class="r-plain"><td colspan="4" class="l empty">Aucune marque proche. <button type="button" class="ui-lnk" @click="openPalette">Chercher une marque</button></td></tr></tbody>
                                            <tbody v-else>
                                                <tr v-for="(c, i) in D.data.candidates" :key="c.id" class="r-link" :class="D.des === c.id && 'r-sel'" @click="designate(c.id)">
                                                    <td class="l" :title="`${c.name}\n${candSub(c)}\n${c.aliases.length ? `Autres noms : ${c.aliases.join(', ')}` : 'Aucun autre nom'}`">
                                                        <!-- Le nom d'abord, jamais coupé pour des étiquettes : « désactivée » et « N fiches · pays » sur la ligne du motif (N1, O1) -->
                                                        <div class="lbl cn"><span class="ui-kbd">{{ i + 1 }}</span><span class="clamp">{{ c.name }}</span></div>
                                                        <div class="sub clamp">{{ candSub(c) }}</div>
                                                    </td>
                                                    <!-- Numéro puis le bouton Appeler du kit, comme Numéros trouvés et la page Marques (D3, N2) -->
                                                    <td class="l" :class="!c.phone && 'zero'"><div class="v cph"><span class="num" :title="c.phone && !callable(c.phone) ? FOREIGN : ''">{{ c.phone ? formatPhone(c.phone) : '—' }}</span><button v-if="c.phone && callable(c.phone)" type="button" class="ui-btn icon sm" :title="`Appeler ${c.name} avec le softphone`" :aria-label="`Appeler ${c.name}`" @click.stop="callNumber(c.phone)"><Phone :size="13" :stroke-width="2" /></button></div><div class="d" /></td>
                                                    <!-- Transfert à oui sans numéro valide : impossible en pratique, dit tel quel (A5) ; Message alors grisé comme sous « non » -->
                                                    <!-- Transfert sur la ligne de la valeur ; Message et type dessous (colonne de largeur fixe, N2) -->
                                                    <td class="l"><div class="v"><span :class="c.can_transfer && !c.transferable && 'soft'" :title="c.can_transfer && !c.transferable ? 'Réglé à oui, mais la fiche n\'a pas de numéro de transfert valide : l\'appel ne peut pas être transféré' : ''">Transfert {{ c.can_transfer ? (c.transferable ? 'oui' : 'oui, sans numéro') : 'non' }}</span></div><div class="d clamp"><span :class="!(c.can_transfer && c.transferable) && 'mute'" :title="c.can_transfer && c.transferable ? '' : `Lu seulement si Transfert (réglage enregistré : ${c.announce ? 'oui' : 'non'})`">Message {{ c.announce ? 'oui' : 'non' }}</span>{{ c.type ? ` · type ${typeLabel(c.type)}` : '' }}</div></td>
                                                    <!-- Transferts communs à plusieurs fiches : « 12 · 3 fiches », comme la page Marques ; le détail en infobulle -->
                                                    <td :class="!c.transfers.n && 'zero'" :title="c.transfers.shared > 1 ? `Transferts communs à ${c.transfers.shared} fiches (même nom, même numéro)` : ''"><div class="v"><span class="m-only">transferts 30 j : </span>{{ nf(c.transfers.n) }}<span v-if="c.transfers.shared > 1 && c.transfers.n" class="ui-muted"> · {{ c.transfers.shared }} fiches</span></div><div class="d">{{ c.transfers.last ? `dernier ${day(c.transfers.last)}` : '' }}</div></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </section>

                            <!-- Associer -->
                            <section v-if="D.mode === 'D' && desC" class="rq-sec">
                                <h3 class="ui-dlg-h4">Réglages de l'association<a :href="`/brands/${desC.id}/edit`" target="_blank" class="ui-more">Fiche<span class="ui-kbd">o</span><ExternalLink :size="12" :stroke-width="2" /></a></h3>
                                <div class="rq-as">
                                    <div class="rq-asr rq-top">
                                        <label class="rq-asl" for="d-extra" title="Ajoutés à la fiche, s'ils sont cochés ou tapés : le softphone trouvera la marque sous ces noms">Noms à ajouter</label>
                                        <div class="rq-names">
                                            <div v-if="desC.aliasOptions.length" class="rq-chips">
                                                <button v-for="o in desC.aliasOptions" :key="o.name" type="button" class="ui-chip" :class="D.aliases[o.name] && 'on'" @click="D.aliases[o.name] = !D.aliases[o.name]">{{ o.name }}<span class="fact">{{ o.fact }}</span></button>
                                            </div>
                                            <span v-else class="ui-muted">aucun nom proposé : ils sont déjà sur la fiche ou pris par une autre</span>
                                            <TextArea id="d-extra" v-model="D.extra" class="rq-extra" :rows="textRows(D.extra)" placeholder="Autres noms (un par ligne)" label="Autres noms (un par ligne)" :disabled="readOnly" />
                                            <span v-if="dTyped.owned.length || dTyped.long.length" class="rq-guard"><template v-for="(o, k) in dTyped.owned" :key="o.name">{{ k ? ' · ' : '' }}« {{ o.name }} » est déjà un nom de <a :href="`/brands/${o.brand.id}/edit`" target="_blank" class="ui-lnk">{{ o.brand.name }}</a>, pas ajouté</template><template v-for="(n, k) in dTyped.long" :key="n">{{ k || dTyped.owned.length ? ' · ' : '' }}« {{ n.slice(0, 24) }}… » : 120 caractères au plus, pas ajouté</template></span>
                                        </div>
                                    </div>
                                    <div class="rq-asr">
                                        <span class="rq-asl">Transfert</span>
                                        <label class="ui-switch" :title="desC.transferable || (D.replace && desC.replace) ? '' : 'Sans numéro de transfert valide'"><input v-model="D.transfer" type="checkbox" role="switch" :disabled="!D.transfer && !desC.transferable && !(D.replace && desC.replace)" aria-label="Transfert" /><i /></label>
                                        <span class="ui-muted">{{ D.transfer ? 'oui' : 'non' }}{{ D.transfer !== desC.can_transfer ? ` (aujourd'hui : ${desC.can_transfer ? 'oui' : 'non'})` : '' }}</span>
                                    </div>
                                    <label v-if="desC.replace" class="rq-asr ck-l"><input v-model="D.replace" type="checkbox" class="ck ui-check" />Remplacer le numéro de la marque ({{ desC.replace.from ? formatPhone(desC.replace.from) : 'aucun' }} → {{ formatPhone(desC.replace.to) }})</label>
                                    <label v-if="!desC.enabled" class="rq-asr ck-l"><input v-model="D.enable" type="checkbox" class="ck ui-check" />Réactiver la marque (visible des agents)</label>
                                </div>
                            </section>

                            <!-- Créer -->
                            <section v-if="D.mode === 'F'" class="rq-sec rq-form">
                                <h3 class="ui-dlg-h4">Créer la marque</h3>
                                <!-- Aucun envoi par le navigateur : Entrée seule ne crée jamais, seul ⌘↵ (avec le verrou de 300 ms) ou le bouton (O1) -->
                                <form class="rq-f" @submit.prevent>
                                    <FormRow label="Nom" for="f-name" :error="F.errors.name">
                                        <input id="f-name" v-model="F.name" class="ui-input" :class="F.errors.name && 'bad'" maxlength="255" autocomplete="off" spellcheck="false" />
                                        <span v-if="fGuard" class="rq-guard">{{ fGuard.name }} existe{{ fGuard.enabled === false ? ', désactivée' : ' déjà' }} · <button type="button" class="ui-lnk" @click="associateInstead">{{ fGuard.enabled === false ? 'Réactiver et associer' : 'Associer plutôt' }}</button></span>
                                        <button v-else-if="D.data.create.alt && D.data.create.alt !== F.name" type="button" class="ui-chip" @click="F.name = D.data.create.alt">{{ D.data.create.alt }}<span class="fact">{{ D.data.create.alt === heardMain ? 'entendu' : 'tapé' }}</span></button>
                                    </FormRow>
                                    <FormRow label="Numéro" for="f-num" :error="F.errors.phonenumber">
                                        <span class="rq-num">
                                            <input id="f-num" v-model="F.phonenumber" class="ui-input" :class="F.errors.phonenumber && 'bad'" placeholder="01 23 45 67 89" inputmode="tel" autocomplete="off" />
                                            <button type="button" class="ui-btn" :disabled="!callable(fNorm)" @click="callNumber(fNorm)"><Phone :size="13" :stroke-width="2" />Appeler</button>
                                        </span>
                                        <!-- Ligne d'aide seulement si elle dit quelque chose : sinon le pas des rangées reste régulier (N4) -->
                                        <span v-if="!fNorm || formatPhone(fNorm) !== F.phonenumber.trim() || F.why || fOwners.length" class="rq-fh">
                                            <!-- Numéro reconnu : écrit groupé, seulement s'il diffère de la saisie ; puis ce qui retient le transfert (D13) -->
                                            <template v-if="fNorm">{{ [formatPhone(fNorm) !== F.phonenumber.trim() ? formatPhone(fNorm) : null, F.why].filter(Boolean).join(' · ') }}</template>
                                            <template v-else-if="F.phonenumber.trim()">numéro non reconnu</template>
                                            <template v-else>sans numéro : pas de transfert</template>
                                            <template v-for="(o, k) in fOwners" :key="o.id">{{ k || (fNorm && (formatPhone(fNorm) !== F.phonenumber.trim() || F.why)) ? ' · ' : '' }}déjà le numéro de <a :href="`/brands/${o.id}/edit`" target="_blank" class="ui-lnk">{{ o.name }}</a></template>
                                        </span>
                                    </FormRow>
                                    <!-- Type : texte libre avec les types existants en suggestions, comme la fiche d'une marque -->
                                    <FormRow label="Type" for="f-type" :error="F.errors.type"><input id="f-type" v-model="F.type" class="ui-input rq-type" :class="F.errors.type && 'bad'" list="f-types" maxlength="255" autocomplete="off" spellcheck="false" placeholder="Choisir ou saisir" /><datalist id="f-types"><option v-for="t in TYPES" :key="t.value" :value="t.value">{{ t.label }}</option></datalist></FormRow>
                                    <FormRow label="Pays" for="f-country"><SelectField id="f-country" v-model="F.country" :options="[{ value: 'FR', label: 'France' }, { value: 'BE', label: 'Belgique' }, { value: 'DE', label: 'Allemagne' }]" width="234px" @update:model-value="F.countryTouched = true" /></FormRow>
                                    <FormRow label="Transfert">
                                        <span class="rq-sw"><label class="ui-switch" :title="fNorm ? '' : 'Sans numéro de transfert'"><input v-model="F.can_transfer" type="checkbox" role="switch" :disabled="!fNorm" aria-label="Transfert" /><i /></label>{{ F.can_transfer && fNorm ? 'oui' : 'non' }}</span>
                                    </FormRow>
                                    <FormRow label="Message">
                                        <!-- Sans transfert, le message n'est pas lu : piste neutre et texte grisé, comme la fiche d'une marque -->
                                        <span class="rq-sw" :title="F.can_transfer && fNorm ? 'Message lu au client avant le transfert' : 'Lu seulement si Transfert'"><label class="ui-switch" :class="!(F.can_transfer && fNorm) && 'idle'"><input v-model="F.transfer_announcement" type="checkbox" role="switch" aria-label="Message avant transfert" /><i /></label><span :class="!(F.can_transfer && fNorm) && 'ui-muted'">{{ F.transfer_announcement ? 'oui' : 'non' }}<template v-if="!(F.can_transfer && fNorm)"> (lu seulement si Transfert)</template></span></span>
                                    </FormRow>
                                    <FormRow label="Autres noms" for="f-extra">
                                        <div v-if="fAliases.length" class="rq-chips"><button v-for="a in fAliases" :key="a.name" type="button" class="ui-chip" :class="a.checked && 'on'" @click="a.checked = !a.checked">{{ a.name }}<span class="fact">{{ a.source }}</span></button></div>
                                        <TextArea id="f-extra" v-model="F.extra" class="rq-extra" :rows="textRows(F.extra)" placeholder="Autres noms (un par ligne)" label="Autres noms (un par ligne)" />
                                        <span v-if="fTyped.owned.length || fTyped.long.length" class="rq-guard"><template v-for="(o, k) in fTyped.owned" :key="o.name">{{ k ? ' · ' : '' }}« {{ o.name }} » est déjà un nom de <a :href="`/brands/${o.brand.id}/edit`" target="_blank" class="ui-lnk">{{ o.brand.name }}</a>, pas ajouté</template><template v-for="(n, k) in fTyped.long" :key="n">{{ k || fTyped.owned.length ? ' · ' : '' }}« {{ n.slice(0, 24) }}… » : 120 caractères au plus, pas ajouté</template></span>
                                    </FormRow>
                                    <FormRow label="Note et scénario">
                                        <span v-if="!F.more" class="rq-fl"><button type="button" class="ui-lnk" @click="F.more = true">Ajouter une note ou un scénario</button></span>
                                        <template v-else>
                                            <TextArea v-model="F.note" :rows="2" placeholder="Note pour les agents" label="Note" />
                                            <TextArea v-model="F.scenario" :rows="2" placeholder="Scénario" label="Scénario" />
                                        </template>
                                    </FormRow>
                                    <Notice v-if="F.err" tone="error" text="Impossible de créer la marque." action="Réessayer" :busy="F.busy" :closable="false" :title="`Réponse du serveur : ${errText(F.err)}`" @act="submitCreate" />
                                </form>
                            </section>

                            <!-- Ce qu'a dit le client -->
                            <section class="rq-sec">
                                <h3 class="ui-dlg-h4">
                                    Ce qu'a dit le client
                                    <span v-if="D.data.calls.length > 1" class="rq-cnav">
                                        <button type="button" class="ui-btn icon sm" aria-label="Appel précédent" title="Appel précédent (Maj ←)" @click="changeCall(-1)"><ChevronLeft :size="14" :stroke-width="2" /></button>
                                        appel {{ D.call + 1 }} sur {{ D.data.calls.length }} · {{ dayTime(call?.at) }}
                                        <button type="button" class="ui-btn icon sm" aria-label="Appel suivant" title="Appel suivant (Maj →)" @click="changeCall(1)"><ChevronRight :size="14" :stroke-width="2" /></button>
                                    </span>
                                </h3>
                                <div v-if="call" class="rq-said">
                                    <div class="rq-tr">
                                        <p v-if="call.transcript === null" class="ui-muted">{{ olderThan7(call.at) ? 'Non transcrite : l\'appel date de plus de 7 jours.' : 'Pas encore transcrite.' }}</p>
                                        <p v-else-if="!call.transcript.length" class="ui-muted">Transcription vide : aucune parole reconnue.</p>
                                        <template v-else>
                                            <button v-for="(l, j) in excerpt" :key="j" type="button" class="rq-line" :class="[l.who, isName(l) && 'name']" :title="`Écouter à partir de ${ms(l.s) === '—' ? '0:00' : ms(l.s)}`" @click="listen(call, l.s)">
                                                <span class="who">{{ l.who === 'client' ? 'Client' : 'Agent' }}</span><span class="t">{{ l.t }}</span>
                                            </button>
                                            <button v-if="call.transcript.length > excerpt.length || D.full" type="button" class="ui-lnk rq-full" @click="D.full = !D.full">{{ D.full ? "Revenir à l'extrait" : `Toute la transcription (${call.transcript.length} répliques)` }}</button>
                                        </template>
                                    </div>
                                    <dl class="ui-facts">
                                        <div><dt>Appel</dt><dd class="segs"><span>{{ dayTime(call.at) }}</span><span>{{ lineLabel(call.called) }}</span><span>{{ agentName(call.agent) }}</span><span>{{ call.duration ? `${ms(call.duration)} avec l'agent` : 'durée inconnue' }}</span></dd></div>
                                        <!-- Noms entendus : seulement ce que l'en-tête ne dit pas déjà (D10). Le nom tapé est dit une fois, dans
                                             l'en-tête (« tapé aussi … ») ; celui de chaque appel est dans l'infobulle de sa pastille -->

                                        <div v-if="alsoHeard.length"><dt>{{ heardMain ? 'Aussi entendu' : 'Noms entendus' }}</dt><dd>{{ alsoHeard.join(', ') }}</dd></div>
                                        <div><dt>Cet appel</dt><dd>{{ outcomeText(call.outcome) }}</dd></div>
                                        <div v-if="callerText(call)"><dt>Même appelant</dt><dd>{{ callerText(call) }}</dd></div>
                                        <div v-if="historyText"><dt>Déjà traitée pour ce nom</dt><dd>{{ historyText }}</dd></div>
                                        <div v-if="!quote || !call.record"><dt>Écoute</dt><dd><button type="button" class="ui-lnk" :disabled="!call.record" @click="listen()">{{ call.record ? (call.audio_at != null ? 'Écouter au nom' : 'Écouter') : 'Enregistrement introuvable.' }}</button><span v-if="call.record" class="ui-kbd">espace</span></dd></div>
                                    </dl>
                                </div>
                            </section>

                            <!-- Numéros trouvés -->
                            <section class="rq-sec">
                                <h3 class="ui-dlg-h4">Numéros trouvés<span class="h-sub">{{ D.data.search?.searched_name ? `recherche sur « ${D.data.search.searched_name} »` : '' }}</span><button type="button" class="ui-more" @click="google">Google<span class="ui-kbd">g</span><ExternalLink :size="12" :stroke-width="2" /></button></h3>
                                <p v-if="!D.data.searchesAvailable" class="ui-muted">Recherche de numéro indisponible.</p>
                                <p v-else-if="!D.data.search" class="ui-muted">Numéro pas encore cherché.</p>
                                <p v-else-if="D.data.search.status === 'failed'" class="ui-muted">Recherche impossible.</p>
                                <p v-else-if="!D.data.search.suggestions.length" class="ui-muted">{{ D.data.search.summary || 'Aucun numéro trouvé.' }}</p>
                                <div v-else class="ui-tbox">
                                    <div class="ui-tscroll">
                                        <table class="ui-table rq-nums">
                                            <thead><tr><th class="l">Numéro</th><th class="l" title="Site où le numéro a été trouvé ; la raison donnée par la recherche dans l'infobulle">Source</th><th class="l" title="Confiance donnée par la recherche">Confiance</th><th class="l" title="Fiche qui a déjà ce numéro">Fiche</th><th title="Transferts des 30 derniers jours vers ce numéro, quelle que soit la fiche, tests exclus">Transferts 30 j</th></tr></thead>
                                            <tbody>
                                                <tr v-for="(s, i) in D.data.search.suggestions" :key="s.number" class="r-plain">
                                                    <td class="l">
                                                        <div class="lbl cn"><span class="ui-kbd kn" title="n puis ce chiffre : créer la marque avec ce numéro">n</span><span class="ui-kbd" title="n puis ce chiffre : créer la marque avec ce numéro">{{ i + 1 }}</span><span v-if="readOnly || (D.mode === 'F' && fNorm === s.number)" class="num" :title="readOnly ? (callable(s.number) ? '' : FOREIGN) : 'Dans le champ Numéro'">{{ s.display }}</span><button v-else type="button" class="ui-lnk num" :title="`Mettre dans le champ Numéro (n puis ${i + 1})${callable(s.number) ? '' : ` · ${FOREIGN}`}`" @click="D.mode === 'F' ? setNumber(s.number) : openForm({ number: s.number })">{{ s.display }}</button><button v-if="callable(s.number)" type="button" class="ui-btn icon sm call" :title="`Appeler ${s.display} avec le softphone`" :aria-label="`Appeler ${s.display}`" @click="callNumber(s.number)"><Phone :size="13" :stroke-width="2" /></button><span v-if="s.premium" class="ui-tag">surtaxé</span></div>
                                                        <div class="sub">{{ s.service || '—' }}</div>
                                                    </td>
                                                    <td class="l" :title="s.justification || ''"><div class="v" data-ui-ok><a v-if="s.source_url" :href="s.source_url" target="_blank" rel="noopener" class="ui-lnk" :title="s.source_url">{{ s.domain || 'source' }}</a><template v-else>—</template><Info v-if="s.justification" :size="12" :stroke-width="2" class="inf" /></div><div class="d" :title="otherSite(s) ? `Site donné comme officiel par la recherche, mais son adresse ne contient pas « ${D.data.search.searched_name} »` : ''">{{ s.official_source ? (otherSite(s) ? "site d'une autre marque" : 'site officiel') : 'autre source' }}</div></td>
                                                    <td class="l"><div class="v"><span class="m-only">confiance </span>{{ s.confidence }}</div><div class="d" /></td>
                                                    <td class="l rq-used" :class="!s.owners.length && 'zero'">
                                                        <div class="v"><span class="m-only">fiche : </span><template v-if="s.owners.length"><template v-for="(o, k) in s.owners" :key="o.id">{{ k ? ', ' : '' }}<a :href="`/brands/${o.id}/edit`" target="_blank" class="ui-lnk">{{ o.name }}</a></template></template><template v-else>—</template></div>
                                                        <div class="d" />
                                                    </td>
                                                    <td :class="!t30(s)?.n && 'zero'" :title="t30Tip(s)"><div class="v"><span class="m-only">transferts 30 j : </span>{{ t30(s) ? nf(t30(s).n) : '…' }}</div><div class="d" /></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </section>
                        </div>
                    </template>
                </section>
            </div>

            <!-- ═══ Traitées ═══ -->
            <HandledTab v-else ref="handledEl" @reopened="afterAction([])" />
        </div>

        <AudioBar v-if="tab === 'pending'" :step="5" :marker="marker">
            <template #actions><button type="button" class="ui-btn" @click="backToName">Revenir au nom<span class="ui-kbd">0</span></button></template>
        </AudioBar>
        <UndoBar :text="UB.text" :action="UB.action" :kbd="UB.kbd" :tone="UB.tone" :lifted="!!player.item" @act="UB.act?.()" @close="UB.text = ''" />
        <BrandPicker v-model:open="palette.open" :brands="palette.brands" :error="palette.error" :query="palette.query" @pick="pickBrand" @create="onPaletteCreate" />
        <ShortcutSheet v-model:open="keysOpen" :groups="KEYS" />

        <!-- Récapitulatif du lot : le tableau défile, en-têtes collés ; le bouton reste visible dans le pied (D1) -->
        <DetailDialog v-model:open="R.open" :title="R.sent ? 'Lot envoyé' : `Associer ${plural(recapOn.length, 'demande', 'demandes')}`" :sub="R.sent ? `${plural(R.rows.filter((r) => r.state === 'done').length, 'associée', 'associées')} · ${plural(R.rows.filter((r) => r.state && r.state !== 'done').length, 'non faite', 'non faites')}` : recapSub" :on-key="recapKey">
            <table class="ui-table rc-t">
                    <thead><tr><th v-if="!R.sent" class="l rc-ck"><input type="checkbox" class="ck ui-check" :checked="recapOn.length === R.rows.length" :indeterminate.prop="recapOn.length > 0 && recapOn.length < R.rows.length" aria-label="Inclure toutes les demandes" @change="R.rows.forEach((r) => (r.on = $event.target.checked))" /></th><th class="l">Demande</th><th class="l" :title="recapMotif ? '' : 'Dessous : le motif de la proposition'">Marque</th><th class="l">{{ R.sent ? 'Autres noms ajoutés' : 'Autres noms à ajouter' }}</th><th>Appels</th><th v-if="R.sent" class="l">État</th></tr></thead>
                    <tbody>
                        <tr v-for="(r, i) in R.rows" :key="r.key" class="r-link" :class="[i === R.active && 'r-sel', !r.on && 'off']" @click="R.active = i">
                            <!-- Après l'envoi, un compte rendu : plus de cases (O5) -->
                            <td v-if="!R.sent" class="l rc-ck"><input v-model="r.on" type="checkbox" class="ck ui-check" :aria-label="`Inclure ${r.name}`" /></td>
                            <td class="l rc-w"><div class="lbl">{{ r.name }}</div><div v-if="recap2" class="sub">{{ r.heard ? `entendu ${r.heard}` : '' }}<template v-if="r.lot.heard && r.lot.listen?.quote"> · <button type="button" class="ui-lnk" @click.stop="playLot(r)">▶ « {{ r.lot.listen.quote }} »</button></template></div></td>
                            <!-- Motif sous la fiche quand il varie d'une ligne à l'autre (comme les candidates du dossier), sinon une fois dans le sous-titre -->
                            <td class="l rc-w"><div class="v">{{ r.lot.brand.name }}</div><div v-if="recap2" class="d">{{ recapEach(r) }}</div></td>
                            <td v-if="R.sent" class="l rc-al" :class="!r.aliases.length && 'zero'" :title="r.aliases.map((a) => a.name).join(', ')"><div class="v rc-sent" data-ui-ok>{{ r.aliases.map((a) => a.name).join(', ') || '—' }}</div></td>
                            <td v-else class="l rc-al"><div class="rq-chips" data-ui-ok><button v-for="a in r.aliases" :key="a.name" type="button" :title="a.name" class="ui-chip" :class="a.checked && 'on'" :disabled="R.sent" @click.stop="a.checked = !a.checked"><span class="cut">{{ a.name }}</span></button><span v-if="!r.aliases.length" class="ui-muted">—</span></div></td>
                            <td><div class="v">{{ nf(r.calls) }}</div><div v-if="recap2" class="d" /></td>
                            <td v-if="R.sent" class="l"><div class="v" :class="r.state === 'refused' ? 'ui-neg' : r.state === 'handled' && 'rc-other'">{{ STATE[r.state] ?? '—' }}</div><div v-if="recap2" class="d">{{ r.reason ?? '' }}</div></td>
                        </tr>
                    </tbody>
                </table>
            <!-- Pied : l'action à droite, comme les autres fenêtres (D11) -->
            <template #foot>
                <span v-if="!R.sent" class="ui-muted rc-h"><span class="ui-kbd">x</span> retirer la ligne</span>
                <button v-if="!R.sent" type="button" class="ui-btn primary rc-go" :disabled="R.busy || !recapOn.length" @click="applyLot">{{ R.busy ? 'Envoi…' : `Associer ${plural(recapOn.length, 'demande', 'demandes')}` }}<span class="ui-kbd">⌘↵</span></button>
                <button v-else type="button" class="ui-btn rc-go" @click="R.open = false">Fermer</button>
            </template>
        </DetailDialog>
    </AppLayout>
</template>

<style scoped>
/* Page en deux volets : la liste reste collée sous la barre du haut et défile seule ; le dossier défile avec la page */
.rq { --rq-top: var(--top-h); --rq-edge: 32px; }
.rq.split { gap: 16px; padding-bottom: 0; }
.rq.split .ui-head { margin-bottom: 0; }
.rq-split { margin: 0 -32px; }
.rq-l { position: sticky; top: var(--rq-top); align-self: start; height: calc(100vh - var(--rq-top)); display: flex; flex-direction: column; }
.with-player .rq-l { height: calc(100vh - var(--rq-top) - 56px); }
.rq-dz { overflow: visible; outline: 0; min-height: calc(100vh - var(--rq-top) - 90px); }
.rq-lh { flex: none; display: flex; flex-direction: column; gap: 10px; padding: 12px 16px 10px; }
/* Piles pleine largeur, filet au bord comme les rangées de la liste (une seule géométrie de sélection, D11) */
.rq-piles { display: flex; flex-direction: column; gap: 1px; margin: 0 -16px; }
.rq-pile { display: flex; align-items: center; justify-content: space-between; height: 30px; padding: 0 16px; border: 0; border-radius: 0; background: transparent; color: var(--tx-2); font: inherit; font-size: 13px; font-weight: 500; cursor: pointer; text-align: left; }
.rq-pile:not(.sk):hover { background: var(--bg-muted); color: var(--tx); }
.rq-pile.sk { cursor: default; }
.rq-pile.sk .ui-sk { margin: 0; height: 12px; width: 45%; } .rq-pile.sk .ui-sk.c { width: 22px; }
.rq-lt-sk { margin: 0; height: 12px; width: 110px; }
.rq-bar-sk { margin: 0; height: 30px; width: 260px; border-radius: 7px; }
.rq-pile.r-sel { background: var(--acc-bg); color: var(--acc-ink); }
.rq-pile.r-sel:hover { background: var(--acc-bg); }
.rq-pile .c, .ui-opt .c { color: var(--tx-3); font-weight: 400; font-variant-numeric: tabular-nums; }
.rq-pile.nil, .rq-pile.nil .c { color: var(--tx-4); }
.ui-opt .c { margin-left: auto; }
.rq-pmenu { position: relative; display: none; }
.rq-pbtn { width: 100%; }
.rq-pbtn .c { margin-left: auto; color: var(--tx-3); font-weight: 400; }
.rq-lt { flex: none; display: flex; align-items: center; gap: 12px; height: 34px; padding: 0 16px 0 14px; border-top: 1px solid var(--line); border-bottom: 1px solid var(--line); font-size: 12.5px; color: var(--tx-3); }
.rq-lt-sp { flex: 1; }
.rq-lt-t { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 500; color: var(--tx-2); }
.rq-all { display: inline-flex; align-items: center; gap: 10px; cursor: pointer; white-space: nowrap; }
.rq-lt .ui-lnk { display: inline-flex; align-items: center; gap: 5px; font-size: 12.5px; white-space: nowrap; }
.rq-rows { flex: 1; min-height: 0; overflow-y: auto; outline: 0; padding-bottom: 12px; }
.rq-row { display: flex; align-items: flex-start; gap: 10px; padding: 8px 16px 8px 14px; border-bottom: 1px solid var(--line); cursor: pointer; }
/* Survol : --bg-muted, celui des rangées des tableaux du kit (.r-link), des piles et des répliques (D7) */
@media (hover: hover) { .rq-row:not(.r-sel):hover { background: var(--bg-muted); } }
.rq-row .ck, .ck-sp { flex: none; width: 15px; height: 15px; margin: 2px 0 0; }
.rq-rt { flex: 1; min-width: 0; }
.rq-r1, .rq-r2 { display: flex; align-items: baseline; gap: 10px; }
.rq-r1 .lbl { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 500; line-height: 19px; }
.rq-r1 .n, .rq-r2 .age { flex: none; font-size: 12px; color: var(--tx-3); font-variant-numeric: tabular-nums; }
.rq-r2 .sub { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 12px; line-height: 16px; color: var(--tx-3); }
.rq-row.done .lbl { text-decoration: line-through; color: var(--tx-3); }
.rq-row.held .lbl { color: var(--tx-3); }
.rq-sk { box-sizing: border-box; height: 53px; display: flex; flex-direction: column; justify-content: center; gap: 8px; padding: 0 16px 0 39px; border-bottom: 1px solid var(--line); }
.rq-sk .ui-sk { margin: 0; height: 12px; } .rq-sk .ui-sk.short { width: 60%; }
.rq-empty { margin: 0; padding: 24px 16px; color: var(--tx-3); display: flex; flex-direction: column; align-items: flex-start; gap: 12px; }
.rq-empty p { margin: 0; }
.rq-msg { padding: 16px; }
.rq-new { display: block; width: 100%; padding: 8px 16px; text-align: left; border-bottom: 1px solid var(--line); border-radius: 0; }
.rq-skip { margin: 10px 16px; font-size: 12.5px; }
.ui-lnk .ui-kbd { margin-left: 6px; }

/* Dossier */
.rq-bar { top: var(--rq-top); padding: 0 var(--rq-edge) 0 24px; container-type: inline-size; }
/* Le principal ne descend jamais sous 200 px (libellé coupé « … » au-delà, touche toujours visible) */
.rq-pri { min-width: 200px; flex: 0 1 auto; justify-content: space-between; }
.rq-pri .cut, .cut { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rq-acts { margin-left: auto; display: flex; gap: 6px; flex: none; }
@container (max-width: 780px) {
    .rq-acts .bl { display: none; }
}
.rq-bar .ui-btn .ui-kbd { margin-left: 2px; }
.rq-hint { color: var(--tx-3); display: inline-flex; align-items: center; gap: 4px; white-space: nowrap; }
.rq-ro { color: var(--tx-2); font-weight: 500; }
/* Bas du dossier : la place du bandeau des actions (40 px + 16 px), pour qu'il ne cache jamais la fin du dossier (O5) */
.rq-body { display: flex; flex-direction: column; gap: 26px; padding: 20px var(--rq-edge) 80px 24px; }
.with-player .rq-body { padding-bottom: 132px; }
.rq-body.ro .rq-sec { opacity: 0.7; pointer-events: none; }
.rq-blank { display: flex; flex-direction: column; align-items: flex-start; gap: 12px; padding: 32px 24px; color: var(--tx-3); }
/* Message d'erreur du kit sur toute la largeur du dossier, comme sur /brands et dans la liste (N7) */
.rq-blank > .ui-alert { align-self: stretch; }
.rq-blank p { margin: 0; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.rq-hd { display: flex; flex-direction: column; gap: 6px; }
.rq-h2 { margin: 0; font-size: 20px; line-height: 28px; font-weight: 600; letter-spacing: -0.015em; overflow-wrap: anywhere; }
.rq-meta { margin: 0; color: var(--tx-3); font-size: 13px; }
.rq-meta b { color: var(--tx); font-weight: 500; }
.rq-quote { margin: 2px 0 0; display: flex; align-items: flex-start; gap: 8px; color: var(--tx-2); font-size: 13px; }
/* Bouton d'écoute du kit (.ui-btn.icon.sm, 26 px) : la citation et la touche centrées sur sa hauteur (D1) */
.rq-quote > span:not(.ui-kbd) { padding-top: 3px; line-height: 20px; }
.rq-quote .ui-kbd { flex: none; margin-top: 4px; }
.rq-quote .ui-btn { flex: none; }
.rq-chips { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.rq-hd .rq-hrow { margin-top: 4px; align-items: flex-start; }
.rq-hrow .rq-asl { line-height: 26px; }
.rq-hrow .rq-chips { flex: 1; min-width: 0; }
/* Appel montré dessous (« Ce qu'a dit le client ») : filet --acc sous sa date (D4) */
.ui-chip.cur .dt { text-decoration: underline 2px var(--acc); text-underline-offset: 4px; }
.h-sub { font-size: 12.5px; font-weight: 400; color: var(--tx-3); }
.ui-dlg-h4 { flex-wrap: wrap; align-items: center; }
.ui-dlg-h4 .ui-more { margin-left: auto; display: inline-flex; align-items: center; gap: 5px; border: 0; background: none; padding: 0; font: inherit; font-size: 12.5px; font-weight: 500; cursor: pointer; }
.rq-cand td.l:first-child, .rq-nums td.l:first-child, .rq-nums td.rq-used { white-space: normal; }
.ui-table.rq-cand th, .ui-table.rq-nums th { position: static; }
.rq-cand, .rq-nums { --edge-x: 14px; }
/* Candidates : largeurs fixes, Marque prend le reste ; rien ne pousse le tableau hors de sa carte (N2) */
.rq-cand { table-layout: fixed; }
/* Texte trop long : coupé « … » au bord de la case, une seule ligne montrée (la suite passe dessous, masquée : rien ne dépasse
   la case en largeur), comme les colonnes fixes de ListTable ; entier dans l'infobulle */
.rq-cand .clamp { min-width: 0; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 1; overflow: hidden; white-space: normal; word-break: break-all; }
.cn { display: flex; align-items: center; gap: 8px; min-width: 0; }
.cn .ui-tag { height: 18px; padding: 0 7px; font-size: 11px; flex: none; }
.cn .ui-kbd { flex: none; }
/* Colonnes à la même place d'une demande à l'autre : largeurs fixes, la première prend le reste (D14) */
/* Numéro : le numéro et le bouton Appeler (102 + 4 + 26 px, D3) */
.rq-cand th:nth-child(2) { width: 164px; } .rq-cand th:nth-child(3) { width: 222px; } .rq-cand th:nth-child(4) { width: 124px; }
/* Numéros trouvés : largeurs fixes, la colonne Fiche prend le reste ; les en-têtes ne bougent plus d'une demande à l'autre
   (« site d'une autre marque » élargissait Source, D2, N5). Numéro : touches, numéro et bouton (178 px) ; Source : « site d'une
   autre marque » (138 px) ; sous 600 px de dossier, le tableau défile */
.rq-nums { table-layout: fixed; min-width: 600px; }
.rq-nums th:nth-child(1) { width: 212px; } .rq-nums th:nth-child(2) { width: 166px; } .rq-nums th:nth-child(3) { width: 90px; } .rq-nums th:nth-child(5) { width: 116px; }
@media (max-width: 1320px) {
    /* Retraits de 11 px : les mêmes contenus dans des colonnes plus étroites, Fiche garde ~110 px à 1 280 (Numéro : 178 px de touches, numéro et bouton) */
    .rq-nums th:nth-child(1) { width: 206px; } .rq-nums th:nth-child(2) { width: 160px; } .rq-nums th:nth-child(3) { width: 84px; } .rq-nums th:nth-child(5) { width: 110px; }
}
/* Adresse trop longue : coupée « … » au bord de la case (une ligne montrée, la suite masquée dessous, comme les colonnes fixes
   de ListTable), entière dans l'infobulle du lien */
.rq-nums td:nth-child(2) .v { display: flex; align-items: baseline; min-width: 0; }
.rq-nums td:nth-child(2) .v a { min-width: 0; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 1; overflow: hidden; white-space: normal; word-break: break-all; }
.rq-nums td:nth-child(2) .v .inf { flex: none; align-self: center; }
.rq-nums td:nth-child(2) .d { overflow: hidden; text-overflow: ellipsis; }
.rq-nums .cn { flex-wrap: wrap; row-gap: 4px; }
/* Même hiérarchie que le tableau Marques (N3) : le nom ou le numéro de la rangée en --tx, les colonnes de texte en --tx-2 */
.rq-cand td.l:not(:first-child):not(.zero) .v, .rq-nums td:nth-child(3) .v { color: var(--tx-2); }
.cph { display: flex; align-items: baseline; gap: 4px; }
.cph .num { flex: 0 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; }
.cph .ui-btn { flex: none; align-self: flex-start; margin: -4px 0 -3px; }
.num { white-space: nowrap; font-variant-numeric: tabular-nums; }
.m-only { display: none; }
.rq-used .ui-lnk { font-weight: 500; }
.rq-nums td .d, .rq-nums td:not(.rq-used) .v { white-space: nowrap; }
/* Appeler : le bouton d'icône d'une rangée (.ui-btn.icon.sm), collé au numéro, comme Numéros et la page Marques (D5) */
.cn .call { flex: none; margin: -4px 0 -3px -4px; }
/* « n » puis le chiffre : deux touches serrées (2 px) dans la rangée espacée de 8 px (N1) */
.cn .kn { margin-right: -6px; }
.inf { display: inline-block; margin-left: 5px; vertical-align: -1px; color: var(--tx-4); }
.rq-cand .mute { color: var(--tx-4); }
.rq-cand .soft { color: var(--tx-3); }
/* Rangées à la hauteur de leur contenu (pastilles de 26 px) ; la zone de clic de 30 px de l'interrupteur déborde sans
   agrandir la rangée : même écart sous la section que sous les autres (D10) */
.rq-as { display: flex; flex-direction: column; gap: 8px; }
.rq-asr { display: flex; align-items: center; gap: 12px; min-height: 26px; font-size: 13px; }
.rq-asr .ui-switch { margin: -2px 0; }
.rq-asl { flex: none; width: 132px; color: var(--tx-3); }
/* Noms à ajouter : cases puis champ libre dessous ; libellé aligné sur la première ligne de cases */
.rq-asr.rq-top { align-items: flex-start; }
.rq-top .rq-asl { line-height: 26px; }
.rq-names { flex: 1; min-width: 0; display: flex; flex-direction: column; align-items: flex-start; gap: 6px; }
.rq-names > .ui-muted { line-height: 26px; }
.rq-extra { width: 480px; max-width: 100%; resize: vertical; }
.ck-l { padding-left: 144px; gap: 8px; cursor: pointer; color: var(--tx-2); }
.rq-said { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); gap: 20px; }
.rq-tr { display: flex; flex-direction: column; gap: 0; min-width: 0; }
/* Réplique : fond et filet dans les bords du contenu, coins carrés, comme la rangée choisie des tableaux (.r-sel, D13, N5) ;
   texte des répliques à la colonne des valeurs des faits (132 px + 12), « Agent / Client » retirés de 10 px par le filet */
.rq-line { display: grid; grid-template-columns: 122px minmax(0, 1fr); gap: 12px; margin: 0; padding: 3px 8px 3px 10px; border: 0; border-radius: 0; background: transparent; color: var(--tx-2); font: inherit; font-size: 13px; line-height: 20px; text-align: left; cursor: pointer; }
.rq-line:hover { background: var(--bg-muted); }
.rq-line .who { font-size: 12px; line-height: 20px; color: var(--tx-3); }
.rq-line.client { color: var(--tx); }
.rq-line.name { background: var(--acc-bg); box-shadow: inset 2px 0 0 var(--acc); }
.rq-full { align-self: flex-start; margin: 4px 0 0; font-size: 12.5px; }
.rq-cnav { margin-left: auto; display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 400; color: var(--tx-3); }
.ui-facts { --facts-lw: 132px; }
.ui-facts > div { gap: 12px; }
.ui-facts dd .ui-kbd { margin-left: 6px; vertical-align: 1px; }
/* Faits en segments insécables : la ligne ne se coupe qu'entre deux segments, le séparateur à la fin du segment (N10, O8) */
.ui-facts dd.segs span { white-space: nowrap; }
.ui-facts dd.segs span:not(:last-child)::after { content: '\a0· '; white-space: normal; }
.rq-f { display: flex; flex-direction: column; gap: 12px; max-width: 624px; }
@media (min-width: 601px) { .rq-f :deep(.kit-fr) { grid-template-columns: 132px minmax(0, 1fr); column-gap: 12px; } }
.rq-f #f-name { width: 480px; max-width: 100%; }
.rq-guard { font-size: 12.5px; color: var(--warn); }
.rq-type { width: 234px; max-width: 100%; }
.rq-num { display: flex; gap: 8px; width: 480px; max-width: 100%; }
.rq-num .ui-input { flex: 1; min-width: 0; }
.rq-fh { font-size: 12px; color: var(--tx-3); }
.rq-fl { display: inline-flex; align-items: center; height: 30px; }
.rq-sw { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; color: var(--tx-2); }
.rq-sw .ui-switch, .rq-asr .ui-switch { min-width: 28px; justify-content: flex-start; }

/* Récapitulatif du lot */
/* Retraits du tableau = ceux de l'en-tête et du pied de la fenêtre (20 px), P2, D9 */
.rc-t { --edge-x: 20px; }
/* En-têtes collés en haut du corps qui défile, à toutes les largeurs (le corps défile aussi en largeur) */
.ui-table.rc-t th { position: sticky; top: 0; }
.rc-t td.rc-w { white-space: normal; }
.rc-al .rq-chips { flex-wrap: nowrap; }
.rc-t tr.off td { color: var(--tx-4); }
.rc-t tr.off .ui-chip { opacity: 0.5; }
.rc-ck { width: 15px; }
.rc-t th.rc-ck { vertical-align: middle; }
.rc-t .rc-ck .ck { position: relative; top: 2px; }
.rc-al .rq-chips { gap: 4px; }
.rc-al .ui-chip { max-width: 320px; margin: -3.5px 0; }
/* Après l'envoi : les noms ajoutés en texte, à la largeur max des pastilles */
.rc-al .rc-sent { max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
/* Pastilles de 26 px dans une ligne de 19 px : centrées sur la ligne de texte de la rangée (T7, D3) */
.rc-al .ui-chip .cut { min-width: 0; }
.rc-t .rc-other { color: var(--tx-2); }
.rc-h { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; }
.rc-go { margin-left: auto; }
.sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }

/* Transcription puis faits, l'un sous l'autre tant que le dossier n'a pas la place de les mettre côte à côte sans couper
   un fait sur deux lignes (N20) */
@media (max-width: 1600px) {
    .rq-said { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 1320px) {
    .rq { --rq-edge: 24px; }
    .rq-split { margin: 0 -24px; }
}
/* Téléphone : étiquette « Appels » ou « Semblables » au-dessus de ses pastilles, comme FormRow (N9) */
@media (max-width: 600px) {
    .rq-hrow .rq-asl { flex-basis: 100%; width: auto; line-height: 20px; }
    .rq-hd .rq-hrow { gap: 4px; }
    /* « plus ancienne » au retrait de la page, comme le lien de la page Marques (D11) */
    .rq .ui-head-aside { margin-left: 0; }
}
/* Téléphone : la liste, puis le dossier en plein écran ; barre de décision collée en bas ; ni lot ni touches */
@media (max-width: 900px) {
    .rq-split { margin: 0 -14px; }
    .hide-m, .rq .ui-kbd, .rq-lt .ui-lnk, .rq-all, .rq-hint, .ck-sp { display: none !important; }
    .rq-piles { display: none; }
    .rq-pmenu { display: block; }
    .rq-l { position: static; height: auto; }
    .rq-rows { overflow: visible; }
    .rq-dz { display: none; min-height: 0; }
    .m-dz .rq-l { display: none; }
    .m-dz .rq-dz { display: block; }
    /* Barre du bas sur deux rangées : le bouton principal seul sur toute la largeur, puis retour et actions secondaires qui se
       partagent la rangée ; 16 px de marge de chaque côté (D1, O4) */
    .rq-bar { position: fixed; top: auto; bottom: 0; left: 0; right: 0; z-index: 30; flex-wrap: wrap; gap: 8px 6px; padding: 8px 16px; min-height: 56px; border-top: 1px solid var(--line); border-bottom: 0; container-type: normal; }
    .with-player .rq-bar { bottom: 104px; }
    .rq-pri { flex: 1 0 100%; min-width: 0; justify-content: center; }
    .rq-back { order: 1; }
    .rq-acts { order: 2; flex: 1; min-width: 0; margin-left: 0; }
    .rq-acts .ui-btn { flex: 1 1 auto; min-width: 0; justify-content: center; padding: 0 8px; }
    .rq-body { padding: 16px 14px 140px; }
    /* Candidates et numéros trouvés en rangées empilées : nom ou numéro sur la première ligne, le reste dessous (N5, D7) */
    .rq-cand, .rq-nums, .rq-cand tbody, .rq-nums tbody { display: block; }
    .rq-nums { min-width: 0; }
    .rq-cand thead, .rq-nums thead { display: none; }
    .rq-cand tr, .rq-nums tr { display: flex; flex-wrap: wrap; gap: 4px 16px; padding: 10px 14px; border-bottom: 1px solid var(--line); }
    .rq-cand tr:last-child, .rq-nums tr:last-child { border-bottom: 0; }
    .ui-table.rq-cand td, .ui-table.rq-nums td { display: block; width: auto; padding: 0; border: 0; text-align: left; background: transparent; box-shadow: none; }
    .ui-table.rq-cand td:first-child, .ui-table.rq-nums td:first-child { flex-basis: 100%; }
    .rq-cand tr.r-sel { background: var(--acc-bg); box-shadow: inset 2px 0 0 var(--acc); }
    .rq-cand td .d:empty, .rq-nums td .d:empty { display: none; }
    .m-only { display: inline; }
    .rq-asr { flex-wrap: wrap; }
    .ck-l { padding-left: 0; }
    .rq-lh { padding: 12px 14px 10px; }
    .ui-facts { --facts-lw: 110px; }
    .rq-line { grid-template-columns: 100px minmax(0, 1fr); }
    .rq-asl { width: 110px; }
}
</style>
