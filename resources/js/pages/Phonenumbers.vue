<script setup>
/**
 * Numéros : le parc de numéros affichés aux sources, avec en vues de la même page le journal des assignations, le journal
 * de routage et l'audit RSVA. Plan et décisions : docs/refonte/numeros/plan.md (§10).
 * La page tient l'état commun : filtres (dans l'adresse), numéros à corriger (relus toutes les 60 s, comme la pastille du
 * menu), fenêtres (fiche, routage, ajout, modification, confirmation) et actions ; chaque vue lit ses données.
 */
import { computed, onBeforeUnmount, onMounted, provide, reactive, ref, watch } from 'vue'
import { Head, usePage } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import FilterPills from '@/components/kit/FilterPills.vue'
import DayStepper from '@/components/kit/DayStepper.vue'
import WeekStepper from '@/components/kit/WeekStepper.vue'
import MonthStepper from '@/components/kit/MonthStepper.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue'
import Notice from '@/components/kit/Notice.vue'
import UndoBar from '@/components/kit/UndoBar.vue'
import ParcView from '@/components/numeros/ParcView.vue'
import AssignView from '@/components/numeros/AssignView.vue'
import RoutingView from '@/components/numeros/RoutingView.vue'
import RsvaView from '@/components/numeros/RsvaView.vue'
import NumberSheet from '@/components/numeros/NumberSheet.vue'
import RoutingDetail from '@/components/numeros/RoutingDetail.vue'
import AddNumbers from '@/components/numeros/AddNumbers.vue'
import EditNumbers from '@/components/numeros/EditNumbers.vue'
import { useFilters } from '@/composables/useFilters'
import { call as softCall } from '@/composables/useSoftphone'
import { REASON_LIST, fmtNum, getJson, hm, nf, postJson } from '@/lib/numeros'
import { until } from '@/lib/marques'
import { audit, done as auditDone, problems as auditProblems, stopAudit } from '@/components/numeros/rsvaAudit'

const props = defineProps({ today: { type: String, required: true }, options: { type: Object, required: true } })
const pad = (n) => String(n).padStart(2, '0')
function isoWeek(s) {
    const d = new Date(`${s}T12:00:00`)
    const t = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()))
    t.setUTCDate(t.getUTCDate() + 4 - (t.getUTCDay() || 7))
    return `${t.getUTCFullYear()}-W${pad(Math.ceil(((t - new Date(Date.UTC(t.getUTCFullYear(), 0, 1))) / 86400000 + 1) / 7))}`
}
const thisWeek = isoWeek(props.today)
const thisMonth = props.today.slice(0, 7)

// ─── Filtres et vue, dans l'adresse ─────────────────────────────────────────
const tick = ref(0)
// Ouvrir ou fermer une fenêtre (numero, routage, ajouter) change l'adresse, pas les données : pas de relecture des vues
const WINDOW_KEYS = ['numero', 'routage', 'ajouter']
const dataKey = (v) => JSON.stringify(Object.entries(v).filter(([k]) => !WINDOW_KEYS.includes(k)))
let lastKey = null
const { filters: f } = useFilters(
    {
        vue: 'parc', q: '', period: 'day', date: props.today, week: thisWeek, month: thisMonth,
        company_id: [], provider_id: [], source_id: [], only_source_id: [], platform: [], routing: [], activity: [], assigned: [], state: [],
        result: [], reason: [], numero: '', routage: '', ajouter: '', nlog: '', cols: ['calls', 'r_pair'],
    },
    (v) => {
        const k = dataKey(v)
        if (k !== lastKey) tick.value++
        lastKey = k
    },
)
lastKey = dataKey(f)
const VIEWS = [['parc', 'Parc'], ['assignations', 'Assignations'], ['routage', 'Routage'], ['rsva', 'Audit RSVA']]
if (!VIEWS.some(([k]) => k === f.vue)) f.vue = 'parc'
const journal = computed(() => f.vue === 'assignations' || f.vue === 'routage')
// Un numéro cherché (ou « Tout voir » depuis sa fiche) : tout son historique, la période ne compte plus
const byNumber = computed(() => journal.value && (!!f.nlog || /^[\d\s.+()-]{3,}$/.test(f.q.trim())))
function setView(v) {
    f.vue = v
    f.nlog = ''
}

