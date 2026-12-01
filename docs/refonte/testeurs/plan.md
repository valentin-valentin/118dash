# Testeurs : plan de la page

Méthode : CLAUDE.md, « Refonte d'une page : méthode OBLIGATOIRE ». Étapes traitées ici : 0 (constat), 1 (comprendre) et 2 (plan).

**État, sans rien cacher (01/12/2026) :**
- **Étape 0** : faite au développement (01/12) : `SoftphoneTester.vue` et `ApiTester.vue` supprimés, remplacés par `Testers.vue`.
- **Revue du plan, tour 1** : faite par trois agents neufs (utilisateur, designer, analyste) ; décisions dans `revues.md`. **voxnode118 n'a pas relu** (consigne : ne pas le contacter) ; ses réponses reportées par le coordinateur sont en fin de plan.
- **Prototype dans l'application** : fait (`revues.md`, « Prototype »). **Revue de la page réelle, tour 1** : faite (designer, designer neuf, utilisateur, analyste), corrections et rejets dans `revues.md`, « Page réelle, tour 1 ». Restent ouverts : thème sombre, menu et hauteur de la barre latérale (demandes au coordinateur).
- Chiffres relevés le 01/12/2026, en lecture seule, sur la base locale et sur la copie `p118`. La copie `p118` n'a pas de table `sources` ni `phonenumbers`. Code de voxnode118 lu dans `/Users/vmb/sites/voxnode118` (lecture seule).

---

## 1. Ce que font vraiment les deux outils (lu dans le code)

### 1.1 Testeur softphone : un faux client sur le vrai parcours
- Le navigateur (softphone du panel, `useSoftphone.callTest`) appelle `sip:test@…` avec des en-têtes `X-Test-Caller`, `X-Test-Called`, `X-Test-Skip-Wait`, `X-Test-Real-Transfer`, `X-Test-AI`, et `X-Panel-Call-Id` (`useSoftphone.ts:300-317`, `:356`).
- Le dialplan `[tester-call]` de voxnode118 lit ces en-têtes. Il met `CALLERID(name)=TEST` puis entre dans `from-providers` comme un vrai appel (`infra/pbx/asterisk/extensions.conf:396-411`).
  - Le parcours est le vrai : vérification de l'appelant auprès de l'app, numéro inconnu refusé **sans décrocher** (`reject-before-answer`, aucun message joué : `:47-50`), message d'introduction, attente forcée, file.
  - La **liste noire n'est pas un refus** : un appelant de la liste noire est prioritaire, servi en premier dans la file (`:43-46`, `QUEUE_PRIO`, `:86`).
  - Exceptions : les horaires sont ignorés (`:32`), donc pas de fermeture ; la file est `test` (seuls les comptes `test<n>` sonnent, **jamais un vrai agent**) ; le transfert est **simulé** sauf avec `X-Test-Real-Transfer` (`:192`) ; la fin d'appel est écrite à part dans `/data/calls-test` (`:285`), gardée 7 jours (`cron/pbx-cleanup:5`).
  - Avec `X-Test-AI`, l'appel va d'abord à l'agent IA (`Dial(…@ai,5)` depuis `from-providers`, `:93`), puis à la file test s'il ne décroche pas en 5 s.
- **Transfert** : c'est **celui qui décroche** (le compte de test dans l'appli agent, ou l'agent IA) qui choisit la marque pendant l'appel (`Agent/PhoneController::transfer_advice`). Le numéro appelé n'a pas de marque : on ne peut pas savoir à l'avance quelle marque sera appelée. En transfert réel, la marque reçoit le numéro appelé en renvoi et peut voir l'appelant d'origine (`REDIRECTING`, `:198-201`).
- **Comptes de test** : agents dont `voxnode_username` suit `^test[0-9]+$` (`Agent::TESTER_REGEX`). Il y en a 2 en base locale et en `p118` (test01 « Testeur 1 », test02 « Testeur 2 », actifs). Ils sont membres de la file `test` avec l'interface d'état `PJSIP/testNN` (`bin/pbx-apply-agents:44-45`) : Asterisk les fait sonner dès que leur téléphone est **enregistré** sur notre serveur, qu'ils ne sont pas en appel et pas en pause de file. Le ping de l'appli (45 s) n'y joue aucun rôle.
- **Numéro test** : `Call::TEST_CALLED = +33000000000`, sans marque ni source.
- **Suivi** : 118dash lit `GET /calls` de l'API du serveur SIP (`infra/pbx/api/index.php:858-879`). Chaque canal donne `channel`, `uniqueid`, `linkedid`, `caller`, `caller_name`, `context`, `exten`, `state`, `app`, `duration`. 118dash garde les canaux des `linkedid` qui ont un canal `caller_name = TEST`. L'ancienne page devinait **son** appel par l'heure (F9). La nouvelle règle est au § 7, S3.
- **Raccrocher côté serveur** : `POST /calls/{uniqueid}/hangup` pour chaque canal du `linkedid`, refusé si l'appel n'est pas du testeur (`SoftphoneTesterController::hangup`). Journalisé avec l'e-mail de l'utilisateur. Le contrôleur ne vérifie pas que l'appel appartient à l'utilisateur.
- **Historique du softphone (`/panel-calls`)** : les appels de test **n'y figurent pas**. `exten => test` va directement dans `[tester-call]` sans passer par `Gosub(panel-record)` (`extensions.conf:378`), contrairement aux appels sortants du widget (`:369-379`). `GET /panel-calls` écarte en plus toute fiche sans `started_at` (`api/index.php:1067`). Ajout demandé : Q4.
- **Appels de test en base** : `Agent/PhoneController::accept_call` (voxnode118, l. 170-172) met `is_test = true` quand un compte de test décroche. Le glossaire est donc juste. Relevé : **0 ligne `is_test = 1`** en base locale et en `p118`, ce qui s'explique : test01 et test02 n'ont jamais pingé ni décroché dans ces copies (`last_ping_at` nul). La page n'affiche aucun chiffre tiré de `calls`.

### 1.2 Testeur API : une vraie demande de numéro
- 118dash fait un proxy (`ApiTesterController::proxy`) : `POST {api_url}/api/phonenumber`, avec l'en-tête `X-Api-Key` de la source choisie et un corps `{fingerprint?, ip?}`.
- Côté voxnode118 (`Api/AssignmentController::assign` → `PhoneNumberAssignmentService::assign`), **ce n'est pas un essai à blanc** :
  - **source sans fingerprint** (les 11 sources actuelles) : `assignWithoutFingerprint` renvoie d'abord le numéro **déjà attribué** à la source (`findCurrentlyAssignedNumber`). Il ne prend un numéro dans le stock que s'il n'y en a pas. `ensureRoutedToActive` (l. 473-478) ne relance le routage que si `current_endpoint` diffère de `activeEndpoint()` : le cas courant est donc « même numéro, **aucun** routage relancé » (corrigé au tour 1 de la page réelle, A3 : le plan disait « routage relancé ») ;
  - **source à fingerprint** : `recordVisitorAssignment` enregistre le fingerprint et l'IP envoyés (`fingerprint_test_1`, `1.1.1.1`…) comme de **vrais visiteurs** ;
  - dans tous les cas, un **affichage** est écrit dans `number_displays` (`NumberDisplays::record`), **même pour une réponse 503**. Sa `remote_ip` est celle du serveur 118dash, sans Origin ni Referer : il compte dans les Affichages du Dashboard et dans le classement « d'où viennent les demandes » (`OverviewController:287`).
  - Aucune exclusion des essais du panel : voulu (décision du propriétaire du 01/12).
