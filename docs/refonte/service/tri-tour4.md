# Tour 4 (étape 5) : tri

Sources :
- D = designer (revue-tour4-designer.md) ;
- N = designer neuf (revue-tour4-neuf.md) ;
- O = utilisateur (revue-tour4-operateur.md) ;
- A = analyste (revue-tour4-analyste.md) ;
- X = voxnode118 (revue-tour4-voxnode118.md).

## Décisions de structure

1. **Colonne fantôme (D1, N2, D12).** Le bloc 1 garde sa propre grille, en pleine largeur. La colonne « Agent libre, client resté en file » quitte Jour par jour et Semaine par semaine. Le bloc « Appels mis en file » donne cette cause pour la période choisie, et son évolution se lit en changeant de jour ou de semaine. On évite ainsi une colonne vide, une répétition et un décalage. La règle T10 ne vaut que pour des tableaux de colonnes identiques. Le bloc 1 et Jour/Semaine par semaine ont alors exactement les mêmes colonnes, et sont donc alignés.
2. **En-têtes sur deux lignes au plus (D2, D3, N10, D15, N8).**
   - La précision passe en sous-ligne grise (`ui-thsub`) : « Agents manquants » / « 1 min sur 10 », « Libres sans client » / « 9 min sur 10 ».
   - Bloc 2, groupe Client resté en file : « Agent sonné ou libre » pour notre serveur, « Agent libre » pour Voxnode ; puis « Libres sur l'autre » et « Pas assez d'agents ». L'infobulle donne le libellé complet du bloc 3.
   - Les en-têtes d'un ou deux mots ne passent jamais à la ligne (`nowrap`).
   - Dans la fenêtre des exemples : « Agents libres / sans appel ».
   - ui:check vérifie maintenant ces règles (lignes du libellé sans la sous-ligne).
3. **« Perdus avant la file » partout (N9, O5).** Bloc 2 compris.
4. **Groupes du bloc 2 (N10).** « Agents » devient « Manque et surplus » ; « Équipes » devient « Agents présents » (moyenne, infobulle).
5. **Semaine en cours (D5, N5, D20, O14).** La grille garde la pleine largeur et une colonne par jour ouvré de la semaine. Les jours à venir valent « — », et le sous-titre suit le même gabarit que les autres blocs. Les en-têtes « Lun 30 » (date) et « Lundi » (jour type) restent différents, parce qu'ils ne désignent pas la même chose (D20 rejeté sur ce point).
6. **Grille (D6).** Chiffres et en-têtes de jour à droite, filet `--line` entre les jours, même rendu de case que le bloc 2. Vérifié par ui:check (chiffre centré = ✗).
7. **Fenêtres.**
   - Une seule largeur par fenêtre, avec des colonnes de chiffres fixes (D7, N6).
   - Seconde ligne réservée dans toutes les rangées d'un tableau (D8). La comparaison a le même format que la page, en écart, sur toutes les rangées ; plus de « J-7 : 81 » (D18, N20).
   - « Tout le centre » à la place de « Total » quand ce n'est pas une somme, avec l'infobulle « pas la somme des colonnes » (X1, N7, O9).
   - Hiérarchie (D17, N19) : un seul retrait, celui des « dont » ; l'attente imposée dans sa propre section ; « Ni décrochés ni perdus » devient une rangée de Perdus.
8. **Jour fermé (D9).** Le lien « Détail des appels » est masqué quand il n'y a aucun appel. Aucun sous-titre de groupe n'apparaît sans ses rangées.
9. **Sans donnée (D14, N17).** Une demi-heure sans donnée vaut « — » dans toute la rangée. Aujourd'hui, les demi-heures pas encore commencées ne s'affichent pas. Même règle en vue Jour et en vue Semaine.
10. **Comparaisons.**
    - D16, N14 : une colonne sans aucune comparaison garde sa seconde ligne, vide. Une case isolée sans comparaison affiche « — ». Le Total « — » a un seul tiret.
    - O1 : semaine partielle comparée à « vs les mêmes jours de la semaine du 23 novembre (N j) », ou « vs lundi 23 novembre » s'il n'y a qu'un jour.
    - N3, O2 : écart partout où les deux côtés sont mesurés. Les plateformes sans écart en 4 semaines reçoivent une infobulle avec la raison ; le Total des décrochés d'Équipes a son écart (même source que le bloc 1).
    - O10 : écart Voxnode arrondi à 0 = « 0 s », pas « — ».
    - N12 : bloc 3, écart J-7 en points sous la Part.
