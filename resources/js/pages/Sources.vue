<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { ArrowLeftRight, ChevronDown, Link2, Plus } from 'lucide-vue-next'
import { useMediaQuery } from '@vueuse/core'
import AppLayout from '@/layouts/AppLayout.vue'
import Notice from '@/components/kit/Notice.vue'
import SearchField from '@/components/kit/SearchField.vue'
import MovementsBlock from '@/components/sources/MovementsBlock.vue'
import MovementDialog from '@/components/sources/MovementDialog.vue'
import StatsLinkDialog from '@/components/sources/StatsLinkDialog.vue'
import PcTags from '@/components/sources/PcTags.vue'
import SplitEditor from '@/components/sources/SplitEditor.vue'
import { useFilters } from '@/composables/useFilters'
import { useScrollFade } from '@/composables/useScrollFade'
import { TELON_TIP, day, de, eur0, eur2, getJson, minutes, nf, optionsParts, pcTagWidths, sharedWith, variation } from '@/lib/sources'
import { CHARGE_AT, ERR, declareStates, linkStates, movementDialogStates, movementStates, splitStates, until, wait } from '@/lib/sourcesStates'

/**
 * Sources : combien doit-on à chaque partenaire, quand l'a-t-on payé, à quel rythme le montant monte (bloc Soldes), et tous
 * les mouvements (bloc Mouvements). Clic sur une source : sa fiche /sources/{id}. Plan : docs/refonte/sources/plan.md.
 * Règles :
 *   - partenaire = sources de même nom sans chiffre final (au moins deux) : une rangée avec la somme, ses sources dessous ;
 *   - en bas, groupe « Solde nul » : les sources (ou partenaires) dont le solde vaut 0, actives ou non (revue O2) ;
 *   - Total = somme de tous les soldes affichés ; reverse 7 jours sans Interne, dont le reverse n'est pas dû (revue O1) ;
 *     libres : numéros distincts (un numéro peut servir plusieurs sources) ;
 *   - tri dans chaque niveau (partenaires, puis sources d'un partenaire), le groupe du bas reste en bas.
 */
const { filters: f } = useFilters({ q: '', sort: 'solde', dir: 'desc', mv_kind: '', mv_source: '', mv_q: '', mv_from: '', mv_to: '', mv_sort: 'date', mv_dir: 'desc' })

// Le tableau défile dans sa carte s'il ne tient pas (fondu à droite, colonne Source figée sur téléphone)
const { box, table: tableEl, scrolled, more } = useScrollFade()

const data = ref(null)
const loading = ref(false)
const error = ref('')
async function load() {
    loading.value = true
    try {
        data.value = await getJson('/data/sources')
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
})

