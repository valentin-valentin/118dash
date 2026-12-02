import { xsrfToken } from '@/lib/csrf'

/**
 * Formats et règles communes aux pages Sources (liste, fiche, formulaire). Plan : docs/refonte/sources/plan.md.
 * Montants : « 1 234 € » dans les synthèses, « 1 234,56 € » (centimes) pour les mouvements, la fiche et la vérification ;
 * signe moins typographique. Dates en heure de Paris : « 18 oct. 14:22 », année ajoutée si ce n'est pas l'année en cours.
 */
// Séparateur de milliers : espace insécable U+00A0 (comme CallSheet), pas l'espace fine U+202F de toLocaleString, que la
// police ne dessine presque pas hors des chiffres tabulaires (menus, phrases : revues D4, N4, O7)
export const nf = (n, dec = 0) => (n == null || Number.isNaN(n) ? '—' : Number(n).toLocaleString('fr-FR', { minimumFractionDigits: dec, maximumFractionDigits: dec }).replace(/\u202f/g, '\u00a0'))
const sign = (n, dec) => `${n < 0 ? '−' : ''}${nf(Math.abs(n), dec)}\u00a0€`
// « 1 234 € » / « −32 290 € » ; zéro : « 0 € »
export const eur0 = (n) => (n == null ? '—' : sign(Math.round(n) === 0 ? 0 : n, 0))
export const eur2 = (n) => (n == null ? '—' : sign(Math.abs(n) < 0.005 ? 0 : n, 2))
// Montant signé d'un mouvement : « +7 110,00 € », « −80 000,00 € »
export const eurSigned = (n) => (n == null ? '—' : `${n > 0 ? '+' : n < 0 ? '−' : ''}${nf(Math.abs(n), 2)}\u00a0€`)
// Saisie d'un montant : « 80000 », « 80 000 », « 1710,50 » → nombre (null si illisible)
export const parseAmount = (s) => {
    const t = String(s ?? '').replace(/[\s  €]/g, '').replace(',', '.')
    if (!t || !/^\d+(\.\d{0,2})?$/.test(t)) return null
    return Number(t)
}

