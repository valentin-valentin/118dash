Relecture de la page Service par un analyste : 26 constats (4 bloquants, 11 importants, 11 mineurs)

**Recoupé avec l'API, sans écart :**
- **Bloc 1, 26/11** : Total = 3 386 + 1 927 = 5 313. Décrochés + perdus + autres : 2 500 + 873 + 13 = 3 386. Taux : 107/2 607 = 4,10 %, 115/1 442 = 7,98 %, 222/4 049 = 5,48 %. Écarts contre J-7 : 5 313/4 249 = +25,0 %, 5,48 − 3,95 = +1,5 pt, 29 − 14 = +15 s. L'écart Voxnode de 151 contre 160 s est masqué (moins de 10 s), comme prévu.
- **Bloc 2** : la somme des demi-heures égale la journée (appels 3 386, avant la file 766, mis en file 2 607, perdus 107). La demi-heure 14:30 est identique dans le tableau et dans sa fenêtre.
- **Bloc 3** : les catégories font bien la somme (2 036 + 105 + 277 + 110 + 0 + 42 + 37 = 2 607 ; perdus 72 + 9 + 18 + 1 + 0 + 7 = 107).
- **Bloc 4** : 379 h 42 = 229,9 + 141,8 + 8 h. Décrochés 3 837, égal au bloc 1. En appel : 232,6/446,2 = 52,1 %. Sonneries : 160/2 500 = 6,4, et le Total de la fenêtre Sonneries vaut aussi 160 / 1.
- **4 semaines** : 99 547 = 58 620 + 40 927 ; 3 428/65 289 = 5,3 % ; heures 8 338 h 24 ; sonneries 2 889/44 014 = 6,6.

## Bloquantes

1. **Les captures « aujourd'hui » et « semaine en cours » montrent des écarts faux.**
   - Images : `today-*-full`, `week-*-full` (30/11).
   - Constaté : Total 5 069, −12,2 % (lundi 23 complet : 5 775). La base locale s'arrête à 17:30, mais la page n'affiche pas « jusqu'à ». Les lignes 18:00–19:30 montrent 0 appel avec 32 agents en poste.
   - Attendu, à coupure égale (`until=17:30`) : 5 069 / (3 631 + 1 520) = **−1,6 %**. Notre serveur 3 463/3 631 = −4,6 % (affiché −15,0 %). Voxnode 1 605/1 520 = **+5,6 %** (affiché −5,7 %). Le signe s'inverse.
   - Cause : `PilotageController::cut()` décide la coupure à l'horloge seule. Après 20:00, `until` est mis à null sans vérifier jusqu'où vont les données. Les captures ont donc été faites après la fermeture, et l'état « aujourd'hui en cours » coupé n'a jamais été capturé.
   - Correction : coupure = min(horloge, dernière donnée reçue), l'API renvoyant cette heure. Refaire les captures en cours de journée.

2. **Semaine type, mesure « Agent libre » : la valeur de notre serveur est multipliée à tort.**
   - Image : semaine type avec cette mesure. Calcul fait sur Lundi 10:00 de l'API ; il n'existe pas de capture de cette mesure.
   - Attendu (Lundi 10:00) : agent sonné 4,3 + non distribué 0 = **4,3 par jour**. Les sonneries d'Asterisk sont lues tous les jours.
   - Constaté : 4,3 × 3 / 1 = **13**.
   - Cause : la mesure `r_free` (Service.vue l.440) ramène toute la valeur aux jours où la liste de Voxnode est lue, alors que les sonneries n'en dépendent pas.
   - Correction : ne ramener aux jours de liste que `not_distributed` de Voxnode. Pour notre serveur, prendre la moyenne simple.

3. **Fenêtre d'une case de la semaine type : sonneries par équipe divisées deux fois par le nombre de jours.**
   - Image : `weeks-*-dlg-cell`, partie « Par équipe, par jour ».
   - Attendu : l'API donne déjà une moyenne par jour (Lamia, refusées = **20,7**, non entier).
   - Constaté : 20,7 / 3 = 6,9, affiché « 7 ».
   - Cause : `teamRows()` (l.680) fait `n / (c.ringsDays || 1)`.
   - Correction : ne pas diviser, ou diviser `nTotal` si l'API le fournit.