11. **Sélecteur « Écart / Valeur comparée » (N11).** Il passe dans l'en-tête de page, à côté de la période, parce qu'il règle toute la page.
12. **Total du bloc 1 (O3).** Le % des mis en file du Total se calcule sur les jours mesurés des deux plateformes, avec l'infobulle « sur N jours ».
13. **Base des sonneries (N1).** En-tête « pour 100 décrochés chez nous ». Le Total vaut la somme des sonneries divisée par la somme des décrochés chez nous. À recalculer et vérifier : 5,4 attendu contre 4,9 affiché.
14. **Exemples Voxnode (O4, O12).** Si des « Agents non mesurés » existent ce jour-là chez Voxnode, afficher « Liste de Voxnode non relevée pour N appels » et jamais « aucun ». Accords : « dont 1 perdu », « aucun perdu ».
15. **Perdus pendant la première sonnerie (O6).** Infobulle « dont N pendant la première sonnerie » sur les Perdus du bloc 2 et le % du bloc 1.
16. **Fenêtre de la demi-heure (O7, O8, O11).**
    - Lien « Les N appels perdus › » filtré sur la demi-heure.
    - Si l'API a « téléphone en pause » et « pointés sans téléphone », les ajouter ; sinon, les noter non livrés dans plan.md.
    - Infobulle « N appels non mesurés » sur l'heure.
17. **Agent libre, client resté en file (A1, A2, A3, A4).**
    - Une seule définition dans la grille et dans la fenêtre : la moyenne simple sur les jours de la case, avec l'infobulle « non distribué : sur N j (liste lue) ».
    - La part du sous-total Voxnode a la même base que sa partie.
    - Ajouter `freePartial` dans `pfFacts`.
    - Infobulle de couverture pour les deux plateformes.
18. **Précisions (A5, A6, A7, A8).**
    - Attente Voxnode arrondie à 10 s partout, y compris dans Détail des appels.
    - Parts calculées sur les valeurs arrondies.
    - Une décimale pour les moyennes par jour.
    - Même format dans la grille et dans la fenêtre.
19. **Divers.**
    - D10, N13 : « — » dans Part.
    - D11 : rangée Total nommée « Total », Part du Total au style de sa rangée.
    - D19 : colonne des libellés du bloc 3 à la largeur du plus long libellé + 48 px.
    - D4, N4 : « 23 j sur 24 » en `nowrap`, sur une ligne, avec l'infobulle « pertes mesurées ».
    - D13, N22 : sur téléphone, fondu sur le bord droit tant qu'il reste du contenu à faire défiler.
    - N15 : même hauteur pour le sélecteur de période et le navigateur de date (P8 ; corriger le contrôle s'il ne l'a pas vu).
    - N18 : flèche « suivant » d'aspect désactivé quand il n'y a pas de jour suivant.
    - N21 : en sombre, rangée Total plus distincte et palier 1 de la rampe plus clair.
    - X2 : « Sans équipe » sans rapport ni part.
    - X3 : texte remplacé.

## Rejetées
- **N16** (gras sur toute la colonne clé) : c'est la règle du Dashboard, décidée dans conventions.md §8.
- **O13** (Total à 1 minute près de la somme des lignes) : le Total se calcule sur la somme des secondes, et c'est le chiffre juste (vérifié par voxnode118 et par l'analyste).
- **N23** : déjà corrigé (ui:tiles passe par Playwright).

## Rejetés rejoint Service (demande du propriétaire)
**Source.** La table disabled_calls (voxnode118 l'écrit, 118dash la lit avec RejectedCallAnalyzer). Elle contient les appels arrivés sur un de nos numéros pendant qu'il était inactif. Les numéros pointés vers Twilio sont rejetés par Twilio, qui appelle notre webhook. Ceux d'un fournisseur à destination fixe (TelOn) sont rejetés par notre serveur SIP.

**Ce qu'elle ne contient pas.**
- Les numéros qui ne sont pas à nous ou qui ont été supprimés : ces appels ne laissent aucune trace.
- Les appels hors des heures d'ouverture : ils sont dans calls (bloc 1).

**Bloc à concevoir** (étapes 1 et 2 dans plan.md). Il répond à la question « des clients nous appellent-ils sur des numéros éteints ? Lesquels, et combien ? ». On y voit les appels rejetés de la période, par numéro (avec marque, source et depuis quand le numéro est inactif), et la comparaison. Toutes les données et actions de la page /rejected-calls actuelle sont reprises (inventaire d'abord). /rejected-calls redirige vers Service.
