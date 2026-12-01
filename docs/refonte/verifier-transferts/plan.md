# Vérifier les transferts : plan

Adresse : `/brands/transfer-check` (lien « Vérifier les transferts » de la page Marques). Composant Inertia `TransferCheck`
(remplace `BrandChecks.vue`, supprimé). Contrôleur `BrandCheckController` (routes `/data/brand-checks`, `/measure`, `/check` gardées).

## 1. À quoi sert la page, pour qui

Qui : la personne qui tient les fiches des marques (administration du panel), une fois par semaine ou après une plainte
(« on m'a transféré dans le vide »). Décision : le numéro de transfert d'une marque marche-t-il encore ? Si non, corriger
la fiche (numéro, Transfert à non) ; si oui, la marquer vérifiée pour qu'elle sorte de la liste.

Questions, dans l'ordre :
1. Quelles marques ont des transferts qui s'arrêtent presque aussitôt (numéro non attribué, fermé, répondeur) ?
2. Le signal est-il sûr : sur combien de transferts mesurés, et certains transferts durent-ils longtemps (le numéro marche parfois) ? Depuis quand ?
3. Qu'entend le client ? Écouter les derniers transferts et les plus longs.
4. Agir : appeler le numéro avec le softphone, ouvrir la fiche, marquer vérifiée (et annuler).
5. Qu'a-t-on déjà vérifié, et quand ?

## 2. Inventaire de l'ancienne page (rien ne se perd)

| Donnée / action | Source et calcul (lu dans `BrandCheckController`) | Nouvelle page |
|---|---|---|
| Période 7 / 30 / 90 jours (30 par défaut) | jours de Paris, jusqu'à aujourd'hui | `.ui-seg` collée au titre |
| Seuil « médiane sous N s » (60 par défaut, saisie libre 1-3600, raccourcis 30 / 60 / 120) | marques dont la médiane < N | `SelectField` 30 s, 45 s, 60 s, 90 s, 2 min, 3 min (saisie libre retirée, voir décisions) ; défaut 60 s |
| « Au moins N transferts mesurés » (3 par défaut ; 1 / 3 / 5 / 10) | marque listée si mesurés ≥ N | `SelectField` mêmes valeurs |
| Raccroché par : tous / le client / la marque / inconnu | `calls.who_hangup` caller / callee / undefined | `SelectField` |
| Réinitialiser les filtres | | chaque liste reprend sa valeur ; le défaut n'est pas dans l'adresse |
| Mesure des transferts pas encore mesurés à l'ouverture et au changement de période, avec progression N sur M | HEAD sur `record_transfer` (mp3 32 kbit/s : taille × 8 / 32 000), lots de 300 ; 403/404 = 0 s ; sans Content-Length = 65535 | gardée ; progression dans le sous-titre du bloc, liste en squelette pendant la mesure |
| Marque (fiche, sinon nom + numéro composé), « Sans nom de marque » | fiche trouvée par nom + 9 derniers chiffres, sinon nom unique | colonne Marque |
| Numéro de transfert, bouton Appeler (softphone, numéros français) | `brands.phonenumber`, sinon numéro composé | colonne + `.ui-btn.icon.sm` ; dans la fenêtre : bouton « Appeler » |
| Lien Modifier (fiche) | `brand_id` | « Fiche de la marque › » dans la fenêtre |
| Médiane (tri) | médiane de la durée réelle, arrondie à la seconde | colonne Médiane, tri |
| Transferts mesurés (tri, ordre par défaut de l'ancienne page) | nombre de durées réelles connues | colonne Mesurés, tri |
| Vérifiée le (jj/mm), marque vérifiée grisée en bas | `brands.transfer_checked_at` ; revient si les transferts postérieurs (≥ N) ont encore une médiane < seuil | sous-vues « À vérifier » / « Vérifiées » ; colonne « Vérifiée le » |
| Marquer vérifiée / Annuler | PUT `/data/brand-checks/check` | bouton de rangée ✓ + bouton principal de la fenêtre ; bandeau « vérifiée · Annuler » (UndoBar) |
| 10 derniers transferts, 5 plus longs hors ces derniers ; durée de chacun, ▶ | `last`, `longest` | fenêtre de la marque, deux tableaux |
| Par transfert : date, client, agent, durée avec l'agent, plateforme, raccroché par, numéro composé, « Pas d'enregistrement » | `called_at`, `caller`, `agent_name`, `duration_agent`, `platform`, `who_hangup`, `brand_phonenumber`, `record_transfer` | colonnes des tableaux de la fenêtre |
| Textes d'aide (définition Voxnode / Notre serveur, ce que fait « vérifiée ») | | infobulles des en-têtes (P4) |
| Erreurs (mesure, chargement, marquage) | | `Notice` (Réessayer) ; UndoBar en erreur pour le marquage |

Ajouté pour répondre à la question 2 : **Plus long** (la plus longue durée de la période : un numéro qui donne parfois 4 min
marche au moins parfois) et **Dernier transfert** (date du plus récent : un signal ancien n'est plus d'actualité).
Calculés dans `data()` sur les mêmes transferts.

### Définitions et règles (code + voxnode118)
- Transfert compté : `duration_transfer > 0`, numéro composé non vide, **hors numéro du Backup** (`BrandPhone::BACKUP_TAIL`, 01 84 13 15 72 : un transfert renvoyé au service interne n'est pas arrivé à la marque), tests exclus (`Call::excludeTests`).
- Durée réelle : Notre serveur = `duration_transfer` (depuis le décroché de la marque ; refus, occupé, sans réponse → Backup, donc pas compté) ; Voxnode = `transfer_real_duration` (taille du mp3). Voxnode sans enregistrement (adresse vide, ou 403/404 écrit 0) = **durée inconnue** : ni mesuré ni dans la médiane, compté « sans enregistrement » (revue r2, A1 : aucun enregistrement lu de 1 à 5 s sur 90 j, durée brute de ces transferts jusqu'à 3 min). **65535 = illisible = non mesuré** (ni compté, ni remesuré).
- Fiche d'un transfert : règle de Marques (`BrandTransfers`) ; sans nom, la seule fiche de ce numéro (r2, A3).
- « Vérifiées » : toutes les fiches avec `transfer_checked_at`, quels que soient seuil et minimum (r2, O5).
- Médiane : des durées réelles connues de la période, arrondie à la seconde.

### Plausibilité (base locale, transferts jusqu'au 19/10 ; 90 jours = 03/09 → 01/12)
- 6 787 transferts à une marque du 1er au 19/10 (5 302 Voxnode, 1 485 Notre serveur) ; 54 655 transferts au Backup sur la même base, exclus.
- Mesure lancée sur 90 jours : 5 631 enregistrements Voxnode mesurés (≈ 3 s par lot de 300), 0 en 65535, 69 à 0 s par 403/404.
- 90 jours, seuil 60 s, au moins 3 : **48 marques** sur 291 qui ont au moins 3 mesurés. Pire cas : Syma mobile, médiane 0:00 sur 17, mais un transfert de 7:57 ; Autodoc 192 mesurés, médiane 0:20 (un serveur vocal qui raccroche ?). Marque sans nom (« ») à 01 74 18 10 38 : affichée « Sans nom de marque ».
- Numéros mal formés (« +330442039666899 », « +331055 ») : affichés tels quels, pas d'appel possible.

### Questions de fonctionnement pour voxnode118
- V1. La migration de voxnode118 dit « 65535 = enregistrement **introuvable** ou illisible ». 118dash écrit 0 s pour un 403/404 (fichier jamais créé = aucun son de mise en relation). Lequel est juste ? Si un 404 peut venir d'un fichier supprimé ou pas encore copié, il faut 65535. Et vos lectures `transfer_real_duration ?? duration_transfer` (Superviseur, journaux d'agent) prennent-elles 65535 pour 18 h ?
- V2. Voxnode : une adresse `record_transfer` vide prouve-t-elle qu'aucune mise en relation n'a eu lieu (0 s), ou l'enregistrement peut-il manquer pour une autre raison ?

## 3. Plan bloc par bloc (kit)

En-tête (`.ui-head`) : lien retour « ‹ Marques » (`.ui-more`, comme la fiche d'une source), `h1` « Vérifier les transferts », période `.ui-seg` « 7 j · 30 j · 90 j » collée au titre (règle : période de toute la page collée au titre, Dashboard).

Sous-vues `.ui-views` : « À vérifier n » · « Vérifiées n » (compteur seul, ce qu'il compte en infobulle).

Bloc liste (`.ui-block`, `.ui-sec`) : titre « Marques à vérifier » / « Marques vérifiées » ; sous-titre : « 48 marques » (pendant la mesure : « mesure des nouveaux transferts : 300 sur 632 ») ; outils à droite : trois `SelectField` (Médiane sous 60 s · Au moins 3 mesurés · Tous les raccrochés). Carte `ListTable` (tri local) :

| Colonne | Contenu | Tri |
|---|---|---|
| Marque | nom (coupé « … », entier en infobulle) | nom |
| Numéro de transfert | numéro groupé + bouton Appeler `.ui-btn.icon.sm` (comme Marques) | — |
| Mesurés | transferts dont la durée réelle est connue | oui |
| Médiane | m:ss, « 0:00 » gris (NIL) | **par défaut, croissant** (puis mesurés décroissant) |
| Plus long | m:ss | oui |
| Dernier transfert | « 19 oct. 18:52 » | oui |
| Vérifiée le | « 12 nov. » ou « — » | oui |
| (action) | ✓ `.ui-btn.icon.sm` « Marquer vérifiée » / ↺ « Remettre à vérifier » ; absent sans fiche (raison en infobulle) | — |

Clic sur une rangée : fenêtre `DetailDialog fit wide`, titre = marque, sous-titre = numéro de transfert ; actions : « Appeler », « Fiche de la marque › ». Corps : faits (`ui-facts`) Médiane · Mesurés · Plus long · Vérifiée le ; sections « Derniers transferts » (10) et « Plus longs » (5, hors les derniers), `ListTable` : Heure · Transfert (m:ss + ▶ `.ui-btn.icon.sm`, absent sans enregistrement) · Appelant · Agent · Avec l'agent · Raccroché par · Numéro composé · Plateforme (`.ui-pf`). Pied : bouton principal « Marquer vérifiée » (ou « Remettre à vérifier »).
Les faits de la fenêtre répètent les chiffres de la rangée : c'est la fiche d'une rangée ouverte (même règle que la fenêtre d'un agent de Live), on la lit sans la liste derrière.

Lecteur : `AudioBar` + `useAudioPlayer` (titre = marque, sous-titre = heure · durée · plateforme). Retour d'action : `UndoBar` (« Syma mobile : vérifiée · Annuler »).

## 4. États déclarés (`window.__uiStates`, hors production)
`verifiees` (sous-vue), `vide` (aucune marque), `mesure` (progression), `chargement`, `erreur`, `erreur-rechargement`, `marquee` (bandeau d'annulation), `lecture` (lecteur ouvert), `tri` (Plus long décroissant). Fenêtres : `data-shot="marque"` (clic sur la première rangée).

Données des captures : la base locale s'arrête au 19/10 → adresse `?days=90`.

## 5. Décisions
- Saisie libre du seuil et du minimum retirée : listes de valeurs (30 s à 3 min ; 1, 3, 5, 10). Toutes les valeurs des raccourcis de l'ancienne page y sont. Un seuil hors de la liste reste possible par l'adresse (`?threshold=75`), ajouté à la liste.
- Le seuil reste un choix de l'utilisateur, pas un statut affiché : aucune couleur, aucun mot « anormal » dans la page.
- Marques vérifiées : sous-vue au lieu de rangées grisées en bas (une couleur = un sens ; la liste « à vérifier » est la liste de travail).
