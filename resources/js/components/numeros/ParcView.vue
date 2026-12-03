<script setup>
/**
 * Vue Parc de la page Numéros : Assignés en ce moment (direct, retour du propriétaire du 01/12), À corriger (question 1, seulement
 * s'il y a des numéros à corriger), Numéros (questions 2 et 4), Par Provider · Company (question 3).
 */
import { computed, inject, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Columns3, Phone } from 'lucide-vue-next'
import FilterPills from '@/components/kit/FilterPills.vue'
import ListTable from '@/components/kit/ListTable.vue'
import ModelTable from '@/components/kit/ModelTable.vue'
import SearchField from '@/components/kit/SearchField.vue'
import SelectionBar from '@/components/kit/SelectionBar.vue'
import Notice from '@/components/kit/Notice.vue'
import LiveNumbers from '@/components/numeros/LiveNumbers.vue'
import { until } from '@/lib/marques'
import { hm as hdur } from '@/lib/format'
import { PF_CLS, PLATFORMS, deletedOn, dt, fmtNum, getJson, hm, issueCase, issueText, lastTip, nf, pct, qs, since, when } from '@/lib/numeros'
import EntityName from '@/components/kit/EntityName.vue'
import PcTags from '@/components/sources/PcTags.vue'
import { ent } from '@/lib/entityColor'

const { f, act, issues, reloadIssues, relaunch, now, tick, parcFilter, busy, parcFields, opt } = inject('numeros')

// ─── 1. À corriger ──────────────────────────────────────────────────────────
// « à l'instant » sous une minute (une précision à la seconde changerait sans cesse), puis « il y a 3 min »
const checkedAgo = computed(() => (!issues.at ? '' : now.value - new Date(issues.at).getTime() < 60000 ? "à l'instant" : `il y a ${since(issues.at, now.value)}`))
// Une ligne par numéro. Mise en page fixe (largeurs tenues au pixel, quelles que soient les données) : le Cas, réponse du bloc,
// vient juste après le numéro (visible sans défiler au téléphone) et prend toute la place restante ; il tient en entier à 1280 px
// pour tous les cas connus (texte d'origine en infobulle). Affiché à : la source et la fin de l'affichage, comme la liste
const issueCols = [
    // Même case que la liste : numéro puis bouton d'appel (revue N12, finition 3)
    { k: 'number', label: 'Numéro', l: true, w: '166px' },
    { k: 'case', label: 'Cas', l: true, tip: "Erreur du provider, ou numéro attribué routé ailleurs que là où il est attendu : notre serveur pour TelOn ou une cible « notre serveur », sinon Voxnode ; dernier routage il y a plus de 10 min. Même règle que la pastille du menu" },
    { k: 'since', label: 'Depuis', l: true, w: '92px', tip: "Depuis le dernier routage qui l'a laissé là, ou depuis l'erreur du provider ; date en infobulle" },
    { k: 'provider', label: 'Provider', l: true, gs: true, w: '135px', tip: 'Provider du numéro (company en infobulle)' },
    { k: 'source', label: 'Affiché à', l: true, w: '153px', tip: "Source à qui le numéro est affiché en ce moment, puis l'heure jusqu'à laquelle il lui est affiché ; les appels arrivent jusqu'à la fin réelle (infobulle)" },
    { k: 'last', label: 'Dernier routage', l: true, w: '170px', tip: 'Résultat et heure du dernier routage du numéro (motif et message en infobulle) ; clic : son détail' },
    // « Vérifier au RSVA » (numéro inconnu chez son provider) ou « Router » : une largeur commune, celle du plus long
    { k: 'go', label: '', raw: true, w: '158px' },
]
const routeOne = (r) => act.route({ ids: [r.id], rows: [r] })
// « Numéro inconnu chez le provider » : relancer le routage échouerait encore. L'action de la rangée vérifie (fiche, RSVA lancé) ;
// la suppression reste dans la fiche, une fois la vérification faite (revue N3, finition 3)
const unknown = (r) => !!r.issue?.unknown
const routable = computed(() => (issues.items ?? []).filter((r) => !unknown(r)))

// ─── 2. Numéros ─────────────────────────────────────────────────────────────
const list = reactive({ rows: null, pager: null, parc: 0, busy: false, error: '' })
const sort = ref({ k: 'number', dir: 'asc' })
const page = ref(1)
const perPage = ref(50)
const selected = ref([])
const allOfFilter = ref(false)
const filtered = computed(() => Object.entries(parcFilter.value).some(([k, v]) => v && k !== 'state'))
async function load() {
    list.busy = true
    try {
        const r = await getJson(`/data/phonenumbers?${qs({ ...parcFilter.value, sort: sort.value.k, dir: sort.value.dir, page: page.value, per_page: perPage.value })}`)
        Object.assign(list, { rows: r.items, pager: { page: r.page, last_page: r.last_page, total: r.total, per_page: r.per_page }, parc: r.parc, error: '' })
    } catch (e) {
        list.error = e.message
    } finally {
        list.busy = false
    }
}
// Un filtre change : page 1, sélection vidée (elle ne correspond plus à ce qu'on voit)
watch(tick, () => {
    page.value = 1
    selected.value = []
    allOfFilter.value = false
    load()
})
watch([sort, perPage], () => ((page.value = 1), load()))
watch(page, load)
watch(selected, (v) => !v.length && (allOfFilter.value = false))

