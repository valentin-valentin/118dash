<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import { Download } from 'lucide-vue-next'
import ModelTable from '@/components/kit/ModelTable.vue'
import Notice from '@/components/kit/Notice.vue'
import {
    AG, B1, B2, B3, TM, WD, addDays, addSums, averageAgent, cellOf, groupsOf, isoWeek, longDate, metrics, monthEnd, monthLabel, monthName,
    nf, parse, spanLabel, variation, daysBetween,
} from '@/lib/centres'

/**
 * Rapport envoyé aux centres (et rapport interne) : A4 paysage, toujours en clair, mêmes blocs, mots et définitions que la page
 * Centres. Trois contenus : Indices (100 = les trois centres ensemble, aucun montant), Sans montants, Complet. Le PDF est créé
 * dans le navigateur (html-to-image + jsPDF), une image par feuille ; download=1 le télécharge dès que les chiffres sont là.
 * Paramètres validés par le serveur (CallcenterController::report) : un centre destinataire ne reçoit que ses agents.
 */
const props = defineProps({
    query: { type: Object, required: true },
    today: { type: String, required: true },
    now: { type: String, default: null },
    centers: { type: Object, required: true },
    remote: { type: Array, required: true },
})
const q = props.query
const ALL = Object.keys(props.centers)
const LBL = props.centers
// Centres du rapport, dans l'ordre de la config ; Madagascar Remote suit Madagascar quand il est à part
const KEYS = ALL.filter((k) => (k === 'madagascar_remote' ? q.split_remote && q.centers.includes('madagascar') : q.centers.includes(k)))
const MODE = q.mode
const MODE_TXT = { indices: 'indices', 'no-amounts': 'sans montants', complete: 'avec montants' }[MODE]
const FOR_TXT = q.for === 'internal' ? 'Rapport interne' : `Pour ${LBL[q.for]}`
const wholeMonth = q.from.slice(8) === '01' && q.to === monthEnd(q.from.slice(0, 7))
const D = reactive({ data: null, error: '', pdf: '', pdfError: '' })
// Période en cours : jusqu'où vont les chiffres (un rapport « Octobre 2026 » laisserait croire au mois entier, O8)
const PERIOD = computed(() => {
    const until = D.data?.until
    if (until) return `${spanLabel(q.from, props.today)}${q.from === props.today ? '' : ` ${props.today.slice(0, 4)}`}, jusqu'à ${until}`
    return wholeMonth ? monthLabel(q.from.slice(0, 7)) : spanLabel(q.from, q.to > props.today ? props.today : q.to)
})

