<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { ChevronDown, ChevronLeft, ChevronRight, Plus, X } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import ColorSwatches from '@/components/kit/ColorSwatches.vue'
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import Notice from '@/components/kit/Notice.vue'
import FormRow from '@/components/kit/FormRow.vue'
import KeyValueEditor from '@/components/kit/KeyValueEditor.vue'
import ScrollBox from '@/components/kit/ScrollBox.vue'
import SearchField from '@/components/kit/SearchField.vue'
import SelectField from '@/components/kit/SelectField.vue'
import TextField from '@/components/kit/TextField.vue'
import Toggle from '@/components/kit/Toggle.vue'
import UndoBar from '@/components/kit/UndoBar.vue'
import { useFilters } from '@/composables/useFilters'
import { xsrfToken } from '@/lib/csrf'

/**
 * Fournisseurs : nos providers et les companies qui passent par chacun (un seul tableau, groupé par provider), leurs numéros,
 * leurs assignations, leur tarif, leurs sources et le réglage « notre serveur ». Clic sur une rangée : sa fiche, qui se
 * modifie sur place. Plan et décisions : docs/refonte/fournisseurs/plan.md.
 * Règles :
 *   - rangée provider : ses sommes seulement s'il a au moins deux companies (sinon la rangée company les donne déjà) ;
 *   - recherche : une company trouvée garde son provider ; un provider trouvé garde ses companies ; Total = tout le catalogue ;
 *   - companies désactivées (companies.enabled = 0) masquées par défaut, dans le tableau, les recherches, les sommes des providers
 *     et la ligne Total ; « Afficher les désactivées (N) » les remet (?desactivees=1), avec l'étiquette « désactivée » ;
 *   - une seule fenêtre à la fois ; la fiche ouverte est dans l'adresse (?provider=3, ?company=17, ?new=provider) ;
 *   - une saisie en cours n'est jamais perdue en silence (Échap, voile, croix : « Abandonner les modifications ? »).
 */

// ─── Formats ──────────────────────────────────────────────────────────────────
const nf = (n, dec = 0) => (n == null || Number.isNaN(n) ? '—' : Number(n).toLocaleString('fr-FR', { minimumFractionDigits: dec, maximumFractionDigits: dec }))
const eur2 = (n) => (n == null ? '—' : `${nf(n, 2)} €`)
const pc = (v) => (v == null ? '' : `${nf(v, 1)} %`)
const share = (n, of) => (of ? pc((n / of) * 100) : '')
// Espace insécable : le nombre ne se sépare jamais de son unité (« 29 numéros »)
const plural = (n, one, many) => `${nf(n)}\u00a0${n > 1 ? many : one}`
const MS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const PARIS = new Intl.DateTimeFormat('fr-FR', { timeZone: 'Europe/Paris', year: 'numeric', month: 'numeric', day: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
const parts = (iso) => Object.fromEntries(PARIS.formatToParts(new Date(iso)).map((p) => [p.type, p.value]))
// « 19 oct. 19:18 » (format de Qualité) ; l'année seulement si ce n'est pas l'année en cours.
// short (colonne Dernière) : une autre année donne la date sans l'heure (« 12 mars 2025 », pas plus large que « 28 sept. 23:58 ») ;
// la date complète est dans l'infobulle
function when(iso, short = false) {
    if (!iso) return '—'
    const p = parts(iso)
    const y = parts(D.now ?? new Date().toISOString()).year
    const d = `${Number(p.day)} ${MS[Number(p.month) - 1]}`
    if (p.year !== y) return short ? `${d} ${p.year}` : `${d} ${p.year} ${p.hour}:${p.minute}`
    return `${d} ${p.hour}:${p.minute}`
}
function ago(iso) {
    if (!iso || !D.now) return ''
    const day = (x) => { const p = parts(x); return Date.UTC(p.year, p.month - 1, p.day) / 86400000 }
    const n = Math.round(day(D.now) - day(iso))
    return n <= 0 ? "aujourd'hui" : n === 1 ? 'hier' : `il y a ${nf(n)} j`
}
function variation(cur, prev) {
    if (!prev) return null
    const diff = ((cur - prev) / prev) * 100
    const flat = Math.abs(diff) < 0.05
    return `${flat ? '' : diff > 0 ? '+' : '−'}${nf(Math.abs(diff), 1)} %`
}
const norm = (s) => String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const FORMATS = [
    { value: 'e164', label: '+33891234567' },
    { value: 'e164_no_plus', label: '33891234567' },
    { value: 'local', label: '0891234567' },
]
const fmtLabel = (v) => FORMATS.find((x) => x.value === v)?.label ?? v
const COLOR_FR = { slate: 'ardoise', gray: 'gris', zinc: 'zinc', red: 'rouge', orange: 'orange', amber: 'ambre', yellow: 'jaune', lime: 'citron vert', green: 'vert', emerald: 'émeraude', teal: 'bleu canard', cyan: 'cyan', sky: 'bleu ciel', blue: 'bleu', indigo: 'indigo', violet: 'violet', purple: 'pourpre', fuchsia: 'fuchsia', pink: 'rose', rose: 'rose framboise' }
const colorName = (c) => (c ? COLOR_FR[c] ?? c : '—')

// ─── État dans l'adresse ──────────────────────────────────────────────────────
const { filters: st } = useFilters({ q: '', provider: '', company: '', new: '', edit: '', desactivees: '' }, undefined, 150)

// ─── Données ──────────────────────────────────────────────────────────────────
const D = reactive({ providers: null, companies: [], links: [], drivers: [], journal: {}, now: null, error: '', reloading: false })
async function api(method, url, body) {
    const r = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken() },
        body: body ? JSON.stringify(body) : undefined,
    })
    const j = await r.json().catch(() => null)
    return { status: r.status, ok: r.ok, j }
}
async function load() {
    D.reloading = !!D.providers
    // Nouvel essai après une erreur de premier chargement : le squelette revient pendant l'attente
    if (!D.providers) D.error = ''
    try {
        const r = await api('GET', '/data/suppliers')
        if (!r.ok || !r.j?.providers) throw new Error(r.j?.message ?? `réponse ${r.status}`)
        Object.assign(D, r.j, { error: '' })
    } catch (e) {
        D.error = e.message
    } finally {
        D.reloading = false
    }
}
const P = computed(() => Object.fromEntries((D.providers ?? []).map((p) => [p.id, p])))
const C = computed(() => Object.fromEntries(D.companies.map((c) => [c.id, c])))
const linksOfProvider = (id) => D.links.filter((l) => l.provider_id === id).sort((a, b) => C.value[a.company_id]?.name.localeCompare(C.value[b.company_id]?.name))
const linksOfCompany = (id) => D.links.filter((l) => l.company_id === id).sort((a, b) => P.value[a.provider_id]?.name.localeCompare(P.value[b.provider_id]?.name))
const NUM = ['free', 'reserved', 'unregistered', 'ended', 'shown', 'shown_to_delete', 'to_delete', 'total', 'routing_errors', 'assigned_7d', 'assigned_prev_7d', 'peak_7d', 'peak_prev_7d']
function sum(links) {
    const s = Object.fromEntries(NUM.map((k) => [k, links.reduce((a, l) => a + l[k], 0)]))
    s.last_assigned_at = links.map((l) => l.last_assigned_at).filter(Boolean).sort().at(-1) ?? null
    s.links = links
    return s
}
const rate = (l) => l.payout ?? P.value[l.provider_id]?.payout ?? null
// Companies désactivées : masquées sauf « Afficher les désactivées » ; offN : leur nombre (la case n'apparaît pas s'il vaut 0)
const isOff = (id) => C.value[id]?.enabled === false
const offN = computed(() => D.companies.filter((co) => !co.enabled).length)
const showOff = computed({ get: () => st.desactivees === '1', set: (v) => (st.desactivees = v ? '1' : '') })
const hiding = computed(() => !showOff.value && offN.value > 0)
const visible = (l) => !hiding.value || !isOff(l.company_id)
// Chiffres du journal d'une rangée provider (« p3 ») ou du Total (« all ») : sans les désactivées quand elles sont masquées
const journal = (k) => D.journal?.[hiding.value ? `${k}:on` : k] ?? {}

