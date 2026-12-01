# Recherche globale : revues

## Tour 1 (01/12) : agent neuf, trois angles (utilisateur, designer, analyste)
Captures : états `recherche-*` du Dashboard, 1440 clair et sombre, 390 (test e2e). Deux réponses du même agent (une rapide, une complète) ; toutes les remarques sont reprises.

| ID | Classe | Remarque | Décision |
|---|---|---|---|
| O1 | bloquante | Un de nos numéros ne mène à aucun de ses appels | Corrigé : « Appels vers 08 … · toutes dates » (lien `/calls?q=`, que la page Appels lit comme l'appelé). Sans nombre : `calls.called` sans index (988 ms mesurés), `phonenumber_id` incomplet (537 contre 752) |
| A1 | bloquante | « 0893 » listait des numéros qui ne commencent pas par 0893 ; « Voir les 223 » comptait les supprimés | Corrigé : règle de la page Numéros (`Phonenumber::searchFragment`, « 0893 » = commence par +33893), numéros actifs seulement : le nombre annoncé est celui de la page |
| A2 | bloquante | « +32 2 745 95 00 » ne trouvait pas les deux marques qui ont ce numéro de transfert | Corrigé : numéro étranger complet (+…, 00…) reconnu ; numéros de marques comparés en format international |
| O2 | importante | Sous-titre d'un numéro sans ordre fixe, company et provider non nommés | Corrigé : « company · provider · affiché à {source} », ordre et mots de la page Numéros (« Company · Provider », « Affiché à ») |
| O3 | importante | Deux « Orange Belgique » identiques | Corrigé : « fiche n° X » ajouté quand titre et sous-titre sont identiques |
| O4 | importante | Pas de « Voir les N agents » | Corrigé : `/agent-alerts?agents=…` (filtre Agent de la page) |
| O5 | importante | Un agent seul s'ouvre autrement que plusieurs agents | Corrigé en partie : même ligne d'agent dans les deux cas (→ ses alertes, la fiche de l'agent) ; un seul agent : ses appels et ses appels à vérifier en plus. Rejeté : ouvrir ses appels par défaut (la fiche d'un agent est dans Alertes agents) |
| O6 | importante | Demande en attente au nom d'une fiche existante, sans le dire | Corrigé : étiquette « fiche existante » (BrandIndex::takenBy) |
| D1 | importante | Titre long coupé sans « … » (texte direct dans un flex) | Corrigé : titre dans son propre élément, étiquette gardée. Même défaut dans BrandPicker.vue, hors de ce chantier : signalé |
| D2 | importante | Le pire cas de nom long n'était pas testé | Corrigé : état `recherche-nom-long` (77 signes), `recherche-desactivee` |
| D3 | importante | Icônes agent (casque) et À vérifier (écouteurs) presque identiques | Corrigé : agent = silhouette ; À vérifier, Appels : icônes du menu |
| A3 | importante | « demandée 2 fois » alors que la page dit « 2 appels » ; « depuis » pour un seul appel | Corrigé : « 2 appels · depuis le 2 nov. », « 1 appel · le 12 nov. » |
| A4 | importante | « Voir les N demandes » : compte des noms, lien non filtré | Corrigé : « Toutes les marques demandées » sans nombre (la page ne lit pas de recherche dans l'adresse) |
| D1′ | importante (réponse rapide) | Page récente sur deux lignes, sur une ligne dans Pages | Corrigé : une ligne partout |
| O1′ | importante (réponse rapide) | Liens d'agent sur la journée seulement | Rejeté : période par défaut des trois pages, dite dans le sous-titre (« aujourd'hui ») |
| O7 | mineure | Lien « contient 1808095 » pour un ID | Rejeté : demandé (le nombre est aussi cherché comme numéro), placé après l'appel |
| O8 | mineure | Champ vide : Dashboard actif, Entrée change de page | Corrigé : aucune ligne active avant ↓ |
| O9 | mineure | « HTTP 500 » dans le message | Corrigé : code en infobulle (règle du Dashboard) |
| A5 | mineure | « test · test » sans libellé | Corrigé : « origine X · note Y », note omise si identique |
| A6 | mineure | `blacklist.phonenumber` sans index | Rejeté : base commune en lecture seule ; 2 400 lignes, < 2 ms. Plan corrigé |
| A7 | mineure | Demandes relues en entier à chaque frappe | Corrigé : `name_key LIKE` en SQL |
| D5 | mineure | Dashboard, Live, Assistant sans rubrique | Rejeté : ils sont hors rubrique dans le menu ; en inventer une serait un terme nouveau |
| D6 | mineure | Liste (640 px) plus large que le champ (440 px) | Rejeté : largeur de la palette des marques, nécessaire aux noms longs ; le champ garde sa place dans la barre |
| D7 | mineure | « ⌘K » hors Mac | Corrigé : « Ctrl K » ailleurs |
| D8 | mineure | Pages coupées à 5 sans le dire | Corrigé : 8 pages |
| O2′, A1′ | mineure | « 0893 » affiché « 893 » | Rejeté : le lien Appels cherche bien 893 (règle de la page Appels) ; le titre dit ce que la page fera |

Contrôles après corrections : test e2e « Tout est bon », `ui:check -- / /calls /phonenumbers` sans ✗.

## Tour 2 (01/12) : agent neuf, trois angles
Captures : 15 états, 1440 clair et sombre, 390 (test e2e). Recoupé par l'agent : « Voir les N marques » = page Marques (orange 8, mutuel 19, credit 10), 93 numéros, paramètres d'adresse lus par chaque page cible, contrôleur 0,1 à 37 ms.

| ID | Classe | Remarque | Décision |
|---|---|---|---|
| A1 | bloquante | Numéro partiel : « Voir les N marques » faux (104 contre 110 pour « 0969 ») | Corrigé : règle exacte de BrandController::data (chiffres sans 33/32/49 ni 0, contenus dans le numéro). Recoupé : 110 / 110 |
| A2 | bloquante | « Appels dont le numéro contient 893 » en tête et actif : lien le plus lourd (237 382 appels, 1,2 s) | Corrigé : ce lien passe en dernier groupe |
| A3 | bloquante | Récents : nombres figés (« 195 appels · dernier le … ») | Corrigé : les récents ne gardent un sous-titre que pour des faits fixes (appel, page, source, fournisseur) |
| A4 | importante | « N appels » hors appels de test, la page Appels les compte | Corrigé : compté comme la page Appels |
| A5 | importante | « contient 1808095 » : la page Appels lit 1 à 8 chiffres comme un identifiant (sous-titre vide, Entrée rouvre l'appel) | Corrigé : pas de lien « contient » pour 1 à 8 chiffres sans 0 initial. Écart à la demande (« le nombre comme numéro d'appelant ») : tenu pour 9 chiffres (numéro complet) et pour les saisies qui commencent par 0 ; point ouvert |
| A6 | importante | « fiche existante » : terme inventé | Corrigé : « existe déjà » (mots de Marques demandées) |
| O1 | importante | Plusieurs agents : aucun accès à leurs appels ; « ses alertes » répété | Corrigé : la ligne d'un agent ouvre ses appels du jour, sous-titre = centre ; un seul agent : « Appels de … », « Alertes de … », « Appels à vérifier de … » ; « Voir les N agents » → Appels filtrés sur ces agents |
| O2 | importante | Un de nos numéros : « Appels vers » passait avant sa fiche | Corrigé : Numéros d'abord |
| O3 | importante | Numéro de marque sans libellé dans une recherche par nom | Corrigé : « transfert vers … » partout |
| D1 | importante | Champ vide : les pages du menu répètent le menu | Corrigé : Récents puis « Raccourcis » (vues hors menu) |
| O4 | mineure | « 06 » renvoie des agents | Corrigé : agents par chiffres seulement si la saisie ne commence pas par 0 |
| O6 | mineure | Numéro complet inconnu : « Aucun résultat » | Corrigé : « 06 00 00 00 01 : aucun appel, ni dans le parc, ni sur la liste noire, ni comme numéro de transfert. » |
| D4 | mineure | Companies / Providers en double de Fournisseurs | Corrigé : mots de l'entrée Fournisseurs |
| D5 | mineure | Ligne active au toucher | Corrigé : aucune ligne active sur écran tactile |
| A9 | mineure | Capture sombre de « désactivée » ancienne | Corrigé : recapturée |
| A7 | mineure | Branche `/calls/X` (≥ 1e8) jamais servie | Gardée : identifiants à 9 chiffres que la page Appels ne lit plus comme identifiant |
| A8 | mineure | Résultat de l'appel absent du sous-titre | Rejeté : demanderait de recopier les règles de résultat de CallController ; la fiche est à un Entrée |
| O5 | mineure | Numéro sans source non dit « libre » | Rejeté : la page Numéros n'emploie pas ce mot (colonne « Affiché à » vide) |
| D2 | mineure | Liste coupée au milieu d'une ligne | Rejeté : défilement ordinaire, comme la palette des marques |
| D3 | mineure | Pied « ↑ ↓ choisir… » | Rejeté : même pied que la palette des marques (kit) |

Contrôles : test e2e « Tout est bon », `ui:check -- / /calls /phonenumbers` sans ✗.

## Tour 3 (01/12) : agent neuf, trois angles
Recoupé par l'agent : « Voir les N marques » = page Marques sur 11 saisies ; « Voir les N numéros » = page Numéros (0893 → 93, 0899 → 98) ; appelant 195 = page Appels ; tous les paramètres d'adresse lus ; 4 à 18 ms par saisie ; aucun appelant listé sur un numéro partiel.

| ID | Classe | Remarque | Décision |
|---|---|---|---|
| A1 | bloquante | « affiché à Mehdi » pour un numéro dont l'affichage est fini (la page Numéros n'affiche une source que si attribué, fin réelle à venir, non supprimé) | Corrigé : même règle que PhonenumberController::row |
| A2 | bloquante | Appelant étranger : « 149 appels », la page Appels en montre 0 (elle ne lit que les numéros français) | Corrigé : pas de ligne appelant pour un numéro étranger ; message « +49 … : pas dans le parc, ni sur la liste noire, ni comme numéro de transfert » s'il n'y a rien d'autre |
| A3 | importante | « Voir les 10 agents » menait à des appels | Corrigé : `/agent-alerts?agents=…` (liste des agents) |
| O1 | importante | Ligne d'agent décrite de deux façons | Corrigé : « Appels de dedi010 · Francis » · « Madagascar · aujourd'hui » dans les deux cas |
| D1 | importante | Aucun état de chargement ; boîte vide avant la 1re réponse ; résultats dépassés sans signe | Corrigé : loupe qui tourne pendant la recherche, résultats dépassés en retrait (opacité 55 %), liste masquée tant qu'elle n'a rien à montrer ; état `recherche-chargement` |
| D2 | importante | États manquants (chargement, numéro inconnu, appel inconnu, 1280, téléphone sombre) | Corrigé : états ajoutés ; captures 1440 clair et sombre, 1280 clair, 390 sombre, 390 (écran) |
| A4 | importante | « 0893 » : les marques suivent « contient 893 » (Veepee +32 2 893…) | Rejeté : c'est la règle de la page Marques, gardée pour que « Voir les N marques » soit juste (bloquante du tour 2) ; la changer touche une autre page |
| M1 | mineure | Récent sans sous-titre sur 44 px | Corrigé : une ligne (34 px) pour toute ligne sans sous-titre |
| M2 | mineure | Routage en double (Récents et Raccourcis) | Corrigé : les vues déjà dans les récents sont retirées de « Aller à » |
| M3 | mineure | Récents : liste noire (fait qui change), numéros d'appelants visibles | Corrigé : appelants et inscriptions jamais gardés dans les récents |
| M4 | mineure | « aujourd'hui » trois fois | Corrigé : une fois, sur la première ligne |
| M5 | mineure | Historique du softphone : loupe, rubrique inexistante | Corrigé : icône d'historique, rubrique « Téléphonie » |
| M7 | mineure | Marques au nom fait de chiffres (1001Pneus) introuvables | Corrigé : chiffres seuls (pas un numéro complet) cherchent aussi le nom, comme la page Marques |
| M8 | mineure | Plan : « fiche existante » | Corrigé |
| M9 | mineure | « 07… est sur la liste noire » répète le numéro | Corrigé : « Inscrit sur la liste noire » (mot de la page) |
| M10 | mineure | ID inconnu : « Aucun résultat » | Corrigé : « Aucun appel n° X. » |
| M13 | mineure | Messages sans `role=status` | Corrigé |
| M14 | mineure | « Raccourcis » se lit « raccourcis clavier » | Corrigé : « Aller à » |
| M6 | mineure | « Appels rejetés » ouvre Service en haut | Rejeté : Service n'a pas d'ancre sur ce bloc ; l'ajouter touche une autre page (point ouvert) |
| M11 | mineure | « Voir les N fournisseurs » compte des noms, la page montre aussi les companies d'un provider | Rejeté : 5 au plus aujourd'hui ; point ouvert |
| M12 | mineure | Demandes trouvées par clé seulement (pas les noms entendus) | Rejeté : la clé suffit à retrouver une demande par son nom ; point ouvert |

