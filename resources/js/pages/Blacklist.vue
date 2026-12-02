<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import { ChevronDown, ChevronRight, Pause, Play, Plus } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import CallSheet from '@/components/calls/CallSheet.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import AudioBar from '@/components/kit/AudioBar.vue'
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue'
import CopyButton from '@/components/kit/CopyButton.vue'
import FilterPills from '@/components/kit/FilterPills.vue'
import FormRow from '@/components/kit/FormRow.vue'
import Notice from '@/components/kit/Notice.vue'
import ListPager from '@/components/kit/ListPager.vue'
import ScrollBox from '@/components/kit/ScrollBox.vue'
import SearchField from '@/components/kit/SearchField.vue'
import TextArea from '@/components/kit/TextArea.vue'
import TextField from '@/components/kit/TextField.vue'
import UndoBar from '@/components/kit/UndoBar.vue'
import { pushKeys } from '@/components/kit/keys'
import { useFilters } from '@/composables/useFilters'
import { useUrlParam, writeParam } from '@/composables/useUrlParam'
import { close as closePlayer, isOn, play as playItem, player } from '@/composables/useAudioPlayer'
import { OUTCOMES, agentFull, formatDuration, formatPhone, longDateTime } from '@/lib/calls'
import { xsrfToken } from '@/lib/csrf'
import { normalizeFr, splitNumbers } from '@/lib/phone'

/**
 * Liste noire : ce numéro est-il inscrit, depuis quand, pourquoi ; a-t-il appelé depuis son inscription (suivi des SMS
 * « URGENT ») ; inscrire un ou mille numéros ; corriger l'origine ou la note ; retirer, en sachant ce que cela change.
 * Plan et décisions : docs/refonte/blacklist/plan.md et revues.md. Un numéro inscrit n'est pas bloqué : il est
 * prioritaire, jamais transféré à une marque, et chaque appel décroché ou rejeté déclenche un SMS.
 */
const props = defineProps({
    today: { type: String, required: true },
    // Fiche d'un appel (CallSheet), comme la page Appels : centres et prénoms des agents
    centers: { type: Array, default: () => [] },
    agentNames: { type: Object, default: () => ({}) },
})

// ─── Formats ──────────────────────────────────────────────────────────────────
const TZ = 'Europe/Paris'
const nf = (n) => (n == null ? '—' : Number(n).toLocaleString('fr-FR'))
const plural = (n, one, many) => `${nf(n)} ${n > 1 ? many : one}`
// « 12 oct. », l'année seulement si ce n'est pas l'année en cours (comme Appels, Sources : « 3 mars 2024 »)
const THIS_YEAR = new Date().toLocaleDateString('fr-FR', { timeZone: TZ, year: 'numeric' })
const dateFr = (iso) => {
    if (!iso) return '—'
    const y = new Date(iso).toLocaleDateString('fr-FR', { timeZone: TZ, year: 'numeric' })
    return new Date(iso).toLocaleDateString('fr-FR', { timeZone: TZ, day: 'numeric', month: 'short', ...(y !== THIS_YEAR ? { year: 'numeric' } : {}) })
}
const timeFr = (iso) => new Date(iso).toLocaleTimeString('fr-FR', { timeZone: TZ, hour: '2-digit', minute: '2-digit' })
const dateTimeFr = (iso) => (iso ? `${dateFr(iso)} ${timeFr(iso)}` : '—')
const dur = (s) => (Number(s) > 0 ? formatDuration(s) : '—')
// Numéro dans une adresse : sans « + » (lu comme une espace), forme nationale
const urlNumber = (e164) => (e164 ? `0${String(e164).replace(/^\+33/, '')}` : '')
const callsLink = (e164, first) => `/calls?${new URLSearchParams({ caller: e164, period: 'custom', from: first || props.today, to: props.today })}`

async function api(url, method = 'GET', body = null) {
    const r = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken() },
        body: body ? JSON.stringify(body) : null,
    })
    const j = await r.json().catch(() => null)
    if (r.status === 422) {
        const e = new Error(j?.message ?? 'données refusées')
        e.fields = Object.fromEntries(Object.entries(j?.errors ?? {}).map(([k, v]) => [k, v[0]]))
        throw e
    }
    if (!r.ok || !j) throw new Error(`HTTP ${r.status}`)
    return j
}

// ─── Liste (filtres, tri et page dans l'adresse) ──────────────────────────────
const SORT_ASC = ['numero', 'origine', 'note']
const { filters: f } = useFilters({ q: '', source: [], note: [], sort: 'dernier', dir: 'desc', page: 1, per_page: 50 }, () => load(), 250)
const L = reactive({ data: null, loading: false, error: null })
let req = 0
async function load() {
    const id = ++req
    L.loading = true
    try {
        const p = { q: f.q, source: f.source.join(','), note: f.note.join(','), sort: f.sort, dir: f.dir, page: f.page, per_page: f.per_page }
        const j = await api(`/data/blacklists?${new URLSearchParams(Object.entries(p).filter(([, v]) => v !== '' && v != null))}`)
        if (id !== req) return
        L.data = j
        L.error = null
        if (j.page !== f.page) f.page = j.page
    } catch (e) {
        if (id === req) L.error = e.message
    } finally {
        if (id === req) L.loading = false
    }
}
// Un nouveau filtre, un nouveau tri ou un autre nombre de lignes repart de la première page
watch(() => [f.q, f.source.join(','), f.note.join(','), f.sort, f.dir, f.per_page], () => (f.page = 1))

const FIELDS = [
    { k: 'source', label: 'Origine', opt: 'origins' },
    { k: 'note', label: 'Note', opt: 'notes', search: true },
]
const pillOptions = computed(() => ({ origins: L.data?.options.origins ?? [], notes: L.data?.options.notes ?? [] }))

// Colonnes à largeur fixe (table-layout: fixed, largeurs dans le style : .bl col.k-…) : elles restent au même endroit quels
// que soient la recherche et les filtres ; la Note prend le reste. gs : début d'un groupe (filet devant), ge : dernière
// colonne avant un groupe.
const COLS = [
    { k: 'numero', label: 'Numéro', l: true, ge: true, tip: "Numéro de l'appelant inscrit" },
    // Dernier appel juste après le numéro : la colonne du tri par défaut, lisible sans défiler sur téléphone
    { k: 'dernier', label: 'Dernier appel', gs: true, tip: "Appel le plus récent depuis l'inscription ; « rejeté » : arrivé sur un numéro inactif (heure de la dernière tentative)" },
    // Rejetés avant Appels : les deux colonnes Appels se suivent de part et d'autre du filet (depuis l'inscription | au total),
    // et le total n'est jamais lu à côté des rejets, qu'il ne compte pas (finition, tour 2 : N6, O5)
    { k: 'rejetes', label: 'Sur numéro inactif', tip: "Sur numéro inactif : appels de ce numéro arrivés sur un de nos numéros inactifs (rejetés) depuis son inscription ; les tentatives répétées à moins de 5 min comptent une fois" },
    { k: 'appels', label: 'Appels', ge: true, tip: 'Appels reçus de ce numéro depuis son inscription, tests exclus' },
    { k: 'total', label: 'Appels', gs: true, ge: true, tip: "Appels reçus de ce numéro depuis toujours, avant l'inscription compris, tests exclus ; appels sur numéro inactif non compris" },
    { k: 'inscrit', label: 'Inscrit le', gs: true },
    { k: 'origine', label: 'Origine', l: true, tip: 'Qui a fourni le numéro' },
    { k: 'note', label: 'Note', l: true },
]
const GROUPS = [
    { label: '', span: 1 },
    { label: "Depuis l'inscription", span: 3, gs: true },
    { label: 'Au total', span: 1, gs: true },
    { label: '', span: 3, gs: true },
]
const colCls = (c) => [c.l && 'l', c.gs && 'gs', c.ge && 'ge', `c-${c.k}`]
const C = Object.fromEntries(COLS.map((c) => [c.k, c]))
function sortBy(k) {
    if (f.sort === k) f.dir = f.dir === 'asc' ? 'desc' : 'asc'
    else Object.assign(f, { sort: k, dir: SORT_ASC.includes(k) ? 'asc' : 'desc' })
}