const opt = props.options
const sources = computed(() => opt.sources)
const FIELDS = {
    parc: [
        { k: 'provider_id', label: 'Provider', opt: 'providers' },
        { k: 'company_id', label: 'Company', opt: 'companies' },
        { k: 'source_id', label: 'Affiché à', fixed: [{ value: 'none', label: 'Non affiché' }, ...opt.sources], search: true },
        { k: 'only_source_id', label: 'Source dédiée', fixed: [{ value: 'none', label: 'Aucune' }, ...opt.sources], search: true },
        { k: 'platform', label: 'Plateforme', fixed: [{ value: 'selfhosted', label: 'Notre serveur' }, { value: 'voxnode', label: 'Voxnode' }, { value: 'free', label: 'Ligne libre' }, { value: 'switching', label: 'En cours de bascule' }, { value: 'unknown', label: 'Inconnue' }] },
        { k: 'routing', label: 'État du routage', single: true, fixed: [{ value: 'issue', label: 'À corriger' }, { value: 'ok', label: 'Correct' }] },
        // Nommé comme la colonne qu'il filtre (revue D5, finition 3)
        { k: 'activity', label: 'Assignations 30 j', single: true, fixed: [{ value: 'idle30', label: 'Aucune' }] },
        // Sur assigned_at (comme l'ancien filtre « Statut assignation »)
        { k: 'assigned', label: 'Assignés / non assignés', single: true, fixed: [{ value: 'yes', label: 'Assignés' }, { value: 'no', label: 'Non assignés' }] },
        // « État » seul, à côté d'« État du routage », ne disait pas sur quoi il porte (revue N14, finition 3)
        { k: 'state', label: 'Actifs / supprimés', single: true, fixed: [{ value: 'deleted', label: 'Supprimés' }, { value: 'all', label: 'Actifs et supprimés' }] },
    ],
    assignations: [
        { k: 'source_id', label: 'Source', opt: 'sources', search: true },
        { k: 'provider_id', label: 'Provider', opt: 'providers' },
        { k: 'company_id', label: 'Company', opt: 'companies' },
    ],
    routage: [
        { k: 'result', label: 'Résultat', single: true, fixed: [{ value: 'ok', label: 'Réussi' }, { value: 'final', label: 'Échec' }, { value: 'error', label: 'Essai en échec' }] },
        { k: 'reason', label: 'Motif', fixed: REASON_LIST.map(([value, label]) => ({ value, label })) },
        { k: 'source_id', label: 'Source', opt: 'sources', search: true },
        { k: 'provider_id', label: 'Provider', opt: 'providers' },
        { k: 'company_id', label: 'Company', opt: 'companies' },
    ],
}
FIELDS.rsva = FIELDS.parc.filter((x) => x.k !== 'routing')
const fields = computed(() => FIELDS[f.vue])
// Filtres de la vue Parc (et de l'audit), au format attendu par le serveur
const parcFilter = computed(() => {
    const o = { q: f.q.trim() }
    for (const k of ['company_id', 'provider_id', 'source_id', 'only_source_id', 'platform']) if (f[k].length) o[k] = f[k].join(',')
    // État du routage : filtre du Parc seulement (l'audit n'a pas ce filtre dans sa barre, il ne s'y applique pas en silence)
    for (const k of ['routing', 'activity', 'assigned', 'state']) if (f[k].length && !(k === 'routing' && f.vue === 'rsva')) o[k] = f[k][0]
    return o
})

