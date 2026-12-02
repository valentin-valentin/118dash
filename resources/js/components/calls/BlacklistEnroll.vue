<script setup>
import { computed, ref, watch } from 'vue'
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue'
import FormRow from '@/components/kit/FormRow.vue'
import Notice from '@/components/kit/Notice.vue'
import TextArea from '@/components/kit/TextArea.vue'
import TextField from '@/components/kit/TextField.vue'
import { formatPhone } from '@/lib/calls'
import { xsrfToken } from '@/lib/csrf'
import { normalizeFr } from '@/lib/phone'

/**
 * Inscrire l'appelant à la liste noire sans quitter la fiche d'un appel (Appels, À vérifier) : petite fenêtre posée sur la
 * fiche (kit/ConfirmDialog), numéro pré-rempli, origine, note. Même route que la page Liste noire (POST /data/blacklists,
 * BlacklistController::store : numéro déjà inscrit ignoré, origine et note gardées). Émet « enrolled » après l'inscription :
 * la fiche relit alors l'inscription en base et l'affiche.
 */
const open = defineModel('open', { type: Boolean, default: false })
const props = defineProps({ number: { type: String, default: '' } })
const emit = defineEmits(['enrolled'])

const form = ref({ number: '', source: '', note: '' })
const busy = ref(false)
const err = ref('')
const errors = ref({})
watch(open, (o) => {
    if (!o) return
    form.value = { number: formatPhone(props.number), source: '', note: '' }
    errors.value = {}
    err.value = ''
})
const valid = computed(() => !!normalizeFr(form.value.number))
const title = computed(() => `Inscrire le ${formatPhone(normalizeFr(form.value.number) ?? props.number).replace(/ /g, ' ')} à la liste noire ?`)
// L’effet réel, dans les mots de la confirmation de retrait (page Liste noire)
const TEXT = "Ses prochains appels seront prioritaires et ne pourront plus être transférés à une marque ; alerte SMS à chaque appel décroché ou rejeté."

async function submit() {
    if (!valid.value || busy.value) return
    busy.value = true
    err.value = ''
    errors.value = {}
    try {
        const r = await fetch('/data/blacklists', {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken() },
            body: JSON.stringify({ numbers: form.value.number, source: form.value.source, note: form.value.note }),
        })
        const j = await r.json().catch(() => null)
        if (r.status === 422) {
            errors.value = Object.fromEntries(Object.entries(j?.errors ?? {}).map(([k, v]) => [k, v[0]]))
            return
        }
        if (!r.ok || !j) throw new Error(`HTTP ${r.status}`)
        open.value = false
        emit('enrolled', j.one)
    } catch (e) {
        err.value = e.message
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <ConfirmDialog v-model:open="open" :title="title" :text="TEXT" :action="busy ? 'Inscription…' : 'Inscrire'" :busy="busy" @confirm="submit">
        <form class="enroll" @submit.prevent="submit">
            <FormRow label="Numéro" :error="errors.numbers || (form.number && !valid ? 'Numéro non reconnu' : '')">
                <TextField v-model="form.number" label="Numéro" :invalid="!!errors.numbers || (!!form.number && !valid)" />
            </FormRow>
            <FormRow label="Origine" :error="errors.source">
                <TextField v-model="form.source" label="Origine" placeholder="Qui a fourni le numéro (facultatif)" :invalid="!!errors.source" />
            </FormRow>
            <FormRow label="Note" :error="errors.note">
                <TextArea v-model="form.note" label="Note" :rows="2" :maxlength="255" placeholder="Pourquoi (facultatif)" :invalid="!!errors.note" />
            </FormRow>
            <Notice v-if="err" tone="error" text="Impossible d'inscrire ce numéro." :closable="false" :title="`Réponse du serveur : ${err}`" />
        </form>
    </ConfirmDialog>
</template>

<style scoped>
/* Fenêtre de 440 px : libellés de 64 px, les champs prennent le reste */
.enroll { display: flex; flex-direction: column; gap: 12px; margin-top: 14px; }
.enroll :deep(.kit-fr) { grid-template-columns: 64px minmax(0, 1fr); gap: 4px 12px; }
.enroll :deep(.ctl) { align-items: stretch; }
@media (max-width: 600px) {
    .enroll :deep(.kit-fr) { grid-template-columns: minmax(0, 1fr); }
}
</style>