4. **Classement Voxnode du 30/11 incohérent avec la couverture annoncée.**
   - Images : `week-*`, `today-*`, bloc 3.
   - Constaté :
     - « agent libre, non distribué » = 0 chez Voxnode, avec 384 appels (31,3 %) en « Agents non mesurés » ;
     - pourtant `listDays: 1` (liste lue) et toutes les minutes sont relevées (`completeShare: 100`) ;
     - « Attente sans cause trouvée » vaut 0 sur les deux plateformes.
   - Attendu : le plan §4 compte 347 minutes d'attente sur 369 avec des agents libres chez Voxnode le 30/11. Du 18 au 28/11, « non distribué » va de 185 à 596 par jour.
   - Même signature avant le 18/11 : chez nous `not_distributed: null` et `unexplained` à 0 tous les jours. Le classement de notre serveur dépend donc de la liste de Voxnode, ce qui contredit le plan (Asterisk pour nous).
   - Conséquence : « Agent libre, client resté en file » = 0 est affiché comme un fait. La fenêtre Exemples dirait « Aucun appel laissé en file avec des agents libres » au lieu de « liste non relevée ».
   - Correction : à faire expliquer par voxnode118 avant affichage (`listDays` faux, ou liste incomplète).

## Importantes

5. **Aujourd'hui, la coupure peut inclure des appels pas encore terminés.**
   - `until` = demi-heure de (maintenant − 30 min), arrondie en dessous (`cut()`, l.76-77). À 12:31, `until` = 12:00 : la demi-heure 11:30 est comptée alors qu'elle s'est terminée il y a 1 min.
   - Or un appel prend jusqu'à 8 min avant décroché ou abandon (tranche « 5 à 8 min » de la fenêtre). Les appels arrivés vers 11:55 sont encore « ni décrochés ni perdus » aujourd'hui, mais terminés à J-7 : décrochés et perdus sont sous-comptés aujourd'hui.
   - Correction : retirer environ 10 min de plus avant d'arrondir (ou faire couper l'API sur les appels terminés).

6. **« Jamais servis », aujourd'hui contre J-7 : pas comparable.**
   - Aujourd'hui, un perdu peut encore être servi plus tard dans la journée. À J-7, l'API regarde jusqu'à la fin du jour même avec `until` (vérifié : 24 et 19 avec ou sans coupure le 26/11).
   - Le chiffre du jour mesure donc « pas encore servis », et son écart est gonflé.
   - Correction : supprimer l'écart de cette colonne aujourd'hui (infobulle « jour en cours »), ou demander à l'API de couper la recherche à la même heure.

7. **Sous-total « Agent libre » : « — » alors que les sonneries sont mesurées.**
   - Concerne notre serveur avant le 18/11, dans Semaine par semaine (S45, S46), Jour par jour, bloc 2 et bloc 3.
   - Attendu, S46 : sonneries 387 + 82 + 37 + 61 + 96 + 33 = **696**. Constaté : « — ».
   - Au bloc 3 d'un jour d'avant le 18/11, le sous-total affiche « — » alors que sa sous-ligne « agent sonné » a une valeur.
   - Cause : `qcFree()` (l.161) renvoie null dès que `not_distributed` est null.
   - Correction : sommer les parties connues et le dire en infobulle.

8. **Semaine par semaine, colonne « Agent libre, resté en file » : couverture partielle non signalée.**
   - S47 Voxnode : la partie « non distribué » ne couvre que 4 jours sur 6 (liste lue depuis le 18/11), et rien ne l'indique.
   - Correction : « sur N j » (via `listDays`) sous la valeur ou en infobulle.

9. **Bloc 3, pourcentage en infobulle sur une base fausse pour notre serveur.**
   - 4 semaines, notre serveur : infobulle 3 007 / 23 424 = 12,8 % « sur 10 j ».
   - Mais 3 007 compte les sonneries de 23 jours, et 23 424 les mis en file de 10 jours seulement. Juste : 6,6 % (3 007/45 798), comme la colonne Part.
   - Cause : l.549, l'infobulle n'est pas réservée à Voxnode.

10. **Équipes, 4 semaines : écarts affichés sans dire à quoi ils comparent.**
    - Image : `weeks-*-full`. Sous-titre « aux heures d'ouverture », sans « vs ».
    - Pourtant les écarts sont affichés : heures −0,9 %, En appel +8,0 pt contre 5 oct. – 1er nov.
    - Cause : `subVs` (l.285) retire le « vs » dès que le bloc 1 n'a aucun écart.
    - Correction : un sous-titre propre au bloc 4.

11. **Même case, deux valeurs pour « le pire moment ».**
    - La grille (mesure « Manque au pire moment ») affiche `maxAvg`, une moyenne par jour : Lundi 09:30, notre serveur = **3,7**.
    - La fenêtre de cette case affiche « Manque le plus fort » = `max`, le record = **6**.
    - Deux noms et deux définitions pour une même idée.
    - Correction : afficher dans la fenêtre la même valeur que la grille, avec le record en second.

