<script setup>
/**
 * Fiche d'un numéro (fenêtre de la page Numéros) : où il en est, ce qui lui est arrivé, et ses actions.
 * Actions toujours dans le même ordre (Appeler, Router, Modifier, Vérifier au RSVA, Supprimer) : on clique à l'endroit habituel.
 * Router passe en principal s'il est à corriger, sans changer de place ; sinon aucune action principale (un numéro correct n'a
 * pas de décision en attente). « … » seulement quand il y a deux suppressions possibles (annuler, maintenant).
 * Sous-titre : les pastilles Provider · Company (PcTags, comme partout) ; l'affichage et la suppression sont dans les faits (rien n'est dit deux fois).
 * Gabarit des fenêtres du kit (revues D3, N1, finition 3) : la fiche porte sa DetailDialog ; les actions sont dans #actions (à droite
 * du titre, sous le titre au téléphone), elles restent en vue quand les tableaux défilent, comme Fournisseurs et Liste noire.
 * Largeur ajustée (fit, 820 px) : les deux tableaux tiennent sans trou au milieu des rangées (revue D1, finition 3).
 * verify : la vérification RSVA est lancée à l'ouverture (« Vérifier au RSVA » d'une rangée d'À corriger).
 */
import { computed, inject, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { ChevronRight, MoreHorizontal } from 'lucide-vue-next'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import Notice from '@/components/kit/Notice.vue'
import ScrollBox from '@/components/kit/ScrollBox.vue'
import { isNil } from '@/components/kit/table'
import { hm as hdur, plural } from '@/lib/format'
import { PF_CLS, PLATFORMS, REASON_TIP, dt, endAt, fmtNum, getJson, hm, issueCase, issueText, minutes, nf, reason, since, span } from '@/lib/numeros'
import EntityName from '@/components/kit/EntityName.vue'
import PcTags from '@/components/sources/PcTags.vue'
import { ent } from '@/lib/entityColor'

const open = defineModel('open', { type: Boolean, default: false })
const props = defineProps({ id: { type: Number, required: true }, verify: { type: Boolean, default: false } })
const { act, relaunch, now, tick } = inject('numeros')
const title = ref('Numéro')
const sub = ref('')

const s = reactive({ data: null, error: '', missing: false })
const rsva = reactive({ busy: false, data: null, at: null })
async function load() {
    try {
        s.data = await getJson(`/data/phonenumbers/${props.id}/sheet`)
        s.error = ''
        s.missing = false
        const d = s.data
        title.value = fmtNum(d.number)
        sub.value = [d.provider ?? '—', d.company ?? '—'].join(' · ')
        const x = relaunch[d.id]
        if (x?.state === 'wait' && d.last_log && new Date(d.last_log.at) >= new Date(x.at) - 1000) Object.assign(x, { state: d.last_log.ok ? 'ok' : 'fail', log: d.last_log })
    } catch (e) {
        s.missing = e.message.includes('404')
        s.error = e.message
        title.value = 'Numéro'
        sub.value = ''
    }
}
onMounted(async () => {
    await load()
    if (props.verify && s.data) checkRsva()
})
watch(() => props.id, load)
watch(tick, load)
// Après une relance : relu toutes les 5 s jusqu'au résultat (2 min au plus)
const rl = computed(() => relaunch[props.id])
let timer = setInterval(() => rl.value?.state === 'wait' && now.value - new Date(rl.value.at) < 120000 && load(), 5000)
onBeforeUnmount(() => clearInterval(timer))

const menu = ref(false)
const onDoc = (e) => !e.target.closest('.more') && (menu.value = false)
onMounted(() => document.addEventListener('mousedown', onDoc))
onBeforeUnmount(() => document.removeEventListener('mousedown', onDoc))

async function checkRsva() {
    rsva.busy = true
    try {
        rsva.data = await getJson(`/data/phonenumbers/${props.id}/rsva-status`)
        rsva.at = new Date().toISOString()
    } catch (e) {
        rsva.data = { group: 'error', error: "Le panel n'a pas répondu", detail: e.message }
    } finally {
        rsva.busy = false
    }
}
const rsvaText = computed(() => {
    const r = rsva.data
    if (!r) return ''
    if (r.group === 'error') return `vérification impossible : ${r.error.charAt(0).toLowerCase()}${r.error.slice(1)}`
    // Le tarif en euros (code en infobulle, comme l'audit) ; attendu : 0,80 € / min
    const tariff = r.tariff_label ?? r.tariff_code
    return [r.status_label, tariff ? `${tariff}${r.tariff_ok ? '' : ' (attendu : 0,80 € / min)'}` : '', r.operator, `vérifié à ${hm(rsva.at)}`].filter(Boolean).join(' · ')
})
const tgt = computed(() => ({ ids: [s.data.id], rows: [s.data], done: load }))
const d = computed(() => s.data)
// Router en premier quand le numéro est à corriger, sauf s'il est inconnu chez son provider (un routage échouerait encore)
const routeFirst = computed(() => d.value?.issue && !d.value.issue.unknown)
// « — » et zéro en gris (--tx-4), comme dans la liste (règle NIL du kit)
const nil = (v) => isNil(v) && 'nil'
// Plateforme relevée à l'attribution : en infobulle de la rangée seulement (Voxnode sur toutes les lignes de la base, même pour
// un numéro attendu sur notre serveur : pas une colonne tant que voxnode118 n'a pas confirmé la valeur)
const aTip = (a) => `Plateforme relevée à l'attribution : ${PLATFORMS[a.platform] ?? '—'}${a.endpoint ? ` (${a.endpoint})` : ''}`
// États pour les captures et les contrôles (ui:shots, ui:check), hors production : la page les déclare (rien n'est écrit)
defineExpose(import.meta.env.DEV ? { s, rsva, menu } : {})
// Message d'un routage en échec : la cause traduite, le message du provider en infobulle
const msgTip = (l) => (l.ok ? null : [l.cause, l.message !== l.cause ? l.message : ''].filter(Boolean).join(' · ') || null)
</script>

<template>
    <DetailDialog v-model:open="open" :title="title" :sub="sub" fit link>
        <template v-if="s.data" #sub><PcTags :p="{ provider: ent('provider', s.data.provider), company: ent('company', s.data.company) }" /></template>
        <template v-if="d && !s.error && !s.missing" #actions>
            <template v-if="!d.deleted_at">
                <button v-if="act.softphone.value" type="button" class="ui-btn" @click="act.call(d.number)">Appeler</button>
                <button type="button" class="ui-btn" :class="routeFirst && 'primary'" :disabled="rl?.state === 'wait'" @click="act.route(tgt)">Router</button>
                <button type="button" class="ui-btn" @click="act.edit(tgt)">Modifier</button>
            </template>
            <button type="button" class="ui-btn" :disabled="rsva.busy" @click="checkRsva">{{ rsva.busy ? 'Vérification…' : 'Vérifier au RSVA' }}</button>
            <button v-if="d.deleted_at" type="button" class="ui-btn" @click="act.restore(tgt)">Restaurer</button>
            <div v-else-if="d.will_be_deleted" class="more">
                <button type="button" class="ui-btn icon" aria-label="Suppression prévue : annuler, ou supprimer maintenant" :aria-expanded="menu" @click="menu = !menu"><MoreHorizontal :size="16" :stroke-width="2" /></button>
                <div v-if="menu" class="ui-pop right">
                    <button type="button" class="ui-opt" @click="(menu = false), act.cancelDeletion(d)">Annuler la suppression</button>
                    <button type="button" class="ui-opt" @click="(menu = false), act.forceDelete(d)">Supprimer maintenant</button>
                </div>
            </div>
            <button v-else type="button" class="ui-btn danger" @click="act.del(tgt)">Supprimer</button>
        </template>

        <div class="w">
            <p v-if="s.missing" class="ui-note pad">Ce numéro n'existe pas.</p>
            <div v-else-if="s.error" class="pad"><Notice tone="error" text="Impossible de charger la fiche." action="Réessayer" :closable="false" :title="`Réponse du serveur : ${s.error}`" @act="load" /></div>
            <div v-else-if="!d" class="ui-sk" />
            <div v-else class="sheet">
                <dl class="ui-facts stack">
                    <div v-if="rl"><dt>Relance du routage</dt><dd><span :class="rl.state === 'fail' && 'ui-neg'">{{ rl.state === 'wait' ? `relancé à ${hm(rl.at)}, en attente du résultat…` : rl.state === 'ok' ? `réussie à ${hm(rl.log?.at ?? rl.at)}` : `échec : ${rl.log?.cause ?? rl.log?.message ?? ''}` }}</span></dd></div>
                    <div><dt>Plateforme</dt><dd><i v-if="PF_CLS[d.platform.current]" class="ui-pf" :class="PF_CLS[d.platform.current]" />{{ PLATFORMS[d.platform.current] }}<span class="ui-muted"> · {{ d.endpoint ?? 'aucune adresse' }}</span><template v-if="d.platform.switching_to"> · bascule vers {{ PLATFORMS[d.platform.switching_to] }}</template></dd></div>
                    <div><dt>Routage</dt><dd :class="!d.issue && d.deleted_at && 'nil'" :title="issueCase(d.issue, d.provider)?.tip"><span :class="d.issue && 'ui-neg'">{{ d.issue ? `À corriger depuis ${since(d.issue.since, now)} : ${issueText(d.issue, d.provider)}` : d.deleted_at ? '—' : 'Correct' }}</span><span v-if="d.issue?.unknown" class="ui-muted"> · à voir avec le provider, ou supprimer le numéro</span></dd></div>
                    <div><dt>Affiché à</dt><dd :class="!d.source && 'nil'"><template v-if="d.source"><EntityName kind="source" :name="d.source" /> depuis {{ hm(d.assigned_at) }}, jusqu'à {{ hm(d.display_end) }} · appels jusqu'à {{ hm(d.real_end) }}</template><template v-else>—</template></dd></div>
                    <div><dt>Source dédiée</dt><dd :class="!d.dedicated && 'nil'">{{ d.dedicated ?? '—' }}</dd></div>
                    <div><dt>Assignations</dt><dd>{{ nf(d.assign_30) }} ces 30 derniers jours · {{ nf(d.total_assignments) }} depuis la création</dd></div>
                    <div><dt>Appels</dt><dd title="Appels reçus par le numéro et leur durée totale (compteurs du numéro)">{{ plural(d.total_calls ?? 0, 'appel') }} · {{ hdur(d.total_duration) }} · <a class="ui-lnk" :href="`/calls?called=${encodeURIComponent(d.number)}`">voir ses appels</a></dd></div>
                    <div><dt>Ajouté le</dt><dd>{{ dt(d.created_at) }}</dd></div>
                    <div v-if="d.deleted_at || d.will_be_deleted"><dt>Suppression</dt><dd>{{ d.deleted_at ? `Supprimé le ${dt(d.deleted_at)}` : `Sera supprimé à la fin de ses appels, ${hm(d.real_end)}` }}</dd></div>
                    <div v-if="!d.sip_registered"><dt>Voxwide</dt><dd title="Obligatoire pour être attribué ; fait toutes les 5 min pour les numéros neufs">Pas encore déclaré chez Voxwide</dd></div>
                    <div v-if="rsva.data"><dt>Statut officiel</dt><dd :title="rsva.data.detail || (rsva.data.tariff_code ? `Code tarif ${rsva.data.tariff_code}` : null)"><span :class="rsva.data.group !== 'active' && 'ui-neg'">{{ rsvaText }}</span><a v-if="rsva.data.public_url" class="ui-lnk" :href="rsva.data.public_url" target="_blank" rel="noopener"> · Numero08</a></dd></div>
                </dl>

                <div class="two">
                    <div>
                        <h4 class="ui-dlg-h4">Dernières assignations<button type="button" class="ui-more" @click="act.showNumberLog(d.id, 'assignations')">Tout voir<ChevronRight :size="14" :stroke-width="2" /></button></h4>
                        <!-- Le temps de l'assignation d'un bloc (début, fin, durée), puis la source, qui prend le reste -->
                        <div class="ui-tbox"><ScrollBox>
                            <table class="ui-table ta">
                                <colgroup><col class="c1" /><col class="ce" /><col class="cd" /><col /></colgroup>
                                <thead><tr><th class="l">Début</th><th class="l" title="Fin réelle : les appels arrivent jusque-là">Fin des appels</th><th title="De l'attribution à la fin des appels, d'après les heures affichées">Durée</th><th class="l">Affiché à</th></tr></thead>
                                <tbody>
                                    <tr v-if="!d.assignments.length"><td colspan="4" class="l empty">Aucune assignation.</td></tr>
                                    <tr v-for="(a, i) in d.assignments" :key="i" class="r-plain" :title="aTip(a)">
                                        <td class="l"><div class="v">{{ dt(a.start) }}</div></td>
                                        <td class="l"><div class="v"><span v-if="a.ongoing" class="ui-now">en cours</span><span v-else-if="!a.end" class="ui-muted" title="Aucune fin enregistrée, et le numéro n'est plus affiché à cette source">fin inconnue</span><template v-else>{{ endAt(a.start, a.end) }}</template></div></td>
                                        <td :class="nil(a.end && !a.ongoing ? span(minutes(a.start, a.end) * 60) : '—') && 'zero'"><div class="v">{{ a.end && !a.ongoing ? span(minutes(a.start, a.end) * 60) : '—' }}</div></td>
                                        <td class="l" :class="!a.source && 'zero'"><div class="v"><EntityName kind="source" :name="a.source" /></div></td>
                                    </tr>
                                </tbody>
                            </table>
                        </ScrollBox></div>
                    </div>
                    <div>
                        <h4 class="ui-dlg-h4">Derniers routages<button type="button" class="ui-more" @click="act.showNumberLog(d.id, 'routage')">Tout voir<ChevronRight :size="14" :stroke-width="2" /></button></h4>
                        <div class="ui-tbox"><ScrollBox>
                            <table class="ui-table tr">
                                <colgroup><col class="c1" /><col class="c2" /><col class="c3" /><col class="c4" /><col /></colgroup>
                                <thead><tr><th class="l">Heure</th><th class="l" :title="REASON_TIP">Motif</th><th class="l" title="Plateforme demandée par le routage (adresse en infobulle) ; en échec, le numéro n'y est pas arrivé et reste où il était">Plateforme</th><th class="l">Résultat</th><th class="l" title="Cause de l'échec (message du provider en infobulle)">Message</th></tr></thead>
                                <tbody>
                                    <tr v-if="!d.routings.length"><td colspan="5" class="l empty">Aucun routage.</td></tr>
                                    <tr v-for="l in d.routings" :key="l.id" class="r-link" @click="act.openRouting(l.id)">
                                        <td class="l"><div class="v">{{ dt(l.at) }}</div></td>
                                        <td class="l"><div class="v">{{ reason(l.reason) }}<span v-if="l.repeat > 1" class="ui-muted" title="Routages identiques dans la même minute (même motif, résultat et plateforme), regroupés : l'heure exacte de chacun est dans le journal"> ×{{ l.repeat }}</span></div></td>
                                        <td class="l"><div class="v" :title="l.endpoint"><i v-if="PF_CLS[l.platform]" class="ui-pf" :class="PF_CLS[l.platform]" />{{ PLATFORMS[l.platform] }}</div></td>
                                        <td class="l"><div class="v"><span :class="!l.ok && 'ui-neg'">{{ l.ok ? 'Réussi' : 'Échec' }}</span></div></td>
                                        <td class="l" :class="(l.ok || !l.cause) && 'zero'"><div class="v" :title="msgTip(l)">{{ l.ok ? '—' : l.cause ?? '—' }}</div></td>
                                    </tr>
                                </tbody>
                            </table>
                        </ScrollBox></div>
                    </div>
                </div>
            </div>
        </div>
    </DetailDialog>
</template>

<style scoped>
.pad { padding: 20px; }
/* Largeur de la fiche, la même dans tous ses états (chargement, erreur) : la fenêtre ne change pas de taille à l'arrivée des données */
.w { width: 820px; max-width: 100%; }
.sheet { display: flex; flex-direction: column; gap: 22px; padding: 18px 20px 24px; }
.more { position: relative; }
.ui-pop.right { width: 220px; }
.ui-facts { --facts-lw: 150px; }
.two { display: grid; grid-template-columns: minmax(0, 1fr); gap: 22px; }
/* Les deux tableaux empilés, de même largeur, la date au même endroit ; le texte prend le reste (source, message). Assignations :
   début, fin, durée côte à côte (la durée n'est plus séparée de sa ligne par un vide), puis la source. Au téléphone, ils défilent
   dans leur cadre (fondu au bord droit) */
.two .ui-table { table-layout: fixed; }
.two .ui-table.ta { min-width: 560px; }
.two .ui-table.tr { min-width: 660px; }
.two col.c1 { width: 130px; }
.two col.ce { width: 130px; }
.two col.cd { width: 90px; }
.two col.c2 { width: 190px; }
.two col.c3 { width: 130px; }
.two col.c4 { width: 90px; }
.two td .v { overflow: hidden; text-overflow: ellipsis; }
.two .ui-table th { position: static; }
.two .ui-table { --edge-x: 14px; }
.ui-dlg-h4 .ui-more { margin-left: auto; font-size: 12.5px; display: inline-flex; align-items: center; }
.ui-now { margin-left: 0; }
@media (max-width: 900px) {
    .sheet { padding: 14px; }
    .two { grid-template-columns: minmax(0, 1fr); }
}
</style>
