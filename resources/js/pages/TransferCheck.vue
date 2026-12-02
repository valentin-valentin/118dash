<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
import { Check, ChevronLeft, ExternalLink, Pause, Phone, Play, RotateCcw } from 'lucide-vue-next'
import { useMediaQuery } from '@vueuse/core'
import AppLayout from '@/layouts/AppLayout.vue'
import AudioBar from '@/components/kit/AudioBar.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import ListTable from '@/components/kit/ListTable.vue'
import Notice from '@/components/kit/Notice.vue'
import SelectField from '@/components/kit/SelectField.vue'
import Toggle from '@/components/kit/Toggle.vue'
import UndoBar from '@/components/kit/UndoBar.vue'
import { isOn, play as playItem, player } from '@/composables/useAudioPlayer'
import { useFilters } from '@/composables/useFilters'
import { useUrlParam, writeParam } from '@/composables/useUrlParam'
import { call as callNumber, normalizeNumber } from '@/composables/useSoftphone'
import { agentFull, formatPhone } from '@/lib/calls'
import { api, day, dayTime, errText, nf, plural, until } from '@/lib/marques'

/**
 * Vérifier les transferts (lien de la page Marques) : marques dont les transferts s'arrêtent presque aussitôt, signe d'un
 * numéro qui ne mène plus à la marque (non attribué, fermé, répondeur). Plan : docs/refonte/verifier-transferts/plan.md.
 * À l'ouverture et à chaque changement de période, la page mesure d'abord les transferts Voxnode pas encore mesurés (taille
 * de l'enregistrement, BrandCheckController::measure), puis charge la liste. Seuil, minimum et raccroché : liste seule.
 * Liste triée sur la page (une seule réponse, quelques dizaines de marques) ; une rangée ouvre la fenêtre de la marque :
 * derniers transferts et plus longs, à écouter (lecteur commun AudioBar), et « Marquer vérifiée ».
 */
const { filters: f } = useFilters({ days: 30, threshold: 60, min: 3, hangup: '', view: 'todo' })
const narrow = useMediaQuery('(max-width: 900px)')

// ─── Réglages ──────────────────────────────────────────────────────────────────────────────────────────────────────
const DAYS = [7, 30, 90]
const dur = (s) => (s == null ? '—' : `${Math.floor(s / 60)}:${String(Math.round(s) % 60).padStart(2, '0')}`)
// Seuil réglable (réponse 10 du propriétaire) : 30, 60, 90 ou 120 s, 60 s par défaut, gardé dans l'adresse ; un seuil venu de
// l'adresse et absent de la liste y est ajouté (ancienne saisie libre). Le serveur s'en sert aussi pour le retour « À vérifier »
const THRESHOLDS = computed(() => [...new Set([30, 60, 90, 120, f.threshold])].sort((a, b) => a - b).map((s) => ({ value: s, label: `Médiane sous ${s} s` })))
const MINIMUMS = computed(() => [...new Set([1, 3, 5, 10, f.min])].sort((a, b) => a - b).map((n) => ({ value: n, label: `Au moins ${plural(n, 'mesuré', 'mesurés')}` })))
const HANGUPS = [
    { value: '', label: 'Tous les raccrochés' },
    { value: 'caller', label: "Raccroché par l'appelant" },
    { value: 'callee', label: "Raccroché par l'appelé (la marque ou l'agent)" },
    { value: 'undefined', label: 'Raccroché non précisé' },
]

// ─── Mesure puis chargement ────────────────────────────────────────────────────────────────────────────────────────
const L = reactive({ data: null, error: null, loading: false })
const M = reactive({ running: false, done: 0, total: 0, error: null })
let req = 0

async function measureAll() {
    Object.assign(M, { running: true, done: 0, total: 0, error: null })
    const step = (extra = '') => api(`/data/brand-checks/measure?days=${f.days}${extra}`, 'POST')
    try {
        // D'abord le nombre à mesurer : la progression s'affiche dès le début
        M.total = (await step('&count_only=1')).remaining
        while (M.done < M.total) {
            const r = await step()
            M.done += r.measured
            M.total = M.done + r.remaining
            // Aucun enregistrement lu dans tout le lot (stockage injoignable) : on s'arrête, la liste compte ce qui est déjà mesuré
            if (!r.measured) {
                if (r.remaining) M.error = `${nf(r.remaining)} enregistrements illisibles pour le moment`
                break
            }
        }
    } catch (e) {
        M.error = e.message
    } finally {
        M.running = false
    }
}

