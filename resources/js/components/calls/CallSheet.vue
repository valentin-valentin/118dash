<script setup>
import { computed, ref, watch } from 'vue'
import { ChevronRight, Download, Pause, Play } from 'lucide-vue-next'
import BlacklistEnroll from '@/components/calls/BlacklistEnroll.vue'
import CopyButton from '@/components/kit/CopyButton.vue'
import EntityName from '@/components/kit/EntityName.vue'
import Notice from '@/components/kit/Notice.vue'
import { isNil } from '@/components/kit/table'
import { isOn, play } from '@/composables/useAudioPlayer'
import { OUTCOMES, agentFull, carrierName, centerOf, formatDuration, formatPhone, isMasked, longDateTime, parisDay, platformLabel, shortDateTime } from '@/lib/calls'
import { motifCode, motifLabel } from '@/lib/motifs'
import { CASES, caseNote, motif } from '@/lib/cases'

/**
 * Fiche d'un appel, la seule de l'application (Appels, À vérifier, Liste noire, Qualité ; ouverte par ?appel= ; /calls/{id}
 * y redirige) : en tête, ses cas à vérifier s'il en a (même source que la liste d'À vérifier, app/Support/CallCases.php),
 * puis déroulé et écoute, l'appel (appelant, numéro appelé, agent, marque), argent, qualité audio, remarques de l'agent,
 * évaluation, SMS, autres appels du même numéro. Les outils propres à une page (navigation ‹ ›, Écouter) sont dans
 * les actions de sa fenêtre.
 * Deux colonnes à partir de 900 px, puis « Appels de ce numéro » sur toute la largeur. Émet « loaded » (la fiche lue : titre de la fenêtre) et « open » (un autre appel du numéro).
 */