- **Numéro déjà en cours ou nouveau** : 118dash lit lui-même `phonenumbers.assigned_at` du numéro renvoyé (base commune, architecture.md « 118dash lit directement la base »). `assigned_at` à partir de la seconde où la demande part = « attribué par cette demande » (même règle que `number_displays.new_number`, `NumberDisplays.php:75`, mais sur l'horloge de 118dash ; `number_displays` est écrit après la réponse, `app()->terminating`, donc on ne peut pas le relire tout de suite) ; sinon « déjà attribué depuis 14:02 », ou « depuis 29 nov. 14:02 » si ce n'est pas le jour même.
- **Réponses possibles** (lues dans le code) :

| HTTP | `error` | Sens | Observé |
|---|---|---|---|
| 200 | — | `success: true`, `phonenumber`, `display_expires_at`, `real_expires_at` | code |
| 401 | `invalid_api_key` | clé inconnue | code |
| 401 | `missing_credentials`, `invalid_hash`, `invalid_source` | authentification par `source` + `hash` (pas utilisée par le testeur) | code |
| 422 | `fingerprint_or_ip_required` | source à fingerprint sans fingerprint ni IP | code |
| 503 | `no_number_available` | aucun numéro libre pour cette source | code |
| 302 (aujourd'hui) | — | **validation** (`ip` invalide, `fingerprint` de plus de 255 caractères) : le proxy n'envoie pas `Accept: application/json` et voxnode118 ne force pas le JSON, donc Laravel **redirige** au lieu de répondre 422 ; le client HTTP suit la redirection et la page peut voir « 200, data null » | code ; non observé |
| autre / non JSON | — | 502 HTML de nginx, page d'erreur : `data` vaut null aujourd'hui | — |
| 0 | — | adresse injoignable ; aujourd'hui toute exception est classée ainsi, même une adresse mal formée | code |

  Le proxy est corrigé au développement (§ 8, « Serveur de la page ») : `acceptJson()`, `withoutRedirecting()`, `timeout(10)`, corps brut renvoyé si la réponse n'est pas du JSON, message distinct pour « injoignable » (`ConnectionException`) et pour les autres erreurs.
- **Succès** = HTTP 2xx **et** `data.success === true`. Tout le reste est un échec, montré avec son code et son corps réels.
- Sources : 11 en base locale, **aucune** avec `fingerprint = 1`. Le cas « fingerprint obligatoire » existe dans le code mais pas dans les données : il est simulé dans les états (§ 9).
- Longueur des clés API (base locale) : 32, 6, 5, 32, 32, 32, 32, 4, 9, 11, 11.
- Échéances : `display_expires_at` et `real_expires_at` sont des casts `datetime`, application en UTC : sérialisés en ISO 8601 UTC (« …Z »). Affichés en heure de Paris.
- Effet temporaire : un numéro pris dans le stock reste à la source jusqu'à `real_expires_at` (`real_duration_minutes`, 40 min par défaut, `config/voxnode.php`, `assignment`).

### 1.3 La règle du projet sur les numéros
- **Toujours** tester un appel réel avec le **08 91 24 49 93**. Il est actif en base locale (source 2, company 20) : 390 appels en `p118`.
- **Jamais** le **08 91 24 23 31**. Pourtant, en base locale, il est actif (company 6) et il a une ligne supprimée. En `p118`, 296 appels.
- **Où ce numéro peut arriver aujourd'hui sans garde-fou :**
  - la liste « Nos numéros » du testeur. Ce sont les 10 numéros routés le plus récemment (`SoftphoneTesterController` de voxnode118, `orderByDesc('last_routed_at')`). 08 91 24 23 31 y entre dès qu'il est routé ;
  - le champ libre « Numéro appelé » ;
  - **le texte indicatif du softphone de la barre du haut : `placeholder="0891 24 23 31"`** (`components/Softphone.vue:107`). Hors périmètre : demande au coordinateur D1.

## 2. Qui, quand, pour quelle décision

- **Qui** :
  - le propriétaire, surtout : c'est lui qui change le serveur SIP, le régulateur et les sources ;
  - les sessions Claude de 118dash et de voxnode118, qui testent après une modification ;
  - en fait, **tout compte du panel** : 3 comptes utilisateurs en base locale, sans rôle ni gate (`routes/web.php`, groupe `auth`). Tous peuvent lancer un transfert réel facturé, raccrocher côté serveur ou demander un numéro. Les agents n'ont pas accès au panel.
- **Quand** : par à-coups, jamais en continu.
  1. **Après un changement de téléphonie** (dialplan, attente forcée, file, agent IA, transfert, liste noire) : rejouer le parcours d'un client et vérifier chaque étape.
  2. **Après le signalement d'un problème** : un client « tombe sur un message », un transfert ne passe pas, un appelant de la liste noire n'est pas prioritaire.
  3. **Quand un partenaire dit « l'API ne me donne pas de numéro »**, ou à la mise en service d'une source : faire la même demande que lui, voir le code et le message, et lui envoyer la requête exacte.
  4. **Avant de dire « c'est bon »** à un partenaire ou à soi-même : comparer avec l'essai d'avant.
- **Décisions** :
  - le parcours ou l'API marche-t-il, oui ou non ? Sinon, à quelle étape ça casse ?
  - faut-il raccrocher un appel bloqué ?
  - que répondre au partenaire ?
  La page n'a pas de chiffre à piloter. Elle doit rendre l'essai **rapide, sûr** (aucun vrai agent, aucun appel facturé par erreur, jamais le numéro interdit) et **lisible**.

## 3. Questions, dans l'ordre

**Appel de test**
1. **Puis-je tester maintenant ?**
   - Un compte de test peut-il sonner ? Sinon, l'appel restera en file sans sonner.
   - Le softphone du panel est-il disponible (configuré, micro autorisé, pas déjà en appel) ?
2. **Lancer le cas voulu, sans risque.** Choisir :
   - l'appelant : nouveau, masqué, de la liste noire, client récent ;
   - le numéro appelé : numéro test, 118, un de nos numéros, le 08 91 24 49 93 ;
   - les options : sauter l'attente, transfert réel facturé, agent IA.
3. **Où en est l'appel ?** Étape en cours, depuis combien de temps, enchaînement des étapes. S'il est bloqué, je dois pouvoir le raccrocher côté serveur, sans risquer l'appel d'un autre.
4. **Comment s'est-il fini ?** Raison ou code SIP, parcours complet avec durées, durée totale.
5. **Est-ce pareil qu'avant ?** Comparer avec les essais précédents, et rejouer un essai.

**API des sources**
6. **Que reçoit la source X quand elle demande un numéro ?** Code, sens, numéro (déjà en cours ou nouveau) et ses échéances, temps de réponse.
7. **Quelle requête exacte a été envoyée ?** Pour la refaire ou l'envoyer au partenaire.
8. **Est-ce pareil qu'avant ?** Demandes précédentes, et rejouer une demande.

## 4. Inventaire complet des deux anciennes pages (rien ne se perd)

### 4.1 Testeur softphone (`SoftphoneTester.vue`, 436 lignes ; `SoftphoneTesterController`)
| Donnée ou action | Source | Définition | Ancien affichage | Nouvelle place |
|---|---|---|---|---|
| Message d'erreur de chargement | `GET /data/softphone-tester` → voxnode118 `GET /softphone-tester` | 503 si l'API n'est pas configurée, 502 si injoignable ou si elle renvoie une erreur | bandeau rouge en tête | message dans le bloc S1, « Impossible de … Erreur : … » (conventions § 1) |
| Comptes de test : Compte | `testers[].username` | `voxnode_username` (test01…) | colonne « Compte » | colonne Compte (S1) |
| Nom | `testers[].name` | `agents.name` | colonne « Nom », « - » si vide | colonne Nom, « — » si vide |
| État | `testers[].enabled` (voxnode118) et `GET /agents` du serveur SIP (`registered`, `contact_status`, `in_call`, `paused`), lu par `SoftphoneTesterController::data` | vue d'Asterisk (réponse Q9) : `registered` = téléphone enregistré ; `contact_status = Unreachable` = enregistré mais plus joint ; `in_call` ; `paused` = en pause **dans la file** (pause automatique ou disjoncteur). Les anciens champs `online`, `registered`, `onBreak` de voxnode118 (ping, `break_active_at`) ne servent plus | pastille colorée : Désactivé, Hors ligne, En appel, En pause, Disponible, Téléphone non connecté | colonne État, mots et classes `t-*` de Live, formule au § 5 |
| PIN | `testers[].pin` | code de connexion à l'appli agent | bouton « PIN + icône copier » | colonne PIN, `CopyButton` |
| Lien appli agent | constante `https://agent.118.ae/` | — | bouton sur **chaque** ligne | un seul lien dans les outils du bloc : « Appli agent › » |
| Relecture des comptes | minuteur de 10 s, page visible | — | invisible | gardée, plus une relecture au clic sur Appeler ; un échec de relecture garde les données et le dit (§ 9) |
| Appelant | champ libre ; défaut : mobile au hasard `+336…` | numéro présenté au serveur ; vide = masqué | champ + 4 raccourcis | S2, rangée Appelant |
| Raccourci Nouveau numéro | `randomMobile()` | mobile au hasard | bouton | liste « Remplir avec… » |
| Raccourci Masqué | caller vide | — | bouton | liste « Remplir avec… » |
| Raccourci Liste noire | `presets.blacklisted` (les **10 derniers** inscrits) | numéro + note | liste déroulante | liste « Remplir avec… », groupe « Liste noire · 10 derniers inscrits » |
| Raccourci Client récent | `presets.recentCallers` (10 appelants distincts des **48 dernières heures**, hors tests, avec marque) | numéro · marque · date | liste déroulante | liste « Remplir avec… », groupe « Clients des 48 dernières heures » : numéro · marque · « 14:05 » ou « 29 nov. 14:05 » |
| Numéro appelé | champ ; défaut `testCalled` (+33000000000) | numéro sur lequel « arrive » le client | champ + liste « Nos numéros » | S2, rangée Numéro appelé |
| Liste Nos numéros | `presets.numbers` : numéro test, 118 500, 118 808, puis 10 numéros routés récemment, tous libellés « Un de nos numéros » | — | liste déroulante | liste « Remplir avec… » ; **le 08 91 24 49 93 ajouté**, **le 08 91 24 23 31 retiré** ; chaque numéro routé avec sa source (ou sa company si aucune source), lue en base par 118dash |
| Option Sauter l'attente forcée | `X-Test-Skip-Wait` | — | case | `Toggle` |
| Option Transfert réel | `X-Test-Real-Transfer` | la marque choisie pendant l'appel est vraiment appelée, facturé | case + « (appelle vraiment la marque, facturé) » | `Toggle`, jamais mémorisé, remis à non après chaque appel, **confirmation** au lancement (§ 7) |
| Option Agent IA | `X-Test-AI` | directement à l'agent IA, hors quota ; sans décroché en 5 s, file test ; conseil : sauter l'attente forcée | case + paragraphe de 3 phrases | `Toggle` ; le paragraphe entier (conseil compris) va dans l'infobulle |
| Appeler / Raccrocher | `callTest` / `hangup` | — | bouton | « Appeler » au pied de S2 ; « Raccrocher » au pied de S3 |
| Garde « numéro appelé obligatoire » | bouton désactivé sans numéro appelé (`SoftphoneTester.vue:355`) | — | bouton désactivé | gardée, raison dans l'infobulle d'Appeler |
| Couper le micro / Couper le son | `setMuted`, `setVolume` | partagés avec le widget | 2 boutons | pied de S3, avec l'appel |
| Erreur du softphone | `softphone.error` | — | texte rouge | pied de S2 si l'appel n'a pas pu partir ; rangée Fin de S3 sinon |
| Raccrocher côté serveur | `POST …/calls/{linkedid}/hangup` | tous les canaux de l'appel | bouton à droite | « Forcer la fin sur le serveur », pied de S3, seulement quand il sert (§ 7) |
| Erreur de raccrochage serveur | réponse 404/422/502 | — | texte rouge | `Notice` |
| Suivi : appelant → appelé · options | appel en cours | — | sous-titre | sous-titre de S3 |
| Chronomètre | `now - softphone.startedAt` | durée depuis le lancement | à droite | outils de S3 |
| Statut avant la première étape | `softphone.status` | Connexion, Appel envoyé, Audio du serveur, Sonnerie, Décroché par le serveur | ligne | première rangée du tableau S3 tant qu'aucune étape n'est vue ; « Audio du serveur » devient « Message du serveur avant décroché » |
| Étapes | déduites des canaux (`stageOf`) | — | rangées Heure · Étape · Durée | tableau S3, table des étapes au § 5 |
| Fin | `softphone.endReason` ou « Refusé sans décrocher : SIP code raison » | — | ligne, rouge si refus | rangée « Fin » de S3, table des fins au § 5 |
| Erreur du suivi | `/data/softphone-tester/calls` 502 | serveur SIP injoignable | ligne rouge | message dans S3 |
| Canaux Asterisk | canaux du linkedid : channel, context, app, state, duration | — | `<details>` replié, tableau brut | lien « Canaux du serveur (N) › » qui ouvre une fenêtre (`DetailDialog`) |
| Derniers appels de test | `localStorage['softphone-tester-history']`, 30 au plus | — | tableau Heure, Appelant, Appelé (+options), Parcours, Fin, Durée ; « Effacer » | bloc S4, mêmes colonnes ; ligne = remettre l'essai dans le formulaire ; « Effacer » + `UndoBar` |

### 4.2 Testeur API (`ApiTester.vue`, 545 lignes ; `ApiTesterController`)
| Donnée ou action | Source | Définition | Ancien affichage | Nouvelle place |
|---|---|---|---|---|
| URL de l'API | `localStorage['api_tester_url']`, défaut `http://api.118.ae` | base de l'API publique | carte « Configuration » | rangée « Adresse de l'API » de A1, en dernier (Q6) |
| Endpoint | constante `/api/phonenumber` | — | texte sous le champ | dans « Requête envoyée » (A2) |
| Sources | `GET /data/api-tester/sources` : id, nom, clé, `fingerprint` | toutes les sources, par nom | `<select>`, « (fingerprint requis) » | `SelectField` Source ; « · fingerprint obligatoire » dans le libellé de l'option |
| Présélection par l'adresse | `?source_id=` (envoyé par la fiche Source, `SourceController:233`) | — | **ignoré** | lu ; sa présence impose la vue API (§ 8) |
| Clé API | `sources[].api_key` | — | en clair + bouton copier, et répétée deux fois dans la réponse | une seule fois, masquée (règle au § 7, A1), avec `CopyButton` qui copie la clé entière |
| Pastille Fingerprint requis | `fingerprint_required` | — | badge jaune | aide de la rangée Fingerprint |
| Bascule « Utiliser fingerprint/IP » | état local | affichait seulement les deux champs | interrupteur | **retirée** : les deux champs sont toujours visibles et facultatifs. Rien ne se perd, la bascule n'envoyait rien. |
| Fingerprint + raccourcis | libre ; Random (32 caractères), fingerprint_test_1, _2, _3 | — | champ + 4 boutons | liste « Remplir avec… » : Au hasard, fingerprint_test_1, _2, _3 |
| IP + raccourcis | libre ; Random, 1.1.1.1, 2.2.2.2, 3.3.3.3 | — | champ + 4 boutons | liste « Remplir avec… » : Au hasard, 1.1.1.1, 2.2.2.2, 3.3.3.3 |
| Envoyer | `POST /data/api-tester/proxy` | — | « Envoyer la requête » pleine largeur | `Btn primary busy` « Demander un numéro » |
| Garde d'envoi | source choisie ; si fingerprint obligatoire, fingerprint ou IP | — | bouton désactivé | gardée, plus IP valide et fingerprint ≤ 255 caractères ; raison dans l'infobulle du bouton |
| Statut HTTP + texte | proxy `status`, `statusText` | — | badge | fait « Code » (§ 7, A2) |
| Durée | proxy `duration` (ms, mesurée par 118dash, réseau compris) | — | « 312ms » | fait « Temps de réponse » : « 312 ms » |
| Succès / Erreur + icône | `data.success` | — | icône + mot coloré | dans « Code » (mot ; rouge seulement si échec) |
| Requête envoyée | URL, X-Api-Key, corps | — | encart gris | fait « Requête envoyée » ; « Copier la commande curl » |
| Debug (Backend Proxy) | `debug.url`, `debug.api_key_sent`, `debug.source_name` | doublon de la requête | encart orange | fusionné dans « Requête envoyée » : l'URL est `debug.url` (vraie URL appelée) ; `api_key_sent` n'est plus renvoyé |
| Réponse JSON | `data` | corps brut | bloc noir + copier | « Réponse brute », bloc `mono` + `CopyButton` ; corps texte si la réponse n'est pas du JSON |
| Champs de la réponse | `phonenumber`, `display_expires_at`, `real_expires_at` | numéro, fin de l'affichage, fin de la réservation | dans le JSON seulement | faits « Numéro », « Affiché jusqu'à », « Réservé jusqu'à » (heure de Paris) |
| Horodatage | `timestamp` | — | date complète | sous-titre de A2 |
| Historique | `localStorage['api_tester_history']`, 10 au plus, **avec la clé API** | — | cartes cliquables ; corbeille | bloc A3 : tableau ; clic = remettre la demande dans le formulaire ; 30 au plus ; nouvelle clé de stockage ; l'ancienne est supprimée |
| Documentation | carte statique, 4 codes | — | carte | sens des codes dans « Code » et dans son infobulle ; lien « Documentation de la source › » (`/api-documentation/{api_key}`, page publique existante) |

### 4.3 Ce qui manque pour répondre aux questions
- Q1 : « aucun compte de test ne peut sonner » n'est dit nulle part. **Ajout** : le sous-titre de S1 compte les comptes libres, et un message près du bouton Appeler prévient, sans bloquer (§ 7).
- Q1 : la page ne dit pas si le softphone du panel est disponible. **Ajout** : non configuré, micro refusé, déjà en appel : dit dans S2, Appeler désactivé avec la raison.
- Q3 : le suivi devine l'appel par l'heure (F9). **Ajout dans la page** : rattachement par appelant + appelé, en excluant les appels déjà présents au lancement (§ 7, S3). **Ajout demandé à voxnode118** (Q2) : exposer l'identifiant `X-Panel-Call-Id` dans `GET /calls`.
- Q3 : l'appel en cours est perdu si l'on change de page. **Ajout** : l'essai en cours vit hors de la page (§ 7, S3).
- Q5 : historique limité à un navigateur, sans vraie cause de fin. **Ajout demandé** (Q4) : faire entrer les appels de test dans `/panel-calls`. D'ici là, le `localStorage` reste la source et le sous-titre le dit.
- Q5 et Q8 : rejouer un essai. **Ajout** : clic sur une ligne de S4 ou A3.
- Q7 : la requête n'est pas copiable telle quelle. **Ajout** : « Copier la commande curl ».
- Garde-fou des numéros : absent (§ 1.3). **Ajout** (§ 7).

## 5. Définition de chaque chiffre, état et mot affiché

| Chiffre | Définition | Source | Plausibilité vérifiée |
|---|---|---|---|
| Comptes libres (sous-titre S1) | comptes à l'état « Libre » (formule ci-dessous), **au dernier relevé** (10 s au plus, et relu au clic sur Appeler) ; M = comptes de test **actifs** (`enabled`) | voxnode118 `GET /softphone-tester` | 2 comptes actifs en base locale et en `p118` ; tous deux sans téléphone enregistré en local |
| Durée d'une étape | de la **réponse du relevé** où l'étape apparaît à celle où une autre la remplace. Un relevé part 1,5 s après la réponse du précédent, qui passe par 118dash puis l'API SIP : l'intervalle vaut **au moins 1,5 s plus le temps de réponse**. Une étape plus courte qu'un intervalle peut **ne pas apparaître**. Dit dans l'infobulle de l'en-tête Durée | page (horloge du navigateur) | à recouper par voxnode118 sur un appel réel (Q1) |
| Durée de la rangée « statut du navigateur » | du clic sur Appeler à la première étape vue sur le serveur | page | — |
| Durée totale | du clic sur Appeler au raccroché vu par le navigateur | page | — |
| Heures et durées du suivi | tous les instants arrondis à la seconde **avant** calcul : durée d'une étape = heure affichée de la suivante − heure affichée de l'étape ; total = heure de fin − heure du lancement = somme des étapes (tour 1 de la page réelle, D6/N6/O4) | page | recoupé sur la capture `appel-termine` du tour 2 |
| Ouvert depuis (appel encore sur le serveur) | durée du plus vieux canal de l'appel, envoyée par Asterisk (`duration`) : aucune comparaison d'horloge | API du serveur SIP | — |
| Heure de début d'un appel | celle du clic sur Appeler pour l'appel suivi (tableau, fenêtre des canaux, message, confirmation) ; celle du `linkedid` (horloge d'Asterisk) pour un appel qu'aucun essai de ce navigateur ne suit ; avec la date s'il n'est pas du jour (O1, O3) | page / serveur SIP | — |
| Durée d'un canal | `duration` du canal, tel que l'envoie le serveur SIP | API du serveur SIP | — |
| Temps de réponse API | mesuré par 118dash autour de l'appel HTTP (réseau 118dash → API compris), en ms | `ApiTesterController::proxy` | ce n'est pas le temps de calcul de voxnode118 ; l'infobulle le dit |
| Affiché jusqu'à / Réservé jusqu'à | `display_expires_at`, `real_expires_at` de la réponse, UTC dans le JSON, affichés en heure de Paris | voxnode118 | casts `datetime`, application en UTC |
| Numéro déjà en cours / nouveau | `phonenumbers.assigned_at` du numéro renvoyé, comparé à l'heure de début de la demande | base commune, lue par 118dash | colonne présente (base locale) |

**État d'un compte de test**, testé dans cet ordre (classes `t-*` de Live, `Live.vue:1218-1224`) :

| Ordre | Condition | Mot | Classe |
|---|---|---|---|
| 1 | `!enabled` (voxnode118) | Désactivé | `t-off` (`--tx-4`) |
| 2 | serveur SIP indisponible (`sipError`) | « — » (et note sous la carte) | `--tx-4` |
| 3 | `in_call` | En appel | `t-call` |
| 4 | `paused` (pause dans la file) | Pause | `t-break` |
| 5 | `registered` | Libre | `t-free` (`--pos`) |
| 6 | `contact_status = Unreachable` | Non joignable | `t-bad` (`--neg`) |
| 7 | sinon | Hors ligne | `t-off` |

Source : `GET /agents` du serveur SIP (`infra/pbx/api/index.php`), réponse Q9 de voxnode118 : c'est la vue d'Asterisk, celle qui décide si le compte sonne. L'ordre Libre avant Non joignable est juste : l'API renvoie `registered = false` quand le contact est `Unreachable` (`index.php:734-737`, vérifié par l'analyste au tour 1 de la page réelle). Mêmes mots et mêmes couleurs que Live ; « Libre » veut dire ici « peut sonner dans la file test ». « Pause » est le libellé de repli de Live (`Live.vue:514`) : l'API ne donne pas le type de pause.

**Étapes du suivi** (canaux d'un même `linkedid`, testées dans cet ordre) :

| Condition | Étape affichée |
|---|---|
| contexte `internal-service` | Transfert au Backup (mot du glossaire, l. 12, et du résultat « transféré au Backup » d'Appels) |
| contexte `transfer-announce` | Message avant transfert |
| contexte `transfer`, application `Dial` | Transfert vers {numéro de la marque, `formatPhone`} |
| contexte `transfer`, autre application | Transfert simulé vers {numéro} |
| canal `PJSIP/testNN-…` à l'état `Up` | En ligne avec testNN |
| canal `PJSIP/testNN-…` à l'état `Ringing` | Sonne chez testNN |
| canal client hors `Up` dans `tester-call`, `normalize-number` ou `from-providers` | Vérification de l'appelant (réponse Q1) |
| client `from-providers`, application `Dial` | Agent IA |
| client `from-providers`, `Queue` | File d'attente |
| client `from-providers`, `MusicOnHold` | Attente forcée |
| client `from-providers`, `Playback` | Message d'accueil |
| tout autre cas | Étape inconnue : {contexte} · {application} (jamais rangée sous un nom connu) |

Les contextes de transfert passent avant la jambe de l'agent (tour 1 de la page réelle, O8) : un transfert est une redirection du canal client et l'agent est déjà libéré (`extensions.conf`, commentaire de `[transfer-announce]`), mais si sa jambe traîne encore un relevé, c'est le transfert qui dit où en est l'appel. À confirmer : Q12. Aucune étape « fermeture » ni « refus liste noire » : la fermeture est ignorée pour les tests, et la liste noire est une priorité (§ 1.1). Le numéro inconnu est refusé **avant** décroché : il sort par la fin « Refusé sans décrocher ».

**Fin de l'appel** :

| Cas (navigateur) | Mot affiché | Rouge |
|---|---|---|
| refus SIP 404, sans décroché | Numéro appelé inconnu · refusé sans décrocher · SIP 404 Not Found (réponse Q1 : numéro inconnu = 404) | oui |
| refus SIP 403, sans décroché | Numéro appelé absent · refusé sans décrocher · SIP 403 (réponse Q1 : sans X-Test-Called) | oui |
| autre refus SIP, sans décroché | Refusé sans décrocher · SIP {code} {raison} | oui |
| refus SIP après un message avant décroché | Refusé après un message du serveur · SIP {code} {raison} | oui (n'arrive pas avec le dialplan actuel, réponse Q1) |
| raccroché par nous avant décroché | Annulé | non |
| décroché puis terminé | Appel terminé | non |
| erreur du softphone (micro, connexion) | {message de l'erreur} | oui |
| appel encore ouvert sur le serveur, fini côté navigateur | la fin vue par le navigateur, et un message rouge (`Notice`) au-dessus du suivi : « Cet appel est encore ouvert sur le serveur : {appelant} → {appelé}, commencé à …, ouvert depuis … · {étape}. » avec « Forcer la fin sur le serveur » | oui (le message) |

Quand Q4 sera fait, la fin reçoit en plus la cause du serveur (`hangup_cause`, `hangup_source`).

Aucun chiffre n'est tiré de `calls`. La page ne fait aucune comparaison J-7 / S-1 : ce n'est pas une page de statistiques. La seule comparaison utile est « cet essai contre le précédent », que donnent les historiques S4 et A3.

## 6. Frictions relevées (ancien code)

- **F1** Deux pages, deux styles anciens (shadcn). Titres en anglais. Fil d'Ariane « Dashboard › … ». Aucun thème sombre.
- **F2** Numéro interdit possible (§ 1.3), et proposé comme exemple dans le widget.
- **F3** Aucune alerte « aucun compte de test ne peut sonner ».
- **F4** Pastilles d'état en 4 couleurs. Mots différents de Live.
- **F5** Paragraphes d'aide.
- **F6** Transfert réel facturé lancé sans confirmation.
- **F7** Testeur API : clé en clair **trois fois**, et stockée dans le `localStorage`. `console.log` des sources avec leurs clés. Aucun message si les sources ne se chargent pas.
- **F8** Testeur API : `localStorage` lu sans `try/catch`. Un historique abîmé fait planter la page.
- **F9** Suivi : l'appel est deviné par son heure (filtre `linkedid*1000 >= startedAt - 3000`, qui compare en plus l'horloge du navigateur à celle d'Asterisk). Deux essais en même temps peuvent s'échanger leur suivi, et « Raccrocher côté serveur » viserait l'appel de l'autre.
- **F10** Serveur du proxy : `api_url` libre ; clé API et corps de la réponse journalisés en `info` (`ApiTesterController:68-74`) ; `debug.api_key_sent` renvoyé ; pas d'`Accept: application/json`, redirections suivies, pas de timeout court (§ 1.2).
- **F11** Testeur API : chaque essai relance le routage, peut prendre un numéro du stock, enregistre de faux visiteurs (sources à fingerprint) et compte un affichage au Dashboard (§ 1.2), sans que la page le dise.
- **F12** `?source_id=` ignoré alors que la fiche Source l'envoie.
- **F13** Documentation incomplète.
- **F14** Historique API limité à 10, celui du softphone à 30, sans raison.
- **F15** L'essai en cours est perdu si l'on quitte la page (l'état vit dans le composant).
- **F16** Le transfert réel n'est journalisé nulle part dans 118dash.

## 7. Plan de la page, bloc par bloc

**Une seule entrée de menu** (Téléphonie › Testeurs), deux **vues**. Raison : un même public, un même geste (faire un essai, lire le résultat, comparer), et deux outils trop différents pour un seul formulaire. Modèle de Numéros : rangée de vues `ui-seg role="tablist"` sous l'en-tête, vue dans l'adresse (`?vue=`) (`Phonenumbers.vue:313-318`, `.views`).

**En-tête** (`.ui-head`, conventions § 1) :
- `h1.ui-h1` « Testeurs » ; `<Head title="Testeurs">` ;
- pas de choix de période : rien n'est daté ici ;
- `.ui-head-aside` : vue Appel, lien `.ui-more` « Historique du softphone › » (`/softphone/history`, aujourd'hui accessible uniquement par le widget) ; vue API, rien.

**Vues** : `ui-seg` « Appel de test » | « API des sources ». Vue par défaut : Appel de test, sauf si l'adresse porte `source_id` (vue API imposée). Pendant un appel de test, l'onglet « Appel de test » porte « en cours » en `.n` (`--tx-3`, même style que les compteurs des vues de Numéros, `Phonenumbers.vue:349`), pour qu'on le voie depuis la vue API.

**Disposition (console)** : la page sert un flux lancer → suivre → conclure ; ce qu'on regarde pendant l'appel doit être à côté de ce qu'on vient de remplir.
- Vue Appel, fenêtre de 1200 px et plus : grille `minmax(0, 624px) minmax(0, 1fr)`, écart 24 px. Colonne gauche : S2 puis S1. Colonne droite : S3, qui couvre la hauteur des deux. Dessous, pleine largeur : S4.
- Vue API, 1200 px et plus : même grille. Gauche : A1. Droite : A2. Dessous, pleine largeur : A3.
- Sous 1200 px : une colonne, dans l'ordre S2, S3, S1, S4 et A1, A2, A3. Largeur de formulaire bornée à 624 px dans tous les cas.
- 624 px = largeur du formulaire de Marques demandées (`BrandRequests.vue:1545`, `.rq-f`). Libellés à 140 px (`FormRow`, défaut du kit). Le seuil de 1200 px est à juger au prototype (à 1280, la colonne droite fait environ 400 px : assez pour Heure · Étape · Durée).

**Un seul motif de saisie** dans toute la page : le champ (`TextField mono`), puis à sa droite une liste `SelectField` « Remplir avec… » qui écrit dans le champ et revient à son libellé. Aucun contrôle n'est désactivé par la frappe. Le champ porte la valeur ; rien d'autre n'a d'état. Largeurs des champs selon le contenu : numéro 200 px, IP 200 px, fingerprint et adresse de l'API sur toute la largeur du champ.

### Vue « Appel de test »

**S2. Appel de test.** Il répond à la question 2. C'est un formulaire, sans tableau.
- Titre « Appel de test ». Sous-titre selon les options, toujours vrai :
  - par défaut : « seuls les comptes de test sonnent, jamais un vrai agent » ;
  - avec Agent IA : « l'agent IA décroche, sinon les comptes de test » ;
  - avec Transfert réel : on ajoute « · transfert réel facturé ».
- Carte `ui-card`, rangées `FormRow` :
  1. **Appelant** : champ (vide = masqué, placeholder « masqué ») + « Remplir avec… » en groupes : « Nouveau numéro » (mobile au hasard), « Masqué » (vide le champ), puis « Liste noire · 10 derniers inscrits » (numéro · note), puis « Clients des 48 dernières heures » (numéro · marque · heure).
  2. **Numéro appelé** : champ + « Remplir avec… », dans l'ordre :
     - Numéro test (aucune marque, aucune source) ;
     - 08 91 24 49 93 · numéro de test habituel ;
     - 118 500 ; 118 808 ;
     - les 10 derniers numéros routés, chacun « 08 91 … · {source} », ou « · sans source · {company} ».
  3. **Options** : trois `Toggle` empilés :
     - « Sauter l'attente forcée » ;
     - « Transfert réel vers la marque · facturé » (infobulle : « La marque choisie pendant l'appel, par le compte de test ou l'agent IA, est vraiment appelée. Facturé. ») ;
     - « Vers l'agent IA » (infobulle : « L'appel va directement à l'agent IA, hors quota. S'il ne décroche pas en 5 s, il sonne sur les comptes de test. Conseillé : sauter l'attente forcée. »).
     Aucune option n'est mémorisée dans le navigateur. « Transfert réel » revient à non après chaque appel.
- **Pied de carte** : `Btn primary` « Appeler » seul (`busy`, « Appel en cours… » pendant l'appel). Entrée dans un champ lance l'appel, en passant par la confirmation si Transfert réel est coché. Appeler est désactivé, avec la raison en infobulle, si : numéro appelé vide ; numéro interdit ; softphone non configuré ; un appel du softphone est déjà en cours. À droite du bouton, en `--tx-3`, une ligne courte quand c'est utile :
  - aucun compte libre : « Aucun compte de test libre : l'appel restera en file d'attente. » (fait, pas seuil ; on ne bloque pas : tester l'attente en file est un cas voulu) ;
  - un appel du softphone (hors test) en cours : « Un appel du softphone est en cours. »
  - Si l'appel n'a pas pu partir (micro refusé, connexion), l'erreur du softphone s'affiche à cette place, en `--neg`.
- **Garde-fou des numéros** (règle CLAUDE.md) :
  - normalisation : on garde les chiffres et on compare les **9 derniers** à `891242331`. Couvre `0891…`, `+33891…`, `0033891…`, `33891…`, `891…`, `+33 (0)8 91…`, espaces ;
  - dans Appelant ou Numéro appelé : erreur sous le champ (`FormRow`, `--neg`) « Numéro interdit pour les tests : utiliser le 08 91 24 49 93 », Appeler désactivé ;
  - ce numéro est retiré de « Remplir avec… » côté page, même si voxnode118 le renvoie ;
  - la vraie garde reste à mettre dans `useSoftphone` (D2) ; la page affiche l'erreur.
- **Confirmation** (`ConfirmDialog`, sans `danger`), seulement si « Transfert réel » est coché : titre « Transfert réel ». Texte :
  - « La marque que choisira le compte de test ou l'agent IA sera vraiment appelée. Ce transfert est facturé. »
  - « La marque verra l'appelant {numéro} » (ou « un appelant masqué »). Si l'appelant vient de « Clients des 48 dernières heures » : « La marque verra le numéro d'un vrai client : {numéro}. »
  - Action : « Appeler ». Raison : architecture.md, « confirmation pour tout ce qui est irréversible » ; un appel facturé l'est. On ne nomme pas la marque : elle est choisie pendant l'appel (§ 1.1).
- **Sans softphone** (`page.props.softphone.enabled` faux) : la carte garde les champs ; le pied dit « Le softphone du panel n'est pas configuré : impossible de lancer un appel de test. » sans bouton.

**S1. Comptes de test.** Il répond à la question 1 : un compte peut-il sonner ?
- Titre « Comptes de test ». Sous-titre : « N libres sur M » (« aucun libre sur M » ; « · K désactivés » s'il y en a). Outils : `.ui-more` « Appli agent › » (agent.118.ae, nouvel onglet).
- `ui-card.fit` > `ui-table`, 4 colonnes : Compte (`.l .lbl`), Nom, État, PIN.
  - État : formule et classes au § 5 (`span.st t-*`, comme `Live.vue:873`).
  - PIN : `mono` + `CopyButton` (« Copier le PIN de test01 »).
- Lignes non cliquables (`.r-plain`), aucun bouton par ligne.
- Vide : « Aucun compte de test. » (`td.l.empty`). Erreur au premier chargement : « Impossible de lire les comptes de test. Erreur : … ». Relecture en échec alors que des données sont affichées : on garde les lignes en `ui-dim` et une note sous la carte « Impossible de relire les comptes de test. Erreur : … ». Chargement : 2 lignes `ui-sk`.
- Si les raccourcis (liste noire, clients, numéros) n'ont pas pu être lus, les groupes concernés de « Remplir avec… » sont absents et la liste dit « Raccourcis indisponibles » en option désactivée.

**S3. Suivi de l'appel.** Il répond à la question 3, puis à la 4 pour l'appel qui vient de finir.
- Titre « Suivi de l'appel ». Sous-titre : « appelant → appelé » (`formatPhone`, « masqué ») · options cochées (« sans attente forcée · agent IA · transfert réel facturé ») · et, si le serveur montre plus d'un appel de test : « N appels de test en cours sur le serveur ». Outils : `.ui-more` « Canaux du serveur (N) › », puis le chronomètre (`tabular-nums`, format `wait` de Live).
- `ui-card` > `ui-table`, 3 colonnes : Heure (« 14:05:12 », `tabular-nums`, police normale), Étape (`.l`), Durée (à droite, format `wait` ; infobulle de l'en-tête : définition du § 5).
  - L'étape en cours est en `.lbl`, avec la pastille `.ui-now` « en cours ».
  - Avant la première étape, une rangée avec le statut du navigateur : Connexion, Appel envoyé, Message du serveur avant décroché, Sonnerie, Décroché par le serveur.
  - Dernière rangée **Fin** : mot de la table des fins (§ 5) et durée totale. Une ligne de fin en bas : ce tableau suit le temps.
- **Pied de carte**, pendant l'appel : `Btn` « Raccrocher » (neutre : le rouge reste la dégradation), `Btn icon` « Couper le micro » / « Réactiver le micro » et « Couper le son » / « Remettre le son » (icônes Mic/MicOff, Volume2/VolumeX, libellé en `title` et `aria-label`).
- **Rattachement de l'appel suivi** (remplace la devinette par l'heure, F9) :
  - au clic sur Appeler, la page note les `linkedid` de test déjà présents sur le serveur ;
  - elle rattache le premier **nouveau** `linkedid` dont le canal client (`from-providers`, `caller_name = TEST`) a le même appelant et le même appelé (9 derniers chiffres ; appelant vide = masqué) ;
  - aucune comparaison d'horloge entre navigateur et serveur ;
  - tant que rien ne correspond, la rangée de statut du navigateur reste seule, et rien n'est rattaché ;
  - quand Q2 sera fait, le rattachement se fera par `X-Panel-Call-Id`, sans rien changer à l'affichage.
- **Forcer la fin sur le serveur** : un `Notice` par appel encore ouvert sur le serveur, au-dessus du tableau, qui nomme l'appel (appelant → appelé, début, « ouvert depuis », étape) et porte **son** bouton « Forcer la fin sur le serveur » (même libellé que le titre et l'action de la confirmation). Plus de bouton au pied (tour 1 de la page réelle, D5, O2, O16). Il n'apparaît que quand il sert :
  - l'appel est fini dans le navigateur mais son `linkedid` est encore sur le serveur au relevé suivant ;
  - ou un appel de test est ouvert sur le serveur sans essai en cours dans ce navigateur (après un rechargement, voir plus bas).
  - Son infobulle nomme la cible : « Raccroche sur notre serveur l'appel {appelant} → {appelé} commencé à 14:05:12 ».
  - Confirmation (`ConfirmDialog`, sans `danger`) seulement si le serveur montre plus d'un appel de test : « 2 appels de test sont en cours sur le serveur. Raccrocher celui-ci : {appelant} → {appelé}, commencé à 14:05:12 ? ». Sinon pas de confirmation : la cible est identifiée et c'est le geste de secours.
  - Résultat dans un `Notice` : « Appel {appelant} → {appelé} raccroché sur le serveur (3 canaux). » ou l'erreur.
- **Essai en cours hors de la page** : l'essai (options, lancement, `linkedid`, étapes) vit dans un petit état au niveau du module (comme `softphone` dans `useSoftphone.ts`), pas dans le composant. Changer de vue ou de page puis revenir reprend le suivi tel quel. Un rechargement coupe l'appel du navigateur (le softphone vit dans la page) : au retour, si le serveur montre encore un appel de test, S3 affiche « Appel de test encore ouvert sur le serveur : {appelant} → {appelé}, commencé à 14:05:12. » avec « Forcer la fin sur le serveur ».
- **Fenêtre des canaux** (`DetailDialog`) : titre « Canaux du serveur, appel de 14:05:12 » ; sous-titre : `linkedid` en `mono`. Tableau Canal (`mono`), Contexte, Application, État, Durée.
- Vide (aucun appel depuis l'ouverture) : `td.l.empty` « Aucun appel de test en cours. » Erreur du suivi : « Impossible de suivre l'appel. Erreur : Serveur SIP injoignable » (dans la carte ; l'appel continue).

**S4. Derniers appels de test.** Il répond à la question 5.
- Titre « Derniers appels de test ». Sous-titre : « 30 appels · enregistrés dans ce navigateur », « aucun appel enregistré dans ce navigateur » (portée réelle des données, tant que Q4 n'est pas fait ; unité nommée, D19). Outils : `.ui-more` « Effacer ».
- « Effacer » vide tout de suite et affiche `UndoBar` « 30 appels de test effacés » avec « Annuler ». Pas de fenêtre : le geste est rare, local et réversible.
- `ui-table` : Heure (« 14:05 » aujourd'hui, « 29 nov. 14:05 » avant, `tabular-nums`), Appelant, Appelé (`.sub` : options), Parcours, Fin, Durée.
  - Parcours : étapes séparées par « › », sur une ligne. S'il y a plus de 4 étapes : les 2 premières, « … », les 2 dernières ; l'infobulle de la cellule donne le parcours complet avec la durée de chaque étape. Toutes les rangées à la même hauteur (T17).
  - Fin : mot de la table des fins, rouge selon la même table.
- Ligne `.r-link`, comme A3 : un clic remet l'appelant, l'appelé, « Sauter l'attente forcée » et « Vers l'agent IA » dans S2, **sans lancer** et sans cocher « Transfert réel » (jamais repris automatiquement). La ligne ne reste pas marquée. `title` : « Remettre cet essai dans le formulaire ».
- 30 lignes au plus, sans pagination.
- Vide : « Aucun appel de test dans ce navigateur. »
- Quand Q4 sera fait : S4 lit `/panel-calls` filtré sur les appels de test (partagé entre navigateurs et sessions, avec la cause de fin du serveur) ; le `localStorage` ne garde que le parcours des étapes, par identifiant ; « ce navigateur » quitte le sous-titre ; chaque ligne a un lien vers sa fiche dans l'Historique du softphone.
- Stockage : lecture et écriture sous `try/catch` ; indisponible = historique vide, sous-titre « non enregistré dans ce navigateur ».

### Vue « API des sources »

**A1. Demande de numéro.** Il répond à la question 6 (le geste).
- Titre « Demande de numéro ». Sous-titre : « vraie demande : peut attribuer un numéro du stock » (décision du propriétaire du 01/12 : rien n'est exclu des statistiques, c'est le but d'un testeur, aucun avertissement ; effet réel, § 1.2 ; « relance le routage » retiré au tour 1 de la page réelle, A3). Outils : `.ui-more` « Documentation de la source › » (si une source est choisie).
- Carte `FormRow` :
  1. Source : `SelectField`, « · fingerprint obligatoire » dans le libellé de l'option. Présélection par `?source_id=`.
  2. Clé API : `mono`, masquée, + `CopyButton` (copie la clé entière). Masque : plus de 10 caractères → 4 premiers « … » 4 derniers (comme `SourceDetail.vue:123`) ; 10 ou moins → 2 premiers « … ». Le masque est un confort d'affichage, pas une protection : la clé est envoyée au navigateur, comme dans la fiche Source.
  3. Fingerprint : champ + « Remplir avec… » (Au hasard, `fingerprint_test_1`, `_2`, `_3`). Aide si `fingerprint = 1` : « obligatoire pour cette source : fingerprint ou IP ; enregistré comme un vrai visiteur ». Plus de 255 caractères : erreur sous le champ.
  4. IP : champ (200 px) + « Remplir avec… » (Au hasard, 1.1.1.1, 2.2.2.2, 3.3.3.3). Adresse invalide : erreur sous le champ.
  5. Adresse de l'API : champ, défaut `http://api.118.ae`, retenue dans ce navigateur. En dernier, car rarement changée (mémoire « réglages rares dans les fiches »).
- Pied : `Btn primary busy` « Demander un numéro » (« Demande en cours… »). Entrée envoie. Désactivé, avec la raison en infobulle : aucune source, fingerprint ou IP obligatoire manquant, IP invalide, fingerprint trop long.
- Pas de confirmation : l'effet est temporaire (le numéro est rendu à `real_expires_at`, affiché dans A2) et c'est le geste même de l'outil (§ 10).
- Aucune source : « Aucune source. » dans la carte, bouton désactivé. Erreur de chargement : « Impossible de lire les sources. Erreur : … ».

**A2. Résultat.** Il répond aux questions 6 et 7. Toujours présent (à droite de A1).
- Titre « Résultat ». Sous-titre : « 14:05:12 · source », sur une ligne (coupé par « … », nom entier en infobulle). « Copier la commande curl » est dans l'en-tête de la section « Requête envoyée » (tour 1 de la page réelle, D4, N8). La commande contient la **clé entière** ; elle est construite dans le navigateur (`curl -X POST {url} -H 'X-Api-Key: …' -H 'Content-Type: application/json' -H 'Accept: application/json' -d '{…}'`).
- Avant toute demande : « Aucune demande envoyée. » dans la carte.
- `dl.facts` (convention des fiches : `Blacklist.vue:523`, `SourceDetail.vue`) :
  - **Code** : « 200 · numéro donné », « 401 · clé API refusée », « 422 · fingerprint ou IP obligatoire », « 503 · aucun numéro disponible », « 302 · redirection (réponse non JSON) », « Injoignable : {message} », « Erreur : {message} ». Rouge `--neg` dès que ce n'est pas un succès (2xx **et** `success: true`, § 1.2). Infobulle : la table des codes ;
  - **Numéro** : `formatPhone`, `.sub` « attribué par cette demande » ou « déjà attribué depuis 14:02 » ;
  - **Affiché jusqu'à**, **Réservé jusqu'à** : heure de Paris, « 14:12:30 » ;
  - **Temps de réponse** : « 312 ms » ; infobulle « mesuré par le panel, réseau compris » ;
  - **Requête envoyée** : `POST https://…/api/phonenumber` · `X-Api-Key: abcd…wxyz` · corps `{"ip":"1.1.1.1"}` ou « corps vide ».
- Dessous : « Réponse brute ». Bloc `mono` qui défile (`ScrollBox`), JSON indenté, ou le corps texte si la réponse n'est pas du JSON, avec `CopyButton` (« Copier la réponse »). Gardé parce qu'un partenaire demande souvent « qu'avez-vous reçu exactement ? ».

**A3. Dernières demandes.** Il répond à la question 8.
- Titre « Dernières demandes ». Sous-titre : « 30 demandes · enregistrées dans ce navigateur ». Outils : « Effacer » + `UndoBar` (comme S4).
- `ui-table` : Heure (`tabular-nums`), Source (180 px au plus, coupée avec « … », nom entier en infobulle), Fingerprint (`mono`, coupé au milieu : 8 premiers « … » 4 derniers, valeur entière en infobulle), IP (`mono`), Code (code · mot ; rouge si échec), Numéro, Temps (ms, à droite).
- Adresse de l'API : enregistrée avec chaque demande ; affichée en `.sub` sous l'heure seulement si elle diffère de l'adresse par défaut.
- Ligne `.r-link` : un clic remet la source, le fingerprint, l'IP et l'adresse dans A1, **sans envoyer** et sans toucher à A2 (l'ancienne réponse n'est pas remise : elle passerait pour fraîche). La ligne ne reste pas marquée. `title` : « Remettre cette demande dans le formulaire ».
- Source supprimée depuis : ligne `.r-plain` avec le nom enregistré, `title` « Source supprimée ».
- 30 au plus (comme S4, F14). Enregistré : `source_id`, nom, fingerprint, IP, adresse, code, mot, numéro, temps, heure. Jamais la clé.
- Stockage : nouvelle clé `testeurs-api` sous `try/catch` ; l'ancienne `api_tester_history` (avec clés en clair) est supprimée au premier chargement.
- Vide : « Aucune demande dans ce navigateur. »

### Conventions et composants repris (cités)
- Thème et kit : `resources/css/theme.css`, classes `ui-*`. Composants : `Btn` (`primary`, `busy`, `icon`), `TextField`, `SelectField`, `FormRow`, `Toggle`, `CopyButton`, `ConfirmDialog`, `DetailDialog`, `Notice`, `UndoBar`, `ScrollBox` (`components/kit`). Aucun `Btn danger` : il n'existe pas dans le kit et le rouge est réservé à la dégradation ; seul `ConfirmDialog danger` existe, et cette page n'en a pas besoin.
- Vues : `ui-seg role="tablist"`, `?vue=` (`Phonenumbers.vue:313-318`).
- Titres de bloc : `.ui-sec` / `.ui-sec-sub` / `.ui-sec-tools` (conventions § 1, P1). Sous-titres en minuscules, sans point. Notes `ui-note` sous la carte, avec un point.
- États d'agent : mots et classes de Live (§ 5).
- Durées : format `wait` de Live (« 2 h 14 » au-delà d'une heure). Heures : `tabular-nums`, police normale. Dates : « 29 nov. 14:05 » (Q:95). Numéros de téléphone : `formatPhone` (`lib/calls.js:115`), **police normale** `tabular-nums`, jamais coupés (`white-space: nowrap`), comme dans Appels (`Calls.vue`) ; « masqué » et « numéro test » en police normale. **Chasse fixe** réservée aux saisies et au texte technique : champs, PIN, clé, fingerprint, IP, requête, JSON, canaux, contextes et applications d'Asterisk (tour 1 de la page réelle, D13, N5, O11).
- Vide : `td.l.empty` + phrase avec un point. Chargement : `ui-sk`. Erreur : « Impossible de … Erreur : … ».
- Couleurs : `--neg` pour un échec (refus SIP, réponse API en échec, Non joignable, numéro interdit, appel encore ouvert sur le serveur) ; `--pos` uniquement pour « Libre », comme dans Live. Aucun StatCard, aucun graphique.

## 8. Redirections, parcours et serveur de la page

- **Nouvelle adresse** : `/testers` (`Testers.vue`). Les deux contrôleurs existants gardent leurs routes de données. Vue : `?vue=appel` (défaut) ou `?vue=api`. `source_id` présent sans `vue` : vue API.
- `/softphone-tester` → `/testers?vue=appel`.
- `/api-tester` → `/testers?vue=api`, en gardant `source_id` (même forme que `web.php:103`).
- **Liens entrants** : fiche Source (`SourceController:233`) → `/testers?vue=api&source_id={id}` ; menu.
- **Liens sortants** : Appli agent ; Historique du softphone ; Documentation de la source.
- **Pas** de lien vers Appels : les appels de test sont exclus de toutes les pages (glossaire).
- **Serveur de la page** (fait au développement, ce sont les contrôleurs de cette page) :
  - `ApiTesterController::proxy` : `acceptJson()`, `withoutRedirecting()`, `timeout(10)` ; renvoyer `body` brut quand `json()` est nul ; `ConnectionException` → « injoignable », autres exceptions → « erreur » avec le message ; ne plus journaliser la clé ni le corps ; ne plus renvoyer `debug.api_key_sent` ; ajouter `assigned_at` du numéro renvoyé (lu dans `phonenumbers`) ;
  - `ApiTesterController::sources` : inchangé (la clé reste envoyée, § 7 A1) ;
  - `SoftphoneTesterController::hangup` : journaliser aussi l'appelant et l'appelé de l'appel raccroché ;
  - `SoftphoneTesterController::data` : ajouter à chaque numéro de « Nos numéros » sa source ou sa company, lues en base par 118dash ; retirer le 08 91 24 23 31.

## 9. États à déclarer (`window.__uiStates`, `window.__uiSetState`, comme `Brands.vue:185-203`)

Vue Appel :
- `appel-chargement` (comptes en chargement) ;
- `appel-erreur-comptes` (voxnode118 injoignable au chargement) ;
- `appel-relecture-erreur` (données gardées, note d'erreur) ;
- `appel-sans-compte` (liste vide) ;
- `appel-aucun-libre` (2 hors ligne + message près d'Appeler) ;
- `appel-repos` (défaut : 1 libre, 1 en pause, 1 désactivé, aucun appel, historique vide) ;
- `appel-sans-softphone` ;
- `appel-micro-refuse` (erreur du softphone près d'Appeler) ;
- `appel-softphone-occupe` (appel hors test en cours, Appeler désactivé) ;
- `appel-raccourcis-indisponibles` ;
- `appel-numero-interdit` (08 91 24 23 31 tapé sous une forme rare : erreur, bouton désactivé) ;
- `appel-confirmer-transfert` (fenêtre, appelant client récent) ;
- `appel-connexion` (avant la 1re étape) ;
- `appel-en-cours` (Message d'accueil › Attente forcée › File › Sonne chez test01, la dernière en cours) ;
- `appel-en-ligne` (En ligne avec test01, transfert simulé) ;
- `appel-agent-ia` ;
- `appel-etape-inconnue` ;
- `appel-plusieurs-serveur` (2 appels de test sur le serveur, sous-titre, confirmation de Forcer la fin) ;
- `appel-refuse` (SIP 403, rouge) ;
- `appel-termine` ;
- `appel-encore-ouvert` (fini dans le navigateur, encore sur le serveur : Forcer la fin) ;
- `appel-repris` (retour sur la page pendant un appel) ;
- `appel-orphelin` (après rechargement, appel encore ouvert sur le serveur) ;
- `appel-vue-api-en-cours` (vue API, onglet « Appel de test · en cours ») ;
- `appel-suivi-erreur` (serveur SIP injoignable) ;
- `appel-canaux` (fenêtre, 4 canaux aux noms longs) ;
- `appel-historique-plein` (30 lignes, parcours de 6 étapes, IA + transfert réel) ;
- `appel-stockage-indisponible` ;
- `appel-effacer` (`UndoBar`).

Vue API :
- `api-chargement` ;
- `api-erreur-sources` ;
- `api-sans-source` ;
- `api-repos` (aucune demande) ;
- `api-source-fingerprint` (simulée : aucune source réelle ne l'a) ;
- `api-ip-invalide` ; `api-fingerprint-trop-long` ;
- `api-envoi` ;
- `api-200-nouveau` (clé de 32 caractères, nom de source le plus long, numéro attribué par cette demande) ;
- `api-200-en-cours` (clé de 4 caractères, numéro déjà attribué) ;
- `api-401` ; `api-422` ; `api-503` ;
- `api-non-json` (302 ou 502 HTML, corps texte) ;
- `api-injoignable` ;
- `api-historique-plein` (30 lignes, fingerprint de 32 caractères, une adresse autre que celle par défaut, une source supprimée) ;
- `api-effacer` (`UndoBar`).

Chaque état est capturé en clair et en sombre, à 1440, 1280 et 390 px (étape 5). Les fenêtres sont aussi des déclencheurs `data-shot`.

## 10. Décisions de forme prises seul (avec raison)

1. **Une page, deux vues.** Raison : architecture.md (« Testeurs réunis »), modèle accepté de Numéros ; aucun champ commun.
2. **Disposition en console** (formulaire à gauche, suivi ou résultat à droite). Raison : pendant l'appel, on lit le suivi sans défiler ; un testeur d'API se lit requête à gauche, réponse à droite.
3. **Pas de bloc Documentation.** Raison : pas de paragraphe d'aide ; la vraie documentation est liée.
4. **Bascule fingerprint retirée.** Raison : elle n'envoyait rien.
5. **Un seul motif de saisie** (champ + « Remplir avec… »). Raison : un contrôle par valeur, aucun état ambigu.
6. **Clé masquée à l'affichage, entière à la copie et dans la commande curl.** Raison : on l'envoie au partenaire ; le masque évite de l'afficher en grand, il ne protège rien (dit dans le plan).
7. **Confirmation du transfert réel**, et pour « Forcer la fin sur le serveur » seulement s'il y a plusieurs appels de test. Raison : le premier est facturé ; le second ne doit jamais viser l'appel d'un autre sans le dire.
8. **Pas de confirmation pour « Demander un numéro ».** Raison : effet temporaire (jusqu'à `real_expires_at`, affiché) et c'est le geste de l'outil ; le bouton est désactivé pendant l'envoi.
9. **« Transfert réel » jamais mémorisé**, jamais repris par un rejeu. Raison : un oubli coûterait un appel facturé à chaque essai.
10. **Mots et couleurs de Live** pour l'état des comptes, critère « peut sonner » propre à la file test (§ 5).
11. **Historiques à 30**, même titre parallèle, même clic, même effacement (`UndoBar`).
12. **Transfert réel non journalisé dans 118dash** : manque accepté pour l'instant (le SIP part du navigateur ; 3 comptes de confiance ; confirmation obligatoire) ; journalisation demandée à voxnode118 (Q10).
13. **Bloc d'appel nommé « Lancement de l'appel »** (page réelle, tour 3, D3) : l'onglet « Appel de test » et le titre du bloc ne disent plus deux fois la même chose ; le bloc porte le nom de l'action, comme « Demande de numéro » côté API. Le lien propre à chaque vue est dans la ligne du titre de son bloc (« Historique du softphone › », « Documentation de la source › »), l'en-tête de page est le même dans les deux vues (N6).
14. **Compte libre dit deux fois quand aucun ne l'est** (sous-titre de Comptes de test « aucun libre sur 2 » et message près d'Appeler), gardé (tour 3, N8). Raison : les deux répondent à deux moments différents. Le sous-titre est la réponse de Comptes de test à la question 1 dans tous les cas (« 1 libre sur 2 », « aucun libre sur 2 », « état des téléphones indisponible ») ; le retirer seulement quand aucun n'est libre ferait changer la forme du bloc selon l'état. Le message est la conséquence au seul endroit où l'on décide (« l'appel restera en file d'attente »), à 300 px du sous-titre et hors de vue de lui à 1 440 px quand on a le pointeur sur Appeler. Il n'apparaît que dans ce cas.
15. **Compte qui sonne : « Sonne »** (tour 3, O1) : lu dans les canaux relevés (jambe `PJSIP/testNN-…` à `Ringing`), parce que `in_call` de `GET /agents` reste à 0 pendant la sonnerie ; non compté libre. Pas de demande à voxnode118 : la donnée est déjà relevée par la page.
16. **Qui a raccroché** (tour 3, O3) : « Raccroché depuis le panel » (bouton Raccrocher de cette page ou du softphone, noté par `useSoftphone`) ou « Raccroché par le serveur » (BYE reçu) ; le serveur ne dit pas qui, de lui, du compte de test, de la marque ou de l'agent IA, a mis fin : la dernière étape du parcours le situe. Cause Q.850 : non lue (Asterisk n'envoie pas d'en-tête `Reason` dans le BYE sans réglage, et la lire demande de prendre la main sur l'acceptation du BYE dans SIP.js : risque pour le softphone de tout le panel).

## 11. Questions de fonctionnement pour voxnode118

- **Q1** Étapes du suivi : la table du § 5 est-elle juste avec le dialplan actuel ? En particulier : `from-providers` + `Dial` = agent IA ; `Playback` = message d'accueil ; que montre le canal pendant la vérification de l'appelant (avant décroché) ; contexte `transfer-announce`. Un refus après message du serveur (183) peut-il arriver pour un appel de test ? Peux-tu recouper les durées d'un appel réel avec le journal d'Asterisk, et dater les étapes côté serveur (dans `/data/calls-test` ou ailleurs) ?
- **Q2** Peux-tu exposer, dans `GET /calls`, l'en-tête `X-Panel-Call-Id` de l'INVITE (variable de canal) ? La page rattacherait son appel sans rien deviner.
- **Q3** Un appel de test **non décroché** par un compte de test écrit-il une ligne dans `calls` ? (Décroché : `is_test = 1`, `PhoneController:170-172`.)
- **Q4** Peux-tu ajouter `Gosub(panel-record,…)` à `exten => test` (`extensions.conf:378`), avec un marqueur d'appel de test (appelant et appelé) dans la fiche ? Les appels de test entreraient dans `/panel-calls` : historique partagé, cause de fin, enregistrement et journaux.
- ~~**Q5** Testeur API : faut-il un marqueur (`X-Test: 1`) pour exclure les demandes du panel de `number_displays`, des visiteurs et du classement d'origine des demandes, ou est-ce voulu ?~~ — **hors refonte (décision du propriétaire)**
- **Q6** Adresse de l'API : `http://api.118.ae` ou `https://` ? D'autres adresses légitimes (préproduction) ? Sinon, liste fermée côté serveur (F10).
- **Q8** « Nos numéros » : retirer le 08 91 24 23 31 de `presets.numbers` et y ajouter le 08 91 24 49 93. La page le fait aussi.
- **Q9** Comptes de test : confirmes-tu que la file `test` fait sonner un compte dès que son téléphone est enregistré, sans ping de l'appli ? Une pause (`break_active_at`) met-elle le compte en pause dans la file ?
- **Q10** Peux-tu journaliser les appels de test avec `X-Test-Real-Transfer` (avec `X-Panel-Call-Id`) ?
- **Q11** L'agent IA a-t-il un coût par appel de test (« hors quota » ne dit pas « gratuit ») ? Si oui, l'option prend « · facturé » comme le transfert réel.

(Q7, fuseau des échéances : réglée dans le code, § 1.2.)
- **Q12** (tour 1 de la page réelle, O8) : pendant un transfert, la jambe `PJSIP/testNN-…` peut-elle encore être `Up` au moment où le canal client est dans `transfer-announce` ou `transfer` ? La page teste maintenant les contextes de transfert avant la jambe de l'agent ; confirmer que c'est juste, et donner les canaux réels d'un appel de test transféré (noms, contextes, applications) pour les états de démonstration.
- **Q13** (A11) : après un transfert, le canal client garde-t-il quelque part le numéro appelé d'origine (variable `CALLED` lisible dans `GET /calls`) ? La page le retient à sa première vue en `from-providers`, ce qui échoue si le relevé arrive après le transfert (rechargement).

## 12. Demandes au coordinateur

- **D1** `components/Softphone.vue:107` : remplacer le placeholder `0891 24 23 31` (numéro interdit) par `08 91 24 49 93` ou un format neutre. À faire tout de suite.
- **D2** `useSoftphone.ts` : refuser le 08 91 24 23 31 (9 derniers chiffres `891242331`) dans `call` et `callTest` : garde unique pour le widget, le testeur et Numéros. Message : « Numéro interdit pour les tests : utiliser le 08 91 24 49 93 ».
- **D3** Menu (`AppLayout.vue:95-96`) : une entrée « Testeurs » (`/testers`) ; `Testers` dans `config/ui.php` ; `SourceController:233` à jour.
- **D4** `SourceDetail.vue:123` (`maskKey`) : une clé de 10 caractères ou moins s'y affiche en clair. Adopter la même règle que cette page (2 premiers « … »).
- **D5** Lancer le tour 2 de revue du plan (agents neufs + voxnode118 pour Q1-Q11).

## Réponses de voxnode118 (fonctionnement, vérifié dans le code ; reportées par le coordinateur)
- **Q1. Séquence réelle d'un appel de test (extensions.conf).**
  1. [panel-out] test, puis [tester-call]. Sans X-Test-Called, l'appel est refusé (Hangup 21, refus SIP 403).
  2. [from-providers] : normalisation (visible un instant). Les horaires sont sautés pour un test.
  3. **Vérification de l'appelant, avant décroché** : from-providers, application Set, état Ring, 2,5 s au plus. **Étape à ajouter : from-providers + état ≠ Up = « Vérification de l'appelant ».**
  4. Numéro inconnu : refus SIP 404.
  5. Answer, puis Playback = « Message d'accueil » (absent si la playlist est vide).
  6. MusicOnHold(attente) = attente forcée. Elle est sautée si l'appelant est prioritaire, si X-Test-Skip-Wait est présent, ou si la durée tirée vaut 0.
  7. Agent IA : Dial(PJSIP/…@ai), seulement avec X-Test-AI. **Piège :** la jambe PJSIP/ai-… a aussi le contexte from-providers (application AppDial) : l'exclure.
  8. Queue(test) : la jambe de l'agent PJSIP/testNN-… passe de Ringing à Up.
  9. Transfert :
     - vers le service interne : transfer-announce, puis internal-service ;
     - vers la marque, appel de test : simulé (transfer-announce, puis MusicOnHold dans le contexte transfer) ;
     - vers la marque, transfert réel : Dial, et internal-service en cas d'échec.

     transfer-announce n'apparaît que si la marque a le message avant transfert.
  10. Fin : pbx-call-end, puis /data/calls-test.

  Il n'y a pas de refus après un message 183. Les numéros de ligne du plan sont décalés de 1 à 2.
- **Q3.** Un appel de test non décroché n'écrit rien dans calls. Seul un décroché par un compte de test crée une ligne is_test = 1, jamais complétée. L'agent IA n'écrit rien pour un test. Exception : un numéro TelOn inactif appelé par le testeur écrit une ligne dans disabled_calls.
- ~~**Q5.** Chaque requête du Testeur API est comptée dans number_displays et number_display_stats, même en cas de 503, sans aucune exclusion. Pour une source avec fingerprint, un faux visiteur est enregistré. Est-ce voulu ? Question pour le propriétaire. **À l'écran :** le dire avant l'envoi (« cette demande compte dans les statistiques de la source »).~~ — **hors refonte (décision du propriétaire)**
- **Q6.** Le cœur ne fixe aucun domaine. En prod sur 24 h : api.118.ae (avec clé) 76 614 requêtes, 118.ae (avec hash) 6 584. 118dash utilise http://. Redirection vers https non vérifiée.
- **Q9.**
  - Un compte de la file test sonne dès qu'il est enregistré, s'il n'est pas en appel ni en pause dans la file.
  - **La pause de l'agent ne le met pas en pause dans la file :** c'est sa page qui arrête son téléphone. Seules la pause automatique et le disjoncteur le mettent en pause dans la file.
  - « registered » de l'API du testeur vient du ping de la page et reste figé sans ping. La vue réelle d'Asterisk est GET /agents du serveur SIP (registered, paused) : c'est elle qu'il faut afficher.
- **Q11.** Le code ne montre aucune facturation de l'agent IA pour un test (X-Test: 1, hors quota). Un éventuel coût chez le prestataire n'est pas vérifiable ici : ne pas écrire « facturé ».
