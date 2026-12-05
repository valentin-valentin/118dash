<script setup>
/**
 * Vue Audit RSVA de la page Numéros : nos numéros sont-ils toujours officiellement en service, au bon tarif ?
 * Les numéros vérifiés sont ceux des filtres (les mêmes que le Parc) ou la sélection venue du Parc.
 * Une section par résultat, mêmes colonnes ; « En service » repliée. L'audit continue quand on change de vue (rsvaAudit.js).
 */
import { computed, inject, onMounted, reactive, ref, watch } from 'vue'
import { ChevronRight, ExternalLink } from 'lucide-vue-next'
import ListTable from '@/components/kit/ListTable.vue'
import SelectionBar from '@/components/kit/SelectionBar.vue'
import Btn from '@/components/kit/Btn.vue'
import Notice from '@/components/kit/Notice.vue'
import SearchField from '@/components/kit/SearchField.vue'
import { dt, fmtNum, getJson, hm, nf, qs } from '@/lib/numeros'
import { until } from '@/lib/marques'
import { GROUPS, audit, done, failed, minutesFor, startAudit, stopAudit } from '@/components/numeros/rsvaAudit'
import EntityName from '@/components/kit/EntityName.vue'

const { f, act, tick, parcFilter, busy } = inject('numeros')

// Sélection venue du Parc (« Vérifier au RSVA ») : ces numéros seulement, jusqu'à ce qu'on l'abandonne
const fromSel = ref(null)
try {
    fromSel.value = JSON.parse(sessionStorage.getItem('rsva-ids') ?? 'null')
    sessionStorage.removeItem('rsva-ids')
} catch {
    fromSel.value = null
}
const url = computed(() => `/data/phonenumbers/rsva-audit/numbers?${qs(fromSel.value?.length ? { ids: fromSel.value, state: 'all' } : parcFilter.value)}`)
const preview = reactive({ n: null, error: '' })
async function loadPreview() {
    try {
        preview.n = (await getJson(url.value)).length
        preview.error = ''
    } catch (e) {
        preview.error = e.message
    }
}
onMounted(loadPreview)
watch(tick, loadPreview)
watch(fromSel, loadPreview)
const mins = (n) => (minutesFor(n) <= 1 ? "moins d'une minute" : `environ ${minutesFor(n)} min`)
const left = computed(() => audit.rows.length - done.value)
const start = () => startAudit(url.value)

