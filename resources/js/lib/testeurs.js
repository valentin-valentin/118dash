// Testeurs (page Testers.vue) : formats et règles partagés par les deux vues. Plan : docs/refonte/testeurs/plan.md.
import { formatPhone, toInternational } from '@/lib/calls'

const TZ = 'Europe/Paris'

// Règle du projet : jamais le 08 91 24 23 31 dans un test ; toujours le 08 91 24 49 93. Comparé sur les 9 derniers chiffres
// (couvre 0891…, +33891…, 0033891…, 33891…, 891…, +33 (0)8 91…, espaces).
export const FORBIDDEN_TAIL = '891242331'
export const USUAL_TEST = '+33891244993'
export const FORBIDDEN_TEXT = 'Numéro interdit pour les tests : utiliser le 08 91 24 49 93'
export const digits = (v) => String(v ?? '').replace(/\D/g, '')
export const tail9 = (v) => digits(v).slice(-9)
export const isForbidden = (v) => digits(v).length >= 9 && tail9(v) === FORBIDDEN_TAIL

// Numéro lisible, quelle que soit la saisie (0612…, +33612…, 118500) ; vide = masqué
export const phone = (v, empty = 'masqué') => {
    const s = String(v ?? '').trim()
    if (!s || s === 'anonymous') return empty
    if (digits(s) === '33000000000') return 'numéro test'
    return formatPhone(toInternational(s))
}

// Durées : « 45 s », « 1 min 12 » (format « wait » de Live), « 2 h 14 » au-delà d'une heure (format des durées longues de Live)
export function wait(ms) {
    const s = Math.max(0, Math.round(ms / 1000))
    const m = Math.floor(s / 60)
    if (m >= 60) return `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, '0')}`
    return m ? `${m} min ${String(s % 60).padStart(2, '0')}` : `${s} s`
}
// Instant arrondi à la seconde : heures et durées du suivi se calculent sur les mêmes bornes, pour que l'heure d'une étape
// plus sa durée donne l'heure de la suivante, et que la somme des étapes donne la durée totale (remarques D6, N6, O4)
export const sec = (t) => Math.round(t / 1000) * 1000
// « 00:01:12 » (durée d'un canal envoyée par Asterisk) → millisecondes
export const hmsToMs = (v) => (v ? String(v).split(':').reduce((a, n) => a * 60 + Number(n || 0), 0) * 1000 : 0)

// Heures de Paris
export const hms = (t) => new Date(t).toLocaleTimeString('fr-FR', { timeZone: TZ, hour: '2-digit', minute: '2-digit', second: '2-digit' })
export const hm = (t) => new Date(t).toLocaleTimeString('fr-FR', { timeZone: TZ, hour: '2-digit', minute: '2-digit' })
const day = (t) => new Date(t).toLocaleDateString('en-CA', { timeZone: TZ })
const dateShort = (t) => new Date(t).toLocaleDateString('fr-FR', { timeZone: TZ, day: 'numeric', month: 'short' })
// « 14:05 » aujourd'hui, « 29 nov. 14:05 » avant
export function when(t, now = Date.now()) {
    if (day(t) === day(now)) return hm(t)
    return `${dateShort(t)} ${hm(t)}`
}
// « à 14:05:12 » aujourd'hui, « le 29 nov. à 14:05:12 » avant (début d'un appel encore ouvert : remarque O3)
export function since(t, now = Date.now()) {
    return day(t) === day(now) ? `à ${hms(t)}` : `le ${dateShort(t)} à ${hms(t)}`
}

// Stockage du navigateur : toujours sous try/catch (navigation privée, stockage plein ou bloqué)
export function readStore(key, fallback) {
    try {
        const v = JSON.parse(localStorage.getItem(key) ?? 'null')
        return v ?? fallback
    } catch {
        return fallback
    }
}
export function writeStore(key, value) {
    try {
        if (value === null) localStorage.removeItem(key)
        else localStorage.setItem(key, JSON.stringify(value))
        return true
    } catch {
        return false
    }
}
export function storeAvailable() {
    try {
        localStorage.setItem('__t', '1')
        localStorage.removeItem('__t')
        return true
    } catch {
        return false
    }
}

const H = { Accept: 'application/json' }
export async function getJson(url) {
    const r = await fetch(url, { headers: H })
    const data = await r.json().catch(() => ({}))
    if (!r.ok) throw new Error(data.message || `HTTP ${r.status}`)
    return data
}
export function xsrf() {
    const m = document.cookie.match(/XSRF-TOKEN=([^;]+)/)
    return m ? decodeURIComponent(m[1]) : ''
}
export async function postJson(url, body) {
    const r = await fetch(url, { method: 'POST', headers: { ...H, 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf() }, body: JSON.stringify(body ?? {}) })
    const data = await r.json().catch(() => ({}))
    if (!r.ok) {
        const first = data.errors ? Object.values(data.errors)[0]?.[0] : null
        throw new Error(first || data.message || `HTTP ${r.status}`)
    }
    return data
}