// Sous-titre : inscriptions (lignes, réparties par origine) et numéros distincts quand un numéro est inscrit deux fois ;
// « ont appelé » compte des numéros distincts. Le reste des origines est un nombre d'inscriptions, comme les deux premières.
// En trois morceaux : la répartition par origine (split) est masquée sur téléphone (elle reste lisible dans la pastille Origine).
// Numéro cherché et non inscrit : pas de sous-titre, le message dans la carte le dit.
const subtitle = computed(() => {
    const d = L.data
    if (!d || notFound.value) return { a: '', split: '', b: '' }
    // Liste vide : la carte le dit (« Aucun numéro inscrit. »), le sous-titre ne le répète pas
    if (!d.total) return { a: '', split: '', b: '' }
    const o = d.origins_in_list
    const head = o.length > 3 ? o.slice(0, 2) : o
    const rest = o.slice(head.length).reduce((n, x) => n + x.count, 0)
    const split = o.length > 1 ? ` (${head.map((x) => `${x.label} ${nf(x.count)}`).join(', ')}${rest ? `, ${nf(rest)} autres` : ''})` : ''
    const two = d.numbers < d.total
    const a = two ? plural(d.total, 'inscription', 'inscriptions') : plural(d.total, 'numéro', 'numéros')
    // A rappelé : un appel depuis son inscription, reçu ou sur un numéro inactif ; ceux qui n'ont appelé que des numéros
    // inactifs sont nommés, pour que le compte de la colonne Appels s'explique
    const n = d.active_numbers
    const act = n === 0 ? "aucun n'a rappelé" : n === 1 ? '1 a rappelé' : `${nf(n)} ont rappelé`
    const ro = d.rejected_only_numbers ?? 0
    const only = !ro ? '' : ro === n ? ' (seulement sur des numéros inactifs)' : `, dont ${nf(ro)} seulement sur des numéros inactifs`
    return { a, split, b: `${two ? ` pour ${plural(d.numbers, 'numéro', 'numéros')}` : ''} · ${act}${only}` }
})
// Défilement horizontal du tableau (sous 1 320 px) : ombre de la colonne figée, fondu à droite tant qu'il en reste (comme le kit)
const box = ref(null)
const scrolled = ref(false)
const more = ref(false)
function onScroll() {
    const b = box.value
    if (!b) return
    scrolled.value = b.scrollLeft > 0
    more.value = b.scrollLeft + b.clientWidth < b.scrollWidth - 1
    measureNote()
}
let ro = null
watch(box, (b, old) => {
    old?.removeEventListener('scroll', onScroll)
    ro?.disconnect()
    if (!b) return
    b.addEventListener('scroll', onScroll, { passive: true })
    ro = new ResizeObserver(onScroll)
    ro.observe(b)
    if (b.firstElementChild) ro.observe(b.firstElementChild)
    onScroll()
})
// Note : coupée à la largeur réelle de sa colonne (mesurée à chaque changement de taille), un seul mécanisme de coupe,
// « … » jamais précédé d'une espace. Le style coupe aussi (ellipsis) mais n'a plus rien à couper.
// v : relance la coupe quand la police web est chargée (les mesures du canevas changent, pas la largeur)
const noteFit = reactive({ w: 0, font: '', v: 0 })
function measureNote() {
    const th = box.value?.querySelector('th.c-note')
    const v = box.value?.querySelector('td.c-note .v')
    if (!th || !v) return
    const cs = getComputedStyle(v.parentElement)
    noteFit.w = th.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight) - 1
    // Le raccourci « font » est vide quand une propriété de police n'y tient pas (chiffres tabulaires) : recomposé
    const fs = getComputedStyle(v)
    noteFit.font = `${fs.fontStyle} ${fs.fontWeight} ${fs.fontSize} ${fs.fontFamily}`
}
let cv = null
function fitText(t, w, font) {
    // (4e argument, noteFit.v, passé par le gabarit : seulement pour relancer le calcul)
    if (!t || !(w > 0) || !font) return t
    cv ??= document.createElement('canvas').getContext('2d')
    cv.font = font
    if (cv.measureText(t).width <= w) return t
    let lo = 0
    let hi = t.length
    while (lo < hi) {
        const m = (lo + hi + 1) >> 1
        if (cv.measureText(`${t.slice(0, m).trimEnd()}…`).width <= w) lo = m
        else hi = m - 1
    }
    return `${t.slice(0, lo).trimEnd()}…`
}
watch(() => L.data, () => nextTick(measureNote))
function onFonts() {
    measureNote()
    noteFit.v++
}
// Recherche : le curseur y est à l'ouverture, seulement avec une souris (sur téléphone, le clavier cacherait la liste)
const finePointer = typeof window !== 'undefined' && !!window.matchMedia?.('(pointer: fine)').matches
const lastPage = computed(() => (L.data ? Math.max(1, Math.ceil(L.data.total / L.data.per_page)) : 1))
// Pied de liste (kit/ListPager, comme Appels) : seulement quand la liste est là ; sous le plus petit choix, ListPager se masque lui-même
const PER_PAGES = [50, 100]
const showPager = computed(() => !!L.data?.items.length)
const goPage = (n) => n >= 1 && n <= lastPage.value && (f.page = n)
const filtered = computed(() => !!(f.source.length || f.note.length))
// Numéro cherché, valide et non inscrit (sans autre filtre) : « … n'est pas inscrit » et « L'inscrire »
const notFound = computed(() => (L.data && L.data.total === 0 && L.data.searched && !filtered.value ? L.data : null))

const search = ref(null)
function onEnter() {
    const d = L.data
    if (d?.searched && d.items.length === 1) openFiche(d.items[0])
    else if (notFound.value) openIns(notFound.value.searched)
}

// ─── Fiche d'un numéro ────────────────────────────────────────────────────────
const F = reactive({ open: false, id: null, number: '', data: null, error: null, mode: 'view', busy: false, err: null, errors: {}, form: { source: '', note: '' }, asking: null, confirm: false })
async function openFiche(row) {
    Object.assign(F, { open: true, id: row.id, number: row.phonenumber, data: null, error: null, mode: 'view', busy: false, err: null, errors: {}, asking: null, confirm: false })
    stopAudio()
    try {
        const j = await api(`/data/blacklists/${row.id}`)
        if (F.id === row.id) F.data = j
    } catch (e) {
        if (F.id === row.id) F.error = e.message
    }
}
watch(() => F.open, (o) => !o && stopAudio())
// La fiche ouverte est dans l'adresse (?numero=, numéro international) : un lien copié ou un rechargement la rouvre
const urlNumero = useUrlParam('numero', () => (F.open ? F.number : null))
const ficheTitle = computed(() => formatPhone(F.data?.phonenumber ?? F.number))
const facts = computed(() => {
    const d = F.data
    if (!d) return []
    const out = [
        ['Origine', d.source || '—'],
        ['Inscrit le', dateTimeFr(d.created_at)],
    ]
    if (d.updated_at && d.updated_at.slice(0, 16) !== d.created_at?.slice(0, 16)) out.push(['Modifié le', dateTimeFr(d.updated_at)])
    out.push(['Numéro international', d.phonenumber], ['ID', String(d.id)])
    return out
})
// Rangées « Depuis / Avant l'inscription » seulement quand les deux groupes sont là ; sinon le sous-titre suffit
const groupsOf = (c) => {
    const g = [
        { k: 'since', label: "Depuis l'inscription", rows: c.filter((x) => x.since) },
        { k: 'before', label: "Avant l'inscription", rows: c.filter((x) => !x.since) },
    ].filter((x) => x.rows.length)
    return g.length > 1 ? g : g.map((x) => ({ ...x, label: '' }))
}
const callGroups = computed(() => groupsOf(F.data?.calls ?? []))
const rejGroups = computed(() => groupsOf(F.data?.rejected ?? []))
// « Depuis l'inscription » part de la plus ancienne inscription du numéro (since) : quand ce n'est pas celle de la fiche
// (numéro inscrit deux fois), la date du calcul est écrite, pour ne pas la confondre avec « Inscrit le » juste au-dessus
const sinceOther = computed(() => {
    const d = F.data
    return !!(d?.since && d.created_at && new Date(d.since) < new Date(d.created_at) - 60000)
})
const sinceWord = computed(() => (sinceOther.value ? `depuis le ${dateFr(F.data.since)}` : "depuis l'inscription"))
const groupLabel = (k) => (sinceOther.value ? `${k === 'since' ? 'Depuis' : 'Avant'} le ${dateFr(F.data.since)}` : k === 'since' ? "Depuis l'inscription" : "Avant l'inscription")
// Attente : avant le décroché, accueil compris ; tout l'appel s'il n'est pas décroché (même calcul qu'Appels)
const waitOf = (c) => Math.max(0, (Number(c.total_duration) || 0) - (Number(c.duration_agent) || 0) - (Number(c.duration_transfer) || 0))
const TRANSFER_TIP = { backup: 'Transféré au Backup (service interne, 01 84 13 15 72)', brand: 'Transféré à la marque' }
// Même ordre que la liste : depuis l'inscription d'abord, le total ensuite et seulement s'il est plus grand
// Zéro s'écrit « aucun », comme dans la liste ; le sous-titre ne reprend pas le titre
const callsSub = computed(() => {
    const d = F.data
    if (!d?.calls_total) return 'aucun'
    const total = d.calls_total > d.calls_since ? ` · ${nf(d.calls_total)} au total` : ''
    return `${d.calls_since ? plural(d.calls_since, 'appel', 'appels') : 'aucun appel'} ${sinceWord.value}${total}${shownOf(d.calls.length, d.calls_total)}`
})
const rejSub = computed(() => {
    const d = F.data
    if (!d?.rejected_total) return 'aucun'
    const total = d.rejected_total > d.rejected_since ? ` · ${nf(d.rejected_total)} au total` : ''
    return `${d.rejected_since ? plural(d.rejected_since, 'appel', 'appels') : 'aucun appel'} ${sinceWord.value}${total}${shownOf(d.rejected.length, d.rejected_total)}`
})
// Tableau qui ne montre pas tout : « · les 10 plus récents » à la fin du sous-titre, comme « Appels de ce numéro » de la
// fiche d'un appel (CallSheet)
const shownOf = (n, total) => (n < total ? ` · les\u00a0${nf(n)}\u00a0plus\u00a0récents` : '')

