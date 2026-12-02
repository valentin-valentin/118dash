<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import { ChevronDown, ChevronRight } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import DayStepper from '@/components/kit/DayStepper.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FilterPills from '@/components/kit/FilterPills.vue'
import ListTable from '@/components/kit/ListTable.vue'
import ModelTable from '@/components/kit/ModelTable.vue'
import Notice from '@/components/kit/Notice.vue'
import ScrollBox from '@/components/kit/ScrollBox.vue'
import { isNil } from '@/components/kit/table'
import WeekStepper from '@/components/kit/WeekStepper.vue'
import { useFilters } from '@/composables/useFilters'
import { firstName } from '@/lib/calls'
import { motifLabel } from '@/lib/motifs'

/**
 * Alertes agents : qui pose problème et de quelle façon (Par agent), est-ce plus ou moins qu'avant (Par type d'alerte),
 * que s'est-il passé (Alertes, fenêtre d'un agent), qu'est-ce qui est technique (famille Technique, incidents collectifs).
 * Plan : docs/refonte/alertes-agents/plan.md §4. État de la page dans l'adresse :
 *   family  Comportement / Technique : colonnes détaillées du classement et contenu de la liste
 *   centers, agents, kinds : pastilles (kinds : types de la famille choisie, vidée au changement de famille)
 *   agent   agent dont la fenêtre est ouverte (Live envoie ?agent=dedi014) ; page, per_page : page de la liste et sa taille
 * Le bloc des types ignore le filtre Alerte : il montre toujours tous les types ; un clic règle famille et type.
 * Comparaison : valeur brute de la période comparée (J-7, S-1, 4 semaines précédentes), écart en % dans l'infobulle.
 */

// ─── Formats ──────────────────────────────────────────────────────────────────
const nf = (n, dec = 0) => (n == null || Number.isNaN(n) ? '—' : Number(n).toLocaleString('fr-FR', { minimumFractionDigits: dec, maximumFractionDigits: dec }))
const pc = (v) => (v == null ? '' : `${nf(v, 1)} %`)
const pad = (n) => String(n).padStart(2, '0')
// Durée : « 12 min », « 7 h 05 » ; zéro : « 0 min » (une durée garde son unité, revue N5 du tour 3)
const durM = (m) => (!m ? '0 min' : m < 60 ? `${m} min` : `${Math.floor(m / 60)} h ${pad(m % 60)}`)
const durH = (s) => `${nf(Math.round(s / 3600))} h`
const dur = (s) => (s == null ? '—' : durM(Math.round(s / 60)))
// Colonne de durées : une seule forme pour toute la colonne (revue D4 du tour 3). Heures entières (« 83 h ») si la plus
// grande valeur des rangées atteint 100 h (la minute y pèse moins de 0,02 %), sinon heures et minutes partout.
// Ligne Total : sa propre case, en heures entières dès 100 h (« 928 h »).
const HOURS = 100 * 3600
function durCol(values) {
    const hours = Math.max(0, ...values.filter((v) => v != null)) >= HOURS
    const f = (s) => (s == null ? '—' : hours ? durH(s) : dur(s))
    f.total = (s) => (s == null ? '—' : hours || s >= HOURS ? durH(s) : dur(s))
    return f
}
// Parties d'une durée (pause, déjeuner…) arrondies à la minute de façon que leur somme égale le total arrondi :
// l'écart d'arrondi va aux plus grands restes (revues N4, O3 du tour 3)
function splitMin(parts, totalSec) {
    const exact = parts.map((s) => s / 60)
    const out = exact.map(Math.floor)
    let left = Math.round(totalSec / 60) - out.reduce((a, b) => a + b, 0)
    const order = exact.map((x, i) => [x - Math.floor(x), i]).sort((a, b) => b[0] - a[0])
    for (let j = 0; left > 0 && j < order.length; j++, left--) out[order[j][1]]++
    // Écart négatif (parties qui dépassent le total) : une minute de moins aux plus petits restes (revue A2, finition 1)
    for (let j = order.length - 1; left < 0 && j >= 0; j--) if (out[order[j][1]] > 0) { out[order[j][1]]--; left++ }
    return out
}
// Durée courte d'un fait : « 45 s », « 5 min 45 », « 1 h 12 »
// (espaces insécables : une durée ne se coupe jamais en fin de ligne)
const span = (s) => {
    s = Math.max(0, Math.round(s ?? 0))
    if (s < 60) return `${s}\u00a0s`
    if (s < 3600) return `${Math.floor(s / 60)}\u00a0min${s % 60 ? `\u00a0${pad(s % 60)}` : ''}`
    return `${Math.floor(s / 3600)}\u00a0h\u00a0${pad(Math.floor((s % 3600) / 60))}`
}
const WD = ['Dim', 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam']
const WDL = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi']
const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
const MS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const cap = (s) => s.charAt(0).toUpperCase() + s.slice(1)
const parse = (s) => new Date(`${s}T12:00:00`)
const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const addDays = (s, n) => { const d = parse(s); d.setDate(d.getDate() + n); return ymd(d) }
const dn = (d) => (d.getDate() === 1 ? '1er' : d.getDate())
const longDate = (s) => { const d = parse(s); return `${WDL[d.getDay()]} ${dn(d)} ${MONTHS[d.getMonth()]}` }
const shortDate = (s) => { const d = parse(s); return `${dn(d)} ${MS[d.getMonth()]}` }
const dayCell = (s) => { const d = parse(s); return `${WD[d.getDay()]} ${d.getDate()}` }
function isoWeek(s) {
    const d = parse(s)
    const t = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()))
    t.setUTCDate(t.getUTCDate() + 4 - (t.getUTCDay() || 7))
    return `${t.getUTCFullYear()}-W${pad(Math.ceil(((t - new Date(Date.UTC(t.getUTCFullYear(), 0, 1))) / 86400000 + 1) / 7))}`
}
// Heures en heure de Paris
const TZ = 'Europe/Paris'
const parisDay = (iso) => new Date(iso).toLocaleDateString('sv-SE', { timeZone: TZ })
const hms = (iso) => new Date(iso).toLocaleTimeString('fr-FR', { timeZone: TZ, hour: '2-digit', minute: '2-digit', second: '2-digit' })
const hmn = (iso) => new Date(iso).toLocaleTimeString('fr-FR', { timeZone: TZ, hour: '2-digit', minute: '2-digit' })
const variation = (cur, prev) => {
    if (cur == null || prev == null || !prev) return ''
    const d = ((cur - prev) / prev) * 100
    return `${Math.abs(d) < 0.05 ? '' : d > 0 ? '+' : '−'}${nf(Math.abs(d), 1)} %`
}
const NB = (x) => x.replace(/ /g, '\u00a0').replace(/-/g, '\u2011')
const hlines = (s) => String(s).split('\n').map(NB)

// ─── Types d'alertes (libellés relus à la revue du plan, plan.md §4 « Libellés ») ─
// c : couleur d'identité du type (palette .ui-sw du thème), pour le repérer d'un coup d'œil, comme avant la refonte ;
// carré devant le nom du type (Par type d'alerte, pastille Alerte) ou au-dessus de son en-tête, pastille teintée pour une alerte (liste,
// déroulé). Ni rouge ni rose (rouge = dégradation) ; gris = fait qu'on ne sait pas classer (Autre, Non vérifiable).
// Règle et raisons : docs/refonte/conventions.md, « Alertes agents : couleur des types »
const FAMILY = { behaviour: 'Comportement', technical: 'Technique' }
const KINDS = {
    behaviour: [
        { k: 'missed', c: 'amber', label: 'Appel manqué', short: 'Manqués', tip: "Sonnerie allée au bout sans décroché, ou page rechargée pendant la sonnerie (comme Live) ; l'agent doit retaper son PIN" },
        { k: 'reload', c: 'blue', label: 'Page rechargée en sonnerie ou en appel', short: 'Rechargés', tip: 'Rechargement bloqué pendant une sonnerie ou un appel, ou page quittée pendant un appel (client coupé)' },
        { k: 'closed', c: 'violet', label: 'Page fermée ou deuxième page', short: 'Page\nfermée', tip: "Onglet fermé en travail ou sur l'écran PIN, déconnexion sur l'écran PIN, ou deuxième page ouverte" },
        { k: 'phone', c: 'lime', label: 'Téléphone laissé éteint', short: 'Téléphone\néteint', tip: "Page ouverte et téléphone éteint 2 min ou plus aux heures d'ouverture, hors pause" },
        { k: 'pin', c: 'fuchsia', label: 'PIN pas retapé', short: 'PIN pas\nretapé', tip: "Resté 2 min ou plus sur l'écran PIN aux heures d'ouverture, sans recevoir d'appel" },
        { k: 'hangup', c: 'cyan', label: "Raccroché par l'agent", short: 'Raccrochés', tip: "L'agent a raccroché lui-même, avec la raison qu'il a donnée" },
        { k: 'transfer', c: 'emerald', label: 'Transfert dans les 10 s', short: 'Transferts\n< 10 s', tip: 'Appel transféré moins de 10 s après le décroché' },
        { k: 'hold', c: 'slate', label: 'Attente de 20 min', short: 'Attentes\n20 min', tip: 'Client laissé 20 min en attente, raccroché par la page' },
        { k: 'other', c: 'gray', label: 'Autre', short: 'Autre', tip: "Autre fait de comportement ; nom de l'événement dans le détail" },
    ],
    technical: [
        { k: 'lost', c: 'sky', label: 'Sonnerie perdue ou en retard', short: 'Sonneries\nperdues', tip: "Le serveur a fait sonner mais la page n'a rien reçu, l'a reçue en retard ou n'en a pas vu la fin ; pas de PIN" },
        { k: 'breaker', c: 'indigo', label: 'Retiré des appels', short: 'Retiré des\nappels', tip: "3 sonneries perdues en 10 min : l'agent est mis en pause et doit recharger sa page" },
        { k: 'ghost', c: 'teal', label: 'Appel libéré, resté ouvert sur la page', short: 'Appels\nlibérés', tip: "Appel fini pour le serveur mais encore ouvert sur la page, libéré pour qu'il reprenne des appels" },
        { k: 'restart', c: 'pink', label: 'Téléphone relancé', short: 'Téléphone\nrelancé', tip: "Notre serveur ne joignait plus le téléphone de l'agent : la page l'a relancé" },
        { k: 'net', c: 'orange', label: 'Coupure réseau', short: 'Coupures\nréseau', tip: 'Plus aucun signe de la page pendant 45 s ou plus en travail, ou téléphone injoignable' },
        { k: 'page', c: 'purple', label: 'Page bloquée ou plantée', short: 'Page\nbloquée', tip: 'Page figée ou en erreur, navigateur planté, ou onglet mis en veille par le navigateur pendant un appel' },
        { k: 'mic', c: 'green', label: 'Micro ou sonnerie bloqués', short: 'Micro ou\nsonnerie', tip: 'Le navigateur a refusé le micro ou la sonnerie, ou le décroché a échoué' },
        { k: 'unpause', c: 'yellow', label: 'Échec de pause sur le serveur', short: 'Échecs\nde pause', tip: "Le serveur n'a pas levé la pause, n'a pas enregistré sa fin, ou n'avait pas reçu son début" },
        { k: 'unverified', c: 'gray', label: 'Sonnerie non vérifiable', short: 'Non\nvérifiables', tip: "Sonnerie Voxnode vue par la page, sans fin tracée : on ne sait pas ce qui s'est passé" },
    ],
}
const KIND = Object.fromEntries(Object.entries(KINDS).flatMap(([fam, list]) => list.map((x) => [x.k, { ...x, fam }])))
// « pause manager » : « manager » seul se lisait comme une personne (revue O4, finition 1)
const BREAKS = { pause: 'pause', lunch: 'déjeuner', manager: 'pause manager', other: 'autre' }