Contrôles : test e2e « Tout est bon ».

## Tour 4 (01/12) : agent neuf, trois angles
Recoupé par l'agent : « Voir les N marques » = page Marques (orange, 0893, 0612, poste, free), 93 numéros, 195 appels, heures de Paris, 5 à 30 ms, paramètres lus ; garde-fous respectés.

| ID | Classe | Remarque | Décision |
|---|---|---|---|
| A1 | importante | « Voir les 10 agents » → Alertes agents, qui ne liste que les agents ayant une alerte (0 aujourd'hui) | Corrigé : « Appels du jour de ces 10 agents » → `/calls?agent_name=…`, libellé sans liste promise |
| A2 | importante | ⌘K avec une fiche ouverte : palette sous le voile, clavier capturé | Corrigé : ⌘K ignoré quand une fenêtre est ouverte (`modalOpen()` de kit/keys.js) ; testé |
| A3 | importante | « 011 » ne trouvait pas dedi011 | Corrigé : agents par 2 à 4 chiffres, 0 initial compris |
| A4 | importante | Réponse de « orange » arrivée après la frappe de « b » : Entrée ouvrait Orange | Corrigé : la requête en vol est annulée dès la frappe, toute réponse dépassée est ignorée ; testé (« orange b » + Entrée → Orange bank) |
| O1 | mineure | Tactile : la touche OK ne fait rien | Corrigé : ouvre la première ligne |
| O2 | mineure | « aujourd'hui » absent des liens Alertes et À vérifier | Corrigé (contredit M4 du tour 3 : la justesse l'emporte) |
| O3 | mineure | Comptes « Test » en tête des agents | Corrigé : en dernier (règle d'AgentAlertController) |
| O4 | mineure | « Alpha Credit » devant « Credit Agricole » | Corrigé : le nom qui commence par la saisie passe devant celui dont un autre mot commence par elle |
| D2 | mineure | « Aller à » (champ vide) et « Pages » (résultats) | Corrigé : « Aller à » partout ; plan à jour |
| D4 | mineure | « Appels de … » : deux icônes | Corrigé : même icône |
| D5 | mineure | « Aucun appel n° pbx-abc » | Corrigé : « n° » seulement pour un identifiant numérique |
| D6 | mineure | Plusieurs inscriptions sur la liste noire : une seule montrée | Corrigé : « 2 inscriptions » dans le sous-titre ; plan à jour |
| D7 | mineure | Capture téléphone sans émulation tactile | Corrigé : captures 390 tactiles, clair et sombre, champ vide et résultats ; le test vérifie qu'aucune ligne n'est surlignée |
| A5 | mineure | « 0893 » : marques par « contient 893 » (bruit) | Rejeté (déjà tranché au tour 3) : règle de la page Marques, garante du « Voir les N » |
| A6 | mineure | Lien « contient 893 » lourd (1 s) | Rejeté : demandé (le nombre comme numéro), placé en dernier groupe |
| D1 | mineure | Marque récente sans sous-titre ni étiquette | Rejeté : un récent ne garde que des faits fixes (tour 2, A3) |
| D3 | mineure | « Aller à » : 16 lignes, 13 visibles | Rejeté : défilement ordinaire ; les récents passent devant |
| P1 | mineure | Marques demandées pourrait lire `?q=` | Point ouvert : touche une autre page |

Contrôles : test e2e « Tout est bon » ; `ui:check -- / /calls` sans ✗ ; `/phonenumbers` : ✗ apparus à 20:11 dans le bloc « Assignés en ce moment » (LiveNumbers.vue, ParcView.vue), modifiés par un autre chantier pendant ce tour, hors des fichiers de la recherche.

## Tour 5 (01/12) : agent neuf, trois angles
Verdict de l'agent : « oui, à une correction près » (A1). Aucune bloquante. Recoupé : 195 appels, heure de Paris, variantes de saisie, 4 à 20 ms, paramètres lus.

| ID | Classe | Remarque | Décision |
|---|---|---|---|
| A1 | importante | « Réessayer » : « Aucun résultat » affiché pendant la requête ; aucun délai maximal | Corrigé : la requête en cours met la liste en attente (loupe qui tourne, pas de message) ; erreur « délai dépassé » au bout de 10 s |
| A2, A3 | mineure | Plan et commentaires en retard (« Voir les N agents », « pages du menu ») | Corrigé |
| A4 | mineure | Sources et fournisseurs : désactivés pas en dernier | Corrigé |
| A7 | mineure | Entrée en attente : ↓ perdus, ouverture tardive possible | Corrigé : la flèche choisie est gardée ; une Entrée en attente expire après 2 s |
| A9 | mineure | En erreur, « Réessayer » inaccessible au clavier | Corrigé : Entrée relance la recherche |
| A10 | mineure | `aria-expanded` vrai quand la liste est masquée | Corrigé (les messages restent dans la liste : rejet partiel, ils y sont annoncés par `role=status`) |
| O1 | mineure | Agent récent sans « aujourd'hui » | Corrigé : sous-titre gardé (faits fixes) |
| O3 | mineure | « 06 » liste des agents | Corrigé : pas d'agents pour « 0 » ou « 0x » |
| D2 | mineure | Agent, appelant, « Appels vers » : même icône | Corrigé : silhouette pour l'agent |
| D6 | mineure | ⌘K ne referme pas | Corrigé : ⌘K referme ; testé |
| P1 | mineure | Pas de captures 1280 | Corrigé : 1280 clair et sombre |
| A5 | mineure | Nom d'une demande choisi autrement que la page (2 groupes sur 490) | Point ouvert (BrandRequestTriage::rankNames à reprendre) |
| A6 | mineure | « Aucun appel n° X » caché si d'autres résultats | Rejeté : rare (vide aujourd'hui), la ligne Appel absente le dit |
| A8 | mineure | `stopPropagation` dans kit/keys.js | Point ouvert : touche le kit commun (toutes les pages) |
| A11 | mineure | Date d'un appel récent sans l'année | Rejeté : sous-titre figé au clic, l'appel garde son n° ; mineur |
| O2, D1 | mineure | Type d'un récent sans sous-titre ; « fiche n° » inconnu ailleurs | Rejeté : icône du type ; « fiche n° » = identifiant de l'adresse de la fiche (/brands/567/edit) |
| O4 | mineure | Saisie gardée après Échap | Rejeté : voulu, on rouvre la même recherche |
| D3, D4, D5 | mineure | « aujourd'hui » ×3 ; « Liste noire » / « Inscrit… » ; clavier mobile et 100vh | Rejeté (D3 : tranché au tour 4) ; D5 point ouvert |

