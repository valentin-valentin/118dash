import DOMPurify from 'dompurify'
import { marked } from 'marked'
import { nf, TZ } from '@/lib/marques'

// Assistant : formats et rendu des réponses (plan docs/refonte/assistant/plan.md, § 8 et § 9).

const dayKey = (d) => d.toLocaleDateString('fr-CA', { timeZone: TZ })
const hm = (d) => d.toLocaleTimeString('fr-FR', { timeZone: TZ, hour: '2-digit', minute: '2-digit' })
const dm = (d, year = false) => d.toLocaleDateString('fr-FR', { timeZone: TZ, day: 'numeric', month: 'short', ...(year ? { year: 'numeric' } : {}) }).replace(/ /g, ' ')

/** Date d'une rangée de la liste (dernière activité) : « 14:05 », « hier », « 12 nov. », « 12 nov. 2025 ». */
export function rowDate(iso, now = new Date()) {
    if (!iso) return '—'
    const d = new Date(iso)
    if (dayKey(d) === dayKey(now)) return hm(d)
    if (dayKey(d) === dayKey(new Date(now.getTime() - 864e5))) return 'hier'
    return dm(d, d.getFullYear() !== now.getFullYear())
}

/** « 12 nov. 2026 à 14:05 » (infobulles). */
export const fullDate = (iso) => (iso ? `${dm(new Date(iso), true)} à ${hm(new Date(iso))}` : '—')

/** Heure d'une question : « 14:05 » aujourd'hui, « 12 nov. 14:05 » un autre jour. */
export function askTime(iso, now = new Date()) {
    if (!iso) return ''
    const d = new Date(iso)
    return dayKey(d) === dayKey(now) ? hm(d) : `${dm(d, d.getFullYear() !== now.getFullYear())} ${hm(d)}`
}

/** Durée écoulée, format de Live : « 0:47 », « 1:52 », « 1:02:03 ». */
export function clock(sec) {
    if (sec == null) return '—'
    const s = Math.max(0, Math.round(sec))
    const h = Math.floor(s / 3600)
    const m = Math.floor((s % 3600) / 60)
    return h ? `${h}:${String(m).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}` : `${m}:${String(s % 60).padStart(2, '0')}`
}

/** Durée d'une requête : « 850 ms », « 1,2 s ». */
export const dur = (ms) => (ms == null ? '' : ms < 1000 ? `${nf(ms)} ms` : `${(ms / 1000).toLocaleString('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} s`)

/** Coût en dollars : « 0,42 $ », « < 0,01 $ », « 0,00 $ ». */
export function usd(v) {
    const n = Number(v) || 0
    if (n > 0 && n < 0.005) return '< 0,01 $'
    return `${n.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} $`
}

/** Colonnes numériques d'un résultat : toutes les valeurs non nulles sont des nombres (PDO renvoie les DECIMAL en chaînes). */
export function numericCols(columns, rows) {
    return columns.map((_, i) => {
        let seen = false
        for (const r of rows) {
            const v = r[i]
            if (v == null || v === '') continue
            if (typeof v === 'number' || /^-?\d+(\.\d+)?$/.test(String(v))) seen = true
            else return false
        }
        return seen
    })
}

/**
 * Erreur d'une requête, dite en clair : sans le préfixe « SQLSTATE[…] » ni le SQL que Laravel ajoute ; cas courants traduits.
 * Le texte brut reste en infobulle (la page le met en title).
 */
