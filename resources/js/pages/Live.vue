<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { AlertTriangle, ArrowRightLeft, ChevronDown, Settings } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import EntityName from '@/components/kit/EntityName.vue'
import ModelTable from '@/components/kit/ModelTable.vue'
import ScrollBox from '@/components/kit/ScrollBox.vue'
import Notice from '@/components/kit/Notice.vue'
import SearchField from '@/components/kit/SearchField.vue'
import { isNil } from '@/components/kit/table'
import { useUrlParam, writeParam } from '@/composables/useUrlParam'
// Zéro ou « — » : case grise (--tx-4), comme partout
const z = (v) => isNil(v) && 'zero'
import { hoursHeadline, openingHoursProblem } from '@/lib/openingHours'
import { agree, dayTime, hm, hourMinute, hourRange, loadError, money, otherName, phone, plural } from '@/lib/format'
import { xsrfToken } from '@/lib/csrf'

/**
 * Live : le plateau en direct.
 *   1. État des plateformes et alertes (seulement quand quelque chose ne va pas)
 *   2. En ce moment : appels, agents et numéros, chez nous et chez Voxnode ; puis les pauses (conseil, en cours, demandées)
 *   3. Agents : état en direct et journée en chiffres (ex-Superviseur) ; clic : la journée de l'agent et ses appels
 *   4. Appels en cours sur les deux plateformes
 *   5. Aujourd'hui : heure par heure et par centre
 *   6. Plateformes : régulateur, mode des agents, réseau des agents, pannes et redémarrages
 *
 * Sources : /data/sip/status (notre serveur et ses appels, appels Voxnode), /data/telephony (réglages, agents, régulateur,
 * santé ; voxnode118), /data/live (chiffres du jour par agent, heure, centre ; voxnode118, comme le Superviseur),
 * /data/telephony/break-advice (pauses). « Notre serveur » = sip.118.ae ; « Voxnode » = l'autre plateforme.
 */
const REFRESH_MS = 5000

// ─── Formats ──────────────────────────────────────────────────────────────────
const nf = (n, dec = 0) => (n == null || Number.isNaN(n) ? '—' : Number(n).toLocaleString('fr-FR', { minimumFractionDigits: dec, maximumFractionDigits: dec }))
// Signe moins typographique « − » (comme les écarts du Dashboard)
const eur = (n) => (n == null ? '—' : `${nf(n)} €`.replace('-', '−'))
const eur2 = (n) => (n == null ? '—' : `${nf(n, 2)} €`.replace('-', '−'))
const pc = (v, d = 1) => (v == null ? '—' : `${nf(v, d)} %`)
// 75 → « 1:15 » ; 4 000 → « 1:06:40 »
function clock(sec) {
    if (sec == null) return '—'
    const s = Math.max(0, Math.round(sec))
    const h = Math.floor(s / 3600)
    const m = Math.floor((s % 3600) / 60)
    return h ? `${h}:${String(m).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}` : `${m}:${String(s % 60).padStart(2, '0')}`
}
// Durée cumulée d'une journée (production, pauses, périodes) : « 0 h 56 », « 1 h 20 », comme le Dashboard (hm, lib/format).
// span reste pour le temps écoulé d'une pause en cours (« depuis 12 min », décision n° 14)
function span(sec) {
    if (sec == null) return '—'
    const m = Math.floor(sec / 60)
    return m >= 60 ? `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, '0')}` : `${m} min`
}
// Heures et dates d'événements toujours à l'heure de Paris (« 21:14 », « 12 nov. 14:05 »), comme Qualité (lib/format)
const formatTime = hourMinute
const formatDateTime = dayTime
// Montant d'une ligne de synthèse : à l'euro ; sous 1 €, au centime (même fonction que le Dashboard, lib/format)
const eurS = money
const toSeconds = (hms) => (hms ? hms.split(':').reduce((acc, n) => acc * 60 + Number(n), 0) : 0)
const cap = (s) => (s ? s.charAt(0).toUpperCase() + s.slice(1) : s)

// ─── Chargement : toutes les 5 s, suspendu quand l'onglet est caché ──────────
const data = ref(null)
const telephony = ref(null)
const live = ref(null)
const liveAt = ref(null)
const liveError = ref(null)
const loading = ref(true)
const error = ref(null)
const loadedAt = ref(null)
const now = ref(Date.now())
const get = (url) => fetch(url, { headers: { Accept: 'application/json' } })

// Fournisseurs routés chez nous : relus toutes les minutes au plus
const routedProviders = ref(null)
let providersLoadedAt = 0
async function loadProviders() {
    if (Date.now() - providersLoadedAt < 60000) return
    providersLoadedAt = Date.now()
    const res = await get('/data/providers/selfhosted').catch(() => null)
    if (res?.ok) routedProviders.value = (await res.json()).filter((p) => p.selfhosted)
}

// États déclarés (développement) : la relecture toutes les 5 s est suspendue pour garder l'état affiché
let frozen = false
// « Réessayer » du message d'échec : occupé pendant la nouvelle tentative, comme Dashboard et Qualité
const retrying = ref(false)
async function retry() {
    retrying.value = true
    await load()
    retrying.value = false
}
async function load() {
    if (frozen) return
    loadProviders()
    try {
        const [res, tel, sup] = await Promise.all([get('/data/sip/status'), get('/data/telephony'), get('/data/live').catch(() => null)])
        if (!res.ok) throw new Error(`Erreur HTTP ${res.status}`)
        data.value = await res.json()
        loadedAt.value = Date.now()
        telephony.value = tel.ok ? await tel.json() : { configured: true, ok: false, error: `Erreur HTTP ${tel.status}` }
        // Chiffres du jour par agent : en cas d'échec, les derniers reçus restent affichés (la source répond parfois lentement)
        if (sup?.ok) {
            live.value = await sup.json()
            liveAt.value = Date.now()
            liveError.value = null
        } else {
            liveError.value = sup ? (await sup.json().catch(() => ({}))).error ?? `Erreur HTTP ${sup.status}` : 'Serveur injoignable'
        }
        error.value = null
    } catch (e) {
        error.value = e.message
    } finally {
        loading.value = false
    }
}

// Conseil de pause (API voxnode118), relu toutes les 15 s
const breakAdvice = ref(null)
const breakAdviceAt = ref(0)
async function loadBreakAdvice() {
    if (frozen) return
    const res = await get('/data/telephony/break-advice').catch(() => null)
    if (res?.status === 404) return (breakAdvice.value = null)
    breakAdvice.value = res?.ok ? await res.json() : { ok: false, error: res ? `Erreur HTTP ${res.status}` : 'Serveur injoignable' }
    breakAdviceAt.value = Date.now()
}

const timers = []
function onVisibility() {
    if (document.visibilityState === 'visible') load()
}
onMounted(() => {
    load()
    loadBreakAdvice()
    timers.push(setInterval(() => document.visibilityState === 'visible' && load(), REFRESH_MS))
    timers.push(setInterval(() => document.visibilityState === 'visible' && loadBreakAdvice(), 15000))
    timers.push(setInterval(() => (now.value = Date.now()), 1000))
    document.addEventListener('visibilitychange', onVisibility)
    if (window.location.hash === '#modes') tab.value = 'modes'
})
onUnmounted(() => {
    timers.forEach(clearInterval)
    document.removeEventListener('visibilitychange', onVisibility)
})

const configured = computed(() => data.value?.configured !== false)
const tel = computed(() => (telephony.value?.ok ? telephony.value.data : null))
const st = computed(() => tel.value?.settings ?? {})
const telAgents = computed(() => tel.value?.agents ?? null)
const localAgents = computed(() => data.value?.agents?.data?.agents ?? [])
const sup = computed(() => live.value)
// Problème signalé seulement quand les derniers chiffres reçus ont plus de 30 s (ou qu'aucun n'a été reçu)
const liveStale = computed(() => (liveError.value && (!liveAt.value || now.value - liveAt.value > 30000) ? { error: liveError.value, age: liveAt.value ? Math.round((now.value - liveAt.value) / 1000) : null } : null))

// ─── 1. État des plateformes ────────────────────────────────────────────────
const health = computed(() => data.value?.health)
const serverUp = computed(() => !!(health.value?.ok && health.value.data?.asterisk === 'up'))
const registrations = computed(() => Object.entries(health.value?.data?.registrations ?? {}))
const lineDown = computed(() => registrations.value.length > 0 && registrations.value.some(([, s]) => s !== 'Registered'))
const ourHealthDown = computed(() => tel.value?.health?.state === 'down')
const trunkState = computed(() => health.value?.data?.trunks?.['voxnode-trunk'] ?? null)

// Voxnode injoignable : signalé après 1 min d'échecs de lecture de ses appels (ou d'après la surveillance de voxnode118)
const voxnodeFailingSince = ref(null)
watch(
    () => data.value?.voxnode,
    (v) => {
        if (!v) return
        if (v.ok === false) voxnodeFailingSince.value ??= Date.now()
        else voxnodeFailingSince.value = null
    },
)
const voxnodeDownMinutes = computed(() => {
    const vh = tel.value?.voxnode_health
    const since = vh?.state === 'down' && vh.down_since ? new Date(vh.down_since).getTime() : voxnodeFailingSince.value
    if (since === null || now.value - since < 60 * 1000) return null
    return Math.max(1, Math.floor((now.value - since) / 60000))
})

// Part des nouveaux numéros envoyée chez nous
const share = computed(() => {
    const s = st.value
    if (!tel.value) return { value: '—', ours: null }
    // Une valeur de case, pas une phrase : « Notre serveur » (« chez nous » seulement dans une phrase, D3)
    if (!s.selfhosted_enabled || s.selfhosted_manual_off) return { value: '0 % vers notre serveur', ours: 0, sub: 'notre serveur désactivé' }
    if (!tel.value.available?.selfhosted) return { value: '0 % vers notre serveur', ours: 0, sub: 'notre serveur en panne', problem: true }
    if (s.voxnode_manual_off) return { value: '100 % vers notre serveur', ours: 100, sub: 'Voxnode désactivé' }
    return { value: `${s.selfhosted_percent} % vers notre serveur`, ours: s.selfhosted_percent }
})

const regulator = computed(() => tel.value?.regulator ?? null)
const lastRun = computed(() => regulator.value?.last_run ?? null)
const regulatorStale = computed(() => !!regulator.value && (!lastRun.value?.at || now.value - new Date(lastRun.value.at).getTime() > 2 * 60 * 1000))
const sinceLastRun = computed(() => {
    if (!lastRun.value?.at) return '—'
    const s = Math.max(0, Math.round((now.value - new Date(lastRun.value.at).getTime()) / 1000))
    return s < 60 ? `il y a ${s} s` : `à ${formatTime(lastRun.value.at)}`
})

const statusItems = computed(() => {
    if (!data.value) return []
    const s = st.value
    let ours = { value: 'Actif', ok: true }
    if (!serverUp.value) ours = { value: 'Ne répond pas', problem: true }
    else if (tel.value && (!s.selfhosted_enabled || s.selfhosted_manual_off)) ours = { value: 'Désactivé' }
    else if (ourHealthDown.value) ours = { value: 'En panne', problem: true }
    const items = [{ label: 'Notre serveur', ...ours }]
    if (tel.value) {
        const vx = s.voxnode_manual_off ? { value: 'Désactivé' } : voxnodeDownMinutes.value !== null ? { value: 'Injoignable', problem: true } : !tel.value.available?.voxnode ? { value: 'Indisponible', problem: true } : { value: 'Actif', ok: true }
        items.push({ label: 'Voxnode', ...vx })
        items.push({ label: 'Nouveaux numéros', value: share.value.value, problem: share.value.problem, title: share.value.sub })
    }
    if ('selfhosted_transfers_internal' in s) {
        items.push({
            label: 'Transferts de notre serveur',
            value: s.selfhosted_transfers_internal ? 'Service interne' : 'Vers la marque',
            href: '/sip-server/settings#trafic',
            title: s.selfhosted_transfers_internal
                ? 'Sur notre serveur, tous les transferts vont au service interne. La marque choisie par l’agent reste notée sur l’appel.'
                : "Chaque transfert appelle la marque choisie par l'agent. Si elle ne décroche pas en 20 s, est occupée ou refuse, le client part au service interne.",
        })
    }
    if (routedProviders.value) {
        items.push({ label: 'Fournisseurs sur notre serveur', value: routedProviders.value.length ? routedProviders.value.map((p) => p.name).join(', ') : 'Aucun', ents: routedProviders.value.map((p) => p.name), href: '/providers', title: 'Seuls les numéros de ces fournisseurs peuvent arriver sur notre serveur (fiche de chaque fournisseur)' })
    }
    items.push({ label: 'Trunk marques', value: trunkState.value === 'Avail' ? 'Joignable' : trunkState.value === 'Unavail' ? 'Injoignable' : '—', ok: trunkState.value === 'Avail', problem: trunkState.value === 'Unavail', title: 'Ligne par laquelle notre serveur appelle les marques lors d’un transfert' })
    items.push({ label: 'Ligne OVH', value: !registrations.value.length ? '—' : lineDown.value ? 'Déconnectée' : 'Connectée', ok: registrations.value.length && !lineDown.value, problem: lineDown.value, title: registrations.value.map(([line, state]) => `${line} : ${state}`).join(' · ') })
    if (regulator.value) items.push({ label: 'Régulateur', value: regulatorStale.value ? 'Arrêté' : sinceLastRun.value, ok: !regulatorStale.value, problem: regulatorStale.value, title: lastRun.value?.reason })
    return items
})

// Les données sont relues toutes les 5 s : au-delà de 20 s, elles sont figées
const freshness = computed(() => {
    if (!loadedAt.value) return null
    const s = Math.max(0, Math.round((now.value - loadedAt.value) / 1000))
    return s > 20 ? { text: `Pas de mise à jour depuis ${s} s`, problem: true } : { text: `Actualisé il y a ${s} s`, problem: false }
})
const hoursWanted = computed(() => st.value?.opening_hours ?? null)
const hoursProblem = computed(() => openingHoursProblem(hoursWanted.value, data.value?.['opening-hours']?.data ?? null))
const hoursNow = computed(() => (data.value ? hoursHeadline(hoursWanted.value) : null))
const service = computed(() => sup.value?.service ?? null)

