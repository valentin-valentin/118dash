# Groupe Marques : corrections de la relecture (nuit du 2 au 3/12)

Un seul passage, sans nouvelle revue par agents. Chaque remarque retenue, ce qui a été fait, et la preuve.

## Fiche marque (`BrandSheet.vue`)

1. **Numéros courts (bloquant) : corrigé.** `norm()` applique la règle de `BrandController::comparable` (FR normalisé, sinon international sans séparateurs), puis remet `+33` devant les chiffres seuls que `formatPhone` affiche sans indicatif (3 à 8 chiffres, sans 0 devant : « 3646 » → `+333646`, « 901 » → `+33901`, « 14274403 » → `+3314274403`).
   - Aller-retour vérifié sur les 13 formes de dev et sur +33 / +32 / +49 : la valeur affichée redevient exactement la valeur stockée, et elle est valide.
   - Capture `/brands/37/edit` : le champ affiche « 3646 », sans bord rouge, sans message, et Transfert est à oui en accent.
   - Enregistrement de la note seule d'Ameli (id 37), avec la charge utile du navigateur (`phonenumber = +333646`), dans une transaction annulée : réponse 302 vers la fiche. Pas de refus, pas de journal « fiche modifiée » (numéro inchangé), et après l'annulation la note et `updated_at` sont ceux d'avant. Côté navigateur, `changes` est vide, donc pas de fenêtre « 3646 devient 3646 ».
