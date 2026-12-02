import { agentFull } from '@/lib/calls'
import { xsrfToken } from '@/lib/csrf'

// Marques demandées et Marques : appels au serveur et formats communs (plan docs/refonte/marques/plan.md).
export const TZ = 'Europe/Paris'
// Espace des milliers insécable ordinaire (l'espace fine U+202F ne s'affiche pas dans la police de l'interface : « 1852 »)
export const nf = (n) => (n == null ? '—' : Number(n).toLocaleString('fr-FR').replace(/\u202f/g, '\u00a0'))
export const plural = (n, one, many) => `${nf(n)} ${n > 1 ? many : one}`
// « 12 nov. » ; « 12 nov. 14:05 » (format des dates dans un tableau, Qualité)
// Espaces insécables dans la date et entre la date et l'heure : « 6 oct. 19:50 » ne se coupe jamais (D15)
export const day = (iso) => (iso ? new Date(iso).toLocaleDateString('fr-FR', { timeZone: TZ, day: 'numeric', month: 'short' }).replace(/ /g, '\u00a0') : '—')
export const hm = (iso) => (iso ? new Date(iso).toLocaleTimeString('fr-FR', { timeZone: TZ, hour: '2-digit', minute: '2-digit' }) : '—')
export const dayTime = (iso) => (iso ? `${day(iso)}\u00a0${hm(iso)}` : '—')
// Moment d'une action : « à 14:05 » aujourd'hui, « le 1 déc. à 01:54 » un autre jour (N13)
export const when = (iso) => (day(iso) === day(new Date().toISOString()) ? `à ${hm(iso)}` : `le ${day(iso)} à ${hm(iso)}`)
// Durée en m:ss (« 3:27 »), « — » si absente
export const ms = (s) => (Number(s) > 0 ? `${Math.floor(s / 60)}:${String(Math.round(s) % 60).padStart(2, '0')}` : '—')
// Ligne appelée : 118 500 ou Support (numéros 08/04)
export const lineLabel = (called) => (/^118/.test(String(called ?? '')) ? '118 500' : called || '—')

/**
 * Appel JSON au serveur. 409 (déjà traitée, marque existante) : renvoie la réponse avec status = 409, sans erreur.
 * Autre refus : erreur avec message (et fields pour une validation 422).
 */
export async function api(url, method = 'GET', body = null) {
    const r = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken() },
        body: body ? JSON.stringify(body) : null,
    })
    const j = await r.json().catch(() => null)
    if (r.status === 409) return { ...(j ?? {}), status: 409 }
    if (!r.ok || !j) {
        const e = new Error(j?.message ?? `HTTP ${r.status}`)
        e.status = r.status
        e.fields = Object.fromEntries(Object.entries(j?.errors ?? {}).map(([k, v]) => [k, v[0]]))
        throw e
    }
    return j
}

// Résultat d'une demande traitée, en mots
export function resultText(s) {
    if (!s) return 'traitée'
    if (s.status === 'linked') return s.by === 'softphone' ? `associée à ${s.brand ?? '—'} par le softphone` : `associée à ${s.brand ?? '—'}`
    if (s.status === 'created') return `marque ${s.brand ?? '—'} créée`
    if (s.status === 'ignored') return 'classée sans marque'
    return 'traitée'
}
export const conflictText = (c) => (c?.at ? `déjà traitée ${when(c.at)} (${resultText(c)})` : 'déjà traitée ailleurs')
// Message d'erreur dans les mots de l'utilisateur : un code HTTP seul devient « le serveur n'a pas répondu (500) » (N3)
export const errText = (m) => {
    const code = String(m ?? '').match(/^HTTP (\d+)$/)
    return code ? `le serveur n'a pas répondu (${code[1]})` : m || 'erreur inconnue'
}

// Agent d'un appel : une adresse SIP brute (« +33…@1.2.3.4 ») n'est pas un nom d'agent → « — » (O6) ; sinon « dedi031 Léontine »,
// comme partout (lib/calls agentFull)
export const agentName = (a) => (!a || String(a).includes('@') ? '—' : agentFull(a) ?? a)

// Type d'une fiche : la valeur enregistrée (anglais, lue par le poste des agents) reste en base ; l'interface l'écrit en
// français (D6, N4, O4). Une valeur inconnue s'affiche telle quelle.
export const TYPE_LABELS = {
    bank: 'banque', bet: "jeux d'argent", car: 'automobile', crypto: 'crypto-monnaie', ecommerce: 'vente en ligne', food: 'restauration',
    grocery: 'supermarché', insurance: 'assurance', medical: 'santé', multimedia: 'multimédia', news: 'presse', package: 'colis',
    public: 'service public', service: 'services', social: 'réseau social', sport: 'sport', telecom: 'télécoms', transport: 'transport',
    travel: 'voyage', utility: 'énergie et eau',
}
export const typeLabel = (t) => (t ? (TYPE_LABELS[t] ?? t) : '')

// États déclarés pour les captures (window.__uiSetState) : attend qu'une condition soit vraie, au plus ms millisecondes
export async function until(fn, ms = 10000) {
    const t0 = Date.now()
    while (!fn()) {
        if (Date.now() - t0 > ms) throw new Error('état non atteint')
        await new Promise((r) => setTimeout(r, 50))
    }
}
