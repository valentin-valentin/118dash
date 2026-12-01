# Appels : plan de la page

Méthode : CLAUDE.md, « Refonte d'une page : méthode OBLIGATOIRE ». Étapes faites : 0, 1, 2, revue du plan (tour 1 : utilisateur O1-O16, designer D1-D18 ; décisions dans `revues.md` et au § 11, qui **remplace** les points du § 7 qu'il cite), 3-4 (développement dans l'application). Étape 5 (revue de la page réelle) : tour 1 fait, corrections au § 12.

Périmètre : `/calls` (`Calls.vue`, 673 lignes), `/calls/{id}` (`CallDetails.vue`, 34 lignes), fiche `CallDetailPanel.vue` (340 lignes), `CallController` (631 lignes), `/calls/export`, `/data/calls*`. Menu cible (architecture.md) : groupe **Appels**, première entrée « Appels ».

**Table rase (étape 0).** L'ancienne page n'a servi que d'inventaire (§ 3 et § 4). Aucun bloc, libellé, seuil ni mise en page n'est repris. À l'étape 4, `Calls.vue`, `CallDetails.vue` et `CallDetailPanel.vue` sont supprimés et réécrits ; `CallPlayButtons.vue` reste (utilisé par À vérifier) ; `lib/calls.js` reste (partagé par 8 pages).

Données vérifiées sur la base locale (copie de prod arrêtée au **19/10/2026**, plus 2 appels le 09/11), lecture seule. Jour le plus chargé : **lundi 12/10/2026, 4 823 appels**.

---

## 1. Qui, quand, pour quelle décision

**Qui** : le propriétaire et les responsables du centre d'appels, sur un compte partagé, plusieurs personnes. Les agents n'ont pas accès au panel.

**Quand** : toute la journée, par à-coups courts, presque toujours en arrivant d'ailleurs :
- un client, un partenaire ou une marque se plaint d'un appel : on le retrouve par son numéro, on l'écoute ;
- un appel signalé dans une autre page : Live (appels d'un agent), À vérifier, Alertes agents, Qualité (appels dégradés), Service (appels perdus d'une journée), Blacklist (appels d'un numéro inscrit) ;
- un contrôle ciblé : les appels non décrochés d'un jour, ceux d'un agent, d'une marque, d'une source, les transferts vers Backup, les appels dégradés ;
- une extraction (CSV) pour un partenaire ou la comptabilité.

**Décisions** prises grâce à la page :
- répondre à une réclamation (l'appel a-t-il eu lieu, combien de temps, transféré ou non, combien il a coûté et rapporté) ;
- recadrer un agent (écoute, remarques, qualité audio) ;
- inscrire un appelant à la blacklist ;
- signaler un problème de transfert vers une marque ou de plateforme.

## 2. Questions, dans l'ordre

1. **Où est cet appel ?** Retrouver un appel par son identifiant (panel ou Voxnode), par un numéro (appelant ou appelé), ou par l'heure et les filtres.
2. **Que s'est-il passé ?** Attente, agent, transfert, issue, qui a raccroché ; l'écouter.
3. **Qui appelait, et est-ce qu'il rappelle souvent ?** Ses autres appels, la blacklist.
4. **Combien d'appels correspondent à ce cas, et qu'ont-ils donné ?** Total de la sélection : appels, décrochés, transférés, durées, argent.
5. **Extraire la sélection** (CSV).

La page **ne répond pas** à « comment évolue le service » (Dashboard, Service) : pas de comparaison J-7 dans la liste (§ 7, décision D9).

---

## 3. Inventaire des données de l'ancienne page (rien ne se perd)

Colonne « Nouvelle place » : où la donnée va dans la page neuve (§ 7).

### 3.1 Résumé de la sélection (`GET /data/calls/summary`, `CallController::summary`)

| Donnée | Définition (code) | Affichage actuel | Nouvelle place |
|---|---|---|---|
| Appels | `COUNT(*)` sur les filtres | carte « Appels » | ligne Total, colonne Heure (« 4 823 appels ») |
| Décrochés | `SUM(COALESCE(duration_agent,0) > 0)` | carte + % des appels | ligne Total, colonne Issue, part dessous |
| Non décrochés | `SUM(COALESCE(duration_agent,0) = 0)` | carte + % | infobulle de la cellule Issue du Total (= appels − décrochés) |
| Transférés | `SUM(COALESCE(duration_transfer,0) > 0)` | carte + « % des décrochés » | ligne Total, colonne Transfert (nombre, part des décrochés dessous) |
| Attente avant décroché | moyenne de `GREATEST(0, total − agent − transfert)` sur les décrochés | carte « moyenne » | ligne Total, colonne Attente |
| Durée agent | moyenne de `duration_agent` sur les décrochés | carte | ligne Total, colonne Avec l'agent |
| CA | `SUM(payout)` | carte | ligne Total, colonne CA |
| Bénéfice, reverse | `SUM(payout) − SUM(payout_source)` ; reverse = `SUM(payout_source)` | carte + « reverse X € » | ligne Total, colonnes Bénéfice et Reverse |
| Durée totale moyenne | `AVG(total_duration)` | calculée, **jamais affichée** | ligne Total, colonne Total (colonne facultative) |
| Enregistrés | `SUM(record_agent non vide)` | calculé, **jamais affiché** | écarté : 100 % des décrochés sont enregistrés (vérifié le 12/10 : 0 décroché sans enregistrement) ; le filtre « Avec enregistrement » reste |

### 3.2 Liste (`GET /data/calls`)

| Colonne actuelle | Champ | Nouvelle place |
|---|---|---|
| Date « 12/10/2026 14:05 » | `called_at` (Paris) | colonne Heure (« 14:05 » sur un jour, « lun. 12 oct. 14:05 » sur plusieurs) ; secondes dans la fiche |
| Appelant | `caller` | colonne Appelant, lisible (« 06 00 00 00 01 », « Numéro masqué ») |
| Appelé | `called` | colonne Numéro appelé |
| Provider, Company, Source (pastilles de couleur) | `phonenumbers.provider/company` par `called = phonenumber` (supprimés compris) ; source = `COALESCE(calls.source_id, phonenumbers.source_id)` | Source sous le numéro appelé (`.d`) ; Company et Provider en colonnes facultatives ; les trois dans la fiche |
| Marque + « via Backup » | `brand_name` ; Backup = `duration_transfer > 0` et `RIGHT(brand_phonenumber, 9) = '184131572'` | colonne Marque ; Backup dans la colonne Issue |
| Agent + centre | `agent_name` (« Service 118500 », « Agent IA ») ; centre déduit du nom (`config/callcenters.php`) | colonne Agent, centre dessous |
| Opé. | `carrier` (code → nom, `lib/calls.js`) | sous l'appelant (`.d`) ; colonne facultative Opérateur |
| Durée : totale, ▶ agent, ▶ transfert | `total_duration`, `duration_agent`, `duration_transfer`, `record_agent`, `record_transfer` | colonnes Attente, Avec l'agent ▶, Transfert ▶, Total (facultative) |
| Payout « 13,72 − 3,00 = 10,72 € » | `payout`, `payout_source` | colonnes CA, Bénéfice ; Reverse facultative |
| Qualité « 97 % (4,3) » + plateforme dessous | `audio_quality` (decimal(2,1)), `platform` | colonne Qualité « 4,3 » ; Plateforme en colonne facultative et en filtre |
| Fond rouge si blacklist | `blacklist_id` | mot « Blacklist » (`ui-tag`) sous l'appelant ; plus de fond rouge (rouge = dégradation) |
| Fond de la ligne ouverte / en lecture | état local | supprimé (mémoire « pas de ligne sélectionnée par réflexe ») ; l'icône ❚❚ dans la cellule dit ce qui joue |
| Tri : Date, Marque, Agent, Durée, Payout, Qualité ; sens inversable | `sort`, `dir` | mêmes, plus Attente, Avec l'agent, Transfert, CA, Bénéfice |
| Pagination 50/100/250/500, « Page X sur Y · N appels » | `per_page` (max 1 000), `page` | gardée, total visible (architecture : « pagination côté serveur gardée, avec un total visible ») |

### 3.3 Filtres actuels (tous dans l'adresse, `useFilters`)

| Filtre | Paramètre | Valeurs | Nouvelle place |
|---|---|---|---|
| Période | `period` = today, yesterday, 7d, 30d, month, custom (+ `from`, `to`) | défaut aujourd'hui | choix de période de l'en-tête (§ 7.1) ; anciennes valeurs relues |
| ID d'appel | `call_id` | id du panel ou identifiant Voxnode (avec ou sans `pbx-`) ; ignore la période et les filtres | champ de recherche unique (§ 7.3) |
| N° appelant / N° appelé | `caller`, `called` | `LIKE %…%` | champ de recherche unique (numéro) |
| Source, Provider, Company, Marque, Agent, Opérateur | `source_id`, `provider_id`, `company_id`, `brand_name`, `agent_name`, `carrier` (listes) | multi | pastilles `FilterPills`, ordre du Dashboard (D:54-63) |
| Centre | `center` = madagascar, lamia, maroc, none | un seul | pastille Centre (par nom d'agent, pas `callcenter_id`) |
| Décroché ou non | `outcome` = answered, lost, transferred, to_brand, to_backup | un seul | pastille Issue |
| Durée min / max (s) | `duration_min`, `duration_max` | nombres | pastille Durée (demande C1) |
| Enregistrement | `has_recording=yes` | — | pastille Enregistrement |
| Agent a raccroché / Signalé / Service | `phone_agent_hangup`, `phone_reported_by_agent`, `phone_cant_provide_service` = yes / no | trois listes | une pastille « Remarque de l'agent » (multi : Raccroché par l'agent, Signalé par l'agent, Service impossible à rendre) ; les valeurs `no` restent lues dans l'adresse (décision D7) |
| Plateforme | `platform` = voxnode, selfhosted | un seul | pastille Plateforme |
| Qualité audio | `audio_quality` = degraded (< 3,1), measured, unmeasured | un seul | pastille Qualité audio (Dégradés, Mesurés, Non mesurés) |
| Blacklist | `blacklist_id` = any, none, id | un seul | pastille Blacklist (§ 5, Q-V5) |
| Filtres côté serveur jamais montrés | `q`, `who_hangup`, `has_rating`, `ratings_warning`, `ratings_danger`, `ratings_not_rated`, `ratings_reviewer`, `callcenter_id` | — | gardés côté serveur pour l'adresse ; `q` devient le paramètre de la recherche |
| Bouton « Vider le cache » des filtres | `POST /data/calls/clear-filter-cache` | listes de choix gardées 1 h | supprimé, remplacé par une mise en cache de 10 min (décision D8) |
| Compteur de résultats dans la barre de filtres | `total` | — | ligne Total |

### 3.4 Fiche d'un appel (`GET /data/calls/{id}/detail`, `CallDetailPanel.vue`)

| Partie | Données | Nouvelle place (§ 7.6) |
|---|---|---|
| En-tête | plateforme, pastille Blacklist, date complète avec secondes, « Appel #id », « Voxnode … », « Ouvrir la page » | titre et sous-titre de la fiche ; actions |
| Écoute | `record_agent` (« Conversation avec l'agent »), `record_transfer` (« Transfert vers la marque »), durée, lien vers le fichier, lecteur du navigateur | lignes Avec l'agent et Transfert du Déroulé, avec ▶ (lecteur de la page) et « Fichier » |
| Déroulé | barre colorée attente / agent / transfert ; Attente, Agent, Transfert ; « Raccroché par » (`who_hangup`) ; conversation et mise en attente (`phone_duration_agent`, `phone_duration_pause`) | Déroulé en faits (`dl.facts`), sans la barre (décision D4) |
| Appelant | numéro, copier, opérateur, blacklist (source, note) | partie L'appel ; blacklist lue par numéro (§ 5) |
| Numéro appelé | numéro, source, company, provider | partie L'appel |
| Agent et marque | agent, centre, marque, numéro de la marque | partie L'appel |
| Argent | CA, Reverse, Bénéfice | partie Argent |
| Qualité audio | score ; `call_quality` : pertes reçues, pertes envoyées, gigue médiane / max, aller-retour moyen / max | partie Qualité audio |
| Remarques de l'agent | raccroché + motif, signalé + motif, service impossible + motif, rappel pour une offre | partie Remarques de l'agent |
| Évaluation | note (positive / négative), non notée + raison, évaluateur, avertissement, grave + raison, 7 défauts | partie Évaluation (si présente ; dernière en base : 07/08/2024) |
| SMS | suivi : envoyé ou programmé, ouvert N fois, formulaire rempli, demande à être recontacté (fait), avis (7 cases + texte libre) ; information : envoyé, ouvert | partie SMS (si présente) ; texte du SMS d'information ajouté |
| Appels de ce numéro | total, 15 plus récents (date, agent · marque, ▶, durée), clic : s'ouvre dans la même fenêtre | partie Appels de ce numéro + lien « Tous les appels de ce numéro › » |

### 3.5 Actions

| Action | Aujourd'hui | Nouvelle place |
|---|---|---|
| Écouter la partie agent / transfert depuis la liste | ▶ dans la cellule Durée, lecteur en bas de page | ▶ dans les cellules Avec l'agent et Transfert ; lecteur en bas (`kit/AudioBar`, nouveau) |
| Lecteur : lecture / pause, position, vitesse 1 ; 1,25 ; 1,5 ; 2, passer à l'autre partie, enchaîner agent → transfert, ouvrir la fiche, fermer | barre en bas | gardé tel quel en fonctions, au style du kit ; + touche Espace (D10) |
| Ouvrir la fiche | clic sur la ligne | clic sur la ligne (`.r-link`), fenêtre `DetailDialog` |
| Ouvrir la page de l'appel | lien dans la fiche | gardé (« Ouvrir la page ») + « Copier le lien » |
| Ouvrir un autre appel de l'appelant | dans la même fenêtre | gardé |
| Copier le numéro de l'appelant | icône | gardé |
| Ouvrir le fichier d'enregistrement | lien | gardé (« Fichier ») |
| Exporter CSV | fenêtre, 20 colonnes à cocher, mêmes filtres, période obligatoire | gardé (§ 7.7) ; possible aussi sur une recherche toutes dates ; colonnes ajoutées |
| Trier, paginer, changer le nombre par page | — | gardé |
| Effacer les filtres | « Réinitialiser » | « Effacer les filtres » (FilterPills) |
| Vider le cache des filtres | bouton | supprimé (D8) |

### 3.6 Données en base jamais affichées (relevé du schéma `calls`)

| Champ | Contenu observé (1-19/10) | Décision |
|---|---|---|
| `forced_wait`, `queue_wait` | attente imposée et attente d'un agent, notre serveur seulement (12 822 appels) | **ajouté** au Déroulé (« dont attente imposée », « dont attente d'un agent ») ; Voxnode : Q-V4 |
| `transfer_real_duration` | 4 141 transferts sur 32 245 | à définir (Q-V3) avant affichage |
| `phone_answered_at`, `phone_ended_at` | décroché / fin côté poste agent (41 231) | écarté : l'heure de l'appel et les durées suffisent |
| `phone_expected_min/max_*` | bornes attendues par le poste (41 015) | écarté tant que leur sens n'est pas défini (Q-V6) |
| `info_sms_content` | texte du SMS d'information (4 585, ouverts 3 027) | **ajouté** à la partie SMS |
| `support_sms_content`, `support_sms_emotion`, `support_sms_email`, `support_sms_recontact_at` | aucun depuis le 07/03/2026 | ajoutés à la partie SMS quand présents (vieux appels) |
| `phone_cant_provide_service_data/_sms/_email` | vides | écartés |
| `callback_for_offer_api_response` | réponse technique | écarté (jargon) |
| `ratings_info`, `ratings_review_duration`, `ratings_reviewed_at` | vides depuis 2024 | ajoutés à Évaluation quand présents |
| `call_listened_by`, `individual_search_id`, `package_tracking_id`, `total_duration_displayed`, `ended_at_displayed`, `average_carrier_duration` | vides | écartés |
| `call_quality.codec`, `samples`, `packets_*` | 38 325 lignes | écartés (jargon) ; pertes en % gardées |
| `brand_requests` (par `call_id`) | marque demandée par l'agent pendant l'appel | **ajouté** : « Marque demandée : … » dans L'appel, lien vers la demande |
| `calls.transfer_against_advice`, `transfer_recall_to_brand` (prod, absents en local) | cas d'À vérifier | **ajoutés** aux Remarques (« Transféré contre la suggestion », « Rappel transféré à la marque ») avec lien vers À vérifier |
| `calls.provider_id`, `company_id`, `phonenumber_id`, `callcenter_id`, `agent_id` | colonnes présentes ; le panel ne les utilise pas (glossaire § 0) | non utilisées ; on garde la règle du panel |

---

## 4. Définitions, sources, plausibilité (lues dans le code, vérifiées sur la base)

**Base commune** : table `calls`, tests exclus (`Call` porte une portée globale `is_test = 0`). Heures en heure de Paris. Un appel = une ligne `calls` (les rejets sont dans `disabled_calls`, page Service).

| Chiffre | Définition | Le 12/10/2026 (lundi, jour le plus chargé) | Plausible ? |
|---|---|---|---|
| Appels | lignes `calls` | 4 823 | oui (lundis : 4 591 à 4 833) |
| Décrochés | `duration_agent > 0` | 3 432 (71,2 %) | oui |
| Non décrochés | `COALESCE(duration_agent,0) = 0` | 1 391 (28,8 %) ; durée moyenne 88 s ; CA moyen 0,67 € | oui : un non-décroché rapporte (numéro surtaxé facturé à la durée) ; **à dire en infobulle de CA** |
| Transférés | `duration_transfer > 0` | 2 859 (83,3 % des décrochés) | oui |
| dont Backup | `RIGHT(brand_phonenumber, 9) = '184131572'` | **2 318, soit 81 % des transferts** | **suspect** : stable sur toutes les semaines depuis août et sur les deux plateformes. Expliqué avant affichage (Q-V2) |
| Attente (décrochés) | `GREATEST(0, total − agent − transfert)` | 217 s en moyenne | oui : l'attente imposée Voxnode est d'environ 150 s (Service § 4) |
| Avec l'agent | `duration_agent` (conversation + mises en attente) | 247 s en moyenne | oui |
| Transfert | `duration_transfer` (sonnerie de la marque comprise, à confirmer Q-V3) | 659 s en moyenne | oui |
| Total | `total_duration` | 746 s en moyenne, au plus 1 819 s | oui (plafond vers 30 min) |
| Anomalies | `total < agent + transfert` | 0 | rien à montrer |
| CA | `SUM(payout)` | 27 463 € | oui |
| Reverse | `SUM(payout_source)` (NULL sans source) | 13 829 € | oui |
| Bénéfice | CA − Reverse | 13 635 € | oui |
| Qualité | `AVG(audio_quality)` sur les mesurés ; dégradé `< 3,1` | 4,12 ; 111 dégradés | oui (même règle que Qualité) |
| Numéros masqués | `caller` = `anonymous` ou `+anonymous` | 9 | oui |
| Agents distincts | — | 50 | — |

**Points vérifiés en passant**
- **Blacklist** : `calls.blacklist_id` est vide sur **toutes** les lignes locales (1,8 M), alors que 12 appels d'octobre viennent d'un numéro inscrit aujourd'hui. Le code de voxnode118 le remplit au décroché (Blacklist, plan § 1). D'où Q-V5. En attendant, la fiche lit la blacklist **par le numéro de l'appelant** (comme À vérifier), ce qui est vrai quel que soit `blacklist_id`.
- **Provider, Company** : lus par `phonenumbers.phonenumber = calls.called` (numéros supprimés compris), comme le Dashboard. Même règle gardée.
- **Centre** : par le nom de l'agent (`config/callcenters.php`), jamais `callcenter_id` (obsolète, glossaire § 0). L'export actuel utilise encore `callcenter_id` (colonne « Call center ») : corrigé (§ 7.7).
- **Recherche** : `caller LIKE '%x%'` sur toutes les dates prend 0,6 s (1,8 M lignes) ; le numéro complet (`caller = '+33…'`, index `calls_caller_index`) 0,01 s. Une liste d'un jour : 0,001 s ; le résumé de 30 jours (82 547 appels) : 0,14 s.
- **Listes de choix** : agents distincts sur tout l'historique : 1,15 s (d'où un cache) ; marques : 1 654 noms.

---

## 5. Frictions actuelles (constatées dans le code ou les données)

| # | Friction | Effet |
|---|---|---|
| F1 | La recherche du haut (`/calls?caller=…`) garde la période par défaut **aujourd'hui** | chercher un numéro ne trouve que les appels du jour ; « Tous ses appels » (À vérifier, Blacklist) ne montrerait que le jour |
| F2 | Service envoie `date_from`/`date_to` ; la page ne lit que `period`/`from`/`to` | « Les appels perdus de la journée » montre ceux d'aujourd'hui, pas du jour choisi |
| F3 | Live envoie `call_id` : on arrive sur une liste d'une ligne | un clic de plus pour voir la fiche |
| F4 | Fiche : 15 appels de l'appelant, sans accès aux autres | il faut retaper le numéro |
| F5 | Blacklist par `blacklist_id`, vide partout en local | filtre « Avec blacklist » vide, pastille jamais montrée |
| F6 | 12 colonnes, dont 3 pastilles de couleur par ligne et un calcul « 13,72 − 3,00 = 10,72 € » | ligne chargée, colonne Payout illisible |
| F7 | Résumé en 8 cartes à gros chiffres, séparé du tableau | contraire aux conventions ; chiffres détachés de leurs colonnes |
| F8 | Qualité « 97 % (4,3) » et orange entre 3,1 et 3,6 | échelle en % inventée, seuil différent de la page Qualité (conventions § 8.20) |
| F9 | 21 champs de filtre toujours ouverts, trois listes oui/non pour les remarques | page lourde avant le premier appel |
| F10 | Deux lecteurs : barre de la page + lecteurs du navigateur dans la fiche | deux sons possibles, code pour les couper |
| F11 | Fiche en ancien style (titres en capitales, pas de précédent / suivant) | écouter 20 appels non décrochés = 20 ouvertures / fermetures |
| F12 | Export : période obligatoire, ni CA ni Reverse, centre par `callcenter_id` | export impossible sur une recherche par numéro ; argent absent |
| F13 | Bouton « Vider le cache » | outil de développeur dans l'interface |
| F14 | Ligne ouverte, ligne en lecture et ligne blacklist colorées | trois sens de couleur, dont le rouge |
| F15 | Pas de lien de l'appel vers la journée de l'agent, la marque demandée, À vérifier | parcours cassés |
| F16 | `/data/calls/stats` : aucun appelant | code mort |
| F17 | La page n'est pas au menu | la page la plus visitée n'est atteignable que par la recherche ou par d'autres pages |
| F18 | « Raccroché par : L'appelé » | ambigu : l'agent ou la marque ? (Q-V1) |

---

## 6. Parcours entre pages (d'où on arrive, où on va)

**Entrées, à garder compatibles** (paramètres d'adresse) :

| Depuis | Adresse | Comportement neuf |
|---|---|---|
| Recherche du haut (AppLayout) | `/calls?call_id=123` | la fiche s'ouvre directement, sur la liste de cet appel |
| Recherche du haut | `/calls?caller=612345678` | recherche du numéro, **toutes dates** |
| Live (appels d'un agent) | `/calls?call_id=…` | fiche ouverte directement (F3) |
| Service (appels perdus d'un jour) | `/calls?date_from=J&date_to=J&outcome=lost` | jour J, Issue = Non décrochés (F2) |
| À vérifier, Alertes agents, Qualité (fenêtre des dégradés), Blacklist | `/calls/{id}` | page de l'appel |
| À vérifier, Blacklist (« Tous ses appels ») | `/calls?caller=+33…` | toutes dates |
| Alertes agents (« Ses appels ») | `/calls?agent_name=…` + période | agent et période (demande C3 de ce chantier) |
| Anciens favoris | `period=today|yesterday|7d|30d|month|custom`, `from`, `to` | relus et traduits (§ 7.1) |
| Dashboard (proposé, C7) | filtres du Dashboard + `min_duration=true` | `min_duration` → Durée ≥ 10 s |

Tous les autres paramètres du § 3.3 restent lus tels quels (`outcome`, `center`, `platform`, `has_recording`, `source_id`, `company_id`, `provider_id`, `brand_name`, `agent_name`, `carrier`, `duration_min`, `duration_max`, `audio_quality`, `blacklist_id`, `phone_*`, `sort`, `dir`, `per_page`, `page`, et côté serveur `q`, `who_hangup`, `has_rating`, `ratings_*`, `callcenter_id`).

**Sorties depuis la page** :
- fiche → **Tous les appels de ce numéro ›** (`/calls?q=+33…`, toutes dates) ;
- fiche → **Ses appels de ce jour ›** (agent : `/calls?agent_name=…&from=J&to=J`) ;
- fiche → **La demande de marque ›** (Marques demandées), quand l'appel en a une ;
- fiche → **À vérifier ›**, quand l'appel y figure (cas) ;
- fiche → **Blacklist ›** : la fiche du numéro s'il est inscrit (C9) ;
- fiche → **Ouvrir la page** (`/calls/{id}`) et **Copier le lien**.

Pas de redirection à créer : `/calls`, `/calls/{id}` et `/calls/export` gardent leurs adresses. `GET /data/calls/stats` est supprimé (F16) ; `POST /data/calls/clear-filter-cache` aussi (D8).

---

## 7. Plan de la page neuve

Conventions citées : `docs/refonte/conventions.md` (D = Dashboard, L = Live, Q = Qualité, T = theme.css, numéros de ligne de ce relevé).

Une seule carte : la liste. Pas de bloc de résumé séparé : les totaux vont dans la ligne Total du tableau (architecture.md : « les totaux vont dans la ligne Total du tableau, ou dans le sous-titre du bloc » ; D:361, total en tête).

### 7.1 En-tête (Q1)

- `h1.ui-h1` « Appels », `<Head title="Appels">` (conventions § 1).
- **Période**, collée au titre : `ui-seg` **Jour · Semaine · Mois · Dates**, suivie du choix du mode : `DayStepper` (« Aujourd'hui », « Lundi 12 octobre »), `WeekStepper`, `MonthStepper`, ou deux champs de date. Défaut : Jour, aujourd'hui.
  - Pendant une recherche par numéro, un cinquième état **Toutes les dates** est choisi d'office et visible dans le même `ui-seg` ; un clic sur Jour, Semaine… restreint la recherche. Sans recherche, il n'est pas proposé (sur 1,8 M d'appels, le total serait lent et sans usage).
  - Recherche par identifiant : la période est grisée ; le sous-titre de la liste le dit (§ 7.3).
  - Adresse : `from`, `to` (absents = aujourd'hui), `mode` (day, week, month, range, all). Lus aussi : `period` (today → jour ; yesterday → jour J-1 ; 7d, 30d → Dates ; month → Mois ; custom → Dates) et `date_from`/`date_to` (Service).
- `.ui-head-aside` : bouton `ui-btn` **Exporter** (fenêtre § 7.7).
- **Pas** de « Actualisé il y a » ni de rechargement automatique (D11).

### 7.2 Filtres (Q1, Q4)

`<FilterPills>` sur sa ligne, sous l'en-tête, `:duration="false"` (comme Q:120 : la liste doit montrer tous les appels, même de 3 s).
Pastilles, dans l'ordre du Dashboard (D:54-63) puis celles de la page :
1. Source (groupes) · Provider · Company · Marque (recherche) · Opérateur · **Centre** (Madagascar, Lamia, Maroc, Sans centre ; par nom d'agent) · Agent (recherche) · Plateforme (Notre serveur, Voxnode ; un seul) ;
2. **Issue** (un seul) : Décrochés · Non décrochés · Transférés · Transférés à la marque · Transférés au Backup ;
3. **Durée** : de … à … s (demande C1) ;
4. **Qualité audio** (un seul) : Dégradés · Mesurés · Non mesurés (même règle que Qualité : dégradé < 3,1) ;
5. **Remarque de l'agent** (plusieurs) : Raccroché par l'agent · Signalé par l'agent · Service impossible à rendre ;
6. **Enregistrement** : Avec enregistrement ;
7. **Blacklist** : Appelant inscrit (règle selon Q-V5).

« Effacer les filtres » seulement si un filtre est actif (FilterPills.vue:104). Les filtres n'effacent pas la recherche ni la période.

### 7.3 Liste des appels (Q1, Q2, Q4)

**Barre du bloc** (`.ui-sec`, P1) : pas de titre (la page n'a qu'un bloc : un titre « Appels » répéterait le `h1`, P3). À gauche, **recherche** (`.find` de Live, L:844 ; demande C5) : placeholder « Identifiant ou numéro ». Détection :
- 1 à 9 chiffres sans 0 initial, ou identifiant Voxnode (UUID, `pbx-…`) → `call_id` : un seul appel, toutes dates, sans les autres filtres ; sous-titre `ui-sec-sub` « recherche par identifiant : toutes les dates, sans les filtres » ; s'il est trouvé, sa fiche s'ouvre ;
- sinon → numéro (`q`) : appelant **ou** appelé, normalisé (« 06 12… », « +336… », « 0033… » → `+33…`) ; numéro complet = égalité (0,01 s), partiel = « contient » ; « masqué » trouve les numéros masqués ; période → Toutes les dates (§ 7.1) ;
- Entrée ou 300 ms après la frappe ; Échap vide le champ ; `caller` et `called` de l'adresse remplissent ce champ.
À droite : bouton **Colonnes** avec compteur (D:64-69, D:339-346).

**Tableau** (`ui-card` > `table.ui-table`, cellules `div.v` + `div.d`, D:363). Une ligne = un appel, `.r-link`, clic : la fiche. Colonnes par défaut (12), groupes séparés par `.gs` (D:129) :

| Colonne | `.v` | `.d` (dessous, gris) | Aligné | Tri | Infobulle d'en-tête |
|---|---|---|---|---|---|
| Heure | « 14:05 » ; sur plusieurs jours « lun. 12 oct. 14:05 » (Q:95) | — | gauche | oui (défaut, décroissant) | « Heure de Paris, début de l'appel » |
| Appelant | « 06 00 00 00 01 » / « Numéro masqué » | opérateur ; `ui-tag` « Blacklist » si inscrit | gauche | oui | — |
| Numéro appelé | « 08 93 04 05 44 » | source | gauche | — | « Numéro composé par le client ; sa source » |
| Issue | Non décroché · Décroché · Transféré à la marque · Transféré au Backup | « raccroché par l'agent » si `phone_agent_hangup` | gauche | — | définitions (§ 4) |
| Marque | nom, coupé « … » à une ligne, nom entier en infobulle | — | gauche | oui | « Marque demandée par le client (choisie par l'agent) » |
| Agent | « dedi011 », « Service 118500 », « Agent IA » | centre | gauche | oui | — |
| ‖ Attente | « 3:37 » | — | droite | oui | « Avant le décroché, accueil et attente imposée compris ; tout l'appel s'il n'est pas décroché » |
| Avec l'agent | ▶ « 4:07 » (▶ si enregistré, ❚❚ en lecture) | — | droite | oui | « Temps avec l'agent, mises en attente comprises » |
| Transfert | ▶ « 10:59 » | — | droite | oui | « Temps après le transfert, sonnerie de la marque comprise » (Q-V3) |
| ‖ CA | « 13,72 € » | — | droite | oui | « Ce que l'appel nous rapporte ; un appel non décroché rapporte aussi » |
| Bénéfice | « 10,72 € » (`td.strong`, D) | — | droite | oui | « CA moins le reverse de la source » |
| ‖ Qualité | « 4,3 » ; `ui-neg` si < 3,1 | — | droite | oui | « Score audio du poste de l'agent, de 1 à 5 ; dégradé sous 3,1 » (Q) |

Colonnes facultatives, insérées à leur place (D:125-136), état dans l'adresse (`cols`) : **Total** (durée, après Transfert), **Reverse** (avant Bénéfice), **Company**, **Provider** (après Numéro appelé), **Opérateur** (colonne, retiré du `.d` quand elle est affichée), **Plateforme** (`ui-pf` + nom, L:908), **Identifiant** (n° du panel).

**Formats** : durées en m:ss, h:mm:ss au-delà d'une heure (`clock` de Live, L:31-37) ; « — » pour une partie qui n'a pas eu lieu (pas d'agent, pas de transfert) ; montants de l'appel à 2 décimales (D:19-20 pour les montants par appel), 0 en gris (T8) ; score à **1 décimale**, précision stockée (`decimal(2,1)`), comme la liste des dégradés de Q:95.

**Ligne Total** `.r-total`, en tête (D:361), mêmes filtres que la liste, toutes pages confondues :
- Heure : « Total », sous-ligne « 4 823 appels » ;
- Issue : « 3 432 décrochés », `.d` « 71,2 % » ; infobulle « 1 391 non décrochés · 2 859 transférés, dont 2 318 au Backup » ;
- Attente : moyenne sur les décrochés ; Avec l'agent : moyenne sur les décrochés ; Transfert : « 2 859 » transférés, `.d` « 83,3 % des décrochés » ; Total : moyenne ; l'infobulle de chaque moyenne dit sa base ;
- CA, Reverse, Bénéfice : sommes, sans décimale (D:19) ;
- Qualité : moyenne des mesurés à 2 décimales (Q:78), `.d` « 111 dégradés » ;
- les autres cellules vides.
- Pas d'écart ni de valeur comparée (D9).

**Pied** : « 1–50 sur 4 823 » · flèches page précédente / suivante · « 50 par page » (50, 100, 250, 500).

**États** :
- premier chargement : 10 lignes `div.ui-sk` (D:357) ; rechargement : `.ui-dim` sur la carte (D:349) ;
- vide : « Aucun appel avec ces filtres. » (D:358) ; jour sans appel et sans filtre : « Aucun appel ce jour. » ; identifiant introuvable : « Aucun appel avec cet identifiant. » ; numéro introuvable : « Aucun appel de ou vers ce numéro. » ;
- erreur : « Impossible de lire les appels. Erreur : … » (L:753) ;
- petit écran : le tableau défile dans sa carte (T:149-155), colonne Heure figée (`pin`).

### 7.4 Lecteur (Q2)

Nouveau composant générique `kit/AudioBar.vue` (barre fixée en bas, sans dépendance à la page) : une seule source de son pour la page et la fiche (F10).
- Gauche : lecture / pause ; « 06 00 00 00 01 · dedi011 », dessous « lun. 12 oct. 14:05 · avec l'agent » (ou « · transfert ») ;
- centre : position, temps écoulé / durée ;
- droite : « Transfert » / « Avec l'agent » (passer à l'autre partie, si elle existe), vitesse « 1× · 1,25× · 1,5× · 2× », « Fiche », fermer.
- La partie agent finie, le transfert suit s'il est enregistré (comme aujourd'hui).
- Espace : lecture / pause quand aucun champ n'a le focus (D10).
- Erreur : « Impossible de lire l'enregistrement. »
- La barre passe devant le voile d'une fenêtre ouverte et reste cliquable.

### 7.5 Ouverture de la fiche

- Depuis la liste : fenêtre `DetailDialog` (conventions § 5). La ligne ne reste pas marquée.
- **Précédent / suivant** dans la fiche (`ui-btn icon` ‹ ›, dans le slot `actions`) et touches ← → : l'appel précédent ou suivant de la page en cours (F11). « 3 sur 50 » en infobulle des flèches.
- `/calls/{id}` : la même fiche en pleine page, `h1` « Appel du lundi 12 octobre, 14:05:32 », lien « ‹ Appels » qui revient à la liste d'où l'on vient (historique), sinon `/calls`.

### 7.6 Fiche d'un appel (Q2, Q3)

Composant unique `components/calls/CallSheet.vue` (fenêtre et page). Sections avec `h4.ui-dlg-h4` (P2), faits en `dl.facts` (L:1075 ; demande C5), « — » si absent.

**Titre** : « Appel du lundi 12 octobre, 14:05:32 ». **Sous-titre** : « n° 1749830 · Voxnode 2b85fe0f-6188-4e5a-a44a-d105a2170bb3 · Notre serveur » (identifiant Voxnode coupé avec « … », entier en infobulle et copiable). **Actions** : ‹ › · Copier le lien · Ouvrir la page (fenêtre seulement).

1. **Déroulé** (Q2)
   - Issue : « Transféré au Backup » (mêmes mots que la colonne) ;
   - Attente : « 3:37 » ; notre serveur : « dont attente imposée 2:30 · attente d'un agent 1:07 » (`forced_wait`, `queue_wait`) ;
   - Avec l'agent : « 4:07 » ▶ · Fichier ; dessous « conversation 2:57 · mise en attente 1:10 » (`phone_duration_agent`, `phone_duration_pause`) ;
   - Transfert : « 10:59 » ▶ · Fichier ; numéro de la marque ; (conversation avec la marque selon Q-V3) ;
   - Total : « 29:58 » ;
   - Raccroché par : « le client » / « l'agent » / « la marque » / « inconnu » (selon Q-V1) ;
   - non décroché : « Pas d'enregistrement : aucun agent n'a décroché. »
2. **L'appel** (Q3)
   - Appelant : « 06 00 00 00 01 » (copier) · opérateur ; si inscrit à la blacklist : « Inscrit à la blacklist depuis le 08/10/2026 · source · note » + « Blacklist › » (C9) ;
   - Numéro appelé : « 08 93 04 05 44 » · source · company · provider ;
   - Agent : « dedi011 · Madagascar » + « Ses appels de ce jour › » ;
   - Marque : « Blablacar » · numéro de la marque ; « Marque demandée : … (en attente / liée / créée / ignorée) » + lien, si `brand_requests` en a une pour cet appel ;
   - Plateforme : `ui-pf` + « Notre serveur » / « Voxnode ».
3. **Argent** : CA · Reverse · Bénéfice, 2 décimales ; Reverse « — » si l'appel n'a pas de source.
4. **Qualité audio** (si mesurée ou si `call_quality` existe) : score « 4,3 » (« dégradé » en `ui-neg` sous 3,1) ; pertes reçues, pertes envoyées (%), gigue médiane / la plus forte, aller-retour moyen / le plus long (ms).
5. **Remarques de l'agent** (si au moins une) : raccroché par l'agent + motif ; signalé par l'agent + motif ; service impossible à rendre + motif ; rappel pour une offre ; transféré contre la suggestion ; rappel transféré à la marque (prod) ; lien « À vérifier › ».
6. **Évaluation** (si présente) : positive / négative / non notée + raison ; par ; avertissement ; grave + raison ; défauts relevés ; (ajoutés si présents : commentaire `ratings_info`, date).
7. **SMS** (si présent) : SMS d'information : envoyé, ouvert N fois, **texte** ; SMS de suivi : envoyé ou programmé, ouvert N fois, formulaire rempli, avis, texte libre, demande à être recontacté (fait le …), e-mail laissé.
8. **Appels de ce numéro** (Q3) : sous-titre « 13 appels, toutes dates » ; tableau collé aux bords (D:476) : Date (« lun. 12 oct. 14:05 »), Issue, Marque, Agent, Avec l'agent ▶ ; les 15 plus récents ; clic : ouvre cet appel dans la même fenêtre ; lien `.ui-more` « Tous les appels de ce numéro › » (F4). « Premier appel de ce numéro. » s'il n'y en a pas d'autre. Numéro masqué : section absente.

États de la fiche : chargement (`ui-sk`, DetailDialog.vue:52), erreur « Impossible de lire l'appel. Erreur : … », appel introuvable (404) « Cet appel n'existe pas ou a été supprimé. ».

### 7.7 Export (Q5)

Fenêtre `DetailDialog` `fit`, titre « Exporter les appels », sous-titre « 4 823 appels · lundi 12 octobre · 3 filtres » (ce qui sera exporté). Colonnes à cocher, toutes cochées, mémorisées dans le navigateur (préférence de confort, `localStorage` protégé) : les 20 actuelles + **Identifiant**, **Issue**, **CA**, **Reverse**, **Bénéfice** ; « Call center » devient **Centre** (par nom d'agent). Bouton « Exporter (CSV) ». Possible sur une recherche toutes dates (la validation `date_from`/`date_to` obligatoire est levée quand une recherche est active). Séparateur `;`, BOM UTF-8 (Excel), inchangés.

### 7.8 Décisions (forme et métier), avec leur raison

- **D1. Une seule recherche** (identifiant ou numéro, appelant ou appelé) au lieu de trois champs : les numéros appelés sont nos 08…, les appelants des numéros de clients ; chercher dans les deux ne mélange rien et évite de choisir le bon champ.
- **D2. Une recherche par numéro porte sur toutes les dates** (F1) : on cherche un numéro pour retrouver ses appels, quelle que soit leur date ; la période reste modifiable.
- **D3. Totaux dans la ligne Total** au lieu de cartes (F7, architecture).
- **D4. Pas de barre colorée dans le Déroulé** : elle redit les quatre durées écrites juste à côté (« pas de graphique décoratif », « pas de barres à la place des chiffres »).
- **D5. Plus de pourcentage pour le score** ni d'orange entre 3,1 et 3,6 : seule la règle de la page Qualité (dégradé < 3,1) existe ; le reste serait un seuil inventé (F8).
- **D6. Mot « Backup »** pour le service interne : c'est le mot des gérants (glossaire « Vocabulaire des gérants ») et de l'ancien filtre ; Live dit « service interne » : à harmoniser (C8).
- **D7. Remarques de l'agent en une pastille, sans les choix « non »** : « l'agent n'a pas raccroché » = tous les appels moins les autres, ce n'est pas un cas qu'on cherche ; ces valeurs restent lues dans l'adresse. **À trancher en revue** (règle « garder les filtres »).
- **D8. Pas de bouton « Vider le cache »** : les listes de choix sont gardées 10 min au lieu d'1 h ; un nouvel agent ou une nouvelle marque apparaît dans les 10 min, sans geste. Même cache que celui des options du Dashboard si les listes sont identiques.
- **D9. Pas de comparaison dans la liste** : la page sert à retrouver et à écouter ; l'évolution est la question du Dashboard et de Service. Les parts (décrochés, transférés) suffisent à juger un total de sélection.
- **D10. Raccourcis** : Espace (lecture), ← → (appel précédent / suivant dans la fiche), Échap (fermer). Rien d'autre.
- **D11. Pas de rechargement automatique** : des lignes qui bougent pendant qu'on écoute ou qu'on clique gênent plus qu'elles n'aident ; on recharge en changeant de période ou de page.
- **D12. Blacklist lue par le numéro de l'appelant**, pas par `blacklist_id` (vide en local, F5), en attendant Q-V5 : c'est ce que fait déjà À vérifier, et c'est vrai quelle que soit la date d'inscription.
- **D13. Fiche en fenêtre depuis la liste, page pour les liens** : la fenêtre garde la liste et le lecteur ; la page sert aux liens partagés et aux autres pages.

### 7.9 Écarté

Rechargement automatique (D11) ; barre du déroulé (D4) ; codec et paquets de `call_quality` (jargon) ; `phone_answered_at`, `phone_ended_at` (redondants) ; appels rejetés de l'appelant (`disabled_calls` : page Service et fiche Blacklist) ; comparaison J-7 (D9) ; colonne « Appels de ce numéro » dans la liste (un comptage par ligne, coûteux, et dans la fiche) ; filtres d'évaluation (abandonnée depuis 2024, gardés dans l'adresse).

---

## 8. Prototype (étape 3) : cas à montrer

Données réelles de la base locale : lundi 12/10/2026 (4 823 appels, page de 50 ; total complet) ; marque la plus longue (« Vitalaire - Oxygénothérapie, Pression Positive Continue, Ventilation assistée », 80 signes) ; agent « +33118500999@… » (« Service 118500 ») ; numéro masqué ; appel transféré au Backup ; appel non décroché ; appel notre serveur avec attente imposée ; appelant avec 13 appels ; appelant inscrit à la blacklist (+33600000002) ; vieil appel avec évaluation et SMS de suivi (2024) ; recherche par identifiant introuvable ; jour vide (dimanche 18/10 : 65 appels ; aujourd'hui : aucun) ; erreur ; lecteur en lecture ; fiche ouverte ; export ; Colonnes ouvert ; 1440, 1280, téléphone ; clair et sombre.

---

## 9. Demandes à voxnode118

- **Q-V1. Issue et « qui a raccroché ».** La règle exacte de l'issue d'un appel dans Live (`transferred_brand`, `transferred_internal`, `caller_hangup`, `agent_hangup`, `with_agent`, `not_answered`), écrite avec les colonnes de `calls`, pour que la liste et Live disent la même chose. Sens de `who_hangup` (`caller`, `callee`, `undefined`, `call rejected`, vide) sur chaque plateforme : `callee` = l'agent, la marque ou le dernier appelé ?
- **Q-V2. Backup = 81 % des transferts.** Le 12/10, 2 318 transferts sur 2 859 ont `brand_phonenumber = +33184131572`, sur les deux plateformes, chaque semaine depuis août. Est-ce que tous ces appels sont des transferts vers la marque passés par le service interne (alors « Transféré au Backup » est faux), ou des transferts qui n'ont pas abouti chez la marque ? Quelle colonne dit qu'un transfert a atteint la marque ?
- **Q-V3. `transfer_real_duration`.** Définition (conversation avec la marque après son décroché ?), plateformes, depuis quand (4 141 transferts sur 32 245 du 1er au 19/10). Confirmer que `duration_transfer` comprend la sonnerie de la marque.
- **Q-V4. Attente imposée et attente d'un agent chez Voxnode.** `forced_wait` et `queue_wait` ne sont remplis que pour notre serveur. Service mesure le moment de perte chez Voxnode depuis le 9/11 (à 10 s près) : ces valeurs peuvent-elles être écrites dans `calls` pour Voxnode aussi ?
- **Q-V5. `calls.blacklist_id`.** Vide sur toutes les lignes de la copie locale. Est-il rempli en prod au décroché, depuis quand ? (même question que le chantier Blacklist, Q3.)
- **Q-V6. `phone_expected_min/max_duration_*`.** Que représentent ces bornes ? Utiles pour juger un appel ?
- **Q-V7. Déroulé détaillé d'un appel** (notre serveur exact, Voxnode à 10 s) : un point d'API par appel qui donne les étapes dans l'ordre (accueil, attente imposée, file, sonneries d'agents sans réponse avec l'agent et la durée, décroché, mises en attente, transfert : sonnerie de la marque, décroché de la marque, fin, qui raccroche). C'est la meilleure réponse à « que s'est-il passé ? » ; sans lui, la fiche montre les durées du § 7.6.
- **Q-V8. Alertes agents liées à un appel** : les événements de `presence_events` rattachés à un appel (sonnerie manquée, raccroché…) peuvent-ils être lus par identifiant d'appel, pour les montrer dans la fiche ?
- **Q-V9. Volumes de prod** : jour le plus chargé des 30 derniers jours, pour le prototype (la copie locale s'arrête au 19/10).
- **Q-V10. Délai du reverse (`payout_source`)** (revue de la page réelle, A6). Qui l'écrit, à quel moment après l'appel, pour quelles sources ? Copie locale : Franck, Mehdi, Mehdi 2 vides dans les 45 dernières minutes ; Interne vide sur des journées entières (17 et 19/10) puis rempli (16/10), alors que `sources.payout_call` et `payout_minute` sont vides pour Interne et 118500. Il faut une règle sûre pour dire « reverse pas encore calculé » (Bénéfice « — », appel hors du total) au lieu de « source sans reverse ».
- **Q-V11. Ce que couvre l'attente hors attente imposée et file** (A11). Notre serveur : `total − agent − transfert` dépasse `forced_wait + queue_wait` (n° 1783520 : 102 s contre 82 + 0). Les 20 s restantes sont-elles l'accueil (message d'annonce) ? La fiche les écrit « reste 0:20 » en attendant le mot juste.
- **Q-V12. Durée totale écrite après la fin de l'appel** (A1). Combien de temps après la fin `total_duration` est-il écrit, sur chaque plateforme ? La page classe « En cours » un appel à 0 s décroché, ou commencé il y a moins de 30 min ; si l'écriture peut tarder plus de 30 min pour un appel non décroché, le dire. **Mis à jour (revue tour 2, O1)** : la borne de 30 min vaut maintenant aussi pour les décrochés (vu en base : 33 appels décrochés du 26/01/2026 et 8 du 15/03/2025 sont restés à 0 s de durée totale pour toujours) ; au-delà, l'appel prend le résultat de ses durées et « total non reçu ». Confirmer qu'un appel de prod peut rester sans durée totale, et pourquoi. **Mis à jour (revue de la page réelle, tour 3, O1/O2)** : un tel appel avec `phone_answered_at` rempli est compté **décroché** même sans durée avec l'agent (V1 : décroché = `phone_answered_at`) ; 19/10 : 2 467 décrochés + 1 034 non décrochés. Confirmer que `phone_answered_at` n'est jamais rempli pour un appel que personne n'a décroché.
- **Q-V13. Transferts d'appelants masqués** (revue tour 2, O3). Octobre : 115 transferts d'appelants masqués (91 au Backup, 24 vers d'autres numéros), tous de 70 à 83 s (moyenne 78 s, contre 457 s pour les autres transferts à la marque), sur notre serveur, sans aucun enregistrement de transfert ni nom de marque ; numéros composés parfois incomplets (« +331044 »). Que se passe-t-il : message diffusé au client, refus de la marque, transfert qui n'aboutit pas ? Selon la réponse, le résultat « Transféré » sera renommé pour ces appels. En attendant, la page montre le numéro composé dans la case Marque quand le nom manque.
- **Q-V15. Décroché sans nom d'agent** (finition 3, O1). 533 appels de la base ont `phone_answered_at` rempli et `agent_name` vide (20 avec une durée avec l'agent), du 13/03/2024 au 19/10/2026 ; 62 le 19/05/2025, 16 le 19/10/2026 ; 525 sur Voxnode, 8 sur notre serveur. Est-ce une perte d'écriture (fin de la copie, appel repris par un autre poste) ou un cas réel (décroché par un poste sans agent connecté) ? La page écrit « Nom non reçu » en gris (infobulle « Nom de l'agent non enregistré par la plateforme ») dans la liste, la fiche et « Appels de ce numéro ».
- **Q-V16. Appels de test dans la base** (finition 3, O7 ; finition 2, N6). 1867575 et 1868359 (09/11, appelant 09 00 00 00 01) : « Non décroché » avec l'agent dedi011 et un enregistrement agent, sans durée avec l'agent. Peut-on les marquer ou les écarter (ils apparaissent dans la liste et dans « Appels de ce numéro ») ? La page montre ce qui est en base, sans le corriger.
- **Q-V14. Enregistrement de la partie agent** (revue tour 2, N5, O4). N° 1788317 : `duration_agent` 142 s, `phone_duration_agent` 64 s, `phone_duration_pause` 76 s, fichier `record_agent` de 1:05. Confirmer que le fichier ne contient jamais les mises en attente (notre serveur et Voxnode). La page l'écrit dans le lecteur (« avec l'agent, sans la mise en attente ») et dans l'infobulle d'Avec l'agent.

## 10. Demandes au coordinateur

- **C1. FilterPills** (fichier du kit) : un type de pastille « plage de nombres » (deux champs, unité s) pour Durée ; libellé actif « 10 s et plus », « de 30 à 120 s ». Sans lui, la page garde `duration_min`/`duration_max` dans l'adresse sans pastille, ce qui perd un filtre.
- **C2. `config/ui.php`** : ajouter `Calls` et `CallDetails` aux pages refaites (thème sombre), à l'étape 4.
- **C3. `AppLayout.vue`** : entrée « Appels » (`/calls`) en tête du groupe Appels. La recherche du haut peut rester telle quelle (la page lit `call_id` et `caller`) ; si elle change, envoyer le numéro en `q`.
- **C4. `theme.css`** : rien d'obligatoire ; le lecteur `kit/AudioBar.vue` aura ses styles propres sur les variables du thème. Si un jeton manque (fond de barre fixe, ombre haute), je le demanderai ici.
- **C5. `theme.css`** : partager `.find` (recherche de Live) et `dl.facts` (faits de la fenêtre agent de Live), aujourd'hui propres à Live.vue ; Appels, Blacklist et À vérifier en ont besoin.
- **C6. Fiche partagée** : À vérifier (fenêtre d'un appel), Qualité (`DegradedCallsDialog`), Alertes agents et Blacklist ouvrent chacune leur propre détail d'appel ou un nouvel onglet. Proposer qu'elles utilisent `components/calls/CallSheet.vue` et `kit/AudioBar.vue` une fois livrés (un seul lecteur, une seule fiche).
- **C7. Dashboard** : liens vers Appels avec les mêmes filtres (jour du tableau, source, company, marque) ; son filtre Centre utilise `callcenter_id` (obsolète), Appels utilise `center` (nom d'agent) : à aligner à l'harmonisation.
- **C8. Vocabulaire** : « Backup » (gérants, ancienne page Appels) ou « service interne » (Live) : un seul mot pour tout le panel.
- **C9. Blacklist** : depuis la fiche d'un appel, « Inscrire à la blacklist » (numéro prérempli) et « Blacklist › » vers la fiche du numéro : adresse à fixer avec ce chantier (ex. `/blacklists?q=+33…`).
- **C10. Service** : son lien « Les appels perdus de la journée » peut garder `date_from`/`date_to` (relus) ; rien à changer.
- **C11. Glossaire** (`resources/assistant/glossaire.md`) : à l'étape 4, ajouter l'issue d'un appel, la recherche par numéro et la règle blacklist par appelant.

## Note du coordinateur (nuit du 1er au 2/12)
- Ne contacte jamais voxnode118. Les questions de fonctionnement lui sont posées par le coordinateur, regroupées, et ses réponses seront reportées ici.
- Volumes et plausibilité (données récentes de prod) : lis la copie locale `p118` en lecture seule, en passant DB_DATABASE=p118 en variable d'environnement de la commande seulement (jamais dans .env). Elle contient des numéros d'appelants : n'en recopie aucun dans un fichier.

## Réponses de voxnode118 (fonctionnement, vérifié dans le code et en prod ; reportées par le coordinateur)

### V1. Issue d'un appel
**Règle de Live** (SupervisorController::outcome). La première condition vraie l'emporte, avec n = chiffres de brand_phonenumber :
1. phone_answered_at nul → non décroché ;
2. phone_ended_at nul → avec l'agent ;
3. phone_agent_hangup = 1 → raccroché par l'agent ;
4. brand_name vide et n vide → fini sans transfert ;
5. n finit par 184131572 → service interne (Backup) ;
6. sinon → transféré à la marque.

- « caller_hangup » ne prouve pas que le client a raccroché : libellé « Fini sans transfert » (avec l'agent).
- **Défaut connu** : un appel où l'agent a seulement *ouvert* une fiche de marque (brand_name rempli, brand_phonenumber vide, duration_transfer = 0) tombe en « transféré à la marque ». Le 30/11, cela concerne 193 appels chez nous et 73 chez Voxnode.
  - **Décision du coordinateur** : la page Appels compte « transféré à la marque » seulement si brand_phonenumber est rempli. L'écart avec Live est noté pour la passe d'harmonisation (Live sera aligné). Raison : un chiffre faux ne se reproduit pas pour rester cohérent.
- Décroché = phone_answered_at (comme Live).
- Plateforme : Voxnode = platform NULL ; notre serveur = selfhosted.

**who_hangup**
- Notre serveur : caller = le client ; callee = l'autre côté (l'agent avant le transfert, la marque après, ou l'agent IA) ; vide = le serveur (limite de 29 min 58).
- Voxnode : valeur recopiée de leur API. « undefined » (vers 1 770 s) et « call rejected » n'existent que chez eux, sens non vérifié : les afficher tels quels, sans les interpréter.

### V2. +33184131572 = service interne « Backup »
C'est un faux service, sans sortie vers la marque : il joue une boucle jusqu'au raccroché ou jusqu'à 29 min 58.
- **81 % est la politique voulue.** Le softphone conseille Backup au premier appel ; la vraie marque si never_backup, sur la ligne 118500, ou si le client rappelle sous 48 h. « Transféré au Backup » est juste.
- Chez nous, un transfert qui échoue (trunk refusé, numéro non attribué, marque qui ne répond pas en 20 s) finit aussi au service interne.
- **Marque réellement atteinte** :
  - notre serveur : n ne finit pas par 184131572 et duration_transfer > 0 ;
  - Voxnode : aucune colonne sûre, meilleure indication transfer_real_duration > 0.
- Service interne avec transfer_against_advice = 1 ou transfer_recall_to_brand = 1 : l'agent avait choisi la marque, mais l'appel a fini au service interne. À montrer dans la fiche.

### V3. Durées de transfert
- **transfer_real_duration** est écrit par 118dash (BrandCheckController::measure), d'après la taille du mp3 : 0 si 403 ou 404, **65535 = illisible**, NULL = pas mesuré. Il n'existe que pour les transferts Voxnode vers une marque. **Traiter 65535 comme « non mesuré ».**
- **duration_transfer** :
  - notre serveur, vers une marque : depuis le décroché de la marque ;
  - notre serveur, vers le service interne : depuis la demande de transfert ;
  - Voxnode : comprend une attente avant la mise en relation, environ 75 s de plus en moyenne.

### V6. phone_expected_min/max_duration_*
Ce sont des fourchettes affichées à l'agent pendant l'appel, uniquement pour colorer ses chronomètres. Elles ne mesurent rien. Si on les affiche : « durée conseillée à l'agent », sans jugement de l'appel.


## 11. Après la revue du plan (tour 1) et les réponses de voxnode118

Ce paragraphe remplace les points du § 7 qu'il cite. Raisons de chaque choix : `revues.md`, « Revue du plan ».

### 11.1 Résultat d'un appel (§ 7.3, Q-V1, Q-V2 : V1, V2 reçus)
- Colonne et pastille **« Résultat »** (O13), plus « Issue ».
- Valeurs, règle du glossaire (`CallController::outcome`, la même pour la liste, la fiche et l'export) :
  - **Non décroché** : `duration_agent` nul ou 0 ;
  - **Transféré, au Backup** : `duration_transfer > 0` et `brand_phonenumber` finit par 184131572 ;
  - **Transféré, à la marque** : `duration_transfer > 0` et `brand_phonenumber` rempli (décision du coordinateur, V1 : jamais sur le seul `brand_name`) ;
  - **Décroché, sans transfert** : le reste.
- Dans la liste, sur deux lignes pour tenir dans la largeur : `.v` « Transféré », `.d` « au Backup » / « à la marque » ; « Décroché » / « sans transfert ». « Raccroché par l'agent » en `.d` d'un décroché sans transfert, en infobulle sinon.
- « Transféré au Backup » est **gardé** (O1 rejetée) : V2 confirme que le +33184131572 est un faux service sans sortie vers la marque, et que 81 % est la politique voulue (Backup conseillé au premier appel).
- `decroché = duration_agent > 0` reste la règle (glossaire). Live lit `phone_answered_at` : le 12/10, les deux règles donnent 3 432 décrochés (2 appels changent de camp dans chaque sens).

### 11.2 Recherche (§ 7.3, O2/D1 bloquantes, O8, O11)
- Place : **en tête de la rangée des filtres**, avant les pastilles ; curseur dedans à l'arrivée sans recherche ni filtre (écran large) ; raccourci « / ».
- Identifiant : `#123`, `n° 123`, 1 à **8** chiffres sans 0 initial (les n° du panel ont 7 chiffres, au plus 1 950 951 en prod), UUID ou `pbx-…`. La fiche s'ouvre ; la liste passe au **jour de cet appel**, avec les filtres (plus d'état « sans les filtres »). Inconnu : « Aucun appel n° X. » ; identifiant Voxnode inconnu : « appel en cours ou pas encore enregistré, réessayez à la fin de l'appel » (O15).
- **9 chiffres = un numéro** (format national sans 0). Numéro complet → égalité exacte : si c'est un de nos numéros (`phonenumbers`, supprimés compris) → numéro appelé, **dans la période en cours** (O8) ; sinon → appelant, **toutes les dates**. « masqué » → numéros masqués. Partiel : 4 chiffres tapés au moins, « contient » sur appelant ou appelé, toutes dates, sur Entrée seulement.
- Départ automatique 400 ms après la frappe d'un numéro complet ou d'un UUID ; le reste sur Entrée.
- Sous-titre du bloc : ce qui est cherché et la période (« appelant 06 12 34 56 78 · toutes les dates »). Effacer la recherche rend la période d'avant.
- Recherche du haut (AppLayout, fichier du coordinateur) : elle envoie encore `call_id` pour 1 à 9 chiffres ; la page traduit `call_id` à 9 chiffres en numéro (demande C12).

### 11.3 Période (§ 7.1, D4)
- `ui-seg` stable : **Jour · Semaine · Mois · Dates · Toutes** ; « Toutes » est grisé sans recherche (infobulle « Avec une recherche par numéro seulement »).
- Paramètres comme Service : `period` (day, week, month, range, all), `date`, `week`, `month`, `from`, `to`. Anciennes adresses traduites au chargement : `period=today|yesterday|7d|30d|month|custom`, `from`/`to`, `date_from`/`date_to`, `caller`, `called`, `call_id`, `blacklist_id`, `phone_*=yes`, `min_duration`. `time_from`/`time_to` (Service) gardés, dits dans le sous-titre, avec « Toute la journée » pour les retirer.
- Dates : `kit/RangeStepper.vue` (nouveau, même hauteur que les autres steppers), pas de champs de date nus.

### 11.4 Filtres (§ 7.2, D9, O7)
- Sur la rangée, par fréquence : Résultat, Agent, Marque, Source, Centre, Qualité audio, Durée (`kit/RangePill.vue`, nouveau, en attendant C1), puis « Plus de filtres » (compteur des filtres actifs cachés) : Provider, Company, Opérateur, Plateforme, Remarque de l'agent, Enregistrement, Blacklist. Un filtre caché actif reste visible.
- Résultat : « Décrochés, transférés compris » (D15), Non décrochés, Transférés, Transférés à la marque, Transférés au Backup.
- **Blacklist, une seule règle : le numéro de l'appelant** est dans la table `blacklist` (tag de la liste, filtre, fiche, export). `calls.blacklist_id` est vide sur toutes les lignes, en local (1,8 M) comme dans la copie de prod `p118` (191 451 appels du 05/10 au 30/11). Pastille : Appelant inscrit / non inscrit. Un numéro précis : par la recherche. Ancien `blacklist_id=<id>` : traduit en « inscrit ».
- Valeurs « non » des remarques (`phone_*=no`) : abandonnées (aucune page ne les produit, vérifié dans le code ; décision D7 gardée).

### 11.5 Liste (§ 7.3, D3, D2, O9, D10, D14, D16, D18)
- **Budget de largeur mesuré** (`table.scrollWidth`, jour le plus chargé et mois d'octobre) : 1 176 px à 1440 (place : 1 176), 1 032 px à 1280 (place : 1 032). Pour y tenir : tableau `dense` (retraits du kit), Marque coupée à 115 px (78 sous 1 320 px), Agent à 110 (72), Résultat sur deux lignes, date « 12 oct. 14:05 » sur plusieurs jours.
- Colonnes par défaut (10) : Heure · Appelant · Numéro appelé · Résultat · Marque · Agent | Attente · Avec l'agent · Transfert | Bénéfice. Facultatives : Company, Provider, Opérateur, Plateforme, Total, CA, Reverse, **Qualité** (affichée d'office quand le filtre Qualité audio est actif), N°. Avec des facultatives, le tableau peut défiler dans sa carte.
- Ligne Total, une unité par colonne : Heure « Total / 4 823 appels » ; Résultat « 1 391 / non décrochés · 28,8 % » (O3 : en clair) ; Attente « 3:37 / moy. décrochés » ; Avec l'agent « 4:07 / moy. » ; Transfert « 10:59 / 2 859 · 83,3 % » (moyenne des transférés ; nombre et part des décrochés ; infobulle : dont N au Backup) ; Total « moy. » ; CA, Reverse, Bénéfice : sommes sans décimale ; Qualité « 4,12 / 111 dégradés ». Chaque infobulle dit la base.
- Montants : 2 décimales sur une ligne (montant d'un appel, comme le ratio par appel du Dashboard), 0 au total. Négatif avec le signe « − ». Un appel non décroché a souvent un bénéfice négatif (le 12/10 : 1 251 sur 1 391 ; CA 934 €, reverse 3 722 €) : c'est la donnée, montrée telle quelle.
- Qualité : 1 décimale sur une ligne (précision stockée), 2 au total (moyenne, comme la page Qualité).
- Heure : vrai lien `<a href="/calls/{id}">` ; clic simple : la fiche ; Cmd, Ctrl ou clic du milieu : nouvel onglet. ▶ : bouton de 18 px dans une case de 19, `aria-label`, ne propage pas le clic.
- Pied : « 1–50 », flèches, 50 · 100 · 250 · 500 par page ; le total n'est que dans la ligne Total (D14).
- Vides : un texte par mode (« Aucun appel aujourd'hui. », « … cette semaine. », etc.), lien « Effacer les filtres » si un filtre est actif.
- Téléphone : colonne Heure figée, l'appelant dessous ; colonne Appelant retirée.

### 11.6 Rechargement (§ 7.1, O4/D8)
- D11 gardée (rien d'automatique). Sur aujourd'hui seulement : bouton « Actualiser » dans les outils du bloc et « à 14:05 » dans le sous-titre. La fiche ouverte et le lecteur restent.

### 11.7 Fiche (§ 7.5, § 7.6, O5, O6/D12, O10/D6, O12, O14, D5, D11)
- Titre : « 06 00 00 00 01, lundi 12 octobre 2026, 14:05:32 » (l'année toujours) ; sous-titre : « Blablacar · dedi011 · n° 1749830 ».
- Deux colonnes dès 900 px : gauche Déroulé, Remarques, Qualité audio ; droite L'appel, Argent, Appels de ce numéro ; Évaluation et SMS dessous, sur toute la largeur. Retour en haut à chaque changement d'appel.
- ‹ › et ← → : toute la sélection ; en fin de page, la page suivante se charge et la fiche continue. Infobulle « 51 sur 1 391 ». Grisés aux bouts. Après un clic dans « Appels de ce numéro » : bouton « ↶ Appel de 14:05 » à la place des flèches.
- L'appel : « Inscrire à la blacklist › » (`/blacklists?inscrire=+33…`) si non inscrit, sinon « Inscrit à la blacklist le … · origine · note » + « Blacklist › » (`/blacklists?q=+33…`) ; « Ce numéro › » (`/phonenumbers?numero=…`) ; « Ses appels de ce jour › », « Sa qualité audio › » (`/quality?agent_name=…&month=…`) ; « Appels de cette marque ce jour › ».
- Déroulé : Transfert « vers le 01 84 13 15 72 (Backup) » ; pour Voxnode, « enregistrement de la marque m:ss » quand `transfer_real_duration` est mesuré (ni 0, ni 65535 : V3). Raccroché par (V1) : notre serveur : « Le client », « L'agent » / « La marque » / « Le Backup » selon l'étape, vide = « Le serveur (limite de 29 min 58) » ; Voxnode : « L'appelé (Voxnode : l'agent ou la marque) », valeurs inconnues montrées telles quelles.
- Remarques : « Transféré contre la suggestion » / « Rappel transféré à la marque », avec « l'appel a fini au Backup » quand c'est le cas (V2).
- Appels de ce numéro : Date (année hors année en cours), Résultat, Agent, Avec l'agent ▶, **Total** (O14) ; « N appels, toutes dates · les 15 plus récents ».
- `phone_expected_*` (V6) : écartés, ce sont des repères d'affichage pour l'agent, pas une mesure.

### 11.8 Lecteur (§ 7.4, D7, O16)
- `kit/AudioBar.vue` + `composables/useAudioPlayer.js` : 56 px, au-dessus des fenêtres (z-index 60), place réservée en bas de page ; −10 s / +10 s (Maj + ← →) ; vitesse 1× à 2× (un bouton au téléphone) ; deux rangées au téléphone ; « fin de l'enregistrement » ; erreur. La lecture continue quand on change de page, de filtre ou de fiche.

### 11.9 Export (§ 7.7, D13)
- Possible sur une recherche toutes dates. Colonnes ajoutées : Identifiant, Résultat, Centre (par nom d'agent), CA, Reverse, Bénéfice ; Blacklist = « oui » si l'appelant est inscrit ; date en heure de Paris. Bouton grisé et « Aucun appel à exporter. » si la sélection est vide.

## 12. Après la revue de la page réelle (tour 1)

Ce paragraphe remplace les points des § 7 et § 11 qu'il cite. Raisons : `revues.md`, « Page réelle, tour 1 ».

### 12.1 Résultat (§ 11.1)
- **En cours** (nouveau) : `COALESCE(total_duration,0) = 0` et (`phone_answered_at` rempli, ou appel commencé il y a moins de 30 min, durée maximale d'un appel). Dans aucun autre résultat, ni dans les filtres de résultat. Liste : « En cours » / « décroché », « en attente », « durées à venir » ; Attente et Total « — ».
- **Transféré** = `duration_transfer > 0` et `brand_phonenumber` rempli ; **décroché** = `duration_agent > 0` ou transféré. Une seule expression SQL par règle (`CallController::SQL_TRANSFERRED`, `SQL_ANSWERED`, `sqlPending`) pour la ligne Total, les filtres, `outcome()`, l'export et « Appels de ce numéro ».

### 12.2 Ligne Total (§ 11.5)
- Heure : « Total / N appels » sur les cases Heure et Appelant (pas sur téléphone).
- Résultat : vide si un filtre Résultat ne garde qu'un résultat (colonne masquée) ; sinon « 1 391 / non décrochés · 28,8 % », appels en cours dans l'infobulle. **Finition 3 (O2)** : filtre « Tous les décrochés » : « N / transférés · % des décrochés » ; filtre « Transférés » : « N / à la marque · % des transférés » ; Backup et marque en infobulle.
- Attente : « moy. décrochés » ; sélection sans décroché : moyenne des non décrochés, « moy. non décrochés » (`avg_wait_lost`).
- Transfert : « 10:59 / 83,3 % des décrochés » ; nombre, Backup et marque en infobulle.
- Une moyenne sans base : « — » sans sous-ligne. Reverse et Bénéfice : appels sans reverse enregistré en infobulle (Q-V10).

### 12.3 Rangée des filtres et outils (§ 11.4, § 11.6)
- Rangée : recherche, Résultat, Agent, Marque, Source, Centre, Durée, « Plus de filtres » (Qualité audio y passe), puis « Effacer » en dernier (efface tout, Durée et tranche horaire comprises). Téléphone : la rangée passe à la ligne.
- En-tête : « Actualisé à HH:MM » (« Non actualisé depuis HH:MM » en rouge si le rechargement échoue ; libellé du kit `.ui-fresh`, heure fixe : rien ne se recharge seul, finition 3) et « Actualiser » (aujourd'hui), « Colonnes », « Exporter » (grisé si la sélection est vide). La barre du bloc n'existe que si elle porte un texte (recherche, tranche horaire, message).

### 12.4 Fiche (§ 11.7)
- Gauche : Déroulé, Remarques, Qualité audio, Évaluation, SMS ; droite : L'appel, Argent ; « Appels de ce numéro » sur toute la largeur (Date, Résultat complet, Marque, Agent, Avec l'agent ▶, Total ; « N autres appels, toutes dates » ; « Aucun autre appel de ce numéro. »).
- L'appel : valeur, précisions en gris, puis liens, pour chaque fait ; « source · company · provider » nommés ; identifiant de la plateforme sous Plateforme (plus de fait « Identifiants »).
- Évaluation : `up` → Positive, `down` → Négative. Qualité audio : seules les parties mesurées. Détail des durées : parties nommées + « reste » (Q-V11).
- Export : 6 groupes, Attente ajoutée, mots de la page, « Raccroché par » traduit comme la fiche.
