<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { ArrowDown, ArrowUp, ChevronRight, Pause, Play, Trash2, X } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import AudioBar from '@/components/kit/AudioBar.vue'
import EntityName from '@/components/kit/EntityName.vue'
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue'
import CopyButton from '@/components/kit/CopyButton.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FormRow from '@/components/kit/FormRow.vue'
import Notice from '@/components/kit/Notice.vue'
import ScrollBox from '@/components/kit/ScrollBox.vue'
import SelectField from '@/components/kit/SelectField.vue'
import TextField from '@/components/kit/TextField.vue'
import Toggle from '@/components/kit/Toggle.vue'
import UndoBar from '@/components/kit/UndoBar.vue'
import { close as closePlayer, isOn, play, player } from '@/composables/useAudioPlayer'
import { DAYS, formatDay, hoursHeadline, markOpeningHoursSaved, openingHoursProblem, todayKey } from '@/lib/openingHours'
import { isNil } from '@/components/kit/table'
import { CARRIERS, ago, at, carrierName, day, hm, inRange, nf, pc1, plural, rangeSize, send, size, span, validIp, wait, when } from '@/lib/sipServer'

/**
 * Serveur SIP : les réglages de production de la téléphonie (voxnode118 et notre serveur sip.118.ae).
 * Plan et décisions : docs/refonte/serveur-sip/plan.md (§6) et revues.md.
 *
 * Grammaire des écritures (plan §6.2) : lecture en faits ; « Modifier » ouvre la saisie dans le bloc (un bloc à la fois) ;
 * relecture avant → après dans le pied ; ConfirmDialog en plus pour ce qui déplace des appels ; actions de panne par des
 * boutons qui nomment l'objet. Relecture toutes les 15 s, même pendant une saisie : un changement fait ailleurs sur un
 * réglage en saisie est signalé tout de suite, et vérifié sans cache à « Enregistrer ».
 */
const props = defineProps({ info: { type: Object, required: true } })
const I = props.info

// ─── Données : une lecture (GET /data/sip-settings), relue toutes les 15 s ────────────────────────────────────
const D = ref(null)
const loadError = ref(null)
const loadedAt = ref(null)
const now = ref(Date.now())
let frozen = false // états simulés (captures) : plus de relecture
let loading = false
// Erreur dite en mots : code HTTP, réponse illisible (page d'erreur HTML d'un proxy…) ou serveur injoignable ;
// le détail technique va dans la console, jamais à l'écran
async function load(fresh = null) {
    if (loading && !fresh) return false
    loading = true
    try {
        const q = fresh ? `?fresh=1&${[].concat(fresh).map((b) => `bloc[]=${b}`).join('&')}` : ''
        let res
        try {
            res = await fetch(`/data/sip-settings${q}`, { headers: { Accept: 'application/json' } })
        } catch (e) {
            console.error(e)
            throw new Error('serveur injoignable')
        }
        if (!res.ok) throw new Error(`erreur ${res.status}`)
        const body = await res.text()
        let json
        try {
            json = JSON.parse(body)
        } catch (e) {
            console.error(e, body.slice(0, 500))
            throw new Error('réponse illisible du serveur')
        }
        if (frozen) return true
        D.value = json
        loadedAt.value = Date.now()
        loadError.value = null
        return true
    } catch (e) {
        if (!frozen) loadError.value = e.message
        return false
    } finally {
        loading = false
    }
}
let timer = null
let tick = null
onMounted(() => {
    load()
    timer = setInterval(() => {
        if (document.visibilityState === 'visible' && !frozen && !sending.value) load()
    }, 15000)
    tick = setInterval(() => (now.value = Date.now()), 1000)
})
onBeforeUnmount(() => {
    clearInterval(timer)
    clearInterval(tick)
    closePlayer()
})

const sip = computed(() => D.value?.sip ?? null)
const src = (k) => sip.value?.[k] ?? null
const health = computed(() => (src('health')?.ok ? src('health').data : null))
const telR = computed(() => D.value?.tel ?? null)
const tel = computed(() => (telR.value?.ok ? telR.value.data : null))
const st = computed(() => tel.value?.settings ?? null)
const upd = (keys) => {
    const t = keys.map((k) => D.value?.updated?.[k] ?? 0).filter(Boolean)
    return t.length ? Math.max(...t) : null
}
const modified = (keys) => {
    const t = upd(keys)
    return t ? `modifié ${at(t)}` : null
}

// En-tête : fraîcheur (3 relectures de 15 s manquées : rouge, même texte que Live)
const fresh = computed(() => {
    if (!loadedAt.value) return null
    const s = Math.max(0, Math.round((now.value - loadedAt.value) / 1000))
    if (s > 45) return { text: `Pas de mise à jour depuis ${s} s`, bad: true }
    // « il y a 0 s » se lit comme un compteur cassé [N13]
    return { text: s < 5 ? "Actualisé à l'instant" : `Actualisé il y a ${s} s`, bad: false }
})

// ─── Vues : ?vue=… dans l'adresse ; anciennes ancres (#trafic…) converties au chargement ───────────────────────
const VIEWS = [
    ['trafic', 'Trafic'],
    ['horaires', 'Horaires'],
    ['accueil', 'Accueil'],
    ['agents', 'Agents'],
    ['fournisseurs', 'Fournisseurs'],
    ['serveur', 'Serveur'],
]
const OLD_HASH = { trafic: 'trafic', horaires: 'horaires', accueil: 'accueil', 'service-interne': 'accueil', fournisseurs: 'fournisseurs', regulateur: 'agents', serveur: 'serveur' }
function initialView() {
    if (typeof window === 'undefined') return 'trafic'
    const hash = window.location.hash.slice(1)
    if (OLD_HASH[hash]) {
        history.replaceState(history.state, '', `${window.location.pathname}?vue=${OLD_HASH[hash]}`)
        if (hash === 'service-interne') nextTick(() => setTimeout(() => document.getElementById('b-internal')?.scrollIntoView(), 600))
        return OLD_HASH[hash]
    }
    const v = new URLSearchParams(window.location.search).get('vue')
    return VIEWS.some(([k]) => k === v) ? v : 'trafic'
}
const view = ref(initialView())
function setView(v, force = false) {
    if (v === view.value) return
    if (!force && dirty.value) return askAbandon(() => setView(v, true))
    if (edit.id) cancelEdit()
    view.value = v
    history.replaceState(history.state, '', `${window.location.pathname}?vue=${v}`)
}
// Vue affichée toujours visible dans la rangée des vues (téléphone : la rangée défile) [D19]
const viewsEl = ref(null)
const showView = () => nextTick(() => viewsEl.value?.querySelector('.on')?.scrollIntoView({ inline: 'nearest', block: 'nearest' }))
watch(view, showView)
onMounted(showView)
// Une seule colonne de libellés pour toute la page, en lecture comme dans la relecture : les valeurs ne sautent pas d'une vue à l'autre [N7]
// (--sv-lw, posée sur la page : les tableaux d'une vue calent leur 2e colonne dessus) [D5, N6]
const lw = { '--facts-lw': 'var(--sv-lw)' }
// Téléphone (≤ 600 px) : gabarit propre aux tableaux de sons (nom et durée, écoute en icône) [D3, N2, O10]
const narrow = ref(false)
let mq = null
const onMq = () => (narrow.value = !!mq?.matches)
onMounted(() => {
    mq = window.matchMedia('(max-width: 600px)')
    onMq()
    mq.addEventListener('change', onMq)
})
onBeforeUnmount(() => mq?.removeEventListener('change', onMq))
// Valeur de fait : majuscule initiale (« Il y a 23 s ») [D11, N9]
const cap = (t) => (t ? t.charAt(0).toUpperCase() + t.slice(1) : t)

// ─── Trafic : plateformes ────────────────────────────────────────────────────────────────────────────────────
const ourOn = computed(() => !!st.value && st.value.selfhosted_enabled && !st.value.selfhosted_manual_off)
const ourDown = computed(() => ourOn.value && tel.value?.available?.selfhosted === false)
const vh = computed(() => tel.value?.voxnode_health ?? null)
// Désactivation automatique : voxnode_manual_off écrit au même moment que auto_disabled_at (réponses 2 et 14 de voxnode118 :
// auto_disabled_at reste après une réactivation à la main, d'où la comparaison des deux dates)
const voxAuto = computed(() => {
    if (!st.value?.voxnode_manual_off || !vh.value?.auto_disabled_at) return false
    const t = D.value?.updated?.voxnode_manual_off
    return !t || Math.abs(t - new Date(vh.value.auto_disabled_at).getTime() / 1000) < 120
})
// Voxnode ne répond plus : à partir de 1 min (règle de Live)
const voxDownMin = computed(() => {
    if (vh.value?.state !== 'down' || !vh.value.down_since) return null
    const ms = now.value - new Date(vh.value.down_since).getTime()
    return ms < 60000 ? null : Math.floor(ms / 60000)
})
const trunk = computed(() => health.value?.trunks?.['voxnode-trunk'] ?? null)
const pending = ref(null) // bascule envoyée : 'our-off' | 'our-on' | 'vox-off' | 'vox-on', jusqu'à la relecture du nouvel état
watch(st, (s) => {
    if (!s || !pending.value) return
    const done = { 'our-off': !ourOn.value, 'our-on': ourOn.value, 'vox-off': s.voxnode_manual_off, 'vox-on': !s.voxnode_manual_off }
    if (done[pending.value]) pending.value = null
})
const platforms = computed(() => {
    const s = st.value
    if (!s) return []
    const our = { key: 'our', name: 'Notre serveur', pf: 'ours', tip: 'Le serveur SIP de cette page (sip.118.ae)' }
    if (pending.value?.startsWith('our')) Object.assign(our, { state: pending.value === 'our-off' ? 'Désactivation…' : 'Activation…', busy: true })
    else if (!ourOn.value) Object.assign(our, { state: 'Désactivé', since: upd(['selfhosted_enabled', 'selfhosted_manual_off']) })
    else if (ourDown.value) Object.assign(our, { state: 'En panne', bad: true, since: tel.value?.health?.last_ok_at ?? null }) // délai de retour : dans Répartition seulement [O9]
    else Object.assign(our, { state: 'Actif', since: upd(['selfhosted_enabled', 'selfhosted_manual_off']) })
    our.action = ourOn.value ? { label: 'Désactiver notre serveur…', go: () => askPlatform('our-off'), blocked: s.voxnode_manual_off ? 'Voxnode est désactivé' : null } : { label: 'Activer notre serveur…', go: () => askPlatform('our-on') }
    if (our.action.blocked) our.d = [our.d, `désactivation impossible : ${our.action.blocked}`].filter(Boolean).join(' · ')

    const vx = { key: 'vox', name: 'Voxnode', pf: 'theirs', tip: 'Voxnode (cc.voxnode.com)' }
    if (pending.value?.startsWith('vox')) Object.assign(vx, { state: pending.value === 'vox-off' ? 'Désactivation…' : 'Activation…', busy: true })
    else if (voxAuto.value) {
        const back = vh.value.state === 'up' ? `répond de nouveau depuis ${hm(vh.value.up_since)}${s.voxnode_auto_on ? ` · réactivation automatique après ${s.voxnode_auto_on_minutes} min` : ' · à réactiver à la main'}` : 'ne répond toujours pas'
        Object.assign(vx, { state: 'Désactivé automatiquement', d: back, since: vh.value.auto_disabled_at })
    } else if (s.voxnode_manual_off) Object.assign(vx, { state: 'Désactivé', d: 'à réactiver à la main', since: upd(['voxnode_manual_off']) })
    else if (voxDownMin.value !== null) {
        const left = s.voxnode_auto_off_minutes - voxDownMin.value
        Object.assign(vx, { state: 'Ne répond plus', bad: true, d: s.voxnode_auto_off ? (left > 0 ? `désactivation automatique dans ${left} min` : 'désactivation automatique en cours') : 'désactivation automatique coupée', since: vh.value.down_since })
    } else Object.assign(vx, { state: 'Actif', since: upd(['voxnode_manual_off']) })
    vx.action = s.voxnode_manual_off ? { label: 'Activer Voxnode…', go: () => askPlatform('vox-on') } : { label: 'Désactiver Voxnode…', go: () => askPlatform('vox-off'), blocked: !ourOn.value ? 'notre serveur est désactivé' : null }
    if (vx.action.blocked) vx.d = [vx.d, `désactivation impossible : ${vx.action.blocked}`].filter(Boolean).join(' · ')
    return [our, vx]
})
// Ligne .d sous les valeurs seulement si une rangée en a une : sinon, rangées de 38 px comme les autres tableaux [D5, N3]
const pfHasD = computed(() => platforms.value.some((p) => p.d))
const numbers = computed(() => D.value?.numbers ?? null)

function askPlatform(kind) {
    const s = st.value
    const p = s.selfhosted_percent
    const T = {
        'our-off': {
            title: 'Désactiver notre serveur ?', action: 'Désactiver notre serveur', danger: true, payload: { selfhosted_enabled: false }, rows: [['Notre serveur', 'Actif', 'Désactivé']],
            text: [`Ses numéros repartent tout de suite chez Voxnode ; les appels en cours continuent. Ses agents partent petit à petit (le dernier reste au moins ${wait(I.drain_minimum_seconds)}, tant qu'un client ou un numéro est chez nous).`],
            done: 'Notre serveur est désactivé',
        },
        'our-on': {
            title: 'Activer notre serveur ?', action: 'Activer notre serveur', payload: { ...(!s.selfhosted_enabled && { selfhosted_enabled: true }), ...(s.selfhosted_manual_off && { selfhosted_manual_off: false }) }, rows: [['Notre serveur', 'Désactivé', 'Actif']],
            text: [`Environ ${p} % des nouveaux numéros des fournisseurs routables chez nous iront chez nous, si un agent est libre ; les agents suivent les clients.`],
            done: 'Notre serveur est activé',
        },
        'vox-off': {
            title: 'Désactiver Voxnode ?', action: 'Désactiver Voxnode', danger: true, payload: { voxnode_manual_off: true }, rows: [['Voxnode', 'Actif', 'Désactivé']],
            // Une seule issue écrite : pendant une panne de notre serveur, rien ne bouge (réponse 13 de voxnode118) [O1]
            text: [
                // Écrite à partir des données : sans fournisseur routable, rien ne bouge (les autres numéros restent chez Voxnode) [D8, O2]
                noRoutable.value
                    ? "Aucun fournisseur n'est routable chez nous : tous les numéros restent chez Voxnode, rien ne bouge."
                    : ourDown.value
                      ? `Notre serveur est en panne : tant qu'il l'est, rien ne bouge, les nouveaux numéros vont toujours chez Voxnode. À son retour (après ${s.pbx_recovery_minutes} min de bon fonctionnement), ceux de ${routableNames.value} arriveront chez nous.`
                      : `Les numéros de ${routableNames.value} arrivent tout de suite chez nous, les autres restent chez Voxnode ; les agents suivent petit à petit (tout de suite si Voxnode ne répond plus).`,
                "Les transferts vers les marques passent toujours par Voxnode\u00a0: s'il tombe en panne, ils iront au service interne. Voxnode ne se réactivera pas tout seul.",
            ],
            done: 'Voxnode est désactivé',
        },
        'vox-on': {
            title: 'Activer Voxnode ?', action: 'Activer Voxnode', payload: { voxnode_manual_off: false }, rows: [['Voxnode', voxAuto.value ? 'Désactivé automatiquement' : 'Désactivé', 'Actif']],
            text: [`Notre serveur ne garde qu'environ ${p} % des numéros, au hasard ; les autres repartent tout de suite chez Voxnode.`],
            done: 'Voxnode est activé',
        },
    }[kind]
    openConfirm({
        ...T,
        run: async () => {
            await send('PUT', '/data/telephony/settings', T.payload)
            pending.value = kind
            say(T.done)
            await load('tel')
        },
    })
}

// Transferts depuis notre serveur
const transfersInternal = computed(() => !!st.value?.selfhosted_transfers_internal)
function askTransfers() {
    const internal = !transfersInternal.value
    openConfirm({
        title: internal ? 'Envoyer tous les transferts au service interne ?' : 'Rétablir les transferts vers les marques ?',
        action: internal ? 'Tout au service interne' : 'Rétablir vers les marques',
        rows: [['Envoyés vers', internal ? 'La marque' : 'Le service interne', internal ? 'Le service interne' : 'La marque']],
        text: internal
            ? ["Tous les transferts de notre serveur, y compris ceux de l'agent IA, iront au service interne, sans message avant transfert ; la marque choisie reste notée sur l'appel.", 'Rien ne change pour les appels Voxnode.']
            : [`Chaque transfert appellera la marque choisie par l'agent, qui voit le numéro du client (message avant transfert d'abord, s'il y en a un). Sans réponse en ${I.transfer_ring_seconds} s, occupée ou refus : service interne.`, 'Rien ne change pour les appels Voxnode.'],
        run: async () => {
            await send('PUT', '/data/telephony/settings', { selfhosted_transfers_internal: internal })
            say(internal ? 'Transferts : tout au service interne' : 'Transferts : vers la marque')
            await load('tel')
        },
    })
}

