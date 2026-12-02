<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { useMediaQuery } from '@vueuse/core'
import { ExternalLink, Pause, Play } from 'lucide-vue-next'
import AudioBar from '@/components/kit/AudioBar.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FilterPills from '@/components/kit/FilterPills.vue'
import ListTable from '@/components/kit/ListTable.vue'
import Notice from '@/components/kit/Notice.vue'
import SearchField from '@/components/kit/SearchField.vue'
import { player, play, seek, toggle } from '@/composables/useAudioPlayer'
import { useUrlParam } from '@/composables/useUrlParam'
import { agentName, api, dayTime, errText, lineLabel, nf, plural, until } from '@/lib/marques'

/**
 * Marques demandées, onglet « Traitées » : une ligne par groupe (même nom, même résultat, même fiche, même moment), les plus
 * récentes d'abord. Un clic ouvre le dossier en lecture seule, avec « Rouvrir » (plan § 8.2 Traitées, § 8.5).
 */
const emit = defineEmits(['reopened'])

const f = reactive({ q: '', result: [], page: 1, per: 50 })
const L = reactive({ data: null, error: null, loading: false })
let req = 0
async function load() {
    const id = ++req
    L.loading = true
    try {
        const p = new URLSearchParams({ page: f.page, per_page: f.per, ...(f.q.trim() ? { q: f.q.trim() } : {}), ...(f.result.length ? { result: f.result.join(',') } : {}) })
        const j = await api(`/data/brand-requests/handled?${p}`)
        if (id !== req) return
        L.data = j
        L.error = null
        if (j.page !== f.page) f.page = j.page
    } catch (e) {
        if (id === req) L.error = e.message
    } finally {
        if (id === req) L.loading = false
    }
}
let t = null
watch(() => f.q, () => {
    clearTimeout(t)
    t = setTimeout(() => (f.page === 1 ? load() : (f.page = 1)), 250)
})
watch(() => f.result.join(','), () => (f.page === 1 ? load() : (f.page = 1)))
watch(() => [f.page, f.per], load)
function setPer(n) {
    f.per = n
    f.page = 1
}
load()

const RESULTS = [
    { value: 'created', label: 'marque créée' },
    { value: 'linked', label: 'associée' },
    { value: 'softphone', label: 'associée par le softphone' },
    { value: 'ignored', label: 'sans marque' },
]
const FIELDS = [{ k: 'result', label: 'Résultat', fixed: RESULTS }]
const resultLabel = (r) => RESULTS.find((x) => x.value === r)?.label ?? r
// Colonnes à largeur fixe (ListTable fixed) : texte coupé « … » à la largeur de la case, entier dans l'infobulle ; la colonne
// Demande prend le reste. Sous 1 400 px, Par, Marque et Autres noms plus étroites : le tableau tient à 1 280 sans
// défiler (D3), colonne Par comprise (qui a traité, après le résultat)
const mid = useMediaQuery('(max-width: 1399px)')
const cols = computed(() => [
    { k: 'at', label: 'Traitée le', l: true, w: '124px', tip: 'Date du traitement' },
    { k: 'name', label: 'Demande', l: true, cls: 'id' },
    { k: 'lines', label: 'Ligne', l: true, w: '136px', tip: 'Ligne appelée par le client' },
    { k: 'result', label: 'Résultat', l: true, w: '196px' },
    { k: 'by', label: 'Par', l: true, w: mid.value ? '96px' : '112px', tip: "Compte qui a traité la demande ; « softphone » : associée d'office par le softphone" },
    { k: 'brand', label: 'Marque', l: true, w: mid.value ? '130px' : '200px' },
    { k: 'added', label: 'Autres noms\najoutés', l: true, w: mid.value ? '130px' : '150px', tip: 'Noms ajoutés à la fiche par cette demande' },
    { k: 'calls', label: 'Appels', w: '84px' },
])
// Associée par le softphone : le nom de la fiche qui a la clé du nom tapé (O5 de la finition 3), pour vérifier le lien
const viaText = (name, brand, via) => (via == null || !brand ? '' : !via ? `Aucun nom de ${brand} ne correspond aujourd'hui à « ${name} »` : via === brand ? `« ${via} », nom de la fiche` : `« ${via} », autre nom de ${brand}`)
// Qui a traité : le nom du compte (handled_by) ; le softphone est déjà dit par le résultat (A4)
const byText = (by) => (by && by !== 'softphone' ? `par ${by}` : '')
// Même libellé que l'en-tête du dossier : « 118 500 », « Support » ou « 118 500 et Support » (O12)
const lines = (r) => {
    const l = new Set(String(r.called ?? '').split(',').filter(Boolean).map((c) => (lineLabel(c) === '118 500' ? '118 500' : 'Support')))
    return l.size === 2 ? '118 500 et Support' : [...l][0] ?? '—'
}
const pager = computed(() => (L.data ? { page: L.data.page, last_page: L.data.last_page, total: L.data.total, per_page: L.data.per_page } : null))
const filtered = computed(() => !!(f.q.trim() || f.result.length))

