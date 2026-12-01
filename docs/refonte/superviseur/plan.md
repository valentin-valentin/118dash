# Superviseur (réglages) : plan de la page

Méthode : CLAUDE.md, « Refonte d'une page : méthode OBLIGATOIRE ». Étapes faites ici : 0 (constat), 1 (comprendre), 2 (plan) et **revue du plan, tour 1** (utilisateur, designer, analyste : 37 remarques, toutes tranchées dans `revues.md`). voxnode118 n'a pas encore relu (questions § 10, à poser par le coordinateur).

**État, sans rien cacher :**
- **Étape 0** : non faite. Cet agent ne modifie aucun fichier de code. Au développement, il faudra supprimer `resources/js/pages/SuperviseurSettings.vue` (294 lignes, style shadcn) et écrire la page neuve. L'ancienne page a servi **seulement** d'inventaire (§ 4).
- **Préalables au développement** (§ 11) : C3, C4, C5, C6 (serveur), C7 (kit : faits, bouton principal, `TextArea mono`, `CopyButton` en bouton, `.ui-prose`). Sans C7, la page ne se développe pas : elle deviendrait la 14e copie locale de `.facts`.
- **Périmètre** : `/superviseur/settings` seulement. La page publique `/superviseur` (le HTML de Fred) n'est pas refaite ; elle est décrite au § 1 parce que la page de réglages agit sur elle. Seule exception : C2 (voile « Lien expiré » dans le script de liaison).

Relevés faits le 01/12/2026, en lecture seule :
- base de dev : aucune ligne `superviseur_*` dans `settings` ;
- copie p118 : voir § 5 ;
- `resources/superviseur/default.html` et le fichier en ligne de p118 : recherche des fonctions avec la règle du § 5 ;
- code de voxnode118 (lu sur disque, `Api/SupervisorController.php`) pour `generatedAt` ;
- guide de l'API (`GET {TELEPHONY_API_URL}/supervisor/guide`, une lecture).

Les références au code citent les **méthodes** (`SuperviseurController::settings()`…), pas les numéros de ligne, qui bougent (revue A9).

---

## 1. Ce que gère la page (lu dans le code)

`SuperviseurController` (118dash), et le contrat de voxnode118 (guide, § 1).

**Ce qu'est la supervision.**
- `/superviseur` (`show()`) sert un fichier HTML autonome écrit par Fred. Il est stocké dans `settings.superviseur_html`. À défaut, le panel sert `resources/superviseur/default.html` (249 205 octets, titre « VOXNODE — Supervision Live V3.5.1 »).
- Le panel ajoute un script de liaison (`bindingScript()`) avant le dernier `</body>`, sans toucher au fichier. Ce script :
  - pose les données du moment, puis appelle `window.updateDashboard` toutes les 5 s avec les données de `/superviseur/data` ;
  - répond aux demandes d'archive (`onVoxnodeHistoryRequested` → `updateDashboardHistory`) ;
  - répond aux demandes d'appels d'un agent (`onVoxnodeAgentCallsRequested` → `updateDashboardAgentCalls`).
- Les données viennent de voxnode118 (`/supervisor`, `/supervisor/agent-calls`). Le panel les garde 5 s en cache (`supervisorData()`), et ce cache est **partagé avec Live** (`/data/live`). voxnode118 ne met pas le direct en cache : chaque lecture recalcule (`Api/SupervisorController::__invoke`).
- Leur contenu est large : appels, CA, reversement aux sources, coût des centres, marge nette, agents, enregistrements, liens vers la page d'un appel (guide, § 2 et § 5).

