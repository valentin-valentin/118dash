Je n'ai rien modifié. Une ligne par remarque :

O1 | bloquante | 8.4 Clavier | `Entrée` valide la proposition, quelle que soit la pile. Dans « Numéro trouvé », la proposition est « Créer », donc une touche crée une marque activée, visible des agents tout de suite, sans que personne ait vérifié le numéro. En enchaînant vite, des marques fausses partent chez les agents. | Dans les piles « Nom déjà connu » et « Numéro déjà connu », `Entrée` = associer. Dans les autres, `Entrée` ouvre seulement le formulaire prérempli, et la création demande une deuxième validation (`Ctrl+Entrée`).

O2 | bloquante | 8.4 Clavier | `1`–`5` (choisir une marque) et `Shift+1–5` (prendre un numéro) ne marchent pas sur un clavier AZERTY : les chiffres s'y tapent déjà avec Maj. En plus, on ne sait pas si `1` choisit la marque ou associe directement. | Lire `event.code` (Digit1…). Mieux, utiliser deux touches de préfixe, par exemple `m`+chiffre pour une marque et `n`+chiffre pour un numéro. Écrire dans le plan que choisir ne fait que présélectionner et que `Entrée` applique.

O3 | bloquante | 8.1 piles / § 6 | La pile « Marque jamais nommée » est vide en prod : les 470 ont des noms entendus. Les demandes inutilisables (une personne, « mutuelle », « IARD » : 78 sur 475 déjà traitées, environ 16 %) tombent donc dans « Nom proche » ou « Numéro trouvé », où ChatGPT a sans doute trouvé un numéro. Le « Classer sans marque en lot » ne servira à rien. | Mesurer en prod sur les 78 déjà classées sans marque ce qui les distingue (nom générique, nom de personne, confiance faible). Sinon, assumer : `x` = une touche, appliqué tout de suite, annulable avec `u`. Retirer la promesse du lot.

O4 | importante | 8.4 Dossier | Le dossier fait cinq sections empilées, et la décision est la 4e. À 1440 px, avec la transcription, deux tableaux et le formulaire, il faut défiler pour chaque demande. C'est le premier frein à la vitesse. | Mettre une barre de décision fixe en haut du dossier : la proposition, son motif, Associer / Créer / Sans marque. Le contexte vient en dessous. Le formulaire de création s'ouvre à la place des tableaux.

O5 | importante | 8.1 ordre des piles | « Nom proche » passe avant « Numéro trouvé ». Les motifs faibles (« même premier mot », « mots en commun ») vont donc avaler beaucoup de nouvelles marques qui ont pourtant un bon numéro. Les comptes des piles seront trompeurs, et la vraie action (créer) sera cachée derrière une mauvaise proposition d'association. | Garder dans « Nom proche » seulement les motifs forts (mêmes mots, faute de frappe, commence pareil). Les motifs faibles restent affichés comme candidates dans le dossier, mais ne décident pas de la pile. Mesurer avec M6.

O6 | importante | 8.1 / 8.5 « Numéro déjà connu » | Un même numéro ne veut pas dire la même marque. Il y a 67 numéros partagés par 154 fiches, et des standards de groupe (Orange / Sosh, La Poste / Banque Postale). Le plan ne dit pas ce qui se passe quand le numéro appartient à plusieurs fiches, ni quand la confiance est faible. | N'admettre au lot que : une seule fiche activée, site officiel, confiance haute. Tout le reste passe en traitement un par un. Le récapitulatif montre la confiance et le nombre de fiches.