Contrôles : test e2e « Tout est bon » (dont ⌘K qui referme) ; `ui:check -- / /calls /phonenumbers` sans ✗.

## Tour 6 (01/12) : agent neuf, trois angles
Aucune bloquante. Recoupé : 3 à 36 ms, mêmes règles de numéro que la page Appels sur 6 formes de saisie, aucun appelant sur une saisie partielle.

| ID | Classe | Remarque | Décision |
|---|---|---|---|
| A1 | importante | ↓ pressé pendant la recherche : Entrée ouvrait une autre ligne que la surlignée | Corrigé : flèches ignorées tant que la liste n'est pas à jour ; chaque réponse remet la 1re ligne active ; testé |
| O1 | importante | Une marque ne mène pas à ses appels | Corrigé : nom identique (une seule fiche) → « Appels de Orange · aujourd'hui » (`/calls?brand_name=`) ; testé |
| O2 | importante | Appelant non inscrit : pas d'accès à la liste noire | Corrigé : « Inscrire sur la liste noire » (`/blacklists?inscrire=+33…`, la page ouvre l'inscription ; rien n'est écrit par la palette) ; numéro inconnu : « 06 … : aucun appel, ni dans le parc, ni comme numéro de transfert » en sous-titre ; testé |
| A2 | mineure | Un signe : « Aucun résultat » | Corrigé : rien n'est cherché ni affiché sous 2 signes |
| A3 | mineure | Entrée en attente oubliée après 2 s | Corrigé : gardée jusqu'à la réponse (ou abandonnée sur erreur, délai 10 s) |
| A4 | mineure | `clearTimeout` après un `return` | Corrigé : `finally` |
| A6 | mineure | Lien des agents : désactivés et comptes de test compris | Corrigé : « Appels du jour de ces N agents actifs », N = agents envoyés |
| D3 | mineure | Lignes en retrait cliquables | Corrigé : non cliquables tant que la liste n'est pas à jour |
| D4 | mineure | Aide clavier sur tablette tactile | Corrigé : masquée sans survol |
| A5 | mineure | Messages dans `role=listbox` | Point ouvert (annoncés par `role=status`) |
| A7 | mineure | Pas de limite de requêtes | Rejeté : route interne sous `auth`, 3 à 36 ms ; le lien lourd est un lien, pas une requête de la palette |
| R1, R2 | mineure | Récents : fiches en double, date sans l'année | Rejeté (tranché au tour 5) |
| D1, D2 | mineure | Horloge du seul groupe Récents ; « aujourd'hui » répété | Rejeté : l'horloge distingue l'historique ; « aujourd'hui » tranché au tour 4 |

