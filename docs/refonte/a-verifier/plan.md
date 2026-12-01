# Appels à vérifier : plan de la page

Méthode : CLAUDE.md, « Refonte d'une page : méthode OBLIGATOIRE ». Étapes faites ici : 0 (table rase, sur le papier), 1 (comprendre) et 2 (plan). Revue du plan : tour 1 fait (voir `revues.md`), §7 réécrit en conséquence.

Périmètre : `/calls-to-review`, `CallReview.vue` (456 lignes), `CallReviewController` (249 lignes), `CallPlayButtons.vue`, `useReportedCalls.ts` (pastille du menu). Menu cible (architecture.md) : groupe **Appels**, entrée « À vérifier ».

## 0. Table rase

- L'ancienne page n'a servi que d'inventaire (§3). Aucun bloc, libellé, seuil, calcul ni mise en page n'en est repris tel quel. Chaque reprise est une décision écrite (§5).
- Rien n'a été supprimé dans le code. La consigne de ce chantier interdit de toucher à l'application avant l'étape 4. À l'étape 4, `CallReview.vue` sera remplacée en entier (fichier neuf, aucun composant shadcn ni `PageHeader`, `FilterBar`, `FilterSelect`, `DataTable`).

## 1. Qui, quand, pour quelle décision

- **Qui.** Le propriétaire et les responsables des centres (Madagascar, Lamia, Maroc), sur un compte partagé. Chaque responsable s'occupe surtout des agents de son centre (centre déduit du préfixe de l'agent : `dedi` = Madagascar, `prepose` = Lamia, etc., `config/callcenters.php`).
- **Quand.**
  - Le matin, sur la veille, et pendant la journée : passer les appels raccrochés par les agents et les transferts discutables. C'est le geste quotidien (13 à 37 raccrochés par jour).
  - Quand la pastille rouge du menu s'allume (un agent a signalé un appel) : écouter tout de suite. C'est rare (1 signalement sur 30 jours en base locale, question D8).
  - Chaque semaine : quels agents reviennent le plus souvent, pour un recadrage ou une formation.
- **Décisions prises grâce à la page.**
  - Recadrer ou former un agent : raccroché sans bonne raison, transfert vers la marque alors que Backup était proposé.
  - Mettre un appelant sur liste noire (client insultant ou suspect), ou constater qu'un appelant déjà sur liste noire a encore été servi.
  - Faire vérifier le réseau d'un agent dont l'audio est souvent mauvais. C'est technique : rien n'est reproché à l'agent.
- **D'où l'on arrive.**
  - Aujourd'hui : du menu seulement, avec la pastille « signalés aujourd'hui ». Aucune autre page n'a de lien vers celle-ci (recherche dans `resources/js/pages`).
  - Cible (§6) : de la fenêtre d'un agent de Live, d'Alertes agents (un agent) et de Qualité (appels dégradés).
- **Où l'on va.**
  - La fiche de l'appel (`/calls/{id}`).
  - La liste noire : fiche de l'appelant, ou ajout.
  - Les autres appels de l'appelant, dans Appels (`/calls?caller=`).
  - La journée de l'agent (Alertes agents, Live).

## 2. Questions, dans l'ordre

1. **Y a-t-il quelque chose d'urgent ?** Combien d'appels de chaque cas sur la période, et en particulier les signalés par un agent. Est-ce plus ou moins que d'habitude ?
2. **Quels appels écouter, et lesquels d'abord ?** La liste, filtrable par cas, centre et agent, chacun avec son motif, et l'écoute en un clic.
3. **Que s'est-il passé sur cet appel ?** Ses cas et motifs en entier, son déroulé, l'appelant (liste noire, ses autres appels), et pour l'audio, le réseau de l'agent et sa journée.
4. **Quels agents reviennent le plus ?** Le nombre de cas par agent, rapporté à ses appels décrochés.

L'ordre suit l'usage. Les questions 1 et 2 servent à chaque visite. La question 4 sert surtout sur une semaine ou 4 semaines. La question 3 se règle dans la fenêtre d'un appel.

## 3. Inventaire complet : ce que l'ancienne page montre et permet (rien ne se perd)

### 3.1 Filtres et état
| Élément actuel | Détail | Devenir (§5) |
|---|---|---|
| Période | Aujourd'hui, Hier, 7 jours, 30 jours (glissants, jours de Paris) | Jour / Semaine / 4 semaines avec les steppers (comme Service). Tout jour passé devient accessible |
| Agent | liste avec recherche (`FilterSelect`) ; liste = agents ayant au moins un cas sur la période | pastille Agent de `FilterPills` |
| Cas | 6 cases à cocher, toutes cochées par défaut, chacune avec son nombre sur la période ; « Signalé » en rouge si > 0 | pastille Cas de `FilterPills` ; les nombres passent dans le bloc 1 |
| Cas masqué si sa colonne n'existe pas (`against`, `recall`) | test `Schema::hasColumn` gardé 1 h en cache | gardé (« — » dans le bloc 1, et le cas n'est pas proposé dans le filtre) |
| Effacer les filtres | `FilterBar` | « Effacer les filtres » de `FilterPills` |
| État dans l'adresse | **non** : un rechargement perd tout | filtres et période dans l'adresse (`useFilters`) |

