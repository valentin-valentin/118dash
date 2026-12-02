# Nuit 2 : corrections du groupe Appels, À vérifier, Alertes agents, Liste noire

Passage unique, sans revue par d'autres agents. Chaque remarque retenue, corrigée ou non, avec sa raison.

## Appels

1. **Marque à ~100 px en Mois / Semaine (1440)** : corrigé. Sur plusieurs jours, la colonne Date garde la largeur d'une heure : l'heure sur la ligne, le jour dessous en gris (« 21:24 » / « 19 oct. », l'année ajoutée hors de l'année en cours, colonne de 80 px dans ce cas). Le téléphone garde la date entière sur la ligne. Bénéfice ramené de 118 à 96 px : la largeur de « 99 999 sans reverse » n'avait plus lieu d'être (les appels sans reverse sont dans l'infobulle ; la sous-ligne est « CA 328 649 € »). Mesuré à 1440 : Marque à 128 px en Jour comme en Mois (« GLS (principal) » entier) ; elle était à ~142 px en Jour avant la remarque 13 (prénom dans la colonne Agent, +36 px).
2. **Fiche ouverte par lien** : corrigé. `/data/calls?locate=<id>` : le serveur calcule la position de l'appel dans le tri et les filtres courants (identifiants du jour triés, `CallController::data`) et renvoie sa page ; la page est écrite dans les filtres sans relire la liste, la rangée est amenée au centre. Vérifié sur `/calls?appel=1785235` (16:00:16) : liste « 3 051–3 100 sur 4 823 » (16:05 → 15:59), boutons ‹ › présents. Une relecture inutile de la liste est évitée aussi quand seules les colonnes changent.
3. **« Inscrire à la liste noire » sans quitter la fiche** : corrigé. Nouveau `components/calls/BlacklistEnroll.vue` (ConfirmDialog du kit posé sur la fiche) : numéro pré-rempli et modifiable, origine, note, « Inscrire » ; même route que la page Liste noire (`POST /data/blacklists`). Après l'inscription, la fiche relit l'inscription en base et affiche la marque « Liste noire » et « inscrit le … · origine … · note … » (forme existante de la fiche, identique à celle d'un numéro déjà inscrit ; À vérifier : « Liste noire : depuis le … »). Même comportement dans la fenêtre d'À vérifier. Les raccourcis de page (← →, J / K) sont ignorés pendant que la petite fenêtre est ouverte. Essai : inscription faite dans une transaction annulée (voir Preuves).
4. **Export sans remarque ni motif** : corrigé. « Remarque de l'agent » et « Motif » ajoutés au groupe « L'appel » (fenêtre d'export et `EXPORT_COLUMNS`), mêmes mots que le filtre (« Raccroché par l'agent », « Signalé par l'agent », « Service impossible à rendre »). Motif : celui écrit par l'agent ; codes du signalement traduits comme À vérifier (« Le client est suspicieux », « … insultant ») ; plusieurs remarques (37 appels en base) : chaque motif précédé de sa remarque. Un choix de colonnes déjà enregistré dans le navigateur garde ses cases : les deux nouvelles y sont décochées.
5. **Source · company · provider coupés** : corrigé. Trois faits sous Numéro appelé, un par ligne, chacun avec sa couleur (EntityName) ; « — » gris quand le numéro n'en a pas.

## À vérifier

6. **Valeur brute comparée sous la part** : corrigé. Bloc Cas : le nombre, sa part, puis le nombre de la période comparée (J-7, S-1, 4 semaines) ; l'écart de la part en points passe dans l'infobulle (« Écart de la part : +0,12 pt »). Une seule précision par rangée : 2 décimales dès qu'une part y est sous 1 % (sur l'une ou l'autre période), sinon 1. 0 contre 0 : rien dessous (règle A14 de Service). Par agent garde l'écart en points sous la Part (non demandé).
7. **Liste au téléphone** : corrigé. Colonne Cas : le cas (seulement s'il diffère du filtre) et « +N », puis le motif seul, en entier, sur autant de lignes qu'il faut ; avec un filtre sur ce cas, le motif seul. Sous l'heure : l'agent (identifiant et prénom), puis son centre sur sa propre ligne, jamais coupé (trois lignes au téléphone, choix assumé : le centre et le motif entiers plutôt que coupés). Colonne Cas à 170 px : 52 + 136 + 170 = 358 px, la largeur utile à 390.
8. **Liste noire du bloc Cas décalée** : corrigé par 6 : chaque case a ses trois lignes, vides ou non (espace insécable) ; « — » sur la ligne de la valeur comparée quand elle ne se compare pas, rien pour 0 contre 0.
9. **« 50 par page » pour 26 rangées** : corrigé, pied masqué jusqu'à 50 rangées comme Appels. Non fait dans le kit (ListTable) pour ne pas changer les pages des autres agents cette nuit : à décider (voir questions).

## Alertes agents

10. **`prepose9TEST` compté comme agent** : **règle non élargie, question pour le propriétaire.** La règle des comptes de test est maintenant une seule fonction, `App\Support\Agents::isTest` (test + chiffres, ou prénom « Test »), utilisée par Alertes agents (centre « Test ») et la recherche du haut ; elle n'existait nulle part ailleurs : Appels, À vérifier, Service, Centres, Performance CC excluent les **appels** de test par `calls.is_test` (Call::excludeTests), une autre règle, posée par voxnode118. Seul compte qui changerait de catégorie avec « contient TEST » :
   ```sql
   SELECT voxnode_username, name FROM agents WHERE voxnode_username LIKE '%test%' COLLATE utf8mb4_general_ci;  -- dedi002 Test, prepose998 Test, test01, test02 déjà en Test ; prepose9TEST Meriem changerait
   SELECT DATE_FORMAT(called_at,'%Y-%m') m, COUNT(*), SUM(duration_transfer>0) FROM calls WHERE agent_name='prepose9TEST' GROUP BY m;
   ```
   Résultat : 33 885 appels, tous `is_test = 0`, de février 2024 au 19/10/2026, 959 décrochés en octobre dont 731 transférés, 1 000 à 1 800 par mois. C'est un poste qui travaille (Meriem, centre Maroc), pas un compte de test : le ranger dans « Test » retirerait ses alertes de la vue par défaut et ne correspond à aucun fait en base. La règle de la remarque se pose en une ligne dans `Agents::isTest` si le propriétaire confirme.
11. **Raccrochés à « — »** : infobulle complétée seulement (« … ; les raccrochés de chaque appel sont dans À vérifier »). Source inchangée (question pour le propriétaire).
12. **S-1 sous le Total de Par agent** : corrigé. Sous le Total de la ligne Total : la valeur comparée de Par type d'alerte (semaine du 12/10 : 467, dessous 588, comme Par type d'alerte ; les centres 486 + 100 + 2 = 588). Avec le filtre Alerte, la ligne Total ne compte que les agents de ces types : rien dessous (la valeur de la page ne s'y compare pas).
13. **Même forme d'agent partout** : corrigé. « dedi031 Léontine » (identifiant et prénom de la table agents, `App\Support\Agents::names`, la source d'Alertes agents), le centre dessous quand la colonne le montre. Une seule règle d'affichage, `lib/calls.js` `agentFull` / `firstName` (prénom omis s'il répète l'identifiant ou si c'est un code de poste « CC5-3 »). Appliqué : Appels (colonne, fiche, lecteur, Appels de ce numéro, sous-titre), À vérifier (liste, Par agent, fenêtre, historique, lecteur, filtre Agent), Alertes agents (classement : le centre passe dessous ; liste ; titre de la fenêtre ; filtre Agent), et la fiche d'un numéro de Liste noire. Colonne Agent d'Appels : 136 px (« dedi019 Fandresena » entier ; « prepose9TEST Meriem » coupé « … », entier en infobulle).
14. **Fenêtre de l'agent** : corrigé. Phrase « clic sur un jour : son déroulé » retirée ; tout jour sans travail ni décroché est grisé (samedi compris ; un dimanche travaillé ne l'est plus).

## Liste noire

15. **Ses appels** : corrigé. Colonne Résultat (règle du serveur `CallController::outcome`, mêmes mots que « Appels de ce numéro »). L'écoute ▶ y était déjà (Avec l'agent et Transfert). Un clic sur une rangée ouvre la fiche de l'appel sur place, avec `CallSheet` (sans duplication), par-dessus la fiche du numéro ; dans l'adresse (`?appel=`). Tableau élargi à 1 208 px (fenêtre 1 250).
16. **« Rejetés »** : corrigé après lecture de la définition (disabled_calls : appel arrivé sur un de nos numéros non routés, glossaire §5). En-tête « Sur numéro inactif » sur deux lignes (th.w2 du kit), infobulle « Sur numéro inactif : … » ; section de la fiche « Ses appels sur numéro inactif », colonne « Numéro appelé » ; recherche d'un numéro non inscrit : « N appels sur numéro inactif ». « rejeté · » reste devant la date de Dernier appel (largeur), son infobulle dit « arrivé sur un numéro inactif ».
17. **Phrase de l'en-tête** : corrigé, mêmes chiffres : « 21 ont rappelé, dont 4 seulement sur des numéros inactifs ».