// ─── Alertes ──────────────────────────────────────────────────────────────────
const DATA_LOW_BYTES = 20e9
const ROOT_LOW_BYTES = 5e9
function diskLow(prefix, min) {
    const d = health.value?.data ?? {}
    const total = d[`${prefix}_total`]
    return (total && d[`${prefix}_used`] / total > 0.9) || (d[`${prefix}_free`] != null && d[`${prefix}_free`] < min)
}
// Un agent sans plateforme quelques secondes est en train de basculer : signalé au-delà de 30 s (pas en pause)
const noPlatformSince = new Map()
const lostAgents = ref([])
watch(telAgents, (list) => {
    const t = Date.now()
    const current = new Set()
    for (const a of list ?? []) {
        if (!a.online || a.current_platform || a.on_break === true) continue
        current.add(a.id)
        if (!noPlatformSince.has(a.id)) noPlatformSince.set(a.id, t)
    }
    for (const id of [...noPlatformSince.keys()]) if (!current.has(id)) noPlatformSince.delete(id)
    lostAgents.value = (list ?? []).filter((a) => current.has(a.id) && t - noPlatformSince.get(a.id) >= 30 * 1000)
})
const alerts = computed(() => {
    const list = []
    const s = st.value
    if (data.value && !serverUp.value) list.push('Notre serveur ne répond pas.')
    if (tel.value && s.selfhosted_enabled && !s.selfhosted_manual_off && ourHealthDown.value) {
        list.push(`Notre serveur est en panne. Tout part chez Voxnode. Notre serveur recevra de nouveau des numéros après ${s.pbx_recovery_minutes} min sans problème.`)
    }
    const restart = (tel.value?.health?.events ?? []).find((e) => e.state === 'restart' && now.value - new Date(e.at).getTime() < 30 * 60 * 1000)
    if (restart) list.push(`Notre serveur a redémarré à ${formatTime(restart.at)}. Les appels en cours à ce moment-là ont été coupés. ${restart.reason ?? ''}`.trim())
    if (telephony.value?.ok === false) list.push(`Impossible de lire les réglages de téléphonie : les alertes de Voxnode, du trunk et du régulateur ne peuvent pas s'afficher. Erreur : ${telephony.value.error}`)
    if (liveStale.value) list.push(`Impossible de lire les chiffres du jour par agent${liveStale.value.age ? ` : ceux affichés datent d'il y a ${liveStale.value.age} s` : ''}. Erreur : ${liveStale.value.error}`)
    const vh = tel.value?.voxnode_health
    if (s?.voxnode_manual_off && vh?.auto_disabled_at) {
        const back = vh.state === 'up' ? `Il répond de nouveau depuis ${vh.up_since ? formatTime(vh.up_since) : '—'}.${s.voxnode_auto_on ? '' : ' Réactivez-le dans Configuration si tout est normal.'}` : 'Il ne répond toujours pas.'
        list.push(`Voxnode a été désactivé automatiquement à ${formatTime(vh.auto_disabled_at)} car il ne répondait plus. ${back}`)
    }
    if (trunkState.value === 'Unavail') list.push('Le trunk vers les marques ne répond plus : les transferts vont au service interne.')
    if (lineDown.value) list.push('La ligne OVH est déconnectée. Le softphone du panel ne peut plus appeler l’extérieur.')
    if (diskLow('disk_data', DATA_LOW_BYTES) || diskLow('disk_root', ROOT_LOW_BYTES)) list.push('Le disque de notre serveur est presque plein. Le détail est dans Configuration, onglet Serveur et stockage.')
    if (hoursProblem.value?.level === 'error') list.push(hoursProblem.value.text)
    if (regulatorStale.value) list.push(`Le régulateur est arrêté : les agents ne sont plus déplacés entre notre serveur et Voxnode. ${lastRun.value?.at ? `Dernière décision à ${formatTime(lastRun.value.at)}.` : 'Aucune décision connue.'}`)
    const failed = (telAgents.value ?? []).filter((a) => a.online && a.switch_failed && a.switch_failed_at && now.value - new Date(a.switch_failed_at).getTime() < 15 * 60 * 1000)
    const failedTo = (p) => failed.filter((a) => a.switch_failed === p).map((a) => a.username).join(', ')
    if (failedTo('selfhosted')) list.push(`Ces agents n’ont pas pu passer sur notre serveur : ${failedTo('selfhosted')}. Un nouvel essai aura lieu automatiquement dans quelques minutes.`)
    if (failedTo('voxnode')) list.push(`Ces agents n’ont pas pu repasser chez Voxnode : ${failedTo('voxnode')}. Nouvel essai dans 2 min.`)
    if (lostAgents.value.length) list.push(`Ces agents sont connectés au panel mais leur téléphone n’est relié à aucune plateforme depuis plus de 30 s (téléphone pas allumé, déconnecté après un appel manqué, ou problème de connexion) : ${lostAgents.value.map((a) => a.username).join(', ')}.`)
    if (voxnodeDownMinutes.value !== null && !s?.voxnode_manual_off) list.push(`Voxnode ne répond plus depuis ${voxnodeDownMinutes.value} min. Les transferts de ses agents et la connexion de ses agents ne marchent probablement plus. Si ça dure, désactivez Voxnode dans Configuration.`)
    return list
})

// ─── Appels en cours : notre serveur (canaux regroupés par linkedid) et Voxnode ─
const agentNames = computed(() => new Set([...(telAgents.value ?? []), ...localAgents.value].map((a) => a.username)))
function channelAgent(channel) {
    const name = channel?.match(/^PJSIP\/(.+)-[0-9a-f]+$/)?.[1]
    return name && agentNames.value.has(name) ? name : null
}
// Étapes : mêmes libellés pour les deux plateformes ; key regroupe pour les filtres et les chiffres du haut
const STAGES = {
    // Un seul mot pour l'étape, celui d'En ce moment et de la bascule ; le détail en gris à côté
    welcome: { key: 'welcome', label: 'Accueil', detail: 'introduction' },
    forced: { key: 'forced', label: 'Accueil', detail: 'attente forcée' },
    queue: { key: 'queue', label: "En attente d'un agent" },
    waiting: { key: 'waiting', label: 'En attente' },
    agent: { key: 'agent', label: 'Avec un agent' },
    ai: { key: 'ai', label: "Avec l'agent IA" },
    brand: { key: 'transfer', label: 'Transfert vers la marque' },
    internal: { key: 'transfer', label: 'Transféré au service interne' },
    announcement: { key: 'transfer', label: 'Message avant transfert' },
    transferred: { key: 'transfer', label: 'Transféré' },
    agent_or_transferred: { key: 'agent_or_transfer', label: 'Avec un agent ou transféré' },
    panel: { key: 'panel', label: 'Softphone du panel' },
}
function callStatus(client, agentInCall) {
    switch (client.context) {
        case 'from-providers':
            if (client.app === 'Queue') return agentInCall ? STAGES.agent : STAGES.queue
            if (client.app === 'MusicOnHold') return STAGES.forced
            if (client.app === 'Dial') return STAGES.ai
            return STAGES.welcome
        case 'transfer-announce':
            return STAGES.announcement
        case 'internal-service':
            return STAGES.internal
        case 'transfer':
            return STAGES.brand
        case 'panel-dial':
        case 'panel-out':
            return STAGES.panel
        default:
            return { key: 'other', label: 'Transfert en cours' }
    }
}
const ourCalls = computed(() => {
    const channels = data.value?.calls?.data?.calls ?? []
    const groups = {}
    for (const c of channels) (groups[c.linkedid || c.uniqueid] ??= []).push(c)
    return Object.values(groups).map((chs) => {
        const first = chs.find((c) => c.uniqueid === c.linkedid) ?? chs[0]
        const agentChannel = chs.find((c) => channelAgent(c.channel) && c.app === 'AppQueue' && c.state === 'Up')
        return {
            id: first.linkedid || first.uniqueid,
            platform: 'selfhosted',
            caller: first.caller,
            exten: first.exten === 's' ? null : first.exten,
            status: callStatus(first, !!agentChannel),
            agent: agentChannel ? channelAgent(agentChannel.channel) : null,
            seconds: Math.max(...chs.map((c) => toSeconds(c.duration))),
        }
    })
})
const voxnode = computed(() => data.value?.voxnode ?? null)
const voxnodeCalls = computed(() =>
    (voxnode.value?.ok ? voxnode.value.calls : []).map((c) => ({
        id: `vx-${c.id}`,
        platform: 'voxnode',
        caller: c.caller,
        exten: c.called,
        status: STAGES[c.stage] ?? STAGES.waiting,
        agent: c.agent,
        seconds: c.started_at ? Math.max(0, Math.round(Date.now() / 1000 - c.started_at)) : 0,
        queueSeconds: c.queue_since ? Math.max(0, Math.round(Date.now() / 1000 - c.queue_since)) : null,
    })),
)
const liveCalls = computed(() => [...ourCalls.value, ...voxnodeCalls.value])
// Appels terminés : gardés 2 min, grisés (dans ce navigateur seulement)
const endedCalls = ref([])
let seenCalls = new Map()
watch(liveCalls, (list) => {
    const t = Date.now()
    const readable = { selfhosted: data.value?.calls?.ok !== false, voxnode: !!voxnode.value?.ok }
    const current = new Map(list.map((c) => [c.id, { ...c, startedAt: t - c.seconds * 1000 }]))
    const ended = endedCalls.value.filter((c) => t - c.endedAt < 2 * 60 * 1000 && !current.has(c.id))
    for (const [id, previous] of seenCalls) {
        if (current.has(id)) continue
        if (!readable[previous.platform]) {
            current.set(id, previous)
            continue
        }
        ended.push({ ...previous, lastStatus: previous.status, status: { key: 'ended', label: 'Terminé' }, endedAt: t })
    }
    seenCalls = current
    endedCalls.value = ended
})
const byStage = (key) => liveCalls.value.filter((c) => c.status.key === key)
// Durée de l'appel en cours de chaque agent, d'après la liste des appels
const callSeconds = computed(() => Object.fromEntries(liveCalls.value.filter((c) => c.agent).map((c) => [c.agent, c.seconds])))
const splitCalls = (list) => ({ ours: list.filter((c) => c.platform === 'selfhosted').length, theirs: list.filter((c) => c.platform === 'voxnode').length })
// Mêmes mots et même ordre que les rangées d'En ce moment (le parcours d'un appel)
const CALL_FILTERS = [
    { key: '', label: 'Tous' },
    { key: 'intro', label: 'Accueil', title: 'Accueil et attente forcée' },
    { key: 'queue', label: "En attente d'un agent" },
    { key: 'agent', label: 'Avec un agent' },
    { key: 'transfer', label: 'En transfert' },
]
const callFilter = ref('')
const inFilter = (c, k) => !k || (k === 'intro' ? ['welcome', 'forced', 'waiting'].includes(c.status.key) : k === 'agent' ? ['agent', 'ai', 'agent_or_transfer', 'panel'].includes(c.status.key) : k === 'transfer' ? ['transfer', 'other'].includes(c.status.key) : c.status.key === k)
const callFilters = computed(() => CALL_FILTERS.map((x) => ({ ...x, n: liveCalls.value.filter((c) => inFilter(c, x.key)).length })))
// Ordre : ceux qui attendent un agent d'abord (la plus longue attente en tête), puis l'accueil, avec un agent, en transfert ;
// les terminés à la fin
const STAGE_ORDER = { queue: 0, waiting: 1, welcome: 2, forced: 2, agent: 3, ai: 3, agent_or_transfer: 3, panel: 3, transfer: 4, other: 4 }
// La liste montre les 15 premiers (ceux qui attendent un agent en tête) ; les autres sur demande, jamais une rangée coupée
const CALLS_SHOWN = 15
const callsAll = ref(false)
watch(callFilter, () => (callsAll.value = false))
const tableCalls = computed(() => [
    ...liveCalls.value.filter((c) => inFilter(c, callFilter.value)).sort((a, b) => (STAGE_ORDER[a.status.key] ?? 5) - (STAGE_ORDER[b.status.key] ?? 5) || b.seconds - a.seconds),
    ...(callFilter.value ? [] : [...endedCalls.value].sort((a, b) => b.endedAt - a.endedAt)),
])
// Un seul nom par plateforme sur les trois pages : « Notre serveur » (« chez nous » seulement dans une phrase), puis Voxnode
const PLATFORMS = { selfhosted: 'Notre serveur', voxnode: 'Voxnode', server: 'Notre serveur' }

// ─── En ce moment : appels, agents, numéros ──────────────────────────────────
const onlineAgents = computed(() => (telAgents.value ? telAgents.value.filter((a) => a.online) : localAgents.value.filter((a) => a.registered).map((a) => ({ ...a, current_platform: 'selfhosted', wanted_platform: 'selfhosted' }))))
const isRegistered = (a) => a.registered ?? !!a.current_platform
const countOn = (list, key) => list.filter((a) => a.current_platform === key).length
const splitAgents = (list) => (tel.value ? { ours: countOn(list, 'selfhosted'), theirs: countOn(list, 'voxnode') } : { ours: countOn(list, 'selfhosted'), theirs: null })
const longestWait = (p) => {
    const l = byStage('queue').filter((c) => c.platform === p)
    return l.length ? Math.max(...l.map((c) => c.seconds)) : null
}
const realWaitOurs = computed(() => {
    const q = data.value?.queue?.ok ? data.value.queue.data : null
    return q && q.waiting > 0 ? q.max_wait : null
})
const realWaitTheirs = computed(() => {
    const l = byStage('queue').filter((c) => c.platform === 'voxnode' && c.queueSeconds != null)
    return l.length ? Math.max(...l.map((c) => c.queueSeconds)) : null
})
const row = (label, ours, theirs, extra = {}) => ({ label, ours, theirs, total: ours == null || theirs == null ? null : ours + theirs, ...extra })
const waitRow = (label, a, b, extra = {}) => ({ label, ours: clock(a), theirs: clock(b), total: a == null && b == null ? '—' : clock(Math.max(a ?? 0, b ?? 0)), text: true, ...extra })
const nowCalls = computed(() => {
    const welcome = splitCalls([...byStage('welcome'), ...byStage('forced')])
    const queue = splitCalls(byStage('queue'))
    const agent = splitCalls([...byStage('agent'), ...byStage('ai'), ...byStage('agent_or_transfer')])
    const transfer = splitCalls([...byStage('transfer'), ...byStage('other')])
    const all = splitCalls(liveCalls.value)
    const rows = [
        row('Total', all.ours, all.theirs, { strong: true }),
        row('Accueil', welcome.ours, welcome.theirs, { title: 'Accueil et attente forcée' }),
        row("En attente d'un agent", queue.ours, queue.theirs),
        waitRow('Attente la plus longue', longestWait('selfhosted'), longestWait('voxnode'), { title: "Depuis le début de l'appel (accueil et attente forcée compris)" }),
        // Pas de rouge : aucun seuil d'attente n'est fixé par voxnode118 ni par un réglage (question au coordinateur)
        waitRow('Attente réelle la plus longue', realWaitOurs.value, realWaitTheirs.value, { title: "Depuis l'entrée dans la file d'attente d'un agent" }),
        row('Avec un agent', agent.ours, agent.theirs),
        row('En transfert', transfer.ours, transfer.theirs),
    ]
    const legacy = byStage('waiting').length
    const note = voxnode.value && !voxnode.value.ok ? (voxnode.value.configured === false ? 'Appels Voxnode non disponibles ici' : `Impossible de lire les appels Voxnode. Erreur : ${voxnode.value.error}`) : legacy ? `Plus ${legacy} en attente chez Voxnode, étape inconnue` : ''
    return { rows, note }
})
const busyAgents = computed(() => onlineAgents.value.filter((a) => a.in_call))
const freeAgents = computed(() => onlineAgents.value.filter((a) => isRegistered(a) && !a.in_call && a.on_break !== true))
const pausedAgents = computed(() => onlineAgents.value.filter((a) => !a.in_call && a.on_break === true))
const unreachableAgents = computed(() => onlineAgents.value.filter((a) => !isRegistered(a) && !a.in_call && a.on_break !== true))
const nowAgents = computed(() => {
    // Même lecture que la bascule des Agents et que la liste (/data/live) : un agent n'est compté qu'une fois, dans le même état
    // aux deux endroits (D2, N1, O3). La téléphonie ne sert que si cette liste manque.
    if (sup.value?.agents) {
        const split = (keys) => {
            const l = agents.value.filter((a) => keys.includes(a.state.key))
            return { ours: l.filter((a) => a.platform && a.platform !== 'voxnode').length, theirs: l.filter((a) => a.platform === 'voxnode').length, total: l.length }
        }
        const r = (label, keys, extra = {}) => {
            const x = split(keys)
            return row(label, x.ours, x.theirs, { total: x.total, ...extra })
        }
        const u = split(['unreachable'])
        return [
            r('Total', ['call', 'free', 'break', 'unreachable'], { strong: true, title: 'Agents en ligne : en appel, libres, en pause ou non joignables' }),
            r('En appel', ['call']),
            r('Libres', ['free']),
            r('En pause', ['break']),
            r('Non joignables', ['unreachable'], { oursProblem: u.ours > 0, theirsProblem: u.theirs > 0, totalProblem: u.total > 0 }),
        ]
    }
    const u = tel.value
        ? { ours: unreachableAgents.value.filter((a) => (a.current_platform ?? a.wanted_platform) === 'selfhosted').length, theirs: unreachableAgents.value.filter((a) => (a.current_platform ?? a.wanted_platform) === 'voxnode').length }
        : { ours: 0, theirs: null }
    const o = splitAgents(onlineAgents.value)
    const b = splitAgents(busyAgents.value)
    const f = splitAgents(freeAgents.value)
    const p = splitAgents(pausedAgents.value)
    return [
        row('Total', o.ours, o.theirs, { strong: true, title: 'Agents en ligne : en appel, libres, en pause ou non joignables' }),
        row('En appel', b.ours, b.theirs),
        row('Libres', f.ours, f.theirs),
        row('En pause', p.ours, p.theirs),
        row('Non joignables', u.ours, u.theirs, { oursProblem: u.ours > 0, theirsProblem: u.theirs > 0, totalProblem: u.ours + (u.theirs ?? 0) > 0 }),
    ]
})
// « Numéros routés » (phonenumbers.current_endpoint) retiré d'En ce moment (O2, finition 3) : 0 / 13 contredisait les
// « 12 numéros chez nous sur 17 » du régulateur, sans définition confirmée ; le compte vivant est dans la décision du régulateur

// ─── Pauses : conseil (voxnode118), en cours, demandées, journée habituelle ───
const BREAK_TYPES = { pause: 'Pause', lunch: 'Déjeuner', manager: 'Manager' }
// Pas de durée « trop longue » : aucune limite de pause n'est fixée par voxnode118 ni par un réglage (N12, question au coordinateur)
const parisHm = () => new Intl.DateTimeFormat('fr-FR', { timeZone: 'Europe/Paris', hour: '2-digit', minute: '2-digit' }).format(now.value)
const pauses = computed(() => {
    const d = breakAdvice.value?.ok ? breakAdvice.value.data : null
    if (!d) return null
    const l = d.live ?? {}
    const verdict = ['ok', 'tight', 'busy'].includes(l.verdict) ? l.verdict : 'unknown'
    const callers = l.callers ?? {}
    const waiting = callers.waiting ?? {}
    const intro = callers.introOrForced ?? {}
    const agents = l.agents ?? {}
    const elapsed = Math.max(0, Math.floor((now.value - breakAdviceAt.value) / 1000))
    const side = (v) => (v == null ? '—' : v)
    const hm = parisHm()
    const usual = d.usual ?? null
    // Journée habituelle en faits (comme les autres lignes du bloc) : chaque plage d'un seul tenant, jamais coupée
    const usualFacts = usual ? [['Habituellement calme', usual.quietRanges ?? usual.quietest ?? []], ['Habituellement chargé', usual.busyRanges ?? []]] : []
    const slots = usual?.slots ?? []
    const maxShare = Math.max(1, ...slots.map((x) => x.share))
    return {
        verdict,
        message: l.message,
        // Ce sur quoi s'appuie le conseil, en infobulle du verdict : ses propres comptes (relus toutes les 15 s), qui ne doivent
        // pas se lire à côté de ceux d'En ce moment et de la bascule des Agents (relus toutes les 5 s, D2, O3)
        basis: [
            l.verdict !== 'closed' && agents.free != null && waiting.total != null ? `Conseil calculé sur ${plural(agents.free, 'agent libre', 'agents libres')} pour ${plural(waiting.total, 'appelant', 'appelants')} en attente d'un agent, les deux plateformes ensemble.` : '',
            `En attente d'un agent : ${side(waiting.server)} chez nous, ${side(waiting.voxnode)} chez Voxnode. Dans l'accueil ou l'attente forcée : ${side(intro.server)} chez nous, ${side(intro.voxnode)} chez Voxnode.`,
        ].filter(Boolean).join(' '),
        breaksLine: agents.online != null ? `${agents.onBreak ?? 0} sur ${agents.online} connectés${agents.lunch ? `, dont ${agents.lunch} en déjeuner` : ''}` : null,
        breaks: (l.breaks ?? []).map((b) => ({ id: b.id, name: otherName(b.id, b.name), type: BREAK_TYPES[b.type] ?? b.type, since: span(b.sinceSec + elapsed) })),
        requested: l.breaksRequested ?? [],
        live: !['closed', 'nobody'].includes(l.verdict),
        usual,
        usualFacts,
        basedOn: usual?.basedOn?.length ? `D'après les ${usual.basedOn.length} derniers ${new Date(usual.basedOn[0]).toLocaleDateString('fr-FR', { weekday: 'long' })}s` : '',
        slots: slots.map((sl) => ({ ...sl, h: Math.max(10, (sl.share / maxShare) * 100), current: sl.slot <= hm && hm < sl.end, tick: /^(\d\d):00$/.test(sl.slot) && Number(sl.slot.slice(0, 2)) % 2 === 0 })),
    }
})
const SLOT_LEVELS = { calm: 'calme', normal: 'normal', busy: 'chargé' }

// ─── Agents : état en direct et journée en chiffres ───────────────────────────
const telByName = computed(() => Object.fromEntries((telAgents.value ?? []).map((a) => [a.username, a])))
// Centre d'un agent sous le nom du tableau des centres (« Madagascar », pas la clé « dedi ») quand il s'y trouve
function centerName(key) {
    if (!key) return ''
    const k = String(key).toLowerCase()
    const c = (sup.value?.centers ?? []).find((x) => [x.key, x.id, x.name].some((v) => v != null && String(v).toLowerCase() === k))
    return c?.name ?? cap(key)
}
function agentState(a) {
    if (!a.online || a.presenceState === 'offline') return { key: 'offline', label: 'Hors ligne', tone: 'off' }
    if (a.inCall || a.presenceState === 'in_call') return { key: 'call', label: 'En appel', tone: 'call', since: callSeconds.value[a.id] ?? (a.currentCall?.sinceSec || null) }
    if (a.presenceState === 'break' || a.breakType) return { key: 'break', label: BREAK_TYPES[a.breakType] ?? 'Pause', tone: 'break', since: a.breakSinceSec ?? a.sinceSec }
    if (a.sipRegistered === false) return { key: 'unreachable', label: 'Non joignable', tone: 'bad' }
    return { key: 'free', label: 'Libre', tone: 'free', since: a.presenceSinceSec ?? a.sinceSec }
}
const AGENT_FILTERS = [
    { key: 'online', label: 'En ligne' },
    { key: 'call', label: 'En appel' },
    { key: 'free', label: 'Libres' },
    { key: 'break', label: 'En pause' },
    { key: 'unreachable', label: 'Non joignables' },
    { key: 'offline', label: 'Hors ligne' },
]
const agentFilter = ref('online')
const agentSearch = ref('')
const agentSort = reactive({ key: 'id', dir: 1 })
const AGENT_COLS = [
    { k: 'calls', label: 'Appels', f: (v) => nf(v), tip: 'Appels décrochés aujourd’hui' },
    { k: 'missed', label: 'Manqués', f: (v) => nf(v), tip: 'Sonneries non décrochées : appels qui ont sonné chez l’agent sans qu’il décroche. Pas un perdu : l’appel reste en file et sonne chez un autre agent' },
    // Moyenne sur 0 appel : « — » (D15), comme Aujourd'hui
    // « Durée agent » : la durée avec l'agent, jamais « Durée moy. », qui veut dire la durée totale de l'appel au Dashboard (O13)
    { k: 'ahtSec', label: 'Durée agent', f: clock, avg: true, tip: 'Durée moyenne de conversation avec l’agent' },
    // Durées cumulées au format du Dashboard (« 0 h 56 ») : les chiffres s'alignent sur l'unité
    { k: 'productionSec', label: 'Production', f: hm, gs: true, tip: 'Temps connecté hors pauses' },
    { k: 'breakSec', label: 'Pauses', f: hm, tip: 'Pauses, déjeuner et manager' },
    { k: 'revenue', label: 'CA', f: eur, gs: true, tip: 'CA calculé 45 min après l’appel : les appels plus récents n’en ont pas encore' },
    // Même mot que le Dashboard et la fiche d'appel : CA moins le reverse des sources (glossaire)
    { k: 'margin', label: 'Bénéfice', f: eur, strong: true, tip: 'CA moins le reverse des sources' },
    { k: 'alerts', label: 'Alertes', f: (v) => nf(v), gs: true, tip: 'Alertes de comportement et techniques' },
    // 1 décimale : la note reçue est arrondie au dixième (conventions, n° 19)
    { k: 'audioQuality', label: 'Qualité', f: (v) => (v ? nf(v, 1) : '—'), tip: 'Score audio moyen (sur 4,4) de ses appels' },
    { k: 'netSipMs', label: 'Réseau', f: (v) => (v == null ? '—' : `${nf(v)} ms`), tip: 'Temps de réponse du serveur à son téléphone' },
]
// Secours (comme l'ancien Serveur SIP) : chiffres du jour indisponibles (/data/live en échec) → les agents en ligne lus sur
// la téléphonie, ou à défaut sur notre serveur (/data/sip/status) : leur état et leur plateforme, sans chiffres
const agentsFallback = computed(() => !sup.value?.agents && !!liveStale.value && onlineAgents.value.length > 0)
const fallbackList = () => onlineAgents.value.map((a) => ({
    id: a.username, online: true, inCall: !!a.in_call, breakType: a.on_break ? a.break_type ?? 'pause' : null,
    presenceState: a.in_call ? 'in_call' : a.on_break ? 'break' : 'available', sipRegistered: isRegistered(a), platform: a.current_platform ?? null,
    fallback: true,
}))
const agents = computed(() => {
    const list = sup.value?.agents ?? (agentsFallback.value ? fallbackList() : [])
    return list.map((a) => {
        const t = telByName.value[a.id]
        return {
            ...a,
            state: agentState(a),
            breakSec: a.fallback ? null : (a.pauseSec ?? 0) + (a.lunchSec ?? 0) + (a.managerSec ?? 0),
            alerts: a.fallback ? null : (a.alertsBehaviour ?? 0) + (a.alertsTechnical ?? 0),
            centerName: centerName(a.center),
            platformLabel: a.platform ? PLATFORMS[a.platform] : 'Aucune',
            forced: a.platformMode && a.platformMode !== 'auto' ? PLATFORMS[a.platformMode] : null,
            moving: t && t.current_platform && t.wanted_platform && t.current_platform !== t.wanted_platform ? PLATFORMS[t.wanted_platform] : null,
        }
    })
})
const agentCounts = computed(() => {
    const c = { online: 0, call: 0, free: 0, break: 0, unreachable: 0, offline: 0 }
    for (const a of agents.value) {
        c[a.state.key]++
        if (a.state.key !== 'offline') c.online++
    }
    return c
})
const agentRows = computed(() => {
    const q = agentSearch.value.trim().toLowerCase()
    const k = agentSort.key
    return agents.value
        .filter((a) => (agentFilter.value === 'online' ? a.state.key !== 'offline' : a.state.key === agentFilter.value))
        .filter((a) => !q || [a.id, a.name, a.centerName].some((v) => v?.toLowerCase().includes(q)))
        .sort((a, b) => (k === 'id' ? agentSort.dir * a.id.localeCompare(b.id) : agentSort.dir * ((b[k] ?? -1) - (a[k] ?? -1))))
})
// Chevron du kit (ListTable) : tourné vers le haut en ordre croissant. dir = 1 : identifiant croissant (A → Z), chiffres
// décroissants (le plus grand d'abord) ; un second clic inverse les deux (D4)
const sortUp = (k) => (k === 'id' ? agentSort.dir > 0 : agentSort.dir < 0)
// Case d'un agent : moyenne sur 0 appel « — » (D15)
const agentVal = (c, a) => (c.avg && !a.calls ? '—' : c.f(a[c.k]))
function sortBy(k) {
    if (agentSort.key === k) agentSort.dir = -agentSort.dir
    else Object.assign(agentSort, { key: k, dir: 1 })
}
const agentTotals = computed(() => {
    const l = agentRows.value
    const s = (k) => l.reduce((acc, a) => acc + (a[k] ?? 0), 0)
    const calls = s('calls')
    const q = l.filter((a) => a.audioQuality && a.audioQualityCalls)
    const qn = q.reduce((acc, a) => acc + a.audioQualityCalls, 0)
    return {
        calls, missed: s('missed'), ahtSec: calls ? s('totalAgentSec') / calls : null, productionSec: s('productionSec'), breakSec: s('breakSec'),
        revenue: s('revenue'), margin: s('margin'), alerts: s('alerts'), audioQuality: qn ? q.reduce((acc, a) => acc + a.audioQuality * a.audioQualityCalls, 0) / qn : null, netSipMs: null,
    }
})

// Journée d'un agent : périodes, heure par heure, appels
const agentDialog = reactive({ open: false, agent: null, calls: null, error: null })
const OUTCOMES = { transferred_brand: 'Transféré à la marque', transferred_internal: 'Transféré au service interne', caller_hangup: 'Raccroché par le client', agent_hangup: "Raccroché par l'agent", with_agent: 'Avec un agent', not_answered: 'Non décroché' }
async function openAgent(a) {
    Object.assign(agentDialog, { open: true, agent: a, calls: null, error: null })
    const res = await get(`/superviseur/data?agent=${encodeURIComponent(a.id)}&date=${sup.value?.date ?? ''}`).catch(() => null)
    const json = res ? await res.json().catch(() => ({})) : {}
    if (agentDialog.agent?.id !== a.id) return
    if (res?.ok && Array.isArray(json.calls)) agentDialog.calls = json.calls
    else agentDialog.error = json.error ?? (res ? `Erreur HTTP ${res.status}` : 'Serveur injoignable')
}
// L'agent ouvert est dans l'adresse (?agent=) : un lien copié ou un rechargement rouvre sa journée, dès la première lecture
// des agents (agent inconnu aujourd'hui : la fenêtre s'ouvre à son nom, sans période ni appel)
const urlAgent = useUrlParam('agent', () => (agentDialog.open ? agentDialog.agent?.id : null))
if (urlAgent) {
    const stop = watch([() => sup.value?.agents, agentsFallback], ([list, fb]) => {
        if (!list && !fb) return
        stop()
        if (fb) return writeParam('agent', null)
        openAgent(agents.value.find((a) => a.id === urlAgent) ?? { id: urlAgent })
    })
}
const dialogAgent = computed(() => {
    const id = agentDialog.agent?.id
    return (id && agents.value.find((a) => a.id === id)) || agentDialog.agent
})
const ACTIVITY = { pause: 'Pause', lunch: 'Déjeuner', manager: 'Manager' }
// Périodes : bornes arrondies à la minute la plus proche, durée = fin − début de ces minutes. Une période commence à la minute
// où la précédente finit, la durée se vérifie sur ses heures, et la somme des pauses fait le fait « Pauses » (D3, N4).
const toMin = (t) => {
    const [h, m, sec] = String(t).split(':').map(Number)
    return h * 60 + m + ((sec || 0) >= 30 ? 1 : 0)
}
const fromMin = (m) => `${String(Math.floor(m / 60) % 24).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`
const agentPeriods = computed(() => {
    const a = dialogAgent.value
    if (!a) return []
    const [ph, pm] = parisHm().split(':').map(Number)
    return [
        ...(a.workPeriods ?? []).map((p) => ({ ...p, label: 'Travail', work: true })),
        ...(a.breakPeriods ?? []).map((p) => ({ ...p, label: ACTIVITY[p.type] ?? p.type, work: false })),
    ]
        .sort((x, y) => x.from.localeCompare(y.from))
        .map((p) => {
            const from = toMin(p.from)
            const to = p.to ? toMin(p.to) : Math.max(from, ph * 60 + pm)
            return { ...p, fromText: fromMin(from), toText: p.to ? fromMin(to) : 'en cours', min: Math.max(0, to - from) }
        })
})
// Minutes d'une activité (pause, déjeuner, manager) : la somme de ses rangées ; sans rangée, le cumul reçu
const breakMin = (a, type, sec) => {
    const rows = agentPeriods.value.filter((p) => !p.work && p.type === type)
    return rows.length ? rows.reduce((t, p) => t + p.min, 0) : Math.floor((sec ?? 0) / 60)
}
// Heure par heure de l'agent : même règle de CA partiel que la page (moneyPending) ; même écriture d'heure (hourRange)
const agentHours = computed(() => {
    const a = dialogAgent.value
    const hours = a?.sampleHours ?? sup.value?.hours ?? []
    if (!a) return []
    return hours.map((h, i) => ({ hour: h, calls: a.hourlyCalls?.[i] ?? 0, revenue: a.hourlyRevenue?.[i] ?? 0 })).filter((h) => h.calls || h.revenue)
})
const agentHourTable = computed(() => {
    const list = agentHours.value
    const total = list.reduce((t, h) => ({ calls: t.calls + h.calls, revenue: t.revenue + h.revenue }), { calls: 0, revenue: 0 })
    return {
        lw: '140px', first: 'Heure', cls: 'dense', empty: 'Aucun appel.',
        cols: [{ label: 'Appels' }, { label: 'CA', tip: DAY_COLS.find((c) => c.k === 'revenue').tip }],
        rows: list.length ? [
            // Ligne Journée en tête, comme la fenêtre d'un jour du Dashboard
            { key: 'day', cls: 'r-total', label: 'Journée', strong: true, cells: [{ v: nf(total.calls) }, { v: eurS(total.revenue), cls: 'strong' }] },
            ...list.map((h) => ({ key: h.hour, label: hourRange(h.hour), lcls: 'ui-muted', cells: [{ v: nf(h.calls) }, moneyPending(h.hour) ? partialCell(h.revenue, eurS) : { v: eurS(h.revenue) }] })),
        ] : [],
    }
})
// Faits : chaque morceau d'une valeur est gris quand il est nul (règle NIL, comme les faits du régulateur) ; une ligne dont tout
// est nul s'écrit en un mot (« aucune pause »), en gris. Un séparateur (chaîne) prend le gris du morceau qui le suit.
const seg = (t, v = t) => ({ t, nil: isNil(v) })
const hhmm = (t) => (t ? String(t).slice(0, 5) : '—')
function fact(label, xs, none) {
    const parts = xs.map((x, i) => (typeof x === 'string' ? { t: x, nil: xs[i + 1]?.nil ?? false } : x))
    const real = parts.filter((x, i) => typeof xs[i] !== 'string')
    return [label, none && real.every((x) => x.nil) ? [{ t: none, nil: true }] : parts]
}
const agentFacts = computed(() => {
    const a = dialogAgent.value
    if (!a) return []
    const aht = a.calls ? clock(a.ahtSec) : '—'
    const tr = a.transfers ? clock(a.avgTransferSec) : '—'
    return [
        fact('Appels décrochés', [seg(nf(a.calls))]),
        fact('Manqués', [seg(nf(a.missed))]),
        fact('Transferts', [seg(nf(a.transfers)), ' · ', seg(`${nf(a.brandTransfers)} à la marque`, nf(a.brandTransfers)), ', ', seg(`${nf(a.internalTransfers)} au service interne`, nf(a.internalTransfers))], 'aucun'),
        fact('Raccrochés', [seg(`${nf(a.agentHangups)} par l'agent`, nf(a.agentHangups)), ' · ', seg(`${nf(a.callerHangups)} par le client`, nf(a.callerHangups))], 'aucun'),
        fact('Durée moyenne', [seg(`${aht} avec l'agent`, aht), ' · ', seg(`${tr} en transfert`, tr)], '—'),
        fact('CA', [seg(eur(a.revenue)), ' · ', seg(`${eur2(a.revenuePerCall)} par appel`, eur2(a.revenuePerCall))]),
        // Même mot que le Dashboard ; la part dit ce qu'elle est (« du CA »)
        fact('Bénéfice', a.revenue ? [seg(eur(a.margin)), ' · ', seg(`${pc(a.marginRatePct, 1)} du CA`, pc(a.marginRatePct, 1))] : [seg(eur(a.margin))]),
        // Durées cumulées en « h mm », comme le tableau
        // Somme des rangées de Travail et pauses (mêmes minutes arrondies), pour que le fait se vérifie sur le tableau (D3, N4)
        ...(() => {
            const [p, l, m] = [breakMin(a, 'pause', a.pauseSec), breakMin(a, 'lunch', a.lunchSec), breakMin(a, 'manager', a.managerSec)].map((x) => hm(x * 60))
            const rows = agentPeriods.value.filter((x) => !x.work)
            const longest = rows.length ? Math.max(...rows.map((x) => x.min)) * 60 : a.longestBreakSec
            return [fact('Pauses', [seg(`${p} pause`, p), ' · ', seg(`${l} déjeuner`, l), ' · ', seg(`${m} manager`, m), ...(a.breaks ? [' · ', seg(`${plural(a.breaks, 'pause')}, la plus longue ${hm(longest)}`, nf(a.breaks))] : [])], 'aucune pause')]
        })(),
        // Heures à la minute, comme partout (conventions : heures d'un événement)
        fact('Connexion', [seg(`première à ${hhmm(a.firstLoginAt)}`, hhmm(a.firstLoginAt)), ' · ', seg(`dernier appel à ${hhmm(a.lastCallAt)}${a.lastBrand ? ` (${a.lastBrand})` : ''}`, hhmm(a.lastCallAt))], '—'),
        fact('Alertes', [seg(`${nf(a.alertsBehaviour)} de comportement`, nf(a.alertsBehaviour)), ' · ', seg(`${nf(a.alertsTechnical)} techniques`, nf(a.alertsTechnical))], 'aucune'),
        // 1 décimale : la note reçue est arrondie au dixième
        fact('Qualité audio', a.audioQuality ? [seg(nf(a.audioQuality, 1)), { t: ` sur ${plural(a.audioQualityCalls ?? 0, 'appel mesuré', 'appels mesurés')}`, nil: false }, ' · ', seg(plural(a.audioQualityBad ?? 0, 'dégradé'), nf(a.audioQualityBad ?? 0))] : [seg('—')]),
        fact('Réseau', a.netSipMs == null ? [seg('—')] : [{ t: `serveur ${nf(a.netSipMs)} ms · site ${nf(a.netHttpMs)} ms`, nil: false }]),
    ]
})

// ─── Aujourd'hui : heure par heure, par centre ───────────────────────────────
const DAY_COLS = [
    { k: 'calls', label: 'Appels', f: (v) => nf(v) },
    { k: 'answered', label: 'Décrochés', f: (v) => nf(v) },
    // Une part dit de quoi elle est la part (« des appels », « du CA »), comme Qualité : elle ne se lit pas comme un écart
    { k: 'notAnswered', label: 'Non décrochés', f: (v) => nf(v), tip: 'Appels sans agent : raccrochés avant la file (accueil, attente imposée), en attendant un agent ou à un moment inconnu. Les perdus en attendant un agent sont dans Service', sub: (r) => (r.calls && r.notAnswered ? `${pc((r.notAnswered / r.calls) * 100)} des appels` : '') },
    // Le reste des transferts (service interne) en infobulle, comme la fenêtre d'un agent le dit en faits (O10)
    { k: 'transfers', label: 'Transferts', f: (v) => nf(v), gs: true, sub: (r) => (r.transfers ? `${nf(r.brandTransfers)} à la marque` : ''), cellTip: (r) => (r.transfers ? `${nf(r.brandTransfers)} à la marque · ${nf(r.transfers - (r.brandTransfers ?? 0))} au service interne` : undefined) },
    // Moyennes : « — » sans appel décroché (rien à moyenner), comme les centres sans appel
    { k: 'avgQueueWaitSec', label: 'Attente moy.', f: clock, avg: true, tip: "Attente moyenne d'un agent, après l'attente forcée" },
    // Une ligne, le mot du tableau des Agents (« Durée agent ») ; la définition en infobulle (D8, O13)
    { k: 'avgAgentSec', label: 'Durée agent', f: clock, avg: true, tip: 'Durée moyenne de conversation avec l’agent' },
    { k: 'revenue', label: 'CA', f: eurS, gs: true, money: true, tip: 'CA calculé 45 min après l’appel : « partiel » pour une heure plus récente, dont une partie des appels ne l’a pas encore' },
    { k: 'margin', label: 'Bénéfice', f: eurS, strong: true, money: true, tip: 'CA moins le reverse des sources', sub: (r) => (r.marginRatePct != null && r.revenue ? `${pc(r.marginRatePct, 1)} du CA` : '') },
    { k: 'revenuePerCall', label: 'CA / appel', f: eur2, money: true, avgMoney: true },
]
// Heure dont le CA n'est pas encore complet (le CA d'un appel est écrit 45 min après lui, glossaire) : la même règle pour la page
// et la fenêtre d'un agent (D1, N2, N3, O1, O6). Le CA déjà connu est écrit, avec « partiel » dessous : la somme des heures fait
// la Journée et le total des centres, qui le comptent aussi. Un CA encore nul (aucun appel de l'heure ne l'a) : « — ».
// La moyenne par appel d'une heure partielle n'a pas de sens (« 0,18 € ») : « — ».
const PARTIAL = 'partiel'
const PARTIAL_TIP = 'CA calculé 45 min après l’appel : une partie des appels de cette heure ne l’a pas encore'
const UNKNOWN_TIP = 'CA calculé 45 min après l’appel : pas encore connu'
function moneyPending(hour) {
    const h = Number(String(hour).slice(0, 2))
    if (Number.isNaN(h)) return false
    const [ph, pm] = parisHm().split(':').map(Number)
    return (h + 1) * 60 > ph * 60 + pm - 45
}
// Un appel dont le CA n'est pas encore écrit : CA nul et fin de l'appel il y a moins de 45 min (ou appel en cours)
function callMoneyPending(c) {
    if (c.revenue) return false
    const [h, m, sec] = String(c.time ?? '').split(':').map(Number)
    if (Number.isNaN(h)) return false
    const end = h * 3600 + m * 60 + (sec || 0) + (c.totalSec ?? 0)
    const [ph, pm] = parisHm().split(':').map(Number)
    return c.totalSec == null || end > (ph * 60 + pm - 45) * 60
}
// Case d'un montant d'heure partielle : la valeur connue et « partiel », ou « — » s'il n'y a encore rien
const partialCell = (v, f, cls) => (v ? { v: f(v), c: PARTIAL, tip: PARTIAL_TIP, cls } : { v: '—', c: '', tip: UNKNOWN_TIP, cls })
// Live : tous ses tableaux en densité serrée (.dense), celle du tableau des agents (13 colonnes) : un seul jeu de retraits
// sur la page. Deux tableaux de même forme l'un sous l'autre (kit/ModelTable) : 1re colonne de même largeur, colonnes de chiffres égales,
// donc au même endroit quel que soit le contenu (T10). Seconde ligne : la part des non décrochés, les transferts à la marque, le taux de marge.
const dayCells = (r, pending = false) => DAY_COLS.map((c) => {
    const cls = [c.gs && 'gs', c.strong && 'strong'].filter(Boolean).join(' ')
    if (pending && c.avgMoney) return { v: '—', c: '', tip: UNKNOWN_TIP, cls }
    if (pending && c.money) return partialCell(r[c.k], c.f, cls)
    return { v: c.avg && !r.answered ? '—' : c.f(r[c.k]), c: c.sub?.(r) ?? '', tip: c.cellTip?.(r), cls }
})
// Colonnes dont l'en-tête ou la seconde ligne ne tient pas dans la largeur commune (« Non décrochés » et « 34,6 % des appels »,
// « 567 à la marque » après le filet de groupe, « CA / appel » coupé après « / ») : leur propre largeur
// Transferts : la sous-ligne la plus large d'une journée chargée (« 1 000 à la marque »), mesurée (D9, N6)
const DAY_W = { notAnswered: '134px', transfers: '140px', revenuePerCall: '108px' }
const dayCols = DAY_COLS.map((c) => ({ label: c.label, tip: c.tip, cls: c.gs ? 'gs' : '', w: DAY_W[c.k] }))
// « Autres heures » : ce que la Journée compte hors des heures du tableau, pour que la somme des rangées fasse la Journée (O1,
// même règle que « Sans centre »)
const SUMS = ['calls', 'answered', 'notAnswered', 'transfers', 'brandTransfers', 'revenue', 'margin']
const restOf = (day, list) => {
    const rest = Object.fromEntries(SUMS.map((k) => [k, (day[k] ?? 0) - list.reduce((a, r) => a + (r[k] ?? 0), 0)]))
    rest.revenuePerCall = rest.calls ? rest.revenue / rest.calls : null
    // Pas de part du CA sous un reste : sa base (quelques euros) donne des parts sans sens (« −1 345 % ») ; glossaire :
    // pas de % sur une base négative ou presque nulle
    rest.marginRatePct = null
    return rest
}
const dayTable = computed(() => {
    const day = sup.value?.day ?? {}
    const hours = (sup.value?.byHour ?? []).filter((h) => h.calls)
    const rest = restOf(day, hours)
    return {
        lw: '140px', first: 'Heure', cols: dayCols, cls: 'dense',
        rows: [
            { key: 'day', cls: 'r-total', label: 'Journée', strong: true, cells: dayCells(day) },
            ...hours.map((h) => ({ key: h.hour, label: hourRange(h.hour), lcls: 'ui-muted', cells: dayCells(h, moneyPending(h.hour)) })),
            ...(rest.calls > 0 ? [{ key: 'other', label: 'Autres heures', lcls: 'ui-muted', ltip: 'Appels de la journée hors des heures du tableau', cells: dayCells(rest) }] : []),
        ],
    }
})
// « Sans centre » : ce que la Journée compte hors des centres (appels non décrochés, sans agent d'un centre), pour que
// la somme des rangées fasse la Journée (comme Centres : total des centres + sans centre = total)
const centerTable = computed(() => {
    const list = sup.value?.centers ?? []
    const rest = restOf(sup.value?.day ?? {}, list)
    const rows = list.map((r) => ({ key: r.name, label: r.name, strong: true, cells: dayCells(r) }))
    // Bénéfice souvent négatif : un appel non décroché coûte son reverse sans CA (glossaire)
    if (rest.calls > 0) {
        rows.push({ key: 'none', label: 'Sans centre', strong: true, lcls: 'ui-muted', ltip: "Appels sans agent d'un centre (non décrochés surtout)", cells: dayCells(rest) })
    }
    return { lw: '140px', first: 'Centre', cols: dayCols, cls: 'dense', empty: 'Aucun centre.', rows }
})
const yesterday = computed(() => sup.value?.yesterdaySameTime ?? null)

// ─── Plateformes : régulateur, mode des agents, réseau, pannes ───────────────
const tab = ref('regulator')
const regReason = (e) => (e.type === 'reset' ? 'Le régulateur repart de zéro. Notre serveur était désactivé ou en panne, ou Voxnode était désactivé.' : agree(e.reason))
// Compteur d'une bascule : un nombre seul (agents forcés, agents à surveiller), rien sinon ; l'âge du régulateur est dans le
// bandeau, la dernière panne en tête de son tableau
const TABS = computed(() => [
    { key: 'regulator', label: 'Régulateur' },
    { key: 'modes', label: 'Mode des agents', n: pinnedCount.value || null, title: pinnedCount.value ? `${plural(pinnedCount.value, 'agent forcé', 'agents forcés')} sur une plateforme` : 'Tous les agents en mode automatique' },
    { key: 'network', label: 'Réseau des agents', n: flaggedCount.value || null, bad: flaggedCount.value > 0, title: flaggedCount.value ? `${plural(flaggedCount.value, 'agent', 'agents')} à surveiller` : undefined },
    { key: 'outages', label: 'Pannes et redémarrages' },
])
// Valeur nulle d'un fait : zéro, « — », « 0 / 0 », « aucun », « non mesurée » : grise (.nil), comme dans les tableaux
const nilFact = (v) => isNil(v) || /^(0|—)( \/ (0|—))+$/.test(v) || ['aucun', 'non mesurée'].includes(v)
const regFacts = computed(() => {
    const r = lastRun.value
    const q = r?.queue
    const vq = r?.voxnode_queue
    // Faits de la dernière décision, datés (D11, O4) : ils peuvent différer d'En ce moment, relu toutes les 5 s
    return [
        ['Dernière décision', r?.at ? `à ${formatTime(r.at)}` : '—', 'Chiffres lus par le régulateur au moment de sa dernière décision'],
        ['Agents automatiques en ligne', nf(r?.active_agents), 'Agents en ligne que le régulateur peut déplacer (mode automatique), au moment de la décision'],
        // Libellés de case : « notre serveur » (« chez nous » seulement dans une phrase)
        ['Agents sur notre serveur / objectif', r ? `${nf(r.on_selfhosted)} / ${nf(r.target)}` : '—', 'Au moment de la décision'],
        ['Décalage d\'agents', offsetText(r?.offset), "Agents envoyés en renfort chez nous (+) ou chez Voxnode (−), selon l'attente des clients des deux côtés. Revient vers 0, d'un agent toutes les 5 min quand personne n'attend."],
        ...(q ? [
            // L'attente la plus longue dans la même ligne que sa file (« 0 » seul quand personne n'attend)
            ['File de notre serveur', `${nf(q.waiting)}${q.waiting_long ? ` · dont ${nf(q.waiting_long)} depuis plus de 20 s` : ''}${q.waiting ? ` · la plus longue ${clock(q.max_wait)}` : ''}`],
        ] : []),
        ['File de Voxnode', vq ? `${plural(vq.calls, 'appel')} · ${nf(vq.natural)} en attente d'agent${vq.waiting_long ? `, dont ${nf(vq.waiting_long)} depuis plus de 30 s` : ''}` : 'non mesurée', vq ? "En attente d'agent : après l'attente forcée" : undefined],
    ]
})
const offsetText = (v) => (v == null ? '—' : v === 0 ? 'aucun' : `${v > 0 ? '+' : '−'}${Math.abs(v)} agent${Math.abs(v) > 1 ? 's' : ''} chez nous`)
// Agents déplacés par une décision : « → notre serveur : dedi011, dedi012 · → Voxnode : dedi016 »
const movedText = (e) => [e.to_selfhosted?.length && `→ notre serveur : ${e.to_selfhosted.join(', ')}`, e.to_voxnode?.length && `→ Voxnode : ${e.to_voxnode.join(', ')}`].filter(Boolean).join(' · ')
const regulatorEvents = computed(() => (regulator.value?.events ?? []).slice(0, 10))
// Heure seule pour un déplacement d'aujourd'hui, la date au-delà (O11)
const parisDay = (v) => new Intl.DateTimeFormat('fr-CA', { timeZone: 'Europe/Paris' }).format(new Date(v))
const eventAt = (v) => (v && parisDay(v) === parisDay(now.value) ? formatTime(v) : formatDateTime(v))

const PIN_OPTIONS = [
    { value: '', label: 'Automatique' },
    { value: 'selfhosted', label: 'Toujours notre serveur' },
    { value: 'voxnode', label: 'Toujours Voxnode' },
]
const pinBusy = ref(false)
const pinMessage = ref(null)
const modeSearch = ref('')
const allTelAgents = computed(() => {
    const q = modeSearch.value.trim().toLowerCase()
    return [...(telAgents.value ?? [])].filter((a) => !q || [a.username, a.name, a.callcenter].some((v) => v?.toLowerCase().includes(q))).sort((a, b) => a.username.localeCompare(b.username))
})
const pinnedCount = computed(() => (telAgents.value ?? []).filter((a) => a.pin).length)
async function setPin(agent, value) {
    pinBusy.value = true
    try {
        const res = await fetch(`/data/telephony/agents/${agent.id}`, {
            method: 'PUT',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
            body: JSON.stringify({ pin: value || null }),
        })
        const json = await res.json().catch(() => ({}))
        if (!res.ok) throw new Error(json.message || `Erreur HTTP ${res.status}`)
        pinMessage.value = { ok: true, text: `${agent.username} est maintenant en mode « ${PIN_OPTIONS.find((o) => o.value === value)?.label} »` }
        await load()
    } catch (e) {
        pinMessage.value = { ok: false, text: e.message }
    } finally {
        pinBusy.value = false
    }
}

const networkHours = ref(24)
const network = ref(null)
const networkLoading = ref(false)
async function loadNetwork() {
    networkLoading.value = true
    try {
        const res = await get(`/data/telephony/network?hours=${networkHours.value}`)
        network.value = res.ok ? await res.json() : null
    } finally {
        networkLoading.value = false
    }
}
watch(networkHours, () => loadNetwork())
watch(tab, (t) => t === 'network' && !network.value && loadNetwork())
onMounted(() => loadNetwork())
const networkFlag = (r) => (r.sip_avg !== null && r.sip_avg > 600) || r.sip_lost >= 3 || r.disconnects >= 2
const networkRows = computed(() =>
    [...(network.value?.agents ?? [])]
        .map((r) => ({ ...r, flagged: networkFlag(r), live: telByName.value[r.username] ?? null }))
        .sort((a, b) => b.flagged - a.flagged || (b.sip_avg ?? 0) - (a.sip_avg ?? 0)),
)
const flaggedCount = computed(() => networkRows.value.filter((r) => r.flagged).length)
function liveNet(a) {
    if (!a?.net_sip_measured_at && !a?.net_measured_at) return { text: '—', old: true }
    const at = new Date(a.net_sip_measured_at ?? a.net_measured_at).getTime()
    return { text: `serveur ${a.net_sip_ms ?? '—'} ms · site ${a.net_http_ms ?? '—'} ms`, old: Date.now() - at > 10 * 60 * 1000, at }
}
const ms = (v) => (v == null ? '—' : `${nf(v)} ms`)

const HEALTH_EVENTS = {
    down: { label: 'Panne', tone: 'bad' },
    up: { label: 'Rétabli', tone: '' },
    restart: { label: 'Redémarrage', tone: 'warn' },
    trunk_down: { label: 'Trunk vers les marques injoignable', tone: 'bad' },
    trunk_up: { label: 'Trunk vers les marques de nouveau joignable', tone: '' },
}
const healthEvents = computed(() => [...(tel.value?.health?.events ?? [])].sort((a, b) => (b.at ?? '').localeCompare(a.at ?? '')).slice(0, 10))
// ─── États de la page, pour les contrôles et les captures (ui:check, ui:shots) : développement seulement ─────────
// Rien n'est écrit (aucun changement de mode d'agent) : les états posent des valeurs locales sur les dernières données
// reçues, la relecture toutes les 5 s étant suspendue.
if (import.meta.env.DEV) {
    const sleep = (ms) => new Promise((r) => setTimeout(r, ms))
    const until = async (ok, ms = 60000) => { for (let t = 0; !ok(); t += 50) { if (t > ms) throw new Error('délai dépassé'); await sleep(50) } }
    const ready = async () => { await until(() => data.value && !loading.value); frozen = true }
    const withAgents = async () => { await ready(); await until(() => sup.value, 20000) }
    const ERR = 'HTTP 500'
    // Agent fictif (local, jamais enregistré) pour relire la fenêtre quand personne n'a encore travaillé aujourd'hui.
    // Chiffres cohérents entre eux : 64 décrochés listés (la liste ne contient que les décrochés), 3 manqués comptés à part ;
    // heure par heure = 64 appels ; périodes qui se suivent sans se chevaucher.
    // Heures : la journée type (08:58 → 17:55) ramenée avant l'heure qui contient l'heure de relecture moins 45 min (le CA
    // d'une heure est partiel pendant 45 min), quelle que soit l'heure : la nuit, elle est resserrée, jamais « partiel » partout
    const DAY_FROM = 8 * 60 + 58
    const DAY_TO = 17 * 60 + 55
    const p2 = (n) => String(n).padStart(2, '0')
    const hmsOf = (m) => { const x = Math.round(m * 60); return `${p2(Math.floor(x / 3600) % 24)}:${p2(Math.floor((x % 3600) / 60))}:${p2(x % 60)}` }
    function sampleClock() {
        const [ph, pm] = parisHm().split(':').map(Number)
        const nowMin = ph * 60 + pm
        // Fin de la journée type : avant l'heure qui contient maintenant − 45 min (aucune heure au CA partiel), une minute au moins
        const to = Math.min(DAY_TO, Math.max(Math.floor((nowMin - 45) / 60) * 60 - 1, 1))
        const from = Math.max(0, to - (DAY_TO - DAY_FROM))
        const k = (to - from) / (DAY_TO - DAY_FROM)
        return { at: (m) => from + (m - DAY_FROM) * k, k }
    }
    // Vrais noms de sources (base), avec leur couleur ; un appel sans source sur quatre
    const page = usePage()
    const realSources = (n) => Object.entries(page.props.colors?.source ?? {}).filter(([, c]) => c).map(([name]) => name).slice(0, n)
    const BRANDS = ['Assurance Maladie', 'Amazon', '', 'Colissimo', 'La Poste']
    function buildSample() {
        const { at, k } = sampleClock()
        const src = realSources(3)
        const SOURCES = [src[0] ?? '', src[1] ?? '', '', src[2] ?? '']
        const per = (a, b) => ({ from: hmsOf(at(a)), to: hmsOf(at(b)), sec: Math.round((at(b) - at(a)) * 60) })
        const calls = Array.from({ length: 64 }, (_, i) => {
            const t = at(9 * 60 + (i * (17 * 60 + 42 - 9 * 60)) / 63)
            return { id: i + 1, time: hmsOf(t), number: i % 9 === 3 ? '' : '0891244993', source: SOURCES[i % 4], outcome: ['transferred_brand', 'caller_hangup', 'transferred_brand', 'agent_hangup'][i % 4], brand: BRANDS[i % 5], agentSec: Math.round((120 + ((i * 37) % 200)) * Math.min(1, k)), totalSec: Math.round((300 + ((i * 53) % 500)) * Math.min(1, k)), audioQuality: i % 17 === 4 ? 2.8 : 4.1, revenue: Math.round((1843 / 64) * 100) / 100 }
        })
        const hours = [...new Set(calls.map((c) => `${c.time.slice(0, 2)}:00`))]
        const hourlyCalls = hours.map((h) => calls.filter((c) => c.time.startsWith(h.slice(0, 2))).length)
        const hourlyRevenue = hourlyCalls.map((n) => Math.round(n * (1843 / 64) * 100) / 100)
        const agent = {
            id: 'dedi014', name: 'Marie-Christine Lefebvre-Dupont', center: 'madagascar', centerName: 'Madagascar', online: true, state: { key: 'call', label: 'En appel' },
            calls: 64, missed: 3, transfers: 41, brandTransfers: 33, internalTransfers: 8, agentHangups: 5, callerHangups: 18, ahtSec: 207, avgTransferSec: 412,
            revenue: 1843, revenuePerCall: 28.8, margin: 1022, marginRatePct: 55.5, pauseSec: Math.round(1200 * k), lunchSec: Math.round(3600 * k), managerSec: 0, breaks: 2, longestBreakSec: Math.round(3600 * k),
            firstLoginAt: hmsOf(at(DAY_FROM)).slice(0, 5), lastCallAt: calls[63].time.slice(0, 5), lastBrand: 'Assurance Maladie', alertsBehaviour: 1, alertsTechnical: 2, audioQuality: 4.12, audioQualityCalls: 58, audioQualityBad: 2, netSipMs: 84, netHttpMs: 132,
            workPeriods: [per(DAY_FROM, 10 * 60 + 40), per(11 * 60, 12 * 60 + 30), { ...per(13 * 60 + 30, DAY_TO), to: null }],
            breakPeriods: [{ ...per(10 * 60 + 40, 11 * 60), type: 'pause' }, { ...per(12 * 60 + 30, 13 * 60 + 30), type: 'lunch' }],
            sampleHours: hours, hourlyCalls, hourlyRevenue,
        }
        return { agent, calls }
    }
    const SAMPLE = buildSample().agent
    // Tableaux Agents et Appels en cours remplis (local, rien n'est écrit) : quelques agents dans chaque état, quelques appels
    // à chaque étape, sur les deux plateformes
    const SIM_AGENTS = [
        ['dedi021', 'Lucas Martin', 'madagascar', 'in_call', 'voxnode', { since: 184 }],
        ['dedi022', 'Fanja Rakotomalala-Andrianarisoa', 'madagascar', 'in_call', 'selfhosted', { since: 47 }],
        ['prepose03', 'Sara Benali', 'maroc', 'in_call', 'selfhosted', { since: 612 }],
        ['dedi024', 'Hery Rasoanaivo', 'madagascar', 'available', 'voxnode', { since: 35 }],
        ['prepose05', 'Youssef El Amrani', 'maroc', 'available', 'selfhosted', { since: 8 }],
        ['dedi026', 'Nirina Rabe', 'madagascar', 'break', 'voxnode', { breakType: 'pause', since: 420 }],
        ['prepose07', 'Imane Ouazzani', 'maroc', 'break', 'selfhosted', { breakType: 'lunch', since: 1980 }],
        ['dedi028', 'Tiana Randria', 'madagascar', 'available', 'selfhosted', { unreachable: true }],
        ['prepose09', 'Karim Haddad', 'maroc', 'offline', null, {}],
    ].map(([id, name, center, presence, platform, o], i) => ({
        id, name, center, online: presence !== 'offline', presenceState: presence, inCall: presence === 'in_call', breakType: o.breakType ?? null,
        breakSinceSec: o.breakType ? o.since : null, presenceSinceSec: presence === 'available' ? o.since ?? null : null, currentCall: presence === 'in_call' ? { sinceSec: o.since } : null,
        sipRegistered: !o.unreachable, platform, platformMode: i === 2 ? 'selfhosted' : 'auto',
        calls: [38, 41, 27, 33, 19, 36, 22, 0, 12][i], missed: [1, 0, 2, 0, 1, 3, 0, 0, 1][i], ahtSec: [204, 187, 251, 199, 230, 176, 215, null, 240][i],
        productionSec: [19800, 21000, 16200, 18600, 12600, 20400, 14400, 900, 7200][i], pauseSec: [1200, 900, 600, 1500, 300, 1800, 600, 0, 0][i], lunchSec: [3600, 3600, 0, 3600, 0, 3600, 1980, 0, 0][i], managerSec: 0,
        revenue: [1094, 1180, 777, 950, 547, 1036, 633, 0, 345][i], margin: [612, 660, 435, 532, 306, 580, 354, 0, 193][i],
        alertsBehaviour: [0, 1, 0, 0, 2, 0, 0, 0, 0][i], alertsTechnical: [1, 0, 0, 3, 0, 0, 1, 2, 0][i],
        audioQuality: [4.1, 4.2, 3.4, 4.0, 4.1, 4.2, 3.9, null, 4.0][i], netSipMs: [84, 62, 140, 720, 55, 90, 70, null, null][i],
    })).map((a) => ({ ...a, totalAgentSec: (a.ahtSec ?? 0) * a.calls, audioQualityCalls: a.audioQuality ? a.calls - 2 : 0 }))
    const simCalls = () => {
        const t = Math.round(Date.now() / 1000)
        const ch = (id, context, app, caller, exten, dur) => ({ linkedid: id, uniqueid: id, channel: `PJSIP/trunk-${id}`, context, app, state: 'Up', caller, exten, duration: dur })
        return {
            ours: [
                ch('s1', 'from-providers', 'Queue', '0612345678', '0891244993', '00:01:42'),
                ch('s2', 'from-providers', 'Playback', '0698765432', '0891244993', '00:00:09'),
                ch('s3', 'from-providers', 'MusicOnHold', '0755512345', '0891244993', '00:00:31'),
                ch('s4', 'transfer', 'Dial', '0144556677', '0891244993', '00:06:12'),
            ],
            theirs: [
                { id: 'v1', caller: '0611223344', called: '0891244993', stage: 'queue', agent: null, started_at: t - 95, queue_since: t - 62 },
                { id: 'v2', caller: '0633445566', called: '0891244993', stage: 'agent', agent: 'dedi021', started_at: t - 260 },
                { id: 'v3', caller: '0655667788', called: '0891244993', stage: 'welcome', agent: null, started_at: t - 6 },
                { id: 'v4', caller: '0677889900', called: '0891244993', stage: 'brand', agent: null, started_at: t - 431 },
            ],
        }
    }
    const dialogAgentOrSample = () => agentRows.value[0] ?? agents.value[0] ?? SAMPLE
    const agentFilterState = (k) => async () => { await withAgents(); agentFilter.value = k }
    const callFilterState = (k) => async () => { await ready(); callFilter.value = k }
    const tabState = (t) => async () => { await ready(); tab.value = t; if (t === 'network') await until(() => network.value && !networkLoading.value, 20000) }
    const STATES = {
        chargement: async () => { await ready(); loading.value = true },
        erreur: async () => { await ready(); error.value = ERR },
        'donnees-figees': async () => { await ready(); loadedAt.value = Date.now() - 45000 },
        'non-configure': async () => { await ready(); data.value = { ...data.value, configured: false } },
        'erreur-telephonie': async () => { await ready(); telephony.value = { configured: true, ok: false, error: ERR } },
        'erreur-agents': async () => { await ready(); liveError.value = ERR; live.value = null; liveAt.value = null },
        'erreur-appels': async () => { await ready(); data.value = { ...data.value, calls: { ok: false, error: ERR }, voxnode: { ok: false, error: ERR } }; endedCalls.value = [] },
        'erreur-pauses': async () => { await ready(); breakAdvice.value = { ok: false, error: ERR } },
        'agents-en-appel': agentFilterState('call'),
        'agents-libres': agentFilterState('free'),
        'agents-en-pause': agentFilterState('break'),
        'agents-non-joignables': agentFilterState('unreachable'),
        'agents-hors-ligne': agentFilterState('offline'),
        'agents-recherche-vide': async () => { await withAgents(); agentSearch.value = 'aucun-agent-de-ce-nom' },
        'agents-tri-marge': async () => { await withAgents(); Object.assign(agentSort, { key: 'margin', dir: 1 }) },
        'appels-attente': callFilterState('queue'),
        'appels-accueil': callFilterState('intro'),
        'appels-agent': callFilterState('agent'),
        'appels-transfert': callFilterState('transfer'),
        'mode-des-agents': tabState('modes'),
        'mode-enregistre': async () => { await tabState('modes')(); const a = allTelAgents.value[0]; pinMessage.value = { ok: true, text: `${a?.username ?? 'dedi001'} est maintenant en mode « Automatique »` } },
        'mode-erreur': async () => { await tabState('modes')(); pinMessage.value = { ok: false, text: ERR } },
        'reseau-des-agents': tabState('network'),
        'reseau-30-jours': async () => { await tabState('network')(); networkHours.value = 720; await sleep(100); await until(() => !networkLoading.value, 30000) },
        pannes: tabState('outages'),
        'fenetre-agent-fictif': async () => {
            await withAgents()
            const { agent, calls } = buildSample()
            Object.assign(SAMPLE, agent)
            Object.assign(agentDialog, { open: true, agent: SAMPLE, calls, error: null })
        },
        'agents-simules': async () => { await withAgents(); live.value = { ...live.value, agents: SIM_AGENTS }; agentFilter.value = 'online' },
        'appels-simules': async () => {
            await ready()
            const c = simCalls()
            data.value = { ...data.value, calls: { ok: true, data: { calls: c.ours } }, voxnode: { ok: true, calls: c.theirs } }
            await nextTick()
            endedCalls.value = []
        },
        'fenetre-chargement': async () => { await withAgents(); Object.assign(agentDialog, { open: true, agent: dialogAgentOrSample(), calls: null, error: null }) },
        'fenetre-erreur': async () => { await withAgents(); Object.assign(agentDialog, { open: true, agent: dialogAgentOrSample(), calls: null, error: ERR }) },
    }
    onMounted(() => {
        window.__uiStates = Object.keys(STATES)
        window.__uiSetState = async (name) => { await STATES[name](); await nextTick() }
    })
    onBeforeUnmount(() => {
        frozen = false
        delete window.__uiStates
        delete window.__uiSetState
    })
}
</script>

<template>
    <Head title="Live" />
    <AppLayout>
        <div class="ui-page">
            <!-- ═══ En-tête ═══ -->
            <div class="ui-head">
                <h1 class="ui-h1">Live</h1>
                <span v-if="service || hoursNow" class="svc" :class="service?.openNow === false && 'closed'">
                    <i class="dot" />{{ service ? (service.openNow ? 'Service ouvert' : 'Service fermé') : hoursNow.text }}<template v-if="service?.openToday"> · {{ service.opensAt }} – {{ service.closesAt }}</template>
                </span>
                <div class="ui-head-aside">
                    <!-- Heure d'actualisation du kit (.ui-fresh) : rien avant une première lecture réussie ni pendant un chargement (D12) ;
                         en erreur, l'heure des chiffres affichés, en rouge (N14, comme Service, Appels et Alertes agents) -->
                    <span v-if="freshness && !loading && configured" class="ui-fresh" :class="(error || freshness.problem) && 'err'">{{ error ? `Non actualisé depuis ${hourMinute(loadedAt)}` : freshness.text }}</span>
                    <Link href="/sip-server/settings" class="ui-btn"><Settings :size="14" :stroke-width="2" />Configuration</Link>
                </div>
            </div>

            <!-- Même message que le Dashboard et Qualité, avec « Réessayer » ; l'heure des derniers chiffres valides ; le code en infobulle -->
            <div v-if="error" class="top-msg" :title="`Erreur : ${error}`"><Notice tone="error" :closable="false" :text="loadError(loadedAt)" action="Réessayer" :busy="retrying" @act="retry" /></div>
            <!-- Une phrase pour le pilote ; la consigne technique en infobulle (D13) -->
            <div v-if="!configured" class="top-msg" title="À faire par le développeur : renseigner SIP_API_URL et SIP_API_TOKEN dans le .env, puis lancer php artisan config:cache."><Notice tone="error" :closable="false" text="Live n'est pas relié à notre serveur. Prévenir l'administrateur." /></div>

            <template v-else>
                <!-- ═══ État des plateformes et alertes ═══ -->
                <div class="ui-block">
                    <!-- Grille de 4 cases par rangée (2 au téléphone) : les rangées sont pleines, pas de case seule sur une rangée vide
                         (D14, N9) ; filets entre les cases seulement. Chargement : les mêmes cases, en squelette (D12) -->
                    <div class="ui-card strip" :class="!loading && statusItems.some((i) => i.problem) && 'bad'">
                        <template v-if="loading"><div v-for="n in 8" :key="n" class="si"><span class="ui-sk sk-l" /><span class="ui-sk sk-v" /></div></template>
                        <component :is="it.href ? Link : 'div'" v-for="it in loading ? [] : statusItems" :key="it.label" :href="it.href" class="si" :class="it.href && 'link'" :title="it.title">
                            <span class="si-l">{{ it.label }}</span>
                            <!-- Rechargement en échec : pastilles neutres, rien ne dit « à jour » (D24) -->
                            <span class="si-v" :class="[it.problem ? 'ui-neg' : it.ok ? 'ok' : '', error && 'stale']"><i v-if="it.ok || it.problem" class="dot" /><template v-if="it.ents?.length"><template v-for="(n, j) in it.ents" :key="n">{{ j ? ', ' : '' }}<EntityName kind="provider" :name="n" /></template></template><template v-else>{{ it.value }}</template></span>
                        </component>
                    </div>
                    <Notice v-for="t in alerts" :key="t" tone="error" :closable="false" :text="t"><template #icon><AlertTriangle :size="15" :stroke-width="2" /></template></Notice>
                    <p v-if="hoursProblem?.level === 'pending'" class="ui-note">{{ hoursProblem.text }}</p>
                </div>

                <!-- ═══ En ce moment ═══ -->
                <section class="ui-block">
                    <div class="ui-sec"><h2 class="ui-h2">En ce moment</h2></div>
                    <div class="now">
                        <div v-for="sec in [{ t: 'Appels', rows: nowCalls.rows, note: nowCalls.note }, { t: 'Agents', rows: nowAgents }]" :key="sec.t" class="ui-card">
                            <!-- Téléphone : le tableau défile, avec le fondu du kit tant que Total est hors de l'écran -->
                            <ScrollBox>
                            <table class="ui-table dense now-t">
                                <colgroup><col class="c-l" /><col /><col /><col /></colgroup>
                                <thead><tr><th class="l">{{ sec.t }}</th><th><i class="ui-pf ours" />Notre serveur</th><th><i class="ui-pf theirs" />Voxnode</th><th>Total</th></tr></thead>
                                <tbody>
                                    <tr v-for="r in sec.rows" :key="r.label" class="r-plain" :class="r.strong && 'r-total'" :title="r.title">
                                        <td class="l"><span class="lbl">{{ r.label }}</span><span v-if="r.note" class="sub">{{ r.note }}</span></td>
                                        <!-- Squelette à la hauteur d'une ligne de texte : la rangée garde sa hauteur chargée (D12) -->
                                        <template v-if="loading"><td v-for="i in 3" :key="i"><span class="ui-sk sk-in" /></td></template>
                                        <template v-else>
                                            <td :class="z(r.ours)"><span class="v" :class="r.oursProblem && 'ui-neg'">{{ r.ours ?? '—' }}</span></td>
                                            <td :class="z(r.theirs)"><span class="v" :class="r.theirsProblem && 'ui-neg'">{{ r.theirs ?? '—' }}</span></td>
                                            <td :class="z(r.total)"><span class="v" :class="r.totalProblem && 'ui-neg'">{{ r.total ?? '—' }}</span></td>
                                        </template>
                                    </tr>
                                </tbody>
                            </table>
                            </ScrollBox>
                            <p v-if="sec.note" class="ui-note card-note">{{ sec.note }}</p>
                        </div>
                    </div>

                </section>

                <!-- ═══ Pauses ═══ (titre de bloc comme les autres ; le verdict en sous-titre, en couleur seulement s'il conseille) -->
                <section v-if="breakAdvice" class="ui-block">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Pauses</h2>
                        <template v-if="pauses">
                            <span v-if="['ok', 'tight', 'busy'].includes(pauses.verdict)" class="verdict" :class="`v-${pauses.verdict}`" :title="pauses.basis"><i class="dot" />{{ pauses.message || '—' }}</span>
                            <span v-else-if="pauses.message" class="ui-sec-sub">{{ pauses.message }}</span>
                        </template>
                    </div>
                    <div v-if="!pauses" :title="`Erreur : ${breakAdvice.error}`"><Notice tone="error" :closable="false" text="Impossible de lire le conseil de pause." action="Réessayer" @act="loadBreakAdvice" /></div>
                    <!-- Une carte : faits à gauche, agents en pause à droite derrière un filet (pas de cadre dans le cadre) -->
                    <div v-if="pauses" class="ui-card pauses">
                        <div class="p-body" :class="pauses.live && pauses.breaks.length && 'two'">
                            <div class="p-left">
                                <dl v-if="pauses.live" class="ui-facts stack" style="--facts-lw: 150px">
                                    <div><dt>En pause</dt><dd :class="pauses.breaksLine == null && 'nil'">{{ pauses.breaksLine ?? '—' }}</dd></div>
                                    <div><dt>Pauses demandées</dt><dd :class="!pauses.requested.length && 'nil'"><template v-if="pauses.requested.length">{{ pauses.requested.join(', ') }} <span class="ui-muted">· commenceront à la fin de leur appel</span></template><template v-else>—</template></dd></div>
                                </dl>
                                <template v-if="pauses.usual">
                                    <p v-if="pauses.usual.closedToday" class="ui-note">Fermé aujourd'hui</p>
                                    <div v-else class="usual">
                                        <!-- Chaque plage d'un seul tenant (jamais « 14:00– » / « 16:00 » sur deux lignes) -->
                                        <dl class="ui-facts stack" style="--facts-lw: 150px">
                                            <div v-for="u in pauses.usualFacts" :key="u[0]"><dt>{{ u[0] }}</dt><dd :class="!u[1].length && 'nil'"><template v-if="u[1].length"><template v-for="(r, i) in u[1]" :key="r">{{ i ? ', ' : '' }}<span class="nw">{{ r }}</span></template></template><template v-else>—</template></dd></div>
                                        </dl>
                                        <div v-if="pauses.slots.length" class="bars">
                                            <div v-for="sl in pauses.slots" :key="sl.slot" class="bar" :title="`${sl.slot}–${sl.end} · ${nf(sl.share, 1)} % des appels de la journée · ${SLOT_LEVELS[sl.level] ?? sl.level}${sl.current ? ' · en cours' : ''}`">
                                                <i :class="[`lv-${sl.level}`, sl.current && 'cur']" :style="{ height: `${sl.h}%` }" />
                                            </div>
                                        </div>
                                        <!-- data-ui-ok : chaque heure repère déborde volontairement sur les demi-heures voisines, laissées vides -->
                                        <div v-if="pauses.slots.length" data-ui-ok class="ticks"><span v-for="sl in pauses.slots" :key="sl.slot">{{ sl.tick ? sl.slot : '' }}</span></div>
                                        <div class="u-foot"><span class="ui-note">{{ pauses.basedOn }}</span><span class="u-leg"><span v-for="(l, k) in SLOT_LEVELS" :key="k"><i :class="`lv-${k}`" />{{ l }}</span></span></div>
                                    </div>
                                </template>
                            </div>
                            <div v-if="pauses.live && pauses.breaks.length" class="p-right">
                            <table class="ui-table dense inner">
                                <thead><tr><th class="l">Agent en pause</th><th class="l">Type</th><th>Depuis</th></tr></thead>
                                <tbody>
                                    <tr v-for="b in pauses.breaks" :key="b.id" class="r-plain">
                                        <td class="l">{{ b.id }}<span v-if="b.name" class="ui-muted">{{ ` ${b.name}` }}</span></td>
                                        <td class="l ui-muted">{{ b.type }}</td>
                                        <td>{{ b.since }}</td>
                                    </tr>
                                </tbody>
                            </table>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- ═══ Agents ═══ -->
                <section class="ui-block">
                    <div class="ui-sec sec-wrap">
                        <h2 class="ui-h2">Agents</h2>
                        <span class="ui-sec-sub nw">{{ agentsFallback ? `chiffres du jour indisponibles : état lu sur ${telAgents ? 'la téléphonie' : 'notre serveur'}` : 'clic : sa journée et ses appels' }}</span>
                        <div class="ui-sec-tools">
                            <div class="ui-seg" role="group" aria-label="État des agents">
                                <button v-for="x in AGENT_FILTERS" :key="x.key" type="button" :class="agentFilter === x.key && 'on'" @click="agentFilter = x.key">{{ x.label }}<span class="n">{{ agentCounts[x.key] }}</span></button>
                            </div>
                            <SearchField v-model="agentSearch" placeholder="Agent, nom ou centre" label="Rechercher un agent" width="160px" />
                        </div>
                    </div>
                    <div class="ui-card" :data-shot="agentRows.length ? 'agent' : undefined" data-shot-click="tbody tr.r-link >> nth=0">
                        <table class="ui-table dense agents-t">
                            <thead>
                                <tr>
                                    <th class="l sortable" :class="agentSort.key === 'id' && 'sorted'" @click="sortBy('id')">Agent<ChevronDown v-if="agentSort.key === 'id'" :size="12" :stroke-width="2.4" class="sort-i" :class="sortUp('id') && 'up'" /></th>
                                    <th class="l">État</th>
                                    <th class="l">Plateforme</th>
                                    <th v-for="c in AGENT_COLS" :key="c.k" class="sortable" :class="[c.gs && 'gs', agentSort.key === c.k && 'sorted']" :title="c.tip" @click="sortBy(c.k)">{{ c.label }}<ChevronDown v-if="agentSort.key === c.k" :size="12" :stroke-width="2.4" class="sort-i" :class="sortUp(c.k) && 'up'" /></th>
                                </tr>
                            </thead>
                            <tbody v-if="!sup && !liveStale && !agentsFallback"><tr v-for="n in 8" :key="n"><td :colspan="AGENT_COLS.length + 3"><div class="ui-sk" /></td></tr></tbody>
                            <tbody v-else-if="!agentRows.length"><tr><td :colspan="AGENT_COLS.length + 3" class="l empty">{{ !sup && !agentsFallback ? 'Chiffres des agents indisponibles.' : 'Aucun agent.' }}</td></tr></tbody>
                            <tbody v-else>
                                <!-- « Total » pour une somme (conventions) ; le nombre d'agents est dans la bascule et l'infobulle -->
                                <tr v-if="!agentsFallback" class="r-total" :title="`Somme des ${plural(agentRows.length, 'agent')} de la liste (hors ligne exclus en dehors de « Hors ligne »)`">
                                    <td class="l"><span class="lbl">Total</span></td>
                                    <td class="l" />
                                    <td class="l" />
                                    <!-- Réseau : pas de moyenne de temps de réponse sur la liste, « — » (NIL) comme toute case sans valeur (D16) -->
                                    <td v-for="c in AGENT_COLS" :key="c.k" :class="[c.gs && 'gs', c.strong && 'strong', z(c.f(agentTotals[c.k]))]"><span class="v">{{ c.f(agentTotals[c.k]) }}</span></td>
                                </tr>
                                <tr v-for="a in agentRows" :key="a.id" :class="agentsFallback ? 'r-plain' : 'r-link'" @click="!agentsFallback && openAgent(a)">
                                    <td class="l" :title="[otherName(a.id, a.name), a.centerName].filter(Boolean).join(' · ')"><span class="lbl">{{ a.id }}</span></td>
                                    <td class="l"><span class="st" :class="`t-${a.state.tone}`">{{ a.state.label }}</span><span v-if="a.state.since != null" class="since">{{ a.state.key === 'break' ? span(a.state.since) : clock(a.state.since) }}</span><span v-if="a.breakRequested" class="tag-s">pause demandée</span></td>
                                    <td class="l">
                                        <span class="pfl"><i class="ui-pf" :class="a.platform === 'voxnode' ? 'theirs' : a.platform ? 'ours' : 'none'" />{{ a.platformLabel }}</span>
                                        <!-- Changement en cours : l'icône seule, la destination (l'autre plateforme) en infobulle : avec le nom, le tableau
                                             de 13 colonnes dépassait la carte (1 200 px pour 1 176 à 1 440) -->
                                        <span v-if="a.moving" class="mv-line" :title="`En train de passer sur ${a.moving === 'Notre serveur' ? 'notre serveur' : a.moving}`"><ArrowRightLeft :size="12" :stroke-width="2" class="mv-i" /></span>
                                        <span v-if="a.forced" class="tag-s" :title="`Toujours sur ${a.forced}, même en cas de panne`">forcé</span>
                                        <span v-if="a.platformSwitchFailed" class="tag-s bad" title="Le dernier changement de plateforme a échoué">changement raté</span>
                                    </td>
                                    <td v-for="c in AGENT_COLS" :key="c.k" :class="[c.gs && 'gs', c.strong && 'strong', z(agentVal(c, a))]">
                                        <span class="v" :class="(c.k === 'netSipMs' && a.netSipMs > 600) || (c.k === 'audioQuality' && a.audioQuality && a.audioQuality < 3.6) ? 'ui-neg' : ''">{{ agentVal(c, a) }}</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- ═══ Appels en cours ═══ -->
                <section class="ui-block">
                    <div class="ui-sec sec-wrap">
                        <h2 class="ui-h2">Appels en cours</h2>
                        <span class="ui-sec-sub">les appels terminés restent 2 min, grisés</span>
                        <div class="ui-sec-tools">
                            <div class="ui-seg" role="group" aria-label="Étape des appels">
                                <button v-for="x in callFilters" :key="x.key" type="button" :class="callFilter === x.key && 'on'" :title="x.title" @click="callFilter = x.key">{{ x.label }}<span class="n">{{ x.n }}</span></button>
                            </div>
                        </div>
                    </div>
                    <div class="ui-card">
                        <table class="ui-table dense">
                            <thead><tr><th class="l">Étape</th><th class="l">Plateforme</th><th class="l">Client</th><th class="l">Numéro appelé</th><th class="l">Agent</th><th>Durée</th><th>Attente réelle</th></tr></thead>
                            <tbody v-if="loading"><tr v-for="n in 6" :key="n"><td colspan="7"><div class="ui-sk" /></td></tr></tbody>
                            <tbody v-else-if="!tableCalls.length"><tr><td colspan="7" class="l empty">{{ data?.calls?.ok === false ? `Impossible de lire les appels de notre serveur. Erreur : ${data.calls.error}` : 'Aucun appel en cours.' }}</td></tr></tbody>
                            <tbody v-else>
                                <tr v-for="c in callsAll ? tableCalls : tableCalls.slice(0, CALLS_SHOWN)" :key="c.id" class="r-plain" :class="c.status.key === 'ended' && 'ended'">
                                    <td class="l">
                                        <span v-if="c.status.key === 'ended'" class="ui-muted">Terminé · {{ c.lastStatus.label }}</span>
                                        <template v-else><span :class="c.status.key === 'queue' && 'strongv'">{{ c.status.label }}</span><span v-if="c.status.detail" class="ui-muted">{{ ` · ${c.status.detail}` }}</span></template>
                                    </td>
                                    <td class="l"><span class="pfl"><i class="ui-pf" :class="c.platform === 'selfhosted' ? 'ours' : 'theirs'" />{{ PLATFORMS[c.platform] }}</span></td>
                                    <td class="l" :class="!c.caller && 'zero'">{{ phone(c.caller) }}</td>
                                    <td class="l ui-muted" :class="!c.exten && 'zero'">{{ phone(c.exten) }}</td>
                                    <td class="l" :class="!c.agent && 'zero'">{{ c.agent || '—' }}</td>
                                    <td :class="z(clock(c.seconds))">{{ clock(c.seconds) }}</td>
                                    <td :class="c.queueSeconds == null && 'zero'">{{ clock(c.queueSeconds) }}</td>
                                </tr>
                            </tbody>
                        </table>
                        <!-- Les autres appels sur demande : la liste ne défile pas dans sa carte et aucune rangée n'est coupée -->
                        <div v-if="!loading && tableCalls.length > CALLS_SHOWN" class="calls-more">
                            <button type="button" class="ui-more" @click="callsAll = !callsAll">{{ callsAll ? 'Afficher les 15 premiers' : `Afficher les ${plural(tableCalls.length - CALLS_SHOWN, 'autre appel', 'autres appels')}` }}</button>
                        </div>
                    </div>
                </section>

                <!-- ═══ Aujourd'hui ═══ -->
                <section v-if="sup" class="ui-block">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Aujourd'hui</h2>
                        <span v-if="yesterday" class="ui-sec-sub">hier à la même heure : {{ plural(yesterday.calls, 'appel') }}, {{ eurS(yesterday.revenue) }} de CA</span>
                    </div>
                    <div class="ui-card"><ModelTable :t="dayTable" /></div>
                    <div class="ui-card"><ModelTable :t="centerTable" /></div>
                </section>

                <!-- ═══ Plateformes ═══ -->
                <section id="modes" class="ui-block">
                    <!-- Bascules dans les outils du titre, comme Agents et Appels en cours ; compteur : un nombre seul, ce qu'il compte en infobulle -->
                    <div class="ui-sec sec-wrap">
                        <h2 class="ui-h2">Plateformes</h2>
                        <div class="ui-sec-tools">
                            <div class="ui-seg tabs" role="tablist" aria-label="Plateformes">
                                <button v-for="t in TABS" :key="t.key" type="button" role="tab" :aria-selected="tab === t.key" :class="tab === t.key && 'on'" :title="t.title" @click="tab = t.key">{{ t.label }}<span v-if="t.n" class="n" :class="t.bad && 'bad'">{{ t.n }}</span></button>
                            </div>
                        </div>
                    </div>

                    <!-- Régulateur -->
                    <!-- Faits de la dernière décision (datés, la raison en gris sur deux lignes au plus), puis les déplacements sur toute la
                         largeur : la raison se lit, les deux cartes ne finissent plus à deux hauteurs (D10, D11, O11) -->
                    <div v-if="tab === 'regulator'" class="reg">
                        <div class="ui-card pad">
                            <!-- Zéro et « — » en gris (.nil) ; attente au format des durées de Live (« 1:12 », « — » si personne n'attend) -->
                            <dl class="ui-facts" style="--facts-lw: 220px">
                                <div v-for="r in regFacts" :key="r[0]" :title="r[2]"><dt>{{ r[0] }}</dt><dd :class="nilFact(r[1]) && 'nil'">{{ r[1] }}</dd></div>
                                <div :title="agree(lastRun?.reason) || undefined"><dt>Raison</dt><dd class="reg-reason" :class="!lastRun?.reason && 'nil'"><span class="cut2" data-ui-ok>{{ agree(lastRun?.reason) || '—' }}</span></dd></div>
                            </dl>
                        </div>
                        <div class="ui-card">
                            <table class="ui-table dense">
                                <thead><tr><th class="l" title="Derniers déplacements d'agents par le régulateur ; la date seulement avant aujourd'hui">Heure</th><th class="l">Raison</th><th class="l">Agents</th></tr></thead>
                                <tbody>
                                    <tr v-if="!regulatorEvents.length"><td colspan="3" class="l empty">Aucun déplacement récent.</td></tr>
                                    <tr v-for="(e, i) in regulatorEvents" :key="i" class="r-plain">
                                        <td class="l ui-muted">{{ eventAt(e.at) }}</td>
                                        <td class="l c-why" :title="regReason(e)"><div class="cut" data-ui-ok>{{ regReason(e) }}</div></td>
                                        <!-- La liste entière en infobulle : la case peut couper -->
                                        <td class="l ui-muted c-who" :title="movedText(e)"><div class="cut" data-ui-ok>{{ movedText(e) }}</div></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Mode des agents -->
                    <div v-if="tab === 'modes'" class="ui-card">
                        <div class="card-tools">
                            <SearchField v-model="modeSearch" placeholder="Agent, nom ou centre" label="Rechercher un agent" width="180px" />
                            <span class="ui-note">Automatique : le régulateur envoie l'agent là où sont les clients, et le déplace en cas de panne. Forcé : l'agent reste sur la même plateforme, même en cas de panne.</span>
                            <span v-if="pinMessage" :class="pinMessage.ok ? '' : 'ui-neg'">{{ pinMessage.text }}</span>
                        </div>
                        <table class="ui-table dense mid">
                            <thead><tr><th class="l">Agent</th><th class="l">Centre</th><th class="l">En ligne</th><th class="l">Plateforme actuelle</th><th class="l">Mode</th></tr></thead>
                            <tbody>
                                <tr v-if="!allTelAgents.length"><td colspan="5" class="l empty">Aucun agent.</td></tr>
                                <tr v-for="a in allTelAgents" :key="a.id" class="r-plain">
                                    <td class="l"><span class="lbl">{{ a.username }}</span><span v-if="otherName(a.username, a.name)" class="ui-muted">{{ ` ${otherName(a.username, a.name)}` }}</span></td>
                                    <td class="l ui-muted" :class="!a.callcenter && 'zero'">{{ a.callcenter || '—' }}</td>
                                    <td class="l" :class="!a.online && 'ui-muted'">{{ a.online ? 'En ligne' : 'Hors ligne' }}</td>
                                    <td class="l" :class="!PLATFORMS[a.current_platform] && 'zero'">
                                        {{ PLATFORMS[a.current_platform] ?? '—' }}
                                        <span v-if="a.current_platform && a.wanted_platform && a.current_platform !== a.wanted_platform" class="mv">→ {{ PLATFORMS[a.wanted_platform] }}</span>
                                        <span v-if="a.switch_failed" class="sub ui-neg">changement de plateforme raté le {{ formatDateTime(a.switch_failed_at) }}</span>
                                    </td>
                                    <td class="l">
                                        <select :value="a.pin ?? ''" class="ui-input sel" :disabled="pinBusy" @change="setPin(a, $event.target.value)">
                                            <option v-for="o in PIN_OPTIONS" :key="o.value" :value="o.value">{{ o.label }}</option>
                                        </select>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Réseau des agents -->
                    <div v-if="tab === 'network'" class="ui-card" :class="networkLoading && 'ui-dim'">
                        <div class="card-tools">
                            <div class="ui-seg" role="group" aria-label="Période">
                                <button v-for="(label, h) in { 24: '24 h', 168: '7 jours', 720: '30 jours' }" :key="h" type="button" :class="networkHours === Number(h) && 'on'" @click="networkHours = Number(h)">{{ label }}</button>
                            </div>
                            <span class="ui-note">À surveiller : réponse du serveur au-delà de 600 ms en moyenne, 3 messages sans réponse ou plus, ou 2 coupures ou plus.</span>
                        </div>
                        <table class="ui-table dense">
                            <thead>
                                <tr>
                                    <th class="l">Agent</th><th class="l">Plateforme</th><th class="l" title="Dernière mesure envoyée par le téléphone de l'agent">En direct</th>
                                    <th class="gs" title="Temps que met le serveur à répondre au téléphone de l'agent, identification comprise">Réponse serveur moy.</th><th>Max</th>
                                    <th title="Messages de contrôle envoyés au serveur et restés sans réponse">Sans réponse</th><th title="Fois où le téléphone de l'agent a perdu sa connexion au serveur">Coupures</th>
                                    <th title="Temps de réponse du site, mesuré depuis l'ordinateur de l'agent">Délai vers le site</th><th class="l gs">État</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-if="network && !networkRows.length"><td colspan="9" class="l empty">Aucune mesure sur la période.</td></tr>
                                <tr v-for="r in networkRows" :key="`${r.agent_id}-${r.platform}`" class="r-plain">
                                    <td class="l"><span class="lbl">{{ r.username || `#${r.agent_id}` }}</span><span v-if="otherName(r.username, r.name)" class="ui-muted">{{ ` ${otherName(r.username, r.name)}` }}</span></td>
                                    <td class="l ui-muted">{{ PLATFORMS[r.platform] }}</td>
                                    <td class="l" :class="liveNet(r.live).text === '—' ? 'zero' : liveNet(r.live).old ? 'ui-muted' : r.live?.net_sip_ms > 600 ? 'ui-neg' : ''">{{ liveNet(r.live).text }}</td>
                                    <td class="gs" :class="[r.sip_avg > 600 && 'ui-neg strongv', z(ms(r.sip_avg))]">{{ ms(r.sip_avg) }}</td>
                                    <td class="ui-muted" :class="z(ms(r.sip_max))">{{ ms(r.sip_max) }}</td>
                                    <td :class="r.sip_lost >= 3 ? 'ui-neg strongv' : z(r.sip_lost)">{{ r.sip_lost }}</td>
                                    <td :class="r.disconnects >= 2 ? 'ui-neg strongv' : z(r.disconnects)">{{ r.disconnects }}</td>
                                    <td class="ui-muted" :class="z(ms(r.http_avg))">{{ ms(r.http_avg) }}</td>
                                    <td class="l gs" :class="r.flagged ? 'ui-neg strongv' : 'ui-muted'">{{ r.flagged ? 'À surveiller' : 'Bon' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pannes et redémarrages -->
                    <div v-if="tab === 'outages'" class="ui-card">
                        <table class="ui-table dense">
                            <thead><tr><th class="l">Date</th><th class="l">Événement</th><th class="l">Raison</th></tr></thead>
                            <tbody>
                                <tr v-if="!healthEvents.length"><td colspan="3" class="l empty">Aucune panne ni redémarrage connus.</td></tr>
                                <tr v-for="(e, i) in healthEvents" :key="i" class="r-plain">
                                    <td class="l ui-muted">{{ formatDateTime(e.at) }}</td>
                                    <td class="l" :class="HEALTH_EVENTS[e.state]?.tone === 'bad' ? 'ui-neg' : HEALTH_EVENTS[e.state]?.tone === 'warn' ? 'warn' : ''">{{ HEALTH_EVENTS[e.state]?.label ?? e.state }}</td>
                                    <td class="l ui-muted c-why" :class="!e.reason && 'zero'" :title="e.reason || undefined"><div class="cut" data-ui-ok>{{ e.reason || '—' }}</div></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>
        </div>

        <!-- ═══ Journée d'un agent ═══ -->
        <DetailDialog v-model:open="agentDialog.open" :title="dialogAgent ? [dialogAgent.id, otherName(dialogAgent.id, dialogAgent.name)].filter(Boolean).join(' · ') : ''" :sub="dialogAgent ? [dialogAgent.centerName, dialogAgent.state?.label, 'journée d\'aujourd\'hui'].filter(Boolean).join(' · ') : ''" link>
            <div v-if="dialogAgent" class="dlg">
                <!-- Chaque morceau nul en gris (.nil), une ligne toute nulle en un mot -->
                <dl class="ui-facts" style="--facts-lw: 150px">
                    <div v-for="f in agentFacts" :key="f[0]"><dt>{{ f[0] }}</dt><dd :class="f[1].every((x) => x.nil) && 'nil'"><span v-for="(x, i) in f[1]" :key="i" :class="x.nil && f[1].some((y) => !y.nil) && 'nil'">{{ x.t }}</span></dd></div>
                </dl>
                <!-- Sections au gabarit des fenêtres (ui-dlg-h4) : même écart au-dessus et sous chaque titre (P2) -->
                <div class="dlg-grid">
                    <div>
                        <h4 class="ui-dlg-h4">Travail et pauses</h4>
                        <!-- Trois sections, un seul cadre : celui des tableaux de fenêtre du kit (.ui-tbox, D15) -->
                        <div class="ui-tbox">
                        <table class="ui-table dense">
                            <thead><tr><th class="l">De</th><th class="l">À</th><th class="l">Activité</th><th>Durée</th></tr></thead>
                            <tbody>
                                <tr v-if="!agentPeriods.length"><td colspan="4" class="l empty">Aucune période.</td></tr>
                                <tr v-for="(p, i) in agentPeriods" :key="i" class="r-plain">
                                    <td class="l ui-muted">{{ p.fromText }}</td>
                                    <td class="l ui-muted">{{ p.toText }}</td>
                                    <td class="l" :class="!p.work && 'ui-muted'">{{ p.label }}</td>
                                    <td :class="z(hm(p.min * 60))">{{ hm(p.min * 60) }}</td>
                                </tr>
                            </tbody>
                        </table>
                        </div>
                    </div>
                    <div>
                        <h4 class="ui-dlg-h4">Heure par heure</h4>
                        <!-- Rangées d'une ligne, comme Travail et pauses à côté : « partiel » écrit avant le montant, en gris -->
                        <div class="ui-tbox">
                        <table class="ui-table dense">
                            <thead><tr><th class="l">Heure</th><th>Appels</th><th :title="agentHourTable.cols[1].tip">CA</th></tr></thead>
                            <tbody>
                                <tr v-if="!agentHourTable.rows.length"><td colspan="3" class="l empty">Aucun appel.</td></tr>
                                <tr v-for="r in agentHourTable.rows" :key="r.key" :class="r.cls ?? 'r-plain'">
                                    <td class="l" :class="r.lcls"><span v-if="r.strong" class="lbl">{{ r.label }}</span><template v-else>{{ r.label }}</template></td>
                                    <td v-for="(c, i) in r.cells" :key="i" :class="[c.cls, z(c.v)]" :title="c.tip"><span class="v"><span v-if="c.c" class="pt">{{ c.c }}</span>{{ c.v }}</span></td>
                                </tr>
                            </tbody>
                        </table>
                        </div>
                    </div>
                </div>
                <!-- La liste reçue (voxnode118) ne contient que les appels décrochés par l'agent : le titre le dit -->
                <div>
                <h4 class="ui-dlg-h4">Ses appels décrochés<span v-if="agentDialog.calls?.length" class="h4-n">{{ nf(agentDialog.calls.length) }}</span></h4>
                <div v-if="!agentDialog.calls && !agentDialog.error" class="ui-sk" style="height: 120px" />
                <p v-else-if="agentDialog.error" class="ui-note ui-neg" :title="`Erreur : ${agentDialog.error}`">Impossible de lire ses appels.</p>
                <div v-else class="ui-tbox"><ScrollBox>
                <table class="ui-table dense roll">
                    <thead><tr><th class="l">Heure</th><th class="l">Numéro appelé</th><th class="l">Source</th><th class="l">Issue</th><th class="l">Marque</th><th class="gs">Avec l'agent</th><th>Total</th><th>Qualité</th><th class="gs">CA</th></tr></thead>
                    <tbody>
                        <tr v-if="!agentDialog.calls.length"><td colspan="9" class="l empty">Aucun appel.</td></tr>
                        <tr v-for="c in [...agentDialog.calls].reverse()" :key="c.id" class="r-link" @click="router.visit(`/calls?appel=${c.id}`)">
                            <td class="l ui-muted">{{ c.time?.slice(0, 5) }}</td>
                            <td class="l" :class="!c.number && 'zero'">{{ phone(c.number) }}</td>
                            <td class="l ui-muted" :class="!c.source && 'zero'"><EntityName kind="source" :name="c.source || null" /></td>
                            <td class="l">{{ OUTCOMES[c.outcome] ?? c.outcome }}</td>
                            <td class="l" :class="!c.brand && 'zero'">{{ c.brand || '—' }}</td>
                            <td class="gs" :class="z(clock(c.agentSec))">{{ clock(c.agentSec) }}</td>
                            <td class="ui-muted" :class="z(clock(c.totalSec))">{{ clock(c.totalSec) }}</td>
                            <td :class="c.audioQuality ? c.audioQuality < 3.1 && 'ui-neg' : 'zero'">{{ c.audioQuality ? nf(c.audioQuality, 1) : '—' }}</td>
                            <!-- CA pas encore écrit (45 min après l'appel) : « — » avec la raison, jamais « 0,00 € » (N3, O6) -->
                            <td v-if="callMoneyPending(c)" class="gs zero" :title="UNKNOWN_TIP">—</td>
                            <td v-else class="gs" :class="z(eur2(c.revenue))">{{ eur2(c.revenue) }}</td>
                        </tr>
                    </tbody>
                </table>
                </ScrollBox></div>
                </div>
            </div>
        </DetailDialog>
    </AppLayout>
</template>

<style scoped>
.dot { display: inline-block; width: 7px; height: 7px; border-radius: 50%; margin-right: 7px; background: currentColor; vertical-align: 1px; }
.svc { display: inline-flex; align-items: center; height: 28px; padding: 0 11px; border-radius: 14px; background: color-mix(in srgb, var(--pos) 10%, transparent); color: var(--pos); font-size: 13px; font-weight: 500; }
.svc.closed { background: var(--bg-muted); color: var(--tx-2); }
.ui-head-aside a.ui-btn { text-decoration: none; }
.warn { color: var(--warn); }
.nw { white-space: nowrap; }
/* Message sous l'en-tête : le même écart au-dessus et au-dessous (celui des blocs), comme sous les filtres du Dashboard (N14) */
.top-msg { margin-top: 28px; }
.top-msg + .top-msg { margin-top: 0; }
/* Titre, bascule et recherche : les outils passent à la ligne quand la largeur manque (1 280 px), sans déborder */
.sec-wrap { flex-wrap: wrap; row-gap: 10px; }
.strongv { font-weight: 600; }
.mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; }

/* État des plateformes : une grille de 4 cases par rangée ; filet à droite d'une case sauf la dernière de sa rangée, filet sous
   une case sauf sur la dernière rangée (la première case de la dernière rangée est en 4n+1 parmi les 4 dernières) */
.strip { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); }
.strip.bad { box-shadow: 0 0 0 1px color-mix(in srgb, var(--neg) 45%, transparent); }
.si { display: flex; flex-direction: column; justify-content: center; gap: 1px; min-width: 0; min-height: 58px; padding: 0 20px; border-right: 1px solid var(--line); border-bottom: 1px solid var(--line); color: var(--tx); text-decoration: none; }
.si:nth-child(4n), .si:last-child { border-right: 0; }
.si:nth-child(4n + 1):nth-last-child(-n + 4), .si:nth-child(4n + 1):nth-last-child(-n + 4) ~ .si { border-bottom: 0; }
.si .ui-sk { margin: 0; }
.sk-l { width: 90px; height: 11px; margin-bottom: 6px !important; }
.sk-v { width: 120px; height: 13px; }
.si-v.ok.stale .dot { color: var(--tx-4); }
.si.link:hover { background: var(--bg-hover); }
.si-l { font-size: 12px; color: var(--tx-3); white-space: nowrap; }
.si-v { font-size: 13.5px; font-weight: 500; white-space: nowrap; }
.si-v.ok { color: var(--tx); }
.si-v.ok .dot { color: var(--pos); }

/* En ce moment */
/* Appels et Agents côte à côte, cartes de même hauteur (D22) */
.now { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 16px; align-items: stretch; }
.now-t td.l .lbl { white-space: nowrap; }
.now-t td.l .sub { display: block; }
.sk-in { display: inline-block; width: 28px; height: 12px; margin: 0; vertical-align: -1px; }
.card-note { padding: 8px 20px 12px; }
.pfl { white-space: nowrap; }
/* Tableaux de même forme : colonne des libellés de même largeur, les chiffres se partagent le reste (T10) */
.now-t .c-l { width: 46%; }

/* Pauses */
/* Pauses : une carte sans retrait ; faits à gauche (retrait de .pad), agents en pause à droite derrière un filet */
.pauses { overflow: hidden; }
.p-head { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; font-size: 13px; }
.h3 { margin: 0; font-size: 14.5px; font-weight: 600; }
.verdict { display: inline-flex; align-items: center; height: 26px; padding: 0 10px; border-radius: 13px; font-weight: 500; background: var(--bg-muted); color: var(--tx-2); }
.verdict.v-ok { background: color-mix(in srgb, var(--pos) 11%, transparent); color: var(--pos); }
.verdict.v-tight { background: color-mix(in srgb, var(--warn) 12%, transparent); color: var(--warn); }
.verdict.v-busy { background: color-mix(in srgb, var(--neg) 11%, transparent); color: var(--neg); }
.p-body { display: grid; grid-template-columns: minmax(0, 1fr); align-items: stretch; }
.p-body.two { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
.p-left { display: flex; flex-direction: column; gap: 16px; min-width: 0; padding: 16px; }
.p-body.two > .p-right { border-left: 1px solid var(--line); }
.usual { display: flex; flex-direction: column; gap: 8px; font-size: 13px; }
.u-foot { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: baseline; gap: 6px 16px; }
.u-leg { display: inline-flex; gap: 12px; font-size: 12px; color: var(--tx-3); }
.u-leg span { display: inline-flex; align-items: center; gap: 5px; }
.u-leg i { width: 9px; height: 9px; border-radius: 2px; }
.bars { display: flex; align-items: flex-end; gap: 2px; height: 36px; }
.bar { flex: 1; min-width: 0; height: 100%; display: flex; align-items: flex-end; }
.bar i { width: 100%; border-radius: 2px 2px 0 0; }
.bar i.cur { box-shadow: 0 0 0 1.5px var(--acc); }
/* Rampe neutre (le vert veut dire « actif » ailleurs sur la page) : plus la demi-heure est chargée, plus elle se détache du
   fond, en clair comme en sombre */
.lv-calm { background: var(--line-3); }
.lv-normal { background: var(--tx-4); }
.lv-busy { background: var(--tx-2); }
.ticks { display: flex; gap: 2px; font-size: 11px; color: var(--tx-3); font-variant-numeric: tabular-nums; }
.ticks span { flex: 1; min-width: 0; white-space: nowrap; overflow: visible; }
.inner th { position: static; }

/* Agents */
.agents-t td { vertical-align: middle; }
.agents-t td.l > span { white-space: nowrap; }
.mv-line { margin-left: 8px; }
.tag-s { display: inline-flex; align-items: center; height: 18px; margin-left: 8px; padding: 0 6px; border-radius: 9px; background: var(--bg-muted); color: var(--tx-2); font-size: 11px; font-weight: 500; vertical-align: 1px; }
.tag-s.bad { background: color-mix(in srgb, var(--neg) 12%, transparent); color: var(--neg); }
.mv-line { color: var(--tx-3); }
.mv-i { display: inline-block; margin-right: 4px; vertical-align: -2px; }
.st { font-weight: 500; }
.t-call { color: var(--tx); }
.t-free { color: var(--pos); }
.t-break { color: var(--tx-3); }
.t-long { color: var(--neg); }
.t-bad { color: var(--neg); }
.t-off { color: var(--tx-4); }
.since { margin-left: 8px; color: var(--tx-3); font-variant-numeric: tabular-nums; }
.mv { display: inline-flex; align-items: center; gap: 3px; margin-left: 6px; color: var(--tx-3); font-size: 12.5px; }
.sort-i { display: inline-block; margin-left: 3px; vertical-align: -1px; }
.sort-i.up { transform: rotate(180deg); }
.ended td { opacity: 0.5; }
/* Les 15 premiers appels, les autres sur demande (plus de défilement dans la carte, plus de rangée coupée) */
.calls-more { padding: 12px 20px; }

/* Plateformes */
.reg { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; }
.reg-reason { color: var(--tx-3); }
.cut2 { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; line-clamp: 2; overflow: hidden; }
.tabs { align-self: flex-start; }
.sel { width: auto; }
/* Mode des agents : le sélecteur (30 px) et les textes de la rangée sur la même ligne */
.mid td { vertical-align: middle; }
/* Raison d'un déplacement sur une ligne, entière en infobulle : toutes les rangées gardent la même hauteur */
.c-why { width: 62%; max-width: 0; }
.c-who { width: 38%; max-width: 0; }
.cut { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 1; line-clamp: 1; overflow: hidden; white-space: normal; overflow-wrap: anywhere; word-break: break-all; }
.card-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 16px; padding: 12px 20px; border-bottom: 1px solid var(--line); }

/* Journée d'un agent */
.dlg { display: flex; flex-direction: column; gap: 18px; padding: 18px 20px 24px; }
.dlg .ui-table th { position: static; }
.dlg-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 20px; align-items: start; }
.pt { margin-right: 8px; font-size: 12px; font-weight: 400; color: var(--tx-3); }
.h4-n { font-weight: 400; color: var(--tx-3); font-variant-numeric: tabular-nums; }

@media (max-width: 900px) {
    .now, .p-body.two, .dlg-grid { grid-template-columns: minmax(0, 1fr); }
    .p-body.two > .p-right { border-left: 0; border-top: 1px solid var(--line); }
    .p-left, .calls-more { padding: 14px; }
    /* Deux cases par rangée ; libellés et valeurs sur deux lignes au plus, dans leur case (D5, N10) */
    .strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .si { min-height: 52px; padding: 8px 14px; border-right: 1px solid var(--line); border-bottom: 1px solid var(--line); }
    .si:nth-child(2n), .si:last-child { border-right: 0; }
    .si:nth-child(4n + 1):nth-last-child(-n + 4), .si:nth-child(4n + 1):nth-last-child(-n + 4) ~ .si { border-bottom: 1px solid var(--line); }
    .si:nth-child(2n + 1):nth-last-child(-n + 2), .si:nth-child(2n + 1):nth-last-child(-n + 2) ~ .si { border-bottom: 0; }
    .si-l, .si-v { white-space: normal; overflow-wrap: anywhere; }
    .dlg { padding: 14px; }
    /* Raisons du régulateur et des pannes : une largeur lisible, le tableau défile plutôt que d'écraser le texte */
    .c-why, .c-who { min-width: 220px; }
    .tabs { max-width: 100%; }
    .ui-head-aside { width: 100%; justify-content: space-between; }
    .top-msg { margin-top: 18px; }
    /* Outils sur toute la largeur : la bascule défile dans l'écran au lieu de l'élargir */
    .sec-wrap .ui-sec-tools { flex-basis: 100%; min-width: 0; }
}
</style>
