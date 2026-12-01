<script setup>
import { computed, ref, watch } from 'vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FormRow from '@/components/kit/FormRow.vue'
import TextField from '@/components/kit/TextField.vue'
import { KIND, dateTime, eur2, eurSigned, send, sendFailure, signedOf } from '@/lib/sources'

/**
 * Modifier le motif d'un mouvement (le seul champ modifiable : plan, revue O12). Pour un transfert, les deux lignes.
 */
const open = defineModel('open', { type: Boolean, default: false })
const props = defineProps({ m: { type: Object, default: null }, signed: { type: Boolean, default: false } })
const emit = defineEmits(['saved'])
const motif = ref('')
const busy = ref(false)
const error = ref('')
watch(open, (o) => {
    if (o && props.m) {
        motif.value = props.m.motif ?? ''
        error.value = ''
    }
})
const sub = () => {
    const m = props.m
    if (!m) return ''
    const who = m.kind === 'transfer' ? (props.signed ? `${m.type === 'debit' ? 'vers' : 'depuis'} ${m.other?.name}` : `${m.source?.name} → ${m.other?.name}`) : m.source?.name
    return `${KIND[m.kind]} · ${who} · ${dateTime(m.at)} · ${m.kind === 'transfer' && !props.signed ? eur2(m.amount) : eurSigned(signedOf(m))}`
}
// Rien à enregistrer tant que le motif n'a pas changé : bouton principal désactivé, comme dans les autres fenêtres (revue N7, finition 1)
const unchanged = computed(() => motif.value.trim() === String(props.m?.motif ?? '').trim())
defineExpose({ error, motif })
async function save() {
    busy.value = true
    error.value = ''
    try {
        await send('PATCH', `/data/source-payments/${props.m.id}`, { description: motif.value })
        open.value = false
        emit('saved')
    } catch (e) {
        error.value = sendFailure('le motif', e)
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <DetailDialog v-model:open="open" title="Modifier le motif" :sub="sub()" fit>
        <form id="motif-form" class="frm" novalidate @submit.prevent="!unchanged && save()">
            <FormRow label="Motif" :hint="m?.kind === 'transfer' ? 'Visible sur la page du partenaire ; modifie les deux lignes du transfert.' : 'Visible sur la page du partenaire.'">
                <TextField v-model="motif" label="Motif" placeholder="Aucun motif" />
            </FormRow>
        </form>
        <template #foot>
            <span class="ferr ui-neg" role="alert">{{ error }}</span>
            <button type="button" class="ui-btn" @click="open = false">Annuler</button>
            <button type="submit" form="motif-form" class="ui-btn primary" :disabled="busy || unchanged">{{ busy ? 'Enregistrement…' : 'Enregistrer' }}</button>
        </template>
    </DetailDialog>
</template>

<style scoped src="./dialogs.css"></style>
