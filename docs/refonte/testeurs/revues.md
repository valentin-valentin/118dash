# Testeurs : revues

## Revue du plan, tour 1 (01/12/2026)

**Qui** : trois agents neufs, sans mon raisonnement : utilisateur (pilote du centre d'appels), designer produit niveau Stripe, analyste. voxnode118 n'a pas relu (consigne : ne pas le contacter ; questions au § 11 du plan).
**Bilan** : 0 bloquante, 27 importantes, 22 mineures. 48 acceptées (dont 6 en partie, la part rejetée chaque fois prouvée dans le code), 1 rejetée (O2). Chaque vérification citée ci-dessous a été faite dans le code (voxnode118 et 118dash) ou en base locale, en lecture seule.

**Trois faits vérifiés qui changent des remarques :**
- **Les appels de test ne sont pas dans `/panel-calls`.** `exten => test` va directement dans `[tester-call]` sans `Gosub(panel-record)` (`voxnode118 infra/pbx/asterisk/extensions.conf:378`), et `GET /panel-calls` écarte toute fiche sans `started_at` (`infra/pbx/api/index.php:1067`).
- **La marque d'un transfert n'est pas celle du numéro appelé** : elle est choisie pendant l'appel par celui qui décroche (compte de test dans l'appli agent, ou agent IA ; `Agent/PhoneController::transfer_advice`, contexte `transfer` avec le numéro choisi). On ne peut donc pas la nommer avant l'appel. Le texte de confirmation de mon plan (« la marque du numéro appelé ») était faux : corrigé.
- **Liste noire et fermeture ne sont pas des refus pour un appel de test** : la liste noire est une priorité (`extensions.conf:43-46`, `QUEUE_PRIO`) ; les horaires sont ignorés (`:32`) ; le numéro inconnu est refusé avant décroché, sans message (`:47-50`, `reject-before-answer`).

### Utilisateur
| # | Classe | Décision | Raison et changement dans plan.md |
|---|---|---|---|
| O1 | importante | **Acceptée en partie** | Prémisse fausse : les appels de test ne passent pas par `panel-record` (fait 1 ci-dessus), donc S4 ne peut pas se construire sur `/panel-calls` aujourd'hui. Le besoin (historique partagé entre personnes et sessions, vraie cause de fin) est juste : Q4 demande maintenant l'ajout d'une ligne `Gosub(panel-record)` à `exten => test`. Le plan décrit ce que devient S4 à ce moment (lecture de `/panel-calls`, `localStorage` réduit aux étapes, « ce navigateur » retiré, lien vers la fiche de l'Historique du softphone). D'ici là, S4 reste local et le dit. § 1.1, § 4.3, § 7 S4, § 11 Q4. |
| O2 | importante | **Rejetée** | `/panel-calls` ne contient pas les appels de test (fait 1), et même pour les autres appels sa fiche n'est écrite qu'au raccroché (`[panel-call-end]`, `extensions.conf:433-445`) : elle ne peut pas servir au suivi en direct. Q2 garde la demande d'exposer `X-Panel-Call-Id` dans `GET /calls`. En attendant, la page ne devine plus par l'heure (voir O3). |
| O3 | importante | **Acceptée** | Rattachement par appelant + appelé sur un `linkedid` absent au lancement ; « N appels de test en cours sur le serveur » dans le sous-titre de S3 ; infobulle du bouton qui nomme la cible (appelant → appelé, heure) ; confirmation s'il y a plusieurs appels de test. § 7 S3. |
| O4 | importante | **Acceptée** | Table des étapes au § 5, avec « Étape inconnue : {contexte} · {application} » pour tout cas non reconnu, et l'étape « Agent IA » (`from-providers` + `Dial`, `extensions.conf:93`) qui sortait sous « Accueil ». Corrigé au passage : liste noire et fermeture ne sont pas des étapes de refus (fait 3). Q1 demande la confirmation. |
| O5 | importante | **Acceptée** | L'essai en cours vit dans un état de module (comme `softphone`), donc il survit au changement de vue ou de page. Après un rechargement (qui coupe l'appel du navigateur), S3 montre l'appel encore ouvert sur le serveur avec « Forcer la fin sur le serveur ». États `appel-repris` et `appel-orphelin`. § 7 S3, § 9. |
| O6 | importante | **Acceptée** | Sous-titre de S2 selon les options, toujours vrai (défaut, agent IA, transfert réel facturé). § 7 S2. |
| O7 | importante | **Acceptée en partie** | Accepté : chaque numéro routé de « Remplir avec… » porte sa source, ou sa company sans source (relevé : 6 des 10 numéros routés n'ont pas de source en base locale), lues en base par 118dash (architecture.md : on ne demande pas d'API pour une donnée en base). Rejeté : nommer la marque dans la confirmation et désactiver le transfert réel sans marque, car la marque n'est pas liée au numéro appelé (fait 2). La confirmation dit maintenant qui choisit la marque. § 4.1, § 7 S2, § 8. |
| O8 | importante | **Acceptée** | Vérifié : membres de la file `test` avec l'interface d'état `PJSIP/testNN` (`bin/pbx-apply-agents:44-45`) ; Asterisk sonne selon l'enregistrement, le ping n'y joue aucun rôle. « Libre » = actif, téléphone enregistré, ni en appel ni en pause, ping ou pas. Formule et écart à Live écrits au § 5 ; Q9 confirme (et demande si la pause pause le compte dans la file). |
| O9 | importante | **Acceptée** | Lignes de S4 en `.r-link`, même geste que A3 : remettre l'essai dans S2 sans lancer ; « Transfert réel » jamais repris. § 7 S4. |
| O10 | importante | **Acceptée** | Commande curl avec la clé entière ; D4 tranché : la clé reste envoyée au navigateur (comme la fiche Source), le masque est un confort d'affichage et le plan le dit. § 7 A1, A2 ; § 10 n° 6. |
| O11 | mineure | **Acceptée** | Conseil « sauter l'attente forcée » dans l'infobulle de « Vers l'agent IA ». Pas de case cochée automatiquement : un réglage qui en change un autre surprend. |
| O12 | mineure | **Acceptée** | Appeler désactivé sans numéro appelé, raison en infobulle. § 4.1, § 7 S2. |
| O13 | mineure | **Acceptée (raison écrite)** | L'API du testeur n'envoie pas le type de pause, et « Pause » est le libellé de repli de Live (`Live.vue:514`) : même mot que Live. Écrit au § 5. |
| O14 | mineure | **Acceptée** | Adresse enregistrée avec chaque demande, affichée seulement si elle diffère du défaut, remise au rejeu. § 7 A3. |
| O15 | mineure | **Acceptée** | Vérifié : en transfert, la marque peut voir l'appelant d'origine (`REDIRECTING`, `extensions.conf:198-201`). La confirmation nomme l'appelant que verra la marque, et le dit en clair pour un vrai client des 48 dernières heures. § 7 S2. |
| O16 | mineure | **Acceptée en partie** | Accepté : titre de fenêtre « Canaux du serveur, appel de 14:05:12 » avec le `linkedid` en sous-titre `mono` ; « Audio du serveur » devient « Message du serveur avant décroché ». Rejeté : remplacer « Backup », qui est le mot du métier dans le glossaire (`glossaire.md:12`) et dans Appels (« transféré au Backup ») ; l'étape devient « Transfert au Backup ». |
| O17 | mineure | **Acceptée** | `source_id` présent impose la vue API. § 7 Vues, § 8. |

