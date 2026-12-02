<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { useMediaQuery } from '@vueuse/core'
import { ArrowDown, ArrowLeft, ChevronRight, Keyboard, Link2 } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import Btn from '@/components/kit/Btn.vue'
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue'
import CopyButton from '@/components/kit/CopyButton.vue'
import Notice from '@/components/kit/Notice.vue'
import ScrollBox from '@/components/kit/ScrollBox.vue'
import SearchField from '@/components/kit/SearchField.vue'
import ShortcutSheet from '@/components/kit/ShortcutSheet.vue'
import TextArea from '@/components/kit/TextArea.vue'
import { pushKeys } from '@/components/kit/keys'
import { isNil } from '@/components/kit/table'
import { api, errText, nf, plural, until } from '@/lib/marques'
import { askTime, clock, dur, evenCols, fullDate, keepTogether, numericCols, renderMarkdown, rowDate, sqlError, tsv, usd } from '@/lib/assistant'

/**
 * Assistant : questions sur l'activité posées à Claude, qui répond en interrogeant la base en lecture seule.
 * Deux volets (gabarit de Marques demandées) : à gauche les conversations de tout le monde, cherchables ; à droite la
 * conversation ouverte (question, textes de Claude, requêtes repliées, réponse) et la saisie, collée en bas.
 * Plan et décisions : docs/refonte/assistant/plan.md (§ 8) et revues.md. Serveur : AssistantController, StatsAssistant.
 */
const props = defineProps({ pages: { type: Array, default: () => [] } })

const MAX = 8000
const narrow = useMediaQuery('(max-width: 900px)')
const me = computed(() => usePage().props.auth?.user?.name ?? null)
const params = new URLSearchParams(window.location.search)

function setUrl(changes) {
    const u = new URL(window.location.href)
    for (const [k, v] of Object.entries(changes)) {
        if (v == null || v === '') u.searchParams.delete(k)
        else u.searchParams.set(k, v)
    }
    window.history.replaceState(window.history.state, '', u)
}

// ─── Liste des conversations (volet gauche) ──────────────────────────────────
// Champ de recherche (q) et recherche appliquée (qSent) : envoyée au serveur sur Entrée, comme Appels (kit-unification, Recherche)
const q = ref(params.get('q') ?? '')
const qSent = ref(q.value.trim())
const L = reactive({ rows: null, total: 0, more: false, error: null, searching: false, loadingMore: false, moreError: null, fresh: 0 })
const searchEl = ref(null)
let listSeq = 0

async function loadList({ more = false } = {}) {
    const seq = ++listSeq
    if (more) {
        L.loadingMore = true
        L.moreError = null
    } else {
        L.searching = !!L.rows
        L.error = null
    }
    const p = new URLSearchParams()
    if (qSent.value) p.set('q', qSent.value)
    if (more && L.rows?.length) p.set('before', `${L.rows.at(-1).updated_at},${L.rows.at(-1).id}`)
    try {
        const r = await api(`/data/assistant/conversations?${p}`)
        if (seq !== listSeq) return
        L.rows = more ? [...L.rows, ...r.rows] : r.rows
        L.total = r.total
        L.more = r.more
        if (!more) L.fresh = 0
    } catch (e) {
        if (seq !== listSeq) return
        if (more) L.moreError = errText(e.message)
        else L.error = e.message
    } finally {
        if (seq === listSeq) {
            L.searching = false
            L.loadingMore = false
        }
    }
}
function search() {
    qSent.value = q.value.trim()
    setUrl({ q: qSent.value })
    loadList()
}
const qKey = computed(() => qSent.value)

// Conversations mises à jour ailleurs : la liste ne bouge pas sous les yeux, un lien en tête recharge l'ordre (plan § 7)
async function watchList() {
    if (document.hidden || !L.rows || qKey.value || fixture) return
    try {
        const r = await api('/data/assistant/conversations')
        const known = Object.fromEntries(L.rows.map((x) => [x.id, x]))
        let fresh = 0
        for (const x of r.rows) {
            const k = known[x.id]
            if (x.id === C.id && k) Object.assign(k, { updated_at: x.updated_at, running: x.running, running_by: x.running_by })
            else if (!k || x.updated_at > k.updated_at) fresh++
            else if (k) Object.assign(k, { running: x.running, running_by: x.running_by })
        }
        L.fresh = fresh
    } catch {
        // silencieux : la liste en place reste valable
    }
}
const rowOf = (id) => L.rows?.find((x) => x.id === id)

// ─── Conversation ouverte (volet droit) ──────────────────────────────────────
const C = reactive({ id: Number(params.get('c')) || null, data: null, loading: false, error: null, missing: false, orphan: null })
const mobileDz = ref(!!C.id)
const threadEl = ref(null)
const inputEl = ref(null)

async function loadConv(id, { silent = false } = {}) {
    C.id = id
    C.error = null
    C.missing = false
    if (!silent) {
        C.data = null
        C.orphan = null
        C.loading = true
    }
    try {
        const d = await api(`/data/assistant/conversations/${id}`)
        if (C.id !== id) return
        C.data = d
        C.loading = false
        if (d.run_id && R.id !== d.run_id) follow(d.run_id, id)
        if (!silent) scrollEnd(true)
    } catch (e) {
        if (C.id !== id) return
        C.loading = false
        if (e.status === 404) {
            Object.assign(C, { id: null, data: null, missing: true })
            setUrl({ c: null })
            mobileDz.value = false
        } else {
            C.error = e.message
        }
    }
}

function openConv(id) {
    mobileDz.value = true
    if (C.id === id && (C.data || C.loading)) return
    if (R.id && R.conv !== id) stopFollow()
    draft.value = ''
    sendError.value = null
    setUrl({ c: id })
    loadConv(id)
    if (!narrow.value) nextTick(focusInput)
}

function newConv() {
    if (R.id) stopFollow()
    Object.assign(C, { id: null, data: null, loading: false, error: null, missing: false, orphan: null })
    sendError.value = null
    setUrl({ c: null })
    mobileDz.value = true
    nextTick(focusInput)
}

// ─── Suivi d'une question en cours ───────────────────────────────────────────
const R = reactive({ id: null, conv: null, question: '', user: null, events: [], total: 0, status: null, startedAt: null, offset: 0, stopping: false, lost: null })
const now = ref(Date.now())
let pollTimer = null

function follow(runId, convId) {
    stopFollow()
    Object.assign(R, { id: runId, conv: convId, question: '', user: null, events: [], total: 0, status: 'running', startedAt: null, offset: 0, stopping: false, lost: null })
    // La rangée de la conversation suivie porte « en cours », comme le volet de droite (reprise à l'ouverture comprise)
    const row = rowOf(convId)
    if (row) row.running = true
    tick()
}
function stopFollow() {
    clearTimeout(pollTimer)
    R.id = null
}
async function tick() {
    const id = R.id
    if (!id || fixture) return
    try {
        const r = await api(`/data/assistant/runs/${id}?after=${R.total}`)
        if (R.id !== id) return
        R.lost = null
        R.events.push(...r.events)
        Object.assign(R, { total: r.total, question: r.question, user: r.user_name, startedAt: r.started_at, offset: r.now - Date.now(), status: r.status, stopping: R.stopping || r.stopping })
        const row = rowOf(R.conv)
        if (row && r.status === 'running') row.running_by = r.user_name
        if (r.status === 'running') pollTimer = setTimeout(tick, 1000)
        else finish()
    } catch (e) {
        if (R.id !== id) return
        if (e.status === 404) finish()
        else R.lost = e.message
    }
}
// Fin : la conversation enregistrée remplace l'échange suivi ; si le serveur n'a rien pu enregistrer (processus arrêté),
// l'échange suivi reste affiché avec son erreur
async function finish() {
    const convId = R.conv
    const snap = live.value
    const before = C.data?.exchanges.length ?? 0
    if (C.id === convId) await loadConv(convId, { silent: true })
    if (C.id === convId && (C.data?.exchanges.length ?? 0) === before && snap) C.orphan = { ...snap, live: false }
    R.id = null
    const row = rowOf(convId)
    if (row) Object.assign(row, { running: false, updated_at: new Date().toISOString() })
    if (!document.activeElement || document.activeElement === document.body || document.activeElement === inputEl.value?.$el) focusInput()
}
// Question d'un collègue : on demande confirmation avant d'arrêter une réponse qui n'est pas la sienne (O3)
const stopAsk = ref(false)
const otherAuthor = computed(() => (R.user && me.value && R.user !== me.value ? R.user : null))
function askStop() {
    if (otherAuthor.value) stopAsk.value = true
    else stop()
}
async function stop() {
    stopAsk.value = false
    if (!R.id || R.stopping) return
    R.stopping = true
    try {
        await api(`/data/assistant/runs/${R.id}/stop`, 'POST')
    } catch (e) {
        R.stopping = false
        R.lost = e.message
    }
}