// ─── Tableau ──────────────────────────────────────────────────────────────────
// Groupes : Numéros (état du parc), Assignations (journal), puis trois colonnes sans groupe, chacune derrière un filet
// Fixed widths (colgroup, table-layout: fixed) : la grille ne bouge pas pendant une recherche ; colonnes de chiffres de même largeur
const COLS = [
    { k: 'free', label: 'Libres', w: 92, tip: "Numéros qui peuvent être donnés à une source, comme sur la page Sources : non affichés, non marqués à supprimer, déclarés sur le serveur SIP. Dessous : ceux qui sont réservés à une source dédiée (seule cette source peut les recevoir), compris dans le chiffre", strong: true, gs: true },
    { k: 'shown', label: 'Affichés\nmaintenant', w: 92, tip: 'Donnés à une source en ce moment (fin réelle à venir), comme sur la page Numéros. Dessous : ceux qui sont aussi marqués à supprimer (ils partent à la fin de leur affichage)' },
    { k: 'peak_7d', label: 'Maximum\naffichés\u00a07\u00a0j', w: 92, tip: "Plus grand nombre de numéros affichés en même temps sur les 7 derniers jours : à comparer aux Libres. Dessous : écart avec les 7 jours d'avant. Sur la rangée d'un provider et sur la ligne Total : toutes companies confondues, au même moment" },
    { k: 'to_delete', label: 'À supprimer', w: 92, tip: "Marqués à supprimer et non affichés (ceux qui sont affichés restent sous Affichés maintenant jusqu'à la fin de leur affichage)" },
    { k: 'total', label: 'Total', w: 92, tip: "Numéros non supprimés : Libres + Affichés maintenant + À supprimer + « N autres ». Les autres : pas encore déclarés sur le serveur SIP, ou dont l'affichage est fini sans qu'ils soient encore redevenus libres (le détail en survolant)" },
    { k: 'routing_errors', label: 'Routage\nen erreur', w: 92, tip: 'Numéros dont le dernier routage a échoué' },
    { k: 'assigned_7d', label: '7\u00a0j', w: 92, tip: "Assignations (une assignation : un numéro donné à une source, qui l'affiche) des 7 derniers jours, numéros supprimés compris. Dessous : écart avec les 7 jours d'avant", gs: true },
    { k: 'last', label: 'Dernière', w: 112, tip: "Dernière fois qu'un numéro a été donné à une source (il y a combien de jours : en survolant)" },
    { k: 'rate', label: 'Tarif / h', w: 92, tip: "Par heure de communication. Sur la rangée du provider : le sien. Sur une company : seulement si elle a son tarif (« propre ») ; vide, c'est celui du provider. Dessous, « + N sources » : des sources ont leur propre tarif (détail en survolant)", gs: true },
    // Noms des sources, pas leur nombre (retour du propriétaire, 02/12) : largeur mesurée sur les listes (srcColW), au plus deux lignes
    { k: 'sources', label: 'Sources', w: 96, l: true, tip: "Sources dont la répartition contient cette company, de la plus grande part des tirages à la plus petite (part et tarif propre en survolant). Sur un provider et la ligne Total : les sources différentes de ses companies", gs: true },
]
const GROUPS = [
    { label: 'Numéros', span: 6 },
    { label: 'Assignations', span: 2 },
    { label: '', span: 1 },
    { label: '', span: 1 },
]
// Largeur d'une colonne : celle de COLS, sauf Sources, mesurée sur les noms (srcColW)
const colW = (col) => (col.k === 'sources' ? srcColW.value : col.w)
// Colonnes jamais réduites : Sources (mesurée sur les noms), Dernière (« 12 mars 10:32 » la remplit), À supprimer (son en-tête)
const NO_SHRINK = new Set(['sources', 'last', 'to_delete'])
const TABLE_W = computed(() => COLS.reduce((a, x) => a + colW(x), 0))
const NIL = /^(—|0)$/
const c = (v, d = '', extra = {}) => ({ v, d, ...extra })
// Cellules d'une rangée à partir de ses chiffres (s) ; blank : rangée provider dont les chiffres sont sur les rangées dessous
// (une seule company, ou recherche qui n'en montre qu'une partie) ; sub : sous-total d'un provider, jamais en rouge (le rouge
// reste sur la company, celle sur laquelle on agit, et sur la ligne Total)
function numberCells(s, { blank = false, sub = false } = {}) {
    if (blank) return Array.from({ length: 8 }, () => c(''))
    const out = s.ended + s.unregistered
    return [
        // Dessous : réservés (compris dans Libres)
        c(nf(s.free), s.reserved ? plural(s.reserved, 'réservé', 'réservés') : ''),
        c(nf(s.shown), s.shown_to_delete ? `${nf(s.shown_to_delete)} à supprimer` : '', { tip: s.shown_to_delete ? `Dont ${plural(s.shown_to_delete, 'marqué', 'marqués')} à supprimer : ${s.shown_to_delete > 1 ? 'partent' : 'part'} à la fin de l'affichage` : undefined }),
        // Écart aux 7 jours d'avant : dans l'infobulle seulement (il forcerait une seconde ligne sur presque toutes les rangées,
        // retour du propriétaire du 02/12 ; la fiche de la company l'écrit en clair)
        c(nf(s.peak_7d), '', { tip: prevTip(s.peak_7d, s.peak_prev_7d) }),
        c(nf(s.to_delete)),
        c(nf(s.total), out ? plural(out, 'autre', 'autres') : '', { tip: outsideTip(s) }),
        c(nf(s.routing_errors), '', { cls: s.routing_errors && !sub ? 'ui-neg' : '' }),
        c(nf(s.assigned_7d), '', { tip: prevTip(s.assigned_7d, s.assigned_prev_7d) }),
        c(when(s.last_assigned_at, true), '', { tip: s.last_assigned_at ? `${new Date(s.last_assigned_at).toLocaleString('fr-FR', { timeZone: 'Europe/Paris' })}, ${ago(s.last_assigned_at)}` : undefined }),
    ]
}
// Comparaison : valeur d'avant et écart en survol dans le tableau, écrits en clair dans la fiche
const prevTip = (cur, prev) => `7 jours d'avant : ${nf(prev)}${variation(cur, prev) ? ` (${variation(cur, prev)})` : ''}`
// Numéros du Total qui ne sont dans aucune colonne à sa gauche (rien si tous y sont)
function outsideTip(s) {
    const xs = [s.ended && `${plural(s.ended, "numéro dont l'affichage est fini, pas encore redevenu libre", "numéros dont l'affichage est fini, pas encore redevenus libres")}`, s.unregistered && plural(s.unregistered, 'numéro pas encore déclaré sur le serveur SIP', 'numéros pas encore déclarés sur le serveur SIP')].filter(Boolean)
    return xs.length ? `Ni libres, ni affichés maintenant, ni à supprimer : ${xs.join(' ; ')}` : undefined
}
// Total d'une company dans sa fiche : les « N autres » du tableau, avec leur raison (même découpage que l'infobulle du Total)
function others(s) {
    const n = s.ended + s.unregistered
    if (!n) return ''
    const pl = (k, one, many) => (s[k] > 1 ? many : one)
    // [nombre, texte seul (une seule raison), texte après le nombre (plusieurs raisons)]
    const xs = [
        s.ended && [s.ended, `affichage fini, pas encore ${pl('ended', 'redevenu libre', 'redevenus libres')}`, `dont l'affichage est fini, pas encore ${pl('ended', 'redevenu libre', 'redevenus libres')}`],
        s.unregistered && [s.unregistered, `pas encore ${pl('unregistered', 'déclaré', 'déclarés')} sur le serveur SIP`, `pas encore ${pl('unregistered', 'déclaré', 'déclarés')} sur le serveur SIP`],
    ].filter(Boolean)
    return `${plural(n, 'autre', 'autres')} : ${xs.length === 1 ? xs[0][1] : xs.map(([k, , t]) => `${nf(k)} ${t}`).join(', ')}`
}
const pct1 = (n, of) => (of ? `${nf((n / of) * 100, 1)} %` : '—')
const sourcesTip = (srcs) => srcs.map((x) => `${x.name} : part ${pct1(x.weight, x.weight_total)} (poids ${nf(x.weight)} sur ${nf(x.weight_total)})${x.payout != null ? `, ${eur2(x.payout)} / h` : ''}`).join('\n')
const same = (a, b) => a != null && b != null && Math.abs(a - b) < 0.005
function linkCells(l) {
    const own = l.payout != null
    const pp = P.value[l.provider_id]?.payout ?? null
    const srcRates = l.sources.filter((x) => x.payout != null)
    // Dessous : « propre » si la company a son tarif ; sinon « + N sources » si des sources ont le leur (détail en infobulle)
    const d = own ? 'propre' : srcRates.length ? `+ ${plural(srcRates.length, 'source', 'sources')}` : ''
    const tip = [own ? (same(l.payout, pp) ? `Propre à la company, identique à celui du provider (${eur2(pp)})` : `Propre à la company ; celui du provider : ${eur2(pp)}`) : `Celui du provider : ${eur2(pp)}`, srcRates.length && sourcesTip(srcRates)].filter(Boolean).join('\n')
    return [
        ...numberCells(l),
        c(own ? eur2(l.payout) : '', d, { tip, cls: 'rate' }),
        sourcesCell([l], true),
    ]
}
// Sources d'une ou plusieurs rangées (provider, Total : sources différentes, une source qui reçoit plusieurs companies compte
// une fois), de la plus grande part des tirages à la plus petite : poids de la source sur ces companies / somme de ses poids
function srcList(links) {
    const by = new Map()
    for (const l of links) for (const x of l.sources) {
        const o = by.get(x.id)
        // Tarif propre de la source : celui de ce Provider · Company ; sur plusieurs companies, il n'y en a plus un seul
        if (o) Object.assign(o, { weight: o.weight + x.weight, payout: null })
        else by.set(x.id, { id: x.id, name: x.name, color: x.color, weight: x.weight, weight_total: x.weight_total, payout: x.payout })
    }
    return [...by.values()].sort((a, b) => b.weight / b.weight_total - a.weight / a.weight_total || a.name.localeCompare(b.name, 'fr'))
}
// Case Sources : les noms complets, séparés par des virgules, sur deux lignes au plus (aucun « + N » : la colonne s'élargit) ;
// la part de chaque source en survolant (et son tarif propre sur une company) ; « — » gris si aucune source
function sourcesCell(links, one = false) {
    const xs = srcList(links)
    if (!xs.length) return c('—', '', { tip: one ? 'Aucune source ne reçoit ses numéros' : undefined, cls: 'l' })
    // Ligne Total : chaque source y a toute sa part (100 %), l'infobulle n'apprendrait rien
    const whole = !one && xs.every((x) => x.weight === x.weight_total && x.payout == null)
    return c(xs.map((x) => x.name).join(', '), '', { names: xs.map((x) => ({ name: x.name, color: x.color })), cls: 'l', tip: whole ? undefined : sourcesTip(xs) })
}
// Largeur de la colonne Sources : la plus petite où la liste de chaque company tient en deux lignes (noms jamais coupés : espaces insécables),
// mesurée sur la police du tableau ; 96 px au moins (largeur des autres colonnes de texte court)
const fontsReady = ref(0)
let measureCtx = null
function textW(t) {
    measureCtx ??= document.createElement('canvas').getContext('2d')
    measureCtx.font = `13px ${getComputedStyle(document.documentElement).getPropertyValue('--ui-font') || 'sans-serif'}`
    return measureCtx.measureText(t).width
}
// Chaque nom porte le carré de sa couleur (.ui-sw : 8 px, puis 5 px jusqu'au nom dans une liste) et 4 px de plus après sa
// virgule : le carré se lit avec son nom, pas avec le précédent ; un nom et son carré ne sont jamais séparés
const SW_W = 13
const SEP_W = 4
function lineCount(names, w) {
    const sp = textW(' ')
    let n = 1
    let cur = -1
    names.forEach((x, i) => {
        const piece = SW_W + textW(i < names.length - 1 ? `${x},` : x) + (i < names.length - 1 ? SEP_W : 0)
        if (cur >= 0 && cur + sp + piece > w) { n++; cur = piece } else cur = cur >= 0 ? cur + sp + piece : piece
    })
    return n
}
// Retraits de la case (dense : 24 px de groupe à gauche, 20 px de bord à droite) et 2 px de marge
const SRC_PAD = 46
const srcColW = computed(() => {
    void fontsReady.value
    if (!D.providers || typeof document === 'undefined') return 96
    // Sur les rangées des companies seulement : celles du provider et la ligne Total (sources différentes, 6 à 8 noms) la
    // porteraient à 280 px et le tableau défilerait à 1 440 ; elles passent sur plus de lignes (rangée plus haute)
    const lists = D.links.map((l) => srcList([l])).filter((xs) => xs.length).map((xs) => xs.map((x) => x.name))
    let w = 96 - SRC_PAD
    while (w < 600 && lists.some((xs) => lineCount(xs, w) > 2)) w += 4
    return Math.ceil(w + SRC_PAD)
})
const q = computed(() => norm(st.q).trim())
// Survol : groupe survolé (rangées du provider et de ses companies) ; hovR : rangée tenue pour survolée par l'état « survol »
// des captures (la souris n'y est pas)
const hovG = ref(null)
const hovR = ref(null)
const table = computed(() => {
    if (!D.providers) return null
    const rows = []
    // Groupes (un tbody chacun) : un provider et ses companies, puis « Sans provider » ; le survol d'une rangée marque son groupe
    const groups = []
    const group = (key) => { const g = { key, rows: [] }; groups.push(g); return g.rows }
    let nP = 0
    let nC = 0
    const hit = (name) => !q.value || norm(name).includes(q.value)
    for (const p of D.providers) {
        const all = linksOfProvider(p.id)
        const links = all.filter(visible)
        const pHit = hit(p.name)
        const shownLinks = pHit ? links : links.filter((l) => hit(C.value[l.company_id]?.name))
        if (!pHit && !shownLinks.length) continue
        nP++
        nC += shownLinks.length
        // Chiffres du journal (assignations, maximum) : sur tout le journal du provider, une seule base pour la rangée
        const s = { ...sum(links), ...journal(`p${p.id}`) }
        // Sommes du provider dès qu'il a deux companies ou plus. Une seule : ses chiffres sont sur la rangée de la company ;
        // aucune : rien à sommer (« Aucune company » sous le nom). La case vide d'une rangée provider a ainsi un seul sens.
        // Recherche qui ne montre qu'une partie de ses companies : ses sommes ne s'additionneraient plus sous lui, cases vides
        const many = links.length >= 2 && shownLinks.length === links.length
        const gr = group(`p${p.id}`)
        gr.push({
            key: `p${p.id}`, kind: 'provider', id: p.id, name: p.name, color: p.color,
            // Ses companies toutes désactivées et masquées : la rangée reste, « Aucune company active »
            note: [p.selfhosted && 'Sur notre serveur', !links.length && `${p.selfhosted ? 'aucune' : 'Aucune'} company${all.length ? ' active' : ''}`].filter(Boolean).join(' · '),
            noteTip: p.selfhosted ? 'Routable sur notre serveur SIP : les numéros de ce provider peuvent y arriver' : undefined,
            cells: [
                ...numberCells(s, { blank: !many, sub: true }),
                c(eur2(p.payout), '', { cls: 'rate' }),
                // Sources : sur les companies seulement (la rangée du provider les répéterait et passerait sur plusieurs lignes)
                c('', '', { cls: 'l' }),
            ],
        })
        for (const l of shownLinks) {
            const co = C.value[l.company_id]
            gr.push({ key: `l${l.id}`, kind: 'company', id: l.company_id, name: co?.name ?? `#${l.company_id}`, color: co?.color, off: co?.enabled === false, in: true, cells: linkCells(l) })
        }
    }
    // Companies sans provider : à la fin, sous leur propre intitulé
    const alone = D.companies.filter((co) => !D.links.some((l) => l.company_id === co.id) && (!hiding.value || co.enabled) && hit(co.name))
    nC += alone.length
    if (alone.length) {
        // Intitulé écrit comme une rangée provider (même hauteur, même libellé, filets), sans pastille ni chiffres
        const gr = group('none')
        gr.push({ key: 'g-none', grp: true, name: 'Sans provider', cells: Array.from({ length: COLS.length }, () => c('')) })
        const zero = Object.fromEntries(NUM.map((k) => [k, 0]))
        for (const co of alone) gr.push({ key: `c${co.id}`, kind: 'company', id: co.id, name: co.name, color: co.color, off: !co.enabled, in: true, cells: [...numberCells({ ...zero, last_assigned_at: null }), c('—', '', { tip: 'Sans provider : aucun tarif', cls: 'rate' }), sourcesCell([])] })
    }
    const t = { ...sum(D.links.filter(visible)), ...journal('all') }
    const total = [...numberCells(t), c('—'), c('', '', { cls: 'l' })]
    rows.push(...groups.flatMap((g) => g.rows))
    return { rows, groups, total, nP, nC }
})
const sub = computed(() => {
    if (!D.providers) return ''
    // Companies comptées : celles qui sont affichées ; les désactivées masquées sont dites à part
    const nCo = D.companies.filter((co) => !hiding.value || co.enabled).length
    const base = `${plural(D.providers.length, 'provider', 'providers')} · ${plural(nCo, 'company', 'companies')}${hiding.value ? ` · ${plural(offN.value, 'désactivée masquée', 'désactivées masquées')}` : ''}`
    if (!q.value) return base
    const t = table.value
    if (!t.nP && !t.nC) return `${base} · trouvés : aucun`
    return `${base} · trouvés : ${plural(t.nP, 'provider', 'providers')}, ${plural(t.nC, 'company', 'companies')}`
})
const cellCls = (x, i) => [COLS[i]?.gs && 'gs', i + 1 < COLS.length && COLS[i + 1]?.gs && 'ge', COLS[i]?.strong && 'strong', NIL.test(x.v) && 'zero', x.cls]

