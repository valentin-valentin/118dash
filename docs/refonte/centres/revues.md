# Centres : revues

## Revue du plan, tour 1

**Qui** : trois agents neufs, sans mon raisonnement : **utilisateur** (O1-O11), **designer produit** (D1-D18), **analyste** (A1-A19). voxnode118 n'a pas relu ce tour : les agents de page ne le contactent pas, ses questions sont au § 9 du plan (V1-V9), à poser par le coordinateur.

**Bilan** : 48 remarques. 3 bloquantes (D1, A1, A2), 28 importantes, 17 mineures. 45 acceptées entièrement ; 3 acceptées en partie, la partie rejetée ayant sa raison (A1, A2, A12). Le plan est modifié en conséquence (§ 3, § 4, § 6 à § 12 réécrits).

**Vérifications faites pour trancher** (lecture seule) :
- p118 : `payout_source`, `payout_computed`, `phone_duration_agent` et `audio_quality` sont vides ou à 0 sur **toute** la copie (octobre compris) : colonnes non copiées. Fin de la copie : 30/11, 16:31 UTC. Novembre : 105 381 appels.
- p118 : 30/11 contre 23/11 coupé à 16:31 UTC : Madagascar 2 595 / 2 636, Lamia 981 / 1 070, Maroc 132 / 120.
- p118 : journées-agent sur décrochés = journées-agent sur tous les appels nommés (670, 396, 21) ; agents 28, 20, 1 dans les deux cas ; 1 087 journées-agent sur 25 jours pour l'ensemble.
- Base de dev, octobre : part en pause sur les appels qui ont les deux valeurs : Madagascar 28,2 %, Lamia 43,7 %, Maroc 50,1 % ; aucun appel n'a une valeur sans l'autre.
- Base de dev, octobre : reverse par centre et par source (Interne 31 429 € sur 89 980 € à Madagascar) ; Sans centre 17 007 appels, CA 10 886 €, reverse 43 928 €, tous non décrochés ; `payout_computed = 0` seulement sur le dernier jour copié (283 appels le 19/10).
- Code et docs : `ModelTable` sans tri, `ListTable` avec ; menu Colonnes du Dashboard en `label.ui-opt` + case native (D:339-346) ; motif « Mis à jour à » + Actualiser de Calls (l. 817-818) ; infobulle des heures de Service (l. 778) ; `AgentAlertController::attendanceSeconds` ; glossaire (reverse par appel, Interne non dû, `ComputeProviderPayouts`, appels en cours).

### Utilisateur

