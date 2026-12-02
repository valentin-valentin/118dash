<script setup>
import { computed, nextTick, onMounted, ref } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import { ArrowLeftRight, Calculator, ChevronLeft, ChevronRight, Link2, Minus, Pencil, Plus, SlidersHorizontal } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import CopyButton from '@/components/kit/CopyButton.vue'
import Notice from '@/components/kit/Notice.vue'
import ModelTable from '@/components/kit/ModelTable.vue'
import MovementsBlock from '@/components/sources/MovementsBlock.vue'
import MovementDialog from '@/components/sources/MovementDialog.vue'
import StatsLinkDialog from '@/components/sources/StatsLinkDialog.vue'
import VerifyDialog from '@/components/sources/VerifyDialog.vue'
import PcTags from '@/components/sources/PcTags.vue'
import SplitEditor from '@/components/sources/SplitEditor.vue'
import { useFilters } from '@/composables/useFilters'
import { useUrlParam } from '@/composables/useUrlParam'
import { NO_FP, SOLDE_TIP, pcTagWidths, serverNote, sharedWith, advance, day, de, dateTime, eur2, getJson, longDay, minutes, nf, sendFailure, variation } from '@/lib/sources'
import { CHARGE_AT, ERR, declareStates, linkStates, movementDialogStates, movementStates, splitStates, until, wait } from '@/lib/sourcesStates'

/**
 * Fiche d'une source (questions 1 à 6 du plan Sources) : son solde et celui de son partenaire, le dernier paiement et le
 * reverse accumulé depuis, ses mouvements, la vérification du solde, la répartition de ses numéros, ses réglages, les accès
 * à donner au partenaire. Les actions s'ouvrent dans une fenêtre, sur un seul niveau.
 */
const props = defineProps({ sourceId: { type: Number, required: true }, sourceName: { type: String, required: true } })
const { filters: f } = useFilters({ mv_kind: '', mv_source: '', mv_q: '', mv_from: '', mv_to: '', mv_sort: 'date', mv_dir: 'desc' })

const s = ref(null)
const loading = ref(false)
const error = ref('')
async function load() {
    loading.value = true
    try {
        s.value = await getJson(`/data/sources/${props.sourceId}`)
        error.value = ''
    } catch (e) {
        error.value = e.message
    } finally {
        loading.value = false
    }
}
onMounted(async () => {
    await load()
    if (location.hash === '#mouvements') nextTick(() => document.getElementById('mouvements')?.scrollIntoView())
    // Fenêtre dans l'adresse (?repartition=<id>, ?verifier=1) : après la création (?repartition=1), par un lien copié ou au
    // rechargement, elle se rouvre ; fermée, le paramètre disparaît (useUrlParam)
    if (s.value && urlSplit) nextTick(() => openSplit())
    else if (s.value?.balance_tracked && urlVerify) verifyOpen.value = true
})

