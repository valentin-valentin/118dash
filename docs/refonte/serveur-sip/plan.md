# Serveur SIP : plan (étapes 0 à 2)

Périmètre : `/sip-server/settings` → `SipServerSettings.vue` (1 443 lignes), `SipServerController@settings` et ses routes `/data/sip/*`, `TelephonyController` (`/data/telephony*`), `components/SipSoundSequence.vue`, `lib/openingHours.js` (partagé avec Live). La page est désormais au menu (Téléphonie › Serveur SIP, `AppLayout.vue:94`).

Ce sont les réglages de production du cœur de la téléphonie : chaque écriture part tout de suite vers voxnode118 (`PUT vn.118.ae/api/telephony/settings`) ou vers notre serveur (`sip.118.ae`), sur les vrais appels. Le plan est écrit pour qu'aucune écriture ne parte sans que l'utilisateur ait vu **ce qui change** (avant → après) et **ce que ça fait**.

Sources lues le 01/12 (nuit) : le code ci-dessus ; l'API voxnode118 et l'API du serveur SIP en **lecture seule** (`GET`, les mêmes lectures que Live fait toutes les 5 s ; aucun appel en cours ni numéro d'appelant recopié) ; la copie `p118` (tables `calls` et `settings` seulement : `phonenumbers` et `brands` n'y sont pas) ; la base de dev.

## État des étapes
- **Étape 0 (table rase)** : pas faite, la consigne de la nuit interdit de toucher au code. L'ancienne page n'a servi que d'inventaire (§3). Elle sera supprimée au début de l'étape 4, avec `SipSoundSequence.vue` (seul utilisateur).
- **Étape 1** : §1 à §5.
- **Étape 2** : plan bloc par bloc (§6 à §9). **Revue du plan, tour 1** faite (utilisateur, designer, analyste neufs : 5 bloquantes, 28 importantes, 15 mineures) ; chaque remarque est traitée dans `revues.md`. voxnode118 n'a pas été consulté (consigne de la nuit) : ses réponses au §9 conditionnent plusieurs affichages, écrits « seulement si ». Tour 2 à faire.

## 1. Qui, quand, pour quelle décision

**Qui.**
- Le **propriétaire** : tous les réglages, surtout la répartition, l'accueil, les sons, les horaires.
- Les **pilotes** du centre d'appels, depuis Live : en cas de panne. Les alertes de Live leur disent d'agir ici (« Si ça dure, désactivez Voxnode dans Configuration », `Live.vue:274` ; « Réactivez-le dans Configuration », `Live.vue:261` ; disque plein, `Live.vue:266`).
- **Aucun rôle** dans le panel (4 comptes, pas de droits) : tout compte peut tout changer. Raison de plus pour les confirmations.