async function loadList() {
    const id = ++req
    L.loading = true
    try {
        const p = { days: f.days, threshold: f.threshold, min: f.min, ...(f.hangup ? { hangup: f.hangup } : {}) }
        const j = await api(`/data/brand-checks?${new URLSearchParams(p)}`)
        if (id !== req) return
        Object.assign(L, { data: j, error: null })
    } catch (e) {
        if (id === req) L.error = e.message
    } finally {
        if (id === req) L.loading = false
    }
}

async function load() {
    await measureAll()
    // Une mesure en échec n'empêche pas la liste : elle se calcule sur ce qui est déjà mesuré (message au-dessus)
    await loadList()
}
watch(() => f.days, load)
watch(() => [f.threshold, f.min, f.hangup], loadList)

// ─── Liste ─────────────────────────────────────────────────────────────────────────────────────────────────────────
const all = computed(() => L.data?.brands ?? [])
const todo = computed(() => all.value.filter((b) => !b.verified))
const done = computed(() => all.value.filter((b) => b.verified))
const sort = ref({ k: 'median', dir: 'asc' })
const SORT_VAL = { name: (b) => (b.name || '').toLowerCase(), measured: (b) => b.measured, median: (b) => b.median ?? Infinity, max: (b) => b.max ?? -1, last_at: (b) => b.last_at ?? '', checked_at: (b) => b.checked_at ?? '' }
const rows = computed(() => {
    if (!L.data) return null
    const list = [...(f.view === 'done' ? done.value : todo.value)]
    const { k, dir } = sort.value
    const v = SORT_VAL[k]
    const cmp = (a, b) => (v(a) < v(b) ? -1 : v(a) > v(b) ? 1 : 0)
    // À égalité : le plus de transferts mesurés d'abord (le signal le plus sûr)
    return list.sort((a, b) => cmp(a, b) * (dir === 'asc' ? 1 : -1) || b.measured - a.measured || (a.name || '').localeCompare(b.name || ''))
})
const NO_REC = "Voxnode sans enregistrement (adresse vide ou fichier absent) : durée inconnue, ni comptée ni dans la médiane"
const COLS = computed(() => [
    { k: 'name', label: 'Marque', l: true, sort: 'name', dir0: 'asc', w: narrow.value ? undefined : '260px', tip: "Fiche de la marque (même règle que la page Marques : nom, et numéro composé pour des fiches de même nom ; sans nom, la fiche de ce numéro) ; sinon le nom choisi par l'agent" },
    { k: 'phonenumber', label: 'Numéro de transfert', l: true, tip: 'Numéro de la fiche (sinon le numéro composé), tel qu\'il est enregistré ; bouton : appeler avec le softphone' },
    { k: 'median', label: 'Médiane', sort: 'median', dir0: 'asc', w: narrow.value ? '76px' : '90px', tip: "Durée médiane des transferts mesurés : la moitié dure moins. Durée réelle avec la marque : sur Voxnode, sans l'attente avant la mise en relation (la durée de la page Marques la compte)" },
    { k: 'max', label: 'Plus long', sort: 'max', w: narrow.value ? '76px' : '90px', tip: 'Transfert mesuré le plus long de la période : le numéro répond-il parfois ?' },
    { k: 'measured', label: 'Mesurés', sort: 'measured', w: narrow.value ? '76px' : '90px', tip: `Transferts de la période dont la durée réelle est connue. Notre serveur : depuis le décroché de la marque (refus, occupé, sans réponse : renvoyé au Backup, pas compté) ; Voxnode : durée de l'enregistrement. ${NO_REC}. Renvois au Backup et tests exclus` },
    { k: 'last_at', label: 'Dernier transfert', l: true, sort: 'last_at', w: '136px', tip: 'Date du transfert le plus récent de la période, heure de Paris' },
    { k: 'checked_at', label: 'Vérifiée le', l: true, sort: 'checked_at', w: '132px', tip: `Date où la marque a été marquée vérifiée. Elle revient « À vérifier » si, depuis, au moins ${plural(f.min, 'transfert mesuré', 'transferts mesurés')} ont encore une médiane sous ${f.threshold} s (seuil choisi en haut du tableau). Bouton : marquer vérifiée ou remettre à vérifier` },
])
// Téléphone : la marque, sa médiane et ses mesurés, dans le même ordre ; le reste est dans la fenêtre de la marque
const PHONE = ['name', 'median', 'measured']
const cols = computed(() => (narrow.value ? COLS.value.filter((c) => PHONE.includes(c.k)) : COLS.value))
const brandName = (b) => b?.name || 'Sans nom de marque'
const measuredSum = computed(() => (rows.value ?? []).reduce((s, b) => s + b.measured, 0))
const subtitle = computed(() => {
    if (M.running) return M.total ? `mesure des nouveaux transferts : ${nf(M.done)} sur ${nf(M.total)}` : 'recherche des transferts à mesurer'
    if (!rows.value?.length) return ''
    return `${plural(rows.value.length, 'marque', 'marques')} · ${plural(measuredSum.value, 'transfert mesuré', 'transferts mesurés')}`
})
// Numéro tel qu'il est dans la fiche quand il n'est pas un numéro français complet (« +331055 » reste « +331055 »)
const phoneText = (n) => (!n ? '—' : /^\+33/.test(n) && !/^\+33\d{9}$/.test(n) ? n : formatPhone(n))
// Pendant un chargement sans liste, les compteurs gardent leur place (dernière valeur connue)
const last = reactive({ todo: '—', done: '—' })
watch(() => L.data && [todo.value.length, done.value.length], (v) => v && Object.assign(last, { todo: nf(v[0]), done: nf(v[1]) }))
// Une seule erreur à la fois : un seul bouton Réessayer, qui relance ce qui a échoué (mesure puis liste, ou la liste)
const err = computed(() => {
    if (M.running) return null
    const msg = [M.error && `mesure : ${errText(M.error)}`, L.error && `liste : ${errText(L.error)}`].filter(Boolean).join(' ; ')
    if (L.error) return { text: L.data ? 'Impossible de recharger la liste ; celle affichée est la dernière reçue.' : 'Impossible de charger les marques.', title: `Réponse du serveur, ${msg}`, retry: M.error ? load : loadList }
    if (M.error) return { text: 'Impossible de mesurer les nouveaux transferts ; la liste ne compte que ceux déjà mesurés.', title: `Réponse du serveur, ${msg}`, retry: load }
    return null
})
const emptyText = computed(() => (f.view === 'done' ? 'Aucune marque vérifiée avec ces réglages.' : 'Aucune marque à vérifier avec ces réglages.'))