// ─── Argent ──────────────────────────────────────────────────────────────────
// Montants au centime dans la fiche (plan D3) ; « — » et zéros en gris (T8) ; un solde négatif dit « avance versée » (O9).
const isNil = (v) => v === '—' || /^0(,00)?\s€$/.test(v)
const srcName = (id) => s.value?.sources.find((x) => x.id === id)?.name ?? ''
const balance = computed(() => {
    const x = s.value
    if (!x) return null
    const lp = x.last_payment
    const pp = x.partner?.last_payment
    const names = x.partner ? x.partner.names.join(' et ') : ''
    const vr = variation(x.reverse_7d, x.reverse_prev_7d)
    return {
        left: [
            // Solde non suivi (Interne) : « — », comme dans la liste (son 0 ne dit pas un solde nul ; revue O4, finition 2)
            { k: `Solde ${de(x.name)}`, v: x.balance_tracked ? eur2(x.solde) : '—', strong: true, sub: advance(x.solde), tip: x.balance_tracked ? SOLDE_TIP : `${x.name} est exclue du calcul du reverse : son solde ne bouge pas` },
            // « partenaire » partout : liste (« partenaire · 2 sources »), fiche, fenêtre de paiement (revue O5, tour 3)
            x.partner && { k: 'Solde du partenaire', v: eur2(x.partner.solde), sub: advance(x.partner.solde), tip: `Somme des soldes ${de(names)}` },
            // Interne : reverse non dû, en gris comme dans la liste, sans écart en % (son reverse est écrit une fois par jour :
            // les deux fenêtres ne sont pas valorisées de la même façon ; revue A2, finition 1)
            // Appels sans reverse calculé et reverse nul : « — », comme dans la liste (revue O1, finition 3)
            !x.balance_tracked ? { k: 'Reverse 7 jours', v: eur2(x.reverse_7d), off: true, sub: 'dépenses Google Ads', tip: `${x.name} : dépenses Google Ads, importées chaque nuit ; elles comptent dans le Bénéfice, pas dans un solde` }
                : x.reverse_unvalued ? { k: 'Reverse 7 jours', v: '—', tip: `Aucun reverse fixé pour ${x.name} : appels non valorisés` }
                : { k: 'Reverse 7 jours', v: eur2(x.reverse_7d), sub: vr?.text ?? '', tip: vr ? `Comparé : ${eur2(x.reverse_prev_7d)} (${vr.text}) ; 7 jours jusqu'à il y a 50 min (le reverse des appels plus récents n'est pas encore calculé), comparés aux 7 jours d'avant` : '7 jours jusqu\'à il y a 50 min ; aucun reverse les 7 jours d\'avant' },
        ].filter(Boolean),
        // Source dont le solde n'est pas suivi (Interne) : ni paiement ni reverse depuis, les rangées vides ne sont pas
        // écrites (revue N6, finition 1)
        right: !x.balance_tracked && !lp ? [] : [
            // Le montant dans la valeur, la date en gris à côté, comme « Reverse du partenaire » (revue D3, tour 3). Jamais payée :
            // « — » (règle unique du vide), l'infobulle le dit (revues O2, D6, finition 2)
            { k: 'Dernier paiement', v: lp ? eur2(lp.amount) : '—', sub: lp ? `le ${day(lp.at)}${lp.by ? ` · ${lp.by}` : ''}` : '', tip: lp ? 'Dernier paiement versé, hors transferts entre sources' : `Aucun paiement versé à ${x.name}` },
            // Reverse de la source et du partenaire depuis leur dernier paiement : même forme, la date en gris (revue O5, finition 2) ;
            // pas de rangée sans paiement : elle renverrait à un paiement qui n'existe pas (le solde dit alors tout le dû ; revue O2)
            lp && { k: `Reverse ${de(x.name)}`, v: eur2(x.reverse_since_payment), sub: `depuis le ${day(lp.at)}`, tip: `Reverse des appels ${de(x.name)} depuis son dernier paiement versé` },
            // Paiement du partenaire versé à une autre source : elle est nommée (revue D6, finition 2)
            pp && { k: 'Reverse du partenaire', v: eur2(x.partner.reverse_since_payment), sub: `depuis le ${day(pp.at)}${pp.source_id && pp.source_id !== x.id ? ` (${srcName(pp.source_id)})` : ''}`, tip: `Reverse des appels ${de(names)} depuis le dernier paiement versé à l'une d'elles (${eur2(pp.amount)} à ${srcName(pp.source_id) || 'l\'une d\'elles'} le ${day(pp.at)}) : on paie un partenaire` },
        ].filter(Boolean),
    }
})