// Défilement du tableau (téléphone) : ombre de la colonne figée, fondu à droite
const box = ref(null)
const scrolled = ref(false)
const more = ref(false)
const onScroll = () => { const b = box.value; if (!b) return; scrolled.value = b.scrollLeft > 0; more.value = b.scrollLeft + b.clientWidth < b.scrollWidth - 1 }
let ro = null

// ─── Menu « Nouveau » ─────────────────────────────────────────────────────────
const newOpen = ref(false)
const closeNew = (e) => { if (!e.target.closest?.('.new-menu')) newOpen.value = false }

// ─── Fiche (une seule fenêtre ; provider, company, création) ──────────────────
const form = ref(null) // copie en saisie, ou null en lecture
const errors = ref({})
const conflict = ref('')
const saveErr = ref('') // réponse du serveur d'un enregistrement échoué (infobulle du message, comme Marques)
const saving = ref(false)
// Retour d'une action faite : UndoBar du kit, en bas au centre (un seul à la fois)
const saved = ref('')
let savedTimer = null
const flash = (t) => { clearTimeout(savedTimer); saved.value = t; savedTimer = setTimeout(() => (saved.value = ''), 6000) }
const asking = ref(false) // « Abandonner les modifications ? » (ConfirmDialog du kit)
const back = ref(null) // { kind, id, name } : retour à la fiche précédente
let snapshot = ''
const dirty = computed(() => !!form.value && JSON.stringify(form.value) !== snapshot)

const view = computed(() => {
    if (st.new === 'provider' || st.new === 'company') return { kind: st.new, isNew: true }
    if (st.provider) return { kind: 'provider', id: Number(st.provider) }
    if (st.company) return { kind: 'company', id: Number(st.company) }
    return null
})
const dlgProvider = computed(() => (view.value?.kind === 'provider' && !view.value.isNew ? P.value[view.value.id] ?? null : null))
const dlgCompany = computed(() => (view.value?.kind === 'company' && !view.value.isNew ? C.value[view.value.id] ?? null : null))
const notFound = computed(() => !!view.value && !view.value.isNew && !!D.providers && !dlgProvider.value && !dlgCompany.value)

function closeNow() {
    form.value = null
    asking.value = false
    back.value = null
    errors.value = {}
    conflict.value = ''
    Object.assign(st, { provider: '', company: '', new: '', edit: '' })
}
const dlgOpen = computed({
    get: () => !!view.value,
    set: (v) => !v && closeNow(),
})
// Garde de la fenêtre (Échap, voile, croix) : une saisie modifiée demande d'abord « Abandonner les modifications ? »
function guardClose() {
    if (!dirty.value) return true
    asking.value = true
    return false
}
function open(kind, id, from = null) {
    form.value = null
    errors.value = {}
    conflict.value = ''
    back.value = from
    Object.assign(st, { provider: kind === 'provider' ? String(id) : '', company: kind === 'company' ? String(id) : '', new: '', edit: '' })
}
function goBack() {
    const b = back.value
    if (b) open(b.kind, b.id)
}
function createNew(kind) {
    newOpen.value = false
    back.value = null
    Object.assign(st, { provider: '', company: '', new: kind, edit: '' })
    startEdit()
}

const dlgTitle = computed(() => {
    const v = view.value
    if (!v) return ''
    if (v.isNew) return v.kind === 'provider' ? 'Nouveau provider' : 'Nouvelle company'
    if (notFound.value) return 'Fiche introuvable'
    return (dlgProvider.value ?? dlgCompany.value)?.name ?? ''
})
// Sous-titre : « · » toujours collé (insécable) au segment qui le suit et à celui qui le précède : jamais seul en fin ni en
// tête de ligne. Pas de compte de numéros : la fiche le donne déjà (ligne Total, lien « Les N numéros ») ; une seule forme,
// qu'il vaille 0 ou non
const subLine = (xs) => xs.filter(Boolean).join('\u00a0·\u00a0')
const dlgSub = computed(() => {
    const v = view.value
    // Création : pas de sous-titre (le titre dit déjà « Nouvelle company »)
    if (!v || v.isNew || notFound.value || !D.providers) return ''
    if (dlgProvider.value) {
        const ls = linksOfProvider(dlgProvider.value.id)
        return subLine(['Provider', ls.length ? plural(ls.length, 'company', 'companies') : 'aucune company'])
    }
    const ls = linksOfCompany(dlgCompany.value.id)
    const names = ls.map((l) => P.value[l.provider_id]?.name)
    const chez = names.length ? `Company chez ${names.length > 1 ? `${names.slice(0, -1).join(', ')} et ${names.at(-1)}` : names[0]}` : 'Company sans provider'
    return chez
})

// ─── Lecture ──────────────────────────────────────────────────────────────────
async function reveal(params) {
    const r = await api('GET', `/data/suppliers/secret?${new URLSearchParams(params)}`)
    if (!r.ok) throw new Error()
    return r.j.value
}
const revealProvider = (k) => reveal({ provider: dlgProvider.value.id, key: k })
const revealLink = (id) => (k) => reveal({ link: id, key: k })