// ─── Détail d'une alerte : une phrase en français courant ─────────────────────
const keyName = (k) => String(k).split('+').map((p) => (p.length === 1 ? p.toUpperCase() : cap(p))).join('+')
const STATE = { ready: 'disponible', in_call: 'en appel', break: 'en pause', missed: 'sur l\'écran PIN', phone_off: 'téléphone éteint' }
const after = (s) => (s != null ? `, après ${span(s)}` : '')
function detailOf(a) {
    const d = a.detail ?? {}
    const range = () => (d.until ? `Jusqu'à ${hmn(d.until)} (${span(d.seconds)})` : `En cours (${span(d.seconds)})`)
    switch (d.event) {
        // Appel manqué : le détail ne redit pas le type ; seulement la durée de sonnerie quand la source la donne, sinon
        // rien (« — » gris ; revues D3, N1, O4 de la finition 2)
        case 'missed_call': return d.ring_s != null ? `A sonné ${d.ring_s} s${d.from === 'queue' ? ', relevé par notre serveur' : ''}` : d.from === 'queue' ? 'Relevé par notre serveur' : ''
        case 'missed_reload_during_ring': return `${d.how === 'key' ? 'Touche F5' : 'Bouton du navigateur'} pendant une sonnerie${d.ring_s != null ? `, après ${d.ring_s} s` : ''} : sonnerie perdue, PIN demandé`
        case 'reload_blocked': { const k = d.key ?? d.value; return `Touche ${k ? keyName(k) : 'F5'}${d.during ? ` pendant ${d.during === 'call' ? 'un appel' : 'une sonnerie'}` : ''}${after(d.after_s)} : rechargement bloqué` }
        case 'page_left_in_call': return { confirmed: 'Page quittée en confirmant pendant un appel : client coupé', reload: 'Page rechargée pendant un appel : client coupé', frozen: 'Page figée puis rechargée pendant un appel : client coupé', closed: 'Onglet fermé puis rouvert pendant un appel : client coupé', discarded: 'Onglet mis en veille par le navigateur pendant un appel : pas de son fait', crash: 'Navigateur planté pendant un appel' }[d.how] ?? (d.crashed ? 'Navigateur planté pendant un appel' : 'Page quittée pendant un appel : client coupé')
        case 'page_closed_while_working': return 'Onglet fermé en plein travail'
        case 'page_closed_on_pin': return "Page fermée sur l'écran PIN"
        case 'logout_on_pin': return "Déconnecté sur l'écran PIN"
        case 'page_taken_over': return `Deuxième page ouverte${STATE[d.state] ? ` (il était ${STATE[d.state]})` : ''}`
        case 'old_page_still_open': return 'Ancienne page restée ouverte à côté de la nouvelle'
        case 'phone_left_off': case 'pin_not_typed': return range()
        // Raccroché : lu sur l'appel (calls.phone_agent_hangup, comme À vérifier) ; durée écoulée du journal de présence, sinon durée avec l'agent
        case 'agent_hangup': { const m = motifLabel(d.reason); return d.after_s != null ? `Après ${span(d.after_s)} d'appel${m ? ` · raison : « ${m} »` : ''}` : m ? `Raison : « ${m} »` : '' }
        case 'transfer_within_10s': return `Après ${d.after_s ?? '?'} s${d.brand ? `, vers ${d.brand}` : ''}${d.number ? ` (${d.number})` : ''}`
        case 'hold_too_long': return `${d.hold_s != null ? span(d.hold_s) : '20 min'} en attente, raccroché par la page`
        case 'ring_not_received': return "La page n'a pas reçu la sonnerie"
        case 'ring_late': return `Sonnerie arrivée en retard${d.page_ring_s != null ? ` (${d.page_ring_s} s vues)` : ''}`
        case 'ring_end_not_seen': return "La page n'a pas vu la fin de la sonnerie"
        case 'ring_too_long': return `La page a sonné ${d.ring_s ?? '?'} s sans voir la fin`
        case 'ring_refused_busy': return 'Sonnerie refusée : la page se croyait en appel'
        case 'technical_circuit_breaker': return `${d.misses ?? 3} sonneries perdues : retiré des appels`
        case 'ghost_call_released': return d.by === 'page' ? 'Connexion audio perdue, appel libéré par la page' : 'Fin d\'appel jamais arrivée à la page, libéré par le serveur'
        case 'phone_not_registered': return 'Téléphone injoignable, relancé par la page'
        case 'silent_while_working': return 'Plus aucun signe de la page en travail'
        case 'silent_on_pin': return "Plus aucun signe de la page sur l'écran PIN"
        case 'phone_down': return 'Le téléphone ne répondait plus'
        case 'js_error': return 'Erreur dans la page'
        case 'stalled': return 'Page bloquée'
        case 'frozen': return 'Page figée'
        case 'ring_lost_page_crashed': return 'Navigateur planté pendant une sonnerie'
        case 'page_reloaded_after_crash': return 'Page rouverte après un plantage'
        case 'microphone_unavailable': return 'Micro refusé par le navigateur'
        case 'ringtone_blocked': return 'Sonnerie bloquée par le navigateur'
        case 'answer_failed': return 'Le décroché a échoué'
        case 'unpause_failed': return 'Pas levée par le serveur'
        case 'ring_unverifiable': return 'Sonnerie vue par la page, fin jamais tracée'
        case 'missed_ring_not_seen': return 'Sonnerie manquée que la page n\'a pas vue'
        case 'break_end_without_break': return 'Début de la pause pas reçu par le serveur'
        // Jours d'avant le journal de présence (agent_logs)
        case 'legacy_reload': return `${d.value ? `Touche ${keyName(d.value)}` : 'Bouton du navigateur'} pendant une sonnerie${d.ring_s != null ? `, après ${d.ring_s} s` : ''}${d.pin ? ', PIN demandé' : ''}`
        case 'legacy_crash': return `Page rechargée seule pendant une sonnerie${d.pin ? ', PIN demandé' : ''}`
        case 'legacy_missed': return ''
        case 'legacy_missed_server': return 'Sonné sans réponse sur notre serveur, mis en pause par la file'
        case 'legacy_end_work_failed': return 'Erreur de la page : fin de journée pas enregistrée'
        case 'legacy_end_break_failed': return 'Fin pas enregistrée par le serveur'
        default: return d.event ? `Événement « ${d.event} »` : ''
    }
}

// ─── Période et filtres (dans l'adresse) ─────────────────────────────────────
// Le jour vient du serveur (heure de Paris), jamais de l'horloge du navigateur
const props = defineProps({
    today: { type: String, required: true },
    centers: { type: Array, default: () => [] },
    agents: { type: Array, default: () => [] },
    presenceFrom: { type: String, default: null },
})
const thisWeek = isoWeek(props.today)
const lastDoneWeek = isoWeek(addDays(props.today, -((parse(props.today).getDay() + 6) % 7) - 1))
const { filters: f } = useFilters({ period: 'day', date: props.today, week: thisWeek, end: lastDoneWeek, family: 'behaviour', centers: [], agents: [], kinds: [], agent: '', page: 1, per_page: 50 }, () => load())
// Un agent partout de la même façon : identifiant et prénom, « dedi031 Léontine » (table agents ; comme Appels et À vérifier)
const full = (agent, name) => { const n = firstName(agent, name); return n ? `${agent} ${n}` : agent }
const nameById = computed(() => Object.fromEntries(props.agents.map((a) => [a.value, a.name])))
const agentOpts = computed(() => props.agents.map((a) => ({ value: a.value, label: full(a.value, a.name) })))
const FIELDS = computed(() => [
    { k: 'centers', label: 'Centre', fixed: props.centers },
    { k: 'agents', label: 'Agent', fixed: agentOpts.value, search: true },
    { k: 'kinds', label: 'Alerte', fixed: KINDS[f.family].map((x) => ({ value: x.k, label: x.label, sw: x.c })) },
])
// Changer de famille vide le filtre Alerte ; changer un filtre ramène la liste à sa première page
watch(() => f.family, () => { f.kinds = [] })
watch(() => [f.period, f.date, f.week, f.end, f.family, f.centers.join(), f.agents.join(), f.kinds.join(), f.per_page], () => { f.page = 1 })
const centerLabel = (k) => props.centers.find((c) => c.value === k)?.label ?? ''