### 3.2 Les six cas (définitions lues dans le code et le glossaire)
| Cas | Condition SQL | Motif affiché | Source |
|---|---|---|---|
| Signalé par l'agent | `phone_reported_by_agent = 1` | `phone_reported_by_agent_reason`, affiché **brut** : `client_is_suspect`, `client_is_insulting` | poste agent (voxnode118) |
| Raccroché par l'agent | `phone_agent_hangup = 1` | `phone_agent_hangup_reason` (texte libre, jusqu'à 85 signes) | poste agent |
| Liste noire | `blacklist_id IS NOT NULL` | `blacklist.note` | import voxnode118 |
| Contre la suggestion | `transfer_against_advice = 1` | « Backup proposé → transféré vers {marque} » (+ « renvoyé au service interne » si `brand_phonenumber` finit par le numéro de BACKUP) ; durée du transfert dans la fenêtre | colonne voxnode118 |
| Rappel transféré à la marque | `transfer_recall_to_brand = 1` : le client avait déjà appelé pour cette marque dans les 48 h, Backup était proposé d'abord, et l'agent a quand même transféré vers la marque (en-tête de CallReviewController) | « Transféré vers {marque} » ; la fenêtre montre l'appel précédent | colonne voxnode118 |
| Audio mauvais | `audio_quality < 3.6` | score « 79 % (3,48) », en orange ou rouge | softphone agent |

Tous ces cas portent sur `calls`, tests exclus (`Call::excludeTests`), dans les bornes `called_at` des jours de Paris converties en UTC. Un appel peut avoir plusieurs cas : il compte une fois dans la liste et une fois dans chacun de ses cas.

### 3.3 Bloc « Par agent »
- Colonnes : Agent, une colonne par cas proposé, À vérifier, Appels décrochés. Le titre porte le nombre d'agents.
- **À vérifier** = appels de l'agent ayant au moins un des cas **cochés**.
- **Appels décrochés** = `phone_answered_at` non nul, même période, tests exclus.
- Agents : tous ceux qui ont au moins un cas sur la période, même quand un agent est choisi. Tri : À vérifier décroissant, puis nom.
- « Signalés » en rouge et gras ; les zéros en gris clair.
- Clic : choisit l'agent dans le filtre (la ligne reste marquée) et fait défiler jusqu'à la liste. Un nouveau clic retire le choix.

