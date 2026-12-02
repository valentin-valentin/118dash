<script setup>
/**
 * Testeurs, vue « API des sources » : une vraie demande de numéro, faite par le panel avec la clé de la source (plan § 7).
 * Blocs : A1 Demande de numéro (formulaire), A2 Résultat, A3 Dernières demandes (ce navigateur, jamais la clé).
 */
import { useMediaQuery } from '@vueuse/core'
import { computed, inject, onMounted, reactive, ref, watch } from 'vue'
import CopyButton from '@/components/kit/CopyButton.vue'
import FormRow from '@/components/kit/FormRow.vue'
import ScrollBox from '@/components/kit/ScrollBox.vue'
import SelectField from '@/components/kit/SelectField.vue'
import UndoBar from '@/components/kit/UndoBar.vue'
import { getJson, hms, phone, postJson, readStore, storeAvailable, when, writeStore } from '@/lib/testeurs'
import EntityName from '@/components/kit/EntityName.vue'
import { colorOf } from '@/lib/entityColor'

const DEFAULT_URL = 'http://api.118.ae'
const URL_KEY = 'api_tester_url'
const HISTORY_KEY = 'testeurs-api'
const HISTORY_MAX = 30
// Ancien historique, qui gardait les clés API en clair : supprimé
writeStore('api_tester_history', null)

// ─── Sources ────────────────────────────────────────────────────────────────
const src = reactive({ list: null, error: null })
let demo = false // états de démonstration : la vraie liste ne remplace plus celle de l'état
async function loadSources() {
    try {
        const list = await getJson('/data/api-tester/sources')
        if (demo) return
        src.list = list
        src.error = null
    } catch (e) {
        if (!demo) src.error = e.message
    }
}
const sourceOptions = computed(() => (src.list ?? []).map((s) => ({ value: s.id, label: s.fingerprint_required ? `${s.label} · fingerprint obligatoire` : s.label })))
const presetId = Number(new URLSearchParams(window.location.search).get('source_id')) || null

// ─── Formulaire (A1) ────────────────────────────────────────────────────────
const form = reactive({ source_id: null, fingerprint: '', ip: '', url: readStore(URL_KEY, DEFAULT_URL) || DEFAULT_URL })
watch(() => src.list, (list) => {
    if (!list || form.source_id) return
    form.source_id = list.some((s) => s.id === presetId) ? presetId : null
})
watch(() => form.url, (v) => writeStore(URL_KEY, v && v !== DEFAULT_URL ? v : null))
const source = computed(() => (src.list ?? []).find((s) => s.id === form.source_id) ?? null)
// Masque d'affichage (pas une protection : la clé est envoyée au navigateur, comme dans la fiche Source)
const mask = (k) => (!k ? '—' : k.length > 10 ? `${k.slice(0, 4)}…${k.slice(-4)}` : `${k.slice(0, 2)}…`)
const rand = (n) => Array.from(crypto.getRandomValues(new Uint8Array(n)), (b) => (b % 16).toString(16)).join('')
const randIp = () => `${1 + Math.floor(Math.random() * 222)}.${Math.floor(Math.random() * 256)}.${Math.floor(Math.random() * 256)}.${1 + Math.floor(Math.random() * 254)}`
const pickFp = ref('')
const pickIp = ref('')
watch(pickFp, (v) => v && ((form.fingerprint = v === '@rand' ? rand(32) : v), (pickFp.value = '')))
watch(pickIp, (v) => v && ((form.ip = v === '@rand' ? randIp() : v), (pickIp.value = '')))
const IPV4 = /^(25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)(\.(25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)){3}$/
const ipOk = (v) => IPV4.test(v) || (/^[0-9a-f:.]+$/i.test(v) && v.includes(':') && v.split(':').length <= 9)
const fpErr = computed(() => (form.fingerprint.length > 255 ? `255 caractères au plus (${form.fingerprint.length})` : ''))
const ipErr = computed(() => (form.ip.trim() && !ipOk(form.ip.trim()) ? 'Adresse IP invalide' : ''))
const urlErr = computed(() => (/^https?:\/\/[^\s/]+/i.test(form.url.trim()) ? '' : 'Adresse invalide : http://… ou https://…'))
const blockReason = computed(() => {
    if (!source.value) return 'Choisir une source'
    if (source.value.fingerprint_required && !form.fingerprint.trim() && !form.ip.trim()) return 'Fingerprint ou IP obligatoire pour cette source'
    return fpErr.value || ipErr.value || urlErr.value || ''
})

