Je n'ai rien modifié. Toutes les captures citées sont dans `/private/tmp/claude-501/-Users-vmb-sites-118dash/47a5c766-58f1-4737-bba5-6d9948bed00c/scratchpad/zoom2/` et mes découpes dans `.../scratchpad/rev3op/`.

## Les quatre questions

| Question | Où et en combien de temps | Ce qui manque pour décider |
|---|---|---|
| 1. Le service a-t-il été bon ? | Bloc 1, environ 5 s. Le contraste Voxnode (2 min 51 au 9 sur 10) contre notre serveur (31 s) saute aux yeux. | « En % » sans dire de quoi. Aucune comparaison en vue 4 semaines. Rien n'indique si les chiffres d'aujourd'hui sont complets. |
| 2. Quand ça a coincé ? | Bloc 2, environ 5 s grâce à la couleur. | La couleur suit le nombre de perdus, pas le taux, ce qui trompe (point 6). |
| 3. Pourquoi ? | Bloc 3 et fenêtre de la demi-heure, 30 s ou plus. | La moitié ou plus des perdus de notre serveur tombent dans « Distribué aussitôt », sans explication (point 4). |
| 4. Combien d'agents prévoir ? | Semaine type, 1 min ou plus, en changeant de mesure. | Manque et surplus sont dans deux mesures séparées. Pas de « en poste » par plateforme (points 8 et 9). |

Les totaux se recoupent sur toute la page : bloc 2 avec bloc 1 et bloc 3, bloc 3 avec bloc 1, Équipes avec bloc 1, détail des appels avec bloc 1. Seules deux incohérences restent : les points 1 et 5.

## Bloquantes

1. **Aujourd'hui, les données s'arrêtent à 17:30 sans le dire** (`today-1440-clair-full`, bloc 2).
   - À 17:30 : 1 appel mais 3 mis en file. De 18:00 à 19:30, tout est à 0 alors que 32 agents sont « en poste ». Le 26 novembre (`day-…-full`), il y a 80 à 135 appels par demi-heure à ces heures-là.
   - L'en-tête dit « Actualisé à l'instant ». Le bloc 1 ne porte pas « jusqu'à 18:30 », pourtant prévu au plan. Aucune ligne n'a la pastille « en cours », alors que la vue Semaine marque « Lun 30 en cours ».
   - Soit les appels n'arrivent plus et la page doit le dire, soit les demi-heures à venir s'affichent avec des 0 et une présence inventée. Dans les deux cas, le −12,2 % J-7 du bloc 1 n'est pas fiable.
   - Proposition : ne pas afficher les demi-heures pas encore commencées, couper le bloc 1 et l'écart à la dernière demi-heure terminée et l'écrire dans le sous-titre, et afficher l'heure du dernier appel reçu, pas l'heure de rafraîchissement. À faire vérifier par voxnode118.

2. **La fenêtre d'une case de la grille s'affiche cassée** (`weeks-1440-clair-dlg-cell`). Le contenu est coupé après « Manque le plus fort » et la grille de la page apparaît dans la fenêtre. Il faut vérifier si c'est la capture ou la fenêtre (hauteur, défilement, fond). Si c'est la fenêtre, la réponse à Q4 est inutilisable.

## Importantes

3. **« En % » ne dit pas de quoi** (bloc 1, vue Jour et Semaine). On lit 7,0 % des appels, alors que c'est 277 / 3 949 mis en file (277 / 5 069 donnerait 5,5 %). Proposition : en-tête « % des mis en file », comme prévu au plan.

4. **Q3 : la plus grosse cause de pertes n'est pas expliquée** (`weeks-…-full`, bloc 3, et `today-…-dlg-calls`).
   - Sur 4 semaines, notre serveur a 1 142 perdus sur 1 784 (64 %) en « Distribué aussitôt ». Aujourd'hui, 88 sur 166.
   - Dans le détail des appels, les perdus « en attendant un agent » se regroupent en deux paquets : moins de 5 s (52), puis 2 à 4 min (80), presque rien entre les deux.
   - Le paquet à 2–4 min ressemble à une limite d'attente du serveur, pas à des clients qui abandonnent. Celui à moins de 5 s ressemble à un client qui raccroche pendant la sonnerie de l'agent.
   - La page ne permet pas de conclure. Proposition : faire expliquer ces deux paquets par voxnode118 et découper « Distribué aussitôt » en « perdu pendant la sonnerie » et « reste ».

5. **« Agent libre, client resté en file » ne se recoupe pas entre deux blocs** (`weeks-…-full`).
   - Semaine par semaine : S45 « — », S46 « — », S47 446, S48 522, soit 968.
   - Bloc 3 « sur 23 jours » : 3 007. Il reste 2 039 appels sur des semaines affichées « — ».
   - Il faut soit afficher les valeurs de S45 et S46, soit retirer ces jours du bloc 3.

6. **La couleur du bloc 2 suit le nombre de perdus, pas le taux** (`today-…-full`). 17:00 (17 perdus sur 86 mis en file, soit 20 %) a la même couleur que 11:30 (14 sur 236, soit 6 %). La question « quand ça a coincé ? » est donc mal servie. Autre souci : la même légende sert à deux mesures différentes, les perdus et les agents manquants, et le plan prévoyait « pas de fond » ici. Proposition : colorer « Attente 9 sur 10 » ou le taux de perte, et garder une légende par mesure.