// ─── Dossier en lecture seule ─────────────────────────────────────────────────
const O = reactive({ open: false, row: null, data: null, error: null, confirm: false, busy: false, err: '', conflict: false })
async function openRow(r) {
    Object.assign(O, { open: true, row: r, data: null, error: null, confirm: false, busy: false, err: '', conflict: false })
    try {
        const d = await api(`/data/brand-requests/dossier?ids=${encodeURIComponent(r.ids)}`)
        if (O.row !== r) return
        O.data = d
        // Ouverte par l'adresse : nom et nombre d'appels pris dans le dossier
        if (!r.name && d.name) O.row.name = d.name
        if (r.calls == null && d.calls) O.row.calls = d.calls.length
    } catch (e) {
        if (O.row === r) O.error = e.message
    }
}
const h = computed(() => O.data?.handled ?? null)
// La demande ouverte est dans l'adresse (?demande=, ses identifiants) : un lien copié ou un rechargement la rouvre
const urlDemande = useUrlParam('demande', () => (O.open ? O.row?.ids : null))
if (urlDemande) openRow(reactive({ ids: urlDemande, name: '', calls: null }))
async function reopen() {
    O.busy = true
    O.err = ''
    O.conflict = false
    try {
        const r = await api('/data/brand-requests/reopen', 'POST', { ids: O.row.ids.split(',').map(Number) })
        if (r.status === 409) {
            Object.assign(O, { err: 'Elle a déjà été rouverte.', conflict: true })
            return
        }
        O.open = false
        load()
        emit('reopened')
    } catch (e) {
        O.err = e.message
    } finally {
        O.busy = false
    }
}
// Même texte qu'À traiter : non transcrite, jamais nommée, ou la réplique du nom (O9)
const quoteText = (c) => {
    const qt = quoteOf(c)
    if (qt) return `«\u00a0${qt}\u00a0»`
    if (c.transcript === null) return Date.now() - new Date(c.at).getTime() > 7 * 864e5 ? "Non transcrite : l'appel date de plus de 7 jours." : 'Pas encore transcrite.'
    return c.transcript.length ? "Marque jamais nommée dans l'appel." : 'Transcription vide : aucune parole reconnue.'
}
const quoteOf = (c) => c.transcript?.find((l) => c.audio_at != null && Math.abs(l.s - c.audio_at) < 0.05)?.t ?? null
const key = (c) => `brq-h-${c.id}`
let seekTo = null
function listen(c) {
    if (!c.record) return
    if (player.item?.key === key(c)) return toggle()
    seekTo = c.audio_at != null ? Math.max(0, c.audio_at - 2) : 0
    play({ key: key(c), url: c.record, title: O.data?.name ?? c.name, sub: `${agentName(c.agent)} · ${dayTime(c.at)}` })
}
watch(() => player.duration, (d) => {
    if (d && seekTo != null) {
        seek(seekTo)
        seekTo = null
    }
})
const on = (c) => player.item?.key === key(c) && player.playing
// Même libellé que la colonne Résultat du tableau (N12)
const what = computed(() => {
    const x = h.value
    if (!x) return ''
    return resultLabel(x.status === 'ignored' ? 'ignored' : x.status === 'created' ? 'created' : x.by === 'softphone' ? 'softphone' : 'linked')
})