// ─── Envoi et résultat (A2) ─────────────────────────────────────────────────
const sending = ref(false)
const result = ref(null) // { …réponse du panel, request: { source_id, fingerprint, ip, url } }
async function send() {
    if (blockReason.value || sending.value) return
    sending.value = true
    const request = { source_id: form.source_id, fingerprint: form.fingerprint.trim(), ip: form.ip.trim(), url: form.url.trim().replace(/\/+$/, '') }
    try {
        const r = await postJson('/data/api-tester/proxy', { api_url: request.url, source_id: request.source_id, fingerprint: request.fingerprint || null, ip: request.ip || null })
        result.value = { ...r, request }
    } catch (e) {
        result.value = { failure: 'error', message: e.message, status: 0, at: new Date().toISOString(), source_name: source.value?.label, url: `${request.url}/api/phonenumber`, sent: {}, request }
    } finally {
        sending.value = false
    }
    remember(result.value)
}
const isOk = (r) => r.status >= 200 && r.status < 300 && r.data?.success === true
function codeText(r) {
    if (r.failure === 'unreachable') return `Injoignable : ${unreachable(r.message)}`
    if (r.failure === 'error') return `Erreur : ${r.message}`
    const s = r.status
    const err = r.data?.error
    if (isOk(r)) return `${s} · numéro donné`
    if (s === 401) return '401 · clé API refusée'
    if (s === 422) return err === 'fingerprint_or_ip_required' ? '422 · fingerprint ou IP obligatoire' : '422 · requête refusée'
    if (s === 503) return '503 · aucun numéro disponible'
    if (s >= 300 && s < 400) return `${s} · redirection (réponse non JSON)`
    if (!r.data) return `${s} · réponse non JSON`
    return `${s} · ${err || r.statusText || 'échec'}`
}
// Cause d'une adresse injoignable, en mots (le message cURL entier reste dans « Réponse brute », remarque O13)
function unreachable(msg = '') {
    const n = Number(String(msg).match(/cURL error (\d+)/)?.[1])
    if (n === 6) return 'adresse introuvable'
    if (n === 7) return 'connexion refusée'
    if (n === 28) return 'pas de réponse en 10 s'
    if (n === 35 || n === 60) return 'certificat ou connexion sécurisée refusés'
    return 'pas de réponse'
}
const CODES_TIP = '200 : numéro donné · 401 : clé API inconnue · 422 : fingerprint ou IP obligatoire pour cette source · 503 : aucun numéro disponible pour cette source · 3xx : redirection, la réponse n\'est pas du JSON · Injoignable : l\'adresse ne répond pas'
const assigned = (r) => {
    if (!r.data?.phonenumber) return ''
    if (!r.assigned_at) return ''
    // Même règle que number_displays.new_number (voxnode118 NumberDisplays) : attribué à partir de la seconde où la demande
    // part ; ici sur l'horloge de 118dash (glossaire)
    return new Date(r.assigned_at).getTime() >= Math.floor(new Date(r.at).getTime() / 1000) * 1000 ? 'nouveau' : `déjà attribué depuis ${when(r.assigned_at, new Date(r.at).getTime())}`
}
// Mêmes mots dans Résultat et Dernières demandes : « nouveau » ou « déjà attribué », l'heure seulement dans Résultat (D9, O6)
const assignedKind = (r) => { const a = assigned(r); return !a ? null : a === 'nouveau' ? 'new' : 'old' }
const ASSIGNED = { new: 'nouveau', old: 'déjà attribué' }
const ASSIGNED_TIP = "nouveau : numéro attribué par cette demande ; déjà attribué : le même visiteur (fingerprint ou IP) l'avait déjà reçu"
// Corps réellement envoyé par le proxy : un objet JSON, {} quand il n'y a ni fingerprint ni IP (remarque A9)
const bodyText = (sent) => JSON.stringify(sent ?? {})
const requestText = computed(() => {
    const r = result.value
    if (!r) return ''
    return `POST ${r.url}\nX-Api-Key: ${resultKey.value}\nContent-Type: application/json\nAccept: application/json\n\n${bodyText(r.sent)}`
})
const raw = computed(() => {
    const r = result.value
    if (!r) return ''
    if (r.data) return JSON.stringify(r.data, null, 2)
    return r.raw ?? r.message ?? ''
})
const curl = computed(() => {
    const r = result.value
    if (!r) return ''
    const key = (src.list ?? []).find((s) => s.id === r.request.source_id)?.api_key ?? ''
    const q = (v) => `'${String(v).replace(/'/g, "'\\''")}'`
    const parts = [`curl -X POST ${q(r.url)}`, `-H ${q(`X-Api-Key: ${key}`)}`, `-H 'Content-Type: application/json'`, `-H 'Accept: application/json'`]
    parts.push(`-d ${q(bodyText(r.sent))}`)
    return parts.join(' ')
})
// Copie d'une section du résultat : un seul gabarit, un bouton à libellé dans l'en-tête de la section (D4, N11)
const copied = reactive({ key: '', text: '' })
async function copy(key, text) {
    try {
        await navigator.clipboard.writeText(text)
        Object.assign(copied, { key, text: 'Copié' })
    } catch {
        Object.assign(copied, { key, text: 'Copie impossible' })
    }
    setTimeout(() => Object.assign(copied, { key: '', text: '' }), 1500)
}
const resultKey = computed(() => mask((src.list ?? []).find((s) => s.id === result.value?.request.source_id)?.api_key))

