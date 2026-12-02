<script setup>
/**
 * Modifier company, provider et source dédiée d'un numéro ou d'un lot (fenêtre de la page Numéros).
 * Un seul numéro : ses valeurs. Un lot : « inchangé » par défaut, seuls les champs choisis changent.
 * Provider : ceux de la company (providers_companies) ; source dédiée : celles du couple (sources_providers_companies).
 * Un lot : « Inchangé » est le texte d'attente du champ (gris, comme « Choisir » d'Ajouter) tant que rien n'est choisi (revue N5).
 * Gabarit des fenêtres de saisie (revues D2, N1, finition 3) : pied fixe (#foot), erreur à gauche, Annuler puis Enregistrer.
 * Sans sous-titre : le titre dit déjà quels numéros, les champs disent quoi (revue D6).
 */
import { computed, inject, ref, watch } from 'vue'
import Btn from '@/components/kit/Btn.vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FormRow from '@/components/kit/FormRow.vue'
import SelectField from '@/components/kit/SelectField.vue'

const open = defineModel('open', { type: Boolean, default: false })
const props = defineProps({ title: { type: String, required: true }, rows: { type: Array, default: () => [] }, save: { type: Function, required: true } })
const { opt } = inject('numeros')
const one = props.rows.length === 1 ? props.rows[0] : null
// Un lot : null = inchangé (texte d'attente du champ, SelectField `placeholder`), le champ ne part pas
const KEEP = null
const company = ref(one ? one.company_id : KEEP)
const provider = ref(one ? one.provider_id : KEEP)
const dedicated = ref(one ? one.dedicated_id ?? '' : KEEP)
const busy = ref(false)
const error = ref('')

const ph = one ? '' : 'Inchangé'
// « Inchangé » reste choisissable dans la liste (revenir sur un choix) ; le choisir remet le champ à vide (texte d'attente gris)
const BACK = '__keep'
const keep = one ? [] : [{ value: BACK, label: 'Inchangé' }]
for (const r of [company, provider, dedicated]) watch(r, (v) => v === BACK && (r.value = KEEP))
// Company ou provider changé : la source dédiée revient à « Aucune » (elle dépend du couple, comme l'ancienne fiche)
for (const r of [company, provider]) watch(r, (v, old) => v !== old && v !== KEEP && v !== BACK && (dedicated.value = ''))
// Pas de company désactivée à choisir, sauf celle(s) déjà sur les numéros modifiés : elle reste visible et choisie
const onRows = new Set(props.rows.map((r) => r.company_id))
const companies = computed(() => [...keep, ...opt.companies.filter((c) => !c.off || onRows.has(c.value)).map((c) => (c.off ? { ...c, label: `${c.label} (désactivée)` } : c))])
const providers = computed(() => {
    const ids = company.value === KEEP ? null : opt.pairs.filter((p) => p.company_id === Number(company.value)).map((p) => p.provider_id)
    return [...keep, ...opt.providers.filter((p) => !ids || ids.includes(p.value))]
})
const sources = computed(() => {
    const pair = opt.pairs.find((p) => p.company_id === Number(company.value) && p.provider_id === Number(provider.value))
    const ids = pair ? opt.pairSources.filter((x) => x.providers_companies_id === pair.id).map((x) => x.source_id) : null
    return [...keep, { value: '', label: 'Aucune' }, ...opt.sources.filter((s) => !ids || ids.includes(s.value))]
})
const updates = computed(() => {
    const u = {}
    if (company.value !== KEEP) u.company_id = Number(company.value)
    if (provider.value !== KEEP) u.provider_id = Number(provider.value)
    if (dedicated.value !== KEEP) u.only_source_id = dedicated.value === '' ? null : Number(dedicated.value)
    return u
})
const pairOk = computed(() => company.value === KEEP || provider.value === KEEP || opt.pairs.some((p) => p.company_id === Number(company.value) && p.provider_id === Number(provider.value)))
async function submit() {
    busy.value = true
    error.value = ''
    try {
        await props.save(updates.value)
    } catch (e) {
        error.value = e.message
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <DetailDialog v-model:open="open" :title="title" fit>
        <form id="edit-form" class="ed" @submit.prevent="Object.keys(updates).length && pairOk && submit()">
            <FormRow label="Company"><SelectField v-model="company" :options="companies" :placeholder="ph" label="Company" /></FormRow>
            <FormRow label="Provider" :error="pairOk ? '' : 'Ce provider ne travaille pas avec cette company.'"><SelectField v-model="provider" :options="providers" :placeholder="ph" label="Provider" :invalid="!pairOk" /></FormRow>
            <FormRow label="Source dédiée" hint="Le numéro n'est alors affiché qu'à cette source."><SelectField v-model="dedicated" :options="sources" :placeholder="ph" label="Source dédiée" /></FormRow>
        </form>
        <template #foot>
            <span class="ferr" role="alert"><span v-if="error" class="ui-neg" :title="`Réponse du serveur : ${error}`">L'enregistrement n'a pas abouti.</span></span>
            <button type="button" class="ui-btn" @click="open = false">Annuler</button>
            <Btn primary type="submit" form="edit-form" :busy="busy" :disabled="!Object.keys(updates).length || !pairOk">Enregistrer</Btn>
        </template>
    </DetailDialog>
</template>

<style scoped>
.ed { display: flex; flex-direction: column; gap: 14px; padding: 18px 20px 20px; width: 560px; max-width: 100%; box-sizing: border-box; }
/* Pied fixe : l'erreur d'envoi à gauche pousse Annuler et Enregistrer à droite */
.ferr { flex: 1 1 0; min-width: 0; font-size: 13px; }
@media (max-width: 900px) {
    .ed { width: 100%; padding: 14px; }
}
</style>
