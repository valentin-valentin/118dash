# Assistant : revues

## Revue du plan, tour 1 (01/12/2026)

**Qui** : trois agents neufs, sans le raisonnement de l'auteur, avec `plan.md`, les questions de la page et la grille : utilisateur qui pilote le centre (O1-O13), designer produit niveau Stripe (D1-D16), analyste chiffres (A1-A16). voxnode118 non consulté (consigne du coordinateur) : ses questions sont au § 12 du plan (V1-V4).

**Bilan** : 2 bloquantes, 28 importantes, 15 mineures (45 remarques). Toutes acceptées et reportées dans `plan.md`, sauf D4 (rejeté en partie, deux points). **Bloquantes restantes : 0. Importantes restantes : 0.** Le prototype reste soumis à C1 et C2 (O10), conditions écrites en tête du plan. Un tour 2 sur la nouvelle version est à faire.

Vérifications faites pendant ce tour (lecture seule, aucun fichier de code modifié) :
- `StatsAssistant.php` l. 25 (`PRICES`), l. 35 (`timeout` 600, `maxRetries` 2), l. 47 (`maxTokens` 32000), l. 48 (cache `ttl 1h`), l. 73-77 (seules fins traitées : `refusal`, `tool_use`), l. 158 (session `+00:00`) ; `AssistantController.php` l. 23 (`STALE_AFTER` 15 min), l. 75 et 89 (`Cache::has` puis `Cache::put`), l. 156 (`json_encode` sans `JSON_UNESCAPED_SLASHES`), l. 190-230 (`displayItems`, `parseResult`) ; `Assistant.vue` l. 56 (`after=999999`) ; `config/app.php` (`timezone` UTC) ; glossaire l. 19-20 ; `TextArea.vue` (`rows` fixe, `spellcheck="false"`, `resize: vertical`) ; `BrandRequests.vue` l. 1105 (`input.ui-input`), l. 1130 (`.rq-new`), l. 1174 (`.rq-back` ArrowLeft) ; `Calls.vue` l. 753 (règle `typing`) ; `kit/keys.js` (pile seulement, pas de règle sur les champs) ; `theme.css` l. 314, 331, 386 (`.ui-split` 400/360 px, sans variable).
- **Recherche (O2, A8)** : échange construit à la main, passé dans `displayItems` par réflexion (tinker, sans écriture). Résultat : « Paris » trouvé dans `messages` brut 1 / visible 0 ; « text » 1 / 0 ; « calls » 1 / 0 ; « 30/11 » brut 0 / visible 1 (barre échappée « \/ ») ; « appel » 1 / 1. Confirme le bruit et le défaut d'échappement relevés.

### Utilisateur

| # | Gravité | Remarque | Décision | Raison / modification |
|---|---|---|---|---|
| O1 | bloquante | heures des résultats en UTC sans le dire | **acceptée** | § 8 bloc 2 « Heures des résultats » : colonnes de type `TIMESTAMP` (connu par `getColumnMeta`, C3) gardées brutes avec « (UTC) » dans l'en-tête et infobulle. Conversion à l'affichage rejetée parmi les deux options : la détection par format ne distingue pas une colonne déjà convertie (`CONVERT_TZ`) et doublerait le décalage ; la valeur brute reste cohérente avec les bornes UTC du SQL affiché. Prompt C8 : heures lisibles rendues en heure de Paris. V4 à voxnode118. État `resultat-heures`. |
| O2 | bloquante | recherche `messages LIKE` bruitée | **acceptée** | § 7 : recherche sur le texte visible (`displayItems` : questions sans préfixe, réponses, textes intermédiaires, objets) + auteurs, sans SQL, réflexion ni clés ; filtre PHP tant que la table est petite. Vérifiée : « Paris » ne sort plus (voir ci-dessus). |
| O3 | importante | Q6 promet auteur et date | **acceptée** | la recherche porte aussi sur le nom des auteurs ; Q6 réécrite : par un mot ou l'auteur ; la date se lit sur la rangée, triée par dernière activité (pas de filtre de date). |
| O4 | importante | « 3,2 s » = somme SQL trompeuse | **acceptée** | somme des `ms` retirée. Ligne « 4 requêtes · réponse en 1:52 » d'après `turns` (envoi → fin) ; sans `turns`, « 4 requêtes » seul. Durée par requête gardée. |
| O5 | importante | coût sans libellé ; date de barre ambiguë | **acceptée** | « coût estimé 0,42 $ ». La barre ne porte plus de date : l'auteur et l'heure sont au-dessus de chaque question ; la rangée montre la dernière activité, nommée en infobulle. |
| O6 | importante | textes intermédiaires repliés | **acceptée (les deux options)** | textes intermédiaires visibles en `--tx-2` entre la question et les étapes ; seules les requêtes sont repliées. C8 : toute réserve reprise dans la réponse finale. |
| O7 | importante | Q3 non garantie | **acceptée** | C8 : première ligne = chiffre, période en dates de Paris incluses, périmètre ; puis définition du glossaire ; puis détail ; puis lien. Le prompt actuel dit déjà « la réponse d'abord » et « préciser période et périmètre », sans forme imposée. |
| O8 | importante | « Nouvelle question » ambigu | **acceptée** | « Nouvelle conversation », bouton secondaire, touche N, absent quand rien n'est ouvert. |
| O9 | importante | Q7 « cette réponse » contre coût de conversation | **acceptée (reformulation)** | Q7 devient « combien a coûté cette conversation ? ». Le coût par réponse n'est pas affiché (voir D4). Total du mois : question au propriétaire (§ 13), rien d'inventé. |
| O10 | importante | aucune donnée réelle | **acceptée** | C1 devient la condition d'entrée du prototype, écrite en tête du plan avec la liste des relevés à faire. Cet agent ne peut pas générer de conversations (pas d'écriture en base, pas d'appel à l'API, `assistant_ro` refusé) : C1 et C2 reviennent au coordinateur. Le plan reste prêt pour le développement des corrections serveur (C3-C8), qui ne dépendent pas des volumes. |
| O11 | mineure | « 1 en erreur » en rouge alarme | **acceptée** | « dont 1 en erreur » en `--tx-3`, « erreur » de la rangée en `--tx-2` ; rouge réservé à l'échec de la réponse. |
| O12 | mineure | N et / tapés dans le champ | **acceptée** | § 8 « Clavier et focus » : touches à un caractère inactives dans un champ. Correction de la citation : la règle est dans `Calls.vue` l. 753 (`typing`), pas dans `kit/keys.js` (pile de priorité seulement). |
| O13 | mineure | lien ouvert pendant un traitement | **acceptée** | état `lien-pendant-traitement` ; le retour reprend le suivi avec `after=0` (A10). Les liens relatifs restent dans le même onglet. |

### Designer produit