// ─── Dernières demandes (A3) ────────────────────────────────────────────────
const stored = ref(storeAvailable())
const history = ref(Array.isArray(readStore(HISTORY_KEY, [])) ? readStore(HISTORY_KEY, []) : [])
function saveHistory(list) {
    history.value = list
    stored.value = writeStore(HISTORY_KEY, list.length ? list : null) && stored.value
}
function remember(r) {
    saveHistory([{
        at: r.at, source_id: r.request.source_id, source: r.source_name ?? '', fingerprint: r.request.fingerprint, ip: r.request.ip, url: r.request.url,
        code: codeText(r), ok: isOk(r), number: r.data?.phonenumber ?? null, ms: r.duration ?? null, assigned: assignedKind(r),
    }, ...history.value].slice(0, HISTORY_MAX))
}
const gone = (h) => src.list && !src.list.some((s) => s.id === h.source_id)
function replay(h) {
    if (gone(h)) return
    Object.assign(form, { source_id: h.source_id, fingerprint: h.fingerprint ?? '', ip: h.ip ?? '', url: h.url || DEFAULT_URL })
}
const s3Sub = computed(() => {
    if (!stored.value) return 'non enregistré dans ce navigateur'
    const n = history.value.length
    // Vide : la rangée vide dit seule qu'il n'y a rien (remarques D8, N6)
    return n ? `${n} demande${n > 1 ? 's' : ''} · enregistrée${n > 1 ? 's' : ''} dans ce navigateur` : ''
})
// Faits au téléphone : libellé au-dessus de la valeur (« Temps de réponse » ne tient pas en 110 px, remarque D18)
const narrow = useMediaQuery('(max-width: 600px)')
// Nom de source long : coupé à 24 caractères, la largeur de la colonne Source à 1 440 px (une coupure CSS sort de la
// cellule pour les contrôles, P4), nom entier en infobulle
const TIME_TIP = 'Mesuré par le panel autour de la demande, réseau compris'
// Coupé au milieu seulement au-delà de 20 caractères (« fingerprint_test_1 » reste entier, remarque D9)
const fpShort = (v) => (!v ? '—' : v.length > 20 ? `${v.slice(0, 10)}…${v.slice(-6)}` : v)
const undo = reactive({ text: '', list: null })
function clearHistory() {
    const old = history.value.slice()
    saveHistory([])
    Object.assign(undo, { text: `${old.length} demande${old.length > 1 ? 's' : ''} effacée${old.length > 1 ? 's' : ''}`, list: old })
}
function undoClear() {
    if (undo.list) saveHistory(undo.list)
    Object.assign(undo, { text: '', list: null })
}

onMounted(loadSources)

