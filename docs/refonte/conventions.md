# Conventions des pages refaites (relevé du code, 30/11/2026)

## Décisions ajoutées

- **Alertes agents : couleur des types** (02/12, retour d'un utilisateur : « on perd toutes les couleurs sur les textes » ; relevé avant / après : `nuit-2/alertes-couleurs.md`) : chaque type d'alerte garde une **couleur d'identité**, comme avant la refonte, pour le repérer d'un coup d'œil ; elle ne dit ni gravité ni écart. Une seule table : `KINDS` (`c`) dans `pages/AgentAlerts.vue`.
  - **Marques** (celles du kit, jamais un nombre ou un texte coloré) : carré `.ui-sw` devant le nom du type quand il nomme une rangée (Par type d'alerte, choix de la pastille Alerte) ; carré `.ui-sw.top` au-dessus de l'en-tête de sa colonne (Par agent, Jour par jour : `th.has-sw`, hors du flux, il n'élargit pas la colonne) ; pastille teintée `.ui-ctag` pour une alerte dans une liste (Alertes, Déroulé de la journée), comme les étiquettes de l'ancienne page. Les nombres restent en couleur de texte, zéros et « — » gris ; les rangées d'information du déroulé (début et fin de journée, pauses) restent grises, sans marque.
  - **Teintes** (palette `.ui-sw` du thème, 16 teintes pour 16 types, plus le gris) : Comportement : Appel manqué ambre, Page rechargée bleu, Page fermée violet, Téléphone laissé éteint vert anis (lime), PIN pas retapé fuchsia, Raccroché par l'agent cyan, Transfert dans les 10 s émeraude, Attente de 20 min ardoise ; Technique : Sonnerie perdue bleu ciel, Retiré des appels indigo, Appel libéré sarcelle (teal), Téléphone relancé rose (pink), Coupure réseau orange, Page bloquée pourpre (purple), Micro ou sonnerie vert, Échec de pause jaune ; **gris** = fait qu'on ne sait pas classer (Autre, Sonnerie non vérifiable), un seul sens.
  - **Raisons** : ni rouge ni rose framboise (`red`, `rose`) : rouge = dégradation, seul sens. Dans chaque famille, les huit teintes sont prises une sur deux sur le cercle des couleurs (familles alternées), pour que deux types d'une même famille, montrés ensemble dans Par agent, la liste et le jour par jour, ne se ressemblent jamais ; deux teintes proches (ambre / orange, violet / pourpre, cyan / bleu ciel…) sont toujours dans deux familles différentes, que la colonne Famille et la bascule séparent. L'ardoise (proche du gris) va à Attente de 20 min, type rare, pour ne pas côtoyer « Non vérifiable » dans la même famille. Les teintes d'avant (18 couleurs, dont rouge et rose, cyan deux fois) ne sont pas reprises telles quelles : elles enfreignaient « rouge = dégradation » et « une couleur, un sens ».
  - **Pas de gravité ni de seuil en couleur** : l'ancienne page n'en avait pas (aucun nombre rouge selon une durée) ; les seuils écrits dans les définitions (2 min, 10 s, 20 min, 45 s, 3 sonneries en 10 min) sont ceux de la page de l'agent (voxnode118) et restent dans les infobulles, sans couleur.
  - **Contrôle** : `ui:check` (ui-styles.js) ne regarde la couleur des écarts que dans `.d` et `[data-gap]` : une marque de type n'y est jamais. Le compte des lignes d'en-tête (ui-tables.js) ignore le carré `.ui-sw`.
- **Motifs du poste agent** (passage transversal, 02/12) : les codes écrits par le poste (`client_forgot_to_hangup`, `brand_not_found`…) s'affichent avec les libellés français du poste, partout (fiche d'appel, À vérifier, Alertes agents, export) ; une seule table, `resources/js/lib/motifs.js` et `App\Support\Motifs` ; le code brut en infobulle ; un code inconnu ou un motif tapé par l'agent tel quel.
- **Pied de pagination** (passage transversal, 02/12) : `kit/ListPager` se masque quand tout tient sur une page au plus petit choix de « par page » (sous 50 rangées dans les listes à 50, 100…) ; aucune page ne refait cette règle.
- **Agent** (passage transversal, 02/12) : « dedi031 Léontine » partout (`agentFull`, prénoms partagés par HandleInertiaRequests), y compris Qualité, Centres, Service, Vérifier les transferts et Marques demandées.

- **Plage d'une heure de la journée** (finition 3 de l'harmonisation, 01/12) : « 10–11 » partout (fenêtre d'un jour du Dashboard, Aujourd'hui et fenêtre d'un agent de Live), écrite par `lib/format.js` `hourRange`.
- **Titre d'une fenêtre « objet + vue »** (même finition) : séparateur « · » (« Lundi 19 octobre · heure par heure », « Interne · jour par jour », « dedi004 · Rina », « Appels dégradés · octobre 2026 »).
- **Montant d'une synthèse** (même finition) : à l'euro, au centime sous 1 € (« 0,40 € »), signe « − » : `lib/format.js` `money`, Dashboard et Live ; le montant d'un seul appel reste au centime. Durée cumulée de moins d'une minute mais non nulle : « < 0 h 01 » (`hm`), pas « 0 h 00 » gris.
- **CA pas encore complet** (Live, même finition) : une heure dont la fin est à moins de 45 min garde le CA déjà connu, avec « partiel » (sous la valeur dans la page, devant elle dans la fenêtre d'un agent) ; « — » si rien n'est encore connu ; « CA / appel » « — » ; un appel au CA nul fini depuis moins de 45 min : « — ». La somme des heures fait la Journée et le total des centres.

- **Couleur des écarts** (**décidée le 03/12** par le propriétaire, remplace la proposition du 30/11) : une seule règle sur toutes les pages, une seule fonction, `kit/table.js` `gapTone(sens, valeur, comparée, { pt, good })`, qui rend la classe de la seconde ligne (`.d.bad` rouge, `.d.good` vert, rien sinon). Chaque colonne d'écart déclare son sens (`sense` dans la définition de colonne ; `data-gap` dans la page, lu par `ui:check`) :
  - **Quatre faits distincts, jamais mélangés** (décision du propriétaire du 03/12, d'après l'avis métier de voxnode118) : (1) **notre capacité** : perdus en attendant un agent et attente d'un agent, `bad-up` ; (2) **sonneries non décrochées** (Complètes, Refusées : journal de la file de notre serveur ; Sonnés sans réponse : page de l'agent, source moins complète) : pas une perte pour l'appelant (l'appel reste en file et sonne chez un autre agent), un signal sur les agents et leurs postes, groupe à part « Sonneries non décrochées », jamais additionné aux perdus, `bad-up` ; (3) **comportement de l'appelant** : Avant la file et Moment inconnu, colonnes à part (groupe « Autres non décrochés »), hors des perdus, dans aucun total de « perdus », `neutral` ; (4) **rejets** (numéros inactifs) : bloc à part, `neutral`. Un total qui mêle ces faits (« Non décrochés » du Dashboard et de Live) est `neutral`.
  - **`bad-up`, rouge quand ça monte** : perdus en attendant un agent, en nombre comme en part (Service % des mis en file, Perdus en attendant un agent, Jamais servis, perdus en attendant un agent de la fenêtre d'une demi-heure) ; attente d'un agent (Dashboard Attente d'un agent ; Service 9 sur 10, Médiane, la plus longue ; Centres Attente) ; appels médiocres et dégradés, en nombre et en part (Qualité part des dégradés ; Centres Dégradés, En % des mesurés) ; sonneries non décrochées (Service Complètes, Refusées, Sonnés sans réponse) ; appels à vérifier (À vérifier, écart de part par agent) ; alertes agents ; routages en échec et numéros à corriger (Numéros, Routage : Échecs, Essais en échec, Taux d'échec, échecs et part d'une cause).
  - **`bad-down`, rouge quand ça baisse** : part décrochée ; score audio (Qualité Score, Centres Score et Score audio).
  - **`neutral`, toujours gris, dans les deux sens** : volumes et argent : appels, décrochés (nombre), non décrochés et leur part (Dashboard, Live : total qui mêle perdus et comportement de l'appelant), avant la file et moment inconnu (Service, fenêtres comprises), rejets (Service Rejetés et toutes leurs colonnes, Rejets de la nuit, fenêtres des rejets : nombres, appelants, parts), affichages, CA, CA / appel, reverse, bénéfice, coût, transferts, durées (totale, moyenne, avec l'agent, affichée), ≥ 30 min, heures d'agents, décrochés par heure, parts du temps pointé, occupation, pauses, hors horaires, mis en file et sa répartition par cause, assignations, soldes, agents, parts d'une répartition (part des rejetés par raison). C'est le sens par défaut : une colonne qui ne déclare rien n'est jamais colorée.
  - **Seuil** : celui du Dashboard, gardé comme règle commune : ±10 % de la valeur comparée, ou ±2 pt pour une part, sur l'écart arrondi comme il est écrit (1 décimale) ; une durée, un score ou un nombre pour 100 se jugent aussi à ±10 % de leur valeur comparée. Raison : il était déjà écrit et accepté au Dashboard (« Écart en couleur à partir de ±10 % »), et un petit écart d'un jour à l'autre est du bruit sur ces volumes ; un seul seuil évite qu'un même chiffre soit rouge sur une page et gris sur une autre. Pas de couleur sans valeur comparée ni quand elle est nulle (pas d'écart en %, « nouveau »).
  - **Vert** : seulement où il existait, le Dashboard (`good: true`) : l'amélioration d'un chiffre colorable (non décrochés, part, attente en baisse d'au moins 10 % / 2 pt). Aucune autre page n'en reçoit ; jamais sur un volume.
  - Pas de couleur en mode « Valeur comparée » (une valeur n'est pas un écart), ni le dimanche au Dashboard (`.sun`). Une page qui montre la valeur comparée et met l'écart en infobulle (Alertes agents, bloc Cas d'À vérifier, Fournisseurs) ne colore rien.
  - **Performance CC** n'est pas concernée (contenu gardé tel quel, à la demande du propriétaire).
  - Contrôle : `scripts/ui-styles.js` (dans `ui:check`) : un écart signé en couleur sans sens déclaré, en couleur sur une colonne `neutral`, ou rouge dans le sens d'une amélioration = échec (règle T18 de `regles-pixel.md`).
- **Agent et centre dans une liste d'appels** (finition d'À vérifier, 01/12) : la forme d'Appels : l'agent en `.v`, son centre dessous en gris (`--tx-3`), jamais « agent · centre » sur une ligne ; le centre n'est pas répété quand un seul centre est filtré.
- **En-tête de groupe de colonnes** (`tr.grp`, libellé de groupe sur plusieurs colonnes) : pour un tableau qui répète les mêmes colonnes par plateforme.
- **Heures d'un événement** (finition de Numéros, 01/12) : à la minute (« 23:58 », « 30 sept. 23:58 ») partout ; à la seconde seulement dans le journal de routage et la fenêtre d'un routage (« 23:59:11 », « 30 sept. 23:58:11 » : les routages d'un numéro se suivent à quelques secondes), dit dans l'infobulle de l'en-tête Heure. Un résumé à la minute (fiche d'un numéro) regroupe les lignes identiques de la même minute (« ×6 »).
- **Couple provider · company** (finition de Numéros, 01/12 ; ordre inversé la nuit du 2/12 : « Provider · Company » partout) : une colonne « Provider · Company » sur une ligne, dans les listes comme dans les synthèses (pas de provider en sous-ligne). Exceptions écrites : un bloc où la place va à la réponse (À corriger : Provider seul, company en infobulle) ; une liste dont les rangées ont deux lignes par construction (Audit RSVA : statut et sa date).
- **Période d'une sous-vue** (finition 3 de Numéros, 01/12) : quand le choix de période ne vaut que pour certaines sous-vues, il n'est pas dans la ligne du titre (au-dessus des onglets qu'il sert) mais sur la rangée des onglets `.ui-views`, à droite (`.ui-seg` Jour / Semaine / Mois puis le pas à pas, 34 px comme les onglets ; à la ligne sous la largeur). La ligne du titre ne porte que ce qui vaut pour toute la page, la même dans chaque sous-vue. Une page sans sous-vue garde la période collée au titre (Dashboard). Sources et Marques s'y alignent quand elles ont une période par sous-vue.
- **Compteur d'une sous-vue** (`.ui-views .n`, finition de Numéros, 01/12) : un nombre seul (« Parc 5 », `.bad` en rouge pour une alerte, onglet ouvert compris) ; ce qu'il compte (« 5 numéros à corriger ») dans l'infobulle et le libellé accessible de l'onglet.

- **Ligne de total et plateformes** (harmonisation, finition 1, 01/12) : la ligne de total d'une somme de rangées s'appelle « Total » (Par company, Qualité, En ce moment de Live ; pas de ligne Total des soldes sur Sources : une somme de soldes n'a pas de sens, retour du propriétaire du 02/12) ; quand les rangées sont des périodes, elle porte le nom de la période qui les contient (« Octobre 2026 » au-dessus des jours, « Journée » au-dessus des heures : Dashboard, fenêtre d'un jour, Aujourd'hui et fenêtre d'un agent de Live) ; une rangée qui somme les colonnes s'appelle « Total » même quand ses rangées sont des agents (Live, finition 2 : le nombre d'agents va dans l'infobulle et la bascule). Une rangée « Sans centre » complète un tableau par centre pour que la somme fasse la ligne de total. Plateformes : un seul nom, « Notre serveur » (« chez nous » seulement dans une phrase), toujours dans l'ordre Total, Notre serveur, Voxnode (rangées, colonnes, bascules, filtres).
- **Formats communs** (`lib/format.js`, harmonisation, finition 1) : date d'un événement à l'heure de Paris, jamais celle du navigateur (`dayTime` : « 19 oct. 21:14 », sans virgule) ; accord au nombre (`plural`, `agree` pour un texte reçu avec des « (s) ») ; numéro groupé par deux (`phone`). Durée nulle « 0 h 00 » / « 0:00 » (grise, avec son écart) ; moyenne sur 0 appel « — », sans écart. Pas d'écart pour 0 contre 0. Message d'erreur : `loadError(loadedAt)` : « Impossible de charger les chiffres. » / « Impossible de mettre à jour les chiffres. Ceux affichés datent de HH:MM. » avec « Réessayer » (occupé pendant la tentative), le code (« HTTP 500 ») en infobulle seulement.
- **Formats, finition 2 de l'harmonisation** (`lib/format.js`) : durée cumulée toujours en « h mm » (`hm` : « 0 h 56 », « 1 h 20 », zéro « 0 h 00 » gris : Dashboard, Production et Pauses de Live, périodes d'un agent) ; « 12 min » seulement pour le temps écoulé d'une pause en cours. Note audio : 1 décimale pour une note reçue arrondie au dixième (un appel, la moyenne d'un agent envoyée par voxnode118), 2 décimales pour une moyenne calculée sur les notes (Qualité). Nom d'un agent après son identifiant, en gris, seulement s'il diffère de l'identifiant (`otherName`) ; le centre d'un agent dans une liste : dessous, en gris. Une part dit sa base sous la valeur (« 34,6 % des appels », « 71,2 % du CA ») ; pas de part sous une rangée de reste. Plateforme : toujours le carré `.ui-pf` devant le nom.
- **Ambre** (`--warn`) : seulement le milieu d'une échelle de trois (palier `.mid` du thème, conseil de pause « juste », redémarrage du serveur) ; jamais pour un simple compte (« En attente d'un agent ») ni pour un état transitoire (agent qui change de plateforme : gris).
- **Seuil de couleur** : pas de rouge sur un seuil écrit dans une page sans source (pauses de 20 / 60 min, attente de 120 s : retirés de Live, finition 2) ; un seuil vient de voxnode118, d'un réglage ou du glossaire.
- **Reste d'un tableau** : « Sans centre », « Sans company », « Autres heures » = total − somme des rangées, seulement s'il en reste, nom en gris, en dernier ; ainsi la somme des rangées fait toujours la ligne de total.

Référence pour le plan et les revues de chaque page. La partie 8 liste les incohérences entre pages déjà refaites : à corriger dans une passe d'harmonisation.

## 1. En-tête, titres de blocs, notes

**En-tête de page** (`.ui-head`, T:41-43)
- L'ordre est fixe : `h1.ui-h1`, puis le choix de période collé au titre, puis `.ui-head-aside` poussé à droite.
  - D et Q mettent `<MonthStepper>` (D:323, Q:116) puis un `.ui-head-aside` vide, réservé (D:324-325, Q:117).
  - L met une pastille d'état du service (« Service ouvert · 9:00 – 20:00 ») à la place du choix de période. Son aside contient « Actualisé il y a N s » et le bouton Configuration (L:744-750).
- Le titre de l'onglet est le même que le h1 (`<Head title>`) : « Dashboard », « Qualité audio », « Live ».
- Choix de période :
  - `MonthStepper` : « Novembre 2026 », 13 derniers mois, flèches (kit/MonthStepper.vue:6-8).
  - `DayStepper` : « Aujourd'hui » ou « Lundi 12 novembre », calendrier du navigateur (kit/DayStepper.vue:18-22). Il existe mais **aucune page ne l'utilise**.
- Filtres : `<FilterPills>` seul, sur sa propre ligne, juste sous l'en-tête (D:328, Q:120).
  - Libellés et ordre : Source (groupes), Provider, Company, Marque, Opérateur, Centre, Agent, Plateforme (D:54-63). Q reprend la même liste sans Plateforme (Q:21-29).
  - La pastille « Appels de 10 s et plus » est présente par défaut ; `:duration="false"` la retire (Q:120).
  - « Effacer les filtres » n'apparaît que si un filtre est actif (FilterPills.vue:104).
  - Les filtres vivent dans l'adresse de la page (`useFilters`).

**Titre de bloc** (`.ui-sec`, T:45-48) : `h2.ui-h2`, puis `span.ui-sec-sub` facultatif, puis `.ui-sec-tools` à droite. Un seul niveau de titre par bloc.
- **Sous-titre** : minuscule, sans point final, segments séparés par « · ». Il sert à :
  - la base de comparaison : « vs octobre, à jour égal » (D:423, D:455) ;
  - un compte : « 1 234 marques avec au moins un appel » (D:386) ;
  - une échelle ou une définition : « score sur 4,4 · dégradé : inférieur à 3,1 » (Q:127) ;
  - ce que montrent les colonnes : « chez nous, chez Voxnode et au total » (L:772) ;
  - un mode d'emploi : « clic : sa journée et ses appels » (L:842) ;
  - un rappel : « hier à la même heure : N appels, X € de CA » (L:924).
- **Outils** : bascule `.ui-seg` (« Écart / Valeur comparée »), bouton `.ui-btn` « Colonnes » avec compteur `.ui-cnt` (D:335-346), lien `.ui-more` + chevron (« Toutes les marques › », D:387 ; « Les N appels dégradés, avec les enregistrements › », Q:150), recherche `.find` (L:844).
- **Note** (`p.ui-note`, T:49) : une phrase complète avec point final, **sous** la carte. Elle sert à :
  - une règle de lecture : « Jour comparé à J-7, semaine à S-1. Écart en couleur à partir de ±10 %. » (D:379) ;
  - des définitions de calcul (D:448) ;
  - la portée d'un visuel (D:399) ;
  - un état vide de page : « Aucun appel mesuré sur cette période. » (Q:122).
- Erreurs : « Impossible de … Erreur : … » (L:753, L:801, L:1108).

## 2. Tableaux

Les styles sont dans T:89-120.
- **Carte** : `.ui-card` > `table.ui-table`. `.ui-card.fit` sert pour un petit tableau (Q:174, L:1056).
- **Cellule** : `<td><div class="v">valeur</div><div class="d">ligne dessous</div></td>` (D:363).
  - `.d` garde 16 px même vide, ce qui aligne les lignes (T:102).
  - Colonne de libellé : `.l` à gauche, avec `.lbl` (gras 500) et `.sub` dessous (D:362, D:368).
  - Toutes les autres colonnes sont alignées à droite.
- **Nombre** : `nf()` en fr-FR ; « — » si absent.
- **Part / pourcentage** : deux conventions coexistent.
  - Sous la valeur dans `.d`, en gris, quand c'est la part du chiffre de la même colonne :
    - D : Robots, Service fermé, Sans numéro (D:233-237) ;
    - Q : chaque niveau en % des mesurés (Q:103), couverture « 82 % des décrochés » (Q:80) ;
    - L : Non décrochés, Marge (% marge), Transferts « N à la marque » (L:643-648).
  - Dans sa propre colonne quand c'est un indicateur en soi : « ≥ 30 min » (D:131), « Part » (Q:176).
- **Écart** : `variation()` (D:35-40).
  - « +12,3 % » (évolution) ou « +1,2 pt » (pour un taux), toujours 1 décimale.
  - Signe moins typographique « − ».
  - Écart sous 0,05 : affiché sans signe (« 0,0 % »).
  - Le choix « pt » ou « % » se fait par colonne (`cmp: 'pt'` pour ≥ 30 min, D:131).
- **Valeur comparée** : la bascule `.ui-seg` remplace l'écart par la valeur de la période comparée, au même format (D:42-50, D:335-338).
  - L'infobulle de la cellule donne toujours les deux : « Comparé : 1 234 (+12,3 %) » (D:49).
- **Couleur de l'écart** : relevé du 30/11 dépassé, voir « Couleur des écarts » (décidée le 03/12) en tête de ce document ; les dimanches restent gris (`.sun`).
- **Ligne de total** `.r-total` : fond gris et gras (T:108-109).
  - **En tête** du tableau, avant les lignes : D:361, D:435, D:461, Q:134, L:865, L:930.
  - Libellés : « Novembre 2026 » + sub, « Total », « Journée », « Ensemble », « N agents ».
- **Semaine** `.r-week` : gras, avec un filet au-dessus (T:110-112, D:367).
- **Séparateur de groupe** `.gs` (padding 32 px, T:97) avant chaque famille de colonnes. Groupes de D : volumes | durées | argent (D:129, 137) ; une colonne ratio isolée (D:258).
- **Ligne cliquable** `.r-link` (curseur main + survol). Ligne non cliquable `.r-plain` (survol seul) (T:113-115).
  - Un `title` sur la ligne cliquable seulement dans Q (Q:157, Q:178).
- **Infobulles d'en-tête** : `:title="c.tip"` sur le `th`, avec une définition courte sans point final (D:126-139, L:531-540).
- **Tri** : `th.sortable`, `.sorted` et `ChevronDown` (D:406, L:859).
- **État vide** : `td.l.empty` sur toute la largeur. Textes :
  - « Aucun appel avec ces filtres. » (D:358) ;
  - « Aucun agent. », « Aucun appel en cours. », « Aucune période. », « Aucune mesure sur la période. » (L).
- **Chargement** :
  - Premier chargement : lignes `div.ui-sk`, 10 dans D:357, 3 dans Q:132, 8 dans L:862.
  - Rechargement : `.ui-dim` sur la carte (D:349, Q:129).
- **Colonnes facultatives** :
  - Bouton « Colonnes » avec cases à cocher et compteur (D:64-69, D:339-346).
  - Les colonnes sont insérées à leur place logique, pas en fin de tableau (D:125-136).
  - Leur état est enregistré dans l'adresse de la page (D:75).
- **Petit écran** : l'en-tête n'est plus fixe et le tableau défile dans sa carte (T:149-155).

## 3. Comparaisons (Dashboard seulement)
- Mois : comparé au mois précédent à jour égal. Libellé : « vs octobre, à jour égal » (D:183, D:423, D:455).
- Semaine : S-1 ; jour : J-7. C'est dit dans la note (D:379), pas sur chaque ligne.
- Fenêtre heure par heure : chaque heure comparée au même jour J-7. Libellé : « Chaque heure comparée au lundi 5 novembre » (D:214).
- Fenêtre d'une source : « chaque jour comparé au même jour de la semaine précédente » (D:241).
- Live : seulement « hier à la même heure » dans le sous-titre, sans écart par cellule (L:924). Q : aucune comparaison.

## 4. Mosaïque des marques (Treemap)
- **Encodage** :
  - surface = appels ;
  - couleur = bénéfice par appel, 5 niveaux de même effectif (quintiles), calculés sur les 100 premières marques ;
  - une seule teinte violette, du clair au foncé (D:249-282, T:16-18, rampe `--rk-0..4`, sombre T:34-35).
- **Au-dessus**, à gauche : « Taille : nombre d'appels · couleur : bénéfice par appel » (D:391).
- **À droite** : 5 pastilles avec leurs plages en euros, « ≤ 0,42 € », « 0,42 € – 0,61 € », …, « > 1,10 € » (D:270, D:392-394).
- **Pas** de texte du genre « plus foncé = plus rentable » : la légende par plages suffit.
- **Dessous**, en `ui-note` : « Les 100 marques qui reçoivent le plus d'appels (87 % des appels), en cinq niveaux de même taille. » (D:399).
- **Dans les cases** :
  - le nom, seulement s'il tient ;
  - puis « 0,52 € / appel » et « 1 234 appels » selon la taille (Treemap.vue:80-82, 105-107).
- **Bulle au survol** : Appels, Bénéfice, Bénéfice / appel, CA, Durée moyenne (D:280).
- **Non cliquable** (`cursor: default`). Le tableau des 15 premières marques suit, triable, sans écart (D:401-416).

## 5. Fenêtres de détail (`kit/DetailDialog.vue`)
- **Ouverture** : au clic sur une ligne `.r-link` (un jour, une source, un agent).
- **Titre** : « {objet}, {découpage} », par exemple « Lundi 12 novembre, heure par heure » ou « Franck, jour par jour » (D:214, D:241).
  - Le sous-titre dit la comparaison ou le contexte.
  - Dans L, le titre est « dedi014 · Nom » et le sous-titre « centre · état · journée d'aujourd'hui » (L:1074).
- **Contenu dans D** : un seul `ui-table`, collé aux bords, en-tête fixe à 0, avec une ligne `.r-total` « Journée » en tête (D:476-499).
  - La fenêtre d'une source n'a pas de ligne de total (D:491-498).
- **Contenu dans L** : des faits en `dl.facts` (« Libellé » → valeur, détails séparés par « · »), deux tableaux côte à côte avec un titre `h4`, puis la liste des appels, cliquable vers `/calls` (L:1075-1126).
- **Fermeture** : croix, Échap ou clic sur le voile (DetailDialog.vue:6-7).

## 6. Formats
- **Nombres** : `toLocaleString('fr-FR')`, donc espace fine insécable comme séparateur des milliers (D:18).
- **Pourcentages** : « 12,3 % » (1 décimale dans D et Q, D:23 et Q:17) ; « pt » pour un écart de taux.
- **Euros** : « 1 234 € » sans décimale pour les montants ; 2 décimales pour les ratios par appel (D:19-20).
- **Durées** :
  - Durée totale : « 1 234 h 05 » (`hm`, D:21).
  - Moyenne : « 3:27 », en m:ss (`ms`, D:22).
  - Dans L : `clock` donne « 1:15 » ou « 1:06:40 » (L:31-37) ; `span` donne « 4 h 41 » ou « 12 min » (L:39-43) ; `wait` donne « 1 min 12 » ou « 45 s » (L:45-49).
- **Score audio** : 2 décimales, « 4,27 » (Q:78, L:539).
- **Valeur vide** : « — ». Si une valeur n'a ni écart ni part, `.d` reste vide.
- **Dates dans un tableau** : « Lun 12 » (D:372) ; « 12 nov. 14:05 » (Q:95).
- **Jour en cours** : pastille `.ui-now` « en cours » (D:372).

## 7. Vocabulaire et ton
- **Ton** : français courant, phrases courtes ; minuscule dans les sous-titres, phrase complète avec point dans les notes.
- **Mots du panel** : Appels, Affichages, Durée totale, Durée moy., CA, Reverse, Bénéfice, Company, Marque, Source, Centre, Notre serveur, Voxnode, Non décrochés, Dégradé, Mesurés.
- **Abréviations admises dans les en-têtes** : « moy. », « tot. », « App. / 100 aff. ».
- **Définitions** : dans l'infobulle de l'en-tête (D:126-139), pas en paragraphe.
- **Jamais** :
  - de jargon (« MOS », « écart réel ») ;
  - de seuil ou d'objectif inventé ;
  - de texte temporaire (« depuis le déploiement ») ;
  - de cartes à gros chiffres ou de barres à la place des chiffres (CLAUDE.md, mémoire).

## 8. Incohérences entre Dashboard, Live et Qualité

**Structure des tableaux**

1. **Structure des cellules.** D utilise `div.v` + `div.d` (D:363). L utilise `span.v` sans `.d` dans Agents et En ce moment (L:782, L:869, L:881). Q et L mettent souvent le texte brut dans le `td`, sans `.v` (Q:158-165, L:905-913, L:1044-1049).
2. **Contenu de `.d`.**
   - Dans le tableau des sources de D, `.d` contient un écart dans certaines colonnes (Affichages, Appels) et une part ou « aff. / visiteur » dans d'autres (D:231-237).
   - En mode « Valeur comparée », seules les colonnes à écart changent.
   - Une part en gris ressemble à un écart non coloré, on peut les confondre.
3. **Part : colonne à part ou sous la valeur.** Q montre la part de dégradés dans une colonne « Part » (Q:176) mais la part des niveaux sous la valeur (Q:138). D met « ≥ 30 min » en colonne (D:131).
4. **Position de la ligne de total.** Elle est en tête partout, sauf dans le bloc « Appels » d'En ce moment : « Total en cours » est en **bas** (L:427). Dans le bloc Agents juste à côté, « En ligne » est en tête (L:446).
5. **Libellé de la ligne de total.** « Total » (D), « Ensemble » (Q:88), « Journée » (D:482, L:931), « N agents » (L:866), libellé du mois (D:362).
6. **Pas de ligne de total.** Le tableau Par centre de L (L:941-951), la fenêtre d'une source (D:491) et le tableau des marques de D (D:409) n'en ont pas.
7. **Infobulles d'en-tête.** D les met sur Jour par jour, mais pas sur les sources : les définitions y sont dans une `ui-note` (D:448). Q n'en a aucune et met l'échelle dans l'en-tête (« Excellent ≥ 4,3 », Q:131) et dans le sous-titre (Q:127).
8. **États vides et chargement manquants.**
   - Marques, Sources et Companies de D n'ont ni squelette ni texte vide (D:409, D:434, D:460).
   - Derniers dégradés et Agents les plus touchés de Q non plus (Q:156, Q:177).
   - L n'utilise pas `.ui-dim` lors des rechargements (sauf l'onglet Réseau, L:1022) : il remet des `ui-sk` cellule par cellule (L:780).
9. **`title` sur les lignes cliquables.** Q en met (Q:157, Q:178), pas D ni L.
10. **Tri.** Dans D, le tri est seulement décroissant et l'icône toujours ChevronDown (D:406). Dans L, le sens s'inverse et l'icône tourne (L:574-577, L:1228). La colonne Agent de L est triable mais sans icône (L:856).
11. **Bascules d'état.** Le `.ui-seg` est dans `.ui-sec-tools` dans D (D:335). Dans L, il est sur une ligne à part `.tabs-row`, avec des compteurs (L:847-851, L:892-896).
12. **Tableaux dans les fenêtres.** Dans D, ils sont collés aux bords. Dans L, ils ont un cadre arrondi et un en-tête non fixe (L:1248-1249).
13. **Fenêtre de Q.** Q n'utilise pas `DetailDialog` mais `DegradedCallsDialog` (Q:191), ancien style Tailwind :
    - ligne choisie en `bg-sky-50`, hors thème et marquée (DegradedCallsDialog.vue:166) ;
    - titres en capitales espacées (DegradedCallsDialog.vue:206) ;
    - score « 97 % (4,27) » au lieu de « 4,27 » (lib/quality.js:11-13) ;
    - niveau « mauvais » au lieu de « Dégradé » (lib/quality.js:23 vs Q:66).

**Formats**

14. **Une même durée, deux formats dans L.** L'attente la plus longue s'écrit « 1:12 » dans En ce moment (`clock`, L:413) mais « 1 min 12 » dans Appels en cours (`wait`, L:912-913). Dans l'état d'un agent, un appel en cours s'écrit « 1:12 » et une pause « 12 min » (L:873).
15. **Durée moyenne.** « 3:27 » dans D (`ms`, sans heures, D:22) ; `clock` dans L peut afficher des heures.
16. **Zéro affiché « — ».** `hm` et `ms` de D renvoient « — » pour 0 (test de vérité, D:21-22), alors que `clock(0)` renvoie « 0:00 » dans L.
17. **Décimales des pourcentages.** 1 décimale par défaut dans D et Q (D:23, Q:17) ; **0** dans L (L:29), d'où « 12 % » pour les non décrochés (L:643) contre « 12,3 % » ailleurs.
18. **Dates.** « 12 nov. 14:05 » dans Q (Q:95) ; « 12/11/2026 14:05 » via `dateStyle: 'short'` dans L (L:51, L:982, L:1062).
19. **Score audio.** 2 décimales dans le tableau de Q et dans les agents de L, mais 1 décimale dans la liste des dégradés de Q (Q:95) et dans les appels de la fenêtre agent de L (L:1121).

**Décisions à prendre ensemble pour toutes les pages (relevées sur Service, 01/12)**

26. **Couleur du « — ».** Le Dashboard l'affiche en noir, dans la ligne Total comme dans les autres. Service suit cette règle. Autre choix possible : griser toute valeur absente, comme le demande la revue de Service. À décider une fois, pour toutes les pages.
27. **Gras d'une colonne clé.** Le Dashboard met toute sa colonne clé en gras (Bénéfice, `td.strong`). Service fait de même (« En % » au bloc 1, « Décrochés par heure d'agent » aux Équipes). Autre choix possible : le gras pour la ligne Total seulement. À décider une fois, pour toutes les pages.
28. **Zéros.** Service les grise (`td.zero`, `--tx-4`). Le Dashboard ne le fait pas : « 0 » et « 0 € » y sont noirs (Par company, Sources). Ce n'est donc pas encore une règle du site. À décider avec les deux points précédents.

29. **Alertes de `ui:check` sur les pages déjà refaites (01/12, non corrigées : ces pages ne sont pas touchées).**
    - Dashboard : zéros non grisés (« 0 » dans Affichages par source, « 0 » et « 0 € » dans Par company).
    - Live : zéro non grisé ; « — » de deux couleurs (`--tx` et `--tx-3`), en clair et en sombre.
    - Ces deux pages ne suivent donc pas T8 (`docs/refonte/regles-pixel.md`). À corriger lors de l'harmonisation, avec les décisions 26 à 28.

**Couleurs et seuils**

20. **Seuils du rouge pour la qualité.**
    - Rouge sous 3,6 dans le tableau des agents de L (L:881).
    - Rouge sous 3,1 dans les appels de la fenêtre agent (L:1121) et dans Q.
    - Orange entre 3,1 et 3,6 dans DegradedCallsDialog (lib/quality.js:27-30).
21. **Seuil de l'écart incomplet dans la note.** La note dit « ±10 % » mais le code applique aussi ±2 pt aux taux (D:48 vs D:379).
22. **Hausse toujours en vert.** Une hausse est verte même quand ce n'est pas bon signe (Reverse, Non décrochés). Sans comparaison dans L et Q, la question ne s'y pose pas.

**Vocabulaire**

23. **« Bénéfice » ou « Marge ».** « Bénéfice » dans D (CA − Reverse) ; « Marge » dans L (« CA moins le coût des sources », L:537). À trancher : même chose ou deux calculs différents ?
24. **Libellés différents pour une même chose.**
    - « Appels » : tous les appels dans D, mais les décrochés dans les agents de L (L:531). Le tableau Aujourd'hui de L a « Appels » et « Décrochés » (L:641-642).
    - « Durée moy. » (D) contre « Durée agent moy. » (L:646).
    - « Nous » (agents, En ce moment, L:393) contre « Notre serveur » (appels, Q, L:391).
    - Carré de couleur `.ui-pf` devant la plateforme dans L (L:908), absent dans Q (Q:160).
25. **Rôle du sous-titre.**
    - Dans D, il dit la comparaison.
    - Dans Q, il donne une définition, qui devrait être une infobulle.
    - Dans L, il sert de mode d'emploi (« clic : … », « les appels terminés restent 2 min, grisés »).
    - L ajoute des notes d'explication longues dans `.card-tools` (L:995, L:1027), contraires à la règle « pas de paragraphe d'aide ».
    - Dans D, la base de comparaison « vs octobre, à jour égal » est écrite deux fois dans le même tableau Jour par jour (sous-titre de la ligne du mois, D:183) et une fois sur chaque bloc suivant (D:423, D:455).

Je n'ai modifié aucun fichier.
**Correction du 03/12 (propriétaire, après la mise en prod) :** sur le Dashboard, les volumes et l'argent (appels, affichages, durée, CA, reverse, bénéfice) sont de nouveau en couleur : vert quand ils montent, rouge quand ils baissent (`bad-down` avec `good`), à ±10 %. Le but est de voir d'un coup d'œil si la journée se passe bien. Non décrochés reste en gris (total mêlé) ; l'attente d'un agent reste en `bad-up` ; le dimanche reste sans couleur.