12. **Libellé « Distribué aussitôt » pour des appels perdus.**
    - Le 26/11, notre serveur : 72 des 107 perdus en attendant un agent (67 %) sont classés « Distribué aussitôt ».
    - Ce sont des clients qui raccrochent pendant la première sonnerie. L'infobulle (l.509) ne le dit pas, et le lecteur conclut que ces appels ont été servis.
    - Correction : le dire dans l'infobulle de la ligne et de la cellule Perdus.

13. **Bloc 1 : écart en pt calculé sur les valeurs non arrondies.**
    - Notre serveur : 4,1 % contre 2,7 % s'affiche « +1,5 pt » (4,10 − 2,65), alors que les valeurs affichées donnent 1,4.
    - Visible en mode « Valeur comparée ».
    - Correction : calculer l'écart sur les valeurs arrondies à 0,1.

14. **Bloc 4 : 0 contre 0 affiché « 0,0 » ou « 0,0 pt ».**
    - Exemples : Lamia, refusées ; Maroc, déjeuner.
    - Le bloc 1 n'affiche aucun écart pour 0 contre 0 (l.277). Deux règles sur la même page.
    - Cause : `cell()` est appelée sans ce test (l.612).

15. **Fenêtre d'une case de la semaine type : capture inexploitable.**
    - `weeks-1440-clair-dlg-cell` : la page passe par-dessus la fenêtre à partir de « Manque le plus fort ».
    - Les parties suivantes ne sont pas vérifiables sur capture. À refaire.

## Mineures

16. **Part du temps pointé recalculée sur des heures arrondies.**
    - Lamia : 93,8/162,7 = 57,7 %, mais l'API `talkPct` = 57,6. Maroc : 58,8 contre 58,6.
    - Le même chiffre diffère de la source.
    - Correction : prendre `talkPct` pour une équipe seule.

17. **Heures affichées à la minute pour une source au dixième d'heure.**
    - « 229 h 54 » vient de 229,9 h : la précision réelle est de 6 min.

18. **Attentes Voxnode affichées à la seconde.**
    - « 2 min 31 » alors que la source est à 10 s près.

19. **Détail des appels : pourcentages sur une autre base que la ligne affichée.**
    - Voxnode : 584/1 327 = 44,0 %, mais la ligne de tête affiche « Décrochés 1 337 ».

20. **Grille : case colorée qui affiche « 0 ».**
    - Une moyenne < 0,5 s'affiche « 0 » mais prend le niveau 1 de couleur (`binLevel`, l.325, avec `avgV`).

21. **Jour par jour : « en cours » sur aujourd'hui même après la fermeture** (l.405, `live` ne tient pas compte de `until`).

22. **Libellés moins précis que ce qu'ils mesurent.**
    - « En % » : le plan prévoit « en % des mis en file ».
    - « Jamais servis » : le plan prévoit « dans la journée ».

23. **Glossaire en retard sur la page et le plan.**
    - « Agents manquants (1 min sur 10) » contre « 9 min sur 10 » dans le plan.
    - « Agent sonné, pas décroché… pas encore calculé » alors qu'il est livré.
    - « Avant la file » contre « pendant l'accueil » dans le plan.

24. **Le plan donne un sens faux à « Agents manquants, 9 min sur 10 ».**
    - Le 90e centile signifie « au moins une minute sur dix ».
    - Les infobulles de la page sont justes ; corriger le plan (§5 P13, §6).

25. **Fenêtre d'une demi-heure : « Décrochés mesurés » peut dépasser les décrochés de la demi-heure.**
    - 12:00 notre serveur : 141 mesurés pour 133 décrochés (rangement par entrée en file contre heure d'appel).
    - Pas d'infobulle ici, contrairement à « Mis en file ».

26. **Bloc 3 en 4 semaines : la part « non distribué » de Voxnode est calculée sur tous les jours.**
    - 21,8 % sur 18 jours, alors que la mesure n'existe que sur 10 jours ; sur ces 10 jours, elle vaut 42,9 %.
    - L'infobulle le dit, mais la colonne Part pousse à lire 22 %.

Réponses de l'API qui m'ont servi au recoupement : `/private/tmp/claude-501/-Users-vmb-sites-118dash/47a5c766-58f1-4737-bba5-6d9948bed00c/scratchpad/rev3an/*.json` (30/11 et 23/11, avec et sans `until=17:30`, et semaine W49).