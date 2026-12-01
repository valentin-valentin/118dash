# Inventaire global des pages de 118dash

Sources lues : `routes/web.php`, `app/Http/Controllers/*`, `resources/js/pages/*`, `resources/js/layouts/AppLayout.vue`, `config/ui.php`, `app/Models/*`, `app/Support/BrandName.php`, `config/services.php`.

Conventions du code (communes à presque toutes les pages) :
- Une route Inertia rend une page vide. La page charge ensuite ses données en JSON sur `/data/...`, avec `fetch` ou les composables `useApi` / `useFilters` / `useFilterOptions`.
- Les pages déjà refaites (`config/ui.php` → `redesigned`) sont `Dashboard`, `Quality`, `Live` et `Service`. Ce sont les seules à suivre le thème clair ou sombre. Toutes les autres restent dans l'ancien style (shadcn : `PageHeader`, `StatCard`, `FilterBar`, `DataTable`…).
- L'API voxnode118 est configurée par `services.telephony_api.url` (`TELEPHONY_API_URL`) et `services.telephony_api.token` (`TELEPHONY_API_TOKEN`). Le serveur SIP a sa propre API (`services.sip_api`), distincte.

## 0. Coque commune : `AppLayout.vue` (271 lignes)

**Menu** (`NAV`) :

| Groupe | Libellé | Lien | Pastille |
|---|---|---|---|
| — | Dashboard | /dashboard | — |
| — | Live | /live | — |
| — | Assistant | /assistant | — |
| Statistiques | Service | /service | — |
| Statistiques | Qualité | /quality | — |
| Appels | À vérifier | /calls-to-review | rouge : appels signalés aujourd'hui (`useReportedCalls` → `GET /data/calls-to-review/reported-today`) |
| Appels | Rejetés | /rejected-calls | — |
| Appels | Alertes agents | /agent-alerts | — |
| Appels | Blacklist | /blacklists | — |
| Catalogue | Marques | /brands | grise : nombre de marques demandées à traiter (`useBrandRequests` → `GET /data/brand-requests/count`, relu au plus toutes les 60 s) |
| Catalogue | Numéros | /phonenumbers | point rouge si un routage est à corriger (`GET /data/phonenumbers/has-invalid-routing`) |
| Catalogue | Sources | /sources | — |
| Catalogue | Soldes | /soldes | — |
| Catalogue | Companies | /companies | — |
| Catalogue | Providers | /providers | — |
| Téléphonie | Superviseur | /superviseur/settings | — |
| Téléphonie | Routage | /routing-logs | rouge : erreurs de routage des dernières 24 h (`GET /data/routing-logs/has-errors`) |
| Téléphonie | Assignations | /assignment-history | — |
| Téléphonie | Testeur softphone | /softphone-tester | — |
| Téléphonie | Testeur API | /api-tester | — |

**Barre du haut :**
- Recherche d'appel : un ID (1 à 9 chiffres, sans 0 initial) ouvre `/calls?call_id=…`, sinon `/calls?caller=…`.
- État du softphone (point connecté / en appel) et bouton Raccrocher.
- Sélecteur de thème (clair / sombre / automatique).
- Déconnexion.

Le composant `Softphone.vue` porte un lien vers `/softphone/history`.

**Pages atteignables mais absentes du menu :**
- `/calls` et `/calls/{id}` : via la recherche, Live, Service, À vérifier, Alertes agents.
- `/brands/transfer-check`, `/brands/requests`, `/brands/triage`, `/brands/requests/{key}`.
- `/phonenumbers/audit-rsva`.
- `/sip-server/settings` : via Live.
- `/softphone/history` : via le softphone.
- Pages de création et d'édition (`*/create`, `*/{id}/edit`).
- Pages sans aucun lien entrant trouvé : `/wait-loss`, `/callcenter-performance` et son `/report`.
- Pages publiques : `/superviseur`, `/partners/{sources}/{hash}`, `/api-documentation/{apiKey}`.

**Redirections :** `/` → /dashboard, `/dashboard-full` → /dashboard, `/sip-server` → /live, `/pilotage` et `/staffing` → /service.

**Composants partagés** (`resources/js/components`) :
- `PageHeader`, `StatCard`, `FilterBar`, `FilterSelect`, `DataTable`, `ColorBadge`, `ColorPicker`.
- `CallDetailPanel`, `CallPlayButtons`, `DegradedCallsDialog`, `BrandRequestsNotice`.
- `TrendChart`, `EvolutionChart`, `ReportPeriodPicker`, `SipSoundSequence`, `Softphone`.
- Kit des pages refaites : `kit/DetailDialog`, `FilterPills`, `MonthStepper`, `DayStepper`, `WeekStepper`, `Treemap`, `ModelTable`.
- Primitives UI : `ui/*`.

---

## 1. Pages du menu

### 1.1 Dashboard — `/dashboard` → `Dashboard.vue` (520 lignes, page refaite)
- **Route :** closure `Inertia::render('Dashboard')`. Les données viennent de `DashboardController` et `OverviewController`.
- **Contenu :** le mois jour par jour avec ses semaines, les marques (volume et rentabilité, en treemap), les affichages des numéros par source, la répartition par company.
  - Clic sur un jour : détail heure par heure.
  - Clic sur une source : détail jour par jour.
- **Endpoints :** `/data/daily-breakdown`, `/data/overview/displays-daily`, `/data/brand-distribution`, `/data/overview/sources`, `/data/company-breakdown`, `/data/dashboard/filter-options`, `/data/hourly-breakdown`, `/data/overview/sources/{id}/daily`.
- **Composants :** `kit/DetailDialog`, `FilterPills`, `MonthStepper`, `Treemap`.
- **Remarque :** Dashboard n'inclut plus `BrandRequestsNotice`, alors que le commentaire de ce composant dit « Dashboard, Marques ».

### 1.2 Live, Service, Qualité
Pages déjà refaites, non détaillées ici. Pour mémoire :
- **Live** (`/live` → `SipServerController@index`, 1 272 lignes) : `/data/live` (relais du Superviseur voxnode118), `/data/telephony*`, `/data/sip/status`, `/data/providers/selfhosted`. Liens vers `/sip-server/settings` et vers `/calls?call_id=`.
- **Service** (`/service` → `PilotageController@index`, 1 084 lignes) : `/data/pilotage` (API voxnode118). Lien « perdus » vers `/calls?…&outcome=lost`.
- **Qualité** (`/quality` → closure, 198 lignes) : `/data/audio-quality`, `/data/audio-quality/degraded`, avec `DegradedCallsDialog` qui ouvre `/calls/{id}`.

