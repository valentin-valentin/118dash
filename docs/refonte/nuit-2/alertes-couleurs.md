# Alertes agents : couleurs, avant / après (02/12)

Retour d'un utilisateur, transmis par le propriétaire : « Sur le système des alertes agents, on perd toutes les couleurs sur les textes (hormis les liens bleus, et du gris). »

Référence « avant » : `git show 183f288:resources/js/pages/AgentAlerts.vue` (identique à 531edf7 du 13/11, dernière version avant la refonte). Version plus ancienne (fa6dab3, 9/11) : seul « Rechargement » était en rouge (nombres et libellé), remplacé le 13/11 par une couleur par type.

## 1. Inventaire de l'ancienne page

| Élément | Couleur | Sens | Où |
|---|---|---|---|
| Type d'alerte (18 types) | une teinte par type : texte foncé + fond clair (étiquette), pastille vive (point) | identité du type, pour le repérer d'un coup d'œil | cases à cocher des types (point + nombre), liste des alertes (étiquette), fil de la fenêtre agent (étiquette) |
| Nombre par type, classement | texte de la teinte du type, gras ; 0 en gris clair | identité (lien visuel avec la case du type) | classement par agent (une colonne par type) |
| Nombre par type, cases | teinte du type si coché et non nul, sinon gris | identité | cases à cocher des types |
| Teintes par type | Comportement : Manqué orange, Rechargement **rouge**, Page fermée violet, Téléphone jaune, PIN rose (pink), Raccroché **rose framboise (rose)**, Transfert fuchsia, Attente ambre, Autre gris. Technique : Sonnerie bleu ciel, Disjoncteur bleu, Fantôme sarcelle, Téléphone relancé cyan, Réseau ardoise, Page indigo, Micro vert anis, Pause **cyan (2e fois)**, Non vérifiable gris | identité ; rouge et rose sans sens de gravité | partout ci-dessus |
| Famille dans le fil | Comportement : étiquette noire ; Technique : gris moyen ; Journée (pauses, début) : gris clair | famille de l'événement | fil de la fenêtre agent |
| Rangées pauses / début de journée | texte gris | information, pas une alerte | fil de la fenêtre agent |
| Incident collectif | bandeau ambre, icône triangle | avertissement : souci de notre côté | au-dessus du classement (famille Technique) |
| Erreur de chargement | fond rouge clair, texte rouge | erreur | page, fenêtre agent |
| Lien « Voir l'appel » | gris souligné | lien | liste, fil |
| Noms d'agents | presque noir | — | classement, liste |
| Centre | gris, sous le nom | — | classement |
| Durées, seuils dépassés, gravité | **aucune couleur** (pas de seuil coloré, pas de gravité) | — | — |
| États (en cours, terminé) | aucune couleur (« en cours » écrit en texte) | — | fil |

## 2. Page refaite avant ce passage

