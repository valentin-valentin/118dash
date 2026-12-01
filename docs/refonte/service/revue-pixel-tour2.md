Revue de la page Service : 28 défauts, du plus visible au moins visible

Je n'ai pas pu juger trois choses :
- **Le bas des fenêtres.** Leur moitié basse ne montre que la page dessous (« Appels mis en file », « Équipes », la grille…). La fenêtre est en `position: fixed` et la capture d'élément dépasse les ~900 px de hauteur visible. C'est un défaut de capture, mais le bas des fenêtres n'a donc pas été vu : il faut le recapturer avec une fenêtre de navigateur haute, ou en faisant défiler l'intérieur de la fenêtre.
- **Les titres de blocs.** Les captures cardN ne les montrent pas, sauf à travers les fenêtres.
- **L'état aujourd'hui en cours** n'est pas isolé, à part le badge « en cours ».

### Bloquants
1. **Les chiffres d'un même jour diffèrent entre Jour et Semaine** (week-card0/1/3, week-dlg-calls contre day-card0/2, day-dlg-calls).
   - La semaine en cours ne contient que lundi 30, et pourtant : Appels 5 069 contre 5 768, Décrochés 3 697 contre 4 239, Voxnode mis en file 1 227 contre 1 373.
   - En Semaine, « Agent libre, client resté en file » = 0 et « Agents non mesurés » = 384. En Jour : 418 et 0.
   - La grille Semaine affiche « — » après 17:30. Le tableau Jour a des données jusqu'à 19:30.
   - Cause probable : la semaine en cours est coupée à `meta.until` (Service.vue l.89), la vue Jour non.
   - Correction : une seule notion de « maintenant » pour les deux modes, ou l'heure de coupure affichée (« lundi jusqu'à 17:30 »). Pour l'écart sur les causes, voxnode118 doit dire si c'est la source ou un calcul différent.
2. **La fenêtre des exemples contredit le bloc** (day-dlg-ex, week-dlg-ex contre day-card2).
   - Le bloc Voxnode du lundi 30 affiche 418 appels « Agent libre, client resté en file », dont 70 perdus.
   - La fenêtre des exemples, ouverte depuis ce bloc, dit « 0 appels restés en file avec des agents libres, dont 0 perdus » et « Aucun appel laissé en file avec des agents libres ce jour-là ».
   - Cause probable : la liste Voxnode n'a pas été lue ce jour-là (l.536, `listDays`). L'absence de liste est alors présentée comme une absence d'appels.
   - Correction : dire « Liste de Voxnode non relevée ce jour-là », ou proposer le dernier jour relevé.
3. **Moyenne par jour fausse dans la case de la grille 4 semaines** (weeks-dlg-cell).
   - Titre « Les lundis, 09:30 – 10:00 », sous-titre « moyenne de 9, 16, 23 nov. ».
   - « Décrochés mesurés » vaut 369 (Notre serveur) et 318 (Voxnode), alors que les Appels valent 171 et 147. Les décrochés dépassent les appels.
   - Cause : la ligne est sommée sur les 3 jours au lieu d'être moyennée. Il faut diviser par le nombre de jours, comme les autres lignes.
4. **Colonne Total coupée dans « Détail des appels »** (weeks-dlg-calls, m-dlg-calls).
   - Tableau « Perdus » sur 4 semaines : l'en-tête devient « Tota » et la valeur « 26 40… » est coupée au bord.
   - Sur téléphone, toute la colonne Total des tableaux côte à côte est hors champ, sans signe qu'on peut faire défiler.
   - Cause : `.ui-dlg-cols > div { overflow-x: auto }` (theme.css l.184) avec des colonnes de largeur libre.
   - Correction : colonnes à largeur fixe partagée (voir point 7). Sur téléphone, un seul tableau par ligne, Total visible, libellé qui passe à la ligne.
5. **Sur téléphone, les libellés de la fenêtre demi-heure sont tronqués au point de devenir identiques** (m-dlg-slot).
   - On lit deux fois « Perdus penda… » et trois fois « Attente d'un a… ». Les autres : « Appels, lundi … », « Décrochés m… », « Agents manq… ».
   - L'en-tête « Tout le centre » devient « Tout le centr ».
   - Cause : `.ui-dlg-flat` en `table-layout: fixed`, première colonne à 34 % avec ellipse (theme.css l.179-181).
   - Correction : sous 900 px, `white-space: normal` sur la première colonne, sans ellipse.
6. **Message vide collé au bord de la fenêtre** (day-dlg-ex, week-dlg-ex, dark-dlg-ex, m-dlg-ex).
   - « Aucun appel laissé en file… » commence à x = 0, sans aucune marge, sous un titre décalé de 40 px.
   - Cause : `.ex { padding: 0 0 8px }` et `.ui-note` sans marge (Service.vue l.939 et le style `.ex`).
   - Correction : `padding: 16px 20px` sur l'état vide, et aligner le texte sur le titre.