// ─── États (contrôles ui:check et captures ; jamais en production) ──────────
// Sources et numéros tirés de la base locale (Franck, Mehdi : affichage 20 min, réservation 70 min ; RTBE : clé de 4
// caractères, durées par défaut 20 / 40 min) ; deux sources simulées pour les pires cas (nom le plus long, fingerprint
// obligatoire, qu'aucune source réelle n'a). Un numéro par source. Chaque résultat entre aussi dans l'historique, comme
// le fait send() (remarques O9, A5).
const registry = inject('testeursStates', null)
if (import.meta.env.DEV && registry) {
    const T = Date.now()
    const iso = (ms) => new Date(T + ms).toISOString()
    const SOURCES = () => [
        { id: 2, label: 'Franck', api_key: 'b3f1c9e07a2d4c58a1e6f0d29c4b7e13', fingerprint_required: false },
        { id: 3, label: 'Mehdi', api_key: '9d27e4c1f08b3a65d2c7e1f4a09b8c36', fingerprint_required: false },
        { id: 11, label: 'RTBE', api_key: 'rt9x', fingerprint_required: false },
        { id: 99, label: 'Annuaire inversé partenaires Belgique et Luxembourg', api_key: 'a91c0f7e3b5d4e2c9f8a7b6c5d4e3f2a', fingerprint_required: false },
        { id: 98, label: 'Comparateur mobile', api_key: 'cm-2026-k7', fingerprint_required: true },
    ]
    const NUMBER = { 2: '+33891244995', 3: '+33893040690', 11: '+33893040683', 99: '+33893040677', 98: '+33893040681' }
    const reset = () => {
        demo = true
        Object.assign(src, { list: SOURCES(), error: null })
        Object.assign(form, { source_id: 2, fingerprint: '', ip: '', url: DEFAULT_URL })
        result.value = null
        sending.value = false
        history.value = []
        Object.assign(undo, { text: '', list: null })
    }
    const name = (id) => SOURCES().find((x) => x.id === id)?.label
    // Un résultat envoyé à T-4 s, et sa ligne en tête de l'historique
    const show = (o) => {
        const req = { source_id: form.source_id, fingerprint: form.fingerprint, ip: form.ip, url: form.url }
        const sent = Object.fromEntries(Object.entries({ fingerprint: req.fingerprint, ip: req.ip }).filter(([, v]) => v))
        const r = { at: iso(-4000), url: `${req.url}/api/phonenumber`, sent, source_name: name(req.source_id), duration: 312, status: 200, statusText: 'OK', data: null, raw: null, assigned_at: null, request: req, ...o }
        result.value = r
        history.value = [{ at: r.at, source_id: req.source_id, source: r.source_name, fingerprint: req.fingerprint, ip: req.ip, url: req.url, code: codeText(r), ok: isOk(r), number: r.data?.phonenumber ?? null, ms: r.duration, assigned: assignedKind(r) }, ...history.value]
    }
    const ok = (id, assignedMs, displayMin, realMin) => ({ success: true, phonenumber: NUMBER[id], display_expires_at: iso(assignedMs + displayMin * 60e3), real_expires_at: iso(assignedMs + realMin * 60e3) })
    const MS = [284, 197, 1312, 233, 402, 176, 251, 3020, 219, 188, 307, 245, 96, 512, 228, 199, 264, 381, 172, 240, 2210, 215, 290, 183, 336, 207, 459, 231, 168, 276]
    const full = () => Array.from({ length: 30 }, (_, i) => {
        const id = i === 4 ? 77 : [2, 3, 11, 99, 98][i % 5]
        const fail503 = i % 8 === 3, fail401 = i === 13
        return {
            at: iso(-(i + 1) * 2.4 * 3600e3 - ((i * 7919) % 1800) * 1000), source_id: id, source: id === 77 ? 'Annuaire Pro' : name(id),
            fingerprint: id === 98 ? ['f3a9c1e07b2d4c58a1e6f0d29c4b7e13', 'fingerprint_test_1', '7be0d4a1c9f2e3b5a6d7c8e9f0a1b2c3'][i % 3] : '', ip: id === 98 ? '83.202.114.17' : i % 6 === 0 ? '1.1.1.1' : '',
            url: i === 2 ? 'https://preprod-api.118.ae' : DEFAULT_URL,
            code: fail401 ? '401 · clé API refusée' : fail503 ? '503 · aucun numéro disponible' : '200 · numéro donné', ok: !(fail503 || fail401),
            number: fail503 || fail401 ? null : NUMBER[id] ?? '+33893040688', ms: fail401 ? 91 : MS[i], assigned: fail503 || fail401 ? null : i % 4 === 1 ? 'old' : 'new',
        }
    })
    Object.assign(registry.api, {
        'api-chargement': () => { reset(); src.list = null },
        'api-erreur-sources': () => { reset(); Object.assign(src, { list: null, error: 'HTTP 500' }) },
        'api-sans-source': () => { reset(); src.list = []; form.source_id = null },
        'api-repos': () => reset(),
        'api-source-fingerprint': () => { reset(); form.source_id = 98 },
        'api-ip-invalide': () => { reset(); form.ip = '83.202.114' },
        'api-fingerprint-trop-long': () => { reset(); form.fingerprint = 'x'.repeat(300) },
        'api-envoi': () => { reset(); form.ip = '1.1.1.1'; sending.value = true },
        'api-200-nouveau': () => {
            reset()
            history.value = full().slice(0, 3)
            Object.assign(form, { source_id: 99, ip: '1.1.1.1', fingerprint: 'fingerprint_test_1' })
            show({ data: ok(99, -3800, 20, 40), assigned_at: iso(-3800) })
        },
        'api-200-en-cours': () => {
            reset()
            form.source_id = 11
            show({ duration: 1284, data: ok(11, -12 * 60e3, 20, 40), assigned_at: iso(-12 * 60e3) })
        },
        'api-401': () => { reset(); show({ status: 401, statusText: 'Unauthorized', duration: 96, data: { success: false, error: 'invalid_api_key' } }) },
        'api-422': () => { reset(); form.source_id = 98; show({ status: 422, statusText: 'Unprocessable Content', duration: 88, data: { success: false, error: 'fingerprint_or_ip_required' } }) },
        'api-503': () => { reset(); form.source_id = 3; show({ status: 503, statusText: 'Service Unavailable', duration: 205, data: { success: false, error: 'no_number_available' } }) },
        'api-non-json': () => { reset(); show({ status: 502, statusText: 'Bad Gateway', duration: 30112, raw: '<html>\r\n<head><title>502 Bad Gateway</title></head>\r\n<body>\r\n<center><h1>502 Bad Gateway</h1></center>\r\n<hr><center>nginx/1.24.0 (Ubuntu)</center>\r\n</body>\r\n</html>' }) },
        'api-injoignable': () => { reset(); form.url = 'https://preprod-api.118.ae'; show({ status: 0, failure: 'unreachable', message: 'cURL error 6: Could not resolve host: preprod-api.118.ae (see https://curl.haxx.se/libcurl/c/libcurl-errors.html) for https://preprod-api.118.ae/api/phonenumber', duration: 41 }) },
        'api-historique-plein': () => { reset(); history.value = full() },
        'api-effacer': () => { reset(); history.value = full(); clearHistory() },
    })
    registry.reset.api = () => (stored.value = storeAvailable())
}
</script>