// ─── Répartition des numéros ─────────────────────────────────────────────────
// Même ordre de colonnes que la liste (Attribués, Libres) ; « Tarif CA » : notre chiffre d'affaires par heure sur ce
// Provider · Company (réponse S10), pas un reverse : en dernier, en €/h.
const rate = (n) => `${nf(n, 2)} €/h`
const split = computed(() => {
    const x = s.value
    if (!x) return null
    // Pastilles colorées du Provider et de la company (slot « label » de ModelTable) ; clic sur une rangée : l'éditeur, le poids
    // de ce Provider · Company prend le focus (retour du propriétaire, 01/12)
    const rows = x.split.map((p) => ({
        key: p.pc_id, label: p.label, p, link: p.pc_id,
        cells: [
            { v: nf(p.weight) },
            { v: p.share != null ? `${nf(p.share, 0)} %` : '—' },
            { v: nf(p.assigned) },
            { v: nf(p.free), c: p.free ? sharedWith(p.shared_with) : '', tip: p.shared_with.length ? `Partagés avec ${p.shared_with.join(', ')}` : undefined },
            p.ca_rate != null ? { v: rate(p.ca_rate) } : p.ca_rate_pc != null ? { v: rate(p.ca_rate_pc), c: 'du Provider · Company' } : { v: '—' },
        ],
    }))
    const sum = (k) => x.split.reduce((a, p) => a + p[k], 0)
    // Ligne Total à partir de deux Provider · Company seulement : avec un seul, elle le répéterait (revue N9)
    return {
        cls: 'split-t',
        // En-tête sur une ligne (40 px), comme celui des Mouvements juste au-dessus : aucun libellé n'a besoin de deux lignes
        // (revue N4, finition 2)
        w2: false,
        first: 'Provider · Company',
        cols: [
            { label: 'Poids', tip: 'Ordre d\'essai : les Provider · Company sont essayés dans un ordre tiré au hasard selon leur poids ; un Provider · Company sans numéro libre passe au suivant. Le poids n\'est pas une exclusivité' },
            { label: 'Part', tip: 'Poids / somme des poids de la source : part des tirages où ce Provider · Company est essayé en premier' },
            { label: 'Attribués', tip: 'Numéros de ce Provider · Company que la source détient en ce moment' },
            { label: 'Libres', tip: 'Numéros libres de ce Provider · Company (ni attribués, ni dédiés à une autre source) ; « avec … » : les mêmes numéros servent aussi une source d\'un autre partenaire' },
            { label: 'Tarif CA', tip: 'Notre chiffre d\'affaires par heure de communication sur ce Provider · Company, fixé pour cette source, sinon celui du Provider · Company. Sans effet sur le reverse versé à la source' },
        ],
        // Part de la ligne Total : « — » (la somme des parts vaut toujours 100 % ; revue D10, finition 1)
        rows: rows.length > 1 ? [{ key: 'total', cls: 'r-total', label: 'Total', strong: true, cells: [{ v: nf(sum('weight')) }, { v: '—' }, { v: nf(sum('assigned')) }, { v: nf(sum('free')) }, { v: '—' }] }, ...rows] : rows,
        empty: 'Aucun Provider · Company : la source ne reçoit pas de numéro.',
    }
})