// ─── Données ─────────────────────────────────────────────────────────────────
const periodQ = () => (f.period === 'week' ? { period: 'week', week: f.week } : f.period === 'weeks' ? { period: 'weeks', end: f.end } : { period: 'day', date: f.date })
const R = reactive({ d: null, error: false, loading: false, at: 0, key: '' })
let seq = 0
async function load(force = false) {
    const q = { ...periodQ(), family: f.family, kinds: f.kinds.join(','), centers: f.centers.join(','), agents: f.agents.join(','), page: f.page, per_page: f.per_page }
    const key = JSON.stringify(q)
    if (!force && key === R.key && (R.d || R.loading)) return
    R.key = key
    const n = ++seq
    R.loading = true
    R.error = false
    try {
        const res = await fetch(`/data/agent-alerts?${new URLSearchParams(q)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        const j = res.ok ? await res.json().catch(() => null) : null
        if (!j?.meta) throw new Error('alerts')
        if (n !== seq) return
        R.d = j
        R.at = Date.now()
    } catch {
        // Échec d'une actualisation (même période, mêmes filtres) : les chiffres restent, avec leur heure ;
        // échec après un changement de période ou de filtre : plus de chiffres (ceux d'avant ne correspondent plus)
        if (n === seq) { R.error = true; R.key = ''; if (!force) R.d = null }
    } finally {
        if (n === seq) R.loading = false
    }
}
const now = ref(Date.now())
let timer
onMounted(() => {
    mq = window.matchMedia('(max-width: 900px)')
    onMq()
    mq.addEventListener('change', onMq)
    load()
    if (f.agent) loadAgent()
    timer = setInterval(() => {
        now.value = Date.now()
        // Période qui contient aujourd'hui : relue toutes les 5 min (comme Service)
        if (R.d?.meta.today && !R.loading && Date.now() - R.at > 300000) load(true)
    }, 1000)
})
onBeforeUnmount(() => { clearInterval(timer); mq?.removeEventListener('change', onMq) })
const atTxt = computed(() => { if (!R.at) return ''; const d = new Date(R.at); return `${pad(d.getHours())}:${pad(d.getMinutes())}` })
const fresh = computed(() => { const a = Math.round((now.value - R.at) / 1000); return a < 5 ? "Actualisé à l'instant" : a < 60 ? `Actualisé il y a ${a} s` : `Actualisé il y a ${Math.floor(a / 60)} min` })

const M = computed(() => R.d?.meta ?? null)
// Période de l'adresse et sa comparaison, connues sans attendre les chiffres (même règle que le serveur : source de chaque
// période selon le début du journal de présence) : le squelette garde le sous-titre « J-7 : … », « J-7 » sous Total et les
// colonnes de la liste ; une fois chargée, la réponse du serveur fait foi (revue D2, finition 3)
const isoMonday = (w) => {
    const m = /^(\d{4})-W(\d{2})$/.exec(w ?? '')
    if (!m) return null
    const t = new Date(Date.UTC(+m[1], 0, 4))
    t.setUTCDate(t.getUTCDate() - ((t.getUTCDay() || 7) - 1) + (+m[2] - 1) * 7)
    return t.toISOString().slice(0, 10)
}
const guess = computed(() => {
    const mon = f.period === 'week' ? isoMonday(f.week) : f.period === 'weeks' ? isoMonday(f.end) : null
    const from = f.period === 'day' ? f.date : f.period === 'week' ? mon : mon && addDays(mon, -21)
    if (!from) return null
    const to = addDays(from, f.period === 'day' ? 0 : f.period === 'week' ? 6 : 27)
    const shift = f.period === 'weeks' ? 28 : 7
    const src = (a, b) => (!props.presenceFrom || props.presenceFrom > b ? 'legacy' : props.presenceFrom <= a ? 'presence' : 'mixed')
    const source = src(from, to)
    const today = from <= props.today && props.today <= to
    return { from, to, cmpFrom: addDays(from, -shift), cmpTo: addDays(to, -shift), source, today,
        until: today ? hmn(new Date().toISOString()) : null, comparable: source === src(addDays(from, -shift), addDays(to, -shift)) && source !== 'mixed' }
})
const MV = computed(() => M.value ?? guess.value)
const CMP = { day: 'J-7', week: 'S-1', weeks: '4 sem.\npréc.' }
const cmpHead = computed(() => CMP[f.period])
const cmpWord = computed(() => CMP[f.period].replace('\n', ' '))
// Sous « Total » dans le classement : un mot court (« préc. » est défini par le sous-titre du bloc : « 4 sem. préc. : … »)
const cmpSub = computed(() => (f.period === 'weeks' ? 'préc.' : cmpWord.value))
// Même libellé de comparaison dans les deux blocs : « J-7 : jeudi 8 octobre »
const cmpText = computed(() => {
    const m = MV.value
    if (!m || !m.comparable) return ''
    if (f.period === 'day') return `J-7 : ${longDate(m.cmpFrom)}${m.until ? `, jusqu'à ${m.until}` : ''}`
    if (f.period === 'week') return `S-1 : semaine du ${dn(parse(m.cmpFrom))} ${MONTHS[parse(m.cmpFrom).getMonth()]}${m.until ? `, jusqu'au même moment` : ''}`
    return `4 sem. préc. : ${shortDate(m.cmpFrom)} – ${shortDate(m.cmpTo)}`
})
const cmpTip = computed(() => (M.value?.comparable ? `${cmpText.value.replace(/^[^:]+: /, 'Période comparée : ')}` : "Pas de comparaison : la période comparée a été relevée par l'ancien journal"))
const periodText = computed(() => {
    const m = M.value
    if (!m) return ''
    if (f.period === 'day') return longDate(m.from)
    if (f.period === 'week') return `semaine du ${dn(parse(m.from))} ${MONTHS[parse(m.from).getMonth()]}`
    return `${shortDate(m.from)} – ${shortDate(m.to)}`
})
const fam = computed(() => f.family)
const other = computed(() => (fam.value === 'behaviour' ? 'technical' : 'behaviour'))
const famWord = computed(() => (fam.value === 'behaviour' ? 'de comportement' : 'technique'))
// Aucun agent n'a travaillé et aucune alerte : un message, pas de tableau sans chiffres
const noWork = computed(() => {
    const d = R.d
    if (!d || d.workers || d.families.behaviour.n || d.families.technical.n) return ''
    if (f.agents.length) return 'Cet agent n\'a pas travaillé sur cette période.'
    if (f.period !== 'day') return "Aucun agent n'a travaillé sur cette période."
    return M.value.today ? "Aucun agent n'a encore travaillé aujourd'hui." : "Aucun agent n'a travaillé ce jour-là."
})
// Période vide : un lien vers la précédente, dans la phrase (convention du kit, « Lien dans une phrase » ; revue N4)
const prevLabel = computed(() => ({ day: 'Jour précédent', week: 'Semaine précédente', weeks: '4 semaines précédentes' })[f.period])
function prevPeriod() {
    if (f.period === 'day') f.date = addDays(f.date, -1)
    else if (f.period === 'week') f.week = isoWeek(addDays(M.value.from, -7))
    else f.end = isoWeek(addDays(M.value.from, -7))
}
// « avec ces filtres » seulement quand une pastille est posée (revue O3)
const filtered = computed(() => !!(f.centers.length || f.agents.length || f.kinds.length))
const emptyText = computed(() => `Aucune alerte ${famWord.value} ${filtered.value ? 'avec ces filtres' : f.period === 'day' ? (M.value?.today ? "aujourd'hui" : 'ce jour-là') : f.period === 'week' ? 'sur cette semaine' : 'sur ces 4 semaines'}.`)
// Types relevés par la source de la période : l'ancien journal (agent_logs) n'en relève qu'une partie ; les autres « — »
const measured = computed(() => new Set(M.value?.measured ?? Object.keys(KIND)))
const isMeasured = (k) => measured.value.has(k)
const NM = computed(() => (M.value?.presenceFrom ? `pas relevé avant le ${longDate(M.value.presenceFrom)}` : "pas relevé par l'ancien journal"))
// Période qui contient le jour de bascule : les types que l'ancien journal ne relevait pas comptent à partir de ce jour (revue A8)
const partial = computed(() => new Set(M.value?.partial ?? []))
const kindTip = (x) => (!isMeasured(x.k) ? `${x.tip} ; ${NM.value}` : partial.value.has(x.k) && M.value?.presenceFrom ? `${x.tip} ; relevé à partir du ${longDate(M.value.presenceFrom)}` : x.tip)
// Classement (tableau écrit à la main, exception déclarée dans kit-unification.md) : fondu à droite tant qu'il reste du
// contenu, ombre de la colonne figée dès que le tableau a défilé (comme ModelTable), largeur de la colonne figée (nom de
// groupe gardé visible au défilement sur téléphone)
function scroller() {
    const box = ref(null), more = ref(false), scrolled = ref(false), pinW = ref(0)
    const upd = () => {
        const b = box.value
        if (!b) return
        scrolled.value = b.scrollLeft > 0
        more.value = b.scrollLeft + b.clientWidth < b.scrollWidth - 1
        pinW.value = b.querySelector('thead tr:last-child th')?.offsetWidth ?? 0
    }
    let ro = null, cur = null
    watch(box, (b) => {
        cur?.removeEventListener('scroll', upd); ro?.disconnect()
        cur = b
        if (!b) return
        b.addEventListener('scroll', upd, { passive: true })
        ro = new ResizeObserver(upd); ro.observe(b); if (b.firstElementChild) ro.observe(b.firstElementChild)
        upd()
    }, { flush: 'post' })
    onBeforeUnmount(() => { cur?.removeEventListener('scroll', upd); ro?.disconnect() })
    return { box, more, scrolled, pinW }
}
const rankS = scroller()
const rankBox = rankS.box
// Téléphone : la colonne Total passe en tête de son groupe, juste après la colonne Agent figée
const narrow = ref(false)
let mq = null
const onMq = () => { narrow.value = !!mq?.matches }

// ─── Par agent ────────────────────────────────────────────────────────────────
// Colonnes : types de la famille (Autre seulement s'il y en a), Total (dessous : la période comparée) ; Total de l'autre famille ; activité
const showOther = computed(() => fam.value === 'behaviour' && !!(R.d?.kinds.other.n || R.d?.kinds.other.cmp))
const famKinds = computed(() => KINDS[fam.value].filter((x) => x.k !== 'other' || showOther.value))
const V5_TIP = 'Somme de ses périodes de travail sur la période, coupées à minuit (comme Production dans Live)'
const BREAK_TIP = 'Toutes ses pauses (pause, déjeuner, pause manager, autre), hors de ses périodes de travail'
const rankCols = computed(() => {
    const rows = R.d?.ranking ?? []
    const kinds = famKinds.value.map((x) => {
        const m = isMeasured(x.k)
        return { k: x.k, sw: x.c, label: x.short, tip: kindTip(x), val: (r) => (m ? r.counts[x.k] ?? 0 : null), f: nf }
    })
    const total = {
        k: 'total', label: 'Total', sub: cmpSub.value, strong: true, cmp: true, val: (r) => r[fam.value], f: nf,
        tip: `Alertes ${famWord.value} de l'agent sur la période${fam.value === 'behaviour' ? ' ; comprend Téléphone laissé éteint et PIN pas retapé, calculés ici : la colonne Alertes de Live ne les compte pas' : ''} ; dessous : ${M.value?.comparable ? cmpText.value : 'pas de comparaison possible'}`,
    }
    const famCols = (narrow.value ? [total, ...kinds] : [...kinds, total]).map((c, i) => ({ ...c, gs: i === 0 }))
    return [
        ...famCols,
        // « ces agents » sous l'en-tête : le Total de l'autre famille ne compte que les agents du tableau (ligne Total : 12 de
        // comportement pour les 4 agents à alerte technique, contre 69 dans Par type d'alerte ; revue O4, finition 3)
        { k: 'other', label: 'Total', sub: 'ces agents', tip: `Alertes ${other.value === 'behaviour' ? 'de comportement' : 'techniques'} de l'agent sur la période ; ligne Total et centres : les agents du tableau seulement (toutes : Par type d'alerte)`, gs: true, val: (r) => r[other.value], f: nf },
        { k: 'answered', label: 'Décrochés', tip: 'Appels décrochés par l\'agent sur la période', gs: true, val: (r) => r.answered, f: nf },
        { k: 'workSec', label: 'Travail', tip: V5_TIP, val: (r) => r.workSec, f: durCol(rows.map((r) => r.workSec)) },
        { k: 'breakSec', label: 'Pauses', tip: BREAK_TIP, val: (r) => r.breakSec, f: durCol(rows.map((r) => r.breakSec)) },
    ]
})
const rankGroups = computed(() => [
    { label: FAMILY[fam.value], span: famKinds.value.length + 1 },
    { label: FAMILY[other.value], span: 1, gs: true },
    { label: 'Activité', span: 3, gs: true },
])
const sort = reactive({ k: '', dir: -1 })
watch(() => [f.family, f.kinds.join()], () => { sort.k = ''; sort.dir = -1 })
const sortKey = computed(() => sort.k || (f.kinds.length === 1 ? f.kinds[0] : 'total'))
function sortBy(k) {
    if (sortKey.value === k) sort.dir = -sort.dir
    else { sort.k = k; sort.dir = k === 'agent' ? 1 : -1 }
}
const rankRows = computed(() => {
    const list = R.d?.ranking ?? []
    const col = rankCols.value.find((c) => c.k === sortKey.value)
    const val = sortKey.value === 'agent' ? (r) => r.agent : col?.val ?? ((r) => r[fam.value])
    return [...list].sort((a, b) => {
        const x = val(a), y = val(b)
        const c = typeof x === 'string' ? x.localeCompare(y) : (x ?? -1) - (y ?? -1)
        return c * sort.dir || b[fam.value] - a[fam.value] || a.agent.localeCompare(b.agent)
    })
})
// Ligne Total : la somme des lignes du tableau, pour toutes les colonnes (un seul groupe d'agents dans la ligne) ;
// les chiffres de toute la page sont dans Par type d'alerte
const rankTotal = computed(() => {
    const list = R.d?.ranking ?? []
    return rankCols.value.map((c) => (list.length && list.every((r) => c.val(r) == null) ? '—' : (c.f.total ?? c.f)(list.reduce((a, r) => a + (c.val(r) ?? 0), 0))))
})
// Par centre, sous la ligne Total (sans filtre Centre, dès que deux centres ont des agents ayant travaillé) : les sommes de la
// ligne Total pour les agents du centre ; sous le Total, la valeur comparée du centre (toutes ses alertes de la famille, comme
// Par type d'alerte filtré sur le centre) ; un clic pose le filtre Centre (revue O2, finition 3)
const centerRows = computed(() => {
    const d = R.d
    if (!d || f.centers.length || (d.centers?.length ?? 0) < 2) return []
    const order = props.centers.map((c) => c.value)
    return [...d.centers].sort((a, b) => order.indexOf(a.center) - order.indexOf(b.center)).map((c) => {
        const list = d.ranking.filter((r) => r.center === c.center)
        const cells = rankCols.value.map((col, i) => (rankTotal.value[i] === '—' ? '—' : (col.f.total ?? col.f)(list.reduce((a, r) => a + (col.val(r) ?? 0), 0))))
        return { key: c.center, label: centerLabel(c.center) || 'Sans centre', n: list.length, workers: c.workers, cmp: c.cmp, total: list.reduce((a, r) => a + r[fam.value], 0), cells }
    })
})
// 0 contre 0 : rien dessous (règle A14 de Service : pas de comparaison entre deux zéros)
const centerSub = (c) => (!MV.value?.comparable || c.cmp == null ? '—' : !c.total && !c.cmp ? '' : nf(c.cmp))
const centerTip = (col, c) => (col.cmp && MV.value?.comparable && c.cmp != null ? `Total ${cmpWord.value} du centre : ${nf(c.cmp)}${variation(c.total, c.cmp) ? ` (${variation(c.total, c.cmp)})` : ''}` : undefined)
const totalTip = (c) => (!c.cmp ? undefined : f.kinds.length ? `Somme des agents du tableau ; toutes les alertes ${famWord.value} de la page et leur comparaison : Par type d'alerte` : `Toutes les alertes ${famWord.value} de la page ; dessous : ${M.value?.comparable ? cmpText.value : 'pas de comparaison possible'}${M.value?.comparable && R.d && variation(R.d.families[fam.value].n, R.d.families[fam.value].cmp) ? ` (${variation(R.d.families[fam.value].n, R.d.families[fam.value].cmp)})` : ''}`)
const cellTip = (c, r) => {
    if (c.cmp && M.value?.comparable) return r.cmp != null ? `Total ${cmpWord.value} : ${nf(r.cmp)}${variation(r[fam.value], r.cmp) ? ` (${variation(r[fam.value], r.cmp)})` : ''}` : `Pas de valeur ${cmpWord.value} : il n'a pas travaillé sur la période comparée`
    return c.val(r) == null ? NM.value : undefined
}
// Sous le Total d'un agent : sa valeur de la période comparée (forme « Valeur comparée » du Dashboard), brute ;
// « — » s'il n'a pas travaillé sur la période comparée (un 0 y laisserait croire qu'il a fait mieux ; revue A6)
// Ligne Total (sans r) : la valeur comparée de toute la page, celle de Par type d'alerte (la ligne Total est alors la somme de
// toutes les alertes de la famille) ; avec le filtre Alerte, la ligne ne compte que les agents de ces types : rien dessous
const subOf = (c, r) => (!c.cmp ? '' : !r ? (f.kinds.length || !R.d ? '' : !M.value?.comparable ? '—' : nf(R.d.families[fam.value].cmp)) : !M.value?.comparable || r.cmp == null ? '—' : nf(r.cmp))
// Ligne Total : « N sur M avec alerte » ; avec le filtre Alerte, les agents qui ont ce type (revue A5)
const rankWho = computed(() => (f.kinds.length === 1 ? 'avec ce type' : f.kinds.length ? 'avec ces types' : 'avec alerte'))
const rankWhoTip = computed(() => {
    const n = nf(R.d?.ranking?.length ?? 0), w = nf(R.d?.workers ?? 0)
    const what = f.kinds.length ? `au moins une alerte ${f.kinds.map((k) => `« ${KIND[k]?.label} »`).join(' ou ')}` : `au moins une alerte ${famWord.value}`
    return `${n} agents avec ${what}, sur ${w} ayant travaillé sur la période (ou eu une alerte)`
})
const agentSub = (r) => [full(r.agent, r.name), centerLabel(r.center)].filter(Boolean).join(' · ')
const sepCls = (cols, i) => [(i === 0 || cols[i].gs) && 'gs', cols[i + 1]?.gs && 'ge']

