<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { ChevronLeft, Phone } from 'lucide-vue-next'
import AppLayout from '@/layouts/AppLayout.vue'
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue'
import FormRow from '@/components/kit/FormRow.vue'
import SelectField from '@/components/kit/SelectField.vue'
import TextArea from '@/components/kit/TextArea.vue'
import TextField from '@/components/kit/TextField.vue'
import Toggle from '@/components/kit/Toggle.vue'
import UndoBar from '@/components/kit/UndoBar.vue'
import { call as callNumber, normalizeNumber } from '@/composables/useSoftphone'
import { brandKey } from '@/lib/brandName'
import { formatPhone, toInternational } from '@/lib/calls'
import { dayTime, nf, plural, typeLabel, until, when } from '@/lib/marques'
import { normalizeFr } from '@/lib/phone'

/**
 * Fiche d'une marque (/brands/create, /brands/{id}/edit) : ce que le poste des agents lit tout de suite dans brands.
 * Plan : docs/refonte/fiche-marque/plan.md. Mêmes règles que le tableau Marques et la création des Marques demandées :
 * numéro normalisé (BrandPhone), Transfert à oui seulement avec un numéro valide (A3), types écrits en français,
 * « déjà le nom de X » / « déjà le numéro de X ». Changement de numéro ou de nom confirmé avant l'envoi.
 */
const props = defineProps({
    brand: { type: Object, default: null },
    types: { type: Array, default: () => [] },
    // brands.never_backup existe (migration voxnode118) : interrupteur affiché et enregistré
    neverBackupAvailable: { type: Boolean, default: false },
    // Autres fiches : [id, nom, activée, numéro comparable, clés du nom et des autres noms]
    others: { type: Array, default: () => [] },
    saved: { type: String, default: null },
    // Ligne de faits (décision 7) : transferts 30 j et 30 j d'avant, dernier, noms ajoutés depuis les demandes, filtres Appels
    facts: { type: Object, default: null },
})
const editing = computed(() => !!props.brand)
const b = props.brand ?? {}

// Numéro comparable : français normalisé (+33 9 chiffres), sinon au format international sans séparateurs (même règle que
// BrandController::comparable) ; valide = BrandPhone::transferable. Numéro court : formatPhone l'affiche sans « +33 »
// (+333646 → « 3646 », +33901 → « 901 ») ; ces chiffres seuls (3 à 8, sans 0 devant) redeviennent exactement la valeur
// stockée, sinon la fiche s'ouvrirait avec un numéro « non reconnu » et un faux changement de numéro
const norm = (v) => {
    const t = String(v ?? '').trim()
    if (!t) return null
    const raw = normalizeFr(t) ?? toInternational(t).replace(/[\s.\-()]/g, '')
    return /^[1-9]\d{2,7}$/.test(raw) ? `+33${raw}` : raw
}
const valid = (n) => /^\+[1-9]\d{3,14}$/.test(n ?? '')
const shown = (n) => (n ? formatPhone(norm(n)) : '')

const form = useForm({
    name: b.name ?? '',
    aliases: b.aliases ?? '',
    type: b.type || null,
    country: b.country || (editing.value ? null : 'FR'),
    phonenumber: shown(b.phonenumber),
    enabled: b.enabled ?? true,
    can_transfer: b.can_transfer ?? false,
    transfer_announcement: b.transfer_announcement ?? true,
    never_backup: !!b.never_backup,
    can_offer_callback: b.can_offer_callback ?? false,
    note: b.note ?? '',
    scenario: b.scenario ?? '',
    image: b.image ?? '',
    icon: b.icon ?? '',
})
const err = (k) => form.errors[k] ?? ''
const nbShown = ref(props.neverBackupAvailable)
// Ligne de faits ; remplacée seulement par l'état de capture « faits » (la base de dev s'arrête avant les 30 derniers jours)
const fx = ref(props.facts)