// ─── Softphone ─────────────────────────────────────────────────────────────────────────────────────────────────────
const softphone = computed(() => !!usePage().props.softphone?.enabled)
const callable = (n) => softphone.value && !!normalizeNumber(n ?? '')

// ─── Vérifiée ──────────────────────────────────────────────────────────────────────────────────────────────────────
const UB = reactive({ text: '', action: '', tone: 'ok', act: null })
const busyKey = ref(null)
const noFile = "Aucune fiche ne correspond à ce nom et à ce numéro : la marque ne peut pas être marquée vérifiée"
async function setChecked(b, checked, undo = false) {
    busyKey.value = b.key
    try {
        const j = await api('/data/brand-checks/check', 'PUT', { brand_id: b.brand_id, checked })
        b.checked_at = j.checked_at
        b.verified = checked
        if (dlg.open && dlg.b?.key === b.key) dlg.open = false
        Object.assign(UB, undo
            ? { text: '', action: '', act: null }
            : { text: `${brandName(b)} : ${checked ? 'vérifiée' : 'remise à vérifier'}`, action: 'Annuler', tone: 'ok', act: () => setChecked(b, !checked, true) })
        if (!checked) b.after_check = null
    } catch (e) {
        Object.assign(UB, { text: `${brandName(b)} : impossible d'enregistrer (${errText(e.message)})`, action: '', tone: 'error', act: null })
    } finally {
        busyKey.value = null
    }
}

