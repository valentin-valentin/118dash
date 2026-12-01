# Harmonisation : Dashboard, Live et Qualité : revues

Adresses : `/` (redirige vers `/dashboard` sans les paramètres), `/dashboard?month=2026-11` (mois complet en base de dev), `/live`, `/quality`, `/quality?month=2026-10` (seul mois avec des mesures en dev).
Plans d'origine : mémoire du projet et `docs/refonte/conventions.md` (§ 8 : incohérences entre les trois pages, à corriger dans cette passe).

## Finition (01/12, tour 1)

### États déclarés (`window.__uiStates` / `__uiSetState`, développement seulement, aucune écriture en base)

| Page | États | Fenêtres (`data-shot`) |
|---|---|---|
| Dashboard | chargement, rechargement, erreur, erreur-rechargement, filtres (plateforme), filtres-vide, colonnes (menu ouvert), colonnes-ajoutees, valeur-comparee, marques-par-benefice, fenetre-chargement, fenetre-erreur | `jour` (premier jour du tableau), `source` (première source) |
| Qualité | mois avec mesures : chargement, erreur, rechargement, erreur-rechargement, filtres (un agent), filtres-vide, fenetre-agent, fenetre-pires-scores, fenetre-chargement, fenetre-erreur, fenetre-erreur-suite, fenetre-vide ; mois sans mesure : chargement, erreur | `degrades` (lien), `appel` (premier appel dégradé), `agent` (premier agent) |
| Live | chargement, erreur, donnees-figees, non-configure, erreur-telephonie, erreur-agents, erreur-appels, erreur-pauses, agents-en-appel, agents-libres, agents-en-pause, agents-non-joignables, agents-hors-ligne, agents-recherche-vide, agents-tri-marge, appels-attente, appels-accueil, appels-agent, appels-transfert, mode-des-agents, mode-enregistre, mode-erreur (message posé, aucun changement de mode envoyé), reseau-des-agents, reseau-30-jours, pannes, fenetre-agent-fictif, fenetre-chargement, fenetre-erreur | `agent` (première rangée, seulement s'il y a des agents) |

Live : pendant un état, la relecture toutes les 5 s est suspendue (`frozen`), sinon l'état serait effacé. `fenetre-agent-fictif` : agent et appels fictifs locaux, pour relire la journée d'un agent la nuit (personne n'a encore travaillé à 4 h).

### `ui:check`

| Adresse | ✗ avant (sans états ni fenêtres) | ✗ à la première vérification avec états | ✗ après |
|---|---|---|---|
| `/` | 0 | 0 | 0 |
| `/dashboard?month=2026-11` | 0 | 0 | 0 |
| `/live` | 0 | 7 | 0 |
| `/quality` | 0 | 0 | 0 |
| `/quality?month=2026-10` | 0 | 0 | 0 |

Les 7 ✗ de Live n'étaient pas vus avant faute d'états déclarés :
- Mode des agents (×3 états) : sélecteur de 30 px et textes pas sur la même ligne de base (5,5 px) → rangées centrées verticalement (`.mid`).
- Réseau des agents, 30 jours : « — » de deux couleurs (« En direct » sans mesure en `--tx-3`) → `.zero` comme partout.
- Pannes et redémarrages : rangées de 37 et 56 px (raisons sur deux lignes) → raison sur une ligne, entière en infobulle, comme les raisons du régulateur (même règle, T17).
- Fenêtre d'un agent (×2) : aucun agent la nuit → agent fictif local si aucun n'est là.

### Remarques ouvertes traitées (conventions.md § 8)

| # | Remarque | Décision |
|---|---|---|
| 4 | « Total en cours » en bas du bloc Appels de Live | Corrigée : en tête, comme toute ligne de total (Dashboard, Agents juste à côté). |
| 8 | États vides et chargement manquants | Corrigée : Dashboard (Marques, Sources, Companies : squelettes et texte vide ; tableau des marques retiré quand la mosaïque dit « Aucun appel »), Qualité (Derniers dégradés, Agents les plus touchés : texte vide ; lien « Les 0 appels dégradés » retiré). |
| — | Pas d'état d'erreur sur Dashboard et Qualité (squelette infini si le serveur répond 500) | Corrigée : `Notice` « Impossible de charger les chiffres » + « Réessayer » ; au rechargement, les derniers chiffres restent avec « Impossible de mettre à jour… ». Fenêtre d'un jour / d'une source : erreur avec « Réessayer », et texte vide au lieu d'un tableau sans ligne. |
| — | Fenêtre des appels dégradés : un échec de « Afficher plus » effaçait la liste et laissait « Afficher plus » | Corrigée : la liste reste, « Impossible de charger la suite. Réessayer » à la place du bouton ; un échec au changement de filtre vide la liste (elle ne correspond plus). |
| 11 | Bascules d'état de Live sur une ligne à part (`.tabs-row`, classe sans style) | Corrigée selon kit-unification (« gardent `.ui-seg` dans `.ui-sec-tools` ») : Agents et Appels en cours. Sous-titre des Agents réduit à « clic : sa journée et ses appels » (« état en direct et journée d'aujourd'hui » redit les colonnes, et faisait passer le sous-titre sur trois lignes à 1 280 px). Sous-titre d'Appels en cours : le nombre retiré (déjà dans « Tous N »). |
| 14 | Une même durée en deux formats dans Live | Corrigée : Durée et Attente réelle d'Appels en cours en `1:12`, comme « Attente la plus longue » et l'état d'un agent. Les pauses restent en « 12 min » (une durée de pause, pas un chronomètre). |
| 17 | Pourcentages à 0 décimale dans Live | Corrigée : 1 décimale, comme Dashboard et Qualité (« Non décrochés » sous la valeur). |
| 18 | Dates « 12/11/2026 14:05 » dans Live | Corrigée : « 12 nov. 14:05 », comme Qualité (régulateur, pannes, changement raté). |
| 21 | Note du Dashboard : « ±10 % » alors que les parts passent en couleur à ±2 pt | Corrigée : « Écart en couleur à partir de ±10 % (±2 pt pour une part). » |
| — | Bloc « En ce moment » à 1 440 px : colonne Total coupée (« Tota ») dans Appels, puis dans Agents et Numéros | Corrigée : trois tableaux côte à côte seulement au-delà de 1 560 px ; en dessous, deux colonnes (Appels, Agents ; Numéros dessous). Non détecté par `ui:check` (débordement dans une carte qui coupe). |
| — | Titre du bloc Agents à 1 280 px : la recherche dépassait la carte de 8 px ; au téléphone, la recherche sortait de l'écran (outils aussi larges que la bascule) | Corrigée : outils qui passent à la ligne sous le titre quand la place manque (`sec-wrap`) ; au téléphone, outils sur toute la largeur et bascule qui défile. Même règle pour Appels en cours. |
| — | Aujourd'hui : colonnes des deux tableaux empilés décalées selon les chiffres (1 px à 1 440, 8 px à 1 280 ; T10) | Corrigée : les deux tableaux passent par `kit/ModelTable` (le composant du kit pour les tableaux de chiffres de même forme) : 1re colonne de 180 px, colonnes de chiffres de même largeur ; « Non décrochés » (126 px) et « CA / appel » (108 px, sinon coupé après « / ») ont leur largeur ; « Durée agent / moy. » coupé à l'endroit voulu. Essais écartés : `table-layout: fixed` avec largeurs à la main (en-têtes coupés ou décalés selon la largeur d'écran), largeurs en % (décalage de 11 px). |
| — | Données de dev pour la relecture | Sources : aucune ligne de `number_display_stats` en base de dev : la fenêtre d'une source n'a pas pu être vue (son déclencheur n'est posé que s'il y a des sources). Live : aucun agent avant l'ouverture (4 h) : fenêtre relue avec l'agent fictif. |
| 19 | Score à 1 décimale dans les listes d'appels | Gardée : la note d'un appel est stockée à 1 décimale (kit-unification). |
| 10, 1, 2, 3, 5, 6, 7, 9, 12 | Tri, structure des cellules, libellés de total, infobulles, `title` | Non traitées dans ce tour : sans défaut visible ni ✗, changements de forme à décider avec les trois pages ensemble. |
| 20 | Rouge de la qualité d'un agent sous 3,6 dans Live, sous 3,1 ailleurs | Ouverte : changer le seuil change le sens (« Dégradé » = < 3,1) ; à trancher par le propriétaire. |

### Relecture en pleine résolution

Captures : `scratchpad/fin/harmonisation/r1` (1 440, 1 280, 390 ; clair et sombre ; états et fenêtres), tuiles `ui:tiles`. Relu ce qui a changé : voir la fin de ce fichier.

Relu en pleine résolution (découpes `sips` et tuiles) : Dashboard (erreur, erreur au rechargement, fenêtre d'un jour en erreur en sombre, vide), Qualité (fenêtre en erreur, en erreur sur la suite), Live 1 440 / 1 280 / 390 (En ce moment, en-têtes Agents et Appels en cours, Aujourd'hui, fenêtre de l'agent fictif). Mesures : Total visible dans les trois tableaux d'En ce moment (deux colonnes à 1 440) ; recherche des Agents à l'intérieur de la carte à 1 280 et de l'écran à 390 ; en-têtes d'Aujourd'hui sur une ligne.

Contrôles instables pendant la nuit : plusieurs « Execution context was destroyed » / « navigation interrupted » dans `ui:check` et `ui:shots`, à chaque fois sur un état différent ; cause vérifiée : rechargements complets de Vite quand un autre chantier régénère les routes Wayfinder (`resources/js/routes/*`). Chaque adresse a été relancée jusqu'à un passage complet sans ✗.

### Points ouverts

- Seuil du rouge de la qualité d'un agent dans Live (3,6) contre « Dégradé » (< 3,1) ailleurs : à trancher.
- Question de fonctionnement pour voxnode118 (par le coordinateur) : la ligne Journée de Live (`/data/live`, `day`) donne à 4 h une marge de 0 € et un taux de marge de 100,0 % pour un CA de 0 € (et « CA / appel » 0,03 €) : comment `marginRatePct` et `revenuePerCall` sont-ils calculés quand le CA est nul ou arrondi ?
- `ui:check` ne voit pas un tableau coupé par sa carte (Total d'En ce moment) : contrôle à ajouter aux scripts (hors de ce chantier).
- Conventions § 8 non traitées (1, 2, 3, 5, 6, 7, 9, 10, 12) : à décider pour les trois pages ensemble.

## Finition, tour 1 (revue de la page réelle, 01/12)

Relecteurs neufs : designer (D1–D23), designer neuf (N1–N29), utilisateur (O1–O27), analyste (A1–A22). Les remarques qui disent la même chose sont traitées ensemble (renvois entre parenthèses).

### Corrigé

| Remarques | Décision et correction |
|---|---|
| D1, D2, N1, O1, A10 (bloquantes) | Un seul formateur `lib/format.js` `dayTime` : heure de Paris, « 19 oct. 21:14 » sans virgule ; utilisé par Qualité (page et fenêtre) et Live (régulateur, pannes, changement raté ; `formatTime` → `hourMinute` de Paris). Laquelle était juste : la fenêtre (Europe/Paris) ; la page lisait l'heure du navigateur (+04 sur la machine des captures). Reste un décalage propre à la base de dev (A11, demande au coordinateur). |
| D3 | « Notre serveur » partout (En ce moment, colonne Plateforme des agents, « Nous » supprimé) ; ordre Total, Notre serveur, Voxnode (Qualité, bascule de la fenêtre, filtre Plateforme du Dashboard). « chez nous » reste dans les phrases. |
| D4, N5, O27, A20 | theme.css : `.r-week td.zero .v` ajouté à la règle des zéros en graisse normale (défaut du kit prouvé : seules `.r-total` et `td.strong` y étaient). |
| D5, N17, O10, A15 | « 93,0 % des appels avec agent » (1 décimale ; base exacte : agent en ligne 5 s et plus, pas les décrochés), définition dans l'infobulle de « Mesurés ». |
| D6, N19 | Règle inscrite dans conventions.md : « Total » pour une somme (Qualité « Ensemble » → « Total », Live « Total en cours » et « En ligne » → « Total », définition en infobulle) ; nom de la période quand les rangées sont des périodes (« Octobre 2026 », « Journée »). |
| D7, N7, D8, O8 | Faits du régulateur : zéros, « 0 / 0 », « aucun », « non mesurée » en `.nil` ; attente la plus longue au format « 1:12 », « — » si personne n'attend (comme En ce moment). Aujourd'hui : Attente moy. et Durée agent moy. « — » sans appel décroché, ligne Journée comprise. |
| D9, N12 | Pauses devient un bloc à part, titre `ui-sec` comme les autres, espacement de bloc ; verdict en pastille seulement s'il conseille (calme, juste, chargé), sinon en sous-titre (plus de double « Service fermé ») ; erreur → `Notice` avec « Réessayer ». |
| D10, N13, O23, A21 | `plural` (« 1 appel », « 0 marque », « 34 agents ») ; `agree` accorde les « (s) » des phrases reçues du régulateur (« 0 numéro », « 14 numéros »). Les raisons étaient déjà coupées par une ligne entière en infobulle. |
| D11, N9, O5 | Part des nouveaux numéros : seulement dans le bandeau (rangée retirée du tableau Numéros) ; âge du régulateur : seulement dans le bandeau (retiré de la bascule). |
| D12, N8 | Valeurs d'En ce moment en graisse normale ; colonne Total en `--tx` (plus de gris moyen) ; la case Total vide disparaît avec la rangée. |
| D13, N2, O16 | Fenêtre des dégradés : un seul chargement à l'ouverture (le filtre agent ne relance plus 300 ms après), liste d'une ouverture précédente retirée, liste atténuée pendant un rechargement, sous-titre « Chargement des appels… » puis « 400 appels de dedi014 … », squelette dans le volet droit pendant le chargement. |
| D14 | Squelettes de Jour par jour et Par company : une barre par case, à la largeur d'une valeur type d'un mois chargé. |
| D15, N22, O8, A19 | Durée nulle « 0 h 00 » / « 0:00 » (grise, avec son écart) ; « — » seulement pour une moyenne sur 0 appel, sans écart ; plus d'écart pour 0 contre 0 (T16, vu sur octobre). |
| D16, O19 | Numéros groupés par deux (`phone`) dans la fenêtre d'un agent et Appels en cours, plus de monospace (son « — » ressemblait à « – »). |
| D17 | Tableaux écrits à la main du Dashboard et de Qualité dans `ScrollBox` (fondu à droite tant qu'il reste à défiler). |
| D18, N16, O2, O20, O21, A6 | Marques : légende masquée sans mosaïque ; « Aucun des 2 appels n'a de marque. » ; « avec ces filtres » seulement si un filtre est posé (Jour par jour, Par company, fenêtre d'un jour, d'une source) ; sous-titre = `total_count` (917 en octobre, au lieu des 404 de 5 appels et plus) ; part « des appels » sur tous les appels du mois (`calls_total`). |
| D20, N4 | Erreur : « Impossible de charger les chiffres. » / « Impossible de mettre à jour les chiffres. Ceux affichés datent de HH:MM. » avec « Réessayer » sur les trois pages ; code en infobulle ; Live masque « Actualisé il y a » pendant l'erreur. |
| D21, N18, O11, A16 | Le lien et le sous-titre utilisaient bien fr-FR, mais l'espace fine (U+202F) n'a presque pas de chasse hors des chiffres tabulaires : « 1264 » à l'œil. Espace insécable ordinaire dans les phrases (`plural`, lien). |
| D22 | Faits du régulateur : libellés 190 px, « File chez Voxnode : 0 appel · 0 en attente d'agent » (sens complet en infobulle). |
| D23, O24 | Rampe des pauses neutre (`--line-3`, `--tx-4`, `--tx-2`) : plus chargé = plus contrasté, en clair comme en sombre ; le vert n'y sert plus. |
| N3 | Voir mesures en fin de tour (tableaux d'En ce moment à 390 px). |
| N6 | « — » de Marque en `.zero` ; Mesurés des agents en `--tx`. |
| N10, O6 | Mêmes mots et même ordre : « Accueil » (infobulle « Accueil et attente forcée ») dans En ce moment et la bascule, ordre du parcours (Accueil, En attente d'un agent, Avec un agent, En transfert). |
| N11 | Bascules de Plateformes dans `.ui-sec-tools` ; `.n` : un nombre seul (agents forcés ; agents réseau à surveiller, en rouge), ce qu'il compte en infobulle. |
| N14 (accord), O7 (accord) | « hier à la même heure : 1 appel ». Base J-7 : voir demandes. |
| N15, O3, A12 | Rangée « Sans centre » = Journée − somme des centres (appels, décrochés, non décrochés, transferts, CA, marge), seulement si elle compte des appels. |
| O4, A18 | Montant d'une ligne de synthèse de Live sous 1 € écrit au centime (« 0,09 € » au lieu de « 0 € » à côté de « 0,03 € / appel ») ; taux de marge masqué si le CA est nul. |
| N20, O13 | Qualité comparée au mois précédent au même rang de jour : écart du score sous Score moyen (« −0,04 »), écart en points après la part de Dégradé (« 3,3 % · +0,4 pt ») ; sous-titre « vs septembre, à jour égal » seulement si le mois précédent a des mesures. Sans couleur : la règle de couleur selon le sens attend le propriétaire (conventions, décisions ajoutées). |
| N21 | theme.css : `td.empty` prend `--edge-x` (14 px au téléphone) au lieu de 20 px fixes : texte vide aligné sur les en-têtes (défaut du kit, tous tableaux). |
| N23, O26 | Bornes exactes dans l'infobulle de chaque niveau (« Score de 4,0 à moins de 4,3 »). |
| N24, O14 | Fenêtre : « Paquets : 8 850 reçus, 71 perdus » (la part est dans la fiche) ; un seul mot pour la latence, celui de la fiche : « Aller-retour » (colonne de la page, cause probable). |
| N25 | Chevron de tri sur la colonne Agent. |
| N26 | Agents les plus touchés en pleine largeur. |
| N27 | Titre de page « Qualité », comme le menu ; « score audio » dans le sous-titre. |
| O9 (en partie) | Centre d'un agent de Live : nom du tableau des centres s'il s'y trouve (« Madagascar ») ; agent fictif corrigé. |
| O12 | Colonne Part retirée : « 31,3 % des mesurés » sous le nombre de dégradés, comme Par plateforme. |
| O18 | Agent fictif cohérent : 64 décrochés + 3 manqués = 67 appels listés, heure par heure 64 appels et 1 843 €, périodes sans chevauchement ; ligne « Journée » en tête d'Heure par heure ; nombre d'appels à côté du titre de la liste. |
| O22 | Mois vide de Qualité : les trois blocs restent, chacun avec son texte vide (règle du Dashboard). |
| A1 | `monthWindows` : mois précédent au même rang de jour que la fin de la période (mois passé : son nombre de jours ; mois en cours : même jour et même heure), une seule fonction pour Jour par jour, Par company, Marques. Novembre est comparé au 1er–30 octobre (58 287), plus au seul 1er octobre. |
| A2 | Par company groupé sur `calls.company_id` (plus de jointure sur le numéro appelé) : la rangée fantôme « 11876 » disparaît ; octobre 57 865 = appels avec une company. |
| A3 | Filtre Centre : `center` (Madagascar, Lamia, Maroc) par le nom de l'agent (`applyCenters`, même règle que `centerLabel`), Dashboard, Qualité, affichages ; octobre : Madagascar 30 838, Lamia 9 409, Maroc 959 (Lamia + Maroc = 10 368, le compte de l'analyste par préfixe). |
| A4, A5, A22 | Semaine : Affichée moy. = Σ durée affichée / Σ `displayed_calls` ; App. / 100 aff. = Σ `calls_10s` / Σ `displays_open` × 100 ; ≥ 30 min de S-1 sur `prev_long_calls` renvoyé par le serveur. |
| A7 | Marques : `filterCalls` (« 10 s et plus » compris) et bornes de Paris en UTC. |
| A8 | Toutes les bornes en UTC (J-7, mois précédent, Par company). |
| A9 | Règle du glossaire appliquée : période qui contient aujourd'hui coupée à maintenant − 45 min (jour, mois, heure par heure, Par company), comparée au même moment ; en-tête « Chiffres jusqu'à 07:31 », « à jour et heure égaux », fenêtre « …, jusqu'à 07:31 ». |
| A13 | Captures du Dashboard sur `?month=2026-10` (données réelles) en plus de novembre ; la phrase d'en-tête de ce fichier reste juste pour novembre (2 appels de test) : c'est un cas presque vide, pas un mois complet. |
| A14 | Infobulle « ≥ 30 min » : « Part des appels d'au moins 29 min 45 s de durée totale ». |
| A17 | Ex aequo départagés par la part de dégradés, puis le nom. |

### Rejeté (avec raison)

| Remarque | Raison |
|---|---|
| D19 | « Heure » au-dessus de « Journée » : même forme que la fenêtre d'un jour du Dashboard (en-tête Heure, ligne Journée, puis les heures) ; la capture à 4 h n'avait aucune heure avec un appel. |
| N9 (régulateur), O5 (régulateur) | La part « (nouveaux numéros : 70 %) » reste dans la phrase du régulateur : c'est l'explication de son objectif (texte de voxnode118), pas un chiffre affiché en case ; la retirer rendrait l'objectif incompréhensible. |
| N10 (un seul endroit pour les comptes) | Les compteurs des bascules sont une décision du kit (`.n`) ; En ce moment répartit par plateforme, les compteurs non ; « Hors ligne » n'existe que dans la bascule car En ce moment ne compte que les agents en ligne. Les mots et l'ordre sont désormais les mêmes. |
| N12 (retrait de 4 px) | La carte `.pad` du kit (16 px) sert à 23 blocs de toutes les pages ; l'aligner sur les cellules (20 px) est une décision du kit, pas de cette page (signalé au coordinateur). |
| N28 | Les deux recherches ne font pas la même chose : Live cherche agent, nom ou centre ; la fenêtre filtre au serveur par début d'identifiant. Le texte d'attente dit ce que fait chaque champ (déjà avec « … »). |
| D16, O19 (CA « 4,10 € ») | Le montant d'un seul appel reste au centime, comme Appels et la fiche ; « 0,00 € » est gris (NIL). La règle est la même partout : à l'euro pour une synthèse, au centime pour un appel. |
| O9 (nom de l'agent partout) | Le régulateur déplace plusieurs agents par ligne : l'identifiant suffit à l'opération ; le nom est dans la fiche et dans Mode des agents. |
| O15, O17, N29, O25, N14/O7 (base J-7) | Données ou définitions de voxnode118 : questions au coordinateur (ci-dessous) ; rien n'est arrondi ni masqué sans réponse. O17 : 838 des 1 264 dégradés d'octobre ont exactement 0,80 % (71/8 850, 165/20 650…) : la valeur affichée est fidèle aux nombres stockés, c'est la donnée de dev qui est suspecte. |
| D13 (largeur du champ) | La croix garde déjà sa place (SearchField, sans `kbd`) ; voir la mesure en fin de tour. |

### Points pour le coordinateur

- A11 : `config/database.php` sans `timezone` ; en dev la session MySQL est en +04 (`SYSTEM`) et `calls.called_at` est un TIMESTAMP : chaque heure lue est décalée de 4 h (l'appel « 21:14 » de Paris a eu lieu à 17:14). Proposition de l'analyste : `'timezone' => '+00:00'` sur `mysql` et `assistant_ro`, puis retirer les `SET time_zone` locaux. Touche toutes les pages : décision du coordinateur.
- Questions pour voxnode118 : (1) `/data/live` `agents[].center` : clé (« dedi ») ou nom (« Madagascar ») ? (2) `service.opensAt` vaut « 07:59 » pour une ouverture réglée à 08:00 : borne technique ou réglage ? (3) `yesterdaySameTime` : peut-on avoir le même chiffre à J-7 (convention du Dashboard) ? (4) raisons du régulateur avec « (s) » : accord possible à la source ? (5) fiche : « Raccroché par : le serveur (limite de 29 min 58) » pour un appel de 2:57 sans `who_hangup` sur notre serveur : quelle règle ? (6) `call_quality.loss_pct` exactement 0,80 % sur 838 appels dégradés en dev : donnée réelle ? (7) `marginRatePct` et `revenuePerCall` quand le CA est arrondi à 0.
- Affichages par source (OverviewController) ne sont pas coupés à maintenant − 45 min (pas de montant) : le sous-titre reste « à jour égal ».

### Contrôles et relecture (finition, tour 1)

- Ajouts pendant la relecture : Live en densité serrée sur tous ses tableaux (`.dense`, celle du tableau des agents, 13 colonnes, qui ne tient pas à 1 176 px en densité normale : 1 286 px mesurés) : avec des agents en ligne, la page mêlait les deux jeux de retraits (8 combinaisons, ✗ de `ui:check` jamais vu la nuit) ; signe « − » des montants négatifs de Live ; part des non décrochés absente quand il n'y en a pas ; faits du régulateur sur 500 px (libellés 220 px : plus de libellé sur deux lignes) ; libellés des rangées de total en `span.lbl` (comme Live) : la mesure de ligne de base de `ui:check` décalait de 19 px un `div.lbl` sur une page longue défilée (Octobre, sombre) ; squelette de la 1re colonne à la largeur du sous-titre.
- N3 (390 px) : les tableaux d'En ce moment défilent dans `ScrollBox` avec le fondu du kit (règle P6) ; « Notre serveur » + « Attente réelle la plus longue » ne tiennent pas avec Total sur 362 px sans couper les libellés sur deux lignes (rangées de hauteurs différentes, T17).
- D13 (largeur du champ) : mesuré dans dlg-agent 1440 : champ rempli « dedi014 » avec croix, même largeur que vide (la croix garde sa place) ; liste filtrée (400 appels de dedi014) et premier appel ouvert.
- `ui:check` : `/`, `/dashboard?month=2026-10`, `/dashboard?month=2026-11`, `/live`, `/quality`, `/quality?month=2026-10` : 0 ✗ ; theme.css touché : `/calls`, `/brands/requests`, `/service` (API de test) : 0 ✗.
- Captures : `scratchpad/fin/harmonisation/r2` (1440, 1280, 390 ; clair et sombre ; états et fenêtres ; Dashboard aussi sur octobre), tuiles `ui:tiles`. Vues relancées une à une quand une navigation était interrompue (rechargements de Vite par d'autres chantiers), jusqu'à ce que chaque état soit capturé.
- Relu en pleine résolution : Qualité (Par plateforme, derniers dégradés à l'heure de Paris, fenêtre d'un agent filtrée), Live 1440 (En ce moment, Pauses, Agents, Aujourd'hui avec Sans centre, Plateformes et faits du régulateur) et 390 (En ce moment), Dashboard novembre (zéros des semaines en graisse normale, « 0 h 00 », Par company), chargement d'octobre, erreur.

## Finition, tour 2 (revue de la page réelle, 01/12)

Relecteurs neufs : designer (D1–D19), designer neuf (N1–N21), utilisateur (O1–O18). Les remarques qui disent la même chose sont traitées ensemble (renvois entre parenthèses).

### Corrigé

| Remarques | Décision et correction |
|---|---|
| D1, N6 | Un seul message, écrit par `lib/format.js` `loadError(loadedAt)` : « Impossible de mettre à jour les chiffres. Ceux affichés datent de HH:MM. » (heure de Paris du dernier chargement réussi) ou « Impossible de charger les chiffres. » ; Dashboard et Qualité gardent `loadedAt`. Live : « Réessayer » occupé pendant la nouvelle tentative (`:busy`, sans remettre la page en squelette). |
| D2 | Jour par jour : mois sans appel (filtres sans résultat compris) → texte vide « Aucun appel avec ces filtres. » sous l'en-tête, comme Qualité ; plus de 36 rangées de zéros. |
| D3 | Aucun affichage enregistré sur la période : Affichages par source ne garde que Source et Appels (Mode et les 6 colonnes d'affichages retirées), sous-titre « vs septembre, à jour égal · aucun affichage enregistré » ; même règle dans la fenêtre d'une source (sur ses jours). Jour par jour garde ses deux colonnes d'affichages : ses autres colonnes ont des chiffres, et les retirer décalait ses colonnes de celles de Par company (3 ✗ T10 vus). |
| D4, N18 (phrase) | Journée habituelle en faits (`ui-facts`) : « Habituellement calme » / « Habituellement chargé » (le mot de la légende), chaque plage en `white-space: nowrap` : plus de « 14:00– » / « 16:00 ». Légende et « D'après les 4 derniers lundis » sous les barres, sur une ligne. |
| D5, N8 (espacement) | Fenêtre d'un agent : titres de section au gabarit du kit (`ui-dlg-h4`, 8 px sous le titre) ; « Ses appels » dans son bloc comme les deux autres (le titre était un enfant direct du conteneur à 18 px d'écart). `.h4` local supprimé. |
| D6, N5 | Durée cumulée au format du Dashboard, une seule fonction `hm` (`lib/format.js`, utilisée aussi par le Dashboard) : Production, Pauses (colonne et ligne Total), Travail et pauses, faits Pauses de la fenêtre (« 0 h 56 », zéro « 0 h 00 » gris). Reste en « 12 min » : le temps écoulé d'une pause en cours (« Depuis », état d'un agent), décision n° 14 (un chronomètre de pause, pas une durée de journée). |
| D7 | Ambre retiré d'« En attente d'un agent » (En ce moment) et de l'étape dans Appels en cours (gras seul) ; flèche d'un agent qui change de plateforme en gris. L'ambre (`--warn`, déjà le palier du milieu du thème : `.ui-lv.mid`, `.ui-tint.mid`) ne sert plus qu'au milieu d'une échelle de trois : conseil de pause « juste » et redémarrage du serveur ; règle écrite dans conventions.md. |
| D8 | Treemap (kit, défaut prouvé : palier le plus clair à 1,15:1 contre le fond en clair, 1,19:1 en sombre) : filet intérieur `color-mix(--tx 9 %)` sur chaque case, comme les pastilles de la légende. Remonter le palier 1 aurait demandé de refaire toute la rampe (le palier 2 actuel n'est qu'à 1,44:1 en sombre). |
| D9, N15, O9 | Plus de note sous les tableaux du Dashboard : base de comparaison en sous-titre de Jour par jour (« jour vs J-7, semaine vs S-1 »), règle de couleur dans l'infobulle d'« Écart » (« … (±2 pt pour une part), sauf le dimanche »), infobulle « Dimanche : écarts sans couleur » sur chaque dimanche ; définitions des sources dans l'infobulle de chaque en-tête (Mode, Affichages, Visiteurs, Robots, Appels, App. / 100 aff., Service fermé, Sans numéro). |
| D10, N21, O8 (1) | Fenêtre d'un jour capturée sur le premier jour qui a des appels (`tr.r-link.has`) ; sous-titre de comparaison masqué quand la fenêtre n'a aucune rangée. |
| D11, O10 | Lignes des cases de la mosaïque par `plural` (espace insécable ordinaire) : « 1 642 appels ». |
| D12, N7, O12 | `otherName(id, nom)` (`lib/format.js`) : le nom n'est écrit que s'il existe et diffère de l'identifiant (Pauses, Mode des agents, Réseau, infobulle des agents, titre de la fenêtre). Qualité : le centre sous l'agent, en gris (règle d'Appels, conventions) dans les deux tableaux ; la colonne Centre d'Agents les plus touchés disparaît. Texte gris après un identifiant d'agent = son nom, partout. |
| D13, N17, O15 | Faits de la fenêtre d'un agent écrits par morceaux : chaque morceau nul en gris (`.nil`), une ligne toute nulle en un mot gris (« aucune pause », « aucun », « aucune ») ; `plural` (« 2 pauses », « 1 dégradé »). |
| D14 | Note d'un agent à 1 décimale dans Live (colonne Qualité, ligne Total, fait Qualité audio) : la note reçue est arrondie au dixième (42 rangées finissaient par 0). 2 décimales seulement pour une moyenne calculée sur les notes (Qualité, Par plateforme et Agents les plus touchés). Règle dans conventions.md. |
| D15, O11 | En-tête Bénéfice de Par company au style « trié » du kit (texte `--tx`, `ChevronDown`, infobulle « Trié par bénéfice »). |
| D16, O16 | Fenêtre d'une source à la forme de Jour par jour : rangée du mois en tête (« Octobre 2026 », « vs septembre, à jour égal », les chiffres de la rangée de la page), jour gris et numéro foncé, jours du plus récent au plus ancien. Une seule formule de comparaison : « jour vs J-7, semaine vs S-1 » (page), « Chaque heure vs J-7 (samedi 24 octobre) » et « Chaque jour vs J-7 » (fenêtres). |
| D17, N13 | Fenêtre des dégradés : le groupe du haut a son titre au gabarit de la fiche (« Diagnostic ») ; la cause probable ne répète plus la valeur (« aller-retour », sa mesure est sous Qualité audio). |
| D18, N1 | Appels en cours : plus de défilement dans la carte (560 px qui coupaient une rangée) ; les 15 premiers (attente d'un agent en tête), puis « Afficher les 80 autres appels » / « Afficher les 15 premiers » ; le choix revient à 15 au changement de bascule. |
| D19, N17 | Connexion à la minute (« première à 07:59 »). |
| N2 | Colonne Agents des déplacements : liste entière en infobulle, Raison et Agents à 50 / 50 % ; « → notre serveur : … » (O14). |
| N3 | « Bénéfice » au lieu de « Marge » dans Live (Agents, Aujourd'hui, fenêtre) : même calcul (CA − reverse ; « coût des sources » = reverse, glossaire : `cout_sources` = reverse). Infobulle « CA moins le reverse des sources ». |
| N4, O13 | Étape « Accueil » dans Appels en cours, avec le détail en gris (« Accueil · attente forcée », « Accueil · introduction »). |
| N9 | Bandeau au téléphone : plus de filet bas sous la dernière rangée de la grille (`:last-child`, et l'avant-dernière quand elle ouvre la rangée). |
| N10 | Plateforme écrite avec son carré `.ui-pf` dans Par plateforme, Derniers appels dégradés (nom en `--tx`) et la liste des dégradés (sous-ligne grise, carré devant). |
| N11 | Ligne de total du tableau Agents : « Total » ; le nombre d'agents dans l'infobulle de la ligne et dans la bascule. conventions.md corrigé (« un compte de rangées reste un compte » ne vaut plus que pour une rangée qui ne fait pas de somme). |
| N12 | Rouge des pauses retiré (seuils 20 / 60 min écrits dans la page, sans source : ni voxnode118, ni réglage, ni glossaire). Même règle pour le rouge d'« Attente réelle la plus longue » au-delà de 120 s. Question au coordinateur. |
| N14 | En ce moment de 901 à 1 560 px : Appels à gauche sur deux rangées, Agents puis Numéros à droite. |
| N16, O18 | Agents les plus touchés : Score moyen (2 décimales, calculé au serveur sur les appels mesurés de l'agent), Mesurés, Dégradés (part dessous), dans l'ordre et avec les mots de Par plateforme ; trois premières colonnes de même largeur dans les deux tableaux (Score moyen et Mesurés alignés, T10) ; Dégradés au bord droit, sous Dégradé. |
| N18 (reste) | Pauses : libellés à 150 px ; une seule carte, faits à gauche, agents en pause à droite derrière un filet (plus de cadre dans le cadre). |
| N19 | En-tête « Date » (infobulle « Derniers déplacements d'agents par le régulateur »). |
| N20 | Part écrite avec sa base : « 34,6 % des appels », « 71,2 % du CA », comme Qualité. |
| O1 | Aujourd'hui : rangée « Autres heures » = Journée − somme des heures affichées (seulement s'il en reste), la somme des rangées fait la Journée (vu à 10:29 : 11 appels non décrochés, avant l'ouverture). |
| O3 | Heure dont le CA n'est pas encore calculé (fin de l'heure après maintenant − 45 min) : CA, Bénéfice et CA / appel « — » avec l'infobulle « CA calculé 45 min après l'appel : pas encore connu pour cette heure » ; même règle dite dans l'infobulle de CA (Aujourd'hui, Agents). |
| O5 | Par company : rangée « Sans company » = Jour par jour − somme des companies (mêmes appels, filtres et coupe : `calls.company_id`, `filterCalls`, `monthWindows`), Total = mois ; écarts au même mois précédent, montants au centime avant écriture (plus de « −0 € »). Sources : infobulle de l'en-tête Appels « Appels de 10 s et plus de la source (seul le filtre Source s'applique) ». |
| O7 | Durée moy. d'un agent à 0 appel : « — » (D15), comme Aujourd'hui. |
| O14 | Libellés de case : « Transferts de notre serveur », « Fournisseurs sur notre serveur », « 70 % vers notre serveur », « Agents sur notre serveur / objectif », « File de notre serveur » (l'attente la plus longue y est écrite : « 3 · dont 1 depuis plus de 20 s · la plus longue 1:12 »), « File de Voxnode ». « chez nous » reste dans les phrases (raison du régulateur, décalage « +2 agents chez nous », infobulles). |
| O17 | Marques : pas de sous-titre quand le compte vaut 0. |
| O2 (libellé) | « Numéros actifs » → « Numéros routés » ; infobulle : « Numéros dont le dernier routage réussi va vers cette plateforme (numéros supprimés exclus) » (`phonenumbers.current_endpoint`, lu dans `SipServerController::activeNumbers`). |
| O4 (infobulle) | Ligne Total des agents : « Somme des N agents de la liste (hors ligne exclus en dehors de « Hors ligne ») » : c'est pourquoi 163 décrochés ≠ 168 de la Journée. |
| O6, N8 (liste) | La route des appels d'un agent (`/supervisor/agent-calls` de voxnode118, « Appels décrochés par un agent ») ne renvoie que les décrochés : titre « Ses appels décrochés » (le nombre est celui de la liste) ; l'agent fictif corrigé (64 décrochés listés, 3 manqués comptés à part). Lister les manqués : demande au coordinateur. |

### Rejeté (avec raison)

| Remarque | Raison |
|---|---|
| D16 (semaines dans la fenêtre d'une source) | La route jour par jour d'une source ne renvoie pas les composants d'App. / 100 aff. (`calls_10s`, `displays_open`) : une rangée Semaine ferait une moyenne de rapports. La rangée du mois en tête, elle, reprend les chiffres de la page. |
| N13 (fondre dans la Qualité audio de la fiche) | La fiche (`CallSheet`) est commune à Appels et à Qualité (kit-unification, un composant par rôle) ; la fenêtre des dégradés ajoute au-dessus ce que la fiche n'a pas. Le groupe a maintenant son titre, au même gabarit. |
| N20 (part de « Sans centre ») | Une part du CA sous un reste (« Sans centre », « Autres heures ») n'a pas de sens : « −380,6 % », « −1 345,0 % » vus sur 87 € et 0,40 € de CA (glossaire : pas de % sur une base négative ou presque nulle). Rien sous ces deux rangées. |
| O4 (bénéfice de « Sans centre » à « — ») | Le bénéfice négatif est attendu : un appel non décroché coûte son reverse sans CA (glossaire, 1 251 sur 1 391 le 12/10/2026) ; Centres et le glossaire définissent Sans centre avec CA, Reverse et Bénéfice. Marge des centres > marge de la Journée = exactement ce coût. La confirmation des définitions de `/data/live` reste demandée. |
| O5 (« Sans source ») | La colonne Appels des sources ne compte que les appels de 10 s et plus, avec le seul filtre Source, sans la coupe à − 45 min : la différence avec Jour par jour mêlerait trois définitions. L'infobulle de l'en-tête le dit. |
| O8 (−100,0 % en rouge du 20 au 31 octobre) | La base de dev s'arrête au 19 octobre : ces jours sont vides dans la base, pas dans la page. En prod, l'écart est juste. |
| O8 (2), recoupement du jour en cours Dashboard ↔ Live | Impossible ici : le Dashboard lit la base de dev (copie au 19/10), Live lit l'API de prod. À faire par voxnode118 sur les mêmes données (demande au coordinateur). |

### Trouvé pendant la relecture (tour 2)

- Agents (Live) à 1 440 px, avec des agents en ligne : tableau de 1 200 px dans une carte de 1 176 px, coupé à droite (« 400 ms » rogné ; `ui:check` ne le voit pas, la carte coupe). Cause : « Notre serveur ⇄ Voxnode » dans la colonne Plateforme. Corrigé : l'icône seule, la destination en infobulle → 1 176 / 1 176 px mesurés avec deux agents en changement.
- Pauses : « dedi009Surbanou » (l'espace avant le nom était retirée par le compilateur de modèles) → espace insécable écrite dans l'interpolation ; même correction pour Mode des agents, Réseau et « Accueil · attente forcée ».
- Aujourd'hui avec de vraies données (relu à 10:29 et 11:3x) : « 56 à la marque » dépassait sa colonne de 5 px (80 px pour 85) → Transferts à 122 px, Non décrochés à 134 px, 1re colonne à 140 px (« Autres heures », « Madagascar » tiennent).
- Pauses : le tableau étiré à la hauteur des faits avait des rangées de 64 / 97 px (2 ✗) → tableau dans son propre bloc, hauteur naturelle.
- Affichages par source et fenêtre d'une source sans affichage enregistré : deux colonnes sur 1 000 px → carte `.fit` et fenêtre `fit` (petit tableau, règle du kit) ; jours de la fenêtre du plus récent au plus ancien, comme Jour par jour.
- Qualité : Score moyen ajouté aux deux tableaux → colonnes alignées par trois largeurs communes (150 / 110 / 210 px, mise en page fixe au-delà de 900 px ; ui:check T10 sans ✗).
- Dashboard `/` (décembre, aucun appel) : plus de fenêtre « jour » déclarée sans jour qui a des appels (le déclencheur ne trouvait aucune rangée).

### Contrôles (tour 2)

- `ui:check` : `/`, `/dashboard?month=2026-10`, `/dashboard?month=2026-11`, `/live`, `/quality`, `/quality?month=2026-10` : 0 ✗ (seul ⚠ : 14 px du sélecteur de mois, antérieur). Treemap (kit) touché : `/calls`, `/brands/requests`, `/service` (API de test) : 0 ✗. Plusieurs passages interrompus par des rechargements de Vite (autres chantiers) : relancés jusqu'à un passage complet.
- Captures : `scratchpad/fin/harmonisation/r3` (1 440, 1 280, 390 ; clair et sombre ; états et fenêtres), vues en échec relancées une à une ; tuiles `ui:tiles`.
- Relu en pleine résolution : Live 1 440 (bandeau, En ce moment en deux colonnes, Pauses, Agents, Appels en cours et « Afficher les 154 autres appels », Aujourd'hui avec heures en attente de CA et Autres heures), fenêtre d'un vrai agent (dedi004 : faits gris par morceau, « 0 h 14 pause », « première à 07:59 », sections à 18 / 8 px), Dashboard octobre (Par company avec Sans company, Total 58 287 = Jour par jour ; sources sans affichage ; fenêtre d'un jour chargé, 3 501 appels ; fenêtre d'une source), mosaïque en sombre (filet sur le palier le plus clair), Qualité octobre (centre sous l'agent, carrés de plateforme, Score moyen des agents).

### Points ouverts (tour 2), pour le coordinateur

- voxnode118 : (1) `/supervisor/agent-calls` peut-il renvoyer aussi les appels manqués de l'agent (Issue « Manqué ») ? (2) `/data/live` : le CA d'un appel arrive-t-il bien 45 min après lui (heure 09–10 à 8 € pour 56 appels) ? `revenuePerCall` et `marginRatePct` de la Journée comptent-ils les appels sans CA encore ? (3) Bénéfice des centres > bénéfice de la Journée (598 € / 562 €) : l'écart est-il le reverse des non décrochés (Sans centre) ? (4) Note audio d'un agent dans `/data/live` : arrondie au dixième à la source ? (5) « Numéros routés » (`current_endpoint`, base) contre « 10 numéros chez nous sur 16 » du régulateur : même notion ? (6) Seuils : une pause « trop longue » et une attente d'agent « trop longue » existent-elles chez voxnode118 ou dans un réglage ? (rouges retirés en attendant). (7) Recouper le total du jour en cours du Dashboard (coupé à − 45 min) et la Journée de Live sur les mêmes données (la base de dev s'arrête au 19/10).
- Propriétaire : seuil du rouge de la qualité d'un agent dans Live (3,6) contre « Dégradé » (< 3,1), toujours ouvert.

## Finition, tour 3 (revue de la page réelle, 01/12)

Relecteurs neufs : designer (D1–D24), designer neuf (N1–N15), utilisateur (O1–O13). Les remarques qui disent la même chose sont traitées ensemble.

### Corrigé

| Remarques | Décision et correction |
|---|---|
| D1, N2, N3, O1 (bloquante), O6 | Une seule règle de CA pour la page et la fenêtre d'un agent (`moneyPending`, `partialCell`, `callMoneyPending` dans Live.vue). Une heure dont la fin est à moins de 45 min garde le CA déjà connu, avec « partiel » (sous la valeur dans la page, devant elle dans la fenêtre), ou « — » si rien n'est connu ; Bénéfice idem ; « CA / appel » « — » (une moyenne sur une heure à moitié calculée donnait 0,18 €). Un appel de la liste au CA nul, fini depuis moins de 45 min : « — » avec « CA calculé 45 min après l'appel : pas encore connu », plus « 0,00 € ». Recoupé à 12:5x : heures 1 438 + 3 485 + 4 581 + 3 666 + 147 + 0,40 = 13 317 € ; Journée 13 318 € ; centres 8 760 + 3 843 + 419 + 295 = 13 317 € (arrondis à l'euro). Vu aussi : `/data/live` `byHour` donne `callsPayoutPending` (1, 2 et 6 appels encore sans CA à 08–09, 09–10, 10–11, plusieurs heures après) : ce n'est pas le « pas encore » de 45 min, d'où la règle d'heure gardée ; question au coordinateur. |
| D2, N1, O3 | En ce moment, la bascule des Agents et la liste lisent la même liste (`/data/live` : `agents[].state`, plateforme de l'agent) ; la téléphonie seulement si cette liste manque. Vu : Total 13 / 24 / 37 = bascule « En ligne 37 ». La phrase « N agents libres pour M appelants » (comptes propres au conseil de pause, relus toutes les 15 s) passe en infobulle du verdict, dite comme la base du conseil. |
| O2 (bloquante) | Rangée et carte « Numéros routés » retirées d'En ce moment : 0 / 13 contredisait « 12 numéros chez nous sur 17 » du régulateur, et la définition attend voxnode118 depuis le tour 2 (point 5). Le compte vivant reste dans la décision du régulateur. |
| D3, N4 | Bornes arrondies à la minute la plus proche, durée = fin − début de ces minutes : une rangée commence où finit la précédente (09:43 / 09:43), 10:06–10:11 = 0 h 05 ; fait Pauses = somme des rangées de même type (0 h 23 = 5 + 9 + 9), « la plus longue » = la plus longue rangée. |
| D4 | Chevron du kit : tourné en ordre croissant ; l'identifiant suit `agentSort.dir` (second clic : Z → A). |
| D5, N10 | Bandeau en grille `minmax(0, 1fr)`, libellés et valeurs sur deux lignes au plus dans leur case au téléphone ; filets limités aux cases. Vu à 390 : « Transferts de notre serveur » sur deux lignes, entier. |
| D6 | theme.css (défaut général prouvé : toute `.ui-seg` défile sous 900 px sans signe) : le fondu de `.ui-views` s'applique à toute `.ui-seg` qui déborde. Vu à 390 : « En pause 13 » en fondu. |
| D7, N5, O9 (format) | `hourRange` (lib/format.js) : « 10–11 » dans la fenêtre d'un jour du Dashboard, Aujourd'hui et la fenêtre d'un agent ; règle dans conventions.md. |
| D8, O13 | « Durée agent » sur une ligne dans Aujourd'hui et le tableau des Agents (infobulle « Durée moyenne de conversation avec l'agent ») : plus d'en-tête de 49 px, et plus le mot « Durée moy. » du Dashboard (durée totale) pour une autre mesure. |
| D9, N6 | Transferts à 140 px (« 1 000 à la marque »). Le contrôle de sous-ligne dans ui:check : demande au coordinateur (scripts/ui-* non modifiables ici). |
| D10, D11, O4, O11 | Régulateur : faits datés (« Dernière décision à 12:41 », infobulles « au moment de la décision », « Agents automatiques » défini), raison en gris sur deux lignes au plus (entière en infobulle), sous les faits ; déplacements sur toute la largeur, Raison 62 % / Agents 38 % (les numéros et agents de la raison se lisent), « 12:40 » pour aujourd'hui (date au-delà), en-tête « Heure ». Les deux cartes empilées : plus de bas décalé. |
| D12 | « Actualisé » masqué pendant un chargement et avant une première lecture ; bandeau en squelette case par case dans la même grille ; squelettes d'En ce moment à la hauteur d'une ligne (rangées de 38 px, comme chargées). |
| D13 | `Notice` « Live n'est pas relié à notre serveur. Prévenir l'administrateur. », consigne technique en infobulle ; « Actualisé » masqué. |
| D14, N9 | Bandeau en 4 cases par rangée (2 au téléphone) : 8 cases = 2 rangées pleines ; filet droit absent sur la dernière case d'une rangée, filet bas absent sur la dernière rangée (bureau et téléphone). |
| D15 | Les trois sections de la fenêtre d'un agent dans `.ui-tbox` (cadre de fenêtre du kit) ; la liste des appels y défile (`ScrollBox`, `.roll`). |
| D16 | Réseau de la ligne Total : « — » gris. |
| D18 | Rouge retiré des scores et comptes des listes de dégradés seuls (Derniers appels dégradés, liste de la fenêtre, Dégradés des agents) ; gardé dans Par plateforme. |
| D19 | Attente réelle en `--tx`. |
| D20, N7 | Marques vides : la mosaïque est retirée et le tableau garde son en-tête avec le texte vide du kit (`td.empty`), comme les trois autres blocs. |
| D22 | En ce moment : deux cartes de même hauteur (Numéros retiré). |
| D23 | `hm` : « < 0 h 01 » pour moins d'une minute non nulle (texte `--tx`). |
| D24 | Rechargement en échec : pastilles vertes du bandeau en gris. |
| N8 | Affichages par source vide : carte `.fit` ; « aucun affichage enregistré » retiré du sous-titre quand le corps dit « Aucun affichage ni appel de source sur cette période. ». |
| N11 | Faits des Pauses en `.ui-facts.stack` (libellé au-dessus sous 600 px). |
| N13 | Titres de fenêtre « objet · vue » : « Lundi 19 octobre · heure par heure », « Interne · jour par jour » ; règle dans conventions.md. |
| N14 | Live en erreur : `.ui-fresh.err` « Non actualisé depuis 12:58 » dans l'en-tête ; message à 44 px au-dessus et au-dessous (comme sous les filtres du Dashboard). |
| N15 | Liste des dégradés filtrée sur un seul agent : la marque en ligne principale. |
| O5 (en partie) | La base du conseil de pause (agents libres et appelants, deux plateformes ensemble) en infobulle du verdict. |
| O7 | « Agents avec le plus de dégradés » (le classement est au nombre). |
| O8 | `money` (lib/format.js) : Dashboard et Live, au centime sous 1 € (« 0,10 € −50,0 % »). |
| O10 | Infobulle de Transferts : « 100 à la marque · 1 019 au service interne ». |
| O12 | « Non joignables » : Total en rouge comme la case de plateforme. |

### Rejeté (avec raison)

| Remarque | Raison |
|---|---|
| D17 | Tableau des Agents à 13 colonnes : à 1 440 il remplit déjà sa carte (1 176 / 1 176 px, tour 2) ; des largeurs fixes égales couperaient État et Plateforme (« En appel 12:34 pause demandée », « Voxnode ⇄ forcé changement raté »). Les largeurs automatiques suivent le contenu ; aucun ✗ T9/T17. |
| D21 | Le texte d'attente est déjà « Agent (dedi014, prepose…) » avec « … » typographique (U+2026). Les deux champs ne font pas la même chose (tour 1, N28) : Live cherche agent, nom ou centre ; la fenêtre filtre au serveur par début d'identifiant. |
| N12 | C'est déjà l'autre solution proposée : le compte (8 850 reçus, 71 perdus) dans Diagnostic, la part seule dans la fiche (`CallSheet`, commune à Appels, kit-unification). |
| O5 (pastille) | Retirer le vert quand le régulateur manque d'agents serait une règle inventée ; le verdict est celui de voxnode118 (question au coordinateur). |
| O9 (colonnes) | La page Service donne décrochés, perdus et attente demi-heure par demi-heure pour n'importe quel jour ; la fenêtre d'un jour du Dashboard reste le volume et l'argent. |

### Contrôles (tour 3)

- `ui:check` : `/`, `/dashboard?month=2026-10`, `/dashboard?month=2026-11`, `/live`, `/quality`, `/quality?month=2026-10`, et pour theme.css `/calls`, `/brands/requests`, `/service` (API de test) : 0 ✗.
- Captures : `scratchpad/fin/harmonisation/r4` (1 440, 1 280, 390 ; clair et sombre ; états et fenêtres), tuiles `ui:tiles`. Vues relancées une à une après les rechargements de Vite d'autres chantiers.
- Relu en pleine résolution : bandeau 1 440 et 390, En ce moment (chargé, chargement, erreur), Aujourd'hui avec deux heures partielles et recoupement des sommes, Plateformes / Régulateur, fenêtre d'un agent (dedi004 : bornes, durées, pauses 0 h 23, heure par heure), bascule des Agents à 390, état non configuré, Dashboard décembre vide et fenêtre du 19 octobre (« 10–11 », « < 0 h 01 », « 0,05 € »), Qualité octobre (scores en `--tx`).

### Points ouverts (tour 3), pour le coordinateur

- voxnode118 : (1) `byHour[].callsPayoutPending` reste à 1, 2, 6 sur des heures de plus de 2 h : appels qui n'auront jamais de CA, ou calcul en retard ? (2) `revenue` d'une heure dépasse `revenuePayoutComputed` (2 858 contre 2 607 à 11–12) : payout provisoire de Voxnode sur les appels pas encore calculés ? (3) le conseil de pause (vert) tient-il compte du manque signalé par le régulateur ? (4) « Numéros routés » (`current_endpoint`) : même notion que les numéros du régulateur ? (toujours ouvert, rangée retirée en attendant).
- Scripts : contrôle du bord droit des sous-lignes `.d` (T6/T9) dans ui:check.
- Propriétaire : seuil du rouge de la qualité d'un agent dans Live (3,6) contre « Dégradé » (< 3,1), toujours ouvert.
