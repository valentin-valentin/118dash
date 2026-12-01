# Historique du softphone : revues

## Tour 1 (01/12, agent de page, relecture propre ; pas encore d'agents neufs ni de voxnode118)

Captures : `scratchpad/v4/historique-softphone/r1` (1440 et 390, clair et sombre, fenêtre `appel`, 11 états en 1440 clair), découpées par `ui:tiles`, relues en pleine résolution.
Sombre : la page n'est pas encore dans `config/ui.php` : les vues « sombre » sont restées en clair (à refaire après l'ajout).

`npm run ui:check -- /softphone/history` : aucun ✗ (⚠ isolés : titre h1 et h2 de 16 px / 600, présents une fois par page comme sur les autres pages).

| # | Remarque | Classe | Décision |
|---|---|---|---|
| 1 | Rangées avec le bouton d'écoute à 39 px contre 37 (ui:check) | bloquante | Corrigé : case d'écoute en flex de 19 px, marges du kit -4 / -3 |
| 2 | État envoi en cours : « envoi en cours » hors de la ligne de base (ui:check, 4,5 px) | bloquante | Corrigé : le flex seulement quand le bouton est là |
| 3 | 204 rangées sur 7 jours, 350 sur 90 : page de 16 000 px | importante | Corrigé : pages de 50 (`ListPager` du kit, calculées dans la page : le serveur SIP renvoie toute la période) |
| 4 | « — » en police à chasse fixe (Uniqueid, Call-ID, Raccroché par d'un appel qui n'a pas atteint notre serveur) : tiret court, autre dessin que les autres « — » | importante | Corrigé : chasse fixe seulement pour une valeur |
| 5 | Journal Asterisk d'une ligne dans un cadre de 420 px vide | importante | Corrigé : hauteur au contenu, 420 px au plus |
| 6 | Téléphone : journal coupé à droite sans retour à la ligne | importante | Corrigé : retour à la ligne sous 900 px (défilement horizontal gardé sur ordinateur, pour garder les colonnes du journal) |
| 7 | Numéro d'un appel du testeur « +33600000001+33000000000 » illisible | importante | Corrigé : « 06 00 00 00 01 → 00 00 00 00 00 » ; la lecture est confirmée par le journal du navigateur du même appel (« appel Test +33600000001 → +33000000000 ») ; le numéro brut reste dans Identifiants, copiable |
| 8 | Captures : fenêtre « appel » détachée et états sans `__uiSetState` au premier passage (4 vues en parallèle) | — | Hors page : passage seul (`--only`) sans erreur ; le premier passage a coïncidé avec l'optimisation des dépendances de Vite et un serveur chargé (chaque journal relit la liste du serveur SIP sur 90 jours) |