// Part en ce moment (règle de Live) et mesure des attributions (réponse 18 de voxnode118)
const shareNow = computed(() => {
    const s = st.value
    if (!s) return null
    if (!ourOn.value) return '0 % en ce moment : notre serveur désactivé'
    if (ourDown.value) return '0 % en ce moment : notre serveur en panne'
    if (s.voxnode_manual_off) return '100 % en ce moment : Voxnode désactivé'
    return null
})
// Fournisseurs routables chez nous, nommés (« NeoEditions, EvenMedia et Boris Even »)
const routableNames = computed(() => {
    const n = (D.value?.providers ?? []).map((p) => p.name)
    return n.length > 1 ? `${n.slice(0, -1).join(', ')} et ${n[n.length - 1]}` : n[0] ?? ''
})
// Si notre serveur tombe en panne (réglage du cœur, lecture seule) : au présent pendant une panne [O9] ; gardé en saisie [N12]
const failover = computed(() => {
    const m = st.value?.pbx_failover_mode
    if (!m) return null
    if (m !== 'active') return { label: 'Si notre serveur tombe en panne', text: 'Bascule simulée seulement : elle est notée, rien ne bouge' }
    return ourDown.value ? { label: 'Notre serveur en panne', text: 'Ses numéros et ses agents sont repartis chez Voxnode' } : { label: 'Si notre serveur tombe en panne', text: 'Ses numéros et ses agents repartent chez Voxnode' }
})
// « — » et zéros : règle NIL du kit, posée sur la cellule (td.zero) [D16]
const nilCell = (v) => (isNil(v) ? { class: 'zero' } : {})
const noRoutable = computed(() => Array.isArray(D.value?.providers) && !D.value.providers.length)

// ─── Horaires ────────────────────────────────────────────────────────────────────────────────────────────────
const hoursWanted = computed(() => st.value?.opening_hours ?? null)
const hoursApplied = computed(() => (src('opening-hours')?.ok ? src('opening-hours').data : null))
const hoursProblem = computed(() => openingHoursProblem(hoursWanted.value, hoursApplied.value, now.value))
const today = todayKey()
const appliedDiffers = (d) => !!hoursApplied.value?.days && formatDay(hoursApplied.value.days[d]) !== formatDay(hoursWanted.value?.[d])
const headline = computed(() => {
    const h = hoursHeadline(hoursWanted.value)?.text
    return h ? h.charAt(0).toLowerCase() + h.slice(1) : null
})
// Valeur d'un jour : « 08:00 – 20:00 » ou « Fermé »
const dayText = (h) => (h ? `${h.open} – ${h.close}` : 'Fermé')

// ─── Accueil : listes de sons ────────────────────────────────────────────────────────────────────────────────
const sounds = computed(() => (src('sounds')?.ok ? src('sounds').data.sounds ?? [] : []))
const soundBy = computed(() => Object.fromEntries(sounds.value.map((s) => [s.name, s])))
const welcome = computed(() => (src('welcome')?.ok ? src('welcome').data : null))
const LISTS = {
    intro: { title: 'Introduction', when: "au début de l'appel, une fois", empty: "Pas d'introduction : l'appel passe directement à l'attente.", label: "l'introduction" },
    hold: { title: "Audio d'attente", when: "en boucle pendant l'attente forcée, puis dans la file jusqu'à ce qu'un agent décroche", empty: 'Aucun son : musique d\'attente par défaut.', label: "l'audio d'attente" },
    // Sous-titre court : l'en-tête tient sur une ligne à 1 280 px ; « jamais vers le service interne » dans l'infobulle du titre [D1, N4, O5]
    transfer: { title: 'Message avant transfert', when: 'avant un transfert vers une marque', tip: 'Joué en entier avant un transfert vers une marque, jamais vers le service interne', empty: 'Aucun message : le transfert est immédiat.', label: 'le message avant transfert' },
    internal: { title: 'Service interne', when: `numéro ${I.internal_number} · en boucle, l'appel dure au plus ${wait(1785)}`, tip: `Le client y arrive si l'agent l'y envoie, si le transfert vers la marque échoue, ou si tous les transferts y vont. Les sons s'enchaînent l'un après l'autre, en boucle ; l'appel est limité à ${wait(1785)} depuis le décroché`, empty: 'Aucun son.', label: 'le service interne' },
}
const listOf = (id) => {
    if (id === 'internal') return src('sounds')?.ok ? src('sounds').data.playlist ?? [] : null
    const k = id === 'transfer' ? 'transfer_announcement' : id
    return welcome.value ? welcome.value[k] ?? null : null
}
const hasTransfer = computed(() => !!welcome.value && 'transfer_announcement' in welcome.value)
const dur = (names) => names.reduce((a, n) => a + (soundBy.value[n]?.duration ?? 0), 0)
// Durées au format de Live (« 3 min 24 », « 42 s ») : HH:MM est réservé aux heures [D12, N8]
// Total seulement à partir de 2 sons : avec un seul, il répéterait la durée de la rangée [N10]
const listSub = (id, names) => {
    const when = id === 'transfer' && transfersInternal.value ? 'non joué : tous les transferts vont au service interne' : LISTS[id].when
    const n = names?.length ?? 0
    return [when, n ? plural(n, 'son') : null, n > 1 ? wait(dur(names)) : null].filter(Boolean).join(' · ')
}
const playSound = (name) => play({ key: name, url: `/data/sip/sounds/${encodeURIComponent(name)}`, title: name, sub: soundBy.value[name] ? wait(soundBy.value[name].duration) : '' })
// Nom de son coupé à la largeur réelle de la colonne Son (mesurée sur la police), nom entier en infobulle [N1] :
// colonne = largeur du tableau moins les colonnes fixes (# · Durée · Envoyé le · Action), moins ses retraits
const pageW = ref(0)
let ro = null
let measure = null
onMounted(() => {
    const el = viewsEl.value?.parentElement
    if (!el) return
    const ctx = document.createElement('canvas').getContext('2d')
    ctx.font = `13.5px ${getComputedStyle(el).fontFamily}`
    measure = (t) => ctx.measureText(t).width
    ro = new ResizeObserver(([e]) => (pageW.value = Math.round(e.contentRect.width)))
    ro.observe(el)
})
onBeforeUnmount(() => ro?.disconnect())
const nameW = (editing) => {
    if (!pageW.value) return Infinity
    const fixed = narrow.value ? 40 + (editing ? 136 : 96) : 52 + 104 + 150 + 136
    return (narrow.value ? pageW.value : Math.max(pageW.value, 840)) - fixed - 28 - 4
}
const cut = (n, editing = false) => {
    const w = nameW(editing)
    if (!measure || measure(n) <= w) return n
    let lo = 1
    let hi = n.length
    while (lo < hi) {
        const m = Math.ceil((lo + hi) / 2)
        if (measure(`${n.slice(0, m)}…`) <= w) lo = m
        else hi = m - 1
    }
    return `${n.slice(0, lo)}…`
}
// Durée et date d'envoi d'un son (colonnes en grand écran, ligne .d au téléphone)
const sndDur = (n) => (soundBy.value[n] ? wait(soundBy.value[n].duration) : '—')
const sndSent = (n) => (soundBy.value[n]?.modified ? when(soundBy.value[n].modified) : '—')
// Rangées d'une liste (lecture ou saisie)
const rowsOf = (id) => (editOn(id) ? edit.draft.list : listOf(id)) ?? []

// Sons inutilisés : seulement si sons, accueil et service interne sont lus dans la même lecture (plan, garde-fou A1)
const unusedOk = computed(() => !!(src('sounds')?.ok && welcome.value))
const usedNames = computed(() => new Set(['intro', 'hold', 'transfer', 'internal'].flatMap((id) => listOf(id) ?? [])))
const unused = computed(() => (unusedOk.value ? sounds.value.filter((s) => !usedNames.value.has(s.name)) : []))
function askDeleteSound(name) {
    openConfirm({
        title: `Supprimer ${name} ?`, action: `Supprimer ${name}`, danger: true,
        text: ['Le fichier est supprimé définitivement de notre serveur.'],
        run: async () => {
            // Relecture sans cache juste avant : un son devenu utilisé n'est pas supprimé ; relecture impossible : rien n'est supprimé
            if (!(await load('sounds'))) throw new Error('Impossible de vérifier les listes : le son n\'est pas supprimé. Réessayez.')
            const where = ['intro', 'hold', 'transfer', 'internal'].find((id) => (listOf(id) ?? []).includes(name))
            if (where) throw new Error(`Ce son est maintenant dans ${LISTS[where].label} : il n'est pas supprimé.`)
            await send('DELETE', `/data/sip/sounds/${encodeURIComponent(name)}`)
            say(`${name} supprimé`)
            await load('sounds')
        },
    })
}

// Attente forcée
const avant = computed(() => {
    const intro = listOf('intro')
    if (!welcome.value || !intro?.length) return null
    const d = dur(intro)
    return `${wait(d + welcome.value.wait_min)} à ${wait(d + welcome.value.wait_max)} · introduction ${wait(d)} comprise`
})
const carrierRowsRead = computed(() => {
    const o = st.value?.forced_wait_by_carrier
    const calls = Object.fromEntries((D.value?.carriers ?? []).map((c) => [c.code, c.calls]))
    return o && !Array.isArray(o) ? Object.entries(o).sort(([a], [b]) => a.localeCompare(b)).map(([code, w]) => ({ code, w, calls: calls[code] ?? null })) : []
})
const waitRange = (w) => (w.min === 0 && w.max === 0 ? 'aucune' : w.min === w.max ? wait(w.min) : `${wait(w.min)} – ${wait(w.max)}`)
// Relecture avant → après : un côté court ne se coupe pas (« 1 min – 1 min 30 ») ; une liste longue passe à la ligne [O6]
const nw = (t) => (String(t).length <= 28 ? 'sv-nw' : undefined)

// ─── Agents ──────────────────────────────────────────────────────────────────────────────────────────────────
const lastRun = computed(() => tel.value?.regulator?.last_run ?? null)
const regAge = computed(() => (lastRun.value?.at ? Math.max(0, Math.round((now.value - new Date(lastRun.value.at).getTime()) / 1000)) : null))
const regStopped = computed(() => !!tel.value?.regulator_present && (regAge.value == null || regAge.value > 120))
// Dernière décision mise en forme à partir des champs (agents à déplacer chez nous, agents en ligne) ; texte brut du régulateur en infobulle.
// Le nombre de numéros n'est plus repris ici : il est dans Plateformes, une seule source par chiffre [D13, N9, O4, O5, A1]
const lastRunText = computed(() => {
    const r = lastRun.value
    if (!r) return null
    if (r.target == null || r.active_agents == null) return r.reason || null
    // « aucun agent à déplacer chez nous (0 en ligne) », « 3 agents à déplacer chez nous (12 en ligne) » (relecture du 2/12 : « visé » n'était pas un mot du métier)
    return `${r.target > 0 ? plural(r.target, 'agent', 'agents') : 'aucun agent'} à déplacer chez nous (${nf(r.active_agents)} en ligne)${r.on_selfhosted != null ? ` · ${nf(r.on_selfhosted)} chez nous en ce moment` : ''}`
})
const pinned = computed(() => tel.value?.pinned ?? [])
// Agents forcés, par plateforme ; 8 noms au plus, la liste entière en infobulle [D14, A12]
const PIN_LIST = 8
const pinGroups = computed(() => [['selfhosted', 'Toujours sur notre serveur'], ['voxnode', 'Toujours chez Voxnode']].map(([pin, label]) => {
    const names = pinned.value.filter((a) => a.pin === pin).map((a) => a.username)
    return { pin, label, names, all: names.join(', '), text: names.length > PIN_LIST ? `${names.slice(0, PIN_LIST).join(', ')} et ${names.length - PIN_LIST} autres` : names.join(', ') }
}).filter((g) => g.names.length))

// ─── Fournisseurs : IP autorisées ────────────────────────────────────────────────────────────────────────────
const ipsR = computed(() => src('trusted-ips'))
const ip2n = (ip) => ip.split('/')[0].split('.').reduce((a, b) => a * 256 + Number(b), 0)
const ips = computed(() => [...(ipsR.value?.ok ? ipsR.value.data.ips ?? [] : [])].sort((a, b) => ip2n(a) - ip2n(b) || a.localeCompare(b)))
const ipDlg = reactive({ open: false, value: '', error: '', busy: false })
const ipCheck = computed(() => {
    const v = ipDlg.value.trim()
    if (!v) return null
    if (!validIp(v)) return 'Écrire une adresse IPv4 (1.2.3.4) ou une plage (1.2.3.0/24).'
    if (inRange(I.voxnode_ip, v)) return v.includes('/') ? `Cette plage contient l'IP de Voxnode (${I.voxnode_ip}) : elle est exclue volontairement.` : `${v} est l'IP de Voxnode : elle est exclue volontairement.`
    if (ips.value.includes(v)) return `${v} est déjà autorisée.`
    return null
})
function openIp() {
    Object.assign(ipDlg, { open: true, value: '', error: '', busy: false })
}
async function addIp() {
    const ip = ipDlg.value.trim()
    if (!ip || ipCheck.value) return
    ipDlg.busy = true
    ipDlg.error = ''
    try {
        await send('POST', '/data/sip/trusted-ips', { ip })
        ipDlg.open = false
        say(`${ip} autorisée`)
        await load('ips')
    } catch (e) {
        ipDlg.error = e.message
    } finally {
        ipDlg.busy = false
    }
}
function askRemoveIp(ip) {
    openConfirm({
        title: `Retirer ${ip} ?`, action: `Retirer ${ip}`, danger: true,
        text: [`Les appels venant de ${ip} seront refusés immédiatement. Si ce fournisseur est routable chez nous, ses appels seront perdus.`],
        run: async () => {
            await send('DELETE', `/data/sip/trusted-ips/${encodeURIComponent(ip)}`)
            say(`${ip} retirée`)
            await load('ips')
        },
    })
}

// ─── Serveur ─────────────────────────────────────────────────────────────────────────────────────────────────
// Rouge : plus de 90 % utilisé, ou moins de 5 Go libres sur le disque système (règles de Live ; pas de seuil de 20 Go :
// il n'existe pas dans le cœur, réponse 7 de voxnode118)
const disks = computed(() => {
    const h = health.value
    if (!h) return []
    return [
        ['disk_root', 'Disque système', 5e9],
        ['disk_data', 'Disque des enregistrements', null],
    ].map(([p, label, min]) => {
        const total = h[`${p}_total`]
        const used = h[`${p}_used`]
        const free = h[`${p}_free`]
        const low = (total && used / total > 0.9) || (min != null && free != null && free < min)
        // Blocs réservés au système : ni libres ni utilisés (Libre + Utilisé < Total), dits dans l'infobulle de Total [A9]
        const reserved = total != null && used != null && free != null ? total - used - free : null
        return { p, label, total, used, free, low, reserved, pct: total ? (used / total) * 100 : null }
    })
})
const usage = computed(() => health.value?.data_usage ?? null)
const usageRows = computed(() => {
    const u = usage.value
    if (!u) return []
    return [
        { k: 'recordings', label: "Enregistrements d'appels", bytes: u.recordings?.bytes ?? null, files: u.recordings?.files ?? null, sub: u.recordings?.oldest_recording ? `le plus ancien du ${day(u.recordings.oldest_recording)}` : '', tip: 'Les enregistrements partent dans le cloud. Ici : ce qui reste sur le serveur, doit rester proche de 0' },
        // Le dossier compte plus de fichiers que de sons listés dans Accueil (9 pour 3 le 01/12) : écart écrit, cause demandée (question 24) [O2]
        { k: 'sounds', label: 'Dossier des sons', bytes: u.sounds?.bytes ?? null, files: u.sounds?.files ?? null, ...soundsGap(u.sounds) },
        { k: 'other', label: 'Autre', bytes: u.other?.bytes ?? null, files: null },
    ]
})
function soundsGap(u) {
    if (!src('sounds')?.ok || u?.files == null) return {}
    const n = sounds.value.length
    const bytes = sounds.value.reduce((a, x) => a + (x.size ?? 0), 0)
    const extra = u.files - n
    return {
        sub: `${plural(n, 'son')} dans Accueil`,
        tip: extra > 0 ? `${plural(u.files, 'fichier')} dans le dossier des sons de notre serveur, dont ${plural(n, 'son')} d'Accueil (${size(bytes)}). Les ${plural(extra, 'autre fichier', 'autres fichiers')} (${size(Math.max(0, (u.bytes ?? 0) - bytes))}) n'y sont pas proposés.` : undefined,
    }
}
const cloud = computed(() => {
    const u = health.value?.s3_usage
    if (!u) return null
    const age = u.computed_at ? (now.value - u.computed_at * 1000) / 1000 : null
    return { ...u, age, stale: age == null || age > 26 * 3600 }
})
// Précisions de Stockage, écrites dans le sous-titre au téléphone (à la suite des libellés en grand écran)
const storageNotes = computed(() => [
    usage.value?.computed_at ? { t: `détail calculé ${at(usage.value.computed_at)}` } : null,
    usage.value?.recordings?.oldest_recording ? { t: `enregistrement le plus ancien du ${day(usage.value.recordings.oldest_recording).replace(' ', '\u00a0')}` } : null,
    cloud.value ? { t: cloud.value.age == null ? 'cloud jamais calculé' : `cloud calculé ${at(cloud.value.computed_at)}`, bad: cloud.value.stale } : null,
].filter(Boolean))
const asterisk = computed(() => health.value?.version?.match(/Asterisk ([\d.]+)/)?.[1] ?? null)