// ─── Réglages et accès ───────────────────────────────────────────────────────
const yesNo = (b) => (b ? 'Oui' : 'Non')
const dur = (v, d) => (v != null ? minutes(v) : d != null ? `${minutes(d)}, défaut` : 'défaut')
const settings = computed(() => {
    const x = s.value
    if (!x) return []
    const lim = x.max_concurrent_numbers
    return [
        { k: 'Reverse par appel', v: x.payout_call != null ? eur2(x.payout_call) : '—' },
        { k: 'Reverse par minute', v: x.payout_minute != null ? eur2(x.payout_minute) : '—' },
        { k: 'Durée d\'affichage', v: dur(x.display_duration_minutes, x.defaults.display), tip: 'Pendant ce temps, l\'API redonne le même numéro ; défaut : réglage général de l\'API d\'attribution' },
        { k: 'Durée réelle', v: dur(x.real_duration_minutes, x.defaults.real), tip: 'Le numéro reste à la source et routé vers nous, puis il est libéré ; défaut : réglage général de l\'API d\'attribution' },
        { k: 'Identifiant du visiteur exigé', v: yesNo(x.fingerprint), tip: 'L\'API exige un identifiant du visiteur (empreinte du navigateur ou adresse IP) : un numéro par visiteur ; sinon le même numéro pour tous' },
        { k: 'Limite de numéros', v: lim ?? '—', off: lim != null && !x.fingerprint, sub: lim != null && !x.fingerprint ? 'sans effet' : '', tip: lim != null && !x.fingerprint ? NO_FP : 'Numéros affichés en même temps pour la source, au plus' },
        { k: 'Seulement ses numéros dédiés', v: yesNo(x.only_dedicated_phonenumber), tip: 'La source ne reçoit que les numéros qui lui sont dédiés (page Numéros, « Source dédiée »)' },
        { k: 'Créée le', v: longDay(x.created_at) },
        // Pas un montant : avec « Créée le », hors du bloc Argent (revue N5, finition 3)
        { k: 'Dernier appel', v: x.last_call_at ? dateTime(x.last_call_at) : '—' },
    ]
})
const splitEd = ref(null)
// Sous-ligne « notre serveur seulement » du tableau Sources (même règle, même texte : lib/sources.js)
const srvNote = computed(() => (s.value ? serverNote(s.value.split, s.value.server) : null))
const splitW = computed(() => pcTagWidths(s.value?.split ?? []))
const openSplit = (pcId = null) => s.value && splitEd.value?.openFor(s.value, s.value.split, pcId)
// Après l'enregistrement : la répartition affichée tout de suite, puis la fiche rechargée (libres, partages)
function splitSaved({ split: rows }) {
    if (s.value) s.value.split = rows
    load()
}
const maskKey = (k) => (k && k.length > 10 ? `${k.slice(0, 4)}…${k.slice(-4)}` : k)

// ─── Fenêtres ────────────────────────────────────────────────────────────────
const mv = ref({ open: false, start: {} })
const openMove = (mode) => (mv.value = { open: true, start: { mode, sourceId: props.sourceId } })
const verifyOpen = ref(false)
const urlSplit = useUrlParam('repartition', () => (splitEd.value?.open ? props.sourceId : null))
const urlVerify = useUrlParam('verifier', () => (verifyOpen.value ? 1 : null))
const linkOpen = ref(false)
const mvKey = ref(0)
function afterMove() {
    load()
    mvKey.value++
}

// ─── États déclarés (captures et contrôles, développement seulement : lib/sourcesStates.js) ──────────────────
const mvBlock = ref(null)
const mvDlg = ref(null)
const verDlg = ref(null)
const linkDlg = ref(null)
const ready = () => until(() => s.value && !loading.value)
const MV = movementStates(mvBlock, f, true)
// Vérifier : ouvert, puis la réponse attendue ; « écart » : si le solde est juste, un écart de 1 710,50 € est posé dans la
// fenêtre (rien n'est envoyé) pour voir la ligne Écart, le message et « Remplacer le solde… »
const verify = async (fn, fetch = true) => {
    await ready()
    await until(() => verDlg.value)
    if (!fetch) verDlg.value.noFetch()
    verifyOpen.value = true
    await nextTick()
    await until(() => verDlg.value)
    return fn(verDlg.value)
}
// L'écart est posé sur le calcul (reverse et solde attendu + 1 710,50 €), pas sur le solde enregistré : celui-ci reste celui
// du reste de la page (revue O4, finition 1)
const gap = async (d) => {
    await until(() => d.r || d.error, 300000)
    if (d.r.matches) d.r = { ...d.r, reverse: d.r.reverse + 1710.5, expected_solde: d.r.expected_solde + 1710.5, difference: 1710.5, matches: false, untracked_period: null }
}
const VERIFY = {
    'verifier-calcul': () => verify(() => wait(1200), false),
    'verifier-erreur': () => verify((d) => { d.error = ERR }, false),
    'verifier-ecart': () => verify(gap),
    'verifier-confirmation': () => verify(async (d) => { await gap(d); d.step = 'confirm' }),
    'verifier-erreur-envoi': () => verify(async (d) => { await gap(d); d.step = 'confirm'; d.sendError = sendFailure('le solde', Object.assign(new Error(ERR), { errors: null }), 'remplacé') }),
}
declareStates({
    chargement: async () => { await ready(); s.value = null; error.value = '' },
    erreur: async () => { await ready(); s.value = null; error.value = ERR },
    // Jour chargé : maintenant figé au 19/10 20 h (Paris) sur la copie de la base (revues N1, O1, finition 1)
    charge: async () => { await ready(); s.value = await getJson(`/data/sources/${props.sourceId}?at=${CHARGE_AT}`) },
    ...MV.states,
    ...movementDialogStates(mvDlg, (mode) => openMove(mode), () => s.value?.sources ?? []),
    ...VERIFY,
    ...linkStates(linkDlg, () => (linkOpen.value = true)),
    ...splitStates(splitEd, () => openSplit()),
}, (n) => {
    if (n.startsWith('mv-') || n === 'motif-erreur') return MV.keep(n)
    if (n.startsWith('verifier-')) return !!s.value?.balance_tracked
    // Éditeur de répartition : sur une source qui a des Provider · Company
    if (n.startsWith('repartition')) return !!s.value?.split.length
    return true
})
</script>

