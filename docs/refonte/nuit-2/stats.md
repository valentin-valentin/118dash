# Nuit 2 : corrections du groupe Dashboard, Live, Service, Qualité

Un seul passage, sans revue par d'autres agents (consigne du coordinateur). Base de dev et p118 en lecture seule ; API de prod du `.env` lue en GET seulement (preuve de Service).

## Service

### 1. Bloquant : les causes ne font pas le Total (Voxnode, semaine du 30/11) : corrigé
- **Cause** : `fixVoxList` (Service.vue) traitait comme « liste de Voxnode non relevée » tout jour avec `listDays > 0` et au moins un appel en Agents non mesurés. Le 1/12 a 483 non distribués et **1** non mesuré : il était pris pour un jour non relevé. Ses 483 non distribués étaient retirés de la période sans être reportés : 901 − 483 = 418, et la colonne tombait à 2 245 sur 2 728 (Perdus 177 sur 245). Les données de l'API pour le 30/11 sont aujourd'hui saines (0 non mesuré, 418 non distribués) : c'est le 1/12 qui déclenchait la règle.
- **Correction** : un jour n'est « non relevé » que si « non distribué » vaut 0 et qu'il a des Agents non mesurés (le cas du 30/11 d'origine : 384 non mesurés, 0 non distribué). La règle ne retire plus aucun appel d'une cause : seuls les jours de liste lue (`listDays`, `listQueued`) changent. Chaque colonne fait donc toujours son Total, et la part de la période ne peut plus être sous celle du jour.
- Sur l'historique de l'API (4 semaines jusqu'à W48, W48, W49), le seul jour concerné par l'ancienne règle était le 1/12 ; les jours du 9 au 17/11 ont `listDays = 0` (liste pas encore gardée), inchangés.
- **Preuve** (API de prod, `fate.<plateforme>.queueCauses`, sous-lignes « dont » comprises dans la somme brute, comptées une fois à l'écran dans « Agent libre, client resté en file ») :

| Période | Plateforme | Somme des causes / Mis en file | Somme des perdus / Perdus | Non distribués |
|---|---|---|---|---|
| Semaine du 30/11 (30/11 → 1/12) | Voxnode | 1 025 + 585 + 204 + 901 + 12 + 1 = **2 728** / 2 728 | 25 + 48 + 25 + 138 + 9 + 0 = **245** / 245 | 901 (≥ 483 du 1/12) |
| Semaine du 30/11 | Notre serveur | 4 071 + 862 + 653 + 332 + 109 + 155 = **6 182** / 6 182 | 164 + 92 + 55 + 12 + 4 + 25 = **352** / 352 | 14 |
| 1/12 (jour) | Voxnode | 506 + 249 + 110 + 483 + 6 + 1 = **1 355** / 1 355 | 121 / 121 | 483 |
| 1/12 (jour) | Notre serveur | **3 042** / 3 042 | 174 / 174 | 5 |
| 30/11 (jour) | Voxnode | 519 + 336 + 94 + 418 + 6 + 0 = **1 373** / 1 373 | 124 / 124 | 418 |
| 4 semaines (2/11 → 29/11) | Voxnode | **19 491** / 19 491 | 1 644 / 1 644 | 4 245 |
| 4 semaines | Notre serveur | **45 798** / 45 798 | 1 784 / 1 784 | 4 |

  Capture relue en pleine résolution (`/service?period=week&week=2026-W49`, bloc Appels mis en file) : Voxnode 2 728 / 245, parts 37,6 + 21,4 + 7,5 + 33,0 + 0,4 + < 0,1 % ; Notre serveur 6 182 / 352.

### 2. Notre serveur avant le 3/11 : « — » et non 0 : corrigé
- La date n'est ni dans l'API (`coverage.server.withCalls = 0`, comme un vrai 0) ni dans le code de voxnode118 : elle vient des données. `calls.platform` est vide jusqu'au 2/11 (tous les appels comptés chez Voxnode), `selfhosted` depuis le 3/11 (73 appels, puis 818 le 4/11) ; seuls quelques appels de test les 19, 20 et 24/10 (p118). Constante `SERVER_SINCE = '2026-11-03'`, commentée.
- Rangée Notre serveur de Le service, Jour par jour, Semaine par semaine, cases de la grille (vue Semaine) et note du bloc Demi-heure par demi-heure : « — » et l'infobulle « Notre serveur n'est pas mesuré avant le 3/11 ». Une période comparée d'avant le 3/11 n'a pas de valeur comparée (plus de « 0 »). Le Total (tout le centre) est inchangé.
- Autres débuts de mesure : pertes de Voxnode (9/11) et liste de Voxnode (18/11, `VOXNODE_LIST_SINCE` de voxnode118) viennent déjà de l'API (`lossMeasured`, `listDays`) et s'affichent déjà « — » / « pertes non mesurées » : rien à ajouter.
- Navigation vers ces jours : laissée telle quelle (question pour le propriétaire).
- Le chiffre « 761 » de la relecture n'a pas été retrouvé (p118 : 3 462 appels le 16/10, tous sans plateforme) ; sans effet sur la correction.

### 3. Rejetés › Fin de l'assignation : déjà correct, pas de changement
- `endTxt` écrit l'heure seule pour le jour affiché et « 17 oct. 23:24 » sinon (vérifié sur capture du 19/10 : « 17 oct. 23:24 » pour une fin de la veille, « 02:23 » pour une fin du jour même). La base de dev s'arrête au 19/10 : le cas « 30 nov. 05:07 » sur le 1/12 ne peut pas y être rejoué. Le format `ended_at` (« Y-m-d H:i », heure de Paris) est celui que la fonction attend.

### 4. Demi-heure par demi-heure, vue Semaine : corrigé
- Plus de colonne pour les jours à venir ni pour aujourd'hui avant sa première demi-heure. Moins de six jours : la carte garde la largeur d'une semaine pleine (576 px de colonnes), les colonnes s'élargissent (96 px au moins). Capture : Lun 30, Mar 1 seulement, colonnes larges.

### 5. Aujourd'hui avant l'ouverture : corrigé
- Le bloc Appels rejetés reste affiché : « Rejets comptés de 08:00 à 20:00 : aucun avant l'ouverture. Dernier rejet enregistré : … » (lu en base, `disabled_calls`). Le lien vers hier dit la date (« Mardi 1er décembre › »).
- **Non fait** : compter « les rejets de la nuit ». L'analyse des rejets (`RejectedCallAnalyzer`) ne compte que de 08:00 à 20:00, hors dimanche, sur toutes les vues : les compter la nuit change la définition du bloc. Question pour le propriétaire.

## Live et Service

### 6. Heure d'ouverture : corrigé
- Une seule source : le réglage `settings.opening_hours` (le même que Live, « 07:59 – 20:00 »). `PilotageController::index` le passe à la page ; Service écrit « ouverture à 07:59 ». La grille reste en demi-heures (08:00). La plage des rejets (« de 08:00 à 20:00 ») est la règle de l'analyse, pas l'heure d'ouverture : inchangée.

### 7. États simulés de Live : corrigé
- Fenêtre d'agent fictif : la journée type (08:58 → 17:55) est recalculée au moment de l'état et finit avant l'heure qui contient « maintenant − 45 min » : aucune heure « partiel », quelle que soit l'heure de relecture (vérifié à 02:10 : la journée est resserrée sur 00:00–00:59 ; c'est le seul moyen d'être avant l'heure courante la nuit). Heure par heure calculée sur les appels de l'agent (64). Sources des appels : les vrais noms de la base (`colors.source`), avec leur couleur.
- Nouveaux états `agents-simules` (9 agents : 3 en appel dont un forcé, 2 libres, pause et déjeuner, non joignable, hors ligne ; chiffres et totaux cohérents) et `appels-simules` (8 appels : accueil, attente forcée, en attente d'un agent, avec un agent, transferts, sur les deux plateformes). Rien n'est écrit : valeurs locales, relecture suspendue (`frozen`).

## Dashboard

### 8. CA / appel : corrigé
- Infobulle : « CA divisé par le nombre d'appels (tous les appels, comme la colonne Appels) ». Le glossaire disait déjà « CA / appels » : pas de changement.

### 9. Affichages par source › Appels : corrigé
- En-tête « Appels ≥ 10 s » ; la fenêtre d'une source reprend les mêmes colonnes (`SOURCE_COLS`).

### 10. Marques : liens vers la fiche : corrigé
- `brandDistribution` renvoie l'id de la fiche de chaque marque (les appels ne gardent que le nom ; un nom porté par plusieurs fiches, Amazon : 3, prend celle dont le numéro est le plus appelé sous ce nom sur la période, à défaut la fiche active de plus petit id). Octobre : 404 marques, 2 sans fiche.
- Tableau : nom en vrai lien (`/brands/{id}/edit`, ⌘-clic : nouvel onglet), rangée cliquable (`r-link`, curseur main, survol) ; sans fiche : rangée simple. Mosaïque (`kit/Treemap`) : une case avec `href` est un vrai lien, curseur main, survol plus marqué. Il n'existe pas de rangée « Sans marque » dans ce tableau (les appels sans marque ne sont pas listés).

### 11. Légende de la mosaïque : corrigé
- Niveaux calculés au centime (la précision affichée) ; bornes sans chevauchement : « ≤ 4,22 € », « 4,23 € – 4,88 € », « 4,89 € – 5,22 € », « 5,23 € – 5,67 € », « ≥ 5,68 € » (octobre, capture relue ; Vinted 5,68 € est bien au niveau le plus foncé). Un niveau vide n'est pas dans la légende.

### 12. `/?month=2026-10` : corrigé
- `/` et `/dashboard-full` gardent la requête dans la redirection. Vérifié : `/?month=2026-10` ouvre « Octobre 2026 ».

## Qualité

### 13. Pertes « 0,8 % » et gigues répétées : vraie mesure en prod, données de dev synthétiques : pas de changement
- voxnode118 (`Agent/PhoneController::call_quality`) écrit `loss_pct = round(100 × perdus / (reçus + perdus), 2)` à partir des paquets envoyés par le softphone, `null` sans paquet ; aucune valeur par défaut. La gigue affichée est `jitter_max_ms` reçue telle quelle.
- Base de dev (38 325 lignes, 1/10 → 19/10 ; table absente de p118) : seulement **10 valeurs** distinctes de `loss_pct` (0,10 / 0,40 / 1,20 / 2,50 / 0,80 / 6 / 7 / 8 / 9 / 10), chacune liée à une tranche de score (0,10 → 4,3–4,4 ; 0,80 → tous les dégradés de 2,2 à 3,0 : 838 sur 1 264). Les lignes datent d'avant la création de la table (migration du 24/10). Ce sont des données de test générées, pas des mesures ; en prod, la valeur suit les paquets de chaque appel. « — » est déjà affiché quand `loss_pct` est vide.

### 14. Agents avec le plus de dégradés : corrigé
- Carte ajustée au tableau (Dégradés à 170 px, juste après Mesurés ; les trois premières colonnes restent alignées sur Par plateforme). Lien « Tous les agents › » vers la fenêtre des appels dégradés existante.

## Contrôles
- `php -l` : PilotageController, DashboardController, routes/web.php : sans erreur.
- `npm run ui:check -- / /service '/service?date=2026-10-16' '/service?period=week' /live /quality '/dashboard?month=2026-10'` : aucun ✗ (un délai dépassé sur `/service?period=week` au premier passage, pendant que d'autres agents capturaient ; relancé seul : ✓).
- Captures 1440 clair relues en pleine résolution : Service aujourd'hui (avant l'ouverture), 16/10 (Le service), semaine du 30/11 (Appels mis en file, grille), 19/10 (Rejetés), Dashboard octobre (mosaïque), Qualité octobre (Agents), Live (agents-simules, appels-simules, fenetre-agent-fictif). Captures supprimées après lecture.

## Questions pour le propriétaire
- Rejets de la nuit : les compter (changer la plage 08:00–20:00 de l'analyse) ou non ?
- Navigation de Service vers les jours d'avant les mesures (3/11, 9/11, 18/11) : la laisser ?
- Couleurs des écarts et couleurs des sources en base (Mehdi et Mehdi 2) : non touchées.