<template>
    <!-- Demande de numéro : formulaire (A1) et résultat (A2) dans la même carte, côte à côte à 1 200 px et plus -->
    <section class="ui-block">
        <div class="ui-sec">
            <h2 class="ui-h2">Demande de numéro</h2>
            <span class="ui-sec-sub">vraie demande : peut attribuer un numéro du stock</span>
            <div v-if="source" class="ui-sec-tools"><a :href="`/api-documentation/${source.api_key}`" target="_blank" rel="noopener" class="ui-more">Documentation de la source ›</a></div>
        </div>
        <div class="ui-card cons">
            <form class="pane frm" @submit.prevent="send">
                <div class="rows">
                    <p v-if="src.error" class="line bad">Impossible de lire les sources. Erreur : {{ src.error }}</p>
                    <p v-else-if="src.list && !src.list.length" class="line ui-muted">Aucune source.</p>
                    <FormRow label="Source" for="a-src">
                        <div v-if="!src.list && !src.error" class="sk"><div class="ui-sk" /></div>
                        <SelectField v-else id="a-src" v-model="form.source_id" :options="sourceOptions" placeholder="Choisir une source" width="100%" :disabled="!src.list?.length" />
                    </FormRow>
                    <FormRow label="Clé API">
                        <span class="key"><span :class="source?.api_key ? 'mono' : 'nil'">{{ mask(source?.api_key) }}</span><CopyButton v-if="source?.api_key" :text="source.api_key" label="Copier la clé entière" /></span>
                    </FormRow>
                    <FormRow label="Fingerprint" for="a-fp" :error="fpErr" :hint="source?.fingerprint_required ? 'obligatoire pour cette source : fingerprint ou IP ; enregistré comme un vrai visiteur' : ''">
                        <div class="fld">
                            <input id="a-fp" v-model="form.fingerprint" class="ui-input mono grow" :class="fpErr && 'bad'" autocomplete="off" spellcheck="false" />
                            <select v-model="pickFp" class="ui-input pick" aria-label="Remplir le fingerprint avec…">
                                <option value="" disabled>Remplir avec…</option>
                                <option value="@rand">Au hasard</option>
                                <option v-for="n in 3" :key="n" :value="`fingerprint_test_${n}`">fingerprint_test_{{ n }}</option>
                            </select>
                        </div>
                    </FormRow>
                    <FormRow label="IP" for="a-ip" :error="ipErr">
                        <div class="fld">
                            <input id="a-ip" v-model="form.ip" class="ui-input mono grow" :class="ipErr && 'bad'" autocomplete="off" spellcheck="false" />
                            <select v-model="pickIp" class="ui-input pick" aria-label="Remplir l'IP avec…">
                                <option value="" disabled>Remplir avec…</option>
                                <option value="@rand">Au hasard</option>
                                <option v-for="ip in ['1.1.1.1', '2.2.2.2', '3.3.3.3']" :key="ip" :value="ip">{{ ip }}</option>
                            </select>
                        </div>
                    </FormRow>
                    <FormRow label="Adresse de l'API" for="a-url" :error="urlErr">
                        <input id="a-url" v-model="form.url" class="ui-input mono wide" :class="urlErr && 'bad'" autocomplete="off" spellcheck="false" />
                    </FormRow>
                </div>
                <div class="foot">
                    <span :title="blockReason || null">
                        <button type="submit" class="ui-btn primary" :disabled="!!blockReason || sending" :aria-busy="sending">{{ sending ? 'Demande en cours…' : 'Demander un numéro' }}</button>
                    </span>
                </div>
            </form>

            <div class="pane res">
                <div class="ph">
                    <h3 class="ui-dlg-h4 ttl">Résultat</h3>
                    <p class="psub" data-ui-ok :title="result?.source_name || null"><template v-if="result">{{ hms(result.at) }} · <EntityName kind="source" :name="result.source_name" /></template></p>
                </div>
                <p v-if="!result" class="msg empty">Aucune demande envoyée.</p>
                <template v-else>
                    <dl class="ui-facts facts" :class="narrow && 'stack'">
                        <div><dt :title="CODES_TIP">Code</dt><dd><span :class="!isOk(result) && 'ui-neg'">{{ codeText(result) }}</span></dd></div>
                        <template v-if="result.data?.phonenumber">
                            <div><dt :title="ASSIGNED_TIP">Numéro</dt><dd><span class="tn">{{ phone(result.data.phonenumber) }}</span><span v-if="assigned(result)" class="ui-muted"> · {{ assigned(result) }}</span></dd></div>
                            <div><dt>Affiché jusqu'à</dt><dd :class="!result.data.display_expires_at && 'nil'">{{ result.data.display_expires_at ? hms(result.data.display_expires_at) : '—' }}</dd></div>
                            <div><dt>Réservé jusqu'à</dt><dd :class="!result.data.real_expires_at && 'nil'">{{ result.data.real_expires_at ? hms(result.data.real_expires_at) : '—' }}</dd></div>
                        </template>
                        <div><dt :title="TIME_TIP">Temps de réponse</dt><dd class="tn">{{ result.duration != null ? `${result.duration.toLocaleString('fr-FR')} ms` : '—' }}</dd></div>
                    </dl>
                    <div class="raw">
                        <div class="raw-h"><h4 class="ui-dlg-h4 ttl">Requête envoyée</h4><button type="button" class="ui-btn" @click="copy('curl', curl)">{{ copied.key === 'curl' ? copied.text : 'Copier la commande curl' }}</button></div>
                        <pre class="mono" data-ui-ok>{{ requestText }}</pre>
                    </div>
                    <div class="raw">
                        <div class="raw-h"><h4 class="ui-dlg-h4 ttl">Réponse brute</h4><button type="button" class="ui-btn" :disabled="!raw" @click="copy('raw', raw)">{{ copied.key === 'raw' ? copied.text : 'Copier la réponse' }}</button></div>
                        <pre class="mono" data-ui-ok>{{ raw || '—' }}</pre>
                    </div>
                </template>
            </div>
        </div>
    </section>

    <!-- A3 : dernières demandes (une ligne par demande ; l'adresse autre que celle par défaut est dans l'infobulle de l'heure) -->
    <section class="ui-block">
        <div class="ui-sec">
            <h2 class="ui-h2">Dernières demandes</h2>
            <span v-if="s3Sub" class="ui-sec-sub">{{ s3Sub }}</span>
            <div v-if="history.length" class="ui-sec-tools"><button type="button" class="ui-btn" @click="clearHistory">Effacer</button></div>
        </div>
        <div class="ui-card">
            <ScrollBox>
                <table class="ui-table hist">
                    <thead>
                        <tr><th class="l w-h">Heure</th><th class="l w-s">Source</th><th class="l w-f">Fingerprint</th><th class="l w-i">IP</th><th class="l w-c" :title="CODES_TIP">Code</th><th class="l w-n" :title="ASSIGNED_TIP">Numéro</th><th class="w-t w2" :title="TIME_TIP">Temps de<br />réponse</th></tr>
                    </thead>
                    <tbody>
                        <tr v-if="!history.length"><td colspan="7" class="l empty">Aucune demande dans ce navigateur.</td></tr>
                        <tr v-for="(h, i) in history" :key="i" :class="gone(h) ? 'r-plain' : 'r-link'" :title="gone(h) ? 'Source supprimée' : 'Remettre cette demande dans le formulaire'" @click="replay(h)">
                            <td class="l t" :title="h.url && h.url !== DEFAULT_URL ? `Envoyée à ${h.url}` : null">{{ when(h.at) }}</td>
                            <td class="l src-c"><span class="src" :class="gone(h) && 'ui-muted'"><EntityName kind="source" :name="h.source || null" :color="colorOf('source', h.source)" /></span><span v-if="gone(h)" class="ui-muted"> · supprimée</span></td>
                            <td class="l" :class="!h.fingerprint && 'zero'" :title="h.fingerprint || null"><span v-if="h.fingerprint" class="mono">{{ fpShort(h.fingerprint) }}</span><template v-else>—</template></td>
                            <td class="l" :class="!h.ip && 'zero'" :title="h.ip || null"><span v-if="h.ip" class="mono">{{ h.ip }}</span><template v-else>—</template></td>
                            <td class="l" :class="!h.ok && 'ui-neg'" :title="h.code">{{ h.code }}</td>
                            <td class="l tn" :class="!h.number && 'zero'">{{ h.number ? phone(h.number) : '—' }}<span v-if="h.number && h.assigned" class="ui-muted"> · {{ ASSIGNED[h.assigned] }}</span></td>
                            <td>{{ h.ms != null ? `${h.ms.toLocaleString('fr-FR')} ms` : '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </ScrollBox>
        </div>
    </section>
    <UndoBar :text="undo.text" action="Annuler" @act="undoClear" @close="undo.text = ''" />
</template>

<style scoped>
/* Même carte que « Appel de test » : formulaire à gauche (576 px, arrêté à son contenu), résultat à droite à 1 200 px et
   plus ; aucun pied n'a de filet propre (remarques D9, D10, N7) */
.cons { display: grid; grid-template-columns: minmax(0, 1fr); }
.cons > .res { border-top: 1px solid var(--line); }
/* Formulaire collant quand le résultat est long (D13) ; mêmes retraits que la vue Appel (N3, N10) */
@media (min-width: 1200px) {
    .cons { grid-template-columns: minmax(0, 576px) minmax(0, 1fr); overflow: clip; }
    .cons > .frm { align-self: start; position: sticky; top: 16px; }
    .cons > .res { border-top: 0; border-left: 1px solid var(--line); }
}
.pane { min-width: 0; display: flex; flex-direction: column; }
.rows { display: flex; flex-direction: column; gap: 16px; padding: 16px 20px 4px; }
.line { margin: 0; font-size: 13px; }
.line.bad { color: var(--neg); }
.sk { width: 100%; padding-top: 2px; }
/* Un seul gabarit : champ extensible, puis « Remplir avec… » au bord droit, commun avec l'adresse de l'API (N9) ;
   au téléphone, la liste passe sous le champ, à gauche, dans les deux rangées */
.fld { display: flex; flex-wrap: wrap; gap: 8px; width: 100%; }
.grow { flex: 1 1 200px; width: auto; min-width: 0; }
.wide { width: 100%; }
.pick { width: 150px; }
/* Téléphone : champ et « Remplir avec… » sur une ligne, un seul bord droit (N7) */
@media (max-width: 600px) {
    .fld { flex-wrap: nowrap; }
    .grow { flex: 1 1 auto; }
    .pick { flex: none; }
}
/* Dernières demandes : largeurs fixes, identiques vide et plein (N2), mesurées sur le contenu le plus long en usage
   (« 30 nov. 23:35 », « fingerprint_test_1 », « 503 · aucun numéro disponible », « 08 93 04 06 90 · déjà attribué ») ;
   la source prend le reste (204 px à 1 440). Sous 1 440 px, le tableau garde la largeur qu'il a à 1 440 px et défile
   (à 1 280 px, il défilait déjà : 7 colonnes ne tiennent pas en 1 032 px sans couper un code ou un numéro). */
.hist th { box-sizing: border-box; }
@media (min-width: 601px) {
    .hist { table-layout: fixed; }
    .hist th.w-h { width: 124px; }
    .hist th.w-f { width: 164px; }
    .hist th.w-i { width: 128px; }
    .hist th.w-c { width: 228px; }
    .hist th.w-n { width: 224px; }
    .hist th.w-t { width: 104px; }
    .hist td { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    /* Source jamais coupée : un nom long passe à la ligne (relecture du 2/12) */
    .hist td.src-c, .hist td.src-c :deep(.ui-ent) { white-space: normal; overflow-wrap: anywhere; }
}
@media (min-width: 601px) and (max-width: 1439px) { .hist { min-width: 1176px; } }
/* Téléphone : « Temps de / réponse » sur deux lignes, jamais trois */
@media (max-width: 600px) { .hist th.w-t { white-space: nowrap; } }
/* Message de tableau vide : retrait de bord, aligné sur le titre (N1) */
.ui-table td.empty { padding-left: var(--edge-x); padding-right: var(--edge-x); }
.key { display: inline-flex; align-items: center; gap: 4px; min-height: 30px; }
.nil { color: var(--tx-4); }
.foot { display: flex; align-items: center; gap: 12px; padding: 12px 20px 16px; }
.ph { padding: 21px 20px 12px; }
.ttl { margin: 0; line-height: 20px; }
.psub { min-height: 18px; margin: 2px 0 0; font-size: 12.5px; line-height: 18px; color: var(--tx-3); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.lnk { padding: 0; border: 0; background: none; cursor: pointer; font-family: inherit; }
.msg.empty { margin: 0; padding: 12px 20px 28px; color: var(--tx-3); }
.facts { padding: 4px 20px 16px; }
.tn { font-variant-numeric: tabular-nums; }
.raw { border-top: 1px solid var(--line); }
/* Titre de section à 31 px de son filet, comme Résultat (21 px + demi-ligne de 20 px) : 16 px + demi-rangée de 30 px (D10) */
.raw-h { display: flex; align-items: center; gap: 8px; min-height: 30px; padding: 16px 20px 0; }
.raw-h .ttl { flex: 1; }
@media (max-width: 900px) {
    .rows, .foot, .ph, .msg.empty, .facts, .raw-h, .raw pre { padding-left: 14px; padding-right: 14px; }
}
/* Requête et réponse gardent leurs lignes et défilent en largeur, à toutes les largeurs : une adresse n'est jamais coupée
   (D18, N15, N5) */
.raw pre { margin: 0; padding: 8px 20px 16px; max-height: 280px; overflow: auto; white-space: pre; color: var(--tx-2); line-height: 18px; }
.mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; }
.ui-table td.t { font-variant-numeric: tabular-nums; }
.zero { color: var(--tx-4); }
</style>