// ─── Colonnes ────────────────────────────────────────────────────────────────
const GROUPS = [
    { label: 'Argent', span: 3 },
    { label: 'Numéros', span: 3 },
    // Réglages en une colonne (sans titre de groupe : la colonne porte le nom) : la répartition prend la place, le tableau
    // tient à 1 440 px sans rien perdre (retour du propriétaire, 01/12)
    { label: '', span: 1 },
]
const COLS = [
    { k: 'solde', label: 'Solde', sk: 116, sort: true, strong: true, gs: true, tip: 'Montant dû à la source : reverse de ses appels, plus les ajouts et les transferts reçus, moins les paiements et les transferts envoyés ; négatif : avance versée' },
    { k: 'last_payment', label: 'Dernier paiement', sk: 54, sort: true, w: true, tip: 'Dernier paiement versé, hors transferts entre sources' },
    { k: 'reverse', label: 'Reverse 7\u00a0jours', sk: 60, sort: true, ge: true, w: true, tip: 'Reverse des appels de la source sur 7 jours, jusqu\'à il y a 50 min (le reverse des appels plus récents n\'est pas encore calculé), comparé aux 7 jours d\'avant ; total sans Interne, dont le reverse n\'est pas dû' },
    // Répartition visible d'un coup d'œil, par les couleurs des Provider et des companies, et modifiable d'un clic (retour du
    // propriétaire, 01/12 : « ESSENTIEL », geste de tous les jours)
    { k: 'split', label: 'Répartition', sk: 250, gs: true, l: true, tip: 'Provider · Company de la source, avec leur part (poids / somme des poids) et leurs numéros libres. Le poids règle l\'ordre d\'essai, pas une exclusivité. Cliquer pour modifier' },
    { k: 'assigned', label: 'Attribués', sk: 17, tip: 'Numéros que la source détient en ce moment' },
    { k: 'free', label: 'Libres', sk: 87, ge: true, tip: 'Numéros libres chez ses Provider · Company (ni attribués, ni dédiés à une autre source) ; « avec … » : les mêmes numéros servent aussi une source d\'un autre partenaire' },
    { k: 'settings', label: 'Réglages', sk: 150, gs: true, l: true, tip: 'Reverse par appel · durée d\'affichage · durée réelle (défaut : réglage général de l\'API d\'attribution). Dessous, les options de l\'API : Visiteur exigé : un identifiant du visiteur (empreinte du navigateur ou adresse IP), un numéro par visiteur · N au plus : numéros affichés en même temps pour la source, sans effet si le visiteur n\'est pas exigé · Dédiés seuls : seulement les numéros qui lui sont dédiés' },
]
// La flèche et le premier mot restent ensemble : un en-tête coupé tient sur deux lignes (T5)
const first = (l) => (l.includes(' ') ? l.slice(0, l.indexOf(' ')) : l)
const rest = (l) => (l.includes(' ') ? l.slice(l.indexOf(' ')) : '')
const colCls = (c) => [c.gs && 'gs', c.ge && 'ge', c.strong && 'strong']
// En-têtes longs : toujours sur deux lignes, coupés après le premier mot (T5 ; revue D6, finition 3). « Durée d'affichage » et
// « Durée réelle » écrits de la même façon, comme dans la fiche (revue N4, finition 3). sk : largeur du squelette, celle des
// valeurs mesurée sur la liste chargée, pour que les colonnes ne bougent pas à l'arrivée des données (revue D6, finition 3).
// Tri d'une colonne de chiffres : la flèche devant le libellé, dans la marge (.sort-i.pre, la règle d'Appels et de ListTable) :
// le libellé garde le bord droit de ses valeurs (T6) et la colonne ne s'élargit pas au tri (revue D1, finition 2)

// ─── Lignes ──────────────────────────────────────────────────────────────────
const nil = (s) => Math.abs(s.solde) < 0.005
const sortVal = (k, list) => {
    if (k === 'name') return list[0].name.toLowerCase()
    if (k === 'solde') return list.reduce((a, s) => a + s.solde, 0)
    if (k === 'reverse') return list.reduce((a, s) => a + s.reverse_7d, 0)
    if (k === 'last_payment') return Math.max(0, ...list.map((s) => (s.last_payment ? new Date(s.last_payment.at).getTime() : 0)))
    return 0
}
function sortList(list, key = (x) => [x]) {
    const k = f.sort
    const dir = f.dir === 'asc' ? 1 : -1
    return [...list].sort((a, b) => {
        const x = sortVal(k, key(a))
        const y = sortVal(k, key(b))
        return (x < y ? -1 : x > y ? 1 : 0) * dir || key(a)[0].name.localeCompare(key(b)[0].name, 'fr')
    })
}
function setSort(k) {
    if (f.sort === k) f.dir = f.dir === 'desc' ? 'asc' : 'desc'
    else Object.assign(f, { sort: k, dir: k === 'name' ? 'asc' : 'desc' })
}