export function sqlError(raw) {
    const m = String(raw ?? '').replace(/\s*\(Connection: .*$/s, '').replace(/^SQLSTATE\[\w+\]:\s*/, '')
    const name = (re) => (m.match(re)?.[1] ?? '').replace(/^[^.]+\./, '')
    if (/\b1146\b|doesn't exist/.test(m) && /Table/.test(m)) return `Table inexistante : ${name(/Table '([^']+)'/)}.`
    if (/\b1054\b|Unknown column/.test(m)) return `Colonne inconnue : ${name(/column '([^']+)'/)}.`
    if (/\b3024\b|maximum statement execution time|interrupted/i.test(m)) return 'Délai dépassé : la requête a été arrêtée.'
    if (/\b(1142|1044|1045)\b|denied|read.only/i.test(m)) return 'Requête refusée : accès en lecture seule.'
    if (/\b1064\b|syntax/i.test(m)) return 'Erreur de syntaxe dans la requête.'
    return m.replace(/^[\w ]+:\s*\d{4}\s+/, '')
}

/** Tableau copié pour un tableur : colonnes séparées par des tabulations. */
export const tsv = (columns, rows) => [columns, ...rows].map((r) => r.map((v) => (v == null ? '' : String(v).replace(/[\t\n]/g, ' '))).join('\t')).join('\n')

// Nombre au format français dans un tableau Markdown de Claude : « 1 234 », « 12,5 % », « 0,42 € », « −3 », « 1:52 »
const FR_NUM = /^[−+-]?\d{1,3}([\s  ]?\d{3})*(,\d+)?\s?(%|€|\$|pt|s|min|h)?$|^\d+:\d{2}(:\d{2})?$/

/**
 * Markdown de Claude → morceaux de HTML assaini ({ html } ou { table }), aux classes du kit : tableaux en .ui-table dans un cadre qui défile en largeur, colonnes
 * de nombres à droite et les autres à gauche ; liens : relatifs vers une page du panel (même onglet), absolus (nouvel onglet),
 * le reste en texte simple.
 */
export function renderMarkdown(md, pages = []) {
    const html = DOMPurify.sanitize(marked.parse(md ?? '', { gfm: true, breaks: false }))
    const doc = new DOMParser().parseFromString(`<div>${html}</div>`, 'text/html')
    const root = doc.body.firstChild
    for (const t of root.querySelectorAll('table')) {
        t.className = 'ui-table dense'
        const rows = [...t.rows]
        const width = Math.max(0, ...rows.map((r) => r.cells.length))
        for (let i = 0; i < width; i++) {
            const cells = rows.slice(1).map((r) => r.cells[i]).filter(Boolean)
            const num = cells.length > 0 && cells.every((c) => !c.textContent.trim() || c.textContent.trim() === '—' || FR_NUM.test(c.textContent.trim()))
            // Colonne de parts (en-tête « Part… ») : rendu des parts du Dashboard (.ui-table td.part, --tx-3). Pas toute colonne en % :
            // un taux (« Taux de perte ») est le chiffre lui-même, pas une part d'un total, et reste en --tx
            const head = rows[0]?.cells[i]?.textContent.trim() ?? ''
            const part = num && /^part\b/i.test(head)
            for (const r of rows) {
                const c = r.cells[i]
                if (!c) continue
                c.removeAttribute('align')
                if (!num) c.classList.add('l')
                else if (c.tagName === 'TD' && /^(—|0([,.]0+)?\s?(%|€|\$)?)$/.test(c.textContent.trim())) c.classList.add('zero')
                // Part non nulle : --tx-3 ; une part absente ou nulle reste grise (--tx-4), comme partout
                else if (part && c.tagName === 'TD') c.classList.add('part')
            }
        }
    }
    // Rangée Total (première cellule « Total ») : rendu de la ligne Total du Dashboard (fond, gras)
    for (const r of root.querySelectorAll('tbody tr')) {
        if (/^total$/i.test(r.cells[0]?.textContent.trim() ?? '')) r.classList.add('r-total')
    }
    for (const a of root.querySelectorAll('a')) {
        const href = a.getAttribute('href') ?? ''
        const path = href.split(/[?#]/)[0]
        if (href.startsWith('/') && !href.startsWith('//') && pages.some((p) => path === p || path.startsWith(`${p}/`))) {
            a.setAttribute('data-page', '')
        } else if (/^https?:\/\//i.test(href)) {
            a.setAttribute('target', '_blank')
            a.setAttribute('rel', 'noopener noreferrer')
        } else {
            a.replaceWith(doc.createTextNode(a.textContent))
        }
    }
    // Morceaux : le texte d'un seul tenant, et chaque tableau à part (la page le met dans un cadre qui défile, ScrollBox)
    const parts = []
    for (const n of [...root.childNodes]) {
        if (n.nodeName === 'TABLE') parts.push({ table: n.innerHTML })
        else if (parts.length && parts.at(-1).html != null) parts.at(-1).html += n.outerHTML ?? n.textContent
        else parts.push({ html: n.outerHTML ?? n.textContent })
    }
    return parts
}

// Titre affiché (liste, barre) : un nombre ne se sépare pas de son unité ni de son groupe de chiffres suivant
// (« 8 h », « 10 s », « 2 min », « 118 218 », « 12 % ») ; les données ne changent pas
export const keepTogether = (t) => (t ?? '').replace(/(\d) (?=(?:h|s|min|ms|%|€|\d{3})(?![\p{L}\d]))/gu, '$1 ')

// Tableau (réponse ou résultat) : colonnes de chiffres de même largeur, la plus large donnant la mesure, comme les
// colonnes de chiffres du Dashboard et de ModelTable. Les cellules de texte (classe l) gardent leur largeur.
export function evenCols(table) {
    const head = table?.tHead?.rows[0] ?? table?.rows[0]
    const ths = head ? [...head.cells].filter((c) => !c.classList.contains('l')) : []
    if (ths.length < 2) return
    for (const c of ths) c.style.width = ''
    const w = Math.max(...ths.map((c) => c.getBoundingClientRect().width))
    if (!w) return
    for (const c of ths) {
        c.style.boxSizing = 'border-box'
        c.style.width = `${Math.ceil(w)}px`
    }
}
