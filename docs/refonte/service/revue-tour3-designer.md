Verdict : **non.** La page n'est pas digne d'une app pro utilisée toute la journée. J'ai trouvé 4 défauts bloquants, 15 importants et 7 mineurs.

Mesures en px CSS (pixels de la capture ÷ 2). Les découpes sont dans `/private/tmp/claude-501/-Users-vmb-sites-118dash/47a5c766-58f1-4737-bba5-6d9948bed00c/scratchpad/rev3/`. Rien n'a été modifié dans le projet.

## Bloquantes

1. **Même journée, deux réponses différentes** (today-1440 contre week-1440, bloc demi-heure).
   - En vue Jour, lundi 30 : 17:30 affiche 1 appel, puis 18:00 à 19:30 affichent des « 0 » gris. Les Équipes y donnent « En poste 32,0 » alors qu'aucun appel n'arrive.
   - En vue Semaine, ce même lundi : 17:30 à 19:30 affichent « — ».
   - Les demi-heures à venir d'un jour en cours se lisent donc « 0 appel, 0 perdu », ce qui est faux.
   - Correction : une seule règle pour « pas encore » et « fermé », la même dans les deux vues. Pour aujourd'hui, ne pas afficher de 0 après l'heure en cours (rangée vide ou masquée).

2. **Grande carte presque vide en vue Semaine** (week-1440-full, y 1450–2370 de la capture).
   - Le tableau d'une colonne (« Lun 30 ») fait environ 232 px de large dans une carte d'environ 1 177 px : à peu près 945 × 460 px de blanc encadré.
   - Cause dans le CSS : `.ui-heat.narrow { width:auto }` alors que la carte reste en pleine largeur.
   - Correction : ajuster la carte au tableau (classe `fit`), ou donner aux colonnes une largeur minimale qui remplit la carte.

3. **Bords droits des blocs désalignés** (week et weeks 1440).
   - La page s'arrête à x = 1408.
   - « Le service » s'arrête à environ 1282 en Semaine et 4 semaines, mais à 1408 en Jour. Le tableau change donc de largeur avec exactement les mêmes colonnes, et la page saute au changement de période.
   - « Jour par jour » et « Semaine par semaine » s'arrêtent à environ 1402, 6 px avant le sélecteur placé juste au-dessus.
   - « Appels mis en file » s'arrête à 1146, alors que son lien « Exemples… » est collé à 1408 : 262 px de vide entre la carte et le lien qui la concerne.
   - Correction : une seule règle de largeur (pleine largeur partout, ou ajusté partout avec les actions alignées sur la carte).

4. **Coins cassés sur tous les tableaux des fenêtres** (dlg-calls, dlg-slot, dlg-cell ; zoom dans `dlg-corner-z.png` et `dlg-corner-rz.png`).
   - Le filet du haut s'arrête environ 8 px avant chaque coin et les filets latéraux ne commencent qu'à environ 4 px plus bas. Les 4 coins de chaque tableau ont un trou.
   - Cause : `.ui-dlg-flat .ui-table { border-radius:8px; box-shadow:0 0 0 1px }`. Les fonds carrés des cellules d'en-tête et de la rangée Total recouvrent l'arrondi.
   - Correction : un conteneur avec `overflow:hidden`, une bordure et l'arrondi, plutôt que ce réglage posé sur la table.

## Importantes

5. **Les tuiles colorées sont dessinées de deux façons.**
   - En vue Jour : cases pleines, simple liseré de 1 px en bas, filet vertical de groupe masqué (x 517 dans y1000-x1440).
   - En Semaine et 4 semaines : tuiles avec un retrait de 2 px de chaque côté (écart de 4 px entre colonnes, 5 px entre rangées).
   - Même légende, même rampe de couleurs, deux rendus. Correction : un seul rendu.

6. **Une échelle de couleur pour deux mesures différentes.**
   - La légende annonce « Perdus et agents manquants ». 2 appels perdus et 2 agents manquants ont la même teinte dans le même tableau, alors que ces chiffres ne se comparent pas.
   - La rampe est aussi la couleur d'accent : liens violets, menu actif, pastille « en cours ». Le violet veut donc à la fois dire « cliquable / sélectionné » et « problème ».
   - Correction : une échelle par mesure, ou ne colorer qu'une mesure ; une teinte qui ne soit pas l'accent.

