<script setup>
/**
 * Bloc « Assignés en ce moment » de la vue Parc (retour du propriétaire, 01/12) : les numéros attribués dont la fin réelle est
 * à venir (assigned_at non nul, real_expires_at > maintenant), en deux groupes : affichés (fin d'affichage à venir), puis plus
 * affichés qui reçoivent encore les appels (jusqu'à la fin réelle) ; chacun par échéance la plus proche.
 * Relu toutes les 7 s sans squelette ni clignotement (les rangées gardent leur place, une rangée qui arrive s'éclaire un instant,
 * une rangée dont la fin réelle passe s'estompe jusqu'à la relecture suivante) ; les comptes à rebours suivent l'horloge de la
 * page (now, chaque seconde).
 * Écrit à la main (exception, comme Appels et Soldes) : ListTable n'a pas de rangées de groupe.
 */
import { computed, inject, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { Phone } from 'lucide-vue-next'
import Notice from '@/components/kit/Notice.vue'
import ScrollBox from '@/components/kit/ScrollBox.vue'
import { isNil } from '@/components/kit/table'
import { PF_CLS, PLATFORMS, PLATFORMS_IN, dt, fmtNum, getJson, hm, issueText, nf, since } from '@/lib/numeros'
import EntityName from '@/components/kit/EntityName.vue'

const { act, now } = inject('numeros')

const POLL_MS = 7000
const live = reactive({ items: null, at: null, error: '', failedAt: null })
// Rangées arrivées depuis la lecture précédente (éclairées une fois, à leur arrivée)
const fresh = ref(new Set())
let known = null
let timer = null
let inflight = false
// États simulés (captures) : la relecture est suspendue, sinon elle écraserait l'état
let frozen = false
async function load() {
    if (inflight || frozen) return
    inflight = true
    try {
        const r = await getJson('/data/phonenumbers/live')
        if (frozen) return
        const ids = new Set(r.items.map((x) => x.id))
        fresh.value = known ? new Set([...ids].filter((id) => !known.has(id))) : new Set()
        known = ids
        Object.assign(live, { items: r.items, at: r.at, error: '', failedAt: null })
    } catch (e) {
        if (frozen) return
        live.error = e.message
        live.failedAt ??= new Date().toISOString()
    } finally {
        inflight = false
    }
}
const onVisible = () => document.visibilityState === 'visible' && load()
onMounted(() => {
    load()
    timer = setInterval(() => document.visibilityState === 'visible' && load(), POLL_MS)
    document.addEventListener('visibilitychange', onVisible)
})
onBeforeUnmount(() => {
    clearInterval(timer)
    document.removeEventListener('visibilitychange', onVisible)
})

const ms = (iso) => (iso ? new Date(iso).getTime() : 0)
const shown = (r) => ms(r.display_end) > now.value
const over = (r) => ms(r.real_end) <= now.value
// Affichés d'abord (fin d'affichage la plus proche), puis les autres (fin réelle la plus proche) ; une rangée de groupe en tête
// de chacun, seulement s'il a des numéros. Une seule liste à clés : une rangée qui change de groupe garde sa ligne (pas de saut)
const groups = computed(() => {
    const rows = live.items ?? []
    const a = rows.filter(shown).sort((x, y) => ms(x.display_end) - ms(y.display_end))
    const b = rows.filter((r) => !shown(r)).sort((x, y) => ms(x.real_end) - ms(y.real_end))
    return { a, b }
})
const flat = computed(() => {
    const { a, b } = groups.value
    return [
        ...(a.length ? [{ grp: 'a', label: 'Affichés', tip: "Affichés sur le site de la source jusqu'à la fin d'affichage" }, ...a] : []),
        ...(b.length ? [{ grp: 'b', label: 'Plus affichés · reçoivent les appels', tip: "Plus affichés sur le site ; les appels arrivent encore jusqu'à la fin réelle" }, ...b] : []),
    ]
})
const pl = (n, s, p = `${s}s`) => `${nf(n)} ${n > 1 ? p : s}`
const subtitle = computed(() => {
    const rows = live.items
    if (!rows) return ''
    if (!rows.length) return ''
    const { a, b } = groups.value
    const n = rows.length
    const split = a.length && b.length ? ` : ${pl(a.length, 'affiché')}, ${nf(b.length)} plus affiché${b.length > 1 ? 's' : ''}` : a.length ? `, ${n > 1 ? 'tous affichés' : 'affiché'}` : `, plus affiché${n > 1 ? 's' : ''}`
    const sources = new Set(rows.map((r) => r.source).filter(Boolean)).size
    return `${pl(n, 'numéro assigné', 'numéros assignés')}${split} · ${pl(sources, 'source')}`
})

// Compte à rebours : « dans 4:12 » (minutes:secondes), « dans 1 h 05 » au-delà d'une heure
function left(iso) {
    const s = Math.max(0, Math.floor((ms(iso) - now.value) / 1000))
    if (s >= 3600) return `dans ${Math.floor(s / 3600)} h ${String(Math.floor((s % 3600) / 60)).padStart(2, '0')}`
    return `dans ${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`
}
// Plateforme : où le numéro est routé ; pas encore là où il est attendu, « · attendu X » (routage en cours) ; à corriger (même
// règle que le bloc À corriger : dernier routage il y a plus de 10 min, ou erreur du provider), « · à corriger » en rouge, comme
// la liste, le cas entier en infobulle
const pfOff = (r) => r.platform.current !== r.expected
const pfTail = (r) => (r.issue ? 'à corriger' : pfOff(r) ? `attendu ${PLATFORMS_IN[r.expected]}` : '')
const pfTip = (r) => {
    if (r.issue) return `À corriger : ${issueText(r.issue, r.provider?.name)}${r.issue.message && r.issue.case === 'error' ? ` (${r.issue.message})` : ''}`
    if (pfOff(r)) return `Attendu : ${PLATFORMS[r.expected]} ; routage en cours (dernier routage il y a moins de 10 min)`
    return `Attendu : ${PLATFORMS[r.expected]}`
}
const lastCall = (r) => (r.ongoing ? (r.ongoing > 1 ? `${nf(r.ongoing)} en cours` : 'en cours') : r.last_call ? `il y a ${since(r.last_call, now.value)}` : '—')

// Largeurs fixes : une rangée qui arrive ou part ne déplace pas les colonnes. Densité serrée (retraits de 9 px, comme les
// tableaux de Live) : les neuf colonnes tiennent à 1440 ; Plateforme prend le reste (272 px à 1440 : « Notre serveur · attendu
// Voxnode » en entier) ; « Provider · Company » à la largeur du couple le plus long (« EvenMedia · Vantage Conseil ») ; en-têtes
// de temps sur deux lignes, leurs valeurs sont plus courtes qu'eux. Somme des largeurs : 1 170 px, sous la carte à 1 440
// (1 176 px : rien n'est estompé ; relecture nuit 2). En dessous (1280, téléphone), le tableau défile.
// « Affiché à » : le même en-tête que la liste du Parc pour la source à qui le numéro est affiché
const COLS = [
    { k: 'number', label: 'Numéro', l: true, w: 162 },
    { k: 'source', label: 'Affiché à', l: true, w: 96, tip: 'Source à qui le numéro est affiché en ce moment' },
    { k: 'pair', label: 'Provider · Company', l: true, w: 222 },
    { k: 'pf', label: 'Plateforme', l: true, tip: "Où le numéro est routé en ce moment ; « attendu … » : pas encore là où il est attendu (routage de moins de 10 min) ; en rouge : à corriger, même règle que le bloc À corriger (le cas en infobulle)" },
    { k: 'start', label: 'Début', w: 62, tip: "Début de l'assignation" },
    { k: 'dend', label: "Fin\nd'affichage", w: 94, tip: "Temps qui reste avant la fin de l'affichage sur le site (heure en infobulle) ; passée : son heure" },
    { k: 'rend', label: 'Fin\nréelle', w: 98, tip: "Temps qui reste avant la fin réelle : les appels arrivent jusque-là (heure en infobulle)" },
    { k: 'calls', label: 'Appels', w: 64, tip: "Appels reçus depuis le début de l'assignation (hors tests), par le numéro appelé ; en cours compris" },
    { k: 'last', label: 'Dernier\nappel', w: 112, tip: "En cours : durée totale pas encore reçue, appel commencé il y a moins de 30 min (règle d'Appels)" },
]
const minW = `${COLS.reduce((t, c) => t + (c.w ?? 260), 0)}px`

// ─── États pour les captures et les contrôles (ui:shots, ui:check), hors production : rien n'est écrit en base ─────
// La copie locale n'a aucun numéro attribué en ce moment : rangées simulées sur de vrais numéros de la liste (pires cas : noms
// longs, deux groupes, appel en cours, numéro à corriger, rangée dont la fin réelle vient de passer)
const UI = {}
if (import.meta.env.DEV) {
    const COLORS = { SilissPay: 'indigo', TelOn: 'indigo', 'Vantage Conseil': 'rose', EvenMedia: 'yellow', 'Maj Digital': 'purple', 'LSJ Group': 'blue', MediaCall: 'green', NeoEditions: 'cyan', Boris: 'orange', 'Boris Even': 'blue', Accutel: 'green', Nexatel: 'violet', Zenicom: 'rose', EasyCo: 'teal' }
    const at = (m) => new Date(Math.floor(Date.now() / 1000) * 1000 + m * 60000).toISOString()
    const ready = () => new Promise((res) => {
        const t = setInterval(() => live.items && (clearInterval(t), res()), 50)
    })
    const sim = async (getRows, extra = {}) => {
        await ready()
        frozen = true
        const base = (await getJson('/data/phonenumbers?per_page=250')).items
        // Un numéro différent par rangée : le premier qui répond au critère, sinon le premier pas encore pris
        const used = new Set()
        const pick = (pred) => {
            const x = base.find((y) => pred(y) && !used.has(y.id)) ?? base.find((y) => !used.has(y.id))
            used.add(x.id)
            return x
        }
        const mk = (x, o) => ({
            id: x.id, number: x.number, company: { name: x.company, color: COLORS[x.company] ?? 'gray' }, provider: { name: x.provider, color: COLORS[x.provider] ?? 'gray' },
            platform: { current: 'voxnode', switching_to: null }, expected: x.provider === 'TelOn' ? 'selfhosted' : 'voxnode', issue: null, will_be_deleted: false,
            calls: 0, ongoing: 0, last_call: null, ...o,
        })
        fresh.value = new Set()
        Object.assign(live, { items: getRows(pick, mk), at: new Date().toISOString(), error: '', failedAt: null, ...extra })
    }
    const ROWS = (pick, mk) => [
        mk(pick((x) => x.provider === 'TelOn'), { source: 'Interne', platform: { current: 'selfhosted', switching_to: null }, assigned_at: at(-14), display_end: at(1.2), real_end: at(51.2), calls: 3, ongoing: 1, last_call: at(-0.4) }),
        mk(pick((x) => x.company === 'Vantage Conseil'), { source: 'Mehdi 2', assigned_at: at(-11), display_end: at(9), real_end: at(59), calls: 7, last_call: at(-2.5) }),
        mk(pick((x) => x.company === 'Maj Digital'), { source: 'Test 2', platform: { current: 'free', switching_to: null }, assigned_at: at(-4), display_end: at(16), real_end: at(66), calls: 0 }),
        mk(pick((x) => x.company === 'Vantage Conseil'), { source: 'Franck 2', platform: { current: 'free', switching_to: null }, issue: { case: 'wrong', since: at(-13), current: 'free', expected: 'voxnode' }, assigned_at: at(-19), display_end: at(19.5), real_end: at(69.5), calls: 0 }),
        mk(pick((x) => x.provider === 'EvenMedia'), { source: 'Franck', assigned_at: at(-2), display_end: at(18), real_end: at(68), calls: 1, ongoing: 1, last_call: at(-1) }),
        mk(pick((x) => x.provider === 'TelOn'), { source: 'Mehdi 2', platform: { current: 'voxnode', switching_to: 'selfhosted' }, assigned_at: at(-1), display_end: at(19), real_end: at(69), calls: 0 }),
        mk(pick((x) => x.company === 'LSJ Group'), { source: 'Interne', assigned_at: at(-71), display_end: at(-51), real_end: at(-0.1), calls: 12, last_call: at(-9) }),
        mk(pick((x) => x.company === 'SilissPay'), { source: 'Mehdi 2', assigned_at: at(-38), display_end: at(-18), real_end: at(32), calls: 24, ongoing: 2, last_call: at(-0.2) }),
        mk(pick((x) => x.provider === 'EvenMedia'), { source: 'Franck 2', issue: { case: 'error', since: at(-6), message: 'cURL error 28: Operation timed out after 10001 milliseconds', cause: 'Pas de réponse en 10 s' }, assigned_at: at(-58), display_end: at(-38), real_end: at(12), calls: 9, last_call: at(-26) }),
        mk(pick((x) => x.company === 'Maj Digital'), { source: 'Franck 2', assigned_at: at(-105), display_end: at(-85), real_end: at(84), calls: 31, last_call: at(-72) }),
    ]
    Object.assign(UI, {
        'direct-vide': async () => (await ready(), (frozen = true), Object.assign(live, { items: [], error: '' })),
        'direct-lignes': () => sim(ROWS),
        'direct-a-corriger': () => sim((pick, mk) => ROWS(pick, mk).filter((r) => r.issue || r.ongoing)),
        'direct-non-actualise': () => sim(ROWS, { error: 'HTTP 500', failedAt: at(-1.5) }),
        'direct-chargement': async () => (await ready(), (frozen = true), Object.assign(live, { items: null, error: '' })),
        'direct-erreur': async () => (await ready(), (frozen = true), Object.assign(live, { items: null, error: 'HTTP 500' })),
    })
}
defineExpose({ uiStates: UI, freeze: () => (frozen = true), live })
</script>

<template>
    <section class="ui-block">
        <div class="ui-sec">
            <h2 class="ui-h2">Assignés en ce moment</h2>
            <span v-if="subtitle" class="ui-sec-sub">{{ subtitle }}</span>
            <div v-if="live.error && live.items" class="ui-sec-tools">
                <span class="ui-fresh err" :title="`Réponse du serveur : ${live.error}`">Non actualisé depuis {{ hm(live.at) }}</span>
                <button type="button" class="ui-btn" @click="load">Réessayer</button>
            </div>
        </div>
        <Notice v-if="live.error && !live.items" tone="error" text="Impossible de charger les numéros assignés." action="Réessayer" :closable="false" :title="`Réponse du serveur : ${live.error}`" @act="load" />
        <div v-else class="ui-card lv">
            <ScrollBox>
                <table class="ui-table pin dense" :style="{ minWidth: minW }" :aria-busy="!live.items">
                    <colgroup><col v-for="c in COLS" :key="c.k" :style="c.w ? { width: `${c.w}px` } : null" /></colgroup>
                    <thead>
                        <tr><th v-for="c in COLS" :key="c.k" class="w2" :class="c.l && 'l'" :title="c.tip"><template v-for="(t, j) in c.label.split('\n')" :key="j"><br v-if="j" />{{ t }}</template></th></tr>
                    </thead>
                    <tbody>
                        <template v-if="!live.items">
                            <tr v-for="n in 3" :key="n" class="r-plain sk"><td v-for="c in COLS" :key="c.k" :class="c.l && 'l'"><div class="ui-sk" /></td></tr>
                        </template>
                        <tr v-else-if="!live.items.length" class="r-plain"><td :colspan="COLS.length" class="l empty">Aucun numéro assigné en ce moment.</td></tr>
                        <template v-else>
                        <template v-for="r in flat" :key="r.grp ?? r.id">
                            <tr v-if="r.grp" class="r-plain"><td :colspan="COLS.length" class="l ui-grp-row" :title="r.tip">{{ r.label }}</td></tr>
                            <tr v-else class="r-link" :class="[fresh.has(r.id) && 'in', over(r) && 'gone']" @click="act.openSheet(r.id)">
                                <td class="l"><div class="v numc"><span class="num">{{ fmtNum(r.number) }}</span><button v-if="act.softphone.value" type="button" class="ui-btn icon sm" :title="`Appeler ${fmtNum(r.number)} avec le softphone`" :aria-label="`Appeler ${fmtNum(r.number)}`" @click.stop="act.call(r.number)"><Phone :size="13" :stroke-width="2" /></button></div></td>
                                <td class="l" :class="!r.source && 'zero'"><div class="v clip" :title="r.source"><EntityName kind="source" :name="r.source" /></div></td>
                                <td class="l"><div class="v clip pct" :title="`${r.provider?.name ?? '—'} · ${r.company?.name ?? '—'}`"><span class="ui-ctag pw" data-entity="provider" :class="`c-${r.provider?.color}`">{{ r.provider?.name ?? '—' }}</span><span class="ui-ctag cw" data-entity="company" :class="`c-${r.company?.color}`">{{ r.company?.name ?? '—' }}</span></div></td>
                                <td class="l"><div class="v clip" :class="r.issue && 'ui-neg'" :title="pfTip(r)"><i v-if="PF_CLS[r.platform.current]" class="ui-pf" :class="PF_CLS[r.platform.current]" />{{ PLATFORMS[r.platform.current] }}<span v-if="pfTail(r)" :class="!r.issue && 'ui-muted'"> · {{ pfTail(r) }}</span></div></td>
                                <td><div class="v" :title="dt(r.assigned_at)">{{ hm(r.assigned_at) }}</div></td>
                                <td><div class="v" :class="!shown(r) && 'ui-muted'" :title="`Fin de l'affichage : ${dt(r.display_end)}`">{{ shown(r) ? left(r.display_end) : hm(r.display_end) }}</div></td>
                                <td><div class="v" :class="over(r) && 'ui-muted'" :title="`Fin réelle : ${dt(r.real_end)}`">{{ over(r) ? hm(r.real_end) : left(r.real_end) }}</div></td>
                                <td :class="isNil(nf(r.calls)) && 'zero'"><div class="v">{{ nf(r.calls) }}</div></td>
                                <td :class="lastCall(r) === '—' && 'zero'"><div class="v" :title="r.last_call ? `Dernier appel : ${dt(r.last_call)}` : null">{{ lastCall(r) }}</div></td>
                            </tr>
                        </template>
                        </template>
                    </tbody>
                </table>
            </ScrollBox>
        </div>
    </section>
</template>

<style scoped>
.lv table { table-layout: fixed; }
.lv td .v { overflow: hidden; text-overflow: ellipsis; }
.num { white-space: nowrap; font-variant-numeric: tabular-nums; }
/* Case Numéro : le numéro et le bouton d'appel (26 px, marges -4 / -3 px dans une ligne de 19 px), jamais coupés, comme la liste */
.lv td .v.numc { display: flex; align-items: baseline; gap: 4px; overflow: visible; }
.numc .num { flex: none; }
.numc .ui-btn { flex: none; align-self: flex-start; margin: -4px 0 -3px; }
.pct .pw { margin-right: 4px; }
.clip { overflow: hidden; text-overflow: ellipsis; }
.cd { font-variant-numeric: tabular-nums; }
/* Squelette : une barre par case, à la hauteur des rangées chargées (19 px) */
.sk .ui-sk { height: 13px; margin: 3px 0; }
.sk td:not(.l) .ui-sk { width: 60%; max-width: 64px; margin-left: auto; }
/* Arrivée : la rangée s'éclaire une fois puis revient à son fond ; fin réelle passée : estompée jusqu'à la relecture suivante */
.in td { animation: lv-in 2.4s ease-out; }
@keyframes lv-in { 0%, 30% { background-color: var(--acc-bg); } 100% { background-color: transparent; } }
.gone td { opacity: 0.45; }
</style>
