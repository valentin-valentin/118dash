import { motifLabel } from '@/lib/motifs'

/**
 * Cas d'un appel à vérifier (serveur : app/Support/CallCases.php) : libellés et motifs, communs à la page À vérifier et à
 * la section « Cas » de la fiche d'un appel (components/calls/CallSheet.vue).
 *   label : libellé entier (fiche, filtre) ; one : libellé court d'une rangée de liste ; short : en-tête de colonne (« \n » :
 *   coupure voulue) ; against / recall : mots du poste agent (voxnode118, R3)
 */
const NEVER = 'Jamais sur Backup, une marque non transférable ou le 118 500'
export const CASES = {
    reported: { label: "Signalé par l'agent", one: 'Signalé', short: 'Signalés', tip: "L'agent a signalé l'appel depuis son poste, avec un motif" },
    hangup: { label: "Raccroché par l'agent", one: 'Raccroché', short: 'Raccrochés', tip: "L'agent a raccroché lui-même, avec un motif" },
    blacklist: { label: 'Liste noire', one: 'Liste noire', short: 'Liste noire', tip: 'Appelant sur liste noire, appel décroché par un agent' },
    against: { label: 'Transféré à la marque au 1er appel (Backup conseillé)', one: 'Transféré au 1er appel', short: 'Transférés\nau 1er appel', tip: `Backup était conseillé (premier appel de ce client pour la marque, ou numéro masqué) et l'agent a transféré quand même. ${NEVER}` },
    recall: { label: 'Rappel sous 48 h transféré à la marque', one: 'Rappel sous 48 h', short: 'Rappels\nsous 48 h', tip: `Le client avait déjà appelé pour cette marque dans les 48 h ; le poste autorise alors le transfert. ${NEVER}` },
    audio: { label: 'Audio', one: 'Audio', short: 'Audio', tip: 'Score audio inférieur à 3,6 sur 4,4 : médiocre de 3,1 à 3,5, dégradé sous 3,1' },
}
export const BEHAVIOUR = ['reported', 'hangup', 'blacklist', 'against', 'recall']

const nf1 = (v) => Number(v).toLocaleString('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })
// Un score d'appel est enregistré à 1 décimale (decimal(2,1)) : affiché tel quel
export const score1 = (v) => (v == null ? '—' : nf1(v))
export const level = (mos) => (mos < 3.1 ? 'Dégradé' : 'Médiocre')

/**
 * Motif d'un cas, en clair. Signalé et raccroché : codes du poste agent traduits (lib/motifs) ; un motif tapé par l'agent
 * reste tel quel. brand : la marque de l'appel (transferts).
 */
export function motif(c, brand) {
    if (c.key === 'reported' || c.key === 'hangup') return motifLabel(c.detail) ?? '—'
    if (c.key === 'blacklist') return c.detail?.trim() || '—'
    if (c.key === 'against') return `Vers ${brand || '—'}${c.toInternal ? ' · renvoyé au service interne' : ''}`
    if (c.key === 'recall') return `Vers ${brand || '—'}`
    if (c.key === 'audio') return `${level(c.mos)} · ${score1(c.mos)}`
    return '—'
}

/** Ce qu'on vérifie, pour le sous-titre du lecteur (« Raccroché · y a personne », « Dégradé · 2,6 ») : le cas donné. */
export function caseNote(c, brand) {
    if (!c) return ''
    if (c.key === 'audio') return motif(c, brand)
    const t = ['hangup', 'blacklist', 'reported'].includes(c.key) ? motif(c, brand) : ''
    return t && t !== '—' ? `${CASES[c.key].one} · ${t}` : CASES[c.key].one
}