function revCell(cur, prev) {
    const vr = variation(cur, prev)
    return { v: eur0(cur), d: vr ? vr.text : '', tip: vr ? `Comparé : ${eur0(prev)} (${vr.text})` : prev ? undefined : 'Aucun reverse les 7 jours d\'avant' }
}
// Interne : reverse affiché en gris, il n'est pas dû (son solde ne bouge pas, réponse S2 ; revue O1). Ce sont les dépenses
// Google Ads, importées chaque nuit, comptées dans le Bénéfice (décision du propriétaire, 01/12)
const NOT_DUE = (s) => `${s.name} : dépenses Google Ads, importées chaque nuit ; elles comptent dans le Bénéfice, pas dans un solde`
// Appels sans reverse calculé (aucun reverse fixé) et reverse nul : « — », pas « 0 € » (« rien gagné ») ; « 0 € » reste pour une
// fenêtre sans appel ou des appels valorisés à 0 (revue O1, finition 3)
const UNVALUED = (name) => ({ v: '—', d: '', tip: `Aucun reverse fixé pour ${name} : appels non valorisés` })
const tracked = (list) => list.filter((s) => s.balance_tracked)
// Solde négatif : « avance versée » dessous, comme la fiche (revues O9 ; N6, finition 2)
const adv = (n) => (n < -0.5 ? 'avance versée' : '')
// Interne : solde non suivi, « — » (son 0 ne dit pas un solde nul ; revue O4, finition 2)
const UNTRACKED = (s) => `${s.name} est exclue du calcul du reverse : son solde ne bouge pas`
function sourceCells(s) {
    const lp = s.last_payment
    return [
        s.balance_tracked ? { v: eur0(s.solde), d: adv(s.solde) } : { v: '—', tip: UNTRACKED(s) },
        lp ? { v: day(lp.at), d: eur0(lp.amount), tip: lp.by ? `Saisi par ${lp.by}` : undefined } : { v: '—', tip: 'Aucun paiement versé' },
        // Interne : gris, sans écart en % (reverse écrit une fois par jour : fenêtres pas valorisées pareil ; revue A2, finition 1)
        !s.balance_tracked ? { v: eur0(s.reverse_7d), d: 'Google Ads', off: true, tip: NOT_DUE(s) } : s.reverse_unvalued ? UNVALUED(s.name) : revCell(s.reverse_7d, s.reverse_prev_7d),
        s.split.length ? { split: s.split, l: true } : { split: [], v: '—', l: true, tip: `Aucun Provider · Company : ${s.name} ne reçoit pas de numéro. Cliquer pour en ajouter` },
        { v: nf(s.assigned) },
        // Aucun libre : rien à partager, pas de « avec … » (Interne et Test 3 : TelOn, revue O2, tour 3)
        { v: nf(s.free), d: s.free ? sharedWith(s.free_shared) : '', tip: s.free && s.free_shared.length ? `Partagés avec ${s.free_shared.join(', ')}` : undefined },
        settingsCell(s),
    ]
}
function partnerCells(list, p) {
    const lp = list.map((s) => s.last_payment).filter(Boolean).sort((a, b) => b.at.localeCompare(a.at))[0]
    const sum = (k) => list.reduce((a, s) => a + s[k], 0)
    return [
        { v: eur0(sum('solde')), d: adv(sum('solde')) },
        lp ? { v: day(lp.at), d: eur0(lp.amount) } : { v: '—', tip: 'Aucun paiement versé' },
        !sum('reverse_7d') && list.some((s) => s.reverse_unvalued) ? UNVALUED(list.map((s) => s.name).join(', ')) : revCell(sum('reverse_7d'), sum('reverse_prev_7d')),
        { v: '—', l: true, tip: 'Répartition propre à chaque source : voir ses sources' },
        { v: nf(sum('assigned')) },
        { v: nf(p.free), d: p.free ? sharedWith(p.shared) : '', tip: `Numéros distincts : un même numéro ne compte qu'une fois${p.shared.length ? ` ; partagés avec ${p.shared.join(', ')}` : ''}` },
        { v: '—', l: true },
    ]
}
// Réglages d'une source sur deux lignes : reverse par appel · durée d'affichage · durée réelle ; dessous, les durées prises par
// défaut (la valeur reste écrite comme une autre : elle est bien réelle, revue N7 de la finition 2) et les options de l'API
function settingsCell(s) {
    const D = data.value.defaults
    const dur = (v, def, name) => (v != null ? { t: minutes(v), tip: name } : { t: def != null ? minutes(def) : 'défaut', tip: `${name} : réglage général de l'API d'attribution`, def: true })
    const a = dur(s.display_duration_minutes, D.display, 'Durée d\'affichage')
    const r = dur(s.real_duration_minutes, D.real, 'Durée réelle')
    const pay = s.payout_call != null ? { t: eur2(s.payout_call), tip: 'Reverse par appel' } : { t: '—', off: true, tip: 'Aucun reverse par appel' }
    const defs = a.def && r.def ? 'durées par défaut' : a.def ? 'affichage : défaut' : r.def ? 'réelle : défaut' : ''
    return { parts: [pay, a, r], dparts: [...(defs ? [{ t: defs }] : []), ...optionsParts(s)], l: true }
}
// Sous-ligne en deux morceaux : le premier (pre) n'est pas écrit sous 600 px, la colonne figée garde la place des chiffres
// (« appel 27 sept. », « 2 sources » ; revue O5, finition 1)
// À toutes les largeurs depuis l'ajout de la répartition : « appel 19 oct. » (la forme du téléphone), le tableau tient à 1 440 px
// (retour du propriétaire, 01/12)
const sub = (s) => (s.last_call_at ? { t: `appel ${day(s.last_call_at)}` } : { t: 'aucun appel' })
const srcRow = (s, inner) => ({ key: `s${s.id}`, cls: 'r-link', id: s.id, src: s, label: s.name, color: s.color, sub: sub(s), inner, cells: sourceCells(s) })

