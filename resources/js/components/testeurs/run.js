/**
 * Essai en cours du testeur d'appel, au niveau du module (comme `softphone` dans useSoftphone.ts) : il survit au changement
 * de vue ou de page. Un rechargement coupe l'appel du navigateur ; le serveur peut le garder ouvert (voir `others`).
 *
 * Rattachement de l'appel suivi (plan § 7 S3, remplace la devinette par l'heure) : au clic sur Appeler, on note les linkedid
 * de test déjà présents sur le serveur ; on rattache le premier NOUVEAU linkedid dont le canal client (from-providers,
 * caller_name TEST) a le même appelant et le même appelé (9 derniers chiffres ; appelant vide = masqué). Aucune comparaison
 * d'horloge entre navigateur et serveur.
 *
 * Étapes (plan § 5, réponse Q1 de voxnode118) : déduites des canaux du linkedid à chaque relevé (1,5 s après la réponse du
 * précédent). La jambe de l'agent IA (PJSIP/ai-…) a aussi le contexte from-providers : elle n'est jamais le canal client.
 */
import { reactive, watch } from 'vue'
import { callTest, isInCall, softphone } from '@/composables/useSoftphone'
import { getJson, hmsToMs, phone, postJson, readStore, sec, tail9, writeStore } from '@/lib/testeurs'

export const HISTORY_KEY = 'softphone-tester-history'
export const HISTORY_MAX = 30

export const run = reactive({
    current: null, // essai lancé depuis ce navigateur
    all: [], // canaux de test du serveur au dernier relevé
    at: 0, // heure (navigateur) du dernier relevé réussi
    error: null, // relevé en échec
    launchError: null, // l'appel n'a pas pu partir (micro refusé, connexion) : dit sous le bouton Appeler
    history: readStore(HISTORY_KEY, []),
    stored: true, // stockage du navigateur disponible
    frozen: false, // états de démonstration (ui:check) : plus aucun relevé
})
if (!Array.isArray(run.history)) run.history = []

const legAgent = (c) => c.channel?.match(/^PJSIP\/(test\d+)-/)?.[1] ?? null
const legAi = (c) => /^PJSIP\/ai-/.test(c.channel ?? '')
export const idOf = (c) => c.linkedid || c.uniqueid
// Canal du client : celui de l'appelant (caller_name TEST), hors jambes d'agent et d'agent IA
export const clientOf = (chs) => chs.find((c) => c.caller_name === 'TEST' && !legAgent(c) && !legAi(c)) ?? chs.find((c) => c.context === 'from-providers' && !legAgent(c) && !legAi(c)) ?? null

// Numéro appelé de chaque appel, retenu à sa première vue en from-providers : après un transfert, le canal client passe
// dans le contexte « transfer » et son exten devient le numéro de la marque (remarque A11)
const calledSeen = new Map()
function noteCalled(all) {
    const ids = new Set()
    for (const c of all) {
        ids.add(idOf(c))
        if (c.context === 'from-providers' && c.caller_name === 'TEST' && !legAgent(c) && !legAi(c) && c.exten) calledSeen.set(idOf(c), c.exten)
    }
    for (const id of calledSeen.keys()) if (!ids.has(id)) calledSeen.delete(id)
}

// Appels de test du serveur, par linkedid : { id, channels, caller, called, startedAt (horloge d'Asterisk), openMs (durée
// du plus vieux canal, mesurée par Asterisk) }
export function groups(all = run.all) {
    const map = new Map()
    for (const c of all) {
        const id = idOf(c)
        if (!map.has(id)) map.set(id, [])
        map.get(id).push(c)
    }
    return [...map.entries()].map(([id, channels]) => {
        const client = clientOf(channels)
        const called = client?.context === 'from-providers' ? client.exten : (calledSeen.get(id) ?? '')
        return { id, channels, caller: client?.caller ?? '', called, startedAt: Math.round(Number(id) * 1000) || null, openMs: Math.max(0, ...channels.map((c) => hmsToMs(c.duration))) }
    })
}

// Comptes de test dont une jambe sonne au dernier relevé : la file les compte encore libres (InCall reste à 0 pendant la
// sonnerie), le panel les dit « Sonne » (remarque O1)
export const ringingAgents = (all = run.all) => new Set(all.filter((c) => legAgent(c) && c.state === 'Ringing').map(legAgent))

// Nom de marque long : coupé à 24 caractères (le nom entier et le numéro sont dans l'infobulle de l'étape)
const brandCut = (v) => (v.length > 24 ? `${v.slice(0, 23).trimEnd()}…` : v)