// Modifier : origine et note seulement (changer le numéro = retirer puis inscrire, chacun avec ses effets)
function startEdit() {
    Object.assign(F, { mode: 'edit', err: null, errors: {}, form: { source: F.data.source ?? '', note: F.data.note ?? '' } })
}
async function saveEdit() {
    F.busy = true
    F.err = null
    F.errors = {}
    try {
        await api(`/data/blacklists/${F.id}`, 'PATCH', F.form)
        Object.assign(F.data, { source: F.form.source.trim() || null, note: F.form.note.trim() || null, updated_at: new Date().toISOString() })
        F.mode = 'view'
        say(`${ficheTitle.value} : enregistré`)
        load()
    } catch (e) {
        if (e.fields) F.errors = e.fields
        else F.err = e.message
    } finally {
        F.busy = false
    }
}

// Retirer : ConfirmDialog du kit, posée sur la fiche qui reste visible (comme « Retirer un provider » de Fournisseurs)
function askRemove() {
    Object.assign(F, { confirm: true, err: null })
}
const other = computed(() => F.data?.others?.[0] ?? null)
const otherLabel = (o) => [o.source, o.note].filter(Boolean).join(' · ') || 'sans origine ni note'
// Libellé court d'une inscription (« TelOn · TelOn VIP ») : espaces insécables, jamais coupé en deux ; un libellé long
// (note de 255 caractères au plus) garde ses espaces, sinon il sortirait de la confirmation au téléphone
const keep = (t) => (t.length <= 32 ? t.replace(/ /g, '\u00a0') : t)
// Numéro inscrit deux fois : on retire une inscription, pas le numéro (le titre et le bouton le disent, O1)
// Le numéro et le « ? » ne se coupent pas (espaces insécables) : jamais un « ? » seul en fin de titre
const removeTitle = computed(() => {
    const n = ficheTitle.value.replace(/ /g, '\u00a0')
    return other.value ? `Retirer l'inscription ${keep(otherLabel(F.data))} du ${n}\u00a0?` : `Retirer le ${n} de la liste noire\u00a0?`
})
const removeText = computed(() => {
    const d = F.data
    if (!d) return []
    const marked = (n, by) => (n === 1 ? `Son appel décroché marqué Liste noire${by} sortira d'À vérifier.` : `Ses ${nf(n)} appels décrochés marqués Liste noire${by} sortiront d'À vérifier.`)
    // Numéro inscrit deux fois : ses prochains appels ne changent pas, mais les appels marqués par cette inscription perdent leur marque
    if (other.value) {
        return [
            `Le numéro reste inscrit par l'autre inscription (${keep(otherLabel(other.value))}) : ses prochains appels restent traités comme aujourd'hui.`,
            d.calls_marked ? marked(d.calls_marked, ' par cette inscription') : '',
        ]
    }
    return [
        "Ses prochains appels ne seront plus prioritaires et pourront être transférés à une marque ; plus d'alerte SMS.",
        d.calls_total ? (d.calls_total === 1 ? "Son appel ne sera plus trouvé par le filtre Liste noire d'Appels." : `Ses ${nf(d.calls_total)} appels ne seront plus trouvés par le filtre Liste noire d'Appels.`) : '',
        d.calls_marked ? marked(d.calls_marked, '') : '',
        'Ses enregistrements pourront être supprimés par la purge habituelle.',
    ]
})
// Retour d'une action faite : UndoBar du kit, en bas au centre (un seul à la fois), comme Fournisseurs et Marques demandées.
// Sans action, il s'efface après 8 s ; avec une action, il reste jusqu'à sa croix ou au message suivant.
const UB = reactive({ text: '', action: '', tone: 'ok', act: null })
let ubTimer = null
function say(text, { action = '', tone = 'ok', act = null } = {}) {
    clearTimeout(ubTimer)
    Object.assign(UB, { text, action, tone, act })
    if (!action) ubTimer = setTimeout(() => (UB.text = ''), 8000)
}
// Retrait fait : la fiche se ferme, la liste se recharge, le retour en bas. Inscrit une fois : « L'inscrire à nouveau »
// (même origine, même note ; une nouvelle inscription, datée d'aujourd'hui : ce n'est pas un « Annuler », les appels
// passés gardent leur marque perdue). Inscrit deux fois : pas d'action (le numéro reste inscrit par l'autre inscription).
async function remove() {
    F.busy = true
    F.err = null
    try {
        await api(`/data/blacklists/${F.id}`, 'DELETE')
        const d = F.data
        const title = ficheTitle.value
        const dup = !!other.value
        Object.assign(F, { confirm: false, open: false })
        load()
        if (dup) say(`${title} : inscription ${otherLabel(d)} retirée`)
        else say(`${title} retiré de la liste noire`, { action: "L'inscrire à nouveau", act: () => reinscribe(d) })
    } catch (e) {
        F.err = e.message
    } finally {
        F.busy = false
    }
}
async function reinscribe(d) {
    const title = formatPhone(d.phonenumber)
    UB.text = ''
    try {
        await api('/data/blacklists', 'POST', { numbers: d.phonenumber, source: d.source ?? '', note: d.note ?? '' })
        load()
        say(`${title} inscrit à nouveau`)
    } catch (e) {
        say(`Impossible d'inscrire à nouveau le ${title}`, { tone: 'error', action: 'Réessayer', act: () => reinscribe(d) })
    }
}
// Une saisie n'est jamais perdue en silence (garde du kit, comme Fournisseurs) : Échap, voile ou croix demandent d'abord
// « Abandonner les modifications ? » (ConfirmDialog du kit). asking : ce que fait « Abandonner » (« view » : retour à la
// fiche ; « close » : fermer). La question passe par la pile des touches : Échap ne ferme qu'elle.
const editDirty = computed(() => F.mode === 'edit' && !!F.data && (F.form.source.trim() !== (F.data.source ?? '') || F.form.note.trim() !== (F.data.note ?? '')))
function ficheGuard() {
    if (F.busy) return false
    if (!editDirty.value) return true
    F.asking = 'close'
    return false
}
// Échap pendant une modification : retour à la fiche, sans la fermer ; ⌘ (Ctrl) + Entrée enregistre (comme Fournisseurs)
const MOD = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent) ? '⌘' : 'Ctrl'
const isSave = (e) => e.key === 'Enter' && (e.metaKey || e.ctrlKey)
function ficheKey(e) {
    if (F.mode === 'edit' && isSave(e)) return e.preventDefault(), saveEdit(), true
    if (e.key !== 'Escape' || F.busy || F.mode !== 'edit') return false
    cancelEdit()
    return true
}
const ficheAsking = computed({ get: () => !!F.asking, set: (v) => !v && (F.asking = null) })
function cancelEdit() {
    if (editDirty.value) F.asking = 'view'
    else F.mode = 'view'
}
function discardEdit() {
    const close = F.asking === 'close'
    Object.assign(F, { asking: null, mode: 'view', err: null, errors: {} })
    if (close) F.open = false
}

// ─── Écoute d'un enregistrement : le lecteur commun (composables/useAudioPlayer, barre kit/AudioBar en bas) ─────
function callItem(c, part) {
    const title = `${formatPhone(F.data?.phonenumber ?? F.number)} · ${dateTimeFr(c.called_at)}`
    const sub = [agentFull(c.agent_name, props.agentNames), c.brand_name].filter(Boolean).join(' · ')
    const item = (p) => ({ key: `${c.id}-${p}`, url: p === 'transfer' ? c.record_transfer : c.record_agent, title, sub: [sub, p === 'transfer' ? 'transfert' : 'partie agent'].filter(Boolean).join(' · '), callId: c.id })
    const agent = c.record_agent ? item('agent') : null
    const transfer = c.record_transfer ? item('transfer') : null
    if (agent && transfer) {
        agent.alt = { label: 'Transfert', item: transfer }
        transfer.alt = { label: 'Partie agent', item: agent }
    }
    return part === 'transfer' ? transfer : agent
}
const isPlaying = (c, part) => isOn(`${c.id}-${part}`)
// Résultat d'un appel : celui du serveur (CallController::outcome), mêmes mots que « Appels de ce numéro » de la fiche d'un appel
const resultOf = (c) => (c.outcome === 'pending' ? 'En cours' : c.no_total && c.outcome === 'kept' ? 'Décroché, durée totale non reçue' : OUTCOMES[c.outcome] ?? '—')