const table = computed(() => {
    if (!data.value) return null
    const q = f.q.trim().toLowerCase()
    const all = data.value.items
    // Avance et dû comptés sur les rangées affichées : un partenaire (somme de ses sources), sinon la source seule ; la
    // sous-ligne du Total donne alors le même chiffre que la rangée du partenaire (revue N1, tour 3)
    const total = (list, units) => {
        const solde = list.reduce((a, s) => a + s.solde, 0)
        const net = (units ?? []).map((u) => u.reduce((a, s) => a + s.solde, 0))
        const adv = net.filter((n) => n < 0).reduce((a, n) => a + n, 0)
        const due = net.filter((n) => n > 0).reduce((a, n) => a + n, 0)
        const cur = tracked(list).reduce((a, s) => a + s.reverse_7d, 0)
        const prev = tracked(list).reduce((a, s) => a + s.reverse_prev_7d, 0)
        const out = list.filter((s) => !s.balance_tracked).map((s) => s.name)
        const rev = revCell(cur, prev)
        return {
            key: 'total', cls: 'r-total', label: `${nf(list.length)} source${list.length > 1 ? 's' : ''}`,
            cells: [
                units ? { v: eur0(solde), d: adv < 0 ? `${eur0(adv)} d'avance` : '', tip: `Dû : ${eur0(due)} · avancé : ${eur0(-adv)} (par partenaire, ou par source seule)` } : { v: eur0(solde) },
                { v: '—' },
                out.length ? { ...rev, tip: `Sans ${out.join(', ')} (dépenses Google Ads, pas un reverse dû)${rev.tip ? ` · ${rev.tip}` : ''}` } : rev,
                { v: '—', l: true },
                { v: nf(list.reduce((a, s) => a + s.assigned, 0)) },
                { v: q ? '—' : nf(data.value.free_total), tip: 'Numéros distincts : un même numéro ne compte qu\'une fois' },
                { v: '—', l: true },
            ],
        }
    }
    // Recherche : liste à plat des sources trouvées (nom ou clé API). Avance comptée par partenaire quand toutes ses sources
    // sont trouvées (même chiffre que sa rangée sans recherche) ; sinon, pas de « d'avance » : un partenaire coupé n'a pas
    // d'avance juste (revue A5, finition 1)
    if (q) {
        const hit = all.filter((s) => s.name.toLowerCase().includes(q) || String(s.api_key).toLowerCase().includes(q))
        const whole = hit.every((s) => !s.partner || all.filter((x) => x.partner === s.partner).every((x) => hit.includes(x)))
        const units = whole ? [...new Set(hit.map((s) => s.partner ?? `#${s.id}`))].map((k) => hit.filter((s) => (s.partner ?? `#${s.id}`) === k)) : null
        return { rows: hit.length ? [total(hit, units), ...sortList(hit).map((s) => srcRow(s, false))] : [], empty: `Aucune source pour « ${f.q.trim()} ».` }
    }
    // Unités : un partenaire (plusieurs sources) ou une source seule
    const partners = Object.fromEntries(data.value.partners.map((p) => [p.name, p]))
    const units = []
    const seen = new Set()
    all.forEach((s) => {
        if (s.partner) {
            if (seen.has(s.partner)) return
            seen.add(s.partner)
            units.push({ p: partners[s.partner], list: all.filter((x) => x.partner === s.partner) })
        } else units.push({ list: [s] })
    })
    const emit = (u) => (u.p ? [{ key: `p${u.p.name}`, cls: 'r-sub', label: u.p.name, sub: { pre: 'partenaire · ', t: `${u.list.length} sources` }, cells: partnerCells(u.list, u.p) }, ...sortList(u.list).map((s) => srcRow(s, true))] : [srcRow(u.list[0], false)])
    const main = sortList(units.filter((u) => !u.list.every(nil)), (u) => u.list)
    const rest = sortList(units.filter((u) => u.list.every(nil)), (u) => u.list)
    return {
        rows: [total(all, units.map((u) => u.list)), ...main.flatMap(emit), ...(rest.length ? [{ key: 'idle', grp: true, label: 'Solde nul' }, ...rest.flatMap(emit)] : [])],
        empty: 'Aucune source.',
    }
})

