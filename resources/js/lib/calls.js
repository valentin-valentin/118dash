// Affichage d'un appel (table calls), partagé par la liste des appels et la fiche d'un appel.
import { usePage } from '@inertiajs/vue3'

const TZ = 'Europe/Paris'

export function formatDateTime(value, withSeconds = false) {
    if (!value) return '—'
    return new Date(value).toLocaleString('fr-FR', {
        timeZone: TZ,
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        ...(withSeconds ? { second: '2-digit' } : {}),
    })
}

export function formatDay(value) {
    if (!value) return '—'
    return new Date(value).toLocaleDateString('fr-FR', { timeZone: TZ, weekday: 'short', day: 'numeric', month: 'short' })
}

export function formatTime(value) {
    if (!value) return '—'
    return new Date(value).toLocaleTimeString('fr-FR', { timeZone: TZ, hour: '2-digit', minute: '2-digit', second: '2-digit' })
}

// 0:45, 3:07, 1:02:10
export function formatDuration(seconds) {
    if (seconds === null || seconds === undefined || seconds === '') return '—'
    const s = Math.max(0, Math.round(Number(seconds)))
    const h = Math.floor(s / 3600)
    const m = Math.floor((s % 3600) / 60)
    const r = String(s % 60).padStart(2, '0')
    return h ? `${h}:${String(m).padStart(2, '0')}:${r}` : `${m}:${r}`
}

export function formatEuros(value, decimals = 2) {
    if (value === null || value === undefined || value === '') return '—'
    return `${Number(value).toLocaleString('fr-FR', { minimumFractionDigits: decimals, maximumFractionDigits: decimals })} €`
}

export function formatInt(value) {
    return value === null || value === undefined ? '—' : Number(value).toLocaleString('fr-FR')
}

export function percent(part, total) {
    return total ? `${Math.round((part / total) * 100)} %` : '—'
}

// Découpage de la durée totale : attente avant l'agent (accueil compris), conversation agent, transfert
export function durationParts(call) {
    const total = Number(call.total_duration) || 0
    const agent = Number(call.duration_agent) || 0
    const transfer = Number(call.duration_transfer) || 0
    return { total, agent, transfer, wait: Math.max(0, total - agent - transfer) }
}

// Centre d'appels d'après le nom de l'agent (config/callcenters.php) : noms exacts d'abord, puis préfixe le plus long.
// Les centres optionnels (Madagascar Remote) restent dans leur centre d'origine.
export function centerOf(agentName, centers) {
    if (!agentName) return null
    const active = centers.filter((c) => !c.optional)
    const exact = active.find((c) => c.agents.includes(agentName))
    if (exact) return exact
    let best = null
    let length = 0
    for (const c of active) {
        for (const prefix of c.prefixes) {
            if (agentName.startsWith(prefix) && prefix.length > length) [best, length] = [c, prefix.length]
        }
    }
    return best
}

// Agent : « +33118500999@… » est le service interne 118 500
export function agentLabel(agentName) {
    if (!agentName) return null
    if (agentName === 'ai') return 'Agent IA'
    const internal = agentName.match(/^\+33(\d{6})\d*@/)
    return internal ? `Service ${internal[1]}` : agentName
}

// Prénom d'un agent (table agents, comme Alertes agents : App\Support\Agents::names) : rien quand il répète l'identifiant
// (prepose966) ou que c'est un code de poste (« CC5-3 », poste 3 du centre 5, pas un prénom)
export function firstName(agentName, name) {
    const n = String(name ?? '').trim()
    return !n || n.toLowerCase() === String(agentName ?? '').toLowerCase() || /^CC\d+-\d+$/i.test(n) ? '' : n
}

// Un agent partout de la même façon : identifiant et prénom, « dedi031 Léontine » (names : identifiant → prénom ; par
// défaut, les prénoms partagés par HandleInertiaRequests, pour toutes les pages)
const page = usePage()
export function agentFull(agentName, names) {
    const label = agentLabel(agentName)
    if (!label) return null
    const n = firstName(agentName, (names ?? page?.props?.agentNames)?.[agentName])
    return n ? `${label} ${n}` : label
}

const CARRIERS = {
    FRTE: 'Orange',
    SFR0: 'SFR',
    BOUY: 'Bouygues',
    FRMO: 'Free Mobile',
    FREE: 'Free',
    TRAT: 'Transatel',
    LYCA: 'Lycamobile',
    NRJ: 'NRJ Mobile',
    AFON: 'Afone',
    LPTL: 'La Poste',
    LPST: 'La Poste',
    CORI: 'Coriolis',
    COMP: 'Completel',
    SYMA: 'Syma',
    ORCA: 'Orange Caraïbe',
    OUTR: 'Outremer Telecom',
    ORRU: 'Orange Réunion',
    SRR: 'SFR Réunion',
}
export function carrierName(code) {
    return code ? (CARRIERS[code] ?? code) : null
}

export const WHO_HANGUP = { caller: "L'appelant", callee: "L'appelé", undefined: 'Inconnu', 'call rejected': 'Appel rejeté' }