O7 | importante | 8.5 lot « Nom déjà connu » | La correspondance est sûre si elle vient du nom tapé ; elle l'est moins si elle vient seulement du nom entendu, puisque la transcription se trompe (« reinnes » donne Europcar, qui a deux fiches). Le récapitulatif d'une ligne ne permet ni d'écouter ni de lire l'extrait. | Séparer « nom tapé = marque » (lot) et « nom entendu seul » (lot avec l'extrait de la réplique dans la ligne, ou traitement un par un). Exclure du lot les marques qui ont deux fiches.

O8 | importante | 8.4 / 8.5 autres noms | Un autre nom ne sert pas seulement à la recherche. Le softphone associe automatiquement toute nouvelle demande dont le nom a la même clé (§ 3.1). Un nom tapé générique (« mutuelle », « assurance », « banque ») coché par défaut détournera donc définitivement toutes les demandes futures vers cette marque. | Pour chaque pastille, afficher le fait : « déjà tapé dans N demandes », « est un autre nom de Y », « mot courant ». Décocher par défaut un nom tapé qui ne ressemble pas à 70 % ou plus au nom de la marque.

O9 | importante | 8.4 Dossier, contexte | Il manque le résultat de l'appel lui-même : l'agent a peut-être fini par trouver et transférer la marque pendant ce même appel (`calls.brand_name` de cet appel). L'historique de la route A exclut justement cet appel. | Ajouter « Cet appel : transféré à X / non transféré, durée » dans « Ce qu'a dit le client ». C'est la réponse la plus fiable qui existe, et elle est déjà en base dans 118dash.

O10 | importante | 4 inventaire → 8.4 | Plusieurs choses de l'inventaire disparaissent du dossier :
- « Chercher sur Google » (indispensable pour les 98 demandes sans numéro) ;
- vitesse 1–2×, −10/+10 s, « Revenir au nom », repère ;
- « Ouvrir la fiche marque » ;
- « Demandes déjà traitées pour ce nom » (`handled`).

Corrections :
- Google : touche `g`, lien prérempli avec le nom entendu et le nom tapé.
- Lecteur : tout lister, avec `←`/`→` pour ±5 s (j/k restent pour la navigation) et `r` pour revenir au nom.
- Fiche marque : lien dans chaque candidate.
- `handled` : en faire un motif, par exemple « déjà classée sans marque 2 fois » ou « déjà associée à X le 12 nov. ».

O11 | importante | 8.4 Associer | Le § 1 dit « éventuellement corriger son transfert », mais le formulaire Associer ne propose que les autres noms. Pas d'interrupteur Transfert (l'actuel l'a), et rien pour le cas fréquent où la marque existe avec un ancien numéro alors qu'un numéro différent vient d'être trouvé. | Dans Associer : l'interrupteur Transfert, et « Remplacer le numéro de la marque (+33… → +33…) » quand un numéro trouvé diffère du sien, avec l'ancien numéro gardé pour pouvoir annuler.

O12 | importante | 8.7 Annulation | « `added_aliases` et `handled_*` suffisent pour annuler » est faux. Une réactivation, un changement de Transfert ou de numéro fait depuis la page ne peut pas être défait sans connaître l'état d'avant. L'annulation d'un lot (`u` = seulement la dernière action ?) n'est pas définie non plus. | Garder l'état d'avant de chaque changement de marque (une colonne JSON `brand_before` sur la demande suffit). `u` après un lot annule tout le lot, et le bandeau le dit : « 23 associations · Annuler ».

O13 | importante | 8.7 Traitées « par qui » | Le § 1 dit « compte partagé ». Le filtre par personne et la colonne « par qui » ne montreront donc qu'un seul nom. | Ou bien des comptes nominatifs (à demander au propriétaire), ou bien retirer ce filtre. Ne pas promettre un historique par personne.

O14 | importante | 8.5 / serveur, deux personnes | `handle()` met à jour seulement les demandes encore en attente, mais `link()` a déjà ajouté les autres noms et changé Transfert avant. Si deux personnes traitent la même demande, la seconde modifie la marque pour une demande déjà traitée, et `create` crée un doublon. | Dans la transaction : vérifier que toutes les demandes sont encore en attente, sinon refuser (409 « déjà traitée par … »). La liste retire alors la ligne.

O15 | importante | 8.2 Regroupement | Les regroupements automatiques par « nom entendu principal » et par « premier numéro trouvé » reposent sur la transcription et sur ChatGPT, les deux sources les moins sûres. Une seule action s'applique ensuite au groupe entier, et aucun geste ne permet de sortir un appel du groupe. | Fusionner d'office seulement sur la clé tapée. Proposer les autres regroupements comme « semblables » (traiter ensemble = cocher). Prévoir « Retirer cet appel du groupe ».

O16 | importante | 11.3 Réactivation | « Réactiver » coché par défaut, et proposé en lot, est dangereux : une marque est souvent désactivée parce que son numéro est mort ou que la marque a fermé. | Décoché par défaut, jamais dans un lot. Afficher la date de désactivation et le dernier transfert vers la marque.

O17 | importante | 8.4 « s » (passer) | « Je ne sais pas encore » ne laisse aucune trace. Les cas difficiles restent en tête de pile, avec l'ordre « plus ancienne d'abord », et on butera dessus à chaque séance. | Ranger en fin de pile les demandes passées pendant la séance. Pour la suite, trier par appels récents sur ce nom puis par ancienneté, et dire dans le plan l'ordre dans chaque pile (aujourd'hui absent du § 8.4).