### 1.3 Assistant — `/assistant` → `Assistant.vue` (427 lignes)
- **Contrôleur :** `AssistantController` : `index`, `conversations`, `show`, `ask`, `run`. Le service est `App\Services\StatsAssistant`.
- **Rôle :** poser en langage naturel une question sur les statistiques.
  - Claude (modèle `services.claude.model`) interroge la base via une connexion MySQL en lecture seule (« assistant ») avec l'outil `run_sql`.
  - Le prompt système est le glossaire `resources/assistant/glossaire.md` plus le schéma visible.
  - Limites : 25 étapes, 200 lignes, 40 000 caractères de résultat, 600 s par requête.
- **Utilisateurs :** toute personne connectée au panel.
- **Affichage :**
  - colonne gauche : historique de toutes les conversations, avec recherche (table `assistant_conversations`) ;
  - zone centrale : titre de la conversation, questions, requêtes SQL avec leur résultat, réponses ;
  - champ de saisie « Pose une question sur les stats… ».
- **Actions :**
  - `POST /data/assistant/ask` : la réponse arrive tout de suite avec un `run_id` ; le traitement continue en `defer()` ;
  - `GET /data/assistant/runs/{runId}?after=n` toutes les secondes, pour suivre l'avancement (étapes rangées dans le cache) ;
  - `GET /data/assistant/conversations` et `/{id}`.
- **Composants :** `PageHeader` seulement.
- **Liens :** aucun lien vers d'autres pages.

### 1.4 À vérifier — `/calls-to-review` → `CallReview.vue` (456 lignes)
- **Contrôleur :** `CallReviewController` : `index`, `data`, `reportedToday`, `detail`.
- **Rôle :** réécouter vite les appels qui posent question. Sert à la supervision qualité des agents.
- **Les six cas**, tous actifs par défaut. Un cas dont la colonne n'existe pas encore est masqué (vérification une fois par heure).
  - `reported` : signalé par l'agent ;
  - `hangup` : raccroché par l'agent, avec un motif ;
  - `blacklist` : appelant sur liste noire ;
  - `against` : transfert contre la suggestion (`calls.transfer_against_advice`, colonne de voxnode118) ;
  - `recall` : rappel transféré vers la marque (`calls.transfer_recall_to_brand`) ;
  - `audio` : note MOS inférieure à 3,6.
