<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, watch } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { ChevronRight, Phone, Plus } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import FilterPills from '@/components/kit/FilterPills.vue'
import ListTable from '@/components/kit/ListTable.vue'
import Notice from '@/components/kit/Notice.vue'
import SearchField from '@/components/kit/SearchField.vue'
import Toggle from '@/components/kit/Toggle.vue'
import { useBrandRequests } from '@/composables/useBrandRequests'
import { useFilters } from '@/composables/useFilters'
import { call as callNumber, normalizeNumber } from '@/composables/useSoftphone'
import { formatPhone } from '@/lib/calls'
import { useMediaQuery } from '@vueuse/core'
import { api, errText, ms, nf, plural, typeLabel, until } from '@/lib/marques'

/**
 * Marques : les fiches vers lesquelles les agents transfèrent (table brands, lue par le poste des agents).
 * Liste (ListTable) : un clic sur la ligne ouvre la fiche. Transfert et Message avant transfert se règlent aussi dans le
 * tableau, par interrupteur (demande du propriétaire, 2/12, qui prime sur N4) : enregistrés tout de suite. Filtres de vérification : Transfert sans numéro,
 * numéro non comparable, même nom ou même numéro qu'une autre fiche, autres noms ajoutés depuis une demande.
 * Plan : docs/refonte/marques/plan.md § 10.
 */
const props = defineProps({ types: { type: Array, default: () => [] } })

const { filters: f } = useFilters({ search: '', enabled: [], type: [], country: [], phonenumber: [], can_transfer: [], transfer_announcement: [], check: [], sort: '', dir: 'asc', page: 1, per: 50 }, () => load(), 250)
const L = reactive({ data: null, error: null, loading: false })
const S = reactive({ data: null })
let req = 0
async function load() {
    const id = ++req
    L.loading = true
    try {
        const p = {
            search: f.search, enabled: f.enabled[0] ?? '', type: f.type.join(','), country: f.country.join(','), phonenumber: f.phonenumber[0] ?? '',
            can_transfer: f.can_transfer[0] ?? '', transfer_announcement: f.transfer_announcement[0] ?? '', check: f.check[0] ?? '',
            ...(f.sort ? { sort: f.sort, dir: f.dir } : {}), page: f.page, per_page: f.per,
        }
        const j = await api(`/data/brands?${new URLSearchParams(Object.entries(p).filter(([, v]) => v !== '' && v != null))}`)
        if (id !== req) return
        L.data = j
        L.error = null
    } catch (e) {
        if (id === req) L.error = e.message
    } finally {
        if (id === req) L.loading = false
    }
}
watch(() => [f.search, f.enabled.join(), f.type.join(), f.country.join(), f.phonenumber.join(), f.can_transfer.join(), f.transfer_announcement.join(), f.check.join(), f.sort, f.dir, f.per], () => (f.page = 1))
const loadStats = () => api('/data/brands/stats').then((j) => (S.data = j)).catch(() => {})

const YES_NO = [{ value: 'yes', label: 'oui' }, { value: 'no', label: 'non' }]
const FIELDS = computed(() => [
    { k: 'enabled', label: 'Statut', fixed: [{ value: 'yes', label: 'activées' }, { value: 'no', label: 'désactivées' }], single: true },
    { k: 'type', label: 'Type', fixed: props.types.map((t) => ({ value: t, label: typeLabel(t) })), search: true },
    { k: 'country', label: 'Pays', fixed: [{ value: 'FR', label: 'France' }, { value: 'BE', label: 'Belgique' }, { value: 'DE', label: 'Allemagne' }] },
    { k: 'phonenumber', label: 'Numéro', fixed: [{ value: 'yes', label: 'avec numéro' }, { value: 'no', label: 'sans numéro' }], single: true },
    { k: 'can_transfer', label: 'Transfert', fixed: YES_NO, single: true },
    { k: 'transfer_announcement', label: 'Message avant transfert', fixed: YES_NO, single: true },
    { k: 'check', label: 'À revoir', single: true, fixed: [
        { value: 'no_number_transfer', label: 'Transfert sans numéro' },
        { value: 'bad_number', label: 'Numéro non comparable' },
        { value: 'same_name', label: "Même nom qu'une autre fiche" },
        { value: 'same_number', label: "Même numéro qu'une autre fiche" },
        { value: 'from_request', label: 'Autres noms ajoutés depuis une demande' },
    ] },
])
const onlySearch = () => !!f.search && !['enabled', 'type', 'country', 'phonenumber', 'can_transfer', 'transfer_announcement', 'check'].some((k) => f[k].length)
const emptyText = computed(() => (!filtered.value ? 'Aucune marque.' : onlySearch() ? `Aucune marque pour « ${f.search} ».` : f.search ? `Aucune marque pour « ${f.search} » avec ces filtres.` : 'Aucune marque avec ces filtres.'))
const filtered = computed(() => !!(f.search || ['enabled', 'type', 'country', 'phonenumber', 'can_transfer', 'transfer_announcement', 'check'].some((k) => f[k].length)))