// ─── Saisie ───────────────────────────────────────────────────────────────────
// Couleur cochée à la création : celle que le serveur enregistre par défaut (SupplierController::DEFAULT_COLOR)
const DEFAULT_COLOR = 'green'
const NEW_KEYS = ['api_url', 'api_token']
const cfgRows = (cfg) => (cfg ?? []).map((r) => ({ k: r.k, v: r.v ?? '', secret: r.secret, tail: r.tail, keep: r.secret }))
const toNum = (s) => { const t = String(s ?? '').trim().replace(',', '.'); return t === '' ? null : Number.isFinite(Number(t)) ? Number(t) : t }
const numText = (n) => (n == null ? '' : nf(n, 2).replace(/\s/g, ''))
function startEdit() {
    const v = view.value
    errors.value = {}
    conflict.value = ''
    if (v.kind === 'provider') {
        const p = v.isNew ? null : dlgProvider.value
        form.value = {
            name: p?.name ?? '', driver: p?.driver ?? null, payout: numText(p?.payout), sip_number_format: p?.sip_number_format ?? 'e164',
            selfhosted: p?.selfhosted ?? false, static_routing: p?.static_routing ?? false, enabled: p?.enabled ?? true, color: p ? p.color : DEFAULT_COLOR,
            // Nouveau provider : les deux clés qu'ont tous les connecteurs, valeurs à saisir (pas de nom de clé tapé à la main)
            config: p ? cfgRows(p.config) : NEW_KEYS.map((k) => ({ k, v: '', secret: false, tail: null, keep: false })), version: p?.version ?? null,
        }
    } else {
        const co = v.isNew ? null : dlgCompany.value
        form.value = {
            name: co?.name ?? '', enabled: co?.enabled ?? true, color: co ? co.color : DEFAULT_COLOR, version: co?.version ?? null,
            links: co ? linksOfCompany(co.id).map((l) => ({ id: l.id, provider_id: l.provider_id, payout: numText(l.payout), config: cfgRows(l.config) })) : [],
        }
    }
    snapshot = JSON.stringify(form.value)
    st.edit = v.isNew ? '' : '1'
}
function cancelEdit() {
    if (view.value?.isNew) { closeNow(); return }
    form.value = null
    errors.value = {}
    conflict.value = ''
    asking.value = false
    st.edit = ''
}
function discard() {
    asking.value = false
    closeNow()
}
const cfgOut = (rows) => rows.filter((r) => r.k.trim() !== '' || r.v !== '').map((r) => ({ k: r.k.trim(), v: r.keep ? null : r.v, keep: !!r.keep }))
const driverOptions = computed(() => {
    const list = [...D.drivers]
    const cur = form.value?.driver
    if (cur && !list.includes(cur)) list.push(cur)
    return list.map((d) => ({ value: d, label: d }))
})
const providerOptions = (link) => (D.providers ?? []).map((p) => ({ value: p.id, label: p.name, disabled: form.value.links.some((l) => l !== link && l.provider_id === p.id) }))
const err = (k) => errors.value[k]?.[0] ?? ''
const cfgErrors = (prefix) => Object.fromEntries(Object.entries(errors.value).filter(([k]) => k.startsWith(prefix)).map(([k, m]) => [Number(k.slice(prefix.length).split('.')[0]), m[0]]))
const linkSources = (link) => (link.id ? D.links.find((l) => l.id === link.id)?.sources ?? [] : [])
const linkTotal = (link) => (link.id ? D.links.find((l) => l.id === link.id)?.total ?? 0 : 0)
// Provider qu'on ne peut pas retirer (ni changer) : utilisé par une source, ou encore des numéros non supprimés chez lui
// (retiré, ces numéros ne seraient plus comptés nulle part dans la page). Même règle côté serveur (updateCompany).
function lockedWhy(link) {
    const srcs = linkSources(link)
    if (srcs.length) return `Utilisé par ${srcs.map((x) => x.name).join(', ')} : ne peut pas être retiré`
    const n = linkTotal(link)
    return n ? `Encore ${plural(n, 'numéro', 'numéros')} chez ce provider : ne peut pas être retiré` : ''
}
function removeLink(i) {
    form.value.links.splice(i, 1)
}
function addLink() {
    form.value.links.push({ id: null, provider_id: null, payout: '', config: [] })
}

async function save() {
    if (!form.value || saving.value) return
    const v = view.value
    saving.value = true
    errors.value = {}
    saveErr.value = ''
    conflict.value = ''
    const f = form.value
    let body, url, method
    if (v.kind === 'provider') {
        body = { name: f.name, driver: f.driver, payout: toNum(f.payout), sip_number_format: f.sip_number_format, selfhosted: f.selfhosted, static_routing: f.static_routing, enabled: f.enabled, color: f.color, config: cfgOut(f.config), version: f.version }
        url = v.isNew ? '/data/suppliers/providers' : `/data/suppliers/providers/${v.id}`
    } else {
        body = { name: f.name, enabled: f.enabled, color: f.color, version: f.version, links: f.links.map((l) => ({ provider_id: l.provider_id, payout: toNum(l.payout), config: cfgOut(l.config) })) }
        url = v.isNew ? '/data/suppliers/companies' : `/data/suppliers/companies/${v.id}`
    }
    method = v.isNew ? 'POST' : 'PUT'
    try {
        const r = await api(method, url, body)
        if (r.status === 422) {
            errors.value = r.j?.errors ?? { _: [r.j?.message ?? 'Enregistrement refusé.'] }
            // Erreur sans champ (retrait d'un provider utilisé par une source) : en tête de la fiche
            if (r.j?.errors && !Object.keys(r.j.errors).length) errors.value = { _: [r.j.message] }
            return
        }
        if (r.status === 409) { conflict.value = r.j?.message ?? "Modifiée par quelqu'un d'autre depuis l'ouverture."; return }
        if (!r.ok) { errors.value = { _: ["Impossible d'enregistrer."] }; saveErr.value = r.j?.message ?? `réponse ${r.status}`; return }
        await load()
        form.value = null
        open(v.kind, r.j.id, back.value)
        flash(`${dlgTitle.value} : enregistré`)
    } catch (e) {
        errors.value = { _: ["Impossible d'enregistrer."] }
        saveErr.value = e.message
    } finally {
        saving.value = false
    }
}
async function reloadForm() {
    await load()
    form.value = null
    conflict.value = ''
    startEdit()
}

// Raccourci : Ctrl/Cmd + Entrée enregistre la fiche en saisie ; le texte dit la touche du poste (⌘ sur Mac)
const MOD = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent) ? '⌘' : 'Ctrl'
const onKey = (e) => { if (form.value && e.key === 'Enter' && (e.metaKey || e.ctrlKey)) { e.preventDefault(); save() } }

// Lien profond : ?edit=1 ouvre la fiche en saisie ; ?new=… ouvre une fiche vide
watch(() => [D.providers, view.value?.kind, view.value?.id, view.value?.isNew], () => {
    if (!D.providers || form.value) return
    if (view.value?.isNew || (st.edit === '1' && (dlgProvider.value || dlgCompany.value))) startEdit()
})

onMounted(() => {
    load()
    document.fonts?.ready.then(() => fontsReady.value++)
    document.addEventListener('click', closeNew)
    document.addEventListener('keydown', onKey)
    nextTick(() => {
        box.value?.addEventListener('scroll', onScroll, { passive: true })
        ro = new ResizeObserver(onScroll)
        if (box.value) ro.observe(box.value)
    })
})
onBeforeUnmount(() => {
    document.removeEventListener('click', closeNew)
    document.removeEventListener('keydown', onKey)
    box.value?.removeEventListener('scroll', onScroll)
    ro?.disconnect()
})
// Fiche provider, « Ses companies » : les cellules du tableau principal (numberCells, linkCells), donc la même écriture du même
// chiffre (« N réservés », « N autres », « propre »), aux mêmes largeurs (COLS) ; la colonne Company prend le reste.
// Routage en erreur : seulement si une company en a ; Tarif / h : seulement si une company a son tarif (sinon colonne vide)
const MINI_IDX = { free: 0, total: 4, routing_errors: 5, last: 7 }
const provSheet = computed(() => {
    const p = dlgProvider.value
    if (!p) return null
    const links = linksOfProvider(p.id)
    const errs = links.some((l) => l.routing_errors)
    const own = links.some((l) => l.payout != null)
    const col = (k, label, extra = {}) => ({ ...COLS.find((x) => x.k === k), k, label, ...extra })
    const cols = [
        col('free', 'Libres'),
        col('total', 'Total'),
        errs && col('routing_errors', 'Routage\nen erreur'),
        col('last', 'Dernière\nassignation'),
        col('sources', 'Sources'),
        own && col('rate', 'Tarif / h', { tip: 'Seulement si la company a son tarif (« propre ») ; vide : celui du provider' }),
    ].filter(Boolean)
    const pick = (nc, src, rt) => cols.map((x) => (x.k === 'sources' ? src : x.k === 'rate' ? rt : nc[MINI_IDX[x.k]]))
    // Ligne Total : mêmes chiffres que la rangée du provider dans le tableau (journal du provider pour la Dernière)
    const s = { ...sum(links), ...(D.journal?.[`p${p.id}`] ?? {}) }
    const total = pick(numberCells(s), sourcesCell(links), c(eur2(p.payout), '', { cls: 'rate' }))
    const rows = links.map((l) => {
        const lc = linkCells(l)
        const rt = l.payout != null ? lc[8] : c('', '', { tip: `Celui du provider : ${eur2(p.payout)}`, cls: 'rate' })
        return { key: l.id, id: l.company_id, name: C.value[l.company_id]?.name ?? `#${l.company_id}`, color: C.value[l.company_id]?.color, off: isOff(l.company_id), cells: pick(lc, lc[9], rt) }
    })
    // Seconde ligne : seulement dans une case qui a un texte à y écrire (comme le tableau principal, retour du propriétaire du 02/12)
    return { cols, total, rows, count: s.total, w: cols.reduce((a, x) => a + colW(x), 0) }
})
const miniCls = (x, col) => [col?.strong && 'strong', NIL.test(x.v) && 'zero', x.cls]
// Fiche company, « Sources chez … » : mêmes largeurs que les colonnes de chiffres du tableau
const SRC_COLS = [
    { k: 'share', label: 'Part chez\nla source', w: 92, tip: "Poids / somme des poids de la source : part des tirages de cette source où cette company est essayée en premier ; une company sans numéro libre passe à la suivante (comme sur la page Sources). Chaque part se rapporte à sa source : les parts ne s'additionnent pas" },
    { k: 'rate', label: 'Tarif / h', w: 92, tip: "Tarif appliqué aux appels de cette source : le sien s'il existe (« propre »), sinon celui de la company ou du provider" },
]
// Captures (ui:shots) : fenêtres ouvertes en cliquant des rangées choisies, seulement quand l'adresse n'en ouvre pas déjà une
// Sans recherche : rangées choisies (provider à plusieurs companies, company avec sources, company à tarif propre) ; avec recherche : la première
// rangée trouvée ; aucune rangée : pas de capture de fenêtre
const shotsOn = !new URLSearchParams(typeof location !== 'undefined' ? location.search : '').toString().match(/(^|&)(provider|company|new)=/)
function shot(name, cls, row) {
    if (!shotsOn || !table.value?.rows.some((r) => r.kind && (cls === 'r-prov') === (r.kind === 'provider'))) return {}
    if (q.value) return name === 'company-propre' ? {} : { 'data-shot': name, 'data-shot-click': `tr.${cls} >> nth=0` }
    return { 'data-shot': name, 'data-shot-click': `tr.${cls}:has-text('${row}')` }
}
const companyLinks = computed(() => (dlgCompany.value ? linksOfCompany(dlgCompany.value.id) : []))