// ─── Problèmes par vue : point d'alerte et ligne d'alerte sous les vues (plan §6.1) ─────────────────────────────
const problems = computed(() => {
    const out = { trafic: [], horaires: [], accueil: [], agents: [], fournisseurs: [], serveur: [] }
    if (!D.value) return out
    if (telR.value && !telR.value.ok) out.trafic.push('Réglages de téléphonie illisibles')
    if (ourDown.value) out.trafic.push(`Notre serveur en panne${tel.value?.health?.last_ok_at ? ` depuis ${when(tel.value.health.last_ok_at, true)}` : ''}`)
    if (st.value && !st.value.voxnode_manual_off && voxDownMin.value !== null) out.trafic.push(`Voxnode ne répond plus depuis ${voxDownMin.value} min`)
    if (voxAuto.value) out.trafic.push(`Voxnode désactivé automatiquement à ${hm(vh.value.auto_disabled_at)}`)
    if (trunk.value === 'Unavail') out.trafic.push('Ligne vers les marques injoignable')
    if (hoursProblem.value?.level === 'error') out.horaires.push('Horaires non appliqués par notre serveur')
    if (regStopped.value) out.agents.push(`Régulateur arrêté${lastRun.value?.at ? ` · dernière décision ${ago(lastRun.value.at, now.value)}` : ''}`)
    if (ipsR.value && ipsR.value.ok && !ips.value.length) out.fournisseurs.push('Aucune IP autorisée')
    for (const d of disks.value) if (d.low) out.serveur.push(`${d.label} presque plein`)
    if (cloud.value?.stale) out.serveur.push('Taille du cloud non recalculée')
    return out
})
const otherProblems = computed(() => VIEWS.filter(([k]) => k !== view.value).flatMap(([k, l]) => problems.value[k].map((t) => ({ k, l, t }))))

// ─── Saisie dans un bloc (un à la fois) ──────────────────────────────────────────────────────────────────────
const F = {
    selfhosted_percent: { label: 'Part des nouveaux numéros chez nous', min: 0, max: 100, sfx: '%', fmt: (v) => `${v} %` },
    pbx_recovery_minutes: { label: 'Retour après une panne de notre serveur', min: 1, max: 120, sfx: 'min', fmt: (v) => `${v} min`, hint: 'de bon fonctionnement' },
    voxnode_auto_off: { label: 'Désactivation automatique de Voxnode', bool: true, with: 'voxnode_auto_off_minutes', fmt: (v, o) => (v ? `Oui · après ${o?.voxnode_auto_off_minutes} min sans réponse` : 'Non') },
    voxnode_auto_off_minutes: { label: 'Désactivation automatique : délai', min: 1, max: 120, sfx: 'min', fmt: (v) => `${v} min`, hint: 'sans réponse de Voxnode' },
    voxnode_auto_on: { label: 'Réactivation automatique de Voxnode', bool: true, with: 'voxnode_auto_on_minutes', fmt: (v, o) => (v ? `Oui · après ${o?.voxnode_auto_on_minutes} min de bon fonctionnement` : 'Non') },
    voxnode_auto_on_minutes: { label: 'Réactivation automatique : délai', min: 1, max: 120, sfx: 'min', fmt: (v) => `${v} min`, hint: 'de bon fonctionnement' },
    regulator_max_moves: { label: 'Agents déplacés à chaque passage', min: 1, max: 10, sfx: 'agents', fmt: (v) => `${v} au plus` },
    regulator_cooldown_minutes: { label: 'Délai avant de redéplacer un agent', min: 0, max: 60, sfx: 'min', fmt: (v) => `${v} min` },
    regulator_wait_seconds: { label: 'Attente qui déclenche un renfort', min: 0, max: 600, sfx: 's', fmt: (v) => `${v} s`, hint: 'dans notre file, attente forcée non comptée' },
    break_advice_ok_margin: { label: 'Marge pour une pause', min: 0, max: 20, sfx: 'agents', fmt: (v) => plural(v, 'agent'), hint: 'agents libres de plus que d\'appelants en attente' },
    ai_daily_calls: { label: "Test de l'agent IA", min: 0, max: 1000, sfx: 'appels / jour', fmt: (v) => (v ? `au plus ${nf(v)} appels par jour` : 'arrêté'), hint: '0 arrête le test' },
    priority_min_duration: { label: "Durée d'un appel précédent", min: 1, max: 3600, sfx: 's', fmt: (v) => `${nf(v)} s`, hint: 'au moins, attente comprise' },
    priority_window_hours: { label: 'Dans les dernières', min: 1, max: 720, sfx: 'h', fmt: (v) => `${nf(v)} h` },
    wait_min: { label: 'Au moins', min: 0, max: 1800, sfx: 's', fmt: wait },
    wait_max: { label: 'Au plus', min: 0, max: 1800, sfx: 's', fmt: wait, hint: 'tirée au hasard entre les deux, à chaque appel' },
}
const B = {
    repartition: { kind: 'tel', keys: ['selfhosted_percent', 'pbx_recovery_minutes', 'voxnode_auto_off', 'voxnode_auto_off_minutes', 'voxnode_auto_on', 'voxnode_auto_on_minutes'], confirm: true, name: 'Répartition', view: 'trafic' },
    horaires: { kind: 'hours', confirm: true, name: 'Horaires', view: 'horaires' },
    intro: { kind: 'list', name: 'Introduction', view: 'accueil' },
    attente: { kind: 'welcome', keys: ['wait_min', 'wait_max'], confirm: true, name: 'Attente forcée', view: 'accueil' },
    exceptions: { kind: 'tel', keys: ['priority_min_duration', 'priority_window_hours'], carriers: true, confirm: true, name: "Exceptions à l'attente forcée", view: 'accueil' },
    hold: { kind: 'list', name: "Audio d'attente", view: 'accueil' },
    ia: { kind: 'tel', keys: ['ai_daily_calls'], confirm: true, name: 'Agent IA', view: 'accueil' },
    transfer: { kind: 'list', name: 'Message avant transfert', view: 'accueil' },
    internal: { kind: 'list', name: 'Service interne', view: 'accueil' },
    regulateur: { kind: 'tel', keys: ['regulator_max_moves', 'regulator_cooldown_minutes', 'regulator_wait_seconds'], name: 'Régulateur', view: 'agents' },
    pauses: { kind: 'tel', keys: ['break_advice_ok_margin'], name: 'Pauses', view: 'agents' },
}
const FRESH = { tel: 'tel', hours: ['tel', 'health'], welcome: 'welcome', list: 'welcome' }
const carriersObj = (o) => (!o || Array.isArray(o) ? {} : Object.fromEntries(Object.entries(o).sort(([a], [b]) => a.localeCompare(b)).map(([c, w]) => [c, { min: w.min, max: w.max }])))

// Valeur enregistrée d'un bloc (même forme que normalize(draft))
function current(id) {
    const b = B[id]
    if (b.kind === 'tel') {
        if (!st.value) return null
        const o = Object.fromEntries(b.keys.map((k) => [k, st.value[k]]))
        if (b.carriers) o.forced_wait_by_carrier = carriersObj(st.value.forced_wait_by_carrier)
        return o
    }
    if (b.kind === 'hours') return hoursWanted.value ? Object.fromEntries(DAYS.map(([d]) => [d, hoursWanted.value[d] ?? null])) : null
    if (b.kind === 'welcome') return welcome.value ? { wait_min: welcome.value.wait_min, wait_max: welcome.value.wait_max } : null
    const l = listOf(id)
    return l ? [...l] : null
}
function toDraft(id, cur) {
    const b = B[id]
    if (b.kind === 'tel') {
        const d = Object.fromEntries(b.keys.map((k) => [k, F[k].bool ? !!cur[k] : String(cur[k] ?? '')]))
        if (b.carriers) d.rows = Object.entries(cur.forced_wait_by_carrier).map(([code, w]) => ({ code, min: String(w.min), max: String(w.max), custom: !CARRIERS[code] && !(D.value?.carriers ?? []).some((c) => c.code === code) }))
        return d
    }
    if (b.kind === 'hours') {
        let last = { open: '08:00', close: '20:00' }
        // Un jour enregistré fermé, rouvert : les heures du dernier jour ouvert qui le précède (A14)
        const firstOpen = DAYS.map(([d]) => cur[d]).filter(Boolean).pop()
        if (firstOpen) last = firstOpen
        return Object.fromEntries(DAYS.map(([d]) => {
            if (cur[d]) last = cur[d]
            return [d, { on: !!cur[d], open: (cur[d] ?? last).open, close: (cur[d] ?? last).close }]
        }))
    }
    if (b.kind === 'welcome') return { wait_min: String(cur.wait_min), wait_max: String(cur.wait_max) }
    return { list: [...cur] }
}
const int = (v) => (String(v).trim() === '' || !/^\d+$/.test(String(v).trim()) ? NaN : Number(v))
function normalize(id, d) {
    const b = B[id]
    if (b.kind === 'tel') {
        const o = Object.fromEntries(b.keys.map((k) => [k, F[k].bool ? !!d[k] : int(d[k])]))
        if (b.carriers) o.forced_wait_by_carrier = Object.fromEntries(d.rows.map((r) => [r.code.trim().toUpperCase(), { min: int(r.min), max: int(r.max) }]).sort(([a], [b2]) => a.localeCompare(b2)))
        return o
    }
    if (b.kind === 'hours') return Object.fromEntries(DAYS.map(([k]) => [k, d[k].on ? { open: d[k].open, close: d[k].close } : null]))
    if (b.kind === 'welcome') return { wait_min: int(d.wait_min), wait_max: int(d.wait_max) }
    return [...d.list]
}
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b)
const TIME = /^([01]\d|2[0-3]):[0-5]\d$/
// Erreurs par champ (clé → message) ; la première bloque « Enregistrer »
function errors(id, d) {
    const b = B[id]
    const e = {}
    const range = (k, v) => {
        const f = F[k]
        if (Number.isNaN(int(v)) || int(v) < f.min || int(v) > f.max) e[k] = `Entre ${nf(f.min)} et ${nf(f.max)} ${f.sfx}.`
    }
    if (b.kind === 'tel') {
        for (const k of b.keys) if (!F[k].bool) range(k, d[k])
        if (b.carriers) {
            const seen = new Set()
            d.rows.forEach((r, i) => {
                const code = r.code.trim().toUpperCase()
                if (!code) e[`row${i}`] = 'Choisir un opérateur.'
                else if (!/^[A-Z0-9]{2,6}$/.test(code)) e[`row${i}`] = 'Code de 2 à 6 lettres ou chiffres.'
                else if (seen.has(code)) e[`row${i}`] = `${code} est déjà dans la liste.`
                else if ([r.min, r.max].some((v) => Number.isNaN(int(v)) || int(v) > 600)) e[`row${i}`] = 'Durées entre 0 et 600 s.'
                else if (int(r.min) > int(r.max)) e[`row${i}`] = 'Le minimum dépasse le maximum.'
                seen.add(code)
            })
            if (d.rows.length > 50) e.rows = '50 opérateurs au plus.'
        }
    } else if (b.kind === 'hours') {
        for (const [k, l] of DAYS) {
            const h = d[k]
            if (!h.on) continue
            if (!TIME.test(h.open) || !TIME.test(h.close)) e[k] = 'Heures au format HH:MM, 23:59 au plus tard.'
            else if (h.open >= h.close) e[k] = `${l} : l'ouverture doit précéder la fermeture.`
        }
    } else if (b.kind === 'welcome') {
        range('wait_min', d.wait_min)
        range('wait_max', d.wait_max)
        if (!e.wait_min && !e.wait_max && int(d.wait_min) > int(d.wait_max)) e.wait_max = 'Doit être au moins égale à la durée minimale.'
    }
    return e
}
// Changements avant → après, pour la relecture
function changes(id, before, after) {
    const b = B[id]
    const out = []
    if (b.kind === 'tel') {
        // Oui / Non écrit comme en lecture, avec son délai (« Non → Oui · après 10 min de bon fonctionnement ») ; le délai n'a plus sa rangée
        // quand l'interrupteur change (le côté « Oui » porte le délai) [O3]
        const sw = new Set(b.keys.filter((k) => F[k].bool && before[k] !== after[k]).map((k) => F[k].with))
        for (const k of b.keys) {
            if (before[k] === after[k] || sw.has(k)) continue
            out.push([F[k].label, F[k].fmt(before[k], before), F[k].fmt(after[k], after)])
        }
        if (b.carriers) {
            const A = before.forced_wait_by_carrier
            const Z = after.forced_wait_by_carrier
            for (const c of [...new Set([...Object.keys(A), ...Object.keys(Z)])].sort()) {
                if (!same(A[c], Z[c])) out.push([carrierName(c), A[c] ? waitRange(A[c]) : 'attente de base', Z[c] ? waitRange(Z[c]) : 'attente de base'])
            }
        }
    } else if (b.kind === 'hours') {
        for (const [k, l] of DAYS) if (formatDay(before[k]) !== formatDay(after[k])) out.push([l, formatDay(before[k]), formatDay(after[k])])
    } else if (b.kind === 'welcome') {
        if (!same(before, after)) out.push(['Attente de base', `${wait(before.wait_min)} – ${wait(before.wait_max)}`, `${wait(after.wait_min)} – ${wait(after.wait_max)}`])
    } else if (!same(before, after)) {
        const fmt = (l) => (l.length ? l.map((n, i) => `${i + 1}. ${n}`).join(' · ') : 'aucun son')
        out.push(['Ordre', fmt(before), fmt(after)])
    }
    return out
}

const edit = reactive({ id: null, draft: null, base: null, conflict: null })
const sending = ref(false)
const editErrors = computed(() => (edit.id ? errors(edit.id, edit.draft) : {}))
const editNorm = computed(() => (edit.id ? normalize(edit.id, edit.draft) : null))
const editChanges = computed(() => (edit.id && !Object.keys(editErrors.value).length ? changes(edit.id, edit.base, editNorm.value) : []))
const dirty = computed(() => !!edit.id && !same(edit.base, editNorm.value))
const canSave = computed(() => !!edit.id && !sending.value && !Object.keys(editErrors.value).length && editChanges.value.length > 0 && !edit.conflict)
function startEdit(id) {
    const cur = current(id)
    if (!cur || edit.id) return
    Object.assign(edit, { id, base: JSON.parse(JSON.stringify(cur)), draft: toDraft(id, cur), conflict: null })
}
function cancelEdit() {
    Object.assign(edit, { id: null, draft: null, base: null, conflict: null })
}
// Changement fait ailleurs pendant la saisie : signalé dès la relecture
function conflictText(id) {
    const cur = current(id)
    if (!cur || same(cur, edit.base)) return null
    const c = changes(id, edit.base, cur)
    return c.length ? c.map(([l, a, z]) => `${l} ${a} → ${z}`).join(' · ') : 'réglage changé'
}
watch(D, () => {
    if (edit.id && !edit.conflict) edit.conflict = conflictText(edit.id)
})
function resumeWithNew() {
    const id = edit.id
    const cur = current(id)
    Object.assign(edit, { base: JSON.parse(JSON.stringify(cur)), draft: toDraft(id, cur), conflict: null })
}
const editOn = (id) => edit.id === id
// Autre bloc en saisie : dans la même vue, le bloc ouvert se voit (raison en infobulle du bouton) ; dans une autre vue, elle est écrite
const editBlocked = (id) => (edit.id && edit.id !== id && B[edit.id].view !== view.value ? `${B[edit.id].name} en cours de modification` : null)
const editTip = (id) => (edit.id && edit.id !== id ? `${B[edit.id].name} en cours de modification` : undefined)

function payload(id, n) {
    const b = B[id]
    if (b.kind === 'tel') {
        const p = Object.fromEntries(b.keys.filter((k) => edit.base[k] !== n[k]).map((k) => [k, n[k]]))
        if (b.carriers && !same(edit.base.forced_wait_by_carrier, n.forced_wait_by_carrier)) p.forced_wait_by_carrier = n.forced_wait_by_carrier
        return ['PUT', '/data/telephony/settings', p]
    }
    if (b.kind === 'hours') return ['PUT', '/data/telephony/settings', { opening_hours: n }]
    if (b.kind === 'welcome') return ['PUT', '/data/sip/welcome', n]
    if (id === 'internal') return ['PUT', '/data/sip/playlist', { sounds: n }]
    return ['PUT', '/data/sip/welcome', { [id === 'transfer' ? 'transfer_announcement' : id]: n }]
}
function confirmFor(id, rows, n) {
    const p = n
    if (id === 'repartition') {
        const onlyPart = rows.length === 1 && edit.base.selfhosted_percent !== p.selfhosted_percent
        return {
            title: 'Enregistrer la répartition ?', action: onlyPart ? `Passer à ${p.selfhosted_percent} %` : 'Enregistrer la répartition',
            // Sans fournisseur routable, la part est sans effet : la fenêtre dit la même chose que la rangée [O1]
            text: edit.base.selfhosted_percent !== p.selfhosted_percent
                ? [noRoutable.value ? "Aucun fournisseur n'est routable chez nous : ce réglage ne déplacera aucun numéro tant qu'un fournisseur ne le sera pas." : "Ne déplace pas les numéros déjà attribués : ils restent où ils sont jusqu'à la fin de leur attribution."]
                : ["S'applique tout de suite."],
        }
    }
    if (id === 'horaires') return { title: 'Enregistrer les horaires ?', action: 'Enregistrer les horaires', text: ["Notre serveur les applique d'ici 2 minutes. Hors horaires, l'appel est refusé sans décrocher ; un appel en cours n'est jamais coupé."] }
    if (id === 'attente') return { title: "Enregistrer l'attente forcée ?", action: "Enregistrer l'attente forcée", text: ['Sur notre serveur, pour les nouveaux appels, sauf les exceptions (liste noire, clients récents, opérateurs réglés à part).'] }
    if (id === 'exceptions') return { title: 'Enregistrer les exceptions ?', action: 'Enregistrer les exceptions', text: ['Sur notre serveur, pour les nouveaux appels.'] }
    if (id === 'ia') return p.ai_daily_calls ? { title: "Changer le test de l'agent IA ?", action: `Passer à ${nf(p.ai_daily_calls)} appels / jour`, text: ["Appels de notre serveur envoyés à l'agent IA, jamais ceux sans attente forcée (liste noire, clients récents). Sans réponse en 5 s, un agent prend l'appel."] } : { title: "Arrêter le test de l'agent IA ?", action: 'Arrêter le test', text: ["Plus aucun appel n'est envoyé à l'agent IA."] }
    return null
}
async function save() {
    if (!canSave.value) return
    const id = edit.id
    // Relecture sans cache des sources du bloc : un changement fait ailleurs arrête l'envoi
    sending.value = true
    const ok = await load(FRESH[B[id].kind])
    sending.value = false
    if (!ok) return say('Impossible de vérifier les réglages actuels : rien n\'est enregistré. Réessayez.', 'error')
    edit.conflict = conflictText(id)
    if (edit.conflict) return
    const rows = editChanges.value
    const n = editNorm.value
    const go = async () => {
        // Relu de nouveau juste avant l'envoi : la confirmation a pu rester ouverte plusieurs minutes [A11]
        if (c) {
            if (!(await load(FRESH[B[id].kind]))) throw new Error('Impossible de vérifier les réglages actuels : rien n\'est enregistré. Réessayez.')
            edit.conflict = conflictText(id)
            if (edit.conflict) throw new Error('Modifié par quelqu\'un d\'autre entre-temps : rien n\'est enregistré.')
        }
        const [method, url, body] = payload(id, n)
        await send(method, url, body)
        if (B[id].kind === 'hours') markOpeningHoursSaved()
        cancelEdit()
        say(rows.length === 1 ? `${rows[0][0]} : ${rows[0][2]}` : `${B[id].name} : enregistré`)
        await load(FRESH[B[id].kind])
    }
    const c = B[id].confirm ? confirmFor(id, rows, n) : null
    if (c) openConfirm({ ...c, rows, run: go })
    else {
        sending.value = true
        try {
            await go()
        } catch (e) {
            say(e.message, 'error')
        } finally {
            sending.value = false
        }
    }
}

