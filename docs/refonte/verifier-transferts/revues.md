# Vérifier les transferts : revues

## État (01/12, vague 4)

| Étape | État |
|---|---|
| 0. Table rase | `BrandChecks.vue` supprimé ; lu seulement comme inventaire (plan §2) |
| 1-2. Comprendre, plan | `plan.md` ; questions V1, V2 pour voxnode118 écrites, **non posées** (seul le coordinateur lui écrit) |
| Revue du plan par agents neufs | **Pas faite** dans ce chantier (consigne : plan court, page directe) |
| 4. Développement | `TransferCheck.vue` ; `BrandCheckController` : rend `TransferCheck`, Backup par `BrandPhone::BACKUP_TAIL`, dates en ISO UTC, champs `max` et `last_at` ajoutés |
| 5. Revue de la page réelle | Tour 1 ci-dessous : contrôles automatiques et ma relecture seulement. **Pas d'agents neufs, pas de recoupement par voxnode118** |

## Tour 1 (r1) : ui:check + relecture en pleine résolution

Capture : `scratchpad/v4/verifier-transferts/r1` (1440 et 390, clair et sombre, fenêtre « marque », 9 états en 1440 clair), adresses
`/brands/transfer-check` (30 j : vide sur la base locale, transferts jusqu'au 19/10) et `/brands/transfer-check?days=90` (48 marques).

Données : mesure lancée une fois sur 90 jours (5 631 enregistrements Voxnode, HEAD), recoupée par requête SQL : 48 marques sous 60 s
avec au moins 3 mesurés, sur 291 qui en ont au moins 3. Sarenza, Bonprix, Syma mobile en tête, comme la requête directe.

| # | Trouvé par | Classe | Remarque | Décision |
|---|---|---|---|---|
| 1 | ui:check | importante | « — » de deux couleurs (« — sans fiche » dans Vérifiée le) | Corrigé : sans fiche, la case dit seulement « sans fiche » (gris), raison en infobulle |
| 2 | ui:check | importante | Fenêtre : rangées de 37 et 56 px (texte qui passe à la ligne) | Corrigé : cases de texte sur une ligne, « … », entier en infobulle |
| 3 | ui:check | importante | Téléphone : noms longs qui sortent de la case | Corrigé : nom coupé sur une ligne (règle de Marques) |
| 4 | ui:check | importante | Marque : ligne de base décalée de 14 px | Corrigé : `align-items: baseline` |
| 5 | ui:check | importante | État « lecture » impossible sur une liste vide | Corrigé : enregistrement fictif pour voir la barre (état de dev seulement) |
| 6 | moi | mineure | Liste vide : sous-titre « 0 marque · 0 transfert mesuré » à côté du message | Corrigé : pas de sous-titre sans rangée |
| 7 | moi | mineure | Numéro composé égal au numéro de la fiche pas grisé (règle écrasée) | Corrigé (sélecteur plus précis) |
| 8 | moi | à trancher | Sarenza : 21 transferts à 0:00, aucun enregistrement, rien à écouter | Laissé : c'est la règle actuelle (Voxnode sans enregistrement = 0 s). Question V2 pour voxnode118 |

ui:check final : 0 ✗ sur les deux adresses (⚠ habituels : titre 16 px, graisse 600 du h1).
Recapture après corrections 1-7 : non faite (corrections de style vérifiées par ui:check) ; à refaire au prochain tour avec les relecteurs.

## Revue de la page (r2) : designer, utilisateur, analyste (agents neufs)

Capture complète : `scratchpad/v4/verifier-transferts/r2` (1440 et 390, clair et sombre, fenêtres « marque » et « marque-ecoute », états en 1440 clair) ; recapture des vues touchées après relecture : `r3` (1440 clair et 390 clair, `?days=90`).

Changement de fond (A1) : un transfert Voxnode **sans enregistrement** (adresse vide, ou 403/404 écrit 0) n'a plus 0 s : sa durée est inconnue, il n'entre ni dans Mesurés ni dans la médiane, il est compté à part (« Sans enregistrement » dans la fenêtre, « — » dans la colonne Transfert). Liste 90 j, seuil 60 s, au moins 3 : **18 marques, 271 mesurés** (contre 48 et 583) ; tête : Naturabuy 0:11 sur 20 (10 sans enregistrement), Pièces auto 24, Autodoc 0:21 sur 133 (dont les 4 sans nom au même numéro). Sarenza, Bonprix, GoToGate sortent (0 mesuré). Aucune médiane ne peut plus valoir 0:00 (Notre serveur : `duration_transfer > 0`).

| # | Classe | Remarque | Décision |
|---|---|---|---|
| A1 | bloquante | Médiane 0:00 = absence de fichier, pas numéro mort | **Corrigé** : sans enregistrement = durée inconnue (null), compté à part ; ce que dit 0 s reste à confirmer par voxnode118 (V1, V2 : point ouvert) |
| D1 | bloquante | Captures « sombre » identiques aux « clair » | **Cause trouvée, correction hors de mon périmètre** : `TransferCheck` n'est pas dans `config/ui.php` (`redesigned`), donc la page reste en clair (la capture sombre est juste). Ligne à ajouter par le propriétaire (voir compte rendu). Rien à corriger dans ui:shots |
| D2, O3 | bloquante / importante | Fenêtre jamais montrée avec ▶ ni « Plus longs » | Corrigé : 2e fenêtre capturée (`data-shot="marque-ecoute"`, 1re rangée qui a des « Plus longs ») ; état `lecture` = fenêtre ouverte + transfert en lecture (bouton « on ») + barre. ▶ rognés à gauche et à droite (vus sur r2) : corrigé (`overflow: visible` sur la case) |
| D3, O1 | importante | Pas d'enregistrement visible seulement au survol | Corrigé : « — » (gris) au lieu de la durée, définition dans l'infobulle de l'en-tête Transfert ; fait « Sans enregistrement n » dans la fenêtre |
| D4 | importante | 0:00, pire cas, en gris pâle | Corrigé par A1 : 0:00 n'existe plus en médiane ni en plus long ; fait « Médiane » : seul « — » est grisé |
| D5 | importante | Trois ordres différents | Corrigé : Médiane, Plus long, Mesurés partout (liste, faits, téléphone) |
| D6 | importante | Marque sans largeur, en-têtes coupés de force | Corrigé : Marque 260 px (coupée « … », entière en infobulle), Numéro de transfert prend le reste, en-têtes sur une ligne |
| D7, O10 | importante / mineure | Téléphone : noms coupés, défilement horizontal | Corrigé : au téléphone, Marque · Médiane · Mesurés seulement (même ordre) ; numéro, plus long, dates et ✓ dans la fenêtre. Nom ≈ 190 px |
| D8 | mineure | Deux bandeaux d'erreur | Corrigé : un seul Notice, un seul Réessayer qui relance ce qui a échoué ; détail des deux réponses en infobulle |
| D9 | mineure | Compteurs qui disparaissent au chargement | Corrigé : dernière valeur connue gardée (« — » au tout premier chargement) |
| D10, O6 | mineure | Bouton qui suit la date ; « sans fiche » dans Vérifiée le | Corrigé : date à gauche, bouton à place fixe à droite ; sans fiche : « — » et ✓ désactivé, raison en infobulle. Colonne d'action séparée **rejetée** : ui:check refuse une colonne sans en-tête (« colonne vide sans en-tête ») ; le bouton reste dans « Vérifiée le », décrit dans son infobulle |
| D11 | mineure | Numéro composé et Plateforme répétés | Numéro composé : colonne masquée quand tous les transferts vont au numéro de la fiche, sinon « — » pour ceux qui y vont. Sous-titre « les plus récents d'abord » retiré. Plateforme **gardée** : elle dit comment la durée est mesurée et ce que veut dire « Raccroché par » |
| O2, A3 | importante | Rangées « Sans nom de marque » sans action, numéro d'une fiche | Corrigé : sans nom, la fiche dont c'est le seul numéro ; les 4 transferts au 09 77 55 52 03 vont à Autodoc, ceux du 01 74 18 10 38 à Amazon (hors liste sur 90 j). 0 rangée sans fiche sur 90 j |
| O4 | importante | Bandeau « vérifiée » sans effet sur la liste | Corrigé : l'état `marquee` marque vraiment la rangée (sans écrire en base) : elle sort de « À vérifier », compteurs 17 / 1 |
| O5, A5 | importante | « Vérifiées » filtrée par le seuil ; chiffre affiché ≠ chiffre du retour | Corrigé : « Vérifiées » = toutes les fiches avec `transfer_checked_at`, quels que soient seuil et minimum (« — » sans transfert sur la période). Marque revenue : « revenue : médiane m:ss sur n transferts mesurés depuis » dans l'infobulle de la date et dans le fait « Vérifiée le » ; infobulle de l'en-tête complétée (« au moins N transferts mesurés depuis ») |
| A2 | importante | « Médiane » ≠ médiane de Marques ; attribution différente | Attribution **corrigée** : même règle que Marques (`BrandTransfers` : clé de nom, jumelles par numéro). Durée : les deux chiffres sont différents par nature (durée réelle ici, durée brute sur Marques) ; écrit dans l'infobulle de Médiane et dans `glossaire.md`. Aligner Marques sur la durée réelle : point ouvert (autre page) |
| A4 | importante | Boucle de mesure infinie, progression fausse | Corrigé : `measure` renvoie le nombre réellement écrit ; la page s'arrête quand un lot n'écrit rien et affiche l'erreur de mesure |
| O7, A7 | mineure | « L'appelé » ambigu, libellés filtre / colonne différents | Corrigé : colonne « La marque ou l'agent » (Voxnode), « La marque » (Notre serveur) ; filtre « Raccroché par l'appelé (la marque ou l'agent) » |
| O8, A8 | mineure | « +331055 » affiché « 1055 » ; numéro coupé | Corrigé : numéro français incomplet affiché tel qu'il est dans la fiche ; infobulle « Numéro non appelable : à vérifier dans la fiche » ; plus de coupure (colonne qui prend le reste) |
| O9 | mineure | Sous-titre dans l'état vide | Déjà corrigé au tour 1 (#6) : capture d'avant la correction |
| A6 | mineure | « 21 sur 90 jours » ; filtre non rappelé | Corrigé : « 20 en 90 jours », et « , raccrochés par … » quand le filtre est actif |

ui:check final : 0 ✗ sur `/brands/transfer-check` et `/brands/transfer-check?days=90` (⚠ habituels : titre 16 px, graisse 600 du h1).

Points ouverts : D1 (ligne `config/ui.php` à ajouter, puis capture sombre à relire) ; V1 et V2 pour voxnode118 (ce que prouve un 403/404 ou une adresse vide) ; durée de la page Marques (brute) à aligner ou non sur la durée réelle ; cette revue n'a pas été refaite par des agents neufs sur les nouvelles captures.