// États de la page pour les captures et les contrôles (ui:shots, ui:check), hors production : tout est simulé dans la page,
// rien n'est envoyé au serveur ni écrit en base (les messages sont ceux que renvoie SupplierController)
if (import.meta.env.DEV) {
    const until = async (fn, ms = 15000) => {
        const t0 = Date.now()
        while (!fn()) {
            if (Date.now() - t0 > ms) throw new Error('état non atteint')
            await new Promise((r) => setTimeout(r, 50))
        }
    }
    const settle = async () => { await new Promise((r) => setTimeout(r, 400)); await nextTick() }
    const ready = () => until(() => D.providers && !D.reloading)
    // Provider à plusieurs companies (le plus grand), company qui a des sources, company à rattachement sans source mais avec des numéros
    const bigProvider = () => [...D.providers].sort((a, b) => linksOfProvider(b.id).length - linksOfProvider(a.id).length)[0]
    const companyWith = (fn) => { const l = D.links.find(fn); if (!l) throw new Error('aucune company pour cet état'); return l.company_id }
    const simulateOff = () => {
        const single = D.providers.map((p) => linksOfProvider(p.id)).find((ls) => ls.length === 1)?.[0]?.company_id
        const long = [...D.companies].sort((a, b) => b.name.length - a.name.length)[0]?.id
        for (const co of D.companies) if (co.id === single || co.id === long) co.enabled = false
    }
    const editCompany = async (id) => { open('company', id); await nextTick(); startEdit(); await settle() }
    const STATES = {
        chargement: async () => { await ready(); Object.assign(D, { providers: null, error: '' }) },
        erreur: async () => { await ready(); Object.assign(D, { providers: null, error: 'réponse 500' }) },
        rechargement: async () => { await ready(); D.reloading = true },
        recherche: async () => { await ready(); st.q = 'even'; await settle() },
        'recherche-vide': async () => { await ready(); st.q = 'zzqxw'; await settle() },
        // Survol d'une company (Accutel chez EvenMedia si elle existe) : son groupe marqué comme à la souris
        survol: async () => {
            await ready()
            const g = table.value.groups.find((x) => x.rows.some((r) => r.name === 'Accutel')) ?? table.value.groups.find((x) => x.rows.length > 2)
            const r = g.rows.find((x) => x.name === 'Accutel') ?? g.rows[1]
            hovG.value = g.key
            hovR.value = r.key
            await settle()
        },
        'menu-nouveau': async () => { await ready(); newOpen.value = true; await settle() },
        'fiche-provider': async () => { await ready(); open('provider', bigProvider().id); await settle() },
        'fiche-company': async () => { await ready(); open('company', companyWith((l) => l.sources.length)); await settle() },
        // Company ouverte depuis la fiche de son provider : lien de retour en haut
        'fiche-retour': async () => {
            await ready()
            const p = bigProvider()
            open('company', linksOfProvider(p.id)[0].company_id, { kind: 'provider', id: p.id, name: p.name })
            await settle()
        },
        'fiche-enregistree': async () => { await ready(); open('provider', bigProvider().id); await nextTick(); flash(`${dlgTitle.value} : enregistré`); await settle() },
        'fiche-chargement': async () => { await ready(); open('provider', bigProvider().id); await nextTick(); Object.assign(D, { providers: null, error: '' }); await settle() },
        'fiche-erreur': async () => { await ready(); open('provider', bigProvider().id); await nextTick(); Object.assign(D, { providers: null, error: 'réponse 500' }); await settle() },
        'fiche-introuvable': async () => { await ready(); open('provider', 999999); await settle() },
        'saisie-provider': async () => { await ready(); open('provider', bigProvider().id); await nextTick(); startEdit(); await settle() },
        'saisie-company': async () => { await ready(); await editCompany(companyWith((l) => l.sources.length)) },
        'nouveau-provider': async () => { await ready(); createNew('provider'); await settle() },
        'nouvelle-company': async () => { await ready(); createNew('company'); await settle() },
        // Saisie modifiée puis Échap : « Abandonner les modifications ? »
        abandon: async () => { await ready(); await editCompany(companyWith((l) => l.sources.length)); form.value.name += ' 2'; asking.value = true; await settle() },
        // Provider qui a encore des numéros, sans source : ne peut pas être retiré (texte sous la liste, pas de « Retirer »)
        'retrait-impossible': async () => { await ready(); await editCompany(companyWith((l) => l.total && !l.sources.length)) },
        'erreurs-provider': async () => {
            await ready()
            open('provider', bigProvider().id)
            await nextTick()
            startEdit()
            Object.assign(form.value, { name: '', payout: '25,8o' })
            // Clé ajoutée en double de la première (ou vide s'il n'y en a pas) ; la règle distinct marque les deux rangées
            const k = form.value.config[0]?.k ?? ''
            form.value.config.push({ k, v: 'x', secret: false, tail: null, keep: false })
            const last = form.value.config.length - 1
            const msg = [k ? 'Cette clé est en double.' : 'La clé est vide.']
            errors.value = { name: ['Le nom est obligatoire.'], payout: ['Un nombre, par exemple 25,80.'], [`config.${last}.k`]: msg, ...(k ? { 'config.0.k': msg } : {}) }
            await settle()
        },
        'erreurs-company': async () => {
            await ready()
            createNew('company')
            addLink()
            errors.value = { name: ['Le nom est obligatoire.'], 'links.0.provider_id': ['Le provider est obligatoire.'] }
            await settle()
        },
        'erreur-enregistrement': async () => { await ready(); await editCompany(companyWith((l) => l.sources.length)); errors.value = { _: ["Impossible d'enregistrer."] }; saveErr.value = 'réponse 500'; await settle() },
        conflit: async () => { await ready(); await editCompany(companyWith((l) => l.sources.length)); conflict.value = "Modifiée par quelqu'un d'autre depuis l'ouverture de la fiche. « Recharger » affiche la nouvelle version et efface votre saisie."; await settle() },
        enregistrement: async () => { await ready(); await editCompany(companyWith((l) => l.sources.length)); saving.value = true; await settle() },
        // Companies désactivées (aucune en dev) : simulées dans la page sur la company au nom le plus long et sur la seule company
        // d'un provider (« Aucune company active ») ; les chiffres du journal sans elles (« p3:on ») ne sont pas recalculés
        'desactivees-masquees': async () => { await ready(); simulateOff(); await settle() },
        'desactivees-affichees': async () => { await ready(); simulateOff(); showOff.value = true; await settle() },
    }
    // Déclarés sur l'adresse nue seulement : chaque état part de la page sans fiche ni recherche (les adresses ?provider=,
    // ?company=, ?new=, ?q= sont des vues capturées pour elles-mêmes)
    // Retrait seulement si c'est encore la nôtre : un rechargement à chaud monte la nouvelle page avant de démonter l'ancienne
    const setState = (n) => STATES[n]()
    onMounted(() => {
        if (location.search) return
        window.__uiStates = Object.keys(STATES)
        window.__uiSetState = setState
    })
    onBeforeUnmount(() => {
        if (window.__uiSetState !== setState) return
        delete window.__uiStates
        delete window.__uiSetState
    })
}
</script>

