# Tour 3 (étape 5) : tri de toutes les remarques

Sources :
- D = designer (revue-tour3-designer.md) ;
- O = utilisateur (revue-tour3-operateur.md) ;
- A = analyste (revue-tour3-analyste.md) ;
- V = voxnode118 (revue-tour3-voxnode118.md : W, I et réponses 1 à 3) ;
- M = moi (defauts-moi-tour3.md).

Décision : **Corriger**, **Rejeter** (avec la raison) ou **Attente** (réponse de voxnode118 ou du propriétaire).

## Données et calculs (d'abord)

| Remarques | Décision |
|---|---|
| A2 | Corriger. Mesure « Agent libre » de la semaine type : ne ramener aux jours de liste que `not_distributed` de Voxnode. Notre serveur garde la moyenne simple. |
| A3 | Corriger. Sonneries par équipe dans la fenêtre d'une case : l'API donne déjà une moyenne par jour, il ne faut pas la diviser de nouveau. |
| A7, O5, V-rép.3 | Corriger. Le sous-total « Agent libre, client resté en file » est la somme des parties mesurées. Il vaut null seulement si les deux parties sont null. Si une partie manque, la case porte l'infobulle « agent libre, non distribué : non mesuré cette semaine » (ou ce jour-là). |
| A8 | Corriger. Couverture partielle de « non distribué » dans Semaine par semaine : « sur N j » en infobulle de la case (listDays). |
| A9 | Corriger. L'infobulle du % sur une base partielle est réservée à Voxnode (`not_distributed`), comme le dit V-I8. |
| A10 | Corriger. Sous-titre propre au bloc Équipes : « vs … » dès qu'Équipes affiche des écarts. |
| A11 | Corriger. La fenêtre d'une case affiche la même valeur que la grille (moyenne par jour, `maxAvg`), avec un libellé identique ; le record (`max`) vient en second : « record sur la période ». |
| A13 | Corriger. Écart en points calculé sur les valeurs arrondies affichées. |
| A14 | Corriger. 0 contre 0 : pas d'écart, avec la même règle que le bloc 1, dans toute la page. |
| A16 | Corriger. Prendre talkPct, pausePct… de l'API pour une équipe ; ne recalculer que les totaux. |
| A17 | Corriger. L'API donne maintenant agentSec, pauseSec, lunchSec, talkSec et pointedSec (V, réponse 4). Afficher les heures à la minute à partir des secondes, et calculer les parts sur ces secondes (talkPct = talkSec / pointedSec). |
| A18 | Corriger. Les attentes Voxnode sont à 10 s près : les arrondir à 10 s à l'affichage (« 2 min 30 »). |
| A19 | Corriger. Détail des appels : les % ont pour base la ligne affichée, ou bien la base est dite dans l'en-tête de colonne. |
| A20 | Corriger. Une case n'est colorée que si sa valeur affichée est au moins 1 (on colore la valeur arrondie). |
| A21 | Corriger. « en cours » seulement si le service est encore ouvert. |
| A25 | Corriger. Infobulle « Décrochés mesurés » : rangés à l'heure d'entrée en file. |
| A26 | Corriger. Voxnode « non distribué » en 4 semaines : la Part se calcule sur les jours mesurés (listQueued), et l'infobulle dit « sur N j ». |
| A23, A24 | Corriger le glossaire et plan.md (1 min sur 10 = 90e centile ; « agent sonné » livré). |
| A1, A5, A6, O1, D1 | Coupure (V, réponse 2) : la marge actuelle suffit. Le 26/11 à 12:00, « ni décrochés ni perdus » vaut 4 contre 2 à J-7. La journée tronquée vient de p118, et en prod until = null après la fermeture est juste. A1 et A5 sont donc rejetées, avec cette raison. « Jamais servis » (V, réponse 3) : J-7 est coupé de la même façon si la page lui passe le même until, à vérifier dans le code, et A6 est rejetée si c'est le cas. La règle d'affichage reste à corriger (O1, D1) : pour aujourd'hui, les demi-heures non commencées ne s'affichent pas (ni « 0 », ni rangée), le sous-titre dit « jusqu'à HH:MM », et le jour en cours et la semaine en cours suivent la même règle. |
| A4 | Rejeter (V, réponse 1). C'est un artefact de p118 : en prod, la liste Voxnode est gardée tous les jours depuis le 18/11. Avant le 18/11, notre classement met en « non mesurés » ce qui pourrait être « non distribué », comme le prévoit le plan. |
| A15, O2 | Corriger. Recapturer la fenêtre de la case avec une fenêtre haute ; si elle est vraiment coupée, la corriger. |
| V-W4 | Corriger. Infobulle de la case des taux de sonneries : les nombres (complètes et refusées). |
| V-W5 | Corriger. Infobulle de la ligne Sonneries de la fenêtre : « sonneries de la demi-heure ; un appel sonné pendant un manque d'agents est classé dans le manque ». |
| V-I1 à I10 | Corriger. Reprendre les textes justes de revue-tour3-voxnode118.md tels quels. |