const MS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const parts = (iso) => {
    const p = Object.fromEntries(new Intl.DateTimeFormat('fr-FR', { timeZone: 'Europe/Paris', year: 'numeric', month: 'numeric', day: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date(iso)).map((x) => [x.type, x.value]))
    return { y: Number(p.year), m: Number(p.month) - 1, d: Number(p.day), hm: `${p.hour}:${p.minute}` }
}
const thisYear = () => parts(new Date().toISOString()).y
// « 5 oct. », « 5 oct. 2025 » ; jour et mois insécables (« 17 mars » ne se coupe pas en fin de ligne : revue N6)
export const day = (iso) => {
    if (!iso) return '—'
    const p = parts(iso)
    return `${p.d === 1 ? '1er' : p.d}\u00a0${MS[p.m]}${p.y !== thisYear() ? ` ${p.y}` : ''}`
}
// « 18 oct. 14:22 », « 18 oct. 2025 14:22 »
export const dateTime = (iso) => (iso ? `${day(iso)} ${parts(iso).hm}` : '—')
// « 5 octobre 2026 »
export const longDay = (iso) => (iso ? new Date(iso).toLocaleDateString('fr-FR', { timeZone: 'Europe/Paris', day: 'numeric', month: 'long', year: 'numeric' }) : '—')

// Durée en minutes : « 20 min », « 1 h 10 », « 4 h », « 6 j »
export const minutes = (m) => {
    if (m == null || m === '') return '—'
    const n = Number(m)
    if (n >= 1440 && n % 1440 === 0) return `${n / 1440} j`
    if (n < 60) return `${n} min`
    return n % 60 ? `${Math.floor(n / 60)} h ${String(n % 60).padStart(2, '0')}` : `${n / 60} h`
}

// Écart en % (1 décimale, « − » typographique), comme variation() du Dashboard
export function variation(cur, prev) {
    if (cur == null || prev == null || !prev) return null
    const diff = ((cur - prev) / prev) * 100
    const flat = Math.abs(diff) < 0.05
    return { diff, text: `${flat ? '' : diff > 0 ? '+' : '−'}${nf(Math.abs(diff), 1)} %` }
}

// « de Mehdi », « d'Interne » : élision devant une voyelle (revue N1, finition 3). Un nom qui commence par un chiffre ou par
// une consonne garde « de » (« de 118500 », « de RTBE ») ; le h n'est pas élidé (muet ou non, le nom ne le dit pas).
export const de = (name) => (/^[aeiouyàâäéèêëîïôöùûü]/i.test(String(name ?? '')) ? `d'${name}` : `de ${name}`)
// Solde négatif : « avance versée », écrit à la suite du montant partout où un solde paraît (revues D7, N2, O3, finition 3)
export const advance = (n) => (n != null && n < -0.005 ? 'avance versée' : '')

// Partenaire : nom sans chiffre final (règle des groupes de FilterPills)
export const partnerBase = (name) => String(name).replace(/\s*\d+$/, '').trim()

// Options de l'API d'attribution, avec les mots de leur effet (plan, revue O5). La limite de numéros simultanés est sans effet
// quand l'identifiant du visiteur n'est pas exigé (réponse S8) : partie grisée, avec l'infobulle qui le dit.
export const NO_FP = 'Sans effet : l\'identifiant du visiteur n\'est pas exigé (sans lui, tous les visiteurs reçoivent le même numéro)'
export const optionsParts = (s) => {
    const o = []
    if (s.fingerprint) o.push({ t: 'Visiteur exigé' })
    if (s.max_concurrent_numbers) o.push({ t: `${s.max_concurrent_numbers} au plus`, off: !s.fingerprint, tip: s.fingerprint ? undefined : NO_FP })
    if (s.only_dedicated_phonenumber) o.push({ t: 'Dédiés seuls' })
    return o
}

// Mouvement : libellé, sens sur le solde de la source de la ligne
// Débit : le solde diminue (paiement versé, type debit) ; crédit : il augmente (type credit) (décision du propriétaire, 02/12)
export const KIND = { payment: 'Débit', credit: 'Crédit', transfer: 'Transfert' }
export const signedOf = (m) => (m.type === 'debit' ? -m.amount : m.amount)

// Erreur d'un échange avec le serveur, en mots de l'application (revues N8, O2, finition 1) : jamais la phrase HTTP anglaise
// (« 500 Internal Server Error ») ; le code reste entre parenthèses pour qui doit le signaler.
export const httpMessage = (status) => {
    if (status >= 500) return `erreur du serveur (${status})`
    if (status === 419) return 'session expirée (419) : rechargez la page'
    if (status === 403) return 'accès refusé (403)'
    if (status === 404) return 'introuvable (404)'
    return `erreur ${status}`
}
// Pas de réponse (réseau coupé, délai) : on ne sait pas si l'envoi a été traité (e.unknown)
const NO_ANSWER = 'pas de réponse du serveur'
async function call(url, init) {
    try {
        return await fetch(url, init)
    } catch {
        const e = new Error(NO_ANSWER)
        e.unknown = true
        throw e
    }
}

export async function getJson(url) {
    const r = await call(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
    if (!r.ok) throw new Error(httpMessage(r.status))
    return r.json()
}

// Envoi JSON ; erreur 422 : premier message de validation (en français) ; autre : httpMessage
export async function send(method, url, body) {
    const r = await call(url, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken() }, body: body ? JSON.stringify(body) : undefined })
    const j = await r.json().catch(() => null)
    if (!r.ok) {
        const first = j?.errors ? Object.values(j.errors)[0]?.[0] : null
        const e = new Error(first ?? (r.status === 422 && j?.message) ?? httpMessage(r.status))
        e.errors = j?.errors ?? null
        throw e
    }
    return j
}
// Échec d'un enregistrement : ce qui s'est passé, dit comme un fait (revue O2, finition 1). Une erreur du serveur annule
// l'écriture (transaction) : rien n'est enregistré, on peut réessayer ; sans réponse, on ne sait pas : vérifier d'abord.
// what : « le paiement », « le transfert »… ; done : « enregistré », « remplacé ».
const cap = (t) => `${t[0].toUpperCase()}${t.slice(1)}`
export const sendFailure = (what, e, done = 'enregistré') => {
    if (e.unknown) return `Pas de réponse du serveur : ${what} a peut-être été ${done}. Vérifiez avant de réessayer.`
    if (e.errors || !/\(\d{3}\)|^erreur \d/.test(e.message)) return e.message
    return `${cap(what)} n'a pas été ${done} : ${e.message}. Réessayez.`
}

