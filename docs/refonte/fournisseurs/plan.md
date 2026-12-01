# Fournisseurs : plan (étapes 0 à 2)

Périmètre : réunir `/companies` (Companies.vue, CompanyForm.vue) et `/providers` (Providers.vue, ProviderForm.vue) dans une page « Fournisseurs », menu Catalogue (architecture.md). Les deux sont liés par `providers_companies` (un « couple » provider-company, avec son tarif et sa configuration).

Base locale lue en lecture seule (`php artisan tinker`). C'est une copie : numéros et routages arrêtés au 19/10/2026, appels au 09/11/2026. Les volumes ci-dessous donnent la forme et l'ordre de grandeur, pas l'état de la prod.

## 0. Table rase

- Les quatre fichiers de l'ancienne page (Companies.vue, CompanyForm.vue, Providers.vue, ProviderForm.vue), CompanyController et les lectures de ProviderController qu'ils seuls utilisaient sont supprimés (étape 4, 01/12). `ProviderController::selfhostedList` reste (Live).
- Les templates n'ont servi que d'inventaire (§3). Aucun bloc, libellé ni mise en page n'est repris.

## 1. Qui, quand, pour quelle décision

**Qui.** Le propriétaire et la personne qui gère le catalogue (numéros, sources). Pas les pilotes du centre d'appels.

**Quand.** Rarement pour modifier : arrivée d'un nouveau provider ou d'une nouvelle company, changement de tarif, de clé d'API, passage d'un provider sur notre serveur SIP. Plus souvent pour consulter, en venant d'une autre page :
- **Numéros** : « ce couple a-t-il encore des numéros libres ? » ;
- **Sources** : « quels couples cette source utilise-t-elle ? » ;
- **Live** : le lien « Fournisseurs chez nous » (Live.vue:207) mène ici.

**Décisions.**
- Commander des numéros à un couple, ou cesser de lui en demander.
- Ouvrir un couple à une source, ou le lui retirer.
- Régler le tarif d'un couple.
- Rendre un provider routable sur notre serveur SIP.