const open = reactive({ active: false })
const counts = computed(() => ({ inactive: audit.rows.filter((r) => r.group === 'inactive').length, bad_tariff: audit.rows.filter((r) => r.group === 'bad_tariff').length }))
// Recherche dans les résultats : numéro (sous toute forme), company, provider, opérateur, titulaire, service
const find = ref('')
const digits = (s) => String(s ?? '').replace(/\D/g, '').replace(/^33/, '0')
const hit = (r) => {
    const q = find.value.trim().toLowerCase()
    if (!q) return true
    const d = q.replace(/\D/g, '').replace(/^33/, '0')
    if (d.length >= 2 && /^[\d\s.+()-]+$/.test(q) && digits(r.phonenumber).includes(d)) return true
    return [r.company, r.provider, r.operator, r.holder, r.service].some((v) => v && v.toLowerCase().includes(q))
}
const groups = computed(() => GROUPS.map((g) => ({ ...g, rows: audit.rows.filter((r) => r.group === g.key && hit(r)) })).filter((g) => g.rows.length))
const doneRows = computed(() => audit.rows.some((r) => r.group))
const selected = ref([])
const selRows = computed(() => audit.rows.filter((r) => selected.value.includes(r.id)))
// Mise en page fixe : mêmes largeurs au pixel dans chaque section (Hors service, Mauvais tarif, En service) ; Titulaire prend le reste.
// Deux lignes par numéro : company sous le provider (ordre « Provider · Company »), date de l'état officiel sous le statut
const cols = [
    // Largeurs mesurées à 1440 (retraits de 14 px, 20 au bord) sur le texte le plus long, avec 2 à 5 px de marge (au pixel près,
    // l'arrondi des captures coupait encore le numéro) : Numéro entier (case 15 + 10, numéro 102 px à chiffres tabulaires) pour
    // cocher en sachant lequel ; « Vantage Conseil », « depuis le 2 mars 2025 », « 0,80 € / min », « EvenMedia SAS », « Numero08 ↗ »
    // entiers. Titulaire prend le reste (257 px à 1440, 112 à 1280 : un titulaire long y est coupé, entier en infobulle)
    { k: 'number', label: 'Numéro', l: true, w: '166px' },
    { k: 'pair', label: 'Provider · Company', l: true, w: '157px' },
    { k: 'source', label: 'Affiché à', l: true, w: '100px', tip: 'Source à qui le numéro est affiché en ce moment' },
    { k: 'status', label: 'Statut officiel', l: true, gs: true, w: '174px', tip: "État du numéro à l'annuaire officiel des numéros surtaxés (Numero08) ; dessous, depuis quand" },
    { k: 'tariff', label: 'Tarif', l: true, w: '107px', tip: 'Attendu : 0,80 € / min (code du tarif en infobulle)' },
    { k: 'operator', label: 'Opérateur', l: true, w: '131px' },
    { k: 'holder', label: 'Titulaire', l: true, tip: 'Titulaire du numéro au registre ; dessous, le service déclaré' },
    { k: 'link', label: 'Annuaire', l: true, w: '118px', raw: true, tip: 'Fiche du numéro sur Numero08, annuaire officiel des numéros surtaxés' },
]
// Date de début de l'état RSVA (numero08.com : « period.from ») : forme AAAA-MM-JJ, avec ou sans heure, ou JJ/MM/AAAA ;
// une forme inconnue s'écrit telle quelle (une date illisible cassait tout le tableau : RangeError, 04/12)
// Tarif renvoyé par numero08.com (« Service 0,80 € / min + prix d'un appel ») : la partie utile seulement, comme l'ancienne page ;
// le libellé complet et le code en infobulle
const tariffText = (r) => r.tariff_label?.replace(/^Service\s*/i, '').replace(/\s*\+\s*prix d.un appel$/i, '') || r.tariff_code || '—'
// Opérateur du registre en nom court (« Société Française du Radiotéléphone - SFR » → « SFR ») ; nom complet en infobulle.
// Règle : le sigle après « - » s'il y en a un, sinon les formes juridiques retirées (SA, SAS, SARL…) ; un nom court reste tel quel
function opShort(o) {
    if (!o) return '—'
    const t = String(o).trim()
    const tail = t.match(/\s[-–]\s*([^-–]{2,24})$/)
    if (tail) return tail[1].trim()
    return t.replace(/\b(SA|SAS|SASU|SARL|SE|S\.A\.S?\.?)\b\.?/g, '').replace(/\s{2,}/g, ' ').replace(/[\s,]+$/, '').trim() || t
}
function day(s) {
    if (!s) return '—'
    const t = String(s)
    const iso = t.match(/^(\d{4})-(\d{2})-(\d{2})/)
    const fr = t.match(/^(\d{2})\/(\d{2})\/(\d{4})/)
    const ymd = iso ? `${iso[1]}-${iso[2]}-${iso[3]}` : fr ? `${fr[3]}-${fr[2]}-${fr[1]}` : null
    return ymd ? dt(`${ymd}T12:00:00Z`).replace(/ \d\d:\d\d$/, '') : t
}
const remove = () => act.del({ ids: [...selected.value], rows: selRows.value.map((r) => ({ ...r, assigned_at: r.source ? 1 : null })), done: () => markDeleted() })
function markDeleted() {
    for (const r of selRows.value) r.source ? (r.will_be_deleted = true) : (r.deleted = true)
    selected.value = []
}