Règles « Zoom » relues (découpes pleine résolution) : P1 (titre, sous-titre, recherche à droite) ; P3 (période pas répétée dans le sous-titre) ; P4 (définitions dans les infobulles d'en-tête) ; P5 (vide : « Aucun appel du softphone sur cette période. » ; recherche vide ; journal absent : phrase, jamais un cadre vide) ; P6 (390 : tableau qui défile avec fondu, en-têtes séparés) ; T8 (« — » et zéros gris, une seule couleur) ; T14 (pas de gras dans la liste).

Reste à faire pour finir la méthode : revue par agents neufs (utilisateur, designer, analyste) et voxnode118 (questions dans plan.md) ; captures sombres après l'ajout à `config/ui.php`.

## Revue de la page (01/12, tour unique : designer D1–D12, utilisateur O1–O11)

Captures relues : `scratchpad/v4/historique-softphone/r2` (complète), puis vues touchées `r3` à `r6` (1440 et 390 clair, fenêtre, états), en pleine résolution.
Données vérifiées sur la prod (`/panel-calls?days=90`, 350 appels) : `hangup_source`, `uniqueid`, `callid` vides = `null` (95) ou `""` (2), jamais « - » ; journal Asterisk typique = 58 octets, une ligne + saut de ligne ; journaux présents : ANSWER, CANCEL, CHANUNAVAIL et test d'écho ont les deux, NOT_REACHED (95) seulement le navigateur, aucun autre cas ; 3 ANSWER avec `answered_seconds = 0` (cause 16, sonnerie 1 à 7 s) ; réponses de l'opérateur : 38 caractères au plus.
`npm run ui:check -- /softphone/history` : aucun ✗ (seuls les ⚠ habituels du titre h1 / h2).

| # | Classe | Remarque | Décision |
|---|---|---|---|
| D1 | bloquante | Sombre jamais capturé (sombre = clair, même md5) | Cause : `SoftphoneHistory` absent de `config/ui.php` (`redesigned`), donc la page reste en clair. Ligne à ajouter par le coordinateur (fichier hors de mon périmètre). **Ouvert** : captures sombres à refaire après l'ajout |
| D2 | importante | Journal coupé au téléphone | Corrigé et vérifié à 390 : le journal revient à la ligne (r6, `390-clair-dlg-appel`) ; les captures du tour 1 précédaient la règle |
| D3 / O5 | importante / mineure | Cadre du journal de 418 px pour une ligne | Corrigé : lignes vides de fin retirées du texte reçu ; le cadre suit le texte (une ligne = ~44 px), 420 px au plus |
| D4 / O10 | importante / mineure | Colonnes qui bougent entre squelette, vide, envoi en cours, chargé | Corrigé : largeurs au contenu le plus long (Heure 150, Numéro 240, Résultat 220, Durée 80, Conversation 110, Écoute 150), Réponse de l'opérateur prend le reste ; vérifié : en-têtes au pixel près dans chargé, chargement, vide, envoi en cours |
| D5 / O8 | importante / mineure | Colonne Journaux répétée, sans information | Corrigé : colonne retirée. Sur 350 appels, le seul journal manquant est celui d'Asterisk des appels « N'a pas atteint notre serveur », ce que Résultat dit déjà (et son infobulle) ; l'envoi en cours d'un fichier s'annonce dans Écoute ; les journaux restent dans la fenêtre |
| D6 | importante | Rangées des Identifiants plus hautes (27 contre 26 px) | Corrigé : bouton Copier sorti de la hauteur de ligne (marges négatives), et valeur à chasse fixe (12 px) en ligne de 18 px : la ligne de base avec le libellé de 13 px grandissait la rangée d'1 px. Vérifié : les deux colonnes avancent de 26 px |
| D7 / O6 | mineure | Tiret court en chasse fixe pour « Raccroché par » vide | Déjà corrigé au tour 1 (captures 1440 antérieures) ; données : jamais « - », seulement `null` ou `""`, rendus « — » en `.nil` |
| D8 | mineure | Titre = Début ; sous-titre = Résultat | Corrigé : rangée Début retirée (le titre la porte) ; sous-titre = numéro seul, Résultat reste dans les faits (avec sa précision) |
| D9 / O7 | mineure | « Enregistrement : disponible » dans Identifiants ; « Numéro enregistré » ambigu | Corrigé : rangée retirée ; « Enregistrement en cours d'envoi » à la place du bouton Écouter ; « Numéro enregistré » → « Numéro brut » (infobulle : tel que l'a enregistré le serveur SIP) |
| D10 | mineure | Heure répétée en rouge (en-tête et bandeau) | Corrigé : bandeau « Impossible de mettre à jour la liste. » ; l'heure reste dans l'en-tête |
| D11 / O2 | mineure / importante | Journal du navigateur en UTC, page à l'heure de Paris | Corrigé : horodatage de chaque ligne affiché à l'heure de Paris (« 17:42:34.744 », vérifié = heure du titre) ; Copier copie ce qui est affiché ; « Ouvrir le fichier » garde le brut en UTC (infobulle de l'onglet Navigateur) |
| D12 | mineure | Libellés coupés sur deux lignes au téléphone | Corrigé : `.ui-facts.stack` du kit (libellé au-dessus de la valeur à 390) |
| O1 | importante | Recherche limitée à la période sans le dire | Corrigé : sans résultat, message « Aucun appel ne correspond à « … » sur les 7 derniers jours. » avec le bouton « Chercher sur 90 jours » (90 j = le maximum du serveur SIP) |
| O3 | importante | « Répondu » et Conversation « — » | Corrigé : un appel répondu affiche sa conversation, 0:00 compris (3 cas en 90 j : répondu puis raccroché dans la seconde, cause 16) ; « — » seulement sans réponse ; infobulle de l'en-tête. **Ouvert** : confirmation de voxnode118 (pas de contact dans ce tour) |
| O4 | importante | Échecs ni comptés ni isolables | Corrigé : sous-titre « 204 appels · 5 échecs » ; filtre Résultat (`FilterPills`, ligne sous l'en-tête avec la recherche, comme Marques) : échecs, répondus, annulés, sans réponse, occupés ; recherche et filtre dans l'adresse (`useFilters`) ; état `echecs` ajouté aux captures |
| O9 | mineure | « clic : détail et journaux » | Corrigé : retiré (infobulle de rangée gardée) |
| O11 | mineure | Deux champs de recherche voisins | Corrigé en partie : champ de la page « Numéro ou identifiant du softphone ». La recherche globale (barre du haut, AppLayout) n'est pas modifiée : hors périmètre |
