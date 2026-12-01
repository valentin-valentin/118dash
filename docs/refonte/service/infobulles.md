# Service : infobulles (relevé du code, 01/12/2026)

Relevé de `resources/js/pages/Service.vue` tel qu'il est aujourd'hui, sans correction. Les parties entre `{…}` sont calculées. « · » sépare les morceaux d'une infobulle composée. Champs de l'API : réponse de GET `/pilotage` (`fate.*`, `days[]`, `weeksSummary[]`, `rows[].cells[]`, `teamSummary[]`, `coverage`, `ringsByAgent`) et GET `/voxnode-queue-examples`.

Règles communes :
- Une ligne sans infobulle propre a pour infobulle son libellé (ModelTable).
- Toute valeur comparée ajoute « Comparé : {valeur} ({écart}) ».
- Sans écart, l'infobulle donne la raison :
  - « Pas de période comparée » ;
  - « {n} jours ouverts contre {m} : pas d'écart » ;
  - « La période comparée n'a pas les deux plateformes tous les jours : pas d'écart » ;
  - « Mesure absente certains jours d'une des deux périodes : pas d'écart » ;
  - « Plateforme sans appels certains jours : pas d'écart » ;
  - « Une plateforme n'est pas mesurée sur toute la période comparée : pas d'écart sur le Total » ;
  - « 0 contre 0 : pas d'écart » ;
  - « Pas de valeur à comparer » ;
  - « Écart sous la précision de Voxnode (10 s) ».

## Le service (bloc 1), et mêmes colonnes dans Jour par jour / Semaine par semaine