Tout le texte en couleur de texte ou gris : plus aucune teinte de type (choix du plan, `alertes-agents/plan.md` l. 111 : « 18 couleurs pour 18 sortes : une couleur n'a plus de sens »). Colonne Famille du déroulé en texte gris (revue O4). Erreurs : bandeau d'erreur du kit (rouge). Liens : bleu du kit. Incidents collectifs : lien « N incidents collectifs › » et fenêtre, sans ambre.

**Disparu** : l'identité de couleur de chaque type (étiquettes de la liste et du fil, points des cases, nombres colorés du classement), l'étiquette noire / grise de famille dans le fil, le bandeau ambre des incidents.

## 3. Avant / après

| Où | Avant (183f288) | Page refaite (avant ce passage) | Après |
|---|---|---|---|
| Liste des alertes, colonne Alerte | étiquette teintée du type | texte noir | **pastille teintée `.ui-ctag`** de la teinte du type (point + nom) |
| Déroulé de la journée (fenêtre agent), colonne Événement | étiquette teintée du type | texte noir | **pastille teintée** ; pauses, début et fin de journée en gris, sans marque (comme avant) |
| Déroulé, colonne Famille | étiquette noire / grise | texte gris | inchangé (gris) : la famille se lit déjà par la bascule et la colonne ; une 2e couleur par famille donnerait deux sens à une couleur |
| Par type d'alerte (remplace les cases à cocher) | point de la teinte devant le libellé | rien | **carré `.ui-sw`** devant le nom du type |
| Par agent, en-têtes des types | nombres de la teinte du type | rien | **carré au-dessus de l'en-tête** (`.ui-sw.top`), même hauteur pour toutes les colonnes, hors du flux (n'élargit pas la colonne : le tableau tient à 1 440) |
| Par agent, nombres | teinte du type, gras | couleur de texte, zéros gris | inchangé : un nombre coloré se lirait comme un écart ou une alerte (rouge = dégradation, convention des écarts) |
| Fenêtre agent, Jour par jour, en-têtes des types | — | rien | **carré au-dessus de l'en-tête** (même règle) |
| Pastille de filtre Alerte (choix) | point de la teinte | rien | **carré** devant chaque choix |
| Teintes | 18, dont rouge (Rechargement), rose framboise (Raccroché), cyan deux fois | — | 16 teintes distinctes, sans rouge ni rose framboise ; gris = « on ne sait pas classer » (Autre, Non vérifiable). Liste : `conventions.md`, « Alertes agents : couleur des types » |
| Incident collectif | bandeau ambre | lien + fenêtre | inchangé : l'ambre est réservé au milieu d'une échelle de trois (`conventions.md`, « Ambre ») ; l'incident n'est pas un niveau |
| Seuils, gravité | aucune couleur | aucune | aucune : rien à reprendre, aucun seuil coloré n'existait ; les seuils des définitions (2 min, 10 s, 20 min, 45 s, 3 en 10 min) viennent de la page de l'agent et restent dans les infobulles |
| Erreur | rouge | bandeau d'erreur du kit | inchangé |

## 4. Fichiers

- `resources/js/pages/AgentAlerts.vue` : `c` dans `KINDS` ; carrés (Par type, en-têtes, pastille Alerte), pastilles (liste, déroulé).
- `resources/js/components/kit/ModelTable.vue` : `sw` facultatif sur une rangée (carré devant le libellé) ou une colonne (carré au-dessus de l'en-tête).
- `resources/js/components/kit/FilterPills.vue` : `sw` facultatif sur un choix (carré devant le libellé).
- `resources/css/theme.css` : `th.has-sw` / `.ui-sw.top`.
- `scripts/ui-tables.js` : le carré `.ui-sw` n'est plus compté comme une ligne de texte d'en-tête.

## 5. Contrôle

`npm run ui:check` (1440 et 390, clair et sombre, avec tous les états déclarés de chaque vue) : 15/10, 15/10 Technique, 15/10 pastille Manqués, semaine W42, 4 semaines finissant W43 (28 sept. – 25 oct.), fenêtre dedi038 le 15/10 (déroulé du jour), fenêtre dedi008 en semaine W42 et sur 4 semaines (jour par jour, déroulé d'un jour) : **aucun ✗**. Seul ⚠ : 14 px du libellé du choix de période (kit, inchangé).

Pendant le passage, `ui:check` a trouvé deux défauts, corrigés :
- au téléphone, le carré se séparait du nom dans Par type (rangées de 37 et 56 px) : carré et nom réunis (`.ui-ent`, sans coupure) ;
- avec le carré devant l'en-tête, le classement ne tenait plus à 1 440 (Pauses sous le fondu) : carré placé au-dessus de l'en-tête, hors du flux.

Captures 1 440 clair et sombre (page, fenêtre d'un agent sur un jour et sur une semaine, famille Technique), relues en pleine résolution, puis supprimées.

Limite connue : la base locale n'a que l'ancien journal (`agent_logs`) ; les types relevés seulement par `presence_events` y sont « — », donc leurs pastilles n'apparaissent dans la liste et le déroulé qu'en prod. Les carrés de tous les types sont visibles dans Par type, les en-têtes et la pastille Alerte.