Contrôles : test e2e « Tout est bon » ; `ui:check -- / /calls /phonenumbers` sans ✗.

## Tour 7 (01/12) : agent neuf, trois angles
Recoupé : 15 saisies de 0,1 à 35 ms ; garde-fous tenus (aucun appelant sur saisie partielle, ni dans les récents ; `LIKE` neutralisé ; route sous `auth`) ; cas de course corrects.

| ID | Classe | Remarque | Décision |
|---|---|---|---|
| A1 | bloquante | « Appels de X » faux pour un nom avec virgule (la page Appels coupe `brand_name` aux virgules : 0 appel au lieu de 81) | Corrigé : pas de ligne pour un nom avec virgule. Le défaut de la page Appels (5 marques, 191 appels) : point ouvert |
| O1 | importante | « credit » : Crédit mutuel caché derrière des fiches mortes, tri alphabétique avec accents | Corrigé : à rang égal, activées, puis transferts sur 30 jours (BrandTransfers, cache 5 min, même ordre que la palette des marques), puis nom sans accents. Crédit mutuel reste après les fiches activées : sa fiche est désactivée (base de dev) |
| A2 | importante | Session expirée : « Réessayer » échoue sans fin | Corrigé : 401 / 419 → « Session expirée. Recharger la page » (Entrée recharge) |
| D2 | mineure | « Orange Belgique » en double : pas de lien vers ses appels | Corrigé : noms identiques réunis avant le test |
| D3 | mineure | « Appels de Orange » récent sans « aujourd'hui » | Corrigé |
| D4 | mineure | « Appels de Orange » | Corrigé : « Appels d'Orange » |
| D5 | mineure | Numéro inconnu : « Inscrire » actif par défaut | Corrigé : pas actif quand c'est la seule ligne |
| A4 | mineure | « de » trouvait Routage (« journal de routage ») | Corrigé : mots vides ignorés dans les mots des vues |
| A5 | mineure | Ancienne erreur affichée sous la nouvelle saisie | Corrigé |
| D1 | mineure | Lignes recalculées pendant le chargement | Rejeté à tort (motif inexact, relevé au tour 8) ; corrigé au tour 8 |
| A3 | mineure | Agents au-delà de 5 désactivés inaccessibles | Point ouvert |
| D6 | mineure | « Aller à » mêle vues et créations | Rejeté : liste courte, libellés à verbe explicites |
| A6 | mineure | Noms d'appels sans fiche (« Orange Pro ») | Point ouvert (données) |

