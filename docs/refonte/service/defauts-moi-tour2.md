# Défauts relevés par moi : page réelle, 26/11, 1440 (étape 5, tour 2)

Captures : scratchpad/full/d26-0..2.png. Chaque défaut a sa mesure. À corriger dans le système (theme.css, ModelTable) dès qu'il est général.

## Bloquants
1. **« Appels mis en file » cassé** quand `queueCauses` vaut null pour les deux plateformes. L'API locale renvoie null le 26/11.
   - On voit la carte avec la seule colonne « Première cause » et les 7 libellés, sans aucun chiffre.
   - Les filets de ligne s'arrêtent à mi-carte, et la carte garde 600 px de vide à droite.
   - Attendu : quand aucune plateforme n'est mesurée, pas de tableau mais une ligne grise « Non mesuré ce jour-là ». Quand une seule plateforme est mesurée, seul son groupe s'affiche, sans les colonnes vides.

## Importants
2. **En-têtes qui passent à la ligne au hasard.**
   - Bloc 1 : « En % des / mis en file » et « Moment / inconnu » sont sur deux lignes, « Avant la file » et « Jamais servis » sur une seule. Les colonnes ont pourtant la même largeur.
   - Bloc 2 : « Attente 9 sur 10 » tient sur une ligne et colle à « Perdus » (environ 10 px d'écart), alors que ses voisins sont sur deux lignes.
   - Équipes : « Décrochés par / heure d'agent » est seul sur deux lignes.
   - Règle à poser : dans un même tableau, tous les en-têtes de colonnes de chiffres ont le même nombre de lignes, au moins 16 px d'écart entre deux en-têtes, et jamais de coupure dans un groupe de mots (« des / mis »). Raccourcir les libellés ou les couper à un endroit voulu, avec la même règle partout.
3. **Gras incohérent.**
   - La colonne « En % des mis en file » (bloc 1) et la colonne « Décrochés par heure d'agent » (Équipes) sont en gras sur toutes les lignes.
   - Partout ailleurs, seul le Total est en gras.
   - Règle à poser : le gras est pour la ligne Total, rien d'autre (une colonne en gras ne dit rien).
4. **« — » noir dans le Total du bloc 1** (9 sur 10, Médiane) : une valeur absente doit être grise, comme les zéros. Et un Total vide n'apprend rien : soit une vraie valeur (l'API donne-t-elle realWait sur l'ensemble ?), soit une case vide grise.
5. **Doublons de libellés dans le bloc 2.**
   - Le groupe « Mis en file » contient une colonne « Mis en file ».
   - Le groupe « Agents, notre serveur » et le sous-titre « notre serveur » répètent le choix du sélecteur.
   - Le groupe « Toutes les équipes » répète le second sélecteur.
   - Règle : ne pas répéter les filtres. La colonne s'appelle « Appels », et les groupes « Agents » et « Équipes ».
6. **Même donnée, noms différents.**
   - Bloc 2 : « En poste / En pause / En déjeuner ».
   - Équipes : « Temps en appel / Temps en pause / Temps en déjeuner ».
   - Unifier : « En appel / En pause / En déjeuner » sous le groupe « Part du temps pointé ».
7. **Titres de blocs inégaux.**
   - « Le service » et « Équipes » ont un sous-titre (période · vs …), « Appels mis en file » n'en a pas.
   - Le lien « Exemples… » est collé au titre, alors que « Détail des appels » est calé à droite.
   - Un seul gabarit : titre, sous-titre, puis contrôles et lien à droite.

## Mineurs
8. Le Total du bloc 1 a ses écarts, mais l'écart de « 9 sur 10 » et de la médiane est absent : cohérent avec 4 si la valeur reste vide.
9. La légende « Perdus, agents manquants : » utilise une virgule pour dire « s'applique aux colonnes ». À dire plus clairement, ou à mettre en infobulle sur les deux en-têtes colorés.
10. La hauteur des lignes du bloc 2 (53 px) est différente de celle des blocs 1 et Équipes (75 px, deux lignes). C'est normal (aucun écart dans le bloc 2), seulement à vérifier quand les écarts sont masqués.

## 4 semaines (w4-*.png)
11. **Bloquant. L'en-tête « Agent libre, client resté en file » (Semaine par semaine) passe sur 5 lignes.**
    - On lit « Agent / libre, / client / resté / en file ».
    - Toute la rangée d'en-tête monte à environ 160 px, et les autres libellés tombent loin sous les groupes.
    - Il faut un libellé court sur deux lignes au plus, ou une colonne plus large.
12. **Le sous-titre du bloc 1 annonce une comparaison qui n'apparaît pas.** Il dit « vs 5 oct. – 1er nov. », mais aucune ligne n'a d'écart en 4 semaines. Soit afficher les écarts (l'API renvoie `previous` pour weeks), soit retirer « vs … ».
13. **Les « — » ne sont pas de la même couleur partout.** Dans le Total du bloc 1, ils sont gris en 4 semaines et noirs en Jour (d26-0). Ils doivent être gris partout.
14. **Il reste des paragraphes d'aide sous les tableaux.**
    - « Pertes de notre serveur mesurées 23 jours sur 24… » et « Semaine 45 : … mesurées 0 jours sur 6 » sont des phrases longues sous les tableaux, contre la règle « pas de paragraphe d'aide » (définitions en infobulle).
    - L'accord est faux : « 0 jours ».
    - Ces informations vont dans une infobulle sur la ligne ou sur l'en-tête concernés, ou deviennent une marque discrète sur la valeur (comme « en cours »).
