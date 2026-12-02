<script setup>
import { Head, router } from '@inertiajs/vue3'
import DOMPurify from 'dompurify'
import { BookOpen, Check, Copy, Download, ExternalLink, KeyRound, Upload } from 'lucide-vue-next'
import { marked } from 'marked'
import { computed, h, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FormRow from '@/components/kit/FormRow.vue'
import Notice from '@/components/kit/Notice.vue'
import SelectField from '@/components/kit/SelectField.vue'
import TextArea from '@/components/kit/TextArea.vue'
import TextField from '@/components/kit/TextField.vue'
import AppLayout from '@/layouts/AppLayout.vue'
import { xsrfToken } from '@/lib/csrf'
import { until } from '@/lib/marques'
import { ago } from '@/lib/sipServer'
import { compareViews, dateTimeFr, definedFunctions, htmlTitle, kb, keyError, maskKey, newKey, sha256, shows } from '@/lib/superviseur'

/**
 * Superviseur (réglages) : la supervision marche-t-elle (fichier en ligne, ce qu'il affiche, données du direct) ; mettre en
 * ligne un fichier en sachant avant ce qu'il est, et remettre en ligne le fichier d'avant ; donner le lien sans compte ;
 * changer la clé ; donner le guide des données. Plan et décisions : docs/refonte/superviseur/plan.md et revues.md.
 */
const props = defineProps({
    file: { type: Object, required: true },
    previous: { type: Object, default: null },
    access: { type: Object, required: true },
    maxBytes: { type: Number, required: true },
    // Props différées (lues après l'affichage) : undefined pendant la lecture
    direct: { type: Object, default: undefined },
    guide: { type: Object, default: undefined },
})

// ─── État affiché (les props, remplacées après chaque action) ─────────────────
const S = reactive({ file: props.file, previous: props.previous, access: props.access, direct: props.direct, guide: props.guide, receivedAt: Date.now() })
// Une prop à la fois : une relecture de file / previous ne remet pas l'ancienne clé après un changement de clé (S.access)
watch(() => props.file, (f) => (S.file = f))
watch(() => props.previous, (p) => (S.previous = p))
watch(() => props.access, (a) => (S.access = a))
watch(() => props.direct, (d) => Object.assign(S, { direct: d, receivedAt: Date.now() }))
watch(() => props.guide, (g) => (S.guide = g))

const api = async (url, method, body) => {
    const r = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken(), ...(body instanceof FormData ? {} : { 'Content-Type': 'application/json' }) },
        body: body instanceof FormData ? body : JSON.stringify(body),
    })
    const j = await r.json().catch(() => null)
    if (!r.ok) {
        // Messages de Laravel en anglais (session expirée) et réponse non JSON du serveur web : dits en mots du métier
        const msg = r.status === 419 || r.status === 401
            ? 'la session a expiré, rechargez la page'
            : r.status === 413
              ? `le serveur a refusé le fichier comme trop gros (HTTP 413) : sa limite est plus basse que ${kb(props.maxBytes)}`
              : (j?.message ?? `HTTP ${r.status}`)
        const e = new Error(msg)
        e.expired = r.status === 419 || r.status === 401
        e.fields = Object.fromEntries(Object.entries(j?.errors ?? {}).map(([k, v]) => [k, v[0]]))
        throw e
    }
    return j
}
// Échec d'une action : « Impossible de … Erreur : … » (convention des pages refaites) ; session expirée : ce qu'il faut faire
const failText = (what, e, after = '') => (e.expired ? `Session expirée : rechargez la page${after}.` : `Impossible de ${what}. Erreur : ${e.message}`)
const reloadPage = () => window.location.reload()
// Même phrase d'effet avant une mise en ligne et avant une remise en ligne
const EFFECT = 'Il sera servi à toute nouvelle ouverture ; les écrans déjà ouverts le verront à leur prochain rechargement.'

// « par responsable…@exemple.fr » : « par » collé à l'adresse, coupure permise après l'@ seulement (bloc 1, fichier d'avant, accès)
const By = (p) => {
    const [local, ...dom] = String(p.email ?? '').split('@')
    return h('span', { class: 'dsub' }, [`${p.prefix ?? ''}par\u00a0${local}@`, h('wbr'), dom.join('@')])
}
By.props = ['email', 'prefix']

const reloadFile = () => new Promise((resolve) => router.reload({ only: ['file', 'previous', 'direct'], onFinish: resolve }))

// Message du bloc « Fichier en ligne » (un à la fois) : tous les retours de la page portent sur ce bloc
const N = reactive({ text: '', tone: 'ok' })
const say = (text, tone = 'ok') => Object.assign(N, { text, tone })

// Copie avec retour dans le bouton (« Copié » 1,5 s, ou « Copie impossible »)
const copied = reactive({})
async function copy(k, text) {
    try {
        await navigator.clipboard.writeText(text)
        copied[k] = 'ok'
    } catch {
        copied[k] = 'ko'
    }
    setTimeout(() => delete copied[k], 1500)
}
const copyLabel = (k, label) => (copied[k] === 'ok' ? 'Copié' : copied[k] === 'ko' ? 'Copie impossible' : label)

function saveAs(blob, name) {
    const a = document.createElement('a')
    a.href = URL.createObjectURL(blob)
    a.download = name
    a.click()
    setTimeout(() => URL.revokeObjectURL(a.href), 1000)
}

// ─── Bloc 1 : fichier en ligne ────────────────────────────────────────────────
const fileShows = computed(() => shows(S.file.functions))
const prevShows = computed(() => (S.previous ? shows(S.previous.functions) : null))
const fileLabel = (f) => (f?.isDefault ? 'le fichier livré avec le panel' : `le fichier du ${dateTimeFr(f?.updatedAt)}`)
const prevLabel = computed(() => fileLabel(S.previous))
// Le fichier en ligne, tel que la fenêtre de mise en ligne le nomme (ce qu'elle remplace)
const onlineLabel = computed(() => (S.file.isDefault ? 'le fichier livré avec le panel' : `le fichier en ligne du ${dateTimeFr(S.file.updatedAt)}`))
const cap = (t) => `${t.charAt(0).toUpperCase()}${t.slice(1)}`