// Étape d'après les canaux d'un appel, testée dans cet ordre (plan § 5). Les contextes de transfert passent avant la
// jambe de l'agent : un transfert libère l'agent (extensions.conf, [transfer-announce]), mais si sa jambe traîne encore
// un relevé, c'est le transfert qui dit où en est l'appel (remarque O8)
export function stageOf(chs) {
    if (chs.some((c) => c.context === 'internal-service')) return { key: 'backup', label: 'Transfert au Backup' }
    if (chs.some((c) => c.context === 'transfer-announce')) return { key: 'announce', label: 'Message avant transfert' }
    const transfer = chs.find((c) => c.context === 'transfer')
    if (transfer) {
        const to = transfer.exten && transfer.exten !== 's' ? phone(transfer.exten, '') : ''
        // La marque du numéro (lue en base par le panel, remarque O7) plutôt que le numéro ; le numéro reste dans `to`
        const name = transfer.brand ? brandCut(transfer.brand) : to
        return transfer.app === 'Dial'
            ? { key: `tr-${to}`, label: `Transfert vers ${name || 'la marque'}`, to, tip: transfer.brand ? `${transfer.brand} · ${to}` : to }
            : { key: `trs-${to}`, label: `Transfert simulé${name ? ` vers ${name}` : ''}`, to, tip: transfer.brand ? `${transfer.brand} · ${to}` : to }
    }
    const agentUp = chs.find((c) => legAgent(c) && c.state === 'Up')
    if (agentUp) return { key: `up-${legAgent(agentUp)}`, label: `En ligne avec ${legAgent(agentUp)}` }
    const ringing = chs.find((c) => legAgent(c) && c.state === 'Ringing')
    if (ringing) return { key: `ring-${legAgent(ringing)}`, label: `Sonne chez ${legAgent(ringing)}` }
    const client = clientOf(chs)
    if (!client) return null
    // Avant le décroché : normalisation (un instant) puis vérification de l'appelant auprès de l'app (2,5 s au plus)
    if (client.state !== 'Up' && ['tester-call', 'normalize-number', 'from-providers'].includes(client.context)) return { key: 'check', label: "Vérification de l'appelant" }
    if (client.context === 'from-providers') {
        // Agent IA : sa jambe (PJSIP/ai-…) sonne, puis décroche (Up) ; sans réponse en 5 s, l'appel passe à la file (remarque O2)
        if (client.app === 'Dial') return chs.some((c) => legAi(c) && c.state === 'Up') ? { key: 'ai-up', label: "En ligne avec l'agent IA" } : { key: 'ai-ring', label: "Sonne chez l'agent IA" }
        if (client.app === 'Queue') return { key: 'queue', label: "File d'attente" }
        if (client.app === 'MusicOnHold') return { key: 'wait', label: 'Attente forcée' }
        if (client.app === 'Playback') return { key: 'welcome', label: "Message d'accueil" }
    }
    return { key: `x-${client.context}-${client.app}`, label: `Étape inconnue : ${client.context || '—'} · ${client.app || '—'}`, unknown: true }
}

export const END_LOCAL = 'Raccroché depuis le panel'
export const END_REMOTE = 'Raccroché par le serveur'

// Statut du navigateur avant la première étape vue sur le serveur
export const STATUS = { connecting: 'Connexion', calling: 'Appel envoyé', early: 'Message du serveur avant décroché', ringing: 'Sonnerie', established: 'Décroché par le serveur' }

function addStep(c, stage, at = Date.now()) {
    if (!stage || c.steps.at(-1)?.key === stage.key) return
    const last = c.steps.at(-1)
    if (last && !last.end) last.end = at
    c.steps.push({ ...stage, start: at, end: null })
}

// ─── Relevé des canaux du serveur ───────────────────────────────────────────
let timer = null
let polling = false
export async function poll() {
    if (run.frozen || polling) return
    polling = true
    clearTimeout(timer)
    const started = Date.now()
    try {
        const r = await getJson('/data/softphone-tester/calls')
        if (run.frozen) return
        run.all = r.channels ?? []
        noteCalled(run.all)
        run.at = Date.now()
        run.error = null
        track(started)
    } catch (e) {
        if (!run.frozen) run.error = e.message
    } finally {
        polling = false
    }
    const c = run.current
    // Toutes les 1,5 s pendant l'appel ; après la fin, encore 5 s, puis toutes les 3 s tant que le serveur le garde ouvert
    if (c && !run.frozen) {
        if (!c.ended || Date.now() - c.endedAt < 5000) timer = setTimeout(poll, 1500)
        else if (c.stillOpen) timer = setTimeout(poll, 3000)
    }
}

function track(started) {
    const c = run.current
    if (!c) return
    if (!c.linkedid && !c.ended && c.known) {
        const match = groups().find((g) => !c.known.includes(g.id) && tail9(g.called) === tail9(c.called) && tail9(g.caller) === tail9(c.caller) && g.called)
        if (match) c.linkedid = match.id
    }
    if (!c.linkedid) return
    const chs = run.all.filter((x) => idOf(x) === c.linkedid)
    if (!c.ended && chs.length) addStep(c, stageOf(chs))
    // Fini dans le navigateur, encore ouvert sur le serveur : relevé lancé au moins 3 s après la fin
    if (c.ended) {
        c.stillOpen = chs.length > 0 && started - c.endedAt >= 3000
        // Resté ouvert sur le serveur après la fin dans le navigateur : noté dans l'essai et dans l'historique, même quand le
        // serveur le ferme ensuite (remarques O5, N2)
        if (c.stillOpen && !c.wasOpen) {
            c.wasOpen = true
            markHistory(c.startedAt, { stillOpen: true })
        }
    }
}
// Complète la ligne d'historique d'un essai (repérée par son heure de lancement)
export function markHistory(at, patch) {
    if (!run.history.some((h) => h.at === at)) return
    setHistory(run.history.map((h) => (h.at === at ? { ...h, ...patch } : h)))
}