// Colonnes à largeur fixe (ListTable fixed) : la grille ne bouge ni d'un filtre, ni d'un tri, ni du chargement à la liste ; un
// texte trop long finit par « … » à la largeur de la case, entier dans l'infobulle. Nom prend le reste (D2, D3, N3).
// « Désactivée » est une étiquette à côté du nom, comme dans les candidates des Marques demandées (la colonne Statut n'écrivait
// que ce mot) ; le filtre Statut reste.
// Finition 3 : « Transferts 30 j » sur une ligne, comme les tableaux du dossier (N9, 87 px de texte) ; Numéro de transfert
// élargi de 8 px pour que le numéro ne se coupe pas devant le bouton Appeler, désormais entier (D1, N1).
const mid = useMediaQuery('(max-width: 1399px)')
const narrow = useMediaQuery('(max-width: 900px)')
const COLS = computed(() => [
    { k: 'name', label: 'Nom', l: true, sort: 'name', dir0: 'asc' },
    { k: 'aliases', label: 'Autres noms', l: true, w: mid.value ? '130px' : '140px', tip: 'Noms sous lesquels le softphone trouve aussi la marque' },
    { k: 'type', label: 'Type', l: true, sort: 'type', dir0: 'asc', w: mid.value ? '110px' : '120px' },
    { k: 'country', label: 'Pays', l: true, sort: 'country', dir0: 'asc', w: '58px' },
    { k: 'phonenumber', label: 'Numéro de\ntransfert', l: true, w: mid.value ? '164px' : '168px' },
    { k: 'can_transfer', label: 'Transfert', l: true, sort: 'can_transfer', dir0: 'desc', w: '76px', tip: "L'agent peut transférer l'appel à la marque" },
    { k: 'transfer_announcement', label: 'Message avant\ntransfert', l: true, sort: 'transfer_announcement', dir0: 'desc', w: '112px', tip: 'Message lu au client avant le transfert (seulement si Transfert)' },
    { k: 'transfers_30d', label: 'Transferts 30 j', sort: 'transfers_30d', dir0: 'desc', w: mid.value ? '110px' : '116px', tip: 'Transferts des 30 derniers jours arrivés à la marque (sans ceux renvoyés au service interne), tests exclus. Fiches au même nom : comptés par numéro (communs si le numéro est aussi le même)' },
    { k: 'duration', label: 'Durée\nmoy. · méd.', sort: 'duration', dir0: 'desc', w: mid.value ? '100px' : '104px', tip: 'Durée des transferts des 30 derniers jours arrivés à la marque (sans ceux renvoyés au service interne) : moyenne · médiane. Tri sur la moyenne, fiches sans transfert en dernier' },
    // 901 à 1 399 px : pas de colonne ID (l'identifiant est dans l'infobulle de la ligne et dans l'adresse de la fiche)
    ...(mid.value && !narrow.value ? [] : [{ k: 'id', label: 'ID', sort: 'id', dir0: 'asc', w: '72px', tip: 'Identifiant de la fiche' }]),
])
// Téléphone : le nom puis les réglages (Transfert, Message) d'abord, le reste après (N5). Numéro et transferts passent sous le
// nom (seconde ligne) : en colonnes, le nom était coupé vers 13 caractères et le numéro débordait
const PHONE_ORDER = ['name', 'can_transfer', 'transfer_announcement', 'duration', 'aliases', 'type', 'country', 'id']
const cols = computed(() => (narrow.value
    ? PHONE_ORDER.map((k) => COLS.value.find((c) => c.k === k)).filter(Boolean).map((c) => (c.k === 'name' ? { ...c, w: '200px', sub: true } : c))
    : COLS.value))