15. **Les colonnes de « Semaine par semaine » ne sont pas alignées sur celles du bloc 1 au-dessus.** « Appels » se termine à 660 px contre 676 px, à cause de la colonne en plus. Les deux tableaux ont le même début de colonnes : soit les mêmes largeurs avec la colonne en plus au bout, soit pas de colonne en plus.
16. **Semaine type.**
    - La colonne Samedi touche le bord droit de la carte.
    - Les filets de ligne s'arrêtent avant le bord droit (1 938 px) alors qu'ils partent du bord gauche, ce qui est asymétrique.
    - L'en-tête « Heure » est aligné à gauche et les jours sont centrés, alors que partout ailleurs les en-têtes de chiffres sont à droite. C'est voulu pour des cases, mais à vérifier avec les autres grilles du site (la mosaïque).
17. **Le sélecteur « Écart / Valeur comparée » est répété dans 3 blocs** (Le service, Semaine par semaine, Équipes). C'est un seul réglage de lecture : un seul sélecteur, en haut de page, comme le Dashboard. À vérifier avec conventions.md.

## Sombre (dk-*.png)
18. **Retours à la ligne des en-têtes du bloc 2 en sombre** (la classification serveur apparaît) : « Libres sur / l'autre / plateforme » est sur 3 lignes, « Agent libre » sur 1, « Pas assez / d'agents » sur 2. La rangée d'en-tête est inégale, c'est la même règle que le point 2.
19. **Les paliers 1 et 2 de la rampe se distinguent à peine du fond en sombre** (08:00 « 1 », 09:30 « 1 »).

## Téléphone (mob-*.png)
20. **Bloc 1 à 390 px.**
    - La colonne figée prend environ 40 % de la largeur.
    - Il reste une bande vide d'environ 100 px au-dessus de « Plateforme », à la place de la rangée des groupes, qui est coupée.
    - « En % d… » est coupé en plein mot, sans aucun signe qu'on peut faire défiler.
21. **Bloc 2 à 390 px.**
    - Les en-têtes « Appels » et « Perdus avant la file » se touchent.
    - L'ombre de la colonne figée est presque invisible.
22. **Le texte de la recherche est coupé** (« Rechercher un appe »). Le défaut concerne tout le site, pas seulement Service : à noter pour l'harmonisation.

## Relecture en pleine résolution (crop/b1-*, b2-*) : ce que j'avais raté

La relecture des captures réduites ne suffisait pas. Ces défauts se voient à 100 %.