// Type : texte libre (valeur lue par le poste des agents), avec les types existants en suggestions (libellé français à côté)
const TYPES = computed(() => props.types.map((t) => ({ value: t, label: typeLabel(t) })).sort((x, y) => x.label.localeCompare(y.label, 'fr')))
// « Aucun » : le pays peut être retiré (enregistré vide)
const COUNTRIES = [{ value: '', label: 'Aucun' }, { value: 'FR', label: 'France' }, { value: 'BE', label: 'Belgique' }, { value: 'DE', label: 'Allemagne' }]

// ─── Numéro et Transfert ─────────────────────────────────────────────────────
const num = computed(() => norm(form.phonenumber))
const numOk = computed(() => valid(num.value))
// Numéro surtaxé (081, 082, 089), règle des anciennes Marques demandées
const premium = computed(() => /^\+338[129]/.test(num.value ?? ''))
// Fiche déjà « Transfert oui » sans numéro valide (filtre « Transfert sans numéro » du tableau) : l'interrupteur reste
// utilisable pour le couper ; il ne repasse jamais à oui sans numéro valide
const deadTransfer = computed(() => form.can_transfer && !numOk.value)
watch(() => form.phonenumber.trim(), (v, old) => {
    if (!v && old) form.can_transfer = false
})
// Pays déduit du numéro à la création, tant qu'il n'a pas été choisi (comme les Marques demandées)
const countryTouched = ref(editing.value)
watch(num, (n) => {
    if (!countryTouched.value && valid(n)) form.country = n.startsWith('+32') ? 'BE' : n.startsWith('+49') ? 'DE' : 'FR'
})
// Numéro collé ou laissé : réécrit groupé (« 01 23 45 67 89 ») s'il est reconnu
const tidyNumber = () => setTimeout(() => {
    if (numOk.value) form.phonenumber = formatPhone(num.value)
})
const softphone = computed(() => !!usePage().props.softphone?.enabled)
const callable = computed(() => softphone.value && numOk.value && !!normalizeNumber(num.value))

// ─── Doublons (prévenir, pas bloquer : le tableau a ses filtres « Même nom » et « Même numéro ») ────────────────
const byKey = computed(() => {
    const m = new Map()
    for (const o of props.others) for (const k of o[4]) m.set(k, [...(m.get(k) ?? []), o])
    return m
})
const nameTwins = computed(() => {
    const k = brandKey(form.name)
    return k ? (byKey.value.get(k) ?? []).map((o) => ({ id: o[0], name: o[1], alias: brandKey(o[1]) !== k })) : []
})
const aliasTwins = computed(() => {
    const out = []
    for (const a of form.aliases.split(/\r?\n/).map((x) => x.trim()).filter(Boolean)) {
        for (const o of byKey.value.get(brandKey(a)) ?? []) out.push({ a, id: o[0], name: o[1] })
    }
    return out.slice(0, 4)
})
const numberTwins = computed(() => (num.value ? props.others.filter((o) => o[3] === num.value).map((o) => ({ id: o[0], name: o[1], enabled: o[2] })) : []))