- **Filtres :** période (Aujourd'hui, Hier, 7 jours, 30 jours), agent (`FilterSelect`), cases à cocher des cas avec leur nombre sur la période.
- **Bloc « Par agent » :** colonnes Agent, une colonne par cas, À vérifier, Appels décrochés. Un clic choisit l'agent dans le filtre.
- **Tableau des appels** (paginé) : Date, Agent, Appelé, Appelant, Cas, Détail, Marque, Durée agent, Conversation (▶).
- **Lecteur** en bas de page.
- **Fenêtre d'un appel** (`GET /data/calls-to-review/{id}`) :
  - ses cas, son déroulé ;
  - la qualité réseau (table `call_quality` : pertes, gigue, RTT) ;
  - l'appelant : entrée de la table `blacklist`, nombre total de ses appels, ses autres appels avec leurs cas ;
  - pour un cas audio, les autres appels de l'agent le même jour.
- **Sources de données :** tables `calls` (sans les tests), `blacklist`, `call_quality`, et `brands` (numéro de la marque `BACKUP`, pour reconnaître un transfert vers Backup).
- **Actions :** lecture seule, sauf la navigation vers `/calls/{id}` (« Ouvrir la page de l'appel »).
- **Composants :** `CallPlayButtons`, `DataTable`, `FilterBar`, `FilterSelect`, `PageHeader`, Dialog, Checkbox.

### 1.5 Rejetés — `/rejected-calls` → `RejectedCalls.vue` (390 lignes)
- **Contrôleur :** `RejectedCallController` : `index`, `dailyBreakdown`, `details`. Le service est `App\Services\RejectedCallAnalyzer`.
- **Rôle :** comprendre les appels rejetés (table `disabled_calls`).
  - Les nouvelles tentatives des opérateurs sont dédoublonnées sur le couple from/to, dans une fenêtre de 5 min.
  - Seuls comptent les appels entre 8 h et 20 h (heure de Paris), hors dimanche.
- **Filtres :** Mois, Sources, Companies, Providers. Les options viennent de `/data/dashboard/filter-options`.
- **Tableau quotidien :**
  - colonnes Date et Rejetés ;
  - une colonne par raison : délai depuis l'expiration du numéro (< 5 mn, 5-10, 10-15, 15-20, 20-30, 30-45, 45-60, 1-2 h, 2-4 h, 4-8 h, > 8 h), « Pas assigné auj. », « Anomalie » (numéro assigné au moment de l'appel) ;
  - Callers existants et Nouveaux callers.
- **Détail d'un jour** (Dialog, `GET /data/rejected-calls/details?date=`) : Heure, Appelant, Caller, Numéro appelé, Source, Company, Raison, Délai, Retries. Cette requête lit aussi la table `phonenumbers`.
- **Actions :** lecture seule.
- **Composants :** `FilterBar`, `FilterSelect`, `PageHeader`, et le composable `useFilterOptions`.

### 1.6 Alertes agents — `/agent-alerts` → `AgentAlerts.vue` (589 lignes)
- **Contrôleur :** `AgentAlertController` : `index` (prop `centers`, tirée de `config/callcenters.php`, plus « Test »), `data`, `agent`.
- **Rôle :** repérer quel agent pose problème, et de quelle façon. Sert à la supervision des centres.
- **Sources :**
  - table `presence_events` de voxnode118 ;
  - avant la première ligne de cette table, l'ancienne lecture de `agent_logs` ;
  - tables `agents`, `agent_attendances`, `calls` (pour retrouver l'appel de chaque alerte), et `settings.opening_hours`.
  - Le résultat est mis en cache 60 s.
- **Filtres :** période (Aujourd'hui, Hier, 7 jours, 30 jours), centre (pastilles).
- **Deux onglets :**
  - **Comportement**, ce que l'agent aurait pu éviter : `missed`, `reload`, `closed`, `phone`, `pin`, `hangup`, `transfer`, `hold`, `other` ;
  - **Technique**, jamais reproché à l'agent : `lost`, `breaker`, `ghost`, `restart`, `net`, `page`, `mic`, `unpause`, `unverified`, plus les incidents collectifs (tous les agents en même temps).
  - Chaque sorte a sa couleur et son texte d'aide.
- **Contenu de chaque onglet :**
  - une case par sorte avec son nombre ;
  - le classement par agent : Agent, colonnes par sorte (ou par famille sur « tous »), Décrochés, Pauses, Dernière ;
  - la liste des alertes : Heure, Agent, Alerte, Détail, avec « Voir l'appel » vers `/calls/{id}` dans un nouvel onglet.
- **Fenêtre d'un agent** (`GET /data/agent-alerts/agent?agent=&period=`) :
  - la période en chiffres : travail, dont en appel, pauses par type, décrochés, alertes par famille ;
  - le fil filtrable : alertes, pauses, débuts de journée.
- **Actions :** lecture seule.
- **Composants :** `DataTable`, `FilterBar`, `PageHeader`, Dialog, Checkbox.

### 1.7 Blacklist — `/blacklists` → `Blacklists.vue` (359 lignes), avec `BlacklistForm.vue` (125 lignes)
- **Routes :** `GET /blacklists`, `/blacklists/create`, `POST /blacklists`, `GET /blacklists/{id}/edit`, `PUT /blacklists/{id}`.
- **Contrôleur :** `BlacklistController` : `index`, `create`, `store`, `edit`, `update`, `destroy`, `bulkImport`, `data`, `filterOptions`, `stats`.
- **Rôle :** bloquer les appels de numéros indésirables (table `blacklist`).
- **Affichage :**
  - un `StatCard` Total ;
  - filtres : recherche, source (`/data/blacklists/filter-options`) ;
  - tableau : ID, Numéro, Source, Note, Créé le, Actions.
- **Actions :**
  - « Nouveau » vers le formulaire (Numéro, Source, Note) ;
  - Modifier ;
  - Import en masse (Dialog : numéros, source, note) → `POST /data/blacklists/bulk-import` ;
  - Retirer (Dialog de confirmation) → `DELETE /data/blacklists/{id}`. Cette action détache aussi `disabled_calls.blacklist_id`.
- **Composants :** `DataTable`, `FilterBar`, `FilterSelect`, `PageHeader`, `StatCard`.

### 1.8 Marques — `/brands` → `Brands.vue` (183 lignes)
- **Contrôleur :** `BrandController` : `index` (prop `types`), `data`, `stats`.
- **Rôle :** gérer le catalogue des entreprises vers lesquelles les agents transfèrent. La table `brands` est lue en direct par le poste agent de voxnode118 : toute modification s'applique tout de suite.
- **En-tête :** « Vérifier les transferts » (`/brands/transfer-check`) et « Nouvelle marque » (`/brands/create`).
- **Encart `BrandRequestsNotice`** (affiché seulement s'il y a des demandes) : « N marques demandées par les agents (N appels) » et lien « Traiter les demandes » vers `/brands/triage`.
- **StatCards** (`/data/brands/stats`) : Total, Actives, Inactives, Sans numéro de transfert.
- **Filtres :**
  - recherche sur le nom ou les autres noms, par la clé `BrandName::key`, ou sur le numéro (chiffres) ;
  - statut, type, pays (FR / BE / DE), avec ou sans numéro, transfert possible, message avant transfert.
- **Tableau** (paginé, 50 par page) : ID, Nom, Type, Pays, Numéro de transfert (cliquable pour appeler avec le softphone si `softphone.enabled`), Transfert, Message avant transfert, Transferts 30 j, Statut, crayon vers `/brands/{id}/edit`.
  - « Transferts 30 j » donne le nombre de transferts, et dessous la moyenne et la médiane de durée vers la vraie marque.
  - Ces chiffres sont calculés sur `calls.brand_name` (nom de la marque enregistré sur l'appel), sans les tests et sans le service interne (`…184131572`).
- **Composants :** `BrandRequestsNotice`, `DataTable`, `FilterBar`, `FilterSelect`, `PageHeader`, `StatCard`.

#### 1.8.a Fiche marque — `/brands/create` et `/brands/{brand}/edit` → `BrandForm.vue` (212 lignes)
- **Méthodes :** `BrandController@create`, `store` (POST `/brands`), `edit`, `update` (PUT `/brands/{id}`). Après l'enregistrement, retour à `/brands`.
- **Props :** `brand`, `types`, `neverBackupAvailable` (la colonne `never_backup` existe-t-elle ? vérifié une fois par minute).
- **Bloc Informations :**
  - Nom ;
  - Autres noms (`brands.aliases`, texte avec un nom par ligne) ;
  - Numéro de transfert : format international `+[1-9]\d{3,14}`, reformaté au collage et en quittant le champ ;
  - Type (datalist) ;
  - Pays ;
  - interrupteurs Marque active, Transfert possible, Message avant transfert, Rappel pour une offre possible ;
  - « Jamais vers Backup », si la colonne existe.
- **Bloc « Pour l'agent » :** Note, Scénario.
- **Bloc Images :** URL d'image et d'icône, avec aperçu.
- **Confirmation :** un Dialog s'ouvre avant d'enregistrer un changement de numéro ou de nom (les transferts partent vers le nouveau numéro ; les appels passés gardent l'ancien nom).
- **Colonnes jamais envoyées :** `display_time` et `display_118500` (inutilisées).

#### 1.8.b Vérifier les transferts — `/brands/transfer-check` → `BrandChecks.vue` (359 lignes)
- **Contrôleur :** `BrandCheckController` : `index`, `data`, `measure`, `check`.
- **Rôle :** repérer les marques dont les transferts durent anormalement peu, signe d'un numéro mort ou d'un répondeur.
- **Mesure :**
  - sur notre serveur, la durée vient de `duration_transfer` ;
  - sur Voxnode, la durée est calculée par une requête HEAD sur le mp3 `record_transfer` (taille × 8 / 32 000) et stockée dans `calls.transfer_real_duration` ;
  - à l'ouverture, la page appelle `POST /data/brand-checks/measure` en boucle (lots de 300) et affiche une barre de progression.
- **Filtres :** période (7, 30 ou 90 jours), seuil de médiane en secondes (60 par défaut), minimum de transferts mesurés (3), raccroché par (Tous / Le client / La marque / Inconnu).
- **Légende :** explication de la méthode de mesure.
- **Tableau :**
  - marque avec son numéro (appel softphone) et un lien Modifier vers `/brands/{id}/edit` ;
  - Médiane et Mesurés (colonnes triables) ;
  - pastilles « Derniers » (10) et « Plus longs » (5), à écouter ;
  - « Marquer vérifiée » / « Annuler » → `PUT /data/brand-checks/check`, qui écrit `brands.transfer_checked_at`.
- **Composants :** `FilterBar`, `PageHeader`, Tooltip.

#### 1.8.c Marques demandées, liste — `/brands/requests` → `BrandRequests.vue` (172 lignes)
- **Contrôleur :** `BrandRequestController@index`. Données : `GET /data/brand-requests?tab=pending|handled`.
- **Rôle :** traiter les marques que les agents n'ont pas trouvées dans le softphone.
  - Table `brand_requests` de voxnode118 : une ligne par appel, regroupées par `name_key`.
  - Il n'existe pas de modèle Eloquent pour cette table.
- **Onglet « À traiter »** (une ligne par nom tapé) :
  - Nom tapé, avec ses variantes et « Compris : … » (`heard_names`) ;
  - Appels ;
  - Numéro appelé (118 500 ou Support) ;
  - Dernière demande ;
  - Marque existante proche : badge « Existe : X » ou suggestion avec sa raison ;
  - Numéro trouvé (si la table `brand_number_searches` existe ; numéro trouvé par ChatGPT) ;
  - bouton « Traiter » vers `/brands/requests/{key}`.
- **Onglet « Traitées »** (une ligne par appel, 300 au plus) :
  - Nom tapé, Appel, Résultat (créée / reliée / reliée par le softphone / ignorée, avec un lien vers la marque), Par, Le ;
  - « Rouvrir » → `POST /data/brand-requests/{id}/reopen`.
- **En-tête :** lien « Traiter dans un tableau » vers `/brands/triage`.

#### 1.8.d Une demande — `/brands/requests/{key}` → `BrandRequest.vue` (568 lignes)
- **Méthodes :** `BrandRequestController@show` (props `nameKey`, `types`) et `GET /data/brand-requests/{key}`.
- **Bloc Appels :** Date, Numéro appelé, Appelant, Agent, Nom tapé, Conversation (▶). Les colonnes viennent de `calls.record_agent`, `duration_agent`, `agent_name` et `agents.voxnode_username`.
- **Transcription** (IA, voxnode118) : un clic sur une réplique lance la lecture à cet instant. Un repère marque `audio_at` (le moment où le client nomme la marque).
- **Marques existantes proches :**
  - classement : nom identique, mêmes mots, commence pareil, mots en commun, faute de frappe, même premier mot ;
  - mise en avant de « La transcription correspond à … » ;
  - champ « Une autre marque » ;
  - zone « Autres noms à ajouter » ;
  - « Associer à cette marque » → `POST /data/brand-requests/link`.
- **Créer la marque :**
  - champs Nom, Autres noms, Numéro (appel softphone, avertissement si une autre marque a déjà ce numéro via `GET /data/brand-requests/phone-check`), Type, Pays, Transfert, Note, Scénario ;
  - numéros trouvés par ChatGPT, avec leur source ;
  - lien Google « service client » ;
  - → `POST /data/brand-requests/create` (marque créée activée, `can_transfer` seulement si un numéro est donné).
- **« Marquer la demande comme traitée »** → `POST /data/brand-requests/ignore`.
- **Enchaînement :** chaque action existe en deux versions, « … et passer à la suivante » ou « … et retourner à la liste ». Il y a aussi un lien « Passer à la demande suivante ».
- **Lecteur** en bas : vitesse, ±10 s, repère du nom.

#### 1.8.e Tri des demandes — `/brands/triage` → `BrandRequestsTriage.vue` (874 lignes)
- **Méthodes :** `BrandRequestController@triagePage` (prop `types`) et `GET /data/brand-requests/triage`.
- **Statut :** c'est la version principale. C'est la cible du `BrandRequestsNotice` et du fil d'Ariane ; son code la qualifie encore de page « à l'essai ».
- **Tableau** (une ligne par demande, cases à cocher pour traiter plusieurs lignes) :
  - **Demande** : nom (ouvre une fenêtre), variantes, nombre d'appels, ▶ sur l'appel à écouter ;
  - **Action** : select prérempli avec l'action la plus probable (associer / créer / marquer traitée), bouton Appliquer ;
  - **Marque** : marque choisie, ou champs Nom et Numéro, numéros ChatGPT (choisir, appeler, source), marques qui ont déjà ce numéro (`sameNumber`), interrupteur Transfert ;
  - **Autres noms** (textarea).
- **Actions :** `link`, `create`, `ignore`, `reopen` (sur chaque id). Le `link` peut aussi changer `brands.can_transfer`.
- **Fenêtre d'une demande** (`GET /data/brand-requests/{key}`) : appels, transcription, marques proches, création. Elle enchaîne sur la demande suivante.
- **Liens :** « Traiter demande par demande » (`/brands/requests`), « Voir les demandes traitées » (`/brands/requests?tab=handled`), fiches marques (nouvel onglet).
- **Composants :** `DataTable`, `FilterSelect`, `PageHeader`, Dialog, Tooltip, Checkbox, Switch.

### 1.9 Numéros — `/phonenumbers` → `Phonenumbers.vue` (957 lignes)
- **Contrôleur :** `PhonenumberController` : `index`, `create`, `store`, `edit`, `update`, `data`, `stats`, `hasInvalidRouting`, `filterOptions`, `bulkDelete`, `bulkRestore`, `bulkUpdate`, `bulkUpdateSource`, `bulkAssign`, `bulkImport`, `manualRoute`, `cancelDeletion`, `forceDelete`.
- **Rôle :** gérer le parc de numéros affichés aux sources. Table `phonenumbers` (suppression douce), avec ses relations company, provider, onlySource, source.
- **En-tête :** « Audit RSVA » (`/phonenumbers/audit-rsva`), « Nouveau » (`/phonenumbers/create`).
- **StatCards :** Total, Actifs, Supprimés, Assignés, Non assignés, Erreurs routing.
- **Filtres** (`Phonenumber::scopeFilter`) : recherche (normalisée en +33), company, provider, source dédiée (ou « sans »), source actuelle (ou « non assigné »), supprimés, assignation, plateforme (Notre serveur / Voxnode / Libres / En cours de bascule / Inconnu), routing (erreur ou non).
- **Tableau :**
  - case de sélection, ID ;
  - Numéro : appel test au softphone ; états « Supprimé », « Sera supprimé » (avec Annuler / Supprimer maintenant), « Pas encore ajouté sur le SIP » ;
  - Company et Provider (`ColorBadge`), Source dédiée, Source actuelle ;
  - Assignation : Assigné ou Libre, temps restant avant expiration d'affichage et réelle ;
  - Plateforme (`platform_state`, bascule éventuelle) ;
  - Routing : erreur, `current_endpoint` ;
  - Statistiques : assignations, appels, durée.
  - Le temps restant se rafraîchit en direct.
- **Actions en masse** (barre de sélection) :
  - Router → `manual-route`, qui lance le job `DashboardRoutePhoneNumber` ;
  - Modifier la source dédiée (Dialog) → `bulk-update-source` ;
  - Restaurer → `bulk-restore` ;
  - Supprimer → `bulk-delete` : un numéro assigné est marqué `will_be_deleted`, un numéro libre est supprimé tout de suite.
- **Actions sur une ligne :** `cancel-deletion`, `force-delete`, Modifier (`/phonenumbers/{id}/edit`).
- **Composants :** `ColorBadge`, `DataTable`, `FilterBar`, `FilterSelect`, `PageHeader`, `StatCard`, Dialog.

#### 1.9.a Formulaire — `/phonenumbers/create` et `/{id}/edit` → `PhonenumberForm.vue` (370 lignes)
- **Props :** `companies`, `providers`, `sources`, `providersCompanies`, `sourcesProvidersCompanies`.
- **Création :** textarea avec un numéro par ligne, Company, Provider (filtré par company), Source dédiée (filtrée par le couple) → `POST /data/phonenumbers/bulk-import`, puis retour à `/phonenumbers`. Un bloc d'erreurs d'import s'affiche si besoin.
- **Édition :** `PUT /phonenumbers/{id}`, et bouton « Router » (`manual-route`).

#### 1.9.b Audit RSVA — `/phonenumbers/audit-rsva` → `RsvaAudit.vue` (623 lignes)
- **Contrôleur :** `RsvaAuditController` : `index`, `numbers`, `check`.
- **Rôle :** vérifier auprès de l'API Numero08 (`https://numero08.com/internal/number-status`) que les numéros sont officiellement en service au tarif D080 (0,80 €/min).
- **Fonctionnement :** rien n'est stocké. La page lance environ 2 requêtes par seconde (limite de 120 par minute) et prévient avant qu'on la quitte pendant un audit.
- **Filtres :** les mêmes que la page Numéros. Un aperçu donne le nombre de numéros et la durée estimée. Boutons Démarrer / Arrêter.
- **Résultats regroupés :** Hors service, Mauvais tarif, Inconnus, Erreurs, En service. Colonnes : Numéro, Company, Provider, Chez nous, Statut officiel, Tarif, Opérateur, Titulaire / service, Depuis, lien public.
- **Actions :** suppression avec les mêmes règles que la page Numéros (`bulk-delete`, `force-delete`, `cancel-deletion`).
- **Point d'attention :** le token de l'API Numero08 est écrit en dur dans le contrôleur (`API_TOKEN`).

### 1.10 Sources — `/sources` → `Sources.vue` (400 lignes), avec `SourceForm.vue` (560 lignes)
- **Contrôleur :** `SourceController` : `index`, `create`, `store`, `edit`, `update`, `data`, `stats`, `balances`, `generatePartnerUrl`.
- **Rôle :** gérer les partenaires qui demandent des numéros par l'API (`api_key`), et la répartition de leurs numéros par couple provider-company (`sources_providers_companies`, avec un poids).
- **StatCards :** Total, Avec Fingerprint, Numéro dédié.
- **Filtre :** recherche par nom ou clé.
- **Tableau :** ID, Nom, Fingerprint, Numéro dédié, Durée d'affichage, Durée réelle, Numéros assignables, Répartition (pourcentages des poids), Actions.
  - Numéros assignables : nombre de numéros libres par couple, compté dans `phonenumbers`.
  - Les durées par défaut viennent de `http://api.118.ae/api/assignment-defaults` (cache 1 h).
- **Actions :**
  - Modifier ;
  - copier le lien de documentation API (`/api-documentation/{api_key}`) ;
  - « Générer URL Partenaire » : Dialog avec choix des sources → `POST /data/sources/generate-partner-url`, qui renvoie `/partners/{ids}/{hash}`.
- **Formulaire (`SourceForm`)** :
  - Configuration : nom, clé API, fingerprint, numéro dédié uniquement, limite de numéros simultanés, payout par appel et par minute, durée d'affichage et durée réelle (avec raccourcis), couleur ;
  - Répartition Provider - Company : lignes provider-company, poids, payout.
  - Props : `availableProviderCompanies`, `defaultDisplayDuration`, `defaultRealDuration`.

### 1.11 Soldes — `/soldes` → `Soldes.vue` (804 lignes)
- **Contrôleur :** `SourcePaymentController` : `index`, `data`, `filterOptions`, `store`, `transfer`, `recalculatePreview`, `syncSolde`. Utilise aussi `SourceController@balances`.
- **Rôle :** suivre et corriger le solde dû à chaque source.
- **Bloc « Soldes par source »** (`/data/sources/balances`) : Source, Solde, et les actions Paiement, Transférer, Recalculer.
- **Bloc « Historique des paiements »** (`/data/source-payments`) :
  - filtres : sources (plusieurs), type, depuis, jusqu'à, description ;
  - colonnes : Date, Source, Type (crédit ou débit), Montant, Description.
- **Dialogs :**
  - « Nouveau paiement » → `POST /data/source-payments` ;
  - « Transférer le solde » → `POST /data/source-payments/transfer` ;
  - « Recalculer » → `GET /data/sources/{id}/recalculate` (somme `calls.payout_source` + crédits − débits, comparée au solde), puis `POST /data/sources/{id}/sync-solde`.
- **Composants :** `ColorBadge`, `DataTable`, `FilterBar`, `FilterSelect`, `PageHeader`.

### 1.12 Companies — `/companies` → `Companies.vue` (217 lignes), avec `CompanyForm.vue` (280 lignes)
- **Contrôleur :** `CompanyController` : `index`, `create`, `store`, `edit`, `update`, `data`, `stats`.
- **StatCards :** Total, Actives, Inactives.
- **Filtres :** recherche, statut.
- **Tableau :** ID, Nom, Providers (avec le nombre de numéros par couple), Statut, Actions. Le total de numéros est compté dans `phonenumbers`.
- **Formulaire :** nom, active, couleur ; liste de providers (`providers_companies`) avec payout et config JSON spécifique.

### 1.13 Providers — `/providers` → `Providers.vue` (204 lignes), avec `ProviderForm.vue` (200 lignes)
- **Contrôleur :** `ProviderController` : `index`, `create`, `store`, `edit`, `update`, `data`, `stats`, `selfhostedList`.
- **StatCards :** Total, Actifs, Inactifs.
- **Filtres :** recherche (nom ou driver), statut.
- **Tableau :** ID, Nom, Payout, Statut, Routable chez nous (`config.selfhosted`), Actions.
- **Formulaire :** nom, driver, payout, format SIP (`e164_no_plus`, `e164`, `local`), actif, routable sur notre serveur SIP, couleur, config JSON.
- **Autre usage :** `GET /data/providers/selfhosted` est lu par Live.

### 1.14 Superviseur (réglages) — `/superviseur/settings` → `SuperviseurSettings.vue` (294 lignes)
- **Contrôleur :** `SuperviseurController` : `settings`, `updateHtml`, `updateKey`. Sur la même page publique : `show` et `data`.
- **Rôle :** gérer la page de supervision faite par Fred (HTML autonome), servie sur `/superviseur`.
  - Le HTML est stocké dans `settings.superviseur_html`.
  - La page est servie en CSP sandbox.
  - Elle est alimentée par `/superviseur/data`, qui relaie voxnode118 (`TELEPHONY_API_URL/supervisor` et `/supervisor/agent-calls`).
- **Props :** `accessKey`, `customKey`, `htmlSize`, `htmlIsDefault`, `htmlUpdatedAt`, `guide`.
- **Blocs :**
  - Lien d'accès (avec la clé) ;
  - Clé d'accès : changement confirmé par un Dialog → `PUT /data/superviseur/key` ;
  - Page de supervision : téléverser ou coller un HTML → `PUT /data/superviseur/html`, 950 Ko au plus ;
  - Guide des données.
- **Lien :** « Ouvrir la supervision » (`/superviseur`, nouvel onglet).

### 1.15 Routage — `/routing-logs` → `RoutingLogs.vue` (431 lignes)
- **Contrôleur :** `RoutingLogController` : `index`, `data`, `show`, `stats`, `filterOptions`, `hasErrors`.
- **Rôle :** journal des jobs de routage des numéros (table `routing_logs`).
- **StatCards :** Total, Erreurs, Succès. Les trois portent en réalité sur aujourd'hui, alors que la carte s'appelle « Total ».
- **Filtres :** recherche, date de début, date de fin, statut, source, company, provider.
- **Tableau :** ID, Status, Job ID, Attempt, Numéro, Source, Company, Provider, Endpoint, Durée (ms), Date, détail.
- **Détail :** Dialog alimenté par `GET /routing-logs/{id}`, une route web qui renvoie du JSON (`request_data`, `response_data`, `message`).
- **Actions :** lecture seule.

### 1.16 Assignations — `/assignment-history` → `AssignmentHistory.vue` (201 lignes)
- **Contrôleur :** `AssignmentHistoryController` : `index`, `stats`, `data`, `filterOptions`.
- **Rôle :** historique des attributions de numéros aux sources (table `assignment_history`).
- **StatCards :** Total, Aujourd'hui, Cette semaine.
- **Filtres :** numéro, date de début, date de fin, source, company, provider.
- **Tableau :** ID, Numéro, Source, Company, Provider, Début, Fin, Endpoint.
- **Actions :** lecture seule.

### 1.17 Testeur softphone — `/softphone-tester` → `SoftphoneTester.vue` (436 lignes)
- **Contrôleur :** `SoftphoneTesterController` : `index`, `data`, `calls`, `hangup`.
- **Rôle :** le panel joue le client et appelle notre serveur SIP. Seuls les comptes de test sonnent.
- **Sources :**
  - comptes de test, numéros, appelants blacklistés et clients récents : `GET TELEPHONY_API_URL/softphone-tester` (voxnode118) ;
  - suivi : `GET /calls` de l'API du serveur SIP (`services.sip_api`).
- **Blocs :**
  1. Comptes de test : Compte, Nom, État, PIN, avec un lien vers agent.118.ae ;
  2. Appel de test : appelant (libre, masqué, liste noire, client récent), appelé (libre ou « Nos numéros »), options ;
  3. Suivi en direct : canaux du même linkedid, étapes (Accueil, Attente forcée, File, Backup…), bouton Raccrocher → `POST /data/softphone-tester/calls/{linkedid}/hangup` ;
  4. Derniers appels de test, gardés dans le localStorage : Heure, Appelant, Appelé, Parcours, Fin, Durée.

### 1.18 Testeur API — `/api-tester` → `ApiTester.vue` (545 lignes)
- **Contrôleur :** `ApiTesterController` : `index`, `sources`, `proxy`.
- **Rôle :** tester l'API publique d'attribution de numéros (`POST {api_url}/api/phonenumber`) au nom d'une source.
- **Blocs :**
  - Configuration : URL de l'API (par défaut http://api.118.ae) ;
  - Paramètres : source (`/data/api-tester/sources` donne la clé API et indique si le fingerprint est requis), fingerprint, IP ;
  - Réponse ;
  - Historique (local) ;
  - Documentation.
- **Action :** `POST /data/api-tester/proxy`.

---

## 2. Pages hors menu

### 2.1 Appels — `/calls` → `Calls.vue` (673 lignes), et `/calls/{call}` → `CallDetails.vue` (34 lignes)
- **Contrôleur :** `CallController` : `index` et `show` (prop `centers`), `data`, `summary`, `detail`, `filterOptions`, `clearFilterCache`, `export` (CSV), `stats`.
- **Filtres :**
  - période (Hier, 7 jours, 30 jours, Ce mois, Dates) ;
  - résultat (décrochés, non décrochés, transférés, vers la marque, vers Backup) ;
  - marques, agents, opérateurs, providers, companies, sources, blacklists ;
  - recherche par ID d'appel (panel ou Voxnode) ou par appelant.
- **Résumé :** Appels, Décrochés, Non décrochés, Transférés, Attente avant décroché, Durée agent, CA, Bénéfice (reverse).
- **Tableau :** Date, Appelant, Appelé, Provider, Company, Source, Marque, Agent, Opérateur, Durée (▶ agent ou transfert), Payout, Qualité.
- **Fiche d'un appel :** `CallDetailPanel` dans une fenêtre, ou en pleine page sur `/calls/{id}`.
- **Export CSV :** choix de 20 colonnes → `/calls/export`.
- **Entrées :** recherche du layout, Live, Service, CallReview, AgentAlerts, `DegradedCallsDialog`.

### 2.2 Attente et pertes — `/wait-loss` → `WaitLoss.vue` (372 lignes)
- **Contrôleur :** `WaitLossController` : `index`, `data`.
- **Contenu :** Voxnode et notre serveur côte à côte.
  - vue d'ensemble ;
  - étape où les appels sont perdus (accueil, attente forcée, faute d'agent ; colonnes `forced_wait` et `queue_wait`) ;
  - abandons par tranche d'attente ;
  - détail par heure et par jour.
- **Accès :** aucun lien entrant trouvé.

### 2.3 Performance des centres — `/callcenter-performance` → `CallcenterPerformance.vue` (1 378 lignes), et `/callcenter-performance/report` → `CallcenterReport.vue` (839 lignes)
- **Contrôleur :** `CallcenterPerformanceController` : `index`, `report`, `data`, `agentDaily`, `csv`.
- **Contenu :** rentabilité par centre, avec centre et agent déduits de `calls.agent_name` (via `config/callcenters.php`).
  - fiches par centre, Évolution, Activité par heure, Composition moyenne d'un appel, Productivité, Comparatif détaillé, Agents (détail jour par jour en Dialog) ;
  - export CSV ;
  - rapport PDF en A4 paysage, en trois modes : complet, sans montants, indices.
- **Composants :** `ReportPeriodPicker`, `TrendChart`.
- **Accès :** aucun lien entrant trouvé vers la page principale.

### 2.4 Historique softphone — `/softphone/history` → `SoftphoneHistory.vue` (284 lignes)
- **Contrôleur :** `SoftphoneController` : `history`, `calls`, `log`, `browserLog`, `credentials`.
- **Contenu :** fiches des appels du softphone du panel (serveur SIP), avec l'enregistrement, le journal Asterisk et le journal du navigateur. Sert au débogage.
- **Accès :** depuis le composant `Softphone`.

### 2.5 Configuration du serveur SIP — `/sip-server/settings` → `SipServerSettings.vue` (1 443 lignes)
- **Contrôleur :** `SipServerController@settings`, plus `TelephonyController` pour les données voxnode118.
- **Onglets :** Trafic, Horaires, Accueil des appels, Service interne, Fournisseurs (IP autorisées), Régulateur, Serveur et stockage.
- **Écritures :**
  - `PUT /data/telephony/settings` (voxnode118) ;
  - `PUT /data/sip/welcome`, `PUT /data/sip/playlist` ;
  - envoi de sons par morceaux (`/data/sip/sounds/chunk`), suppression d'un son ;
  - `POST` et `DELETE /data/sip/trusted-ips`.
- **Accès :** depuis Live. Un lien ramène vers `/live#modes`.

### 2.6 Pages publiques (sans session)
- **`/superviseur`** : HTML de Fred, accessible avec la session ou `?key=`.
- **`/partners/{sources}/{hash}`** → `PartnerStats.vue` (923 lignes) : stats des partenaires, protégées par un hash.
  - Endpoints : `daily-breakdown`, `hourly-breakdown`, `monthly-breakdown`, `balances`, `payments`, `reconcile`, `filter-options`.
  - Le lien est généré depuis Sources.
- **`/api-documentation/{apiKey}`** → `ApiDocumentation.vue` (185 lignes) : documentation de `POST /api/phonenumber` et `GET /api/statistics`, avec la clé de la source. Le lien est copié depuis Sources.

### 2.7 Pages restantes
- `auth/*` : écrans Fortify.
- `Welcome.vue` (842 lignes) : page du kit de démarrage Laravel, que plus aucune route n'utilise.

---

## 3. Recoupements entre pages

**Marques (`brands`)**
- Écrites par :
  - Marques (fiche) ;
  - une demande et le tri : création, ajout d'alias, et `can_transfer` (le tri seulement) ;
  - Vérifier les transferts : `transfer_checked_at`.
- Lues par :
  - CallReview (numéro de `BACKUP`) ;
  - Dashboard (`brand-distribution`) ;
  - le filtre marques de Calls ;
  - le poste agent voxnode118.
- Les statistiques de transfert sont calculées à trois endroits avec des règles proches mais distinctes :
  - Brands : `transfers_30d`, par nom de marque ;
  - BrandChecks : médiane de la durée réelle, par fiche ou par nom + numéro ;
  - Calls : filtres `to_brand` et `to_backup`.
- Le service interne `184131572` est exclu en dur à plusieurs endroits.

**Marques demandées**
- Le même compteur (`/data/brand-requests/count`) alimente la pastille du menu et l'encart de la page Marques.
- Les pages `/brands/requests`, `/brands/requests/{key}` et `/brands/triage` font les mêmes actions (`link`, `create`, `ignore`, `reopen`). Elles partagent le même tri et le même lecteur audio, dont le code est copié d'une page à l'autre.

**Numéros (`phonenumbers`)**
- Pages qui les gèrent : Numéros, Audit RSVA (mêmes filtres via `scopeFilter`, mêmes suppressions), PhonenumberForm.
- Pages qui les comptent : Sources (numéros assignables par couple), Companies (total et par provider), Providers (total).
- Pages liées par clé étrangère : RoutingLogs, AssignmentHistory, Calls.
- Autres lectures : RejectedCalls (détail) et la pastille du menu (`has-invalid-routing`).

**Sources**
- Leur `solde` apparaît dans Soldes et PartnerStats (`balances`, `payments`, `reconcile`).
- Leur `api_key` apparaît dans Sources, ApiTester et ApiDocumentation.
- Elles servent de filtre dans Numéros, RsvaAudit, Routage, Assignations, Rejetés, Calls et Dashboard.

**Companies et providers**
- Leur couleur et leur nom (`ColorBadge`) se retrouvent dans Numéros, RsvaAudit, Soldes et Sources.
- Ils servent de filtres dans presque toutes les pages de catalogue et de statistiques.
- Le flag `config.selfhosted` des providers est lu par Live.

**Blacklist**
- Page Blacklist, cas « liste noire » de CallReview avec la fenêtre de l'appelant, choix d'un appelant dans SoftphoneTester (via voxnode118), filtre de Calls, `disabled_calls` dans Rejetés.

**Agents et appels**
- Classements par agent dans CallReview, AgentAlerts et CallcenterPerformance.
- Agents en direct dans Live et Service.
- La fiche d'appel (`/calls/{id}`) est la destination commune de CallReview, AgentAlerts, Live, Quality et de la recherche.

**API voxnode118 (`TELEPHONY_API_URL`)**
- Live (`/data/live` partage le cache de 5 s du Superviseur), SipServerSettings et TelephonyController, Service (pilotage), SoftphoneTester, Superviseur (`/supervisor`, `/supervisor/agent-calls`).

**Tables propres à voxnode118, sans modèle Eloquent :**
`brand_requests`, `brand_number_searches`, `presence_events`, `call_quality`, `settings`, `assistant_conversations`, `disabled_calls`, `agent_attendances`.

---

## 4. Modèles Eloquent et relations principales

| Modèle | Table | Champs clés | Relations |
|---|---|---|---|
| `Brand` | brands | enabled, type, name, **aliases** (texte, un par ligne, lu par `BrandName::aliases`), country, phonenumber, note, scenario, can_transfer, can_offer_callback, transfer_announcement, never_backup (selon la colonne), display_118500 et display_time (inutilisés), image, icon, transfer_checked_at | `calls()` hasMany Call, sur `calls.brand_phonenumber = brands.phonenumber` |
| *(pas de modèle)* BrandRequest | brand_requests | name_key, name, called, caller, call_id, agent_id, status (pending, linked, created, ignored), brand_id, added_aliases, handled_by, handled_at, transcript, heard_names, audio_at | accès par `DB::table` ; jointures sur calls, agents, brands |
| *(pas de modèle)* | brand_number_searches | name_key, searched_name, status, found, summary, suggestions | — |
| Alias | — | pas de table ni de modèle : `brands.aliases` | — |
| `Phonenumber` (SoftDeletes) | phonenumbers | phonenumber, company_id, provider_id, only_source_id, source_id, assigned_at, display_expires_at, real_expires_at, current_endpoint, target, routing_error, will_be_deleted, sip_registered, total_* | `company`, `provider`, `onlySource` (Source par only_source_id), `source` : tous belongsTo. Scopes : `filter`, `active`, `assigned`, `unassigned`, `withRoutingError`. Méthode `platformState()` |
| `Source` | sources | name, api_key, fingerprint, only_dedicated_phonenumber, color, max_concurrent_numbers, payout_call, payout_minute, display_duration_minutes, real_duration_minutes, solde | `sourceProviderCompanies` hasMany, `sourcePayments` hasMany |
| `SourceProviderCompany` | sources_providers_companies | source_id, providers_companies_id, payout, weight | `source`, `providerCompany` : belongsTo |
| `ProviderCompany` | providers_companies | provider_id, company_id, payout, config | `provider`, `company` : belongsTo ; `sourceProviderCompanies` hasMany |
| `Company` | companies | enabled, name, color | `providerCompanies` hasMany |
| `Provider` | providers | enabled, name, driver, config (contient `selfhosted`), payout, color, sip_number_format | aucune relation déclarée |
| `SourcePayment` | source_payments | source_id, amount, type (credit ou debit), description | `source` belongsTo |
| `Blacklist` | blacklist | phonenumber, source, note | `calls` hasMany |
| `RoutingLog` | routing_logs | phonenumber_id, source_id, company_id, provider_id, endpoint, reason, status, message, request_data, response_data, duration_ms, attempt, job_id | `phonenumber`, `source`, `company`, `provider` : belongsTo |
| `AssignmentHistory` | assignment_history | phonenumber_id, source_id, company_id, provider_id, start_at, end_at, endpoint | `phonenumber`, `source`, `company`, `provider` : belongsTo |
| `Call` | calls | scope global qui exclut `is_test` (et `Call::excludeTests()` pour `DB::table`) | `agent`, `callcenter`, `individualSearch`, `packageTracking`, `blacklist`, `phonenumber`, `source` : belongsTo ; `ratings`, `weblogs` : hasMany |
| `Agent` | agents | — | `callcenter` belongsTo ; `calls`, `logs`, `attendances`, `consoleLogs`, `ratings` : hasMany ; `activeCall` belongsTo |
| `Callcenter` | callcenters | — | `agents`, `calls` : hasMany |
| Autres modèles présents | — | AgentAttendance, AgentConsoleLog, AgentLog, AgentRating, CallRating, CallWeblog, Email*, IndividualSearch, Monitoring, MonitoringCheck, Package*, Refund*, Zipcode, User | non utilisés par les pages ci-dessus, sauf par jointure |

---

## Points à retenir pour la refonte
- **Pages sans lien entrant :** `/wait-loss` et `/callcenter-performance` (et son `/report`). `Welcome.vue` est mort.
- **Marques demandées :** trois pages (liste, une demande, tri) se recouvrent et le lecteur audio y est dupliqué. Le tri est la version de référence (cible de l'encart et du fil d'Ariane), même si son code la dit encore « à l'essai ».
- **Routage :** le StatCard « Total » compte en fait les logs du jour.
- **Audit RSVA :** le token de l'API Numero08 est écrit en dur dans le contrôleur.
- **Commentaire périmé :** celui de `BrandRequestsNotice` mentionne le Dashboard, qui ne l'affiche plus.