**Accès.**
- On entre avec la session du panel, ou sans compte avec `?key=` égal à `settings.superviseur_key` (`allowed()`).
- Sans ce réglage, la clé est la constante `DEFAULT_KEY`, **écrite dans le code** (présente dans l'historique git depuis le commit `d120795`, dépôt GitHub).
- N'importe quel compte du panel (routes du groupe `auth`, sans rôle) peut changer la clé ou mettre en ligne un fichier. La seule trace est aujourd'hui une ligne du journal `laravel.log` (revue A11 ; C6 la rend visible).
- La page est isolée (`Content-Security-Policy: sandbox allow-scripts …`, sans `allow-same-origin`). Le script de liaison relit donc les données **avec la clé écrite dans la page servie** et `credentials: 'omit'`, **même quand la page a été ouverte avec la session du panel**.

**Ce que fait un changement de clé sur les écrans déjà ouverts** (lu dans `bindingScript()`, relecture toutes les 5 s) :
- **tous** les écrans ouverts sont touchés, qu'ils aient été ouverts avec le lien ou depuis le panel (« Ouvrir la supervision ») : leur relecture envoie l'ancienne clé, reçoit un 403 et tombe dans `catch` (revues O1, A5) ;
- le voile « Données indisponibles » ne s'affiche que si **aucune** donnée n'a encore été reçue (`if (!received)`) : un écran ouvert garde donc ses dernières données, figées, sans aucun signe ; archives et appels d'un agent échouent (« Archive indisponible », « Appels indisponibles ») ;
- au rechargement : un écran ouvert depuis le panel repart (la session suffit, la nouvelle clé est écrite dans la page) ; un écran ouvert avec l'ancien lien reçoit un 403 ;
- le panel ne garde pas l'ancienne clé : on ne peut pas revenir en arrière.

Demande C2 (§ 11) : afficher un voile « Lien expiré » sur un 403, même après réception de données.

**Ce que fait un nouveau fichier** (`updateHtml()`) :
- le serveur vérifie la taille (950 Ko au plus, car le serveur web refuserait les requêtes de plus d'1 Mo : lu dans un commentaire, à vérifier, C11) et la présence de `<html` ou `<body` ;
- il remplace le réglage, sans garder l'ancien fichier, et écrit dans le journal `[Superviseur] Nouvelle page HTML (N octets)` avec l'e-mail de l'utilisateur ;
- le nouveau fichier est servi **dès la requête suivante** ; un écran déjà ouvert garde l'ancien jusqu'à son rechargement ;
- un fichier sans `window.updateDashboard` est aujourd'hui accepté, et la supervision reste alors sous le voile « Données indisponibles » pour tout le monde (`apply()` renvoie `false`). C3 le refuse.

**Guide des données** (`guide()`) :
- markdown écrit par voxnode118 (`/supervisor/guide`), gardé 5 min en cache ;
- lu **pendant** le rendu de la page, avec un délai d'attente de 5 s ;
- `null` si l'API n'est pas configurée, ne répond pas, répond en erreur (`->json('markdown')` vaut alors `null`, sans exception) ou renvoie un texte vide. La raison est perdue (C5 la garde). Les échecs ne sont pas mis en cache : chaque ouverture réessaie.

## 2. Qui, quand, pour quelle décision

- **Qui** : le propriétaire, et en pratique tout compte du panel (aucun rôle ne protège ces gestes, § 1). Fred, qui écrit le HTML, a-t-il un compte du panel ? Ce n'est pas certain (C10). Les personnes qui **regardent** la supervision n'ouvrent pas cette page : elles reçoivent le lien.
- **Quand** : page d'**action rare**, pas de pilotage :
  1. **un nouveau fichier de Fred arrive** : le mettre en ligne, **ouvrir la supervision pour voir qu'il marche**, et le retirer s'il casse. Une seule mise en ligne est visible en p118 (30/11/2026 17:45, heure de Paris), aucun historique n'est gardé ;
  2. **quelqu'un doit voir la supervision** : lui envoyer le lien ;
  3. **quelqu'un ne doit plus la voir** (départ, lien qui a circulé) : changer la clé, recharger les écrans, renvoyer le lien à ceux qui gardent l'accès ;
  4. **Fred (ou un assistant comme ChatGPT) doit modifier la page** : lui donner le guide des données et le fichier en ligne ;
  5. **« l'écran de supervision est vide »** : savoir si le problème vient du fichier ou des données.
- **Décisions** : mettre en ligne ou non un fichier ; remettre en ligne le fichier d'avant ; donner ou couper l'accès. Un mauvais fichier ou une clé changée touche tous les écrans d'un coup : la page dit l'effet avant le geste, et qui a fait le dernier.

## 3. Questions, dans l'ordre

1. **La supervision marche-t-elle en ce moment ?** Quel fichier est en ligne, depuis quand, mis par qui, ce qu'il affiche, et les données arrivent-elles ?
2. **Mettre en ligne un nouveau fichier**, en sachant **avant** ce qu'il est (taille, comparé au fichier en ligne, ce qu'il affichera) ; **vérifier** en ouvrant la supervision ; **remettre en ligne le fichier d'avant** s'il casse.
3. **Comment donner l'accès à quelqu'un ?** Le lien à copier.
4. **L'accès est-il sûr ?** La clé est-elle celle livrée avec le panel, ou une clé changée, quand et par qui ?
5. **Couper l'accès** : changer la clé, en sachant ce que cela fait aux écrans ouverts.
6. **Donner à Fred ou à un assistant de quoi modifier la page** : le guide des données et le fichier en ligne.

## 4. Inventaire complet de l'ancienne page (rien ne se perd)

### 4.1 Données affichées
| Donnée | Source | Définition | Ancien affichage | Nouvelle place |
|---|---|---|---|---|
| Lien d'accès | calculé : `origin + /superviseur?key=` + clé | adresse qui ouvre la supervision sans compte | champ en lecture seule, chasse fixe, + « Copier » | bloc Accès, fait « Lien sans compte » (clé masquée), lien complet dans l'infobulle et dans la copie |
| Clé d'accès | prop `accessKey` | secret du lien | champ modifiable | contenue dans le lien (copié en entier) ; saisie dans la fenêtre « Changer la clé ». Plus de rangée « Clé » séparée (revues O6, D5) |
| Clé livrée ou changée | `accessKey === DEFAULT_KEY` (C6 `keyIsDefault`) ; prop `customKey` reçue mais jamais affichée | la clé ouvre-t-elle avec la valeur écrite dans le code ? | jamais affichée | `.dsub` du lien : « clé livrée avec le panel » ou « clé changée le 12 nov. 2026 14:05 par x@… » |
| Taille du fichier en ligne | prop `htmlSize` | octets du fichier, avant ajout du script de liaison | « Version en ligne : 687 Ko, … » | bloc Fichier en ligne, fait « Taille » |
| Fichier livré ou mis en ligne | prop `htmlIsDefault` | aucun fichier n'a été mis en ligne depuis le panel | « fichier livré avec le panel » | fait « Mis en ligne le » : « — » + `.dsub` « fichier livré avec le panel » |
| Date de mise en ligne | prop `htmlUpdatedAt` = `settings.updated_at` (UTC) | dernière mise en ligne depuis le panel | « mise à jour le 30/11/2026 16:45 » (UTC affiché comme heure locale : faux) | fait « Mis en ligne le » : « 30 nov. 2026 17:45 » (Europe/Paris, C6) |
| Guide des données | prop `guide` | contrat d'intégration et format des données | rendu markdown dans une boîte de 32 rem | bloc Guide : « Lire » (fenêtre large), « Télécharger le guide », « Copier le guide » |
| Guide indisponible | `guide = null` | — | « Guide indisponible. » | sous-titre du bloc, en rouge, **avec la raison** (C5) |
| Message de retour | état local | réussite ou erreur de la dernière action | bandeau vert ou rouge hors thème | `Notice` du kit (règle des erreurs, § 7) ou état final de la fenêtre |

### 4.2 Actions
| Action | Ancien chemin | Règles (lues dans le code) | Nouvelle place |
|---|---|---|---|
| Ouvrir la supervision | bouton (nouvel onglet, avec la session) | — | en-tête seulement (l'action de la `Notice` a été retirée : doublon à 56 px, revue page réelle D8) |
| Copier le lien | « Copier » | échec ignoré sans rien dire | `CopyButton` (« Copié », ou « Copie impossible ») |
| Sélectionner le lien | focus = tout sélectionner | — | lien masqué à l'écran ; lien complet sélectionnable dans l'état final de « Changer la clé » ; copie |
| Générer une clé | « Générer une nouvelle clé » | 16 octets aléatoires, 32 caractères hexadécimaux | la fenêtre « Changer la clé » s'ouvre avec une clé générée (une nouvelle à chaque ouverture) |
| Saisir une clé | champ modifiable | serveur : 16 à 128 caractères, `^[A-Za-z0-9_-]+$` | même champ, modifiable (`TextField mono`) |
| Annuler la saisie | « Annuler » | remet la clé en cours | « Annuler » de la fenêtre |
| Enregistrer la clé | Dialog « Changer la clé d'accès ? » → `PUT /data/superviseur/key` | journal (e-mail) | fenêtre « Changer la clé », effet écrit avant le bouton (bouton `danger`), puis état final avec le nouveau lien |
| Téléverser un fichier | « Upload un index.html » | client : taille ≤ 950 Ko ; serveur : ≤ 950 Ko, `<html`/`<body` | fenêtre « Mettre en ligne un fichier », mode Fichier |
| Coller le HTML | « Coller le HTML » | mêmes règles | même fenêtre, mode Texte collé |
| Envoi en cours | bouton grisé | — | `Btn busy` « Mise en ligne… » |
| Copier le guide | « Copier le guide » | — | outil du bloc Guide et de la fenêtre du guide |

### 4.3 Ce qui manque à l'ancienne page pour répondre aux questions
- **Q1** : les données arrivent-elles (`supervisorData()`, déjà lu par Live) ; ce que le fichier en ligne affichera (fonctions définies) ; qui l'a mis en ligne.
- **Q2** : contrôler un fichier **avant** de le mettre en ligne et le comparer au fichier en ligne ; ouvrir la supervision juste après ; **remettre en ligne** le fichier d'avant ; **télécharger** le fichier en ligne.
- **Q4** : clé livrée ou changée (`customKey` jamais montrée, et fausse si on ré-enregistre la clé du code, revue A6), date et auteur du changement.
- **Q6** : télécharger le guide (`.md`) en plus de le copier.

## 5. Données : définition, source, calcul, plausibilité

| Donnée | Définition exacte | Calcul | Relevé |
|---|---|---|---|
| **Taille** | octets UTF-8 du HTML stocké, **sans** le script de liaison | serveur : `strlen` ; navigateur : `file.size` ou `new Blob([texte]).size` (octets UTF-8, jamais `text.length`). Affichage : **Ko = octets / 1 024 arrondi au Ko supérieur** (`Math.ceil`), `fr-FR`. Avec cette règle, tout fichier affiché « 950 Ko » est accepté et tout fichier refusé s'affiche « 951 Ko » ou plus (revue A7) | p118 : 703 478 octets = 686,99 Ko → **687 Ko** (arrondi supérieur). Plausible |
| **Limite** | 950 Ko = 972 800 octets (`MAX_HTML_BYTES`), sous la limite d'1 Mo du serveur web | constante | limite technique réelle, écrite aussi dans le guide (§ 1.1). La limite d'1 Mo du serveur web n'est lue que dans un commentaire : à vérifier en prod (C11). Le fichier est envoyé **tel quel** (multipart, C3), sans `JSON.stringify` qui gonflait le corps (guillemets et retours à la ligne échappés) |
| **Mis en ligne le** | heure de la dernière mise en ligne (ou remise en ligne) depuis le panel, **Europe/Paris** | `settings.updated_at` de `superviseur_html` (écrit en UTC par `now()`, `config/app.php` : `timezone => 'UTC'`), converti côté serveur `Carbon::parse(…, 'UTC')->setTimezone('Europe/Paris')` (comme `BlacklistController`) | p118 : 30/11/2026 16:45:58 UTC = **30 nov. 2026 17:45** (Paris). Créé le 06/11/2026 22:25:30 UTC |
| **Mis en ligne par** | e-mail du compte qui a mis le fichier en ligne | réglage `superviseur_html_by` écrit avec le fichier (C4, C6) | aucune donnée avant C4 : « — » (le journal n'est pas relu) |
| **Fichier livré avec le panel** | aucune ligne `superviseur_html` | `null` | faux en p118 ; vrai en dev : état « livré » |
| **Clé livrée avec le panel** | la clé en cours **est** `DEFAULT_KEY` | `key() === DEFAULT_KEY` (et non la présence d'une ligne `superviseur_key`, revue A6). Le serveur refuse désormais d'enregistrer `DEFAULT_KEY` ou la clé en cours (C3) | **aucune ligne en p118** : la supervision s'ouvre avec la clé écrite dans le code et publiée sur GitHub. Fait montré ; décision du propriétaire (C1) |
| **Clé changée le / par** | dernière modification de la clé | `settings.updated_at` de `superviseur_key` → Europe/Paris ; `superviseur_key_by` (C6) | aucune en p118 |
| **Affiche** (fonctions définies) | le fichier **définit**-il chacune des trois fonctions du contrat (guide § 1.2, 1.3, 1.3 bis) ? | **une seule règle, la même au serveur et au navigateur**, sur le HTML **stocké** (réglage ou `default.html`), **jamais** sur la réponse de `show()`, qui contient le script de liaison et ses propres mentions (revue A1). Pour un nom N : `\bN\s*(?:=(?![=>])|:)` ou `function\s+N\s*\(`. Le `\b` final empêche `updateDashboard` de trouver `updateDashboardHistory`. Sont reconnus : `window.updateDashboard=(d)=>{`, `window.updateDashboard = async function`, `updateDashboard:function`, `function updateDashboard(`. Ne sont pas reconnus : un simple appel `updateDashboard(data)`, une mention dans un commentaire, `updateDashboard ==`. Un fichier qui ne fait qu'**appeler** la fonction ne la définit pas : la supervision n'afficherait rien, le refus est juste (revue O2, rejet partiel) | p118 : `updateDashboard` 4 mentions, définie (`window.updateDashboard=(newData)=>{`) ; `updateDashboardHistory` 2 mentions, définie ; `updateDashboardAgentCalls` 2 mentions, définie. `default.html` : `updateDashboard` 5 mentions, définie (`window.updateDashboard=(newData)=>{`) ; `updateDashboardHistory` et `updateDashboardAgentCalls` : **0**, aucun `onVoxnode*`. L'ancien relevé « 8 fois » additionnait les trois noms (revue A1). Limite assumée : une définition écrite dans un commentaire serait comptée ; la recherche ne prouve pas que la fonction marche. L'infobulle le dit |
| **Identique au fichier en ligne** | le contenu choisi est-il octet pour octet celui en ligne ? | SHA-256 : prop `htmlSha256` (serveur), `crypto.subtle.digest` (navigateur) | comparaison brute, pas de seuil |
| **Données du direct** | âge des dernières données calculées par voxnode118, vues par le relais du panel, ou raison de l'échec | `supervisorData()` → `data.generatedAt` : **ISO 8601, heure de Paris** (`Carbon::now()->setTimezone('Europe/Paris')->toIso8601String()`, lu dans `voxnode118/app/Http/Controllers/Api/SupervisorController.php`), calculé à chaque lecture du direct (pas de cache côté voxnode118 ; 5 s côté panel). Le serveur passe `{generatedAt, readAt}` ; le navigateur affiche l'âge = (`readAt` − `generatedAt`) + temps écoulé depuis la lecture (horloge du navigateur seulement pour la durée écoulée ; `readAt` − `generatedAt` compare en revanche les horloges de 118dash et de voxnode118 : un écart entre les deux serveurs fausse l'âge, borné à 0 s si voxnode118 est en avance — revue page réelle A7). Erreurs : « API téléphonie non configurée », « API téléphonie injoignable », « Réponse inattendue », « Erreur HTTP N ». Délai d'attente : **10 s** (`timeout(10)`) | non relevé en prod (pour ne pas la solliciter) ; format lu dans le code et dans le guide (`"generatedAt": "2026-11-07T11:32:01+01:00"`) |
| **Fichier d'avant** | le fichier remplacé par la dernière mise en ligne (ou le fichier livré) | réglage `superviseur_html_previous` en JSON `{html, at, by}` (`html: null` = fichier livré), C4 | n'existe pas encore |
| **Guide** | markdown du contrat, écrit par voxnode118 | `/supervisor/guide` → `markdown` | 52 882 octets, **1 372 lignes**, dont environ 960 de JSON (§ 3 du guide). 7 sections. Pas de date de version (V1) |

**Pire cas pour le prototype :**
- fichier de 972 800 octets (950 Ko, accepté) et de 972 801 octets (951 Ko, refusé) ;
- fichier minifié (`window.updateDashboard=function(d){…}`), accepté ;
- fichier qui ne fait qu'**appeler** `updateDashboard(data)` sans la définir, refusé ;
- fichier où `updateDashboard` n'apparaît que dans un commentaire, refusé ;
- fichier sans les deux fonctions facultatives (le fichier livré lui-même), accepté avec la mention ;
- fichier identique au fichier en ligne ;
- clé de 128 caractères (le lien reste court : la clé est masquée) ;
- guide indisponible, direct indisponible, direct vieux de 20 min (page restée ouverte) ;
- fichier livré avec le panel et clé livrée (état de la base de dev).

## 6. Choix des mots (décisions avec raison)
- **Titre « Superviseur »** (h1 et onglet), le mot du menu. L'objet regardé s'appelle « la supervision », comme le bouton « Ouvrir la supervision ».
- **Un seul mot pour l'objet géré : « fichier »** (revue O4). C'est ce qu'on choisit, ce qu'on télécharge et ce que Fred envoie. Bloc « Fichier en ligne », « Mettre en ligne un fichier », « Télécharger le fichier », « Fichier d'avant », « fichier livré avec le panel ». Les mots « version » et « page HTML » disparaissent de l'interface (« page » désignerait aussi la page de réglages).
- **« Affiche »** au lieu de « Fonctions » (revues D8, O9) : on dit ce que la supervision montrera (« le direct, les journées passées, les appels d'un agent »), les noms techniques vont dans le `.dsub` quand il en manque une, et dans l'infobulle.
- **« Lien sans compte »** : un compte du panel ouvre la supervision sans clé. Infobulle : « Ouvre la supervision sans compte du panel. À donner seulement aux personnes qui doivent la voir ».
- **« Mettre en ligne »** au lieu de « Upload un index.html ».
- **« Remettre en ligne »** pour le fichier d'avant : nomme l'objet et le geste, sans « précédente » qui deviendrait faux après un échange (revue D2).
- **« Changer la clé »** : c'est l'action réelle, qui coupe les anciens liens.
- **« Livrée avec le panel »** pour la clé par défaut, comme « fichier livré avec le panel ».
- **« produites il y a 4 s »** pour le direct : `generatedAt` est l'heure de calcul par voxnode118, pas de réception (revues O8, A3).
- **Pas de nom propre** (« Fred ») dans l'interface.
- Aucun statut inventé : pas de « OK », « conforme », « sécurisé ».

## 7. Plan de la page, bloc par bloc

**Gabarit, d'après les pages acceptées :**
- en-tête `.ui-head` (conventions § 1) ;
- blocs `section.ui-block` > `.ui-sec` (`h2.ui-h2`, `.ui-sec-sub` facultatif, `.ui-sec-tools`) > `.ui-card pad` > **faits du kit** (C7a : un seul modèle, classe `.ui-facts` de theme.css ou `kit/Facts`). Correction (revue D1) : l'ancienne citation « theme.css l. 247-257 » était fausse ; `.facts`, `.acc`, `.mono` et `.dsub` sont aujourd'hui des styles locaux de SourceDetail.vue, copiés dans 13 fichiers avec des largeurs de libellé différentes. Superviseur sera le **premier utilisateur** du modèle commun, pas la 14e copie ;
- fenêtres `kit/DetailDialog` (slot `foot` pour le bouton qui valide) ;
- champs `kit/FormRow` + `kit/TextField mono` + `kit/TextArea mono` (C7c) ;
- `kit/CopyButton`, `kit/Btn` (`primary` = fond `--acc`, `danger`, `busy` : C7b), `kit/Notice`, `kit/ConfirmDialog` (qui utilise `Btn`, C7b).

**Largeur : `AppLayout width="form"`** (décidé, revue D6). Raison : page d'état et d'actions rares, sans tableau ; trois cartes de faits pleine largeur laisseraient environ 70 % de vide à 1440 px. L'ancienne page, BrandForm et SoftphoneTester sont déjà en `form`. Règle proposée pour `conventions.md` (C12) : « pages de réglages = `width="form"` », confirmée par la capture 1440 px du prototype.

Pas de tableau, de comparaison J-7 ou S-1, de total ni de période : la page porte sur un état, pas sur une période (même raison que Liste noire, plan § 7, bloc 2). Pas de cartes à gros chiffres.

**Règle des erreurs et des couleurs** (revue D9) :
- source lue à l'ouverture et indisponible (direct, guide) : **texte rouge `--neg` au format « indisponible : <raison> »**, à la place de la valeur (fait) ou du sous-titre (bloc Guide) ;
- échec d'une action (mise en ligne, remise en ligne, changement de clé, téléchargement) : **`Notice tone="error"` dans la fenêtre** de l'action (CallReview), « Impossible de … Erreur : … » ; pour le téléchargement, qui n'a pas de fenêtre, `Notice` sous l'en-tête ;
- **la forme suit la place** (revue page réelle tour 3, D11) : une source indisponible qui a une rangée de faits (le direct) s'écrit en rouge dans la valeur, et sa relecture est l'action de la rangée (« Relire ») ; une source sans corps à elle (le guide, dont le bloc n'a que des outils) prend une `Notice tone="error"` avec « Réessayer ». Les deux disent la même raison (« API téléphonie injoignable ») et offrent la même relecture ;
- valeur rouge dans un fait : seulement quand la supervision n'affichera rien (« n'affiche aucune donnée ») ou qu'un fichier choisi sera refusé (trop gros, pas de `<html`/`<body`). Rouge = la supervision ne marchera pas. Une fonction facultative absente n'est pas en rouge.

**Faits** : libellé à largeur unique (C7a), valeur, `.dsub` dessous, action alignée à droite à x constant (variante `acc`). Téléphone : libellé au-dessus de la valeur.

### En-tête
- `h1.ui-h1` « Superviseur », `<Head title="Superviseur">`. Pas de fil d'Ariane.
- Pas d'action dans l'en-tête : « Ouvrir la supervision » est le premier outil du bloc 1 (revue page réelle tour 2, D5 / N1 : deux rangées de boutons empilées au même bord droit se lisaient comme une seule barre).
- Sous l'en-tête : emplacement des `Notice` de la page (une à la fois).

### Bloc 1 : « Fichier en ligne » (Q1, Q2)
- `.ui-sec` : `h2` « Fichier en ligne ». Outils (`.ui-btn`, même hauteur) :
  - « Ouvrir la supervision » (`a.ui-btn` + `ExternalLink`, nouvel onglet, avec la session) ;
  - « Télécharger le fichier » (C3 ; nom `superviseur-AAAA-MM-JJ.html`, date de mise en ligne à Paris ; fichier livré : `superviseur-livre.html`) ;
  - « Mettre en ligne un fichier » + icône `Upload`, `data-shot="mettre-en-ligne"`.
- Faits :

| Libellé | Valeur | `.dsub` | Action | Infobulle |
|---|---|---|---|---|
| Mis en ligne le | « 30 nov. 2026 17:45 » (format de Liste noire ; Europe/Paris) ; fichier livré : « — » | « par v…@… » (e-mail complet) ; fichier livré : « fichier livré avec le panel » | — | Dernière mise en ligne depuis cette page. Les écrans déjà ouverts gardent l'ancien fichier jusqu'à leur rechargement |
| Taille | « 687 Ko » | « limite 950 Ko » | — | Le serveur refuse un fichier de plus de 950 Ko |
| Affiche | « le direct, les journées passées, les appels d'un agent » (ce qui est défini) | s'il en manque : « n'affiche pas les appels d'un agent : updateDashboardAgentCalls absente du fichier » | — | Fonctions du guide des données définies dans le fichier : updateDashboard (le direct), updateDashboardHistory (les journées passées), updateDashboardAgentCalls (les appels d'un agent). Leur présence ne prouve pas qu'elles marchent |
| Affiche, sans `updateDashboard` | « n'affiche aucune donnée », rouge | « updateDashboard absente du fichier » | — | idem |
| Données du direct | « produites il y a 4 s » (âge qui avance chaque seconde, format de durée de Live : « il y a N s », « il y a N min ») ; échec : « indisponible : API téléphonie injoignable », rouge | — | bouton icône « Relire » (`RotateCw`, 30 px, `.ui-btn`, `aria-label="Relire"`), `busy` pendant la lecture | heure exacte : « Produites le 1 déc. 2026 à 14:05:03 par la téléphonie. Mêmes données et même cache que Live ; Live compte depuis leur réception par le navigateur » |
| Fichier d'avant | « 28 nov. 2026 16:02 · 640 Ko » ; fichier livré : « fichier livré avec le panel » ; aucun : « — » | « par x@… » ; s'il ne définit pas `updateDashboard` : « n'affiche aucune donnée » en rouge, et pas d'action | lien d'action « Remettre en ligne » | Fichier remplacé par la dernière mise en ligne. Le remettre en ligne échange les deux fichiers |

- **Données du direct** : lues à l'ouverture (prop différée `direct`, C5), relues par « Relire » (`router.reload({ only: ['direct'] })`) et après chaque mise en ligne ou remise en ligne. Pas de relecture toutes les 5 s (la plus simple ; Live montre le suivi continu). L'âge qui avance dit lui-même qu'une lecture est ancienne (revue D3) : aucun seuil, aucune couleur. Chargement (jusqu'à 10 s) : `div.ui-sk` dans la valeur.
- **Fichier d'avant** : rangée **toujours présente** (« — » s'il n'y en a pas), pour qu'on sache qu'un secours existe avant d'en avoir besoin (revue D2).
- **Après une mise en ligne ou une remise en ligne** (revues O3, D14) : les faits se mettent à jour, le direct est relu, et une `Notice` (ton `ok`) s'affiche dans le bloc 1, entre son titre et sa carte : « Fichier mis en ligne ; le fichier du 30 nov. 2026 17:45 devient le fichier d'avant. Les écrans déjà ouverts le verront à leur prochain rechargement. » (ou « Le fichier du 28 nov. 2026 16:02 est remis en ligne. … »), sans action : « Ouvrir la supervision » est dans l'en-tête, juste au-dessus (revues page réelle D8, O9, N8). Le retour en arrière est juste en dessous, dans le bloc 1 (« Fichier d'avant » → « Remettre en ligne ») : la boucle mettre en ligne, vérifier, annuler se fait sans chercher. `Notice` n'a qu'une action ; pas besoin d'en ajouter une seconde.

### Fenêtre « Mettre en ligne un fichier » (Q2)
- `DetailDialog`, titre « Mettre en ligne un fichier », sans sous-titre. **Largeur fixe** `min(640px, 100%)` (`fit` + corps de 640 px), écrite ici (revue D10b).
- En tête du corps, alignée à gauche au x des faits (revue D16) : `.ui-seg` « Fichier · Texte collé ».
  - **Fichier** : `.ui-btn` « Choisir un fichier » (`accept=".html,text/html"`), puis le nom du fichier choisi. **Pas de glisser-déposer** (fonction invisible, revue D10c ; la plus simple).
  - **Texte collé** : `TextArea mono` (`rows=12`, pleine largeur, indication `<!doctype html>…`).
  - **Un seul contenu à la fois** : changer de mode efface le contenu choisi ; les faits décrivent toujours ce qui sera envoyé (revue D10d).
- Lecture du fichier (`FileReader`, asynchrone) : « Lecture du fichier… » à la place des faits, bouton bloqué (revue D10e).
- Dès qu'un contenu est là, faits du **nouveau** fichier, même forme que le bloc 1 :
  - **Taille** : « 702 Ko », `.dsub` « en ligne : 687 Ko · limite 950 Ko » (revue O5) ; contenu identique : `.dsub` « identique au fichier en ligne : rien à mettre en ligne », bouton désactivé et refus du serveur « C'est déjà le fichier en ligne. » (sinon le fichier d'avant, le seul gardé, serait écrasé par une copie du fichier en ligne : revue page réelle A1) ; fait **Fichier d'avant** : « 30 nov. 2026 17:45 · 687 Ko », `.dsub` « remplace le fichier du 28 nov. 2026 16:02, qui ne sera plus gardé » ; au-delà : « 951 Ko : trop gros (950 Ko au plus) », rouge ;
  - **Format** : affiché seulement en erreur : « pas un fichier HTML (ni <html ni <body) », rouge (revue O4 : plus de fait « Page HTML ») ;
  - **Affiche** : même texte et même règle que le bloc 1.
- Pied (`foot`) : « Annuler » et `Btn primary` « Mettre en ligne » (`busy` : « Mise en ligne… »).
  - Bloqué : contenu vide, en lecture, trop gros, sans `<html`/`<body`, ou sans définition de `updateDashboard`. Même règle et mêmes messages côté serveur (C3). Il n'y a pas de passe-outre : la règle reconnaît toute définition (§ 5), un fichier refusé n'afficherait rien.
  - Fonction facultative absente, ou contenu identique : bouton actif, la mention suffit.
- Envoi : `multipart/form-data` (fichier ou `Blob` du texte collé), pas de JSON (C3). Erreur : `Notice tone="error"` dans la fenêtre, « Impossible de mettre en ligne. Erreur : … ». Réponse qui n'est pas du JSON (413 du serveur web, page d'erreur) : « Impossible de mettre en ligne. Erreur : le serveur a refusé le fichier (HTTP 413) » (revue A7).
- Réussite : la fenêtre se ferme, le bloc 1 se met à jour, `Notice` de l'en-tête.

### Remettre en ligne le fichier d'avant (Q2) : `ConfirmDialog`
- Ouvert par « Remettre en ligne » (fait « Fichier d'avant »).
- Titre : « Remettre en ligne le fichier du 28 nov. 2026 16:02 ? » ; fichier livré : « Remettre en ligne le fichier livré avec le panel ? ».
- Texte : « Il remplace le fichier en ligne (30 nov. 2026 17:45, 687 Ko), qui devient le fichier d'avant. Il affiche : le direct, les journées passées, les appels d'un agent. Les écrans déjà ouverts le verront à leur prochain rechargement. »
- Action : `Btn primary` « Remettre en ligne », sans `danger` : le geste se défait (l'échange se refait). Bloqué au serveur comme à l'envoi (C4).
- Erreur : `Notice tone="error"` dans la fenêtre. Réussite : comme une mise en ligne.

### Bloc 2 : « Accès » (Q3, Q4, Q5)
- `.ui-sec` : `h2` « Accès ». Outil : `.ui-btn` « Changer la clé » + `KeyRound`, `data-shot="cle"`.
- Faits (variante `acc`), **une seule rangée** (revues O6, D5) :

| Libellé | Valeur | `.dsub` | Action |
|---|---|---|---|
| Lien sans compte | `/superviseur?key=7f3c…a6c3` (`.mono`, sans l'origine, clé masquée par `maskKey` : un seul « … ») ; lien complet dans l'infobulle | « clé livrée avec le panel » **ou** « clé changée le 12 nov. 2026 14:05 par x@… » | `CopyButton` « Copier le lien » (lien complet, avec l'origine) |

- **Décision** : la clé est masquée à l'écran. Elle donne accès aux chiffres d'argent et aux enregistrements, et une page de réglages se montre parfois sur un écran partagé. Rien n'est perdu : la copie et l'infobulle donnent le lien complet.
- « clé livrée avec le panel » en texte normal : c'est un fait ; la décision appartient au propriétaire (C1). Pas de bandeau d'avertissement.

### Fenêtre « Changer la clé » (Q5)
- `DetailDialog fit`, titre « Changer la clé ».
- Texte d'effet d'abord (revues O1, A5) : « Le lien actuel ne marchera plus. Tous les écrans de supervision ouverts, avec ou sans compte, cesseront d'être mis à jour sans le signaler : il faut les recharger, et envoyer le nouveau lien aux personnes qui l'utilisaient. Le panel ne garde pas l'ancienne clé. »
  - Si C2 est faite : « … Tous les écrans de supervision ouverts afficheront « Lien expiré » : ceux ouverts depuis le panel repartent en les rechargeant, les autres ont besoin du nouveau lien. Le panel ne garde pas l'ancienne clé. »
- `FormRow` « Nouvelle clé » : `TextField mono`, rempli d'une clé générée (32 caractères hexadécimaux, une nouvelle à chaque ouverture), modifiable ; aide « 16 à 128 caractères : lettres, chiffres, - et _ » ; erreur du serveur dessous. **Plus de bouton « Générer une autre »** (revue D4) : rouvrir la fenêtre en donne une autre.
- Pied : « Annuler » et `Btn danger` « Changer la clé » (`busy` : « Enregistrement… ») : le geste ne se défait pas (revue A5). Bloqué si la clé ne respecte pas la règle, est identique à la clé en cours, ou est la clé livrée avec le panel ; même contrôle au serveur (C3), messages « C'est déjà la clé en cours. » et « Cette clé est celle livrée avec le panel. ».
- **Décision** : pas de seconde fenêtre de confirmation ; l'effet est écrit au-dessus d'un bouton rouge (même choix que Liste noire, retrait dans la fiche, revue D2).
- Erreur du serveur (autre que validation) : `Notice tone="error"` dans la fenêtre.
- **Réussite : la fenêtre passe à son état final** (revue D4), comme le retrait de Liste noire : « Nouvelle clé enregistrée. Envoyez ce lien aux personnes qui gardent l'accès, et rechargez les écrans ouverts. », le nouveau lien **en entier** (`.mono`, sélectionnable, retour à la ligne permis), `CopyButton` « Copier le lien » avec son retour « Copié », pied « Fermer ». Le bloc Accès est déjà à jour derrière.

### Bloc 3 : « Guide des données » (Q6)
- `.ui-sec` : `h2` « Guide des données », `.ui-sec-sub` « à donner avec le fichier en ligne pour modifier la supervision » (revue D7 : plus de carte d'une phrase). Outils, tous `.ui-btn` de même hauteur (P8) : « Lire » + `BookOpen` (`data-shot="guide"`), « Télécharger le guide » (`guide-superviseur.md`, créé dans le navigateur), « Copier le guide » (`CopyButton` en variante bouton, C7d, avec son retour « Copié »).
- Chargement : outils désactivés, `.ui-sk` court à la place du sous-titre.
- Indisponible : le sous-titre devient « indisponible : API téléphonie injoignable », rouge (règle des erreurs) ; outils masqués.
- Fenêtre « Guide des données » : `DetailDialog fit wide`. En tête, sommaire des sections (liens vers les `h2` du guide, revue D15). Rendu `marked` + `DOMPurify`, classe `.ui-prose` (C7e) : titres, listes, `code`, `pre` avec `overflow-x: auto` et hauteur maximale de 360 px (défilement propre), tableaux qui défilent horizontalement, clair et sombre. Dans `actions` : « Télécharger le guide » et « Copier le guide ».

### Ordre des blocs
Fichier en ligne, puis Accès, puis Guide des données.
- **Raison** : la question n° 1 en arrivant est « ça marche ? » (un fichier arrive, ou un écran est vide).
- L'accès ensuite : une fois par personne, la clé change rarement.
- Le guide ne sert qu'à celui qui modifie le fichier (C10 peut le faire remonter).

### Téléphone (390 px)
- `.ui-sec` sur deux lignes ; les outils passent à la ligne (theme.css, règle de `.ui-sec` en petite largeur). **Mêmes libellés à toutes les largeurs** (revue D13).
- Faits : libellé au-dessus de la valeur (C7a). Le lien reste court (clé masquée), copie visible.
- Fenêtres : pleine largeur moins la marge de `DetailDialog` ; `.ui-seg`, `TextArea` et champ clé pleine largeur.

## 8. États à déclarer (`window.__uiStates`)

Chaque état est déclaré et atteint par `window.__uiSetState(nom)`. Chaque fenêtre a un déclencheur `data-shot`. Tous les états : clair et sombre, 1440, 1280 et 390 px (fenêtres comprises).

| Nom | Contenu |
|---|---|
| `defaut` | fichier de Fred en ligne (par x@…), trois fonctions, direct reçu, fichier d'avant présent, clé changée, guide chargé |
| `livre` | fichier livré : « — » / « fichier livré avec le panel », Affiche « le direct » + « n'affiche pas les journées passées ni les appels d'un agent : updateDashboardHistory, updateDashboardAgentCalls absentes du fichier » (relevé § 5), fichier d'avant « — », clé livrée |
| `chargement` | direct et guide en attente (squelettes) |
| `direct-indisponible` | « indisponible : API téléphonie injoignable » |
| `direct-ancien` | page ouverte depuis 20 min : « produites il y a 20 min » |
| `fonction-absente` | fichier en ligne sans `updateDashboardAgentCalls` |
| `sans-updatedashboard` | fichier en ligne sans `updateDashboard` (rouge) |
| `avant-livre` | fichier d'avant = fichier livré avec le panel |
| `avant-sans-updatedashboard` | fichier d'avant sans `updateDashboard` : rouge, pas d'action |
| `guide-indisponible` | sous-titre rouge avec la raison, outils masqués |
| `cle-longue` | clé de 128 caractères |
| `telechargement-erreur` | `Notice` d'erreur sous l'en-tête |
| `mise-en-ligne-vide` | fenêtre ouverte, rien de choisi, bouton bloqué |
| `mise-en-ligne-lecture` | « Lecture du fichier… » |
| `mise-en-ligne-fichier` | fichier conforme choisi, « en ligne : 687 Ko » |
| `mise-en-ligne-identique` | « identique au fichier en ligne » |
| `mise-en-ligne-facultative-absente` | fichier sans les deux fonctions facultatives, bouton actif |
| `mise-en-ligne-colle` | mode Texte collé, zone remplie |
| `mise-en-ligne-trop-gros` | 951 Ko, rouge, bouton bloqué |
| `mise-en-ligne-non-html` | « pas un fichier HTML », bouton bloqué |
| `mise-en-ligne-non-conforme` | sans définition de `updateDashboard`, bouton bloqué |
| `mise-en-ligne-envoi` | « Mise en ligne… » |
| `mise-en-ligne-erreur` | `Notice` d'erreur dans la fenêtre |
| `mise-en-ligne-413` | réponse non JSON : « HTTP 413 » |
| `mise-en-ligne-faite` | `Notice` « Fichier mis en ligne ; le fichier du 30 nov. 2026 17:45 devient le fichier d'avant… », faits échangés (fichier envoyé en ligne, celui du 30 nov. en fichier d'avant) |
| `remise-en-ligne-faite` | `Notice` « Le fichier du 28 nov. 2026 16:02 est remis en ligne… », faits échangés (date et auteur de la remise) |
| `session-expiree` | erreur de la fenêtre « … la session a expiré, rechargez la page » (401 / 419) |
| `remise-en-ligne` | `ConfirmDialog` du fichier d'avant |
| `remise-en-ligne-erreur` | `Notice` d'erreur dans la fenêtre |
| `cle` | fenêtre Changer la clé, clé générée |
| `cle-invalide` | clé de 10 caractères, erreur sous le champ, bouton bloqué |
| `cle-identique` | clé en cours saisie, bouton bloqué |
| `cle-erreur` | erreur du serveur dans la fenêtre |
| `cle-faite` | état final : nouveau lien en entier, « Copier le lien », « Fermer » |
| `guide` | fenêtre du guide (sommaire, `pre` large, tableau), clair et sombre |

## 9. Parcours entre pages, redirections

- **Menu** : groupe Téléphonie, entrée « Superviseur » → `/superviseur/settings`. Inchangé.
- **D'où on arrive** : uniquement par le menu.
- **Où on va** : `/superviseur` (nouvel onglet, en-tête et `Notice`). Aucun lien vers Live.
- **Cohérence avec Live** : même source et même cache de 5 s, donc même erreur au même moment. Pas la même heure : Live compte depuis la réception par le navigateur (`loadedAt`), cette page depuis le calcul par voxnode118 (`generatedAt`) ; l'infobulle le dit (revue A3).
- **Redirections** : aucune. `/superviseur/settings`, `PUT /data/superviseur/key` et `PUT /data/superviseur/html` restent (le second reçoit du multipart avec `_method=PUT`). Nouvelles routes : `GET /data/superviseur/html` (téléchargement), `PUT /data/superviseur/html/previous` (remise en ligne). Composant Inertia : `SuperviseurSettings`, ajouté à `config/ui.php` → `redesigned`.
- **Glossaire de l'assistant** : aucune règle de calcul métier nouvelle. Rien à ajouter.

## 10. Questions de fonctionnement pour voxnode118

(À poser par le coordinateur.)

- **V1 — Version du guide.** `/supervisor/guide` renvoie `{markdown}` sans date. Peut-il renvoyer aussi `updatedAt` ? On l'afficherait en `.ui-sec-sub` du bloc Guide.
- **V2 — Fonctions obligatoires.** D'après le guide (§ 1.2-1.3 bis), seule `window.updateDashboard` est indispensable. Est-ce exact ? La mise en ligne est bloquée sur ce seul critère, détecté par la règle du § 5 (définition, pas mention).
- **V3 — Réglages partagés.** `settings` est une table de voxnode118. voxnode118 lit-il ou écrit-il `superviseur_*` ? La page en ajoute : `superviseur_html_by`, `superviseur_key_by`, `superviseur_html_previous` (JSON, jusqu'à 950 Ko). Risque de collision ?
- ~~**V4 — Contenu exposé par la clé.** CA, reversement aux sources, coût des centres, marge nette et liens d'enregistrement : tout est-il voulu pour un lien sans compte ? (Décision du propriétaire.)~~ — **hors refonte (décision du propriétaire)**
- **V5 — `generatedAt` et coût.** Lu dans le code : ISO 8601 Paris, calculé à chaque lecture du direct, sans cache côté voxnode118. À confirmer : est-ce bien l'heure de calcul des chiffres (et non d'un cache interne) ? Une lecture de plus à l'ouverture de cette page (et à « Relire »), dans le cache de 5 s partagé, est-elle sans effet sur l'API, qui met 2 à 5 s à répondre ?

## 11. Demandes au coordinateur

- ~~**C1 — Clé écrite dans le code (propriétaire).** En p118, aucune clé n'a été changée : la supervision s'ouvre avec `DEFAULT_KEY`, publique sur GitHub. À vérifier en prod ; changer la clé revient au propriétaire. La page montre le fait.~~ — **hors refonte (décision du propriétaire)**
- **C2 — Écran figé après un changement de clé** (`bindingScript()`). Sur un 403, afficher un voile « Lien expiré » même après réception de données. Le texte de la fenêtre « Changer la clé » change alors (§ 7).
- **C3 — Contrôles serveur** (`SuperviseurController`), préalable :
  - une fonction partagée `definedFunctions(string $html): array{live, history, agentCalls}` avec la règle exacte du § 5, et la même en JavaScript (un module `superviseurCheck.js`), testées sur `default.html`, le fichier p118 et les cas du pire cas (§ 5) ;
  - `updateHtml()` reçoit le fichier en `multipart/form-data`, refuse sans définition de `updateDashboard` (« Ce fichier ne définit pas updateDashboard : la supervision n'afficherait aucune donnée. ») ;
  - `updateKey()` refuse `DEFAULT_KEY` et la clé en cours ;
  - `GET /data/superviseur/html` : fichier en ligne en téléchargement, `superviseur-AAAA-MM-JJ.html` (date de mise en ligne, Paris) ou `superviseur-livre.html`.
- **C4 — Fichier d'avant**, préalable. À chaque mise en ligne, l'ancien fichier est gardé dans `superviseur_html_previous` = JSON `{html, at, by}` (`html: null` = fichier livré ; `at` et `by` = sa propre mise en ligne, en UTC). `PUT /data/superviseur/html/previous` échange courant et précédent (fichier livré : suppression de `superviseur_html`). Mise en ligne et échange dans `DB::transaction` avec `lockForUpdate` sur la ligne `superviseur_html`. L'échange applique les contrôles de C3. Une ligne de `settings`, pas de colonne ni de table.
- **C5 — Props différées.**
  - `guide` : `Inertia::defer`, renvoie `{markdown}` ou `{error}`, avec les raisons de `supervisorData()` : « API téléphonie non configurée », « API téléphonie injoignable », « Erreur HTTP N », « Réponse inattendue » (`markdown` absent ou vide). Les échecs ne sont pas mis en cache (une nouvelle tentative de 5 s à chaque ouverture, acceptable en prop différée).
  - `direct` : `{generatedAt, readAt}` ou `{error}`, par `supervisorData()` (cache partagé, aucune route nouvelle).
- **C6 — Props ajoutées.** Toutes les dates converties en Europe/Paris côté serveur.
  - `htmlUpdatedAt` (converti), `htmlBy` (`superviseur_html_by`), `htmlSha256`, `htmlFunctions` (`definedFunctions()` sur le HTML **stocké**) ;
  - `keyIsDefault` (`key() === DEFAULT_KEY`), `keyUpdatedAt`, `keyBy` (`superviseur_key_by`, écrit par `updateKey()`) ;
  - `previous` : `{isDefault, updatedAt, size, functions, by}` ou `null` ;
  - `accessKey` reste ; `customKey` est remplacée par `keyIsDefault`.
- **C7 — Kit**, préalable (passe commune, kit-unification.md) :
  - **C7a — Faits** : un seul modèle (`.ui-facts` dans theme.css ou `kit/Facts`), une seule largeur de libellé (160 px proposés), `.dsub`, `.nil`, `.mono`, variante `acc` (valeur coupée, action à x constant), libellé au-dessus à 390 px. Ajouter le rôle « Faits » au tableau de kit-unification.md ; les 13 copies migrent dans la passe commune.
  - **C7b — Bouton principal** : `Btn primary` émet `.ui-btn.primary` (fond `--acc`), `Btn danger` (fond `--neg`), `ConfirmDialog` utilise `Btn`. Si la passe commune n'est pas faite avant, la page utilise `.ui-btn.primary` directement, comme Liste noire, et c'est noté dans kit-unification.md.
  - **C7c** — `TextArea mono`.
  - **C7d** — `CopyButton` en variante bouton (`.ui-btn` avec icône, libellé et retour « Copié »).
  - **C7e** — `.ui-prose` dans theme.css (remplace `.guide-md`).
- **C8 — `config/ui.php`** : ajouter `SuperviseurSettings` à `redesigned` au prototype.
- **C9 — Mots dans le menu.** L'entrée « Superviseur » mène aux réglages : à signaler pour la passe globale du menu.
- **C10 — Qui (propriétaire).** Fred a-t-il un compte du panel ? Qui a reçu le lien ? Tout compte du panel peut changer la clé ou le fichier : est-ce voulu ?
- **C11 — Limite du serveur web.** Vérifier `client_max_body_size` (ou équivalent) en prod : la limite de 950 Ko en dépend.
- **C12 — conventions.md.** Inscrire « pages de réglages = `width="form"` » (Superviseur, Serveur SIP, Testeurs), après la capture 1440 px du prototype.

## 12. Revue du plan

Tour 1 fait (utilisateur, designer, analyste) : 3 bloquantes, 20 importantes, 14 mineures ; toutes acceptées ou rejetées avec raison dans `revues.md`. Il ne reste aucune bloquante ouverte. Tour 2 à faire (agents neufs + voxnode118), sur ce plan.

## Réponses de voxnode118 (fonctionnement, vérifié dans le code ; reportées par le coordinateur)
- **V2.** Seule window.updateDashboard est indispensable. updateDashboardHistory et updateDashboardAgentCalls ne servent que si le template appelle onVoxnodeHistoryRequested ou onVoxnodeAgentCallsRequested. Sans elles, le direct s'affiche, mais ni les archives ni les appels d'un agent.
- **V3.** Le cœur n'utilise aucune clé superviseur_* (lui utilise supervisor_centers et supervisor_teams) : pas de collision.
  - **Contrainte :** settings.value est une colonne json, avec un contrôle json_valid en prod. superviseur_html_by et superviseur_key_by s'écrivent donc comme chaînes JSON, guillemets compris ; superviseur_html_previous comme objet JSON.
  - À revérifier : en prod, updated_at de superviseur_html vaut 2026-11-30 12:45:58.
- **V5.** generatedAt est l'heure d'assemblage de la réponse, pas l'heure de calcul des chiffres. Durées de cache :

  | Donnée | Cache |
  |---|---|
  | chiffres du jour | 30 s |
  | events | 30 s |
  | file du serveur SIP | 5 s |
  | last7Days | 10 min |
  | repères first_id | 1 h |
  | repère de présence | 10 min |

  Les statuts des agents et live() sont recalculés à chaque lecture.
  - **À l'écran :** ne pas écrire « chiffres d'il y a N s ». Écrire « relu il y a N s (totaux jusqu'à 30 s de retard) », ou ne pas dater.

## Mise à jour après la revue de la page réelle, tour 2
Les décisions de `revues.md` (« Page réelle, tour 2 ») remplacent ce qui précède quand elles diffèrent : libellé « Mis en ligne » ; un fichier remis en ligne garde sa date et son auteur d'origine, la remise est écrite dessous (`superviseur_html_restored`) ; fenêtre de mise en ligne : « Remplace » au lieu de « Fichier d'avant », comparaison d'« Affiche » au fichier en ligne, phrase d'effet commune avec la remise en ligne, aide « Fichier HTML de 950 Ko au plus… » ; guide indisponible : `Notice` avec « Réessayer », outils gardés désactivés ; « lues par cette page il y a N » ; « 1er » ; « aucune donnée ».

## Mise à jour après la revue de la page réelle, tour 3
Les décisions de `revues.md` (« Page réelle, tour 3 ») remplacent ce qui précède quand elles diffèrent : fait **« Titre »** (balise `<title>` du fichier, lue par le serveur à chaque affichage, aucun réglage de plus) dans le bloc 1, sous « Fichier d'avant », dans « Remplace » et dans les deux fenêtres ; « Données du direct » : « reçues de la téléphonie il y a N s » (réponse V de voxnode118 : pas de « chiffres d'il y a N s »), définition sur le libellé, heure exacte sur la valeur ; confirmation de remise en ligne en faits (Titre, Taille, Affiche, Remplace) ; « comme le fichier en ligne » / « les écrans perdront … » / « en plus : … » sous « Affiche » ; fichier refusé : phrase rouge « Ce fichier ne peut pas être mis en ligne : … » au-dessus du pied ; fenêtre du guide à 640 px, code passé à la ligne ; dates à espaces insécables partout.

**Points ouverts ajoutés** : dernière utilisation du lien (revue O8) non faite. Raison : depuis la revue O1 du plan, tous les écrans de supervision, ouverts avec ou sans compte, relisent les données avec la clé ; une heure de « dernière utilisation » serait donc presque toujours « il y a quelques secondes » dès qu'un écran du plateau est ouvert, et ne dirait pas si quelqu'un utilise le lien sans compte. Le savoir demanderait de distinguer les deux accès (paramètre ou en-tête de plus dans le script de liaison) : à décider par le propriétaire.
