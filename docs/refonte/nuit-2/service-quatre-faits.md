# Service : quatre faits distincts, jamais mélangés (décision du propriétaire, 03/12)

Décision, d'après l'avis métier de voxnode118 :
1. **Notre capacité** : perdus en attendant un agent (avec % des mis en file, jamais servis) et attente d'un agent (9 sur 10, médiane, la plus longue). `bad-up`.
2. **Sonneries non décrochées** : Complètes et Refusées (journal de la file de notre serveur), Sonnés sans réponse (page de l'agent, source moins complète). Pas une perte pour l'appelant ; groupe à part « Sonneries non décrochées » ; jamais additionnées aux perdus. `bad-up` (signal sur les agents).
3. **Comportement de l'appelant** : Avant la file, Moment inconnu. Colonnes à part, hors des perdus, dans aucun total de « perdus ». `neutral` (gris).
4. **Rejets** (numéros inactifs) : leur bloc. `neutral` (gris).

## 1. Inventaire (avant)

Champs de l'API (`fate`, `days[]`, cases des demi-heures) : `lost` = `lostQueue` + `lostForced` + `lostUnknown` (voxnode118 `PilotageController::fate` : `lostForced` = mesurés − file, `lostUnknown` = non décrochés − mesurés) ; `calls` = `answered` + `lost` + `other`. `lostMasked` ⊂ `lostQueue` (`StaffingStats`, seulement si `queue_wait > 0`). `lostWaitMedianSec` / `lostWaitAvgSec` : sur `lost_forced` + `lost_queue` + `lost_unknown` ensemble.

| Où | Mesure | Avant | Mélange ? |
|---|---|---|---|
| Le service (Jour, Semaine, 4 semaines), Jour par jour, Semaine par semaine | Perdus en attendant un agent : % des mis en file, Appels, Jamais servis | groupe « Perdus en attendant un agent », rouge en hausse | non |
| idem | Avant la file, Moment inconnu | groupe « **Autres perdus** », placé **avant** l'attente, rouge en hausse | **oui** : nommés « perdus », colorés comme la capacité |
| idem | Attente 9 sur 10, Médiane | groupe « Attente d'un agent », rouge | non |
| idem, infobulle de la case Appels | « N décrochés + **`lost` perdus** + N ni décrochés ni perdus » | `lost` = file + avant la file + moment inconnu | **oui** : un « perdus » total qui inclut avant la file et moment inconnu |
| idem, infobulle Hors horaires (Total, un jour) et note de Demi-heure par demi-heure | « N décrochés, N **perdus** » (`outsideHours.lost`, tous les non décrochés hors horaires) | | **oui** (mot « perdus ») |
| Demi-heure par demi-heure | « **Perdus** avant la file » (groupe Tous les appels) ; Perdus (mis en file) | pas d'écart, pas de couleur | libellé « perdus » sur avant la file |
| Fenêtre d'une demi-heure / d'une case (Les appels) | Perdus en attendant un agent ; **Perdus** avant la file (et ses deux « dont ») ; **Perdus**, moment inconnu ; attentes | tous `bad-up`, mêlés dans l'ordre | **oui** (mot et couleur) |
| Fenêtre Détail des appels, section « Perdus » | rangée **Total = `lost`** (file + avant la file + moment inconnu), puis Avant la file, dont…, En attendant un agent, dont masqués, Moment inconnu, Ni décrochés ni perdus, temps avant de raccrocher | | **oui** : total « perdus » mélangé ; temps avant de raccrocher calculé sur l'ensemble |
| Fenêtre Détail des appels, « Perdus selon le temps avant de raccrocher » | colonnes Avant la file / En attendant un agent / Moment inconnu, Total par colonne | | titre « Perdus » sur les trois |
| Appels mis en file (bloc et fenêtres) | Perdus par première cause (= perdus en attendant un agent) | pas de couleur | non |
| Semaine type / grille | Perdus (= `lostQueue`) | rampe | non |
| Équipes, Par équipe | Complètes, Refusées, groupe « Sonneries / 100 décrochés, notre serveur » | `bad-up` | non mélangé, mais le groupe ne s'appelait pas « Sonneries non décrochées » et l'infobulle ne disait pas que ce n'est pas une perte |
| Équipes, Par jour | Sonnés sans réponse, sans groupe, à côté des pauses | `bad-up` | pas dans le groupe des sonneries |
| Fenêtre des sonneries, fenêtre d'une demi-heure (Par équipe) | Complètes, Refusées | pas de couleur ; titre « Sonneries sans réponse » | non |
| Appels rejetés, Rejets de la nuit, fenêtres des rejets | Rejetés, Connu, Nouveau, tranches, appelants | `bad-up` | couleur contraire à la décision (gris) |
| Dashboard, Jour par jour (colonnes facultatives) | Non décrochés, Part non décr. (`duration_agent = 0`) | `bad-up`, vert en baisse | **oui** : file + avant la file + moment inconnu + refusés avant la sonnerie, colorés comme la capacité |
| Live, Aujourd'hui | Non décrochés (et part) | pas de couleur, pas d'infobulle | total mélangé, non dit |
| Live, Agents | Manqués (sonneries non décrochées par agent) | pas de couleur | non ; infobulle sans l'explication |

Aucune part n'était calculée sur un ensemble mélangé : « % des mis en file » = `lostQueue / queued` (Moment inconnu hors du calcul) ; les parts du bloc Appels mis en file portent sur les mis en file ; la part sous « Avant la file » porte sur les appels.

## 2. Après

| Où | Changement |
|---|---|
| Le service, Jour par jour, Semaine par semaine | Ordre des groupes : Appels, Décrochés \| **Perdus en attendant un agent** (%, Appels, Jamais servis) \| **Attente d'un agent** (9 sur 10, Médiane) \| **Autres non décrochés** (Avant la file, Moment inconnu) \| Hors horaires. Avant la file et Moment inconnu : `neutral` (gris), infobulles « comportement de l'appelant… compté dans aucun total de perdus ». Téléphone : ordre déjà Perdus, Attente, Appels, Autres (inchangé). |
| Infobulle de la case Appels | « N décrochés + N perdus en attendant un agent + N avant la file + N moment inconnu + N ni décrochés ni perdus » ; en-tête Appels : même décomposition. |
| Hors horaires (infobulle, note) | « non décrochés » au lieu de « perdus ». |
| Demi-heure par demi-heure | « Avant la file » (sans « Perdus »), infobulle « comportement de l'appelant ». |
| Fenêtre d'une demi-heure / d'une case | Appels, Mis en file, **Perdus en attendant un agent**, attentes (médiane, 9 sur 10, la plus longue), Décrochés mesurés — rouge selon la règle ; puis **Avant la file** (et ses deux « dont »), **Moment inconnu** — gris. |
| Détail des appels | Section **« Perdus en attendant un agent »** : Total (= `lostQueue`), dont numéros masqués. Section **« Autres non décrochés »** (sans total) : Avant la file, dont…, dont…, Moment inconnu, Ni décrochés ni perdus. Section **« Temps avant de raccrocher »** : Médiane, Moyenne, infobulle « sur tous les raccrochés sans agent ensemble » (calcul de voxnode118, dit tel quel). « Non décrochés selon le temps avant de raccrocher » (titre ; colonnes inchangées, Total par colonne). |
| Équipes, Par équipe | Groupe **« Sonneries non décrochées »** ; colonnes Complètes, Refusées avec la sous-ligne « pour 100 décrochés » ; infobulles avec l'explication du propriétaire. `bad-up` gardé. |
| Équipes, Par jour | « Sonnés sans réponse » dans le groupe **« Sonneries non décrochées »** (séparateur gardé même sans écarts d'heures), infobulle « vus par la page de l'agent, source moins complète » + explication. `bad-up`. |
| Fenêtres des sonneries | Titre « Sonneries non décrochées » ; infobulles Complètes / Refusées avec l'explication. |
| Appels rejetés, Rejets de la nuit, fenêtres | `neutral` partout (gris). |
| Dashboard | Non décrochés, Part non décr. : `neutral` (gris), infobulle qui dit la composition ; titre du bouton « Écart » mis à jour. Raison : total qui mêle (1) et (3) — le 26/11, 222 perdus en attendant un agent pour 1 164 avant la file ; le Dashboard ne peut pas les séparer sans recopier la règle de classement de voxnode118. Attente d'un agent garde rouge / vert. |
| Live | Pas de couleur à changer. Infobulles : « Non décrochés » (composition) et « Manqués » (sonneries non décrochées, pas un perdu). |

Aucun chiffre retiré : chaque valeur affichée avant l'est encore (le Total « perdus » de Détail des appels était la somme de trois rangées toujours affichées, et se lit dans la case Appels du bloc Le service).

## 3. Ce que contient chaque total, et les sommes (API de prod du `.env`)

| Total | Avant | Après |
|---|---|---|
| « Perdus » (Détail des appels, case Appels) | `lost` = file + avant la file + moment inconnu | n'existe plus ; « Perdus en attendant un agent » = `lostQueue` seul |
| Perdus en attendant un agent, rangée Total du bloc | somme des deux plateformes | inchangé |
| Avant la file, Moment inconnu, rangée Total | somme des deux plateformes | inchangé (gris) |
| Sonneries, rangée Total d'Équipes | toutes les sonneries / tous les décrochés sur notre serveur | inchangé |

**Jour, jeudi 26/11/2026** (`period=day&date=2026-11-26`) :
- Notre serveur : 3 386 appels = 2 500 décrochés + 107 perdus en attendant un agent + 766 avant la file + 0 moment inconnu + 13 ni décrochés ni perdus ✓ (ancien « perdus » : 873 = 107 + 766 + 0).
- Voxnode : 1 927 = 1 337 + 115 + 398 + 77 + 0 ✓ (ancien 590).
- Total : 5 313 = 3 837 + 222 + 1 164 + 77 + 13 ✓ (ancien 1 463) ; 107 + 115 = 222, 766 + 398 = 1 164 ✓. Avant la file : 1 + 1 163 = 1 164 ✓.
- Lu sur la capture : Total 5 313 / 3 837 / 222 / 190 jamais servis / 1 164 / 77 ; Détail des appels : Total des perdus en attendant un agent 107 / 115 / 222, Autres non décrochés 766 / 398 / 1 164, 0 / 77 / 77, 13 / 0 / 13.
- Sonneries : 153 + 7 + 0 = 160 complètes, 1 refusée, pour 1 748 + 694 + 58 = 2 500 décrochés sur notre serveur → 6,4 et < 0,1 (capture : 6,4, < 0,1) ✓.

**Semaine du 23/11/2026** (`period=week&week=2026-W48`, 6 jours ouverts) :
- Notre serveur : 19 546 = 14 571 + 632 + 4 274 + 0 + 69 ✓ (ancien 4 906).
- Voxnode : 8 672 = 6 112 + 541 + 1 728 + 289 + 2 ✓ (ancien 2 558).
- Total : 28 218 = 20 683 + 1 173 + 6 002 + 289 + 71 ✓ (ancien 7 464).
- Jour par jour, notre serveur (capture) : perdus en attendant un agent 133 + 83 + 122 + 107 + 91 + 96 = 632 ✓ ; avant la file 865 + 732 + 747 + 766 + 740 + 424 = 4 274 ✓.
- Sonnés sans réponse, Par jour (capture) : 143 + 108 + 111 + 154 + 96 + 92 = 704 = Total ✓ (équipes : 669 + 34 + 1 = 704 ✓).

## 4. Couleurs (gapTone)

| Famille | Colonnes | Sens |
|---|---|---|
| Capacité | % des mis en file, Perdus en attendant un agent, Jamais servis, 9 sur 10, Médiane, la plus longue (fenêtres) | `bad-up` |
| Sonneries non décrochées | Complètes, Refusées, Sonnés sans réponse | `bad-up` |
| Comportement de l'appelant | Avant la file (et ses « dont »), Moment inconnu | `neutral` |
| Rejets | toutes les colonnes des rejets (jour, nuit, mois, fenêtres) | `neutral` |
| Total mêlé (Dashboard, Live) | Non décrochés, Part non décr. | `neutral` |

Listes mises à jour : `docs/refonte/conventions.md` (« Couleur des écarts »), `docs/refonte/nuit-2/couleur-ecarts.md`. Glossaire de l'assistant : `resources/assistant/glossaire.md` (Service : décomposition des appels, quatre faits, Avant la file, Moment inconnu, sonneries ; « Non décroché » ; Dashboard).

## 5. Preuves

- `npm run ui:check -- /service '/service?date=2026-10-16' '/service?period=week' '/service?period=weeks' / /live` : **0 ✗**. Deux ✗ de passage corrigés en cours : « Moment inconnu » décalé (dernière colonne en vue Jour : 132 px au lieu de 120) ; « Sonneries non décrochées » qui dépassait sa colonne unique en Par jour (colonne Sonnés sans réponse à 184 px). Un passage a eu deux états en délai dépassé (`equipes-par-jour-lamia`, `-chargement`, chargement de l'API) : relancé seul, 0 ✗. Reste « ⚠ taille isolée 11,5 px » : la sous-ligne d'en-tête du kit (`.ui-thsub`, « pour 100 décrochés »), déjà utilisée en Demi-heure par demi-heure.
- Captures 1440 clair (`ui:shots`, jour 26/11 et semaine 48, fenêtres comprises), lues en tuiles pleine résolution : Le service (jour, semaine), Jour par jour, Équipes (Par équipe, Par jour), fenêtres Détail des appels et d'une demi-heure. Supprimées après lecture.

## 6. Pour le propriétaire

- **Dashboard « Non décrochés »** désormais gris : c'est un total mêlé. Si la capacité doit se lire au Dashboard, il faut une colonne « Perdus en attendant un agent » : soit calculée dans 118dash (`queue_wait > 0` parmi les non décrochés, la règle de `StaffingStats` de voxnode118), soit laissée à Service. Pas fait ici (ce serait recopier une règle de classement).
- Nom du groupe « **Autres non décrochés** » (Avant la file, Moment inconnu) : choisi parce que ces appels ne sont ni décrochés ni comptés comme perdus ; « Comportement de l'appelant » est dit dans l'infobulle. « Ni décrochés ni perdus » garde son libellé.
- Live garde « Manqués » pour les sonneries non décrochées d'un agent (Service dit « Sonnés sans réponse ») : même source, la page de l'agent (`presence_events` « missed », lu dans `AgentLogsController` de voxnode118), deux mots ; à aligner lors d'un passage sur Live si le propriétaire le veut.