// ─── Envoi ───────────────────────────────────────────────────────────────────
const confirming = ref(false)
// Nouveau numéro déjà porté par une autre fiche : redit dans la fenêtre, que le voile cache sous le champ (D6, O1)
const twinsText = computed(() => {
    const t = numberTwins.value
    if (!t.length) return ''
    const names = t.slice(0, 3).map((o) => `${o.name}${o.enabled ? '' : ' (désactivée)'}`).join(', ') + (t.length > 3 ? ` et ${t.length - 3} autres` : '')
    return `, déjà le numéro de ${names}`
})
const changes = computed(() => {
    if (!editing.value) return []
    const list = []
    const before = norm(b.phonenumber)
    if (num.value !== before) {
        list.push(num.value
            ? `Numéro de transfert : ${before ? formatPhone(before) : 'aucun'} devient ${formatPhone(num.value)}${twinsText.value}. Les transferts partent vers le nouveau numéro dès l'enregistrement.`
            : `Numéro de transfert : ${formatPhone(before)} est retiré. Les agents ne peuvent plus transférer vers cette marque.`)
    }
    if (form.name.trim() !== b.name) list.push(`Nom : « ${b.name} » devient « ${form.name.trim()} ». Les appels passés gardent l'ancien nom.`)
    return list
})
function send() {
    confirming.value = false
    form.transform((d) => {
        const { never_backup, ...rest } = d
        return {
            ...rest,
            ...(props.neverBackupAvailable ? { never_backup } : {}),
            name: d.name.trim(),
            phonenumber: num.value ?? null,
            can_transfer: d.can_transfer,
            type: d.type || null,
            country: d.country || null,
            aliases: d.aliases.trim() || null,
            note: d.note.trim() ? d.note : null,
            scenario: d.scenario.trim() ? d.scenario : null,
            image: d.image.replace(/\s+/g, '') || null,
            icon: d.icon.replace(/\s+/g, '') || null,
        }
    })
    const opts = { preserveScroll: true, preserveState: 'errors' }
    if (editing.value) form.put(`/brands/${b.id}`, opts)
    else form.post('/brands', opts)
}
function submit() {
    if (form.processing) return
    if (changes.value.length) confirming.value = true
    else send()
}
// Première erreur, et le nombre s'il y en a d'autres plus bas (O7)
const firstError = computed(() => {
    const e = Object.values(form.errors)
    return e.length ? e[0] + (e.length > 1 ? ` (${e.length} erreurs)` : '') : ''
})

// ─── Sortie avec une saisie non enregistrée (« Annuler », « ‹ Marques », menu, onglet fermé) ─────────────────
// Même garde que le Serveur SIP : une navigation de l'application demande « Abandonner les modifications ? » (ConfirmDialog du
// kit) ; fermer ou recharger l'onglet, la confirmation du navigateur
const dirty = computed(() => form.isDirty && !form.processing)
const leaveTo = ref(null)
const leaveAsk = computed({ get: () => !!leaveTo.value, set: (v) => !v && (leaveTo.value = null) })
let leaveOk = false
function leave() {
    const url = leaveTo.value
    leaveTo.value = null
    leaveOk = true
    router.visit(url)
}
const onUnload = (e) => {
    if (!dirty.value) return
    e.preventDefault()
    e.returnValue = ''
}
let offRouter = null
onMounted(() => {
    window.addEventListener('beforeunload', onUnload)
    offRouter = router.on('before', (e) => {
        if (leaveOk || !dirty.value || e.detail.visit.method !== 'get') return
        leaveTo.value = e.detail.visit.url.href
        return false
    })
})
onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', onUnload)
    offRouter?.()
})

// Retour de l'envoi (session, une fois) : bandeau du kit en bas
const done = ref(props.saved === 'created' ? 'Marque créée' : props.saved === 'updated' ? 'Marque enregistrée' : '')
let doneTimer = null
watch(done, (t) => {
    clearTimeout(doneTimer)
    if (t) doneTimer = setTimeout(() => (done.value = ''), 6000)
}, { immediate: true })

// Images : aperçu, cadre vide si l'adresse ne charge pas
const broken = ref({})
watch(() => [form.image, form.icon], () => (broken.value = {}))

// Le pied collant ne cache pas le champ qui prend le focus (comme SourceForm)
onMounted(() => (document.documentElement.style.scrollPaddingBottom = '72px'))
onBeforeUnmount(() => {
    document.documentElement.style.scrollPaddingBottom = ''
    clearTimeout(doneTimer)
})