// ─── Fiche d'un appel, sur place (CallSheet, la fiche de la page Appels), par-dessus la fiche du numéro ─────────
// Dans l'adresse (?appel=) : un lien copié rouvre la fiche du numéro puis celle de l'appel
const CS = reactive({ open: false, id: null, title: 'Appel', sub: '' })
const openCallSheet = (id) => Object.assign(CS, { open: true, id, title: 'Appel', sub: '' })
const urlAppel = useUrlParam('appel', () => (CS.open ? CS.id : null))
function onCallLoaded(d) {
    const c = d.call
    CS.title = `${formatPhone(c.caller)}, ${longDateTime(c.called_at)}`
    CS.sub = [c.brand_name, agentFull(c.agent_name, props.agentNames), `n° ${c.id}`].filter(Boolean).join(' · ')
}
const play = (c, part) => playItem(callItem(c, part))
const stopAudio = () => closePlayer()

// ─── Inscrire des numéros ─────────────────────────────────────────────────────
const I = reactive({ open: false, numbers: '', source: '', note: '', busy: false, err: null, errors: {}, result: null, asking: false, snap: '' })
const insSnap = () => JSON.stringify([I.numbers.trim(), I.source.trim(), I.note.trim()])
// Texte collé, origine ou note changés depuis l'ouverture (et pas encore inscrits) : la fermeture demande confirmation
const insDirty = computed(() => I.open && !I.result && insSnap() !== I.snap)
function insGuard() {
    if (I.busy) return false
    if (!insDirty.value) return true
    I.asking = true
    return false
}
function insKey(e) {
    if (I.result || !isSave(e)) return false
    e.preventDefault()
    submitIns()
    return true
}
function discardIns() {
    I.asking = false
    I.open = false
}
const parsed = computed(() => splitNumbers(I.numbers))
// Indication sous Numéros (FormRow hint) : la consigne tant que rien n'est saisi, puis le compte
const counter = computed(() => {
    const { valid, invalid } = parsed.value
    if (!valid.length && !invalid.length) return 'Un par ligne, ou séparés par «\u00a0,\u00a0» ou «\u00a0;\u00a0»'
    return [plural(valid.length, 'numéro', 'numéros'), invalid.length && plural(invalid.length, 'ligne non reconnue', 'lignes non reconnues')].filter(Boolean).join(' · ')
})
// Note : le compte des caractères seulement à l'approche de la limite (255, la taille de la colonne)
const noteHint = (t) => (t.length >= 200 ? `${t.length} / 255` : '')
// Origines proposées : celles qui comptent au moins deux numéros (évite « Telon » à côté de « TelOn »)
const usualOrigins = computed(() => (L.data?.options.origins ?? []).filter((o) => o.count > 1).map((o) => o.value))
function openIns(number = '') {
    Object.assign(I, { open: true, numbers: number ? formatPhone(normalizeFr(number) ?? number) : '', busy: false, err: null, errors: {}, result: null, asking: false })
    I.snap = insSnap()
}
async function submitIns() {
    if (!parsed.value.valid.length || I.busy) return
    I.busy = true
    I.err = null
    I.errors = {}
    try {
        I.result = await api('/data/blacklists', 'POST', { numbers: I.numbers, source: I.source, note: I.note })
        load()
    } catch (e) {
        if (e.fields) I.errors = e.fields
        else I.err = e.message
    } finally {
        I.busy = false
    }
}
function again() {
    Object.assign(I, { numbers: '', result: null, err: null, errors: {}, asking: false })
    I.snap = insSnap()
}
// « 06 12 34 56 78 · TelOn · TelOn Blacklist » : origine et note de l'inscription existante, comme « Aussi inscrit » de la fiche
const existingLabel = (x) => [formatPhone(x.phonenumber), x.source || 'sans origine', x.note].filter(Boolean).join(' · ')
function openFromResult() {
    const one = I.result?.one
    if (!one) return
    I.open = false
    openFiche({ id: one.id, phonenumber: one.phonenumber })
}

// ─── Entrées par l'adresse : ?numero= (fiche, la plus ancienne inscription), ?inscrire= (fenêtre pré-remplie) ────
// « / » : la recherche (même raccourci qu'Appels et Numéros) ; une fenêtre ouverte prend les touches avant la page
let offKeys = null
function pageKey(e) {
    const t = e.target
    if (e.key !== '/' || e.metaKey || e.ctrlKey || e.altKey) return false
    if (t instanceof HTMLElement && (t.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName))) return false
    search.value?.focus()
    return true
}
onMounted(async () => {
    offKeys = pushKeys(pageKey)
    document.fonts?.ready.then(onFonts)
    document.fonts?.addEventListener?.('loadingdone', onFonts)
    const p = new URLSearchParams(window.location.search)
    if (p.has('inscrire')) openIns(p.get('inscrire') ?? '')
    if (urlAppel && /^\d+$/.test(urlAppel)) openCallSheet(Number(urlAppel))
    const numero = urlNumero
    if (numero) {
        const n = normalizeFr(numero) ?? normalizeFr(`+${numero.trim()}`)
        try {
            const j = n ? await api(`/data/blacklists?${new URLSearchParams({ q: n, sort: 'inscrit', dir: 'asc' })}`) : null
            if (j?.items.length) openFiche(j.items[0])
            // Pas inscrit : cherché dans la liste, qui le dit (« … n'est pas inscrit », « L'inscrire »)
            else {
                writeParam('numero', null)
                f.q = numero
            }
        } catch {
            writeParam('numero', null)
            f.q = numero
        }
    }
})
onBeforeUnmount(() => {
    ro?.disconnect()
    offKeys?.()
    document.fonts?.removeEventListener?.('loadingdone', onFonts)
    stopAudio()
})