7. **Les filets s'arrêtent avant le bord droit des grilles.**
   - Semaine type (weeks-1440, y 1300–2660) : les filets de rangée s'arrêtent 12 px avant le bord de la carte (x 1396 contre 1408).
   - Cause : `.ui-heat { border-right:12px solid var(--bg) }`. Correction : retirer ce réglage et gérer le liseré sur les cases.

8. **« — » foncé à côté de « 0 » gris.**
   - Le tiret est en encre pleine (proche de #111) alors que les zéros sont gris (`--tx-4`). Une case vide pèse plus lourd qu'un zéro. Visible dans le Total d'« Attente d'un agent », les colonnes Agents (y 3650–3950), la colonne Samedi de la Semaine type, la colonne Total des fenêtres et la ligne Voxnode de Mis en file.
   - Le Dashboard affiche ses zéros en noir, pas en gris : les deux pages ne suivent pas la même règle.
   - Correction : « — » en `--tx-4`, et une règle commune avec le Dashboard pour les zéros.

9. **Le Total d'« Attente d'un agent » vaut « — »** (y 551, colonnes « 9 sur 10 » et « Médiane »). La rangée la plus regardée a un trou au milieu.
   - Correction : calculer ces valeurs, ou laisser la case vide sans tiret.

10. **Comparaisons manquantes par endroits, rangées de hauteur inégale.**
    - Exemples : médiane Voxnode (« 1 min 30 », « 1 min 19 », jamais de comparaison) ; « Moment inconnu 0 » ; colonne « Agent libre, resté en file » (135, 446, 522 sans comparaison) ; en 4 semaines, Équipes « Heures » comparé mais « Décrochés » non ; rangée « Sans équipe » sur une seule ligne.
    - Correction : toujours réserver la ligne de comparaison, et afficher « — » en gris quand il n'y en a pas.

11. **La ligne survolée a la couleur de la rangée Total.**
    - `--bg-hover #f7f8fa` contre `--bg-sub #f8f9fa` : une ligne survolée devient identique au Total (card2-hover).
    - Des lignes non cliquables (`.r-plain`) changent aussi de fond, ce qui fait croire qu'elles s'ouvrent.
    - Des captures de fenêtres gardent une ligne teintée : « Libres sans client » dans la fenêtre de la demi-heure, « Perdus, moment inconnu » et « 9 sur 10 » dans la fenêtre de la case.
    - Correction : un gris de survol distinct, et pas de survol sur les lignes non cliquables.

12. **Le style de la rangée Total varie d'un tableau à l'autre.**
    - Fond gris et gras dans « Le service » et « Mis en file ».
    - Gras sans fond pour « Toutes les équipes » dans la fenêtre de la demi-heure.
    - Ni l'un ni l'autre pour « Décrochés » et « Perdus » dans la fenêtre « Détail des appels ».
    - En plus, des colonnes en gras (« En % », « Décrochés par heure d'agent ») se confondent avec le Total.

13. **Plusieurs mots pour la même chose.**
    - Une même cause : « Agent libre » (en-tête), « Agent libre, client resté en file » (Mis en file), « Agent libre, resté en file » (Jour par jour).
    - Une autre : « Libres sur l'autre » et « Libres seulement sur l'autre plateforme ».
    - Les pertes avant la file : « Avant la file », « Perdus pendant le message d'accueil », « Pendant l'attente imposée ».
    - Les totaux : « Total », « Tout le centre », « Toutes les équipes », y compris dans une même fenêtre.
    - Jargon et abréviations : « / 100 décr. », « pertes : 23 j sur 24 », « 5 j sur 6 », « lues 23 jours », « Attente imposée faite ».

14. **Fenêtres trop larges pour leur contenu.**
    - Fenêtre de la demi-heure : 1 040 px de large, contenu d'environ 640 px.
    - Fenêtre Sonneries : tableau de 460 px, plus de la moitié de la fenêtre vide.
    - Fenêtre « Détail des appels » : deux colonnes déséquilibrées, avec un vide d'environ 175 px puis d'environ 600 px sous « Ni décrochés ni perdus ».
    - Correction : largeur de fenêtre ajustée au contenu ; une seule colonne quand les hauteurs ne s'équilibrent pas.

15. **Libellés coupés sur deux lignes dans les fenêtres** (dlg-calls y1200 : « Pendant l'attente imposée », « dont numéros masqués », « Temps avant de raccrocher, médiane / moyenne »).
    - Les colonnes de chiffres ont plus de 100 px libres. Contraire à la règle « une rangée tient sur une ligne ». Correction : élargir la colonne des libellés.

16. **Paragraphe d'aide en bas de « Détail des appels ».**
    - « Moment connu pour 100 % et 92 % des perdus, attente d'un agent connue pour 100 % et 98 % des décrochés (notre serveur et Voxnode). »
    - Illisible, et contraire à la règle « pas de paragraphe d'aide ». Correction : le mettre dans une infobulle ou dans les cellules concernées.

17. **Tirets élargis dans toute la page.**
    - `font-feature-settings:'tnum'` est posé sur toute `.ui-page` (theme.css:46). Dans Inter, cela élargit les tirets : le titre s'affiche « Demi - heure par demi - heure » (`title-hyph-z.png`). Les « 2–8 nov. » et « Lun 23 : 235 » utilisent les mêmes réglages et sont probablement touchés aussi.
    - Correction : réserver `tnum` aux cellules de chiffres.

18. **Téléphone : colonne figée.** Au défilement 0, l'ombre de la première colonne est déjà visible (x environ 72 et 122). Un filet fantôme coupe aussi la case d'en-tête « Plateforme » / « Équipe » (`ph-svc-head.png`, `ph-eq-head.png`). Correction : afficher l'ombre seulement quand le tableau a défilé, et ne pas tracer de filet de groupe sous la case figée.

19. **Sombre : nuances de la rampe trop proches.** La case « 1 » (environ #26283f) se distingue à peine du fond #0f1115. Les niveaux « 5 à 9 » et « 10 et plus » sont trop proches l'un de l'autre. Correction : refaire l'échelle sombre avec des écarts de luminosité réguliers.

## Mineures

20. Le sous-titre des blocs passe sous le titre pour « Le service » mais reste sur la même ligne pour « Équipes » (téléphone, `today-390-full`).
21. Le sous-titre « aux heures d'ouverture · Notre serveur · Voxnode » répète les en-têtes de colonnes. « Demi-heure par demi-heure » n'a aucun sous-titre alors que « Jour par jour » en a un.
22. Mis en file, 4 semaines : « 4 » en noir à côté de « 0,0 % » en gris. La part arrondie à zéro paraît nulle ; afficher « < 0,1 % ».
23. Sous-lignes en minuscule (« agent sonné, pas décroché ») au milieu de libellés en majuscule. Pour « dont … » ça passe, pas ici.
24. Fenêtre Sonneries : tri par somme invisible (prepose995 avec 120 / 1 classé après 132 / 0) et pas de bordure de carte, contrairement aux autres tableaux.
25. En-têtes de fenêtres de hauteurs différentes : 82 px avec sous-titre (Détail des appels), 66 px sans (demi-heure).
26. Téléphone : la colonne Total de la fenêtre est coupée net (« 7… ») ; le texte d'aide de la recherche est coupé en plein mot (« Rechercher un appe »).

## Verdict

**Non.** Les données sont riches, mais la finition n'y est pas : largeurs et bords droits différents d'un bloc et d'une période à l'autre, grande carte presque vide en vue Semaine, coins cassés dans toutes les fenêtres, et deux dessins de grille. Surtout, la même journée donne deux réponses (« 0 » contre « — ») selon la vue. Le violet sert à la fois de lien, de sélection et d'alerte, et le vocabulaire change d'un tableau à l'autre. Un responsable de plateau qui ouvre cette page toute la journée finira par douter des chiffres. Il faut d'abord corriger les points 1 à 4, puis harmoniser la grille, les totaux, les tirets et les libellés (5 à 13), avant un nouveau tour de revue.