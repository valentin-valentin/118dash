# Marques demandées (et tableau des Marques) : plan de la page

Méthode : CLAUDE.md, « Refonte d'une page : méthode OBLIGATOIRE ». **Version 3 du plan**, après deux tours de revue (tour 1 : O1–O22, D1–D26 ; tour 2 : O23–O39, D1–D27, A1–A22 ; décisions dans `revues.md`). Prête à développer : les prochaines revues se feront sur la page réelle. 118dash calcule tout lui-même en lisant la base (§ 12).

Pages concernées aujourd'hui (inventaire seulement, rien n'en sera repris) :
- `/brands/triage` (`BrandRequestsTriage.vue`, « version principale », un tableau de toutes les demandes) ;
- `/brands/requests` (`BrandRequests.vue`, liste À traiter / Traitées) et `/brands/requests/{key}` (`BrandRequest.vue`, une page par demande) ;
- `/brands` (`Brands.vue`, tableau des marques) et la fiche `/brands/{id}/edit` (`BrandForm.vue`).
- Serveur : `BrandRequestController` (611 lignes), `BrandController`, `App\Support\BrandName`.
- voxnode118 (même base) : `Agent\PhoneController::missing_brand` (création), `TranscribeBrandRequests` (chaque minute), `FindBrandNumbers` (toutes les 5 min), `Api\SupervisorController::brandRequests`.

Étape 0 (table rase des trois pages Vue) : à faire au début du développement ; les fichiers ont été lus uniquement pour l'inventaire et les frictions ci-dessous.

---

## 1. Qui, quand, pour quelle décision

- **Qui** : le propriétaire et une ou deux personnes de l'équipe (compte partagé). Personne d'autre ne « veut s'y coller » : 470 demandes en attente en prod.
- **Quand** : aujourd'hui, par grosses séances de rattrapage (la pile s'accumule) ; la cible est une passe courte chaque jour (une vingtaine de nouvelles demandes, à confirmer avec les comptes par jour, § 6).
- **Pourquoi c'est important** : chaque demande en attente est un appel où l'agent n'a **pas pu rendre le service** (le softphone marque l'appel `phone_cant_provide_service = 1`, motif `brand_not_found`). Tant que la marque n'existe pas ou n'est pas trouvable, le prochain client qui la demande repart aussi sans transfert.
- **Décision prise pour chaque demande** (une seule, parmi quatre) :
  1. **c'est une marque existante** que l'agent n'a pas trouvée → l'associer, et ajouter les noms entendus comme autres noms pour que le softphone la trouve la prochaine fois (et éventuellement corriger son transfert) ;
  2. **c'est une marque nouvelle** → la créer, avec le bon numéro de transfert (vérifié), le type, le pays, les autres noms ;
  3. **ce n'est pas une marque** (personne, catégorie « mutuelle », « IARD », appel inexploitable) → la classer sans marque ;
  4. **je ne sais pas encore** → la laisser pour plus tard (sans la perdre).

## 2. Questions de la page, dans l'ordre