| # | Gravité | Décision | Raison et changement |
|---|---|---|---|
| O1 | importante | Acceptée | Règle écrite au § 4.3 : part parlée sur les seuls appels aux deux valeurs non NULL, couverture sur ces mêmes appels. Couverture nulle : les quatre colonnes concernées sont **retirées** avec une note d'une ligne (plutôt que des colonnes de « — », P5 et D12) ; une rangée seule sans mesure garde « — ». Ajouté à V2. Le 19 % de Lamia est retiré (A9). |
| O2 | importante | Acceptée en substance | § 4.4 : aucun reverse sur la période → « — » dans Reverse, Bénéfice, Après coût, En % du CA, et note visible sous le bloc 1 (pas en infobulle, D3). Pas de seuil pour un reverse partiel : le NULL vaut 0 comme au Dashboard et dans Appels (63 % de NULL sur l'historique, appels sans source : un seuil « au moins un appel sans reverse » serait toujours vrai) ; le seul cas partiel connu est le jour en cours (V3). |
| O3 | importante | Acceptée | Bloc 5 « Dans le temps » : CA par défaut dans chaque groupe de centre ; CA par agent, CA par heure avec l'agent, Part avec l'agent en facultatives. § 3.3 : aucune mesure de l'ancien graphique n'est plus seulement au CSV. |
| O4 | importante | Acceptée, autre moyen | L'écart à son centre est désormais **sous chaque valeur** de l'agent (`.d`), visible sans survol et au doigt ; le signe (+ / −) montre la frontière dans l'ordre du tri. Plus besoin de rangée collée ni de rangée de référence placée dans le tri, qui répétaient les chiffres du bloc 2 (D1). |
| O5 | importante | Acceptée | Agents : « Aucun · Tous les centres · Madagascar · Lamia · Maroc » ; centres non cochés inactifs ; décocher un centre dont les agents sont choisis remet le choix à vide ; pas de défaut. Renforcé par le destinataire (D11). |
| O6 | importante | Acceptée | Choix « Période affichée · Semaine dernière · Mois dernier » dans Exporter et Rapport, présélection « Période affichée ». Défaut de la page inchangé (D18). |
| O7 | mineure | Acceptée | Infobulle du Coût du centre : « en vue Jour, coût d'un jour entier du calendrier, travaillé ou non ». Jour sans aucun appel = état vide, pas de coût seul. Règle du coût fixée avec A10, rattachée à P1. |
| O8 | mineure | Acceptée | « jours travaillés » partout ; défini une fois dans l'infobulle de la 1re colonne du bloc 1 (« jour avec au moins un appel décroché par le centre »). |
| O9 | mineure | Acceptée | Clic sur une rangée de centre (blocs 1-3) : centre choisi dans Agents (`centre` dans l'adresse) et défilement ; pas de fenêtre, rangée non marquée. Total et Sans centre restent `r-plain`. |
| O10 | mineure | Acceptée | Lien `ui-more` « Détail par marque, dans le Dashboard › » dans les outils du bloc 1, au mois de la période, filtré sur le centre choisi dans Agents. |
| O11 | mineure | Acceptée | Forme arrêtée pour l'étape 3 : « par heure avec l'agent », identifiant seul. Heures pointées et nom : ajouts séparés, avec leur propre tour de revue du bloc 2 (§ 3.7, § 4.8). |

### Designer

| # | Gravité | Décision | Raison et changement |
|---|---|---|---|
| D1 | **bloquante** | Acceptée | Un seul endroit pour les valeurs « par agent » d'un centre : le bloc 2. Le bloc Agents n'a plus ni Total ni sous-total chiffré (rangées de titre de groupe sans chiffre) ; l'écart de chaque agent à son centre est sous chaque valeur. La fenêtre d'un agent n'a plus de rangée « agent moyen » : sa rangée de période porte l'écart au centre. |
| D2 | importante | Acceptée | Blocs « Jour par jour » et « Heure par heure » réunis en « Dans le temps » avec `ui-seg` ; ordre Rentabilité, Productivité, Déroulé, Agents, Dans le temps ; raison au § 6.10. En vue Jour, Heure par heure seul : le bloc garde sa place. |
| D3 | importante | Acceptée | Écart au centre en `.d` (D1) ; part en attente et en transfert en colonnes facultatives ; part des dégradés en colonne « Part » (Q:176) ; mesurés et leur part en facultatives ; couverture de la conversation dans le sous-titre du bloc 3 ; reverse absent en note visible. Les infobulles ne portent plus que des définitions. |
| D4 | importante | Acceptée | `ModelTable` pour tous les tableaux, avec le tri ajouté au kit sur le modèle de `ListTable` (C10). Tri à l'intérieur de chaque centre avec « Tous » ; pas de classement de tous les agents ensemble, raison : trois bases d'écart différentes et un usage par responsable de centre ; on choisit un centre pour trier sans groupe. |
| D5 | importante | Acceptée | Cases : motif du menu Colonnes du Dashboard (`label.ui-opt` + case native) partout, fenêtres comprises ; pas de `Toggle` ni `.ui-switch` (interrupteurs de réglage). Remote : `ui-seg` « avec Madagascar · à part ». |
| D6 | importante | Acceptée | § 6.9 « Téléphone » : passage à la ligne de l'en-tête, boutons en icône seule avec `aria-label`, libellé fixé (`pin`) sur tous les tableaux, colonnes par défaut inchangées ; « Dans le temps » montre un centre à la fois au téléphone (`ui-seg` de centre), pour que le nom du centre reste à l'écran. 390 px contrôlé par `ui:check` dans chaque état. |
| D7 | importante | Acceptée | « Mis à jour à 14:05 » + « Actualiser » dans `.ui-head-aside` dès que la période contient aujourd'hui (motif Calls) ; Actualiser recalcule la coupure. Pas de rafraîchissement automatique. |
| D8 | importante | Acceptée | Variantes de la vue Jour écrites (§ 6.1) : sans « Agents par jour », groupe « Par agent » ; fenêtre d'un agent en heure par heure en vue Jour, en semaine par semaine au-delà de 62 jours. |
| D9 | importante | Acceptée | Pastilles de centre supprimées partout (conflit avec le sens du vert et du rouge) ; décision au § 6.10. |
| D10 | importante | Acceptée | Base de comparaison dans le sous-titre de **chaque** bloc et de la fenêtre d'un agent ; note de lecture retirée. Une seule base par tableau de la page (le bloc Agents ne compare plus qu'au centre). |
| D11 | importante | Acceptée | Destinataire en premier, « Pour : Madagascar · Lamia · Maroc · Interne », sans défaut ; il fixe les centres cochés et les agents permis ; bouton qui dit ce qui part ; Complet : case de confirmation dans la fenêtre avec le destinataire en clair, sans seconde fenêtre. Question P5 posée. |
| D12 | importante | Acceptée | État « qualité non mesurée » (groupe retiré + note), même règle pour conversation et pause ; états déclarés. Bloc 2 arrêté sur « avec l'agent ». |
| D13 | mineure | Acceptée | Colonnes « Bénéfice · Coût du centre · Après coût du centre · En % du CA », sans groupe, filet devant Bénéfice. |
| D14 | mineure | Acceptée | Mêmes 4 colonnes dans les deux vues de « Dans le temps ». Maroc garde ses colonnes : groupes identiques, et un second agent au Maroc changerait sinon la page (raison écrite). |
| D15 | mineure | Acceptée | Titre « Déroulé d'un appel » ; sub « 3 centres » retiré ; nombre d'agents à un seul endroit (rangée de groupe ou sous-titre, plus de Total). |
| D16 | mineure | Acceptée | Bouton « Exporter », icône Download. Adresses `/callcenters`, `/callcenters/report` (panel en anglais) ; à confirmer (C11). |
| D17 | mineure | Acceptée | Clic sur un jour : entrée d'historique, Retour au mois à la même position ; `ui-seg` « Mois » y ramène aussi. |
| D18 | mineure | Acceptée | Défaut Mois en cours écrit comme décision au § 6.10, avec sa raison et le chemin court du lundi (O6). |

### Analyste

| # | Gravité | Décision | Raison et changement |
|---|---|---|---|
| A1 | **bloquante** | Acceptée en partie | **Acceptée** : reverse de Sans centre ajouté au § 4.2, par source et décroché ou non (octobre : 17 007 appels, tous non décrochés, CA 10 886 €, reverse 43 928 €) ; V9 posée ; imputation aux centres posée au propriétaire (P6). **Rejetée** : « ne pas afficher la rangée ». Raison : le chiffre est **expliqué**, la règle étant déjà au glossaire (voxnode118) : reverse = `payout_call` (3 €) par appel, décroché ou non, + minutes × `payout_minute`, alors que le CA suit la durée ; un appel perdu de 80 s rapporte environ 0,60 € et coûte 3 €. Le glossaire constate déjà le bénéfice négatif des non décrochés (Appels). La méthode interdit d'afficher un chiffre **inexpliqué** ; celui-ci est un fait utile au propriétaire. |
| A2 | **bloquante** | Acceptée en partie | **Acceptée** : constat chiffré au § 4.4 (Interne = 35 % du reverse de Madagascar, 30 % de Lamia, 37 % du Maroc, 32 % de Sans centre) ; V8, P7, C9 ; reverse calculé par une seule expression partagée, pour qu'une décision s'applique partout d'un coup ; point à trancher **avant l'étape 6**. **Rejetée** : changer la définition sur cette page seule. Raison : deux sens du mot Bénéfice pour la même période dans le panel seraient pires qu'un écart connu, et la décision dépend d'un fait que seul voxnode118 connaît (qui écrit ce reverse, est-il vraiment non dû). La part d'Interne est voisine d'un centre à l'autre : la comparaison entre centres, cœur de la question 1, reste juste. Ce n'est plus bloquant pour la forme de la page (le développement ne dépend que de l'expression partagée), mais c'est un point ouvert qui bloque la présentation. |
| A3 | importante | Acceptée | Constat au § 4.4 : dans p118, `payout_computed` n'est pas copié (0 sur toute la copie) ; dans la base de dev, 0 seulement sur les appels du dernier jour copié, pas encore recalculés par `ComputeProviderPayouts` (toutes les 5 min, glossaire). Le CA peut changer dans les minutes après la fin ; V3 complétée. |
| A4 | importante | Acceptée | § 4.2 corrigé : 30/11 jour partiel (fin 17:31 à Paris) ; à la même heure : −1,6 %, −8,3 %, +10,0 % (vérifié). |
| A5 | importante | Acceptée | `until` sur **toute** période qui contient aujourd'hui ; sous-titre « vs octobre, à jour et heure égaux ». |
| A6 | importante | Acceptée | § 4.7 : règle « en cours » de `CallController` ; ces appels comptent dans Appels, hors de toutes les moyennes et parts ; `no_total` hors moyennes d'attente et de durée totale, comme Appels. |
| A7 | importante | Acceptée | « Agent moyen du centre » défini colonne par colonne au § 6.5 (additives : total / agents ; par jour : par journée-agent ; moyennes et parts : valeur du centre). Il n'est plus une rangée (D1) mais la base de l'écart. |
| A8 | importante | Acceptée | Définition complète à arrêter au § 4.8 (actions `work`, coupure aux heures d'ouverture à confirmer, `attendanceSeconds` à réutiliser, rattachement par `voxnode_username` et préfixe, agents qui pointent sans décrocher inclus) ; une seule forme pour l'étape 3, « avec l'agent ». V1 complétée. |
| A9 | importante | Acceptée | Même règle que O1. 19 % retiré (autre calcul, sur une colonne non copiée) ; parts recalculées sur la base de dev avec la règle : 28,2 %, 43,7 %, 50,1 %. |
| A10 | importante | Acceptée | § 4.4 : trois rangées de centre toujours présentes, coût toujours au prorata du calendrier ; somme des jours = coût du mois ; dit dans l'infobulle ; lié à P1 ; état `samedi` déclaré. |
| A11 | importante | Acceptée | Indices : 100 = les trois centres ensemble, quels que soient les centres inclus ; base écrite dans l'en-tête du rapport ; écart = écart de la valeur sous-jacente. |
| A12 | importante | Acceptée en partie | **Acceptée** : libellés de centre précis, seuls les centres cochés (et, pour un centre destinataire, lui seul) ; validation serveur de `mode`, `for`, `centers`, `agents` (422 sinon) au § 6.12. **Rejetée** : confirmation du mode Complet côté serveur. Raison : la case protège d'un mauvais clic dans la fenêtre ; ouvrir l'adresse demande d'être connecté au panel, donc d'avoir déjà accès aux montants : le serveur n'a rien de plus à protéger. |
| A13 | importante | Acceptée | Ligne au § 8 : section « Centres » du glossaire réécrite, lignes 95-99 remplacées, à l'étape 3. |
| A14 | mineure | Acceptée (explication) | Total = journées-agent / jours où au moins un centre a travaillé (43,5), expliqué dans l'infobulle : la somme des centres (46,7) additionnerait des moyennes sur des jours différents (Lamia ne travaille pas le samedi). |
| A15 | mineure | Acceptée | Agents et journées-agent comptés sur les appels décrochés (`duration_agent > 0`) ; même résultat en novembre (vérifié), sens juste. |
| A16 | mineure | Acceptée | Une règle : Remote coûte 0 € (config) dans le bloc 1 et dans Agents ; le coût de Madagascar se répartit sur les autres agents ; P3. |
| A17 | mineure | Acceptée | Chiffre de recoupement : Total du tableau jour par jour du Dashboard ; 105 381 appels, 694 692 €. |
| A18 | mineure | Acceptée (raison) | Ligne dans la fenêtre : « Tous les montants sont inclus : fichier à usage interne. » Pas de confirmation : le CSV est un outil interne, le rapport est le document envoyé aux centres. |
| A19 | mineure | Acceptée | `until` transmis au rapport ; même comparaison que la page. |

### Reste ouvert après ce tour
- **Bloquant pour la présentation (étape 6), pas pour le développement** : reverse d'Interne (C9, V8, P7).
- Réponses attendues : V1-V9 (voxnode118), P1-P7 (propriétaire), C1-C11 (coordinateur). Les ajouts conditionnels (heures pointées, nom des agents) auront leur propre tour de revue.
- **Tour 2 à lancer** sur le plan revu : voxnode118 et agents neufs.

## Prototype dans l'application (étapes 3 et 4, agent de développement, 01/12)

**Livré** : page `Centres` (`/callcenters`), rapport `CentresReport` (`/callcenters/report`), `CallcenterController` (index, report, data, agent, csv), `resources/js/lib/centres.js` (formats, mesures, colonnes partagées page / rapport), `components/centres/ColumnsMenu.vue` (menu Colonnes du Dashboard, D:339-346). Supprimés : `CallcenterPerformanceController`, `CallcenterPerformance.vue`, `CallcenterReport.vue`, `ReportPeriodPicker.vue`, `TrendChart.vue` (plus aucun import). `lib/performance.js` est gardé : `WaitLoss.vue` l'importe encore. Anciennes adresses redirigées en 301 (`/callcenter-performance` → `/callcenters`, `from`/`to` → `period=range` ; `/callcenter-performance/report` → `/callcenters/report`) ; anciennes routes `/data/callcenter-performance*` retirées. Glossaire : section « Page Centres » (§3) et lignes d'argent (§2) réécrites (A13).

**Données de relecture** : la base locale `118` (copie de dev, appels jusqu'au 19/10/2026 17:24 à Paris). Le mois en cours réel (décembre) y est vide : la page montre « Aucun appel sur cette période. » (état vide vérifié). Pour relire un jour en cours, la page accepte **hors production** `?now=AAAA-MM-JJTHH:MM` (`CallcenterController::now`, ignoré en production) : `now=2026-10-19T17:24` donne « Aujourd'hui », le mois en cours coupé à 17:24 et la période comparée coupée au même jour et à la même heure.

**Recoupements faits** (lecture SQL directe, base `118`, session en UTC) :
- Octobre entier : Total 41 206 + Sans centre 17 070 = 58 276 appels = `COUNT(*)` des appels hors tests sur les bornes de Paris ; CA 317 715 € + 10 928 € = 328 643 € (SQL : 328 642,84 €).
- Coupe du 19/10 17:24 : Madagascar 30 838 appels, reverse 89 980 €, 28 agents, 423 journées-agent, 16 jours travaillés ; Lamia 9 409, 27 343 €, 21, 247, 13 ; Maroc 959, 2 811 €, 1, 13, 13 ; Sans centre reverse 43 931 € (plan § 4.4 : 89 980, 27 343, 2 811, 43 928 sur la même copie).
- Lamia « Avec l'agent » 6:29 en octobre contre 11:33 en septembre (−43,8 %) : vérifié jour par jour, la durée avec l'agent de Lamia baisse à partir du **13/10** (corrigé au tour 1 de la page réelle, A4 : « 08/10 » était faux) ; c'est un fait de la copie, pas un calcul faux.

**Tour 1 (ui:check et relecture en pleine résolution, 1440 clair, 1440 sombre, 390 clair)** : trouvé et corrigé.
| # | Trouvé | Mesure | Correction |
|---|---|---|---|
| R1 | Écart des Jours d'un agent à +2 175 % | agent moyen = jours du centre (16) / 28 agents = 0,57 | Agent moyen des Jours = journées-agent du centre / agents (15,1) ; écart −0,7 % à +5,9 % |
| R2 | En-têtes qui débordent (« Coût par minute de conversation » −23 px, « Avec l'agent » −3 px) | tableaux à colonnes égales (`lw`) | Largeurs au contenu sur la page ; coupures voulues `\n` (« Coût du\ncentre », « En %\ndu CA », « CA par\nappel ») |
| R3 | 13 puis 10 combinaisons de retraits (limite 6) | filets `gs` dans des tableaux sans groupe (32 px), groupes d'une colonne (16/16, 16/20), densité serrée (9 px) | Pas de filet hors groupes ; « Part avec l'agent » et « Coût par minute » sans filet ; pas de `dense` : 6 combinaisons |
| R4 | Rangées de 53 / 69 / 88 px | sous-ligne « dedi005, dedi015 » et « Madagascar · Remote » coupées | Libellés sur une ligne (grand écran), 132 px mini au téléphone ; sous-ligne d'un agent de Remote = « Remote » |
| R5 | Heure en cours sur trois lignes (72 px) | la pastille `ui-now` se place après la sous-ligne (ModelTable) | Heures sans sous-ligne (« 8 h – 9 h » en infobulle) |
| R6 | Période comparée sans appel : rangées de 37 / 53 px | aucune seconde ligne réservée | Seconde ligne gardée, sous-titre « … : aucun appel » |
| R7 | « -33 003 € » (trait d'union) | `toLocaleString` | Signe moins typographique « − » |
| R8 | Ligne de base décalée de 3 px dans l'état Lamia | mesure pendant le défilement doux | L'état choisit le centre sans défiler (le clic d'un utilisateur défile toujours) |
| R9 | Données : 10 lectures de la table, 17 s pour un mois | chaque lecture d'un mois ≈ 1,5 s en local | Une seule lecture groupée (jour, heure, agent) avec les fenêtres en colonnes, sommes en PHP : 3,8 s pour octobre + septembre |
| R10 | Rapport : la synthèse dépasse la feuille A4 (Déroulé coupé, pied sur le tableau) | 3 tableaux de 5 rangées ≈ 1 000 px pour 660 | Un bloc par feuille |
| R11 | Rapport : colonnes des tableaux empilés pas au même endroit (−3 à −31 px) | largeurs au contenu | Largeurs fixes par colonne (Agents 74, Appels 72, Appels par agent 88, CA ou indice 92 ; agents : 905 px / colonnes) |
| R12 | Rapport : Dans le temps à 16 colonnes avec Remote à part | 1 296 px pour 1 059 | Remote se lit dans la synthèse et ses agents, pas dans Dans le temps |
| R13 | « 1 agents » | | accord |
| R14 | Vue Jour : Agents « Jours » toujours à 1, « Appels par jour » = Appels | | Colonnes retirées en vue Jour (D8) ; CA de la journée en facultative (le mettre par défaut alignait Agents sur Rentabilité, T10) |

**ui:check** (zéro ✗ sur ces adresses à un passage au moins) : `/callcenters`, `?period=month&month=2026-10`, `?period=month&month=2026-10&now=2026-10-19T17:24`, `?period=day&date=2026-10-19&now=2026-10-19T17:24`, `?period=day&date=2026-10-14`, `?period=day&date=2026-10-18` (dimanche), `?period=week&week=2026-W42` ; rapports `for=internal&mode=complete&split_remote=0`, `for=internal&mode=indices&split_remote=1`, `for=lamia&mode=indices`, `for=maroc&mode=no-amounts` (semaine). Seuls « ⚠ à regarder » restants : 14 px du libellé des pas à pas (kit) et 11 px de la pastille « en cours » (kit).
- Dernier passage : `?period=month&month=2026-10&now=…`, `?period=week&week=2026-W42`, `?period=day&date=2026-10-17` (samedi) : zéro ✗. `?period=day&date=2026-10-19&now=…` : zéro ✗ de contenu, mais un état (« reverse-absent ») n'a pas pu s'afficher (« __uiSetState is not a function »). Ces échecs d'état changent d'un passage à l'autre (« chargement », « rapport », « cout-absent », « colonnes-temps »…) : la page est rechargée pendant le contrôle (rechargements complets de Vite pendant que d'autres chantiers modifient le kit). Pas de cause dans la page trouvée ; à refaire quand la passe du kit sera finie.
- **Non contrôlé** : `?period=range` sur plus de 62 jours (semaine par semaine) : chaque chargement prend 13 s (71 jours + la période d'avant) et le contrôle de ses 25 états dépasse le temps permis. Relu seulement à l'œil sur la page.
- **Thème sombre non relu** : la page n'est pas encore dans `config/ui.php` (je ne le modifie pas) ; les captures « sombre » sont en clair. À relire dès l'ajout.

**Décisions de forme prises pendant le développement** (raison) :
- **« Écart · Valeur comparée » sous l'en-tête**, pas dans l'en-tête : à 1 280 px, titre + période + pas à pas + bascule + « Mis à jour à » + trois boutons dépassent la largeur (≈ 1 340 px pour 980 utiles).
- **Agents en `ListTable`** (kit) : c'est une liste d'enregistrements triable ; `ModelTable` n'a pas de tri et le kit ne se modifie pas pendant la passe commune. Conséquences : pas d'en-tête de groupe « Par jour » (libellés « Appels par jour », « CA par jour »), pas de rangée de titre de centre en mode « Tous » : le centre est en sous-ligne de chaque agent (« Remote » pour dedi005 et dedi015), les agents restent groupés par centre dans l'ordre de la config, triés à l'intérieur.
- **Définition de la 1re colonne** (« Jour travaillé : … ») dans l'infobulle du nom de chaque centre : `ModelTable` n'a pas d'infobulle sur l'en-tête de la 1re colonne.
- **Lien Dashboard** au mois de la période, **sans filtre de centre** : le filtre Centre du Dashboard lit `callcenter_id` (obsolète) et donnerait des chiffres faux.
- **Rapport** : téléchargé tout seul à l'ouverture (`download=1`), bouton « Télécharger le PDF » gardé ; police Inter intégrée au PDF depuis fonts.bunny.net (le panel la charge déjà de là) ; Total seulement si les trois centres sont inclus (sinon le Total des trois centres apparaîtrait chez un destinataire qui ne voit que son centre).
- **Dimanche avec des appels Sans centre** (18/10 : 62 appels ; « 79 » était faux, corrigé au tour 3 de la page réelle, O5) : bloc Rentabilité affiché (coûts au prorata, A10), les autres blocs remplacés par « Aucun appel rattaché à un centre sur cette période. » (P5 : pas de tableaux de « — »).

### Demandes au coordinateur
- **C10 (tri dans `ModelTable`)** : `sort` (v-model) et en-têtes triables comme `ListTable`, pour remettre le bloc Agents dans le même composant que les autres blocs, avec un en-tête de groupe « Par jour » et des rangées de titre de centre.
- **`ModelTable`** : `firstTip` (infobulle de l'en-tête de la 1re colonne) ; pastille `now` placée sur la ligne du libellé, pas après la sous-ligne.
- **`config/ui.php`** : ajouter `'Centres'` à `redesigned`. Pas `CentresReport` : le rapport est une feuille A4 toujours en clair (plan § 6.8).
- **Menu (`AppLayout.vue`)** : Statistiques › **Centres** (après Qualité), lien `/callcenters`, icône au choix du coordinateur (`Building2` proposé).
- **C7** : liens entrants depuis Live (bloc Par centre, « Tous les chiffres des centres › ») et Service (Équipes, « Rentabilité des centres › ») vers `/callcenters`.
- **C4** : `'timezone' => '+00:00'` dans `config/database.php` ; en attendant, `CallcenterController` met la session en UTC à chaque lecture (sans effet en prod, déjà en UTC).
- **Performance des longues périodes** : « Dates » sur 3,5 mois (et la période d'avant) lit 7 mois d'appels : 30 s en local. Un index couvrant sur `calls(called_at, …)` ou une table de sommes par jour et par agent la ramènerait sous la seconde ; à décider pour tout le panel.
- **Filtre Centre du Dashboard** d'après le nom de l'agent (C1), pour que le lien « Détail par marque » puisse porter le centre choisi.
- **C8** : police du rapport servie par le panel.

### Points ouverts
- Revue du prototype par des agents neufs et par voxnode118 (recoupement d'un total par bloc) : **pas faite dans ce tour** ; la page n'est pas à présenter avant.
- Reverse d'Interne (C9, V8, P7) : inchangé, bloque la présentation (étape 6).
- P1 à P7 sans réponse (coût au calendrier, Remote à 0 €, centres qui voient les autres centres…).
- Copie de dev sans données depuis le 19/10 : à relire sur p118 ou en prod pour novembre (et C3 : colonnes non copiées dans p118).

## Page réelle, tour 1 (01/12)

**Qui** : quatre relecteurs neufs sur les captures r1 (prises à 08:20-08:25, avant la dernière modification de Centres.vue à 08:51) : **designer** (D1-D15), **designer neuf** (N1-N15), **utilisateur** (O1-O10), **analyste** (A1-A11). voxnode118 n'a pas été contacté (consigne) ; ses réponses V1-V9 du plan ont servi.

**Bilan** : 51 remarques, 2 bloquantes (D1, O1), 19 importantes, 30 mineures. Corrigées : 45 (dont A4 en partie). Rejetée : 1 (D3, règle de couleur en attente du propriétaire). Renvoyées au coordinateur, avec leur raison : 5 (D1, N2, O3 : `config/ui.php` ; D2 : menu ; N10 : réponse de voxnode118 attendue) ; A4 : explication à demander à voxnode118. Captures refaites après le dernier changement de code (r2, plus bas).

### La décision de fond : période en cours (O1, A1, A11)
Le jour en cours comparait des montants pas encore calculés à un J-7 définitif (Reverse Madagascar −56,5 %, marge +8,5 pt à tort ; 1,90 € par appel à 17 h). **Décision** : toute période qui contient aujourd'hui s'arrête à **maintenant − 45 min**, pour **tous** les chiffres et des deux côtés de la comparaison ; l'en-tête dit « Chiffres jusqu'à 16:39 », les sous-titres « vs lundi 12 octobre, jusqu'à 16:39 ». Raisons : (1) voxnode118 V3 : CA et reverse sont calculés à partir de 45 min après l'appel ; (2) une seule coupe garde justes tous les rapports (CA par appel, par heure, En % du CA) — couper seulement les montants aurait mélangé CA à 16:39 et appels à 17:24 ; (3) la page sert aux bilans, les 45 dernières minutes se lisent dans Live ; (4) solution la plus simple (une constante, `figuresAt`). En plus, les appels calculables dont le CA ou le reverse n'est toujours pas écrit (`amt_wait`, fenêtres de V3 : 24 h et 10 jours) sont **comptés et dits** dans le sous-titre de Rentabilité (« CA et reverse en attente de calcul pour 648 appels »), jamais estimés. A11 disparaît avec : un appel commencé avant la coupe est fini (30 min au plus), il n'y a plus d'appel en cours dans les sommes.
Vérifié en SQL (base 118, 19/10 coupé à 14:39 UTC) : Madagascar 1 322 appels, 10 239 € de CA, 3 045 € de reverse, 28 agents ; Total Après coût = 16 445 − 5 313 − 754,84 = 10 377 € = la page ; 0 appel en attente de CA avant la coupe (sans coupe : 112 appels calculables sans CA de 16:00 à 17:24) ; 648 en attente de reverse = la page (copie faite pendant un retard du calcul du reverse : question V11 au plan). État `montants-en-attente` ajouté. Glossaire et plan § 4.4 mis à jour.

### Designer

| # | Gravité | Décision | Raison et changement |
|---|---|---|---|
| D1 | bloquante | **Renvoyée au coordinateur** (fichier interdit) | `config/ui.php` est hors de ce chantier (consigne) ; la demande est faite plus bas, avec la ligne exacte. En attendant, le sombre a été relu en forçant `html.dark` dans un navigateur piloté (script du bloc-notes, `scripts/ui-*` non modifiés) : mesures plus bas. |
| D2 | importante | **Renvoyée au coordinateur** | `AppLayout.vue` est hors de ce chantier ; demande déjà faite, répétée plus bas. |
| D3 | importante | **Rejetée** | `conventions.md` (décisions ajoutées) : la couleur selon le sens de la qualité est « proposée, en attente du propriétaire ; **sans réponse, pas de couleur** ». Service et Alertes agents suivent cette règle ; la règle du Dashboard (hausse toujours verte) peindrait en rouge une amélioration (Attente −94 %), contraire à « rouge = dégradation » (grille). Les deux règles existent déjà dans le panel : c'est au propriétaire de trancher C5 pour toutes les pages ; demande au coordinateur plus bas. |
| D4 | importante | Corrigée (vérifiée) | Captures r2 refaites après le dernier changement : en vue Jour, Agents n'a plus Jours, Appels par jour ni CA par jour, menu Colonnes compris. |
| D5 | importante | Corrigée | Largeur de chaque colonne fixée par son en-tête coupé ou sa valeur du pire cas, jamais par le contenu affiché (`table-layout: fixed`) ; quand la carte est plus large, seules les colonnes de chiffres s'élargissent, au prorata (la colonne Centre reste à 180 px). Mesuré (bords droits des en-têtes, 1440) : Rentabilité 412, 554, 697, 839, 981, 1123, 1266, 1408 en Jour, en Mois et en Valeur comparée, à l'identique ; Dans le temps 376 … 1408 identiques en Jour et en Mois. |
| D6 | importante | Corrigée | Les largeurs ne dépendent plus du contenu : chaque en-tête coupé (`\n`) l'est toujours, dans toutes les vues (Coût par minute / de conversation 132 px, Minutes de / conversation 112 px, Heures avec / l'agent 116 px). |
| D7 | importante | Corrigée | Pendant le chargement : bascule Écart / Valeur comparée (inactive), titres, sous-titres, outils, « Chiffres jusqu'à » et boutons restent en place ; squelette de 6 rangées de 54 px (Rentabilité) et 5 (Productivité, Déroulé), en-têtes de 48 px (+ 34 px de groupe). Mesuré : Rentabilité à y = 180 chargé et en chargement ; hauteurs de rangées 54 ×5 + 53 identiques ; Productivité et Déroulé à la même hauteur. |
| D8 | mineure | Corrigée | Colonne Centre à 180 px mesurés dans les trois tableaux de centres (1440 et 1280 ; le navigateur élargissait aussi la 1re colonne d'un tableau plus étroit que sa carte : les colonnes de chiffres sont maintenant élargies par la page). Le filet après Centre reste la règle du kit : seulement dans un tableau à groupes (T2), donc pas dans Rentabilité. |
| D9 | mineure | Corrigée dans la page | Cause : la page retirait les `\n` des en-têtes d'Agents, donc ListTable restait à 40 px. Les coupures voulues sont gardées : en-têtes à 48 px, comme ModelTable. |
| D10 | mineure | Corrigée | Une colonne clé par sujet, en gras partout où elle est : « Après coût du centre » (Rentabilité, Agents), « Avec l'agent » (Déroulé, Agents, Dans le temps, fenêtre d'un agent). Productivité n'a pas de colonne clé. |
| D11 | mineure | Corrigée | « Part / avec l'agent » partout (page, Agents, Dans le temps, fenêtre, rapport). |
| D12 | mineure | Corrigée | Une seule forme dans les sous-titres de fenêtre (`periodTxt`) : « lundi 19 octobre, jusqu'à 16:39 », « octobre 2026 », « 12 – 18 oct. ». Fenêtre d'un agent : rangée de tête « Journée » (vue Jour) ou « Total », la période n'est plus répétée. |
| D13 | mineure | Corrigée ; chiffre recoupé | Agent seul de son centre : pas d'écart (infobulle « Seul agent du centre »), page et fenêtre. Productivité, Agents 0,0 % : recoupé en SQL, 28 / 19 / 1 agents le 19/10 et le 12/10 jusqu'à 14:39 UTC : l'écart nul est juste. |
| D14 | mineure | Corrigée | Téléphone : pas à pas sur toute la largeur ; bascule Écart à gauche des boutons, sur leur rangée ; « Chiffres jusqu'à » retiré au téléphone (l'heure est dans chaque sous-titre). Trois rangées avant le premier bloc au lieu de quatre ; bords droits du pas à pas et des boutons alignés. |
| D15 | mineure | Corrigée | En erreur : l'en-tête garde ses boutons (même largeur) ; Rapport et Exporter inactifs tant qu'aucun chiffre n'est chargé. « Mis à jour » n'a pas de « dernière réussite » à garder : une erreur sur une autre période efface les chiffres d'avant, qui ne sont pas ceux de la période demandée. |

### Designer neuf

| # | Gravité | Décision | Raison et changement |
|---|---|---|---|
| N1 | importante | Corrigée (vérifiée) | Comme D4. |
| N2 | importante | Renvoyée au coordinateur | Comme D1. |
| N3 | importante | Corrigée | Dans le temps : mêmes largeurs dans chaque groupe (Agents 80, Appels 84, CA 96, Avec l'agent 84 px ; 1re colonne 144 px). Mesuré à 1440 : bords droits 376, 456, 540, 636 / 720, 800, 884, 980 / 1064, 1144, 1228, 1324 : écarts de 80, 84, 96 identiques dans chaque groupe. |
| N4 | importante | Corrigée | Rangée « Total des centres » (infobulle : « Madagascar, Lamia et Maroc ensemble, sans Sans centre ») ; Sans centre reste en gris, dernière, avec son infobulle. |
| N5 | mineure | Corrigée | Base négative ou nulle d'un montant : écart en euros avec son signe (« +994 € »), partout (`cellOf`). |
| N6 | mineure | Corrigée | Comme D8. |
| N7 | mineure | Corrigée | Productivité : Coût par minute de conversation avant les groupes, à côté d'Heures avec l'agent ; le bandeau des groupes va jusqu'au bord droit. |
| N8 | mineure | Corrigée | Comme D5. |
| N9 | mineure | Corrigée | Comme D13. |
| N10 | mineure | **Renvoyée** | prepose9TEST est le Maroc par la config (`agents` exacts) ; question V5 déjà posée, sans réponse ; le sortir changerait la définition d'un centre sans fait nouveau. Demande au coordinateur. |
| N11 | mineure | Corrigée | Comme D7. |
| N12 | mineure | Corrigée | Comme D12 ; dates de « Semaine dernière » et « Mois dernier » en infobulle des boutons. |
| N13 | mineure | Corrigée | Sous 900 px, Colonnes calé à droite dans tous les blocs (`margin-left: auto`, mise en page). |
| N14 | mineure | Corrigée | « CA pour 1 € / de coût » en euros (« 22,90 € ») ; « Après coût / par appel » sur le modèle de « Coût par / appel » (« du centre » retiré : l'en-tête aurait trois lignes). |
| N15 | mineure | Corrigée | « Impossible de charger les chiffres des centres. » + Réessayer ; le code (« HTTP 500 ») en infobulle et en console. Même règle dans la fenêtre d'un agent. |

### Utilisateur

| # | Gravité | Décision | Raison et changement |
|---|---|---|---|
| O1 | bloquante | Corrigée | Voir « décision de fond ». |
| O2 | importante | Corrigée | En « Tous », tous les agents sont triés ensemble, le centre en sous-ligne ; chaque écart reste celui de l'agent à son centre. Une rangée de titre par centre attend le tri dans ModelTable (C10) ; un tri qui paraît cassé était pire. |
| O3 | importante | Renvoyée au coordinateur | Comme D1. |
| O4 | importante | Corrigée | Sous-titre « jour travaillé moyen · vs septembre, à jour et heure égaux », lien « Présence, dans Service » : le titre tient sur une ligne à 1440 (relu en r2). `white-space: nowrap` du titre : demande au coordinateur (theme.css). |
| O5 | importante | Corrigée | Dans le temps : Agents, Appels, CA, **Avec l'agent** par défaut ; Appels par agent en facultative. |
| O6 | mineure | Corrigée | Agent seul : comme D13. Jours : plus d'écart (la valeur brute dit l'absence ; l'écart répétait les jours du centre). |
| O7 | mineure | Corrigée | Toute semaine incomplète dit son nombre de jours, « 19 oct. · 1 j » compris. |
| O8 | mineure | Corrigée | Sous-titres de fenêtre et rapport : « 1er – 19 oct. 2026, jusqu'à 16:39 » sur une période en cours ; dates des choix en infobulle. |
| O9 | mineure | Corrigée | Base négative : écart en euros (N5). Qualité non mesurée sur la période comparée : « qualité audio sans comparaison » dans le sous-titre de Déroulé (le kit laisse vide une colonne sans aucune comparaison). |
| O10 | mineure | Corrigée | Téléphone : Après coût du centre et En % du CA juste après la colonne fixée, toutes les colonnes gardées. |

### Analyste

| # | Gravité | Décision | Raison et changement |
|---|---|---|---|
| A1 | importante | Corrigée | Voir « décision de fond ». |
| A2 | importante | Corrigée | Coût du Total du rapport = somme sur les clés de coût renvoyées par le serveur. |
| A3 | importante | Corrigée | Feuille Heure par heure : 100 = CA d'un agent dans une heure des trois centres (Σ CA / Σ couples agent-jour des heures). Glossaire mis à jour. |
| A4 | importante | Corrigée en partie | Date corrigée dans ce fichier (13/10). Rupture recoupée en SQL (591 → 1 104 appels, 546 → 215 s avec l'agent, 272 → 32 s de pause, mêmes 20 agents) ; l'explication demande voxnode118 : question V10 au plan, à faire poser par le coordinateur avant la présentation. |
| A5 | importante | Corrigée | Captures r2 après le dernier changement, sur : jour en cours, mois en cours, jour passé (14/10), samedi (17/10), dimanche (18/10), semaine 42, septembre, plus de 62 jours, décembre (vide). États ajoutés : `vide`, `jour-ferme`, `samedi`, `montants-en-attente`, `fenetre-agent-maroc`. |
| A6 | mineure | Corrigée | « … mesurées sur 98,1 % des appels décrochés ». |
| A7 | mineure | Corrigée | Coût du centre : valeur comparée affichée en mode Valeur comparée (8 233 € pour septembre coupé), pas d'écart. |
| A8 | mineure | Corrigée | Coût de Remote « — » si celui de Madagascar l'est : page, Agents, rapport, CSV. |
| A9 | mineure | Corrigée | Agents de Dans le temps : une décimale fixe ; entier seulement en vue Jour. |
| A10 | mineure | Corrigée | Mois et dates : « Ses alertes » ouvre les 4 semaines qui finissent avec la période (`period=weeks&end=…`). |
| A11 | mineure | Corrigée | Par la coupe à 45 min : plus d'appel en cours dans une période coupée. |

### Trouvé pendant les corrections
- **Largeurs** : avec des largeurs égales au contenu absentes, 14 en-têtes débordaient (Déroulé avec toutes les colonnes : jusqu'à −45 px). Largeur par colonne choisie sur l'en-tête coupé ou la valeur du pire cas ; Déroulé (10 colonnes) tient en 1 104 px, Productivité en 1 092 px, Dans le temps en 1 176 px pour une carte de 1 176 px à 1440 (aucun défilement à 1440 : `scrollWidth − clientWidth` = 0 sur les cinq tableaux, jour, semaine, mois, septembre). À 1280 (carte de 1 032 px), Productivité, Déroulé et Dans le temps défilent dans leur carte (fondu à droite), comme avant.
- **Ligne de base « sombre »** : `ui:check` signalait 3,0 px sur « Total des centres » seulement dans sa passe sombre. Cause trouvée : la passe recharge la page défilée (Inertia rend la position) ; le repère inséré avant un libellé `div.lbl` crée une ligne vide qui grandit la rangée de 3 px, le navigateur recale le défilement (ancrage) entre deux mesures. Reproduit aussi sur le Dashboard (19 px sur « Octobre 2026 »). Correction dans la page : libellé en `inline-block` dans les tableaux `.nwl` (même rendu, rangées toujours de 54 px) ; demande au coordinateur pour le script.

### Demandes au coordinateur
- **`config/ui.php`** : ajouter `'Centres'` à `redesigned` (pas `CentresReport`, feuille A4 toujours en clair). Sans cela, la page reste en clair pour un pilote en sombre, et `ui:check` / `ui:shots` ne voient pas le sombre (relu ici en forçant `html.dark`).
- **Menu (`AppLayout.vue`)** : Statistiques › Centres après Qualité, lien `/callcenters`, élément actif sur `/callcenters*`.
- **C5, couleur des écarts** : faire trancher par le propriétaire, pour toutes les pages ensemble (Dashboard : hausse toujours verte ; Service, Alertes agents, Centres : aucune couleur ; proposition de conventions.md : selon le sens de la qualité). Centres s'alignera.
- **theme.css** : `.ui-sec .ui-h2 { white-space: nowrap; flex-shrink: 0; }` (un titre de bloc ne se coupe jamais, O4) ; sous 900 px, `.ui-sec-tools > :last-child` à droite quand c'est un bouton (N13, fait localement par Centres).
- **ModelTable** (C10, rappel) : tri ; rangées de titre de groupe dans une liste triée (O2).
- **scripts/ui-tables.js** : mesurer la ligne de base sans ancrage de défilement (repère en `position: absolute`, ou `overflow-anchor: none` sur `html` pendant l'audit, ou page remise en haut avant la passe sombre).
- **voxnode118** : V5 (prepose9TEST, N10), V10 (rupture du 13/10 à Lamia, A4), V11 (retard du reverse dans la copie, nouveau).

### Contrôles
- **`ui:check`, dernier passage, après toutes les corrections : zéro ✗ sur les 13 adresses** : `/callcenters` (décembre, vide), `?period=day&date=2026-10-19&now=2026-10-19T17:24`, `?period=month&month=2026-10&now=…`, `?period=day&date=2026-10-14`, `…-10-17` (samedi), `…-10-18` (dimanche), `?period=week&week=2026-W42`, `?period=month&month=2026-09`, `?period=range&from=2026-07-01&to=2026-10-15` (semaine par semaine, contrôlé pour la première fois) ; rapports `internal/complete/split_remote=0`, `internal/indices/split_remote=1`, `lamia/indices`, `maroc/no-amounts`. Passages intermédiaires : 201 puis 10 ✗ (largeurs), 3 ✗ (ligne de base en sombre, corrigée), 1 ✗ (rapport Maroc sans montants : groupe « Par heure avec l'agent » réduit à une colonne, 7 combinaisons de retraits ; la colonne prend le nom du groupe, sans bandeau).
- **Captures** : `scratchpad/centres/r2` (ui:shots, 1440 / 1280 / 390, fenêtres, états) ; `scratchpad/centres/r2-sombre-force` (sombre forcé, 1440 et 390, chargement, valeur comparée). Échecs de capture restants, attendus : Rapport et Exporter ne s'ouvrent pas sur décembre (vide) ni pendant les 13 s de chargement des dates longues (boutons inactifs sans chiffres, D15) ; quelques états perdus par des rechargements de Vite (autres chantiers), repris au passage suivant.
- **Relu en pleine résolution** (mesures) : D4 (vue Jour, Agents sans Jours ni « par jour ») ; D7 (Rentabilité à y = 180 chargé et en chargement, rangées 54 px) ; D8 (180 px ×3) ; D14 (390 : titre Rentabilité à y = 221 au lieu de 265, pas à pas et boutons au bord droit 376) ; O4 (titre de Dans le temps 22 px de haut à 1440 et 1280, une ligne) ; A7 (8 233 € sous 7 968 € en Valeur comparée) ; A8 (Remote « — » quand le coût manque) ; D12 (« Lamia · lundi 19 octobre, jusqu'à 16:39 », rangée « Journée ») ; sombre forcé : fond, rangée Total, Sans centre, zéros gris, pastille « en cours » lisibles.

## Page réelle, tour 2 (01/12)

**Qui** : trois relecteurs neufs sur les captures r2 : **designer** (D1-D12), **designer neuf** (N1-N10), **utilisateur** (O1-O5). voxnode118 non contacté (consigne).

**Bilan** : 27 remarques, 1 bloquante (D1), 9 importantes, 17 mineures. Corrigées : 24. Rejetée : 1 (N6). Renvoyée au coordinateur : 1 (D1, fichier interdit) ; en partie : D6/N4 (règle du kit).

### Designer

| # | Gravité | Décision | Raison et changement |
|---|---|---|---|
| D1 | bloquante | **Renvoyée au coordinateur** (fichier interdit) | `config/ui.php` reste hors de ce chantier (consigne de ce tour : « ne modifie pas config/ui.php »). Ligne exacte dans les demandes. En attendant, sombre relu en forçant `html.dark` (script du bloc-notes), cette fois avec les fenêtres (Rapport, Exporter, agent), le chargement et l'erreur : mesures plus bas. |
| D2 | importante | Corrigée | `class="ui-check"` sur les trois cases (Centres et « Montants inclus » du Rapport, menu Colonnes) ; `label.ui-opt` garde la zone de clic. Plus de case native ni d'`accent-color` dans la page. |
| D3 | importante | Corrigée | `.fresh` local supprimé → `.ui-fresh` du thème (seule la règle « masqué sous 900 px » reste, classe de placement `hd-fresh`). Le texte n'existe que si l'heure est connue (jamais « jusqu'à — ») ; échec d'une actualisation alors que les chiffres restent : `.ui-fresh.err` (rouge). |
| D4 | mineure | Corrigée | Nombre dans une phrase : `nt()` remplace l'espace fine de `toLocaleString` (U+202F, invisible en chiffres proportionnels) par une espace insécable (U+00A0) : « 1 055 appels ». Dans les tableaux, rien ne change. |
| D5 | mineure | Corrigée | Cause trouvée par N1 : `mkCells` de Dans le temps ne passait pas `cls`. « Avec l'agent » en gras sur toutes les rangées (jour, heure, semaine). |
| D6 | mineure | Corrigée | Cause : la règle « 0 contre 0 → — » de `ModelTable` (`dOf`) s'appliquait aussi à la valeur comparée. Coût du centre (montant du contrat, sans écart) : sa valeur comparée est affichée telle quelle, « 0 € » compris (`cellOf`, kind `value`). La règle générale du kit (valeur comparée nulle en mode Valeur comparée) est demandée au coordinateur. |
| D7 | mineure | Corrigée (infobulle) | « pt » veut dire « point de pourcentage » partout dans la page (parts) : l'écrire sous un score ferait lire des pourcentages. L'infobulle des en-têtes Score (Déroulé, Agents, fenêtre) dit « sur 4,4 ; écart en points de score ». |
| D8 | mineure | Corrigée | (1) « Avec Madagascar » / « À part » (Rapport, Exporter). (2) Rapport : Centres, Agents et la case des montants n'apparaissent qu'une fois le destinataire choisi ; ces rangées sont placées en dernier (Pour, Période, Contenu, Remote, puis Centres, Agents), la fenêtre grandit par le bas sans que rien ne bouge au-dessus. Plus aucun contrôle inactif à l'ouverture. Agents n'est pas pré-réglé : le choix reste explicite (un rapport envoyé à un centre ne doit pas partir avec un détail par défaut). |
| D9 | mineure | Corrigée | Semaine d'un seul jour sur la période : la rangée Semaine (qui répétait le jour chiffre pour chiffre) n'est plus écrite ; la rangée du jour garde son lien et sa pastille « en cours ». Essai d'abord inverse (garder la semaine avec la pastille) : la pastille passait sous la sous-ligne, rangée de 72 px (ui:check), d'où ce choix. |
| D10 | mineure | Corrigée | Téléphone : Productivité met ses groupes (Par agent et par jour, Par heure avec l'agent) avant les colonnes simples, comme O10 pour Rentabilité : le nom du groupe est visible au départ, plus de bandeau vide. |
| D11 | mineure | Corrigée | Squelette (`components/centres/SkeletonTable.vue`) : vrais en-têtes, groupes et largeurs (ceux du bloc), libellés des rangées connus (Total des centres, Madagascar, dont Remote, Lamia, Maroc, Sans centre), une barre de 48 px par case, à droite comme les chiffres ; rangées de 54 px. Dans le temps : libellés inconnus avant les chiffres, barre courte à gauche. |
| D12 | mineure | Corrigée | Téléphone : Agent à 132 px (comme la colonne figée des centres) et Jours après les chiffres : Appels, la colonne triée, est entière sans défiler. |

### Designer neuf

| # | Gravité | Décision | Raison et changement |
|---|---|---|---|
| N1 | importante | Corrigée | Comme D5 (correction proposée appliquée). |
| N2 | importante | Corrigée | Agent à 180 px (comme Centre), colonnes de chiffres à leur largeur propre ; quand la carte est plus large (vue Jour), le reste va à une colonne vide à droite (première idée du relecteur). Essai d'abord du prorata des blocs du dessus : 5 colonnes de chiffres d'environ 200 px, pire. Sans rangée (chargement, recherche sans résultat), pas de colonne vide (ui:check la signalait). Mesuré (r3c, 1440, Jour) : Appels finit 166 px après le bord d'Agent, Score audio s'arrête à 262 px CSS du bord droit de la carte, rangées de 54 px. |
| N3 | importante | Corrigée | « Aucun appel sur cette période. Mois précédent » et « Aucun appel rattaché à un centre sur cette période. Jour précédent » : `button.ui-more` sans chevron dans la phrase (Jour / Semaine / Mois précédent, Période précédente pour Dates). |
| N4 | mineure | Corrigée | Comme D6. |
| N5 | mineure | Corrigée | Vérifié dans `CallcenterController::data` : en période en cours, la période comparée et la suite J-7 sont coupées à la même minute (`sameMoment`, `$sTo = at − 7 j`). L'heure en cours est donc comparée à la même heure de J-7 jusqu'à la même minute ; infobulle « 16 h – 16:39, comparé à J-7 jusqu'à 16:39 ». Même chose dans la fenêtre d'un agent. |
| N6 | mineure | **Rejetée** | Essayé : Heure à 180 px en reprenant 3 px par colonne → 14 ✗ de ui:check (« +248,6 % », « 108 759 € » coupés). Les 12 colonnes de chiffres demandent 1 032 px, la carte en a 1 176 : 180 px ne tiennent pas sans faire défiler à 1440, ce qui serait pire qu'un filet décalé. Passer les autres blocs à 144 px couperait « Total des centres » et « 16 jours travaillés ». Dans le temps a une autre forme (trois groupes de centre) : son filet est celui de son premier groupe. |
| N7 | mineure | Corrigée | Une règle pour tous : 0 contre 0 → « — » gris sous la valeur (règle des zéros du kit), page, Agents, fenêtre ; écart affiché dès que la base est positive (« dont client en pause 0:00 » sous 0:30 garde son −100,0 % : la pause a disparu, c'est un fait). |
| N8 | mineure | Corrigée | Plus de case inactive (D8) : le libellé gris ne se pose plus. FormRow est bien celui du kit (libellé 140 px) ; à relire sur r3. |
| N9 | mineure | Corrigée | Bascule d'Agents avec `.n` (Tous 48, Madagascar 28, Lamia 19, Maroc 1 le 19/10). Sous-ligne « Madagascar · Remote » (Remote est compté dans Madagascar et comparé à son agent moyen). |
| N10 | mineure | Corrigée | Appels en attente comptés sur les seuls centres, avec leur base ; rien si le Total des centres est à 0 (jour fermé). |

### Utilisateur

| # | Gravité | Décision | Raison et changement |
|---|---|---|---|
| O1 | importante | Corrigée | Serveur : `amt_wait` séparé en `ca_wait` et `rev_wait`. Sous-titre : « reverse en attente de calcul pour N appels sur M » (CA nommé seulement s'il manque ; les deux : « CA en attente de calcul pour X appels, reverse pour Y, sur M »), centres seulement (N10). Règle sans seuil : sur une rangée dont des appels attendent leur reverse, pas d'écart ni de valeur comparée sous Reverse, Bénéfice, Après coût du centre, Après coût par appel et En % du CA ; s'ils attendent leur CA, de même sous le CA et tout ce qui en dépend (CA par appel, CA par jour, CA par heure…). La valeur brute reste ; l'infobulle dit « Montant incomplet, sans comparaison : reverse en attente de calcul pour N appels ». Pas appliqué à la comparaison avec l'agent moyen (même période, même retard des deux côtés). Glossaire et plan § 4.4 mis à jour. |
| O2 | importante | Corrigée | Fenêtres au téléphone (≤ 600 px) : Période (Rapport, Exporter) et Agents (Rapport) passent en `SelectField` du kit (options inactives grisées) ; plus aucune option coupée ni cachée. Pour, Contenu, Remote tiennent (à relire sur r3). |
| O3 | mineure | Corrigée | Comme D4. |
| O4 | mineure | Corrigée | Comme N9 ; « Remote » seul au téléphone et quand le filtre Madagascar est choisi. |
| O5 | mineure | Corrigée | Téléphone : Dans le temps n'a plus de rangée de groupe (le sélecteur au-dessus nomme le centre). |

### Demandes au coordinateur
- **`config/ui.php`** (D1, toujours bloquant pour l'étape 5) : ajouter `'Centres'` à `redesigned` (ligne : `'Calls', 'CallDetails', …, 'Suppliers', 'Centres',`). Pas `CentresReport` (feuille A4 toujours en clair).
- **Menu (`AppLayout.vue`)** : Statistiques › Centres après Qualité, `/callcenters`, actif sur `/callcenters*` (rappel).
- **ModelTable, règle « 0 contre 0 »** (D6, N4) : `dOf` remplace par « — » une seconde ligne nulle même quand c'est une **valeur comparée** (mode Valeur comparée) : « 0 » comparé à « 0 » doit rester « 0 ». Proposition : `t.cmp = 'prev'` (ou une case `raw: true`) qui désactive la règle. Centres le contourne pour la seule colonne Coût du centre.
- **ModelTable, pastille `now`** (rappel) : sur la ligne du libellé, pas après la sous-ligne (elle grandit la rangée de 54 à 72 px, D9).
- **theme.css** : `.ui-opt:has(input:disabled) { color: var(--tx-4); cursor: default; }` (libellé d'une case inactive, N8) ; Centres n'en a plus besoin, mais le rôle le demande.
- Rappels du tour 1 : C5 (couleur des écarts), `white-space: nowrap` des titres de bloc, tri dans ModelTable (C10), script `ui-tables.js` (ancrage du défilement), questions V5, V10, V11 à voxnode118.

### Contrôles
- **`ui:check`, après la dernière modification : zéro ✗** sur `/callcenters?period=day&date=2026-10-19&now=…`, `?period=day&date=2026-10-14`, `?period=month&month=2026-10&now=…`, `?period=week&week=2026-W42` (check8) ; les 4 rapports et `?period=range&from=2026-07-01&to=2026-10-15`, `…-10-18` sans ✗ avant la colonne vide d'Agents (check5 / rerun) ; `/callcenters` (check9), `…-10-17`, `…-10-18`, septembre et dates longues (check10) repassés après : zéro ✗ sur les 13 adresses. Passages intermédiaires : 14 ✗ (Heure à 180 px, N6 rejetée), 9 ✗ dont une rangée de 72 px (pastille de D9 sous la sous-ligne), 9 ✗ (colonne vide d'Agents sans rangée). Plusieurs passages ont aussi perdu des états par des rechargements de Vite causés par les autres chantiers (`__uiSetState is not a function`, « navigation interrupted », une fois Vite arrêté : page 500 « Unable to locate file in Vite manifest ») : chaque état concerné est repassé sans ✗ dans un passage suivant.
- **Captures** : `scratchpad/centres/r3` (ui:shots, 6 adresses, 1440 / 1280 / 390, clair et « sombre » qui reste en clair tant que D1 n'est pas fait) ; `r3b` et `r3c` (jour du 19 et mois en cours, repris après les rechargements et après la colonne vide d'Agents : 0 échec) ; `r3-sombre-force` (sombre forcé, 1440 et 390 : page, fenêtre agent, Rapport, Rapport complet, Exporter, chargement, erreur, valeur comparée). Échecs restants attendus : Rapport et Exporter ne s'ouvrent pas sur décembre (vide, boutons inactifs, D15).
- **Relu en pleine résolution** : D2 (cases `.ui-check` 15 px à bord, cochée violette, en clair et en sombre forcé : plus de carré gris) ; D3 (erreur : plus de « Chiffres jusqu'à » ; chargement : pas d'heure, boutons en place) ; D4/O3 (« 41 029 », « 2 275 » avec espace visible dans les sous-titres) ; D5/N1 (Avec l'agent en gras sur les 9 rangées d'heure) ; D6/N4 (Remote : « 0 € » sous « 0 € » en Valeur comparée) ; D8 (Rapport à l'ouverture sans Centres ni Agents ; « Avec Madagascar / À part ») ; D9 (Lun 19 « en cours » seul au-dessus de Semaine 42) ; D10 (390 : « Par agent et par jour » au-dessus d'Appels dès le départ) ; D11 (squelette : en-têtes réels, libellés des 6 rangées, barres à droite, rangées 54 px) ; D12 (390 : Appels entier, Jours en dernier) ; N3 (« Aucun appel sur cette période. Mois précédent », « … Jour précédent ») ; N5 (16 h : 94 appels −35,6 %) ; N9/O4 (« Tous 48 · Madagascar 28 · Lamia 19 · Maroc 1 » ; dedi005 « Madagascar · Remote ») ; N10 (jour fermé : pas de phrase d'attente) ; O1 (« reverse en attente de calcul pour 487 appels sur 2 275 » le 19/10 : 487 + 161 Sans centre = 648 du tour 1 ; mois : 786 sur 41 029 ; Reverse, Bénéfice, Après coût et En % sans seconde ligne sur ces rangées) ; O2 (390 : Période et Agents en liste, aucune option coupée) ; O5 (390 : plus de rangée de groupe dans Dans le temps).

## Page réelle, tour 3 (01/12)

**Qui** : trois relecteurs neufs sur les captures r3 / r3c : **designer** (D1-D11), **designer neuf** (N1-N8), **utilisateur** (O1-O7). voxnode118 non contacté (consigne) ; ses réponses V1-V9 du plan ont servi (V3 pour O1).

**Bilan** : 26 remarques, 3 bloquantes (D1, D2, O1), 13 importantes, 10 mineures. Corrigées : 21. Rejetée : 1 (O7). Renvoyées au coordinateur (fichiers interdits à ce chantier) : 3 (D2, O2, O3 : `config/ui.php` et menu, même demande). O4 : traitée par la méthode (captures r4 prises en un seul passage après le dernier changement, aucune page d'erreur, voir Contrôles).

### Designer

| # | Gravité | Décision | Raison et changement |
|---|---|---|---|
| D1 | bloquante | Corrigée | Cause confirmée : un slot vide (`<template #c-fill />`) rend le contenu de repli de ListTable, le « — » du kit. Essai d'une cellule vide explicite : ui:check signale alors « colonne vide sans en-tête » (T17), ce que le « — » lui cachait. Colonne supprimée. En vue Jour, la carte prend la largeur du tableau (`width: fit-content`, tableau en largeur auto), comme la grille de Service ; pas `.ui-card.fit`, qui pose 32 px de retrait à gauche des cellules (9 combinaisons de retraits, ✗). Plus de bande vide dans la carte. La demande d'un contrôle « colonne sans en-tête qui contient du texte » va au coordinateur (scripts/ui-* interdits). |
| D2 | bloquante | **Renvoyée au coordinateur** (fichier interdit) | `config/ui.php` et `AppLayout.vue` restent hors de ce chantier (consigne de ce tour, répétée). Lignes exactes dans les demandes. Le sombre reste relu en sombre forcé ; à refaire avec ui:shots dès l'ajout. |
| D3 | importante | Corrigée | Bascule Écart / Valeur comparée dans `.ui-head`, juste après le pas à pas, comme Service ; `margin-bottom: -28px` local supprimé. « Chiffres jusqu'à » retiré de l'en-tête sur ordinateur aussi (l'heure est dans chaque sous-titre de bloc et de fenêtre) ; son explication (calcul à 45 min) passe dans l'infobulle du sous-titre de Rentabilité. Une rangée de moins avant Rentabilité. |
| D4 | importante | Corrigée | Lien « Par marque, dans le Dashboard › » et « Présence, dans Service › » sans retour à la ligne (`white-space: nowrap`, demandé au thème pour `a.ui-more`). « reverse en attente de calcul pour N appels sur M » sorti du sous-titre vers la phrase sous le tableau (`block1.note`) ; « qualité audio sans comparaison » sorti du sous-titre de Déroulé vers la phrase sous le tableau (« Qualité audio non mesurée sur la période comparée : pas d'écart. »). |
| D5 | importante | Corrigée | Une seule base par fenêtre : la période comparée de la page. Vue Jour : Journée et chaque heure vs J-7 (sous-titre « journée et chaque heure vs mercredi 7 octobre[, jusqu'à 16:39] ») ; Semaine, Mois, Dates : Total vs la période comparée de la page, chaque jour vs J-7 (chaque semaine vs S-1 au-delà de 62 jours), comme « Dans le temps ». Le serveur rend les sommes de l'agent sur la période comparée (`prev`, coupée au même moment que la page). La comparaison à l'agent moyen reste dans le tableau Agents. La rangée Journée apporte donc l'écart à J-7, qui n'est nulle part ailleurs. |
| D6 | importante | Corrigée | Jour fermé : la phrase « Aucun appel rattaché à un centre sur cette période. Jour précédent » passe en tête, sous l'en-tête et avant Rentabilité. Rentabilité reste (seul bloc qui a des faits ce jour-là : coût du centre payé sans appel, Sans centre). Après coût : écart en euros (N5). |
| D7 | mineure | Corrigée | Dans le temps : un centre sans appel sur une rangée a des zéros (« 0 », « 0 € », « 0,0 » gris, écart si la base en a), « — » seulement pour une mesure absente (Avec l'agent). Agents passe à 88 px pour « −100,0 % » (CA à 94, Avec l'agent à 82, 1re colonne à 132 : somme inchangée, 1 176 px). |
| D8 | mineure | Corrigée | « Part » de Qualité audio → « En % des / mesurés » (forme de « En % / du CA »), 88 px. |
| D9 | mineure | Corrigée | Rapport et Exporter : une seule largeur de contenu, 624 px (celle du Rapport), au plus la largeur de l'écran. |
| D10 | mineure | Corrigée | Conversation écrite comme les heures (« 2 h 03 ») : Productivité (« Conversation » sous « Par agent et par jour »), Agents (« Conversation / par jour »), fenêtre d'un agent, rapport. Le zéro « 0 h 00 » est déjà dans le NIL du kit. |
| D11 | mineure | Corrigée | Sous-ligne de « dont Remote » = les agents de Remote actifs sur la période (« dedi005 » le 14/10, avec Agents 1) ; la liste de la configuration en infobulle du libellé. |

### Designer neuf

| # | Gravité | Décision | Raison et changement |
|---|---|---|---|
| N1 | importante | Corrigée | Titre et sous-titre de la fenêtre tirés de la période de la page (vue Jour : « heure par heure », « journée et chaque heure… »), plus de la réponse du serveur ni d'un réglage que l'état de chargement ne posait pas : mêmes mots en chargement, en erreur et une fois chargée. Les états prennent le premier agent de la liste. |
| N2 | importante | Corrigée | « Appels par heure avec l'agent » retiré (page et rapport) : 3 600 s / « Avec l'agent » de Déroulé, le même fait. « CA par heure avec l'agent » reste, en colonne simple à côté d'« Heures avec l'agent » (une colonne seule en fin de groupes donnait une 7e combinaison de retraits, ✗). |
| N3 | importante | Corrigée | Fenêtre heure par heure : toutes les heures entre la première et la dernière heure d'activité du centre ce jour-là ; une heure sans appel de l'agent a ses zéros gris (« 0 », « 0 € »), « — » pour les mesures absentes, rangée grisée comme un jour sans appel (13 h de prepose952 le 14/10). Même règle des zéros que « Dans le temps » (D7). Base J-7 absente : comptée comme zéro (0 contre 0 → « — » gris ; montant contre 0 → écart en euros, N5 du tour 1). |
| N4 | mineure | Corrigée | Rapport : la rangée Remote n'apparaît que si Madagascar est dans le rapport (Pour Madagascar, ou Interne avec Madagascar coché), placée après Centres (rangées qui dépendent du destinataire en dernier, D8 du tour 2). |
| N5 | mineure | Corrigée | `cellOf` : montant dont la valeur et la base n'ont pas le même signe → écart en euros avec son signe (« −15 530 € » sous « −755 € » dans l'état jour fermé), comme une base négative ou nulle. Glossaire mis à jour. |
| N6 | mineure | Corrigée | Téléphone : Déroulé sans rangée de groupe (le groupe Qualité audio est hors de l'écran au départ) ; « Score » devient « Score / audio ». En-tête de 48 px, comme Rentabilité. |
| N7 | mineure | Corrigée | Comme D5 : la fenêtre dit « vs mercredi 7 octobre » (même texte que la page, `vsLabel`) ; « J-7 » reste dans l'infobulle d'une heure et dans « chaque jour vs J-7 » des vues Semaine et Mois, comme « Dans le temps ». |
| N8 | mineure | Corrigée | Fenêtre en chargement : `SkeletonTable` avec les vrais en-têtes et les largeurs fixes de la fenêtre (les mêmes une fois chargée), rangée « Journée » (ou « Total ») puis 10 rangées de 54 px ; pied en place. La règle `.dlg-b :deep(.ui-sk)` de DetailDialog (320 px de haut) étirait les barres : SkeletonTable la surclasse (`.ui-table.sk .ui-sk`) ; demande au coordinateur de la limiter à l'enfant direct. |

### Utilisateur

| # | Gravité | Décision | Raison et changement |
|---|---|---|---|
| O1 | bloquante | Corrigée | Argument nouveau retenu (V3 : reverse écrit jusqu'à 10 jours après l'appel ; et en prod, le jour en cours aurait toujours quelques appels de 45 à 50 min en attente, donc jamais d'écart). voxnode118 ne peut pas être contacté (consigne) : V11 reste au coordinateur. Option 2 du relecteur appliquée : l'écart reste sous les montants touchés, marqué « ≈ » (« ≈ −22,2 % »), infobulle « montant incomplet, reverse en attente de calcul pour N appels » ; phrase sous le tableau « Reverse en attente de calcul pour 786 appels sur 41 029 : leurs écarts sont marqués « ≈ ». ». Valeur comparée affichée telle quelle. Rien n'est estimé. Plan § 4.4 et glossaire mis à jour. |
| O2 | importante | **Renvoyée au coordinateur** | Comme D2 (`AppLayout.vue` interdit à ce chantier). |
| O3 | importante | **Renvoyée au coordinateur** | Comme D2 (`config/ui.php`). |
| O4 | importante | Corrigée (méthode) | Captures r4 prises en un seul passage `ui:shots`, après la dernière modification de code ; chaque capture « full » relue pour écarter une page d'erreur (voir Contrôles). |
| O5 | importante | Corrigée (expliquée) | Recoupé en SQL : 62 appels, 15,31 € de CA, 0 € de reverse le 18/10 = la page. « 79 » de la note du prototype était faux (aucune borne ne le donne), corrigé. Reverse nul : 50 appels sans agent de moins de 10 s (V9 : pas de reverse sous 10 s) et 12 appels du numéro court 118500 (source 9, sans tarif de reverse, V7). Plan § 4.4. |
| O6 | mineure | Corrigée | Rangées d'heure (fenêtre d'un agent, et « Dans le temps » en vue Jour) : « CA par heure avec l'agent » en « — », infobulle « Par heure : seulement sur la journée » ; la rangée Journée le garde. |
| O7 | mineure | **Rejetée** | Convention du Dashboard (conventions.md, l. 72) : un écart nul s'écrit sans signe (« 0,0 % ») ; « 0 € » et « 0,00 » suivent la même règle et le mode Écart est dit par la bascule. « ±0 € » serait une écriture qu'aucune autre page n'a ; « — » veut dire « pas d'écart calculable » (0 contre 0). À changer pour toutes les pages ensemble si le propriétaire le veut. |

### Demandes au coordinateur
- **`config/ui.php`** (D2, O3, bloquant pour l'étape 5) : ajouter `'Centres'` à `redesigned` (pas `CentresReport`, feuille A4 toujours en clair).
- **Menu (`AppLayout.vue`)** (D2, O2) : Statistiques › Centres après Qualité, lien `/callcenters`, actif sur `/callcenters*`.
- **theme.css** : `a.ui-more { white-space: nowrap; }` comme `button.ui-more` (D4 ; Centres le pose localement par `.ui-more.nw`).
- **DetailDialog** : `.dlg-b :deep(.ui-sk)` (320 px) limité au bloc d'attente seul (`.dlg-b > .ui-sk`) ; il étire tout `.ui-sk` d'un squelette de tableau dans une fenêtre (N8).
- **`.ui-card.fit`** : son retrait de 32 px à gauche des cellules (tableau sans groupe) ajoute deux combinaisons de retraits que ui:check refuse ; une carte ajustée à un tableau à largeurs fixes devrait garder les retraits du thème (D1 ; Centres pose `width: fit-content` localement).
- **scripts/ui-tables.js** : signaler une colonne sans en-tête qui contient du texte (« — » compris) ; le cas D1 lui a échappé.
- **voxnode118** : V11 (délai réel d'écriture du reverse en prod, O1), et rappels V5, V10.
- Rappels des tours 1 et 2 : C5 (couleur des écarts), `white-space: nowrap` des titres de bloc, tri dans ModelTable (C10), pastille `now` sur la ligne du libellé, règle « 0 contre 0 » en valeur comparée, ancrage du défilement dans `ui-tables.js`.