// « 01 23 45 67 89 · 12 transferts » : la période (30 jours) et les transferts communs à des fiches jumelles dans l'infobulle
const phoneSub = (b) => `${b.phonenumber ? formatPhone(b.phonenumber) : 'sans numéro'} · ${plural(b.transfers_30d, 'transfert', 'transferts')}`
const phoneSubTip = (b) => `Transferts des 30 derniers jours arrivés à la marque${b.transfers_shared > 1 && b.transfers_30d ? `, communs à ${b.transfers_shared} fiches (même nom, même numéro)` : ''}`
// Tri : celui de l'adresse ; par défaut, le nom, flèche comprise. Seuls « Même nom » et « Même numéro » ont leur propre ordre
// (fiches groupées par la valeur en double, BrandController) : pas de flèche (N6 de la finition 3)
const OWN_ORDER = ['same_name', 'same_number']
const sort = computed({
    get: () => (f.sort ? { k: f.sort, dir: f.dir } : OWN_ORDER.includes(f.check[0]) ? null : { k: 'name', dir: 'asc' }),
    set: (v) => Object.assign(f, { sort: v.k, dir: v.dir }),
})
const pager = computed(() => (L.data ? { page: L.data.current_page, last_page: L.data.last_page, total: L.data.total, per_page: L.data.per_page } : null))
// Comptes de la base, seulement quand la liste est là : sous une erreur de chargement, ils contrediraient l'écran (O3)
const subtitle = computed(() => {
    const s = S.data
    if (!s || !L.data) return ''
    const base = `${plural(s.total, 'marque', 'marques')} · ${plural(s.total - s.active, 'désactivée', 'désactivées')} · ${nf(s.without_number)} sans numéro`
    // Avec une recherche ou un filtre : le compte trouvé d'abord (D11)
    return filtered.value ? `${nf(L.data.total)} sur ${base}` : base
})
const { count: requests, refresh: refreshRequests } = useBrandRequests()

const softphone = computed(() => !!usePage().props.softphone?.enabled)
const callable = (n) => softphone.value && !!normalizeNumber(n ?? '')
const aliasesShown = (b) => b.aliases.slice(0, 2)
const isFromRequest = (b, a) => f.check[0] === 'from_request' && b.from_request.includes(a)
// Transfert à oui sur une fiche sans numéro valide : impossible en pratique ; « oui » grisé, la raison en infobulle
const deadTransfer = (b) => b.can_transfer && !b.transferable

// Interrupteurs : PATCH /data/brands/{id}/flags (BrandController::flags). Mise à jour optimiste ; en cas de refus, la valeur
// revient et le message du serveur s'affiche au-dessus du tableau. Transfert ne passe à oui qu'avec un numéro valide
// (BrandPhone::transferable, même règle que le serveur) ; il peut toujours repasser à non. Message avant transfert est accepté
// par le serveur quelle que soit la valeur de Transfert : il reste cliquable, piste neutre (.idle) quand Transfert est à non.
const pending = reactive({})
const flagErr = reactive({ text: '' })
const transferLocked = (b) => !b.can_transfer && !b.transferable
async function setFlag(b, k, v) {
    if (pending[b.id]) return
    const old = b[k]
    b[k] = v
    pending[b.id] = true
    flagErr.text = ''
    try {
        const j = await api(`/data/brands/${b.id}/flags`, 'PATCH', { [k]: v })
        Object.assign(b, { can_transfer: j.brand.can_transfer, transfer_announcement: j.brand.transfer_announcement, updated_at: j.brand.updated_at })
    } catch (e) {
        b[k] = old
        flagErr.text = `${b.name} : ${k === 'can_transfer' ? 'Transfert' : 'Message avant transfert'} non modifié. ${errText(e.message)}`
    } finally {
        delete pending[b.id]
    }
}

