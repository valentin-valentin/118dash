# Service : plan de la page

Méthode : CLAUDE.md, « Refonte d'une page : méthode OBLIGATOIRE ». Étape en cours : **4, développement**, en attente du propriétaire (poussée du travail de voxnode118). Plan arrêté après 11 tours ; prototype validé après 6 tours.

## 1. Qui, quand, pour quelle décision

- **Qui** : le propriétaire et les responsables du centre d'appels (compte partagé, plusieurs personnes). Les centres (Madagascar, Lamia, Maroc) ont leur propre page Superviseur ; Service est la vue de pilotage.
- **Quand** : plusieurs fois par jour (comment se passe la journée, que faire maintenant), le lendemain (bilan d'un jour), chaque semaine (planning des équipes).
- **Décisions** prises grâce à la page :
  - renforcer ou réduire les effectifs d'une équipe, à une demi-heure donnée, un jour de semaine donné ;
  - recadrer les pauses et les déjeuners (quand, combien d'agents à la fois) ;
  - intervenir auprès de Voxnode quand des clients restent en file alors que des agents sont libres ;
  - comparer les deux plateformes (notre serveur, Voxnode) et décider de la répartition.

## 2. Questions, dans l'ordre (validées par le propriétaire)

1. Le service a-t-il été bon ?
2. Quand ça a coincé ?
3. Pourquoi ?
4. Combien d'agents prévoir (planning) ?

Contraintes du propriétaire : pas d'objectif, pas de seuil ; chiffres bruts et comparaisons, comme le Dashboard. Les données ne décident pas de la page : ce qui manque est calculé ou demandé à voxnode118.

## 3. Inventaire des données

Complet dans `inventaire.md` (API /pilotage champ par champ, anciennes pages Pilotage et WaitLoss, données jamais affichées, incohérences). Familles :

- **Appels** (table `calls`, par demi-heure de `called_at`) : appels, décrochés, perdus selon le moment (accueil ou attente imposée, attente d'un agent, inconnu), attente avant décroché (totale, d'un agent), temps avant de raccrocher, hors heures d'ouverture.
- **Agents, feuille de présence** (`agent_attendances`) : en poste, pauses, déjeuners, heures d'agents ; temps en appel (`talk_sec`) ; sonnés sans réponse (`agent_logs`).
- **Agents, téléphones minute par minute** (`ops_minutes`, depuis le 07/11/2026) : libres, en appel, en pause, en déjeuner, injoignables, par plateforme ; clients en attente et attente la plus longue.
- **Équipes** : heures, décrochés, par heure, temps en appel, pauses, sonnés sans réponse.
- **Modèle** (non mesuré) : agents nécessaires (Erlang C, dépend d'un objectif 90 % en N s) → écarté (pas d'objectif).

## 4. Définitions, fiabilité, plausibilité (réponses de voxnode118, vérifiées sur la production)

1. **Agents libres** (relevé chaque minute) : ping du softphone < 45 s, pas en pause, pas en appel, téléphone enregistré ; classé selon la plateforme du softphone. Mesure fiable de ce que voient nos pages ; l'état chez Voxnode n'est pas visible.
   - Notre serveur : 24 minutes d'attente sur 51 avec un agent libre le 30/11 (environ 1 libre).
   - **Voxnode : la quasi-totalité des minutes d'attente ont des agents libres** (347 sur 369 le 30/11). Croisé avec la liste d'appels de Voxnode : 7,1 agents en moyenne sans appel pendant qu'un client attendait. Chez Voxnode, après l'attente imposée (environ 150 s), 1/3 des appels vont directement à un agent, les 2/3 restent en file 130 s en médiane alors que des agents sont **libres selon nous et sans appel selon Voxnode ; cause non visible** (échantillon du 26/11, 09:00-13:00).
   - **Attente chez Voxnode bimodale** (vérifié appel par appel le 26/11, 1 327 décrochés) : 552 pris dès la fin de l'attente imposée (0 s de file), puis la plupart restent 1 à 3 min dans leur file (307 entre 61 et 119 s, 346 entre 120 et 170 s), même seuls en file avec 6 à 11 agents libres. D'où un « 9 sur 10 » d'environ 2 min 30 à presque chaque demi-heure. Cause non visible (minuteur ou sonnerie en cascade chez eux) : la question à poser à Voxnode, avec les exemples.
   - L'anomalie du 30/11 à 08:00 : serveur 6,2 libres, 0 perdu ; Voxnode 20,7 libres, 4 perdus, attentes jusqu'à 140 s.
   - ⇒ **Les attentes et les agents libres : toujours par plateforme, jamais cumulés** (un taux somme / somme est permis sur la ligne Total). Les nombres de clients à servir et d'agents (joignables, en poste, en pause) s'additionnent ; solde = libres − clients en attente, par plateforme ; pour « tout le centre » : somme des libres − somme des clients en attente, minute par minute, sur les minutes où les deux plateformes sont complètes ; clients à servir = en appel + max(0, en attente − libres), par plateforme, tout le centre = la somme (la non-distribution ne passe pas pour de la charge, et un agent qui sonne n'est pas disponible pour un autre).
   - Chez nous, l'attente d'un agent comprend toujours la sonnerie (jamais 0 s) ; un agent qui laisse sonner 15 s est mis en **pause automatique** dans la file alors que sa page le montre libre : la non-distribution existe aussi chez nous, mesurée exactement par le journal d'Asterisk.
2. **Fuseau** : pas de décalage (base en UTC, vérifié).
3. **Perdus** : faute d'agent = raccroché en attendant un agent après l'attente imposée ; pendant l'accueil = raccroché pendant le message ou l'attente imposée ; moment inconnu = non mesuré.
   - Notre serveur : mesuré depuis son démarrage (3/11). Voxnode : depuis le 7/11, à 10 s près ; **fiable à partir du 9/11** (avant, les perdus de Voxnode sont tous « moment inconnu »).
   - ⇒ Aucune comparaison de pertes par moment avant le 9/11.
4. **Attente imposée** : voulue (réglage du propriétaire, éventuellement selon l'opérateur ; les prioritaires n'en ont pas). Perdu pendant l'accueil = aucun agent, mais pas faute d'agents. **Décision** : jamais mélangé avec « faute d'agent » ; pas de « taux de décroché » unique qui les confond.
5. **Agents** : « en poste » vient de la feuille de présence, « libres / joignables » des téléphones. Un agent pointé dont la page est fermée n'apparaît nulle part côté téléphones (colonne à ajouter, valable à partir de sa création). **Sonnés sans réponse** : le relevé de la page agent en oublie ; pour notre serveur, le journal d'Asterisk est exact et distingue la sonnerie complète sans réponse (15 s) de la sonnerie refusée (2 à 7 s, l'appel part chez un autre agent).
6. **Équipe** : les décrochés sont déjà attribués à l'équipe de l'agent ; les perdus n'ont pas d'équipe.
7. **Demi-heures partielles** : seulement les demi-heures 07:30 et 08:30 le samedi (ouverture à 07:59 et 08:59 : une minute chacune), dont les appels sont déjà ramenés dans la première demi-heure ouverte : rien à faire. Présence avant l'ouverture : coupée aux heures d'ouverture (fait).

### Classement d'un appel mis en file (P3, règles arrêtées avec voxnode118, tours 5 à 10)
**Mis en file** = décrochés dont l'attente d'un agent est mesurée + perdus en attendant un agent, rangés par demi-heure d'entrée en file (décroché : décroché − attente ; perdu : fin − attente), comme l'attente d'un agent et les catégories ; Appels, Décrochés, Perdus pendant l'accueil et Moment inconnu restent par heure d'appel (sur une demi-heure, Mis en file peut donc dépasser Appels : infobulle). Voxnode à partir du 9/11. **Solde** d'une minute = agents libres − clients en attente ; un agent qui sonne pour un client n'est pas disponible pour un autre, donc un solde de 0 n'est pas un manque. Relevés retenus : ceux pris pendant l'attente et celui de la minute où elle commence (il décrit l'état jusqu'à 59 s avant l'arrivée : infobulle). Chaque appel va dans la première catégorie qui s'applique :
1. **Distribué aussitôt** — notre serveur (journal d'Asterisk, exact) : décroché dont l'attente ne dépasse la sonnerie gagnante que de 1 s au plus, sans sonnerie sans réponse avant ; ou perdu pendant la toute première sonnerie. Voxnode : attente ≤ 10 s (précision de la lecture, pas un objectif ; un agent qui sonne y est vu « sans appel » : infobulle).
2. **Agents non mesurés** — l'appel n'est pas distribué aussitôt et a besoin de minutes relevées (catégories 3, 4, 7) ou de la liste de Voxnode (catégorie 6) qui manquent : minute sans relevé complet, notre serveur avant le 7/11, Voxnode avant le 18/11 pour la catégorie 6 ; décrochés sans attente mesurée exclus (détail).
3. **Pas assez d'agents libres** — à au moins une minute de l'attente, solde < 0 sur sa plateforme et ≤ 0 sur l'autre (au relevé de la minute d'arrivée, pris avant le client : solde ≤ 0 sur sa plateforme). Infobulle : « dont N avec aussi un agent libre pendant l'attente ». Faits à côté : agents de sa plateforme en appel, en pause, en déjeuner, injoignables, en moyenne sur ces minutes (téléphones).
4. **Libres seulement sur l'autre plateforme** — à au moins une minute, solde < 0 sur sa plateforme (≤ 0 au relevé d'arrivée) et > 0 sur l'autre.
5. **Agent sonné, pas décroché** — notre serveur : au moins une sonnerie complète ou refusée sans réponse sur l'appel. Voxnode : « — ».
6. **Agent libre, non distribué** — notre serveur : pendant l'attente, un agent libre selon nos téléphones était retiré de la file après une sonnerie sans réponse (pause automatique). Voxnode : à au moins une lecture, agents libres selon nous et sans appel selon Voxnode plus nombreux que les clients en file (hypothèse : un agent sonne par client). Ailleurs, « libre » = libre selon nos téléphones : vérifié le 26/11, aucun de ces agents n'était en appel selon Voxnode (0,0 en moyenne).
7. **Attente sans cause trouvée** — aucune des précédentes, toutes les minutes mesurées.
Le manque (3, 4) passe avant 5 et 6 : « Agent libre, client resté en file » (= 5 + 6) ne compte que des appels qui n'ont jamais été à court d'agents ; chiffre prudent, qui fonde une intervention auprès de Voxnode. Précision : notre serveur exact pour 2, 5, 6 ; à la minute pour 1, 3, 4, 7 ; Voxnode à 10 s pour 2 et 6. Chez Voxnode, le sous-total 5 + 6 ne compte pas de sonneries (5 vaut « — »). Attente d'un agent : sonnerie comprise sur les deux plateformes, Voxnode à 10 s près.

**Minutes** : chaque mesure par plateforme garde ses propres minutes complètes (une panne de lecture chez Voxnode ne retire rien chez nous) ; les mesures de tout le centre et le détail utilisent les minutes où les deux plateformes sont complètes ; chaque champ porte son nombre de minutes.

**Feuille de présence** : les pauses et les déjeuners sont des périodes à part du travail. Heures d'agents = travail seulement ; les parts du bloc 4 se calculent sur le **temps pointé** (travail + pause + déjeuner).

## 5. À faire produire par voxnode118 (après revue, tour 1)

- **P1. Charge et manque, minute par minute**, par plateforme et pour tout le centre, par demi-heure et par jour, sur les minutes complètes : clients à servir (en appel + max(0, en attente − libres) : moyenne, 9 min sur 10) ; agents manquants et libres sans client (solde, voir P13) ; minutes en manque, manque le plus fort ; faits de la catégorie 3 (minutes au solde < 0 sur sa plateforme et ≤ 0 sur l'autre) ; joignables (moyenne, 9 min sur 10).
- **P2. Attente d'un agent avant décroché** : médiane, 9 sur 10, la plus longue, nombre mesuré. Une seule source pour tous les blocs.
- **P3. Classement des appels mis en file** : catégories 1 à 7 de l'encadré « Classement d'un appel mis en file » (une seule définition), avec les perdus de chacune.
- **P4. Sonneries, notre serveur** (journal d'Asterisk) : sonnerie complète sans réponse, sonnerie refusée ; par agent, équipe, demi-heure.
- **P5. Décrochés par l'équipe.**
- **P6. Agents pointés, téléphone absent** (à partir de sa création).
- **P7. Exemples d'appels laissés en file chez Voxnode** avec un agent libre (heure, attente, agents libres selon Voxnode, identifiant d'appel).
- **P8. Période précédente** de même longueur.
- **P9. Coupure à une heure** (`until`) pour comparer aujourd'hui et J-7 sur les demi-heures dont tous les appels sont terminés.
- **P10. Semaines calendaires** (lundi au dimanche) pour Semaine et 4 semaines.
- Infobulles du solde : agents libres selon nos téléphones, y compris chez Voxnode quand il ne leur distribue pas les appels (en trop au sens de la capacité, que le régulateur peut déplacer) ; chez nous, un agent en pause automatique de la file compte comme libre (faible effet). Les agents manquants valent 0 la plupart du temps : « 0 » sans fond.
- **P13. Solde minute par minute** (libres − clients en attente), par plateforme et pour tout le centre : **agents manquants, 9 min sur 10** (90e centile de max(0, en attente − libres)) et **libres sans client, 9 min sur 10** (10e centile de max(0, libres − en attente), champ surplusLow) ; plus en pause au plus et joignables au moins 9 min sur 10 (faits). Aucune minute exclue.
- État (30/11 soir) : P1, P2, P5, P8, P9, heures coupées, règle symétrique de « tout le centre » prêts à relire ; P10 en test ; non poussés.
- **P12. Jour par jour par plateforme** (days[].server, days[].voxnode). Champs ajoutés : appels vers l'agent IA, part des minutes relevées complètes, durée moyenne en appel par demi-heure.
- **P11. Perdus non servis ensuite** (même numéro, servi avant la fin du même jour, sur les deux plateformes ; masqués à part) et séparation des perdus pendant le message d'accueil / pendant l'attente imposée.
- Rétention de `voxnode_feed_log` portée à 90 jours (à pousser avant le 2/12 03:20).

## 6. Plan de la page (version 11, après revue, tour 10)

**Titres** : « Service » (page) · « Le service » · « Demi-heure par demi-heure » · « Jour par jour » · « Semaine par semaine » · « Semaine type » · « Appels mis en file » · « Équipes ».

**En-tête** : période (`ui-seg` : Jour · Semaine · 4 semaines ; semaines calendaires) puis un composant de date à trois modes, issu de `DayStepper` (jour ; « Semaine du 23 novembre » ; « 2 nov. – 29 nov. », flèches semaine par semaine) ; à droite, pour aujourd'hui, « Actualisé il y a N s ». Pas de filtres.

**Plateforme** : un seul paramètre (dans l'adresse, par défaut Notre serveur), `ui-seg` Notre serveur | Voxnode répété dans les outils de chaque bloc qui ne montre qu'une plateforme, synchronisé. La grille ajoute « Tout le centre » pour les mesures d'agents ; les autres blocs gardent leur dernier choix.

**Comparaisons** : Jour à J-7 (aujourd'hui, les deux côtés coupés à la dernière demi-heure dont tous les appels sont terminés ; les demi-heures suivantes portent « en cours » au bloc 2 et ne comptent pas au bloc 1, dit dans son sous-titre) ; Semaine et 4 semaines à la période précédente de même longueur. L'écart se calcule seulement sur des jours couverts des deux côtés pour la mesure (même nombre de jours), sinon « — ». Mesures qui ne couvrent qu'une partie de la période : « sur N jours ».

**Ordre** — Jour : 1 Le service · 2 Demi-heure par demi-heure · 3 Clients mis en file · 4 Équipes. Semaine : 1 · Jour par jour · Demi-heure par demi-heure (7 dates) · Clients mis en file · Équipes. 4 semaines : 1 · Semaine par semaine · Semaine type · Clients mis en file · Équipes.

**Règles communes** : écart par colonne — volumes (appels, décrochés, perdus, heures) en % ; parts en pt ; attentes en s ; agents et bloc 3 sans écart. Conventions du Dashboard (valeur, écart dessous, une bascule Écart / Valeur comparée par tableau comparé, total en tête, `td.strong` pour les chiffres qui répondent à la question, infobulle de définition sur chaque en-tête, en-têtes de groupe `tr.grp` et en-têtes sur deux lignes, à ajouter à `theme.css`). Attentes au format `wait` de Live (« 1 min 12 », « 45 s »), écart en s ; volumes en %, parts en pt. Couleur de l'écart : en attente du propriétaire ; le prototype montre les deux.

**Les mêmes noms partout** : *Mis en file* (passés en file d'attente d'un agent, distribués aussitôt compris) · *Perdus en attendant un agent* · *Attente d'un agent, 9 sur 10* · *Agent libre, client resté en file* (agent sonné sans réponse + agent libre non distribué) · *Libres seulement sur l'autre plateforme* · *Pas assez d'agents libres* · *Agents manquants, 9 min sur 10* · *Libres sans client, 9 min sur 10* · *Clients à servir* (en appel + clients en attente au-delà des agents libres) · *Joignables* · *En poste*, *En pause*, *En déjeuner* (agents, feuille de présence ; « téléphone en pause » pour les téléphones, dans le détail). Appels sauf pour les agents (une décimale) ; minutes seulement dans le détail.

**Bloc 1. Le service** (Q1) — sous-titre « aux heures d'ouverture · vs lundi 23 novembre » (aujourd'hui : « …, jusqu'à 18:30 », et tous les blocs coupés à la même heure). Lignes : Total, Notre serveur, Voxnode.
Colonnes : Appels | Décrochés ‖ **Perdus en attendant un agent** : **en % des mis en file** | appels | dont jamais servis dans la journée ‖ **Autres perdus** : pendant l'accueil | moment inconnu ‖ **Attente d'un agent** : **9 sur 10** | médiane.
- Infobulles : Appels (heures d'ouverture, sans tests ni agent IA, donc différents du Dashboard ; part de la plateforme ; = décrochés + perdus + ni décrochés ni perdus) ; en % des mis en file (perdus en attendant un agent / mis en file, nombre de mis en file ; Voxnode depuis le 9/11 ; moment inconnu hors du calcul) ; dont jamais servis dans la journée (parmi les perdus en attendant un agent, numéro non servi avant la fin du jour, deux plateformes, masqués exclus) ; pendant l'accueil (message ou attente imposée) ; attentes (décrochés seulement, sonnerie comprise, nombre mesuré, plus longue attente ; Voxnode à 10 s près).
- Total : « — » pour les attentes ; « en % des mis en file » sur les jours couverts par les deux plateformes. Outils : bascule Écart / Valeur comparée ; « Détail des appels › ».

**Bloc 2. Demi-heure par demi-heure** (vue Jour, Q2, Q3 et Q4 du jour) — sous-titre : la plateforme choisie ; outils : plateforme. Lignes : demi-heures ouvertes jusqu'à la demi-heure en cours (pastille `ui-now` « en cours »), d'une ligne. Pas de total, pas d'écart, pas de fond. Strong : Perdus.
Groupes (libellé complet = groupe + colonne) : **Mis en file** Appels | Perdus | Attente, 9 sur 10 ‖ **Client resté en file** Agent libre | Libres seulement sur l'autre plateforme | Pas assez d'agents libres ‖ Agents manquants, 9 min sur 10 ‖ **Tout le centre** (feuille de présence, en infobulle) En poste | En pause | En déjeuner.
- Clic : **détail de la demi-heure**, une valeur par ligne, en 4 parties : (1) faits : appels et appels de J-7, perdus par moment, attente médiane, 9 sur 10, plus longue, nombre mesuré ; (2) le tableau du bloc 3 pour cette demi-heure ; (3) agents, colonnes Notre serveur | Voxnode | Tout le centre (minutes où les deux plateformes sont complètes) : clients à servir (moyenne ; 9 min sur 10), joignables (moyenne ; 9 min sur 10), libres (moyenne), agents manquants (9 min sur 10), manque le plus fort, minutes en manque, libres sans client (9 min sur 10), injoignables, téléphone en pause (9 min sur 10), pointés sans téléphone (P6), durée moyenne en appel ; (4) par équipe : en poste, en pause, en déjeuner, sonneries complètes sans réponse, sonneries refusées ; lien « Les N appels perdus › ».

**Jour par jour / Semaine par semaine** — outils : plateforme ; pas de total ; colonnes du bloc 1 plus Agent libre, client resté en file ; écart à J-7 (ou S-1) ; clic : la vue Jour (ou Semaine) ; jour fermé : « Fermé » dans le libellé, « — » dans les cellules, appels hors heures dans l'infobulle.

**Demi-heure par demi-heure, plusieurs jours** (Semaine : « Demi-heure par demi-heure », 7 dates ; 4 semaines : « Semaine type », « sur N jours » sous un jour s'il en manque) — outils : bouton qui affiche la mesure choisie (menu de 280 px) ; sélecteur remplacé selon la mesure : plateforme (Notre serveur | Voxnode | Tout le centre pour les mesures d'agents) ou équipe (feuille de présence).
Menu, à intercalaires : *Mis en file* — Appels · Perdus · Attente, 9 sur 10 ; *Client resté en file* — Agent libre · Libres seulement sur l'autre plateforme · Pas assez d'agents libres ; *Agents* — **Agents manquants, 9 min sur 10** · Libres sans client, 9 min sur 10 · Clients à servir ; *Feuille de présence* — En poste · En pause · En déjeuner. Un nombre par case. Mesure par défaut : tranchée au prototype sur les données réelles (agents manquants, minutes en manque, ou mesure signée).
- **Q4** : combien d'agents manquent, combien restent libres sans client, demi-heure par demi-heure, pour tout le centre ou par plateforme ; quand tombent pauses et déjeuners par équipe. Le détail d'une case reprend la partie (3) et (4) du détail de la demi-heure, avec En poste à côté des agents manquants.
- Volumes en moyenne par jour ; attentes et « 9 sur 10 » sur toutes les valeurs réunies ; agents en moyenne.
- Fond : rampe neutre (encre, à ajouter à `theme.css`), 0 sans fond, autant de niveaux de même effectif que de valeurs distinctes (5 au plus), légende par plages.

**Bloc 3. Appels mis en file** (Q3) — `ui-card fit`. Lignes : **Mis en file** (total en tête, dont les perdus = Perdus en attendant un agent du bloc 1, répétition voulue pour vérifier la somme) · Distribué aussitôt · Pas assez d'agents libres · Libres seulement sur l'autre plateforme · **Agent libre, client resté en file** (sous-total, hors somme) : agent sonné, pas décroché · agent libre, non distribué · Attente sans cause trouvée · Agents non mesurés. Colonnes : **Notre serveur** Appels | Perdus ‖ **Voxnode** Appels | Perdus ; sous chaque nombre d'appels, sa part de Mis en file (gris). « — » pour Voxnode en « agent sonné, pas décroché ». Pas d'écart. Somme des catégories = Mis en file.
- Infobulles : définitions par plateforme (Voxnode à 10 s près) ; sur chaque cellule « Pas assez d'agents libres » : « N en appel · N en pause (téléphone) · N injoignables » en moyenne sur ces minutes.
- Voxnode à partir du 9/11 ; avant le 18/11, ce qui demande leur liste tombe en « Agents non mesurés ». Couverture « sur N jours » dans le sous-titre.
- Lien : « Exemples d'appels non distribués chez Voxnode › » (P7).

**Bloc 4. Équipes** — lignes : Total, chaque équipe, Sans équipe. Colonnes : Heures d'agents | Décrochés | Décrochés par heure d'agent ‖ **Part du temps pointé** Temps en appel | Temps en pause | Temps en déjeuner ‖ **Sonneries, notre serveur** Complètes sans réponse / 100 décrochés | Refusées / 100 décrochés (sur les décrochés de l'équipe sur notre serveur). Heures d'agents : temps de travail ; parts : temps pointé (infobulle du groupe). Tout coupé aux heures d'ouverture ; même comparaison que le bloc 1. Sert Q3 et Q4.

**Fenêtre Détail des appels** — trois tableaux : *Décrochés* (par attente d'un agent et par attente totale ; attente imposée faite ; non suivis chez Voxnode) · *Perdus* (selon le temps avant de raccrocher et le moment : message d'accueil, attente imposée, en attendant un agent, inconnu ; temps avant de raccrocher des perdus en attendant un agent ; numéros masqués) · *Ni décrochés ni perdus* (et appels vers l'agent IA, hors heures d'ouverture). En note : part des perdus dont on connaît le moment, des décrochés dont l'attente est connue, des minutes relevées complètes. Aujourd'hui : coupée à la même heure que les blocs.

**Écarté** : besoin d'agents ; niveaux de couleur à seuil ; « plus de 5 min » en colonne ; classement des pires créneaux ; filtres ; attente totale au bloc 1 ; comparaison sur la demi-heure et les clients mis en file ; « 12 / 15 » ; heures d'équipe par plateforme ; sous-catégories de « pas assez d'agents libres » ; « Tout le centre » hors de la grille ; 12 et 26 semaines (en attendant les relevés) ; bloc 3 avant le bloc 2 (ordre des questions).

## 7. Livraisons de voxnode118 (01/12)
- **P3 notre serveur** livré : `queueCauses` complet sur les deux plateformes, `rang` (agent sonné, pas décroché) pour notre serveur, null chez Voxnode ; `listDays` / `listQueued` pour les deux (depuis le 18/11). « Agent libre, non distribué » chez nous : presque toujours 0, réel (le 26/11, agent libre 16 fois sur 214 passages pendant 161 pauses automatiques).
- **P4** livré : `teamSummary[].rings*` (complète = 14 s et plus, refusée = plus courte ; pour 100 décrochés de l'équipe chez nous), `cells[].ringsByTeam`, `ringsByAgent` (non affiché : pas prévu au plan).
- Case à plusieurs dates : `realWait.n` = moyenne par date, `nTotal` = total ; dates écartées exclues des attentes.
- **Sonneries par agent** : clic sur une ligne d'Équipes (ou Total) → fenêtre « Sonneries sans réponse », agents du plus au moins sonné, Total en tête (`ringsByAgent`, sur la période ; pas de détail par jour). Refusée : le téléphone de l'agent a rejeté l'appel en moins de 14 s (micro refusé, refus, poste occupé) ; l'agent est ensuite retiré de la file jusqu'à sa reprise. Un taux d'équipe élevé vient souvent d'un ou deux postes (Lamia, 4 semaines : 28 pour 100, surtout deux postes).

## 8. Décisions du tour 4 appliquées (tri-tour4.md, 01/12)
- Bloc 1 et Jour/Semaine par semaine : exactement les mêmes colonnes ; « Agent libre, client resté en file » n'est plus qu'au bloc Appels mis en file.
- En-têtes sur deux lignes au plus : précision en sous-ligne (« Agents manquants / 1 min sur 10 »), en-têtes d'un ou deux mots sur une ligne (règle de ModelTable), largeur propre (`cols[i].w`) pour une colonne dont l'en-tête ne tient pas.
- Sélecteur Écart / Valeur comparée dans l'en-tête de la page ; « vs » dit les jours réellement comparés (semaine en cours : « vs les mêmes jours de la semaine du … (N j) »).
- % des mis en file du Total : sur les jours où les pertes des deux plateformes sont mesurées, « sur N jours » en infobulle.
- Bloc 3 : écart de la part avec la période comparée, en points (J-7 ; semaine et 4 semaines : somme des jours comparés, seulement à nombre de jours classés égal) ; Total nommé « Total » ; « — » dans Part quand la mesure n'existe pas.
- Fenêtres : une largeur par fenêtre ; écart J-7 sur toutes les rangées de la fenêtre d'une demi-heure ; « Tout le centre » pour les agents ; attente imposée en section ; « Ni décrochés ni perdus » en rangée de Perdus ; lien « Les N appels perdus » filtré sur la demi-heure (nouveaux paramètres `time_from` / `time_to` de /calls).
- **Non livré par l'API** : « pointés sans téléphone » (P6) et la durée moyenne en appel par plateforme. « Téléphone en pause, 9 min sur 10 » est ajouté (livré).
- **Point ouvert (tour 5, O10)** : la durée moyenne en appel (`agents.talkAvgSec`) n'est pas livrée non plus pour tout le centre ; la rangée de la fenêtre d'une demi-heure n'apparaît que si l'API la donne. Question pour voxnode118 (à poser par le coordinateur) : peut-elle être livrée, et par plateforme ?
- Sonneries : le Total (somme / somme des décrochés chez nous) est juste ; l'attendu de 5,4 de la revue reposait sur les décrochés des deux plateformes. Vérifié : 126 / 2 556 = 4,9.

## 9. Appels rejetés (rejoint Service, demande du propriétaire)

### Étape 1. Comprendre
- **Qui, quand, quelle décision** : les responsables, le jour même ou le lendemain. Décision : faire réactiver, prolonger ou rediriger un numéro que des clients appellent encore après sa fin d'assignation ; repérer une company ou une source dont les numéros sont rappelés longtemps après ; repérer une anomalie (numéro assigné mais rejeté).
- **Question** : « Des clients nous appellent-ils sur des numéros éteints ? Lesquels, et combien ? »
- **Inventaire de l'ancienne page /rejected-calls** (contrôleur, RejectedCallAnalyzer, Vue ; lus comme inventaire seulement) :
  - données : par jour du mois, rejetés, appelants déjà clients / nouveaux (avec part), 11 tranches de temps depuis la fin de l'assignation, « pas assigné aujourd'hui », « anomalie » (affichée seulement s'il y en a) ; Total en tête ;
  - fenêtre d'un jour : heure, appelant, déjà client (date du premier appel abouti) ou nouveau, numéro appelé, source, company, raison, délai, répétitions ;
  - actions : choix du mois, filtres source / company / provider, clic sur un jour.
- **Définitions** (lues dans le code, glossaire §5) : `disabled_calls`, de 8:00 à 20:00 hors dimanche (Paris), répétitions de l'opérateur réunies (même couple appelant/numéro à moins de 300 s, fenêtre glissante) ; déjà client = au moins un appel abouti avant (table `calls`) ; raison selon `assignment_history`.
- **Plausibilité** (base locale, qui s'arrête au 19/10 pour cette table) : 15/10, 257 lignes brutes de 8:00 à 20:00, 110 couples appelant/numéro, 142 rejetés après regroupement, 77 numéros ; 75 appelants connus, 67 nouveaux. Le 08/10 : 255.
  **Correction (tour 5, A4)** : la base locale n'a **aucun rejet avant 12:01** (heure de Paris) le 15/10 et avant 11:17 le 08/10 (premiers `called_at` : 10:01:48 et 09:17:26 UTC). Le 15/10 et son J-7 sont donc deux demi-journées tronquées différemment : le −44,3 % et les écarts par tranche ne sont pas des chiffres de production. La plausibilité de volume reste à faire sur une journée complète de production (novembre).
  Après le tour 5 (classement quel que soit le jour) : 15/10 = 10 (moins de 15 min) + 14 (15 min à 1 h) + 48 (1 h à 8 h) + 40 (8 h à 24 h) + 30 (plus d'un jour) + 0 (sans assignation) = 142 ; 0 numéro sur 77 avec une fin d'assignation postérieure à son dernier rejet, 0 appel sur 142 avec une fin postérieure à l'appel (avant : 15 numéros sur 77).
- **Ce qui manquait** : le détail par numéro, la company et la source **de l'assignation terminée** (et non celles du numéro aujourd'hui), la fin de cette assignation, la comparaison. Ajouté dans 118dash (`RejectedCallController@service`, `@serviceCalls`).

### Étape 2. Plan du bloc « Appels rejetés » (dernier bloc de la page)
- Sous-titre : « sur un numéro inactif, de 8:00 à 20:00 · vs … » (même gabarit que les autres blocs).
- Tableau (ModelTable) : Total en tête (« N numéros ») puis les 10 numéros les plus rejetés ; libellé = numéro, sous-ligne = company · source de la dernière assignation. Colonnes : Rejetés (écart) ‖ **Appelant** Déjà client | Nouveau ‖ **Depuis la fin de l'assignation** Moins de 15 min | 15 min à 1 h | 1 h à 8 h | Plus de 8 h | Pas assigné ce jour-là | Assigné (anomalie, seulement s'il y en a) ‖ Fin d'assignation (date et heure).
- Écart : Total sur toutes les colonnes ; un numéro sur ses rejetés seulement (rejetés du même numéro sur la période comparée).
- Lien « Les N numéros › » : tous les numéros, même tableau. Clic sur un numéro : ses appels un par un (heure, appelant, déjà client depuis le …, temps depuis la fin d'assignation, répétitions). Clic sur le Total : les 13 raisons avec part et écart, jour par jour (semaine, 4 semaines), et les appels un par un (un jour).
- Sans rejet : « Aucun appel rejeté. » et le chiffre de la période comparée.
- **Décisions** : les 11 tranches sont réunies en 4 colonnes dans le bloc (rien n'est perdu : les 11 sont dans la fenêtre du Total, le délai exact sur chaque appel). Pas de filtre source / company / provider (la page Service n'en a pas ; la company et la source sont sur chaque ligne) : **point ouvert pour le propriétaire**. Le choix du mois est remplacé par les périodes de la page.
- **Tour 5 (revues de la page réelle)** : tranches quel que soit le jour (8 h à 24 h, plus d'un jour, sans assignation, à la place de « plus de 8 h » et « pas assigné ce jour-là ») ; fin de l'assignation, company et source prises sur l'assignation qui précède le dernier rejet du numéro, réassignation en infobulle et dans la fenêtre du numéro (lien « Fiche du numéro ») ; « Connu / Nouveau » à la place de « Déjà client / Nouveau » (le calcul compte tout appel reçu, décroché ou non) ; part des appelants et écart en points dans la fenêtre du Total ; listes d'appels par ModelTable (défilement en largeur, Heure figée) ; numéro inconnu de 118dash affiché par son numéro appelé ; « Aucun rejet enregistré depuis le … » quand la table s'arrête avant la période.
- **Revue du plan (étape 2) et prototype (étape 3) : pas faits** pour ce bloc, développé directement à la demande du coordinateur ; le tour 5 l'a revu sur la page réelle. Point ouvert : une revue sur une journée complète de production (la table locale s'arrête au 19/10).