// ─── Lancement ──────────────────────────────────────────────────────────────
// L'essai est posé AVANT la première attente (remarque A1) : le bouton Appeler passe aussitôt à « Appel en cours… »,
// désactivé, et un second clic ne peut plus lancer un second appel qui effacerait le suivi du premier.
export async function start(options) {
    if (isInCall() || (run.current && !run.current.ended)) return false
    run.launchError = null
    const startedAt = Date.now()
    const c = { ...options, startedAt, known: null, linkedid: null, steps: [{ key: 'b-connecting', label: STATUS.connecting, start: startedAt, end: null, browser: true }], ended: false, endedAt: null, result: null, sip: null, bad: false, stillOpen: false }
    run.current = c
    // Appels de test déjà sur le serveur : jamais rattachés à cet essai
    try {
        const r = await getJson('/data/softphone-tester/calls')
        run.all = r.channels ?? []
        noteCalled(run.all)
        run.error = null
    } catch (e) {
        run.error = e.message
    }
    c.known = groups().map((g) => g.id)
    const ok = await callTest(options)
    if (!ok) {
        // Seulement si c'est encore cet essai : jamais effacer le suivi d'un autre
        if (run.current === c) {
            run.launchError = softphone.error || "L'appel n'a pas pu partir"
            run.current = null
        }
        return false
    }
    poll()
    return true
}

// Statut du navigateur : une rangée par changement tant qu'aucune étape n'est vue sur le serveur
watch(() => softphone.status, (status) => {
    const c = run.current
    if (!c || c.ended || run.frozen) return
    if (status === 'ended') return finish()
    if (STATUS[status] && c.steps.every((s) => s.browser)) addStep(c, { key: `b-${status}`, label: STATUS[status], browser: true })
})

// Fin vue par le navigateur (table des fins, plan § 5), puis historique
function finish() {
    const c = run.current
    const at = Date.now()
    const last = c.steps.at(-1)
    if (last && !last.end) last.end = at
    Object.assign(c, { ended: true, endedAt: at })
    const rej = softphone.rejected
    if (softphone.error) Object.assign(c, { result: softphone.error, bad: true })
    else if (rej && !softphone.answeredAt) Object.assign(c, { result: softphone.earlyAt ? 'Refusé après un message du serveur' : 'Refusé sans décrocher', sip: { code: rej.code, reason: rej.reason ?? '' }, bad: true })
    // Après décroché : qui a raccroché (bouton du panel, ou BYE du serveur : compte de test, marque, agent IA ou serveur
    // lui-même ; la dernière étape dit où en était l'appel), remarque O3
    else if (softphone.answeredAt) Object.assign(c, { result: softphone.endedBy === 'local' ? END_LOCAL : END_REMOTE, bad: false })
    else if (softphone.endReason === 'Annulé') Object.assign(c, { result: 'Annulé', bad: false })
    else Object.assign(c, { result: softphone.endReason ?? 'Appel terminé', bad: false })
    // Un appel qui n'a pas pu partir (micro refusé, connexion) n'est pas un essai : l'erreur va sous le bouton Appeler,
    // sans suivi ni historique
    if (c.steps.length === 1 && c.steps[0].key === 'b-connecting' && softphone.error) {
        run.launchError = softphone.error
        run.current = null
        return
    }
    remember({
        at: c.startedAt, caller: c.caller, called: c.called, skipWait: c.skipWait, realTransfer: c.realTransfer, ai: c.ai,
        result: c.result, sip: c.sip, bad: c.bad, stillOpen: !!c.wasOpen,
        steps: c.steps.map((s) => ({ label: s.label, ms: sec(s.end ?? at) - sec(s.start), ...(s.tip ? { tip: s.tip } : {}) })),
        total: sec(at) - sec(c.startedAt),
    })
}

export function remember(entry) {
    run.history = [entry, ...run.history].slice(0, HISTORY_MAX)
    run.stored = writeStore(HISTORY_KEY, run.history)
}
export function setHistory(list) {
    run.history = list
    run.stored = writeStore(HISTORY_KEY, list.length ? list : null)
}

// Raccrocher côté serveur : tous les canaux d'un appel de test
export async function forceEnd(id) {
    const r = await postJson(`/data/softphone-tester/calls/${encodeURIComponent(id)}/hangup`)
    // Fin forcée de l'appel de cet essai : notée dans l'historique (remarque O5)
    const c = run.current
    if (c?.ended && c.linkedid === id) {
        c.forced = true
        markHistory(c.startedAt, { stillOpen: true, forced: true })
    }
    setTimeout(poll, 500)
    return r
}