// Chargement : la colonne Source garde sa largeur de la liste pleine, les en-têtes ne sautent pas (revues N11, tour 3 ; D2,
// finition 1). Recherche sans résultat : le message seul dans la carte, sans en-têtes (revue D9, finition 2). Premier chargement : 200 px, la largeur mesurée de la liste pleine (204 à 1 440, 200 à
// 1 280)
const srcTh = ref(null)
const srcW = ref(0)
watch(() => table.value?.rows.length, (n) => n && nextTick(() => srcTh.value && (srcW.value = srcTh.value.offsetWidth)), { immediate: true })

// ─── Fenêtres ────────────────────────────────────────────────────────────────
const mvOpen = ref(false)
const linkOpen = ref(false)
const mvKey = ref(0)
const dlgSources = computed(() => data.value?.items ?? [])
function afterMove() {
    load()
    mvKey.value++
}
const open = (r) => r.id && router.visit(`/sources/${r.id}`)

// ─── Répartition (retour du propriétaire, 01/12) ─────────────────────────────
// Une ligne par Provider · Company : pastilles colorées alignées d'une rangée à l'autre (largeurs mesurées sur les noms), part,
// libres. Clic : l'éditeur rapide, le poids du Provider · Company cliqué prend le focus.
const tagW = computed(() => pcTagWidths((data.value?.items ?? []).flatMap((s) => s.split)))
const pct = (n) => (n == null ? '—' : `${nf(n, 0)} %`)
const lineTip = (p) => [`${p.label} : poids ${nf(p.weight)}`, p.telon ? TELON_TIP : p.shared_with.length ? `libres partagés avec ${p.shared_with.join(', ')}` : ''].filter(Boolean).join(' ; ')
const splitEd = ref(null)
const firstSplitId = computed(() => data.value?.items.find((s) => s.split.length > 1)?.id)
const openSplit = (s, pcId = null) => splitEd.value?.openFor(s, s.split, pcId)
// Après l'enregistrement : la répartition affichée tout de suite, puis la liste rechargée (libres, partages)
function splitSaved({ sourceId, split }) {
    const s = data.value?.items.find((x) => x.id === sourceId)
    if (s) s.split = split
    load()
}
// Téléphone : « Nouvelle source » en bouton d'icône, les trois actions de l'en-tête tiennent sur une rangée (revues D4, N3,
// finition 2)
const phone = useMediaQuery('(max-width: 600px)')