### Designer
| # | Classe | Décision | Raison et changement dans plan.md |
|---|---|---|---|
| D1 | importante | **Acceptée** | Disposition en console à 1200 px et plus : S2 puis S1 à gauche (624 px au plus), S3 à droite, S4 dessous ; une colonne en dessous, ordre S2, S3, S1, S4. Seuil à juger au prototype. § 7 Disposition, § 10 n° 2. |
| D2 | importante | **Acceptée** | Formulaires à 624 px (comme `BrandRequests.vue:1545`), champs à la taille de leur contenu (numéro et IP 200 px) ; vue API : A1 à gauche, A2 à droite, A3 dessous. Libellés gardés à 140 px, défaut de `FormRow`. |
| D3 | importante | **Acceptée** | Un seul motif : champ + « Remplir avec… » (groupes), pour Appelant, Numéro appelé, Fingerprint et IP. Plus de segment, plus de contrôle désactivé par la frappe. § 7. |
| D4 | importante | **Acceptée** | Comme O6 ; les options cochées sont aussi dans le sous-titre de S3. |
| D5 | importante | **Acceptée en partie** | Accepté : « Transfert réel » jamais mémorisé, remis à non après chaque appel, jamais repris par un rejeu ; confirmation qui dit la cible réelle et l'appelant vu par la marque. Rejeté : nommer la marque, inconnue avant l'appel (fait 2). § 7 S2, § 10 n° 9. |
| D6 | importante | **Acceptée** | Vérifié : `Btn.vue` n'a que `primary` et `busy`. Aucun `Btn danger` ; « Raccrocher » est un `Btn` neutre ; plus aucune `ConfirmDialog danger` (Effacer passe par `UndoBar`, D18). |
| D7 | importante | **Acceptée** | Vérifié `Live.vue:1218-1224`. On reprend les classes `t-*` de Live, vert de « Libre » compris, et on le dit ; ordre écrit, « Désactivé » en premier en `--tx-4`. La phrase « aucune couleur autre que --neg » est corrigée. § 5, § 7 Conventions. |
| D8 | importante | **Acceptée** | Rattachement par appelant + appelé, jamais par l'heure ; bouton absent tant que rien n'est rattaché ; cible nommée ; confirmation s'il y a plusieurs appels. § 7 S3. |
| D9 | importante | **Acceptée** | Pied de S2 : « Appeler » seul. Commandes de l'appel (Raccrocher, micro, son) au pied de S3. « Forcer la fin sur le serveur » n'apparaît que quand il sert. Écart à la proposition : les commandes vont au pied de la carte S3 et non dans ses outils, car à 1280 px la colonne droite (environ 400 px) ne tient pas titre, chronomètre, lien et trois boutons sur une ligne ; le pied de carte est le même motif que celui de S2. |
| D10 | importante | **Acceptée** | Titres parallèles (« Derniers appels de test », « Dernières demandes »), même sous-titre, même clic (remettre sans relancer), même vide, même effacement. A3 ne remet plus l'ancienne réponse dans A2. |
| D11 | importante | **Acceptée** | États ajoutés : micro refusé, softphone occupé, essai en cours pendant la vue API (onglet « en cours »), relecture en échec avec données gardées, raccourcis indisponibles, aucune source, stockage indisponible. § 7, § 9. |
| D12 | mineure | **Acceptée** | Parcours sur une ligne, abrégé au-delà de 4 étapes (2 premières, « … », 2 dernières), parcours complet avec durées en infobulle ; rangées de même hauteur (T17). |
| D13 | mineure | **Acceptée** | `Btn` « Copier la commande curl » avec libellé visible ; contenu de la commande écrit (clé entière, construite dans le navigateur). |
| D14 | mineure | **Acceptée** | A2 toujours présent, « Aucune demande envoyée. » avant la première ; bloc renommé « Résultat », le fait devient « Code ». |
| D15 | mineure | **Acceptée** | « Canaux du serveur (N) › » dans les outils de S3. |
| D16 | mineure | **Acceptée en partie** | Le message « aucun compte de test libre » est déplacé à côté du bouton Appeler (pied de S2), où il sert. Le sous-titre de S1 garde le compte « N libres sur M » : c'est la réponse du bloc, et le message du pied n'affiche aucun chiffre. Ce n'est donc pas un chiffre répété. |
| D17 | mineure | **Acceptée** | Fingerprint `mono` coupé au milieu (8…4) avec valeur entière en infobulle ; Source 180 px au plus ; heures en `tabular-nums`, police normale. |
| D18 | mineure | **Acceptée** | « Effacer » immédiat + `UndoBar` « … effacés · Annuler ». |
| D19 | mineure | **Acceptée** | `Btn busy` pour « Appeler » et « Demander un numéro » ; Entrée envoie (par la confirmation si transfert réel). |

### Analyste
| # | Classe | Décision | Raison et changement dans plan.md |
|---|---|---|---|
| A1 | importante | **Acceptée** | Vérifié `PhoneNumberAssignmentService::assignWithoutFingerprint` (l. 47-53). § 1.2 réécrit ; sous-titre de A1 : « renvoie le numéro en cours de la source ou en attribue un, relance son routage et compte un affichage » ; « attribué par cette demande » ou « déjà attribué depuis HH:MM » d'après `phonenumbers.assigned_at`, lu en base par 118dash (pas d'API à demander, architecture.md). Q5 réduite à la décision du marqueur. |
| A2 | importante | **Acceptée** | Succès = 2xx et `success: true`. Le proxy est corrigé au développement (`acceptJson`, `withoutRedirecting`, `timeout(10)`, corps brut, erreurs distinctes) : c'est le serveur de cette page, donc § 8 et non une demande au coordinateur. Limite de 255 caractères côté page. « 422 · IP invalide » retiré ; la ligne 302 du tableau est marquée « non observé ». |
| A3 | importante | **Acceptée** | Vérifié (longueurs 32, 6, 5, 32, 32, 32, 32, 4, 9, 11, 11). Règle de masque écrite (≤ 10 : 2 premiers « … ») ; « le masque n'est pas une protection » écrit ; état `api-200-en-cours` avec une clé de 4 caractères ; ancienne clé `api_tester_history` supprimée ; demande D4 pour aligner `SourceDetail`. |
| A4 | importante | **Acceptée** | Définition exacte de la durée d'une étape (« au moins 1,5 s plus le temps de réponse ; une étape plus courte peut manquer »), dans l'infobulle de l'en-tête ; durée de la rangée du navigateur définie ; plus aucune comparaison d'horloge (rattachement par appelant + appelé) ; Q1 demande des étapes datées par le serveur. |
| A5 | importante | **Acceptée** | Comme O3 et D8 ; le contrôleur journalise aussi l'appelant et l'appelé (§ 8) ; décision écrite au § 10 n° 7. |
| A6 | importante | **Acceptée** | Table des fins (§ 5) avec rouge ou non ; ordre de l'état des comptes écrit, « Désactivé » compris ; M = comptes actifs. « Refus après annonce » : vérifié qu'aucune branche du parcours de test ne joue un message avant de refuser (fait 3) ; la ligne existe quand même dans la table, en rouge, et Q1 demande si le cas peut arriver. « Non joignable » : défini sans référence à Live (en ligne, téléphone non enregistré sur notre serveur). |
| A7 | mineure | **Acceptée** | Vérifié `PhoneController:170-172`. § 1.1 corrigé ; Q3 réduite au cas non décroché ; Q7 remplacée par la règle UTC → Paris. |
| A8 | mineure | **Acceptée** | 9 derniers chiffres comparés à `891242331` ; D2 reste la vraie garde, la page affiche l'erreur. |
| A9 | mineure | **Acceptée** | Bouton `busy` ; absence de confirmation expliquée (§ 10 n° 8) ; `real_expires_at` affiché. |
| A10 | mineure | **Acceptée** | Fait écrit au § 2 (3 comptes en base locale, pas 4 : relevé ce jour ; aucun rôle). Transfert réel non journalisé : manque accepté au § 10 n° 12, Q10 à voxnode118. |
| A11 | mineure | **Acceptée en partie** | Le cas « transfert réel sans marque » n'existe pas : la marque est choisie pendant l'appel (fait 2). Le coût de l'agent IA est demandé (Q11) ; d'ici là l'infobulle dit « hors quota », pas « gratuit ». |
| A12 | mineure | **Acceptée** | `try/catch`, nouvelle clé, ancienne supprimée, source supprimée montrée avec son nom et sans rejeu. § 7 A3. |
| A13 | mineure | **Acceptée** | Comptes relus au clic sur Appeler ; « au dernier relevé, 10 s au plus » écrit au § 5. |

### Reste à faire avant le prototype
- Tour 2 de revue du plan par des agents neufs (tout remettre en question, y compris ce tour).
- Réponses de voxnode118 (Q1, Q2, Q4, Q9 en priorité) ; le plan est développable sans elles, et chaque réponse a sa place prévue (étapes, rattachement, S4 partagé, critère « Libre »).

## Prototype dans l'application (étapes 3 et 4, 01/12/2026)

