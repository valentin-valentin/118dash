// Page Numéros : formats et libellés partagés par ses vues (heures à Paris : la base est en UTC).
import { xsrfToken } from '@/lib/csrf'

export const TZ = 'Europe/Paris'
export const nf = (n) => (n == null ? '—' : Number(n).toLocaleString('fr-FR'))
export const pct = (a, b) => (b ? `${(Math.round((a / b) * 1000) / 10).toLocaleString('fr-FR', { minimumFractionDigits: 1 })} %` : '—')
// Écart « +12,3 % » (signe moins typographique), comme le Dashboard ; sans base : rien
export function delta(cur, prev) {
    if (!prev) return ''
    const v = ((cur - prev) / prev) * 100
    if (Math.abs(v) < 0.05) return '0,0 %'
    return `${v > 0 ? '+' : '−'}${Math.abs(v).toLocaleString('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} %`
}

// +33893040720 → 08 93 04 07 20
export function fmtNum(n) {
    if (!n) return '—'
    const m = String(n).match(/^\+33(\d{9})$/)
    return m ? `0${m[1]}`.replace(/(\d{2})(?=\d)/g, '$1 ') : n
}

const parts = (iso) => {
    const d = new Date(iso)
    return Object.fromEntries(new Intl.DateTimeFormat('fr-FR', { timeZone: TZ, year: 'numeric', month: 'numeric', day: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false }).formatToParts(d).map((p) => [p.type, p.value]))
}
// Date illisible : « — » au lieu d'une erreur qui casserait tout le tableau qui l'affiche (RangeError, Audit RSVA, 04/12)
const bad = (iso) => !iso || Number.isNaN(new Date(iso).getTime())
const MS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
const WDL = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi']
export const ymdParis = (iso) => { const p = parts(iso); return `${p.year}-${p.month.padStart(2, '0')}-${p.day.padStart(2, '0')}` }
export const hm = (iso) => { if (bad(iso)) return '—'; const p = parts(iso); return `${p.hour}:${p.minute}` }
export const hms = (iso) => { if (bad(iso)) return '—'; const p = parts(iso); return `${p.hour}:${p.minute}:${p.second}` }
// « 12 nov. 14:05 » ; l'année si ce n'est pas l'année en cours
export function dt(iso) {
    if (bad(iso)) return '—'
    const p = parts(iso)
    const y = Number(p.year) !== new Date().getFullYear() ? ` ${p.year}` : ''
    return `${Number(p.day)} ${MS[p.month - 1]}${y} ${p.hour}:${p.minute}`
}
// Journal de routage (rafales à la seconde) : « 30 sept. 23:58:11 »
export const dts = (iso) => (bad(iso) ? '—' : `${dt(iso)}:${parts(iso).second}`)
// Heure seule si c'est aujourd'hui, sinon date et heure
export const when = (iso) => (bad(iso) ? '—' : ymdParis(iso) === ymdParis(new Date().toISOString()) ? hm(iso) : dt(iso))
export function day(iso) {
    if (bad(iso)) return '—'
    const p = parts(iso)
    return `${Number(p.day)} ${MS[p.month - 1]} ${p.year}`
}
export function longDay(ymd) {
    const d = new Date(`${ymd}T12:00:00`)
    return `${WDL[d.getDay()]} ${d.getDate() === 1 ? '1er' : d.getDate()} ${MONTHS[d.getMonth()]}`
}
export const monthName = (ym) => MONTHS[Number(ym.slice(5, 7)) - 1]
// Durée écoulée : « 45 s », « 12 min », « 2 h 14 », puis en jours au-delà de 24 h : « 1 j 2 h » (« 26 h 00 » se lirait comme une heure)
export function span(sec) {
    if (sec == null) return '—'
    const s = Math.max(0, Math.round(sec))
    if (s < 60) return `${s} s`
    const m = Math.floor(s / 60)
    if (m < 60) return `${m} min`
    const h = Math.floor(m / 60)
    if (h < 24) return `${h} h ${String(m % 60).padStart(2, '0')}`
    return h % 24 ? `${Math.floor(h / 24)} j ${h % 24} h` : `${h / 24} j`
}
// Minutes entre deux heures telles qu'elles s'affichent (secondes ignorées des deux côtés) : l'écart lisible égale la durée
export const minutes = (a, b) => Math.max(0, Math.floor(new Date(b).getTime() / 60000) - Math.floor(new Date(a).getTime() / 60000))
export const since = (iso, now = Date.now()) => (iso ? span((now - new Date(iso).getTime()) / 1000) : '—')
export const secs = (ms) => (ms == null ? '—' : `${(ms / 1000).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} s`)