<template>
    <Head title="Fournisseurs" />
    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <h1 class="ui-h1">Fournisseurs</h1>
                <div class="ui-head-aside">
                    <div class="new-menu">
                        <button type="button" class="ui-btn" aria-haspopup="menu" :aria-expanded="newOpen" :disabled="!D.providers" @click="newOpen = !newOpen"><Plus :size="14" :stroke-width="2" />Nouveau<ChevronDown :size="14" :stroke-width="2" class="chev" /></button>
                        <div v-if="newOpen" class="ui-pop right">
                            <button type="button" class="ui-opt" @click="createNew('provider')">Provider</button>
                            <button type="button" class="ui-opt" @click="createNew('company')">Company</button>
                        </div>
                    </div>
                </div>
            </div>

            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">Providers et companies</h2>
                    <span class="ui-sec-sub">{{ sub }}</span>
                    <div v-if="D.providers" class="ui-sec-tools">
                        <label v-if="offN" class="ui-opt off-opt" title="Companies dont l'état est « Désactivé » : masquées du tableau, des recherches et des sommes"><input v-model="showOff" type="checkbox" class="ui-check" /><span>Afficher les désactivées ({{ nf(offN) }})</span></label>
                        <SearchField v-model="st.q" placeholder="Provider ou company" label="Rechercher un provider ou une company" />
                    </div>
                </div>
                <Notice v-if="D.error && !D.providers" tone="error"  text="Impossible de charger les fournisseurs." :title="`Réponse du serveur : ${D.error}`" action="Réessayer" :closable="false" @act="load" />
                <div v-else class="ui-card" :class="D.reloading && 'ui-dim'" v-bind="shot('provider', 'r-prov', 'EvenMedia')">
                    <div class="ui-twrap" :class="more && 'more'" v-bind="shot('company', 'r-co', 'Next Tel')">
                        <div ref="box" class="ui-tscroll" v-bind="shot('company-propre', 'r-co', 'Infinixium')">
                            <table class="ui-table grouped dense pin sup" :class="scrolled && 'scrolled'" :style="{ '--tw': `${TABLE_W}px`, '--ncol': COLS.length - NO_SHRINK.size }">
                                <colgroup><col class="c-name" /><col v-for="col in COLS" :key="col.k" :style="{ width: NO_SHRINK.has(col.k) ? `${colW(col)}px` : `calc(${colW(col)}px - var(--shrink))` }" /></colgroup>
                                <thead>
                                    <tr class="grp">
                                        <th class="ge" />
                                        <th v-for="(g, i) in GROUPS" :key="i" :colspan="g.span" class="gs" :class="[g.label && 'g', i === GROUPS.length - 1 && 'gl']">{{ g.label }}</th>
                                    </tr>
                                    <tr>
                                        <th class="l ge w2">Fournisseur</th>
                                        <th v-for="(col, i) in COLS" :key="col.k" class="w2" :class="[col.gs && 'gs', i + 1 < COLS.length && COLS[i + 1].gs && 'ge', col.l && 'l']" :title="col.tip"><template v-for="(t, j) in col.label.split('\n')" :key="j">{{ j ? ' ' : '' }}<span class="hp">{{ t }}</span></template></th>
                                    </tr>
                                </thead>
                                <tbody v-if="!table"><tr v-for="n in 8" :key="n"><td :colspan="COLS.length + 1"><div class="ui-sk" /></td></tr></tbody>
                                <template v-else>
                                    <tbody>
                                        <tr class="r-total">
                                            <td class="l ge" :title="hiding ? `Sans les ${plural(offN, 'company désactivée', 'companies désactivées')}, masquées` : undefined"><div class="lbl">{{ q ? 'Tout le catalogue' : 'Total' }}</div></td>
                                            <td v-for="(x, i) in table.total" :key="i" :class="cellCls(x, i)" :title="x.tip"><div v-if="x.names" class="srcs"><template v-for="(n, j) in x.names" :key="j">{{ j ? ' ' : '' }}<span class="sn" data-entity="source"><i class="ui-sw" :class="`c-${n.color}`" />{{ n.name }}{{ j < x.names.length - 1 ? ',' : '' }}</span></template></div><template v-else><div class="v">{{ x.v || '\u00a0' }}</div><div v-if="x.d" class="d">{{ x.d }}</div></template></td>
                                        </tr>
                                        <tr v-if="!table.rows.length"><td :colspan="COLS.length + 1" class="l empty">{{ q ? `Aucun provider ni company ne correspond à « ${st.q.trim()} ».` : 'Aucun fournisseur.' }}</td></tr>
                                    </tbody>
                                    <!-- Un tbody par groupe : au survol d'une rangée, le groupe entier se repère (rangée du provider au fond de survol,
                                         filet d'accent à gauche du groupe ; classe g-hov posée par mouseenter, retour du propriétaire du 02/12) -->
                                    <tbody v-for="g in table.groups" :key="g.key" :class="hovG === g.key && 'g-hov'" @mouseleave="hovG = null">
                                        <template v-for="r in g.rows" :key="r.key">
                                            <tr v-if="r.grp" class="r-plain r-none" @mouseenter="hovG = g.key">
                                                <td class="l ge"><div class="lbl">{{ r.name }}</div></td>
                                                <td v-for="(x, i) in r.cells" :key="i" :class="cellCls(x, i)"><div class="v">&nbsp;</div></td>
                                            </tr>
                                            <tr v-else class="r-link" :class="[r.kind === 'provider' ? 'r-prov' : 'r-co', hovR === r.key && 'r-hov']" :title="`Fiche de ${r.name}`" @mouseenter="hovG = g.key" @click="open(r.kind, r.id)">
                                                <td class="l ge" :class="r.in && 'in'"><div :class="r.in ? 'co' : 'lbl'" :data-entity="r.kind"><i class="ui-sw" :class="`c-${r.color}`" />{{ r.name }}</div><div v-if="r.note" class="sub" :title="r.noteTip">{{ r.note }}</div><div v-if="r.off" class="sub off"><span class="ui-tag sm" title="Company désactivée : masquée sauf « Afficher les désactivées »">désactivée</span></div></td>
                                                <td v-for="(x, i) in r.cells" :key="i" :class="cellCls(x, i)" :title="x.tip"><div v-if="x.names" class="srcs"><template v-for="(n, j) in x.names" :key="j">{{ j ? ' ' : '' }}<span class="sn" data-entity="source"><i class="ui-sw" :class="`c-${n.color}`" />{{ n.name }}{{ j < x.names.length - 1 ? ',' : '' }}</span></template></div><template v-else><div class="v">{{ x.v || '\u00a0' }}</div><div v-if="x.d" class="d">{{ x.d }}</div></template></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </template>
                            </table>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <!-- ═══ Fiche ═══ -->
        <DetailDialog v-model:open="dlgOpen" :title="dlgTitle" :sub="dlgSub" fit :guard="guardClose" :link="!!view && !view.isNew && !notFound && !form">
            <template v-if="view && !form && !notFound && D.providers" #actions>
                <button type="button" class="ui-btn" data-shot-edit @click="startEdit">Modifier</button>
            </template>
            <!-- Chargement : le bloc de chargement des fenêtres du kit (DetailDialog), comme les fenêtres du Dashboard -->
            <div v-if="!D.providers && !D.error" class="ui-sk dlg-sk" />
            <div v-else class="sheet">
                <button v-if="back && !form" type="button" class="ui-more backl" @click="goBack"><ChevronLeft :size="14" :stroke-width="2" />{{ back.name }}</button>

                <Notice v-if="!D.providers" tone="error"  text="Impossible de charger la fiche." :title="`Réponse du serveur : ${D.error}`" action="Réessayer" :closable="false" @act="load" />
                <template v-else-if="notFound">
                    <p class="ui-note">{{ view.kind === 'provider' ? 'Aucun provider ne porte' : 'Aucune company ne porte' }} l'identifiant {{ view.id }}.</p>
                </template>

                <!-- ─── Provider, lecture ─── -->
                <template v-else-if="dlgProvider && !form">
                    <dl class="ui-facts">
                        <div><dt>Connecteur (driver)</dt><dd>{{ dlgProvider.driver }}</dd></div>
                        <div><dt>Tarif</dt><dd>{{ dlgProvider.payout != null ? `${eur2(dlgProvider.payout)} / h` : '—' }}</dd></div>
                        <div><dt>Format des numéros</dt><dd>{{ fmtLabel(dlgProvider.sip_number_format) }}</dd></div>
                        <div><dt>Notre serveur</dt><dd :title="dlgProvider.selfhosted ? 'Les numéros de ce provider peuvent arriver sur notre serveur SIP' : 'Les numéros de ce provider ne peuvent pas arriver sur notre serveur SIP'">{{ dlgProvider.selfhosted ? 'Routable' : 'Non routable' }}<a href="/sip-server/settings" class="ui-more inl">Réglages du serveur SIP</a></dd></div>
                        <div><dt>Destination fixe</dt><dd :title="dlgProvider.static_routing ? 'Les numéros vont à une destination fixe, sans routage par API' : 'Les numéros sont routés par API'">{{ dlgProvider.static_routing ? 'Activée' : 'Désactivée' }}</dd></div>
                        <div><dt>État</dt><dd title="N'agit ni sur l'attribution des numéros ni sur leur routage">{{ dlgProvider.enabled ? 'Actif' : 'Désactivé' }}</dd></div>
                        <div><dt>Couleur</dt><dd><i class="ui-sw" :class="`c-${dlgProvider.color}`" />{{ colorName(dlgProvider.color) }}</dd></div>
                    </dl>
                    <section>
                        <h4 class="ui-dlg-h4">Configuration</h4>
                        <KeyValueEditor :model-value="dlgProvider.config" readonly :reveal="revealProvider" />
                    </section>
                    <section>
                        <h4 class="ui-dlg-h4">Ses companies
                            <!-- Liens de la fiche : à droite du titre de la section qu'ils prolongent (comme CallReview), pas de pied à part -->
                            <span class="links">
                                <a v-if="provSheet.count" :href="`/phonenumbers?provider_id=${dlgProvider.id}`" class="ui-more">{{ `Les ${plural(provSheet.count, 'numéro', 'numéros')}` }}<ChevronRight :size="14" :stroke-width="2" /></a>
                                <a :href="`/dashboard?provider_id=${dlgProvider.id}`" class="ui-more">Activité dans le Dashboard<ChevronRight :size="14" :stroke-width="2" /></a>
                            </span>
                        </h4>
                        <p v-if="!provSheet.rows.length" class="ui-note">Aucune company. Le rattachement se fait dans la fiche de la company.</p>
                        <div v-else class="ui-tbox">
                            <ScrollBox>
                                <table class="ui-table dense mini" :style="{ '--mw': `${provSheet.w}px` }">
                                    <colgroup><col /><col v-for="col in provSheet.cols" :key="col.k" :style="{ width: `${colW(col)}px` }" /></colgroup>
                                    <thead><tr><th class="l w2">Company</th><th v-for="col in provSheet.cols" :key="col.k" class="w2" :class="col.l && 'l'" :title="col.tip"><template v-for="(t, j) in col.label.split('\n')" :key="j">{{ j ? ' ' : '' }}<span class="hp">{{ t }}</span></template></th></tr></thead>
                                    <tbody>
                                        <tr class="r-total">
                                            <td class="l"><div class="lbl">Total</div></td>
                                            <td v-for="(x, i) in provSheet.total" :key="i" :class="miniCls(x, provSheet.cols[i])" :title="x.tip"><div v-if="x.names" class="srcs"><template v-for="(n, j) in x.names" :key="j">{{ j ? ' ' : '' }}<span class="sn" data-entity="source"><i class="ui-sw" :class="`c-${n.color}`" />{{ n.name }}{{ j < x.names.length - 1 ? ',' : '' }}</span></template></div><template v-else><div class="v">{{ x.v || '\u00a0' }}</div><div v-if="x.d" class="d">{{ x.d }}</div></template></td>
                                        </tr>
                                        <tr v-for="r in provSheet.rows" :key="r.key" class="r-link" :title="`Fiche de ${r.name}`" @click="open('company', r.id, { kind: 'provider', id: dlgProvider.id, name: dlgProvider.name })">
                                            <td class="l" data-entity="company"><i class="ui-sw" :class="`c-${r.color}`" />{{ r.name }}<span v-if="r.off" class="ui-tag sm" title="Company désactivée">désactivée</span></td>
                                            <td v-for="(x, i) in r.cells" :key="i" :class="miniCls(x, provSheet.cols[i])" :title="x.tip"><div v-if="x.names" class="srcs"><template v-for="(n, j) in x.names" :key="j">{{ j ? ' ' : '' }}<span class="sn" data-entity="source"><i class="ui-sw" :class="`c-${n.color}`" />{{ n.name }}{{ j < x.names.length - 1 ? ',' : '' }}</span></template></div><template v-else><div class="v">{{ x.v || '\u00a0' }}</div><div v-if="x.d" class="d">{{ x.d }}</div></template></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </ScrollBox>
                        </div>
                    </section>
                </template>

                <!-- ─── Company, lecture ─── -->
                <template v-else-if="dlgCompany && !form">
                    <dl class="ui-facts">
                        <div><dt>État</dt><dd title="N'agit ni sur l'attribution des numéros ni sur leur routage">{{ dlgCompany.enabled ? 'Actif' : 'Désactivé' }}</dd></div>
                        <div><dt>Couleur</dt><dd><i class="ui-sw" :class="`c-${dlgCompany.color}`" />{{ colorName(dlgCompany.color) }}</dd></div>
                    </dl>
                    <p v-if="!companyLinks.length" class="ui-note">Aucun provider. « Modifier » pour en rattacher un.</p>
                    <template v-for="l in companyLinks" :key="l.id">
                        <section>
                            <h4 class="ui-dlg-h4">Chez {{ P[l.provider_id]?.name }}
                                <!-- Liens de la fiche : à droite du titre de la section qu'ils prolongent (ses numéros et son activité chez ce provider) -->
                                <span class="links">
                                    <a v-if="l.total" :href="`/phonenumbers?provider_id=${l.provider_id}&company_id=${l.company_id}`" class="ui-more">{{ `Les ${plural(l.total, 'numéro', 'numéros')}` }}<ChevronRight :size="14" :stroke-width="2" /></a>
                                    <a :href="`/dashboard?provider_id=${l.provider_id}&company_id=${l.company_id}`" class="ui-more">Activité dans le Dashboard<ChevronRight :size="14" :stroke-width="2" /></a>
                                    <button type="button" class="ui-more" @click="open('provider', l.provider_id, { kind: 'company', id: dlgCompany.id, name: dlgCompany.name })">Fiche du provider<ChevronRight :size="14" :stroke-width="2" /></button>
                                </span>
                            </h4>
                            <dl class="ui-facts">
                                <div><dt>Tarif</dt><dd>{{ eur2(rate(l)) }} / h<span class="ui-muted">{{ l.payout == null ? ' · celui du provider' : same(l.payout, P[l.provider_id]?.payout) ? ' · propre à la company, identique à celui du provider' : ` · propre à la company (provider : ${eur2(P[l.provider_id]?.payout)})` }}</span></dd></div>
                                <div><dt>Libres</dt><dd :title="COLS[0].tip"><span :class="!l.free && 'nil'">{{ nf(l.free) }}</span><span v-if="l.reserved" class="ui-muted"> · dont {{ plural(l.reserved, 'réservé', 'réservés') }} à </span><template v-for="(x, j) in l.reserved_by" :key="x.id"><span v-if="j" class="ui-muted">{{ j === l.reserved_by.length - 1 ? ' et ' : ', ' }}</span><a :href="`/sources/${x.id}`" class="ui-more src" data-entity="source"><i class="ui-sw" :class="`c-${x.color}`" />{{ x.name }}</a><span v-if="l.reserved_by.length > 1" class="ui-muted"> ({{ nf(x.n) }})</span></template></dd></div>
                                <div><dt>Affichés maintenant</dt><dd :title="COLS[1].tip"><span :class="!l.shown && 'nil'">{{ nf(l.shown) }}</span><span v-if="l.shown_to_delete" class="ui-muted"> · dont {{ plural(l.shown_to_delete, 'marqué', 'marqués') }} à supprimer</span></dd></div>
                                <div><dt>Maximum affichés</dt><dd title="Plus grand nombre de numéros de cette company affichés en même temps sur les 7 derniers jours, à comparer aux Libres"><span :class="!l.peak_7d && 'nil'">{{ nf(l.peak_7d) }}</span><span class="ui-muted"> en même temps les 7&nbsp;derniers&nbsp;jours </span><span class="ui-muted nw"><span class="sep">· </span><span :class="!l.peak_prev_7d && 'nil'">{{ nf(l.peak_prev_7d) }}</span> les 7&nbsp;jours d'avant<template v-if="variation(l.peak_7d, l.peak_prev_7d)"> ({{ variation(l.peak_7d, l.peak_prev_7d) }})</template></span></dd></div>
                                <div><dt>À supprimer</dt><dd :title="COLS[3].tip"><span :class="!l.to_delete && 'nil'">{{ nf(l.to_delete) }}</span></dd></div>
                                <div><dt>Total</dt><dd :title="COLS[4].tip"><span :class="!l.total && 'nil'">{{ nf(l.total) }}</span><span v-if="others(l)" class="ui-muted"> · dont {{ others(l) }}</span></dd></div>
                                <div><dt>Routage en erreur</dt><dd><span :class="l.routing_errors ? 'ui-neg' : 'nil'">{{ nf(l.routing_errors) }}</span><a v-if="l.routing_errors" :href="`/phonenumbers?provider_id=${l.provider_id}&company_id=${l.company_id}&routing=issue`" class="ui-more inl">Voir ces numéros</a></dd></div>
                                <div><dt>Assignations</dt><dd :title="COLS[6].tip"><span :class="!l.assigned_7d && 'nil'">{{ nf(l.assigned_7d) }}</span><span class="ui-muted"> les 7&nbsp;derniers&nbsp;jours </span><span class="ui-muted nw"><span class="sep">· </span><span :class="!l.assigned_prev_7d && 'nil'">{{ nf(l.assigned_prev_7d) }}</span> les 7&nbsp;jours d'avant<template v-if="variation(l.assigned_7d, l.assigned_prev_7d)"> ({{ variation(l.assigned_7d, l.assigned_prev_7d) }})</template></span></dd></div>
                                <div><dt>Dernière assignation</dt><dd>{{ when(l.last_assigned_at) }}<span v-if="l.last_assigned_at" class="ui-muted"> · {{ ago(l.last_assigned_at) }}</span></dd></div>
                            </dl>
                        </section>
                        <section>
                            <h4 class="ui-dlg-h4">Configuration chez {{ P[l.provider_id]?.name }}</h4>
                            <KeyValueEditor :model-value="l.config" readonly :reveal="revealLink(l.id)" :inherit="P[l.provider_id]?.config ?? []" :inherit-label="`du provider`" />
                        </section>
                        <section>
                            <h4 class="ui-dlg-h4">Sources chez {{ P[l.provider_id]?.name }}<a href="/sources" class="ui-more">Répartition des sources<ChevronRight :size="14" :stroke-width="2" /></a></h4>
                            <p v-if="!l.sources.length" class="ui-note">Aucune source ne reçoit ses numéros.</p>
                            <div v-else class="ui-tbox">
                                <ScrollBox>
                                    <table class="ui-table dense mini" :style="{ '--mw': `${SRC_COLS.reduce((t, x) => t + x.w, 0)}px` }">
                                        <colgroup><col /><col v-for="col in SRC_COLS" :key="col.k" :style="{ width: `${col.w}px` }" /></colgroup>
                                        <thead><tr><th class="l w2">Source</th><th v-for="col in SRC_COLS" :key="col.k" class="w2" :title="col.tip"><template v-for="(t, j) in col.label.split('\n')" :key="j">{{ j ? ' ' : '' }}<span class="hp">{{ t }}</span></template></th></tr></thead>
                                        <tbody>
                                            <!-- Même ordre que la colonne Sources du tableau (part décroissante). Rangée entière cliquable vers la fiche de la source, nom en --tx sans chevron, comme les autres rangées qui ouvrent une fiche -->
                                            <tr v-for="x in srcList([l])" :key="x.id" class="r-link" :title="`Fiche de ${x.name}`" @click="router.visit(`/sources/${x.id}`)">
                                                <td class="l" data-entity="source"><i class="ui-sw" :class="`c-${x.color}`" />{{ x.name }}</td>
                                                <td :title="`Poids ${nf(x.weight)} sur ${nf(x.weight_total)}`"><div class="v">{{ pct1(x.weight, x.weight_total) }}</div><div v-if="l.sources.some((y) => y.payout != null)" class="d" /></td>
                                                <td><div class="v">{{ eur2(x.payout ?? rate(l)) }}</div><div v-if="l.sources.some((y) => y.payout != null)" class="d">{{ x.payout != null ? 'propre' : '' }}</div></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </ScrollBox>
                            </div>
                        </section>
                    </template>
                </template>

                <!-- ─── Saisie ─── -->
                <form v-else-if="form" id="sup-form" class="edit" novalidate @submit.prevent="save">
                    <Notice v-if="conflict" tone="error" :text="conflict" action="Recharger" :closable="false" @act="reloadForm" />
                    <Notice v-if="err('_')" tone="error" :text="err('_')" :title="saveErr ? `Réponse du serveur : ${saveErr}` : undefined" :closable="false" />
                    <FormRow label="Nom" :error="err('name')" for="f-name"><TextField id="f-name" v-model="form.name" :invalid="!!err('name')" width="320px" /></FormRow>

                    <template v-if="view.kind === 'provider'">
                        <FormRow label="Connecteur (driver)" :error="err('driver')" hint="Sert à router ses numéros chez ce provider" for="f-driver"><SelectField id="f-driver" v-model="form.driver" :options="driverOptions" placeholder="Choisir" :invalid="!!err('driver')" width="320px" /></FormRow>
                        <FormRow label="Tarif" :error="err('payout')" hint="Par heure de communication ; vide : l'appel garde le montant donné par Voxnode (rien sur notre serveur)" for="f-payout"><TextField id="f-payout" v-model="form.payout" suffix="€ / h" inputmode="decimal" :invalid="!!err('payout')" width="140px" /></FormRow>
                        <FormRow label="Format des numéros" :error="err('sip_number_format')" hint="Vaut pour les numéros enregistrés ensuite">
                            <div class="ui-seg" role="radiogroup" aria-label="Format des numéros">
                                <button v-for="x in FORMATS" :key="x.value" type="button" role="radio" :aria-checked="form.sip_number_format === x.value" :class="form.sip_number_format === x.value && 'on'" @click="form.sip_number_format = x.value">{{ x.label }}</button>
                            </div>
                        </FormRow>
                        <FormRow label="Notre serveur"><Toggle v-model="form.selfhosted">{{ form.selfhosted ? 'Routable' : 'Non routable' }}</Toggle></FormRow>
                        <FormRow label="Destination fixe" hint="Les numéros vont à une destination fixe, sans routage par API"><Toggle v-model="form.static_routing">{{ form.static_routing ? 'Activée' : 'Désactivée' }}</Toggle></FormRow>
                        <FormRow label="État" hint="N'agit ni sur l'attribution des numéros ni sur leur routage"><Toggle v-model="form.enabled">{{ form.enabled ? 'Actif' : 'Désactivé' }}</Toggle></FormRow>
                        <FormRow label="Couleur"><ColorSwatches v-model="form.color" /></FormRow>
                        <FormRow label="Configuration" :error="err('config')"><KeyValueEditor v-model="form.config" :errors="cfgErrors('config.')" /></FormRow>
                    </template>

                    <template v-else>
                        <FormRow label="État" hint="N'agit ni sur l'attribution des numéros ni sur leur routage"><Toggle v-model="form.enabled">{{ form.enabled ? 'Actif' : 'Désactivé' }}</Toggle></FormRow>
                        <FormRow label="Couleur"><ColorSwatches v-model="form.color" /></FormRow>
                        <div v-for="(l, i) in form.links" :key="i" class="link-edit">
                            <FormRow label="Provider" :error="err(`links.${i}.provider_id`)" :hint="lockedWhy(l)">
                                <div class="row-ctl">
                                    <SelectField v-model="l.provider_id" :options="providerOptions(l)" placeholder="Choisir" :disabled="!!lockedWhy(l)" :invalid="!!err(`links.${i}.provider_id`)" width="320px" label="Provider" />
                                    <button v-if="!lockedWhy(l)" type="button" class="ui-btn" @click="removeLink(i)"><X :size="14" :stroke-width="2" />Retirer</button>
                                </div>
                            </FormRow>
                            <FormRow label="Tarif propre" :error="err(`links.${i}.payout`)" :hint="l.provider_id && P[l.provider_id]?.payout != null ? `Vide : celui du provider, ${eur2(P[l.provider_id].payout)} / h` : 'Vide : celui du provider'">
                                <TextField v-model="l.payout" suffix="€ / h" inputmode="decimal" :invalid="!!err(`links.${i}.payout`)" width="140px" label="Tarif propre" />
                            </FormRow>
                            <FormRow label="Configuration"><KeyValueEditor v-model="l.config" :inherit="P[l.provider_id]?.config ?? []" inherit-label="du provider" :errors="cfgErrors(`links.${i}.config.`)" /></FormRow>
                        </div>
                        <FormRow :label="form.links.length ? '' : 'Provider'" :class="form.links.length && 'add-more'">
                            <button type="button" class="ui-more add" @click="addLink"><Plus :size="13" :stroke-width="2.2" />{{ form.links.length ? 'Ajouter un autre provider' : 'Ajouter un provider' }}</button>
                        </FormRow>
                    </template>
                </form>
            </div>
            <!-- Pied fixe du kit : Annuler / Enregistrer restent en vue quelle que soit la longueur de la fiche -->
            <template v-if="form && D.providers" #foot>
                <span class="ui-muted kbd">{{ MOD }} + Entrée pour enregistrer</span>
                <!-- Boutons à droite à toutes les largeurs (le rappel est masqué sous 900 px) ; en conflit, « Recharger » est la seule action -->
                <button type="button" class="ui-btn push" :disabled="saving" @click="cancelEdit">Annuler</button>
                <button type="submit" form="sup-form" class="ui-btn primary" :disabled="saving || !!conflict" :aria-busy="saving">
                    <!-- Les deux libellés dans la même case : le bouton garde sa largeur pendant l'envoi -->
                    <span class="bl"><span :class="saving && 'off'">Enregistrer</span><span :class="!saving && 'off'" aria-hidden="true">Enregistrement…</span></span>
                </button>
            </template>
        </DetailDialog>

        <!-- Saisie modifiée puis Échap, voile ou croix -->
        <ConfirmDialog v-model:open="asking" title="Abandonner les modifications ?" text="Les changements de cette fiche ne seront pas enregistrés." action="Abandonner" cancel="Continuer la saisie" danger @confirm="discard" />
        <UndoBar :text="saved" @close="saved = ''" />
    </AppLayout>