const live = computed(() => {
    if (!R.id || R.conv !== C.id) return null
    const texts = []
    const queries = []
    const byId = {}
    let answer = null
    let error = null
    let stopped = false
    for (const e of R.events) {
        if (e.type === 'text') {
            if (e.final) answer = answer ? `${answer}\n\n${e.text}` : e.text
            else texts.push(e.text)
        } else if (e.type === 'query') {
            byId[e.id] = { id: e.id, purpose: e.purpose, sql: e.sql, result: null, at: e.at }
            queries.push(byId[e.id])
        } else if (e.type === 'result') {
            const res = { ...e, kept: true }
            delete res.type
            delete res.at
            if (byId[e.id]) byId[e.id].result = res
        } else if (e.type === 'error') error = { message: e.message, code: e.code }
        else if (e.type === 'stopped') stopped = true
    }
    const status = R.status === 'running' ? 'running' : stopped ? 'stopped' : error ? 'error' : 'done'
    if (status !== 'done' && answer) {
        texts.push(answer)
        answer = null
    }
    return { key: 'live', question: R.question, user_name: R.user, started_at: R.startedAt ? new Date(R.startedAt).toISOString() : null, finished_at: null, status, error, texts, queries, answer, live: true }
})
const running = computed(() => !!live.value && live.value.status === 'running')
const exchanges = computed(() => {
    const list = (C.data?.exchanges ?? []).map((e, i) => ({ ...e, key: `e${i}` }))
    if (C.orphan) list.push({ ...C.orphan, key: 'orphan' })
    if (live.value) list.push(live.value)
    return list
})
const elapsed = (e) => {
    if (e.live) return R.startedAt ? (now.value + R.offset - R.startedAt) / 1000 : null
    return e.started_at && e.finished_at ? (new Date(e.finished_at) - new Date(e.started_at)) / 1000 : null
}

// Ligne des étapes : résumé une fois la réponse arrivée, avancement pendant le traitement (plan § 8, bloc 2)
function stepsLine(e) {
    const n = e.queries.length
    const errs = e.queries.filter((x) => x.result?.error).length
    const done = n ? `${plural(n, 'requête', 'requêtes')}${errs ? ` dont ${nf(errs)} en erreur` : ''}` : ''
    const t = elapsed(e)
    // En cours : le temps écoulé en tête, toujours visible (seul l'objet de la requête est coupé, téléphone compris)
    if (e.status === 'running') {
        const cur = e.queries.at(-1)
        const parts = cur && !cur.result ? [n > 1 ? plural(n - 1, 'requête', 'requêtes') : '', `requête ${nf(n)} : ${cur.purpose ?? 'sans objet'}`] : [done, 'réflexion']
        return [clock(t), ...parts.filter(Boolean)].join(' · ')
    }
    if (t == null) return done || (e.status === 'stopped' ? 'Arrêtée' : '')
    const end = e.status === 'done' ? `réponse en ${clock(t)}` : e.status === 'stopped' ? `arrêtée après ${clock(t)}` : `interrompue après ${clock(t)}`
    const s = [done, end].filter(Boolean).join(' · ')
    return s.charAt(0).toUpperCase() + s.slice(1)
}
// Ligne des étapes affichée : requêtes, avancement, ou fin d'une question sans requête (arrêtée, interrompue)
const hasSteps = (e) => e.queries.length > 0 || e.status === 'running' || (['stopped', 'error'].includes(e.status) && !!stepsLine(e))
const queryMeta = (x, e) => {
    if (x.result?.error) return 'erreur'
    if (!x.result) return e.status === 'running' ? 'en cours' : ''
    return `${plural(x.result.row_count, 'ligne', 'lignes')} · ${dur(x.result.ms)}`
}

// Dépliages : ce que l'utilisateur a ouvert reste ouvert (jamais replié par la page)
const openSteps = reactive({})
const openQ = reactive({})
// Résultat : 8 premières lignes, puis toutes sur demande (pas de défilement dans le fil, rien de coupé sans le dire)
const SHOW = 8
const openAll = reactive({})
const shownRows = (x) => (openAll[x.id] ? x.result.rows : x.result.rows.slice(0, SHOW))
const stepsKey = (e) => (e.live ? `live-${R.id}` : `${C.id}-${e.key}`)

// Résultat d'une requête : colonnes de nombres à droite ; valeurs brutes ; heures UTC signalées
const tables = new WeakMap()
function table(r) {
    if (!tables.has(r)) tables.set(r, { num: numericCols(r.columns, r.rows), utc: r.utc ?? [] })
    return tables.get(r)
}
const mdCache = new Map()
function md(text) {
    if (!mdCache.has(text)) mdCache.set(text, renderMarkdown(text, props.pages))
    return mdCache.get(text)
}
function onMdClick(ev) {
    const a = ev.target.closest('a[data-page]')
    if (!a || ev.metaKey || ev.ctrlKey || ev.shiftKey) return
    ev.preventDefault()
    router.visit(a.getAttribute('href'))
}

// Colonnes de chiffres de même largeur (N4) : mesurées une fois le tableau rendu, et de nouveau quand les polices sont prêtes
const vEven = {
    mounted: (el) => {
        evenCols(el)
        document.fonts?.ready.then(() => evenCols(el))
    },
    updated: (el) => evenCols(el),
}

// ─── Saisie ──────────────────────────────────────────────────────────────────
const draft = ref('')
const sending = ref(false)
const sendError = ref(null)
const tooLong = computed(() => draft.value.length > MAX)
const canSend = computed(() => !!draft.value.trim() && !tooLong.value && !sending.value && !running.value)

// Questions types, sans conversation ouverte (mots du glossaire de l'assistant : centres, Backup, notre serveur, reverse)
const EXAMPLES = [
    'Appels décrochés par centre et par jour la semaine dernière, avec la part de chaque centre',
    'CA, reverse et bénéfice par source ce mois-ci, comparés au mois dernier',
    'Combien d\'appels sont partis au Backup hier, et vers quelles marques ?',
    'Part des appels sur notre serveur et chez Voxnode, heure par heure aujourd\'hui',
    'Durée moyenne avec l\'agent, par agent, cette semaine et la précédente',
]
function useExample(x) {
    draft.value = x
    nextTick(focusInput)
}
function focusInput() {
    inputEl.value?.$el?.focus({ preventScroll: true })
}
// Hauteur qui suit le texte : 2 lignes au départ, 10 au plus (4 sur téléphone), puis le champ défile
function grow() {
    const el = inputEl.value?.$el
    if (!el) return
    el.style.height = 'auto'
    const max = (narrow.value ? 4 : 10) * 20 + 12
    el.style.height = `${Math.min(el.scrollHeight + 2, max)}px`
    el.style.overflowY = el.scrollHeight + 2 > max ? 'auto' : 'hidden'
}
watch(draft, () => nextTick(grow))