// ─── Numéros à corriger : relus toutes les 60 s (comme la pastille du menu), toutes les 5 s après une relance ─────
const issues = reactive({ items: null, at: null, error: '' })
// Relances : id → { at (heure de la relance), state: 'wait' | 'ok' | 'fail', log }
const relaunch = reactive({})
const now = ref(Date.now())
async function loadIssues() {
    try {
        const r = await getJson('/data/phonenumbers/issues')
        issues.items = r.items
        issues.at = r.checked_at
        issues.error = ''
        // Un routage plus récent que la relance : son résultat
        for (const row of r.items) checkRelaunch(row.id, row.last_log)
        for (const id of Object.keys(relaunch)) if (!r.items.some((x) => String(x.id) === id) && relaunch[id].state === 'wait') relaunch[id].state = 'ok'
    } catch (e) {
        issues.error = e.message
    }
}
function checkRelaunch(id, log) {
    const x = relaunch[id]
    if (!x || x.state !== 'wait' || !log?.at) return
    if (new Date(log.at).getTime() >= new Date(x.at).getTime() - 1000) Object.assign(x, { state: log.ok ? 'ok' : 'fail', log })
}
const waiting = computed(() => Object.values(relaunch).some((x) => x.state === 'wait' && now.value - new Date(x.at).getTime() < 120000))
let slow = null
let fast = null
let clock = null
onMounted(() => {
    loadIssues()
    slow = setInterval(loadIssues, 60000)
    fast = setInterval(() => waiting.value && loadIssues(), 5000)
    clock = setInterval(() => (now.value = Date.now()), 1000)
    window.addEventListener('keydown', onSlash)
})
onBeforeUnmount(() => {
    clearInterval(slow)
    clearInterval(fast)
    clearInterval(clock)
    window.removeEventListener('keydown', onSlash)
    stopAudit()
})
// « / » met le curseur dans la recherche de la vue
function onSlash(e) {
    if (e.key !== '/' || /input|textarea|select/i.test(e.target.tagName) || e.metaKey || e.ctrlKey) return
    e.preventDefault()
    document.querySelector('[data-search] input')?.focus()
}

// ─── Fenêtres ────────────────────────────────────────────────────────────────
const sheetOpen = computed({ get: () => !!f.numero, set: (v) => !v && (f.numero = '') })
const routingOpen = computed({ get: () => !!f.routage, set: (v) => !v && (f.routage = '') })
const routingTitle = ref('Routage')
const routingSub = ref('')
const addOpen = computed({ get: () => !!f.ajouter, set: (v) => (f.ajouter = v ? '1' : '') })
const edit = reactive({ open: false, target: null, rows: [], label: '' })
const verifyId = ref(null)
watch(() => f.numero, (v) => Number(v) !== verifyId.value && (verifyId.value = null))
// fail : la phrase d'erreur qui nomme l'action et son objet (« Le routage de 3 numéros n'a pas abouti. »), le code en infobulle
const confirm = reactive({ open: false, title: '', text: '', action: '', danger: false, busy: false, run: null, fail: '' })
// Retour d'une action : UndoBar en bas (« 3 numéros modifiés · Router ces numéros ») ; une erreur reste dans la page (Notice).
// Sans lien d'action, le retour s'efface au bout de 8 s, comme sur les autres pages
const notice = ref(null)
let noticeTimer = null
watch(notice, (n) => {
    clearTimeout(noticeTimer)
    if (n?.tone === 'ok' && !n.action) noticeTimer = setTimeout(() => notice.value === n && (notice.value = null), 8000)
})
const busy = ref('')
const reload = () => tick.value++
const softphone = computed(() => !!usePage().props.softphone?.enabled)

// Numéros visés : { ids, rows } (lignes connues) ou { filter, count } (tous ceux d'un filtre)
const tgtBody = (t) => (t.filter ? { filter: t.filter } : { ids: t.ids })
const nb = (n) => `${nf(n)} numéro${n > 1 ? 's' : ''}`
function ask(o) {
    Object.assign(confirm, { open: true, busy: false, danger: false, fail: '', ...o })
}
// Erreur d'une action : une phrase sans jargon dans la page (Notice), la réponse du serveur en infobulle (comme les erreurs de chargement)
const fail = (text, e) => (notice.value = { tone: 'error', text, detail: e?.message ?? '' })
async function runConfirm() {
    confirm.busy = true
    try {
        await confirm.run()
        confirm.open = false
    } catch (e) {
        confirm.open = false
        notice.value = { tone: 'error', text: confirm.fail || "L'action n'a pas abouti.", detail: e.message }
    } finally {
        confirm.busy = false
    }
}

