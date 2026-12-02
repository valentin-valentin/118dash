<script setup>
/**
 * Testeurs, vue « Appel de test » : le panel joue le client sur le vrai parcours (file « test » : seuls les comptes de test
 * sonnent). Blocs (plan § 7) : S2 Appel de test (formulaire), S1 Comptes de test, S3 Suivi de l'appel, S4 Derniers appels
 * de test. L'essai en cours vit dans ./run.js (survit au changement de vue ou de page).
 */
import { usePage } from '@inertiajs/vue3'
import { useMediaQuery } from '@vueuse/core'
import { Mic, MicOff, Volume2, VolumeX } from 'lucide-vue-next'
import { computed, inject, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue'
import CopyButton from '@/components/kit/CopyButton.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FormRow from '@/components/kit/FormRow.vue'
import Notice from '@/components/kit/Notice.vue'
import ScrollBox from '@/components/kit/ScrollBox.vue'
import Toggle from '@/components/kit/Toggle.vue'
import UndoBar from '@/components/kit/UndoBar.vue'
import { hangup, isInCall, setMuted, setVolume, softphone } from '@/composables/useSoftphone'
import { toInternational } from '@/lib/calls'
import { FORBIDDEN_TEXT, USUAL_TEST, getJson, hms, hmsToMs, isForbidden, phone, sec, since, storeAvailable, tail9, wait, when } from '@/lib/testeurs'
import { END_LOCAL, END_REMOTE, STATUS, forceEnd, groups, idOf, poll, ringingAgents, run, setHistory, stageOf, start } from './run'

const page = usePage()
const softphoneOn = computed(() => !!page.props.softphone?.enabled)
const AGENT_APP = 'https://agent.118.ae/'

// ─── Comptes de test et raccourcis (voxnode118 + état des téléphones du serveur SIP), relus toutes les 10 s ─────────
const setup = reactive({ data: null, error: null, reloadError: null, loading: true })
async function loadSetup() {
    if (frozen.value) return
    try {
        const r = await getJson('/data/softphone-tester')
        if (frozen.value) return
        Object.assign(setup, { data: r, error: null, reloadError: null })
    } catch (e) {
        if (frozen.value) return
        if (setup.data) setup.reloadError = e.message
        else setup.error = e.message
    } finally {
        setup.loading = false
    }
}
const frozen = computed(() => run.frozen)

// État d'un compte (plan § 5, réponse Q9) : vu par Asterisk ; mots et couleurs de Live. « Sonne » : une jambe du compte
// sonne dans les canaux relevés ; la file le compte encore libre (InCall reste à 0 pendant la sonnerie), pas le panel (O1)
const ringing = computed(() => ringingAgents(run.all))
function stateOf(t) {
    if (!t.enabled) return { label: 'Désactivé', cls: 't-off' }
    if (!t.sip) return null
    if (t.sip.inCall) return { label: 'En appel', cls: 't-call' }
    if (ringing.value.has(t.username)) return { label: 'Sonne', cls: 't-call' }
    if (t.sip.paused) return { label: 'Pause', cls: 't-break' }
    if (t.sip.registered) return { label: 'Libre', cls: 't-free' }
    if (t.sip.unreachable) return { label: 'Non joignable', cls: 't-bad' }
    return { label: 'Hors ligne', cls: 't-off' }
}
const testers = computed(() => setup.data?.testers ?? [])
const sipKnown = computed(() => !!setup.data && !setup.data.sipError)
const active = computed(() => testers.value.filter((t) => t.enabled))
const free = computed(() => active.value.filter((t) => stateOf(t)?.label === 'Libre').length)
const disabled = computed(() => testers.value.length - active.value.length)
const s1Sub = computed(() => {
    if (!setup.data || !testers.value.length) return ''
    const parts = [sipKnown.value ? `${free.value ? free.value : 'aucun'} libre${free.value > 1 ? 's' : ''} sur ${active.value.length}` : 'état des téléphones indisponible']
    if (disabled.value) parts.push(`${disabled.value} désactivé${disabled.value > 1 ? 's' : ''}`)
    return parts.join(' · ')
})

// ─── Formulaire (S2) ────────────────────────────────────────────────────────
// Numéros écrits comme partout ailleurs dans la page (« 06 12 34 56 78 », remarques N9, O11, D12) : un numéro français
// complet est mis en forme quand le champ perd le focus ; l'appel part au format international (toInternational), comme
// avant. Le numéro test s'écrit comme les autres (« 00 00 00 00 00 », relecture du 2/12) ; son nom est dit sous le champ.
const TEST_TAIL = '000000000'
const TEST_INTL = '+33000000000'
// « 00 00 00 00 00 » commence par 00, lu comme un préfixe international : le numéro test est reconnu à part
const isTest = (v) => tail9(v) === TEST_TAIL && /^(0|\+?330?|00330?)0{9}$/.test(String(v ?? '').replace(/[\s.()-]/g, ''))
const intl = (v) => (isTest(v) ? TEST_INTL : toInternational(v))
const field = (v) => {
    if (isTest(v)) return '00 00 00 00 00'
    const i = toInternational(v)
    return /^\+33\d{9}$/.test(i) ? phone(i) : String(v ?? '').trim()
}
const randomMobile = () => field(`+336${String(Math.floor(Math.random() * 1e8)).padStart(8, '0')}`)
const form = reactive({ caller: randomMobile(), called: '', skipWait: false, realTransfer: false, ai: false, callerRecent: '' })
watch(() => setup.data?.testCalled, (v) => v && !form.called && (form.called = field(v)), { immediate: true })
const calledHint = computed(() => (isTest(form.called) ? 'numéro test : aucune marque, aucune source' : ''))
const presets = computed(() => setup.data?.presets ?? null)
const pickCaller = ref('')
const pickCalled = ref('')
watch(pickCaller, (v) => {
    if (!v) return
    if (v === '@new') form.caller = randomMobile()
    else if (v === '@masked') form.caller = ''
    else form.caller = field(v.replace(/^[a-z]+:/, ''))
    form.callerRecent = v.startsWith('recent:') ? form.caller : ''
    pickCaller.value = ''
})
watch(pickCalled, (v) => {
    if (!v) return
    form.called = field(v)
    pickCalled.value = ''
})
const recentLabel = (r) => `${phone(r.number)} · ${r.brand || '—'} · ${when(r.calledAt)}`
const numberLabel = (n) => {
    if (n.kind === 'test') return 'Numéro test · aucune marque, aucune source'
    if (n.kind === 'usual') return `${phone(n.number)} · numéro de test habituel`
    if (n.kind === 'short') return phone(n.number)
    return `${phone(n.number)} · ${n.source ?? `sans source · ${n.company ?? '—'}`}`
}
const callerErr = computed(() => (isForbidden(form.caller) ? FORBIDDEN_TEXT : ''))
const calledErr = computed(() => (isForbidden(form.called) ? FORBIDDEN_TEXT : ''))
// Essai en cours (posé dès le clic, avant toute attente : remarque A1). Pendant l'essai, le formulaire montre ce qui a été
// lancé, en lecture seule (remarques O6, D17) ; après, il le garde pour relancer le même cas.
const mine = computed(() => !!run.current && !run.current.ended)
const otherCall = computed(() => isInCall() && !mine.value)
const blockReason = computed(() => {
    if (!form.called.trim()) return 'Numéro appelé obligatoire'
    if (callerErr.value || calledErr.value) return FORBIDDEN_TEXT
    if (otherCall.value) return 'Un appel du softphone est en cours'
    return ''
})
const sub2 = computed(() => [form.ai ? "l'agent IA décroche, sinon les comptes de test" : 'seuls les comptes de test sonnent, jamais un vrai agent', form.realTransfer && 'transfert réel facturé'].filter(Boolean).join(' · '))
const footMsg = computed(() => {
    if (run.launchError) return { text: run.launchError, bad: true }
    if (otherCall.value) return { text: 'Un appel du softphone est en cours.' }
    if (setup.data && sipKnown.value && active.value.length && !free.value && !mine.value) return { text: "Aucun compte de test libre : l'appel restera en file d'attente." }
    return null
})

const confirm = reactive({ open: false })
const confirmText = computed(() => {
    const who = form.caller.trim()
    const seen = !who ? 'La marque verra un appelant masqué.' : form.callerRecent && tail9(form.callerRecent) === tail9(who) ? `La marque verra le numéro d'un vrai client : ${phone(who)}.` : `La marque verra l'appelant ${phone(who)}.`
    return ['La marque que choisira le compte de test ou l\'agent IA sera vraiment appelée. Ce transfert est facturé.', seen]
})
function submit() {
    if (blockReason.value || mine.value || !softphoneOn.value) return
    // Mise en forme au clic aussi (Entrée sans perte du focus) : la confirmation et le champ disent le même numéro (N4, O7)
    form.caller = field(form.caller)
    form.called = field(form.called)
    if (form.realTransfer) confirm.open = true
    else launch()
}
function launch() {
    confirm.open = false
    loadSetup()
    start({ caller: intl(form.caller.trim()), called: intl(form.called.trim()), skipWait: form.skipWait, realTransfer: form.realTransfer, ai: form.ai })
}
// « Transfert réel » n'est jamais gardé : remis à non dès la fin de l'essai (un oubli coûterait un appel facturé)
watch(() => run.current?.ended, (e) => e && (form.realTransfer = false))

// ─── Suivi (S3) ─────────────────────────────────────────────────────────────
const now = ref(Date.now())
const cur = computed(() => run.current)
const curChannels = computed(() => (cur.value?.linkedid ? run.all.filter((c) => idOf(c) === cur.value.linkedid) : []))
const serverCalls = computed(() => groups())
const others = computed(() => (mine.value ? [] : serverCalls.value.filter((g) => g.id !== cur.value?.linkedid)))
const optsOf = (h) => [h.skipWait && 'sans attente forcée', h.ai && 'agent IA', h.realTransfer && 'transfert réel facturé'].filter(Boolean)
// Heures et durées sur les mêmes instants arrondis à la seconde : heure + durée = heure suivante ; somme = total
const rows = computed(() => {
    const c = cur.value
    if (!c) return []
    // Suivi perdu (relevé en échec) : la dernière étape s'arrête au dernier relevé réussi, sans « en cours » (remarque O5)
    const lost = !!run.error && !c.ended
    const stop = c.ended ? c.endedAt : lost ? Math.max(run.at, c.steps.at(-1)?.start ?? 0) : now.value
    return c.steps.map((s) => {
        const open = !s.end && !c.ended
        return { t: sec(s.start), label: s.label, tip: s.tip ?? null, live: open && !lost, seen: open && lost ? hms(run.at) : null, ms: sec(s.end ?? stop) - sec(s.start) }
    })
})
// Fin (table des fins, plan § 5) : le sens d'un refus SIP connu d'abord, le code ensuite (remarque O7)
const SIP_MEANING = { 404: 'numéro appelé inconnu', 403: 'numéro appelé absent' }
const SIP_TIP = 'Refus du serveur avant décroché, par code SIP : 404 = numéro appelé inconnu du serveur ; 403 = numéro appelé absent de l\'appel ; les autres codes sont donnés tels quels'
const FIN_TIP = `${END_LOCAL} : bouton Raccrocher de cette page ou du softphone. ${END_REMOTE} : la fin vient du serveur (compte de test, marque, agent IA ou serveur lui-même) ; la dernière étape du parcours dit où en était l'appel. ${SIP_TIP}`
// Renvoie le mot de la fin (text), le détail du refus (code : « refusé sans décrocher · SIP 404 Not Found » ; sip : le code
// seul) et, pour un appel fini dans le navigateur mais resté ouvert sur le serveur, le fait en rouge (open, remarques O5, N2)
function endOf(e) {
    let result = e.result ?? ''
    let sip = e.sip ?? null
    // Ancien enregistrement : « Refusé sans décrocher : SIP 404 Not Found »
    const m = !sip && result.match(/^(.*?) : SIP (\d+) ?(.*)$/)
    if (m) [result, sip] = [m[1], { code: Number(m[2]), reason: m[3] }]
    const meaning = sip && SIP_MEANING[sip.code]
    const code = sip ? `SIP ${sip.code}${sip.reason ? ` ${sip.reason}` : ''}` : ''
    if (meaning) return { text: `${meaning.charAt(0).toUpperCase()}${meaning.slice(1)}`, code: `${result.charAt(0).toLowerCase()}${result.slice(1)} · ${code}`, sip: code, bad: true, open: '' }
    const bad = e.bad ?? !!sip
    if (e.stillOpen && !bad) return { text: 'Fin dans le navigateur', code: '', sip: '', bad: false, open: e.forced ? 'fin forcée sur le serveur' : 'resté ouvert sur le serveur' }
    return { text: result || '—', code, sip: code, bad, open: '' }
}
const curEnd = computed(() => (cur.value?.ended ? endOf({ ...cur.value, stillOpen: cur.value.wasOpen }) : null))
// Dessous la fin : le détail du refus, ou « resté ouvert sur le serveur » une fois que le serveur l'a fermé (tant qu'il est
// ouvert, le message rouge au-dessus le dit déjà)
const curEndSub = computed(() => (curEnd.value ? curEnd.value.code || (cur.value.stillOpen ? '' : curEnd.value.open) : ''))
const chrono = computed(() => (cur.value && !cur.value.ended ? wait(sec(now.value) - sec(cur.value.startedAt)) : ''))
const soundOff = computed(() => softphone.volume === 0)
let lastVolume = 1
function toggleSound() {
    if (soundOff.value) setVolume(lastVolume || 1)
    else {
        lastVolume = softphone.volume
        setVolume(0)
    }
}
// Une seule heure de début par appel (remarque O1) : celle du lancement pour l'appel suivi, celle du serveur pour un autre
const isOwn = (g) => !!cur.value && g.id === cur.value.linkedid
const startOf = (g) => (isOwn(g) ? sec(cur.value.startedAt) : g.startedAt)
const describe = (g) => `${phone(g.caller)} → ${phone(g.called, '—')}${startOf(g) ? `, commencé ${since(startOf(g), now.value)}` : ''}`
const notice = ref(null)
const force = reactive({ open: false, busy: false, target: null })
// Confirmation dès que l'appel n'est pas suivi par cette page, même seul sur le serveur : il peut être l'essai d'une autre
// personne (remarque O2). L'appel de cet essai (Notice rouge) se raccroche sans confirmation.
function askForce(g) {
    if (isOwn(g)) doForce(g)
    else Object.assign(force, { open: true, busy: false, target: g })
}
const forceText = computed(() => (force.target ? ["Cet appel n'a pas été lancé depuis cette page : il peut être l'essai d'une autre personne.", `Forcer la fin de l'appel ${describe(force.target)} ?`] : ''))
async function doForce(g) {
    force.busy = true
    try {
        const r = await forceEnd(g.id)
        const n = r.hungUp
        notice.value = { tone: r.failed ? 'error' : 'ok', text: `Appel ${phone(g.caller)} → ${phone(g.called, '—')} : ${n} canal${n > 1 ? 'aux' : ''} raccroché${n > 1 ? 's' : ''} sur le serveur${r.failed ? `, ${r.failed} refusé${r.failed > 1 ? 's' : ''}` : ''}.` }
    } catch (e) {
        notice.value = { tone: 'error', text: `L'appel n'a pas pu être raccroché sur le serveur. Erreur : ${e.message}` }
    } finally {
        Object.assign(force, { open: false, busy: false })
    }
}
const curGroup = computed(() => serverCalls.value.find((g) => g.id === cur.value?.linkedid) ?? null)
// Appels encore ouverts sur le serveur, chacun avec son propre « Forcer la fin » (remarques D5, O2) : le mien (fini dans le
// navigateur) d'abord, puis ceux qu'aucun essai de ce navigateur ne suit
const openCalls = computed(() => [...(cur.value?.ended && cur.value.stillOpen && curGroup.value ? [curGroup.value] : []), ...others.value])
const channelsOpen = ref(false)

// ─── Derniers appels de test (S4) ───────────────────────────────────────────
const stored = ref(storeAvailable())
const history = computed(() => run.history)
const s4Sub = computed(() => {
    if (!stored.value) return 'non enregistré dans ce navigateur'
    const n = history.value.length
    // Vide : la rangée vide dit seule qu'il n'y a rien (remarques D8, N6)
    return n ? `${n} appel${n > 1 ? 's' : ''} · enregistré${n > 1 ? 's' : ''} dans ce navigateur` : ''
})
// Parcours sur une ligne (remarque O3) : ce qui change d'un essai à l'autre quand on règle l'attente ou la file, le temps
// entre le lancement et la première sonnerie chez un compte de test (ou l'arrivée à l'agent IA), puis la dernière étape
// vue sur le serveur. Sans sonnerie : la dernière étape atteinte. Parcours complet, avec la durée de chaque étape, en
// infobulle.
const BROWSER = new Set(Object.values(STATUS))
function pathOf(h) {
    const all = h.steps ?? []
    const server = all.filter((x) => !BROWSER.has(x.label))
    if (!server.length) return all.length ? [all.at(-1).label] : []
    const last = server.at(-1).label
    // Agent IA sans réponse : une file d'attente suit ses étapes, l'appel est passé aux comptes de test (remarque O2).
    // « Agent IA » seul : enregistrement d'avant la distinction sonnerie / en ligne
    const ai = all.findIndex((x) => x.label === 'Agent IA' || /l'agent IA$/.test(x.label))
    const relay = ai >= 0 && all.slice(ai + 1).some((x) => x.label === "File d'attente")
    const pre = relay ? ['Agent IA sans réponse'] : []
    const i = all.findIndex((x, k) => (!relay || k > ai) && (/^Sonne chez /.test(x.label) || (!relay && x.label === 'Agent IA')))
    if (i < 0) return relay ? [...pre, last] : server.length > 1 ? ['…', last] : [last]
    const t = all.slice(0, i).reduce((n, x) => n + x.ms, 0)
    const first = all[i].label === 'Agent IA' ? `Agent IA après ${wait(t)}` : `Sonne après ${wait(t)}`
    return [...pre, ...(all.indexOf(server.at(-1)) > i ? [first, last] : [first])]
}
const pathTip = (h) => (h.steps ?? []).map((s) => `${s.label}${s.tip ? ` (${s.tip})` : ''} : ${wait(s.ms)}`).join('\n')
const PATH_TIP = "Temps entre le lancement et la première sonnerie (compte de test ou agent IA), puis la dernière étape vue sur le serveur. Agent IA sans réponse : il n'a pas décroché en 5 s, l'appel est passé aux comptes de test. Parcours complet, avec la durée de chaque étape, en infobulle"
// Seconde ligne des rangées seulement si une rangée en a besoin (options, refus, appel resté ouvert), et toujours au
// téléphone, où elle porte l'heure et l'appel (remarques D7, D6, O6)
const narrow = useMediaQuery('(max-width: 600px)')
const histD = computed(() => narrow.value || history.value.some((h) => optsOf(h).length || endOf(h).sip || endOf(h).open))
function replay(h) {
    if (mine.value) return
    Object.assign(form, { caller: field(h.caller ?? ''), called: field(h.called ?? ''), skipWait: !!h.skipWait, ai: !!h.ai, realTransfer: false, callerRecent: '' })
    document.querySelector('[data-s2]')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' })
}
const undo = reactive({ text: '', list: null })
let undoTimer = null
function clearHistory() {
    const old = run.history.slice()
    setHistory([])
    Object.assign(undo, { text: `${old.length} appel${old.length > 1 ? 's' : ''} de test effacé${old.length > 1 ? 's' : ''}`, list: old })
    clearTimeout(undoTimer)
    undoTimer = setTimeout(() => Object.assign(undo, { text: '', list: null }), 8000)
}
function undoClear() {
    if (undo.list) setHistory(undo.list)
    Object.assign(undo, { text: '', list: null })
}

// ─── Relevés ────────────────────────────────────────────────────────────────
let slow = null
let clock = null
onMounted(() => {
    loadSetup()
    if (!mine.value) poll()
    slow = setInterval(() => {
        if (document.visibilityState !== 'visible') return
        loadSetup()
        if (!mine.value) poll()
    }, 10000)
    clock = setInterval(() => (now.value = Date.now()), 500)
})
onBeforeUnmount(() => {
    clearInterval(slow)
    clearInterval(clock)
    clearTimeout(undoTimer)
})

// ─── États (contrôles ui:check et captures ; jamais en production) ──────────
// Chaque état est construit à partir d'UN essai cohérent (remarques D7, N10, O9, A5) : le formulaire montre l'essai, les
// canaux correspondent à l'étape affichée (contextes et applications de extensions.conf), l'essai fini est en tête de
// l'historique, et les durées sont celles du parcours réel (vérification de l'appelant ≤ 2,5 s, refus en quelques secondes).
const registry = inject('testeursStates', null)
if (import.meta.env.DEV && registry) {
    // Instant de référence de l'état, repris à chaque état : chronomètre, étapes et canaux décrivent le même relevé (D10, N5)
    let T = Date.now()
    const tester = (username, name, enabled, sip, pin) => ({ id: username, username, name, pin, enabled, online: false, registered: false, inCall: false, onBreak: false, sip })
    const SIP = (o = {}) => ({ registered: false, unreachable: false, inCall: false, paused: false, ...o })
    const baseSetup = () => ({
        testCalled: '+33000000000',
        sipError: null,
        testers: [tester('test01', 'Testeur 1', true, SIP({ registered: true }), '482913'), tester('test02', 'Testeur 2 · poste du plateau de Madagascar', true, SIP({ registered: true, paused: true }), '730156'), tester('test03', 'Testeur 3', false, SIP(), '215087')],
        presets: {
            blacklisted: [{ number: '+33600000002', note: null }, { number: '+33700000003', note: 'TelOn Blacklist' }],
            recentCallers: [{ number: '+33600000004', brand: 'Amazon', calledAt: new Date(T - 3600e3).toISOString() }, { number: '+33600000005', brand: 'Bouygues Telecom', calledAt: new Date(T - 86400e3).toISOString() }],
            numbers: [{ number: '+33000000000', kind: 'test' }, { number: USUAL_TEST, kind: 'usual' }, { number: '118500', kind: 'short' }, { number: '118808', kind: 'short' }, { number: '+33893040690', kind: 'routed', source: 'Mehdi', company: 'Next Tel' }, { number: '+33893040673', kind: 'routed', source: null, company: 'Next Tel' }],
        },
    })
    const freeze = (data) => {
        T = Date.now()
        data = data ?? baseSetup()
        run.frozen = true
        run.at = T
        Object.assign(setup, { data, error: null, reloadError: null, loading: false })
        run.current = null
        run.all = []
        run.error = null
        run.launchError = null
        notice.value = null
        Object.assign(undo, { text: '', list: null })
        Object.assign(softphone, { status: 'idle', error: null, rejected: null, answeredAt: null, earlyAt: null, muted: false, volume: 1 })
        Object.assign(form, { caller: field('+33612345678'), called: field(USUAL_TEST), skipWait: false, ai: false, realTransfer: false, callerRecent: '' })
        run.history = []
        confirm.open = false
        force.open = false
        channelsOpen.value = false
    }
    // Un essai : étapes [libellé, ms] (la dernière en cours, sauf fin), formulaire = essai, linkedid = arrivée sur le serveur
    const ESSAI = { caller: '+33612345678', called: USUAL_TEST, skipWait: false, realTransfer: false, ai: false }
    const lidOf = (ms) => `${Math.floor(ms / 1000)}.1182`
    function essai(list, o = {}) {
        const total = list.reduce((x, [, ms]) => x + ms, 0)
        const endedAt = o.end ? T - 2000 : null
        const startedAt = (o.end ? endedAt : T) - total
        const opts = { ...ESSAI, ...(o.opts ?? {}) }
        let t = startedAt
        const steps = list.map(([label, ms], i) => {
            const st = { key: `s${i}`, label, start: t, end: o.end || i < list.length - 1 ? t + ms : null, browser: i === 0, ...(label.startsWith('Transfert') ? { tip: TIP } : {}) }
            t += ms
            return st
        })
        const c = { ...opts, startedAt, known: [], linkedid: o.linkedid === undefined ? lidOf(startedAt + list[0][1]) : o.linkedid, steps, ended: !!o.end, endedAt, result: o.end?.result ?? null, sip: o.end?.sip ?? null, bad: !!o.end?.bad, stillOpen: !!o.stillOpen, wasOpen: !!o.stillOpen }
        run.current = c
        Object.assign(form, { caller: field(opts.caller), called: field(opts.called), skipWait: opts.skipWait, ai: opts.ai, realTransfer: o.end ? false : opts.realTransfer, callerRecent: '' })
        softphone.status = o.end ? 'ended' : 'established'
        if (o.end) run.history = [{ at: startedAt, ...opts, result: c.result, sip: c.sip, bad: c.bad, stillOpen: !!o.stillOpen, steps: steps.map((x) => ({ label: x.label, ms: sec(x.end) - sec(x.start), ...(x.label.startsWith('Transfert') ? { tip: TIP } : {}) })), total: sec(endedAt) - sec(startedAt) }, ...run.history]
        return c
    }
    // Canal du serveur : durée comptée par Asterisk depuis sa création (fromMs)
    const hhmmss = (ms) => { const v = Math.max(0, Math.round(ms / 1000)); return [Math.floor(v / 3600), Math.floor(v / 60) % 60, v % 60].map((n) => String(n).padStart(2, '0')).join(':') }
    const chan = (c, channel, context, app, state, fromMs, extra = {}) => ({ channel, uniqueid: `${c.linkedid}-${channel}`, linkedid: c.linkedid, caller: c.caller, caller_name: channel.startsWith('PJSIP/panel') ? 'TEST' : '', context, exten: c.called, state, app, duration: hhmmss(T - fromMs), ...extra })
    const stepStart = (c, label) => c.steps.find((x) => x.label === label)?.start ?? c.startedAt
    const CLIENT = 'PJSIP/panel-0000a1f2'
    const AGENT = 'PJSIP/test01-0000a1f3'
    const HEAD = [['Connexion', 1000], ["Vérification de l'appelant", 2000], ["Message d'accueil", 6000]]
    const QUEUE = [...HEAD, ['Attente forcée', 31000], ["File d'attente", 5000], ['Sonne chez test01', 6000]]
    // Transfert : numéro fictif, nommé par le panel comme celui d'une marque (Bouygues Telecom, remarque O7)
    const BRAND_NUM = '+33600000006'
    const TRANSFER = 'Transfert simulé vers Bouygues Telecom'
    const TIP = 'Bouygues Telecom · 06 00 00 00 06'
    // Compte de test en conversation : « En appel » dans Comptes de test, au même relevé que les canaux (remarque O4)
    const busy = (name) => setup.data.testers.forEach((t) => t.username === name && (t.sip = SIP({ registered: true, inCall: true })))

    // Historique : 30 essais variés, chacun construit à partir de ses étapes (total = somme, options = parcours)
    const rnd = (i, k, lo, hi) => lo + Math.round((((i + 1) * 7919 + k * 104729) % 1009) / 1009 * (hi - lo))
    const SCEN = ['std', 'skip', 'refus', 'transfer', 'ai', 'ouvert', 'annule', 'masked', 'ai-relais', 'real', 'coupe', 'std']
    function pastEntry(i) {
        const kind = SCEN[i % SCEN.length]
        const s = (k, lo, hi) => rnd(i, k, lo, hi) * 1000
        const head = [['Connexion', 1000], ["Vérification de l'appelant", 2000], ["Message d'accueil", 6000]]
        const queue = (skip) => [...head, ...(skip ? [] : [['Attente forcée', s(1, 18, 44)]]), ["File d'attente", s(2, 2, 9)], ['Sonne chez test01', s(3, 3, 9)]]
        let steps, result = i % 3 === 1 ? END_REMOTE : END_LOCAL, sip = null, bad = false, open = null
        const o = { caller: i % 7 === 3 ? '' : '+33612345678', called: i % 5 === 4 ? '+33000000000' : USUAL_TEST, skipWait: false, ai: false, realTransfer: false }
        if (kind === 'refus') { steps = [['Connexion', 1000], ["Vérification de l'appelant", 2000]]; result = 'Refusé sans décrocher'; sip = { code: 404, reason: 'Not Found' }; bad = true; o.called = '+33170000000' }
        else if (kind === 'annule') steps = [['Connexion', 1000], ["Vérification de l'appelant", 1000]], result = 'Annulé'
        else if (kind === 'skip') { o.skipWait = true; steps = [...queue(true), ['En ligne avec test01', s(4, 15, 70)]] }
        else if (kind === 'transfer') steps = [...queue(false), ['En ligne avec test01', s(4, 20, 60)], ['Message avant transfert', 4000], [TRANSFER, s(5, 8, 30)]]
        else if (kind === 'real') { o.realTransfer = true; o.skipWait = true; steps = [...queue(true), ['En ligne avec test01', s(4, 20, 50)], ['Message avant transfert', 4000], ['Transfert vers Bouygues Telecom', s(5, 25, 90)]] }
        // Raccroché dans le navigateur pendant l'attente forcée, resté ouvert sur le serveur, fin forcée depuis la page
        else if (kind === 'ouvert') { steps = [...head, ['Attente forcée', s(1, 8, 20)]]; open = { stillOpen: true, forced: true } }
        else if (kind === 'ai') { Object.assign(o, { ai: true, skipWait: true }); steps = [...head, ["Sonne chez l'agent IA", 2000], ["En ligne avec l'agent IA", s(4, 20, 60)]] }
        else if (kind === 'ai-relais') { Object.assign(o, { ai: true, skipWait: true }); steps = [...head, ["Sonne chez l'agent IA", 5000], ["File d'attente", s(2, 2, 6)], ['Sonne chez test01', s(3, 3, 8)], ['En ligne avec test01', s(4, 15, 40)]] }
        // Coupé par le serveur juste après le message d'accueil (cas d'usage 2 du plan)
        else if (kind === 'coupe') { steps = [...head]; result = END_REMOTE }
        else steps = [...queue(false), ['En ligne avec test01', s(4, 15, 70)]]
        const list = steps.map(([label, ms]) => ({ label, ms, ...(label.startsWith('Transfert') ? { tip: TIP } : {}) }))
        return { at: T - (i + 1) * 47 * 60e3 - rnd(i, 9, 0, 1200) * 1000, ...o, result, sip, bad, ...open, steps: list, total: list.reduce((x, y) => x + y.ms, 0) }
    }
    const past = (n) => Array.from({ length: n }, (_, i) => pastEntry(i))

    Object.assign(registry.call, {
        'appel-chargement': () => { freeze(); Object.assign(setup, { data: null, loading: true }) },
        'appel-erreur-comptes': () => { freeze(); Object.assign(setup, { data: null, error: 'Impossible de joindre le serveur des réglages de téléphonie.' }) },
        'appel-relecture-erreur': () => { freeze(); setup.reloadError = 'Impossible de joindre le serveur des réglages de téléphonie.' },
        'appel-sip-erreur': () => { const d = baseSetup(); d.sipError = 'Serveur SIP injoignable'; freeze(d) },
        'appel-sans-compte': () => { const d = baseSetup(); d.testers = []; freeze(d) },
        'appel-aucun-libre': () => { const d = baseSetup(); d.testers = [tester('test01', 'Testeur 1', true, SIP(), '482913'), tester('test02', 'Testeur 2', true, SIP({ unreachable: true }), '730156')]; freeze(d) },
        'appel-repos': () => freeze(),
        'appel-sans-softphone': () => { freeze(); registry.softphoneOff.value = true },
        'appel-micro-refuse': () => { freeze(); run.launchError = 'Accès au micro refusé par le navigateur' },
        'appel-softphone-occupe': () => { freeze(); softphone.status = 'established' },
        'appel-raccourcis-indisponibles': () => { const d = baseSetup(); d.presets = null; freeze(d) },
        'appel-numero-interdit': () => { freeze(); form.called = '+33 (0)8 91 24 23 31' },
        'appel-confirmer-transfert': () => { freeze(); Object.assign(form, { realTransfer: true, caller: field('+33600000004'), callerRecent: field('+33600000004') }); confirm.open = true },
        'appel-connexion': () => { freeze(); essai([['Connexion', 1200]], { linkedid: null }); softphone.status = 'connecting' },
        'appel-en-cours': () => {
            freeze()
            const c = essai(QUEUE)
            run.all = [chan(c, CLIENT, 'from-providers', 'Queue', 'Up', c.steps[1].start), chan(c, AGENT, 'agents', 'AppQueue', 'Ringing', stepStart(c, 'Sonne chez test01'))]
        },
        'appel-en-ligne': () => {
            freeze()
            const c = essai([...QUEUE, ['En ligne avec test01', 38000], ['Message avant transfert', 4000], [TRANSFER, 4000]])
            run.all = [chan(c, CLIENT, 'transfer', 'MusicOnHold', 'Up', c.steps[1].start, { exten: BRAND_NUM, brand: 'Bouygues Telecom' })]
        },
        'appel-agent-ia': () => {
            freeze()
            const c = essai([...HEAD, ["Sonne chez l'agent IA", 2000], ["En ligne avec l'agent IA", 19000]], { opts: { ai: true, skipWait: true } })
            run.all = [chan(c, CLIENT, 'from-providers', 'Dial', 'Up', c.steps[1].start), chan(c, 'PJSIP/ai-0000a1f4', 'from-providers', 'AppDial', 'Up', stepStart(c, "Sonne chez l'agent IA"))]
        },
        'appel-etape-inconnue': () => {
            freeze()
            const c = essai([['Connexion', 1000], ["Vérification de l'appelant", 2000], ['Étape inconnue : brand-announce-custom-context · ExecIf', 3200]])
            run.all = [chan(c, CLIENT, 'brand-announce-custom-context', 'ExecIf', 'Up', c.steps[1].start)]
        },
        'appel-plusieurs-serveur': () => {
            freeze()
            const c = essai([...HEAD, ['Attente forcée', 9000]], { end: { result: END_LOCAL }, stillOpen: true })
            // L'autre appel est en conversation avec test01 depuis 6 min 22 : test01 « En appel » (remarque O4)
            const other = { ...ESSAI, caller: '', called: '+33000000000', linkedid: lidOf(T - 400e3) }
            run.all = [chan(c, CLIENT, 'from-providers', 'MusicOnHold', 'Up', c.steps[1].start), chan(other, 'PJSIP/panel-0000a0c7', 'from-providers', 'Queue', 'Up', T - 400e3), chan(other, 'PJSIP/test01-0000a0c8', 'agents', 'AppQueue', 'Up', T - 382e3)]
            busy('test01')
            // Confirmation demandée pour l'appel d'un autre poste (remarque O2)
            Object.assign(force, { open: true, busy: false, target: groups().find((g) => g.id === other.linkedid) })
        },
        'appel-refuse': () => { freeze(); essai([['Connexion', 1000], ["Vérification de l'appelant", 2000]], { opts: { called: '+33170000000' }, end: { result: 'Refusé sans décrocher', sip: { code: 404, reason: 'Not Found' }, bad: true } }) },
        'appel-termine': () => {
            freeze()
            run.history = past(4)
            essai([...QUEUE, ['En ligne avec test01', 42000]], { end: { result: END_REMOTE } })
        },
        'appel-encore-ouvert': () => {
            freeze()
            const c = essai([...HEAD, ['Attente forcée', 9000]], { end: { result: END_LOCAL }, stillOpen: true })
            run.all = [chan(c, CLIENT, 'from-providers', 'MusicOnHold', 'Up', c.steps[1].start)]
        },
        'appel-repris': () => {
            freeze()
            const c = essai([...HEAD, ['Attente forcée', 12000]])
            run.all = [chan(c, CLIENT, 'from-providers', 'MusicOnHold', 'Up', c.steps[1].start)]
        },
        // Après un rechargement : l'appel de ce navigateur, coupé côté navigateur, attend encore en file sur le serveur
        'appel-orphelin': () => {
            freeze()
            const other = { ...ESSAI, linkedid: lidOf(T - 192e3) }
            run.all = [chan(other, CLIENT, 'from-providers', 'Queue', 'Up', T - 192e3), chan(other, AGENT, 'agents', 'AppQueue', 'Up', T - 141e3)]
            busy('test01')
        },
        'appel-suivi-erreur': () => { freeze(); essai([...HEAD.slice(0, 2), ["Message d'accueil", 3000]]); run.error = 'Serveur SIP injoignable'; run.at = T - 1000 },
        'appel-canaux': () => {
            freeze()
            const c = essai([...QUEUE, ['En ligne avec test01', 38000]])
            run.all = [chan(c, CLIENT, 'from-providers', 'Queue', 'Up', c.steps[1].start), chan(c, AGENT, 'agents', 'AppQueue', 'Up', stepStart(c, 'Sonne chez test01'))]
            busy('test01')
            channelsOpen.value = true
        },
        'appel-historique-plein': () => { freeze(); run.history = past(30) },
        'appel-stockage-indisponible': () => { freeze(); stored.value = false },
        'appel-effacer': () => { freeze(); run.history = past(30); clearHistory() },
    })
    registry.reset.call = () => {
        stored.value = storeAvailable()
        registry.softphoneOff.value = false
    }
}
const softphoneReady = computed(() => softphoneOn.value && !(registry?.softphoneOff?.value))
</script>

<template>
    <!-- Appel de test : formulaire (S2) et suivi (S3) dans la même carte, côte à côte à 1 200 px et plus -->
    <section class="ui-block" data-s2>
        <div class="ui-sec">
            <h2 class="ui-h2">Lancement de l'appel</h2>
            <span class="ui-sec-sub">{{ sub2 }}</span>
            <div class="ui-sec-tools"><a href="/softphone/history" class="ui-more">Historique du softphone ›</a></div>
        </div>
        <div class="ui-card cons">
            <form class="pane frm" @submit.prevent="submit">
                <div class="rows">
                    <FormRow label="Appelant" for="t-caller" :error="callerErr">
                        <div class="fld">
                            <input id="t-caller" v-model="form.caller" class="ui-input mono num" :class="callerErr && 'bad'" placeholder="masqué" autocomplete="off" spellcheck="false" :disabled="mine" @blur="form.caller = field(form.caller)" />
                            <select v-model="pickCaller" class="ui-input pick" aria-label="Remplir l'appelant avec…" :disabled="mine">
                                <option value="" disabled>Remplir avec…</option>
                                <option value="@new">Nouveau numéro</option>
                                <option value="@masked">Masqué</option>
                                <option v-if="!presets" value="@none" disabled>Raccourcis indisponibles</option>
                                <optgroup v-if="presets?.blacklisted?.length" label="Liste noire · 10 derniers inscrits">
                                    <option v-for="b in presets.blacklisted" :key="b.number" :value="`bl:${b.number}`">{{ b.note ? `${phone(b.number)} · ${b.note}` : phone(b.number) }}</option>
                                </optgroup>
                                <optgroup v-if="presets?.recentCallers?.length" label="Clients des 48 dernières heures">
                                    <option v-for="r in presets.recentCallers" :key="r.number" :value="`recent:${r.number}`">{{ recentLabel(r) }}</option>
                                </optgroup>
                            </select>
                        </div>
                    </FormRow>
                    <FormRow label="Numéro appelé" for="t-called" :error="calledErr" :hint="calledHint">
                        <div class="fld">
                            <input id="t-called" v-model="form.called" class="ui-input mono num" :class="calledErr && 'bad'" autocomplete="off" spellcheck="false" :disabled="mine" @blur="form.called = field(form.called)" />
                            <select v-model="pickCalled" class="ui-input pick" aria-label="Remplir le numéro appelé avec…" :disabled="mine">
                                <option value="" disabled>Remplir avec…</option>
                                <option v-if="!presets" value="@none" disabled>Raccourcis indisponibles</option>
                                <option v-for="n in presets?.numbers ?? []" :key="n.number" :value="n.number">{{ numberLabel(n) }}</option>
                            </select>
                        </div>
                    </FormRow>
                    <FormRow label="Options">
                        <div class="opts">
                            <span title="L'appelant passe directement à la file, sans l'attente forcée"><Toggle v-model="form.skipWait" :disabled="mine">Sauter l'attente forcée</Toggle></span>
                            <span title="La marque choisie pendant l'appel, par le compte de test ou l'agent IA, est vraiment appelée. Facturé."><Toggle v-model="form.realTransfer" :disabled="mine">Transfert réel vers la marque · facturé</Toggle></span>
                            <span title="L'appel va directement à l'agent IA, hors quota. S'il ne décroche pas en 5 s, il sonne sur les comptes de test. Conseillé : sauter l'attente forcée."><Toggle v-model="form.ai" :disabled="mine">Vers l'agent IA</Toggle></span>
                        </div>
                    </FormRow>
                </div>
                <div class="foot">
                    <template v-if="softphoneReady">
                        <span :title="blockReason || null">
                            <button type="submit" class="ui-btn primary" :disabled="!!blockReason || mine" :aria-busy="mine">{{ mine ? 'Appel en cours…' : 'Appeler' }}</button>
                        </span>
                        <span v-if="footMsg" class="fmsg" :class="footMsg.bad && 'bad'">{{ footMsg.text }}</span>
                    </template>
                    <span v-else class="fmsg">Le softphone du panel n'est pas configuré : impossible de lancer un appel de test.</span>
                </div>
            </form>

            <div class="pane trk">
                <div class="ph">
                    <div class="pt">
                        <h3 class="ui-dlg-h4 ttl">Suivi de l'appel</h3>
                        <!-- Ligne toujours réservée, vide sans appel suivi (même gabarit que Résultat, remarque D4) -->
                        <p class="psub">
                            <template v-if="cur"><span class="nw">{{ phone(cur.caller) }}</span> → <span class="nw">{{ phone(cur.called) }}</span><template v-for="o in optsOf(cur)" :key="o"> · {{ o }}</template></template><template v-if="mine && serverCalls.length > 1"> · {{ serverCalls.length }} appels de test sur le serveur</template>
                        </p>
                    </div>
                    <div v-if="cur && (curChannels.length || chrono)" class="ptools">
                        <button v-if="curChannels.length" type="button" class="ui-more lnk" data-shot="canaux" @click="channelsOpen = true">Canaux de l'appel ({{ curChannels.length }}) ›</button>
                        <span v-if="chrono" class="chrono">{{ chrono }}</span>
                    </div>
                </div>
                <div v-if="notice || (run.error && cur && !cur.ended) || openCalls.length" class="pn">
                    <Notice v-if="notice" :text="notice.text" :tone="notice.tone" @close="notice = null" />
                    <Notice v-if="run.error && cur && !cur.ended" tone="error" :closable="false" :text="`Impossible de suivre l'appel. Erreur : ${run.error}`" />
                    <!-- Le fait d'abord (rouge pour l'appel de cet essai), la paire de numéros jamais coupée ; les détails dessous, en gris (D11) -->
                    <Notice v-for="g in openCalls" :key="g.id" :tone="isOwn(g) ? 'error' : 'ok'" :closable="false" action="Forcer la fin sur le serveur" :busy="force.busy" @act="askForce(g)">
                        <span class="nl">{{ isOwn(g) ? 'Cet appel est encore ouvert sur le serveur' : cur ? 'Autre appel de test en cours sur le serveur' : 'Appel de test en cours sur le serveur' }} : <span class="nw">{{ phone(g.caller) }} → {{ phone(g.called, '—') }}</span></span>
                        <span class="nl ui-muted">Commencé {{ since(startOf(g), now) }}, ouvert depuis <span class="nw">{{ wait(g.openMs) }}</span><template v-if="stageOf(g.channels)"> · <span class="nw">{{ stageOf(g.channels).label }}</span></template></span>
                    </Notice>
                </div>
                <p v-if="!cur" class="msg empty">{{ openCalls.length ? "Aucun appel de test suivi depuis cette page." : "Aucun appel de test en cours." }}</p>
                <ScrollBox v-else>
                    <!-- Largeurs fixes, quel que soit l'état (D1, D3) : Heure 88 px, Durée 104 px à droite (« 12 min 45 » en gras), Étape prend le reste et se
                         coupe par « … » (nom entier en infobulle). La fin, rangée de conclusion, est en pied : le mot sur la ligne,
                         le détail d'un refus dessous, qui passe à la ligne au besoin (O1) -->
                    <table class="ui-table trace">
                        <thead>
                            <tr><th class="l c-h w-h">Heure</th><th class="l">Étape</th><th class="w-d" title="De la réponse du relevé où l'étape apparaît à celle où une autre la remplace : au moins 1,5 s plus le temps de réponse ; une étape plus courte peut ne pas apparaître. Heures et durées arrondies à la seconde">Durée</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="(r, i) in rows" :key="i" class="r-plain">
                                <td class="l t c-h">{{ hms(r.t) }}</td>
                                <td class="l" :title="r.tip ? `${r.label} (${r.tip})` : r.label"><div class="v stp"><span class="nm" :class="(r.live || r.seen) && 'lbl'">{{ r.label }}</span><span v-if="r.live" class="ui-now">en cours</span><span v-else-if="r.seen" class="seen" title="Le suivi a perdu le serveur : dernière étape vue au dernier relevé réussi">dernier relevé à {{ r.seen }}</span></div><div class="d ph-d">{{ hms(r.t) }}{{ r.live ? ' · en cours' : r.seen ? ` · dernier relevé à ${r.seen}` : '' }}</div></td>
                                <td :class="!r.ms && 'zero'"><div class="v">{{ wait(r.ms) }}</div></td>
                            </tr>
                        </tbody>
                        <tfoot v-if="curEnd">
                            <tr class="r-plain">
                                <td class="l t c-h">{{ hms(sec(cur.endedAt)) }}</td>
                                <td class="l" :title="FIN_TIP"><div class="v"><span class="lbl" :class="curEnd.bad && 'ui-neg'">{{ curEnd.text }}</span></div><div v-if="curEndSub || narrow" class="sub" :class="!curEnd.code && curEndSub && 'ui-neg'"><span class="ph-i">{{ hms(sec(cur.endedAt)) }}{{ curEndSub ? ' · ' : '' }}</span><template v-if="curEnd.sip && curEndSub.endsWith(curEnd.sip)">{{ curEndSub.slice(0, -curEnd.sip.length) }}<span class="nw">{{ curEnd.sip }}</span></template><template v-else>{{ curEndSub }}</template></div></td>
                                <td class="strong"><div class="v">{{ wait(sec(cur.endedAt) - sec(cur.startedAt)) }}</div></td>
                            </tr>
                        </tfoot>
                    </table>
                </ScrollBox>
                <div v-if="mine" class="foot">
                    <button type="button" class="ui-btn danger" @click="hangup()">Raccrocher</button>
                    <button type="button" class="ui-btn icon" :class="softphone.muted && 'on'" :title="softphone.muted ? 'Réactiver le micro' : 'Couper le micro'" :aria-label="softphone.muted ? 'Réactiver le micro' : 'Couper le micro'" @click="setMuted(!softphone.muted)">
                        <MicOff v-if="softphone.muted" :size="15" :stroke-width="2" /><Mic v-else :size="15" :stroke-width="2" />
                    </button>
                    <button type="button" class="ui-btn icon" :class="soundOff && 'on'" :title="soundOff ? 'Remettre le son' : 'Couper le son'" :aria-label="soundOff ? 'Remettre le son' : 'Couper le son'" @click="toggleSound">
                        <VolumeX v-if="soundOff" :size="15" :stroke-width="2" /><Volume2 v-else :size="15" :stroke-width="2" />
                    </button>
                </div>
            </div>
        </div>
    </section>

    <!-- S1 : comptes de test ; État juste après le compte, Nom en dernier (au téléphone, il part dans le défilement) -->
    <section class="ui-block">
        <div class="ui-sec">
            <h2 class="ui-h2">Comptes de test</h2>
            <span v-if="s1Sub" class="ui-sec-sub">{{ s1Sub }}</span>
            <div class="ui-sec-tools"><a :href="AGENT_APP" target="_blank" rel="noopener" class="ui-more">Appli agent ›</a></div>
        </div>
        <div class="ui-card" :class="setup.reloadError && 'ui-dim'">
            <ScrollBox>
                <table class="ui-table accts">
                    <thead>
                        <tr>
                            <th class="l w-c">Compte</th>
                            <th class="l w-s" title="Vu par notre serveur SIP. Libre : téléphone enregistré, ni en appel ni en pause dans la file test : il peut sonner. Sonne : un appel de test le fait sonner. Non joignable : enregistré, mais le serveur ne le joint plus">État</th>
                            <th class="l w-p">PIN</th>
                            <th class="l nm">Nom</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-if="setup.loading && !setup.data">
                            <tr v-for="i in 2" :key="i"><td v-for="j in 4" :key="j" class="l"><div class="ui-sk sk" /></td></tr>
                        </template>
                        <tr v-else-if="setup.error"><td colspan="4" class="l empty ui-neg">Impossible de lire les comptes de test. Erreur : {{ setup.error }}</td></tr>
                        <tr v-else-if="!testers.length"><td colspan="4" class="l empty">Aucun compte de test.</td></tr>
                        <tr v-for="t in testers" v-else :key="t.id" class="r-plain">
                            <td class="l"><span class="lbl">{{ t.username }}</span></td>
                            <td class="l"><span v-if="stateOf(t)" class="st" :class="stateOf(t).cls">{{ stateOf(t).label }}</span><span v-else class="zero">—</span></td>
                            <td class="l" :class="!t.pin && 'zero'"><span v-if="!t.pin">—</span><span v-else class="pin"><span class="mono">{{ t.pin }}</span><CopyButton v-if="t.pin" :text="String(t.pin)" :label="`Copier le PIN de ${t.username}`" /></span></td>
                            <td class="l nm" :class="!t.name && 'zero'" :title="t.name || null"><div class="cut-x">{{ t.name || '—' }}</div></td>
                        </tr>
                    </tbody>
                </table>
            </ScrollBox>
        </div>
        <p v-if="setup.reloadError" class="ui-note ui-neg">Impossible de relire les comptes de test. Erreur : {{ setup.reloadError }}</p>
        <p v-else-if="setup.data?.sipError" class="ui-note ui-neg">Impossible de lire l'état des téléphones sur le serveur SIP. Erreur : {{ setup.data.sipError }}</p>
    </section>

    <!-- S4 : derniers appels de test -->
    <section class="ui-block">
        <div class="ui-sec">
            <h2 class="ui-h2">Derniers appels de test</h2>
            <span v-if="s4Sub" class="ui-sec-sub">{{ s4Sub }}</span>
            <div v-if="history.length" class="ui-sec-tools"><button type="button" class="ui-btn" @click="clearHistory">Effacer</button></div>
        </div>
        <div class="ui-card">
            <ScrollBox>
                <table class="ui-table hist">
                    <!-- La réponse (Fin, Durée) avant le parcours, qui prend le reste (D5, N1). Seconde ligne : les options sous le
                         parcours qu'elles expliquent, le code SIP ou « resté ouvert sur le serveur » sous la fin. Au téléphone, Heure et
                         Appel passent sous la fin ; Fin et Durée restent visibles, le parcours défile (D6, O6) -->
                    <thead>
                        <tr><th class="l c-h w-h">Heure</th><th class="l c-a w-a">Appel</th><th class="l w-f" :title="FIN_TIP">Fin</th><th class="w-d">Durée</th><th class="l pth" :title="PATH_TIP">Parcours</th></tr>
                    </thead>
                    <tbody>
                        <tr v-if="!history.length"><td :colspan="narrow ? 3 : 5" class="l empty">Aucun appel de test dans ce navigateur.</td></tr>
                        <tr v-for="(h, i) in history" :key="i" class="r-link" title="Remettre cet essai dans le formulaire" @click="replay(h)">
                            <td class="l t c-h"><div class="v">{{ when(h.at, now) }}</div><div v-if="histD" class="d" /></td>
                            <td class="l c-a" :title="`${phone(h.caller)} → ${phone(h.called)}`"><div class="v nw cut-x">{{ phone(h.caller) }} → {{ phone(h.called) }}</div><div v-if="histD" class="d" /></td>
                            <td class="l" :title="endOf(h).code ? `${endOf(h).text} : ${endOf(h).code}` : endOf(h).open ? `${endOf(h).text} : ${endOf(h).open}` : endOf(h).text"><div class="v cut-x" :class="endOf(h).bad && 'ui-neg'">{{ endOf(h).text }}</div><div v-if="histD" class="d cut-x"><span class="ph-i">{{ when(h.at, now) }} · vers <span class="nw">{{ phone(h.called) }}</span></span><span class="dt-i" :class="endOf(h).open && 'ui-neg'">{{ endOf(h).sip || endOf(h).open }}</span></div></td>
                            <td><div class="v">{{ wait(h.total) }}</div><div v-if="histD" class="d" /></td>
                            <td class="l pth" :class="!pathOf(h).length && 'zero'" :title="pathTip(h)"><div class="v cut-x"><template v-if="pathOf(h).length"><template v-for="(l, k) in pathOf(h)" :key="k"><span v-if="k" class="sep"> › </span><span :class="l === '…' && 'cut'">{{ l }}</span></template></template><template v-else>—</template></div><div v-if="histD" class="d cut-x">{{ optsOf(h).join(' · ') }}</div></td>
                        </tr>
                    </tbody>
                </table>
            </ScrollBox>
        </div>
    </section>

    <ConfirmDialog v-model:open="confirm.open" title="Transfert réel" :text="confirmText" action="Appeler" @confirm="launch" />
    <ConfirmDialog v-model:open="force.open" title="Forcer la fin sur le serveur" :text="forceText" action="Forcer la fin sur le serveur" danger :busy="force.busy" @confirm="doForce(force.target)" />
    <!-- Sous-titre : l'heure du relevé ; les durées sont l'âge de chaque canal compté par le serveur à ce relevé (N5, D10) -->
    <DetailDialog v-model:open="channelsOpen" :title="cur ? `Canaux de l'appel de ${hms(sec(cur.startedAt))}` : 'Canaux de l\'appel'" :sub="[cur?.linkedid && `identifiant ${cur.linkedid}`, run.at && `relevé à ${hms(run.at)}`].filter(Boolean).join(' · ')" fit>
        <ScrollBox>
            <table class="ui-table">
                <thead><tr><th class="l">Canal</th><th class="l">Contexte</th><th class="l">Application</th><th class="l">État</th><th title="Âge du canal compté par le serveur depuis sa création, au relevé du sous-titre. Le canal du client existe dès son arrivée sur le serveur (après Connexion) ; celui d'un compte de test dès qu'il sonne">Durée</th></tr></thead>
                <tbody>
                    <tr v-if="!curChannels.length"><td colspan="5" class="l empty">Aucun canal sur le serveur.</td></tr>
                    <tr v-for="c in curChannels" :key="c.uniqueid" class="r-plain">
                        <td class="l" :class="!c.channel && 'zero'"><span v-if="c.channel" class="mono">{{ c.channel }}</span><template v-else>—</template></td>
                        <td class="l" :class="!c.context && 'zero'"><span v-if="c.context" class="mono">{{ c.context }}</span><template v-else>—</template></td>
                        <td class="l" :class="!c.app && 'zero'"><span v-if="c.app" class="mono">{{ c.app }}</span><template v-else>—</template></td>
                        <td class="l" :class="!c.state && 'zero'">{{ c.state || '—' }}</td>
                        <td>{{ wait(hmsToMs(c.duration)) }}</td>
                    </tr>
                </tbody>
            </table>
        </ScrollBox>
    </DetailDialog>
    <UndoBar :text="undo.text" action="Annuler" @act="undoClear" @close="undo.text = ''" />
</template>

<style scoped>
/* Carte « Appel de test » (plan § 7, disposition en console) : à 1 200 px et plus, le formulaire à gauche (576 px), le suivi
   à droite, séparés par un filet ; dessous, le suivi passe sous le formulaire. Un seul titre de bloc (P1) : le suivi a un
   titre de section dans la carte. Le formulaire s'arrête à son contenu (bouton Appeler juste sous les champs, remarque D9)
   et reste en vue quand le suivi est long (collant, D13) ; aucun pied n'a de filet propre (D10, N7).
   Retraits : ceux des tableaux (20 px, 14 px sous 900 px) pour les deux volets, le titre du suivi centré sur la hauteur du
   premier champ (N3, N10). */
.cons { display: grid; grid-template-columns: minmax(0, 1fr); }
.cons > .trk { border-top: 1px solid var(--line); }
@media (min-width: 1200px) {
    .cons { grid-template-columns: minmax(0, 576px) minmax(0, 1fr); overflow: clip; }
    .cons > .frm { align-self: start; position: sticky; top: 16px; }
    .cons > .trk { border-top: 0; border-left: 1px solid var(--line); }
}
.pane { min-width: 0; display: flex; flex-direction: column; }
.rows { display: flex; flex-direction: column; gap: 16px; padding: 16px 20px 4px; }
.fld { display: flex; flex-wrap: wrap; gap: 8px; }
.num { width: 200px; }
.pick { width: 150px; }
/* Téléphone : champ et « Remplir avec… » sur une ligne, champ extensible, un seul bord droit ; l'aide du champ vient
   juste dessous (N7, D13) */
@media (max-width: 600px) {
    .fld { flex-wrap: nowrap; width: 100%; }
    .num { flex: 1 1 auto; width: auto; min-width: 0; }
    .pick { flex: none; }
}
.opts { display: flex; flex-direction: column; }
.foot { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; padding: 12px 20px 16px; }
.fmsg { font-size: 12.5px; color: var(--tx-3); }
.fmsg.bad { color: var(--neg); }
/* En-tête du suivi : au téléphone, titre et sous-titre sur toute la largeur, lien et chronomètre dessous (D2, N3) */
.ph { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 8px 12px; padding: 21px 20px 12px; }
.pt { min-width: 0; flex: 1 1 240px; }
.ttl { margin: 0; line-height: 20px; }
.psub { min-height: 18px; margin: 2px 0 0; font-size: 12.5px; line-height: 18px; color: var(--tx-3); }
/* Volet vide : titre, ligne du sous-titre réservée, message ; même gabarit que Résultat (D4) */
.msg.empty { margin: 0; padding: 12px 20px 28px; color: var(--tx-3); }
.ptools { display: flex; align-items: center; gap: 12px; min-height: 20px; white-space: nowrap; }
.pn { display: flex; flex-direction: column; gap: 8px; padding: 0 20px 12px; }
.nl { display: block; }
.lnk { padding: 0; border: 0; background: none; cursor: pointer; font-family: inherit; }
.chrono { min-width: 52px; text-align: right; font-variant-numeric: tabular-nums; color: var(--tx-2); font-size: 13px; }
@media (max-width: 900px) {
    .rows, .foot, .ph, .pn, .msg.empty { padding-left: 14px; padding-right: 14px; }
}
@media (max-width: 600px) { .pt { flex-basis: 100%; } }
/* Un numéro ne se coupe jamais (D2, O12) */
.nw { white-space: nowrap; font-variant-numeric: tabular-nums; }
.ui-table td.t { font-variant-numeric: tabular-nums; }
/* Suivi : largeurs fixes (D1, D3) ; l'étape se coupe par « … », la pastille « en cours » reste entière */
.trace { table-layout: fixed; }
.trace th.w-h { width: 88px; box-sizing: border-box; }
.trace th.w-d { width: 104px; box-sizing: border-box; }
.trace .stp { display: flex; align-items: baseline; min-width: 0; }
.trace .stp .nm { min-width: 0; overflow: hidden; text-overflow: ellipsis; }
.trace .stp .ui-now { flex: none; }
.trace .seen { flex: none; margin-left: 8px; font-size: 12px; color: var(--tx-3); }
.trace tfoot td { border-bottom: 0; }
.trace .ph-d, .ph-i { display: none; }
/* Suivi au téléphone : l'heure passe sous l'étape (.d), la durée reste visible (N2) */
@media (max-width: 600px) {
    .trace .c-h { display: none; }
    .trace .ph-d { display: block; }
    .trace .ph-i { display: inline; }
    .trace .ui-now, .trace .seen { display: none; }
    /* La colonne masquée reste :first-child : la première colonne visible prend le retrait de bord (D5, N1) */
    .trace .c-h + th, .trace .c-h + td { padding-left: var(--edge-x); }
}
/* Derniers appels de test : largeurs fixes, identiques vide et plein (D6, N2) ; le parcours prend le reste. Au téléphone,
   Heure et Appel passent sous la fin (D6, O6) */
.hist th.w-h { width: 124px; }
.hist th.w-a { width: 252px; }
.hist th.w-f { width: 204px; }
.hist th.w-d { width: 88px; }
.hist th, .accts th { box-sizing: border-box; }
.hist .pth { width: 100%; }
/* Au-delà du téléphone, tableaux à largeurs fixes : une valeur trop longue se coupe par « … » (infobulle : valeur entière).
   Comptes de test : Compte, État et PIN fixes, le nom prend le reste (D6) ; au téléphone, le nom part dans le défilement */
@media (min-width: 601px) {
    .hist, .accts { table-layout: fixed; }
    .accts th.w-c { width: 120px; }
    .accts th.w-s { width: 148px; }
    .accts th.w-p { width: 136px; }
    .hist .pth { width: auto; }
    .hist .cut-x, .accts .cut-x { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
}
.hist .sep, .hist .cut { color: var(--tx-3); }
@media (max-width: 600px) {
    .hist .c-h, .hist .c-a { display: none; }
    .hist .c-a + th, .hist .c-a + td { padding-left: var(--edge-x); }
    .hist .ph-i { display: inline; }
    .hist .dt-i { display: none; }
}
.st { font-weight: 500; }
.t-call { color: var(--tx); }
.t-free { color: var(--pos); }
.t-break { color: var(--tx-3); }
.t-bad { color: var(--neg); }
.t-off { color: var(--tx-4); }
.zero { color: var(--tx-4); }
.accts th.nm { width: 100%; }
@media (min-width: 601px) { .accts th.nm { width: auto; } }
/* Message de tableau vide : retrait de bord, aligné sur le titre (le thème lui donne 20 px à toutes les largeurs, N1) */
.ui-table td.empty { padding-left: var(--edge-x); padding-right: var(--edge-x); }
.mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; }
.sk { width: 72px; }
.pin { display: inline-flex; align-items: center; gap: 4px; height: 19px; }
</style>