**Quand.**
1. **Panne** (rare, urgent, sous pression) : Voxnode ne répond plus, notre serveur est en panne, la ligne vers les marques est coupée. Décision : désactiver ou réactiver une plateforme, envoyer tous les transferts au service interne.
2. **Réglage** (quelques fois par semaine) : part des nouveaux numéros chez nous, attente forcée, régulateur, clients prioritaires, test de l'agent IA. Décision : changer un chiffre, puis voir l'effet dans Live et Service.
3. **Contenu** (quelques fois par mois) : sons de l'accueil, de l'attente, du service interne, du message avant transfert ; horaires (jours fériés, changements d'horaires).
4. **Administration** (rare) : autoriser l'IP d'un nouveau fournisseur ; vérifier le stockage.

**Questions, dans l'ordre :**
1. Où vont les appels en ce moment, et qu'est-ce qui marche ? (état de notre serveur et de Voxnode, transferts)
2. Que faire si une plateforme tombe, et que se passera-t-il ? (désactiver, réactiver, automatismes)
3. Quelle part des nouveaux numéros arrive chez nous, et est-ce bien ce qui se passe ?
4. Sommes-nous ouverts, à quelles heures, et notre serveur applique-t-il bien ces horaires ?
5. Qu'entend un client, dans l'ordre, et combien de temps attend-il avant un agent ? (introduction, attente forcée, prioritaires, audio d'attente, transfert, service interne)
6. Comment les agents sont-ils répartis entre les plateformes ? (régulateur, pauses, mode des agents)
7. Quels fournisseurs peuvent nous envoyer des appels ? (IP autorisées)
8. Le serveur tient-il ? (stockage, version, depuis quand il tourne)

## 2. Parcours entre pages

- **On arrive** :
  - par le menu (Téléphonie › Serveur SIP) ;
  - par Live : bouton « Configuration » (`Live.vue:749`), lien « Transferts chez nous » (`/sip-server/settings#trafic`, `Live.vue:200`), alertes qui disent « dans Configuration » ;
  - par Fournisseurs : « Réglages du serveur SIP › » dans la fiche provider (fournisseurs/plan.md §6).
- **On repart** vers :
  - **Live** : voir l'effet d'un changement en direct ; journal du régulateur, mode des agents (`/live#modes`), pannes et redémarrages (bloc « Plateformes » de Live, `Live.vue:656-661`) ;
  - **Service** : perdus pendant l'attente forcée ; appels refusés hors horaires, seulement s'ils sont enregistrés (question 20) ;
  - **Marques** : le message avant transfert se règle marque par marque (`Brands.vue:59`, filtre `transfer_announcement`) ;
  - **Fournisseurs** : quels providers sont routables sur notre serveur (`config.selfhosted`).
- **Ce que la page ne répète pas** : les appels et agents en direct, le journal du régulateur, les pannes (Live) ; les pertes (Service).

## 3. Inventaire complet de l'ancienne page

### 3.1 Chargement et cadre
| Élément | Détail | Source |
|---|---|---|
| Données | `GET /data/sip/status` + `GET /data/telephony` en parallèle, relus toutes les 15 s si l'onglet est visible et rien n'est en cours d'envoi ; les champs en saisie ne sont pas écrasés | `SipServerController@status` (cache 4 s pour health, agents, calls, opening-hours, queue ; 60 s pour trusted-ips, sounds, welcome ; + appels Voxnode en cours, cache 10 s ; + numéros actifs par plateforme), `TelephonyController@status` (cache 4 s) |
| Opérateurs | `GET /data/telephony/carriers` (une fois) | `calls.carrier` des 30 derniers jours, tests exclus |
| En-tête | `PageHeader`, fil d'Ariane Dashboard › Live › Configuration, bouton « Retour » vers `/live` | — |
| Titre d'onglet | « Configuration du serveur SIP » | — |
| Menu de gauche | 7 onglets, chacun avec un résumé et un point rouge si problème ; onglet dans l'adresse (`#trafic`…) | calculé (`tabs`, l.681-703) |
| Résumés | Trafic : « Actif · 70 % », « Notre serveur en panne », « Notre serveur désactivé », « Voxnode désactivé » ; Horaires : « Ouvert jusqu'à 20:00 » (`hoursHeadline`) ; Accueil : « Attente 2 min 30 – 3 min » ; Service interne : « 1 son » ; Fournisseurs : « 26 IP autorisées » ; Régulateur : « En marche » / « Arrêté » ; Serveur : « Asterisk 22.11.0 » ou « Stockage à surveiller » | idem |
| Phrase sous le menu | « Les changements s'appliquent tout de suite, sur les vrais appels. » | — |
| Retour d'action | bandeau noir (ou rouge) en haut, 6 s | `notify` |
| Erreurs | « Impossible de charger les données. Erreur : … » ; « Le lien avec notre serveur n'est pas configuré… SIP_API_URL… » ; « Impossible de lire les réglages de téléphonie. Erreur : … » | — |
| Confirmation | fenêtre shadcn `Dialog` (titre, texte, Annuler / bouton rouge si danger) | `ask()` |

### 3.2 Trafic
| Élément | Détail | Écriture |
|---|---|---|
| Notre serveur : Actif / Désactivé | bascule ; « Désactivé » regroupe `selfhosted_enabled=false` et l'ancien `selfhosted_manual_off=true` (même effet) ; « En panne » si actif mais `available.selfhosted=false` (texte rouge : tout part chez Voxnode, retour après N min) ; désactivation impossible si Voxnode est désactivé | `PUT /data/telephony/settings` `{selfhosted_enabled}` (+ `selfhosted_manual_off:false` à la réactivation), confirmation (danger pour désactiver) |
| Voxnode : Actif / Désactivé | `voxnode_manual_off` ; désactivation impossible si notre serveur est désactivé ; textes de conséquence (numéros des fournisseurs non autorisés restent chez Voxnode, transferts vers les marques passent par Voxnode) | `{voxnode_manual_off}`, confirmation |
| Si Voxnode ne répond plus | interrupteurs `voxnode_auto_off`, `voxnode_auto_on` (enregistrés **au clic, sans confirmation**) ; délais `voxnode_auto_off_minutes`, `voxnode_auto_on_minutes` (1-120) ; texte : panne = cc.voxnode.com ne répond plus, SMS d'alerte | `{voxnode_auto_*}` |
| Transferts depuis notre serveur | Vers la marque / Tout au service interne (`selfhosted_transfers_internal`) ; conséquences (message avant transfert non joué, 20 s puis service interne) | confirmation |
| Répartition | `selfhosted_percent` (0-100 %) ; `pbx_recovery_minutes` (1-120) ; confirmation seulement si la part **baisse** | `PUT …settings` |
| Test des agents IA | `ai_daily_calls` (0-1 000 / jour, 0 = arrêté) | `PUT …settings` |
| Marge « bon moment pour une pause » | `break_advice_ok_margin` (0-20 agents), lu par le bloc Pauses de Live | `PUT …settings` |
| Lien | « Mode des agents → » vers `/live#modes` | — |

### 3.3 Horaires
| Élément | Détail | Source |
|---|---|---|
| Tableau 7 jours | Jour (+ « aujourd'hui »), case Fermé, De, À, « Appliqué par notre serveur » (gris, rouge si différent) ; ligne surlignée si modifiée | voulu : `settings.opening_hours` (voxnode118) ; appliqué : `GET /opening-hours` du serveur SIP (`days`, `fetched_at`) |
| Bandeau | « en cours de transmission (moins de 2 min) » ; « n'applique pas les horaires enregistrés » ; « n'a encore reçu aucun horaire : il accepte tous les appels » ; « n'a pas relu depuis plus de 10 min » | `openingHoursProblem` (l. partagée avec Live) |
| Règles | HH:MM, 23:59 au plus tard, ouverture < fermeture ; la semaine entière est envoyée, jour fermé = `null` ; un jour fermé garde ses heures pour le rouvrir | front + `TelephonyController::openingHoursError` |
| Texte | heure de Paris ; seulement notre serveur, pas Voxnode ; hors horaires l'appel est refusé sans décrocher (non facturé) ; un appel en cours n'est jamais coupé | — |
| Après enregistrement | relecture toutes les 15 s jusqu'à ce que la copie suive | `watchHoursCopy` |

### 3.4 Accueil des appels
| Élément | Détail | Écriture |
|---|---|---|
| 1. Introduction | liste ordonnée de sons (écouter, monter, descendre, retirer avec `confirm()`, ajouter) ; vide = « l'appel passe directement à l'attente » | `PUT /data/sip/welcome {intro}` |
| 2. Attente forcée | min et max en secondes (0-1 800, min ≤ max), tirée au hasard ; aperçu « (2 min 30 à 3 min) » | `PUT /data/sip/welcome {wait_min, wait_max}` |
| 2b. Selon l'opérateur | lignes opérateur (liste : vus en 30 j avec nombre d'appels, + 18 codes connus en dur, + « Autre code… ») + min/max (0-600) ; 50 au plus ; objet entier envoyé | `PUT …settings {forced_wait_by_carrier}` |
| 3. Audio d'attente | liste de sons, en boucle pendant l'attente forcée puis la file ; vide = musique par défaut | `{hold}` |
| 4. Message avant transfert | liste de sons ; affichée seulement si le serveur connaît `transfer_announcement` ; réglé marque par marque dans la fiche marque | `{transfer_announcement}` |
| Clients prioritaires | blacklistés, et appel d'au moins `priority_min_duration` s (1-3 600), attente comprise, dans les `priority_window_hours` dernières heures (1-720) ; sautent l'attente forcée et passent en tête de file | `PUT …settings` |
| Ajouter un son | fenêtre : nouveau fichier (audio, 50 Mo, converti au format téléphone, nom facultatif nettoyé + suffixe unique) ou fichier déjà envoyé ; envoi par morceaux de 512 Ko, barre de progression, « Conversion sur notre serveur… », suivi chaque seconde | `POST /data/sip/sounds/chunk`, `GET /data/sip/sounds/chunk/{id}`, puis `PUT` de la liste |
| Écoute | `Audio` du navigateur sur `/data/sip/sounds/{name}` (relais) | — |

### 3.5 Service interne
| Élément | Détail | Écriture |
|---|---|---|
| Texte | numéro `01 84 13 15 72` (en dur dans la page) ; quand le client y arrive ; sons joués jusqu'à la fin, au plus 29 min 45 | — |
| Sons joués | liste ordonnée, en boucle | `PUT /data/sip/playlist` |
| Fichiers joués nulle part | repli « N fichiers joués nulle part » : écouter, durée, date, **supprimer** (confirmation, danger) ; seul un fichier joué nulle part peut être supprimé | `DELETE /data/sip/sounds/{name}` |

### 3.6 Fournisseurs (IP autorisées)
| Élément | Détail | Écriture |
|---|---|---|
| Liste | « IP autorisées · 26 », grille d'IP en police fixe, corbeille par IP | `GET /trusted-ips` |
| Ajouter | fenêtre « IP ou plage d'IP » ; l'IP de Voxnode (`13.36.113.246`, en dur) est refusée (front et contrôleur) ; « environ 1 seconde après l'ajout » | `POST /data/sip/trusted-ips` |
| Retirer | confirmation danger : « appels refusés immédiatement… seront perdus » | `DELETE /data/sip/trusted-ips/{ip}` |
| Erreur | « Impossible de lire la liste. Erreur : … » | — |

### 3.7 Régulateur
| Élément | Détail | Source |
|---|---|---|
| État | « Dernière décision il y a N s. {raison} » ; arrêté si plus de 120 s (rouge) ; lien « Voir le journal → » vers `/live` | `regulator.last_run` (voxnode118) |
| Réglages | agents déplacés par passage (1-10), délai avant de redéplacer un agent (0-60 min), attente qui déclenche un renfort (0-600 s, attente forcée non comptée) | `PUT …settings` |

### 3.8 Serveur et stockage (lecture seule)
| Élément | Détail | Source |
|---|---|---|
| Disques | système et enregistrements : libre, utilisé, total, barre ; rouge au-delà de 90 % ou sous 5 Go / 20 Go libres (mêmes seuils que les alertes de Live, `Live.vue:227-228`) | `health.disk_*` (serveur SIP) |
| Détail | enregistrements d'appels (taille, fichiers, plus ancien), sons, autre ; « Détail calculé à … » | `health.data_usage` |
| Cloud | « (enregistrements publics) » taille, fichiers, « calculé il y a … » ; rouge et phrase si plus de 26 h (recalcul quotidien à 05:17) | `health.s3_usage` |
| Conservation | « agents 180 jours, transferts 60 jours, blacklistés gardés » (en dur) | — |
| Serveur | IP à donner aux fournisseurs `54.36.250.193` (en dur), `wss://sip.118.ae/ws` (en dur), « OVH RISE-2 · Gravelines » (en dur), « Ubuntu 26.04 » (en dur) · Asterisk {version}, en service depuis | `health.version`, `health.uptime_seconds` |

### 3.9 Données reçues mais pas affichées
- `settings.pbx_failover_mode` (`"active"` en prod) : sens inconnu (question 1).
- `telephony.health.events` (pannes et redémarrages), `voxnode_health`, `trunk_health`, `agents` : affichés dans Live.
- `/data/sip/status` renvoie aussi les appels en cours (avec les numéros des appelants), les agents, la file et les appels Voxnode : **inutiles ici**, et lus toutes les 15 s.
- `numbers` (numéros routés en ce moment vers chaque plateforme) : reçu, pas affiché.
- `settings.updated_at` (table `settings`, base commune) : la date du dernier changement de chaque réglage, jamais lue.

### 3.10 Valeurs réelles (prod, 01/12 vers 01:25 UTC)
- Notre serveur actif, Voxnode actif, part 70 %, retour après panne 10 min ; Voxnode : désactivation auto oui après 3 min, réactivation auto non (10 min) ; transferts vers la marque ; agent IA 0 ; marge pause 2 ; régulateur 10 agents / 2 min / 20 s ; prioritaires 45 s / 72 h ; `forced_wait_by_carrier` vide.
- Horaires : lundi-vendredi 07:59-20:00, samedi 08:59-19:00, dimanche fermé ; copie du serveur SIP identique, relue à l'instant.
- Accueil : introduction vide, audio d'attente 1 son (`welcomev2-734d65`, 203,8 s), attente 150-180 s, message avant transfert vide ; service interne 1 son (`attenteneutre-g711-org-2-b18417`, 1 213,4 s). Bibliothèque : 3 sons (dont `placeholder`, 3 s, joué nulle part).
- 26 IP autorisées, aucune n'a de nom.
- Disque des enregistrements 391,8 Go, 82,7 Mo utilisés ; enregistrements locaux : 0 o pour 1 fichier (le plus ancien du 22/10) ; sons 26,6 Mo (9 fichiers) ; disque système 105 Go, 6,8 Go utilisés ; cloud 29,5 Go, 46 450 fichiers ; Asterisk 22.11.0, en service depuis 2 j 22 h.
- Derniers changements (`settings.updated_at`, lus en `UNIX_TIMESTAMP`, **heure de Paris**) : part 16/11 10:12, régulateur 16/11 12:49, Voxnode 16/11 09:02, IA 23/11 16:22, horaires 01/11 14:18, transferts 05/11 10:54, opérateurs 07/11 13:23, notre serveur (`selfhosted_enabled`) 04/11 10:19. Première version fausse de 3 h : la session MySQL de la copie est en UTC+4 (`NOW() - UTC_TIMESTAMP()` = 4 h) [A3]. La copie s'arrête au 30/11 à 17:31 (Paris).

## 4. Définition et source de chaque chiffre

| Chiffre | Définition | Calcul (lu dans le code) | Plausibilité |
|---|---|---|---|
| Part des nouveaux numéros chez nous | proportion visée des **nouvelles attributions** routées vers notre serveur, si le fournisseur est routable chez nous et qu'un agent est libre | `settings.selfhosted_percent`, appliqué par voxnode118 à l'attribution | 70 %. Aucune mesure des appels ne la vérifie (ligne suivante) ; la mesure juste porte sur les attributions (`routing_logs`, question 18) |
| Appels reçus chez nous (**retiré**) | part des appels (tests exclus) arrivés sur notre serveur, tous fournisseurs | `SUM(platform='selfhosted') / COUNT(*)` sur `calls`, `is_test=0` | 23/11-29/11 (jours de Paris complets) : 19 548 / 28 381 = 68,9 % ; S-1 : 17 399 / 24 989 = 69,6 %. **Ne vérifie pas le réglage** [O3, A4] : tous fournisseurs (`calls.provider_id` NULL partout, impossible de filtrer), pondéré par le trafic, mélange les périodes de panne. Remplacé par la part des attributions (§6.3 bloc 3, question 18) |
| Numéros par plateforme | numéros non supprimés dont le **dernier routage réussi**, même ancien, va vers notre serveur ou Voxnode | `phonenumbers.current_endpoint` = `services.sip_endpoints.selfhosted` / `.voxnode` (`SipServerController::activeNumbers`) | Pas « en ce moment » : un numéro routé il y a des semaines compte ; l'endpoint `free` (`scr.sip.twilio.com`, 513 numéros en base de dev) est ignoré ; le régulateur donne un autre chiffre (« 14 sur 17 »). Non affiché avant la question 6 [A6] |
| Retour après une panne | minutes de bon fonctionnement de notre serveur avant de lui rendre des numéros | `settings.pbx_recovery_minutes` | 10 |
| Désactivation / réactivation auto de Voxnode | délai sans réponse (ou de bon fonctionnement) de cc.voxnode.com | `voxnode_auto_off(_minutes)`, `voxnode_auto_on(_minutes)` | 3 min, oui ; 10 min, non |
| État d'une plateforme | Actif ; Désactivé (à la main) ; En panne (notre serveur actif mais indisponible pour voxnode118) | `selfhosted_enabled && !selfhosted_manual_off`, `available.selfhosted` ; `voxnode_manual_off` ; `voxnode_health.auto_disabled_at` pour une désactivation automatique | les deux actifs |
| Depuis (nouveau) | date du début de l'état affiché | une source par état (§6.3 bloc 1) : `updated_at` des clés (en `UNIX_TIMESTAMP`, heure de Paris), `voxnode_health.down_since`, `auto_disabled_at`, début de panne de `telephony.health` | Voxnode 16/11 09:02 (Paris). **Réserve** : `updated_at` change aussi quand voxnode118 écrit la clé lui-même ; questions 2 et 15 |
| Attente forcée | durée tirée au hasard entre min et max, avant d'entrer dans la file ; prioritaires exemptés | `welcome.wait_min / wait_max` (serveur SIP) | 150-180 s. **Suspect** : sur notre serveur, 7 derniers jours, `forced_wait` > 0 vaut 139 s en moyenne et 25 % des appels sont sous 150 s (680 sur 2 880 le 30/11). **Vérifié** [A16] : les 7 451 appels de notre serveur avec 1 à 149 s (17/11-30/11) n'ont ni agent ni file : `forced_wait` est l'attente **subie**, le client raccroche pendant l'attente. Sur les appels Voxnode, 9 à 171 s, jamais 0 : sens à confirmer (question 3) |
| Appels sans attente forcée, 7 derniers jours (nouveau) | part des appels de notre serveur qui n'ont pas eu d'attente forcée (prioritaires, ou attente réglée à 0) | `SUM(forced_wait = 0) / COUNT(*)` sur `platform='selfhosted'`, tests exclus | 23/11-29/11 (jours de Paris) : 3 340 / 19 548 = 17,1 % ; S-1 2 802 / 17 399 = 16,1 %. On ne sait pas qui ils sont : `blacklist_id` est NULL sur tous les appels de la copie (colonne non écrite), son absence ne prouve rien [A5]. Affiché seulement après la question 3 |
| Clients prioritaires | blacklistés, ou appel d'au moins N s (attente comprise) dans les H dernières heures | `priority_min_duration`, `priority_window_hours` | 45 s, 72 h |
| Attente par opérateur | min-max à la place de l'attente de base pour un code `calls.carrier` | `forced_wait_by_carrier` | vide en prod |
| Appels / 30 j d'un opérateur | appels des 30 derniers jours (tests exclus) avec ce code | `TelephonyController@carriers` | **Suspect** : `calls.carrier` est **NULL sur tous les appels de la copie p118** depuis le 31/10 (107 214 appels) ; la base de dev en a jusqu'au 09/11 (FRTE 419 046, BOUY 329 875…). Si le code opérateur n'est plus écrit en prod, la liste est vide et une exception par opérateur ne s'appliquerait qu'à la recherche faite pendant l'appel. Question 4 avant d'afficher ce chiffre |
| Durée d'un son | durée du fichier converti | `sounds[].duration` (serveur SIP, secondes décimales) | 3 s à 1 213,4 s ; affichée « 20:13 » (m:ss) au lieu de « 1 213,4 s » |
| Test de l'agent IA | nombre maximum d'appels de notre serveur envoyés à l'agent IA par jour ; 0 = arrêté | `ai_daily_calls` | 0 ; appels réellement pris par l'IA : définition inconnue (question 5), pas affiché |
| Marge pour une pause | agents libres en plus des appelants pour « Bon moment pour une pause » (Live) | `break_advice_ok_margin` | 2 |
| Régulateur | toutes les 30 s ; arrêté si dernière décision > 120 s (même règle que Live, `Live.vue:176`) | `regulator.last_run.at`, `.reason` | dernière décision il y a 1 s |
| Agents forcés (nouveau) | agents dont le mode n'est pas automatique | `telephony.agents[].pin` non nul (même calcul que `pinnedCount` de Live) | à compter en prod |
| IP autorisées | adresses ou plages d'où un fournisseur peut envoyer des appels à notre serveur | `GET /trusted-ips` | 26, sans nom |
| Fournisseurs routables chez nous | providers dont `config.selfhosted` est vrai | `GET /data/providers/selfhosted` (gardé pour Live) | NeoEditions, EvenMedia, Boris Even (fournisseurs/plan.md, réponse 4) |
| Disques | libre, utilisé, total | `health.disk_root_*`, `disk_data_*` (octets) | système 6,8 / 105 Go ; enregistrements 82,7 Mo / 391,8 Go |
| Enregistrements locaux | taille, fichiers, plus ancien | `health.data_usage.recordings` | **Suspect** : 0 o pour 1 fichier, sur un disque de 392 Go presque vide, alors que le cloud a 29,5 Go. Probablement envoyés au cloud puis effacés. À expliquer avant d'afficher (question 7) |
| Cloud | taille et fichiers du bucket des enregistrements, recalculés chaque jour à 05:17 | `health.s3_usage` (`computed_at` en secondes Unix) | 29,5 Go, 46 450 ; calculé il y a 21 h |
| En service depuis | durée depuis le dernier démarrage d'Asterisk | `health.uptime_seconds` | 2 j 22 h ; Live montre des redémarrages nocturnes (« fenêtre des mises à jour automatiques ») |

**Seuils repris, pas inventés** : disque rouge au-delà de 90 % ou sous 5 Go / 20 Go libres (déjà les alertes de Live) ; régulateur arrêté au-delà de 120 s (Live) ; cloud non recalculé au-delà de 26 h (règle existante de la page). Ce sont des états de panne, pas des objectifs.

## 5. Frictions de l'ancienne page

1. **Tout se règle en direct, sans relire ce qu'on envoie.** Un champ numérique change au défilement de la souris ; « Enregistrer » envoie tout de suite, sans « avant → après ». Seule la baisse de la part demande une confirmation, pas sa hausse (70 → 100 %), ni l'attente forcée, ni le régulateur.
2. **Les interrupteurs de panne Voxnode s'enregistrent au clic**, sans confirmation, alors qu'ils décident d'un basculement automatique.
3. **Retirer un son** passe par `confirm()` du navigateur ; tout le reste par une fenêtre shadcn hors thème.
4. **Plusieurs personnes, aucune trace visible** : on ne sait pas quand un réglage a changé ni par qui (le journal Laravel le note, la page ne le montre pas). Deux personnes peuvent écraser le réglage l'une de l'autre sans le savoir.
5. **Paragraphes d'aide partout** (jusqu'à 5 lignes par réglage) : contraire à la règle des infobulles ; les conséquences sont utiles mais leur place est la confirmation.
6. **Réglages rangés au mauvais endroit** : la marge des pauses (Live) et le test IA sont dans Trafic ; la bascule des transferts est dans Trafic, loin du parcours de l'appel ; le service interne est un onglet à part alors qu'il est la fin du parcours.
7. **IP sans nom** : 26 adresses, impossible de savoir à quel fournisseur appartient chacune avant d'en retirer une.
8. **Valeurs en dur** dans la page : IP de Voxnode, IP de notre serveur, adresse wss, machine, système, numéro du service interne, durées de conservation. L'IP de notre serveur et celle de Voxnode sont déjà dans `config/services.php` (`sip_endpoints`).
9. **Durées des sons en secondes décimales** (« 1 213,4 s »).
10. **Barres de remplissage** des disques à la place des chiffres.
11. **Lecture lourde** : la page relit toutes les 15 s les appels en cours (numéros des appelants compris) et les appels Voxnode, qu'elle n'affiche pas.
12. **Pas de jours fériés** : changer les horaires d'un jour férié oblige à modifier la semaine entière, puis à penser à la remettre.
13. **Fil d'Ariane « Dashboard › Live › Configuration » et bouton Retour** : la page est maintenant au menu.
14. **Hors thème** : shadcn, pas de sombre.

## 6. Plan de la page

Révisé après la revue du plan, tour 1 (`revues.md`) : les codes entre crochets renvoient aux remarques (O = utilisateur, D = designer, A = analyste).

### 6.1 Cadre
- **Adresse** : `/sip-server/settings`, gardée (`/sip-server` redirige déjà vers `/live` : la changer casserait des favoris). **Vue dans l'adresse** : `?vue=trafic|horaires|accueil|agents|fournisseurs|serveur` (comme Numéros). Vue par défaut : Trafic.
- **Titre** : `h1.ui-h1` « Serveur SIP » = libellé du menu = titre d'onglet (conventions §1).
- **Mot de la plateforme** [O12] : « Notre serveur » partout dans la page (mot du panel, conventions « Mots du panel »). Infobulle de la rangée « Notre serveur » du bloc Plateformes : « Le serveur SIP de cette page (sip.118.ae) ». Le titre reste « Serveur SIP » (nom de l'outil, comme au menu). Demande 9 : l'écrire dans conventions.md.
- **En-tête** (`.ui-head`) : h1 ; à droite (`.ui-head-aside`) « Actualisé il y a N s », en rouge « Pas de mise à jour depuis N s » au-delà de 45 s. Même texte que Live (`Live.vue:219`), **seuil adapté** : Live relit toutes les 5 s et passe au rouge à 20 s ; ici, 3 relectures de 15 s manquées [A15].
- **Rangée des vues** [D7] : **Trafic · Horaires · Accueil · Agents · Fournisseurs · Serveur**, avec le composant « Sous-vues » unifié (kit-unification.md, ligne « Sous-vues »), point d'alerte et `aria-label` en propriétés. Si la passe commune n'a pas encore eu lieu à l'étape 4 : le gabarit retenu pour Numéros, tel quel (rangée `.ui-seg` sous l'en-tête, comme Live, numeros/plan.md l.350), inscrit dans kit-unification.md comme choix du rôle. Pas de repli propre à la page.
- **Point d'alerte** d'une vue : point `--neg` + `aria-label` qui nomme le problème (« Trafic : Voxnode ne répond plus ») [D3].
- **Ligne d'alerte** [D3] : quand une vue **autre que celle affichée** a un problème, une ligne `p.ui-neg` sous la rangée des vues le nomme et y mène : « Voxnode ne répond plus depuis 4 min · Trafic › ». Une ligne par problème, dans l'ordre des vues, à toutes les largeurs (sur téléphone, le point peut être hors de l'écran). Problèmes (règles du §4, aucune inventée) :
  - Trafic : notre serveur en panne ; Voxnode ne répond plus depuis 1 min au moins (règle de Live, `Live.vue:157-161`) ; ligne vers les marques injoignable (`Live.vue:145`, `264`) ; API voxnode118 injoignable ;
  - Horaires : copie non appliquée (niveau erreur de `openingHoursProblem`) ;
  - Agents : régulateur arrêté (> 120 s) ;
  - Serveur : disque bas, cloud non recalculé depuis plus de 26 h.
- **Pas de FilterPills, pas de période** : c'est un état, pas une période.
- **Sept onglets → six vues** : Service interne rejoint Accueil (fin du parcours de l'appel) ; Régulateur devient **Agents** (régulateur, marge des pauses, mode des agents) ; l'agent IA passe dans Accueil [O14, D11].
- **Retirés, avec raison** : fil d'Ariane et « Retour » (la page est au menu) ; phrase « Les changements s'appliquent tout de suite » (dite dans chaque relecture) ; paragraphes d'aide (infobulles des libellés en lecture, une ligne d'aide `FormRow` en saisie, conséquences dans la relecture).

### 6.2 Grammaire des écritures (toutes les vues)
**Une seule règle, et pourquoi elle s'écarte d'architecture.md** [D2]. architecture.md dit : « directement dans le tableau quand c'est un réglage simple (bascule) ; fiche dans un panneau ou une fenêtre pour le reste ; confirmation pour tout ce qui est irréversible ». Ici, aucun réglage n'est « simple » : chacun agit tout de suite sur les vrais appels de production, et la bascule enregistrée au clic était la friction 2 de l'ancienne page. Règle de la page : **réglage de production = lire, « Modifier », saisie dans le bloc, relecture avant → après, puis enregistrer**. Exception à inscrire dans conventions.md (demande 9).

1. **Lecture d'abord.** Chaque bloc montre ses valeurs en **faits** (libellé → valeur, détails après « · ») dans une `.ui-card`, avec le rôle « Faits » du kit [D6] : classe `.ui-facts` dans theme.css (ou composant `FactList`), à inscrire dans kit-unification.md, qui remplace les copies locales de `dl.facts` (AgentAlerts, Blacklist, BrandRequests, CallReview, Live, SourceDetail, Suppliers). Colonne des libellés en `max-content` par carte, **alignée d'une carte à l'autre dans une même vue** ; libellés longs entiers (« Attente qui déclenche un renfort ») ; sur téléphone, libellé au-dessus de la valeur. Le libellé porte une infobulle (définition courte, sans point final, P4). Aucun champ en lecture : la molette ne change rien.
2. **Mesure à côté du réglage** [D9] : quand un chiffre mesuré dit si le réglage s'applique, il est dans la **même rangée**, en segment `.ui-muted` après « · ». Il n'apparaît pas en saisie. On distingue ainsi « ce que j'ai réglé » de « ce qui s'est passé » sans rangée de plus.
3. **Titre de bloc** `.ui-sec` (P1) : `h2`, sous-titre (segments « · »), puis « Modifier » (`.ui-btn`) dans `.ui-sec-tools`.
4. **Date « modifié le … »** [D8, A3] : la plus récente des `settings.updated_at` **des clés du bloc**, lue en `UNIX_TIMESTAMP(updated_at)` (comme `TelephonyController::network`) et affichée en heure de Paris (« modifié le 16 nov. à 10:12 »). Le segment est **absent** quand aucune source ne donne de date (`welcome`, listes de sons, IP autorisées) : jamais « — » dans un sous-titre. Réserve de la question 2 (écritures faites par voxnode118 lui-même).
5. **Saisie dans le bloc** (pas de fenêtre : on garde le contexte) : `FormRow` + `TextField` (unité dans le champ : « % », « min », « s », « agents ») / `Toggle` / `SelectField` ; une ligne d'aide sous le champ ; erreur en `--neg` sous le champ (bornes de l'ancienne page et du contrôleur).
6. **Relecture dans le pied de la saisie** [D12, D14] : au-dessus de « Annuler » / « Enregistrer », un petit tableau des changements : Réglage | Avant (`--tx-3`) | Après (gras), chiffres tabulaires ; « Aucun changement » tant que rien ne change (Enregistrer désactivé). C'est la relecture : elle suffit pour les réglages qui ne déplacent aucun appel (listes de sons, régulateur, marge des pauses).
7. **`ConfirmDialog` en plus**, seulement pour les écritures qui **déplacent des appels en cours ou à venir** [D12] : plateformes, transferts, répartition (part, retour après panne, automatismes de Voxnode), horaires, attente forcée, exceptions à l'attente forcée, agent IA, retrait d'une IP, suppression d'un son. Contenu : le même tableau avant → après dans le slot, puis la conséquence en une ou deux phrases. Le **bouton nomme l'objet** [D4] : « Passer à 50 % », « Désactiver Voxnode », « Enregistrer les horaires », « Retirer 1.2.3.4 ». En `danger` (désactivation, retrait, suppression), le focus est sur « Annuler » (comme Liste noire D2 ; demande 10 au kit).
8. **Actions immédiates** (plateformes, transferts, retrait d'IP) : un bouton qui nomme l'action et l'objet (« Désactiver Voxnode… », les points de suspension annoncent la confirmation), jamais une bascule. L'action impossible est grisée **avec sa raison écrite à côté** (`.d`), pas seulement en infobulle. Elles restent possibles **pendant une saisie ailleurs** : une panne n'attend pas.
9. **Dans une fenêtre** (Autoriser une IP, Ajouter un son) : la confirmation est dans le contenu de la fenêtre (effet écrit au-dessus du bouton qui nomme l'objet), jamais une seconde fenêtre (Liste noire D2, superviseur/plan.md l.218) [D2].
10. **Un bloc en saisie à la fois.** Ailleurs, « Modifier » est désactivé. Bloc en saisie dans une autre vue : raison écrite à côté, en `.d` : « Horaires en cours de modification » [D13]. Bloc en saisie dans la même vue : il se voit (pied Annuler / Enregistrer), la raison reste dans l'infobulle des « Modifier » grisés ; l'écrire à côté de chacun répéterait sept fois la même phrase (tour 3 de la page réelle, N10).
11. **Ce qui est envoyé** [A2] : les clés changées seulement, **sauf** : `wait_min` et `wait_max` partent toujours ensemble (le validateur compare `wait_max` à `wait_min`, vérifié) ; `opening_hours` (la semaine), `forced_wait_by_carrier` et chaque liste de sons partent toujours en entier. Rien n'est envoyé si rien n'a changé.
12. **Relecture continue et écritures concurrentes** [D5, A7, A8] :
    - la page relit toutes les 15 s **même pendant une saisie** ; seules les valeurs du bloc en saisie sont figées. Pannes, points d'alerte et actualisation restent à jour ;
    - si une valeur relue d'un champ en saisie change, le bloc le dit tout de suite : « Modifié par quelqu'un d'autre pendant votre saisie : Part 70 % → 60 % » avec « Reprendre avec les nouvelles valeurs » ;
    - à « Enregistrer », relecture **sans cache** des sources du bloc (`GET /data/sip-settings?fresh=1&bloc=…`, limité à cette action), comparaison de l'**objet entier** de chaque clé ; s'il a changé, rien n'est envoyé et le même avertissement s'affiche ;
    - la relecture n'est suspendue que **pendant l'envoi**.
13. **Pendant l'envoi** : bouton « Enregistrement… » désactivé, carte `.ui-dim`. **Juste après** une écriture : relecture immédiate sans cache [D5].
14. **Retour** : `UndoBar` (un message à la fois) : « Part des nouveaux numéros chez nous : 50 % » ; en rouge en cas d'erreur, avec le message du serveur (le bloc reste en saisie). Pas de lien « Annuler » : revenir en arrière est une nouvelle écriture, relue de même.
15. **Saisie non enregistrée** : changer de vue, quitter ou recharger → « Abandonner les modifications ? » (Continuer la saisie / Abandonner) avec le mécanisme de garde du kit (demande 10, ligne « Fenêtre » de kit-unification.md) ; d'ici là `ConfirmDialog` ; fermeture de l'onglet : `beforeunload`.
16. **Un bloc = une source = une écriture** [D10, A12, O15] : aucun « Enregistrer » ne part vers deux API. Plus d'état à moitié appliqué.

### 6.3 Vue Trafic (questions 1, 2, 3)
Ordre [D11] : les deux décisions de panne en haut (Plateformes, Transferts), puis les réglages (Répartition).

**Bloc 1 « Plateformes »** : qu'est-ce qui marche, et basculer.
- Sous-titre [D16, A6] : le nombre de numéros par plateforme, **seulement si la question 6 donne une source juste** (« 14 numéros chez nous · 1 chez Voxnode »). Sinon absent. Plus de colonne « Numéros en ce moment » ni de ligne Total : `current_endpoint` est le dernier routage réussi (un numéro routé il y a des semaines compte), et l'endpoint `free` (`scr.sip.twilio.com`, 513 numéros en base de dev) n'est dans aucune des deux rangées.
- `ui-table`, une rangée par plateforme, une ligne chacune : Plateforme | État | Depuis | (action).

| État | Affichage | Depuis (source) [A11] |
|---|---|---|
| Notre serveur actif | « Actif » | plus récente des `updated_at` de `selfhosted_enabled`, `selfhosted_manual_off`, si la question 2 dit qu'elles ne bougent qu'à la main ; sinon « — » |
| Notre serveur désactivé | « Désactivé » | idem |
| Notre serveur en panne | « En panne » `.ui-neg` ; `.d` « retour après 10 min de bon fonctionnement » (`pbx_recovery_minutes`) | début de la panne (`telephony.health`, champ à confirmer, question 15) |
| Voxnode actif | « Actif » | `updated_at` de `voxnode_manual_off` (même réserve) |
| Voxnode ne répond plus [O1] | « Ne répond plus » `.ui-neg` ; `.d` « désactivation automatique dans 1 min » ou « désactivation automatique coupée » | `voxnode_health.down_since` (règle de Live : affiché à partir de 1 min) |
| Voxnode désactivé à la main | « Désactivé » ; `.d` « à réactiver à la main » [O6] | `updated_at` de `voxnode_manual_off` |
| Voxnode désactivé automatiquement | « Désactivé automatiquement » ; `.d` « répond de nouveau depuis 14:20 · réactivation automatique vers 14:30 », ou « ne répond toujours pas », ou « à réactiver à la main » si la réactivation automatique est coupée (texte de Live, `Live.vue:260-262`) | `voxnode_health.auto_disabled_at` |
| Bascule en cours [D5, D13] | « Désactivation… » / « Activation… » en `--tx-3`, jusqu'à ce que la relecture montre le nouvel état | — |

- Colonne Depuis : « — » quand la source manque ; colonne absente si elle vaut « — » sur les deux rangées.
- Infobulle d'État : « Désactivé : à la main, ici. En panne : notre serveur actif mais indisponible, tout part chez Voxnode. Ne répond plus : cc.voxnode.com ne répond plus ».
- Action [D4] : « Désactiver notre serveur… », « Activer notre serveur… », « Désactiver Voxnode… », « Activer Voxnode… ». Impossible (l'autre plateforme est désactivée) : grisé, raison en `.d`.
- **Activer Voxnode après une désactivation automatique** [A9] : la désactivation automatique écrit `voxnode_manual_off = true` en plus d'`auto_disabled_at` (c'est ce que lit Live, `Live.vue:260`). « Activer » envoie donc `voxnode_manual_off: false`, qui est bien un changement. La question 14 garde le reste (devenir d'`auto_disabled_at`).
- **Confirmations** : tableau avant → après, puis la conséquence (textes de l'ancienne page l.271, 291, gardés pour leur justesse, raccourcis) ; **toute valeur réglable est lue**, jamais écrite en dur [O11, D15, A15] :
  - « Désactiver notre serveur » (danger) : « Ses numéros repartent tout de suite chez Voxnode. Ses agents partent petit à petit ; le dernier reste tant qu'un client ou un numéro est chez nous, au moins 3 min 30. Les appels en cours continuent. »
  - « Activer notre serveur » : « Environ {selfhosted_percent} % des nouveaux numéros (fournisseurs routables chez nous) iront chez nous, si un agent est libre. Les agents suivent les clients. »
  - « Désactiver Voxnode » (danger) : « Les numéros des fournisseurs routables chez nous arrivent tout de suite chez nous ; les autres restent chez Voxnode. Les agents viennent petit à petit (tout de suite si Voxnode ne répond plus). Les transferts vers les marques passent par Voxnode : en panne, ils iront au service interne. Il ne se réactivera pas tout seul : la réactivation automatique ne suit qu'une désactivation automatique. » [O6]. Si notre serveur est **en panne** [A9] : première phrase « Notre serveur est en panne : les numéros routables chez nous n'y seront pris qu'à son retour. » (formulation à corriger selon la question 13 ; on ne bloque pas l'action sans règle connue).
  - « Activer Voxnode » : « Notre serveur ne garde qu'environ {selfhosted_percent} % des numéros, au hasard ; les autres repartent tout de suite chez Voxnode. »
  - « 3 min 30 » (dernier agent) et « 20 s » (transfert) ne sont pas des réglages de la page : texte de l'ancienne page, source demandée (question 16).

**Bloc 2 « Transferts depuis notre serveur »**
- Faits :
  - **Ligne vers les marques** [O2] : « Joignable » ou « Injoignable depuis 14:02 » (`.ui-neg`). Source : `health.data.trunks['voxnode-trunk']` (`Avail` / `Unavail`), comme Live (`Live.vue:145`, 209) ; « depuis » = dernier événement `trunk_down` de `health.events`, absent sinon. Infobulle : « Ligne par laquelle notre serveur appelle les marques lors d'un transfert » (mot de Live).
  - **Transferts** : « Vers la marque » ou « Tout au service interne » (texte neutre : réglage, pas panne). Infobulle (P4) : « Marque injoignable en 20 s, occupée ou qui refuse : service interne ». Fait brut en `.d` [O2] : quand les transferts vont tous au service interne alors que la ligne est joignable, « la ligne vers les marques est joignable » ; quand la ligne est injoignable et les transferts vont vers la marque, « injoignable : les transferts vont déjà au service interne » (texte de Live, `Live.vue:264`, à confirmer, question 17).
- Bouton « Tout envoyer au service interne… » / « Rétablir vers les marques… ». Confirmations (textes de l'ancienne page l.222-229) avec **leurs quatre faits** [O9] :
  - vers le service interne : « Sur notre serveur, tous les transferts iront au service interne, y compris ceux de l'agent IA. Le message avant transfert ne sera pas joué. La marque choisie par l'agent reste notée sur l'appel. Rien ne change pour les appels Voxnode. » ;
  - retour vers les marques : « Chaque transfert appellera la marque choisie par l'agent ; la marque voit le numéro du client. Si elle a un message avant transfert, le client l'entend d'abord. Si elle ne décroche pas en 20 s, est occupée ou refuse, le client part au service interne. Rien ne change pour les appels Voxnode. »
- Pourquoi dans Trafic : décision de panne, prise à côté des plateformes ; Live y renvoie (`?vue=trafic`). La vue Accueil en rappelle l'état avec un lien, sans bouton.

**Bloc 3 « Répartition »** [D11] : une carte, une source (`settings`), une écriture, `ConfirmDialog`.
- Faits :
  - **Part des nouveaux numéros chez nous** « 70 % », puis en `.ui-muted` :
    - la **part en ce moment** quand elle diffère, avec la règle de Live (`Live.vue:165-171`) [A4] : « · 100 % en ce moment : Voxnode désactivé », « · 0 % en ce moment : notre serveur en panne » ;
    - la **mesure** [O3, A4, D9] : « · 71 % des attributions aujourd'hui (J-7 69 %) · 69 % les 7 derniers jours (S-1 70 %) ». Définition : parmi les attributions réussies de numéros des **fournisseurs routables chez nous**, la part routée vers notre serveur (`routing_logs`, `status = success`, `provider_id` routable, `endpoint` = `sip_endpoints.selfhosted`), en jours de Paris. C'est la même chose que le réglage (des attributions, pas des appels pondérés par le trafic). **Affichée seulement si la question 18 confirme la définition** et après le contrôle de plausibilité sur la base de prod (étape 3 ; ni la copie p118 ni la base de dev n'ont de `routing_logs` récents). Sinon, pas de mesure.
    - L'ancienne mesure « Appels reçus chez nous » (part de tous les appels) est **retirée** : elle ne compare pas des choses comparables (tous les fournisseurs, pondérée par le trafic, `calls.provider_id` toujours NULL) [O3, A4].
  - **Retour après une panne de notre serveur** « 10 min de bon fonctionnement ».
  - **Désactivation automatique de Voxnode** « Oui · après 3 min sans réponse » ; infobulle « Voxnode est en panne quand cc.voxnode.com ne répond plus. Un SMS d'alerte part à la panne et au retour ».
  - **Réactivation automatique de Voxnode** « Non » (« Oui · après 10 min de bon fonctionnement ») ; infobulle « Seulement après une désactivation automatique. Sinon, le SMS vous prévient et vous le réactivez ici » [O6].
- Saisie : part (0-100, « % »), retour (1-120, « min »), deux `Toggle` + deux délais (1-120 min). Les interrupteurs ne s'enregistrent plus au clic (friction 2).
- Confirmation : avant → après + « Ne déplace pas les numéros déjà attribués : ils restent où ils sont jusqu'à la fin de leur attribution. » (si la part change, dans les deux sens).

### 6.4 Vue Horaires (question 4)
**Bloc « Horaires d'ouverture »**
- Sous-titre : « notre serveur seulement · heure de Paris · ouvert jusqu'à 20:00 » (`hoursHeadline`, déjà dans Live) · « modifié le 1er nov. à 14:18 » (date en heure de Paris, A3).
- Infobulle du titre : « Hors horaires, l'appel est refusé sans décrocher : il n'est pas facturé. Un appel en cours n'est jamais coupé ».
- `ui-table` : Jour (`.lbl`, pastille `.ui-now` « aujourd'hui ») | Ouverture | Fermeture. Jour fermé : « Fermé » sur les deux colonnes fusionnées, en `--tx-3`. Heures en chiffres tabulaires.
- **Copie sur notre serveur** : identique et relue depuis moins de 10 min → segment du sous-titre « appliqués par notre serveur ». Sinon une colonne « Appliqué par notre serveur » (`.ui-neg` pour chaque jour qui diffère) et une ligne `p.ui-neg` au-dessus du tableau, textes de `openingHoursProblem` (en cours de transmission : `--tx-3`).
- **Effet des horaires** [O8] : lien `.ui-more` « Appels refusés hors horaires, dans Service › » sous le tableau, **si la question 20 dit que ces refus sont enregistrés** et que Service peut les filtrer. Sinon pas de lien, et le §2 ne l'annonce plus (corrigé).
- Saisie : par jour, `Toggle` « Ouvert » + deux `TextField type=time` ; règles HH:MM, 23:59 au plus, ouverture < fermeture, erreur sous la rangée. Un jour fermé garde ses heures **pendant la saisie seulement** (l'API enregistre `null`) ; rouvrir un jour enregistré fermé propose les heures du dernier jour ouvert qui le précède [A14]. Relecture dans le pied : les jours changés seulement ; `ConfirmDialog` « Enregistrer les horaires » : « Samedi : 08:59 – 19:00 → Fermé », + « Notre serveur les applique d'ici 2 minutes. » Après l'envoi, la copie est suivie à chaque relecture jusqu'à ce qu'elle suive.
- Pas de « copier sur tous les jours » ni de jours fériés : pas de mécanisme dans voxnode118 (question 8).

### 6.5 Vue Accueil (question 5) : le parcours de l'appelant sur notre serveur
L'ordre de la page est l'ordre de l'appel : « Introduction », « Attente forcée », « Exceptions à l'attente forcée », « Audio d'attente », « Agent IA », « Transfert », « Service interne », puis « Sons inutilisés ». Le sous-titre de chaque bloc dit le moment.

**Listes de sons** (Introduction, Audio d'attente, Message avant transfert, Service interne) : un même composant de page, **dans la grammaire du §6.2** [O4, D1].
- Sous-titre : le moment, puis le nombre et la **durée totale** [O5] : « au début de l'appel, une fois · 2 sons · 0:42 ».
- Lecture : `ui-table` # | Son | Durée (« 3:23 », m:ss) | écouter (lecteur `AudioBar`, un son à la fois). Rien d'autre sur la rangée.
- Liste vide : rangée `td.l.empty` qui dit ce qui se passe : « Pas d'introduction : l'appel passe directement à l'attente. », « Aucun son : musique d'attente par défaut. », « Aucun message : le transfert est immédiat. ».
- « Modifier » → saisie : glisser les rangées, ou « Monter » / « Descendre » (icônes, `aria-label` et infobulle) [O13] ; « Retirer » ; « Ajouter un son » (dans `.ui-sec-tools` en saisie). **Rien n'est envoyé** pendant la saisie. Relecture dans le pied : deux colonnes Avant | Après, l'ordre complet (« 1. accueil · 2. attente » → « 1. attente · 2. accueil »). « Enregistrer » : **un seul PUT** de la liste entière, sans `ConfirmDialog` (aucun appel déplacé, réversible) [D12].
- **Ajouter un son** (depuis la saisie d'une liste) : `DetailDialog` (pied fixe) : `.ui-seg` « Nouveau fichier » / « Déjà envoyé » ; fichier (50 Mo, audio), nom facultatif (aide : « nettoyé, un code unique est ajouté ») ; ou `SelectField` des sons pas encore dans cette liste, avec leur durée. Texte au-dessus du bouton [A13] : « Le fichier est envoyé à notre serveur maintenant. Il ne sera joué qu'après l'enregistrement de la liste. » Progression : « Envoi : 45 % », puis « Conversion sur notre serveur… ». Erreur : « Envoi interrompu au morceau 3 sur 12. Erreur : … ». Le son (nom final renvoyé par le serveur) est ajouté à la liste **en saisie**. Si la saisie est abandonnée, le fichier reste dans la bibliothèque et apparaît dans « Sons inutilisés ». Fermer pendant l'envoi : « Abandonner l'envoi ? ».

**Bloc « Introduction »** : liste, « au début de l'appel, une fois ».

**Bloc « Attente forcée »** (source `welcome` du serveur SIP, une écriture : `wait_min` + `wait_max`)
- Sous-titre : la plateforme à laquelle elle s'applique, une fois la question 3 répondue [A5] (« sur notre serveur » aujourd'hui, à confirmer : les appels Voxnode ont aussi un `forced_wait`).
- Faits :
  - **Pour tous les clients** « entre 2 min 30 et 3 min » (format `wait` de Live, `Live.vue:45-49`) ; en `.ui-muted` [D9] : « · 17 % des appels de notre serveur sans attente forcée les 7 derniers jours (S-1 16 %) », **seulement si la question 3 confirme la définition** de `forced_wait = 0` ;
  - **Avant la file** [O5] : « 3 min 12 à 3 min 42 · introduction 0:42 comprise » = durée de l'introduction + attente forcée de base. Affiché seulement si l'introduction n'est pas vide (sinon c'est le fait précédent) et si la question 3 confirme que l'attente forcée commence après l'introduction. Calculé, sans seuil. L'attente réelle en file reste dans Service ;
  - lien `.ui-more` « Perdus pendant l'attente forcée, dans Service › ».
- Saisie : min / max (0-1 800 s, min ≤ max), envoyés ensemble [A2]. `ConfirmDialog` « Enregistrer l'attente forcée ».

**Bloc « Exceptions à l'attente forcée »** (source `settings` de voxnode118, une écriture) [D10, A12, O15]
- Faits :
  - **Clients prioritaires** « blacklistés, ou un appel d'au moins 45 s dans les 72 dernières heures » ; infobulle « Ils n'ont pas d'attente forcée et passent en tête de file » ;
  - **Selon l'opérateur du client** : petit `ui-table` Opérateur (« Orange (FRTE) ») | Attente (« 1 min – 1 min 30 », « aucune » pour 0-0) | Appels 30 j (si la question 4 le permet). Vide : « Aucun opérateur réglé : tous les clients ont l'attente de base. ». Infobulle : « Opérateur trouvé au moment de l'appel, sinon celui de ses appels précédents ; inconnu : attente de base ».
- Saisie : prioritaires (1-3 600 s ; 1-720 h) ; lignes opérateur (`SelectField` : vus en 30 j avec nombre d'appels, puis codes connus, puis « Autre code… » → `TextField` mono majuscule, 2-6 lettres ou chiffres), min / max (0-600 s), « Retirer », « Ajouter un opérateur » (50 au plus) ; doublons refusés. `forced_wait_by_carrier` part en entier [A2]. `ConfirmDialog`.

**Bloc « Audio d'attente »** : liste, « en boucle pendant l'attente forcée, puis dans la file jusqu'à ce qu'un agent décroche ».

**Bloc « Agent IA »** [O14, D11] : à sa place dans le parcours (il décroche à la place d'un agent).
- Fait : **Test de l'agent IA** « Arrêté » (0) ou « Au plus 40 appels par jour ». Infobulle : « Appels de notre serveur envoyés à l'agent IA. Jamais les prioritaires. Sans réponse en 5 s, un agent prend l'appel ».
- Saisie : 0-1 000, « appels / jour », aide « 0 arrête le test ». `ConfirmDialog` (il déplace des appels).

**Bloc « Transfert »**
- Fait : **Transferts** « Vers la marque » + lien « Changer dans Trafic › » (une seule place pour l'action).
- Liste **Message avant transfert** (si le serveur connaît `transfer_announcement`) : « joué en entier au client avant un transfert vers une marque ; jamais vers le service interne » ; lien `.ui-more` « Marques avec le message › » (`/brands?transfer_announcement=1`).

**Bloc « Service interne »**
- Fait : **Numéro** « 01 84 13 15 72 » (source : question 9) ; infobulle « Le client y arrive si l'agent l'y envoie, si le transfert vers la marque échoue, ou si tous les transferts y vont ».
- Liste « l'un après l'autre, en boucle, au plus 29 min 45 après le décroché ».

**Bloc « Sons inutilisés »** [O13], sous-titre « dans aucune liste » (affiché s'il y en a)
- `ui-table` : Son | Durée | Envoyé le (« 2 nov. 14:11 ») | écouter, « Supprimer… » (`ConfirmDialog` danger, bouton « Supprimer placeholder » : « Le fichier est supprimé définitivement de notre serveur. »).
- **Garde-fous** [A1] :
  - le bloc et ses boutons ne s'affichent que si `sounds`, `welcome` et `playlist` ont été lus avec succès **dans la même lecture** ; sinon le bloc est absent (état `sons-inutilises-indisponibles`) ;
  - juste avant le `DELETE`, relecture sans cache et nouveau calcul ; si le son est utilisé, rien n'est supprimé (« Ce son est maintenant dans l'audio d'attente : il n'est pas supprimé ») ;
  - côté serveur, `deleteSound()` relit `welcome` et `playlist` et renvoie 409 si le son est utilisé, tant que la question 10 ne dit pas que le serveur SIP refuse déjà.

### 6.6 Vue Agents (question 6)
**Bloc « Régulateur »**
- Sous-titre : « toutes les 30 s · modifié le 16 nov. à 12:49 ».
- Première rangée : **Dernière décision** « il y a 12 s · 7 agents visés chez nous (14 numéros chez nous sur 15) » (raison telle que voxnode118 l'écrit) ; arrêté : « Arrêté · dernière décision à 02:13 » en `.ui-neg`. Lien `.ui-more` « Journal du régulateur, dans Live › ».
- Réglages : **Agents déplacés à chaque passage** « 10 au plus » ; **Délai avant de redéplacer un agent** « 2 min » ; **Attente qui déclenche un renfort** « 20 s dans notre file, attente forcée non comptée ». Saisie avec les bornes actuelles ; relecture dans le pied, sans `ConfirmDialog`.

**Bloc « Pauses et modes »** [D11] (une seule écriture : la marge)
- Faits : **Marge pour « bon moment pour une pause »** « 2 agents libres de plus que d'appelants en attente » + lien « Pauses, dans Live › » ; **Mode des agents** « Tous automatiques » ou « 3 forcés : dedi014, dedi022, prepose03 » + lien « Changer dans Live › » (`/live#modes`), en lecture seule.
- « Modifier » ne touche que la marge (0-20 agents) ; relecture dans le pied.

### 6.7 Vue Fournisseurs (question 7)
**Bloc « Pour un nouveau fournisseur »**
- Faits : **IP à lui donner** `54.36.250.193` (mono, `CopyButton` ; lue dans `services.sip_endpoints.selfhosted`) ; **Fournisseurs routables chez nous** « NeoEditions, EvenMedia, Boris Even » + lien « Fournisseurs › » (`/suppliers`).

**Bloc « IP autorisées »**
- Sous-titre : « 26 adresses ».
- `ui-table` : IP (mono, triée par valeur numérique) | Fournisseur (si la question 11 donne un nom) | **Dernier appel** (« il y a 3 min », « 12 nov. », si la question 11 donne une source) [O7] | « Retirer… ». Colonnes absentes sans source. Survol, aucune ligne sélectionnée.
- Infobulle du titre : « Seuls les appels venant de ces adresses arrivent sur notre serveur. Voxnode n'en fait pas partie : il ne nous envoie jamais d'appels ».
- « Autoriser une IP » → `DetailDialog` : `TextField` mono « 1.2.3.4 ou 1.2.3.0/24 » ; vérifié avant l'envoi et **dans le contrôleur** [A10] : IPv4 ou plage CIDR (**pas de taille minimale inventée** : question 19) ; **aucune plage ne doit contenir une IP de `FORBIDDEN_IPS`** (aujourd'hui `addIp` ne compare que l'adresse avant « / » : `13.36.0.0/16` passe) ; IP déjà présente : « 1.2.3.4 est déjà autorisée. » (état `ajout-ip-doublon`). Confirmation dans la fenêtre : « Le fournisseur pourra envoyer des appels depuis 1.2.3.0/24, soit 256 adresses, environ 1 s après l'ajout. » ; bouton « Autoriser 1.2.3.0/24 ».
- Retirer : `ConfirmDialog` danger, bouton « Retirer 1.2.3.4 » : « Les appels venant de 1.2.3.4 seront refusés immédiatement. Si ce fournisseur est routable chez nous, ses appels seront perdus. » + « Dernier appel reçu de cette adresse : il y a 3 min. » si la source existe [O7].
- Vide : « Aucune IP autorisée : notre serveur ne reçoit aucun appel de fournisseur. » (`.ui-neg`). Erreur : « Impossible de lire la liste. Erreur : … ».

### 6.8 Vue Serveur (question 8)
**Bloc « Stockage »**
- `ui-table` : Espace | Libre | Utilisé | Total | Utilisé % (1 décimale). Rangées : Disque système ; Disque des enregistrements (`.d` « détail calculé à 03:10 », `health.data_usage.computed_at`) [O10], puis en retrait `td.l.in` : Enregistrements d'appels (« 1 fichier · le plus ancien du 22 oct. » en `.d`), Sons, Autre ; Cloud des enregistrements (Total et Utilisé % « — », `.d` « 46 450 fichiers · calculé il y a 21 h »).
- « (enregistrements publics) » [O10] : non repris tant que la question 7 n'a pas dit ce que le mot recouvre (un terme non défini ne s'affiche pas) ; repris tel quel si la réponse le justifie.
- Rouge `.ui-neg` sur Libre seulement, selon les seuils existants (§4). Cloud non recalculé depuis plus de 26 h : « calculé il y a 31 h » en rouge, infobulle « recalculé chaque jour à 05:17 : la taille peut être fausse ».
- Pas de barres. Infobulle du titre : la conservation, si la question 12 la confirme. Unités : « 391,8 Go », « 82,7 Mo ».

**Bloc « Serveur »**
- Faits : **Adresse IP** (config) ; **Adresse des téléphones** `wss://sip.118.ae/ws` (mono, copiable) ; **Machine** « OVH RISE-2 · Gravelines » ; **Système** « Ubuntu 26.04 · Asterisk 22.11.0 » ; **En service depuis** « 2 j 22 h · démarré le 28 nov. à 03:07 » ; lien « Pannes et redémarrages, dans Live › ».
- Les valeurs en dur passent dans `config/services.php` (`sip_api.info`) : demande 5.

### 6.9 Données
- **Un seul `GET /data/sip-settings`** (nouveau, `SipServerController`) : réglages voxnode118 (`settings`, `available`, `regulator.last_run`, `voxnode_health`, agents forcés), `health` du serveur SIP (dont `trunks`, `events`), `opening-hours`, `trusted-ips`, `sounds`, `welcome`, `playlist` (avec un `ok` par source), `updated_at` des clés en `UNIX_TIMESTAMP` [A3], les mesures (§6.3 bloc 3, §6.5), les opérateurs sur 30 jours, les providers routables, les adresses de `config`. Même cache que les routes actuelles (4 s, 60 s). **Plus d'appels en cours ni de numéros d'appelants** (friction 11).
- **`?fresh=1&bloc=…`** [A8] : relit sans cache les sources d'un bloc (`Cache::forget` des clés concernées). Appelé seulement à « Enregistrer », avant une suppression de son, et juste après une écriture : peu de requêtes, sans risque pour le plafond de 20 requêtes par seconde.
- **Heures** [A3] : tout `TIMESTAMP` est lu en `UNIX_TIMESTAMP` et formaté en Europe/Paris dans la page ; les mesures « aujourd'hui », « 7 derniers jours », « S-1 » sont bornées en jours de Paris (la session MySQL est en UTC+4 sur la copie).
- Relecture toutes les 15 s, onglet visible, y compris pendant une saisie ; suspendue seulement pendant un envoi (§6.2).
- **Écritures inchangées** : `PUT /data/telephony/settings`, `PUT /data/sip/welcome`, `PUT /data/sip/playlist`, `POST /data/sip/sounds/chunk`, `GET /data/sip/sounds/chunk/{id}`, `DELETE /data/sip/sounds/{name}`, `POST` / `DELETE /data/sip/trusted-ips`, `GET /data/sip/sounds/{name}`. À ajouter côté 118dash : dans `addIp`, validation IPv4 / CIDR et refus d'une plage qui contient une IP de `FORBIDDEN_IPS` [A10] ; dans `deleteSound`, refus 409 d'un son utilisé [A1].
- `/data/sip/status`, `/data/telephony`, `/data/telephony/carriers` restent (Live) ; `/data/telephony/carriers` est supprimé s'il n'a plus d'autre lecteur.
- **Glossaire** : ajouter la mesure de la part des attributions et « Appels sans attente forcée » à l'étape 4, si elles sont affichées.

## 7. États à déclarer (`window.__uiStates`, étape 5)
Par vue (adresse `?vue=…`), plus les états communs. Noms en français.
- **Communs** : `chargement` (squelette `ui-sk`), `erreur` (API serveur SIP injoignable : « Impossible de charger les réglages du serveur SIP. Erreur : … » ; les blocs voxnode118 restent), `erreur-telephonie` (API voxnode118 injoignable), `non-configure` (SIP_API absent), `actualisation-figee` (> 45 s), `alerte-autre-vue` (ligne d'alerte sous la rangée des vues) et, à 390 px, `alerte-vue-hors-ecran` (la vue en défaut hors de l'écran) [D3], `modifier-indisponible` (raison écrite) [D13], `saisie-abandon`, `retour-ok`, `retour-erreur`, `refus-api` (l'API refuse une écriture, son message en rouge dans l'UndoBar, le bloc reste en saisie) [D13].
- **Trafic** : `normal`, `notre-serveur-desactive`, `notre-serveur-en-panne`, `voxnode-ne-repond-plus` (désactivation dans 1 min / coupée) [O1], `voxnode-desactive` (« à réactiver à la main »), `voxnode-desactive-auto` (répond de nouveau / toujours pas), `desactivation-impossible`, `bascule-en-cours` [D13], `confirmer-desactiver-notre-serveur`, `confirmer-desactiver-voxnode`, `confirmer-desactiver-voxnode-serveur-en-panne` [A9], `ligne-marques-injoignable` [O2], `transferts-service-interne` (ligne joignable), `confirmer-transferts`, `saisie-repartition` (relecture dans le pied), `saisie-erreur`, `confirmer-repartition`, `envoi`, `conflit` (pendant la saisie et à l'enregistrement).
- **Horaires** : `normal`, `aujourdhui-ferme`, `saisie`, `saisie-erreur`, `confirmer`, `conflit`, `copie-en-cours`, `copie-differente`, `copie-jamais-recue`, `copie-non-relue`.
- **Accueil** : `normal`, `listes-vides`, `ecoute`, `saisie-liste` (réordonnée, relecture avant → après dans le pied), `ajout-son`, `ajout-envoi` (45 %), `ajout-conversion`, `ajout-erreur`, `saisie-attente`, `confirmer-attente`, `saisie-exceptions` (3 opérateurs, nom long « Orange Réunion (ORRU) »), `saisie-exceptions-erreur` (doublon), `operateurs-vides`, `ia-active`, `sans-message-avant-transfert`, `transferts-service-interne`, `sons-inutilises`, `sons-inutilises-indisponibles` (lecture partielle) [A1], `confirmer-suppression`, `suppression-refusee` (son devenu utilisé) [A1], `conflit`.
- **Agents** : `normal`, `regulateur-arrete`, `saisie`, `conflit`, `modes-forces`.
- **Fournisseurs** : `normal`, `ajout-ip`, `ajout-ip-voxnode` (dont une plage qui la contient), `ajout-ip-invalide`, `ajout-ip-doublon` [D13], `confirmer-retrait`, `liste-erreur`, `liste-vide`.
- **Serveur** : `normal`, `disque-bas`, `cloud-non-recalcule`, `donnees-absentes` (champs `health` manquants : « — »).
- Captures : 1440, 1280, 390 ; clair et sombre. Téléphone : rangée des vues en défilement horizontal avec signe de défilement, tableaux dans leur carte, faits et `FormRow` libellé au-dessus.

## 8. Redirections et liens
- `/sip-server/settings` reste. Anciennes ancres → vue, côté navigateur au chargement (`history.replaceState`) : `#trafic` → `?vue=trafic` ; `#horaires` → `horaires` ; `#accueil` → `accueil` ; `#service-interne` → `accueil` (défile jusqu'au bloc Service interne) ; `#fournisseurs` → `fournisseurs` ; `#regulateur` → `agents` ; `#serveur` → `serveur`.
- `/sip-server` → `/live` : inchangé.
- Liens entrants à mettre à jour (demande 1) : Live (lien, bouton, textes d'alerte avec lien direct), Fournisseurs (fiche provider).

## 9. Questions de fonctionnement pour voxnode118
1. `settings.pbx_failover_mode` (« active » en prod) : que signifie-t-il, quelles valeurs, se règle-t-il ? (Non affiché sans définition.)
2. `settings.updated_at` : voxnode118 réécrit-il des clés lui-même (désactivation automatique de Voxnode, `selfhosted_enabled` en panne…) ? Quelles clés ne bougent qu'à la main ? (Décide la colonne « Depuis » et les dates « modifié le ».)
3. `calls.forced_wait` :
   - **subie**, vérifié sur les données : les 7 451 appels de notre serveur avec 1 à 149 s (17/11 au 30/11, copie p118) n'ont ni agent (`duration_agent` = 0) ni file (`queue_wait` = 0) : le client raccroche pendant l'attente [A16]. À confirmer ;
   - `forced_wait = 0` veut-il dire « prioritaire » seulement (17 % des appels de notre serveur) ? `calls.blacklist_id` est NULL sur les 191 451 appels de la copie : est-il encore écrit [A5] ?
   - sur les appels Voxnode (`platform` NULL), `forced_wait` vaut 9 à 171 s, jamais 0 (3 587 entre 150 et 180 s) : l'attente forcée existe-t-elle chez Voxnode, `wait_min/max` s'y applique-t-il, ou la colonne y a-t-elle un autre sens [A5] ?
   - l'attente forcée commence-t-elle après l'introduction (pour le fait « Avant la file ») [O5] ?
4. `calls.carrier` est NULL sur tous les appels de la copie p118 depuis le 31/10 : est-il encore écrit en prod ? Sinon, l'attente par opérateur s'applique-t-elle quand même, et d'où proposer la liste des opérateurs ?
5. Agent IA : comment reconnaître en base un appel pris par l'agent IA ? Le plafond `ai_daily_calls` est-il compté par jour calendaire de Paris ?
6. Numéros par plateforme [A6] : `phonenumbers.current_endpoint` est le dernier routage réussi, même ancien. Quelle source dit « numéros attribués en ce moment » par plateforme (celle du régulateur, « 14 numéros chez nous sur 15 ») ? Que représente l'endpoint `free` (`scr.sip.twilio.com`, 513 numéros en base de dev) : une troisième destination en service, ou un reste ?
7. Stockage : les enregistrements partent-ils dans le cloud puis sont-ils effacés du disque (0 o pour 1 fichier en local, 29,5 Go dans le cloud) ? Que veut dire « enregistrements publics » ? Le seuil de 20 Go libres a-t-il encore un sens ?
8. Horaires : existe-t-il des exceptions par date (jours fériés) ? Voxnode a-t-il ses propres horaires ? Pourquoi 07:59 et 08:59 (voulu ?) ?
9. Service interne : le numéro `01 84 13 15 72` est-il configuré quelque part pour être lu plutôt qu'écrit en dur ?
10. Le serveur SIP refuse-t-il de supprimer un son encore joué dans une liste ? Vérifie-t-il le format d'une IP ajoutée ? (Sans réponse : contrôles ajoutés dans le relais, §6.9.)
11. IP autorisées [O7] : l'API du serveur SIP peut-elle garder un nom (fournisseur) par IP, ou une correspondance existe-t-elle ailleurs ? Le serveur SIP (ou la table `calls`) peut-il donner, par IP, la date du dernier appel reçu ou le nombre d'appels sur 7 jours ?
12. Durées de conservation (agents 180 j, transferts 60 j, blacklistés gardés) : où sont-elles réglées ?
13. Désactiver notre serveur quand Voxnode est désactivé (et l'inverse) : l'API le refuse-t-elle, avec quel message ? Désactiver Voxnode **quand notre serveur est en panne** : où vont les numéros routables, l'API le refuse-t-elle [A9] ?
14. `voxnode_health.auto_disabled_at` : reste-t-il renseigné après une réactivation à la main ? (La désactivation automatique écrit bien `voxnode_manual_off = true`, `Live.vue:260` : à confirmer.)
15. Panne de notre serveur [A11] : quel champ de `telephony.health` donne le début de la panne (`pbx_health_state`, `pbx_health_ok_since`…) ?
16. « 3 min 30 » (dernier agent gardé) et « 20 s » (attente d'une marque au transfert) : où sont-ils réglés, pour les lire au lieu de les écrire [D15] ?
17. Ligne vers les marques injoignable (`trunks['voxnode-trunk'] = Unavail`) : les transferts vont-ils déjà au service interne automatiquement (texte de Live) ? Dans quel cas sert alors « Tout au service interne » [O2] ?
18. Mesure de la part [O3, A4] : `routing_logs` note-t-il chaque attribution avec son endpoint final, y compris « aucun agent libre → Voxnode » ? La part des attributions réussies des fournisseurs routables vers notre serveur est-elle la bonne mesure du réglage `selfhosted_percent` ? Sinon, laquelle ?
19. ~~IP autorisées [A10] : quelle est la plage la plus large acceptable ? (Question aussi au propriétaire ; pas de borne ni de seuil « danger » d'ici là.)~~ — **hors refonte (décision du propriétaire)**
20. Horaires [O8] : un appel refusé hors horaires est-il enregistré quelque part (table des rejetés, `calls`) ? Sinon, l'effet d'un horaire ne peut pas être vérifié dans Service.

## 10. Demandes au coordinateur
1. **Live** [D17] : lien « Transferts chez nous » vers `/sip-server/settings?vue=trafic` ; bouton « Configuration » renommé « Serveur SIP » ; textes d'alerte « dans Configuration » → « dans Serveur SIP › Trafic » **avec un lien direct** vers `?vue=trafic` (ou `?vue=serveur` pour le disque) ; lien « Fournisseurs chez nous » vers `/suppliers` (`Live.vue:205`).
2. **Live** : accepter `#regulator` et `#outages` dans l'adresse (comme `#modes`), pour les liens « Journal du régulateur » et « Pannes et redémarrages ».
3. **Kit, Sous-vues** [D7] : composant unifié avec point d'alerte et `aria-label` en propriétés ; d'ici là, le gabarit de Numéros inscrit comme choix du rôle dans kit-unification.md.
4. **Kit, Faits** [D6] : nouveau rôle dans kit-unification.md : `.ui-facts` (theme.css) ou `FactList`, colonne de libellé `max-content` alignée dans une vue, libellé au-dessus sur téléphone ; remplace les copies locales de `dl.facts`.
5. **Config** : `services.sip_api.info` (machine, système, adresse wss, numéro du service interne si la question 9 n'a pas de source).
6. **Propriétaire** : **qui a changé quoi**. La page montre « modifié le … », pas l'auteur. Proposition : table `setting_changes` (date, utilisateur, réglage, avant, après). Décision au propriétaire ; sans réponse, pas de table.
7. **Propriétaire** : aucun droit dans le panel ; tout compte peut désactiver une plateforme. À signaler.
8. **Revue du plan** : tour 2 (agents neufs) ; voxnode118 à consulter par le coordinateur sur le §9 (consigne : cette session ne le contacte pas).
9. **conventions.md** [D2, O12] : inscrire (a) l'exception à « bascule dans le tableau » pour les réglages de production (§6.2), (b) « Notre serveur » = la plateforme, « Serveur SIP » = le nom de la page.
10. **Kit, Fenêtre** [D2, D4] : `ConfirmDialog` met le focus sur « Annuler » quand `danger` ; la garde « modifications non enregistrées » devient un mécanisme du kit (ligne « Fenêtre » de kit-unification.md), utilisé ici et dans Fournisseurs.

## Réponses de voxnode118 (fonctionnement, vérifié dans le code et le dépôt du serveur SIP ; reportées par le coordinateur)
1. **pbx_failover_mode** : active (en prod) ou simulate.
   - active : quand notre serveur est en panne, ses numéros et ses agents repartent chez Voxnode, avec un SMS.
   - simulate : la bascule est seulement notée. Cette valeur n'est plus proposée.

   Libellé : « Bascule automatique en cas de panne ».
2. **updated_at = date du dernier vrai changement** (une valeur identique n'est pas réécrite).
   - Réglées seulement à la main : selfhosted_enabled, selfhosted_percent, selfhosted_manual_off, pbx_recovery_minutes, regulator_max_moves/cooldown_minutes/wait_seconds, break_advice_ok_margin, priority_*, opening_hours, selfhosted_transfers_internal, ai_daily_calls, pbx_failover_mode, forced_wait_by_carrier, voxnode_auto_off(_minutes), voxnode_auto_on(_minutes). Une panne ne touche jamais selfhosted_enabled.
   - voxnode_manual_off est aussi écrite automatiquement : true à la désactivation automatique de Voxnode, false à son retour automatique. Ce n'est jamais arrivé en prod.
   - Écrites automatiquement : pbx_health_*, pbx_trunk_*, pbx_wss_*, voxnode_health_state, voxnode_down_since, voxnode_up_since, voxnode_auto_disabled_at, regulator_*, selfhosted_agent_ids, selfhosted_drain_*, recordings_purge_done.
3. **forced_wait**
   - Notre serveur : l'attente forcée réellement faite. Elle commence après l'accueil et dure jusqu'à l'entrée en file, un transfert ou le raccroché. Le tirage est entre 150 et 180 s.
   - Une valeur de 1 à 149 s sans file : le client a raccroché pendant l'attente.
   - 0 veut dire : liste noire ou appel récent, test avec attente sautée, tirage à 0, ou raccroché pendant l'accueil. Ce n'est pas seulement « prioritaire ».
   - Voxnode : même sens, mesuré à 10 s près, jamais 0 (un appel vu directement en file reste NULL). **wait_min/max ne s'appliquent pas chez Voxnode.**
4. **carrier** est écrit à environ 99,8 % en prod (la copie p118 n'est pas à jour). L'attente par opérateur interroge vesnet au moment de l'appel (calls.carrier en secours). forced_wait_by_carrier = [] en prod : rien ne s'applique aujourd'hui.
5. **Appel pris par l'IA** : platform = selfhosted, agent_name = « ai », agent_id NULL. ai_daily_calls se compte par jour de Paris, dès l'envoi à l'IA. Il vaut 0 en prod : l'IA est coupée.
6. **Numéros attribués en ce moment** : la source du régulateur (source_id non NULL et real_expires_at > NOW()). Un numéro est « chez nous » si target = selfhosted ou si current_endpoint = 54.36.250.193. scr.sip.twilio.com n'est pas une plateforme, c'est **la ligne des numéros libres** : Twilio refuse l'appel, qui va dans disabled_calls.
7. **Enregistrements** : convertis en mp3, envoyés sur S3 (OVH), puis effacés du disque, avec un nouvel essai par cron en cas d'échec. « Publics » = public-read, avec une URL à jeton aléatoire. **Il n'existe aucun seuil de 20 Go dans le code** : ne pas en afficher.
8. **Horaires** : un réglage par jour de semaine, sans exception par date. Ils ne valent que pour notre serveur, Voxnode a ses propres horaires chez lui. 07:59 et 08:59 sont voulus (ouverture incluse, fermeture exclue).
10. **Son encore utilisé** : la suppression est refusée (409, avec le message du serveur). **IP** : le format IPv4 et le masque /0 à /32 sont vérifiés (422), mais aucune limite de largeur : 0.0.0.0/0 est accepté.
12. **Conservation** : en dur (agent 180 j, transfert 60 j), purge chaque jour à 03:30. Les enregistrements des appelants en liste noire sont gardés. L'historique réseau des agents est gardé 120 j. **À afficher comme des faits, pas comme des réglages.**
13. **Refus de l'API (422)** : « Impossible de couper les deux plateformes en même temps » et « Impossible de couper Voxnode tant que notre serveur est désactivé : activez-le d'abord. » Couper Voxnode pendant une panne de notre serveur est accepté : rien ne bouge, et les nouvelles attributions vont quand même chez Voxnode.
14. **voxnode_auto_disabled_at** reste renseigné après une réactivation à la main ; seul le retour automatique l'efface.
15. **Début de panne** : la panne déclarée commence à l'heure du premier health.events[] avec state = down (après 3 échecs à 10 s d'intervalle). Le vrai début, à 10 s près, est health.last_ok_at, qui reste figé pendant la panne.
16. **3 min 30 et 20 s** sont en dur : DRAIN_MINIMUM_SECONDS = 210 et Dial(…,20,…). Les afficher comme des faits, pas comme des réglages.
17. **Transfert qui échoue** : il part seul au service interne. « Tout au service interne » (selfhosted_transfers_internal) est un choix, même quand la ligne marche : aucun appel vers la marque, pas de message avant transfert, et la marque choisie reste enregistrée. Il vaut false en prod.
18. **Mesure de selfhosted_percent** : routing_logs, status = success, motifs assignment, reassignment et window_extension, fournisseurs config.selfhosted, périodes où notre serveur est actif et Voxnode non coupé, puis la part vers 54.36.250.193. Exclure reactivation, failover, rebalance, voxnode_off et expiry. Cette mesure est biaisée vers le bas les minutes où aucun agent automatique n'est connecté : **le dire en infobulle**. Prod sur 24 h : 131 attributions chez nous contre 192 chez Voxnode.
20. **Appel refusé hors horaires** : il n'est enregistré nulle part en base, seulement dans le journal d'Asterisk. La page ne peut donc pas montrer l'effet d'un horaire, et ne le prétend pas.