| # | Gravité | Remarque | Décision | Raison / modification |
|---|---|---|---|---|
| D1 | importante | deux boutons principaux | **acceptée** | « Envoyer » seul bouton principal (fond `--acc`) ; « Nouvelle conversation » en `.ui-btn`, masqué dans `nouvelle`. |
| D2 | importante | modèle clavier contradictoire | **acceptée** | § 8 « Clavier et focus » : Échap quitte le champ, N et / hors champ, ↑/↓ seulement sur une rangée focalisée, `ShortcutSheet`, état `raccourcis`. ⌘/Ctrl+K et combinaison pour N rejetés : Échap puis / ou N suffit, et une combinaison à modificateur peut entrer en conflit avec le navigateur ou une palette ; une règle de moins. |
| D3 | importante | auteur par question | **acceptée** | condition de la page : `turns[].user_id` (C3) ; « Valentin · 14:05 » au-dessus de chaque question ; rien avant C3 ; la barre garde titre et coût. |
| D4 | importante | coût sous-estimé, infobulle fausse, coût par échange | **acceptée en partie** | Accepté : infobulle exacte (« Estimé d'après les jetons et le tarif du modèle. Questions abouties seulement. »), libellé « coût estimé », C3 et C6 écrits comme conditions d'exactitude. **Rejeté** : (1) masquer le coût tant que C3/C6 ne sont pas faits : ce serait retirer la seule indication de dépense que l'ancienne page donnait (mémoire « Bien décider, sans régression ») ; le libellé et l'infobulle disent ce qu'il vaut. (2) coût de chaque échange dans la ligne des étapes : dans une conversation d'une seule question, il répète le total de la barre (grille, « aucun chiffre répété ») ; la décision d'« Arrêter » se prend en direct sur le temps écoulé et le nombre de requêtes ; Q7 porte sur la conversation (O9). `turns` garde le coût par question, ce qui permet de l'afficher plus tard sans nouveau stockage si le besoin apparaît. |
| D5 | importante | durée = somme SQL | **acceptée** | voir O4 ; format `clock` de Live ; rien sans `turns`. |
| D6 | importante | repli brutal, doublon de la requête en cours | **acceptée** | étapes repliées aussi pendant le traitement ; la ligne repliée sert d'avancement en direct ; jamais de repli automatique de ce que l'utilisateur a ouvert. |
| D7 | importante | tableaux à l'étroit, défilements imbriqués | **acceptée** | texte limité à 72ch, tableaux sur toute la largeur du volet ; volet liste à 320 px par une variable `--split-l` (C7) ; tableaux Markdown sans hauteur limitée (un seul défilement vertical) ; captures `conversation` et `etapes-ouvertes` à 1 280 avec 12 colonnes. Volet repliable rejeté : la variable suffit, une commande de plus pour un gain faible. |
| D8 | importante | forme de la réponse non spécifiée | **acceptée** | voir O7 ; aucune règle côté page. |
| D9 | importante | états manquants | **acceptée** | ajoutés : `introuvable`, `suivi-perdu`, `en-cours-autre`, `liste-en-cours`, `plus-anciennes-chargement`, `recherche-chargement`, `raccourcis`, `telephone-saisie` (+ `liste-mise-a-jour`, `resultat-heures`, `resultat-coupe`, `arret-en-cours`, `conversation-trop-longue`, `liens`, `lien-pendant-traitement`). TextArea 4 lignes au plus sur téléphone. « Coût indisponible » sans état : le coût vaut au moins 0,00 $ dès la création (colonne non nulle), donc ce cas n'existe pas. |
| D10 | importante | écarts au gabarit de Marques | **acceptée** | § 8 « Composants, rôle par rôle » : kit-unification n'a tranché que le bouton principal ; recherche `input.ui-input` et retour ArrowLeft comme Marques ; TextArea complété par C7 (hauteur qui suit, correcteur) ; « Copier le lien » en `.ui-btn` avec texte visible. |
| D11 | mineure | saut de la saisie au premier envoi ; limites invisibles | **acceptée** | saisie en bas dans tous les états ; limites réglées par C2 et C8. |
| D12 | mineure | deux chemins pour renvoyer | **acceptée** | Notice d'envoi sans action ; « Reposer la question » remet le texte dans le champ sans l'envoyer. |
| D13 | mineure | titres Markdown en ui-h2 ; question et SQL même fond | **acceptée** | titres 14 px 600 ; question `--bg-muted` ; SQL `--bg-sub` avec cadre `--line` ; vérification en sombre à l'étape 5. |
| D14 | mineure | dépliage inventé | **acceptée** | aucune page refaite n'a de dépliage générique (`.more-f` d'Appels bascule un panneau) : composant créé dans le kit et documenté (C7). |
| D15 | mineure | liens absolus et injectés | **acceptée** | § 9 : relatifs en liste blanche des pages du panel, même onglet ; absolus en nouvel onglet `noopener noreferrer` ; le reste en texte. |
| D16 | mineure | réordonnancement sous le focus | **acceptée** | pas de réordonnancement en direct ; lien « 1 conversation mise à jour » (`.rq-new`). |

### Analyste