| Où | Colonne ou ligne | Texte exact | Champ de l'API |
|---|---|---|---|
| En-tête | Appels | Appels aux heures d'ouverture, sans les tests ni l'agent IA (donc différents du Dashboard) = décrochés + perdus + ni décrochés ni perdus | `fate.{pf}.calls` |
| Cellule, par plateforme | Appels | {part} des appels · {décrochés} décrochés + {perdus} perdus + {autres} ni décrochés ni perdus | `calls`, `fate.all.calls`, `answered`, `lost`, `other` |
| En-tête | Décrochés | Appels décrochés par un agent | `answered` |
| Groupe | Perdus en attendant un agent | Raccrochés en attendant un agent, après l'attente imposée | — |
| En-tête | En % | Perdus en attendant un agent / mis en file (passés en file d'attente d'un agent, distribués aussitôt compris). Voxnode depuis le 9/11. Moment inconnu hors du calcul. Total : somme des perdus / somme des mis en file des deux plateformes, chacune sur ses jours mesurés | `lostQueue`, `queued` |
| Cellule | En % | {perdus} perdus / {mis en file} mis en file[ (somme des deux plateformes)][ ; dont {n} perdus en moins de 5 s en attendant un agent] | `lostQueue`, `queued`, `hangups.{pf}[0].queue` |
| En-tête | Appels (perdus) | Raccrochés en attendant un agent, après l'attente imposée | `lostQueue` |
| Cellule | Appels (perdus) | Dont {n} perdus en moins de 5 s, surtout des appels sans attente imposée (prioritaires) | `hangups.{pf}[0].queue` |
| En-tête | Jamais servis | Parmi les perdus en attendant un agent : numéro non servi avant la fin du jour, sur les deux plateformes ; numéros masqués exclus | `lostNotServed` |
| Groupe | Autres perdus | Perdus avant la file (accueil et attente imposée), ou à un moment non mesuré | — |
| En-tête | Avant la file | Avant la file (accueil et attente imposée) : raccrochés pendant le message d'accueil ou l'attente imposée (voulue) ; aucun agent, mais pas faute d'agents | `lostForced` |
| En-tête | Moment inconnu | Perdus dont le moment où ils ont raccroché n'est pas mesuré, jours non mesurés compris | `lostUnknown` |
| Cellule, Voxnode | Moment inconnu | Chez Voxnode : raccrochés avant d'apparaître chez Voxnode (en général pendant l'accueil), et tous les perdus des jours non mesurés | `fate.voxnode.lostUnknown` |
| Groupe | Attente d'un agent | Décrochés seulement, sonnerie comprise ; Voxnode à 10 s près ; jamais cumulée entre plateformes | — |
| En-tête | 9 sur 10 | Attente d'un agent, sonnerie comprise, que 9 décrochés sur 10 n'ont pas dépassée. Décrochés seulement ; Voxnode à 10 s près | `realWait.p90` |
| Cellule | 9 sur 10 | Sur {n} décrochés mesurés · la plus longue : {max}[ · Chez Voxnode : attente dans leur file après l'attente imposée ; valeur et écart à 10 s près] | `realWait.n`, `realWait.max` |
| En-tête | Médiane | Attente d'un agent, sonnerie comprise, que la moitié des décrochés n'a pas dépassée. Voxnode à 10 s près | `realWait.median` |
| Cellule, Voxnode | Médiane | Chez Voxnode : attente en deux temps : une partie des appels est prise aussitôt, les autres restent 1 à 3 min en file ; la médiane peut valoir 0 s · Chez Voxnode : attente dans leur file après l'attente imposée ; valeur et écart à 10 s près | `realWait.median` |
| Ligne Notre serveur / Voxnode (couverture partielle) | Libellé | Pertes mesurées {n} jours sur {m} ; les perdus des jours non mesurés sont comptés en moment inconnu | `coverage.{pf}.lossMeasured`, `coverage.days` |
| Semaine par semaine, ligne d'une semaine (couverture partielle) | Libellé | {Plateforme} : [appels {n} jours][, pertes mesurées {n} jours] sur {m} ; les perdus des jours non mesurés sont comptés en moment inconnu | `weeksSummary[].{pf}.days.calls`, `.days.loss`, `openDays` |
| Jour par jour / Semaine par semaine | Agent libre, resté en file | Agent libre, client resté en file : agent sonné, pas décroché + agent libre, non distribué. Chiffre prudent : appels qui n'ont jamais manqué d'agents. Sans écart | `queueCauses.rang` + `queueCauses.not_distributed` |

## Demi-heure par demi-heure (vue Jour)

| Où | Colonne ou ligne | Texte exact | Champ de l'API |
|---|---|---|---|
| Groupe | Tous les appels | Tous les appels de la demi-heure, à l'heure d'appel | — |
| En-tête | Appels | Tous les appels de la demi-heure (heure d'appel) | `cells[].{pf}.calls` |
| En-tête | Perdus avant la file | Raccrochés pendant le message d'accueil ou l'attente imposée | `cells[].{pf}.lostForced` |
| Groupe | Mis en file | Passés en file d'attente d'un agent | — |
| En-tête | Appels (mis en file) | Passés en file d'attente d'un agent (distribués aussitôt compris), par demi-heure d'entrée en file ; peut dépasser les appels de la demi-heure[. Vue coupée : un appel arrivé avant la coupure et entré en file après est rangé dans la dernière demi-heure] | `cells[].{pf}.queued` |
| En-tête | Perdus | Perdus en attendant un agent | `cells[].{pf}.lostQueue` |
| En-tête | Attente 9 sur 10 | Attente d'un agent que 9 décrochés sur 10 n'ont pas dépassée, sonnerie comprise | `cells[].{pf}.realWait.p90` |
| Cellule | Attente 9 sur 10 | Sur {n} décrochés · médiane {médiane} · la plus longue {max} | `realWait.n`, `.median`, `.max` |
| Groupe | Client resté en file | Chaque appel mis en file dans sa première cause (Appels mis en file) | — |
| En-tête | Agent libre | Agent libre, client resté en file : agent sonné, pas décroché + agent libre, non distribué (Voxnode : sans les sonneries) | `queueCauses.rang`, `.not_distributed` |
| En-tête | Libres sur l'autre | À au moins une minute de l'attente : manque sur sa plateforme, agents libres sur l'autre | `queueCauses.other_free` |
| En-tête | Pas assez d'agents | À au moins une minute de l'attente : manque sur sa plateforme et aucun agent libre de trop sur l'autre | `queueCauses.short` |
| Groupe | Agents | Selon nos téléphones, minute par minute, sur la plateforme choisie | — |
| En-tête | Agents manquants | Au moins une minute sur dix de la demi-heure, il manquait au moins ce nombre d'agents libres pour les clients en attente | `cells[].live.{pf}.shortHigh.value` |
| Cellule | Agents manquants | Pire moment : {n} clients sans agent libre[ en moyenne sur {d} jours ; record de la période : {max}] · {min} minutes en manque[ par jour][ · Chez Voxnode, ce manque vient en partie de leur file : des clients y restent en attente alors que des agents sont libres] | `live.{pf}.short.maxAvg`, `.maxDays`, `.max`, `.minutes` |
| En-tête | Libres sans client | Neuf minutes sur dix de la demi-heure, au moins ce nombre d'agents était libre sans client en attente | `live.{pf}.surplusLow.value` |
| Groupe | Équipes | Feuille de présence : {toutes les équipes \| nom de l'équipe} | — |
| En-tête | En poste | Agents en poste en moyenne (feuille de présence), pauses et déjeuners exclus | `cells[].agents.present`, `agentsByTeam` |
| En-tête | En pause | Agents en pause en moyenne (feuille de présence) | `agents.pause` |
| En-tête | En déjeuner | Agents en déjeuner en moyenne (feuille de présence) | `agents.lunch` |

## Grille (Semaine : demi-heure par demi-heure ; 4 semaines : semaine type)

| Où | Colonne ou ligne | Texte exact | Champ de l'API |
|---|---|---|---|
| Sous-titre (4 semaines) | — | En moyenne par jour · {n} jours écartés (pertes non mesurées)[ · Tout le centre n'est pas la somme des plateformes : solde des deux, minute par minute] | `rows[].datesLeft` |
| Choix « Tout le centre » | — | Les deux plateformes ensemble, minute par minute : pas la somme de leurs chiffres | `live.both` |
| En-tête d'un jour | Jour | Semaine : la date en toutes lettres ; 4 semaines : les dates moyennées (« 9 nov., 16 nov., 23 nov. ») | `rows[].dates` |
| Case | — | {Jour}, {heure} – {fin} · {mesure} : {valeur}[ · complément de la mesure] | selon la mesure du menu |
| Case, Agents manquants, Voxnode | — | Chez Voxnode, ce manque vient en partie de leur file : des clients y restent en attente alors que des agents sont libres | `live.voxnode.shortHigh` |
| Case, Manque au pire moment | — | Pire moment : … (même texte que la cellule « Agents manquants » du bloc 2) | `live.{pf}.short` |
| Case fermée | — | Hors heures d'ouverture | `cells[].state = closed` |

## Appels mis en file (bloc 3, et dans les fenêtres)

| Où | Colonne ou ligne | Texte exact | Champ de l'API |
|---|---|---|---|
| Groupe | Voxnode | Voxnode à 10 s près | — |
| En-tête | Appels | Appels mis en file dans cette cause | `queueCauses.{cause}.calls` |
| En-tête | Part | Part des mis en file (100 %) | calculée / `queued` |
| En-tête | Perdus | Perdus en attendant un agent | `queueCauses.{cause}.lost` |
| Ligne | Mis en file | Décrochés dont l'attente d'un agent est mesurée + perdus en attendant un agent ; somme des lignes sans le sous-total | `queued`, `lostQueue` |
| Ligne | Distribué aussitôt | Notre serveur : l'attente ne dépasse la sonnerie gagnante que d'1 s au plus. Voxnode : attente de 10 s au plus (un agent qui sonne y est vu sans appel) | `queueCauses.at_once` |
| Ligne | Pas assez d'agents libres | À au moins une minute de l'attente : plus de clients en attente que d'agents libres sur sa plateforme, aucun agent libre de trop sur l'autre. Le relevé de la minute d'arrivée décrit l'état jusqu'à 59 s avant | `queueCauses.short` |
| Cellule | Pas assez d'agents libres (Appels) | {n} en appel · {n} en pause (téléphone) · {n} en déjeuner · {n} injoignables, en moyenne sur ces {m} minutes | `live.{pf}.noFree` (`days[]` ou case) |
| Ligne | Libres seulement sur l'autre plateforme | À au moins une minute de l'attente : manque sur sa plateforme, agents libres de trop sur l'autre | `queueCauses.other_free` |
| Ligne | Agent libre, client resté en file | Sous-total, hors somme : appels qui n'ont jamais manqué d'agents. Chiffre prudent[. Chez Voxnode : agent libre, non distribué seulement (les sonneries n'y sont pas visibles)] | `rang` + `not_distributed` |
| Ligne | agent sonné, pas décroché | Notre serveur : au moins une sonnerie complète ou refusée sans réponse (journal du serveur). Voxnode : non mesuré | `queueCauses.rang` |
| Ligne | agent libre, non distribué | Notre serveur : presque toujours 0, et c'est réel ; pendant une pause automatique d'Asterisk, l'agent n'est presque jamais libre sur sa page. Voxnode : à au moins une lecture, agents libres selon nous et sans appel selon Voxnode plus nombreux que les clients en file | `queueCauses.not_distributed` |
| Cellule | Part, agent libre (non distribué) | {part} sur {n} j : des {listQueued} appels mis en file les jours où la liste de Voxnode est lue | `queueCauses.listQueued`, `.listDays` |
| Ligne | Attente sans cause trouvée | Aucune des causes précédentes, toutes les minutes mesurées : des manques de quelques secondes, plus courts qu'un relevé de minute | `queueCauses.unexplained` |
| Ligne | Agents non mesurés | Minute sans relevé complet des téléphones, ou liste de Voxnode absente (avant le 18/11) ; décrochés sans attente mesurée exclus | `queueCauses.not_measured` |

## Équipes (bloc 4)

| Où | Colonne ou ligne | Texte exact | Champ de l'API |
|---|---|---|---|
| En-tête | Heures d'agents | Temps de travail sur la feuille de présence, pauses et déjeuners exclus, aux heures d'ouverture | `teamSummary[].agentHours` |
| En-tête | Décrochés | Appels décrochés par les agents de l'équipe | `teamSummary[].answered` |
| En-tête | Décrochés par heure d'agent | Décrochés / heures d'agents ; dépend de la plateforme où travaille l'équipe | `answered`, `agentHours` |
| Cellule | Décrochés par heure d'agent | Décrochés : {n} sur notre serveur, {n} chez Voxnode | `answeredServer`, `answeredVoxnode` |
| Groupe | Part du temps pointé | Temps pointé = travail + pauses + déjeuners | `pointedHours` |
| En-tête | En appel | Temps en appel / temps pointé | `talkHours` / `pointedHours` |
| En-tête | En pause | Pauses / temps pointé | `pauseHours` / `pointedHours` |
| En-tête | En déjeuner | Déjeuners / temps pointé | `lunchHours` / `pointedHours` |
| Groupe | Sonneries, notre serveur | Journal de notre serveur (Asterisk), pour 100 décrochés de l'équipe chez nous | — |
| En-tête | Complètes / 100 décr. | Sonneries complètes sans réponse (14 s et plus), pour 100 décrochés de l'équipe sur notre serveur | `ringsComplete`, `answeredServer` |
| En-tête | Refusées / 100 décr. | Le téléphone de l'agent a rejeté l'appel en moins de 14 s (micro refusé par le navigateur, refus de l'agent, poste occupé). L'agent est ensuite retiré de la file jusqu'à sa reprise. Pour 100 décrochés de l'équipe sur notre serveur | `ringsRefused`, `answeredServer` |
| Cellule | Sonneries | {n} complètes, {n} refusées, pour {n} décrochés sur notre serveur | `ringsComplete`, `ringsRefused`, `answeredServer` |
| Cellule, sans écart | Sonneries | Sonneries lues {n} jours contre {m} jours : pas d'écart | `ringsDays` |
| Cellule, sans écart | Décrochés, par heure | Une plateforme n'est pas mesurée sur toute la période comparée : pas d'écart des décrochés (comme au bloc 1) | `coverage` |
| Ligne | Sans équipe | Tout le centre moins les équipes : agents sans équipe reconnue et décrochés sans agent. Sans écart ni rapport | `teamSummary[id=none]` |

## Fenêtres

| Fenêtre | Colonne ou ligne | Texte exact | Champ de l'API |
|---|---|---|---|
| Demi-heure, case | En-tête Total | Somme des deux plateformes | `cells[].all` |
| Demi-heure | Appels (valeur de J-7 dessous) | {Jour J-7}, même demi-heure | J-7 : `rows[0].cells[].{pf}.calls` |
| Demi-heure, case | Perdus, moment inconnu | Chez Voxnode : raccrochés avant d'apparaître chez Voxnode (en général pendant l'accueil) | `lostUnknown` |
| Demi-heure, case | Attente d'un agent, médiane | Décrochés seulement, sonnerie comprise. Chez Voxnode : attente en deux temps : une partie des appels est prise aussitôt, les autres restent 1 à 3 min en file ; la médiane peut valoir 0 s | `realWait.median` |
| Demi-heure, case | Attente d'un agent, 9 sur 10 | Décrochés seulement, sonnerie comprise ; Voxnode à 10 s près | `realWait.p90` |
| Demi-heure, case | Décrochés mesurés | Décrochés dont l'attente d'un agent est mesurée | `realWait.n` |
| Demi-heure, case | En-tête Tout le centre | Les deux plateformes ensemble, minute par minute (minutes où les deux sont relevées complètes) : pas la somme des colonnes | `live.both` |
| Demi-heure, case | Clients à servir | Agents en appel + clients en attente au-delà des agents libres, en moyenne · cellule : 9 minutes sur 10 : {p90} au plus · sur {n} minutes | `live.{pf}.online.avg`, `.p90`, `.minutes` |
| Demi-heure, case | Joignables | Agents libres ou en appel, selon nos téléphones, en moyenne | `live.{pf}.reachable`, `live.reachable` |
| Demi-heure, case | En appel | Agents en appel, selon nos téléphones, en moyenne | `live.{pf}.inCall` |
| Demi-heure, case | Libres | Agents libres selon nos téléphones, en moyenne ; jamais cumulés entre plateformes | `live.{pf}.free` |
| Demi-heure, case | Injoignables | En ligne, téléphone non enregistré, en moyenne · cellule : Téléphone en pause : {n} au plus, 9 min sur 10 | `live.{pf}.unavailable`, `nineOutOfTen.pauseHigh` |
| Demi-heure, case | Agents manquants | Agents manquants (1 min sur 10) : au moins une minute sur dix de la demi-heure, il manquait au moins ce nombre d'agents libres pour les clients en attente. Un agent qui sonne pour un client n'est disponible pour personne d'autre[ · cellule Voxnode : Chez Voxnode, ce manque vient en partie de leur file…] | `live.{pf}.shortHigh` |
| Demi-heure, case | Manque le plus fort | Le plus grand nombre de clients en attente au-delà des agents libres, sur une minute | `live.{pf}.short.max` |
| Demi-heure, case | Minutes en manque | Minutes avec plus de clients en attente que d'agents libres | `live.{pf}.short.minutes` |
| Demi-heure, case | Libres sans client | Agents libres au-delà des clients en attente, au moins 9 minutes sur 10 | `live.{pf}.surplusLow` |
| Demi-heure, case | Durée moyenne en appel | Par décroché, tout le centre | `agents.talkAvgSec` |
| Demi-heure, case | Par équipe, Sonneries complètes | Sonneries sans réponse de 14 s et plus, notre serveur | `ringsByTeam.{équipe}.complete` |
| Demi-heure, case | Par équipe, Sonneries refusées | Le téléphone de l'agent a rejeté l'appel en moins de 14 s (micro refusé par le navigateur, refus de l'agent, poste occupé). L'agent est ensuite retiré de la file jusqu'à sa reprise | `ringsByTeam.{équipe}.refused` |
| Détail des appels | Attente non mesurée | Voxnode : appels non suivis | `answered` − `realWait.n` |
| Détail des appels | Ni décrochés ni perdus | Appels sans durée (refusés avant la sonnerie) ou encore en cours | `other` |
| Détail des appels, temps avant de raccrocher | Avant la file | Accueil et attente imposée | `hangups.{pf}[].forced` |
| Sonneries sans réponse | Complètes | Sonneries sans réponse de 14 s et plus, notre serveur | `ringsByAgent.agents[].complete` |
| Sonneries sans réponse | Refusées | Le téléphone de l'agent a rejeté l'appel en moins de 14 s (micro refusé par le navigateur, refus de l'agent, poste occupé). L'agent est ensuite retiré de la file jusqu'à sa reprise | `ringsByAgent.agents[].refused` |
| Sonneries sans réponse | Ligne d'un agent | nom de l'équipe | `ringsByAgent.agents[].team` |
| Exemples Voxnode | Agents libres et sans appel | Agents libres selon nos téléphones et sans appel selon Voxnode, au relevé de la liste de Voxnode | `examples[].freeAgents` |
| Exemples Voxnode | Clients en file | Clients dans la file de Voxnode, au relevé | `examples[].queued` |
| Exemples Voxnode | Relevé à | Heure du relevé de la liste de Voxnode | `examples[].seenAt` |
| Exemples Voxnode | Copier tout / Copier | Copie tous les identifiants, un par ligne / Copie les identifiants de la demi-heure, un par ligne | `examples[].voxnodeId` |