// Colonnes facultatives (dans l'adresse) ; « Supprimé le » d'office quand on regarde des supprimés
const EXTRA = [['dedicated', 'Source dédiée'], ['total', 'Assignations depuis la création'], ['calls', 'Appels et durée'], ['created', 'Ajouté le']]
const colsOpen = ref(false)
const has = (k) => f.cols.includes(k)
const parcExtra = computed(() => EXTRA.filter(([k]) => has(k)).length)
const toggleCol = (k) => (f.cols = has(k) ? f.cols.filter((x) => x !== k) : [...f.cols, k])
const onDoc = (e) => !e.target.closest('.cols') && (colsOpen.value = false)
onMounted(() => {
    document.addEventListener('mousedown', onDoc)
    load()
    loadSplit()
})
onBeforeUnmount(() => document.removeEventListener('mousedown', onDoc))
const showDeleted = computed(() => f.state.length > 0)
// Une ligne par numéro : les mentions (supprimé, pas encore déclaré, fin d'affichage) suivent la valeur, en gris
const cols = computed(() => [
    // Case + numéro (102 px, chiffres tabulaires) + bouton d'appel (4 + 26 px) : 191 px à 1440 (retraits 20 / 14), jamais coupé
    { k: 'number', label: 'Numéro', l: true, sort: 'number', dir0: 'asc', w: '191px' },
    // Le couple, comme dans Par Provider · Company ; tri par provider puis company (filtre Provider pour un seul provider).
    // Largeurs réduites pour que la vue par défaut (Appels et durée cochés) tienne à 1 440 sans rien couper : « EvenMedia ·
    // Vantage Conseil » (le plus long couple), « Franck 2 · 23:59 », « Notre serveur · à corriger », Dernier routage 173 px
    // au moins (relecture nuit 2)
    { k: 'pair', label: 'Provider · Company', l: true, sort: 'company', dir0: 'asc', w: '196px' },
    ...(has('dedicated') ? [{ k: 'dedicated', label: 'Source dédiée', l: true, w: '120px', tip: 'Numéro réservé à cette source' }] : []),
    { k: 'source', label: 'Affiché à', l: true, sort: 'assigned', w: '142px', tip: "Source à qui le numéro est affiché en ce moment, puis l'heure jusqu'à laquelle il lui est affiché ; les appels arrivent jusqu'à la fin réelle (infobulle)" },
    { k: 'pf', label: 'Plateforme', l: true, w: '176px', tip: "Où le numéro est routé en ce moment (adresse en infobulle) ; en rouge : routé ailleurs que là où il est attendu" },
    { k: 'assign_30', label: 'Assignations 30 j', sort: 'assign_30', w: '132px', tip: 'Affichages commencés ces 30 derniers jours' },
    ...(has('total') ? [{ k: 'total_assignments', label: 'Depuis la création', sort: 'total', w: '140px', tip: 'Assignations depuis la création du numéro' }] : []),
    // Compteurs du numéro (total_calls, total_duration), comme l'ancienne page (décision du propriétaire, 01/12)
    ...(has('calls') ? [
        { k: 'calls', label: 'Appels', sort: 'calls', w: '80px', tip: 'Appels reçus par le numéro (compteur du numéro)', cellCls: (r) => !r.total_calls && 'zero' },
        { k: 'calls_dur', label: 'Durée', sort: 'calls_dur', w: '84px', tip: 'Durée totale des appels reçus par le numéro (compteur du numéro)', cellCls: (r) => !r.total_duration && 'zero' },
    ] : []),
    // Seule colonne sans largeur : elle prend le reste (mise en page fixe, les colonnes ne bougent pas avec les données)
    { k: 'last', label: 'Dernier routage', l: true, sort: 'routed', tip: "Heure du dernier routage ; « Échec » en rouge s'il a échoué (motif et message en infobulle) ; clic sur la ligne : la fiche" },
    ...(has('created') ? [{ k: 'created', label: 'Ajouté le', sort: 'created', w: '130px' }] : []),
    ...(showDeleted.value ? [{ k: 'deleted', label: 'Supprimé le', sort: 'deleted', w: '130px' }] : []),
])
// « · à corriger » en rouge sur la plateforme seulement quand c'est elle qui est en cause (routé ailleurs que là où il est attendu) ;
// une erreur du provider est signalée par « Échec » dans Dernier routage, la plateforme restant juste
const pfFault = (r) => !!issueCase(r.issue, r.provider)?.pf
// Erreur du provider : la marque « à corriger » va dans Dernier routage (« Échec · à corriger »), la plateforme restant juste ;
// ainsi chaque numéro compté dans À corriger porte une marque dans la liste (revue O2, finition 3)
const lastFault = (r) => !!r.issue && !pfFault(r)
// Largeur minimale de la liste : les colonnes de base (837 px) et Dernier routage (173 px : « Échec · 29 nov. 23:31 » en entier) ;
// les colonnes ajoutées l'élargissent. Vue par défaut (Appels et durée) : 1 174 px, elle tient dans la carte à 1 440 (1 176 px)
const listMin = computed(() => `${837 + 173 + cols.value.filter((c) => ['dedicated', 'total_assignments', 'calls', 'calls_dur', 'created', 'deleted'].includes(c.k)).reduce((s, c) => s + parseInt(c.w), 0)}px`)
const pfTip = (r) => [r.platform?.current === 'free' ? 'scr.sip.twilio.com' : '', pfFault(r) ? `À corriger : ${issueText(r.issue, r.provider)}` : '', r.platform?.switching_to ? `bascule vers ${PLATFORMS[r.platform.switching_to]}` : ''].filter(Boolean).join(' · ') || null
// Mention après le numéro (une seule, la plus importante) ; « Supprimé » n'est pas répété quand la colonne Supprimé le est là
const numNote = (r) => (r.deleted_at && !showDeleted.value ? deletedOn(r.deleted_at) : r.will_be_deleted ? `sera supprimé à ${hm(r.real_end)}` : !r.sip_registered && !r.deleted_at ? 'pas encore sur Voxwide' : '')
const numTip = (r) => (r.will_be_deleted ? "Supprimé à la fin de ses appels (fin réelle) ; Annuler ou Supprimer maintenant : dans sa fiche" : !r.sip_registered && !r.deleted_at ? 'Pas encore déclaré chez Voxwide : obligatoire pour être attribué ; fait toutes les 5 min pour les numéros neufs ou réactivés' : null)
const enterSearch = () => {
    // Entrée : un seul numéro trouvé → sa fiche
    if (list.rows?.length === 1 && list.pager?.total === 1) act.openSheet(list.rows[0].id)
}
const selRows = computed(() => (list.rows ?? []).filter((r) => selected.value.includes(r.id)))
const target = computed(() => (allOfFilter.value ? { filter: parcFilter.value, count: list.pager.total } : { ids: selected.value, rows: selRows.value, done: () => (selected.value = []) }))
const selCount = computed(() => (allOfFilter.value ? list.pager?.total ?? 0 : selected.value.length))
const pageAll = computed(() => list.rows?.length && list.rows.every((r) => selected.value.includes(r.id)))
const onlyDeleted = computed(() => f.state[0] === 'deleted')
const rsvaSel = () => {
    sessionStorage.setItem('rsva-ids', JSON.stringify(allOfFilter.value ? null : selected.value))
    f.vue = 'rsva'
}