// États pour les captures et les contrôles (déclarés par la page, hors production) : rien n'est écrit en base
const UI_STATES = {
    'confirmer-rouvrir': async () => {
        await until(() => L.data?.items.length)
        openRow(L.data.items[0])
        await until(() => O.data)
        O.confirm = true
    },
    recherche: async () => {
        await until(() => L.data)
        f.q = 'assurance'
        await new Promise((r) => setTimeout(r, 300))
        await until(() => !L.loading)
    },
    vide: async () => {
        await until(() => L.data)
        f.q = 'zzqxw'
        await new Promise((r) => setTimeout(r, 300))
        await until(() => !L.loading)
    },
    chargement: async () => {
        await until(() => L.data)
        Object.assign(L, { data: null, error: null })
    },
    erreur: async () => {
        await until(() => L.data)
        Object.assign(L, { data: null, error: 'HTTP 500' })
    },
    // Liste déjà affichée, rechargement en échec : la note sous le tableau
    'erreur-rechargement': async () => {
        await until(() => L.data)
        L.error = 'HTTP 500'
    },
    // Fenêtre d'une demande traitée qui ne se charge pas
    'erreur-dossier': async () => {
        await until(() => L.data?.items.length)
        openRow(L.data.items[0])
        Object.assign(O, { data: null, error: 'HTTP 500' })
    },
    // Rouvrir refusé par le serveur (réponse simulée, rien n'est envoyé)
    'erreur-rouvrir': async () => {
        await until(() => L.data?.items.length)
        openRow(L.data.items[0])
        await until(() => O.data)
        Object.assign(O, { confirm: true, err: 'HTTP 500' })
    },
    // Groupe appelé sur les deux lignes, en tête (simulé dans la page) : la colonne Ligne à sa plus grande largeur (O5)
    'deux-lignes': async () => {
        await until(() => L.data?.items.length)
        L.data.items[0].called = '118500,0899190201'
    },
}
defineExpose({ uiStates: Object.keys(UI_STATES), setUiState: (n) => UI_STATES[n]() })
</script>