// ─── États déclarés (ui:check, ui:shots ; développement seulement, rien n'est écrit en base) ────────────────
if (import.meta.env.DEV) {
    const twin = () => props.others.find((o) => o[2] && o[3] && o[3].startsWith('+33') && o[3].length === 12) ?? props.others[0]
    const STATES = {
        // Envoi réel refusé par la validation du serveur (nom vide, numéro mal formé) : aucune écriture
        erreurs: async () => {
            form.name = ''
            form.phonenumber = '+12'
            form.image = 'pas une adresse'
            for (let i = 0; i < 4 && !Object.keys(form.errors).length; i++) {
                send()
                await until(() => !form.processing)
                await new Promise((r) => setTimeout(r, 200))
            }
            await until(() => Object.keys(form.errors).length, 3000)
        },
        enregistrement: () => { form.processing = true },
        'numero-non-reconnu': () => { form.phonenumber = '01 23 45' },
        doublons: () => {
            const o = twin()
            form.name = o[1]
            form.phonenumber = formatPhone(o[3])
            form.aliases = [form.aliases, props.others[1]?.[1]].filter(Boolean).join('\n')
        },
        'transfert-sans-numero': () => {
            form.phonenumber = ''
            setTimeout(() => (form.can_transfer = true))
        },
        'jamais-backup': () => { nbShown.value = true },
        // Ligne de faits complète (pire cas) : milliers, transferts communs, dernier transfert, noms ajoutés (valeurs de capture)
        ...(editing.value ? { faits: () => { fx.value = { n: 1456, prev: 948, last: '2026-10-19T16:17:42+00:00', shared: 2, added: ['Ameli', 'CPAM', 'Assurance maladie'], calls: 'outcome=to_brand' } } } : {}),
        enregistree: () => { done.value = editing.value ? 'Marque enregistrée' : 'Marque créée' },
        // Note modifiée puis « Annuler » : la garde de sortie s'ouvre (rien n'est envoyé, on reste sur la fiche)
        'garde-sortie': async () => {
            form.note = `${form.note}${form.note ? '\n' : ''}Note modifiée`
            // isDirty est recalculé par un watch de useForm : attendre qu'il ait vu la modification
            await until(() => form.isDirty)
            router.visit('/brands')
            await until(() => leaveTo.value)
        },
        ...(editing.value ? {
            // Fenêtre de confirmation : nouveau numéro et nouveau nom (rien n'est envoyé tant qu'on ne confirme pas)
            'numero-change': () => {
                form.phonenumber = '01 84 13 15 72'
                form.name = `${b.name} France`
                submit()
            },
        } : {}),
    }
    onMounted(() => {
        window.__uiStates = Object.keys(STATES)
        window.__uiSetState = async (n) => {
            await STATES[n]()
            await new Promise((r) => setTimeout(r, 120))
        }
    })
    onBeforeUnmount(() => {
        delete window.__uiStates
        delete window.__uiSetState
    })
}
</script>