const act = {
    softphone,
    openSheet: (id) => ((f.routage = ''), (f.numero = String(id))),
    openRouting: (id) => (f.routage = String(id)),
    // « Vérifier au RSVA » d'une rangée d'À corriger (numéro inconnu chez son provider) : la fiche, vérification lancée
    verify: (id) => ((verifyId.value = id), act.openSheet(id)),
    call: (n) => softCall(n),
    // Router : relance du routage (asynchrone) ; le résultat arrive dans le bloc À corriger et dans la fiche
    async route(t, quiet = false) {
        // Numéros inconnus chez leur provider (lignes connues) : un nouveau routage échouerait encore, ils ne sont pas routés
        const skip = (t.rows ?? []).filter((r) => r.issue?.unknown).map((r) => r.id)
        const skipText = skip.length ? ` ${nb(skip.length)} inconnu${skip.length > 1 ? 's' : ''} chez ${skip.length > 1 ? 'leur' : 'son'} provider ${skip.length > 1 ? 'ne sont' : "n'est"} pas routé${skip.length > 1 ? 's' : ''} : à voir avec le provider, ou à supprimer.` : ''
        if (skip.length) {
            const ids = t.ids.filter((id) => !skip.includes(id))
            if (!ids.length) return fail(`${skip.length > 1 ? 'Ces numéros sont inconnus' : 'Ce numéro est inconnu'} chez ${skip.length > 1 ? 'leur' : 'son'} provider : un nouveau routage échouerait encore. À voir avec le provider, ou à supprimer.`)
            t = { ...t, ids, rows: t.rows.filter((r) => !skip.includes(r.id)) }
        }
        const go = async () => {
            busy.value = `Routage de ${nb(t.count ?? t.ids.length)}…`
            try {
                const r = await postJson('/data/phonenumbers/manual-route', tgtBody(t))
                for (const id of r.ids) relaunch[id] = { at: r.at, state: 'wait', log: null }
                notice.value = { tone: 'ok', text: `Routage relancé pour ${nb(r.count)} à ${hm(r.at)} : résultat dans À corriger et dans la fiche` }
                t.done?.()
                setTimeout(loadIssues, 3000)
                reload()
            } finally {
                busy.value = ''
            }
        }
        const n = t.count ?? t.ids.length
        if ((quiet || n === 1) && !skip.length) return go().catch((e) => fail(`Le routage ${n > 1 ? `de ${nb(n)}` : 'du numéro'} n'a pas pu être relancé.`, e))
        ask({ title: `Router ${nb(n)} ?`, text: `Le routage de chaque numéro est relancé auprès de son provider.${skipText}`, action: `Router ${nb(n)}`, run: go, fail: `Le routage de ${nb(t.count ?? t.ids.length)} n'a pas pu être relancé.` })
    },
    del(t) {
        const n = t.count ?? t.ids.length
        // Un numéro affiché part à la fin de ses appels (fin réelle, fin de l'assignation) : l'heure la plus tardive de la sélection
        const shownRows = t.rows ? t.rows.filter((r) => r.assigned_at) : null
        const shown = shownRows?.length ?? null
        const last = shownRows?.map((r) => r.real_end).filter(Boolean).sort().at(-1)
        const text = shown == null
            ? 'Les numéros libres sont supprimés tout de suite ; les numéros affichés le seront à la fin de leurs appels.'
            : [n - shown ? `${nb(n - shown)} libre${n - shown > 1 ? 's' : ''}\u00a0: supprimé${n - shown > 1 ? 's' : ''} tout de suite.` : '', shown ? `${nb(shown)} affiché${shown > 1 ? 's' : ''}\u00a0: supprimé${shown > 1 ? 's' : ''} à la fin de ${shown > 1 ? 'leurs' : 'ses'} appels${last ? `, ${hm(last)}${shown > 1 ? ' au plus tard' : ''}` : ''}.` : ''].filter(Boolean).join(' ')
        ask({
            title: `Supprimer ${nb(n)} ?`, text, action: `Supprimer ${nb(n)}`, danger: true, fail: `La suppression de ${nb(n)} n'a pas abouti.`,
            run: async () => {
                const r = await postJson('/data/phonenumbers/bulk-delete', tgtBody(t))
                notice.value = { tone: 'ok', text: [r.deleted ? `${nb(r.deleted)} supprimé${r.deleted > 1 ? 's' : ''}` : '', r.marked ? `${nb(r.marked)} supprimé${r.marked > 1 ? 's' : ''} à la fin des appels` : ''].filter(Boolean).join(' · ') }
                t.done?.()
                reload()
                loadIssues()
            },
        })
    },
    restore(t) {
        const n = t.count ?? t.ids.length
        ask({
            title: `Restaurer ${nb(n)} ?`, text: 'Ils reviennent dans le parc et pourront de nouveau être affichés aux sources.', action: `Restaurer ${nb(n)}`, fail: `La restauration de ${nb(n)} n'a pas abouti.`,
            run: async () => {
                const r = await postJson('/data/phonenumbers/bulk-restore', tgtBody(t))
                notice.value = { tone: 'ok', text: `${nb(r.count)} restauré${r.count > 1 ? 's' : ''}`, action: 'Router ces numéros', act: () => act.route({ ids: r.ids }, true) }
                t.done?.()
                reload()
            },
        })
    },
    async cancelDeletion(row) {
        try {
            await postJson('/data/phonenumbers/cancel-deletion', { id: row.id })
            notice.value = { tone: 'ok', text: `${fmtNum(row.number)} : suppression annulée` }
            reload()
        } catch (e) {
            fail(`La suppression de ${fmtNum(row.number)} n'a pas pu être annulée.`, e)
        }
    },
    forceDelete(row) {
        ask({
            title: `Supprimer ${fmtNum(row.number)} maintenant ?`, danger: true, action: 'Supprimer maintenant', fail: `La suppression de ${fmtNum(row.number)} n'a pas abouti.`,
            text: `Il est affiché à ${row.source ?? 'une source'} : les appels qui arrivent encore sur ce numéro seront perdus.`,
            run: async () => {
                await postJson('/data/phonenumbers/force-delete', { id: row.id })
                notice.value = { tone: 'ok', text: `${fmtNum(row.number)} supprimé` }
                reload()
                loadIssues()
            },
        })
    },
    edit(t) {
        Object.assign(edit, { open: true, target: t, rows: t.rows ?? [], label: t.rows?.length === 1 ? fmtNum(t.rows[0].number) : nb(t.count ?? t.ids.length) })
    },
    async saveEdit(updates) {
        const t = edit.target
        const r = await postJson('/data/phonenumbers/bulk-update', { ...tgtBody(t), updates })
        edit.open = false
        notice.value = { tone: 'ok', text: `${nb(r.count)} modifié${r.count > 1 ? 's' : ''}`, action: 'Router ces numéros', act: () => act.route({ ids: r.ids, rows: t.rows }, true) }
        t.done?.()
        reload()
    },
    added(r) {
        addOpen.value = false
        // Créés, réactivés et recréés (case « Réactiver les numéros supprimés »), déjà dans le parc ; le routage de chacun est lancé
        // « 2 numéros ajoutés · 1 réactivé · 3 recréés » : le premier compte porte « numéros »
        const done = [[r.created, 'ajouté'], [r.restored, 'réactivé'], [r.recreated, 'recréé']].filter(([k]) => k)
        if (!done.length) done.push([0, 'ajouté'])
        const parts = [...done.map(([k, w], i) => `${i ? nf(k) : nb(k)} ${w}${k > 1 ? 's' : ''}`), r.existing ? `${nf(r.existing)} déjà dans le parc` : '']
        // Un numéro créé, réactivé ou recréé n'est attribuable qu'une fois déclaré chez Voxwide (tâche de voxnode118, toutes les 5 min)
        const fresh = (r.created ?? 0) + (r.restored ?? 0) + (r.recreated ?? 0)
        notice.value = { tone: 'ok', text: `${parts.filter(Boolean).join(' · ')}, routage lancé${fresh ? ' · déclaration chez Voxwide en cours (5 min au plus)' : ''}` }
        reload()
    },
    showNumberLog(id, vue) {
        f.numero = ''
        f.q = ''
        f.nlog = String(id)
        f.vue = vue
    },
}
provide('numeros', { parcFields: FIELDS.parc, f, act, issues, reloadIssues: loadIssues, relaunch, now, tick, parcFilter, opt, sources, byNumber, busy, notice, today: props.today, thisWeek })

