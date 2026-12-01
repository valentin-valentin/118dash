# Fiche marque : revues

## Tour 1 (vague 4, 01/12) — développement et relecture par l'agent de page

Adresses contrôlées : `/brands/create`, `/brands/410/edit` (Orange : note, scénario, images), `/brands/1211/edit` (nom le plus long, 77 caractères), `/brands/591/edit` (Transfert à oui sans numéro).
Capture unique : `scratchpad/v4/fiche-marque/r1` (1440 et 390, clair et sombre ; états en 1440 clair), découpée par `ui:tiles`.

**Limite de ce tour** : `BrandSheet` n'est pas encore dans `config/ui.php` (ligne à ajouter par le coordinateur) : les vues « sombre » sont rendues en clair. Le sombre n'est donc ni contrôlé ni relu. Pas d'agents neufs à ce tour (consigne de la vague : un seul passage de l'agent de page) ; la revue externe reste à faire.

### ui:check
| Passage | Résultat | Suite |
|---|---|---|
| 1 (`/brands/410/edit`) | ✗ « Adresse de l'image / de l'icône » : adresse coupée dans un champ d'une ligne ; ✗ champ du numéro 28 px contre « Appeler » 30 px (champ `TextField` : input intérieur) | Adresses en zone de 2 lignes (l'adresse se lit en entier, aperçu 50 px à côté) ; numéro en `input.ui-input` 30 px, comme le formulaire de création des Marques demandées |
| 2 (4 adresses) | ✗ « Nom » coupé sur `/brands/1211/edit` (champ de 420 px) | Champ Nom sur toute la largeur de la rangée |
| 3 (4 adresses) | ✓ partout ; ⚠ « 12 px isolé » | Justifié : taille de l'aide de `FormRow` du kit (12 px), reprise par la ligne d'aide `.fh` qui porte des liens |

### Relecture en pleine résolution (tuiles de la capture x2, regardées une à une pour les vues ci-dessous)
| Vue | Constat | Décision |
|---|---|---|
| Page, 1440 | Libellés dans une colonne (FormRow, 140 px), champs alignés sur un même bord ; Type et Pays de même largeur ; numéro + « Appeler » sur une ligne, même hauteur (contrôle P8 de ui:check) | conforme |
| Page pleine (capture) | Le pied collant (Annuler / Enregistrer) apparaît au milieu du bloc « Pour l'agent » : effet de la capture d'une page entière sur un élément `sticky` (même effet sur SourceForm) | sans objet à l'écran |
| Nom long (1211) | h1 sur une ligne, à côté de « ID 1211 · modifiée … » ; champ entier | conforme |
| Doublons | « déjà le nom de 10 HEURES 10 », « déjà le numéro de 10 HEURES 10 » en lien, sous le champ | conforme |
| Erreurs | bord rouge + message sous le nom et le numéro (vus) ; message de l'image et pied non relus à ce tour | conforme pour ce qui a été vu |
| Transfert sans numéro | interrupteur à oui, raison en rouge dessous ; Message en gris « (lu seulement si Transfert) » | conforme |
| Fenêtre de confirmation | deux paragraphes (numéro, nom), « Continuer la saisie » / « Enregistrer » | conforme |
| Téléphone 390 | libellés au-dessus, champs pleine largeur, numéro + Appeler sur une ligne, aucune coupure | conforme |
| Adresses d'image | texte en police normale (la classe `ui-mono` ne s'applique pas sur `.ui-input`) : classe retirée plutôt que d'ajouter un style local | mineure, acceptée |

