# Questions de fond pour le propriétaire (nuit du 2 au 3/12)

Ce qui changerait la façon de travailler : rien n'est fait sans ta décision. Ma recommandation est donnée pour chacune.

## Marques
1. **Seuil « Médiane sous 60 s » de Vérifier les transferts.** C'est un seuil choisi par la page, et il fait revenir automatiquement une marque dans « À vérifier ». Recommandation : le garder, comme réglage visible qu'on peut changer (c'est un filtre, pas un statut), et noter la décision. Autre possibilité : trier par médiane, sans seuil.
2. **La fiche marque n'a aucun chiffre.** Celui qui change un numéro ne voit pas ce qu'il touche. Recommandation : une ligne de faits sous le titre, sans bloc en plus : transferts 30 j (comparés à S-1), dernier transfert, noms ajoutés depuis les demandes.
3. **Pile « Sans numéro » (19 demandes sur 30 en local).** Le geste par défaut (↵) crée une fiche sans numéro, donc sans transfert, alors qu'il y a déjà 615 fiches sans numéro. Recommandation : que ↵ lance plutôt la recherche du numéro, et que la création sans numéro devienne un geste volontaire. C'est un choix métier.

## Décisions prises cette nuit sans toi (réversibles)
- Fiche marque : le Type reste en texte libre avec suggestions, comme l'ancien panel. Le relecteur proposait une liste fermée. J'ai refusé : c'est le fonctionnement d'avant, remis à ta demande.

## Dashboard, Service, Live
4. **Couleur des écarts (proposition du 30/11, toujours sans réponse, `conventions.md:10`).** Le Dashboard colore tout écart de ±10 %, donc une baisse de volume ou de reverse apparaît en rouge. Service ne colore rien. Recommandation : colorer selon le sens. Hausse des perdus ou de l'attente en rouge ; volumes et reverse en gris, puisqu'une baisse n'y est pas une dégradation. La même règle partout.
5. **Couleurs des sources en base.** Mehdi et Mehdi 2 sont toutes les deux rouges (`sources.color = 'red'`), donc indiscernables, et ce rouge se confond avec le rouge « dégradation ». Recommandation : couleurs uniques, sans rouge, contrôlées à la saisie. C'est toi qui choisis les couleurs : je n'y touche pas.
6. **Service avant les dates de mesure** (Notre serveur mesuré depuis le 3/11). Les jours d'avant affichaient 0 ; j'affiche maintenant « — » avec « non mesuré avant le 3/11 ». Question : faut-il en plus empêcher d'aller sur ces jours ?
7. **Relecture de Live.** Elle a été faite à 4 h du matin, service fermé, donc sur des données vides. À refaire en journée : je te le signale plutôt que d'inventer un jeu de données complet.

## Appels, À vérifier, Alertes agents, Liste noire
8. **Juger un appel n'existe nulle part.** On retrouve un appel et on l'écoute en 4 gestes, mais aucun verdict n'est enregistré : « écouté », « RAS / à reprendre », commentaire. La coche « Écouté sur ce poste » d'À vérifier n'existe que dans le navigateur, donc un collègue ne la voit pas. Recommandation : un verdict simple en base (qui, quand, RAS ou à reprendre, note), posable depuis la fiche d'appel et visible par tous. Il faudrait une table : c'est une décision pour toi (et peut-être voxnode118).
9. **Une seule fiche d'appel.** Appels et À vérifier ont chacune la leur, et elles divergent déjà : titres, faits, fichiers, argent, audio. Recommandation : une seule fiche, avec une section « Cas » en plus côté À vérifier. C'est un chantier moyen, que je ne fais pas sans ton accord.
10. **Raccrochés, deux sources.** À vérifier lit `calls.phone_agent_hangup` ; Alertes agents lit le journal de présence, souvent absent (« — »). Recommandation : une seule source, celle des appels.
11. **Rejets de la nuit.** L'analyse des rejets ne compte que de 08:00 à 20:00, sur toutes les vues. Avant l'ouverture, Service montre le dernier rejet enregistré et un lien vers la veille, mais ne compte pas ceux de la nuit. Faut-il les compter (ça change la définition) ?

## Centres, Performance CC, Téléphonie
12. **Centres et Performance CC font doublon.** Elles répondent aux mêmes questions sur les mêmes données. Pour octobre, elles donnent des écarts différents (−12,6 % contre −15,8 %) : Performance CC compare un mois choisi à la main aux 30 jours d'avant, et non au mois précédent. Ce que Performance CC a en plus :
    - la courbe d'évolution jour par jour par centre ;
    - la case « retirer un centre des totaux » ;
    - le préréglage « 7 derniers jours ».

    Comme tu l'as demandé, je n'ai pas touché à son contenu. Seule correction : sa session MySQL passe en UTC, ce qui était un vrai défaut de calcul (les appels sans centre et les jours étaient décalés de 4 h en local). Recommandation : dis-moi ce qui t'a manqué dans Centres. Si c'est la courbe, elle a sa place dans Centres, parce qu'elle répond mieux qu'un tableau à « est-ce que ça progresse ? ». On retirerait alors Performance CC du menu.
13. **Interne dans le bénéfice des centres.** Le reverse d'Interne, ce sont les dépenses Google Ads, soit environ un tiers du reverse de chaque centre. Faut-il le compter dans le bénéfice des centres ? À trancher avant le prochain rapport envoyé aux centres.
14. **Serveur SIP : les 26 IP autorisées n'ont pas de nom.** On ne sait pas à quel fournisseur appartient chaque IP, donc laquelle retirer. Recommandation : un libellé par IP. Il faut une donnée nouvelle : côté API, ou une correspondance tenue dans 118dash.
15. **Serveur SIP : « Enregistrements d'appels : 0 o, 1 fichier, du 22 oct. »** avec une conservation de 180 jours. C'est suspect : les enregistrements partent peut-être déjà dans le cloud. À me confirmer, ou à demander à voxnode118, pour l'écrire en infobulle.

## Appels (suite)
16. **`prepose9TEST` (Meriem, Maroc).** Le relecteur le prenait pour un compte de test à cause du « TEST » dans son nom. Les données disent le contraire : 33 885 appels depuis février 2024, 959 décrochés en octobre. Il reste compté comme un vrai agent. Si c'est vraiment un compte de test, c'est une ligne dans `App\Support\Agents::isTest`.

## Décisions prises cette nuit sans toi (suite)
- Les motifs bruts (`brand_not_found`, `client_forgot_to_hangup`…) sont traduits avec les libellés du poste agent, partout : fiche d'appel, À vérifier, export.
- Le pied « 50 par page » est masqué sous 50 rangées dans toutes les listes (composant commun), et plus seulement dans À vérifier.

## Numéros, Sources, Fournisseurs
17. **Saisir des parts plutôt que des poids ?** On pense « 70/30 », mais on tape des poids. Recommandation : garder les poids, puisque c'est le fait enregistré en base, et rendre seulement le passage d'un poids à l'autre plus rapide (Tab, déjà fait cette nuit).

## Décisions prises cette nuit sans toi (suite)
- « Dernier paiement » reste le nom du fait (le dernier débit versé). « Débit / Crédit » sert pour les mouvements, l'éditeur et « Vérifier le solde ».
- Un même ordre partout pour le couple : « Provider · Company » (Numéros affichait l'inverse).
- L'avertissement « notre serveur seulement » garde le conseil « Ajoutez un fournisseur qui passe par Voxnode » : tu as demandé un avertissement très clair. Le relecteur proposait de le retirer, j'ai refusé.
- La règle « notre serveur utilisable » (3 réglages) reste. Tu l'as validée hier soir sur le conseil de voxnode118. En local, le réglage est absent, d'où « serveur désactivé » en rouge ; en prod, il est présent.

## Passage transversal
18. **Deux motifs n'ont pas de libellé court sur le poste agent** : `individual_not_found` et `package_carrier_not_found`. J'ai repris le début de leur message : « Je ne trouve pas de résultats pour cette recherche », « Je ne trouve pas ce numéro de colis ». À raccourcir si tu préfères.
19. **Séparateur de milliers.** Selon la page, c'est une espace fine ou une espace insécable. À l'écran, on ne voit pas la différence. Pour l'unifier, il faudrait un format commun dans le kit, sur une dizaine de pages : je ne l'ai pas fait cette nuit.