<template>
    <div class="ht">
        <div class="ht-bar">
            <SearchField v-model="f.q" class="ht-q" width="100%" placeholder="Nom tapé ou marque" label="Chercher une demande traitée" />
            <FilterPills :filters="f" :fields="FIELDS" :options="{}" :duration="false" />
        </div>

        <section class="ui-block">
            <div class="ui-sec">
                <h2 class="ui-h2">Demandes traitées</h2>
                <span class="ui-sec-sub">{{ L.data ? `${plural(L.data.total, 'demande', 'demandes')} · les plus récentes d'abord` : '' }}</span>
            </div>
            <!-- Erreur de chargement : un message du kit (Notice) à la place du tableau ; erreur de rechargement : au-dessus de la liste gardée (D4) -->
            <Notice v-if="L.error" tone="error" :text="L.data ? 'Impossible de recharger la liste ; celle affichée est la dernière reçue.' : 'Impossible de charger les demandes traitées.'" action="Réessayer" :busy="L.loading" :closable="false" :title="`Réponse du serveur : ${errText(L.error)}`" @act="load" />
            <div v-if="!L.error || L.data" class="ui-card" data-shot="dossier-traite" data-shot-click="tr.r-link >> nth=0">
                <ListTable :cols="cols" :rows="L.data?.items ?? null" row-key="ids" :pager="pager" :per-pages="[50, 100, 250, 500]" :busy="L.loading" :empty="filtered ? 'Aucune demande traitée avec ces filtres.' : 'Aucune demande traitée.'" :skeleton="8" fixed link @row="openRow" @page="(p) => (f.page = p)" @per-page="setPer">
                    <template #c-at="{ r }"><div class="v">{{ dayTime(r.at) }}</div></template>
                    <template #c-by="{ r }"><div class="v ct" :title="r.by ?? ''" data-ui-ok><span>{{ r.by === 'softphone' ? 'softphone' : r.by_name ?? '—' }}</span></div></template>
                    <template #c-name="{ r }"><div class="v lbl ct" :title="r.name" data-ui-ok><span>{{ r.name }}</span></div></template>
                    <template #c-lines="{ r }"><div class="v">{{ lines(r) }}</div></template>
                    <template #c-result="{ r }"><div class="v">{{ resultLabel(r.result) }}</div></template>
                    <template #c-brand="{ r }"><div class="v ct" :title="[r.brand?.name, r.via != null ? `Reconnue par le softphone : ${viaText(r.name, r.brand?.name, r.via)}` : ''].filter(Boolean).join('\n')" data-ui-ok><span>{{ r.brand?.name ?? '—' }}</span></div></template>
                    <template #c-added="{ r }"><div class="v ct" :title="r.added.join('\n')" data-ui-ok><span>{{ r.added.length ? r.added.join(', ') : '—' }}</span></div></template>
                    <template #c-calls="{ r }"><div class="v">{{ nf(r.calls) }}</div></template>
                </ListTable>
            </div>
        </section>
    </div>

    <DetailDialog v-model:open="O.open" :title="O.row?.name || (O.data && !h ? 'Demande' : '')" :sub="O.row?.calls != null ? plural(O.row.calls, 'appel', 'appels') : ''" fit link>
        <template v-if="h && !O.confirm" #actions><button type="button" class="ui-btn" @click="O.confirm = true">Rouvrir</button></template>
        <div class="hd">
            <Notice v-if="O.error" tone="error" text="Impossible de charger la demande." action="Réessayer" :closable="false" :title="`Réponse du serveur : ${errText(O.error)}`" @act="openRow(O.row)" />
            <template v-else-if="!O.data"><div class="ui-sk" style="height: 200px" /></template>
            <!-- Lien vers une demande inconnue, ou rouverte depuis -->
            <Notice v-else-if="!h" :text="O.data.gone !== undefined ? 'Aucune demande avec ce lien.' : 'Cette demande a été rouverte : elle est dans « À traiter ».'" :closable="false" />
            <template v-else>
                <div v-if="O.confirm" class="hd-c">
                    <p class="hd-q">Rouvrir cette demande ?</p>
                    <ul>
                        <li>Elle revient dans « À traiter » ({{ plural(O.data.calls.length, 'appel', 'appels') }}).</li>
                        <li v-if="h.added.length && h.brand">Les autres noms ajoutés sont retirés de {{ h.brand.name }} : {{ h.added.join(', ') }}.</li>
                        <li v-if="h.used_since">Ces noms ont servi depuis : {{ plural(h.used_since, 'demande associée', 'demandes associées') }} par le softphone sur ces noms.</li>
                        <li v-if="h.created?.deletable">La marque {{ h.created.name }}, créée par cette demande, est supprimée : elle n'a eu ni transfert ni autre demande depuis.</li>
                        <li v-else-if="h.created">La marque {{ h.created.name }} reste active : {{ plural(h.created.transfers, 'transfert', 'transferts') }} et {{ plural(h.created.others, 'autre demande', 'autres demandes') }} depuis sa création.</li>
                        <!-- L'association n'a peut-être rien changé à la fiche : la phrase ne dit que ce que Rouvrir ne fait pas (O9) -->
                        <li v-if="h.brand && h.status === 'linked'">Rouvrir ne touche ni au Transfert, ni au numéro, ni à l'activation de la fiche.</li>
                    </ul>
                    <Notice v-if="O.err" class="hd-err" tone="error" :text="O.conflict ? O.err : 'Impossible de rouvrir la demande.'" :action="O.conflict ? '' : 'Réessayer'" :busy="O.busy" :closable="false" :title="O.conflict ? '' : `Réponse du serveur : ${errText(O.err)}`" @act="reopen" />
                    <div class="hd-a">
                        <button type="button" class="ui-btn" :disabled="O.busy" @click="O.confirm = false">Annuler</button>
                        <button type="button" class="ui-btn primary" :disabled="O.busy" @click="reopen">{{ O.busy ? 'Réouverture…' : 'Rouvrir' }}</button>
                    </div>
                </div>
                <dl class="ui-facts">
                    <div><dt>Résultat</dt><dd>{{ what }}</dd></div>
                    <div v-if="h.brand"><dt>Marque</dt><dd>{{ h.brand.name }}<template v-if="!h.brand.enabled"> (désactivée)</template> · <a :href="`/brands/${h.brand.id}/edit`" target="_blank" class="ui-lnk">fiche <ExternalLink :size="11" :stroke-width="2" /></a></dd></div>
                    <div v-if="h.via != null && h.brand"><dt>Nom reconnu</dt><dd :class="!h.via && 'ui-muted'">{{ viaText(O.row?.name, h.brand.name, h.via) }}</dd></div>
                    <div><dt>Traitée le</dt><dd>{{ [dayTime(h.at), byText(h.by)].filter(Boolean).join(' ') }}</dd></div>
                    <div v-if="h.brand"><dt>Autres noms ajoutés</dt><dd>{{ h.added.length ? h.added.join(', ') : 'aucun' }}</dd></div>
                    <div v-if="O.data.heard?.main"><dt>Nom entendu</dt><dd>{{ O.data.heard.main }}</dd></div>
                </dl>
                <section>
                    <h4 class="ui-dlg-h4">Ce qu'a dit le client</h4>
                    <div class="hd-calls">
                        <div v-for="c in O.data.calls" :key="c.id" class="hd-call">
                            <button type="button" class="ui-btn icon sm" :class="on(c) && 'on'" :disabled="!c.record" :aria-label="on(c) ? 'Pause' : 'Écouter'" @click="listen(c)"><Pause v-if="on(c)" :size="13" /><Play v-else :size="13" /></button>
                            <div>
                                <div class="hd-m">{{ dayTime(c.at) }} · {{ lineLabel(c.called) }} · {{ agentName(c.agent) }}<template v-if="c.name !== O.row?.name"> · tapé «&nbsp;{{ c.name }}&nbsp;»</template></div>
                                <div class="hd-t" :class="!quoteOf(c) && 'ui-muted'">{{ quoteText(c) }}</div>
                            </div>
                        </div>
                    </div>
                </section>
            </template>
        </div>
    </DetailDialog>
    <AudioBar />
