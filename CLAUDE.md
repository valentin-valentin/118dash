# 118dash : règles pour Claude

## Façon de travailler
- La solution la plus simple d'abord : pas de file d'attente, de cache long, de colonne ni de règle en plus pour un cas rare.
- Ne pas commiter ni pousser : le propriétaire le fait.
- Tester le softphone avec le 0891244993, jamais le 0891242331.

## Refonte d'une page : méthode OBLIGATOIRE

Chaque page refaite suit ces étapes, dans l'ordre, sans en sauter une. Une étape non faite = page non terminée.
Le critère global, à chaque étape : **cette page est-elle digne d'une application professionnelle, utilisée des heures chaque jour par plusieurs personnes ?** Si la réponse n'est pas un oui franc, on continue.

### Interdits
- Reprendre de l'ancienne page un bloc, un tableau, un seuil, un calcul, un libellé ou une mise en page. L'ancienne page sert **uniquement** d'inventaire : quelles données existent, qui s'en sert.
- Laisser les données existantes décider de la page. On décide d'abord ce qu'il faut montrer, ensuite on calcule ou on fait produire les données (dans 118dash ou voxnode118).
- Inventer un objectif, un seuil, un statut ou un terme. Chiffres bruts et comparaisons (J-7, S-1, mois précédent), comme le Dashboard.
- Présenter une page dont la dernière revue n'est pas vide, ou dire qu'une vérification a été faite alors qu'elle ne l'a pas été.

### Les étapes

Tout se trace dans `docs/refonte/<page>/` : `plan.md` (étapes 1 et 2) et `revues.md` (chaque tour de revue : qui, remarques, décision).

0. **Table rase.** Supprimer la page de la refonte (fichier Vue, blocs, styles propres). Ne pas relire son template.
1. **Comprendre, avec voxnode118.** Écrire dans `plan.md` :
   - qui utilise la page, quand, pour prendre quelle décision ; les questions auxquelles elle répond, dans l'ordre ;
   - l'inventaire de **toutes** les données de l'ancienne page et de ce qui manque pour répondre aux questions ;
   - pour chaque donnée : définition exacte, source, calcul (lu dans le code), et plausibilité vérifiée sur des données réelles (requêtes). Un chiffre suspect est expliqué avant d'être affiché.
   Poser les questions de définition, de fiabilité et de calcul à la session voxnode118 (`ListAgents`, `SendMessage`). Ce qui manque est ajouté, dans 118dash ou par voxnode118.