// ─── États de la page, pour les captures et les contrôles (ui:shots, ui:check) : hors production seulement ──────
// Chaque état part de la page chargée ; aucun n'écrit en base (retrait, inscription et erreurs sont simulés).
if (import.meta.env.DEV) {
    const sleep = (ms) => new Promise((r) => setTimeout(r, ms))
    const until = async (ok, ms = 20000) => { for (let t = 0; !ok(); t += 50) { if (t > ms) throw new Error('état non atteint'); await sleep(50) } }
    const ready = () => until(() => L.data && !L.loading)
    // Filtre ou tri changé : attend le rechargement (filtres envoyés après 250 ms)
    const reload = async (change) => { await ready(); change(); await sleep(400); await ready(); await nextTick() }
    const ficheOf = async (pred, what) => {
        await ready()
        const r = L.data.items.find(pred)
        if (!r) throw new Error(`aucun numéro ${what} sur la première page`)
        openFiche(r)
        await until(() => F.data || F.error)
        await nextTick()
    }
    const ficheDup = () => ficheOf((r) => r.inscriptions > 1, 'inscrit deux fois')
    const STATES = {
        chargement: async () => { await ready(); Object.assign(L, { data: null, loading: true, error: null }); await nextTick() },
        erreur: async () => { await ready(); Object.assign(L, { data: null, loading: false, error: 'HTTP 500' }); await nextTick() },
        'erreur-rechargement': async () => { await ready(); L.error = 'HTTP 500'; await nextTick() },
        'liste-vide': async () => { await ready(); L.data = { ...L.data, items: [], total: 0, numbers: 0, active_numbers: 0, rejected_only_numbers: 0, origins_in_list: [], all: false, searched: null }; await nextTick() },
        'sans-resultat': () => reload(() => (f.q = 'zzqxw')),
        'non-inscrit': () => reload(() => (f.q = '0612345678')),
        recherche: () => reload(() => (f.q = 'huissier')),
        'filtre-origine': () => reload(() => (f.source = [L.data.options.origins[0].value])),
        'filtre-note': () => reload(() => (f.note = [L.data.options.notes[0].value])),
        'tri-appels': () => reload(() => Object.assign(f, { sort: 'appels', dir: 'desc' })),
        'page-2': () => reload(() => (f.page = 2)),
        '100-par-page': () => reload(() => (f.per_page = 100)),
        fiche: () => ficheOf((r) => r.calls_since > 0 && r.rejected_since > 0, 'avec appels et rejets'),
        'fiche-doublon': ficheDup,
        'fiche-sans-appel': async () => { await reload(() => Object.assign(f, { sort: 'total', dir: 'asc' })); await ficheOf((r) => !r.calls_total, 'sans appel') },
        'fiche-chargement': async () => { await ficheDup(); F.data = null; await nextTick() },
        'fiche-erreur': async () => { await ficheDup(); Object.assign(F, { data: null, error: 'HTTP 500' }); await nextTick() },
        modifier: async () => { await ficheDup(); startEdit(); await nextTick() },
        'modifier-abandon': async () => { await ficheDup(); startEdit(); F.form.note += ' (corrigée)'; F.asking = 'close'; await nextTick() },
        'inscrire-abandon': async () => { await ready(); openIns(); I.numbers = '06 12 34 56 78\n06 00 00 00 02'; I.asking = true; await nextTick() },
        'modifier-erreur': async () => { await ficheDup(); startEdit(); F.err = 'HTTP 500'; await nextTick() },
        confirmation: async () => { await ficheOf((r) => r.inscriptions === 1 && r.calls_total > 0, 'inscrit une fois avec appels'); askRemove(); await nextTick() },
        'confirmation-autre-inscription': async () => { await ficheDup(); askRemove(); await nextTick() },
        // Pire cas (aucun en base aujourd'hui) : l'inscription retirée a marqué des appels décrochés
        'confirmation-autre-inscription-marques': async () => { await ficheDup(); F.data.calls_marked = 2; askRemove(); await nextTick() },
        'confirmation-en-cours': async () => { await ficheOf((r) => r.inscriptions === 1, 'inscrit une fois'); askRemove(); F.busy = true; await nextTick() },
        'confirmation-erreur': async () => { await ficheDup(); askRemove(); F.err = 'HTTP 500'; await nextTick() },
        // Retour d'action simulé (aucune écriture en base)
        retire: async () => { await ready(); say(`${formatPhone(L.data.items[0].phonenumber)} retiré de la liste noire`, { action: "L'inscrire à nouveau", act: () => {} }); await nextTick() },
        'retire-autre-inscription': async () => { await ficheDup(); const d = F.data; F.open = false; say(`${formatPhone(d.phonenumber)} : inscription ${otherLabel(d)} retirée`); await nextTick() },
        enregistre: async () => { await ficheDup(); say(`${ficheTitle.value} : enregistré`); await nextTick() },
        inscrire: async () => { await ready(); openIns(); await nextTick() },
        'inscrire-saisie': async () => { await ready(); openIns(); Object.assign(I, { numbers: '06 12 34 56 78\n+33 6 00 00 00 02\n0612\nabc', source: 'TelOn', note: 'Envoi de SMS URGENT' }); await nextTick() },
        'inscrire-en-cours': async () => { await ready(); openIns('0612345678'); I.busy = true; await nextTick() },
        'inscrire-erreur': async () => { await ready(); openIns('0612345678'); I.err = 'HTTP 500'; await nextTick() },
        'inscrire-resultat': async () => { await ready(); openIns(); I.result = { created: 3, created_numbers: ['+33612345678', '+33600000002', '+33700000003'], already_exists: 2, existing: L.data.items.slice(0, 2).map((r) => ({ phonenumber: r.phonenumber, source: r.source, note: r.note })), duplicates_in_batch: 1, invalid: ['0612', 'abc'], one: null }; await nextTick() },
        'inscrire-resultat-un': async () => { await ready(); openIns(); const r = L.data.items[0]; I.result = { created: 0, already_exists: 1, existing: [{ phonenumber: r.phonenumber, source: r.source, note: r.note }], duplicates_in_batch: 0, invalid: [], one: { id: r.id, phonenumber: r.phonenumber, existed: true } }; await nextTick() },
        // Fiche d'un appel ouverte depuis « Ses appels » (CallSheet, par-dessus la fiche du numéro)
        'fiche-appel': async () => { await ficheOf((r) => r.calls_since > 0, 'avec appels'); openCallSheet(F.data.calls[0].id); await until(() => CS.title !== 'Appel'); await sleep(300) },
        lecteur: async () => {
            await ficheOf((r) => r.calls_since > 1, 'avec appels')
            const c = F.data.calls.find((x) => x.record_agent)
            if (!c) throw new Error('aucun enregistrement dans la fiche')
            play(c, 'agent')
            await sleep(300)
        },
    }
    // Déclarés sur l'adresse nue seulement : chaque état part de la liste par défaut (les autres adresses ne les rejouent pas)
    onMounted(() => {
        if (window.location.search) return
        window.__uiStates = Object.keys(STATES)
        window.__uiSetState = (name) => STATES[name]()
    })
    onBeforeUnmount(() => {
        delete window.__uiStates
        delete window.__uiSetState
    })
}
load()
</script>

