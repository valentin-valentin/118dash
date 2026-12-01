# Revue de voxnode118 : page réelle, tour 3

Bilan : aucune remarque bloquante, 3 importantes, 3 mineures. Tous les recoupements sont justes (prod en lecture seule et API) : bloc 1, bloc 3 (jour et 4 semaines), fenêtre du 26/11 à 14:30, Équipes et sonneries par agent.

## Importantes
- **W1.** « Agents manquants » et « Libres sans client » ont perdu leur précision : ce sont shortHigh (au moins 1 minute sur 10) et surplusLow (9 minutes sur 10). C'est le cas dans le bloc 2 et dans la fenêtre de la demi-heure. Il faut remettre « (1 min sur 10) » et « (9 min sur 10) ».
- **W2.** Dans le bloc 2, la colonne « Agent libre » correspond chez nous, en pratique, à « agent sonné, pas décroché » : 110 sur 110 le 26/11, 3 003 sur 3 007 sur 4 semaines. Le libellé doit être juste selon la plateforme.
- **W3.** La liste des infobulles est nécessaire pour vérifier les textes (docs/refonte/service/infobulles.md).

## Mineures
- **W4.** « Refusées / 100 décrochés » à 0,0 pour une seule sonnerie refusée : il faut donner les nombres dans l'infobulle de la case.
- **W5.** Il faut une infobulle sur la ligne Sonneries de la fenêtre : « sonneries de la demi-heure ; un appel sonné pendant un manque d'agents est classé dans le manque ».
- **W6.** Les défauts de la capture today viennent de la copie locale, qui s'arrête à 17:30 et n'a pas la liste Voxnode. Ce ne sont pas des défauts de la page.

## Réponses aux questions de données (après la revue de l'utilisateur)
1. **Perdus « Distribué aussitôt » chez nous** : ce sont des appels raccrochés pendant la toute première sonnerie (RINGCANCELED, sans sonnerie manquée avant). Les deux paquets du 26/11 :
   - moins de 5 s : clients prioritaires, sans attente imposée ;
   - 2 à 4 min : c'est la durée totale de l'appel (accueil, attente imposée, quelques secondes de file). Ce n'est pas une limite du serveur : la file n'a ni délai ni taille maximale, et leavewhenempty=no.
   
   À l'écran, il faut le dire dans l'infobulle (I1).
2. **Écart J-7 des sonneries** : il est mesuré (le 23/11, ringsDays = 1). L'écart de Lamia, +19,8, est réel. Règle : pas d'écart si ringsDays vaut 0 d'un des deux côtés.
3. **« Agent libre, client resté en file » par semaine** : la page affiche à tort « — » dès qu'une des deux parties est null. Règle : le sous-total est la somme des parties mesurées, et vaut null seulement si les deux le sont. Quand une partie manque, la case porte l'infobulle « agent libre, non distribué : non mesuré cette semaine ». En S45 à S48, la somme fait 1 343 + 696 + 446 + 522 = 3 007.

## Infobulles (textes justes à reprendre tels quels)
- **I1, Distribué aussitôt** : « Notre serveur : décroché à la première sonnerie (l'attente ne dépasse cette sonnerie que d'1 s au plus) ; un perdu de cette ligne a raccroché pendant cette première sonnerie. Voxnode : attente de 10 s au plus (un agent qui sonne y est vu sans appel). »
- **I2, agent libre, non distribué** : « Notre serveur : pendant l'attente, un agent était libre sur sa page (relevé toutes les 30 s) mais retiré de la file par la pause automatique d'Asterisk après une sonnerie sans réponse. Voxnode : à au moins une lecture de leur liste, agents libres selon nous et sans appel selon Voxnode plus nombreux que les clients en file. »
- **I3, Attente sans cause trouvée** : « Aucune des causes précédentes, toutes les minutes mesurées. Les relevés des agents sont faits à la minute : un manque de quelques secondes peut leur échapper. »
- **I4, manque chez Voxnode** (infobulles.md l.63 et 78) : « Chez Voxnode, un client laissé en file alors qu'un agent est libre compte aussi parmi les clients en attente. »
- **I5, dates de mise en service** :
  - l.27 : retirer « Voxnode depuis le 9/11. » ;
  - l.100 : « Il manque une mesure pour classer l'appel : minute sans relevé complet des téléphones, liste de Voxnode ou relevé des agents non gardé ce jour-là, appel absent du journal de notre serveur. Décrochés sans attente mesurée exclus. »
- **I6** : « Sur {nTotal} décrochés ({n} par jour) · médiane … », pour une case de plusieurs dates.
- **I7, Jamais servis** : « Parmi les perdus en attendant un agent : aucun appel du même numéro décroché après lui dans la journée, sur les deux plateformes (vue coupée : avant l'heure de coupe) ; numéros masqués exclus. »
- **I8** : « {part} sur {n} j : des {listQueued} appels mis en file les jours où c'est mesurable. »
- **I9** : « {n} jours écartés (une plateforme sans appels ou sans pertes mesurées) ».
- **I10** (l.26 et 29) : « Raccrochés en attendant un agent (après l'attente imposée, s'il y en a une) ».
