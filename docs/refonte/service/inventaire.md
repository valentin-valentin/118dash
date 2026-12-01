# Service : inventaire des données (relevé du code, 30/11/2026)

# Inventaire des données de la page « Service » (anciennement « Attentes et agents »)

J'ai tout lu en lecture seule, aucun fichier n'a été modifié. Abréviations utilisées pour les références :

| Abréviation | Fichier |
|---|---|
| **API** | `/Users/vmb/sites/voxnode118/app/Http/Controllers/Api/PilotageController.php` |
| **SC** | `/Users/vmb/sites/voxnode118/app/Http/Controllers/Api/StaffingController.php` (classe parente) |
| **SS** | `/Users/vmb/sites/voxnode118/app/Console/Commands/StaffingStats.php` (calcul nocturne et calcul en direct) |
| **OM** | `/Users/vmb/sites/voxnode118/app/Console/Commands/RecordOpsMinute.php` (relevé minute par minute) |
| **PX** | `/Users/vmb/sites/118dash/app/Http/Controllers/PilotageController.php` (proxy 118dash) |
| **PV** | `git show HEAD:resources/js/pages/Pilotage.vue` (la page est supprimée du dossier de travail ; ses numéros de ligne sont ceux de ce fichier) |
| **WLC / WLV** | `/Users/vmb/sites/118dash/app/Http/Controllers/WaitLossController.php` et `resources/js/pages/WaitLoss.vue` |

---

## 0. D'où viennent les données

**Table `staffing_slots`** : une ligne par date, demi-heure et « équipe ». Elle est remplie chaque nuit par SS. Aujourd'hui, et hier tant que le calcul de nuit n'a pas tourné, sont calculés en direct (API:208-229). Les « équipes » sont :
- `all` ;
- `platform:server` et `platform:voxnode` ;
- un code par centre d'appels ;
- `closed` : les appels hors horaires.

Colonnes, toutes calculées sur `calls`, sans les appels `agent_name='ai'` ni ceux où `is_test=1` (SS:153-158) :

| Colonne | Ce qu'elle compte |
|---|---|
| `calls` | Appels, rangés dans la demi-heure de `called_at` |
| `answered` | Décrochés : `duration_agent > 0`, ou, si l'appel n'est pas encore importé, `phone_answered_at` renseigné (SS:166-167) |
| `wait_sec` | Attente avant décroché = `total_duration − duration_agent − duration_transfer`, accueil et attente forcée compris. Chaque appel est plafonné à 1 800 s (SS:206-209) |
| `lost`, `lost_wait_sec` | Perdus : ni décrochés ni `total_duration = 0`. Temps avant de raccrocher plafonné à 1 800 s (SS:218-221) |
| `lost_measured` | Perdus dont `queue_wait` est renseigné |
| `lost_queue` | Parmi eux, ceux avec `queue_wait > 0` (SS:223-228) |
| `queue_wait_sec`, `queue_wait_n` | Vraie attente d'un agent (`calls.queue_wait`), plafonnée à 1 800 s, sur les décrochés où elle est mesurée (SS:210-213) |
| `long_waits` | Décrochés après `queue_wait ≥ 300 s` (constante `LONG_QUEUE_WAIT`, SS:54, 215) |
| `talk_sec` | Temps des agents en appel, de `phone_answered_at` à `phone_ended_at`, mise en attente comprise, réparti sur les demi-heures où il a eu lieu (SS:106-117) |
| `wrap_sec` | Toujours 0 (SS:27) |
| `present_sec`, `pause_sec`, `lunch_sec` | Temps tiré de `agent_attendances` : `action=work`, `break`, `type=lunch`. Une période sans fin s'arrête à la fermeture ou à l'heure actuelle. Les comptes de test sont exclus (SS:237-264) |
| `agents` | Nombre d'agents distincts présents dans la demi-heure |
| `missed` | Lignes `agent_logs` avec `type=danger` et `action=call_timeout` (SS:266-282) |
| `revenue` | Somme de `calls.payout` (SS:203) |

**Table `wait_histograms`** : nombre d'appels par tranche de 5 s, par jour et par plateforme, tout ce qui dépasse 1 800 s tombe dans la dernière tranche (SS:58-59, 160-163). Types : `answer_wait`, `real_wait`, `lost_forced`, `lost_queue`, `lost_unknown`, `forced_wait` (SS:188-200).

**Table `ops_minutes`** : un relevé par minute et par plateforme (OM). Agents classés selon la plateforme où se trouve leur softphone, parmi ceux qui ont envoyé un ping il y a moins de 45 s :
- `agents_free` ;
- `agents_in_call` ;
- `agents_pause` et `agents_lunch`, d'après `break_active_at` ;
- `agents_unavailable` : en ligne mais téléphone non enregistré.

