import { usePage } from '@inertiajs/vue3'

// Couleur enregistrée d'une source, d'un provider ou d'une company (kind : 'source' | 'provider' | 'company'), retrouvée
// par son nom dans les couleurs partagées par HandleInertiaRequests (les noms sont uniques dans chaque table) ; null si
// le nom est inconnu (objet supprimé) : la marque prend alors le gris par défaut du thème
const page = usePage()
export const colorOf = (kind, name) => (name == null ? null : page.props.colors?.[kind]?.[name] ?? null)
// { name, color } pour PcTags, depuis un nom
export const ent = (kind, name, color) => ({ name: name ?? '—', color: color ?? colorOf(kind, name) })
