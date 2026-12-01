Verdict sur les corrections du tour 3 : 11 des 14 sont justes. 3 ne le sont qu'à moitié (A2, A7, A26) et laissent 3 défauts importants. Aucun défaut bloquant.

**Recoupements faits (aucun écart avec l'API)**
- **Bloc 1, 26/11 contre 19/11** :
  - Total : 3 386 + 1 927 = 5 313 ; 5 313 / 4 249 = +25,0 %.
  - Notre serveur : 107 / 2 607 = 4,10 → 4,1 % ; J-7 : 65 / 2 449 = 2,65 → 2,7 % ; écart affiché +1,4 pt, calculé sur les valeurs arrondies (A13 juste).
  - Total : 222 / 4 049 = 5,5 % contre 4,0 % → +1,5 pt. Voxnode : 8,0 % contre 7,9 % → +0,1 pt.
  - Voxnode 9 sur 10 : 151 s affiché « 2 min 30 », écart −10 s calculé sur 150 contre 160. Médiane 79 contre 81, toutes deux arrondies à 80 : pas d'écart (A18 juste).
- **Semaine par semaine** : S48 632 / 15 203 = 4,2 %, S47 449 / 13 569 = 3,3 %, écart +0,9 pt. Agent libre S45 = 1 343, S46 = 696 (somme des parties connues, A7 juste pour la valeur).
- **Bloc 3, 4 semaines** :
  - Notre serveur : 36 577 + 812 + 3 003 + 2 836 + 2 365 + 201 + 4 = 45 798.
  - Voxnode : 7 393 + 3 397 + 2 312 + 2 093 + 4 245 + 51 = 19 491.
  - Part « non distribué » de Voxnode : 4 245 / 9 906 = 42,9 % (A26 juste sur cette ligne). Infobulle du % réservée à Voxnode (A9 juste).
- **Équipes, 4 semaines (A16, A17 justes)** :
  - Heures, depuis agentSec : 18 944 629 s → 5 262 h 24 ; 10 527 758 s → 2 924 h 23 ; Total 8 338,37 h → 8 338 h 22.
  - En appel : 46,59 % → 46,6 %. Décrochés par heure : 72 947 / 8 338,37 = 8,7.
  - Sonneries : complètes 2 889 / 44 014 = 6,6 ; refusées 3 324 / 44 014 = 7,6.
- **Équipes, 26/11** : Madagascar 827 806 s → 229 h 57 ; Total 379 h 46. Lamia en appel : talkPct 57,6, égal à talkSec / pointedSec = 57,606. Maroc déjeuner, 0 contre 0 : « — » (A14 juste).
- **Fenêtre de la case Lundi 09:30, 4 semaines** :
  - Lamia refusées 20,7 → « 21 », sans nouvelle division (A3 juste).
  - Manque au pire moment 3,7 (maxAvg), égal à la grille, et record 6 en second (A11 juste).
  - Mis en file 129 = 123 décrochés mesurés + 6 perdus.
- **Détail des appels, 26/11** : 584 / 1 337 = 43,7 %, sur la base de la ligne affichée (A19 juste). Voxnode : 584 + 11 + 319 + 349 + 64 + 10 non mesurés = 1 337.
- **A20** : la couleur suit la valeur affichée. Dans la grille 4 semaines, toute case « 0 » est sans fond.

**Remarques**

A1 | importante | aucune capture de cette mesure ; calcul sur l'API (case Lundi 09:30, 4 semaines) | A2 a créé deux valeurs pour la même mesure « Agent libre, client resté en file, par jour ». La grille (Voxnode) affiche 10,7 × 3 / 1 = **32** : la valeur est ramenée au seul jour où la liste est lue (Service.vue l.471). La fenêtre de la même case affiche **11** (moyenne sur les 3 jours), avec une part de 9,6 %. Rien dans la grille ne dit « sur 1 jour » : la colonne n'a « sur N jours » que pour les mesures d'agents (l.511). | Une seule définition dans la grille et la fenêtre. Soit la fenêtre montre aussi la valeur des jours mesurés, soit la grille garde la moyenne simple. Dans les deux cas, indiquer « sur N j (liste lue) » dans l'infobulle de la case.

A2 | importante | `service-period-weeks-1440-clair-card3__r0c1` ; aussi `…weeks…-dlg-cell__r2c1` | A26 n'est corrigé qu'à moitié. Pour Voxnode, le sous-total « Agent libre, client resté en file » (4 245) est égal à sa seule partie « dont agent libre, non distribué » (4 245), mais la ligne affiche **21,8 %** (sur 19 491 mis en file) et la sous-ligne **42,9 %** (sur 9 906). Même nombre, deux parts, l'une au-dessus de l'autre. La colonne pousse encore à lire 22 %. Même défaut dans la fenêtre de la case : 11 appels, 9,6 % contre 36,1 %. | Pour Voxnode, calculer la part du sous-total sur la même base (listQueued) avec la même infobulle « sur N j ». Ou ne pas afficher de part au sous-total quand une partie est mesurée sur moins de jours que la période.

A3 | importante | Semaine par semaine S45 et S46, notre serveur (`…weeks…-card1__r0c1`) ; Jour par jour 16 et 17/11 | L'infobulle promise par A7 (« agent libre, non distribué : non mesuré cette semaine / ce jour-là ») ne peut jamais s'afficher. `freeCell` (l.421) teste `x?.freePartial`, mais `pfFacts` (l.202-212) ne renvoie pas `freePartial`. Le champ n'existe que dans `slotFacts` (bloc 2) et `b3Model`. Les valeurs 1 343 et 696, ou 81 et 90 jours, s'affichent donc comme complètes alors que `not_distributed` est null. | Ajouter `freePartial: !!qcFree(qc)?.partial` dans `pfFacts`.

A4 | mineure | Semaine par semaine S47, notre serveur | A8 n'est corrigé que pour Voxnode (l.443). Chez nous, `not_distributed` de S47 couvre aussi 4 jours sur 6 (listDays 4), sans aucune mention. L'effet est nul en pratique (0 appel). | Même infobulle pour les deux plateformes, ou l'écrire dans revues.md comme un choix.

A5 | mineure | `…date-2026-11-26-…-dlg-calls__r0c0`, `__r1c0` | A18 n'est pas appliqué partout. Voxnode « Décrochés selon l'attente totale » s'affiche à la seconde (médiane 3 min 57, moyenne 3 min 27). Cette attente comprend leur attente en file, connue à 10 s près (`waitPf`, l.795-796). | Utiliser `waitPfV` pour answerWait chez Voxnode.

A6 | mineure | `…weeks…-dlg-cell__r2c1` | Dans la fenêtre d'une case en mode moyenne, la part de « non distribué » de Voxnode est calculée sur la valeur brute (10,7 × 3 / 89 = 36,1 %). Les autres parts sont calculées sur les valeurs affichées et arrondies (commentaire l.585). | Prendre `Math.round(n.calls)` comme pour les autres parts.

A7 | mineure | `…weeks…-dlg-cell__r2c1` | Le tableau « Par équipe, par jour » mélange deux précisions : sonneries en entier (20,7 → « 21 », `avgV`), agents à une décimale (1,1). | Une décimale pour les sonneries par jour (`n01`).

A8 | mineure | grille mesure « Manque au pire moment » contre fenêtre (code) | Même valeur, deux formats : la grille utilise `avg1` (toujours une décimale en 4 semaines, donc « 4,0 »), la fenêtre utilise `n01` (« 4 »). | Le même format des deux côtés.

Les autres corrections vérifiées (A9, A13, A14, A16, A17, A18 au bloc 1, au bloc 2, dans la grille et dans le détail de la case, A19, A20) sont justes.

Digne d'une app pro utilisée toute la journée : non, pas encore, parce que la même mesure « Agent libre, client resté en file » montre encore deux valeurs ou deux parts selon l'endroit (A1, A2), et qu'une infobulle de couverture promise n'apparaît pas (A3).

Les réponses de l'API qui m'ont servi sont dans `/private/tmp/claude-501/-Users-vmb-sites-118dash/47a5c766-58f1-4737-bba5-6d9948bed00c/scratchpad/an4/` : 26/11, 19/11, 12/11, W47, W48 et 4 semaines jusqu'à W48.