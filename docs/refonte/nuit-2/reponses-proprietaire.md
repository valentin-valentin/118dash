# Réponses du propriétaire : décisions 9, 10, 11 et 14 appliquées (02/12)

## 9. Marques demandées, pile « Sans numéro »
- **Action reprise** : le dossier n'a pas de bouton ChatGPT. La recherche ChatGPT est faite par voxnode118 (table `brand_number_searches`) ; 118dash ne fait que la lire. Le seul bouton de recherche du dossier est **Google** (`g`, en-tête « Numéros trouvés »). ↵ lance donc cette action.
- `BrandRequests.vue` : en pile 6, le bouton principal devient « Chercher le numéro sur Google ↵ » ; ↵ en état L lance `google()`. Les piles 4 et 5 gardent « Créer la marque ↵ ».
- **Créer une fiche sans numéro** : bouton secondaire « Créer » et touche `c`, déjà présents et actifs dans toutes les piles. Pas de ⇧↵ : Maj sert déjà aux déplacements (Maj J/K, Maj ↑↓, Maj ←→), et `c` est déjà « créer la marque » dans § 8.3. L'infobulle du bouton dit « Créer la marque sans numéro (c) » en pile 6.
- Aide clavier (`KEYS`) : « ↵ : associer, ouvrir le formulaire ; en Sans numéro, chercher sur Google ». Tableau § 8.3 de `docs/refonte/marques/plan.md` mis à jour (lignes Entrée et `c`).
- Changement de pile : inchangé. Une demande change de pile quand voxnode118 écrit un numéro dans `brand_number_searches` (pile 5).
- Nouvel état déclaré : `sans-numero`.

## 10. Vérifier les transferts, « Médiane sous N s »
- Le réglage existait déjà : `SelectField` dans les outils du bloc, `threshold` dans l'adresse (`useFilters`) et envoyé au serveur. Le retour automatique « À vérifier » est calculé par le serveur avec ce seuil (`BrandCheckController`, `$stillShort`).
- Choix ramenés à **30 / 60 / 90 / 120 s** (60 par défaut). Libellé toujours « Médiane sous N s » (120 s ne devient plus « 2 min »). Un ancien seuil venu de l'adresse reste proposé.
- Infobulles : le choix, et l'en-tête « Vérifiée le », donnent le seuil en secondes. Glossaire : entrée « Durée réelle d'un transfert » complétée.
- Vérification sur la base de dev (90 jours, 3 mesurés au moins) : 30 s → 4 marques, 60 s → 18, 90 s → 34, 120 s → 64.
- Nouvel état déclaré : `seuil-120`.