O18 | importante | 8.4 / 8.8 Vérification du numéro | Le bouton Appeler existe seulement pour les numéros trouvés, pas pour un numéro tapé à la main. Après un appel de vérification, il ne reste aucune trace, alors que c'est l'étape la plus longue (30 à 90 s de serveur vocal). Rien ne dit quand on peut se passer de l'appel. | Appeler aussi le numéro du champ, et vérifier aussi un numéro tapé (« déjà le numéro de X »). Une règle visible : site officiel + confiance haute → pas d'appel ; sinon appel conseillé. L'appel reste un choix.

O19 | mineure | 8.8 Création | Le champ numéro doit accepter le format collé depuis Google (« 01 23 45 67 89 », « 09.69.32… », « 3646 ») et le convertir. Le plan reprend la règle du serveur (+33/+32/+49) sans parler de la saisie. Le type « service » par défaut n'est pas justifié. | Convertir à la saisie et afficher le numéro normalisé. Mettre par défaut le type le plus fréquent parmi les 278 marques déjà créées depuis les demandes (à lire).

O20 | mineure | 8.4 `espace` | Écouter avec `espace` entre en conflit avec la recherche `/`, le formulaire et les pastilles. | Écrire la règle : aucun raccourci d'une lettre quand le curseur est dans un champ, et `Échap` sort du champ.

O21 | mineure | 10 Tableau des marques | Les autres noms sont en lecture seule (deux, puis « +N »). Or le § 7.6 dit que les associations passées ont déjà ajouté des formes fausses aux marques, et rien ne permet de les retrouver ni de les nettoyer. Les bascules ne se font que ligne par ligne, alors que le propriétaire dit les changer « en série ». | Ajouter un filtre « Autres noms ajoutés depuis une demande » qui ouvre la fiche. Les bascules ligne par ligne suffisent si la recherche et les filtres permettent de cibler (y ajouter le filtre « Même numéro qu'une autre fiche »).

O22 | mineure | 9 / § 6 | Le plan ne fixe aucun temps cible ni nombre de gestes par cas, alors qu'il chiffre l'outil actuel à 6 à 10 heures. On ne pourra pas dire au prototype si c'est réussi. | Inscrire les cibles et les mesurer au prototype (mes estimations avec ce plan, une fois corrigé) :

| Cas | Gestes | Temps |
|---|---|---|
| Marque existante évidente, en lot | 3 clics pour N demandes | 2–3 s chacune |
| Marque existante évidente, une par une | 1 touche | environ 5 s |
| Marque existante à chercher | `/` + 4 lettres + `Entrée` + `Entrée` | 15–25 s |
| Nouvelle marque avec numéro sûr | `c`, choisir le numéro, valider | 20–30 s |
| Nouvelle marque avec appel de vérification | même chose + l'appel | 60–90 s |
| Sans numéro (Google, coller) | `g`, coller, valider | 60–120 s |
| Inutilisable | `x` | 5–10 s |

Pour 470 demandes, cela fait environ 2 à 3 heures, contre 6 à 10 aujourd'hui, à condition de corriger O1 à O5.

Verdict : la direction est juste (piles par fait, motif en mots, clavier, lot avec récapitulatif, recherche sur toutes les fiches), mais en l'état je ne viens pas à bout des 470 sereinement. `Entrée` peut créer sans vérification, les touches chiffrées ne marchent pas en AZERTY, les cas inutilisables n'ont pas de vraie pile, la décision est en bas du dossier, et plusieurs outils de l'actuel disparaissent (Google, réglages du lecteur, demandes déjà traitées) : il faut un nouveau tour sur le plan avant le prototype.