function onInputKey(e) {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
        e.preventDefault()
        send()
    }
}

async function send() {
    if (!canSend.value) return
    const question = draft.value.trim()
    const body = { question, conversation_id: C.id, client_id: crypto.randomUUID?.() ?? `${Date.now()}-${Math.random()}` }
    sending.value = true
    sendError.value = null
    let r
    try {
        try {
            r = await api('/data/assistant/ask', 'POST', body)
        } catch (e) {
            // Réponse perdue (réseau) : même envoi, même identifiant ; le serveur ne crée pas de 2e question
            if (e.status) throw e
            await new Promise((res) => setTimeout(res, 1000))
            r = await api('/data/assistant/ask', 'POST', body)
        }
    } catch (e) {
        sendError.value = `Impossible d'envoyer la question : ${errText(e.fields?.question ?? e.message).replace(/\.$/, '')}.`
        sending.value = false
        return
    }
    sending.value = false
    if (r.status === 409) {
        // Un collègue a une question en cours ici : on la suit, le texte tapé reste dans le champ
        if (r.run_id) follow(r.run_id, C.id)
        return
    }
    draft.value = ''
    if (!C.id) {
        C.id = r.conversation_id
        C.data = { id: r.conversation_id, title: question.replace(/\s+/g, ' ').slice(0, 120), cost_usd: 0, cost_all: true, exchanges: [] }
        setUrl({ c: r.conversation_id })
        if (L.rows && !qKey.value) {
            L.rows.unshift({ id: r.conversation_id, title: C.data.title, user_name: me.value, updated_at: new Date().toISOString(), running: true, running_by: me.value })
            L.total++
        }
    } else {
        const row = rowOf(C.id)
        if (row) Object.assign(row, { running: true, running_by: me.value, updated_at: new Date().toISOString() })
    }
    follow(r.run_id, r.conversation_id)
    scrollEnd(true)
}

function askAgain(e) {
    draft.value = e.question
    nextTick(focusInput)
}

// ─── Défilement du fil : on suit la fin seulement si l'utilisateur y est déjà ─
const atEnd = ref(true)
const showEnd = ref(false)
function onScroll() {
    const el = threadEl.value
    if (!el) return
    atEnd.value = el.scrollHeight - el.scrollTop - el.clientHeight < 40
    if (atEnd.value) showEnd.value = false
}
function scrollEnd(force = false) {
    nextTick(() => {
        const el = threadEl.value
        if (!el) return
        if (force || atEnd.value) {
            el.scrollTop = el.scrollHeight
            showEnd.value = false
        } else showEnd.value = true
    })
}
watch(() => [R.events.length, exchanges.value.length], () => scrollEnd())