// ─── 3. Par Provider · Company (ignore les filtres : vue d'ensemble du parc) ───────────
const split = reactive({ rows: null, peakAll: 0, error: '' })
async function loadSplit() {
    split.error = ''
    try {
        const r = await getJson('/data/phonenumbers/breakdown')
        split.rows = r.rows
        split.peakAll = r.peak_all
    } catch (e) {
        split.error = e.message
    }
}
const splitT = computed(() => {
    const rows = split.rows ?? []
    const anyDed = rows.some((r) => r.dedicated)
    const sum = (k) => rows.reduce((s, r) => s + r[k], 0)
    const PEAK_TIP = 'Le plus grand nombre de numéros du couple affichés au même moment ces 30 derniers jours'
    const cells = (r, total) => [
        { v: nf(r.numbers) },
        { v: nf(r.displayed), c: r.displayed ? pct(r.displayed, r.numbers) : '' },
        ...(anyDed ? [{ v: nf(r.dedicated) }] : []),
        { v: nf(r.assign) },
        { v: nf(r.peak), tip: total ? "Tout le parc : le plus grand nombre de numéros affichés au même moment ces 30 derniers jours (ce n'est pas la somme des couples)" : PEAK_TIP },
        { v: nf(r.idle), c: r.idle ? pct(r.idle, r.numbers) : '', key: total ? null : `${r.company_id}-${r.provider_id}`, tip: total ? null : 'Voir ces numéros dans la liste' },
        { v: nf(r.calls) },
        { v: nf(r.no_call), c: r.no_call ? pct(r.no_call, r.numbers) : '' },
    ]
    return {
        first: 'Provider · Company',
        cls: 'split',
        // Deux groupes titrés (comme le Dashboard) : maintenant, puis les 30 derniers jours ; le moment est dans le titre du
        // groupe, pas répété dans chaque en-tête (ni « Parc », nom de l'onglet ouvert, P3). Colonne des libellés à la largeur du plus
        // long couple (« Vantage Conseil · EvenMedia », 186 px + retraits 20 / 14), « Maximum simultané » à la sienne (120 px + 30),
        // les autres colonnes de chiffres se partagent le reste à parts égales (134 px à 1440 : « Sans assignation » 101 + 30 y tient ;
        // 110 à 1280 : « Assignations » 77 + 30 y tient, « Sans assignation » passe à la ligne) (revues D4, N7, finition 3)
        lw: '222px',
        groups: [{ label: 'Maintenant', span: anyDed ? 3 : 2 }, { label: '30 derniers jours', span: 5, gs: true }],
        cols: [
            { label: 'Numéros', tip: 'Numéros actifs du couple' },
            { label: 'Affichés', tip: 'Numéros affichés à une source en ce moment ; dessous, la part des numéros du couple' },
            ...(anyDed ? [{ label: 'Avec source\ndédiée', tip: 'Numéros réservés à une seule source' }] : []),
            { label: 'Assignations', cls: 'gs', tip: 'Affichages commencés ces 30 derniers jours' },
            { label: 'Maximum simultané', w: '152px', tip: `${PEAK_TIP} ; Total : sur tout le parc, pas une somme` },
            { label: 'Sans\nassignation', tip: "Numéros qui n'ont été affichés à aucune source ces 30 derniers jours ; dessous, la part des numéros du couple ; clic : la liste" },
            { label: 'Appels', tip: 'Appels reçus ces 30 derniers jours sur les numéros du couple (hors tests), par le numéro appelé' },
            { label: 'Sans appel', tip: "Numéros qui n'ont reçu aucun appel ces 30 derniers jours ; dessous, la part des numéros du couple" },
        ],
        rows: [
            { key: 'total', cls: 'r-total', label: 'Total', strong: true, cells: cells({ numbers: sum('numbers'), displayed: sum('displayed'), dedicated: sum('dedicated'), assign: sum('assign'), peak: split.peakAll, idle: sum('idle'), calls: sum('calls'), no_call: sum('no_call') }, true) },
            ...rows.map((r) => ({ key: `${r.company_id}-${r.provider_id}`, label: `${r.provider ?? '—'} · ${r.company ?? '—'}`, pc: { company: r.company, provider: r.provider }, ltip: `${r.provider ?? '—'} · ${r.company ?? '—'} · clic : ses numéros dans la liste`, link: r, cells: cells(r) })),
        ],
    }
})
// Chargement : le même tableau (en-têtes, groupes, hauteurs de rangées), une barre par case ; rien ne bouge à l'arrivée des chiffres
const splitSk = computed(() => ({
    ...splitT.value,
    cls: 'split',
    rows: Array.from({ length: 5 }, (_, i) => ({ key: `sk${i}`, cls: i ? 'r-plain' : 'r-total', label: '', lcls: 'skc', cells: splitT.value.cols.map(() => ({ v: '', c: '\u00a0', cls: 'skc' })) })),
}))
function pickPair(r) {
    f.company_id = [r.company_id]
    f.provider_id = [r.provider_id]
    document.querySelector('[data-list]')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}