</template>

<style scoped>
.ht { display: flex; flex-direction: column; gap: 44px; }
.ht-bar { display: flex; align-items: center; gap: 12px; }
.ht-q { width: 280px; flex: none; }
.ht-bar :deep(.filters) { flex: 1; min-width: 0; }
/* Texte trop long : coupé « … » à la largeur de la case (colonnes fixes), entier dans l'infobulle ; une seule ligne montrée
   (le reste passe à la ligne, masqué : rien ne dépasse la case en largeur) */
/* Même hiérarchie que le tableau Marques (N3 de la finition 3) : la demande en --tx, les autres colonnes de texte en --tx-2,
   les chiffres en --tx ; « — » et zéros en --tx-4 (ListTable) */
.ui-card :deep(td.l:not(.id) .v:not(.nil)) { color: var(--tx-2); }
.ct > span { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 1; overflow: hidden; white-space: normal; word-break: break-all; }
.hd { display: flex; flex-direction: column; gap: 22px; width: 640px; max-width: 100%; box-sizing: border-box; padding: 18px 20px 24px; }
.ui-facts { --facts-lw: 132px; }
.ui-facts > div { gap: 12px; }
.ui-facts .ui-lnk { display: inline-flex; align-items: center; gap: 3px; }
.hd-calls { display: flex; flex-direction: column; gap: 12px; }
.hd-call { display: flex; align-items: flex-start; gap: 10px; }
.hd-m { font-size: 12.5px; line-height: 26px; color: var(--tx-3); }
.hd-t { font-size: 13px; color: var(--tx); }
.hd-t.ui-muted { color: var(--tx-3); }
.hd-call .ui-btn { flex: none; }
.hd-c { padding: 14px 16px; border: 1px solid var(--line-2); border-radius: 9px; background: var(--bg-sub); }
.hd-q { margin: 0 0 8px; font-weight: 600; }
.hd-c ul { margin: 0; padding-left: 18px; display: grid; gap: 4px; color: var(--tx-2); }
.hd-a { display: flex; gap: 8px; margin-top: 12px; }
.hd-err { margin-top: 12px; }
@media (max-width: 900px) {
    .ht { gap: 32px; }
    .ht-bar { flex-direction: column; align-items: stretch; }
    .ht-q { width: 100%; }
    .hd { padding: 14px; }
    .ui-facts { --facts-lw: 110px; }
}
</style>