Vérification du serveur (transaction annulée, rien d'écrit) : « 01 23 45 67 89 » → +33123456789 ; « +34 911 160 765 » → +34911160765 (gardé) ; Transfert à oui sans numéro → refusé ; « +12 » → refusé ; nom « !!! » → refusé ; fiche 591 (déjà oui sans numéro) → enregistrable telle quelle.

### Reste à faire
- Revue externe (utilisateur, designer, analyste) sur les captures de ce tour.
- Après l'ajout à `config/ui.php` : ui:check et captures en sombre.

## Revue de la page (tour unique, vague 4) — designer, utilisateur

| # | Classe | Décision | Ce qui a été fait / raison |
|---|---|---|---|
| D1 | bloquante | **ouverte** | Ajouter `'BrandSheet'` à `config/ui.php` `'redesigned'` (l.10-12). Fichier réservé au coordinateur : sombre ni capturé ni relu à ce tour |
| D2 | importante | corrigé | `UndoBar lifted` : bandeau à 68 px du bas, au-dessus du pied collant (58 px) |
| D3 | importante | corrigé | `.ui-head` limitée à 820 px (bord droit des cartes), `align-items: flex-end` + 5 px sous la meta : sur le bas du titre |
| D4 | importante | corrigé | Adresses d'image : hauteur selon le texte (`field-sizing: content`), de 2 à 4 lignes, ascenseur au-delà. Adresse entière lue à 1440 et 390 |
| D5 / O5 | importante / mineure | corrigé | « (lu seulement si Transfert) » seulement quand Transfert est à non ; si oui sans numéro valide, l'avertissement rouge suffit |
| D6 / O1 | importante | corrigé | Fenêtre : « …devient 01 84 13 15 72, déjà le numéro de BACKUP. » (désactivée indiquée). Pas de lien : `ConfirmDialog` n'affiche que du texte, le lien reste sous le champ |
| D7 | importante | rejeté | CLAUDE.md « Coût des captures » : vues par défaut 1440 clair, 390 clair, 1440 sombre ; 1280 réservé aux grands tableaux ; états en 1440 clair (consigne). Le sombre dépend de D1 |
| D8 | mineure | corrigé | Scénario selon le texte, de 10 à 20 lignes (zone de 400 px = 20 lignes entières), ascenseur au-delà ; la ligne entrevue sous la 20e signale la suite |
| D9 | mineure | corrigé | Fiche sans numéro : plus de ligne d'aide sous Transfert (raison dans l'infobulle de l'interrupteur grisé) ; Message en piste neutre (`Toggle idle` du kit) quand il est sans effet, plus de violet à côté d'un libellé gris |
| D10 | mineure | corrigé | Aperçu 52 × 52, même haut et même hauteur que le champ de 2 lignes |
| D11 | mineure | corrigé | « Enregistrer » désactivé sur une fiche sans modification (`form.isDirty`), infobulle « Aucune modification » |
| O2 | importante | corrigé | Exemple « 01 23 45 67 89 » retiré du champ vide ; le format est dans le message « Numéro non reconnu » |
| O3 | importante | corrigé | Doublons (nom, autres noms, numéro) sur leur propre ligne, en `--warn` (couleur de « existe déjà » des Marques demandées), liens gardés |
| O4 | importante | corrigé | Type vide à la création (le serveur l'accepte : `nullable`) |
| O6 | mineure | corrigé | « Numéro non reconnu » en rouge dès que le champ est rouge, comme l'erreur du serveur |
| O7 | mineure | corrigé | Pied : « Le nom est obligatoire. (3 erreurs) » |
| O8 | mineure | sans changement | `update` redirige vers `brands.edit` : la page est relue (pas de `preserveState` sur succès), la date affichée est celle de la base. L'état simulé n'écrit rien, d'où l'ancienne date |

ui:check (`/brands/create`, `/brands/410/edit`, `/brands/1211/edit`, `/brands/591/edit`) : ✓ partout ; ⚠ 12 px isolé = aide de FormRow (justifié au tour 1).
Capture : `scratchpad/v4/fiche-marque/r2` (1440 et 390 clair, états 1440 clair). Relus : doublons, numero-change, erreurs, création (Transfert), 390 Images.