const props = defineProps({
    id: { type: Number, required: true },
    centers: { type: Array, default: () => [] },
    today: { type: String, required: true },
    // Prénom de chaque agent (« dedi031 Léontine »), comme la page Appels
    agentNames: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['loaded', 'open'])

const D = ref(null)
const error = ref(null)
// Inscrire l'appelant sur place (BlacklistEnroll) : la fiche et l'écoute restent ; l'inscription est ensuite relue en base
const enrolling = ref(false)
const missing = ref(false)
let seq = 0
async function load(id) {
    const n = ++seq
    error.value = null
    missing.value = false
    D.value = null
    try {
        const res = await fetch(`/data/calls/${id}/detail`, { headers: { Accept: 'application/json' } })
        if (res.status === 404) {
            if (n === seq) missing.value = true
            return
        }
        if (!res.ok) throw new Error(`HTTP ${res.status}`)
        const data = await res.json()
        if (n !== seq) return
        D.value = data
        emit('loaded', data)
    } catch (e) {
        if (n === seq) error.value = e.message
    }
}
watch(() => props.id, (id) => id && load(id), { immediate: true })
// États pour les captures et les contrôles (ui:shots, ui:check), hors production : la page Appels les déclare (fiche-…)
defineExpose(import.meta.env.DEV ? {
    uiState(name) {
        // Fenêtre d'inscription à la liste noire ouverte, rien d'envoyé
        if (name === 'inscrire') return (enrolling.value = true)
        seq++
        D.value = null
        error.value = name === 'erreur' ? 'HTTP 500' : null
        missing.value = name === 'introuvable'
    },
} : {})

const year = computed(() => props.today.slice(0, 4))
const c = computed(() => D.value?.call ?? null)
const clock = formatDuration
// Séparateur des milliers : espace insécable (l'espace fine de fr-FR disparaît presque en gras)
const eur2 = (v) => (v == null ? '—' : `${Number(v).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).replace(/\u202f/g, '\u00a0').replace('-', '−')} €`)
const dec = (v, d = 1) => (v == null ? '—' : Number(v).toLocaleString('fr-FR', { minimumFractionDigits: d, maximumFractionDigits: d }))
// Date seule, au format de la page (« 10 mars 2026 »)
const dmy = (v) => (v ? new Date(v).toLocaleDateString('fr-FR', { timeZone: 'Europe/Paris', day: 'numeric', month: 'long', year: 'numeric' }).replace(/^1 /, '1er ') : '—')
const join = (...a) => a.filter((x) => x != null && x !== '').join(' · ')

const parts = computed(() => {
    const x = c.value
    if (!x) return null
    const total = Number(x.total_duration) || 0
    const agent = Number(x.duration_agent) || 0
    const transfer = Number(x.duration_transfer) || 0
    return { total, agent, transfer, wait: Math.max(0, total - agent - transfer) }
})
const ours = computed(() => c.value?.platform === 'selfhosted')
// En cours (durée totale pas encore écrite) : où il en est (CallController::live)
const LIVE = { agent: 'décroché', waiting: 'en attente', ended: 'fini, durées pas encore reçues' }
const pending = computed(() => D.value?.outcome === 'pending')
// Décroché dont la durée totale n'a pas été reçue : ni attente ni durée totale (mêmes mots que la liste et l'export) ;
// sans transfert connu, « Décroché » seul (« sans transfert » serait affirmé sans preuve)
const noTotal = computed(() => !!D.value?.no_total)
const NO_TOTAL_TIP = 'Durée totale non reçue de la plateforme : attente et durée totale inconnues'
const NO_MONEY_TIP = 'Durée totale non reçue de la plateforme : CA pas compté'
// Décroché (ou durée avec l'agent) sans nom d'agent : « — » dirait que personne n'a répondu (même règle que la liste)
const NO_AGENT_TIP = "Nom de l'agent non enregistré par la plateforme (l'appel a été décroché)"
const answered = (outcome, agentDuration) => ['kept', 'brand', 'backup'].includes(outcome) || Number(agentDuration) > 0
const outcome = computed(() => (D.value ? (pending.value ? `En cours${LIVE[D.value.live] ? `, ${LIVE[D.value.live]}` : ''}` : noTotal.value && D.value.outcome === 'kept' ? 'Décroché' : OUTCOMES[D.value.outcome]) : ''))
const day = computed(() => (c.value ? parisDay(c.value.called_at) : ''))
const center = computed(() => (c.value ? centerOf(c.value.agent_name, props.centers) : null))
const source = computed(() => c.value?.source?.name ?? c.value?.phonenumber?.source?.name ?? null)
const masked = computed(() => isMasked(c.value?.caller))

// Qui a raccroché (voxnode118, V1) : notre serveur : caller = le client, callee = l'autre côté (l'agent avant le transfert,
// la marque ou le Backup après), vide = le serveur (limite de 29 min 58). Voxnode : valeur de leur API, montrée telle quelle.
// Voxnode : « callee » sans dire si c'est l'agent ou la marque (précisé dans l'infobulle)
const CALLEE = "L'appelé"
const CALLEE_TIP = "Voxnode ne précise pas si c'est l'agent ou la marque"
const hangup = computed(() => {
    const x = c.value
    if (!x) return '—'
    const w = x.who_hangup
    if (w === 'caller') return "L'appelant"
    if (w === 'callee') {
        if (!ours.value) return CALLEE
        return D.value.outcome === 'backup' ? 'Le Backup' : D.value.outcome === 'brand' ? 'La marque' : "L'agent"
    }
    if (!w) return ours.value ? 'Le serveur (limite de 29 min 58)' : '—'
    return `Non précisé par Voxnode (« ${w} »)`
})
// Détail d'une durée : les parties mesurées, et ce qui n'est dans aucune (« reste »), pour que la somme tombe juste ;
// un écart d'1 s vient de l'arrondi des deux sources et n'est pas montré
const nb = (t) => t.replace(/ /g, '\u00a0')
function detail(total, items) {
    const known = items.filter(([, v]) => v != null)
    if (!known.length) return { text: '', rest: false }
    const rest = total - known.reduce((a, [, v]) => a + Number(v), 0)
    // Chaque partie insécable : la ligne ne se coupe qu'entre deux parties
    const parts = [...known.filter(([, v]) => Number(v) > 0).map(([l, v]) => nb(`${l} ${clock(v)}`)), rest > 1 ? nb(`reste ${clock(rest)}`) : null]
    return { text: parts.some(Boolean) ? `dont ${join(...parts)}` : '', rest: rest > 1 }
}
// « reste » : la part que la plateforme ne détaille pas (question de fonctionnement posée, plan.md Q-V11)
const REST_TIP = { wait: "Reste : part de l'attente que la plateforme ne détaille pas (ni attente imposée, ni attente d'un agent)", agent: "Reste : part du temps avec l'agent que la plateforme ne détaille pas (ni conversation, ni mise en attente)" }
const NO_DETAIL = { text: '', rest: false }
const waitParts = computed(() => (c.value && !pending.value && !noTotal.value ? detail(parts.value.wait, [['attente imposée', c.value.forced_wait], ["attente d'un agent", c.value.queue_wait]]) : NO_DETAIL))
const agentParts = computed(() => (c.value && parts.value.agent ? detail(parts.value.agent, [['conversation', c.value.phone_duration_agent], ['mise en attente', c.value.phone_duration_pause]]) : NO_DETAIL))
// Durée réelle du transfert (Voxnode, mesurée sur l'enregistrement) : 0 = enregistrement absent, 65535 = illisible (voxnode118, V3)
const realTransfer = computed(() => {
    const v = c.value?.transfer_real_duration
    return v && v !== 65535 ? v : null
})

// Écoute : une seule barre de lecture pour la page
const title = computed(() => (c.value ? `${masked.value ? 'Numéro masqué' : formatPhone(c.value.caller)} · ${agentFull(c.value.agent_name, props.agentNames) ?? ''}` : ''))
function item(part) {
    const x = c.value
    // L'enregistrement de la partie agent ne contient pas la mise en attente (n° 1788317 : 2:22 avec l'agent, fichier de 1:05)
    // Le cas mis en avant reste sous les yeux pendant l'écoute (« Raccroché · y a personne »)
    const sub = `${join(shortDateTime(x.called_at, year.value), caseNote(cases.value[0], x.brand_name))} · ${part === 'agent' ? (Number(x.phone_duration_pause) > 0 ? 'sans mise en attente' : "avec l'agent") : 'transfert'}`
    // listen : une vraie écoute de la partie agent est signalée (« Écouté sur ce poste » d'À vérifier, useAudioPlayer.onListened)
    const it = { key: `${x.id}-${part}`, url: part === 'agent' ? x.record_agent : x.record_transfer, title: title.value, sub, callId: x.id, part, listen: part === 'agent' ? x.id : undefined }
    return it
}
function listen(part) {
    const x = c.value
    const a = x.record_agent ? item('agent') : null
    const t = x.record_transfer ? item('transfer') : null
    if (a && t) {
        a.alt = { label: 'Transfert', item: t }
        t.alt = { label: "Avec l'agent", item: a }
        a.next = t
    }
    play(part === 'agent' ? a : t)
}

const quality = computed(() => D.value?.quality ?? null)
const mos = computed(() => (c.value?.audio_quality == null ? null : Number(c.value.audio_quality)))
// Une mesure réseau : seulement les parties mesurées (« 2,5 % à la réception ») ; rien de mesuré : « — »
const measures = (...a) => a.filter(([v]) => v != null).map(([v, u, d, l]) => nb(`${dec(v, d)} ${u} ${l}`)).join(' · ') || '—'

const remarks = computed(() => {
    const x = c.value
    if (!x) return []
    // Raccroché, signalé et transferts sont des cas : section « Cas », en tête
    return [
        x.phone_cant_provide_service && { label: 'Service impossible à rendre', detail: motifLabel(x.phone_cant_provide_service_reason), code: motifCode(x.phone_cant_provide_service_reason) },
        x.callback_for_offer && { label: 'Rappel pour une offre', detail: null },
    ].filter(Boolean)
})

// ─── Cas (section en tête) : même source que la liste d'À vérifier (CallController::detail → review) ───
const review = computed(() => D.value?.review ?? null)
const cases = computed(() => review.value?.cases ?? [])
const hasAudioCase = computed(() => cases.value.some((x) => x.key === 'audio'))
const plural = (n, one, many) => `${Number(n).toLocaleString('fr-FR')} ${n > 1 ? many : one}`
// Journée de l'agent pour chacun des cas de l'appel (« 6 raccrochés sur 70 décrochés »)
const DAY_TEXT = {
    reported: (n) => plural(n, 'signalé', 'signalés'),
    hangup: (n) => plural(n, 'raccroché', 'raccrochés'),
    blacklist: (n) => `${plural(n, 'appel', 'appels')} sur liste noire`,
    against: (n) => `${plural(n, 'transfert', 'transferts')} à la marque au 1er appel`,
    recall: (n) => `${plural(n, 'rappel', 'rappels')} sous 48 h ${n > 1 ? 'transférés' : 'transféré'} à la marque`,
}
const agentDay = computed(() => {
    const a = review.value?.agentDay
    if (!a) return []
    return cases.value.map((x) => (x.key === 'audio'
        ? `${plural(a.audio, 'médiocre ou dégradé', 'médiocres ou dégradés')} sur ${plural(a.measured, 'mesuré', 'mesurés')} · score moyen ${a.mos == null ? '—' : dec(a.mos, 2)}`
        : `${DAY_TEXT[x.key](a[x.key] ?? 0)} sur ${plural(a.answered, 'décroché', 'décrochés')}`))
})
const previous = computed(() => review.value?.previous ?? null)
function listenPrevious() {
    const p = previous.value
    play({ key: `${p.id}-agent`, url: p.record_agent, title: `${formatPhone(c.value.caller)} · ${agentFull(p.agent, props.agentNames) ?? ''}`, sub: `${shortDateTime(p.at, year.value)} · appel précédent`, callId: p.id, part: 'agent', listen: p.id })
}
// « Appels de ce numéro » : colonne Cas seulement si l'un d'eux en a (sinon une colonne de « — »)
const othersHaveCases = computed(() => others.value.some((o) => o.cases?.length))

const RATING_ISSUES = { ratings_issue_microphone_quality: 'qualité du micro', ratings_issue_bad_lang: 'langage', ratings_issue_bad_understanding: 'compréhension', ratings_issue_bad_answers: 'réponses', ratings_issue_not_happy: 'client mécontent', ratings_issue_swearing: 'insultes', ratings_issue_duration: 'durée' }
const ratingIssues = computed(() => Object.entries(RATING_ISSUES).filter(([k]) => c.value?.[k]).map(([, l]) => l))
const hasRating = computed(() => {
    const x = c.value
    return !!x && !!(x.ratings_note || x.ratings_reviewer || x.ratings_warning || x.ratings_danger || x.ratings_not_rated || ratingIssues.value.length)
})
const SMS_REVIEWS = { support_sms_review_wait_too_long: 'attente trop longue', support_sms_review_agent_need_to_improve: "l'agent doit s'améliorer", support_sms_review_agent_bad: 'mauvais agent', support_sms_review_service_price: 'prix du service', support_sms_review_didnt_know_price: 'ne connaissait pas le prix', support_sms_review_didnt_transfered: 'pas transféré', support_sms_review_call_ended_before_transfer: 'coupé avant le transfert' }
const smsReviews = computed(() => Object.entries(SMS_REVIEWS).filter(([k]) => c.value?.[k]).map(([, l]) => l))
// Lien du SMS ouvert : un oui (booléen) ou un nombre de fois
const opened = (v) => (typeof v === 'number' && v > 1 ? `ouvert ${v} fois` : 'ouvert')
const hasSms = computed(() => !!c.value && !!(c.value.support_sms_sent || c.value.support_sms_to_be_sent || c.value.info_sms_sent))
const REQ = { pending: 'en attente', linked: 'liée à une marque', created: 'marque créée', ignored: 'ignorée' }

// Liens vers les autres pages
const enc = encodeURIComponent
const links = computed(() => {
    const x = c.value
    if (!x) return {}
    const d = day.value
    return {
        blacklist: `/blacklists?q=${enc(x.caller)}`,
        // La fiche du numéro s'ouvre par son identifiant ; un numéro inconnu de 118dash : cherché dans le parc
        number: x.phonenumber?.id ? `/phonenumbers?numero=${x.phonenumber.id}` : `/phonenumbers?q=${enc(x.called)}`,
        agentDay: `/calls?agent_name=${enc(x.agent_name)}&period=day&date=${d}`,
        agentQuality: `/quality?agent_name=${enc(x.agent_name)}&month=${d.slice(0, 7)}`,
        brandDay: `/calls?brand_name=${enc(x.brand_name)}&period=day&date=${d}`,
        request: D.value.brand_request ? `/brands/requests/${D.value.brand_request.name_key}` : null,
        allCalls: `/calls?q=${enc(x.caller)}&period=all`,
        agentReview: `/calls-to-review?period=day&date=${d}&agent=${enc(x.agent_name)}`,
        agentAlerts: `/agent-alerts?agent=${enc(x.agent_name)}&date=${d}`,
    }
})
// Résultat donné par le serveur (CallController::outcome), mêmes mots que la liste et la fiche
const withSeconds = (v) => `${shortDateTime(v, year.value).slice(0, -5)}${new Date(v).toLocaleTimeString('fr-FR', { timeZone: 'Europe/Paris' })}`
const others = computed(() => (D.value?.caller_calls ?? []).map((o, i, all) => ({ ...o, when: all.some((x, j) => j !== i && shortDateTime(x.called_at, year.value) === shortDateTime(o.called_at, year.value)) ? withSeconds(o.called_at) : shortDateTime(o.called_at, year.value), result: o.outcome === 'pending' ? 'En cours' : o.no_total && o.outcome === 'kept' ? 'Décroché, durée totale non reçue' : OUTCOMES[o.outcome], total: o.outcome === 'pending' || o.no_total ? null : o.total_duration })))
// Inscription à la liste noire : chaque partie nommée (l'origine et la note peuvent se ressembler : « TelOn », « TelOn Blacklist »)
const blText = computed(() => {
    const b = D.value?.blacklist
    return b ? join(nb(`inscrit le ${dmy(b.created_at)}`), b.source && nb(`origine ${b.source}`), b.note && nb(`note « ${b.note} »`)) : ''
})
const otherCount = computed(() => Math.max(0, (D.value?.caller_total ?? 0) - 1))
// Évaluation : la base enregistre « up » et « down » (vérifié : 3 299 et 132 appels, rien d'autre)
const RATING = { up: 'Positive', positive: 'Positive', down: 'Négative', negative: 'Négative' }
const rating = computed(() => {
    const x = c.value
    if (x.ratings_not_rated) return `Non notée${x.ratings_not_rated_reason ? ` · ${x.ratings_not_rated_reason}` : ''}`
    return RATING[x.ratings_note] ?? null
})
const isZero = (v) => v != null && Number(v) === 0
// Source, provider et company du numéro (ordre « Provider · Company » de toute l'application) : un fait par ligne, chacun avec le carré de sa couleur (comme les autres faits)
const NUMBER_FACTS = [['source', 'Source'], ['provider', 'Provider'], ['company', 'Company']]
const numberFacts = computed(() => {
    const n = { source: source.value, company: c.value?.phonenumber?.company?.name, provider: c.value?.phonenumber?.provider?.name }
    return NUMBER_FACTS.map(([k, label]) => ({ k, label, name: n[k] ?? null }))
})
async function onEnrolled() {
    const id = props.id
    try {
        const res = await fetch(`/data/calls/${id}/detail`, { headers: { Accept: 'application/json' } })
        const data = res.ok ? await res.json() : null
        if (data && D.value && props.id === id) D.value.blacklist = data.blacklist
    } catch {
        // la fiche garde « Inscrire » ; un rechargement montrera l'inscription
    }
}
function listenOther(o) {
    play({ key: `${o.id}-agent`, url: o.record_agent, title: `${formatPhone(c.value.caller)} · ${agentFull(o.agent_name, props.agentNames) ?? ''}`, sub: `${o.when} · avec l'agent`, callId: o.id })
}
</script>

<template>
    <div v-if="missing" class="msg">Aucun appel n° {{ id }}.</div>
    <div v-else-if="error" class="msg" :title="`Réponse du serveur : ${error}`"><Notice tone="error" text="Impossible de charger l'appel." action="Réessayer" :closable="false" @act="load(id)" /></div>
    <div v-else-if="!c" class="ui-sk" />
    <div v-else class="ui-dlg-cols sheet">
        <!-- ─── En tête : les cas à vérifier de l'appel (signalé, raccroché, liste noire, transferts, audio), et leurs faits ─── -->
        <section v-if="cases.length" class="wide cases" data-sheet-cases>
            <h4 class="ui-dlg-h4">Cas
                <span v-if="c.agent_name" class="links">
                    <a :href="links.agentReview" class="ui-more">Ses appels à vérifier ce jour<ChevronRight :size="13" :stroke-width="2" /></a>
                    <a :href="links.agentAlerts" class="ui-more">Ses alertes ce jour<ChevronRight :size="13" :stroke-width="2" /></a>
                </span>
            </h4>
            <dl class="ui-facts">
                <template v-for="x in cases" :key="x.key">
                    <div>
                        <dt :title="`${CASES[x.key].label} : ${CASES[x.key].tip.charAt(0).toLowerCase()}${CASES[x.key].tip.slice(1)}`">{{ CASES[x.key].one }}</dt>
                        <dd :class="motif(x, c.brand_name) === '—' && 'nil'" :title="x.key === 'reported' || x.key === 'hangup' ? motifCode(x.detail) : undefined">{{ motif(x, c.brand_name) }}<span v-if="x.key === 'against' && parts.transfer" class="ui-muted"> · transfert de {{ clock(parts.transfer) }}</span></dd>
                    </div>
                    <div v-if="x.key === 'recall'">
                        <dt>Appel précédent</dt>
                        <dd v-if="previous">
                            <span class="rec">
                                <button v-if="previous.record_agent" type="button" class="ui-btn icon sm" :class="isOn(`${previous.id}-agent`) && 'on'" :aria-label="isOn(`${previous.id}-agent`) ? 'Pause' : 'Écouter l\'appel précédent'" @click="listenPrevious"><Pause v-if="isOn(`${previous.id}-agent`)" :size="13" :stroke-width="2.4" /><Play v-else :size="13" :stroke-width="2.4" /></button>
                                <button type="button" class="ui-more sm" @click="emit('open', previous.id)">{{ shortDateTime(previous.at, year) }}<ChevronRight :size="12" :stroke-width="2" /></button>
                            </span>
                            <div class="sub">{{ agentFull(previous.agent, agentNames) ?? '—' }}</div>
                        </dd>
                        <dd v-else class="nil">Aucun appel de ce numéro pour cette marque dans les 48 h</dd>
                    </div>
                </template>
                <div v-if="agentDay.length">
                    <dt>L'agent ce jour‑là</dt>
                    <dd><template v-for="(t, i) in agentDay" :key="i"><br v-if="i" />{{ t }}</template></dd>
                </div>
            </dl>
        </section>
        <!-- ─── Colonne gauche : ce qui s'est passé ─── -->
        <div class="col">
            <section>
                <h4 class="ui-dlg-h4">Déroulé</h4>
                <dl class="ui-facts">
                    <div><dt>Résultat</dt><dd>{{ outcome }}<div v-if="pending" class="sub">durées à la fin de l'appel</div><div v-else-if="noTotal" class="sub" :title="NO_TOTAL_TIP">durée totale non reçue</div></dd></div>
                    <!-- En cours : seulement ce qui est déjà connu (la durée avec l'agent, si elle est écrite) -->
                    <div v-if="!pending"><dt>Attente</dt><dd v-if="noTotal" class="nil" :title="NO_TOTAL_TIP">—</dd><dd v-else><span :class="!parts.wait && 'nil'">{{ clock(parts.wait) }}</span><div v-if="waitParts.text" class="sub" :title="waitParts.rest ? REST_TIP.wait : undefined">{{ waitParts.text }}</div></dd></div>
                    <div v-if="!pending || parts.agent">
                        <dt>Avec l'agent</dt>
                        <dd v-if="parts.agent">
                            <!-- ▶, la durée (largeur fixe), puis le fichier : comme dans la liste -->
                            <span class="rec">
                                <button v-if="c.record_agent" type="button" class="ui-btn icon sm" :class="isOn(`${c.id}-agent`) && 'on'" :aria-label="isOn(`${c.id}-agent`) ? 'Pause' : 'Écouter la partie agent'" @click="listen('agent')"><Pause v-if="isOn(`${c.id}-agent`)" :size="13" :stroke-width="2.4" /><Play v-else :size="13" :stroke-width="2.4" /></button>
                                <span class="n">{{ clock(parts.agent) }}</span>
                                <a v-if="c.record_agent" :href="c.record_agent" target="_blank" rel="noopener" class="ui-more sm"><Download :size="12" :stroke-width="2" />Fichier</a>
                            </span>
                            <div v-if="agentParts.text" class="sub" :title="agentParts.rest ? REST_TIP.agent : undefined">{{ agentParts.text }}</div>
                        </dd>
                        <dd v-else class="nil">—</dd>
                    </div>
                    <div v-if="!pending">
                        <dt>Transfert</dt>
                        <dd v-if="parts.transfer">
                            <span class="rec">
                                <button v-if="c.record_transfer" type="button" class="ui-btn icon sm" :class="isOn(`${c.id}-transfer`) && 'on'" :aria-label="isOn(`${c.id}-transfer`) ? 'Pause' : 'Écouter le transfert'" @click="listen('transfer')"><Pause v-if="isOn(`${c.id}-transfer`)" :size="13" :stroke-width="2.4" /><Play v-else :size="13" :stroke-width="2.4" /></button>
                                <span class="n">{{ clock(parts.transfer) }}</span>
                                <a v-if="c.record_transfer" :href="c.record_transfer" target="_blank" rel="noopener" class="ui-more sm"><Download :size="12" :stroke-width="2" />Fichier</a>
                            </span>
                            <div class="sub">{{ join(c.brand_phonenumber && `vers le ${formatPhone(c.brand_phonenumber)}${D.outcome === 'backup' ? ' (Backup)' : ''}`, realTransfer && `enregistrement de la marque ${clock(realTransfer)}`) }}</div>
                        </dd>
                        <dd v-else class="nil">—</dd>
                    </div>
                    <div v-if="!pending"><dt>Durée totale</dt><dd v-if="noTotal" class="nil" :title="NO_TOTAL_TIP">—</dd><dd v-else :class="!parts.total && 'nil'">{{ clock(parts.total) }}</dd></div>
                    <div v-if="!pending"><dt>Raccroché par</dt><dd :class="hangup === '—' && 'nil'" :title="hangup === CALLEE ? CALLEE_TIP : undefined">{{ hangup }}</dd></div>
                </dl>
            </section>

            <section v-if="remarks.length">
                <h4 class="ui-dlg-h4">Remarques de l'agent</h4>
                <dl class="ui-facts">
                    <div v-for="r in remarks" :key="r.label"><dt>{{ r.label }}</dt><dd :class="!r.detail && 'nil'" :title="r.code">{{ r.detail || '—' }}</dd></div>
                </dl>
            </section>

            <!-- Score : dans « Cas » quand l'audio est un cas ; ici, les mesures du réseau -->
            <section v-if="(mos != null && !hasAudioCase) || quality">
                <h4 class="ui-dlg-h4">Qualité audio</h4>
                <dl class="ui-facts">
                    <div v-if="!hasAudioCase"><dt>Score</dt><dd :class="mos == null ? 'nil' : mos < 3.1 && 'ui-neg'" title="Score audio du poste de l'agent, de 1 à 5 ; dégradé sous 3,1 (règle de la page Qualité)">{{ dec(mos) }}<span v-if="mos != null && mos < 3.1"> · dégradé</span></dd></div>
                    <template v-if="quality">
                        <div v-for="[l, a, b] in [['Paquets perdus', [quality.loss_pct, '%', 1, 'à la réception'], [quality.sent_loss_pct, '%', 1, 'à l\'envoi']], ['Gigue', [quality.jitter_median_ms, 'ms', 0, 'médiane'], [quality.jitter_max_ms, 'ms', 0, 'au plus']], ['Aller-retour', [quality.rtt_avg_ms, 'ms', 0, 'en moyenne'], [quality.rtt_max_ms, 'ms', 0, 'au plus']]]" :key="l"><dt>{{ l }}</dt><dd :class="measures(a, b) === '—' && 'nil'">{{ measures(a, b) }}</dd></div>
                    </template>
                </dl>
            </section>

            <!-- Vieux appels : évaluation et SMS, dans la colonne la plus courte -->
            <section v-if="hasRating">
                <h4 class="ui-dlg-h4">Évaluation</h4>
                <dl class="ui-facts">
                    <div><dt>Note</dt><dd :class="!rating && 'nil'">{{ rating ?? '—' }}</dd></div>
                    <div v-if="c.ratings_reviewer"><dt>Par</dt><dd>{{ c.ratings_reviewer }}<span v-if="c.ratings_reviewed_at" class="ui-muted"> · {{ dmy(c.ratings_reviewed_at) }}</span></dd></div>
                    <div v-if="c.ratings_warning"><dt>Avertissement</dt><dd>Oui</dd></div>
                    <div v-if="c.ratings_danger"><dt>Grave</dt><dd>{{ c.ratings_danger_reason || 'Oui' }}</dd></div>
                    <div v-if="ratingIssues.length"><dt>Défauts relevés</dt><dd>{{ ratingIssues.join(', ') }}</dd></div>
                    <div v-if="c.ratings_info"><dt>Commentaire</dt><dd>{{ c.ratings_info }}</dd></div>
                </dl>
            </section>
            <section v-if="hasSms">
                <h4 class="ui-dlg-h4">SMS</h4>
                <dl class="ui-facts">
                    <div v-if="c.info_sms_sent"><dt>SMS d'information</dt><dd>Envoyé<span v-if="c.info_sms_clicked"> · {{ opened(c.info_sms_clicked_count || true) }}</span><div v-if="c.info_sms_content" class="sub wrap">{{ c.info_sms_content }}</div></dd></div>
                    <div v-if="c.support_sms_sent || c.support_sms_to_be_sent"><dt>SMS de suivi</dt><dd>{{ c.support_sms_sent ? 'Envoyé' : 'Programmé' }}<span v-if="c.support_sms_clicked"> · {{ opened(c.support_sms_clicked_count || true) }}</span><span v-if="c.support_sms_filled"> · formulaire rempli</span><div v-if="c.support_sms_content" class="sub wrap">{{ c.support_sms_content }}</div></dd></div>
                    <div v-if="smsReviews.length || c.support_sms_review_free"><dt>Avis du client</dt><dd>{{ join(smsReviews.join(', '), c.support_sms_review_free) }}</dd></div>
                    <div v-if="c.support_sms_request_recontact"><dt>À recontacter</dt><dd>{{ c.support_sms_recontacted ? 'Fait' : 'Demandé' }}<span v-if="c.support_sms_recontact_at"> · {{ dmy(c.support_sms_recontact_at) }}</span><span v-if="c.support_sms_email"> · {{ c.support_sms_email }}</span></dd></div>
                </dl>
            </section>
        </div>

        <!-- ─── Colonne droite : qui, combien ───
             Une règle pour chaque fait : la valeur (copier collé à elle), ses précisions en gris dessous, puis ses liens -->
        <div class="col">
            <section>
                <h4 class="ui-dlg-h4">L'appel</h4>
                <dl class="ui-facts">
                    <div>
                        <dt>Appelant</dt>
                        <dd>
                            <span class="val">{{ masked ? 'Numéro masqué' : formatPhone(c.caller) }}<CopyButton v-if="!masked" class="cpb" :text="c.caller" label="Copier le numéro" /><span v-if="D.blacklist" class="ui-tag bl">Liste noire</span></span>
                            <div v-if="carrierName(c.carrier)" class="sub">{{ carrierName(c.carrier) }}</div>
                            <div v-if="D.blacklist" class="sub">{{ blText }}</div>
                            <div v-if="!masked" class="lnk">
                                <a v-if="D.blacklist" :href="links.blacklist" class="ui-more sm">Liste noire<ChevronRight :size="12" :stroke-width="2" /></a>
                                <button v-else type="button" class="ui-more sm" @click="enrolling = true">Inscrire à la liste noire<ChevronRight :size="12" :stroke-width="2" /></button>
                            </div>
                        </dd>
                    </div>
                    <div>
                        <dt>Numéro appelé</dt>
                        <dd>
                            {{ formatPhone(c.called) }}
                            <div v-if="c.called" class="lnk"><a :href="links.number" class="ui-more sm">Ce numéro<ChevronRight :size="12" :stroke-width="2" /></a></div>
                        </dd>
                    </div>
                    <div v-for="x in numberFacts" :key="x.k">
                        <dt>{{ x.label }}</dt>
                        <dd v-if="x.name"><EntityName :kind="x.k" :name="x.name" /></dd>
                        <dd v-else class="nil">—</dd>
                    </div>
                    <div>
                        <dt>Agent</dt>
                        <dd v-if="c.agent_name">{{ agentFull(c.agent_name, agentNames) }}
                            <div v-if="center" class="sub">{{ center.label }}</div>
                            <div class="lnk"><a :href="links.agentDay" class="ui-more sm">Ses appels de ce jour<ChevronRight :size="12" :stroke-width="2" /></a><a :href="links.agentQuality" class="ui-more sm">Sa qualité audio<ChevronRight :size="12" :stroke-width="2" /></a></div>
                        </dd>
                        <dd v-else-if="answered(D.outcome, c.duration_agent)" class="nil" :title="NO_AGENT_TIP">Nom non reçu</dd>
                        <dd v-else class="nil">—</dd>
                    </div>
                    <div>
                        <dt>Marque</dt>
                        <dd v-if="c.brand_name">{{ c.brand_name }}
                            <div class="lnk"><a :href="links.brandDay" class="ui-more sm">Appels de cette marque ce jour<ChevronRight :size="12" :stroke-width="2" /></a></div>
                        </dd>
                        <dd v-else-if="c.brand_phonenumber && D.outcome === 'brand'" title="Nom de la marque non enregistré : numéro composé pour le transfert">{{ formatPhone(c.brand_phonenumber) }}<div class="sub">nom non enregistré, numéro composé</div></dd>
                        <dd v-else class="nil">—</dd>
                    </div>
                    <div v-if="D.brand_request">
                        <dt>Marque demandée</dt>
                        <dd>{{ D.brand_request.name }} <span class="ui-muted">· {{ REQ[D.brand_request.status] ?? D.brand_request.status }}</span>
                            <div v-if="D.brand_request.status === 'pending'" class="lnk"><a :href="links.request" class="ui-more sm">La demande<ChevronRight :size="12" :stroke-width="2" /></a></div>
                        </dd>
                    </div>
                    <div>
                        <dt>Plateforme</dt>
                        <dd><i class="ui-pf" :class="ours ? 'ours' : 'theirs'" />{{ platformLabel(c.platform) }}
                            <!-- Identifiant de l'appel sur sa plateforme (Voxnode ou notre serveur) -->
                            <div v-if="c.voxnode_id" class="sub val vxl"><span class="vx">{{ c.voxnode_id }}</span><CopyButton class="cpb" :text="c.voxnode_id" label="Copier l'identifiant" /></div>
                        </dd>
                    </div>
                </dl>
            </section>

            <section>
                <h4 class="ui-dlg-h4">Argent</h4>
                <dl class="ui-facts">
                    <!-- En cours : l'argent n'est pas encore compté, comme les durées -->
                    <template v-if="pending">
                        <div v-for="l in ['CA', 'Reverse', 'Bénéfice']" :key="l"><dt>{{ l }}</dt><dd class="nil" title="Compté à la fin de l'appel">—</dd></div>
                    </template>
                    <!-- Décroché sans durée totale reçue et sans CA : CA pas compté (comme l'attente et la durée totale) -->
                    <template v-else-if="noTotal && !Number(c.payout)">
                        <div v-for="l in ['CA', 'Reverse', 'Bénéfice']" :key="l"><dt>{{ l }}</dt><dd class="nil" :title="NO_MONEY_TIP">—</dd></div>
                    </template>
                    <template v-else>
                        <div><dt>CA</dt><dd :class="isZero(c.payout) && 'nil'">{{ eur2(c.payout) }}</dd></div>
                        <div><dt>Reverse</dt><dd :class="c.payout_source == null ? 'nil' : isZero(c.payout_source) && 'nil'" :title="c.payout_source == null ? 'Aucun reverse enregistré pour cet appel (pas encore calculé, ou source sans reverse)' : undefined">{{ c.payout_source == null ? '—' : eur2(c.payout_source) }}</dd></div>
                        <div><dt>Bénéfice</dt><dd class="strong" :class="(Number(c.payout) || 0) - (Number(c.payout_source) || 0) === 0 && 'nil'">{{ eur2((Number(c.payout) || 0) - (Number(c.payout_source) || 0)) }}</dd></div>
                    </template>
                </dl>
            </section>
        </div>

        <!-- ─── Sur toute la largeur : les autres appels du même numéro ─── -->
        <section v-if="!masked" class="wide">
            <h4 class="ui-dlg-h4">Appels de ce numéro<span v-if="otherCount" class="h4s">{{ otherCount > 1 ? `${otherCount.toLocaleString('fr-FR').replace(/\u202f/g, '\u00a0')} autres appels` : '1 autre appel' }}, toutes dates{{ otherCount > 15 ? ' · les 15 plus récents' : '' }}</span><a v-if="otherCount" :href="links.allCalls" class="ui-more all">Tous ses appels<ChevronRight :size="13" :stroke-width="2" /></a></h4>
            <p v-if="!others.length" class="ui-note">Aucun autre appel de ce numéro.</p>
            <div v-else>
                <div class="ui-tscroll">
                    <table class="ui-table oth roll">
                        <thead><tr><th class="l">Date</th><th class="l">Résultat</th><th class="l">Marque</th><th class="l">Agent</th><th>Avec l'agent</th><th>Durée totale</th><th v-if="othersHaveCases" class="l" title="Cas à vérifier de l'appel (motif en survolant)">Cas</th></tr></thead>
                        <tbody>
                            <tr v-for="o in others" :key="o.id" class="r-link" @click="emit('open', o.id)">
                                <td class="l nw">{{ o.when }}</td>
                                <td class="l">{{ o.result }}</td>
                                <td class="l" :class="!o.brand_name && 'zero'"><span class="cut" :title="o.brand_name || undefined" data-ui-ok>{{ o.brand_name || '—' }}</span></td>
                                <td class="l" :class="!o.agent_name && 'zero'" :title="!o.agent_name && answered(o.outcome, o.duration_agent) ? NO_AGENT_TIP : undefined">{{ agentFull(o.agent_name, agentNames) ?? (answered(o.outcome, o.duration_agent) ? 'Nom non reçu' : '—') }}</td>
                                <td :class="!(Number(o.duration_agent) > 0) && 'zero'"><span class="rec r">
                                    <button v-if="o.record_agent && Number(o.duration_agent) > 0" type="button" class="ui-btn icon sm" :class="isOn(`${o.id}-agent`) && 'on'" :aria-label="isOn(`${o.id}-agent`) ? 'Pause' : 'Écouter la partie agent'" @click.stop="listenOther(o)"><Pause v-if="isOn(`${o.id}-agent`)" :size="13" :stroke-width="2.4" /><Play v-else :size="13" :stroke-width="2.4" /></button><span class="n">{{ Number(o.duration_agent) > 0 ? clock(o.duration_agent) : '—' }}</span></span></td>
                                <td :class="isNil(o.total == null ? '—' : clock(o.total)) && 'zero'" :title="o.no_total ? NO_TOTAL_TIP : undefined">{{ o.total == null ? '—' : clock(o.total) }}</td>
                                <td v-if="othersHaveCases" class="l" :class="!o.cases.length && 'zero'"><span class="cut" data-ui-ok :title="o.cases.map((x) => `${CASES[x.key].label} : ${motif(x, o.brand_name)}`).join('\n') || undefined">{{ o.cases.map((x) => CASES[x.key].one).join(', ') || '—' }}</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <BlacklistEnroll v-model:open="enrolling" :number="c.caller" @enrolled="onEnrolled" />
    </div>
</template>

<style scoped>
.msg { padding: 20px; color: var(--tx-2); }
/* Deux colonnes de 560 px au plus : la droite ne part pas au bout d'une grande fenêtre */
/* Troisième piste (le reste de la largeur) : vide pour les faits ; « Appels de ce numéro » (.wide, 1 / -1) la prend, il va
   jusqu'au bord de la fenêtre (finition 3, N2) */
/* 480 px : le texte le plus long d'une colonne (« source · provider · company », détail des durées) tient sur une ou deux
   lignes, sans grand vide au milieu de la fenêtre (N5) */
.sheet { grid-template-columns: repeat(2, minmax(0, 480px)) minmax(0, 1fr); justify-content: start; }
.ui-tag.bl { height: 20px; margin-left: 4px; }
.col { display: flex; flex-direction: column; gap: 22px; min-width: 0; }
/* Faits (.ui-facts du thème) : libellés de 150 px, la place du plus long (« Transféré au 1er appel », section Cas) ; 104 px sur
   téléphone, toujours à côté de la valeur */
.sheet .ui-facts { --facts-lw: 150px; }
.sheet .ui-facts > div { gap: 12px; }
.sheet .ui-facts dd { min-height: 20px; }
.sub { font-size: 12px; line-height: 17px; color: var(--tx-3); }
.sub .nw { white-space: nowrap; }
.sub.wrap { white-space: pre-line; margin-top: 2px; }
/* Valeur et durée avec leurs boutons (lecture, fichier) : sur la ligne de base de la rangée */
.rec { display: inline-flex; align-items: center; gap: 6px; height: 20px; vertical-align: top; }
.rec.r { justify-content: flex-end; }
.rec .n { display: inline-block; min-width: 5ch; font-variant-numeric: tabular-nums; }
/* ▶ : bouton d'icône du thème (26 px), dans la hauteur de la rangée (20 px), comme dans la liste */
.rec .ui-btn.icon.sm { flex: none; margin: -3px 0; }
/* Copier : collé à la valeur qu'il copie */
.val { display: inline-flex; align-items: center; gap: 4px; max-width: 100%; min-width: 0; vertical-align: top; }
/* Identifiant coupé « … » : copier suit le texte, même coupé */
.sub.val { display: flex; }
/* Identifiant toujours sous « Voxnode » / « Notre serveur » (la précision dessous, comme l'opérateur sous l'appelant) ; entier,
   passé à la ligne s'il est trop long (téléphone) plutôt que coupé : copier suit sa fin, au même écart que pour l'appelant */
.sub.vxl { display: block; overflow-wrap: anywhere; }
.cpb { flex: none; margin: -2px 0; }
.vxl .cpb { margin: -4px 0 -3px 4px; vertical-align: top; }
.ui-more.sm { font-size: 12.5px; gap: 3px; vertical-align: 0; }
.lnk { display: flex; flex-wrap: wrap; gap: 2px 14px; margin-top: 1px; }
.cases .links { margin-left: auto; display: inline-flex; gap: 16px; }
.cases .links .ui-more { margin-left: 0; white-space: nowrap; }
/* Cas : sur la largeur des deux colonnes (liens au bout de la droite), valeurs au même x que les faits dessous ; une phrase
   longue (« 1 médiocre ou dégradé sur 13 mesurés · score moyen 4,18 ») tient sur une ligne */
.cases { max-width: 984px; }
.h4s { font-weight: 400; font-size: 12.5px; color: var(--tx-3); }
/* Sans cadre propre : filets d'en-tête et de rangées seulement, texte au x du titre de la section */
.oth { --edge-x: 0px; }
.oth td { vertical-align: top; }
.oth td.l { white-space: nowrap; }
.oth .cut { display: inline-block; max-width: 220px; overflow: hidden; text-overflow: ellipsis; vertical-align: top; }
/* ▶ posé à gauche de la durée, hors du flux ; la durée a la largeur de « 00:00 » : les ▶ forment une colonne droite */
.oth .rec.r { display: inline-block; position: relative; height: auto; }
.oth .rec.r .n { text-align: right; }
.oth .rec.r .ui-btn.icon.sm { position: absolute; right: calc(100% + 6px); top: -4px; margin: 0; }
@media (max-width: 900px) {
    .sheet { grid-template-columns: minmax(0, 1fr); }
    .sheet .ui-facts { --facts-lw: 104px; }
    .cases .ui-dlg-h4 { flex-wrap: wrap; }
    .cases .links { margin-left: 0; flex-basis: 100%; flex-wrap: wrap; row-gap: 6px; }
}
@media (max-width: 600px) {
    .sheet .ui-facts > div { grid-template-columns: var(--facts-lw) minmax(0, 1fr); gap: 12px; }
    .sheet .ui-facts > div + div { margin-top: 0; }
    .sheet .ui-facts { row-gap: 6px; }
}
</style>