Contrôles : test e2e « Tout est bon » ; `ui:check -- / /calls /phonenumbers` sans ✗.

## Tour 8 (01/12) : agent neuf, trois angles : revue vide
Aucune bloquante, aucune importante. Verdict de l'agent : « digne d'une app pro utilisée toute la journée : oui ». 53 saisies de 0,1 à 38 ms ; cas de course suivis dans le code ; paramètres d'adresse lus par les pages.

| ID | Classe | Remarque | Décision |
|---|---|---|---|
| A1 | mineure | Le rejet D1 du tour 7 était inexact : pendant l'attente, les groupes suivaient la nouvelle saisie | Corrigé : la liste en retrait garde la saisie de la réponse affichée (pages et « Voir… » compris) ; tour 7 annoté |
| A2 | mineure | « ↵ ouvrir » affiché sans ligne active | Corrigé : masqué tant qu'aucune ligne n'est active |
| A3 | mineure | « Inscrire sur la liste noire » proposé pour le numéro de transfert d'une marque | Corrigé |
| A4 | mineure | « 0033 », « +33 78 », « +33 » : tout le parc, 1 123 marques, un agent | Corrigé : rien sous 3 chiffres après l'indicatif ; pas d'agents pour une saisie avec « + » |
| D2 | mineure | « d'Yahoo » | Corrigé : pas d'élision devant y |
| A5 | mineure | « affiché à {source} » jamais vu en capture | Non vérifiable sur la base de dev (aucun numéro attribué avec une fin réelle à venir) : point ouvert, à voir sur la prod |
| A6 | mineure | « 1001 » : l'appel n° 1001 (2023) avant 1001Pneus | Rejeté : un nombre est d'abord un identifiant d'appel (demande) ; 1001Pneus est juste dessous |
| D1 | mineure | Saisie surlignée sur les captures (`select()` des états) | Rejeté : effet de l'état de contrôle ; le test e2e tape au clavier |

Contrôles finaux : test e2e « Tout est bon » ; `ui:check -- / /calls /phonenumbers` sans ✗.

## Bilan
8 tours de revue par des agents neufs (utilisateur, designer, analyste), le dernier vide. Points ouverts : voir plan.md §7.
