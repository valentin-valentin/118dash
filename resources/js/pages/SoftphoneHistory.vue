<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import { Pause, Play, RefreshCw } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import AudioBar from '@/components/kit/AudioBar.vue'
import CopyButton from '@/components/kit/CopyButton.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FilterPills from '@/components/kit/FilterPills.vue'
import ListTable from '@/components/kit/ListTable.vue'
import Notice from '@/components/kit/Notice.vue'
import SearchField from '@/components/kit/SearchField.vue'
import { close as closePlayer, isOn, play } from '@/composables/useAudioPlayer'
import { useFilters } from '@/composables/useFilters'
import { useUrlParam, writeParam } from '@/composables/useUrlParam'
import { formatDuration } from '@/lib/calls'
import { hourMinute, phone, plural } from '@/lib/format'

/**
 * Historique du softphone : les appels passés depuis le softphone du panel, pour les déboguer.
 * Une fiche par appel, tenue par le serveur SIP (API services.sip_api, lue par SoftphoneController) : enregistrement dès la
 * composition, journal Asterisk, journal du navigateur, reliés par l'identifiant X-Panel-Call-Id.
 * Liste (ListTable) ; clic : fenêtre de l'appel (déroulé, identifiants, journaux). Plan : docs/refonte/historique-softphone/plan.md.
 */
const PERIODS = [
    { days: 1, label: '24 h' },
    { days: 7, label: '7 jours' },
    { days: 30, label: '30 jours' },
    { days: 90, label: '90 jours' },
]
const days = ref(7)
const L = reactive({ calls: null, error: null, loading: false, at: null })
let frozen = false
let req = 0
async function load() {
    if (frozen) return
    const id = ++req
    L.loading = true
    try {
        const res = await fetch(`/data/softphone/calls?days=${days.value}`, { headers: { Accept: 'application/json' } })
        const data = await res.json().catch(() => ({}))
        if (!res.ok) throw new Error(data.message ?? `HTTP ${res.status}`)
        if (id !== req) return
        Object.assign(L, { calls: data.calls ?? [], error: null, at: Date.now() })
    } catch (e) {
        if (id === req) L.error = e.message
    } finally {
        if (id === req) L.loading = false
    }
}
watch(days, load)

// Fichiers encore sur le serveur SIP : la liste se recharge toutes les 15 s jusqu'à leur envoi
const pending = computed(() => (L.calls ?? []).some((c) => c.pending?.length))
let timer = null
watch(pending, (p) => {
    clearInterval(timer)
    timer = p && !frozen ? setInterval(load, 15000) : null
})
onBeforeUnmount(() => {
    clearInterval(timer)
    closePlayer()
})

// Recherche (numéro, identifiant du panel, Uniqueid Asterisk, Call-ID SIP) et filtre Résultat, gardés dans l'adresse
const { filters: f } = useFilters({ q: '', result: [] })
const term = computed(() => f.q.trim())
const searching = computed(() => !!term.value || f.result.length > 0)
const rows = computed(() => {
    if (!L.calls) return null
    const t = term.value.toLowerCase()
    const digits = t.replace(/[^\d+]/g, '')
    return L.calls.filter(
        (c) =>
            (!t || [c.id, c.uniqueid, c.callid].some((v) => String(v ?? '').toLowerCase().includes(t)) || (digits && numberKeys(c.number).some((n) => n.includes(digits)))) &&
            (!f.result.length || f.result.some((k) => (k === 'fail' ? result(c).bad : c.dial_status === k))),
    )
})
// Pages de la liste (calculées ici : le serveur SIP renvoie toute la période)
const pg = reactive({ page: 1, per: 50 })
watch([term, () => f.result.join(), days, () => pg.per], () => (pg.page = 1))
const pager = computed(() => (rows.value ? { page: pg.page, last_page: Math.max(1, Math.ceil(rows.value.length / pg.per)), total: rows.value.length, per_page: pg.per } : null))
const shown = computed(() => (rows.value ? rows.value.slice((pg.page - 1) * pg.per, pg.page * pg.per) : null))

// Un numéro cherché « 06 80… » ou « +336 80… » : on compare les deux écritures
const numberKeys = (n) => {
    const s = String(n ?? '')
    return [s, s.replace(/\+33/g, '0')]
}