**Fait.** `pages/Testers.vue` (en-tête, vues `.ui-seg.ui-views`, registre des 47 états), `components/testeurs/CallView.vue`, `components/testeurs/ApiView.vue`, `components/testeurs/run.js` (essai en cours au niveau du module), `lib/testeurs.js`. Contrôleurs : `SoftphoneTesterController` (index → `Testers` ; `data` lit l'état réel des téléphones sur `GET /agents` du serveur SIP, réponse Q9 ; numéros annotés de leur source ou company lues en base ; 08 91 24 23 31 retiré, 08 91 24 49 93 ajouté ; `hangup` journalise appelant et appelé), `ApiTesterController` (`index` supprimé ; `proxy` : `acceptJson`, `asJson`, `withoutRedirecting`, `timeout(10)`, validation `ip`, `fingerprint ≤ 255`, adresse `http(s)://` ; clé et corps plus journalisés ; `debug.api_key_sent` supprimé ; corps brut si non JSON ; `assigned_at` lu en base ; injoignable et erreur distingués). Routes : `/testers` ; `/softphone-tester` → `/testers?vue=appel` ; `/api-tester` → `/testers?vue=api` (+ `source_id`). `SoftphoneTester.vue` et `ApiTester.vue` supprimés ; Wayfinder régénéré (`--with-form`). Glossaire : section « Testeurs ».

**Réponses de voxnode118 intégrées :** Q1 (étape « Vérification de l'appelant » : canal client hors `Up` dans `tester-call`, `normalize-number` ou `from-providers` ; jambe `PJSIP/ai-…` jamais prise pour le canal client ; pas de refus après 183, la ligne reste dans la table des fins par prudence) ; Q5 (le sous-titre de « Demande de numéro » le dit avant l'envoi : « vraie demande : relance le routage et compte un affichage dans les statistiques de la source ») ; Q9 (état des comptes lu sur Asterisk ; « Pause » = pause dans la file ; « Non joignable » = contact `Unreachable`) ; Q11 (agent IA : « hors quota », jamais « facturé »). Q2 et Q4 sans réponse : rattachement par appelant + appelé, historique dans le navigateur.

**Vérifications faites (lecture seule) :** `data()` et `calls()` appelés sur les API de prod (200 ; test01 et test02 non enregistrés ; 0 canal de test) ; validation du proxy contrôlée sans envoi (adresse `ftp://` et IP `1.2.3` refusées en 422). **Aucune demande de numéro ni aucun appel de test réel** n'a été lancé (le testeur API écrit dans `number_displays` de prod ; l'appel exige un micro) : réponses et parcours simulés dans les états.

**Écarts au plan, décidés au prototype (avec raison) :**
| # | Constat (mesure) | Décision |
|---|---|---|
| P1 | Disposition en console avec deux titres de bloc côte à côte : `ui:check` ✗ « titres de blocs : départ x 232 / 880 » (règle P1, un seul gabarit de titre) | Formulaire et suivi dans **une seule carte** à deux volets (576 px + reste, filet `--line`), un seul titre de bloc « Appel de test » ; le suivi a un titre de section `ui-dlg-h4` dans la carte. Même chose pour « Demande de numéro » + « Résultat ». Sous 1 200 px, le volet droit passe dessous. La console voulue (§ 10 n° 2) est gardée. |
| P2 | `TextField` (champ intérieur 28 px) à côté d'un `select.ui-input` (30 px) : ✗ « contrôles de hauteurs différentes » ; `SelectField` n'a pas de groupes (`optgroup`) | Champs et listes « Remplir avec… » en `input.ui-input` / `select.ui-input` (classes retenues par kit-unification). Demande au coordinateur : `optgroup` dans `SelectField`. |
| P3 | Derniers appels de test à 1 440 px : table de 1 390 px env., Fin et Durée hors de vue (capture `appel-historique-plein`) | Appelant et Appelé réunis en « Appel » (`06 12 34 56 78 → 08 91 24 49 93`, options dessous en `.d`) ; Parcours = étapes vues sur le serveur, au-delà de deux « … › » les deux dernières (parcours complet avec durées en infobulle) ; Fin : le mot, le code SIP dessous. Toutes les rangées à 2 lignes (`.v` + `.d`, T17). |
| P4 | Lignes de hauteurs différentes (37 / 53 px) dans Dernières demandes avec l'adresse non par défaut | `.v` + `.d` partout ; l'adresse va dans le `.d` de l'heure ; « source supprimée » dans le `.d` de la source. Nom de source coupé à 28 caractères en JS (« … »), nom entier en infobulle (une coupure CSS sortait de la cellule pour ui-check). |
| P5 | PIN avec le bouton copier : ✗ ligne de base décalée de 2,5 px | Cellule PIN en `inline-flex` de 19 px (hauteur de ligne), bouton centré. |
| P6 | Rangée de fin « Fin : Fini dans le navigateur… » (répétition) | La rangée de fin porte le mot seul, en gras, et la durée totale en gras. |
| P7 | « Appel de test encore ouvert sur le serveur » faux quand l'appel est celui d'une autre personne | « Appel de test en cours sur le serveur : {appelant} → {appelé}, commencé à HH:MM:SS · {étape}. » avec « Forcer la fin sur le serveur » par appel (vrai dans les deux cas). |
| P8 | `+33000000000` affiché « 00 00 00 00 00 » | Affiché « numéro test » ; « masqué » et « numéro test » en police normale, les numéros en chasse fixe. |
| P9 | Volet du suivi à 390 px : titre et sous-titre coupés mot à mot à côté du lien et du chronomètre | En-tête du volet qui passe à la ligne (`flex-wrap`, titre 240 px au moins). |
| P10 | États API : la vraie liste des sources remplaçait celle de l'état (Source vide, clé « — » dans la capture `api-200-nouveau`) | Liste réelle ignorée une fois un état posé. |

**Contrôles :** `npm run ui:check -- /testers` : ✓ aucun problème (47 états, 1 440 et 390 px, clair et sombre) ; `npm run ui:check -- "/testers?vue=api"` : ✓ (un premier passage interrompu par un rechargement de Vite dû à un autre chantier, relancé). Captures `ui:shots` dans le dossier de travail (`testeurs/r1`), relues : 1 440 clair (repos, en cours, en ligne, plusieurs appels + confirmation, canaux, historique plein, API 200, historique API plein), 390 clair (en cours).

**Non vérifiable ici :** le **thème sombre**. `Testers` n'est pas encore dans `config/ui.php` (`redesigned`), donc les captures « sombre » sortent en clair. À relire après l'ajout par le coordinateur.

