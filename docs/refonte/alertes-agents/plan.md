# Alertes agents : plan de la page

Méthode : CLAUDE.md, « Refonte d'une page : méthode OBLIGATOIRE ». État : revue du plan (tour 1) traitée dans `revues.md`, §4 réécrit (version 2) ; page développée (étapes 3 et 4).

Sources lues : `app/Http/Controllers/AgentAlertController.php` (632 lignes), `resources/js/pages/AgentAlerts.vue` (589 lignes, lu comme inventaire seulement), `routes/web.php`, `config/callcenters.php`, `voxnode118/docs/presence.md` (définition de chaque événement), `voxnode118/app/Http/Controllers/Api/SupervisorController.php` (chiffres d'alertes de Live), Live.vue (bloc Agents et sa fenêtre), Service.vue (choix de période), le kit.
Données réelles : la base locale est une copie ancienne (agent_logs jusqu'au 19/10, **pas de table presence_events**) : inutilisable pour les volumes. Volumes relevés sur la production par `GET /api/telephony/supervisor?date=` (lecture seule), 7 jours entre le 17/11 et le 30/11.

## 0. Table rase

La page actuelle n'est pas reprise : ni sa mise en page (cases à cocher colorées avec paragraphe d'aide, onglets « Famille », cartes de chiffres dans la fenêtre), ni ses libellés courts, ni ses couleurs. Elle sert seulement d'inventaire (§3).
`AgentAlerts.vue` est réécrit de zéro à l'étape 4 (même nom de composant).

## 1. Qui, quand, pour quelle décision

- **Qui** : le propriétaire et les responsables des centres (Madagascar, Lamia, Maroc), sur un compte partagé.
- **Quand** :
  - en fin de journée ou le lendemain matin : « qui dois-je recadrer, et sur quoi ? » ;
  - pendant la journée, quand Live montre des alertes à un agent (colonne « Alertes » du tableau Agents) : « que se passe-t-il avec lui ? » ;
  - chaque semaine : « est-ce que ça s'améliore, chez qui ? » ;
  - quand un agent ou un centre se plaint d'un souci technique : « est-ce son poste, son réseau, ou tout le monde ? ».
- **Décisions** :
  - parler à un agent, avec la preuve (heure, ce qui s'est passé, l'appel) ;
  - signaler à un centre un agent qui revient souvent (habitude, pas accident) ;
  - faire réparer un poste ou un réseau (alertes techniques d'un agent), ou ouvrir un incident de notre côté (incident collectif) ;
  - **ne pas** reprocher à un agent ce qui est technique.

## 2. Questions, dans l'ordre

1. **Qui pose problème, et de quelle façon ?** Les agents classés par alertes de comportement, avec la sorte de chaque alerte et leur activité (décrochés) pour juger.
2. **Est-ce plus ou moins qu'avant ?** Chaque sorte comparée à la période précédente (J-7, S-1, 4 semaines précédentes), comme le Dashboard.
3. **Que s'est-il passé, exactement ?** Pour un agent : sa période en chiffres, jour par jour, et le fil (alertes, pauses, débuts de journée) avec le lien vers l'appel.
4. **Qu'est-ce qui est technique ?** Les alertes techniques par sorte et par agent (poste à réparer), et les incidents collectifs (tout le monde à la fois, notre côté).

## 3. Inventaire complet de l'ancienne page (rien ne se perd)

### 3.1 Filtres et réglages
| Élément | Valeurs | Dans l'adresse ? |
|---|---|---|
| Période | Aujourd'hui, Hier, 7 jours (glissants), 30 jours (glissants) | non |
| Centre | Tous, Madagascar, Lamia, Maroc, Test (comptes test01…, testeur de softphone) ; Madagascar Remote exclu (centre « optionnel ») | non |
| Famille | Tous, Comportement (défaut), Technique, avec le total de chaque famille dans le bouton | non |
| Sortes | une case à cocher par sorte (18 + « Autre » seulement s'il y en a), avec son nombre et un texte d'aide | non |
| Effacer | remet Aujourd'hui, tous centres, Comportement, toutes les sortes | — |

### 3.2 Sortes d'alertes (définitions : `presence.md` §5-6 et textes d'aide de l'ancienne page)
**Comportement** (ce que l'agent aurait pu éviter) :
| Clé | Libellé ancien | Événements (presence_events.event) | Détail affiché |
|---|---|---|---|
| missed | Appel manqué | missed_call et missed_reload_during_ring (définition de Live, réponse L3) ; avant presence_events : agent_logs call_timeout | durée de sonnerie ; « constaté par le journal de notre serveur » si from=queue |
| reload | Rechargement pendant une sonnerie ou un appel | reload_blocked, page_left_in_call (how : confirmed, reload, frozen, closed) ; how discarded ou crash, ou crashed → page (technique), revue page réelle A6 | touche, pendant quoi, après combien, « le client a été coupé » |
| closed | Page fermée ou autre page ouverte | page_closed_while_working, page_closed_on_pin, logout_on_pin, page_taken_over, old_page_still_open | état de l'agent quand la 2e page a pris la main |
| phone | Téléphone laissé éteint (> 2 min hors pause) | calculé par 118dash : passage à phone_off (info) dont la partie dans les heures d'ouverture dure ≥ 120 s | de … à … (durée), ou « depuis » |
| pin | PIN pas retapé (> 2 min) | calculé par 118dash : passage à missed ≥ 120 s dans les heures d'ouverture | de … à … (durée) |
| hangup | Raccroché par l'agent | agent_hangup | après N s, raison donnée |
| transfer | Transfert dans les 10 s | transfer_within_10s | après N s, marque, numéro |
| hold | Client laissé en attente 20 min | hold_too_long | durée d'attente |
| other | Autre | tout autre événement behaviour | nom technique de l'événement |

**Technique** (jamais reproché à l'agent) :
| Clé | Libellé ancien | Événements |
|---|---|---|
| lost | Sonnerie perdue ou en retard | ring_not_received, ring_late, ring_end_not_seen, ring_too_long, ring_refused_busy |
| breaker | Sorti des appels (disjoncteur) | technical_circuit_breaker (3 sonneries perdues en 10 min) |
| ghost | Appel fantôme libéré | ghost_call_released (by : page ou serveur) |
| restart | Téléphone relancé | phone_not_registered |
| net | Coupure réseau | silent_while_working, silent_on_pin, phone_down |
| page | Page figée ou erreur | js_error, stalled, frozen, ring_lost_page_crashed, page_reloaded_after_crash, page_left_in_call si plantage ou onglet mis en veille ; tout événement technique inconnu ; avant presence_events : agent_logs reload_during_ring sans touche, end_work_failed |
| mic | Micro ou sonnerie bloqués | microphone_unavailable, ringtone_blocked, answer_failed ; un ring_late du même appel qu'un answer_failed n'est pas compté (doublon, réponse L1) |
| unpause | Échec de pause sur le serveur (libellé affiché ; ex-« Levée de pause échouée », puis « Fin de pause en échec » au tour 1, renommé au tour 3, N1 : voir revues.md) | unpause_failed, break_end_without_break (fin d'une pause dont le serveur n'avait pas reçu le début) ; avant presence_events : agent_logs end_break_failed |
| unverified | Sonnerie Voxnode non vérifiable | ring_unverifiable, missed_ring_not_seen ; avant : agent_logs call_timeout « server » |

**Incidents collectifs** : collective_silence (N agents silencieux sur M actifs) et collective_ring_failure (N agents sans sonnerie sur M sur notre serveur) ; événements à moins de 2 min l'un de l'autre = un incident ; heure, durée. Tous centres. Jamais attribués à un agent.

### 3.3 Chiffres et listes affichés
| Bloc | Données | Source et calcul |
|---|---|---|
| Boutons Famille | total comportement, total technique, total des deux | somme des sortes, filtre centre appliqué |
| Cases des sortes | nombre par sorte | `counts`, filtre centre appliqué, indépendant des cases cochées |
| Incidents | heure, durée, agents silencieux / actifs, agents sans sonnerie / sur notre serveur | `incidents()` ; texte « rien n'a été fermé, aucune alerte individuelle » |
| Par agent (nombre d'agents en titre) | Agent, centre (sous le nom), une colonne par sorte (sur une famille) ou par famille (sur Tous), Décrochés, Pauses, Dernière | décrochés = appels de l'agent avec phone_answered_at dans la période, appels de test compris ; pauses = somme des périodes agent_attendances « break » (pause, déjeuner, pause manager), hors des périodes de travail (Finition 1, A1), une période ouverte court jusqu'à maintenant sans dépasser la fin de son jour ; Décrochés et Pauses absents sur Technique ; tri : total desc, puis sortes, puis nom |
| Alertes (total en titre) | Heure (date en plus sur 7 et 30 jours), Agent, Alerte (étiquette de l'événement), Détail, « Voir l'appel » (nouvel onglet) | 50 par page, Précédent / Suivant, « Page N sur M · N alertes » ; appel retrouvé par detail.call_id, sinon uid (calls.voxnode_id, préfixe pbx-), sinon pour page_left_in_call / reload_blocked pendant un appel : l'appel décroché de l'agent dans les 2 h ; jamais deviné autrement |
| Fenêtre d'un agent : chiffres | Travail (dont en appel), Pauses (par type : pause, déjeuner, pause manager, autre ; hors des périodes de travail, chaque seconde à une seule sorte ; Finition 1, A1 et A2), Appels décrochés (et N manqués), Alertes (comportement, technique) | travail = somme des périodes « work » ; en appel = somme de COALESCE(phone_duration_agent, duration_agent) de ses décrochés |
| Fenêtre : fil | jour par jour (titre du jour + nombre), Heure, Famille, Événement (alertes, pauses, début et fin de journée, suite de la veille), Détail, « Voir l'appel » ; pauses (type, de → à, durée) et « Début de journée » en gris ; filtre Tout / Comportement / Technique | `agent()` |

### 3.4 Actions
Lecture seule. Clic sur un agent : sa fenêtre. « Voir l'appel » : fiche `/calls/{id}`. Pagination. Cache serveur de 60 s par période.

### 3.5 Volumes réels (production, /api/telephony/supervisor, comptes bruts de presence_events)
| Jour | Agents | Avec alerte | Comportement | Technique | Manqués (Live) | Le plus touché (comportement) |
|---|---|---|---|---|---|---|
| lun. 17/11 | 48 | 42 | 153 | 102 | 101 | dedi005 : 12 (45 décrochés) |
| lun. 24/11 | 47 | 41 | 139 | 64 | 107 | dedi005 : 10 |
| mar. 25/11 | 48 | 39 | 148 | 116 | 111 | dedi038 : 12 |
| mer. 26/11 | 47 | 43 | 212 | 136 | 151 | dedi019 : 16 (102 décrochés) |
| jeu. 27/11 | 48 | 41 | 146 | 77 | 96 | prepose982 : 11 |
| sam. 28/11 | 21 | 21 | 107 | 78 | 91 | dedi008 : 15 |
| dim. 30/11 | 47 | 41 | 170 | **443** | 128 | dedi021 : 15 |

- Les appels manqués font environ 70 % des alertes de comportement : c'est la colonne qui compte le plus.
- Presque tous les agents ont au moins une alerte par jour : la page doit classer, pas seulement lister.
- **Chiffre suspect** : le 30/11, **prepose995 a 324 alertes techniques** pour 49 décrochés (les autres : 12 au plus). Il faut l'expliquer avant d'afficher (question V1). En attendant, la page doit rester lisible quand un seul agent écrase la liste : le classement par agent et le filtre par sorte le permettent.
- Pire cas pour la mise en page : 4 semaines ≈ 4 000 alertes de comportement et 3 000 à 9 000 techniques ; 48 agents ; identifiant le plus long 12 signes (prepose9TEST), prénom le plus long 10 signes.

### 3.6 Frictions de l'ancienne page
1. **Deux chiffres différents pour la même chose.** La colonne « Alertes » de Live compte les lignes brutes de presence_events : elle n'a pas « Téléphone laissé éteint » ni « PIN pas retapé » (calculés ici) et compte peut-être les incidents collectifs. Le même agent n'a donc pas le même nombre dans Live et ici (V2).
2. **« Manqués »** : Live compte les passages à l'écran PIN, cette page les événements missed_call : à vérifier (V3).
3. **Pas d'adresse partageable** : période, centre, famille, sortes et agent ouvert ne sont pas dans l'adresse. Live ne peut pas envoyer sur les alertes d'un agent ; un responsable ne peut pas envoyer un lien.
4. **Pas de jour précis** : seulement Aujourd'hui, Hier, 7 et 30 jours glissants ; impossible de revoir le mardi d'il y a deux semaines.
5. **Aucune comparaison** : on ne sait pas si 150 alertes, c'est beaucoup.
6. **Pas de recherche d'agent** : il faut trouver la ligne dans le classement.
7. **18 couleurs** pour 18 sortes, plus des pastilles : une couleur n'a plus de sens (règle : une couleur, un sens).
8. **Un paragraphe d'aide sous chaque case** (18 paragraphes) : contraire à la règle « définitions dans l'infobulle ».
9. **« Tous » additionne comportement et technique** : on mélange ce qui est reproché et ce qui ne l'est pas.
10. **Décrochés et Pauses disparaissent sur Technique**, alors qu'ils situent aussi l'agent.
11. **Fenêtre de l'agent** : quatre cartes à gros chiffres ; pas de jour par jour sur 7 ou 30 jours (impossible de voir si c'est une habitude) ; pas de lien vers ses appels ni vers Live ; « Travail » ne se calcule pas comme « Production » de Live (V5).
12. **Le prénom de l'agent n'apparaît nulle part** (seulement dedi014), alors que Live l'affiche.
13. **Ligne choisie marquée** (bande grise) après fermeture de la fenêtre : règle « pas de ligne sélectionnée par réflexe ».
14. **Un seul agent peut noyer la liste** (324 lignes le 30/11).
15. **Recoupement avec À vérifier** : « Raccroché par l'agent » est aussi une raison de la page À vérifier (calls.phone_agent_hangup). Même fait, deux pages : à garder dans les deux (ici pour l'agent, là pour l'appel), avec le même nombre (V6).

## 4. Plan de la page neuve (version 2, après la revue du plan)

Conventions reprises : en-tête `.ui-head` et choix de période de Service (`ui-seg` Jour / Semaine / 4 semaines + `DayStepper` / `WeekStepper`, Service.vue:960-965) ; `fresh` de Service (« Actualisé il y a N s », Service.vue:966) ; `FilterPills` sur sa ligne sous l'en-tête, dans l'adresse (`useFilters`, D:328) ; titres de bloc `.ui-sec` avec sous-titre minuscule (conventions §1) ; tableaux `ui-table`, `div.v` / `div.d`, ligne Total `.r-total` en tête (§2) ; part en gris sous la valeur (§2, « Part ») ; zéros en gris, « — » si absent (T8) ; définitions dans l'infobulle des en-têtes (P4) ; lignes `.r-link` sans marque après fermeture ; `DetailDialog` titre « dedi014 · Aina », sous-titre « centre · période » (L:1074), faits en `dl.facts` (L:1076), sections `ui-dlg-h4` dans `ui-dlg-flat` (Service:1095) ; erreur `.alert` + « Réessayer » (Service:969) ; chargement `ui-sk` puis `ui-dim`.

### Ordre de la page (suit les questions du §2)
1. En-tête et filtres.
2. **Par agent** (question 1, avec la comparaison de la question 2).
3. **Par type d'alerte** (questions 2 et 4).
4. **Alertes** (question 3).
5. Fenêtre d'un agent (question 3) ; fenêtre des incidents collectifs (question 4).

### En-tête
- `h1` « Alertes agents » ; `ui-seg` Jour / Semaine / 4 semaines + stepper. Défaut : aujourd'hui (cohérence avec Service ; usage en journée depuis Live) ; hier = une flèche ; tout jour passé accessible.
- `ui-head-aside` : « Actualisé il y a N s » quand la période contient aujourd'hui ; relecture toutes les 5 min (comme Service), cache serveur 60 s. Pas de bouton.

### Ligne de filtres et état de la page (tout dans l'adresse)
- `family` : bascule `ui-seg` **Comportement / Technique**, en tête de la ligne de filtres (défaut Comportement). Elle choisit les colonnes détaillées du classement et le contenu de la liste.
- `centers` : pastille **Centre** (Madagascar, Lamia, Maroc, Test). Sans choix : tous les centres **sauf Test**. Madagascar Remote (dedi005, dedi015) compte dans Madagascar (centre optionnel de `config/callcenters.php`).
- `agents` : pastille **Agent** (recherche ; « dedi014 · Aina »). Filtre les trois blocs.
- `kinds` : pastille **Alerte**, seulement les types de la famille choisie. Changer de famille la vide. Filtre le classement (agents ayant au moins une alerte de ce type, tri sur sa colonne) et la liste ; **jamais** le bloc des types.
- Clic sur un type dans le bloc des types : `family` = sa famille, `kinds` = ce type ; un second clic sur le même type retire le filtre. Aucune ligne n'est marquée : le type choisi se voit dans la pastille.
- `agent` : agent dont la fenêtre est ouverte. **Live envoie `?agent=dedi014`** (fenêtre, jour en cours). `agents` sert aux liens « tous les agents de… ».
- `page` : page de la liste.

### Bloc « Par agent » (question 1)
- **Sous-titre** : « J-7 : lundi 24 novembre, jusqu'à 14:05 » / « S-1 : semaine du 17 novembre » / « 4 sem. préc. : 6 oct. – 2 nov. ».
- **Colonnes** (groupes `tr.grp`, filet devant chaque groupe), famille Comportement (famille Technique : symétrique) :

| Groupe | Colonnes | Largeur prévue |
|---|---|---|
| — | Agent : identifiant `.lbl`, prénom et centre `.sub` (« Aina · Madagascar ») | 150 px |
| Comportement | Manqués, Rechargés, Page fermée, Téléphone éteint, PIN pas retapé, Raccrochés, Transferts < 10 s, Attentes 20 min, (Autre s'il y en a), **Total** (dessous : valeur de J-7 / S-1 / 4 sem. préc.) | 9 à 10 × 64 px |
| Technique | Total | 64 px |
| Activité | Décrochés, Travail, Pauses | 3 × 72 px |

  Famille Technique : Sonneries perdues, Retiré des appels, Appels libérés, Téléphone relancé, Coupures réseau, Page bloquée, Micro ou sonnerie, Échecs de pause, Non vérifiables, Total ; puis groupe Comportement : Total.
  Pire cas : 14 colonnes de chiffres ; mesuré à 1440, il tient ; à 1280 et sur téléphone le tableau défile dans sa carte, colonne Agent figée (`pin`).
  **Changé au développement** (mesure sur capture : à 1440 la famille Technique dépassait de ≈ 70 px, colonne coupée par la carte) : la comparaison passe **sous le Total** (forme « Valeur comparée » du Dashboard, valeur brute, sous-titre « sous le total : lundi 24 novembre, jusqu'à 14:05 ») au lieu d'une colonne ; la colonne « Dernière » est retirée (l'heure de la dernière alerte reste visible en tête de la liste filtrée sur l'agent et dans le fil de sa fenêtre) ; le centre de l'agent passe en infobulle (le prénom reste dessous).
- **Ligne Total** en tête : « 41 agents », dessous « sur 48 au travail » (phrase complète en infobulle) ; sommes des colonnes de types et d'activité ; Total, valeur comparée et Total de l'autre famille = les chiffres de la page (mêmes que le bloc des types), qui comptent aussi les agents absents du classement.
- **Valeur comparée** (sous le Total) : total de la famille pour la période comparée, valeur brute ; l'écart en % dans l'infobulle de la case.
- **Tri** : par Total décroissant (par la colonne du type si la pastille Alerte en a un seul), chaque colonne triable, sens inversible.
- **Lignes** : agents ayant au moins une alerte de la famille (ou du type filtré). Clic : sa fenêtre.
- **Infobulle de Total** (repli V2) : « Comprend Téléphone laissé éteint et PIN pas retapé, calculés ici : la colonne Alertes de Live ne les compte pas ».

### Bloc « Par type d'alerte » (questions 2 et 4)
- **Un seul tableau** ajusté (`ui-card fit`) : colonne Alerte | Alertes | J-7 | Agents (part des agents ayant travaillé dessous, en gris).
- Lignes : Total « Comportement » (`.r-total`), ses types ; Total « Technique » (`.r-total`), ses types. « Autre » seulement s'il y en a.
- **Sous-titre** : « 48 agents ont travaillé · J-7 : lundi 24 novembre, jusqu'à 14:05 ».
- **Outils** : « 2 incidents collectifs › » quand il y en a (fenêtre). Les incidents ne sont pas une ligne du tableau : ils sont « tous centres », le tableau suit le filtre Centre.
- **Comparaison** : J-7 (aujourd'hui : jusqu'à la même heure), S-1 (semaine en cours : mêmes jours et même heure), 4 semaines précédentes ; valeur brute, écart en % dans l'infobulle. Deux périodes de sources différentes (agent_logs / presence_events) ne se comparent pas : « — ».
- **Clic sur un type** : voir « État de la page ».

### Bloc « Alertes » (question 3)
- **Sous-titre** : « 1 234 alertes ».
- **Colonnes** : Heure (« 14:05:12 » ; « Lun 24 14:05 » sur plusieurs jours) | Agent (`.lbl` identifiant, `.sub` prénom ; clic : sa fenêtre) | Alerte (libellé du type) | Détail (phrase, ci-dessous) | Appel (« Voir l'appel › » vers `/calls/{id}`, sinon « — »).
- Pagination serveur, 50 par page : « Page 2 sur 25 » + Précédent / Suivant.

### Fenêtre d'un agent
- Titre « dedi014 · Aina » ; sous-titre « Madagascar · lundi 24 novembre » (ou la semaine).
- **Faits** (`dl.facts`) : Travail « 7 h 12 · dont 3 h 05 en appel » ; Pauses « 1 h 05 · pause 35 min · déjeuner 30 min » (types non nuls) ; Décrochés « 45 · 3 appels manqués » ; Alertes « 12 de comportement · 4 techniques ».
- **Liens** (`.ui-more`) : « Ses appels › » (`/calls?agent_name=…&date_from=…&date_to=…`) ; « Ses appels à vérifier › » (`/calls-to-review?agent=…&date=…`) ; « Sa journée sur Live › » si la période est aujourd'hui.
- **Jour par jour** (Semaine, 4 semaines) : mêmes colonnes et même ordre que le classement (types de la famille, Total, autre famille, Décrochés, Travail, Pauses), ligne Total en tête, dimanches grisés ; clic sur un jour : le fil de ce jour. Téléphone : défile, colonne Jour figée.
- **Fil** : bascule Tout / Comportement / Technique ; tableau Heure | Famille (texte gris « Comportement » / « Technique ») | Alerte | Détail | Appel ; pauses et débuts de journée en gris (Famille vide). Sur Jour : le fil du jour, plafonné à 200 lignes avec « Toutes ses alertes dans la liste › ». Sur Semaine et 4 semaines : après le choix d'un jour, avec la pastille « Mardi 25 novembre × » au-dessus.

### Fenêtre des incidents collectifs
- Titre « Incidents collectifs » ; sous-titre « tous les centres · lundi 24 novembre · rien n'est reproché aux agents ».
- Tableau : Heure | Durée | Agents touchés (« 12 silencieux sur 30 actifs » ; « 8 sans sonnerie sur 20 sur notre serveur »).

### Libellés (relus à la revue du plan)
| Clé | Ligne (bloc des types) | En-tête court (coupure \n) | Infobulle |
|---|---|---|---|
| missed | Appel manqué | Manqués | Sonnerie allée au bout sans décroché, ou page rechargée pendant la sonnerie (comme Live) ; l'agent doit retaper son PIN |
| reload | Page rechargée en sonnerie ou en appel | Rechargés | Rechargement bloqué pendant une sonnerie ou un appel, ou page quittée pendant un appel (client coupé) |
| closed | Page fermée ou deuxième page | Page\nfermée | Onglet fermé en travail ou sur l'écran PIN, déconnexion sur l'écran PIN, ou deuxième page ouverte |
| phone | Téléphone laissé éteint | Téléphone\néteint | Page ouverte et téléphone éteint 2 min ou plus aux heures d'ouverture, hors pause |
| pin | PIN pas retapé | PIN pas\nretapé | Resté 2 min ou plus sur l'écran PIN aux heures d'ouverture, sans recevoir d'appel |
| hangup | Raccroché par l'agent | Raccrochés | L'agent a raccroché lui-même, avec la raison qu'il a donnée |
| transfer | Transfert dans les 10 s | Transferts\n< 10 s | Appel transféré moins de 10 s après le décroché |
| hold | Attente de 20 min | Attentes\n20 min | Client laissé 20 min en attente, raccroché par la page |
| other | Autre | Autre | Autre fait de comportement ; nom de l'événement dans le détail |
| lost | Sonnerie perdue ou en retard | Sonneries\nperdues | Le serveur a fait sonner mais la page n'a rien reçu, l'a reçue en retard ou n'en a pas vu la fin ; pas de PIN |
| breaker | Retiré des appels | Retiré des\nappels | 3 sonneries perdues en 10 min : l'agent est mis en pause et doit recharger sa page |
| ghost | Appel libéré, resté ouvert sur la page | Appels\nlibérés | Appel fini pour le serveur mais encore ouvert sur la page, libéré pour qu'il reprenne des appels |
| restart | Téléphone relancé | Téléphone\nrelancé | Notre serveur ne joignait plus le téléphone de l'agent : la page l'a relancé |
| net | Coupure réseau | Coupures\nréseau | Plus aucun signe de la page pendant 45 s ou plus en travail, ou téléphone injoignable |
| page | Page bloquée ou plantée | Page\nbloquée | Page figée ou en erreur, navigateur planté, ou onglet mis en veille par le navigateur pendant un appel |
| mic | Micro ou sonnerie bloqués | Micro ou\nsonnerie | Le navigateur a refusé le micro ou la sonnerie, ou le décroché a échoué |
| unpause | Échec de pause sur le serveur | Échecs\nde pause | Le serveur n'a pas levé la pause, n'a pas enregistré sa fin, ou n'avait pas reçu son début |
| unverified | Sonnerie non vérifiable | Non\nvérifiables | Sonnerie Voxnode vue par la page, sans fin tracée : on ne sait pas ce qui s'est passé |

**Phrases de détail** (français courant, sans nom d'événement sauf « Autre ») : appel manqué « A sonné 15 s » (+ « relevé par notre serveur » si from=queue) ; sans durée (ancien journal) : « — » gris, et la colonne Détail de la liste disparaît si aucune alerte de la page n'a de détail (finition 2, D3/N1/O4) ; rechargement « Touche F5 pendant une sonnerie, après 6 s : rechargement bloqué » / « Page rechargée pendant un appel : client coupé » ; page fermée « Onglet fermé en plein travail », « Deuxième page ouverte (il était en appel) » ; téléphone / PIN « De 14:05 à 14:12 (7 min) » ; raccroché « Après 42 s d'appel · raison : « … » » ; transfert « Après 6 s, vers Marque (01 23 45 67 89) » ; attente « 20 min en attente, raccroché par la page » ; techniques : une phrase par événement (« La page n'a pas reçu la sonnerie », « Sonnerie arrivée en retard (3 s vues) », « 3 sonneries perdues : retiré des appels », « Connexion audio perdue, appel libéré par la page »…). Le code tient la liste complète (`DETAIL` dans AgentAlerts.vue).

### États
| État | Ce qui s'affiche |
|---|---|
| Premier chargement | Les trois titres de blocs et des lignes `ui-sk` |
| Rechargement (filtre, période) | Blocs en `ui-dim` |
| Erreur | `.alert` « Impossible de charger les alertes. » + « Réessayer » ; rien d'autre |
| Aucun agent n'a travaillé (dimanche, jour fermé, aujourd'hui avant l'ouverture) | `ui-note` « Aucun agent n'a travaillé ce jour-là. » / « Aucun agent n'a encore travaillé aujourd'hui. » / « … sur cette période. » ; pas de tableau sans chiffres (P5) |
| Agents mais aucune alerte de la famille | Classement : « Aucune alerte de comportement avec ces filtres. » ; bloc des types visible (zéros) ; liste : même phrase |
| Période d'avant presence_events | Mêmes blocs (ancienne lecture d'agent_logs) ; comparaison « — » si les deux périodes n'ont pas la même source |
| V1, V2 sans réponse | Chiffres techniques affichés bruts ; repli V2 dans l'infobulle de Total |
| Fenêtre : chargement / erreur | `ui-sk` ; « Impossible de charger la journée de l'agent. » |
| Fenêtre : aucune alerte | Fil : « Aucune alerte sur la période. » |

### Parcours
- **Entrées** : menu (Appels > Alertes agents) ; Live (C2, après V2) ; À vérifier (lien vers `?agent=&date=`).
- **Sorties** : fiche d'un appel ; appels d'un agent ; appels à vérifier d'un agent ; Live pour la journée en cours.
- **Adresse** : `/agent-alerts` ne change pas ; les anciens choix n'étaient pas dans l'adresse : aucune redirection.

### Données produites dans 118dash
- `period=day|week|weeks` + `date` / `week` / `end` ; période comparée avec la même coupure horaire.
- Agents ayant travaillé (périodes `work` d'agent_attendances), par centre.
- Classement : les deux familles, total comparé, Décrochés, Travail, Pauses, prénom (`agents.name`).
- Fenêtre : jour par jour, fil d'un jour, manqués.

## 5. Demandes à voxnode118

Envoyées le 01/12 (message à la session voxnode118). Les réponses arrivent au coordinateur ; **aucune n'est encore reçue**. Les chiffres concernés ne seront pas affichés avant réponse.

- **V1** (bloquante pour l'affichage technique) : prepose995, 30/11, 324 alertes techniques pour 49 décrochés. Quel événement, vrai ou boucle ? Dédoublonner à la source ?
- **V2** (bloquante, cohérence Live) : un seul compte d'alertes pour Live et cette page. Proposition : voxnode118 écrit `phone_left_off` et `pin_not_typed` dans presence_events (à la fin de l'état, avec `seconds` et `until`), et `/supervisor` exclut les événements collectifs ; 118dash retire son calcul `longStates()`.
- **V3** (importante) : « Manqués » de Live (state_to = missed) et missed_call d'ici : égaux ? Quelle définition retenir ?
- **V4** (importante) : sonneries présentées par agent et par jour, pour « Manqués en % des sonneries ». **Décidé à la revue du plan : pas de colonne** ; à revoir seulement si la donnée arrive.
- **V5** (importante) : « Travail » (somme des périodes work) et « Production » de Live : même définition ? Laquelle afficher ?
- **V6** (mineure) : agent_hangup (alerte) et calls.phone_agent_hangup (À vérifier, Live) : mêmes nombres ?
- **V7** (importante, plausibilité) : répartition par événement sur un jour chargé (26/11) et sur 30 jours ; date fiable de début de presence_events.

## 6. Demandes au coordinateur

Voir `revues.md`, « Demandes au coordinateur » (C1, C2 conditionnée à V2, C3, C5, C6, C7 ; C4 retirée).

## Réponses de voxnode118 (fonctionnement, vérifié dans le code et en prod ; reportées par le coordinateur)
- **L1, prepose995 le 30/11.** C'est un vrai problème répété, pas une boucle : 158 answer_failed (« User Denied Media Access », refus par la page), 124 ring_late, 36 technical_circuit_breaker, 6 microphone_unavailable.
  - Les 124 ring_late sont des **doublons** : chacun a un answer_failed avec le même identifiant d'appel. PresenceWatchdog range en ring_late toute fin de sonnerie que la page n'a pas déclarée manquée.
  - **À faire sur la page : fusionner answer_failed et ring_late qui portent le même identifiant d'appel.** C'est une seule sonnerie.
  - Les retraits des appels (circuit breaker) sont des conséquences réelles, pas des doublons.
  - Le code écrit toujours answer_failed en technique (pas d'escalade en comportement). C'est remonté au propriétaire ; la page n'invente pas d'escalade.
- **L3, Manqués.** Retenir la définition de Live : state_to = missed, famille comportement, soit missed_call + missed_reload_during_ring (ce dernier est écrit à la place de missed_call, jamais en plus). Compter missed_reload_during_ring dans Manqués **ou** dans Rechargés, jamais dans les deux. Du 17 au 30/11 : Live 1 270, page 1 241 (sans missed_reload_during_ring).
- **L4, sonneries présentées.**
  - Notre serveur : table ring_slots (date, demi-heure, agent, complete ≥ 14 s, refused < 14 s), depuis le 3/11, écrite chaque nuit à 03:05 pour la veille. Le jour même n'y est jamais, et seules les heures d'ouverture sont gardées. Sonneries présentées = complete + refused + décrochés de l'agent sur notre serveur (calls.platform = selfhosted). Une sonnerie interrompue par un raccroché du client n'est pas comptée.
  - Voxnode : seulement agent_logs (ce que la page a vu), à lire par agent et par jour. Le taux est « non mesuré » pour Voxnode.
- **L5, Travail et Production.** Même définition : la somme des périodes agent_attendances action = work non supprimées. Seule différence : Live coupe à minuit une période fermée qui passe minuit. Faire comme Live.

## 7. Changements après la revue de la page réelle (tour 1)

Détail et raisons : `revues.md`, « Page réelle, tour 1 ». En bref :
- **Définitions appliquées** : doublons ring_late / answer_failed fusionnés (L1) ; Manqués = missed_call + missed_reload_during_ring (L3) ; Travail et Pauses = périodes coupées à minuit, chevauchements fusionnés (L5) ; page_left_in_call « onglet mis en veille » ou plantage → Page bloquée ou plantée ; end_break_failed et break_end_without_break → Échec de pause sur le serveur (ex-« Fin de pause refusée », puis « Fin de pause en échec » ; libellé final du tour 3, N1, revues.md) ; prénom « Test » → centre Test (dedi002, prepose998).
- **Agents ayant travaillé** : période de travail qui **chevauche** la période (et non plus « commencée dedans »), plus les agents qui ont eu une alerte : la part ne dépasse jamais 100 %.
- **Par agent** : sous-titre « J-7 : jeudi 8 octobre » (même libellé que Par type) ; en-tête « Total » avec « J-7 » dessous ; ligne Total = somme des lignes du tableau pour toutes les colonnes (une seule population ; les chiffres de toute la page sont dans Par type) ; « sur 47 ayant travaillé » ; prénom absent = sous-ligne vide ; téléphone : Total en tête de son groupe.
- **Par type d'alerte** : colonnes Alertes | J-7 | Agents | **Part**, rangées d'une ligne ; sous-titre = la comparaison seule.
- **Types non relevés par l'ancien journal** : « — » avec l'infobulle « pas relevé par l'ancien journal » (ou « pas relevé avant le <date> »).
- **Alertes** : pagination aussi sous la liste ; colonne Appel seulement si une alerte de la page a un appel.
- **Fenêtre** : 1 240 px sur ordinateur ; liens sous les faits ; « Fin de journée » dans le fil ; détail des pauses « Jusqu'à 21:23 (4 min 04) ».

## 8. Demandes à voxnode118 (après la revue de la page réelle)
- **V8** (vérification, après mise en production) : recompter prepose995 le 30/11 sur la page (attendu : 158 answer_failed + 36 retraits + 6 micro = 200 techniques, plus les sortes qui n'ont pas de doublon) et un total Manqués d'une semaine contre Live (17-30/11 : 1 270). La base locale n'a pas presence_events : ces deux recoupements ne peuvent pas être faits ici.
- **V9** (définition) : le detail de ring_late et d'answer_failed porte-t-il toujours le même champ d'identifiant d'appel (call_id, uid ou call) ? La fusion compare les trois.
- **V10** (famille) : écrire family = technical pour page_left_in_call how = discarded / crash, pour que Live et cette page rangent ce fait au même endroit.
- **V11** (définition, revue D6 du tour 3) : `end_break_failed` de l'ancien journal (agent_logs) : est-ce toujours une fin de pause demandée par la page alors que le serveur n'avait aucune pause ouverte ? Cas vérifié : dedi038 le 15/10, end_break puis end_break_failed à 21:46:13 UTC, dernière pause fermée à 19:23:41 UTC, page cachée de 21:40:07 à 21:45:38 (visibilitychange). La page ajoute « aucune pause en cours » dans le déroulé quand aucune pause n'y couvre l'heure de l'alerte ; si d'autres causes existent (erreur du serveur avec une pause ouverte), les nommer.
