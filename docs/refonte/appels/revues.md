# Appels : revues

## Revue du plan (tour 1)

Relecteurs : utilisateur (O1-O16), designer produit (D1-D18). voxnode118 : questions posées par le coordinateur, réponses V1, V2, V3, V6 reportées dans `plan.md`. Décisions détaillées dans `plan.md` § 11.

| # | Classe | Décision | Raison |
|---|---|---|---|
| O1 | bloquante | **Rejetée** | V2 (voxnode118) a expliqué le chiffre : le +33184131572 est un faux service sans sortie vers la marque, 81 % est la politique voulue. « Transféré au Backup » est juste ; la règle « chiffre suspect expliqué avant affichage » est remplie |
| O2 | bloquante | Acceptée | 9 chiffres = numéro ; identifiant = 1 à 8 chiffres, `#`, `n°`, UUID, `pbx-` (§ 11.2) |
| O3 | importante | Acceptée | Non décrochés en clair dans la ligne Total, colonne Résultat, avec leur part |
| O4 | importante | Acceptée | Bouton Actualiser et heure du chargement, sur aujourd'hui seulement ; rien d'automatique |
| O5 | importante | Acceptée | Année toujours dans le titre de la fiche ; ajoutée hors de l'année en cours dans la liste et dans « Appels de ce numéro » |
| O6 | importante | Acceptée | « Inscrire à la blacklist › » dans L'appel (`/blacklists?inscrire=`, adresse du plan Blacklist) |
| O7 | importante | Acceptée | Une seule règle (numéro de l'appelant) pour tag, filtre, fiche, export ; Inscrits / Non inscrits ; un numéro précis par la recherche |
| O8 | importante | Acceptée | Un de nos numéros garde la période ; partiel : 4 chiffres au moins ; effacer rend la période d'avant |
| O9 | importante | Acceptée en partie | Attente : « moy. décrochés » écrit ; Avec l'agent : « moy. » (une ligne non décrochée y montre « — », la base n'est pas ambiguë ; largeur, D3) ; Transfert : durée moyenne + « 2 859 · 83,3 % » |
| O10 | importante | Acceptée | ‹ › sur toute la sélection, page suivante chargée ; « 51 sur 1 391 » |
| O11 | importante | Acceptée | Recherche en tête de la rangée des filtres, curseur dedans à l'arrivée, raccourci « / » |
| O12 | mineure | Acceptée | Ce numéro ›, Sa qualité audio ›, Appels de cette marque ce jour › |
| O13 | mineure | Acceptée | « Résultat » |
| O14 | mineure | Acceptée | Colonne Total et « les 15 plus récents » |
| O15 | mineure | Acceptée | Message dédié pour un identifiant Voxnode inconnu ; la liste montre le jour de l'appel |
| O16 | mineure | Acceptée | −10 s / +10 s, Maj + ← → |
| D1 | bloquante | Acceptée | Comme O2 ; partiel sur Entrée seulement, départ automatique pour un numéro complet ou un UUID |
| D2 | importante | Acceptée en partie | Une unité par colonne dans le Total. Gardé : montants à 2 décimales sur une ligne (montant d'un seul appel, comme le ratio par appel du Dashboard, D:19-20) et 0 au total ; qualité à 1 décimale sur une ligne (précision stockée, `decimal(2,1)` : « 4,30 » inventerait une précision) et 2 au total (moyenne, comme la page Qualité) |
| D3 | importante | Acceptée | Largeurs mesurées (§ 11.5) : 1 176/1 176 px à 1440, 1 032/1 032 à 1280 ; CA et Qualité deviennent facultatives |
| D4 | importante | Acceptée | `ui-seg` stable avec « Toutes » grisé ; `kit/RangeStepper.vue` ; paramètres de Service |
| D5 | importante | Acceptée | Deux colonnes, grille du § 11.7 |
| D6 | importante | Acceptée | Règle du § 11.7, bouton de retour après un saut |
| D7 | importante | Acceptée | 56 px, place réservée, deux rangées au téléphone, z-index 60, la lecture continue |
| D8 | importante | Acceptée | Comme O4 |
| D9 | importante | Acceptée | Ordre par fréquence, « Plus de filtres » avec compteur ; une rangée à 1440 et 1280 (mesuré : 1 rangée) |
| D10 | importante | Acceptée | Lien réel dans la cellule Heure, ▶ en bouton avec `aria-label`, `stopPropagation` |
| D11 | importante | Acceptée | Titre « numéro, date complète », sous-titre « marque · agent · n° » |
| D12 | importante | Acceptée | Comme O6 |
| D13 | importante | Acceptée en partie | Total : squelette et erreur propres ; export grisé si vide ; ✓ « Copié » 1,5 s. Recherche par identifiant : l'état contradictoire disparaît (la liste garde ses filtres et montre le jour de l'appel). Export long : le navigateur montre le téléchargement (flux CSV), pas d'état de chargement possible sans file d'attente (règle « le plus simple ») |
| D14 | mineure | Acceptée | Pied « 1–50 », le total seulement dans la ligne Total |
| D15 | mineure | Acceptée | Ligne « Décroché / sans transfert » ; pastille « Décrochés, transférés compris » |
| D16 | mineure | Acceptée | Un texte vide par mode, « Effacer les filtres » |
| D17 | mineure | Acceptée | Espace seulement hors d'un champ et hors d'un bouton ; ← → seulement fiche ouverte ; Maj + ← → pour le lecteur |
| D18 | mineure | Acceptée | Téléphone : l'appelant sous l'heure, dans la colonne figée |

Revue suivante (étape 5, page réelle) : à lancer, avec voxnode118 (recoupement des totaux) et des agents neufs. La revue du plan n'a pas eu d'angle analyste (A) ni de designer neuf (N) : à inclure au tour suivant.

## Vérifications faites (étapes 3-4)

