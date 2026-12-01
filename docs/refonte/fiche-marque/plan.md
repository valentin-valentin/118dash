# Fiche marque : plan (vague 4)

Adresses : `/brands/create` (nouvelle fiche) et `/brands/{id}/edit` (modifier). Composant Inertia : `BrandSheet` (remplace `BrandForm`, supprimé).

## À quoi sert la page, pour qui
Le responsable des marques (et l'équipe qui traite les Marques demandées) ouvre la fiche depuis le tableau Marques (clic sur la ligne, « Nouvelle marque ») ou depuis le dossier d'une demande (« déjà le numéro de X »). Il corrige ce que le poste des agents lit tout de suite dans `brands` : le nom sous lequel l'agent trouve la marque, le numéro vers lequel il transfère, s'il peut transférer, ce qu'il doit dire.
Questions, dans l'ordre : 1) les agents trouvent-ils la marque (nom, autres noms, active) ? 2) l'appel part-il vers le bon numéro (numéro, Transfert, Message, Jamais vers Backup) ? 3) que dit l'agent (note, scénario, rappel) ? 4) quelle image le poste montre-t-il ?

**Page ou fenêtre** : page. Le tableau Marques ouvre déjà `/brands/{id}/edit` et `/brands/create` (adresses gardées, liens depuis les Marques demandées en nouvel onglet) ; la fiche a un scénario jusqu'à 3 183 caractères (Sosh) et une note jusqu'à 1 486 : une fenêtre serait à l'étroit, et le modèle accepté d'une fiche en saisie est SourceForm (page, pied collant).

## Inventaire (ancienne page, lue comme inventaire seulement) — rien ne se perd
| Donnée / action | Colonne | Dev (1 852 fiches) | Où dans la neuve |
|---|---|---|---|
| Nom (obligatoire) | name | max 77 car. | Marque |
| Autres noms, un par ligne | aliases | 45 fiches | Marque |
| Type (texte libre + liste) | type | 22 valeurs, 38 vides, « Telecom » ×1 | Marque, liste en français (`typeLabel`), valeur inconnue gardée telle quelle |
| Pays FR / BE / DE / vide | country | 1 vide | Marque |
| Marque active | enabled | 18 désactivées | Marque |
| Numéro de transfert (collé « 01 70… » → +33…) | phonenumber | 1 237 ; 7 hors +33/+32/+49 (+34, +44) | Transfert |
| Transfert possible | can_transfer | 1 146 oui | Transfert |
| Message avant transfert | transfer_announcement | 1 851 oui | Transfert |
| Jamais vers Backup (si la colonne existe) | never_backup | colonne absente en dev | Transfert |
| Rappel pour une offre | can_offer_callback | 19 oui | Pour l'agent |
| Note pour l'agent | note | 386 | Pour l'agent |
| Scénario | scenario | 30 | Pour l'agent |
| Image, icône (URL + aperçu) | image, icon | 594 / 593 | Images |
| Confirmation avant changement de numéro ou de nom (texte de l'effet) | — | — | `ConfirmDialog` |
| Enregistrer / Créer, Annuler, Retour | — | — | pied collant, lien « ‹ Marques » |
| Erreurs de validation sous les champs | — | — | `FormRow error` |

Ajouts (cohérence avec Marques et Marques demandées, pas de nouvelle donnée) : « déjà le nom de X » / « déjà le numéro de X » (lien vers l'autre fiche), comme le formulaire de création des Marques demandées ; numéro reconnu écrit groupé (`formatPhone`) ; bouton « Appeler » (règle du kit : dans un formulaire, à côté du champ) ; « Marque enregistrée » / « Marque créée » en `UndoBar` après l'envoi (l'ancienne page envoyait un message que rien n'affichait) ; ID et dernière modification dans l'en-tête.

## Règles communes reprises
- Numéro : `BrandPhone` côté serveur (normalisé en +33 9 chiffres s'il est français, sinon sans espaces) ; côté navigateur, `toInternational` à la sortie du champ et au collage. Format accepté : `BrandPhone::transferable` (+ puis 4 à 15 chiffres, numéros courts compris) : les +34 / +44 existants restent enregistrables.
- **Transfert ne passe à oui qu'avec un numéro valide** (`BrandPhone::transferable`, A3) : interrupteur grisé tant que le numéro n'est pas valide ; le serveur refuse aussi. Une fiche déjà « oui sans numéro » (filtre « Transfert sans numéro ») garde l'interrupteur actif pour pouvoir le couper, avec la raison dessous. Numéro effacé : Transfert passe à non.
- Message avant transfert : lu seulement si Transfert ; sinon son libellé passe en `--tx-3` avec « lu seulement si Transfert », comme le tableau (D25) ; l'interrupteur reste utilisable.
- Type : libellés français de `lib/marques.js` `TYPE_LABELS` ; valeur enregistrée inchangée (anglais, lue par le poste).
- Nom : doit contenir une lettre ou un chiffre (`BrandName::key`), sur une ligne ; même règle que la création depuis une demande.

## Plan bloc par bloc (kit)
- En-tête `.ui-head` : lien `.ui-more` « ‹ Marques », `h1.ui-h1` « Nouvelle marque » / nom de la marque, étiquette `ui-tag` « désactivée » ; à droite `ui-muted` « ID 479 · modifiée le 12 nov. 14:05 » (`dayTime`).
- **Marque** (`ui-block` > `ui-sec` > `ui-card pad`) : `FormRow` + `TextField` Nom (garde « déjà le nom de X ») ; `TextArea` Autres noms (aide : « Un par ligne ; le softphone trouve aussi la marque sous ces noms. ») ; `SelectField` Type, `SelectField` Pays ; `Toggle` Active (« Visible des agents »).
- **Transfert** : `TextField mono` Numéro + `.ui-btn` « Appeler » ; ligne d'aide (numéro reconnu, « numéro non reconnu », « déjà le numéro de X ») ; `Toggle` Transfert, `Toggle` Message, `Toggle` Jamais vers Backup (si la colonne existe).
- **Pour l'agent** : `TextArea` Note (4 lignes), `TextArea` Scénario (10 lignes), `Toggle` Rappel.
- **Images** : `TextField` Image et Icône (URL), aperçu 40 px à gauche, cadre vide si l'image ne charge pas.
- Pied collant (comme SourceForm) : première erreur, Annuler (lien), `.ui-btn.primary` Enregistrer / Créer la marque (« Enregistrement… »).
- `ConfirmDialog` « Enregistrer ces changements ? » : un paragraphe par changement (numéro, nom) ; `data-shot="confirmer"`.
- `UndoBar` après l'envoi.

## États déclarés (`window.__uiStates`, hors production, rien n'est écrit en base)
`erreurs` (envoi sans nom et avec un numéro mal formé, refusé par la validation), `enregistrement`, `numero-change` (fenêtre de confirmation ouverte), `numero-non-reconnu`, `doublons` (nom et numéro d'une autre fiche), `transfert-sans-numero`, `jamais-backup` (interrupteur montré comme si la colonne existait), `enregistree` (bandeau « Marque enregistrée »).

## Questions de fonctionnement pour voxnode118 (non envoyées : le coordinateur décide)
1. `can_offer_callback` : que fait exactement le poste de l'agent quand il est à oui (libellé gardé « Rappel pour une offre ») ?
2. `brands.icon` et `brands.image` : où le poste les montre-t-il, et quelle taille ?