async function load() {
    D.error = ''
    try {
        const p = { from: q.from, to: q.to, prev_from: q.prev_from, prev_to: q.prev_to, split_remote: q.split_remote ? 1 : 0, ...(props.now ? { now: props.now } : {}) }
        const r = await fetch(`/data/callcenters?${new URLSearchParams(p)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        if (!r.ok) throw new Error(`réponse ${r.status} du serveur`)
        D.data = await r.json()
    } catch (e) {
        D.error = e.message || 'erreur inconnue'
    }
}

// Base de comparaison, écrite dans l'en-tête de chaque feuille
const vs = computed(() => {
    const live = D.data?.until
    const egal = live ? ', à jour et heure égaux' : ''
    if (wholeMonth && q.prev_from.slice(8) === '01' && q.prev_to === monthEnd(q.prev_from.slice(0, 7))) return `vs ${monthName(q.prev_from.slice(0, 7))}${egal}`
    if (daysBetween(q.from, q.to) === 6) return `vs semaine du ${longDate(q.prev_from).split(' ').slice(1).join(' ')}${egal}`
    return `vs ${spanLabel(q.prev_from, q.prev_to)}${egal}`
})
const head = computed(() => [FOR_TXT, MODE_TXT, vs.value].join(' · '))
const idxBase = 'Indices : 100 = Madagascar, Lamia et Maroc ensemble sur la période'

// ─── Mesures ──────────────────────────────────────────────────────────────────
const V = computed(() => {
    const d = D.data
    if (!d) return null
    const mk = (s) => {
        const noRev = s.total.reverse_n + s.none.reverse_n === 0 && s.total.calls > 0
        const cost = (k) => s.costs[k]?.amount ?? null
        // Coût du Total : les centres que le serveur a comptés (Remote avec Madagascar n'a pas de clé à part, A2)
        const all = Object.keys(s.costs).map(cost)
        return {
            s,
            c: Object.fromEntries(ALL.map((k) => [k, metrics(s.centers[k], { cost: cost(k), noRev })])),
            total: metrics(s.total, { cost: all.every((x) => x != null) ? all.reduce((a, x) => a + x, 0) : null, noRev }),
            remote: s.remote ? metrics(s.remote, { cost: cost('madagascar') == null ? null : 0, noRev }) : null,
            noRev,
        }
    }
    const cur = mk(d.cur)
    return { cur, prev: mk(d.prev), talk: cur.s.total.phone_n > 0, quality: cur.s.total.q_n > 0 }
})
// Colonnes selon le contenu : sans montants, les montants sont retirés ; en indices, CA par agent et CA par heure deviennent
// des indices (100 = les trois centres ensemble), les autres montants sont retirés
const IDX = { caPerAgentDay: 'Indice CA', caPerHour: 'Indice CA' }
const IDX_AG = { caPerAgentDay: 'Indice CA\npar jour', caPerHour: 'Indice CA\npar heure' }
const IDX_TM = { payout: 'Indice CA\npar agent' }
function forMode(list, names = IDX) {
    const v = V.value
    return list
        .filter((c) => !c.opt && (!c.talk || v.talk) && (!c.q || v.quality))
        .flatMap((c) => {
            if (!c.money || MODE === 'complete') return [c]
            if (MODE === 'indices' && names[c.k]) return [{ ...c, label: names[c.k], idx: c.k === 'payout' ? 'caPerAgentDay' : c.k, tip: undefined }]
            return []
        })
}
const total = computed(() => V.value?.cur.total)
// base : rangée qui vaut 100 (par défaut le Total de la période ; heure par heure, la même mesure horaire des trois centres)
function cell(c, x, y, mode = 'delta', label, baseRow = null) {
    if (!c.idx) {
        const cc = cellOf(c, x, y, mode, label, label === 'Agent moyen du centre')
        return { ...cc, c: cc.v === '—' ? '' : cc.c, cls: [c.gs && 'gs', c.strong && 'strong'].filter(Boolean).join(' ') }
    }
    const base = (baseRow ?? total.value)?.[c.idx]
    const val = x?.[c.idx]
    return { v: val != null && base ? nf((val / base) * 100) : '—', c: y ? variation(val, y[c.idx], 'pct') ?? '' : '', cls: c.gs ? 'gs' : '' }
}

// ─── Feuilles ─────────────────────────────────────────────────────────────────
// Rangées par feuille (tableaux longs : suite sur la feuille suivante). ROWS n'est qu'un premier essai : une rangée fait une ou
// deux lignes (écart, sous-ligne), alors chaque feuille est mesurée une fois affichée et, si sa dernière rangée dépasse le bas de
// la feuille, le tableau est réparti de nouveau avec le nombre de rangées qui tiennent (fit) ; aucune rangée n'est perdue
// (relecture du 2/12 : 17 rangées de 54 px coupaient du 12 au 17 octobre, 6 agents sur 21 et l'heure par heure après 17 h)
const ROWS = 17
const cap = reactive({})
const per = (key) => cap[key] ?? ROWS
// Rangées d'une feuille, réparties à parts égales entre les feuilles du tableau (pas une rangée seule sur la dernière)
const even = (len, key) => Math.max(1, Math.ceil(len / Math.max(1, Math.ceil(len / per(key)))))
function fit() {
    let changed = false
    for (const el of document.querySelectorAll('.sheet[data-fit]')) {
        const r = el.getBoundingClientRect()
        const limit = r.top + el.clientHeight - parseFloat(getComputedStyle(el).paddingBottom)
        const trs = [...el.querySelectorAll('tbody tr')]
        const n = trs.filter((tr) => tr.getBoundingClientRect().bottom <= limit + 0.5).length
        const key = el.dataset.fit
        if (n < trs.length && Math.max(1, n) < per(key)) { cap[key] = Math.max(1, n); changed = true }
    }
    return changed
}
// Répartit de nouveau tant qu'une feuille déborde (quelques tours au plus : le nombre ne fait que baisser)
async function settle() {
    for (let i = 0; i < 12; i++) { await nextTick(); if (!fit()) break }
}
const colsT = (cols) => cols.map((c) => ({ label: c.label, tip: c.tip, cls: c.gs ? 'gs' : '' }))
function centreRows(cols) {
    const v = V.value
    const rows = []
    if (KEYS.filter((k) => k !== 'madagascar_remote').length === 3) rows.push({ key: 'tot', cls: 'r-total', label: 'Total', strong: true, cells: cols.map((c) => cell(c, v.cur.total, v.prev.total)) })
    for (const k of KEYS) {
        rows.push({ key: k, label: LBL[k], cells: cols.map((c) => cell(c, v.cur.c[k], v.prev.c[k])) })
        // Agents de Remote actifs sur la période (la colonne Agents les compte), comme la page (D11, tour 3)
        const on = (v.cur.s.agents ?? []).filter((a) => props.remote.includes(a.agent) && a.answered > 0).map((a) => a.agent).sort()
        if (k === 'madagascar' && v.cur.remote) rows.push({ key: 'remote', label: 'dont Remote', sub: on.join(', ') || undefined, lcls: 'in', cells: cols.map((c) => cell(c, v.cur.remote, v.prev.remote)) })
    }
    return rows
}
const sheets = computed(() => {
    const v = V.value
    if (!v) return []
    const out = []
    // 1. Synthèse : rentabilité (Complet), productivité, déroulé d'un appel
    const syn = []
    if (MODE === 'complete') {
        const c1 = B1.filter((c) => !c.opt)
        // Montants en attente de calcul : leurs écarts sont marqués « ≈ » (cellOf), dit ici comme sous le tableau de la page (O1, tour 3)
        const n = v.cur.s.total.calls
        const ca = n ? v.cur.s.total.ca_wait : 0
        const rev = n ? v.cur.s.total.rev_wait : 0
        const ap = (x) => `${nf(x)} appel${x > 1 ? 's' : ''}`
        const wait = ca || rev ? `${ca && rev ? `CA en attente de calcul pour ${ap(ca)}, reverse pour ${nf(rev)}` : `${ca ? 'CA' : 'reverse'} en attente de calcul pour ${ap(ca || rev)}`} sur ${nf(n)} : écarts marqués « ≈ »` : ''
        syn.push({ h: 'Rentabilité', sub: v.cur.noRev ? 'reverse non renseigné sur cette période' : wait, t: { cols: colsT(c1), first: 'Centre', groups: null, rows: centreRows(c1) } })
    }
    // Groupe réduit à une colonne (un mode sans montants peut en laisser une seule) : la colonne porte le nom du groupe, sans
    // bandeau ni filet (pas de groupe d'une colonne, R3)
    const G2 = { day: 'par agent\net par jour', hour: 'par heure\navec l\'agent' }
    const c2 = forMode(B2).filter((c) => !c.multi || daysBetween(q.from, q.to) > 0)
        .map((c, _, all) => (c.grp && all.filter((x) => x.grp === c.grp).length === 1 ? { ...c, grp: undefined, gs: false, label: `${c.label} ${G2[c.grp]}` } : c))
    syn.push({ h: 'Productivité', t: { cols: colsT(c2), first: 'Centre', groups: groupsOf(c2, { day: 'Par agent et par jour', hour: 'Par heure avec l\'agent' }), rows: centreRows(c2) } })
    const c3 = forMode(B3)
    syn.push({ h: 'Déroulé d\'un appel', t: { cols: colsT(c3), first: 'Centre', groups: groupsOf(c3, { q: 'Qualité audio' }), rows: centreRows(c3) } })
    // Un bloc par feuille : trois tableaux de cinq rangées ne tiennent pas ensemble sur une feuille A4
    for (const b of syn) out.push({ title: b.h, blocks: [b] })

    // 2. Dans le temps : jour par jour (semaine par semaine au-delà de 62 jours)
    const tc = forMode(TM, IDX_TM)
    // Dans le temps : les trois centres (Remote à part se lit dans la synthèse et ses agents ; 16 colonnes ne tiennent pas en A4)
    const keys = KEYS.filter((k) => k !== 'madagascar_remote')
    const cols = keys.flatMap((k) => tc.map((c, j) => ({ ...c, ck: k, gs: j === 0, grp: k })))
    const groups = keys.map((k) => ({ label: LBL[k], span: tc.length, gs: true }))
    const by = (list, key) => new Map(list.map((r) => [`${r[key]}|${r.ck}`, r]))
    const cur = by(D.data.cur.days, 'date')
    const sh = by(D.data.shifted.days, 'date')
    const last = q.to > props.today ? props.today : q.to
    const days = []
    for (let x = q.from; x <= last; x = addDays(x, 1)) days.push(x)
    const sumOf = (m, list, k) => { const xs = list.map((x) => m.get(`${x}|${k}`)).filter(Boolean); return xs.length ? metrics(addSums(xs)) : null }
    // one : rangée d'un seul jour, Agents y est un compte (un entier) ; une décimale seulement pour une moyenne
    const cellsOf = (get, baseRow, one = false) => cols.map((c0) => { const c = one && c0.k === 'agentsPerDay' ? { ...c0, f: nf } : c0; const [x, y] = get(c.ck); return x ? cell(c, x, y, 'delta', undefined, baseRow) : { v: '—', c: '' } })
    const weekly = days.length > 62
    let timeRows
    if (weekly) {
        const wk = new Map()
        for (const x of days) { const w = isoWeek(x); if (!wk.has(w)) wk.set(w, []); wk.get(w).push(x) }
        timeRows = [...wk.entries()].map(([w, list]) => ({ key: w, label: `Semaine ${Number(w.slice(6))}`, sub: spanLabel(list[0], list[list.length - 1]), cells: cellsOf((k) => [sumOf(cur, list, k), sumOf(sh, list.map((x) => addDays(x, -7)), k)]) }))
    } else {
        timeRows = days.map((x) => { const dt = parse(x); return { key: x, label: `${WD[dt.getDay()]} ${dt.getDate()}`, cls: dt.getDay() === 0 ? 'sun' : undefined, cells: cellsOf((k) => [sumOf(cur, [x], k), sumOf(sh, [addDays(x, -7)], k)], null, true) } })
    }
    // Largeurs fixes : les tableaux de la suite et de l'heure par heure ont leurs colonnes au même endroit (T10)
    // Largeurs fixes : les tableaux de la suite et de l'heure par heure ont leurs colonnes au même endroit (T10) ; chaque colonne à
    // la largeur de son en-tête (Agents, Appels, Appels par agent, CA ou indice), la feuille en a 1 059 px
    const W = { agentsPerDay: 74, calls: 72, callsPerAgentDay: 88, payout: 92 }
    const lw = weekly ? 110 : 78
    const colsW = cols.map((c) => ({ ...colsT([c])[0], w: `${W[c.k] ?? 88}px` }))
    const tt = (rows) => ({ cols: colsW, first: weekly ? 'Semaine' : 'Jour', groups, lw: `${lw}px`, cw: '88px', rows })
    const tk = 'time'
    const tn = even(timeRows.length, tk)
    for (let i = 0; i < timeRows.length; i += tn) out.push({ fit: tk, title: weekly ? 'Semaine par semaine' : 'Jour par jour', sub: weekly ? 'chaque semaine vs S-1' : 'chaque jour vs J-7', more: i > 0, blocks: [{ t: tt(timeRows.slice(i, i + tn)) }] })

    // 3. Heure par heure : moyenne d'un jour travaillé du centre
    const one = days.length === 1
    const hc = by(D.data.cur.hours, 'hour')
    const hp = by(D.data.prev.hours, 'hour')
    const hours = [...new Set(D.data.cur.hours.filter((h) => keys.includes(h.ck)).map((h) => h.hour))].sort((a, b) => a - b)
    const hm = (s, n) => { if (!s || !n) return null; const m = metrics(s); return { ...m, agentsPerDay: s.agent_days / n, calls: s.calls / n, payout: s.payout / n } }
    // Indice d'une heure : CA d'un agent dans l'heure, rapporté au CA d'un agent dans une heure des trois centres sur la période
    // (et non au CA d'un agent sur une journée, 10 fois plus grand, A3)
    const hourBase = metrics(addSums(D.data.cur.hours.filter((h) => keys.includes(h.ck))))
    const hourRows = hours.map((h) => ({ key: `h${h}`, label: `${h} h`, cells: cellsOf((k) => [hm(hc.get(`${h}|${k}`), one ? 1 : D.data.cur.centers[k].days), hm(hp.get(`${h}|${k}`), one ? 1 : D.data.prev.centers[k].days)], hourBase) }))
    const hn = even(hourRows.length, 'hours')
    for (let i = 0; i < hourRows.length; i += hn) out.push({ fit: 'hours', title: 'Heure par heure', sub: one ? `chaque heure vs ${longDate(q.prev_from)}` : `moyenne d'un jour travaillé · ${vs.value}`, more: i > 0, blocks: [{ t: { ...tt(hourRows.slice(i, i + hn)), first: 'Heure' } }] })

    // 4. Agents : un tableau par centre choisi, colonnes par défaut de la page, écart à l'agent moyen du centre
    if (q.agents !== 'none') {
        const ac = forMode(AG, IDX_AG)
        const which = q.agents === 'all' ? KEYS : KEYS.filter((k) => k === q.agents || (q.agents === 'madagascar' && k === 'madagascar_remote'))
        for (const k of which) {
            const avg = averageAgent(v.cur.c[k], AG)
            const list = (D.data.cur.agents ?? []).filter((a) => a.ck === k).sort((a, b) => b.calls - a.calls || a.agent.localeCompare(b.agent))
            const rows = list.map((a) => {
                const m = metrics(a, { noRev: v.cur.noRev })
                m.days = a.days
                return { key: a.agent, label: a.agent, sub: props.remote.includes(a.agent) && k === 'madagascar' ? 'Remote' : undefined, cells: ac.map((c) => cell(c, m, avg, 'delta', 'Agent moyen du centre')) }
            })
            if (!rows.length) continue
            const ak = `ag:${k}`
            const an = even(rows.length, ak)
            for (let i = 0; i < rows.length; i += an) out.push({ fit: ak, title: `Agents de ${LBL[k]}`, sub: `${nf(list.length)} agent${list.length > 1 ? 's' : ''} · vs l'agent moyen de ${LBL[k]}`, more: i > 0, blocks: [{ t: { cols: colsT(ac), first: 'Agent', groups: null, lw: '150px', cw: `${Math.floor(905 / ac.length)}px`, rows: rows.slice(i, i + an) } }] })
        }
    }
    return out
})

// Téléphone : les feuilles gardent leur mise en page A4 et défilent en largeur (défilement voulu, data-ui-ok)
const narrow = typeof window !== 'undefined' && window.matchMedia('(max-width: 900px)').matches

// ─── PDF ──────────────────────────────────────────────────────────────────────
// Police de la page (Inter) intégrée au PDF ; sans réseau, la police de secours du navigateur
async function fontCss() {
    const face = async (w) => {
        const r = await fetch(`https://fonts.bunny.net/inter/files/inter-latin-${w}-normal.woff2`)
        const b = await r.blob()
        const src = await new Promise((res) => { const fr = new FileReader(); fr.onload = () => res(fr.result); fr.readAsDataURL(b) })
        return `@font-face { font-family: Inter; font-weight: ${w}; font-style: normal; src: url(${src}) format('woff2'); }`
    }
    try { return (await Promise.all([400, 500, 600].map(face))).join('\n') } catch { return '' }
}
const fileName = computed(() => `centres-${q.for === 'internal' ? 'interne' : q.for}-${q.from}_${q.to}.pdf`)
async function makePdf() {
    if (D.pdf === 'busy') return
    D.pdf = 'busy'
    D.pdfError = ''
    try {
        await document.fonts?.ready
        await settle()
        const [{ jsPDF }, { toPng }, css] = await Promise.all([import('jspdf'), import('html-to-image'), fontCss()])
        const pdf = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4', compress: true })
        const els = [...document.querySelectorAll('.sheet')]
        for (let i = 0; i < els.length; i++) {
            const png = await toPng(els[i], { pixelRatio: 2, backgroundColor: '#ffffff', fontEmbedCSS: css || undefined, skipFonts: !css })
            if (i) pdf.addPage()
            pdf.addImage(png, 'PNG', 0, 0, 297, 210, undefined, 'FAST')
        }
        pdf.save(fileName.value)
        D.pdf = 'done'
    } catch (e) {
        D.pdf = ''
        D.pdfError = e.message || 'erreur inconnue'
    }
}
// Chaque nouvelle répartition est mesurée (police chargée : la hauteur des rangées en dépend)
watch(sheets, () => settle(), { flush: 'post' })
onMounted(async () => {
    await load()
    await document.fonts?.ready
    await settle()
    // Ouvert depuis la fenêtre Rapport : le PDF se télécharge tout seul (pas dans un navigateur piloté : contrôles, captures)
    if (q.download && D.data && !navigator.webdriver) makePdf()
})

// ─── États pour ui:check et ui:shots (hors production) ──────────────────────
if (import.meta.env.DEV) {
    const SET = {
        chargement: () => { D.data = null; D.error = '' },
        erreur: () => { D.data = null; D.error = 'réponse 500 du serveur' },
        generation: () => { D.pdf = 'busy' },
        'erreur-pdf': () => { D.pdf = ''; D.pdfError = 'image trop grande' },
    }
    window.__uiStates = Object.keys(SET)
    window.__uiSetState = async (n) => { for (let i = 0; i < 100 && !D.data && !D.error; i++) await new Promise((r) => setTimeout(r, 100)); await SET[n](); await nextTick() }
    onBeforeUnmount(() => { delete window.__uiStates; delete window.__uiSetState })
}
</script>

<template>
    <Head :title="`Rapport · ${PERIOD}`" />
    <div class="rep">
        <div class="bar">
            <span class="bar-t"><span class="bar-b">Rapport des centres</span> · {{ PERIOD }} · {{ head }}</span>
            <span v-if="D.pdf === 'busy'" class="ui-muted">Création du PDF…</span>
            <span v-else-if="D.pdf === 'done'" class="ui-muted">PDF téléchargé.</span>
            <button type="button" class="ui-btn primary" :disabled="!D.data || D.pdf === 'busy'" @click="makePdf"><Download :size="14" :stroke-width="2" />Télécharger le PDF</button>
        </div>
        <Notice v-if="D.error" class="msg" tone="error" :closable="false" action="Réessayer" @act="load">Impossible de charger les chiffres des centres. Erreur : {{ D.error }}.</Notice>
        <Notice v-if="D.pdfError" class="msg" tone="error" :closable="false" action="Réessayer" @act="makePdf">Impossible de créer le PDF. Erreur : {{ D.pdfError }}.</Notice>
        <div class="sheets" :data-ui-ok="narrow ? '' : undefined">
        <div v-if="!D.data && !D.error" class="sheet"><div class="ui-sk" style="height: 400px" /></div>
        <div v-for="(s, i) in sheets" :key="i" class="sheet" :data-fit="s.fit">
            <header class="s-h">
                <div><div class="s-t">Centres · {{ PERIOD }}</div><div class="s-s">{{ head }}</div></div>
                <div v-if="MODE === 'indices'" class="s-s r">{{ idxBase }}</div>
            </header>
            <div class="s-b">
                <section v-for="(b, j) in s.blocks" :key="j" class="ui-block">
                    <div class="ui-sec">
                        <h2 class="ui-h2">{{ b.h ?? s.title }}{{ s.more ? ' (suite)' : '' }}</h2>
                        <span v-if="b.sub ?? s.sub" class="ui-sec-sub">{{ b.sub ?? s.sub }}</span>
                    </div>
                    <div class="ui-card"><ModelTable :t="b.t" /></div>
                </section>
            </div>
            <footer class="s-f">Centres · {{ PERIOD.charAt(0).toLowerCase() + PERIOD.slice(1) }} · page {{ i + 1 }} sur {{ sheets.length }}</footer>
        </div>
        </div>
    </div>
</template>

<style scoped>
/* Feuille A4 paysage (297 × 210 mm à 96 ppp), toujours en clair */
.rep { min-height: 100vh; padding: 0 0 40px; background: var(--bg-muted); color: var(--tx); font-family: var(--ui-font); font-size: 13.5px; font-feature-settings: 'cv11' 1; }
.bar { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; gap: 14px; height: 56px; padding: 0 24px; background: var(--bg); box-shadow: 0 1px 0 var(--line-2); font-size: 13px; }
.bar-b { font-weight: 600; color: var(--tx); }
.bar-t { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--tx-2); }
.msg { width: 1123px; max-width: calc(100% - 48px); margin: 20px auto 0; box-sizing: border-box; }
.sheet { position: relative; width: 1123px; height: 794px; margin: 24px auto 0; box-sizing: border-box; padding: 28px 32px 44px; background: #fff; box-shadow: var(--shadow-card); overflow: hidden; display: flex; flex-direction: column; gap: 18px; }
.s-h { display: flex; align-items: flex-start; justify-content: space-between; gap: 24px; padding-bottom: 12px; border-bottom: 1px solid var(--line-2); }
.s-t { font-size: 18px; font-weight: 600; letter-spacing: -0.012em; }
.s-s { margin-top: 2px; font-size: 12.5px; color: var(--tx-3); }
.s-s.r { text-align: right; }
.s-b { display: flex; flex-direction: column; gap: 22px; min-height: 0; }
.s-b :deep(.ui-table th) { position: static; }
.s-b :deep(td.l), .s-b :deep(td.l .sub) { white-space: nowrap; }
/* Téléphone : la feuille A4 garde sa mise en page et défile en largeur (data-ui-ok : défilement voulu) */
@media (max-width: 900px) { .sheets { overflow-x: auto; padding: 0 14px; } .bar { height: auto; min-height: 56px; flex-wrap: wrap; padding: 8px 14px; } .bar-t { white-space: normal; } }
.s-f { position: absolute; left: 32px; right: 32px; bottom: 18px; font-size: 11.5px; color: var(--tx-3); text-align: right; }
</style>
