# Passage transversal de fin de refonte (nuit du 2 au 3/12)

Un seul passage : les deux décisions de la nuit, puis la cohérence d'une page à l'autre. Pour chaque écart : la correction, ou la raison de ne pas corriger.

## 1. Décisions appliquées

### a. Motifs bruts → libellés du poste agent
- **Codes possibles** (historique git de voxnode118, `Agent/Phone.vue`, `Manual.vue`, `PhoneIndividual.vue`, `PhonePackage.vue`) ; libellés français du poste :
  - raccroché (`phone_agent_hangup_reason`, ancien menu, remplacé depuis par un motif libre) : `client_forgot_to_hangup` « Le client a oublié de raccrocher », `client_doesnt_speak` « Le client ne parle pas », `technical_error` « J'ai une erreur technique » ;
  - signalé (`phone_reported_by_agent_reason`) : `client_is_suspect` « Le client est suspicieux », `client_is_insulting` « Le client est insultant » ;
  - service impossible (`phone_cant_provide_service_reason`) : `brand_not_found` « Je ne trouve pas la marque », `individual_not_found` « Je ne trouve pas de résultats pour cette recherche » (message du poste pour une personne introuvable), `package_carrier_not_found` « Je ne trouve pas ce numéro de colis » (début du message du poste, le reste est un conseil à l'agent).
  - Base de dev : ces 8 codes seulement ; les autres motifs sont des textes libres de l'agent, gardés tels quels.
- **Une table** : `resources/js/lib/motifs.js` (front) et `app/Support/Motifs.php` (export). Code inconnu ou texte libre : tel quel. Code brut en infobulle.
- **Appliqué** : fiche d'appel (`components/calls/CallSheet.vue`, les trois remarques), À vérifier (`pages/CallReview.vue` : liste, lecteur, fiche ; l'ancienne table locale `REPORT_REASONS` est retirée), Alertes agents (« raison » d'un raccroché), export des appels (`CallController::remarks`, l'ancienne table locale est retirée). Glossaire de l'assistant mis à jour.
- **En plus** : la recherche d'À vérifier trouve un code par son libellé (« oublié » trouve `client_forgot_to_hangup`) ; sans cela, chercher le mot affiché ne trouvait rien.
- Vérifié sur capture (À vérifier, 3/11/2025, cas Raccroché) : « Le client ne parle pas », « Le client a oublié de raccrocher », « J'ai une erreur technique ».

