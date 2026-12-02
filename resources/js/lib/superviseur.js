/**
 * Superviseur (réglages) : règles partagées par la page et ses fenêtres. Plan : docs/refonte/superviseur/plan.md § 5.
 * definedFunctions : même règle que SuperviseurController::definedFunctions() (une définition, pas un simple appel).
 */

// Fonctions du contrat (guide des données § 1.2, 1.3, 1.3 bis) et ce qu'elles font afficher à la supervision
export const FUNCTIONS = [
    { k: 'live', name: 'updateDashboard', what: 'le direct' },
    { k: 'history', name: 'updateDashboardHistory', what: 'les journées passées' },
    { k: 'agentCalls', name: 'updateDashboardAgentCalls', what: "les appels d'un agent" },
]

/** { live, history, agentCalls } : le HTML définit-il chaque fonction (`N =`, `N:`, `function N(`) ? */
export function definedFunctions(html) {
    return Object.fromEntries(FUNCTIONS.map(({ k, name }) => [k, new RegExp(`\\b${name}\\s*(?:=(?![=>])|:)|\\bfunction\\s+${name}\\s*\\(`).test(html)]))
}

const list = (items, last = 'et') => (items.length < 2 ? items.join('') : `${items.slice(0, -1).join(', ')} ${last} ${items[items.length - 1]}`)

/**
 * Ce que la supervision affichera avec ces fonctions : { text, code, sub, tip, bad }. bad : elle n'affichera rien (rouge).
 * Une fonction facultative absente n'est pas une erreur : elle est seulement nommée en dessous.
 */
export function shows(fns) {
    if (!fns?.live) return { text: 'aucune donnée', code: 'updateDashboard', sub: 'absente du fichier', tip: '', bad: true }
    const on = FUNCTIONS.filter((f) => fns[f.k])
    const off = FUNCTIONS.filter((f) => !fns[f.k])
    // Ce qui manque, en mots du métier sous la valeur ; les noms des fonctions absentes dans l'infobulle
    return {
        text: list(on.map((f) => f.what)),
        code: '',
        sub: off.length ? `sans ${list(off.map((f) => f.what), 'ni')}` : '',
        tip: off.length ? `${list(off.map((f) => f.name))} ${off.length > 1 ? 'absentes' : 'absente'} du fichier` : '',
        bad: false,
    }
}

/**
 * Comparaison d'un fichier à celui qu'il remplace : « comme le fichier en ligne », ce qui se perd, ce qui s'ajoute. Morceaux
 * [{ t, bad }] : ce que les écrans perdront est une dégradation, affichée en rouge comme « n'affiche aucune donnée ».
 */
export function compareViews(online, next, onlineName = 'le fichier en ligne') {
    const lost = lostViews(online, next)
    const gained = lostViews(next, online)
    if (!lost && !gained) return [{ t: `comme ${onlineName}`, bad: false }]
    return [lost && { t: `les écrans perdront ${lost}`, bad: true }, gained && { t: `en plus : ${gained}`, bad: false }].filter(Boolean)
}

/** Vues qu'affiche le fichier `from` et que `to` n'affichera plus (« les journées passées et les appels d'un agent »), ou ''. */
export function lostViews(from, to) {
    return list(FUNCTIONS.filter((f) => from?.[f.k] && !to?.[f.k]).map((f) => f.what))
}

// Ko arrondi au supérieur : un fichier affiché « 950 Ko » est accepté, un fichier refusé s'affiche « 951 Ko » ou plus
export const kb = (bytes) => `${Math.ceil(bytes / 1024).toLocaleString('fr-FR')}\u00a0Ko`

const TZ = 'Europe/Paris'
// « 30 nov. 2026 17:45 » : le format de date de la Liste noire ; le premier du mois s'écrit « 1er déc. ». Espaces
// insécables partout : une date ne se coupe jamais entre le jour, le mois, l'année et l'heure (une seule règle)
export const dateTimeFr = (iso) =>
    iso
        ? `${new Date(iso).toLocaleDateString('fr-FR', { timeZone: TZ, day: 'numeric', month: 'short', year: 'numeric' }).replace(/^1 /, '1er ')} ${new Date(iso).toLocaleTimeString('fr-FR', { timeZone: TZ, hour: '2-digit', minute: '2-digit' })}`.replace(/ /g, '\u00a0')
        : '—'

/** Titre d'un fichier HTML (balise <title>, qui porte en général sa version), ou null : même règle que SuperviseurController::htmlTitle(). */
export function htmlTitle(html) {
    const m = /<title\b[^>]*>([\s\S]*?)<\/title>/i.exec(html ?? '')
    if (!m) return null
    const t = new DOMParser().parseFromString(m[1], 'text/html').documentElement.textContent.replace(/\s+/g, ' ').trim()
    return t ? t.slice(0, 160) : null
}

// Clé masquée à l'écran (le lien complet reste dans la copie et l'infobulle) : 7f3c…a6c3
export const maskKey = (k) => (k && k.length > 10 ? `${k.slice(0, 4)}…${k.slice(-4)}` : k)

export const KEY_RULE = /^[A-Za-z0-9_-]+$/

/** Message d'erreur d'une clé saisie, ou '' (mêmes messages que le serveur). */
export function keyError(key, current, delivered) {
    if (!key) return 'Saisissez une clé.'
    if (!KEY_RULE.test(key)) return 'Lettres, chiffres, - et _ seulement.'
    if (key.length < 16) return 'La clé doit faire au moins 16 caractères.'
    if (key.length > 128) return 'La clé doit faire au plus 128 caractères.'
    if (key === delivered) return 'Cette clé est celle livrée avec le panel.'
    if (key === current) return "C'est déjà la clé en cours."
    return ''
}

/** Clé de 32 caractères hexadécimaux (16 octets aléatoires). */
export function newKey() {
    const b = new Uint8Array(16)
    crypto.getRandomValues(b)
    return [...b].map((x) => x.toString(16).padStart(2, '0')).join('')
}

/** SHA-256 en hexadécimal d'un texte (UTF-8) ou d'octets (ArrayBuffer), ou null si le navigateur ne le permet pas (page hors https). */
export async function sha256(data) {
    if (!globalThis.crypto?.subtle) return null
    const d = await crypto.subtle.digest('SHA-256', typeof data === 'string' ? new TextEncoder().encode(data) : data)
    return [...new Uint8Array(d)].map((x) => x.toString(16).padStart(2, '0')).join('')
}
