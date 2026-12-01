# Assistant : plan de la page

Méthode : CLAUDE.md, « Refonte d'une page : méthode OBLIGATOIRE ». Étapes traitées ici : 0 (constat), 1 (comprendre) et 2 (plan). Périmètre : `/assistant` (`resources/js/pages/Assistant.vue`, `AssistantController`, `App\Services\StatsAssistant`).

**État, sans rien cacher :**
- **Étape 0 : pas faite.** Cet agent ne modifie aucun fichier de code. Elle revient à l'agent de développement : supprimer `Assistant.vue` (427 lignes, styles `.assistant-md` compris), puis écrire la nouvelle page. L'ancien gabarit (Tailwind gris, `PageHeader`, bulles) n'a servi ici que d'inventaire.
- **Revue du plan, tour 1 : faite** (agents neufs utilisateur, designer produit, analyste ; voxnode118 non consulté, ses questions sont au § 12). 0 bloquante restante : les 2 bloquantes et toutes les importantes sont acceptées et reportées ici ; une seule remarque rejetée en partie (D4, coût par échange ; masquage du coût), raisons dans `revues.md`. Un tour 2 est à faire sur ce plan.
- **Plausibilité sur données réelles : impossible pour l'instant.** C'est la **condition d'entrée du prototype** (O10) : pas d'étape 3 sans C1 et C2.
  - `assistant_conversations` est **vide** dans la base de dev : 0 ligne, `AUTO_INCREMENT = 12` (au moins un identifiant consommé ; on ne peut pas dire combien de conversations ont existé, A16).
  - La table **n'existe pas** dans la copie p118.
  - Dans la base de dev, la connexion `assistant` est refusée (`Access denied for user 'assistant_ro'@'localhost'`).
  - Ce qui a été vérifié sans données : la règle de recherche (§ 7) sur un échange construit à la main, par `displayItems` lui-même (tinker, sans écriture).
  - À relever dès C1 (à écrire ici avant le prototype) : nombre de conversations par auteur et par mois, coût par conversation (médiane, maximum), questions par conversation, requêtes par question, durée d'une réponse, longueur des titres, taille de `messages`, largeur des tableaux Markdown (colonnes), part des réponses qui commencent par le chiffre.

Relevés faits le 01/12/2026 sur la base de dev, en lecture seule (`php artisan tinker`).

---

## 1. Ce que fait l'assistant (lu dans le code)

1. **Une question part.** `POST /data/assistant/ask` (`question` ≤ 8 000 caractères, `conversation_id` facultatif).
   - Nouvelle conversation : une ligne est créée dans `assistant_conversations`. Son titre est la question sur une seule ligne, coupée par `Str::limit(…, 120)`, qui ajoute « ... » : **123 caractères** au plus.
   - Conversation existante : si une question y est déjà en cours (verrou `assistant:running:{id}` dans le cache), la réponse est **409** « Une question est déjà en cours dans cette conversation. » Le verrou est lu (`Cache::has`) puis posé (`Cache::put`) : **pas atomique** (F15).
   - La réponse HTTP part tout de suite avec `conversation_id` et `run_id`. Le travail continue dans le même processus PHP (`defer`).