### b. Pied de pagination masqué sous 50 rangées
- Règle mise dans `kit/ListPager.vue` (le pied de `ListTable`, aussi utilisé seul par Appels et Liste noire) : masqué quand tout tient sur une page au plus petit choix de « par page » (et qu'on est en page 1). Pour les listes à 50, 100… : masqué jusqu'à 50 rangées.
- Règles particulières retirées : À vérifier (`total > 50`), Appels et Liste noire (`total > PER_PAGES[0]`).
- Listes vérifiées dans le code, toutes passent par `ListPager` : Alertes agents, Liste noire, Appels, Numéros (Parc, Assignations, Routage), Mouvements, Marques demandées traitées, Marques, Historique du softphone, À vérifier.
- Mouvements a un plus petit choix de 10 : le pied s'y masque jusqu'à 10 rangées, pas 50. Raison : au-delà de 10, il y a une deuxième page, et masquer le pied la rendrait inaccessible.
- `kit/Pager.vue` (second composant de pagination) n'était utilisé nulle part : supprimé (un seul composant par rôle).

## 2. Cohérence d'une page à l'autre

### Formats
| Écart | Décision |
|---|---|
| Service : numéro écrit par une fonction locale, « 01044 » pour un numéro court, Belgique non groupée | Corrigé : `lib/format.js` `phone` (forme commune) |
| Liste noire : dates toujours avec l'année (« 8 oct. 2026 ») | Corrigé : année seulement si ce n'est pas l'année en cours, comme Appels et Sources |
| Vérifier les transferts : un numéro français incomplet reste brut (« +331055 ») au lieu de « 1055 » | Gardé : voulu et écrit (`TransferCheck.vue:132`), la page sert à repérer les numéros de marque mal saisis |
| Sources : part de la répartition à l'entier (« 70 % »), alors que les parts sont à une décimale ailleurs | Gardé : c'est une part de poids saisie (70/30), pas une mesure |
| Séparateur des milliers : espace fine U+202F (Dashboard, Live, Service…) ou insécable U+00A0 (Sources, Marques, fiche d'appel) | Non corrigé : même rendu dans les tableaux (chiffres tabulaires) ; Sources et Marques ont pris U+00A0 pour les phrases et menus après revue. Unifier demande de toucher le `nf` local d'une dizaine de pages : à faire dans un `nf` commun du kit, pas en passage rapide |
| Montants : `money` (Dashboard, Live), `eur`/`eur2` (Centres), `eur0`/`eur2` (Sources, Appels) | Même rendu (« 1 234 € », centimes pour un appel ou un mouvement) ; seul écart : Centres n'écrit pas « 0,40 € » sous 1 €, sans effet pour des montants de centres |
| Durées : « 3:14 » (appel, moyenne), « 1 min 05 » / « 45 s » (attente), « 1 h 20 » (cumul) | Conforme aux conventions (`conventions.md`, finition 2) ; rien à changer |
| `EvolutionChart.vue` : `toFixed` et « 12.5 € » | Sans effet : composant de l'ancien panel, utilisé par aucune page |

### Mots
| Variante | Décision |
|---|---|
| Historique du softphone : « Répondu », « Sans réponse », « répondus » | Corrigé : « Décroché », « Non décroché », « décrochés » (mot de toutes les autres pages) ; infobulles alignées |
| Centres : « perdus en file » dans l'infobulle de Sans centre | Corrigé : « non décrochés » |
| Service : « Perdus » (en attendant un agent, avant la file) | Gardé : c'est une mesure définie de Service (perdus pendant l'attente), distincte de « Non décroché » (résultat d'un appel) |
| Liste noire / Blacklist | Rien à corriger : aucun « Blacklist » visible (seulement un exemple de note « TelOn Blacklist » dans les données de test des Testeurs) |
| Source / partenaire | Cohérent : « partenaire » = sources de même nom (Sources, fiche source, Lien de stats) |
| Provider · Company | Cohérent partout ; `conventions.md` disait encore « Company · Provider » : mis à jour |
| Performance CC : « Payout », « Marge nette » au lieu de « CA », « Bénéfice » | Non corrigé : contenu de Performance CC laissé tel quel à la demande du propriétaire (question 12) |
| Testeurs : « Transfert au Backup » | Gardé : étape d'un appel en cours, pas le résultat « Transféré au Backup » |

### Comportements
| Écart | Décision |
|---|---|
| Agent écrit sans prénom : Qualité (dégradés, agents), fenêtre des appels dégradés, Centres (agents, fenêtre d'un agent), Service (sonneries par agent), Vérifier les transferts, Marques demandées | Corrigé : « dedi031 Léontine » partout. Les prénoms sont partagés par `HandleInertiaRequests` (`agentNames`, comme `colors`) et `agentFull` les lit par défaut |
| Live : « dedi031 » puis le prénom en gris | Gardé : convention écrite de Live (`otherName`) |
| Service : fenêtres (demi-heure, case de la semaine type, sonneries, rejetés, appels non distribués, détail des appels) sans lien partageable | Corrigé : `?fenetre=<sorte>:<clé>`, bouton « Copier le lien », rouverte au chargement (vérifié sur capture : `/service?fenetre=calls`) |
| Marques demandées : rangées du lot (fenêtre « Associer ») cliquables sans curseur main | Corrigé : `r-link` |
| Autres rangées cliquables | Vérifié dans le code : `ListTable link`, `ModelTable` (`r.link`), `r-link` partout ailleurs |
| Liens vers les objets | Conformes : appel `/calls?appel=`, numéro `/phonenumbers?numero=` (sans id : recherche `?q=`), source `/sources/{id}`, marque `/brands/{id}/edit`, agent : `/agent-alerts?agent=` depuis les pages de comportement, `/calls?agent_name=` depuis les chiffres |
| Fenêtres sans lien restantes | Formulaires, exports, aide, incidents collectifs : ne montrent pas un objet |

### Couleurs
- Contrôle déjà dans `scripts/ui-styles.js` (`data-entity`, noms connus écrits nus) : lancé avec `ui:check` sur toutes les pages, aucun ✗.

### Titres
| Écart | Décision |
|---|---|
| Performance CC : onglet « Performance call centers » | Corrigé : « Performance CC » (menu) |
| À vérifier : onglet « Appels à vérifier » | Corrigé : « À vérifier » (menu) ; le h1 garde « Appels à vérifier » |
| Pages de connexion en anglais (Register, Two-Factor Authentication, Email verification) | Corrigé : « Inscription », « Double authentification », « Vérification de l'adresse » |

## 3. Preuves
- `npm run ui:check` : Appels, À vérifier, Alertes agents, Liste noire, Qualité, Centres, Service, Vérifier les transferts, Marques demandées, Dashboard, Live, Numéros, Sources, fiche source, Fournisseurs, Marques, fiche marque, Performance CC, Historique du softphone, Testeurs : aucun ✗ (seulement des « à regarder » déjà connus : tailles isolées, défilement non restauré).
- `node tests/e2e/liens.mjs`, `recherche.mjs`, `repartition.mjs` : « Tout est bon ».
- Captures supprimées.
