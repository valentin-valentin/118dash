# Recherche globale (palette ⌘K) : plan

## 1. Qui, quand, pourquoi
Toute l'équipe, toute la journée, depuis n'importe quelle page : « je tiens un identifiant, un numéro ou un nom, j'y vais ». Remplace le champ « Rechercher un appel » de la barre du haut, qui ne savait faire qu'un ID ou un numéro d'appelant (vers /calls).

Questions, dans l'ordre :
1. Cet identifiant d'appel existe-t-il, et c'est quel appel ? → sa fiche.
2. Ce numéro, c'est quoi ? Un des nôtres (fiche Numéros, ses appels), un appelant (ses appels, sa liste noire), le numéro de transfert d'une marque ?
3. Ce nom, c'est quelle marque (nom ou autre nom, désactivée ou non), une demande de marque en attente, un agent, une source, un fournisseur, une page ?

## 2. Ce que la palette trouve (SearchController, GET /data/search?q=, lecture seule)
| Saisie | Groupe | Ligne | Ouvre | Requête |
|---|---|---|---|---|
| 1 à 9 chiffres sans 0 initial, « #123 », « n° 123 » ; uuid / pbx-… | Appels | Appel n° X · date, marque, agent ; inconnu : « Aucun appel n° X. » | `/calls?call_id=X` (fiche dans la liste, comme avant) ; `/calls/X` au-delà de 8 chiffres | `calls` par clé primaire ; `voxnode_id` (index unique) |
| Numéro complet (PhoneNumber::normalizeFr : +33, 0033, 0…, espaces ; étranger « +32 … », « 0032 … ») | Appels | appelant français : « Appels de 06 12 34 56 78 · N appels · dernier le … » (comptés comme la page Appels ; pas pour un numéro étranger, que la page Appels ne sait pas chercher) ; un de nos numéros : « Appels vers 08 … · toutes dates » (sans nombre : `calls.called` n'a pas d'index, 1 s pour compter ; `phonenumber_id` en oublie : 537 contre 752 mesurés) | `/calls?q=+33…&period=all` (règle de lookup de la page Appels : l'appelant, ou l'appelé si c'est un de nos numéros) | `calls.caller =` (index `calls_caller_index`), |
| | Numéros | le numéro du parc (supprimé : étiquette), company · provider · affiché à {source} (mots et règle d'affichage de la page Numéros : attribué, fin réelle à venir) | `/phonenumbers?numero={id}` | `phonenumbers.phonenumber =` (index) |
| | Liste noire | non inscrit (numéro français, pas un des nôtres) : « Inscrire sur la liste noire » → `/blacklists?inscrire=+33…` (lien ; rien n'est écrit) ; inscrit : « Inscrit sur la liste noire » · N inscriptions s'il y en a plusieurs · depuis le … · origine · note | `/blacklists?numero=+33…` (la page ouvre la fiche) | `blacklist.phonenumber =` (2 400 lignes, sans index : < 2 ms) |
| | Marques | marque(s) dont c'est le numéro de transfert (français ou étranger) | `/brands/{id}/edit` | fiches gardées en cache (clé BrandIndex::version) |
| Numéro partiel (4 chiffres et plus) | Appels (en dernier : lien large) | « Appels dont le numéro contient X » (X = chiffres que cherche la page Appels, sans 0 ni +33) ; aucun appelant listé. Pas pour 1 à 8 chiffres sans 0 initial : la page Appels les lit comme un identifiant | `/calls?q=X&period=all` | aucune (la page Appels cherche) |
| | Numéros | numéros actifs du parc, règle de la page Numéros (Phonenumber::searchFragment : « 0893 » = commence par +33893) ; « Voir les N numéros », N = ce que la page affichera | `/phonenumbers?q=saisie` | `LIKE` sur 1 165 lignes |
| | Marques | numéros de transfert, règle de la page Marques (BrandController::data : chiffres sans 33/32/49 ni 0, contenus) ; « Voir les N marques » | fiche ; `/brands?search=` | cache |
| Texte (2 signes et plus ; chiffres seuls hors numéro complet : aussi le nom, comme la page Marques) | Marques | nom ou autre nom (BrandName::key : casse, accents, & ignorés) ; désactivées comprises, étiquetées ; fiches identiques départagées par « fiche n° » ; nom identique (un seul nom, sans virgule : le filtre Marque de la page Appels coupe aux virgules) : aussi « Appels d'Orange · aujourd'hui » (`/calls?brand_name=`) ; « Voir les N marques » | fiche ; `/brands?search=` | cache des fiches |
| | Marques demandées | demandes en attente regroupées par clé, « N appels · depuis le … » (mots de la page Marques demandées) ; étiquette « existe déjà » (mots de la page Marques demandées) si une fiche porte déjà ce nom ; « Toutes les marques demandées » (la page ne lit pas de recherche dans l'adresse) | `/brands/requests?key=` | `brand_requests` en attente, `name_key LIKE` |
| | Agents | « Appels de dedi003 · Nathan » · centre · aujourd'hui ; un seul agent trouvé : aussi « Alertes de … », « Appels à vérifier de … » (aujourd'hui) ; comptes de test en dernier ; plus de 5 : « Appels du jour de ces N agents actifs » (désactivés et test exclus) | `/calls?agent_name=` ; `/agent-alerts?agent=` ; `/calls-to-review?agent=` ; `/calls?agent_name=a,b,…` (paramètres lus par les pages, useFilters) | table `agents` (identifiant voxnode, prénom) |
| | Sources | nom | `/sources/{id}` ; `/sources?q=` | 11 lignes |
| | Fournisseurs | companies et providers (désactivés étiquetés) | `/suppliers?company=` / `?provider=` ; `/suppliers?q=` | ~30 lignes |
| | Aller à | menu et vues (Soldes → `/sources#mouvements`, Routage → `/phonenumbers?vue=routage`, Assignations, Audit RSVA, Ajouter des numéros, Marques demandées, Demandes traitées, Vérifier les transferts, Appel de test, API des sources, Historique du softphone, Rapport des centres, Appels rejetés → `/service`… ; « companies », « providers » mènent à Fournisseurs) | l'adresse | dans le navigateur (lib/search.js ; menu d'AppLayout) |

Ordre : dans chaque groupe, identique > le nom commence par la saisie > un autre de ses mots commence par elle (« poste » → La Poste) > contient ; activés d'abord ; marques à rang égal : le plus de transferts sur 30 jours (BrandTransfers, comme la palette des marques), puis le nom sans accents. Les groupes se rangent par leur meilleur résultat (une page au nom identique passe devant les marques), à égalité dans l'ordre du tableau. 5 lignes au plus par groupe (8 pour les pages).

Champ vide : Récents (5 derniers résultats ouverts, localStorage de ce navigateur, try/catch ; sous-titre gardé seulement s'il ne change pas : jamais un nombre ; jamais un appelant ni une inscription sur la liste noire) puis « Aller à » : les vues hors menu (le menu est déjà à gauche), sans celles déjà dans les récents.

Numéro français inconnu : ligne « Inscrire sur la liste noire », sous-titre « 06 … : aucun appel, ni dans le parc, ni comme numéro de transfert ». Moins de 2 signes : rien n'est cherché.

## 3. Forme
- Le champ de la barre du haut devient le champ de la palette (role=combobox, aria-activedescendant) ; la liste (role=listbox, groupes role=group) s'ouvre dessous, 640 px ; au téléphone, toute la largeur sous la barre.
- Lignes comme la palette des marques (kit/BrandPicker) : icône du type (celle du menu pour une page), titre (« … » s'il est long, étiquette gardée), sous-titre gris, étiquette `.ui-tag` (désactivée, supprimé, existe déjà) ; ligne active `--acc-bg` + filet `--acc`. Pages et lignes sans sous-titre : une ligne (34 px), rubrique à droite. Recherche en cours : la loupe tourne, la réponse précédente reste en retrait ; liste masquée tant qu'elle n'a rien à montrer. Titres de groupe `.ui-pop-sec`. « Voir les N… › » en lien.
- Champ vide (et écran tactile) : aucune ligne active tant qu'on n'a pas pressé ↓ ; au tactile, la touche OK ouvre la première ligne. Raccourci rappelé : ⌘K sur Mac, Ctrl K ailleurs.
- ⌘K ne fait rien quand une fenêtre est ouverte (`modalOpen()`). Une réponse dépassée est annulée dès la frappe et ignorée ; ↑ ↓ attendent la liste à jour ; une Entrée tapée avant la réponse ouvre la 1re ligne de la réponse (rien en cas d'erreur, délai 10 s).
- Clavier par la pile `kit/keys.js` (modale tant que la palette est ouverte) : ↑ ↓, Entrée (attend la réponse si on tape vite), Échap. ⌘/Ctrl + clic : nouvel onglet.
- Saisie envoyée 150 ms après la dernière touche, réponse précédente annulée (AbortController) ; l'ancienne réponse reste affichée jusqu'à la nouvelle (pas de clignotement).
- Messages : « Aucun résultat pour « X ». » ; session expirée (401, 419) : « Session expirée. Recharger la page » ; erreur : « Impossible de chercher. Réessayer » (lien dans la phrase, règle du kit ; le code en infobulle, comme le Dashboard).

## 4. Garde-fous
- Un appelant n'apparaît que si la saisie est son numéro complet ; un numéro partiel ne donne qu'un lien vers la page Appels.
- Aucune écriture, aucune route d'API (routes/api.php non touché), une seule route : `GET /data/search`.

## 5. États déclarés (Dashboard, `window.__uiStates`, développement)
`recherche` (vide), `recherche-recents`, `recherche-appel`, `recherche-numero-du-parc`, `recherche-numero-partiel`, `recherche-numero-etranger` (fiches en double), `recherche-appelant` (avec liste noire), `recherche-marque` (« Voir les 8 marques »), `recherche-nom-long` (77 signes), `recherche-desactivee`, `recherche-agent`, `recherche-agents`, `recherche-page`, `recherche-aucun`, `recherche-numero-inconnu`, `recherche-appel-inconnu`, `recherche-chargement`, `recherche-erreur`.

## 6. Vérification
- `node tests/e2e/recherche.mjs` (Playwright, serveur Vite lancé) : ID, numéro du parc et ses appels, appelant + liste noire, numéro partiel sans appelant, numéro étranger, marque + « Voir les N », agents + « Voir les N agents », agent (3 liens), pages Soldes et Routage, Entrée tapée avant la réponse, récents, aucun résultat, téléphone 390 px ; temps mesurés.
- `npm run ui:check -- / /calls /phonenumbers`.

## 7. Points ouverts
- « affiché à {source} » : règle de la page Numéros reprise, mais aucun cas dans la base de dev ; à voir sur la prod.
- Pas de passage par voxnode118 : la palette ne lit que des données déjà définies par les pages cibles (aucune nouvelle définition).
- Un de nos numéros qui appellerait lui-même : seule la ligne « Appels vers » est donnée (la page Appels cherche alors l'appelé).
- « Le nombre comme numéro d'appelant » pour 1 à 8 chiffres sans 0 initial : impossible tant que la page Appels lit ces saisies comme un identifiant (CallController::idOf) ; tenu pour 9 chiffres et pour les saisies en 0….
- Page Appels : `brand_name` coupé aux virgules (5 marques, 191 appels dans la base de dev) ; noms d'appels sans fiche (« Orange Pro »).
- Agents désactivés au-delà des 5 lignes : sans accès depuis la palette. kit/keys.js : `stopPropagation` (pas `stopImmediatePropagation`).
- Liens agent : journée en cours (période par défaut des trois pages), dit dans le sous-titre.
- « Appels rejetés » ouvre Service en haut (pas d'ancre sur le bloc). « Voir les N fournisseurs » compte des noms (la page montre aussi les companies d'un provider). Demandes trouvées par leur clé, pas par les noms entendus.
- « Voir les N marques demandées » impossible tant que la page Marques demandées ne lit pas de recherche dans l'adresse.