// ─── Clavier : les touches à un caractère n'agissent jamais dans un champ (règle d'Appels) ─
const keysOpen = ref(false)
const KEYS = [
    { title: 'Hors d\'un champ', rows: [['N', 'Nouvelle conversation'], ['/', 'Chercher dans les conversations'], ['?', 'Raccourcis clavier']] },
    { title: 'Liste', rows: [['↑ · ↓', 'Conversation précédente, suivante'], ['↵', 'Ouvrir la conversation']] },
    { title: 'Saisie', rows: [['↵', 'Envoyer la question'], ['⇧ · ↵', 'Aller à la ligne'], ['Échap', 'Quitter le champ']] },
]
const typing = (el) => !!el && (['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName) || el.isContentEditable)
function onKey(e) {
    if (e.metaKey || e.ctrlKey || e.altKey) return false
    const t = typing(document.activeElement)
    if (e.key === 'Escape' && t) {
        document.activeElement.blur()
        return true
    }
    if (t) return false
    if (e.key === '/') {
        searchEl.value?.focus()
        return true
    }
    if (e.key === 'n' || e.key === 'N') {
        newConv()
        return true
    }
    if (e.key === '?') {
        keysOpen.value = true
        return true
    }
    return false
}
function rowKey(e, i) {
    const rows = [...document.querySelectorAll('.as-row')]
    const next = rows[i + (e.key === 'ArrowDown' ? 1 : -1)]
    if (next) {
        e.preventDefault()
        next.focus()
    }
}

// ─── Coût ────────────────────────────────────────────────────────────────────
const costTip = computed(() => (C.data?.cost_all ? 'Estimé d\'après les jetons et le tarif du modèle.' : 'Estimé d\'après les jetons et le tarif du modèle. Questions abouties seulement.'))
// « Copier le lien » : texte visible (D10) ; « Lien copié » 1,5 s, ou « Copie impossible »
const linkState = ref('')
let linkTimer = null
async function copyLink() {
    try {
        await navigator.clipboard.writeText(`${window.location.origin}/assistant?c=${C.id}`)
        linkState.value = 'Lien copié'
    } catch {
        linkState.value = 'Copie impossible'
    }
    clearTimeout(linkTimer)
    linkTimer = setTimeout(() => (linkState.value = ''), 1500)
}

let offKeys = null
let listTimer = null
let clockTimer = null
onMounted(() => {
    offKeys = pushKeys(onKey)
    if (fixture) return
    loadList()
    if (C.id) loadConv(C.id)
    listTimer = setInterval(watchList, 20000)
    clockTimer = setInterval(() => (now.value = Date.now()), 1000)
    if (!narrow.value) nextTick(focusInput)
})
onBeforeUnmount(() => {
    offKeys?.()
    clearInterval(listTimer)
    clearInterval(clockTimer)
    clearTimeout(pollTimer)
})
watch(narrow, (n) => !n && (mobileDz.value = !!C.id || mobileDz.value))

// ─── États de capture (développement) : données construites, résultats de requêtes réels (assistantFixtures.js) ─
let fixture = false
if (import.meta.env.DEV) {
    const states = async () => {
        const F = await import('@/lib/assistantFixtures.js')
        const reset = async ({ list = F.rows(40), conv = null } = {}) => {
            fixture = true
            clearInterval(listTimer)
            clearTimeout(pollTimer)
            listSeq++
            R.id = null
            Object.assign(L, { rows: list, total: list ? 412 : 0, more: !!list && list.length >= 40, error: null, searching: false, loadingMore: false, moreError: null, fresh: 0 })
            Object.assign(C, { id: conv?.id ?? null, data: conv, loading: false, error: null, missing: false, orphan: null })
            // Rangée de la conversation ouverte : dernière activité = dernier envoi ou dernière fin du fil (le serveur met
            // updated_at à jour à l'envoi et à la fin d'une question), pour que liste et fil se recoupent
            const last = conv?.exchanges.flatMap((e) => [e.started_at, e.finished_at]).filter(Boolean).sort().at(-1)
            const row = conv && list?.find((x) => x.id === conv.id)
            if (row && last) row.updated_at = last
            mobileDz.value = !!conv
            draft.value = ''
            sendError.value = null
            for (const k of Object.keys(openSteps)) delete openSteps[k]
            for (const k of Object.keys(openQ)) delete openQ[k]
            for (const k of Object.keys(openAll)) delete openAll[k]
            q.value = ''
            qSent.value = ''
            await nextTick()
        }
        const liveRun = async (stage, extra = {}) => {
            const conv = F.conversation()
            conv.exchanges = conv.exchanges.slice(0, 2)
            await reset({ conv })
            const { t0, ev } = F.liveEvents(stage)
            Object.assign(R, { id: 'fixture', conv: conv.id, question: 'Merci. Et pour le samedi 18, d\'où vient le trou ?', user: 'Valentin', events: ev, total: ev.length, status: 'running', startedAt: t0, offset: 0, stopping: false, lost: null, ...extra })
            // Question envoyée à t0 : dernière activité de la rangée (mise à jour à l'envoi)
            Object.assign(rowOf(conv.id), { running: true, running_by: extra.user ?? 'Valentin', updated_at: new Date(t0).toISOString() })
            now.value = Date.now()
            scrollEnd(true)
            await nextTick()
        }
        // 3e échange enregistré en erreur ou arrêté : son coût s'ajoute (les questions en erreur sont comptées, plan C3) et toutes les
        // questions sont finies, donc le coût est complet
        const failed = (conv, ex, cost) => {
            conv.exchanges[2] = ex
            conv.cost_usd += cost
            conv.cost_all = true
            return conv
        }
        const S = {
            nouvelle: () => reset(),
            'liste-chargement': () => reset({ list: null }),
            'liste-erreur': async () => {
                await reset({ list: null })
                L.error = 'HTTP 500'
            },
            'liste-vide': async () => {
                await reset({ list: [] })
                L.total = 0
            },
            'liste-longue': async () => {
                await reset({ list: F.rows(40, { long: true }) })
            },
            'liste-en-cours': async () => {
                await reset()
                Object.assign(L.rows[1], { running: true, running_by: L.rows[1].user_name })
            },
            'liste-mise-a-jour': async () => {
                await reset()
                L.fresh = 1
            },
            'plus-anciennes-chargement': async () => {
                await reset()
                L.loadingMore = true
                document.querySelector('.as-rows')?.scrollTo(0, 1e6)
            },
            'recherche-chargement': async () => {
                await reset()
                q.value = 'marge'
                qSent.value = 'marge'
                await nextTick()
                listSeq++
                L.searching = true
            },
            'recherche-vide': async () => {
                await reset({ list: [] })
                q.value = 'marge brute'
                qSent.value = 'marge brute'
                await nextTick()
                listSeq++
                Object.assign(L, { rows: [], total: 0, searching: false })
            },
            conversation: () => reset({ conv: F.conversation() }),
            'conversation-chargement': async () => {
                await reset()
                Object.assign(C, { id: 900, loading: true })
                mobileDz.value = true
            },
            'conversation-erreur': async () => {
                await reset()
                Object.assign(C, { id: 900, error: 'HTTP 500' })
                mobileDz.value = true
            },
            introuvable: async () => {
                await reset()
                C.missing = true
            },
            'etapes-ouvertes': async () => {
                await reset({ conv: F.conversation() })
                openSteps[`${C.id}-e0`] = true
                openQ.a2 = true
                openQ.a3 = true
                await nextTick()
                document.querySelector('[data-q="a2"]')?.scrollIntoView({ block: 'start' })
            },
            // Heures : called_at (UTC, signalée) et heure_paris convertie, en direct (a3) et sortie d'un WITH (a4, sans « (UTC) »)
            'resultat-heures': async () => {
                await reset({ conv: F.conversation() })
                openSteps[`${C.id}-e0`] = true
                openQ.a3 = true
                openQ.a4 = true
                await nextTick()
                document.querySelector('[data-q="a3"]')?.scrollIntoView({ block: 'start' })
            },
            'resultat-tout': async () => {
                await reset({ conv: F.conversation() })
                openSteps[`${C.id}-e0`] = true
                openQ.a3 = true
                openAll.a3 = true
                await nextTick()
                document.querySelector('[data-q="a3"]')?.scrollIntoView({ block: 'start' })
            },
            'resultat-coupe': async () => {
                const conv = F.conversation()
                conv.exchanges[0].queries[2].result = { ...conv.exchanges[0].queries[2].result, cut: true }
                await reset({ conv })
                openSteps[`${C.id}-e0`] = true
                openQ.a3 = true
                await nextTick()
                document.querySelector('[data-q="a3"] .as-res-n')?.scrollIntoView({ block: 'center' })
            },
            'requete-erreur': async () => {
                await reset({ conv: F.conversation() })
                openSteps[`${C.id}-e0`] = true
                openQ.a1 = true
                await nextTick()
                document.querySelector('[data-q="a1"]')?.scrollIntoView({ block: 'center' })
            },
            'en-cours-reflexion': () => liveRun('reflexion'),
            'en-cours-requete': () => liveRun('requete'),
            'en-cours-autre': async () => {
                await liveRun('requete', { user: 'Sophie Rakotomalala-Andrianarisoa' })
                rowOf(C.id).running_by = 'Sophie Rakotomalala-Andrianarisoa'
                draft.value = 'Et le dimanche 19 ?'
            },
            // Arrêter la question d'une collègue : confirmation (O3)
            'arret-autre': async () => {
                await liveRun('requete', { user: 'Sophie Rakotomalala-Andrianarisoa' })
                stopAsk.value = true
                await until(() => document.querySelector('[role=alertdialog]'))
            },
            // Fil remonté pendant une réponse : « Aller à la fin » au-dessus de la saisie
            'aller-a-la-fin': async () => {
                await liveRun('requete')
                threadEl.value?.scrollTo(0, 0)
                atEnd.value = false
                showEnd.value = true
                await nextTick()
            },
            'arret-en-cours': () => liveRun('requete', { stopping: true }),
            arretee: async () => {
                const conv = failed(F.conversation(), F.failedExchange(null, { status: 'stopped', error: null }), 0.0412)
                await reset({ conv })
                scrollEnd(true)
            },
            'arretee-sans-requete': async () => {
                const conv = F.conversation()
                failed(conv, F.failedExchange(null, { status: 'stopped', error: null, queries: [], finished_at: new Date(new Date(conv.exchanges[2].started_at).getTime() + 9e3).toISOString() }), 0.0068)
                await reset({ conv })
                scrollEnd(true)
            },
            // Réponse perdue (processus arrêté) : question gardée, message, « Reposer la question »
            'reponse-perdue': async () => {
                await reset({ conv: F.conversation() })
                scrollEnd(true)
            },
            'reponse-erreur': async () => {
                const conv = failed(F.conversation(), F.failedExchange('Réponse interrompue par le service de Claude.'), 0.0412)
                await reset({ conv })
                scrollEnd(true)
            },
            'limite-etapes': async () => {
                // 25 requêtes et 8:32 de travail : coût nettement plus élevé que la conversation de référence
                const conv = failed(F.conversation(), F.failedExchange('Arrêté après 25 requêtes sans réponse : reformuler la question.', { queries: F.manyQueries(25), finished_at: new Date(Date.now() - 1.4 * 3600e3 + 512e3).toISOString() }), 0.9113)
                await reset({ conv })
                scrollEnd(true)
            },
            'conversation-trop-longue': async () => {
                // Refusée par le service de Claude (BadRequest « too long ») : aucun jeton facturé, rien à ajouter au coût
                const conv = failed(F.conversation(), F.failedExchange('Conversation trop longue : commencer une nouvelle conversation.', { texts: [], queries: [], finished_at: new Date(Date.now() - 1.4 * 3600e3 + 3e3).toISOString() }), 0)
                conv.exchanges[2].error.code = 'too_long'
                await reset({ conv })
                scrollEnd(true)
            },
            'suivi-perdu': () => liveRun('requete', { lost: 'HTTP 502' }),
            'envoi-erreur': async () => {
                const conv = F.conversation()
                conv.exchanges = conv.exchanges.slice(0, 2)
                await reset({ conv })
                draft.value = 'Merci. Et pour le samedi 18, d\'où vient le trou ?'
                sendError.value = 'Impossible d\'envoyer la question : le serveur n\'a pas répondu (502).'
                scrollEnd(true)
            },
            'trop-long': async () => {
                await reset()
                draft.value = `${'Pour chaque jour de novembre, le nombre d\'appels par source, par centre et par plateforme, avec la durée moyenne et la part des transferts. '.repeat(64)}`.slice(0, 8214)
                await nextTick()
                grow()
            },
            liens: async () => {
                const conv = F.conversation()
                conv.exchanges = conv.exchanges.slice(1, 2)
                conv.exchanges[0].answer += F.LINKS_TAIL
                await reset({ conv })
            },
            raccourcis: async () => {
                await reset()
                keysOpen.value = true
                await until(() => document.querySelector('[role=dialog]'))
            },
        }
        const PHONE = {
            'telephone-liste': () => reset(),
            'telephone-conversation': () => reset({ conv: F.conversation() }),
            'telephone-saisie': async () => {
                await reset({ conv: F.conversation() })
                draft.value = 'Pour chaque jour de novembre, le nombre d\'appels par source et par centre, avec la durée moyenne, la part des transferts et la comparaison à octobre, jour de la semaine par jour de la semaine.'
                await nextTick()
                grow()
                scrollEnd(true)
            },
        }
        return { ...S, ...(narrow.value ? PHONE : {}) }
    }
    onMounted(async () => {
        const set = await states()
        window.__uiStates = Object.keys(set)
        window.__uiSetState = async (name) => {
            await set[name]()
            await nextTick()
        }
    })
    onBeforeUnmount(() => {
        delete window.__uiStates
        delete window.__uiSetState
    })
}
</script>

<template>
    <Head title="Assistant" />
    <AppLayout>
        <div class="ui-page as" :class="mobileDz && 'm-dz'">
            <div class="ui-head">
                <h1 class="ui-h1">Assistant</h1>
                <div class="ui-head-aside">
                    <button type="button" class="ui-btn" @click="newConv">Nouvelle conversation<span class="ui-kbd hide-m">N</span></button>
                    <button type="button" class="ui-btn icon hide-m" title="Raccourcis clavier (?)" aria-label="Raccourcis clavier" :data-shot="narrow ? null : 'touches'" @click="keysOpen = true"><Keyboard :size="15" :stroke-width="2" /></button>
                </div>
            </div>

            <div class="ui-split as-split">
                <!-- ═══ Conversations ═══ -->
                <aside class="as-l" aria-label="Conversations">
                    <div class="as-lh">
                        <SearchField ref="searchEl" v-model="q" width="100%" kbd="/" placeholder="Chercher dans les conversations" label="Chercher dans les conversations : titre, questions, réponses, auteur" @enter="search" @clear="search" />
                    </div>
                    <!-- Compte : masqué quand il n'y a rien (le message vide le dit) ; fantôme pendant le premier chargement -->
                    <div v-if="L.rows && !L.error && L.total" class="as-lt">
                        <span>{{ qKey ? `${plural(L.total, 'trouvée', 'trouvées')} pour « ${qKey} »` : plural(L.total, 'conversation', 'conversations') }}</span>
                    </div>
                    <div v-else-if="!L.rows && !L.error" class="as-lt"><div class="ui-sk" style="width: 96px; height: 10px; margin: 0" /></div>
                    <div class="as-rows" :class="L.searching && 'ui-dim'">
                        <button v-if="L.fresh && !qKey" type="button" class="ui-lnk as-new" @click="loadList()">{{ plural(L.fresh, 'conversation mise à jour', 'conversations mises à jour') }}</button>
                        <template v-if="!L.rows && !L.error"><div v-for="n in 8" :key="n" class="as-sk"><div class="ui-sk" /><div class="ui-sk mid" /><div class="ui-sk short" /></div></template>
                        <div v-else-if="L.error" class="as-err"><Notice tone="error" :closable="false" :text="`Impossible de charger les conversations : ${errText(L.error)}.`" action="Réessayer" @act="loadList()" /></div>
                        <p v-else-if="!L.rows.length && qKey" class="as-empty">Aucune conversation pour « {{ qKey }} ».</p>
                        <p v-else-if="!L.rows.length" class="as-empty">Aucune conversation.</p>
                        <template v-else>
                            <button v-for="(r, i) in L.rows" :key="r.id" type="button" class="as-row" :class="r.id === C.id && 'r-sel'" :aria-current="r.id === C.id ? 'true' : undefined" @click="openConv(r.id)" @keydown.up="rowKey($event, i)" @keydown.down="rowKey($event, i)">
                                <span class="as-r1" data-ui-ok :title="r.title">{{ keepTogether(r.title) }}</span>
                                <span class="as-r2" data-ui-ok><span class="sub" :class="!r.user_name && 'nil'">{{ r.user_name ?? '—' }}</span><span v-if="r.running" class="ui-now" :title="r.running_by ? `Question de ${r.running_by} en cours` : 'Question en cours'">en cours</span><span class="age" :title="`Dernière activité : ${fullDate(r.updated_at)}`">{{ rowDate(r.updated_at) }}</span></span>
                            </button>
                            <div v-if="L.more || L.moreError" class="as-more">
                                <p v-if="L.moreError" class="ui-neg">Impossible de charger la suite : {{ L.moreError }}.</p>
                                <button type="button" class="ui-lnk" :disabled="L.loadingMore" @click="loadList({ more: true })">{{ L.loadingMore ? 'Chargement…' : L.moreError ? 'Réessayer' : 'Plus anciennes' }}</button>
                            </div>
                        </template>
                    </div>
                </aside>

                <!-- ═══ Conversation ═══ -->
                <section class="as-dz" aria-label="Conversation">
                    <div v-if="C.data || C.loading || narrow" class="ui-bar as-bar">
                        <button v-if="narrow" type="button" class="ui-btn icon" aria-label="Retour à la liste" @click="mobileDz = false"><ArrowLeft :size="15" :stroke-width="2" /></button>
                        <div class="as-bt" data-ui-ok>
                            <h2 v-if="C.data" class="ui-h2" :title="C.data.title">{{ keepTogether(C.data.title) }}</h2>
                            <div v-else-if="C.loading" class="ui-sk" style="width: 280px; height: 16px" />
                            <h2 v-else-if="!C.error" class="ui-h2">Nouvelle conversation</h2>
                            <span v-if="C.data" class="ui-sec-sub" :title="costTip">coût estimé {{ usd(C.data.cost_usd) }}</span>
                        </div>
                        <div v-if="C.data && C.id" class="ui-sec-tools as-tools">
                            <button type="button" class="ui-btn" :class="narrow && !linkState && 'icon'" title="Copier l'adresse de cette conversation" aria-label="Copier le lien" @click="copyLink"><Link2 v-if="!linkState || !narrow" :size="14" :stroke-width="2" /><template v-if="!narrow || linkState">{{ linkState || 'Copier le lien' }}</template></button>
                        </div>
                    </div>

                    <div ref="threadEl" class="as-thread" @scroll.passive="onScroll" @click="onMdClick">
                        <div class="as-in-w">
                            <Notice v-if="C.missing" tone="error" text="Conversation introuvable." @close="C.missing = false" />
                            <div v-if="C.loading" class="as-skc"><div class="ui-sk" style="width: 30%" /><div class="ui-sk" style="height: 44px; margin-top: 12px" /><div class="ui-sk" style="width: 55%; margin-top: 24px" /><div class="ui-sk" style="width: 85%" /><div class="ui-sk" style="width: 70%" /><div class="ui-sk" style="height: 120px; margin-top: 24px" /></div>
                            <Notice v-else-if="C.error" tone="error" :closable="false" :text="`Impossible de charger la conversation : ${errText(C.error)}.`" action="Réessayer" @act="loadConv(C.id)" />

                            <!-- Sans conversation : quelques questions types (mots du glossaire) ; un clic les met dans la saisie, sans envoyer -->
                            <div v-if="!C.id && !C.loading && !C.error && !exchanges.length" class="as-sugs">
                                <p class="as-sugs-t">Par exemple</p>
                                <button v-for="x in EXAMPLES" :key="x" type="button" class="as-sug" @click="useExample(x)">{{ x }}</button>
                            </div>
                            <article v-for="(e, ei) in exchanges" :key="e.key" class="as-ex">
                                <div v-if="e.user_name || e.started_at" class="as-who">{{ [e.user_name, askTime(e.started_at)].filter(Boolean).join(' · ') }}</div>
                                <div class="as-q">{{ e.question }}</div>

                                <div v-for="(t, ti) in e.texts" :key="ti" class="as-md as-mid">
                                    <template v-for="(part, pi) in md(t)" :key="pi"><div v-if="part.html != null" v-html="part.html" /><div v-else class="ui-tbox as-mdt"><ScrollBox><table v-even class="ui-table dense" v-html="part.table" /></ScrollBox></div></template>
                                </div>

                                <!-- Étapes : repliées par défaut, y compris pendant le traitement ; la ligne sert d'avancement -->
                                <div v-if="hasSteps(e)" class="as-steps">
                                    <div class="as-sl">
                                        <button v-if="e.queries.length" type="button" class="as-tg" :aria-expanded="!!openSteps[stepsKey(e)]" @click="openSteps[stepsKey(e)] = !openSteps[stepsKey(e)]">
                                            <ChevronRight :size="14" :stroke-width="2" class="chev" /><span v-if="e.status === 'running'" class="as-dot" /><span class="t">{{ stepsLine(e) }}</span>
                                        </button>
                                        <span v-else class="as-tg static"><span v-if="e.status === 'running'" class="as-chs" aria-hidden="true" /><span v-if="e.status === 'running'" class="as-dot" /><span class="t">{{ stepsLine(e) }}</span></span>
                                        <button v-if="e.status === 'running'" type="button" class="ui-btn" :disabled="R.stopping" @click="askStop">{{ R.stopping ? 'Arrêt…' : 'Arrêter' }}</button>
                                    </div>
                                    <div v-if="openSteps[stepsKey(e)]" class="as-qs">
                                        <div v-for="(x, xi) in e.queries" :key="x.id" class="as-qr" :data-q="x.id">
                                            <button type="button" class="as-tg as-qh" :aria-expanded="!!openQ[x.id]" @click="openQ[x.id] = !openQ[x.id]">
                                                <ChevronRight :size="14" :stroke-width="2" class="chev" />
                                                <span class="t" :title="x.purpose || null">{{ x.purpose || `Requête ${xi + 1}` }}</span>
                                                <span class="m" :class="x.result?.error && 'err'">{{ queryMeta(x, e) }}</span>
                                            </button>
                                            <div v-if="openQ[x.id]" class="as-qd">
                                                <div class="as-res-h"><span class="ui-note">Requête SQL</span><CopyButton :text="x.sql" label="Copier la requête" /></div>
                                                <pre class="as-sql">{{ x.sql }}</pre>
                                                <p v-if="x.result?.error" class="as-qerr" :title="x.result.error">{{ sqlError(x.result.error) }}</p>
                                                <template v-else-if="x.result">
                                                    <p v-if="x.result.kept === false" class="ui-note">Résultat non gardé.</p>
                                                    <template v-else>
                                                        <div class="as-res-h"><span class="ui-note">Résultat</span><CopyButton :text="tsv(x.result.columns, x.result.rows)" label="Copier le tableau" /></div>
                                                        <div class="ui-tbox as-res">
<ScrollBox><table v-even class="ui-table dense">
                                                                <thead>
                                                                    <tr>
                                                                        <th v-for="(c, ci) in x.result.columns" :key="ci" :class="!table(x.result).num[ci] && 'l'">{{ c }}<span v-if="table(x.result).utc[ci]" class="ui-thsub" title="Heure UTC : ajouter 1 h en hiver, 2 h en été pour l'heure de Paris"> (UTC)</span></th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    <tr v-for="(row, ri) in shownRows(x)" :key="ri">
                                                                        <td v-for="(v, ci) in row" :key="ci" :class="[!table(x.result).num[ci] && 'l', (v == null || v === '' || (table(x.result).num[ci] && isNil(v))) && 'zero']">{{ v == null || v === '' ? '—' : v }}</td>
                                                                    </tr>
                                                                    <tr v-if="!x.result.rows.length"><td class="l empty" :colspan="Math.max(1, x.result.columns.length)">Aucune ligne.</td></tr>
                                                                </tbody>
                                                            </table></ScrollBox>
                                                        </div>
                                                        <p v-if="x.result.rows.length > SHOW || x.result.truncated" class="ui-note as-res-n">
                                                            <button v-if="x.result.rows.length > SHOW && !openAll[x.id]" type="button" class="ui-lnk" @click="openAll[x.id] = true">{{ x.result.truncated ? `Afficher les ${nf(x.result.rows.length)} premières lignes` : `Afficher les ${nf(x.result.rows.length)} lignes` }}</button>
                                                            <template v-else-if="x.result.truncated">{{ nf(x.result.rows.length) }} premières lignes</template>
                                                            <template v-if="x.result.truncated"> sur {{ nf(x.result.row_count) }}</template>
                                                        </p>
                                                        <p v-if="x.result.cut" class="ui-note as-res-n">Résultat trop long : Claude n'en a lu qu'une partie.</p>
                                                    </template>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <template v-if="e.answer">
                                    <div class="as-md as-ans">
                                        <template v-for="(part, pi) in md(e.answer)" :key="pi"><div v-if="part.html != null" v-html="part.html" /><div v-else class="ui-tbox as-mdt"><ScrollBox><table v-even class="ui-table dense" v-html="part.table" /></ScrollBox></div></template>
                                    </div>
                                    <div class="as-af"><CopyButton :text="e.answer" label="Copier la réponse" /></div>
                                </template>
                                <Notice v-if="e.status === 'error' && e.error" tone="error" :closable="false" :text="e.error.message" :action="ei === exchanges.length - 1 ? (e.error.code === 'too_long' ? 'Nouvelle conversation' : 'Reposer la question') : ''" @act="e.error.code === 'too_long' ? newConv() : askAgain(e)" />
                                <Notice v-if="e.live && R.lost" tone="error" :closable="false" :text="`Impossible de suivre la réponse : ${errText(R.lost)}.`" action="Réessayer" @act="tick" />
                            </article>
                        </div>
                    </div>

                    <div class="as-in">
                        <div class="as-in-w">
                            <button v-if="showEnd" type="button" class="ui-btn as-end" @click="scrollEnd(true)"><ArrowDown :size="14" :stroke-width="2" />Aller à la fin</button>
                            <Notice v-if="sendError" tone="error" :text="sendError" @close="sendError = null" />
                            <div class="as-box">
                                <TextArea ref="inputEl" v-model="draft" :rows="2" spellcheck="true" :invalid="tooLong" :placeholder="C.id ? 'Poser une question de suivi' : 'Poser une question sur l\'activité'" label="Question" @keydown="onInputKey" />
                                <!-- Libellé fixe (envoi et réponse en cours : désactivé) : la ligne d'avancement dit qu'une réponse est en cours ; le champ ne change pas de largeur -->
                                <Btn primary :disabled="!canSend" @click="send">Envoyer<span class="ui-kbd hide-m">↵</span></Btn>
                            </div>
                            <p v-if="tooLong" class="ui-neg as-count">{{ nf(draft.length) }} / {{ nf(MAX) }} caractères</p>
                        </div>
                    </div>
                </section>
            </div>
        </div>
        <ShortcutSheet v-model:open="keysOpen" :groups="KEYS" />
        <ConfirmDialog v-model:open="stopAsk" :title="`Arrêter la question de ${otherAuthor ?? ''} ?`" text="Claude finit l'étape en cours puis s'arrête, sans réponse. La question reste dans la conversation." action="Arrêter" @confirm="stop" />
    </AppLayout>
</template>

<style scoped>
/* Colonne de texte du fil : 72 caractères à 14 px, calculés une fois (propriété déclarée : la valeur en ch devient une longueur
   fixe, héritée telle quelle). Question, textes (13 et 14 px), Notices, étapes, filets et saisie ont ainsi un seul bord droit ;
   seuls les tableaux peuvent aller jusqu'au bord du volet. */
@property --as-col { syntax: '<length>'; inherits: true; initial-value: 0px; }
/* Page en deux volets à hauteur d'écran : la liste et le fil défilent chacun ; la saisie reste en bas */
.as { --as-edge: 32px; height: calc(100dvh - var(--top-h)); box-sizing: border-box; gap: 16px; padding-bottom: 0; }
.as .ui-head { margin-bottom: 0; }
.as-split { flex: 1; min-height: 0; margin: 0 calc(-1 * var(--as-edge)); grid-template-columns: 320px minmax(0, 1fr); }
.as-split > * { overflow: hidden; display: flex; flex-direction: column; }

/* Liste */
.as-lh { flex: none; display: flex; padding: 12px 16px 10px; }
/* Recherche sur toute la largeur du volet (mise en page ; la prop « block » du kit est écrasée par l'utilitaire Tailwind .block) */
.as-lh > .ui-find { flex: 1 1 auto; min-width: 0; }
.as-lt { flex: none; display: flex; align-items: center; height: 34px; padding: 0 16px; border-top: 1px solid var(--line); border-bottom: 1px solid var(--line); font-size: 12.5px; color: var(--tx-3); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.as-rows { flex: 1; min-height: 0; overflow-y: auto; padding-bottom: 12px; }
.as-row { display: flex; flex-direction: column; gap: 2px; width: 100%; padding: 8px 16px; box-sizing: border-box; border: 0; border-bottom: 1px solid var(--line); border-radius: 0; background: transparent; color: var(--tx); font: inherit; text-align: left; cursor: pointer; }
@media (hover: hover) { .as-row:not(.r-sel):hover { background: var(--bg-hover); } }
.as-row:focus-visible { outline: 0; box-shadow: inset 0 0 0 2px var(--acc-line); }
/* Titre sur deux lignes au plus : les questions commencent souvent pareil (« Appels décrochés par… ») ; sous-ligne de liste en 12 px,
   comme Marques demandées (.rq-r2) et la sous-ligne des tableaux (.ui-table .sub) */
.as-r1 { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; line-clamp: 2; overflow: hidden; overflow-wrap: anywhere; font-weight: 500; line-height: 19px; }
.as-r2 { display: flex; align-items: center; gap: 10px; min-width: 0; min-height: 18px; }
.as-r2 .sub { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 12px; line-height: 16px; color: var(--tx-3); }
.as-r2 .sub.nil { color: var(--tx-4); }
.as-r2 .age { flex: none; font-size: 12px; line-height: 16px; color: var(--tx-3); font-variant-numeric: tabular-nums; }
.as-r2 .ui-now { margin-left: 0; }
/* Rangée fantôme : hauteur d'une rangée à titre sur deux lignes (8 + 2 × 19 + 2 + 18 + 8 + filet = 75 px) */
.as-sk { box-sizing: border-box; height: 75px; display: flex; flex-direction: column; justify-content: center; gap: 8px; padding: 0 16px; border-bottom: 1px solid var(--line); }
.as-sk .ui-sk { margin: 0; height: 11px; } .as-sk .ui-sk.mid { width: 75%; } .as-sk .ui-sk.short { width: 40%; height: 9px; }
.as-err { padding: 12px 16px; }
.as-empty { margin: 0; padding: 24px 16px; color: var(--tx-3); display: flex; flex-direction: column; align-items: flex-start; gap: 12px; }
.as-empty p { margin: 0; }
.as-new { display: block; width: 100%; padding: 8px 16px; text-align: left; border-bottom: 1px solid var(--line); border-radius: 0; }
.as-more { display: flex; flex-direction: column; align-items: flex-start; gap: 6px; padding: 12px 16px; font-size: 12.5px; }
.as-more p { margin: 0; }
.as-more .ui-lnk:disabled { color: var(--tx-3); cursor: default; }

/* Conversation */
.as-dz { position: relative; font-size: 14px; --as-col: 72ch; }
/* Bord droit des volets sur celui de l'en-tête de page (--as-edge), bord gauche à 24 px du filet : comme Marques demandées (.rq-bar) */
.as-bar { flex: none; padding: 0 var(--as-edge) 0 24px; }
.as-bt { flex: 1; min-width: 0; display: flex; align-items: baseline; gap: 12px; }
.as-bt .ui-h2 { min-width: 0; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.as-bt .ui-sec-sub { flex: none; }
.as-tools { flex: none; }
.as-thread { flex: 1; min-height: 0; overflow-y: auto; padding: 24px var(--as-edge) 32px 24px; }
/* Le texte se lit sur 72 caractères ; les tableaux prennent toute la largeur du volet */
.as-in-w { display: flex; flex-direction: column; gap: 12px; }
/* Messages du fil sur la colonne de texte, comme la question et la réponse */
.as-in-w > .ui-alert, .as-ex > .ui-alert { max-width: var(--as-col); }
.as-skc { display: flex; flex-direction: column; max-width: var(--as-col); }
.as-ex { display: flex; flex-direction: column; gap: 12px; padding-bottom: 28px; }
.as-ex + .as-ex { padding-top: 28px; background: linear-gradient(var(--line), var(--line)) left top / min(100%, var(--as-col)) 1px no-repeat; }
.as-who { font-size: 12.5px; color: var(--tx-3); }
.as-q { max-width: var(--as-col); padding: 10px 14px; border-radius: 9px; background: var(--bg-muted); font-size: 14px; line-height: 22px; white-space: pre-wrap; overflow-wrap: anywhere; }

/* Étapes et requêtes (dépliage : chevron qui pivote). La ligne des étapes est en 13 px (comme les textes intermédiaires) :
   c'est une commande qui se déplie, au-dessus des métadonnées en 12,5 px (auteur et heure, méta des requêtes) */
.as-steps { display: flex; flex-direction: column; gap: 8px; }
.as-sl { display: flex; align-items: center; gap: 12px; min-height: 30px; max-width: var(--as-col); }
.as-sl > .as-tg { flex: 0 1 auto; }
.as-sl .t { font-variant-numeric: tabular-nums; }
/* « Arrêter » au bord droit de la colonne : sa place ne dépend pas de la longueur de la ligne */
.as-sl > .ui-btn { flex: none; margin-left: auto; }
.as-tg { display: flex; align-items: center; gap: 6px; min-width: 0; padding: 0; border: 0; background: transparent; color: var(--tx-3); font: inherit; font-size: 13px; text-align: left; cursor: pointer; }
.as-tg:hover { color: var(--tx); }
.as-tg.static { cursor: default; }
.as-tg.static:hover { color: var(--tx-3); }
.as-tg:focus-visible { outline: 0; border-radius: 4px; box-shadow: 0 0 0 3px var(--acc-bg), 0 0 0 1px var(--acc-line); }
.as-tg .chev { flex: none; transition: transform 0.12s; }
/* Place du chevron gardée pendant la réflexion : le point et le temps ne bougent pas quand la première requête part (D3) */
.as-chs { flex: none; width: 14px; }
.as-tg[aria-expanded='true'] .chev { transform: rotate(90deg); }
.as-tg .t { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.as-dot { flex: none; width: 6px; height: 6px; margin: 0 2px; border-radius: 50%; background: var(--acc); animation: as-pulse 1.2s ease-in-out infinite; }
@keyframes as-pulse { 50% { opacity: 0.3; } }
.as-qs { --qd-in: 20px; display: flex; flex-direction: column; background: linear-gradient(var(--line), var(--line)) left top / min(100%, var(--as-col)) 1px no-repeat; }
.as-qr { padding-bottom: 1px; background: linear-gradient(var(--line), var(--line)) left bottom / min(100%, var(--as-col)) 1px no-repeat; }
/* Rangée de requête : objet sur deux lignes au plus (le seul texte lisible par un gérant), méta sur la 1re ligne */
.as-qh { width: 100%; max-width: var(--as-col); min-height: 36px; padding: 8px 0; box-sizing: border-box; align-items: flex-start; color: var(--tx-2); }
.as-qh .chev { margin-top: 3px; }
.as-qh .t { flex: 1; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; line-clamp: 2; white-space: normal; overflow-wrap: anywhere; line-height: 20px; }
.as-qh .m { flex: none; margin-left: 16px; font-size: 12.5px; line-height: 20px; color: var(--tx-3); font-variant-numeric: tabular-nums; }
.as-qh .m.err { color: var(--tx-2); }
.as-qd { display: flex; flex-direction: column; gap: 8px; padding: 2px 0 16px var(--qd-in); }
/* SQL, erreur et libellés sur la colonne (retrait du dépliage compris) ; le résultat peut aller jusqu'au bord du volet */
.as-sql, .as-qerr, .as-res-h { max-width: calc(var(--as-col) - var(--qd-in)); box-sizing: border-box; }
/* SQL entier, à la ligne : ouvert à la demande, il se lit sans défilement caché */
.as-sql { margin: 0; padding: 10px 12px; white-space: pre-wrap; overflow-wrap: anywhere; border: 1px solid var(--line); border-radius: 8px; background: var(--bg-sub); font: 12px/18px ui-monospace, SFMono-Regular, Menlo, monospace; color: var(--tx-2); }
.as-qerr { margin: 0; font-size: 13px; color: var(--tx-2); white-space: pre-wrap; overflow-wrap: anywhere; }
.as-res-h { display: flex; align-items: center; gap: 2px; margin: 4px 0 -4px; }
/* Résultat : 8 premières lignes, puis toutes sur demande ; le défilement en largeur et son fondu viennent de ScrollBox */
.as-res .ui-table th { position: static; }
.as-res-n { margin-top: -2px; }

/* Textes de Claude (Markdown) : intermédiaires en --tx-2, réponse en --tx ; tableaux du kit sur toute la largeur */
.as-md { overflow-wrap: anywhere; }
.as-md :deep(p), .as-md :deep(ul), .as-md :deep(ol), .as-md :deep(h1), .as-md :deep(h2), .as-md :deep(h3), .as-md :deep(h4), .as-md :deep(blockquote) { max-width: var(--as-col); margin: 0 0 10px; }
.as-md > :last-child :deep(> :last-child) { margin-bottom: 0; }
.as-md :deep(h1), .as-md :deep(h2), .as-md :deep(h3), .as-md :deep(h4) { font-size: 14px; line-height: 22px; font-weight: 600; margin-top: 16px; }
.as-md :deep(ul), .as-md :deep(ol) { padding-left: 20px; }
.as-md :deep(li) { margin: 2px 0; }
.as-md :deep(code) { padding: 1px 5px; border-radius: 4px; background: var(--bg-sub); box-shadow: inset 0 0 0 1px var(--line); font: 12px ui-monospace, SFMono-Regular, Menlo, monospace; }
.as-md :deep(pre) { max-width: 100%; overflow-x: auto; padding: 10px 12px; border: 1px solid var(--line); border-radius: 8px; background: var(--bg-sub); }
.as-md :deep(pre code) { padding: 0; box-shadow: none; background: none; }
.as-md :deep(a) { color: var(--acc); font-weight: 500; text-decoration: none; }
.as-md :deep(a:hover) { color: var(--acc-ink); }
.as-md :deep(blockquote) { padding-left: 12px; border-left: 2px solid var(--line-2); color: var(--tx-2); }
.as-mdt { margin: 4px 0 12px; }
/* Tableaux de réponse et résultats à leur largeur (au moins celle de la colonne de texte), au plus celle du volet, où ils
   défilent. (Une table à width: 100 % prendrait toute la place dans le calcul de largeur : elle prend la sienne.) */
.as-mdt, .as-res { width: max-content; min-width: min(100%, var(--as-col)); max-width: 100%; box-sizing: border-box; }
.as-mdt .ui-table, .as-res .ui-table { width: max-content; min-width: 100%; }
/* En-têtes sur une ligne, téléphone compris : theme.css (.ui-tbox .ui-table th, sous 900 px) les laisse passer à la ligne ;
   la règle doit être plus précise que la sienne, y compris pour les en-têtes rendus par v-html (:deep) */
.as-mdt :deep(.ui-table th), .as-res .ui-table th { white-space: nowrap; }
.as-md :deep(.ui-table th) { position: static; }
.as-mid { font-size: 13px; line-height: 20px; color: var(--tx-2); }
.as-ans { font-size: 14px; line-height: 22px; }
/* Copie de la réponse : sous le texte, l'icône alignée sur la marge du texte (le bouton a 5 px de retrait) */
.as-af { display: flex; margin: -4px 0 0 -5px; }

/* Questions types (sans conversation) : la colonne du texte, une question par ligne */
.as-sugs { display: flex; flex-direction: column; align-items: flex-start; gap: 8px; max-width: var(--as-col); }
.as-sugs-t { margin: 0 0 2px; font-size: 13px; color: var(--tx-3); }
.as-sug { max-width: 100%; padding: 8px 12px; border: 1px solid var(--line-2); border-radius: 9px; background: var(--bg); color: var(--tx); font: inherit; font-size: 14px; line-height: 20px; text-align: left; cursor: pointer; }
.as-sug:hover { background: var(--bg-muted); }
/* Saisie, collée en bas du volet */
.as-in { flex: none; padding: 12px var(--as-edge) 16px 24px; border-top: 1px solid var(--line); background: var(--bg); }
.as-in .as-in-w { max-width: var(--as-col); gap: 8px; }
.as-box { display: flex; align-items: flex-end; gap: 8px; }
.as-box > :first-child { flex: 1; min-width: 0; }
.as-count { margin: 0; font-size: 12.5px; }
/* « Aller à la fin » : centré sur la colonne (celle de la saisie et du texte), 12 px au-dessus du filet de la saisie */
.as-in .as-in-w { position: relative; }
.as-end { position: absolute; left: 50%; bottom: calc(100% + 24px); margin: 0; transform: translateX(-50%); box-shadow: var(--shadow-pop); }

@media (max-width: 1320px) {
    .as { --as-edge: 24px; }
}
/* Téléphone : la liste, ou la conversation en plein écran avec le retour */
@media (max-width: 900px) {
    /* Liste : 12 px sous l'en-tête ; conversation : en-tête masqué, la barre commence en haut */
    .as { --as-edge: 14px; gap: 12px; }
    .as.m-dz { gap: 0; }
    .hide-m { display: none !important; }
    .as-split { grid-template-columns: minmax(0, 1fr); }
    .as-dz { display: none !important; }
    .m-dz .as-l { display: none !important; }
    .m-dz .as-dz { display: flex !important; }
    .m-dz .ui-head { display: none; }
    .as.m-dz { padding-top: 0; }
    .as-lh { padding: 12px 14px 10px; }
    .as-row, .as-lt, .as-sk, .as-err { padding-left: 14px; padding-right: 14px; }
    .as-bar { padding: 0 14px; gap: 10px; }
    .as-bt { flex-direction: column; align-items: stretch; gap: 0; }
    .as-thread { padding: 16px 14px 24px; }
    .as-in { padding: 10px 14px 12px; }
    .as-end { bottom: calc(100% + 22px); }
    .as-qs { --qd-in: 0px; }
}
</style>