<template>
    <Head :title="editing ? b.name : 'Nouvelle marque'" />
    <AppLayout>
        <div class="ui-page">
            <div class="ui-head">
                <div class="ttl">
                    <Link href="/brands" class="ui-more"><ChevronLeft :size="14" :stroke-width="2" />Marques</Link>
                    <h1 class="ui-h1">{{ editing ? b.name : 'Nouvelle marque' }}<span v-if="editing && !b.enabled" class="ui-tag" title="Invisible des agents">désactivée</span></h1>
                </div>
                <div v-if="editing" class="ui-head-aside">
                    <span class="ui-muted meta">ID {{ b.id }}<template v-if="b.updated_at"> · modifiée {{ when(b.updated_at) }}</template></span>
                </div>
                <!-- Faits (décision 7) : transferts comme la colonne « Transferts 30 j » des Marques, le lien ouvre les mêmes appels -->
                <p v-if="fx" class="ui-sec-sub facts">
                    <template v-if="fx.n"><a :href="`/calls?${fx.calls}`" class="ui-lnk">{{ plural(fx.n, 'transfert', 'transferts') }}</a> sur 30 j<span v-if="fx.shared > 1" :title="`Transferts communs à ${fx.shared} fiches (même nom, même numéro)`"> ({{ fx.shared }} fiches)</span></template>
                    <template v-else>Aucun transfert sur 30 j</template>
                    <template v-if="fx.n || fx.prev">, vs {{ nf(fx.prev) }} les 30 j d'avant</template>
                    <template v-if="fx.last"> · dernier transfert {{ dayTime(fx.last) }}</template>
                    <template v-if="fx.added.length"> · <span :title="fx.added.join(', ')">{{ plural(fx.added.length, 'nom ajouté', 'noms ajoutés') }} depuis les demandes</span></template>
                </p>
            </div>

            <form class="frm" novalidate @submit.prevent="submit">
                <section class="ui-block">
                    <div class="ui-sec"><h2 class="ui-h2">Marque</h2></div>
                    <div class="ui-card pad rows">
                        <FormRow label="Nom" for="b-name" :error="err('name')">
                            <TextField id="b-name" v-model="form.name" label="Nom" width="100%" :invalid="!!err('name')" />
                            <p v-if="nameTwins.length" class="fh twin">
                                <template v-for="(t, i) in nameTwins.slice(0, 3)" :key="t.id">{{ i ? ' · ' : '' }}{{ t.alias ? 'déjà un autre nom de ' : 'déjà le nom de ' }}<a :href="`/brands/${t.id}/edit`" target="_blank" class="ui-lnk">{{ t.name }}</a></template>
                                <template v-if="nameTwins.length > 3"> · +{{ nameTwins.length - 3 }}</template>
                            </p>
                        </FormRow>
                        <FormRow label="Autres noms" for="b-aliases" :error="err('aliases')">
                            <TextArea id="b-aliases" v-model="form.aliases" :rows="3" placeholder="Un nom par ligne" label="Autres noms" class="w-full" />
                            <p class="fh">Le softphone trouve aussi la marque sous ces noms.</p>
                            <p v-if="aliasTwins.length" class="fh twin">
                                <template v-for="(t, i) in aliasTwins" :key="`${t.a}-${t.id}`">{{ i ? ' · ' : '' }}« {{ t.a }} » : déjà sur <a :href="`/brands/${t.id}/edit`" target="_blank" class="ui-lnk">{{ t.name }}</a></template>
                            </p>
                        </FormRow>
                        <FormRow label="Type" for="b-type" :error="err('type')">
                            <input id="b-type" v-model="form.type" class="ui-input type-in" :class="err('type') && 'bad'" list="b-types" maxlength="255" autocomplete="off" spellcheck="false" placeholder="Choisir ou saisir" aria-label="Type" />
                            <datalist id="b-types"><option v-for="t in TYPES" :key="t.value" :value="t.value">{{ t.label }}</option></datalist>
                        </FormRow>
                        <FormRow label="Pays" for="b-country" :error="err('country')">
                            <SelectField id="b-country" :model-value="form.country ?? ''" :options="COUNTRIES" label="Pays" width="240px" :invalid="!!err('country')" @update:model-value="(v) => ((form.country = v || null), (countryTouched = true))" />
                        </FormRow>
                        <FormRow label="Statut">
                            <Toggle v-model="form.enabled">{{ form.enabled ? 'Active : visible des agents' : 'Désactivée : invisible des agents' }}</Toggle>
                        </FormRow>
                    </div>
                </section>

                <section class="ui-block">
                    <div class="ui-sec"><h2 class="ui-h2">Transfert</h2></div>
                    <div class="ui-card pad rows">
                        <FormRow label="Numéro de transfert" for="b-num" :error="err('phonenumber')">
                            <span class="numrow">
                                <input id="b-num" v-model="form.phonenumber" class="ui-input num-in" :class="(err('phonenumber') || (form.phonenumber.trim() && !numOk)) && 'bad'" inputmode="tel" autocomplete="off" spellcheck="false" aria-label="Numéro de transfert" @paste="tidyNumber" @blur="tidyNumber" />
                                <button type="button" class="ui-btn" :disabled="!callable" :title="numOk && softphone && !callable ? 'Numéro étranger : pas d\'appel depuis le softphone' : ''" @click="callNumber(num)"><Phone :size="13" :stroke-width="2" />Appeler</button>
                            </span>
                            <p v-if="!err('phonenumber') && numOk && premium" class="fh">Numéro surtaxé (081, 082, 089).</p>
                            <p v-if="!err('phonenumber') && form.phonenumber.trim() && !numOk" class="fh neg">Numéro non reconnu : 01 23 45 67 89, +33…, +32…, +49… ou numéro court (+333646).</p>
                            <p v-if="numberTwins.length" class="fh twin">
                                <template v-for="(t, i) in numberTwins.slice(0, 3)" :key="t.id">{{ i ? ' · ' : '' }}déjà le numéro de <a :href="`/brands/${t.id}/edit`" target="_blank" class="ui-lnk">{{ t.name }}</a><template v-if="!t.enabled"> (désactivée)</template></template>
                                <template v-if="numberTwins.length > 3"> · +{{ numberTwins.length - 3 }}</template>
                            </p>
                        </FormRow>
                        <FormRow label="Transfert" :error="err('can_transfer')">
                            <Toggle v-model="form.can_transfer" :disabled="!form.can_transfer && !numOk" :title="!form.can_transfer && !numOk ? 'Sans numéro de transfert valide : pas de transfert' : undefined">L'agent peut transférer l'appel à la marque</Toggle>
                            <p v-if="!err('can_transfer') && deadTransfer" class="fh neg">Réglé à oui sans numéro de transfert valide : l'appel ne peut pas être transféré.</p>
                        </FormRow>
                        <FormRow label="Message">
                            <Toggle v-model="form.transfer_announcement" :idle="!(form.can_transfer && numOk)"><span :class="!(form.can_transfer && numOk) && 'ui-muted'">Message lu au client avant le transfert<template v-if="!form.can_transfer"> (lu seulement si Transfert)</template></span></Toggle>
                        </FormRow>
                        <FormRow v-if="nbShown" label="Backup">
                            <Toggle v-model="form.never_backup">Jamais vers Backup : toujours vers son propre numéro</Toggle>
                        </FormRow>
                    </div>
                </section>

                <section class="ui-block">
                    <div class="ui-sec"><h2 class="ui-h2">Pour l'agent</h2></div>
                    <div class="ui-card pad rows">
                        <FormRow label="Note" for="b-note" :error="err('note')">
                            <TextArea id="b-note" v-model="form.note" :rows="4" label="Note pour l'agent" class="w-full" />
                        </FormRow>
                        <FormRow label="Scénario" for="b-scenario" :error="err('scenario')">
                            <TextArea id="b-scenario" v-model="form.scenario" :rows="10" label="Scénario" class="w-full fit sc" />
                        </FormRow>
                        <FormRow label="Rappel">
                            <Toggle v-model="form.can_offer_callback">Rappel pour une offre possible</Toggle>
                        </FormRow>
                    </div>
                </section>

                <section class="ui-block">
                    <div class="ui-sec"><h2 class="ui-h2">Images</h2></div>
                    <div class="ui-card pad rows">
                        <FormRow v-for="f in [{ k: 'image', label: 'Image' }, { k: 'icon', label: 'Icône' }]" :key="f.k" :label="f.label" :for="`b-${f.k}`" :error="err(f.k)">
                            <span class="imgrow">
                                <span class="thumb"><img v-if="form[f.k].trim() && !broken[f.k]" :key="form[f.k]" :src="form[f.k].trim()" alt="" @error="broken = { ...broken, [f.k]: true }" /></span>
                                <TextArea :id="`b-${f.k}`" v-model="form[f.k]" :rows="2" :label="`Adresse de l'${f.k === 'image' ? 'image' : 'icône'}`" placeholder="https://…" :invalid="!!err(f.k)" class="url fit" @keydown.enter.prevent />
                            </span>
                            <p v-if="form[f.k].trim() && broken[f.k] && !err(f.k)" class="fh">L'image ne s'affiche pas à cette adresse.</p>
                        </FormRow>
                    </div>
                </section>

                <div class="foot">
                    <p v-if="firstError" class="ferr" role="alert">{{ firstError }}</p>
                    <Link href="/brands" class="ui-btn">Annuler</Link>
                    <button type="submit" class="ui-btn primary" :disabled="form.processing || (editing && !form.isDirty)" :title="editing && !form.isDirty && !form.processing ? 'Aucune modification' : undefined">{{ form.processing ? 'Enregistrement…' : editing ? 'Enregistrer' : 'Créer la marque' }}</button>
                </div>
            </form>
        </div>

        <ConfirmDialog v-model:open="confirming" title="Enregistrer ces changements ?" :text="changes" action="Enregistrer" cancel="Continuer la saisie" :busy="form.processing" @confirm="send" />
        <ConfirmDialog v-model:open="leaveAsk" title="Abandonner les modifications ?" text="Les changements de cette fiche ne seront pas enregistrés." action="Abandonner" cancel="Continuer la saisie" danger @confirm="leave" />
        <UndoBar :text="done" lifted @close="done = ''" />
    </AppLayout>
