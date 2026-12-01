# Numéros : plan de la page

Méthode : CLAUDE.md, « Refonte d'une page : méthode OBLIGATOIRE ».
État (01/12, nuit) :
- **Étape 0 (table rase)** : pas faite. La consigne de cette nuit interdit de toucher au code ; les anciennes pages servent seulement d'inventaire (section 3). La suppression se fera au début de l'étape 4.
- **Étape 1** : faite sur le code et la base locale. Questions envoyées à voxnode118 (section 8). Ses réponses arriveront dans la session principale, pas encore reçues.
- **Étape 2** : plan écrit (section 6). **Revue du plan pas faite** : ni voxnode118 ni agents neufs à ce jour. Le plan n'est donc pas arrêté.

- **Mise à jour (01/12, fin de nuit)** : revue du plan faite par deux agents neufs (utilisateur, designer), décisions dans revues.md et §10 ; étapes 0, 3 et 4 faites (anciennes pages supprimées, page développée) ; étape 5 (revue de la page réelle) à faire.

Base locale : copie arrêtée au **19/10/2026 19:29**. Tous les chiffres ci-dessous viennent de requêtes en lecture seule (`php artisan tinker`) sur cette copie. « Aujourd'hui » y vaut 0 partout (aucune ligne après le 19/10), ce qui explique les zéros des anciens compteurs.

---

## 1. Qui, quand, pour quelle décision

- **Qui** : le propriétaire et la personne qui gère le catalogue (compte partagé). Ce n'est pas la page des superviseurs de centre.
- **Quand** :
  - **plusieurs fois par jour, en passant** : la pastille rouge du menu signale un routage à corriger ; on vient voir lequel et on le relance ;
  - **sur un cas précis** : un appel tombe mal, un client dit avoir appelé un numéro, un appel rejeté dans Service. On cherche le numéro : à qui est-il affiché, où est-il routé, ce qui lui est arrivé ;
  - **à chaque achat ou rendu de numéros** (quelques fois par mois) : import d'une liste, choix de la company, du provider, d'une source dédiée ; suppression d'un lot ;
  - **de temps en temps (contrôle)** : audit RSVA, pour retirer les numéros hors service ou au mauvais tarif ;
  - **quand on règle les sources** : combien de numéros libres par company et provider, combien tournent vraiment.
- **Décisions prises grâce à la page** :
  1. relancer le routage d'un numéro, ou prévenir le provider ;
  2. retirer un numéro (hors service, mauvais tarif, rendu au provider), annuler un retrait, en restaurer un ;
  3. réserver des numéros à une source (source dédiée) ;
  4. acheter des numéros pour un couple company-provider dont le parc tourne trop (décision du propriétaire, sur chiffres bruts : la page ne dit pas « trop ») ;
  5. ajouter des numéros.

## 2. Questions, dans l'ordre

