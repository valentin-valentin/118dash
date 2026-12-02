// Recherche globale (palette ⌘K de la barre du haut) : état partagé, pages et vues, recherches récentes, lignes de résultats.
// Serveur : SearchController (GET /data/search?q=). Plan : docs/refonte/recherche/plan.md.
import { reactive } from 'vue'
import { History } from 'lucide-vue-next'
import { brandKey } from '@/lib/brandName'
import { formatPhone } from '@/lib/calls'
import { dayTime, otherName, plural } from '@/lib/format'

/** État partagé : la palette (AppLayout) et les états de contrôle du Dashboard (ui:check, ui:shots) le lisent et l'écrivent. */
export const palette = reactive({ open: false, q: '', busy: false, fail: false, hold: false })

const MAX = 5

// ─── Pages et vues (hors menu) : d'après les redirections de routes/web.php ─────────────────────────────────────────
// words : autres mots qui y mènent. Les entrées du menu viennent d'AppLayout (une seule liste).
export const VIEWS = [
    { label: 'Soldes', sub: 'Sources · mouvements', href: '/sources#mouvements', words: 'mouvements paiements virements' },
    { label: 'Routage', sub: 'Numéros', href: '/phonenumbers?vue=routage', words: 'journal de routage' },
    { label: 'Assignations', sub: 'Numéros', href: '/phonenumbers?vue=assignations', words: 'journal des assignations' },
    { label: 'Audit RSVA', sub: 'Numéros', href: '/phonenumbers?vue=rsva' },
    { label: 'Ajouter des numéros', sub: 'Numéros', href: '/phonenumbers?ajouter=1' },
    { label: 'Marques demandées', sub: 'Marques', href: '/brands/requests', words: 'demandes de marques' },
    { label: 'Demandes traitées', sub: 'Marques demandées', href: '/brands/requests?tab=traitees' },
    { label: 'Vérifier les transferts', sub: 'Marques', href: '/brands/transfer-check' },
    { label: 'Nouvelle marque', sub: 'Marques', href: '/brands/create' },
    { label: 'Nouvelle source', sub: 'Sources', href: '/sources/create' },
    { label: 'Appels rejetés', sub: 'Service', href: '/service', words: 'rejets' },
    { label: 'Appel de test', sub: 'Testeurs', href: '/testers?vue=appel', words: 'testeur softphone' },
    { label: 'API des sources', sub: 'Testeurs', href: '/testers?vue=api', words: 'testeur api' },
    { label: 'Historique du softphone', sub: 'Téléphonie', href: '/softphone/history', icon: History },
    { label: 'Inscrire un numéro', sub: 'Liste noire', href: '/blacklists?inscrire=' },
]

// Autres mots qui mènent à une entrée du menu
/** @type {Record<string, string>} */
export const MENU_WORDS = { '/suppliers': 'companies providers', '/blacklists': 'blacklist', '/calls-to-review': 'signalés écoutes', '/callcenter-performance': 'call centers centres' }

/**
 * Rang d'un libellé pour une saisie, comme SearchController::tier : 0 identique, 1 le libellé ou l'un de ses mots commence
 * par la saisie, 2 il la contient ; null sinon.
 */