| # | Gravité | Remarque | Décision | Raison / modification |
|---|---|---|---|---|
| A1 | importante | « Coût facturé » faux | **acceptée** | « coût estimé » ; infobulle exacte (§ 9). |
| A2 | importante | cache 1 h au tarif 5 min | **acceptée** | C6 : séparer les écritures de cache par durée d'après l'usage renvoyé par l'API ; multiplicateur 1 h à vérifier avant affichage exact. Le libellé « estimé » couvre l'écart d'ici là. |
| A3 | importante | dates UTC lues comme locales | **acceptée** | F14 ; C3 : ISO 8601 avec fuseau ; formatage `Europe/Paris`. |
| A4 | importante | verrou non atomique | **acceptée** | F15 ; C3 `Cache::add` ; bouton désactivé dès le clic (bloc 3). |
| A5 | importante | seuil de 15 min trop court | **acceptée** | F17 ; seuil 35 min dérivé de la plus longue étape (3 × 600 s + marge), même règle dans `ask()`, `show()`, `run()` et la liste. Ce n'est pas un seuil métier mais une borne technique calculée. |
| A6 | importante | arrêt laissant un `tool_use` ouvert | **acceptée** | C5 réécrit : `tool_result` « Arrêté par l'utilisateur. », échange et coût enregistrés, événement « arrêtée », bouton « Arrêt… » ; l'appel à Claude déjà parti est dit non interrompu. |
| A7 | importante | fins de boucle non traitées | **acceptée** | F16 ; messages explicites ; état `conversation-trop-longue`. |
| A8 | importante | recherche sur contenu invisible, échappements, jokers | **acceptée** | voir O2 ; comparaison sur texte décodé (règle « 30/11 » vérifiée), pas de `LIKE` donc pas de jokers. |
| A9 | importante | « 200 premières lignes sur N » faux ; tableau plus large que ce que Claude a lu | **acceptée** | mention « {lignes affichées} premières lignes sur {row_count} » ; F18 et mention « Résultat trop long : Claude n'en a lu qu'une partie. » ; résultat affiché gardé dans `turns` (C3). |
| A10 | importante | `after=999999` perd les requêtes faites | **acceptée** | § 4.2 corrigé : reprise `after=0`. |
| A11 | mineure | somme des ms ; définition de `ms` | **acceptée** | voir O4 ; § 4.1 et § 5 : `ms` compte connexion et `SET`. |
| A12 | mineure | deux dates ; `updated_at` immobile pendant une question | **acceptée** | rangée = dernière activité, nommée ; `updated_at` mis à jour à l'envoi (C3) ; barre sans date. |
| A13 | mineure | Q7 non réglée | **acceptée** | voir O9. |
| A14 | mineure | « Réessayer » crée des doublons | **acceptée** | `client_id` d'envoi reconnu par `Cache::add` ; relecture de la conversation avant tout renvoi. |
| A15 | mineure | imprécisions (123, DECIMAL, « n'existe plus », auteur null, coût nul) | **acceptée** | (a) 123 caractères ; (b) règle numérique sur le contenu ; (c) « Conversation introuvable. » ; (d) « — » ; (e) « 0,00 $ ». |
| A16 | mineure | AUTO_INCREMENT, F7/V2, routes, fuseau SYSTEM | **acceptée** | (a) « au moins un identifiant consommé » ; (b) `presence_events` ajouté à F7 ; (c) C8 : liste des pages, routes et paramètres ; (d) C2 : vérifier `@@system_time_zone` en prod, et V4 à voxnode118. |

**Décision du tour** : plan modifié sur tous les points acceptés. Reste à faire avant le prototype : tour 2 (agents neufs + voxnode118 via le coordinateur), C1, C2.

## Prototype dans l'application (étapes 3 et 4, 01/12/2026)

**Qui** : l'agent de développement de la page, seul (relecture de ses propres captures). **Ce n'est pas une revue externe** : la revue par agents neufs et par voxnode118 (étape 3) reste à faire sur ces captures.

### Ce qui est fait
- **Table rase** : l'ancien `Assistant.vue` (427 lignes) est supprimé ; nouvelle page écrite avec le kit (`SearchField`, `TextArea`, `Btn`, `.ui-btn`, `Notice`, `ScrollBox`, `CopyButton`, `ShortcutSheet`, `.ui-split`, `.ui-bar`, `.ui-table`, `.ui-tbox`, `.ui-now`, `.r-sel`). Aucun Tailwind gris.
- **Serveur (C3, C4, C5, C6 en partie, C8)** :
  - colonne `turns` (JSON, une entrée par question : auteur, envoi, fin, statut `done|error|stopped`, coût, modèle, erreur, résultats affichés). Ajoutée en dev (`ALTER TABLE`), écrite dans `docs/assistant_conversations.sql` ;
  - verrou par `Cache::add` ; `client_id` d'envoi (un renvoi rend la même conversation et le même traitement : vérifié, voir plus bas) ;
  - une seule règle « traitement arrêté » (35 min sans étape) dans `ask()`, `show()`, `run()` et le drapeau `running` de la liste ; une entrée `turns` restée « en cours » d'un processus mort est retirée au prochain envoi ;
  - échange toujours refermé (chaque `tool_use` reçoit un `tool_result`) et enregistré avec son coût, même en erreur ou à l'arrêt ; une question posée après une question sans réponse est ajoutée au dernier message de l'utilisateur (pas deux messages de suite) ;
  - fins anormales dites : `max_tokens` « Réponse coupée : trop longue. », `model_context_window_exceeded` ou 400 « too long » « Conversation trop longue : commencer une nouvelle conversation. » (code `too_long`), `pause_turn`, refus, 25 étapes ;
  - résultats gardés tels que vus en direct (colonnes, lignes, `row_count`, `ms`, `truncated`, `cut` = coupé pour Claude, `utc` par colonne) ; échanges anciens relus depuis le texte rendu à Claude (« Résultat non gardé » s'il est illisible) ;
  - colonnes en UTC : `TIMESTAMP`, ou `DATETIME` d'une table de la base (V4 : les quatre DATETIME de la base sont en UTC) ; une expression (`CONVERT_TZ`, `DATE_ADD`) n'est pas marquée ;
  - dates ISO 8601 avec fuseau ; `updated_at` mis à jour à l'envoi ; heure du serveur (`at`, ms) dans chaque événement, `started_at` et `now` dans `run()` ;
  - « Arrêter » : `POST /data/assistant/runs/{runId}/stop`, drapeau lu avant chaque appel à Claude et chaque requête ;
  - coût : écritures du cache séparées 5 min (5 $/M) et 1 h (8 $/M = 2 × l'entrée, grille publique de Claude Opus 5.5 : 4 $ entrée, 0,20 $ lecture, 20 $ sortie) d'après `usage.cacheCreation` ;
  - recherche § 7 : texte visible (questions sans préfixe, textes de Claude, objets des requêtes), titre, créateur et auteurs des questions, sans casse ni accents, sans `LIKE` ; pagination par 100 (`before=<iso>,<id>`) avec total ;
  - prompt (C8) : forme de la réponse (chiffre, période en dates de Paris incluses, périmètre ; définition ; détail ; lien), réserves reprises, heures lisibles en heure de Paris, renvoi vers Service pour ce qui ne se calcule pas en SQL (V3), liste des pages du panel (`StatsAssistant::PAGES`, seule liste : elle sert aussi de liste blanche des liens de la page).
- **Page** : volets 320 px / conversation, liste avec recherche serveur (250 ms, `?q=`), compte, rangées sur deux lignes, « en cours », « N conversations mises à jour » (relecture toutes les 20 s, la liste ne bouge pas), « Plus anciennes » ; conversation à l'adresse `?c=` ; « Nouvelle conversation » (N) ; question, auteur et heure, textes intermédiaires en `--tx-2`, ligne des étapes repliée qui sert d'avancement (« 2 requêtes · requête 3 : <objet> · 2:47 ») avec « Arrêter », requêtes dépliables (SQL, résultat 320 px au plus, en-tête fixe, colonnes numériques à droite, valeurs brutes, « (UTC) », « 200 premières lignes sur 3 462 », « Résultat trop long : Claude n'en a lu qu'une partie. »), réponse Markdown (tableaux `.ui-table` dans `ScrollBox`, liens filtrés), copie de la réponse, du SQL, du tableau (tabulations), du lien ; erreurs en `Notice` (« Reposer la question », « Nouvelle conversation », « Réessayer ») ; saisie collée en bas, 2 à 10 lignes (4 sur téléphone), Entrée / Maj+Entrée, compteur au-delà de 8 000, « Réponse en cours » ; suivi repris avec `after=0` à l'ouverture ; défilement qui ne ramène pas en bas l'utilisateur qui lit (« Aller à la fin »).
- **États déclarés** : 35 états (tous ceux du § 10 sauf `lien-pendant-traitement`, voir points ouverts), `telephone-*` à 390 px, fenêtre `touches` (`data-shot`).

### Vérifications faites (avec leur preuve)
- `npm run ui:check -- /assistant` : **zéro ✗** (dernier passage). Un passage intermédiaire a donné 2 ✗ « Execution context was destroyed » (rechargement de Vite pendant que d'autres chantiers écrivaient) ; repassé sans changement : 0 ✗.
- **Logique serveur sans l'API** (tinker, transaction annulée) : `close()` ajoute « Arrêté par l'utilisateur. » à la requête non exécutée ; `exchanges()` range textes, requêtes, résultats gardés, réponse, auteur ; recherche : « 30/11 » 1, « compter » 1, « COMPTÉ » 1 (accents), « paris » 0 (préfixe de date exclu), « Admin » 1 (auteur) ; deuxième envoi avec le même `client_id` → même `conversation_id` et `run_id` ; coût 1 000 entrée + 2 000 écriture 1 h + 500 sortie = **0,03 $** (4 000 + 16 000 + 10 000 / 10⁶) ; `cost_all` vrai.
- **Envoi réel dans le navigateur** (dev, sans appel à l'API : la connexion `assistant_ro` est refusée avant) : la conversation est créée, l'adresse devient `?c=13`, la question s'affiche avec l'auteur et l'heure, l'erreur arrive par le suivi et s'affiche en `Notice` avec « Reposer la question », la rangée apparaît en tête de liste ; l'entrée `turns` est enregistrée (`status: error`, `cost_usd: 0`, message). Conversation de test supprimée ensuite.
- **Pas d'appel réel à Claude** : aucune réponse de bout en bout n'a été obtenue (C1, C2). Les fins `max_tokens`, `pause_turn`, contexte dépassé et l'arrêt sont vérifiés par lecture du code, pas en vrai.

### Données des captures
La base de dev n'a aucune conversation et `assistant_ro` y est refusé. Les états utilisent des conversations **construites** (`resources/js/lib/assistantFixtures.js`, chargé seulement en développement), mais **les requêtes et leurs résultats sont réels** : exécutés sur la base de dev le 01/12 (`assistantFixtures.json`), semaine du lundi 13 au dimanche 19 octobre 2026 (dernière semaine complète de la copie). Plausibilité : 13 899 décrochés sur 19 771 appels, Madagascar 61,7 %, Lamia 36,1 % ; vendredi 17 et samedi 18 presque vides dans la copie (65 appels le samedi) : c'est un trou de la copie de dev, et la réponse construite le dit en réserve. Le texte des réponses est écrit d'après ces résultats.

### Relecture des captures (r1, pleine résolution), mesures et corrections
Captures : `ui:shots` (1440, 1280, 390 ; clair) + `ui:tiles` (1 544 tuiles). **Le sombre n'est pas appliqué par `ui:shots`** : la page n'est pas dans `config/ui.php` (demande au coordinateur). Le sombre a été relu sur des captures faites en posant la classe `dark` à la main (états `conversation`, `etapes-ouvertes`, `en-cours-autre`) : contrastes du SQL (`--bg-sub` sur `--bg`), des en-têtes et des zéros lisibles. À refaire avec `ui:shots` une fois la page dans `config/ui.php`.

| # | Constat (capture, mesure) | Décision |
|---|---|---|
| R1 | Recherche : loupe au-dessus du champ, texte coupé, « / » par-dessus (`display: block` mesuré sur `.ui-find.block`) : l'utilitaire Tailwind `.block` écrase `.ui-find.block` du thème | contourné : `SearchField` sans `block`, largeur donnée par la mise en page (`.as-lh > .ui-find { flex: 1 }`) ; champ mesuré à 30 px. Défaut du kit signalé au coordinateur |
| R2 | Bouton de copie du SQL posé sur le texte (la requête défile en largeur sous lui) | une ligne « Requête SQL » + copie au-dessus du bloc, comme « Résultat » ; SQL limité à 240 px de haut |
| R3 | Tableaux de réponse et de résultat coupés au bord droit sans signe (« Transferts » à moitié) | rendus dans `ScrollBox` (fondu au bord droit) ; résultat : 320 px de haut, en-tête fixe |
| R4 | Téléphone : titre de la barre de 922 px sous « Copier le lien » (`align-items: baseline` en colonne) | titre limité à la largeur ; « Copier le lien » en icône sur téléphone (libellé en infobulle et `aria-label`) |
| R5 | Téléphone : bande vide de 18 px entre la barre du haut et la barre de la conversation | marge haute retirée quand la conversation est ouverte |
| R6 | Téléphone : en-têtes de tableau coupés en « mar. / 14 » (T5 : coupure au milieu d'un groupe de mots) | en-têtes sur une ligne ; le tableau défile |
| R7 | Lien « une page inconnue » (relatif hors liste) et lien absolu | rendus comme prévu : texte simple ; nouvel onglet |

### Écarts au plan, décidés (forme)
- **Recherche** : `SearchField` (kit-unification, Décisions) au lieu de `input.ui-input` (plan D10, antérieur à la décision).
- **« Arrêté après 25 étapes, sans réponse. »** au lieu de « 25 requêtes » : la limite compte les allers-retours avec Claude, pas les requêtes (une étape peut en lancer plusieurs).
- **Une seule horloge** dans la ligne d'avancement (depuis l'envoi de la question) : deux temps sur la même ligne se liraient mal ; le temps total suffit à décider d'« Arrêter ».
- **Erreur ou arrêt** : libellés « interrompue après 1:52 » et « arrêtée après 1:52 » dans la ligne des étapes (le plan ne donnait que « réponse en »).
- **Texte d'une réponse en direct** : le serveur marque `final` les textes du dernier message ; la réponse se place sous la ligne des étapes dès son arrivée (aucun saut à la fin, D6).
- **« Copier le lien »** : `.ui-btn` avec texte visible (D10), libellé « Lien copié » 1,5 s ; `CopyButton` du kit n'a pas de libellé visible (demande).
- **Coût sans `turns` pour toutes les questions** : infobulle « Questions abouties seulement. » ; avec `turns` partout : « Estimé d'après les jetons et le tarif du modèle. » (`cost_all`).
- **Glossaire** : aucune règle de calcul nouvelle pour Claude (le coût et la mention UTC sont des règles de la page ; `assistant_conversations` n'est pas lisible par `assistant_ro`). La liste des pages du panel est dans le prompt, tirée de `StatsAssistant::PAGES`.

### Demandes au coordinateur
1. `config/ui.php` : ajouter `'Assistant'` à `redesigned` (thème sombre), puis refaire `ui:shots` pour relire le sombre.
2. **Kit, SearchField** : la prop `block` ne marche pas (`class="ui-find block"` : l'utilitaire Tailwind `.block` → `display: block`). Renommer la classe (ex. `.ui-find.full`) dans `SearchField.vue` et `theme.css`.
3. **Kit, TextArea** (C7) : hauteur qui suit le texte entre `rows` et `maxRows`, `spellcheck` réglable, `resize: none` dans ce mode, `focus()` exposé. La page le fait aujourd'hui en posant la hauteur sur l'élément (`$el`) et `spellcheck="true"` par attribut ; la poignée de redimensionnement reste visible.
4. **Kit, CopyButton** : option de libellé visible (« Copier le lien »), pour ne pas garder un bouton de copie propre à la page.
5. **Kit, dépliage** (C7, D14) : composant de dépliage (chevron qui pivote, `aria-expanded`). Fait dans la page (`.as-tg`) faute de rôle du kit.
6. **Kit, gabarit liste et dossier** (C7) : `.ui-split` avec `--split-l` (la page pose `grid-template-columns: 320px …` elle-même) et les classes de liste (`.rq-*` de Marques demandées, recopiées ici en `.as-*`).
7. **Production** : `ALTER TABLE assistant_conversations ADD COLUMN turns longtext NULL AFTER messages;` avant la mise en ligne (sans elle, l'envoi d'une question échoue).
8. C1 et C2 toujours ouverts (conversations réelles, droits de `assistant_ro` en dev et en prod) ; puis une vraie question de bout en bout (coût de quelques centimes) pour vérifier les fins de boucle et l'arrêt.

### Points ouverts
- Revue externe de l'étape 3 (agents neufs + voxnode118 sur les captures) : **non faite**. La page n'est pas présentable avant une revue vide.
- État `lien-pendant-traitement` non déclaré : c'est un parcours (lien, retour arrière), pas un état ; la reprise avec `after=0` à l'ouverture est dans le code (`loadConv` → `follow`), non capturée.
- Modèle de repli (`fallbacks`) compté au tarif d'Opus 5.5 ; le modèle réel est gardé dans `turns[].model` pour corriger plus tard.
- Recherche en PHP sur toutes les conversations : à remplacer par une colonne de texte si C1 montre plus de 300 ms.
- Entrée de menu : existe déjà (« Assistant », `/assistant`, sous Live) ; aucune ancienne adresse à rediriger.

## Page réelle, tour 1 (01/12/2026)

**Qui** : quatre agents neufs sur les captures r1 (designer D1-D19, designer neuf N1-N9, utilisateur O1-O12, analyste A1-A7), avec la grille. voxnode118 non contacté (consigne). **Bilan** : 4 bloquantes (une seule cause : le sombre jamais appliqué), 21 importantes, 22 mineures. Toutes corrigées, sauf celles qui dépendent du coordinateur (sombre, deux règles du kit) et deux rejets partiels motivés. **Bloquante restante : le sombre (D1, N1, O5, A6), hors de portée de la page. Importantes restantes : 0.**

Contrôles après correction : `npm run ui:check -- /assistant` **zéro ✗** (après chaque série, dernier passage sur la version finale ; 34 états, 37 à 390 px, fenêtre `touches`). Captures `scratchpad/assistant/r2` (`ui:shots --dialogs`, 1440, 1280, 390, clair et « sombre »), `ui:tiles` (1 688 tuiles), corrections relues en pleine résolution (mesures ci-dessous). Les captures « sombre » de r2 sont **encore identiques** aux claires (`cmp` : identiques) : `config/ui.php` n'a toujours pas `'Assistant'`.

Vérification du contrôle (D3) : `data-ui-ok` retiré des trois `.ui-tbox` ; puis remise volontaire de l'ancienne règle fautive (`.as-mdt :deep(th)`) et `ui:check` relancé : **toujours 0 ✗**. T5 n'est automatique que pour le nombre de lignes (deux au plus admises) ; la coupure « au milieu d'un groupe de mots » est en Zoom dans regles-pixel.md. Le ✗ n'aurait donc pas été levé même sans `data-ui-ok` : D2 se contrôle à l'œil (fait ci-dessous). Demande au coordinateur ci-dessous.

### Designer

| # | Gravité | Décision | Ce qui a été fait, ou raison | Mesure (r2, pleine résolution) |
|---|---|---|---|---|
| D1 | bloquante | **demande au coordinateur** | `config/ui.php` m'est interdit (consigne). Demande 1 renouvelée. La page n'est pas présentable tant que le sombre n'a pas été relu. | `cmp` 1440-clair-full / 1440-sombre-full : identiques |
| D2 | bloquante | **corrigée** | La règle `.as-mdt :deep(th)` (0,2,1) perdait contre `.ui-tbox .ui-table th { white-space: normal }` (theme.css, sous 900 px, même poids, déclarée après) : `.as-mdt :deep(.ui-table th)` (0,3,1). | 390, telephone-conversation : en-tête sur une ligne, 40 px CSS (80 px x2), rangées 38 px ; « Durée moy. agent » entière, le tableau défile avec le fondu |
| D3 | importante | **corrigée** | `data-ui-ok` retiré des `.ui-tbox` (réponse, textes intermédiaires, résultat) ; gardé seulement sur le titre de la barre et les rangées de liste (coupure voulue). 0 ✗ après. Voir ci-dessus : T5 « coupure » n'est pas automatique. | ui:check 0 ✗ |
| D4 | importante | **corrigée** | `liste-erreur` et `conversation-erreur` en `Notice tone="error" action="Réessayer" :closable="false"`. | 1440 : Notice dans le volet liste (12 px / 16 px de marge), et en tête du fil |
| D5 | importante | **corrigée** | SQL **entier**, à la ligne (`pre-wrap`), sans hauteur limitée : ouvert à la demande, plus rien de caché. Résultat : 8 premières lignes sans défilement vertical, puis « Afficher les N lignes » (« … premières lignes sur 3 462 » si tronqué) ; état `resultat-tout`. | etapes-ouvertes : SQL de 22 lignes visible jusqu'à « ORDER BY decroches DESC » ; resultat-heures : 8 rangées entières, lien dessous |
| D6 | importante | **corrigée** | Barre masquée quand la conversation ne se charge pas (gardée sur téléphone pour le retour). | conversation-erreur : la Notice est seule en haut du volet |
| D7 | importante | **corrigée** | `PAGES` : `'/callcenters' => 'Centres : … (/callcenters?period=range&from=…&to=…)'` ; libellés alignés sur le menu (Qualité, À vérifier, Marques demandées, Fournisseurs). Fixture : lien « Centres ». Chaque entrée vérifiée contre `route:list` (16 routes : toutes existent). | conversation : « sur la page Centres » |
| D8 | mineure | **corrigée** | Recherche envoyée sur Entrée et à l'effacement (`@enter`, `@clear`), comme Appels ; la ligne de compte suit la recherche envoyée (`qSent`), pas la frappe. | — |
| D9 | mineure | **corrigée** | Barre, fil et saisie : 24 px des deux côtés (`--as-edge` ne sert plus qu'à l'alignement des volets sur les bords de page). | 1440 : « Copier le lien » à 24 px du bord, comme le titre |
| D10 | mineure | **corrigée** | Notices du fil et de la saisie limitées à la colonne de texte (`77.5ch` à 13 px = `72ch` à 14 px). | reponse-perdue : bord droit de la Notice = bord droit de la question (±2 px) |
| D11 | mineure | **corrigée** | Ligne de compte masquée quand le total est 0. | liste-vide, recherche-vide : seul le message |
| D12 | mineure | **corrigée** | Ligne « Arrêtée » retirée ; la ligne des étapes le dit ; sans requête : « Arrêtée après 0:09 » (état `arretee-sans-requete`). | arretee, arretee-sans-requete |
| D13 | mineure | **demande au coordinateur** | Règle du thème (`.ui-btn.primary:disabled .ui-kbd`) : la page n'écrit pas de style pour un rôle du kit. | — |
| D14 | mineure | **corrigée** | Libellé fixe « Envoyer ↵ » (désactivé pendant l'envoi et le traitement, plus de « Réponse en cours » ni « Envoi… ») : la ligne d'avancement dit l'état. | en-cours-requete : champ de même largeur que dans full |
| D15 | mineure | **corrigée** | Rangées fantômes à la hauteur d'une rangée à titre sur deux lignes (75 px) ; ligne de compte fantôme de 34 px. | liste-chargement |
| D16 | mineure | **demande au coordinateur** (demande 3, toujours ouverte) | `resize: none` est une règle de `TextArea` (kit). | — |
| D17 | mineure | **corrigée** | `follow()` met `running` sur la rangée de la conversation suivie (vrai suivi et reprise à l'ouverture) ; idem dans les états en cours. | en-cours-requete : « en cours » sur la rangée ouverte |
| D18 | mineure | **corrigée** | Groupes « Partout » (N, /, ?), « Liste » (↑ ↓, ↵), « Saisie » (↵, ⇧ ↵, Échap). | dlg-touches |
| D19 | mineure | **corrigée en partie** | Métadonnées en 12,5 px (compte, auteur · heure, méta des requêtes). **Gardé** : sous-ligne des rangées en 12 px, comme `.rq-r2` de Marques demandées et `.ui-table .sub` (cohérence entre pages refaites) ; ligne des étapes en 13 px, voulue (commande qui se déplie, taille des textes intermédiaires), écrite dans le plan. | — |

### Designer neuf

| # | Gravité | Décision | Ce qui a été fait, ou raison |
|---|---|---|---|
| N1 | bloquante | **demande au coordinateur** | = D1. |
| N2 | importante | **corrigée** | = D2, D3. |
| N3 | importante | **corrigée** | Titre sur deux lignes au plus (`line-clamp: 2`), complet en infobulle ; auteur, « en cours » et date sur la sous-ligne. Rangée de 56 px (titre court) ou 75 px (titre long). |
| N4 | importante | **corrigée** | = D7. Le menu n'a pas encore d'entrée « Centres » (page non refaite) : demande au coordinateur. |
| N5 | importante | **corrigée** | Prompt (C8) : « tout ce que tu écris est lu par les gérants (…) : n'y cite jamais un nom de table ou de colonne, un numéro de section du glossaire, ni l'UTC » ; définition « dite en clair avec les mots du métier » ; `purpose` « sans nom de table ni de colonne ». Fixtures réécrites (« un appel est décroché quand un agent y a répondu », plus de `calls`, § ni UTC). |
| N6 | mineure | **corrigée** | = D5 (SQL à la ligne). |
| N7 | mineure | **demande au coordinateur** | = D13. |
| N8 | mineure | **corrigée en partie** | Icône alignée sur la marge du texte (retrait du bouton compensé), 4 px sous la réponse ; infobulle et `aria-label` « Copier la réponse » (déjà là). **Rejeté** : l'aligner à droite. La copie sous une réponse de chat se place à gauche sous le texte, là où l'œil finit la lecture ; à droite, sur une colonne de 72ch au bord irrégulier, elle flotterait. Libellé visible : demande 4 (CopyButton). |
| N9 | mineure | **corrigée** | = D18. |

### Utilisateur

| # | Gravité | Décision | Ce qui a été fait, ou raison |
|---|---|---|---|
| O1 | importante | **corrigée** | Les tableaux de réponse étaient déjà `.ui-table.dense`. Prompt : 8 colonnes au plus, jours en rangées au-delà, ou totaux puis détail. Fixture : tableau par centre (5 colonnes) puis jour par jour (5 colonnes). À 1440, plus aucun défilement. |
| O2 | importante | **corrigée** | = D7. `/brands/requests` et `/wait-loss` vérifiés : la première existe (Marques demandées) ; `/wait-loss` n'est pas dans la liste (page non refaite, hors menu). |
| O3 | importante | **corrigée** | = N3 (deux lignes). Volet laissé à 320 px. |
| O4 | importante | **corrigée** | = D2. |
| O5 | importante | **demande au coordinateur** | = D1. |
| O6 | importante | **corrigée** | Message du serveur : « Arrêté après N requêtes sans réponse : reformuler la question. » (N = requêtes exécutées, le mot de la page). L'état `limite-etapes` montre 25 vraies requêtes et « 25 requêtes · interrompue après 8:32 », dépliable. |
| O7 | mineure | **corrigée** | = D17. |
| O8 | mineure | **corrigée en partie** | = N8. |
| O9 | mineure | **corrigée** | = D11. |
| O10 | mineure | **corrigée** | « interrompue après m:ss » même sans requête (quand la durée est connue) ; message « La réponse s'est interrompue sur le serveur. » (serveur et page). |
| O11 | mineure | **demande au coordinateur** | = D16. |
| O12 | mineure | **corrigée** | Prompt : tout tableau de comptes finit par une rangée « Total ». La page rend une rangée dont la 1re cellule est « Total » comme la ligne Total du Dashboard (`.r-total` : fond, gras). Fixture : Total dans les deux tableaux. |

### Analyste

| # | Gravité | Décision | Ce qui a été fait, ou raison |
|---|---|---|---|
| A1 | importante | **corrigée** | `isUtc` : `TIMESTAMP`, ou `DATETIME` portant le nom d'une colonne UTC de la base (`at`, `entered_at`, `seen_at`, V4). Vérifié sur la base de dev (lecture seule) : `t.h` d'une sous-requête `CONVERT_TZ` → non marqué ; `WITH … DATE_ADD … h` → non marqué ; `called_at` → marqué ; `ops_minutes.at` → marqué. Limite connue : `o.at AS minute` (DATETIME UTC renommé sans conversion) n'est pas marqué ; le prompt demande de convertir toute heure lue et de nommer autrement la colonne convertie. Requête a4 (WITH) ajoutée à l'état `resultat-heures` : `called_at (UTC)`, `heure_paris` sans mention. |
| A2 | importante | **corrigée** | Chaque entrée `turns` porte `q` (rang de sa question dans `messages`), `run_id` et `question` ; `exchanges()` cherche l'entrée par `q`, plus par l'ordre ; `execute()` met à jour l'entrée par `run_id`. `cost_all` : entrées finies (`done`, `error`, `stopped`) sur des rangs distincts ≥ nombre de questions, et aucune réponse perdue. Vérifié (tinker, transaction annulée) : question ancienne sans entrée → sans auteur ni statut ; la question 2 garde son auteur et son erreur ; `cost_all` faux. |
| A3 | importante | **corrigée** | = D7. |
| A4 | importante | **corrigée** | Relevé : samedi 18 = **62** appels (lecture seule, même bornes). La réponse ne cite plus 65 : « samedi 18, aucun des trois centres (12 décrochés, tous sans centre) », chiffre lu dans le tableau du fil (q1). Total hors Sans centre comme la page Centres : 13 865, parts sur 13 865 (61,8 / 36,2 / 2,0 %), Sans centre (34) sous le Total ; Total produit par une requête du fil (a5 : 13 865, 3:07, 11 985). La phrase de plausibilité du prototype (« 65 appels ») était fausse : corrigée ci-dessous. |
| A5 | importante | **corrigée** | Une entrée « en cours » sans traitement vivant devient « perdue » : à l'envoi suivant (`ask`) et à la lecture (`show`). `show()` la rend comme un échange (question, auteur, heure, Notice « La réponse s'est interrompue sur le serveur. », « Reposer la question »), placé à son heure parmi les autres. Recherche : la question perdue est cherchable. Vérifié (tinker, transaction annulée) : question perdue et question « en cours » sans traitement → affichées avec le message ; recherche « perdue » → 1. Fixture : 3e échange perdu, envoyé il y a 1 h 24, sans durée (inconnue). |
| A6 | importante | **demande au coordinateur** | = D1. |
| A7 | mineure | **corrigée** | Requêtes réelles exécutées sur la base de dev et gardées (`assistantFixtures.json`) : q5 et q6 (appels par heure de Paris, samedis 18 et 11), q7 (appels et dernier appel par plateforme le 18). Chaque objet correspond à son SQL. |

**Correction de « Données des captures » (prototype)** : « 65 appels le samedi » était faux ; relevé : 62 (48 Voxnode, 14 notre serveur, q7). Part de Madagascar : 61,8 % du Total des trois centres (13 865), comme la page Centres, et non 61,7 % sur 13 899.

### Demandes au coordinateur (tour 1 de la page réelle)
1. **`config/ui.php`** : ajouter `'Assistant'` à `redesigned`. **Bloquant** : sans lui, `ui:shots` et `ui:check` rendent le « sombre » en clair, et la page ne peut pas être relue en sombre (étape 5).
2. **theme.css** : `.ui-btn.primary:disabled .ui-kbd { color: var(--tx-4); background: transparent; border-color: var(--line-2); }` (et l'équivalent `html.dark`) : le « ↵ » d'« Envoyer » désactivé est blanc sur `--bg-muted` (D13, N7).
3. **TextArea** (demande 3 du prototype, toujours ouverte) : hauteur qui suit le texte avec `resize: none` dans ce mode (D16, O11).
4. **CopyButton** (demande 4, toujours ouverte) : libellé visible facultatif (« Copier », « Copier le lien ») (N8, O8).
5. **Menu (AppLayout.vue)** : entrée « Centres » (`/callcenters`) quand la page sera acceptée ; l'assistant y renvoie déjà (N4).
6. **regles-pixel / scripts** : T5 « coupure au milieu d'un groupe de mots » n'est pas automatique (vérifié : la règle fautive remise ne lève aucun ✗). Une piste mesurable : un en-tête sur deux lignes dont la 1re ligne finit par une abréviation (« mar. ») ou dont la 2e ligne est un nombre seul.
7. Demandes 2, 5, 6, 7, 8 du prototype toujours ouvertes (SearchField `block`, dépliage, `--split-l`, `ALTER TABLE … turns` en prod, C1 et C2). Aucune nouvelle colonne : les champs ajoutés (`q`, `run_id`, `question`, statut `lost`) sont dans le JSON de `turns`.

### Points ouverts
- **Sombre** non relu (demande 1) : la page n'est pas présentable avant.
- Tour 2 de revue (agents neufs) sur r2 et sur le sombre une fois appliqué.

## Page réelle, tour 2 (01/12/2026)

**Qui** : designer (D1-D6), designer neuf (N1-N12), utilisateur (O1-O9), agents neufs sur les captures r2. **Bilan** : 3 bloquantes (la même : sombre), 5 importantes, 19 mineures. 25 corrigées, 1 rejetée en partie (N10, bord gauche), 1 en demande au coordinateur (D1 = N1 = O1, toujours ouverte, mais le sombre a été **relu** à la main, voir ci-dessous).

Contrôles : `npm run ui:check -- /assistant` **zéro ✗** après chaque série (un passage intermédiaire a levé 4 ✗ « — de 2 couleurs » : la classe `part` passait avant `zero` sur le « — » de Sans centre ; corrigé, `zero` d'abord). Captures `scratchpad/assistant/r3` (`ui:shots --dialogs`, 1440, 1280, 390, clair et sombre), `ui:tiles` (1 688 tuiles). `cmp` 1440-clair-full / 1440-sombre-full : **encore identiques** (config/ui.php sans 'Assistant').

**Relecture du sombre sans config/ui.php** : script jetable (scratchpad, `dark-shots.mjs`) qui pose chaque état puis ajoute `html.dark` à la main, 1440 et 390 : conversation, en-cours-requete, etapes-ouvertes, requete-erreur, envoi-erreur, reponse-perdue, resultat-coupe, telephone-conversation (`scratchpad/assistant/dark`). Relu : fond de la question (--bg-muted) distinct du fond, SQL (--bg-sub) avec filet, liens en --acc lisibles, pastille « en cours » et point animé visibles, filets entre échanges discrets, parts en --tx-3, « — » en --tx-4. Seul défaut vu : le « ↵ » d'« Envoyer » désactivé presque invisible (demande 2, règle du thème). Ce n'est pas la relecture officielle : elle reste à refaire avec `ui:shots` une fois la ligne ajoutée.

Mesures (DOM, `getBoundingClientRect().right`, états en-cours-requete, etapes-ouvertes, reponse-perdue) : à 1440 **et** à 1280, question, réponse, textes intermédiaires (13 px), ligne des étapes, « Arrêter », rangées de requête, SQL, Notice du fil, « Envoyer » : **tous à 1180 px**. Bouton Raccourcis de l'en-tête et « Copier le lien » : **1408 / 1408** (1440), **1256 / 1256** (1280).

### Designer
| # | Gravité | Décision | Ce qui a été fait, ou raison | Mesure (r3) |
|---|---|---|---|---|
| D1 | bloquante | **demande au coordinateur** (1, renouvelée) | config/ui.php m'est interdit. Sombre relu à la main en attendant (ci-dessus). | `cmp` : identiques ; dark/ : rendu sombre correct |
| D2 | importante | **corrigée** | Ligne d'avancement limitée à la colonne (`max-width: var(--as-col)`), texte coupé par « … », « Arrêter » en `margin-left: auto` : calé sur le bord de la question, quelle que soit la longueur. | « Arrêter » right = 1180 (1440 et 1280) ; dark/390 : à 14 px du bord, comme la question |
| D3 | importante | **corrigée** | Une colonne : `@property --as-col { syntax: '<length>' }` et `--as-col: 72ch` sur `.as-dz` (14 px) : la valeur devient une longueur fixe héritée, la même à 13 et à 14 px. Question, textes, Notices, saisie, ligne des étapes, rangées de requête, SQL, filets (dégradé de 1 px limité à la colonne) sur elle ; seuls les tableaux (réponse et résultat) vont jusqu'au volet. | tout à 1180 (mesures) |
| D4 | mineure | **corrigée** | = D3 (même variable pour 13 et 14 px). | `.as-mid p` right 1180 |
| D5 | mineure | **corrigée** | `renderMarkdown` : colonne dont l'en-tête commence par « Part » → `td.part` (--tx-3), sauf une part nulle ou « — » qui garde `zero` (--tx-4). **Pas** « toute colonne en % » : un taux (« Taux de perte ») est le chiffre lui-même, pas une part, et reste en --tx. | requete-erreur r1c1 : 61,8 / 36,2 / 2,0 / 100,0 % en gris --tx-3, « — » en --tx-4 |
| D6 | mineure | **corrigée** | Résultats bruts : `''` traité comme absent (« — », `zero`). La différence NULL / '' ne sert pas au gérant ; le SQL reste là pour la vérifier. | resultat-coupe r1c1 : brand_name et agent_name « — » |

### Designer neuf
| # | Gravité | Décision | Ce qui a été fait, ou raison |
|---|---|---|---|
| N1 | bloquante | **demande au coordinateur** | = D1. |
| N2 | importante | **corrigée** | « Source : glossaire public. Voir aussi une page inconnue. » retiré de la réponse de référence ; gardé dans `LINKS_TAIL`, ajouté seulement dans l'état `liens`. Réponse 2 finie sur « …l'attente est sur Service. » (dark/390 en-cours-requete). |
| N3 | importante | **corrigée** | États : la rangée de la conversation ouverte prend la dernière activité du fil (dernier `started_at` / `finished_at`), et dans les états en cours l'heure d'envoi (t0), comme le serveur (`updated_at` à l'envoi l. 168 et à la fin l. 180). Rangées 2 et 3 décalées (1,9 h, 2,3 h) pour garder l'ordre. `show()` ne renvoie pas de date de liste : la liste lit `c.updated_at`, une seule colonne, donc pas d'écart possible entre les deux. Vu : rangée 03:34 = « Valentin · 03:34 » (etapes-ouvertes, sombre) ; en cours : 04:55 = question 04:55. |
| N4 | mineure | **corrigée** | = D3 (filet limité à la colonne). |
| N5 | mineure | **corrigée** | = D3 : rangées de requête et SQL sur la colonne (retrait du dépliage déduit : `calc(var(--as-col) - var(--qd-in))`) ; les tableaux de résultat seuls peuvent aller au volet. |
| N6 | mineure | **corrigée** | `.as-res-h` en `flex-start`, écart 2 px : l'icône suit « Requête SQL » et « Résultat », comme la copie de la réponse suit son texte. |
| N7 | mineure | **corrigée** | = D2, et temps écoulé en tête (O2) : il ne bouge plus. |
| N8 | mineure | **corrigée** | = D3 : « Envoyer » right = 1180. |
| N9 | mineure | **corrigée** | = D3 (une longueur commune plutôt que 77,5ch, qui dépend encore de la police). |
| N10 | mineure | **corrigée en partie** | **Droite corrigée** : barre, fil et saisie ont `padding-right: var(--as-edge)`, comme `.rq-bar` de Marques demandées (« Copier le lien » 1408 = Raccourcis 1408). **Gauche rejetée** : le volet liste a 16 px de retrait, comme `.rq-lh` de Marques demandées, la page modèle ; c'est le retrait des rangées de la liste, que la recherche doit suivre. L'aligner sur le h1 casserait l'alignement interne du volet et l'écart avec la page modèle. |
| N11 | mineure | **corrigée** | Objet de la requête sur deux lignes au plus (`line-clamp: 2`, complet en infobulle), méta « 4 lignes · 97 ms » sur la 1re ligne (`align-items: flex-start`, interligne 20 px). etapes-ouvertes : objet de a2 sur deux lignes, méta en face de la 1re. |
| N12 | mineure | **corrigée** | `sqlError()` (lib/assistant.js) : retire « SQLSTATE[…]: » et le « (Connection: …, SQL: …) » de Laravel ; traduit 1146 « Table inexistante : x. », 1054 « Colonne inconnue : x. », 3024 / délai « Délai dépassé : la requête a été arrêtée. », 1142/1044/1045 / denied « Requête refusée : accès en lecture seule. », 1064 « Erreur de syntaxe dans la requête. » ; autre cas : message sans préfixe. Texte brut en infobulle. Testé sur 7 messages. Le nom de table est gardé ici : c'est le détail de vérification, à côté du SQL qui le cite déjà. requete-erreur : « Table inexistante : calls_by_centre. » |

### Utilisateur
| # | Gravité | Décision | Ce qui a été fait, ou raison |
|---|---|---|---|
| O1 | bloquante | **demande au coordinateur** | = D1. |
| O2 | importante | **corrigée** | En cours : « 2:47 · 2 requêtes · requête 3 : … » (« 0:04 · réflexion » sans requête) ; seul l'objet est coupé, chiffres en `tabular-nums`. dark/390 en-cours-requete : « 2:47 · 2 requêtes · requête 3 : Appels … » + « Arrêter », temps visible. Une fois finie, la ligne reste « N requêtes · réponse en m:ss » (résumé : le compte d'abord, la durée ensuite). |
| O3 | mineure | **corrigée** | = N3. |
| O4 | mineure | **corrigée** | États en erreur ou arrêtés : coût de l'échange ajouté et `cost_all` vrai (limite-etapes +0,91 $ → 1,33 $ ; arretee, reponse-erreur +0,04 $ ; arretee-sans-requete +0,01 $ ; conversation-trop-longue +0 : refusée par le service, aucun jeton). Infobulle alors « Estimé d'après les jetons et le tarif du modèle. ». |
| O5 | mineure | **corrigée** | = N2. |
| O6 | mineure | **corrigée** | Groupe renommé « Hors d'un champ » (vrai : les touches à un caractère n'agissent pas dans un champ ; Échap en sort). |
| O7 | mineure | **corrigée** | = D2. |
| O8 | mineure | **corrigée** | = D6. |
| O9 | mineure | **corrigée** | 40 titres distincts (mêmes débuts, fins différentes : périodes, « par source / par centre / par plateforme », 118 500 / 118 218) ; liste longue : trois titres coupés à 120 caractères aux fins différentes. |

### Demandes au coordinateur (tour 2 de la page réelle)
1. **config/ui.php** : ajouter `'Assistant'` à `redesigned` (bloquant, 3e tour). Puis `ui:shots` et relecture officielle du sombre.
2. **theme.css** : « ↵ » d'« Envoyer » désactivé (`.ui-btn.primary:disabled .ui-kbd`), presque invisible en sombre aussi (vu dans dark/).
3. Demandes 3 à 7 du tour 1 toujours ouvertes (TextArea `resize: none` auto, CopyButton libellé, menu « Centres », T5 automatique, demandes du prototype).

### Points ouverts
- Relecture officielle du sombre (demande 1).
- Tour 3 de revue (agents neufs) sur r3.

## Page réelle, tour 3 (01/12/2026)

**Qui** : designer (D1-D4), designer neuf (N1-N7), utilisateur (O1-O4), sur les captures r3. **Bilan** : 3 bloquantes (la même : sombre), 4 importantes, 8 mineures. Corrigées : D2 = N2, D3, N3, N4, N5, N6, O3, O4. En demande au coordinateur : D1 = N1 = O1 (config/ui.php), D4 (kit, déjà demandé), N7 (ShortcutSheet, kit), O2 (C1, C2).

Contrôles : `npm run ui:check -- /assistant` **zéro ✗** après la série (un passage a levé 1 ✗ « __uiSetState is not a function » : rechargement à chaud de Vite pendant l'écriture du fichier ; relancé sans rien changer : zéro ✗). Captures `scratchpad/assistant/r4` (`ui:shots --dialogs`, 233 fichiers) et `ui:tiles` (1 784 tuiles). `cmp` 1440-clair-full / 1440-sombre-full : **toujours identiques** (config/ui.php sans 'Assistant').
Captures à hauteur d'écran réelle et sombre forcé (`html.dark` ajouté à la main, script jetable `scratchpad/assistant/real-shots.mjs`) : `scratchpad/assistant/real` (1440×900, 1280×800, 390×844, 390×500, clair et sombre ; parcours lien).

### Designer
| # | Gravité | Décision | Ce qui a été fait, ou raison | Mesure (r4) |
|---|---|---|---|---|
| D1 | bloquante | **demande au coordinateur** (1, 4e tour) | config/ui.php m'est interdit. Relu en attendant à hauteur réelle et en sombre forcé (scratchpad/assistant/real) : fonds de la question et du SQL, pastille « en cours », Notice, fenêtre de confirmation, « Aller à la fin » lisibles. Seul défaut : « ↵ » d'« Envoyer » désactivé (D4). | `cmp` : identiques |
| D2 | importante | **corrigée** | Sous 900 px : `.as { gap: 12px }` en vue liste, `.as.m-dz { gap: 0 }` en vue conversation (en-tête masqué) ; la double déclaration `.as { gap: 0 }` est supprimée. | DOM 390 : bas du bouton 108, haut du volet 120 = **12 px** (liste, liste-vide) ; tuile 390-clair-state-telephone-liste r0c0 : bouton bas ≈ 214, filet ≈ 240 (x2) |
| D3 | mineure | **corrigée** | Pendant la réflexion, une place vide de 14 px (`.as-chs`, largeur du chevron) précède le point : même x qu'avec le chevron. | DOM 1440 : point 566 / texte 580 en réflexion **et** en requête |
| D4 | mineure | **demande au coordinateur** (2 et 3, déjà ouvertes) | Règle du thème et de TextArea : aucun correctif propre à la page (kit-unification, Décisions). | toujours visible (real/1440x900-*-conversation) |

### Designer neuf
| # | Gravité | Décision | Ce qui a été fait, ou raison | Mesure |
|---|---|---|---|---|
| N1 | bloquante | **demande au coordinateur** | = D1. | |
| N2 | importante | **corrigée** | = D2. | 12 px |
| N3 | importante | **corrigée** | `ui:shots` capture à 2 400 px de haut et scripts/ui-* m'est interdit : captures à hauteur réelle par un script jetable (scratchpad/assistant/real-shots.mjs) : conversation, en-cours-requete, etapes-ouvertes, aller-a-la-fin, en-cours-reflexion, en-cours-autre, arret-autre à 1440×900 ; les quatre premiers à 1280×800 ; telephone-liste, telephone-conversation, telephone-saisie, aller-a-la-fin à 390×844 ; telephone-saisie à 390×500 (clavier ouvert, champ en focus). Nouvel état **`aller-a-la-fin`** (fil remonté pendant une réponse). Relecture : (1) une conversation s'ouvre sur la fin du fil, dernière question et saisie visibles, pas de blanc ; (2) « Aller à la fin » était centré sur le volet (x ≈ 1361 sur 2000, hors de la colonne de texte) : **recentré sur la colonne** (celle de la saisie), 12 px au-dessus du filet de la saisie ; (3) 390×500 : barre, fin du fil (question, Notice) et champ de 4 lignes visibles, le champ défile au-delà ; (4) **parcours `lien-pendant-traitement`** joué avec réponses simulées (Playwright `route`) : question en cours, clic sur « Service » dans la réponse, retour arrière → `/assistant?c=900`, suivi repris avec `after=0`, ligne « 2:51 · 2 requêtes · requête 3 : … » et « Arrêter » (real/lien-1-avant-*, lien-2-retour-*). | real/ (36 captures) |
| N4 | mineure | **corrigée** | `evenCols` (lib/assistant.js), directive `v-even` sur les tableaux de réponse et de résultat : colonnes de chiffres à la largeur de la plus large (mesurée après rendu, et de nouveau quand les polices sont prêtes) ; colonnes de texte inchangées. Les bords droits du dernier chiffre restent à 22 px de moins dans la dernière colonne : c'est le retrait de bord du tableau du thème, comme au Dashboard. | DOM 1440 : 162/162/162/162 (par centre), 163/163/163/163 (jour par jour), 136 × 10 (résultat) ; tuile conversation r1c1 : pas de 326 / 326 / 304 (x2) |
| N5 | mineure | **corrigée** | `.as-qh { padding: 8px 0 }`. | DOM : chevrons 544 / 544, texte 564 / 564 |
| N6 | mineure | **corrigée** | `keepTogether` à l'affichage du titre (liste et barre) : espace insécable entre un chiffre et h, s, min, ms, %, € ou un groupe de 3 chiffres ; « 3 semaines », « 8 heures » inchangés. Données intactes (infobulle = titre brut). | liste-longue : « …entre 8 h et 9 h ? » ensemble sur la 2e ligne (4 titres) |
| N7 | mineure | **demande au coordinateur** (nouvelle) | ShortcutSheet et `.ui-kbd` sont du kit. | |

### Utilisateur
| # | Gravité | Décision | Ce qui a été fait, ou raison |
|---|---|---|---|
| O1 | bloquante | **demande au coordinateur** | = D1. |
| O2 | importante | **demande au coordinateur** (C1, C2) | Juste sur le fond, hors de mon rôle : cet agent n'écrit pas en base, n'appelle pas l'API de Claude (plan, C1) et ne modifie pas les droits MySQL. Ce qu'on peut vérifier sans réponse réelle l'a été : forme de rendu des réponses (chiffre en gras en tête, tableau, lien de page) sur des réponses écrites selon le prompt. À faire dès C2 : 5 à 10 vraies questions (dont une sur Service et une sur une table sans droit), captures `conversation` et `etapes-ouvertes` sur ces réponses. |
| O3 | mineure | **corrigée** | « Arrêter » sur la question d'un autre auteur ouvre `ConfirmDialog` : « Arrêter la question de Sophie Rakotomalala-Andrianarisoa ? », « Claude finit l'étape en cours puis s'arrête, sans réponse. La question reste dans la conversation. » (vrai : le drapeau d'arrêt est lu avant chaque étape, l'étape en cours finit, AssistantController::stop). Sa propre question : pas de confirmation. Nouvel état `arret-autre` (real/1440x900-*-arret-autre). |
| O4 | mineure | **corrigée** | La liste renvoie `running_by` (auteur de la question en cours, lu dans le traitement, AssistantController::conversations) ; infobulle de la pastille : « Question de Sophie Rakotomalala-Andrianarisoa en cours ». La pastille n'est pas déplacée après la date : les dates ne seraient plus alignées d'une rangée à l'autre. |

### Demandes au coordinateur (tour 3 de la page réelle)
1. **config/ui.php** : ajouter `'Assistant'` à `redesigned` (bloquant, 4e tour). Puis `ui:shots --dialogs` et relecture officielle du sombre.
2. **theme.css** : `.ui-btn.primary:disabled .ui-kbd { color: var(--tx-4); background: transparent; border-color: var(--line-2); }` (« ↵ » d'« Envoyer » désactivé).
3. **TextArea** : `resize: none` dans le mode hauteur automatique.
4. **ShortcutSheet** (nouvelle, N7) : rangées de hauteur fixe (`min-height: 26px; align-items: center`) et `.ui-kbd` de 18 px de haut pour toutes les touches (↵ et ⇧ font 18 px, N, / et ? 16 px : écarts de 27,5 puis 26 px).
5. **C1, C2** (O2) : droits `assistant_ro` en dev, puis 5 à 10 vraies questions.
6. **scripts/ui-shots** (suggestion) : option `--height` pour capturer les pages à hauteur d'écran (fil qui défile, saisie collée en bas) ; en attendant, script jetable du scratchpad.
7. Demandes 4 à 7 du tour 1 toujours ouvertes (CopyButton libellé, menu « Centres », T5 automatique, demandes du prototype).

### Points ouverts
- Relecture officielle du sombre (demande 1) ; réponses réelles (demande 5).
- Tour 4 de revue (agents neufs) sur r4 et real/.