// Onglets : compteurs
const issueCount = computed(() => issues.items?.length ?? null)
// Compteurs d'onglet : un nombre seul (comme les autres pages) ; ce qu'il compte est dans l'infobulle et le libellé accessible
const auditTab = computed(() => (audit.running ? `${nf(auditDone.value)} / ${nf(audit.rows.length)}` : audit.finishedAt ? nf(auditProblems.value) : ''))
const tabTip = (k) => (k === 'parc' && issueCount.value ? `${nb(issueCount.value)} à corriger` : k === 'rsva' && auditTab.value ? (audit.running ? `${auditTab.value} vérifiés` : `${nb(auditProblems.value)} à retirer du parc`) : null)
const periodSeg = computed({ get: () => f.period, set: (v) => (f.period = v) })

// ─── États pour les captures et les contrôles (ui:shots, ui:check), hors production : rien n'est écrit en base ─────
// Ceux de la vue affichée (chargement, erreur, vide, sélection…), puis, dans le Parc, les fenêtres et les bandeaux :
// fiche (chargement, erreur, supprimé, à corriger, relance, statut officiel, menu), routage, ajout, bandeaux.
const viewEl = ref(null)
const sheetEl = ref(null)
const addEl = ref(null)
if (import.meta.env.DEV) {
    const ago = (m) => new Date(Date.now() - m * 60000).toISOString()
    // Numéro de la copie locale avec assignations et routages (fiche), routage en échec (fenêtre)
    const SHEET_ID = '883'
    const sheet = async (id = SHEET_ID) => {
        f.numero = id
        await until(() => sheetEl.value?.s.data || sheetEl.value?.s.error, 15000)
        return sheetEl.value.s
    }
    const PARC = {
        fiche: () => sheet(),
        'fiche-chargement': async () => ((await sheet()).data = null),
        'fiche-erreur': () => sheet('99999999'),
        'fiche-supprime': async () => {
            const r = await getJson('/data/phonenumbers?state=deleted&per_page=1')
            if (!r.items[0]) throw new Error('aucun numéro supprimé')
            await sheet(String(r.items[0].id))
        },
        // Fiche d'un des numéros simulés d'À corriger (ligne libre au lieu de Voxnode, dernier routage en échec), dans le même
        // état que la ligne du bloc. Sans relance en attente : la fiche serait relue toutes les 5 s
        'fiche-a-corriger': async () => {
            const out = await viewEl.value.uiStates['a-corriger']()
            const row = out.find((r) => r.issue.case === 'wrong' && r.platform.current === 'free') ?? out[0]
            const st = await sheet(String(row.id))
            const { platform, issue, source, assigned_at, display_end, real_end, assign_30, total_assignments } = row
            // Les mêmes faits que la ligne : l'assignation en cours en tête de l'historique, comptée dans les assignations ; l'échec
            // du routage à la même heure
            const cur = { start: assigned_at, end: real_end, ongoing: true, source, platform: 'voxnode', endpoint: '13.36.113.246' }
            st.data = { ...st.data, platform, issue, source, assigned_at, display_end, real_end, assign_30, total_assignments, assignments: [cur, ...st.data.assignments.slice(0, 11)], routings: [{ ...row.last_log, platform: 'voxnode', endpoint: '13.36.113.246', duration_ms: 10004, repeat: 1 }, ...st.data.routings.slice(0, 9)] }
        },
        'fiche-relance': async () => {
            const st = await sheet()
            relaunch[st.data.id] = { at: ago(0.3), state: 'wait', log: null }
        },
        'fiche-inconnu': async () => {
            const st = await sheet()
            st.data = { ...st.data, issue: { case: 'error', since: ago(60 * 26), message: 'Phonenumber does not exist', cause: 'Numéro inconnu chez le provider', unknown: true } }
            relaunch[st.data.id] = { at: ago(1), state: 'fail', log: { cause: 'Numéro inconnu chez le provider' } }
        },
        'fiche-statut-officiel': async () => {
            await sheet()
            Object.assign(sheetEl.value.rsva, { at: new Date().toISOString(), data: { group: 'bad_tariff', status_label: 'En service', tariff_code: 'D050', tariff_label: '0,50 € / min', tariff_ok: false, operator: sheetEl.value.s.data.provider, public_url: 'https://www.numero08.fr/' } })
        },
        // Menu « … » : seulement pour un numéro dont la suppression est prévue (annuler, ou supprimer maintenant)
        'fiche-menu': async () => {
            const st = await sheet()
            st.data = { ...st.data, will_be_deleted: true, source: st.data.source ?? 'Mehdi 2', assigned_at: ago(30), display_end: ago(-10), real_end: ago(-60) }
            sheetEl.value.menu = true
        },
        // Liste mêlée : lisibles, illisibles, en double, déjà dans le parc (la vérification ne crée rien)
        'ajouter-liste': async () => {
            const nums = (await getJson('/data/phonenumbers')).items.slice(0, 2).map((r) => r.number)
            addOpen.value = true
            await until(() => addEl.value)
            addEl.value.text = ['08 99 11 22 33', '+33 8 99 11 22 34', '0899112235', '0899.11.22.36', 'abc 12', ...nums, '08 99 11 22 33', '12345'].join('\n')
            await until(() => document.querySelector('[role=dialog] .rev'), 15000)
        },
        'ajouter-pret': async () => {
            addOpen.value = true
            await until(() => addEl.value)
            addEl.value.text = '08 99 11 22 33\n08 99 11 22 34'
            const p = opt.pairs[0]
            addEl.value.company = p.company_id
            await new Promise((r) => setTimeout(r, 50))
            addEl.value.provider = p.provider_id
            await until(() => document.querySelector('[role=dialog] .sum b'), 15000)
        },
        // Liste avec des numéros supprimés, case « Réactiver » cochée (la vérification ne restaure rien) : la paire choisie est celle
        // du premier supprimé, ceux de cette paire seraient réactivés, les autres recréés (ancien Provider · Company en pastilles)
        'ajouter-reactivation': async () => {
            // Seulement les numéros sans ligne active (la vérification le dit) : les autres seraient « déjà dans le parc »
            const all = (await getJson('/data/phonenumbers?state=deleted')).items.slice(0, 500)
            const chk = await postJson('/data/phonenumbers/bulk-import', { lines: all.map((d) => d.number), check: true })
            const gone = new Set(chk.existing.filter((e) => e.deleted).map((e) => e.id))
            const del = all.filter((d) => gone.has(d.id))
            const ok = (d) => opt.pairs.find((p) => p.company_id === d.company_id && p.provider_id === d.provider_id) && opt.companies.some((c) => c.value === d.company_id && !c.off)
            const p = del.find(ok)
            if (!p) throw new Error('aucun numéro supprimé sur une paire active')
            const same = (d) => d.company_id === p.company_id && d.provider_id === p.provider_id
            const pick = [...del.filter(same).slice(0, 2), ...del.filter((d) => !same(d)).slice(0, 4)].map((r) => r.number)
            const act = (await getJson('/data/phonenumbers')).items.slice(0, 1).map((r) => r.number)
            addOpen.value = true
            await until(() => addEl.value)
            addEl.value.text = ['08 99 11 22 33', '08 99 11 22 34', ...pick, ...act].join('\n')
            addEl.value.company = p.company_id
            await new Promise((r) => setTimeout(r, 50))
            addEl.value.provider = p.provider_id
            addEl.value.reactivate = true
            await until(() => document.querySelector('[role=dialog] .rev')?.textContent.includes('à recréer'), 15000)
        },
        bandeau: async () => (notice.value = { tone: 'ok', text: '3 numéros modifiés', action: 'Router ces numéros', act: () => {} }),
        'bandeau-erreur': async () => (notice.value = { tone: 'error', text: "Le routage de 3 numéros n'a pas pu être relancé.", detail: 'HTTP 500' }),
    }
    const ROUTAGE = {
        'fenetre-routage': async () => {
            f.routage = '299924'
            await until(() => document.querySelector('[role=dialog]') && !document.querySelector('[role=dialog] .ui-sk'), 15000)
        },
    }
    onMounted(() => {
        const own = f.vue === 'parc' && !f.state.length && !f.routing.length ? PARC : f.vue === 'routage' && !byNumber.value ? ROUTAGE : {}
        const set = { ...(viewEl.value?.uiStates ?? {}), ...own }
        window.__uiStates = Object.keys(set)
        window.__uiSetState = (name) => set[name]()
    })
    onBeforeUnmount(() => {
        delete window.__uiStates
        delete window.__uiSetState
    })
}
</script>