<template>
    <Head :title="s?.name ?? sourceName" />
    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <div class="ttl">
                    <!-- Lien de retour : celui de la fiche d'appel (.ui-more ; revue D4, finition 1) -->
                    <Link href="/sources" class="ui-more"><ChevronLeft :size="14" :stroke-width="2" />Sources</Link>
                    <h1 class="ui-h1"><i v-if="s" class="ui-sw" :class="`c-${s.color}`" />{{ s?.name ?? sourceName }}</h1>
                </div>
                <div class="ui-head-aside">
                    <a :href="`/calls?source_id=${sourceId}`" class="ui-more">Ses appels<ChevronRight :size="14" :stroke-width="2" /></a>
                    <a :href="`/dashboard?source_id=${sourceId}`" class="ui-more">Ses affichages<ChevronRight :size="14" :stroke-width="2" /></a>
                    <Link :href="`/sources/${sourceId}/edit`" class="ui-btn"><Pencil :size="14" :stroke-width="2" />Modifier</Link>
                </div>
            </div>

            <Notice v-if="error" tone="error" :closable="false" action="Réessayer" :busy="loading" :text="`Impossible de charger la source : ${error}.`" @act="load" />

            <!-- Échec du chargement : le message seul, pas de squelettes qui attendent sans fin -->
            <template v-if="s || !error">

            <!-- ═══ Solde ═══ -->
            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">Argent</h2>
                    <div class="ui-sec-tools">
                        <!-- Les trois actions d'argent ensemble, dans le bloc Argent (revue D5) -->
                        <!-- Solde non suivi (Interne) : aucune action d'argent, le serveur les refuse (revues N6, A8, finition 1) -->
                        <template v-if="!s || s.balance_tracked">
                        <!-- Les deux sens d'un mouvement, avec les mots de la fenêtre (« − Débiter », « + Créditer ») -->
                        <button type="button" class="ui-btn" data-shot="debiter" :disabled="!s" @click="openMove('payment')"><Minus :size="14" :stroke-width="2" />Débiter</button>
                        <button type="button" class="ui-btn" data-shot="crediter" :disabled="!s" @click="openMove('credit')"><Plus :size="14" :stroke-width="2" />Créditer</button>
                        <button type="button" class="ui-btn" data-shot="transfert" :disabled="!s" @click="openMove('transfer')"><ArrowLeftRight :size="14" :stroke-width="2" />Transférer</button>
                        <button type="button" class="ui-btn" data-shot="verifier" :disabled="!s" @click="verifyOpen = true"><Calculator :size="14" :stroke-width="2" />Vérifier le solde</button>
                        </template>
                    </div>
                </div>
                <div class="ui-card pad" :class="loading && s && 'ui-dim'">
                    <div v-if="!balance" class="two"><div class="ui-sk" /><div class="ui-sk" /></div>
                    <div v-else class="two">
                        <!-- Précision d'une valeur (« le 5 oct. », « avance versée ») : gris, même taille, à la suite (revues D6, D8, A4) ;
                             téléphone : libellé au-dessus (.stack du kit ; revues N3, O6, finition 1) -->
                        <dl v-for="(col, i) in [balance.left, balance.right]" :key="i" class="ui-facts stack">
                            <div v-for="x in col" :key="x.k" :title="x.tip"><dt>{{ x.k }}</dt><dd :class="[x.strong && 'strong', (isNil(x.v) || x.off) && 'nil']">{{ x.v }}<template v-if="x.sub">{{ " " }}<span class="ui-muted">{{ x.sub }}</span></template></dd></div>
                        </dl>
                    </div>
                </div>
            </section>

            <!-- ═══ Répartition des numéros : juste sous l'argent, avant les mouvements (geste de tous les jours ; retour du propriétaire, 01/12) ═══ -->
            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">Répartition des numéros</h2>
                    <span v-if="srvNote" class="ui-sec-sub" :class="srvNote.neg && 'ui-neg'" :title="srvNote.tip">{{ srvNote.t }}</span>
                    <div class="ui-sec-tools">
                        <button type="button" class="ui-btn" data-shot="repartition" :disabled="!s" @click="openSplit()"><SlidersHorizontal :size="14" :stroke-width="2" />Modifier la répartition</button>
                        <a :href="`/phonenumbers?source_id=${sourceId}`" class="ui-more">Ses numéros<ChevronRight :size="14" :stroke-width="2" /></a>
                        <a :href="`/phonenumbers?only_source_id=${sourceId}`" class="ui-more">Ses numéros dédiés<ChevronRight :size="14" :stroke-width="2" /></a>
                    </div>
                </div>
                <div class="ui-card" :class="loading && s && 'ui-dim'" :style="splitW">
                    <div v-if="!split" class="skp"><div class="ui-sk" /><div class="ui-sk" /></div>
                    <ModelTable v-else :t="split" @row="openSplit">
                        <template #label="{ r }"><PcTags v-if="r.p" :p="r.p" /><div v-else class="lbl">{{ r.label }}</div></template>
                    </ModelTable>
                </div>
            </section>

            <!-- ═══ Mouvements ═══ -->
            <MovementsBlock ref="mvBlock" :f="f" :source-id="sourceId" :reload-key="mvKey" :first="10" :untracked="s && !s.balance_tracked ? s.name : ''" @changed="load" />

                <!-- ═══ Réglages ═══ -->
                <section class="ui-block">
                    <div class="ui-sec"><h2 class="ui-h2">Réglages</h2></div>
                    <div class="ui-card pad">
                        <div v-if="!s" class="ui-sk" />
                        <div v-else class="two">
                            <dl v-for="(col, i) in [settings.slice(0, 4), settings.slice(4)]" :key="i" class="ui-facts stack">
                                <div v-for="x in col" :key="x.k" :title="x.tip"><dt>{{ x.k }}</dt><dd :class="(isNil(x.v) || x.off) && 'nil'">{{ x.v }}<template v-if="x.sub">{{ " " }}<span class="ui-muted">{{ x.sub }}</span></template></dd></div>
                            </dl>
                        </div>
                    </div>
                </section>

                <!-- ═══ Accès du partenaire ═══ -->
                <section class="ui-block">
                    <div class="ui-sec">
                        <h2 class="ui-h2">Accès du partenaire</h2>
                        <div class="ui-sec-tools"><button type="button" class="ui-btn" data-shot="lien" :disabled="!s" @click="linkOpen = true"><Link2 :size="14" :stroke-width="2" />Lien de stats</button></div>
                    </div>
                    <div class="ui-card pad">
                        <div v-if="!s" class="ui-sk" />
                        <dl v-else class="ui-facts acc">
                            <div><dt>Documentation API</dt><dd><a :href="s.urls.doc" target="_blank" rel="noopener" class="ui-lnk">Documentation {{ de(s.name) }}</a><CopyButton :text="s.urls.doc" label="Copier le lien de la documentation" /></dd></div>
                            <div><dt>Page de stats</dt><dd><a :href="s.urls.stats" target="_blank" rel="noopener" class="ui-lnk">Page {{ de(s.name) }}</a><CopyButton :text="s.urls.stats" label="Copier le lien de la page de stats" /></dd></div>
                            <div v-if="s.partner"><dt>Page du partenaire</dt><dd><a :href="s.partner.url" target="_blank" rel="noopener" class="ui-lnk">Page {{ de(s.partner.names.join(' et ')) }}</a><CopyButton :text="s.partner.url" label="Copier le lien de la page du partenaire" /></dd></div>
                            <div><dt>Testeur API</dt><dd><a :href="s.urls.tester" class="ui-lnk">Tester l'API avec {{ s.name }}</a><CopyButton :text="s.urls.tester" label="Copier le lien du testeur" /></dd></div>
                            <div><dt>Clé API</dt><dd><span class="ui-mono" data-ui-ok>{{ maskKey(s.api_key) }}</span><CopyButton :text="s.api_key" label="Copier la clé API" /></dd></div>
                        </dl>
                    </div>
                </section>

            </template>

            <MovementDialog ref="mvDlg" v-model:open="mv.open" :sources="s?.sources ?? []" :partners="s?.partner ? [s.partner] : []" :start="mv.start" @done="afterMove" />
            <VerifyDialog ref="verDlg" v-model:open="verifyOpen" :source="s" @done="afterMove" />
            <StatsLinkDialog ref="linkDlg" v-model:open="linkOpen" :sources="s?.sources ?? []" :preselect="s?.partner?.ids ?? [sourceId]" />
            <SplitEditor ref="splitEd" :pcs="s?.pcs ?? []" :server="s?.server" @saved="splitSaved" />
        </div>
    </AppLayout>