2. **La boucle** (`StatsAssistant::ask`), au plus 25 étapes :
   - la question est envoyée à Claude (`services.claude.model`, par défaut `claude-opus-5-5`, `maxTokens` 32 000, délai 600 s, `maxRetries` 2), précédée de « [Nous sommes le …, heure de Paris] » ;
   - le prompt système (mis en cache 1 h) contient : les règles de travail (dont déjà « la réponse d'abord », « toujours préciser la période couverte et le périmètre »), le glossaire `resources/assistant/glossaire.md` et le schéma visible par `assistant_ro` ;
   - Claude lance des requêtes avec l'outil `run_sql` (`sql`, `purpose` : « ce que la requête calcule », affiché à l'utilisateur) ;
   - chaque requête passe par `runSql` :
     - lecture seule seulement (SELECT, WITH, SHOW, DESCRIBE, EXPLAIN), une requête à la fois ;
     - session en UTC (`time_zone = '+00:00'`, l. 158), en transaction READ ONLY, limitée à 600 s ;
     - au plus 200 lignes gardées ; le résultat rendu à Claude est coupé à 40 000 caractères ;
   - la boucle ne traite que deux fins : `refusal` (« Claude n'a pas pu répondre à cette question. ») et `tool_use` (on continue). Toute autre fin (`end_turn`, mais aussi `max_tokens`, `pause_turn`) termine comme une réponse normale (F16). Au bout de 25 étapes, arrêt sans message (F4).
3. **Le suivi.** Chaque étape est rangée dans le cache (`assistant:run:{uuid}`, 6 h) sous forme d'événements : `query`, `result`, `text`, `error`. La page lit `GET /data/assistant/runs/{runId}?after=n` chaque seconde. Un traitement resté sans nouvelle étape pendant 15 min est déclaré arrêté (« Le traitement s'est interrompu sur le serveur. »), alors qu'une seule étape peut durer plus (F17).
4. **L'enregistrement.** À la fin, l'échange complet (format de l'API, réflexion comprise) est écrit dans `messages` (`json_encode` sans `JSON_UNESCAPED_SLASHES` : « / » devient « \/ »). Les jetons et le coût s'ajoutent aux totaux de la conversation, et `updated_at` est mis à jour (en UTC, `app.timezone = UTC`).
5. **La relecture.** `GET /data/assistant/conversations/{id}` transforme l'échange en éléments à afficher (`displayItems`) :
   - `question` : le préfixe de date est retiré ;
   - `text` : réponse ou texte intermédiaire de Claude ;
   - `query` : requête, avec son résultat relu depuis le texte renvoyé à Claude ;
   - la réflexion de Claude n'est pas montrée.

## 2. Qui, quand, pour quelle décision

- **Qui.** Les gérants du service, c'est-à-dire le propriétaire et les responsables. Le prompt système le dit (« Les utilisateurs sont les gérants du service »). Toute personne connectée voit et peut poursuivre **toutes** les conversations ; il n'y a pas de rôle. Les comptes sont peu nombreux (4 en dev, dont 3 comptes techniques) et parfois partagés (voir Liste noire, plan § 2). Les agents n'ont pas accès au panel.
- **Quand.** Ce n'est pas une page de pilotage qu'on garde ouverte. On y vient de façon ponctuelle, plusieurs fois par semaine (fréquence réelle inconnue, C1) :
  1. **une question qu'aucune page ne règle** : un croisement (« appels de la source X par centre la semaine dernière »), une période inhabituelle, un classement ;
  2. **un chiffre à vérifier ou à expliquer** : « pourquoi le bénéfice de mardi est-il bas ? » ;
  3. **une réponse déjà obtenue à retrouver**, par soi ou par un collègue, pour la relire, la reprendre ou la poursuivre.
- **Décisions.** Elles se prennent ailleurs : planning, source à couper, marque à revoir, agent à suivre. Ici, l'utilisateur décide **s'il peut se fier à la réponse** (périmètre, période, définition, réserves, requêtes) et **où aller ensuite** (la page du panel qui montre ce chiffre).

## 3. Questions, dans l'ordre

1. **Que veux-je savoir ?** Poser la question tout de suite, sans chercher le champ.
2. **Où en est la réponse ?** Est-ce que ça avance, quelle requête tourne, depuis combien de temps (une requête peut durer jusqu'à 10 min).
3. **Quelle est la réponse ?** Le chiffre d'abord, avec sa période (dates de Paris incluses) et son périmètre. Garanti par la consigne de forme du prompt (C8), pas par la page.
4. **Puis-je m'y fier ?** Les réserves de Claude (textes intermédiaires, visibles), quelles requêtes, quels résultats bruts (heure UTC signalée), quelle définition a été appliquée, et quelle page du panel montre le même chiffre.
5. **Et ensuite ?** Poser une question de suivi dans la même conversation, recopier un tableau, une requête ou le lien de la conversation.
6. **Ai-je déjà posé cette question, ou un collègue ?** Retrouver une conversation par un mot de ce qui s'y lit (titre, questions, réponses, objets des requêtes) ou par le nom de son auteur. La date n'a pas de filtre : la liste est triée par dernière activité et la date est sur chaque rangée (O3).
7. **Combien a coûté cette conversation ?** Le coût estimé de la conversation, en dollars (O9, A13).

## 4. Inventaire complet de l'ancienne page (rien ne se perd)

### 4.1 Données affichées
| Donnée | Source | Définition (lue dans le code) | Ancien affichage | Nouvelle place |
|---|---|---|---|---|
| Liste des conversations | `GET /data/assistant/conversations` | 300 dernières, triées par `updated_at` décroissant, **toutes personnes confondues** | colonne gauche, cachée sous 1 024 px | volet Conversations (bloc 1), aussi sur téléphone |
| Titre | `assistant_conversations.title` | 1re question, espaces réduits, `Str::limit(120)` : 123 caractères au plus avec « ... » (la colonne en admet 255) | 2 lignes au plus dans la liste ; h1 de la conversation | liste : 1 ligne coupée, titre complet en infobulle ; titre de la barre de la conversation |
| Auteur | `users.name` par `user_id` | personne qui a **créé** la conversation (après C3 : auteur de **chaque** question, `turns`). `null` si le compte est supprimé (`leftJoin`) → « — » | « Nom · date » sous le titre | sous-ligne de la rangée (créateur) ; au-dessus de chaque question (auteur de la question, après C3) |
| Date | `updated_at` | dernière activité. Aujourd'hui : fin de la dernière réponse enregistrée. Après C3 : aussi mise à jour à l'envoi d'une question. Écrite en UTC : renvoyée en ISO 8601 avec fuseau (F14) | « 14:05 » aujourd'hui, « 12 nov. » sinon, avec l'année si elle diffère | à droite de la rangée, heure de Paris (format de Marques demandées, `.age`) |
| Heure de chaque question | `turns[].started_at` (C3) | envoi de la question | — | au-dessus de la question, « Valentin · 14:05 » |
| Coût | `cost_usd` (decimal 10,4) | **estimation** du panel : somme, sur les questions abouties, des jetons × tarif codé en dur (Opus 5.5 : 4 $ entrée, 5 $ écriture de cache, 0,20 $ lecture de cache, 20 $ sortie, par million) ; arrondi à 4 décimales par question. Sous-estimé : questions en erreur non comptées (F2), écriture du cache 1 h au tarif 5 min (A2), modèle de repli (F5) | « Coût 0,42 $ » dans l'en-tête de la conversation | sous-titre de la barre : « coût estimé 0,42 $ » ; infobulle § 9 |
| Recherche | filtre local | `title` contient le texte, sur les 300 chargées | champ « Rechercher » | champ du volet, cherché côté serveur sur le texte visible et l'auteur, § 7 |
| Question | `messages` (rôle user, texte) | texte saisi, sans le préfixe de date | bulle grise à droite | bloc Question (bloc 2) |
| Réponse | `messages` (rôle assistant, texte), Markdown | texte de Claude, assaini (`marked` + `DOMPurify`) ; tableaux Markdown | texte libre | bloc Réponse, Markdown aux styles du kit |
| Texte intermédiaire | événement `text` entre deux requêtes | Claude dit ce qu'il va vérifier, et ses réserves (table inaccessible, autre définition, données manquantes) | même rendu que la réponse, dans le fil | **visible** dans le fil, au-dessus de la réponse, en `--tx-2` (O6) |
| Requête : objet | `purpose` | « ce que la requête calcule », écrit par Claude | ligne repliée « icône base + objet » | rangée de requête (étapes dépliées) |
| Requête : SQL | `sql` | texte exact exécuté | `<pre>` à l'ouverture | à l'ouverture, avec « Copier la requête » |
| Requête : lignes | `row_count` | nombre **total** de lignes lues, même au-delà de 200 | « 1 234 lignes · 1,2 s » | même chiffre, même format, à droite de la rangée |
| Requête : durée | `ms` | temps mesuré dans PHP autour de la connexion (3 `SET` de session compris), de l'exécution et de la lecture de toutes les lignes | voir ci-dessus | voir ci-dessus |
| Requête : résultat | `columns`, `rows` | 200 premières lignes ; `null` affiché « — » | tableau gris, 288 px de haut au plus | tableau du kit, défilant, avec « Copier le tableau » |
| Requête : tronqué | `truncated` | plus de 200 lignes, **ou** résultat illisible à la relecture (F3) | « Seules les N premières lignes sont affichées. » | sous le tableau : « {lignes affichées} premières lignes sur {row_count} » ; cas distinct « Résultat trop long : Claude n'en a lu qu'une partie. » (A9) |
| Requête : erreur | message MySQL ou refus du filtre | texte brut | ligne repliée « Erreur » en rouge, message dessous | rangée marquée « erreur » en `--tx-2`, message dessous ; pas de rouge (O11) |
| En cours | `running` | traitement suivi | « Claude travaille… » avec un rond qui tourne | ligne d'avancement avec la requête en cours et le temps écoulé (bloc 2) |
| Erreurs | 409, HTTP, `error` | voir § 1 | bandeau rouge dans le fil | `Notice` d'erreur dans le fil (bloc 2) |

### 4.2 Actions
| Action | Ancien chemin | Règles | Nouvelle place |
|---|---|---|---|
| Poser une question | zone de texte + bouton envoyer ; Entrée envoie, Maj+Entrée ajoute une ligne | 8 000 caractères ; envoi bloqué pendant un traitement | zone de saisie en bas du volet droit (bloc 3), mêmes touches ; bouton désactivé dès le premier clic (A4) |
| Nouvelle conversation | bouton « Nouvelle conversation » (« Nouvelle » sur téléphone) | vide le fil, place le curseur dans le champ | bouton secondaire « Nouvelle conversation » dans l'en-tête de page, touche N (O8, D1) |
| Ouvrir une conversation | clic sur une rangée | charge les éléments ; si une question y tourne encore, la suit | clic sur une rangée ; l'adresse devient `/assistant?c={id}` |
| Suivre un traitement en cours | automatique | relecture chaque seconde ; la question en cours est récupérée par `?after=999999`, ce qui **perd** les requêtes déjà faites | **corrigé** : reprise avec `after=0`, tous les événements déjà émis sont affichés (A10) ; aussi à l'ouverture depuis un lien, un autre onglet ou après un rechargement |
| Déplier une requête | clic sur la ligne | plusieurs requêtes peuvent être ouvertes | identique |
| Rechercher | champ de la colonne | titre seulement | § 7 |

### 4.3 Ce qui manque pour répondre aux questions
- **Q2** : la requête qui tourne n'est pas dite, et le temps écoulé n'est pas affiché. Les événements n'ont pas d'heure (C4).
- **Q3** : rien ne garantit que la réponse commence par le chiffre, la période et le périmètre (C8, consigne de forme).
- **Q4** : aucun lien vers la page du panel qui montre le même chiffre. Les heures des résultats bruts sont en UTC sans le dire (O1).
- **Q5** : rien ne se copie (SQL, tableau). Une conversation n'a pas d'adresse : on ne peut ni la partager ni la retrouver après un rechargement.
- **Q6** : sur téléphone, l'historique est caché. La recherche ne lit que les titres des 300 dernières conversations.
- **Arrêter** une réponse mal partie n'est pas possible : la boucle va jusqu'à 25 étapes, et chaque étape coûte (C5).

## 5. Définitions et sources de chaque chiffre affiché

| Chiffre | Définition exacte | Calcul | Plausibilité |
|---|---|---|---|
| Lignes d'une requête | lignes renvoyées par MySQL | `$count` dans `runSql`, **toutes lues** même au-delà de 200 | non relevée (pas de conversation) |
| Durée d'une requête | temps PHP de la requête, connexion et `SET` de session compris, jusqu'à la fin de la lecture, en ms | `microtime` ; < 1 000 ms → « 850 ms », sinon « 1,2 s » | non relevée |
| Durée d'une réponse (nouveau) | de l'envoi de la question à la fin du traitement (réflexion de Claude comprise) | `turns[].finished_at − started_at` (C3) ; format `clock` de Live (« 1:52 ») | non relevée. **La somme des `ms` n'est plus affichée** : elle ne compte que le SQL et se lisait comme la durée de la réponse (O4, D5, A11) |
| Coût d'une conversation | voir § 4.1 | `StatsAssistant::cost` × somme des étapes, ajouté à `cost_usd` à chaque question **aboutie** (après C3 : aussi en erreur ou arrêtée) | non relevé ; sous-estimé tant que C3 et C6 ne sont pas faits |
| Nombre de conversations (sous-titre du volet) | conversations correspondant à la recherche | compte côté serveur | non relevé |
| Temps écoulé (pendant une question) | depuis l'envoi de la question, puis depuis le début de la requête en cours | heure du serveur dans chaque événement (C4) ; à défaut, horloge du navigateur depuis la réception de l'événement | — |

Les chiffres **dans les réponses** sont ceux de Claude. La page ne les recalcule pas. Leur justesse dépend du glossaire et des tables accessibles (F7). La page donne de quoi les vérifier : réserves, requêtes, résultats bruts et lien vers la page du panel.

## 6. Frictions et défauts relevés dans le code

| # | Constat | Conséquence | Traitement |
|---|---|---|---|
| F1 | Le verrou de conversation n'est retiré que dans `finally`. Si le processus PHP meurt, il reste dans le cache pendant 6 h (`RUN_TTL`), alors que `run()` déclare l'erreur au bout de 15 min | la conversation renvoie 409 pendant 6 h, sans issue | C3 : une seule règle « traitement arrêté » (F17), appliquée dans `ask()`, `show()`, `run()` et le drapeau de la liste |
| F2 | En cas d'erreur (exception, API), `messages` n'est pas enregistré, et le coût déjà engagé non plus | à la relecture, la question échouée a disparu. Une 1re question échouée laisse une conversation au titre rempli mais **vide** | C3 : enregistrer l'échange (refermé proprement) et le coût même en erreur, avec le statut dans `turns` et un élément `error` à la relecture |
| F3 | À la relecture, le résultat est relu depuis le texte rendu à Claude, coupé à 40 000 caractères : le JSON est alors illisible, et `columns`/`rows` sont vides | une requête qui a montré 200 lignes en direct n'en montre plus aucune après rechargement | C3 : garder le résultat affiché (lignes, types de colonnes) à part dans l'échange, et le drapeau « coupé pour Claude » (A9) |
| F4 | Après 25 étapes, la boucle s'arrête sans réponse ni message ; le dernier message enregistré est un `tool_result` | l'utilisateur voit des requêtes sans réponse. La question suivante ajoute un 2e message `user` à la suite (risque d'erreur de l'API) | C3 : événement `error` « Arrêté après 25 requêtes, sans réponse. » et échange refermé proprement |
| F5 | Tarifs codés en dur pour Opus 5.5, alors que le modèle se règle (`CLAUDE_MODEL`) et que `fallbacks: 'default'` peut faire répondre un autre modèle | coût faux si le modèle change | C6 |
| F6 | Le coût est arrondi à 4 décimales par question puis ajouté ; il n'est compté que si la question aboutit | total sous-estimé (F2) | C3 + C6 |
| F7 | `assistant_ro` n'a **aucun droit** sur `number_display_stats`, `number_displays`, `ops_minutes`, `wait_histograms`, `staffing_slots`, `ring_slots`, `real_wait_slots`, `brand_requests`, `brand_number_searches`, `presence_events` (tables de la base de dev absentes de `docs/assistant_readonly_user.sql`). Le glossaire (§ 4, Dashboard, Service, Marques demandées) décrit pourtant ces chiffres | l'assistant ne peut répondre ni sur les **affichages**, ni sur le **Service** (solde, attente), ni sur les **demandes de marques**, ni sur la **présence**. Il échoue, ou répond avec une autre définition que la page | C2 : relancer le script avec ces tables selon V2 (mémoire « Glossaire de l'assistant ») |
| F8 | `runSql` lit **toutes** les lignes pour les compter, même au-delà de 200 | un `SELECT` sans agrégat sur `calls` (près de 2 M de lignes) charge tout en mémoire | C3 (mineur) : arrêter la lecture à 201 et dire « plus de 200 » ; sinon garder le compte exact |
| F9 | La recherche ne porte que sur les titres des 300 conversations chargées | une question de suivi ne se retrouve pas | recherche serveur (§ 7) |
| F10 | Une conversation n'a pas d'adresse | pas de partage ; un rechargement la perd | `?c={id}` |
| F11 | Sur téléphone, l'historique est caché (`hidden lg:flex`) | impossible de rouvrir une conversation | volet unique sur téléphone (bloc 1) |
| F12 | Une question de suivi posée par un autre utilisateur n'est pas attribuée à son auteur | on croit que tout vient du créateur | C3 : `turns[].user_id` ; **condition de la page** (D3). Avant C3, aucune attribution par question |
| F13 | Marge droite de 56 px réservée pour un bouton flottant du softphone qui n'existe plus (le softphone est dans la barre du haut, `AppLayout.vue` l. 178) | place perdue | supprimée |
| F14 | `created_at` et `updated_at` sont en UTC (`app.timezone = UTC`) et renvoyés sans fuseau (« 2026-11-12 14:05:00 ») ; `new Date()` les lit comme une heure locale | heure affichée décalée de 1 ou 2 h | C3 : dates renvoyées en ISO 8601 avec fuseau (`toIso8601String`) ; la page formate en `Europe/Paris` (A3) |
| F15 | Verrou non atomique (`Cache::has` puis `Cache::put`) | deux envois quasi simultanés passent ; le dernier écrit écrase `messages` (un échange payé disparaît) ; double envoi d'une nouvelle question = deux conversations | C3 : `Cache::add` ; la page désactive l'envoi dès le clic (A4) ; identifiant d'envoi pour l'idempotence (A14) |
| F16 | Fins de boucle non traitées : `max_tokens` (32 000, réflexion comprise), `pause_turn`, dépassement du contexte (tout l'historique, résultats compris, est renvoyé à chaque étape) | réponse vide ou coupée sans message ; une longue conversation finit par lever une exception à chaque question | C3 : événement `error` explicite par cas : « Réponse coupée : trop longue. », « Conversation trop longue : commencer une nouvelle conversation. » (A7) |
| F17 | `STALE_AFTER` = 15 min, alors qu'un appel à Claude peut durer 3 × 600 s (`maxRetries` 2) et une requête 600 s sans nouvel événement | un traitement vivant est déclaré arrêté ; avec F1 corrigé, une 2e question partirait en parallèle | C3 : seuil supérieur à la plus longue étape (3 × 600 s + marge : 35 min), même règle partout (A5) |
| F18 | Le JSON des résultats rendu à Claude est coupé à 40 000 caractères, mais l'événement `result` envoie les 200 lignes | le tableau montré comme preuve contient plus que ce que Claude a lu | C3 : drapeau dans l'événement `result` et dans l'échange gardé ; mention « Résultat trop long : Claude n'en a lu qu'une partie. » (A9) |

## 7. Recherche et liste (décisions)
- **Recherche serveur** `GET /data/assistant/conversations?q=`. Elle porte **seulement sur ce qui se lit à l'écran**, plus l'auteur (O2, A8, O3) :
  - le titre ;
  - le nom du créateur (`users.name`) et, après C3, des auteurs des questions ;
  - le texte de `displayItems` : questions (sans le préfixe de date), réponses, textes intermédiaires, objets des requêtes (`purpose`).
  - **Exclus** : SQL, résultats, réflexion et signatures, identifiants `toolu_…`, clés JSON, préfixe « [Nous sommes le … heure de Paris] ».
  - Comparaison insensible à la casse et aux accents (`Str::ascii` + `mb_strtolower` des deux côtés), sur le texte décodé (donc « 30/11 » se trouve, alors que `messages LIKE` ne le trouve pas à cause de « \/ »). Pas de `LIKE` : `%` et `_` tapés sont du texte.
  - **Mise en œuvre la plus simple** : filtre PHP sur `displayItems` de toutes les conversations, puis pagination. Faisable tant que la table est petite (dev : quelques identifiants consommés). Si C1 montre que la recherche dépasse 300 ms mesurées, une colonne de texte visible tenue à l'enregistrement la remplace (même règle).
  - **Vérifié** (tinker, échange construit à la main passé dans `displayItems`, sans écriture) : « Paris », « text », « calls » sont trouvés dans `messages` brut mais **pas** dans le texte visible ; « 30/11 » est trouvé dans le visible et **pas** dans `messages` brut ; « appel » est trouvé dans les deux. Le relevé sur conversations réelles se fera avec C1.
- Rangées triées par `updated_at` décroissant (dernière activité, mise à jour aussi à l'envoi après C3, A12).
- **Pagination.** Les 100 plus récentes, puis un lien « Plus anciennes » en bas (`?before={updated_at,id}`). Le sous-titre donne le total : « 412 conversations », ou « 12 trouvées » pendant une recherche. Règle commune « Listes longues : pagination serveur gardée, avec un total visible » (architecture.md). Le 100 est à confronter au volume réel (C1).
- **Pas de réordonnancement en direct** (D16) : si une conversation est mise à jour pendant que l'utilisateur parcourt ou cherche, la liste ne bouge pas ; un lien en tête « 1 conversation mise à jour » (gabarit `.rq-new` de Marques demandées, l. 1130) recharge l'ordre. La rangée ouverte, elle, se met à jour sur place (pastille « en cours », date).
- **Pas de filtre « Mes conversations ».** Les comptes sont partagés (Liste noire, plan § 2), donc le filtre tromperait. L'auteur reste écrit sur chaque rangée et se cherche par son nom.
- **Pas de regroupement ni de filtre par date** (« Aujourd'hui », « Hier »…) : la liste est triée par dernière activité et la date est à droite de chaque rangée, comme dans Marques demandées (`.rq-r2 .age`).

## 8. Plan de la page, bloc par bloc

**Gabarit : deux volets, comme Marques demandées**, la seule page refaite du type liste et dossier (`BrandRequests.vue` l. 1087-1174 ; CSS l. 1420-1460). On reprend :
- `.ui-page` > `.ui-head`, puis `.ui-split` (`theme.css` l. 314-316) avec un volet liste de **320 px** sur cette page (D7) : la conversation, qui porte des tableaux larges, est le contenu principal, et la liste ne sert qu'à Q6. Passage par une variable `--split-l` de `.ui-split` (C7), pas une règle propre à la page ; un seul volet sous 900 px (l. 386) ;
- un volet gauche collé sous la barre du haut, qui défile seul (`.rq-l`) ;
- les rangées sur deux lignes (`.rq-row`, `.rq-r1 .lbl`, `.rq-r2 .sub`, `.age`), la rangée ouverte en `.r-sel` (`theme.css` l. 308) ;
- la barre collée en haut du volet de droite (`.ui-bar`, `theme.css` l. 318) ;
- les états vide, erreur et chargement de la liste (`.rq-empty`, `.rq-sk`, « Impossible de charger … : … » + « Réessayer », l. 1130-1136).

Ces styles sont propres à `BrandRequests.vue`. Demande C7 : les remonter dans le kit au lieu de les recopier, conformément à kit-unification.md (« un composant par rôle »).

**Composants, rôle par rôle** (D10). kit-unification.md n'a pas encore tranché la recherche (« Recherche : `SearchField.vue`, `.find`, champ de la palette ») ; sa seule décision écrite est le bouton principal (« un seul style, fond `--acc` »). Faute de décision, on suit la page de référence de ce gabarit, Marques demandées, et la passe d'unification migrera les deux pages ensemble :
- recherche : `input.ui-input type="search"` (Marques, l. 1105) ;
- retour à la liste sur téléphone : `.ui-btn.icon` ArrowLeft, `aria-label="Retour à la liste"` (Marques, `.rq-back`, l. 1174) ;
- bouton principal : `Btn` à fond `--acc` (« Envoyer », seul de la vue) ; boutons secondaires : `.ui-btn` ;
- saisie : `TextArea` du kit, complété par C7 (hauteur qui suit le texte, correcteur activable) ;
- dépliage : un composant de dépliage du kit, créé par C7 (D14) : bouton pleine ligne, chevron 14 px qui pivote de 90°, `aria-expanded`, même rendu partout. Aucune page refaite n'en a un (le plus proche est `.more-f` d'Appels, l. 846, qui bascule un panneau de filtres) ;
- `Notice`, `ScrollBox`, `CopyButton` (copie de la réponse, du SQL, du tableau), `ShortcutSheet`, `.ui-table`.

Aucun style Tailwind gris (`bg-gray-*`) ne doit rester. La page entre dans `config/ui.php` (`'Assistant'`) pour le thème sombre.

### En-tête (`.ui-head`)
- `h1.ui-h1` « Assistant », avec `<Head title="Assistant">`, comme le libellé du menu (conventions § 1 : titre de l'onglet = h1).
- Pas de choix de période ni de `FilterPills`. La période se dit dans la question, et les filtres du panel ne s'appliquent pas ici. Mettre des filtres laisserait croire que les réponses en tiennent compte.
- `.ui-head-aside` :
  - bouton **secondaire** `.ui-btn` « Nouvelle conversation » avec `ui-kbd` « N » (O8, D1). « Conversation » est le mot de la liste, du compte et de l'ancienne page ; « Nouvelle question » se confondait avec la question de suivi. **Absent** quand aucune conversation n'est ouverte (il n'y ferait rien) ;
  - bouton icône Raccourcis (`?`), comme Marques demandées (l. 1096).

### Clavier et focus (D2, O12)
Une seule règle, celle d'Appels (`Calls.vue` l. 753, variable `typing`) : **les touches à un caractère n'agissent jamais quand le focus est dans un champ** (`INPUT`, `TEXTAREA`, `SELECT`, contenu modifiable). La pile `kit/keys.js` ne fait que l'ordre de priorité (fenêtres avant la page) ; elle ne porte pas cette règle, d'où la citation d'Appels.
- **Échap** dans le champ de saisie ou de recherche : quitte le champ (le texte reste).
- **N** : nouvelle conversation (hors champ). Pas de combinaison depuis le champ : Échap puis N suffit, et une combinaison à modificateur risquerait de prendre une touche du navigateur.
- **/** : place le curseur dans la recherche (hors champ), comme Appels et Marques.
- **↑ / ↓** : seulement quand le focus est sur une rangée de la liste (les rangées sont des boutons focalisables) ; ils passent à la rangée voisine. **Entrée** ouvre la rangée.
- **Entrée** dans la saisie : envoie ; **Maj+Entrée** : nouvelle ligne.
- Focus : dans le champ de saisie à l'ouverture d'une conversation ou d'une nouvelle conversation, et après chaque réponse (sauf si l'utilisateur a mis le focus ailleurs pendant le traitement).
- `ShortcutSheet` liste ces touches ; état de capture `raccourcis`.

### Bloc 1 : Conversations, volet gauche (Q6)
- **Question réglée** : ai-je, ou un collègue a-t-il, déjà posé cette question ? Sans ce bloc, toute réponse est perdue après la session.
- **Haut du volet** (`.rq-lh`) : champ de recherche « Chercher dans les conversations » (infobulle : « Titre, questions, réponses et nom de l'auteur »). Recherche serveur envoyée sur Entrée (et à l'effacement), comme Appels (kit-unification, Recherche) ; elle vit dans l'adresse (`?q=`). Pendant la recherche, la liste en place est atténuée (`.ui-dim`).
- **Ligne de compte** (gabarit `.rq-lt`, 34 px) : « 412 conversations » ou « 12 trouvées pour « marge » ». C'est le total, sans répétition ailleurs. Masquée quand le total est 0 (le message vide le dit) ; fantôme pendant le premier chargement.
- **Rangée** (`.rq-row`, 2 lignes, bouton, `cursor: pointer`) :
  - titre (500, **deux lignes au plus**, « … » ensuite, complet en `title`) : les questions commencent souvent pareil (« Appels décrochés par… »), une seule ligne ne permettait pas de les distinguer (revue de la page réelle, N3, O3) ;
  - sous-ligne (12 px, `--tx-3`, comme `.rq-r2` de Marques demandées) : créateur (« — » si le compte n'existe plus) ; pastille `.ui-now` « en cours » si une question y tourne (C3 : drapeau `running`, posé aussi par la page dès qu'elle suit un traitement de cette conversation) ; à droite, la date de dernière activité en heure de Paris (« 14:05 », « hier », « 12 nov. », « 12 nov. 2025 »), infobulle « Dernière activité : 12 nov. 2026 à 14:05 » ;
  - la rangée ouverte est en `.r-sel`. Ce n'est pas une « ligne sélectionnée par réflexe » : elle désigne le volet de droite, comme dans Marques demandées (la mémoire vise les lignes qui ouvrent une **fenêtre**).
- **Bas de liste** : lien `.ui-lnk` « Plus anciennes » s'il en reste ; pendant le chargement, le lien devient « Chargement… » désactivé.
- **Pas de coût dans la rangée** : il est dans la barre de la conversation, pour ne pas répéter un chiffre.

### Bloc 2 : la conversation, volet droit (Q2, Q3, Q4, Q7)
- **Barre** (`.ui-bar`, collée en haut du volet) :
  - à gauche, `h2.ui-h2` titre de la conversation (1 ligne, « … », complet en `title`) ;
  - sous-titre `.ui-sec-sub`, minuscule : « coût estimé 0,42 $ » (O5, A1). Pas de date ni d'auteur dans la barre : ils sont au-dessus de chaque question (D3), ce qui supprime l'écart entre date de création et date de liste (O5, A12) ;
  - à droite (`.ui-sec-tools`) : `.ui-btn` avec icône Lien et texte visible « Copier le lien » (adresse `?c=`), D10 ;
  - sur téléphone, le bouton retour ArrowLeft en tête de la barre ;
  - quand aucune conversation n'est ouverte, la barre est absente.
- **Fil** : le **texte** (questions, textes intermédiaires, paragraphes de réponse) est limité à 72 caractères environ (`max-width: 72ch`), aligné à gauche du volet avec ses marges. Les **tableaux** (réponse et résultats) prennent leur largeur, au moins celle de la colonne de texte et au plus celle du volet, où ils défilent (D7 ; revue de la page réelle : un tableau de 5 colonnes étiré sur 1 000 px écartait trop les chiffres). Chaque échange contient, dans l'ordre :
  1. **L'auteur et l'heure** (après C3) : « Valentin · 14:05 » (« 12 nov. 14:05 » si ce n'est pas aujourd'hui), `--tx-3`, une ligne. Avant C3 : rien (pas d'attribution fausse, D3).
  2. **La question.** Bloc au fond `--bg-muted`, rayon 9 px (celui de `Notice`), texte 14 px en `pre-wrap`. Pas de bulle à droite : c'est un document de travail qu'on relit, pas une messagerie (D13 : fond distinct du SQL).
  3. **Les textes intermédiaires de Claude**, **visibles**, dans l'ordre où ils arrivent, en `--tx-2`, 13 px / 20 px, Markdown simple (O6). Ils portent les réserves (« la table X n'est pas accessible », « je passe en bornes UTC ») qui comptent pour Q4. Ils ne sont pas répétés dans les étapes dépliées.
  4. **Les étapes** (composant de dépliage, C7). Une ligne `--tx-3` avec chevron, **repliée par défaut, y compris pendant le traitement** (D6) :
     - terminée : « 4 requêtes · réponse en 1:52 » (13 px comme les textes intermédiaires : c'est une commande qui se déplie, au-dessus des métadonnées en 12,5 px) ; avec une erreur : « 4 requêtes dont 1 en erreur · réponse en 1:52 », tout en `--tx-3` (O11 : une requête en erreur que Claude corrige est normale ; le rouge est réservé à l'échec de la réponse). Sans `turns` (avant C3) : « 4 requêtes » seul. Aucune requête : pas de ligne ;
     - pendant le traitement, cette même ligne sert d'**avancement** (Q2), mise à jour en direct : « Réflexion · 0:12 », puis « 2 requêtes · requête 3 : <objet> · 0:47 », avec un point animé discret. Le temps est au format `clock` de Live et compte depuis l'heure du serveur (C4). Elle se déplie au clic. Une seule écriture de la requête en cours (D6) ;
     - à droite de cette ligne pendant le traitement : `.ui-btn` « Arrêter » (C5), qui passe à « Arrêt… » désactivé jusqu'à la fin de l'étape en cours (A6) ;
     - le dépliage ne se replie **jamais** de lui-même : ce que l'utilisateur a ouvert reste ouvert à l'arrivée de la réponse (D6) ;
     - dépliée, une rangée par requête (elle-même dépliable) : objet (`purpose`) ; à droite, « 1 234 lignes · 1,2 s » (nombre `fr-FR`, ms sous 1 s, sinon secondes à 1 décimale) ; en erreur, « erreur » en `--tx-2` à la place ;
     - une rangée de requête dépliée montre :
       - le SQL **entier**, à la ligne (`pre-wrap`), dans un bloc à chasse fixe, 12 px, `--bg-sub` avec cadre `--line`, et `CopyButton` « Copier la requête » : ouvert à la demande, il se lit sans défilement caché (D5, N6) ;
       - le résultat dans un `ScrollBox` > `table.ui-table.dense` : les **8 premières lignes**, puis le lien « Afficher les N lignes » (« Afficher les 200 premières lignes sur 3 462 » si tronqué) ; pas de défilement vertical dans le fil (D5) ; `CopyButton` « Copier le tableau » (texte séparé par tabulations, pour un tableur) ;
       - ou le message d'erreur, en `--tx-2`.
     - Valeurs du résultat **brutes**, sans `nf()` : ce sont des preuves, et un identifiant ou une année ne doit pas devenir « 2 026 ». Colonnes numériques à droite, en chiffres tabulaires : une colonne est numérique si toutes ses valeurs non nulles sont des nombres ou des chaînes numériques (PDO renvoie les DECIMAL en chaînes, A15). `null` → « — » de la couleur des « — » de la page (regles-pixel T8).
     - **Heures des résultats (O1).** La session de l'assistant est en UTC : une colonne `TIMESTAMP` lue telle quelle est en UTC, alors qu'une expression convertie (`CONVERT_TZ`, formule du glossaire § 9) est déjà en heure de Paris. La page ne peut pas les distinguer au format ; elle le peut au **type** : `PDOStatement::getColumnMeta()` donne `native_type = TIMESTAMP` pour la première, `DATETIME` pour la seconde (C3 : types de colonnes gardés dans l'événement `result` et dans l'échange). **Correction (revue de la page réelle, A1)** : une expression convertie sortie d'une sous-requête ou d'un `WITH` a pour table l'alias ; seuls sont marqués les `TIMESTAMP` et les `DATETIME` qui portent le nom d'une colonne UTC de la base (V4 : `at`, `entered_at`, `seen_at`) ; le prompt demande de nommer autrement une colonne convertie. Les colonnes marquées gardent leur valeur brute (elle correspond aux bornes UTC écrites dans le SQL juste au-dessus) et leur en-tête porte « (UTC) », infobulle « Heure UTC : ajouter 1 h en hiver, 2 h en été pour l'heure de Paris ». Pas de conversion à l'affichage : elle rendrait le résultat incohérent avec le SQL et doublerait le décalage d'une colonne déjà convertie si le type manquait. Sans type connu (échange antérieur à C3), aucune mention. État de capture `resultat-heures`. Le prompt (C8) demande en plus de rendre en heure de Paris toute heure destinée à être lue.
     - Sous le tableau, en `--tx-3`, si le résultat est tronqué : « {lignes affichées} premières lignes sur {row_count} » (A9 : jamais « 200 » en dur, jamais « 0 premières lignes ») ; si Claude n'a lu qu'une partie (F18) : « Résultat trop long : Claude n'en a lu qu'une partie. » ; si le résultat n'a pas été gardé (échange antérieur à C3) : « Résultat non gardé. »
  5. **La réponse.** Markdown rendu dans le style du kit, sans gabarit propre à la page :
     - paragraphes 14 px / 22 px ;
     - titres Markdown en texte 14 px semi-gras (600), un seul niveau, **pas** le style `ui-h2` réservé aux titres de blocs (D13) ;
     - **tableaux Markdown rendus comme `.ui-table`**, toute la largeur du volet, défilement en largeur seulement (pas de hauteur limitée : un seul défilement vertical, celui du volet, D7) : filets `--line`, en-tête `--tx-3` 12,5 px, colonnes de nombres alignées à droite (toutes les cellules sont des nombres au format français) ;
     - code en ligne `--bg-sub` ;
     - c'est la même lecture que les tableaux du Dashboard (conventions § 2). Le gras de Claude reste tel quel : c'est son texte, pas une règle de la page (T14 ne s'applique qu'aux tableaux de la page) ;
     - liens : § 9 ;
     - pied de réponse, en `--tx-3`, à gauche : `CopyButton` « Copier la réponse » (Markdown brut).
- **Pendant une question** : question, puis textes intermédiaires au fur et à mesure, puis la ligne d'avancement (étapes repliées). Les emplacements sont ceux de l'échange terminé : à l'arrivée de la réponse, seule la réponse s'ajoute sous la ligne, qui passe de l'avancement au résumé. Aucun saut (D6, D11).
- **Défilement** : le fil descend avec les nouveaux éléments seulement si l'utilisateur est déjà en bas. S'il remonte pour lire, on ne le ramène pas : un lien « Aller à la fin » apparaît.
- **Erreurs dans le fil** : `Notice tone="error"`, avec le texte de la page (conventions § 1 : « Impossible de … : … ») :
  - échec de l'envoi : « Impossible d'envoyer la question : <message>. » ; **pas d'action** dans la Notice : le texte revient dans le champ et « Envoyer » renvoie le contenu du champ tel qu'il est (D12). Si la réponse HTTP est perdue (réseau), la page relit d'abord la conversation : si la question est partie, elle la suit au lieu de la renvoyer ; chaque envoi porte un identifiant (`client_id`) que le serveur reconnaît (`Cache::add`) pour ne jamais créer une 2e question ni une 2e conversation (A14) ;
  - 409 : pas d'erreur. La page **suit** le traitement en cours de cette conversation (son `run_id` est donné par `show`), garde le texte tapé dans le champ, et « Envoyer » reste désactivé, sans changer de libellé (la ligne d'avancement dit qu'une réponse est en cours) (état `en-cours-autre`) ;
  - erreur du traitement (`error`) : le message tel qu'il arrive (« La réponse s'est interrompue sur le serveur. », « Claude n'a pas pu répondre à cette question. », « Arrêté après 25 requêtes sans réponse : reformuler la question. », « Réponse coupée : trop longue. », « Erreur : … »), action « Reposer la question » (remet la question dans le champ, sans l'envoyer : une seule voie d'envoi, D12) ; la ligne des étapes dit « interrompue après m:ss », même sans requête ;
  - réponse perdue (processus arrêté avant d'enregistrer) : la question reste à sa place, avec « La réponse s'est interrompue sur le serveur. » et « Reposer la question » (A5 : entrée `turns` gardée, état `reponse-perdue`) ;
  - conversation trop longue (F16) : « Conversation trop longue : commencer une nouvelle conversation. », action « Nouvelle conversation » (état `conversation-trop-longue`) ;
  - arrêtée par l'utilisateur : la ligne des étapes le dit (« 1 requête · arrêtée après 1:52 », ou « Arrêtée après 0:09 » sans requête), pas de Notice rouge (c'est une action voulue) ;
  - erreur de chargement de la liste ou de la conversation : `Notice` « Impossible de charger … », action « Réessayer », sans croix (kit-unification, Messages) ; la barre de la conversation est masquée (sauf le retour, sur téléphone) ;
  - Notices du fil sur la colonne de texte (même bord droit que la question).
  - perte du suivi (HTTP) : « Impossible de suivre la réponse : <message>. », action « Réessayer » (reprend le suivi au même `after`) (état `suivi-perdu`).

### Bloc 3 : la saisie, bas du volet droit (Q1, Q5)
- Collée en bas du volet **dans tous les états**, y compris quand aucune conversation n'est ouverte (D11) : le volet au-dessus est alors vide, sans exemple ni paragraphe d'aide (mémoire « Pas de paragraphe d'aide ») ; l'historique à gauche joue le rôle d'exemples réels. Les limites de l'assistant (affichages, Service) se règlent par C2 et C8 (l'assistant dit lui-même « voir Service »), pas par un texte.
- Fond `--bg`, filet `--line` au-dessus, même largeur de texte que le fil (72ch).
- `TextArea` du kit : 2 lignes au départ, qui grandit avec le texte jusqu'à 10 lignes puis défile (4 lignes au plus sur téléphone, D9) ; correcteur orthographique **activé** (question en français) ; ces deux options sont à ajouter au composant (C7).
  - Placeholder « Poser une question sur l'activité » ; « Poser une question de suivi » dans une conversation ouverte.
- `Btn` principal « Envoyer » avec `ui-kbd` « ↵ » : **seul bouton principal de la vue** (D1).
  - Désactivé dès le clic, avant la réponse HTTP (A4).
  - Pendant un traitement : le champ reste **modifiable** (on peut préparer la question suivante) et l'envoi est désactivé ; le libellé « Envoyer » ne change pas (D14 : le champ ne rétrécit plus).
- Au-delà de 8 000 caractères : compteur `--neg` sous le champ, « 8 214 / 8 000 caractères », et envoi désactivé (aujourd'hui, c'est une erreur 422 du serveur).

### Téléphone (< 900 px)
- Un seul volet à la fois, comme `.ui-split` le prévoit (`theme.css` l. 386). Sans conversation dans l'adresse : la liste. Avec `?c=` ou après « Nouvelle conversation » : la conversation, avec le bouton retour ArrowLeft en tête de la barre (Marques).
- La saisie reste collée en bas, 4 lignes au plus. Les tableaux de résultats et des réponses défilent en largeur dans leur cadre (`ScrollBox`, fondu au bord droit).

## 9. Parcours et cohérence avec le reste du panel
- **Vers les pages** : la réponse dit quelle page du panel montre le même chiffre, avec un lien relatif. Le glossaire porte la **liste exacte des pages, routes et paramètres** (C8, A16) pour que Claude n'invente pas d'adresse.
- **Liens dans une réponse** (D15, O13) :
  - relatifs (`/…`) **dont le chemin est une page du panel** (liste blanche tirée de la même liste que le glossaire) : même onglet. Un traitement en cours continue sur le serveur ; le retour arrière rouvre `?c=` et reprend le suivi (`after=0`, A10). Parcours à vérifier : état `lien-pendant-traitement` (lien ouvert pendant une question, puis retour) ;
  - absolus (`http…`) : nouvel onglet, `rel="noopener noreferrer"` ;
  - tout autre lien (relatif hors liste, autre schéma) : rendu en texte simple. `DOMPurify` reste en place.
- **Depuis les pages** : pas de bouton « Demander à l'assistant » sur les autres pages pour l'instant (« la solution la plus simple d'abord »). À reconsidérer après C1.
- **Mots du panel** : la page dit « question », « réponse », « requête », « conversation », « coût estimé ». Elle ne dit pas « run », « prompt », « jetons » ni « tokens ». « Claude » n'apparaît que dans les messages du serveur et dans « Claude n'en a lu qu'une partie ».
- **Coût en dollars** : c'est la seule somme en $ du panel, toujours précédée de « coût estimé » pour ne pas se lire comme une recette (O5). Monnaie de facturation, gardée telle quelle : une conversion inventerait un taux. Format : « 0,42 $ », 2 décimales, `fr-FR`. Exactement 0 : « 0,00 $ » ; entre 0 et 0,005 $ : « < 0,01 $ » (A15). Infobulle exacte (A1) : « Estimé d'après les jetons et le tarif du modèle. Questions abouties seulement. » ; après C3 et C6 : « Estimé d'après les jetons et le tarif du modèle. » Le coût reste affiché avant C3 et C6 avec ce libellé (rejet partiel de D4, voir `revues.md`).
- **Dates** : format des listes de Marques demandées ; heure de Paris (`Europe/Paris`) à partir de dates ISO avec fuseau (F14).

## 10. États à déclarer (`window.__uiStates`, `window.__uiSetState`)
Chaque état est montré avec des données réelles (C1). À 1 440, 1 280 et 390 px, en clair et en sombre. Les dépliages portent `data-shot`.

| État | Contenu |
|---|---|
| `nouvelle` | aucune conversation ouverte, saisie en bas, volet vide au-dessus, liste remplie, pas de bouton « Nouvelle conversation » |
| `liste-chargement` | `.rq-sk` × 8 dans le volet gauche |
| `liste-erreur` | « Impossible de charger les conversations : … » + « Réessayer » |
| `liste-vide` | « Aucune conversation. » (table vide) |
| `liste-longue` | titres de 123 caractères, noms d'auteur longs, auteur « — », lien « Plus anciennes » |
| `liste-en-cours` | une rangée avec la pastille « en cours » |
| `liste-mise-a-jour` | lien « 1 conversation mise à jour » en tête |
| `plus-anciennes-chargement` | « Chargement… » en bas de liste |
| `recherche-chargement` | liste atténuée pendant la recherche |
| `recherche-vide` | « Aucune conversation pour « … ». » |
| `conversation` | 3 échanges de 2 auteurs, textes intermédiaires avec une réserve, réponse avec tableau Markdown de 12 colonnes, titres et objets de requête longs, à 1 280 |
| `conversation-chargement` | squelette du volet droit (gabarit de Marques demandées, l. 1168) |
| `conversation-erreur` | « Impossible de charger la conversation : … » + « Réessayer » |
| `introuvable` | identifiant inconnu : « Conversation introuvable. » (§ 11) |
| `etapes-ouvertes` | étapes dépliées, une requête ouverte : SQL long, résultat de 200 lignes sur 1 234, 12 colonnes, à 1 280 |
| `resultat-heures` | résultat avec une colonne `TIMESTAMP` « (UTC) » et une colonne convertie |
| `resultat-coupe` | « Résultat trop long : Claude n'en a lu qu'une partie. » |
| `requete-erreur` | une requête en erreur MySQL, ouverte, réponse aboutie ensuite |
| `en-cours-reflexion` | question envoyée, « Réflexion · 0:04 » |
| `en-cours-requete` | « 2 requêtes · requête 3 : <objet> · 2:47 », un texte intermédiaire visible, « Arrêter » |
| `en-cours-autre` | conversation où un collègue a une question en cours (409), texte gardé dans le champ, « Réponse en cours » |
| `arret-en-cours` | « Arrêt… » désactivé |
| `arretee` | réponse arrêtée par l'utilisateur (après C5) |
| `reponse-erreur` | traitement interrompu, `Notice` + « Reposer la question » |
| `limite-etapes` | arrêt après 25 requêtes (après C3) |
| `conversation-trop-longue` | `Notice` + « Nouvelle conversation » (après C3) |
| `suivi-perdu` | « Impossible de suivre la réponse : … » + « Réessayer » |
| `envoi-erreur` | échec de l'envoi, texte remis dans le champ, Notice sans action |
| `trop-long` | saisie de plus de 8 000 caractères |
| `liens` | réponse avec un lien vers une page du panel, un lien absolu, un lien hors liste |
| `lien-pendant-traitement` | parcours : lien ouvert pendant une question, retour arrière, suivi repris avec toutes les requêtes |
| `raccourcis` | `ShortcutSheet` ouverte |
| `telephone-liste`, `telephone-conversation`, `telephone-saisie` | 390 px, chaque volet ; saisie de 4 lignes avec clavier ouvert (hauteur réduite de la fenêtre) |

## 11. Redirections
- `/assistant` ne change pas, et l'entrée du menu existe déjà (`AppLayout.vue` l. 74, sous Live).
- Nouvelle adresse d'une conversation : `/assistant?c={id}`. Un identifiant inconnu (404) ouvre la page sans conversation, avec `Notice` « Conversation introuvable. » (pas « n'existe plus » : la suppression n'existe pas, A15).
- Routes de données gardées : `/data/assistant/conversations` (avec `q`, `before`), `/data/assistant/conversations/{id}`, `/data/assistant/ask` (avec `client_id`), `/data/assistant/runs/{runId}`. Ajout : `POST /data/assistant/runs/{runId}/stop` (C5).
- Aucune ancienne adresse à rediriger.

## 12. Questions de fonctionnement pour voxnode118
L'assistant est entièrement dans 118dash, mais ses réponses doivent suivre les définitions du cœur :
- **V1.** Le glossaire `resources/assistant/glossaire.md` (§ 1 Appel, § 4 Service : attente, solde, décrochés ; § 5 Rejetés et liste noire) est-il exact pour le cœur à ce jour ? Quelles définitions ont changé depuis la refonte de Service et d'Appels ?
- **V2.** Parmi les tables du cœur absentes des droits de `assistant_ro` (`ops_minutes`, `wait_histograms`, `staffing_slots`, `ring_slots`, `real_wait_slots`, `number_displays`, `number_display_stats`, `brand_requests`, `brand_number_searches`, `presence_events`), lesquelles contiennent une donnée sensible (numéro d'appelant, jeton, IP) à ne pas exposer, et lesquelles peut-on ouvrir en entier ?
- **V3.** Les chiffres de Service viennent de `GET /pilotage` (calcul de voxnode118). L'assistant peut-il retrouver les mêmes chiffres en SQL depuis `ops_minutes` et `wait_histograms`, ou faut-il qu'il dise « voir Service » pour ces questions ?
- **V4.** Les colonnes `*_at` écrites par le cœur sont-elles toutes des `TIMESTAMP` (donc lues en UTC par la session de l'assistant), ou certaines sont-elles des `DATETIME` en heure locale ? (Conditionne la mention « (UTC) », O1.)

## 13. Demandes au coordinateur
- **C1. Données réelles** (**condition d'entrée du prototype**, O10) : en prod, le nombre de conversations, par auteur et par mois, le coût total et maximal, la longueur des titres, la taille de `messages`, et les conversations en erreur ou vides (F2). Puis 5 à 10 conversations réelles copiées en dev (lecture seule en prod, aucun numéro d'appelant recopié : les résultats de requêtes en contiennent peut-être, à masquer). À défaut, après C2, 5 à 10 vraies questions posées en dev par le coordinateur (cet agent n'écrit pas en base et n'appelle pas l'API). Les relevés listés en tête de ce plan sont écrits ici avant le prototype.
- **C2.** Droits de `assistant_ro` : en dev, la connexion est refusée (mot de passe ou hôte `localhost` contre `127.0.0.1`) ; en prod, ajouter les tables de F7 selon V2, puis relancer `docs/assistant_readonly_user.sql`. Vérifier `@@system_time_zone` et `@@global.time_zone` en prod (l'application écrit dans la session par défaut ; en dev, SYSTEM = UTC+4) (A16).
- **C3.** Corrections serveur (`AssistantController`, `StatsAssistant`), à faire par l'agent de développement :
  - **colonne `turns` (JSON)** sur `assistant_conversations` : une entrée par question, `{user_id, started_at, finished_at, status (done, error, stopped), cost_usd}`. Une seule colonne pour l'auteur de chaque question (F12, D3), l'heure de chaque question, la durée de la réponse (O4, D5), le statut des questions en erreur (F2). Pas de champ dans `messages`, qui est renvoyé tel quel à l'API ;
  - F15 : verrou par `Cache::add` ; `client_id` d'envoi reconnu par `Cache::add` (A4, A14) ;
  - F17 et F1 : une seule règle « traitement arrêté », seuil 35 min (3 × 600 s + marge), appliquée dans `ask()`, `show()`, `run()` et le drapeau `running` de la liste (A5) ;
  - F2 et F6 : échange refermé et enregistré, coût compté même en erreur ou à l'arrêt ;
  - F3 et F18 : résultat affiché (lignes, **types de colonnes** par `getColumnMeta`, drapeau « coupé pour Claude ») gardé dans l'entrée `turns` de la question (`results`, par identifiant de requête : colonnes, types, lignes affichées, `row_count`, `ms`, `truncated`, coupé pour Claude ; `messages` garde le texte lu par Claude, inchangé) et envoyé dans l'événement `result` (O1, A9) ;
  - F4 et F16 : fins anormales dites (`max_tokens`, `pause_turn`, contexte dépassé, 25 étapes) et échange refermé ;
  - F14 : dates en ISO 8601 avec fuseau ; `updated_at` mis à jour aussi à l'envoi (A12) ;
  - suivi repris avec `after=0` (A10) ;
  - recherche § 7 (texte visible et auteurs, sans `LIKE`) ;
  - F8 en option.
- **C4.** Heure du serveur (`at`, en ms) dans chaque événement, et heure de début du traitement dans `run()` : pour le temps écoulé fiable après un rechargement.
- **C5.** « Arrêter » (A6) : un drapeau dans le cache, lu avant chaque appel à Claude et chaque requête. L'appel à Claude déjà parti n'est pas interrompu (il est payé et peut durer plusieurs minutes) ; la requête SQL en cours finit. À l'arrêt : chaque `tool_use` ouvert reçoit un `tool_result` « Arrêté par l'utilisateur. » pour que l'échange reste valide, l'échange et le coût engagé sont enregistrés (`status = stopped`), un événement « arrêtée » est émis. À valider, car c'est une fonction nouvelle.
- **C6.** Coût (F5, A2) : vérifier les tarifs de `StatsAssistant::PRICES` et le modèle réellement facturé quand `fallbacks` répond ; séparer les écritures de cache 1 h (prompt système) et 5 min (reste) d'après le détail de l'usage renvoyé par l'API, et leur appliquer leur tarif (1 h : 2 × l'entrée selon la grille publique, à vérifier ; 5 min : 1,25 ×).
- **C7.** Kit : remonter le gabarit liste et dossier de Marques demandées (`.rq-l`, `.rq-lh`, `.rq-lt`, `.rq-row`, `.rq-sk`, `.rq-empty`, `.rq-new`, `.rq-back`) avec une variable `--split-l` de largeur du volet liste ; `TextArea` : hauteur qui suit le texte entre `rows` et `maxRows`, option `spellcheck` ; composant de dépliage (chevron, `aria-expanded`), documentés en tête de fichier.
- **C8.** Prompt et glossaire (Q3, O7, D8) :
  - consigne de forme : **première ligne** = le chiffre, la période exacte en dates de Paris incluses (« du lundi 24 au dimanche 30 novembre inclus »), le périmètre (centre, source, plateforme, filtres) ; puis la définition du glossaire employée (nom de la section) ; puis le détail ou le tableau ; enfin la page du panel avec son lien ;
  - toute réserve dite en cours de route (table inaccessible, définition changée, données manquantes) est **reprise dans la réponse finale** (O6) ;
  - les heures destinées à être lues sont rendues en heure de Paris dans les requêtes (O1) ;
  - liste exacte des pages, routes et paramètres du panel (A16), pour les liens ;
  - mise à jour du glossaire pour les pages refaites (mémoire « Glossaire de l'assistant ») ; les tables encore inaccessibles : dire « voir Service » ou la page concernée.
- **Questions au propriétaire** (par le coordinateur) :
  - faut-il pouvoir **supprimer** ou **renommer** une conversation ? L'ancienne page ne le permet pas, et rien n'est ajouté sans demande ;
  - faut-il afficher **le coût de l'assistant sur le mois** (seule dépense pilotée depuis la page) ? Rien n'est ajouté sans demande (O9).

## 14. Revue du plan
- **Tour 1** (01/12/2026) : agents neufs utilisateur (O1-O13), designer produit (D1-D16), analyste (A1-A16). Décisions dans `revues.md`. 2 bloquantes (O1, O2), acceptées et reportées ; toutes les importantes acceptées, sauf le coût par échange de D4 (rejeté) et le masquage du coût de D4 (rejeté) ; mineures acceptées.
- **Tour 2** : à faire sur cette version, avec voxnode118 (V1-V4) par le coordinateur et des agents neufs. Le prototype attend en plus C1 et C2.

## Réponses de voxnode118 (fonctionnement, vérifié dans le code et en prod ; reportées telles quelles par le coordinateur)
=== ASSISTANT ===
V1. Glossaire : corrections.
1. § 1, forced_wait / queue_wait « seulement selfhosted » : faux. Ils sont remplis sur notre serveur (par le serveur) et chez Voxnode (par app:track-voxnode-waits). En prod : notre serveur depuis le 03/11, Voxnode depuis le 08/11 09:15 UTC.
2. § 1, « selfhosted depuis le 2026-10-01 » : faux. Premiers appels de test le 19/10, vrai trafic depuis le 03/11.
3. § 1, Décroché : duration_agent > 0 OR (duration_agent IS NULL AND phone_answered_at IS NOT NULL) (StaffingStats.php:198,206).
4. § 1, « pause » trompe : phone_duration_pause est le temps où l'agent a mis le client en attente avec le bouton Attente. Écrit avec phone_duration_agent par /end-call (PhoneController.php:610-613). Les deux restent NULL si la page n'a jamais envoyé la fin d'appel.
5. § 1, « +33118500999@… = service interne 118 500 » : faux. Ce sont les appels au numéro court 118500 (source 9, Voxnode), répondus par une adresse SIP extérieure, sans softphone ni agent_id. Ce n'est pas le Backup (01 84 13 15 72).
6. § 1, « 1 appel = 1 ligne calls, rejets dans disabled_calls » : imprécis. calls contient aussi les appels Voxnode arrivés hors heures (équipe « closed » de Service, 398 du 10 au 28/11). Les appels refusés par notre serveur hors heures ne sont dans aucune table.
7. Même nom, deux sens : le lost_forced de WaitLoss exclut l'accueil, alors que wait_histograms kind = 'lost_forced' comprend accueil et attente imposée (StaffingStats.php:246).
8. § 4, « Première cause » : ordre faux. Ordre réel (QueueCauses.php) :
   - distribué aussitôt ;
   - pas assez d'agents libres ;
   - libres seulement sur l'autre plateforme ;
   - agent sonné, pas décroché ;
   - agent libre, non distribué ;
   - non mesuré ;
   - sans cause.
   Précisions :
   - une minute non relevée avec une autre minute en manque donne « pas assez » ;
   - « agent sonné » est calculé (journal d'Asterisk) ;
   - « aussitôt » comprend chez nous le client perdu pendant la toute première sonnerie ;
   - à la minute d'arrivée, un solde de 0 compte comme manque ;
   - « non distribué » existe aussi chez nous (pause automatique d'Asterisk).
9. « Jamais servis » : aucun appel décroché du même numéro (9 derniers chiffres), commencé après l'appel perdu, le même jour de Paris, heures de fermeture comprises, sur les deux plateformes. Moins de 9 chiffres = masqué.
10. « Heures d'ouverture » : les horaires actuels, appliqués aussi aux jours passés. Seules les demi-heures entièrement ouvertes comptent pour les temps d'agents (08:00-20:00 en semaine, 09:00-19:00 le samedi).
11. § 4, « calls.blacklist_id vide partout » : faux en prod (13 appels depuis le 22/10, rempli au décroché).
12. § 5, disabled_calls a une deuxième source : les rejets de notre serveur sur les numéros TelOn inactifs (call_status = 'rejected', raw_payload.source = 'pbx'). Aucune ligne de ce type pour l'instant.
13. § 0, « tous les *_at sont des TIMESTAMP » : faux pour quatre colonnes (voir V4).

V2. Données sensibles par table :
- agrégats seulement, à ouvrir en entier : ops_minutes, wait_histograms, staffing_slots, real_wait_slots, queue_causes, number_display_stats ;
- ring_slots : agent = nom de ligne (dedi…), comme calls.agent_name : à ouvrir ;
- brand_number_searches : nom cherché, résumé, suggestions : à ouvrir ;
- number_displays : sensible. Elle contient les IP des visiteurs (remote_ip, cf_ip, ip_param, requester_ip, visitor_ip), fingerprint, user_agent, referer et accept_language. N'ouvrir que at, source_id, phonenumber_id, new_number, closed, from_browser et robot ;
- brand_requests : sensible. Exclure au moins caller (numéro de l'appelant) et transcript (transcription de l'appel) ;
- presence_events : detail (JSON) contient call_id, uid, la marque, le numéro de la marque et les causes ; ni numéro d'appelant ni IP. C'est un journal de comportement des agents.

V3. Une partie seulement se retrouve en SQL.
- Les sommes simples : staffing_slots (par jour de Paris × demi-heure × équipe : all, platform:server, platform:voxnode, closed, madagascar, lamia, maroc).
- Les médianes : wait_histograms (tranches de 5 s) et real_wait_slots (à la seconde).
- Le solde par minute : ops_minutes, agents_free − callers_waiting avec complete = 1.
- Les causes et les sonneries : queue_causes et ring_slots.
Pas en SQL, renvoyer vers Service :
- aujourd'hui (calculé en direct, rien n'est stocké avant 02:50) ;
- la coupe à une heure ;
- le besoin en agents (Erlang C), les écarts et les niveaux ;
- les jours retenus sur plusieurs semaines ;
- le filtre des demi-heures ouvertes sur les temps d'agents.

V4. Fuseaux : le serveur et l'application sont en UTC, et toutes les colonnes *_at sont des TIMESTAMP lus en UTC, sauf :
- ops_minutes.at : DATETIME, en UTC ;
- number_displays.at : DATETIME(3), en UTC ;
- queue_cause_examples.entered_at et seen_at : DATETIME, en UTC ;
- brand_requests.audio_at : DECIMAL, une position en secondes dans l'audio, pas une date ;
- jobs.*_at : INT, horodatage Unix.
Les colonnes date et slot de staffing_slots, wait_histograms, real_wait_slots, ring_slots et queue_causes, et number_display_stats.period_start, sont en jour et demi-heure de Paris.
Pour O1, il te faut cette liste de colonnes, pas seulement le type.


## Note du coordinateur : droits de assistant_ro (d'après voxnode118 V2)
Si l'assistant doit lire les tables du cœur, le script SQL des droits assistant_ro (voir la mémoire du projet : « relancer le script SQL assistant_ro si le schéma est modifié ») les ouvre ainsi :
- **en entier** : ops_minutes, wait_histograms, staffing_slots, real_wait_slots, queue_causes, number_display_stats, ring_slots, brand_number_searches ;
- **number_displays** : seulement les colonnes at, source_id, phonenumber_id, new_number, closed, from_browser, robot (droits par colonne) ;
- **brand_requests** : sans caller ni transcript.

presence_events n'est pas ouverte pour l'instant : c'est un journal du comportement des agents, à décider par le propriétaire. Le glossaire est déjà corrigé (§0, §1, §4, §5, §10).

## 15. Changements serveur après la revue de la page réelle, tour 1
- `turns` : chaque entrée porte `q` (rang de sa question dans `messages`), `run_id` et `question` ; lue par `q`, mise à jour par `run_id`. Entrée « en cours » sans traitement vivant → `lost` : affichée comme réponse interrompue, à son heure (A2, A5). `cost_all` : entrées finies sur des rangs distincts ≥ questions, et aucune perdue.
- `StatsAssistant::PAGES` : `/callcenters` (« Centres », paramètres `period=range&from&to`) remplace `/callcenter-performance` ; libellés = noms du menu (A3).
- `isUtc` : `TIMESTAMP`, ou `DATETIME` nommé `at`, `entered_at` ou `seen_at` (A1).
- Prompt (C8) : définition en clair ; ni table, ni colonne, ni § du glossaire, ni UTC dans le texte lu ; 8 colonnes au plus ; rangée Total ; règles de la page citée (Sans centre hors Total) ; colonne convertie nommée autrement (N5, O1, O12, A1, A4).
- Fin de boucle : « Arrêté après N requêtes sans réponse : reformuler la question. » ; processus perdu : « La réponse s'est interrompue sur le serveur. » (O6, O10).
