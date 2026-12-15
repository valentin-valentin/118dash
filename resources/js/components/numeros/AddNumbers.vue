<script setup>
/**
 * Ajouter des numéros (fenêtre de la page Numéros) : liste collée à gauche, résumé en direct à droite.
 * Chaque ligne est lue comme la recherche (08…, +33…, espaces et points acceptés) ; le serveur dit lesquels sont déjà
 * dans le parc (avec sa company, son provider et sa fiche) ; le bouton donne le nombre réel de numéros ajoutés. Le routage de
 * chaque numéro ajouté est lancé. Case « Réactiver les numéros supprimés » (décochée) : un numéro dont toutes les lignes sont
 * supprimées est remis dans le parc, puis routé. Même provider et même company que sa dernière ligne : elle est réactivée
 * (historique gardé). Sinon une ligne neuve est créée et l'ancienne reste supprimée chez son ancienne company, avec ses appels
 * (demande du propriétaire, 15/12). Le serveur dit lequel des deux pour chaque numéro : la vérification reçoit la company et le
 * provider choisis, et l'aperçu montre l'ancien Provider · Company en pastilles.
 * Gabarit des fenêtres de saisie du kit (revues D2, N1, finition 3) : DetailDialog avec pied fixe (#foot) : l'erreur d'envoi à
 * gauche, Annuler puis le bouton principal à droite, comme Sources ; le pied reste en vue quelle que soit la longueur de la liste.
 */
import { computed, inject, ref, watch } from 'vue'
import { useDebounceFn } from '@vueuse/core'
import Btn from '@/components/kit/Btn.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FormRow from '@/components/kit/FormRow.vue'
import SelectField from '@/components/kit/SelectField.vue'
import TextArea from '@/components/kit/TextArea.vue'
import PcTags from '@/components/sources/PcTags.vue'
import { ent } from '@/lib/entityColor'
import { fmtNum, nf, postJson } from '@/lib/numeros'

const open = defineModel('open', { type: Boolean, default: false })
const { opt, act } = inject('numeros')
const PH = '08 9x xx xx xx\n+33 8 9x xx xx xx\n…'
const text = ref('')
const company = ref(null)
const provider = ref(null)
const dedicated = ref('')
const reactivate = ref(false)
const REACT_TIP = "Même provider et même company qu'avant : le numéro supprimé est réactivé, avec son historique, puis routé. Sinon, il est recréé pour la company choisie, puis routé ; l'ancienne ligne reste supprimée chez son ancienne company, avec ses appels."
const check = ref(null)
const checking = ref(false)
const busy = ref(false)
const error = ref('')

const lines = computed(() => text.value.split(/[\r\n,;\t]+/).map((l) => l.trim()).filter(Boolean))
// La company et le provider choisis partent avec la vérification : le serveur dit, pour chaque numéro supprimé, s'il serait
// réactivé ou recréé. Seule la dernière réponse compte (une réponse lente ne remplace pas une plus récente).
let seq = 0
const runCheck = useDebounceFn(async () => {
    const me = ++seq
    if (!lines.value.length) return (check.value = null)
    checking.value = true
    try {
        const r = await postJson('/data/phonenumbers/bulk-import', { lines: lines.value, check: true, company_id: company.value ? Number(company.value) : null, provider_id: provider.value ? Number(provider.value) : null })
        if (me !== seq) return
        check.value = r
        error.value = ''
    } catch (e) {
        if (me === seq) error.value = e.message
    } finally {
        if (me === seq) checking.value = false
    }
}, 400)
watch([text, company, provider], runCheck)