## 11. Service, « Rejets de la nuit »
- `RejectedCallAnalyzer::dedupedCalls` reçoit une plage : `'day'` (par défaut, même code et mêmes résultats qu'avant), `'night'` (de 20:00 à 08:00, tous les jours) et `'all'` (pour la vérification). La réunion des répétitions et les raisons ne dépendent pas de la plage.
- `RejectedCallController@service` renvoie `night: { cur, prev }` (`nightSummary`) : de la veille 20:00 à 08:00 pour chaque jour de la période. Chaque nuit est rangée au jour où elle finit. Le dernier jour est coupé à `until` si `until` est avant 08:00 : aujourd'hui avant l'ouverture, on voit la nuit en cours. La période comparée suit le même découpage.
- `Service.vue` : bloc « Rejets de la nuit » sous « Appels rejetés », avec la grille du bloc (`rjGrid`) : Rejetés, Connu / Nouveau, raisons, écarts. En vue Jour, une rangée (« Jeu 15 → 16 ») comparée à la même nuit de la semaine précédente. En Semaine et 4 semaines, un Total et une rangée par nuit, chacune comparée à la même nuit S-1 ; un clic ouvre le jour. S'il n'y a aucun rejet, une note. Chargement : squelette. Erreur : le message du bloc au-dessus (même requête). Les filtres Source, Company et Provider s'appliquent.
- **Preuve** (base de dev, lecture seule) : nuit et jour additionnés = tous les rejets réunis de la veille 20:00 à ce jour 20:00.

  | Jour | Nuit | Jour (bloc Rejetés) | Somme | Tout, veille 20:00 → 20:00 | Lignes brutes nuit + jour = total |
  |---|---|---|---|---|---|
  | 16/10/2026 | 46 | 126 | 172 | 172 | 72 + 237 = 309 |
  | 13/10/2026 | 65 | 195 | 260 | 260 | 131 + 361 = 492 |
  | 17/10/2026 | 53 | 84 | 137 | 137 | 98 + 158 = 256 |

  Semaine 42 : 9 + 65 + 57 + 58 + 46 + 53 + 26 = 314 (Total affiché).
- Glossaire : entrée « Bloc Rejets de la nuit de Service ».
- Nouveaux états déclarés : `nuit-vide`, `nuit-en-cours`.
- **Point ouvert** : le dimanche de 08:00 à 20:00 n'est compté ni par le jour (règle conservée) ni par la nuit. Faut-il l'afficher quelque part ?

## 14. Serveur SIP, stockage
- Infobulle de « Enregistrements d'appels » : « Les enregistrements partent dans le cloud. Ici : ce qui reste sur le serveur, doit rester proche de 0 ».
- « 180 jours » venait de **118dash** (`config/services.php`, `sip_api.info.retention`, écrit en dur), pas de l'API. J'ai retiré du bloc Conservation les lignes « Enregistrements avec un agent : 180 jours » et « Enregistrements des transferts : 60 jours », la mention « purge chaque jour à 03:30 », et les clés correspondantes de la configuration. Il reste « Appelants en liste noire : enregistrements gardés, jamais purgés » et « Mesures du réseau des agents : 120 jours ».
- « le plus ancien du … » vient de l'API (`data_usage.recordings.oldest_recording`) : laissé tel quel.
- Aucun seuil d'alerte ajouté.

## Preuves
- `php -l` sans erreur : les deux contrôleurs, l'analyseur et `config/services.php`.
- `npm run ui:check -- /brands/requests /brands/transfer-check /service '/service?date=2026-10-16' '/service?period=week' /sip-server/settings` : aucun ✗, états compris. Même résultat pour `/sip-server/settings?vue=serveur`.
- Captures 1440 en clair relues en pleine résolution : `sans-numero`, `seuil-120`, Service jour du 16/10 et semaine 42, Serveur SIP vue Serveur. Captures supprimées ensuite.

**Correction du coordinateur (14) :** les durées de conservation (180 j avec un agent, 60 j pour les transferts, purge à 03:30) sont remises dans le bloc Conservation. Ce sont des faits du programme de téléphonie. Le propriétaire a seulement confirmé que les enregistrements partent dans le cloud ; il n'a pas demandé de retirer ces durées. Seule l'infobulle du stockage change.

**Point ouvert (11) :** le dimanche de 08:00 à 20:00, les rejets ne sont comptés ni dans le jour (service fermé) ni dans la nuit.

## 6. Une seule fiche d'appel (02/12)
- **Fiche unique** : la fenêtre d'À vérifier est maintenant `components/calls/CallSheet.vue`, comme Appels, Liste noire et Qualité. L'ancienne fenêtre (cas, déroulé partiel, appelant, historique) et sa route `/data/calls-to-review/{id}` (`CallReviewController::detail`) sont supprimées.
- **Section « Cas » en tête** de la fiche, juste sous le titre, dès que l'appel a un cas : signalé, raccroché, liste noire, transféré au 1er appel, rappel sous 48 h, audio. Chaque cas a son libellé court (le libellé entier et la définition en infobulle), son motif en clair (`lib/motifs.js`) et ses faits : durée du transfert (1er appel), appel précédent pour la même marque dans les 48 h avec ▶ et lien vers sa fiche (rappel), niveau et score (audio). Puis « L'agent ce jour-là » (chaque cas rapporté aux décrochés ou aux mesurés), et les liens « Ses appels à vérifier ce jour » et « Ses alertes ce jour ».
- **Une seule source** : `app/Support/CallCases.php` (conditions SQL, colonnes facultatives de voxnode118, liste des cas, faits de la fiche). `CallReviewController` (liste, compteurs, classement) et `CallController::detail` (clé `review`, et les cas de chaque appel de « Appels de ce numéro ») l'appellent ; pas de copie. Côté navigateur, libellés et motifs : `resources/js/lib/cases.js`, partagé par la page et la fiche.
- **Visible partout** : depuis Appels, la Liste noire, un lien `?appel=` ou À vérifier, la section apparaît si l'appel a un cas.
- **Rien de perdu** : ‹ › (J / K) dans la liste d'À vérifier, Écouter, Copier le lien et Ouvrir dans Appels restent dans les actions de la fenêtre d'À vérifier ; la coche « Écouté sur ce poste » y est aussi, et une écoute lancée depuis la fiche compte (le ▶ de la fiche signale l'écoute). Le lecteur garde le cas en cours d'écoute dans son sous-titre (« Raccroché · y a personne »). Liste et fiche utilisent les mêmes clés d'enregistrement (`id-agent`) : un même enregistrement lancé de l'une ou de l'autre se met en pause. L'historique de l'appelant garde ses cas : colonne « Cas » dans « Appels de ce numéro » quand un de ces appels en a.
- **Une seule mise en forme** : titre et sous-titre de toutes les fiches viennent de `sheetHead` (`lib/calls.js`) : « numéro, date et heure » puis « marque · agent · n° » (marque ou agent absents : omis, « — » dans les faits). Déroulé, « Raccroché par », faits : la forme de CallSheet.
- **Doublons retirés** dans la fiche : « · raccroché par l'agent » après le résultat, et les lignes Raccroché, Signalé, Transféré contre la suggestion, Rappel transféré de « Remarques de l'agent » (elles sont dans « Cas ») ; le Score de « Qualité audio » quand l'audio est un cas (il est dans « Cas »).
- Libellés de la fiche passés de 124 à 150 px, pour « Transféré au 1er appel » sur une ligne.
- États déclarés : `fiche-cas` (Appels) ; `fenetre`, `fenetre-ecoute`, `fenetre-chargement`, `fenetre-erreur`, `fenetre-introuvable`, `fenetre-inscrire`, `fenetre-lien-copie` (À vérifier, sur la fiche commune).

## 12. Raccrochés : une seule source, l'appel (02/12)
- Alertes agents lit maintenant les raccrochés sur l'appel : `calls.phone_agent_hangup = 1`, hors appels de test, jour de Paris sur `called_at`, la condition d'À vérifier (`CallCases::condition('hangup')`). Une alerte par appel, avec son motif (`phone_agent_hangup_reason`) et le lien « Voir l'appel ». Compte, classement, liste, fenêtre d'un agent (jour par jour et déroulé) et comparaison S-1 / J-7 en sortent.
- L'événement `agent_hangup` du journal de présence ne sert plus qu'à l'heure exacte et à la durée écoulée, quand il est relié à l'appel ; sinon l'heure est le début de l'appel et la durée celle avec l'agent. La comparaison coupée « à la même heure » se fait sur le début de l'appel, comme À vérifier.
- Raccroché est relevé sur toute période, y compris celles de l'ancien journal (avant : « — », pas relevé).
- Infobulle « les raccrochés de chaque appel sont dans À vérifier » retirée. Détail d'une alerte : « Après 5 min 12 d'appel · raison : « … » », ou la raison seule.
- Glossaire de l'assistant mis à jour (Alertes agents, et fiche d'un appel dans À vérifier).
- Écart restant, voulu : Alertes agents exclut par défaut le centre « Test » (comptes dont le prénom est « Test », ex. prepose998), À vérifier non. Effet sur la base de dev : semaine 40 (la S-1 de la semaine 41), 118 contre 120 (2 raccrochés de prepose998). Les périodes demandées tombent juste.

## Preuves (6 et 12)
- `php -l` sans erreur : `AgentAlertController`, `CallController`, `CallReviewController`, `app/Support/CallCases.php`.
- SQL (base de dev, lecture seule) : `SUM(phone_agent_hangup = 1)` hors tests = 26 le 12/10, 22 le 05/10, 157 la semaine 41. Les deux contrôleurs donnent : 12/10 Alertes agents 26 (J-7 22), À vérifier 26 (22) ; semaine 41 Alertes agents 157, À vérifier 157. Liste et somme du classement d'Alertes agents : 26 et 157.
- `npm run ui:check -- /calls '/calls?appel=1785235' /calls-to-review /agent-alerts /blacklists`, plus `/calls?period=day&date=2026-10-19`, `/calls-to-review?period=day&date=2026-10-12` et `/agent-alerts?date=2026-10-12` (jours passés : tous les états, dont la fiche avec cas) : aucun ✗.
- `node tests/e2e/liens.mjs` : « Tout est bon ».
- Captures 1440 clair et 390 de la fiche avec cas (À vérifier, Appels `fiche-cas`) et sans cas (Appels), relues en pleine résolution, puis supprimées. Corrigé après lecture : les faits de « Cas » prennent la largeur des deux colonnes (« L'agent ce jour-là » tenait sur deux lignes).
