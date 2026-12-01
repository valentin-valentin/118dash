// Formats communs à Dashboard, Live et Qualité (harmonisation, 01/12) : une date d'événement, un accord, un numéro.
import { formatPhone, toInternational } from '@/lib/calls'

const TZ = 'Europe/Paris'
const MS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const PARTS = new Intl.DateTimeFormat('fr-FR', { timeZone: TZ, year: 'numeric', month: 'numeric', day: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })

/** Date et heure d'un événement, toujours à l'heure de Paris (jamais celle du navigateur) : « 19 oct. 21:14 ». */
export function dayTime(value) {
    if (!value) return '—'
    const p = Object.fromEntries(PARTS.formatToParts(new Date(value)).map((x) => [x.type, x.value]))
    return `${Number(p.day)} ${MS[Number(p.month) - 1]} ${p.hour}:${p.minute}`
}

/** Heure de Paris d'un instant : « 21:14 ». */
export function hourMinute(value) {
    return value ? new Date(value).toLocaleTimeString('fr-FR', { timeZone: TZ, hour: '2-digit', minute: '2-digit' }) : '—'
}

/** Durée cumulée (production, pauses, durée totale) : toujours « h mm », zéro compris : « 0 h 00 », « 0 h 56 », « 1 234 h 05 ». */
// Moins d'une minute mais pas nul : « < 0 h 01 » (en --tx), jamais « 0 h 00 », qui se lit « aucun » (gris)
export const hm = (sec) => (sec == null ? '—' : sec > 0 && sec < 60 ? '< 0 h 01' : `${Math.floor(sec / 3600).toLocaleString('fr-FR')} h ${String(Math.floor((sec % 3600) / 60)).padStart(2, '0')}`)

/** Message d'échec d'un chargement, le même sur les trois pages : avec l'heure des chiffres encore affichés, s'il y en a. */
export const loadError = (loadedAt) => (loadedAt ? `Impossible de mettre à jour les chiffres. Ceux affichés datent de ${hourMinute(loadedAt)}.` : 'Impossible de charger les chiffres.')

/** Nom d'un agent à côté de son identifiant : seulement s'il existe et n'est pas l'identifiant lui-même. */
export const otherName = (id, name) => (name && String(name).trim() && String(name).trim().toLowerCase() !== String(id ?? '').toLowerCase() ? String(name).trim() : '')

/** Accord au nombre, nombre compris : plural(1, 'appel') → « 1 appel », plural(0, 'appel') → « 0 appel ». */
// (espace insécable ordinaire entre les milliers : l'espace fine de fr-FR n'a presque pas de chasse dans une phrase)
export const plural = (n, one, many = `${one}s`) => `${Number(n).toLocaleString('fr-FR').replace(/\u202f/g, '\u00a0')} ${Math.abs(n) >= 2 ? many : one}`

/** Texte reçu avec des « (s) » de journal (« 0 numéro(s) », « 14 agent(s) ») : accordé au nombre qui précède. */
export const agree = (text) => (text ? String(text).replace(/(\d[\d\s ]*)\s+([^\s()]+)\(s\)/g, (m, n, w) => `${n} ${Number(String(n).replace(/\D/g, '')) >= 2 ? `${w}s` : w}`) : text)

/** Numéro de téléphone lisible, comme la fiche d'appel : « 08 91 24 49 93 ». */
export const phone = (v) => (v ? formatPhone(toInternational(v)) : '—')

/** Plage d'une heure de la journée, la même dans les trois pages : « 10–11 » (reçu « 10:00 », « 10 » ou déjà « 10–11 »). */
export function hourRange(h) {
    const s = String(h ?? '')
    if (/^\d{1,2}–\d{1,2}$/.test(s)) return s
    const n = Number(s.slice(0, 2).replace(':', ''))
    return Number.isNaN(n) ? s : `${String(n).padStart(2, '0')}–${String((n + 1) % 24).padStart(2, '0')}`
}

/** Montant d'une synthèse (jour, heure, centre, company) : à l'euro ; sous 1 €, au centime (« 0,40 € », jamais « 0 € » pour 0,40) ;
 *  signe moins typographique. Le montant d'un seul appel s'écrit toujours au centime (règle des listes d'appels). */
export function money(n) {
    if (n == null || Number.isNaN(Number(n))) return '—'
    const v = Math.round(Number(n) * 100) / 100 || 0
    const dec = v !== 0 && Math.abs(v) < 1 ? 2 : 0
    const r = dec ? v : Math.round(v) || 0
    return `${r.toLocaleString('fr-FR', { minimumFractionDigits: dec, maximumFractionDigits: dec })} €`.replace('-', '−')
}