<template>
    <Head title="Numéros" />
    <AppLayout>
        <div class="ui-page">
            <!-- La ligne du titre ne porte que ce qui vaut pour toute la page : le même en-tête dans chaque vue (revue N2, finition 3) -->
            <div class="ui-head">
                <h1 class="ui-h1">Numéros</h1>
                <div class="ui-head-aside">
                    <!-- Secondaire : présent dans chaque vue, il ne doit pas faire deux boutons principaux avec « Lancer l'audit » (un seul par vue) -->
                    <button type="button" class="ui-btn" data-shot="add" @click="addOpen = true">Ajouter des numéros</button>
                </div>
            </div>

            <div class="views">
                <!-- Le choix de période ne vaut que pour Assignations et Routage : sur la rangée des onglets, à droite, sous le titre
                     (revues D8, N2, finition 3 ; registre conventions.md, « Période d'une sous-vue ») -->
                <div class="vbar">
                    <div class="ui-seg ui-views" role="tablist" aria-label="Vues">
                        <button v-for="[k, l] in VIEWS" :key="k" type="button" role="tab" :aria-selected="f.vue === k" :class="f.vue === k && 'on'" :title="tabTip(k)" :aria-label="tabTip(k) ? `${l}, ${tabTip(k)}` : null" @click="setView(k)">
                            {{ l }}<span v-if="k === 'parc' && issueCount" class="n bad">{{ nf(issueCount) }}</span><span v-if="k === 'rsva' && auditTab" class="n" :class="!audit.running && auditProblems && 'bad'">{{ auditTab }}</span>
                        </button>
                    </div>
                    <div v-if="journal" class="per">
                        <div class="ui-seg" :class="byNumber && 'off'" role="group" aria-label="Période" :title="byNumber ? 'Un numéro cherché : tout son historique' : null">
                            <button v-for="[k, l] in [['day', 'Jour'], ['week', 'Semaine'], ['month', 'Mois']]" :key="k" type="button" :class="periodSeg === k && 'on'" @click="periodSeg = k">{{ l }}</button>
                        </div>
                        <div class="steps" :class="byNumber && 'off'">
                            <DayStepper v-if="f.period === 'day'" v-model="f.date" :max="today" />
                            <WeekStepper v-else-if="f.period === 'week'" v-model="f.week" :max="thisWeek" />
                            <MonthStepper v-else v-model="f.month" />
                        </div>
                    </div>
                </div>
                <!-- Parc : les filtres ne portent que sur la liste Numéros, ils sont donc dans son bloc (À corriger et Par Provider · Company n'en tiennent pas compte) -->
                <FilterPills v-if="f.vue !== 'parc'" :key="f.vue" :filters="f" :fields="fields" :options="opt" :duration="false" />
            </div>
            <!-- Erreur d'une action : un bloc de la page (même écart dessus et dessous), l'action nommée, la réponse du serveur en infobulle -->
            <Notice v-if="notice?.tone === 'error'" :text="notice.text" tone="error" :title="notice.detail ? `Réponse du serveur : ${notice.detail}` : null" @close="notice = null" />

            <ParcView ref="viewEl" v-if="f.vue === 'parc'" />
            <AssignView ref="viewEl" v-else-if="f.vue === 'assignations'" />
            <RoutingView ref="viewEl" v-else-if="f.vue === 'routage'" />
            <RsvaView v-else ref="viewEl" />
        </div>

        <!-- Ordre = pile d'affichage : la fiche s'ouvre depuis Ajouter (numéro déjà dans le parc), Modifier et un routage depuis la fiche -->
        <AddNumbers v-if="addOpen" ref="addEl" v-model:open="addOpen" />
        <NumberSheet v-if="sheetOpen" ref="sheetEl" v-model:open="sheetOpen" :id="Number(f.numero)" :verify="verifyId === Number(f.numero)" />
        <EditNumbers v-if="edit.open" v-model:open="edit.open" :title="`Modifier ${edit.label}`" :rows="edit.rows" :save="act.saveEdit" />
        <DetailDialog v-model:open="routingOpen" :title="routingTitle" :sub="routingSub" fit link>
            <RoutingDetail v-if="routingOpen" :id="Number(f.routage)" @title="(t, s) => ((routingTitle = t), (routingSub = s))" />
        </DetailDialog>
        <UndoBar :text="notice?.tone === 'ok' ? notice.text : ''" :action="notice?.action" @act="notice.act?.(); notice = null" @close="notice = null" />
        <ConfirmDialog v-model:open="confirm.open" :title="confirm.title" :text="confirm.text" :action="confirm.action" :danger="confirm.danger" :busy="confirm.busy" @confirm="runConfirm" />
    </AppLayout>
</template>

<style scoped>
.views { display: flex; flex-direction: column; gap: 12px; }
/* Rangée des onglets : onglets à gauche, période de la vue à droite ; en dessous de la largeur, la période passe à la ligne */
.vbar { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 16px; }
.per { display: flex; align-items: center; gap: 16px; margin-left: auto; }
/* Même hauteur que les onglets et le pas à pas (34 px), comme la période d'un en-tête (.ui-head .ui-seg) */
.per .ui-seg { height: 34px; }
.off { opacity: 0.45; }
.steps { display: inline-flex; }
@media (max-width: 900px) {
    .per { margin-left: 0; gap: 10px 12px; flex-wrap: wrap; }
}
</style>