async function download() {
    try {
        const r = await fetch('/data/superviseur/html', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        if (!r.ok) throw new Error(`HTTP ${r.status}`)
        const name = /filename="([^"]+)"/.exec(r.headers.get('Content-Disposition') ?? '')?.[1] ?? 'superviseur.html'
        saveAs(await r.blob(), name)
    } catch (e) {
        say(`Impossible de télécharger le fichier. Erreur : ${e.message}`, 'error')
    }
}

// Données du direct : âge = (lecture par 118dash − assemblage par voxnode118) + temps écoulé depuis la réception. La première
// différence compare les horloges des deux serveurs : un écart entre elles fausse l'âge (borné à 0 s si voxnode118 est en avance)
const now = ref(Date.now())
let tick = null
onMounted(() => (tick = setInterval(() => (now.value = Date.now()), 1000)))
onBeforeUnmount(() => clearInterval(tick))
const reading = ref(false)
const directAge = computed(() => {
    const d = S.direct
    if (!d?.generatedAt) return null
    return Math.max(0, Math.round((Date.parse(d.readAt) - Date.parse(d.generatedAt) + now.value - S.receivedAt) / 1000))
})
// Heure exacte de la réponse de la téléphonie (infobulle de la valeur) ; la définition est sur le libellé
const directAt = computed(() => {
    const g = S.direct?.generatedAt
    if (!g) return ''
    const t = new Date(g).toLocaleTimeString('fr-FR', { timeZone: 'Europe/Paris', hour: '2-digit', minute: '2-digit', second: '2-digit' })
    return `Reçues le ${dateTimeFr(g).split('\u00a0').slice(0, 3).join(' ')} à ${t}`
})
function reread() {
    reading.value = true
    router.reload({ only: ['direct'], onFinish: () => (reading.value = false) })
}

// ─── Fenêtre « Mettre en ligne un fichier » ───────────────────────────────────
const U = reactive({ open: false, mode: 'file', file: null, name: '', text: '', content: null, bytes: 0, sha: null, reading: false, sending: false, error: '', expired: false })
const fileInput = ref(null)
function openUpload() {
    Object.assign(U, { open: true, mode: 'file', file: null, name: '', text: '', content: null, bytes: 0, sha: null, reading: false, sending: false, error: '', expired: false })
}
// Un seul contenu à la fois : changer de mode efface le contenu choisi
function setMode(m) {
    if (U.mode === m) return
    Object.assign(U, { mode: m, file: null, name: '', text: '', content: null, bytes: 0, sha: null, error: '' })
}
let readId = 0
// raw : les octets envoyés (fichier choisi) ; le texte décodé perd un BOM ou des octets invalides, et le serveur hache les octets
async function useContent(text, bytes, raw = text) {
    const id = ++readId
    Object.assign(U, { content: text, bytes, sha: null })
    const h = await sha256(raw)
    if (id === readId) U.sha = h
}
async function pick(e) {
    const f = e.target.files?.[0]
    e.target.value = ''
    if (!f) return
    const id = ++readId
    Object.assign(U, { file: f, name: f.name, content: null, error: '', reading: true })
    try {
        const raw = await f.arrayBuffer()
        if (id !== readId) return
        U.reading = false
        await useContent(new TextDecoder().decode(raw), f.size, raw)
    } catch {
        if (id === readId) Object.assign(U, { reading: false, error: 'Impossible de lire ce fichier.' })
    }
}
watch(() => U.text, (t) => {
    if (U.mode !== 'text') return
    U.error = ''
    if (!t) return Object.assign(U, { content: null, bytes: 0, sha: null })
    useContent(t, new Blob([t]).size)
})
const check = computed(() => {
    if (U.content == null) return null
    const fns = definedFunctions(U.content)
    const tooBig = U.bytes > props.maxBytes
    const notHtml = !/<html|<body/i.test(U.content)
    const sh = shows(fns)
    return {
        tooBig,
        notHtml,
        same: U.sha && U.sha === S.file.sha256,
        title: htmlTitle(U.content),
        shows: sh,
        // Comparé au fichier en ligne (seulement pour un fichier qui peut le remplacer)
        compare: tooBig || notHtml || sh.bad ? '' : compareViews(S.file.functions, fns),
        // Raison du refus, dite au-dessus du bouton grisé (même ordre que le serveur)
        refusal: tooBig ? `il dépasse ${kb(props.maxBytes)}` : notHtml ? "ce n'est pas un fichier HTML" : sh.bad ? "la supervision n'afficherait aucune donnée" : '',
    }
})
// Le fichier sera refusé (rouge) : la fenêtre ne décrit pas un effet qui n'aura pas lieu
const blocked = computed(() => !!check.value && (check.value.tooBig || check.value.notHtml || check.value.shows.bad))
// Un fichier identique n'est pas envoyé : il prendrait la place du fichier d'avant (le seul gardé) sans rien changer
const canSend = computed(() => check.value && !U.reading && !U.sending && !U.expired && !blocked.value && !check.value.same)
async function send() {
    if (!canSend.value) return
    U.sending = true
    U.error = ''
    const fd = new FormData()
    fd.append('_method', 'PUT')
    fd.append('html', U.file ?? new Blob([U.content], { type: 'text/html' }), U.file?.name ?? 'index.html')
    const replaced = fileLabel(S.file)
    try {
        await api('/data/superviseur/html', 'POST', fd)
        await reloadFile()
        U.open = false
        say(`Fichier mis en ligne ; ${replaced} devient le fichier d'avant. Les écrans déjà ouverts le verront à leur prochain rechargement.`)
    } catch (e) {
        U.expired = !!e.expired
        U.error = failText('mettre en ligne', e, ', puis choisissez à nouveau le fichier')
    } finally {
        U.sending = false
    }
}

// ─── Remettre en ligne le fichier d'avant ─────────────────────────────────────
const R = reactive({ open: false, busy: false, error: '', expired: false })
const restoreTitle = computed(() => `Remettre en ligne ${prevLabel.value} ?`)
const openRestore = () => Object.assign(R, { open: true, busy: false, error: '', expired: false })
async function restore() {
    R.busy = true
    R.error = ''
    const label = prevLabel.value
    try {
        await api('/data/superviseur/html/previous', 'PUT', {})
        await reloadFile()
        R.open = false
        say(`${cap(label)} est remis en ligne. Les écrans déjà ouverts le verront à leur prochain rechargement.`)
    } catch (e) {
        R.expired = !!e.expired
        R.error = failText('remettre en ligne', e)
    } finally {
        R.busy = false
    }
}

