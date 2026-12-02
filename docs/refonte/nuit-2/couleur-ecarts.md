# Couleur des écarts : inventaire et alignement (décision du propriétaire, 03/12)

Règle décidée : rouge seulement pour une dégradation, gris pour les volumes et l'argent, vert seulement où il existait (Dashboard), seuil du Dashboard (±10 % / ±2 pt) gardé comme règle commune. Texte complet : `conventions.md` (« Couleur des écarts », décidée le 03/12) et `regles-pixel.md` (T18).

**Une seule fonction** : `resources/js/components/kit/table.js` `gapTone(sens, valeur, comparée, { pt, good })` → `'bad'` (rouge), `'good'` (vert, seulement avec `good`), `''`. Le sens est déclaré par colonne (`sense: 'bad-up' | 'bad-down'`, défaut `'neutral'`) et posé en `data-gap` sur la seconde ligne. Classes du thème : `.ui-table .d.bad` / `.d.good` (et un `span` dedans) ; les anciennes `.d.up` / `.d.down` sont retirées (plus aucun usage). `ModelTable` rend `c.tone` et `c.gap`.

**Contrôle automatique** : `scripts/ui-styles.js` (dans `ui:check`) : un écart signé en rouge ou en vert sans `data-gap`, en couleur sur une colonne `neutral`, ou rouge dans le sens d'une amélioration (vert dans le sens d'une dégradation) = ✗.

Recherche faite : `ui-neg`, `--neg`, `.d.up` / `.d.down`, `dir`, `variation(`, `delta(`, `signed(`, `cmpRate`, `cellOf`, `variationClass`, `prevTip`, `prev_` sur les pages de `config/ui.php` « redesigned » et leurs composants (fenêtres comprises).

## Inventaire (avant / après)

Avant : « vert/rouge » = hausse verte, baisse rouge dès ±10 % / ±2 pt (Dashboard) ; « inversé » = rouge en hausse, vert en baisse ; « gris » = jamais coloré.