### Demandes au coordinateur
- **C1** `config/ui.php` : ajouter `'Testers'` à `redesigned` (sans lui, pas de thème sombre).
- **C2** Menu (`AppLayout.vue:95-96`) : remplacer « Testeur softphone » et « Testeur API » par une entrée **« Testeurs »** (`/testers`, groupe Téléphonie, icône `FlaskConical` ou `PhoneCall`).
- **C3** `SourceController:233` : `'tester' => url("/testers?vue=api&source_id={$source->id}")` (l'ancienne adresse redirige déjà, garder le lien direct).
- **C4** `SelectField` : accepter des groupes (`options: [{ group, options }]` → `optgroup`), pour « Remplir avec… » (liste noire, clients des 48 dernières heures).
- **C5** (repris du plan, D1) `components/Softphone.vue:107` : placeholder `0891 24 23 31` (numéro interdit) à remplacer.
- **C6** (repris du plan, D2) `useSoftphone.ts` : refuser le `891242331` dans `call` et `callTest` ; et renvoyer l'identifiant `X-Panel-Call-Id` de `callTest` (rattachement exact dès que voxnode118 expose cet en-tête dans `GET /calls`, Q2).
- **C7** (repris du plan, D4) `SourceDetail.vue` `maskKey` : clé de 10 caractères ou moins masquée « 2 premiers … ».
- **C8** Tour de revue du prototype (agents neufs + recoupement voxnode118) : pas fait dans ce chantier.

## Page réelle, tour 1 (01/12/2026)

**Qui** : quatre agents neufs sur les captures `r1` : designer (D1-D20), designer neuf (N1-N15), utilisateur (O1-O16), analyste (A1-A12). voxnode118 non contacté (consigne).
**Bilan** : 3 bloquantes, 38 importantes, 22 mineures. Corrigées : 54. Rejetées en tout ou en partie (raison écrite) : 5. Ouvertes, hors de mon périmètre (demandes au coordinateur) : 4 (thème sombre ×3 = une seule cause, menu, barre latérale).
**Note de méthode** (D, A4) : les captures `r1` étaient antérieures à la dernière modification du code (06:50 contre 06:55) et le dossier `tiles/` manquait. Ce tour-ci : `ui:shots` puis `ui:tiles` relancés sur le code final (`r2`), relus en pleine résolution.

### Chiffres et données
| # | Classe | Décision | Ce qui a changé |
|---|---|---|---|
| D6, N6, O4 | importante | **Corrigée** | Heures et durées calculées sur les mêmes instants arrondis à la seconde (`sec()` dans `lib/testeurs.js`) : durée = heure suivante − heure de l'étape ; total = fin − lancement = somme des étapes ; même règle pour l'historique enregistré. Mesure `r2/appel-termine` : 04:36:55 +1 s = :56, +2 = :58, +6 = 04:37:04, +31 = :35, +5 = :40, +6 = :46, +42 = 04:38:28 ; total 1 min 33 = 93 s = 04:38:28 − 04:36:55 = somme 1+2+6+31+5+6+42. |
| D7, N10, O9, A5 | importante | **Corrigée** | États reconstruits à partir d'un essai unique (`essai()`) : le formulaire montre l'essai, le linkedid = arrivée sur le serveur, les canaux sont ceux de l'étape affichée (contextes et applications lus dans `extensions.conf` et `pjsip.conf` : client `PJSIP/panel-…`, jambe `PJSIP/test01-…` en `agents`/`AppQueue`, transfert = canal client redirigé en `transfer`/`MusicOnHold`, sans canal Local), l'essai fini est en tête de l'historique (comme `finish()`). Historique : 9 scénarios (refus 404 en 3 s, annulé avant décroché, sans attente, agent IA, relais agent IA → file, transfert simulé, transfert réel → « Transfert vers »), total = somme des étapes. PIN distincts. API : sources et numéros de la base locale (Franck, Mehdi, RTBE), un numéro par source, fenêtres 20 / 40 min, temps de réponse variés, DNS en échec en 41 ms, chaque résultat dans l'historique. Canaux : 2 canaux réels au lieu de 4 inventés (la demande de vrais relevés reste en Q12). |
| A4 | importante | **Corrigée** | Captures refaites sur le code final. « commencé à » de l'autre appel = heure du linkedid (mesure `r2/plusieurs-serveur` : autre appel commencé à 04:31:41, ouvert depuis 6 min 40, linkedid = T − 400 s : concordent). |
| O1 | importante | **Corrigée** | Une seule heure par appel : celle du lancement (arrondie comme le tableau) pour l'appel suivi, dans le message, la confirmation et le titre de la fenêtre des canaux ; celle du linkedid pour un appel d'un autre poste. Règle écrite au plan § 5. |
| O3 | importante | **Corrigée** | « ouvert depuis 6 min 40 » (durée du plus vieux canal, mesurée par Asterisk, sans comparaison d'horloge), « 2 h 14 » au-delà d'une heure, et « le 30 nov. à … » si l'appel n'est pas du jour. |
| O8 | importante | **Corrigée** | Contextes de transfert testés avant la jambe de l'agent. Vérifié dans `extensions.conf` : un transfert redirige le canal client et l'agent est déjà libéré ; l'ordre ne change donc rien dans le cas normal et donne la bonne étape si la jambe traîne. Q12 posée (plan § 11). |
| A1 | importante | **Corrigée** | `start()` pose l'essai avant toute attente : « Appel en cours… » désactivé dès le clic ; un second `start()` est refusé ; un échec de `callTest` n'efface l'essai que si c'est le sien, et sa raison va dans `launchError`. |
| A2 | importante | **Corrigée** | `hangup` compte les réponses 2xx (et 404 : canal déjà parti), renvoie `hungUp` et `failed`, 502 si aucun canal n'est raccroché ; le message dit « N canaux raccrochés sur le serveur, M refusés ». Vérifié par lecture du code, aucun raccrochage réel. |
| A3 | importante | **Corrigée** | Vérifié `PhoneNumberAssignmentService:473-478`. Sous-titre : « vraie demande : peut attribuer un numéro du stock et compte un affichage dans les statistiques de la source » ; glossaire et plan § 1.2, § 7 corrigés. |
| A6 | importante | **Corrigée** | Plan § 4.1 (ligne État) et § 5 réécrits avec la source réelle (`GET /agents` : registered, contact_status, in_call, paused) ; écart à Live fondé sur le ping retiré ; état du plan à jour. |
| O5 | importante | **Corrigée** | La valeur du Code est dans un `span.ui-neg` (la couleur `--tx` de `.ui-facts dd` l'emportait). Mesure `r2/api-injoignable` : « Injoignable : adresse introuvable » en rouge. 401, 422, 503, non JSON : même chemin. |
| A8 | mineure | **Corrigée** | « déjà attribué depuis » avec `when()` (date hors du jour) ; règle alignée sur `number_displays.new_number` (seconde de départ) et écart d'horloge écrit au glossaire. Lire `number_displays` : rejeté, la ligne est écrite après la réponse (`app()->terminating`). |
| A9 | mineure | **Corrigée** | Corps affiché `{}` et `-d '{}'` dans la commande curl : c'est ce que le proxy envoie. |
| A11 | mineure | **Corrigée** | Appelé retenu par linkedid à sa première vue en `from-providers` (`run.js`, `noteCalled`) ; le contrôleur journalise « transféré vers {exten} » quand le canal n'est plus en `from-providers`. Limite (rechargement après transfert) : Q13. |
| A7 | mineure | **Corrigée** | Chronomètre masqué une fois l'appel fini (le total est dans la rangée de fin). |
| A12 | mineure | **Corrigée** | Parcours vide : « — » en `.zero` ; durée nulle en `.zero` aussi (ui:check). |
| N13, A10 | mineure | **Corrigée** | « Temps de réponse » dans les deux blocs, même infobulle. |

### Forme
| # | Classe | Décision | Ce qui a changé |
|---|---|---|---|
| N1, D3 | bloquante / importante | **Corrigée** | Colonnes Compte · État · PIN · Nom : la réponse (État) suit le compte ; le Nom, dernier et extensible, part dans le défilement au téléphone (fondu de `ScrollBox`). Mesure `r2/390 appel-en-ligne` : Compte, État, PIN visibles, « Testeur 2 · pos… » sous le fondu. |
| N2 | bloquante | **Corrigée** | Au téléphone, l'heure passe sous l'étape (`.d`, « 04:41:08 · en cours ») et la colonne Heure disparaît : Étape et Durée tiennent. Mesure `r2/390 appel-en-ligne` : « Transfert simulé vers 01 70 81 46 02 » sur une ligne, « 7 s » visible. Une étape au nom anormalement long (étape inconnue) défile avec le fondu. |
| D2, N3 | importante | **Corrigée** | Sous 600 px, le titre prend toute la largeur (`flex-basis: 100%`), lien et chronomètre dessous ; chaque numéro en `nowrap`. Mesure `r2/390` : titre sur une ligne, « 06 12 34 56 78 → 08 91 24 49 93 » sur une ligne, « Canaux du serveur (1) › 1 min 40 » dessous. |
| D4, N8 | importante | **Corrigée** | « Copier la commande curl » va dans l'en-tête de la section « Requête envoyée » (qu'il copie) ; le sous-titre du Résultat tient sur une ligne, coupé par « … » avec le nom entier en infobulle. Nom de source gardé (N8 proposait de le retirer) : après l'envoi, le formulaire peut changer de source, le sous-titre dit à quoi répond ce résultat. Mesure `r2/api-200-nouveau` 1440 : « 04:39:33 · Annuaire inversé partenaires Belgique et Luxembourg » sur une ligne. |
| D5, O2, O16 | importante / mineure | **Corrigée** | Un `Notice` par appel ouvert sur le serveur, qui nomme l'appel et porte son propre « Forcer la fin sur le serveur » ; plus de bouton au pied. Même libellé pour le bouton, le titre et l'action de la confirmation. Le mien est rouge (« Cet appel est encore ouvert sur le serveur »), celui d'un autre poste neutre. |
| D9, N7, D10 | importante / mineure | **Corrigée** | Le formulaire s'arrête à son contenu (`align-self: start`) : « Appeler » est juste sous Options. Les pieds n'ont plus de filet propre : aucun filet horizontal ne se décale d'un volet à l'autre. N7 proposait un pied collé en bas : rejeté, c'est ce qui créait le vide de D9. |
| D11 | mineure | **Corrigée** | Le suivi a toujours son tableau (en-têtes Heure · Étape · Durée) ; sans appel, une rangée vide « Aucun appel de test en cours. ». Même structure dans tous les états. Résultat vide : plus de filet propre non plus. |
| O6, D17 | importante / mineure | **Corrigée** | Pendant l'essai, champs, listes et interrupteurs désactivés (rendu désactivé du kit) et montrant l'essai lancé ; après, l'essai reste pour relancer. « Transfert réel » revient à non à la fin de l'essai (et non plus au lancement, pour que le formulaire dise ce qui est en cours). |
| O7 | importante | **Corrigée** | 404 → « Numéro appelé inconnu », 403 → « Numéro appelé absent » (réponse Q1) ; dessous ou à la suite : « refusé sans décrocher · SIP 404 Not Found » ; table des codes dans l'infobulle de l'en-tête Fin. Autres codes : tels quels. |
| D13, N5, O11, D12, N4 | mineure / importante | **Corrigée** | Une règle par donnée (plan § 7, Conventions) : numéros de téléphone en police normale `tabular-nums` comme Appels, jamais coupés ; chasse fixe pour les saisies et le technique (PIN, clé, fingerprint, IP, requête, JSON, canaux). « Fin : » : absent du code depuis P6, absent des captures `r2`. |
| N9 | importante | **Corrigée** | Fingerprint et IP : même gabarit (champ extensible, liste au bord droit, commun avec l'adresse de l'API) ; au téléphone, la liste passe sous le champ, à gauche, dans les deux rangées. |
| D18, N15 (en partie) | mineure | **Corrigée** | Au téléphone, requête et réponse en `white-space: pre` qui défilent en largeur, jamais coupées au milieu d'un mot ; faits en `.ui-facts.stack` (« Temps de réponse » ne tient pas en 110 px). Ellipse du `select` : demande C10. |
| D19 | mineure | **Corrigée** | « 5 appels · enregistrés dans ce navigateur », « aucun appel enregistré dans ce navigateur » ; « 30 demandes · enregistrées dans ce navigateur ». |
| D16 | mineure | **Corrigée** | Comptes de test sur toute la largeur (Nom extensible), comme les autres blocs. |
| O12 | mineure | **Corrigée** | Chaque numéro en `nowrap` (sous-titre, messages, historique). |
| O13 | mineure | **Corrigée** | En échec, Numéro, Affiché jusqu'à et Réservé jusqu'à ne sont plus montrés ; Code dit la cause en mots (« adresse introuvable », « connexion refusée », « pas de réponse en 10 s »), le message cURL reste seulement dans Réponse brute. |
| O14 | mineure | **Corrigée** | Venait du nom de démonstration (« Ancienne source supprimée ») : nom réaliste ; « · supprimée » à la suite du nom, en `--tx-3`. |
| O15 | mineure | **Corrigée** | Option agent IA cochée : l'étape « Agent IA » reste dans le parcours abrégé (« … › Agent IA › … › x › y »). |
| N12 | mineure | **Corrigée** | « … » (U+2026) et « › » en `--tx-3`. |
| D15 | mineure | **Corrigée en partie** | Dernières demandes : une ligne par demande ; l'adresse autre que celle par défaut passe en infobulle de l'heure (« Envoyée à … ») et revient au rejeu. **Rejeté pour Derniers appels de test** : les options lancées (`.d` sous l'appel) et le code SIP (`.d` sous la fin) font partie de l'essai ; sur une ligne, à 1 440 px, une colonne Options (jusqu'à 230 px) ne laisse plus la place au Parcours (mesuré sur `r2` 1 280 : le tableau débordait déjà, Durée hors de la carte). Pour tenir à 1 280, « Message avant transfert » sort de la forme courte quand un transfert le suit (il reste dans l'infobulle) : parcours le plus long « … › En ligne avec test01 › Transfert simulé vers 01 70 81 46 02 ». **Reste ouvert** (mesuré sur `r2`, découpe pleine résolution de `1280-clair appel-historique-plein`) : à 1 280 px la colonne Durée et la fin de « SIP 404 Not Found » sont encore sous le fondu de défilement ; à 1 440 le tableau tient. À traiter au tour 2 (piste : Heure et Appel plus étroits, ou Durée avant Parcours). |
| D14 | mineure | **Rejetée** | Une coupure CSS fait sortir le texte de sa cellule pour `ui:check` (constaté en P4) : le nom reste coupé en JS, seuil porté à 32 caractères, nom entier en infobulle. La place libre que voyait D14 venait de la 2e ligne de l'heure, supprimée (D15). |
| N14 | mineure | **Ouverte** (C11) | `DetailDialog` n'a pas d'emplacement pour un sous-titre en chasse fixe ; en attendant : « identifiant 1796093441.1182 » en police normale. |
| D1, N11, O10 | bloquante / importante | **Ouverte** (C1) | `Testers` n'est pas dans `config/ui.php` (je ne peux pas le modifier) : les captures « sombre » sont encore claires. Le code n'emploie que des variables du thème (`ui:check` : aucune couleur hors thème). **Le sombre n'a pas été vu** : à relire dès C1. |
| D8, O10 | importante | **Ouverte** (C2) | Menu dans `AppLayout.vue` (hors périmètre). |
| D20 | mineure | **Ouverte** (C9) | Hauteur de la barre latérale : gabarit commun (`AppLayout.vue`). |

### Relecture en pleine résolution (`r2`, tuiles)
- `appel-termine` 1440 : recoupement heures / durées ci-dessus ; essai fini en tête de « Derniers appels de test » (04:36, 06 12 34 56 78 → 08 91 24 49 93) ; « Appeler » à 32 px sous Options ; pas de chronomètre.
- `appel-plusieurs-serveur` 1440 : deux `Notice`, un bouton chacun ; confirmation « Forcer la fin de celui-ci : 06 12 34 56 78 → 08 91 24 49 93, commencé à … ? », action du même nom.
- `390 appel-en-ligne` : en-tête du suivi, Étape · Durée, comptes (mesures ci-dessus).
- `api-200-nouveau`, `api-injoignable` 1440 : sous-titre sur une ligne, Code rouge, faits réduits en échec, requête avec `{}`.
- `api-historique-plein` : une ligne par demande, Temps de réponse dans la carte après réduction des colonnes (premier passage : colonne hors de la carte, corrigée puis recapturée).
- `ui:check -- /testers "/testers?vue=api"` : ✓ aucun problème (47 états, 1 440 et 390, clair ; sombre non effectif tant que C1 n'est pas fait).

### Demandes au coordinateur (ajouts)
- **C1** (rappel, bloquant pour finir) : `'Testers'` dans `redesigned` de `config/ui.php`, puis captures sombres à relire.
- **C2** (rappel) : `AppLayout.vue:95-96` : une seule entrée « Testeurs » (`/testers`, Téléphonie), allumée sur `/testers` quelle que soit la vue (`?vue=`).
- **C9** : barre latérale en hauteur pleine (fond qui s'arrête avant le bas de page sur une page longue, D20) : gabarit commun, à vérifier sur toutes les pages.
- **C10** : `select.ui-input { text-overflow: ellipsis }` dans theme.css (nom de source tronqué sans « … » au téléphone, N15).
- **C11** : `DetailDialog` : slot `sub` (ou prop `subMono`) pour un identifiant technique en chasse fixe (N14).
- Questions Q12 et Q13 pour voxnode118 ajoutées au plan § 11.

## Page réelle, tour 2 (01/12/2026)

**Qui** : trois agents neufs sur les captures `r2` : designer (D1-D13), designer neuf (N1-N11), utilisateur (O1-O11). voxnode118 non contacté (consigne).
**Bilan** : 6 bloquantes (dont 4 = une seule cause : thème sombre, C1), 20 importantes, 9 mineures. Corrigées : 30. Rejetées en partie (raison écrite) : 3 (D7, D13, N5). Ouvertes, hors de mon périmètre : C1 (thème sombre dans `ui:shots`), C2 (menu).
**Note de méthode** (D2, O8) : les tuiles `r2` dataient d'avant les PNG refaits. Ce tour : tout le code modifié d'abord, puis `ui:check` (zéro ✗), puis `ui:shots` et `ui:tiles` dans `r3` **après** la dernière modification ; mesures faites sur `r3` et sur des captures ciblées (`scratchpad/testeurs/m`, script de mesure propre au chantier, hors `scripts/ui-*`).
**Thème sombre** (D2, N4, O9) : `config/ui.php` reste sans `Testers` (je ne peux pas le modifier), donc les captures « sombre » de `ui:shots` sont encore claires. Pour juger le sombre quand même, captures faites en ajoutant la classe `html.dark` après chargement (même règle que la vue racine pour une page refaite) : `m/appel-en-ligne-1440-sombre`, `m/appel-encore-ouvert-1440-sombre`, `m/api-200-nouveau-1440-sombre`, `m/appel-termine-390-sombre`. Relu : fond `#0f1115`, Notice rouge lisible (texte `--neg` sur fond teinté), « Libre » vert, « Désactivé » en `--tx-4`, interrupteurs éteints visibles, pastille « en cours » en `--acc-ink` sur `--acc-bg`, bouton principal `--acc` à texte sombre, « nouveau » / « déjà attribué » en `--tx-3`. Aucune couleur hors thème (`ui:check`). C1 reste nécessaire pour que l'application l'affiche.

### Suivi de l'appel
| # | Classe | Décision | Ce qui a changé, et mesure |
|---|---|---|---|
| D1, O1 | bloquante | **Corrigée** | Tableau à largeurs fixes (`table-layout: fixed`) : Heure 88 px, Durée 104 px à droite (76 px au premier essai : « 1 min 33 » en gras du pied débordait de 13 px au téléphone, vu sur la tuile `390 appel-termine`, corrigé), Étape prend le reste ; le nom de l'étape se coupe par « … » (nom entier en infobulle), la pastille « en cours » reste entière. La fin passe en pied de tableau (`tfoot`, rangée de conclusion) : le mot sur la ligne (« Numéro appelé inconnu »), le détail dessous (« refusé sans décrocher · SIP 404 Not Found », `.sub` qui passe à la ligne au besoin, code SIP jamais coupé). Mesure 1 280 `appel-en-ligne` : Heure 801-889, Étape 889-1152, Durée 1152-1256 (px CSS), bord droit de toutes les durées à 1 236 dans un volet de 455 px, « 5 s » entier, aucun fondu (`scrollWidth` 455 = `clientWidth` 455). 1 280 `appel-refuse` : « 1 s », « 2 s », « 3 s » visibles, détail sous le mot. 390 : Durée 272-376, bord droit des durées et du total « 1 min 33 » à 362 ; 1 440 : bord droit à 1 388 pour toutes, total compris. |
| D3 | importante | **Corrigée** | Mêmes largeurs dans tous les états (mesure 1 440 : Heure 809-897, Étape 897-1304, Durée 1304-1408 au repos, en cours et fini) ; ligne du sous-titre toujours réservée (« — » en `--tx-4` sans appel) : en-têtes à la même hauteur (y 327 au repos et à la fin d'appel). |
| N2, O5 | importante | **Corrigée** | Un appel fini dans le navigateur que le serveur garde ouvert finit par « Fin dans le navigateur » (plus « Appel terminé »), dans le suivi et l'historique. L'essai note `wasOpen` au relevé qui le constate (≥ 3 s après la fin) et met à jour sa ligne d'historique ; « Forcer la fin » sur son propre appel note `forced`. Historique : « resté ouvert sur le serveur » ou « fin forcée sur le serveur » en rouge sous la fin (mesure `m/…historique-plein-1280` rangée 01:08). Glossaire mis à jour. |
| O2 | importante | **Corrigée** | Confirmation dès que l'appel n'est pas celui de cet essai, même seul sur le serveur : « Cet appel n'a pas été lancé depuis cette page : il peut être l'essai d'une autre personne. Forcer la fin de l'appel masqué → numéro test, commencé à 05:49:11 ? », bouton rouge (`danger`). L'appel rouge de cet essai se raccroche sans confirmation. |
| O4 | importante | **Corrigée** | Démonstration cohérente : l'autre appel (plusieurs, orphelin) est en ligne avec test01 (jambe `PJSIP/test01-…` `Up`), et test01 est « En appel » au même relevé ; idem dans l'état des canaux. Le pied dit alors « Aucun compte de test libre » (test02 en pause, test03 désactivé), ce qui concorde. |
| D10, N5 | mineure / importante | **Corrigée en partie** | Les états partent d'un même instant repris à chaque état (`T`), et le relevé (`run.at`) est celui des canaux : l'écart venait du temps entre le chargement et l'état (5-6 s). La fenêtre dit « identifiant … · relevé à 05:54:42 » ; infobulle de Durée : âge du canal compté par le serveur depuis sa création, au relevé ; le canal client naît à l'arrivée sur le serveur (après Connexion), celui d'un compte dès qu'il sonne. **Rejeté** : aligner la durée du canal test01 sur l'étape « En ligne » ; 44 s contre 38 s est juste (6 s de sonnerie comprises), le dire en infobulle vaut mieux que fausser la donnée. |
| D11 | mineure | **Corrigée** | Notice : première ligne = le fait + la paire « appelant → appelé » dans un seul `nowrap` ; seconde ligne en `--tx-3` : « Commencé à …, ouvert depuis … · étape ». Mesure `m/appel-plusieurs-serveur-1440` : paire entière sur sa ligne, seule la première ligne en rouge. |
| N3, N10 | importante / mineure | **Corrigée** | Mêmes retraits pour les deux volets et les tableaux : 20 px (14 px sous 900 px, comme `--edge-x`). Titre du suivi centré sur le premier champ : mesure 1 440, titre y 275 h 20 (centre 285), champ Appelant y 270 h 30 (centre 285). 390 : libellés, titre et en-têtes partent tous à x 28. |
| O7 | importante | **Corrigée** | `GET /data/softphone-tester/calls` ajoute `brand` aux canaux en `transfer` / `transfer-announce` (numéro de transfert lu dans `brands.phonenumber`, marque active d'abord) : « Transfert simulé vers Bouygues Telecom » ; marque de plus de 24 caractères coupée, marque entière et numéro en infobulle (suivi et parcours). Sans marque : le numéro, comme avant. Vérifié en base locale (+33600000006 → Bouygues Telecom ; numéro inconnu → sans nom). |
| N8 | mineure | **Corrigée** | Onglet : compteur `.n` « 1 » (infobulle « 1 appel de test en cours »), plus de mot. |

### Derniers appels de test
| # | Classe | Décision | Ce qui a changé, et mesure |
|---|---|---|---|
| N1, D5 | bloquante / importante | **Corrigée** | Colonnes Heure · Appel · Fin · Durée · Parcours : la réponse avant le parcours ; le parcours prend le reste et se coupe par « … » au-delà du téléphone (infobulle : parcours complet). Fin « resté ouvert » raccourci (« fin forcée sur le serveur »). Mesure 1 280 `historique-plein` : 121 + 245 + 175 + 79 + 412 = 1 032 px = largeur de la carte, aucun fondu ; « 1 min 52 », « SIP 404 Not Found » entiers. 1 440 : Durée 850-934, Parcours 934-1408, aucun fondu. |
| O3 | importante | **Corrigée** | Parcours = ce qui change quand on règle l'attente ou la file : « Sonne après 49 s › En ligne avec test01 », « Agent IA après 9 s », « Sonne après 41 s › Transfert simulé vers Bouygues Telecom » ; sans sonnerie, la dernière étape (« … › Attente forcée »). Définition en infobulle de l'en-tête et au glossaire. |
| D6, O6 | importante | **Corrigée** | Sous 600 px, Heure et Appel disparaissent ; « 05:08 · vers 08 91 24 49 93 » passe sous la fin. Fin (rouge si refus) et Durée visibles, le parcours défile. Mesure 390 : Fin 14-244, Durée 244-323, carte jusqu'à 376. |
| D7 | mineure | **Corrigée en partie** | Rangées sur une ligne quand aucune rangée n'a de seconde ligne (`histD`). Options : sous le parcours qu'elles expliquent. **Rejeté** : options et code SIP sur la même ligne ; à 1 280 ils ajoutent jusqu'à 240 px à Appel ou Fin, et la Durée repasserait sous le fondu (D5, N1). |
| D8, N6 | mineure | **Corrigée** | Vide : plus de sous-titre, la rangée vide porte seule le message (Appel et API). |
| N7 | mineure | **Corrigée** | « Effacer » en `.ui-btn` dans `.ui-sec-tools` (Appel et API). |

### Formulaires et vue API
| # | Classe | Décision | Ce qui a changé, et mesure |
|---|---|---|---|
| N9, O11, D12 | mineure | **Corrigée** | Numéros en forme nationale dans les champs (« 06 12 34 56 78 »), mis en forme à la perte du focus, au choix dans « Remplir avec… » et au rejeu ; l'appel part au format international (`toInternational`), comme avant. Le numéro test (+33000000000) reste tel quel, nommé sous le champ : « numéro test : aucune marque, aucune source » (`FormRow hint` ; `ui:check` signale une taille isolée de 12 px : c'est l'aide du kit). |
| D4, N11 | importante / mineure | **Corrigée** | Une seule forme de copie dans les en-têtes du Résultat : `.ui-btn` à libellé de 30 px, « Copier la commande curl » et « Copier la réponse » (« Copié » une seconde et demie). `CopyButton` reste pour les valeurs en ligne (Clé API, PIN). |
| D9 | mineure | **Corrigée** | Fingerprint coupé au milieu seulement au-delà de 20 caractères (10 … 6) : « fingerprint_test_1 » entier (mesure `m/api-200-nouveau-1440-sombre`). |
| O10 | mineure | **Corrigée** | Chaque demande enregistre « nouveau » ou « déjà attribué » (même règle que le Résultat), affiché en `--tx-3` à la suite du numéro, sur la même ligne. |
| D13 | mineure | **Corrigée en partie** | Volet formulaire collant (`position: sticky`) à 1 200 px et plus, dans les deux vues : il reste en vue quand le suivi ou la réponse brute est long. **Rejeté** : remplir ou réduire ce blanc ; il vient de la carte à deux volets (décision P1), dont le volet de droite grandit avec le suivi. Entre 1 200 et 1 320 px la carte défile en largeur (règle du thème) et le volet n'y colle pas. |

### Relecture en pleine résolution (`r3` et captures ciblées)
- `appel-en-ligne` 1 280 : en-têtes Heure · Étape · Durée sur une ligne, « Transfert simulé vers Bouyg… » + « en cours » + « 5 s », aucun fondu.
- `appel-refuse` 1 280 et 390 : fin en rouge, détail dessous (390 : « 05:55:59 · refusé sans décrocher · » puis « SIP 404 Not Found » entier à la ligne), un seul filet au-dessus de la fin (filet double corrigé).
- `appel-historique-plein` 1 280 et 390 : mesures ci-dessus ; « Effacer » en bouton.
- `appel-plusieurs-serveur` 1 440 : confirmation pour l'appel de l'autre poste, deux Notices au format D11, test01 « En appel ».
- Sombre (forcé, voir plus haut) : appel en ligne, encore ouvert, API 200, 390 fini.
- `ui:shots` et `ui:tiles` `r3` relancés en entier après la dernière modification (largeur de Durée) ; captures blanches contrôlées (taille < 100 Ko, ouvertes). Le pied de tableau (`tfoot`) n'est pas couvert par `ui:check` : son alignement est mesuré à part (ci-dessus).
- `ui:check -- /testers "/testers?vue=api"` : ✓ aucun problème (⚠ 12 px de l'aide du kit, justifiée). Deux passages précédents interrompus par des rechargements de Vite (passe du kit en parallèle, `Notice.vue` modifié à 08:52), relancés.

### Demandes au coordinateur (rappels)
- **C1** (bloquant pour présenter) : `'Testers'` dans `redesigned` de `config/ui.php` ; puis `ui:shots` sombre à relire.
- **C2** : `AppLayout.vue` : une seule entrée « Testeurs » (`/testers`), allumée quelle que soit la vue.
- C3 à C11 : inchangés (voir tour 1).

## Page réelle, tour 3 (01/12/2026)

**Qui** : trois agents neufs sur les captures `r3` : designer (D1-D13), designer neuf (N1-N8), utilisateur (O1-O9). voxnode118 non contacté (consigne).
**Bilan** : 2 bloquantes (D1, O4 : une seule cause, C1), 13 importantes, 15 mineures. Corrigées : 25. Corrigée en partie : 1 (D4). Rejetées avec raison : 2 (N8, O8). Ouvertes hors de mon périmètre : D1/O4 (C1), D2 (C2, C9).
**Méthode** : tout le code modifié d'abord, `ui:check` (zéro ✗) après chaque série, puis `ui:shots` et `ui:tiles` dans `r4` **après** la dernière modification ; mesures en px CSS par `scratchpad/testeurs/measure.mjs` (`p4.js` : position du texte de chaque cellule, par `Range`, et non de la boîte), sorties dans `scratchpad/testeurs/m4.txt`. Un état (`testers-vue-api-390-sombre`, `api-ip-invalide`) manque dans `r4` : rechargement de Vite pendant la capture (passe du kit en parallèle) ; le même état est capturé dans les 11 autres variantes.

### Gabarit
| # | Classe | Décision | Ce qui a changé, et mesure (`r4`, `m4.txt`) |
|---|---|---|---|
| D1, O4 | bloquante | **Ouverte** (C1) | `config/ui.php` reste sans `Testers` (hors de mon périmètre) : les captures « sombre » de `r4` sont encore claires. Sombre relu sur captures forcées (`html.dark`, comme la vue racine pour une page refaite) : `m4t/tiles/appel-en-cours-1440-sombre`, `appel-historique-plein-1440-sombre`, `api-200-nouveau-1440-sombre`, `appel-suivi-erreur-390-sombre` : fond `#0f1115`, « Raccrocher » en `--neg` sur fond sombre lisible, « en cours » `--acc-ink` sur `--acc-bg`, Notice rouge teintée lisible, « Libre » vert, « Désactivé » `--tx-4`, liens `--acc`. Aucune couleur hors thème (`ui:check`). |
| D2 | importante | **Ouverte** (C2, C9) | Menu et barre latérale : `AppLayout.vue`, hors périmètre. Rappel ci-dessous. |
| D3 | importante | **Corrigée** | Titre du bloc : « Lancement de l'appel » (le nom de l'action, comme « Demande de numéro ») ; l'onglet « Appel de test » ne se relit plus dessous. plan.md § 10.13. |
| N6 | mineure | **Corrigée** | « Historique du softphone › » passe dans la ligne du titre du bloc (`ui-sec-tools`), comme « Documentation de la source › » ; l'en-tête de page n'a plus que le H1 dans les deux vues. Mesure 1 440 : les deux liens à y 212 h 30, bord droit 1 408. |
| D4 | importante | **Corrigée en partie** | Plus de « — » sous le titre du suivi : la ligne du sous-titre est réservée par une hauteur minimale vide (18 px), dans Suivi **et** Résultat. Suivi vide = titre, ligne réservée, message (`p.msg.empty`, plus de tableau), même gabarit que Résultat. Mesure 1 440 : titres y 275, ligne réservée y 297, message y 327 dans les deux volets ; 390 : Suivi titre 627 / message 679, Résultat titre 722 / message 774 (même écart 52). **Rejeté** : rien. Les en-têtes Heure · Étape · Durée n'apparaissent qu'avec un appel ; les largeurs fixes du suivi (D1, D3 du tour 2) empêchent toujours les colonnes de bouger. |
| D5, N1 | importante | **Corrigée** | Sous 600 px, la colonne masquée reste `:first-child` : la première colonne visible reçoit le retrait de bord (`.trace .c-h + th/td`, `.hist .c-a + th/td`), et le message de tableau vide aussi (`td.empty` : 20 px fixes dans le thème, `--edge-x` ici ; demande C12). Mesure 390 (texte) : titre « Suivi de l'appel » 28, « Étape » 28, « Connexion » 28 ; « Comptes de test » : « Compte » 28 ; « Derniers appels » : « Fin » 28, message vide 28 ; durées : bord droit 362 (14 px du bord de carte 376) ; à gauche 14 px aussi. Tuiles `390-clair-full__r1c0`, `390-clair-state-appel-termine__r1c0`. |
| D6, N2 | importante | **Corrigée** | Largeurs fixes, identiques vide et plein. Derniers appels de test (≥ 601 px, `table-layout: fixed`) : Heure 124, Appel 252, Fin 204, Durée 88, Parcours le reste (mesurées sur le contenu le plus long : 124, 251, 197, 85). Mesure 1 440, vide / fini / plein : Heure 252, Appel 370, Fin 622, bord droit de Durée 886, Parcours 914, aux trois états. Comptes de test : Compte 120, État 148, PIN 136, Nom le reste : Compte 252, État 366, PIN 514, Nom 650 dans tous les états. Dernières demandes : Heure 124, Fingerprint 164, IP 128, Code 228, Numéro 224, Temps de réponse 104 (« Temps de / réponse » sur deux lignes, `th.w2` du thème), Source le reste (204 px à 1 440) ; mesure vide / 200 / plein : Source 370, Fingerprint 574, IP 738, Code 866, Numéro 1 094, bord droit 1 388. Sous 1 440 px, Dernières demandes garde 1 176 px et défile (à 1 280 il défilait déjà en `r3` : 7 colonnes ne tiennent pas en 1 032 px sans couper un code ou un numéro). Nom de source coupé à 24 caractères (entier en infobulle). |
| D10 | mineure | **Corrigée** | Sections du volet Résultat à la même distance de leur filet : `raw-h` passe de 10 à 16 px en haut (rangée de 30 px du bouton) ; centre du titre à 31 px du filet pour Résultat (254 → 285), Requête envoyée (472 → 503) et Réponse brute (651 → 682). |
| D13, N7 | mineure | **Corrigée** | Sous 600 px, champ et « Remplir avec… » sur une ligne (champ extensible, liste 150 px), l'aide juste sous le champ. Mesure 390 : Appelant 28-214 + liste 222-362 dans les deux vues (un seul bord droit à 362) ; aide « numéro test : … » directement sous le champ (tuile `390-clair-full__r0c0`). Premier passage : la rangée de la vue Appel n'avait pas toute la largeur (liste jusqu'à 372, hors de la carte), corrigé (`width: 100%`) et recapturé. |
| D12 | mineure | **Corrigée** | Compteur « 1 » de l'onglet seulement hors de la vue Appel. Onglets identiques au repos et en appel (mesure : 235-339 et 339-461 dans les deux états). |
| D8 | mineure | **Corrigée** | « Raccrocher » en `.ui-btn.danger` (texte `--neg`), comme le bouton du softphone en haut (tuile `appel-agent-ia__r0c2`). |

### Chiffres, mots et états
| # | Classe | Décision | Ce qui a changé, et mesure |
|---|---|---|---|
| O1 | importante | **Corrigée** | Un compte dont une jambe `PJSIP/testNN-…` est `Ringing` dans les canaux relevés est « Sonne » (`--tx`), et n'est plus compté libre (`ringingAgents`, `run.js`). Infobulle d'État et glossaire à jour. Tuile `appel-en-cours__r1c0` : test01 « Sonne », sous-titre « aucun libre sur 2 · 1 désactivé » (test02 en pause), cohérent avec « Sonne chez test01 · en cours ». |
| O2 | importante | **Corrigée** | Étapes « Sonne chez l'agent IA » (jambe `PJSIP/ai-…` pas encore `Up`) et « En ligne avec l'agent IA » (`Up`), `stageOf`. Parcours : « Sonne après 9 s › En ligne avec l'agent IA » ; relais : « Agent IA sans réponse › Sonne après 17 s › En ligne avec test01 » (tuile `appel-historique-plein__r1c1`). « Agent IA » seul reste lu pour les essais déjà enregistrés. Suivi `appel-agent-ia` : 1 + 2 + 6 + 2 + 20 = 31 s = chronomètre. |
| O3 | importante | **Corrigée** | Fin après décroché : « Raccroché depuis le panel » (bouton Raccrocher de la page ou du softphone, noté `endedBy: 'local'` dans `useSoftphone.ts` au moment du BYE envoyé) ou « Raccroché par le serveur » (BYE reçu). Infobulle de Fin (suivi et historique) : ce que chaque mot couvre. Nouvel essai de démonstration : coupé par le serveur après le message d'accueil (« Raccroché par le serveur », parcours « … › Message d'accueil »). Cause Q.850 non lue : plan.md § 10.16. Glossaire à jour. Les anciens essais gardent « Appel terminé ». |
| O5 | mineure | **Corrigée** | Suivi perdu : la dernière étape s'arrête au dernier relevé réussi et « en cours » devient « dernier relevé à 07:34:14 » (`--tx-3`) ; le chronomètre (navigateur) continue. Tuile `appel-suivi-erreur__r0c2` : Message d'accueil 2 s figé, chronomètre 7 s. |
| O6, D9 | mineure | **Corrigée** | Une seule paire de mots : « nouveau » / « déjà attribué » dans Résultat et Dernières demandes, l'heure (« depuis 14:02 ») seulement dans Résultat ; définition en infobulle de « Numéro » des deux blocs. Glossaire à jour. |
| N4, O7 | mineure | **Corrigée** | Les numéros sont mis en forme au clic sur Appeler aussi (Entrée sans perte du focus), avant la confirmation ; l'état de démonstration passe par `field()`. Tuile `appel-confirmer-transfert__r0c0` : champ « 06 00 00 00 04 ». |
| N3, O9 | mineure | **Corrigée** | Le « — » d'une valeur absente n'est plus dans la chasse fixe : IP, Fingerprint (Dernières demandes), Clé API, PIN, Canal / Contexte / Application (fenêtre des canaux) ; la valeur présente seule est en `.mono`. Tuile `api-200-nouveau__r1c1` : « — » d'IP de même longueur que celui des autres colonnes. |
| N5 | mineure | **Corrigée** | Requête et réponse brute en `white-space: pre` à toutes les largeurs, défilement horizontal : l'adresse n'est plus coupée au trait d'union (tuile `api-injoignable__r0c2`). |
| D7 | mineure | **Corrigée** | Nom de l'étape en `.nw` dans les Notices : « Attente forcée », « En ligne avec test01 » entiers (tuile `appel-plusieurs-serveur__r0c2`). |
| D11 | mineure | **Corrigée** | « Canaux de l'appel (1) › » ; fenêtre « Canaux de l'appel de 07:33:30 ». |
| N8 | mineure | **Rejetée** | Raison écrite dans plan.md § 10.14 : le sous-titre répond à la question 1 dans tous les états ; le message dit la conséquence à l'endroit de la décision, hors de vue du sous-titre. |
| O8 | mineure | **Rejetée** | Passer le contexte sous le libellé fait une rangée plus haute que les autres (`ui:check` : « rangées de hauteurs différentes : 37, 54 px », essayé puis retiré). Le contexte et l'application sont entiers en infobulle et, en chasse fixe, dans la fenêtre « Canaux de l'appel (n) › » ouverte depuis l'en-tête du suivi, d'où on les recopie. |

### Relecture en pleine résolution (`r4`)
- `1440-clair-full` r0c1/r0c2 : en-tête sans lien, « Lancement de l'appel » + « Historique du softphone › » à droite, Suivi vide = titre, ligne réservée, message.
- `390-clair-full` r0c0/r1c0 : champ et liste sur une ligne, aide sous le champ ; tous les bords gauches à 28.
- `390-clair-state-appel-termine__r1c0` : 1 + 2 + 6 + 31 + 5 + 6 + 42 = 93 s = « 1 min 33 » ; « Raccroché par le serveur » ; bords à 28 et 362.
- `1440-clair-state-appel-en-cours__r1c0`, `appel-agent-ia__r0c2`, `appel-historique-plein__r1c1`, `appel-suivi-erreur__r0c2`, `appel-plusieurs-serveur__r0c2`, `appel-confirmer-transfert__r0c0`, `api-200-nouveau__r0c2` et `__r1c1`, `api-injoignable__r0c2` : mesures ci-dessus.
- Sombre forcé (`m4t`) : `appel-en-cours-1440` (1 + 2 + 6 + 31 + 5 + 7 = 52 s = chronomètre), `appel-suivi-erreur-390`.
- `ui:check -- /testers "/testers?vue=api"` : ✓ aucun problème (⚠ 12 px de l'aide du kit, justifiée au tour 2). Premier passage : 6 ✗ (rangée plus haute de l'étape inconnue, nom de source coupé par CSS, en-tête « Temps de réponse » sur 3 lignes au téléphone et décalé sous « 30 112 ms », 3 états perdus par un rechargement de Vite), corrigés puis relancés.

### Fichiers touchés hors de la page
- `resources/js/composables/useSoftphone.ts` : champ `endedBy` (`'local'` au BYE envoyé par `hangup()`, `'remote'` sinon après décroché), remis à `null` à chaque appel. Aucun autre comportement changé.
- `resources/assistant/glossaire.md` : étapes de l'agent IA, « Agent IA sans réponse », fins « Raccroché… », état « Sonne », « nouveau ».

### Demandes au coordinateur
- **C1** (rappel, bloquant pour présenter) : `'Testers'` dans `redesigned` de `config/ui.php` ; puis `ui:shots` sombre à relire.
- **C2** (rappel) : `AppLayout.vue` : une seule entrée « Testeurs » (`/testers`), allumée quelle que soit la vue (`?vue=`), à la place de « Testeur softphone » et « Testeur API ».
- **C9** (rappel) : fond de la barre latérale sur toute la hauteur d'une page longue (s'arrête à 539 px CSS sur `/testers`).
- **C12** (nouveau) : theme.css:161 `.ui-table td.empty { padding: 28px 20px }` ignore `--edge-x` : sous 900 px le message vide est à 20 px du bord quand les cellules sont à 14 (x 34 au lieu de 28 à 390). Proposition : `padding: 28px var(--edge-x)`. En attendant, règle locale dans les deux vues.
- C3 à C11 : inchangés.

## Décisions du propriétaire (01/12)
- Testeur API : on n'exclut rien des statistiques, c'est le but d'un testeur. Sous-titre de « Demande de numéro » réduit à « vraie demande : peut attribuer un numéro du stock » (avertissement « compte un affichage dans les statistiques de la source » retiré). Q5 (marqueur `X-Test`) : sans objet.
