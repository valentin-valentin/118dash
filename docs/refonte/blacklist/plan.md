# Liste noire : plan de la page

Méthode : CLAUDE.md, « Refonte d'une page : méthode OBLIGATOIRE ». Étapes faites ici : 1 (comprendre) et 2 (plan).

**État, sans rien cacher :**
- **Étape 0** faite au développement (02/12) : `Blacklists.vue` et `BlacklistForm.vue` supprimés, remplacés par `Blacklist.vue`.
- **Revue du plan** : tour 1 fait le 02/12 (utilisateur O1-O15, designer D1-D14), toutes les remarques tranchées dans `revues.md` ; ce plan est à jour de ces décisions. Réponses de voxnode118 intégrées (`voxnode118.md`).

Chiffres relevés sur la base locale le 01/12/2026, en lecture seule. La base locale s'arrête au 09/11/2026 pour `calls`.

---

## 1. Ce que fait vraiment la liste (lu dans le code de voxnode118)

**Un numéro de la liste n'est pas bloqué.** L'ancienne fenêtre de retrait disait « Les prochains appels de ce numéro ne seront plus bloqués » : c'est faux. Voici ce qui arrive à un appelant inscrit :

| Effet | Où (voxnode118) |
|---|---|
| **Prioritaire** : pas d'attente imposée, jamais l'agent IA, servi en tête de file | `Api/PbxCallerController` (`reason: blacklist`), `infra/pbx/bin/pbx-caller-priority`, `Api/PbxAiRouteController` |
| **Transfert vers une marque refusé** | `infra/pbx/bin/pbx-caller-transfer-allowed`, `Api/AiAgentController` (`transfer_allowed = false`), `Agent/PhoneController` (`$transfer_allowed = false`) |
| **L'agent est averti** (`warning_caller`) ; appel agent plafonné à 180 s ; pas de durée minimale imposée | `Agent/PhoneController` l. 550-559 |
| **SMS « URGENT »** à 4 numéros à chaque appel décroché : « Appel du … sur le …, répondu par … (ID call: …) » | `Agent/PhoneController` l. 242-258 |
| **SMS « URGENT : Appel REJETÉ blacklisté »** à 5 numéros quand l'appel arrive sur un numéro inactif (une fois par couple appelant/numéro en 2 min) | `Services/DisabledCalls` |
| `calls.blacklist_id` est rempli au décroché ; `disabled_calls.blacklist_id` est rempli au rejet (depuis le 30/04/2026) | mêmes fichiers, migrations `2026_03_04`, `2026_04_30` |
| **Enregistrements jamais purgés**, si l'appel porte `blacklist_id` ou si l'appelant est inscrit au moment de la purge | `Console/Commands/PurgePbxRecordings` |
| **Ajout automatique** toutes les 5 min depuis Voxwide (`source = note = 'Voxwide'`), sans normaliser le numéro | `Console/Commands/SyncVoxwideBlacklist`, `Kernel.php` l. 49 |
| Liste exposée en API (`GET /api/blacklist`), et proposée au Testeur softphone (10 derniers) | `Api/BlacklistController`, `Api/SoftphoneTesterController` |

Dans 118dash, la liste est aussi utilisée par :
- le cas « Liste noire » d'**À vérifier** (`CallReviewController`) ;
- le filtre `blacklist_id` d'**Appels** (`CallController`, `Calls.vue`) ;
- la pastille « Blacklist » de la fiche d'un appel (`CallDetailPanel.vue`) ;
- le Testeur softphone ;
- les « Clients prioritaires » des réglages du serveur SIP (`SipServerSettings.vue`, l. 1178).

**Conséquence pour la page.** Ajouter ou retirer un numéro change la façon dont ses appels sont traités, dès l'appel suivant. Retirer un numéro a aussi des effets **irréversibles** :
- ses appels passés perdent la marque « Liste noire » (`calls.blacklist_id` : `SET NULL` par la base ; `disabled_calls.blacklist_id` : remis à NULL par `destroy`). Ils sortent d'À vérifier et du filtre d'Appels ;
- ses enregistrements redeviennent purgeables : 180 jours pour les agents, 60 jours pour les transferts.

La fenêtre de confirmation doit le dire (bloc 4). Ce résumé est envoyé à voxnode118 pour confirmation (§ 9, Q0).

## 2. Qui, quand, pour quelle décision