| Page | Bloc | Colonne (mesure) | Sens déclaré | Avant | Après |
|---|---|---|---|---|---|
| Dashboard | Jour par jour (mois, semaines, jours) | Appels | neutral | vert/rouge | gris |
| Dashboard | Jour par jour | Non décrochés (colonne facultative) | neutral (03/12, quatre faits) | inversé | gris : total qui mêle perdus en attendant un agent et comportement de l'appelant |
| Dashboard | Jour par jour | Part non décr. (facultative, pt) | neutral (03/12, quatre faits) | inversé | gris (même raison) |
| Dashboard | Jour par jour | Attente d'un agent (facultative) | bad-up | inversé | rouge ≥ +10 %, vert ≤ −10 % |
| Dashboard | Jour par jour | Affichages, Durée totale, Durée moy., ≥ 30 min (pt), Affichée tot., Affichée moy., CA, CA / appel, Reverse, Bénéfice | neutral | vert/rouge | gris |
| Dashboard | Jour par jour | Rejetés, App. / 100 aff., Qualité | — | pas d'écart | pas d'écart |
| Dashboard | Affichages par source (et fenêtre d'une source) | Affichages, Appels ≥ 10 s | neutral | vert/rouge | gris |
| Dashboard | Affichages par source | Visiteurs, Robots, Service fermé, Sans numéro (parts) | — | part grise | inchangé |
| Dashboard | Par company | Appels, Durée totale, Durée moy., CA, Reverse, Bénéfice | neutral | vert/rouge | gris |
| Dashboard | Fenêtre d'un jour (heure par heure) | Appels, Durée totale, Durée moy., CA, Reverse, Bénéfice | neutral | vert/rouge | gris |
| Service | Le service, Jour par jour, Semaine par semaine | Appels, Décrochés (nombre) | neutral | gris | gris |
| Service | idem | % des mis en file (perdus, pt) | bad-up | gris | rouge ≥ +2 pt |
| Service | idem | Perdus en attendant un agent, Jamais servis | bad-up | gris | rouge ≥ +10 % |
| Service | idem | Avant la file, Moment inconnu (groupe « Autres non décrochés », comportement de l'appelant) | neutral (03/12, quatre faits) | gris | gris |
| Service | idem | Attente 9 sur 10, Médiane | bad-up | gris | rouge ≥ +10 % |
| Service | idem | Hors horaires | neutral | gris | gris |
| Service | Mis en file, par première cause | Part (répartition, pt) | neutral | gris | gris |
| Service | Par équipe | Heures d'agents, Décrochés, Décrochés par heure, En appel / En pause / En déjeuner (pt) | neutral | gris | gris |
| Service | Par équipe | Sonneries non décrochées (pour 100 décrochés) : Complètes, Refusées | bad-up | gris | rouge ≥ +10 % |
| Service | Par jour (agents jour par jour) | Heures d'agents, Décrochés, Décrochés par heure, Occupation (pt), Pauses et déjeuners | neutral | gris | gris |
| Service | Par jour | Sonnés sans réponse (groupe « Sonneries non décrochées ») | bad-up | gris | rouge ≥ +10 % |
| Service | Appels rejetés (bloc, grille par raison), Rejets de la nuit | Rejetés, Appelant connu / nouveau, tranches depuis la fin de l'assignation, raisons | neutral (03/12, quatre faits) | gris | gris |
| Service | Fenêtre des rejets | Rejetés, Appelants (nombres) | neutral (03/12, quatre faits) | gris | gris |
| Service | Fenêtre des rejets | Part des rejetés (répartition, pt) | neutral | gris | gris |
| Service | Fenêtre d'une demi-heure | Appels, Mis en file, Décrochés mesurés | neutral | gris | gris |
| Service | Fenêtre d'une demi-heure | Perdus en attendant un agent, Attente médiane, 9 sur 10, la plus longue | bad-up | gris | rouge ≥ +10 % |
| Service | Fenêtre d'une demi-heure | Avant la file (et ses deux « dont »), Moment inconnu | neutral (03/12, quatre faits) | gris | gris |
| Qualité | Par plateforme | Score | bad-down | gris | rouge si baisse ≥ 10 % |
| Qualité | Par plateforme | Dégradé : écart de la part (pt, après la part) | bad-up | gris | rouge ≥ +2 pt (l'écart seul, pas la part) |
| Qualité | Par plateforme | Mesurés, autres niveaux | — | part grise, pas d'écart | inchangé |
| Qualité | Par plateforme | Dégradé (valeur) | — | `ui-neg` (niveau, pas un écart) | inchangé |
| Centres | Bloc 1 (CA, coûts) | Appels, CA, CA par appel, Reverse, Bénéfice, Coût par appel, CA pour 1 €, Après coût, par appel, En % du CA | neutral | gris | gris |
| Centres | Bloc 2 (productivité) | Agents, par jour, Heures avec l'agent, CA par heure, Coût par minute, par journée-agent | neutral | gris | gris |
| Centres | Bloc 3 (déroulé, qualité) | Attente | bad-up | gris | rouge ≥ +10 % |
| Centres | Bloc 3 | Avec l'agent, conversation, pause, Transfert, Total, parts du temps | neutral | gris | gris |
| Centres | Bloc 3 | Score | bad-down | gris | rouge si baisse ≥ 10 % |
| Centres | Bloc 3 | Dégradés, En % des mesurés (pt) | bad-up | gris | rouge ≥ +10 % / +2 pt |
| Centres | Bloc 3 | Mesurés, part des appels | neutral | gris | gris |
| Centres | Agents (vs agent moyen du centre), fenêtre d'un agent, Dans le temps | Score audio | bad-down | gris | rouge si baisse ≥ 10 % |
| Centres | idem | Dégradés | bad-up | gris | rouge ≥ +10 % |
| Centres | idem | autres colonnes (volumes, CA, durées) | neutral | gris | gris |
| Centres (rapport) | mêmes colonnes (`cellOf`) ; indices base 100 | — | gris | même règle que la page ; indices gris |
| À vérifier | Par agent | Écart de la part à vérifier (pt) | bad-up | gris | rouge ≥ +2 pt |
| À vérifier | Cas | valeur comparée sous la part (l'écart en infobulle) | — | gris | inchangé (une valeur n'est pas un écart) |
| Alertes agents | Classement, Par type d'alerte | valeur comparée (l'écart en infobulle) | — | gris | inchangé |
| Numéros | Routage, synthèse | Routages | neutral | gris | gris |
| Numéros | Routage, synthèse | Échecs, Essais en échec | bad-up | gris | rouge ≥ +10 % |
| Numéros | Routage, synthèse | Taux d'échec ; part d'une cause (pt) | bad-up | gris | rouge ≥ +2 pt |
| Numéros | Affichages (assignations) | Assignations | neutral | gris | gris |
| Numéros | Parc | compteur « à corriger » (`.n.bad`) | — | rouge (alerte, pas un écart) | inchangé |
| Fournisseurs | Liste, fiche | Maximum affichés, Assignations (écart en infobulle) | — | gris | inchangé |
| Fournisseurs | Liste, fiche | Routage en erreur (valeur, `ui-neg`) | — | rouge (état, pas un écart) | inchangé |
| Sources, fiche d'une source | Reverse 7 j | Reverse | neutral | gris | gris |
| Marques, fiche marque | — | aucun écart (valeur comparée en texte) | — | — | inchangé |
| Live | — | aucun écart par case (« hier à la même heure » en sous-titre) | — | — | inchangé |
| Performance CC | — | — | — | gris (`variationClass` → `vn`) | **non touché** (demande du propriétaire) |

## Fichiers modifiés
- `resources/js/components/kit/table.js` : `gapTone`, `GAP_MIN`.
- `resources/css/theme.css` : `.d.bad`, `.d.good` (remplacent `.d.up`, `.d.down`), dimanche gris.
- `resources/js/components/kit/ModelTable.vue` : `tone`, `gap` → classe et `data-gap`.
- `resources/js/pages/Dashboard.vue` : `cell(…, sense)`, colonnes `sense: 'bad-up'`, `INV` retiré, infobulle d'« Écart ».
- `resources/js/pages/Service.vue` : `cell(…, sense)` et déclarations par colonne / rangée.
- `resources/js/lib/centres.js` (page et rapport) et `resources/js/pages/Centres.vue` (cases des agents).
- `resources/js/pages/Quality.vue`, `resources/js/pages/CallReview.vue`, `resources/js/components/numeros/RoutingView.vue`.
- `scripts/ui-styles.js` : contrôle de la couleur des écarts.
- `docs/refonte/conventions.md`, `docs/refonte/regles-pixel.md` (T18).

## Quatre faits distincts (décision du propriétaire, 03/12)
Réponse aux deux premiers points ci-dessous, d'après l'avis métier de voxnode118 : (1) notre capacité (perdus en attendant un agent, attente d'un agent) : `bad-up` ; (2) sonneries non décrochées (Complètes, Refusées, Sonnés sans réponse) : groupe à part « Sonneries non décrochées », jamais additionné aux perdus, `bad-up` (signal sur les agents) ; (3) comportement de l'appelant (Avant la file, Moment inconnu) : hors des perdus, `neutral` ; (4) rejets : `neutral`. Le Dashboard « Non décrochés » et « Part non décr. », total qui mêle (1) et (3), passe en `neutral`. Trace : `service-quatre-faits.md`.

## Points laissés au propriétaire (avant le 03/12)
- ~~Sonneries sans réponse classées `bad-up`~~ : confirmé, voir ci-dessus.
- ~~« Avant la file » classé `bad-up`~~ : remplacé, `neutral` (comportement de l'appelant).
- Avec la nouvelle règle, la vue par défaut du Dashboard n'a plus aucune couleur : ses colonnes colorables (Non décrochés, Part, Attente) sont facultatives (menu Colonnes).
- Le seuil relatif (±10 %) s'applique aussi aux attentes courtes : au Service, semaine en cours, la médiane de notre serveur passe de 9 à 10 s et s'écrit « +1 s » en rouge (+11 %). Juste selon la règle ; à revoir seulement si le propriétaire veut un seuil en secondes (non inventé ici).

## Preuves
- `npm run ui:check -- / '/dashboard?month=2026-10' /service '/service?date=2026-10-16' '/service?period=week' /quality /callcenters /calls-to-review /agent-alerts /phonenumbers /suppliers /brands` : **0 ✗** (seulement des « ⚠ à regarder » déjà connus : tailles isolées, rechargement défilé de Fournisseurs).
- Le nouveau contrôle échoue bien sur le défaut : Dashboard modifié pour colorer ses colonnes neutres → « ✗ Styles : couleur des écarts : écart en vert sur une colonne neutre (volume, argent) « −12,6 % » (neutral) dans « 58 287 −12,6 % »… » ; modification retirée aussitôt.
- Captures 1440 clair (`ui:shots`), lues en tuiles pleine résolution, puis supprimées :
  - Dashboard octobre : tous les écarts de Jour par jour en gris (Appels −83,4 %, Durée totale −84,3 %, CA −84,3 %, Bénéfice −81,0 % : autrefois rouges) ; état « colonnes ajoutées » : Non décrochés rouge quand ils montent (semaines 41-42), vert quand ils baissent d'au moins 10 % (−24,8 %, −10,5 %), gris sous 10 % et le dimanche ; Durée totale +42,3 % grise.
  - Service, semaine : Appels +12,5 %, Décrochés +11,6 %, Hors horaires +71,4 % gris ; Perdus en attendant un agent +43,6 %, Jamais servis +44,2 %, Moment inconnu +34,0 %, Avant la file Voxnode +34,7 % en rouge ; Avant la file Total +9,2 % gris (sous le seuil) ; % des mis en file +1,3 pt gris (sous 2 pt) ; attente 9 sur 10 « +13 s » rouge ; Mis en file par première cause : parts −14,7 pt / +8,5 pt grises (répartition, neutre).
