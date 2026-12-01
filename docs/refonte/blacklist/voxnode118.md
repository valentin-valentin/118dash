# Réponses de voxnode118 : Blacklist (vérifiées dans le code et en prod, lecture seule, nuit du 1er au 2/12)

- **Ce que fait la liste.** Un numéro de la liste n'est jamais bloqué. Il est **prioritaire et surveillé** :
  - il passe en tête de file (QUEUE_PRIO=10), sans attente imposée ;
  - il n'est jamais confié à l'agent IA ;
  - le transfert lui est refusé, et l'appel avec un agent humain est plafonné à 180 s (warning_caller) ;
  - un SMS « URGENT » part quand l'appel est décroché ou rejeté (au plus un toutes les 2 min par couple appelant/numéro) ;
  - ses enregistrements ne sont jamais purgés.

  Le commentaire de BlacklistController.php:79 (« ses prochains appels ne sont plus bloqués ») est faux : ils ne l'ont jamais été.
- **Contenu en prod :**
  - TelOn Blacklist 2 359, TelOn VIP 50, Internal 14, et 1 ligne chacune pour Val Test, Clients, Beatrice SFR, Soraya SFR et Even Media Test : 2 428 en tout, toutes en +33 suivi de 9 chiffres ;
  - Voxwide : 0 ligne, la synchro n'a jamais rien ajouté (cause non vérifiée).
- **Les notes Internal** (« Huissier », « Huissier Orange »…) laissent penser que « VIP » désigne des contrôleurs ou des huissiers connus de TelOn. C'est une déduction, à confirmer par le propriétaire.
- **calls.blacklist_id** n'est rempli que pour un appel décroché par un agent humain. Pour compter tous les appels d'un numéro listé, joindre calls.caller = blacklist.phonenumber (les deux sont en +33).
- **Doublons :** 5 numéros figurent 2 fois (Internal + TelOn VIP). Fusionner les paires, puis poser un index unique, est une proposition pour le propriétaire. Rien n'est fait en prod.
- **disabled_calls.blacklist_id** est exact depuis l'origine : on compte les rejets avec lui. Seul 118dash l'efface (destroy). La table n'a pas d'index sur from.
- **SMS :** 5 destinataires dans DisabledCalls, 4 dans PhoneController. Le 5e est le numéro « testeur ». Est-ce voulu ? Question pour le propriétaire.