## Mots

| Remarques | Décision |
|---|---|
| V-W1, O10 | Corriger. « Agents manquants (1 min sur 10) » et « Libres sans client (9 min sur 10) » partout : bloc 2, fenêtre, semaine type. Sur deux lignes : « Agents manquants » puis « 1 min sur 10 ». |
| V-W2, M4, D13 | Corriger. Un seul libellé par cause, le même partout (bloc 2, bloc 3, Jour par jour) : « Agent libre, client resté en file » (en-tête sur deux lignes, « Agent libre » puis « resté en file »), avec une infobulle par plateforme (chez nous : surtout des agents sonnés qui n'ont pas décroché). « Libres seulement sur l'autre plateforme » s'écrit pareil partout. |
| O3, A22 | Corriger. L'en-tête « En % » devient « % des mis en file » (deux lignes). « Jamais servis » s'accompagne de l'infobulle V-I7. |
| O13, D13 | Corriger. Les pertes avant la file ont un seul nom, « Avant la file ». Dans le détail : « dont pendant l'accueil » et « dont pendant l'attente imposée ». |
| D13 (totaux) | Corriger. « Total » partout (fenêtres comprises) ; « Tout le centre » et « Toutes les équipes » ne servent plus de nom de colonne ou de ligne Total. |
| D13 (abréviations), O14 | Corriger. Pas d'abréviation : « Refusées pour 100 décrochés », « pertes mesurées 23 j sur 24 », « sur 23 jours ». « Attente imposée faite » devient « Attente imposée ». |
| O12 | Corriger. Les exemples Voxnode d'un jour sans liste disent « Liste de Voxnode non relevée ce jour-là », jamais « aucun ». |
| M1 | Corriger. Une seule apostrophe, la droite (vérifiée par ui:check). |
| M3, D21 | Corriger. Sous-titre d'Appels mis en file : « aux heures d'ouverture » (avec « vs … » s'il y a une comparaison). Demi-heure par demi-heure reçoit le même gabarit de sous-titre que Jour par jour. |
| D23 | Rejeter. Les sous-lignes en minuscule sont les « dont » du Dashboard, la convention reprise. Elles s'écrivent « dont agent sonné, pas décroché » pour être lues comme telles. |

## Forme

| Remarques | Décision |
|---|---|
| D2, D3 | Corriger. Une seule règle de largeur : **toutes les cartes de la page en pleine largeur**. Les tableaux `.even` remplissent la carte avec des colonnes égales (lw fixe, le reste réparti). Le bloc 1 garde la même largeur dans toutes les périodes. La grille d'une seule colonne (semaine en cours) a des colonnes de jour à largeur maximale et une carte ajustée, avec une exception écrite. Les liens et contrôles d'un bloc s'alignent sur le bord droit de sa carte. |
| D4 | Corriger. Les tableaux des fenêtres vont dans un conteneur arrondi `overflow: hidden` avec une bordure `--line`, et les coins sont vérifiés en pleine résolution. |
| D5 | Corriger. Un seul rendu des cases colorées : celui du bloc 2 (case pleine avec 1 px de fond entre les rangées), aussi dans la grille. Ou l'inverse, mais un seul. |
| D6, O6 | Corriger en partie. Une légende par mesure colorée (Perdus, Agents manquants), pour que deux teintes de deux mesures ne se lisent pas comme comparables. Rejeté : colorer le taux plutôt que le nombre. Le nombre de clients perdus est le dommage réel, et un taux sur une petite demi-heure est très bruité. Rejeté aussi : changer la teinte de la rampe. Ce sont les teintes d'accent choisies avec le propriétaire (mosaïque du Dashboard) ; l'accent pur ne sert qu'aux liens et à la sélection, la rampe à des fonds. |
| D7 | Corriger. Retirer `border-right: 12px` sur `.ui-heat` ; les filets vont jusqu'au bord. |
| D8, D9 | Attente propriétaire (conventions §8 points 26 à 28 : couleur de « — » et des zéros). En attendant, la règle du Dashboard. D9 : le Total des attentes n'a pas de valeur dans l'API (médiane non additive), la case reste « — ». |
| D10 | Corriger. Ligne de comparaison toujours réservée : « — » gris quand il n'y a pas de comparaison (écart masqué sous 10 s, valeur sans J-7). Toutes les rangées d'un tableau ont la même hauteur. |
| D11 | Corriger. Survol seulement sur les lignes cliquables (`.r-link`), d'un gris distinct de la rangée Total. Aucune ligne teintée après la fermeture d'une fenêtre (règle « pas de ligne sélectionnée par réflexe »). |
| D12 | Corriger. Le style de la rangée Total (fond et gras) est le même dans tous les tableaux, fenêtres comprises. La colonne clé en gras, selon la règle du Dashboard, est limitée à une seule colonne par tableau. |
| D14 | Corriger. Largeur des fenêtres ajustée au contenu (maximum actuel). Une seule colonne quand les deux colonnes ne s'équilibrent pas (Détail des appels). |
| D15 | Corriger. Les libellés de lignes des fenêtres tiennent sur une ligne (colonne des libellés plus large). |
| D16 | Corriger. Le paragraphe du bas de Détail des appels va dans les infobulles des lignes concernées. |
| D17 | Corriger. `tnum` seulement sur les cellules de chiffres, pas sur toute la page. Vérifier titres et dates. |
| D18 | Corriger. Ombre de la colonne figée seulement quand le tableau a défilé. Pas de filet de groupe sous la case figée. |
| D19 | Corriger. Rampe sombre : écarts de luminosité réguliers. Le niveau 1 doit se distinguer du fond (contraste de la case contre le fond ≥ 1,3), et chaque niveau du précédent. |
| D20 | Corriger. Même gabarit titre et sous-titre pour tous les blocs sur téléphone. |
| D22 | Corriger. Part arrondie à 0 alors que la valeur est > 0 : « < 0,1 % ». |
| D24 | Corriger. Fenêtre Sonneries : tri par refusées + complètes, visible (en-tête « Total » trié), et même cadre que les autres tableaux. |
| D25 | Corriger. En-têtes de fenêtres de même hauteur, avec ou sans sous-titre (ligne réservée). |
| D26, O20 | Corriger. Sur téléphone, la colonne Total des fenêtres reste visible : tableaux empilés, libellés qui passent à la ligne. La recherche coupée vient de l'en-tête du site : à noter pour l'harmonisation. |
| M2 | Corriger. Bloc 2 : toutes les colonnes de chiffres de même largeur. |
| M5 | Corriger. On ne coupe un en-tête que s'il ne tient pas sur une ligne. Dans une rangée, la hauteur est celle de l'en-tête le plus haut, et les autres sont alignés en bas. |
| O4 | Corriger. Infobulle V-I1 sur « Distribué aussitôt » (ligne et cellule Perdus). |
| O7 | Rejeté : l'écart est réel. V-rép.2 : J-7 mesuré, ringsDays = 1. |
| O8 | Rejeter. Manque et libres dans la même case de la semaine type mélangeraient deux mesures dans une case colorée. Le menu de mesure existe et la fenêtre de la case donne les deux. |
| O9 | Rejeter pour cette page. Joignables par équipe et par plateforme n'existe pas dans l'API ; ce sera une demande à voxnode118 si le propriétaire la valide. Le sélecteur d'équipe reçoit l'infobulle « filtre seulement le groupe Équipes ». |
| O11 | Corriger. 4 semaines : écarts au bloc 1 contre les 4 semaines précédentes (`previous`, l'API le renvoie pour weeks), « — » pour les mesures non couvertes des deux côtés. |
| O15 | Corriger (= D10). |
| O16 | Corriger. « Sans équipe » : décrochés par heure calculés comme les autres lignes, « — » seulement si les heures valent 0. |
| O17 | Corriger. « Hors heures d'ouverture » : une valeur par plateforme si le total en a une, sinon la ligne n'apparaît pas. |
| O18 | Corriger. « J-7 : 100 » plutôt que « Jeu 19 : 100 ». |
| O19 | Rejeter. Les agents s'appellent par leur identifiant dans tout le site, et l'API n'a pas de noms. |