### Importants
7. **Les colonnes ne s'alignent pas d'un tableau à l'autre.**
   - Week-card0 et week-card1 ont les mêmes colonnes, l'un sous l'autre : « Appels » finit à x = 433 dans l'un et 373 dans l'autre, et les filets de groupe sont décalés de 15 à 50 px. Cause : la première colonne prend sa largeur du libellé (« Plateforme » contre « Lun 30 en cours »). Correction : même `lw`/`cw` (colgroup) pour les deux tableaux.
   - Day-dlg-calls : les tableaux gauche et droit n'ont pas les mêmes largeurs de colonnes (« Notre serveur » finit à 209 px du bord à gauche, 233 px à droite). « Perdus » et « Ni décrochés ni perdus » ne s'alignent pas non plus sur les tableaux du dessus (395 contre 450). La marge droite de Total passe de 16 px à environ 4 px.
   - Correction : un colgroup commun à tous les tableaux de la fenêtre.
8. **Grille sur un seul jour démesurée** (week-card2, week-dlg-cell, week-dlg-calls).
   - Avec un seul jour (lundi), la colonne fait environ 1 840 px. Ce sont des barres pleine largeur avec le chiffre centré, la lecture devient absurde.
   - Correction : largeur maximale par colonne de jour (environ 120 px, carte ajustée au contenu), ou le tableau demi-heure à la place quand il n'y a qu'un jour.
9. **En-tête de la grille : libellés en haut, vide dessous** (week-card2, weeks-card2).
   - « Heure », « Lun 30 », « Lundi »… sont en haut d'une rangée d'environ 80 px. Les autres tableaux posent leurs libellés en bas.
   - Cause : `ModelTable` ajoute une `ui-thsub` vide (`&nbsp;`) dès qu'une colonne a `sub != null`, même vide.
   - Correction : ne rendre `ui-thsub` que si une sous-ligne n'est pas vide.
10. **Survol perdu sur la colonne figée, sur téléphone** (m-card1-hover, m-card2-hover).
    - La première case (« 10:00 », « Agent libre, client resté en file ») reste blanche pendant que le reste de la ligne est grisé. C'est exactement le reproche du propriétaire.
    - Cause : `.ui-table.pin td:first-child { background: var(--bg) }` (theme.css l.250) écrase le survol.
    - Correction : ajouter `.ui-table.pin tr:hover td:first-child { background: var(--bg-hover) }`, et la variante pour `.r-total`.
11. **Fenêtre demi-heure : chiffres loin de leurs libellés** (day-dlg-slot, week-dlg-cell, weeks-dlg-cell).
    - Trois colonnes de chiffres étalées sur environ 1 200 px : environ 400 px entre un libellé et son premier chiffre, et Total collé au bord droit.
    - Le séparateur de lignes va d'un bord à l'autre de la fenêtre, alors que « Détail des appels » met ses tableaux en cadre avec marges. Deux styles de tableau pour deux fenêtres sœurs.
    - Correction : colonnes de chiffres à environ 120 px, tableau de largeur ajustée, même encadrement que `.ui-dlg-cols`.
12. **Pas de règle unique pour l'emphase des colonnes de ratio.**
    - « En % des mis en file » est en gras sur toutes les lignes (card0), « Décrochés par heure d'agent » aussi (card3/4), mais « Part » est en gris (card2) et les parts de « Détail des appels » sont petites et grises.
    - Dans weeks-card4, le « — » de « Sans équipe » est en gras.
    - Le « 8,7 » du Total de weeks-card4 paraît moins gras que « 72 947 ». C'est un doute, à vérifier dans le DOM.
    - Correction : une seule règle pour les ratios, et jamais de gras sur un « — ».
13. **Le tiret « — » change de couleur selon le bloc.**
    - Il est noir dans week-card2 (créneaux à venir), gris dans weeks-card2 (créneaux fermés), et noir dans les lignes Total (9 sur 10, Médiane).
    - Une valeur absente doit toujours être grisée, comme les zéros (`--tx-4`).
14. **Le même chiffre porte trois noms.**
    - « 9 sur 10 » sous le groupe « Attente d'un agent » (card0), « Attente 9 sur 10 » sous « Mis en file » (card1), « Attente d'un agent, 9 sur 10 » (fenêtres).
    - Dans card1, l'en-tête « Attente 9 sur 10 » tient sur une ligne, alors que ses voisins (« Perdus avant la file », « Agents manquants », « Libres sans client ») passent sur deux. Il n'est qu'à environ 20 px de « Perdus ».
    - Correction : « Attente\n9 sur 10 » et un libellé unique partout.
15. **Total nommé de deux façons, et ce n'est pas toujours une somme** (dlg-slot, dlg-cell).
    - Le tableau « Les appels » a une colonne « Total », le tableau « Agents » une colonne « Tout le centre ».
    - « Agents manquants » vaut 2 + 0 = 1 (day-dlg-slot) et 2 + 1 = 2 (week-dlg-cell). C'est voulu (« solde minute par minute », l.485), mais ce n'est expliqué que dans l'infobulle d'un autre bloc : un analyste lira une erreur.
    - « Décrochés mesurés » a « — » en Total alors qu'il s'additionne.
    - Correction : infobulle sur l'en-tête « Tout le centre » de la fenêtre, et un vrai total pour « Décrochés mesurés ».