// Sous-ligne des libres partagés avec un autre partenaire : « avec Test », « avec Interne +1 » (revue O5 : le seul mot
// « partagés » ne distinguait plus rien) ; la liste complète va dans l'infobulle
export const sharedWith = (names) => (names?.length ? `avec ${names[0]}${names.length > 1 ? ` +${names.length - 1}` : ''}` : '')

// Largeurs des pastilles d'un Provider · Company (.ui-ctag : 11,5 px, graisse 500, point et marges 22 px), mesurées sur les
// noms : les pastilles et les parts s'alignent d'une rangée à l'autre de la répartition. list : [{ provider, company }]
let ctx2d = null
export function pcTagWidths(list) {
    if (typeof document === 'undefined') return {}
    ctx2d ??= document.createElement('canvas').getContext('2d')
    ctx2d.font = '500 11.5px Inter, ui-sans-serif, system-ui, sans-serif'
    const w = (names) => Math.ceil(Math.max(0, ...names.map((n) => ctx2d.measureText(n).width))) + 23
    return { '--pc-pw': `${w(list.map((p) => p.provider.name))}px`, '--pc-cw': `${w(list.map((p) => p.company.name))}px` }
}
// Libres d'un Provider · Company pour une source, depuis le catalogue (pcs) : dédiés à elle si elle ne prend que ses numéros
// dédiés, sinon sans numéro dédié (même règle que freeNumbers, réponse S7)
export const pcFree = (pc, source) => (source.only_dedicated_phonenumber ? pc.dedicated?.[source.id] ?? 0 : pc.free)

// Notre serveur seulement (règle de voxnode118, validée par le propriétaire, 02/12) : tous les Provider · Company de la
// répartition ont un Provider static_routing (providers.config, jamais le nom) ; si notre serveur n'est pas utilisable
// (server.usable faux, SourceController::ourServer), la source n'affiche aucun numéro (l'API d'attribution répond 503).
export const serverOnly = (split) => !!split?.length && split.every((p) => p.provider?.static_routing)
export const SERVER_DOWN = { disabled: 'notre serveur est désactivé', manual_off: 'notre serveur est coupé à la main', down: 'notre serveur est en panne' }
export const serverDown = (server) => (server && !server.usable ? SERVER_DOWN[server.reason] ?? SERVER_DOWN.down : '')
// Sous-ligne « notre serveur seulement » d'une répartition (liste Sources et fiche d'une source) : grise, ou rouge avec la
// raison courte si notre serveur n'est pas utilisable en ce moment ; null si la répartition passe aussi par Voxnode
export const SERVER_TIP = 'Aucun numéro affiché si notre serveur est désactivé ou en panne ; ajouter un fournisseur qui passe par Voxnode pour l\'éviter.'
const SERVER_SHORT = { disabled: 'serveur désactivé', manual_off: 'serveur coupé à la main', down: 'serveur en panne' }
export function serverNote(split, server) {
    if (!serverOnly(split)) return null
    const d = serverDown(server)
    if (!d) return { t: 'notre serveur seulement', neg: false, tip: SERVER_TIP }
    return { t: `aucun numéro affiché en ce moment : ${SERVER_SHORT[server.reason] ?? SERVER_SHORT.down}`, neg: true, tip: `Aucun numéro affiché en ce moment : ${d}. ${SERVER_TIP}` }
}

// Infobulle du solde d'une source (liste et fiche), avec les mots des mouvements (Crédit, Débit, Transfert)
export const SOLDE_TIP = 'Montant dû à la source : reverse de ses appels, plus les crédits et les transferts reçus, moins les débits et les transferts envoyés ; négatif : avance versée'