// ─── Bloc 2 : accès ───────────────────────────────────────────────────────────
const origin = typeof window !== 'undefined' ? window.location.origin : ''
const linkOf = (key) => `${origin}/superviseur?key=${encodeURIComponent(key)}`
const link = computed(() => linkOf(S.access.key))
const keyState = computed(() => (S.access.isDefault ? 'clé livrée avec le panel' : `clé changée le ${dateTimeFr(S.access.updatedAt)}`))

const K = reactive({ open: false, key: '', sending: false, fieldError: '', error: '', expired: false, done: false })
function openKey() {
    Object.assign(K, { open: true, key: newKey(), sending: false, fieldError: '', error: '', expired: false, done: false })
}
const kError = computed(() => K.fieldError || keyError(K.key, S.access.key, S.access.isDefault ? S.access.key : null))
watch(() => K.key, () => (K.fieldError = ''))
async function saveKey() {
    if (kError.value || K.sending || K.expired) return
    K.sending = true
    K.error = ''
    try {
        const j = await api('/data/superviseur/key', 'PUT', { key: K.key })
        S.access = j.access
        K.done = true
    } catch (e) {
        if (e.fields?.key) K.fieldError = e.fields.key
        else {
            K.expired = !!e.expired
            K.error = failText('changer la clé', e)
        }
    } finally {
        K.sending = false
    }
}

// ─── Bloc 3 : guide des données ───────────────────────────────────────────────
const G = reactive({ open: false, section: null })
// Guide indisponible : nouvelle lecture (l'échec n'est pas mis en cache) ; pendant la lecture, l'état de chargement
function retryGuide() {
    S.guide = undefined
    router.reload({ only: ['guide'], onFinish: () => S.guide === undefined && (S.guide = props.guide) })
}
const guideDoc = computed(() => {
    const md = S.guide?.markdown
    if (!md || typeof document === 'undefined') return null
    const div = document.createElement('div')
    // « 3 bis. » n'est pas un numéro de liste en markdown : collé à la liste, il devenait la suite d'une puce. Une ligne
    // vide devant en fait un paragraphe à part, et la liste reprend à 4 (revue tour 3, D4)
    div.innerHTML = DOMPurify.sanitize(marked.parse(md.replace(/\n(?=\d+ (?:bis|ter)\. )/g, '\n\n')))
    // Un seul nom pour le document : le titre de la fenêtre (« Guide des données ») remplace le titre du markdown
    if (div.firstElementChild?.tagName === 'H1') div.firstElementChild.remove()
    // Sommaire : les sections (h2) du guide ; tableaux dans un cadre qui défile en largeur
    const toc = [...div.querySelectorAll('h2')].map((h, i) => {
        h.id = `guide-${i}`
        return { id: h.id, t: h.textContent }
    })
    div.querySelectorAll('table').forEach((t) => {
        const w = document.createElement('div')
        w.className = 'tw'
        t.replaceWith(w)
        w.appendChild(t)
    })
    return { html: div.innerHTML, toc }
})
const goTo = (id) => document.getElementById(id)?.scrollIntoView({ block: 'start', behavior: 'smooth' })
// Téléphone : le sommaire est une liste de choix « Aller à la section »
watch(() => G.section, (id) => {
    if (!id) return
    goTo(id)
    nextTick(() => (G.section = null))
})
// Une section de la carte : le guide s'ouvre à sa place (après l'ouverture de la fenêtre)
function openGuideAt(id) {
    G.open = true
    setTimeout(() => document.getElementById(id)?.scrollIntoView({ block: 'start' }), 120)
}
const downloadGuide = () => saveAs(new Blob([S.guide.markdown], { type: 'text/markdown;charset=utf-8' }), 'guide-superviseur.md')

