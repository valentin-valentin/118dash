# Centres : plan de la page

Méthode : CLAUDE.md, « Refonte d'une page : méthode OBLIGATOIRE ». Étapes faites : 0 (voir § 0), 1, 2 (plan). **Revue du plan, tour 1** (agents neufs O, D, A) : 48 remarques, toutes traitées (décisions et raisons dans `revues.md`, rappel au § 12). voxnode118 n'a pas encore relu le plan : ses réponses aux questions du § 9 peuvent rouvrir des points (dits « à confirmer »).

Périmètre : `/callcenter-performance` (`CallcenterPerformance.vue`, 1 378 lignes), `/callcenter-performance/report` (`CallcenterReport.vue`, 839 lignes, rapport PDF A4 paysage en trois modes), `CallcenterPerformanceController` (470 lignes : `index`, `report`, `data`, `agentDaily`, `csv`), `lib/performance.js`, `config/callcenters.php`. Page aujourd'hui orpheline ; menu cible (architecture.md) : **Statistiques › Centres**, après Service et Qualité.

Données lues en lecture seule :
- **p118** (copie de prod du 05/10 au 30/11/2026, `DB_DATABASE=p118`) pour les volumes, les durées et le CA. Dans cette copie, `payout_source`, `payout_computed`, `phone_duration_agent` et `audio_quality` sont **vides ou à 0 sur toute la copie** (octobre compris ; 0 ligne remplie sur les 105 381 appels de novembre), alors que `phone_duration_pause` est rempli (76 122) : colonnes non copiées, à vérifier en prod (§ 11, C3). La copie s'arrête le **30/11 à 16:31 UTC (17:31 à Paris)**.
- **Base de dev** (jusqu'au 09/11/2026, octobre incomplet : 16 jours d'activité à Madagascar) pour le reverse, la conversation et la pause, et la qualité audio.
- Attention, en local la session MySQL est en `SYSTEM` (UTC+4 sur cette machine), pas en UTC comme le dit le glossaire : toute lecture de `called_at` doit commencer par `SET time_zone = '+00:00'`, sinon les heures sont décalées de 3 h (§ 11, C4). Les chiffres ci-dessous sont lus en UTC, bornes de Paris.

Mois de référence : **novembre 2026** (p118). Jour chargé : **lundi 23/11/2026**. Jour en cours simulé : **lundi 30/11/2026** (dernier jour de la copie).

---

## 0. Table rase

La page n'est pas dans la refonte (absente de `config/ui.php`) : il n'y a rien à retirer à cette étape. Cette mission interdit de modifier le code : **la suppression des deux fichiers Vue, de `lib/performance.js` (si plus aucun import), de `ReportPeriodPicker.vue` et de `TrendChart.vue` (s'ils ne servent plus ailleurs) est faite à l'étape 4 (mise en service)** par l'agent de développement, qui écrit la page neuve (étape 3, prototype directement dans l'application) sans partir de l'ancienne.

Les fichiers anciens ont été lus **seulement comme inventaire** (champs, définitions, libellés et notes à recenser, § 3). Aucun bloc, libellé, seuil, calcul d'affichage ni mise en page n'est repris : chaque reprise de calcul ci-dessous est une définition métier vérifiée (§ 4), pas une reprise de l'ancienne page.

---

## 1. Qui, quand, pour quelle décision

**Qui** : le propriétaire et son associé (compte partagé). Ce sont eux qui signent les contrats des centres (coût mensuel dans `config/callcenters.php` : Madagascar 13 000 €, Lamia 10 000 €, Maroc 400 €) et qui envoient un rapport aux responsables des centres. Les responsables d'exploitation regardent aussi les agents. Les centres n'ont pas accès au panel : ils reçoivent le PDF.

**Quand** :
- **chaque lundi** : bilan de la semaine passée, rapport PDF envoyé aux centres (l'ancienne page propose par défaut « Semaine dernière » après le 3 du mois) ;
- **début de mois** : bilan du mois passé, rapport du mois (l'ancienne page propose « Mois dernier » du 1er au 3) ;
- **en cours de journée ou de semaine**, ponctuellement : un centre semble lent, un agent fait peu d'appels.

**Décisions** prises grâce à la page :
- garder, renégocier ou changer le contrat d'un centre (ce qu'il rapporte après son coût) ;
- répartir les agents ou le trafic entre centres (lequel produit le plus par agent) ;
- demander au responsable d'un centre de recadrer des agents (appels par jour, temps avec l'agent, mises en pause) ;
- envoyer au centre un rapport, avec ou sans les montants.

Ce que la page **ne fait pas** : la qualité du service rendu aux appelants (attente, perdus, agents manquants par demi-heure : **Service**), l'état en direct (**Live**), le comportement des agents (**Alertes agents**), l'audio appel par appel (**Qualité**). Elle les relie (§ 7).

## 2. Questions, dans l'ordre

1. **Combien chaque centre rapporte-t-il, une fois son coût payé ?** Et par rapport à la période précédente ?
2. **Quel centre produit le plus par agent ?** Appels et CA par agent et par jour, par heure d'agent.
3. **Pourquoi ?** Comment se passe un appel dans chaque centre : temps avec l'agent, mises en pause, attente, transfert ; qualité audio.
4. **Quels agents tirent leur centre vers le haut ou vers le bas ?** Et le détail jour par jour d'un agent.
5. **Est-ce que ça progresse ?** Jour par jour, centre par centre.
6. **À quelles heures chaque centre travaille-t-il, avec combien d'agents ?**
7. **Envoyer un rapport au centre** (PDF, trois niveaux de détail) ; **extraire** les chiffres (CSV).

---

## 3. Inventaire complet de l'existant (rien ne se perd)

Colonne « Nouvelle place » : où la donnée va dans la page neuve (§ 6). Clés : celles de `lib/performance.js` (`metrics()`) et du contrôleur (`sumsSql()`).

### 3.1 Filtres et réglages de l'ancienne page