// ─── Transfert de la fiche (PATCH /data/brands/{id}/flags, BrandController::flags), comme le tableau Marques ─────────
// Mise à jour optimiste ; refus du serveur : la valeur revient et le message s'affiche en bas. Ne passe à oui qu'avec un numéro
// de transfert valide ; peut toujours repasser à non
const flagBusy = ref(null)
const transferTip = (b) => (!b.can_transfer && !b.transferable ? 'Pas de numéro de transfert valide : Transfert ne peut pas passer à oui'
    : b.can_transfer && !b.transferable ? "Réglé à oui, mais la fiche n'a pas de numéro de transfert valide : l'appel ne peut pas être transféré"
        : "L'agent peut transférer l'appel à la marque")
async function setTransfer(b, v) {
    if (flagBusy.value) return
    const old = b.can_transfer
    b.can_transfer = v
    flagBusy.value = b.key
    try {
        const j = await api(`/data/brands/${b.brand_id}/flags`, 'PATCH', { can_transfer: v })
        b.can_transfer = j.brand.can_transfer
        Object.assign(UB, { text: `${brandName(b)} : Transfert ${b.can_transfer ? 'oui' : 'non'}`, action: '', tone: 'ok', act: null })
    } catch (e) {
        b.can_transfer = old
        Object.assign(UB, { text: `${brandName(b)} : Transfert non modifié. ${errText(e.message)}`, action: '', tone: 'error', act: null })
    } finally {
        flagBusy.value = null
    }
}

// ─── Fenêtre d'une marque ──────────────────────────────────────────────────────────────────────────────────────────
const dlg = reactive({ open: false, b: null })
const openBrand = (b) => Object.assign(dlg, { open: true, b })
// La marque ouverte est dans l'adresse (?marque=, n° de fiche ; sans fiche : sa clé) : un lien copié ou un rechargement rouvre
// sa fenêtre, dans son onglet, dès la liste reçue ; absente de la liste avec ces réglages : la page le dit
const markOf = (b) => String(b.brand_id ?? b.key)
const urlBrand = useUrlParam('marque', () => (dlg.open && dlg.b ? markOf(dlg.b) : null))
if (urlBrand) {
    const stop = watch(() => L.data, (ready) => {
        if (!ready) return
        stop()
        const b = all.value.find((x) => markOf(x) === urlBrand)
        if (!b) {
            writeParam('marque', null)
            return Object.assign(UB, { text: "Cette marque n'est pas dans la liste avec ces réglages.", action: '', tone: 'ok', act: null })
        }
        f.view = b.verified ? 'done' : 'todo'
        openBrand(b)
    })
}
const T_ALL = [
    { k: 'called_at', label: 'Heure', l: true, w: '124px', tip: 'Début de l\'appel, heure de Paris' },
    { k: 'seconds', label: 'Transfert', w: '96px', tip: `Durée réelle du transfert. Notre serveur : depuis le décroché de la marque ; Voxnode : durée de l'enregistrement ; ▶ : écouter ; — : ${NO_REC}` },
    { k: 'caller', label: 'Appelant', l: true, w: '120px' },
    { k: 'agent', label: 'Agent', l: true, w: '120px', tip: 'Agent qui a transféré' },
    { k: 'duration_agent', label: "Avec l'agent", w: '96px', tip: "Temps avec l'agent avant le transfert" },
    { k: 'hangup', label: 'Raccroché par', l: true, w: '136px', tip: "Voxnode ne précise pas si l'appelé est la marque ou l'agent" },
    { k: 'dialed', label: 'Numéro composé', l: true, w: '136px', tip: "Numéro vers lequel l'agent a transféré, quand il diffère de celui de la fiche" },
    { k: 'platform', label: 'Plateforme', l: true, w: '120px' },
]
// Numéro composé : seulement si un transfert de la marque est parti vers un autre numéro que celui de la fiche
const T_COLS = computed(() => {
    const b = dlg.b
    const other = b && [...b.last, ...b.longest].some((t) => phoneText(t.dialed) !== phoneText(b.phonenumber))
    return other ? T_ALL : T_ALL.filter((c) => c.k !== 'dialed')
})
const hangupLabel = (t) => {
    const w = t.who_hangup
    if (w === 'caller') return "L'appelant"
    if (w === 'callee') return t.platform === 'selfhosted' ? 'La marque' : "La marque ou l'agent"
    if (!w) return t.platform === 'selfhosted' ? 'Le serveur' : '—'
    return 'Non précisé'
}
const tKey = (t) => `tr-${t.id}`
const playItemOf = (b, t) => ({ key: tKey(t), url: t.record_transfer, title: brandName(b), sub: `${dayTime(t.called_at)} · transfert ${dur(t.seconds)}` })
const listen = (b, t) => playItem(playItemOf(b, t))
const HANGUP_FACT = { caller: "raccrochés par l'appelant", callee: "raccrochés par l'appelé", undefined: 'raccroché non précisé' }
// Revenue « À vérifier » : la médiane qui l'a fait revenir (transferts mesurés depuis la vérification)
const backText = (b) => (!b.verified && b.after_check?.measured ? `revenue : médiane ${dur(b.after_check.median)} sur ${plural(b.after_check.measured, 'transfert mesuré', 'transferts mesurés')} depuis` : '')
const facts = computed(() => {
    const b = dlg.b
    if (!b) return []
    const per = `en ${f.days} jours${f.hangup ? `, ${HANGUP_FACT[f.hangup]}` : ''}`
    return [
        ['Médiane', dur(b.median)],
        ['Plus long', dur(b.max)],
        ['Mesurés', `${nf(b.measured)} ${per}`],
        ['Sans enregistrement', b.no_record ? nf(b.no_record) : '—', NO_REC],
        ['Vérifiée le', b.checked_at ? [day(b.checked_at), backText(b)].filter(Boolean).join(' · ') : '—'],
    ]
})

