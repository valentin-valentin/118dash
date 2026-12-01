<?php

namespace App\Support;

/**
 * Numéros des marques comparés partout de la même façon (Marques demandées, tableau des Marques) :
 *   normalize(" 01 23 45 67 89 ") = "+33123456789" ; normalize("+33 (0)1 23 45 67 89") = "+33123456789"
 * Même règle que PhoneNumber::normalizeFr et resources/js/lib/phone.js normalizeFr (navigateur) : une seule règle des
 * deux côtés (A10). Seuls les numéros français à 9 chiffres sont comparables ; tout le reste (vide, numéro court, +32,
 * +49, numéro mal formé) vaut null et ne correspond à rien.
 *
 * transferable() : la seule règle « Transfert peut passer à oui » (A3), pour associer, créer et les interrupteurs de
 * Marques : un numéro au format international (+ puis 4 à 15 chiffres, numéros courts compris), comme le formulaire
 * de la fiche.
 */
final class BrandPhone
{
    // Numéros payants : 081x, 082x (tarification partagée), 089x (surtaxé)
    public const PREMIUM = '/^\+338[129]/';

    // Numéro du service interne (marque BACKUP) : un transfert vers lui n'est pas arrivé à la marque
    public const BACKUP_TAIL = '184131572';

    public static function normalize(?string $number): ?string
    {
        return PhoneNumber::normalizeFr($number);
    }

    public static function transferable(?string $number): bool
    {
        return preg_match('/^\+[1-9]\d{3,14}$/', trim((string) $number)) === 1;
    }

    public static function premium(?string $number): bool
    {
        return preg_match(self::PREMIUM, (string) $number) === 1;
    }

    public static function isBackup(?string $number): bool
    {
        return $number !== null && $number !== '' && str_ends_with(preg_replace('/\D/', '', $number), self::BACKUP_TAIL);
    }

    /**
     * « 01 23 45 67 89 » pour un numéro +33 ; +32 et +49 groupés comme formatPhone (resources/js/lib/calls.js), N12 ;
     * sinon le numéro tel quel.
     */
    public static function display(?string $number): string
    {
        $n = self::normalize($number);
        if ($n) {
            return trim(chunk_split('0' . substr($n, 3), 2, ' '));
        }
        $raw = trim((string) $number);
        if (preg_match('/^\+32(\d{8,9})$/', $raw, $m)) {
            $d = $m[1];
            if (strlen($d) === 9) {
                return '+32 ' . substr($d, 0, 3) . ' ' . substr($d, 3, 2) . ' ' . substr($d, 5, 2) . ' ' . substr($d, 7);
            }

            return preg_match('/^[2349]/', $d)
                ? '+32 ' . $d[0] . ' ' . substr($d, 1, 3) . ' ' . substr($d, 4, 2) . ' ' . substr($d, 6)
                : '+32 ' . substr($d, 0, 2) . ' ' . substr($d, 2, 2) . ' ' . substr($d, 4, 2) . ' ' . substr($d, 6);
        }
        if (preg_match('/^\+49(\d{6,13})$/', $raw, $m)) {
            return preg_match('/^(800|180\d)/', $m[1], $p) ? '+49 ' . $p[1] . ' ' . substr($m[1], strlen($p[1])) : '+49 ' . $m[1];
        }

        return $raw;
    }
}