export const PLATFORMS = { selfhosted: 'Notre serveur', voxnode: 'Voxnode', free: 'Ligne libre', unknown: 'Inconnue', other: 'Autre adresse' }
// Dans une phrase (« vers la ligne libre »)
export const PLATFORMS_IN = { selfhosted: 'notre serveur', voxnode: 'Voxnode', free: 'la ligne libre', unknown: 'une adresse inconnue', other: 'une autre adresse' }
// Carré de plateforme (theme.css .ui-pf) : notre serveur (accent), Voxnode (gris plein), autre (contour, page Numéros)
export const PF_CLS = { selfhosted: 'ours', voxnode: 'theirs', free: 'hollow', unknown: 'hollow', other: 'hollow' }
// Motifs de routage (voxnode118, plan.md N4) : libellé et sens (infobulle de l'en-tête Motif, glossaire)
export const REASON_LIST = [
    ['assignment', 'Attribution', 'numéro neuf attribué à une source'],
    ['reassignment', 'Réattribution', 'visiteur qui retrouve son ancien numéro'],
    ['window_extension', 'Prolongation', 'affichage prolongé'],
    ['reactivation', 'Réactivation', 'numéro redonné alors qu\'il était mal routé'],
    ['expiry', 'Expiration', 'fin réelle : renvoi vers la ligne libre'],
    ['manual_force', 'Manuel', 'bouton Router du panel'],
    ['reconciliation', 'Rattrapage', 'contrôle quotidien de 20:40'],
    ['failover', 'Bascule (panne)', 'changement de plateforme : panne'],
    ['failback', 'Retour après panne', 'changement de plateforme : retour'],
    ['manual_off', 'Coupure manuelle', 'changement de plateforme : coupure manuelle'],
    ['voxnode_off', 'Voxnode coupé', 'changement de plateforme : Voxnode coupé'],
    ['rebalance', 'Rééquilibrage', 'changement de plateforme : rééquilibrage'],
    ['voxnode_down', 'Voxnode en panne', 'changement de plateforme : Voxnode en panne'],
]
export const REASONS = Object.fromEntries(REASON_LIST.map(([k, l]) => [k, l]))
export const REASON_TIP = REASON_LIST.map(([, l, t]) => `${l} : ${t}`).join('\n')
export const reason = (r) => REASONS[r] ?? r ?? '—'
// Cas « à corriger » (règle de voxnode118, N7), même texte partout (À corriger, liste, fiche) : erreur du provider, ou numéro
// attribué routé ailleurs que là où il est attendu. { text, note (en gris), tip, pf : la plateforme est-elle en cause }
export function issueCase(i, provider) {
    if (!i) return null
    // Plateforme inconnue : « Adresse inconnue », pour garder « Inconnu » au seul numéro inconnu du provider (revue N13, finition 3)
    if (i.case !== 'error') return { text: `${i.current === 'unknown' ? 'Adresse inconnue' : PLATFORMS[i.current] ?? i.current} au lieu de ${PLATFORMS_IN[i.expected] ?? i.expected}`, note: '', tip: null, pf: true }
    // Pas de « à vérifier » (le mot du menu « À vérifier », les appels à écouter) : la conduite à tenir est dans l'infobulle (revue O6)
    if (i.unknown) return { text: `Inconnu chez ${provider ?? 'le provider'}`, note: '', tip: `${i.message} : numéro inconnu chez ${provider ?? 'le provider'} ; un nouveau routage échouerait encore. Vérifier au RSVA à qui il appartient, le voir avec le provider, ou supprimer le numéro`, pf: false }
    return { text: i.cause ?? 'Erreur du provider', note: '', tip: i.message ?? null, pf: false }
}
// Le cas dans une phrase (« À corriger : ligne libre au lieu de Voxnode ») : seule la première lettre passe en minuscule
export const issueText = (i, provider) => { const c = issueCase(i, provider); return c ? c.text.charAt(0).toLowerCase() + c.text.slice(1) : '' }
// Dernier routage, même rendu partout : la date seule s'il a réussi, « Échec · 12 nov. 14:05 » entièrement en rouge sinon ; motif et message en infobulle
export const lastTip = (l) => (l ? [reason(l.reason), l.cause, l.message !== l.cause ? l.message : ''].filter(Boolean).join(' · ') : null)
// Numéro supprimé : « supprimé le 3 oct. » (même texte dans les listes, les fenêtres et les sous-titres)
export const deletedOn = (iso) => (iso ? `supprimé le ${day(iso).replace(/ \d{4}$/, (y) => (Number(y) === new Date().getFullYear() ? '' : y))}` : 'supprimé')
// Fin d'une assignation : l'heure seule, ou la date quand elle tombe un autre jour que le début (« 18 oct. 01:08 »)
export const endAt = (start, end, withDate) => (!end ? '—' : withDate || ymdParis(start) !== ymdParis(end) ? dt(end) : hm(end))

const H = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
export async function getJson(url) {
    const r = await fetch(url, { headers: H })
    if (!r.ok) throw new Error(`HTTP ${r.status}`)
    return r.json()
}
export async function postJson(url, body) {
    const r = await fetch(url, { method: 'POST', headers: { ...H, 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken() }, body: JSON.stringify(body) })
    const data = await r.json().catch(() => ({}))
    if (!r.ok) throw new Error(data.message || `HTTP ${r.status}`)
    return data
}
// Paramètres d'adresse : listes jointes par des virgules, valeurs vides omises
export const qs = (o) => new URLSearchParams(Object.entries(o).filter(([, v]) => v !== '' && v != null && !(Array.isArray(v) && !v.length)).map(([k, v]) => [k, Array.isArray(v) ? v.join(',') : String(v)])).toString()