// ─── Par type d'alerte ────────────────────────────────────────────────────────
// Une ligne par type : Alertes | période comparée | Agents | Part (des agents ayant travaillé), sur une ligne
// Téléphone : le mot-clé du type (celui des en-têtes du classement), sur une ligne ; le libellé entier dans l'infobulle
// (au singulier : c'est le nom d'un type ou d'une alerte, pas un nombre ; premiers mots du libellé, règle N1 du tour 3)
const ONE = { reload: 'Page rechargée', closed: 'Page fermée', phone: 'Téléphone éteint', hangup: 'Raccroché', transfer: 'Transfert < 10 s', hold: 'Attente 20 min', lost: 'Sonnerie perdue', ghost: 'Appel libéré', net: 'Coupure réseau', page: 'Page bloquée', mic: 'Micro ou sonnerie', unpause: 'Échec de pause', unverified: 'Non vérifiable' }
const kindName = (x) => (narrow.value ? NB(ONE[x.k] ?? x.label) : x.label)
const sk = computed(() => !R.d)
const typeTable = computed(() => {
    const d = R.d
    // Premier chargement : la même table, six rangées vides (barres posées par .sk-t)
    if (!d) return { cls: 'dense pin', first: 'Alerte', w2: false, lw: '300px', cols: ['Alertes', cmpHead.value, 'Agents', 'Part'].map((label) => ({ label })), rows: Array.from({ length: 6 }, (_, i) => ({ key: `sk${i}`, label: '', cells: Array.from({ length: 4 }, () => ({ v: '' })) })) }
    const w = d.workers
    const cmpCell = (n, c) => ({ v: M.value.comparable ? nf(c) : '—', tip: M.value.comparable && c != null ? `${nf(c)} contre ${nf(n)} sur la période${variation(n, c) ? ` (${variation(n, c)})` : ''}` : cmpTip.value })
    const partCell = (n) => ({ v: w ? pc((n / w) * 100) : '—', tip: w ? `${nf(n)} des ${nf(w)} agents ayant travaillé` : undefined })
    const nmCells = () => Array.from({ length: 4 }, () => ({ v: '—', tip: cap(NM.value) }))
    const rows = []
    for (const fk of ['behaviour', 'technical']) {
        const t = d.families[fk]
        rows.push({ key: fk, label: FAMILY[fk], strong: true, cls: 'r-total', ltip: `Toutes les alertes ${fk === 'behaviour' ? 'de comportement' : 'techniques'}`, link: `fam:${fk}`, cells: [{ v: nf(t.n) }, cmpCell(t.n, t.cmp), { v: nf(t.agents) }, partCell(t.agents)] })
        for (const x of KINDS[fk]) {
            const s = d.kinds[x.k]
            if (x.k === 'other' && !s.n && !s.cmp) continue
            const m = isMeasured(x.k)
            rows.push({ key: x.k, label: kindName(x), sw: x.c, ltip: `${narrow.value ? `${x.label} : ` : ''}${kindTip(x)}`, link: `kind:${x.k}`, cells: m ? [{ v: nf(s.n) }, cmpCell(s.n, s.cmp), { v: nf(s.agents) }, partCell(s.agents)] : nmCells() })
        }
    }
    return {
        cls: 'dense pin', first: 'Alerte',
        cols: [
            { label: 'Alertes', tip: 'Nombre d\'alertes sur la période' },
            { label: cmpHead.value, tip: cmpTip.value },
            { label: 'Agents', tip: 'Agents qui en ont eu au moins une' },
            { label: 'Part', tip: `Part des ${nf(w)} agents ayant travaillé sur la période (ou eu une alerte)` },
        ],
        // En-tête d'une ligne : 40 px, comme la liste et le déroulé (revue D4, finition 2)
        w2: false, lw: '300px', rows,
    }
})
function pickType(link) {
    const [what, k] = link.split(':')
    if (what === 'fam') { f.family = k; f.kinds = []; return }
    const famK = KIND[k].fam
    const same = f.family === famK && f.kinds.length === 1 && f.kinds[0] === k
    if (f.family !== famK) f.family = famK
    // Après le changement de famille (qui vide le filtre) : le type choisi, ou rien sur un second clic
    setTimeout(() => { f.kinds = same ? [] : [k] })
}

// ─── Alertes (liste) ──────────────────────────────────────────────────────────
const multiDay = computed(() => f.period !== 'day')
const when = (iso) => (multiDay.value ? `${dayCell(parisDay(iso))} ${hmn(iso)}` : hms(iso))
// Liste d'enregistrements : ListTable + ListPager (« 1–50 sur 69 », dans la carte ; revue D2), la plus récente d'abord
const goPage = (n) => { f.page = Math.min(Math.max(1, n), R.d?.lastPage ?? 1) }
const listPager = computed(() => (R.d ? { page: Number(R.d.page), last_page: R.d.lastPage, total: R.d.total, per_page: R.d.perPage ?? f.per_page } : null))
// Colonne Appel seulement si une alerte de la page a un appel (l'ancien journal n'en a jamais)
// (squelette : ce que la source de la période donne, presence_events seulement ; revues D2, N5 de la finition 3)
const hasCall = computed(() => (R.d ? R.d.items.some((a) => a.callId) : guess.value?.source !== 'legacy'))
// Colonne Détail seulement si une alerte de la page en a un (même règle que Appel) : un appel manqué de l'ancien journal
// n'a ni durée ni appel, son détail ne ferait que redire « Appel manqué » (revues D3, N1, O4 de la finition 2) ;
// la dernière colonne de texte prend alors la place qui reste
// (squelette : l'ancien journal n'a de détail que pour les alertes techniques)
const hasDet = computed(() => (R.d ? R.d.items.some((a) => detailOf(a)) : f.family === 'technical' || guess.value?.source !== 'legacy'))
const listCols = computed(() => [
    { k: 'at', label: multiDay.value ? 'Date' : 'Heure', l: true, cls: 'when' },
    { k: 'agent', label: 'Agent', l: true, cls: 'ag' },
    { k: 'kind', label: 'Alerte', l: true, cls: hasDet.value ? 'al' : 'al det' },
    ...(hasDet.value ? [{ k: 'det', label: 'Détail', l: true, cls: 'det', cellCls: (a) => !detailOf(a) && 'zero' }] : []),
    ...(hasCall.value ? [{ k: 'call', label: 'Appel' }] : []),
])
// Agent dans la liste : identifiant et prénom, puis le centre en gris (« dedi038 Tahiana · Madagascar » ; revue O2)
const agentLine = (a) => centerLabel(a.center)

