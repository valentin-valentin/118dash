/**
 * Formats et règles de la page Serveur SIP (resources/js/pages/SipServer.vue).
 * Heures en Europe/Paris quel que soit le fuseau du navigateur ; secondes Unix ou dates ISO acceptées.
 */
import { xsrfToken } from '@/lib/csrf'

export const PARIS = 'Europe/Paris'
export const nf = (n) => Number(n).toLocaleString('fr-FR')
export const pc1 = (x) => `${x.toLocaleString('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} %`
export const plural = (n, one, many = `${one}s`) => `${nf(n)} ${n > 1 ? many : one}`

// Durée d'attente, comme Live : « 2 min 30 », « 3 min », « 45 s »
export function wait(sec) {
    const s = Math.round(Number(sec) || 0)
    const m = Math.floor(s / 60)
    const r = s % 60
    return m ? `${m} min${r ? ` ${String(r).padStart(2, '0')}` : ''}` : `${r} s`
}
// Secondes Unix (moins de 1e11) ou millisecondes, ou date ISO
const toMs = (v) => (v == null ? null : typeof v === 'number' ? (v < 1e11 ? v * 1000 : v) : new Date(v).getTime())
const dayKey = (ms) => new Intl.DateTimeFormat('fr-FR', { timeZone: PARIS, year: 'numeric', month: '2-digit', day: '2-digit' }).format(ms)
export function hm(v) {
    const ms = toMs(v)
    return ms == null || Number.isNaN(ms) ? '—' : new Intl.DateTimeFormat('fr-FR', { timeZone: PARIS, hour: '2-digit', minute: '2-digit' }).format(ms)
}
// « 16 nov. », « 1er nov. » ; avec l'heure (colonne) : « 16 nov. 10:12 » ; aujourd'hui : l'heure seule si short
export function day(v) {
    const ms = toMs(v)
    return ms == null || Number.isNaN(ms) ? '—' : new Intl.DateTimeFormat('fr-FR', { timeZone: PARIS, day: 'numeric', month: 'short' }).format(ms).replace(/^1 /, '1er ')
}
export function when(v, short = false) {
    const ms = toMs(v)
    if (ms == null || Number.isNaN(ms)) return '—'
    if (short && dayKey(ms) === dayKey(Date.now())) return hm(ms)
    return `${day(ms)} ${hm(ms)}`
}
// Dans une phrase (« modifié … », « calculé … ») : « à 14:22 » aujourd'hui, « hier à 14:22 », « le 1er nov. à 14:22 »
export function at(v) {
    const ms = toMs(v)
    if (ms == null || Number.isNaN(ms)) return '—'
    if (dayKey(ms) === dayKey(Date.now())) return `à ${hm(ms)}`
    if (dayKey(ms) === dayKey(Date.now() - 86400000)) return `hier à ${hm(ms)}`
    return `le ${day(ms)} à ${hm(ms)}`
}
export function size(bytes) {
    if (bytes == null) return '—'
    if (bytes < 1e3) return `${nf(bytes)} o`
    const [unit, f] = [['Go', 1e9], ['Mo', 1e6], ['Ko', 1e3]].find(([, x]) => bytes >= x)
    return `${(bytes / f).toLocaleString('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} ${unit}`
}
export function span(sec) {
    const d = Math.floor(sec / 86400)
    const h = Math.floor((sec % 86400) / 3600)
    const m = Math.floor((sec % 3600) / 60)
    return d ? `${d} j ${h} h` : h ? `${h} h ${String(m).padStart(2, '0')}` : `${m} min`
}
export function ago(v, now = Date.now()) {
    const ms = toMs(v)
    if (ms == null) return '—'
    const s = Math.max(0, Math.round((now - ms) / 1000))
    // 0 s : « à l'instant », pas « il y a 0 s » (relecture du 2/12)
    if (s < 1) return 'à l\'instant'
    if (s < 60) return `il y a ${s} s`
    if (s < 3600) return `il y a ${Math.floor(s / 60)} min`
    return `il y a ${span(s)}`
}

// Opérateurs connus (codes calls.carrier) : nom affiché devant le code
export const CARRIERS = {
    FRTE: 'Orange', SFR0: 'SFR', BOUY: 'Bouygues Telecom', FRMO: 'Free Mobile', FREE: 'Free', TRAT: 'Transatel', LYCA: 'LycaMobile',
    NRJ: 'NRJ Mobile', AFON: 'Afone', LPTL: 'La Poste', LPST: 'La Poste', CORI: 'Coriolis', COMP: 'Completel', SYMA: 'Syma',
    ORCA: 'Orange Caraïbe', OUTR: 'Outremer Telecom', ORRU: 'Orange Réunion', SRR: 'SFR Réunion',
}
export const carrierName = (code) => (CARRIERS[code] ? `${CARRIERS[code]} (${code})` : code)

// IPv4 ou plage CIDR /0 à /32 ; inRange : l'adresse ip est-elle dans range (même règle que le contrôleur)
const ip2n = (ip) => ip.split('.').reduce((a, b) => a * 256 + Number(b), 0)
export function validIp(v) {
    const [ip, bits, extra] = v.split('/')
    if (extra !== undefined || !/^(25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)(\.(25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)){3}$/.test(ip)) return false
    return bits === undefined || (/^\d{1,2}$/.test(bits) && Number(bits) <= 32)
}
export function inRange(ip, range) {
    const [net, bits = '32'] = range.split('/')
    const b = Number(bits)
    const block = 2 ** (32 - b)
    return Math.floor(ip2n(ip) / block) === Math.floor(ip2n(net) / block)
}
export const rangeSize = (range) => 2 ** (32 - Number(range.split('/')[1] ?? 32))

// Requête JSON vers le panel ; erreur = message du serveur
export async function send(method, url, body) {
    const isForm = body instanceof FormData
    const res = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken(), ...(body && !isForm ? { 'Content-Type': 'application/json' } : {}) },
        body: body ? (isForm ? body : JSON.stringify(body)) : undefined,
    })
    const json = await res.json().catch(() => ({}))
    if (!res.ok) {
        const err = new Error(json.message || json.errors?.[Object.keys(json.errors)[0]]?.[0] || `Erreur HTTP ${res.status}`)
        err.status = res.status
        throw err
    }
    return json
}
