O1 | importante | service-period-week-1440-clair-full (bloc « Le service ») | Le sous-titre dit « vs semaine du 23 novembre », mais la semaine en cours ne contient que lun. 30. Les écarts sont identiques à ceux de la vue Jour (Appels −12,2 %, Décrochés −13,5 %, % des mis en file +1,5 pt) : la comparaison porte donc sur le seul lundi 23. Un responsable lit « semaine contre semaine » et croit à une semaine à −12 %. | Dire les jours réellement comparés : « vs lundi 23 novembre » ou « vs les mêmes jours de la semaine du 23 novembre (1 jour) ». Même règle pour « Équipes ».

O2 | importante | service-period-weeks-1440-clair-full (blocs « Le service » et « Équipes ») | Le même total de Décrochés, 72 947, porte « +20,0 % » au bloc 1 et « — » au Total d'Équipes. « Décrochés par heure d'agent » vaut aussi « — » sur toutes les lignes, alors que les heures ont un écart (−0,9 %). Si on recoupe, le rendement aurait progressé d'environ +21 %, mais la page ne le montre pas. | Mettre l'écart au Total d'Équipes (même source que le bloc 1). Si les décrochés par équipe n'existent pas sur la période précédente, le dire en infobulle (« décrochés par équipe : non mesurés avant le … »).

O3 | importante | service-period-weeks-1440-clair-card0 (Total, « % des mis en file ») | Le Total vaut 5,3 % = (1 784 + 1 644) / (45 798 + 19 491). Il réunit les 23 jours de notre serveur et les 18 jours de Voxnode. Le plan (§6, bloc 1) demande « sur les jours couverts par les deux plateformes ». Les 5 jours du 3 au 7/11, où seul notre serveur est mesuré, entrent dans le total, et rien ne le signale. | Calculer le Total sur les 18 jours communs et l'écrire en infobulle (« sur 18 jours »), comme la Semaine type le fait déjà.

O4 | importante | service-1440-clair-dlg-ex vs service-1440-clair-card2 | Le 30/11, la fenêtre des exemples Voxnode dit « Aucun appel laissé en file avec des agents libres le lundi 30 novembre ». Or le bloc « Appels mis en file » donne pour Voxnode « Agents non mesurés » 384 (31,3 %), et la fenêtre de 14:00 en donne 23 sur 66. La liste est donc partielle ou absente, et « aucun » est faux. C'est le cas exclu par la décision O12 du tour 3, à l'heure près. | Dès que Voxnode a des « Agents non mesurés » > 0 ce jour-là, écrire « Liste de Voxnode non relevée pour N appels mis en file » au lieu de « Aucun ». Même chose dans le sous-titre de la fenêtre.

O5 | importante | service-1440-clair-card1 (en-tête « Tous les appels › Avant la file ») | Au bloc 2, « Avant la file » est rangé sous « Tous les appels ». On le lit comme « appels passés avant la file », alors que ce sont des **perdus** : la somme des demi-heures fait 731, ce qui est « Autres perdus › Avant la file » au bloc 1. La même colonne change de sens selon le bloc. | Écrire « Perdus avant la file », ou ranger la colonne dans un groupe « Perdus ».

O6 | importante | service-1440-clair-card1 + card2 | Plus de la moitié des « Perdus » de notre serveur, la colonne colorée qui dit « quand ça a coincé », sont des clients qui ont raccroché pendant que le premier agent sonnait : 88 sur 166 aujourd'hui et 1 142 sur 1 784 sur 4 semaines (« Distribué aussitôt › Perdus »), contre 10 sur 111 chez Voxnode. Exemple : à 16:00, la case est foncée (14 perdus), alors qu'il y a 0 agent manquant et 0 « Pas assez d'agents libres ». Aucune colonne de la rangée n'explique ces pertes, et la comparaison 6,1 % / 9,0 % entre plateformes en dépend. Pour un planning, c'est un faux signal. | Dans l'infobulle de « Perdus » (bloc 2) et de « % des mis en file » (bloc 1), donner « dont N pendant la première sonnerie ». Garder la couleur sur le nombre (D6 rejeté), mais rendre la raison lisible.

O7 | importante | service-1440-clair-dlg-slot (lien en haut à droite) | La fenêtre de 14:00–14:30 propose « Les appels perdus de la journée › ». En venant d'une demi-heure, je veux les 8 perdus de ce créneau. Le plan prévoit « Les N appels perdus › ». | Lien filtré sur la demi-heure : « Les 8 appels perdus › ».