// ─── Fenêtre d'un agent ──────────────────────────────────────────────────────
const A = reactive({ d: null, error: false, loading: false, day: '', feed: 'all', key: '', focus: '', flash: '' })
const agentOpen = computed({ get: () => !!f.agent, set: (v) => { if (!v) f.agent = '' } })
const openAgent = (name) => { f.agent = name }
// Depuis une alerte de la liste : la fenêtre de l'agent, déroulé du jour de l'alerte, amené à elle ; la rangée ressort un
// instant puis redevient normale (revues D7, N2 de la finition 2 ; rien ne reste marqué)
async function openAlert(a) {
    f.agent = a.agent
    await nextTick()
    if (multiDay.value) A.day = parisDay(a.at)
    A.focus = String(a.id)
}
watch(() => [A.d, A.focus], async () => {
    if (!A.focus || !A.d?.items?.some((x) => String(x.id) === A.focus)) return
    const id = A.focus
    A.focus = ''
    await nextTick()
    document.querySelector(`[role=dialog] .feed tr[data-id="${CSS.escape(id)}"]`)?.scrollIntoView({ block: 'center' })
    A.flash = id
    setTimeout(() => { if (A.flash === id) A.flash = '' }, 2000)
})
let aseq = 0
async function loadAgent() {
    if (!f.agent) return
    const q = { agent: f.agent, ...periodQ(), ...(A.day ? { day: A.day } : {}) }
    const key = JSON.stringify(q)
    if (key === A.key && (A.d || !A.error)) return
    A.key = key
    const n = ++aseq
    A.error = false
    A.loading = true
    if (A.d?.agent !== f.agent) A.d = null
    try {
        const res = await fetch(`/data/agent-alerts/agent?${new URLSearchParams(q)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        const j = res.ok ? await res.json().catch(() => null) : null
        if (!j?.agent) throw new Error('agent')
        if (n === aseq) A.d = j
    } catch {
        if (n === aseq) { A.error = true; A.key = '' }
    } finally {
        if (n === aseq) A.loading = false
    }
}
watch(() => f.agent, (v, old) => { if (v !== old) { A.day = ''; A.feed = 'all'; A.d = null; A.key = ''; A.focus = ''; A.flash = '' } loadAgent() })
watch(() => [f.period, f.date, f.week, f.end], () => { A.day = ''; loadAgent() })
watch(() => A.day, () => loadAgent())

const AD = computed(() => A.d)
const agentTitle = computed(() => (f.agent ? full(f.agent, AD.value?.name ?? nameById.value[f.agent]) : ''))
// Centre : celui de la fenêtre chargée, sinon celui de la ligne cliquée (même sous-titre en chargement et en erreur ; revue O6)
const agentCenter = computed(() => AD.value?.center ?? (R.d?.ranking ?? []).concat(R.d?.items ?? []).find((r) => r.agent === f.agent)?.center)
const agentSubT = computed(() => [centerLabel(agentCenter.value), periodText.value].filter(Boolean).join(' · '))
const famSum = (counts, fk) => KINDS[fk].reduce((a, x) => a + (counts?.[x.k] ?? 0), 0)
const facts = computed(() => {
    const d = AD.value
    if (!d) return []
    // Total des pauses : celui de la ligne Total du jour par jour (plusieurs jours), sinon la somme des types ;
    // les parties sont arrondies pour que leur somme tombe juste sur ce total
    const multi = !!d.days?.length
    const br = multi ? d.days.reduce((a, y) => a + (y.breakSec ?? 0), 0) : Object.values(d.breakSec).reduce((a, b) => a + b, 0)
    const ent = Object.entries(d.breakSec).filter(([, s]) => s)
    const mins = splitMin(ent.map(([, s]) => s), br)
    // Chaque partie d'un seul tenant (« déjeuner 1 h 01 ») : jamais coupée entre « 1 h » et « 01 » au téléphone
    const brParts = ent.map(([k], i) => NB(`${BREAKS[k]} ${durM(mins[i])}`))
    const b = famSum(d.counts, 'behaviour'), t = famSum(d.counts, 'technical')
    // Semaine, 4 semaines : travail, pauses, décrochés et alertes sont dans la ligne Total du jour par jour ;
    // les faits ne donnent que le temps en appel et le détail des pauses
    if (multi) return [['En appel', dur(d.inCallSec)], ...(brParts.length ? [['Détail des pauses', brParts.join(' · ')]] : [])]
    return [
        ['Travail', d.workSec ? `${dur(d.workSec)} · dont ${dur(d.inCallSec)} en appel` : dur(0)],
        ['Pauses', [dur(br), ...brParts].join(' · ')],
        // Espace insécable entre un nombre et son mot : jamais « 1 » en fin de ligne et « technique » dessous (revues D4, O3)
        ['Décrochés', `${nf(d.answered)} · ${NB(`${nf(d.counts.missed)} appel${d.counts.missed > 1 ? 's' : ''}`)} manqué${d.counts.missed > 1 ? 's' : ''}`],
        // Comportement fait seulement d'appels manqués (toujours le cas sur l'ancien journal) : le nombre n'est écrit qu'une
        // fois, après Décrochés (revue O5, finition 2)
        ['Alertes', `${b && b === d.counts.missed ? 'comportement : appels manqués seulement' : NB(`${nf(b)} de`) + ' comportement'} · ${NB(`${nf(t)} technique${t > 1 ? 's' : ''}`)}`],
    ]
})
const reviewQ = () => (f.period === 'week' ? `period=week&week=${f.week}` : f.period === 'weeks' ? `period=weeks&end=${f.end}` : `date=${f.date}`)
const links = computed(() => {
    const m = M.value
    if (!m || !f.agent) return []
    const a = encodeURIComponent(f.agent)
    const out = [
        { href: `/calls?agent_name=${a}&date_from=${m.from}&date_to=${m.to}`, label: 'Ses appels' },
        { href: `/calls-to-review?agent=${a}&${reviewQ()}`, label: 'Ses appels à vérifier' },
    ]
    if (f.period === 'day' && m.today) out.push({ href: '/live', label: 'Sa journée sur Live' })
    return out
})
// Jour par jour : mêmes colonnes que le classement (sans comparaison ni Dernière)
const daysCols = (ks) => [
    ...ks.map((x, i) => ({ label: x.short, sw: x.c, tip: kindTip(x), cls: i === 0 ? 'gs' : '' })),
    { label: 'Total', tip: `Alertes ${famWord.value}`, cls: 'strong' },
    { label: 'Total', tip: `Alertes ${other.value === 'behaviour' ? 'de comportement' : 'techniques'}`, cls: 'gs' },
    { label: 'Décrochés', cls: 'gs' }, { label: 'Travail', tip: V5_TIP }, { label: 'Pauses', tip: BREAK_TIP },
]
const daysGroups = (ks) => [{ label: FAMILY[fam.value], span: ks.length + 1 }, { label: FAMILY[other.value], span: 1, gs: true }, { label: 'Activité', span: 3, gs: true }]
// Fenêtre en chargement (Semaine, 4 semaines) : le même jour par jour, vrais en-têtes, une rangée par jour et une barre par
// case (.sk-t) ; la fenêtre a déjà sa forme et sa largeur (revue D1, finition 3)
const daysSk = computed(() => {
    const ks = KINDS[fam.value].filter((x) => x.k !== 'other')
    const n = (f.period === 'weeks' ? 28 : 7) + 1
    return { cls: 'dense pin', first: 'Jour', cols: daysCols(ks), groups: daysGroups(ks), rows: Array.from({ length: n }, (_, i) => ({ key: `sk${i}`, label: '', cells: daysCols(ks).map(() => ({ v: '' })) })) }
})
// Jour sans travail (aucune période de travail ni appel décroché), samedi et dimanche compris : grisé (.sun du thème)
const noWorkDay = (y) => !(Number(y.workSec) > 0) && !(Number(y.answered) > 0)
const daysTable = computed(() => {
    const d = AD.value
    if (!d?.days?.length) return null
    const ks = KINDS[fam.value].filter((x) => x.k !== 'other' || d.days.some((y) => y.counts.other))
    const cols = daysCols(ks)
    // Durées : une forme par colonne (durCol) ; zéro « 0 min » en gris (règle NIL du kit)
    const fw = durCol(d.days.map((y) => y.workSec)), fb = durCol(d.days.map((y) => y.breakSec))
    const durCell = (v) => ({ v })
    const cellsOf = (counts, answered, work, brk, total) => [
        ...ks.map((x, i) => (isMeasured(x.k) ? { v: nf(counts[x.k] ?? 0), cls: i === 0 ? 'gs' : '' } : { v: '—', tip: cap(NM.value), cls: i === 0 ? 'gs' : '' })),
        { v: nf(famSum(counts, fam.value)), cls: 'strong' },
        { v: nf(famSum(counts, other.value)), cls: 'gs' },
        { v: nf(answered), cls: 'gs' }, durCell(total ? fw.total(work) : fw(work)), durCell(total ? fb.total(brk) : fb(brk)),
    ]
    const tot = Object.fromEntries(Object.keys(KIND).map((k) => [k, d.days.reduce((a, y) => a + (y.counts[k] ?? 0), 0)]))
    const sum = (k) => d.days.reduce((a, y) => a + (y[k] ?? 0), 0)
    const rows = [
        { key: 'total', label: 'Total', strong: true, cls: 'r-total', cells: cellsOf(tot, sum('answered'), sum('workSec'), sum('breakSec'), true) },
        ...d.days.map((y) => ({ key: y.date, label: dayCell(y.date), ltip: cap(longDate(y.date)), cls: noWorkDay(y) ? 'sun' : '', link: y.date, cells: cellsOf(y.counts, y.answered, y.workSec, y.breakSec) })),
    ]
    return { cls: 'dense pin', first: 'Jour', cols, groups: daysGroups(ks), rows }
})
const feed = computed(() => {
    const list = AD.value?.items ?? []
    return A.feed === 'all' ? list : list.filter((x) => x.family === A.feed)
})
const feedLabel = (x) => {
    if (x.family !== 'info') return KIND[x.kind] ? kindName(KIND[x.kind]) : x.kind
    if (x.kind === 'start') return 'Début de journée'
    if (x.kind === 'end') return 'Fin de journée'
    if (x.kind === 'carry') return 'Suite de la veille'
    return cap(BREAKS[x.detail?.type] ?? 'pause')
}
// Fin de pause refusée alors qu'aucune pause n'était ouverte (la page se croyait en pause) : le déroulé le dit,
// sinon on lit une fin de pause sans pause au-dessus (revue D6 du tour 3 ; dedi038 le 15/10 à 23:46:13)
const breakOpenAt = (iso) => (AD.value?.items ?? []).some((y) => y.kind === 'break' && y.family === 'info' && y.at <= iso && (!y.detail?.until || y.detail.until >= iso))
const feedDetail = (x) => {
    if (x.family !== 'info' && x.detail?.event === 'legacy_end_break_failed' && !breakOpenAt(x.at)) return `${detailOf(x)} : aucune pause en cours`
    if (x.family !== 'info') return detailOf(x)
    // Période commencée la veille : sa partie de ce jour, comptée dans Travail ou Pauses (revue O1, finition 2)
    if (x.detail?.carry) return `${x.kind === 'carry' ? 'Travail' : 'Suite de la veille'}, jusqu'à ${x.detail.until ? `${hmn(x.detail.until)} (${span(x.detail.seconds)})` : 'la fin du jour'}`
    if (x.kind === 'break') return x.detail?.until ? `Jusqu'à ${hmn(x.detail.until)} (${span(x.detail.seconds)})` : `${M.value?.today && parisDay(x.at) === props.today ? 'En cours' : 'Sans fin enregistrée'} (${span(x.detail?.seconds)})`
    if (x.kind === 'end' && x.detail?.nextDay) return 'Le lendemain, après minuit'
    return ''
}
// Colonne Appel seulement si une ligne du déroulé a un appel (même règle que la liste)
const feedHasCall = computed(() => !!AD.value?.items?.some((x) => x.callId))
const allOfAgent = () => { const a = f.agent; f.agents = [a]; f.agent = '' }

// ─── Incidents collectifs ────────────────────────────────────────────────────
const incOpen = ref(false)
const incTable = computed(() => {
    const list = R.d?.incidents ?? []
    const who = (x) => [x.silent != null ? `${nf(x.silent)} silencieux sur ${nf(x.active)} actifs` : '', x.noRing != null ? `${nf(x.noRing)} sans sonnerie sur ${nf(x.onPbx)} sur notre serveur` : ''].filter(Boolean).join(' · ')
    return list.map((x) => ({ at: when(x.at), dur: x.seconds ? span(x.seconds) : 'moins d\'1 min', who: who(x) || '—' }))
})

// ─── États (contrôles ui:check / ui:shots, hors production) ─────────────────
// window.__uiStates : les états que la vue affichée peut montrer ; window.__uiSetState(nom) : promesse résolue une fois l'état affiché
if (import.meta.env.DEV) {
    const later = (ms) => new Promise((r) => setTimeout(r, ms))
    // Un filtre changé recharge et réécrit l'adresse après 300 ms (useFilters) : on attend les deux (marge pour une machine chargée)
    const settle = async () => { await later(800); for (let i = 0; i < 300 && (R.loading || A.loading); i++) await later(100); await nextTick() }
    const firstAgent = () => R.d?.ranking?.[0]?.agent ?? R.d?.items?.[0]?.agent ?? ''
    // Fenêtre d'un agent ouverte, puis chargement ou erreur figés (la requête en cours est ignorée)
    const agentFrozen = async (st) => { f.agent = firstAgent(); await nextTick(); aseq++; Object.assign(A, { d: null, key: '', loading: st === 'loading', error: st === 'error' }) }
    const SET = {
        chargement: () => { seq++; Object.assign(R, { d: null, error: false, loading: true, key: '' }) },
        erreur: () => { seq++; Object.assign(R, { d: null, error: true, loading: false, key: '' }) },
        actualisation: () => { R.loading = true },
        'erreur-actualisation': () => { seq++; Object.assign(R, { error: true, loading: false, key: '' }) },
        // Aucune alerte de la famille affichée : classement, liste et lignes de la famille dans Par type à zéro (revue O3)
        'sans-alerte': () => {
            const zero = (x) => ({ ...x, n: 0, agents: 0 })
            const kinds = { ...R.d.kinds }
            for (const x of KINDS[f.family]) kinds[x.k] = zero(kinds[x.k])
            R.d = { ...R.d, ranking: [], items: [], total: 0, lastPage: 1, page: 1, kinds, families: { ...R.d.families, [f.family]: zero(R.d.families[f.family]) } }
        },
        // Tous les types relevés, avec des nombres du cas chargé de la période (jusqu'à 5 chiffres sur 4 semaines) : la base
        // locale n'a pas presence_events, les colonnes de types y sont en « — » (revue D8, finition 2 ; données fictives,
        // dans le navigateur seulement)
        'colonnes-pleines': () => {
            const big = { day: 40, week: 400, weeks: 3000 }[f.period]
            const all = Object.keys(KIND)
            // « Autre » reste à zéro (fait inconnu, rare) : sa colonne n'apparaît que s'il y en a
            const ranking = R.d.ranking.map((r, i) => {
                const counts = Object.fromEntries(all.map((k, j) => [k, k === 'other' ? 0 : i === 0 ? big * 4 + j : ((i * 7 + j * 13) % 11) * Math.ceil(big / 10)]))
                const b = KINDS.behaviour.reduce((a, x) => a + counts[x.k], 0), t = KINDS.technical.reduce((a, x) => a + counts[x.k], 0)
                return { ...r, counts, behaviour: b, technical: t, cmp: r.cmp == null ? null : Math.round((f.family === 'behaviour' ? b : t) * 0.9) }
            })
            const kinds = Object.fromEntries(all.map((k) => { const n = ranking.reduce((a, r) => a + r.counts[k], 0); return [k, { n, cmp: Math.round(n * 1.1), agents: ranking.filter((r) => r.counts[k]).length }] }))
            const fam = (fk) => { const n = KINDS[fk].reduce((a, x) => a + kinds[x.k].n, 0); return { n, cmp: Math.round(n * 1.1), agents: ranking.filter((r) => r[fk]).length } }
            R.d = { ...R.d, meta: { ...R.d.meta, measured: all, partial: [], comparable: true, cmpFrom: R.d.meta.cmpFrom ?? R.d.meta.from, cmpTo: R.d.meta.cmpTo ?? R.d.meta.to }, ranking, kinds, families: { behaviour: fam('behaviour'), technical: fam('technical') } }
        },
        'sans-travail': () => { R.d = { ...R.d, workers: 0, ranking: [], items: [], total: 0, lastPage: 1, page: 1, families: { behaviour: { ...R.d.families.behaviour, n: 0 }, technical: { ...R.d.families.technical, n: 0 } } } },
        'tri-agent': () => { sortBy('agent') },
        'famille-technique': async () => { f.family = 'technical'; await settle() },
        'filtre-alerte': async () => { f.kinds = [KINDS[f.family][0].k]; await settle() },
        'filtre-centre': async () => { f.centers = [props.centers[0].value]; await settle() },
        'page-2': async () => { f.page = 2; await settle() },
        incidents: () => { incOpen.value = true },
        'fenetre-agent': async () => { f.agent = firstAgent(); await settle() },
        'fenetre-agent-technique': async () => { f.agent = firstAgent(); await settle(); A.feed = 'technical' },
        'fenetre-agent-un-jour': async () => { f.agent = firstAgent(); await settle(); A.day = AD.value?.days?.find((y) => y.workSec)?.date ?? AD.value?.days?.[0]?.date ?? ''; await settle() },
        'fenetre-agent-chargement': () => agentFrozen('loading'),
        'fenetre-agent-erreur': () => agentFrozen('error'),
    }
    const names = computed(() => {
        const out = ['chargement', 'erreur']
        const d = R.d
        if (!d) return out
        // 4 semaines : 13 s de calcul par chargement, et chaque état recharge la page ; les états de forme sont les mêmes
        // qu'en Semaine (même mise en page) : seul le déroulé d'un jour de la fenêtre y est déclaré
        if (f.period === 'weeks') return [...out, ...(d.ranking.length ? ['colonnes-pleines'] : []), ...(firstAgent() ? ['fenetre-agent-un-jour'] : [])]
        out.push('sans-alerte', 'sans-travail')
        if (d.ranking.length) out.push('colonnes-pleines')
        // Actualisation : déclarée sur toute vue (pas seulement aujourd'hui) pour être vue avec des chiffres gardés (revue D4)
        out.push('actualisation', 'erreur-actualisation')
        if (f.family === 'behaviour') out.push('famille-technique')
        if (d.ranking.length) out.push('tri-agent', 'filtre-alerte')
        if (props.centers.length) out.push('filtre-centre')
        if (d.lastPage > 1) out.push('page-2')
        if (d.incidents.length) out.push('incidents')
        if (firstAgent()) {
            out.push('fenetre-agent', 'fenetre-agent-technique', 'fenetre-agent-chargement', 'fenetre-agent-erreur')
            if (multiDay.value) out.push('fenetre-agent-un-jour')
        }
        return out
    })
    watch(names, (n) => { window.__uiStates = n }, { immediate: true })
    window.__uiSetState = async (name) => {
        if (!SET[name]) throw new Error(`état inconnu : ${name}`)
        for (let i = 0; i < 300 && (R.loading || (!R.d && !R.error)); i++) await later(100)
        // Chargement en échec (serveur saturé) : le dire, au lieu d'appliquer un état sur une vue sans données
        if (!R.d && !['chargement', 'erreur'].includes(name)) throw new Error(`état « ${name} » : la vue n'a pas chargé ses données`)
        await SET[name]()
        await nextTick()
    }
    onBeforeUnmount(() => { delete window.__uiStates; delete window.__uiSetState })
}
</script>

<template>
    <Head title="Alertes agents" />
    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <h1 class="ui-h1">Alertes agents</h1>
                <div class="ui-seg" role="group" aria-label="Période">
                    <button v-for="[k, l] in [['day', 'Jour'], ['week', 'Semaine'], ['weeks', '4 semaines']]" :key="k" type="button" :class="f.period === k && 'on'" @click="f.period = k">{{ l }}</button>
                </div>
                <DayStepper v-if="f.period === 'day'" v-model="f.date" :max="today" />
                <WeekStepper v-else-if="f.period === 'week'" v-model="f.week" :max="thisWeek" />
                <WeekStepper v-else v-model="f.end" :span="4" :max="lastDoneWeek" />
                <!-- Actualisation impossible, chiffres gardés : dans l'en-tête, avec leur heure, sans décaler la page (comme Service) -->
                <div class="ui-head-aside">
                    <template v-if="R.error && R.d"><span class="ui-fresh err">Non actualisé depuis {{ atTxt }}</span><button type="button" class="ui-btn" :disabled="R.loading" @click="load(true)">Réessayer</button></template>
                    <span v-else-if="M?.today && R.at" class="ui-fresh">{{ fresh }}</span>
                </div>
            </div>

            <div class="frow">
                <div class="ui-seg" role="group" aria-label="Famille d'alertes">
                    <button v-for="(l, k) in FAMILY" :key="k" type="button" :class="f.family === k && 'on'" @click="f.family = k">{{ l }}</button>
                </div>
                <FilterPills :filters="f" :fields="FIELDS" :options="{}" :duration="false" />
            </div>

            <Notice v-if="R.error && !R.d" tone="error" text="Impossible de charger les alertes." action="Réessayer" :busy="R.loading" :closable="false" @act="load(true)" />

            <p v-if="R.d && noWork" class="ui-note">{{ noWork }} <button type="button" class="ui-more" @click="prevPeriod">{{ prevLabel }}</button></p>

            <!-- Premier chargement (sk) : les mêmes blocs, avec leurs vrais en-têtes et une barre par case, à la hauteur des
                 rangées chargées : rien ne bouge à l'arrivée des chiffres (revue D1, finition 2) -->
            <template v-else-if="R.d || !R.error">
                <!-- ═══ Par agent ═══ -->
                <section class="ui-block" :class="R.loading && R.d && 'ui-dim'">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Par agent</h2>
                        <span v-if="cmpText && (sk || rankRows.length)" class="ui-sec-sub">{{ cmpText }}</span>
                    </div>
                    <!-- Aucune alerte : un message, pas de tableau sans chiffres ni de comparaison (revue D2, finition 2) -->
                    <p v-if="!sk && !rankRows.length" class="ui-note">{{ emptyText }}</p>
                    <div v-else class="ui-card" data-shot="agent" data-shot-click="tbody tr.r-ag >> nth=0">
                        <div class="ui-twrap" :class="rankS.more.value && 'more'"><div ref="rankBox" class="ui-tscroll">
                            <table class="ui-table grouped dense pin rank" :class="rankS.scrolled.value && 'scrolled'" :style="{ '--pin-w': `${rankS.pinW.value}px` }">
                                <thead>
                                    <tr class="grp">
                                        <th class="ge" />
                                        <th v-for="(g, i) in rankGroups" :key="i" :colspan="g.span" :class="[g.label && 'g', (g.gs || i === 0) && 'gs', i === rankGroups.length - 1 && 'gl']"><span class="gl-t">{{ g.label }}</span></th>
                                    </tr>
                                    <tr>
                                        <th class="l w2 ge sortable" :class="sortKey === 'agent' && 'sorted'" @click="sortBy('agent')"><ChevronDown v-if="sortKey === 'agent'" :size="12" :stroke-width="2.4" class="sort-i" :class="sort.dir > 0 && 'up'" />Agent</th>
                                        <th v-for="(c, i) in rankCols" :key="c.k" class="w2 sortable" :class="[...sepCls(rankCols, i), sortKey === c.k && 'sorted', c.sw && 'has-sw']" :title="c.tip" @click="sortBy(c.k)">
                                            <i v-if="c.sw" class="ui-sw top" :class="`c-${c.sw}`" />
                                            <template v-for="(l, j) in hlines(c.label)" :key="j">{{ j ? ' ' : '' }}<span class="hp"><ChevronDown v-if="sortKey === c.k && j === hlines(c.label).length - 1" :size="12" :stroke-width="2.4" class="sort-i" :class="sort.dir > 0 && 'up'" />{{ l }}</span></template>
                                            <div v-if="c.sub && (c.k !== 'total' || MV?.comparable)" class="ui-thsub">{{ NB(c.sub) }}</div>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template v-if="sk">
                                        <tr v-for="n in 6" :key="n" class="r-plain sk-row">
                                            <td class="l ge"><div class="ui-sk" /><div class="ui-sk s" :class="!f.centers.length && 'c'" /></td>
                                            <td v-for="(c, i) in rankCols" :key="c.k" :class="[...sepCls(rankCols, i), `k-${c.k}`]"><div class="ui-sk" /></td>
                                        </tr>
                                    </template>
                                    <template v-else>
                                        <tr class="r-total">
                                            <td class="l ge" :title="rankWhoTip"><div class="lbl">{{ nf(rankRows.length) }} sur {{ nf(R.d.workers) }}</div><div class="sub">{{ rankWho }}</div></td>
                                            <td v-for="(c, i) in rankCols" :key="c.k" :class="[...sepCls(rankCols, i), isNil(rankTotal[i]) && 'zero']" :title="totalTip(c)"><div class="v">{{ rankTotal[i] }}</div><div class="d" :class="subOf(c) && isNil(subOf(c)) && 'nil'">{{ subOf(c) }}</div></td>
                                        </tr>
                                        <tr v-for="c in centerRows" :key="`c-${c.key}`" class="r-sub" :class="[c.key ? 'r-link' : 'r-plain', c === centerRows.at(-1) && 'c-last']" @click="c.key && (f.centers = [c.key])">
                                            <td class="l ge" :title="`${nf(c.n)} agents du centre ${rankWho}, sur ${nf(c.workers)} ayant travaillé${c.key ? ' ; clic : ne voir que ce centre' : ''}`"><div class="lbl">{{ c.label }}</div><div class="sub">{{ nf(c.n) }} sur {{ nf(c.workers) }} {{ rankWho }}</div></td>
                                            <td v-for="(col, i) in rankCols" :key="col.k" :class="[...sepCls(rankCols, i), col.strong && 'strong', isNil(c.cells[i]) && 'zero']" :title="centerTip(col, c)"><div class="v">{{ c.cells[i] }}</div><div class="d" :class="col.cmp && isNil(centerSub(c)) && 'nil'">{{ col.cmp ? centerSub(c) : '' }}</div></td>
                                        </tr>
                                        <tr v-for="r in rankRows" :key="r.agent" class="r-link r-ag" @click="openAgent(r.agent)">
                                            <td class="l ge" :title="agentSub(r)"><div class="lbl">{{ full(r.agent, r.name) }}</div><div class="sub">{{ f.centers.length === 1 ? '\u00a0' : centerLabel(r.center) || '\u00a0' }}</div></td>
                                            <td v-for="(c, i) in rankCols" :key="c.k" :class="[...sepCls(rankCols, i), c.strong && 'strong', isNil(c.f(c.val(r))) && 'zero']" :title="cellTip(c, r)"><div class="v">{{ c.f(c.val(r)) }}</div><div class="d" :class="subOf(c, r) && isNil(subOf(c, r)) && 'nil'">{{ subOf(c, r) }}</div></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div></div>
                    </div>
                </section>

                <!-- ═══ Par type d'alerte ═══ -->
                <section class="ui-block" :class="R.loading && R.d && 'ui-dim'">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Par type d'alerte</h2>
                        <span v-if="cmpText" class="ui-sec-sub">{{ cmpText }}</span>
                        <div v-if="R.d?.incidents.length" class="ui-sec-tools">
                            <button type="button" class="ui-more" data-shot="incidents" @click="incOpen = true">{{ nf(R.d.incidents.length) }} incident{{ R.d.incidents.length > 1 ? 's' : '' }} collectif{{ R.d.incidents.length > 1 ? 's' : '' }}<ChevronRight :size="14" :stroke-width="2" /></button>
                        </div>
                    </div>
                    <div class="ui-card narrow" :class="sk && 'sk-t'"><ModelTable :t="typeTable" @row="pickType" /></div>
                </section>

                <!-- ═══ Alertes ═══ -->
                <!-- Liste d'enregistrements : ListTable, pied « 1–50 sur 69 » dans la carte (comme Appels, Numéros, Sources) -->
                <!-- Aucune alerte : pas de liste (le message est dans Par agent, une seule fois ; revue D2, finition 2) -->
                <section v-if="sk || R.d.total" class="ui-block">
                    <div class="ui-sec"><h2 class="ui-h2">Alertes</h2></div>
                    <div class="ui-card alist" :class="[!hasDet && !hasCall && 'bounded', multiDay && 'multi']" data-shot="alerte" data-shot-click="tbody tr.r-link >> nth=0">
                        <ListTable :cols="listCols" :rows="R.d?.items ?? null" :skeleton="6" :pager="listPager" :busy="R.loading && !!R.d" :empty="emptyText" link @row="openAlert" @page="goPage" @per-page="(n) => (f.per_page = n)">
                            <template #c-at="{ r: a }"><div class="v" :title="narrow && !multiDay ? hms(a.at) : undefined">{{ narrow && !multiDay ? hmn(a.at) : when(a.at) }}</div></template>
                            <template #c-agent="{ r: a }"><div class="v" :title="agentSub(a)"><span class="lbl">{{ full(a.agent, a.name) }}</span><span v-if="agentLine(a)" class="ag-n">{{ agentLine(a) }}</span></div></template>
                            <template #c-kind="{ r: a }"><div class="v" :title="narrow ? KIND[a.kind]?.label : undefined"><span class="ui-ctag" :class="`c-${KIND[a.kind]?.c ?? 'gray'}`">{{ KIND[a.kind] ? kindName(KIND[a.kind]) : a.kind }}</span></div></template>
                            <template #c-det="{ r: a }"><div class="v">{{ detailOf(a) || '—' }}</div></template>
                            <template #c-call="{ r: a }"><div class="v"><a v-if="a.callId" class="ui-more" :href="`/calls?appel=${a.callId}`" target="_blank" rel="noopener" @click.stop>Voir l'appel<ChevronRight :size="14" :stroke-width="2" /></a><template v-else>—</template></div></template>
                        </ListTable>
                    </div>
                </section>
            </template>
        </div>

        <!-- ═══ Fenêtre d'un agent ═══ -->
        <!-- Largeur du contenu (fit, comme Service) ; Semaine et 4 semaines : option wide du kit (C8) pour les 14 colonnes du jour par jour, sauf en erreur -->
        <DetailDialog v-model:open="agentOpen" fit link :wide="multiDay && !A.error" :title="agentTitle" :sub="agentSubT">
            <!-- Erreur et chargement : la largeur de la fenêtre chargée, bandeau sur toute la largeur (revues D1, D5, finition 3) -->
            <div v-if="A.error" class="ui-dlg-flat agent-dlg dlg-err" :class="multiDay && 'multi'"><Notice tone="error" text="Impossible de charger les alertes de l'agent." action="Réessayer" :busy="A.loading" :closable="false" @act="loadAgent" /></div>
            <!-- Chargement : les mêmes blocs que la fenêtre chargée (faits, liens, jour par jour ou déroulé avec ses en-têtes) -->
            <div v-else-if="!AD" class="ui-dlg-flat agent-dlg dlg-sk" :class="multiDay && 'multi'" aria-busy="true">
                <div class="top">
                    <dl class="ui-facts facts">
                        <template v-for="n in (multiDay ? 2 : 4)" :key="n"><dt><div class="ui-sk k" /></dt><dd><div class="ui-sk v" /></dd></template>
                    </dl>
                    <div class="links"><div class="ui-sk l" /><div class="ui-sk l" /></div>
                </div>
                <div v-if="multiDay" class="full">
                    <h4 class="ui-dlg-h4">Jour par jour</h4>
                    <div class="ui-tbox sk-t" data-ui-ok><ModelTable :t="daysSk" /></div>
                </div>
                <div v-else class="full">
                    <h4 class="ui-dlg-h4 feed-h">
                        <span>Déroulé de la journée</span>
                        <span class="ui-seg" role="group" aria-label="Famille du fil">
                            <button v-for="[k, l] in [['all', 'Tout'], ['behaviour', 'Comportement'], ['technical', 'Technique']]" :key="k" type="button" :class="A.feed === k && 'on'" disabled>{{ l }}</button>
                        </span>
                    </h4>
                    <div class="ui-tbox">
                        <table class="ui-table dense feed">
                            <thead><tr><th class="l">Heure</th><th v-if="!narrow" class="l fam">Famille</th><th class="l">Événement</th><th class="l">Détail</th></tr></thead>
                            <tbody>
                                <tr v-for="n in 6" :key="n" class="r-plain"><td class="l"><div class="ui-sk t" /></td><td v-if="!narrow" class="l"><div class="ui-sk f" /></td><td class="l"><div class="ui-sk e" /></td><td class="l det"><div class="ui-sk d" /></td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div v-else class="ui-dlg-flat agent-dlg" :class="multiDay && 'multi'">
                <div class="top">
                    <dl class="ui-facts facts">
                        <template v-for="x in facts" :key="x[0]"><dt>{{ x[0] }}</dt><dd>{{ x[1] }}</dd></template>
                    </dl>
                    <div class="links">
                        <a v-for="l in links" :key="l.href" class="ui-more" :href="l.href">{{ l.label }}<ChevronRight :size="14" :stroke-width="2" /></a>
                    </div>
                </div>
                <div v-if="daysTable" class="full">
                    <h4 class="ui-dlg-h4">Jour par jour</h4>
                    <!-- data-ui-ok : jusqu'à 14 colonnes, mêmes colonnes que le classement (revue D9) ; le tableau défile, colonne Jour figée -->
                    <div class="ui-tbox" data-ui-ok><ModelTable :t="daysTable" @row="(d) => (A.day = d)" /></div>
                </div>
                <div v-if="AD.day" class="full">
                    <!-- Le jour choisi dans le titre (plus de pastille propre à la page ; revue D3) -->
                    <h4 class="ui-dlg-h4 feed-h">
                        <span>{{ multiDay && A.day ? `Déroulé du ${longDate(A.day)}` : 'Déroulé de la journée' }}</span>
                        <span class="ui-seg" role="group" aria-label="Famille du fil">
                            <button v-for="[k, l] in [['all', 'Tout'], ['behaviour', 'Comportement'], ['technical', 'Technique']]" :key="k" type="button" :class="A.feed === k && 'on'" @click="A.feed = k">{{ l }}</button>
                        </span>
                    </h4>
                    <div class="ui-tbox"><ScrollBox>
                        <table class="ui-table dense feed">
                            <thead><tr><th class="l">Heure</th><th v-if="!narrow" class="l fam">Famille</th><th class="l">Événement</th><th class="l">Détail</th><th v-if="feedHasCall">Appel</th></tr></thead>
                            <tbody>
                                <tr v-if="!feed.length"><td :colspan="(narrow ? 3 : 4) + (feedHasCall ? 1 : 0)" class="l empty">Aucune alerte ce jour-là.</td></tr>
                                <tr v-for="x in feed" :key="x.id" class="r-plain" :class="[x.family === 'info' && 'info', A.flash && A.flash === String(x.id) && 'flash']" :data-id="x.id">
                                    <td class="l" :title="narrow ? hms(x.at) : undefined">{{ narrow ? hmn(x.at) : hms(x.at) }}</td>
                                    <td v-if="!narrow" class="l ui-muted fam">{{ x.family === 'info' ? '' : FAMILY[x.family] }}</td>
                                    <td class="l ev"><span v-if="x.family !== 'info'" class="ui-ctag" :class="`c-${KIND[x.kind]?.c ?? 'gray'}`">{{ feedLabel(x) }}</span><template v-else>{{ feedLabel(x) }}</template></td>
                                    <!-- Pas de détail : « — » gris, rangées d'information comprises (« Début de journée » ; revue D3, finition 3) -->
                                    <td class="l det" :class="!feedDetail(x) && !(narrow && x.family !== 'info') && 'zero'"><span v-if="narrow && x.family !== 'info'" class="fam-m">{{ FAMILY[x.family] }}{{ feedDetail(x) ? ' · ' : '' }}</span>{{ feedDetail(x) || (narrow && x.family !== 'info' ? '' : '—') }}</td>
                                    <td v-if="feedHasCall" :class="!x.callId && 'zero'"><a v-if="x.callId" class="ui-more" :href="`/calls?appel=${x.callId}`" target="_blank" rel="noopener">Voir l'appel<ChevronRight :size="14" :stroke-width="2" /></a><template v-else>—</template></td>
                                </tr>
                            </tbody>
                        </table>
                    </ScrollBox></div>
                    <p v-if="AD.itemsTotal > 200" class="more-l"><button type="button" class="ui-more" @click="allOfAgent">Ses {{ nf(AD.itemsTotal) }} alertes dans la liste<ChevronRight :size="14" :stroke-width="2" /></button></p>
                </div>
            </div>
        </DetailDialog>

        <!-- ═══ Incidents collectifs ═══ -->
        <DetailDialog v-model:open="incOpen" title="Incidents collectifs" :sub="`tous les centres · ${periodText} · rien n'est reproché aux agents`" fit>
            <div class="ui-dlg-flat">
                <div class="ui-tbox">
                    <table class="ui-table inc">
                        <thead><tr><th class="l">Heure</th><th>Durée</th><th class="l">Agents touchés</th></tr></thead>
                        <tbody>
                            <tr v-for="(x, i) in incTable" :key="i" class="r-plain"><td class="l">{{ x.at }}</td><td>{{ x.dur }}</td><td class="l">{{ x.who }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </DetailDialog>
    </AppLayout>
</template>

<style scoped>
/* Ligne de filtres : la famille, puis les pastilles */
.frow { display: flex; align-items: center; gap: 12px; margin-bottom: -20px; min-width: 0; }
.frow > :last-child { min-width: 0; }
/* Classement (exception écrite à la main) : flèche de tri devant la dernière ligne du libellé, comme Appels (.sort-i.pre) */
.sort-i { display: inline-block; margin-right: 3px; vertical-align: -1px; }
.sort-i.up { transform: rotate(180deg); }
/* Flèche de tri devant la dernière ligne du libellé, sur la même ligne : le bord droit du texte reste celui des valeurs */
.rank th .hp { white-space: nowrap; }
/* Heures : chiffres de même largeur (colonnes alignées à gauche, hors règle tabulaire du thème) */
.alist :deep(td.when), .feed td:first-child, .inc td:first-child { font-variant-numeric: tabular-nums; }
/* Liste : le détail prend la place qui reste et passe à la ligne */
.alist :deep(td.det), .feed .det { width: 100%; white-space: normal; min-width: 260px; }
.rank td.l .sub { white-space: nowrap; }
/* Rangées des centres : filet marqué sous la dernière, avant les agents (même filet que .r-week du thème) */
.rank tr.c-last + tr td { box-shadow: inset 0 1px 0 var(--line-2); }
/* Liste : identifiant et nom sur une ligne */
.alist :deep(td.ag), .alist :deep(td.when), .alist :deep(td.al) { white-space: nowrap; }
.ag-n { margin-left: 6px; font-size: 12px; color: var(--tx-3); }
/* Liste sans Détail ni Appel (ancien journal) : carte bornée comme Par type d'alerte, juste au-dessus, plutôt que trois
   colonnes dans une carte pleine largeur (revue N4, finition 3) */
.alist.bounded { align-self: flex-start; width: 100%; max-width: 660px; }
/* Squelette de la liste : barres de la largeur des valeurs chargées (« 23:54:55 », « dedi038 Tahiana · Madagascar »,
   « Appel manqué ») pour que les colonnes ne sautent pas à l'arrivée des chiffres (revues D2, N5, finition 3) */
.alist :deep(.lt-skr td.when .ui-sk) { width: 56px; }
.alist.multi :deep(.lt-skr td.when .ui-sk) { width: 96px; }
.alist :deep(.lt-skr td.ag .ui-sk) { width: 200px; }
.alist :deep(.lt-skr td.al .ui-sk) { width: 96px; }
.alist :deep(.lt-skr td.det:not(.al) .ui-sk) { width: 50%; }
.rank thead tr.grp th .gl-t { display: inline-block; }
/* Bloc des types : 4 colonnes, carte bornée (pas en pleine largeur) */
.narrow { align-self: flex-start; width: 100%; max-width: 660px; }
/* Fil de la fenêtre : pleine largeur, seul le détail passe à la ligne */
.agent-dlg .feed { width: 100%; }
.agent-dlg :deep(.ui-table.pin td.l) { white-space: nowrap; }
/* Lien dans une cellule : la hauteur d'une valeur (19 px), pour que toutes les rangées aient la même hauteur */
.feed td { line-height: 19px; }
.ui-table td a.ui-more, .alist :deep(td a.ui-more) { height: 19px; line-height: 19px; vertical-align: top; }
.agent-dlg .feed td.l:not(.det) { white-space: nowrap; }
/* Jour par jour : en-têtes coupés à l'endroit marqué, comme le classement (« Page / fermée » ; revue D6) */
.agent-dlg :deep(th.w2 .hp) { display: block; }
/* Premier chargement : barres de la forme de celles de ListTable (13 px, 19 px avec leurs marges : la hauteur d'une valeur),
   rangées de la hauteur des rangées chargées (classement 54 px : identifiant et sous-ligne ; types 38 px) */
.sk-row .ui-sk { height: 13px; margin: 3px 0; }
.sk-row td.l .ui-sk { width: 79px; }
.sk-row .ui-sk.s { width: 56px; height: 10px; margin-top: 6px; }
/* Sans filtre Centre : la colonne Agent a la largeur des rangées des centres (« 19 sur 28 avec alerte ») */
.sk-row .ui-sk.s.c { width: 118px; }
/* Barres de la largeur des valeurs chargées (nombres de 2 chiffres, « 1 036 », « 202 h ») : les colonnes restent en place */
.sk-row td:not(.l) .ui-sk { width: 20px; }
.sk-row td.k-total .ui-sk, .sk-row td.k-other .ui-sk { width: 24px; }
.sk-row td.k-answered .ui-sk { width: 40px; }
.sk-row td.k-workSec .ui-sk, .sk-row td.k-breakSec .ui-sk { width: 52px; }
.sk-row td:not(.l) .ui-sk { margin-left: auto; }
.sk-t :deep(tbody td)::before { content: ''; display: block; height: 13px; margin: 3px 0; border-radius: 5px; background: var(--bg-muted); animation: ui-sk 1.2s ease-in-out infinite; }
.sk-t :deep(tbody td:not(:first-child))::before { width: 60%; max-width: 48px; margin-left: auto; }
.sk-t :deep(tbody td:first-child)::before { width: 45%; }
/* Alerte ouverte depuis la liste : sa rangée du déroulé ressort, puis redevient normale */
.feed tr.flash td { animation: flash 2s ease-out; }
@keyframes flash { 0%, 35% { background: var(--acc-bg); } 100% { background: transparent; } }
/* Fenêtre d'un agent */
.agent-dlg { align-items: stretch; }
.agent-dlg > .full { max-width: 100%; }
/* Fenêtre large sur ordinateur : les 14 colonnes du jour par jour tiennent à 1 440 sans défilement (au plus la largeur de l'écran) */
/* Faits, puis les liens sur leur ligne : un lien n'est aligné sur aucun fait */
.top { display: flex; flex-direction: column; align-items: flex-start; gap: 14px; }
/* Faits (.ui-facts du thème) : libellés en une colonne à la largeur du plus long (« Détail des pauses ») ; au téléphone,
   110 px (règle du kit) : max-content dans le min() du thème rendait la déclaration invalide (revues D4, N2, finition 3) */
.facts { --facts-lw: max-content; }
@media (max-width: 600px) { .facts { --facts-lw: 110px; } }
/* Fenêtre d'un jour en chargement ou en erreur : la largeur de la fenêtre chargée (848 px avec le déroulé de dedi038),
   au plus l'écran ; Semaine et 4 semaines : le jour par jour du squelette (mêmes colonnes) donne la largeur ; bandeau
   d'erreur sur toute la largeur, comme dans la page (revues D1, D5, finition 3) */
.dlg-sk:not(.multi), .dlg-err { width: min(808px, calc(100vw - 96px)); box-sizing: content-box; }
.dlg-err > :deep(.ui-alert) { align-self: stretch; }
.dlg-sk .top .ui-sk, .dlg-sk .feed .ui-sk { height: 13px; margin: 3px 0; }
.dlg-sk .facts .ui-sk { height: 14px; }
.dlg-sk .facts .ui-sk.k { width: 66px; }
.dlg-sk.multi .facts .ui-sk.k { width: 109px; }
.dlg-sk .sk-t :deep(tbody td:first-child)::before { width: 46px; }
.dlg-sk .facts .ui-sk.v { width: 220px; }
.dlg-sk .links { gap: 6px 20px; }
.dlg-sk .links .ui-sk.l { width: 96px; }
.dlg-sk .feed .ui-sk.t { width: 56px; }
.dlg-sk .feed .ui-sk.f { width: 84px; }
.dlg-sk .feed .ui-sk.e { width: 180px; }
.dlg-sk .feed .ui-sk.d { width: 50%; }
.dlg-sk .ui-seg button:disabled { cursor: default; }
.facts dd { font-variant-numeric: tabular-nums; }
.links { display: flex; flex-wrap: wrap; gap: 6px 20px; }
.feed-h { align-items: center; }
.feed-h > span:first-child { white-space: nowrap; }
.feed-h .ui-seg { margin-left: auto; }
.feed .info td { color: var(--tx-3); }
.feed .info td.zero { color: var(--tx-4); }
.fam-m { display: none; color: var(--tx-3); }
.more-l { margin: 8px 0 0; }
@media (max-width: 900px) {
    .dlg-sk:not(.multi), .dlg-err { width: auto; box-sizing: border-box; }
    .frow { flex-direction: column; align-items: stretch; gap: 10px; margin-bottom: -14px; }
    .frow > .ui-seg { align-self: flex-start; }
    /* Titre du déroulé, puis le choix de famille sur sa propre ligne (entier, pas coupé) */
    .feed-h { flex-wrap: wrap; row-gap: 10px; }
    .feed-h .ui-seg { margin-left: 0; }
    /* Téléphone : la famille passe devant le détail dans le fil, heure sans secondes (revue D7 du tour 3) */
    .fam-m { display: inline; }
    /* Liste et déroulé : une rangée par ligne de texte (heure, agent ou événement d'abord) ; le détail se lit en
       faisant défiler, avec le fondu (passé à la ligne, il faisait des rangées de 1 à 6 lignes ; Finition) */
    .alist :deep(td.det), .feed .det { white-space: nowrap; min-width: 0; width: auto; }
    /* Bloc des types : les quatre colonnes de chiffres tiennent dans l'écran, le libellé passe à la ligne */
    /* (colonnes de 52 px : Part tient à 390 sans défilement, environ 10 px entre « J-7 » et « Agents » ; revue N3, finition 3 ;
       64 px à la revue D7 laissaient Part sous le fondu) */
    .narrow :deep(.ui-table.even th:not(:first-child)), .narrow :deep(.ui-table.even td:not(:first-child)) { min-width: 52px; }
    /* Nom du groupe au début de sa portée, juste après la colonne figée : il reste lisible pendant le défilement */
    .rank thead tr.grp th.g { text-align: left; }
    .rank thead tr.grp th.g .gl-t { position: sticky; left: calc(var(--pin-w) + 5px); }
    .agent-dlg :deep(.ui-table.pin thead tr.grp th.g) { text-align: left; }
    .narrow :deep(.ui-table.even) { width: 100%; }
    .narrow :deep(.ui-table.pin td:first-child) { max-width: none; }
}
@media (max-width: 600px) {
    /* Téléphone : identifiant seul dans la liste (prénom et centre dans l'infobulle, la fenêtre et le filtre Centre), pour
       que le type d'alerte se lise entier avant le fondu : quand, qui, quoi (revues N1, O1, finition 3) */
    .ag-n { display: none; }
    .alist :deep(.lt-skr td.ag .ui-sk) { width: 56px; }
}
</style>
