# Architecture globale du panel (décisions de la nuit du 1er au 2/12)

Point de départ : docs/refonte/inventaire-global.md. Objectif du propriétaire : un panel pensé comme un tout, pas une suite de pages retouchées.

## Constats
- **La page centrale n'est pas au menu.** `/calls` (liste et fiche des appels) est la destination de 6 pages et de la recherche, mais elle n'apparaît pas dans le menu.
- **Des pages se recouvrent.**
  - Marques demandées en 3 pages (liste, une demande, tri), avec le même code copié de l'une à l'autre.
  - Routage et Assignations sont deux journaux du même objet : un numéro.
  - Soldes ne parle que des sources.
  - Companies et Providers sont deux petites listes liées par `providers_companies`.
- **Des pages orphelines :**
  - `/wait-loss` : remplacée par Service ;
  - `/callcenter-performance` et `/report` : 2 200 lignes, sans aucun lien entrant ;
  - `Welcome.vue` : morte.
- **Rejetés** (appels sur des numéros inactifs) concerne le service rendu aux appelants. Demande du propriétaire : rejoindre Service.

## Menu cible
| Groupe | Entrées | Changement |
|---|---|---|
| (haut) | Dashboard, Live, Assistant | Assistant revient |
| Statistiques | Service, Qualité, Centres | Rejetés devient un bloc de Service ; « Centres » = performance des centres (page existante, orpheline, refaite) |
| Appels | Appels, À vérifier, Alertes agents, Blacklist | « Appels » (/calls) entre au menu ; Rejetés en sort |
| Catalogue | Marques, Numéros, Sources, Fournisseurs | Marques : liste et demandes réunies (une seule page de demandes) ; Numéros : Routage, Assignations et Audit RSVA y deviennent des vues ; Sources : Soldes y entre ; Fournisseurs : Companies et Providers réunis |
| Téléphonie | Superviseur, Serveur SIP, Testeurs | Serveur SIP (réglages, aujourd'hui accessibles seulement depuis Live) au menu ; Testeur softphone et Testeur API réunis sous « Testeurs » |

**Principe.** Une entrée de menu = une question de travail. Les journaux et les outils d'un objet vivent avec cet objet, pas dans une entrée à part. Chaque ancienne adresse redirige vers la nouvelle, pour que les favoris et les liens restent valides.

**Suppressions** (aucune donnée perdue) : `/wait-loss` redirige vers Service. `Welcome.vue` est supprimée.

## Règles communes à toutes les pages refaites
- **Données : 118dash lit directement la base commune de prod.** On ne demande pas d'API à voxnode118 pour une donnée qui est en base. Les calculs se font dans 118dash. L'API de voxnode118 ne sert que pour ce qui n'existe pas en base : journaux d'Asterisk et du régulateur, état en direct, calculs de téléphonie (Service, Live, Superviseur, testeur). voxnode118 est consulté pour les définitions et les vérifications.
- Kit : theme.css, `ui-*`, `components/kit` (ModelTable, DetailDialog, FilterPills, steppers). Pas de shadcn ancien style (PageHeader, StatCard, DataTable…) dans une page refaite.
- Pas de cartes à gros chiffres (StatCards) : les totaux vont dans la ligne Total du tableau, ou dans le sous-titre du bloc.
- Filtres : FilterPills, comme le Dashboard. Recherche en tête quand la page est une liste.
- Actions d'édition : directement dans le tableau quand c'est un réglage simple (bascule) ; fiche dans un panneau ou une fenêtre pour le reste ; confirmation pour tout ce qui est irréversible.
- Listes longues : pagination côté serveur gardée, avec un total visible.
- Contrôles : ui:check sans ✗, ui:shots, ui:tiles, revues (revues-briefs.md).

## Ordre d'exécution
1. Service (tour 4, Rejetés) et Marques (plan des demandes) : en cours.
2. En parallèle, une page par agent : Appels (/calls), Numéros (avec Routage, Assignations, RSVA), Sources (avec Soldes), Fournisseurs (Companies et Providers), À vérifier, Alertes agents, Blacklist.
3. Puis : Superviseur, Serveur SIP (réglages), Testeurs, Assistant (habillage), Centres.
4. Puis : harmonisation (Dashboard, Live, Qualité), nouveau menu et redirections, passe globale.

## Hors refonte
Les pages externes, publiques et sans compte (`/partners/{sources}/{hash}`, `/api-documentation/{apiKey}`, la page HTML publique du Superviseur) ne font pas partie de la refonte : on refait seulement le dashboard interne (décision du propriétaire).