2. **Garde de sortie : faite.** Elle suit le modèle du Serveur SIP (`router.on('before')` + `beforeunload`) avec le `ConfirmDialog` du kit : « Abandonner les modifications ? », « Continuer la saisie » / « Abandonner ». Elle couvre « Annuler », « ‹ Marques », le menu, la recherche et la fermeture de l'onglet. L'état déclaré `garde-sortie` est capturé.
3. **Type :** le texte libre avec suggestions est gardé dans la fiche. Le formulaire de création des Marques demandées passe lui aussi au texte libre, avec la même `datalist` triée par libellé français. Un type vide est refusé avec le message « Le type est obligatoire. » (le serveur l'exige).
4. **Message quand Transfert est à non :** dans la création des Marques demandées, la piste est neutre, le texte grisé et suivi de « (lu seulement si Transfert) », comme dans la fiche.

## Marques (`Brands.vue`, `BrandController`, `BrandTransfers`)

5. **« Transferts 30 j » et « Durée » sont triables.** Les deux valeurs sont calculées pour toutes les fiches. Les comptes viennent de `BrandTransfers::all()`, déjà en cache 300 s. Les durées viennent du nouveau `BrandTransfers::allDurations()`, en cache 300 s, avec une requête groupée par nom, numéro et durée : la médiane est pondérée et identique à l'ancien calcul. Le tri est fait sur les identifiants filtrés, puis la page est lue avec `FIELD(id, …)`. La durée se trie sur la moyenne, les fiches sans transfert restent en dernier et les égalités suivent le nom. L'affichage prend les mêmes valeurs que le tri.
   - **Mesure en dev.** Il n'y a aucun transfert dans les 30 derniers jours en dev (dernier appel le 9/11). La mesure est donc faite avec « maintenant » fixé au 9/11, soit 16 121 transferts sur 30 jours. Premier appel sans cache : 0,19 s. Ensuite : 0,02 s.
   - **Recoupement.** Free (déjà client) donne 80 transferts, 210 s de moyenne et 161 s de médiane, les mêmes chiffres que `forBrands`/`durations`. Ameli donne 16 transferts, 521 s de moyenne et 452 s de médiane. Le cache de l'essai a été vidé.
   - État déclaré : `tri-transferts`.
6. **Interrupteurs : c'était un défaut du kit, corrigé dans `theme.css`.** Il y a maintenant trois rendus : « non » avec une piste claire (`--line-3`) et une pastille ombrée, « oui sans effet » (`.idle`, seulement sur « oui ») en gris `--tx-4`, et « oui » en accent. Sont concernés Marques, la fiche marque, Marques demandées, Fournisseurs, Fiche source, Serveur SIP et Testeurs. Le changement touche la couleur seulement, pas les dimensions. `ui:check /sources/create` est sans ✗. Serveur SIP et Testeurs n'ont pas été lancés, car ils appellent des API externes.
7. **Téléphone :** les colonnes Numéro et Transferts 30 j disparaissent au téléphone. Sous le nom, une seconde ligne affiche « 01 40 21 37 60 · 12 transferts ». La période et les transferts communs sont dans l'infobulle. La colonne Nom fait 200 px. Le bouton « Vérifier les transferts » reste visible au téléphone, sur la rangée de « Nouvelle marque ». Le bouton Appeler n'est plus dans le tableau au téléphone : il reste dans la fiche, qui s'ouvre d'un toucher.

## Marques demandées (`BrandRequests.vue`, `HandledTab.vue`, `BrandPicker.vue`)

8. **⌘↵ sans case cochée** ouvre le récapitulatif du lot de la pile (`openRecap(true)`) quand le lien « Récapitulatif » est affiché (hors recherche, lot non vide). Le libellé de la feuille des raccourcis est mis à jour.
9. **Réservation :** elle est renouvelée seulement quand l'onglet est visible. Le serveur la fait expirer après 90 s (`HOLD_SECONDS`), ce qui a été vérifié. De plus, une demande prise entre-temps par un autre poste n'est pas reprise : avant, le renouvellement écrasait sa réservation.
10. **« non transcrite » :** la vérification lit maintenant la transcription. D'après le code de l'analyse (plan § 2, `BrandRequestTriage::heard`), `heard_names = []` veut dire « jamais nommée » (texte inchangé). `heard_names = NULL` alors qu'une transcription existe veut dire qu'aucun nom n'a été enregistré : c'est l'anomalie de la copie de dev (A20, par exemple « laposte »). Le dossier affiche alors « aucun nom repéré ». « pas encore analysée » aurait été faux, car la demande n'est pas en pile 4. Sans transcription : « non transcrite » (plus de 7 jours) ou « pas encore transcrite ».
11. **Palette, homonymes :** quand plusieurs fiches ont la même clé de nom, la seconde ligne commence par le pays, le type et le n° (« FR · voyage · n° 15 »). « désactivée » reste l'étiquette à côté du nom. Le serveur renvoie maintenant `country`. État déclaré : `palette-homonymes` (Air Algerie FR / Air Algérie BE).
12. **Récapitulatif :**
    - les rangées tiennent sur une ligne quand aucune n'a de seconde ligne ;
    - `x` sans ligne marquée marque la première, et le `x` suivant la retire (pour ne pas retirer une ligne que l'utilisateur n'a pas vue marquée) ;
    - le sous-titre se lit comme une phrase : « chaque demande à la fiche proposée par le nom tapé », ou « … par le même numéro · confiance haute ».
13. **Nom tapé en double :** il reste dans l'en-tête seulement (« tapé aussi … »), qui le montre avant la décision pour tout le groupe. La ligne « Nom tapé » des faits est retirée. Le nom tapé de chaque appel passe dans l'infobulle de sa pastille, pour ne rien perdre.
14. **« X existe déjà » :** le bouton principal devient « Associer à X » (ou « Réactiver et associer à X »), avec la même action que le lien. ⌘↵ fait la même chose. Un bouton secondaire « Créer » apparaît : le serveur refuse le même nom, et le message le dit sous le champ. « Fermer le formulaire » devient « Fermer » dans ce cas, pour que le bouton principal ne soit pas coupé. État déclaré : `associer-plutot`.
15. **Onglet Traitées :** la colonne « Par » est placée après Résultat. Elle affiche le nom du compte (`users.name` de l'adresse `handled_by`, renvoyé par `by_name`), ou « softphone » ; l'adresse complète est dans l'infobulle. Les largeurs sont revues : le tableau tient à 1 280 sans défiler (capture) et `ui:check` est sans ✗ à 1 440.

## Vérifier les transferts (`TransferCheck.vue`, `BrandCheckController`)

16. **Interrupteur Transfert dans la fenêtre d'une marque.** Il utilise le même `PATCH /data/brands/{id}/flags` que le tableau Marques. La mise à jour est optimiste ; en cas de refus, la valeur revient et le message s'affiche en bas. Il est grisé sans numéro valide, et neutre quand il est à oui sans numéro valide. Le serveur renvoie maintenant `can_transfer` et `transferable`. « Fiche de la marque » s'ouvre dans un nouvel onglet, avec l'icône d'ouverture externe.
    - Au téléphone, le bouton « Copier le lien » passe seul sur une deuxième rangée des actions (capture 390). C'est lisible, mais à reprendre si le propriétaire le juge mal placé.

## Pas fait (questions pour le propriétaire)

Le seuil « Médiane sous 60 s », l'action par défaut de la pile « Sans numéro » et l'ajout de chiffres dans la fiche marque n'ont pas été touchés.

## Preuves

- `php -l` est sans erreur sur `BrandController.php`, `BrandRequestController.php`, `BrandCheckController.php` et `Support/BrandTransfers.php`.
- `npm run ui:check -- /brands /brands/requests /brands/37/edit /brands/create /brands/transfer-check` est sans ✗ (seulement des ⚠ de styles isolés, déjà présents). Même résultat sur `/brands/requests?tab=traitees`, `/brands/transfer-check?days=90` et `/sources/create`.
- Captures 1440 clair et 390 relues en pleine résolution (tuiles) : téléphone de Marques, tri par transferts, fiche 37 (numéro), garde de sortie, Associer plutôt, palette avec homonymes, récapitulatif, Traitées (1280 aussi), fenêtre de Vérifier les transferts (1440 et 390). Les captures ont été supprimées ensuite.