<template>
    <Head title="Liste noire" />
    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <h1 class="ui-h1">Liste noire</h1>
                <div class="ui-head-aside">
                    <button type="button" class="ui-btn primary" data-shot="inscrire" @click="openIns(notFound?.searched || '')">
                        <Plus :size="15" :stroke-width="2.2" /><span class="long">Inscrire des numéros</span><span class="short">Inscrire</span>
                    </button>
                </div>
            </div>

            <div class="bar">
                <SearchField ref="search" v-model="f.q" :autofocus="finePointer" kbd="/" placeholder="Numéro, origine ou note" label="Rechercher un numéro, une origine ou une note" @enter="onEnter" />
                <FilterPills :filters="f" :fields="FIELDS" :options="pillOptions" :duration="false" />
            </div>

            <!-- ═══ Numéros inscrits ═══ -->
            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">Numéros inscrits</h2>
                    <span class="ui-sec-sub">{{ subtitle.a }}<span class="split">{{ subtitle.split }}</span>{{ subtitle.b }}</span>
                </div>
                <!-- Rechargement en échec : la liste affichée reste, le message au-dessus -->
                <Notice v-if="L.error && L.data" class="reload-err" tone="error" text="Impossible de recharger la liste." action="Réessayer" :busy="L.loading" :closable="false" :title="`Réponse du serveur : ${L.error}`" @act="load" />
                <!-- Erreur : le message et Réessayer seuls, sans carte ni pied (comme Appels, Live et Service) ; la réponse du serveur en infobulle -->
                <Notice v-if="L.error && !L.data" tone="error" text="Impossible de charger la liste." action="Réessayer" :busy="L.loading" :closable="false" :title="`Réponse du serveur : ${L.error}`" @act="load" />
                <!-- Liste vide, sans résultat, numéro non inscrit : les en-têtes restent, le message dans une rangée (td.empty du
                     thème), comme ListTable et Appels -->
                <div v-else class="ui-card" :class="L.loading && L.data && 'ui-dim'">
                    <div class="ui-twrap" :class="more && 'more'">
                        <div ref="box" class="ui-tscroll">
                            <table class="ui-table pin grouped bl" :class="scrolled && 'scrolled'" data-shot-click="tr.r-link >> nth=1" :data-shot="L.data?.items.length ? 'fiche' : null">
                                <colgroup><col v-for="c in COLS" :key="c.k" :class="`k-${c.k}`" /></colgroup>
                                <thead>
                                    <tr class="grp">
                                        <th v-for="(g, i) in GROUPS" :key="i" :colspan="g.span" :class="[g.label && 'g', g.gs && 'gs', i === 0 && 'ge l']">{{ g.label }}</th>
                                    </tr>
                                    <!-- En-têtes sur deux lignes au plus (th.w2 du thème) : « Sur numéro inactif » garde une colonne de chiffres étroite -->
                                    <tr>
                                        <th v-for="c in COLS" :key="c.k" class="sortable w2" :class="[...colCls(c), f.sort === c.k && 'sorted']" :title="c.tip" @click="sortBy(c.k)">
                                            {{ c.label }}<ChevronDown v-if="f.sort === c.k" :size="12" :stroke-width="2.4" class="sort-i" :class="f.dir === 'asc' && 'up'" />
                                        </th>
                                    </tr>
                                </thead>
                                <!-- Chargement : une barre par case (filets des groupes gardés), rangée de la hauteur des vraies -->
                                <tbody v-if="!L.data"><tr v-for="n in 10" :key="n" class="r-plain"><td v-for="c in COLS" :key="c.k" :class="colCls(c)"><div class="ui-sk" /></td></tr></tbody>
                                <tbody v-else-if="!L.data.items.length">
                                    <tr class="r-plain">
                                        <!-- Les faits d'abord, l'action en dernier ; chaque séparateur collé au morceau qui le suit -->
                                        <td v-if="notFound" :colspan="COLS.length" class="l empty"><div class="nf">
                                            <span class="nf-t">{{ formatPhone(notFound.searched) }} n'est pas inscrit</span>
                                            <span v-if="notFound.searched_calls" class="nf-p"><span class="sep">·</span><a :href="callsLink(notFound.searched, notFound.searched_first)" class="ui-more">{{ notFound.searched_calls === 1 ? 'son appel' : `ses ${nf(notFound.searched_calls)} appels` }}<ChevronRight :size="14" :stroke-width="2" /></a></span>
                                            <span v-if="notFound.searched_rejects" class="nf-p"><span class="sep">·</span>{{ plural(notFound.searched_rejects, 'appel', 'appels') }} sur numéro inactif</span>
                                            <span v-if="!notFound.searched_calls && !notFound.searched_rejects" class="nf-p"><span class="sep">·</span>aucun appel de ce numéro</span>
                                            <button type="button" class="ui-btn nf-b" @click="openIns(notFound.searched)">L'inscrire</button>
                                        </div></td>
                                        <td v-else :colspan="COLS.length" class="l empty">{{ L.data.all ? 'Aucun numéro avec ces filtres.' : 'Aucun numéro inscrit.' }}</td>
                                    </tr>
                                </tbody>
                                <tbody v-else>
                                    <tr v-for="r in L.data.items" :key="r.id" class="r-link" @click="openFiche(r)">
                                        <td :class="colCls(C.numero)" :title="r.phonenumber"><span class="lbl">{{ formatPhone(r.phonenumber) }}</span><span v-if="r.inscriptions > 1" class="dup">inscrit {{ r.inscriptions }} fois</span></td>
                                        <td :class="[colCls(C.dernier), !r.last_at && 'zero']"><div class="v"><span v-if="r.last_kind === 'rejet'" class="kind">rejeté · </span>{{ dateTimeFr(r.last_at) }}</div></td>
                                        <td :class="[colCls(C.rejetes), !r.rejected_since && 'zero']"><div class="v">{{ nf(r.rejected_since) }}</div></td>
                                        <td :class="[colCls(C.appels), !r.calls_since && 'zero']"><div class="v">{{ nf(r.calls_since) }}</div></td>
                                        <td :class="[colCls(C.total), !r.calls_total && 'zero']"><div class="v">{{ nf(r.calls_total) }}</div></td>
                                        <td :class="colCls(C.inscrit)"><div class="v">{{ dateFr(r.created_at) }}</div></td>
                                        <td :class="[colCls(C.origine), !r.source && 'zero']" :title="r.source || ''" data-ui-ok><div class="v cut">{{ r.source || '—' }}</div></td>
                                        <td :class="[colCls(C.note), !r.note && 'zero']" :title="r.note || ''" data-ui-ok><div class="v cut">{{ fitText(r.note, noteFit.w, noteFit.font, noteFit.v) || '—' }}</div></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <!-- Pied de liste du kit, sous le tableau, dans la carte (comme Appels) -->
                    <ListPager v-if="showPager" :page="L.data.page" :last-page="lastPage" :total="L.data.total" :per-page="L.data.per_page" :per-pages="PER_PAGES" @page="goPage" @per-page="(n) => (f.per_page = n)" />
                </div>
            </section>
        </div>

        <!-- ═══ Fiche d'un numéro ═══ -->
        <DetailDialog v-model:open="F.open" :title="ficheTitle" :sub="F.data?.note || ''" fit wide link :guard="ficheGuard" :on-key="ficheKey">
            <!-- Sous 900 px, le kit passe ces actions sous le titre -->
            <template v-if="F.data && F.mode === 'view'" #actions>
                <button type="button" class="ui-btn" @click="startEdit">Modifier</button><button type="button" class="ui-btn" @click="askRemove">Retirer</button>
            </template>

            <!-- Lecture (et la confirmation posée dessus) : largeur du tableau des appels ; Modifier : celle d'Inscrire (560 px) -->
            <div :class="F.mode !== 'edit' && 'fw'">
            <div v-if="F.error" class="ui-dlg-flat" :title="`Réponse du serveur : ${F.error}`"><Notice tone="error" text="Impossible de charger cette fiche." action="Réessayer" :closable="false" @act="openFiche({ id: F.id, phonenumber: F.number })" /></div>
            <div v-else-if="!F.data" class="ui-dlg-flat">
                <div class="sk-facts"><div v-for="n in 5" :key="n" class="ui-sk" /></div>
                <div class="ui-sk sk-table" />
            </div>

            <!-- Lecture -->
            <div v-else-if="F.mode === 'view'" class="ui-dlg-flat">
                <!-- Téléphone : libellé au-dessus de la valeur (« Numéro international » sur une ligne), comme la fiche d'un numéro -->
                <dl class="ui-facts stack">
                    <div v-for="x in facts" :key="x[0]"><dt>{{ x[0] }}</dt><dd>{{ x[1] }}</dd></div>
                    <div v-for="o in F.data.others" :key="o.id">
                        <dt>Aussi inscrit</dt>
                        <dd>{{ otherLabel(o) }} · le {{ dateFr(o.created_at) }} · <button type="button" class="ui-lnk" @click="openFiche({ id: o.id, phonenumber: F.data.phonenumber })">voir cette inscription</button></dd>
                    </div>
                </dl>

                <section>
                    <h4 class="ui-dlg-h4">Ses appels<span class="h4s">{{ callsSub }}</span><a v-if="F.data.calls_total" :href="callsLink(F.data.phonenumber, F.data.first_call)" class="ui-more">Tous ses appels<ChevronRight :size="13" :stroke-width="2" /></a></h4>
                    <div v-if="F.data.calls.length" class="ui-tbox">
                        <ScrollBox>
                            <table class="ui-table ft calls">
                                <thead><tr><th class="l c-date">Date</th><th class="l c-num">Numéro appelé</th><th class="l" title="Marque demandée par le client, choisie par l'agent">Marque</th><th class="l c-ag">Agent</th><th class="l c-res" title="Résultat de l'appel, mêmes mots que la page Appels">Résultat</th><th class="c-wait" title="Avant le décroché, accueil compris ; tout l'appel s'il n'est pas décroché">Attente</th><th class="c-dur" title="Durée de la conversation avec l'agent ; — : non décroché ; ▶ : écouter">Avec l'agent</th><th class="c-tr" title="Temps après le transfert ; « Backup » : transféré au service interne (01 84 13 15 72), sinon à la marque ; ▶ : écouter">Transfert</th><th class="c-tot" title="Durée de tout l'appel ; un appel dure au plus 30 min (limite des plateformes)">Durée totale</th></tr></thead>
                                <tbody v-for="g in callGroups" :key="g.k">
                                    <tr v-if="g.label"><td colspan="9" class="l ui-grp-row">{{ groupLabel(g.k) }}</td></tr>
                                    <tr v-for="c in g.rows" :key="c.id" class="r-link" @click="openCallSheet(c.id)">
                                        <td class="l nw">{{ dateTimeFr(c.called_at) }}</td>
                                        <td class="l nw">{{ formatPhone(c.called) }}</td>
                                        <td class="l nw cut" :class="!c.brand_name && 'zero'" :title="c.brand_name || ''" data-ui-ok>{{ c.brand_name || '—' }}</td>
                                        <td class="l nw cut" :class="!c.agent_name && 'zero'" :title="agentFull(c.agent_name, agentNames) || ''" data-ui-ok>{{ agentFull(c.agent_name, agentNames) ?? '—' }}</td>
                                        <td class="l nw">{{ resultOf(c) }}</td>
                                        <td :class="!(waitOf(c) > 0) && 'zero'"><div class="v">{{ dur(waitOf(c)) }}</div></td>
                                        <!-- ▶ à gauche de la durée, hors du flux, comme « Appels de ce numéro » de la fiche d'un appel -->
                                        <td :class="!(c.duration_agent > 0) && 'zero'"><div class="v"><span class="rec"><button v-if="c.record_agent" type="button" class="ui-btn icon sm" :class="isPlaying(c, 'agent') && 'on'" :aria-label="isPlaying(c, 'agent') ? 'Pause' : 'Écouter la partie agent'" :title="isPlaying(c, 'agent') ? 'Pause' : 'Écouter la partie agent'" @click.stop="play(c, 'agent')"><Pause v-if="isPlaying(c, 'agent')" :size="13" :stroke-width="2.4" /><Play v-else :size="13" :stroke-width="2.4" /></button><span class="n">{{ dur(c.duration_agent) }}</span></span></div></td>
                                        <td :class="!(c.duration_transfer > 0) && 'zero'" :title="TRANSFER_TIP[c.transfer_to] || null"><div class="v"><span class="rec"><button v-if="c.record_transfer" type="button" class="ui-btn icon sm" :class="isPlaying(c, 'transfer') && 'on'" :aria-label="isPlaying(c, 'transfer') ? 'Pause' : 'Écouter le transfert'" :title="isPlaying(c, 'transfer') ? 'Pause' : 'Écouter le transfert'" @click.stop="play(c, 'transfer')"><Pause v-if="isPlaying(c, 'transfer')" :size="13" :stroke-width="2.4" /><Play v-else :size="13" :stroke-width="2.4" /></button><span class="n"><span v-if="c.transfer_to === 'backup'" class="kind">Backup · </span>{{ dur(c.duration_transfer) }}</span></span></div></td>
                                        <td :class="!(c.total_duration > 0) && 'zero'"><div class="v">{{ dur(c.total_duration) }}</div></td>
                                    </tr>
                                </tbody>
                            </table>
                        </ScrollBox>
                    </div>
                </section>

                <section>
                    <h4 class="ui-dlg-h4">Ses appels sur numéro inactif<span class="h4s">{{ rejSub }}</span></h4>
                    <div v-if="F.data.rejected.length" class="ui-tbox rej">
                        <ScrollBox>
                            <table class="ui-table ft">
                                <thead><tr><th class="l c-date" title="Tentatives répétées vers le même numéro à moins de 5 min : comptées une fois, à l'heure de la dernière">Date</th><th class="l c-rnum" title="Notre numéro inactif qu'il a appelé">Numéro appelé</th></tr></thead>
                                <tbody v-for="g in rejGroups" :key="g.k">
                                    <tr v-if="g.label"><td colspan="2" class="l ui-grp-row">{{ groupLabel(g.k) }}</td></tr>
                                    <tr v-for="(r, i) in g.rows" :key="i" class="r-plain"><td class="l nw">{{ dateTimeFr(r.at) }}</td><td class="l nw">{{ formatPhone(r.to) }}</td></tr>
                                </tbody>
                            </table>
                        </ScrollBox>
                    </div>
                </section>
            </div>

            <!-- Modification : origine et note -->
            <form v-else-if="F.mode === 'edit'" id="bl-edit" class="ui-dlg-flat form ins" @submit.prevent="saveEdit">
                <FormRow label="Origine" :error="F.errors.source">
                    <TextField v-model="F.form.source" label="Origine" placeholder="Qui a fourni le numéro (facultatif)" :invalid="!!F.errors.source" />
                    <span v-if="usualOrigins.length" class="picks"><button v-for="o in usualOrigins" :key="o" type="button" class="ui-chip" :class="F.form.source === o && 'on'" @click="F.form.source = o">{{ o }}</button></span>
                </FormRow>
                <FormRow label="Note" :error="F.errors.note" :hint="noteHint(F.form.note)">
                    <TextArea v-model="F.form.note" label="Note" :rows="2" :maxlength="255" placeholder="Pourquoi (facultatif)" :invalid="!!F.errors.note" />
                </FormRow>
                <!-- Message d'envoi dans le corps, au-dessus du pied fixe -->
                <Notice v-if="F.err" class="acts-n" tone="error" text="Impossible d'enregistrer." :closable="false" :title="`Réponse du serveur : ${F.err}`" />
            </form>

            </div>

            <!-- Pied fixe du kit (comme Fournisseurs) : rappel du raccourci à gauche, [Annuler] [action] à droite -->
            <template v-if="F.mode === 'edit' && F.data" #foot>
                <span class="ui-muted kbd">{{ MOD }} + Entrée pour enregistrer</span>
                <button type="button" class="ui-btn push" :disabled="F.busy" @click="cancelEdit">Annuler</button>
                <button type="submit" form="bl-edit" class="ui-btn primary" :disabled="F.busy">{{ F.busy ? 'Enregistrement…' : 'Enregistrer' }}</button>
            </template>
        </DetailDialog>
        <!-- Retrait : confirmation du kit par-dessus la fiche (titre, conséquences, [Annuler] [Retirer]) -->
        <ConfirmDialog v-model:open="F.confirm" :title="removeTitle" :text="removeText" :action="F.busy ? 'Retrait…' : other ? 'Retirer cette inscription' : 'Retirer'" danger :busy="F.busy" @confirm="remove">
            <Notice v-if="F.err" class="cf-n" tone="error" :text="other ? 'Impossible de retirer cette inscription.' : 'Impossible de retirer ce numéro.'" :closable="false" :title="`Réponse du serveur : ${F.err}`" />
        </ConfirmDialog>
        <!-- Fiche d'un appel, par-dessus la fiche du numéro (la même que la page Appels) -->
        <DetailDialog v-model:open="CS.open" :title="CS.title" :sub="CS.sub" link>
            <CallSheet v-if="CS.id" :id="CS.id" :centers="centers" :today="today" :agent-names="agentNames" @loaded="onCallLoaded" @open="openCallSheet" />
        </DetailDialog>
        <ConfirmDialog v-model:open="ficheAsking" title="Abandonner les modifications ?" text="Les changements de cette fiche ne seront pas enregistrés." action="Abandonner" danger @confirm="discardEdit" />

        <!-- ═══ Inscrire des numéros ═══ -->
        <DetailDialog v-model:open="I.open" title="Inscrire des numéros" fit :guard="insGuard" :on-key="insKey">
            <form v-if="!I.result" id="bl-ins" class="ui-dlg-flat form ins" @submit.prevent="submitIns">
                <FormRow label="Numéros" :error="I.errors.numbers" :hint="counter">
                    <TextArea v-model="I.numbers" label="Numéros" :rows="6" :placeholder="'06 12 34 56 78\n+33 6 12 34 56 78\n0033612345678'" :invalid="!!I.errors.numbers" />
                </FormRow>
                <FormRow label="Origine" :error="I.errors.source">
                    <TextField v-model="I.source" label="Origine" placeholder="Qui a fourni ces numéros (facultatif)" :invalid="!!I.errors.source" />
                    <span v-if="usualOrigins.length" class="picks"><button v-for="o in usualOrigins" :key="o" type="button" class="ui-chip" :class="I.source === o && 'on'" @click="I.source = o">{{ o }}</button></span>
                </FormRow>
                <FormRow label="Note" :error="I.errors.note" :hint="noteHint(I.note)">
                    <TextArea v-model="I.note" label="Note" :rows="2" :maxlength="255" placeholder="Pourquoi (facultatif)" :invalid="!!I.errors.note" />
                </FormRow>
                <Notice v-if="I.err" class="acts-n" tone="error" text="Impossible d'inscrire ces numéros." :closable="false" :title="`Réponse du serveur : ${I.err}`" />
            </form>
            <div v-else class="ui-dlg-flat ins">
                <dl class="ui-facts">
                    <div>
                        <dt>Inscrits</dt>
                        <dd :class="!I.result.created && 'nil'">
                            {{ nf(I.result.created) }}<template v-if="I.result.one && !I.result.one.existed"> · <button type="button" class="ui-lnk" @click="openFromResult">voir sa fiche</button></template>
                            <!-- Plusieurs numéros inscrits (100 au plus) : lesquels, pour vérifier une liste de partenaire -->
                            <div v-if="!I.result.one && I.result.created_numbers?.length" class="bad-lines">
                                <div class="lines"><div v-for="n in I.result.created_numbers" :key="n">{{ formatPhone(n) }}</div></div>
                                <CopyButton :text="I.result.created_numbers.map((n) => formatPhone(n)).join('\n')" label="Copier les numéros" />
                            </div>
                        </dd>
                    </div>
                    <div>
                        <dt title="Numéros déjà sur la liste : leur origine et leur note ne changent pas">Déjà inscrits</dt>
                        <dd :class="!I.result.already_exists && 'nil'">
                            {{ nf(I.result.already_exists) }}<template v-if="I.result.one?.existed"> · <button type="button" class="ui-lnk" @click="openFromResult">voir sa fiche</button></template>
                            <!-- Plusieurs numéros déjà inscrits : lesquels, sous quelle origine et quelle note (leur note ne change pas) ;
                                 une ligne chacun, coupée à la largeur de la liste, entière en infobulle -->
                            <div v-if="!I.result.one && I.result.existing?.length" class="bad-lines">
                                <div class="lines"><div v-for="x in I.result.existing" :key="x.phonenumber" class="cut" :title="existingLabel(x)">{{ existingLabel(x) }}</div></div>
                                <CopyButton :text="I.result.existing.map((x) => formatPhone(x.phonenumber)).join('\n')" label="Copier les numéros" />
                            </div>
                        </dd>
                    </div>
                    <div><dt title="Numéros présents plusieurs fois dans le texte collé : inscrits une seule fois">En double</dt><dd :class="!I.result.duplicates_in_batch && 'nil'">{{ nf(I.result.duplicates_in_batch) }}</dd></div>
                    <div>
                        <dt>Non reconnus</dt>
                        <dd :class="!I.result.invalid.length && 'nil'">
                            {{ nf(I.result.invalid.length) }}
                            <div v-if="I.result.invalid.length" class="bad-lines">
                                <div class="lines"><div v-for="(x, i) in I.result.invalid" :key="i" class="cut" :title="x">{{ x }}</div></div>
                                <CopyButton :text="I.result.invalid.join('\n')" label="Copier les lignes" />
                            </div>
                        </dd>
                    </div>
                </dl>
            </div>
            <template v-if="!I.result" #foot>
                <span class="ui-muted kbd">{{ MOD }} + Entrée pour inscrire</span>
                <button type="button" class="ui-btn push" :disabled="I.busy" @click="insGuard() && (I.open = false)">Annuler</button>
                <button type="submit" form="bl-ins" class="ui-btn primary" :disabled="!parsed.valid.length || I.busy">{{ I.busy ? 'Inscription…' : 'Inscrire' }}</button>
            </template>
            <template v-else #foot>
                <button type="button" class="ui-btn push" @click="I.open = false">Fermer</button>
                <button type="button" class="ui-btn" @click="again">Inscrire d'autres numéros</button>
            </template>
        </DetailDialog>
        <ConfirmDialog v-model:open="I.asking" title="Abandonner les modifications ?" text="Les numéros saisis ne seront pas inscrits." action="Abandonner" danger @confirm="discardIns" />
        <UndoBar :text="UB.text" :action="UB.action" :tone="UB.tone" :lifted="!!player.item" @act="UB.act?.()" @close="UB.text = ''" />
        <AudioBar />
    </AppLayout>