23. **Bloquant. Une ligne verticale manque entre la colonne des libellés et le premier groupe.**
    - Bloc 2 : il y a un filet avant « Mis en file », « Agents » et « Équipes », mais aucun entre « Heure » et « Tous les appels ».
    - Équipes : aucun filet entre la colonne des libellés et les colonnes de chiffres non groupées. Le seul filet est celui qui ouvre « Part du temps pointé ».
    - Règle : chaque début de groupe a son filet, le premier compris. Les colonnes non groupées qui suivent la colonne des libellés forment un bloc séparé du groupe suivant, et c'est déjà le cas.
24. **Bloquant. Le soulignement des groupes n'est pas aligné sur le texte des colonnes.**
    - Il est rentré de 10 px de chaque côté, quelle que soit la table (theme.css l.136, `calc(100% - 20px)`).
    - Le retrait réel des cellules varie selon le tableau : dense 9 px, b2 6 px, mobile 6 ou 4 px, et `gs` 24, 16, 14 ou 10 px à gauche.
    - Résultat : dans le bloc 2, le soulignement de « Tous les appels » s'arrête 4 px avant la fin de « Perdus avant la file », et celui de « Mis en file » 4 px avant « Attente 9 sur 10 ». Dans le bloc 1, il tombe presque juste. Il change donc d'un tableau à l'autre.
    - Règle : le soulignement commence au bord gauche du texte de la première colonne du groupe et finit au bord droit du texte de la dernière, avec les mêmes variables de retrait que les cellules.
25. **Bloquant. Les retraits dans un groupe ne sont pas symétriques.**
    - Le premier chiffre après un filet est à 24 px (dense) ou 16 px (b2) du filet.
    - Le dernier chiffre avant le filet suivant n'est qu'à 9 px ou 6 px. Le texte colle donc au filet à droite (« Perdus avant la file », « Libres sans client », « Jamais servis ») et flotte à gauche.
    - Règle : même espace de chaque côté d'un filet. Un seul jeu de retraits pour tous les tableaux (une variable `--cell-x` et `--group-x`), et plus de retraits propres à Service.vue (l.985-992).
26. **Les filets de ligne disparaissent sous les cases colorées.** Dans la colonne « Perdus » du bloc 2, entre 08:00 (palier 1) et 08:30 (palier 3), on ne voit plus le filet : la teinte du palier 1 est trop proche de celle du filet. Il faut un écart de 1 px de fond entre deux cases colorées (comme la grille, `box-shadow: inset 0 -1px var(--bg)`), ou un filet par-dessus.
27. **« Attente 9 sur 10 » n'est qu'à 12 px de « Perdus »** : c'est le point 2, confirmé en pleine résolution.

## Équipes et fenêtres, en pleine résolution
28. **Équipes : les zéros ne sont pas grisés.** « 0,0 % » en pause et en déjeuner pour Maroc est noir, alors que dans le bloc 2 « 0,0 » est gris. Règle du site : un zéro est toujours gris, sur toutes les pages.
29. **Fenêtres : le libellé et la valeur ne sont pas sur la même ligne de base.**
    - Dans « Agents » (demi-heure) et « Détail des appels », le libellé est environ 2 px plus bas que les chiffres : « Médiane » y=77 contre « 10 s » y=75, « Agents manquants » 609 contre 607.
    - Cause à trouver : la police, la taille, le line-height ou un vertical-align différents entre td.l et td.n.
30. **Fenêtre demi-heure : trois gabarits de section différents.**
    - « Agents » a son titre à x=39, avec un tableau sans cadre, bord à bord.
    - « Appels mis en file » a son titre à x=62, avec un tableau dans une carte décalée de 60 px.
    - « Détail des appels » a ses tableaux encadrés deux par deux.
    - Règle : un seul gabarit de section dans les fenêtres (titre au même x, tableau de même largeur, même cadre).
31. **Fenêtre demi-heure : le lien « Exemples… » flotte au milieu**, ni collé au titre ni calé à droite. Même placement que le point 7.
32. **« Détail des appels » : les deux tableaux côte à côte n'ont pas les mêmes colonnes.** « Notre serveur » se termine à 727 px à gauche et à 1 665 px à droite, soit une largeur de 938 px. Les colonnes doivent avoir la même largeur, ou les tableaux s'empiler l'un sous l'autre. Les deux tableaux d'une même rangée doivent aussi avoir la même hauteur.