function pickIdle(key) {
    const r = split.rows.find((x) => `${x.company_id}-${x.provider_id}` === key)
    f.activity = ['idle30']
    pickPair(r)
}

// ─── États pour les captures et les contrôles (ui:shots, ui:check), hors production : rien n'est écrit en base ─────
// À corriger rempli avec les pires cas connus (textes les plus longs), sur de vrais numéros de la liste, montrés dans le
// même état dans la liste (revue r4) ; sélections, menu Colonnes, recherche vide, filtres, chargement, erreur.
const UI = {}
const liveEl = ref(null)
if (import.meta.env.DEV) {
    const ready = () => until(() => list.rows && !list.busy && issues.items && split.rows, 15000)
    // Heures simulées sur la minute pleine : la même heure partout (À corriger, liste, fiche), d'une capture à l'autre
    const t0 = () => Math.floor(Date.now() / 60000) * 60000
    let T = t0()
    const ago = (m) => new Date(T - m * 60000).toISOString()
    // Lignes et Répartition telles que lues en base, avant tout état simulé (un état peut en appeler un autre)
    const orig = new Map()
    let splitOrig = null
    let peakOrig = 0
    const fill = () => {
        T = t0()
        for (const x of list.rows) if (!orig.has(x.id)) orig.set(x.id, x)
        if (!splitOrig) (splitOrig = split.rows.map((r) => ({ ...r }))), (peakOrig = split.peakAll)
        const rows = list.rows.map((x) => orig.get(x.id))
        const pick = (pred, not) => rows.find((x) => pred(x) && !not.includes(x)) ?? rows.find((x) => !not.includes(x))
        const out = []
        const mk = (x, o) => out.push({ ...x, ...o })
        const used = () => out.map((o) => rows.find((r) => r.id === o.id))
        const tel = pick((x) => x.provider === 'TelOn', [])
        mk(tel, { source: 'Mehdi 2', assigned_at: ago(160), display_end: ago(-12), real_end: ago(-62), platform: { current: 'voxnode', switching_to: null }, issue: { case: 'wrong', since: ago(134), current: 'voxnode', expected: 'selfhosted', unknown: false }, last_log: { id: tel.last_log?.id ?? 1, at: ago(134), reason: 'reactivation', ok: true } })
        const v = pick((x) => x.company === 'Vantage Conseil', used())
        mk(v, { source: 'Franck 2', assigned_at: ago(30), display_end: ago(-5), real_end: ago(-55), platform: { current: 'free', switching_to: null }, issue: { case: 'wrong', since: ago(17), current: 'free', expected: 'voxnode', unknown: false }, last_log: { id: v.last_log?.id ?? 2, at: ago(17), reason: 'assignment', ok: false, message: 'cURL error 28: Operation timed out after 10001 milliseconds', cause: 'Pas de réponse en 10 s' } })
        const w = pick((x) => x.company === 'Vantage Conseil', used())
        // « X au lieu de Y » : un numéro attribué (fin réelle à venir) ; « Depuis » = heure du dernier routage qui l'a laissé là
        mk(w, { source: 'Franck 2', assigned_at: ago(40), display_end: ago(-5), real_end: ago(-55), platform: { current: 'unknown', switching_to: null }, issue: { case: 'wrong', since: ago(25), current: 'unknown', expected: 'selfhosted', unknown: false }, last_log: { id: w.last_log?.id ?? 3, at: ago(25), reason: 'failover', ok: true } })
        const e = pick((x) => x.provider === 'EvenMedia', used())
        mk(e, { source: null, assigned_at: null, platform: { current: 'free', switching_to: null }, issue: { case: 'error', since: ago(60 * 26), message: 'Phonenumber does not exist', cause: 'Numéro inconnu chez le provider', unknown: true }, last_log: { id: e.last_log?.id ?? 4, at: ago(60 * 26), reason: 'expiry', ok: false, message: 'Phonenumber does not exist', cause: 'Numéro inconnu chez le provider' } })
        const c = pick((x) => x.provider === 'TelOn', used())
        // Vrais messages de la base : l'API de TelOn, ou celle d'EvenMedia (adresse IP)
        const m7 = c.provider === 'TelOn' ? 'cURL error 7: Failed to connect to api-routage.tel-on.fr port 443 after 3 ms: Could not connect to server' : 'connect EHOSTUNREACH 146.190.179.247:443'
        mk(c, { source: null, assigned_at: null, issue: { case: 'error', since: ago(48), message: m7, cause: 'Connexion impossible au provider', unknown: false }, last_log: { id: c.last_log?.id ?? 5, at: ago(48), reason: 'reconciliation', ok: false, message: m7, cause: 'Connexion impossible au provider' } })
        // Les mêmes faits partout : un numéro affiché a au moins une assignation sur 30 jours (celle en cours) ; Répartition compte
        // les affichés simulés (et les numéros qui ne le sont plus), les assignations et le maximum simultané qui vont avec
        const sp = splitOrig.map((r) => ({ ...r }))
        for (const o of out) {
            const x = orig.get(o.id)
            const p = sp.find((r) => r.company_id === x.company_id && r.provider_id === x.provider_id)
            const newly = o.source && (!x.source || x.assigned_at !== o.assigned_at)
            if (newly) {
                Object.assign(o, { assign_30: (x.assign_30 ?? 0) + 1, total_assignments: (x.total_assignments ?? 0) + 1 })
                if (p) Object.assign(p, { assign: p.assign + 1, idle: p.idle - (x.assign_30 ? 0 : 1) })
            }
            if (p && !!o.source !== !!x.source) p.displayed += o.source ? 1 : -1
        }
        // Maximum simultané : au moins les affichés de maintenant (les 30 derniers jours comprennent ce moment)
        for (const r of sp) r.peak = Math.max(r.peak, r.displayed)
        split.peakAll = Math.max(peakOrig, sp.reduce((t, r) => t + r.displayed, 0))
        split.rows = sp
        issues.items = out
        issues.at = new Date().toISOString()
        list.rows = rows.map((x) => out.find((o) => o.id === x.id) ?? x)
        return out
    }
    // Vue de base : tous les états ; supprimés ou « À corriger » filtrés : ceux de la liste seulement (le reste est le même)
    const base = !f.state.length && !f.routing.length
    Object.assign(UI, {
        'a-corriger': async () => (await ready(), fill()),
        // Relances : en attente, réussie (ligne estompée), en échec
        'a-corriger-relances': async () => {
            await ready()
            const out = fill()
            relaunch[out[0].id] = { at: ago(0.3), state: 'wait', log: null }
            relaunch[out[1].id] = { at: ago(1), state: 'fail', log: { message: 'cURL error 28: Operation timed out' } }
            relaunch[out[4].id] = { at: ago(2), state: 'ok', log: null }
        },
        'a-corriger-vide': async () => (await ready(), (issues.items = [])),
        'a-corriger-erreur': async () => (await ready(), Object.assign(issues, { items: null, error: 'HTTP 500' })),
        selection: async () => (await ready(), (selected.value = list.rows.slice(0, 3).map((r) => r.id))),
        'selection-page': async () => (await ready(), (selected.value = list.rows.map((r) => r.id))),
        'selection-filtre': async () => {
            await ready()
            selected.value = list.rows.map((r) => r.id)
            allOfFilter.value = true
        },
        'selection-en-cours': async () => {
            await ready()
            selected.value = list.rows.slice(0, 3).map((r) => r.id)
            busy.value = 'Routage de 3 numéros…'
        },
        colonnes: async () => (await ready(), (colsOpen.value = true)),
        filtres: async () => {
            await ready()
            f.company_id = [list.rows[0].company_id ?? opt.companies[0].value]
            f.platform = ['voxnode', 'selfhosted']
            await new Promise((r) => setTimeout(r, 400))
            await ready()
        },
        // Numéros juste ajoutés ou réactivés, pas encore déclarés chez Voxwide : la mention sous le numéro (rien n'est écrit en base)
        'non-declares': async () => {
            await ready()
            list.rows = list.rows.map((x, i) => (i < 3 ? { ...x, sip_registered: false } : x))
        },
        'recherche-vide': async () => {
            await ready()
            f.q = '99999999'
            await new Promise((r) => setTimeout(r, 400))
            await ready()
        },
        chargement: async () => {
            await ready()
            await liveEl.value.uiStates['direct-chargement']()
            Object.assign(issues, { items: null, error: '' })
            Object.assign(list, { rows: null, pager: null })
            split.rows = null
        },
        erreur: async () => {
            await ready()
            await liveEl.value.uiStates['direct-erreur']()
            Object.assign(issues, { items: null, error: 'HTTP 500' })
            Object.assign(list, { rows: null, pager: null, error: 'HTTP 500' })
            Object.assign(split, { rows: null, error: 'HTTP 500' })
        },
    })
    if (!base) for (const k of Object.keys(UI)) if (!['selection', 'selection-page', 'recherche-vide', 'chargement', 'erreur'].includes(k)) delete UI[k]
    if (base) Object.assign(UI, {
        // Assignés en ce moment (la copie locale n'en a aucun : rangées simulées, LiveNumbers)
        ...Object.fromEntries(['direct-vide', 'direct-lignes', 'direct-a-corriger', 'direct-non-actualise'].map((k) => [k, () => liveEl.value.uiStates[k]()])),
        // Fenêtre Modifier sur la sélection (rien n'est enregistré)
        modifier: async () => {
            await ready()
            selected.value = list.rows.slice(0, 3).map((r) => r.id)
            act.edit(target.value)
            await until(() => document.querySelector('[role=dialog]'))
        },
        // Confirmation de Router avec un numéro inconnu chez son provider (il n'est pas routé)
        'confirmation-router': async () => {
            await ready()
            const out = fill()
            act.route({ ids: out.map((r) => r.id), rows: out })
            await until(() => document.querySelector('[role=alertdialog]'))
        },
        'confirmation-supprimer': async () => {
            await ready()
            const out = fill()
            act.del({ ids: out.map((r) => r.id), rows: out })
            await until(() => document.querySelector('[role=alertdialog]'))
        },
    })
}
defineExpose({ uiStates: UI })
</script>

