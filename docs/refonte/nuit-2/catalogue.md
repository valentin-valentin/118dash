# Relecture nuit 2 : corrections Numéros, Sources, Fournisseurs

Un seul passage, sans revue par d'autres agents. Chaque remarque retenue, corrigée ou non, avec sa raison.

## Sources

| # | Remarque | Suite |
|---|---|---|
| 1 | « Vérifier le solde » : « Ajouts », « Paiements versés » | Corrigé : « + Crédits », « + Transferts reçus », « − Transferts envoyés », « − Débits » (mots des mouvements). `VerifyDialog.vue` |
| 2 | Fiche, Répartition : « notre serveur seulement » absent | Corrigé : sous-titre du bloc, gris ou rouge avec la raison, même infobulle. Helper unique `serverNote()` dans `lib/sources.js`, utilisé par la liste et la fiche (le texte local de `Sources.vue` est retiré). |
| 3 | Infobulle Solde | Corrigé : `SOLDE_TIP` unique dans `lib/sources.js` (« plus les crédits et les transferts reçus, moins les débits et les transferts envoyés »). |
| 4 | « N libres » avec un seul Provider · Company | Corrigé : écrit seulement à partir de deux couples ; infobulle de la colonne mise à jour. |
| 5a | Éditeur dans l'adresse | Corrigé : `?repartition=<id>` sur `/sources` et sur la fiche (`useUrlParam`), `?verifier=1` sur la fiche ; « Copier le lien » dans les deux fenêtres. Ajouté à `tests/e2e/liens.mjs` (3 contrôles, tous verts). Sur la fiche, le paramètre n'est plus effacé à l'arrivée : il reste tant que la fenêtre est ouverte (règle des liens). |
| 5b | Tab entre les poids | Corrigé : Tab / Maj+Tab passent au poids suivant / précédent ; après le dernier, l'ordre normal (tarif CA, ×). Changer deux poids : clic, chiffre, Tab, chiffre, Entrée = 5 gestes. Contrôlé dans `tests/e2e/repartition.mjs`. |
| 5c | Téléphone : Part à côté du poids, fondu | Corrigé : à ≤ 600 px la part est dans la case du poids (en-tête « Poids · Part »), pastilles à la largeur de leurs noms ; le tableau est dans `ui-twrap` avec le fondu. `useScrollFade` suit maintenant les éléments montés après coup (fenêtre). Vérifié sur capture 390. |
| 5d | Ligne Total | Corrigé : en haut, part « — », comme la fiche. |
| 6a | « / » | Corrigé (pile de touches du kit : inactif sous une fenêtre ouverte) ; « / » rappelé dans le champ. |
| 6b | Entrée, une seule source trouvée | Corrigé : ouvre son éditeur de répartition. |
| 6c | Téléphone : Répartition après Source | Corrigé (ordre des colonnes et groupes recalculés à ≤ 600 px ; vérifié sur capture 390). |
| 6d | Sous-titre | Corrigé : « 11 sources » (pendant une recherche : « N sources trouvées sur M »). |
| 7 | « Paiement » → « − Débiter » / « + Créditer » | Corrigé : deux boutons, la même fenêtre ouverte sur le bon choix. |
| 8 | Conseil « Ajoutez un fournisseur qui passe par Voxnode » | Non changé, comme demandé. |
| — | ui:check `/sources/9` et `/sources/9/edit` : « 118500 sans couleur » | Corrigé : lien de retour du formulaire avec la couleur de la source ; la clé API masquée de la fiche (« 118500 », égale au nom) marquée `data-ui-ok` : ce n'est pas un nom. |

## Numéros

| # | Remarque | Suite |
|---|---|---|
| 9 | Parc, Dernier routage coupé à 1 440 | Corrigé sans toucher au choix par défaut : Provider · Company 214→196, Affiché à 153→142, Plateforme 186→176, Appels 96→80, Durée 100→84 ; `listMin` recalculé. Mesuré : table 1 176 px = carte, Dernier routage 175 px, aucun fondu, rien de coupé (état « a-corriger » compris). |
| 10 | Assignés en ce moment : 2 px de trop | Corrigé : Dernier appel 120→112, somme 1 170 px < 1 176 ; plus de fondu (mesuré). |
| 11 | Fiche d'un numéro : en-tête gris | Corrigé : pastilles `PcTags` (slot `sub` ajouté à `DetailDialog`). |
| 12 | Ordre « Provider · Company » partout | Corrigé : `company-first` supprimé de `PcTags` et de tous ses appels (Parc, Assignations, Routage, ModelTable, recherche ⌘K) ; en-têtes, infobulles, sous-titres (fiche, routage, ajout de numéros), Audit RSVA (provider en haut), LiveNumbers ; filtres Provider avant Company (Numéros, Appels, Service) ; colonnes optionnelles d'Appels et faits de la fiche d'appel ; tri serveur de la colonne par provider puis company (clé `company` gardée pour les liens). Non changé : formulaires Ajouter / Modifier des numéros (Company d'abord, car la liste des providers dépend de la company choisie) ; Dashboard « Par company ». |
| 13 | Bloc « Répartition » du Parc | Corrigé : « Par Provider · Company » (ancre `#par-provider-company`). Aucun lien de Fournisseurs ne menait à ce bloc : le seul lien « Répartition des sources » mène à `/sources` et reste juste. |
| 14 | Audit RSVA, infobulle | Corrigé : « Code D080 ». |
| 15a | Assignations, jour vide | Corrigé : plus de sous-titre au-dessus de la phrase « Aucune assignation … ». |
| 15b | En-tête de la source affichée | « Affiché à » partout (Parc, À corriger, Assignés en ce moment, comme la fiche du numéro et le filtre) : il dit la relation, pas seulement « Source » ; l'heure de fin est dans l'infobulle. |

## Fournisseurs

| # | Remarque | Suite |
|---|---|---|
| 16 | « dont N réservés à <source> » sans couleur | Corrigé : carré de couleur de la source (couleur ajoutée à `reserved_by`, `SupplierController`). |
| 17 | Survol d'un groupe | Corrigé : la rangée sous le curseur prend deux surcouches de survol, un cran au-dessus de la rangée du provider. Non vérifié sur capture (survol). |

## Outil

| # | Remarque | Suite |
|---|---|---|
| 18 | `ui:shots` : pied collant sur les champs | Corrigé : pendant chaque capture pleine page (vue et états), les pieds `sticky` en bas (et `fixed` dans un formulaire hors fenêtre) passent en `static`, puis sont rétablis. |

## Preuves

- `php -l` : `PhonenumberController.php`, `SupplierController.php` sans erreur.
- `npm run ui:check -- /phonenumbers '/phonenumbers?vue=assignations' '/phonenumbers?vue=rsva' /sources /sources/3 /sources/9 /sources/9/edit /suppliers` : aucun ✗.
- `node tests/e2e/repartition.mjs` : tout bon (test adapté : Total en haut, contrôle de Tab ajouté). `node tests/e2e/liens.mjs` : tout bon (3 contrôles Sources ajoutés).
- Captures 1440 clair et 390 de /sources, /sources/3, /sources/8, /phonenumbers, Assignations, relues en pleine résolution ; captures supprimées.