// ─── États pour les captures et les contrôles (ui:shots, ui:check), hors production : rien n'est écrit en base ─────
if (import.meta.env.DEV) {
    const ready = () => until(() => L.data && !L.loading && !M.running, 60000)
    const STATES = {
        verifiees: async () => {
            await ready()
            if (!done.value.length && L.data.brands.length) Object.assign(L.data.brands[1] ?? L.data.brands[0], { verified: true, checked_at: new Date().toISOString() })
            f.view = 'done'
        },
        vide: async () => {
            await ready()
            L.data = { ...L.data, brands: [] }
        },
        mesure: async () => {
            await ready()
            Object.assign(M, { running: true, done: 300, total: 632 })
            L.data = null
        },
        chargement: async () => {
            await ready()
            Object.assign(L, { data: null, error: null })
        },
        erreur: async () => {
            await ready()
            Object.assign(L, { data: null, error: 'HTTP 500' })
        },
        'erreur-rechargement': async () => {
            await ready()
            Object.assign(L, { error: 'HTTP 500' })
            M.error = 'HTTP 504'
        },
        // Marquage comme après un clic (rangée sortie, compteurs à jour), sans écrire en base
        marquee: async () => {
            await ready()
            const b = todo.value.find((x) => x.brand_id)
            if (!b) return
            Object.assign(b, { verified: true, checked_at: new Date().toISOString() })
            Object.assign(UB, { text: `${brandName(b)} : vérifiée`, action: 'Annuler', tone: 'ok', act: null })
        },
        // Fenêtre d'une marque qui a des « Plus longs », un transfert en lecture (bouton « on » et barre)
        lecture: async () => {
            await ready()
            const b = rows.value.find((x) => x.longest.length) ?? rows.value[0]
            const t = b ? [...b.longest, ...b.last].find((x) => x.record_transfer) : null
            const fake = { id: 0, called_at: new Date().toISOString(), seconds: 84, record_transfer: 'x' }
            Object.assign(player, { item: playItemOf(b ?? { name: 'Marque' }, t ?? fake), playing: true, current: Math.round((t?.seconds ?? 84) / 3), duration: t?.seconds ?? 84, loading: false, error: null })
            if (b) openBrand(b)
        },
        // Seuil réglé à 120 s (réponse 10) : la liste se recalcule côté serveur avec ce seuil
        'seuil-120': async () => {
            await ready()
            f.threshold = 120
            await new Promise((r) => setTimeout(r, 50))
            await ready()
        },
        tri: async () => {
            await ready()
            sort.value = { k: 'max', dir: 'desc' }
        },
    }
    onMounted(() => {
        window.__uiStates = Object.keys(STATES)
        window.__uiSetState = (n) => STATES[n]()
    })
    onBeforeUnmount(() => {
        delete window.__uiStates
        delete window.__uiSetState
    })
}
load()
</script>