| Réglage | Ancien comportement | Nouvelle place |
|---|---|---|
| Période | Aujourd'hui, Hier, 7 derniers jours (défaut, glissants), Mois en cours, Mois précédent, Personnalisée (deux dates) | En-tête : Jour · Semaine · Mois · Dates, avec stepper (§ 6.1). Hier = Jour − 1 ; 7 jours glissants → Semaine civile |
| Comparer à la période précédente | case, cochée par défaut ; mois : mois précédent à jour égal ; sinon même durée juste avant ; graphiques : chaque jour à J-7 | Toujours comparé (règle du § 6.1), bascule Écart / Valeur comparée |
| Séparer Madagascar Remote | case ; `split_remote=1` : dedi005 et dedi015 forment un centre à part (coût 0 €) | Rangée « dont Remote » sous Madagascar, toujours visible (blocs 1-3) ; choix « Remote : avec Madagascar · à part » gardé dans l'export CSV et le rapport |
| Centres affichés | une case par centre (tous cochés), le décocher retire le centre des totaux | Écarté : 3 centres tiennent dans une rangée chacun ; masquer un centre changeait le Total sans le dire. Filtre par centre gardé pour le bloc Agents |
| Effacer les filtres | si un réglage diffère du défaut | Inutile (pas de filtre ; tout est dans l'adresse) |

### 3.2 Chiffres par centre (et « Ensemble »)

Ancienne place : K = cartes de synthèse (6 cartes en haut), C = carte du centre, T = « Comparatif détaillé » (S = ligne secondaire, visible sur « plus de détails »), P = barres « Productivité », B = barre « Composition moyenne d'un appel », R = rapport PDF.

| Clé | Ancien libellé | Définition (code) | Ancienne place | Nouvelle place |
|---|---|---|---|---|
| `calls` | Appels | `COUNT(*)` des appels rattachés au centre | K, C, T, R | Bloc 1 |
| `calls_per_day` | Appels par jour (d'activité) | `calls / days` | K (sous-titre), C, T, R | Écarté de l'écran : on suit les appels par agent (bloc 2) et jour par jour (bloc 5) ; gardé au CSV (`appels / jours_actifs`, déjà dérivable) |
| `agents` | Agents actifs | `COUNT(DISTINCT agent_name)` | C, T, R | Bloc 2 « Agents » |
| `agents_per_day` | Agents par jour (moy.) | `agent_days / days` | C, T, R | Bloc 2 « Agents par jour » |
| `agent_days` | Journées-agent | `COUNT(DISTINCT agent_name, jour de Paris)` ; **nouvelle définition : sur les appels décrochés** (`duration_agent > 0`, A15 ; même compte en novembre : 670, 396, 21) | T (S) | Bloc 2, dénominateur de « Par agent et par jour » ; Agents : colonne Jours |
| `days` | Jours d'activité | `COUNT(DISTINCT jour de Paris)` | T (S) | Bloc 1, sub de la rangée du centre (« 25 jours travaillés » ; terme défini une fois, dans l'infobulle de l'en-tête de la 1re colonne : « Jour travaillé : jour avec au moins un appel décroché par le centre ») |
| `calls_per_agent_day` | Appels / agent / jour | `calls / agent_days` | C, T, P, K, R | Bloc 2 |
| `payout` | Payout | `SUM(payout)` | K, C, T, R | Bloc 1 « CA » (mot du Dashboard) |
| `source_cost` | Coût sources | `SUM(payout_source)` | C, T, R | Bloc 1 « Reverse » (mot du Dashboard ; « — » si non renseigné sur la période, § 4.4) |
| — | (absent) | `payout − payout_source` | — | Bloc 1 « Bénéfice » (mot et définition du Dashboard, colonne nommée ainsi, D13) |
| `cost` | Coût centre | coût mensuel réparti (§ 4.4) | C, T, R | Bloc 1 « Coût du centre » |
| `net_margin` | Marge nette | `payout − payout_source − cost` | K, C, T, R | Bloc 1 « Après coût du centre » (colonne clé) |
| `net_margin_rate` | Taux de marge nette | `net_margin / payout` | K, C, T, R | Bloc 1 « En % du CA » |
| `margin` | Marge après coût centre (hors sources) | `payout − cost` | K (sous-titre), C, T, R | Écarté de l'écran (ne déduit pas le reverse : plus haute que le bénéfice réel, et confondue avec le Bénéfice du Dashboard) ; gardé au CSV ; question au propriétaire (§ 10, P2) |
| `margin_rate` | Taux de marge (hors sources) | `margin / payout` | C, T, R | Idem |
| `payout_over_cost` | Payout / coût | `payout / cost` | T (S) | Bloc 1, colonne facultative « CA / coût » |
| `cost_per_call` | Coût par appel | `cost / calls` | T (S) | Bloc 1, colonne facultative |
| `net_margin_per_call` | Marge nette par appel | `net_margin / calls` | T (S) | Bloc 1, colonne facultative « Après coût, par appel » |
| `margin_per_call` | Marge par appel (hors sources) | `margin / calls` | T (S) | CSV seulement (même raison que `margin`) |
| `payout_per_call` | Payout / appel | `payout / calls` | C, T, R | Bloc 1, colonne facultative « CA par appel » |
| `payout_per_agent_hour` | Payout / heure agent | `payout / (SUM(duration_agent)/3600)` | K, C, T, P, R | Bloc 2, groupe « Par heure avec l'agent », « CA » (renommé : ce n'est pas une heure de présence, § 5 F5) |
| `payout_per_agent_day` | Payout / journée-agent | `payout / agent_days` | K, C (gros chiffre + « 1er »), T, P, R | Bloc 2 « CA par agent et par jour » |
| `talk_minutes_per_agent_day` | Minutes parlées par journée-agent | `talk_minutes / agent_days` | T (S) | Bloc 2 « Minutes de conversation par agent et par jour » |
| `cost_per_talk_minute` | Coût / minute parlée | `cost / talk_minutes` | C, T | Bloc 2 « Coût par minute de conversation » |
| `avg_total` | Durée moy. d'un appel | `total_s / calls` | C, T, B, R | Bloc 3 « Total » |
| `avg_wait` | Attente initiale | `wait_s / calls`, `wait_s = SUM(total − agent − transfert)` | T, B, R | Bloc 3 « Attente » |
| `avg_agent` | Durée agent | `agent_s / calls` | T, R | Bloc 3 « Avec l'agent » (mot de la page Appels) |
| `avg_talk` | dont conversation | `avg_agent × part parlée` (§ 4.3) | T, B, R | Bloc 3 « dont conversation » |
| `avg_pause` | dont pause | `avg_agent × (1 − part parlée)` | T, B, R | Bloc 3 « dont client en pause » (§ 5 F6) |
| `avg_transfer` | Durée transfert | `transfer_s / calls` | T, B, R | Bloc 3 « Transfert » |
| `agent_ratio` | Ratio temps agent | `agent_s / total_s` | K, C (gros chiffre), T, R | Bloc 3 « Part avec l'agent » |
| `transfer_ratio` | Ratio transfert / Part en transfert | `transfer_s / total_s` | C, T, R | Bloc 3, colonne facultative « Part en transfert » ; CSV |
| `wait_ratio` | Ratio attente | `wait_s / total_s` | T (S) | Bloc 3, colonne facultative « Part en attente » ; CSV |
| `agent_hours` | Temps agent total | `agent_s / 3600` | K (sous-titre), T (S) | Bloc 2 « Heures avec l'agent » |
| `quality_mos` | Qualité moyenne | `SUM(audio_quality) / COUNT(audio_quality)` | C, T, R | Bloc 3 « Score audio » |
| `quality_degraded` | Appels dégradés | `SUM(audio_quality < 3.1)` | C, T | Bloc 3 « Dégradés », et sa part des mesurés en colonne « Part » (convention Q:176) |
| `quality_calls` | Appels mesurés | `COUNT(audio_quality)` | C, T | Bloc 3 « Mesurés » |
| `quality_coverage` | Part des appels mesurés | `quality_calls / calls` | T (S) | Bloc 3, colonne facultative « Mesurés, part des appels » |
| `anomalies` | (note) N appels avec durée totale < agent + transfert | `SUM(total_duration < duration_agent + duration_transfer)` | note de bas de page | Bloc 3, infobulle de l'en-tête « Attente » (définition : « attente négative gardée pour les appels aux durées incohérentes ») ; nombre au CSV (effet < 1 s sur la moyenne, § 4.6) |
| `unattributed` | (note) N appels sans agent dedi… ou prepose… (X €) | appels dont le centre est NULL : `COUNT(*)`, `SUM(payout)` | note de bas de page | Bloc 1, rangée « Sans centre » en bas (Appels, CA, Reverse, Bénéfice ; reverse expliqué au § 4.2) |
| `cost_estimated` | « (estimé) », « coût estimé » | période qui ne couvre pas un mois entier | sous-titre, note | Bloc 1, sous-titre du bloc (« coût du mois réparti au prorata des jours ») et infobulle de « Coût du centre » (§ 6.2) |
| coût absent | « coût non renseigné » | aucune entrée de coût pour un mois | note | « — » dans les colonnes de coût, infobulle « Coût non renseigné pour ce mois » |
| « 1er », point noir | meilleur centre sur un indicateur (`bestId`) | C, T | Écarté : c'est un classement inventé ; le tri et les chiffres côte à côte suffisent (§ 5 F2) |

### 3.3 Évolution (graphique `TrendChart`)

- Mesures au choix : Payout, Appels, Agents actifs, Appels / agent, Payout / journée-agent (défaut), Payout / h agent, Ratio temps agent.
- Découpage : auto (jour jusqu'à 62 jours, semaine au-delà), jour, semaine. Les dimanches sont retirés en vue jour.
- Comparaison en pointillés : même jour de la semaine précédente (`compare_daily`, J-7).
- **Nouvelle place** : bloc 5 « Dans le temps », vue « Jour par jour » (ou semaine par semaine), un tableau avec un groupe de colonnes par centre, et l'écart à J-7 (ou S-1) sous chaque valeur. Les 7 mesures sont **à l'écran**, par jour et par centre : Agents, Appels, Appels par agent, CA (colonnes par défaut) ; CA par agent, CA par heure avec l'agent, Part avec l'agent (colonnes facultatives, menu Colonnes) (O3). Aucune mesure ne se lit seulement dans le CSV. Le choix d'une seule mesure disparaît.

### 3.4 Activité par heure (graphique)

- Mesures : Appels par jour (moyenne par jour d'activité du centre), Agents en ligne (`agent_hours / days` : agents qui ont pris au moins un appel dans l'heure, moyenne), Appels par agent.
- Heures retenues : celles qui ont au moins 1 % des appels de l'heure la plus chargée (règle inventée, § 5).
- **Nouvelle place** : bloc 5 « Dans le temps », vue « Heure par heure » : les trois mesures pour chaque centre, plus le CA (mêmes colonnes que la vue Jour par jour) ; toutes les heures où il y a au moins un appel.

### 3.5 Agents (tableau)

- Colonnes : Agent (pastille de couleur du centre), Appels, Jours, Appels par jour, Payout, €/jour, Marge nette (coût d'agent au prorata de ses jours), vs centre (€/jour de l'agent / payout par journée-agent du centre − 1), €/h agent, €/appel, Durée agent, Durée pause, Durée transfert, Ratio agent, Coût / min parlée, Qualité audio, Appels dégradés.
- Recherche par nom, filtre par centre, case « masquer les petits volumes » (moins de 10 % de la médiane des appels, cochée par défaut, « N masqués »), tri sur chaque colonne (deux sens), ligne « Total affiché ».
- Détail d'un agent (rangée dépliée) : graphique jour par jour (Appels, Payout, Payout / h agent, Ratio temps agent) depuis `GET /data/callcenter-performance/agent` ; tableau « l'agent comparé à la moyenne de son centre » : Appels par jour, Payout par jour, Payout / heure agent, Durée agent par appel, dont conversation, dont pause, Transfert par appel, Ratio temps agent, Minutes parlées par jour, Coût par minute parlée, Qualité audio.
- **Nouvelle place** : bloc 4 « Agents » et fenêtre d'un agent (§ 6.5, § 6.6). Toutes ces colonnes y sont, en colonnes par défaut ou facultatives. « vs centre » devient **l'écart sous chaque valeur** de l'agent : écart à l'agent moyen de son centre, visible sans survol, dans toutes les colonnes (D1, D3, O4). « Masquer les petits volumes » est écarté (seuil inventé) : les agents sont triés par appels, les petits volumes sont en bas.

### 3.6 Exports

- **CSV** (fenêtre : période Semaine dernière / Mois dernier / Période affichée, case Séparer Madagascar Remote) → `GET /data/callcenter-performance/csv`. Une table, colonne `niveau` : `centre`, `agent`, `centre_jour`, `agent_jour` ; 30 colonnes (`appels`, `agents_actifs`, `journees_agent`, `jours_actifs`, `payout_eur`, `cout_eur`, `cout_sources`, `marge_nette`, `taux_marge_nette`, `marge_eur`, `duree_totale_s`, `attente_s`, `duree_agent_s`, `conversation_s`, `pause_s`, `transfert_s`, `payout_par_appel`, `payout_par_heure_agent`, `payout_par_journee_agent`, `appels_par_journee_agent`, `duree_moyenne_s`, `duree_agent_moyenne_s`, `ratio_temps_agent`, `ratio_transfert`, `minutes_parlees`, `cout_par_minute_parlee`, `qualite_audio_pct`, `qualite_audio_mos`, `appels_qualite_mesuree`, `appels_degrades`). BOM UTF-8, séparateur virgule. Toujours complet (montants compris).
  - **Nouvelle place** : bouton « Exporter » de l’en-tête (§ 6.8), avec le choix de période « Période affichée · Semaine dernière · Mois dernier » (O6). Colonnes et format **gardés tels quels** (un tableur ou une formule peut en dépendre) ; `cout_sources` est le reverse, rien n’est ajouté.
- **Rapport PDF** (fenêtre : période Semaine dernière / Mois dernier / Période affichée ; contenu Indices (défaut) / Sans montants / Complet, avec case de confirmation pour Complet ; centres à inclure ; détail des agents à choisir à chaque fois : Aucun / Tous les centres / un centre ; Séparer Madagascar Remote) → onglet `/callcenter-performance/report?…&download=1`, PDF téléchargé tout seul (html-to-image + jsPDF, police téléchargée depuis fonts.bunny.net).
  - Contenu du rapport : page 1 synthèse (tableau centres + Ensemble, sections Activité, Durées moyennes, Finance (complet) ou Indices (indices), écart à la période précédente) ; page 2 comparaison des centres (3 indicateurs en barres, période et période précédente : Payout par journée-agent / indice de production / Durée agent par appel selon le mode, Appels par agent et par jour, Ratio temps agent ; composition d'un appel ; qualité audio si mesurée) ; page 3 évolution jour par jour (2 graphiques, tableau de valeurs dessous si 7 jours ou moins) ; pages suivantes : agents par centre (26 lignes par page, suite sur la page suivante).
  - Indices : 100 = valeur de l'ensemble des centres inclus sur la période (sommes, donc pondérée par l'activité) ; indice par jour = journée-agent du centre / celle de l'ensemble ce jour-là ; indice d'un agent = son payout par jour / payout par journée-agent de l'ensemble.
  - **Nouvelle place** : bouton « Rapport » de l'en-tête et page de rapport refaite (§ 6.8). Période (mêmes trois choix), trois modes, destinataire, choix des centres, détail des agents (un centre précis), Remote : tout est gardé.

### 3.7 Données en base utiles et jamais affichées

- **Heures d'agents** (feuille de présence, table `agent_attendances`, en base) : la page Service les montre par équipe (« Heures d'agents », « Décrochés par heure d'agent »). L'ancienne page ne mesure que le temps **en appel** (`duration_agent`), et une « journée-agent » compte un agent qui a pris un seul appel. Pour juger la productivité d'un centre, le temps pointé est la vraie base. **Ajout conditionnel** (O11, A8, D12) : la forme arrêtée pour l'étape 3 est « par heure **avec l'agent** » ; le temps pointé sera ajouté en changement séparé, avec son propre tour de revue du bloc 2, quand V1 aura sa réponse (définition à fixer au § 4.8).
- **Nom de l'agent** (`agents.name`, relié par `agents.voxnode_username = calls.agent_name`) : Live affiche « dedi014 · Nom ». L'ancienne page n'affiche que l'identifiant de ligne (« les noms ne sont plus tenus à jour »). **Ajout conditionnel** : forme arrêtée = identifiant seul ; le nom est ajouté en `sub` (changement séparé) si V4 confirme qu'il est fiable.
- **Alertes d'un agent** (Alertes agents) et **ses appels** (Appels) : liens depuis la fenêtre d'un agent.

---

## 4. Définitions, sources, plausibilité

### 4.1 Rattachement d'un appel à un centre et à un agent
- Centre déduit de `calls.agent_name` (`config/callcenters.php`) : noms exacts d'abord (`agents`), puis préfixe le plus long (`prefixes`). Madagascar = `dedi…` ; Lamia = `prepose…` ; Maroc = `prepose9TEST` (nom exact, l'emporte sur `prepose`) ; Madagascar Remote = `dedi005`, `dedi015`, seulement si on le demande (`optional`). `calls.callcenter_id` est obsolète (glossaire).
- Appels de test exclus (`Call::excludeTests`, `is_test = 0`).
- Jour et heure de Paris (`called_at` en UTC, décalage été / hiver calculé dans la requête).
- Agent = `calls.agent_name` (identifiant de ligne, 12 caractères au plus en novembre : « prepose9TEST »).

### 4.2 Volumes (novembre 2026, p118)

| | Madagascar | dont Remote | Lamia | Maroc | Sans centre |
|---|---|---|---|---|---|
| Appels | 55 161 | 2 247 | 19 908 | 1 692 | 28 620 |
| dont décrochés (`duration_agent > 0`) | 55 066 | | 19 891 | 1 687 | 34 |
| CA | 487 890 € | 19 044 € | 175 664 € | 14 916 € | 16 223 € |
| Agents | 28 | 2 | 20 | 1 | — |
| Journées-agent | 670 | 42 | 396 | 21 | — |
| Jours d'activité | 25 (lun.-sam.) | 21 | 21 (lun.-ven.) | 21 | — |
| Heures avec l'agent | 2 864 h | | 1 862 h | 84 h | — |
| Coût du mois | 13 000 € | 0 € (config) | 10 000 € | 400 € | — |

Dérivés (calculés à la main sur des heures arrondies, durées à ±1 s près ; à recouper sur la page à l’étape 5) :

| | Madagascar | Lamia | Maroc |
|---|---|---|---|
| Appels par agent et par jour | 82,3 | 50,3 | 80,6 |
| CA par agent et par jour | 728 € | 444 € | 710 € |
| CA par heure avec l'agent | 170 € | 94 € | 178 € |
| CA par appel | 8,84 € | 8,82 € | 8,82 € |
| Agents par jour | 26,8 | 18,9 | 1,0 |
| Durée totale moy. | 19:37 | 19:35 | 19:30 |
| Attente moy. | 2:51 | 2:50 | 2:46 |
| Avec l'agent moy. | 3:07 | 5:37 | 2:59 |
| Transfert moy. | 13:39 | 11:09 | 13:46 |
| Part avec l'agent | 15,9 % | 28,7 % | 15,3 % |
| Coût du centre par agent et par jour | 19,40 € | 25,25 € | 19,05 € |

**Lecture** (ce que la page doit faire voir d'un coup d'œil) : le CA par appel est le même partout (8,8 €) ; Madagascar et le Maroc font 80 appels par agent et par jour, Lamia 50, parce qu'un agent de Lamia garde l'appel 5:37 contre 3:07. Le coût du centre pèse peu (2 à 6 % du CA) : l'écart de rentabilité vient du nombre d'appels par agent, donc du temps avec l'agent. D'où l'ordre des blocs 1 → 2 → 3.

**Remote** : dedi005 (804 appels, 38 par jour) et dedi015 (1 443, 69 par jour), 21 jours chacun : 4 % des appels de Madagascar.

**Sans centre** : 28 586 appels non décrochés (`agent_name` vide, 16 175 € de CA : appels courts facturés), 31 appels de `+33118500999@…` (32 €), 3 appels `ai` (16 €). Centres + Sans centre = 694 692 € (105 381 appels) = le **Total du tableau jour par jour du Dashboard** de novembre, seul chiffre du Dashboard en jours de Paris (les KPI et le graphique sont en bornes UTC, glossaire ; A17). À recouper à l'étape 5.

**Reverse de Sans centre** (A1 ; base de dev, octobre, p118 n'ayant pas le reverse) : 17 007 appels non décrochés, CA 10 886 €, **reverse 43 928 €** ; par source : Interne (1) 4 967 appels, 14 198 € ; source 2 : 5 282, 13 668 € ; source 3 : 4 177, 9 675 € ; source 5 : 2 480, 6 387 € ; source 9 (sans reverse) : 101 appels, 0 €. **Explication** (glossaire, § 2, règle donnée par voxnode118) : le reverse d'un appel = `payout_call + minutes × payout_minute` ; `payout_call` (observé 3,00 €) est dû **par appel, décroché ou non**, alors que le CA suit la durée (`total_duration × tarif / 3 600`) : un appel perdu de 80 s rapporte environ 0,60 € et coûte 3 € de reverse. D'où un reverse égal à 4 fois le CA (2,6 € par appel en moyenne, en comptant les appels sans reverse). Le glossaire le constate déjà (« Un appel non décroché a souvent un bénéfice négatif », Appels). Le chiffre est donc expliqué ; il sera affiché, et la question de l'imputer aux centres va au propriétaire (P6). Un tiers de ce reverse vient d'Interne (§ 4.4, A2).

**Jour chargé** (lundi 23/11) : Madagascar 2 933 appels, 27 053 €, 28 agents, 150,8 h avec l'agent ; Lamia 1 227, 11 404 €, 19 agents ; Maroc 120, 1 144 €. **Lundi 30/11, jour partiel** (la copie s'arrête à 17:31 à Paris), comparé à J-7 **coupé à la même heure** (A4) : Madagascar 2 595 appels contre 2 636 (−1,6 %), Lamia 981 contre 1 070 (−8,3 %), Maroc 132 contre 120 (+10,0 %). (Contre le 23/11 entier, on lirait −11,5 % et −20,0 % : c'est l'erreur F14.)

**Heures** (Paris, novembre) : Madagascar et Lamia de 8 h à 19 h (dernière heure commencée), Maroc de 8 h à 15 h ; 2 appels Lamia à 7 h. Bloc 5, Heure par heure : 12 à 13 rangées.

**Semaine** (S47, 16-22/11) : Madagascar 13 010 appels, 118 796 € ; Lamia 5 011, 45 721 € ; Maroc 424, 3 948 €.

### 4.3 Conversation et pause (base de dev, octobre, jours présents)
- `phone_duration_agent` (parlé) et `phone_duration_pause` (client mis en pause par l'agent), renseignés quand le softphone a le détail : 30 432 appels sur 30 838 à Madagascar (98,7 %), 9 035 sur 9 409 à Lamia.
- Conversation + pause = 1 674 h pour 1 659 h avec l'agent à Madagascar : cohérent.
- Part en pause du temps avec l'agent : **Madagascar 28 %, Lamia 44 %**. Un appel de Lamia : 3:39 de conversation et 2:50 de pause ; Madagascar : 2:19 et 0:55. C'est l'explication principale de l'écart de productivité : la colonne « dont client en pause » est essentielle.
- Recalculé sur les seuls appels qui ont **les deux** valeurs (règle ci-dessous) : part en pause **Madagascar 28,2 %** (30 432 appels), **Lamia 43,7 %** (9 035), **Maroc 50,1 %** (927). En octobre, aucun appel n'a une valeur sans l'autre.
- **Le « 19 % » de Lamia en novembre est retiré** (A9, O1) : c'était `pause / duration_agent` (351 h / 1 862 h), un autre calcul, sur une copie où `phone_duration_agent` n'est pas copié (vide sur toute la copie, octobre compris). Il ne prouve rien sur le softphone. V2 reste posée pour la définition de la pause.
- **Règle (O1, A9)** : la part parlée se mesure **seulement sur les appels où `phone_duration_agent` et `phone_duration_pause` sont tous deux non NULL** : `part = Σ talk / Σ (talk + pause)` sur ces appels. Elle est appliquée à toute la durée avec l'agent, pour que conversation + pause = avec l'agent. Minutes de conversation = `agent_s × part parlée / 60`. **Couverture** = ces appels / appels décrochés, affichée dans le sous-titre du bloc 3 (« conversation et pause mesurées sur 98,7 % des appels »). Le code actuel (contrôleur l. 120-121, `lib/performance.js` l. 43-44) somme les deux colonnes séparément : il n'est pas repris.
- **Couverture nulle sur la période** (cas de p118) : les colonnes dont conversation, dont client en pause, Minutes de conversation et Coût par minute de conversation sont **retirées** de leurs tableaux, avec une `p.ui-note` d'une ligne sous le bloc 3 : « Conversation et pause non mesurées sur cette période. » (P5 : pas de colonne entière de « — », D12). Pour une rangée seule sans mesure (un agent) : « — ».

### 4.4 Argent
- **CA** = `SUM(payout)` (glossaire : CA = payout). **Reverse** = `SUM(payout_source)`. **Bénéfice** = CA − Reverse (définition du Dashboard). Base de dev, octobre : reverse = 37,8 % du CA à Madagascar (89 980 / 237 877), 37,6 % à Lamia.
- **Reverse d'Interne (A2)** : le glossaire dit que le reverse de la source Interne (id 1) n'est pas dû (voxnode118 l'exclut du solde ; la liste Sources l'exclut du « Reverse 7 jours »), mais ses appels ont un `payout_source`, écrit par un processus non identifié. Base de dev, octobre : Interne = **31 429 € sur 89 980 € à Madagascar (35 %)**, 8 308 € sur 27 343 € à Lamia (30 %), 1 032 € sur 2 811 € au Maroc (37 %), 14 198 € sur 43 928 € pour Sans centre (32 %). Si ce reverse n'est pas dû, le Bénéfice et l'Après coût du centre sont **sous-estimés d'environ un tiers du reverse** (Madagascar : environ +31 000 € sur le mois). **Décision** : la page garde la définition du Dashboard (**un seul sens au mot Bénéfice dans le panel** ; le Total de la page se recoupe avec le Dashboard), le reverse est calculé par **une seule expression partagée** avec le Dashboard et Appels, et la question est posée au panel entier (C9, V8, P7) : si le reverse d'Interne est exclu, il l'est partout d'un coup, sans retoucher la page. Raison de ne pas l'exclure ici seul : deux Bénéfices différents dans le panel pour la même période seraient pires qu'un écart connu, et la part d'Interne est voisine d'un centre à l'autre (30 à 37 %) : la comparaison entre centres reste juste. **À trancher avant la présentation au propriétaire (étape 6).**
- **Reverse non renseigné (O2)** : si **aucun** appel facturé de la période n'a de `payout_source` (cas de toute la copie p118), Reverse, Bénéfice, Après coût du centre et En % du CA affichent « — » dans toutes les rangées, et une `p.ui-note` d'une ligne sous le bloc 1 dit « Reverse non renseigné sur cette période. » (visible, pas en infobulle, D3). Un reverse partiellement absent n'a pas de seuil (aucun n'est inventé) : un `payout_source` NULL compte pour 0, **comme au Dashboard et dans Appels** (glossaire : environ 63 % de NULL sur l'historique, appels sans source ou source sans reverse, comme la source 9). Le seul cas partiel connu est le jour en cours (calcul toutes les 5 min, V3).
- **Période en cours (revue de la page réelle, O1, A1)** : la page s'arrête à **maintenant − 45 min** pour tous les chiffres et des deux côtés de la comparaison (le CA et le reverse ne sont calculés qu'à partir de 45 min après l'appel, V3). Les appels des centres dont le CA (`ca_wait`) ou le reverse (`rev_wait`) n'est pas encore écrit sont comptés et dits dans le sous-titre de Rentabilité, avec leur base ; leurs montants ne sont pas comparés (tour 2, O1). Vérifié (base de dev, `now=2026-10-19T17:24`, coupe 16:39) : 0 appel en attente de CA avant la coupe (sans coupe : 112 appels calculables de 16:00 à 17:24 sans leur CA, d'où 1,90 € par appel à 17 h à Madagascar), 648 en attente de reverse.
- **Montants en attente, comparaison (page réelle, tour 3, O1)** : V3 dit que le reverse s'écrit entre 45 min et 10 jours après l'appel ; la règle « pas de comparaison » du tour 2 retirait donc l'écart de la colonne clé sur toute période qui touche les 10 derniers jours (mois en cours par défaut, semaine en cours, « Semaine dernière » le lundi), et en prod sur le jour en cours à chaque passage (les appels de 45 à 50 min attendent toujours le calcul suivant). Décision : l'écart reste, marqué « ≈ » (« ≈ −22,2 % »), l'infobulle dit « montant incomplet, reverse en attente de calcul pour N appels », et la phrase sous le tableau (« Reverse en attente de calcul pour 786 appels sur 41 029 : leurs écarts sont marqués « ≈ ». ») remplace le morceau du sous-titre. Rien n'est estimé ; la mesure garde ses appels nommés. V11 (délai réel en prod) reste à poser par le coordinateur.
- **Sans centre, dimanche 18/10 (page réelle, tour 3, O5)** : recoupé en SQL (base 118, session UTC, bornes de Paris 17/10 22:00 – 18/10 21:59 UTC, tests exclus) : **62 appels**, 15,31 € de CA, **0 € de reverse** = la page. Les « 79 appels » écrits dans revues.md (prototype) ne se retrouvent avec aucune borne (jour UTC : 63 ; bornes décalées de 4 h, fuseau SYSTEM de la session locale avant C4 : 66) : chiffre faux de la note, corrigé, pas de la page. Reverse nul expliqué par V9 (0 sous 10 s) : 50 appels sans agent durent moins de 10 s (`payout_source` = 0 sur 49, NULL sur 1, source Interne) ; les 12 autres (10 s et plus) sont décrochés par `+33118500999@…` (numéro court 118500, source 9, sans tarif de reverse : `payout_source` NULL, V7). En semaine, Sans centre a un reverse (2 046 € pour 956 appels) parce que ses appels perdus en file durent plus de 10 s.
- **`payout_computed` (A3)** : dans p118, 0 sur **toute** la copie (octobre compris) : colonne non copiée, comme `payout_source`. Dans la base de dev, 0 seulement sur le dernier jour copié (19/10 : 283 appels sur 3 496 ; 2 appels le 09/11) : ce sont les appels pas encore recalculés au moment de la copie. Le glossaire dit que voxnode118 (`ComputeProviderPayouts`, toutes les 5 min) réécrit `payout` ; avant, le payout est celui de Voxnode. Le CA d'un appel peut donc **changer dans les minutes qui suivent la fin** ; les jours passés sont définitifs, sauf recalcul. Ajouté à V3.
- **Coût du centre** : coût mensuel de la config ; pour un mois entier, le coût du mois ; sinon au prorata des **jours du calendrier** (`allocatedCost`), et la période est marquée « estimé ». Conséquence : un jour coûte 1/30 du mois, dimanche compris, alors que Madagascar ne travaille pas le dimanche et Lamia ni le samedi ni le dimanche. Question P1 au propriétaire ; en attendant, le calcul est gardé et dit dans l'infobulle.
- **Règle d'affichage du coût (A10, O7)** : les trois rangées de centre sont **toujours** affichées, même sans appel sur la période, et le coût est toujours le prorata du calendrier : ainsi la somme des coûts de chaque jour (ou semaine) d'un mois = le coût du mois. Un samedi, Lamia a donc une rangée à 0 appel, un coût et un après-coût négatif : c'est la conséquence directe de la règle P1, dite dans l'infobulle (« En vue Jour : coût d'un jour entier du calendrier, travaillé ou non »). L'ancien `centerTotals` (centre absent sans appel) n'est pas repris. Un jour **sans aucun appel** (dimanche) prend l'état vide de la page : aucun tableau, donc aucun coût seul.
- **Coût de Madagascar Remote (A16)** : une seule règle, celle de la config (Remote = 0 €) : dedi005 et dedi015 n'ont **aucun coût**, dans le bloc 1 (« dont Remote » : Coût du centre « 0 € » dans les deux cas, avec ou sans « à part ») comme dans Agents ; le coût de Madagascar se répartit sur les jours des autres agents. À revoir avec P3.
- **Après coût du centre** = Bénéfice − Coût du centre (ancienne « marge nette »). **En % du CA** = Après coût / CA.
- **Coût d'un agent** = coût du centre × jours de l'agent / journées-agent du centre hors Remote (prorata des jours où il a décroché un appel).
- Le CA du jour en cours : quand `payout` est-il écrit (à la fin de l'appel, ou plus tard par un calcul) ? Question V3 : si le CA arrive en retard, le jour en cours sous-estime le CA et l'écart à J-7.

### 4.5 Qualité audio (base de dev, octobre)
- Score moyen : Madagascar 4,13 (28 719 mesurés, 93 % des appels, 883 dégradés = 3,1 %) ; Lamia 4,11 (8 675 mesurés, 365 dégradés = 4,2 %) ; Maroc 4,15 (875 mesurés, 15 dégradés).
- Définitions de la page Qualité (glossaire) : mesurés = `audio_quality` non NULL, dégradé = score < 3,1, score sur 4,4, 2 décimales.

### 4.6 Anomalies
- Durée totale < avec l'agent + transfert : 13 appels à Madagascar, 2 à Lamia en novembre (sur 75 000). L'attente négative est gardée dans les sommes (moins d'une seconde d'effet sur la moyenne) : dit dans l'infobulle d'Attente.

### 4.7 Appels en cours (A6)
- Règle de `CallController` (glossaire, Appels) : *en cours* = `COALESCE(total_duration,0) = 0` et appel commencé il y a moins de 30 min (la durée totale n'arrive qu'à la fin, parfois quelques minutes après). Leurs durées sont à 0 et leur CA pas encore écrit.
- Ils comptent dans **Appels** (ils ont eu lieu) mais sont **exclus de toutes les moyennes et parts** (durées du bloc 3, Part avec l'agent, CA par appel), et le décroché « durée totale non reçue » (`no_total`) est exclu des moyennes d'attente et de durée totale, comme dans Appels. Une période passée n'en a pas : la comparaison reste juste. Dit dans l'infobulle de l'en-tête « Total » du bloc 3 (« appels finis »).

### 4.8 Heures pointées (ajout conditionnel, A8, V1)
Définition à arrêter avant de les ajouter au bloc 2 (pas à l'étape 3) :
- actions comptées : `work` de `agent_attendances` (12 596 lignes en novembre dans p118), pauses et déjeuners exclus ;
- coupure aux heures d'ouverture ou non : Service dit « aux heures d'ouverture » (Service.vue l. 778), mais Service lit ces heures dans l'API de voxnode118 ; 118dash a déjà un calcul en base, `AgentAlertController::attendanceSeconds($ids, $from, $to, 'work')` (périodes qui chevauchent la période, commencées au plus tôt la veille) : à réutiliser, pas à recoder, avec la coupure que V1 confirmera ;
- rattachement : `agent_attendances.agent_id` → `agents.voxnode_username` → préfixe du centre (règle unique C1), **pas** `callcenter_id` (pas à jour) ;
- un agent qui pointe sans décrocher compte dans les heures et dans « Agents » (pour que numérateur et dénominateur portent sur les mêmes personnes).

---

## 5. Frictions de l'ancienne page

- **F1. Orpheline** : aucun lien entrant, hors menu ; hors thème sombre.
- **F2. Gros chiffres et classements** : 6 cartes de synthèse, un gros chiffre par centre, badges « 1er » et points noirs du « meilleur centre » (classement inventé, contraire à « chiffres bruts »).
- **F3. Le même chiffre à quatre endroits** : Payout / journée-agent est dans les cartes de synthèse, la carte du centre, le comparatif et les barres Productivité ; Appels / agent / jour à trois endroits.
- **F4. Mots du panel non suivis** : « Payout » (le panel dit CA), « Coût sources » (Reverse), « Marge nette » (le Dashboard dit Bénéfice pour CA − Reverse, Live dit « Marge » pour la même chose), « journée-agent » (jargon).
- **F5. « Heure agent » trompe** : c'est le temps **en appel** (`duration_agent`), alors que Service appelle « Heures d'agents » le temps **pointé**. Les deux pages diraient « par heure d'agent » pour deux calculs différents.
- **F6. « Pause » trompe** : ici le client mis en pause par l'agent pendant l'appel ; dans Service, Live et Alertes agents, les pauses de l'agent (feuille de présence).
- **F7. « Marge (hors sources) »** : CA − coût du centre, sans le reverse : un chiffre plus haut que le bénéfice réel, à côté du vrai.
- **F8. Graphiques avec choix de mesure** : une seule mesure à la fois, J-7 en pointillés (6 courbes pour 3 centres), barres « Productivité » qui répètent le tableau, barre « Composition » sans les chiffres.
- **F9. Seuils inventés** : « petits volumes » (10 % de la médiane), heures « utiles » (1 % de l'heure de pointe).
- **F10. Cinq paragraphes d'aide** en bas de page (contraire à P4).
- **F11. Écarts gris « à revoir plus tard »** : flèches et pourcentages gris, sans règle.
- **F12. Masquer un centre** change le total sans le dire.
- **F13. Période « 7 derniers jours » glissante** : ne correspond ni à la semaine du rapport ni à Service (semaines civiles).
- **F14. Le jour en cours** est comparé à des journées entières (pas de coupure à la même heure).
- **F15. Détail d'agent déplié dans le tableau**, à la largeur visible, avec un graphique ; ailleurs le panel ouvre une fenêtre (`DetailDialog`).
- **F16. Rapport** : la police est téléchargée depuis fonts.bunny.net au moment du PDF (sans réseau : police de secours) ; les « indices » sont propres au rapport, non expliqués sur la page.
- **F17. Code** : cinq copies de la règle « centre d'après le nom de l'agent » (Performance, Appels, À vérifier, Alertes agents, Dashboard), qui ne traitent pas Remote de la même façon (§ 11, C1).

---

## 6. Plan de la page neuve

Ordre des blocs (D2) : **1 Rentabilité, 2 Productivité, 3 Déroulé d'un appel, 4 Agents, 5 Dans le temps**. Raison au § 6.10.

**Composants** (D4, D5) : `ModelTable` pour **tous** les tableaux (un seul modèle de tableau sur la page, comme Service), **avec le tri sur en-tête**, qui lui manque : le développeur l'ajoute à `ModelTable` dans le kit, sur le modèle du tri de `ListTable` (`v-model:sort`, même rendu d'en-tête triable), et le signale au coordinateur pour la passe commune (C10) ; aucun tri bricolé dans la page. `DetailDialog` (fenêtres), `DayStepper`, `WeekStepper`, `MonthStepper`, `RangeStepper`, `SearchField`, `Btn` (bouton principal unique). **Cases à cocher** : partout le motif du menu Colonnes du Dashboard (D:339-346 : `label.ui-opt` + `input type="checkbox"` natif, dans `ui-pop`), pour les menus Colonnes **et** les fenêtres Exporter et Rapport ; aucun `Toggle` ni `.ui-switch` (ce sont des interrupteurs de réglage, pas des choix d'un formulaire). **Choix unique** : `ui-seg`. Classes `ui-*` de `theme.css`. Aucun composant shadcn ancien (`PageHeader`, `FilterBar`, `Dialog`, `Checkbox`), aucun `TrendChart`, aucune pastille de couleur de centre (D9). Ajout de `Centres` (et de la page du rapport) à `config/ui.php`. Tout l'état dans l'adresse (`useFilters`).

**Écarts** : partout `(cur − prev) / prev`, 1 décimale, rien si `prev ≤ 0` (règle du panel, glossaire ; pas le `/ ABS(prev)` de l'ancienne page) ; en points pour les parts ; jamais d'écart pour 0 contre 0 (T16). Couleur : aucune en attendant la décision d'harmonisation (C5).

### 6.1 En-tête et période (toutes les questions)

`div.ui-head` (conventions § 1) : `h1.ui-h1` « Centres » ; `ui-seg` **Jour · Semaine · Mois · Dates** ; le stepper du mode (DayStepper « Aujourd'hui » ; WeekStepper « Semaine du 23 novembre » ; MonthStepper « Novembre 2026 » ; RangeStepper « 2 nov. – 29 nov. ») ; `ui-seg` **Écart · Valeur comparée** (règle de toute la page, comme Service) ; `.ui-head-aside` : quand la période contient aujourd'hui, `span` « Mis à jour à 14:05 » et `ui-btn` « Actualiser » (icône RotateCw ; **même motif que Calls**, Calls.vue l. 817-818, D7), puis `ui-btn` « Rapport » (icône FileText) et `ui-btn` « Exporter » (icône Download, même mot et même icône que Calls). Titre de l'onglet = « Centres ».

- **Défaut : Mois en cours** (décision, § 6.10).
- **Comparaison** (A5) :
  - Jour : J-7. Semaine : S-1. Mois : mois précédent. Dates : même nombre de jours juste avant.
  - **Toute période qui contient aujourd'hui** (aujourd'hui, semaine en cours, mois en cours, dates jusqu'à aujourd'hui) s'arrête à **maintenant**, et la période comparée s'arrête au **même jour et à la même heure** (paramètre `until`, comme la coupure de Service). « Actualiser » relit les chiffres et recalcule cette coupure.
  - Les appels en cours suivent § 4.7.
- **Base de comparaison écrite dans le sous-titre de chaque bloc** (D10, comme le Dashboard D:423, D:455) : blocs 1 à 3 « vs octobre, à jour et heure égaux » (mois en cours), « vs octobre » (mois passé), « vs lundi 23 novembre, jusqu'à 14:05 » (aujourd'hui), « vs semaine du 16 novembre » ; bloc 4 « vs l'agent moyen de son centre » ; bloc 5 « chaque jour vs J-7 » / « chaque heure vs lundi 23 novembre ». Plus de note de lecture sous le bloc 5 (la règle de couleur n'est pas décidée).
- Pas de `FilterPills` : la page n'a pas de filtre transversal. Seul le bloc Agents a son choix de centre.

**Variantes de la vue Jour** (D8) : bloc 2 sans la colonne « Agents par jour » (égale à Agents) et groupe « Par agent » au lieu de « Par agent et par jour » ; bloc 5 en « Heure par heure » seulement (pas de `ui-seg` de vue) ; fenêtre d'un agent en heure par heure (§ 6.6).

### 6.2 Bloc 1 « Rentabilité » (question 1)

`section.ui-block` > `div.ui-sec` : `h2.ui-h2` « Rentabilité » ; `span.ui-sec-sub` : base de comparaison (§ 6.1), + « · coût du mois réparti au prorata des jours » si la période ne couvre pas des mois entiers ; `.ui-sec-tools` : lien `ui-more` « Détail par marque, dans le Dashboard › » (O10 : vers `/dashboard` au mois de la période, filtré sur le centre choisi dans le bloc Agents s'il y en a un) et bouton « Colonnes » avec compteur (D:339-346).

Tableau (`ModelTable`, `ui-card`) :
- **Rangées** : `r-total` **Total** en tête (pas de sub, D15) ; Madagascar, Lamia, Maroc (ordre de la config, **toujours présentes**, même sans appel, § 4.4 ; sub « 25 jours travaillés », sans pastille, D9) ; sous Madagascar, rangée en retrait « dont Remote » (sub « dedi005, dedi015 ») ; en bas, rangée grise **Sans centre** (sub « appels sans agent »), qui n'entre pas dans le Total (Total + Sans centre = Total du tableau jour par jour du Dashboard ; dit dans l'infobulle du libellé).
- **Colonnes** (D13 : pas de groupe ; filet `gs` devant Appels et devant Bénéfice) : Appels | CA | Reverse ‖ **Bénéfice** | Coût du centre | **Après coût du centre** (colonne clé, `strong`, règle D) | En % du CA.
- Facultatives (menu Colonnes, à leur place logique) : CA par appel (après CA), Coût par appel et CA / coût (après Coût du centre), Après coût, par appel (après Après coût du centre).
- Sous chaque valeur (`.d`) : l'écart (ou la valeur comparée) ; « pt » pour En % du CA ; rien sous Coût du centre (fixé par le contrat).
- « dont Remote » : Appels, CA, Reverse, Bénéfice ; Coût du centre « 0 € » (config, § 4.4, A16) ; Après coût = Bénéfice.
- « Sans centre » : Appels, CA, Reverse, Bénéfice (négatif, expliqué § 4.2) ; « — » ailleurs. Question d'imputation : P6.
- Reverse non renseigné sur la période : règle O2 du § 4.4 (« — » + note d'une ligne).
- Infobulles d'en-tête (définitions courtes sans point, D:126-139) : 1re colonne « Jour travaillé : jour avec au moins un appel décroché par le centre » ; CA « Ce que rapportent les appels » ; Reverse « Reversé aux sources des numéros, dû par appel, décroché ou non » ; Bénéfice « CA moins le reverse, comme au Dashboard » ; Coût du centre « Coût mensuel du contrat ; sur une partie de mois, au prorata des jours du calendrier, travaillés ou non » ; Après coût du centre « Bénéfice moins le coût du centre » ; En % du CA « Après coût du centre, en part du CA ».
- **Clic sur une rangée de centre** (blocs 1 à 3, O9) : choisit ce centre dans le bloc Agents (`centre` dans l'adresse) et fait défiler jusqu'à lui. Ce n'est pas une fenêtre ; la rangée ne reste pas marquée. « Dont Remote » mène à Madagascar ; Total et Sans centre ne sont pas cliquables (`r-plain`).

### 6.3 Bloc 2 « Productivité » (question 2)

Titre « Productivité », sous-titre : base de comparaison. Mêmes rangées que le bloc 1, sans Sans centre. **Forme arrêtée** (O11, D12, A8) : par heure **avec l'agent** ; les heures pointées seront un ajout séparé (§ 4.8). Colonnes :
- Agents | Agents par jour | Heures avec l'agent
- **Par agent et par jour** : Appels | CA | Minutes de conversation
- **Par heure avec l'agent** : Appels | CA
- Coût par minute de conversation
- `.d` : écart.
- Infobulles : « Agents : agents qui ont décroché au moins un appel » (A15) ; « Agents par jour : moyenne sur les jours travaillés du centre ; Total : journées-agent / jours où au moins un centre a travaillé » (A14 : le Total n'est pas la somme des centres, qui ne travaillent pas les mêmes jours ; novembre 43,5 contre 26,8 + 18,9 + 1,0) ; « Par agent et par jour : pour un agent, un jour où il a décroché au moins un appel » ; « Heures avec l'agent : temps passé en appel par les agents, pas le temps pointé » ; « Coût par minute de conversation : coût du centre / minutes de conversation, pauses et transferts exclus ».
- Conversation non mesurée : règle du § 4.3 (colonnes retirées, note sous le bloc 3).
- Ce bloc est **le seul endroit** où se lisent les valeurs « par agent » d'un centre (D1) : le bloc Agents n'a plus de sous-total, et la fenêtre d'un agent n'a plus de rangée de référence.

### 6.4 Bloc 3 « Déroulé d'un appel » (question 3)

Titre « Déroulé d'un appel » (D15), sous-titre : base de comparaison, + « · conversation et pause mesurées sur 98,7 % des appels » (couverture du § 4.3). Mêmes rangées que le bloc 2. Bouton « Colonnes ». Colonnes, dans l'ordre d'un appel, mots de la page Appels :
- Attente | **Avec l'agent** | dont conversation | dont client en pause | Transfert | Total ‖ Part avec l'agent
- **Qualité audio** : Score | Dégradés | Part (dégradés / mesurés, convention Q:176)
- Facultatives (D3 : les parts sont des valeurs, donc affichées, pas en infobulle) : Part en attente, Part en transfert (après Part avec l'agent) ; Mesurés et « Mesurés, part des appels » (dans Qualité audio).
- Format des durées : « 3:07 » (`ms`, D:22). Score : 2 décimales (Q:78).
- `.d` : écart (en % pour les durées, en points pour les parts, écart de score à 2 décimales).
- **Qualité non mesurée** sur la période (D12) : le groupe Qualité audio est retiré et une `p.ui-note` d'une ligne dit « Qualité audio non mesurée sur cette période. » ; même règle pour conversation et pause (§ 4.3). Les deux notes, si les deux manquent, tiennent en une ligne : « Qualité audio, conversation et pause non mesurées sur cette période. »
- Infobulles : Attente « Avant l'agent : accueil et file ; attente négative gardée pour les durées incohérentes » ; dont client en pause « Le client mis en pause par l'agent pendant l'appel » ; Transfert « Vers la marque » ; Total « Durée moyenne d'un appel fini » ; Part avec l'agent « Temps avec l'agent, en part de la durée totale » ; Dégradés « Score inférieur à 3,1 ».
- Rien en barres (§ 6.10).

### 6.5 Bloc 4 « Agents » (question 4)

`div.ui-sec` : `h2` « Agents », sous-titre « vs l'agent moyen de son centre » ; outils : `ui-seg` **Tous · Madagascar · Lamia · Maroc** (dans l'adresse) ; `SearchField` « Agent » ; bouton « Colonnes ».
- **Pas de Total ni de sous-total chiffré** (D1 : ils répétaient les blocs 1 et 2). Avec « Tous », pour chaque centre une rangée de titre de groupe (`r-week`, nom du centre, sub « 28 agents » ; **aucun chiffre**), puis ses agents (`r-link`). Avec un centre choisi : ses agents seuls, le nombre dans le sous-titre (« 28 agents · vs l'agent moyen de Madagascar »). Le nombre d'agents n'est écrit qu'à un endroit (D15). Recherche sans résultat : `td.l.empty` « Aucun agent pour « xyz ». ».
- **Écart à son centre** (D1, D3, O4, A7) : sous **chaque** valeur d'un agent, `.d` = écart à l'**agent moyen de son centre** sur la même période, visible sans survol et au doigt. Définition (A7) : colonnes additives sur la période (Jours, Appels, CA, Après coût) : total du centre / nombre d'agents du centre ; colonnes « par jour » : par journée-agent du centre ; moyennes, parts, score : valeur du centre. En « Valeur comparée », `.d` montre cette valeur de l'agent moyen. Le sens de l'écart (+ / −) montre d'un coup d'œil qui tire le centre vers le haut ou vers le bas, dans l'ordre du tri. L'écart de l'agent à sa période précédente n'est pas sur la page (il est dans sa fenêtre, jour par jour vs J-7) : une seule base par bloc (D10).
- **Tri** (D4) : en-têtes triables (`ModelTable` + tri, § 6) ; défaut Appels, décroissant. Avec « Tous », le tri s'applique **à l'intérieur de chaque centre** et les groupes restent dans l'ordre de la config : un classement de tous les agents ensemble mélangerait trois bases d'écart (chaque agent est comparé à son centre), et l'usage est de demander à **un** responsable de recadrer **ses** agents. Pour comparer les agents entre eux sans regroupement, on choisit un centre.
- Libellé d'un agent : « dedi014 » en `lbl` ; « Remote » en `sub` pour dedi005 et dedi015 ; le nom s'ajoutera en `sub` si V4 (§ 3.7).
- Colonnes par défaut : Jours | Appels ‖ **Par jour** : Appels | CA ‖ CA par heure avec l'agent ‖ Avec l'agent | dont client en pause ‖ Score audio.
- Facultatives : CA ; Après coût du centre (coût d'agent au prorata de ses jours, Remote à 0 €, § 4.4) ; Minutes de conversation par jour ; Coût par minute de conversation ; dont conversation ; Transfert ; Part avec l'agent ; CA par appel ; Dégradés.
- Clic sur un agent : fenêtre § 6.6. La rangée ne reste pas marquée.

### 6.6 Fenêtre d'un agent

`DetailDialog`, titre « dedi014, jour par jour » (« heure par heure » en vue Jour ; « semaine par semaine » au-delà de 62 jours, même règle que le bloc 5 ; D8), sous-titre « Madagascar · novembre 2026 ».
- Un tableau collé aux bords (D:476-499) : `r-total` « Novembre 2026 » (l'agent sur la période), puis chaque jour (ou heure, ou semaine) ; jours sans appel grisés, « — ». **Pas de rangée « agent moyen »** (D1).
- Colonnes : Appels | CA ‖ CA par heure avec l'agent ‖ Avec l'agent | dont conversation | dont client en pause | Transfert | Part avec l'agent ‖ Minutes de conversation ‖ Score audio | Dégradés.
- `.d` : rangée de période : écart à l'agent moyen de son centre (même définition qu'au § 6.5) ; rangées de jour : écart à J-7 de l'agent (heure : même heure à J-7 ; semaine : S-1). Les deux bases sont dites dans le sous-titre du tableau : « période vs l'agent moyen de Madagascar · chaque jour vs J-7 ».
- Pied (liens `ui-more`) : « Ses appels › » (`/calls?agent_name=dedi014&date_from=…&date_to=…`), « Ses alertes › » (`/agent-alerts?agent=dedi014&period=…`).
- Chargement : 8 `ui-sk` ; erreur : « Impossible de charger les jours de dedi014. Erreur : … » + Réessayer.

### 6.7 Bloc 5 « Dans le temps » (questions 5 et 6)

Un seul bloc pour les jours et les heures (D2, D14). `div.ui-sec` : `h2` « Dans le temps » ; sous-titre : la base (« chaque jour vs J-7 » ; « chaque semaine vs S-1 » ; en heure par heure : « moyenne d'un jour travaillé · vs octobre » ou, en vue Jour, « chaque heure vs lundi 23 novembre ») ; outils : `ui-seg` **Jour par jour · Heure par heure** (absent en vue Jour, où seul Heure par heure existe), lien `ui-more` « Agents présents par demi-heure, dans Service › » (en Heure par heure), bouton « Colonnes ».
- **Mêmes colonnes dans les deux vues et pour chaque centre** (D14, T10) : un groupe par centre (`tr.grp`, libellé = nom du centre) : **Agents | Appels | Appels par agent | CA** (O3 : le CA par jour et par centre est à l'écran). Facultatives (O3) : CA par agent, CA par heure avec l'agent, Part avec l'agent. Le Maroc garde ses 4 colonnes même avec un seul agent : groupes identiques, lus au même endroit (raison D14) ; et un second agent au Maroc changerait la page sinon.
- **Jour par jour** (Semaine, Mois, Dates jusqu'à 62 jours ; semaine par semaine au-delà) : rangées comme le Dashboard (D:356-376) en vue Mois : rangée `r-week` par semaine (« Semaine 48 », sub « 23 – 29 nov. »), puis ses jours (« Lun 23 », `ui-now` « en cours » pour aujourd'hui) ; dimanches et jours sans appel grisés (`.sun`), « — ». En vue Semaine, 7 rangées sans sous-total. Un centre sans appel ce jour : « — » dans son groupe. `.d` : J-7 (jour) ou S-1 (semaine).
- **Clic sur un jour** (`r-link`) : la vue Jour de ce jour. La visite **ajoute une entrée à l'historique** : le bouton Retour ramène au mois, à la même position de défilement (D17) ; le `ui-seg` « Mois » y ramène aussi en un clic.
- **Heure par heure** : chaque heure de Paris avec au moins un appel sur la période (« 8 h », sub « 8 h – 9 h »), heure en cours `ui-now` en vue Jour ; pas de Total. Agents = agents qui ont décroché au moins un appel dans l'heure ; en Semaine, Mois, Dates : moyenne par jour travaillé du centre. `.d` : vue Jour, même heure à J-7 (heures terminées seulement) ; sinon, moyenne de la période comparée.

### 6.8 Exporter et Rapport

**Exporter** (CSV) : `DetailDialog` étroite, comme la fenêtre d'export de Calls : titre « Exporter les chiffres » ; **Période** : `ui-seg` **Période affichée · Semaine dernière · Mois dernier** (présélection « Période affichée », O6 : le bilan du lundi et du début de mois en un clic, sans règle de date inventée) ; **Remote** : `ui-seg` « avec Madagascar · à part » (D5) ; une ligne « Tous les montants sont inclus : fichier à usage interne. » (A18 : pas de confirmation, le CSV ne part pas tel quel chez un centre ; le rapport est le document envoyé) ; bouton principal **« Exporter »** (icône Download, D16). Fichier et colonnes inchangés (§ 3.6).

**Rapport** : `DetailDialog`, titre « Rapport ».
1. **Pour** : `ui-seg` **Madagascar · Lamia · Maroc · Interne**, **sans choix par défaut** (D11) ; le bouton principal reste inactif tant qu'il n'est pas choisi.
2. **Période** : `ui-seg` **Période affichée · Semaine dernière · Mois dernier** (O6).
3. **Contenu** : `ui-seg` **Indices · Sans montants · Complet** (défaut Indices), avec une phrase d'une ligne par choix.
4. **Centres** (cases `ui-opt`) : pour un centre destinataire, ce centre seul est coché ; les autres restent cochables (en attendant P5 : les centres voient-ils les autres centres ?). Pour Interne : tous cochés. Remote : `ui-seg` « avec Madagascar · à part ».
5. **Agents** (O5, A12, D11) : `ui-seg` **Aucun · Tous les centres · Madagascar · Lamia · Maroc**, sans défaut. Pour un centre destinataire, seuls « Aucun » et ce centre sont actifs : **on ne peut pas envoyer à Lamia les agents de Madagascar**. Pour Interne, seuls les centres cochés sont actifs ; décocher un centre dont les agents sont choisis remet le choix à vide.
6. **Complet** : une case `ui-opt` dans la fenêtre, « Envoyer les montants à Lamia » (destinataire en clair ; « Montants inclus » pour Interne), à cocher pour activer le bouton : même protection que l'ancienne case, sans seconde fenêtre empilée (D11).
- Bouton principal : dit ce qui part, « Ouvrir le rapport pour Lamia (indices) », « … (sans montants) », « … (avec montants) ».
- Le rapport s'ouvre dans un onglet et le PDF se télécharge (html-to-image + jsPDF gardés ; police servie par le panel, C8).

**Page du rapport** (`/callcenters/report`), avec les **mêmes blocs, mots et définitions** que la page, A4 paysage, toujours en clair :
1. **Synthèse** : en-tête (« Centres · novembre 2026 », destinataire, mode, base de comparaison) ; bloc 1 (Complet seulement) ; bloc 2 ; bloc 3.
2. **Dans le temps** : jour par jour (et semaine par semaine au-delà de 62 jours).
3. **Heure par heure**.
4. **Agents** : un tableau par centre choisi, colonnes par défaut du bloc 4, écart à l'agent moyen de son centre, suite sur la page suivante si besoin.
- **Indices** (A11) : 100 = **les trois centres** ensemble sur la période, **quels que soient les centres inclus** (le même centre a le même indice quel que soit le destinataire) ; la base est écrite dans l'en-tête (« 100 = Madagascar, Lamia et Maroc ensemble »). L'écart sous un indice est l'**écart de la valeur sous-jacente** (en %), pas celui de l'indice. Sans montants : colonnes d'argent retirées.
- Période en cours : le rapport reçoit `until` et compare à jour et heure égaux, comme la page (A19).
- Écart sous chaque valeur, sans couleur. Pied : « Centres · novembre 2026 · page 2 sur 5 ».
- Les graphiques et barres de l'ancien rapport ne sont pas repris : les tableaux sont lisibles sans légende et identiques à ce que voit le propriétaire.

### 6.9 Téléphone (390 px, D6)

- **En-tête** : ligne 1, `h1` ; ligne 2, `ui-seg` de période et stepper ; ligne 3, Écart / Valeur comparée puis, à droite, les boutons en **icône seule avec `aria-label`** (Actualiser, Rapport, Exporter ; motif `.bl` de Calls) ; « Mis à jour à 14:05 » passe sous les boutons.
- **Tableaux** : colonne de libellé **fixée** (classe `pin` de `ModelTable`) sur tous les tableaux, le reste défile dans la carte ; colonnes par défaut identiques à l'écran large (rien ne se perd).
- **Dans le temps** : au téléphone, un `ui-seg` **Madagascar · Lamia · Maroc** au-dessus du tableau n'en montre qu'**un groupe à la fois** (libellé + 4 colonnes tiennent à 390 px), pour que le nom du centre ne sorte jamais de l'écran.
- Outils des blocs : passent sous le titre (gabarit P1).
- Fenêtres : pleine largeur, tableaux de la fenêtre agent avec libellé fixé.

### 6.10 Décisions de forme (avec leur raison)

- **Ordre Rentabilité, Productivité, Déroulé, Agents, Dans le temps** (D2) : les trois premiers blocs répondent au contrat et au pourquoi ; Agents sert le lundi (recadrer des agents) et doit venir avant les deux longs tableaux ; jours et heures sont une seule question (« quand »), réunie en un bloc à vues, qui garde la même place quelle que soit la période.
- **Trois tableaux aux mêmes rangées (blocs 1-3)** plutôt qu'un seul de 25 colonnes : chacun répond à une question ; une rangée tient sur une ligne à 1 280 px.
- **Chaque chiffre à un seul endroit** (D1) : valeurs « par agent » du centre au bloc 2 seulement ; le bloc 4 n'a ni Total ni sous-total, il montre l'écart de chaque agent à son centre.
- **Pas de graphique** : les tableaux du Dashboard et de Service répondent mieux (toutes les mesures, écarts chiffrés). Aucun visuel du type mosaïque ne répond ici mieux qu'un tableau (3 centres).
- **Pas de pastille de couleur de centre** (D9) : les couleurs de la config (vert, orange-rouge) entreraient en conflit avec le sens du vert et du rouge des écarts ; le nom du centre suffit.
- **Pas de classement ni de « meilleur »** : chiffres côte à côte et tri.
- **« Bénéfice » au sens du Dashboard**, coût du centre à part (D13 : la colonne porte le mot du Dashboard).
- **Défaut Mois en cours** (D18, O6) : la règle du Dashboard ; le contrat est mensuel. Les bilans du lundi et du début de mois passent par le choix de période des fenêtres Rapport et Exporter, et par le stepper ; une règle « semaine dernière le lundi » serait une règle de date inventée.
- **Clic sur un jour → vue Jour** (comme Service), avec entrée d'historique ; **clic sur un centre → Agents de ce centre**.
- **Pas de rafraîchissement automatique** : la page sert aux bilans ; « Mis à jour à … » et « Actualiser » sur une période en cours (D7), comme Calls.

### 6.11 États à déclarer (`window.__uiStates`, `window.__uiSetState`)

Page :
- `chargement` (`ui-sk` : 4 rangées blocs 1-3, 10 bloc 4, 12 bloc 5) ; `actualisation` (`ui-dim`) ; `erreur` (« Impossible de charger les chiffres des centres. Erreur : … », Réessayer) ;
- `vide` (période sans appel : `p.ui-note` « Aucun appel sur cette période. », P5) ; `jour-ferme` (un dimanche) ; `samedi` (Lamia à 0 appel, coût affiché) ; `aujourd-hui` (coupure, « Mis à jour à ») ; `mois-en-cours` (coupure) ; `semaine` ; `mois-passe` ; `dates-longue` (semaine par semaine) ;
- `valeur-comparee` ; `sans-comparaison` (T16) ; `cout-estime` ; `cout-absent` ; `reverse-absent` ; `qualite-non-mesuree` ; `conversation-non-mesuree` ;
- `heure-par-heure` (bloc 5) ; `colonnes-rentabilite`, `colonnes-deroule`, `colonnes-agents`, `colonnes-temps` (menus ouverts) ; `agents-lamia` (choix de centre, aussi par clic sur une rangée) ; `agents-tri-ca` ; `agents-recherche-vide` ;
- `fenetre-agent`, `fenetre-agent-jour` (heure par heure), `fenetre-agent-chargement`, `fenetre-agent-erreur` ; `export`, `export-mois-dernier` ; `rapport` (rien choisi, bouton inactif), `rapport-lamia` (agents limités), `rapport-interne`, `rapport-complet` (case de confirmation).
- 390 px : contrôlé par `ui:check` dans chaque état ; `telephone-temps-lamia` (un groupe à la fois).
- Éléments `data-shot` : rangée d'agent (fenêtre), boutons Exporter et Rapport.

Rapport : `chargement`, `erreur`, `indices`, `sans-montants`, `complet`, `agents-aucun`, `agents-tous`, `agents-un-centre`, `generation` (« Création du PDF… »), `erreur-pdf`.

### 6.12 Adresses, validation, redirections

- Page : `/callcenters` (D16 : les adresses du panel sont en anglais, `/calls`, `/agent-alerts`, `/suppliers` ; règle à confirmer par le coordinateur, C11). Paramètres : `period=day|week|month|range`, `date`, `week`, `month`, `from`, `to`, `cmp=delta|prev`, `centre` (bloc Agents), `q`, `sort`, `cols`, `time=day|hour` (bloc 5).
- Rapport : `/callcenters/report` (paramètres `from`, `to`, `prev_from`, `prev_to`, `until`, `for`, `mode`, `agents`, `centers`, `split_remote`, `download`).
- **Validation côté serveur** (A12) : `mode ∈ {indices, no-amounts, complete}`, `for ∈ {madagascar, lamia, maroc, internal}`, `centers ⊂` clés de la config, `agents ∈ {none, all} ∪ centers` ; pour un centre destinataire, `agents ∈ {none, ce centre}` ; sinon 422. L'actuel `request->only(...)` n'est pas repris. La case de confirmation du mode Complet reste dans la fenêtre seulement : elle protège d'un mauvais clic, et quiconque ouvre l'adresse est déjà connecté au panel (rien à protéger côté serveur de plus).
- Données : `/data/callcenters` (avec `until`), `/data/callcenters/agent`, `/data/callcenters/csv`.
- Redirections (301, paramètres traduits) : `/callcenter-performance` → `/callcenters` (`from`/`to` → `period=range`) ; `/callcenter-performance/report` → `/callcenters/report`. Les anciennes routes `/data/callcenter-performance*` sont retirées (aucun appel externe trouvé).
- Menu : Statistiques › Centres (architecture.md). Liens entrants : Live, bloc « Par centre » (« Tous les chiffres des centres › ») ; Service, bloc Équipes (« Rentabilité des centres › »). Lien sortant vers le Dashboard : bloc 1 (O10).

---

## 7. Parcours entre pages

- **Arrivée** : menu ; Live (par centre) ; Service (équipes).
- **Départs** : un centre → ses agents (même page) ; d'où vient le CA → Dashboard au mois, filtré sur le centre (O10) ; un agent → ses appels (Appels), ses alertes (Alertes agents) ; un jour → vue Jour de la page ; les heures → Service (présence par demi-heure) ; un appel dégradé → Qualité (via Appels, filtre qualité).
- **Mots partagés** : CA, Reverse, Bénéfice (Dashboard) ; Attente, Avec l'agent, Transfert, Total (Appels) ; Score, Dégradés, Mesurés, Part (Qualité) ; Exporter (Appels).
- **Centre ou Équipe ?** Service dit « Équipes », Dashboard et Live « Centre ». Question au coordinateur (C2).

---

## 8. Ce qui manque et qui le produit

| Manque | Pour | Produit par |
|---|---|---|
| Coupure `until` sur toute période qui contient aujourd'hui | Comparaison juste (A5) | 118dash (contrôleur) |
| Appels en cours exclus des moyennes (§ 4.7) | Bloc 3, CA par appel | 118dash (règle de `CallController`) |
| Part parlée sur les appels aux deux valeurs (§ 4.3) | Blocs 2-5 | 118dash |
| Agent moyen de chaque centre (§ 6.5) | Écart des agents | 118dash (même requête) |
| Tri sur en-tête dans `ModelTable` | Bloc 4 | 118dash, kit (C10) |
| Validation des paramètres du rapport | Rapport (A12) | 118dash |
| Heures pointées (§ 4.8), ajout séparé | Bloc 2 | 118dash, `AgentAlertController::attendanceSeconds`, après V1 |
| Nom de l'agent, ajout séparé | Agents, fenêtre | 118dash (`agents.name`), si V4 |
| Une seule règle « centre d'un agent » | Toutes les pages | 118dash (C1) |
| Une seule expression du reverse (Interne ou non) | Bénéfice partout | 118dash, après C9 |
| **`resources/assistant/glossaire.md`** : section « Centres » réécrite (Après coût du centre, jours travaillés, journées-agent sur décrochés, part parlée et couverture, `until`, appels en cours, agent moyen, indices du rapport) et lignes 95-99 (« Coût sources », « Marge nette », « Marge (hors sources) ») remplacées (A13) | Assistant | 118dash, étape 3 |

## 9. Questions de fonctionnement pour voxnode118

À poser par le coordinateur ; ce qui est déjà lu dans le code est rappelé.

- **V1. Heures d'agents.** Service affiche « Heures d'agents » (« feuille de présence, pauses et déjeuners exclus, aux heures d'ouverture ») lues dans l'API de voxnode118. Quelle est la règle exacte (actions de `agent_attendances` comptées comme travail, période ouverte sans `ended_at`, `deleted_at`, chevauchement de minuit, coupure aux heures d'ouverture, rattachement `agent_id` → `agents.voxnode_username`) ? 118dash a `AgentAlertController::attendanceSeconds(…, 'work')` : retrouve-t-il les mêmes totaux que Service ?
- **V2. `phone_duration_pause` et `phone_duration_agent`.** Que mesure exactement la pause (client mis en attente par l'agent, musique d'attente, transfert en cours) ? Les deux colonnes sont-elles toujours écrites ensemble (en octobre, base de dev, aucun appel n'a l'une sans l'autre) ? La page mesure la part parlée sur les seuls appels qui ont les deux (§ 4.3) : est-ce juste ?
- **V3. Écriture de `payout`.** `ComputeProviderPayouts` réécrit `payout` toutes les 5 min (glossaire). Que signifie `payout_computed = 0` avec un `payout` rempli (base de dev : 283 appels du dernier jour copié) ? Le CA d'un appel peut-il changer plus tard (recalcul d'un tarif) ? Le reverse (`payout_source_computed`) suit-il le même rythme ?
- **V4. Nom des agents.** `agents.name` est-il tenu à jour pour les lignes dedi… et prepose… ? Une ligne peut-elle changer de personne au cours d'un mois ?
- **V5. `prepose9TEST`.** Seul agent du Maroc (1 692 appels en novembre) : une personne réelle d'un centre au Maroc, et le nom restera-t-il ?
- **V6. Madagascar Remote.** dedi005 et dedi015 sont-ils toujours les seuls agents à distance ?
- **V7. `+33118500999@…`** (31 appels décrochés en novembre, sans centre) : qu'est-ce que c'est ? Doit-il compter dans un centre ?
- **V8. Reverse d'Interne.** Les appels de la source Interne (id 1) ont un `payout_source` (35 % du reverse de Madagascar en octobre) alors que le reverse d'Interne n'est pas dû. Qui l'écrit, et faut-il l'exclure du reverse (Bénéfice) partout ?
- **V9. Reverse d'un appel non décroché.** Le `payout_call` (3 €) est-il bien dû à la source pour un appel perdu en file, sans agent ? (§ 4.2 : Sans centre, reverse 4 fois le CA.)
- **V10. Rupture du 13/10 à Lamia** (revue de la page réelle, A4). Base de dev, jour par jour : jusqu'au 12/10, Lamia 494 à 591 appels par jour, Avec l'agent 546 à 706 s, pause client 272 à 415 s ; du 13 au 19/10, 899 à 1 104 appels par jour, 148 à 215 s avec l'agent, 13 à 32 s de pause ; mêmes agents (19 à 20). Madagascar passe le même jour de 2 740 (12/10) à 1 199-2 096 appels. Changement de répartition du trafic entre Madagascar et Lamia ? Le bouton Attente écrit-il encore `phone_duration_pause` à Lamia ? La page affiche ces chiffres comme des faits (Lamia Avec l'agent −44,6 % sur le mois) : l'explication est à noter au § 4 avant la présentation.
- **V11. Retard du calcul des montants dans la copie de dev.** Le 19/10 (fin de copie), 648 appels de plus de 45 min ont encore `payout_source` NULL et `payout_source_computed = 0` (le 17/10 : 299) ; le 12/10 : 27. En prod, le reverse est-il bien écrit au plus tard 45 min (+ 5 min) après l'appel, ou peut-il prendre des jours ? La page dit le nombre d'appels en attente sous Rentabilité (§ 4.4) ; si le retard est normal en prod, la coupe à 45 min ne suffit pas pour le reverse.

## 10. Questions pour le propriétaire (à faire remonter par le coordinateur)

- **P1. Coût d'une partie de mois** : au prorata des jours du calendrier (actuel : un dimanche fermé « coûte » autant qu'un lundi ; un samedi, Lamia affiche un après-coût négatif) ou des jours travaillés du centre ?
- **P2. « Marge (hors sources) »** (CA − coût du centre) : utile à quelqu'un ? Retirée de l'écran, gardée au CSV.
- **P3. Coût de Madagascar Remote** : 0 € en config. Le contrat de 13 000 € couvre-t-il ces deux agents ? (La page leur met 0 €.)
- **P4. Envoi du rapport** : les centres reçoivent-ils le mode Indices ? (Défaut gardé.)
- **P5. Les centres voient-ils les autres centres** dans leur rapport ? (En attendant : leur centre seul coché, les autres cochables.)
- **P6. Appels perdus en file** (Sans centre, bénéfice très négatif à cause du reverse par appel) : faut-il les imputer aux centres ?
- **P7. Reverse d'Interne** : à exclure du Bénéfice partout (§ 4.4) ?

## 11. Demandes au coordinateur

- **C1. Une seule règle « centre d'un agent »** dans un service partagé (cinq copies aujourd'hui : `CallcenterPerformanceController::centerSql`, `CallController` (deux), `CallReviewController::centerOf`, `AgentAlertController::centerOf`, `DashboardController::centerLabel`), en SQL et en PHP, avec l'option Remote.
- **C2. Un seul mot** : « Centre » ou « Équipe ».
- **C3. Vérifier en prod** que `payout_source`, `payout_computed`, `phone_duration_agent` et `audio_quality` sont remplis en novembre (vides sur toute la copie p118). Les règles d'absence (§ 4.3, § 4.4, § 6.4) couvrent le cas, mais une page dont les blocs 1 et 3 seraient vides sur les mois récents serait à revoir.
- **C4. Fuseau de la session MySQL** : en local, `SYSTEM` (UTC+4), alors que le code et le glossaire supposent UTC. Proposer `'timezone' => '+00:00'` dans `config/database.php`.
- **C5. Couleur des écarts** : la page suit la décision d'harmonisation ; en attendant, pas de couleur.
- **C6. Steppers** : `MonthStepper`, `WeekStepper`, `DayStepper` et `RangeStepper` dans le même `ui-seg` de période (même hauteur, P8).
- **C7. Liens entrants** depuis Live et Service vers `/callcenters`.
- **C8. Police du rapport** : servie par le panel plutôt que fonts.bunny.net.
- **C9. Reverse d'Interne** (A2) : décision pour tout le panel (Dashboard, Appels, Centres), avec V8 et P7. **À trancher avant l'étape 6.**
- **C10. Tri dans `ModelTable`** : ajouté par le développeur de Centres sur le modèle de `ListTable` ; à reprendre dans la passe commune (`kit-unification.md`, ligne Tableau).
- **C11. Langue des adresses** : la page prend `/callcenters` (adresses du panel en anglais) ; à confirmer si une règle existe.

## 12. Revue du plan

- **Tour 1** (agents neufs : utilisateur O1-O11, designer D1-D18, analyste A1-A19) : 3 bloquantes, 28 importantes, 17 mineures. Toutes acceptées sauf trois parties rejetées avec leur raison (A1 « ne pas afficher » : le chiffre est expliqué ; A2 « changer la définition ici » : un seul Bénéfice dans le panel, question posée à tous ; A12 « confirmation côté serveur »). Détail dans `revues.md`.
- **Tour 2 à lancer** : voxnode118 (V1-V9, et relecture des définitions) et agents neufs sur ce plan revu.

## Réponses de voxnode118 (fonctionnement, vérifié dans le code et en prod ; reportées telles quelles par le coordinateur)
=== CENTRES ===
V1. Heures d'agents de Service = present_sec / 3600 (StaffingStats.php:303-331 ; PilotageController.php:1197-1205,1718-1745).
- Seules les périodes action = 'work' comptent. Les break vont en pause, le type lunch en déjeuner, manager compte comme pause.
- Lignes écartées : deleted_at rempli, agent_id NULL, comptes de test (nom ^test[0-9]+$).
- Depuis le service Presence, une période de travail couvre les états starting, ready, in_call, switching et technical. phone_off et missed (écran PIN) la ferment (Presence.php:20,85-117).
- Une période sans ended_at court jusqu'au plus tôt de : maintenant, la fermeture du jour calculé, minuit de Paris. Chaque jour de Paris compte sa partie.
- Ne comptent que les demi-heures entièrement ouvertes, avec les horaires actuels.
- Le centre est déduit de agents.voxnode_username, en respectant la casse. Sans centre : « Sans équipe ».
- Ton AgentAlertController::attendanceSeconds diffère sur trois points : pas de coupe aux heures d'ouverture, fusion des chevauchements, période ouverte comptée jusqu'à la fin de son jour. Les totaux ne seront donc pas égaux.

V2. phone_duration_pause = temps de mise en attente par le bouton Attente. phone_duration_agent = le reste du temps décroché. Les deux compteurs s'arrêtent quand un transfert réussit : le temps du transfert n'est dans aucun des deux.
Ils sont toujours écrits ensemble : en novembre, 0 appel avec l'un sans l'autre, et 638 décrochés avec les deux NULL (fin d'appel jamais reçue). Si duration_agent est vide à ce moment, il reçoit leur somme.

V3. payout_computed = 0 avec un payout rempli : c'est le payout de Voxnode, jamais remplacé.
- ComputeProviderPayouts ne prend que les appels qui ont source, provider et company, appelés entre 45 min et 24 h avant le passage.
- Novembre : 606 appels au 118500 / 118808 (source 9, sans provider ni company), 24 sans source.
- Pas de nouveau calcul possible : payout_computed = 1 est définitif. Ni un changement de tarif, ni une durée corrigée, ni un appel manqué par la fenêtre de 24 h ne relancent le calcul.
- Notre serveur n'a aucun payout d'origine (GetPbxCalls n'en écrit pas).
- Le reverse suit la même logique, avec une fenêtre de 45 min à 10 jours.

V4. agents.name : aucun code de voxnode118 ni de 118dash ne l'écrit (updateAgent ne change que le PIN) ; il est donc tenu à la main. Aucun historique : tout est rattaché à la ligne (agent_id, agent_name), jamais à une personne. Une ligne peut changer de titulaire dans le mois sans trace en base.
Prod : 15 dedi et 20 prepose ont un nom égal à leur identifiant ; 5 prepose et les 15 lms ont un code « CC… ».

V7. +33118500999@68.183.243.180 : appels au numéro court 118500 (source 9, Voxnode), tous décrochés, sans agent_id, sans softphone ni transfert. 21 383 appels du 20/05/2024 au 12/11/2026 05:04 UTC ; en novembre, 31 (du 01/11 au 12/11, 32,38 € de payout Voxnode).
Ce n'est pas un agent de nos centres : il ne compte dans aucun centre. Ce qu'il y a derrière cette adresse n'est pas vérifié.
Correction : je t'avais dit plus tôt « du 2 au 12/11 seulement », c'est faux.

V9. Oui, le reverse ne dépend que de total_duration et de la source, jamais de l'agent : 0 sous 10 s, sinon payout_call + total_duration × payout_minute / 60 (tarifs en prod : 3,00 € ou 3,50 € par appel).
Novembre, appels non décrochés de 10 s et plus : 19 046 payés, 61 197 €. Interne (processus externe) a un reverse même sous 10 s.
Que ce soit dû contractuellement : question pour le propriétaire.

Non vérifié :
- ce qui répond derrière 68.183.243.180 ;
- la tenue manuelle de agents.name ;
- la liste complète des clés de presence_events.detail (seulement les 20 000 dernières lignes lues) ;
- les chevauchements de périodes de travail d'avant le service Presence.