16. **La comparaison change de forme selon la fenêtre.**
    - Day-dlg-slot ajoute une ligne « Appels, lundi 23 novembre » au milieu des données. Week-dlg-cell et weeks-dlg-cell n'ont aucune comparaison.
    - Partout ailleurs, la comparaison est la petite ligne sous chaque valeur.
    - « Manque le plus fort » n'existe que dans dlg-cell.
17. **En sombre, la rampe de couleur se lit mal** (dark-card1, dark-dlg-calls).
    - Les paliers 1 et 2 (#22223a, #2e2e4c environ) se distinguent à peine du fond ni l'un de l'autre.
    - « 10 et plus » est un lavande clair, l'élément le plus criard de la page.
    - Les filets verticaux entre groupes sont presque invisibles en sombre.
    - Correction : écarter les paliers bas, baisser la luminance du palier haut, et `--line` plus contrasté en sombre.
18. **Mobile, « Demi-heure par demi-heure »** (m-card1) : la ligne des groupes (« Tous les appels », « Mis en file »…) a disparu. Les en-têtes passent sur une seule ligne et se touchent (« Appels Perdus avant la file »). L'en-tête est collé au haut de la carte, sans marge.
19. **Mobile, « Appels mis en file »** (m-card2) : la colonne figée prend environ 80 % de la largeur. On ne voit qu'un morceau de « App » et de « 1 3… ». Rien n'indique qu'on peut faire défiler, alors que les chiffres sont coupés en plein glyphe (m-card0, m-card3). Correction : libellé qui passe à la ligne, largeur maximale d'environ 55 %, ombre sur le bord droit.
20. **Fenêtre des exemples mal composée** (weeks-dlg-ex, crop du haut).
    - « Copier tout (224) » est seul sur une rangée d'environ 60 px.
    - Il reste environ 450 px vides entre « Issue » et la colonne « Agents libres… ».
    - L'en-tête « Agents libres (nos téléphones) / et sans appel (Voxnode) » est forcé sur deux lignes par un `<br>`.
    - Les lignes font environ 75 px, contre 65 px dans la page.
    - Correction : mettre le bouton dans la ligne du sous-titre et la colonne Issue en largeur auto.
21. **Même fenêtre : une ligne survolée en gris, une autre en gris plus pâle** (day-dlg-slot « Perdus pendant l'attente imposée » et « Attente d'un agent, médiane », week-dlg-cell, m-dlg-calls « 30 s à 1 min »).
    - Ce sont probablement les restes du survol de la souris, ou le gris d'une ligne qui reste après un toucher sur téléphone.
    - C'est un doute, mais sur téléphone l'effet est réel. Correction : `@media (hover: hover)` autour des règles de survol.

### Mineurs
22. Accords et redondances :
    - « sur 1 jours » (l.484 et l.549) ;
    - « 0 appels… dont 0 perdus » (l.770) ;
    - « du 30 nov. au 30 nov. » pour un seul jour (l.730) ;
    - « jour-là » s'affiche « jour - là », avec des espaces autour du trait d'union (glyphe de repli ?).
23. **Survol de la grille** (week-card2-hover, weeks-card2-hover) : le contour de survol est indigo, la teinte même de la rampe, ce qui donne l'air d'une case sélectionnée. Son épaisseur varie aussi : 1,5 px sur une case vide, 3,5 px sur une case colorée (theme.css l.165/167). Correction : une épaisseur unique et une couleur neutre (`--tx-2`).
24. **Grille 4 semaines** (weeks-card2) : la colonne Samedi va jusqu'au bord de la carte. Le liseré blanc existe à gauche du lundi et entre les jours, mais pas à droite. Et 80 % des cases sont des « 0 » gris, ce qui fait du bruit : une case vide sans chiffre suffirait.
25. **Ligne Total à moitié comparée** (weeks-card4) : les heures ont un écart, les Décrochés et « Décrochés par heure d'agent » n'en ont pas. Weeks-card0 n'a aucun écart, sur la même période. La raison n'est que dans une infobulle.
26. **Lien de section placé de deux façons** : « Les appels perdus de la journée › » est calé à droite (dlg-slot), « Exemples d'appels non distribués chez Voxnode › » suit directement le sous-titre. Il faut un seul placement.
27. **« Attente imposée faite (décrochés et perdus) »** (dlg-calls) : un sous-titre gris en ligne de tableau, avec Médiane et Moyenne en retrait. Le tableau de droite devient environ 90 px plus haut que celui de gauche, ce qui laisse un trou sous le tableau de gauche.
28. **Sous-titre de weeks-dlg-cell** : « moyenne de 9, 16, 23 nov. » omet le 2 novembre, inclus dans la période, sans dire pourquoi.

Rien n'a été modifié. Les causes citées viennent de `/Users/vmb/sites/118dash/resources/js/pages/Service.vue`, `/Users/vmb/sites/118dash/resources/js/components/kit/ModelTable.vue` et `/Users/vmb/sites/118dash/resources/css/theme.css`.