1. **Y a-t-il un numéro mal routé en ce moment ? Lequel, pourquoi ?** (la pastille du menu y mène)
2. **Ce numéro-là : où en est-il, et que lui est-il arrivé ?** (recherche, puis sa fiche : affiché à qui jusqu'à quand, plateforme, derniers routages, dernières assignations, ses appels)
3. **Comment se répartit le parc, et combien tourne vraiment ?** (par couple company-provider : numéros, affichés maintenant, libres, réservés, appels et assignations des 30 derniers jours, numéros sans appel)
4. **Agir sur un lot** : ajouter, router, source dédiée, supprimer, restaurer.
5. **Qu'est-il arrivé au routage et aux assignations un jour donné ?** (journaux)
6. **Nos numéros sont-ils toujours officiellement en service, au bon tarif ?** (audit RSVA)

---

## 3. Inventaire complet (anciennes pages, rien ne se perd)

### 3.1 `/phonenumbers` → `Phonenumbers.vue` (957 lignes)

**Compteurs** (`GET /data/phonenumbers/stats`) — valeurs sur la copie :

| Ancien libellé | Calcul (code) | Valeur | Constat |
|---|---|---|---|
| Total | `Phonenumber::count()` (la suppression douce exclut les supprimés) | 526 | **identique à « Actifs »** : le libellé ment |
| Actifs | `whereNull(deleted_at)` | 526 | |
| Supprimés | `deleted_at` non nul | 639 | |
| Assignés | `assigned_at` non nul | 13 | = numéros affichés en ce moment (`assigned_at` est remis à nul à l'expiration réelle) |
| Non assignés | `assigned_at` nul | 513 | |
| Erreurs routing | `routing_error` non nul | 0 | **autre règle que la ligne rouge et la pastille du menu** (voir 5.1) |

**Filtres** (`Phonenumber::scopeFilter`) : recherche (normalisée en +33 : « 0891 24 », « 08.91.24 », « +33 8 91 »), company, provider, source dédiée (ou « sans »), source actuelle (ou « non assigné »), supprimés seulement (`only_deleted`) ; `include_deleted` existe côté serveur sans être proposé ; assignation (assignés / non assignés) ; plateforme (Notre serveur, Voxnode, Libres, En cours de bascule, Inconnu / jamais routé) ; routing (avec / sans erreur, sur `routing_error` seul). Tri : id, numéro, company, provider, assigned_at, created_at, total_assignments, total_duration. Pagination 50 à 1 000.

**Colonnes** :
- case de sélection ; ID ;
- Numéro (format +33), bouton d'appel au softphone (si `softphone.enabled` et non supprimé) ; états dessous : « Supprimé », « Sera supprimé » (+ Annuler, Supprimer maintenant), « Pas encore ajouté sur le SIP » (`sip_registered` = 0) ;
- Company, Provider (pastille de couleur), Source dédiée (`only_source_id`), Source actuelle (`source_id`, ou « Non assigné ») ;
- Assignation : Assigné / Libre ; minutes restantes avant fin d'affichage (`display_expires_at`) et avant fin réelle (`real_expires_at`), rafraîchies chaque seconde ; infobulle avec les heures ;
- Plateforme (`platformState()` : endpoint actuel → Notre serveur `54.36.250.193`, Voxnode `13.36.113.246`, Libre `scr.sip.twilio.com`, Inconnu, autre) et « En cours de bascule → X » quand la cible (`target`) diffère ;
- Routing : Erreur / OK selon la règle à 4 cas (5.1) + endpoint brut ;
- Statistiques : `total_assignments` assignations, `total_calls` appels, `total_duration` (hh:mm:ss) ;
- ligne en rouge si routage à corriger.

**Actions** :
- en tête : « Audit RSVA » (lien), « Ajouter des numéros » (→ `/phonenumbers/create`) ;
- barre de sélection (page courante seulement) : Router (`manual-route` → job `DashboardRoutePhoneNumber` → `POST api.118.ae/api/phonenumber/{id}/force-route`), Modifier la source dédiée (fenêtre, ou « Aucune ») → `bulk-update-source`, Supprimer → `bulk-delete` (assigné : marqué `will_be_deleted`, part à la fin de son affichage ; libre : supprimé tout de suite), Restaurer (quand « supprimés seulement ») → `bulk-restore` ;
- sur une ligne : Annuler la suppression (`cancel-deletion`), Supprimer maintenant (`force-delete`, avertissement « des appels seront perdus ») ;
- confirmations par `confirm()` et retours par `alert()`.

**Routes serveur sans écran** : `bulk-assign` (assigner à une source à la main), `bulk-update` (changer company, provider, sources d'un lot). Jamais appelées par l'interface. `store` (création unitaire) non plus.

### 3.2 `/phonenumbers/create` et `/{id}/edit` → `PhonenumberForm.vue` (370 lignes)
- Création : zone de texte, un numéro par ligne, compteur de lignes ; Company (obligatoire), Provider (filtré par `providers_companies`), Source dédiée (filtrée par `sources_providers_companies`) → `bulk-import` : format `+33[1-9]` + 8 chiffres seulement, doublons du lot et de la base ignorés, réponse « N importés, M ignorés », routage lancé pour chaque numéro créé.
- Édition : `PUT /phonenumbers/{id}`, bouton « Router manuellement ».

### 3.3 `/phonenumbers/audit-rsva` → `RsvaAudit.vue` (623 lignes), `RsvaAuditController`
- Mêmes filtres que la page Numéros (sauf plateforme), aperçu « N numéros seront vérifiés · environ X min ».
- Lancer / Relancer / Arrêter ; 4 requêtes en parallèle, départs espacés de 520 ms (limite de l'API Numero08 : 120 / min), pause de 30 s sur un 429 ; avertissement avant de quitter la page ; rien n'est stocké.
- Progression : « Audit en cours · N / M · environ X min restantes », « Audit terminé le … », « Audit arrêté ».
- Alerte : nombre de numéros **assignés** hors service ou au mauvais tarif.
- Compteurs par groupe (cliquables, vont au groupe) : Hors service (`withdrawn`, `closed`, `undeclared`), Mauvais tarif (en service, tarif ≠ `D080`, 0,80 €/min), Inconnus (`not_in_registry` ou aucun état en vigueur), Erreurs (API injoignable, jeton, HTTP), En service (replié par défaut).
- Recherche dans les résultats (numéro, company, provider, opérateur, titulaire, service) ; case « Uniquement les numéros assignés ».
- Colonnes : Numéro, Company, Provider, Chez nous (assigné), Statut officiel, Tarif (libellé abrégé, code en infobulle), Opérateur, Titulaire / service, Depuis, lien vers la fiche Numero08, actions Supprimer / Sera supprimé + Annuler / Supprimer maintenant / Supprimé.

### 3.4 `/routing-logs` → `RoutingLogs.vue` (431 lignes), `RoutingLogController`
- Compteurs « Total », « Erreurs », « Succès » : **tous sur aujourd'hui** (« Total » ment).
- Filtres : recherche (job, endpoint, message, numéro), date de début, date de fin, statut, source, company, provider. Tri : id, durée, date. Pagination 50 à 1 000.
- Colonnes : ID, Status (badge), Job ID, Attempt, Numéro, Source, Company, Provider, Endpoint, Durée (ms), Date, « Détails ».
- Fenêtre de détail (`GET /routing-logs/{id}`, route web qui renvoie du JSON) : statut, job, numéro, source, company, provider, endpoint, durée, tentative, date, raison (`reason`), message, `request_data` et `response_data` en JSON brut.
- Pastille rouge du menu « Routage » : nombre d'erreurs des dernières 24 h (`has-errors`, relu toutes les 10 s).

### 3.5 `/assignment-history` → `AssignmentHistory.vue` (201 lignes), `AssignmentHistoryController`
- Compteurs : Total (depuis toujours), Aujourd'hui, Cette semaine (sur `start_at`).
- Filtres : numéro, date de début, date de fin, source, company, provider. Tri : id, début, fin.
- Colonnes : ID, Numéro, Source, Company, Provider, Début, Fin, Endpoint.
- **Pas de pagination à l'écran** : seules les 50 premières lignes sont visibles, le total est affiché.

### 3.6 Données qui existent et qu'aucune page ne montre
- `last_assigned_at`, `last_routed_at`, `routing_error_at`, `created_at` du numéro, `target` (plateforme voulue), `custom_routing_data`, `telon_routing_id`.
- `routing_logs.reason` (seulement dans la fenêtre de détail), `message` (idem).
- Appels par numéro : `calls.phonenumber_id` (rempli pour 70 % des appels, voir 5.3).
- Sources : `display_duration_minutes` (20) et `real_duration_minutes` (70) qui fixent les heures d'expiration.

### 3.7 Liens entrants et sortants
- Entrants : menu (Numéros avec point rouge, Routage avec compteur rouge, Assignations). Aucune autre page ne lie un numéro.
- Sortants : aucun. Ni vers les appels d'un numéro, ni vers la source.
- Pages qui comptent les numéros : Sources (assignables par couple), Companies, Providers ; Rejetés (Service) lit `phonenumbers`.

---

## 4. Volumes réels (copie au 19/10)

| Donnée | Valeur |
|---|---|
| Numéros actifs / supprimés | 526 / 639 |
| Affichés au même moment | 13 (5 sources : Mehdi, Mehdi 2, Franck, Interne) |
| Préfixes (tous, supprimés compris) | 0891 : 809 · 0893 : 221 · 0899 : 100 · 0890 : 34 · 0898 : 1 |
| Couples company-provider actifs | 9 (de 10 à 139 numéros) ; aucun numéro à source dédiée |
| Plateforme actuelle | ligne libre (twilio) 513, Voxnode 13 ; Notre serveur 0 ; 1 numéro avec cible Notre serveur |
| Assignations | ~270 / jour, ~155 numéros distincts / jour, durée 70 min (20 min d'affichage + 50) ; 63 479 depuis le 05/03 |
| Routages | ~700 / jour (attribution, expiration, réactivation à parts proches) ; 307 215 depuis le 08/03 |
| Échecs de routage | 38 % au total, mais concentrés : mars 80 %, juin 47 %, septembre 17 %, octobre 18 % ; 1 seul du 10 au 19/10 |
| Messages d'échec | « Unknown error » 51 811, délai dépassé à 10 s 48 900, « Phonenumber does not exist » 13 930, connexion impossible à api-routage.tel-on.fr ~1 950, injoignable 986, « Partner does not exist » 115 |
| Routages sur des numéros supprimés (30 j) | 12 511 routages de numéros **supprimés depuis** ; **0 routage après la suppression** (`routing_logs.created_at > phonenumbers.deleted_at`, toute la table : revue analyste A6). Constat d'origine faux, corrigé le 02/12 |
| Appels par numéro actif (30 j) | médiane 43, 3e quartile 85, max 516 ; **154 numéros sans aucun appel**, 140 jamais assignés en 30 j |
| `total_calls`, `total_duration` | **0 partout** (jamais remplis) |
| `total_assignments` | 4 à 327, moyenne 50 (rempli) |
| `will_be_deleted` | 7 numéros, tous déjà supprimés (résidu sans effet) |
| `sip_registered` | 1 partout |

Chiffres suspects, expliqués ou envoyés à voxnode118 avant tout affichage : `total_calls` à 0 (5.3), 30 % d'appels sans numéro (5.3), endpoint d'assignation constant (5.4), numéro 321 dont l'expiration réelle est 16 jours après l'affichage (5.5).

---

## 5. Définitions et frictions

### 5.1 « Routage à corriger » : trois règles différentes aujourd'hui
- **Compteur « Erreurs routing »** et filtre « Avec erreur » : `routing_error` non nul (0 sur la copie).
- **Ligne rouge** (calcul dans le navigateur, page courante seulement) et **point rouge du menu** (`has-invalid-routing`, serveur) : un numéro est à corriger si
  1. `routing_error` est rempli ; ou
  2. il n'a jamais été assigné et ne pointe pas sur la ligne libre ; ou
  3. il est affiché (expiration réelle à venir) et pointe sur la ligne libre ; ou
  4. son expiration réelle est passée depuis plus de 2 min et il ne pointe pas sur la ligne libre.
- **Décision** : une seule règle, celle du menu (2 à 4 + l'erreur), calculée **une fois, côté serveur**, renvoyée par numéro (`routing_issue` = le cas) et utilisée partout : bloc « À corriger », filtre, colonne, pastille du menu. Le délai de 2 min n'est pas inventé : c'est la marge du code actuel, gardée telle quelle et soumise à voxnode118 (question 7). Raison : le même mot ne peut pas compter 0 ici et 3 là.
- Libellés métier des cas (dans la colonne, sans adresse IP) : « Libre mais pas sur la ligne libre », « Affiché mais sur la ligne libre », « Expiré, pas revenu sur la ligne libre », « Erreur du provider : {message} ». Ce sont les faits du code, pas des statuts inventés.

### 5.2 Mots
- « Assigné » / « Libre » → **« Affiché à {source} »** / **« Libre »** : c'est ce que vit le numéro (montré à une source). Les journaux gardent « Assignations » (mot du menu actuel, compris de tous).
- « Source actuelle » → « Affiché à » ; « Source dédiée » gardé (mot du formulaire, déjà connu).
- « Endpoint » / IP → **plateforme** (Notre serveur, Voxnode, Ligne libre) ; l'adresse brute reste en infobulle et dans la fiche. « Ligne libre » = `scr.sip.twilio.com`, l'adresse des numéros non affichés (à confirmer par voxnode118, question 7).
- Statuts de routage : « success » / « error » → « Réussi » / « Échec ». Motifs (`reason`) en français, après les définitions de voxnode118 (question 4) : Attribution, Expiration, Réactivation, Prolongation, Réattribution, Manuel, Rattrapage.
- Numéros affichés au format national groupé « 08 93 04 07 20 » (c'est ainsi qu'on les lit et qu'on les tape) ; la recherche accepte les deux formes (déjà le cas côté serveur).
- Plus de « Routing », « Job ID », « Attempt », « Request Data » en anglais.

### 5.3 Appels par numéro : la colonne actuelle est fausse
- « N appels · hh:mm:ss » lit `total_calls` / `total_duration`, à **0 pour tous les numéros** : la page affiche « 0 appels » à des numéros qui en reçoivent 500 par mois.
- **Décision** : retirer ces deux champs de l'affichage, compter les appels sur `calls` (sans les tests) sur les 30 derniers jours : appels, durée totale, dernier appel. Clé : `calls.phonenumber_id`. **Remplacé par la décision du propriétaire du 01/12 (§ Décisions du propriétaire)** : appels et durée par numéro lus sur `total_calls` / `total_duration`.
- **Réserve** : 25 537 appels sur 83 901 (30 %) n'ont pas de `phonenumber_id`, dont des appels vers des numéros du parc (ex. 08 93 04 07 20 : 379 appels sans lien en 30 j, source Mehdi). Le 118 500 (707) est normal. Tant que voxnode118 n'a pas répondu (question 2), la colonne n'est pas affichée comme juste : soit on rapproche aussi par `called`, soit on comble `phonenumber_id`. Aucun chiffre d'appels par numéro avant cette réponse.

### 5.4 Assignations
- `endpoint` vaut 13.36.113.246 (Voxnode) sur les 63 479 lignes, même pour un numéro qui vise Notre serveur : colonne sans information. Gardée dans la fiche du journal, pas en colonne, en attendant la question 5.
- Les numéros supprimés s'affichent « - » dans le journal (relation chargée sans les supprimés) : à corriger (`withTrashed`), sinon on perd le numéro de 12 511 lignes.

### 5.5 Autres frictions relevées
- L'**édition d'un numéro est cassée** : le formulaire envoie `phonenumbers`, le contrôleur exige `phonenumber` → refus à chaque enregistrement. Et aucun lien n'y mène depuis la liste (l'icône est importée mais jamais posée). Changer la company ou le provider d'un numéro est donc impossible dans l'interface.
- L'import n'accepte que `+33…` : une liste collée en 08 91… est entièrement « ignorée », sans dire laquelle ni pourquoi.
- Les compteurs mentent (« Total » = Actifs ; « Total » du routage = aujourd'hui ; trois règles d'erreur).
- La sélection en masse se limite à la page affichée ; elle est vidée à chaque rechargement.
- Le journal d'assignations n'a pas de pagination.
- La fenêtre d'un routage montre `request_data` en clair, **jeton d'API du provider compris** (`token` envoyé à Tel-On). Décision : jeton masqué (« •••• ») dans l'affichage ; le reste du JSON est gardé.
- ~~Le jeton de l'API Numero08 est écrit dans le contrôleur (voir Demandes au coordinateur).~~ — **hors refonte (décision du propriétaire)**
- Quitter l'audit RSVA l'arrête : en vue de la même page, changer de vue ne doit plus l'arrêter.
- Trois menus pour un seul objet ; deux pastilles rouges (Numéros, Routage) qui ne disent pas la même chose.
- `will_be_deleted` reste à 1 sur des numéros déjà supprimés : sans effet visible, ignoré.

---

## 6. Plan de la page neuve

### 6.0 Cadre
- Adresse : `/phonenumbers`, titre « Numéros » (h1 et onglet).
- En-tête (`.ui-head`, conventions §1) : `h1` « Numéros », puis une bascule `.ui-seg` des **vues** : **Parc · Assignations · Routage · Audit RSVA** ; à droite (`.ui-head-aside`) : bouton `.ui-btn` « Ajouter des numéros ».
  - La vue vit dans l'adresse (`?vue=assignations`), comme les filtres (`useFilters`, conventions §1).
  - Les vues Assignations et Routage ont, collé à la bascule, le choix de période : `.ui-seg` Jour / Semaine / Mois + `DayStepper` / `WeekStepper` / `MonthStepper` (kit). Le Parc n'a pas de période (c'est un état), son bloc 3 dit « 30 derniers jours » dans le sous-titre.
- Filtres : `FilterPills` sur leur propre ligne sous l'en-tête (conventions §1), `:duration="false"`. Un même filtre garde sa valeur d'une vue à l'autre quand il existe dans les deux (Source, Company, Provider, numéro cherché).
- Recherche de numéro : champ `.find` en tête du tableau principal de chaque vue (architecture : « Recherche en tête quand la page est une liste »). Un numéro complet trouvé seul ouvre directement sa fiche.
- Pas de cartes à gros chiffres : les comptes vont dans les sous-titres et la ligne Total (architecture, règles communes).

### 6.1 Vue Parc

**Bloc 1 — « À corriger »** (question 1)
- Affiché **seulement s'il y a au moins un numéro** concerné ; sinon rien (la page commence au bloc 2). Raison : c'est l'alerte qui amène ici depuis le menu ; un bloc vide permanent serait du bruit.
- Titre `.ui-sec` « À corriger », sous-titre « 3 numéros · routage vérifié il y a 12 s ». Outil à droite : bouton « Router les 3 ».
- Tableau (`ModelTable`) : Numéro, Cas (libellé 5.1, en rouge `.d.down` : rouge = dégradation, une seule signification), Plateforme (où il est), Affiché à (source, jusqu'à quelle heure), Depuis (heure du dernier routage, `last_routed_at`), action « Router ».
- Relu toutes les 30 s pendant que la page est ouverte (comme la pastille du menu), sans file d'attente ni cache.
- Pas de comparaison : c'est un état instantané (comme Live, conventions §3).

**Bloc 2 — « Répartition »** (question 3)
- Titre « Répartition », sous-titre « 526 numéros · appels et assignations des 30 derniers jours ».
- Tableau, une ligne par couple **Company · Provider** (libellé `.l` : `.lbl` company, `.sub` provider), ligne **Total en tête** (`.r-total`, conventions §2, comme le Dashboard D:361) :
  - groupe **Parc** : Numéros · Affichés maintenant · Libres · Réservés (source dédiée) · À corriger (0 en gris) ;
  - groupe **30 derniers jours** (`.gs`) : Assignations · Numéros sans appel (part en `.d` gris : « 29 % du parc », convention de part sous la valeur, D:233-237) · Appels (**après réponse de voxnode118**, 5.3).
- Clic sur une ligne (`.r-link`) : filtre le tableau Numéros sur ce couple (pas de fenêtre, la liste est juste dessous). Raison : la question suivante est « lesquels ».
- Tri des colonnes (`th.sortable`), par défaut Numéros décroissant.
- Pas d'écart affiché à la première version : la comparaison sur 30 j précédents n'a de sens que pour Appels et Assignations ; proposée en revue, écart avec la règle du Dashboard (±10 %, gris si pas de sens de qualité, conventions « Décisions ajoutées »).
- Pourquoi un tableau et pas une mosaïque : 9 couples, des valeurs à comparer de colonne à colonne ; un visuel n'y répondrait pas mieux.

**Bloc 3 — « Numéros »** (questions 2 et 4)
- Titre « Numéros », sous-titre « 526 numéros » (le total filtré ; « 12 numéros sur 526 » quand un filtre est actif). Outils : `.find` (recherche), bouton « Colonnes » avec compteur (D:339-346).
- Filtres (`FilterPills`, au-dessus du bloc 2 pour s'appliquer aux deux) : Company, Provider, Source dédiée (+ « Sans »), Affiché à (+ « Non affiché »), Plateforme (Notre serveur, Voxnode, Ligne libre, En cours de bascule, Inconnue), Routage (À corriger / Correct), État (**Actifs** par défaut, Supprimés, Tous).
- Colonnes (ordre logique, facultatives en italique) :
  1. case de sélection ;
  2. **Numéro** (« 08 93 04 07 20 », colonne figée), bouton d'appel softphone au survol ; `.d` : « Sera supprimé » (rouge) / « Supprimé » (gris) / « Pas encore sur le SIP » ;
  3. Company, Provider (pastille de couleur + nom, comme ailleurs) ;
  4. Source dédiée (« — » si aucune) ;
  5. **Affiché à** : source, `.d` « jusqu'à 19:34 · appels jusqu'à 20:24 » ; « Libre » en gris sinon. Les heures remplacent le compte à rebours à la seconde (lisible d'un coup d'œil, ne bouge pas sous les yeux) ; le temps restant en infobulle ;
  6. **Plateforme** : Notre serveur / Voxnode / Ligne libre / Inconnue ; `.d` « bascule vers Notre serveur » ; adresse en infobulle ;
  7. **Routage** : « — » si correct, le cas en rouge sinon ;
  8. Assignations 30 j ; *Assignations depuis la création* (`total_assignments`) ;
  9. ~~Appels 30 j, *Durée tot. 30 j*, Dernier appel~~ → colonne facultative « Appels · durée » (`total_calls`, `total_duration`, décision du propriétaire du 01/12) ;
  10. *Ajouté le* (`created_at`) ; *Dernier routage* (`last_routed_at`).
- Tri : Numéro, Ajouté le, Assignations, Appels, Dernier appel. Pagination serveur, total visible (architecture), 50 / 100 / 250 / 500 / 1 000 par page gardés.
- Ligne cliquable (`.r-link`) → **fiche du numéro** (6.5).
- **Sélection et barre d'actions** (collée en bas tant qu'une case est cochée) : « N numéros sélectionnés · Tout désélectionner », puis Router, Source dédiée…, Supprimer ; Restaurer quand l'état filtré est « Supprimés » ; Vérifier au RSVA (lance la vue Audit sur la sélection). Case d'en-tête : la page ; lien « Sélectionner les 312 numéros du filtre » quand la page est entièrement cochée (le serveur reçoit le filtre, pas 312 identifiants). Raison : un lot rendu au provider se sélectionne par filtre, pas page à page.
- Confirmations dans une petite fenêtre du kit (pas `confirm()`), qui dit l'effet réel : « 5 numéros libres seront supprimés tout de suite. 2 numéros affichés seront supprimés à la fin de leur affichage (20:24 au plus tard). » Résultat dans une ligne de message sous l'en-tête, pas `alert()`.
- États : premier chargement en squelettes `ui-sk` (10 lignes) ; rechargement en `.ui-dim` ; vide « Aucun numéro avec ces filtres. » ; erreur « Impossible de charger les numéros. Erreur : … » (conventions §1-2).

### 6.2 Vue Assignations (question 5)
- Période : Jour (par défaut aujourd'hui) / Semaine / Mois. Filtres : Source, Company, Provider ; recherche de numéro.
- Titre « Assignations », sous-titre « 268 assignations · 161 numéros · J-7 : 256 » (jour) ; « S-1 » (semaine) ; « vs octobre, à jour égal » (mois). Remplace les cartes Aujourd'hui / Cette semaine ; « Total depuis toujours » n'est pas gardé en carte : il s'obtient en vue Mois de mois en mois, et n'aide à aucune décision (décision écrite, à valider en revue).
- Tableau : Début (« 19:14 », date si semaine ou mois : « Lun 12 · 19:14 »), Numéro, Affiché à (source), Company, Provider, Fin d'affichage, Fin réelle (si les deux sont stockées ; aujourd'hui seul `end_at` : à vérifier), Durée (« 1 h 10 »), « en cours » (`.ui-now`) si non terminée. Endpoint : dans l'infobulle de la ligne (5.4).
- Pagination serveur, total visible. Clic sur un numéro → sa fiche.

### 6.3 Vue Routage (question 5)
- Période comme ci-dessus. Filtres : Résultat (Réussi / Échec), Motif, Source, Company, Provider ; recherche (numéro, message, job).
- Titre « Routage », sous-titre « 667 routages · 0 échec · J-7 : 721 · 1 échec ». Remplace les cartes du jour (qui s'appelaient « Total »).
- Tableau : Heure, Numéro, Motif, Vers (plateforme du `endpoint`), Résultat (« Échec » en rouge, « Réussi » en texte normal : seul le problème a une couleur), Message (tronqué à une ligne, complet en infobulle), Durée (« 0,21 s »), Tentative, Source, Company, Provider ; *Job* en colonne facultative.
- Ligne → fenêtre `DetailDialog` « 08 93 04 06 73, routage du 19 octobre à 19:29 » : faits (`dl.facts`) puis envoyé / reçu en JSON lisible (jeton masqué, 5.5). Lien « Fiche du numéro ›».
- Le lien « Échecs des dernières 24 h › » arrive ici, filtré (voir Demandes au coordinateur, pastille du menu).

### 6.4 Vue Audit RSVA (question 6)
- Reprend le moteur actuel (navigateur, ~2 numéros / s, pause sur limite, rien de stocké). L'audit continue quand on change de vue ; l'avertissement avant de quitter la page reste.
- Filtres : les mêmes `FilterPills` que le Parc (plus besoin d'un second jeu de filtres) ou la sélection venue du Parc. Ligne d'action : « 526 numéros à vérifier · environ 5 min » + « Lancer l'audit » / « Arrêter » ; pendant l'audit : « 212 / 526 vérifiés · environ 3 min » ; après : « Audit du 1er décembre à 10:42 · 526 vérifiés ».
- Résultats : **un seul tableau** groupé par résultat, groupes dans l'ordre Hors service · Mauvais tarif · Inconnus · Erreurs de vérification · En service (ce dernier replié), chaque en-tête de groupe avec son compte (`tr.grp`, conventions « Décisions ajoutées »). Sous-titre : « 4 hors service · 1 mauvais tarif · 2 affichés en ce moment ». Les compteurs en cartes colorées disparaissent.
- Outils : recherche, bascule « Affichés en ce moment / Tous ».
- Colonnes : case, Numéro, Company, Provider, Affiché à, Statut officiel, Tarif, Opérateur, Titulaire, Service (si différent), Depuis, lien « Numero08 ↗ ».
- Actions : sélection + barre commune (Supprimer, avec les mêmes règles), Annuler / Supprimer maintenant sur la ligne. Raison : retirer « les 4 hors service » doit se faire en un geste.

### 6.5 Fiche d'un numéro (fenêtre `DetailDialog`)
- Ouverte depuis : une ligne du Parc, de À corriger, des journaux, de l'audit ; l'adresse `?numero=…` (lien partageable, cible des redirections et des autres pages).
- Titre « 08 93 04 07 20 », sous-titre « SilissPay · TelOn · affiché à Mehdi jusqu'à 19:34 » ou « … · libre ».
- Faits (`dl.facts`, comme Live L:1075) : Plateforme (et cible), Routage (correct / cas), Dernier routage, Source dédiée, Ajouté le, Assignations (30 j · depuis la création), Appels (`total_calls` · `total_duration`, décision du propriétaire du 01/12), adresse de routage.
- Actions en tête : Appeler (softphone ; rappel : tester avec 08 91 24 49 93), Router, Modifier (Company, Provider, Source dédiée : remplace la page d'édition cassée), Vérifier au RSVA (statut officiel de ce numéro, `rsva-status` existe déjà), Supprimer / Annuler la suppression / Supprimer maintenant / Restaurer.
- Deux tableaux : « Dernières assignations » (10) et « Derniers routages » (10), chacun avec « Tout voir › » (→ vue filtrée sur le numéro).
- Lien sortant : « Ses appels › » → `/calls?called=+33…` (le filtre existe).

### 6.6 Ajouter des numéros (fenêtre)
- Zone de texte (un numéro par ligne, **0891… ou +33…, espaces et points acceptés**, normalisés comme la recherche), Company, Provider (filtré par couple), Source dédiée (filtrée).
- Avant d'envoyer : « 48 numéros · 2 lignes illisibles · 3 déjà dans le parc », avec les lignes concernées. Après : « 43 numéros ajoutés, routage lancé » et la liste filtrée sur ces numéros (« Ajouté le » aujourd'hui).

### 6.7 Parcours
- **Entrées** : menu Catalogue › Numéros (pastille, voir coordinateur) ; recherche globale du haut quand on tape un numéro du parc (proposition au coordinateur) ; Sources (« numéros assignables » → Parc filtré sur la source dédiée / le couple) ; Fournisseurs (nombre de numéros → Parc filtré sur company / provider) ; Service, bloc Rejetés (numéro appelé → fiche) ; fiche d'un appel (`/calls/{id}`, numéro appelé → fiche).
- **Sorties** : appels d'un numéro (`/calls?called=`), fiche Numero08, Sources (nom de la source → sa fiche).

### 6.8 Redirections (aucun favori cassé)
| Ancienne adresse | Nouvelle |
|---|---|
| `/routing-logs` | `/phonenumbers?vue=routage` |
| `/routing-logs/{id}` (JSON) | remplacé par `/data/routing-logs/{id}` ; l'ancienne redirige vers `?vue=routage&routage={id}` |
| `/assignment-history` | `/phonenumbers?vue=assignations` |
| `/phonenumbers/audit-rsva` | `/phonenumbers?vue=rsva` |
| `/phonenumbers/create` | `/phonenumbers?ajouter=1` |
| `/phonenumbers/{id}/edit` | `/phonenumbers?numero={id}` |
Les paramètres de filtre des anciennes adresses (source_id, company_id, provider_id, search, status) sont repris.

### 6.9 Ce qui est retiré, avec la raison
- Cartes Total / Actifs / Supprimés / Assignés / Non assignés / Erreurs routing : remplacées par la ligne Total de Répartition (numéros, affichés, libres, à corriger) et le filtre État (le nombre de supprimés s'y lit). Aucune donnée perdue.
- `total_calls`, `total_duration` : gardés et affichés comme avant la refonte (décision du propriétaire du 01/12 : le compteur est en réparation).
- Compte à rebours à la seconde : remplacé par l'heure de fin (le temps restant reste en infobulle).
- Colonne ID : l'identifiant reste dans l'adresse de la fiche ; inutile en colonne (personne ne le connaît).
- `bulk-assign`, `bulk-update` : jamais exposés ; `bulk-update` sert désormais à « Modifier » de la fiche ; `bulk-assign` reste sans écran (assigner à la main sans routage est risqué, et ce n'était pas possible avant).

---

## 7. Données à produire dans 118dash (étape 4)
- `routing_issue` par numéro (règle unique 5.1), filtre et compte côté serveur ; `has-invalid-routing` lit la même fonction.
- Répartition par couple (bloc 2), en une requête groupée.
- Assignations 30 j par numéro (sous-requête sur `assignment_history`, index `phonenumber_id, start_at` à vérifier).
- ~~Appels 30 j, durée, dernier appel par numéro (après question 2).~~ Sans objet : `total_calls` / `total_duration` (décision du propriétaire du 01/12).
- Journaux : période jour / semaine / mois et compte comparé (J-7, S-1, mois à jour égal) ; `withTrashed` sur le numéro.
- Actions par filtre (« les 312 du filtre ») pour router, supprimer, source dédiée, restaurer.
- Import : normalisation 0… → +33, réponse ligne par ligne (ajouté, déjà présent, illisible).
- Mise à jour unitaire via `bulk-update` (company, provider, source dédiée), routage relancé si la company ou le provider change (à confirmer par voxnode118).
- Masquage du jeton dans `request_data` à la lecture.
- Glossaire de l'assistant (`resources/assistant/glossaire.md`) : définition « routage à corriger » et « appels d'un numéro ».

## 8. Demandes à voxnode118
Envoyées le 01/12 (message « Questions définitions page Numéros »). Réponses attendues dans la session principale.
1. `phonenumbers.total_calls`, `total_duration`, `calls.counted_to_phonenumber` à 0 partout : abandonnés ? Le compte d'appels d'un numéro se fait-il sur `calls.phonenumber_id` ?
2. `calls.phonenumber_id` nul pour 30 % des appels du mois, dont des appels vers des numéros du parc : quand est-il rempli ? Rapprocher par `called`, ou le combler à l'écriture ?
3. Qui écrit `phonenumbers`, `routing_logs`, `assignment_history` (api.118.ae, `force-route`) ?
4. Sens exact de chaque `reason` ; un échec est-il réessayé automatiquement (`attempt`) ou faut-il agir ? « Unknown error » et « Phonenumber does not exist » : cause et action attendue.
5. `assignment_history.endpoint` constant (Voxnode) même pour une cible Notre serveur : fiable ? L'historique garde-t-il la fin d'affichage et la fin réelle, ou seulement `end_at` (laquelle) ?
6. Numéro 321 (+33893040675, cible Notre serveur) : expiration réelle le 04/11 pour un affichage fini le 19/10. Normal (prolongation) ?
7. Règle « routage à corriger » (5.1) et marge de 2 min : bonne définition ? `scr.sip.twilio.com` = ligne des numéros libres ? `routing_error` est-il encore rempli ?
8. `sip_registered` et `target` (nul = Voxnode ?) : qui les met à jour, quand ?
9. Les 08 99 (source Interne) sont-ils aussi attendus au tarif D080 par l'audit RSVA ?
10. Après un changement de company ou de provider d'un numéro, faut-il relancer le routage ?
11. (revue O5) L'API d'attribution enregistre-t-elle les demandes refusées faute de numéro libre, par source et par couple company-provider ? Si oui, où ? Sans cette donnée, la décision « acheter des numéros » n'a que le maximum affiché en même temps.
12. **Retirée le 02/12** (revue A6 : aucun routage après la suppression ; la question reposait sur un faux constat). Texte d'origine : (revue O8) Pourquoi des numéros supprimés sont-ils encore routés (12 511 routages en 30 j sur la copie du 19/10) : expiration en cours, `will_be_deleted`, job qui ignore la suppression douce ? Faut-il le corriger ?
13. (01/12) `calls.phonenumber_id` vaut nul pour **100 %** des appels de prod du 25 au 30/11 (copie p118, 23 287 appels) : n'est-il plus rempli ? Sans lui, aucun compte d'appels par numéro (colonne Appels, « sans appel ») n'est possible.
14. `routing_logs` n'a aucun index hors clé primaire (296 000 lignes) : un index (`created_at`) et (`phonenumber_id`, `created_at`) peut-il être ajouté (lecture des journaux par jour et par numéro) ?
15. (01/12) Appels par numéro : la règle du panel (glossaire §0, `calls.called = phonenumbers.phonenumber`) permet de les compter, mais la lecture des 30 derniers jours groupée par `called` prend 4,6 s (aucun index sur `called`). Un index (`called`, `called_at`) sur `calls` est-il possible ? Avec lui : colonnes « Appels 30 j », « Dernier appel », filtre et colonne « Sans appel 30 j » (revue O6).

16. (02/12) Règle « à corriger » : la règle N7 est appliquée. Un numéro **libre** (affichage fini) resté sur Voxnode ou notre serveur n'y est pas (ancien cas « Non affiché, mais pas sur la ligne libre », 13 numéros le 19/10 sur la copie, la fin réelle passée sans routage d'expiration réussi). Est-ce sans conséquence (appels perdus ? facturés ?) ou faut-il le signaler aussi ?
17. (02/12) `assignment_history` : 20 lignes sans `end_at` (05/03, 05/06, 20/06, 25/06, 07/10, 12/10, 19/10 ×13 sur la copie) alors qu'aucun de ces numéros n'est encore affiché. Assignations jamais fermées : à fermer à la fin réelle ? La page les montre « fin inconnue » et ne les compte plus comme affichées.
18. (02/12) Durée des assignations : 40-46 min d'avril à août, 63 min en septembre, 70 min en octobre (`end_at − start_at`, moyenne par mois). `sources.real_duration_minutes` est-il passé de 40 à 70 en septembre ? Aucun historique du réglage n'existe dans 118dash.
19. (rappel) Question 6 sans réponse : numéro 321, fin réelle le 04/11 pour un affichage fini le 19/10 (prolongation `window_extension` ?).
20. **Réactivations en rafale** (revue O5, tour 2) : pour 08 90 24 26 27, 1 attribution et 6 réactivations le 07/08 entre 17:30:04 et 17:30:05 UTC ; en octobre, 8 408 réactivations contre 5 064 attributions, et 1 388 couples (numéro, seconde) avec plus d'une réactivation. Doublon du job (même demande envoyée plusieurs fois) ou vrai renvoi ? Si doublon : faut-il les compter une fois dans « Routages » (Par provider) et les regrouper dans le journal ? En attendant : regroupées « ×N » dans la fiche seulement ; le journal et Par provider les comptent toutes.
21. **Messages des providers** (revue O3) : traduits « Unknown error » → « Réponse illisible du provider », « Phonenumber does not exist » → « Numéro inconnu chez le provider », « Partner does not exist » → « Partenaire inconnu chez le provider », « connect EHOSTUNREACH » → « Connexion impossible à … ». Libellés à valider ; « Partner does not exist » demande-t-il une action (configuration du provider) ?

22. **Appels en double** (revue O5, tour 3) : `calls` 1867575 et 1868359, vers 08 91 24 49 95 (Maj Digital · EvenMedia), même seconde (09/11 11:04:01), même agent dedi011, `is_test` = 0, après l'arrêt de la copie au 19/10. Doublon d'écriture (même appel enregistré deux fois) ou appel de test non marqué ? Si c'est un doublon, la règle de dédoublonnage (même appelant, même numéro appelé, même seconde) vaut-elle pour tous les comptes d'appels (Répartition « Appels 30 j », fiche, Dashboard) ? En attendant, « Appels 30 j » compte les lignes telles quelles.
23. **Appels par assignation** (revue O8, tour 3) : colonne facultative « Appels » du journal des assignations (appels reçus par `called` entre le début et la fin des appels de l'assignation, page affichée seulement). Dépend de l'index `calls.called` (question 15) : à faire dès qu'il existe.
24. **Suppression d'un numéro affiché** (finition 1, revue O3) : `bulk-delete` marque `will_be_deleted` ; qui supprime le numéro, et quand exactement : à la fin de l'affichage (`display_expires_at`) ou à la fin réelle (`real_expires_at`, fin de l'assignation) ? La page dit maintenant « supprimé à la fin de ses appels, 06:34 » (fin réelle), comme la liste et la fiche ; à corriger si c'est la fin d'affichage.
25. **Connexion impossible** (finition 1, revue O6) : « cURL error 7: Failed to connect to api-routage.tel-on.fr » (TelOn, 1 990 lignes) et « connect EHOSTUNREACH 146.190.179.247:443 » (EvenMedia, 986) sont-ils bien l'API du provider (et non notre serveur ou Voxnode) ? La page les montre « Connexion impossible au provider ».
26. **Plateforme relevée à l'attribution** (finition 2, revue D5) : `assignment_history.endpoint` vaut 13.36.113.246 (Voxnode) sur les 63 479 lignes de la copie, y compris les 1 341 assignations de numéros TelOn et les 90 de numéros à cible `selfhosted`, attendus sur notre serveur (54.36.250.193). Votre réponse N5 dit le champ fiable au début de l'attribution : ces 1 431 numéros commençaient-ils vraiment sur Voxnode (donc mal routés à chaque attribution), ou le champ est-il écrit avec l'adresse de Voxnode quelle que soit la cible ? La colonne Plateforme est retirée des tableaux d'assignations (valeur gardée en infobulle de la ligne) jusqu'à la réponse.

## 9. Demandes au coordinateur
1. **Menu** (`AppLayout.vue`) : une seule entrée « Numéros » (Catalogue) ; retirer « Routage » et « Assignations » du groupe Téléphonie. Une seule pastille : rouge avec le nombre de numéros **à corriger** (règle unique 5.1, `GET /data/phonenumbers/has-invalid-routing` qui renverra `count`). Les échecs de routage des 24 h ne sont plus une pastille de menu : un échec isolé déjà corrigé par une nouvelle tentative n'appelle aucune action ; s'il laisse le numéro mal routé, la règle 5.1 le signale. À valider avec voxnode118 (question 4) ; `useRoutingErrors.ts` deviendrait inutile.
2. **`config/ui.php`** : ajouter `Phonenumbers` (la page refaite) à `redesigned` à l'étape 4.
3. **Recherche du haut** (`AppLayout.vue`) : quand le texte tapé est un numéro du parc (08 9… / +33 8 9…), proposer « Numéro 08 93 04 07 20 › » vers sa fiche, en plus de la recherche d'appels.
4. **Kit** : un composant générique de barre de sélection (`kit/SelectionBar.vue` : « N sélectionnés », actions, désélectionner) et une petite fenêtre de confirmation (`kit/ConfirmDialog.vue`). Je peux les créer moi-même (nouveaux fichiers du kit, sans dépendance à la page) ; signalé pour que les autres chantiers (Blacklist, Marques) les réutilisent au lieu de `confirm()`.
5. ~~**Sécurité** : le jeton de l'API Numero08 est écrit dans `RsvaAuditController` ; le passer dans `config/services.php` + `.env` (je ne touche pas au `.env`). Le jeton Tel-On apparaît en clair dans `routing_logs.request_data` (masqué à l'affichage dans la refonte, mais stocké).~~ — **hors refonte (décision du propriétaire)**
6. **Pages liées** (autres chantiers) : Sources, Fournisseurs, Service (Rejetés) et Appels (fiche) lient vers `/phonenumbers?numero={id}` ou le Parc filtré (6.7).

## Note du coordinateur (nuit du 1er au 2/12)
- Ne contacte jamais voxnode118. Les questions de fonctionnement lui sont posées par le coordinateur, regroupées, et ses réponses seront reportées ici.
- Volumes et plausibilité (données récentes de prod) : lis la copie locale `p118` en lecture seule, en passant DB_DATABASE=p118 en variable d'environnement de la commande seulement (jamais dans .env). Elle contient des numéros d'appelants : n'en recopie aucun dans un fichier.


---

## 10. Plan arrêté après la revue du tour 1 (01/12 nuit)
Décisions détaillées remarque par remarque : revues.md, « Revue du plan ». Ce qui suit remplace les points du §6 qu'il touche.

### 10.1 Cadre
- En-tête : h1 « Numéros » ; dans Assignations et Routage, le choix de période collé au titre (`.ui-seg` Jour / Semaine / Mois + DayStepper / WeekStepper / MonthStepper) ; aside : « Ajouter des numéros » dans la vue Parc seulement.
- Rangée d'onglets sous l'en-tête (`.ui-seg` avec compteurs, comme Live) : Parc · Assignations · Routage · Audit RSVA. Compteurs : Parc « 3 à corriger » (rouge si > 0) ; Audit « 212 / 526 » pendant l'audit, « 4 à retirer » après.
- FilterPills sous les onglets, propres à chaque vue ; les filtres communs (Company, Provider, Source) gardent leur valeur d'une vue à l'autre. Recherche de numéro commune (`q`), « / » y met le curseur, Entrée ouvre la fiche si un seul numéro correspond.
- Heures affichées à l'heure de Paris (la base est en UTC).

### 10.2 « À corriger » : règle unique (serveur, `Phonenumber::issueQuery`, aussi pour la pastille du menu)
**Remplacée le 02/12 (revue de la page réelle, O1 / A2) par la règle N7 de voxnode118** : numéros non supprimés ; (1) erreur du provider ; (2) attribué (`assigned_at`), fin réelle à venir, `current_endpoint` ≠ plateforme attendue (notre serveur si `target = selfhosted` ou provider TelOn, sinon Voxnode), dernier routage il y a plus de 10 min. Cas affiché « Sur Voxnode au lieu de notre serveur » ; colonne « Mal routé depuis » = `last_routed_at`. Le cas 3 ci-dessous (non affiché mais pas sur la ligne libre) n'est plus signalé : absent de N7 (question 16). Sur la copie : 0 numéro (aucune fin réelle à venir). Texte d'origine :
1. **Erreur du provider** : `routing_error` rempli. Faux depuis : `routing_error_at`.
2. **Affiché, mais sur la ligne libre** : `assigned_at` rempli, fin réelle à venir (ou nulle), routé sur la ligne libre. Faux depuis : `assigned_at`.
3. **Non affiché, mais pas sur la ligne libre** : pas routé sur la ligne libre, et (fin réelle passée depuis plus de 2 min, ou jamais affiché : `assigned_at` et fin réelle nuls). Faux depuis : fin réelle + 2 min, sinon `last_routed_at`, sinon `created_at`.
Sur la copie au 30/11 (la copie s'arrête au 19/10) : 13 numéros, tous du cas 3 (affichages finis depuis 6 semaines, restés sur Voxnode).

### 10.3 Vue Parc
1. **À corriger** (toujours présent ; vide : « aucun numéro · vérifié il y a 12 s » sur la ligne de titre). Colonnes : Numéro, Cas, Faux depuis (« 2 h 14 », heure en infobulle), Company · Provider, Plateforme, Dernier routage (résultat · motif · heure, message d'échec en rouge, clic → fenêtre du routage), action « Router ». Outil : « Router les 13 ». Relu toutes les 60 s, toutes les 5 s pendant 2 min après une relance.
2. **Numéros** (`kit/ListTable`) : outils : recherche, « Colonnes ». Filtres : Company, Provider, Source dédiée (+ Aucune), Affiché à (+ Non affiché), Plateforme, Routage (À corriger / Correct), Activité 30 j (Sans assignation), État (Actifs par défaut, Supprimés, Tous). Colonnes par défaut : case, Numéro (icône d'appel grise ; `.d` : Sera supprimé · 20:24 + Annuler / Supprimer maintenant, Supprimé le …, Pas encore déclaré sur le serveur SIP), Company, Provider, Affiché à (source, `.d` « jusqu'à 19:34 · appels jusqu'à 20:24 » ; « — » sinon), Plateforme (`.d` : bascule vers …, ou le défaut de routage en rouge), Assignations 30 j, Dernier routage (heure ; `.d` Réussi / Échec). Facultatives : Source dédiée, Assignations depuis la création, Appels · durée (`total_calls`, `total_duration`, décision du propriétaire du 01/12), Ajouté le ; Supprimé le (affichée d'office si État ≠ Actifs). Pagination 50 / 100 / 250 / 500 / 1 000.
   Sélection : case d'en-tête = la page ; « Sélectionner les 312 du filtre » ; barre : Router, Modifier…, Supprimer, Restaurer (supprimés), Vérifier au RSVA.
3. **Répartition** (ignore les filtres) : ligne Total en tête ; une ligne par couple (`.lbl` company, `.sub` provider). Groupe Parc : Numéros, Affichés maintenant (`.d` part du couple), Avec source dédiée (si au moins un). Groupe 30 derniers jours : Assignations, Maximum affichés en même temps, Sans assignation (`.d` part ; cellule cliquable → filtre couple + activité). Clic sur la ligne : filtre Company + Provider et remonte à la liste.

### 10.4 Vue Assignations
- Période (jour par défaut) ; recherche d'un numéro = tout son historique (période ignorée, « toutes dates »).
- **Par source** (carte ajustée) : Total en tête (« Journée », « Semaine », « Novembre ») puis une ligne par source : Assignations (écart vs période comparée en `.d`, gris), Numéros distincts, Durée moy. Sous-titre : « vs lundi 24 novembre » / « vs semaine du 17 novembre » / « vs octobre, à jour égal ». Clic : filtre Source.
- **Assignations** (liste, ListTable) : Début, Numéro (Supprimé en `.d`), Affiché à, Company, Provider, Fin, Durée (« en cours » si non terminée). Outils : bascule « En cours seulement ». Tri : Début, Durée. Clic sur la ligne : fiche du numéro.

### 10.5 Vue Routage
- Période, recherche (numéro = tout son historique ; sinon message, job).
- **Par provider** (affiché s'il y a des routages) : Total puis une ligne par provider ; sous chaque provider ses messages d'échec en retrait. Colonnes : Routages (écart en `.d`), Échecs (`.d` part des routages de la ligne), Dernier échec. Clic : filtre Provider (+ message).
- **Routages** (ListTable) : Heure, Numéro (`.d` Supprimé), Motif, Plateforme, Résultat (Échec en rouge ; `.d` « 2e tentative »), Message (borné à 320 px, complet en infobulle), Durée, Source ; facultatives Company, Provider, Job. Filtres : Résultat, Motif, Source, Company, Provider, Numéro supprimé. Tri : Heure, Durée. Clic : fenêtre du routage (faits, puis données envoyées et reçues en JSON, jeton masqué ; lien « Fiche du numéro »).
- Motifs : assignment → Attribution, expiry → Expiration, reactivation → Réactivation, manual_force → Manuel, reconciliation → Rattrapage (en attente de la question 4).

### 10.6 Vue Audit RSVA
- Moteur inchangé (navigateur, 4 requêtes, 520 ms, pause 30 s sur 429), il continue quand on change de vue ; avertissement avant de quitter la page.
- Rangée d'action : « 526 numéros à vérifier · environ 5 min » + Lancer / Arrêter / Relancer ; pendant : « 212 / 526 vérifiés · environ 3 min » (« en pause 30 s, limite de l'API » le cas échéant) ; après : « Audit terminé à 10:42 · 526 vérifiés ».
- Une section par résultat (Hors service, Mauvais tarif, Inconnus, Erreurs de vérification), mêmes colonnes ; En service repliée derrière « Voir les 512 en service › ». Colonnes : case, Numéro, Company, Provider, Affiché à, Statut officiel, Tarif, Opérateur, Titulaire / service, Depuis, lien Numero08. Sélection → Supprimer (mêmes règles).

### 10.7 Fiche, fenêtres
- Fiche : titre « 08 93 04 07 20 », sous-titre « Company · Provider · affiché à Mehdi jusqu'à 19:34 » ; action principale (Router si à corriger, sinon Appeler), Modifier, Vérifier au RSVA, menu « … » (Supprimer / Annuler la suppression / Supprimer maintenant / Restaurer). Faits : Plateforme, Routage, Affiché à, Source dédiée, Assignations (30 j · depuis la création), Appels (« 12 appels · 0 h 41 », `total_calls` · `total_duration`, lien « voir ses appels »), Ajouté le, Supprimé le, Adresse de routage, Statut officiel (après vérification). Tableaux « Dernières assignations » et « Derniers routages » (10) avec « Tout voir › ».
- Modifier (fiche ou sélection) : Company, Provider (filtré par couple), Source dédiée (filtrée).
- Ajouter : zone de texte (08… ou +33…), Company, Provider, Source dédiée ; à droite « 48 numéros · 2 illisibles · 3 déjà dans le parc » et les lignes à revoir ; bouton « Ajouter 43 numéros » ; après : message « 43 numéros ajoutés, routage lancé ».
- Confirmation (`kit/ConfirmDialog`) pour Supprimer, Supprimer maintenant, Restaurer, Router un lot.

### 10.8 États
- Chargement : squelettes `ui-sk` au premier chargement, `.ui-dim` ensuite. Erreur : « Impossible de charger … » + Réessayer. Vides : « Aucun numéro avec ces filtres. », « Aucune assignation ce jour-là. », « Aucun routage ce jour-là. » (semaine / mois selon la période), « Aucun numéro à corriger » dans le titre du bloc 1.
- Audit : avant lancement (rangée d'action seule), en cours, en pause, arrêté, terminé, API injoignable (section Erreurs de vérification).
- Fiche : chargement, introuvable (« Ce numéro n'existe pas. »), supprimé (faits + Restaurer).
- Téléphone : onglets et filtres en défilement horizontal ; tableaux en défilement dans leur carte avec la colonne Numéro figée ; barre de sélection pleine largeur ; fenêtres en plein écran (DetailDialog).
- Captures attendues : Parc (À corriger présent), jour chargé (17/10 sur la copie), jour vide (aujourd'hui), mois, numéro cherché, audit avant lancement, fenêtres (fiche, routage, ajout, modifier).

## Réponses de voxnode118 (fonctionnement, vérifié dans le code et en prod ; reportées par le coordinateur)
- **N1.** phonenumbers.total_calls, total_duration et calls.counted_to_phonenumber sont **en panne depuis mars** : le calcul plante (MassAssignmentException), et ils valent 0 partout. ~~Ne pas les afficher. Compter les appels sur calls~~ → remplacé par la décision du propriétaire du 01/12 pour les appels par numéro (ci-dessous). La Répartition (par couple) garde Appels 30 j et Sans appel comptés sur calls (is_test = 0, rapprochés par called, N2).
- **N2.** calls.phonenumber_id n'est rempli que quand un agent décroche. **Rapprocher par calls.called = phonenumbers.phonenumber** (même format +33). 4 numéros existent en double (un supprimé, un vivant) : prendre le vivant.
- **N3. Qui écrit quoi.**
  - voxnode118 : attribution, prolongation, état après routage (current_endpoint, routing_error), libération, forçage, target.
  - 118dash : création, import, modifications, attribution en masse, suppression.
  - **Attention :** l'attribution en masse de 118dash pose source_id sans fin réelle, sans historique et sans routage. Ces numéros restent attribués pour toujours. Question pour le propriétaire ; l'action est gardée, et la confirmation le dit en clair.
  - routing_logs vient des jobs de routage et de libération, et du forçage (sans nouvel essai).
- **N4. Motifs** (pour les libellés et les infobulles du journal) :

  | Motif | Sens |
  |---|---|
  | assignment | numéro neuf attribué |
  | reassignment | visiteur qui retrouve son ancien numéro |
  | window_extension | affichage prolongé |
  | reactivation | numéro redonné mal routé |
  | expiry | fin réelle, renvoi vers la ligne libre |
  | manual_force | forçage depuis le panel |
  | reconciliation | contrôle quotidien de 20:40 |
  | failover, failback, manual_off, voxnode_off, rebalance, voxnode_down | changements de plateforme |

  attempt est le compteur d'essais du job, pas un numéro d'échec. Il y a 5 échecs au plus, puis le numéro est repris tout seul.
  - « Unknown error » : réponse du fournisseur illisible.
  - « Phonenumber does not exist » (EvenMedia) : demande une action (vérifier chez le fournisseur, ou supprimer le numéro).
- **N5.** assignment_history.endpoint est fiable au début de l'attribution (13.36.113.246 = Voxnode, 54.36.250.193 = notre serveur). Les changements en cours de route ne sont pas reportés. **end_at = fin réelle** ; la fin d'affichage n'est pas gardée.
- **N7. Routage à corriger.**
  - Règle = celle de ReconcilePhoneRouting : attribué, fin réelle future, et current_endpoint différent de la plateforme attendue. La plateforme attendue est 54.36.250.193 si target = selfhosted ou si le fournisseur est TelOn, sinon 13.36.113.246.
  - routing_error ne compte que pour les numéros non supprimés.
  - « Jamais assigné » = last_assigned_at nul ; assigned_at nul veut dire « libre maintenant ».
  - **Décision du coordinateur :** une marge de 10 min après le dernier routage, plus longue qu'un cycle de nouveaux essais (4 à 5 min), pour ne pas signaler un numéro encore en cours d'essai.
- **N8.** sip_registered = déclaré chez Voxwide. C'est obligatoire pour être attribuable, et c'est fait toutes les 5 min pour les numéros neufs. À l'écran : « Pas encore déclaré chez Voxwide ». target : nul ou voxnode = Voxnode, selfhosted = notre serveur.
- **N9.** Rien n'impose le tarif D080 aux 08 99 (les 96 numéros TelOn) : seul l'audit RSVA le suppose. Question pour le propriétaire ; l'audit garde sa règle et l'écrit.
- **N10.** Changer la company ou le provider ne relance rien. **Après un tel changement, la fiche propose « Router maintenant »** (forçage), avec le pourquoi en infobulle.

## Décisions du propriétaire (01/12)
- **Appels par numéro** : le compteur `CountCallsToPhoneNumbers` (voxnode118) est en cours de réparation : « laisser comme c'était ». La liste (colonne facultative « Appels · durée », triable) et la fiche (fait « Appels » : « 12 appels · 0 h 41 · voir ses appels ») lisent `phonenumbers.total_calls` et `total_duration`, comme l'ancienne page ; le comptage refait depuis `calls` est retiré de la fiche (plus d'« Appels 30 j » ni de « dernier appel »). Durée au format des durées cumulées du Dashboard (`lib/format.js` `hm`). La Répartition par couple (Appels 30 j, Sans appel) n'est pas un affichage par numéro : inchangée.
- **Sécurité, API** : hors refonte (décision du propriétaire) ; aucune API modifiée.
