<?php

return [
    /*
     * Fiches ignorées par toutes les correspondances des Marques demandées (même numéro, même nom, noms proches) :
     * le service interne BACKUP et les fiches d'essai du softphone. Elles restent visibles et modifiables dans Marques.
     * Liste explicite plutôt qu'une règle sur le mot « test » : une vraie marque pourrait commencer par « test ».
     * Identifiants de la base de dev (01/12/2026) : à vérifier en prod (plan Marques, N2).
     */
    'exclude_from_matching' => [779, 696, 697, 698, 699, 700],
];