<template>
    <Head title="Vérifier les transferts" />
    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <div class="ttl">
                    <Link href="/brands" class="ui-more"><ChevronLeft :size="14" :stroke-width="2" />Marques</Link>
                    <h1 class="ui-h1">Vérifier les transferts</h1>
                </div>
                <div class="ui-seg per" role="group" aria-label="Période">
                    <button v-for="d in DAYS" :key="d" type="button" :class="f.days === d && 'on'" :aria-pressed="f.days === d" :title="`Les ${d} derniers jours, aujourd'hui compris`" @click="f.days = d">{{ d }} j</button>
                </div>
            </div>

            <div class="ui-seg ui-views" role="tablist" aria-label="Marques">
                <button type="button" role="tab" :aria-selected="f.view === 'todo'" :class="f.view === 'todo' && 'on'" :title="L.data ? plural(todo.length, 'marque à vérifier', 'marques à vérifier') : ''" @click="f.view = 'todo'">À vérifier<span class="n">{{ L.data ? nf(todo.length) : last.todo }}</span></button>
                <button type="button" role="tab" :aria-selected="f.view === 'done'" :class="f.view === 'done' && 'on'" :title="L.data ? plural(done.length, 'marque vérifiée', 'marques vérifiées') : ''" @click="f.view = 'done'">Vérifiées<span class="n">{{ L.data ? nf(done.length) : last.done }}</span></button>
            </div>

            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">{{ f.view === 'done' ? 'Marques vérifiées' : 'Marques à vérifier' }}</h2>
                    <span class="ui-sec-sub">{{ subtitle }}</span>
                    <div class="ui-sec-tools">
                        <SelectField v-model="f.threshold" :options="THRESHOLDS" label="Médiane des transferts sous" :title="`Marques dont la médiane des transferts mesurés est sous ${f.threshold} s ; une marque vérifiée revient « À vérifier » si, depuis, sa médiane est encore sous ce seuil`" />
                        <SelectField v-model="f.min" :options="MINIMUMS" label="Nombre minimal de transferts mesurés" />
                        <SelectField v-model="f.hangup" :options="HANGUPS" label="Qui a raccroché" />
                    </div>
                </div>
                <Notice v-if="err" tone="error" :text="err.text" action="Réessayer" :busy="L.loading || M.running" :closable="false" :title="err.title" @act="err.retry" />
                <div v-if="!L.error || L.data" class="tc-shot" :data-shot="rows?.some((b) => b.longest.length) ? 'marque-ecoute' : null" data-shot-click="tbody tr.has-longest >> nth=0 >> td >> nth=0">
                <div class="ui-card tc-card" :data-shot="rows?.length ? 'marque' : null" data-shot-click="tbody tr.r-link >> nth=0 >> td >> nth=0">
                    <ListTable
                        v-model:sort="sort"
                        :cols="cols"
                        :rows="rows"
                        row-key="key"
                        :busy="L.loading || M.running"
                        :empty="emptyText"
                        :skeleton="12"
                        :row-tip="(b) => `${brandName(b)} : ses derniers transferts, à écouter`"
                        :row-cls="(b) => b.longest.length && 'has-longest'"
                        fixed
                        link
                        @row="openBrand"
                    >
                        <template #c-name="{ r: b }"><div class="v nm" :class="!b.name && 'soft'" :title="brandName(b)" data-ui-ok><span class="lbl">{{ brandName(b) }}</span></div></template>
                        <template #c-phonenumber="{ r: b }">
                            <div class="v ph">
                                <span class="num" :title="b.phonenumber && !normalizeNumber(b.phonenumber) ? 'Numéro non appelable : à vérifier dans la fiche' : ''" data-ui-ok>{{ phoneText(b.phonenumber) }}</span>
                                <button v-if="callable(b.phonenumber)" type="button" class="ui-btn icon sm" :title="`Appeler ${brandName(b)} avec le softphone`" :aria-label="`Appeler ${brandName(b)}`" @click.stop="callNumber(b.phonenumber)"><Phone :size="13" :stroke-width="2" /></button>
                            </div>
                        </template>
                        <template #c-measured="{ r: b }"><div class="v">{{ nf(b.measured) }}</div></template>
                        <template #c-median="{ r: b }"><div class="v">{{ dur(b.median) }}</div></template>
                        <template #c-max="{ r: b }"><div class="v">{{ dur(b.max) }}</div></template>
                        <template #c-last_at="{ r: b }"><div class="v">{{ dayTime(b.last_at) }}</div></template>
                        <template #c-checked_at="{ r: b }">
                            <div class="v ph act">
                                <span class="num dt" :class="!b.checked_at && 'nil'" :title="backText(b) ? `${backText(b)} le ${day(b.checked_at)}` : ''" data-ui-ok>{{ b.checked_at ? day(b.checked_at) : '—' }}</span>
                                <button type="button" class="ui-btn icon sm" :disabled="!b.brand_id || busyKey === b.key" :title="!b.brand_id ? noFile : b.verified ? 'Remettre à vérifier' : 'Marquer vérifiée'" :aria-label="`${b.verified ? 'Remettre à vérifier' : 'Marquer vérifiée'} : ${brandName(b)}`" @click.stop="setChecked(b, !b.verified)">
                                    <RotateCcw v-if="b.verified" :size="13" :stroke-width="2" /><Check v-else :size="14" :stroke-width="2.2" />
                                </button>
                            </div>
                        </template>
                    </ListTable>
                </div>
                </div>
            </section>
        </div>

        <DetailDialog v-model:open="dlg.open" link :title="brandName(dlg.b)" :sub="dlg.b?.phonenumber ? `Numéro de transfert ${phoneText(dlg.b.phonenumber)}` : ''" fit wide>
            <template #actions>
                <!-- Transfert de la fiche, comme l'interrupteur du tableau Marques : couper un numéro qui ne mène plus à la marque
                     sans quitter la vérification (enregistré tout de suite) -->
                <span v-if="dlg.b?.brand_id" :title="transferTip(dlg.b)"><Toggle :model-value="dlg.b.can_transfer" :disabled="(!dlg.b.can_transfer && !dlg.b.transferable) || flagBusy === dlg.b.key" :idle="dlg.b.can_transfer && !dlg.b.transferable" aria-label="Transfert" @update:model-value="(v) => setTransfer(dlg.b, v)">Transfert</Toggle></span>
                <button v-if="dlg.b && callable(dlg.b.phonenumber)" type="button" class="ui-btn" @click="callNumber(dlg.b.phonenumber)"><Phone :size="14" :stroke-width="2" />Appeler</button>
                <a v-if="dlg.b?.brand_id" :href="`/brands/${dlg.b.brand_id}/edit`" target="_blank" class="ui-more" title="Ouvrir la fiche dans un nouvel onglet">Fiche de la marque<ExternalLink :size="12" :stroke-width="2" /></a>
            </template>
            <div v-if="dlg.b" class="ui-dlg-flat tc-dlg">
                <dl class="ui-facts" style="--facts-lw: 150px">
                    <div v-for="x in facts" :key="x[0]" :title="x[2] ?? ''"><dt>{{ x[0] }}</dt><dd :class="x[1] === '—' && 'nil'">{{ x[1] }}</dd></div>
                </dl>
                <section v-for="g in [{ k: 'last', t: 'Derniers transferts', sub: '' }, { k: 'longest', t: 'Plus longs', sub: 'hors les derniers' }]" v-show="dlg.b[g.k].length" :key="g.k" class="tc-sec">
                    <h4 class="ui-dlg-h4">{{ g.t }}<span v-if="g.sub" class="ui-dlg-sub">{{ g.sub }}</span></h4>
                    <div class="ui-tbox">
                        <ListTable :cols="T_COLS" :rows="dlg.b[g.k]" fixed>
                            <template #c-called_at="{ r: t }"><div class="v cut">{{ dayTime(t.called_at) }}</div></template>
                            <template #c-seconds="{ r: t }">
                                <div class="v"><span class="rec"><button v-if="t.record_transfer" type="button" class="ui-btn icon sm" :class="isOn(tKey(t)) && 'on'" :aria-label="isOn(tKey(t)) ? 'Pause' : 'Écouter le transfert'" :title="isOn(tKey(t)) ? 'Pause' : 'Écouter le transfert'" @click.stop="listen(dlg.b, t)"><Pause v-if="isOn(tKey(t))" :size="13" :stroke-width="2.4" /><Play v-else :size="13" :stroke-width="2.4" /></button><span class="n" :class="t.seconds == null && 'nil'" :title="t.seconds == null ? 'Pas d\'enregistrement' : ''" data-ui-ok>{{ dur(t.seconds) }}</span></span></div>
                            </template>
                            <template #c-caller="{ r: t }"><div class="v cut">{{ formatPhone(t.caller) }}</div></template>
                            <template #c-agent="{ r: t }"><div class="v cut" :title="t.agent_name || ''" data-ui-ok>{{ agentFull(t.agent_name) ?? '—' }}</div></template>
                            <template #c-duration_agent="{ r: t }"><div class="v">{{ dur(t.duration_agent) }}</div></template>
                            <template #c-hangup="{ r: t }"><div class="v cut" :title="hangupLabel(t)" data-ui-ok>{{ hangupLabel(t) }}</div></template>
                            <template #c-dialed="{ r: t }"><div class="v cut" :title="phoneText(t.dialed)" data-ui-ok>{{ phoneText(t.dialed) === phoneText(dlg.b.phonenumber) ? '—' : phoneText(t.dialed) }}</div></template>
                            <template #c-platform="{ r: t }"><div class="v cut"><i class="ui-pf" :class="t.platform === 'selfhosted' ? 'ours' : 'theirs'" />{{ t.platform === 'selfhosted' ? 'Notre serveur' : 'Voxnode' }}</div></template>
                        </ListTable>
                    </div>
                </section>
            </div>
            <template #foot>
                <template v-if="dlg.b">
                    <button type="button" class="ui-btn primary push" :disabled="!dlg.b.brand_id || busyKey === dlg.b.key" :title="dlg.b.brand_id ? '' : noFile" @click="setChecked(dlg.b, !dlg.b.verified)">
                        <template v-if="dlg.b.verified"><RotateCcw :size="14" :stroke-width="2" />Remettre à vérifier</template>
                        <template v-else><Check :size="15" :stroke-width="2.2" />Marquer vérifiée</template>
                    </button>
                </template>
            </template>
        </DetailDialog>

        <UndoBar :text="UB.text" :action="UB.action" :tone="UB.tone" :lifted="!!player.item" @act="UB.act?.()" @close="UB.text = ''" />
        <AudioBar />
    </AppLayout>