// ─── États pour les captures et les contrôles (ui:shots, ui:check), hors production : l'API Numero08 n'est pas appelée,
// les réponses sont simulées sur de vrais numéros du parc (un de chaque résultat, puis En service) ─────────────────
const UI = {}
if (import.meta.env.DEV) {
    const ready = () => until(() => preview.n != null || preview.error, 15000)
    const fake = async (n) => {
        // Liste paginée du parc (légère) plutôt que les 500 numéros de l'audit
        const rows = (await getJson('/data/phonenumbers')).items.slice(0, n).map((x) => ({ id: x.id, phonenumber: x.number, source: x.source, display_end: x.display_end, company: x.company, provider: x.provider, group: null }))
        // Réponses cohérentes avec la fiche du numéro (revue O4, finition 3) : titulaire = sa company, opérateur = son provider
        const R = (r) => [
            { group: 'inactive', status_label: 'Résilié', tariff_code: 'D080', tariff_label: "Service 0,80 € / min + prix d'un appel", operator: 'Société Française du Radiotéléphone - SFR', holder: 'EVENMEDIA SERVICES DE RENSEIGNEMENTS TÉLÉPHONIQUES SAS', service: 'Renseignements téléphoniques et mise en relation', since: '2026-11-14T00:00:00+01:00', public_url: 'https://www.numero08.fr/' },
            { group: 'bad_tariff', status_label: 'En service', tariff_code: 'D050', tariff_label: '0,50 € / min', operator: r.provider, holder: r.company, service: 'Annuaire', since: '2025-03-02', public_url: 'https://www.numero08.fr/' },
            { group: 'unknown', status_label: 'Inconnu', error: 'Absent du registre' },
            { group: 'error', status_label: null, error: 'Accès à Numero08 refusé', detail: "Jeton d'accès invalide (HTTP 404)" },
        ]
        rows.forEach((r, i) => Object.assign(r, R(r)[i] ?? { group: 'active', status_label: 'En service', tariff_code: 'D080', tariff_label: '0,80 € / min', operator: r.provider, holder: r.company, service: 'Renseignements', since: '2025-06-10', public_url: 'https://www.numero08.fr/' }))
        return rows
    }
    const finished = async () => {
        await ready()
        Object.assign(audit, { rows: await fake(12), running: false, finishedAt: new Date().toISOString(), stoppedAt: null, error: '' })
    }
    Object.assign(UI, {
        'audit-en-cours': async () => {
            await ready()
            const rows = await fake(40)
            rows.slice(8).forEach((r) => (r.group = null))
            Object.assign(audit, { rows, running: true })
        },
        'audit-en-pause': async () => {
            await ready()
            Object.assign(audit, { rows: await fake(40), running: true, paused: true })
        },
        'audit-termine': finished,
        'audit-en-service-ouvert': async () => (await finished(), (open.active = true)),
        'audit-recherche': async () => (await finished(), (find.value = audit.rows[1]?.company ?? '')),
        'audit-recherche-vide': async () => (await finished(), (find.value = 'zzzz')),
        'audit-selection': async () => (await finished(), (selected.value = audit.rows.filter((r) => r.group === 'inactive' || r.group === 'bad_tariff').map((r) => r.id))),
        'audit-arrete': async () => (await finished(), Object.assign(audit, { finishedAt: null, stoppedAt: new Date().toISOString() })),
        'audit-erreur': async () => (await ready(), (audit.error = 'HTTP 500')),
        'selection-du-parc': async () => {
            await ready()
            preview.n = null
            fromSel.value = (await getJson('/data/phonenumbers')).items.slice(0, 3).map((r) => r.id)
            await until(() => preview.n != null || preview.error, 20000)
        },
        chargement: async () => (await ready(), (preview.n = null)),
        erreur: async () => (await ready(), Object.assign(preview, { n: null, error: 'HTTP 500' })),
    })
}
defineExpose({ uiStates: UI })
</script>