</template>

<style scoped>
.ui-btn .short { display: none; }

/* Recherche et pastilles collées à la liste qu'elles filtrent : 16 px au-dessus du titre (44 − 28), comme Appels et .ui-head (−18 px sous 900 px) */
.bar { display: flex; align-items: center; gap: 8px 12px; margin-bottom: -28px; }
.bar :deep(.filters) { flex: 1; min-width: 0; }

.sort-i { display: inline-block; margin-left: 3px; vertical-align: -1px; }
.sort-i.up { transform: rotate(180deg); }
/* Liste : colonnes fixes (colgroup) ; Origine et Note coupées par « … », le texte entier en infobulle.
   Largeurs = contenu le plus large en base + retraits du thème (--edge-x, --cell-x, --sep-x), mesurés à 1440 et sous 1320 :
   « 06 00 00 00 01 inscrit 2 fois », « rejeté · 13 janv. 2026 13:30 », « Even Media Test » (15 car.), en-têtes triés (chevron). */
.bl { table-layout: fixed; }
.bl col.k-numero { width: 212px; }
.bl col.k-appels { width: 88px; }
/* « Sur numéro inactif » sur deux lignes au plus (en-tête), ses chiffres sur une */
.bl col.k-rejetes { width: 104px; }
.bl col.k-dernier { width: 204px; }
.bl col.k-total { width: 90px; }
.bl col.k-inscrit { width: 122px; }
.bl col.k-origine { width: 136px; }
@media (max-width: 1320px) {
    /* Retraits du thème plus étroits : la Note garde la place de « TelOn Blacklist » à 1280 */
    .bl col.k-numero { width: 208px; }
    .bl col.k-appels { width: 80px; }
    .bl col.k-rejetes { width: 98px; }
    .bl col.k-dernier { width: 197px; }
    .bl col.k-total { width: 81px; }
    .bl col.k-inscrit { width: 115px; }
    .bl col.k-origine { width: 129px; }
}
.bl .cut { overflow: hidden; text-overflow: ellipsis; }
.bl td:first-child { white-space: nowrap; }
.bl .lbl { font-weight: 500; font-variant-numeric: tabular-nums; }
.bl .dup { margin-left: 8px; font-size: 12px; color: var(--tx-3); }
.bl .kind, .calls .kind { color: var(--tx-3); }
/* Numéro non inscrit (dans td.empty du thème) : les faits sur une ligne, le bouton à la fin, sur la même ligne de base */
.nf { display: flex; flex-wrap: wrap; align-items: baseline; gap: 10px 8px; }
.nf .nf-t { color: var(--tx); }
.nf .nf-b { margin-left: 8px; }
.nf .sep { margin-right: 8px; color: var(--tx-4); }
/* Chargement : une barre par case, de la hauteur de la ligne de texte (19 px) : la rangée a la hauteur des vraies */
.bl .ui-sk { height: 13px; margin: 3px 0; }
/* Fiche : .ui-dlg-flat du thème (parties, retraits, tableaux) ; la page ne pose que la mise en page : parties sur toute la
   largeur, tableaux à colonnes fixes (la colonne Date au même endroit dans les deux) */