**Questions, dans l'ordre :**
1. Quels sont nos providers, et quelles companies passent par chacun ?
2. Combien de numéros a chaque couple : assignés en ce moment, libres, à supprimer ?
3. Quelles sources reçoivent les numéros de chaque couple, et avec quel poids ?
4. Quel tarif s'applique à chaque couple, et d'où vient-il (couple ou provider) ?
5. Quels providers sont routables sur notre serveur SIP ?
6. Ce couple sert-il encore ? (date de la dernière assignation d'un de ses numéros)
7. Changer un réglage d'un provider, d'une company ou d'un couple ; en créer un.

## 2. Usage quotidien et parcours

- **On arrive** par le menu (Catalogue › Fournisseurs), par Live (« Fournisseurs chez nous »), par les anciennes adresses (favoris).
- **On repart** vers :
  - **Numéros**, filtrés sur le provider (`/phonenumbers?provider_id=…`) ou sur le provider et la company (`&company_id=…`, `&routing_status=error`), par les liens des fiches ;
  - **Sources**, par le tableau des sources de la fiche company (la fiche de la source) ou « Répartition des sources › » ;
  - **Dashboard**, filtré sur le provider ou la company (`/dashboard?provider_id=…`, `?company_id=…`), pour l'activité (appels, CA, bénéfice), qui n'est pas répétée ici ;
  - **Serveur SIP** (réglages), depuis la fiche provider.
- **Recherche** : un champ à droite du titre du bloc, sur le nom du provider ou de la company (le connecteur n'est plus affiché dans le tableau). Avec 26 noms, elle filtre les lignes côté navigateur ; elle est dans l'adresse (`?q=`).
- **Actions rapides** : « Nouveau » (Provider ou Company) en tête ; un clic sur une ligne ouvre sa fiche ; Échap la ferme (ou demande d'abandonner une saisie) ; la fiche ouverte est dans l'adresse (`?provider=3`, `?company=17`), pour qu'un lien mène directement à la bonne fiche.

## 3. Inventaire complet de l'ancienne page

### 3.1 Companies (`/companies`)
| Élément | Détail | Source |
|---|---|---|
| StatCards | Total, Actives, Inactives | `GET /data/companies/stats` (`COUNT(*)` sur `companies`, selon `enabled`) |
| Filtres | recherche (nom, `LIKE`), statut (actives / inactives) | `GET /data/companies?search&enabled` |
| Tri | ID, nom, statut | idem, `sort`, `dir` |
| Pagination | 50 par page, « Page x sur y · n résultats » | idem |
| Colonne ID | `#id` | `companies.id` |
| Colonne Nom | pastille de couleur + nom + « N num. » | `companies.color`, `name` ; `COUNT(*)` de `phonenumbers` (`company_id`, hors supprimés) |
| Colonne Providers | une ligne par couple : pastille provider, payout du couple (« 25.80 € »), « N num. » du couple | `providers_companies` ; `COUNT(*)` de `phonenumbers` (provider + company, hors supprimés) |
| Colonne Statut | Active / Inactive | `companies.enabled` |
| Action | Crayon → `/companies/{id}/edit` | — |
| Bouton | « Nouvelle company » → `/companies/create` | — |

**Fiche company (`CompanyForm`)**
- Champs : nom (obligatoire), active, couleur (ColorPicker).
- Couples : liste de lignes, chacune avec provider (liste de tous les providers), payout (facultatif), configuration spécifique (JSON, facultatif).
- Ajout et retrait de lignes. Un couple utilisé par une source ne peut pas être retiré : la corbeille est grisée, avec la liste des sources en infobulle. Le contrôleur ne supprime pas non plus un couple lié à une source (`whereDoesntHave('sourceProviderCompanies')`).
- `POST /companies`, `PUT /companies/{id}` : transaction, `updateOrCreate` par (company, provider), puis redirection vers la liste.

### 3.2 Providers (`/providers`)
| Élément | Détail | Source |
|---|---|---|
| StatCards | Total, Actifs, Inactifs | `GET /data/providers/stats` |
| Filtres | recherche (nom ou driver), statut | `GET /data/providers?search&enabled` |
| Tri | ID, nom, payout, statut | idem |
| Pagination | 50 par page | idem |
| Colonne ID | `#id` | `providers.id` |
| Colonne Nom | pastille + nom + « N num. » | `providers.color`, `name` ; `COUNT(*)` de `phonenumbers` (`provider_id`, hors supprimés) |
| Colonne Payout | « 25.80 € » ou « - » | `providers.payout` |
| Colonne Statut | Actif / Inactif | `providers.enabled` |
| Colonne Routable chez nous | « Oui » ou « — » | `providers.config.selfhosted` |
| Action | Crayon → `/providers/{id}/edit` | — |
| Bouton | « Nouveau provider » | — |

**Fiche provider (`ProviderForm`)**
- Champs : nom, driver (texte libre, obligatoire), payout, format SIP (`e164_no_plus` « 3389XXXXXXX », `e164` « +3389XXXXXXX », `local` « 089XXXXXXX »), actif, « Routable sur notre serveur SIP » (`config.selfhosted`, interrupteur à part, retiré du JSON affiché), couleur, configuration JSON.
- Un JSON invalide est refusé par une `alert()` du navigateur.

### 3.3 Autres lectures de ces données (à ne pas casser)
- `GET /data/providers/selfhosted` : lu par Live (liste « Fournisseurs chez nous »). Il reste tel quel.
- Couleur et nom des companies et des providers : pastilles dans Numéros, Audit RSVA, Sources, Soldes, Dashboard (Par company).
- Listes de filtres Provider et Company : Dashboard, Qualité, Appels, Numéros, Routage, Assignations, Rejetés.
- Couples : formulaire des sources (`availableProviderCompanies`) et des numéros (`providersCompanies`).

### 3.4 Volumes réels (base locale)
- 6 providers (1 inactif : TelOn), 20 companies (toutes actives), 17 couples.
- Chaque company a 0 ou 1 couple. Chaque provider a de 0 à 10 couples (EvenMedia : 10, NeoEditions : 5, Boris Even : 1, TelOn : 1, Boris : 0, MediaCall : 0).
- 3 companies sans couple : Nexatel, Gavup, Boris (company).
- 526 numéros non supprimés, tous sur un couple déclaré (0 orphelin). De 0 à 139 numéros par couple.
- Payout renseigné sur 1 couple seulement (Infinixium, 25,80) ; les providers ont 25,80 à 28,20.
- Noms : 3 à 15 signes (« Vantage Conseil »). Drivers : `neo_editions`, `boris`, `even_media`, `media_call`, `tel_on`, `boris_even`.
- Configurations : `api_url` et `api_token` partout ; MediaCall a en plus `proxy`, `active_num_dest`, `active_trunk`, `inactive_num_dest`, `inactive_trunk`. Deux couples ont une configuration vide. **Les configurations contiennent des clés d'API et un mot de passe de proxy en clair.**
- Sources par couple : 0 à 3 (ex. Next Tel : Mehdi poids 4, Mehdi 2 poids 3).

## 4. Définition et source de chaque chiffre

| Chiffre | Définition | Calcul (lu dans le code) | Plausibilité |
|---|---|---|---|
| Numéros d'un couple | numéros non supprimés de ce provider et de cette company | `COUNT(*) FROM phonenumbers WHERE provider_id=? AND company_id=? AND deleted_at IS NULL` (CompanyController@data) | 0 à 139 ; somme des couples = 526 = total des numéros non supprimés : cohérent |
| Assignés | numéros affichés en ce moment par une source | même filtre, `AND assigned_at IS NOT NULL` (scope `assigned`, glossaire) | 0 à 5 sur la copie (snapshot d'un soir) ; à recouper en prod |
| Libres | numéros non affichés et non marqués à supprimer | `assigned_at IS NULL AND will_be_deleted = 0 AND deleted_at IS NULL` (glossaire, « Numéros assignables », même règle que Sources) ; réservés compris, comptés à part | 0 à 139 ; total 513 sur 526 |
| Réservés | libres réservés à une source dédiée | Libres `AND only_source_id IS NOT NULL` ; vérifié dans voxnode118 : un numéro réservé ne va qu'à sa source (`PhoneNumberAssignmentService.php:177-178, 329-330`) | 0 sur la copie |
| Assignations 7 jours | assignations commencées dans les 7 derniers jours glissants, et les 7 d'avant | `assignment_history` : `SUM(start_at >= now-7j)`, `SUM(start_at >= now-14j AND start_at < now-7j)` par provider et company, numéros supprimés compris | 0 sur la copie (journal arrêté au 19/10) ; du 5 au 12/10 : 51 à 465 par company |
| À supprimer | numéros assignés dont la suppression attend la fin de l'assignation | `will_be_deleted = 1 AND deleted_at IS NULL` | 0 sur la copie |
| Réservés à une source | numéros dédiés (`only_source_id` non nul) | `COUNT` correspondant | 0 sur la copie ; donnée existante (Numéros, colonne Source dédiée) |
| Erreur de routage | numéros du couple dont le dernier routage a échoué | `routing_error IS NOT NULL` | 0 sur la copie ; la pastille du menu Numéros utilise la même donnée |
| Dernière assignation | date de la dernière assignation d'un numéro du couple | `MAX(assignment_history.start_at)` par provider et company (et non `MAX(phonenumbers.last_assigned_at)`, qui oublie les numéros supprimés : EasyCo n'a plus aucun numéro mais 12 419 assignations, la dernière le 08/10) | 12/03 (11876) à 19/10 ; identique à `last_assigned_at` là où il reste des numéros (LSJ Group 12/08) |
| Tarif | € par heure de communication, appliqué à chaque appel fini | voxnode118 `ComputeProviderPayouts` : `calls.payout = total_duration × tarif / 3600`. Tarif = celui du couple source-provider-company, sinon du couple provider-company, sinon du provider, sinon aucun (l'appel garde le chiffre de Voxnode) | 25,80 à 28,20 € / h. Le 27,48 € / h d'octobre est **expliqué** (réponse 2) : un ancien défaut de `GetVoxnodeCalls` écrasait le payout calculé jusqu'au 24/10 ; depuis le 26/10, les appels portent les tarifs saisis (NeoEditions 25,80, EvenMedia 28,20, Boris Even 28,00). Le chiffre affiché est donc bien le tarif appliqué. Glossaire mis à jour |
| Origine du tarif | « couple » ou « provider » | `providers_companies.payout` non nul, sinon `providers.payout` | 16 couples sur 17 prennent le tarif du provider |
| Sources du couple, poids | sources dont la répartition contient ce couple, avec leur poids | `sources_providers_companies` (`weight`, `payout`) | 0 à 3 sources |
| Routable sur notre serveur SIP | les numéros de ce provider peuvent être routés sur notre serveur | `providers.config.selfhosted` ; lu par voxnode118 (`PhoneNumberAssignmentService:504`, `PlatformState:81`) | aucun provider sur la copie ; à voir en prod |
| Actif | case `enabled` | `companies.enabled`, `providers.enabled` | **Sans effet** (réponse 3) : voxnode118 ne la lit nulle part ; TelOn est inactif mais SilissPay a reçu 3 255 appels en octobre (prod). Rien dans le tableau ; la case reste dans les fiches, avec l'infobulle « N'agit ni sur l'attribution des numéros ni sur leur routage » |

**Chiffres retirés :** les StatCards (Total, Actifs, Inactifs). Les totaux vont dans la ligne Total et le sous-titre, comme le veut architecture.md. L'ID technique ne s'affiche plus dans le tableau ; il reste dans l'adresse de la fiche.

**Pas d'activité (appels, CA) dans cette page.** Le Dashboard la donne par company, avec la comparaison au mois précédent, et filtre par provider. La répéter ici ferait un second calcul à garder égal. Un lien par company ouvre le Dashboard filtré (§2).

## 5. Frictions actuelles

1. **Deux pages pour un seul objet.** Pour savoir quelles companies passent par EvenMedia, il faut ouvrir Companies et lire 20 lignes, car la page Providers ne montre pas ses companies.
2. Le tarif s'appelle « Payout » sans unité. Le « 25.80 € » laisse croire à un montant par appel, alors que c'est un tarif horaire. On ne voit pas quel tarif s'applique quand le couple n'en a pas.
3. Le nombre de numéros est un total. On ne voit ni les libres (la vraie question avant de commander), ni les assignés.
4. Les sources d'un couple ne sont visibles que dans la fiche company, à travers l'infobulle d'une corbeille grisée.
5. Chaque modification ouvre une page entière puis ramène à la liste : on perd sa place.
6. Les clés d'API et le mot de passe du proxy s'affichent en clair dans un champ de texte.
7. Un JSON mal formé est refusé par une `alert()` du navigateur, sans dire où est l'erreur.
8. Trois StatCards par page, pour 6 ou 20 lignes.
9. « Active / Inactive » s'affiche en pastille verte alors que son effet est inconnu (§4).
10. Le driver est un texte libre. Un driver mal tapé casse le routage sans aucun message (voxnode118 en connaît 6 : `AppServiceProvider`).
11. Il n'y a aucune suppression de provider ni de company. Ce manque est gardé tel quel (pas d'action nouvelle sans besoin exprimé).

## 6. Plan de la page (après la revue du plan, tour 1)

« Couple » n'est qu'un mot de ce document (une ligne de `providers_companies`). L'interface dit « company » sous son provider : la hiérarchie du tableau suffit (O5, D7).

En-tête : `h1.ui-h1` « Fournisseurs », sans choix de période (un état, pas une période). À droite (`.ui-head-aside`) : un seul bouton `.ui-btn` « Nouveau » qui ouvre un menu `.ui-pop` (Provider, Company) (D16). Pas de FilterPills.

### Bloc 1 : « Providers et companies » (le seul tableau)

- **Questions** : 1 à 6.
- **Titre de bloc** (`.ui-sec`, gabarit P1) : `h2` « Providers et companies » (mots du Dashboard, « Par company » ; le h1 dit la famille, le h2 ce que contient le tableau) ; sous-titre « 6 providers · 20 companies », plus « · N trouvés » pendant une recherche ; outil à droite : recherche (`kit/SearchField`).
- **Recherche** (D12) : sur le nom du provider ou de la company, sans accents ni casse, dans l'adresse (`?q=`). Une company trouvée garde son provider au-dessus ; un provider trouvé garde toutes ses companies. La ligne Total reste celle de tout le catalogue. Aucun résultat : « Aucun provider ni company ne correspond à « x ». ».
- **Forme** : un `ui-table grouped pin` dans une `.ui-card`, groupé par provider, écrit dans la page (ModelTable n'accepte pas de pastille de couleur dans le libellé).
  - **Ligne Total** `.r-total` en tête (D:361) : sommes des numéros, sources différentes, nombre de providers routables, date la plus récente ; « — » pour le tarif (O13).
  - **Rangée provider** : pastille + nom (`.lbl`), sans driver (O14). Ses sommes seulement s'il a **au moins deux companies** ; avec une seule, les cellules de chiffres restent vides, la rangée company les donne (D6 : pas de chiffre répété). Toujours : son tarif et « Notre serveur ». Pas de `.r-week` ni de filet propre (D6, T1).
  - **Rangées company** dessous, en retrait `td.l.in` (T:338), pastille + nom.
  - **Provider sans company** (Boris, MediaCall) : 0 (gris) pour les comptes, « — » pour la date ; son tarif et son réglage serveur (D17, O13).
  - **« Sans provider »** : rangée de groupe `.ui-grp-row`, puis les companies sans provider (Nexatel, Gavup, Boris), cliquables, avec 0 et « — » (D17).
  - **Un seul clic par rangée** : la fiche (D4). Les liens vers Numéros, Dashboard et Sources sont dans les fiches.
- **Colonnes**. Infobulle sur chaque en-tête (D:126). En-têtes sur deux lignes au plus (`th.w2`, T5).

| Groupe | Colonne | Contenu | Infobulle |
|---|---|---|---|
| — | Fournisseur | pastille + nom | — |
| Numéros | **Libres** (colonne clé, `td.strong`, D11) | non affichés et non marqués à supprimer ; `.d` = part du total (« 94,6 % », format D:233) (O15, D11) | « Non affichés et non marqués à supprimer : une source peut les recevoir. Part du total dessous » |
| Numéros | Réservés | libres réservés à une source dédiée (`only_source_id`) (O4) | « Libres réservés à une source dédiée : seule cette source peut les recevoir » |
| Numéros | Affichés maintenant | `assigned_at` non nul (mot de la page Numéros) | « Donnés à une source en ce moment » |
| Numéros | Total | non supprimés | « Numéros non supprimés » |
| Numéros | Routage en erreur | `routing_error` non nul ; **colonne permanente** (O7, D5), en rouge s'il y en a | « Numéros dont le dernier routage a échoué » |
| Assignations | 7 derniers jours | assignations des 7 derniers jours glissants ; `.d` = écart avec les 7 jours d'avant, en gris (volume sans sens de qualité) (O3) | « Assignations des 7 derniers jours, numéros supprimés compris. Dessous : écart avec les 7 jours d'avant » |
| Assignations | Dernière | « 19 oct. 21:14 » (format Q:95), année si ce n'est pas l'année en cours ; `.d` = « il y a 42 j » (O10) ; « — » si jamais | « Dernière fois qu'un numéro a été donné à une source » |
| (sans groupe, filet) | Tarif / h | « 28,20 € » (unité dans l'en-tête, pas dans la cellule deux fois, D10) ; `.d` vide par défaut, « propre » si la company a le sien, « + 1 tarif de source » si une source a le sien (détail en infobulle) (O6, D10) | « Par heure de communication. Celui de la company s'il existe (« propre »), sinon celui du provider. Un tarif propre à une source est signalé dessous » |
| (sans groupe, filet) | Sources | nombre de sources ; noms et poids en infobulle (D3) | « Sources dont la répartition contient cette company » |
| (sans groupe, filet) | Notre serveur | « Routable » ou « — », sur la rangée provider seulement (O8 : un seul libellé, mot du panel « Notre serveur ») | « Routable sur notre serveur SIP : les numéros de ce provider peuvent y arriver » |

- Groupes (D9) : « Numéros » et « Assignations » seulement ; Tarif, Sources et Notre serveur sont sans groupe, chacun derrière un filet `.gs` (pas de groupe d'une colonne qui porte son nom, P3).
- **Actif** (`enabled`) : rien dans le tableau, ni gris ni mot (O2, D8) : voxnode118 ne lit pas la case (réponse 3). Elle reste dans les fiches.
- **Retirés, avec raison** (O9) :
  - filtre statut actives / inactives : la case n'agit sur rien ; un filtre sur elle trierait sur un faux critère ;
  - tri des colonnes : moins de 30 lignes, ordre fixe provider puis company (alphabétique) ; un tri casserait le groupement ;
  - pagination : idem ;
  - « N num. » total d'une company : c'est la colonne Total de sa rangée ; une company sous deux providers (aucune aujourd'hui) a son total dans le sous-titre de sa fiche ;
  - StatCards : remplacées par la ligne Total et le sous-titre ;
  - ID : dans l'adresse de la fiche (`?company=17`).
- **Comparaison** : seulement les assignations (7 jours / 7 jours d'avant). Le reste est un état du catalogue.
- **Téléphone** : colonne Fournisseur figée (`.pin`), le tableau défile dans sa carte, nom et pastille sur une ligne.

### Fenêtres (une seule à la fois, D14)
- `DetailDialog` ; la fiche ouverte est dans l'adresse (`?provider=3`, `?company=17`, `?new=provider`, `?edit=1` pour l'ouvrir en saisie).
- Depuis la fiche d'un provider, un clic sur une de ses companies **remplace** la fenêtre et affiche « ‹ EvenMedia » pour revenir.
- **Lecture d'abord**, bouton « Modifier » en haut (slot `actions`) ; « Enregistré » s'affiche à côté 4 s après un enregistrement (D13).

**Fiche Provider**
- Titre : le nom ; sous-titre « Provider · 10 companies » (finition 2 : sans compte de numéros, déjà dans la ligne Total et le lien « Les N numéros »).
- Faits (`dl.facts`, libellés 140 px) : Connecteur (driver) (O14), Tarif (« 28,20 € / h »), Format des numéros, Notre serveur (« Routable sur notre serveur SIP » + lien « Réglages du serveur SIP › », O8), Destination fixe (`static_routing`, réponse 4), Actif (infobulle : « N'agit ni sur l'attribution des numéros ni sur leur routage »), Couleur (nom en français).
- Configuration : clé → valeur ; secrets masqués « •••• 4f2a » + « Afficher » (D15).
- « Ses companies » : petit tableau Company, Libres, Total, Tarif / h ; liens « Les 306 numéros › » (`/phonenumbers?provider_id=`) et « Activité dans le Dashboard › » (`/dashboard?provider_id=`) (O11). Le rattachement d'une company se fait dans sa fiche (D14).

**Fiche Company**
- Titre : le nom ; sous-titre « Company chez NeoEditions » (finition 2 : sans compte de numéros).
- Faits : Actif, Couleur.
- Par provider : titre « Chez NeoEditions » avec « Les 93 numéros › », « N en erreur de routage › » (s'il y en a) et « Activité dans le Dashboard › » ; faits Tarif (« propre à la company » ou « celui du provider »), Numéros (total, affichés), Libres (dont réservés), À supprimer, Routage en erreur, Assignations (7 jours et 7 jours d'avant), Dernière assignation ; Sources (tableau Source, Poids, Tarif / h ; clic : la fiche de la source) avec « Répartition des sources › » vers Sources : **ouvrir ou retirer une source se fait dans Sources** (O12) ; Configuration de la company, avec les clés du provider non redéfinies en gris « du provider ».

**Saisie** (grammaire de formulaire, D1) : composants génériques nouveaux du kit, styles dans chaque composant (theme.css n'est pas à moi) :
- `FormRow` : libellé à gauche sur 140 px (comme `dl.facts`), champ à droite, aide puis erreur en `--neg` dessous ; sur téléphone, libellé au-dessus ;
- `TextField` (30 px, unité « € / h » dans le champ, police à chasse fixe pour la configuration), `SelectField`, `Toggle` (Actif, Notre serveur, Destination fixe), `ColorSwatches` (les 20 couleurs `.ui-sw`), `KeyValueEditor` (clé → valeur, secrets), `SearchField` ;
- format des numéros : `.ui-seg` à trois choix ; aide « Vaut pour les numéros enregistrés ensuite » (réponse 5) ;
- connecteur : **liste fermée** des 6 connecteurs de voxnode118, sans « autre » ; un connecteur hors liste déjà enregistré reste choisissable pour son provider (D18, O14) ;
- barre en bas : « Ctrl + Entrée pour enregistrer », Annuler, Enregistrer (« Enregistrement… » et désactivé pendant l'envoi) (D2, D13).
- **Jamais de saisie perdue** (D2) : Échap, clic sur le voile ou croix avec une saisie en cours → « Abandonner les modifications ? » (Continuer la saisie / Abandonner), dans la fenêtre, sans `confirm()`. Prop `dirty` demandée au coordinateur pour DetailDialog ; en attendant, la page garde l'ouverture elle-même (v-model calculé).
- **Company** : nom, actif, couleur ; pour chaque provider : provider (liste), tarif propre (vide = celui du provider, rappelé en aide), configuration (clés du provider rappelées en gris) ; « Ajouter un provider ». Retrait : impossible si une source l'utilise (« Utilisé par Mehdi, Mehdi 2 : ne peut pas être retiré », le serveur refuse aussi avec ce message) ; s'il a des numéros, confirmation dans la rangée qui donne leur nombre.
- **Secrets** (D15) : la liste n'envoie que les 4 derniers signes ; « Afficher » fait un appel dédié (`GET /data/suppliers/secret`). En saisie, un secret reste tel quel (bord pointillé « •••• 4f2a ») tant qu'on ne clique pas « Remplacer », qui ouvre un champ vide. Le mode « JSON brut » de l'ancienne fiche n'est pas repris : il remettait les secrets en clair, et toutes les valeurs connues sont du texte (réponse 4 ; `selfhosted` et `static_routing` ont leur interrupteur).
- **Écritures concurrentes** (D13) : la fiche renvoie la version lue (`updated_at`) ; si elle a changé, 409 et « Modifiée par quelqu'un d'autre depuis l'ouverture de la fiche. Rechargez-la pour voir la nouvelle version. » avec « Recharger ».

### États (D13)
- Chargement : 8 lignes `ui-sk` (D:357) ; dans une fiche ouverte par l'adresse, un bloc `ui-sk`.
- Rechargement après enregistrement : `.ui-dim` sur la carte (D:349).
- Erreur de chargement : « Impossible de charger les fournisseurs. Erreur : … » (L:753).
- Recherche sans résultat ; catalogue vide (« Aucun fournisseur. ») ; groupe « Sans provider » absent quand il est vide.
- Fiche introuvable (`?provider=999`) : titre « Fiche introuvable », « Aucun provider n'a le numéro 999. ».
- Erreurs d'enregistrement : sous le champ (422) ; en tête de la fiche pour une erreur sans champ ; la fenêtre reste ouverte.

## 7. Regroupements et redirections

| Ancienne adresse | Nouvelle |
|---|---|
| `/companies` | `/suppliers` |
| `/providers` | `/suppliers` |
| `/companies/create` | `/suppliers?new=company` |
| `/providers/create` | `/suppliers?new=provider` |
| `/companies/{id}/edit` | `/suppliers?company={id}` |
| `/providers/{id}/edit` | `/suppliers?provider={id}` |

- **Adresse en anglais**, comme les pages refaites (`/service`, `/quality`, `/live`) ; le titre et le menu disent « Fournisseurs ».
- **Données** : un seul `GET /data/suppliers` renvoie les providers, leurs couples, les comptes de numéros, les sources et les dates (une requête groupée par couple, pas une requête par ligne comme aujourd'hui).
- **Écritures** : `POST /data/suppliers/providers`, `PUT /data/suppliers/providers/{id}`, `POST /data/suppliers/companies`, `PUT /data/suppliers/companies/{id}` (JSON, validations de l'ancienne fiche plus la liste fermée des connecteurs, version pour les écritures concurrentes) ; `GET /data/suppliers/secret` (un secret, à la demande). Après un enregistrement, la page relit `/data/suppliers`.
- **Supprimés** : `/data/companies*`, `/data/providers`, `/data/providers/stats` et les routes Inertia `/companies*`, `/providers*` (redirigées). `/data/providers/selfhosted` reste (Live).

## 8. Demandes à voxnode118
Envoyées le 01/12 à la session voxnode118-6e (réponse attendue en bas de ce fichier) :
1. Confirmer que les trois `payout` sont des tarifs en € par heure de `total_duration`, et donner le mot du métier.
2. Expliquer pourquoi tous les appels d'octobre (copie locale) valent 27,48 € / h quel que soit le provider, et dire si les tarifs saisis s'appliquent en prod.
3. Dire si `companies.enabled` et `providers.enabled` ont un effet (assignation, routage). **Sans effet confirmé, la case reste dans la fiche, avec un libellé à décider selon la réponse ; elle ne colore rien dans le tableau.**
4. Donner la liste des clés de configuration connues et leur sens (dont `static_routing`), et dire si la configuration du couple surcharge celle du provider clé par clé.
5. Dire si `sip_number_format` se change après la création.
6. Dire si `routing_logs.status` par provider est fiable (pour une éventuelle colonne d'erreurs de routage sur 7 jours, non retenue tant que ce n'est pas confirmé).

## 9. Demandes au coordinateur
Liste à jour dans `revues.md`, section « Demandes au coordinateur ».

## 10. Revue du plan
Tour 1 (utilisateur O1-O15, designer D1-D18) : chaque remarque est tranchée dans `revues.md` (« Revue du plan »). Les décisions sont reportées ci-dessus (§4, §6, §7). Pas de remarque d'analyste ni de voxnode118 à ce tour : voir les points ouverts dans `revues.md`.

## Demandes à voxnode118
Aucune donnée ne manque : tout est en base (architecture.md). Point à confirmer au prochain tour : `assignment_history.start_at` est bien l'heure où le numéro a été donné à la source (lu comme tel ici).

## Réponses de voxnode118
Vérifié dans le code de voxnode118 et en prod (lecture seule, MariaDB, 30/11 vers 22:30 UTC).

**1. Tarif = € par heure de `total_duration`.** Confirmé (`app/Console/Commands/ComputeProviderPayouts.php`).
- Appels concernés (l.21-28) : non-test, `payout_computed=0`, avec source, fournisseur, société et durée, appelés entre maintenant − 24 h et maintenant − 45 min.
- Calcul (l.33-37) : `payout = round(total_duration × tarif / 3600, 2)`.
- Tarif retenu (l.55-86), le premier non NULL dans cet ordre : `sources_providers_companies.payout`, puis `providers_companies.payout`, puis `providers.payout`.
- Sans tarif, le payout existant est gardé (l.36) : celui de Voxnode, ou rien pour un appel de notre serveur. `payout_computed=1` dans tous les cas : un seul passage par appel (l.40).
- Le calcul tourne toutes les 5 min (`Kernel.php:48`).
- L'appel est rattaché à son fournisseur par le numéro appelé : `PhoneController.php:217-222`, ou `FillCallSources.php:30-45` via `assignment_history`.
- Vocabulaire : le code dit « hourly payout rate » (l.52), la doc « nos tarifs fournisseurs », le formulaire « Payout ». « € / h » est le libellé juste.

**2. ≈ 27,48 €/h en octobre : ancien défaut, corrigé le 24/10.**
- Jusqu'au commit `ac0abf6` (24/10), `GetVoxnodeCalls` réécrivait toutes les 5 min, sans condition, le payout de Voxnode (27,50 €/h) sur les appels du jour. Il écrasait donc le payout calculé.
- Depuis, il ne l'écrit que si `payout_computed=0` (`GetVoxnodeCalls.php:73-74`, `VoxnodeCallsController.php:57-58`).
- Prod, `SUM(payout)/SUM(total_duration)×3600`, du 1/10 au 25/10 : 27,48 partout. Depuis le 26/10 : NeoEditions 25,80, EvenMedia 28,20, Boris Even 28,00, soit les tarifs saisis.
- Les appels sans fournisseur gardent 27,48 (payout de Voxnode, jamais recalculé).
- Seul `providers_companies` 10 (NeoEditions / Infinixium) a un tarif (25,80) ; aucun `sources_providers_companies`. En pratique, c'est `providers.payout` qui s'applique.
- Octobre 1-24 n'a pas été recalculé (`payout_computed=1`, fenêtre de 24 h).

**3. `companies.enabled` / `providers.enabled` : lus nulle part dans voxnode118.**
- L'attribution (`PhoneNumberAssignmentService.php:288-356`) ne regarde que :
  - les `sources_providers_companies` de la source (tirage pondéré par `weight`) ;
  - un numéro libre, `sip_registered=1`, `will_be_deleted=0` ;
  - l'exclusion d'un fournisseur à destination fixe quand notre serveur n'est pas utilisable (l.315).
- TelOn / SilissPay : 3 255 appels en prod en octobre (2 114 dans la copie locale), du 21/09 au 23/10 11:29, presque tous de la source 1.
- Le 23/10 à 11:26, toutes les lignes `sources_providers_companies` ont été recréées. TelOn n'y reste que sous la source 8 « Test 3 ».
- L'arrêt vient donc de ce retrait, pas de `enabled`. La case « Actif » est aujourd'hui sans effet.

**4. Clés de `providers.config`.**
- `api_url`, `api_token` : tous les pilotes. Chez TelOn, le jeton va dans l'en-tête `x-cle-api`.
- `proxy` : MediaCall (proxy Fixie).
- `active_num_dest` / `active_trunk` et `inactive_num_dest` / `inactive_trunk` : MediaCall, destination quand le numéro est actif (Voxnode) ou inactif (Twilio).
- `selfhosted` (booléen) : le fournisseur peut router vers notre Asterisk (`PhoneNumberAssignmentService.php:504`, `PlatformState.php:81`).
- `static_routing` (booléen) : destination fixe (TelOn), jamais de routage par API (`Provider.php:23-26`, `NumberRoutingService.php:29-54`).
- `providers_companies.config` surcharge clé par clé, au premier niveau : `array_merge(provider, société)`, la société gagne (`AbstractProviderDriver.php:20-26`).
- Ce merge ne vaut que dans les pilotes : `selfhosted` et `static_routing` sont lus sur `providers.config` seul.
- En prod :
  - NeoEditions, EvenMedia, Boris Even : `api_url`, `api_token`, `selfhosted=1` ;
  - Boris : `api_url`, `api_token` ;
  - MediaCall : ses 7 clés ;
  - TelOn : `api_url`, `api_token`, `static_routing=1` ;
  - les 16 `providers_companies` configurés : `api_url`, `api_token` seulement.

**5. `sip_number_format` : lu seulement par `VoxwideService::formatNumber`** (l.105-117 ; défaut `e164_no_plus` ; `e164` → +33…, `local` → 0…, `e164_no_plus` → 33…).
- Il sert à l'enregistrement chez Voxwide, à la création du numéro, à sa restauration et aux nouvelles tentatives tant que `sip_registered=0` (`PhonenumberObserver.php:14-17,34-37`, `CheckSipRegistrations.php:19-22`). La suppression envoie toujours le format sans « + ».
- Le changer n'affecte que les numéros enregistrés ensuite : les numéros déjà enregistrés ne sont pas ré-enregistrés.
- En prod : `e164` (NeoEditions, Boris, EvenMedia, Boris Even), `e164_no_plus` (MediaCall), `local` (TelOn).

**6. Erreurs de routage : `routing_logs`, fiable par couple.**
- Une ligne par tentative (`NumberRoutingService::routeTo`, l.32, 63, 100), avec fournisseur, société, source, `status`, `message`, `attempt`, `job_id`.
- `status` :
  - `success` : l'API a accepté (pour une destination fixe, succès sans appel d'API) ;
  - `error` : refus ou absence de réponse, motif dans `message` ;
  - `exception` : 0 ligne.
- Le job réessaie jusqu'à 5 fois (5/15/30/60/130 s, `RoutePhoneNumber.php:21-22,123-125`) : une ligne `error` est une tentative ratée, pas un échec final. Pour un taux d'échec réel, regrouper par `job_id`, ou compter les numéros dont la dernière tentative est en erreur. `phonenumbers.routing_error` garde la dernière erreur et repasse à vide au succès suivant (0 numéro en erreur aujourd'hui).
- La table n'a pas d'index sur `created_at` ni sur `provider_id` : il faut borner par `id`.
- Prod, 7 derniers jours :

| Couple | Succès | Erreurs |
|---|---|---|
| NeoEditions / Digizenet | 5 768 | 2 |
| NeoEditions / Next Tel | 2 956 | 12 |
| EvenMedia / DigitalCom | 552 | 0 |

- Les 14 erreurs sont des délais cURL dépassés (10 s), chacune suivie d'un succès en moins d'une minute.
- Historique des `error` par mois : 87 505 en mars, 18 599 en juin, 2 265 en octobre, 26 en novembre.

**Non vérifié / pour le propriétaire.**
- La date et la raison du passage de TelOn à `enabled=0` (`updated_at` du 29/11, colonne inconnue).
- Qui a recréé les `sources_providers_companies` le 23/10, et pourquoi.
- Que 27,50 €/h soit le tarif contractuel de Voxnode (seulement constaté dans les données).
- Le sort de la case « Actif », aujourd'hui sans effet.

## 11. Après la revue de la page réelle (tour 1)

Ce qui change par rapport au §6 (détail et raisons : `revues.md`, « Page réelle, tour 1 ») :
- **Colonnes** (densité serrée du kit, 10 colonnes de chiffres, largeurs fixes par `colgroup` et `table-layout: fixed` : la grille ne bouge plus pendant une recherche) :
  Fournisseur | Numéros : Libres (`.d` = « N réservés » s'il y en a), Affichés maintenant, À supprimer, Total, Routage en erreur | Assignations : 7 derniers jours, Maximum affichés, Dernière | Tarif / h | Sources.
- **Libres** exige `sip_registered = 1` (réponse 3 de voxnode118 : l'attribution ne donne que ces numéros). Les non déclarés sont dans la fiche (« et N autres pas encore déclarés sur le serveur SIP »).
- **Affichés maintenant** suit la règle « Affiché » du glossaire (page Numéros) : `real_expires_at` à venir ou nul. Avant, `assigned_at` seul comptait aussi des affichages finis.
- **Maximum affichés** (O1) : plus grand nombre de numéros affichés en même temps sur 7 jours, comparé aux 7 jours d'avant ; par company, par provider (même moment, pas une somme) et pour tout le catalogue. Définition au glossaire. Plausibilité (copie, fenêtre arrêtée au 19/10 19:30) : 0 à 10 par company, pour 14 à 139 libres ; sur la fenêtre réelle (au 1/12), 0 partout, comme les assignations.
- **Réservés** passe sous Libres (`.d`) ; **À supprimer** devient une colonne (O2) ; **Notre serveur** passe sous le nom du provider (« Sur notre serveur », infobulle « Routable sur notre serveur SIP… », rien s'il ne l'est pas) : plus de colonne presque vide ni de total sans unité (D10, N2, O7, A5).
- **Tarif / h** : la rangée provider porte le sien ; une company seulement le sien (« propre »), cellule vide sinon, infobulle « Celui du provider : 28,20 € » (D4, N6). Dessous : « propre », ou « + N sources » si des sources ont leur tarif.
- **Dernière** : la date seule ; « il y a N j » en infobulle (D7). Part sous Libres retirée (N5, O9).
- **Rangée provider** : sommes seulement si deux companies au moins ont un chiffre non nul (O5) ; Sources « différentes » quand ce n'est pas la somme (O6).
- **Début de groupe** : filet `--line-2` au-dessus de chaque provider et de « Sans provider » (D6).
- **Recherche** : ligne « Tout le catalogue » (A3) ; sous-titre « affichés : 2 providers, 11 companies » (O12, A4).
- **Fiches** : un seul titre de section (`ui-dlg-h4`, même écart) ; tableaux sur toute la largeur ; liens Numéros et Dashboard sur une ligne en bas des deux fiches ; « Fiche du provider › » depuis une company (O10) ; sources avec poids « 4 sur 5 » et part « 80,0 % » (O3, A2), tarif appliqué (A6) ; zéros en gris (N9).

## 12. Après la revue de la page réelle (tour 2)

Détail et raisons : `revues.md`, « Page réelle, tour 2 ».
- **Rangée provider** : sommes dès deux companies (O4, D4) ; une seule : cases vides ; aucune : cases vides et « Aucune company » sous le nom. Le vide a un seul sens par rangée provider.
- **Numéros hors colonnes** (N3, O1) : `ended` = `assigned_at IS NOT NULL AND real_expires_at <= maintenant AND will_be_deleted = 0` (13 sur la copie : Next Tel 5, SilissPay 4, Maj Digital 3, Vantage Conseil 1). Fiche company : « · et 5 dont l'affichage est fini, pas encore redevenus libres » sous Affichés maintenant ; infobulle du Total (en-tête : pourquoi Total n'est pas la somme ; case : le détail de la rangée). Le mot « redevenus libres » reste juste quelle que soit la réponse à la question 2 ci-dessous (Libres = `assigned_at IS NULL`).
- **Dernière** : 120 px ; une autre année s'écrit sans l'heure (« 12 mars 2025 »).
- **Fiche company** : faits dans l'ordre du tableau (Libres, Affichés maintenant, À supprimer, Total) ; « Total » comme dans le tableau.
- **Fiche provider** : « Notre serveur : Routable / Non routable » ; « État : Actif / Désactivé » (saisie : « État », interrupteur « Actif »).

## 13. Après la revue de la page réelle (tour 3)

Détail et raisons : `revues.md`, « Page réelle, tour 3 ».
- **Colonnes** (O2, O10) : Fournisseur | Numéros : Libres, Affichés maintenant, Maximum affichés, À supprimer, Total (`.d` = « N autres » : `ended + unregistered`, s'il y en a ; TelOn sous Libres, « 94 TelOn », finition 2), Routage en erreur | Assignations : 7 derniers jours, Dernière | Tarif / h | Sources. Les trois chiffres du stock côte à côte ; « Assignations » ne contient plus que des assignations.
- **Rangée provider** (D2, N1, O3) : mêmes sommes (dès deux companies), écrites en sous-total : `--tx-2`, graisse 400, jamais en rouge. Le rouge reste sur la company et la ligne Total. Recherche qui ne montre qu'une partie de ses companies (N5) : cases vides.
- **Comparaisons** (D1, N2, N3, O4) : tableau = écart en % dessous, valeur d'avant en survol (« 7 jours d'avant : 4 (+75,0 %) ») ; fiche = « 7 les 7 derniers jours · 4 les 7 jours d'avant (+75,0 %) ». Avant = 0 : aucun % nulle part (convention du Dashboard, `variation()` de Dashboard.vue:35).
- **Réservés par source** (O7) : `reserved_by` = `phonenumbers` libres (même règle que Libres) avec `only_source_id`, groupés par source (une requête, `SupplierController::data`).
- **Fiche company** : « Configuration chez X », puis « Sources chez X » (D10) ; Sources : une seule colonne « Part de ses numéros », poids en survol (O1).

## Demandes à voxnode118 (tour 2, par le coordinateur)
1. Confirmer que `assignment_history.start_at` / `end_at` bornent bien l'affichage d'un numéro, et dire ce que vaut une ligne restée sans `end_at` (20 sur la copie, la plus ancienne du 5 mars) : fin réelle, retour sur la ligne libre, ou autre. La page la termine à l'assignation suivante du numéro, sinon à `real_expires_at`, `last_routed_at` ou `deleted_at`.
2. Confirmer que l'attribution choisit un numéro par `assigned_at IS NULL` (et non par `real_expires_at`), pour que « Libres » soit exactement ce qu'elle peut donner.
3. En prod : `COUNT(*) FROM phonenumbers WHERE deleted_at IS NULL AND assigned_at IS NULL AND will_be_deleted = 0 AND sip_registered = 0`, par provider et company (A1).

## Note du coordinateur (nuit du 1er au 2/12)
- Ne contacte jamais voxnode118. Les questions de fonctionnement lui sont posées par le coordinateur, regroupées, et ses réponses seront reportées ici.
- Volumes et plausibilité (données récentes de prod) : lis la copie locale `p118` en lecture seule, en passant DB_DATABASE=p118 en variable d'environnement de la commande seulement (jamais dans .env). Elle contient des numéros d'appelants : n'en recopie aucun dans un fichier.

## Finition, tour 2 (décisions qui changent le plan)
- **Retrait d'un provider d'une company** : refusé tant que le couple a des numéros non supprimés (fiche : liste grisée, « Encore N numéros chez ce provider : ne peut pas être retiré », pas de bouton « Retirer » ; serveur : 422 « EvenMedia ne peut pas être retiré : Optiweb y a encore 10 numéros. »), comme un couple utilisé par une source. Sans le couple, ces numéros ne seraient plus comptés nulle part dans la page (N1, O2).
- **TelOn** : les numéros TelOn non affichés sont écrits sous Libres (« 94 TelOn »), plus dans « N autres » ; partition : Libres + TelOn + Affichés maintenant + À supprimer + autres = Total (O1).
- **Fiche provider, « Ses companies »** : colonnes Dernière et Sources ajoutées (O3).
- **Format des numéros** : un numéro exemple complet (« +33891234567 », « 33891234567 », « 0891234567 ») au lieu de « +3389… » (N3).
- **Création** : couleur cochée par défaut (vert, celle du serveur) ; nouveau provider : rangées api_url et api_token préremplies, valeurs à saisir (N8, N9).