Côté appelants : `callers_intro`, `callers_waiting`, `longest_wait`, et `complete` qui passe à faux si la file de la plateforme n'a pas pu être lue (OM:33-77). La table existe depuis le 07/11/2026 (date de la migration).

---

## A. Champs renvoyés par GET /pilotage

Le proxy 118dash enveloppe la réponse dans `{ok, data}` ou `{ok:false, error}` et la garde 60 s en cache (PX:43). L'API garde la sienne 300 s si la période contient aujourd'hui, 900 s sinon (API:110).

### A.1 En-tête (API:165-188)

| Champ | Sens | Seuil ou constante |
|---|---|---|
| `period` | `today`, `day`, `week` ou `weeks` | Valeur par défaut côté API : `weeks` |
| `weeks` | N, ou null | Entre 1 et 26, 4 par défaut (API:103) |
| `from`, `to` | Bornes de la période (Y-m-d). En `weeks` : N semaines du lundi au dimanche, la dernière s'arrêtant à hier (API:105-106) | |
| `team`, `teams[]` | Équipe choisie, et la liste `{id, name}` (`all` = « Tous ») tirée de `CallCenters::all()` | |
| `within` | Attente maximale visée pour le calcul du besoin, en s | 45 par défaut, entre 10 et 300 (API:58, 83) |
| `answerShare` | Part d'appels à décrocher dans ce délai, en % | **`ANSWER_SHARE` = 0,9**, codé en dur (API:57) |
| `needShown` | Vrai si `team === 'all'` : le besoin n'est jamais calculé pour une seule équipe | |
| `open` | Faux si le service est fermé tous les jours de la période | |
| `slots[]` | Demi-heures de la grille, de la première demi-heure entière ouverte jusqu'à la dernière fermeture (SC:189-203) | |
| `computedAt` | Heure du calcul (Y-m-d H:i, Paris) | |

### A.2 `fate`, ce que deviennent les appels (API:502-571)

Il y a un objet par plateforme (`server`, `voxnode`, `all`), calculé sur les jours ouverts de la période et sur les seules heures d'ouverture.