// ─── États déclarés (captures et contrôles, développement seulement : lib/sourcesStates.js) ──────────────────
const mvBlock = ref(null)
const mvDlg = ref(null)
const linkDlg = ref(null)
const ready = () => until(() => data.value && !loading.value)
const filtersTo = async (o) => {
    await ready()
    Object.assign(f, o)
    await wait(100)
}
const MV = movementStates(mvBlock, f, false)
declareStates({
    chargement: async () => { await ready(); data.value = null; error.value = '' },
    erreur: async () => { await ready(); data.value = null; error.value = ERR },
    // Jour chargé : maintenant figé au 19/10 20 h (Paris) sur la copie de la base, la semaine la plus remplie (revues N1, O1)
    charge: async () => { await ready(); data.value = await getJson(`/data/sources?at=${CHARGE_AT}`) },
    recherche: () => filtersTo({ q: 'mehdi' }),
    'recherche-vide': () => filtersTo({ q: 'zzqxw' }),
    'tri-nom': () => filtersTo({ sort: 'name', dir: 'asc' }),
    'tri-dernier-paiement': () => filtersTo({ sort: 'last_payment', dir: 'desc' }),
    'tri-reverse': () => filtersTo({ sort: 'reverse', dir: 'desc' }),
    'tri-solde-croissant': () => filtersTo({ sort: 'solde', dir: 'asc' }),
    ...MV.states,
    ...movementDialogStates(mvDlg, () => (mvOpen.value = true), () => dlgSources.value),
    ...linkStates(linkDlg, () => (linkOpen.value = true)),
    ...splitStates(splitEd, () => openSplit(data.value.items.find((x) => x.id === firstSplitId.value))),
}, (n) => !n.startsWith('mv-') && n !== 'motif-erreur' ? true : MV.keep(n))
</script>