### 3.4 Liste des appels
- Paginée par 50, triée de la plus récente à la plus ancienne. Le titre porte le total ; en bas, « Page N sur M · N appels », avec Précédent et Suivant.
- Colonnes :
  - Date (« 19/10 21:22 ») ;
  - Agent (`agentLabel` : « Service 118500 » pour le service interne, « Agent IA » pour `ai`) ;
  - Appelé (118 500, 11876, RTBE, sinon « Support ») ;
  - Appelant (`formatPhone`) ;
  - Cas (une pastille par cas, rouge pour Signalé) ;
  - Détail (un motif par cas, aligné sur sa pastille) ;
  - Marque ;
  - Durée agent (m:ss) ;
  - Conversation (boutons ▶ Agent et ▶ Transfert, ou « Pas d'enregistrement »).
- Clic sur la ligne : ouvre la fenêtre de l'appel, sans lancer le son. Seul ▶ lance l'écoute.

### 3.5 Lecteur (barre fixée en bas)
- Contenu : lecture/pause (avec chargement), appelant · agent, jour, heure et partie écoutée (« conversation agent » ou « transfert »), position et durée, barre de défilement.
- Commandes : bascule « Partie agent / Partie transfert », vitesse 1 / 1,25 / 1,5 / 2×, « Détail » (ouvre la fenêtre de l'appel), fermer.
- À la fin de la partie agent, la partie transfert s'enchaîne si elle existe. Une erreur de lecture s'affiche dans la barre.
- Le lecteur reste utilisable devant la fenêtre ouverte.

### 3.6 Fenêtre d'un appel (`GET /data/calls-to-review/{id}`)
- **Titre et sous-titre**
  - Titre : « Appel du 19/10 21:22 ».
  - Sous-titre : agent · appelant vers appelé · Marque.
  - Boutons ▶ Agent et Transfert.
- **Cas** : une ligne par cas, avec le motif en entier.
  - Audio : pertes reçues et envoyées (%), gigue max, aller-retour moyen et max (table `call_quality`). Puis « {agent} ce jour-là : N appels en audio mauvais sur M mesurés, note moyenne … » (jour de Paris).
  - Contre la suggestion : durée du transfert.
- **Déroulé** : Durée totale, Avec l'agent, Transfert, Raccroché par (`who_hangup` : L'appelant, L'appelé, Inconnu, Appel rejeté).
- **Appelant**
  - Nombre total de ses appels (toutes dates).
  - Bandeau rouge s'il est sur liste noire : date d'ajout, note, origine, même si l'appel est antérieur à l'ajout.
  - Ses 20 derniers autres appels : Date, Agent, Marque, Durée agent, Cas (pastilles, motif en infobulle), Conversation (▶).
- **Pied** : « Ouvrir la page de l'appel » (`/calls/{id}`).
- Chargement : 3 blocs gris. Erreur : « Chargement impossible : … ».
- Données chargées mais jamais affichées : `quality.jitter_median_ms`.

### 3.7 Pastille du menu
- Nombre d'appels **signalés par l'agent aujourd'hui** (jour de Paris), le même que le cas Signalé sur « Aujourd'hui ».
- Relu au plus toutes les 60 s (`useReportedCalls`). Rouge.

### 3.8 Actions
- Écouter (agent, transfert), changer de vitesse, se déplacer dans l'enregistrement.
- Filtrer : période, agent, cas. Choisir un agent depuis le classement. Paginer.
- Ouvrir la fenêtre d'un appel, puis ouvrir sa page.
- **Aucune écriture.** On ne peut ni marquer un appel comme vérifié, ni mettre l'appelant sur liste noire depuis la page.

## 4. Données réelles (base locale, lecture seule, le 01/12/2026)

La base locale s'arrête au **19/10/2026** (`max(called_at)`, à 2 appels près du 9/11). Elle n'a **pas** les colonnes `transfer_against_advice` et `transfer_recall_to_brand` : ces deux cas n'y existent pas. Chiffres du 08/10 au 19/10 (jours de Paris approchés à UTC+1) :

| Mesure | Volume observé | Conséquence pour la page |
|---|---|---|
| Appels par jour de semaine | 3 150 à 4 830, dont 2 200 à 3 430 décrochés | — |
| Audio < 3,6 | 143 à 230 par jour (≈ 7 % des mesurés) ; dont < 3,1 : 65 à 111 | **9 appels à vérifier sur 10 sont des cas audio.** Sans filtre, la liste est noyée par l'audio |
| Raccroché par l'agent | 13 à 37 par jour ; sur 30 jours (20/09-19/10), 27 raccrochés sur 501 (5,4 %) ont aussi un audio < 3,6 | le cas « humain » le plus courant, et presque toujours sans problème de réseau : la bascule Comportement / Audio les sépare sans perte |
| Signalé par l'agent | 60 **depuis toujours**, le dernier le 22/09 ; motifs : `client_is_suspect` (42), `client_is_insulting` (18) | rare : la pastille rouge s'allume rarement, ce qui est justement ce qui la rend lisible |
| Liste noire | **0 appel** avec `blacklist_id` dans toute la base, alors que la table `blacklist` a 2 426 lignes | à expliquer par voxnode118 (D2) |
| Appels avec au moins un cas | 167 à 254 par jour de semaine ; ≈ 5 000 sur 30 jours | 1 à 6 pages de 50 sur un jour, une centaine sur 4 semaines |
| Agents avec au moins un cas | 45 sur une journée (19/10), 51 sur 30 jours | le classement est long : il faut un tri, une part et une recherche |
| Agents les plus touchés (30 j) | dedi014 : 345 audio sur 966 mesurés, score moyen 3,64 ; prepose951 : 152 sur 451, 3,64 ; un agent ordinaire comme dedi030 : 43 sur 973, 4,16 | plausible : réseau de l'agent. La fenêtre doit montrer la journée de l'agent |
| Motifs de raccroché | « le client ne parle pas » (179), « Le client refuse le transfert » (73), « personne ne parle » (30), « . » (12), « ko » (4)… | texte libre, souvent vide de sens : à afficher tel quel, entier, sans retouche |
| Enregistrements | 1 cas audio sans enregistrement sur 30 j, 0 raccroché sans enregistrement | « Pas d'enregistrement » reste un état à prévoir |
| Appelé | 694 appels vers 118500 et 3 vers RTBE sur 30 j ; tout le reste est un 089x, donc affiché « Support » | la colonne Appelé dit « Support » 98 fois sur 100 : elle ne mérite pas une colonne |
| `phone_cant_provide_service` | 0 sur 30 j | pas un cas (hors périmètre, aucune donnée) |
| `call_ratings` (évaluateurs Lam, Ly, Lamia, LamSante) | 109 667 lignes, mais 1 à 6 par jour en octobre, presque toutes sans note ; 2 recoupent un appel à vérifier | ce n'est pas un suivi des vérifications. Rien ne dit aujourd'hui qu'un appel a été écouté (`call_listened_by` est toujours vide) |
| Textes les plus longs | marque : 77 signes (« Vitalaire - Oxygénothérapie, Pression Positive Continue, Ventilation assistée ») ; motif de raccroché : 85 | pire cas du prototype |

**Recoupements faits :**
- Raccroché : jamais sans `phone_answered_at`. Audio < 3,6 sans `phone_answered_at` : 3 sur 30 jours (mesure sur un appel coupé à la prise).
- Aucun appel à vérifier n'est sans agent.
- La part « à vérifier / décrochés » d'un agent tient donc dans [0, 1], à 3 appels près.

## 5. Définitions retenues pour la page neuve

| Chiffre | Définition | Source | Écart avec l'ancienne page, et raison |
|---|---|---|---|
| Période | jour, semaine civile (lundi au dimanche) ou 4 semaines, en jours de Paris sur `called_at` ; jour par défaut = aujourd'hui | `calls` | « 7 / 30 jours glissants » remplacés par les périodes de Service (`DayStepper`, `WeekStepper`) : même choix de période dans tout le panel, et accès à n'importe quel jour passé. « Hier » = flèche ← du jour |
| Signalé par l'agent | inchangé | `calls` | motif traduit, avec les mots du poste agent (D1) ; jamais le code brut |
| Raccroché par l'agent | inchangé | `calls` | — |
| Liste noire | inchangé | `calls`, `blacklist` | à confirmer (D2) |
| Transfert contre la suggestion, Rappel vers la marque | inchangés ; « — » si la colonne n'existe pas | `calls` (voxnode118) | libellé à faire valider par voxnode118 (D3) |
| **Audio** | `audio_quality < 3,6`, comme avant ; chaque appel affiche son **niveau** avec les mots de la page Qualité : « Médiocre » (3,1 à 3,6) ou « Dégradé » (< 3,1), puis le score sur 4,4 à 2 décimales (« Dégradé · 2,84 ») | `calls.audio_quality` | **Décision métier.** « Audio mauvais » n'existe nulle part ailleurs, et « mauvais » désigne < 3,1 dans `lib/quality.js`. Qualité appelle « Dégradé » ce qui est sous 3,1 et « Médiocre » ce qui va de 3,1 à 3,6. Garder 3,6 ne perd aucun appel ; nommer chaque niveau comme Qualité évite d'avoir deux sens pour le même mot. Nom du cas : « Audio médiocre ou dégradé » (infobulle : « score inférieur à 3,6 sur 4,4 »). Le « 79 % (3,48) » de l'ancienne page disparaît, comme sur Qualité (conventions §6 : score à 2 décimales) |
| Appels à vérifier | appels ayant au moins un des cas **filtrés** (tous si aucun filtre Cas) ; un appel compte une fois | `calls` | inchangé |
| Décrochés (d'un agent) | `phone_answered_at` non nul, même période et mêmes filtres de centre | `calls` | inchangé |
| Part | comportement : appels à vérifier de l'agent / ses décrochés ; audio : médiocres ou dégradés / mesurés (comme Qualité, O3) ; 1 décimale | calcul | nouveau : sans elle, on ne peut pas comparer un agent à 300 appels et un agent à 60 (conventions §2, part sous la valeur) |
| Comparaison | jour : J-7 ; semaine : S-1 ; 4 semaines : les 4 précédentes. Période en cours : la période comparée s'arrête à la même heure (même durée écoulée). Écart en nombre d'appels (O9) | `calls` | nouvelle, en suivant la règle du Dashboard (conventions §3). « À la même heure » : sinon un jour en cours paraît toujours en baisse |
| Centre | préfixe de l'agent (`config/callcenters.php`, comme `centerOf`) | config | nouveau filtre, déjà présent sur le Dashboard (Centre, Agent) |
| Appelant : nombre d'appels | `COUNT(*)` de `calls` pour ce `caller`, tests exclus, toutes dates | `calls` | inchangé |
| Journée de l'agent (audio) | appels mesurés, médiocres ou dégradés, score moyen = `SUM/COUNT` (glossaire), jour de Paris | `calls` | libellé aligné sur les niveaux ; ajout de la plateforme de l'appel (`calls.platform` : Notre serveur / Voxnode), utile pour juger un problème de réseau |
| Réseau de l'appel | pertes reçues, pertes envoyées, gigue **médiane** et max, aller-retour moyen et max | `call_quality` | la gigue médiane, déjà chargée, est enfin affichée |

## 6. Frictions de l'ancienne page

1. **L'audio noie tout.**
   - 9 lignes sur 10 sont des cas audio. Les raccrochés et les signalés, qui demandent un jugement, sont perdus au milieu.
   - Pour les isoler, il faut décocher cinq cases.
   - Rien ne sépare les cas qui portent sur le comportement de l'agent de celui qui porte sur son réseau.
2. **Motif brut** : « client_is_suspect » est affiché tel quel.
3. **Aucun état dans l'adresse.** On ne peut ni partager un lien vers « les raccrochés de dedi014 hier », ni recharger la page sans tout perdre. Aucune autre page ne peut y renvoyer avec un filtre.
4. **Période figée.** Pas d'avant-hier ni d'un jour précis. « 7 jours » et « 30 jours » ne correspondent à aucune autre page.
5. **Chiffres sans repère.** Les nombres par cas n'ont aucune comparaison : « 26 raccrochés », est-ce beaucoup ? Le classement par agent n'a pas de part : un gros agent paraît toujours le pire.
6. **Colonnes faibles.**
   - « Appelé » dit « Support » 98 fois sur 100.
   - « Cas » et « Détail » sont deux colonnes qu'il faut lire en parallèle, ligne à ligne.
   - La date « 19/10 21:22 » répète le jour sur chaque ligne d'une liste d'un seul jour.
7. **Sauts de page pour écouter une série.**
   - Pour passer d'un appel au suivant, il faut fermer la fenêtre, viser la ligne suivante et rouvrir.
   - Aucun raccourci clavier : ni espace pour lecture/pause, ni flèches pour l'appel suivant.
   - Pas de retour de 10 s. C'est pourtant le geste le plus fréquent quand on réécoute un motif.
8. **On ne sait pas ce qui a déjà été écouté**, ni par soi, ni par un collègue. Rien dans les données ne le dit (§4).
9. **Impasse vers la liste noire.** Un appel signalé « client insultant » ne mène pas à l'ajout de l'appelant sur la liste noire. Il faut retenir le numéro, changer de page et remplir un formulaire.
10. **Ancien style** : shadcn, pastilles colorées hors thème (`bg-red-100`), ligne choisie marquée par réflexe (`bg-gray-50` avec un trait), carte de titre « Par agent 45 », pas de thème sombre.
11. **Même mot, deux sens** : « audio mauvais » ici < 3,6, « mauvais » dans `lib/quality.js` < 3,1, « dégradé » dans Qualité < 3,1.
12. **Deux sources pour « raccroché par l'agent »** : `calls.phone_agent_hangup` ici, l'événement `agent_hangup` de `presence_events` dans Alertes agents. Les deux comptes doivent être recoupés (D4).

## 7. Plan de la page neuve, bloc par bloc (après la revue du plan, tour 1)

Gabarit : `ui-page`, en-tête `ui-head` (conventions §1), blocs `ui-sec` + `ui-card`, tableaux `ui-table` / `ModelTable`, fenêtre `DetailDialog`, lecteur `kit/CallPlayer.vue`. Thème clair et sombre. Aucun rouge dans la page : le rouge reste à la pastille du menu (D15).

### En-tête
- `h1.ui-h1` « Appels à vérifier » ; `<Head title>` identique.
- Bascule `ui-seg` Jour / Semaine / 4 semaines et le stepper qui va avec (gabarit exact de Service.vue:889-897).
- `ui-head-aside` : « Actualisé il y a N s » quand la période contient aujourd'hui. Relecture silencieuse toutes les 60 s (sans `ui-dim`) du bloc Cas et de Par agent ; la liste n'est jamais relue sous les yeux (O5, D8).
- `FilterPills` sur sa ligne (D:328), `:duration="false"` :
  - **Centre** (Madagascar, Lamia, Maroc ; préfixe de l'agent, `config/callcenters.php`) ;
  - **Agent** : avec recherche ; options = agents ayant un cas sur la période, plus l'agent de l'adresse même sans cas (O10) ;
  - **Cas** : les cas de comportement seulement (Signalé, Raccroché, Liste noire, Transféré malgré Backup, Rappel transféré à la marque). Choisir un cas passe la bascule sur Comportement ; passer sur Audio efface le filtre Cas (D2).
- Tout est dans l'adresse (`useFilters`) : `period`, `date`, `week`, `end`, `view` (`audio`), `tab` (`agents`), `case`, `center`, `agent`, `q`, `page`, `call`.

### Bloc 1 : « Cas » (question 1)
- **Question** : y a-t-il quelque chose, et est-ce plus ou moins que d'habitude ?
- **Forme** (changée au développement : une colonne par cas tenait sur 11 rangées, 600 px avant la liste) : une seule rangée « Appels », lecture seule, colonnes À vérifier (colonne clé) | Comportement, Signalés, Raccrochés, Liste noire, Malgré Backup, Rappels | Audio, Médiocres, Dégradés, avec un écart `.gs` devant Comportement et Audio (pas de groupes à filet : leurs retraits feraient 7 combinaisons, règle T12). Dessous chaque valeur : l'écart en nombre d'appels (« +3 », « −2 », O9/D10). 0 contre 0 : « — ». Infobulle de la case : « Comparé : 15 (+3) ».
- **Sous-titre** : la base de comparaison : « vs lundi 12 octobre[, à la même heure] », « vs semaine du 5 octobre[, à la même heure] », « vs les 4 semaines précédentes ».
- **Filtres** : suit Centre et Agent ; ne suit ni la bascule, ni Cas, ni la recherche.
- **Cas absent** (colonne `against` / `recall` inexistante) : « — » sans écart, infobulle « Pas encore enregistré dans cette base ». Audio : pas d'écart si la période comparée n'a aucun appel mesuré.

### Bloc 2 : « Appels » / « Par agent » (questions 2, 3 et 4)
- **Titre** : `h2` « Appels » ou « Par agent » selon la bascule des outils. **Sous-titre** : « 18 appels » ; « 14 agents · clic : ses appels ».
- **Outils** (`ui-sec-tools`) : lien « N nouveaux appels › » quand il y en a (aujourd'hui) ; recherche `.find` « Appelant, marque ou motif » (vue Appels) ; bascule `ui-seg` **Appels / Par agent** (D4).
- **Ligne de bascule** (`tabs-row`, L:847) : `ui-seg` **Comportement / Audio**, Comportement par défaut (O1, D1). Sans compteur : ils sont au bloc Cas (D3).

**Vue Appels**, une rangée de hauteur fixe (D5), triée du plus récent au plus ancien :

| Colonne | Contenu |
|---|---|
| (écoute) | un seul bouton ▶ (`ui-btn icon`) ; ⏸ en accent pendant la lecture (D7) ; « — » sans enregistrement. Première colonne : visible à toutes les largeurs (D9) |
| Heure | jour : « 14:05 » ; semaine : « 12 oct. 14:05 ». En `--tx-3` si l'appel a été écouté sur ce poste (infobulle « Écouté sur ce poste », O12/D16) |
| Agent | agent, `.sub` centre |
| Cas | cas principal (ordre du métier) + « +1 » en `--tx-3` ; `.sub` motif sur une ligne, coupé, entier en infobulle. Vue Audio : « Dégradé · 2,8 » seul (score d'appel enregistré à 1 décimale, `decimal(2,1)` : pas de 2ᵉ décimale inventée ; moyennes à 2) |
| Appelant | numéro ; `.sub` « liste noire » si le numéro y est |
| Marque | nom, coupé, entier en infobulle |
| Durée agent | m:ss |

- Clic sur la rangée : ouvre la fenêtre (sans lancer le son). Clic sur ▶ : écoute.
- **Pagination** : `kit/Pager.vue` sous la carte à droite, « Page 1 sur 6 » ‹ › (D12), seulement s'il y a plus d'une page.
- **Liste figée** : la page de liste est lue jusqu'à une borne (`upto`, l'instant du chargement). Les appels arrivés depuis sont comptés et proposés par le lien « N nouveaux appels › » (O5).

**Vue Par agent** (question 4) : `ui-table`, tri par en-tête (`th.sortable`), ignore le filtre Agent, suit Centre, Cas et la bascule (O11).
- Comportement : Agent (`.sub` centre) | Décrochés | **À vérifier** (colonne clé, `.d` = part des décrochés, 1 décimale) | Signalés | Raccrochés | Liste noire | Malgré Backup | Rappels. Tri : À vérifier.
- Audio : Agent | Mesurés | **Médiocre ou dégradé** (`.d` = part des mesurés, O3) | Médiocres | Dégradés | Score moyen (2 décimales). Tri : Médiocre ou dégradé.
- Pas de ligne Total (D3). Clic : met l'agent dans la pastille Agent et revient à la vue Appels.

### Fenêtre d'un appel (question 3) : `DetailDialog`
- **Titre** « dedi014, lundi 19 octobre à 14:05 » ; **sous-titre** appelant · marque · appelé · plateforme (Voxnode = tout ce qui n'est pas `selfhosted`, glossaire).
- **Une colonne** (`ui-dlg-flat`, P2 : titres de section au même x). Déroulé : cinq faits sur une ligne.
- **Actions** : « ‹ » / « › » (appel précédent / suivant de la liste, infobulles « Appel précédent (J) », « Appel suivant (K) ») ; « Copier le lien » ; ▶ Écouter.
- `call=<id>` dans l'adresse (O6).
- **Sections** (`ui-dlg-flat`, titres `ui-dlg-h4`, faits en `dl`) :
  1. **Cas** : un fait par cas, motif entier. Transféré malgré Backup : marque, renvoi au service interne, durée du transfert. Rappel transféré à la marque : l'appel précédent de cet appelant pour la même marque dans les 48 h (date, agent, ▶) (O4). Audio : niveau et score, réseau de l'appel (pertes reçues · envoyées, gigue médiane · max, aller-retour moyen · max). Puis **ce jour-là pour l'agent** : pour chaque cas de l'appel, son compte sur la journée de l'agent (« 6 raccrochés sur 74 décrochés » ; audio : « 12 médiocres ou dégradés sur 140 mesurés · score moyen 3,82 ») (O7).
  2. **Déroulé** : Durée totale, Attente, Avec l'agent, Transfert, Raccroché par.
  3. **Appelant** : « N appels au total » ; liste noire (date, note, origine) ou rien ; ses 20 derniers autres appels (Date, Agent, Marque, Durée agent, Cas, ▶).
- **Liens** (`ui-more`) : « Ses appels à vérifier › » (filtre Agent), « Ses alertes › » (`/agent-alerts?agent=&date=`), « Page de l'appel › », « Tous ses appels › » (`/calls?caller=`), « Fiche liste noire › » ou « Mettre sur liste noire › » (nouvel onglet, D17).
- **Raccourcis** : J / K, espace, ← / → ; ignorés quand le focus est dans un champ ou sur un bouton (D6). Suivant sur le dernier appel de la page : page suivante. Sur le dernier appel de la dernière page : désactivé.

### Lecteur : `kit/CallPlayer.vue`
- Barre fixée en bas, au-dessus du voile de la fenêtre (ses clics ne le ferment pas) : ▶/⏸, −10 s, +10 s, titre (appelant · agent) et sous-titre (heure · partie), position, durée, curseur, Agent / Transfert, vitesse 1 à 2×, Détail, fermer.
- Agent puis transfert à la suite. Erreur : « Impossible de lire l'enregistrement. »
- Téléphone : une ligne (▶, curseur, ×), le reste masqué. La page garde en bas la hauteur de la barre.

### États
| Bloc | Premier chargement | Rechargement | Vide | Erreur |
|---|---|---|---|---|
| Cas | 6 lignes `ui-sk` | `ui-dim` (changement de filtre) ; aucun signe pour la relecture des 60 s | tableau à zéros gris : le zéro est la réponse | bandeau « Impossible de charger les appels à vérifier. » + Réessayer (Service.vue:900) |
| Appels | 8 lignes `ui-sk` | `ui-dim` | « Aucun appel à vérifier avec ces filtres. » ; avec un agent : « Aucun appel à vérifier pour dedi014 sur cette période. » | bandeau commun |
| Par agent | id. | id. | « Aucun agent avec ces filtres. » | bandeau commun |
| Fenêtre | `ui-sk` | — | — | « Impossible de charger l'appel. » + Réessayer |
| Lecteur | ▶ remplacé par un rond qui tourne | — | « — » à la place de ▶ | message dans la barre |

### Téléphone (390) et 1280
- Tableaux en défilement horizontal dans leur carte (T:149-155), ▶ et Heure en tête de rangée.
- Fenêtre presque plein écran (DetailDialog, ≤ 900 px).
- 1280 : la marque se coupe la première, puis le motif.

### Pastille du menu
- Inchangée : signalés aujourd'hui, rouge. Lien vers `?case=reported` (C2).

## 8. Regroupements, liens et redirections

- **Adresse** : `/calls-to-review` reste. Les anciens paramètres (`period=today|yesterday|week|month`) ne sont jamais passés dans l'adresse (état local), donc il n'y a rien à rediriger.
- **Nouveaux paramètres** (`useFilters`) : `period=day|week|weeks`, `date`, `week`, `case[]`, `center[]`, `agent[]`, `q`, `page`.
- **Liens entrants proposés** (sur les pages des autres chantiers ; demandés au coordinateur, C4) :
  - Live, fenêtre d'un agent : « Ses appels à vérifier aujourd'hui › » → `?agent=dedi014`.
  - Alertes agents, raccroché par l'agent → `?agent=…&case=hangup&date=…`.
  - Qualité : « Les N appels dégradés, avec les enregistrements » ouvre aujourd'hui `DegradedCallsDialog`, ancien style (conventions §8.13). Cette page et sa fenêtre font le même travail, avec le lecteur, le réseau et la journée de l'agent. **Proposition** : ce lien mène ici, filtré sur l'audio et sur le mois de Qualité, et `DegradedCallsDialog` disparaît. Il faut pour cela une période « mois » (`MonthStepper`) ou un seuil « dégradé seulement » : à trancher par le coordinateur à l'harmonisation de Qualité. Rien n'est changé ici sans sa décision.
- **Liens sortants** :
  - `/calls/{id}` ;
  - `/calls?caller=` ;
  - la liste noire (fiche ou ajout prérempli) ;
  - Alertes agents d'un agent pour un jour (si sa refonte accepte `?agent=&date=`).
- **Rien n'est regroupé dans cette page, et elle ne rejoint aucune autre.** Elle répond à une question de travail précise (architecture.md, principe « une entrée de menu = une question de travail »).

## 9. Points ouverts (décisions métier, pour le propriétaire)

1. **« Vérifié » partagé entre collègues.**
   - Personne ne sait aujourd'hui si un appel a déjà été écouté par un collègue.
   - Une marque partagée (qui, quand) demanderait une colonne ou une table, plus une action « Vérifié » : c'est une nouvelle fonction.
   - Je ne la décide pas seul (CLAUDE.md : « pas de colonne en plus pour un cas rare » ; ici, ce n'est pas rare, mais c'est un nouveau travail pour l'équipe).
   - En attendant, je propose seulement le repère « déjà écouté » propre au navigateur (bloc 2). Il ne coûte rien et ne change rien en base.
2. **Seuil de l'audio** : 3,6 est gardé (aucun appel perdu), avec le niveau affiché. Si le propriétaire veut ne réécouter que les dégradés (< 3,1, environ la moitié), c'est un filtre de plus, pas un changement de définition.
3. **Qualité → À vérifier** : voir §8.

## Demandes à voxnode118

- **D1. Motifs « signalé par l'agent ».** Quelle est la liste complète des valeurs de `phone_reported_by_agent_reason` ? En base locale : `client_is_suspect` et `client_is_insulting`. Quel libellé exact l'agent voit-il sur son poste pour chacune ? La page reprendra ces mots, sans en inventer.
- **D9. Qui a raccroché (revue A5, 02/12).** Sur 30 jours, 501 appels ont `phone_agent_hangup = 1` ; 33 d'entre eux ont `who_hangup = caller`. Que vaut `who_hangup` dans ce cas (ordre des événements, BYE du client après le raccroché du poste ?) ; et `callee` désigne-t-il l'agent, ou la marque après un transfert ? En attendant, la fenêtre n'affiche pas `who_hangup` quand le cas Raccroché est présent.
- **D2. Liste noire.**
  - Pourquoi aucun appel n'a-t-il de `blacklist_id` en base locale (0 sur toute la table, pour 2 426 numéros sur liste noire) ?
  - Un appelant sur liste noire est-il rejeté avant l'agent (`disabled_calls`), ou servi et marqué ?
  - Combien d'appels par mois en prod ont `blacklist_id` non nul ?
  - Si un appelant sur liste noire ne peut jamais parler à un agent, ce cas n'a plus sa place parmi les appels à réécouter. Il faudrait alors le décider.
- **D3. Transfert contre la suggestion et Rappel vers la marque.**
  - Depuis quand ces colonnes sont-elles remplies en prod ?
  - Combien d'appels par jour ?
  - Les libellés « Transfert contre la suggestion » et « Rappel vers la marque » sont-ils ceux du poste agent ?
  - « Contre la suggestion » ne recouvre-t-il bien que « Backup proposé, marque choisie » ?
- **D4. Raccroché par l'agent : deux sources.** Pour un même jour, `calls.phone_agent_hangup = 1` et l'événement `agent_hangup` de `presence_events` (Alertes agents) donnent-ils le même compte ? Sinon, lequel fait foi, et pourquoi diffèrent-ils ?
- **D5. Audio mesuré sur 3 appels non décrochés** (`audio_quality` sans `phone_answered_at`) : est-ce normal (appel coupé à la prise) ? Cela suffit pour savoir si la part « à vérifier / décrochés » peut dépasser 100 %.
- **D6. `calls.platform` vide** sur une partie des appels mesurés (1 912 cas audio sur 30 j, contre 874 « selfhosted ») : vide veut-il bien dire Voxnode ? **Réglé par le glossaire** (Voxnode = tout ce qui n'est pas `selfhosted`).
- **D8. Signalements** (revue O8) : aucun signalement en base locale entre le 22/09 et le 19/10 (60 depuis toujours). Le bouton « signaler » marche-t-il encore sur le poste agent ? Combien en prod depuis le 22/09 ? Selon la réponse, la pastille rouge est à revoir.
- **D3 (ajout)** : la fenêtre du rappel est-elle bien de 48 h, et « même marque » = même `brand_name` ?
- Questions D1 à D8 envoyées le 01/12 à la session voxnode118 ; la réponse arrive à la session principale.
- **D7. Plausibilité sur la prod** : nombre d'appels de chaque cas sur la dernière semaine complète, par jour. La base locale s'arrête au 19/10. Le prototype en a besoin pour son pire cas.

## Demandes au coordinateur

(Recopiées dans `revues.md`, section « Demandes au coordinateur ».)
- **C1. Lecteur commun** : un composant de kit `CallPlayer.vue` (barre en bas, une seule instance par page). Il remplacerait les lecteurs de Marques demandées, Appels et Qualité. API proposée :
  - `play(call, part)` ;
  - affichage d'un état `isPlaying(call, part)` ;
  - vitesse, ±10 s, enchaînement agent → transfert, emplacement d'action (« Détail »), raccourcis.
  
  Je peux le créer dans `components/kit/` si le coordinateur me le confie, pour que les autres chantiers ne fassent pas le leur.
- **C2. Menu** (`AppLayout.vue`) : lien de la pastille « À vérifier » vers `/calls-to-review?case=reported` quand elle est allumée ; l'entrée elle-même garde `/calls-to-review`.
- **C3. Liste noire** : que l'ajout (`/blacklists/create`, ou sa version refaite) accepte `?phonenumber=` pour préremplir le numéro. C'est à transmettre au chantier Blacklist.
- **C4. Liens entrants** : Live (fenêtre d'un agent), Alertes agents (raccroché), Qualité (dégradés). Voir §8. À transmettre aux chantiers concernés.
- **C5. `config/ui.php`** : ajouter `CallReview` aux pages refaites (thème sombre), au moment de l'étape 4.
- **C6. Revue du plan** : je ne peux pas lancer d'agents neufs depuis ce chantier. Il faut faire passer la revue du plan (voxnode118 + utilisateur, designer, analyste, `revues-briefs.md`) avant le prototype.

## Note du coordinateur (nuit du 1er au 2/12)
- Ne contacte jamais voxnode118. Les questions de fonctionnement lui sont posées par le coordinateur, regroupées, et ses réponses seront reportées ici.
- Volumes et plausibilité (données récentes de prod) : lis la copie locale `p118` en lecture seule, en passant DB_DATABASE=p118 en variable d'environnement de la commande seulement (jamais dans .env). Elle contient des numéros d'appelants : n'en recopie aucun dans un fichier.

## Réponses de voxnode118 (fonctionnement, vérifié dans le code et en prod ; reportées par le coordinateur)
- **R1. Signalé par l'agent.** Il n'existe que deux motifs, avec les libellés exacts du poste :
  - client_is_suspect : « Le client est suspicieux » ;
  - client_is_insulting : « Le client est insultant ».

  Les deux sont posés depuis le menu « + », « Rapporter l'appel », pendant l'appel. En prod : 46 et 26.
  Le raccroché avec motif : les trois choix (« Le client a oublié de raccrocher », « Le client ne parle pas », « J'ai une erreur technique ») mènent à la même saisie libre. Seul le texte tapé est enregistré (phone_agent_hangup_reason). Afficher ce texte, sans inventer de catégorie.
- **R3. « Contre la suggestion » et « Rappel vers la marque ».** Ces libellés n'existent pas sur le poste. Ce que l'agent voit :
  - au premier appel, la fenêtre « Premier appel de ce client pour {marque}… Le transfert vers la marque est réservé aux clients suspicieux. Dans tous les autres cas : Backup », puis « Transférer quand même vers {marque} » ;
  - au rappel sous 48 h, un message qui l'autorise.

  Ce qui les déclenche :
  - against = Backup était proposé (premier appel pour la marque, ou numéro masqué) et l'agent a transféré à la marque ;
  - recall = le même appelant avait déjà appelé pour cette marque dans les 48 h.

  Les deux sont exclusifs, et valent 0 si la marque est Backup, non transférable, « jamais Backup », ou sur le 118500.
  - **Libellés retenus à l'écran :** « Transféré à la marque au 1er appel (Backup conseillé) » et « Rappel sous 48 h transféré à la marque ». Ce sont les mots du poste, sans terme inventé.

  Historique : transfer_against_advice existe depuis le 09/11 (110 à 230 par jour du 9 au 12/11, puis 0 à 5 par jour) ; transfer_recall_to_brand depuis le 12/11 (recalculé à partir du 07/11 ; 30 à 60 par jour de semaine). 81 appels « contre » ont fini au service interne (marque choisie, appel renvoyé par notre serveur).
- **R4. Raccroché par l'agent.** calls.phone_agent_hangup fait foi. L'événement agent_hangup est écrit au même moment, mais seulement depuis le 12/11, dans un try/catch. De petits écarts d'un jour à l'autre sont possibles pour un appel qui passe minuit.
- **R5. Note audio sur un appel non décroché.** Ce cas n'existe pas en prod (0 appel). Les 3 cas de la copie locale sont un artefact : aucune règle à prévoir.
- **R6. platform vide = Voxnode** (rien n'écrit jamais « voxnode »).
- **Blacklist** (pour le cas « liste noire ») : un appelant de la liste n'est jamais rejeté. Il est servi en priorité, sans transfert, avec un appel plafonné à 180 s et un SMS d'alerte. calls.blacklist_id n'est rempli que si un agent humain décroche : pour compter tous ses appels, joindre calls.caller = blacklist.phonenumber. Voir docs/refonte/blacklist/voxnode118.md.

## Développement (étape 4, 01/12)

- `CallReview.vue` réécrite en entier (kit seulement), `CallReviewController` réécrit : une seule lecture par agent des deux périodes (bloc Cas, classement, options d'agents), puis la page de liste. 4 semaines en base locale : 31 s avec une lecture par bloc, environ 8 à 10 s maintenant (230 000 appels lus sur 8 semaines, seul index utile : `called_at`). Jour : moins d'une seconde. Point ouvert : un index composé, ou accepter ce délai pour la vue 4 semaines.
- Nouveaux composants génériques du kit : `CallPlayer.vue` + `composables/useCallPlayer.js` (C1), `Pager.vue` (D12).
- `CallPlayButtons.vue` supprimé (seule l'ancienne page s'en servait). Aucune route à rediriger : l'adresse ne change pas et l'ancienne page ne mettait rien dans l'adresse.