</template>

<style scoped>
.ttl { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.ttl > .ui-more { align-self: flex-start; }
/* Actions centrées sur le titre, pas sur le lien de retour + titre (revue D19) */
.ui-head-aside { align-self: flex-end; margin-bottom: 2px; }
.ui-h1 .ui-sw { width: 12px; height: 12px; margin-right: 10px; border-radius: 3px; vertical-align: 3px; }
.two { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 8px 32px; }
.ui-facts { --facts-lw: 200px; }
/* La précision grise d'une valeur en gras (« avance versée ») reste en graisse normale */
.ui-facts dd .ui-muted { font-weight: 400; }
/* Un seul pas de rangée (celui des faits du thème) : le bouton Copier a la hauteur d'une ligne de texte (20 px) et se
   centre sur elle (revues D14, N16 ; D4, N3 du tour 3) */
.ui-facts dd :deep(.cp) { height: 20px; margin: 0; align-self: center; }
/* Accès : trois colonnes partagées par toutes les rangées (libellé, lien, Copier ; subgrid) : Copier à un x constant d'une
   rangée à l'autre, le lien se coupe en « … » sur téléphone (revues N5, N8) */
.acc { grid-template-columns: 200px minmax(0, max-content) auto; column-gap: 16px; }
.acc > div { grid-column: 1 / -1; grid-template-columns: subgrid; }
.acc dd { display: contents; }
.acc dd > :first-child { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.acc dd :deep(.cp) { justify-self: start; }
.skp { padding: 8px 20px; }
@media (max-width: 900px) {
    /* Les deux colonnes empilées gardent le pas des faits (6 px entre rangées) */
    .two { grid-template-columns: minmax(0, 1fr); row-gap: 6px; }
    .acc { grid-template-columns: 130px minmax(0, max-content) auto; column-gap: 8px; }
    .acc > div { grid-template-columns: subgrid; }
    .ui-head-aside { flex-wrap: wrap; margin-bottom: 0; }
}
/* Téléphone : Accès comme Argent et Réglages (.stack) : libellé au-dessus, le lien a toute la largeur, Copier à sa droite
   (revue D5, finition 2) */
@media (max-width: 600px) {
    .acc { grid-template-columns: minmax(0, max-content) auto; row-gap: 0; }
    .acc > div { gap: 0 8px; }
    .acc > div + div { margin-top: 6px; }
    .acc dt { grid-column: 1 / -1; }
}
</style>
