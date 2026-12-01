# Décisions du propriétaire (matin du 1er/12)

| Sujet | Décision | Effet sur les pages |
|---|---|---|
| Reverse quotidien sur les appels d'Interne | Normal : ce sont les dépenses Google Ads, importées chaque nuit | Glossaire et Sources : le dire (« dépenses Google Ads, importées la nuit ») ; elles comptent dans le Bénéfice ; « Recalculer » reste exclu pour Interne |
| Franck sans paiement saisi | Payé hors du panel (comptabilité classique) | Aucun changement de calcul ; le solde affiché reste la somme des reverses |
| Compteur d'appels par numéro (CountCallsToPhoneNumbers) | En cours de réparation : laisser comme c'était | Numéros : revenir aux colonnes phonenumbers.total_calls et total_duration, comme avant la refonte, au lieu du comptage refait depuis calls |
| 08 99 et tarif D080 | Tous les numéros sont en D080 | L'audit RSVA garde sa règle, sans note particulière |
| Lien public du Superviseur | Voulu. **Ne toucher à aucune API** : c'est une refonte, pas un audit de sécurité | Aucune remarque de sécurité dans les pages ni dans les docs ; aucune API modifiée (routes/api.php intact, vérifié) |
| IP autorisées | Plage large acceptée ; en pratique, on ajoute les IP une à une | Pas de limite de largeur ni d'avertissement |
| Testeur API dans les statistiques | Ne rien exclure, c'est le but d'un testeur | Retirer tout avertissement « compte dans les statistiques » s'il en a été ajouté un |
| Attribution en masse (bulk-assign) | Supprimer : elle n'était appelée par aucune page et attribuait sans fin réelle, sans historique ni routage | Route `/data/phonenumbers/bulk-assign` et méthode `PhonenumberController::bulkAssign` supprimées ; routes Wayfinder régénérées |
| Reverse des appels non décrochés | Normal et contractuel : le reverse ne dépend que de la durée de l'appel, qu'un agent ait décroché ou non | Aucun changement ; à présenter comme un fait (glossaire, Sources, Centres), sans remarque |
