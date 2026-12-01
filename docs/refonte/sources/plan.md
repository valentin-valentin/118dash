# Sources : plan de la page

Méthode : CLAUDE.md, « Refonte d'une page : méthode OBLIGATOIRE ». Périmètre : `/sources` (Sources.vue, SourceForm.vue) et `/soldes` (Soldes.vue), réunis dans une seule page. `/soldes` redirige.
État : **étapes 0 à 2 faites (revue du plan, tour 1 : toutes les remarques traitées, voir revues.md) ; étape 4 (développement) faite le 01/12 ; étape 5 (revue de la page réelle par des agents neufs et voxnode118) à lancer par le coordinateur.** Le prototype HTML (étape 3) n'a pas été fait à part : la page a été construite directement avec le kit, sur la base locale (voir revues.md).

Base locale lue (copie, `DB_HOST` local) : appels jusqu'au 19/10/2026 (Franck jusqu'au 09/11). Les chiffres ci-dessous servent à juger la forme et les volumes ; la prod est à recouper (Q5).

---

## 0. Table rase

Sources, SourceForm et Soldes ne sont pas encore dans la refonte (absents de `config/ui.php`). Il n'y a donc rien à supprimer à cette étape. Les trois fichiers servent seulement d'inventaire. Ils seront remplacés à l'étape 4, pas retouchés.

---

## 1. Qui, quand, pour quelle décision

- **Qui** : le propriétaire et son associé. Ils gèrent les partenaires qui affichent nos numéros (Franck, Mehdi…) et les paient. Ce n'est pas une page des équipes du centre d'appels.
- **Quand** :
  - **Au moment de payer un partenaire**, toutes les une à trois semaines. Ce qu'on voit dans les mouvements de Mehdi :
    - on transfère d'abord le solde de « Mehdi 2 » vers « Mehdi » (16 transferts sur 16, toujours vers Mehdi ; recompté le 01/12) ;
    - puis on saisit un paiement sur Mehdi (environ 80 000 € à 130 000 €, souvent en USDT converti) ;
    - total observé : 43 mouvements en 6 mois.
  - **Quand un partenaire demande où il en est**, ou conteste un montant. On vérifie alors le solde et ses mouvements. Le partenaire voit aussi ses soldes et ses mouvements sur sa page publique `/partners/…`.
  - **À l'arrivée d'un partenaire** : on crée la source et sa clé API, puis on lui envoie le lien de documentation et le lien de sa page de stats.
  - **Quand les numéros manquent** (Dashboard, colonne « Sans numéro » du bloc Affichages par source) : on regarde la répartition de la source et les numéros libres, puis on ajuste les poids ou on ajoute des numéros (page Numéros).
- **Décisions** :
  - combien payer à qui, et maintenant ou plus tard ;
  - corriger un solde faux ;
  - changer la répartition ou les durées d'une source ;
  - donner ses accès à un partenaire.

## 2. Questions, dans l'ordre

1. **Combien doit-on à chaque source, et quand l'a-t-on payée pour la dernière fois ?**
2. **À quel rythme ce montant monte-t-il ?** Le reverse des 7 derniers jours, comparé aux 7 jours d'avant (revue O4).
3. **Que s'est-il passé sur ce solde ?** Les paiements, les ajouts, les transferts, avec leurs motifs.
4. **Ce solde est-il juste ?** On le recalcule à partir des appels et des mouvements.
5. **Comment la source est-elle réglée, et a-t-elle assez de numéros ?** Répartition, numéros libres et attribués, durées, reverse par appel, options de l'API.
6. **Comment donner ses accès au partenaire ?** Documentation API, page de stats, testeur.

---

## 3. Inventaire complet de l'existant (rien ne se perd)

### 3.1 `/sources` (Sources.vue, `SourceController@index/data/stats`)
| Élément | Contenu | Source / calcul |
|---|---|---|
| StatCard Total | nombre de sources (11) | `Source::count()` |
| StatCard Avec Fingerprint | 0 en base | `fingerprint = 1` |
| StatCard Numéro dédié | 0 en base | `only_dedicated_phonenumber = 1` |
| Recherche | nom ou clé API (LIKE) | `/data/sources?search=` |
| Col. ID | `#3` | `sources.id` |
| Col. Nom | pastille de couleur + nom | `name`, `color` |
| Col. Fingerprint | coche ou croix | `fingerprint` |
| Col. Numéro dédié | coche ou croix | `only_dedicated_phonenumber` |
| Col. Durée affichage | « 20m », « 4h », sinon défaut affiché « 20m (défaut) » | `display_duration_minutes`, sinon `assignment-defaults` (api.118.ae, cache 1 h, repli codé en dur 20/40) |
| Col. Durée réelle | idem | `real_duration_minutes` |
| Col. Numéros assignables | « N numéros » | somme, sur les couples de la répartition, des `phonenumbers` (hors supprimés) `assigned_at IS NULL AND will_be_deleted = 0` du couple |
| Col. Répartition | par couple : provider, company, %, « (w: N) », « N num. » | `sources_providers_companies.weight` / somme des poids ; numéros comme ci-dessus |
| Action Copier lien doc | `/api-documentation/{api_key}` dans le presse-papiers, puis `alert` | |
| Action Modifier | vers `/sources/{id}/edit` | |
| Bouton « URL Partenaire » | fenêtre : cases à cocher des sources (page en cours seulement), puis génération d'un lien `/partners/{ids}/{hash}` à copier, « Accès aux stats de N sources » | `POST /data/sources/generate-partner-url`. Hash = md5(ids triés + sel) : même lien à chaque fois, il ne se révoque pas |
| Bouton « Nouvelle source » | vers `/sources/create` | |
| Tri | ID, Nom | |
| Pagination | 50 par page, « Page 1 sur 1 · 11 résultats » | |