## Outil

- `scripts/ui-check.mjs` : le contrôle du survol saute un tableau de la page placé sous une fenêtre ouverte (adresse d'une fiche) : la souris ne peut pas l'atteindre ; ceux de la fenêtre restent contrôlés. Faux « ✗ » sur `/calls?appel=…`, présent avant ces corrections.
- Appels : le numéro appelé « 118500 » (sans +33, 44 appels le 12/10) n'est pas le nom de la source 118500 : `data-ui-ok` sur cette case (faux « nom sans sa couleur »).

## Preuves

- `php -l` : CallController, CallReviewController, AgentAlertController, BlacklistController, SearchController, Support/Agents : sans erreur.
- `npm run ui:check -- /calls '/calls?period=month&month=2026-10' '/calls?appel=1785235' /calls-to-review /agent-alerts /blacklists '/calls-to-review?date=2026-10-19' '/agent-alerts?period=week&week=2026-W42'` : aucun ✗ (clair et sombre, états compris).
- `node tests/e2e/liens.mjs` : « Tout est bon ».
- Inscription simulée (script PHP, transaction annulée) sur l'appel 1785001 : `POST /data/blacklists` avec « 06 00 00 00 07 » → created 1 ; la fiche d'Appels et la fenêtre d'À vérifier relisent l'inscription (origine, note, date) ; après annulation, 0 inscription pour ce numéro. Effet de bord : le compteur auto-incrément de `blacklist` (dev) a avancé d'un.
- Captures 1440 clair et 390 relues en pleine résolution (tuiles) : Appels Mois et Jour, fiche par lien, petite fenêtre d'inscription ; À vérifier bloc Cas et liste au téléphone (avec et sans filtre Raccroché) ; Alertes agents classement, liste, fenêtre de l'agent ; Liste noire liste, fiche, fiche d'un appel. États ajoutés pour les relire : `fiche-inscrire` (Appels), `fenetre-inscrire` (À vérifier), `fiche-appel` (Liste noire).

## Questions pour le propriétaire

- Remarque 10 : `prepose9TEST` (Meriem) est-il un compte de test ? Les faits disent non (33 885 vrais appels).
- Pied de liste masqué jusqu'à 50 rangées : le poser dans le kit (ListTable) pour toutes les pages, Alertes agents comprise ?
- Motifs « Service impossible à rendre » et anciens motifs de raccroché : codes bruts (`brand_not_found`, `client_forgot_to_hangup`) affichés tels quels dans la fiche, À vérifier et l'export ; à traduire avec les libellés du poste (voxnode118) ?