- **Qui** : le propriétaire et les responsables, sur un compte partagé. Ce sont les destinataires des SMS « URGENT ». Les agents n'ont pas accès au panel.
- **Quand** : ce n'est pas une page de pilotage continu, c'est une page d'**action ponctuelle** :
  1. **juste après un SMS « URGENT »** (plusieurs fois par semaine) : qui est ce numéro, pourquoi est-il inscrit, a-t-il appelé souvent, que s'est-il dit (enregistrement) ;
  2. **à la réception d'une liste** d'un partenaire (TelOn, Voxwide) : import en masse. Rythme constaté : 516 ajouts en mars 2026, 1 908 en octobre 2026, 1 ou 2 les autres mois ;
  3. **ponctuellement** : ajouter un numéro repéré (huissier, ligne de test d'un partenaire), corriger une note, retirer un numéro inscrit à tort.
- **Décisions** : inscrire ou non un numéro ; le retirer ; décider quoi faire d'un appel qui vient d'avoir lieu (écouter, rappeler le partenaire). La page doit rendre ces gestes **rapides et sûrs**. Elle n'a pas à piloter.

## 3. Questions, dans l'ordre

1. **Ce numéro est-il inscrit ? Depuis quand, par qui (origine), pourquoi (note) ?** C'est la question n°1, quel que soit le format tapé ou collé : « 06 12 34 56 78 », « +33612345678 », « 33612345678 ».
2. **A-t-il appelé ? Combien de fois, quand pour la dernière fois, et depuis son inscription ?** Avec un accès direct à ses appels (et à leurs enregistrements) dans Appels.
3. **Lesquels des numéros inscrits ont appelé dernièrement ?** C'est le suivi des SMS, vu depuis la liste.
4. **Inscrire un ou plusieurs numéros**, avec leur origine et une note, et voir aussitôt ce qui a été pris, ce qui était déjà inscrit et ce qui est invalide.
5. **Corriger** l'origine ou la note d'un numéro ; **le retirer**, en sachant ce que cela change.
6. **Combien de numéros sont inscrits, et de quelles origines ?**

## 4. Inventaire complet de l'ancienne page (rien ne se perd)

### 4.1 Données affichées
| Donnée | Source | Définition | Ancien affichage | Nouvelle place |
|---|---|---|---|---|
| Total | `GET /data/blacklists/stats` → `Blacklist::count()` | nombre de lignes de `blacklist`, doublons compris | StatCard « Total » | sous-titre du bloc Liste : « N numéros » (selon les filtres) ; total sans filtre dans les pastilles Origine |
| ID | `blacklist.id` | identifiant (utilisé par le filtre `blacklist_id` d'Appels) | colonne « ID » triable | dans la fiche du numéro (fait « N° de fiche ») ; plus en colonne, car personne ne cherche par ID |
| Numéro | `blacklist.phonenumber` (E.164 `+33XXXXXXXXX`) | numéro de l'**appelant** inscrit | colonne brute « +33… » | colonne Numéro, lisible (`formatPhone` de `lib/calls.js` : « 06 12 34 56 78 ») ; le format E.164 est dans l'infobulle et dans la fiche |
| Source | `blacklist.source` (texte libre, ≤ 255) | **qui a fourni le numéro** (glossaire § 5 : « origine ») | colonne « Source » triable + filtre | colonne et pastille **Origine** (§ 6, choix des mots) |
| Note | `blacklist.note` (≤ 255 en base ; le contrôleur valide 1 000 : incohérence, § 10) | motif libre | colonne « Note » | colonne Note |
| Créé le | `blacklist.created_at` | date d'inscription | colonne « Créé le » triable | colonne **Inscrit le** |
| Modifié le | `blacklist.updated_at` | triable dans l'API, jamais affiché | — | dans la fiche (« Modifié le », si différent de l'inscription : 1 ligne sur 2 426) |
| Liste des sources | `GET /data/blacklists/filter-options` | sources distinctes non nulles | options du filtre | pastille Origine, **avec le nombre de numéros** par origine |
| Résultat d'import | réponse de `POST /data/blacklists/bulk-import` | `created`, `already_exists`, `duplicates_in_batch`, `invalid[]` | 4 nombres + liste des lignes invalides | résultat dans la fenêtre Inscrire (bloc 3), même contenu |

### 4.2 Actions
| Action | Ancien chemin | Règles (lues dans `BlacklistController`) | Nouvelle place |
|---|---|---|---|
| Rechercher | champ « Rechercher… » → `search` | `LIKE %…%` sur numéro, source, note. **Ne trouve pas « 06 16… »**, car le numéro est stocké « +33616… » | champ de recherche en tête ; numéro normalisé (§ 7) ; texte cherché dans l'origine et la note |
| Filtrer par source | `FilterSelect` → `source` | égalité stricte | pastille Origine |
| Trier | ID, Numéro, Source, Créé le (API : + updated_at) | défaut : numéro croissant | tri sur toutes les colonnes ; défaut : **Dernier appel**, du plus récent au plus ancien (§ 7) |
| Paginer | 50 par page (API jusqu'à 100) | pagination serveur | gardée, 50 par page, avec le total visible |
| Nouveau | page `/blacklists/create` (Numéro*, Source, Note) | normalisation `PhoneNumber::normalizeFr`, regex `^\+33[1-9]\d{8}$`, unicité (« Ce numéro existe déjà dans la blacklist. ») | fenêtre **Inscrire des numéros** (un ou plusieurs) |
| Import en masse | fenêtre (Numéros*, Source, Note) | séparateurs : saut de ligne, `,`, `;`, tabulation ; guillemets retirés ; dédoublonné ; déjà inscrits ignorés ; ≤ 1 000 000 caractères ; insertion par lots de 500 | même fenêtre que Nouveau : le champ accepte un ou plusieurs numéros |
| Modifier | page `/blacklists/{id}/edit` (Numéro, Source, Note) | mêmes règles que Nouveau, unicité hors lui-même | dans la fiche du numéro (bloc 4) |
| Retirer | icône poubelle → fenêtre « Retirer … de la blacklist ? » → `DELETE /data/blacklists/{id}` | transaction : `disabled_calls.blacklist_id` mis à NULL, puis suppression ; journal `[Blacklist] Numéro retiré` avec l'e-mail de l'utilisateur | bouton dans la fiche, puis fenêtre de confirmation avec les conséquences (bloc 4) |
| Message de réussite | flash « Blacklist créée / modifiée avec succès. » | — | retour visible sans message : la fiche se met à jour ; après une inscription, le résultat s'affiche dans la fenêtre |

### 4.3 Ce qui manque à l'ancienne page pour répondre aux questions
- Q1 : une recherche qui comprend les formats de numéro.
- Q2 et Q3 : **aucune donnée d'appel** n'était affichée. À calculer dans 118dash (§ 5) : appels, dernier appel, appels depuis l'inscription, appels rejetés, et un lien vers ses appels.
- Q5 : les vraies conséquences d'un retrait.
- Q6 : le nombre de numéros par origine.

## 5. Données nouvelles : définition, source, calcul, plausibilité

| Donnée | Définition exacte | Calcul | Plausibilité (base locale) |
|---|---|---|---|
| **Appels** | appels reçus de ce numéro, **depuis toujours**, sur les deux plateformes, tests exclus | `calls` où `caller = blacklist.phonenumber` et `is_test = 0` (`Call::excludeTests`) ; index `calls_caller_index` | 761 appels de **181 numéros** distincts sur 2 421 (806 appels et 186 inscriptions en comptant deux fois les 5 numéros inscrits deux fois ; recompté le 01/12, revue A6). Tous les `caller` sont au format `+33…` (1 804 732 lignes ; 3 325 « anonymous » ; 23 anciens sans « + », 2024) : la jointure exacte suffit. Requête complète (2 426 numéros) en 0,03 s |
| **Dernier appel** | date et heure (Paris) du plus récent de ces appels | `MAX(called_at)` | ex. +33612345678 (TelOn Blacklist, inscrit le 08/10/2026) : 13 appels, dernier le 13/10/2026 |
| **Depuis l'inscription** | appels de ce numéro avec `called_at ≥ blacklist.created_at` | même requête, avec la condition de date | **72 appels, 18 numéros**. 23 de ces appels sont décrochés, dont 16 « TelOn Blacklist » de 638 s en moyenne, au-dessus du plafond de 180 s : **suspect**, voir ci-dessous |
| **Rejetés** (liste et fiche) | appels de ce numéro arrivés sur un numéro inactif, **depuis l'inscription** (liste) ; tous (fiche, séparés avant / après) ; tentatives répétées du même couple appelant/appelé à 5 min au plus comptées une fois (`RejectedCallAnalyzer::RETRY_GAP`, comme Rejetés) | `disabled_calls` où `from = phonenumber`. Pas `blacklist_id` pour compter : la colonne n'existe que depuis le 30/04/2026 et elle est vidée au retrait (voxnode118 la dit exacte depuis sa création) | 51 rejets bruts pour 13 numéros ; 36 depuis l'inscription ; 34 portent `blacklist_id` (tous depuis le 30/04, 0 incohérent avec `from`). Lecture de tous les rejets des inscrits : 43 ms sans index sur `from` |
| **Marqués** (confirmation du retrait) | appels qui perdront la marque au retrait | `calls.blacklist_id = id` + `disabled_calls.blacklist_id = id` | `calls.blacklist_id` : 0 en local (rempli seulement au décroché par un agent humain, voxnode118) ; 34 rejets |

**Chiffre suspect, expliqué avant d'être affiché.**
- En local, `calls.blacklist_id` est vide sur **toutes** les lignes, alors que 18 numéros ont appelé après leur inscription.
- Selon `PhoneController`, ce n'est pas surprenant : jusqu'à la correction de la comparaison des formats, le numéro donné par Voxnode (« 06… ») ne correspondait jamais aux entrées « +33… ». Le commentaire l. 228 le dit.
- **Conséquence** : la page ne s'appuie pas sur `calls.blacklist_id` pour compter. Elle compare `caller` au numéro, ce qui est juste quel que soit l'historique.
- Le plafond de 180 s et les 638 s de moyenne vont dans le même sens : ces appels n'ont pas été reconnus. Question Q3 à voxnode118 pour la prod.

**Doublons.** 2 426 lignes pour 2 421 numéros distincts : 5 numéros sont inscrits deux fois, chaque fois « TelOn VIP » (TelOn) et une note interne (« Huissier Bouygues », « M# »…). Il n'y a pas d'index unique en base : l'unicité n'est vérifiée que par le formulaire.
- La page affiche les deux lignes : c'est la donnée réelle.
- La fiche signale l'autre inscription du même numéro (fait « Aussi inscrit : Internal, Huissier »). C'est un fait, pas un statut.
- Fusion et index demandés à voxnode118 (§ 9, Q4).

**Formes réelles (pire cas pour le prototype).**
- Origine : 15 caractères au plus (« Even Media Test »).
- Note : 42 caractères au plus (« Ligne qu'Even Media utilise pour ses tests ») ; la base en admet 255.
- 2 notes vides ; 0 origine vide.
- Répartition : TelOn 2 408, Internal 14, Even Media Test 1, test 1, Val Test 1, Clients 1. Notes : « TelOn Blacklist » 2 358, « TelOn VIP » 50.
- Voxwide : **0 ligne en local**, alors que la synchronisation tourne toutes les 5 min en prod (Q2).

## 6. Choix des mots (décisions avec raison)
- **Titre « Liste noire »** (et non « Blacklist »), pour un seul mot dans tout le panel :
  - À vérifier dit déjà « Liste noire » (cas, filtre, colonne : `CallReview.vue` l. 37) ;
  - Appels, le menu et la fiche d'un appel disent « Blacklist » ;
  - « Liste noire » est le mot français déjà en usage, pas un terme inventé. L'adresse `/blacklists` reste.
  - Changement du menu et des autres pages : demande au coordinateur (§ 10).
- **« Origine »** au lieu de « Source » : dans ce panel, « Source » désigne la source de trafic (`sources`, filtres du Dashboard). Ici, le champ dit qui a fourni le numéro (TelOn, Voxwide, Internal) ; le glossaire l'appelle déjà « origine » (§ 5).
- **« Inscrit le »** au lieu de « Créé le » : on inscrit un numéro, on ne crée pas une « blacklist ».
- **« Retirer »** (déjà le mot de l'ancienne fenêtre) au lieu de « Supprimer ».
- **« Inscrire des numéros »** pour l'ajout, un ou plusieurs.
- Aucun statut inventé : pas de « actif », « dangereux », « VIP » en pastille. La note reste du texte libre, affichée telle quelle.

## 7. Plan de la page, bloc par bloc (après la revue du plan, 02/12)

Gabarit : `.ui-head`, `.ui-sec`, `.ui-card` > `table.ui-table`, `DetailDialog`, `FilterPills` ; composants génériques créés pour cette page dans le kit : `kit/SearchField.vue`, `kit/Field.vue`, `kit/Pager.vue` (revue D1, D7).

**Hiérarchie des chiffres (revue O5, D3).** Le chiffre principal est compté **depuis l'inscription** : seul un appel arrivé après l'inscription est traité comme « liste noire » (prioritaire, sans transfert, SMS). Les appels d'avant sont souvent la raison de l'inscription, pas un incident. Le total depuis toujours reste visible en petit (« 13 au total »).

### En-tête
- `h1.ui-h1` « Liste noire », `<Head title="Liste noire">`.
- Pas de choix de période : la liste est un état.
- `.ui-head-aside` : bouton principal (noir, le seul de la page) « Inscrire des numéros », « Inscrire » sous 600 px.

### Bloc 1 : chercher et filtrer (Q1, Q6)
- Une rangée : `SearchField` (focus à l'ouverture), puis `FilterPills` (`:duration="false"`) avec **Origine** et **Note** (13 notes en base ; revue O14).
- Recherche (`?q=`) : si le texte est un numéro (`PhoneNumber::normalizeFr`), comparaison exacte ; sinon, chiffres partiels dans le numéro (« 34 56 78 » → `345678`, « 06 16 » → `616`), et texte dans l'origine et la note.
- Numéro exact inscrit : une ligne ; Entrée ouvre sa fiche (D5).

### Bloc 2 : la liste (Q1, Q2, Q3)
- `h2` « Numéros inscrits » ; sous-titre : « 2 426 inscriptions (TelOn 2 408, Internal 14, 4 autres) pour 2 421 numéros · 21 ont appelé depuis leur inscription, dont 4 par des rejets seulement » (finition, tour 1 : N13). La répartition par origine n'apparaît que s'il y a plus d'une origine dans le résultat ; tout suit les filtres. Le total n'est écrit qu'ici (D10).
- Tableau `ui-table pin`, une ligne par inscription, `.r-link` vers la fiche, jamais marquée.

| Colonne | Contenu | Infobulle |
|---|---|---|
| Numéro | « 06 12 34 56 78 », `.lbl` (colonne clé), figée sur téléphone | Numéro de l'appelant inscrit |
| Dernier appel | « 13 oct. 2026 15:34 », plus récent des appels et des rejets depuis l'inscription ; « rejeté · » si c'est un rejet (heure de la **dernière** tentative de la rafale, finition tour 1 : A4) ; « — » sinon (O1). Juste après le numéro (finition tour 1 : O4) : colonne du tri par défaut, lisible sans défiler à 390 px | Appel ou rejet le plus récent depuis l'inscription |
| Rejetés | depuis l'inscription, tentatives répétées à 5 min comptées une fois (O7) ; avant Appels (finition tour 2 : N6, O5) | Appels de ce numéro arrivés sur un numéro inactif depuis son inscription… |
| Appels | depuis l'inscription ; 0 en gris ; juste avant le total depuis toujours (groupe « Au total »), de part et d'autre du filet | Appels reçus de ce numéro depuis son inscription, tests exclus |
| Appels (Au total) | depuis toujours | … avant l'inscription compris, tests exclus ; rejets non compris |
| Inscrit le | « 8 oct. 2026 » | — |
| Origine | texte, colonne étroite (D14) | Qui a fourni le numéro |
| Note | texte coupé à la largeur mesurée de la colonne (sans espace avant « … ») et infobulle (D13, revu aux tours 2 et 3 de la page réelle) | — |

- Tri : toutes les colonnes, le sens s'inverse au second clic. Défaut : Dernier appel, du plus récent au plus ancien ; les numéros sans appel ensuite, par inscription la plus récente.
- Pagination serveur : `kit/ListPager.vue` sous le tableau, dans la carte, comme Appels (finition tour 2 : D2, N2, O3) : « 1–50 sur 2 426 », « 50 par page » (50 ou 100, seuls nombres acceptés par `/data/blacklists`), ‹ › ; masqué quand le résultat tient sur 50 lignes ; `?page=` et `?per_page=` dans l'adresse.
- Tableau écrit à la main (pas ListTable) : ListTable n'a pas de rangée de groupes, et la liste en a besoin (« Depuis l'inscription » / « Au total » distinguent les deux colonnes Appels). Mêmes classes du thème, même défilement que ListTable (fondu, ombre de la colonne figée).
- Pas de ligne Total ni de comparaison J-7 / S-1 : une liste d'inscriptions n'a pas de période.

### Bloc 3 : fenêtre « Inscrire des numéros » (Q4)
- `DetailDialog fit`. Ouverte par le bouton ou par `?inscrire=<numéro>` (pré-rempli).
- Champs (`kit/Field.vue`) : **Numéros** (zone de texte ; exemples de formats en indication : « 06 12 34 56 78 », « +33 6 12 34 56 78 », « 0033612345678 ») ; **Origine** (origines existantes proposées, `datalist`) ; **Note** (255 caractères, la taille de la colonne).
- Sous la zone : « 3 numéros · 1 ligne non reconnue », même règle que le serveur (`lib/phone.js`).
- [Annuler] [Inscrire] (bouton principal), « Inscrire » bloqué tant qu'aucun numéro n'est reconnu ou pendant l'envoi (« Inscription… »). Texte collé, origine ou note changés : Échap, voile, croix ou Annuler demandent « Abandonner les modifications ? » (garde du kit, finition tour 1).
- Résultat, à la place du formulaire, en faits : Inscrits ; Déjà inscrits (un seul numéro : « Voir sa fiche » ; plusieurs : la liste « numéro · origine » et « Copier », finition tour 1 : O6) ; En double ; Non reconnus, avec les lignes et « Copier » (O11). Listes, boutons et valeurs au même x.
- [Fermer] [Inscrire d'autres numéros] (vide Numéros, garde Origine et Note, O9). La liste se recharge.

### Bloc 4 : fiche d'un numéro (Q1, Q2, Q5)
- `DetailDialog`, titre « 06 12 34 56 78 », sous-titre = la note (D9). Ouverte au clic sur une ligne ou par `?numero=0612345678` (forme quelconque, normalisée ; la plus ancienne inscription si le numéro l'est deux fois, O8, D11). Actions en haut : « Modifier », « Retirer ».
- **Faits** (`dl.ui-facts.stack` : libellé au-dessus sous 600 px) : Origine ; Inscrit le ; Modifié le (si différent) ; Numéro international ; ID ; Aussi inscrit (doublon, avec lien vers sa fiche).
- **Ses appels** : titre avec « 13 appels · 13 depuis l'inscription », lien « Tous ses appels › » vers `/calls?caller=%2B33…&period=custom&from=<1er appel>&to=<aujourd'hui>` (O6). Les 10 derniers : Date, Numéro appelé, Agent, Marque, Attente, Avec l'agent (— : non décroché), Transfert, Total ; ▶ devant la durée Avec l'agent et Transfert, comme « Appels de ce numéro » de la fiche d'un appel (finition tour 1 : plus de colonne Écoute). Tableaux dans `ScrollBox` (fondu au téléphone). Rangées regroupées « Depuis l'inscription » / « Avant l'inscription » (O2) ; numéro inscrit deux fois, fiche de la plus récente : « depuis le <1re inscription> » (tour 3 de la page réelle, D6). « Les 10 derniers sur N » sous le tableau quand il ne montre pas tout (tour 3, O2).
- **Ses appels rejetés** : Date, Numéro appelé (dédoublonnés comme Rejetés), 50 au plus.
- **Modifier** : les faits laissent place à Origine et Note ; tableaux masqués (D8). Le numéro ne se modifie pas (O13). [Annuler] [Enregistrer] dans le pied fixe du kit (`DetailDialog #foot`), à droite, avec « ⌘ + Entrée pour enregistrer » à gauche, comme Fournisseurs (finition tour 2 : D3, N3). Saisie changée : Échap, voile, croix ou Annuler ouvrent `ConfirmDialog` « Abandonner les modifications ? » [Annuler] [Abandonner] (rouge), comme Fournisseurs (finition tour 2 : D4, N4).
- **Retirer** : `ConfirmDialog danger` du kit, posée sur la fiche qui reste visible (finition tour 2 : D5, N5 ; remplace D2 du plan, antérieure à la passe commune) :
  - titre : numéro inscrit une seule fois « Retirer le 06 12 34 56 78 de la liste noire ? », bouton « Retirer » ; inscrit deux fois « Retirer l'inscription Internal · M# du 06 00 00 00 03 ? », bouton « Retirer cette inscription » (finition tour 2 : O1). Numéro et « ? » insécables.
  - numéro inscrit une seule fois : « Ses prochains appels ne seront plus prioritaires et pourront être transférés à une marque ; plus d'alerte SMS. » ; « Ses N appels ne seront plus trouvés par le filtre Liste noire d'Appels. » ; si N > 0, « Ses N appels décrochés marqués Liste noire sortiront d'À vérifier. » ; « Ses enregistrements pourront être supprimés par la purge habituelle. »
  - numéro inscrit deux fois : « Le numéro reste inscrit par l'autre inscription (TelOn · TelOn VIP) : ses prochains appels restent traités comme aujourd'hui. » et, si cette inscription a marqué des appels décrochés, « Ses N appels décrochés marqués Liste noire par cette inscription sortiront d'À vérifier. »
  - erreur : Notice dans la confirmation ; pendant le retrait, boutons inactifs (« Retrait… »).
  - Après : « 06 12 34 56 78 n'est plus sur la liste noire. » (inscrit deux fois : « Cette inscription du … est retirée. »), [Fermer] [L'inscrire à nouveau] dans le pied fixe.
- **Inscrire** : [Annuler] [Inscrire] dans le pied fixe, « ⌘ + Entrée pour inscrire » ; résultat : [Fermer] [Inscrire d'autres numéros] dans le pied ; listes « Déjà inscrits » et « Non reconnus » copiées par `kit/CopyButton` (finition tour 2 : D7) ; infobulle de « Déjà inscrits » : origine et note inchangées (O6).

### Téléphone (390 px)
- Recherche et pastilles sur une rangée qui défile, bouton « Inscrire » court.
- Le tableau défile dans sa carte, Numéro figé (`.pin`) ; Appels et Dernier appel juste après.
- Les fenêtres gardent une marge de 12 × 8 px (DetailDialog), elles ne passent pas en plein écran.

## 8. Parcours entre pages, ce qui est regroupé ou redirigé

**D'où on arrive :**
- **SMS « URGENT »** (ID d'appel) → recherche de la barre du haut → `/calls/{id}`. La fiche d'un appel montre « Blacklist » : elle doit mener à `/blacklists?numero=…` (demande au coordinateur, chantier Appels).
- **À vérifier**, cas Liste noire : la fenêtre d'un appel affiche « Sur liste noire depuis le … : note ». Elle doit mener à la fiche (même demande, chantier À vérifier).
- **Fiche d'un appel** d'un appelant non inscrit : action « Inscrire sur la liste noire » → `/blacklists?inscrire=<caller>`. Aujourd'hui, il faut recopier le numéro à la main (demande, chantier Appels).
- **Menu** : groupe Appels, entrée « Liste noire » (architecture.md, menu cible).

**Où on va :**
- `/calls?caller=%2B33…&period=custom&from=<1er appel>&to=<aujourd'hui>` (tous ses appels ; la page Appels s'ouvre sinon sur « aujourd'hui ») ;
- `/calls/{id}` (un appel) ;
- pas de lien « Appels marqués Liste noire » : la marque n'existe qu'au décroché par un agent humain (voxnode118, Q3), le lien montrerait une partie des appels seulement.

**Redirections et données (routes/web.php, fait le 02/12) :**
- `GET /blacklists/create` → `/blacklists?inscrire=` ;
- `GET /blacklists/{id}/edit` → `/blacklists?numero=<numéro sans +>` (fiche ouverte) ;
- `POST /blacklists` et `PUT /blacklists/{id}` (formulaires Inertia) : retirés, remplacés par `POST /data/blacklists` (un ou plusieurs numéros, règles de l'ancien import) et `PATCH /data/blacklists/{id}` (Origine, Note). `DELETE /data/blacklists/{id}` gardé. `POST /data/blacklists/bulk-import` retiré (même rôle que `POST /data/blacklists`).
- `GET /data/blacklists` : la liste filtrée, triée, paginée, avec par ligne `calls_total`, `calls_since`, `rejected_since`, `last_at`, `last_kind`, et en tête `total`, `active`, `origins`, les options Origine et Note, et pour un numéro non inscrit cherché : `searched`, `searched_calls`.
- `GET /data/blacklists/{id}` : la fiche (faits, doublon, compteurs, 10 derniers appels, rejets, appels marqués).
- `/data/blacklists/stats` et `/filter-options` retirés (grep du 02/12 : aucune autre page ne les lit).
- **Glossaire de l'assistant** (`resources/assistant/glossaire.md` § 5) : effets réels de la liste, définitions d'Appels, Rejetés et Dernier appel depuis l'inscription.

## 9. Demandes à voxnode118

Envoyées le 01/12/2026 à la session `voxnode118-6e`. Réponse attendue dans la session principale (un sous-agent ne reçoit pas les réponses).

- **Q0** : confirmer le résumé du § 1 (non bloqué ; prioritaire ; sans transfert ; plafond de 180 s ; avertissement agent ; SMS ; enregistrements gardés). Ce sont les textes de la confirmation de retrait.
- **Q1** : à quoi sert la liste, en mots du métier ? Qui sont ces numéros (contrôleurs de TelOn, huissiers…) ? Différence entre les notes « TelOn VIP » (50) et « TelOn Blacklist » (2 358) ?
- **Q2** : en prod, le nombre de lignes par origine. Le sync Voxwide ajoute-t-il encore des numéros, et dans quel format ? Il insère sans normaliser : un « 06… » ou un « 33… » ne serait pas reconnu par la recherche normalisée ni par la jointure sur `calls.caller`. **Demande** : normaliser en `+33…` dans `SyncVoxwideBlacklist`, et corriger les lignes existantes.
- **Q3** : en prod, `calls.blacklist_id` est-il rempli sur les deux plateformes, et depuis quand ? En local, il ne l'est sur aucune ligne.
- **Q4** : **demande** de fusionner les 5 doublons, puis d'ajouter un index unique sur `blacklist.phonenumber`. Cela touche les migrations de voxnode118, qui possède la table. Il faut aussi aligner la longueur de `note` (255 en base, 1 000 accepté par 118dash).
- **Q5** : **demande** d'un index sur `disabled_calls.from`, pour compter les rejets d'un numéro (fiche). Sans lui, il faut lire toute la table, soit 120 000 lignes en local.
- **Q6** : les listes de destinataires des SMS sont codées en dur et différentes (4 dans `PhoneController`, 5 dans `DisabledCalls`). Est-ce voulu ? Hors de cette page, signalé seulement.

Sans réponse, la page avance avec les calculs du § 5, qui ne dépendent d'aucune de ces réponses. Seuls dépendent d'elles le lien « Appels marqués Liste noire » (Q3) et les textes de la confirmation (Q0).

## 10. Demandes au coordinateur

À jour dans `revues.md`, section « Demandes au coordinateur » (menu, `config/ui.php`, bouton principal et `dl.facts` dans theme.css, nombre par option de FilterPills, chantiers Appels, À vérifier et Service).

## 11. Revue du plan

Tour 1 (02/12) : utilisateur et designer, tranchés dans `revues.md`. voxnode118 a répondu à Q0-Q6 (`voxnode118.md`) :
- Q0 confirmé (non bloqué ; prioritaire ; jamais l'agent IA ; sans transfert ; 180 s ; SMS au décroché et au rejet ; enregistrements gardés) : textes de la confirmation validés.
- Q1 : « VIP » = contrôleurs ou huissiers connus de TelOn, **déduction** à confirmer par le propriétaire (point ouvert).
- Q2 : prod 2 428 lignes, toutes en +33 ; Voxwide 0 ligne (synchro jamais active, cause non vérifiée).
- Q3 : `calls.blacklist_id` rempli seulement au décroché par un agent humain : la page compte par `caller`, comme prévu. Le lien « Appels marqués Liste noire » n'est **pas** mis : il ne montrerait qu'une partie des appels.
- Q4 : fusion des doublons et index unique : proposition au propriétaire, rien n'est fait. La page affiche les doublons tels quels.
- Q5 : pas d'index sur `from` ; non bloquant (43 ms).
- Q6 : 5e destinataire des SMS de rejet = le numéro « testeur » ; question au propriétaire.

## 12. États (revue D6)

| Où | Chargement | Vide | Erreur | Envoi | Réussite |
|---|---|---|---|---|---|
| Liste | 10 lignes `ui-sk`, une barre par case, rangées de 38 px ; rechargement : `.ui-dim` | « Aucun numéro avec ces filtres. » ; numéro valide non inscrit : « 06 12 34 56 78 n'est pas inscrit. » + « L'inscrire » + « Ses N appels › » ; base vide : « Aucun numéro inscrit. » | `Notice` « Impossible de charger la liste. » + « Réessayer » (réponse du serveur en infobulle) ; rechargement en échec : la liste reste, `Notice` « Impossible de recharger la liste. » + « Réessayer » au-dessus | — | — |
| Inscrire | — | « Inscrire » bloqué tant qu'aucun numéro n'est reconnu | `Notice` « Impossible d'inscrire ces numéros. » au-dessus des boutons (et erreurs de champ sous le champ) | « Inscription… », bouton bloqué | faits du résultat à la place du formulaire |
| Fiche | squelette des faits et des appels | « Aucun appel de ce numéro. » ; « Aucun appel rejeté. » | `Notice` « Impossible de charger cette fiche. » + « Réessayer » | — | — |
| Modifier | — | — | erreurs sous le champ ; `Notice` « Impossible d'enregistrer. » | « Enregistrement… » | retour aux faits mis à jour, liste rechargée |
| Retirer | — | — | `Notice` « Impossible de retirer ce numéro. » | « Retrait… » | « 06 12 34 56 78 n'est plus sur la liste noire. » + « L'inscrire à nouveau », liste rechargée |


## Réponses de voxnode118
Les réponses aux questions de la page sont dans docs/refonte/blacklist/voxnode118.md. Elles sont à intégrer : la liste ne bloque pas les appels, elle les rend prioritaires et surveillés.

## Note du coordinateur (nuit du 1er au 2/12)
- Ne contacte jamais voxnode118. Les questions de fonctionnement lui sont posées par le coordinateur, regroupées, et ses réponses seront reportées ici.
- Volumes et plausibilité (données récentes de prod) : lis la copie locale `p118` en lecture seule, en passant DB_DATABASE=p118 en variable d'environnement de la commande seulement (jamais dans .env). Elle contient des numéros d'appelants : n'en recopie aucun dans un fichier.
