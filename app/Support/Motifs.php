<?php

namespace App\Support;

/**
 * Motifs écrits par le poste agent (voxnode118) : codes du poste, libellés français du poste (Agent/Phone.vue).
 * Même table côté front : resources/js/lib/motifs.js. Un code inconnu, ou un motif tapé par l'agent, reste tel quel.
 */
class Motifs
{
    public const LABELS = [
        'client_forgot_to_hangup' => 'Le client a oublié de raccrocher',
        'client_doesnt_speak' => 'Le client ne parle pas',
        'technical_error' => "J'ai une erreur technique",
        'client_is_suspect' => 'Le client est suspicieux',
        'client_is_insulting' => 'Le client est insultant',
        'brand_not_found' => 'Je ne trouve pas la marque',
        'individual_not_found' => 'Je ne trouve pas de résultats pour cette recherche',
        'package_carrier_not_found' => 'Je ne trouve pas ce numéro de colis',
    ];

    /** Libellé d'un motif ; vide → null. */
    public static function label(mixed $v): ?string
    {
        $s = trim((string) $v);

        return $s === '' ? null : (self::LABELS[$s] ?? $s);
    }
}