<template>
    <!-- ═══ 0. Assignés en ce moment (direct) ═══ -->
    <LiveNumbers ref="liveEl" />

    <!-- ═══ 1. À corriger : seulement s'il y a des numéros à corriger (le cas normal est zéro, retour du propriétaire du 01/12),
         ou si la vérification échoue (une panne ne doit pas passer pour « rien à corriger ») ; relu toutes les 60 s par la page ═══ -->
    <section v-if="issues.items?.length || issues.error" class="ui-block">
        <div class="ui-sec">
            <h2 class="ui-h2">À corriger</h2>
            <span v-if="issues.items?.length" class="ui-sec-sub">{{ nf(issues.items.length) }} numéro{{ issues.items.length > 1 ? 's' : '' }} · vérifié {{ checkedAgo }}</span>
            <div v-if="routable.length > 1" class="ui-sec-tools">
                <button type="button" class="ui-btn" :title="routable.length < issues.items.length ? 'Sauf les numéros inconnus chez leur provider : un nouveau routage échouerait encore' : null" @click="act.route({ ids: routable.map((r) => r.id), rows: routable })">Router les {{ nf(routable.length) }}</button>
            </div>
        </div>
        <Notice v-if="issues.error" tone="error" :text="issues.items ? 'Impossible de mettre à jour les numéros à corriger.' : 'Impossible de charger les numéros à corriger.'" action="Réessayer" :closable="false" :title="`Réponse du serveur : ${issues.error}`" @act="reloadIssues" />
        <div v-if="issues.items?.length" class="ui-card lfix issues">
            <ListTable :cols="issueCols" :rows="issues.items" link :row-cls="(r) => relaunch[r.id]?.state === 'ok' && 'gone'" @row="(r) => act.openSheet(r.id)">
                <template #c-number="{ r }"><div class="v numc"><span class="num">{{ fmtNum(r.number) }}</span><button v-if="act.softphone.value" type="button" class="ui-btn icon sm" :title="`Appeler ${fmtNum(r.number)} avec le softphone`" :aria-label="`Appeler ${fmtNum(r.number)}`" @click.stop="act.call(r.number)"><Phone :size="13" :stroke-width="2" /></button></div></template>
                <template #c-since="{ r }"><div class="v" :title="dt(r.issue.since)">{{ since(r.issue.since, now) }}</div></template>
                <template #c-case="{ r }"><div class="v clip" :title="issueCase(r.issue, r.provider).tip">{{ issueCase(r.issue, r.provider).text }}<span v-if="issueCase(r.issue, r.provider).note" class="ui-muted"> · {{ issueCase(r.issue, r.provider).note }}</span></div></template>
                <template #c-provider="{ r }"><div class="v clip" :title="`${r.provider ?? '—'} · ${r.company ?? '—'}`"><EntityName kind="provider" :name="r.provider" /></div></template>
                <template #c-source="{ r }">
                    <div v-if="r.source" class="v clip" :title="`${r.source} jusqu'à ${dt(r.display_end)} · fin réelle ${dt(r.real_end)} (les appels arrivent jusque-là)`"><EntityName kind="source" :name="r.source" /><span class="ui-muted"> · {{ hm(r.display_end) }}</span></div>
                    <div v-else class="v">—</div>
                </template>
                <template #c-last="{ r }">
                    <div v-if="relaunch[r.id]?.state === 'wait'" class="v ui-muted">relancé à {{ hm(relaunch[r.id].at) }}…</div>
                    <div v-else-if="relaunch[r.id]?.state === 'fail'" class="v ui-neg" :title="relaunch[r.id].log?.message">Échec de la relance</div>
                    <div v-else-if="relaunch[r.id]?.state === 'ok'" class="v">Relance réussie</div>
                    <div v-else-if="r.last_log" class="v"><button type="button" class="cellb" :class="!r.last_log.ok && 'ui-neg'" :title="lastTip(r.last_log)" @click.stop="act.openRouting(r.last_log.id)">{{ r.last_log.ok ? '' : 'Échec · ' }}{{ when(r.last_log.at) }}</button></div>
                    <div v-else class="v">—</div>
                </template>
                <template #c-go="{ r }"><button v-if="unknown(r)" type="button" class="ui-btn sm go" title="Ouvre la fiche et lance la vérification : à qui le numéro appartient officiellement" @click.stop="act.verify(r.id)">Vérifier au RSVA</button><button v-else type="button" class="ui-btn sm go" :disabled="relaunch[r.id]?.state === 'wait'" @click.stop="routeOne(r)">Router</button></template>
            </ListTable>
        </div>
    </section>

    <!-- ═══ 2. Numéros ═══ -->
    <section class="ui-block" data-list>
        <div class="ui-sec">
            <h2 class="ui-h2">Tous les numéros</h2>
            <span v-if="list.pager" class="ui-sec-sub">{{ filtered ? `${nf(list.pager.total)} sur ${nf(list.parc)} avec ces filtres` : `${nf(list.pager.total)} ${onlyDeleted ? 'supprimés' : f.state[0] === 'all' ? 'actifs et supprimés' : 'actifs'}` }}</span>
            <div class="ui-sec-tools">
                <SearchField v-model="f.q" data-search placeholder="Numéro" kbd="/" label="Chercher un numéro, en entier ou en partie" @enter="enterSearch" />
                <div class="cols">
                    <button type="button" class="ui-btn" :aria-expanded="colsOpen" @click="colsOpen = !colsOpen"><Columns3 :size="14" :stroke-width="2" />Colonnes<span v-if="parcExtra" class="ui-cnt">{{ parcExtra }}</span></button>
                    <div v-if="colsOpen" class="ui-pop right">
                        <div class="ui-pop-l">
                            <label v-for="[k, l] in EXTRA" :key="k" class="ui-opt"><input type="checkbox" :checked="has(k)" @change="toggleCol(k)" /><span>{{ l }}</span></label>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <FilterPills :filters="f" :fields="parcFields" :options="opt" :duration="false" />
        <!-- Erreur : le message et Réessayer seuls, sans carte ni pied (comme Appels) -->
        <Notice v-if="list.error" tone="error" text="Impossible de charger les numéros." action="Réessayer" :busy="list.busy" :closable="false" :title="`Réponse du serveur : ${list.error}`" @act="load" />
        <div v-else class="ui-card lfix plist" :style="{ '--list-min': listMin }" data-shot="sheet" data-shot-click="tbody tr.r-link >> nth=0">
            <ListTable
                v-model:selected="selected"
                v-model:sort="sort"
                :cols="cols"
                :rows="list.rows"
                :pager="list.pager"
                :busy="list.busy"
                selectable
                link
                :empty="f.q ? `Aucun numéro ne contient « ${f.q} » avec ces filtres.` : 'Aucun numéro avec ces filtres.'"
                @row="(r) => act.openSheet(r.id)"
                @page="(p) => (page = p)"
                @per-page="(n) => (perPage = n)"
            >
                <template #c-number="{ r }">
                    <div class="v numc"><span class="num">{{ fmtNum(r.number) }}</span><button v-if="act.softphone.value && !r.deleted_at" type="button" class="ui-btn icon sm" :title="`Appeler ${fmtNum(r.number)} avec le softphone`" :aria-label="`Appeler ${fmtNum(r.number)}`" @click.stop="act.call(r.number)"><Phone :size="13" :stroke-width="2" /></button></div><div v-if="numNote(r)" class="d numn" :title="numTip(r)">{{ numNote(r) }}</div>
                </template>
                <template #c-pair="{ r }"><div class="v clip" :title="`${r.provider ?? '—'} · ${r.company ?? '—'}`"><PcTags :p="{ company: ent('company', r.company), provider: ent('provider', r.provider) }" /></div></template>
                <template #c-source="{ r }">
                    <div v-if="r.source" class="v clip" :title="`${r.source} jusqu'à ${dt(r.display_end)} · fin réelle ${dt(r.real_end)} (les appels arrivent jusque-là)`"><EntityName kind="source" :name="r.source" /><span class="ui-muted"> · {{ hm(r.display_end) }}</span></div>
                    <div v-else class="v">—</div>
                </template>
                <template #c-pf="{ r }">
                    <div class="v clip" :class="pfFault(r) && 'ui-neg'" :title="pfTip(r)"><i v-if="PF_CLS[r.platform.current]" class="ui-pf" :class="PF_CLS[r.platform.current]" />{{ PLATFORMS[r.platform.current] }}<template v-if="pfFault(r)"> · à corriger</template><span v-else-if="r.platform.switching_to" class="ui-muted"> · bascule</span></div>
                </template>
                <template #c-dedicated="{ r }"><div class="v">{{ r.dedicated ?? '—' }}</div></template>
                <template #c-last="{ r }">
                    <div v-if="lastFault(r)" class="v clip ui-neg" :title="[`À corriger : ${issueText(r.issue, r.provider)}`, r.last_log ? `${r.last_log.ok ? 'dernier routage' : 'échec'} ${dt(r.last_log.at)}` : '', lastTip(r.last_log)].filter(Boolean).join(' · ')">{{ r.last_log && r.last_log.ok ? '' : 'Échec · ' }}à corriger</div>
                    <div v-else-if="r.last_log" class="v clip" :class="!r.last_log.ok && 'ui-neg'" :title="lastTip(r.last_log)">{{ r.last_log.ok ? '' : 'Échec · ' }}{{ when(r.last_log.at) }}</div>
                    <div v-else class="v">{{ when(r.last_routed_at) }}</div>
                </template>
                <template #c-calls="{ r }"><div class="v">{{ nf(r.total_calls) }}</div></template>
                <template #c-calls_dur="{ r }"><div class="v">{{ hdur(r.total_duration) }}</div></template>
                <template #c-created="{ r }"><div class="v">{{ r.created_at ? dt(r.created_at) : '—' }}</div></template>
                <template #c-deleted="{ r }"><div class="v">{{ r.deleted_at ? dt(r.deleted_at) : '—' }}</div></template>
            </ListTable>
        </div>
        <!-- Page entière cochée : « Sélectionner les N du filtre » dans la barre (rien ne s'insère au-dessus de la liste, rien ne bouge au clic) -->
        <SelectionBar :count="selCount" :label="`${nf(selCount)} numéro${selCount > 1 ? 's' : ''} sélectionné${selCount > 1 ? 's' : ''}`" :busy="busy" @clear="(selected = []), (allOfFilter = false)">
            <button v-if="pageAll && !allOfFilter && list.pager?.total > list.rows.length" type="button" class="ui-lnk all-f" @click="allOfFilter = true">Sélectionner les {{ nf(list.pager.total) }} du filtre</button>
            <button v-if="onlyDeleted" type="button" class="ui-btn" @click="act.restore(target)">Restaurer</button>
            <template v-else>
                <button type="button" class="ui-btn" @click="act.route(target)">Router</button>
                <button type="button" class="ui-btn" @click="act.edit(target)">Modifier</button>
                <button type="button" class="ui-btn" @click="rsvaSel">Vérifier au RSVA</button>
                <button type="button" class="ui-btn danger" @click="act.del(target)">Supprimer</button>
            </template>
        </SelectionBar>
    </section>

    <!-- ═══ 3. Par Provider · Company (pas « Répartition » : c'est le mot de la répartition d'une source) ═══ -->
    <section class="ui-block" id="par-provider-company">
        <div class="ui-sec">
            <h2 class="ui-h2">Par Provider · Company</h2>
        </div>
        <Notice v-if="split.error" tone="error" text="Impossible de charger les numéros par Provider · Company." action="Réessayer" :closable="false" :title="`Réponse du serveur : ${split.error}`" @act="loadSplit" />
        <div v-else-if="!split.rows" class="ui-card split-sk" aria-busy="true"><ModelTable :t="splitSk" /></div>
        <div v-else class="ui-card"><ModelTable :t="splitT" @row="pickPair" @cell="pickIdle" /></div>
    </section>
</template>

<style scoped>
.num { white-space: nowrap; font-variant-numeric: tabular-nums; }
/* Case Numéro (liste et À corriger) : le numéro et le bouton d'appel ne sont jamais coupés ; seule la mention qui suit
   (« · supprimé le … ») l'est */
.lfix :deep(td .v.numc) { display: flex; align-items: baseline; gap: 4px; overflow: visible; }
.numc .num { flex: none; }
.numc .ui-btn { flex: none; align-self: flex-start; margin: -4px 0 -3px; }
/* Mention sous le numéro (pas encore déclaré, sera supprimé, supprimé le…) : seconde ligne, jamais coupée ni masquée par la largeur */
.numn { color: var(--tx-3); }
/* Heure du dernier routage d'À corriger : valeur de la case qui ouvre le routage (couleur de la case, accent au survol) */
.cellb { display: block; max-width: 100%; padding: 0; border: 0; background: transparent; color: var(--tx); font: inherit; line-height: 19px; text-align: left; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; cursor: pointer; }
.cellb:hover { color: var(--acc); }
.cellb.ui-neg, .cellb.ui-neg:hover { color: var(--neg); }
.clip { overflow: hidden; text-overflow: ellipsis; }
/* Mise en page fixe : les largeurs des colonnes tiennent au pixel, quelles que soient les données (une ligne remplie ne
   déplace plus les colonnes) ; une seule colonne sans largeur prend le reste. En dessous de la largeur minimale, le tableau défile. */
.lfix :deep(table.lt) { table-layout: fixed; }
.lfix :deep(td .v), .lfix :deep(td .first-c) { overflow: hidden; text-overflow: ellipsis; }
/* Sauf la case Numéro de la liste : elle gère sa coupure (la mention seule) ; le bouton d'appel (26 px, marges -4 / -3 px dans
   une ligne de 19 px) déborde de sa ligne et doit rester entier */
.plist :deep(td .first-c), .issues :deep(td .first-c) { overflow: visible; }
.issues :deep(table.lt) { min-width: 1032px; }
.plist :deep(table.lt) { min-width: var(--list-min); }
/* Boutons de la colonne d'action : une largeur commune (celle de « Supprimer »), bord droit commun ; en bloc (hors de la ligne de
   texte de la case) : 26 px dont 7 pris sur les retraits, la rangée garde ses 38 px comme la liste */
.go { display: flex; width: 124px; justify-content: center; margin: -4px 0 -3px auto; }
:deep(tr.gone td) { opacity: 0.5; }
.cols { position: relative; }
.all-f { white-space: nowrap; margin-right: 6px; }
/* Squelette de Répartition : une barre par case, à la place de la valeur (en-têtes et hauteurs du tableau chargé) */
.split-sk :deep(td.skc .v::before), .split-sk :deep(td.l.skc::before) { content: ''; display: inline-block; width: 56px; height: 13px; vertical-align: -2px; border-radius: 5px; background: var(--bg-muted); animation: ui-sk 1.2s ease-in-out infinite; }
.split-sk :deep(td.l.skc::before) { width: 180px; }
</style>