export function tier(q, label) {
    const k = brandKey(q)
    const words = String(label ?? '').split(/[\s'’·-]+/).map(brandKey).filter(Boolean)
    const full = words.join('')
    if (!k || !full.includes(k)) return null
    if (full === k) return 0
    let at = 0
    for (const w of words) {
        if (full.slice(at).startsWith(k)) return 1
        at += w.length
    }
    return 2
}

// Mots qui ne désignent rien (comme BrandName::STOP_WORDS) : « de » ne trouve pas « journal de routage »
const STOP = ['la', 'le', 'les', 'l', 'de', 'du', 'des', 'd', 'et']

/** Pages et vues pour une saisie (2 signes au moins), du meilleur rang au moins bon. */
export function findPages(q, pages) {
    if (brandKey(q).length < 2) return []
    return pages
        .map((p) => ({ p, t: Math.min(...[p.label, p.sub, ...(p.words ?? '').split(' ').filter((w) => !STOP.includes(w))].map((x) => tier(q, x) ?? 9).map((t, i) => (i === 0 ? t : t + 0.5))) }))
        .filter((x) => x.t < 9)
        .sort((a, b) => a.t - b.t)
        .map((x) => ({ ...x.p, t: Math.floor(x.t) }))
}

// ─── Recherches récentes : dans ce navigateur seulement (localStorage), 5 au plus, la dernière en tête ──────────────
const RECENT_KEY = 'search:recent'
// Sous-titres gardés dans les récents : seulement des faits qui ne changent pas (jamais un nombre ni un « dernier le »)
const STABLE_SUB = ['call', 'page', 'company', 'provider', 'source', 'agent', 'agent-alerts', 'agent-review', 'agent-centre', 'brand-calls']
// Jamais gardés : un appelant ou une inscription sur la liste noire (numéro d'un particulier, fait qui change)
const NOT_KEPT = ['caller', 'blacklist', 'blacklist-add']
export function readRecent() {
    try {
        const v = JSON.parse(localStorage.getItem(RECENT_KEY) ?? '[]')
        return Array.isArray(v) ? v.filter((r) => r && r.href && r.title).slice(0, MAX) : []
    } catch {
        return []
    }
}
export function pushRecent(row) {
    try {
        if (NOT_KEPT.includes(row.kind)) return
        const r = { kind: row.kind, title: row.title, sub: STABLE_SUB.includes(row.kind) ? row.sub ?? '' : '', href: row.href }
        localStorage.setItem(RECENT_KEY, JSON.stringify([r, ...readRecent().filter((x) => x.href !== r.href)].slice(0, MAX)))
    } catch {
        // sans stockage : pas de récents
    }
}

// ─── Lignes de résultats : groupes de la réponse du serveur ─────────────────────────────────────────────────────────
const YMD = new Intl.DateTimeFormat('fr-FR', { timeZone: 'Europe/Paris', year: 'numeric', month: 'numeric', day: 'numeric' })
const MS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
// Date d'un événement, à l'heure de Paris : « 19 oct. 21:14 » cette année, « 23 juil. 2025 » avant
const when = (iso) => {
    if (!iso) return ''
    const p = Object.fromEntries(YMD.formatToParts(new Date(iso)).map((x) => [x.type, x.value]))
    return p.year === YMD.formatToParts(new Date()).find((x) => x.type === 'year').value ? dayTime(iso) : `${Number(p.day)} ${MS[Number(p.month) - 1]} ${p.year}`
}
const day = (iso) => when(iso).replace(/ \d\d:\d\d$/, '')
const enc = encodeURIComponent
const join = (...xs) => xs.filter(Boolean).join(' · ')
// « de » élidé devant une voyelle ou un h : « Appels d'Orange »
const of = (name) => (/^[aeiouhàâéèêîïôûAEIOUHÀÂÉÈÊÎÏÔÛ]/.test(name) ? `d'${name}` : `de ${name}`)
const more = (n, one, many, href) => (n > MAX ? { label: `Voir ${n > 1 ? 'les' : 'le'} ${plural(n, one, many)}`, href } : null)

// Fiches en double (même titre, même sous-titre) : le numéro de fiche les départage
const twins = (rows) => rows.map((r) => (rows.filter((x) => x.title === r.title && x.sub === r.sub).length > 1 ? { ...r, sub: join(r.sub, `fiche n° ${r.id}`) } : r))

/**
 * Groupes affichés pour une réponse du serveur ({ call, caller, partial, number, numbers, blacklist, brands, requests,
 * agents, sources, suppliers }) et les pages trouvées : [{ key, label, rank, rows: [{ kind, title, sub, tag, href }], more }].
 */
export function groupsOf(d, pages, q) {
    const g = []
    const add = (key, label, rows, extra = {}) => rows.length && g.push({ key, label, rows, rank: 2, more: null, ...extra })
    // Appels : l'appel de cet identifiant, puis les appels de ce numéro (complet) ou qui contiennent ces chiffres
    const calls = []
    if (d?.call) {
        const c = d.call
        calls.push({ kind: 'call', title: `Appel n° ${c.id}`, sub: join(when(c.called_at), c.brand, c.agent), href: `/calls?appel=${c.id}` })
    }
    if (d?.caller) calls.push({ kind: 'caller', tag: d.blacklist ? 'Liste noire' : undefined, bad: !!d.blacklist, title: `Appels de ${formatPhone(d.caller.number)}`, sub: join(plural(d.caller.calls, 'appel'), d.caller.last_at && `dernier le ${day(d.caller.last_at)}`), href: `/calls?q=${enc(d.caller.number)}&period=all` })
    if (d?.called) calls.push({ kind: 'caller', title: `Appels vers ${formatPhone(d.called)}`, sub: 'toutes dates', href: `/calls?q=${enc(d.called)}&period=all` })
    if (d?.partial) calls.push({ kind: 'caller', title: `Appels dont le numéro contient ${d.partial}`, sub: 'appelant ou numéro appelé, toutes dates', href: `/calls?q=${enc(d.partial)}&period=all` })
    // Rang : l'appel ou l'appelant d'abord ; « Appels vers » après la fiche du numéro ; « contient » en dernier (lien large)
    add('calls', 'Appels', calls, { rank: d?.call || d?.caller ? 0 : d?.called ? 1 : 3 })
    if (d?.numbers) {
        // pc, src : la company, le provider et la source en couleur dans la sous-ligne (PcTags, EntityName) ; sub reste le texte
        // brut (lecteurs d'écran, récents)
        add('numbers', 'Numéros', d.numbers.items.map((n) => ({ kind: 'number', title: formatPhone(n.number), tag: n.deleted ? 'supprimé' : '', sub: join(n.company, n.provider, n.source && `affiché à ${n.source}`), pc: n.company || n.provider ? { company: n.company, provider: n.provider } : null, src: n.source || null, href: `/phonenumbers?numero=${n.id}` })), {
            rank: d.numbers.rank,
            more: d.numbers.q ? more(d.numbers.total, 'numéro', 'numéros', `/phonenumbers?q=${enc(d.numbers.q)}`) : null,
        })
    }
    // Numéro français complet, pas un des nôtres, pas inscrit : lien vers l'inscription (la page Liste noire l'ouvre, rien n'est écrit ici)
    if (d?.number?.startsWith('+33') && !d.blacklist && !d.numbers && !d.brands) {
        add('blacklist', 'Liste noire', [{ kind: 'blacklist-add', title: 'Inscrire sur la liste noire', sub: d.caller || d.brands ? formatPhone(d.number) : `${formatPhone(d.number)} : aucun appel, ni dans le parc, ni comme numéro de transfert`, href: `/blacklists?inscrire=${enc(d.number)}` }], { rank: 2 })
    }
    if (d?.blacklist) {
        const b = d.blacklist
        add('blacklist', 'Liste noire', [{ kind: 'blacklist', bad: true, title: 'Inscrit sur la liste noire', sub: join(b.count > 1 && plural(b.count, 'inscription'), b.created_at && `depuis le ${day(b.created_at)}`, b.source && `origine ${b.source}`, b.note && b.note !== b.source && `note ${b.note}`), href: `/blacklists?numero=${enc(b.number)}` }], { rank: 0 })
    }
    if (d?.brands) {
        add('brands', 'Marques', twins(d.brands.items.map((b) => ({ id: b.id, kind: 'brand', title: b.name, tag: b.enabled ? '' : 'désactivée', sub: join(b.via && `autre nom : ${b.via}`, b.phone ? `transfert vers ${formatPhone(b.phone)}` : 'sans numéro'), href: `/brands/${b.id}/edit` }))), {
            rank: d.brands.rank,
            more: more(d.brands.total, 'marque', 'marques', `/brands?search=${enc(q)}`),
        })
        // Nom identique à la saisie (une seule fiche) : ses appels du jour aussi, comme pour un agent
        // Pas pour un nom avec une virgule : le filtre Marque de la page Appels coupe aux virgules
        const exact = d.brands.rank === 0 ? [...new Set(d.brands.items.filter((b) => b.by === 'name' && brandKey(b.name) === brandKey(q)).map((b) => b.name))] : []
        if (exact.length === 1 && !exact[0].includes(',')) g.find((x) => x.key === 'brands').rows.splice(1, 0, { kind: 'brand-calls', title: `Appels ${of(exact[0])}`, sub: "aujourd'hui", href: `/calls?brand_name=${enc(exact[0])}` })
    }
    if (d?.requests) {
        add('requests', 'Marques demandées', d.requests.items.map((r) => ({ kind: 'request', title: r.name, tag: r.exists ? 'existe déjà' : '', sub: join(plural(r.calls, 'appel'), `${r.calls > 1 ? 'depuis le' : 'le'} ${day(r.first_at)}`), href: `/brands/requests?key=${enc(r.key)}` })), {
            rank: d.requests.rank,
            // La page Marques demandées ne lit pas de recherche dans l'adresse : lien vers la liste entière, sans nombre
            more: d.requests.total > MAX ? { label: 'Toutes les marques demandées', href: '/brands/requests' } : null,
        })
    }
    if (d?.agents) {
        const items = d.agents.items
        const rows = []
        for (const a of items) {
            // La ligne d'un agent ouvre ses appels du jour (même forme qu'il y ait un ou plusieurs agents) ; un seul agent
            // trouvé : aussi ses alertes et ses appels à vérifier (même journée, période par défaut des pages)
            rows.push({ kind: 'agent', title: `Appels ${of(join(a.id, otherName(a.id, a.name)))}`, tag: a.enabled ? '' : 'désactivé', sub: join(a.center, "aujourd'hui"), href: `/calls?agent_name=${enc(a.id)}` })
            if (items.length === 1) {
                rows.push({ kind: 'agent-alerts', title: `Alertes de ${a.id}`, sub: "aujourd'hui", href: `/agent-alerts?agent=${enc(a.id)}` })
                rows.push({ kind: 'agent-review', title: `Appels à vérifier de ${a.id}`, sub: "aujourd'hui", href: `/calls-to-review?agent=${enc(a.id)}` })
                // Agent d'un centre : sa fenêtre dans Centres (?agent= l'ouvre, période par défaut de la page : le mois en cours)
                if (a.center) rows.push({ kind: 'agent-centre', title: 'Ses chiffres, dans Centres', sub: 'ce mois-ci', href: `/callcenters?agent=${enc(a.id)}` })
            }
        }
        add('agents', 'Agents', rows, { rank: d.agents.rank, // Lien vers leurs appels du jour (la page Alertes agents ne liste que les agents qui ont une alerte) : sans nombre promis
        more: d.agents.total > MAX && (d.agents.ids ?? []).length > 1 ? { label: `Appels du jour de ces ${d.agents.ids.length} agents actifs`, href: `/calls?agent_name=${enc((d.agents.ids ?? []).join(','))}` } : null })
    }
    if (d?.sources) {
        add('sources', 'Sources', d.sources.items.map((s) => ({ kind: 'source', ent: 'source', title: s.name, sub: '', href: `/sources/${s.id}` })), { rank: d.sources.rank, more: more(d.sources.total, 'source', 'sources', `/sources?q=${enc(q)}`) })
    }
    if (d?.suppliers) {
        add('suppliers', 'Fournisseurs', d.suppliers.items.map((s) => ({ kind: s.kind, ent: s.kind, title: s.name, tag: s.enabled === false ? (s.kind === 'company' ? 'désactivée' : 'désactivé') : '', sub: s.kind === 'company' ? 'Company' : 'Provider', href: `/suppliers?${s.kind}=${s.id}` })), {
            rank: d.suppliers.rank,
            more: more(d.suppliers.total, 'fournisseur', 'fournisseurs', `/suppliers?q=${enc(q)}`),
        })
    }
    if (pages.length) add('pages', 'Aller à', pages.slice(0, 8).map((p) => ({ kind: 'page', icon: p.icon, title: p.label, sub: p.sub, href: p.href })), { rank: pages[0].t })
    // Le meilleur rang d'abord (une page au nom identique passe devant les marques) ; à rang égal, l'ordre ci-dessus
    return g.map((x, i) => ({ ...x, i })).sort((a, b) => a.rank - b.rank || a.i - b.i)
}
