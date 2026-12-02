import { router } from '@inertiajs/vue3'
import { getCurrentInstance, onBeforeUnmount, watch } from 'vue'

/**
 * Fenêtre ouverte dans l'adresse : l'objet montré par une fenêtre (appel, numéro, agent…) prend un paramètre (?appel=123),
 * pour partager ou recharger la page sur la même fenêtre. Même nom partout pour un même objet :
 *   appel (id d'appel) · numero (parc : id ; liste noire : numéro) · routage · agent · source · marque · demande · jour · provider, company
 *   · repartition (id de la source : éditeur de répartition) · verifier (vérification du solde, fiche d'une source).
 *
 * - À l'ouverture le paramètre est posé, à la fermeture il disparaît ; l'entrée d'historique est remplacée (replaceState),
 *   jamais empilée : Retour quitte la page, pas la fenêtre. L'état d'Inertia (history.state) est gardé.
 * - Les filtres de la page (useFilters) réécrivent l'adresse sans effacer ces paramètres (heldParams).
 * - aliases : anciens noms encore lus (favoris, liens d'autres pages), réécrits sous le nouveau nom à l'arrivée.
 *
 *   const initial = useUrlParam('appel', () => (sheet.open ? sheet.id : null), { aliases: ['call_id'] })
 *   onMounted(() => initial && openCall(Number(initial)))
 */

/** Paramètres tenus par une fenêtre de la page : useFilters les recopie quand il réécrit l'adresse. */
export const heldParams = new Set()

/** Valeur d'un paramètre de l'adresse (le premier nom présent : name, puis les alias), ou null. */
export function readParam(name, aliases = []) {
    const p = new URLSearchParams(window.location.search)
    for (const k of [name, ...aliases]) {
        const v = p.get(k)
        if (v != null && v.trim() !== '') return v.trim()
    }
    return null
}

// Premier chargement d'une page : Inertia réécrit l'adresse avec la sienne après le montage (et empile une entrée si elle a
// changé entre-temps). Les écritures d'avant son premier « navigate » attendent cet événement (la dernière par paramètre).
let settled = false
const later = new Map()
router.on('navigate', () => {
    settled = true
    const jobs = [...later]
    later.clear()
    jobs.forEach(([name, j]) => apply(name, j.value, [...j.remove]))
})

/** Pose (ou retire, valeur vide) un paramètre sans recharger ni empiler d'entrée d'historique. */
export function writeParam(name, value, remove = []) {
    if (settled) return apply(name, value, remove)
    const j = later.get(name) ?? { value, remove: new Set() }
    j.value = value
    remove.forEach((k) => j.remove.add(k))
    later.set(name, j)
}
function apply(name, value, remove) {
    const u = new URL(window.location.href)
    remove.forEach((k) => u.searchParams.delete(k))
    if (value == null || value === '' || value === false) u.searchParams.delete(name)
    else u.searchParams.set(name, String(value))
    // Ordre alphabétique, celui de l'adresse que le serveur renvoie à Inertia (Laravel trie la requête) : un lien copié ouvert
    // ailleurs ne crée pas une entrée d'historique de plus au chargement (Retour resterait sur la même page)
    u.searchParams.sort()
    if (u.href !== window.location.href) window.history.replaceState(window.history.state, '', u)
}

/**
 * value : fonction (ou ref) qui donne l'identifiant de l'objet montré, null quand la fenêtre est fermée.
 * Renvoie la valeur lue à l'arrivée (alias compris), ou null : à la page de rouvrir la fenêtre avec.
 */
export function useUrlParam(name, value, { aliases = [] } = {}) {
    const initial = readParam(name, aliases)
    // Ancien nom dans l'adresse : réécrit sous le nouveau
    const p = new URLSearchParams(window.location.search)
    if (aliases.some((a) => p.has(a))) writeParam(name, initial, aliases)
    heldParams.add(name)
    watch(value, (v) => writeParam(name, v))
    if (getCurrentInstance()) onBeforeUnmount(() => heldParams.delete(name))
    return initial
}