</template>

<style scoped>
.ttl { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.ttl > .ui-more { align-self: flex-start; }
.ttl .ui-h1 { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; overflow-wrap: anywhere; }
.meta { font-size: 13px; white-space: nowrap; font-variant-numeric: tabular-nums; }
/* Ligne de faits : sous le titre, sur toute la largeur de l'en-tête (l'ID et la date restent au bas du titre) */
.ui-head { flex-wrap: wrap; row-gap: 0; }
.facts { flex-basis: 100%; margin: 2px 0 0; font-variant-numeric: tabular-nums; }
.frm { display: flex; flex-direction: column; gap: 44px; max-width: 820px; }
.rows { gap: 16px; }
/* Ligne d'aide sous un champ : celle de FormRow (12 px, --tx-3), avec liens */
.fh { margin: 0; font-size: 12px; line-height: 16px; color: var(--tx-3); }
.fh.neg { color: var(--neg); }
/* Doublon : une autre fiche porte déjà ce nom ou ce numéro (même couleur que « existe déjà » des Marques demandées) */
.fh.twin { color: var(--warn); }
/* En-tête sur la colonne du formulaire ; ID et date sur le bas du titre (D3) */
.ui-head { max-width: 820px; align-items: flex-end; }
.meta { display: inline-block; padding-bottom: 5px; }
/* Zones à la hauteur du texte, entre un minimum et un maximum (D4, D8) */
.fit { field-sizing: content; }
.sc { min-height: 212px; max-height: 412px; }
.w-full { width: 100%; }
.numrow, .imgrow { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; max-width: 100%; }
.type-in { width: 240px; max-width: 100%; }
.num-in { width: 200px; font-variant-numeric: tabular-nums; }
.imgrow { flex-wrap: nowrap; align-items: flex-start; width: 100%; }
.url { flex: 1; min-width: 0; min-height: 52px; max-height: 92px; resize: none; word-break: break-all; }
.thumb { flex: none; width: 52px; height: 52px; box-sizing: border-box; border: 1px solid var(--line); border-radius: 7px; background: var(--bg-sub); overflow: hidden; }
.thumb img { display: block; width: 100%; height: 100%; object-fit: cover; }
/* Pied d'actions collant, comme la fiche d'une source */
.foot { position: sticky; bottom: 0; z-index: 3; display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 8px; margin-top: -32px; padding: 12px 0; border-top: 1px solid var(--line); background: var(--bg); }
.ferr { flex: 1 1 300px; margin: 0; font-size: 12.5px; color: var(--neg); }
@media (max-width: 600px) {
    .ui-head-aside { margin-left: 0; flex-basis: 100%; order: 2; }
}
</style>