</template>

<style scoped>
.new-menu { position: relative; }
.new-menu .ui-pop.right { width: 160px; }
/* Tableau : largeurs fixes (colgroup), la colonne Fournisseur prend le reste ; sous 170 px pour elle (« Vantage Conseil » en retrait : 167 px), le tableau défile.
   Colonnes de chiffres : 4 px de moins (88 px) pour que la colonne Sources, mesurée et jamais réduite (deux lignes au plus), garde
   la place de la couleur de chaque source et que le tableau tienne à 1 440 px (retour du propriétaire, 02/12) ; ni Dernière
   ni À supprimer ne sont réduites (NO_SHRINK) */
.sup { --shrink: 4px; --name-w: 170px; table-layout: fixed; min-width: calc(var(--tw) - var(--ncol) * var(--shrink) + var(--name-w)); }
/* Libellés des companies en retrait (td.l.in du kit), pastille de couleur devant chaque nom */
.sup td.l .co { font-size: 13.5px; line-height: 19px; }
/* Nom et pastille sur une ligne, colonne figée comprise (téléphone) */
.sup td.l > div { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sup td.l.in { color: var(--tx); }
/* Company désactivée (affichée sur demande) : étiquette grise « désactivée » (celle de Marques) sous le nom, au x du nom (17 px =
   pastille + écart). À côté du nom, elle couperait les noms longs à 1 440 px (« Vant… ») ; dessous, nom et étiquette restent entiers */
.ui-tag.sm { flex: none; height: 16px; padding: 0 6px; margin-left: 6px; font-size: 11px; vertical-align: 1px; }
.sup td.l > .sub.off { padding-left: 17px; }
.sup td.l > .sub.off .ui-tag.sm { margin-left: 0; vertical-align: top; }
/* Case « Afficher les désactivées » dans les outils du bloc : à sa largeur, à côté de la recherche */
.off-opt { width: auto; flex: none; white-space: nowrap; }
.sup tbody tr.r-link td { vertical-align: top; }
/* Début de chaque groupe (provider, « Sans provider ») : le filet --line-2 du kit (celui de .r-week), pas un filet double */
.sup tbody tr.r-prov td, .sup tbody tr.r-plain td { box-shadow: 0 -1px 0 var(--line-2); }
/* Rangée provider : sous-total de ses companies, en retrait visuel (gris, graisse normale, jamais en rouge) ; son tarif est le sien */
.sup tr.r-prov td:not(.l):not(.rate) .v { font-weight: 400; }
.sup tr.r-prov td:not(.l):not(.rate):not(.zero) .v { color: var(--tx-2); }
/* « Sans provider » : intitulé de groupe écrit comme une rangée provider, sans chiffres ; libellé au x des noms des providers
   (17 px = pastille + écart) */
.sup tr.r-none td { vertical-align: top; }
.sup tr.r-none td.l .lbl { padding-left: 17px; }
/* Sources : noms complets sur deux lignes au plus (35 px : la hauteur de la valeur et de sa ligne dessous, rangée de 54 px) ;
   la largeur de la colonne est mesurée pour que chaque liste y tienne (srcColW). 1 px en haut : première ligne de base au
   niveau des chiffres de la rangée */
.ui-table .srcs, .sup td.l > .srcs { padding-top: 1px; font-size: 13px; line-height: 17px; white-space: normal; overflow: visible; }
/* Un nom de source et le carré de sa couleur (comme sur la page Sources) : jamais coupés l'un de l'autre. Dans la liste, le
   carré est à 5 px de son nom et chaque nom à 4 px de plus du suivant (après la virgule et l'espace) : chaque carré se lit
   avec le nom qu'il précède (largeurs comptées dans lineCount) */
.srcs .sn { white-space: nowrap; }
.srcs .sn .ui-sw { margin-right: 5px; }
.srcs .sn:not(:last-child) { margin-right: 4px; }
/* Survol d'une rangée : son groupe se repère (retour du propriétaire, 02/12). La rangée du provider prend le fond de survol
   (surcouche, comme .ui-table tbody tr:hover > td, valable sur les cases colorées et dans les deux thèmes) ; un filet d'accent
   de 2 px longe le groupe à gauche, sans coupure aux filets entre rangées (-1 px en bas). r-hov : survol tenu par l'état « survol » */
@media (hover: hover) {
    .sup tbody.g-hov > tr.r-prov > td, .sup tbody.g-hov > tr.r-none > td, .sup tr.r-hov > td { background-image: linear-gradient(var(--row-hover), var(--row-hover)); }
    /* La rangée sous le curseur : un cran de plus que les autres rangées du groupe (deux surcouches ; relecture nuit 2) */
    .sup tbody.g-hov > tr.r-link:hover > td, .sup tbody.g-hov > tr.r-hov > td { background-image: linear-gradient(var(--row-hover), var(--row-hover)), linear-gradient(var(--row-hover), var(--row-hover)); }
    .sup tbody.g-hov > tr > td:first-child::after { content: ''; position: absolute; top: 0; bottom: -1px; left: 0; width: 2px; background: var(--acc); pointer-events: none; }
}
/* Repère du filet : la première case (déjà sticky, donc positionnée, sous 900 px) */
@media (min-width: 901px) { .sup tbody td:first-child { position: relative; } }
/* Rangée provider : sous-total, en gris comme ses autres chiffres */
.sup tr.r-prov .srcs { color: var(--tx-2); }
/* Fiche */
.sheet { display: flex; flex-direction: column; gap: 22px; padding: 18px 20px 24px; box-sizing: border-box; }
/* Une seule largeur pour la fiche, en lecture comme en saisie (la fenêtre fit ne bouge pas au clic sur « Modifier ») */
.sheet { width: 880px; max-width: 100%; }
/* Chargement de la fiche : bloc du kit (marges de 20 px), sur la largeur de la fiche */
.dlg-sk { width: 840px; max-width: calc(100% - 40px); }
.backl { align-self: flex-start; margin: -6px 0 -10px -4px; padding: 0 4px; height: 24px; }
/* Comparaison d'un fait : passe à la ligne d'un bloc, jamais coupée au milieu ; l'espace qui la précède est hors du bloc */
.ui-facts .nw { display: inline-block; }
.ui-facts .ui-sw { margin-right: 7px; }
.ui-more.inl { margin-left: 12px; }
/* Lien dans un fait : sur la ligne de base de la valeur, taille du thème */
.ui-facts .ui-more.inl { vertical-align: baseline; }
.ui-tbox { display: block; }
.sheet .ui-table { --edge-x: 14px; }
.mini th { position: static; }
.ui-facts .src { display: inline; }
/* Ajout d'un autre provider : hors du bloc du dernier provider, sous le même filet que celui qui ouvre chaque bloc */
.add-more { padding-top: 14px; border-top: 1px solid var(--line); }
/* Liens d'une fiche : à droite du titre de la section qu'ils prolongent ; mêmes règles que CallReview (.ui-dlg-h4 .links) */
.ui-dlg-h4 .links { margin-left: auto; display: inline-flex; gap: 16px; }
.ui-dlg-h4 .links .ui-more { margin-left: 0; white-space: nowrap; }
/* Petits tableaux des fiches : largeurs fixes des colonnes de chiffres (colgroup, celles du tableau principal), le nom prend le
   reste ; au moins 150 px pour le nom, sinon le tableau défile dans son cadre (ScrollBox : fondu à droite) */
.mini { table-layout: fixed; min-width: calc(var(--mw) + 150px); }
.mini td.l { overflow: hidden; text-overflow: ellipsis; }
/* En-tête sur deux lignes : chaque morceau reste sur une ligne */
.hp { white-space: nowrap; }
/* Saisie */
.edit { display: flex; flex-direction: column; gap: 14px; }
.link-edit { display: flex; flex-direction: column; gap: 14px; padding-top: 14px; border-top: 1px solid var(--line); }
.row-ctl { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; width: 100%; }
.row-ctl > :first-child { flex: none; }
/* Ajout d'un provider : lien du kit (.ui-more), à la hauteur d'un champ */
.add { height: 30px; gap: 4px; }
/* Pied fixe (DetailDialog #foot) : rappel du raccourci à gauche, boutons à droite (le premier bouton pousse) */
.kbd { font-size: 12px; }
.push { margin-left: auto; }
/* Libellés superposés du bouton principal : largeur du plus long */
.bl { display: inline-grid; }
.bl > span { grid-area: 1 / 1; }
.bl > .off { visibility: hidden; }
/* Bouton qui ouvre un menu : chevron à droite */
.new-menu .chev { margin-left: 2px; color: var(--tx-3); }
/* Retraits plus serrés du kit sous 1 320 px (.dense : 5 px au lieu de 9) : les colonnes perdent autant */
@media (max-width: 1320px) { .sup { --shrink: 8px; --name-w: 160px; } }
@media (max-width: 900px) {
    .sheet { padding: 14px; }
    .kbd { display: none; }
    .ui-more.inl { display: flex; margin: 2px 0 0; }
    /* Liens de section : sous le titre, chacun entier (comme CallReview) */
    .ui-dlg-h4 { flex-wrap: wrap; }
    .ui-dlg-h4 .links { margin-left: 0; flex-basis: 100%; flex-wrap: wrap; row-gap: 6px; }
}
@media (max-width: 600px) {
    /* Nom d'une company sur deux lignes au plus dans la colonne figée (sa seconde ligne est libre), la seconde sous le nom et non sous la pastille (17 px = pastille + écart) */
    /* Interligne 17 px : deux lignes (34 px) tiennent dans la hauteur d'une cellule de chiffres (valeur + ligne dessous, 36 px) : rangée de 54 px comme les autres.
       Cellules sur la ligne de base : la première ligne du nom et les chiffres ont la même ligne de base malgré l'interligne */
    .sup tbody tr.r-link td { vertical-align: baseline; }
    .sup td.l.in > .co { line-height: 17px; white-space: normal; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; padding-left: 17px; text-indent: -17px; }
    /* Comparaison sur sa propre ligne, sans le point qui la sépare (jamais de « · » en tête de ligne) */
    .ui-facts .nw { display: block; }
    .ui-facts .nw .sep { display: none; }
}
</style>