| Champ | Calcul | Unité | Seuil |
|---|---|---|---|
| `calls`, `answered`, `lost` | Sommes des colonnes `staffing_slots` | appels | |
| `other` | calls − answered − lost : appels sans durée (refusés avant sonnerie) ou encore en cours | appels | |
| `answeredByWait[]` | `{from, to, calls}` : décrochés par attente totale, d'après l'histogramme `answer_wait` | appels | Tranches fixes 0, 30, 60, 180, 300, **480** s (API:66) |
| `answerWaitMedianSec` | Médiane de l'histogramme : milieu de la tranche de 5 s | s | |
| `answerWaitAvgSec` | wait_sec / answered (valeurs exactes) | s | Chaque attente plafonnée à 30 min |
| `late` | `long_waits` | appels | **5 min de vraie attente mesurée** |
| `lostForced` | lost_measured − lost_queue : perdus pendant l'accueil ou l'attente forcée | appels | |
| `lostQueue` | Perdus en attente d'un agent | appels | |
| `lostUnknown` | lost − lost_measured : étape inconnue | appels | |
| `lostWaitMedianSec` | Médiane des trois histogrammes de perdus réunis | s | |
| `lostWaitAvgSec` | lost_wait_sec / lost | s | Plafond de 30 min |
| `forcedWaitMedianSec` | Médiane de l'histogramme `forced_wait` (appels avec `forced_wait > 0`, décrochés ou perdus) | s | |
| `forcedWaitAvgSec` | Moyenne tirée du même histogramme, donc **approchée à ±2,5 s** (API:542) | s | |
| `realWaitMeasured` | Nombre de décrochés dont la vraie attente est mesurée (somme de l'histogramme `real_wait`) | appels | |
| `realWaitMedianSec` | Médiane de `real_wait` | s | |
| `realWaitAvgSec` | queue_wait_sec / queue_wait_n | s | Plafond de 30 min |
| `lostMeasuredPct` | Part des perdus dont l'étape est mesurée | % | |
| `realWaitMeasuredPct` | Part des décrochés dont la vraie attente est mesurée | % | |
| `realWaitByWait[]` | Décrochés mesurés par vraie attente | appels | Tranches 0, 30, 60, 120, 300 s (API:68) |
| `realWithin30`, `realWithin60`, `realOver300` | Décrochés mesurés avec une vraie attente < 30 s, < 60 s, ≥ 300 s | appels | |

`fate.outsideHours` donne `{calls, answered, lost}` hors horaires, sur tous les jours de la période, jours fermés compris (API:559-568).

### A.3 `hangups`, le moment où les appelants raccrochent (API:574-588)

`buckets[]` contient les tranches `{from, to}` : 0, 5, 30, 60, 120, 180, 240, 300, 480 s (API:67). Pour chaque plateforme `server`, `voxnode` et `all`, il y a une ligne par tranche avec `{forced, queue, unknown}` : le nombre de perdus selon l'étape où ils ont raccroché, d'après les histogrammes `lost_*`.

### A.4 `rows[]` et `average`, la grille par demi-heure (API:142-163, 300-412)

**Une ligne** contient : `key`, `label`, `weekday`, `days` (nombre de dates moyennées), `dates[]`, `live` (vrai si c'est aujourd'hui) et `cells[]`.
- En `today`, `day` et `week` : une ligne par date ouverte.
- En `weeks` : une ligne par jour de semaine, qui fait la moyenne des dates où le service a décroché au moins un appel.
- `average` (« Moyenne lun.–ven. ») n'existe que s'il y a plus d'un jour de semaine.

**Une case** contient `slot` et `state`, qui vaut `closed`, `future`, `none` ou `open`. Une case ouverte porte les champs suivants, qui sont des moyennes par jour sur les dates de la ligne.

**Côté appelants**, un bloc `all`, `server` et `voxnode`. Ce bloc reste celui de tout le centre d'appels même quand une équipe est choisie (API:19-20) :

| Champ | Calcul |
|---|---|
| `calls`, `answered`, `late`, `lostForced`, `lostQueue`, `lostUnknown` | Comme dans `fate`, moyennés par jour |
| `realWaitMeasured` | queue_wait_n |
| `measured` | lost_measured + queue_wait_n |
| `waitSec` | Attente moyenne avant décroché |
| `realWaitSec` | Vraie attente moyenne |
| `level` | Voir le tableau ci-dessous (API:342-343) |

Règle de `level` :

| Valeur | Condition |
|---|---|
| `none` | Moins de 2 appels |
| `unmeasured` | Moins de 2 appels mesurés |
| `short` | (lostQueue + late) / measured **≥ 3 %** (`SHORT_PCT`, SC:43) |
| `warn` | Même rapport **≥ 1 %** (`WARN_PCT`, API:59) |
| `ok` | Sinon |

**Côté agents**, bloc `agents`. C'est l'équipe choisie, ou tous les agents (API:346-359) :

| Champ | Calcul | Remarque |
|---|---|---|
| `answered` | Décrochés par ces agents | |
| `present` | present_sec / 1800 | Agents en moyenne d'après la feuille de présence |
| `busy` | talk_sec / 1800 | |
| `occupancyPct` | busy / present, plafonné à 100 % | |
| `free` | max(0, present − busy) | La page l'appelait « présents sans appel » |
| `pause`, `lunch` | En agents moyens | |
| `missed` | Appels sonnés sans réponse | |

**Bloc `live`**, d'après `ops_minutes`. Il est null sauf si `team='all'` **et** si chaque plateforme a au moins 20 minutes relevées sur les 30 (API:293) :

| Champ | Sens |
|---|---|
| `days` | Nombre de dates relevées |
| `server{}`, `voxnode{}` | `free`, `inCall`, `pause`, `lunch`, `unavailable`, `reachable` (= free + inCall) |
| `reachable`, `unavailable` | Totaux des deux plateformes |

**Bloc `causes`**, d'après `ops_minutes`. Seules comptent les minutes où les deux plateformes sont relevées et toutes deux `complete`, et seulement si au moins 20 minutes sont relevées (API:246-268, 296) :

| Champ | Sens |
|---|---|
| `days`, `recorded` | Dates et minutes relevées |
| `waiting` | Minutes où un appelant attendait un agent depuis **`CAUSE_WAIT` = 30 s** ou plus (API:64) |
| `freeSame` | Dont minutes avec un agent libre sur la même plateforme |
| `freeOther` | Dont minutes avec un agent libre seulement sur l'autre plateforme |
| `noneFree` | Dont minutes sans aucun agent libre |

**Besoin et écarts** :

| Champ | Calcul | Constantes |
|---|---|---|
| `need` | Agents nécessaires selon la formule d'Erlang C (API:418-440), sur la demande answered + lostQueue de la demi-heure. Durée de traitement = talk_sec / answered | Durée minimale 60 s ; **300 s** si aucun décroché (`DEFAULT_AHT`, API:61, 285). Null si `team≠all`, ou si les perdus d'étape inconnue dépassent **max(1, 5 % des perdus)** (API:288-291). Pour une moyenne, null dès qu'une seule date est inconnue (API:385) |
| `plannedGap`, `plannedGapLevel` | present − need. Niveau `short` si l'arrondi est < 0, `over` s'il est **≥ 3** (`SURPLUS`, API:60), `ok` sinon (API:397-404) | |
| `gap`, `gapLevel` | (joignables relevés) − need, en moyenne sur les seules dates relevées. Mêmes seuils (API:386-395) | |
| `lostDespiteFree` | Null sans `causes`. Sinon vrai si lostQueue ≥ 2 **et** lostQueue / measured ≥ 3 % **et** freeSame + freeOther > 0 (API:407-409) | |

### A.5 `worst[]`, les créneaux à revoir (API:591-623)

Les **10 premières** demi-heures de la période, une date chacune, classées par `bad` = lostQueue + late en nombre absolu, à égalité par lostQueue. Champs : `date`, `slot`, `calls`, `lostQueue`, `lostQueueServer`, `lostQueueVoxnode`, `late`, `answered`, `realWaitMeasured`, `lostUnknown`, `agents{}` (bloc complet), `live`, `need`, `gap`, `plannedGap`, `causes`.

### A.6 `days[]`, jour par jour (API:629-710)

**Un jour fermé avec des appels** donne `{date, closed:true, outsideHours}`.

**Un jour ouvert** donne les champs suivants. Les appels sont ceux de tout le centre, les agents ceux de l'équipe choisie.

| Champ | Calcul |
|---|---|
| `date`, `closed:false` | |
| `calls`, `answered`, `late`, `realWaitMeasured`, `lost`, `lostForced`, `lostQueue`, `lostUnknown`, `other`, `outsideHours` | Sommes du jour |
| `answerWaitMedianSec`, `answerWaitAvgSec`, `realWaitAvgSec` | Comme dans `fate` |
| `agentHours` | present_sec / 3600 |
| `occupancyPct` | talk / présence |
| `agentsAnswered` | Décrochés par ces agents |
| `answeredPerHour` | agentsAnswered / agentHours |
| `breakHours` | Pause + déjeuner, en heures |
| `missed` | |
| `needHours` | Somme de need / 2. Null dès qu'une demi-heure n'a pas de besoin, ou si `team≠all` |
| `plannedOverHours`, `plannedShortHours` | Heures en trop et heures manquantes, d'après plannedGap |
| `overHours`, `shortHours` | Idem d'après gap. Null dès qu'une demi-heure n'a pas de relevé |

### A.7 `weeksSummary[]` (API:713-759)

Rempli seulement si `days` compte **plus de 14 lignes**. Une entrée par semaine du lundi au dimanche : `week`, `from`, `to`, `openDays`, `outsideHours`, `calls`, `answered`, `late`, `realWaitMeasured`, `lost`, `lostForced`, `lostQueue`, `lostUnknown`, `other`, `agentsAnswered`, `missed`, `answerWaitAvgSec`, `answerWaitMedianSec`, `realWaitAvgSec`, `answeredPerHour`, `occupancyPct`, `agentHours`, `breakHours`, `needHours`, `plannedOverHours`, `plannedShortHours`, `overHours`, `shortHours`. Ces trois derniers sont null si un seul jour de la semaine est incomplet.

### A.8 `teamSummary[]` (API:762-807)

Une ligne par centre d'appels, plus une ligne « Sans équipe » (`id: 'none'`) pour le reste, calculé comme `all` moins la somme des équipes. Champs : `id`, `name`, `agentHours`, `answered`, `answeredPct` (part du total des décrochés), `answeredPerHour`, `talkPct`, `pauseHours`, `lunchHours`, `missed`, `missedPer100` (sonnés sans réponse pour 100 décrochés).

---

## B. Données affichées par les anciennes pages

### B.1 Pilotage.vue (« Attentes et agents »)

1. **Bandeau** : heure de calcul `computedAt` (PV:624). « Service fermé », avec le nombre d'appels hors horaires `fate.outsideHours.calls` (PV:666-668).

2. **Devenir des appels** : 4 petits tableaux, une colonne par plateforme : Notre serveur, Voxnode, Ensemble (PV:155-230, 676-720).
   - *Appels* : appels ; décrochés avec % ; perdus avec % ; dont en attente d'un agent avec %, plus « X non mesurés » ; « Ni décrochés ni perdus » (`other`), affiché seulement s'il est supérieur à 0.
   - *Perdus* : accueil ou attente forcée, en attente d'un agent, étape inconnue, chacun en % des perdus. Temps avant de raccrocher, moyenne et médiane.
   - *Décrochés* : 6 tranches d'attente totale avec % (`answeredByWait`), moyenne et médiane. 5 tranches de vraie attente avec % des mesurés (`realWaitByWait`), moyenne et médiane.
   - *Attente forcée* : moyenne et médiane.
   - Légende de couverture : `lostMeasuredPct` et `realWaitMeasuredPct` par plateforme (PV:715-717). Hors horaires : appels et décrochés (PV:719-720).

3. **Équipes** (`teamSummary`, PV:726-746) : heures de présence, décrochés et % du total, décrochés par heure, temps en appel en %, pauses (h), déjeuner (h), sonnés sans réponse et « pour 100 décrochés ».

4. **Quand les appelants raccrochent** (`hangups`, PV:241-272, 755-781) : par plateforme et par tranche, le total des perdus en % des appels de la plateforme et « dont en attente d'un agent ». Barres empilées forcée, attente d'agent et inconnue. Une note donne la médiane de l'attente forcée par plateforme et le texte « X perdus sur Y appels ».

5. **Grille des jours** (si plusieurs lignes) : une case par demi-heure. Un sélecteur affiche une mesure au choix (PV:413-443) :
   - écart de planning, écart réel, nécessaires ;
   - occupation, présents, joignables, libres (relevés) ;
   - pause et déjeuner, injoignables ;
   - « attente avec agents libres » (freeSame + freeOther) ;
   - sonnés sans réponse ;
   - perdus en attente d'un agent, perdus (tous), appels, vraie attente moyenne.

   On peut aussi filtrer par plateforme. La couleur de la case suit `level`, ou `gapLevel` / `plannedGapLevel` en mode besoin. Un point signale `lostDespiteFree` (PV:479-485, 850-860). La ligne « Moyenne lun.–ven. » et le nombre de jours moyennés sont affichés.

6. **Le jour choisi, demi-heure par demi-heure** (PV:338-401, 866-926).
   - Graphique des appels : décrochés, longue attente, perdus à l'accueil, perdus en attente.
   - Graphique des agents : en appel, présents sans appel, pause et déjeuner, plus un trait pour les nécessaires.
   - Lignes *Appels* : appels, décrochés, dont longue attente, perdus à l'accueil, perdus en attente d'un agent, perdus d'étape inconnue, attente moyenne, vraie attente moyenne.
   - Lignes *Agents* : nécessaires, écart de planning, écart réel, décrochés par ces agents, présents (feuille), en appel, occupation, présents sans appel. Puis joignables (total, serveur, Voxnode), libres (téléphone), injoignables, en pause, en déjeuner, sonnés sans réponse.
   - Contrôle `within` : 20, 30, 45, 60, 90 ou 120 s, avec `answerShare` (PV:48, 793-797).

7. **Détail d'une demi-heure** (PV:507-566, 927-990).
   - Par plateforme : appels, décrochés avec %, dont longue attente (« sur N mesurés »), perdus à l'accueil ou pendant l'attente forcée, perdus en attente d'un agent (avec « + N non mesurés »), attente moyenne, vraie attente moyenne.
   - Bloc causes : minutes d'attente ≥ 30 s sur 30, réparties en même plateforme, autre plateforme et aucun agent libre, avec le nombre de jours relevés.
   - Agents : nécessaires, décrochés, présents, joignables, en appel et libres pour chaque plateforme, injoignables, les deux écarts, en appel, occupation, présents sans appel, libres (relevés), pause, déjeuner, sonnés sans réponse.

8. **Créneaux à revoir** (`worst`, PV:996-1039) : demi-heure, appels, perdus en attente d'un agent (avec le détail serveur et Voxnode au survol, et « + non mesurés »), longue attente, présents, en appel, écart de planning, écart réel, attente avec agents libres (« X min sur `waiting` »). Un clic ouvre le jour concerné.

9. **Jour par jour, ou semaine par semaine** au-delà de 14 jours (PV:1044-1125).
   - Tableau *Appels* : total, décrochés avec %, perdus, dont accueil, dont attente d'agent, dont non mesurés, longue attente, attente moyenne et médiane, autres, hors horaires. Les jours fermés apparaissent avec leurs appels hors horaires.
   - Tableau *Agents* : présence (h), décrochés, par heure, occupation, écart de planning en heures (+ en trop / − manquantes), écart réel en heures, pause et déjeuner (h), sonnés sans réponse.

### B.2 WaitLoss.vue (« Attente et pertes »), calcul fait dans 118dash

Source : WLC:41-172, sur la table `calls`, avec `Call::excludeTests` et sans `agent_name='ai'`. Pas de filtre sur les horaires d'ouverture.

1. **Vue d'ensemble** par Ensemble, Voxnode, Notre serveur (WLV:173-219) : appels, décrochés, perdus (% et nombre), attente avant décroché (médiane et moyenne), attente avant abandon (médiane et moyenne). Médianes et moyennes sont **exactes**, calculées sur toutes les valeurs (WLC:196-210).
2. **À quel moment les appels sont perdus** (WLV:223-281), sur les seuls appels où `forced_wait` **et** `queue_wait` sont renseignés :
   - appels mesurés ;
   - perdus **pendant l'accueil** (forced = 0 et queue = 0), **pendant l'attente forcée** (forced > 0), **faute d'agent** (queue > 0), en % des appels mesurés ;
   - vraie attente médiane avant décroché ;
   - % décrochés en ≤ 30 s et en ≤ 60 s ;
   - attente forcée médiane, sur `forced > 0` seulement.
3. **Quand les clients raccrochent** (WLV:284-316) : tranches 0-5 s, 5-30 s, 30 s-1 min, 1-2 min, 2-3 min, 3-5 min, plus de 5 min (WLC:34), en % des perdus. Le nombre s'affiche au survol.
4. **Par heure** (heures pleines, en n'affichant que celles qui ont au moins 1 % du pic, WLV:120-125) **et jour par jour** : appels, % perdus, attente médiane avant décroché, par plateforme.

Périodes : aujourd'hui, hier, 7 jours (par défaut), mois en cours, mois précédent, dates libres (WLV:19-49).

---

## C. Filtres et périodes

| Paramètre | API | Proxy 118dash (PX:20-26) | Ancienne Pilotage.vue |
|---|---|---|---|
| `period` | `today`, `day`, `week`, `weeks` (par défaut `weeks`) | Mêmes valeurs, `today` par défaut | Aujourd'hui, Hier (= `day` avec J-1), Un jour…, 7 derniers jours, 4/8/12/26 semaines (PV:20-29) |
| `date` | Y-m-d, refusée si elle est dans le futur | Obligatoire si `day` | Choisie au calendrier, par défaut J-2 |
| `weeks` | Entre 1 et 26, 4 par défaut | 4, 8, 12 ou 26 seulement | |
| `team` | `all` ou un centre d'appels | regex `[a-z0-9_-]{1,40}` | Boutons d'équipe |
| `within` | Entre 10 et 300, 45 par défaut | Entre 10 et 300 | 20, 30, 45, 60, 90 ou 120. Gardé dans localStorage et dans l'adresse |

Réglages propres à l'affichage, sans appel à l'API : plateforme de la grille (`plat` : all, server, voxnode), mesure affichée (`mode`), demi-heure choisie (`sel`). Tout cela est écrit dans l'adresse (PV:580-597). La page se rechargeait toutes les 5 min si une ligne était en direct (PV:116).

WaitLoss n'a que `from` et `to`, sans équipe.

---

## D. Données présentes dans l'API mais affichées nulle part

- **`fate.realWithin30`, `realWithin60`, `realOver300`** : jamais affichés. Ce sont pourtant les équivalents des « décrochés en moins de 30 s / 1 min » de WaitLoss.
- **`days[].realWaitAvgSec`**, **`days[].needHours`**, **`weeksSummary[].realWaitAvgSec`** et `needHours` ne sont pas affichés. `weeksSummary.from` et `to` non plus : l'étiquette utilise `week`.
- **`worst[].need`**, `worst[].live` et `worst[].answered`, ainsi que le reste de `worst[].agents` (pause, lunch, occupancyPct, missed, free…).
- **Dans les cases** : `measured`, `causes.recorded`, `live.days` (seul `causes.days` est affiché), et `live.*.pause` / `lunch` (seulement indirectement, par le mode « breaks » par plateforme).
- **`rows[].dates`**, le détail des dates moyennées.
- **Stocké dans `staffing_slots` mais jamais exposé par /pilotage** :
  - `revenue` (CA par demi-heure) ;
  - `agents` (nombre d'agents distincts) ;
  - `talk_sec` par plateforme (lignes `platform:*`, en clair l'occupation par plateforme).

  L'ancienne route /staffing exposait `revenue`, `agents` et `onPause` (SC:267-274).
- **Dans `ops_minutes`** : `callers_intro`, `callers_waiting` (nombre) et `longest_wait` (attente la plus longue). Ils ne servent qu'au calcul de `causes`.

---

## E. Incohérences, ambiguïtés et points suspects

### Deux sources pour les agents, mesurées différemment

1. **« Présents » et « joignables » ne regardent pas la même chose.**
   - « Présents » vient de la feuille de présence `agent_attendances` (SS:236-264), avec ses pauses (`pause_sec`).
   - « Joignables », « libres » et « injoignables » viennent de `ops_minutes` (OM:33-45) : un ping de moins de 45 s, `enabled`, et l'état de pause du softphone `break_active_at`.

   Un agent pointé dont le softphone est fermé n'apparaît **nulle part** dans `live`, pas même dans `unavailable`, qui ne compte que les agents en ligne avec un téléphone non enregistré. Le docblock affirme « plannedGap − gap ≈ agents unreachable » (API:50) ; ce n'est qu'une approximation. Les pauses aussi viennent de deux sources différentes.

2. **`agents.free` et « libres » ne sont pas la même mesure.** `agents.free` = présence (feuille) − en appel, alors que « libres » vient de `live`. L'ancienne page avait dû les nommer différemment (« présents sans appel » contre « libres ») (PV:306-307).

3. **Une équipe choisie ne change que la partie agents.** Avec une équipe, les appels, `fate`, `hangups`, `worst` et `level` restent ceux de tout le centre. `need`, `gap` et `live` passent à null, mais **`causes` et `lostDespiteFree` restent affichés**, alors qu'ils concernent tout le centre (API:291-296).

### Mesures absentes selon la plateforme, la date ou l'équipe

4. **L'étape des perdus et la vraie attente ne sont connues que pour une partie des appels.** Elles ne sont mesurées que si `queue_wait` est renseigné : notre serveur depuis fin octobre 2026, Voxnode depuis le 07/11/2026 et seulement pour les appels suivis en direct (WLC:23-25, SS:18-19). En conséquence :
   - `late` est **sous-compté**, car il ne porte que sur les mesurés ;
   - `lostQueue` aussi, puisque le reste part dans `lostUnknown`.

   `level` divise par `measured`, ce qui le rend comparable. Mais `worst` trie en nombres absolus, donc **favorise la plateforme la mieux mesurée**.

5. **`ops_minutes` n'existe que depuis le 07/11/2026.** `live`, `gap`, `causes` et `lostDespiteFree` sont null avant cette date, ou si une plateforme a moins de 20 minutes relevées sur 30.

6. **Le besoin disparaît vite.** `need` passe à null si plus de max(1, 5 %) des perdus ont une étape inconnue. Sur une moyenne de plusieurs semaines, une seule date inconnue rend toute la case nulle (API:385), et `needHours` d'un jour ou d'une semaine passe à null pour une seule demi-heure inconnue.

7. **Rien n'est ventilé par plateforme côté présence.** La présence, les pauses et les sonnés sans réponse n'existent pas par plateforme (SS:33-34). Les agents par plateforme n'existent que via `live`.

8. **Les dates anciennes non calculées sont vides.** Seuls aujourd'hui et hier sont calculés à la volée si `staffing_slots` manque (API:212). L'ancienne route /staffing, elle, recalculait n'importe quelle date (SC:135). De plus, les jours de semaine sans horaires (dimanche) ne sont jamais calculés en direct : leurs appels hors horaires du jour sont absents.

### Seuils et constantes codés en dur

Ces constantes déterminent des chiffres affichés et vont contre la règle « pas d'objectif inventé » :

| Constante | Rôle |
|---|---|
| `ANSWER_SHARE` = 90 % | Part d'appels à décrocher dans le délai, pour le besoin |
| `within` = 45 s par défaut | Délai visé pour le besoin |
| `SHORT_PCT` = 3 % et `WARN_PCT` = 1 % | Niveaux de couleur des cases |
| `SURPLUS` = 3 agents | Seuil « agents en trop » |
| `LONG_QUEUE_WAIT` = 5 min | Définition de la longue attente |
| `CAUSE_WAIT` = 30 s | Attente comptée dans `causes` |
| `DEFAULT_AHT` = 300 s, durée minimale 60 s | Durée de traitement pour le besoin |
| Moins de 2 appels → `none` | Seuil de case vide |
| 20 minutes relevées sur 30 | Condition pour `live` et `causes` |
| `lostDespiteFree` : ≥ 2 perdus et ≥ 3 % | Condition du point rouge |

**Le besoin est un modèle (Erlang C), pas une mesure.** Il dépend de `within` et de `ANSWER_SHARE`, et sa demande (answered + lostQueue) ignore les perdus d'étape inconnue.

### Calculs approchés ou décalés

9. **Plafonds et précision.** Chaque attente est plafonnée à 1 800 s dans les sommes (SS:209, 211, 221) et dans la dernière tranche des histogrammes. Les médianes sont précises à 5 s (milieu de tranche), et `forcedWaitAvgSec` est une moyenne d'histogramme approchée (API:481-493, 542), alors que les autres moyennes sont exactes.

10. **Deux découpages temporels se mélangent.** Les appels sont rangés par `called_at`, alors que `talk_sec` est réparti selon le moment où l'appel a eu lieu. La durée de traitement (talk_sec / answered) et l'occupation d'une demi-heure mélangent donc les deux découpages : un appel long à cheval sur deux demi-heures fausse les deux.

11. **Le temps en appel hors horaires est compté dans les agents** (SS:181), alors que le docblock dit que ces appels ne sont « in no other figure » (SS:32). De même, `days.agentHours`, `occupancyPct` et `teamSummary` somment **toutes** les demi-heures de la date, y compris la présence avant l'ouverture (API:644-651, 773-775), alors que la grille ne montre que les demi-heures entièrement ouvertes.

12. **La grille ne s'additionne pas exactement à `fate` et `days`.** Une demi-heure partiellement ouverte (fermeture à 20:15 par exemple) n'a pas de case, mais ses appels sont dans `fate` et `days` (SC:211-220).

13. **Champs morts ou vestiges.**
    - `wrap_sec` vaut toujours 0 : « en appel » = talk seulement.
    - Les tranches `answeredByWait` (480 s = « plus de 8 min ») et `hangups` (480 s) sont des restes de l'ancien seuil de 8 min, `LONG_WAIT` = 480 (SS:53).
    - L'ancienne /staffing utilisait 8 semaines glissantes et 3 % des **appels** ; /pilotage utilise 4 semaines alignées sur le lundi et 3 % des **mesurés**.

### Définitions qui diffèrent entre WaitLoss et /pilotage

14. Les deux pages ne comptent pas les mêmes choses :

| Point | WaitLoss | /pilotage |
|---|---|---|
| Perdu | `duration_agent ≤ 0`, ce qui compte comme perdus les appels de durée 0 et ceux pas encore importés mais décrochés au softphone (WLC:78) | Ni décroché ni durée nulle ; ces cas vont dans `other` |
| Horaires | Aucun filtre d'horaires | Hors horaires mis à part |
| Exclusion des tests | `Call::excludeTests` | `is_test=false` |
| Étapes des perdus | Sépare **l'accueil** de **l'attente forcée** | Les fusionne dans `lostForced` |
| Appels « mesurés » | Exige `forced_wait` **et** `queue_wait` | `queue_wait` seul |
| Décrochés rapides | « ≤ 30 s » | Tranches « < 30 s » |
| Médianes | Exactes | Par tranches de 5 s |
| Granularité | Heures pleines | Demi-heures |
| Dates | Calculées avec l'heure de l'ordinateur (WLV:32-45) | Heure de Paris |

### Autres points

15. **`weeksSummary` ne dépend pas que des jours ouverts.** Il apparaît si `days` dépasse 14 lignes, jours fermés avec appels compris. Le `from` d'une semaine est le premier jour présent, pas forcément le lundi.

16. **Fuseau à vérifier dans `ops_minutes`.** Les demi-heures sont regroupées par `FLOOR(UNIX_TIMESTAMP(at)/1800)` sur une colonne `DATETIME` stockée en UTC (API:235, 258). Si la session MySQL de voxnode118 n'est pas en UTC (aucun `timezone` dans `config/database.php` ; l'application, elle, est en UTC), tout serait décalé d'une ou deux heures. Je n'ai pas pu le vérifier.

17. **Cache de l'API.** La clé de cache inclut `$centers`, mais `pilotage_day:{date}` (calcul en direct) est partagé. Avec 60 s de cache côté 118dash, 300 s côté API et 300 s pour `pilotage_day`, les chiffres d'aujourd'hui peuvent avoir jusqu'à environ 6 min de retard ; `computedAt` les date correctement.

18. **Rattachement des agents à une équipe.** Il se fait par le préfixe du `voxnode_username` (`CallCenters::of`), ce qui est conforme à la règle du projet. Un décroché sans `agent_id` tombe dans « Sans équipe ». Les valeurs négatives de cette ligne sont ramenées à 0 sans prévenir (API:785).

État actuel du dépôt : la route de la page `/pilotage` a été retirée (diff de `routes/web.php`). Restent `/data/pilotage` et `/wait-loss` (routes/web.php:114, 238-239). `config/ui.php` ne contient encore que Dashboard, Quality et Live.