// Listes en saisie : monter, descendre, retirer, glisser
const move = (i, by) => {
    const l = edit.draft.list
    const j = i + by
    if (j < 0 || j >= l.length) return
    ;[l[i], l[j]] = [l[j], l[i]]
}
const dragFrom = ref(null)
function onDrop(i) {
    const l = edit.draft.list
    if (dragFrom.value == null || dragFrom.value === i) return
    const [x] = l.splice(dragFrom.value, 1)
    l.splice(i, 0, x)
    dragFrom.value = null
}
// Opérateurs proposés : vus en 30 j (avec leur nombre d'appels), puis les codes connus, puis « Autre code… »
const carrierOptions = computed(() => {
    const seen = D.value?.carriers ?? []
    const counts = Object.fromEntries(seen.map((c) => [c.code, c.calls]))
    const codes = [...seen.map((c) => c.code), ...Object.keys(CARRIERS).filter((c) => !(c in counts))]
    return [...codes.map((code) => ({ value: code, label: counts[code] ? `${carrierName(code)} · ${nf(counts[code])} appels / 30 j` : carrierName(code) })), { value: '__other', label: 'Autre code…' }]
})
function pickCarrier(row, v) {
    row.custom = v === '__other'
    row.code = row.custom ? '' : v
}
function addCarrier() {
    edit.draft.rows.push({ code: '', min: String(welcome.value?.wait_min ?? 0), max: String(welcome.value?.wait_max ?? 0), custom: false })
}

// ─── Ajout d'un son (depuis la saisie d'une liste) : envoi par morceaux de 512 Ko, puis conversion sur notre serveur ─
const CHUNK = 512 * 1024
const snd = reactive({ open: false, mode: 'upload', file: null, name: '', existing: null, progress: null, converting: false, error: '', busy: false, abandon: false })
const addable = computed(() => (edit.id && B[edit.id].kind === 'list' ? sounds.value.filter((s) => !edit.draft.list.includes(s.name)) : []))
function openSound() {
    Object.assign(snd, { open: true, mode: 'upload', file: null, name: '', existing: addable.value[0]?.name ?? null, progress: null, converting: false, error: '', busy: false, abandon: false })
}
let uploadAborted = false
async function upload(file, name) {
    if (file.size > 50 * 1024 * 1024) throw new Error('Fichier trop gros : 50 Mo au plus.')
    const id = crypto.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`
    const total = Math.max(1, Math.ceil(file.size / CHUNK))
    for (let i = 0; i < total; i++) {
        if (uploadAborted) throw new Error('Envoi abandonné.')
        const f = new FormData()
        f.append('upload_id', id)
        f.append('index', i)
        f.append('total', total)
        f.append('filename', file.name)
        if (name) f.append('name', name)
        f.append('chunk', file.slice(i * CHUNK, (i + 1) * CHUNK), file.name)
        try {
            await send('POST', '/data/sip/sounds/chunk', f)
        } catch (e) {
            throw new Error(`Envoi interrompu au morceau ${i + 1} sur ${total}. Erreur : ${e.message}`)
        }
        snd.progress = (i + 1) / total
    }
    snd.converting = true
    for (;;) {
        await new Promise((r) => setTimeout(r, 1000))
        const res = await fetch(`/data/sip/sounds/chunk/${id}`, { headers: { Accept: 'application/json' } })
        if (res.status === 202) continue
        const json = await res.json().catch(() => ({}))
        if (!res.ok) throw new Error(json.message || json.error || `Erreur HTTP ${res.status}`)
        return json.sound.name
    }
}
async function addSound() {
    snd.error = ''
    if (snd.mode === 'existing') {
        if (!snd.existing) return
        edit.draft.list.push(snd.existing)
        snd.open = false
        return
    }
    if (!snd.file) return
    snd.busy = true
    uploadAborted = false
    snd.progress = 0
    try {
        const name = await upload(snd.file, snd.name.trim())
        await load('sounds')
        if (edit.id && B[edit.id].kind === 'list') edit.draft.list.push(name)
        snd.open = false
        say(`${name} envoyé : il sera joué après l'enregistrement de la liste`)
    } catch (e) {
        snd.error = e.message
    } finally {
        Object.assign(snd, { busy: false, progress: null, converting: false })
    }
}
// Fermer pendant l'envoi : « Abandonner l'envoi ? » dans la fenêtre
const sndGuard = () => {
    if (!snd.busy) return true
    snd.abandon = true
    return false
}
watch(() => snd.open, (o, was) => {
    if (!o && was && snd.busy && !snd.abandon) {
        snd.open = true
        snd.abandon = true
    }
})
function abandonUpload() {
    uploadAborted = true
    Object.assign(snd, { open: false, abandon: false })
}

// ─── Confirmation et retours d'action ────────────────────────────────────────────────────────────────────────
const cf = reactive({ open: false, title: '', text: [], action: '', danger: false, rows: [], run: null, busy: false })
function openConfirm(o) {
    Object.assign(cf, { open: true, text: [], rows: [], danger: false, busy: false, ...o })
}
async function runConfirm() {
    cf.busy = true
    sending.value = true
    try {
        await cf.run()
        cf.open = false
    } catch (e) {
        cf.open = false
        say(e.message, 'error')
    } finally {
        cf.busy = false
        sending.value = false
    }
}
const msg = reactive({ text: '', tone: 'ok' })
let msgTimer = null
function say(text, tone = 'ok') {
    Object.assign(msg, { text, tone })
    clearTimeout(msgTimer)
    if (tone === 'ok') msgTimer = setTimeout(() => (msg.text = ''), 8000)
}

// Saisie non enregistrée : changer de vue, quitter la page ou fermer l'onglet
function askAbandon(then) {
    openConfirm({ title: 'Abandonner les modifications ?', text: [`${B[edit.id].name} : vos changements ne sont pas enregistrés.`], action: 'Abandonner', danger: true, run: async () => { cancelEdit(); then() } })
}
const onUnload = (e) => {
    if (dirty.value) {
        e.preventDefault()
        e.returnValue = ''
    }
}
let offRouter = null
onMounted(() => {
    window.addEventListener('beforeunload', onUnload)
    offRouter = router.on('before', (e) => {
        if (!dirty.value || e.detail.visit.method !== 'get') return
        const url = e.detail.visit.url.href
        askAbandon(() => router.visit(url))
        return false
    })
})
onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', onUnload)
    offRouter?.()
})

// ─── États pour ui:check et ui:shots (hors production) : rien n'est envoyé, tout est simulé dans la page ─────────
if (import.meta.env.DEV) {
    const until = async (f) => { for (let i = 0; i < 200 && !f(); i++) await new Promise((r) => setTimeout(r, 100)) }
    const ready = () => until(() => D.value)
    const mut = (fn) => { frozen = true; const x = JSON.parse(JSON.stringify(D.value)); fn(x); D.value = x }
    const iso = (msAgo) => new Date(Date.now() - msAgo).toISOString()
    const sOk = (k, data) => (x) => { x.sip[k] = { ok: true, status: 200, data, error: null } }
    const LONG = 'annonce-accueil-fetes-de-fin-annee-2026-version-longue-a1b2c3'
    const COMMON = {
        chargement: async () => { await ready(); frozen = true; D.value = null; loadedAt.value = null; loadError.value = null },
        erreur: async () => { await ready(); frozen = true; D.value = null; loadedAt.value = null; loadError.value = 'erreur 500' },
        'erreur-illisible': async () => { await ready(); frozen = true; D.value = null; loadedAt.value = null; loadError.value = 'réponse illisible du serveur' },
        'non-configure': async () => { await ready(); mut((x) => { x.sip = null }) },
        'erreur-telephonie': async () => { await ready(); mut((x) => { x.tel = { ok: false, error: 'Impossible de joindre le serveur des réglages de téléphonie.' } }) },
        'actualisation-figee': async () => { await ready(); frozen = true; loadedAt.value = Date.now() - 62000 },
        'alerte-autre-vue': async () => { await ready(); mut((x) => { if (view.value === 'trafic') x.tel.data.regulator.last_run.at = iso(3600000); else x.tel.data.voxnode_health = { state: 'down', down_since: iso(2 * 60000 + 5000), up_since: null, auto_disabled_at: null } }) },
        'retour-ok': async () => { await ready(); say('Part des nouveaux numéros chez nous : 50 %') },
        'retour-erreur': async () => { await ready(); say("Impossible de couper Voxnode tant que notre serveur est désactivé : activez-le d'abord.", 'error') },
    }
    // La fonction peut être asynchrone (save() relit avant d'ouvrir la confirmation) : attendue avant la capture [O9]
    const editState = (id, fn) => async () => { await ready(); frozen = true; startEdit(id); await nextTick(); await fn?.() }
    const BY_VIEW = {
        trafic: {
            'notre-serveur-desactive': () => mut((x) => { x.tel.data.settings.selfhosted_enabled = false }),
            'notre-serveur-en-panne': () => mut((x) => { x.tel.data.available.selfhosted = false; x.tel.data.health.state = 'down'; x.tel.data.health.last_ok_at = iso(7 * 60000) }),
            'voxnode-ne-repond-plus': () => mut((x) => { x.tel.data.voxnode_health = { state: 'down', down_since: iso(2 * 60000 + 5000), up_since: null, auto_disabled_at: null } }),
            'voxnode-ne-repond-plus-auto-coupee': () => mut((x) => { x.tel.data.settings.voxnode_auto_off = false; x.tel.data.voxnode_health = { state: 'down', down_since: iso(6 * 60000), up_since: null, auto_disabled_at: null } }),
            'voxnode-desactive': () => mut((x) => { x.tel.data.settings.voxnode_manual_off = true; x.updated.voxnode_manual_off = Math.round(Date.now() / 1000) - 5400 }),
            'voxnode-desactive-auto': () => mut((x) => { const t = Date.now() - 20 * 60000; x.tel.data.settings.voxnode_manual_off = true; x.updated.voxnode_manual_off = Math.round(t / 1000); x.tel.data.voxnode_health = { state: 'up', down_since: null, up_since: iso(4 * 60000), auto_disabled_at: new Date(t).toISOString() } }),
            'voxnode-desactive-auto-toujours': () => mut((x) => { const t = Date.now() - 20 * 60000; x.tel.data.settings.voxnode_manual_off = true; x.updated.voxnode_manual_off = Math.round(t / 1000); x.tel.data.voxnode_health = { state: 'down', down_since: iso(23 * 60000), up_since: null, auto_disabled_at: new Date(t).toISOString() } }),
            'desactivation-impossible': () => mut((x) => { x.tel.data.settings.selfhosted_enabled = false }),
            'bascule-en-cours': () => { frozen = true; pending.value = 'vox-off' },
            'confirmer-desactiver-notre-serveur': () => { frozen = true; askPlatform('our-off') },
            'confirmer-desactiver-voxnode': () => { frozen = true; askPlatform('vox-off') },
            'confirmer-desactiver-voxnode-fournisseurs-routables': () => { mut((x) => { x.providers = [{ id: 1, name: 'NeoEditions' }, { id: 2, name: 'EvenMedia' }, { id: 3, name: 'Boris Even' }] }); askPlatform('vox-off') },
            'voxnode-desactive-fournisseurs-routables': () => mut((x) => { x.providers = [{ id: 1, name: 'NeoEditions' }]; x.tel.data.settings.voxnode_manual_off = true; x.updated.voxnode_manual_off = Math.round(Date.now() / 1000) - 5400 }),
            'confirmer-desactiver-voxnode-serveur-en-panne': () => { mut((x) => { x.tel.data.available.selfhosted = false; x.tel.data.health.state = 'down' }); askPlatform('vox-off') },
            'ligne-marques-injoignable': () => mut((x) => { x.sip.health.data.trunks['voxnode-trunk'] = 'Unavail'; x.tel.data.trunk_health = { state: 'down', down_since: iso(12 * 60000) } }),
            'transferts-service-interne': () => mut((x) => { x.tel.data.settings.selfhosted_transfers_internal = true }),
            'confirmer-transferts': () => { frozen = true; askTransfers() },
            'sans-fournisseur-routable': () => mut((x) => { x.providers = [] }),
            'fournisseurs-routables': () => mut((x) => { x.providers = [{ id: 1, name: 'Fournisseur A' }] }),
            'saisie-repartition': editState('repartition', () => { edit.draft.selfhosted_percent = '50'; edit.draft.voxnode_auto_on = true }),
            'saisie-erreur': editState('repartition', () => { edit.draft.selfhosted_percent = '120' }),
            'confirmer-repartition': editState('repartition', async () => { edit.draft.selfhosted_percent = '50'; await save() }),
            'confirmer-repartition-fournisseurs-routables': async () => { await ready(); mut((x) => { x.providers = [{ id: 1, name: 'NeoEditions' }] }); startEdit('repartition'); await nextTick(); edit.draft.selfhosted_percent = '50'; await save() },
            envoi: editState('repartition', () => { edit.draft.selfhosted_percent = '50'; sending.value = true }),
            conflit: editState('repartition', () => { edit.draft.selfhosted_percent = '50'; mut((x) => { x.tel.data.settings.selfhosted_percent = 60 }) }),
            'modifier-indisponible': editState('regulateur'),
        },
        horaires: {
            'aujourdhui-ferme': () => mut((x) => { x.tel.data.settings.opening_hours[today] = null; if (x.sip?.['opening-hours']?.data) x.sip['opening-hours'].data.days[today] = null }),
            saisie: editState('horaires', () => { edit.draft.saturday.on = false; edit.draft.friday.close = '21:00' }),
            'saisie-erreur': editState('horaires', () => { edit.draft.monday.open = '20:30' }),
            confirmer: editState('horaires', async () => { edit.draft.saturday.on = false; await save() }),
            conflit: editState('horaires', () => { edit.draft.friday.close = '21:00'; mut((x) => { x.tel.data.settings.opening_hours.monday = { open: '09:00', close: '20:00' } }) }),
            'copie-en-cours': () => { markOpeningHoursSaved(); mut((x) => { x.sip['opening-hours'].data.days.monday = { open: '09:00', close: '20:00' } }) },
            'copie-differente': () => mut((x) => { x.sip['opening-hours'].data.days.monday = { open: '09:00', close: '20:00' } }),
            'copie-jamais-recue': () => mut((x) => { x.sip['opening-hours'].data.days = null }),
            'copie-non-relue': () => mut((x) => { x.sip['opening-hours'].data.fetched_at = Math.round(Date.now() / 1000) - 3600 }),
        },
        accueil: {
            'listes-vides': () => mut((x) => { Object.assign(x.sip.welcome.data, { intro: [], hold: [], transfer_announcement: [] }); x.sip.sounds.data.playlist = [] }),
            'listes-pleines': () => mut((x) => { x.sip.sounds.data.sounds.push({ name: LONG, size: 712000, duration: 42.4, modified: iso(86400000) }); Object.assign(x.sip.welcome.data, { intro: [LONG, 'placeholder'], transfer_announcement: ['placeholder'] }) }),
            ecoute: () => playSound(listOf('hold')?.[0] ?? sounds.value[0]?.name),
            'saisie-liste': editState('hold', () => { edit.draft.list.unshift('placeholder') }),
            'ajout-son': editState('hold', () => openSound()),
            'ajout-son-existant': editState('hold', () => { openSound(); snd.mode = 'existing' }),
            'ajout-envoi': editState('hold', () => { openSound(); Object.assign(snd, { file: { name: 'annonce-noel.mp3', size: 6.1e6 }, busy: true, progress: 0.45 }) }),
            'ajout-conversion': editState('hold', () => { openSound(); Object.assign(snd, { file: { name: 'annonce-noel.mp3', size: 6.1e6 }, busy: true, progress: 1, converting: true }) }),
            'ajout-erreur': editState('hold', () => { openSound(); Object.assign(snd, { file: { name: 'annonce-noel.mp3', size: 6.1e6 }, error: 'Envoi interrompu au morceau 3 sur 12. Erreur : Erreur HTTP 502' }) }),
            'ajout-abandon': editState('hold', () => { openSound(); Object.assign(snd, { file: { name: 'annonce-noel.mp3', size: 6.1e6 }, busy: true, progress: 0.45, abandon: true }) }),
            'saisie-attente': editState('attente', () => { edit.draft.wait_min = '60'; edit.draft.wait_max = '90' }),
            'confirmer-attente': editState('attente', async () => { edit.draft.wait_min = '60'; edit.draft.wait_max = '90'; await save() }),
            'operateurs-regles': () => mut((x) => { x.tel.data.settings.forced_wait_by_carrier = { FRTE: { min: 60, max: 90 }, ORRU: { min: 0, max: 0 }, SFR0: { min: 120, max: 150 } } }),
            'saisie-exceptions': async () => { await ready(); mut((x) => { x.tel.data.settings.forced_wait_by_carrier = { FRTE: { min: 60, max: 90 }, ORRU: { min: 0, max: 0 } } }); startEdit('exceptions'); await nextTick(); addCarrier(); edit.draft.rows[2].code = 'SFR0' },
            'saisie-exceptions-erreur': async () => { await ready(); mut((x) => { x.tel.data.settings.forced_wait_by_carrier = { FRTE: { min: 60, max: 90 } } }); startEdit('exceptions'); await nextTick(); addCarrier(); edit.draft.rows[1].code = 'FRTE' },
            'ia-active': () => mut((x) => { x.tel.data.settings.ai_daily_calls = 40; x.ai_today = 12 }),
            'confirmer-ia': editState('ia', async () => { edit.draft.ai_daily_calls = '40'; await save() }),
            'transferts-service-interne': () => mut((x) => { x.tel.data.settings.selfhosted_transfers_internal = true }),
            'sans-message-avant-transfert': () => mut((x) => { delete x.sip.welcome.data.transfer_announcement }),
            'sons-inutilises-indisponibles': () => mut((x) => { x.sip.welcome = { ok: false, status: 0, error: 'API injoignable' } }),
            'confirmer-suppression': () => { frozen = true; askDeleteSound(unused.value[0]?.name ?? 'placeholder') },
            'suppression-refusee': () => { frozen = true; say("Ce son est maintenant dans l'audio d'attente : il n'est pas supprimé.", 'error') },
            conflit: editState('hold', () => { edit.draft.list.unshift('placeholder'); mut((x) => { x.sip.welcome.data.hold = [] }) }),
        },
        agents: {
            'regulateur-arrete': () => mut((x) => { x.tel.data.regulator.last_run.at = iso(3 * 3600000) }),
            saisie: editState('regulateur', () => { edit.draft.regulator_wait_seconds = '30' }),
            'saisie-erreur': editState('regulateur', () => { edit.draft.regulator_max_moves = '0' }),
            conflit: editState('pauses', () => { edit.draft.break_advice_ok_margin = '3'; mut((x) => { x.tel.data.settings.break_advice_ok_margin = 4 }) }),
            'modes-tous-automatiques': () => mut((x) => { x.tel.data.pinned = [] }),
            'modes-nombreux': () => mut((x) => { x.tel.data.pinned = [...Array(12)].map((_, i) => ({ username: `prepose${String(900 + i)}`, pin: i % 3 ? 'voxnode' : 'selfhosted' })) }),
        },
        fournisseurs: {
            'ajout-ip': () => { frozen = true; openIp(); ipDlg.value = '203.0.113.0/24' },
            'ajout-ip-voxnode': () => { frozen = true; openIp(); ipDlg.value = '13.36.0.0/16' },
            'ajout-ip-invalide': () => { frozen = true; openIp(); ipDlg.value = '203.0.113.300' },
            'ajout-ip-doublon': () => { frozen = true; openIp(); ipDlg.value = ips.value[0] ?? '1.2.3.4' },
            'confirmer-retrait': () => { frozen = true; askRemoveIp(ips.value[0] ?? '1.2.3.4') },
            'liste-erreur': () => mut((x) => { x.sip['trusted-ips'] = { ok: false, status: 0, error: 'API injoignable' } }),
            'liste-vide': () => mut((x) => { x.sip['trusted-ips'].data.ips = [] }),
            'sans-fournisseur-routable': () => mut((x) => { x.providers = [] }),
        },
        serveur: {
            'disque-bas': () => mut((x) => { const h = x.sip.health.data; h.disk_root_free = 3.2e9; h.disk_root_used = h.disk_root_total - 3.2e9 }),
            'cloud-non-recalcule': () => mut((x) => { x.sip.health.data.s3_usage.computed_at = Math.round(Date.now() / 1000) - 31 * 3600 }),
            'donnees-absentes': () => mut((x) => { const h = x.sip.health.data; delete h.data_usage; delete h.s3_usage; delete h.uptime_seconds; delete h.version }),
            'health-erreur': () => mut((x) => { x.sip.health = { ok: false, status: 0, error: 'API injoignable' } }),
        },
    }
    const names = computed(() => [...Object.keys(COMMON), ...Object.keys(BY_VIEW[view.value])])
    watch(names, (n) => { window.__uiStates = n }, { immediate: true })
    window.__uiSetState = async (name) => {
        const f = COMMON[name] ?? BY_VIEW[view.value][name]
        if (!f) throw new Error(`état inconnu : ${name}`)
        await ready()
        await f()
        await nextTick()
        await new Promise((r) => setTimeout(r, 50))
    }
    onBeforeUnmount(() => { delete window.__uiStates; delete window.__uiSetState })
}
</script>