// Numéro : appel du testeur = appelant et appelé collés par le serveur SIP (« +33612345678+33000000000 ») ; sinon le numéro composé
function numberOf(c) {
    const s = String(c.number ?? '').trim()
    if (!s) return { text: '—' }
    const m = s.match(/^(\+33\d{9})(\+?\d+)$/)
    if (m) return { text: `${phone(m[1])} → ${phone(m[2])}`, tip: `Appel du testeur : appelant → numéro appelé (enregistré « ${s} »)` }
    return { text: phone(s) }
}

// Numéro composé (appel du testeur : le numéro appelé), pour le lien « Appels vers ce numéro » de la fenêtre, comme la recherche
function dialed(c) {
    const s = String(c.number ?? '').trim()
    const m = s.match(/^\+33\d{9}(\+?\d+)$/)
    return m ? m[1] : s
}
const callsTo = (c) => `/calls?q=${encodeURIComponent(dialed(c))}&period=all`

// Résultat (dial_status du serveur SIP) ; rouge = l'appel n'a pas pu aboutir
const RESULT = {
    ANSWER: { label: 'Décroché' },
    NOANSWER: { label: 'Non décroché' },
    BUSY: { label: 'Occupé' },
    CANCEL: { label: 'Annulé', tip: "Raccroché avant que l'appelé décroche" },
    CONGESTION: { label: 'Échec du réseau', bad: true },
    CHANUNAVAIL: { label: 'Ligne indisponible', bad: true },
    NOT_REACHED: { label: "N'a pas atteint notre serveur", bad: true, tip: 'Seul le journal du navigateur existe' },
}
// Filtre Résultat : les échecs (en rouge) d'un coup, puis les résultats courants
const FIELDS = [
    { k: 'result', label: 'Résultat', fixed: [{ value: 'fail', label: 'échecs' }, { value: 'ANSWER', label: 'décrochés' }, { value: 'CANCEL', label: 'annulés' }, { value: 'NOANSWER', label: 'non décrochés' }, { value: 'BUSY', label: 'occupés' }] },
]
function result(c) {
    if (c.dial_status === '') {
        if (String(c.number ?? '').trim() === '600') return { label: "Test d'écho", tip: 'Le 600 renvoie la voix : test du micro et du son' }
        return { label: 'Refusé avant la numérotation', bad: true, tip: 'En général : déjà 5 appels en cours, le maximum' }
    }
    return RESULT[c.dial_status] ?? { label: c.dial_status ?? '—' }
}

// Causes de fin d'appel (Q.850) les plus courantes
const Q850 = {
    0: 'aucune cause transmise',
    1: 'numéro non attribué',
    16: 'fin normale',
    17: 'occupé',
    18: "pas de réponse de l'appelé",
    19: 'pas de décroché',
    21: 'appel refusé',
    27: 'destination hors service',
    28: 'numéro mal formé',
    31: 'échec sans raison précise',
    34: 'aucun circuit disponible',
    38: 'réseau hors service',
    41: 'échec temporaire',
    42: 'équipement saturé',
    44: 'circuit demandé indisponible',
    127: 'erreur entre opérateurs, sans raison précise',
}
const cause = (code) => (code === null || code === undefined || code === '' ? '—' : Q850[Number(code)] ? `${code} · ${Q850[Number(code)]}` : String(code))