- `npm run ui:check` : voir le compte rendu final (adresses listées). 
- Totaux recoupés avec la base (12/10/2026, `/data/calls/summary`) : 4 823 appels, 3 432 décrochés, 1 391 non décrochés, 2 859 transférés dont 2 318 au Backup, attente moyenne 217 s (3:37), avec l'agent 247 s (4:07), transfert 659 s (10:59), CA 27 463 €, reverse 13 829 €, qualité 4,12 sur 3 192 mesurés, 111 dégradés : identiques au § 4 du plan (requêtes SQL directes).
- Parcours testés dans le navigateur (Playwright) : recherche par n° (fiche ouverte sur l'appel, liste du jour), numéro complet (départ automatique, « appelant … · toutes les dates », 6 appels), identifiant Voxnode inconnu (message dédié), `/calls?call_id=…` (Live : fiche ouverte), lien de Service (`period=custom&…&time_from=14:00&time_to=14:30&outcome=lost` → 86 appels, « de 14:00 à 14:30 »). Aucune erreur JavaScript.

## Règles « Zoom » (regles-pixel.md), relues sur les tuiles r1 (1440 clair, 390 clair)

| Règle | Mesure | État |
|---|---|---|
| T5 | En-têtes sur une ligne (Heure, Appelant, Numéro appelé…, « Avec l'agent ») | ok |
| T11 | Survol : `.r-link` du kit, pas de case colorée dans ce tableau | ok |
| T12 | Retraits du kit seulement (`dense` : 9 px, groupes 24 px) ; aucun retrait propre à la page | ok |
| T13 | Pas de case colorée | sans objet |
| T14 | Gras : ligne Total et colonne Bénéfice (`td.strong`, règle du Dashboard) | ok |
| P1 | Bloc sans titre (un seul bloc, P3), sous-titre puis outils à droite | ok |
| P2 | Fiche : sections `h4.ui-dlg-h4`, faits à 124 px de libellé dans les deux colonnes | ok |
| P3 | La période n'est plus redite dans le sous-titre (corrigé : « lundi 12 octobre » sous le sélecteur) ; elle l'est seulement pour qualifier une recherche | corrigé |
| P4 | « sur 5, dégradé sous 3,1 » retiré de la fiche, mis en infobulle | corrigé |
| P5 | Vides : « Aucun appel aujourd'hui. » (local, sans appel du jour), « Premier appel de ce numéro. » | ok |
| P6 | 390 : l'appelant sous l'heure passait sur 2 lignes (« 06 18 80 16 / 28 ») → `nowrap` | corrigé |
| P7 | Sombre : la page n'est pas encore dans `config/ui.php` (C2) ; les tuiles « sombre » sont en clair | ouvert (C2) |
| — | Appelant dans la fiche 2 px plus bas que son libellé (bouton copier de 24 px) → ligne de 19 px | corrigé |
| — | Bénéfice négatif écrit « -1,34 € » → « −1,34 € » | corrigé |

## Page réelle, tour 1

Relecteurs (agents neufs, sur les captures r1) : designer (D1-D23), designer neuf (N1-N20), utilisateur (O1-O18), analyste (A1-A12). Verdict des quatre : « non ». Captures du tour 2 : `scratchpad/appels/r2/` (ui:shots, 12 adresses × 1440, 1280, 390 × clair, sombre, fenêtres) et `r2/etats/` (états hors ui:shots, script Playwright : Colonnes ouvert, Plus de filtres ouvert, survol, 1/2/3 filtres à 1440 et 1280, lecteur sur la liste et sur la fiche à 1440 et 390, chargement, rechargement, erreur, identifiant introuvable, aujourd'hui vide, fiche d'un appel blacklisté, fiche d'un appel en cours).

### Métier (chiffres)

| # | Classe | Décision | Ce qui a été fait, ou la raison |
|---|---|---|---|
| A1 | bloquante | **Corrigée** | Nouveau résultat **En cours** : `COALESCE(total_duration,0) = 0` et (`phone_answered_at` rempli, ou appel commencé il y a moins de 30 min). Vérifié en base : un appel décroché a toujours une durée totale > 0 sauf à la fin de la copie (19/10 après 18:55 UTC : 77 appels à 0, dont 70 décrochés : 17 encore avec l'agent, 53 finis mais pas encore comptés) ; les appels non décrochés à 0 s plus anciens (1 par jour environ) sont de vrais non décrochés. Seuil de 30 min = durée maximale d'un appel (29 min 58, V2), pas un seuil inventé. Un appel en cours n'est dans **aucun** résultat (ni non décroché ni décroché), ni dans les filtres de résultat ; liste « En cours / décroché · en attente · durées à venir », Attente et Total « — » ; fiche « En cours, décroché » (« avec l'agent » écarté : le nom de l'agent n'est parfois pas encore écrit) ; Total : « N appels en cours » dans l'infobulle de la case Résultat. 19/10 : 70 appels en cours. Octobre, non décrochés : 17 028 → 17 015. Règle écrite dans le glossaire |
| A3 | importante | **Corrigée** | Une seule expression par règle dans `CallController` (`SQL_TRANSFERRED`, `SQL_ANSWERED`, `sqlPending`), utilisée par la ligne Total, les cinq filtres de résultat et `outcome()` (liste, fiche, export, « Appels de ce numéro ») : transféré = `duration_transfer > 0` et `brand_phonenumber` rempli ; décroché = `duration_agent > 0` **ou** transféré (un transfert est fait par un agent). Le n° 1756514 (agent 0 s, transfert 663 s vers le Backup, `phone_answered_at` rempli : seul cas depuis août) devient « Transféré au Backup » : plus de « 11:03 / 1 · — » dans le Total des non décrochés. 12/10 inchangé : 3 432 décrochés, 1 391 non décrochés, 2 859 transférés dont 2 318 au Backup (recalculé par `/data/calls/summary`) |
| A10 | mineure | **Corrigée** | `detail` renvoie `outcome` (et `live`) pour chaque appel de « Appels de ce numéro » ; la fiche reprend les mots de la liste (`OUTCOMES`) |
| O1 | importante | **Corrigée** (A1 + A3) | « Non décroché » avec agent et marque = appels en cours (A1) ; non décroché avec transfert = règle unique (A3). Dans la copie, les appels non décrochés à 0 s du 19/10 21:23-21:24 restent « Non décroché, 0:00 » : sans décroché et commencés il y a plus de 30 min, ils sont finis (dans la prod en direct, ils seraient « En cours » pendant 30 min) |
| A2, O2 | importantes | **Corrigées** | `summary.avg_wait_lost` (moyenne de l'attente des non décrochés = temps avant de raccrocher). Sélection sans décroché (filtre Non décrochés, lien de Service) : Attente du Total « 1:24 / moy. non décrochés » (octobre : 84 s, comme le calcul de l'analyste à l'arrondi près). Sinon « moy. décrochés » et la moyenne des non décrochés dans l'infobulle |
| A4, D20, O3 | importantes / mineure | **Corrigées** | La part de Transfert dit sa base : « 10:59 / 83,3 % des décrochés ». Le nombre de transférés, la répartition Backup / marque (« 2 318 au Backup, 541 à la marque ») et la base (« des 3 432 décrochés ») sont dans l'infobulle. Raisons : la colonne Transfert est une colonne de durées ; « 2 859 · 83,3 % des décrochés » (≈ 165 px) faisait déborder le tableau de 1 176 px à 1440 (mesuré : 1 186/1 176 avec la seule base écrite, avant le gain sur Heure, D21). Le nombre de transférés à la marque s'obtient aussi en clair par le filtre « Transférés à la marque » (ligne Total) |
| D13, N5 | importantes | **Corrigées** | Filtre Résultat actif : la case Résultat du Total est vide (elle redisait le filtre, P3). Une moyenne sans base (aucun décroché, aucun transféré) : « — » sans sous-ligne. Transfert sans transféré : « — » |
| A5, D8, O6 | importantes | **Corrigées** | `ratings_note` vaut `up` (3 299) ou `down` (132), rien d'autre (vérifié) : « Positive » / « Négative », jamais la valeur brute (repli « — ») |
| A6 | importante | **Corrigée en partie** | `payout_source` est écrit par voxnode118, avec un délai qui dépend de la source (copie locale : Franck, Mehdi, Mehdi 2 vides après 18:40 UTC le 19/10 ; Interne vide les 17 et 19/10 en entier, rempli le 16/10 : Interne a donc un reverse, contrairement à ce que dit la remarque, et `sources.payout_call` est vide pour lui). Une règle « source à reverse » n'est pas sûre sans voxnode118 : **demande Q-V10** (plan § 9). En attendant, sans règle inventée : « — » sur Reverse veut dire « aucun reverse enregistré (pas encore calculé, ou source sans reverse) » (infobulle de l'en-tête et de la case) ; Total : « N appels sans reverse enregistré » en infobulle de Reverse et de Bénéfice (12/10 : 42) ; Bénéfice garde la règle du Dashboard (reverse absent = 0), dite dans l'infobulle. Rejeté pour l'instant : Bénéfice « — » sur la ligne et appel retiré du total, qui ferait différer ce total de celui du Dashboard sans règle sûre |
| A7 | mineure | **Corrigée** | Heure du chargement en heure de Paris (`timeZone: 'Europe/Paris'`) |
| A8, O7 | mineure / importante | **Corrigées** | L'identifiant long est celui de la plateforme : il est sous la ligne Plateforme (« ● Notre serveur » puis l'identifiant, copiable), sans le mot « Voxnode ». Export : « Identifiant de la plateforme » |
| A9, O4, N12 | mineures / importante | **Corrigées** | « 5 autres appels, toutes dates » (`caller_total − 1`), « 1 autre appel » ; liste vide : « Aucun autre appel de ce numéro. » (O17) |
| A11, O13 | mineures | **Corrigées en partie** | Les parties nommées font le total : « dont attente imposée 1:22 · reste 0:20 » ; « reste » nomme ce qui n'est dans aucune partie mesurée, sans l'interpréter (accueil ? à confirmer : **Q-V11**). Un écart d'1 s (arrondi de deux sources, 3:07 contre 1:55 + 1:11) n'est pas montré. Les parties à 0 ne sont plus écrites (« attente d'un agent 0:00 ») |
| A12 | mineure | **Corrigée** | Export : « Raccroché par » traduit côté serveur (`CallController::hangupLabel`), mêmes mots que la fiche |

### Mise en page, mots, états

| # | Classe | Décision | Ce qui a été fait, ou la raison |
|---|---|---|---|
| D1, O11 | bloquante / importante | **Fait par le coordinateur, relu** | `Calls` et `CallDetails` sont dans `config/ui.php`. `ui:check` en sombre sans ✗ (tableaux, zéros, « — ») ; captures sombres refaites (r2) et relues : voir « Mesures du tour 2 » |
| O9 | importante | **Fait par le coordinateur** | Entrée « Appels » en tête du groupe Appels (vu sur les captures r2) |
| D2, N1, O15 | importantes / mineure | **Corrigées** | « Effacer » (avec ×) est le **dernier** élément de la rangée, après « Plus de filtres » ; il efface tout, Durée et tranche horaire comprises (celui de FilterPills est masqué dans cette page). Pour tenir sur une rangée : Qualité audio passe dans « Plus de filtres » (on y arrive surtout depuis la page Qualité, filtre déjà posé, donc visible), « Plus de filtres » devient « Filtres » sous 1 320 px. Mesures (`r2/etats/filtres-*`) : 1 filtre (Résultat : Non décrochés) : **1 rangée à 1440 et à 1280** ; 2 filtres : 1 rangée à 1440 si le second est court (Agent), 2 rangées avec « Centre : Madagascar » (17 px de trop) ; 3 filtres : 2 rangées, « Effacer » en tête de la 2e. Rejeté : réserver une 2e rangée vide (38 px perdus sur la vue la plus courante, sans filtre) |
| D3, N7, N9, O8 | importantes / mineure | **Corrigées** | La barre du bloc ne s'affiche plus que si elle porte un texte (recherche, tranche horaire, message). « Colonnes » va dans l'en-tête, à côté d'« Exporter » (la page n'a qu'un bloc). Aujourd'hui : « Mis à jour à 03:13 » puis un bouton « Actualiser » avec son texte, dans l'en-tête (comme « Actualisé il y a » de Service, à droite). Tableau à y = 180 px CSS sur un jour passé (contre 218 en r1) |
| D4, N13 | importante / mineure | **Corrigées** | `/calls/{id}` : plus de `max-width` sur la carte ; carte et « Copier le lien » au même bord droit |
| D5 | importante | **Corrigée** | Gauche : Déroulé, Remarques, Qualité audio, puis Évaluation et SMS (vieux appels) ; droite : L'appel, Argent ; « Appels de ce numéro » sur toute la largeur en bas |
| D6, N4, O5 | importantes | **Corrigées** | Sous-tableau sur toute la largeur, Date et Résultat sur une ligne (`nowrap`), résultat complet (« Transféré au Backup », « Transféré à la marque », « Décroché, sans transfert ») ; colonne **Marque** ajoutée (au plan § 7.6, elle n'était qu'en infobulle) |
| D7, N19 | importantes / mineure | **Corrigées** | Seules les parties mesurées sont écrites (« 0,1 % reçues », « 17 ms au plus ») ; rien de mesuré : un seul « — ». Chaque partie est insécable (la ligne ne se coupe qu'entre deux parties, 390 px) |
| D9, N15 | importante / mineure | **Corrigées** | Une règle pour chaque fait de L'appel : la valeur (copier collé à elle), les précisions en gris dessous, puis une rangée de liens dessous (« Inscrire à la liste noire › » / « Liste noire › », « Ce numéro › », « Ses appels de ce jour › Sa qualité audio › », « Appels de cette marque ce jour › », « La demande › »). Les deux boutons copier sont collés à leur texte (4 px) |
| D10, N14, O14 | importante / mineures | **Corrigées** | « source Mehdi · company Next Tel · provider NeoEditions » : chaque nom a son mot |
| D11, N3, N17 | importantes / mineure | **Corrigées** | Téléphone : les actions de la fiche passent sous le titre (le titre garde toute la largeur : 2 lignes au lieu de 3) ; l'identifiant de la plateforme est coupé « … » dans la largeur de la colonne, copier toujours visible. Demande C15 pour que DetailDialog le fasse pour toutes les fenêtres |
| D12, N8, N20 | importantes | **Corrigées** | Téléphone : les filtres passent à la ligne (rien hors de l'écran, croix visibles), la recherche prend la largeur. Tableau qui défile (téléphone, colonnes ajoutées) : fondu de 36 px au bord droit (`.ui-twrap.more` du kit) tant qu'il en reste, ombre de la colonne figée dès qu'il a défilé (`.pin.scrolled`) |
| D14 | importante | **Corrigée** | Zéros en gris partout : `0:00` compris dans la liste et le Total (même règle que `0,00 €`), et dans la fiche (Attente, CA, Reverse, Bénéfice) |
| D15 | importante | **Corrigée** | États capturés (r2 et `r2/etats/`) : lecteur sur la liste et au-dessus de la fiche (1440, 390), chargement, rechargement, erreur, Colonnes ouvert, Plus de filtres ouvert, recherche « masqué » (toutes les dates), identifiant introuvable, survol, semaine, dates + page 2, fiche d'un appel blacklisté, fiche d'un appel en cours, aujourd'hui vide |
| N2, O12 | importante / mineure | **Corrigées** | Séparateur des milliers : espace insécable (U+00A0) au lieu de l'espace fine (U+202F), dans la liste, le Total et la fiche : « 1 391 », « 13 635 € » |
| N6, D16 | importante / mineure | **Corrigées** | La durée a la largeur de « 00:00 » (`min-width: 4.4ch`, chiffres à chasse fixe) : les ▶ d'une colonne sont au même x (liste et « Appels de ce numéro ») |
| D17 | mineure | **Corrigée** | ▶ de 18 px partout (liste, fiche, sous-tableau) ; « Fichier » avec l'icône Télécharger |
| D18, N18 | mineures | **Corrigées** | Avec l'agent d'un non décroché : « — » seul |
| D19 | mineure | **Corrigée** | Le fait « Identifiants » est retiré (le n° est dans le sous-titre) ; l'identifiant de la plateforme va sous Plateforme (A8) |
| D21 | mineure | **Corrigée** | Ligne Total : « Total / 4 823 appels » prend aussi la case vide d'Appelant (colspan 2, pas sur téléphone, où Appelant est caché). Colonne Heure : 81 px au lieu de 103 à 1440 ; la place sert à Transfert (A4) |
| N10 | mineure | **Rejetée** | La colonne Marque mesure 133 px **avec** ses retraits (9 px de chaque côté) : il reste 115 px pour le nom, exactement la coupe ; aucune place n'est perdue |
| D22, N16, O16 | mineures | **Corrigées** | Export : colonnes en 6 groupes titrés (L'appel, Numéros, Agent et marque, Durées, Argent, Enregistrements et qualité), « Tout cocher » / « Tout décocher », bouton principal `ui-btn primary`, phrase du pied retirée ; colonne **Attente (s)** ajoutée ; mots de la page (« Numéro appelé », « Avec l'agent (s) », « Transfert (s) », « Raccroché par », « N° »). Choix mémorisés sous une nouvelle clé (tout coché, Attente comprise) |
| D23, O10 | mineure / importante | **Demande C12 (coordinateur)** | La recherche du haut est dans `AppLayout.vue` ; vue sur les captures r2 : toujours « ID ou numéro de l'appelant » et `call_id` jusqu'à 9 chiffres. La page traduit déjà `call_id` à 9 chiffres en numéro |
| N11 | mineure | **Corrigée** | Identifiant sur toute la largeur de sa colonne (plus de 280 px fixes), copier collé au texte |
| O17 | mineure | **Corrigée** | « Aucun autre appel de ce numéro. » |
| O18 | mineure | **Corrigée** | Exporter grisé (infobulle « Aucun appel à exporter ») quand le Total vaut 0 |

Trouvé en relisant (pas dans les revues) : la page Blacklist s'appelle maintenant « Liste noire » (menu, titre, et elle parle du « filtre Liste noire d'Appels ») : pastille, tag sous l'appelant, liens et faits de la fiche, colonne d'export passent à « liste noire » (même chose, même mot) ; « ouvert true fois » (SMS : `info_sms_clicked` est un booléen) → « ouvert » ou « ouvert N fois » ; une classe de la page (`.more`) touchait le cadre `.ui-twrap.more` du kit et décalait le tableau de 1 381 px vers le haut dès qu'il défilait : renommée `.more-f`.

### Mesures du tour 2 (r2, relues en pleine résolution)

`npm run ui:check` sur les 12 adresses (`/calls`, jour 12/10, octobre non décrochés, 19/10, semaine 42, dates 05-11/10 page 2, recherche « masqué », `call_id` inconnu, `/calls/1783520`, `/568571`, `/1798389` blacklisté, `/1808063` en cours) : **zéro ✗**, en clair et en sombre, fenêtres comprises. `ui:shots` : 72 vues, toutes capturées (les 8 échecs du premier passage venaient d'« Exporter » grisé sur une sélection vide, O18 : le déclencheur n'est plus marqué quand il est grisé).

| Point corrigé | Mesure (tuiles r2, x2 ; px CSS) |
|---|---|
| Largeur du tableau | `scrollWidth / clientWidth` : 1 176 / 1 176 à 1440, 1 032 / 1 032 à 1280 (12/10 et octobre non décrochés) ; colonne Heure 81 px (103 en r1) |
| Rangée des filtres | 1 filtre : 1 rangée à 1440 et 1280 ; « Effacer » dernier (x = 1 137 + 8 à 1440) ; 3 filtres : 2 rangées, « Effacer » en tête de la 2e. Tableau à y = 180 sans filtre ni sous-titre (218 en r1) |
| ▶ alignés | `lecteur-liste-1440__r1c1` : ▶ d'Avec l'agent à x = 866 (tuile) sur toutes les rangées, ▶ de Transfert à x = 1 162, pour « 2:22 », « 4:47 », « 3:10 », « 6:50 », « 8:46 » |
| Milliers | « 1 391 », « 13 635 € », « 4 823 appels » : espace visible en gras (Total, clair et sombre) |
| Zéros | `0:00` et `0,00 €` en `--tx-4` dans la liste, le Total et la fiche (Reverse « 0,00 € » gris, fiche 1788318) |
| Total filtré | octobre non décrochés : Résultat vide, Attente « 1:24 / moy. non décrochés », Avec l'agent et Transfert « — » sans sous-ligne |
| Fiche 1440 | deux colonnes équilibrées (1798389 : gauche Déroulé + Qualité + SMS, droite L'appel + Argent), « Appels de ce numéro » pleine largeur, rangées sur une ligne (« jeu. 18 juin 21:13 », « Transféré au Backup ») |
| Fiche 390 | titre sur 2 lignes, actions dessous ; identifiant de la plateforme coupé « … » à x ≈ 330, copier visible à x ≈ 350 ; « source · company · provider » coupé seulement entre deux parties |
| Téléphone, liste | filtres sur 3 rangées, croix visibles ; fondu au bord droit du tableau (Total « 28,8 % » sous le fondu) |
| `/calls/{id}` | bord droit de la carte = bord droit de « Copier le lien » (1 408) |
| Sombre | fond et texte du thème sombre ; Total distinct des rangées ; ▶ (accent sur fond sombre) lisibles ; « — » gris unique ; « Tout cocher » grisé quand tout est coché ; bouton Exporter principal lisible |

Points ouverts : C12 (recherche du haut), Q-V10 (délai du reverse), Q-V11 (« reste » de l'attente), Q-V12 (délai d'écriture de la durée totale). La page passe au tour 2 de revue (agents neufs + voxnode118 pour recouper « En cours » et `avg_wait_lost`).

## Page réelle, tour 2

Relecteurs (agents neufs, sur les captures r2) : designer (D1-D19), designer neuf (N1-N15), utilisateur (O1-O8). Verdict des trois : « non ». Captures du tour 3 : `scratchpad/appels/r3/` (ui:shots, 12 adresses × 1440, 1280, 390 × clair, sombre, fenêtres) et `r3/etats/` (script Playwright `t3/etats.mjs` : états hors ui:shots, plus fiche « total non reçu », fiche en cours simulée, recherche avec texte, recherche au focus, erreur du total, chargement à 1280, haut de page à 390, « Plus de filtres » à 1280). Les décisions qui touchent au métier ont leur raison écrite ; voxnode118 : nouvelles questions Q-V13, Q-V14, Q-V12 mise à jour (plan § 9).

### Métier (chiffres)

| # | Classe | Décision | Ce qui a été fait, ou la raison |
|---|---|---|---|
| O1 | importante | **Corrigée** | « En cours » = durée totale à 0 **et** appel commencé il y a moins de 30 min, décroché ou non (`sqlPending`, `isPending` : une seule borne, la durée maximale d'un appel, V2). Au-delà, l'appel prend le résultat de ses durées connues (règle unique A3) ; un décroché (`phone_answered_at`) resté à 0 s de durée totale est **« total non reçu »** (`SQL_NO_TOTAL`, `noTotal()`) : sous-ligne du Résultat « total non reçu », Attente et Total « — » (liste, fiche, « Appels de ce numéro », export), et il sort des moyennes d'attente et de durée totale de la ligne Total (sinon une attente de 0 s fausserait la moyenne). Ce n'est pas propre à la fin de la copie : 33 décrochés le 26/01/2026, 8 le 15/03/2025 sont restés à 0 s. 19/10 recalculé (`/data/calls/summary`) : 3 501 appels = **2 455 décrochés + 1 046 non décrochés**, 0 en cours, 70 « total non reçu » (58 avec une durée avec l'agent, donc décrochés ; 12 sans aucune durée : non décrochés, règle A3, comme les 37 autres depuis août qui ont `phone_answered_at` sans durée). 12/10 inchangé (3 432 / 1 391 / 2 859 / 2 318, moyennes identiques). Dans les 30 min, « En cours / durées à venir » devient « En cours / décroché » quand une durée avec l'agent est déjà là (la case d'à côté la montre). Glossaire et Q-V12 mis à jour |
| O2 | importante | **Corrigée** | Filtre Résultat = Non décrochés seul : Avec l'agent et Transfert (vides par définition) sont remplacés par **CA** et **Reverse** ; Attente prend la largeur de « moy. non décrochés ». Octobre, non décrochés : Total CA, Reverse et Bénéfice côte à côte. Et toujours : infobulle du Bénéfice du Total « CA 27 463 € − reverse 13 829 € » |
| O3 | mineure | **Corrigée en partie** | Vérifié en base (octobre) : 115 transferts d'appelants masqués (91 au Backup), 70 à 83 s, aucun enregistrement, aucun nom de marque, numéros parfois incomplets (« +331044 »). Le sens est à voxnode118 : **Q-V13** ; le mot du résultat ne change pas avant sa réponse (pas de terme inventé). Fait : quand le nom de marque manque sur un transfert à la marque, la case Marque montre le numéro composé (infobulle « Nom de la marque non enregistré : numéro composé pour le transfert ») ; fiche : le numéro et « nom non enregistré, numéro composé » |
| N5, O4 | importante / mineure | **Corrigées** | N° 1788317 vérifié : 142 s avec l'agent = 64 s de conversation + 76 s de mise en attente ; le fichier dure 1:05. Lecteur (liste, fiche) : « avec l'agent, sans la mise en attente » quand `phone_duration_pause` > 0 ; infobulle de l'en-tête Avec l'agent : « l'enregistrement ne contient pas les mises en attente » ; la fiche écrit déjà « dont conversation 1:05 · mise en attente 1:16 ». Confirmation demandée (**Q-V14**) |
| N4 | importante | **Corrigée autrement** | « moy. » sous **les trois** durées du Total. La base n'est écrite que sous Attente (« moy. décrochés », ou « moy. non décrochés »), la seule des trois durées qu'ont aussi les non décrochés ; Avec l'agent n'a de valeur que pour les décrochés et Transfert que pour les transférés (« — » sur toutes les autres lignes) : leur base est sans ambiguïté. La part des transférés (« 83,3 % des 3 432 décrochés »), leur nombre et la répartition Backup / marque passent dans l'infobulle de la case. Raison : « moy. · 83,3 % des décrochés » mesure 211 px de texte (mesuré dans la case) ; avec les largeurs fixes de D4, il ne tient pas dans 1 176 px sans réduire Marque à 16 px. Le nombre de transférés reste lisible en clair par le filtre « Transférés » (ligne Total) |

### Mise en page, mots, états

| # | Classe | Décision | Ce qui a été fait, ou la raison |
|---|---|---|---|
| D4, N2, N6 | importantes / mineure | **Corrigées** | `colgroup` et `table-layout: fixed` (classe `colfix`). Chaque colonne a la largeur de son texte le plus long, **mesuré dans la case** (12/10, 19/10, semaine 42, octobre, « masqué », toutes les pages de 500) : Heure 52 (« Heure » + chevron) ou 96 (« 30 sept. 23:58 »), Appelant 108 (« +590690001072 »), Numéro appelé 100, Résultat 140 (« non décrochés · 28,8 % »), Agent 80, Attente 92 (117 sur les non décrochés seuls), Avec l'agent 80, Transfert 70, Bénéfice 72, plus les retraits de la case **lus sur l'en-tête** (ils changent sous 1 320 px). **Marque prend le reste** : 168 px à 1440 sur un jour (134 en r2), 124 sur plusieurs jours (65 en r2), 116 à 1280 sur un jour. Les noms trop longs sont coupés « … » à la largeur mesurée (police de la case), entiers dans l'infobulle. Mesures (r3, `t3/widths.mjs`) : en-têtes au même x sur le jour, la semaine, octobre et « masqué » de Agent jusqu'à Bénéfice (Agent à 883, Bénéfice à 1 292 à 1440) ; seules Appelant, Numéro appelé, Résultat et Marque se décalent de 44 px entre Jour et plusieurs jours (largeur d'Heure). Rejeté de N2 : réserver la largeur « 18 oct. 23:58 » aussi sur un jour (44 px perdus pour Marque sur la vue la plus courante). L'année hors de l'année en cours passe **sous** la date, en gris (même largeur sur « Toutes »). Limites, écrites : avec la colonne Qualité audio (filtre de la page Qualité) le tableau dépasse de 51 px à 1440 et défile dans sa carte (fondu au bord), comme avec les autres colonnes facultatives ; entre 1 321 et 1 439 px, sur plusieurs jours, il défile de 32 px (retraits du kit plus larges au-dessus de 1 320 px : C21) |
| D3, N1 | importantes | **Corrigées en partie** | Chargement : une barre par case, dans les colonnes réelles, à gauche ou à droite comme la donnée ; en-têtes au même x pendant et après le chargement (même `colgroup`). Erreur : plus de tableau, un message et « Réessayer » dans la carte (D7). Vide : **gardé** sous les en-têtes, une rangée de message : c'est la convention du Dashboard (`Dashboard.vue` l. 358, « Aucun appel avec ces filtres. » sous l'en-tête), le saut d'en-têtes qui justifiait la remarque n'existe plus (largeurs fixes) |
| D7, N3 | importantes | **Corrigées** | « Impossible de charger les appels. » et un bouton « Réessayer » (ui-btn) dans la carte ; le code (« HTTP 500 ») en infobulle, plus de « Erreur : Erreur ». Total : « Impossible de calculer le total. Réessayer » (gris, sans rouge). Fiche : « Impossible de charger l'appel. Réessayer ». **Exporter grisé** tant que le Total n'est pas lu (chargement, erreur) ou vaut 0 (infobulle). Colonnes reste actif : choisir ses colonnes ne dépend pas des données |
| D6, N7, O6 | importantes / mineures | **Corrigées** | Plus de rouge sur les messages de recherche (« Aucun appel n° … », « Impossible de chercher (HTTP 500). Réessayez avec Entrée. ») : `ui-sec-sub`, comme le texte vide du tableau |
| D1 | importante | **Corrigée** | Tous les « — » de la fiche (Déroulé, Remarques, Qualité audio, Évaluation, Agent, Marque, Reverse) et du sous-tableau « Appels de ce numéro » ont la classe `nil` (`--tx-4`), comme la liste. Extension du contrôle T8 aux `dl.facts` : **C17** |
| D2, O5 | importante / mineure | **Corrigées** | « Toutes » sans recherche : `--tx-4`, curseur par défaut, pas de changement au survol (règle dans `Calls.vue`) ; règle pour le kit : **C18** |
| D5, O7, N11 | importante / mineures | **Corrigées (N11 en partie)** | Étiquette `ui-tag` « Liste noire » collée au numéro (après copier), comme dans la liste ; dessous, en gris : « inscrit le 10 mars 2026 · origine TelOn · note « TelOn Blacklist » ». Dates seules de la fiche au format de la page (« 10 mars 2026 », aussi pour l'évaluation et le recontact). Rejeté de N11 : retirer la source quand la note la contient ; chaque partie est maintenant nommée (O7), et la note est une saisie libre montrée telle quelle (son « Blacklist » anglais est la donnée) |
| D8 | importante | **Corrigée** | Appel en cours : Résultat « En cours, décroché » puis, en gris, « durées à la fin de l'appel » ; Avec l'agent seulement s'il est déjà écrit ; Attente, Transfert, Total et Raccroché par masqués (`r3/etats/fiche-en-cours-1440`, réponse simulée : la copie n'a plus d'appel de moins de 30 min) |
| D9 | importante | **Corrigée** | Grille de l'export décalée de −9 px (`margin: 0 -9px`) : titres de groupe et cases au x du titre de la fenêtre et de « Tout cocher » ; 14 px de marge au téléphone, comme l'en-tête de la fenêtre |
| D10 | mineure | **Corrigée** | Fiche : ▶, la durée, puis « Fichier » |
| D11, N10 | mineures | **Corrigées** | Durée : `min-width: 5ch` et chiffres à chasse fixe, dans la liste, le sous-tableau et le Déroulé |
| D12 | mineure | **Corrigée** | Boutons de `.ui-head-aside` (Actualiser, Colonnes, Exporter) à 34 px, la hauteur du choix de période et du pas à pas ; pour toutes les pages : **C19** |
| D13 | mineure | **Corrigée** | Bouton × du thème (24 px, `--tx-3`), visible dès que le champ a un texte, avec ou sans curseur ; celui du navigateur est masqué |
| D18 | mineure | **Corrigée** | « / » masqué quand le champ a le curseur (`:focus-within`) |
| D14, N8 | mineures | **Corrigées en partie** | « N° » et « Qualité audio » partout (Colonnes, en-tête, export, filtre). Rejeté : traduire Company et Provider. Ce sont les mots du métier des pages acceptées (Dashboard « Par company », Fournisseurs « nos providers et les companies ») ; « Fournisseur » désigne les deux à la fois (la page Fournisseurs réunit Companies et Providers) : traduire confondrait deux notions |
| D15 | mineure | **Corrigée** | Identifiant de la plateforme et copier dans un `inline-flex` (texte en `min-width: 0`) : copier suit le « … » |
| D16 | mineure | **Corrigée en partie** | Téléphone : Actualiser, Colonnes et Exporter en icônes (nom en `aria-label` ; le compteur de colonnes reste), à côté du pas à pas : une rangée de moins avant la recherche. Rejeté : la recherche au-dessus du choix de période ; toutes les pages refaites ont l'en-tête (titre, période) puis les filtres, et la page se lit d'abord sur grand écran |
| D17 | mineure | **Corrigée en partie** | « Fiche » du lecteur en icône au téléphone (slot de la page). Transfert, 1× et × sont dans `kit/AudioBar.vue` : **C20** |
| D19, N14 | mineures | **Coordinateur (C12)** | Recherche du haut dans `AppLayout.vue` : C12 rappelée, avec la coupe « … » et un texte court au téléphone |
| N9 | mineure | **Corrigée** | Deux `FilterPills` : Résultat, Agent, Marque, Source, Centre, **Durée**, puis les filtres de « Plus de filtres » ; Durée ne bouge plus à l'ouverture |
| N12, O8 | mineures | **Corrigées** | En-tête « Date » sur plusieurs jours, « Heure » sur un jour ; infobulle de la case : la date complète avec le jour (« lundi 18 octobre 2026, 23:58:12 ») |
| N13 | mineure | **Corrigée** | Fiche : deux colonnes de 560 px au plus (page `/calls/{id}`) ; L'appel ne part plus au milieu d'une carte de 1 376 px |
| N15 | mineure | **Rejetée (pas un défaut)** | Aucun fond de lecture dans le code (seule l'icône ❚❚ dit ce qui joue) : le gris était le survol, la souris de la capture restant sur ▶. Capture refaite souris hors du tableau (`r3/etats/lecteur-liste-1440`) |

### Mesures du tour 3 (r3, relues en pleine résolution ; px CSS)

`npm run ui:check` sur les 12 adresses : **zéro ✗** (après la dernière modification). `ui:shots` : 72 vues capturées sans échec ; tuiles `r3/tiles`, `r3/etats/tiles`. Un premier passage d'ui:shots lancé en même temps que le script d'états a capturé des erreurs serveur (« Broken pipe » du serveur PHP) : refait seul, propre.

| Point corrigé | Mesure |
|---|---|
| Colonnes fixes (D4, N2) | 1440, `t3/widths.mjs` : Agent à x = 883, Attente 981, Avec l'agent 1 106, Transfert 1 204, Bénéfice 1 292 sur le 12/10, la semaine 42 et « masqué » ; Marque 168 (jour) / 124 (plusieurs jours) ; 1280 : 116 / 74 ; `scrollWidth = clientWidth` (1 176 et 1 032) sans colonne ajoutée ; aucun texte plus large que sa case. **Faux, relevé au tour 3 de revue (D1, N1)** : vrai pour le jour seulement ; sur plusieurs jours à 1280, 1 034 / 1 032 (Marque à son minimum, fondu sur Bénéfice), et les cases Marque et Agent portaient `data-ui-ok`, donc les coupes d'Agent (« Service 11… ») n'étaient pas comptées |
| Chargement (D3, N1) | `etats/chargement-1440` : en-tête Marque à x = 128 (tuile c1), comme une fois chargé (`full__r0c1`, 128) ; une barre par case, à droite sous les chiffres |
| Erreur (D7) | `r3` (premier passage) et `etats/erreur-1440` : « Impossible de charger les appels. » en `--tx-2`, Réessayer à 14 px, Exporter grisé |
| Total (N4) | `…12-1440-clair-full__r0c2` : « 3:37 / moy. décrochés », « 4:07 / moy. », « 10:59 / moy. » |
| Non décrochés (O2) | `…month…outcome-lost…__r0c2` : Attente « 1:24 / moy. non décrochés », CA 10 886 €, Reverse 43 931 €, Bénéfice −33 045 € côte à côte |
| ▶ (D10, D11) | liste : ▶ d'Avec l'agent à x = 794 sur « 2:22 » et « 4:47 » ; fiche 1798389 : ▶ à x = 330 pour 3:26 et 2:11, « Fichier » à x = 456 sur les deux rangées |
| Liste noire (D5, O7) | fiche 1798389 : étiquette « Liste noire » après copier ; dessous « inscrit le 10 mars 2026 · origine TelOn · note « TelOn Blacklist » » (parties insécables : plus de « » » seul en fin de ligne, corrigé après la capture) |
| En cours (D8) | `etats/fiche-en-cours-1440` : Déroulé = Résultat « En cours, décroché » + « durées à la fin de l'appel », rien d'autre ; « — » de la fiche en gris (Agent, Reverse) |
| Export (D9) | `…dlg-export` : titre à x = 42, « L'appel » à 41, cases à 40 (tuile) |
| En-tête (D2, D12) | « Toutes » en `--tx-4` ; Colonnes et Exporter de y 168 à 236, comme le pas à pas |
| Téléphone (D16) | `etats/haut-390` : Colonnes et Exporter en icônes sur la rangée du pas à pas ; recherche à y = 220 (261 en r2) |
| Lecteur (N15) | `etats/lecteur-liste-1440`, souris hors du tableau : pas de fond sur la rangée qui joue |

Points ouverts : C12, C17 à C21 (coordinateur) ; Q-V10 à Q-V14 (voxnode118). La page passe au tour 3 de revue (agents neufs + voxnode118 pour recouper « total non reçu » et le 19/10 : 2 455 / 1 046).

## Page réelle, tour 3

Relecteurs (agents neufs, sur les captures r3) : designer (D1-D12), designer neuf (N1-N8), utilisateur (O1-O11). Verdict des trois : « non ». Captures du tour 4 : `scratchpad/appels/r4/` (ui:shots, 13 adresses : les 12 du tour 3 et « octobre, transférés à la marque » pour D5) et `r4/etats/` (`t4/etats.mjs`, avec la fiche Voxnode 568571 en plus). Mesures de largeur : `t4/widths.mjs` (Jour, Semaine, Mois, Dates, « masqué », non décrochés, transférés à la marque ; 1440, 1280, 1366).

### Métier (chiffres)

| # | Classe | Décision | Ce qui a été fait, ou la raison |
|---|---|---|---|
| O1, O2 | importantes | **Corrigées** | Un appel dont la durée totale n'a pas été reçue et dont le poste a enregistré le décroché (`phone_answered_at`) est **décroché**, même sans durée avec l'agent. Raison : voxnode118 (V1) définit décroché = `phone_answered_at`, comme Live ; quand aucune durée n'a été reçue, une durée avec l'agent à 0 ne prouve pas que personne n'a décroché. Un appel vu « En cours, décroché » ne passe donc plus à « Non décroché » au bout de 30 min. Une seule expression : `SQL_ANSWERED` (ligne Total, filtres) et `outcome()` (liste, fiche, « Appels de ce numéro », export). 19/10 recalculé en base et par `/data/calls/summary` : 3 501 appels = **2 467 décrochés + 1 034 non décrochés** (2 455 / 1 046 au tour 3 : les 12 appels sans aucune durée changent de camp), 70 sans durée totale reçue, aucun transféré parmi eux. 12/10 et octobre (hors 19/10) inchangés. Glossaire mis à jour |
| D4, N2, O6 | importantes / mineure | **Corrigées** | Un seul libellé, le fait exact : **« durée totale non reçue »** (le mot déjà employé dans l'infobulle ; « durées non reçues » serait faux pour les 58 appels dont la durée avec l'agent est arrivée). Liste : « Décroché » / « durée totale non reçue » ; fiche : Résultat « Décroché », dessous « durée totale non reçue » (la phrase « jamais reçue : ni attente ni durée totale » est supprimée ; « jamais » n'est plus écrit) ; export : « Décroché, durée totale non reçue » ; « Appels de ce numéro » : même texte. L'explication (« attente et durée totale inconnues, hors des moyennes du Total ») est dans l'infobulle de la case Résultat, d'Attente « — » et de Durée totale « — », et dans celle de l'en-tête Résultat. Infobulle du Résultat du Total : « 2 467 décrochés (70,5 % des appels), dont 70 sans durée totale reçue » ; celle de l'Attente donne déjà le nombre exclu de la moyenne |
| O5 | importante | **Corrigée autrement** | Le CA est montré d'office, **sous le Bénéfice dans la ligne Total** (« 10 545 € / CA 17 916 € » le 19/10), sauf quand la colonne CA est affichée (non décrochés, ou ajoutée). Raison du rejet de la colonne CA par défaut : mesuré, elle coûte 82 px à 1440 et 74 à 1280 ; sur plusieurs jours à 1280 il ne resterait que 8 px à Marque. Rejeté aussi : CA à la place du Bénéfice sur aujourd'hui seulement (une colonne qui change de sens selon le jour). Le Bénéfice reste calculé comme au Dashboard (reverse absent = 0) tant que Q-V10 n'a pas de réponse ; l'infobulle du Total donne le nombre d'appels sans reverse |
| O7 | mineure | **Corrigée** | Appel en cours : CA, Reverse et Bénéfice « — » (infobulle « Compté à la fin de l'appel ») dans la fiche, et dans la liste |

### Largeurs (une rangée sur une ligne, rien de coupé)

| # | Classe | Décision | Ce qui a été fait, ou la raison |
|---|---|---|---|
| D1 | importante | **Corrigée** | La mesure du tour 3 était fausse pour plusieurs jours à 1280 (1 034 / 1 032) : corrigée dans « Mesures du tour 3 ». Largeurs refaites (ci-dessous) ; mesuré à 1280 sur Jour, Semaine, Mois, Dates, « masqué », non décrochés et transférés à la marque : `scrollWidth = clientWidth = 1 032`, pas de fondu, Bénéfice entier (en-tête à x = 1 140, largeur 116). À 1440 : 1 176 / 1 176 partout |
| D2, N1, O3 | importantes | **Corrigées** | Agent : 100 px (« Service 118500 » mesure 96,5 px dans la police de la case ; « prepose9TEST » 94,9). Attente : 46 px, la largeur de son en-tête et de ses chiffres ; « moy. décrochés » (ou « moy. non décrochés ») de la ligne Total prend aussi la case d'Agent du Total, toujours vide (`colspan`), donc plus de réserve de 54 px sur chaque rangée. Avec l'agent 76, Transfert 68 (en-tête et « ▶ 29:58 » à 5 ch). `data-ui-ok` retiré des cases Marque et Agent quand les largeurs sont fixes : `ui:check` voit désormais toute coupure. Mesure (`t4/widths.mjs`) : aucune case Agent coupée sur les 7 vues × 2 largeurs ; Marque : 182 px à 1440 sur un jour (168 au tour 3), 134 sur plusieurs jours (124), 126 / 82 à 1280 (116 / 74) |
| D3 | importante | **Corrigée** | Numéro appelé : 104 px ; le plus long de la base est à 10 chiffres (« 08 93 04 05 44 », 100,3 px) ; plus aucun numéro appelé coupé. Si un numéro ne tenait pas, il est coupé sans espace avant « … » (même mesure que Marque). Dans Marque (transfert sans nom de marque : le numéro composé), un numéro trop long **passe à la ligne entre deux groupes de chiffres**, dans la couleur et la taille de la valeur : plus de « 01 74 18 1… » (vu à 1280 sur « masqué ») |
| D5 | importante | **Corrigée** | Filtre Résultat à une seule valeur (Non décrochés, Transférés à la marque, Transférés au Backup) : la colonne Résultat est masquée (296 px de Marque sur octobre, transférés à la marque, à 1440). Gardée pour « Décrochés » et « Transférés » : elle y distingue encore sans transfert / à la marque / au Backup. Avec O1, un non décroché n'a plus de sous-ligne à porter ailleurs. Trouvé en corrigeant : avec O1, **aucun** non décroché n'a d'agent ni de marque (octobre : 17 010 non décrochés, 0 nom d'agent, 0 nom de marque) ; avec le filtre Non décrochés, Agent et Marque ne montraient que « — » : masquées aussi (même règle qu'Avec l'agent et Transfert, O2 du tour 2), le Numéro appelé prend le reste, Attente reprend la largeur de « moy. non décrochés » |
| N4 | mineure | **Corrigée** | La source n'est plus redite sous le numéro appelé quand elle porte le même texte (« 118500 » sous « 118500 ») |
| O8 | mineure | **Rejetée** | Le jour de la semaine dans la colonne Date de plusieurs jours coûterait 28 px (« lun. 30 sept. 23:58 »), pris sur Marque, qui n'a plus que 82 px à 1280 ; il est dans l'infobulle de chaque date (« lundi 18 octobre 2026, 23:58:12 »). Le sous-tableau de la fiche a la place : il le garde (le retirer enlèverait une information utile pour lire les habitudes d'un appelant) |

### Fiche, mots, états

| # | Classe | Décision | Ce qui a été fait, ou la raison |
|---|---|---|---|
| O4 | importante | **Corrigée** | Lecteur : quand l'appel a une mise en attente, la sous-ligne dit « lun. 12 oct. 23:59 · sans mise en attente » (au lieu de « avec l'agent, sans la mise en attente », coupé à 1440) ; la partie écoutée reste lisible par le bouton d'à côté (« Transfert ») et par « transfert » sur l'autre partie. Liste et fiche |
| N3, O10 | mineures | **Corrigées** | `?call_id=` inconnu : l'identifiant est mis dans le champ (avec ×), comme une saisie ; le message reste |
| N5 | mineure | **Corrigée en partie** | Mesuré : dans la fenêtre, la grille de 560 px s'appliquait déjà (colonnes de 500 px, la fenêtre est plus étroite que 2 × 560). Colonnes ramenées à 480 px (fenêtre et page) : L'appel à x = 524 au lieu de 532 ; le texte le plus long d'une colonne (« source · company · provider », 300 px) tient encore sur une ligne. Rejeté : ajuster les colonnes au contenu ; avec ← → la colonne de droite bougerait d'un appel à l'autre. Le vide ne reste que sur les fiches courtes (non décrochés) |
| N7 | mineure | **Corrigée** | Durée avec l'agent ou de transfert sans enregistrement : infobulle « Pas d'enregistrement » sur la case. La durée est alignée à droite : elle est au même x qu'une durée écoutable, ▶ ou non |
| N8 | mineure | **Corrigée** | « Durée totale » (Colonnes, en-tête, fiche, sous-tableau « Appels de ce numéro », export « Durée totale (s) ») ; « Total » ne désigne plus que la ligne Total |
| D6 | mineure | **Corrigée** | `dl.facts` : `line-height: 20px` sur `dt` et `dd`, `min-height: 20px` sur `dd`, lecteur (`.rec`) à 20 px : même pas quel que soit le contenu |
| D7 | mineure | **Corrigée** | Agent : le centre dessous, en gris (comme l'opérateur sous l'appelant, et comme dans la liste) ; Plateforme : l'identifiant toujours dessous (`display: flex`) |
| D8 | mineure | **Corrigée** | Export : filet du pied bord à bord (comme sous l'en-tête) ; « Lundi 12 octobre », casse du sélecteur ; « Raccroché par » dans « L'appel » (fenêtre et ordre du fichier, `EXPORT_COLUMNS`) |
| D9 | mineure | **Corrigée** | Menu Colonnes : groupes et ordre de l'export (L'appel : N°, Plateforme ; Numéros : Opérateur, Company, Provider ; Durées : Durée totale ; Argent : CA, Reverse ; Enregistrements et qualité : Qualité audio), petits titres de groupe. Le menu n'est plus borné à 392 px (borne du kit) : avec les titres, Qualité audio passait sous le bord et il fallait défiler |
| D10 | mineure | **Corrigée** | Chargement : rangées à deux barres (valeur et sous-ligne), à la hauteur d'une vraie rangée, et une rangée Total en squelette sur le fond du Total |
| D11 | mineure | **Corrigée** | Raccroché par (Voxnode, `callee`) : « L'appelé », infobulle « Voxnode ne précise pas si c'est l'agent ou la marque » |
| D12 | mineure | **Corrigée** | « Appels de ce numéro » sans cadre propre : filet d'en-tête et filets entre rangées, texte au x du titre de la section (`--edge-x: 0`) |
| O9 | mineure | **Corrigée** | « Tous ses appels › », collé à « 5 autres appels, toutes dates » (même tournure que « Ses appels de ce jour › » de la fiche) |
| Téléphone (trouvé en corrigeant) | — | **Corrigé** | `ui:check` contrôle maintenant les tableaux à 390 px : la colonne Appelant, masquée par CSS au téléphone, faussait la ligne de base ; elle n'est plus rendue (l'appelant est déjà sous l'heure). Au téléphone (et avec colonnes ajoutées) le tableau défile : l'agent n'est plus coupé, la marque est coupée à 115 px avant le rendu (mesurée), un numéro jamais |
| N6, O11 | mineures | **Corrigées (pour ce tour) + C22** | Les 48 tuiles 390 périmées de `r3/tiles` sont supprimées ; les captures du tour 4 sont dans un dossier neuf (`r4`). Pour que ça n'arrive plus : C22 |

### Mesures du tour 4 (r4, relues en pleine résolution ; px CSS sauf « tuile »)

`npm run ui:check` sur 13 adresses (les 12 du tour 3 et « octobre, transférés à la marque ») : **zéro ✗**, clair, sombre, fenêtres et téléphone (nouveaux contrôles de tableaux à 390 px compris). `ui:shots` : dossier `r4` vidé puis 78 vues ; les 6 vues « non décrochés » ont échoué au premier passage (le déclencheur de la fiche visait la case Résultat, masquée par D5 ; il vise maintenant Attente), refaites seules sans échec ; tuiles de cette adresse supprimées puis redécoupées. États : `r4/etats` (`t4/etats.mjs`), lancé après ui:shots, pas en même temps.

| Point corrigé | Mesure |
|---|---|
| Largeurs (D1, D2, D3, N1, O3) | `t4/widths.mjs`, Jour, Semaine, Mois, Dates, « masqué », non décrochés, transférés à la marque : 1440 `scrollWidth = clientWidth = 1 176`, 1280 `1 032 = 1 032`, pas de fondu ; aucune case Agent ni Numéro appelé coupée. Tuiles : `…W42-1280-clair-full__r0c0` « 08 93 04 06 40 » entier (18 oct. 23:00) ; `__r0c1` « Service 118500 » entier, Bénéfice « 55 496 € » entier, bord droit de la carte visible. 1366 sur plusieurs jours : 22 px de trop (C21) |
| Total (D2, O5) | `…19-1440-clair-full__r0c2` : « 3:28 / moy. décrochés » sur les cases Agent et Attente, « 10 545 € / CA 17 916 € » ; octobre : « 164 582 € / CA 328 649 € » entier (90 px) |
| Résultat (O1, D4) | `…19-1440-clair-full__r0c0` : 21:23 « Décroché / durée totale non reçue » (GLS, dedi016, `__r0c1`) ; Total « 1 034 non décrochés · 29,5 % » |
| Filtre à une valeur (D5) | `…outcome-lost-1440-clair-full__r0c0/__r0c1` : Date, Appelant, Numéro appelé, Attente, CA, Reverse, Bénéfice ; « 1:24 / moy. non décrochés » entier |
| Numéro dans Marque (D3) | `calls-q-masqu…-1280-clair-full__r0c1` : « 03 20 66 / 84 25 » sur deux lignes, même couleur et même taille, rangée de 54 px comme les autres |
| Fiche (D6, D7, D11, N8, O6) | `etats/fiche-1808063-1440__r0c0` : « Décroché / durée totale non reçue », pas de 54 px tuile entre chaque rangée du Déroulé (369, 423, 477, 531, 585) ; `fiche-568571-1440__r0c0/__r0c1` : « Raccroché par : L'appelé », « Durée totale 9:14 », Agent « prepose991 » puis « Lamia » dessous, identifiant Voxnode sous « Voxnode » |
| Sous-tableau (D12, O9, N8) | `etats/fiche-1798389-1440__r1c0/__r1c1` : plus de cadre ; « Date » au x de « Appels de ce numéro » (40 tuile) ; « Tous ses appels › » collé à « 1 autre appel, toutes dates » ; en-tête « Durée totale » |
| En cours (O7) | `etats/fiche-en-cours-1440__r0c1` : CA, Reverse, Bénéfice « — » gris |
| Lecteur (O4) | `etats/lecteur-liste-1440__r1c0` : « lun. 12 oct. 23:59 · sans mise en attente » entier |
| Chargement (D10) | `etats/chargement-1440__r0c1` : rangée Total en squelette sur le fond du Total, rangées à deux barres de la hauteur des vraies (pas de 108 tuile = 54 px) |
| Export (D8) | `…12-1440-clair-dlg-export` : « 4 823 appels · Lundi 12 octobre » ; filet du pied de x = 0 à 1 324 (tuile), comme celui de l'en-tête ; « Raccroché par » dans L'appel |
| Colonnes (D9) | `etats/colonnes-ouvert-1440__r0c2` : cinq groupes titrés, ordre de l'export |
| `call_id` inconnu (N3, O10) | `calls-call_id-99999999-1440-clair-full__r0c0` : « 99999999 » dans le champ, avec ×, et « Aucun appel n° 99999999. » |
| Téléphone | `…12-390-clair-full__r0c0` : Heure, Numéro appelé, Résultat ; l'appelant sous l'heure |

Points ouverts : C12, C17 à C22 (coordinateur) ; Q-V10 à Q-V14 (voxnode118). Nouveau chiffre à recouper par voxnode118 : 19/10 = 2 467 décrochés + 1 034 non décrochés (règle O1).

## Finition

États déclarés (`window.__uiStates` / `__uiSetState`, `import.meta.env.DEV` seulement ; rien n'est écrit en base) :

| Adresse | États |
|---|---|
| Jour passé sans recherche ni filtre (12/10, 19/10) | chargement, rechargement, erreur, erreur-total, filtres (décrochés + 1er centre + durée ≥ 60 s), filtres-vide, plus-de-filtres, colonnes, colonnes-ajoutees (toutes les facultatives), tranche-horaire (14:00-14:30), recherche-numero (appelant de la 1re rangée), recherche-inconnue (98765432), lecteur, fiche-retour (« Appel de hh:mm »), fiche-lecteur, export-rien-coche |
| `/calls` (aujourd'hui, sans appel) | chargement, erreur |
| `/calls/{id}` (CallDetails, via `CallSheet.uiState`) | chargement, erreur, introuvable |
| Autres adresses (mois filtré, semaine, dates, recherche, `call_id` inconnu) | aucun : chacune est elle-même un état |

Déclencheurs `data-shot` : `fiche` (carte de la liste, clic sur Attente de la 1re rangée) et `export` (déjà posés).

`npm run ui:check` sur les 13 adresses : avant, aucun état contrôlé (0 ✗ au tour 4) ; après, **0 ✗** pour chaque adresse. Le premier passage complet a donné des ✗ qui ne viennent pas de la page : « Execution context was destroyed » (Vite recharge toutes les pages ouvertes quand un autre agent modifie un fichier PHP, `refresh: true`), « Failed to fetch dynamically imported module » (Vite sous charge 40), « la page déborde » à 390 sur 5 adresses (mesuré juste après, `scrollWidth = 390` ; repassé : ✓) et serveur PHP tombé pendant les états (charge de la machine). Corrigé dans la page : délai d'attente des états porté à 60 s ; lecteur : à défaut d'un appel avec agent et transfert enregistrés sur la page, le premier avec la partie agent (19/10). Chaque adresse repassée ensuite : ✓.

`ui:shots --dialogs` : 78 vues, 276 captures d'état, 0 échec ; tuiles dans `scratchpad/fin/appels/r1/tiles`. Relu en pleine résolution : chargement (squelette, rangée Total), fiche-retour (« ↶ Appel de 23:59 »), export-rien-coche (Exporter grisé), introuvable à 390, recherche-numero à 390 (« appelant 06 00 00 00 01 · toutes les dates », Total 1 appel), lecteur (barre en bas, ⏸ sur la rangée). Sur la capture pleine page, la barre de lecture fixe apparaît au bas du premier écran, au milieu du tableau : effet de la capture, pas de la page (vu à 1440 × 900 : barre au bas de la fenêtre).

Remarques ouvertes du dernier tour : aucune (tour 3 : toutes décidées). Points ouverts inchangés : C12, C17 à C22 (coordinateur), Q-V10 à Q-V14 (voxnode118).

## Finition, tour 1

Relecteurs (agents neufs, captures `fin/appels/r1`) : designer (D1-D14), designer neuf (N1-N11), utilisateur (O1-O8), analyste (A1-A5). Remarques en double regroupées. Captures après correction : `fin/appels/r2` (tuiles `r2/tiles`) ; mesures : `fin/appels/f1/m1.mjs`, `m2.mjs`.

| # | Classe | Décision | Raison et mesure |
|---|---|---|---|
| D1, O1, A1 | bloquante | **Corrigée** | Cause confirmée : `overflow-x: auto` posé sur la carte en faisait le cadre de l'en-tête collant (`top: var(--top-h)` = 56 px). Le tableau défile maintenant dans un `.ui-tscroll` (cadre du kit), qui remet `--top-h: 0px` quand il défile (`.scrollx`, comme `.ui-split`). Mesuré (`m1.mjs`, 12/10, colonnes ajoutées) : en-tête 180-220, Total 220-274 à 1440, 1366 et 1280 ; Semaine 42 à 1366 (`scrollWidth` 1 132 / 1 102, le cas « non vérifié » d'O1 et A1, il défile bien) : en-tête 180-220, Total 220-274. Contrôle automatique « en-tête au-dessus de la 1re rangée » : demandé au coordinateur (C23, `scripts/ui-*` hors de mon périmètre) |
| D2, N2, O4 | importante | **Corrigée** | En erreur, ni carte ni pied : la `Notice` seule (le pied lisait les rangées d'avant l'erreur). Pied affiché seulement si la liste est là, sans erreur, et plus longue que le plus petit choix (`showPager`) |
| D3, N3, O2 | importante | **Corrigée** | Pied de ListTable sorti en composant du kit (`kit/ListPager.vue`), utilisé par ListTable (Numéros, sans changement de rendu : ui:check ✓) et par Appels : dans la carte, filet `--line`, 48 px, « 1–50 sur 4 823 », `SelectField` « 50 par page » (50, 100, 250, 500), ‹ › à droite |
| O5 (pied) | mineure | **Corrigée** | Pied masqué quand toute la sélection tient dans 50 lignes (recherche d'un numéro : « 1–1 », flèches grisées, rien à choisir). Rejeté : retirer « 1 non décroché · 100,0 % » du Total pour un seul appel ; c'est la règle de toute sélection, une exception pour un appel serait une règle de plus |
| D4, N3, A5 | importante | **Corrigée en partie** | Rejeté : passer la liste sur ListTable. Sa forme n'y entre pas : ligne Total en tête avec cases fusionnées (`colspan`), squelette de cette ligne, largeurs mesurées sur la police ; ListTable n'a ni rangée de tête ni `colspan`, l'y ajouter changerait le kit de toutes les listes pour une page. Exception écrite dans `kit-unification.md` (« Ce qui reste »), comme le permet la règle (« tableau écrit à la main … avec les mêmes classes »). Copies locales retirées : `.nil` et la détection des zéros (→ `isNil` de `kit/table.js`, `td.zero` du thème, ligne Total comprise), `.pl` (→ `.ui-btn.icon.sm`), pied (→ `ListPager`), `.lnk-b`, `.reset`, `.more-f` (→ `.ui-lnk`), cadre d'erreur (→ `Notice` seule), défilement (→ `.ui-twrap` / `.ui-tscroll`). Restent locaux, écrits dans l'exception : chevron de tri devant les colonnes de chiffres, coupure mesurée (`colfix`), squelette à deux barres |
| D5, A5 | importante | **Corrigée** | ▶ = `.ui-btn.icon.sm` (26 px, nouvelle variante du thème : Numéros, Service, À vérifier et Marques demandées posaient chacune leur 26 px) avec `.on` pendant la lecture, dans la liste, le Déroulé de la fiche et « Appels de ce numéro ». Tenu dans la ligne de 19 px (marges négatives) : rangées de 54 px inchangées (ui:check T17 ✓) ; colonne Transfert portée à 76 px (mesurée : l'en-tête était décalé de 6,6 px). Trouvé en relisant r2 : la coupure des cases (`colfix`, `overflow: hidden`) rognait le haut et le bas du bouton ; la case d'écoute n'est plus coupée |
| D6, N4 | importante | **Rejetée (déjà démontré), C24** | La barre est sur les captures r1 : `ui:shots --dialogs` agrandit la fenêtre à 2 400 px de haut, la barre fixe est donc au bas de ces 2 400 px, au milieu du tableau, sur la tuile `__r3c0` (y = 730-840 de la tuile : « 07 00 00 00 02 · dedi030 », « lun. 12 oct. 23:59 · sans mise en attente », ⏸, −10, 0:00, piste), que les relectures n'ont pas ouverte. Le bas de page vide est la réserve `.ab-space` (56 px). Tuiles r2 à relire : `…-state-lecteur__r3c*` et `…-state-fiche-lecteur__r3c*`. Demande au coordinateur : capturer aussi la fenêtre visible pour les états (C24) |
| D7 | importante | **Corrigée** | Export : « Tout cocher / Tout décocher », « Aucun appel à exporter. » et Exporter dans l'emplacement `#foot` de DetailDialog (pied fixe, filet du kit) ; `.exp-f` et ses marges négatives supprimés |
| D8, N5, N6 | importantes | **Corrigées en partie** | Corrigé : le choix s'appelle « Tous les décrochés » (pastille entière, 228 px, plus de « … » ni d'espace avant) ; « Plus de filtres » garde ce libellé partout (N11). Rejeté : une seule ligne avec trois filtres actifs. Mesuré (`m1.mjs`) : recherche 209 + Résultat 228 + Agent 79 + Marque 90 + Source 86 + Centre 176 + Durée totale 204 + Plus de filtres 111 + Effacer 71 + 8 écarts = 1 318 px, pour 1 176 px de carte à 1440 et 1 032 à 1280. Tenir sur une ligne obligerait à cacher les valeurs choisies (que N6 demande lisibles) ou à retirer un filtre de la rangée. La rangée passe à la ligne seulement quand l'utilisateur pose des filtres, jamais à l'arrivée des données ; à vide, une ligne à 1440 et 1280 (plan D9, inchangé) |
| D9, N8 | mineure, importante | **Corrigées** | Erreur de la liste : `Notice` seule, sans carte autour. Erreur du total : dans la rangée, en `.v` + `.d` (hauteur d'une rangée Total, 54 px), texte `ui-neg` et lien « Réessayer » en `.ui-lnk`. Rejeté : la même forme pour les deux « Réessayer » ; une `Notice` (40 px, cadre) dans une rangée de tableau ferait sauter le tableau, ce que D9 reproche justement |
| D10 | mineure | **Corrigée** | Sous-ligne du squelette : 9 px + marges 4/3 = 16 px. Mesuré : squelette 274, 328, 382, 436 ; vraies rangées 274, 328, 382, 436 (pas de 54 px) |
| D11, N8 | mineures | **Corrigées** | `.lnk-b`, `.reset`, `.more-f` supprimés : `.ui-lnk` du thème partout (« Plus de filtres », « Effacer », « Toute la journée », « Effacer les filtres », « Réessayer ») ; la page ne garde que la mise en page (icône, hauteur de 30 px) |
| D12 | mineure | **Corrigée** | Téléphone : le compteur de Colonnes est posé sur le coin du bouton (34 px gardés) ; les outils ne passent plus sous le pas à pas |
| D13, N10, O5 | mineures | **Corrigées** | Numéro trouvé (saisi ou venu de l'adresse) écrit dans le champ au format de la page (« 06 00 00 00 01 »), sans relancer la recherche. Largeur : le saut venait du focus (la touche « / » disparaissait) ; corrigé dans le thème (`visibility`), le champ garde 209 px vide, rempli ou avec le curseur (mesuré) |
| D14 | mineure | **Corrigée** | « Raccroché par : L'appelant » (paire avec « L'appelé » ; fiche et export) ; Qualité audio : « Paquets perdus : 0,1 % à la réception · 0,2 % à l'envoi » (`loss_pct` / `sent_loss_pct` de `call_quality`, plan § 4) |
| N1 | importante | **Corrigée** | Le parcours marchait (CallSheet recharge à chaque identifiant) ; l'état prenait la 2e rangée de la liste, montrée aussi par fiche-lecteur. L'état ouvre maintenant un appel qui a d'autres appels du numéro, puis le premier de « Appels de ce numéro », comme un clic. Bouton : « Appel de 23:59:16 » (avec les secondes, comme le titre) |
| N7, O3 | importantes | **Corrigées** | Pastille « Durée totale » ; valeurs en m:ss (« 1:00 et plus », « 27:46:40 et plus » pour 100 000 s), saisie « 5:00 » ou « 300 » (secondes). `RangePill` reçoit l'option `time` (avant : « 5:00 » tapé donnait 500 s) ; sans elle, nombres avec l'espace des milliers. Rejeté : une pastille « Avec l'agent » ; besoin non confirmé (O3 le dit lui-même) |
| N9 | mineure | **Corrigée** | Infobulle : « CA 27 463 € − reverse 13 829 €, montants arrondis à l'euro ». Rejeté : calculer le Bénéfice sur les sommes arrondies ; il différerait d'un euro de celui du Dashboard pour la même journée |
| N11 | mineure | **Corrigée** | « Plus de filtres » / « Moins de filtres » à toutes les largeurs (plus de « Filtres ») |
| O6, A3 | mineure, importante | **Corrigées** | Décroché sans durée totale reçue et sans CA (`CallController::moneyUncounted` : 70 sur 70 le 19/10, CA 0 et reverse vide) : CA, Reverse, Bénéfice « — » gris, infobulle « Durée totale non reçue de la plateforme : CA pas compté », dans la liste et la fiche ; vides dans l'export. Total : infobulles du CA et du Bénéfice « 70 décrochés sans durée totale reçue : CA pas compté ». Glossaire de l'assistant mis à jour. À confirmer par voxnode118 (Q-V12) |
| A2 | importante | **Corrigée** | Sous-ligne du Bénéfice du Total : « 928 sans reverse » quand des appels n'ont pas de reverse (sinon « CA … » comme avant) ; c'est un nombre, rien n'est estimé. Base : 21 à 42 appels sans reverse par jour du 12 au 16/10, 417 le 17/10, 928 le 19/10 ; octobre 1 747, numéros masqués toutes dates 3 258. Colonne Bénéfice à 118 px (« 99 999 sans reverse » = 116,3 px). Rejeté : distinguer « source sans reverse » selon l'historique de chaque source (règle de plus, sans définition de voxnode118) ; Q-V10 relancée avec ces chiffres |
| A4 | importante | **Corrigée** | Résumé : `with_agent` (décrochés avec une durée avec l'agent, même base que la moyenne). Infobulle : « Moyenne des 2 455 décrochés qui ont une durée avec l'agent (sur 2 467) » ; si les deux nombres sont égaux, « Moyenne des N décrochés » |
| O7 | mineure | **Corrigée** | `/calls/{id}` inconnu : « Aucun appel n° 1808063. », le texte de la liste |
| O8 | mineure | **Corrigée en partie** | Fiche : `CopyButton` du kit (« Copié », « Copie impossible ») au lieu de `.cp`. Rejeté : l'étiquette « Liste noire » dans la liste ; une étiquette de 22 px ne tient pas dans la sous-ligne de 16 px sans changer la hauteur des rangées (T17) ; la fiche a la place et garde l'étiquette |

### Mesures du tour (r2, relues en pleine résolution)

`npm run ui:check` sur les 13 adresses (états compris, clair, sombre, 390) : **0 ✗** ; Dashboard, Live, Qualité, Service (API de test), Marques demandées, Numéros, À vérifier, Liste noire : 0 ✗ après les changements du kit. `ui:shots --dialogs` lancé adresse par adresse (le serveur tombait sous la charge des autres chantiers ; vues ratées refaites) : 516 captures dans `r2`, tuiles `r2/tiles`. Relu en pleine résolution :

| Point | Tuile r2 | Mesure |
|---|---|---|
| En-tête et Total, colonnes ajoutées | `…10-12-1440-clair-state-colonnes-ajoutees__r0c0` | en-tête à y = 397 (tuile), Total entier (« Total / 4 823 appels ») sous l'en-tête |
| Erreur de la liste | `…10-12-1440-clair-state-erreur__r0c1` | Notice seule, sans carte ni pied |
| Erreur du total | `…10-12-1440-clair-state-erreur-total__r0c0` | message et « Réessayer » dans la rangée ; 1re rangée à y = 547, comme avec le Total |
| Pied | `…10-12-1440-clair-full__r4c2` | dans la carte, filet, « 50 par page », ‹ › ; rangées et pied alignés au bord droit |
| ▶ | `…10-12-1440-sombre-state-lecteur__r0c1` | 26 px entiers (plus rognés), rangée Vinted allumée (⏸, fond accent) |
| Lecteur | `…10-12-1440-clair-state-lecteur__r3c0/__r3c1` | barre à y ≈ 730-840 de la tuile : titre, sous-titre, Transfert, vitesse, Fiche |
| Fiche-retour | `…10-12-1440-clair-state-fiche-retour__r0c0/__r0c1` | « 07 00 00 00 02, jeudi 30 janvier 2025, 20:36:58 », n° 715617 ; bouton « ↶ Appel de 23:59:16 » ; « Raccroché par : L'appelant » ; copier du kit |
| Export | `…10-12-1440-clair-dlg-export` | pied du kit : Tout cocher (grisé), Tout décocher, Exporter |
| Téléphone, colonnes ajoutées | `…10-12-390-clair-state-colonnes-ajoutees__r0c0` | compteur « 9 » sur le coin, outils à côté du pas à pas |
| Durée totale non reçue, sans reverse | `…10-19-1440-clair-state-lecteur__r0c2` | Booking.com, GLS, Ornikar : Bénéfice « — » ; Total « 10 545 € / 928 sans reverse » entier |
| Filtres | `…10-12-1440-clair-state-filtres__r0c1` | « Centre | Madagascar », « Durée totale | 1:00 et plus », deux lignes (rejet motivé, D8) |

## Finition, tour 2

Relecteurs (agents neufs, captures `fin/appels/r2`) : designer (D1-D9), designer neuf (N1-N8), utilisateur (O1-O4). Captures après correction : `fin/appels/r3` (tuiles `r3/tiles`) ; mesures : `fin/appels/f2/m1.mjs`.

| # | Classe | Décision | Raison et mesure |
|---|---|---|---|
| D1 | importante | **Corrigée** | Cases du menu Colonnes et de la fenêtre Exporter : `class="ui-check"` (case du kit, fond `--bg`, bord `--line-3`, cochée `--acc` + coche `--bg`, en clair et en sombre). Rejeté : styler `.ui-opt input[type=checkbox]` dans le thème ; la règle du kit est « la page emploie la classe du rôle », et le changement toucherait en cours de chantier Centres (autre agent). Les autres cases natives (Dashboard, Numéros ×2, Sources, Centres, menu de Centres) : C26 |
| D2 | importante | **Corrigée** | Ligne Total : montants à l'euro à partir de 100 €, au centime en dessous (`eurT`), comme les rangées ; « 0,02 € » n'est plus « 0 € » ni grisé (seul un montant nul l'est, règle NIL). Infobulle : « montants arrondis à l'euro » seulement si un montant atteint 100 € |
| D3 | importante | **Corrigée** | `.pop-gl` et `.exp-gl` supprimés : `.ui-pop-sec` du thème dans le menu Colonnes (filet `--line` entre groupes, comme le menu de Service) et dans la fenêtre Exporter (chaque groupe est dans sa colonne, le titre y est le premier enfant : pas de filet) |
| D4 | mineure | **Corrigée** | Règle locale `.ui-dlg-h4 .ui-more.all { margin-left: 0 }` retirée : « Tous ses appels › » à droite du titre, comme partout (P1). La proximité avec « 5 autres appels » ne justifie pas une exception |
| D5 | mineure | **Corrigée (thème)** | `.ui-lnk:disabled, .ui-lnk:disabled:hover { color: var(--tx-4); cursor: default; }` dans theme.css ; la règle de Calls.vue est retirée |
| D6 | mineure | **Rejetée (fichier réel), précisée** | Vérifié : appel 1788317 (12/10 21:59, Vinted), `duration_agent` 142 s dont `phone_duration_pause` 76 s ; le fichier `RT_b465…_agent.mp3` dure 65,8 s (afinfo, 32 kb/s) = 142 − 76. L'enregistrement ne contient pas les mises en attente (infobulle de la colonne). Ce n'est ni un fichier de remplacement ni un fichier tronqué. Le sous-titre de la barre le dit déjà (« … · sans mise en attente ») et la fiche détaille « conversation · mise en attente ». Essayé : « sans les 1:08 de mise en attente » dans la barre ; coupé « … » à 1440 (r3, état lecteur du 19/10), retiré |
| D7 | mineure | **Corrigée** | Exporter désactivé quand la liste ou le total est en erreur (`canExport` : total connu, sans erreur), infobulle « Rechargez la liste pour exporter » |
| D8 | mineure | **Corrigée autrement (thème)** | Rejeté : 14 px à droite. Un bouton à cadre posé dans un cadre se règle sur son propre cadre (retraits égaux en haut, à droite, en bas), pas sur le retrait du texte nu de gauche ; la croix de fermeture, sans cadre, garde 8 px (son icône tombe à 14 px du bord, comme le texte). Mesuré sur r2 : 6 px en haut et en bas, 8 px à droite ; corrigé : `.ui-alert .act:last-child { margin-right: -2px }` → 6 / 6 / 6 |
| D9 | mineure | **Corrigée (thème)** | `svg.lucide-pause-icon { fill: currentColor; }` (classe émise par lucide-vue-next 0.468) : barres pleines partout où l'icône sert (barre de lecture, ▶ des listes, fiche) |
| N1 | importante | **Corrigée** | Fiche : « Durée totale 0:00 » en `.nil` (gris), comme Attente. Contrôle automatique des `dl.ui-facts` : C17 (relancé) |
| N2 | importante | **Corrigée** | « Appels de ce numéro », Durée totale : `isNil` de `kit/table.js` sur la valeur affichée (« 0:00 » et « — » en `.zero`) |
| N3 | mineure | **Corrigée (thème)** | `.ui-facts dd.strong.nil { font-weight: 400; }` : « Bénéfice 0,00 € » gris et en graisse normale, dans toutes les fiches |
| N4 | mineure | **Corrigée** | Squelette de la ligne Total : une barre seulement dans les cases qui portent un chiffre (Heure, Résultat sauf filtre Résultat, Attente, Avec l'agent, Transfert, Durée totale, CA, Reverse, Bénéfice, Qualité) ; Appelant, Numéro appelé, Marque, Agent, Opérateur, Plateforme, N° vides |
| N5 | mineure | **Corrigée** | Un seul libellé : « Effacer les filtres » dans la rangée des filtres et dans l'état vide (le même que FilterPills ailleurs) |
| N6 | mineure | **Corrigée** | ▶ dans « Appels de ce numéro » seulement si la durée avec l'agent est > 0, comme dans la liste. Base : 2 appels sur 1 135 558 ont un enregistrement agent sans durée avec l'agent (1867575 et 1868359, 09/11, appelant 09 00 00 00 01, appels de test) ; pas de question à voxnode118 pour ce cas |
| N7 | mineure | **Corrigée autrement** | Identifiant de la plateforme entier (passé à la ligne s'il est trop long) au lieu d'être coupé : copier suit sa fin, à 4 px comme pour l'appelant, à toutes les largeurs ; rien de caché au téléphone |
| N8 | mineure | **Corrigée** | Focus automatique de la recherche retiré : la page s'ouvre sans champ allumé, comme Dashboard, Live et Numéros ; « / » reste le raccourci (et reste visible) |
| O1 | importante | **Corrigée** | Argument retenu : A2 faisait disparaître le CA de la vue par défaut tous les jours observés. Sous-ligne du Bénéfice : « CA 27 463 € » (sauf colonne CA affichée) ; les appels sans reverse (comptés à 0) sont dans l'infobulle du Bénéfice, avec le calcul (« CA … − reverse … ; 42 appels sans reverse enregistré, comptés à 0 (…) »), et dans celle du Reverse. Pas de signe « * » (convention inventée) |
| O2 | mineure | **Corrigée** | Téléphone : la sous-ligne passe à la ligne, « non décrochés · » / « 28,8 % » (espaces insécables : la coupure ne tombe qu'après « · ») ; Total à 70 px de haut, son squelette aussi. Mesuré (`f2/m1.mjs`, 390, 12/10) : avant, case Résultat 231-376 et texte jusqu'à 371 sous le fondu (carte à 376) ; après, case 231-331, texte 236-321, entier avant le fondu |
| O3 | mineure | **Rejetée ici, C12 relancée** | La recherche du haut est dans `AppLayout.vue`, hors de mon périmètre ; C12 relancée (texte « Numéro ou n° d'appel », même détection) |
| O4 | mineure | **Corrigée** | Sous-titre de l'export : période en minuscules (« 4 823 appels · lundi 12 octobre ») ; `cap()` supprimé |

### Mesures du tour (r3, relues en pleine résolution)

`npm run ui:check` sur les 13 adresses (états compris, clair, sombre, 390) : **0 ✗**, deux fois (après les corrections, puis après les retouches de Pause et du Total au téléphone). Thème touché : `/`, `/quality`, `/brands/requests`, `/service` (API de test) 0 ✗ ; `/live` 1 ✗ qui change d'un passage à l'autre (« 8 combinaisons de retraits », puis « 10 à la marque » coupé), données en direct et Live.vue modifié par un autre chantier : sans rapport avec ce tour. `ui:shots --dialogs` adresse par adresse (machine chargée à 47 : un premier passage global a perdu le serveur) ; vues ratées refaites (12/10, `/calls`, recherche « masqué »), puis vues touchées refaites avec `--only` ; tuiles `r3/tiles`.

| Point | Tuile ou découpe r3 | Mesure |
|---|---|---|
| D1, D3 | `…10-19-1440-sombre-state-colonnes` (découpe `f2/crops/cols-dark.png`) | cases à fond sombre et bord `--line-3`, titres de groupe avec filet entre groupes |
| D1, D3, O4 | `…10-19-1440-clair-dlg-export` | cases du kit cochées, titres `.ui-pop-sec`, sous-titre « 3 501 appels · lundi 19 octobre » |
| D2 | `…10-12-1440-clair-state-recherche-numero__r0c2` | Total « 0,02 € » noir en gras, « CA 0,02 € » dessous ; rangée « 0,02 € » |
| O1 | `…10-12-1440-clair-state-lecteur__r0c2` | Total « 13 635 € / CA 27 463 € » ; 19/10 « 10 545 € / CA 17 916 € » |
| D7, D8 | `…10-12-1440-clair-state-erreur__r0c2` | Exporter grisé ; Réessayer à 6 px du cadre en haut, à droite, en bas |
| D9 | `…10-12-1440-clair-state-lecteur__r0c2` | ⏸ de la rangée Vinted en barres pleines |
| N1, N3, N2, N6, D4 | `…10-19-1440-clair-dlg-fiche` (découpes `fiche-a/b/c`) | « Durée totale 0:00 » gris ; « Bénéfice 0,00 € » gris en graisse normale ; Appels de ce numéro « 0:00 » gris, sans ▶ devant « — » ; « Tous ses appels › » à droite |
| N4 | `…10-12-1440-clair-state-chargement__r0c1` | rangée Total : Marque et Agent vides, barres sous Attente, Avec l'agent, Transfert, Bénéfice |
| N5 | `…10-12-1440-clair-state-filtres-vide__r0c0` | « × Effacer les filtres » dans la rangée et dans « Aucun appel avec ces filtres. Effacer les filtres » |
| N7 | `…10-19-390-clair-dlg-fiche__r0c0` | identifiant entier sur deux lignes, copier collé à sa fin |
| N8 | découpe `f2/crops/search.png` (19/10, 1440) | recherche sans halo, « / » visible |
| O2 | `…10-12-390-clair-full__r0c0` | « non décrochés · » / « 28,8 % » entier, avant le fondu |

## Finition, tour 3

Relecteurs (agents neufs, captures `fin/appels/r3`) : designer (D1-D11), designer neuf (N1-N4), utilisateur (O1-O8). Captures après correction : `fin/appels/r4` (tuiles `r4/tiles`) ; mesures et découpes : `fin/appels/f3/` (`bar.js`, `crops/`).

| # | Classe | Décision | Raison et mesure |
|---|---|---|---|
| D1 | importante | **Corrigée** | Opérateur juste après Appelant (colonnes 2 et 3), comme Company et Provider après Numéro appelé ; Plateforme reste après Agent. Tuile r4 `…10-12-1440-clair-state-colonnes-ajoutees__r0c0` : Appelant, Opérateur, Numéro appelé, Company, Provider |
| D2 | mineure | **Corrigée** | Un seul ordre : Opérateur, (Source,) Company, Provider. « Plus de filtres » passe de « Provider, Company, Opérateur » à « Opérateur, Company, Provider » ; menu Colonnes, export et fiche l'avaient déjà |
| D3, N3, O3 | mineure / mineure / importante | **Corrigées** | « Actualisé à 08:39 » (verbe du kit `.ui-fresh`), heure fixe gardée : rien ne se recharge seul (O4). Si le rechargement de la liste échoue : `.ui-fresh.err` « Non actualisé depuis 08:39 », comme Service et Alertes agents. Rejeté : « il y a N s » (O3) ; un compteur relatif ferait croire à un suivi en direct sur une page rechargée à la main |
| D4 | mineure | **Corrigée** | Erreur du total en graisse 400 (comme la Notice de la liste) et centrée dans la hauteur de la rangée (35 px de contenu, flex centré) ; rangée toujours à 54 px (mesuré : en-tête 40, Total 54, rangée 54) |
| D5 | mineure | **Corrigée** | Échec de la recherche : `Notice tone="error"` « Impossible de chercher. » + « Réessayer » (relance la recherche), réponse du serveur dans `title` ; plus d'exception dans le texte. Nouvel état `recherche-erreur` (12/10, 19/10, 1440, 1280, 390, clair et sombre) |
| D6, O5 | mineures | **Corrigées** | « Plus de filtres » et « Effacer les filtres » dans un même groupe sans retour à la ligne, retraits `0 4px` retirés (écart de 12 px entre eux). Mesuré (`f3/bar.js`) : un filtre Durée à 1440, « Effacer » finit à 1 400 (carte 1 408) et le tableau reste à y = 180 (218 avant) ; quand la place manque (Résultat = Transférés à la marque à 1440, Durée à 1280), les deux liens passent ensemble à la ligne : jamais « Effacer » seul. Rejeté : « Effacer » en icône seule (libellé caché) ou pastille raccourcie (valeur choisie coupée, N6 du tour 1) |
| D7, N1 | mineure / importante | **Corrigées** | Sous 600 px, l'export est sur une colonne : chaque libellé tient sur une ligne, pas de 32 px partout. Tuile r4 `…10-12-390-clair-dlg-export__r0c0` |
| D8 | mineure | **Rejetée ici, C27** | Les 4 px viennent du blanc de l'icône lucide (chevron dessiné de x = 9 à 15 sur 24) : tous les liens « … › » de toutes les pages ont le même écart. Le corriger dans la seule fiche créerait une différence avec le Dashboard et les autres pages ; question de thème posée au coordinateur (C27) |
| D9 | mineure | **Corrigée** | « Appels de ce numéro » : les secondes quand deux appels de la liste tombent dans la même minute (« lun. 9 nov. 12:04:01 »). Les deux appels de test 1867575 et 1868359 restent identiques : ils ont commencé à la même seconde (vu en base) |
| D10 | mineure | **Corrigée** | Squelette du Total : « Total » écrit, la barre seulement à la place de « 4 823 appels ». Hauteur gardée (54 px ; 70 px au téléphone, comme le Total chargé : la barre de la case Résultat est passée de 16 à 20 px de marge, l'ancien squelette faisait 66 px pour un Total de 70) |
| D11 | mineure | **Rejetée ici, C12 relancée** | La recherche du haut est dans `AppLayout.vue`, hors de mon périmètre (règle de la tâche) ; C12 relancée, à faire avant présentation |
| N2 | importante | **Corrigée** | La grille de la fiche a une 3e piste (le reste) : les deux colonnes de faits gardent 480 px, « Appels de ce numéro » (`.wide`, `1 / -1`) va jusqu'au bord intérieur de la carte. /calls/1783520 à 1440 : sous-tableau et « Tous ses appels › » au bord intérieur (x = 1 388), 20 px avant « Copier le lien » (marge de la carte) |
| N4 | mineure | **Corrigée** | La ligne sous la barre (tranche horaire, recherche) est posée comme une 2e rangée de la barre (au-dessus de 900 px) : 30 px, 8 px sous la 1re. Mesuré : tranche horaire, ligne 172-202 et tableau à y = 218 ; « Effacer » passé à la ligne, 172-202 et 218 ; textes centrés à y = 187 dans les deux cas |
| O1 | importante | **Corrigée, Q-V15** | Décroché (`kept`, `brand`, `backup`) ou durée avec l'agent, sans `agent_name` : « Nom non reçu » en gris, infobulle « Nom de l'agent non enregistré par la plateforme (l'appel a été décroché) », dans la liste, la fiche et « Appels de ce numéro ». Base : 533 appels (20 avec durée avec l'agent), 16 le 19/10. Cause demandée (Q-V15, plan.md) |
| O2 | importante | **Corrigée** | Argument retenu : la case est libre et la donnée n'est pas le filtre redit. Filtre « Tous les décrochés » : « 2 410 / transférés · 88,0 % » (12/10, Madagascar, 1:00 et plus) ; filtre « Transférés » : « N / à la marque · % des transférés » ; détail marque / Backup en infobulle. Les filtres qui ne gardent qu'un résultat masquent toujours la colonne |
| O4 | mineure | **Corrigée** | Recherche d'un appelant : colonnes Appelant (et Opérateur) masquées ; son opérateur et « liste noire » passent une fois dans la ligne du dessus (« appelant 06 00 00 00 01 · SFR · toutes les dates »). Colonne Heure à la largeur de la date pour garder « Total / N appels ». Numéro appelé non touché (la colonne sert de reste de largeur sans Marque) |
| O6 | mineure | **Corrigée** | « Aucun appel aujourd'hui. Jour précédent » : `button.ui-more` sans chevron dans la phrase, à la taille de la phrase (règle du kit « Lien dans une phrase ») |
| O7 | mineure | **Rejetée, Q-V16** | La page montre ce que la base dit (agent dedi011 enregistré sur ces deux appels de test) ; masquer un nom écrit en base cacherait une donnée. Demandé : marquer ou écarter ces appels de test (Q-V16) |
| O8 | mineure | **Corrigée, Q-V11** | Infobulle sur le détail quand il contient « reste » (attente et temps avec l'agent) : la part que la plateforme ne détaille pas ; le mot sera remplacé à la réponse de Q-V11 |

### Mesures du tour (r4, relues en pleine résolution)

`npm run ui:check` sur les 13 adresses (états compris, clair, sombre, 390) : **0 ✗** (deux passages ; le premier a donné une rangée de squelette à 58 px, marge de la barre sous « Total » qui sortait de sa ligne, corrigée par `display: flow-root`). Ni kit ni theme.css touchés. `ui:shots --dialogs` adresse par adresse (machine chargée, 23 à 31) ; l'état `recherche-erreur` refait par `scratchpad/pw.mjs` (le premier rendu effaçait l'erreur en posant le texte) ; tuiles `r4/tiles`.

| Point | Capture ou découpe | Mesure |
|---|---|---|
| D1 | `f3/crops/colsadd.png` | Opérateur en 3e colonne |
| O2 | `f3/crops/filtres.png` | « 2 410 / transférés · 88,0 % » |
| D10 | `f3/crops/chargement.png` | « Total » écrit, barre dessous |
| D4 | `f3/crops/erreur-total.png` | message en graisse normale, centré |
| D5 | `f3/crops/rech-err-pw.png`, tuile `…10-12-390-sombre-state-recherche-erreur__r0c0` | Notice rouge, Réessayer |
| O4 | `f3/crops/rech-num.png` | Date, Numéro appelé… ; « appelant 06 00 00 00 01 · SFR · toutes les dates » |
| D6, N4 | `f3/crops/fvide.png`, `f3/crops/tranche.png` | « Effacer » sur la 1re ligne ; tranche horaire à la place d'une 2e rangée |
| O1 | `f3/crops/full19.png` | « Nom non reçu » gris (Booking.com 2:59, Blablacar 1:32) |
| D9 | `f3/crops/fiche19.png` | « lun. 9 nov. 12:04:01 » ×2 |
| N2 | `f3/crops/p1783520.png` | sous-tableau jusqu'au bord intérieur de la carte |
| D3, O6 | `f3/crops/today.png` | « Actualisé à 09:48 » ; « Aucun appel aujourd'hui. Jour précédent » |
| D7 | `r4/…10-12-390-clair-dlg-export.png` | une colonne, une ligne par libellé |

## Demandes au coordinateur

- **C1** `FilterPills` : type « plage de nombres » (Durée) ; en attendant, `kit/RangePill.vue` (nouveau) à côté des pastilles. Limite : « Effacer les filtres » de FilterPills n'efface pas la Durée (elle a sa croix).
- **C2** `config/ui.php` : ajouter `Calls` et `CallDetails` (thème sombre). **Fait.**
- **C3** `AppLayout.vue` : entrée « Appels » (`/calls`) en tête du groupe Appels. **Fait.**
- **C5** `theme.css` : partager `.find` et `dl.facts` (copies locales dans Calls.vue et CallSheet.vue). La recherche de Calls a le cadre sur le champ (hauteur 30 px, contrôle P8).
- **C6** Fiche partagée : `components/calls/CallSheet.vue` et `kit/AudioBar.vue` (+ `composables/useAudioPlayer.js`) sont livrés ; À vérifier, Qualité (`DegradedCallsDialog`), Alertes agents et Blacklist peuvent les utiliser.
- **C8** Vocabulaire : « Backup » (ici) ou « service interne » (Live).
- **C9** Blacklist : la fiche envoie vers `/blacklists?inscrire=+33…` et `/blacklists?q=+33…` (adresses du plan Blacklist) : à garder.
- **C12 (nouveau)** `AppLayout.vue`, recherche du haut : n'envoyer `call_id` que pour 1 à 8 chiffres sans 0 initial ; sinon `/calls?q=<saisie>` (la page lit déjà `call_id` à 9 chiffres comme un numéro et `caller` comme une recherche toutes dates). Mettre à jour le texte d'aide (« ID ou numéro de l'appelant » → « Numéro ou n° d'appel »).
- **C13 (nouveau)** Live : aligner « transféré à la marque » sur `brand_phonenumber` rempli (V1, décision du coordinateur), comme ici.
- **C15 (nouveau)** `DetailDialog` : au téléphone (≤ 900 px), mettre les actions (slot `actions`) sur une rangée sous le titre ; la page Appels le fait pour sa fiche par `:deep(.dlg-h)` (classe `sheet-dlg`), à retirer ensuite.
- **C16 (nouveau)** `FilterPills` : une option pour ne pas afficher « Effacer les filtres » (ou le placer en dernier dans la rangée de la page) ; Appels le masque par `:deep(.filters > .reset)` et pose le sien, qui efface aussi la Durée (C1).
- **C14 (nouveau)** Les fichiers générés par Wayfinder (`resources/js/actions/.../CallController.ts`, `routes/calls`) citent encore `stats` et `clearFilterCache`, supprimés : régénérer.
- **C17 (nouveau)** `scripts/ui-tables.js` : étendre le contrôle T8 (« — » d'une seule couleur, zéros gris) aux `dl.facts` des fenêtres (`dd` dont le texte est « — ») ; aujourd'hui seuls les `tbody td` sont lus.
- **C18 (nouveau)** `theme.css` : `.ui-seg button:disabled, .ui-seg button:disabled:hover { color: var(--tx-4); cursor: default; }` (Appels le pose dans sa page en attendant).
- **C19 (nouveau)** `theme.css` : `.ui-head .ui-btn { height: 34px; }` (même hauteur que `.ui-head .ui-seg` et les pas à pas, P8) ; Appels le pose pour `.ui-head-aside .ui-btn`.
- **C20 (nouveau)** `kit/AudioBar.vue` : au téléphone (≤ 900 px), Transfert et 1× en icônes ou sur la rangée de la barre de lecture, pour que le numéro de l'appelant et la date tiennent (« 07 87 81 74… » coupé, D17).
- **C21 (nouveau)** `theme.css` : les retraits serrés de `.ui-table.dense` (5 px) ne s'appliquent qu'à partir de 1 320 px de large ; entre 1 321 et 1 439 px la carte d'Appels a 1 057 à 1 175 px pour des retraits de 9 px. Proposer un palier à 1 440 px pour `.dense`, ou laisser tel quel (le tableau défile alors de 32 px sur plusieurs jours).
- **C12 (rappel)** recherche du haut : texte « Numéro ou n° d'appel », coupé « … » (`text-overflow: ellipsis`), « Rechercher » au téléphone (D19, N14).
- **C22 (nouveau)** `scripts/ui-tiles.mjs` : avant de découper une image, supprimer ses tuiles existantes (`<nom>__r*c*.png`) : un passage raté laisse sinon des tuiles périmées à côté des nouvelles (N6, O11 du tour 3 : 48 tuiles 390 d'un passage en erreur lues comme l'état de la page).
- **C21 (rappel)** mesuré au tour 4 : à 1 366 px, sur plusieurs jours, le tableau dépasse encore de 22 px (retraits de 9 px au-dessus de 1 320 px) ; à 1 280 et 1 440, plus rien ne dépasse.
- **C23 (nouveau)** `scripts/ui-tables.js` : contrôle « bas de l'en-tête ≤ haut de la 1re rangée du corps » (et de `tr.r-total`) dans chaque tableau ; il aurait trouvé D1/O1/A1 (en-tête collant dans un cadre qui défile). À vérifier sur l'ancien défaut : remettre `overflow-x: auto` sur `.ui-card` d'Appels avec colonnes ajoutées.
- **C24 (nouveau)** `scripts/ui-shots.mjs` : pour les états, capturer aussi la fenêtre visible (`fullPage: false`) en plus de la page entière ; une barre fixe (lecteur, bandeau d'annulation) se retrouve sinon au bas des 2 400 px de la fenêtre agrandie, au milieu de la page (D6, N4 de la finition 1).
- **C25 (nouveau)** `kit/FilterPills.vue` : `.pv` (160 px, coupé par CSS) laisse une espace avant « … » quand la coupure tombe après un mot ; couper la valeur avant le rendu (sans espace, comme `fit` d'Appels) ou retirer la largeur maximale pour les listes fermées. Appels l'évite par un libellé court (« Tous les décrochés »).
- **Fait dans le kit (finition 1, défauts communs)** : `kit/ListPager.vue` (pied de ListTable sorti, ListTable l'utilise) ; `kit/RangePill.vue` option `time` (m:ss ; « 5:00 » donnait 500 s) ; theme.css `.ui-btn.icon.sm` (26 px) et `.ui-find:focus-within .ui-kbd { visibility: hidden }`. Les copies locales de `.ui-btn.icon.sm` / `.ui-btn.sm` 26 px (BrandRequests, CallReview, ParcView) peuvent être retirées par leurs pages. `npm run ui:check` : Dashboard, Live, Qualité, Service (API de test), Marques demandées, Numéros, À vérifier, Liste noire : 0 ✗ (des ✗ « Execution context was destroyed » / « __uiSetState is not a function » pendant les premiers passages : rechargements de Vite par les autres chantiers ; repassés ✓).
- **C12 (relance, finition 2, O3)** : deux recherches d'appel visibles ensemble, trois libellés ; à faire avant présentation.
- **C17 (relance, finition 2, N1)** : contrôle T8 étendu aux `dl.ui-facts` (« Durée totale 0:00 » noir dans la fiche n'a pas été vu par ui:check).
- **C26 (nouveau)** : cases natives `<input type="checkbox">` dans `.ui-opt` (carré gris plein en sombre) restant à passer en `class="ui-check"` : Dashboard.vue:395, numeros/ParcView.vue:337, numeros/RoutingView.vue:192, sources/StatsLinkDialog.vue:63, Centres.vue:792 et :804, centres/ColumnsMenu.vue:24. Ou, si le coordinateur préfère, `.ui-opt input[type=checkbox]` stylé comme `.ui-check` dans le thème.
- **Live (signalé, finition 2)** : `npm run ui:check -- /live` donne un ✗ « 8 combinaisons de retraits de cellules » ; il ne vient pas des changements du thème de ce tour (lien désactivé, faits en gras nuls, bouton de Notice, Pause pleine : aucun ne touche les retraits de cellules) ; Live.vue a été modifié à 10:12 par un autre chantier.
- **C12 (relance, finition 3, D11)** : toujours deux recherches d'appel visibles ensemble (barre du haut « Rechercher un appel : ID ou numéro de l'appelant », ⌘K ; page « Numéro ou n° d'appel », /) ; à faire avant présentation.
- **C27 (nouveau)** `theme.css` : les liens `.ui-more` terminés par un chevron lucide finissent 4 px avant le bord du bloc (blanc de l'icône, x = 9 à 15 sur 24 à 13 px). Proposer `.ui-more > svg.lucide-chevron-right-icon:last-child { margin-right: -4px }` pour toutes les pages, ou garder tel quel ; Appels ne le corrige pas seule.
- **C28 (nouveau)** `kit-unification.md`, `.ui-fresh` : écrire la forme à heure fixe « Actualisé à 08:39 » pour une page rechargée à la main (Appels), à côté de « Actualisé il y a 12 s » des pages qui se rechargent seules.