// ─── États pour ui:check et ui:shots (hors production) : rien n'est écrit en base ───────
if (import.meta.env.DEV) {
    const later = (ms) => new Promise((r) => setTimeout(r, ms))
    const loaded = () => until(() => props.direct !== undefined && props.guide !== undefined, 20000)
    const iso = (ms) => new Date(ms).toISOString()
    const BY = 'responsable.exploitation.plateau@exemple.fr'
    const ALL = { live: true, history: true, agentCalls: true }
    // Relevés de p118 (plan § 5) : fichier mis en ligne le 30/11/2026 17:45 (Paris), 703 478 octets, trois fonctions
    // Titres : celui du fichier livré (V3.5.1, relevé), puis les versions suivantes de l'auteur (exemples)
    const FRED = { isDefault: false, size: 703478, sha256: 'ca67bf75e3f8cca777dcaf073315bdd8282a862cf78bd8ae1a92ca43ab33d220', title: 'VOXNODE — Supervision Live V3.6', functions: ALL, updatedAt: '2026-11-30T17:45:58+01:00', by: BY }
    const DELIVERED = { isDefault: true, size: 249205, sha256: '', title: 'VOXNODE — Supervision Live V3.5.1', functions: { live: true, history: false, agentCalls: false }, updatedAt: null, by: null }
    const PREV = { isDefault: false, size: 655360, title: 'VOXNODE — Supervision Live V3.5.2', functions: ALL, updatedAt: '2026-11-28T16:02:00+01:00', by: BY }
    const KEYED = { key: 'b41e07c95a2d4f8e9c3a71d06e5f2b8a', isDefault: false, updatedAt: '2026-11-12T14:05:00+01:00', by: BY }
    const directNow = () => ({ generatedAt: iso(Date.now() - 4000), readAt: iso(Date.now()) })
    const fred = () => Object.assign(S, { file: { ...FRED }, previous: { ...PREV }, access: { ...KEYED }, direct: directNow(), receivedAt: Date.now() })
    // Fichier HTML de n octets (UTF-8) qui définit les fonctions demandées
    const html = (n, defs = ['updateDashboard', 'updateDashboardHistory', 'updateDashboardAgentCalls'], body = '', title = 'VOXNODE — Supervision Live V3.7') => {
        const head = `<!doctype html>\n<html lang="fr">\n<head><meta charset="utf-8"><title>${title}</title></head>\n<body>\n${body}<script>\n${defs.map((d) => `window.${d} = (data) => { /* … */ };`).join('\n')}\n<\/script>\n<!-- `
        const tail = ' -->\n</body>\n</html>\n'
        return head + 'x'.repeat(Math.max(0, n - head.length - tail.length)) + tail
    }
    const upload = async (text, name) => {
        fred()
        openUpload()
        await nextTick()
        Object.assign(U, { file: new File([text], name, { type: 'text/html' }), name })
        await useContent(text, new Blob([text]).size)
    }
    const SET = {
        defaut: async () => { await loaded(); fred() },
        livre: async () => { await loaded(); Object.assign(S, { file: { ...DELIVERED }, previous: null, access: { key: '7f3c9a1e5b2d48f6a0c4e8b1d9f2a6c3', isDefault: true, updatedAt: null, by: null } }) },
        chargement: async () => { await loaded(); fred(); Object.assign(S, { direct: undefined, guide: undefined }) },
        'direct-indisponible': async () => { await loaded(); fred(); S.direct = { error: 'API téléphonie injoignable' } },
        'direct-ancien': async () => { await loaded(); fred(); Object.assign(S, { direct: { generatedAt: iso(Date.now() - 1203000), readAt: iso(Date.now() - 1200000) }, receivedAt: Date.now() - 1200000 }) },
        'fonction-absente': async () => { await loaded(); fred(); S.file.functions = { live: true, history: true, agentCalls: false } },
        'sans-updatedashboard': async () => { await loaded(); fred(); S.file.functions = { live: false, history: true, agentCalls: true } },
        'avant-livre': async () => { await loaded(); fred(); S.previous = { ...DELIVERED } },
        'avant-sans-updatedashboard': async () => { await loaded(); fred(); S.previous.functions = { live: false, history: false, agentCalls: false } },
        'guide-indisponible': async () => { await loaded(); fred(); S.guide = { error: 'API téléphonie injoignable' } },
        'cle-longue': async () => { await loaded(); fred(); S.access.key = 'aZ09_-'.repeat(21) + 'Qz' },
        'telechargement-erreur': async () => { await loaded(); fred(); say('Impossible de télécharger le fichier. Erreur : HTTP 500', 'error') },
        'mise-en-ligne-vide': async () => { await loaded(); fred(); openUpload() },
        'mise-en-ligne-lecture': async () => { await loaded(); fred(); openUpload(); Object.assign(U, { name: 'supervision-v3.7.html', reading: true }) },
        'mise-en-ligne-fichier': async () => { await loaded(); await upload(html(718900), 'supervision-v3.7.html') },
        'mise-en-ligne-identique': async () => { await loaded(); await upload(html(703478, undefined, '', FRED.title), 'index.html'); U.sha = S.file.sha256 },
        'mise-en-ligne-facultative-absente': async () => { await loaded(); await upload(html(249205, ['updateDashboard'], '', DELIVERED.title), 'supervision-livree.html') },
        // Une vue perdue et une vue en plus
        'mise-en-ligne-vues-echangees': async () => { await loaded(); await upload(html(512000, ['updateDashboard', 'updateDashboardAgentCalls']), 'supervision-v3.7.html'); S.file.functions = { live: true, history: true, agentCalls: false } },
        'mise-en-ligne-sans-titre': async () => { await loaded(); await upload(html(718900).replace(/<title>.*<\/title>/, ''), 'supervision.html') },
        'mise-en-ligne-colle': async () => {
            await loaded()
            fred()
            openUpload()
            setMode('text')
            U.text = html(2400, undefined, '<!-- utf-8 : a => b, a <= b -->\n').replace(/x{200,}/, '\n' + '  <div class="kpi">…</div>\n'.repeat(12))
            await later(100)
        },
        'mise-en-ligne-trop-gros': async () => { await loaded(); await upload(html(972801), 'supervision-avec-images-integrees.html') },
        'mise-en-ligne-non-html': async () => { await loaded(); await upload('{ "agents": [], "service": {} }\n', 'donnees.json') },
        'mise-en-ligne-non-conforme': async () => { await loaded(); await upload(html(512000, [], '<script>fetch("/superviseur/data").then((r) => r.json()).then((data) => updateDashboard(data))<\/script>\n'), 'supervision-brouillon.html') },
        'mise-en-ligne-envoi': async () => { await loaded(); await upload(html(718900), 'supervision-v3.7.html'); U.sending = true },
        'mise-en-ligne-erreur': async () => { await loaded(); await upload(html(718900), 'supervision-v3.7.html'); U.error = 'Impossible de mettre en ligne. Erreur : HTTP 500' },
        'mise-en-ligne-413': async () => { await loaded(); await upload(html(718900), 'supervision-v3.7.html'); U.error = `Impossible de mettre en ligne. Erreur : le serveur a refusé le fichier comme trop gros (HTTP 413) : sa limite est plus basse que ${kb(props.maxBytes)}` },
        // Comme après la réponse du serveur : le fichier envoyé est en ligne, celui du 30 nov. devient le fichier d'avant
        'mise-en-ligne-faite': async () => {
            await loaded()
            fred()
            const replaced = fileLabel(S.file)
            Object.assign(S, { previous: { ...FRED }, file: { ...FRED, size: 718902, sha256: 'f0', title: 'VOXNODE — Supervision Live V3.7', updatedAt: iso(Date.now() - 2000) } })
            say(`Fichier mis en ligne ; ${replaced} devient le fichier d'avant. Les écrans déjà ouverts le verront à leur prochain rechargement.`)
        },
        'remise-en-ligne-faite': async () => {
            await loaded()
            fred()
            const label = prevLabel.value
            // Comme le serveur : le fichier remis en ligne garde sa date et son auteur d'origine, la remise est notée à part
            Object.assign(S, { file: { ...PREV, sha256: 'f1', restored: { at: iso(Date.now() - 2000), by: BY } }, previous: { ...FRED } })
            say(`${cap(label)} est remis en ligne. Les écrans déjà ouverts le verront à leur prochain rechargement.`)
        },
        'session-expiree': async () => { await loaded(); await upload(html(718900), 'supervision-v3.7.html'); Object.assign(U, { expired: true, error: failText('mettre en ligne', { expired: true }, ', puis choisissez à nouveau le fichier') }) },
        'remise-en-ligne': async () => { await loaded(); fred(); openRestore() },
        'remise-en-ligne-perte': async () => { await loaded(); fred(); S.previous.functions = { live: true, history: false, agentCalls: false }; openRestore() },
        'remise-en-ligne-session-expiree': async () => { await loaded(); fred(); openRestore(); Object.assign(R, { expired: true, error: failText('remettre en ligne', { expired: true }) }) },
        'remise-en-ligne-erreur': async () => { await loaded(); fred(); openRestore(); R.error = 'Impossible de remettre en ligne. Erreur : HTTP 500' },
        cle: async () => { await loaded(); fred(); openKey() },
        'cle-invalide': async () => { await loaded(); fred(); openKey(); K.key = 'a1b2c3d4e5' },
        'cle-identique': async () => { await loaded(); fred(); openKey(); K.key = S.access.key },
        'cle-erreur': async () => { await loaded(); fred(); openKey(); K.error = 'Impossible de changer la clé. Erreur : HTTP 500' },
        'cle-faite': async () => { await loaded(); fred(); openKey(); Object.assign(K, { done: true }); S.access = { key: K.key, isDefault: false, updatedAt: iso(Date.now()), by: BY } },
        guide: async () => { await loaded(); fred(); G.open = true },
    }
    onMounted(() => {
        window.__uiStates = Object.keys(SET)
        window.__uiSetState = async (name) => {
            if (!SET[name]) throw new Error(`état inconnu : ${name}`)
            await SET[name]()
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
    <Head title="Superviseur" />
    <AppLayout width="form">
        <div class="ui-page">
            <div class="ui-head">
                <h1 class="ui-h1">Superviseur</h1>
            </div>

            <!-- Bloc 1 : la supervision marche-t-elle ? -->
            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">Fichier en ligne</h2>
                    <div class="ui-sec-tools">
                        <a class="ui-btn" href="/superviseur" target="_blank" rel="noopener"><ExternalLink :size="15" :stroke-width="2" />Ouvrir la supervision</a>
                        <button type="button" class="ui-btn" @click="download"><Download :size="15" :stroke-width="2" />Télécharger le fichier</button>
                        <button type="button" class="ui-btn" data-shot="mettre-en-ligne" @click="openUpload"><Upload :size="15" :stroke-width="2" />Mettre en ligne un fichier</button>
                    </div>
                </div>
                <Notice v-if="N.text" :text="N.text" :tone="N.tone" @close="N.text = ''" />
                <div class="ui-card pad">
                    <dl class="ui-facts">
                        <div>
                            <dt title="Titre du fichier (balise title), qui porte en général sa version">Titre</dt>
                            <dd :class="!S.file.title && 'nil'">{{ S.file.title ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt title="Date et auteur de la mise en ligne de ce fichier depuis cette page. Un fichier remis en ligne garde sa date d'origine ; la remise est écrite dessous. Les écrans déjà ouverts gardent l'ancien fichier jusqu'à leur rechargement">Mis en ligne</dt>
                            <dd>
                                {{ S.file.isDefault ? 'fichier livré avec le panel' : dateTimeFr(S.file.updatedAt) }}
                                <By v-if="S.file.by" :email="S.file.by" />
                                <By v-if="S.file.restored?.by" :email="S.file.restored.by" :prefix="`remis en ligne le ${dateTimeFr(S.file.restored.at)} `" />
                                <span v-else-if="S.file.restored" class="dsub">remis en ligne le {{ dateTimeFr(S.file.restored.at) }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt title="Le serveur refuse un fichier de plus de 950 Ko">Taille</dt>
                            <dd>{{ kb(S.file.size) }}<span class="dsub">limite {{ kb(maxBytes) }}</span></dd>
                        </div>
                        <div>
                            <dt title="Fonctions du guide des données définies dans le fichier : updateDashboard (le direct), updateDashboardHistory (les journées passées), updateDashboardAgentCalls (les appels d'un agent). Leur présence ne prouve pas qu'elles marchent">Affiche</dt>
                            <dd :class="fileShows.bad && 'bad'">{{ fileShows.text }}<span v-if="fileShows.sub" class="dsub" :title="fileShows.tip"><code v-if="fileShows.code" class="mono">{{ fileShows.code }}</code> {{ fileShows.sub }}</span></dd>
                        </div>
                        <div class="with-act">
                            <dt title="Heure à laquelle la téléphonie a envoyé ces données au panel (même source et même cache de 5 s que Live). Les totaux du jour y ont jusqu'à 30 s de retard">Données du direct</dt>
                            <dd v-if="S.direct === undefined || reading"><span class="ui-sk sk-v" /></dd>
                            <dd v-else-if="S.direct.error" class="bad">indisponibles : {{ S.direct.error }}</dd>
                            <dd v-else :title="directAt">reçues de la téléphonie {{ ago(now - directAge * 1000, now) }}</dd>
                            <span v-if="S.direct !== undefined && !reading" class="act"><button type="button" class="ui-lnk" @click="reread">Relire</button></span>
                        </div>
                        <div class="with-act">
                            <dt title="Fichier remplacé par la dernière mise en ligne. Le remettre en ligne échange les deux fichiers">Fichier d'avant</dt>
                            <dd v-if="!S.previous" class="nil">—</dd>
                            <dd v-else>
                                {{ S.previous.isDefault ? 'fichier livré avec le panel' : dateTimeFr(S.previous.updatedAt) }} · {{ kb(S.previous.size) }}
                                <span v-if="S.previous.title" class="dsub">{{ S.previous.title }}</span>
                                <By v-if="S.previous.by" :email="S.previous.by" />
                                <!-- Une seule règle (comme « Affiche ») : l'effet en rouge, la cause technique en gris -->
                                <span v-if="prevShows.bad" class="dsub bad">n'affiche aucune donnée</span>
                                <span v-if="prevShows.bad" class="dsub"><code class="mono">updateDashboard</code> absente du fichier</span>
                                <span v-else-if="prevShows.sub" class="dsub" :title="prevShows.tip">{{ prevShows.sub }}</span>
                            </dd>
                            <span v-if="S.previous && !prevShows.bad" class="act"><button type="button" class="ui-lnk" @click="openRestore">Remettre en ligne</button></span>
                        </div>
                    </dl>
                </div>
            </section>

            <!-- Bloc 2 : accès sans compte -->
            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">Accès</h2>
                    <div class="ui-sec-tools">
                        <button type="button" class="ui-btn" data-shot="cle" @click="openKey"><KeyRound :size="15" :stroke-width="2" />Changer la clé</button>
                    </div>
                </div>
                <div class="ui-card pad">
                    <dl class="ui-facts">
                        <div class="with-act">
                            <dt title="Ouvre la supervision sans compte du panel. À donner seulement aux personnes qui doivent la voir">Lien sans compte</dt>
                            <dd><span class="mono" :title="link">/superviseur?key={{ maskKey(S.access.key) }}</span><span class="dsub">{{ keyState }}</span><By v-if="!S.access.isDefault && S.access.by" :email="S.access.by" /></dd>
                            <span class="act">
                                <button type="button" class="ui-lnk" @click="copy('link', link)">{{ copyLabel('link', 'Copier le lien') }}</button>
                            </span>
                        </div>
                    </dl>
                </div>
            </section>

            <!-- Bloc 3 : guide des données -->
            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">Guide des données</h2>
                    <span class="ui-sec-sub">à donner avec le fichier en ligne</span>
                    <div class="ui-sec-tools">
                        <button type="button" class="ui-btn" data-shot="guide" :disabled="!S.guide?.markdown" @click="G.open = true"><BookOpen :size="15" :stroke-width="2" />Lire</button>
                        <button type="button" class="ui-btn" :disabled="!S.guide?.markdown" @click="downloadGuide"><Download :size="15" :stroke-width="2" />Télécharger le guide</button>
                        <button type="button" class="ui-btn" :disabled="!S.guide?.markdown" @click="copy('guide', S.guide.markdown)"><Check v-if="copied.guide === 'ok'" :size="15" :stroke-width="2" /><Copy v-else :size="15" :stroke-width="2" />{{ copyLabel('guide', 'Copier le guide') }}</button>
                    </div>
                </div>
                <!-- Dans une carte, comme les autres blocs : les sections du guide, chacune ouvre le guide à sa place -->
                <div v-if="!S.guide?.error" class="ui-card pad">
                    <dl class="ui-facts">
                        <div>
                            <dt title="Sections du guide : chacune ouvre le guide à sa place">Sections</dt>
                            <dd v-if="S.guide === undefined"><span class="ui-sk sk-v" /></dd>
                            <dd v-else-if="!guideDoc?.toc.length" class="nil">—</dd>
                            <!-- Comme le sommaire de la fenêtre : liens côte à côte, passage à la ligne voulu (data-ui-ok) -->
                            <dd v-else class="toc-in" data-ui-ok><button v-for="x in guideDoc.toc" :key="x.id" type="button" class="ui-lnk" @click="openGuideAt(x.id)">{{ x.t }}</button></dd>
                        </div>
                    </dl>
                </div>
                <!-- Erreur de chargement : message du kit avec « Réessayer » (l'échec n'est pas mis en cache) ; les outils restent, désactivés -->
                <Notice v-if="S.guide?.error" :text="`Guide indisponible : ${S.guide.error}`" tone="error" action="Réessayer" :closable="false" @act="retryGuide" />
            </section>
        </div>

        <!-- Mettre en ligne un fichier -->
        <DetailDialog v-model:open="U.open" title="Mettre en ligne un fichier" fit>
            <div class="dlg">
                <div class="ui-seg" role="tablist">
                    <button type="button" role="tab" :class="U.mode === 'file' && 'on'" @click="setMode('file')">Fichier</button>
                    <button type="button" role="tab" :class="U.mode === 'text' && 'on'" @click="setMode('text')">Texte collé</button>
                </div>
                <div class="pick-in">
                    <div v-if="U.mode === 'file'" class="pick">
                        <input ref="fileInput" type="file" accept=".html,.htm,text/html" hidden @change="pick" />
                        <button type="button" class="ui-btn" @click="fileInput.click()"><Upload :size="15" :stroke-width="2" />{{ U.name ? 'Choisir un autre fichier' : 'Choisir un fichier' }}</button>
                        <span v-if="U.name" class="fname" :title="U.name">{{ U.name }}</span>
                    </div>
                    <!-- mono : demande au coordinateur (TextArea mono, .ui-input.mono) ; sans effet tant que le kit ne l'a pas -->
                    <TextArea v-else v-model="U.text" mono :rows="12" placeholder="<!doctype html>…" label="HTML de la supervision" />
                    <!-- Ce qui sera accepté, tant que rien n'est choisi (ensuite, les faits le disent) -->
                    <p v-if="!check && !U.reading" class="ui-note">Fichier HTML de {{ kb(maxBytes) }} au plus, qui définit <code class="mono">updateDashboard</code></p>
                </div>

                <p v-if="U.reading" class="reading">Lecture du fichier…</p>
                <dl v-else-if="check" class="ui-facts">
                    <div v-if="!check.same">
                        <dt title="Titre du fichier (balise title), qui porte en général sa version">Titre</dt>
                        <dd :class="!check.title && 'nil'">{{ check.title ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt>Taille</dt>
                        <dd v-if="check.tooBig" class="bad">{{ kb(U.bytes) }} : trop gros ({{ kb(maxBytes) }} au plus)</dd>
                        <dd v-else>{{ kb(U.bytes) }}<span class="dsub">{{ check.same ? 'identique au fichier en ligne : rien à mettre en ligne' : `en ligne : ${kb(S.file.size)} · limite ${kb(maxBytes)}` }}</span></dd>
                    </div>
                    <div v-if="check.notHtml">
                        <dt>Format</dt>
                        <dd class="bad">pas un fichier HTML (ni &lt;html ni &lt;body)</dd>
                    </div>
                    <div v-if="!check.same">
                        <dt>Affiche</dt>
                        <dd v-if="check.shows.bad" class="bad">{{ check.shows.text }}<span class="dsub"><code class="mono">{{ check.shows.code }}</code> {{ check.shows.sub }}</span></dd>
                        <dd v-else>{{ check.shows.text }}<span v-if="check.compare" class="dsub" :title="check.shows.tip"><template v-for="(x, i) in check.compare" :key="i">{{ i ? ' ; ' : '' }}<span :class="x.bad && 'bad'">{{ x.t }}</span></template></span></dd>
                    </div>
                    <div v-if="!check.same && !blocked">
                        <dt title="Le panel ne garde qu'un fichier d'avant : la mise en ligne y range le fichier en ligne, à la place du précédent">Remplace</dt>
                        <dd>
                            {{ onlineLabel }} · {{ kb(S.file.size) }}
                            <span v-if="S.file.title" class="dsub">{{ S.file.title }}</span>
                            <span class="dsub">devient le fichier d'avant</span>
                            <span v-if="S.previous" class="dsub">{{ prevLabel }} ne sera plus gardé</span>
                        </dd>
                    </div>
                </dl>
                <p v-if="check && !check.same && !blocked && !U.reading" class="effect">{{ EFFECT }}</p>
                <p v-if="check && blocked && !U.reading" class="effect bad">Ce fichier ne peut pas être mis en ligne : {{ check.refusal }}.</p>
                <Notice v-if="U.error" :text="U.error" tone="error" :action="U.expired ? 'Recharger la page' : ''" :closable="!U.expired" @act="reloadPage" @close="U.error = ''" />
            </div>
            <template #foot>
                <span class="grow" />
                <button type="button" class="ui-btn" @click="U.open = false">Annuler</button>
                <button type="button" class="ui-btn primary" :disabled="!canSend" @click="send">{{ U.sending ? 'Mise en ligne…' : 'Mettre en ligne' }}</button>
            </template>
        </DetailDialog>

        <!-- Remettre en ligne le fichier d'avant -->
        <!-- Mêmes faits que la fenêtre de mise en ligne (Titre, Taille, Affiche, Remplace), même phrase d'effet -->
        <ConfirmDialog v-if="S.previous" v-model:open="R.open" :title="restoreTitle" :action="R.busy ? 'Remise en ligne…' : 'Remettre en ligne'" :busy="R.busy" @confirm="restore">
            <dl class="ui-facts cf-facts">
                <div>
                    <dt>Titre</dt>
                    <dd :class="!S.previous.title && 'nil'">{{ S.previous.title ?? '—' }}</dd>
                </div>
                <div>
                    <dt>Taille</dt>
                    <dd>{{ kb(S.previous.size) }}</dd>
                </div>
                <div>
                    <dt>Affiche</dt>
                    <dd>{{ prevShows.text }}<span class="dsub" :title="prevShows.tip"><template v-for="(x, i) in compareViews(S.file.functions, S.previous.functions)" :key="i">{{ i ? ' ; ' : '' }}<span :class="x.bad && 'bad'">{{ x.t }}</span></template></span></dd>
                </div>
                <div>
                    <dt>Remplace</dt>
                    <dd>
                        {{ onlineLabel }} · {{ kb(S.file.size) }}
                        <span v-if="S.file.title" class="dsub">{{ S.file.title }}</span>
                        <span class="dsub">devient le fichier d'avant</span>
                    </dd>
                </div>
            </dl>
            <p class="effect cf-effect">{{ EFFECT }}</p>
            <Notice v-if="R.error" :text="R.error" tone="error" :action="R.expired ? 'Recharger la page' : ''" :closable="!R.expired" @act="reloadPage" @close="R.error = ''" />
        </ConfirmDialog>

        <!-- Changer la clé -->
        <DetailDialog v-model:open="K.open" title="Changer la clé" fit>
            <div v-if="!K.done" class="dlg key">
                <p class="effect">Le lien actuel ne marchera plus. Tous les écrans de supervision ouverts, avec ou sans compte, cesseront d'être mis à jour sans le signaler : il faut les recharger, et envoyer le nouveau lien aux personnes qui l'utilisaient. Le panel ne garde pas l'ancienne clé.</p>
                <FormRow label="Nouvelle clé" for="sv-key" hint="16 à 128 caractères : lettres, chiffres, - et _" :error="K.key ? kError : ''">
                    <TextField id="sv-key" v-model="K.key" mono :invalid="!!(K.key && kError)" />
                </FormRow>
                <Notice v-if="K.error" :text="K.error" tone="error" :action="K.expired ? 'Recharger la page' : ''" :closable="!K.expired" @act="reloadPage" @close="K.error = ''" />
            </div>
            <div v-else class="dlg key">
                <p class="effect">Nouvelle clé enregistrée. Envoyez ce lien aux personnes qui gardent l'accès, et rechargez les écrans ouverts.</p>
                <dl class="ui-facts">
                    <div>
                        <dt>Nouveau lien</dt>
                        <dd class="mono">{{ linkOf(K.key) }}</dd>
                    </div>
                </dl>
            </div>
            <template #foot>
                <template v-if="!K.done">
                    <span class="grow" />
                    <button type="button" class="ui-btn" @click="K.open = false">Annuler</button>
                    <!-- Rouge seulement quand il est utilisable : grisé, il prend le :disabled du bouton principal -->
                    <button type="button" :class="kError || K.sending || K.expired ? 'ui-btn primary' : 'ui-btn primary danger'" :disabled="!!kError || K.sending || K.expired" @click="saveKey">{{ K.sending ? 'Enregistrement…' : 'Changer la clé' }}</button>
                </template>
                <template v-else>
                    <span class="grow" />
                    <button type="button" class="ui-btn" @click="K.open = false">Fermer</button>
                    <button type="button" class="ui-btn primary" @click="copy('newLink', linkOf(K.key))"><Check v-if="copied.newLink === 'ok'" :size="15" :stroke-width="2" /><Copy v-else :size="15" :stroke-width="2" />{{ copyLabel('newLink', 'Copier le lien') }}</button>
                </template>
            </template>
        </DetailDialog>

        <!-- Guide des données -->
        <DetailDialog v-model:open="G.open" title="Guide des données" fit>
            <template #actions>
                <button type="button" class="ui-btn" @click="downloadGuide"><Download :size="15" :stroke-width="2" />Télécharger le guide</button>
                <button type="button" class="ui-btn" @click="copy('guideDlg', S.guide.markdown)"><Check v-if="copied.guideDlg === 'ok'" :size="15" :stroke-width="2" /><Copy v-else :size="15" :stroke-width="2" />{{ copyLabel('guideDlg', 'Copier le guide') }}</button>
            </template>
            <div v-if="guideDoc" class="guide">
                <nav v-if="guideDoc.toc.length" class="toc" aria-label="Sections du guide">
                    <button v-for="x in guideDoc.toc" :key="x.id" type="button" class="ui-lnk" @click="goTo(x.id)">{{ x.t }}</button>
                </nav>
                <div v-if="guideDoc.toc.length" class="toc-sel">
                    <SelectField v-model="G.section" :options="guideDoc.toc.map((x) => ({ value: x.id, label: x.t }))" placeholder="Aller à la section" label="Aller à la section" width="100%" />
                </div>
                <!-- eslint-disable-next-line vue/no-v-html -->
                <article class="prose" v-html="guideDoc.html" />
            </div>
        </DetailDialog>
    </AppLayout>
</template>

<style scoped>
/* Mise en page seulement : les rôles (boutons, champs, faits, messages, fenêtres) viennent du kit et de theme.css */
.bad { color: var(--neg); }
.ui-sec-sub.bad { color: var(--neg); }
/* Ligne sous la valeur d'un fait (auteur, limite, détail) : demande au coordinateur (.ui-facts .sub) */
.dsub { display: block; font-size: 12px; line-height: 17px; color: var(--tx-3); }
.dsub.bad { color: var(--neg); }
dd.bad .dsub { color: var(--tx-3); }
.mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; }
.dsub .mono { font-size: 11.5px; }
/* Fait avec une action (lien texte .ui-lnk) à droite, à x constant, sur la ligne de base de la valeur */
.ui-facts > .with-act { grid-template-columns: var(--facts-lw) minmax(0, 1fr) auto; }
.sk-v { display: inline-block; width: 140px; height: 12px; margin: 0; vertical-align: -1px; }

/* Fenêtres */
.dlg { display: flex; flex-direction: column; gap: 16px; width: 640px; max-width: 100%; padding: 20px; box-sizing: border-box; }
.dlg .ui-seg { align-self: flex-start; }
.pick-in { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
.pick { display: flex; align-items: center; gap: 12px; min-width: 0; }
.fname { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--tx-2); }
.reading { margin: 0; color: var(--tx-3); }
.effect { margin: 0; color: var(--tx-2); line-height: 1.5; }
.effect.bad { color: var(--neg); }
/* Faits de la confirmation de remise en ligne (fenêtre de 440 px) : libellés courts, colonne resserrée */
.cf-facts { --facts-lw: 72px; margin: 4px 0 12px; }
.cf-effect { margin-bottom: 4px; }
.grow { flex: 1; }

/* Guide : sommaire puis texte (rendu du markdown de voxnode118) ; demande au coordinateur : .ui-prose dans theme.css.
   Largeur des deux autres fenêtres (640 px) : le texte y fait au plus ≈ 80 caractères, et le sommaire, le texte, le code et
   les tableaux (2 ou 3 colonnes) finissent au même bord droit que l'en-tête (revue tour 3, D3) */
.guide { width: 640px; max-width: 100%; padding: 20px 20px 28px; box-sizing: border-box; }
.toc-sel { display: none; }
.toc-in { display: flex; flex-wrap: wrap; gap: 4px 16px; }
.toc { display: flex; flex-wrap: wrap; gap: 4px 16px; padding-bottom: 14px; margin-bottom: 4px; border-bottom: 1px solid var(--line); font-size: 13px; }
.prose { color: var(--tx); font-size: 13px; line-height: 1.6; }
.prose > :deep(:first-child) { margin-top: 0; }
/* Aucun titre du contenu au-dessus du titre de la fenêtre (17 px) */
.prose :deep(h1) { margin: 18px 0 8px; font-size: 16px; font-weight: 600; letter-spacing: -0.012em; }
.prose :deep(h2) { margin: 26px 0 8px; font-size: 15px; font-weight: 600; letter-spacing: -0.012em; scroll-margin-top: 12px; }
.prose :deep(h3), .prose :deep(h4) { margin: 18px 0 6px; font-size: 14px; font-weight: 600; }
.prose :deep(p) { margin: 0 0 10px; color: var(--tx-2); }
.prose :deep(ul), .prose :deep(ol) { margin: 0 0 10px; padding-left: 20px; color: var(--tx-2); }
.prose :deep(ul) { list-style: disc; }
.prose :deep(ol) { list-style: decimal; }
.prose :deep(li) { margin: 2px 0; }
.prose :deep(li::marker) { color: var(--tx-4); }
.prose :deep(strong) { color: var(--tx); font-weight: 600; }
.prose :deep(a) { color: var(--acc); }
.prose :deep(code) { padding: 1px 4px; border-radius: 4px; background: var(--bg-muted); color: var(--tx); font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; }
/* Code : un guide se lit d'un trait ; les lignes longues passent à la ligne, rien n'est caché dans un défilement */
.prose :deep(pre) { margin: 0 0 12px; padding: 10px 12px; white-space: pre-wrap; overflow-wrap: anywhere; border: 1px solid var(--line); border-radius: 7px; background: var(--bg-sub); }
.prose :deep(pre code) { padding: 0; background: none; font-size: 12px; line-height: 18px; }
.prose :deep(.tw) { margin: 0 0 12px; overflow-x: auto; border: 1px solid var(--line); border-radius: 7px; }
.prose :deep(table) { border-collapse: collapse; font-size: 12.5px; }
.prose :deep(th), .prose :deep(td) { padding: 6px 10px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
.prose :deep(th) { border-bottom-color: var(--line-2); color: var(--tx-3); font-weight: 500; white-space: nowrap; }
.prose :deep(tr:last-child td) { border-bottom: 0; }
.prose :deep(hr) { margin: 18px 0; border: 0; border-top: 1px solid var(--line); }
.prose :deep(blockquote) { margin: 0 0 10px; padding-left: 12px; border-left: 2px solid var(--line-2); color: var(--tx-3); }

@media (max-width: 900px) {
    .dlg, .guide { padding: 14px; }
}
@media (max-width: 600px) {
    /* Téléphone : même colonne de libellé que theme.css (110 px au plus) ; l'action passe sous la valeur, dans sa colonne */
    .ui-facts > .with-act { grid-template-columns: min(var(--facts-lw), 110px) minmax(0, 1fr); gap: 2px 12px; }
    .with-act dt { grid-row: span 2; }
    .with-act .act { grid-column: 2; margin-top: 4px; }
    /* Une seule règle pour les outils de bloc : un par rangée, sur toute la largeur (jamais de rangée en drapeau) */
    .ui-sec-tools { flex-direction: column; align-items: stretch; }
    /* Sommaire du guide : une liste de choix au lieu de sept lignes de liens */
    .toc { display: none; }
    .toc-sel { display: block; padding-bottom: 14px; margin-bottom: 4px; border-bottom: 1px solid var(--line); }
}
</style>