<template>
    <Head title="Serveur SIP" />
    <AppLayout>
        <div class="ui-page sv-page">
            <div class="ui-head">
                <h1 class="ui-h1">Serveur SIP</h1>
                <div class="ui-head-aside">
                    <span v-if="fresh && D" class="sv-fresh" :class="fresh.bad && 'ui-neg'">{{ fresh.text }}</span>
                </div>
            </div>

            <div class="sv-top">
                <div ref="viewsEl" class="ui-seg ui-views" role="tablist" aria-label="Vues">
                    <button v-for="[k, l] in VIEWS" :key="k" type="button" role="tab" :aria-selected="view === k" :class="view === k && 'on'" :aria-label="problems[k].length ? `${l} : ${problems[k].join(', ')}` : l" @click="setView(k)">
                        {{ l }}<span v-if="problems[k].length" class="n bad">{{ problems[k].length }}</span>
                    </button>
                </div>
                <!-- Problème d'une autre vue : message qui reste en place (Notice), action pour y aller [D3, N13] -->
                <Notice v-for="p in otherProblems" :key="p.k + p.t" tone="error" :text="p.t" :action="`Voir ${p.l}`" :closable="false" @act="setView(p.k)" />
            </div>

            <Notice v-if="loadError && !D" tone="error" :text="`Impossible de charger les réglages du serveur SIP : ${loadError}.`" action="Réessayer" :closable="false" @act="load()" @close="loadError = null" />

            <!-- Premier chargement -->
            <template v-else-if="!D">
                <section v-for="n in 3" :key="n" class="ui-block">
                    <div class="ui-sec"><div class="ui-sk" style="width: 180px" /></div>
                    <div class="ui-card pad"><div v-for="r in 4" :key="r" class="ui-sk" /></div>
                </section>
            </template>

            <template v-else>
                <Notice v-if="!sip" tone="error" text="Le lien avec notre serveur n'est pas configuré (SIP_API_URL, SIP_API_TOKEN) : seuls les réglages de voxnode118 s'affichent." :closable="false" />
                <Notice v-if="telR && !telR.ok && view !== 'fournisseurs' && view !== 'serveur'" tone="error" :text="`Impossible de lire les réglages de téléphonie. Erreur : ${telR.error}`" :closable="false" />

                <!-- ═══ Trafic ═══ -->
                <template v-if="view === 'trafic' && st">
                    <section class="ui-block">
                        <div class="ui-sec">
                            <h2 class="ui-h2">Plateformes</h2>
                            <span v-if="numbers" class="ui-sec-sub" title="Numéros attribués en ce moment, lus dans la base (même règle que le régulateur)">{{ plural(numbers.ours, 'numéro attribué', 'numéros attribués') }} chez nous · {{ nf(numbers.voxnode) }} chez Voxnode</span>
                            <div class="ui-sec-tools">
                                <button v-for="p in platforms" :key="p.key" type="button" class="ui-btn" :disabled="!!p.action.blocked || p.busy || sending" :title="p.action.blocked ? `Impossible : ${p.action.blocked}` : undefined" @click="p.action.go()">{{ p.action.label }}</button>
                            </div>
                        </div>
                        <div class="ui-card">
                            <table class="ui-table sv-pf">
                                <colgroup><col class="sv-c-name" /><col class="sv-c-state" /><col /></colgroup>
                                <thead><tr><th class="l">Plateforme</th><th class="l" title="Désactivé : à la main, ici. En panne : notre serveur actif mais indisponible, tout part chez Voxnode. Ne répond plus : le site de Voxnode ne répond plus">État</th><th class="l">Depuis</th></tr></thead>
                                <tbody>
                                    <tr v-for="p in platforms" :key="p.key" class="r-plain">
                                        <td class="l" :title="p.tip"><div class="v lbl"><span class="ui-pf" :class="p.pf" />{{ p.name }}</div><div v-if="pfHasD" class="d">&nbsp;</div></td>
                                        <td class="l"><div class="v" :class="[p.bad && 'ui-neg', p.busy && 'ui-muted']">{{ p.state }}</div><div v-if="pfHasD" class="d">{{ p.d || '\u00a0' }}</div></td>
                                        <td class="l" v-bind="nilCell(p.since ? when(p.since, true) : '—')" :title="p.since ? ago(p.since, now) : undefined"><div class="v">{{ p.since ? when(p.since, true) : '—' }}</div><div v-if="pfHasD" class="d">&nbsp;</div></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section class="ui-block">
                        <div class="ui-sec">
                            <h2 class="ui-h2">Transferts depuis notre serveur</h2>
                            <span v-if="modified(['selfhosted_transfers_internal'])" class="ui-sec-sub">{{ modified(['selfhosted_transfers_internal']) }}</span>
                            <div class="ui-sec-tools"><button type="button" class="ui-btn" :disabled="sending" @click="askTransfers">{{ transfersInternal ? 'Rétablir vers les marques…' : 'Tout envoyer au service interne…' }}</button></div>
                        </div>
                        <div class="ui-card pad">
                            <dl class="ui-facts stack" :style="lw">
                                <div><dt title="Ligne par laquelle notre serveur appelle les marques lors d'un transfert">Ligne vers les marques</dt><dd :class="!trunk && 'nil'"><span :class="trunk === 'Unavail' && 'ui-neg'">{{ trunk === 'Avail' ? 'Joignable' : trunk === 'Unavail' ? `Injoignable${tel?.trunk_health?.down_since ? ` depuis ${when(tel.trunk_health.down_since, true)}` : ''}` : '—' }}</span></dd></div>
                                <div>
                                    <dt :title="`Marque injoignable en ${I.transfer_ring_seconds} s, occupée ou qui refuse : service interne`">Envoyés vers</dt>
                                    <dd>{{ transfersInternal ? 'Le service interne, tous' : 'La marque choisie par l\'agent' }}<span v-if="transfersInternal && trunk === 'Avail'" class="ui-muted"> · la ligne vers les marques est joignable</span><span v-if="!transfersInternal && trunk === 'Unavail'" class="ui-muted"> · ligne injoignable : les transferts partent au service interne</span></dd>
                                </div>
                            </dl>
                        </div>
                    </section>

                    <section class="ui-block">
                        <div class="ui-sec">
                            <h2 class="ui-h2">Répartition</h2>
                            <span v-if="modified(B.repartition.keys)" class="ui-sec-sub">{{ modified(B.repartition.keys) }}</span>
                            <div class="ui-sec-tools">
                                <span v-if="editBlocked('repartition')" class="sv-why">{{ editBlocked('repartition') }}</span>
                                <button v-if="!editOn('repartition')" type="button" class="ui-btn" :disabled="!!edit.id" :title="editTip('repartition')" @click="startEdit('repartition')">Modifier</button>
                            </div>
                        </div>
                        <div class="ui-card pad" :class="editOn('repartition') && sending && 'ui-dim'">
                            <dl v-if="!editOn('repartition')" class="ui-facts stack" :style="lw">
                                <div><dt title="Part des nouveaux numéros des fournisseurs routables chez nous attribués à notre serveur, si un agent y est libre">Part des nouveaux numéros chez nous</dt><dd>{{ st.selfhosted_percent }} %<template v-if="noRoutable"><span class="ui-muted"> · sans effet : aucun fournisseur n'est routable chez nous · </span><a href="/suppliers" class="ui-more">Fiches des fournisseurs</a></template><span v-else-if="shareNow" class="ui-muted"> · {{ shareNow }}</span></dd></div>
                                <div><dt title="Minutes de bon fonctionnement de notre serveur avant de lui rendre des numéros">Retour après une panne de notre serveur</dt><dd>{{ st.pbx_recovery_minutes }} min de bon fonctionnement</dd></div>
                                <div v-if="failover"><dt title="Non modifiable ici. Un SMS part à chaque bascule">{{ failover.label }}</dt><dd>{{ failover.text }}</dd></div>
                                <div><dt title="Voxnode est en panne quand cc.voxnode.com ne répond plus. Un SMS d'alerte part à la panne et au retour">Désactivation automatique de Voxnode</dt><dd>{{ st.voxnode_auto_off ? `Oui · après ${st.voxnode_auto_off_minutes} min sans réponse` : 'Non' }}</dd></div>
                                <div><dt title="Seulement après une désactivation automatique. Sinon, le SMS vous prévient et vous le réactivez ici">Réactivation automatique de Voxnode</dt><dd>{{ st.voxnode_auto_on ? `Oui · après ${st.voxnode_auto_on_minutes} min de bon fonctionnement` : 'Non' }}</dd></div>
                            </dl>
                            <template v-else>
                                <Notice v-if="edit.conflict" tone="error" :text="`Modifié par quelqu'un d'autre pendant votre saisie : ${edit.conflict}`" action="Reprendre avec les nouvelles valeurs" :closable="false" @act="resumeWithNew" />
                                <div class="sv-form">
                                    <FormRow v-for="k in ['selfhosted_percent', 'pbx_recovery_minutes']" :key="k" :label="F[k].label" :hint="F[k].hint" :error="editErrors[k]" :for="`f-${k}`">
                                        <TextField :id="`f-${k}`" v-model="edit.draft[k]" :suffix="F[k].sfx" inputmode="numeric" width="110px" :invalid="!!editErrors[k]" />
                                    </FormRow>
                                    <!-- Même rangée qu'en lecture, à la même place, non modifiable ici [N12] -->
                                    <FormRow v-if="failover" :label="failover.label"><span class="sv-ro">{{ failover.text }}</span></FormRow>
                                    <FormRow v-for="[b, k] in [['voxnode_auto_off', 'voxnode_auto_off_minutes'], ['voxnode_auto_on', 'voxnode_auto_on_minutes']]" :key="b" :label="F[b].label" :hint="F[k].hint" :error="editErrors[k]">
                                        <div class="sv-inline"><Toggle v-model="edit.draft[b]">après</Toggle><TextField v-model="edit.draft[k]" suffix="min" inputmode="numeric" width="110px" :label="F[k].label" :disabled="!edit.draft[b]" :invalid="!!editErrors[k]" /></div>
                                    </FormRow>
                                </div>
                                <div class="sv-foot">
                                    <dl v-if="editChanges.length && !edit.conflict" class="ui-facts stack sv-review" :style="lw"><div v-for="[l, a, z] in editChanges" :key="l"><dt>{{ l }}</dt><dd><span class="ui-muted" :class="nw(a)">{{ a }}</span> <span :class="nw(z)">→ <strong>{{ z }}</strong></span></dd></div></dl>
                                    <span v-else class="sv-why">{{ edit.conflict ? 'Reprenez avec les nouvelles valeurs pour enregistrer' : 'Aucun changement' }}</span>
                                    <div class="sv-btns"><button type="button" class="ui-btn" :disabled="sending" @click="cancelEdit">Annuler</button><button type="button" class="ui-btn primary" :disabled="!canSave" @click="save">{{ sending ? 'Enregistrement…' : 'Enregistrer' }}</button></div>
                                </div>
                            </template>
                        </div>
                    </section>
                </template>

                <!-- ═══ Horaires ═══ -->
                <template v-else-if="view === 'horaires' && st">
                    <section class="ui-block">
                        <div class="ui-sec">
                            <h2 class="ui-h2" title="Heure de Paris, sur notre serveur seulement. Hors horaires, l'appel est refusé sans décrocher : il n'est pas facturé. Un appel en cours n'est jamais coupé">Horaires d'ouverture</h2>
                            <span class="ui-sec-sub">{{ [headline, !hoursProblem && hoursApplied ? 'appliqués par notre serveur' : null, modified(['opening_hours'])].filter(Boolean).join(' · ') }}</span>
                            <div class="ui-sec-tools">
                                <span v-if="editBlocked('horaires')" class="sv-why">{{ editBlocked('horaires') }}</span>
                                <button v-if="!editOn('horaires')" type="button" class="ui-btn" :disabled="!!edit.id || !hoursWanted" :title="editTip('horaires')" @click="startEdit('horaires')">Modifier</button>
                            </div>
                        </div>
                        <p v-if="hoursProblem && !editOn('horaires')" :class="hoursProblem.level === 'error' ? 'ui-neg' : 'ui-muted'" class="sv-line">{{ hoursProblem.text }}</p>
                        <div v-if="!editOn('horaires')" class="ui-card pad">
                            <dl class="ui-facts sv-hours" :style="lw">
                                <div v-for="[d, l] in DAYS" :key="d">
                                    <dt>{{ l }}</dt>
                                    <!-- Pastille après la valeur : la rangée reste d'une ligne au téléphone [N5] -->
                                    <dd><span :class="!hoursWanted?.[d] && 'ui-muted'">{{ dayText(hoursWanted?.[d]) }}</span><span v-if="hoursProblem && hoursApplied?.days && appliedDiffers(d)" class="ui-neg"> · notre serveur applique {{ dayText(hoursApplied.days[d]) }}</span><span v-if="d === today" class="ui-now">aujourd'hui</span></dd>
                                </div>
                            </dl>
                        </div>
                        <div v-else class="ui-card pad" :class="sending && 'ui-dim'">
                            <Notice v-if="edit.conflict" tone="error" :text="`Modifié par quelqu'un d'autre pendant votre saisie : ${edit.conflict}`" action="Reprendre avec les nouvelles valeurs" :closable="false" @act="resumeWithNew" />
                            <div class="sv-form">
                                <FormRow v-for="[d, l] in DAYS" :key="d" :label="l" :error="editErrors[d]">
                                    <div class="sv-inline">
                                        <Toggle v-model="edit.draft[d].on">{{ edit.draft[d].on ? 'Ouvert' : 'Fermé' }}</Toggle>
                                        <template v-if="edit.draft[d].on">
                                            <TextField v-model="edit.draft[d].open" type="time" width="110px" :label="`${l}, ouverture`" :invalid="!!editErrors[d]" />
                                            <span class="ui-muted">à</span>
                                            <TextField v-model="edit.draft[d].close" type="time" width="110px" :label="`${l}, fermeture`" :invalid="!!editErrors[d]" />
                                        </template>
                                    </div>
                                </FormRow>
                            </div>
                            <div class="sv-foot">
                                <dl v-if="editChanges.length && !edit.conflict" class="ui-facts stack sv-review" :style="lw"><div v-for="[l, a, z] in editChanges" :key="l"><dt>{{ l }}</dt><dd><span class="ui-muted" :class="nw(a)">{{ a }}</span> <span :class="nw(z)">→ <strong>{{ z }}</strong></span></dd></div></dl>
                                <span v-else class="sv-why">{{ edit.conflict ? 'Reprenez avec les nouvelles valeurs pour enregistrer' : 'Aucun changement' }}</span>
                                <div class="sv-btns"><button type="button" class="ui-btn" :disabled="sending" @click="cancelEdit">Annuler</button><button type="button" class="ui-btn primary" :disabled="!canSave" @click="save">{{ sending ? 'Enregistrement…' : 'Enregistrer' }}</button></div>
                            </div>
                        </div>
                    </section>
                </template>

                <!-- ═══ Accueil : dans l'ordre de l'appel ═══ -->
                <template v-else-if="view === 'accueil'">
                    <Notice v-if="sip && !welcome" tone="error" :text="`Impossible de lire l'accueil de notre serveur. Erreur : ${src('welcome')?.error ?? '—'}`" :closable="false" />

                    <template v-for="id in ['intro', 'attente', 'exceptions', 'hold', 'ia', 'transfer', 'internal']" :key="id">
                        <!-- Listes de sons -->
                        <section v-if="B[id].kind === 'list' && listOf(id) && (id !== 'transfer' || hasTransfer)" :id="`b-${id}`" class="ui-block">
                            <div class="ui-sec">
                                <h2 class="ui-h2" :title="LISTS[id].tip">{{ LISTS[id].title }}</h2>
                                <span class="ui-sec-sub">{{ listSub(id, rowsOf(id)) }}</span>
                                <div class="ui-sec-tools">
                                    <a v-if="id === 'transfer' && !editOn(id) && listOf(id)?.length" href="/brands?transfer_announcement=1" class="ui-more">Marques avec le message<ChevronRight :size="14" :stroke-width="2" /></a>
                                    <span v-if="editBlocked(id)" class="sv-why">{{ editBlocked(id) }}</span>
                                    <button v-if="editOn(id)" type="button" class="ui-btn" data-shot="ajout-son" @click="openSound">Ajouter un son</button>
                                    <button v-else type="button" class="ui-btn" :disabled="!!edit.id" :title="editTip(id)" @click="startEdit(id)">Modifier</button>
                                </div>
                            </div>
                            <div class="ui-card" :class="editOn(id) && sending && 'ui-dim'">
                                <Notice v-if="editOn(id) && edit.conflict" class="sv-in" tone="error" :text="`Modifié par quelqu'un d'autre pendant votre saisie : ${edit.conflict}`" action="Reprendre avec les nouvelles valeurs" :closable="false" @act="resumeWithNew" />
                                <!-- Téléphone : # · Son (durée et date en .d) · écoute en icône ; plus de colonne hors de l'écran [D3, N2, O10] -->
                                <ScrollBox>
                                    <table class="ui-table sv-snd" :class="narrow && 'ph'">
                                        <colgroup><col class="sv-c-n" /><col /><template v-if="!narrow"><col class="sv-c-dur" /><col class="sv-c-sent" /></template><col class="sv-c-a" :class="narrow && !editOn(id) && 'rd'" /></colgroup>
                                        <thead v-if="rowsOf(id).length || editOn(id)"><tr><th class="l">#</th><th class="l">Son</th><template v-if="!narrow"><th>Durée</th><th>Envoyé le</th></template><th class="l">Action</th></tr></thead>
                                        <tbody>
                                            <tr v-if="!rowsOf(id).length" class="r-plain"><td :colspan="narrow ? 3 : 5" class="l ui-muted sv-empty">{{ LISTS[id].empty }}</td></tr>
                                            <tr
                                                v-for="(n, i) in rowsOf(id)"
                                                :key="`${n}-${i}`"
                                                class="r-plain"
                                                :draggable="editOn(id) && !narrow"
                                                :class="editOn(id) && !narrow && 'sv-drag'"
                                                @dragstart="dragFrom = i"
                                                @dragover.prevent
                                                @drop="onDrop(i)"
                                            >
                                                <td class="l ui-muted">{{ i + 1 }}</td>
                                                <td class="l sv-name" :title="n">
                                                    <div class="v">{{ cut(n, editOn(id)) }}</div>
                                                    <div v-if="narrow" class="d">{{ sndDur(n) }} · {{ sndSent(n) }}</div>
                                                </td>
                                                <template v-if="!narrow">
                                                    <td v-bind="nilCell(sndDur(n))">{{ sndDur(n) }}</td>
                                                    <td v-bind="nilCell(sndSent(n))">{{ sndSent(n) }}</td>
                                                </template>
                                                <td class="l sv-act">
                                                    <template v-if="editOn(id)">
                                                        <button type="button" class="ui-btn icon sm" :aria-label="`Monter ${n}`" title="Monter" :disabled="i === 0" @click="move(i, -1)"><ArrowUp :size="13" :stroke-width="2.4" /></button>
                                                        <button type="button" class="ui-btn icon sm" :aria-label="`Descendre ${n}`" title="Descendre" :disabled="i === edit.draft.list.length - 1" @click="move(i, 1)"><ArrowDown :size="13" :stroke-width="2.4" /></button>
                                                        <button type="button" class="ui-btn icon sm" :aria-label="`Retirer ${n} de la liste`" title="Retirer de la liste" @click="edit.draft.list.splice(i, 1)"><X :size="13" :stroke-width="2.4" /></button>
                                                    </template>
                                                    <button v-else type="button" class="ui-btn icon sm" :class="isOn(n) && 'on'" :aria-label="isOn(n) ? `Pause ${n}` : `Écouter ${n}`" :title="isOn(n) ? 'Pause' : 'Écouter'" @click="playSound(n)"><Pause v-if="isOn(n)" :size="13" :stroke-width="2.4" /><Play v-else :size="13" :stroke-width="2.4" /></button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </ScrollBox>
                                <div v-if="editOn(id)" class="sv-foot sv-foot-t">
                                    <dl v-if="editChanges.length && !edit.conflict" class="ui-facts stack sv-review" :style="lw"><div><dt>Avant</dt><dd class="ui-muted">{{ editChanges[0][1] }}</dd></div><div><dt>Après</dt><dd><strong>{{ editChanges[0][2] }}</strong></dd></div></dl>
                                    <span v-else class="sv-why">{{ edit.conflict ? 'Reprenez avec les nouvelles valeurs pour enregistrer' : 'Aucun changement' }}</span>
                                    <div class="sv-btns"><button type="button" class="ui-btn" :disabled="sending" @click="cancelEdit">Annuler</button><button type="button" class="ui-btn primary" :disabled="!canSave" @click="save">{{ sending ? 'Enregistrement…' : 'Enregistrer' }}</button></div>
                                </div>
                            </div>
                        </section>

                        <!-- Attente forcée (serveur SIP : wait_min, wait_max) -->
                        <section v-else-if="id === 'attente' && welcome" class="ui-block">
                            <div class="ui-sec">
                                <h2 class="ui-h2" title="Avant d'entrer dans la file d'attente d'un agent. Ne s'applique pas chez Voxnode">Attente forcée</h2>
                                <span class="ui-sec-sub">sur notre serveur, {{ listOf('intro')?.length ? 'après l\'introduction' : 'dès le décroché' }}</span>
                                <div class="ui-sec-tools">
                                    <a v-if="!editOn(id)" href="/service" class="ui-more">Perdus pendant l'attente, dans Service<ChevronRight :size="14" :stroke-width="2" /></a>
                                    <span v-if="editBlocked(id)" class="sv-why">{{ editBlocked(id) }}</span>
                                    <button v-if="!editOn(id)" type="button" class="ui-btn" :disabled="!!edit.id" :title="editTip(id)" @click="startEdit(id)">Modifier</button>
                                </div>
                            </div>
                            <div class="ui-card pad" :class="editOn(id) && sending && 'ui-dim'">
                                <dl v-if="!editOn(id)" class="ui-facts stack" :style="lw">
                                    <div><dt title="Durée tirée au hasard entre les deux, à chaque appel ; sauf les exceptions ci-dessous">Attente de base</dt><dd>{{ welcome.wait_min === welcome.wait_max ? wait(welcome.wait_min) : `Entre ${wait(welcome.wait_min)} et ${wait(welcome.wait_max)}` }}</dd></div>
                                    <div v-if="avant"><dt title="Introduction puis attente forcée, avant d'entrer dans la file">Avant la file</dt><dd>{{ avant }}</dd></div>
                                </dl>
                                <template v-else>
                                    <Notice v-if="edit.conflict" tone="error" :text="`Modifié par quelqu'un d'autre pendant votre saisie : ${edit.conflict}`" action="Reprendre avec les nouvelles valeurs" :closable="false" @act="resumeWithNew" />
                                    <div class="sv-form">
                                        <FormRow v-for="k in ['wait_min', 'wait_max']" :key="k" :label="F[k].label" :hint="F[k].hint" :error="editErrors[k]" :for="`f-${k}`">
                                            <div class="sv-inline"><TextField :id="`f-${k}`" v-model="edit.draft[k]" suffix="s" inputmode="numeric" width="110px" :invalid="!!editErrors[k]" /><span v-if="!Number.isNaN(int(edit.draft[k]))" class="ui-muted">{{ wait(int(edit.draft[k])) }}</span></div>
                                        </FormRow>
                                    </div>
                                    <div class="sv-foot">
                                        <dl v-if="editChanges.length && !edit.conflict" class="ui-facts stack sv-review" :style="lw"><div v-for="[l, a, z] in editChanges" :key="l"><dt>{{ l }}</dt><dd><span class="ui-muted" :class="nw(a)">{{ a }}</span> <span :class="nw(z)">→ <strong>{{ z }}</strong></span></dd></div></dl>
                                        <span v-else class="sv-why">{{ edit.conflict ? 'Reprenez avec les nouvelles valeurs pour enregistrer' : 'Aucun changement' }}</span>
                                        <div class="sv-btns"><button type="button" class="ui-btn" :disabled="sending" @click="cancelEdit">Annuler</button><button type="button" class="ui-btn primary" :disabled="!canSave" @click="save">{{ sending ? 'Enregistrement…' : 'Enregistrer' }}</button></div>
                                    </div>
                                </template>
                            </div>
                        </section>

                        <!-- Exceptions (voxnode118 : prioritaires, opérateurs) -->
                        <section v-else-if="id === 'exceptions' && st" class="ui-block">
                            <div class="ui-sec">
                                <h2 class="ui-h2">Exceptions à l'attente forcée</h2>
                                <span v-if="modified(['priority_min_duration', 'priority_window_hours', 'forced_wait_by_carrier'])" class="ui-sec-sub">{{ modified(['priority_min_duration', 'priority_window_hours', 'forced_wait_by_carrier']) }}</span>
                                <div class="ui-sec-tools">
                                    <span v-if="editBlocked(id)" class="sv-why">{{ editBlocked(id) }}</span>
                                    <button v-if="!editOn(id)" type="button" class="ui-btn" :disabled="!!edit.id" :title="editTip(id)" @click="startEdit(id)">Modifier</button>
                                </div>
                            </div>
                            <div class="ui-card pad" :class="editOn(id) && sending && 'ui-dim'">
                                <template v-if="!editOn(id)">
                                    <dl class="ui-facts stack" :style="lw">
                                        <div><dt title="Ils n'ont pas d'attente forcée et passent en tête de file">Sans attente forcée</dt><dd>Appelants en liste noire · clients ayant eu un appel d'au moins {{ nf(st.priority_min_duration) }} s, attente comprise, dans les {{ nf(st.priority_window_hours) }} dernières heures</dd></div>
                                        <div><dt title="Opérateur trouvé au moment de l'appel, sinon celui de ses appels précédents ; inconnu : attente de base">Selon l'opérateur du client</dt><dd><span :class="!carrierRowsRead.length && 'ui-muted'">{{ carrierRowsRead.length ? plural(carrierRowsRead.length, 'opérateur réglé à part', 'opérateurs réglés à part') : 'Aucun opérateur réglé : tous les clients ont l\'attente de base' }}</span></dd></div>
                                    </dl>
                                    <table v-if="carrierRowsRead.length" class="ui-table sv-sub">
                                        <thead><tr><th class="l">Opérateur</th><th>Attente</th><th title="Appels des 30 derniers jours avec ce code opérateur, tests exclus">Appels 30 j</th></tr></thead>
                                        <tbody><tr v-for="r in carrierRowsRead" :key="r.code" class="r-plain"><td class="l">{{ carrierName(r.code) }}</td><td>{{ waitRange(r.w) }}</td><td :class="!r.calls && 'zero'">{{ r.calls ? nf(r.calls) : '—' }}</td></tr></tbody>
                                    </table>
                                </template>
                                <template v-else>
                                    <Notice v-if="edit.conflict" tone="error" :text="`Modifié par quelqu'un d'autre pendant votre saisie : ${edit.conflict}`" action="Reprendre avec les nouvelles valeurs" :closable="false" @act="resumeWithNew" />
                                    <div class="sv-form">
                                        <FormRow label="Sans attente forcée" hint="appelants en liste noire, et clients ayant eu un appel d'au moins … s (attente comprise) dans les … dernières heures" :error="editErrors.priority_min_duration || editErrors.priority_window_hours">
                                            <div class="sv-inline"><TextField v-model="edit.draft.priority_min_duration" suffix="s" inputmode="numeric" width="110px" label="Durée d'un appel précédent" :invalid="!!editErrors.priority_min_duration" /><span class="ui-muted">dans les</span><TextField v-model="edit.draft.priority_window_hours" suffix="h" inputmode="numeric" width="96px" label="Dans les dernières heures" :invalid="!!editErrors.priority_window_hours" /></div>
                                        </FormRow>
                                        <FormRow v-for="(r, i) in edit.draft.rows" :key="i" :label="i === 0 ? 'Selon l\'opérateur' : ''" :error="editErrors[`row${i}`]">
                                            <div class="sv-inline">
                                                <TextField v-if="r.custom" v-model="r.code" mono width="200px" placeholder="Code (ex. SFR0)" label="Code opérateur" :invalid="!!editErrors[`row${i}`]" />
                                                <SelectField v-else :model-value="r.code || null" :options="carrierOptions" placeholder="Choisir un opérateur" width="300px" label="Opérateur" :invalid="!!editErrors[`row${i}`]" @update:model-value="(v) => pickCarrier(r, v)" />
                                                <TextField v-model="r.min" suffix="s" inputmode="numeric" width="90px" label="Attente minimale" />
                                                <span class="ui-muted">à</span>
                                                <TextField v-model="r.max" suffix="s" inputmode="numeric" width="90px" label="Attente maximale" />
                                                <button type="button" class="ui-btn" @click="edit.draft.rows.splice(i, 1)">Retirer</button>
                                            </div>
                                        </FormRow>
                                        <FormRow :label="edit.draft.rows.length ? '' : 'Selon l\'opérateur'" :error="editErrors.rows" :hint="edit.draft.rows.length ? '' : 'aucun : tous les clients ont l\'attente de base'">
                                            <button type="button" class="ui-btn" :disabled="edit.draft.rows.length >= 50" @click="addCarrier">Ajouter un opérateur</button>
                                        </FormRow>
                                    </div>
                                    <div class="sv-foot">
                                        <dl v-if="editChanges.length && !edit.conflict" class="ui-facts stack sv-review" :style="lw"><div v-for="[l, a, z] in editChanges" :key="l"><dt>{{ l }}</dt><dd><span class="ui-muted" :class="nw(a)">{{ a }}</span> <span :class="nw(z)">→ <strong>{{ z }}</strong></span></dd></div></dl>
                                        <span v-else class="sv-why">{{ edit.conflict ? 'Reprenez avec les nouvelles valeurs pour enregistrer' : 'Aucun changement' }}</span>
                                        <div class="sv-btns"><button type="button" class="ui-btn" :disabled="sending" @click="cancelEdit">Annuler</button><button type="button" class="ui-btn primary" :disabled="!canSave" @click="save">{{ sending ? 'Enregistrement…' : 'Enregistrer' }}</button></div>
                                    </div>
                                </template>
                            </div>
                        </section>

                        <!-- Agent IA -->
                        <section v-else-if="id === 'ia' && st" class="ui-block">
                            <div class="ui-sec">
                                <h2 class="ui-h2">Agent IA</h2>
                                <span class="ui-sec-sub">{{ ['décroche à la place d\'un agent', modified(['ai_daily_calls'])].filter(Boolean).join(' · ') }}</span>
                                <div class="ui-sec-tools">
                                    <span v-if="editBlocked(id)" class="sv-why">{{ editBlocked(id) }}</span>
                                    <button v-if="!editOn(id)" type="button" class="ui-btn" :disabled="!!edit.id" :title="editTip(id)" @click="startEdit(id)">Modifier</button>
                                </div>
                            </div>
                            <div class="ui-card pad" :class="editOn(id) && sending && 'ui-dim'">
                                <dl v-if="!editOn(id)" class="ui-facts stack" :style="lw">
                                    <div><dt title="Appels de notre serveur envoyés à l'agent IA, jour de Paris, jamais ceux sans attente forcée (liste noire, clients récents). Le plafond compte les appels envoyés, y compris ceux qu'un agent reprend faute de réponse en 5 s ; le chiffre d'aujourd'hui ne compte que ceux que l'IA a pris">Test de l'agent IA</dt><dd>{{ st.ai_daily_calls ? `Au plus ${nf(st.ai_daily_calls)} appels envoyés par jour` : 'Arrêté' }}<span v-if="st.ai_daily_calls || D.ai_today" class="ui-muted"> · {{ plural(D.ai_today, 'appel pris', 'appels pris') }} par l'IA aujourd'hui</span></dd></div>
                                </dl>
                                <template v-else>
                                    <Notice v-if="edit.conflict" tone="error" :text="`Modifié par quelqu'un d'autre pendant votre saisie : ${edit.conflict}`" action="Reprendre avec les nouvelles valeurs" :closable="false" @act="resumeWithNew" />
                                    <div class="sv-form">
                                        <FormRow :label="F.ai_daily_calls.label" :hint="F.ai_daily_calls.hint" :error="editErrors.ai_daily_calls" for="f-ai">
                                            <TextField id="f-ai" v-model="edit.draft.ai_daily_calls" suffix="appels / jour" inputmode="numeric" width="190px" :invalid="!!editErrors.ai_daily_calls" />
                                        </FormRow>
                                    </div>
                                    <div class="sv-foot">
                                        <dl v-if="editChanges.length && !edit.conflict" class="ui-facts stack sv-review" :style="lw"><div v-for="[l, a, z] in editChanges" :key="l"><dt>{{ l }}</dt><dd><span class="ui-muted" :class="nw(a)">{{ a }}</span> <span :class="nw(z)">→ <strong>{{ z }}</strong></span></dd></div></dl>
                                        <span v-else class="sv-why">{{ edit.conflict ? 'Reprenez avec les nouvelles valeurs pour enregistrer' : 'Aucun changement' }}</span>
                                        <div class="sv-btns"><button type="button" class="ui-btn" :disabled="sending" @click="cancelEdit">Annuler</button><button type="button" class="ui-btn primary" :disabled="!canSave" @click="save">{{ sending ? 'Enregistrement…' : 'Enregistrer' }}</button></div>
                                    </div>
                                </template>
                            </div>
                        </section>
                    </template>

                    <!-- Sons inutilisés -->
                    <section v-if="unused.length" class="ui-block">
                        <div class="ui-sec"><h2 class="ui-h2">Sons inutilisés</h2><span class="ui-sec-sub">dans aucune liste · {{ plural(unused.length, 'son') }}</span></div>
                        <div class="ui-card">
                            <ScrollBox>
                                <table class="ui-table sv-snd" :class="narrow && 'ph'">
                                    <colgroup><col class="sv-c-n" /><col /><template v-if="!narrow"><col class="sv-c-dur" /><col class="sv-c-sent" /></template><col class="sv-c-a" :class="narrow && 'rd'" /></colgroup>
                                    <thead><tr><th class="l">#</th><th class="l">Son</th><template v-if="!narrow"><th>Durée</th><th>Envoyé le</th></template><th class="l">Action</th></tr></thead>
                                    <tbody>
                                        <tr v-for="(s, i) in unused" :key="s.name" class="r-plain">
                                            <td class="l ui-muted">{{ i + 1 }}</td>
                                            <td class="l sv-name" :title="s.name"><div class="v">{{ cut(s.name) }}</div><div v-if="narrow" class="d">{{ sndDur(s.name) }} · {{ sndSent(s.name) }}</div></td>
                                            <template v-if="!narrow">
                                                <td>{{ sndDur(s.name) }}</td>
                                                <td>{{ sndSent(s.name) }}</td>
                                            </template>
                                            <td class="l sv-act">
                                                <button type="button" class="ui-btn icon sm" :class="isOn(s.name) && 'on'" :aria-label="isOn(s.name) ? `Pause ${s.name}` : `Écouter ${s.name}`" :title="isOn(s.name) ? 'Pause' : 'Écouter'" @click="playSound(s.name)"><Pause v-if="isOn(s.name)" :size="13" :stroke-width="2.4" /><Play v-else :size="13" :stroke-width="2.4" /></button>
                                                <button type="button" class="ui-btn icon sm" :aria-label="`Supprimer ${s.name}…`" :title="`Supprimer ${s.name}…`" :disabled="sending" @click="askDeleteSound(s.name)"><Trash2 :size="13" :stroke-width="2.4" /></button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </ScrollBox>
                        </div>
                    </section>
                </template>

                <!-- ═══ Agents ═══ -->
                <template v-else-if="view === 'agents' && st">
                    <section class="ui-block">
                        <div class="ui-sec">
                            <h2 class="ui-h2" title="Déplace les agents entre notre serveur et Voxnode, selon où sont les numéros et les clients">Régulateur</h2>
                            <span class="ui-sec-sub">{{ ['toutes les 30 s', modified(B.regulateur.keys)].filter(Boolean).join(' · ') }}</span>
                            <div class="ui-sec-tools">
                                <a v-if="!editOn('regulateur')" href="/live" class="ui-more">Journal du régulateur, dans Live<ChevronRight :size="14" :stroke-width="2" /></a>
                                <span v-if="editBlocked('regulateur')" class="sv-why">{{ editBlocked('regulateur') }}</span>
                                <button v-if="!editOn('regulateur')" type="button" class="ui-btn" :disabled="!!edit.id" :title="editTip('regulateur')" @click="startEdit('regulateur')">Modifier</button>
                            </div>
                        </div>
                        <div class="ui-card pad" :class="editOn('regulateur') && sending && 'ui-dim'">
                            <dl v-if="!editOn('regulateur')" class="ui-facts stack" :style="lw">
                                <div v-if="tel.regulator_present"><dt>Dernière décision</dt><dd v-if="regStopped"><span class="ui-neg">Arrêté · {{ lastRun?.at ? `dernière décision ${when(lastRun.at, true)}` : 'aucune décision connue' }}</span></dd><dd v-else :title="lastRun.reason || undefined">{{ cap(ago(lastRun.at, now)) }}<span v-if="lastRunText" class="ui-muted"> · {{ lastRunText }}</span></dd></div>
                                <div v-for="k in B.regulateur.keys" :key="k"><dt :title="F[k].hint">{{ F[k].label }}</dt><dd>{{ F[k].fmt(st[k]) }}<span v-if="F[k].hint" class="ui-muted"> · {{ F[k].hint }}</span></dd></div>
                            </dl>
                            <template v-else>
                                <Notice v-if="edit.conflict" tone="error" :text="`Modifié par quelqu'un d'autre pendant votre saisie : ${edit.conflict}`" action="Reprendre avec les nouvelles valeurs" :closable="false" @act="resumeWithNew" />
                                <div class="sv-form">
                                    <FormRow v-for="k in B.regulateur.keys" :key="k" :label="F[k].label" :hint="F[k].hint" :error="editErrors[k]" :for="`f-${k}`">
                                        <TextField :id="`f-${k}`" v-model="edit.draft[k]" :suffix="F[k].sfx" inputmode="numeric" width="130px" :invalid="!!editErrors[k]" />
                                    </FormRow>
                                </div>
                                <div class="sv-foot">
                                    <dl v-if="editChanges.length && !edit.conflict" class="ui-facts stack sv-review" :style="lw"><div v-for="[l, a, z] in editChanges" :key="l"><dt>{{ l }}</dt><dd><span class="ui-muted" :class="nw(a)">{{ a }}</span> <span :class="nw(z)">→ <strong>{{ z }}</strong></span></dd></div></dl>
                                    <span v-else class="sv-why">{{ edit.conflict ? 'Reprenez avec les nouvelles valeurs pour enregistrer' : 'Aucun changement' }}</span>
                                    <div class="sv-btns"><button type="button" class="ui-btn" :disabled="sending" @click="cancelEdit">Annuler</button><button type="button" class="ui-btn primary" :disabled="!canSave" @click="save">{{ sending ? 'Enregistrement…' : 'Enregistrer' }}</button></div>
                                </div>
                            </template>
                        </div>
                    </section>

                    <section class="ui-block">
                        <div class="ui-sec">
                            <h2 class="ui-h2">Pauses et modes</h2>
                            <span v-if="modified(['break_advice_ok_margin'])" class="ui-sec-sub">{{ modified(['break_advice_ok_margin']) }}</span>
                            <div class="ui-sec-tools">
                                <template v-if="!editOn('pauses')">
                                    <a href="/live" class="ui-more">Pauses, dans Live<ChevronRight :size="14" :stroke-width="2" /></a>
                                    <a href="/live#modes" class="ui-more">Modes, dans Live<ChevronRight :size="14" :stroke-width="2" /></a>
                                </template>
                                <span v-if="editBlocked('pauses')" class="sv-why">{{ editBlocked('pauses') }}</span>
                                <button v-if="!editOn('pauses')" type="button" class="ui-btn" :disabled="!!edit.id" :title="editTip('pauses')" @click="startEdit('pauses')">Modifier</button>
                            </div>
                        </div>
                        <div class="ui-card pad" :class="editOn('pauses') && sending && 'ui-dim'">
                            <dl v-if="!editOn('pauses')" class="ui-facts stack" :style="lw">
                                <div><dt title="Affiché dans le bloc Pauses de Live">Marge pour « bon moment pour une pause »</dt><dd>{{ plural(st.break_advice_ok_margin, 'agent libre', 'agents libres') }} de plus que d'appelants en attente</dd></div>
                                <div><dt title="Agent forcé : toujours sur notre serveur ou toujours chez Voxnode, sans le régulateur ; même compte que Live">Mode des agents</dt><dd>{{ pinned.length ? `${plural(pinned.length, 'agent forcé', 'agents forcés')}, les autres automatiques` : 'Tous automatiques' }}</dd></div>
                                <div v-for="g in pinGroups" :key="g.pin"><dt>{{ g.label }}</dt><dd :title="g.names.length > PIN_LIST ? g.all : undefined">{{ g.text }}</dd></div>
                            </dl>
                            <template v-else>
                                <Notice v-if="edit.conflict" tone="error" :text="`Modifié par quelqu'un d'autre pendant votre saisie : ${edit.conflict}`" action="Reprendre avec les nouvelles valeurs" :closable="false" @act="resumeWithNew" />
                                <div class="sv-form">
                                    <FormRow :label="F.break_advice_ok_margin.label" :hint="F.break_advice_ok_margin.hint" :error="editErrors.break_advice_ok_margin" for="f-margin">
                                        <TextField id="f-margin" v-model="edit.draft.break_advice_ok_margin" suffix="agents" inputmode="numeric" width="130px" :invalid="!!editErrors.break_advice_ok_margin" />
                                    </FormRow>
                                </div>
                                <div class="sv-foot">
                                    <dl v-if="editChanges.length && !edit.conflict" class="ui-facts stack sv-review" :style="lw"><div v-for="[l, a, z] in editChanges" :key="l"><dt>{{ l }}</dt><dd><span class="ui-muted" :class="nw(a)">{{ a }}</span> <span :class="nw(z)">→ <strong>{{ z }}</strong></span></dd></div></dl>
                                    <span v-else class="sv-why">{{ edit.conflict ? 'Reprenez avec les nouvelles valeurs pour enregistrer' : 'Aucun changement' }}</span>
                                    <div class="sv-btns"><button type="button" class="ui-btn" :disabled="sending" @click="cancelEdit">Annuler</button><button type="button" class="ui-btn primary" :disabled="!canSave" @click="save">{{ sending ? 'Enregistrement…' : 'Enregistrer' }}</button></div>
                                </div>
                            </template>
                        </div>
                    </section>
                </template>

                <!-- ═══ Fournisseurs ═══ -->
                <template v-else-if="view === 'fournisseurs'">
                    <section class="ui-block">
                        <div class="ui-sec"><h2 class="ui-h2">Pour un nouveau fournisseur</h2></div>
                        <div class="ui-card pad">
                            <dl class="ui-facts stack" :style="lw">
                                <div><dt title="Adresse de notre serveur, à laquelle le fournisseur envoie ses appels">IP à lui donner</dt><dd><span class="ui-mono sv-mono">{{ I.selfhosted_ip }}</span><span class="sv-cp"><CopyButton :text="I.selfhosted_ip" label="Copier l'IP" /></span></dd></div>
                                <div><dt title="Seuls les numéros de ces fournisseurs peuvent arriver sur notre serveur (fiche de chaque fournisseur)">Fournisseurs routables chez nous</dt><dd><template v-if="D.providers?.length"><template v-for="(p, j) in D.providers" :key="p.name">{{ j ? ', ' : '' }}<EntityName kind="provider" :name="p.name" /></template></template><template v-else>Aucun</template> · <a href="/suppliers" class="ui-more">Fiches des fournisseurs</a></dd></div>
                            </dl>
                        </div>
                    </section>
                    <section class="ui-block">
                        <div class="ui-sec">
                            <h2 class="ui-h2" title="Seuls les appels venant de ces adresses arrivent sur notre serveur. Voxnode n'en fait pas partie : il ne nous envoie jamais d'appels">IP autorisées</h2>
                            <span v-if="ipsR?.ok" class="ui-sec-sub">{{ plural(ips.length, 'adresse') }}</span>
                            <div class="ui-sec-tools"><button type="button" class="ui-btn" data-shot="ajout-ip" :disabled="!sip" @click="openIp">Autoriser une IP</button></div>
                        </div>
                        <Notice v-if="ipsR && !ipsR.ok" tone="error" :text="`Impossible de lire la liste. Erreur : ${ipsR.error}`" :closable="false" />
                        <div v-else-if="ipsR" class="ui-card">
                            <table class="ui-table">
                                <colgroup><col class="sv-c-ip" /><col /></colgroup>
                                <thead v-if="ips.length"><tr><th class="l">IP</th><th class="l">Action</th></tr></thead>
                                <tbody>
                                    <tr v-if="!ips.length" class="r-plain"><td colspan="2" class="l ui-neg">Aucune IP autorisée : notre serveur ne reçoit aucun appel de fournisseur.</td></tr>
                                    <tr v-for="ip in ips" :key="ip" class="r-plain">
                                        <td class="l ui-mono">{{ ip }}</td>
                                        <td class="l sv-act"><button type="button" class="ui-btn icon sm" :aria-label="`Retirer ${ip}…`" :title="`Retirer ${ip}…`" :disabled="sending" @click="askRemoveIp(ip)"><Trash2 :size="13" :stroke-width="2.4" /></button></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </template>

                <!-- ═══ Serveur ═══ -->
                <template v-else-if="view === 'serveur'">
                    <Notice v-if="sip && !health" tone="error" :text="`Impossible de lire l'état de notre serveur. Erreur : ${src('health')?.error ?? '—'}`" :closable="false" />
                    <template v-if="health">
                        <section class="ui-block">
                            <div class="ui-sec"><h2 class="ui-h2">Stockage</h2><span v-if="narrow && storageNotes.length" class="ui-sec-sub"><template v-for="(n, i) in storageNotes" :key="i">{{ i ? ' · ' : '' }}<span :class="n.bad && 'ui-neg'">{{ n.t }}</span></template></span></div>
                            <!-- Une ligne par rangée (38 px) : nombre de fichiers dans sa colonne, précisions à la suite du libellé [D10, N8] ;
                                 « Utilisé % » à côté d'« Utilisé » [D13] -->
                            <!-- Téléphone : les précisions passent dans le sous-titre (rangées d'une ligne, libellés courts), fondu de défilement (ScrollBox) -->
                            <div class="ui-card">
                                <ScrollBox>
                                <table class="ui-table sv-st">
                                    <thead><tr><th class="l">Emplacement</th><th>Utilisé</th><th title="Part de l'espace total utilisée">Utilisé %</th><th>Libre</th><th>Total</th><th>Fichiers</th></tr></thead>
                                    <tbody>
                                        <template v-for="d in disks" :key="d.p">
                                            <tr class="r-plain">
                                                <td class="l"><span :class="d.p === 'disk_data' && usage && 'lbl'">{{ d.label }}</span><span v-if="!narrow && d.p === 'disk_data' && usage?.computed_at" class="ui-muted"> · détail calculé {{ at(usage.computed_at) }}</span></td>
                                                <td>{{ size(d.used) }}</td>
                                                <td :class="(d.pct == null || d.pct === 0) && 'zero'">{{ d.pct == null ? '—' : d.pct > 0 && d.pct < 0.05 ? '< 0,1 %' : pc1(d.pct) }}</td>
                                                <td :class="d.low && 'ui-neg'">{{ size(d.free) }}</td>
                                                <td :title="d.reserved > 0.05e9 ? `Dont ${size(d.reserved)} réservés au système : Libre + Utilisé = ${size(d.free + d.used)}` : undefined">{{ size(d.total) }}</td>
                                                <td class="zero">—</td>
                                            </tr>
                                            <template v-if="d.p === 'disk_data' && usage">
                                                <tr v-for="r in usageRows" :key="r.k" class="r-plain">
                                                    <td class="l in" :title="r.tip">{{ r.label }}<span v-if="r.sub && !narrow" class="ui-muted"> · {{ r.sub }}</span></td>
                                                    <td :class="!r.bytes && 'zero'">{{ r.bytes == null ? '—' : size(r.bytes) }}</td>
                                                    <td class="zero">—</td>
                                                    <td class="zero">—</td>
                                                    <td class="zero">—</td>
                                                    <td :class="!r.files && 'zero'">{{ r.files == null ? '—' : nf(r.files) }}</td>
                                                </tr>
                                            </template>
                                        </template>
                                        <tr v-if="cloud" class="r-plain">
                                            <td class="l" title="Enregistrements convertis en mp3, envoyés sur le stockage OVH puis effacés du disque ; écoute par un lien à jeton. Taille recalculée chaque jour à 05:17"><span>Cloud des enregistrements</span><span v-if="!narrow" :class="cloud.stale ? 'ui-neg' : 'ui-muted'"> · {{ cloud.age == null ? 'jamais calculé' : `calculé ${at(cloud.computed_at)}` }}</span></td>
                                            <td>{{ size(cloud.bytes) }}</td>
                                            <td class="zero">—</td>
                                            <td class="zero">—</td>
                                            <td class="zero">—</td>
                                            <td :class="!cloud.objects && 'zero'">{{ nf(cloud.objects ?? 0) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                                </ScrollBox>
                            </div>
                        </section>

                        <section class="ui-block">
                            <div class="ui-sec"><h2 class="ui-h2">Machine et adresses</h2><div class="ui-sec-tools"><a href="/live" class="ui-more">Pannes et redémarrages, dans Live<ChevronRight :size="14" :stroke-width="2" /></a></div></div>
                            <div class="ui-card pad">
                                <dl class="ui-facts stack" :style="lw">
                                    <div><dt>Adresse IP</dt><dd><span class="ui-mono sv-mono">{{ I.selfhosted_ip }}</span><span class="sv-cp"><CopyButton :text="I.selfhosted_ip" label="Copier l'IP" /></span></dd></div>
                                    <div><dt title="Adresse à laquelle les téléphones des agents se connectent">Adresse des téléphones</dt><dd><span class="ui-mono sv-mono">{{ I.wss }}</span><span class="sv-cp"><CopyButton :text="I.wss" label="Copier l'adresse" /></span></dd></div>
                                    <div><dt>Machine</dt><dd>{{ I.machine }}</dd></div>
                                    <div><dt>Système</dt><dd>{{ I.system }} · <span :class="!asterisk && 'nil'">{{ asterisk ? `Asterisk ${asterisk}` : 'Asterisk —' }}</span></dd></div>
                                    <div><dt title="Depuis le dernier démarrage d'Asterisk">En service depuis</dt><dd :class="health.uptime_seconds == null && 'nil'">{{ health.uptime_seconds == null ? '—' : `${span(health.uptime_seconds)} · démarré ${at(Math.round(D.fetched_at - health.uptime_seconds))}` }}</dd></div>
                                </dl>
                            </div>
                        </section>
                    </template>
                    <section class="ui-block">
                        <div class="ui-sec"><h2 class="ui-h2" title="Durées fixées par le programme de téléphonie : ce ne sont pas des réglages">Conservation</h2><span class="ui-sec-sub">non modifiable ici · purge chaque jour à {{ I.retention.purge_at }}</span></div>
                        <div class="ui-card pad">
                            <dl class="ui-facts stack" :style="lw">
                                <div><dt>Enregistrements avec un agent</dt><dd>{{ I.retention.agent_days }} jours</dd></div>
                                <div><dt>Enregistrements des transferts</dt><dd>{{ I.retention.transfer_days }} jours</dd></div>
                                <div><dt>Appelants en liste noire</dt><dd>Enregistrements gardés, jamais purgés</dd></div>
                                <div><dt title="Historique du bloc Réseau des agents, dans Live">Mesures du réseau des agents</dt><dd>{{ I.retention.network_days }} jours</dd></div>
                            </dl>
                        </div>
                    </section>
                </template>
            </template>
        </div>

        <!-- Confirmation : avant → après, puis la conséquence -->
        <ConfirmDialog v-model:open="cf.open" :title="cf.title" :text="cf.text" :action="cf.action" :danger="cf.danger" :busy="cf.busy" @confirm="runConfirm">
            <dl v-if="cf.rows.length" class="ui-facts boxed stack sv-cfrows" style="--facts-lw: 150px"><div v-for="[l, a, z] in cf.rows" :key="l"><dt>{{ l }}</dt><dd><span class="ui-muted" :class="nw(a)">{{ a }}</span> <span :class="nw(z)">→ <strong>{{ z }}</strong></span></dd></div></dl>
        </ConfirmDialog>

        <!-- Autoriser une IP : la confirmation est dans la fenêtre -->
        <DetailDialog v-model:open="ipDlg.open" title="Autoriser une IP" fit>
            <!-- Largeur fixe : une erreur ou la confirmation passent à la ligne sans élargir la fenêtre [N5] -->
            <div class="sv-dlg sv-dlg-w">
                <FormRow label="IP ou plage" :error="ipCheck || ipDlg.error" for="f-ip">
                    <TextField id="f-ip" v-model="ipDlg.value" mono placeholder="1.2.3.4 ou 1.2.3.0/24" width="100%" :invalid="!!(ipCheck || ipDlg.error)" />
                </FormRow>
            </div>
            <template #foot>
                <span class="sv-why sv-grow sv-grow-0">{{ ipDlg.value.trim() && !ipCheck ? `Le fournisseur pourra envoyer des appels depuis ${ipDlg.value.trim()}${ipDlg.value.includes('/') ? `, soit ${plural(rangeSize(ipDlg.value.trim()), 'adresse')}` : ''}, environ 1 s après l'ajout.` : '' }}</span>
                <button type="button" class="ui-btn" @click="ipDlg.open = false">Annuler</button>
                <button type="button" class="ui-btn primary" :disabled="!ipDlg.value.trim() || !!ipCheck || ipDlg.busy" @click="addIp">{{ ipDlg.busy ? 'Ajout…' : ipDlg.value.trim() && !ipCheck ? `Autoriser ${ipDlg.value.trim()}` : 'Autoriser' }}</button>
            </template>
        </DetailDialog>

        <!-- Ajouter un son (depuis la saisie d'une liste) -->
        <DetailDialog v-model:open="snd.open" :title="`Ajouter un son à ${edit.id && LISTS[edit.id] ? LISTS[edit.id].label : 'la liste'}`" fit :guard="sndGuard">
            <!-- Même largeur que « Autoriser une IP » ; choix à la largeur de son contenu [N4] -->
            <div class="sv-dlg sv-dlg-w">
                <div class="ui-seg sv-seg" role="group" aria-label="Origine du son">
                    <button type="button" :class="snd.mode === 'upload' && 'on'" :disabled="snd.busy" @click="snd.mode = 'upload'">Nouveau fichier</button>
                    <button type="button" :class="snd.mode === 'existing' && 'on'" :disabled="snd.busy || !addable.length" @click="snd.mode = 'existing'">Déjà envoyé</button>
                </div>
                <template v-if="snd.mode === 'upload'">
                    <FormRow label="Fichier" hint="audio, 50 Mo au plus ; converti au format téléphone" for="f-file">
                        <label class="ui-btn" for="f-file">{{ snd.file ? snd.file.name : 'Choisir un fichier' }}</label>
                        <input id="f-file" type="file" accept="audio/*" class="sv-file" :disabled="snd.busy" @change="(e) => (snd.file = e.target.files[0] ?? null)" />
                    </FormRow>
                    <FormRow label="Nom" hint="facultatif ; nettoyé, un code unique est ajouté" for="f-sname">
                        <TextField id="f-sname" v-model="snd.name" width="260px" placeholder="annonce-noel" :disabled="snd.busy" />
                    </FormRow>
                </template>
                <FormRow v-else label="Son" for="f-existing">
                    <SelectField id="f-existing" v-model="snd.existing" :options="addable.map((s) => ({ value: s.name, label: `${s.name} · ${wait(s.duration)}` }))" width="100%" />
                </FormRow>
                <p v-if="snd.error" class="ui-neg sv-p">{{ snd.error }}</p>
                <p v-if="snd.abandon" class="ui-neg sv-p">Abandonner l'envoi ? Le fichier ne sera pas ajouté.</p>
            </div>
            <template #foot>
                <span class="sv-why sv-grow sv-grow-0">{{ snd.busy ? (snd.converting ? 'Conversion sur notre serveur…' : `Envoi : ${Math.round((snd.progress ?? 0) * 100)} %`) : snd.mode === 'upload' ? "Le fichier est envoyé à notre serveur maintenant. Il ne sera joué qu'après l'enregistrement de la liste." : "Il ne sera joué qu'après l'enregistrement de la liste." }}</span>
                <template v-if="snd.abandon"><button type="button" class="ui-btn" @click="snd.abandon = false">Continuer l'envoi</button><button type="button" class="ui-btn danger" @click="abandonUpload">Abandonner</button></template>
                <template v-else>
                    <button type="button" class="ui-btn" :disabled="snd.busy" @click="snd.open = false">Annuler</button>
                    <button type="button" class="ui-btn primary" :disabled="snd.busy || (snd.mode === 'upload' ? !snd.file : !snd.existing)" @click="addSound">{{ snd.busy ? 'Envoi…' : snd.mode === 'upload' ? 'Envoyer et ajouter' : 'Ajouter à la liste' }}</button>
                </template>
            </template>
        </DetailDialog>

        <UndoBar :text="msg.text" :tone="msg.tone" :lifted="!!player.item" @close="msg.text = ''" />
        <AudioBar />
    </AppLayout>
</template>

<style scoped>
/* Page de réglages : colonne de lecture limitée (faits et formulaires), comme une fiche */
.sv-page { max-width: 1120px; --sv-lw: 280px; }
/* Un seul retrait gauche dans la page : tableaux au retrait des cartes de faits (16 px), toutes largeurs [N6 ; demande 5 pour le thème] */
.sv-page .ui-table { --edge-x: 16px; }
/* Saisie : colonne des libellés de FormRow à la largeur des faits (--sv-lw), les champs commencent sous les valeurs lues [D1 ;
   demande 3 : prop du kit qui remplacera cette largeur] ; au téléphone, libellé au-dessus (règle de FormRow) */
.sv-form > .kit-fr { grid-template-columns: var(--sv-lw) minmax(0, 1fr); }
/* En-tête de bloc : titre et outils (liens, boutons) ne se coupent jamais, seul le sous-titre se resserre [D1, N4, O5] */
.sv-page .ui-sec > .ui-h2, .sv-page .ui-sec-tools { flex-shrink: 0; }
.sv-top { display: flex; flex-direction: column; gap: 8px; }
.sv-fresh { font-size: 12.5px; color: var(--tx-3); font-variant-numeric: tabular-nums; }
.sv-why { font-size: 12.5px; color: var(--tx-3); }
.sv-line { margin: 0; font-size: 13px; }
/* Identifiant (classe du thème .ui-mono) dans un fait : la police à chasse fixe a d'autres hauteurs ; sans line-height propre, elle grandissait la ligne de 1 px [D6, N7] */
.sv-mono { line-height: 1; }
.sv-form { display: flex; flex-direction: column; gap: 14px; }
.sv-inline { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 10px; }
.sv-foot { display: flex; align-items: flex-end; gap: 16px; padding-top: 14px; border-top: 1px solid var(--line); }
.sv-foot-t { padding: 14px 16px; } /* retrait des faits (.ui-card.pad) : la relecture tombe sur la colonne des valeurs de la page [D9] */
.sv-review { flex: 1; min-width: 0; }
.sv-foot > .sv-why { flex: 1; }
.sv-btns { display: flex; gap: 8px; margin-left: auto; }
.sv-in { margin: 12px 16px 0; }
.sv-sub { margin-top: 4px; }
/* Boutons d'icône du kit (.ui-btn.icon.sm, 26 px) dans une rangée : placés sur la ligne (19 px) sans la grandir [D2, N12] */
.sv-act .ui-btn.icon.sm { margin: -3px 0 -4px; vertical-align: top; }
.sv-act .ui-btn.icon.sm + .ui-btn.icon.sm { margin-left: 6px; }
/* Colonnes posées en largeurs fixes, la dernière prend le reste : rien ne bouge d'un état à l'autre [D6, O13].
   1re colonne de Plateformes et d'IP autorisées : la 2e tombe sur la colonne des valeurs des faits (16 + --sv-lw + 16 px) [D5, N6] */
.sv-pf { table-layout: fixed; }
.sv-c-name, .sv-c-ip { width: calc(var(--sv-lw) + 32px - var(--cell-x)); }
.sv-c-state { width: 380px; }
/* Sons : un gabarit pour les cinq tableaux, mêmes colonnes au même endroit [D7, T10] ; téléphone (.ph) : # · Son · Action */
.sv-snd { table-layout: fixed; }
.sv-snd:not(.ph) { min-width: 840px; }
.sv-c-n { width: 52px; }
.sv-c-dur { width: 104px; }
.sv-c-sent { width: 150px; }
.sv-snd.ph .sv-c-n { width: 40px; }
/* Action : la place de trois boutons de 26 px (saisie), à toutes les largeurs ; Son prend le reste, nom coupé par « … » à la
   largeur réelle (nom entier en infobulle) [N1] */
.sv-c-a { width: 136px; }
.sv-name .v { white-space: nowrap; }
/* Saisie : la rangée se glisse (souris) ; ↑ ↓ restent ; plus de poignée qui décalait le nom [N8] */
.sv-drag { cursor: grab; }
/* Message de liste vide : passe à la ligne au téléphone [N1, O4] ; même hauteur qu'une carte d'un fait (.ui-card.pad) [N7] */
.sv-snd td.sv-empty { white-space: normal; padding-top: 16px; padding-bottom: 16px; }
/* Bouton de copie dans un fait : boîte de hauteur nulle centrée sur le texte, le bouton (24 px) déborde sans grandir la ligne ;
   la rangée garde le pas de .ui-facts (26 px) [D6, N7] */
.sv-cp { display: inline-flex; align-items: center; height: 0; margin-left: 4px; vertical-align: middle; }
/* Valeur figée d'un réglage non modifiable, dans une saisie : sur la ligne d'un champ (30 px) [N12] */
.sv-ro { display: block; padding: 6px 0; line-height: 18px; }
.sv-nw { white-space: nowrap; }
.sv-dlg { display: flex; flex-direction: column; gap: 14px; padding: 18px 20px; }
.sv-grow { flex: 1; min-width: 0; }
.sv-grow-0 { flex-basis: 0; width: 0; }
.sv-dlg-w { width: 560px; max-width: 100%; box-sizing: border-box; }
.sv-seg { align-self: flex-start; }
.sv-file { position: absolute; width: 1px; height: 1px; opacity: 0; }
.sv-p { margin: 0; font-size: 13px; }
.sv-cfrows { margin: 4px 0 8px; }
.sv-hours { font-variant-numeric: tabular-nums; }
@media (max-width: 600px) {
    .sv-form > .kit-fr { grid-template-columns: minmax(0, 1fr); }
    /* Lecture : deux boutons au plus ; saisie : trois (136 px) [N1] */
    .sv-c-a.rd { width: 96px; }
    .sv-c-name { width: 132px; }
    .sv-c-ip { width: 200px; }
    .sv-c-state { width: auto; }
    .sv-pf col:last-child { width: 96px; }
    /* État : la précision passe à la ligne plutôt que de déborder sur Depuis */
    .sv-pf td .d { white-space: normal; }
    .sv-foot { flex-direction: column; align-items: stretch; }
    .sv-btns { margin-left: 0; justify-content: flex-end; }
}
</style>
