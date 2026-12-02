# Règles de finition : registre des remarques du propriétaire

Chaque remarque du propriétaire devient ici une **règle générale**, valable pour toutes les pages, avec son mode de contrôle.
- **Auto** : vérifiée par `npm run ui:check` (`scripts/ui-tables.js`), en clair et en sombre, **dans la page, dans chaque fenêtre** (déclencheurs `data-shot`, ouverts un à un), **dans chaque état déclaré** (`window.__uiStates`) **et à 390 px** (téléphone : textes coupés hors des zones qui défilent, boutons écrasés ou hors de l'écran, tableaux). Un ✗ = page non terminée.
- **Zoom** : relue sur des découpes en pleine résolution (capture x2, `sips -c H W --cropOffset Y X`, zones ≤ 1 400 px), avec une mesure écrite pour chaque règle.

Ce registre empêche de refaire une erreur déjà signalée ; il ne suffit pas à juger une page. En plus, sans attendre de remarque :
- **Inventaire des styles** (`scripts/ui-styles.js`, dans `ui:check`) : couleurs hors thème, retraits disparates, rangées de hauteurs presque égales, titres de blocs non alignés = échec ; valeurs isolées = « ⚠ à regarder », justifiées une par une.
- **Agent neuf sans le registre**, sur découpes en pleine résolution, chargé de trouver ce que personne n'a vu ; chaque défaut trouvé entre ici.

Avant de présenter une page : `ui:check` sans ✗, puis chaque règle « Zoom » cochée avec sa mesure dans `docs/refonte/<page>/revues.md`.
Nouvelle remarque du propriétaire : l'ajouter ici aussitôt, l'automatiser si elle est mesurable, vérifier que le contrôle **échoue** sur le défaut d'origine, puis l'appliquer à **toutes** les pages refaites.

## Tableaux
| # | Règle | Contrôle |
|---|---|---|
| T1 | Un seul gris pour les lignes intérieures : entre rangées, filets verticaux, soulignements de groupe = `--line` ; sous l'en-tête = `--line-2` (comme le Dashboard) | Auto |
| T2 | Un filet vertical devant chaque groupe de colonnes, le premier compris | Auto |
| T3 | Le soulignement d'un groupe va d'un filet à l'autre (bordure pleine, pas de retrait) | Auto |
| T4 | Le titre d'un groupe est centré verticalement entre le haut de sa cellule et son soulignement | Auto |
| T5 | Un en-tête tient sur deux lignes au plus ; dans une rangée, la coupure est voulue (jamais au milieu d'un groupe de mots) | Auto (lignes) + Zoom (coupure) |
| T6 | Le bord droit du texte d'un en-tête = le bord droit de ses valeurs | Auto |
| T7 | Libellé et valeur d'une rangée sur la même ligne de base | Auto |
| T8 | Zéros en gris (`--tx-4`) ; « — » d'une seule couleur dans la page, celle du Dashboard | Auto |
| T9 | Aucun texte ne sort de sa cellule ni n'en chevauche un autre | Auto |
| T10 | Deux tableaux empilés qui ont les mêmes colonnes les ont au même endroit | Auto |
| T11 | Le survol garde le fond coloré des cases colorées ; la colonne figée prend aussi le fond de survol | Zoom (capture survolée) |
| T12 | Le même espace de chaque côté d'un filet ; un seul jeu de retraits (variables de theme.css), aucun retrait propre à une page | Zoom |
| T13 | Les cases colorées gardent la séparation entre rangées | Zoom |
| T15 | Aucun en-tête (groupe compris) ne touche ni ne dépasse le bord de sa cellule | Auto |
| T16 | Pas d'écart affiché pour 0 contre 0 | Auto |
| T17 | Pas de colonne vide sans en-tête ; toutes les rangées d'un tableau à la même hauteur, à nombre de lignes égal (un tableau dont les secondes lignes sont rares, comme Fournisseurs, ne les réserve pas : rangée d'une ligne par défaut, retour du propriétaire du 02/12) ; chiffres jamais centrés | Auto |
| T14 | Le gras ne sert que selon la règle du Dashboard (ligne Total, colonne clé) | Zoom |

## Page et fenêtres
| # | Règle | Contrôle |
|---|---|---|
| P1 | Un seul gabarit de titre de bloc : titre, sous-titre, puis contrôles et liens à droite | Zoom |
| P2 | Un seul gabarit de section dans les fenêtres (titre au même x, tableaux de même largeur, même cadre) | Zoom |
| P3 | Pas de libellé qui répète un filtre ou un sélecteur ; pas de colonne qui porte le nom de son groupe | Zoom |
| P4 | Pas de paragraphe d'aide sous un tableau : définitions dans l'infobulle des en-têtes | Zoom |
| P5 | Un cas sans donnée (non mesuré, vide, fermé) affiche un message clair, jamais un tableau sans chiffres | Zoom (chaque état) |
| P6 | Téléphone : rien de coupé en plein mot sans signe de défilement ; en-têtes qui ne se touchent pas | Zoom (390 px) |
| P8 | Contrôles d'une même rangée (boutons, filtres, sélecteurs) : même hauteur, centrés sur la même ligne | Auto |
| P7 | Clair et sombre : mêmes règles, contrastes lisibles (paliers de couleur distincts du fond) | Auto + Zoom |
| P9 | Un nom de source, de provider ou de company affiché comme donnée porte toujours sa couleur (marque canonique) : carré `.ui-sw` devant un nom seul (`kit/EntityName.vue`, comme Sources et Fournisseurs), pastilles `.ui-ctag` pour une paire Provider · Company (`sources/PcTags.vue`). Partout : tableaux, sous-lignes, faits des fiches, listes de noms, filtres (FilterPills), recherche ⌘K. Seules exceptions : texte courant dans une phrase, titres (de page, de fenêtre, de section), listes déroulantes natives (retour du propriétaire, 02/12) | Auto (`data-entity` sans marque, nom connu écrit nu) + Zoom |
| T18 | **Couleur des écarts (décidée le 03/12)** : une seule règle, une seule fonction (`kit/table.js` `gapTone`), le sens déclaré par colonne (`bad-up`, `bad-down`, `neutral`, posé en `data-gap` sur la seconde ligne). Rouge seulement pour une dégradation : hausse des perdus et non décrochés (nombre et part), de l'attente, des médiocres et dégradés, des rejets, des sonneries sans réponse, des alertes agents et appels à vérifier, des numéros à corriger et routages en échec ; baisse de la part décrochée et du score audio. Gris dans les deux sens pour les volumes et l'argent (appels, affichages, CA, reverse, bénéfice, transferts, durées, heures d'agents, assignations, soldes). Seuil du Dashboard : ±10 % de la valeur comparée, ±2 pt pour une part. Vert seulement au Dashboard (amélioration d'un chiffre colorable), jamais sur un volume. Pas de couleur en mode « Valeur comparée » ni le dimanche (Dashboard). Performance CC hors règle (contenu gardé tel quel) | Auto (ui-styles.js : écart signé coloré sans `data-gap`, coloré sur une colonne `neutral`, ou rouge dans le sens d'une amélioration = échec) + Zoom |