<template>
    <Head title="Sources" />
    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <h1 class="ui-h1">Sources</h1>
                <div class="ui-head-aside">
                    <button type="button" class="ui-btn" data-shot="mouvement" :disabled="!data" @click="mvOpen = true"><ArrowLeftRight :size="14" :stroke-width="2" />Nouveau mouvement</button>
                    <button type="button" class="ui-btn" data-shot="lien-stats" :disabled="!data" @click="linkOpen = true"><Link2 :size="14" :stroke-width="2" />Lien de stats</button>
                    <Link href="/sources/create" class="ui-btn" :class="phone && 'icon'" :aria-label="phone ? 'Nouvelle source' : undefined" :title="phone ? 'Nouvelle source' : undefined"><Plus :size="14" :stroke-width="2" /><template v-if="!phone">Nouvelle source</template></Link>
                </div>
            </div>

            <!-- ═══ Soldes ═══ -->
            <section class="ui-block">
                <div class="ui-sec">
                    <h2 class="ui-h2">Soldes</h2>
                    <span class="ui-sec-sub">montant dû à chaque source ; reverse des 7 derniers jours, comparé aux 7 jours d'avant</span>
                    <div class="ui-sec-tools">
                        <SearchField v-model="f.q" placeholder="Nom ou clé API" label="Chercher une source" />
                    </div>
                </div>
                <!-- Échec du chargement : le message et « Réessayer », sans tableau vide dessous (comme la fiche) -->
                <Notice v-if="error" tone="error" :closable="false" action="Réessayer" :busy="loading" :text="`Impossible de charger les sources : ${error}.`" @act="load" />
                <div v-if="table && !table.rows.length" class="ui-card pad"><p class="ui-note">{{ table.empty }}</p></div>
                <div v-else-if="data || !error" class="ui-card" :class="loading && data && 'ui-dim'">
                    <div class="ui-twrap" :class="more && 'more'"><div ref="box" class="ui-tscroll"><table ref="tableEl" class="ui-table grouped pin dense src-t" :class="scrolled && 'scrolled'" :style="tagW">
                        <thead>
                            <tr class="grp">
                                <th class="ge" />
                                <th v-for="(g, i) in GROUPS" :key="i" :colspan="g.span" class="gs" :class="[g.label && 'g', i === GROUPS.length - 1 && 'gl']">{{ g.label }}</th>
                            </tr>
                            <tr>
                                <th ref="srcTh" class="l sortable ge src-c" :class="f.sort === 'name' && 'sorted'" :style="!table?.rows.length ? { width: `${srcW || 200}px`, minWidth: `${srcW || 200}px`, boxSizing: `border-box` } : null" @click="setSort('name')">Source<ChevronDown v-if="f.sort === 'name'" :size="12" :stroke-width="2.4" class="sort-i" :class="f.dir === 'asc' && 'up'" /></th>
                                <th v-for="c in COLS" :key="c.k" :class="[...colCls(c), c.sort && 'sortable', f.sort === c.k && 'sorted', c.l && 'l', c.w && 'wr']" :title="c.tip" @click="c.sort && setSort(c.k)"><span class="nw"><ChevronDown v-if="f.sort === c.k" :size="12" :stroke-width="2.4" class="sort-i pre" :class="f.dir === 'asc' && 'up'" />{{ first(c.label) }}</span>{{ rest(c.label) }}</th>
                            </tr>
                        </thead>
                        <!-- Chargement : une cellule par colonne, à la hauteur d'une rangée chargée (54 px) et à la largeur de ses valeurs, pour que rien ne saute (revues D7 ; D6, finition 3) -->
                        <tbody v-if="!table && !error" class="skt"><tr v-for="n in 8" :key="n"><td class="l ge"><div class="ui-sk w-n" /><div class="ui-sk w-s" /></td><td v-for="c in COLS" :key="c.k" :class="[...colCls(c), c.l && 'l']"><div class="ui-sk" :style="{ width: `${c.sk}px` }" /></td></tr></tbody>
                        <tbody v-else>
                            <tr v-for="r in table.rows" :key="r.key" :class="r.cls ?? 'r-plain'" :title="r.id ? `Fiche ${de(r.label)}` : undefined" @click="open(r)">
                                <td v-if="r.grp" class="l ui-grp-row" :colspan="COLS.length + 1">{{ r.label }}</td>
                                <template v-else>
                                    <td class="l ge" :class="[r.inner && 'in', r.color && 'sw']">
                                        <div class="lbl v"><i v-if="r.color" class="ui-sw" :class="`c-${r.color}`" />{{ r.label }}</div>
                                        <div class="sub"><span v-if="r.sub?.pre" class="pre">{{ r.sub.pre }}</span>{{ r.sub?.t ?? '' }}</div>
                                    </td>
                                    <td v-for="(c, i) in r.cells" :key="i" :class="[...colCls(COLS[i]), c.l && 'l', (c.v === '—' || /^0(\s€)?$/.test(c.v) || c.allOff || c.off) && 'zero']" :title="c.tip">
                                        <button v-if="c.split" type="button" class="rp" :data-shot="r.id === firstSplitId ? 'repartition' : undefined" :aria-label="`Modifier la répartition ${de(r.label)}`" :title="c.tip ?? `Modifier la répartition ${de(r.label)}`" @click.stop="openSplit(r.src)">
                                            <span v-for="(p, j) in c.split" :key="p.pc_id" class="rp-l" :class="j ? 'd' : 'v'" :title="lineTip(p)" @click.stop="openSplit(r.src, p.pc_id)"><PcTags :p="p" /><span class="rp-p">{{ pct(p.share) }}</span><span class="rp-f" :class="!p.free && 'nil'">{{ nf(p.free) }} libre{{ p.free > 1 ? 's' : '' }}</span></span>
                                            <span v-if="!c.split.length" class="v">—</span>
                                        </button>
                                        <div v-else-if="c.parts" class="v"><template v-for="(p, j) in c.parts" :key="j"><template v-if="j"> · </template><span :class="p.off && 'off'" :title="p.tip">{{ p.t }}</span></template></div>
                                        <div v-else class="v" :class="c.muted && 'ui-muted'">{{ c.v }}</div>
                                        <div v-if="c.dparts" class="d"><template v-for="(p, j) in c.dparts" :key="j"><template v-if="j"> · </template><span :class="p.off && 'off'" :title="p.tip">{{ p.t }}</span></template></div>
                                        <div v-else-if="!c.split" class="d">{{ c.d ?? '' }}</div>
                                    </td>
                                </template>
                            </tr>
                        </tbody>
                    </table></div></div>
                </div>
            </section>

            <!-- ═══ Mouvements ═══ -->
            <MovementsBlock ref="mvBlock" :f="f" :sources="dlgSources" :reload-key="mvKey" @changed="load" />

            <MovementDialog ref="mvDlg" v-model:open="mvOpen" :sources="dlgSources" :partners="data?.partners ?? []" @done="afterMove" />
            <StatsLinkDialog ref="linkDlg" v-model:open="linkOpen" :sources="dlgSources" />
            <SplitEditor ref="splitEd" :pcs="data?.pcs ?? []" @saved="splitSaved" />
        </div>
    </AppLayout>
</template>

