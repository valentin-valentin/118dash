<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Agents (table agents) vus partout de la même façon : Appels, À vérifier, Alertes agents, recherche du haut.
 *
 * names() : prénom de chaque identifiant voxnode (dedi031 → Léontine), la source d'Alertes agents. La page écrit
 * « dedi031 Léontine » (resources/js/lib/calls.js agentFull) ; un prénom qui répète l'identifiant ou un code de poste
 * (« CC5-3 ») n'est pas écrit.
 *
 * isTest() : la seule règle des comptes de test, rangés dans le centre « Test » d'Alertes agents et en dernier dans la
 * recherche : test + chiffres (test01, testeur de softphone) et les comptes dont le prénom est « Test » (dedi002,
 * prepose998). Les appels de test, eux, sont exclus partout par calls.is_test (Call::excludeTests), une autre règle.
 */
final class Agents
{
    /** @return array<string, string> identifiant voxnode => prénom (agents.name, sans espaces autour) */
    public static function names(): array
    {
        static $names = null;

        return $names ??= DB::table('agents')->whereNotNull('voxnode_username')->where('voxnode_username', '!=', '')
            ->pluck('name', 'voxnode_username')->map(fn ($n) => trim((string) $n))->all();
    }

    public static function isTest(string $username, ?string $name = null): bool
    {
        if (preg_match('/^test\d+$/', $username)) {
            return true;
        }
        $name ??= self::names()[$username] ?? '';

        return mb_strtolower(trim($name)) === 'test';
    }
}