### 3.2 Formulaire `/sources/create`, `/sources/{id}/edit` (SourceForm.vue, `store`, `update`)
- Champs :
  - Nom* ;
  - Clé API* (unique) ;
  - interrupteurs Fingerprint et « Numéro dédié uniquement » ;
  - si Fingerprint est activé : « Limiter le nombre de numéros simultanés » et ce nombre (`max_concurrent_numbers`) ;
  - Payout par appel (`payout_call`) et Payout par minute (`payout_minute`) ;
  - Durée d'affichage et Durée réelle d'expiration, en minutes, avec les raccourcis 2h, 4h, 8h, 12h, 24h, 6j et le défaut en indication ;
  - Couleur (ColorPicker).
- Répartition provider-company :
  - total des poids, et une barre colorée des parts ;
  - une ligne par couple : couple*, poids* (≥ 1), payout facultatif. Un couple ne peut être choisi qu'une fois ;
  - ajouter, supprimer.
- À l'enregistrement, les lignes de répartition sont supprimées puis recréées (transaction).
- Boutons Annuler et Créer / Modifier. Après l'enregistrement : retour à `/sources` avec un message flash.
- Ce que le formulaire ne permet pas : supprimer une source. On ne l'ajoute pas.

### 3.3 `/soldes` (Soldes.vue, `SourcePaymentController`, `SourceController@balances`)
| Élément | Contenu | Source / calcul |
|---|---|---|
| Bloc « Soldes par source » | Source (pastille), Solde « 1 710,00 € », tri Source et Solde | `sources.solde` ; `last_payment_at` est calculé mais sa colonne est **commentée** |
| Actions par ligne | Paiement, Transférer, Recalculer | |
| Bloc historique | Date « 18/10/2026 14:22 », Source, Type (Credit / Debit en couleur), Montant signé « −17 940,00 € », Description | `/data/source-payments`, 50 par page, tri Date, Type, Montant |
| Filtres de l'historique | Sources (plusieurs), Type, Depuis, Jusqu'à, recherche dans la description | |
| Bouton « Nouveau paiement » | fenêtre : Source, Type (Debit par défaut, en rouge / Credit en vert), Montant (€), Description facultative | `POST /data/source-payments` : `credit` → solde + montant, `debit` → solde − montant (verrou sur la ligne) |
| Fenêtre Transférer | de (fixe, avec son solde), vers, montant (prérempli avec le solde s'il est positif), description | `POST /data/source-payments/transfer` : un débit « Transfert vers X — motif » et un crédit « Transfert depuis Y — motif » |
| Fenêtre Recalculer | « + Somme payout_source des calls », « + Total credits », « − Total debits », « = Solde théorique », « Solde actuel en base », Différence, puis « ✓ Le solde est correct » ou le bouton « Mettre à jour le solde avec la bonne valeur » | `GET /data/sources/{id}/recalculate` (jusqu'à 300 s), puis `POST …/sync-solde` |
| Erreurs | `alert()` | |

### 3.4 Données liées, hors de ces pages, à garder accessibles depuis la page
- Page publique du partenaire `/partners/{ids}/{hash}` (PartnerStats). Elle montre les **soldes**, les **mouvements avec leur description**, et une réconciliation au même calcul. Un motif saisi ici est donc **lu par le partenaire**.
- Documentation `/api-documentation/{api_key}`.
- Testeur API (`/api-tester`) : choix de la source par sa clé.
- Numéros (`/phonenumbers`) : filtres `only_source_id` (source dédiée) et `source_id` (source actuelle).
- Appels (`/calls?source_id=`).
- Dashboard : bloc « Affichages des numéros, par source » et sa fenêtre jour par jour. Les filtres sont dans l'adresse.

### 3.5 Volumes réels (base locale)
- **11 sources.** 5 ont des appels en octobre : Interne, Franck, Mehdi, Mehdi 2, 118500. Franck 2 n'en a plus depuis septembre. Test, Test 2, Test 3 : une poignée d'appels de test. 11876 n'a plus d'appel depuis le 13/08/2024, RTBE depuis le 21/11/2025.
- **Deux paires partagent un nom** : Franck / Franck 2, Mehdi / Mehdi 2. FilterPills les regroupe déjà, par le nom sans chiffre final.
- **Répartition** :
  - 0 à 2 couples par source ;
  - Mehdi a Next Tel (poids 4) et Vantage (poids 1) ; Mehdi 2 a Next Tel (3) et Vantage (1). Les deux sources puisent donc dans les **mêmes** numéros ;
  - 118500, 11876 et RTBE n'ont aucun couple.
- **Soldes** :
  - Franck 420 294 € ;
  - Franck 2 27 594 € ;
  - Mehdi −32 290 € ;
  - Mehdi 2 1 710 € ;
  - toutes les autres sources : 0 €.
- **Mouvements** : 43 (du 11/05 au 18/10/2026), dont 32 lignes de transfert (16 paires Mehdi 2 → Mehdi, recompté le 01/12 par la règle « même seconde, même montant »), 9 paiements et 2 ajouts, sur Mehdi et Mehdi 2 seulement.
- **Reverse par mois** (somme de `payout_source`, `calls.source_id`) :

  | Source | Juillet | Août | Septembre | Octobre |
  |---|---|---|---|---|
  | Franck | 34 197 € | 38 811 € | 41 718 € | 50 502 € |
  | Mehdi | 76 341 € | 56 637 € | 61 116 € | 35 850 € (au 19/10) |
  | Mehdi 2 | 60 477 € | 26 229 € | 23 664 € | 22 743 € |
  | Interne | 118 513 € | 86 581 € | 71 454 € | 54 970 € |

  3,00 € par appel dans presque tous les cas.

---

## 4. Définitions, sources, plausibilité

| Donnée | Définition exacte (lue dans le code) | Plausibilité |
|---|---|---|
| **Solde** (`sources.solde`) | Montant cumulé que nous devons à la source. Il monte avec le reverse de chaque appel (écrit hors de 118dash, voir Q1). Un ajout manuel (`credit`) l'augmente ; un paiement (`debit`) le diminue. | Recalcul sur la base locale. Concorde pour Franck, Franck 2, Mehdi (650 388 + 479 567 − 1 162 245 = −32 290) et Mehdi 2 (410 277 − 408 567 = 1 710). **Suspect : Interne** (655 658,40 € de reverse, solde 0) et **118500** (1 196,38 €, solde 0) : « Recalculer » proposerait d'écrire ces montants (Q2). **Franck** : 420 294 € dus, aucun paiement saisi en 11 mois (Q3). |
| **Solde attendu** | `SUM(calls.payout_source WHERE source_id = S)` + ajouts − paiements, sur tout l’historique, appels de test exclus (scope global de `Call`, Call.php:24). Concorde si l'écart est inférieur à 0,01 €. Glossaire §2 « Soldes des sources ». | Voir la ligne ci-dessus. |
| **Dernier paiement** | Date et montant du dernier `debit` qui n'est **pas un transfert**. Un transfert = un `debit` et un `credit` de **même seconde, même montant, sources différentes** (une seule règle pour toute la page, O11 ; elle ne dépend pas du texte du motif). L'ancien « last_payment_at » prenait tout mouvement, transferts compris. | Mehdi : 80 000 € le 05/10/2026. Mehdi 2 : aucun paiement (seulement des transferts). |
| **Reverse 7 jours** (nouveau, remplace « Reverse du mois » : revue O4) | `SUM(calls.payout_source)`, `calls.source_id = S`, appels de test exclus, `called_at` dans les 168 h jusqu'à maintenant ; comparé aux 168 h d'avant. Même règle que le solde : `calls.source_id` seul (glossaire, « Source d'un appel »). | Base locale, 168 h jusqu'au 19/10 18:00 UTC (20 h à Paris), recompté le 01/12 par la page (maintenant figé) et par une requête SQL directe, mêmes chiffres : Franck 23 538 € (8 174 appels) contre 19 353 € (+21,6 %), Mehdi 13 416 € contre 13 809 € (−2,8 %), Mehdi 2 8 706 € contre 10 329 € (−15,7 %), Interne 9 864,17 € contre 27 189,33 € (−63,7 %) ; total 55 524 €. (Les anciens chiffres de cette case étaient pris à 20 h UTC.) Base `p118` : aucun `source_id` ni `payout_source` sur ses appels récents, et pas de tables `sources` / `phonenumbers` : inutilisable pour ce bloc. NULL = pas de reverse calculé (S4), compté 0 dans la somme. |
| **Reverse depuis ce paiement** (nouveau, fiche) | Même somme, `called_at` après la date du dernier paiement. | Mehdi depuis le 05/10 14:48 : 28 257 €. |
| **Numéros libres** (remplace « assignables ») | Règle de l'API (réponse S7) : numéro d'un Provider · Company de la source, non supprimé, `will_be_deleted = 0`, libre (`source_id IS NULL`), hors numéros TelOn (`providers.driver = 'tel_on'`, ignorés par l'API tant que notre serveur ne peut pas prendre l'appel, S7 ; revue O2 du tour 3 de la page réelle : Interne et Test 3 passent de 94 à 0, total distinct 292 → 198 le 01/12), `sip_registered = 1` ; « Seulement ses numéros dédiés » : `only_source_id = S`, sinon `only_source_id IS NULL`. Même règle dans la liste, la fiche et le formulaire (revue A6). Par source : numéros distincts de ses Provider · Company ; « partagés » si l'un d'eux sert aussi une source d'un **autre** partenaire (revue O10, infobulle : avec qui). Partenaire et Total : numéros distincts, jamais une somme. | Recompté le 01/12 (revue A12), règle S7 de voxnode118 (`source_id IS NULL`, `sip_registered = 1`, `will_be_deleted = 0` ; dédiés : `only_source_id = S`, sinon NULL) : Next Tel 88, Vantage 99 (Mehdi et Mehdi 2 : 187 distincts), Interne 94, Franck 14 ; toutes sources : 295 distincts. L'ancienne page comptait Next Tel et Vantage deux fois (Mehdi et Mehdi 2). |
| **Numéros attribués** (nouveau) | Numéros que la source détient en ce moment : `phonenumbers.source_id = S` et `real_expires_at` dans le futur (`Phonenumber::platformState`, l. 170). | Base locale (copie figée) : 3 à 4 par source. À recouper en prod. |
| **Part de la répartition** | poids / somme des poids de la source, en %. | 4 / 5 = 80 % pour Next Tel chez Mehdi. |
| **Reverse par appel** (`payout_call`) | En € par appel. Reverse d'un appel = `payout_call + durée × payout_minute / 60` (S10). Le « payout » du Provider · Company n'est **pas** un reverse : c'est notre **tarif CA** en €/h (S10), affiché « Tarif CA » dans la fiche et le formulaire (revues N1, O1, A1). | 3,00 € pour Franck, Mehdi et leurs « 2 », comme `payout_source` (78 531 appels à 3,00 € depuis septembre). |
| **Durée d'affichage / durée réelle** | Minutes. Vide = défaut de `api.118.ae/api/assignment-defaults` (Q6 et Q9 pour le sens exact). | Base : 20 et 70 min pour les sources actives. |
| **Fingerprint, limite simultanée, numéros dédiés seulement** | Options de l'API d'attribution, sens exact en Q8. | Aucune source n'a Fingerprint ni Numéros dédiés seulement. Interne a une limite de 5 sans Fingerprint : valeur conservée mais **cachée** par l'ancien formulaire. |
| **Dernier appel** (nouveau, sous le nom) | `MAX(calls.called_at)` avec `calls.source_id = S`, hors tests (index `calls_source_id_foreign`). Montre qu'une source ne sert plus, sans inventer de statut « inactive ». | 11876 : août 2024 ; RTBE : novembre 2025. |

**Chiffres suspects, à expliquer avant tout affichage** (règle de CLAUDE.md) :
- le solde d'Interne et de 118500 (Q2) ;
- celui de Franck (Q3) ;
- le NULL de `payout_source` (Q4).

Revue O3 : la ligne Total additionne tous les soldes affichés (chaque ligne montre le solde enregistré, un fait) ; le doute se lève ligne par ligne avec « Vérifier le solde ». Les questions Q2 à Q4 restent ouvertes.

---

## 5. Frictions de l'existant

1. **Deux pages pour un même objet.** On paie sur Soldes et on règle la source sur Sources. Aucune des deux ne montre le reverse qui fait monter le solde.
2. **Cartes à gros chiffres inutiles.** « Total 11 », « Avec Fingerprint 0 », « Numéro dédié 0 ».
3. **Mots techniques ou anglais.**
   - « Credit / Debit », « Payout », « w: 4 », « Fingerprint », « assignables » ;
   - « Somme payout_source des calls », « Total credits (source_payments) », « Solde actuel en base ».
4. **Erreurs de saisie de type.** Le paiement s'ouvre sur « Debit » en rouge, à côté de « Credit » en vert, et rien n'annonce l'effet sur le solde. Cas observés :
   - « Virement Adex EUR » saisi en crédit de 70 000 €, corrigé une minute plus tard par un débit de 140 000 € « Erreur crédit 70k » ;
   - « Paiement 1000€ » saisi en crédit.
5. **Le motif est montré au partenaire sans que la saisie le dise** (exemple : « Erreur crédit 70k »).
6. **Le recalcul peut écrire un montant énorme d'un clic.** Interne passerait de 0 à 655 658 €, sans confirmation qui dise ce qui va changer.
7. **Le transfert répété ne se souvient pas.** 13 transferts sur 13 de Mehdi 2 vont vers Mehdi, mais il faut rechoisir la destination à chaque fois.
8. **Numéros assignables faux** (§4) : comptés deux fois entre sources du même couple, numéros dédiés ignorés.
9. **Dernier paiement calculé mais caché**, et faux s'il était montré (transferts compris).
10. **« URL Partenaire » limitée à la page affichée.** Elle ne pré-coche pas Mehdi et Mehdi 2 ensemble.
11. **Aucun lien vers les objets liés.** Ni vers les numéros de la source, ni vers ses appels, ni vers ses affichages (Dashboard), ni vers le testeur API avec cette source.
12. **Retours de l'interface.** `alert()` pour une copie ou une erreur ; pagination « Page 1 sur 1 » pour 11 lignes ; colonne ID inutile.
13. **Valeur cachée par le formulaire.** Il cache la limite simultanée quand Fingerprint est coupé, mais la valeur reste en base (Interne : 5).
14. **Durée par défaut affichée même si l'API est hors ligne.** Le repli codé en dur (20 et 40 min) est présenté comme le vrai défaut.

---

## 6. Plan de la page neuve (révisé après la revue du plan, tour 1 : voir revues.md)

Deux pages, une seule entrée de menu : la **liste** `/sources` (combien doit-on à qui, à quel rythme, tous les mouvements) et la **fiche** `/sources/{id}` (tout sur une source : solde, mouvements, vérification, répartition, réglages, accès). Les actions s'ouvrent dans des fenêtres `DetailDialog fit`, **un seul niveau** (D1).

**Conventions reprises** (conventions.md) :
- en-tête `.ui-head` §1 ; titre de bloc `.ui-sec` (titre, sous-titre en minuscules, outils à droite) §1 ;
- tableau `ModelTable` §2 : `.v` / `.d`, libellé `.lbl` + `.sub`, chiffres à droite, groupes `tr.grp` à filets (comme Service), ligne Total `.r-total` **en tête**, lignes `.r-link` (aucune ne reste marquée) ;
- infobulles d'en-tête pour les définitions, aucun paragraphe d'aide (§2, §7) ; infobulle de cellule « Comparé : 41 718 € (+21,1 %) » (D:49) ;
- formats §6 : « 1 234 € » sans décimale dans les tableaux de synthèse ; **centimes** pour les lignes de mouvement, le solde de la fiche, la vérification et les fenêtres (D3 et D9) ; dates « 18 oct. 14:22 », année ajoutée si ce n'est pas l'année en cours (Q:95) ;
- « — » si vide ; zéros en gris (T8) ; écart `variation()` en gris (volume sans sens de qualité) ;
- `dl.facts` pour les faits (Live, L:1178) ; recherche `.find` (L:1204).

### Liste `/sources`

**En-tête** : `h1` « Sources ». Pas de période (le seul chiffre de période est glissant). À droite : « Nouveau mouvement » (geste le plus fréquent, D3), « Lien de stats » (ancienne « URL Partenaire »), « Nouvelle source ».

**Bloc 1 « Soldes »** (questions 1, 2, 5)
- Sous-titre : « reverse des 7 derniers jours, comparé aux 7 jours d'avant ». Outils : recherche `.find` (nom ou clé API).
- Tableau à groupes :

| Groupe | Colonne | `.v` | `.d` | Infobulle d'en-tête |
|---|---|---|---|---|
| — | Source | pastille de couleur + nom | `.sub` « dernier appel 19 oct. » ou « aucun appel » | |
| Argent | **Solde** (colonne clé, gras) | « 420 294 € », « −32 290 € » | Total : « dont −32 290 € d'avance » | « Montant dû à la source : reverse de ses appels, plus les ajouts, moins les paiements ; négatif : avance versée » |
| | Dernier paiement | « 5 oct. » | « 80 000 € » | « Dernier paiement versé, hors transferts entre sources » |
| | Reverse 7 jours | « 13 098 € » | écart « −5,3 % » (gris) ; cellule : « Comparé : 13 833 € (−5,3 %) » | « Reverse des appels de la source sur les 7 derniers jours (jusqu'à maintenant), comparé aux 7 jours d'avant » |
| Numéros | Attribués | « 4 » | | « Numéros que la source détient en ce moment » |
| | Libres | « 117 » | « partagés » si un Provider · Company sert aussi une autre source | « Numéros libres chez ses Provider · Company (hors numéros dédiés à une autre source) ; partagés : les mêmes numéros servent aussi d'autres sources » |
| Réglages | Reverse / appel | « 3,00 € » | | « Reverse fixé pour un appel de la source » |
| | Affichage | « 20 min » ; vide : défaut en gris + `.d` « défaut » | | « Durée d'affichage d'un numéro ; défaut : réglage général de l'API » |
| | Durée réelle | « 1 h 10 » | | « Durée pendant laquelle le numéro reste à la source » |
| | Options | « Visiteur exigé · max 5 simultanés · dédiés seulement », sinon « — » | | « Visiteur exigé : l'API exige un identifiant du visiteur (fingerprint ou IP) · max N simultanés : nombre de numéros en même temps (Q8) · dédiés seulement : seulement les numéros qui lui sont dédiés » |

- **Partenaires** (O1, D4) : les sources dont le nom sans chiffre final est le même (règle des groupes de FilterPills) forment un partenaire : rangée `.r-sub` « Mehdi » / `.sub` « 2 sources », avec la somme des soldes et des reverses, les numéros attribués additionnés, les libres **distincts** ; ses sources en retrait (`td.l.in`) dessous, cliquables. Une source seule n'a pas de rangée de partenaire.
- **Ligne Total** en tête, « 11 sources » : Solde = somme de **tous** les soldes affichés, `.d` « dont −32 290 € d'avance » s'il y a des soldes négatifs (infobulle : dû et avancé) ; Reverse 7 jours = somme et écart ; Attribués = somme ; Libres = numéros distincts ; Dernier paiement et Réglages : « — » (O3, D4c).
- **Tri** : par défaut Solde décroissant (on paie d'abord ce qui est dû) ; en-têtes triables Source, Solde, Dernier paiement, Reverse 7 jours. Le tri s'applique aux partenaires (sur leur somme) puis aux sources dans chaque partenaire (D8).
- **En bas** : les sources au **solde nul et sans appel depuis 30 jours**, sous une rangée « Solde nul, aucun appel depuis 30 jours » (O2, D8). Une source qui a un solde reste à sa place.
- **Clic** sur une source : sa fiche `/sources/{id}`.

**Bloc 2 « Mouvements »** (question 3), ancre `#mouvements`
- Sous-titre : « 43 mouvements » (avec les filtres).
- Outils (D6) : `.ui-seg` Tous / Paiements / Ajouts / Transferts ; menu Source (groupes en tête) ; recherche `.find` dans le motif ; Du / Au (dates).
- Colonnes : Date « 18 oct. 14:22 » (`.sub` : auteur quand il est connu, O6) ; Source ; Mouvement « Paiement », « Ajout », « Transfert » ; Montant au centime ; Motif.
- **Transferts** (D10) : une seule ligne « Mehdi 2 → Mehdi », montant sans signe. Paiement : « −80 000,00 € » ; ajout « +7 110,00 € ».
- Tri : Date et Montant (serveur), date décroissante par défaut, départage par `id` (O9).
- 50 lignes, puis « 50 de plus » (pas de pages).
- Clic sur une ligne : fenêtre « Modifier le motif » (O12).
- Couleur : aucune (le signe suffit, rouge = dégradation seulement).

### Fiche `/sources/{id}` (questions 1 à 6)

**En-tête** : lien « Sources » au-dessus (retour) ; `h1` pastille + « Mehdi » ; à droite : « Paiement », « Transférer », « Modifier » (vers le formulaire).

1. **Solde** (questions 1, 2, 4). Outils : « Vérifier le solde » (fenêtre), « Ses appels › » (`/calls?source_id=ID`, O8). Faits (`dl.facts`) :
   - Solde « −32 290,00 € » ;
   - avec le partenaire, s'il a plusieurs sources : « Mehdi et Mehdi 2 » → « −30 580,00 € » ;
   - Dernier paiement « 80 000 € le 5 oct. » (auteur si connu) ;
   - Reverse depuis ce paiement « 28 257 € » (O4) ;
   - Reverse 7 jours « 13 098 € · 7 jours d'avant : 13 833 € » ;
   - Dernier appel « 19 oct. 19:24 ».
2. **Mouvements** : le bloc 2 filtré sur la source, lignes signées (un transfert : « Transfert vers Mehdi », « −17 940,00 € »), mêmes outils sans le menu Source.
3. **Répartition des numéros** (question 5). Outils : « Ses numéros › » (`/phonenumbers?source_id=`), « Numéros dédiés › » (`?only_source_id=`). Tableau : Provider · Company ; Poids ; Part « 80 % » ; Reverse / appel (du Provider · Company, s'il est fixé) ; Libres (`.d` « partagés avec Mehdi 2 ») ; Attribués à cette source. Total en tête. Vide : « Aucun Provider · Company : la source ne reçoit pas de numéro. »
4. **Réglages**. Outils : « Modifier ». Faits : Reverse par appel, Reverse par minute, Durée d'affichage, Durée réelle (« 20 min, défaut » si vide), Identifiant du visiteur exigé (Oui / Non), Numéros simultanés au plus (montré même si l'identifiant n'est pas exigé : la valeur existe), Seulement ses numéros dédiés, Créée le.
5. **Accès du partenaire** (question 6, D11). Faits : Documentation API (lien), Page de stats (lien de la source, et lien du partenaire « Mehdi et Mehdi 2 » s'il existe), Testeur API (lien), Clé API (masquée au milieu) ; une icône Copier par ligne. Outil : « Lien pour plusieurs sources » (fenêtre).

### Fenêtres de saisie (D7)
Anatomie commune (`DetailDialog fit`, `kit/Field`, `kit/Btn`) :
- libellés au-dessus des champs ; champs de 30 px ; montant aligné à droite, suffixe « € » ; focus sur le montant à l'ouverture ;
- aperçu de l'effet en `dl.facts` sous les champs ;
- pied : erreur d'envoi (texte rouge, au-dessus des boutons), Annuler puis le bouton principal à droite ; Entrée valide ;
- envoi : bouton désactivé, libellé « Enregistrement… » (pas de double saisie) ; succès : fenêtre fermée, chiffres rechargés.

**Nouveau mouvement** (en-tête de la liste ; « Paiement » et « Transférer » de la fiche l'ouvrent sur le bon choix) :
- `.ui-seg` Paiement versé (par défaut) / Ajout au solde / Transfert ;
- Source (liste groupée par partenaire) ; pour un transfert : De, Vers (prérempli avec la **dernière destination** d'un transfert depuis cette source, règle O11), montant prérempli avec le solde de départ s'il est positif ;
- Montant ; Motif (aide : « visible sur la page du partenaire ») ;
- rappel (O6) : « Dernier paiement : 80 000 € le 5 oct. » ;
- aperçu : « Solde de Mehdi : −32 290,00 € → −112 290,00 € » (deux lignes pour un transfert) ;
- bouton : « Enregistrer le paiement », « Ajouter au solde », « Transférer » ;
- après un transfert (O7) : « Transfert enregistré. » et le nouveau solde de la destination, boutons « Fermer » et « Saisir un paiement pour Mehdi ».

**Vérifier le solde** : calcul en `dl.facts` (Reverse de tous ses appels ; + Ajouts ; − Paiements ; = Solde attendu ; Solde enregistré ; Écart). Pendant le calcul : « Calcul en cours… » (jusqu'à 300 s). Écart nul : « Le solde est juste. » Écart : bouton « Remplacer le solde… », puis 2e étape **dans la même fenêtre** : « Remplacer 0,00 € par 655 658,40 € ? » Confirmer / Annuler (D1).

**Modifier le motif** : le motif seul ; pour un transfert, les deux lignes (préfixe gardé). Aide : « visible sur la page du partenaire ».

**Lien de stats** : toutes les sources à cocher, groupes en tête (comme FilterPills) ; lien à copier. Depuis la fiche : pré-cochée sur la source.

**Copier** : icône qui devient une coche « Copié » 1,5 s (`kit/CopyButton`) ; échec : « Copie impossible ».

### États (D2)
| Où | Chargement | Rechargement | Vide | Erreur |
|---|---|---|---|---|
| Soldes | 8 lignes `ui-sk` | `.ui-dim` | « Aucune source. » ; recherche : « Aucune source pour « … ». » | « Impossible de charger les sources. Erreur : … » |
| Mouvements | 6 lignes `ui-sk` | `.ui-dim` | « Aucun mouvement. » ; filtré : « Aucun mouvement avec ces filtres. » | « Impossible de charger les mouvements. Erreur : … » |
| Fiche | `ui-sk` dans chaque bloc | — | répartition vide (ci-dessus) | « Impossible de charger la source. Erreur : … » |
| Fenêtres | « Calcul en cours… » (vérification) | — | — | sous les champs, en rouge, sans `alert` |

Téléphone (390 px) : colonne Source figée (`.ui-table.pin`), le tableau défile dans sa carte ; titres et outils passent à la ligne (theme.css) ; fenêtres pleine largeur (DetailDialog) ; faits sur 130 px de libellé. Sombre : tout en variables du thème (demande au coordinateur : config/ui.php).

### Formulaire `/sources/create`, `/sources/{id}/edit` (page, largeur de formulaire)
- Tous les champs du §3.2, mots du métier : Nom, Clé API, Couleur ; Reverse par appel, Reverse par minute ; Durée d'affichage et Durée réelle (minutes, raccourcis 2 h, 4 h, 8 h, 12 h, 24 h, 6 j ; le défaut en indication) ; Identifiant du visiteur exigé, Numéros simultanés au plus (champ toujours visible : la valeur existe, Interne : 5), Seulement ses numéros dédiés.
- Répartition : tableau éditable : Provider · Company, Poids, Part (calculée en direct), Reverse / appel, Libres (lecture), Supprimer ; « Ajouter un Provider · Company ».
- Annuler / « Créer la source » ou « Enregistrer ». Après l'enregistrement : la fiche `/sources/{id}`.
- Pas de bouton « Générer » la clé (D5 : sans réponse à Q12).

### Adresses
- `/sources` : la liste ; `/sources#mouvements` : le bloc Mouvements.
- `/sources/{id}` : la fiche ; `/sources/{id}#mouvements`.
- `/soldes` → redirection 301 vers `/sources#mouvements`.
- `/sources/create`, `/sources/{id}/edit` : le formulaire.
- Endpoints : `GET /data/sources` (liste complète, sans pages), `GET /data/sources/{id}` (fiche), `GET /data/source-payments` (refait : `source_id`, `kind`, `search`, `from`, `to`, `sort`, `dir`, `limit`), `POST /data/source-payments`, `POST /data/source-payments/transfer`, `PATCH /data/source-payments/{id}` (motif), `GET /data/sources/{id}/recalculate`, `POST /data/sources/{id}/sync-solde`, `POST /data/sources/generate-partner-url`. Retirés : `/data/sources/stats`, `/data/sources/balances`, `/data/source-payments/filter-options` (plus aucun appelant).
- **Parcours** : menu (Catalogue › Sources) ; Dashboard (fenêtre d'une source, demande au coordinateur) ; Numéros (nom de la source). On repart vers Appels, Numéros, la page partenaire, la documentation et le testeur.

### Décisions (métier, avec leur raison)
- **D1. Une seule entrée, deux niveaux (liste, fiche).** Le solde, son rythme et les réglages concernent le même partenaire ; la fiche est une page parce qu'elle a cinq blocs (revue D1).
- **D2. « Paiement versé » / « Ajout au solde » au lieu de Debit / Credit**, avec un aperçu chiffré, à cause des erreurs observées (friction 4). Les valeurs en base ne changent pas.
- **D3. Centimes** : arrondi à l'euro dans les synthèses ; centimes dans les mouvements, la fiche, la vérification et les fenêtres.
- **D4. Pas d'annulation d'un mouvement** : une saisie inverse suffit, l'aperçu évite l'erreur ; le motif seul se corrige (O12).
- **D5. Pas de bouton « Générer » la clé** tant que Q12 est sans réponse.
- **D6. Reverse 7 jours** (et non du mois) : on paie toutes les une à trois semaines, et un mois commencé vaut zéro le 1er (revue O4).
- **D7. Pas de suppression de source ni de statut « inactive »** : le dernier appel suffit.
- **D8. Partenaire = nom sans chiffre final** (règle déjà en place dans FilterPills et la page de stats de groupe). Aucune donnée en base ne relie deux sources : c'est la règle du panel, pas une nouvelle.

---

### Répartition des numéros (retour du propriétaire, 01/12)
- **Liste** : colonne « Répartition » (groupe Numéros) : par couple, pastilles colorées du provider et de la company (`.ui-ctag`), part, numéros libres du couple ; clic = éditeur rapide. Tableau `.dense` ; réglages réunis en une colonne « Réglages » (reverse par appel · durée d'affichage · durée réelle ; dessous : durées par défaut, options) ; sous-ligne « appel 19 oct. ».
- **Éditeur rapide** (liste et fiche, même composant) : poids au clavier, part en direct, ajout par recherche, retrait (confirmé seulement si des numéros du couple sont attribués), tarif CA en second plan ; Entrée / ⌘↵ enregistre, Échap annule ; bandeau « Annuler ». Écriture : `PUT /data/sources/{id}/split`, validée côté serveur, tout ou rien.
- **Fiche** : bloc Répartition juste sous Argent, pastilles colorées, « Modifier la répartition ».
- Règle inchangée (S11) : le poids règle l'ordre d'essai, pas une exclusivité (infobulle).

## 7. Demandes à voxnode118

Questions envoyées le 01/12 à la session voxnode118-6e (Q1 à Q11). Les réponses arriveront à la session 118dash principale. **Sans réponse à ce jour.**
- **Q1.** Qui écrit `sources.solde` au fil des appels, quand, avec quels filtres ?
- **Q2.** Interne (655 658,40 € de reverse, solde 0) et 118500 (1 196,38 €, solde 0) : voulu ou erreur ? Écart attendu en prod pour chaque source. *Le reverse d'Interne (3 € par appel, environ 55 000 à 118 000 € par mois) compte aussi dans le Bénéfice du Dashboard : à vérifier.*
- **Q3.** Franck (420 294 €) et Franck 2 : aucun paiement saisi. Le solde est-il fiable, Franck est-il payé hors du panel ?
- **Q4.** `payout_source` NULL : zéro ou non calculé ?
- **Q5.** Chiffres de prod par source (solde, somme du reverse, ajouts, paiements, dernier mouvement, reverse du mois et du mois précédent à jour égal), pour vérifier la plausibilité.
- **Q6.** `api.118.ae/api/assignment-defaults` : est-ce toujours la bonne source pour les durées par défaut, et quelles sont leurs valeurs ?
- **Q7.** Règle exacte d'un numéro attribuable : `only_source_id`, `will_be_deleted`, routage en erreur… et effet de « numéros dédiés seulement ».
- **Q8.** Fingerprint et limite simultanée : par visiteur ou pour toute la source ?
- **Q9.** Sens exact de la durée d'affichage et de la durée réelle.
- **Q10.** Lequel de `payout_call`, `payout_minute` et du payout du couple calcule `payout_source`, et dans quel ordre ?
- **Q11.** Tirage par poids : parmi les couples qui ont un numéro libre, ou parmi tous ?
- **Q12** (à poser) : format imposé de la clé API ?
- **Q13** (nouvelle, revue O6) : ajouter `source_payments.user_id` (BIGINT UNSIGNED NULL, clé vers `users.id`, `ON DELETE SET NULL`) : l'auteur d'un paiement, d'un ajout ou d'un transfert. 118dash l'écrit et l'affiche dès que la colonne existe (lu par `Schema::hasColumn`, comme `calls.is_test`) ; rien à faire d'autre.
- **Q14** (nouvelle, finition 1, revue D9) : une source « de test » (Test, Test 2, Test 3) se reconnaît-elle autrement que par son nom (champ, réglage, absence de reverse) ? Si oui, la mention « avec … » des libres partagés pourrait ne plus nommer les sources de test.
- **Q15** (nouvelle, finition 3, revue O4) : qui attribue des numéros TelOn (`providers.driver = 'tel_on'`) à Interne (670 attributions dans `assignment_history`, 3 en cours le 19/10 à 20 h), alors que l'API d'attribution ne les donne pas (S7) ? La réponse dira quoi écrire dans l'infobulle des Attribués d'Interne, et si ces numéros doivent compter dans les libres.

## 8. Demandes au coordinateur

Tenues dans `revues.md`, section « Demandes au coordinateur » (config/ui.php, menu, styles des champs du kit, testeur API, lien depuis le Dashboard, DetailDialog).

## 9. Revue du plan

Tour 1 fait (utilisateur, designer) : 2 bloquantes, 15 importantes, 8 mineures ; toutes acceptées ou rejetées avec leur raison dans `revues.md`. Ce §6 est la version révisée. voxnode118 n'a pas relu (Q1 à Q13 sans réponse).

## Note du coordinateur (nuit du 1er au 2/12)
- Ne contacte jamais voxnode118. Les questions de fonctionnement lui sont posées par le coordinateur, regroupées, et ses réponses seront reportées ici.
- Volumes et plausibilité (données récentes de prod) : lis la copie locale `p118` en lecture seule, en passant DB_DATABASE=p118 en variable d'environnement de la commande seulement (jamais dans .env). Elle contient des numéros d'appelants : n'en recopie aucun dans un fichier.

## Réponses de voxnode118 (fonctionnement, vérifié dans le code et en prod ; reportées par le coordinateur)
- **S1. Qui écrit sources.solde.**
  - app:compute-source-payouts, toutes les 5 min. Appels pris : non test, non calculés, source renseignée et différente d'Interne (id 1), durée renseignée, appelés entre maintenant − 10 jours et maintenant − 45 min. Il écrit payout_source et ajoute le montant au solde, dans la même transaction, seulement si le montant est > 0.
  - Les mouvements (SourcePayment::record) : crédit +, débit −.
  - Le bouton sync-solde (Recalculer).
  - Un appel sans source ou sans durée pendant ses 10 premiers jours n'est jamais calculé.
- **S2. Interne et 118500.**
  - Interne est exclu du calcul en dur : son solde ne bouge jamais, c'est voulu. Pourtant 229 476 de ses appels ont un payout_source (765 643 € depuis le 09/03), écrit chaque jour par un processus non identifié (question pour le propriétaire). **Réponse du propriétaire (01/12)** : ce sont les dépenses Google Ads, importées chaque nuit ; elles comptent dans le Bénéfice. Liste et fiche le disent (sous-ligne « Google Ads » / « dépenses Google Ads » et infobulle) ; aucun calcul changé.
  - 118500 : 822 appels valorisés en mars (1 196 €), avant l'existence de la colonne solde ; la source n'a aucun tarif aujourd'hui.
  - **Décision du coordinateur :** « Recalculer » n'est pas proposé pour Interne (le calcul l'exclut, le recalcul écrirait 765 k€ faux). Pour 118500, l'aperçu du recalcul montre l'écart et dit pourquoi (appels valorisés avant le suivi du solde), et l'écriture reste une confirmation explicite.
- **S3. Franck.** Aucun paiement hors panel dans le code. Son solde est exactement la somme de ses payout_source (recalé une fois). Payé ailleurs ? Question pour le propriétaire ; la page affiche le solde tel quel.
- **S4. payout_source NULL n'est pas 0.** NULL = pas de reverse calculé : pas encore (moins de 45 min), jamais (sans source ou durée, trop ancien, Interne), ou source sans tarif. 0 est écrit explicitement pour un appel de moins de 10 s. À l'écran, NULL s'affiche « — », jamais 0.
- **S6. Durées par défaut.** Elles sont servies par voxnode118 (/api/assignment-defaults, config ASSIGNMENT_DISPLAY_MINUTES = 20 et ASSIGNMENT_REAL_MINUTES = 40 par défaut) : c'est la bonne source. Ne pas garder en cache 1 h la valeur de repli si l'API échoue.
- **S7. Numéro attribuable.** Couple de la source, libre (source_id NULL), non supprimé, sip_registered = 1, will_be_deleted = 0.
  - « Numéros dédiés seulement » = 1 : uniquement only_source_id = la source ; sinon, uniquement les numéros sans only_source_id.
  - routing_error n'est pas regardé.
  - TelOn est ignoré tant que notre serveur ne peut pas prendre l'appel.
  - Ordre : le numéro le moins attribué d'abord.
- **S8. Fingerprint.**
  - Sans fingerprint, le numéro vaut pour toute la source : tout le monde reçoit le même tant qu'il est affiché, et la limite simultanée est ignorée (la limite de 5 d'Interne n'a donc aucun effet).
  - Avec fingerprint, le numéro est par visiteur, et la limite plafonne les numéros affichés en même temps pour toute la source.
  - **À l'écran :** la limite est grisée, avec l'infobulle « sans effet sans fingerprint », quand le fingerprint est coupé.
- **S9. Durées.**
  - Durée d'affichage : pendant ce temps, l'API redonne le même numéro.
  - Durée réelle : le numéro reste à la source et routé vers nous, puis il est libéré.
  - Les deux sont comptées depuis l'attribution. NULL = la valeur par défaut.
- **S10. Calcul du reverse.** payout_source = payout_call + durée × payout_minute / 60, arrondi à 2 décimales.
  - **Le payout du couple (sources_providers_companies.payout) n'est pas un reverse : c'est notre tarif de chiffre d'affaires (€/h).**
  - **À l'écran :** il s'appelle « Tarif CA (€/h) », séparé du reverse. L'ancien libellé « payout facultatif » était faux.
- **S11. Tirage.** Tous les couples sont mélangés au hasard, pondérés par leur poids, puis essayés dans cet ordre ; un couple sans numéro libre fait passer au suivant. Le poids règle l'ordre d'essai, pas une exclusivité. Le dire dans l'infobulle du poids.
