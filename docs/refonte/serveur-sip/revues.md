# Serveur SIP : revues

## Revue du plan, tour 1

**Qui** : trois agents neufs, sans mon raisonnement : utilisateur (pilote du centre d'appels), designer produit, analyste (code et données, en lecture seule). voxnode118 non consulté (consigne de la nuit) : ses points vont au §9 du plan.
**Résultat** : 5 bloquantes, 28 importantes, 15 mineures. **Toutes acceptées**, sauf A9 (acceptée en partie) et une partie de O4 (la confirmation en fenêtre pour les listes). Vérifications refaites par moi sur les données (copie p118, lecture seule) : fuseau (A3), dates du §3.10, mesures sur des jours de Paris complets, requête de A16.

### Utilisateur
| # | Classe | Décision | Ce qui change dans plan.md / raison |
|---|---|---|---|
| O1 | importante | Acceptée | État de Voxnode « Ne répond plus » (`.ui-neg`, `voxnode_health.down_since`, règle de Live 1 min) avec en `.d` « désactivation automatique dans 1 min » ou « coupée » ; point d'alerte et ligne d'alerte de la vue Trafic (§6.1, §6.3 bloc 1). Seul l'état présent, pas l'historique. |
| O2 | importante | Acceptée | Fait « Ligne vers les marques : Joignable / Injoignable depuis 14:02 » dans le bloc Transferts, source `health.data.trunks['voxnode-trunk']` comme Live ; `.d` brut quand le réglage et l'état de la ligne divergent. Live dit que les transferts partent déjà au service interne quand la ligne est injoignable : question 17 ajoutée (à quoi sert alors le réglage). |
| O3 | importante | Acceptée | Mesure « appels reçus chez nous » retirée. Remplacée par la part des **attributions** des fournisseurs routables vers notre serveur (`routing_logs`, même objet que le réglage), « aujourd'hui (J-7) · 7 derniers jours (S-1) », affichée seulement si la question 18 confirme la définition et après contrôle sur la base de prod (ni p118 ni la base de dev n'ont de `routing_logs` récents : la dev s'arrête au 19/10). |
| O4 | importante | Acceptée en partie | Listes dans la grammaire du §6.2 : « Modifier », saisie libre (glisser, monter, descendre, retirer, ajouter), un seul PUT de la liste entière. **Rejeté** : la fenêtre de confirmation en plus. Raison : D12 réserve `ConfirmDialog` aux écritures qui déplacent des appels ; un ordre de sons n'en déplace aucun et se corrige par une nouvelle saisie. La relecture avant → après est dans le pied de la saisie, juste au-dessus d'« Enregistrer ». |
| O5 | importante | Acceptée | Durée totale dans le sous-titre de chaque liste (« 2 sons · 0:42 ») ; fait « Avant la file : 3 min 12 à 3 min 42 · introduction 0:42 comprise » dans Attente forcée, si l'introduction n'est pas vide et si la question 3 confirme que l'attente commence après l'introduction. |
| O6 | importante | Acceptée | Infobulle de « Réactivation automatique » ; phrase dans la confirmation « Désactiver Voxnode » ; `.d` « à réactiver à la main » dans Plateformes. |
| O7 | importante | Acceptée | Question 11 élargie (dernier appel par IP) ; colonne « Dernier appel » et phrase dans la confirmation de retrait si la source existe. |
| O8 | importante | Acceptée, sous condition | Lien « Appels refusés hors horaires, dans Service › » si ces refus sont enregistrés et filtrables (question 20 ajoutée) : l'appel est refusé sans décrocher, et le bloc Rejetés de Service porte sur les numéros inactifs, sans motif « hors horaires » (lu dans `Service.vue`). Sinon pas de lien ; le §2 ne l'annonce plus sans condition. |
| O9 | mineure | Acceptée | Les quatre faits (agent IA, message non joué, marque notée sur l'appel, la marque voit le numéro) dans les confirmations des transferts. |
| O10 | mineure | Acceptée | « détail calculé à 03:10 » en `.d` de Disque des enregistrements. « enregistrements publics » : non repris tant que la question 7 n'en donne pas le sens (terme non défini) ; décision écrite au §6.8. |
| O11 | mineure | Acceptée | `{selfhosted_percent}` lu dans les deux confirmations. |
| O12 | mineure | Acceptée | « Notre serveur » partout pour la plateforme ; infobulle « Le serveur SIP de cette page (sip.118.ae) » ; titre « Serveur SIP » = nom de l'outil au menu. À écrire dans conventions.md (demande 9). |
| O13 | mineure | Acceptée | « Sons inutilisés » (sous-titre « dans aucune liste ») ; « Monter » / « Descendre » + glisser, en saisie seulement. |
| O14 | mineure | Acceptée | Agent IA dans Accueil, entre Audio d'attente et Transfert. |
| O15 | mineure | Acceptée (par D10) | L'attente forcée et ses exceptions sont deux blocs, une écriture chacun : plus d'état à moitié appliqué. |

### Designer
| # | Classe | Décision | Ce qui change / raison |
|---|---|---|---|
| D1 | bloquante | Acceptée | Voir O4. En lecture : # \| Son \| Durée \| écouter, rien d'autre. Une écriture par liste. |
| D2 | bloquante | Acceptée | §6.2 réécrit en une seule règle, citée et justifiée face à architecture.md (aucun réglage de production n'est « simple » ; la bascule au clic était la friction 2). Dans une fenêtre (IP, son) : confirmation dans le contenu, jamais de seconde fenêtre (Liste noire D2, Superviseur §4). Garde « modifications non enregistrées » demandée au kit (demande 10) ; exception à inscrire dans conventions.md (demande 9). |
| D3 | bloquante | Acceptée | Ligne d'alerte `.ui-neg` sous la rangée des vues, qui nomme le problème et y mène, à toutes les largeurs ; `aria-label` sur le point ; états `alerte-autre-vue` et `alerte-vue-hors-ecran` (390 px). |
| D4 | importante | Acceptée | Les boutons nomment l'objet (« Désactiver Voxnode… »), le bouton de confirmation aussi ; focus sur Annuler en `danger` (demande 10 : `ConfirmDialog` ne le fait pas aujourd'hui, vérifié dans le fichier). |
| D5 | importante | Acceptée | Relecture continue pendant la saisie, champs du bloc figés ; suspendue seulement pendant l'envoi ; relecture immédiate sans cache après chaque écriture ; état « Désactivation… » sur la rangée jusqu'au nouvel état. |
| D6 | importante | Acceptée | Rôle « Faits » du kit (`.ui-facts` ou `FactList`), libellé `max-content` aligné dans une vue, au-dessus sur téléphone ; demande 4. Vérifié : `dl.facts` est copié localement dans 7 pages, absent de theme.css. |
| D7 | importante | Acceptée | Composant Sous-vues unifié ; sinon le gabarit de Numéros tel quel, inscrit comme choix du rôle ; pas de repli local. |
| D8 | importante | Acceptée | Règle écrite (§6.2 point 4) : la plus récente des clés du bloc, segment absent sans source, jamais « — » dans un sous-titre. « Depuis » : une source par état (voir A11). |
| D9 | importante | Acceptée | Mesure dans la rangée du réglage, en `.ui-muted` après « · », absente en saisie (part des attributions, appels sans attente forcée). |
| D10 | importante | Acceptée | « Attente forcée » (welcome, serveur SIP) et « Exceptions à l'attente forcée » (prioritaires + opérateurs, settings) séparés : un bloc = une source = une écriture (§6.2 point 16). Choix plutôt que l'état d'échec partiel : plus simple et sans état à moitié appliqué. |
| D11 | importante | Acceptée | Trafic : Plateformes, Transferts, puis une carte « Répartition » (part, retour après panne, automatismes Voxnode : une source). Agent IA dans Accueil. « Pauses et modes » en une carte dans Agents. |
| D12 | importante | Acceptée | Relecture avant → après dans le pied de toute saisie ; `ConfirmDialog` seulement pour ce qui déplace des appels, liste écrite au §6.2 point 7 (j'y ajoute l'agent IA, qui envoie des appels à l'IA). |
| D13 | importante | Acceptée | États ajoutés : `bascule-en-cours`, `ajout-ip-doublon`, `refus-api`, `conflit` dans chaque vue qui écrit, `modifier-indisponible` avec raison écrite. Ajout de son : se fait depuis la saisie de la liste, donc jamais pendant une saisie ailleurs. Les actions de panne restent possibles pendant une saisie ailleurs. |
| D14 | mineure | Acceptée | Tableau Réglage \| Avant \| Après dans le slot de `ConfirmDialog` et dans le pied de la saisie. |
| D15 | mineure | Acceptée | Valeurs lues ; « 3 min 30 » et « 20 s » ne sont pas des réglages : question 16 (source). |
| D16 | mineure | Acceptée | Plus de ligne Total ni de colonne Numéros ; le compte va dans le sous-titre, si la question 6 donne une source juste (voir A6). |
| D17 | mineure | Acceptée | Demande 1 : alertes de Live « dans Serveur SIP › Trafic » avec lien direct `?vue=trafic`. |

### Analyste
| # | Classe | Décision | Ce qui change / raison |
|---|---|---|---|
| A1 | bloquante | Acceptée | Bloc « Sons inutilisés » et Supprimer seulement si `sounds`, `welcome` et `playlist` sont ok dans la même lecture ; relecture sans cache avant le DELETE ; 409 dans `deleteSound()` tant que la question 10 n'est pas répondue. |
| A2 | bloquante | Acceptée | Exceptions écrites (§6.2 point 11) : `wait_min` + `wait_max` ensemble ; `opening_hours`, `forced_wait_by_carrier`, chaque liste en entier ; contrôle de conflit sur l'objet entier. |
| A3 | importante | Acceptée, vérifiée | `NOW() - UTC_TIMESTAMP()` = 4 h sur la copie. Dates du §3.10 corrigées en heure de Paris (part 16/11 10:12, etc.) ; lecture en `UNIX_TIMESTAMP` ; mesures refaites sur 7 jours de Paris complets (23/11-29/11 : 68,9 % ; S-1 69,6 % ; sans attente 17,1 % / 16,1 %). |
| A4 | importante | Acceptée | Phrase « la part réglée s'applique bien » retirée ; mesure des appels retirée, remplacée par celle des attributions (question 18) ; part en ce moment selon la règle de Live (0 % / 100 %) à côté de la part réglée. |
| A5 | importante | Acceptée | Inférence « ce sont des rappels » retirée ; questions sur `blacklist_id` et sur `forced_wait` des appels Voxnode ; plateforme dite dans le sous-titre après réponse. |
| A6 | importante | Acceptée | Plus de « en ce moment » ni de Total ; `current_endpoint` décrit comme dernier routage ; endpoint `free` et source du régulateur dans la question 6. |
| A7 | importante | Acceptée | Voir D5 ; avertissement « Modifié par quelqu'un d'autre » dès la relecture, pas seulement à Enregistrer. |
| A8 | importante | Acceptée | `?fresh=1&bloc=…` (Cache::forget), seulement à Enregistrer, avant une suppression de son et après une écriture. |
| A9 | importante | Acceptée en partie | **Rejeté** : « impossible de réactiver Voxnode après une désactivation automatique ». Raison : la désactivation automatique écrit `voxnode_manual_off = true` (Live lit `s.voxnode_manual_off && vh.auto_disabled_at`, `Live.vue:260`), donc « Activer » envoie bien un changement. **Accepté** : désactiver Voxnode quand notre serveur est en panne : confirmation danger qui le dit en première phrase, et question 13 élargie. Pas de blocage : ce serait une règle inventée. |
| A10 | importante | Acceptée | Borne /8 retirée ; contrôle dans le contrôleur qu'aucune plage ne contient une IP de `FORBIDDEN_IPS` ; plage maximale et seuil « danger » : question 19, pas de règle d'ici là. |
| A11 | importante | Acceptée | Source de « Depuis » écrite pour chaque état (tableau du §6.3 bloc 1) ; « — » sans source ; question 15 (début de panne de notre serveur). |
| A12 | importante | Acceptée | Résolue par la séparation (D10). |
| A13 | mineure | Acceptée | Texte dans la fenêtre d'ajout ; le fichier abandonné apparaît dans « Sons inutilisés ». |
| A14 | mineure | Acceptée | « garde ses heures pendant la saisie seulement » ; réouverture d'un jour enregistré fermé : heures du dernier jour ouvert qui le précède (rien de nouveau inventé). |
| A15 | mineure | Acceptée | `{selfhosted_percent}` ; référence `Live.vue:219`, « même texte, seuil adapté » (Live 20 s pour 5 s, ici 45 s pour 15 s). |
| A16 | mineure | Acceptée, faite | Requête : les 7 451 appels de notre serveur avec `forced_wait` de 1 à 149 s (17/11-30/11, p118) ont tous `duration_agent` = 0 et `queue_wait` = 0 : attente subie, le client raccroche. Écrit au §4 et dans la question 3. |

### Restant après le tour 1
- Bloquantes : 0. Importantes : 0 ouvertes côté plan ; plusieurs affichages restent conditionnés aux réponses de voxnode118 (questions 2, 3, 6, 11, 15, 17, 18, 20), écrits « seulement si », sans valeur inventée d'ici là.
- Tour 2 de revue (agents neufs) à lancer sur le plan révisé ; consultation de voxnode118 par le coordinateur.

## Prototype dans l'application (étapes 3 et 4, 01/12)

**Fait** : `pages/SipServer.vue` (composant Inertia `SipServer`), `lib/sipServer.js`, `SipServerController::data` (`GET /data/sip-settings`, une lecture, `?fresh=1&bloc[]=…`), `TelephonyController::read()`, contrôles d'IP dans `addIp` (IPv4/CIDR, refus d'une plage qui contient l'IP de Voxnode : `13.36.0.0/16` et `0.0.0.0/0` refusées, vérifié par tinker), faits fixes dans `config/services.php` (`sip_api.info`). Supprimés : `SipServerSettings.vue`, `SipSoundSequence.vue`, route `/data/telephony/carriers` et `TelephonyController::carriers` (plus aucun lecteur ; opérateurs lus dans `data`). Glossaire : section « Serveur SIP ». Aucune écriture réelle pendant les tests : tous les états sont simulés dans la page (`frozen`, copie des données), les confirmations ne sont qu'ouvertes.

**Décisions prises sur les réponses de voxnode118**
- R2 : colonne « Depuis » et « modifié le » lus dans `settings.updated_at` ; Voxnode « désactivé automatiquement » seulement si `updated_at(voxnode_manual_off)` est à moins de 2 min d'`auto_disabled_at` (R14 : `auto_disabled_at` reste après une réactivation à la main).
- R3 : « Appels sans attente forcée » **non affiché** : 0 mélange liste noire, appel récent, test, tirage à 0 et raccroché pendant l'accueil ; ce n'est pas une mesure du réglage. « Avant la file » affiché (l'attente commence après l'accueil). Sous-titre « sur notre serveur » (wait_min/max ne s'appliquent pas chez Voxnode).
- R5 : « N appels pris aujourd'hui » à côté du test IA (quand il est actif ou non nul).
- R6 : sous-titre de Plateformes = numéros attribués en ce moment (source du régulateur). En base de dev : 0 / 0 (base arrêtée au 19/10) ; en prod il doit valoir le « N chez nous sur M » du régulateur (à recouper, point ouvert 1).
- R7 : pas de seuil de 20 Go ; rouge = plus de 90 % utilisés, ou moins de 5 Go libres sur le disque système (Live). « enregistrements publics » : dit dans l'infobulle du cloud (« écoute par un lien à jeton »), pas dans le libellé.
- R12, R16 : conservation, 3 min 30, 20 s affichés comme faits, lus dans `config/services.php`.
- R13 : désactivations refusées par l'API grisées avec leur raison ; couper Voxnode pendant une panne : première phrase de la confirmation.
- R15 : « En panne depuis » = `health.last_ok_at`.
- R17 : `.d` « ligne injoignable : les transferts partent au service interne ».
- R18 : mesure des attributions implémentée (glossaire) ; infobulle sur le biais. Non vérifiable ici (base de dev sans `routing_logs` récents) : état `mesure-repartition` simulé pour la forme (point ouvert 2).
- R20 : pas de lien « refusés hors horaires ».
- R1 : « Bascule automatique en cas de panne » en lecture seule.

**Écarts au plan, avec raison**
- Relecture avant → après en **faits** (`.ui-facts`) plutôt qu'en petit tableau : un `ui-table` dans une carte à marge interne casserait les retraits communs (T12) ; même forme dans `ConfirmDialog` (`.boxed`).
- Horaires en saisie : `FormRow` par jour (interrupteur + deux heures) plutôt qu'un tableau de champs (lignes de base et hauteurs des tableaux, T7).
- Point d'alerte des vues : compteur rouge `.n.bad` de `.ui-views` (le kit n'a pas de point), `aria-label` qui nomme les problèmes.
- Page limitée à 1 120 px de large : page de fiches et de formulaires, les valeurs restent près de leurs libellés.
- Mesure « appels reçus chez nous » et colonne « Numéros » : retirées comme prévu.

**Contrôles**
- `npm run ui:check` sur les 6 adresses : premier passage 23 ✗ (colonnes « Son » des listes à des endroits différents : `table-layout: fixed` + mêmes largeurs ; « 0,0 % » pas gris ; rangées de hauteurs différentes à 390 px dans Stockage : détails déplacés de la colonne Espace vers la ligne `.d` sous Utilisé). Dernier passage : **0 ✗** sur les 6 vues, états compris.
- Relu en pleine résolution (1440 et 390, clair) : Trafic (normal, saisie, confirmation en panne), Accueil. Corrigé : date « modifié le » fausse (secondes converties deux fois : « 31 déc. » au lieu de « 1 nov. 14:22 ») ; libellés des faits sur 3 lignes (variable `--facts-lw` posée sur le `dl`, 264 px dans Trafic) ; téléphone : faits en `.stack` (libellé au-dessus).
- **Sombre non relu** : la page n'est pas dans `config/ui.php`, le thème sombre ne s'y applique pas encore (demande 1 ci-dessous).

### Demandes au coordinateur
1. `config/ui.php` : ajouter `'SipServer'` à `redesigned` ; puis relire les captures sombres.
2. Live : lien « Transferts chez nous » → `/sip-server/settings?vue=trafic`, bouton « Configuration » → « Serveur SIP », textes « dans Configuration » → « dans Serveur SIP › Trafic » (disque : `?vue=serveur`). Les anciennes ancres `#trafic`… sont déjà converties par la page.
3. Kit : `ConfirmDialog` avec focus sur « Annuler » quand `danger` ; `Notice` `closable` ; `DetailDialog` `guard` (la page les passe déjà) ; `FormRow` avec largeur de libellé réglable (140 px coupe « Part des nouveaux numéros chez nous » sur 2 lignes).
4. conventions.md : exception « réglage de production = Modifier, relecture, Enregistrer » ; « Notre serveur » = la plateforme, « Serveur SIP » = la page ; Service dit « Attente imposée », Live et cette page « Attente forcée » : à unifier.
- Relecture d'Accueil en saisie (état `saisie-exceptions-erreur`) : la raison « … en cours de modification » répétée sur 6 blocs faisait passer leurs titres sur 2 lignes. Corrigé : dans la même vue le bloc ouvert se voit, la raison passe en infobulle du bouton grisé ; écrite seulement quand le bloc en saisie est dans une autre vue. ui:check refait : 0 ✗.
- Une capture de Serveur montrait « Impossible de charger… Unexpected token '<' » : message « Broken pipe » du serveur PHP de l'outil de captures (`artisan serve`, sortie fermée) glissé dans la réponse ; artefact de l'outil, pas de la page (la même vue passe ui:check sans erreur).
- Captures complètes 1440/1280/390 × clair/sombre relancées dans r1 ; tuiles (`ui:tiles`) à faire sur ce dossier une fois `SipServer` dans `config/ui.php`.

## Page réelle, tour 1 (01/12)

**Qui** : quatre agents neufs sur les captures r1 : designer (D), designer neuf (N), utilisateur (O), analyste (A). **Résultat** : 6 bloquantes, 41 importantes, 20 mineures (beaucoup en double entre agents). Toutes traitées ci-dessous ; captures refaites dans `scratchpad/serveur-sip/r2` (tuiles `r2/tiles`), relues en pleine résolution (mesures en fin de section).

**Serveur des captures** : les ✗ de r1 venaient du serveur lancé par l'outil (`artisan serve`, sortie fermée : la ligne de journal de `server.php` échouait en « Broken pipe » et la Notice PHP s'imprimait dans la réponse). r2 est fait sur un serveur dont la sortie va dans un fichier (`php -S` + routeur du scratchpad, `UI_PORT=8765` passé à ui:check et ui:shots, scripts non modifiés). Ce routeur ajoute aussi `SipServer` au thème **pour la relecture seulement** : `config/ui.php` reste à modifier par le coordinateur (demande 1).

### Bloquantes
| # | Décision | Ce qui change / raison |
|---|---|---|
| D1, N1, O2, A6 | Corrigée | Captures refaites sur un serveur propre ; contrôle : aucune capture ne contient « Notice », toutes les captures à 390 font 780 px de large (mesures plus bas). Vue Serveur et Fournisseurs au téléphone relues. |
| D2, N2, O3 | Corrigée pour la relecture, demande 1 maintenue | Sombre capturé et relu (routeur de test) ; la page ne sera en sombre pour les utilisateurs qu'avec la ligne de `config/ui.php` (demande 1, condition de présentation). |
| O1 | Corrigée | Fenêtre « Désactiver Voxnode ? » quand notre serveur est en panne : le 1er paragraphe est **remplacé**, une seule issue (réponse 13 de voxnode118 : pendant la panne rien ne bouge, les nouveaux numéros vont toujours chez Voxnode ; à son retour, après N min de bon fonctionnement, ceux des fournisseurs routables arrivent chez nous), puis la phrase transferts + pas de réactivation. |

### Importantes
| # | Décision | Ce qui change / raison |
|---|---|---|
| D3, N11 | Corrigée | `load()` lit le texte puis le JSON : à l'écran « Impossible de charger les réglages du serveur SIP : erreur 500. », « … : réponse illisible du serveur. » ou « … : serveur injoignable. », avec « Réessayer » ; le détail (message du parseur, début de la réponse) va dans la console. États `erreur` et `erreur-illisible`. |
| D4, N4, O6 | Corrigée | Plus de colonne Action dans Plateformes : les deux boutons (« Désactiver notre serveur… », « Désactiver Voxnode… ») sont dans les outils du titre (P1), qui passent sur toute la largeur sous 900 px ; rien n'est coupé à 390. Action impossible : bouton grisé (raison en infobulle) **et** raison écrite en `.d` sous l'état de la plateforme (« désactivation impossible : Voxnode est désactivé », plan §6.2 point 8). |
| D5, N3 | Corrigée | Ligne `.d` rendue seulement si une rangée en a une (`pfHasD`) : rangées de 38 px dans l'état normal, comme les autres tableaux. |
| D6, N5, O13 | Corrigée | Une règle par page : **toutes les cartes à la largeur de la page**. Plateformes : `table-layout: fixed`, Plateforme 200 px, État 380 px, Depuis le reste ; colonne Depuis toujours là (« — » NIL sans source) : rien ne bouge en cas de panne. IP autorisées : IP 240 px, Action le reste. Horaires : en faits (`.ui-facts`, un jour par rangée, « 08:00 – 20:00 ») plutôt qu'en tableau de 3 colonnes : un tableau pleine largeur aurait rejeté les heures au bord droit ; les faits gardent la colonne des libellés de toute la page et la même forme qu'en saisie (FormRow par jour). L'écart avec notre serveur s'écrit dans la valeur du jour (« · notre serveur applique 09:00 – 20:00 », `.ui-neg`). |
| D7, N12 | Corrigée | Un gabarit pour les cinq tableaux de sons : # 52 px · Son 360 px · Durée 104 px · Envoyé le 150 px · Action (le reste), `table-layout: fixed`. « Envoyé le » est rempli dans les listes aussi (date du fichier, donnée utile, pas une colonne vide) ; « # » numérote aussi Sons inutilisés. Un seul en-tête « Action ». Noms de plus de 40 caractères coupés par « … », nom entier en infobulle. |
| D8, N13 | Corrigée | Liste vide : pas d'en-tête, une rangée de message de hauteur normale (38 px), au retrait des tableaux. |
| D9, N6 | Rejetée pour la page, demande 5 | Les deux retraits viennent du thème : `.ui-card.pad` = 16 px, `--edge-x` des tableaux = 20 px. Les unifier est une règle du thème, valable pour toutes les pages (T12 : aucun retrait propre à une page). Corrigé dans la page : colonne « # » en `td.l` (chiffre au retrait du tableau, plus à 38 px), message vide au retrait du tableau. |
| N7 | Corrigée | Une seule `--facts-lw` pour toute la page (280 px), en lecture et dans les relectures : les valeurs ne sautent plus d'une vue à l'autre. |
| D10, N10, O15 (rouge) | Corrigée | « Retirer… » et « Supprimer… » en `.ui-btn` neutre ; le rouge reste dans la ConfirmDialog (`.primary.danger`). |
| D11, N15 | Corrigée en partie, demande 3 | (b) mêmes libellés en lecture et en saisie (« Part des nouveaux numéros chez nous », « Retour après une panne de notre serveur », « Désactivation automatique de Voxnode », « Réactivation automatique de Voxnode ») ; (c) les deux délais sur la même verticale (interrupteur « après » identique, puis le champ), tous les champs numériques à 110 px ; (d) relecture sur la colonne de la page. **Reste (a)** : `FormRow` impose 140 px, ces libellés passent sur deux lignes en saisie ; le kit ne peut être modifié ici (demande 3 : largeur réglable, ou lecture de `--facts-lw`). Condition de présentation. |
| D12, N8 | Corrigée | Durées au format de Live partout : « 3 min 24 », « 20 min 13 », « 42 s » (sous-titres, colonne Durée, « Avant la file », lecteur, choix d'un son). HH:MM n'est plus utilisé que pour des heures. |
| O10 | Corrigée par D12, et en partie | « 03:59 » ne peut plus se lire comme une durée (plus aucune durée en m:ss). La date est déjà écrite quand ce n'est pas aujourd'hui (« 28 nov. 04:07 »). Ajouté : la durée écoulée en infobulle de la case (« il y a 4 min »). Rejeté : remplacer l'heure par la durée dans la colonne : la colonne s'appelle « Depuis » et l'heure est ce qu'on recoupe avec Live et les SMS. |
| D13, N9, O4, O5, A1 | Corrigée | « Dernière décision » est écrite à partir des champs du régulateur (`target`, `active_agents`, `on_selfhosted`) : « il y a 33 s · 0 agent visé chez nous sur 0 en ligne · 0 chez nous en ce moment », pluriels accordés, sans la part (déjà dans Trafic) ; le texte brut du régulateur est en infobulle. Le nombre de numéros n'y est plus : **une seule source par chiffre**, celle de Plateformes. Recoupement (A1) : sur ces captures, Plateformes lit la base de dev (arrêtée au 19/10 : 0 numéro attribué) alors que le régulateur lit la prod (« sur 11 ») ; en production les deux lisent la même base. Le recoupement sur la prod reste le point ouvert 1. |
| D14 | Corrigée | Liens vers Live au même endroit dans toute la vue : outils du titre (« Pauses, dans Live › », « Modes, dans Live › », comme « Journal du régulateur »). Agents forcés : 8 noms au plus (« … et 4 autres »), liste entière en infobulle ; état `modes-nombreux`. |
| O7, A3, A4 | Corrigée (mesure retirée) | La mesure des attributions n'est plus affichée ni calculée (`shareMeasure` retiré du contrôleur) : 40,6 % pour un réglage de 70 % n'est pas expliqué, et les fenêtres tronquées faussaient J-7 et S-1. Le plan l'autorise (« Sinon, pas de mesure »). Question 21 pour voxnode118 (ci-dessous). Glossaire mis à jour. |
| O8 | Corrigée | Sans fournisseur routable chez nous, la rangée de la part dit « · sans effet : aucun fournisseur n'est routable chez nous · Fournisseurs › » (`.ui-muted`, lien vers la vue). États `sans-fournisseur-routable` et `fournisseurs-routables` (la base de dev n'en a aucun : l'état normal montre la phrase). |
| O9 | Corrigée | Les états `confirmer-*` attendent `save()` (relecture puis ouverture de la ConfirmDialog) : la capture montre la fenêtre, plus l'envoi. |
| O11 | Corrigée | Sous-titre d'Horaires : l'état du jour en tête (« fermé · ouvre à 07:59 · appliqués par notre serveur · modifié … ») ; « notre serveur seulement · heure de Paris » dans l'infobulle du titre. |
| A2 | Acceptée, non corrigeable ici | Chiffres lus dans la base sur ces captures (Depuis, « modifié … », fournisseurs routables, numéros attribués, appels IA, opérateurs) : **non vérifiés**, la base de dev est arrêtée au 19/10 et n'a que 2 des 20 clés de `settings` ; ceux de l'API (états, réglages, disques, sons, IP) sont ceux de la prod. Recoupement sur la base de prod : point ouvert 1, à faire avant de présenter. |
| A5 | Demande 6 | Live alerte sous 20 Go libres sur le disque des enregistrements, seuil qui n'existe pas dans le cœur (réponse 7) ; cette page applique 90 % ou 5 Go sur le disque système. Live est hors de cette page : aligner Live. |
| O16 | Corrigée en partie | L'état des transferts est rappelé dans le sous-titre de Message avant transfert (« transferts vers la marque » / « non joué : tous les transferts vont au service interne »). Le lien « Transferts, dans Trafic › » essayé dans les outils a été retiré à la relecture de r2 : avec « Marques avec le message › » et « Modifier », le titre et les liens passaient sur deux lignes à 1440. Rejeté : le numéro du service interne en fait : ce bloc est une liste (tableau) ; un fait au-dessus du tableau ajouterait un second retrait dans la carte ; il reste en tête du sous-titre. |

### Mineures
| # | Décision | Ce qui change / raison |
|---|---|---|
| D15 | Demande 7 | `.ui-seg button.on .n.bad` gris : règle du thème, pour toutes les pages. |
| D16 | Corrigée | « — » de Depuis : `td.zero` posé par la règle NIL de `kit/table.js` (`isNil`), comme le Dashboard. |
| D17, N14 | Corrigée | Sous-titre d'Horaires (voir O11) ; une seule mention de notre serveur. Stockage : Utilisé % n'est plus rouge, seulement Libre. |
| D18 | Corrigée | « 1er nov. » ; dans une phrase : « modifié à 14:22 », « modifié hier à 14:22 », « modifié le 1er nov. à 14:22 » ; même forme pour « démarré … », « détail calculé … », « calculé … » (Cloud, au lieu de « il y a 22 h 34 »). Dans une colonne (Depuis), forme courte « 1er nov. 14:22 ». |
| D19 | Corrigée dans la page, demande 8 | L'onglet affiché est ramené dans la rangée des vues au chargement et à chaque changement (`scrollIntoView`, `inline: nearest`). Pour toutes les pages : à mettre dans le thème ou un composant Sous-vues. |
| D20 | Corrigée | « sur notre serveur, après l'introduction » seulement si l'introduction a un son ; sinon « dès le décroché ». |
| D21 | Corrigée en partie, demandes 3 et 9 | Textes des confirmations ramenés à deux phrases au plus (plateformes, transferts). Rejeté pour la page : mettre le tableau avant le texte : `ConfirmDialog` place son slot après le texte et une page n'écrit pas de style pour un rôle du kit ; demande 9 (option pour placer le slot en premier). Focus sur « Annuler » en danger : demande 3. |
| N16 | Corrigée | Rangée « Transferts » → « Envoyés vers » : « La marque choisie par l'agent » / « Le service interne, tous ». Même libellé dans la ConfirmDialog. |
| O12 | Corrigée en partie | `lib/openingHours.js` : « Notre serveur n'applique pas… », « Notre serveur n'a pas relu… » (vaut aussi pour Live). Rejeté : écrire une conduite à tenir : aucune n'est connue (réenregistrer ne prouve rien si notre serveur ne relit plus) ; question 22 pour voxnode118. |
| O14 | Corrigée | « Si notre serveur tombe en panne : Ses numéros et ses agents repartent chez Voxnode » (ou « Bascule simulée seulement… »), placé juste après « Retour après une panne de notre serveur ». |
| O15 (à qui est l'IP) | Point ouvert | Question 11 (fournisseur de chaque IP) relancée au coordinateur. |
| O17 | Corrigée | « Régulateur arrêté · dernière décision il y a 1 h 00 · Agents › ». |
| O18 | À vérifier sur r2 | Voir mesures. |
| A7 | Corrigée | « Au plus 40 appels envoyés par jour · 12 appels pris par l'IA aujourd'hui » ; infobulle : le plafond compte les envois, y compris ceux repris par un agent, le chiffre ne compte que ceux pris par l'IA. |
| A8 | Corrigée | « Attente de base » ; « un appel d'au moins 45 s, attente comprise, dans les 72 dernières heures ». |
| A9 | Corrigée | Infobulle de Total quand l'écart dépasse 0,05 Go : « Dont 5,4 Go réservés au système : Libre + Utilisé = 99,6 Go ». |
| A10 | Corrigée, question 23 | Infobulle neutre : « Fichiers encore sur le disque. Les enregistrements sont envoyés dans le cloud, puis effacés du disque. » |
| A11 | Corrigée | Relecture sans cache juste avant l'envoi, dans la confirmation ; envoi refusé si la relecture échoue (« Impossible de vérifier les réglages actuels : rien n'est enregistré. ») ou si un changement est arrivé entre-temps. Même chose avant une suppression de son. |
| A12 | Corrigée | Mode des agents : « 8 agents forcés, les autres automatiques », puis « Toujours sur notre serveur : … » et « Toujours chez Voxnode : … » ; même compte que Live. Les comptes de test restent comptés comme dans Live (ne pas créer deux comptes différents). |

### Questions de fonctionnement pour voxnode118 (par le coordinateur)
21. Part des attributions : 131 chez nous sur 323 (40,6 %) en 24 h pour un réglage de 70 %. D'où vient l'écart (minutes sans agent automatique, fournisseurs, refus) ? Peut-on compter à part « aucun agent libre chez nous → Voxnode » ?
22. Notre serveur n'applique pas les horaires enregistrés (copie différente depuis plus de 2 min) : que faire, qui prévenir ?
23. Enregistrements encore sur le disque (ex. un fichier de 0 octet du 22 oct.) : envois en attente, ou fichiers vides jamais envoyés ?
11 (relancée). Fournisseur de chaque IP autorisée, et dernier appel reçu de chaque IP.

### Demandes au coordinateur (tour 1 de la page réelle)
1. `config/ui.php` : ajouter `'SipServer'` à `redesigned` (ligne : `'Calls', … 'Suppliers', 'SipServer',`). Condition de présentation.
3. Kit, `FormRow` : largeur de libellé réglable (prop `labelWidth` ou lecture de `--facts-lw`) ; `ConfirmDialog` : focus sur « Annuler » quand `danger`. Condition de présentation (D11 a).
5. Thème : un seul retrait gauche pour `.ui-card.pad` (16 px) et les tableaux (`--edge-x` 20 px), par exemple `.ui-card.pad { padding: 16px var(--edge-x, 20px) }` ou `--edge-x: 16px`.
6. Live : seuil du disque des enregistrements aligné sur la règle de cette page (90 % utilisé ; 5 Go seulement pour le disque système) ; textes « dans Configuration » → « dans Serveur SIP › Serveur » (déjà demande 2).
7. Thème : `.ui-seg button.on .n.bad { color: var(--neg) }` (compteur d'alerte rouge aussi sur la vue affichée).
8. Sous-vues : ramener l'onglet actif dans la rangée qui défile (fait ici dans la page), pour toutes les pages.
9. `ConfirmDialog` : option pour placer le slot (avant → après) avant le texte (plan §6.2 point 7).

### Contrôles après corrections (r2)
- `npm run ui:check` sur les 6 vues (états compris, 390 px, clair et sombre) : **0 ✗**. Les ✗ intermittents vus en cours de route (« __uiSetState is not a function », « navigation ») venaient de rechargements Vite pendant les passes (fichiers modifiés en parallèle) ; repassés seuls : ✓.
- `ui:shots` : 918 captures dans `scratchpad/serveur-sip/r2` (deux vues Agents 1280 refaites avec `--only` après un rechargement Vite), 6 470 tuiles dans `r2/tiles`.
- **D1** : les 266 captures de page et d'état à 390 font 780 px de large (les 40 autres sont des découpes de cartes, plus étroites par nature) ; journal du serveur : 0 « Notice », 0 « Broken pipe ». Vue Serveur à 1440, 1280 et 390 : Stockage, Serveur, Conservation affichés.
- **D2** : `serveur-1440-sombre-full` : fond `--bg` sombre, tableaux et zéros gris lisibles ; `accueil-1440-sombre-full` : boutons « Écouter », « Supprimer… » neutres, liens `.ui-more` violets lisibles sur fond sombre.
- **D4** : `trafic-390-clair-full` : boutons « Désactiver notre serveur… » (x 28-401) et « Désactiver Voxnode… » (x 418-733) sur 780 px, en entier.
- **D5** : `trafic-1440-clair-full` : rangées de Plateformes de 52 px affichés entre filets (capture réduite × 1,44 = 75 px en x2, soit 38 px CSS), comme les autres tableaux ; plus de ligne vide sous le texte.
- **D6** : toutes les cartes de Trafic, Horaires, Accueil, Fournisseurs, Agents et Serveur : bord droit à x 1789 sur les captures 1440 réduites à 2 000 px : une seule largeur.
- **D7** : `accueil-1440-sombre-full` : « Son » à x 400, « Durée » bord droit 984, « Envoyé le » bord droit 1186, « Action » à 1224 (pixels affichés), identiques dans Audio d'attente, Service interne et Sons inutilisés.
- **D8** : Introduction vide : carte de 52 px affichés (une rangée), sans en-tête, texte à x 338 comme « # » (343) dans les tableaux.
- **D12** : « 3 min 24 », « 20 min 13 », « 3 s », « au plus 29 min 45 » ; aucune durée en m:ss dans les captures d'Accueil.
- **O1** : `trafic-1440-clair-state-confirmer-desactiver-voxnode-serveur-en-panne` : deux paragraphes, une seule issue, puis Voxnode Actif → Désactivé.
- **O9** : `trafic-1440-clair-state-confirmer-repartition` : la fenêtre « Enregistrer la répartition ? » avec 70 % → 50 % et « Passer à 50 % ».
- **O17** : `trafic-1440-clair-state-alerte-autre-vue` : « Régulateur arrêté · dernière décision il y a 1 h 00 · Agents › ».
- **D3** : `serveur-1440-clair-state-erreur-illisible` : « Impossible de charger les réglages du serveur SIP : réponse illisible du serveur. » + « Réessayer », sur une ligne à 1440.
- **D11 (a), reste** : `trafic-1440-clair-state-saisie-repartition` : libellés FormRow sur 2 à 3 lignes à 140 px (« Désactivation / automatique de / Voxnode ») : demande 3, condition de présentation.
- **O18** : la bande blanche sous le menu vient de la capture pleine page (menu de la hauteur de la fenêtre, 900 px) ; dans le navigateur, le menu reste fixe en défilant. Rien à corriger dans la page.
- Téléphone, état `voxnode-ne-repond-plus` : la précision « désactivation automatique dans 2 min » passe à la ligne dans État au lieu de déborder sur Depuis.

**Restant avant de présenter** : demandes 1 (`config/ui.php`) et 3 (`FormRow`, focus Annuler) ; recoupement des chiffres lus en base sur la prod (point ouvert 1, A2) ; questions 11, 21, 22, 23. Tour 2 de revue (agents neufs) sur r2.

## Page réelle, tour 2 (01/12)

**Qui** : trois agents neufs sur les captures r2 : designer (D), designer neuf (N), utilisateur (O). **Résultat** : 3 bloquantes (D1, D2, N1 ; doublons : N4, O5, N3), 20 importantes, 15 mineures. Toutes traitées ci-dessous. Captures refaites dans `scratchpad/serveur-sip/r3` (tuiles `r3/tiles`), relues en pleine résolution (mesures en fin de section). Serveur des captures : même routeur que r2 (`php -S` sur le port 8765, `UI_PORT=8765`).

### Bloquantes
| # | Décision | Ce qui change / raison |
|---|---|---|
| D1, N4, O5 | Corrigée | Cause : la rangée de titre est en flex et le titre comme les outils se resserraient avant le sous-titre. Règle de mise en page de la page : `.ui-sec > .ui-h2` et `.ui-sec-tools` ne se resserrent plus (`flex-shrink: 0`), seul le sous-titre le peut. Sous-titre raccourci : « avant un transfert vers une marque · 1 son » ; « jamais vers le service interne » passe dans l'infobulle du titre ; « · transferts vers la marque » (doublon) retiré ; quand tout part au service interne, le sous-titre devient « non joué : tous les transferts vont au service interne · 1 son ». Le lien garde « Marques avec le message › » (il nomme ce que montre la destination, filtrée). Contrôle automatique « titre sur une ligne » : demande 10 (scripts/ui-* non modifiables ici). |
| D2, N3 | Corrigée | La poignée (icône lucide, `display: block` par le reset) poussait le nom à la ligne. Poignée en `inline-block`, `vertical-align: -2px`, 6 px avant le nom, dans la même `.v` : rangée de 38 px en saisie comme en lecture, colonnes sur la ligne de base du nom (contrôle T7 : ✓). Un essai en `display: flex` décalait la ligne de base de 4,5 px (ui:check ✗) : abandonné. Vaut pour les quatre listes (même gabarit). |
| N1, O4 | Corrigée | Message de liste vide en `white-space: normal` (`td.sv-empty`) et plus de `min-width: 840px` au téléphone : la phrase passe à la ligne dans la carte. Rejeté : remplacer le tableau par un paragraphe : la décision D8 du tour 1 (une rangée de message au retrait des tableaux) reste juste en grand écran. |

### Importantes
| # | Décision | Ce qui change / raison |
|---|---|---|
| D3, N2, O10 | Corrigée | Gabarit propre au téléphone (≤ 600 px, `matchMedia`) pour les cinq tableaux de sons : « # » (40 px) · « Son » (nom coupé à 24 caractères, nom entier en infobulle ; dessous en `.d` : « 3 min 24 · 19 oct. 16:42 ») · « Action » (132 px) en boutons icônes `.ui-btn.icon` 30 px : Écouter / Pause, Supprimer… (Sons inutilisés), Monter / Descendre / Retirer (saisie). Plus aucune colonne hors de l'écran. Une seule largeur d'Action au téléphone pour que « Son » soit au même endroit dans tous les tableaux (T10, ui:check). En plus, les tableaux de sons passent dans `ScrollBox` (décision Tableau du kit) : entre 600 et 900 px, où ils gardent 840 px, le fondu signale le défilement. Poignée masquée au téléphone (le glisser ne marche pas au toucher ; Monter / Descendre restent). |
| D4 | Corrigée | Les deux liens mènent à `/suppliers`, où se règle « Routable », et disent la destination : « Fiches des fournisseurs › » (Répartition et vue Fournisseurs). Le lien de Trafic n'ouvre plus la vue Fournisseurs de la page. |
| D5, N6 (mineure) | Corrigée pour Plateformes et IP autorisées, rejetée pour les sons | 1re colonne = `calc(var(--sv-lw) + 32px - var(--cell-x))` (298 px à 1 440, 301 px sous 1 320 px où `--cell-x` vaut 11) : « État » et « Action » tombent sur la colonne des valeurs des faits (16 + 280 + 16 = 312 px du bord de la carte), à toutes les largeurs. `--sv-lw` (280 px) est posée sur la page et reprise par `--facts-lw`. Rejeté pour les tableaux de sons : leurs colonnes sont des chiffres alignés à droite et une action ; caler « Son » à 312 px laisserait une colonne « # » de 300 px. |
| D6, N7 (mineure) | Corrigée | Deux causes, vues à la relecture de r3 : le bouton (24 px) et la police à chasse fixe de l'adresse. `CopyButton` placé dans un `span.sv-cp` de hauteur nulle centré sur le texte (le bouton déborde sans grandir la ligne) ; l'adresse prend la classe du thème `.ui-mono` (au lieu d'une copie locale) avec `line-height: 1`. Pas de 26 px tenu. Le kit n'est pas touché ; demande 11 pour que `CopyButton` le fasse lui-même dans un `dd`, et pour le contrôle « rangées de `.ui-facts` de même hauteur ». |
| D7 | Corrigée | « non modifiable ici · purge chaque jour à 03:30 » ; infobulle du titre : « Durées fixées par le programme de téléphonie : ce ne sont pas des réglages ». « cœur » retiré aussi de l'infobulle de « Si notre serveur tombe en panne » (« Non modifiable ici »). |
| D8, O2 | Corrigée en partie | Le 1er paragraphe de « Désactiver Voxnode ? » est écrit à partir des données : sans fournisseur routable, « Aucun fournisseur n'est routable chez nous : tous les numéros restent chez Voxnode, rien ne bouge. » (réponse de voxnode118 : seuls les numéros des fournisseurs routables viennent chez nous, les autres restent chez Voxnode ; D8 proposait « plus de plateforme », ce qui contredit cette réponse) ; sinon les fournisseurs sont nommés (« Les numéros de NeoEditions, EvenMedia et Boris Even arrivent tout de suite chez nous… ») ; panne de notre serveur : même texte qu'au tour 1, fournisseurs nommés. 2e paragraphe : « Les transferts vers les marques passent toujours par Voxnode : s'il tombe (espace insécable avant « : », vu à la relecture : le deux-points commençait une ligne) en panne, ils iront au service interne. Voxnode ne se réactivera pas tout seul. » États ajoutés : `confirmer-desactiver-voxnode-fournisseurs-routables`, `voxnode-desactive-fournisseurs-routables`. **Rejeté** : « N numéros arriveront chez nous » : un numéro n'est attribué qu'à l'appel suivant (« nouveaux numéros ») ; aucune source ne dit combien arriveront, et en écrire un serait inventer. |
| D9 | Corrigée | Pied de saisie d'une liste en retrait de 16 px (celui de `.ui-card.pad`) au lieu de 20 : Avant / Après à 16 px, valeurs à 312 px, comme les faits de la carte Exceptions au-dessus. |
| N5 | Corrigée | Corps de « Autoriser une IP » à 560 px fixes (`max-width: 100%`) ; l'erreur de FormRow et la phrase du pied passent à la ligne (`flex-basis: 0; width: 0` sur la phrase, qui ne compte plus dans la largeur de la fenêtre `fit`). La fenêtre ne bouge plus pendant la saisie. |
| O1 | Corrigée | Sans fournisseur routable, la rangée dit toujours « sans effet : aucun fournisseur n'est routable chez nous », Voxnode désactivé compris : ce texte passe avant « 100 % en ce moment » (qui n'est écrit que s'il y a au moins un fournisseur routable : il s'agit bien de 100 % des nouveaux numéros des fournisseurs routables). |
| O3 | Corrigée | Cause : `.ui-facts dd` (0,1,1) l'emportait sur `.ui-neg` (0,1,0) posé sur le `dd`. Couleur posée sur un `span` dans le `dd` : « Injoignable depuis 14:02 » en rouge. Même défaut corrigé pour « Arrêté · dernière décision … » (Régulateur) et « Aucun opérateur réglé… » (gris). « depuis » vient de `trunk_health.down_since` (voxnode118, `pbx_trunk_down_since`), déjà lu ; l'état simulé ne le remplissait pas : il le fait maintenant. |
| O6 | Corrigée | Relecture : « Attente de base » (même nom qu'en lecture) ; chaque côté reste sur une ligne quand il est court (28 caractères au plus, `.sv-nw`), la flèche collée à la nouvelle valeur (« 2 min 30 – 3 min » puis « → 1 min – 1 min 30 » quand la colonne est étroite) ; une liste de sons longue passe toujours à la ligne. Vaut pour les relectures de la page et la ConfirmDialog. |
| O7 | Corrigée | Rangée « Sans attente forcée » : « Appelants en liste noire · clients ayant eu un appel d'au moins 45 s, attente comprise, dans les 72 dernières heures » ; même libellé en saisie ; « prioritaires » retiré des textes de la page (confirmation de l'attente : « sauf les exceptions (liste noire, clients récents, opérateurs réglés à part) » ; Agent IA : « jamais ceux sans attente forcée (liste noire, clients récents) »). Infobulle : « Ils n'ont pas d'attente forcée et passent en tête de file » (plan §3). |
| O8 | Point ouvert (question 11), condition de présentation | Aucune source ne relie une IP à un fournisseur ni ne date le dernier appel reçu par IP (ni dans l'API du serveur SIP, ni dans `calls`). Le plan (§6.5, question 11 du §9) prévoit les colonnes « Fournisseur » et « Dernier appel » dès qu'une source existe ; la question est relancée au coordinateur (voxnode118 n'est pas contacté d'ici). |

### Mineures
| # | Décision | Ce qui change / raison |
|---|---|---|
| D10, N8 | Corrigée pour Stockage, rejetée pour Plateformes | Stockage : une ligne par rangée (38 px). Nombre de fichiers dans une colonne « Fichiers » ; « détail calculé à … », « le plus ancien du 22 oct. », « calculé hier à 05:17 » (rouge si périmé) à la suite du libellé, en gris. Aucune donnée perdue. Plateformes : la ligne `.d` vide d'une rangée reste quand l'autre en a une : T17 (toutes les rangées d'un tableau à la même hauteur, contrôle automatique) ; cela n'arrive que dans un état dégradé. Le cas cité (panne de notre serveur) n'en a plus : le délai de retour n'est plus sous « En panne » (O9). |
| D11, N9 | Corrigée | Règle : valeur de fait = majuscule initiale, sans point final ; messages de liste vide = phrase. « Entre 2 min 30 et 3 min », « Appelants en liste noire · … », « Il y a 23 s · … » (Dernière décision), « Enregistrements gardés, jamais purgés », « Aucun opérateur réglé : tous les clients ont l'attente de base » (point retiré). |
| D12 | Rejetée pour la page, demande 8 complétée | Le compteur `.n` élargit l'onglet : règle de `.ui-views` (thème), pour toutes les pages. |
| D13 | Corrigée | En-tête « Emplacement » (la colonne liste des disques, des types de fichiers et le cloud) ; ordre « Utilisé · Utilisé % · Libre · Total · Fichiers ». Libre reste la valeur rouge. |
| N10 | Corrigée | Durée totale dans le sous-titre seulement à partir de 2 sons (« 1 son » sinon). |
| N11 | Corrigée | « sans réponse de Voxnode » ; « cc.voxnode.com » ne reste que dans des infobulles. |
| N12 | Corrigée | En saisie de Répartition, la rangée « Si notre serveur tombe en panne » reste à sa place, en texte (FormRow sans champ, `.sv-ro` sur la ligne d'un champ). |
| N13 | Corrigée | « Actualisé à l'instant » sous 5 s. |
| O9 | Corrigée | Pendant la panne : « Notre serveur en panne : Ses numéros et ses agents sont repartis chez Voxnode » (présent) ; le délai de retour n'est plus écrit sous « En panne » (il reste dans Répartition). |
| O11 | Corrigée | Sous-titre : « numéro 01 84 13 15 72 · en boucle, l'appel dure au plus 29 min 45 » ; infobulle du titre : quand le client y arrive, sons enchaînés en boucle, appel limité à 29 min 45 depuis le décroché (inventaire de l'ancienne page, plan §3). |
| O12 | Corrigée | « Appelants en liste noire : Enregistrements gardés, jamais purgés » (réponse 12 : gardés, pas purgés) ; « Mesures du réseau des agents : 120 jours » (nom du bloc de Live en infobulle). |

### Demandes au coordinateur (tour 2 de la page réelle)
Toujours ouvertes : 1 (`config/ui.php` : `'SipServer'` dans `redesigned`), 3 (`FormRow` : largeur de libellé réglable ; `ConfirmDialog` : focus sur « Annuler » en danger), 5, 6, 7, 9 ; question 11 (fournisseur et dernier appel par IP), 21, 22, 23.
8. (complétée, D12) `.ui-views` : le compteur `.n` ne doit pas élargir l'onglet quand il apparaît (place réservée, ou compteur hors du flux).
10. ui:check : contrôle « titre de bloc sur une ligne » (hauteur de `.ui-sec .ui-h2` = sa hauteur de ligne) ; et, au thème, `.ui-sec > .ui-h2, .ui-sec-tools { flex-shrink: 0 }` pour toutes les pages (posé ici dans la page).
11. Kit `CopyButton` : ne pas grandir la ligne d'un `dd` (24 px → marge négative ou 20 px dans `.ui-facts`) ; ui:check : rangées d'une `.ui-facts` de même hauteur.

### Contrôles après corrections (r3)
- `npm run ui:check` sur les 6 vues (états compris, 390 px, clair et sombre) : **0 ✗**. Pendant la passe, deux ✗ venaient de rechargements Vite (« Execution context was destroyed », « Failed to fetch dynamically imported module ») causés par les autres chantiers : vues repassées seules, ✓. Un essai de poignée en `flex` donnait 5 ✗ (ligne de base décalée de 4,5 px, colonne Son pas au même endroit au téléphone) : corrigés avant le passage final.
- `ui:shots` : captures dans `scratchpad/serveur-sip/r3` (rejouées par `--only` pour les jeux interrompus par un rechargement Vite ou l'arrêt du serveur de test), tuiles dans `r3/tiles`.
- **D1, N4, O5** (`accueil-1440-clair-full__r1c0/c1`) : titre « Message avant transfert », sous-titre, lien « Marques avec le message › » et « Modifier » sur une même ligne (y 587 en x2) ; chevron collé au lien (x 1078, 18 px après « message »).
- **D2, N3** (`accueil-1440-clair-state-saisie-liste__r1c0`) : poignée (x 605) et nom (x 632) sur la même ligne ; rangées 1 et 2 à y 154 et 230, soit 76 px en x2 = 38 px CSS ; Durée « 3 m… » sur la ligne de base du nom.
- **D9** : Avant / Après à x 497 et valeurs à x 1088, comme « Attente de base » (497 / 1088) dans la même vue.
- **D3, N1, N2, O4, O10** (`accueil-390-clair-full__r0c0/r1c0`, `state-saisie-liste__r1c0`) : message d'introduction sur deux lignes dans la carte ; tableau « # · Son · Action » : nom, « 3 min 24 · 2 nov. 14:11 » dessous, bouton d'écoute 30 px visible à droite ; en saisie : ↑ ↓ ✕ en entier dans la carte, relecture et boutons visibles. Aucune colonne hors de l'écran.
- **D5** (`trafic-1440-clair-full__r0c0`, `fournisseurs-1440-clair-full__r0c0`) : « État » à x 1088 = valeurs des faits de Transferts et Répartition (1088) ; « Action » d'IP autorisées et boutons « Retirer… » à x 1088 = valeurs de « Pour un nouveau fournisseur » (1088).
- **D6, N7** (`serveur-1440-clair-full`, découpe des faits) : lignes de base à y 88, 140, 191, 243, 295 (x2) : 52 / 51 / 52 / 52 px, soit 26 px CSS partout (au lieu de 27-30 avec copie).
- **D10, D13, N8** (`serveur-1440-clair-full__r0c0/c1`) : 6 rangées de 76 px en x2 (38 px CSS), sans ligne vide ; colonnes « Emplacement · Utilisé · Utilisé % · Libre · Total · Fichiers » ; « détail calculé à 06:33 », « le plus ancien du 22 oct. », « calculé à 05:17 » à la suite des libellés.
- **Stockage au téléphone** (`serveur-390-clair-full__r0c0`, vu à la relecture de r3) : les précisions à la suite des libellés élargissaient la 1re colonne, chiffres hors de l'écran ; essai `.pin` du thème refusé par ui:check (rangées de 37 / 75 / 94 px). Retenu : au téléphone, les précisions passent dans le sous-titre du bloc (« détail calculé à 07:33 · enregistrement le plus ancien du 22 oct. · cloud calculé à 05:17 », rouge si périmé), rangées d'une ligne, tableau dans `ScrollBox` (fondu visible au bord droit).
- **D7, O12** : « Conservation · non modifiable ici · purge chaque jour à 03:30 » ; « Appelants en liste noire : Enregistrements gardés, jamais purgés » ; « Mesures du réseau des agents : 120 jours ».
- **D8, O2** (`trafic-1440-clair-state-confirmer-desactiver-voxnode`, `…-fournisseurs-routables`) : sans fournisseur routable, « … tous les numéros restent chez Voxnode, rien ne bouge. » ; avec, « Les numéros de NeoEditions, EvenMedia et Boris Even arrivent tout de suite chez nous… » ; « Voxnode ne se réactivera pas tout seul. »
- **O3** (`trafic-1440-clair-state-ligne-marques-injoignable`) : « Injoignable depuis 06:14 » en rouge (`--neg`), « Joignable » en noir dans l'état normal.
- **O1, D4** : « 70 % · sans effet : aucun fournisseur n'est routable chez nous · Fiches des fournisseurs › » (lien vers /suppliers) ; même lien dans Fournisseurs.
- **O9** (`trafic-1440-clair-state-notre-serveur-en-panne`) : « Ses numéros et ses agents sont repartis chez Voxnode » ; plus de délai de retour sous « En panne ».
- **N5** (`fournisseurs-1440-clair-dlg-ajout-ip`, `state-ajout-ip`, `state-ajout-ip-voxnode`) : fenêtre de 560 px CSS dans les trois cas (vide, confirmation, erreur Voxnode sur deux lignes sous le champ).
- **N11, N12** (`trafic-1440-clair-state-saisie-repartition`) : « sans réponse de Voxnode » ; rangée « Si notre serveur tombe en panne » gardée en saisie, à sa place.
- **O6** (`accueil-1440-clair-state-confirmer-attente`) : « Attente de base : 2 min 30 – 3 min » puis « → 1 min – 1 min 30 » entier sur la ligne suivante ; plus de « 30 » seul.
- **N10, N13, D11** : « 1 son » sans total ; « Actualisé à l'instant » ; « Entre 2 min 30 et 3 min », « Appelants en liste noire · … » avec majuscule.

**Restant avant de présenter** : demandes 1 (`config/ui.php`), 3 (`FormRow`, focus Annuler) ; question 11 (fournisseur et dernier appel par IP, O8) ; recoupement des chiffres lus en base sur la prod (point ouvert 1) ; questions 21, 22, 23. Tour 3 de revue (agents neufs) sur r3.

## Page réelle, tour 3 (01/12)

**Qui** : trois agents neufs sur les captures r3 : designer (D), designer neuf (N), utilisateur (O). **Résultat** : 1 bloquante (D1, rappel de la demande 3), 12 importantes (D2, D3, D4, N1 à N5, O1, O2 ; doublons D4 = N2, D2 = N12, D3 = N13), 15 mineures. Toutes traitées ci-dessous. Captures refaites dans `scratchpad/serveur-sip/r4` (tuiles `r4/tiles`).

### Bloquante
| # | Décision | Ce qui change / raison |
|---|---|---|
| D1 | Corrigée dans la page, demande 3 maintenue | Dans les saisies de la page (`.sv-form`), la colonne des libellés de `FormRow` prend `--sv-lw` (280 px), comme les faits et la relecture : les champs commencent sous les valeurs lues (16 + 280 + 16 = 312 px du bord de la carte). Règle de mise en page de la page (une largeur, rôle permis : « largeurs, colonnes, placements »), posée sur la racine de `FormRow` par la portée de la page, sans toucher au kit ; au téléphone, libellé au-dessus (règle de `FormRow` rétablie dans la page). Les fenêtres gardent 140 px. Demande 3 : une prop `labelWidth` (ou `--facts-lw` lu par `FormRow`) remplacera cette règle. |

### Importantes
| # | Décision | Ce qui change / raison |
|---|---|---|
| D2, N12 | Corrigée | Tous les boutons de rangée en `.ui-btn.icon.sm` (26 px), à toutes les largeurs : Écouter / Pause (Play / Pause), Supprimer… (Trash2), Monter / Descendre / Retirer de la liste (ArrowUp / ArrowDown / X), Retirer une IP… (Trash2). Icônes de 13 px, trait 2,4, comme Appels, Liste noire et À vérifier ; libellé dans `title` (« Retirer 1.2.3.4… ») et `aria-label` (avec le nom du son ou l'IP) ; `.on` pendant la lecture. `.sv-cellbtn` supprimé ; seul un placement reste (`margin: -3px 0` : le bouton de 26 px sur la ligne de 20 px, rangée de 38 px tenue, même placement que CallSheet). |
| D3, N13 | Corrigée | Problème d'une autre vue : `Notice tone="error"`, sans croix, action « Voir Trafic » (nom de la vue) qui change de vue. `.sv-alert` et son soulignement supprimés. Le décalage du contenu reste : un message qui reste en place prend sa place (règle de Notice, comme Live). |
| D4, N2 | Corrigée | « Fiches des fournisseurs » sans chevron dans les deux valeurs de faits (`a.ui-more`, dans la phrase) ; les liens d'outils de titre gardent « › ». |
| N1 | Corrigée | Colonne Son = le reste de la largeur ; Action fixée à 136 px (trois boutons de 26 px en saisie) ; au téléphone, 96 px en lecture (deux boutons au plus), 136 px en saisie ; « # », Durée, Envoyé le inchangées : colonnes au même endroit dans les cinq tableaux. Plus de coupe à 40 / 24 caractères : nom coupé à la largeur réelle de la colonne, mesurée sur la police (canvas, suivie au redimensionnement), avec « … », nom entier en infobulle. Un essai en `text-overflow: ellipsis` a été refusé par ui:check (le texte caché compte comme « texte qui sort de sa cellule ») : abandonné. |
| N3 | Corrigée | « Actualisé… » seulement si des données sont affichées (`fresh && D`) ; les états simulés chargement / erreur effacent aussi `loadedAt` (comme le vrai premier chargement). Après une relecture en échec, les données restent et l'âge continue de compter (« Actualisé il y a N s », rouge après 45 s) : déjà le cas, `loadedAt` n'est posé qu'en cas de succès. |
| N4 | Corrigée | Fenêtre « Ajouter un son » à 560 px, comme « Autoriser une IP » (même classe de largeur `sv-dlg-w`) ; `.ui-seg` à la largeur de son contenu (`align-self: flex-start`) ; phrase du pied qui passe à la ligne sans élargir la fenêtre ; liste « Déjà envoyé » à la largeur du champ. Colonne des libellés : 140 px (FormRow), la même que dans « Autoriser une IP ». |
| N5 | Corrigée en partie | Pastille « aujourd'hui » placée après la valeur (« 07:59 – 20:00 aujourd'hui ») : rangée d'une ligne au téléphone, pas régulier. **Rejeté** : une seule règle de faits au téléphone pour la page. La règle du kit est « côte à côte, 110 px au plus » ; `.stack` est l'exception pour les libellés longs (« Retour après une panne de notre serveur ») qui ne tiennent pas en 110 px. Les jours tiennent : les mettre au-dessus doublerait la hauteur des Horaires (14 lignes) sans rien gagner. |
| O1 | Corrigée | Sans fournisseur routable, la confirmation de la répartition dit : « Aucun fournisseur n'est routable chez nous : ce réglage ne déplacera aucun numéro tant qu'un fournisseur ne le sera pas. » (même fait que la rangée). Avec des fournisseurs routables, la phrase d'avant. État ajouté : `confirmer-repartition-fournisseurs-routables` (`confirmer-repartition` montre le cas réel, sans fournisseur routable). |
| O2 | Corrigée (écart écrit), question 24 | Lu sur le serveur le 01/12 : `data_usage.sounds` = 9 fichiers, 26,6 Mo ; `/sounds` = 3 sons, 22,7 Mo (19,4 + 3,3 + 0,05). L'écart (6 fichiers, 3,9 Mo) n'est pas une liste de sons : « Sons inutilisés » est juste. Rangée renommée « Dossier des sons », suivie de « · 3 sons dans Accueil » ; infobulle : « 9 fichiers dans le dossier des sons de notre serveur, dont 3 sons d'Accueil (22,7 Mo). Les 6 autres fichiers (3,9 Mo) n'y sont pas proposés. » La cause (formats convertis ?) n'est pas écrite : elle n'est pas connue (question 24, voxnode118 non contacté d'ici). |

### Mineures
| # | Décision | Ce qui change / raison |
|---|---|---|
| D5 | Corrigée | « Marques avec le message › » masqué quand la liste est vide. |
| D6 | Corrigée | « < 0,1 % » en `--tx` quand la part est au-dessus de 0 et s'arrondit à 0,0 ; le gris reste pour le zéro exact et « — ». |
| D7 | Corrigée | Graisse de groupe (`.lbl`) seulement pour « Disque des enregistrements » quand il a ses sous-rangées ; « Disque système » et « Cloud des enregistrements » en graisse normale. |
| D8 | Corrigée | « Il ne sera joué qu'après l'enregistrement de la liste. » dans le mode « Déjà envoyé ». |
| D9 | Demande 12 | L'icône d'heure native est un rôle du thème (champ) : pas de style dans la page. |
| D10 | Corrigée | Bloc « Machine et adresses » (adresse IP, adresse des téléphones, machine, système, en service depuis). |
| N6 | Corrigée dans la page, demande 5 maintenue | `--edge-x: 16px` sur les tableaux de la page, à toutes les largeurs : texte des tableaux et des faits au même bord (16 px). Notice de conflit dans une carte de sons : retrait 16 px. La 2e colonne reste à 312 px (formule D5 indépendante de `--edge-x`). |
| N7 | Corrigée | Message de liste vide : 16 px en haut et en bas, même hauteur qu'une carte d'un fait. |
| N8 | Corrigée | Poignée retirée : le nom reste au même x en lecture et en saisie. La rangée se glisse toujours à la souris (curseur « main ») ; ↑ ↓ restent la façon visible. |
| N9 | Corrigée | Pendant un conflit, plus de relecture Avant / Après ; à sa place : « Reprenez avec les nouvelles valeurs pour enregistrer » (la raison du bouton grisé), dans les huit pieds de saisie. |
| N10 | Tranché : plan modifié | Plan §6.2 point 10 : dans la même vue, le bloc en saisie (pied Annuler / Enregistrer) se voit, la raison reste en infobulle des « Modifier » grisés ; dans une autre vue, elle est écrite. L'écrire sept fois serait du bruit. |
| N11 | Corrigée | Champ « IP ou plage » sur toute la largeur du contenu (jusqu'au bord droit des boutons du pied). |
| O3 | Corrigée | Relecture et ConfirmDialog : « Non → Oui · après 10 min de bon fonctionnement » (même forme qu'en lecture) ; la rangée du délai n'est plus répétée quand l'interrupteur change (le côté « Oui » porte le délai). |
| O4 | Corrigée | ConfirmDialog : `.ui-facts.stack` (libellé au-dessus au téléphone, côte à côte en grand écran). |
| O5 | Corrigée | `alerte-autre-vue` et `voxnode-ne-repond-plus` : même panne (`down_since` il y a 2 min 05 s). |

### Demandes au coordinateur (tour 3 de la page réelle)
Toujours ouvertes : 1 (`config/ui.php` : `'SipServer'` dans `redesigned`), 3 (`FormRow` : largeur de libellé réglable — la page pose aujourd'hui `.sv-form > .kit-fr { grid-template-columns: var(--sv-lw) minmax(0, 1fr) }` en attendant ; `ConfirmDialog` : focus sur « Annuler » en danger), 5 (un seul retrait gauche cartes / tableaux ; la page pose `--edge-x: 16px`), 6, 7, 8, 9, 10, 11 ; questions 11, 21, 22, 23.
12. Thème : `.ui-input[type=time]::-webkit-calendar-picker-indicator` au ton de `--tx-3` (par exemple `opacity: .55`, et en sombre `filter: invert(1)` puis la même opacité), pour toutes les pages (D9).
24. (pour voxnode118) Dossier des sons de notre serveur : 9 fichiers (26,6 Mo) pour 3 sons listés par `/sounds` (22,7 Mo). Que sont les 6 autres fichiers (formats convertis, restes d'envois) ? Peut-on les compter avec leur son ?

### Contrôles après corrections (r4)
- `npm run ui:check` sur les 6 vues (états compris, 390 px, clair et sombre) : **0 ✗** au passage final. Pendant la passe : un ✗ réel corrigé (nom coupé par `text-overflow` compté comme « texte qui sort de sa cellule », voir N1) ; les autres ✗ (« __uiSetState is not a function », « Execution context was destroyed », « RouteQueryOptions ») venaient de rechargements Vite dus aux autres chantiers : vues repassées seules (Fournisseurs, Accueil), ✓.
- `ui:shots` : 931 captures dans `scratchpad/serveur-sip/r4` (jeux interrompus par un rechargement Vite rejoués par `--only` ; Accueil et Fournisseurs refaits en entier après la correction du placement des boutons), 6 614 tuiles dans `r4/tiles`.
- **D1** (`trafic-1440-clair-state-saisie-repartition__r1c0/c1`) : champs à x 1088 (x2) = valeurs relues sous le filet (1088) = valeurs en lecture ; libellés sur une ligne (« Désactivation automatique de Voxnode ») ; au téléphone (`trafic-390-clair-state-confirmer-repartition__r1c0`), libellé au-dessus du champ.
- **D2, N12** (`accueil-1440-clair-state-saisie-liste__r1c1`, `fournisseurs-1440-clair-full__r0c0`) : boutons de 52 px en x2 (26 px CSS), icônes ↑ ↓ ✕ / ▷ / corbeille ; rangées à y 145 et 221 (76 px en x2 = 38 px CSS), en lecture comme en saisie. Un premier passage donnait 39 px (marge -3 px de part et d'autre pour une ligne de 19 px) : corrigé en `-3px 0 -4px`.
- **D3, N13, O5** (`accueil-1440-clair-state-alerte-autre-vue__r0c0/c1`) : Notice rouge « Voxnode ne répond plus depuis 2 min » + « Voir Trafic » ; `trafic-1440-clair-state-voxnode-ne-repond-plus` : « désactivation automatique dans 1 min » avec un délai de 3 min : les deux disent la même panne.
- **D4, N2** : « … aucun fournisseur n'est routable chez nous · Fiches des fournisseurs » et « Aucun · Fiches des fournisseurs », sans chevron.
- **N1** (`accueil-1440-clair-state-listes-pleines__r0c0/c1`) : « annonce-accueil-fetes-de-fin-annee-2026-version-longue-a1b2c3 » en entier ; au téléphone (`accueil-390-clair-state-listes-pleines__r0c0`), « annonce-accueil-fetes-de-fi… » coupé à x 516 (x2) pour un bouton à x 583.
- **N6** : « # » et libellés des faits à x 497 (1440, x2) et x 60 (390, x2) dans toutes les cartes empilées.
- **N7** : carte « Pas d'introduction… » 104 px (x2) = 52 px CSS, carte « Attente de base » 106 px (52 px + bord).
- **N8** : nom à x 596 en lecture et en saisie.
- **N4** (`accueil-1440-clair-state-ajout-son`) : fenêtre de 560 px, « Nouveau fichier · Déjà envoyé » à la largeur de son contenu. **N11** (`fournisseurs-1440-clair-dlg-ajout-ip`) : champ jusqu'à x 1080 = bord droit d'« Autoriser ».
- **N3** (`accueil-1440-clair-state-erreur`, `state-chargement`) : plus d'« Actualisé… » dans l'en-tête.
- **N5** (`horaires-390-clair-full__r0c0`) : « Mardi · 07:59 – 20:00 aujourd'hui » sur une ligne, pas de 52 px (x2) tenu sur les 7 jours.
- **N9** (`accueil-1440-clair-state-conflit`) : plus d'Avant / Après pendant le conflit ; « Reprenez avec les nouvelles valeurs pour enregistrer » à côté d'« Enregistrer » grisé.
- **O1, O4** (`trafic-390-clair-state-confirmer-repartition__r0c0`) : « Aucun fournisseur n'est routable chez nous : ce réglage ne déplacera aucun numéro… » ; libellé au-dessus de « 70 % → 50 % ». **O3** : « Non → Oui · après 10 min de bon fonctionnement ».
- **D6, D7, D10, O2** (`serveur-1440-clair-full__r0c0/c1`) : « < 0,1 % » en noir ; « Disque système » et « Cloud des enregistrements » en graisse normale, « Disque des enregistrements » seul en demi-gras ; « Dossier des sons · 3 sons dans Accueil » (9 fichiers) ; bloc « Machine et adresses ».

**Restant avant de présenter** : demandes 1 (`config/ui.php`), 3 (prop de `FormRow`, focus Annuler), 12 (icône d'heure) ; questions 11 (O8 du tour 2), 21, 22, 23, 24 ; recoupement des chiffres lus en base sur la prod (point ouvert 1). Tour 4 de revue (agents neufs) sur r4.

## Décisions du propriétaire (01/12)
- IP autorisées : plage large acceptée (en pratique, les IP sont ajoutées une à une) ; pas de limite de largeur ni d'avertissement. Question 19 du plan : hors refonte (décision du propriétaire).