onMounted(() => {
    loadStats()
    refreshRequests()
})

// États de la page pour les captures et les contrôles (ui:shots, ui:check), hors production : rien n'est écrit en base
if (import.meta.env.DEV) {
    const settle = async () => {
        await new Promise((r) => setTimeout(r, 400))
        await until(() => L.data && !L.loading)
    }
    const STATES = {
        'a-revoir': async () => {
            await until(() => L.data)
            f.check = ['no_number_transfer']
            await settle()
        },
        vide: async () => {
            await until(() => L.data)
            f.search = 'zzqxw'
            await settle()
        },
        chargement: async () => {
            await until(() => L.data)
            Object.assign(L, { data: null, error: null })
        },
        erreur: async () => {
            await until(() => L.data)
            Object.assign(L, { data: null, error: 'HTTP 500' })
        },
        // Liste déjà affichée, rechargement en échec : la liste reste, le message au-dessus
        'erreur-rechargement': async () => {
            await until(() => L.data)
            L.error = 'HTTP 500'
        },
        // Tri décroissant sur une autre colonne que le nom : flèche de tri vers le bas
        // Interrupteur en cours d'enregistrement sur la première ligne (bloqué), puis refus du serveur (message au-dessus)
        'interrupteur-en-cours': async () => {
            await until(() => L.data)
            pending[L.data.items[0].id] = true
        },
        'interrupteur-erreur': async () => {
            await until(() => L.data)
            flagErr.text = `${L.data.items[0].name} : Transfert non modifié. Sans numéro de transfert.`
        },
        tri: async () => {
            await until(() => L.data)
            Object.assign(f, { sort: 'type', dir: 'desc' })
            await settle()
        },
        // Tri sur une colonne calculée (toute la liste, BrandController::data) : le plus de transferts d'abord
        'tri-transferts': async () => {
            await until(() => L.data)
            Object.assign(f, { sort: 'transfers_30d', dir: 'desc' })
            await settle()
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
    <Head title="Marques" />
    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <h1 class="ui-h1">Marques</h1>
                <div class="ui-head-aside">
                    <a v-if="requests?.brands" href="/brands/requests" class="ui-more" :title="`${plural(requests.brands, 'demande de marque', 'demandes de marque')} à traiter`">Marques demandées : {{ nf(requests.brands) }}<ChevronRight :size="14" :stroke-width="2" /></a>
                    <a href="/brands/transfer-check" class="ui-btn">Vérifier les transferts</a>
                    <a href="/brands/create" class="ui-btn primary"><Plus :size="15" :stroke-width="2.2" />Nouvelle marque</a>
                </div>
            </div>

            <div class="bar">
                <SearchField v-model="f.search" placeholder="Nom, autre nom ou numéro" label="Chercher une marque : nom, autre nom ou numéro" />
                <FilterPills :filters="f" :fields="FIELDS" :options="{}" :duration="false" />
            </div>

            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">{{ filtered ? 'Marques trouvées' : 'Toutes les marques' }}</h2>
                    <span class="ui-sec-sub">{{ subtitle }}</span>
                </div>
                <!-- Erreur : le message du kit (Notice) ; au chargement, à la place du tableau ; au rechargement, au-dessus de la liste gardée (D4) -->
                <Notice v-if="L.error" tone="error" :text="L.data ? 'Impossible de recharger la liste ; celle affichée est la dernière reçue.' : 'Impossible de charger les marques.'" action="Réessayer" :busy="L.loading" :closable="false" :title="`Réponse du serveur : ${errText(L.error)}`" @act="load" />
                <Notice v-if="flagErr.text" tone="error" :text="flagErr.text" @close="flagErr.text = ''" />
                <div v-if="!L.error || L.data" class="ui-card br-card">
                    <ListTable
                        v-model:sort="sort"
                        :cols="cols"
                        :rows="L.data?.items ?? null"
                        :pager="pager"
                        :per-pages="[50, 100, 250, 500]"
                        :busy="L.loading"
                        :empty="emptyText"
                        :row-cls="(b) => !b.enabled && 'off'"
                        :row-tip="(b) => `Modifier la fiche ${b.name} (ID ${b.id})`"
                        fixed
                        link
                        @row="(b) => router.visit(`/brands/${b.id}/edit`)"
                        @page="(p) => (f.page = p)"
                        @per-page="(n) => (f.per = n)"
                    >
                        <template #c-name="{ r: b }"><div class="v nm" data-ui-ok><span class="lbl">{{ b.name }}</span><span v-if="!b.enabled" class="ui-tag sm" title="Invisible des agents">désactivée</span></div><div v-if="narrow" class="sub nm-sub" :title="phoneSubTip(b)" data-ui-ok>{{ phoneSub(b) }}</div></template>
                        <template #c-aliases="{ r: b }">
                            <div class="v al" :title="b.aliases.join('\n')" data-ui-ok>
                                <template v-if="b.aliases.length">
                                    <span class="al-t"><template v-for="(a, i) in aliasesShown(b)" :key="a">{{ i ? ', ' : '' }}{{ a }}<span v-if="isFromRequest(b, a)" class="ui-tag sm">demande</span></template></span>
                                    <span v-if="b.aliases.length > 2" class="ui-muted al-more">+{{ b.aliases.length - 2 }}</span>
                                </template>
                                <template v-else>—</template>
                            </div>
                        </template>
                        <template #c-type="{ r: b }"><div class="v" :title="b.type ?? ''" data-ui-ok>{{ typeLabel(b.type) || '—' }}</div></template>
                        <template #c-country="{ r: b }"><div class="v">{{ b.country || '—' }}</div></template>
                        <template #c-phonenumber="{ r: b }">
                            <!-- Numéro au bord de l'en-tête, puis le bouton Appeler du kit (.ui-btn.icon.sm), comme Numéros et le dossier
                                 d'une demande (D5, D6) ; numéro étranger : la raison en infobulle (N8) -->
                            <div class="v ph">
                                <span class="num" :title="b.phonenumber && softphone && !callable(b.phonenumber) ? 'Numéro étranger : pas d\'appel depuis le softphone' : ''">{{ b.phonenumber ? formatPhone(b.phonenumber) : '—' }}</span>
                                <button v-if="callable(b.phonenumber)" type="button" class="ui-btn icon sm" :title="`Appeler ${b.name} avec le softphone`" :aria-label="`Appeler ${b.name}`" @click.stop="callNumber(b.phonenumber)"><Phone :size="13" :stroke-width="2" /></button>
                            </div>
                        </template>
                        <!-- Interrupteurs : le clic n'ouvre pas la fiche (@click.stop) ; bloqué pendant l'enregistrement -->
                        <template #c-can_transfer="{ r: b }">
                            <div class="v sw" :title="transferLocked(b) ? 'Pas de numéro de transfert valide : Transfert ne peut pas passer à oui' : deadTransfer(b) ? 'Réglé à oui, mais la fiche n\'a pas de numéro de transfert valide : l\'appel ne peut pas être transféré' : ''" @click.stop>
                                <Toggle :model-value="b.can_transfer" :disabled="transferLocked(b) || !!pending[b.id]" :idle="deadTransfer(b)" :aria-label="`Transfert pour ${b.name}`" @update:model-value="(v) => setFlag(b, 'can_transfer', v)" />
                            </div>
                        </template>
                        <template #c-transfer_announcement="{ r: b }">
                            <div class="v sw" :title="b.can_transfer && !deadTransfer(b) ? '' : 'Lu seulement si Transfert'" @click.stop>
                                <Toggle :model-value="b.transfer_announcement" :disabled="!!pending[b.id]" :idle="!b.can_transfer || deadTransfer(b)" :aria-label="`Message avant transfert pour ${b.name}`" @update:model-value="(v) => setFlag(b, 'transfer_announcement', v)" />
                            </div>
                        </template>
                        <template #c-transfers_30d="{ r: b }"><div class="v" :title="b.transfers_shared > 1 ? `Transferts communs à ${b.transfers_shared} fiches (même nom, même numéro)` : ''">{{ nf(b.transfers_30d) }}<span v-if="b.transfers_shared > 1 && b.transfers_30d" class="ui-muted"> · {{ b.transfers_shared }} fiches</span></div></template>
                        <template #c-duration="{ r: b }"><div class="v">{{ b.transfer_avg_30d != null ? `${ms(b.transfer_avg_30d)} · ${ms(b.transfer_median_30d)}` : '—' }}</div></template>
                        <template #c-id="{ r: b }"><div class="v ui-muted">{{ b.id }}</div></template>
                    </ListTable>
                </div>
            </section>
        </div>
    </AppLayout>
</template>

<style scoped>
/* Recherche alignée sur la première rangée de filtres : la barre ne bouge pas quand une rangée de filtres actifs s'ajoute (N10) */
.bar { display: flex; align-items: flex-start; gap: 8px 12px; }
.bar :deep(.filters) { flex: 1; min-width: 0; }
/* Squelette à la hauteur d'une vraie rangée (une ligne de 19 px : 38 px avec le filet), D7 */
.br-card :deep(td .ui-sk) { margin: 2.5px 0; }
/* Nom et autres noms : coupés « … » à la largeur de la case (une ligne montrée, la suite masquée dessous : rien ne dépasse
   la case en largeur) ; l'étiquette « désactivée » toujours visible */
.nm { display: flex; align-items: baseline; gap: 6px; min-width: 0; }
.nm .lbl, .al-t { min-width: 0; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 1; overflow: hidden; white-space: normal; word-break: break-all; }
.br-card :deep(tr.off) .nm .lbl { color: var(--tx-3); }
.al { display: flex; align-items: baseline; gap: 6px; min-width: 0; }
.al-more { flex: none; }
.ui-tag.sm { flex: none; height: 17px; padding: 0 6px; margin-left: 4px; font-size: 11px; vertical-align: 1px; }
.nm .ui-tag.sm { margin-left: 0; align-self: center; }
/* Colonnes de texte à droite du nom en --tx-2 */
.br-card :deep(td.l:not(:first-child):not(.zero) .v:not(.nil)) { color: var(--tx-2); }
/* Interrupteur (zone de clic de 30 px) dans une rangée de 19 px : marges négatives, case non coupée, comme le bouton Appeler */
.br-card :deep(.lt td .v.sw) { overflow: visible; display: flex; align-items: center; height: 19px; }
.sw :deep(.kit-tg) { margin: -6px 0 -5px; }
/* Numéro puis bouton d'icône de 26 px dans une rangée de 19 px (marges négatives, comme Numéros). La case n'est pas coupée
   (la coupe des colonnes fixes de ListTable rognait le bouton en haut et en bas, D1 / N1 de la finition 3) : seul le numéro
   se coupe « … » s'il manque de place */
.br-card :deep(.lt td .v.ph) { overflow: visible; }
.ph { display: flex; align-items: baseline; gap: 4px; }
.ph .num { flex: 0 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-variant-numeric: tabular-nums; }
.ph .ui-btn { flex: none; align-self: flex-start; margin: -4px 0 -3px; }
.ui-head-aside .ui-more { text-decoration: none; white-space: nowrap; }
/* Téléphone : numéro et transferts sous le nom, sur une ligne */
.br-card :deep(td.l .sub.nm-sub) { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 1; overflow: hidden; word-break: break-all; font-variant-numeric: tabular-nums; }
@media (max-width: 900px) {
    .bar { flex-direction: column; align-items: stretch; }
    .bar :deep(.filters) { flex: none; }
}
/* Téléphone : « Vérifier les transferts » et « Nouvelle marque » sur une rangée, le lien des demandes au-dessus (D11, N10) */
@media (max-width: 600px) {
    .ui-head-aside { flex-basis: 100%; flex-wrap: wrap; justify-content: flex-end; }
    .ui-head-aside .ui-more { flex-basis: 100%; }
}
</style>
