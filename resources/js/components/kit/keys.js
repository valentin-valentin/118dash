/**
 * Clavier : une seule écoute pour les fenêtres du kit et les pages qui ont des raccourcis, avec une pile de priorité.
 * La dernière entrée posée reçoit la touche en premier ; si elle renvoie true, la touche est prise (preventDefault et
 * arrêt de la propagation). Une entrée « modal » (fenêtre ouverte) arrête la descente : les entrées en dessous (la page)
 * ne reçoivent rien tant qu'elle est ouverte.
 *   const off = pushKeys((e) => …, { modal: true }) ; off() pour la retirer.
 * Écoute sur document, en phase de bouillonnement (comme l'ancienne écoute de DetailDialog) : une page qui intercepte une
 * touche avant (window, phase de capture) garde la priorité.
 */
const stack = []
let installed = false

function onKey(e) {
    for (let i = stack.length - 1; i >= 0; i--) {
        const h = stack[i]
        if (h.fn(e) === true) {
            e.preventDefault()
            e.stopPropagation()
            return
        }
        if (h.modal) return
    }
}

export function pushKeys(fn, { modal = false } = {}) {
    if (!installed && typeof document !== 'undefined') {
        document.addEventListener('keydown', onKey)
        installed = true
    }
    const h = { fn, modal }
    stack.push(h)
    return () => {
        const i = stack.indexOf(h)
        if (i >= 0) stack.splice(i, 1)
    }
}

/** Une fenêtre modale est-elle ouverte (au-dessus de la page) ? */
export const modalOpen = () => stack.some((h) => h.modal)
