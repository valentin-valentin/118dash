# Nuit du 1er au 2 décembre : refonte globale en autonomie

Demande du propriétaire (2h18) : finir la refonte, **globale** et pas seulement esthétique (fonctions, pages, parcours), travaillée avec des agents et voxnode118, avec un résultat à la hauteur. Méthode : CLAUDE.md, sans exception. Outils : ui:check, ui:shots, ui:tiles, revues-briefs.md.

## Points nommés par le propriétaire
1. **/assistant de retour dans le menu** : fait (AppLayout, entrée « Assistant » sous Live).
2. **Rejetés rejoint Service** : ce ne sera plus une page entière. À concevoir dans Service (quelle question, quel bloc), puis redirection de /rejected-calls.
3. **Marques** : bascules « Transfert » et « Message avant transfert » directement dans le tableau, et alias visibles.
4. **Marques demandées** : 500 à 600 en attente en prod, personne ne veut s'y coller. Refonte pensée « à mort » : correspondances avec les marques existantes (numéro, nom, alias), choix de n'importe quelle marque, traitement rapide et en lot. **Priorité 1.**

## Ordre de travail (par valeur pour l'équipe, puis par dépendances)
| # | Chantier | Pourquoi d'abord |
|---|---|---|
| 1 | Service : fin du tour 4 (revues en cours), puis intégration de Rejetés | Presque fini ; Rejetés en dépend |
| 2 | Marques demandées et tableau des Marques | Douleur nommée, travail quotidien bloqué |
| 3 | Appels : À vérifier, Alertes agents, Blacklist | Usage quotidien |
| 4 | Catalogue : Numéros, Sources, Soldes, Companies, Providers | Usage fréquent, données existantes |
| 5 | Téléphonie : Superviseur, Routage, Assignations, testeurs | Outils d'administration |
| 6 | Harmonisation : Dashboard, Live et Qualité sur les règles décidées (zéros et « — » gris, contrôles automatiques sans ✗) | Cohérence globale |
| 7 | Passe globale : menu, parcours entre pages, recherche, cohérence des noms | « Global, bien pensé » |

Plusieurs chantiers tournent en parallèle. Chaque page a son agent de développement neuf, et les fichiers communs (theme.css, kit, AppLayout, routes) passent par moi.

## Suivi
Chaque chantier a son dossier docs/refonte/<page>/ (plan.md, revues.md). L'état d'avancement est tenu ici.

| Chantier | État |
|---|---|
| Assistant dans le menu | Fait |
| Service | Tour 4 corrigé, bloc Rejetés ajouté (/rejected-calls redirige, entrée retirée du menu). ui:check sans ✗ sur 7 vues. Relecture en pleine résolution faite par le coordinateur : 3 défauts trouvés et corrigés, et ajoutés aux contrôles automatiques. Tour 5 de revues en cours (D, N, O, A) |
| Marques demandées et Marques | Prototype dans l'application fait : une seule page de demandes (piles, liste et dossier, clavier, palette, lots, annulation), tableau des Marques avec bascules et autres noms. 36 actions vérifiées en base et 25 parcours Playwright, sans échec ; ui:check sans ✗ ; ajouté à config/ui.php. Tour 1 de revues de la page réelle en cours (D, N, O, A). Données fictives à supprimer : `php scratchpad/marques-seed/seed.php clean` |
| Inventaire global des pages | Fait (docs/refonte/inventaire-global.md) |
| Architecture et menu cible | Décidés (docs/refonte/architecture.md) |
| Vague 2 : Appels, Numéros (avec Routage, Assignations, RSVA), Sources (avec Soldes), Fournisseurs, À vérifier, Alertes agents, Liste noire | Construites et revues 3 tours (119 agents). Remarques bloquantes ou importantes par tour : Appels 40 → 16 → 12 ; Numéros 38 → 22 → 12 ; Sources 36 → 13 → 6 ; Fournisseurs 23 → 14 → 8 ; À vérifier 30 → 11 → 9 ; Alertes agents 31 → 7 → 9 ; Liste noire 15 → 6 → 2. Corrections du tour 3 faites. À venir : passe commune du kit, déclaration des états, puis tours de revue jusqu'à une revue vide |
| Vague 3 : Superviseur, Serveur SIP, Testeurs, Assistant, Centres | Construites sur le kit final et revues 3 tours ; dernière correction de Centres arrêtée pendant sa vérification visuelle (corrections déjà dans le code ; ui:check Centres : 0 ✗). Ajoutées au thème sombre ; menu : « Centres » sous Statistiques, « Testeurs » remplace les deux testeurs |
| Passe commune du kit | Faite : un composant par rôle sur les 16 pages refaites ; ui:check passe de 20 ✗ à 3 (ces 3 sont antérieurs). Dashboard (7 → 0 ✗) et Live (10 → 0 ✗) harmonisés |
| Finition (vague 2, Marques, Service, Dashboard, Live, Qualité) | Faite : états déclarés et contrôles stricts sur toutes ces pages, puis 3 tours de revue et de correction. Remarques bloquantes ou importantes au 3e tour, toutes corrigées ou tranchées ensuite : Sources 2, Alertes agents 5, Appels 6, Marques 6, Liste noire 7, Fournisseurs 8, À vérifier 9, Numéros 12, Service 14, Dashboard/Live/Qualité 34. Aucune page n'a eu de revue vide |
| Vague 4 (reste du panel) | Vérifier les transferts, fiche marque, historique du softphone : en cours, processus allégé. Pages publiques (statistiques partenaires, documentation API) hors refonte (décision du propriétaire) |
| Outils | Vérifications en parallèle possibles (port libre, utilisateur propre à chaque lancement) ; pas de build (serveur Vite en direct) |


## Questions métier pour le propriétaire (à trancher au réveil ; les pages affichent les données telles quelles en attendant)
- **Sources.** Un processus non identifié écrit chaque jour un reverse sur les appels d'Interne (765 643 € depuis mars). Que représente-t-il, et doit-il compter dans le Bénéfice du Dashboard ?
- **Sources.** Franck n'a aucun paiement saisi, et son solde est la somme de tous ses reverses : est-il payé hors du panel ?
- **Numéros.** L'attribution en masse de 118dash attribue des numéros sans fin réelle ni routage : ils restent attribués pour toujours. Faut-il la garder ?
- **Numéros.** Le compteur d'appels par numéro (CountCallsToPhoneNumbers) est en panne depuis mars. Faut-il le réparer, ou supprimer ces colonnes ? La page compte désormais à partir des appels.
- **Numéros.** Les 08 99 TelOn doivent-ils aussi être au tarif D080 (audit RSVA) ?
- **Superviseur.** Le lien public avec la clé expose le CA, le reverse aux sources, le coût des centres, la marge nette et les liens d'enregistrement. Est-ce voulu pour un lien sans compte ?
- **Serveur SIP.** Quelle est la plage d'IP la plus large acceptable dans les IP autorisées ?
- **Testeurs.** Les demandes faites depuis le Testeur API comptent dans les affichages et les statistiques des sources (et créent un faux visiteur pour une source avec fingerprint). Faut-il les exclure ?
- **Centres.** Le reverse (3 € ou 3,50 €) est payé aux sources même pour un appel non décroché de 10 s ou plus : 19 046 appels et 61 197 € en novembre. Est-ce dû contractuellement ?

## Réponses du propriétaire
Voir docs/refonte/decisions-proprietaire.md. Corrections à faire quand la finition sera terminée : Numéros (revenir à total_calls et total_duration), glossaire et Sources (reverse d'Interne = dépenses Google Ads), Testeur API (aucun avertissement sur les statistiques).