2. **Plan de la page.** Pour chaque bloc : la question à laquelle il répond, les données, la forme (tableau, visuel utile), la comparaison, et les conventions reprises des pages acceptées (Dashboard d'abord : parts, écarts, totaux, textes), citées précisément.
   **Revue du plan** : voxnode118 + au moins deux agents neufs (voir « Revues »). Chaque remarque est acceptée ou rejetée avec sa raison dans `plan.md`. On recommence jusqu'à une revue sans remarque bloquante ni importante.
3. **Prototype, directement dans l'application.** La page neuve, construite avec le kit (`resources/css/theme.css`, classes `ui-*`, `components/kit`) et des données réelles, sur sa route et dans `config/ui.php` (pour le thème sombre), mais pas encore dans le menu. Elle doit couvrir le pire cas (jour chargé, noms longs) et le cas vide. Pas de maquette HTML à part : le kit est en place, et une maquette refaite ensuite dans l'application double le travail et crée des écarts. **Revue** par voxnode118 et des agents neufs sur les captures. Corriger, refaire un tour, jusqu'à une revue vide.
4. **Mise en service** : ajout au menu, retrait de l'ancienne page et de ses routes, redirections des anciennes adresses.
5. **Revue de la page réelle**, en boucle jusqu'à une revue vide :
   - captures avec `npm run ui:shots -- --out <dossier> --dialogs <chemins…>` (jamais un script de capture refait à la main ; `--only` pour ne refaire que les vues touchées), de **tous** les états : aujourd'hui en cours, jour passé, jour vide ou fermé, chaque période, chaque filtre, chaque mode, chaque fenêtre ouverte, chargement, erreur ; en clair et en sombre ; 1440, 1280, téléphone ;
   - voxnode118 recoupe les chiffres affichés avec la source (au moins un total par bloc) ;
   - agents neufs sur les captures, avec la grille ;
   - moi-même, bloc par bloc, colonne par colonne, avec la grille ;
   - `npm run ui:check -- <pages>` sans aucun « ✗ » (tableaux contrôlés au pixel près, en clair et en sombre) ;
   - chaque règle de `docs/refonte/regles-pixel.md` cochée avec sa mesure, sur des découpes en **pleine résolution** (jamais une capture réduite). Toute nouvelle remarque du propriétaire y devient une règle générale, automatisée si elle est mesurable, appliquée à toutes les pages refaites.
6. **Présentation** au propriétaire : la page, `revues.md` (nombre de tours, ce que chaque tour a trouvé et corrigé), les décisions, les points ouverts.

### Données
- 118dash lit directement la base commune de prod : tout ce qui y est se calcule dans 118dash. On ne demande une route d'API à voxnode118 que pour ce qui n'existe pas en base (journaux d'Asterisk et du régulateur, état en direct, calculs de téléphonie). voxnode118 sert pour les définitions et les vérifications.
- **voxnode118 explique le fonctionnement du cœur** (sens d'un champ, qui l'écrit et quand, règles, ce qu'une donnée prouve). Il n'est pas une API pour lire ce qui est en base. **Seul le coordinateur lui écrit**, avec des questions de fonctionnement regroupées et ce qu'on a déjà lu dans le code. Les agents de page écrivent leurs questions dans plan.md (« Questions de fonctionnement pour voxnode118 ») et ne le contactent jamais. Volumes et plausibilité : on les lit nous-mêmes (base de dev, ou p118 en lecture seule).

### Commandes
- **Jamais `cd`**, même vers le dossier du projet : une commande qui contient `cd` demande une autorisation et bloque le travail autonome. Le terminal est déjà dans le projet ; chemins absolus pour le reste.
- Routes Wayfinder : `php artisan wayfinder:generate --with-form`, **toujours avec `--with-form`** (sans l'option, les formulaires de connexion cassent).

### Outils (ne jamais les recoder)
- `npm run ui:check -- <chemins>` : contrôles automatiques (tableaux, styles, hauteurs des contrôles, débordements), en clair et en sombre. À lancer après **chaque** série de modifications (quelques secondes par page), pas seulement à la fin.
- `npm run ui:shots -- --out <dossier> --dialogs <chemins>` : captures x2 de toutes les vues et fenêtres (éléments `data-shot`), en environ 15 s.
- **États** : chaque page déclare ses états (formulaire ouvert, sélection, bandeau d'annulation, vide, chargement, erreur, téléphone…) avec `window.__uiStates = [noms]` et `window.__uiSetState(nom)` (promesse). ui:check les contrôle et ui:shots les capture un à un. Un état non déclaré n'est pas relu.
- `npm run ui:tiles -- <dossier>` : découpe les captures en tuiles ≤ 1 400 px, pour les lire en pleine résolution.
- API de test de voxnode118 (127.0.0.1:8099, adossée à p118) : **seulement pour Service**, en exportant `TELEPHONY_API_URL` et `TELEPHONY_API_TOKEN` (jamais dans `.env`). Elle ne sert que ses deux routes : pour toute autre page, garder l'API de prod du `.env`.
- Consignes de revue réutilisables, avec un format de réponse commun : `docs/refonte/revues-briefs.md`.
- Un agent de développement **neuf par page** : il reçoit cette méthode, le registre, le plan de la page et les outils, jamais l'historique d'une autre page.

### Coût des captures (mesuré la nuit du 1er/12 : 40 % du temps des agents à capturer, 0,5 % à regarder)
- Une capture complète (`ui:shots` de toutes les vues) **par tour de revue**, pour les relecteurs. Pendant les corrections, ne recapturer que la vue modifiée (`--only <motif>`).
- `ui:check` sur l'adresse touchée après une correction ; sur toutes les adresses seulement en fin de tour.
- Vues par défaut : 1440 clair, 390 clair, 1440 sombre (`--widths 1440,390`) ; 1280 seulement pour les grands tableaux.
- Au plus trois agents qui capturent en même temps.
- **Ménage** : une tâche finie supprime ses dossiers de captures (scratchpad et `storage/ui-check`). Le 02/12, 368 000 images (54 Go) traînaient et le Mac les indexait depuis des heures.

### Revues
- **Regard externe** : à chaque tour, des agents **neufs** (sans mon raisonnement ni mes justifications). Ils reçoivent les questions de la page, `plan.md` ou les captures, la grille, et la consigne d'être durs et impartiaux. Au moins trois angles : un **utilisateur** qui pilote le centre d'appels toute la journée, un **designer produit** de niveau Stripe, un **analyste** qui vérifie la justesse et la cohérence des chiffres.
- Chaque remarque est classée **bloquante / importante / mineure**, puis corrigée ou rejetée avec sa raison dans `revues.md`. Une revue est « vide » quand il ne reste ni bloquante ni importante.
- À chaque tour, **tout** se remet en question, y compris ce qui a été validé au tour précédent.

### Grille (pour chaque bloc, chaque colonne, chaque texte)
- **Global** : digne d'une app pro utilisée des heures par jour ? Lisible d'un coup d'œil ? Cohérente avec les pages déjà refaites ?
- **Question** : quelle question ce bloc règle-t-il ? La réponse se voit-elle sans chercher ? Que perd-on sans lui ?
- **Chiffres** : compris sans explication ? Avec ce qu'il faut pour le juger (part, comparaison) ? Montré de la même façon que le même chiffre ailleurs ? Plausible ? Juste (recoupé) ?
- **Mots** : ceux du métier, que tout le monde comprend ; pas de jargon, pas de terme inventé ; pas de texte qui explique une évidence.
- **Forme** : conventions du Dashboard ; une rangée tient sur une ligne ; une couleur a un seul sens (rouge = dégradation) ; pas de cartes à gros chiffres, de graphique décoratif ni de barres à la place des chiffres ; un visuel seulement s'il répond mieux qu'un tableau (comme la mosaïque des marques).
- **Données** : aucune donnée de l'inventaire perdue ; aucun chiffre répété d'un bloc à l'autre.
- **États et finition** : tous les états de l'étape 5 ; aucun débordement ni texte coupé.