</template>

<style scoped>
.ttl { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.ttl > .ui-more { align-self: flex-start; }
.per { align-self: flex-end; }
/* Squelette à la hauteur d'une vraie rangée (19 px), comme Marques */
.tc-card :deep(td .ui-sk) { margin: 2.5px 0; }
.nm { display: flex; align-items: baseline; min-width: 0; }
.nm .lbl { min-width: 0; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 1; overflow: hidden; white-space: normal; word-break: break-all; }
.nm.soft { color: var(--tx-3); }
.tc-card :deep(td.l:not(:first-child):not(.zero) .v:not(.nil)) { color: var(--tx-2); }
/* Valeur puis bouton d'icône de 26 px dans une rangée de 19 px (marges négatives, comme Marques) */
.tc-card :deep(.lt td .v.ph) { overflow: visible; }
.ph { display: flex; align-items: baseline; gap: 4px; }
.ph .num { flex: 0 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-variant-numeric: tabular-nums; }
.ph .num.nil { color: var(--tx-4); }
.ph .ui-btn { flex: none; align-self: flex-start; margin: -4px 0 -3px; }
.cut { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
/* Date à gauche, bouton de marquage à une place fixe à droite de la colonne (même place avec ou sans date) */
.act .dt { flex: 1 1 auto; }
.tc-dlg { align-items: stretch; }
.tc-sec { min-width: 0; }
/* ▶ à gauche de la durée, hors du flux (la rangée garde sa hauteur), comme la fiche d'un numéro de Liste noire */
.tc-dlg :deep(td .v:has(.rec)) { overflow: visible; }
.rec { position: relative; display: inline-block; white-space: nowrap; }
.rec .n { display: inline-block; min-width: 4ch; text-align: right; font-variant-numeric: tabular-nums; }
.rec .ui-btn.icon.sm { position: absolute; right: calc(100% + 6px); top: -4px; margin: 0; }
.tc-dlg :deep(td.l:not(:first-child):not(.zero) .v:not(.nil)) { color: var(--tx-2); }
.push { margin-left: auto; }
@media (max-width: 600px) {
    .per { align-self: auto; }
}
</style>