export function platformLabel(platform) {
    return platform === 'selfhosted' ? 'Notre serveur' : 'Voxnode'
}

// Numéro français lisible : +33612345678 → 06 12 34 56 78 ; numéro court (+331044) → 1044 ; sinon tel quel
export function formatPhone(number) {
    if (!number) return '—'
    const full = String(number).match(/^\+33(\d{9})$/)
    if (full) return `0${full[1]}`.replace(/(\d{2})(?=\d)/g, '$1 ')
    const short = String(number).match(/^\+33(\d{1,8})$/)
    if (short) return short[1]
    // Belgique : mobile +32 4xx xx xx xx ; fixe +32 2 xxx xx xx (zones 2, 3, 4, 9), sinon +32 xx xx xx xx
    const be = String(number).match(/^\+32(\d{8,9})$/)
    if (be) {
        const d = be[1]
        if (d.length === 9) return `+32 ${d.slice(0, 3)} ${d.slice(3, 5)} ${d.slice(5, 7)} ${d.slice(7)}`
        if (/^[2349]/.test(d)) return `+32 ${d[0]} ${d.slice(1, 4)} ${d.slice(4, 6)} ${d.slice(6)}`
        return `+32 ${d.slice(0, 2)} ${d.slice(2, 4)} ${d.slice(4, 6)} ${d.slice(6)}`
    }
    // Allemagne : numéro gratuit ou de service (800, 180x) séparé du reste ; sinon +49 et le reste (N12 de Marques)
    const de = String(number).match(/^\+49(\d{6,13})$/)
    if (de) {
        const p = de[1].match(/^(800|180\d)/)
        return p ? `+49 ${p[1]} ${de[1].slice(p[1].length)}` : `+49 ${de[1]}`
    }
    return number
}

// Numéro saisi ou collé au format international : « 01 70 81 46 02 » → +33170814602, « 0033 1… » → +331…,
// « +33 (0)1 70… » → +33170… ; laissé tel quel si ce n'est pas un numéro (lettres, vide)
export function toInternational(input) {
    const raw = String(input ?? '').trim()
    if (!raw || /[a-z]/i.test(raw)) return raw
    const d = raw.replace(/\(0\)/g, '').replace(/[^\d+]/g, '')
    if (d.startsWith('+')) return d
    if (d.startsWith('00')) return `+${d.slice(2)}`
    if (/^0\d{9}$/.test(d)) return `+33${d.slice(1)}`
    return d
}

// ─── Page Appels (refonte) ─────────────────────────────────────────────────────
// Résultat d'un appel, calculé par le serveur (CallController::outcome, glossaire) : non décroché, décroché sans transfert,
// transféré à la marque, transféré au Backup
export const OUTCOMES = { lost: 'Non décroché', kept: 'Décroché, sans transfert', brand: 'Transféré à la marque', backup: 'Transféré au Backup' }

// Date et heure de Paris : « lun. 12 oct. 14:05 », l'année ajoutée hors de l'année en cours
export function shortDateTime(value, currentYear) {
    if (!value) return '—'
    const d = new Date(value)
    const y = d.toLocaleDateString('fr-FR', { timeZone: TZ, year: 'numeric' })
    const day = d.toLocaleDateString('fr-FR', { timeZone: TZ, weekday: 'short', day: 'numeric', month: 'short', ...(String(currentYear) !== y ? { year: 'numeric' } : {}) })
    return `${day} ${d.toLocaleTimeString('fr-FR', { timeZone: TZ, hour: '2-digit', minute: '2-digit' })}`
}
export function hourMinute(value) {
    return value ? new Date(value).toLocaleTimeString('fr-FR', { timeZone: TZ, hour: '2-digit', minute: '2-digit' }) : '—'
}
// « lundi 12 octobre 2026, 14:05:32 »
export function longDateTime(value) {
    if (!value) return '—'
    const d = new Date(value)
    return `${d.toLocaleDateString('fr-FR', { timeZone: TZ, weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}, ${d.toLocaleTimeString('fr-FR', { timeZone: TZ, hour: '2-digit', minute: '2-digit', second: '2-digit' })}`
}
// Jour de Paris « AAAA-MM-JJ »
export const parisDay = (value) => new Date(value).toLocaleDateString('en-CA', { timeZone: TZ })
export const isMasked = (caller) => !caller || String(caller).includes('anonymous')

/**
 * Titre et sous-titre de la fenêtre d'un appel (CallSheet), les mêmes sur toutes les pages : « 06 12 34 56 78, lundi 12 octobre
 * 2026, 14:00:16 » ; « Marque · dedi031 Léontine · n° 1785235 » (marque ou agent absents : omis). call : { id, caller, called_at,
 * brand_name, agent_name } (fiche lue, ou rangée de liste avant sa lecture).
 */
export function sheetHead(call, names) {
    return {
        title: `${isMasked(call.caller) ? 'Numéro masqué' : formatPhone(call.caller)}, ${longDateTime(call.called_at)}`,
        sub: [call.brand_name, agentFull(call.agent_name, names), `n° ${call.id}`].filter(Boolean).join(' · '),
    }
}