O8 | mineure | service-1440-clair-dlg-slot (Agents) | Il manque « téléphone en pause (9 min sur 10) » et « pointés sans téléphone » (plan §6, partie 3). « Durée moyenne en appel » vaut « — » par plateforme et seulement 3 min 38 au Total. | Ajouter les deux lignes, ou les marquer « non livré » dans plan.md. Donner la durée par plateforme si l'API l'a.

O9 | mineure | service-1440-clair-dlg-slot (Agents) | « Minutes en manque » : notre serveur 12, Voxnode 6, Total 8. « Manque au pire moment » : 4, 4, Total 7. Un Total inférieur à une de ses parties surprend sans explication (c'est le solde du centre entier, minute par minute). | Infobulle sur l'en-tête Total des lignes de manque : « tout le centre : libres d'une plateforme comptés contre les clients de l'autre ».

O10 | mineure | service-1440-clair-card0 / service-date-2026-11-26 card0 | « Médiane », écart : notre serveur affiche « 0 s », Voxnode « — » (écart masqué sous 10 s). La même situation, pas de changement, s'affiche de deux façons. L'argument est nouveau par rapport à D10. | Voxnode : « 0 s » quand l'écart arrondi à 10 s vaut 0. « — » seulement s'il n'y a pas de J-7.

O11 | mineure | service-1440-clair-card2 | Notre serveur a 142 « Agents non mesurés » aujourd'hui (5,2 %), mais aucune colonne du bloc 2 ne dit à quelles demi-heures. Pour savoir si une demi-heure foncée est concernée, il faut ouvrir chaque fenêtre. | Infobulle de la cellule « Pas assez d'agents libres » ou de l'heure : « N appels non mesurés ».

O12 | mineure | service-date-2026-11-26-1440-clair-dlg-ex | « 08:30 – 09:00 · 14 appels, dont 1 perdus » et « 09:30 – 10:00 · 3 appels, dont 0 perdus » : faute d'accord. L'en-tête « Agents libres et sans appel » est coupé sur 5 lignes. | « dont 1 perdu » ; « dont aucun perdu » ou ne rien écrire. En-tête sur 2 lignes au plus.

O13 | mineure | service-period-weeks-1440-clair-card4 | La somme des heures des équipes fait 5 262 h 24 + 2 924 h 23 + 151 h 17 + 0 h 19 = 8 338 h 23, alors que le Total affiché vaut 8 338 h 22. | Calculer le Total depuis les mêmes valeurs arrondies, ou arrondir chaque ligne à partir de secondes cumulées.

O14 | mineure | service-period-week-1440-clair-full (grille « Demi-heure par demi-heure ») | La grille de la vue Semaine n'a pas de sous-titre, contrairement à la Semaine type (« sur 18 jours · … ») et aux autres blocs (décision M3/D21). | Même gabarit : « aux heures d'ouverture » ou « sur N jours ».

**Ce que j'ai recoupé et trouvé juste.**
- Bloc 1 du 30/11 : toutes les sommes de plateformes (5 069, 3 697, 277, 229, 1 042, 39) et les taux 6,1 %, 9,0 %, 7,0 % tombent juste.
- Bloc 2 du 30/11 : Appels 3 464, Avant la file 731, Mis en file 2 722, Perdus 166, Agent libre 135, Autre plateforme 313, Pas assez 361 recoupent les blocs 1 et 3.
- Bloc 3 : la somme des catégories égale « Mis en file » sur les deux plateformes, le 30/11, le 26/11 et sur 4 semaines.
- Semaine par semaine : la somme des semaines égale le bloc 1 (58 620, 44 014, 1 784, 1 485, 12 641, 3 007).
- Fenêtre de 14:00 : elle recoupe la rangée 14:00.
- Équipes : la somme des décrochés et les taux par heure tombent juste.

**Temps de réponse aux questions.**
- Q1 : environ 5 s (bloc 1, « % des mis en file »).
- Q2 : environ 5 s (couleur des Perdus), mais trompeur côté serveur (O6).
- Q3 : de 20 à 30 s, avec changement de plateforme et ouverture de la fenêtre.
- Q4 : environ 20 s (menu de mesure et plateforme, puis fenêtre d'une case pour voir « En poste »).

Après le message du coordinateur, j'ai relu les tuiles r0c0 régénérées (card0, card1, full), sans incidence sur les remarques. Je n'ai rien modifié dans le projet.

Verdict : digne d'une app pro utilisée toute la journée : non, pas encore. Les chiffres se recoupent, mais quatre affichages induisent une mauvaise lecture pour décider : la semaine partielle présentée comme une semaine entière (O1), un Total sur des bases différentes (O3), « Aucun » alors que la liste manque (O4), et « Avant la file » qui change de sens d'un bloc à l'autre (O5). S'y ajoutent des pertes colorées que le manque d'agents n'explique pas (O6).