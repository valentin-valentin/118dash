<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import Notice from '@/components/kit/Notice.vue'
import { day, de, eur2, eurSigned, getJson, send, sendFailure } from '@/lib/sources'

/**
 * Vérifier le solde d'une source (question 4) : solde attendu = reverse de tous ses appels + crédits + transferts reçus
 * − transferts envoyés − débits (mêmes mots que la liste des mouvements : relecture nuit 2), comparé au solde enregistré (écart sous
 * 0,01 € = juste). Écart : « Remplacer le solde… », puis confirmation dans la même fenêtre (un seul niveau de fenêtre),
 * qui dit l'ancien et le nouveau montant. Source sans reverse fixé : la période des appels valorisés est dite sous l'écart
 * (118500 : appels valorisés avant le suivi du solde, réponse S2). Pendant le calcul (jusqu'à 300 s) : squelette et
 * temps écoulé.
 */
const open = defineModel('open', { type: Boolean, default: false })
const props = defineProps({ source: { type: Object, default: null } })
const emit = defineEmits(['done'])
const r = ref(null)
const error = ref('')
const step = ref('view')
const busy = ref(false)
const sendError = ref('')
const secs = ref(0)
let seq = 0
let tick = null
// États de capture : noFetch = calcul affiché sans le lancer (« Calcul en cours », erreur posée ensuite)
let noFetch = false
const stopTick = () => { clearInterval(tick); tick = null }
watch(open, async (o) => {
    stopTick()
    if (!o || !props.source) return
    const my = ++seq
    r.value = null
    error.value = ''
    sendError.value = ''
    step.value = 'view'
    secs.value = 0
    tick = setInterval(() => secs.value++, 1000)
    if (noFetch) return
    try {
        const j = await getJson(`/data/sources/${props.source.id}/recalculate`)
        if (my === seq) r.value = j
    } catch (e) {
        if (my === seq) error.value = e.message
    } finally {
        if (my === seq) stopTick()
    }
})
onBeforeUnmount(stopTick)
const LINES = [
    { k: 'reverse', l: 'Reverse de tous ses appels', s: '' },
    { k: 'credits', l: 'Crédits', s: '+' },
    { k: 'transfers_in', l: 'Transferts reçus', s: '+' },
    { k: 'transfers_out', l: 'Transferts envoyés', s: '−' },
    { k: 'payments', l: 'Débits', s: '−' },
]
const period = (p) => `Aucun reverse n'est fixé pour ${props.source.name} : l'écart vient d'appels valorisés du ${day(p.from)} au ${day(p.to)}, avant le suivi du solde.`
// États de capture (lib/sourcesStates.js)
defineExpose({ r, error, step, sendError, noFetch: () => (noFetch = true) })
async function replace() {
    busy.value = true
    sendError.value = ''
    try {
        await send('POST', `/data/sources/${props.source.id}/sync-solde`)
        open.value = false
        emit('done')
    } catch (e) {
        sendError.value = sendFailure('le solde', e, 'remplacé')
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <DetailDialog v-model:open="open" :title="`Vérifier le solde ${de(source?.name ?? '')}`" sub="recalculé à partir de ses appels et de ses mouvements" fit link>
        <form id="verify-form" class="frm" novalidate @submit.prevent="step === 'confirm' ? replace() : (step = 'confirm')">
            <Notice v-if="error" tone="error" :closable="false" :text="`Impossible de calculer le solde : ${error}.`" />
            <template v-else-if="!r">
                <dl class="ui-facts num calc" aria-busy="true">
                    <div v-for="x in LINES" :key="x.k"><dt>{{ x.s ? `${x.s} ` : '' }}{{ x.l }}</dt><dd><div class="ui-sk" /></dd></div>
                    <div class="sum"><dt>= Solde attendu</dt><dd><div class="ui-sk" /></dd></div>
                </dl>
                <p class="msg ui-muted">Calcul en cours… {{ secs }} s</p>
            </template>
            <!-- Confirmation : le calcul reste en place, seule la phrase sous lui change ; le pied ne bouge pas sous la souris
                 (revue D8, finition 2) -->
            <template v-else>
                <dl class="ui-facts num calc">
                    <div v-for="x in LINES" :key="x.k"><dt>{{ x.s ? `${x.s} ` : '' }}{{ x.l }}</dt><dd :class="!r[x.k] && 'nil'">{{ eur2(r[x.k]) }}</dd></div>
                    <div class="sum"><dt>= Solde attendu</dt><dd>{{ eur2(r.expected_solde) }}</dd></div>
                    <div><dt>Solde enregistré</dt><dd :class="!r.current_solde && 'nil'">{{ eur2(r.current_solde) }}</dd></div>
                    <!-- Écart signé, attendu moins enregistré, et son sens dans la phrase dessous (revue N3, finition 3) -->
                    <div class="sum"><dt>Écart</dt><dd :class="r.matches && 'nil'">{{ r.matches ? eur2(0) : eurSigned(r.difference) }}</dd></div>
                </dl>
                <!-- Sans chiffre : l'écart est sur la ligne du dessus (revue N7) -->
                <!-- Une ligne, comme le message qu'elle remplace : les deux montants sont juste au-dessus, la fenêtre garde sa hauteur -->
                <p v-if="step === 'confirm'" class="msg">Remplacer le solde enregistré par le solde attendu ? Le partenaire le verra sur sa page.</p>
                <p v-else class="msg">{{ r.matches ? 'Le solde est juste.' : `Le solde enregistré est ${r.difference > 0 ? 'inférieur' : 'supérieur'} de ${eur2(Math.abs(r.difference))} au solde attendu.` }}</p>
                <p v-if="!r.matches && r.untracked_period" class="msg ui-muted">{{ period(r.untracked_period) }}</p>
            </template>
        </form>
        <template #foot>
            <span class="ferr ui-neg" role="alert">{{ sendError }}</span>
            <template v-if="step === 'confirm'">
                <button type="button" class="ui-btn" @click="step = 'view'">Annuler</button>
                <button type="submit" form="verify-form" class="ui-btn primary" :disabled="busy">{{ busy ? 'Enregistrement…' : 'Remplacer le solde' }}</button>
            </template>
            <!-- Écart expliqué (source sans reverse fixé) : remplacer n'est pas l'action attendue, Fermer est le bouton principal (revue O8) -->
            <template v-else-if="r && !r.matches && r.untracked_period">
                <button type="submit" form="verify-form" class="ui-btn">Remplacer le solde…</button>
                <button type="button" class="ui-btn primary" @click="open = false">Fermer</button>
            </template>
            <template v-else>
                <button type="button" class="ui-btn" @click="open = false">Fermer</button>
                <button v-if="r && !r.matches" type="submit" form="verify-form" class="ui-btn primary">Remplacer le solde…</button>
            </template>
        </template>
    </DetailDialog>
</template>

<style scoped src="./dialogs.css"></style>
<style scoped>
/* Montants calés au bord droit du corps (ui-facts num) : les filets du total s'arrêtent avec eux (revues D8, N12) */
.ui-facts dd .ui-sk { height: 14px; margin: 3px 0 3px auto; width: 96px; }
.msg { margin: 0; font-size: 13px; }
</style>
