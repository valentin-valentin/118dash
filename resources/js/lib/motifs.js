// Motifs écrits par le poste agent (voxnode118) dans calls.phone_agent_hangup_reason, phone_reported_by_agent_reason et
// phone_cant_provide_service_reason : codes du poste, affichés avec les libellés français du poste (Agent/Phone.vue).
// Liste complète des codes jamais envoyés par le poste (historique git de voxnode118). Un code inconnu, ou un motif tapé
// à la main par l'agent, s'affiche tel quel. Même table côté PHP : App\Support\Motifs (export).
export const MOTIFS = {
    // Raccroché par l'agent (menu « Raccrocher », remplacé depuis par un motif libre)
    client_forgot_to_hangup: 'Le client a oublié de raccrocher',
    client_doesnt_speak: 'Le client ne parle pas',
    technical_error: "J'ai une erreur technique",
    // Signalé par l'agent (menu « Rapporter l'appel »)
    client_is_suspect: 'Le client est suspicieux',
    client_is_insulting: 'Le client est insultant',
    // Service impossible à rendre
    brand_not_found: 'Je ne trouve pas la marque',
    individual_not_found: 'Je ne trouve pas de résultats pour cette recherche',
    package_carrier_not_found: 'Je ne trouve pas ce numéro de colis',
}

/** Libellé d'un motif : celui du poste pour un code connu, sinon le texte tel quel ; vide → null. */
export function motifLabel(v) {
    const s = v == null ? '' : String(v).trim()
    if (!s) return null
    return MOTIFS[s] ?? s
}

/** Infobulle : le code brut quand il a été traduit. */
export function motifCode(v) {
    const s = v == null ? '' : String(v).trim()
    return MOTIFS[s] ? s : undefined
}