.fw > .ui-dlg-flat > section { align-self: stretch; min-width: 0; }
.ui-table.ft { width: 100%; table-layout: fixed; }
.ui-table.ft td.cut { overflow: hidden; text-overflow: ellipsis; }
/* Largeurs = contenu le plus large en base + retraits : « prepose014 », « ▶ Backup · 27:34 », « Durée totale » ; Marque
   prend le reste (336 px : 308 px de texte à 1440 ; la plus longue en base, « TAXI - A TRANSFER dès la moindre demande »,
   40 car.). Fenêtre : 1 208 px de tableau (Résultat et prénom des agents ajoutés) + son cadre + 2 × 20 px. */
.fw { width: 1250px; max-width: 100%; }
.ui-table.ft.calls { min-width: 1208px; }
.ui-table.ft th.c-date { width: 154px; }
.ui-table.ft th.c-num { width: 124px; }
/* Agent et prénom : « prepose9TEST Meriem », le plus long (tableau élargi d'autant : 1 208 px, fenêtre de 1 250) */
.ui-table.ft th.c-ag { width: 164px; }
/* Résultat : « Transféré à la marque », « Décroché, sans transfert » (les mots de la page Appels) */
.ui-table.ft th.c-res { width: 176px; }
.ui-table.ft th.c-wait { width: 72px; }
.ui-table.ft th.c-dur { width: 104px; }
.ui-table.ft th.c-tr { width: 150px; }
.ui-table.ft th.c-tot { width: 104px; }
/* Rejets : même largeur que Ses appels (P2), Date au même endroit, « Numéro appelé (inactif) » prend le reste */
.bl td.l:not(:first-child) { color: var(--tx-2); }

.ui-dlg-h4 { flex-wrap: wrap; }
/* Sous-titre d'une partie : celui de « Appels de ce numéro » (CallSheet, .h4s), même taille et même couleur */
.h4s { font-size: 12.5px; font-weight: 400; color: var(--tx-3); }
.sk-facts { display: grid; gap: 4px; width: 360px; max-width: 100%; }
.sk-facts .ui-sk { margin: 4px 0; }
.ui-sk.sk-table { align-self: stretch; height: 180px; margin: 0; }
/* Écoute : bouton du kit (.ui-btn.icon.sm, 26 px, .on pendant la lecture) posé à gauche de la durée, hors du flux (la
   rangée garde sa hauteur) ; la durée a la largeur de « 00:00 » : les ▶ forment une colonne droite. Même placement que
   « Appels de ce numéro » de la fiche d'un appel (CallSheet, .oth .rec.r). */
.calls .rec { position: relative; display: inline-block; white-space: nowrap; }
.calls .rec .n { display: inline-block; min-width: 5ch; text-align: right; font-variant-numeric: tabular-nums; }
.calls .rec .ui-btn.icon.sm { position: absolute; right: calc(100% + 6px); top: -4px; margin: 0; }

/* Formulaires et résultat : rangées sur toute la largeur de la fenêtre (560 px, Inscrire comme Modifier) */
.form { gap: 16px; }
.ins { align-items: stretch; width: 560px; max-width: 100%; box-sizing: border-box; }
.picks { display: flex; flex-wrap: wrap; gap: 6px; }
/* Message d'envoi au x des valeurs (140 + 16, grille de FormRow) dans Inscrire et Modifier */
.ins > .ui-alert { margin-left: 156px; }
/* Pied fixe (DetailDialog #foot), comme Fournisseurs : rappel du raccourci à gauche, boutons à droite (.push : aussi
   quand le rappel est masqué, au téléphone) */
.kbd { margin-right: auto; font-size: 12px; }
.push { margin-left: auto; }
/* Erreur du retrait, dans la confirmation, sous les conséquences */
.cf-n { margin-top: 12px; }
.bad-lines { display: flex; align-items: flex-start; gap: 8px; margin-top: 6px; }
/* Copier (kit/CopyButton, 24 px) centré sur la première ligne de la liste (cadre 1 + retrait 8 + demi-ligne 10 − 12) */
.bad-lines .cp { margin-top: 7px; }
.bad-lines .lines { flex: 1; min-width: 0; max-height: 180px; padding: 8px 10px; overflow: auto; border: 1px solid var(--line); border-radius: 7px; background: var(--bg-sub); color: var(--tx); font-size: 13px; line-height: 20px; font-variant-numeric: tabular-nums; }
.bad-lines .cut { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

@media (max-width: 900px) {
    /* Téléphone : le tableau des appels garde ses colonnes et défile dans son cadre */
    .ui-table.ft.calls { min-width: 1208px; }
    /* La liste garde ses colonnes et défile dans sa carte (fondu à droite) ; numéro figé à gauche */
    .bl { min-width: 1040px; }
    .bl td:first-child { white-space: nowrap; }
    .bar { flex-direction: column; align-items: stretch; margin-bottom: -18px; }
    .bar :deep(.filters) { flex: none; }
    .kbd { display: none; }
}
@media (max-width: 600px) {
    /* « inscrit 2 fois » : dans la fiche (« Aussi inscrit ») ; la colonne figée reste étroite */
    .bl .dup { display: none; }
    .bl col.k-numero { width: 136px; }
    /* Numéro non inscrit : un fait par ligne, sans séparateur ni retrait (un « · » ouvrirait ou fermerait une ligne) */
    .nf { flex-direction: column; align-items: flex-start; gap: 6px; }
    .nf .sep { display: none; }
    .nf .nf-b { margin: 6px 0 0; }
    /* Sous-titre : la répartition par origine reste lisible dans la pastille Origine */
    .ui-sec-sub .split { display: none; }
    /* En-tête de groupe aligné au début de son groupe : lisible sans défiler */
    .bl th.g { text-align: left; }
    /* FormRow met le libellé au-dessus : message à gauche */
    .ins > .ui-alert { margin-left: 0; }
    /* « Tous ses appels » sur la ligne du titre, le sous-titre dessous */
    .ui-dlg-h4 { row-gap: 2px; }
    .ui-dlg-h4 .h4s { order: 3; flex-basis: 100%; }
    .bl { min-width: 968px; }
    .ui-btn .long { display: none; }
    .ui-btn .short { display: inline; }
}
</style>