// Nouvelle saisie : pas de company désactivée (opt.companies les garde, en fin de liste, pour le filtre)
const companies = computed(() => opt.companies.filter((c) => !c.off))
const providers = computed(() => {
    const ids = opt.pairs.filter((p) => p.company_id === Number(company.value)).map((p) => p.provider_id)
    return opt.providers.filter((p) => ids.includes(p.value))
})
const sources = computed(() => {
    const pair = opt.pairs.find((p) => p.company_id === Number(company.value) && p.provider_id === Number(provider.value))
    const ids = pair ? opt.pairSources.filter((x) => x.providers_companies_id === pair.id).map((x) => x.source_id) : []
    return [{ value: '', label: 'Aucune' }, ...opt.sources.filter((s) => ids.includes(s.value))]
})
watch(company, () => {
    if (!providers.value.some((p) => p.value === provider.value)) provider.value = providers.value.length === 1 ? providers.value[0].value : null
})
watch(provider, () => (dedicated.value = ''))
const n = computed(() => check.value?.new.length ?? 0)
// Réactivés et recréés : comptés seulement case cochée ; sinon ils restent « supprimés du parc » dans « déjà dans le parc ».
// Case cochée sans company ni provider : le serveur ne peut pas encore dire lequel des deux (« pending »).
const pair = computed(() => !!(company.value && provider.value))
const r = computed(() => (reactivate.value ? check.value?.restorable ?? 0 : 0))
const rc = computed(() => (reactivate.value ? check.value?.recreatable ?? 0 : 0))
const pending = computed(() => (reactivate.value && !pair.value ? check.value?.deleted ?? 0 : 0))
const inParc = computed(() => (check.value?.existing.length ?? 0) - r.value - rc.value - pending.value)
const total = computed(() => n.value + r.value + rc.value + pending.value)
const ready = computed(() => n.value + r.value + rc.value > 0 && pair.value && !checking.value)
const nb = (k) => `${nf(k)} numéro${k > 1 ? 's' : ''}`
const pl = (k, one, many) => (k > 1 ? many : one)
// « Ajouter 2 numéros » pour un seul geste ; « Ajouter 2, réactiver 1, recréer 3 » pour plusieurs
const label = computed(() => {
    const acts = [['Ajouter', n.value], ['Réactiver', r.value], ['Recréer', rc.value]].filter(([, k]) => k)
    if (!acts.length) return 'Ajouter'
    if (acts.length === 1) return `${acts[0][0]} ${nb(acts[0][1])}`
    return acts.map(([v, k], i) => `${i ? v.toLowerCase() : v} ${nf(k)}`).join(', ')
})
// Clé d'une ligne déjà en base, selon la case et la réponse du serveur
const kind = (e) => (!e.deleted ? 'déjà dans le parc' : !reactivate.value ? 'supprimé du parc' : e.action === 'restore' ? 'à réactiver' : e.action === 'recreate' ? 'à recréer' : 'supprimé du parc')
// États pour les captures et les contrôles (ui:shots, ui:check), hors production : la page les déclare (rien n'est ajouté)
defineExpose(import.meta.env.DEV ? { text, company, provider, reactivate } : {})
async function submit() {
    busy.value = true
    error.value = ''
    try {
        const r = await postJson('/data/phonenumbers/bulk-import', { lines: lines.value, company_id: Number(company.value), provider_id: Number(provider.value), only_source_id: dedicated.value === '' ? null : Number(dedicated.value), reactivate: reactivate.value })
        act.added(r)
    } catch (e) {
        error.value = e.message
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <DetailDialog v-model:open="open" title="Ajouter des numéros">
        <form id="add-form" class="add" @submit.prevent="ready && submit()">
            <div class="add-l">
                <TextArea v-model="text" :rows="14" :placeholder="PH" label="Numéros, un par ligne" />
            </div>
            <div class="add-r">
                <FormRow label="Company"><SelectField v-model="company" :options="companies" placeholder="Choisir" label="Company" /></FormRow>
                <FormRow label="Provider" :hint="company && !providers.length ? 'Aucun provider pour cette company.' : ''"><SelectField v-model="provider" :options="providers" placeholder="Choisir" label="Provider" :disabled="!company" /></FormRow>
                <FormRow label="Source dédiée"><SelectField v-model="dedicated" :options="sources" label="Source dédiée" :disabled="!provider" /></FormRow>
                <FormRow><label class="re" :title="REACT_TIP"><input v-model="reactivate" type="checkbox" class="ui-check" /><span>Réactiver les numéros supprimés</span></label></FormRow>
                <!-- Le résumé n'apparaît qu'avec la liste : l'exemple de la zone de texte dit déjà quoi y coller -->
                <div v-if="lines.length" class="sum">
                    <template v-if="check">
                        <p><b>{{ nf(n) }} numéro{{ n > 1 ? 's' : '' }} à ajouter</b><template v-if="r"> · <b class="nw">{{ nf(r) }} {{ pl(r, 'serait réactivé', 'seraient réactivés') }}</b> ({{ pl(r, 'supprimé', 'supprimés') }} auparavant, même provider et company)</template><template v-if="rc"> · <b class="nw">{{ nf(rc) }} {{ pl(rc, 'serait recréé', 'seraient recréés') }}</b> pour la company choisie (avant : autre provider ou company)</template><template v-if="pending"> · <span class="nw">{{ nf(pending) }} {{ pl(pending, 'supprimé', 'supprimés') }} auparavant</span> (réactivé{{ pending > 1 ? 's' : '' }} ou recréé{{ pending > 1 ? 's' : '' }} selon la company et le provider)</template><template v-if="inParc"> · <span class="nw">{{ nf(inParc) }} déjà dans le parc</span></template><template v-if="check.duplicates?.length"> · <span class="nw">{{ nf(check.duplicates.length) }} en double dans la liste</span></template><template v-if="check.unreadable.length"> · <span class="ui-neg">{{ nf(check.unreadable.length) }} illisible{{ check.unreadable.length > 1 ? 's' : '' }}</span></template></p>
                        <ul v-if="check.unreadable.length || check.existing.length || check.duplicates?.length" class="rev">
                            <li v-for="(l, i) in check.unreadable.slice(0, 50)" :key="`u${i}`"><span class="k ui-neg">illisible</span><span class="t">{{ l }}</span></li>
                            <li v-for="(n, i) in (check.duplicates ?? []).slice(0, 50)" :key="`d${i}`"><span class="k ui-muted">en double</span><span class="t">{{ fmtNum(n) }}</span></li>
                            <!-- Déjà présent : son Provider · Company en pastilles (une erreur d'import se voit ; « était chez » quand il est recréé
                                 ailleurs), le numéro ouvre sa fiche -->
                            <li v-for="e in check.existing.slice(0, 50)" :key="e.number"><span class="k" :class="!['à réactiver', 'à recréer'].includes(kind(e)) && 'ui-muted'">{{ kind(e) }}</span><span class="t" :title="`${e.provider ?? '—'} · ${e.company ?? '—'}`"><button v-if="e.id" type="button" class="ui-lnk" :title="`Fiche de ${fmtNum(e.number)}`" @click="act.openSheet(e.id)">{{ fmtNum(e.number) }}</button><template v-else>{{ fmtNum(e.number) }}</template><template v-if="e.company || e.provider"><span class="ui-muted"> · {{ kind(e) === 'à recréer' ? 'était chez ' : '' }}</span><PcTags :p="{ provider: ent('provider', e.provider), company: ent('company', e.company) }" /></template></span></li>
                        </ul>
                    </template>
                    <p v-else class="ui-muted">Lecture de la liste…</p>
                </div>
            </div>
        </form>
        <template #foot>
            <span class="ferr" role="alert"><span v-if="error" class="ui-neg" :title="`Réponse du serveur : ${error}`">L'ajout n'a pas abouti.</span><span v-else-if="total && !checking && !(company && provider)" class="ui-muted">{{ !company ? 'Choisir la company et le provider' : 'Choisir le provider' }}</span></span>
            <button type="button" class="ui-btn" @click="open = false">Annuler</button>
            <Btn primary type="submit" form="add-form" :busy="busy" busy-label="Ajout…" :disabled="!ready">{{ label }}</Btn>
        </template>
    </DetailDialog>
</template>

<style scoped>
.add { display: grid; grid-template-columns: minmax(0, 0.8fr) minmax(0, 1.2fr); gap: 24px; padding: 18px 20px 22px; }
.add-l :deep(textarea) { width: 100%; box-sizing: border-box; font-variant-numeric: tabular-nums; }
.add-r { display: flex; flex-direction: column; gap: 12px; min-width: 0; }
.sum { padding: 12px 14px; border: 1px solid var(--line); border-radius: 8px; font-size: 13px; }
.sum p { margin: 0; }
/* Un compte du résumé ne se coupe pas entre son nombre et son libellé */
.nw { white-space: nowrap; }
.rev { margin: 8px 0 0; padding: 0; list-style: none; max-height: 160px; overflow: auto; font-variant-numeric: tabular-nums; }
.rev li { display: flex; gap: 10px; line-height: 22px; }
.rev li .k { width: 120px; flex: none; }
/* Case du formulaire : alignée sur le bord des champs, à la hauteur d'un champ (30 px) */
.re { display: inline-flex; align-items: center; gap: 8px; min-height: 30px; font-size: 13px; color: var(--tx); cursor: pointer; }
.rev li .t { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
/* Pied fixe : le message (erreur, champ manquant) à gauche pousse Annuler et le bouton principal à droite */
.ferr { flex: 1 1 0; min-width: 0; font-size: 13px; }
@media (max-width: 900px) {
    .add { grid-template-columns: minmax(0, 1fr); padding: 14px; }
}
</style>