7. **Les taux de sonneries refusées ont des écarts faux** (Équipes, `today-…-full`).
   - Refusées total 4,9 (+4,9), Lamia 19,8 (+19,8) : le J-7 vaut donc 0.
   - Le 26 novembre, tout est à 0,0, mais sur 4 semaines Lamia est à 28,0.
   - Le tableau par agent (`rings-1440-clair`) montre 3 132 refus, dont 1 797 pour prepose982 et 3 131 pour 4 agents seulement. Ça ressemble à un réglage de poste, pas au comportement d'une équipe.
   - Le plan dit « écart seulement sur jours couverts des deux côtés ». Si le J-7 n'était pas mesuré, l'écart doit être « — ». À confirmer par voxnode118 : depuis quand c'est mesuré, et ces 4 postes.

8. **Q4 : on ne voit pas manque et surplus ensemble** (Semaine type). Il faut changer de mesure dans le menu pour passer d'« Agents manquants » à « Libres sans client ». Pour décider d'ajouter ou de retirer des agents sur un créneau, il faut les deux sur la même case. Proposition : une mesure par défaut signée (+ manque / − libres), envisagée au plan, ou les deux chiffres dans la case.

9. **Q4 : la présence n'est pas par plateforme** (bloc 2 et fenêtre de la demi-heure, « Par équipe »).
   - Dans le bloc 2, « Agents manquants » vaut pour notre serveur alors que « En poste » vaut pour tout le centre.
   - Rien ne dit quelle équipe est sur quelle plateforme. Le 26 novembre à 14:30, Voxnode avait 6,4 agents libres pendant que notre serveur en manquait 7 (55 appels « libres seulement sur l'autre plateforme »).
   - Pour décider de déplacer une équipe, il faut joignables ou en poste par équipe et par plateforme dans le détail.
   - Le sélecteur d'équipe, posé à côté du sélecteur de plateforme, laisse croire qu'il filtre aussi les perdus.

10. **Le tableau Agents de la fenêtre mélange moyennes et « 9 min sur 10 » sans le dire** (`day-…-dlg-slot`, `weeks-…-dlg-cell`).
    - « Agents manquants 2 » apparaît alors que joignables (16,1) dépasse clients à servir (14,1). Ce n'est lisible que si l'on sait que c'est un 9 min sur 10.
    - Tout le centre « Agents manquants 7 » alors que notre serveur 7 et Voxnode 2 : le lecteur additionne et trouve 9.
    - « Libres » est à « — » pour tout le centre, alors que joignables et en appel ont une valeur.
    - Proposition : libellé complet « Agents manquants, 9 min sur 10 », comme prévu au plan, et une valeur centre pour « Libres ».

11. **Vue 4 semaines sans aucune comparaison au bloc 1** (`weeks-…-full`). Aucun écart, même sur Appels et Décrochés, qui existent depuis longtemps. Le tableau Équipes, lui, montre des écarts sur les heures et les parts. Proposition : comparer à la période de 4 semaines précédente sur les mesures couvertes, « — » pour les autres.

12. **Voxnode : « Aucun appel laissé en file avec des agents libres » alors qu'on ne sait pas** (`today-…-dlg-ex`). Le bloc 3 du jour montre 384 appels Voxnode (31,3 %) en « Agents non mesurés », dont 65 perdus. Écrire « aucun » est faux. Proposition : « Non mesuré pour N appels » et la raison de cette part de non-mesuré, qui n'est que de 0 % le 26 novembre.

13. **Trois noms pour le même moment de perte.** Bloc 1 « Avant la file », fenêtre de la demi-heure « pendant le message d'accueil » et « pendant l'attente imposée », détail des appels « Pendant l'attente imposée ». Il faut un seul nom, avec la décomposition dans le détail.

## Mineures

14. « pertes : 23 j sur 24 » sous le nom de la plateforme (bloc 1, 4 semaines) et « lues 23 jours » (fenêtre des sonneries) : le sens n'est pas compris sans explication. Proposition : « pertes mesurées 23 j sur 24 », « sur 23 jours ».
15. Écart absent sans « — » à la place : Voxnode médiane aujourd'hui, Voxnode 9 sur 10 et médiane le 26 novembre. Une cellule vide fait croire à un oubli.
16. « Sans équipe » : 7 décrochés en 0 h 18, mais « — » en décrochés par heure.
17. « Hors heures d'ouverture » dans le détail des appels : « — » par plateforme mais 1 au total.
18. Fenêtre de la demi-heure : les tableaux n'ont pas la même largeur (Agents étroit, Appels mis en file large). « Jeu 19 : 100 » serait plus clair en « J-7 : 100 ».
19. Fenêtre des sonneries : agents en codes (dedi021, prepose982) sans nom. C'est difficile à exploiter pour recadrer quelqu'un.
20. Téléphone (`today-390-clair-full`) : la légende passe sur deux lignes et l'en-tête du bloc 3 est coupé à droite (« Notre… »).

## Verdict

Je ne l'utiliserais pas toute la journée pour l'instant.

Pour un bilan, elle est solide : les totaux se recoupent, et le bloc 3 et la fenêtre de la demi-heure donnent enfin le « pourquoi » côté plateformes.

Pour le direct, elle ne l'est pas. Le jour en cours affiche des zéros et 32 agents présents après 17:30 sous « Actualisé à l'instant » : la page me trompe exactement au moment où je décide. À cela s'ajoutent le « En % » ambigu et une couleur qui confond nombre et taux.

Pour le planning, il faut encore deux manipulations et des chiffres d'agents non additionnables sans libellé. La première cause de perte de notre serveur, « Distribué aussitôt », reste sans explication.

Il faut corriger les points 1 à 4 pour que je m'en serve au quotidien, et les points 5 à 13 pour que je fasse confiance aux chiffres sans les recouper moi-même.