<style scoped>
.src-t td.l .lbl, .src-t td.l .sub { white-space: nowrap; }
/* Colonne Source à la largeur de son contenu (nom, sous-ligne) : le reste va aux chiffres, les 10 colonnes tiennent à 1 280 (revue D3) */
.src-t th.src-c { width: 1%; }
/* En-têtes de colonnes calés en bas, même hauteur de ligne : la dernière ligne d'un en-tête coupé (1 280 px) et les en-têtes
   d'une ligne sont sur la même ligne de base ; à une ligne, le texte reste où il est sur les autres pages (revues D1, N5, tour 3) */
.src-t thead tr:not(.grp) th { vertical-align: bottom; line-height: 16px; padding-bottom: 12px; }
/* En-tête sur deux lignes (« Dernier / paiement ») : 8 px sous le filet du groupe, il ne le touche plus (retour du propriétaire,
   01/12) ; même retrait que le bas d'un en-tête d'une ligne dans une rangée de 40 px */
.src-t thead tr:not(.grp) th.wr { padding-top: 8px; }
/* En-têtes longs toujours sur deux lignes, coupés après le premier mot (T5) : l'en-tête a la même forme pendant le chargement
   et une fois chargé, à toutes les largeurs (revue D6, finition 3) */
.src-t th.wr .nw { display: block; }
.skt td { height: 54px; box-sizing: border-box; }
.skt .ui-sk { margin: 2px 0; height: 12px; }
.skt td:not(.l) .ui-sk { margin-left: auto; }
.skt .w-n { width: 90px; } .skt .w-s { width: 120px; height: 10px; margin-top: 8px; }
/* Sous-ligne alignée sur le nom, pas sur la pastille (8 px + 9 px de .ui-sw du thème, revue D3, finition 3) */
.src-t td.l.sw .sub { padding-left: 17px; }
.src-t .off { color: var(--tx-4); }
/* Répartition : la case entière ouvre l'éditeur ; au survol de la rangée, la case se détache (fond, bord) pour dire qu'elle
   se modifie sur place. Une ligne par Provider · Company, sur les deux lignes de la rangée (19 + 16 px : même hauteur) */
.rp { display: block; margin: -4px -5px; padding: 4px 5px; box-sizing: border-box; border: 0; border-radius: 6px; background: transparent; color: inherit; font: inherit; text-align: left; cursor: pointer; }
.rp:hover, .rp:focus-visible { background: var(--bg); box-shadow: 0 0 0 1px var(--line-3); outline: 0; }
.rp-l { display: block; height: 19px; line-height: 19px; white-space: nowrap; color: var(--tx); }
/* 2e Provider · Company sur la ligne de 16 px (.d) : la pastille (16 px) tient sans agrandir la rangée */
.rp-l.d { height: 16px; min-height: 0; font-size: inherit; line-height: 16px; }
.rp-p { display: inline-block; min-width: 34px; margin-left: 6px; text-align: right; font-size: 12.5px; font-variant-numeric: tabular-nums; }
.rp-f { margin-left: 8px; font-size: 12px; color: var(--tx-3); font-variant-numeric: tabular-nums; }
.rp-f.nil { color: var(--tx-4); }
/* Le tableau défile dans sa carte quand il ne tient pas (1 280 px) ; en-tête alors non collant (il resterait décalé dans le cadre qui défile) */
.ui-tscroll { overflow-x: auto; }
.src-t thead th { top: auto; }
.src-t td.l.in .lbl { font-weight: 400; }
.sort-i { display: inline-block; margin-left: 3px; vertical-align: -1px; }
.sort-i.up { transform: rotate(180deg); }
.nw { white-space: nowrap; }
/* Colonne de chiffres : la flèche dans la marge, à gauche du libellé, sans le décaler (comme Appels). Place gardée pour elle
   devant le libellé d'une colonne triable (sauf en tête de groupe, dont le retrait suffit) : elle reste dans sa cellule (T15) et
   la colonne a la même largeur triée ou non */
.sort-i.pre { margin: 0 3px 0 -15px; }
.src-t thead th.sortable:not(.l):not(.gs) { padding-left: calc(var(--cell-x) + 15px); }
@media (max-width: 600px) {
    .src-t .sub .pre { display: none; }
}
</style>
