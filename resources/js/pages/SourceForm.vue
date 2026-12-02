<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { ChevronLeft } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import ColorSwatches from '@/components/kit/ColorSwatches.vue'
import FormRow from '@/components/kit/FormRow.vue'
import TextField from '@/components/kit/TextField.vue'
import Toggle from '@/components/kit/Toggle.vue'
import { minutes, partnerBase } from '@/lib/sources'
import { declareStates, until } from '@/lib/sourcesStates'

/**
 * Création et modification d'une source : identité, reverse, durées et options de l'API d'attribution. Tous les champs de
 * l'ancien formulaire, avec les mots du métier (plan Sources §6). La répartition n'est pas ici : elle ne se modifie que dans la
 * fenêtre de répartition, depuis la liste ou la fiche ; après la création, la fiche s'ouvre avec cette fenêtre (décision du
 * propriétaire, 02/12). La limite de numéros simultanés reste visible même si l'identifiant du visiteur n'est pas exigé (la
 * valeur existe en base), grisée et dite sans effet (réponse S8).
 */
const props = defineProps({
    source: { type: Object, default: null },
    defaults: { type: Object, required: true },
    names: { type: Array, default: () => [] },
})
const editing = computed(() => !!props.source)
const s = props.source ?? {}
const dec = (v) => (v == null || v === '' ? '' : String(v).replace('.', ','))
const form = useForm({
    name: s.name ?? '',
    api_key: s.api_key ?? '',
    color: s.color ?? 'cyan',
    payout_call: dec(s.payout_call),
    payout_minute: dec(s.payout_minute),
    display_duration_minutes: s.display_duration_minutes ?? '',
    real_duration_minutes: s.real_duration_minutes ?? '',
    fingerprint: !!s.fingerprint,
    max_concurrent_numbers: s.max_concurrent_numbers ?? '',
    only_dedicated_phonenumber: !!s.only_dedicated_phonenumber,
})

const SHORTCUTS = [120, 240, 480, 720, 1440, 8640]
// Valeur illisible (« 3,5x ») : envoyée telle quelle, le serveur la refuse avec son message (sinon NaN partait en null et
// effaçait le réglage sans rien dire)
const num = (v) => {
    if (v === '' || v == null) return null
    const n = Number(String(v).trim().replace(',', '.'))
    return Number.isNaN(n) ? String(v) : n
}
const err = (k) => form.errors[k] ?? ''
const partnerOf = computed(() => {
    const b = partnerBase(form.name)
    if (!b) return ''
    const mates = props.names.filter((n) => n !== s.name && n !== form.name.trim() && partnerBase(n) === b)
    return mates.length ? `Regroupée avec ${mates.join(', ')} (même nom sans chiffre final).` : ''
})

function submit() {
    form.transform((d) => ({
        ...d,
        payout_call: num(d.payout_call),
        payout_minute: num(d.payout_minute),
        display_duration_minutes: num(d.display_duration_minutes),
        real_duration_minutes: num(d.real_duration_minutes),
        max_concurrent_numbers: num(d.max_concurrent_numbers),
    }))
    if (editing.value) form.put(`/sources/${s.id}`, { preserveScroll: true })
    else form.post('/sources', { preserveScroll: true })
}
const firstError = computed(() => Object.values(form.errors)[0] ?? '')
// Le pied collant ne cache pas le champ qui prend le focus (Tab) ni un bloc amené à l'écran : marge de défilement en bas de la
// hauteur du pied (revue N11, finition 2)
onMounted(() => (document.documentElement.style.scrollPaddingBottom = '72px'))
onBeforeUnmount(() => (document.documentElement.style.scrollPaddingBottom = ''))

// ─── États déclarés (captures et contrôles, développement seulement : lib/sourcesStates.js) ──────────────────
// « erreurs » : envoi réel d'un formulaire sans nom ; la validation du serveur le refuse avant tout enregistrement, ses messages
// s'affichent sous les champs et dans le pied.
declareStates({
    erreurs: async () => {
        form.name = ''
        // Les erreurs passent par la session : des captures parallèles du même utilisateur peuvent les prendre ; on renvoie
        for (let i = 0; i < 4 && !Object.keys(form.errors).length; i++) {
            submit()
            await until(() => !form.processing)
            await new Promise((r) => setTimeout(r, 200))
        }
        await until(() => Object.keys(form.errors).length, 2000)
    },
    enregistrement: () => { form.processing = true },
    visiteur: () => { form.fingerprint = !form.fingerprint },
    'dedies-seuls': () => { form.only_dedicated_phonenumber = !form.only_dedicated_phonenumber },
    raccourci: () => { form.display_duration_minutes = '240' },
})
</script>

