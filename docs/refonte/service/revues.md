# Service : revues

## Étape 2, revue du plan, tour 1 (30/11/2026)
Relecteurs : voxnode118 ; agent utilisateur (pilote du centre d'appels) ; agent designer produit (niveau Stripe) ; agent analyste (justesse et cohérence des chiffres). Remarques classées bloquante / importante / mineure, puis décision.

Résultat : **non prêt**. Bloquantes : utilisateur 4, designer 4, analyste 3, voxnode118 3 (beaucoup en commun). Remarques regroupées par sujet, avec la décision.

| # | Sujet | Qui | Gravité | Décision |
|---|---|---|---|---|
| 1 | Écart coloré « quand il est notable » = seuil caché | U, A | bloquante | **Corrigé** : même règle que le Dashboard (déjà acceptée) : écart toujours affiché, coloré à partir de ±10 % / ±2 pt, mais **selon le sens de la qualité**, déclaré colonne par colonne (perdus, attentes : hausse = rouge) ; volumes en gris. Règle ajoutée aux conventions ; Dashboard à aligner lors de l'harmonisation. À confirmer par le propriétaire. |
| 2 | Comparaison du bloc 1 : ligne grisée ou écart sous la valeur | U, V, A (ligne) ; D (écart) | importante | **Écart sous la valeur, bascule Écart / Valeur comparée**, comme le Dashboard (cohérence obligatoire ; la bascule donne la valeur de J-7). Les parts sortent dans leurs propres colonnes. |
| 3 | Bloc 2 trop large (15-16 colonnes) | U, D | bloquante | **Corrigé** : 12 colonnes, en-tête de groupe par plateforme ; l'attente et les sonneries passent dans le détail et le bloc 3. |
| 4 | « Besoin d'agents » : objectif caché (attente nulle), biaisé (baisse quand les clients raccrochent, gonflé chez Voxnode), max contre moyenne | A, V, D, U | bloquante | **Remplacé** par des mesures brutes minute par minute, même statistique des deux côtés : **clients en ligne en même temps** (en appel + en attente) et **minutes avec un client en attente sans aucun agent libre** (le vrai manque). Plus de « besoin ». |
| 5 | Seuil de 30 s dans « minutes avec un client en attente » | U, A | bloquante | **Corrigé** : comptage en **appels** (P3 : a attendu alors qu'un agent était libre), sans seuil ; minutes seulement dans le détail. |
| 6 | Plusieurs semaines : relevés des téléphones depuis le 7/11, pertes Voxnode depuis le 9/11 | V, A, U | bloquante | **Corrigé** : chaque mesure ne compte que les dates relevées, « sur N jours » affiché ; « — » sans relevé. |
| 7 | Filtre Équipe : les téléphones et les perdus n'ont pas d'équipe ; filtre Plateforme en doublon | V, A, D, U | bloquante | **Les deux filtres sont supprimés.** Les plateformes sont en lignes / colonnes, les équipes ont leur bloc. Plus simple. |
| 8 | Voxnode : joignables et besoin trompeurs côte à côte avec notre serveur | V, U | bloquante | **Corrigé** par 4 et 5 : « sans agent libre » (manque) et « avec agent libre » (non-distribution) sont séparés ; jamais cumulés. |
| 9 | Bloc 1 ne fait pas 100 % : manquent perdus au moment inconnu, autres | A, D | bloquante | **Corrigé** : Décrochés, Perdus faute d'agent, pendant l'accueil, moment inconnu ; « autres » en colonne facultative. |
| 10 | Dénominateur de la part perdue faute d'agent | A | importante | **Retenu** : perdus faute d'agent / clients arrivés en attente d'un agent (comparable entre plateformes). Parts sur plusieurs jours = somme / somme. |
| 11 | Ligne Total : médianes de deux comportements opposés | A, V, U | importante | **Corrigé** : Total pour volumes et parts ; « — » pour les attentes. |
| 12 | Attente totale = réglage de l'attente imposée, pas le service | V, A | importante | **Déplacée** dans le détail des attentes. |
| 13 | Attente d'un agent ne compte que les décrochés ; une seule source pour tous les blocs | A | importante | **Retenu** : « avant décroché » dans l'infobulle ; P2 exact partout. |
| 14 | « p90 » incompréhensible | U | importante | **Corrigé** : en-tête « 9 clients sur 10 », infobulle « 9 clients décrochés sur 10 ont attendu moins de… ». |
| 15 | Sonnés sans réponse : relevé de la page incomplet, trois sources | A, V, D | importante | **Corrigé** : notre serveur via le journal d'Asterisk (P4), avec « sonnerie complète sans réponse » et « sonnerie refusée » ; Voxnode « — ». Ratio 106/269 retiré des définitions (périmètres différents). |
| 16 | En poste − joignables lu comme une faute du centre | A, U | importante | **Corrigé** : En poste, Joignables, Injoignables, Pointés sans téléphone (P6). |
| 17 | Déjeuners absents ; pauses par équipe | U, A | importante | **Corrigé** : « Pauses et déjeuners » dans le bloc 2 ; par équipe dans le détail de la demi-heure. |
| 18 | Preuve à envoyer à Voxnode | U, V | importante (V : bloquante pour l'action) | **Ajouté** : lien « Exemples d'appels laissés en file › » (heure, attente, agents libres selon Voxnode, identifiant d'appel). Produit par voxnode118. |
| 19 | Volume face à J-7 par demi-heure comme cause ; durée en appel | A | importante | **Ajouté** dans le détail de la demi-heure (appels de J-7, durée moyenne en appel). |
| 20 | Répartition du jour entre plateformes (les volumes par plateforme reflètent d'abord le routage) | V | importante | **Ajouté** : colonne « Part des appels » au bloc 1 (comparée en pt). La répartition par affichages reste au Dashboard. |
| 21 | Aujourd'hui : comparaison à la dernière demi-heure terminée, demi-heure en cours, heure du calcul | A, D, U | importante | **Retenu** : comparaison jusqu'à la dernière demi-heure terminée ; pastille « en cours » ; « calculé à HH:MM » en haut à droite. |
| 22 | La page change selon la période et le plan ne le dit pas ; plusieurs semaines sans comparaison | D, U | importante | **Corrigé** : tableau période → blocs → comparaison. Plusieurs semaines comparées à la période précédente de même longueur (P8). |
| 23 | Fond des cases relatif à la journée : trompeur | U, V, D, A | importante | **Vue Jour : pas de fond** (tableau étroit, chiffres lisibles). Semaine type : fond sur une échelle commune aux deux plateformes, teinte neutre (rampe de la mosaïque), légende par plages comme la mosaïque. |
| 24 | Grille semaine type : orientation, statistique | D, U | importante | **Retenu** : demi-heures en lignes, jours en colonnes ; moyenne somme / somme sur les dates relevées. |
| 25 | Détail des attentes et « mesures de couverture » : jargon, en fin de page | U, D | importante | **Corrigé** : fenêtre « Détail des attentes › » depuis le bloc 1 ; « part des perdus dont on connaît le moment ». |
| 26 | Équipes : comparaison, total, heures avant ouverture | U, D, A | importante | **Retenu** : même comparaison que le bloc 1, total en tête, heures coupées aux heures d'ouverture. |
| 27 | Formulation « réglage de leur file » trop forte | V | importante | **Corrigé** : « agents libres selon nous et sans appel selon Voxnode ; cause non visible ». |
| 28 | Appels IA, plafond 30 min, données jamais affichées (realWithin30/60/300), couverture des relevés | V, A | mineure | **Retenu** dans le détail des attentes. |
| 29 | Libre seulement sur l'autre plateforme | A (à garder en détail) ; U, V (garder) | mineure | **Gardé** au bloc 3 : les agents peuvent changer de plateforme (Live : ⇄). |
| 30 | Médiane des semaines plutôt que moyenne | U | importante | **Rejeté** : somme / somme est exacte et plus simple ; « sur N jours » rend les manques visibles. |


## Étape 2, revue du plan, tour 2 (30/11/2026)
Relecteurs : voxnode118 ; trois agents neufs (utilisateur, designer, analyste), sans accès au tour 1. Résultat : **non prêt**. Bloquantes : U 5, D 2, A 4, V 2.

| # | Sujet | Qui | Gravité | Décision |
|---|---|---|---|---|
| 1 | P3 compte la sonnerie normale comme non-distribution ; définition floue (photos à la minute) | V, A | bloquante | **Définition de voxnode118** : notre serveur, au moins une sonnerie sans réponse sur l'appel (journal d'Asterisk, exact) ; Voxnode, à au moins une lecture (toutes les 10 s) pendant l'attente, libres selon nous et sans appel selon Voxnode > clients en file. Ordre : même plateforme, sinon l'autre, sinon aucun. Catégorie « attente non relevée ». Infobulle : les deux plateformes ne se mesurent pas pareil. |
| 2 | Bloc 3 ne s'additionne pas | V, A | bloquante | **Corrigé** : Mis en file = décrochés sans attendre + attente non relevée + avec agent libre + libre seulement sur l'autre + aucun libre ; « dont perdus » sous chaque catégorie ; somme des perdus = perdus faute d'agent du bloc 1. |
| 3 | Bloc 2 trop large (≈ 1 400 px) ; agents non séparés par plateforme | D, U, A | bloquante | **Corrigé** : choix de la plateforme (`ui-seg`) dans les outils du bloc 2 ; joignables et libres de la plateforme choisie ; 10 colonnes. Les plateformes restent côte à côte aux blocs 1 et 3. |
| 4 | Même libellé pour minutes et appels ; même mesure sous deux libellés | D, A | bloquante | **Corrigé** : « Ont attendu avec un agent libre » et « Sans agent libre » toujours en appels ; les minutes s'appellent « Minutes avec un client en attente et aucun agent libre », seulement dans le détail et au bloc 5. |
| 5 | « Quand » ne se voit pas d'un coup d'œil ; l'attente manque au bloc 2 | U | bloquante | **Corrigé** : colonne « Attente, 9 décrochés sur 10 » au bloc 2, avec un fond sur une échelle commune aux deux plateformes (rampe de la mosaïque, légende par plages). |
| 6 | Planning sans équipes | U | bloquante | **Corrigé** : au bloc 5, En poste et Pauses par équipe (choix de l'équipe). Les équipes ne sont pas liées à une plateforme (le régulateur répartit les agents). |
| 7 | Périodes de 8 à 26 semaines et leur comparaison presque vides | A, V | bloquante | **Corrigé** : seules les périodes couvertes sont proposées (4 semaines aujourd'hui) ; pas d'écart si la période précédente n'est pas entièrement relevée. |
| 8 | Couleur selon le sens de la qualité, et seuil ±10 % sur de petits nombres | V, D, U, A | importante | **Question au propriétaire** (inverse du Dashboard). En attendant : couleur seulement aux blocs 1 et 4 ; blocs 2 et 3 sans écart. |
| 9 | Aujourd'hui : appels en cours et import Voxnode toutes les 5 min | V, A | importante | **Corrigé** : comparaison jusqu'à maintenant − 30 min, mêmes heures de coupure des deux côtés ; les deux dernières demi-heures « en cours ». |
| 10 | « 9 clients sur 10 » trompeur (décrochés seulement) | A | importante | **Corrigé** : « 9 décrochés sur 10 », nombre mesuré dans l'infobulle. |
| 11 | Attente du Total : « — » ou calculée | U, D (calculer) ; A, V (« — ») | importante | **Calculée** : l'histogramme exact (P2) s'additionne ; le client ne choisit pas sa plateforme. |
| 12 | Planning : cumul des deux plateformes pour joignables et clients en ligne | V, U | importante | **Ajouté** : choix « Les deux » au bloc 5 pour joignables, libres et clients en ligne ; chez Voxnode, l'attente ne compte que sans agent libre. Jamais cumulé pour les attentes et les parts. |
| 13 | Bloc 5 : charge et agents pas visibles ensemble ; « Libres » manquant ; statistique | U, A, D | importante | **Corrigé** : mesure « Libres (moyenne) » ; « Clients en ligne » en 9 sur 10 ; En poste ; Pauses et déjeuners. |
| 14 | « Sans agent libre » ne sépare pas manque d'agents et pauses | A | importante | **Ajouté si calculable** (question à voxnode118) : aucun libre parce que tous en appel / parce que des agents étaient en pause ou injoignables. |
| 15 | Deux sources pour les agents ; P6 dans un seul sens | A | importante | **Retenu** : décomposition depuis les téléphones ; En poste (feuille) en référence avec infobulle ; demander le cas inverse (téléphone en ligne sans pointage). |
| 16 | Bloc 3 et 4 : titres en forme de question ; sonneries répétées ; total des équipes = décrochés du bloc 1 | D, U, A | importante | **Corrigé** : titres « Attentes », « Équipes » ; sonneries au bloc 4 seulement (notre serveur) ; ligne « Sans équipe » ; décrochés du total : « — ». |
| 17 | Équipes : durées brutes sur des équipes de tailles différentes | U, A | importante | **Corrigé** : Occupation, Pauses, Déjeuners en % des heures d'agents, coupées aux heures d'ouverture. |
| 18 | Ordre des blocs qui change selon la période ; titre « La journée » faux sur des semaines | D | importante | **Corrigé** : ordre fixe (vue d'ensemble, quand, attentes, équipes) ; titre « Le service », la période et sa comparaison en sous-titre. |
| 19 | Pas de tendance jour par jour / semaine par semaine sur une longue période | A | importante | **Ajouté** : tableau « Jour par jour » (7 jours) ou « Semaine par semaine » (4 semaines et plus), colonnes du bloc 1. |
| 20 | Fin de période non définie | D, A | importante | **Corrigé** : 7 jours et semaines = jours complets jusqu'à hier, écrit dans le sous-titre. |
| 21 | « Agir en direct » relève de Live | U | importante | **Corrigé** : décision retirée de Service. |
| 22 | Libellés : « Part » ambigu, « Moment inconnu », « Clients arrivés en attente » | U, D | mineure | **Corrigé** : « Répartition », « % faute d'agent », « Perdus, moment inconnu », « Mis en file ». |
| 23 | « Plus de 5 min » écarté mais présent dans les tranches | U, D | mineure | Écarté seulement comme colonne ; les tranches restent dans le détail. |
| 24 | Fenêtres : modèle Dashboard ou Live | D | mineure | Modèle Live (faits puis tableaux), tableaux collés aux bords. |
| 25 | « calculé à HH:MM » : forme nouvelle | D | mineure | **Remplacé** par la forme de Live : « Actualisé il y a N min ». |
| 26 | Comparer à la moyenne des 4 mêmes jours | A | mineure | **Rejeté** : J-7 est la règle du Dashboard ; cohérence d'abord. |
| 27 | Chiffres bruts de voxnode118 dans le plan (anciens dénominateurs) | V | importante | **Corrigé** : retirés. |

## Étape 2, revue du plan, tour 3 (30/11/2026)
Relecteurs : voxnode118 ; trois agents neufs. Résultat : **non prêt**. Bloquantes : U 2, D 6, A 4, V 0 (5 importantes).

| # | Sujet | Qui | Gravité | Décision |
|---|---|---|---|---|
| 1 | « Perdus faute d'agent » désigne un coupable que le bloc 3 contredit (Voxnode) | A | bloquante | **Renommé partout** : « Perdus en attendant un agent ». |
| 2 | Bloc 3 : une colonne, deux définitions selon la plateforme ; catégories incomplètes | A, D, U | bloquante | **Catégories communes**, une définition chacune, « — » quand une plateforme ne la mesure pas : Décrochés sans attendre · Agent libre, appel non distribué · Agent sonné sans répondre (notre serveur) · Libre seulement sur l'autre plateforme · Aucun agent libre : tous en appel · Aucun agent libre : agents en pause ou en déjeuner · Aucun agent libre : agents injoignables · Attente non relevée. Définitions précises demandées à voxnode118. Bloc renommé « Clients mis en file ». |
| 3 | Bloc 2 Jour : populations mélangées (plateforme / tout le centre), trop large, pas de libres sur l'autre plateforme | A, D, U | bloquante | **Corrigé** : groupe « plateforme choisie » (Mis en file, Perdus en attendant un agent, Attente 9 sur 10, Non distribués, Sans agent libre), groupe « Agents libres » (Notre serveur, Voxnode), groupe « Tout le centre » (En poste, En pause, En déjeuner). ≈ 1 000 px. |
| 4 | Blocs 1 et 2 bis débordent à 1 280 | D | bloquante | **Corrigé** : en-têtes de groupe « Perdus » et « Attente ». |
| 5 | Semaine type : 13 boutons, options conditionnelles | D | bloquante | **Corrigé** : « Mesure » en menu, plateforme en `ui-seg` à 2 choix (seulement pour les mesures par plateforme), équipe en menu (seulement pour En poste et En pause). |
| 6 | Q4 : charge et effectifs dans deux vues ; meilleur signal de manque absent | U, D, A | bloquante | **Corrigé** : mesure par défaut « Minutes avec un client en attente et aucun agent libre » ; autres mesures : Libres, Perdus en attendant un agent, En poste, En pause, « Clients en ligne / Joignables » (« 12 / 15 » dans la case). Clic sur une case : le détail (en poste par équipe, joignables, clients en ligne, pauses). |
| 7 | « Les deux » plateformes dans la semaine type contredit « jamais cumulé » | D, A, U | bloquante | **Supprimé** (revient sur la décision 12 du tour 2). |
| 8 | Attente totale du client absente du bloc 1 ; attente imposée différente selon la plateforme | U, A | bloquante (U) | **Ajouté** : « Attente totale, médiane » dans le groupe Attente (accueil et attente imposée compris). |
| 9 | Attente du Total « toutes attentes réunies » bouge avec la répartition | V | importante | **Retour à « — »** sur la ligne Total (revient sur la décision 11 du tour 2 ; l'argument de voxnode118 l'emporte). |
| 10 | Perdus pendant l'accueil : séparer message d'accueil et attente imposée | A | importante | **Retenu si calculable** (question à voxnode118 ; WaitLoss le faisait). |
| 11 | Dates différentes dans une même ligne ; périodes en semaines non couvertes | A, V | bloquante (A) | **Règle** : les perdus par moment non mesurés tombent dans « moment inconnu », donc Appels = somme ; les mesures des téléphones affichent « sur N jours » ; **l'écart se décide mesure par mesure** (pas d'écart si la période précédente n'a pas toutes ses dates pour cette mesure). Périodes longues gardées (historique des appels). |
| 12 | Périodes glissantes ; pas de bilan d'une semaine précise ; ordre des sélecteurs | D | importante | **Corrigé** : « Jour · Semaine · 4 semaines · 12 semaines · 26 semaines », semaines calendaires du lundi au dimanche, comparées à la période précédente ; le sélecteur de date toujours à droite du choix de période (DayStepper, ou semaine). |
| 13 | Ordre des blocs en vue multi-jours | D, U | importante | **Corrigé** : 1 Le service · Jour par jour · Semaine type · Clients mis en file · Équipes. En vue Jour : 1 · Demi-heure par demi-heure · Clients mis en file · Équipes. (U proposait le bloc 3 en 2ᵉ position : rejeté, l'ordre suit les questions quand → pourquoi, et le bloc 2 montre déjà le non-distribué par demi-heure.) |
| 14 | Fond coloré en vue Jour (rampe des marques = bénéfice ; une seule colonne teintée = forme inventée) | D ; U pour | importante | **Retiré en vue Jour**, à rejuger sur le prototype. Semaine type : teinte propre au service, pas la rampe des marques. |
| 15 | « 9 sur 10 » pour deux mesures ; pauses en agents puis en % ; « Mis en file » / « Clients mis en file » | D | importante | **Corrigé** : « 9 sur 10 » seulement sous Attente ; « En pause / En déjeuner » (agents) au bloc 2, « Temps en pause / en déjeuner » (%) au bloc 4 ; « Mis en file » partout. |
| 16 | « dont N perdus » sous la valeur : troisième sens de la ligne du dessous | D | importante | **Corrigé** : écrit en toutes lettres « dont 12 perdus ». |
| 17 | « Ni décrochés ni perdus » qui apparaît selon les données | D | importante | **Déplacé** dans le détail des attentes ; dit dans l'infobulle d'Appels. |
| 18 | Aujourd'hui : coupure de J-7 non produite | V | importante | **P9** demandé (`until`). Les demi-heures après la coupure portent « en cours ». |
| 19 | Bloc 4 : « — » dans le total, « Occupation », sonneries de notre serveur seulement, « Sans équipe » ramené à 0 | D, U, A | importante | **Corrigé** : total affiché ; « Temps en appel », « Temps en pause », « Temps en déjeuner » en % ; groupe « Notre serveur » au-dessus des sonneries ; vraie valeur de « Sans équipe » (question à voxnode118). |
| 20 | Clients perdus qui ne rappellent pas | A | importante | **Ajouté** au détail des attentes (perdus non servis ensuite, par numéro), à étudier pour le bloc 1. |
| 21 | Format des attentes | D | mineure | Format de Live : « 45 s », « 1 min 12 » ; écart « +12 s ». |
| 22 | « Répartition » → « Part » ; « Semaine type » en vue Semaine | D | mineure | « Part » ; en vue Semaine (dates), titre « Demi-heure par demi-heure ». |
| 23 | Couleur des écarts | tous | importante | **Toujours en attente du propriétaire.** Sans réponse : pas de couleur. |

## Étape 2, revue du plan, tour 4 (30/11/2026)
Relecteurs : voxnode118 ; trois agents neufs. Résultat : **non prêt**. Bloquantes : U 2, D 0, A 3, V 1. Faits nouveaux de voxnode118 : chez nous l'attente d'un agent comprend toujours la sonnerie (jamais 0 s) ; la file met en pause automatique un agent qui laisse sonner 15 s, alors que sa page le montre libre (non-distribution mesurable aussi chez nous).

| # | Sujet | Qui | Gravité | Décision |
|---|---|---|---|---|
| 1 | Catégories du bloc 3 non exclusives, sans ordre ; « Décrochés sans attendre » vide chez nous | A, V | bloquante | **Ordre de voxnode118** : 1 Attente non relevée · 2 Agent sonné sans répondre · 3 Agent libre, appel non distribué (chez nous : agent en pause automatique de la file) · 4 Libre seulement sur l'autre plateforme · 5 Aucun agent libre (tous en appel / en pause ou en déjeuner / injoignables) · 6 **Distribués aussitôt (le temps de sonner)**, qui remplace « Décrochés sans attendre ». « — » seulement pour Voxnode en 2. |
| 2 | « Mis en file » non défini ; « en % » au dénominateur ambigu | A, D | bloquante | **Mis en file = décrochés + perdus en attendant un agent** ; « en % des mis en file » au bloc 1 = même dénominateur que le bloc 3. |
| 3 | « Appels = somme des colonnes » faux (ni décrochés ni perdus) | A, D | bloquante | **Égalité retirée** ; « ni décrochés ni perdus » dans l'infobulle d'Appels et dans le détail. |
| 4 | Plusieurs jours : la mesure par défaut cache Voxnode ; mesures différentes de la vue Jour | U, A, D | bloquante (U) | **Corrigé** : même liste de mesures que la vue Jour, **« Attente d'un agent, 9 sur 10 » par défaut**, avec Non distribués, Mis en file, Clients en ligne. |
| 5 | Planning : on planifie pour tout le centre ; « 12 / 15 » mélange deux statistiques | U, A, D | bloquante (U) | **Tranché** : « 12 / 15 » supprimé ; « Tout le centre » proposé pour Clients en ligne, Joignables, En poste, En pause (des nombres de clients et d'agents s'additionnent ; chez Voxnode, l'attente comptée seulement sans agent libre, P1). La règle « jamais cumulé » vaut pour les attentes, les parts et les libres — écrite au §4 pour lever la contradiction des tours 2 et 3. |
| 6 | Attente totale revenue au bloc 1 | V, D | importante | **Retirée** du bloc 1 (décision 12 du tour 1) : détail des attentes. L'objection U du tour 3 (vécu du client) est couverte par l'attente d'un agent et le détail. |
| 7 | Bloc 1 et Jour par jour débordent à 1 280 ; colonne conditionnelle | D | importante | **Corrigé** : une colonne « pendant l'accueil » (séparation message / attente imposée dans le détail) ; attente totale sortie. |
| 8 | Bloc 3 déborde ; « dont N perdus » sous la valeur | D, U | importante | **Bloc retourné** : lignes = catégories, colonnes = Notre serveur (Clients, Perdus) ‖ Voxnode (Clients, Perdus), `ui-card fit`. |
| 9 | Périodes : semaines glissantes dans /pilotage ; 12 et 26 semaines presque vides | V, D | importante | **Jour · Semaine · 4 semaines**, semaines calendaires (P10). 12 et 26 semaines ajoutées quand les relevés les couvriront (le plus simple d'abord ; R7 de voxnode118 rejeté pour cette raison). |
| 10 | Libres surestimés chez nous (agents en pause automatique) | V | importante | **Retenu** : libres corrigés avec le journal d'Asterisk (avec P4). |
| 11 | Perdus non servis ensuite cachés dans le détail | U | importante | **Bloc 1**, groupe Perdus : « dont non servis ensuite » (même numéro, jusqu'à la fin de la période ; numéros masqués à part). |
| 12 | Suivre l'effet d'une intervention chez Voxnode | U | importante | **Ajouté** : « Non distribués » dans Jour par jour et dans la grille. |
| 13 | Deux sources pour « en pause » | A | importante | Bloc 2 et 4 : feuille de présence ; bloc 3 : téléphones, dit dans le libellé (« selon les téléphones »). |
| 14 | Pointés sans téléphone comptés dans « tous en appel » avant P6 | A | importante | Infobulle de « tous en appel » tant que P6 n'existe pas. |
| 15 | Jour par jour répète le bloc 1 (total) | D | importante | **Pas de total** ; plateforme en `ui-seg` (Notre serveur, Voxnode) ; chaque jour comparé à J-7 ; jours fermés en ligne « fermé » avec leurs appels hors heures. |
| 16 | Bloc 4 : unités, sonneries de notre serveur seulement, heures par plateforme | D, U | importante / mineure | Groupe « Part des heures d'agents » (En appel, En pause, En déjeuner) ; groupe « Notre serveur » (Sonneries sans réponse, Sonneries refusées). Heures par plateforme et par équipe : **rejeté**, non mesurable (les téléphones n'ont pas d'équipe). |
| 17 | Bloc 2 Jour : libres de l'autre plateforme (déplacer des agents) vs une moitié du tableau qui ne suit pas le sélecteur | U ; D | importante | **Libres de la plateforme choisie seulement** (D) ; l'autre plateforme apparaît dans la catégorie « Libre seulement sur l'autre plateforme » et dans le détail. Ajout de « Clients en ligne » (charge). Largeur à mesurer sur le prototype. |
| 18 | Fond coloré en vue Jour | U pour ; D contre | importante | **Pas de fond en vue Jour** : une seule colonne teintée serait une forme inventée ; la colonne Attente se lit sur 22 lignes. Grille : 0 sans fond, 4 niveaux de même effectif sur les valeurs non nulles (les 0 dominent), légende par plages. |
| 19 | Libellés multiples (sans agent libre, sonneries, attente 9 sur 10, Part) | D | importante | « Appels sans agent libre » / « Minutes sans agent libre » ; « Agent sonné sans répondre » (appels, bloc 3) / « Sonneries sans réponse » (bloc 4) ; « Attente d'un agent, 9 sur 10 » partout ; « Part des appels ». |
| 20 | Bouton « Mesure » ; lien Détail des attentes ; sous-titre ; P9 absent de la section 5 | D, A | mineure | Bouton qui affiche la mesure choisie ; lien dans `ui-sec-tools` ; sous-titre « vs lundi 23 novembre » ; P9 et P10 ajoutés. |

## Étape 2, revue du plan, tour 5 (30/11/2026)
Relecteurs : voxnode118 ; trois agents neufs. Bloquantes : U 2, D 0, A 3, V 1. Les bloquantes de l'analyste portent sur les règles de classement de P3 (posées à voxnode118) ; celles de l'utilisateur reprennent des points déjà tranchés (planning, fond en vue Jour), traités ici une dernière fois avec leur raison, puis jugés sur le prototype.

| # | Sujet | Qui | Gravité | Décision |
|---|---|---|---|---|
| 1 | Jour par jour par plateforme sans champ | V | bloquante | **P12** demandé (voir tour 5 de voxnode118). |
| 2 | Règle de classement d'un appel (minutes) ; « distribué aussitôt » testé en dernier alors qu'il est exact ; seuil caché « le temps de sonner » | A | bloquante | **Question à voxnode118** : ordre non relevée → distribué aussitôt (notre serveur : n'a attendu que sa sonnerie, d'après le journal d'Asterisk ; Voxnode : attente dans la précision de la mesure) → sonné sans répondre → libre non distribué → libre seulement sur l'autre → aucun libre ; règle des minutes pour les sous-catégories. |
| 3 | Bloc 2 : catégories désignées par des numéros, colonnes qui ne retombent pas sur Mis en file | A, D | bloquante (A) | **Corrigé** : catégories nommées, mêmes libellés qu'au bloc 3 : Non distribués = « Agent sonné, sans réponse » + « Agent libre, non distribué » ; « Libre sur l'autre plateforme » ; « Sans agent libre » = les trois lignes « Aucun agent libre ». Infobulle de Mis en file : le reste = distribués aussitôt + non relevés. |
| 4 | Q4 : pas de chiffre pour décider ; « Libres » en moyenne cache tout | U, A | bloquante (U) | **Corrigé** : Q4 se lit avec deux mesures brutes de la même grille : **Sans agent libre** (le manque) et **Libres au plus bas** (la marge : agents libres dépassés 9 minutes sur 10, demandé à voxnode118). Écrit dans le plan. Le détail d'une case donne charge et effectifs côte à côte (clients en ligne, joignables, en poste). |
| 5 | Répartition entre plateformes impossible en vue Jour | U | bloquante | **Corrigé** : colonne « Libre sur l'autre plateforme » (appels) au bloc 2. |
| 6 | Mesures différentes entre la vue Jour et plusieurs jours ; trop de réglages ; « Tout le centre » | D, A | importante | **Corrigé** : même liste dans les deux vues (6 mesures) ; « Tout le centre » retiré de la grille (En poste vient de la feuille, sans plateforme : choix de plateforme grisé) ; le détail d'une case donne le reste. |
| 7 | Trois choix de plateforme indépendants | D, U | importante | **Corrigé** : un seul choix de plateforme pour la page, dans l'adresse, repris par chaque bloc qui en a besoin ; par défaut Notre serveur. |
| 8 | Libellés du bloc 3 trop longs ; pas de part | D | importante | **Corrigé** : libellés courts, « Aucun agent libre » en ligne de groupe avec trois sous-lignes ; part de Mis en file sous chaque valeur (pas d'écart dans ce bloc). |
| 9 | Bloc 1 : « moment inconnu » presque nul ; « dont non servis » mal placé ; débordement à 1 280 | D, U | importante | **Corrigé** : moment inconnu → détail ; ordre « en attendant un agent · dont non servis ensuite · en % des mis en file · pendant l'accueil ». |
| 10 | « en % » faux pour Voxnode sur les dates d'avant le 9/11 | A | importante | **Corrigé** : calculé sur les dates fiables de la plateforme seulement, « sur N jours » quand la période en couvre moins. |
| 11 | « Non servis ensuite » : fenêtre variable selon la période | A | importante | **Corrigé** : jusqu'à la fin du jour de l'appel, sur les deux plateformes (question à voxnode118). |
| 12 | Fond coloré en vue Jour ; comparaison J-7 au bloc 2 | U | importante | **Maintenu sans fond ni écart** (décisions des tours 3 et 4), **rejugé sur le prototype** avec une variante. |
| 13 | En pause / En déjeuner menacés de passer dans le détail | U | importante | **Gardés** au bloc 2 ; Clients en ligne et Joignables passent dans le détail. |
| 14 | Dénominateur des parts du bloc 4 ; unités sonneries / appels sonnés | A | importante | Question à voxnode118 (pauses dans « work » ?) ; unités dans les infobulles. |
| 15 | Fenêtre mal nommée | D | importante | **« Détail des appels › »**. |
| 16 | Jour par jour sans vue d'ensemble | D | importante | **« Tout le centre »** ajouté pour Jour par jour (volumes et perdus s'additionnent, attentes « — »). |
| 17 | Fond de la grille : teinte propre ou rampe de la mosaïque | D (tours 3 et 5 contradictoires) | mineure | **Rampe `--rk` et 5 niveaux de même effectif de la mosaïque**, 0 sans fond : un seul langage visuel dans le panel, la légende dit ce que la couleur mesure. |
| 18 | Composant pour choisir la semaine | D | mineure | `WeekStepper` copié de `MonthStepper`. |
| 19 | Clients en ligne : moyenne ou 9 minutes sur 10 | D, A | mineure | Moyenne et 9 minutes sur 10, seulement dans le détail ; « 9 sur 10 » réservé aux attentes dans les tableaux. |
| 20 | Attentes des perdus | A | importante | Détail des appels : temps avant de raccrocher des perdus en attendant un agent, par plateforme. |

## Étape 2, revue du plan, tour 6 (30/11/2026)
Relecteurs : voxnode118 ; trois agents neufs. Bloquantes : U 2, D (en attente au moment de la consolidation, voir plus bas), A 2, V 0.

| # | Sujet | Qui | Gravité | Décision |
|---|---|---|---|---|
| 1 | Attentes de moins d'une minute sans relevé | A | bloquante | **Corrigé** : chaque attente est rattachée à toutes les minutes qu'elle touche, au moins celle où elle commence. |
| 2 | « Non servis ensuite » : deux définitions | A | bloquante | **Une seule** : servi avant la fin du même jour (aujourd'hui et J-7 coupés à la même heure). |
| 3 | « en pause ou en déjeuner » avale « aucun agent libre » (il y a toujours quelqu'un en pause) | A | importante | **Corrigé** : une seule catégorie « Aucun agent libre » ; à côté, dans le bloc 3, le nombre moyen d'agents en pause, en déjeuner et injoignables pendant ces minutes (faits, pas des catégories). |
| 4 | Dénominateur du % biaisé chez Voxnode (décrochés non suivis) | A | importante | **Corrigé** : Mis en file = décrochés dont l'attente est mesurée + perdus en attendant un agent ; les décrochés non suivis sortent du bloc 3 (ligne « Non relevés » supprimée) et vont dans le détail. |
| 5 | Bloc 1 ne fait plus 100 % ; base du % invisible | V, U | importante | **Corrigé** : « moment inconnu » revient dans le groupe Perdus ; colonne « Mis en file » ajoutée (base du %). |
| 6 | Q4 « combien » ; charge et effectif côte à côte ; pauses et déjeuners par demi-heure | U, A | bloquante (U) | **Corrigé** : la grille propose aussi Appels, Clients en ligne (9 minutes sur 10), Joignables, En pause, En déjeuner (par équipe), Durée moyenne en appel, Non distribués ; le détail d'une case met charge, joignables et en poste par équipe côte à côte. Mesures dans un menu (pas de boutons en plus). |
| 7 | « Libres au plus bas » trompeur chez Voxnode ; pas de valeur pour tout le centre ; nom incompris | V, A, U | importante | **Corrigé** : calculé sans les minutes où un client attend alors qu'un agent est libre ; valeur « Tout le centre » (voxnode118, avec P4) ; renommé **« Libres 9 minutes sur 10 »**. |
| 8 | Bloc 2 Jour : une ligne mélange une plateforme et tout le centre | U, A | importante | **Corrigé** : Joignables (plateforme choisie) dans le groupe de la plateforme ; groupe « Tout le centre (feuille de présence) » nommé ainsi. |
| 9 | « Non distribués » inclut des appels qui ont sonné | U | importante | **Renommé** « Agent libre, appel pas pris » (sonné sans réponse + libre non distribué). |
| 10 | Choix de plateforme : portée floue | U | importante | **Corrigé** : un `ui-seg` dans les outils de chaque bloc qu'il commande, tous liés au même choix (dans l'adresse). |
| 11 | Fond en vue Jour | U | importante | **Tranché au prototype** : deux variantes montrées aux relecteurs. |
| 12 | Couleur des écarts | U | importante | Toujours en attente du propriétaire. |
| 13 | Ringing invisible chez Voxnode ; comportements différents sous un même libellé | A, U | importante | Infobulles ; la ligne « Agent libre, appel pas pris » n'est jamais additionnée entre plateformes. |
| 14 | Textes du §4 et §5 | A | mineure | 24 minutes sur 51 = 47 % (corrigé) ; cumul : seules les attentes et les agents libres ne se cumulent pas, un taux somme / somme est permis ; §5 nettoyé. |
| 15 | (D, arrivé après la v7) Bloc 2 Jour déborde à 1 280 | D | bloquante | **Corrigé** : règle « libellé complet = groupe + colonne » ; groupe **« Mis en file »** : Appels · Perdus · Attente, 9 sur 10 ; groupe **« Pourquoi ils ont attendu »** : Agent libre, appel pas pris · Libre sur l'autre plateforme · Aucun agent libre ; rangées d'une ligne (pas de ligne d'écart). |
| 16 | (D) « Agents en pause » au bloc 2 ; « Appels » partout plutôt que « Clients » au bloc 3 | D | importante | **Corrigé**. |
| 17 | (D) « sur N jours » en Semaine ; « jusqu'à 18:30 » dans l'en-tête ; une bascule par tableau ; clic sur un jour ; flèches en 4 semaines | D | mineure | Seulement en 4 semaines et s'il manque des jours ; dans le sous-titre du bloc 1 ; une bascule par tableau comparé (comme le Dashboard) ; clic sur un jour = vue Jour de cette date ; 4 semaines avec flèches (semaine par semaine). |

## Étape 2, revue du plan, tour 7 (30/11/2026)
Relecteurs : voxnode118 ; trois agents neufs. **Bloquantes : U 0, D 0, V 0, A 3.**

| # | Sujet | Qui | Gravité | Décision |
|---|---|---|---|---|
| 1 | Minutes non relevées : un appel n'entre dans aucune catégorie | A | bloquante | **Ligne « Minutes non relevées »** avant « Autre attente » ; « Autre attente » exige une minute relevée et complète à chaque minute de l'attente. |
| 2 | % des mis en file trop bas chez Voxnode le 7 et le 8/11 | A | bloquante | **Voxnode : Mis en file et ce qui en dépend à partir du 9/11 seulement**, « sur N jours ». |
| 3 | Non servis aujourd'hui non comparables ; numéros masqués | A | bloquante | **Fait par voxnode118** : avec `until`, la recherche du rappel s'arrête à la même heure des deux côtés ; infobulle « numéros masqués exclus ». |
| 4 | Libres 9 min sur 10 « tout le centre » ; libellés « 9 minutes sur 10 » opposés | A, V | importante | Tout le centre calculé minute par minute sur la somme (définition V2 de voxnode118), exception écrite au §4.1 ; libellés « Clients en ligne, au plus, 9 min sur 10 » et « Libres, au moins, 9 min sur 10 » ; nombre de minutes retenues dans l'infobulle. |
| 5 | Manque d'agents : 9 min sur 10 face à une moyenne | A | importante | Le détail d'une case donne moyenne et 9 min sur 10 pour clients en ligne et joignables ; nouvelle mesure demandée : « Clients en attente sans agent libre, au plus, 9 min sur 10 » (le manque en nombre d'agents, U). |
| 6 | P6 absent de la section 6 | A | importante | Détail de la demi-heure et `.sub` de « Aucun agent libre », à partir de sa création. |
| 7 | Distribués aussitôt : précision différente | A, U | importante | En-tête de groupe « Voxnode (à 10 s près) » au bloc 3 ; infobulles. |
| 8 | Sonnerie refusée dans la catégorie 2 ? | A | importante | Oui : sonnerie complète ou refusée (écrit). |
| 9 | Mis en file répété au bloc 1, mal rangé sous Perdus | A, D, U | importante | **Retiré du bloc 1** (nombre dans l'infobulle du %) ; Part des appels → infobulle d'Appels ; moment inconnu gardé (V T1 : 269 à 353 perdus par semaine chez Voxnode). |
| 10 | Q1 d'un coup d'œil | A, D | importante | « en % des mis en file » et « Attente d'un agent, 9 sur 10 » en `td.strong`, en tête de leur groupe. |
| 11 | Bloc 2 Jour à 1 280 ; groupes qui faussent les noms | D | importante | Groupe « Agents sur … » supprimé, plateforme dans le sous-titre ; mêmes noms qu'ailleurs (en-têtes sur deux lignes) ; ordre de repli écrit. |
| 12 | 28 dates en 4 semaines | D | importante | Semaine = 7 dates ; 4 semaines = semaine type. Pas de sélecteur en plus. |
| 13 | « Agent libre, appel pas pris » vs « Agent libre, non distribué » | D | importante | Bloc 3 : ligne « Agent libre, appel pas pris » avec deux sous-lignes en retrait « agent sonné, sans réponse » et « non distribué ». |
| 14 | Choix de plateforme aux options variables | D | importante | **Toujours 2 options** ; « Tout le centre » retiré de Jour par jour ; « Libres, au moins, 9 min sur 10 — tout le centre » devient une mesure du menu. |
| 15 | Grille : mesure par défaut trompeuse chez Voxnode | U | importante | **Par défaut « Aucun agent libre »** (outil de planning). |
| 16 | Moyennes de « aucun agent libre » : sur quelles minutes | V | importante | Définition V1 de voxnode118 (minutes où un client attend sur la plateforme et 0 libre sur les deux ; agents de sa plateforme, selon nos téléphones). |
| 17 | Pauses : la moyenne cache la pointe | U | importante | « En pause, au plus, 9 min sur 10 » (téléphones, par plateforme) dans le détail. |
| 18 | Bloc 3 avant le bloc 2 en vue Jour | U | importante | **Rejeté** : l'ordre suit les questions validées par le propriétaire (bon, quand, pourquoi). |
| 19 | Mineures (textes, singulier, « Autre attente », fenêtre en 3 tableaux, un composant de date à 3 modes, « il y a N s », sonneries pour 100 décrochés, ordre 4/5 écrit, `tr.grp` et en-têtes sur deux lignes dans `theme.css`) | A, D, V | mineure | Toutes retenues. |

## Étape 2, revue du plan, tour 8 (30/11/2026)
Relecteurs : voxnode118 ; trois agents neufs. **Bloquantes : U 0, D 0, V 0, A 2.**

| # | Sujet | Qui | Gravité | Décision |
|---|---|---|---|---|
| 1 | Un agent qui sonne compte comme libre : « 0 libre » rate les minutes chargées ; l'exclusion de minutes vide la marge chez Voxnode (« — » aux heures chargées) | A, V | bloquante | **Règle unique, minute par minute : solde = libres − clients en attente.** Agents manquants = max(0, en attente − libres) ; agents en trop = max(0, libres − en attente) ; aucune minute exclue. Catégories 4 et 5 du bloc 3 sur le même solde. |
| 2 | Q4 sans chiffre en agents | A, U | bloquante (A) | **« Agents manquants, au plus, 9 min sur 10 »** et **« Agents en trop, au moins, 9 min sur 10 »**, par plateforme et pour tout le centre (solde des deux plateformes : le régulateur déplace les agents) ; affichés ensemble dans la grille (mode par défaut). |
| 3 | « Clients en ligne » par plateforme gonflé par la non-distribution | A | importante | Remplacé, pour le planning, par les agents manquants et en trop ; « Clients en ligne » reste dans le détail avec l'infobulle. |
| 4 | Distribués aussitôt : comparabilité | A, U | importante | Infobulle explicite ; pas d'alignement de notre serveur sur la précision de Voxnode (on perdrait une mesure exacte). |
| 5 | Bloc 1 : groupes Perdus ambigus ; accueil mélangé à « en attendant un agent » | D, U, A | importante | **Groupe « Perdus en attendant un agent »** : en % des mis en file (strong) · appels · dont non servis ensuite ; **groupe « Autres perdus »** : pendant l'accueil · moment inconnu. Titre du bloc : « Appels ». |
| 6 | Attente du Total à « — » | U | importante | **Rejeté** : décision 9 du tour 3 (la médiane réunie bouge avec la répartition entre plateformes). |
| 7 | Bloc 2 déborde dès 1 440 ; pas d'ordre de repli | D | importante | Joignables dans le détail à toutes les largeurs ; groupe « Mis en file » (Appels · Perdus en attendant un agent · Attente d'un agent, 9 sur 10) si besoin au prototype ; pas de `.d` sans comparaison. |
| 8 | Défaut du bloc 2 sur Notre serveur alors que le problème est chez Voxnode | U | importante | **Rejeté** : un défaut qui change selon les données déroute ; le bloc 1 montre d'emblée quelle plateforme regarder. |
| 9 | Pauses : deux sources sous le même mot | D | importante | Feuille de présence partout pour « En pause / En déjeuner » ; les téléphones donnent « téléphone en pause » dans le détail seulement. |
| 10 | Bloc 3 : moyennes par plateforme dans la colonne commune ; « en appel » manquant | D, A | importante | Moyennes dans l'infobulle de chaque cellule « Aucun agent libre » (« N en appel · N téléphone en pause · N injoignables ») et dans le détail. |
| 11 | Bloc 4 : sonneries pour 100 décrochés sur le mauvais dénominateur | D, A | importante | Groupe « Sonneries, notre serveur » : « Sans réponse / 100 décr. » · « Refusées / 100 décr. », sur les décrochés de l'équipe sur notre serveur. |
| 12 | Menu de la grille (15 mesures) | D, U | importante | **8 mesures** : Agents manquants et en trop (défaut, ensemble) · Aucun agent libre · Attente d'un agent, 9 sur 10 · Perdus en attendant un agent · Clients en ligne · En poste · En pause · En déjeuner ; le reste dans le détail d'une case ; plateforme et équipe masqués quand inutiles. |
| 13 | Détail d'une demi-heure sans forme | D | importante | **4 parties** : faits (appels, J-7, perdus par moment, attentes) ; tableau du bloc 3 pour la demi-heure ; agents (lignes) × Notre serveur / Voxnode ; par équipe (en poste, en pause, en déjeuner, sonneries). |
| 14 | Aujourd'hui : blocs 3 et 4 coupés à la même heure | A | importante | Oui, tous les blocs coupés à la même heure ; la fenêtre le dit pour les tranches. |
| 15 | Mesures absentes de la section 5 ; texte de P13 faux | A, V | importante | Section 5 mise à jour (P13 remplacé par la règle du solde). |
| 16 | Mineures (« Ni décrochés ni perdus », jour fermé « — », plus longue attente dans l'infobulle, une décimale pour les agents, `.d` absent sans comparaison, catégorie 2 avec refus, Voxnode « à 10 s près » en infobulle) | D, A, U | mineure | Retenues. |

## Étape 2, tour 9 — remarque de voxnode118 sur la règle du solde (avant la revue)
| # | Sujet | Qui | Gravité | Décision |
|---|---|---|---|---|
| 1 | « Aucun agent libre » faux avec solde ≤ 0 (2 libres pour 5 en attente) | V | importante | **Renommé** « Pas assez d'agents libres » ; catégorie 4 « Libres seulement sur l'autre plateforme ». Infobulles du solde ajoutées (non-distribution chez Voxnode, pause automatique chez nous, « 0 » sans fond). |
| 2 | (V, tour 9) Grille : un seul des deux nombres non nul par construction | V | importante | La case montre celui qui l'est ; « 0 » sans fond sinon ; forme jugée au prototype. |
| 3 | (V) Coquille P1 ; « en pause (téléphone) » ; bloc 3 Voxnode avant le 18/11 | V | mineure | Corrigés ; bloc 3 Voxnode à partir du 18/11. |
| 4 | (V) Lecture du journal d'Asterisk : route en lecture seule à ajouter à l'API du serveur SIP | V | — | **Décision du propriétaire** (modification du serveur SIP). En attendant : P3 côté Voxnode et P7. |

## Étape 2, revue du plan, tour 9 (30/11/2026)
Relecteurs : voxnode118 ; trois agents neufs. **Bloquantes : U 0, D 0, V 0, A 2** (les deux déjà tranchées et codées, texte du plan à corriger).

| # | Sujet | Qui | Gravité | Décision |
|---|---|---|---|---|
| 1 | Solde « tout le centre » non défini ; la règle du §4.1 (0 libre) perd du manque | A | bloquante | **Écrit** (déjà codé par voxnode118) : solde du centre = somme des libres − somme des clients en attente, minute par minute ; clients en ligne du centre = en appel + max(0, en attente − libres) par plateforme. Exception « Libres — tout le centre » et exclusion de minutes supprimées du §4. |
| 2 | Non servis : J-7 a eu toute la soirée | A | bloquante | **Écrit** (déjà codé, P11 avec `until`) : la recherche du rappel s'arrête à la même heure des deux côtés. |
| 3 | Grille : case à deux nombres (forme inventée, deux nombres jamais non nuls ensemble) ; « en trop » porte un jugement | D, A, U, V | importante | **Deux mesures du menu**, un nombre par case : « Agents manquants, au plus, 9 min sur 10 » (défaut) et « Libres sans client, au moins, 9 min sur 10 » ; les deux ensemble dans le détail d'une case. |
| 4 | Rampe violette = bénéfice sur le Dashboard | D | importante | **Rampe neutre** (encre), à ajouter à `theme.css` ; une seule colonne avec fond au bloc 2 : « Pas assez d'agents libres ». |
| 5 | Choix de plateforme lié entre blocs hors écran ; « Tout le centre » contradictoire | D, A | importante | **Un sélecteur indépendant par bloc** (dans l'adresse) ; « Tout le centre » admis **dans la grille seulement** pour les mesures d'agents (agents manquants, libres sans client, clients en ligne, joignables), retiré de « Écarté » avec sa raison ; options sans objet grisées, pas masquées. Chaque option montre les perdus en attendant un agent de la plateforme (« Voxnode · 48 »). |
| 6 | Détail d'une case : pas de colonne Tout le centre ; manques brefs invisibles | A | importante | Colonne « Tout le centre » ; ajout du manque le plus fort et du nombre de minutes en manque (faits bruts). |
| 7 | « Agent libre, appel pas pris » accuse les agents (chez Voxnode, non-distribution) | U | importante | **Renommé « Agent libre, client resté en file »** (catégories 2 + 3). Catégorie 2 : « Agent sonné, pas décroché » ; bloc 4 : « Sonneries complètes sans réponse », « Sonneries refusées ». |
| 8 | Relevés d'avant l'arrivée du client ; Voxnode : un agent qui sonne vu « sans appel » ? ; base des faits de la catégorie 5 | A | importante | Question à voxnode118 (relevés pendant l'attente + celui juste avant) ; faits sur le solde ≤ 0 : en appel, en pause, en déjeuner, injoignables (téléphones). |
| 9 | Distribué aussitôt : règles différentes | A, U | importante | **Gardé** (notre serveur exact, Voxnode à 10 s) ; dit dans l'en-tête de groupe du bloc 3 (« Voxnode, à 10 s près » en infobulle) ; on ne réduit pas une mesure exacte. |
| 10 | Total du % sur des couvertures différentes ; comparaisons sur couverture partielle | A | importante | Ligne Total sur les jours couverts par les deux plateformes ; pas d'écart si l'une des périodes ne couvre pas tous ses jours. |
| 11 | Bloc 2 à 1 280 | D | importante | « en cours » en gris dans les cellules (pas de pastille) ; groupe « Tout le centre » (feuille de présence en infobulle). |
| 12 | Bloc 4 : « En pause » = agents ailleurs, % ici ; décrochés par heure dépendent de la plateforme | D, U | importante | « Temps en appel · Temps en pause · Temps en déjeuner » ; infobulle de « Décrochés par heure ». |
| 13 | Grille : pas d'Appels | U | importante | Ajouté au menu. |
| 14 | Pauses par équipe pendant les manques | U | importante | **Rejeté** : non mesurable (les téléphones n'ont pas d'équipe) ; la grille montre En pause par équipe et Agents manquants, sur la même demi-heure. |
| 15 | « Mis en file » comprend les distribués aussitôt | U | importante | **Gardé** (mot du métier ; la ligne « Distribué aussitôt » le montre) ; infobulle explicite ; bloc titré « Appels mis en file ». |
| 16 | Défaut de plateforme | U | importante | Réglé par 5 (perdus dans chaque option). |
| 17 | Mineures (« Attente sans cause trouvée », « Agents non relevés », détail coupé aujourd'hui, lien vers les appels perdus de la demi-heure, statistiques du détail, « / 100 décrochés ») | D, A, U | mineure | Retenues. |

## Étape 2, revue du plan, tour 10 (30/11/2026)
Relecteurs : voxnode118 ; trois agents neufs. **Bloquantes : U 0, D 0, V 0, A 3** (définitions de calcul, transmises à voxnode118). Utilisateur et designer : deuxième tour de suite sans bloquante ; le designer juge le plan prêt pour le prototype.

| # | Sujet | Qui | Gravité | Décision |
|---|---|---|---|---|
| 1 | Seuil du solde : ≤ 0 compte 1 client pour 1 agent qui sonne comme un manque | A | bloquante | **« < 0 » partout** (catégories 4 et 5, minutes en manque, faits de la catégorie 5). |
| 2 | Clients en ligne : trois définitions | A | bloquante | **Une formule** : en appel + max(0, en attente − libres), par minute et par plateforme ; tout le centre = somme, minutes où les deux plateformes sont complètes. |
| 3 | Bloc 3 Voxnode : 9/11 ou 18/11 | A | bloquante | **9/11** ; avant le 18/11, ce qui demande leur liste va en « Agents non mesurés ». |
| 4 | Ordre des catégories : « client resté en file » maximal | A | importante | **Manque (5, 4) avant 2 et 3** : « Agent libre, client resté en file » devient prudent, c'est lui qui fonde une intervention auprès de Voxnode. (Revient sur l'ordre du tour 5.) |
| 5 | Deux façons de compter les libres chez Voxnode ; heure d'appel vs heure d'entrée en file ; décrochés par équipe et plateforme ; une base de minutes | A | importante | Demandés à voxnode118. |
| 6 | Bloc 2 dépasse aux deux largeurs | D | importante | **Trois groupes** : *Mis en file* (Appels · Perdus · Attente, 9 sur 10) · *Client resté en file* (Agent libre · Libres seulement sur l'autre plateforme · Pas assez d'agents libres) · *Tout le centre* (En poste · En pause · En déjeuner) ; plus « Agents manquants, 9 min sur 10 » (Q4 dans la vue Jour, D). |
| 7 | Fond au bloc 2 : sur la cause plutôt que sur le symptôme ; 5 niveaux sur 3 valeurs | U, D | importante | **Pas de fond au bloc 2** ; fond réservé à la grille, autant de niveaux que de valeurs distinctes (5 au plus). |
| 8 | Sélecteurs de plateforme indépendants : piège ; compteurs dans les options = chiffre répété | D, U | importante | **Un seul paramètre, `ui-seg` répété et synchronisé** ; compteurs retirés (le bloc 1 montre où regarder). « Tout le centre » propre à la grille. Dans la grille, le sélecteur est remplacé selon la mesure (équipe pour la feuille de présence, plateforme sinon). |
| 9 | Libellés « au plus / au moins, 9 min sur 10 » ; unités appels / agents mêlées dans le menu | D, U | importante | « **Agents manquants, 9 min sur 10** », « **Libres sans client, 9 min sur 10** » (sens dans l'infobulle) ; menu à intercalaires *Mis en file* / *Client resté en file* (appels) / *Agents* / *Feuille de présence* ; menu de 280 px. |
| 10 | Mesure par défaut de la grille presque toujours à 0 (V, Y2) ; mesure signée « +3 / −2 » (U) | V, U | importante | **Tranché au prototype** sur les données réelles, entre « Agents manquants, 9 min sur 10 », « Minutes en manque » et la mesure signée ; le détail d'une case donne toujours le manque le plus fort et les minutes en manque. |
| 11 | Agents en pause pendant les manques cachés en infobulle | U | importante | **Rejeté sous cette forme** : des agents dans une colonne d'appels mélangent deux unités (D) ; ils sont dans l'infobulle de la cellule et dans le détail ; la grille montre En pause par équipe sur la même demi-heure. |
| 12 | Titres de blocs non fixés | D, U | importante | **Fixés** : « Le service » · « Demi-heure par demi-heure » · « Jour par jour » · « Semaine par semaine » · « Semaine type » · « Appels mis en file » · « Équipes ». |
| 13 | « Appels » ≠ Dashboard | U | importante | Sous-titre « aux heures d'ouverture » et infobulle donnant le chiffre du Dashboard. |
| 14 | Mineures (« Agents non mesurés », « dont jamais servis dans la journée », format `wait`, « Décrochés par heure d'agent », une valeur par ligne dans le détail, pastille `ui-now` sur la demi-heure en cours, tableau des écarts par colonne, couverture « sur N jours » du bloc 3) | D, A, U, V | mineure | Retenues. |

## Étape 2, tour 11 : vérification des chiffres seulement
Décision : utilisateur et designer n'ont plus de bloquante depuis deux tours (9 et 10) ; leurs points restants (largeur réelle, fond, mesure par défaut de la grille) ne se jugent que sur un écran et passent au prototype, où ils relisent. Le tour 11 vérifie seulement les définitions de calcul : un analyste neuf et voxnode118.
| V | (voxnode118, tour 10 suite) B1 et B2 faits et égaux à la prod ; I2 : deux définitions de « libre » identiques sur mesure (26/11) → on garde « libre selon nos téléphones » ; I3 : rangement par entrée en file retenu ; I7 : décrochés équipe × plateforme retenu ; I8 : minutes propres par plateforme, deux complètes pour tout le centre et le détail | V | — | Retenus tels que proposés par voxnode118. |

### Tour 11, voxnode118 : 0 bloquante, 2 importantes, 3 mineures
| # | Sujet | Gravité | Décision |
|---|---|---|---|
| Z1 | « Agents non mesurés » avant « Distribué aussitôt » perd des appels mesurés exactement | importante | **Distribué aussitôt en 1**, Agents non mesurés en 2 et seulement pour les appels qui ont besoin des minutes ou de la liste de Voxnode. |
| Z2 | « surtout des agents en pause automatique » non mesuré | importante | **Retiré** (à mesurer avec le journal d'Asterisk). |
| Z3-Z5 | §5 P1, P3, P13 pas à jour | mineure | Corrigés ; P3 renvoie à l'encadré. |

### Tour 11, analyste : 4 bloquantes (définitions fines), toutes corrigées en v12
| # | Sujet | Décision |
|---|---|---|
| 1 | Relevé de la minute d'arrivée pris sans le client | Sur ce relevé : solde ≤ 0 compte comme manque ; < 0 sur les relevés pendant l'attente. |
| 2 | Minutes en manque : trois définitions | Une seule : solde < 0 ; code à aligner (voxnode118). |
| 3 | « Clients en ligne » : deux définitions, nom trompeur | **« Clients à servir »** = en appel + max(0, en attente − libres). |
| 4 | Écarts contre des périodes non mesurées | Écart seulement sur des jours couverts des deux côtés, sinon « — ». |
| 5-13 | % Voxnode sur la même population ; « jamais servis » en appels sur N identifiables ; coupure à l'entrée en file ; bug de borne basse (surplusLow, reachableLow) ; « dont chez Voxnode » ; « dont N avec aussi un agent libre » ; temps avant de raccrocher des perdus ; non-comparabilité dite en infobulle ; actualisé depuis computedAt | Retenus, transmis à voxnode118. |

**Fin de la revue du plan (étape 2).** 11 tours. Utilisateur, designer et voxnode118 : plus de bloquante (tours 9-11). L'analyste trouve à chaque tour des cas limites de calcul de plus en plus fins, tous corrigés ; la vérification continue sur des chiffres réels au prototype (étape 3) et sur la page (étape 5), où voxnode118 recoupe chaque bloc avec la production.

## Étape 3, prototype, tour 1 (30/11/2026)
Prototype : `docs/refonte/service/prototype/` (index.html sur données réelles, 31 captures dans shots/). Construit par un agent à partir du plan v12 ; trois tours de correction de sa part (largeurs, en-têtes de groupe, légende, fenêtres). Relecteurs : voxnode118 ; trois agents neufs sur les captures.
Constats avant revue (moi) : colonnes « Client resté en file » et sonneries vides pour notre serveur (route du journal d'Asterisk en attente du propriétaire) ; « Agents manquants, 9 min sur 10 » presque toujours 0 ; écarts absurdes sur de petits nombres (moment inconnu +148 %, Sans équipe −100 %).

### Prototype, tour 1 : résultats et décisions
Bloquantes : V 2, D 3, U 1, A 1. Recoupements avec la production : justes sur chaque bloc (voxnode118, analyste).

**Variantes tranchées** (U, D, A d'accord) : couleur des écarts **selon la qualité**, mais **seulement sur les taux, les attentes et les rapports** (en % des mis en file, attentes, décrochés par heure d'agent, parts du temps pointé) ; les comptes restent gris. Grille : **mesure signée par défaut** (« − » agents manquants, « + » libres sans client), fond seulement sur les manques, infobulle sur le « + » de Voxnode (agents libres non servis par Voxnode, pas forcément en trop). La couleur reste soumise au propriétaire.

**Côté API (voxnode118)** : P3 et P4 de notre serveur (route du journal d'Asterisk, décision du propriétaire) ; I3 (tout ranger par entrée en file, y compris la coupure) ; P14 (semaine par semaine par plateforme, attente et classement) ; moyennes de la semaine type sur les jours couverts de chaque mesure ; « jamais servis » coupé à la même heure des deux côtés ; détail par équipe dans l'export ; couverture par plateforme dans `previous`.

**Côté prototype** :
| Sujet | Qui | Décision |
|---|---|---|
| Colonnes de notre serveur vides | D, A, V | Tant que P3 manque : « classement à venir » dans le bloc 3, colonnes « Client resté en file » masquées pour notre serveur au bloc 2 et Jour par jour. |
| Ligne sous la valeur : écart ou couverture | D | Uniquement l'écart ; la couverture va dans le sous-titre ; « — » si la couverture diffère entre les périodes. |
| Écarts trompeurs (4 semaines : partage entre plateformes, moment inconnu ; Sans équipe ; attentes sous la précision) | V, D, A, U | Pas d'écart par plateforme sur les volumes ni sur les pertes par moment si la période précédente n'a pas les deux plateformes et la mesure tous ses jours ; Sans équipe : pas d'écart ni de ratio, infobulle sur sa composition ; Voxnode : pas d'écart d'attente sous 10 s. |
| Ligne Total sur des jours différents de son taux | A | Total des perdus, jamais servis, accueil sur les mêmes jours que le taux. |
| « Appels » sous Mis en file (bloc 2) | V, U | Colonne « Mis en file ». |
| « Agents manquants » se lit à l'envers ; colonne sans groupe | U, D | Libellé de la mesure signée ; infobulle explicite ; groupe « Agents (plateforme) ». |
| Grille : vide à droite, mer de 0, cases fermées en sombre | D | Colonnes en largeur auto ; 0 en `--tx-4` ; cases fermées sans fond. |
| Bloc 3 : mot répété, lien flottant | D | En-tête « Première cause » ; lien dans les outils au-dessus de la carte. |
| Fenêtres : moitié vide, lignes d'équipe vides, « Total » / « Tout le centre » | D | Deux colonnes ; lignes vides masquées ; « Total » pour les appels, « Tout le centre » pour les agents. |
| Liste des exemples Voxnode inutilisable | U | Regroupée par demi-heure, bouton « Copier », colonne « Lu à » renommée « Relevé à ». |
| Téléphone : première colonne qui défile | D, U | Première colonne figée. |
| Formats (décimales, durées, « 1 min 00 à 2 min 00 », note de couleur, pastilles) | D, U, A | Une décimale pour les agents ; format `wait` partout ; « 1 à 2 min » ; note « à partir de ±10 % ou ±2 pt » ; pastilles retirées. |
| Semaine type : sous-titre « moyenne » faux pour les agents | A | « sur N jours », infobulle « 9 min sur 10 de toutes les minutes ». |

## Étape 3, prototype, tour 2
Avant revue : décisions du tour 1 appliquées au prototype ; API corrigée par voxnode118 (P14, I3 rangement par entrée en file, moyennes sur jours couverts, `coverage`, `agentsByTeam`), données régénérées. Sommes : 312 demi-heures sur 314 justes (2 écarts d'arrondi de moyenne). Constat : l'attente Voxnode est bimodale, réelle (vérifiée appel par appel). Reste connu : « Agent libre » semaine 46 chez Voxnode affiche 0 au lieu de « — » (liste avant le 18/11).

### Prototype, tour 2 : résultats et décisions
Bloquantes : D 3, U 1, A 1, V 2. Sommes simples justes sur Jour, Aujourd'hui, Semaine (A, V, recoupées avec la prod).

| # | Sujet | Qui | Décision |
|---|---|---|---|
| 1 | Total ≠ somme des lignes sur 4 semaines (3 249 contre 3 428) | V, A | **Le Total est toujours la somme des lignes** ; le % du Total = somme / somme. La couverture de chaque plateforme est dite **une fois**, en note sous le bloc 1 (« pertes mesurées : notre serveur 23 j, Voxnode 18 j sur 24 »). (Revient sur la décision du tour 1 de restreindre les comptes du Total.) |
| 2 | Part « agent libre, non distribué » Voxnode fausse sur 4 semaines (21,8 % au lieu de 42,9 %) | V, A | Part calculée sur `listQueued`, « sur `listDays` j » ; catégories null = « — ». |
| 3 | Cellule fusionnée « classement à venir » ; colonnes qui changent avec la plateforme | D | **Mêmes colonnes sur les deux plateformes**, « — » cellule par cellule, raison dans l'infobulle de l'en-tête « Notre serveur ». Plus de texte temporaire ni de masquage (revient sur le tour 1). |
| 4 | Couleur des écarts : seuil, jugements inventés (temps en appel vert), perdus gris | D, U, A | **Par défaut : sans couleur** (règle des conventions tant que le propriétaire n'a pas tranché). Variante « selon la qualité » gardée pour lui, sans sens sur les parts du temps pointé. |
| 5 | Écart d'attente Voxnode toujours « — » | U, A | **Affiché** (règle « pas d'écart sous 10 s » retirée), infobulle « à 10 s près ». |
| 6 | Bloc 3 : part sous la valeur (lignes sur deux étages, confusion avec l'écart) | D, U | Colonne « Part » à côté de chaque nombre d'appels ; une ligne par rangée. |
| 7 | « — » sous chaque valeur quand rien n'est comparable ; sous-titres trop longs | D | `.d` vide ; « sans comparaison : relevés incomplets » dit une fois dans le sous-titre ; couverture dans une note unique. |
| 8 | Sonneries entièrement « — » au bloc 4 | D | Colonnes retirées tant que P4 n'existe pas (l'ancien relevé de la page agent est écarté par le plan). |
| 9 | Libellés : « Mis en file » répété ; signes à décoder ; « Agents libres » des exemples | D, U | Colonne « Appels » sous le groupe Mis en file ; « Agents manquants ou libres, 9 min sur 10 » ; légende « 0 : ni manque ni surplus durable » ; exemples : « Agents libres (nos téléphones) et sans appel (Voxnode) ». |
| 10 | Grille : filets, Dim fermé, cases hors heures, niveau −1 en sombre | D | Filets continus ; colonne fermée étroite grisée ; « — » hors heures ; `--ink-1` à 10 % en sombre. |
| 11 | Détail d'une case : pas d'appels ni de perdus ; « Copier tout » ; « 36 perdus en moins de 5 s » | U, A | Ajoutés ; infobulle du % : « dont N perdus en moins de 5 s, surtout des appels sans attente imposée (prioritaires) ». |
| 12 | Jour fermé ; « Actualisé il y a 0 s » ; téléphone (colonne figée trop large, fenêtres coupées) ; fenêtre Détail des appels (largeurs, note) | D, U | `ui-note` seule ; « à l'instant » ; colonne figée ≈ 140 px ; tableaux de fenêtre de même largeur. |
| 13 | Solde des deux plateformes côte à côte en vue Jour | U | **Rejeté** : la grille « Tout le centre » et le détail de la demi-heure (colonnes Notre serveur, Voxnode, Tout le centre) le donnent ; une colonne de plus déborde. |
| 14 | `coverage.voxnode.list` faux ; deux médianes dans l'API | A | voxnode118. |

## Étape 3, prototype, tour 3
Avant revue : décisions du tour 2 appliquées ; API corrigée (couverture de la liste Voxnode, une seule médiane) ; Total = somme des lignes ; écarts sans couleur par défaut.

### Prototype, tour 3 : résultats et décisions
Bloquantes : V 0, U 1, D 3, A 2 (les deux de l'analyste = P3 et P4 de notre serveur, bloqués par la décision du propriétaire sur la route du serveur SIP). Recoupements : justes partout (V, A), sauf les points ci-dessous.

| # | Sujet | Qui | Décision |
|---|---|---|---|
| 1 | Mesure signée « Agents manquants ou libres, 9 min sur 10 » mal lue ; deux centiles qui ne se répondent pas (+1 et 15 appels « pas assez » sur la même ligne) | U, A, D | **Remplacée** par des mesures que tout le monde lit : **« Manque au pire moment »** (le plus grand nombre de clients en attente au-delà des agents libres, sur une minute) et **« Minutes en manque »** ; « Libres sans client, 9 min sur 10 » devient une mesure séparée du menu. Grille par défaut : Manque au pire moment (moyenne par jour en semaine type). (Revient sur le tour 1 du prototype.) |
| 2 | Parts du bloc 3 à 121 % (deux bases) ; case de semaine type à 112,7 % et diviseurs différents | D, A | **Toutes les parts sur Mis en file** (100 %) ; la part sur les jours où la liste de Voxnode existe (42,9 % sur 10 j) va dans l'infobulle. Un seul diviseur par mesure dans une case, Total = somme des plateformes. |
| 3 | Gris de la grille = gris « fermé » | D | **Colonne du dimanche fermé retirée** de la grille (« dimanche fermé » dans le sous-titre) ; rampe neutre gardée (le violet est réservé au bénéfice, décision des tours 9-10 du plan). |
| 4 | Téléphone : libellés coupés qui deviennent identiques | D | Libellés sur deux lignes sur téléphone seulement. |
| 5 | Fenêtre d'une demi-heure : 12 lignes de jargon sur les agents | D | **Cinq lignes** : clients à servir, en poste, libres, manque au pire moment, minutes en manque ; le reste dans les infobulles ; comparaison à J-7 en écart sous la valeur ; tableaux collés aux bords comme le Dashboard. |
| 6 | Couverture : semaine 45 (5 jours), moment inconnu Voxnode d'avant le 9/11, Total 4 semaines | A, U | Note sous le bloc 1 et sous Semaine par semaine ; moment inconnu Voxnode compté sur ses jours mesurés. Le Total reste la somme des lignes (décision du tour 2). |
| 7 | « dont jamais servis » rangé avec « Autres perdus » | D | Placé dans le groupe « Perdus en attendant un agent ». |
| 8 | Détail des appels : trois découpages des durées | D | Même découpage pour les deux attentes ; « hors heures » en deux lignes « dont ». |
| 9 | Tranches de légende qui changent d'un écran à l'autre | D | Tranches fixes par mesure. |
| 10 | Styles propres à la page (densités, fenêtres) | D | À l'étape 4 : une densité `.ui-table.dense`, `tr.grp`, rampe et légende dans `theme.css` ; une seule mise en page de fenêtre dans `DetailDialog`. |
| 11 | Décrochés par heure d'agent biaisé par la plateforme ; perdus en moins de 5 s ; talkPct de l'API | A | Infobulles ; I7 (décrochés par équipe et plateforme) donnera la plateforme ; talkPct à aligner (voxnode118). |
| 12 | « Sonneries : à venir » | V | **Rejeté** (pas de texte temporaire). |

### Prototype, tour 4 : résultats et décisions
Bloquantes : U 0, D 2, V 1, A 3. Recoupements : justes presque partout (A, V).

| # | Sujet | Qui | Décision |
|---|---|---|---|
| 1 | Voxnode 4 semaines : 4 399 perdus d'avant le 9/11 dans aucune colonne (798 affichés) | A | **« Moment inconnu » = tous les perdus dont le moment n'est pas mesuré, jours non mesurés compris** (5 197) : c'est exactement ce que dit le libellé, et Appels = décrochés + perdus redevient vrai. La note de couverture dit combien de ces jours n'étaient pas mesurés. (Revient sur le point 3 du tour 3 côté API.) |
| 2 | Total du % sur 4 semaines mélange 23 et 18 jours | A | **Gardé** : Total = somme des lignes, % = somme / somme (décision du tour 2) ; c'est l'infobulle qui était fausse, corrigée. |
| 3 | Semaine type : Total d'une case = somme de moyennes sur des jours différents (243,8 au lieu de 202,5) | A | **La semaine type ne compte que les dates où les deux plateformes étaient en service et mesurées** (à partir du 9/11) : un seul diviseur par case, Total = somme. « sur N jours » en sous-titre. Les données anciennes restent dans Le service et Semaine par semaine. |
| 4 | Mesure par défaut du planning : pire moment (une minute) gonfle le besoin | A, U | **Par défaut « Agents manquants, au moins 1 minute sur 10 »** (shortHigh, libellé lu dans le bon sens) ; « Manque au pire moment » (moyenne par jour) et « Minutes en manque » dans le menu et le détail. Fin du débat : ce sont trois chiffres bruts, le menu les propose tous. |
| 5 | Colonnes vides de notre serveur (classement) | D | **Masquées pour notre serveur tant que la donnée n'existe pas**, sans texte ; elles apparaissent quand la donnée arrive. (Décision définitive, après des avis contraires aux tours 1, 2 et 4.) |
| 6 | Détail des appels d'aujourd'hui à moitié vide | D, V | Tranches de l'attente d'un agent coupées à l'heure (fournies) ; l'attente totale n'existe qu'à la journée : le bloc ne s'affiche pas plutôt que d'être vide. |
| 7 | Part Voxnode « non distribué » 21,8 % au lieu de 42,9 % sur 10 j | V | **Gardé** (décision du tour 3 : les parts du bloc somment à 100 %, la part sur les jours mesurables en infobulle) ; disparaît quand les 4 semaines seront couvertes (mi-décembre). |
| 8 | Écarts à J-7 dans la fenêtre d'une demi-heure (+300 %) | A, D | Retirés (le plan exclut la comparaison à la demi-heure). |
| 9 | Total des attentes dans Détail des appels | A | « — » (attentes jamais cumulées). |
| 10 | Numéros masqués sous « moment inconnu » | V | Sous « en attendant un agent ». |
| 11 | Fenêtres : colonnes non alignées entre tableaux ; lignes trop hautes sans écart ; zéro affiché de trois façons ; légende qui se chevauche ; grille de largeur inégale ; téléphone | D | Colonnes fixes communes ; `.d` seulement si un écart existe ; 0 grisé partout dans les tableaux par demi-heure ; bornes « 1 · 2 · 3 à 4 · 5 à 9 · 10 et plus » ; jours de largeur égale ; téléphone : libellé figé coupé avec infobulle. |
| 12 | Détail d'une demi-heure : joignables par plateforme (déplacer des agents) | U | Ajouté (« Joignables » et « En appel », par plateforme). |
| 13 | Voxnode : le manque y vient en partie de leur file ; perdus de notre serveur en moins de 5 s | A | Infobulles. |
| 14 | Colonnes sonneries retirées du bloc 4 | D | **Gardé** : sans donnée, la colonne ne s'affiche pas (même règle que le 5). |

## Étape 3, prototype, tour 5
Avant revue : décisions du tour 4 appliquées ; API corrigée (moment inconnu complet, semaine type sur les dates où les deux plateformes sont mesurées). Mis en file de notre serveur : visible dans l infobulle du % au bloc 1 (colonnes du bloc 3 masquées pour lui tant que le classement manque).

### Prototype, tour 5 : résultats et décisions
**Bloquantes : U 0, D 0, V 0, A 1** (« jamais servis » non coupé à l'heure en direct : vérification demandée à voxnode118, qui affirmait l'inverse). Recoupements justes partout (A, V).

| # | Sujet | Qui | Décision |
|---|---|---|---|
| 1 | Repère visuel dans la vue Jour (demandé à chaque tour par U) | U | **Accepté** : rampe neutre de la grille sur « Perdus » et « Agents manquants » au bloc 2 (même légende) ; Perdus plus en gras. |
| 2 | Libres sans client à côté des manquants (déplacer des agents) | U | Ajouté au bloc 2 (plateforme choisie). |
| 3 | Pauses et déjeuners par équipe en vue Jour | U | Choix d'équipe (Tout le centre · Madagascar · Lamia · Maroc) sur le groupe feuille de présence du bloc 2. |
| 4 | 4 semaines : sous-titre « sans comparaison » mais écarts sur le Total | U, D, A | Aucun écart sur le Total quand une plateforme n'en a pas ; sous-titre retiré, « — » avec infobulle. |
| 5 | « accueil » désigne deux choses | V | Somme nommée **« avant la file (accueil et attente imposée) »** partout ; « message d'accueil » et « attente imposée » dans le détail. |
| 6 | Sous-lignes du bloc 3 répètent leur parent (Voxnode seul) | D | Sous-lignes masquées tant que seul Voxnode est affiché ; précision en infobulle. |
| 7 | Total « attente non mesurée » = « — » alors que c'est un volume | D | Somme (21). |
| 8 | Détail des appels : mise en page (deux répartitions côte à côte), lignes à 0, note | D | Retenu. |
| 9 | Décimales irrégulières (semaine type) ; « au moins 1 min sur 10 » coupé ; groupe de plateforme sur une colonne ; « en cours » en pastille ; « Lun 23 » ; jour fermé en `ui-note` ; contraste de la grille en sombre ; légende de « pire moment » | D | Retenus : une décimale partout pour les moyennes ; libellé « Agents manquants (1 min sur 10) » ; groupe retiré ; pastille `ui-now` ; contraste ≥ 4,5:1 vérifié sur les 5 niveaux. |
| 10 | Téléphone : libellés coupés illisibles | D | Libellés sur deux lignes sous 640 px. |
| 11 | Détail d'une demi-heure : libres sans client, injoignables, durée moyenne en appel | U, A | Ajoutés (7 lignes d'agents au plus). |
| 12 | % de notre serveur comprend les raccrochés en moins de 5 s ; écarts Voxnode sous 10 s | A | Infobulle (gardé : le plan n'exclut rien) ; écart Voxnode sous 10 s affiché « — » avec infobulle « sous la précision ». |
| 13 | Grille par défaut sur Tout le centre presque toute à 0 | U | Par défaut sur la plateforme choisie de la page ; Tout le centre dans le choix. |
| 14 | Infobulles des moyennes (« en moyenne par jour »), « tout le centre n'est pas la somme », liste Voxnode sur la case | V, A | Retenues. |

## Étape 3, prototype, tour 6
Avant revue : décisions du tour 5 appliquées ; « jamais servis » coupé vérifié par voxnode118 (bloquante de l analyste levée : aucun cas ne bascule ces jours-là, mécanisme prouvé par un test) ; appel à cheval sur la coupure rangé (défaut corrigé) ; 0 contre 0 sans écart.

### Prototype, tour 6 : résultats et décisions
**Bloquantes : U 0, D 0, V 1 (corrigée côté API pendant le tour), A 2.** Recoupements justes partout sauf la vue coupée (fichier périmé).

| # | Sujet | Qui | Décision |
|---|---|---|---|
| 1 | Bloc 3 d'aujourd'hui : 276 contre 283 | A, V | `data.js` généré avant la correction V1 de voxnode118 : **régénéré**. |
| 2 | Vue coupée : appels arrivés avant la coupure et entrés en file après, rangés dans la dernière demi-heure | A | **Gardé** : sinon l'appel est compté dans les appels (heure d'appel) et nulle part dans les perdus (heure d'entrée), et Appels = décrochés + perdus ne tient plus. Dit dans l'infobulle de Mis en file en vue coupée. |
| 3 | Perdus en moins de 5 s : rangés différemment selon la plateforme | A | **Pas de seuil ajouté** (le plan n'en invente pas) ; infobulle du % sur les deux plateformes avec le nombre de perdus en moins de 5 s. |
| 4 | Total de « moment inconnu » sans écart parce que notre serveur fait 0 contre 0 | D, A | L'écart du Total se calcule sur la somme ; un 0 contre 0 d'une plateforme ne l'annule pas. |
| 5 | « — » sous chaque valeur sans écart | D | `.d` vide, raison dans l'infobulle. |
| 6 | Deux sélecteurs sans libellé au bloc 2 ; « Tout le centre » à deux sens | D, U | En-tête de groupe « Agents, [plateforme] » ; choix d'équipe « Toutes les équipes » ; « Tout le centre » réservé aux deux plateformes. |
| 7 | Cellules à fond centrées | D | Alignées à droite, même largeur que Perdus. |
| 8 | Libellés « (1 min sur 10) » / « (9 min sur 10) » | D, U | En-têtes courts « Agents manquants », « Libres sans client » ; le sens en phrase dans l'infobulle. |
| 9 | Bloc 3 sans couverture ; semaine type « Agent libre » divisé par des jours sans liste | A, D | Sous-titre « Voxnode · sur N jours » ; case : divisée par les jours où la liste est lue. |
| 10 | Fenêtre d'une demi-heure : libres, manque le plus fort, minutes en manque, plus longue attente, nombre mesuré, appels de J-7 | A, U, D | Ajoutés ; « Total » pour les appels, « Tout le centre » expliqué en infobulle ; durée moyenne en appel seulement pour tout le centre. |
| 11 | Écart des décrochés au bloc 4 alors que le bloc 1 n'en a pas | A | Même règle aux deux blocs. |
| 12 | « Appels » sous Mis en file | U | En-tête « Mis en file ». |
| 13 | Mineures (majuscule à chaque en-tête, « Avant la file » court, casse, légende nommée, ink-1 en sombre, note de couverture en phrases, « Les lundis, 12:00 – 12:30 », volumes arrondis, Sans équipe vide masquée, téléphone `nowrap` et défilement) | D, U, A, V | Retenues. |

**Bilan du prototype après 6 tours** : utilisateur et designer sans bloquante aux tours 5 et 6 ; voxnode118 sans bloquante au tour 5, une au tour 6 corrigée aussitôt ; l'analyste ne trouve plus que des cas de la vue coupée et des fichiers périmés. Le prototype est arrêté après ces corrections ; la suite se vérifie sur la page réelle (étape 5), avec la même revue.

### Retour du propriétaire sur le prototype (30/11)
« C'est pas trop mal. » Décisions :
- **Attente « 9 sur 10 »** : gardée (avec la médiane), raison expliquée au propriétaire.
- **Tous les appels au bloc 2** : ajout d'un groupe « Tous les appels » (Appels, Perdus avant la file) par demi-heure.
- **Rampe grise** : remplacée par une rampe dans les teintes de l'accent du site (indigo), contraste vérifié en clair et sombre. (Revient sur « violet réservé au bénéfice » : le propriétaire juge le gris étranger au code couleur du site.)
- **Passer au développement.**

### Décisions du propriétaire (via voxnode118, 30/11)
- Route en lecture seule du serveur SIP (journal de la file) : **acceptée**, installée et vérifiée. voxnode118 produit P3 (classement des mis en file de notre serveur) et P4 (sonneries par agent et équipe).
- Fuseau UTC forcé dans la configuration : **refusé** (la production est déjà en UTC).
- La copie locale p118 sera supprimée à la fin de la refonte.

## Étape 5, page réelle, tour 1
54 captures de l application (docs/refonte/service/app-shots/), API locale de voxnode118. Constat avant revue : message d erreur générique du proxy (« réglages de téléphonie ») à remplacer. P3/P4 de notre serveur en cours chez voxnode118 (colonnes masquées en attendant).

### Étape 5, tour 1 : retour du propriétaire et passe au pixel près (moi)
Le propriétaire a relevé des défauts visuels que ni les relecteurs ni moi n'avions cherchés (captures réduites, jugement sur les chiffres et la structure) : filets verticaux absents, valeurs mal alignées, survol qui perd le fond, en-têtes incohérents. Passe faite sur captures agrandies x2, tableau par tableau, en clair, sombre, 1440 et 390 :
- survol : les cases de la rampe gardent leur couleur (la règle de survol ne s'applique plus aux cases colorées) ;
- tableaux à groupes : filet vertical entre les groupes, trait sous le nom de groupe arrêté avant le filet (`.grouped`) ;
- colonnes de chiffres de même largeur (`.even`, première colonne fixée) ; carte ajustée du bloc 3 à largeurs fixes ;
- en-têtes : plus de retours à la ligne posés à la main, `text-wrap: balance` ; libellés raccourcis sous leur groupe (« Jamais servis », « Libres sur l'autre plateforme », « Pas assez d'agents ») ;
- noms uniques : « Agents manquants », « Libres sans client » partout, la précision en infobulle ;
- grille : en-tête « Heure » aligné sur les jours, cases séparées d'un liseré ;
- fenêtres : jargon retiré du sous-titre, « Décrochés » et médiane / moyenne dans les deux répartitions, majuscules homogènes, lignes « dont » en retrait ;
- téléphone : tableaux qui défilent au lieu de s'écraser, en-tête de la première colonne rétabli.
`ui:check` sans « ✗ » sur les 4 vues et le Dashboard.

## Étape 5, revue de la page réelle, tour 2 (01/12/2026)

Sources : revue externe (`revue-pixel-tour2.md`, 28 points, « E »), mes relevés (`defauts-moi-tour2.md`, 32 points, « M »), réponses de voxnode118, livraison P3 serveur et P4. Captures x2 : `scratchpad/zoom2/` (4 vues × clair/sombre × 1440/1280/390, et chaque fenêtre avec un navigateur de 2 400 px de haut). Toutes les corrections sont dans le système (`theme.css`, `ModelTable`, `DetailDialog`), sauf les libellés et les données propres à la page.

### Données (voxnode118)
| # | Point | Gravité | Décision |
|---|---|---|---|
| E1 | Le même jour diffère entre Jour et Semaine (5 069 contre 5 768 ; causes 418/0 contre 0/384) | bloquante | **Pas un défaut de la page.** La vue Jour venait du cache de 60 s du proxy, rempli par la production : la clé ne contenait pas l'URL de l'API. voxnode118 a corrigé (clé = md5 de l'URL). Revérifié sur l'API locale : `pilotage?period=today`, `period=day&date=2026-11-30`, `period=week&week=2026-W49` (avec et sans `until`) donnent tous 5 069 / 3 697 / 1 227 et les mêmes causes (`not_distributed` 0, `not_measured` 384). La coupure à 17:30 de la capture venait de la même source. Heure de Paris du contrôleur vérifiée : `Carbon::now('Europe/Paris')` = 21:11 quand la machine (+04) affiche 00:11. |
| E2 | Exemples : « 0 appel » alors que le bloc montre 418 non distribués | bloquante | Conséquence de E1 (le 30/11 local : `not_distributed` = 0, liste lue `listDays` 1). La fenêtre distingue maintenant « Liste de Voxnode non relevée le … » (listDays = 0) de « Aucun appel laissé en file… ». |
| E3 | Décrochés mesurés > Appels dans une case de semaine type | bloquante | Corrigé dans l'API : `realWait.n` = moyenne par date, `nTotal` = total. La page affiche `n`. Les attentes ne comptent plus les dates écartées (`datesLeft`). |
| — | Remarque 10 du tour 2 (« libres surestimés chez nous à cause de la pause automatique ») | — | **Infirmée** par voxnode118 : le 26/11, sur 214 passages pendant 161 pauses automatiques, l'agent n'était libre que 16 fois. Infobulle « agent libre, non distribué » : « presque toujours 0, et c'est réel ». |
| — | P3 serveur et P4 livrés | — | Colonnes de causes de notre serveur affichées (masquées sans donnée). Contrôle : 26/11, 2 607 = 2 036 + 105 + 277 + 110 + 0 + 42 + 37, perdus 107 = 72 + 9 + 18 + 1 + 0 + 0 + 7. Sonneries : Équipes (complètes / refusées pour 100 décrochés chez nous, écart seulement si mêmes jours lus) et fenêtres (par équipe, par demi-heure). `ringsByAgent` non affiché : le plan ne prévoit pas de liste par agent. |
| — | Point d'attention | — | Lamia, 4 semaines : 28,0 sonneries refusées pour 100 décrochés chez nous (Madagascar 0,6). Chiffre affiché tel quel ; à confirmer par voxnode118. |

### Revue externe
| # | Point | Gravité | Décision |
|---|---|---|---|
| E4 | Colonne Total coupée dans « Détail des appels » | bloquante | Corrigé : colonnes communes en % (`lw` 40 %, `cw` 20 %), plus de défilement dans la cellule ; libellé long qui passe à la ligne (`.ui-dlg-* td.l`). |
| E5 | Téléphone : libellés de la fenêtre tronqués et identiques | bloquante | Corrigé : plus d'ellipse, le libellé passe à la ligne sous 900 px. |
| E6 | Message vide collé au bord | bloquante | Corrigé : `.ex > .ui-note` 18 px 20 px, aligné sur le titre. |
| E7 | Colonnes non alignées entre tableaux | importante | Corrigé : même `lw` (variable `--ui-lw`) pour Le service, Jour/Semaine par semaine, Équipes ; en Semaine et 4 semaines, Le service a la même colonne « Agent libre, resté en file » que le tableau du dessous (`ui:check` T10 sans ✗). Fenêtres : colonnes communes (`lw`/`cw`). |
| E8 | Grille sur un seul jour démesurée | importante | Corrigé : jusqu'à 3 jours, colonnes de 140 px et tableau ajusté (`.ui-heat.narrow`). |
| E9 | En-tête de la grille : vide sous les libellés | importante | Corrigé : la sous-ligne d'en-tête n'existe que si une colonne en a une. |
| E10 | Survol perdu sur la colonne figée | importante | Corrigé : la colonne figée prend le fond de survol ; survol seulement avec une souris (`@media (hover: hover)`). |
| E11 | Fenêtre demi-heure : chiffres loin des libellés | importante | Corrigé : tableaux encadrés et ajustés (300 px + 120 px par colonne), même cadre que Détail des appels. |
| E12 | Gras des colonnes de ratio | importante | Règle du Dashboard appliquée (colonne clé en gras : « En % », « Décrochés par heure d'agent ») ; décision commune à prendre, inscrite dans conventions.md §8 (n° 27). |
| E13 | « — » de couleurs différentes | importante | Une seule couleur, celle du Dashboard (couleur du texte) ; décision commune inscrite dans conventions.md §8 (n° 26). |
| E14 | Trois noms pour la même attente | importante | « 9 sur 10 » sous le groupe « Attente d'un agent », « Attente\n9 sur 10 » sous « Mis en file », « Attente d'un agent, 9 sur 10 » dans les fenêtres : le même nom, complété par son groupe. |
| E15 | Total / Tout le centre ; Décrochés mesurés sans total | importante | Infobulle sur l'en-tête « Tout le centre » (pas la somme : solde minute par minute) ; Décrochés mesurés : vrai total. |
| E16 | Comparaison de forme différente | importante | Appels de J-7 sous la valeur (comme les écarts), plus de ligne au milieu. « Manque le plus fort » dans les deux fenêtres. |
| E17 | Rampe illisible en sombre | importante | Paliers sombres à 20 / 32 / 45 / 60 / 74 % (texte 12,2 · 9,6 · 7,4 · 5,4 · 4,8:1) ; un seul gris pour les filets (T1). |
| E18 | Téléphone, bloc 2 : groupes perdus, en-têtes qui se touchent | importante | Corrigé (en-têtes sur deux lignes voulues, `nowrap`, groupes visibles). |
| E19 | Téléphone, colonne figée trop large, pas de signe de défilement | importante | Corrigé : 55 vw au plus, libellé qui passe à la ligne, ombre sur le bord droit (le trait est en `--line`). |
| E20 | Fenêtre des exemples mal composée | importante | « Copier tout » dans l'en-tête de la fenêtre (slot `actions` de DetailDialog), colonnes à leur largeur, en-tête court « Agents libres et sans appel » (précision en infobulle). |
| E21 | Lignes restées grisées après un toucher | importante | Corrigé : survol sous `@media (hover: hover)`. |
| E22 | Accords (« 1 jours », « 0 appels », « du 30 au 30 nov. ») | mineure | Corrigés. « jour-là » : glyphe correct à l'écran, rien à faire. |
| E23 | Survol de la grille indigo et d'épaisseur variable | mineure | Corrigé : 2 px en `--tx-3` partout. |
| E24 | Grille : bord droit ; zéros | mineure | Bord : liseré à droite. Zéros gardés (gris), demande du coordinateur. |
| E25 | Total à moitié comparé | mineure | Rejeté : règle arrêtée (pas d'écart si une plateforme n'est pas mesurée sur toute la période comparée) ; la raison est dans l'infobulle. |
| E26 | Lien de section placé de deux façons | mineure | Corrigé : liens à droite (`.ui-sec-tools`, `margin-left: auto` dans les fenêtres). |
| E27 | Attente imposée dans le tableau de droite | mineure | Déplacée sous l'attente d'un agent (tableau de gauche). |
| E28 | « moyenne de 9, 16, 23 nov. » omet le 2 | mineure | Corrigé : « · 2 nov. écarté (pertes non mesurées) ». |

### Mes relevés
| # | Point | Gravité | Décision |
|---|---|---|---|
| M1 | Bloc 3 vide quand aucune plateforme n'est classée | bloquante | Note « Classement des appels mis en file non mesuré ce jour-là. » au lieu du tableau ; une plateforme sans classement n'a pas de colonnes. |
| M2, M11, M18, M27 | En-têtes coupés au hasard, sur 5 lignes, trop proches | bloquante | Règle du système : `th.w2` en `nowrap`, coupure seulement à « \n » ; libellés raccourcis (« En % », « Agent libre,\nresté en file »). Mesuré par script : aucun en-tête qui dépasse sa colonne, écart ≥ 16 px entre deux en-têtes, deux lignes au plus, à 1440 et 1280. |
| M3 | Gras incohérent | importante | Voir E12 (règle du Dashboard). |
| M4, M8, M13 | « — » noir ; Total des attentes | importante | Couleur : voir E13. Total des attentes : l'API ne donne pas d'attente pour l'ensemble (`fate.all.realWait` = null) et les attentes ne se cumulent pas (plan §4) : « — ». |
| M5 | Libellés qui répètent les filtres | importante | « Appels » sous Mis en file ; groupes « Agents » et « Équipes » ; sous-titre de plateforme retiré. |
| M6 | Mêmes données, noms différents | importante | « En appel / En pause / En déjeuner » sous « Part du temps pointé ». |
| M7, M31 | Titres de blocs et liens inégaux | importante | Même gabarit : titre, sous-titre, outils et lien à droite. |
| M9 | Légende « Perdus, agents manquants » | mineure | « Perdus et agents manquants : ». |
| M10 | Hauteur des lignes du bloc 2 | mineure | Normal (pas d'écart dans ce bloc) ; hauteurs égales dans chaque tableau (53 et 37 px, mesurées). |
| M12 | « vs … » sans écart en 4 semaines | importante | Le sous-titre ne dit « vs … » que s'il y a au moins un écart. |
| M14 | Paragraphes d'aide sous les tableaux | importante | Couverture en sous-ligne discrète de la plateforme ou de la semaine (« pertes : 18 j sur 24 », « 5 j sur 6 »), détail en infobulle. |
| M15 | Colonnes de Semaine par semaine décalées | importante | Voir E7 (T10 sans ✗). |
| M16 | Semaine type : bord droit, filets | mineure | Liseré à droite ; « Heure » à gauche, jours centrés : voulu pour des cases. |
| M17 | Trois sélecteurs Écart / Valeur | importante | Un seul, dans Le service, comme le Dashboard (Jour par jour) ; il règle tous les blocs. |
| M19 | Paliers sombres proches du fond | importante | Voir E17. |
| M20, M21 | Téléphone, blocs 1 et 2 | importante | Voir E19, E18. |
| M22 | Recherche coupée | — | Concerne tout le site : noté pour l'harmonisation, pas traité ici. |
| M23 | Filet manquant devant le premier groupe | bloquante | ModelTable pose `.gs` sur le premier groupe aussi. |
| M24 | Soulignement mal aligné | bloquante | Décision du propriétaire : bordure basse pleine, d'un filet à l'autre. |
| M25 | Retraits asymétriques | bloquante | Un seul jeu de variables (`--cell-x`, `--edge-x`, `--sep-x`, `--group-x`), même espace de chaque côté d'un filet ; retraits propres à Service.vue supprimés. |
| M26 | Filet invisible sous les cases colorées | importante | Case colorée : 1 px du fond en bas. |
| M28 | Zéros non grisés (« 0,0 % ») | importante | Règle étendue à tous les formats (%, s, h), et à la colonne Part. |
| M29 | Libellé 2 px plus bas que la valeur | importante | `td.l` en `line-height: 19px` (celle de `.v`). |
| M30 | Trois gabarits de section dans la fenêtre | importante | Un seul : titre, tableau encadré ajusté, même x. |
| M32 | Deux tableaux côte à côte : colonnes et hauteurs différentes | importante | Colonnes : corrigé (mêmes largeurs). Hauteurs : rejeté, elles dépendent du nombre de lignes ; égaliser ajouterait des lignes vides. |

### Contrôles
- `ui:check` sur `/service`, `?date=2026-11-26`, `?date=2026-11-26&pf=voxnode`, `?date=2026-11-29`, `?period=week`, `?period=weeks` : **aucun ✗**, en clair et en sombre.
- « ⚠ à regarder », vérifiés sur découpe :
  - « Semaine du 30 novembre » et « 2 nov. – 29 nov. » en 14 px : libellé du choix de période (kit, même taille que « Décembre 2026 » du Dashboard) ;
  - « en cours » en 11 px : pastille `ui-now` du thème.
- Dashboard et Live : alertes de zéros et de « — » notées dans conventions.md §8 (n° 29), pages non touchées.

### Règles « Zoom » (regles-pixel.md), mesurées sur découpes x2
| Règle | Mesure |
|---|---|
| T5 | Coupures voulues seulement (« Perdus / avant la file », « Agent / libre »…), script : 0 en-tête qui dépasse, écart minimal 16 px, 2 lignes au plus. |
| T11 | Survol (captures *-hover) : fond coloré gardé sur les cases de rampe, colonne figée au fond de survol. |
| T12 | Retraits mesurés dans le DOM, vue Jour : 3 combinaisons seulement (20/9, 9/9, 9/20) ; 9 px de chaque côté de chaque filet. |
| T13 | Bloc 2, Perdus 08:00 (palier 1) / 08:30 (palier 3) : 1 px du fond entre les deux cases, visible à x2. |
| T14 | Gras : ligne Total et colonne clé seulement (En %, Décrochés par heure d'agent), comme Bénéfice au Dashboard. |
| P1 | Titres de blocs au même x (ui:check), sous-titre puis outils à droite dans les 5 blocs. |
| P2 | Fenêtres demi-heure, case, Détail des appels : titres de partie au même x (20 px), tableaux encadrés, mêmes colonnes. |
| P3 | Plus de répétition de filtre ni de colonne au nom de son groupe (bloc 2 : « Appels » sous « Mis en file »). |
| P4 | Plus de paragraphe sous un tableau, sauf la note de Détail des appels (une phrase) et la légende de la rampe. |
| P5 | Jour fermé : note ; bloc 3 sans classement : note ; exemples : « liste non relevée » ou « aucun appel ». |
| P6 | 390 px : libellés figés à la ligne, ombre de défilement, en-têtes séparés. |
| P7 | Rampe : contraste ≥ 4,5:1 sur chaque palier (clair 14,7 · 12,2 · 9,0 · 5,9 · 6,2 ; sombre 12,2 · 9,6 · 7,4 · 5,4 · 4,8) ; lignes : un seul gris, identique au Dashboard au pixel (clair 237,239,242 ; sombre 32,36,43 ; sous l'en-tête 225,228,232 / 42,47,55). |

### Tour 2, suite (01/12)
| # | Point | Gravité | Décision |
|---|---|---|---|
| C1 | Bloc 1 : « Agent libre, resté en file » répétait le chiffre du bloc Appels mis en file | importante | Retiré. Alignement par un début de colonnes commun : Le service et Jour/Semaine par semaine ont la même première colonne (`--ui-lw`) et les mêmes colonnes fixes (`--ui-cw` : 100 px, 86 px sous 1 320 px) ; la colonne en plus est à la fin ; les cartes suivent leur contenu en Semaine et 4 semaines. T10 sans ✗. |
| C2 | Lamia : 28 sonneries refusées pour 100 décrochés | — | Confirmé par voxnode118 : presque tout vient de deux postes du 3 au 9/11 (avant la pause automatique) ; aujourd'hui 124 refus sur 126 viennent d'un agent dont le navigateur refuse le micro. Un taux d'équipe cache donc un ou deux postes : fenêtre « Sonneries sans réponse » au clic sur une ligne d'Équipes (agents du plus au moins sonné, Total en tête, période seulement : `ringsByAgent` n'a pas de détail par jour). Lamia, 4 semaines : prepose982 1 797 refus sur 3 132. Infobulle « refusées » factuelle, sans date ; pas de note « avant le 10/11 » (texte temporaire interdit). |

`ui:check` sur les 6 vues : aucun ✗. Captures : `zoom2/week-*`, `zoom2/weeks-*` (1440, 1280, 390, clair et sombre), `zoom2/rings-1440-clair`, `rings-1440-sombre`, `rings-390-clair`.

## Étape 5, tour 4 (01/12/2026) : corrections du tri (tri-tour4.md)

**Contrôle automatique** : `ui:check` sans aucun ✗ sur /service, ?date=2026-11-26, ?period=week, ?period=weeks, ?period=week&week=2026-W48, ?date=2026-11-29, et deux vues de plus pour les rejetés (?date=2026-10-15, ?period=week&week=2026-W42), en clair et en sombre. Avant les corrections : 34 ✗ sur 5 vues (en-têtes sur 3 et 4 lignes, colonne fantôme, rangées de hauteurs différentes, chiffres centrés dans la grille). Dashboard, Quality, Live revérifiés après les changements du kit : Quality sans ✗ ; Dashboard et Live, seulement les alertes déjà notées (conventions.md §8 n° 29) et des tableaux propres à Live, que ces changements ne touchent pas.

**Relecture au zoom : NON FAITE.** Pendant ce tour, le `composer dev` du propriétaire tournait (public/hot → Vite). Vite affichait par-dessus chaque page une erreur wayfinder venue de `app/Http/Controllers/PhonenumberController.php`, modifié en dehors de ce travail (« Cannot use App\Support\PhoneNumber as PhoneNumber »). Les captures de `ui:shots` sont donc couvertes par cette erreur, et certaines échouent parce que le rechargement à chaud remonte la page. Aucune ligne ci-dessous n'est cochée « vérifiée au zoom » : il faut refaire les captures r5 une fois ce fichier corrigé.

| # | Décision | Fait | Mesure |
|---|---|---|---|
| 1 | Colonne fantôme | Bloc 1 et Jour/Semaine par semaine aux mêmes colonnes, sans « Agent libre » | ui:check : plus de « colonne vide » (n° 11) ; T10 sans ✗ |
| 2 | En-têtes ≤ 2 lignes | Sous-ligne « 1 min sur 10 » / « 9 min sur 10 » ; « Agent sonné / ou libre » (Voxnode : « Agent libre »), « Libres sur / l'autre », « Pas assez / d'agents » ; 1 ou 2 mots insécables (ModelTable) ; largeur par colonne (`w`) pour « Moment inconnu » (120 px) et les colonnes courtes du bloc 2 ; fenêtre des exemples « Agents libres / sans appel » | ui:check : 0 en-tête sur plus de 2 lignes, 0 en-tête décalé |
| 3 | « Perdus avant la file » | Bloc 2 et fenêtres. Bloc 1 : « Avant la file » sous le groupe « Autres perdus » (P3 : pas de colonne qui répète son groupe) | — |
| 4 | Groupes du bloc 2 | « Manque et surplus », « Agents présents » (moyenne en infobulle) | — |
| 5 | Semaine en cours | Grille pleine largeur, une colonne par jour ouvré de la semaine, jours à venir « — », sous-titre au gabarit commun | ui:check sur ?period=week sans ✗ |
| 6 | Grille | Chiffres et en-têtes à droite, filet `--line` entre les jours, même case que le bloc 2 (theme.css) | ui:check : plus de « chiffre centré » |
| 7 | Fenêtres | Une largeur par fenêtre (`tw` : 330 + 106 px × colonnes du plus large) ; seconde ligne réservée partout (ModelTable) ; écart J-7 sur toutes les rangées ; « Tout le centre » ; un seul retrait (« dont ») ; attente imposée en section | zoom non fait |
| 8 | Jour fermé | « Détail des appels » masqué sans appel ; plus de sous-titre de groupe dans les fenêtres | ui:check ?date=2026-11-29 sans ✗ |
| 9 | Sans donnée | Demi-heure sans appel ni relevé : « — » partout (bloc 2 et grille) ; aujourd'hui avant l'ouverture : « Service pas encore ouvert : ouverture à … » | — |
| 10 | Comparaisons | Colonne sans comparaison : seconde ligne vide ; un seul « — » ; « vs les mêmes jours… (N j) » ; Total des décrochés d'Équipes comparé ; Voxnode « 0 s » ; bloc 3 : écart en points sous la Part | — |
| 11 | Écart / Valeur comparée | Dans l'en-tête de la page | — |
| 12 | Total du bloc 1 | % des mis en file sur les jours mesurés des deux plateformes, « sur N jours » | — |
| 13 | Sonneries | Groupe « Sonneries pour 100 décrochés chez nous ». Total recalculé : 126 / 2 556 = **4,9 juste** (le 5,4 attendu mélangeait les décrochés des deux plateformes) | 30/11, 17:30 |
| 14 | Exemples Voxnode | « Liste de Voxnode non relevée pour N appels » ; « dont 1 perdu », « aucun perdu » | — |
| 15 | Première sonnerie | Infobulle « dont N pendant la première sonnerie » (Voxnode : « distribués aussitôt, 10 s de file au plus ») | — |
| 16 | Fenêtre d'une demi-heure | Lien « Les N appels perdus » filtré sur la demi-heure (`time_from`/`time_to` ajoutés à /calls ; l'ancien lien `date_from` était ignoré par la page Appels) ; « Téléphone en pause, 9 min sur 10 » ; « pointés sans téléphone » non livré (plan.md §8) ; infobulle « N appels non mesurés » sur l'heure | — |
| 17 | Agent libre | Grille = moyenne simple (comme la fenêtre) ; infobulle « non distribué : sur N j (liste lue) » ; part du sous-total Voxnode sur la même base ; `freePartial` dans pfFacts ; couverture pour les deux plateformes | — |
| 18 | Précisions | Voxnode à 10 s près dans Détail des appels ; parts sur valeurs arrondies ; une décimale pour les sonneries par jour ; « Manque au pire moment » et « Minutes en manque » au même format dans la grille et la fenêtre | — |
| 19 | Divers | « — » dans Part ; « Total » ; colonne des libellés du bloc 3 à 310 px (à mesurer au zoom) ; « 23 j sur 24 » insécable ; fondu à droite (ModelTable, `.ui-twrap.more`) ; sélecteurs de l'en-tête à 34 px (`.ui-head .ui-seg`) ; sombre : `--bg-total` #181b22, palier 1 à 26 % ; Sans équipe sans rapport ; X3 | N15 : le contrôle P8 ne l'avait pas vu (29 contre 34 px) |
| — | Rejetés | Bloc « Appels rejetés », /rejected-calls → /service, glossaire §5 | ui:check ?date=2026-10-15 et W42 sans ✗ |

Revue externe de ce tour : pas lancée (il faut d'abord la relecture au zoom).

### Tour 4, contrôle ui:check (01/12)
- « Heure » (Demi-heure par demi-heure) touchait son filet : 1re colonne à 72 px (texte + retraits ; à 92 px, « Agent sonné ou libre » touchait à son tour).
- Écart « 0,0 pt » sous une Part de 0,0 % : règle A14 (0 contre 0 → « — ») appliquée dans ModelTable à toute case dont la valeur et la comparaison sont nulles au format affiché.
- Équipes : groupe renommé « Sonneries / 100 décrochés » (notation « App. / 100 aff. » du Dashboard), « chez nous » passe dans l'infobulle ; ui:check des 7 vues de Service sans ✗.

## Étape 5, tour 5 (01/12/2026) : corrections des revues (revue-tour5.md)

Sources : N = premier relecteur (11 remarques), D = designer (10), A = analyste (11), O = utilisateur (12) ; C = contrôles signalés par le coordinateur (ui:check ouvre maintenant les fenêtres). Décisions déjà prises respectées : tri-tour3, tri-tour4.

**Contrôle automatique** : `ui:check` sans aucun ✗ sur les 7 vues (/service, ?date=2026-11-26, ?period=week, ?period=weeks, ?period=week&week=2026-W48, ?date=2026-11-29, ?date=2026-10-15), fenêtres comprises, en clair et en sombre ; aussi sans ✗ sur ?period=week&week=2026-W42 et ?period=weeks&end=2026-W42 (rejetés sur plusieurs jours, anomalie et « sans assignation » présentes). Avant ce tour : 5 ✗ (C1, C2), puis 21 ✗ en cours de tour (en-têtes de la fenêtre des numéros), tous corrigés. Autres pages refaites (Dashboard, Quality, Live, Calls, Phonenumbers, AgentAlerts, Suppliers) relancées après les changements du kit : aucun nouveau ✗ (Dashboard et Live : alertes déjà notées, identiques avec et sans le changement de `line-height`, vérifié en A/B ; Blacklist en cours de modification par une autre session, erreur de chargement Vite sans rapport).
**Captures** : `scratchpad/r7` (1440 et 390, clair et sombre, toutes les fenêtres ; plus W42 et 16/10 en clair), tuiles relues en pleine résolution pour chaque correction ci-dessous.

| # | Décision | Raison ou mesure |
|---|---|---|
| N1 (bloquante) | Corrigé | `RejectedCallAnalyzer::classify` renvoie l'assignation qui date le rejet ; un numéro prend la fin, la company et la source de l'assignation qui précède **son dernier rejet** de la période ; chaque appel de la liste, celles de l'assignation qui le précède. Mesure 15/10 : 0 numéro sur 77 avec une fin postérieure à son dernier rejet (15 avant), 0 appel sur 142 avec une fin postérieure à l'appel. 08 93 04 06 82 : fin 15 oct. 00:02 (au lieu de 19:31), réassigné le 15 oct. à 18:20 (infobulle). |
| N2 | Corrigé | Délai depuis la dernière fin d'assignation quel que soit le jour (plus de recherche limitée à 7 jours). Tranches : moins de 15 min · 15 min à 1 h · 1 h à 8 h · 8 h à 24 h · plus d'un jour ; « Sans assignation » (aucune fin dans l'historique) et l'anomalie à part, seulement s'il y en a. Fenêtre du Total : 12 tranches + 2 raisons. 15/10 : 10 + 14 + 48 + 40 + 30 + 0 = 142 ; 08 91 24 49 57 (fin 14 oct. 00:58) : ses 4 rejets en « Plus d'un jour » (tuile full__r4c2). Glossaire §5 mis à jour. |
| N3 | Corrigé | La règle « plateformes présentes tous les jours » devient « même répartition des plateformes des deux côtés, sans jour partiel » (`pfSig`). 15/10 : Voxnode 3 127 −29,9 % et 2 214 −30,4 %, comme le Total ; notre serveur 0 / « — » (tuile full__r0c0). |
| N4 | Rejeté en partie | Pas de « +8 » : la convention du Dashboard ne donne pas d'écart sur une base nulle (Dashboard.vue, `variation`), et ce serait le seul écart absolu dans une colonne d'écarts en %. Pris : infobulle « Aucun rejet jeudi 8 octobre : pas d'écart en % », et « 0 » sous la valeur en mode Valeur comparée (A6, O7). |
| N5 | Corrigé | Listes d'appels par ModelTable : cases sur une ligne, défilement en largeur avec Heure figée et fondu à droite (classe `.roll` du kit pour les fenêtres). 390 px, fenêtre d'un numéro : numéros sur une ligne, rangées toutes à 38 px (76 px x2), fondu visible. Le « Oui, depuis le … » est devenu « Premier appel » : « 13 oct. » ou « Nouveau ». |
| N6 | Corrigé | Total d'un jour : « Depuis la fin de l'assignation » et « Appelant » côte à côte (`ui-dlg-cols`), 432 px chacun, la liste des appels sous les deux, 889 px, mêmes bords (mesuré sur la capture x2 : 42→907 et 957→1820, liste 42→1820). Plusieurs jours : trois tableaux empilés à la même largeur (`uniform`). |
| N7 | Corrigé | Plus de `\n` forcé dans les tranches : insécables seulement dans « 15 min », « 1 h »… ; un en-tête ne passe à la ligne que s'il ne tient pas (« Moins de / 15 min », « Plus / d'un jour » à 96 px ; « 15 min à 1 h », « 1 h à 8 h », « 8 h à 24 h » sur une ligne). « Sans / assignation » et « Assigné / (anomalie) » gardent une coupure voulue : deux mots qui ne tiennent pas dans la colonne. Mêmes coupures dans le bloc et dans la fenêtre des numéros (tuiles full__r3c2 et dlg-rjnums__r0c1). |
| N8 | Corrigé | « < 1 min » ; année ajoutée quand elle diffère de la période (« 5 févr. 2025 ») ; plus de texte dans la colonne des délais : « — » avec la raison en infobulle (sans assignation), « Assigné » seulement pour l'anomalie. |
| N9 | Corrigé | L'API renvoie `last_at` (dernier rejet enregistré). 26/11 : « Aucun rejet enregistré depuis le 19 oct. à 21:28. » au lieu de « Aucun appel rejeté » (tuile 11-26 full__r4c0). |
| N10 | Corrigé | Vue Jour : « pertes non mesurées » à la place de « 0 j sur 1 » ; « N j sur M » gardé pour Semaine et 4 semaines. |
| N11 | Corrigé en partie | La bascule Écart / Valeur comparée n'apparaît pas sur un jour fermé ni avant l'ouverture (tuile 11-29 full__r0c1). Rejeté : un message pour l'absence du bloc Rejetés le dimanche ; le jour fermé n'affiche que la note « Service fermé », comme pour tous les autres blocs. |
| D1 (bloquante) | Corrigé | = N5. Fenêtre des numéros à 390 px : même tableau que le bloc, qui défile (`.roll`) ; colonne figée de 165 px, numéro et « Vantage Conseil · Mehdi » chacun sur une ligne (tuile dlg-rjnums__r0c0 390). |
| D2 | Corrigé | Rangée Total en tête de la fenêtre des numéros ; colonnes de chiffres égales (88 px), Fin de l'assignation 120 px ; la fenêtre s'élargit jusqu'à 1 320 px (`DetailDialog wide`). Mesuré : en-têtes de tranches coupés comme dans le bloc. |
| D3 | Corrigé | = N6. Colonne des libellés sans en-tête, section titrée « Depuis la fin de l'assignation » ; « Rejetés » ne nomme plus des délais. |
| D4 | Corrigé | = N8 et A8. Colonne des délais : seulement des durées ou « — ». |
| D5 | Corrigé | Listes d'appels par ModelTable (contrôle T7 de ui:check : sans ✗ sur rjall et rjnum). Système : toutes les cases d'un `.ui-table` à 19 px de hauteur de ligne (corrige aussi C2). |
| D6 | Corrigé | Un seul libellé : « Depuis la fin de l'assignation » (groupe, section, colonne de la liste), « Fin de l'assignation » pour la date. |
| D7 | Corrigé | = N7. |
| D8 | Corrigé | Vue Jour : « 16:05 » pour le jour affiché, « 14 oct. 00:58 » pour un autre jour. Fenêtre d'un numéro : « fin de l'assignation le jeudi 15 octobre à 16:05, réassigné le vendredi 16 octobre à 10:53 » dans le sous-titre. |
| D9 | Corrigé | « Aucun appel rejeté (jeudi 19 novembre : N). », ou « Aucun appel rejeté. » si les deux valent 0 ; sous-titre au gabarit commun. |
| D10 | Corrigé | DayStepper (kit) : libellé à 200 px au moins. Bord droit du navigateur au même x avec « Jeudi 15 octobre » et « Dimanche 29 novembre » (373 px sur les tuiles r0c1, x2). |
| A1 (bloquante) | Corrigé | = N1 (serviceCalls compris). Pas de test automatique : la vérification dépend des données ; la mesure est faite (0 / 77, 0 / 142). |
| A2 | Corrigé | Libellé aligné sur le calcul, sans changer le calcul (le même que l'ancienne page et le glossaire) : « Connu » / « Nouveau », infobulle « il avait déjà appelé chez nous avant ce rejet (au moins un appel reçu, décroché ou non) ». Glossaire §5. |
| A3 | Corrigé | Fenêtre du Total : tableau « Appelant » (Appels, Part, écarts). 15/10 : Connu 75, 52,8 %, −9,9 pt (62,7 % le 8/10) ; Nouveau 67, 47,2 %, +9,9 pt. Bloc : part en infobulle des cases du Total. |
| A4 | Corrigé en partie | plan.md §9 corrigé : aucun rejet avant 12:01 le 15/10 ni avant 11:17 le 08/10 en base locale ; le −44,3 % compare deux demi-journées. **Ouvert** : revue sur une journée complète de production (table locale arrêtée au 19/10). |
| A5 | Corrigé | = N5. |
| A6 | Corrigé | = N4 (infobulle). |
| A7 | Corrigé | Écart en points sous chaque Part (valeurs affichées), « · vs jeudi 8 octobre » au sous-titre des trois fenêtres. |
| A8 | Corrigé | = N8. |
| A9 | Corrigé | Numéro inconnu de 118dash (phonenumber_id NULL) : regroupé par numéro appelé (clé `to:+33…`), affiché « 08 91 24 28 85 », infobulle « numéro inconnu de 118dash », sa fenêtre liste ses appels (16/10 vérifié). |
| A10 | Corrigé | Jour par jour de la fenêtre du Total : chaque jour mène à sa vue Jour (fenêtre fermée). |
| A11 | Corrigé | Aujourd'hui : « de 08:00 à 17:30 » ; semaine en cours : « de 08:00 à 20:00, aujourd'hui jusqu'à … ». |
| O1 | Corrigé | Semaine en cours avant l'ouverture du jour : PilotageController coupe la semaine d'avant à l'ouverture et retire aujourd'hui des deux côtés. Mesure (1/12, 00:20) : Total 5 069 −12,2 % contre 5 775 (lun. 23), sous-titre « vs lundi 23 novembre », Jour par jour sans « Mar 1 », grille « — » pour mardi (tuile period-week full__r0c0). |
| O2 | Corrigé | = N5. |
| O3 | Corrigé | Fenêtre d'un numéro : lien « Fiche du numéro › » (/phonenumbers?numero=id), fin de l'assignation et réassignation datées dans le sous-titre ; dans le bloc, en infobulle de la Fin (« réassigné le … » ou « pas réassigné depuis »). Aucun statut nouveau. |
| O4 | Vérifié, ouvert à ≤ 1 320 px | L'en-tête est déjà collé à 1440 : mesuré avec la rangée 15:30 au milieu de l'écran, groupe à 56 px (sous la barre du haut), en-têtes à 90 px (capture sticky-1440). Les captures pleine page ne le montrent pas. À 1280 et sur téléphone, le tableau défile en largeur (min. 1 150 px) et le CSS ne permet pas un en-tête collé dans un cadre qui défile : **ouvert**. |
| O5 | Corrigé | Groupe « Sonneries / 100 décrochés chez nous » (notation du Dashboard), colonnes à 124 px pour qu'il tienne. |
| O6 | Corrigé | « < 0,1 » en noir quand un taux de sonneries est > 0 et s'arrondit à 0 (26/11 : Refusées du Total). Même règle dans la fenêtre d'une case. |
| O7 | Corrigé | = N4. |
| O8 | Corrigé | = D3 et A8. |
| O9 | Corrigé | = D2. |
| O10 | Corrigé | « Durée moyenne en appel » n'apparaît que si l'API la livre ; point ouvert noté dans plan.md §8 (question pour voxnode118, à poser par le coordinateur). |
| O11 | Corrigé en partie | = N10. Rejeté : masquer la rangée d'une plateforme sans appel. Un 0 est un fait (panne, plateforme pas encore en service) ; le tableau garde la même forme tous les jours. |
| O12 | Corrigé | « de 08:00 à 20:00 ». |
| C1 | Corrigé | Fenêtre d'une demi-heure : « Sonneries / complètes », « Sonneries / refusées » sur deux lignes voulues ; ModelTable passe en en-têtes sur deux lignes dès qu'un libellé a une coupure. |
| C2 | Corrigé | Fenêtre des exemples, rangée « 08:04:16 » : même ligne de base (C2 = D5, règle du système). |

**Ouverts** : A4 (revue sur une journée complète de production), O4 à ≤ 1 320 px, O10 (donnée de voxnode118), filtre source / company / provider des rejetés (propriétaire, plan §9). Les captures se font avant l'ouverture : la vue « aujourd'hui en cours » est à refaire en journée.

## Étape 5, tour 6 (01/12/2026) : corrections des revues (revue-tour6.md)

Sources : D = designer (1 bloquante, 3 importantes, 6 mineures), O = utilisateur (0, 2, 6), N = relecteur neuf (0, 2, 9), A = analyste (0, 1, 2). Décisions déjà prises respectées : tri-tour4, tour 5.

**Contrôle automatique** : `ui:check` sur les 8 vues (/service, ?date=2026-11-26, ?period=week, ?period=weeks, W48, W42, ?date=2026-11-29, ?date=2026-10-15), fenêtres comprises, clair et sombre : 1 ✗ au premier passage (sous-ligne « 237 numéros · 649 appelants » coupée, W42, corrigée), puis **0 ✗**. Au dernier passage complet, 1 ✗ intermittent sur W42 en sombre (« Le service », rangée Total : lignes de base décalées de 3 px), absent des 4 relances suivantes de la même vue : ce bloc n'a pas changé à ce tour, le contrôle a sans doute mesuré pendant un rechargement. **À surveiller**, pas reproduit. Dernier passage complet (après D6 dans Détail des appels) : **0 ✗** sur les 8 vues. Kit (DetailDialog : `white-space: pre-line` du sous-titre ; theme.css : légende sur téléphone) : `ui:check -- / /live /quality /calls /brands/requests` donne les mêmes 14 ✗ avec et sans ces changements (comparaison A/B, Dashboard et Live, alertes déjà notées) ; Quality, Calls et BrandRequests : 0 ✗.
**Captures** : `scratchpad/r8` (1440 et 390, clair et sombre, toutes les fenêtres), tuiles relues en pleine résolution pour chaque correction (mesures x2 ci-dessous).

| # | Décision | Raison ou mesure |
|---|---|---|
| D1 (bloquante) | Corrigé | Le lien « Exemples d'appels non distribués chez Voxnode » n'apparaît que si Voxnode a un classement sur la période et que sa liste a été lue au moins un jour (`listDays > 0`). Dans la fenêtre, un jour sans classement Voxnode affiche « Liste de Voxnode non relevée ce jour-là. », jamais « Aucun ». 15/10 et W42 : lien absent (tuiles 10-15 full__r0c0, W42 full__r1c0). |
| D2 | Corrigé | Liste des appels d'un numéro à 100 % de son cadre (`.rj-list`), et sous-titre raccourci (D5) : la fenêtre n'est plus élargie par son texte. 15/10, 08 93 04 06 26 : fenêtre de 1 284 px (x2, contre 1 876 avant), tableau 42→1 242 dans un cadre 42→1 244, filets d'un bord à l'autre. W42 : idem (1 348 px). |
| D3 | Corrigé | Rangée Total (même style) en tête de « Appelant » et de « Jour par jour ». 15/10 : les deux Total à y = 378 (x2), Connu en face de la première tranche. |
| D4 | Corrigé | Plateforme choisie sans appel ni relevé ce jour-là : note « Aucun appel sur notre serveur ce jour-là. » au lieu de 24 rangées de « — » ; filtre d'équipe masqué avec elle. Sans le groupe « Client resté en file », toutes les colonnes de chiffres se partagent la largeur à parts égales (plus de largeurs fixes pour certaines). Légendes masquées quand aucune case n'est colorée. |
| D5 | Corrigé | Fenêtre d'un numéro : plus de « vs … » ; sous-titre sur deux lignes (`\n`, kit DetailDialog) : « Next Tel · Mehdi · jeudi 15 octobre » / « Fin de l'assignation : jeudi 15 octobre à 16:05 · réassigné le vendredi 16 octobre à 10:53 » (dates insécables) ; titre de section « Les 8 appels » (« L'appel » pour un seul). 390 : la seconde ligne passe à la ligne après « · », jamais dans une date. |
| D6 | Corrigé | Une seule écriture des tranches, unité des deux côtés : « 5 min à 10 min », « 1 h à 2 h », « 8 h à 24 h » dans la fenêtre comme dans le bloc ; même règle dans Détail des appels (« 5 s à 10 s », « 1 min à 2 min »). |
| D7 | Corrigé | Même composition sur un jour et sur plusieurs : « Depuis la fin de l'assignation » à gauche, « Appelant » à droite, et dessous à droite « Jour par jour » (plusieurs jours) ; la liste des appels sous les deux (un jour). Largeurs : 952 et 936 px (15/10 et W42), au lieu de 932 et 690. Sous-titre au format de l'en-tête et de « vs » : « semaine du 12 octobre · vs semaine du 5 octobre » ; même nom de période dans Détail des appels et Sonneries. |
| D8 | Rejeté | Colonne des libellés du bloc Rejetés gardée à 190 px : à `--ui-lw` (150 px), « Vantage Conseil · Mehdi » passe à la ligne sur certaines rangées seulement, ce qui donne des rangées de hauteurs différentes (T17) ou un texte coupé. Exception écrite ici : les colonnes n'étant pas les mêmes, T10 ne s'applique pas. |
| D9 | Corrigé | « vs jeudi 8 octobre » insécable en entier (vsOf) ; 390 : le sous-titre passe à la ligne avant « vs », jamais dans la date (tuile 10-15 390 full__r1c0). |
| D10 | Corrigé en partie | Rangée Total ajoutée (D3) et écart J-7 (A3). Rejeté : le chevron. Dans toute la page, une rangée qui ouvre quelque chose (Jour par jour, demi-heures, équipes, numéros) se signale par le survol et le curseur, sans chevron ; le « › » est réservé aux liens de titre de bloc. |
| O1 | Corrigé | Liste jamais lue (`listDays = 0`) : « non distribué » non mesuré (« — » dans Appels et Part, infobulle « Liste de Voxnode non relevée … »), dans le bloc, la grille et le bloc 2 (qcFree). Constaté en plus : le 30/11, l'API donne `listDays = 1` alors que 384 appels Voxnode sont « Agents non mesurés » faute de liste ; règle ajoutée : chez Voxnode, pas d'écart sur « Agent libre, client resté en file » et « dont agent libre, non distribué » quand une des deux périodes a des Agents non mesurés (infobulle avec les deux nombres). Semaine en cours : plus de « −34,4 pt » (capture period-week card2). **Question pour voxnode118 (coordinateur)** : `listDays` compte-t-il un jour où la liste n'a été lue qu'une partie de la journée ? |
| O2 | Corrigé | = D1. |
| O3 | Corrigé | Jour par jour n'apparaît pas tant qu'un seul jour est commencé (sa rangée répéterait le bloc Le service) ; gardé si un jour fermé a sa note. Semaine en cours, mardi avant l'ouverture : bloc absent. |
| O4 | Corrigé en partie | L'API donne `other_ends` (autres fins d'assignation qui datent des rejets d'un numéro). Infobulle de la Fin : « autre fin qui date des rejets de ce numéro : mercredi 14 octobre à 21:41 » (08 93 04 06 48, seul cas le 15/10 ; 08 93 04 05 50 n'en a pas : son rejet de 19:55 suit bien la fin de 11:55). Chaque appel de la fenêtre du numéro a déjà sa fin en infobulle. Rejeté : une sous-ligne dans la case, la seconde ligne étant réservée aux écarts. |
| O5 | Corrigé | « Rejetés » dans tous les tableaux de la fenêtre du Total ; « Premier appel » garde son nom, avec l'infobulle de Connu reprise du bloc. |
| O6 | Corrigé | « Répétitions » devient « Rappels réunis », infobulle : appels du même appelant au même numéro à moins de 5 min, relances de l'opérateur ou rappels du client (on ne peut pas les distinguer). |
| O7 | Corrigé | « Sans équipe » : « — » aussi dans les sonneries, infobulle « Sans rapport » avec les nombres bruts (tuile weeks card4__r0c1). |
| O8 | Corrigé | = D4 (légende seulement si une case de la mesure est colorée). |
| N1 | Corrigé | = D1. |
| N2 | Corrigé | = D2. |
| N3 | Corrigé | = D5. |
| N4 | Corrigé | Ordre des listes : Heure, Appelant, Depuis la fin de l'assignation, Premier appel, (Numéro appelé, Company · source), Rappels réunis. 390 : le délai est visible sans défiler (tuile 10-15 390 dlg-rjnum). |
| N5 | Corrigé | = O5 (« Rejetés » partout, plutôt que « Appels » : c'est le nom de la colonne du bloc). |
| N6 | Corrigé | = D7. |
| N7 | Corrigé | À égalité de rejets : appelants connus d'abord, puis la fin d'assignation la plus ancienne. 15/10 : à 5 rejets, 05 34 (5 connus), 49 13 (3), 05 20 (0). Glossaire §5. |
| N8 | Corrigé | = D3. |
| N9 | Corrigé | Total des heures = somme des heures d'équipe arrondies à la minute (comme les parts). |
| N10 | Corrigé | Grille : mesure sans aucune valeur sur la période → note « Agents manquants (1 min sur 10) : non mesuré sur cette période. », sélecteurs gardés ; légende seulement si une case est colorée (W42, tuile full__r1c0). |
| N11 | Corrigé (système) | theme.css, ≤ 900 px : libellé de l'échelle sur sa ligne, les six paliers ensemble dessous (écart 10 px). 26/11 à 390 : « 0 … 10 et plus » sur une ligne pour Perdus et Agents manquants. |
| A1 | Corrigé | L'API compte les appelants distincts (`callers`, par type). Bloc : sous-ligne du Total « 108 appelants » (le nombre de numéros reste dans « Les 77 numéros » et l'infobulle ; « 237 numéros · 649 appelants » ne tenait pas). Fenêtre du Total : colonne « Appelants » dans « Appelant » (15/10 : 108 = Total, 56 connus, 53 nouveaux ; W42 : 649, 374, 277), avec écart. Infobulles de Connu / Nouveau : « des appels, pas des appelants » ; Nouveau : « aucun appel reçu chez nous avant ce rejet (un appel déjà rejeté ne compte pas) ». Glossaire §5. |
| A2 | Corrigé | Infobulles du groupe Agents présents et de ses trois colonnes : « les deux plateformes (la feuille de présence ne dit pas la plateforme) ». |
| A3 | Corrigé | Jour par jour de la fenêtre du Total : écart avec le même jour de la semaine précédente sous chaque valeur (W42 : lundi 188, −33,1 % ; jeudi 142, −44,3 %, comme la vue Jour). |

**Ouverts** : ✗ intermittent sur W42 en sombre (ci-dessus) ; question `listDays` pour voxnode118 (O1) ; ceux du tour 5 (A4, O4 à ≤ 1 320 px, O10, filtres des rejetés).

## Étape 5, tour 7 (01/12/2026) : corrections des revues (revue-tour7.md)

Sources : N = relecteur neuf (0 bloquante, 2 importantes, 2 mineures), O = utilisateur (0, 1, 2), A = analyste (0, 3, 1), D = designer (0, 2, 8). Doublons : N1 = N2 = O2 = D2 (Rejetés en erreur), A1 = D1 (Décrochés mesurés), O1 = A2 (Voxnode le 30/11), N3 = D6 (100 %). Décisions déjà prises respectées : tri-tour4, tours 5 et 6.

**Contrôle automatique** : `ui:check` sur les 7 vues (/service, ?date=2026-11-26, ?period=week, ?period=weeks, W42, ?date=2026-11-29, ?date=2026-10-15), états compris, clair et sombre : **0 ✗** au dernier passage. En cours de tour : (1) 7 ✗ de navigation interrompue sur W42 au premier passage, absents de la relance seule (rechargement extérieur : une autre session modifiait theme.css et le kit à 05:20) ; (2) 3 ✗ « Téléphone : [Appels mis en file] rangées de hauteurs différentes : 53, 56 px », défaut réel déjà présent sur les captures (libellés sur deux lignes à 390 px, colonne figée limitée à 55vw), corrigé (C1) ; (3) 1 ✗ isolé « Le service, Total, lignes de base décalées de 3 px » en sombre sur 26/11, non reproduit dans les deux passages suivants (même ✗ intermittent qu'au tour 6). Kit et theme.css non modifiés à ce tour : contrôle des autres pages non nécessaire.
**Captures** : `scratchpad/r10` (1440 et 390, clair et sombre, toutes les fenêtres et tous les états). Échecs de capture quand tout tourne ensemble (W42 1440, 15/10 : délais, « Element is not attached » pendant un rechargement extérieur) ; 15/10 relancé seul jusqu'à un passage sans échec. Tuiles relues en pleine résolution pour chaque correction.

| # | Décision | Raison ou mesure |
|---|---|---|
| A1 (= D1) | Corrigé | `callRows` passe la case entière à chaque rangée (`fn(c[p], p, c)` et `fn(pcell[p], p, pcell)`) : Tout le centre se calcule sur la case reçue, à J-7 comme sur la période. 26/11, 14:00 : 185 et **+24,2 %** (84 +21,7 %, 101 +26,3 % ; J-7 69 + 80 = 149), valeur attendue par la revue (tuile 11-26 dlg-slot__r1c1). Même correction pour la fenêtre d'une case de grille (fonction partagée). |
| O1 (= A2) | Corrigé | Données de l'API de test vérifiées : chez Voxnode, Agents non mesurés vaut 0 tous les jours où la liste est lue (18/11 au 28/11), et 384 le 30/11 avec `listDays = 1` et 0 non distribué (toutes les demi-heures à 0). Règle (`fixVoxList`, à la lecture) : un jour Voxnode déclaré lu avec des Agents non mesurés compte comme non relevé, dans le jour, ses demi-heures, la grille et la base des parts sur plusieurs jours (`listDays`, `listQueued`, non distribué de la période diminués de ce jour). Semaine en cours : « — » dans Appels, Part et Perdus de « Agent libre, client resté en file » et « dont agent libre, non distribué » chez Voxnode, infobulle « Liste de Voxnode non relevée sur cette période (384 appels mis en file en Agents non mesurés) » ; lien des exemples absent ; bloc 2 et grille : « — » avec la même raison. Écart des autres parts Voxnode retiré quand la part d'Agents non mesurés diffère entre les deux périodes (31,3 % contre 0,0 %) : « — » sous 37,5 %, 23,8 %, 7,4 % ; la rangée Agents non mesurés garde son écart (+31,3 pt) (capture period-week card2). 26/11 contre 19/11 (0 des deux côtés) : écarts inchangés (−8,0 pt). Glossaire §4 Service mis à jour. La question `listDays` à voxnode118 reste ouverte (coordinateur). |
| A3 | Corrigé | Écart des décrochés d'équipe : même règle que le bloc 1 (même répartition des plateformes des deux côtés, sans jour partiel) ; une plateforme sans appel les deux jours ne bloque plus. 15/10 : Madagascar 1 199 **−52,7 %**, Lamia 975 **+72,3 %**, Maroc 40 **−50,0 %**, valeurs attendues par la revue ; décrochés par heure −51,0 %, +50,7 %, −48,8 %. Infobulle de refus réécrite (« Plateformes présentes différemment… »). |
| N1, N2, O2, D2 | Corrigé | Une erreur de chargement des rejetés efface les chiffres reçus avant (`RJ.data = null`) ; le bloc en erreur n'a ni lien « Les N numéros », ni « vs … » ; la garde de `loadRejected` ne court-circuite plus après une erreur. Erreur au gabarit du bandeau de la page (`.alert`) avec « Réessayer » qui ne relance que les rejetés ; le « Réessayer » de la page relance aussi les rejetés s'ils sont en erreur. Capture 10-15 state-rejetes-erreur : bandeau, aucun lien, sous-titre sans « vs ». |
| N3 (= D6) | Corrigé | « 100,0 % » dans les deux tableaux de la fenêtre Appels rejetés (`pc(100)`), comme Appels mis en file. |
| N4 | Corrigé | Au-delà d'un jour : « 9 j » si les heures valent 0, sinon « 9 j 1 h », sans zéro ; délai exact en infobulle (« Délai exact : 9 j 0 h 24 min »). 08 91 24 40 17, 13:11:25 : « 9 j » (tuile 10-15 dlg-rjall__r2c0). |
| O3 | Corrigé | Infobulle de « Avant la file » : « 21,9 % des appels » (bloc 1, Jour par jour, Semaine par semaine), sur le modèle de la case Appels. |
| A4 | Corrigé | Moment inconnu : écart quand la couverture des pertes est la même des deux côtés (même nombre de jours mesurés, aucun compris), plus la règle des plateformes. 15/10 : 912 **−28,7 %** (1 279 le 08/10), valeur attendue, en Total et en Voxnode. Couverture différente : « Pertes mesurées N jours contre M : pas d'écart ». |
| D3 | Corrigé | Erreur d'actualisation avec chiffres affichés : plus de bandeau qui décale la page ; dans l'en-tête, à la place de « Actualisé… », « Non actualisé depuis 06:08 » en rouge et « Réessayer » (un premier libellé, « Actualisation impossible : chiffres de… », dépassait le bord droit à 1440 de 8 px : raccourci). Constaté en plus : un rechargement qui échoue sur une **autre** période gardait les chiffres de la précédente sous le nom de la nouvelle ; la page retient la période chargée (`R.key`) et, dans ce cas, efface les chiffres et montre le bandeau d'erreur. |
| D4 | Corrigé | Bascule Écart / Valeur comparée masquée en erreur sans chiffres (gardée pendant le premier chargement). |
| D5 | Corrigé | Squelette de chaque bloc de la vue, dans l'ordre : Jour (Le service, Demi-heure par demi-heure, Appels mis en file, Équipes, Appels rejetés) ; Semaine et 4 semaines (avec Jour par jour ou Semaine par semaine, et la grille). Capture period-weeks state-chargement. |
| D7 | Corrigé | Détail des appels : la part a sa colonne (groupes Notre serveur, Voxnode, Total ; colonnes Décrochés et Part), Total à « 100,0 % » ; plus de part en sous-ligne grise. Les médianes et moyennes (attente d'un agent, attente totale, attente imposée) passent dans une section « Attentes » sans part (l'ancienne section « Attente imposée » y est réunie). 26/11 : 2 268 / 90,7 %, Voxnode 1 327 + 10 non mesurés = 1 337. |
| D8 | Corrigé | Infobulle de la case 108 : « Appelants distincts ; un appelant peut être connu à un rejet et nouveau à un autre : pas la somme des deux rangées ». Déjà écrit au glossaire §5. |
| D9 | Corrigé | Détail des appels : colonne des libellés sans en-tête dans les sections Décrochés, Attentes et Perdus (la section porte le titre). « Temps avant de raccrocher » gardé dans le dernier tableau : il nomme les tranches, pas la section. |
| D10 | Corrigé | Fenêtre Sonneries sans réponse : colonne « Toutes », « Total » réservé à la rangée. « Sans réponse » écarté : il répète le titre de la fenêtre. |
| C1 | Corrigé | Appels mis en file, 390 px : un libellé sur deux lignes (« Libres seulement sur l'autre plateforme ») faisait 56 px contre 53. Ligne de l'écart à 19 px (hauteur et interligne) dans ce tableau sur téléphone : toutes les rangées à la même hauteur, Total compris (`ui:check` sans ✗). |

**Ouverts** : question `listDays` pour voxnode118 (une liste lue en partie devrait être déclarée comme telle ; la page la corrige à la lecture) ; semaine type sur 4 semaines contenant un jour à liste partielle : le nombre de jours lus de la case est corrigé, pas sa base `listQueued` (absente par jour dans une case moyenne) ; ✗ intermittent « lignes de base du Total » en sombre ; ceux des tours 5 et 6 (A4, O4 à ≤ 1 320 px, O10, filtres des rejetés).

## États déclarés (01/12/2026)

`Service.vue`, hors production seulement (`import.meta.env.DEV`) : `window.__uiStates` suit la vue affichée, `window.__uiSetState(nom)` rend une promesse résolue une fois l'état affiché (attend la fin des rechargements).
- Toutes les vues : `chargement` (squelettes), `erreur` (bandeau et Réessayer, sans données).
- Vue avec chiffres : `actualisation` (blocs grisés pendant la relecture), `erreur-actualisation` (bandeau au-dessus des chiffres), `valeur-comparee`, `rejetes-chargement`, `rejetes-erreur`.
- Bloc 2, Jour par jour, grilles : `voxnode` ; `equipe-lamia` (Jour : groupe Agents présents ; Semaine, 4 semaines : grille sur En poste, équipe Lamia).
- Grilles (Semaine, 4 semaines) : `menu-mesures` (menu ouvert), `tout-le-centre` ; en 4 semaines, `mesure-<clé>` pour chacune des 14 mesures.
- Pas d'état « survol d'une case » : la case survolée n'a qu'un liseré, l'infobulle est un `title` natif que les captures ne montrent pas. Les fenêtres restent capturées par `data-shot`.

Contrôles : `ui:check` sur 26/11 et 4 semaines, états compris : zéro ✗ (un premier passage avait donné 3 ✗ de navigation interrompue en 4 semaines, absents des deux passages suivants : rechargement extérieur, pas la page). `ui:shots` (r9, 1440 et 390, clair et sombre, fenêtres) : 228 captures d'états ; 5 délais dépassés sur 4 semaines quand les six vues tournent ensemble (API de test lente), 4 semaines relancé seul : sans échec. `ui:tiles` : 2 748 tuiles.

## Finition, tour 1 (01/12/2026) : revues de la page réelle

Sources : D = designer (0 bloquante, 4 importantes, 5 mineures), N = designer neuf (1, 2, 6), O = utilisateur (1, 0, 0), A = analyste (0, 3, 2). Les trois premiers n'avaient pas de captures à jour : D1 = N1 = O1.

**Contrôle automatique** : `ui:check` sur /service, ?date=2026-11-26, ?period=week, ?period=weeks, W48, ?date=2026-11-29, ?date=2026-10-15, W42 et ?date=2026-11-06 (jour où les pertes de Voxnode ne sont pas mesurées, ajouté pour A1) : 0 ✗ (un ✗ « navigation interrompue » au premier passage sur 26/11, absent à la relance seule : rechargement extérieur pendant que d'autres sessions modifient le kit).
**Captures** : `scratchpad/fin/service/r2` (1440, 1280, 390 ; clair et sombre ; toutes les fenêtres et tous les états des 9 vues), découpées par `ui:tiles` (6 263 tuiles) et relues en pleine résolution pour chaque correction. Le premier passage commun s'est arrêté après 4 semaines (navigateur fermé pendant des rechargements extérieurs) : W48, 29/11, 06/11, 15/10 et W42 capturés ensuite par lots, 06/11 à 1280 et 390 relancé seul jusqu'à un passage sans échec. ui:check après la modification de theme.css : /, /live, /quality, /calls, /brands/requests sans ✗.

| # | Décision | Raison ou mesure |
|---|---|---|
| D1, N1, O1 | Corrigé | Captures de la page actuelle : `fin/service/r1` (26/11, 1440 et 390, clair, avant corrections) et `fin/service/r2` (toutes les vues, après corrections), avec leurs tuiles. Le tour suivant se fait sur r2. |
| D2 | Corrigé | « Copier » de chaque demi-heure → `kit/CopyButton` (icône, « Copié », « Copie impossible »), libellé « Copier les identifiants de 08:30 – 09:00 ». « Copier tout (596) » reste un `.ui-btn` (34 px dans l'en-tête de la fenêtre), avec « Copié » ou « Copie impossible » 1,5 s. `.ui-btn.sm` supprimé. |
| D3 | Corrigé | Fenêtre des exemples : le tableau prend toute la largeur du corps (`align-items: stretch`, `width: 100%` : mise en page) ; l'identifiant prend le reste. Même marge (20 px) des deux côtés. |
| D4 | Corrigé | Fenêtres d'une demi-heure, d'une case de grille et Détail des appels : une seule grille, libellés sur 330 px et colonnes de chiffres de 106 px dans toutes les sections ; chaque tableau a la largeur de ses colonnes (n-ième colonne de chiffres au même x partout) et la fenêtre (`fit`) prend celle du plus large. « Les appels » : la première valeur est à 330 px du bord, plus 520 px de vide. Décision antérieure (D7, N6 : une largeur pour tous) remplacée : elle décalait les colonnes d'une section à l'autre (P2, T10). |
| D5 | Rejeté | Règle du kit, la même partout : une colonne sans aucune comparaison n'a pas de seconde ligne ; dans une colonne comparée, « — » sous une valeur dit « pas d'écart ici ». En 4 semaines, Moment inconnu n'a aucun écart (couvertures différentes) : pas de colonne de « — ». Changer ModelTable toucherait toutes les pages pour un cas qui se lit bien. |
| D6, N6 | Corrigé | Infobulles des colonnes Complètes et Refusées et du groupe « Sonneries / 100 décrochés chez nous » : « Dessous : écart en sonneries pour 100 décrochés (« +2,2 » : 2,2 sonneries de plus pour 100 décrochés) ». L'écart garde l'unité de la valeur, comme « App. / 100 aff. » au Dashboard (pas de % d'un taux déjà rapporté à 100). |
| D7 | Rejeté | Ce ne sont pas les mêmes heures : le samedi, le service ouvre de 09:00 à 19:00 (API, 28/11 : demi-heures 09:00 à 18:30), alors que les rejets sont comptés de 08:00 à 20:00 tous les jours sauf le dimanche (relevé de 118dash, sans lien avec l'ouverture). Une formule commune affirmerait une chose fausse un jour sur six. |
| D8 | Corrigé | « vs jeudi 19 novembre, même demi-heure » quitte le titre de la fenêtre et se place à côté du titre de la section « Les appels », la seule comparée. Les sections Agents, Appels mis en file et Par équipe ne promettent plus d'écart. |
| D9 | Corrigé | theme.css : `button.ui-more` (sans cadre, fond, police du lien, focus) et `.ui-mono` ; copies retirées de Service.vue et de Quality.vue (Suppliers, CallReview, AgentAlerts gardent la leur : pages d'autres chantiers, à aligner par leur propriétaire). Rangée de groupe des exemples : `td.ui-grp-row` du thème (la même que ModelTable) au lieu du fond local. Le tableau des exemples reste écrit à la main (ModelTable n'a pas de bouton dans une rangée de groupe), avec les classes du thème. |
| N2 | Corrigé | ≤ 600 px : le groupe « Mis en file » (Appels, Perdus, Attente 9 sur 10) passe juste après l'Heure, « Tous les appels » après lui ; la colonne Perdus colorée est dans le premier écran à 390 px. Ordre inchangé au-delà. |
| N3 | Rejeté (déjà expliqué) + infobulle | Plan §4, point 1, « Attente chez Voxnode bimodale » : vérifié appel par appel le 26/11 (552 pris dès la fin de l'attente imposée, puis la plupart 1 à 3 min dans leur file, même avec des agents libres). L'explication est maintenant aussi dans l'infobulle du groupe Voxnode de « Décrochés selon l'attente d'un agent ». La cause chez Voxnode (distribution différée) reste une question de fonctionnement pour le coordinateur. |
| N4 | Corrigé | « Attentes » de Détail des appels : Notre serveur et Voxnode seulement, plus de colonne Total vide. Fenêtre d'une demi-heure inchangée (la colonne Total y sert aux autres rangées). |
| N5 | Corrigé | « Perdus selon le temps avant de raccrocher » : rangée Total en tête (somme des tranches par colonne ; 26/11, notre serveur, en attendant un agent : 107 = bloc 1). |
| N7 | Corrigé | Avant l'ouverture : « Service pas encore ouvert : ouverture à 08:00. Jour précédent › » (même effet que la flèche ‹ ; « Jour précédent » plutôt que « Hier » : juste aussi quand la veille est un dimanche fermé) ; « Actualisé… » masqué tant que la journée n'a pas commencé. La page vide autour reste : il n'y a rien d'autre de vrai à montrer. |
| N8 | Rejeté | Le service et Équipes ont déjà la même première colonne (`--ui-lw`, 150 px) ; leurs colonnes de chiffres ne sont pas les mêmes (T10 ne vaut que pour les mêmes colonnes). Appels mis en file : 310 px imposés par son libellé le plus long (« Libres seulement sur l'autre plateforme », D19). Demi-heure par demi-heure : une heure (72 px). Aligner des colonnes différentes ferait croire à une correspondance qui n'existe pas. |
| N9 | Corrigé | Documentation de Notice (en tête du fichier) et kit-unification.md : « bouton secondaire `.ui-btn` à droite », comme le rendu. |
| A1 | Corrigé (page) + demande | Fenêtres d'une demi-heure et d'une case : un jour où les pertes d'une plateforme ne sont pas mesurées (avant le 9/11 pour Voxnode), la page applique la règle du jour à la lecture (`fixSlotLoss`) : tous ses non décrochés (appels − décrochés) en « Perdus, moment inconnu », Total = somme des deux ; Mis en file et les autres pertes du Total à « — » (ce n'était que notre serveur). 06/11 à 10:30 : Voxnode 264 − 196 = 68 en moment inconnu, Total 68 (au lieu de 0) ; infobulle « Pertes non mesurées ce jour-là sur Voxnode… ». La même règle côté API reste demandée à voxnode118 (coordinateur). |
| A2 | Corrigé | Retour à la décision du prototype (tour 3) : toutes les parts sur les mis en file de la période, la colonne fait 100 % ; pour « Agent libre, client resté en file » et « dont agent libre, non distribué » lus une partie des jours, la part sur les jours lus passe en infobulle (« Liste lue 10 j sur 18 j : 42,9 % des 9 906 appels mis en file de ces jours-là ») et l'écart est « — ». |
| A3 | Corrigé | Rangée Total du Le service sur plusieurs jours : sous-ligne « % sur 18 j » quand le % ne couvre pas toute la période, avec l'infobulle « % des mis en file : sur les 18 jours où les pertes des deux plateformes sont mesurées ; les autres colonnes additionnent les plateformes sur leurs jours mesurés ». |
| A4 | Corrigé | Lien de la fenêtre d'une demi-heure : « Les N appels non décrochés › » avec N = appels − décrochés (tout le centre, heure d'appel), le nombre de la liste ouverte (26/11 14:00 : 280 − 188 = 92 ; 06/11 14:00 : 214 − 162 = 52 = 32 chez nous + 20 Voxnode en moment inconnu, tuile 11-06 dlg-slot__r0c0). « perdus » devenait faux : la liste comprend les ni décrochés ni perdus. |
| A5 | Corrigé | « Agents manquants, 1 min sur 10 » et « Libres sans client, 9 min sur 10 » partout (menu de la grille, légende, fenêtre, infobulles) ; la sous-ligne d'en-tête reste. L'infobulle de « Agent sonné ou libre » commence déjà par le nom du bloc 3 (« Agent libre, client resté en file : … »). |

**Ouverts** : question pour voxnode118 (coordinateur) : appliquer par demi-heure la règle du jour pour les pertes non mesurées (A1) ; cause de l'attente en deux temps chez Voxnode (N3). Dernière colonne d'un tableau de fenêtre : bord droit 5 px plus à gauche que la colonne de même rang d'un tableau plus large (retrait de bord du thème), sans effet de lecture. `button.ui-more` local encore dans Suppliers, CallReview et AgentAlerts (autres chantiers), désormais inutile.

## Finition, tour 2 (01/12/2026) : revues de la page réelle

Sources : D = designer (0 bloquante, 2 importantes, 6 mineures), N = designer neuf (0, 4, 7), O = utilisateur (0, 3, 3). Captures relues : `fin/service/r2` ; après corrections : `fin/service/r3`.

| # | Décision | Raison ou mesure |
|---|---|---|
| D1 | Corrigé | Fenêtres d'une demi-heure, d'une case et Détail des appels, ≤ 600 px : tableaux `.roll` (chiffres qui défilent sous le fondu), libellés sur une ligne (`nw`) dans la colonne figée limitée à 55vw, coupés par « … », libellé entier en tête de l'infobulle. Mesure 390 px, 26/11 14:00 : Les appels, 11 rangées à 54 px (dernière 53, sans filet) ; Agents, Appels mis en file, Par équipe : 38 px partout ; colonne figée 215 px. |
| D2 | Corrigé | 901 à 1 320 px : largeurs du bloc 2 recalculées sur les en-têtes avec les retraits serrés du thème (Heure 56 px, chiffres 56 à 96 px), tableau de 982 px au moins. Mesure 1280 : carte 1 032 px, tableau 1 032 px, aucun en-tête plus large que sa colonne (« Agent sonné » 76 px dans 90 ; « Agents présents, toutes les équipes » 214 px dans 240). Pas de changement du thème (`--ui-cw` sert à toutes les pages). |
| D3 | Corrigé | Grille (Semaine, 4 semaines) : colonnes de jour à 96 px, carte `fit` qui suit son contenu (668 px avec 6 jours), comme Le service dans ces vues (C1). |
| D4 | Corrigé (infobulle) | Règle retenue, la même dans le bloc et la fenêtre des numéros : la seconde ligne est vide sur une rangée qui n'a pas de comparaison par construction (un numéro dans Connu, Nouveau et les tranches) ; « — » reste réservé à « une comparaison attendue manque ». Infobulle des colonnes concernées : « Dessous : écart sur la rangée Total seulement (pas par numéro) ». 80 « — » de plus dans le bloc auraient chargé le tableau sans rien dire. |
| D5 | Corrigé | « Aucun rejet enregistré depuis le lundi 19 octobre à 21:28. » (même écriture que les sous-titres) ; l'abrégé reste dans les cases. |
| D6 | Corrigé | En-tête « Agents libres », une ligne ; « au moment du relevé, libres selon nos téléphones et sans appel selon la liste de Voxnode » en infobulle. |
| D7 | Corrigé | « Relevé à » en `--tx`, comme les autres valeurs. |
| D8 | Corrigé | « Jour précédent » sans chevron, dans la phrase. Règle écrite dans kit-unification.md (lien dans une phrase : sans « › » ; action d'un message qui reste : Notice). |
| N1 | Corrigé | Tous les tableaux d'une fenêtre ont la largeur du plus large (966 px dans la fenêtre d'une demi-heure) ; colonnes de chiffres de 106 px calées sur le bord droit, la colonne des libellés prend le reste ; le lien « Les 92 appels non décrochés › » se cale sur ce bord. Détail des appels : « Attentes » (Notre serveur, Voxnode, sans Total) garde ses colonnes sous celles de « Perdus » (T10, contrôlé par ui:check) et s'arrête une colonne avant le bord. Décision D4 de la finition 1 remplacée : l'alignement des colonnes se fait maintenant par la droite. |
| N2, N9 | Corrigé | En-têtes de groupe qui nomment le choix : « Agents, notre serveur » (ou Voxnode) au lieu de « Manque et surplus » (mot hors du plan), « Agents présents, toutes les équipes » ou « Agents présents, Lamia ». Le sélecteur d'équipe dit donc dans le tableau les seules colonnes qu'il change. |
| N3 | Rejeté + infobulle | Le Total des appels et des décrochés n'est pas la somme de deux couvertures différentes : c'est tout le centre, chaque jour des deux périodes (24 jours contre 24). L'écart d'une plateforme est retiré parce qu'elle n'existait pas (ou pas mesurée) certains jours ; le centre, lui, a reçu ses appels tous les jours. L'infobulle des « — » des plateformes le dit : « … pas d'écart sur cette ligne ; le Total (tout le centre, tous les jours) se compare ». Le % des mis en file du Total suit déjà la règle des jours communs (A3). |
| N4 | Corrigé | Tous les en-têtes du tableau des exemples tiennent sur une ligne (D6) : une seule ligne de base. |
| N5 | Corrigé | Squelette à la géométrie mesurée du tableau réel à 1 440 px : en-tête 82 px (bloc 2 : 90 ; grilles : 48 ; Appels mis en file : 74), rangées de 54 px (comparés) ou 38 px (grilles), nombre de rangées réel (24 demi-heures, 9 causes, 4 équipes). Même chose pour le squelette des rejetés. |
| N6 | Corrigé | En erreur sans chiffres, la bascule Écart / Valeur comparée reste en place, désactivée (`.ui-seg button:disabled`). Remplace D4 du tour 7. |
| N7 | Corrigé en partie | Article du menu renommé « Appels » sous l'intercalaire « Mis en file » (le bouton et la légende gardent « Mis en file »). Coche rejetée : les menus du kit (MonthStepper, WeekStepper) marquent le choix par la couleur et la graisse ; une coche ici seulement ferait deux règles. Demande au coordinateur si la coche doit devenir la règle du kit. |
| N8 | Rejeté | Pas le même mot : la page dit « Complètes » sous « Sonneries / 100 décrochés chez nous » (taux, l'unité est dans le groupe) ; la fenêtre dit « Sonneries complètes », un nombre de sonneries d'une demi-heure. Un taux pour 100 décrochés d'une demi-heure (quelques dizaines de décrochés par équipe) serait trop bruité. |
| N10 | Corrigé | Les cinq tranches sur deux lignes, coupées au même endroit (« Moins de / 15 min », « 15 min / à 1 h », « 1 h / à 8 h », « 8 h / à 24 h », « Plus / d'un jour ») : haut d'en-tête régulier. |
| N11 | Corrigé | L'icône de copie suit le texte de la rangée de groupe (« 08:00 – 08:30 · 19 appels, dont 3 perdus ⧉ »), infobulle « Copier les 19 identifiants de 08:00 – 08:30 ». « Copier tout (596) » reste dans l'en-tête. |
| O1 | Ouvert (demande) | Captures de /service le jour même à 09:05 (r3 : `service-*`, `service-period-week-*`, tous états, 1440, 1280, 390, clair et sombre) : la coupure (« jusqu'à 08:30 »), la date dans le sous-titre (O6), « Actualisé… » et J-7 coupé s'affichent, mais l'API de test (127.0.0.1:8099) renvoie **0 appel** pour aujourd'hui (`fate.all.calls` = 0, case 08:00 « open » sans chiffres) : sa base n'a pas les appels du jour. La vue « en pleine journée » ne peut donc pas être jugée sur ces captures. Demande au coordinateur : une API de test qui lit les appels du jour, ou un `now` fixé (26/11 14:10) ; puis captures et relecture par des agents neufs. |
| O2 | Corrigé (Le service) ; rejeté (Semaine par semaine) | Le service, 4 semaines : « pertes sur 18 j » (Voxnode), « appels sur 23 j » quand la plateforme n'a pas eu d'appels certains jours, même forme que « % sur 18 j » du Total ; infobulle complète (« Pertes mesurées 18 jours sur 24 ; appels et décrochés : tous les jours où la plateforme a des appels… »). Tient sur une ligne à 1 280 (≈ 80 px dans 101). Semaine par semaine : « 2–8 nov. · 5 j sur 6 » garde sa forme, un mot de plus fait passer la sous-ligne sur deux lignes dans 150 px (T17) ; une seule plateforme y est montrée et l'infobulle dit « appels » ou « pertes mesurées ». |
| O3 | Corrigé | ≤ 600 px, Le service et Jour/Semaine par semaine : groupe « Perdus en attendant un agent » (% des mis en file en tête) puis « Attente d'un agent », puis Appels, Décrochés, Autres perdus. Groupes gardés entiers (comme N2 de la finition 1) : « 9 sur 10 » vient après les trois colonnes des perdus, pas juste après Plateforme. Mesure 390 : 5,5 %, 4,1 %, 8,0 % dans le premier écran. |
| O4 | Corrigé | Infobulle de Moment inconnu : « Dont N raccrochés en moins de 30 s » (tranches du Détail des appels, toutes périodes) ; 26/11 Voxnode : 75. Pas de changement de calcul. |
| O5 | Corrigé en partie | Une seule légende « Perdus et agents manquants : 0, 1, 2, 3 à 4, 5 à 9, 10 et plus » au lieu de deux identiques. La même rampe reste sur les deux colonnes : un seul sens (« combien, sur la même échelle »), deux colonnes nommées dans deux groupes séparés par un filet. |
| O6 | Corrigé (page) + demande | Aujourd'hui : sous-titre du bloc Le service « mardi 1er décembre, aux heures d'ouverture, jusqu'à HH:MM · vs mardi 24 novembre ». Le libellé « Aujourd'hui » du pas à pas est celui de DayStepper (kit, six pages) : demande au coordinateur. Les dates en toutes lettres écrivent maintenant « 1er ». |

**Contrôle automatique** : `ui:check` sur /service, ?date=2026-11-26, ?period=week, ?period=weeks, W48, ?date=2026-11-29, ?date=2026-10-15, W42, ?date=2026-11-06, ?period=weeks&end=2026-W42 : 0 ✗ au dernier passage. En cours de tour : 2 ✗ T10 (« Notre serveur » des Attentes pas sous celui des Perdus, après N1), corrigés (`slots`) ; 1 ✗ « Le service, Total, lignes de base décalées de 3 px » en sombre sur ?period=week, absent à la relance (même ✗ intermittent qu'aux tours 6 et 7) ; 1 arrêt « navigation interrompue » et 1 « connexion impossible », absents à la relance (rechargements extérieurs). Kit et theme.css non modifiés : contrôle des autres pages non nécessaire.
**Captures** : `scratchpad/fin/service/r3` (10 vues, 1440, 1280, 390, clair et sombre, fenêtres et états), tuiles par `ui:tiles`. Relu en pleine résolution : fenêtre d'une demi-heure à 1440 (un bord droit, lien calé) et 390 (rangées de 54 / 38 px, libellés sur une ligne) ; bloc 2 à 1280 (tous les en-têtes lisibles, groupes « Agents, notre serveur » et « Agents présents, toutes les équipes ») ; grille 4 semaines (colonnes de 96 px) ; rejetés du 15/10 (tranches sur deux lignes) ; Détail des appels en sombre ; squelette 4 semaines (en-tête 82 px, rangées 54 px) ; exemples (en-têtes sur une ligne, copie à côté du texte, Relevé à en `--tx`) ; Le service au téléphone (Perdus en attendant un agent en premier) ; aujourd'hui (sous-titre « mardi 1er décembre, … jusqu'à 08:30 »).

**Ouverts** : O1 (vue en pleine journée, API de test sans les appels du jour) ; coche dans les menus (N7) et « Aujourd'hui » du pas à pas (O6) : décisions du kit, au coordinateur ; questions de la finition 1 (A1 côté API, N3 attente en deux temps chez Voxnode) toujours ouvertes.

## Finition, tour 3 (01/12/2026) : revues de la page réelle

Sources : D = designer (0 bloquante, 5 importantes, 4 mineures), N = designer neuf (0, 5, 3), O = utilisateur (0, 4, 3). Captures relues : `fin/service/r3` ; après corrections : `fin/service/r4` (tuiles par `ui:tiles`).

| # | Décision | Raison ou mesure |
|---|---|---|
| D1 | Corrigé | Aucun appel dans tout le centre : message à la place du tableau, avec la comparaison : « Aucun appel pour l'instant. Mardi 24 novembre à la même heure : 181 appels. » (jour passé : « ce jour-là », plusieurs jours : « sur cette période »). Vue Jour : « pertes non mesurées » seulement pour une plateforme qui a eu des appels sans mesure des pertes (`lossMeasured < withCalls`), jamais pour 0 appel. Plus de rangée mêlant « — » et « 0 », plus d'écart « −100 % » sur un Total sans appel. |
| D2, N3, N6, O6 | Corrigé | Appels mis en file : « Aucun appel mis en file pour l'instant. » quand rien n'est mis en file ; « Classement … non mesuré » réservé à des appels mis en file sans classement ; « pour l'instant » aujourd'hui, « ce jour-là » un jour passé (aussi dans les infobulles de liste non relevée, « aujourd'hui »). Sous-titre au gabarit des autres blocs : « aux heures d'ouverture, jusqu'à 09:00 ». |
| D3 | Corrigé | Grille (Semaine, 4 semaines) : le bloc prend la largeur de sa carte (`width: min-content`), l'en-tête passe à la ligne ; les outils (plateforme, menu) sont calés sur le bord droit de la carte, le menu s'ouvre au-dessus de la grille (W48, 1440 : carte et outils finissent au même x). Sans grille (note), le bloc garde toute la largeur. |
| D4 | Corrigé (theme.css) | Défaut général : `td.part` en `--tx-3` = la couleur de l'écart et, en sombre, 1,25:1 avec un zéro. `td.part` passe à `--tx-2` (une ligne) : la part est au-dessus de son écart et d'un zéro, en clair et en sombre (relu 26/11 sombre : 78,1 % / −14,2 pt / 0,0 % distincts). Pages touchées : Service, Suppliers, CallReview (part). ui:check / /quality /calls /brands/requests sans ✗ ; /live a 4 ✗ « à la marque » **avec et sans** la modification (vérifié en la retirant) : antérieurs, d'un autre chantier. |
| D5 | Corrigé | Fenêtres d'une demi-heure, d'une case, Détail des appels : chaque tableau à la largeur de ses colonnes (330 + n × 106 px), calé à gauche ; Les appels et Agents : 648 px (première valeur à ≈ 400 px du libellé au lieu de 700), Appels mis en file 966 px, la fenêtre suit le plus large. La n-ième colonne reste au même x partout (T10 ; Attentes sous Perdus sans réglage particulier). Le lien « Les N appels non décrochés › » finit au bord de son tableau. Remplace N1 de la finition 2. |
| D6 | Corrigé | « Sonneries / 100 décrochés, notre serveur » (infobulle : « sur notre serveur ») ; colonnes Complètes et Refusées à 144 px pour que l'en-tête de groupe tienne sur une ligne sans toucher ses bords (T15). |
| D7 | Corrigé | « Les 596 appels non distribués chez Voxnode › » (nombre de « dont agent libre, non distribué » du jour = longueur de la liste, vérifié le 26/11 : 596 et 596). Semaine, 4 semaines : la liste est celle du dernier jour ouvert, le lien le dit (« …, 28 nov. »). |
| D8 | Corrigé (theme.css + page) | Part de la rangée Total (100,0 %) : classe `part`, en graisse normale (`.r-total td.part .v`), dans Appels mis en file, Détail des appels et Appels rejetés. Le gras de la rangée reste sur Appels et Perdus. Remplace D11. |
| D9 | Corrigé | Menu de la grille aux mots des en-têtes du bloc 2 : « Attente, 9 sur 10 », « Agent sonné ou libre » (Voxnode : « Agent libre »), « Libres sur l'autre », « Pas assez d'agents » ; le nom long reste sur le bouton, dans la légende et en infobulle de l'article (« Attente d'un agent, 9 sur 10 »). |
| N1 | Corrigé | Valeur comparée : quand l'écart est refusé (plateformes ou mesures différentes), la valeur de J-7 s'affiche si elle existe ; infobulle « Comparé : 30 · … : écart non calculé ». « — » seulement si la valeur manque ou pour 0 contre 0 (T16). Même règle pour les parts d'Appels mis en file. |
| N2 | Corrigé | Une équipe sans sonnerie n'ouvre plus de fenêtre (pas de lien, pas de main) : case « — » et rien à ouvrir. Capture de la fenêtre : dernière équipe liée. |
| N4 | Corrigé | « Non actualisé depuis HH:MM » en heure de Paris (`timeZone: 'Europe/Paris'`), comme la coupure calculée par le serveur. Cause : la machine des captures est à UTC+4 (12:04 locales = 09:04 à Paris) ; un pilote à Madagascar ou au Maroc aurait vu le même écart. |
| N5 | Corrigé en partie | Squelette du bloc 2 aujourd'hui : autant de rangées que de demi-heures écoulées depuis 08:00 jusqu'à maintenant − 30 min (heure de Paris), une au moins (à 09:00 : 1 au lieu de 24, ≈ 1 100 px de saut en moins). Bloc Appels mis en file : 9 rangées gardées, c'est sa longueur dès qu'un appel est mis en file ; prévoir l'état vide avant la réponse supposerait de deviner. |
| N7 | Corrigé | Insécable entre « jusqu'à » (ou « à ») et l'heure dans tous les sous-titres et fenêtres ; « vs … » l'était déjà. |
| N8 | Rejeté | La rangée de groupe est celle de tout tableau groupé du kit (ModelTable ne fait pas de `rowspan`, kit hors de ce chantier) ; mettre « Part du temps pointé » en tête au téléphone sortirait du premier écran la colonne clé (Décrochés par heure d'agent), qui n'est dans aucun groupe. Mineure. |
| O1 | Corrigé (libellés) + question | La mesure sépare `forced_wait` = 0 de `forced_wait` > 0 ; le message d'accueil n'est pas mesuré à part (26/11 : 63 perdus avant la file en moins de 5 s chez nous pour 1 « pendant l'accueil »). Rangées renommées « dont sans attente imposée » (infobulle : prioritaires, en pratique) et « dont accueil ou attente imposée » (infobulle : l'accueil y est compris), fenêtre d'une demi-heure et Détail des appels ; glossaire de l'assistant mis à jour. Question au coordinateur pour voxnode118 : `forced_wait` compte-t-il depuis le début de l'appel (accueil compris) ? peut-on séparer la fin du message d'accueil ? |
| O2 | Corrigé | « Distribué aussitôt » devient « Agent sonné aussitôt » (infobulle : un perdu de cette rangée a raccroché pendant que l'agent sonnait) ; ses Perdus (72 sur 107 le 26/11 chez nous) se lisent sans survol dans la colonne Perdus, sans ajouter une rangée qui répéterait ce nombre. Infobulles « agent sonné aussitôt compris » et glossaire alignés. |
| O3 | Ouvert (demande) | Il faut les décrochés de chaque agent sur notre serveur, avec les mêmes règles que `answeredServer` des équipes (heures d'ouverture, tests et agent IA exclus). L'API ne les donne que par équipe ; les recalculer dans 118dash risquerait un total différent de celui des équipes. Demande au coordinateur : `answeredServer` par agent dans `ringsByAgent.agents` ; la fenêtre ajoutera alors Décrochés et « Complètes / 100 décrochés » au format du bloc Équipes. |
| O4 | Corrigé | Groupe du bloc 2 et intercalaire du menu : « Première cause » (infobulle : chaque appel dans sa première cause, comme au bloc Appels mis en file, trois des causes ici). « Client resté en file » ne nomme plus que la rangée « Agent libre, client resté en file ». |
| O5 | Corrigé | Infobulles des attentes de Détail des appels : sur quels appels et combien (« Sur les décrochés dont l'attente d'un agent est mesurée (Notre serveur : 2 500, Voxnode : 1 327) » ; totale : sur tous les décrochés ; imposée : décrochés et perdus, d'où des moyennes qui ne s'additionnent pas). |
| O7 | Rejeté | Un sous-titre ne reste pas plus à l'écran que le sélecteur placé juste au-dessus quand on fait défiler 24 demi-heures, et il répéterait ce sélecteur (P3). Le groupe « Agents, notre serveur » nomme déjà la plateforme dans le tableau. Mineure. |

**Contrôle automatique** : `ui:check` sur les 10 adresses de Service (API de test) : 0 ✗ (?period=weeks : un arrêt « navigation interrompue » au passage commun, absent à la relance seule, rechargements extérieurs). Après theme.css : / /quality /calls /brands/requests sans ✗ ; /live : 4 ✗ « à la marque » antérieurs (présents theme.css remis à l'état d'avant).

**Captures** : `fin/service/r4` (10 vues, 1440, 1280, 390, clair et sombre, fenêtres et états ; trois passages, les vues arrêtées par un rechargement extérieur — « __uiSetState is not a function », « navigation interrompue » — relancées), 7 552 tuiles. Relu en pleine résolution : aujourd'hui à 1440 et 390 (messages des blocs 1 et 3, sous-titres « jusqu'à 09:00 » insécables), 26/11 Valeur comparée (J-7 sur chaque rangée : 3 147 / 1 102), Appels mis en file en sombre (parts distinctes des écarts et des zéros, « Agent sonné aussitôt »), Équipes (en-tête de groupe sur une ligne), fenêtre d'une demi-heure (tableaux de 648 px, Appels mis en file 966 px) et Détail des appels (Attentes sous Perdus), grille W48 (outils au bord de la carte, menu aux mots du bloc 2), lien et fenêtre des non distribués en 4 semaines (224 = 224).

**Ouverts** : O1 (accueil non mesuré à part, voxnode118) ; O3 (décrochés par agent, API) ; O1 du tour 2 (API de test sans appels du jour : la vue « en pleine journée » reste à juger) ; questions des tours précédents.
