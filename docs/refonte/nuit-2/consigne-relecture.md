# Relecture finale (nuit du 2 au 3/12) : consigne commune

Demande du propriétaire : « un dernier gros tour avec une réflexion UX, UI, perfection, logique… réfléchir à si c'est bien fait, s'il y a des trucs pas top, mal pensés, pas ergonomiques ». L'outil est utilisé des heures chaque jour par plusieurs personnes qui pilotent un centre d'appels (118, renseignements, transferts vers les marques, sources qui affichent nos numéros).

## Ce que tu fais
Tu es un relecteur **neuf, dur et impartial**. Tu ne modifies **aucun fichier** du projet. Pour chaque page de ton groupe :
1. Captures : `npm run ui:shots -- --out <scratchpad>/<groupe> --widths 1440,390 --dialogs <chemins>` (états et fenêtres compris), puis `npm run ui:tiles -- <dossier> --only <motif>` **seulement sur les images que tu vas lire** (jamais tout le dossier : un groupe a produit 3 250 tuiles), et lecture des tuiles **en pleine résolution**. Ouvre aussi la page dans le code (`resources/js/pages/…`) pour comprendre ce qu'elle fait, ses états, ses actions.
2. Trois regards, chacun écrit :
   - **Utilisateur** qui pilote le centre d'appels toute la journée : la page répond-elle à sa question du moment, dans le bon ordre ? Le geste quotidien est-il rapide (clics, clavier) ? Qu'est-ce qui l'agace, le ralentit, l'induit en erreur ? Que cherche-t-il sans le trouver ?
   - **Designer produit niveau Stripe** : hiérarchie, densité, alignements, cohérence avec les autres pages, états vides/chargement/erreur, téléphone, sombre.
   - **Analyste** : chaque chiffre est-il juste (recoupe au moins un total par bloc en SQL sur la base de dev, lecture seule), compris sans explication, comparable, montré comme ailleurs ?
3. **Réflexion de fond** : la page est-elle bien pensée ? Un bloc inutile, mal placé, une information répétée, un mot ambigu, un parcours trop long, une meilleure façon de faire ?

## Règles du propriétaire (toute remarque qui les viole est fausse ; toute violation trouvée est une remarque)
- Chiffres bruts et comparaisons (J-7, S-1, mois précédent) ; jamais d'objectif, de seuil, de statut ou de terme inventé ; pas de total qui n'a pas de sens (ex. total des soldes).
- Pas de cartes à gros chiffres, pas de graphique décoratif, pas de barres à la place des chiffres ; un visuel seulement s'il répond mieux qu'un tableau.
- Une rangée tient sur une ligne ; une seconde ligne seulement quand elle dit quelque chose.
- Rouge = dégradation, seul sens. Zéros et « — » gris.
- **Tout nom de source, de provider ou de company affiché comme donnée porte sa couleur** (marque canonique du kit).
- Pas de paragraphe d'aide : définitions dans l'infobulle des en-têtes. Pas de texte temporaire.
- Aucun élément utile retiré pour régler un problème.
- 118dash montre des faits en base ; il ne recopie jamais une règle de décision de voxnode118.
- Survol de rangée visible sur toutes les cases ; curseur main sur tout cliquable ; une ligne qui ouvre une fenêtre ne reste pas marquée.
- Chaque fenêtre qui montre un objet met son identifiant dans l'adresse (« Copier le lien »).

## Interdits
Jamais `cd`. Aucune modification de fichier du projet. Base en lecture seule. Ne contacter personne (ni voxnode118). Ne pas toucher aux API. Supprimer tes captures à la fin.

## Réponse (format exact)
Pour chaque page : une liste de remarques, chacune :
`[bloquante|importante|mineure] [page › bloc] constat précis (avec mesure, capture/tuile ou fichier:ligne) → correction proposée`
Puis une section **« Questions de fond pour le propriétaire »** : ce qui changerait la façon de travailler (à ne pas corriger sans lui), avec ta recommandation.
Sois exhaustif sur les bloquantes et importantes ; ne remplis pas de mineures pour faire du volume.