<template>
    <section class="ui-block">
        <!-- L'état de l'audit tient dans la ligne de titre : ce qui sera vérifié, l'avancement, puis le résultat -->
        <div class="ui-sec">
            <h2 class="ui-h2">Audit RSVA</h2>
            <span v-if="audit.running || !(audit.error || preview.error)" class="ui-sec-sub run-t">
                <template v-if="audit.running">
                    {{ nf(done) }} / {{ nf(audit.rows.length) }} vérifiés · {{ mins(left) }}
                    <template v-if="audit.paused"> · en pause 30 s (limite de l'API Numero08)</template>
                </template>
                <template v-else-if="audit.finishedAt || audit.stoppedAt">
                    {{ audit.finishedAt ? `terminé à ${hm(audit.finishedAt)}` : `arrêté à ${hm(audit.stoppedAt)}` }} · {{ nf(done - failed) }} vérifiés sur {{ nf(audit.rows.length) }}<template v-if="failed"> ({{ nf(failed) }} erreur{{ failed > 1 ? 's' : '' }} de vérification)</template> ·
                    <span :class="counts.inactive && 'ui-neg'">{{ counts.inactive ? `${nf(counts.inactive)} hors service` : 'aucun hors service' }}</span>,
                    <span :class="counts.bad_tariff && 'ui-neg'">{{ counts.bad_tariff ? `${nf(counts.bad_tariff)} au mauvais tarif` : 'aucun au mauvais tarif' }}</span>
                </template>
                <template v-else-if="preview.n != null">{{ nf(preview.n) }} numéro{{ preview.n > 1 ? 's' : '' }} à vérifier · {{ mins(preview.n) }}</template>
                <template v-if="!audit.running"> · <span title="Code D080">tarif attendu 0,80 € / min</span></template>
                <template v-if="fromSel?.length && !audit.running"> · sélection venue du Parc <button type="button" class="lk" @click="fromSel = null">utiliser les filtres</button></template>
            </span>
            <div class="ui-sec-tools">
                <SearchField v-if="doneRows" v-model="find" placeholder="Numéro, company, titulaire…" label="Rechercher dans les résultats" width="210px" />
                <button v-if="audit.running" type="button" class="ui-btn" @click="stopAudit">Arrêter</button>
                <Btn v-else primary :disabled="!preview.n" @click="start">{{ audit.finishedAt || audit.stoppedAt ? "Relancer l'audit" : "Lancer l'audit" }}</Btn>
            </div>
        </div>
        <!-- Erreur de chargement ou de lancement : Notice avec Réessayer, comme les autres blocs (code du serveur en infobulle) -->
        <Notice v-if="!audit.running && audit.error" tone="error" text="Impossible de lancer l'audit." action="Réessayer" :closable="false" :title="`Réponse du serveur : ${audit.error}`" @act="start" />
        <Notice v-else-if="!audit.running && preview.error" tone="error" text="Impossible de compter les numéros à vérifier." action="Réessayer" :closable="false" :title="`Réponse du serveur : ${preview.error}`" @act="loadPreview" />
        <p v-if="doneRows && find.trim() && !groups.length" class="ui-note">Aucun résultat pour « {{ find.trim() }} ».</p>
    </section>

    <section v-for="g in groups" :key="g.key" class="ui-block">
        <div class="ui-sec">
            <h2 class="ui-h2" :title="g.tip">{{ g.label }}</h2>
            <span class="ui-sec-sub">{{ nf(g.rows.length) }} numéro{{ g.rows.length > 1 ? 's' : '' }}<template v-if="g.rows.some((r) => r.source)"> · {{ nf(g.rows.filter((r) => r.source).length) }} affiché{{ g.rows.filter((r) => r.source).length > 1 ? 's' : '' }} en ce moment</template></span>
            <div v-if="g.key === 'active'" class="ui-sec-tools"><button type="button" class="ui-more lk" @click="open.active = !open.active">{{ open.active ? 'Replier' : 'Afficher' }}<ChevronRight v-if="!open.active" :size="14" :stroke-width="2" /></button></div>
        </div>
        <div v-if="g.key !== 'active' || open.active" class="ui-card rs">
            <ListTable v-model:selected="selected" :cols="cols" :rows="g.rows" :selectable="g.key !== 'active'" link @row="(r) => act.openSheet(r.id)">
                <template #c-number="{ r }">
                    <div class="v num clip">{{ fmtNum(r.phonenumber) }}</div>
                    <div class="d wrap">
                        <template v-if="r.deleted">Supprimé</template>
                        <template v-else-if="r.will_be_deleted">Sera supprimé · {{ hm(r.display_end) }} <button type="button" class="lk sm" @click.stop="act.cancelDeletion({ id: r.id, number: r.phonenumber }), (r.will_be_deleted = false)">Annuler</button> <button type="button" class="lk sm" @click.stop="act.forceDelete({ id: r.id, number: r.phonenumber, source: r.source })">Supprimer maintenant</button></template>
                    </div>
                </template>
                <template #c-pair="{ r }"><div class="v clip" :title="`${r.provider ?? '—'} · ${r.company ?? '—'}`"><EntityName kind="provider" :name="r.provider" /></div><div class="d clip"><EntityName v-if="r.company" kind="company" :name="r.company" /></div></template>
                <template #c-source="{ r }"><div class="v clip"><EntityName kind="source" :name="r.source" /></div></template>
                <template #c-status="{ r }"><div v-if="g.key === 'error'" class="v err" :title="r.detail ? `${r.error} : ${r.detail}` : r.error">{{ r.error ?? '—' }}</div><template v-else><div class="v" :class="(g.key === 'inactive') && 'ui-neg'">{{ r.status_label ?? '—' }}</div><div class="d">{{ r.since ? `depuis le ${day(r.since)}` : '' }}</div></template></template>
                <template #c-tariff="{ r }"><div class="v clip" :class="g.key === 'bad_tariff' && 'ui-neg'" :title="[r.tariff_label, r.tariff_code && `code ${r.tariff_code}`].filter(Boolean).join(' · ') || null">{{ tariffText(r) }}</div></template>
                <template #c-operator="{ r }"><div class="v wrap" :title="opShort(r.operator) !== r.operator ? r.operator : null">{{ opShort(r.operator) }}</div></template>
                <template #c-holder="{ r }"><div class="v wrap">{{ r.holder ?? '—' }}</div><div class="d wrap">{{ r.service && r.service !== r.holder ? r.service : '' }}</div></template>
                <template #c-link="{ r }"><a v-if="r.public_url" class="ext" :href="r.public_url" target="_blank" rel="noopener" @click.stop>Numero08<ExternalLink :size="12" :stroke-width="2" /></a></template>
            </ListTable>
        </div>
    </section>

    <SelectionBar :count="selected.length" :label="`${nf(selected.length)} numéro${selected.length > 1 ? 's' : ''} sélectionné${selected.length > 1 ? 's' : ''}`" :busy="busy" @clear="selected = []">
        <button type="button" class="ui-btn" @click="remove">Supprimer</button>
    </SelectionBar>
</template>

<style scoped>
.run-t .lk { font-size: inherit; }
/* Le titre ne se coupe pas quand la recherche des résultats prend place à droite */
.ui-sec > .ui-h2 { white-space: nowrap; }
.num { white-space: nowrap; font-variant-numeric: tabular-nums; }
.clip { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
/* Opérateur et titulaire du registre : noms longs (« Société Française du Radiotéléphone - SFR ») à la ligne, jamais coupés ni superposés */
.wrap { white-space: normal; overflow-wrap: anywhere; }
/* Largeurs tenues au pixel, quelles que soient les données (T10 entre les sections) ; défile en dessous de 1 032 px */
.rs :deep(table.lt) { table-layout: fixed; min-width: 1032px; }
/* Erreur de vérification : la cause sur les deux lignes de la rangée (texte entier en infobulle) */
.err { white-space: normal; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.wrap { white-space: normal; }
.lk { padding: 0; border: 0; background: transparent; color: var(--acc); font: inherit; font-weight: 500; cursor: pointer; }
.lk.sm { font-size: 12px; margin-left: 6px; }
.ext { display: inline-flex; align-items: center; gap: 4px; color: var(--acc); font-size: 13px; font-weight: 500; text-decoration: none; }
</style>