<template>
    <Head :title="editing ? `Modifier ${s.name}` : 'Nouvelle source'" />
    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <div class="ttl">
                    <Link :href="editing ? `/sources/${s.id}` : '/sources'" class="ui-more"><ChevronLeft :size="14" :stroke-width="2" /><span v-if="editing" data-entity="source"><i class="ui-sw" :class="`c-${s.color}`" />{{ s.name }}</span><template v-else>Sources</template></Link>
                    <h1 class="ui-h1">{{ editing ? `Modifier ${s.name}` : 'Nouvelle source' }}</h1>
                </div>
            </div>

            <form class="frm" novalidate @submit.prevent="submit">
                <section class="ui-block">
                    <div class="ui-sec"><h2 class="ui-h2">Source</h2></div>
                    <div class="ui-card pad rows">
                        <FormRow label="Nom" :error="err('name')" :hint="partnerOf">
                            <TextField v-model="form.name" label="Nom" width="320px" :invalid="!!err('name')" />
                        </FormRow>
                        <FormRow label="Clé API" :error="err('api_key')" hint="Donnée au partenaire avec la documentation ; unique.">
                            <TextField v-model="form.api_key" label="Clé API" mono width="320px" :invalid="!!err('api_key')" />
                        </FormRow>
                        <FormRow label="Couleur" :error="err('color')">
                            <ColorSwatches v-model="form.color" />
                        </FormRow>
                    </div>
                </section>

                <section class="ui-block">
                    <div class="ui-sec"><h2 class="ui-h2">Réglages</h2></div>
                    <div class="ui-card pad rows">
                        <FormRow label="Reverse par appel" :error="err('payout_call')" hint="Reverse d'un appel : par appel, plus durée en minutes × par minute.">
                            <TextField v-model="form.payout_call" label="Reverse par appel" inputmode="decimal" suffix="€/appel" width="140px" :invalid="!!err('payout_call')" />
                        </FormRow>
                        <FormRow label="Reverse par minute" :error="err('payout_minute')">
                            <TextField v-model="form.payout_minute" label="Reverse par minute" inputmode="decimal" suffix="€/min" width="140px" :invalid="!!err('payout_minute')" />
                        </FormRow>
                        <FormRow v-for="d in [{ k: 'display_duration_minutes', label: 'Durée d\'affichage', def: defaults.display }, { k: 'real_duration_minutes', label: 'Durée réelle', def: defaults.real }]" :key="d.k" :label="d.label" :error="err(d.k)" :hint="d.def != null ? `Vide : ${minutes(d.def)}, le défaut de l'API d'attribution.` : 'Vide : le défaut de l\'API d\'attribution (indisponible en ce moment).'">
                            <div class="dur">
                                <div class="dur-f"><TextField v-model="form[d.k]" :label="d.label" inputmode="numeric" suffix="min" width="120px" :placeholder="d.def != null ? String(d.def) : ''" :invalid="!!err(d.k)" /></div>
                                <div class="dur-s"><button v-for="m in SHORTCUTS" :key="m" type="button" class="ui-btn chip" :class="Number(form[d.k]) === m && 'on'" @click="form[d.k] = String(m)">{{ minutes(m) }}</button></div>
                            </div>
                        </FormRow>
                        <FormRow label="Visiteur" hint="Empreinte du navigateur ou adresse IP : un numéro par visiteur ; sinon le même numéro pour tous.">
                            <Toggle v-model="form.fingerprint">Identifiant du visiteur exigé</Toggle>
                        </FormRow>
                        <FormRow label="Limite de numéros" :error="err('max_concurrent_numbers')" :hint="form.fingerprint ? 'Numéros affichés en même temps pour la source, au plus ; vide : sans limite.' : 'Sans effet tant que l\'identifiant du visiteur n\'est pas exigé ; vide : sans limite.'">
                            <TextField v-model="form.max_concurrent_numbers" label="Limite de numéros" inputmode="numeric" width="120px" :invalid="!!err('max_concurrent_numbers')" :class="!form.fingerprint && 'off-lim'" />
                        </FormRow>
                        <FormRow label="Numéros dédiés">
                            <Toggle v-model="form.only_dedicated_phonenumber">Seulement ses numéros dédiés</Toggle>
                        </FormRow>
                    </div>
                </section>

                <div class="foot">
                    <p v-if="firstError" class="ferr" role="alert">{{ firstError }}</p>
                    <Link :href="editing ? `/sources/${s.id}` : '/sources'" class="ui-btn">Annuler</Link>
                    <button type="submit" class="ui-btn primary" :disabled="form.processing">{{ form.processing ? 'Enregistrement…' : editing ? 'Enregistrer' : 'Créer la source' }}</button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>

<style scoped>
.ttl { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
/* Lien de retour : celui de la fiche d'appel et de la fiche de source (.ui-more ; revue D4, finition 1) */
.ttl > .ui-more { align-self: flex-start; }
.frm { display: flex; flex-direction: column; gap: 44px; max-width: 820px; }
.rows { gap: 16px; }
.dur { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.dur { gap: 6px 12px; }
.dur-s { display: flex; flex-wrap: wrap; gap: 6px; }
/* Raccourcis : .ui-btn et son état .on du thème, seulement plus étroits (revue D5, finition 3) */
.chip { padding: 0 9px; }
/* Pied d'actions collant : Annuler / Enregistrer visibles sans descendre au bas d'un formulaire de ~1 300 px (revue D11) */
.foot { position: sticky; bottom: 0; z-index: 3; display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 8px; margin-top: -32px; padding: 12px 0; border-top: 1px solid var(--line); background: var(--bg); }
.frm .off-lim :deep(input) { color: var(--tx-4); }
.ferr { flex: 1 1 300px; margin: 0; font-size: 12.5px; color: var(--neg); }
</style>