1. Combien de demandes attendent, et depuis quand ? Combien sont faciles (déjà connues) et combien demandent de la recherche ?
2. Pour cette demande : qu'a demandé le client, exactement ? (nom tapé, nom entendu, extrait de la conversation, écoute au bon moment)
3. Est-ce une marque que nous avons déjà ? (même numéro, même nom ou autre nom, nom proche ; **n'importe quelle** marque, cherchée librement)
4. Sinon, quel numéro de transfert, et est-il fiable ? (site officiel, surtaxé, déjà utilisé par une autre marque, l'appeler)
5. Quelles demandes se ressemblent, pour les traiter ensemble ?
6. Qu'est-ce qui a été fait, par qui, et comment le défaire ?

---

## 3. Cycle de vie d'une demande (lu dans le code)

1. **Création, softphone** (`PhoneController::missing_brand`, voxnode118). L'agent clique « je ne trouve pas la marque » et tape un nom (≤ 120 car.). Une ligne `brand_requests` **par appel** (`call_id` unique ; ré-enregistrer remplace le nom) :
   - `name` (tapé), `name_key` = `BrandName::key(name)` (minuscules, sans accents, « & » → « et », .fr/.com retirés, lettres et chiffres seuls) ;
   - `called` (« 118500 » ou « Support » = numéros 08/04), `caller`, `agent_id`, `created_at`.
   - Si `name_key` est **exactement** la clé du nom ou d'un autre nom d'une marque **activée** : statut `linked`, `handled_by = 'softphone'`, l'agent est prévenu et rend le service. Sinon : `pending`, et l'appel est marqué « service non rendu » (`brand_not_found`, nom dans `phone_cant_provide_service_data`).
2. **Transcription** (`app:transcribe-brand-requests`, chaque minute, 5 par passage, demandes de moins de 7 jours) : `calls.record_agent` → OpenAI (diarisation) → `transcript` (`[{s, who: agent|client, t}]`), `audio_at` (seconde où la marque est dite), `heard_names` (le plus probable d'abord ; les autres formes gardées si elles ressemblent à 70 % ou plus). Après 3 échecs, ou enregistrement disparu : `transcript = '[]'`, `heard_names = '[]'` (= « jamais nommée »).
3. **Recherche du numéro** (`app:find-brand-numbers`, toutes les 5 min, 3 noms par passage, gpt-5 + recherche web), une fois par `name_key`, seulement après transcription : table `brand_number_searches` (`name_key` unique, `searched_name`, `status` done|failed, `found`, `summary`, `suggestions` JSON : `number` (+33 seulement), `service`, `source_url`, `official_source`, `justification`, `confidence` haute|moyenne|faible, `premium`). Nos propres numéros sont exclus ; les payants (081/082/089) passent après.
4. **Traitement dans 118dash** (`BrandRequestController`) :
   - `link` : `status = linked`, `brand_id`, autres noms ajoutés à `brands.aliases` (sans doublon de clé), noms ajoutés gardés dans `added_aliases` ; option : `can_transfer` de la marque (forcé à non sans numéro).
   - `create` : nouvelle marque **activée** (visible des agents tout de suite) : nom, numéro (+33/+32/+49), pays, type, note, scénario, `can_transfer` (oui si numéro), **`transfer_announcement = false`**, `can_offer_callback = false`, `display_118500 = false`, `display_time = true` ; `status = created`.
   - `ignore` : `status = ignored` (le motif `ignore_reason` a été supprimé le 08/11).
   - `reopen` (par appel) : retire les `added_aliases` de la marque, remet `pending`. **Une marque créée n'est pas supprimée.**
   - `handled_by` = nom de l'utilisateur, `handled_at`. Journal : `Log::info` seulement.
5. **Ailleurs** : compteur `/data/brand-requests/count` (pastille du menu Marques, encart du Dashboard et de Marques), API superviseur de voxnode118 (`brandRequests` : nom, noms, appels, lignes, agents).

Statuts : `pending | created | linked | ignored`. Prod (lecture du 01/12) : **pending 470**, created 278, linked 119 (dont ceux du softphone), ignored 78.

---

## 4. Inventaire : toutes les données et actions actuelles (rien ne doit être perdu)

### Données d'une demande
| Donnée | Source | Affichée aujourd'hui |
|---|---|---|
| Nom tapé, variantes tapées (même clé), nom principal (le plus fréquent, puis le mieux écrit) | `brand_requests.name`, `rankNames` | ligne + fenêtre |
| Nombre d'appels, dont Support / 118 500 | `count`, `called` | ligne, fenêtre |
| Première / dernière demande | `created_at` | liste (dernière) |
| Nom compris dans l'appel (principal + autres formes) ou « jamais nommée » | `heard_names` (`heard()`) | ligne, fenêtre |
| Appels : date, agent (`agents.voxnode_username` ou `calls.agent_name`), numéro appelé, appelant, nom tapé, enregistrement, durée agent | jointure `calls`, `agents` | fenêtre, lecteur |
| Transcription ligne par ligne, réplique où la marque est dite | `transcript`, `audio_at` | fenêtre |
| Lecteur : départ 2 s avant le nom, repère, −10/+10 s, vitesse 1–2×, « Revenir au nom » | `record_agent`, `audio_at` | barre en bas |
| Marques proches (≤ 5), avec motif : nom identique, mêmes mots, commence pareil, mots en commun, faute de frappe, même premier mot ; via quel autre nom ; source (nom tapé / compris) | `suggestions()`, `match()` | sélecteur de la ligne, fenêtre |
| Marques dont un nom/autre nom = exactement un nom entendu | `heardMatches()` | sélecteur, liste « Existe : » |
| Numéros trouvés par ChatGPT : numéro, service, site officiel ou non, surtaxé, confiance, justification, lien source, résumé si rien trouvé, nom cherché | `brand_number_searches` | ligne (création), fenêtre |
| Marques qui ont déjà le **premier** numéro trouvé | `Brand::whereIn('phonenumber')` | texte rouge, en mode création seulement |
| Noms proposés en autres noms (tapés, entendu principal, autres formes ; un nom déjà pris est exclu) | `aliasOptions` | zone de texte |
| Demandes déjà traitées pour ce nom | `handled` | non (renvoyé par l'API) |
| Traitées : nom, numéro appelé, date de l'appel, résultat (créée / existante / trouvée par le softphone / sans marque), marque, par qui, quand | `status`, `brand_id`, `handled_by/at` | onglet Traitées (300 dernières) |

### Actions
Associer à une marque proposée ; associer à **une autre marque** (fenêtre seulement, liste déroulante des marques activées) ; créer la marque (nom, numéro, type, pays, transfert, autres noms ; note et scénario possibles côté serveur, absents du tableau) ; marquer comme traitée sans marque ; rouvrir ; modifier « Transfert possible » d'une marque associée ; mettre un numéro trouvé dans le champ ; appeler un numéro avec le softphone ; vérifier qu'un numéro saisi n'est pas déjà celui d'une marque ; chercher sur Google ; écouter (au nom) ; ouvrir la fiche marque dans un onglet ; cocher plusieurs lignes et « Traiter les N demandes cochées » ; « Passer à la demande suivante » ; « … et passer à la suivante ».

---

## 5. Calculs actuels à connaître (et leurs limites)

- **Regroupement** : par `name_key` exact. En prod : **470 demandes = 470 clés** → le regroupement ne réduit rien.
- **Marques proches** (`match`) : comparées à chaque nom et autre nom des **marques activées seulement** ; 6 motifs classés ; 5 au plus.
- **Ordre** : demandes dont le numéro a été cherché d'abord, puis le plus d'appels, puis la dernière demande la plus ancienne (avec 1 appel par demande, c'est en pratique « la plus ancienne d'abord »).
- **Action proposée** (tableau) : associer si un nom entendu est exactement une marque, sinon si le nom tapé est identique ; sinon « créer » ; « sans marque » si jamais nommée et aucun numéro trouvé.
- **Numéro déjà connu** : seul le **premier** numéro trouvé est comparé, **à égalité stricte** avec `brands.phonenumber`.

---

## 6. Mesures

### Prod (lecture du 01/12)
- 470 en attente, 470 noms distincts ; toutes transcrites avec des noms entendus ; 470 recherches de numéro, **372 avec un numéro** (79 %), 98 sans.
- Traitées depuis le 08/11 : 278 créées, 119 associées, 78 sans marque (475).

### Base de dev locale (118, copie partielle : 33 demandes en attente seulement, pas de `brand_number_searches`)
Les chiffres de demandes de dev sont des données d'essai : ils servent à vérifier les calculs, pas à dimensionner.
- 33 en attente, 30 clés ; 20 avec des noms entendus ; 1 paire proche non regroupée (« vinted » / « vintedfrance »).
- Sur 30 clés : 19 sans **aucune** marque proche selon le nom tapé ; 5 avec un nom tapé **identique** à une marque existante (« laposte », « Back Market », « Leroy Merlin »… : demandes antérieures à l'association automatique du softphone) ; 1 seule trouvée par le nom entendu (« reinnes » → entendu « Europcar » → Europcar, **qui existe en deux fiches**).
- **Marques** (dev, 1 840 fiches) : 1 822 activées ; 1 225 avec numéro ; 1 134 « Transfert » oui ; **1 839 « Message avant transfert » oui** ; 10 « Transfert » oui sans numéro ; **60 noms en double (127 fiches)** ; **67 numéros partagés par 154 fiches** ; 18 désactivées avec numéro ; 0 autre nom en dev (à lire en prod).
- Temps de calcul de `/data/brand-requests/triage` : 0,18 s pour 30 demandes (22 Ko) ; le calcul compare chaque nom à chaque nom de marque : pour 470 demandes, environ **3 s et 350 Ko** (extrapolation à mesurer en prod). `/data/brand-requests/{key}` : 69 Ko, dont la liste complète des 1 822 marques renvoyée **à chaque ouverture**.

### Mesures M1–M12
Requêtes écrites et exécutées sur dev ; résultats et ce qui reste à lire en prod : § 12.

---

## 7. Frictions de l'interface actuelle

Mesurées dans le code (C) ou sur les données (D). Le temps par demande est une **estimation**, à mesurer au prototype.

1. **Impossible de choisir une autre marque depuis le tableau** (C) : le sélecteur de la ligne ne propose que les correspondances exactes et les 5 marques proches. « Une autre marque » n'existe que dans la fenêtre, après chargement de 69 Ko. Elle ne liste que les marques **activées**, et cherche dans les noms seulement, pas dans les autres noms ni les numéros.
2. **Défaut : la marque choisie à la main perd son numéro** (C, `pickOther` met `phonenumber: null`) : elle s'affiche « sans numéro », et l'interrupteur Transfert est grisé même si la marque a un numéro.
3. **Numéro déjà connu non détecté** (C, le cas cité par le propriétaire) :
   - seul le premier des (jusqu'à 5) numéros trouvés est comparé ;
   - la comparaison est stricte avec `brands.phonenumber` ;
   - le résultat ne sert qu'à un texte rouge en mode « Créer » ;
   - la marque trouvée n'est **pas proposée** à l'association ;
   - les numéros déjà utilisés en transfert (`calls.brand_phonenumber`) ne sont pas regardés.
   En prod, 372 demandes ont un numéro trouvé : combien tombent sur une marque existante ? M3 (§ 12).
4. **Doublons invisibles** :
   - regroupement par clé exacte : 470 lignes pour 470 clés (D, prod) ;
   - deux demandes « Vinted » / « Vinted France », ou deux demandes avec le même numéro trouvé, restent séparées (D, dev) ;
   - un lot peut **créer deux fois la même marque** : `create` ne vérifie pas si une marque de même clé existe déjà. Il y a déjà 60 noms en double et 67 numéros partagés (D, dev).
5. **Doublons de fiches proposés tels quels** (D) : « Vinted » ×2, « Europcar » ×2, « Amazon » ×2, « Back Market » ×2 dans les suggestions ; le libellé « (autre fiche) » ne dit pas laquelle est la bonne.
6. **Autres noms pollués** (C) : le tableau pré-remplit **toutes** les formes entendues, y compris celles que le serveur propose décochées (« Okova », « Franche-Démanche », « Savez-le »…). Une association en un clic les ajoute à la marque, donc à la recherche du softphone.
7. **Page trop lourde pour 470 demandes** (C) :
   - un seul tableau de 470 lignes hautes, chacune avec un sélecteur, un bouton, 2 champs, un interrupteur, jusqu'à 5 numéros et une zone de texte : environ 3 000 contrôles ;
   - aucune recherche, aucun filtre, aucun tri, aucune pagination ;
   - le calcul complet est relancé à chaque chargement (environ 3 s estimées).
8. **Rien ne dit ce qui est facile** (C) : les demandes « déjà connues » (numéro ou nom) sont mélangées aux demandes qui demandent une vraie recherche. L'ordre est « la plus ancienne d'abord ».
9. **Lot à l'aveugle** (C) : « Traiter les N demandes cochées » applique la proposition de chaque ligne, une requête après l'autre, sans récapitulatif avant (quoi, vers quelle marque, quels autres noms). En cas d'erreur au milieu, rien n'est résumé.
10. **Aucun raccourci clavier** (C) : tout passe par la souris, y compris « suivante », « écouter » et « associer ».
11. **Contexte dispersé** (C) : il faut ouvrir la fenêtre pour lire la transcription, voir le service trouvé par ChatGPT et sa justification, ou accéder aux champs Type et Pays. Le tableau montre le nom de la marque associée, mais ni son type, ni ses autres noms, ni son état de transfert.
12. **Annulation incomplète** (C) :
   - « Rouvrir » laisse la marque créée active chez les agents ;
   - l'onglet Traitées est sur l'ancienne page, par appel, limité aux 300 dernières, sans recherche ;
   - aucun historique de ce qui a changé sur la marque (Transfert, autres noms).
13. **Valeur par défaut divergente** (C + D) : une marque créée ici reçoit « Message avant transfert » = **non**, alors que la fiche marque propose oui par défaut et que 1 839 fiches sur 1 840 sont à oui. À trancher (question au propriétaire). 278 marques déjà créées depuis une demande en prod ; combien avec le message à non : M9 (§ 12). Décidé : oui par défaut (§ 11.1).
14. **Trois pages pour une tâche** : `/brands/triage`, `/brands/requests`, `/brands/requests/{key}`, chacune avec son lecteur, ses libellés et sa logique « suivante ».
15. **Marque désactivée introuvable** (C) : si le client demande une marque qui existe mais est désactivée (18 avec numéro en dev), elle n'est jamais proposée. La seule voie est d'en créer une seconde.
16. **Pas de suite automatique** (C) : associer « Vinted » ou lui ajouter un autre nom ne fait rien aux autres demandes en attente qui portent ce nom. Le softphone ne regarde qu'à la création de la demande.

Estimation actuelle (à mesurer) :
- associer à une marque hors suggestions : ouvrir la fenêtre, faire défiler, chercher, choisir, nettoyer les autres noms, valider, soit 6 à 8 gestes et environ 45 s ;
- créer avec vérification du numéro : environ 1 à 2 min ;
- pour 470 demandes, **6 à 10 heures**.

---

## 8. Conception (version 3, prête à développer ; décisions des tours 1 et 2 dans `revues.md`)

> **Révisé après la revue de la page réelle, tour 1** (`revues.md`, « Page réelle, tour 1 ») : normalisation des numéros alignée sur `normalizeFr` (A10) ; « mêmes mots » fort seulement avec deux mots ou un mot propre à une fiche (A5) ; nom tapé coché d'office seulement en piles 1 et 2, formes entendues seulement si déjà tapées (O2, O6) ; une seule fenêtre de 30 j pour les transferts (N5) ; création : Transfert à oui seulement pour un numéro sûr (O3) ; Rouvrir supprime une marque créée qui n'a pas servi (O5) ; une seule règle `BrandPhone::transferable` (A3).
>
> **Révisé après le tour 2** (`revues.md`, « Page réelle, tour 2 ») : « commence pareil » sur une fin de mot (O2) ; semblables sans mot courant isolé (A2, O8) ; transferts 30 j arrivés à la marque seulement, fiches jumelles par clé (A1, A3) ; pile 5 : numéros sûrs d'abord et raison écrite (O3) ; texte du désaccord dans l'ordre des candidates (A4) ; motif ordinaire de la pile non répété dans la liste (D15) ; types en français (D6) ; Entrée seule ne crée jamais (O1).

### 8.1 Règles communes de calcul (serveur)

**Numéros** (A3, A10) : une seule fonction `BrandPhone::normalize` (= `PhoneNumber::normalizeFr`, la règle du navigateur `normalizeFr`), appliquée des deux côtés de chaque comparaison.
- Sont reconnus les numéros français à 9 chiffres (premier chiffre 1 à 9), écrits `+33…`, `0…`, `0033…` ou `+33 (0)…`, avec espaces, points ou tirets, convertis en `+33…` ; cas communs dans `tests/fixtures/phone-cases.json`.
- Tout le reste vaut « pas de numéro comparable » et ne correspond à rien : vide, numéro court, `+32`, `+49`, numéro mal formé.
- Mesuré en dev, sur 1 225 fiches avec numéro :
  - 1 086 en `+33` comparables ;
  - 108 en `+32` ;
  - 12 numéros courts ;
  - 19 autres (`+49` et numéros mal formés).
- Une fois normalisés, 63 numéros `+33` sont partagés par 146 fiches.

**Fiches exclues de toute correspondance** (A3) : liste explicite dans `config/brands.php`, `exclude_from_matching`. En dev : BACKUP (779) et les 5 fiches d'essai (696 à 700, `testSansNumSansVox`…`testZeroHuit`, toutes activées). Elles restent visibles dans Marques ; seules les correspondances les ignorent.

**Marques visées par une demande** (A1, A2, O28) : on rassemble toutes les fiches (activées ou non, hors exclues) désignées par :
- **le numéro** : un des numéros trouvés, normalisé, égal au numéro normalisé d'une fiche ;
- **le nom tapé** : `BrandName::key(name)` égale à la clé du nom ou d'un autre nom d'une fiche ;
- **le nom entendu principal** (`heard_names[0]`), de la même façon. Les autres formes entendues ne donnent que des candidates.

Selon le nombre de **marques distinctes** visées :
- **une seule** : elle est la proposition ;
- **plusieurs** : motif **« désaccord : numéro → B, nom → A »** (dans l'ordre des candidates : B en `1`, A en `2`, A4). Aucune proposition d'office, pas de lot.

**Nombre de fiches** d'une correspondance : c'est toutes les fiches qui ont cette clé, ou ce numéro, activées ou non (A2).

**Proches** (`match`, existant) :
- **forts** : rang 2 (mêmes mots), 3 (commence pareil, 5 lettres ou plus, et le nom le plus court finit sur une fin de mot du plus long : « Boulanger » ne commence pas « Boulangerie Martin », O2), 5 (faute de frappe) ;
- **faibles** : rangs 4 et 6, en candidates seulement.

**Pile d'une demande** : la première qui s'applique, **dans cet ordre** (A4, D13).

| # | Pile | Condition |
|---|---|---|
| 1 | **Numéro déjà connu** | marques visées par le numéro seulement, ou numéro et nom d'accord |
| 2 | **Nom déjà connu** | marques visées par le nom tapé ou le nom entendu principal (sans numéro), ou désaccord |
| 3 | **Nom proche** | au moins un proche fort |
| 4 | **Pas encore analysée** | `transcript IS NULL` et dernier appel de moins de 7 jours (fenêtre de la transcription), ou transcrite sans ligne `brand_number_searches`, quel que soit son âge (la recherche de numéro, `FindBrandNumbers`, n'a pas de limite d'âge : tour 3 A5). Non transcrite au-delà de 7 jours : elle ne le sera plus, elle passe en 6 avec le motif « non analysée » |
| 5 | **Numéro trouvé** | recherche `done` et `found` |
| 6 | **Sans numéro** | recherche `done` sans numéro, `failed`, ou « non analysée » |

En dev, 19 demandes ont des noms entendus sans transcription : c'est une anomalie de la copie de dev (A20). La règle ne regarde que `transcript`.

**Admissible au lot** (A2, A18). Toutes ces conditions à la fois :
- pile 1 ou 2, sans désaccord ;
- **exactement une fiche** porte la correspondance (activées et désactivées comptées), et elle est **activée** ;
- pile 1 : le numéro trouvé **égal à celui de la fiche** (pas le premier de la liste) est `official_source = true`, `confidence = haute`, `premium = false` ;
- pile 1 : le nom de la fiche a un lien avec le nom tapé ou le nom entendu principal : un motif de `match` (rangs 1 à 6) ou une ressemblance de 70 % ou plus. Sinon la ligne porte « nom différent » et se traite une par une, car un numéro partagé fait souvent tomber sur la société mère (Whirlpool, Hotpoint et Indesit ; FDJ) ;
- pile 2 : la correspondance vient du nom tapé ou du nom entendu principal.

**Une ligne non admissible le dit**, en un ou deux mots : « 2 fiches », « désactivée », « confiance moyenne », « autre source », « surtaxé », « nom différent » ou « désaccord ».

**Semblables** (affichés au § 8.2), à partir de deux demandes, jamais fusionnées d'office (A5) :
- même clé du nom entendu principal ;
- même premier numéro trouvé ;
- clés des noms tapés liées par `match` rang 3 (sur une fin de mot), ou rang 2 si le nom le plus court a deux mots significatifs ou plus, ou un seul mot que porte une seule fiche (ou aucune fiche et ces deux demandes seulement) : « mutuelle », « assistance », « boulangerie » seuls ne rapprochent pas (A2, O8) ;
- ou ressemblance de 70 % ou plus sur ce qui distingue les deux noms (mots significatifs communs retirés des deux côtés ; noms d'au moins 4 lettres, écart de longueur ≤ 30 %) : « Électricité Martin et Fils » ~ « Électricité Garnier et Fils » compare « martin » et « garnier ».
Recompté en dev après le tour 2 : 116 liens (orientés), contre 392.
Avec cette règle, M4 en dev trouve 1 paire, « Vinted » ~ « Vinted France », par « mêmes mots ».

**Ordre dans une pile** : le plus d'appels, puis la plus ancienne. En pile 5, les demandes dont le premier numéro est sûr (officiel, confiance haute, non surtaxé) d'abord (O3).

**Sous-titre d'une ligne** : le motif ordinaire de la pile n'est pas écrit (« → Primagaz » en pile 1 quand numéro et nom désignent la fiche, « nom tapé » en pile 2) ; seul un écart l'est (D15). Pile 5 : « site officiel » pour un numéro sûr, sinon la raison du formulaire (« confiance faible », « autre source », « surtaxé »).

### 8.2 Page : disposition

`/brands/requests`, en une seule page ; `/brands/triage` et `/brands/requests/{key}` y redirigent.

**En-tête**
- Titre : « Marques demandées ».
- `.ui-seg` « À traiter (470) | Traitées ». L'infobulle de « À traiter » donne le stock par ancienneté (< 1 j, 1–7 j, 7–14 j, > 14 j), qui répond à « depuis quand » (D27).
- `.ui-head-aside` : « plus ancienne : 12 nov. ».

**`.ui-split`** : colonne de liste de 400 px (360 px sous 1 320 px de large), dossier à droite, chacun avec son défilement, et `--top-h: 0` dans les volets (D16).

**Colonne de liste**, de haut en bas :
1. **Recherche dans les demandes** (D14), `.ui-input` : elle cherche dans le nom tapé et les noms entendus, toutes piles confondues. Pendant une recherche, la liste montre les résultats avec leur pile en `.sub`.
2. **Piles** (D12) : 6 rangées compactes, libellé à gauche et compte à droite ; la pile active est en `.r-sel` et une pile vide montre 0 grisé. Au départ, la première pile non vide est ouverte. Sur téléphone, les piles deviennent un menu `.ui-pop`.
3. **Liste de la pile.**
   - Chaque ligne a deux niveaux. En haut (`.lbl`) : le nom tapé, et à droite le nombre d'appels. En dessous (`.sub`) : la proposition (« → Darty », « désaccord », « nom proche : Vinted ») ou un motif de non-admission, et à droite l'ancienneté au format « 12 nov. ».
   - Une case à cocher sur les lignes admissibles au lot.
   - Une ligne traitée pendant la séance reste en place, barrée et grise, jusqu'au prochain rafraîchissement (D7). `↑` y revient en lecture seule, avec « Annuler ».
   - Une demande ouverte sur un autre poste (§ 8.6) porte « ouverte sur un autre poste » et la navigation la saute (O30, D20).
   - Les demandes arrivées au rafraîchissement ne s'insèrent pas : un lien « 3 nouvelles » en haut de la pile les ajoute (D22).
   - « 12 passées » en bas de la pile : ce sont les demandes passées avec `s`, gardées par poste dans `localStorage` ; un clic les montre (O32).

**Dossier**, de haut en bas :
1. **Barre de décision** (`.ui-bar`, collée en haut). Elle ne parle que de la demande ouverte (D11) et contient :
   - **un bouton principal** `.ui-btn.primary`, qui fait ce que fait `Entrée`, avec sa `.ui-kbd` (D10) :
     - marque désignée et activée : « Associer à Darty ↵ » ;
     - marque désignée et désactivée : « Associer à Darty (désactivée, reste invisible des agents) ↵ », sauf si « Réactiver » est coché (O29) ;
     - piles 4 à 6 sans marque désignée : « Créer la marque ↵ », qui **ouvre** le formulaire ;
     - formulaire ouvert : « Créer Vinted France ⌘↵ » ;
     - piles 1 à 3 sans marque désignée (désaccord, plusieurs fiches, proche) : pas de bouton principal ; le texte dit « Choisir une marque : 1–5 ou / ».
   - **des boutons secondaires**, chacun avec sa touche : Chercher une marque `/`, Créer `c`, Sans marque `⌫`, Passer `s`.
   - avec des lignes cochées, en plus : « Associer les N cochées ⌘↵ » (O27, D6).
2. **En-tête de la demande** (D15), sur deux lignes :
   - le nom tapé en titre ;
   - puis « entendu Darty · 2 appels · 118 500 · 12 nov. », et la réplique où le client dit le nom, avec ▶.
   - Si le groupe a plusieurs appels : une pastille par appel (`.ui-chip`, toutes cochées ; décocher un appel le retire de l'action). `Maj+←` et `Maj+→` passent d'un appel à l'autre.
   - La rangée « Semblables » : une pastille « Inclure » par semblable, jamais cochée d'office.
3. **Candidates** (≤ 5 ; D16). Chaque candidate tient sur deux niveaux, en 4 colonnes au plus :
   - colonne 1 : le nom en `.lbl`, avec `ui-tag` « désactivée » ou « 2 fiches » ; le motif en `.sub` ;
   - colonne 2 : le numéro ;
   - colonne 3 : « Transfert oui · Message oui » ;
   - colonne 4 : « 1 234 transferts · dernier 28 nov. » : transferts arrivés à la marque, jamais les renvois au service interne (A1 du tour 2) ;
   - Message en `--tx-4` quand Transfert est à non (N6) ; type en français (D6) ; un numéro non sûr ajoute sa raison au motif (N7).
   - Les autres noms de la fiche vont dans l'infobulle du nom ; `o` ouvre la fiche.
   - Pour les fiches au même nom, les transferts sont comptés par nom et numéro normalisé. Si le nom et le numéro sont identiques, la cellule dit « transferts communs à 2 fiches » (A12).
4. **Associer** (dès qu'une marque est désignée) :
   - **Autres noms** en `.ui-chip`, chacun avec son fait : « tapé dans N demandes », « N marques ont ce mot ». Sont cochés par défaut (O25) :
     - le nom tapé, s'il a le motif « mêmes mots » ou « commence pareil » avec la marque, ou s'il lui ressemble à 70 % ou plus ;
     - les formes entendues, seulement à 70 % ou plus.
     Une clé déjà prise par une autre fiche n'est pas proposée, et le serveur la refuse aussi (§ 8.6).
   - **Transfert** : `.ui-switch`, grisé sans numéro.
   - **« Remplacer le numéro de la marque (+33 1… → +33 9…) »** si un numéro trouvé diffère du sien : décoché.
   - **« Réactiver la marque »** si elle est désactivée : décoché.
5. **Ce qu'a dit le client** :
   - l'extrait autour du nom, avec la transcription complète dépliable ; un clic sur une réplique y place la lecture ;
   - agent, date, ligne appelée et **durée de l'appel côté agent** (O37) ;
   - **Cet appel** (A10, O9). Le texte dépend de ce que dit `calls` :
     - « transféré à X (durée) » si `duration_transfer > 0` vers un autre numéro que BACKUP ;
     - « renvoyé au service interne » si c'est le numéro de BACKUP ;
     - sinon « non transféré », avec « fiche ouverte : X » si `brand_name` est rempli ;
   - **Déjà traitée pour ce nom** : « associée à X le 12 nov. », « classée sans marque 2 fois ».
6. **Numéros trouvés**. Pour chacun : numéro, service, site officiel ou non, surtaxé, confiance, justification, lien vers la source (avec le domaine écrit), « déjà le numéro de X ». S'y ajoute **« 14 transferts vers ce numéro sur 30 j, sous le nom X »** (O33 ; 30 j comme les candidates, N5). Bouton Appeler, au clic seulement.
7. **Créer** : un formulaire qui remplace les sections 3 et 4. Ordre de tabulation :
   - **Nom** :
     - prérempli avec le nom entendu principal s'il ressemble au nom tapé (70 % ou plus, ou mêmes mots, ou commence pareil) ; sinon avec le nom tapé le mieux écrit (`rankNames`) (O34) ;
     - l'autre nom est proposé en pastille, d'un clic ;
     - garde de clé sous le champ : « Darty existe déjà · Associer plutôt », ou « Darty existe, désactivée · Réactiver et associer ».
   - **Numéro** : converti à la frappe et affiché normalisé ; « Déjà le numéro de X » ; bouton Appeler.
   - **Type** : `service` par défaut, le type le plus fréquent de toutes les fiches (994 sur 1 840) (A21).
   - **Pays** : déduit du numéro.
   - **Transfert** ; **Message avant transfert** (oui) ; **Autres noms** en pastilles.
   - **Note et scénario**, repliés.
   - Bouton « Créer la marque ⌘↵ ».
8. **Historique de l'appelant** : appels du même appelant dans les 7 jours avant ou après la date affichée de l'appel (`brand_requests.created_at`, tour 3 N6) (A13 : seulement si l'appelant a la forme `^\+\d{8,}$`, donc jamais `anonymous`). Gardé si M10 montre qu'il sert.

**Bandeau des actions** (`kit/UndoBar.vue` ; D11, D24). Il est collé au-dessus du lecteur, en bas au centre, et porte **tous** les retours d'action, en nommant la demande :
- « Vinted : associée à Darty · Annuler u » ;
- « Vinted : déjà traitée à 14:05 (Darty) » ;
- « Darty : échec · Réessayer ».
Chaque nouveau retour remplace le précédent à l'écran. `u` remonte les actions de la séance une à une.

**Lecteur** (`kit/AudioBar.vue`, collé en bas) :
- démarre 2 s avant le nom, avec un repère à ce moment ;
- −5/+5 s ; « Revenir au nom » ;
- vitesse au clic, gardée dans `localStorage` (D8 : pas de touche).

**Téléphone** : la liste, puis le dossier en plein écran avec un bouton retour. Barre de décision, bandeau et lecteur restent collés en bas. Ni lot ni touches.

**Onglet Traitées** (A15, D23)
- **Une ligne = un groupe** : même `name_key`, `status`, `brand_id` et `handled_at`. Il se rouvre d'un bloc.
- Colonnes :
  - date ;
  - nom tapé, avec la ligne appelée en `.sub` ;
  - résultat : créée, associée, associée par le softphone, sans marque ;
  - marque ;
  - autres noms ajoutés.
- Recherche et filtre par résultat ; pas de colonne « par qui » (M8).
- Un clic ouvre le dossier en lecture seule, avec « Rouvrir ».
- Avant de retirer un autre nom, le dossier prévient s'il a servi depuis : « 3 demandes associées par le softphone sur ce nom depuis ».

**Inchangés** : le compteur `/data/brand-requests/count` (pastille du menu, encart du Dashboard et de Marques) et l'API superviseur (O37).

### 8.3 Clavier

**Cloisonnement**. Ce sont les règles bloquantes du tour 2 (D1, D2, D3, D4, D5, O24, O26) :
1. **Un seul gestionnaire**, sur `window`, avec une pile de priorité. La fenêtre ouverte (palette, récapitulatif, fiche des touches) prend la touche et arrête sa propagation. `DetailDialog` est corrigé dans le kit en ce sens : il n'écoute plus `Échap` sur `document` de son côté.
2. **Endroits où le gestionnaire agit** : seulement si le focus est sur `body`, sur la liste, ou sur le conteneur du dossier. Un contrôle (bouton, case, pastille, interrupteur) n'en fait pas partie. Après un clic sur un contrôle du dossier, le focus revient au conteneur du dossier.
3. **Dans un champ** (input, textarea, select, contenteditable) : **aucune touche sans modificateur n'agit**. Seuls `⌘/Ctrl+Entrée` (créer, dans le formulaire) et `Échap` (sortir du champ) passent. `⌘Z` et `⌘A` gardent leur effet natif dans le champ.
4. **Softphone** : tout ce qui est sous `.softphone` est ignoré, toutes touches comprises. `espace` est aussi ignorée pendant un appel du softphone.
5. **Répétition** : `event.repeat` est ignoré pour toute touche qui agit.
6. **Verrou de 300 ms** : `Entrée` et `⌘↵` sont ignorés pendant 300 ms après un changement de dossier ou l'ouverture du récapitulatif. Un double appui ou une touche maintenue ne traite donc jamais la demande suivante sans qu'on l'ait vue.
7. **Touches lues** :
   - chiffres sur `event.code` (`Digit0`…`Digit5`), sans aucun sens donné à Maj ;
   - le reste sur `event.key`.
8. **`Ctrl/⌘+K` n'est pas utilisé** : il appartient déjà à la recherche d'appel du haut (`AppLayout.vue:113-118`). La palette s'ouvre avec `/`.
9. **`⌘Z` et `⌘A` ne sont pas utilisés** par la page : on annule avec `u`, et on coche avec `x` ou la case d'en-tête.

**États du dossier** :
- **L** : aucune marque désignée ;
- **D** : marque désignée ;
- **F** : formulaire de création ouvert ;
- **P** : palette ouverte ;
- **R** : récapitulatif ouvert.

Il n'y a pas d'état « traitée » : la page est déjà sur la demande suivante (D7).

| Touche | L (piles 1-3) | L (piles 4-6) | D | F (hors champ) | P | R |
|---|---|---|---|---|---|---|
| `↓` / `j` · `↑` / `k` | demande suivante / précédente | idem | idem (la désignation se perd) | — | `↓` / `↑` seulement : résultat suivant / précédent (`j`/`k` s'écrivent dans la recherche) | ligne suivante / précédente |
| `Entrée` | — (la barre dit « Choisir une marque ») | piles 4-5 : **ouvre** le formulaire ; pile 6 « Sans numéro » : **cherche le numéro sur Google**, comme `g` (réponse 9 du propriétaire) | **associe** la demande ouverte, puis suivante | — | désigne le résultat ; « Créer « X » » ouvre le formulaire | — |
| `⌘/Ctrl+Entrée` | lignes cochées : ouvre le récapitulatif | idem | lignes cochées : ouvre le récapitulatif ; sinon — | **crée**, puis suivante | — | **applique le lot** |
| `1`–`5` (code) | désigne la candidate n | désigne la candidate n | change de candidate | — | — | — |
| `n` puis `1`–`5` | — | ouvre le formulaire avec le numéro n | — | met le numéro n dans le champ | — | — |
| `/` | palette | idem | idem | idem | — | — |
| `c` | ouvre le formulaire | idem ; en « Sans numéro », c'est le geste volontaire pour créer sans numéro (bouton secondaire « Créer ») | idem (la désignation est retirée) | — | — | — |
| `⌫` / `Suppr` | **sans marque**, puis suivante (annulable) | idem | idem | idem | — | — |
| `s` | passe (en bas de la pile, et gardée dans « passées ») | idem | idem | ferme le formulaire et passe | — | — |
| `u` | annule la dernière action de la séance (un lot entier si c'était un lot) ; répétée, remonte la séance | idem | idem | idem | — | — |
| `t` | — | — | met le focus dans « Autres noms (un par ligne) » ; dans le champ, Entrée va à la ligne et `⌘↵` associe | met le focus dans « Autres noms » du formulaire (`⌘↵` crée) | — | — |
| `x` | coche / décoche (ligne admissible) | — | idem L | — | — | coche / décoche la ligne |
| `Maj+↑` / `Maj+↓` | étend la sélection aux lignes admissibles | — | idem | — | — | — |
| `Échap` | décoche tout | — | retire la désignation | ferme le formulaire (la saisie est gardée pour la séance) | ferme la palette | ferme le récapitulatif |
| `espace` | écouter / pause | idem | idem | idem | — | — |
| `←` / `→` | −5 / +5 s | idem | idem | idem | — | — |
| `Maj+←` / `Maj+→` | appel précédent / suivant du groupe | idem | idem | idem | — | — |
| `0` (code) | revient au nom | idem | idem | idem | — | — |
| `g` | Google : nom entendu (sinon nom tapé) + « service client téléphone » | idem | idem | idem, avec le nom du champ | — | — |
| `o` | — | — | fiche de la marque, nouvel onglet | — | fiche du résultat en surbrillance | — |
| `?` | fiche des touches | idem | idem | idem | — | — |

- `⌫` / `Suppr` pour « sans marque » est loin des touches du lecteur (O31, D9).
- `0` remplace `r` pour « revenir au nom », loin de `e` et `r` (D9).
- Chaque bouton montre sa touche (`.ui-kbd`).

### 8.4 Lot
- **Où** : dans les piles 1 et 2, sur les lignes admissibles (§ 8.1).
- **Comment cocher** : `x`, `Maj+↑/↓`, ou la case d'en-tête, qui coche toutes les lignes admissibles de la pile.
- **Récapitulatif** : `ui-table` dans `DetailDialog`.
  - Colonnes : case ; Demande (nom tapé, nom entendu ; réplique et ▶ si la correspondance vient du nom entendu) ; Marque ; Motif et confiance ; Autres noms ajoutés (pastilles décochables) ; Appels.
  - Le bouton donne le compte exact : « Associer 118 demandes ⌘↵ ».
- **Le serveur revérifie l'admissibilité de chaque ligne** et refuse les autres en disant pourquoi.
- **Après l'envoi**, chaque ligne a son état : fait, déjà traitée, refusée (et sa raison). Le bandeau dit « 118 associées · Annuler le lot u ».
- **Annuler le lot** défait les groupes un par un, dans l'ordre inverse (A16).
- **Pas de lot** pour créer, pour classer sans marque, pour réactiver ou pour remplacer un numéro.

### 8.5 Annulation
**Pile de la séance, côté navigateur** (D24) : pour chaque action, la page garde l'état d'avant de la marque. C'est le serveur qui renvoie, dans la réponse, l'état d'avant **et** le `updated_at` d'après (A16). `u` défait la dernière action, et répétée, remonte la pile.

**Annuler une association** :
- la demande est rouverte et les autres noms ajoutés sont retirés ;
- Transfert, numéro et activation sont remis, si `brands.updated_at` est encore celui renvoyé après l'action ;
- sinon, seuls les autres noms sont remis, et le bandeau le dit.

**Annuler une création** (bloquante ; O23, A8, D19 ; la décision 2 est révisée, § 11) :
- **la fiche est supprimée** si elle n'a eu **aucun transfert** depuis sa création **et aucune autre demande associée** à elle. Les transferts se comptent ainsi : `calls.brand_name` égal au nom créé, `duration_transfer > 0`, `called_at >= handled_at`, avec `Call::excludeTests` et sans compter par numéro (A9). Les autres demandes associées sont celles qui ont son `brand_id` mais n'appartiennent pas au groupe. Sa clé redevient libre, et on peut recréer correctement ;
- **sinon, la fiche reste active**. Le bandeau dit « 3 transferts et 1 demande depuis : Vinted France reste active ». Seul le groupe annulé est rouvert.

**Plus tard, depuis Traitées** : « Rouvrir » retire les autres noms ajoutés, rouvre le groupe, et dit ce qui n'est pas remis (Transfert, numéro, activation). Si `brand_id` est nul, `added_aliases` est ignoré (A17).

### 8.6 Intégrité et travail à plusieurs (serveur)

Bloquant (A6, A7, O14, D5). Chaque action (associer, créer, sans marque, annuler, rouvrir) se fait en **une transaction**, dans cet ordre :
1. **Verrouiller les demandes du groupe** (`lockForUpdate`) et vérifier qu'elles sont toutes encore `pending`. Sinon : 409 avec l'état actuel (« déjà traitée à 14:05 : associée à Darty »), et rien n'est touché.
2. **Créer** : la création est **sérialisée** avec le verrou nommé MySQL `GET_LOCK('brand-create', 5)`, puis la garde de clé est vérifiée **dans la base, jamais dans un cache** :
   - aucune fiche (activée ou non) n'a déjà cette clé comme nom ou comme autre nom ;
   - sinon : 409 « Darty existe déjà » avec son id, et l'écran propose d'associer.
3. **Associer** : la marque est lue avec **`lockForUpdate`** avant de modifier ses autres noms, son Transfert ou son numéro.
4. **Autres noms, vérifiés côté serveur** :
   - chacun est validé avec `not_regex:/\R/` (pas de retour à la ligne) et une longueur de 120 au plus ;
   - toute clé déjà prise par **une autre fiche** (nom ou autre nom, activée ou non) est refusée, avec la raison renvoyée ;
   - une clé déjà présente sur la même fiche est ignorée (comportement actuel).
5. **Transfert** ne passe à oui qu'avec un numéro valide.

Le Log garde chaque action avec l'utilisateur.

**Réservation légère** (O30, D20) : à l'ouverture d'un dossier, `Cache::put("brand-request-open:{key}", jeton du poste, 90 s)`, renouvelé toutes les 60 s tant que le dossier est ouvert. La liste affiche « ouverte sur un autre poste » et la navigation saute ces demandes. Ce n'est pas un verrou : le 409 reste la garantie.

**Rafraîchissement** : au retour sur l'onglet et toutes les 30 s, sans déplacer la ligne sélectionnée (§ 8.2). Une demande traitée ailleurs pendant qu'on la lit affiche, dans le bandeau : « Traitée ailleurs à 14:05 : associée à Darty · Suivante ↵ ».

### 8.7 Calculs et performance (serveur)

**Index des marques** (A11, O36) : construit une fois, puis mis en cache avec pour clé `MAX(brands.updated_at)` et `COUNT(*)`. Il change donc dès qu'une fiche change, sans délai fixe. Il contient :
- une table de hachage clé → fiches, pour le nom et les autres noms ;
- une table numéro normalisé → fiches ;
- un index inversé pour les proches : mots, 5 premières lettres, longueur de la clé (pour Levenshtein ±2).

**Liste** : la pile de chaque demande est calculée avec cet index et gardée par demande. Le rafraîchissement de 30 s ne recalcule que ce qui a changé : demandes nouvelles ou traitées, ou index modifié.

**Dossier** : calculé à la demande, avec la demande précédente et la suivante préchargées.

**« Transferts vers ce numéro » (O33)** : calculé dans le dossier seulement, pour au plus 5 numéros, sur 90 jours (index sur `called_at` ; aucun index sur `brand_phonenumber`, A).

**Transferts sur 30 j de toutes les fiches** (palette) : une requête groupée, mise en cache 5 min (A22). C'est une aide au classement des résultats.

**Cible** : moins de 100 ms d'un dossier à l'autre (préchargé). Premier chargement de la liste mesuré en prod avant d'être fixé (A11).

**La garde de clé et les vérifications d'intégrité ne lisent jamais le cache** (§ 8.6).

### 8.8 Ajouts au kit (version 3), définis en clair et en sombre par les tokens de `theme.css`, contrôlés par `ui:check`

| Ajout | Définition | Clair | Sombre |
|---|---|---|---|
| **Focus, un seul style** (D18) | `:focus-visible` des contrôles et `.ui-input:focus` : bord `--acc-line` + halo 3 px `--acc-bg`. C'est le style actuel de `.find` (Live) ; la migration de `.find` se fera lors de l'harmonisation | `--acc-line` #cfd0fb, `--acc-bg` #f0f0fe | #3a3770, #1d1c3a |
| `.ui-btn.primary` (D10) | bouton principal | fond `--acc` #5048e5, texte #fff, survol `--acc-ink` | fond `--acc` #8d87ff, texte `--bg` #0f1115 |
| `.ui-input` | champ de 30 px | fond `--bg`, bord `--line-2`, texte `--tx`, indication `--tx-4` ; erreur : bord `--neg` | idem en tokens sombres |
| `.ui-chip` (D18) | pastille cochable, distincte de `.ui-tag` | décochée : fond `--bg`, **bord `--line-2`**, texte `--tx-2` ; cochée : fond `--acc-bg`, bord `--acc-line`, texte `--acc-ink`, **coche ✓** ; fait en `--tx-3` | décochée `--bg` / `--line-2` ; cochée `--acc-bg` #1d1c3a / `--acc-ink` #aaa5ff, ✓ |
| `.ui-switch` (D18, D25) | interrupteur 28×16, zone de clic de 30 px | non : piste `--tx-4` (contraste ≥ 3:1 contrôlé) ; oui : `--acc` ; pastille `--bg` ; `disabled` : opacité 0,45, curseur interdit | non `--tx-4` #767c86 ; oui `--acc` ; pastille `--bg` |
| `.ui-kbd` | étiquette de touche, 11 px, police à chasse fixe | fond `--bg-sub`, bord `--line-2`, texte `--tx-3` ; dans `.ui-btn.primary` : fond `rgb(255 255 255 / .18)`, texte #fff | fond `--bg-sub`, bord `--line-2`, texte `--tx-3` ; dans le principal : fond `rgb(0 0 0 / .2)`, texte `--bg` |
| `.r-sel` (D26) | ligne ou pile active | `box-shadow: inset 2px 0 0 var(--acc)`, fond `--acc-bg`, gardé au survol | idem en tokens sombres |
| `.ui-split` | deux volets (400 / 360 px + dossier), un seul volet sous 900 px | séparation `--line` ; `--top-h: 0` dans les volets | `--line` |
| `.ui-bar` | barre de décision collée en haut | fond `--bg`, bord bas `--line` | idem |
| `kit/UndoBar.vue` (D17) | bandeau des actions, au-dessus du lecteur, `aria-live="polite"` | fond `--tx` #1a1c21, texte `--bg`, lien `--acc-line` | **fond `--bg-muted` #1c2027, ombre `--shadow-pop`, texte `--tx`, lien `--acc-ink`** |
| `kit/BrandPicker.vue` | palette de 640 px sur `DetailDialog` + `.ui-opt` ; résultat actif `--bg-sub` | `--bg`, `--shadow-pop`, `--overlay` | idem en tokens sombres |
| `kit/AudioBar.vue` | lecteur collé en bas ; repère du nom en `--warn` | fond `--bg`, bord `--line`, piste `--line-2`, avancée `--tx` | idem, `--warn` #e3a853 |
| `kit/ShortcutSheet.vue` | fiche des touches (`?`), deux colonnes | `DetailDialog` | `DetailDialog` |
| `DetailDialog` (correction, D5) | `Échap` passe par la pile de priorité des touches (§ 8.3) | — | — |

### 8.9 Textes des états (D21, D24)
- Liste :
  - « Aucune demande en attente. »
  - « Aucune demande dans cette pile. · Passer à « Nom proche » (12) ↵ »
  - « Impossible de charger les demandes. Erreur : … »
- Dossier :
  - squelette pendant le chargement ;
  - « Impossible de charger la demande. Erreur : … »
- Lecteur : « Enregistrement introuvable. »
- Extrait : « Aucune réplique. »
- Chargement : liste en `ui-sk` (8 lignes) ; `ui-dim` au rechargement.

### 8.10 Cibles de temps (O35, recalculées), à mesurer sur la page réelle

Répartition historique en prod : 58 % de créations, 25 % d'associations, 16 % sans marque.

| Cas | Part estimée des 470 | Cible par demande | Total |
|---|---|---|---|
| Création (lire la source, vérifier) | 58 % ≈ 272 | 40–60 s | ≈ 3,8 h |
| Association en lot | ~12 % ≈ 56 (à confirmer : M3, M6) | 3 s | ≈ 3 min |
| Association une par une (recherche, désaccord) | ~13 % ≈ 62 | 15–25 s | ≈ 20 min |
| Sans marque | 16 % ≈ 75 | 5–10 s | ≈ 10 min |

**Total visé : environ 4 à 4,5 h**, contre 6 à 10 h aujourd'hui (estimation). Le gain principal porte sur la création : source et domaine visibles, transferts déjà faits vers le numéro (O33), nom prérempli (O34).

### 8.11 Ce qui n'est pas repris
- Le motif du classement sans marque (`ignore_reason`), retiré volontairement le 08/11.
- Une règle affichée « appeler ou non » : ce serait un seuil inventé.
- Les comptes par jour : aucune question de la page n'en a besoin (D27). Ils restent une mesure, M2.

---

## 9. Plan de la page : blocs et conventions

| Bloc | Question | Forme | Conventions reprises |
|---|---|---|---|
| En-tête | Q1 | `h1`, `.ui-seg` À traiter / Traitées, aside « plus ancienne » | T:41-43 |
| Recherche + piles | Q1, Q5 | `.ui-input`, 6 rangées `.r-sel` | Live L:847-851 (compteurs) |
| Liste | Q1, Q5 | `ui-table` deux niveaux, `.r-link`, `.r-sel` | D:362-368, `td.l.empty`, `ui-sk` |
| Barre de décision | Q3, Q4 | `.ui-bar`, `.ui-btn.primary`, `.ui-kbd` | § 8.8 |
| En-tête de la demande, candidates, associer | Q2, Q3 | `.lbl`/`.sub`, petit `ui-table` à 4 colonnes, `.ui-chip`, `.ui-switch` | L:1075-1126 |
| Ce qu'a dit le client, numéros | Q2, Q4 | `dl.facts`, petit `ui-table` | dates « 12 nov. 14:05 » (Q:95) |
| Créer | Q4 | `.ui-input`, `.ui-switch`, `.ui-chip` | § 8.8 |
| Récapitulatif | Q5 | `ui-table` dans `DetailDialog` | conventions § 5 |
| Traitées | Q6 | `ui-table` + `FilterPills` | D:328 |
| Bandeau, lecteur, palette, touches | — | `UndoBar`, `AudioBar`, `BrandPicker`, `ShortcutSheet` | § 8.8 |

Les définitions des motifs vont dans les infobulles ; aucun paragraphe d'aide.

---

## 10. Tableau des marques (`/brands`)

**Route** : `PATCH /data/brands/{brand}/flags` avec `{ can_transfer?, transfer_announcement? }`.
- Transaction avec `lockForUpdate` ; Transfert ne passe à oui qu'avec un numéro valide.
- Elle renvoie la marque à jour et son `updated_at`.
- Chaque changement est journalisé avec l'utilisateur.

**Révisé à la finition (N4)** : la liste est en lecture seule (règle du propriétaire « réglages dans les fiches, jamais d'interrupteur dans un tableau ») : Transfert et Message s'écrivent « oui » / « non », Message en `--tx-4` sous Transfert à non, « oui » en `--tx-3` pour un Transfert à oui sans numéro valide ; ils se changent dans la fiche (clic sur la ligne) ou dans le dossier d'une demande. Tableau en `ListTable` à colonnes fixes ; « désactivée » en étiquette à côté du nom (colonne Statut retirée, filtre gardé). Ce qui suit décrit l'état d'avant.

**Interrupteurs** (avant la finition) `.ui-switch` dans les colonnes Transfert et Message avant transfert :
- le clic ne se propage pas à la ligne ;
- zone de clic de 30 px ;
- en-têtes sur deux lignes ;
- sur téléphone, l'état est en texte, sans interrupteur.

**Transfert sans numéro** : l'interrupteur Transfert est `disabled`, avec l'infobulle « Sans numéro de transfert ».

**Transfert à non** (D25) : l'interrupteur Message garde son aspect normal ; la valeur s'affiche en `--tx-3`, avec l'infobulle « Lu seulement si Transfert ». Ce n'est pas l'état `disabled`, qui a un autre sens.

**Pas de confirmation.** Le changement est appliqué tout de suite ; si le serveur le refuse, l'interrupteur revient en arrière. `UndoBar` affiche « Darty : transfert coupé · Annuler u ».

**Autres noms** : colonne juste après Nom, avec les deux premiers puis « +N », et la liste complète en infobulle. Avec le filtre « Autres noms ajoutés depuis une demande », ceux qui viennent de `added_aliases` sont marqués d'un `ui-tag` « demande » (O39).

**Filtres ajoutés** (O21, O38, A3, § 11.5) :
- « Transfert sans numéro » ;
- « Numéro non comparable » (vide, mal formé : 19 en dev, hors `+32` et numéros courts) ;
- « Même nom qu'une autre fiche » (trié par nom) ;
- « Même numéro qu'une autre fiche » (trié par numéro normalisé) ;
- « Autres noms ajoutés depuis une demande ».

**Tour 2** : Statut n'écrit que « désactivée » (« — » sinon, N14) ; Type en français, valeur enregistrée en infobulle (D6) ; sur téléphone, Nom, Transfert et Message d'abord, fondu au bord droit (N5) ; Transferts 30 j et durée sur les seuls transferts arrivés à la marque, fiches jumelles par clé de nom (A1, A3).

Le reste du tableau est inchangé.

---

## 11. Décisions (coordinateur ; révisées quand une remarque l'exigeait)

1. **« Message avant transfert » vaut oui par défaut à la création.**
2. **Révisée au tour 2 (O23, A8, D19)** : annuler une création **supprime** la fiche si elle n'a eu aucun transfert ni aucune autre demande associée depuis. Sinon, la fiche reste active et le bandeau le dit.
   Raison : avec une désactivation, la clé restait prise et la garde de clé empêchait de recréer la marque correctement. Une fiche qui n'a jamais servi n'a rien à garder.
3. **Révisée au tour 1 (O16)** : « Réactiver la marque » est décochée par défaut, jamais en lot. Une fiche désactivée n'est jamais désignée d'office (O29).
4. **Pas d'association automatique.** Rien ne s'applique sans un geste. La sûreté passe par le lot exact (§ 8.1) et le cloisonnement du clavier (§ 8.3).
5. **Les 10 marques « Transfert oui » sans numéro** : un filtre les montre, rien n'est modifié en silence, et la nouvelle règle empêche d'en créer d'autres.

---

## 12. Mesures, tout dans 118dash

118dash lit la base et calcule tout lui-même (décision du propriétaire, 01/12). Il ne demande rien à voxnode118.

**Limite de ce poste** : seule la base de dev `118` y est lisible. Elle contient 33 demandes d'essai et pas de `brand_number_searches`. `p118` n'a ni demandes ni marques. Les chiffres de prod du § 6 viennent d'une lecture du 01/12.

| # | Mesure | Dev (01/12) | Prod |
|---|---|---|---|
| M1 | stock par ancienneté | 33 de plus de 14 j | à lire |
| M2 | demandes par jour (mesure, pas affichée) | 14 (dont 1 par le softphone) et 20 | à lire |
| M3 | pile 1 et lignes admissibles | impossible en dev | à lire |
| M4 | semblables (règle du § 8.1) | 1 paire : Vinted ~ Vinted France (mêmes mots) | à lire |
| M5 (A14) | pile 1 : admissibles au lot selon § 8.1, et causes d'exclusion (plusieurs fiches, désactivée, confiance, non officiel, surtaxé, nom différent, désaccord) | impossible en dev | à lire |
| M6 | piles 2 et 3 ; désaccords | pile 2 : 6, dont 3 à deux fiches (Vinted, Back Market, Europcar) ; pile 3 : 4 | à lire |
| M7 (A19) | ligne appelée ; « jamais nommée » | 118 500 : 28, Support : 5 ; **1** jamais nommée (« Mme Dupont ») ; 19 avec des noms entendus sans transcription (anomalie de la copie de dev) | à lire |
| M8 | `handled_by` distincts | seulement « softphone » | à lire : colonne « par qui » |
| M9 | fiches avec autres noms ; créées depuis une demande avec le message à non | 0 ; 0 | à lire |
| M10 | historique de l'appelant utile (appelants au format `^\+\d{8,}$` seulement) | données d'essai | à lire |
| M11 | ce qui distingue les demandes classées sans marque | 0 en dev | à lire |
| N1 | numéros des fiches (§ 8.1) | 1 086 `+33` comparables, 108 `+32`, 12 courts, 19 autres ; 63 numéros `+33` partagés par 146 fiches | à lire |
| N2 | fiches exclues | BACKUP (779), 5 fiches d'essai (696–700) | à vérifier en prod (mêmes id ?) |

M12 est retirée (A21) : le type par défaut est le type le plus fréquent de toutes les fiches, `service` (994 sur 1 840).

### Points ouverts (pour le coordinateur)
1. **Lecture de la prod** depuis ce poste : nécessaire pour M1–M11, N1 et N2, et pour développer sur des données réelles.
2. **Comptes nominatifs** : sans eux, pas de colonne « par qui ».
3. **Hors 118dash (A17)** : quand le softphone ré-enregistre le nom d'une demande déjà traitée, il la remet en attente mais garde `added_aliases` et les noms entendus de l'ancien nom. Ce n'est pas une demande à voxnode118, c'est un fait signalé : 118dash ignore `added_aliases` quand `brand_id` est nul.