// Heure d'un appel, à la seconde (les essais se suivent à quelques secondes), heure de Paris : « 30 nov. 16:42:34 »
const MS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const PARTS = new Intl.DateTimeFormat('fr-FR', { timeZone: 'Europe/Paris', month: 'numeric', day: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' })
function when(epoch) {
    if (!epoch) return '—'
    const p = Object.fromEntries(PARTS.formatToParts(new Date(epoch * 1000)).map((x) => [x.type, x.value]))
    return `${Number(p.day)} ${MS[Number(p.month) - 1]} ${p.hour}:${p.minute}:${p.second}`
}
const secs = (s) => (s === null || s === undefined ? '—' : formatDuration(s))
// Conversation : 0:00 pour un appel décroché puis raccroché dans la seconde (3 sur 214 décrochés en 90 jours) ; « — » non décroché
const talk = (c) => (c.dial_status === 'ANSWER' ? secs(c.answered_seconds ?? 0) : c.answered_seconds ? secs(c.answered_seconds) : '—')

const FILES = { recording: 'enregistrement', server_log: 'journal Asterisk', browser_log: 'journal du navigateur' }
const waiting = (c, k) => (c.pending ?? []).includes(k)

// Largeurs au contenu le plus long de chaque colonne (numéro du testeur, « N'a pas atteint notre serveur », « envoi en cours ») :
// la grille ne bouge pas entre squelette, vide, « envoi en cours » et liste chargée ; Réponse de l'opérateur prend le reste.
// Pas de colonne Journaux : sur 350 appels en 90 jours, le seul journal manquant est celui d'Asterisk des appels qui n'ont pas
// atteint notre serveur, ce que Résultat dit déjà ; les journaux se lisent dans la fenêtre, leur envoi s'annonce dans Écoute
const cols = [
    { k: 'started_at', label: 'Heure', l: true, w: '150px', tip: "Début de l'appel, heure de Paris, à la seconde" },
    { k: 'number', label: 'Numéro', l: true, w: '240px', tip: 'Numéro composé ; appel du testeur : appelant → numéro appelé' },
    { k: 'result', label: 'Résultat', l: true, w: '220px' },
    { k: 'operator_cause', label: "Réponse de l'opérateur", l: true, tip: "Dernière réponse SIP de l'opérateur" },
    { k: 'duration', label: 'Durée', gs: true, w: '80px', tip: 'De la composition à la fin, sonnerie comprise' },
    { k: 'answered_seconds', label: 'Conversation', w: '110px', tip: 'Depuis le décroché ; 0:00 : décroché puis raccroché dans la seconde' },
    { k: 'rec', label: 'Écoute', l: true, gs: true, w: '150px', tip: "Enregistrement dès la composition du numéro ; « envoi en cours » : l'enregistrement ou les journaux sont encore sur le serveur SIP" },
]

const track = (c) => ({ key: `sp:${c.id}`, url: c.recording_url, title: `Appel du ${when(c.started_at)}`, sub: `${numberOf(c).text} · ${result(c).label}` })
const listen = (c) => play(track(c))

// Fenêtre d'un appel : suit la fiche à jour (rechargements pendant l'envoi des fichiers)
const dlg = reactive({ open: false, id: null, kind: 'server_log' })
const cur = computed(() => (L.calls ?? []).find((c) => c.id === dlg.id) ?? null)
function openCall(c) {
    dlg.id = c.id
    dlg.kind = c.server_log_url || !c.browser_log_url ? 'server_log' : 'browser_log'
    dlg.open = true
    fetchLog(c, dlg.kind)
}
watch(() => dlg.kind, (k) => cur.value && fetchLog(cur.value, k))
// L'appel ouvert est dans l'adresse (?appel=) : un lien copié ou un rechargement rouvre sa fenêtre dès la liste reçue ;
// absent de la période : cherché dans la liste, qui le dit (et propose 90 jours)
const urlCall = useUrlParam('appel', () => (dlg.open ? dlg.id : null))
if (urlCall) {
    const stop = watch(() => L.calls, (list) => {
        if (!list) return
        stop()
        const c = list.find((x) => String(x.id) === urlCall)
        if (c) return openCall(c)
        writeParam('appel', null)
        f.q = urlCall
    })
}
// Arrivée d'un journal pendant que la fenêtre est ouverte : il s'affiche sans autre clic
watch(() => cur.value?.[`${dlg.kind}_url`], (u) => u && dlg.open && fetchLog(cur.value, dlg.kind))

// Journaux lus : { [`${id}:${kind}`]: { loading, text, error } }
const logs = ref({})
async function fetchLog(c, kind, force = false) {
    const key = `${c.id}:${kind}`
    if (!c[`${kind}_url`] || (!force && (logs.value[key]?.text != null || logs.value[key]?.loading))) return
    logs.value = { ...logs.value, [key]: { loading: true } }
    try {
        const res = await fetch(`/data/softphone/calls/${encodeURIComponent(c.id)}/log/${kind}`, { headers: { Accept: 'application/json' } })
        const data = await res.json().catch(() => ({}))
        if (!res.ok) throw new Error(data.message ?? `HTTP ${res.status}`)
        // Lignes vides de fin retirées : le cadre suit le texte
        logs.value = { ...logs.value, [key]: { text: String(data.text ?? '').replace(/\s+$/, '') } }
    } catch (e) {
        logs.value = { ...logs.value, [key]: { error: e.message } }
    }
}
const log = computed(() => (cur.value ? logs.value[`${cur.value.id}:${dlg.kind}`] : null))
// Journal du navigateur : horodaté en UTC (« 2026-11-30T16:42:34.744Z ») ; affiché et copié à l'heure de Paris, comme le reste
// de la page (« 17:42:34.744 ») ; le fichier brut (« Ouvrir le fichier ») reste en UTC
const CLOCK = new Intl.DateTimeFormat('fr-FR', { timeZone: 'Europe/Paris', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' })
const parisLog = (t) => t.replace(/^(\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d)(\.\d+)?Z/gm, (m, s, ms) => `${CLOCK.format(new Date(`${s}Z`))}${ms ?? ''}`)
const logText = computed(() => (log.value?.text ? (dlg.kind === 'browser_log' ? parisLog(log.value.text) : log.value.text) : ''))
const LOGS = [
    { kind: 'server_log', label: 'Asterisk' },
    { kind: 'browser_log', label: 'Navigateur', tip: "Heures à l'heure de Paris ; le fichier brut est en UTC" },
]

// Sous-titre : le décompte, et les échecs (en rouge dans la liste) pour voir d'un coup si un problème se répète
const sub = computed(() => {
    if (!L.calls) return ''
    const n = rows.value.length
    if (searching.value) return `${plural(n, 'appel trouvé', 'appels trouvés')} sur ${L.calls.length.toLocaleString('fr-FR')}`
    if (!n) return ''
    const bad = L.calls.filter((c) => result(c).bad).length
    return `${plural(n, 'appel')} · ${plural(bad, 'échec')}`
})
const SPAN = { 1: 'les dernières 24 h', 7: 'les 7 derniers jours', 30: 'les 30 derniers jours', 90: 'les 90 derniers jours' }
const emptyText = computed(() => {
    if (term.value) return `Aucun appel ne correspond à « ${term.value} » sur ${SPAN[days.value]}.`
    if (f.result.length) return `Aucun appel avec ces filtres sur ${SPAN[days.value]}.`
    return 'Aucun appel du softphone sur cette période.'
})
// Recherche sans résultat sur une période courte : on propose les 90 jours (l'appel cité par voxnode118 peut être plus ancien)
const wider = computed(() => searching.value && rows.value?.length === 0 && days.value < 90 && !L.error)

load()

// États de la page pour les captures et les contrôles (ui:shots, ui:check), hors production : rien n'est écrit
if (import.meta.env.DEV) {
    const until = async (fn, ms = 15000) => {
        const t = Date.now()
        while (!fn() && Date.now() - t < ms) await new Promise((r) => setTimeout(r, 50))
    }
    const ready = async () => {
        await until(() => L.calls && !L.loading)
        frozen = true
        clearInterval(timer)
    }
    const first = (fn) => L.calls.find(fn) ?? L.calls[0]
    const STATES = {
        chargement: async () => { await ready(); L.calls = null },
        erreur: async () => { await ready(); Object.assign(L, { calls: null, error: 'Serveur SIP injoignable' }) },
        'erreur-rechargement': async () => { await ready(); L.error = 'Serveur SIP injoignable' },
        vide: async () => { await ready(); days.value = 1; L.calls = [] },
        'recherche-vide': async () => { await ready(); f.q = '0612345678' },
        echecs: async () => { await ready(); f.result = ['fail'] },
        'envoi-en-cours': async () => {
            await ready()
            const c = L.calls[0]
            L.calls = [{ ...c, recording_url: null, browser_log_url: null, server_log_url: null, pending: ['recording', 'server_log', 'browser_log'] }, ...L.calls.slice(1)]
        },
        lecture: async () => { await ready(); const c = first((x) => x.recording_url); play(track(c)) },
        'fenetre-non-parvenu': async () => { await ready(); openCall(first((x) => x.dial_status === 'NOT_REACHED')); await until(() => log.value && !log.value.loading) },
        'fenetre-navigateur': async () => { await ready(); openCall(first((x) => x.browser_log_url && x.server_log_url)); dlg.kind = 'browser_log'; await until(() => log.value && !log.value.loading) },
        'fenetre-envoi': async () => {
            await ready()
            const c = first((x) => x.dial_status === 'ANSWER')
            L.calls = L.calls.map((x) => (x.id === c.id ? { ...x, recording_url: null, server_log_url: null, browser_log_url: null, pending: ['recording', 'server_log', 'browser_log'] } : x))
            openCall(L.calls.find((x) => x.id === c.id))
        },
        'fenetre-journal-erreur': async () => {
            await ready()
            const c = first((x) => x.server_log_url)
            openCall(c)
            await until(() => log.value && !log.value.loading)
            logs.value = { ...logs.value, [`${c.id}:server_log`]: { error: 'Journal injoignable' } }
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
</script>

<template>
    <Head title="Historique du softphone" />
    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <h1 class="ui-h1">Historique du softphone</h1>
                <div class="ui-seg" role="group" aria-label="Période">
                    <button v-for="p in PERIODS" :key="p.days" type="button" :class="days === p.days && 'on'" :aria-pressed="days === p.days" @click="days = p.days">{{ p.label }}</button>
                </div>
                <div class="ui-head-aside">
                    <span v-if="L.at" class="ui-fresh" :class="L.error && 'err'">{{ L.error ? `Non actualisé depuis ${hourMinute(L.at)}` : `Actualisé à ${hourMinute(L.at)}` }}</span>
                    <button type="button" class="ui-btn" :disabled="L.loading" :aria-busy="L.loading" @click="load"><RefreshCw :size="14" :stroke-width="2" :class="L.loading && 'spin'" />Actualiser</button>
                </div>
            </div>

            <div class="bar">
                <SearchField v-model="f.q" placeholder="Numéro ou identifiant du softphone" width="280px" label="Chercher un appel du softphone : numéro, identifiant du panel, Uniqueid Asterisk ou Call-ID SIP" />
                <FilterPills :filters="f" :fields="FIELDS" :options="{}" :duration="false" />
            </div>

            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">{{ searching ? 'Appels trouvés' : 'Appels' }}</h2>
                    <span class="ui-sec-sub">{{ sub }}</span>
                </div>
                <Notice v-if="L.error" tone="error" :text="L.calls ? 'Impossible de mettre à jour la liste.' : 'Impossible de charger les appels du softphone.'" action="Réessayer" :busy="L.loading" :closable="false" :title="`Réponse du serveur : ${L.error}`" @act="load" />
                <Notice v-else-if="wider" :text="emptyText" action="Chercher sur 90 jours" :busy="L.loading" :closable="false" @act="days = 90" />
                <div v-if="(!L.error || L.calls) && !wider" class="ui-card sp-card" :data-shot="rows?.length ? 'appel' : undefined" data-shot-click="tbody tr.r-link >> nth=0 >> td >> nth=0">
                    <ListTable :cols="cols" :rows="shown" :pager="pager" :per-pages="[50, 100, 250]" :busy="L.loading" :empty="emptyText" :skeleton="8" :row-tip="() => 'Détail et journaux de l\'appel'" link @row="openCall" @page="(p) => (pg.page = p)" @per-page="(n) => (pg.per = n)">
                        <template #c-started_at="{ r }"><div class="v nw">{{ when(r.started_at) }}</div></template>
                        <template #c-number="{ r }"><div class="v nw num" :title="numberOf(r).tip">{{ numberOf(r).text }}</div></template>
                        <template #c-result="{ r }"><div class="v nw" :class="result(r).bad && 'ui-neg'" :title="result(r).tip">{{ result(r).label }}</div></template>
                        <template #c-operator_cause="{ r }"><div class="v nw">{{ r.operator_cause || '—' }}</div></template>
                        <template #c-duration="{ r }"><div class="v">{{ secs(r.duration) }}</div></template>
                        <template #c-answered_seconds="{ r }"><div class="v">{{ talk(r) }}</div></template>
                        <template #c-rec="{ r }">
                            <div class="v" :class="r.recording_url && 'rec'">
                                <button v-if="r.recording_url" type="button" class="ui-btn icon sm" :class="isOn(`sp:${r.id}`) && 'on'" :aria-label="isOn(`sp:${r.id}`) ? 'Pause' : 'Écouter l\'enregistrement'" :title="isOn(`sp:${r.id}`) ? 'Pause' : 'Écouter l\'enregistrement'" @click.stop="listen(r)">
                                    <Pause v-if="isOn(`sp:${r.id}`)" :size="13" :stroke-width="2" /><Play v-else :size="13" :stroke-width="2" />
                                </button>
                                <span v-else-if="r.pending?.length" class="soft">envoi en cours</span>
                                <template v-else>—</template>
                            </div>
                        </template>
                    </ListTable>
                </div>
            </section>
        </div>

        <DetailDialog v-if="cur" v-model:open="dlg.open" :title="`Appel du ${when(cur.started_at)}`" :sub="numberOf(cur).text" link>
            <template #actions>
                <span v-if="!cur.recording_url && waiting(cur, 'recording')" class="soft rec-wait">Enregistrement en cours d'envoi</span>
                <button v-if="cur.recording_url" type="button" class="ui-btn" @click="listen(cur)"><Pause v-if="isOn(`sp:${cur.id}`)" :size="14" :stroke-width="2" /><Play v-else :size="14" :stroke-width="2" />{{ isOn(`sp:${cur.id}`) ? 'Pause' : 'Écouter' }}</button>
            </template>
            <div class="ui-dlg-cols">
                <div>
                    <h4 class="ui-dlg-h4">Déroulé</h4>
                    <dl class="ui-facts stack" style="--facts-lw: 170px">
                        <div><dt>Numéro composé</dt><dd v-if="dialed(cur)"><a v-if="dialed(cur).replace(/\D/g, '').length >= 9" :href="callsTo(cur)" class="ui-lnk" title="Appels vers ce numéro, toutes dates">{{ phone(dialed(cur)) }}</a><template v-else>{{ phone(dialed(cur)) }}</template><template v-if="cur.brand"> · <a :href="`/brands/${cur.brand.id}/edit`" class="ui-lnk" title="Fiche de la marque">{{ cur.brand.name }}</a></template></dd><dd v-else class="nil">—</dd></div>
                        <div><dt>Fin</dt><dd :class="!cur.ended_at && 'nil'">{{ when(cur.ended_at) }}</dd></div>
                        <div><dt>Résultat</dt><dd :class="result(cur).bad && 'ui-neg'">{{ result(cur).label }}<span v-if="result(cur).tip" class="ui-muted"> · {{ result(cur).tip.toLowerCase() }}</span></dd></div>
                        <div><dt>Réponse de l'opérateur</dt><dd :class="!cur.operator_cause && 'nil'">{{ cur.operator_cause || '—' }}</dd></div>
                        <div><dt>Durée</dt><dd :class="cur.duration == null && 'nil'">{{ secs(cur.duration) }}</dd></div>
                        <div><dt>Sonnerie et conversation</dt><dd :class="!cur.dial_seconds && 'nil'">{{ secs(cur.dial_seconds) }}</dd></div>
                        <div><dt>Conversation</dt><dd :class="!cur.answered_seconds && 'nil'">{{ talk(cur) }}</dd></div>
                        <div><dt>Cause de fin</dt><dd :class="(cur.hangup_cause == null || cur.hangup_cause === '') && 'nil'">{{ cause(cur.hangup_cause) }}</dd></div>
                        <div><dt>Raccroché par</dt><dd :class="cur.hangup_source ? 'mono' : 'nil'">{{ cur.hangup_source || '—' }}</dd></div>
                    </dl>
                </div>
                <div>
                    <h4 class="ui-dlg-h4">Identifiants</h4>
                    <dl class="ui-facts stack" style="--facts-lw: 150px">
                        <div><dt title="Numéro tel que l'a enregistré le serveur SIP">Numéro brut</dt><dd :class="cur.number ? 'mono' : 'nil'">{{ cur.number || '—' }}<CopyButton v-if="cur.number" :text="cur.number" label="Copier le numéro" /></dd></div>
                        <div><dt>Identifiant du panel</dt><dd class="mono">{{ cur.id }}<CopyButton :text="cur.id" label="Copier l'identifiant du panel" /></dd></div>
                        <div><dt>Uniqueid Asterisk</dt><dd :class="cur.uniqueid ? 'mono' : 'nil'">{{ cur.uniqueid || '—' }}<CopyButton v-if="cur.uniqueid" :text="cur.uniqueid" label="Copier l'Uniqueid Asterisk" /></dd></div>
                        <div><dt>Call-ID SIP</dt><dd :class="cur.callid ? 'mono' : 'nil'">{{ cur.callid || '—' }}<CopyButton v-if="cur.callid" :text="cur.callid" label="Copier le Call-ID SIP" /></dd></div>
                    </dl>
                </div>
                <div class="wide">
                    <div class="lg-h">
                        <h4 class="ui-dlg-h4">Journal</h4>
                        <div class="ui-seg" role="tablist" aria-label="Journal">
                            <button v-for="l in LOGS" :key="l.kind" type="button" role="tab" :aria-selected="dlg.kind === l.kind" :class="dlg.kind === l.kind && 'on'" :title="l.tip" @click="dlg.kind = l.kind">{{ l.label }}</button>
                        </div>
                        <div class="lg-tools">
                            <CopyButton v-if="logText" :text="logText" label="Copier le journal" />
                            <a v-if="cur[`${dlg.kind}_url`]" :href="cur[`${dlg.kind}_url`]" target="_blank" rel="noopener" class="ui-more">Ouvrir le fichier ›</a>
                        </div>
                    </div>
                    <div v-if="!cur[`${dlg.kind}_url`]" class="lg-empty">
                        {{ waiting(cur, dlg.kind) ? `Le ${FILES[dlg.kind]} est en cours d'envoi par le serveur SIP : il s'affichera ici.` : dlg.kind === 'server_log' && cur.dial_status === 'NOT_REACHED' ? "Pas de journal Asterisk : l'appel n'a pas atteint notre serveur." : `Pas de ${FILES[dlg.kind]} pour cet appel.` }}
                    </div>
                    <div v-else-if="!log || log.loading" class="lg-sk"><div class="ui-sk" /></div>
                    <Notice v-else-if="log.error" tone="error" text="Impossible de lire le journal." action="Réessayer" :closable="false" :title="`Réponse du serveur : ${log.error}`" @act="fetchLog(cur, dlg.kind, true)" />
                    <pre v-else class="lg" data-ui-ok>{{ logText || '(journal vide)' }}</pre>
                </div>
            </div>
        </DetailDialog>

        <AudioBar />
    </AppLayout>
</template>

<style scoped>
.nw { white-space: nowrap; }
.num { font-variant-numeric: tabular-nums; }
.soft { color: var(--tx-3); }
/* Bouton d'écoute dans la rangée de 19 px (marges du kit, comme Appels et Numéros) */
.rec { display: flex; align-items: center; height: 19px; }
.rec .ui-btn { margin: -4px 0 -3px; }
.spin { animation: sp-spin 1s linear infinite; }
@keyframes sp-spin { to { transform: rotate(360deg); } }
.mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; }
/* Bouton Copier dans la ligne de 20 px des faits : les deux colonnes de la fenêtre avancent du même pas */
.ui-facts dd .cp { height: 20px; margin: -6px 0 -6px 4px; vertical-align: middle; }
/* Valeur à chasse fixe (12 px) : ligne de 18 px, pour que l'alignement sur la ligne de base avec le libellé (13 px) ne grandisse pas la rangée */
.ui-facts dd.mono { line-height: 18px; }
.rec-wait { display: inline-flex; align-items: center; height: 30px; font-size: 13px; }
/* Recherche et filtres sur leur ligne, sous l'en-tête (comme Marques) */
.bar { display: flex; align-items: flex-start; gap: 8px 12px; }
.bar :deep(.filters) { flex: 1; min-width: 0; }
.lg-h { display: flex; align-items: center; gap: 12px; margin-bottom: 8px; }
.lg-h .ui-dlg-h4 { margin: 0; }
.lg-tools { margin-left: auto; display: flex; align-items: center; gap: 10px; }
.lg { margin: 0; max-height: 420px; padding: 12px 14px; overflow: auto; border: 1px solid var(--line); border-radius: 8px; background: var(--bg-sub); color: var(--tx-2); font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 11.5px; line-height: 1.55; white-space: pre; tab-size: 4; }
.lg-empty { display: flex; align-items: center; justify-content: center; height: 120px; padding: 0 16px; border: 1px dashed var(--line-2); border-radius: 8px; color: var(--tx-3); font-size: 13px; text-align: center; }
.lg-sk { height: 160px; border: 1px solid var(--line); border-radius: 8px; overflow: hidden; }
.lg-sk .ui-sk { margin: 14px !important; height: 130px !important; }
@media (max-width: 900px) {
    .lg { max-height: 360px; white-space: pre-wrap; overflow-wrap: anywhere; }
    .lg-h { flex-wrap: wrap; }
    .bar { flex-direction: column; align-items: stretch; }
    .bar :deep(.filters) { flex: none; }
}
</style>
