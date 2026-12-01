# Historique du softphone : plan

## À quoi sert la page, pour qui
- **Qui** : la personne qui teste des appels depuis le softphone du panel (propriétaire, superviseur, développeur), et celle qui débogue un appel raté avec voxnode118.
- **Quand** : juste après un appel de test qui s'est mal passé (ou pour retrouver un appel passé), depuis le lien « Historique » du softphone ou depuis Testeurs (« Historique du softphone › »). Pas au menu.
- **Questions, dans l'ordre** :
  1. Mon appel est-il bien parti, et qu'a-t-il donné (répondu, annulé, n'a pas atteint notre serveur, ligne indisponible) ?
  2. Qu'a répondu l'opérateur, combien de temps a-t-il duré, combien de conversation ?
  3. Qu'entend-on (enregistrement dès la composition) ?
  4. Que disent Asterisk et le navigateur (journaux) ? Quels identifiants donner à voxnode118 ?

## Données (API du serveur SIP, `services.sip_api`, gardée telle quelle)
`GET /data/softphone/calls?days=N` → `SoftphoneController::calls` → `GET /panel-calls?days=N` du serveur SIP. Une fiche par appel, plus récente d'abord.

| Champ | Sens | Affiché |
|---|---|---|
| `id` | identifiant du panel (en-tête X-Panel-Call-Id) | fenêtre, copiable ; recherche |
| `started_at`, `ended_at` | début, fin (epoch) | Heure (liste, à la seconde) ; Début, Fin (fenêtre) |
| `number` | numéro composé ; appel du testeur : appelant et appelé collés (« +33600000001+33000000000 », « +33600000002118500 ») | Numéro ; testeur : « appelant → appelé » |
| `dial_status` | ANSWER, NOANSWER, BUSY, CANCEL, CONGESTION, CHANUNAVAIL, NOT_REACHED ; vide : test d'écho (600) ou refus avant numérotation | Résultat |
| `operator_cause` | réponse SIP de l'opérateur (« SIP 200 OK », « SIP 403 Too many simultaneous sessions ») | Réponse de l'opérateur |
| `duration` | durée totale | Durée |
| `dial_seconds` | sonnerie + conversation | fenêtre |
| `answered_seconds` | conversation | Conversation |
| `hangup_cause` | cause Q.850 | fenêtre : « 16 · fin normale » |
| `hangup_source` | canal qui a raccroché (PJSIP/panel-…, dialplan/builtin) | fenêtre |
| `uniqueid`, `callid` | Uniqueid Asterisk, Call-ID SIP | fenêtre, copiables ; recherche |
| `recording_url` | enregistrement mp3 | ▶ dans la liste et « Écouter » dans la fenêtre (lecteur commun AudioBar) |
| `server_log_url`, `browser_log_url` | journaux Asterisk et navigateur | Journaux (liste) ; fenêtre : texte, copier, ouvrir le fichier |
| `pending` | fichiers encore sur le serveur | « envoi en cours » ; la page se recharge toutes les 15 s tant qu'il en reste |
| `updated_at` | dernière mise à jour de la fiche | non affiché (technique, comme avant) |

Actions gardées : période (24 h, 7 j, 30 j, 90 j), Actualiser, écoute, lecture des journaux dans la page (`/data/softphone/calls/{id}/log/{kind}`), ouverture du fichier brut, rechargement automatique pendant l'envoi. `browserLog` (POST du softphone) inchangé.
Ajouts : recherche (numéro ou identifiant : on retrouve l'appel cité par voxnode118), copie des identifiants et des journaux, heure de la dernière actualisation.

Plausibilité (prod, 90 j, 01/12) : 350 appels ; 214 ANSWER, 95 NOT_REACHED (seul le journal du navigateur existe, normal : l'appel n'a pas atteint Asterisk), 36 CANCEL, 3 CHANUNAVAIL, 2 vides (test d'écho 600) ; 0 en attente d'envoi. Journal serveur typique : une ligne (« aucun avertissement ni erreur d'Asterisk pour cet appel ») ; journal navigateur : ~400 lignes, 24 Ko.

## Plan bloc par bloc
1. **En-tête** (`.ui-head`) : « Historique du softphone », période `.ui-seg` collée au titre ; à droite `.ui-fresh` « Actualisé à HH:MM » et `.ui-btn` « Actualiser ».
2. **Recherche et filtre** (ligne sous l'en-tête, comme Marques) : `SearchField` « Numéro ou identifiant du softphone » et `FilterPills` Résultat (échecs, répondus, annulés, sans réponse, occupés), dans l'adresse.
   **Appels** (`.ui-sec` : titre, sous-titre « N appels · N échecs » ; `ListTable` cliquable, largeurs fixes) : Heure · Numéro · Résultat (rouge `ui-neg` seulement pour un échec : n'a pas atteint notre serveur, ligne indisponible, échec du réseau, refusé) · Réponse de l'opérateur · Durée · Conversation (0:00 pour un répondu) · Écoute (`.ui-btn.icon.sm`, ou « envoi en cours »). Pas de colonne Journaux (revue : le seul manque est celui des appels non parvenus, dit par Résultat). Recherche vide sur moins de 90 j : `Notice` « Chercher sur 90 jours ». Erreur : `Notice` + Réessayer. Lecteur : `AudioBar`.
3. **Fenêtre d'un appel** (`DetailDialog`, titre « Appel du 30 nov. 16:42:34 », sous-titre : le numéro, action « Écouter » ou « Enregistrement en cours d'envoi ») : `.ui-dlg-cols` : Déroulé (`ui-facts stack`, sans Début : le titre le porte) et Identifiants (Numéro brut, identifiant du panel, Uniqueid, Call-ID, `CopyButton`) ; dessous, Journaux : `.ui-seg` Asterisk / Navigateur, copier, « Ouvrir le fichier › », texte défilant à la hauteur du contenu ; journal du navigateur affiché à l'heure de Paris (fichier brut en UTC).

## États déclarés (`window.__uiStates`, hors production)
chargement, erreur, erreur-rechargement, vide, recherche-vide, echecs, envoi-en-cours, lecture, fenetre-non-parvenu, fenetre-navigateur, fenetre-envoi, fenetre-journal-erreur. Fenêtre par défaut : `data-shot="appel"` (première rangée).

## Questions de fonctionnement pour voxnode118 (via le coordinateur)
- Le champ `number` d'un appel du testeur colle appelant et appelé (« +33600000001+33000000000 ») : est-ce bien « appelant + appelé » ? Appelant masqué : seul l'appelé reste, indiscernable d'un appel direct. Un champ `test` ou deux champs séparés dans `/panel-calls` lèveraient l'ambiguïté.
- `dial_status` vide hors 600 : toujours le refus « 5 appels simultanés » ? En prod, ce refus arrive en CHANUNAVAIL + « SIP 403 Too many simultaneous sessions ».
