<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import DetailDialog from '@/components/kit/DetailDialog.vue'
import FormRow from '@/components/kit/FormRow.vue'
import SelectField from '@/components/kit/SelectField.vue'
import TextField from '@/components/kit/TextField.vue'
import { advance, day, de, eur2, nf, parseAmount, send, sendFailure } from '@/lib/sources'

/**
 * Nouveau mouvement (plan Sources, revues D3, O6, O7) : Débiter (debit : le solde diminue, paiement versé), Créditer (credit :
 * il augmente) ou Transfert ; le signe dit le sens (décision du propriétaire, 02/12 : les mots « Paiement versé » et « Ajout au
 * solde » ne disaient pas le sens).
 * Aperçu de l'effet sur chaque solde touché avant d'enregistrer ; rappel du dernier paiement de la source.
 * Après un transfert : la fenêtre reste ouverte et propose de saisir le paiement de la source qui a reçu (circuit observé :
 * Mehdi 2 → Mehdi, puis paiement de Mehdi).
 * Transfert ouvert depuis la fiche d'une source qui reçoit des transferts sans en envoyer (Mehdi) : De = sa dernière origine
 * (Mehdi 2), Vers = cette source, montant = solde de l'origine s'il est positif (revues D9, N5, O4).
 *   sources : [{ id, name, solde, balance_tracked, last_payment, last_transfer_to, last_transfer_from }] (soldes à jour : la page
 *             recharge après chaque envoi) ; une source dont le solde n'est pas suivi (Interne) n'est pas proposée (revues N6, A8)
 *   start   : { mode, sourceId } à l'ouverture
 *   partners: [{ ids, names, last_payment, reverse_since_payment }] : partenaires (plusieurs sources) ; paiement d'une de leurs
 *             sources : solde du partenaire avant → après, et reverse du partenaire depuis son dernier paiement (revue O6)
 */
const open = defineModel('open', { type: Boolean, default: false })
const props = defineProps({ sources: { type: Array, required: true }, partners: { type: Array, default: () => [] }, start: { type: Object, default: () => ({}) } })
const emit = defineEmits(['done'])

const MOTIF_EX = { payment: 'Exemple : virement du 5 octobre', credit: 'Exemple : régularisation de septembre', transfer: 'Exemple : avant le paiement du 5 octobre' }
const MODES = [{ v: 'payment', l: '− Débiter' }, { v: 'credit', l: '+ Créditer' }, { v: 'transfer', l: 'Transfert' }]
const mode = ref('payment')
const src = ref(null)
const to = ref(null)
const amount = ref('')
const motif = ref('')
const busy = ref(false)
const error = ref('')
const done = ref(null)
const bad = ref({})

const byId = computed(() => Object.fromEntries(props.sources.map((s) => [s.id, s])))
const options = computed(() => props.sources.filter((s) => s.balance_tracked !== false).sort((a, b) => a.name.localeCompare(b.name, 'fr')).map((s) => ({ value: s.id, label: `${s.name} · ${eur2(s.solde)}` })))
const toOptions = computed(() => options.value.filter((o) => o.value !== src.value))
const amt = computed(() => parseAmount(amount.value))
const cur = computed(() => byId.value[src.value])
const dest = computed(() => byId.value[to.value])
// Zéro seul en gris (--tx-4), comme partout ; « 1 710,00 € → 0,00 € » reste d'une couleur : le zéro y est le bout d'une
// phrase (revue D2, finition 2)
const nilAmt = (v) => /^−?0,00\s€$/.test(v)
const plain = (n) => (n > 0 ? nf(n, 2).replace(/ | /g, ' ') : '')

function prefillTransfer() {
    const s = cur.value
    to.value = s?.last_transfer_to && s.last_transfer_to !== s.id ? s.last_transfer_to : null
    amount.value = s && s.solde > 0 ? plain(s.solde) : ''
}
// Montant écrit comme ailleurs dans la page (« 1 000,00 ») quand le champ perd le focus ; illisible : laissé tel quel (revue O2)
function tidyAmount() {
    const a = parseAmount(amount.value)
    if (a != null && a > 0) amount.value = plain(a)
}
// Focus sur le premier champ vide : Source si aucune n'est choisie, sinon Montant (revue D9)
function focusAmount() {
    nextTick(() => document.querySelector(src.value == null ? '.mvd select' : '.mvd input[inputmode=decimal]')?.focus())
}
let hold = false
watch(open, (o) => {
    if (!o) return
    hold = true
    mode.value = props.start.mode ?? 'payment'
    src.value = props.start.sourceId ?? null
    motif.value = ''
    amount.value = ''
    error.value = ''
    bad.value = {}
    done.value = null
    if (mode.value === 'transfer') {
        const here = cur.value
        if (here && !here.last_transfer_to && here.last_transfer_from && byId.value[here.last_transfer_from]) {
            src.value = here.last_transfer_from
            prefillTransfer()
            to.value = here.id
        } else prefillTransfer()
    }
    nextTick(() => (hold = false))
    focusAmount()
})
watch(mode, (m, old) => {
    error.value = ''
    bad.value = {}
    if (m === 'transfer' && old !== 'transfer' && !hold) prefillTransfer()
    if (m !== 'transfer' && old === 'transfer') amount.value = ''
})
watch(src, () => mode.value === 'transfer' && !done.value && !hold && prefillTransfer())

// Montant dans la valeur, date en gris à côté : même forme que la fiche (revue D3, tour 3)
const lastPay = computed(() => {
    const p = cur.value?.last_payment
    // Jamais payée : « — » (règle unique du vide, revue D6, finition 2)
    return p ? { v: eur2(p.amount), sub: `le ${day(p.at)}${p.by ? ` · ${p.by}` : ''}` } : { v: '—', sub: '' }
})
const partner = computed(() => props.partners.find((p) => cur.value && p.ids.includes(cur.value.id)) ?? null)
const preview = computed(() => {
    const a = amt.value
    // La flèche et le solde d'arrivée seulement une fois un montant saisi (revue D18)
    // Solde négatif au bout de la ligne : « avance versée », comme dans la fiche et la liste (revues D7, N2, O3, finition 3)
    // Le mouvement signé entre les deux soldes : « 1 710,00 € − 1 710,00 € → 0,00 € » (le sens se lit, décision du 02/12)
    const pair = (k, v, delta) => ({ k, v: a ? `${eur2(v)} ${delta < 0 ? '−' : '+'} ${eur2(Math.abs(delta))} → ${eur2(v + delta)}` : eur2(v), sub: advance(a ? v + delta : v) })
    const line = (s, delta) => pair(`Solde ${de(s.name)}`, s.solde, delta)
    if (mode.value === 'transfer') return [cur.value && line(cur.value, -(a ?? 0)), dest.value && line(dest.value, a ?? 0)].filter(Boolean)
    if (!cur.value) return []
    const delta = mode.value === 'payment' ? -(a ?? 0) : a ?? 0
    const p = partner.value
    // Partenaire : on paie un partenaire, pas une source ; son solde est la somme des soldes de ses sources (libellé court :
    // il tient dans les 140 px des libellés de la fenêtre ; le nom de la source est sur la ligne d'au-dessus)
    const ps = p && pair('Solde du partenaire', p.ids.reduce((x, id) => x + (byId.value[id]?.solde ?? 0), 0), delta)
    return [line(cur.value, delta), ps].filter(Boolean)
})
const partnerRev = computed(() => {
    const p = partner.value
    const lp = p?.last_payment
    if (!lp) return null
    // Paiement du partenaire versé à une autre source que celle choisie : elle est nommée (revue D6, finition 2)
    const other = lp.source_id && lp.source_id !== cur.value.id ? byId.value[lp.source_id]?.name : null
    return { k: 'Reverse du partenaire', v: eur2(p.reverse_since_payment), sub: `depuis le ${day(lp.at)}${other ? ` (${other})` : ''}`, tip: `Reverse des appels ${de(p.names.join(' et '))} depuis le dernier paiement versé à l'une d'elles (${eur2(lp.amount)}${other ? ` à ${other}` : ''} le ${day(lp.at)})` }
})
// Bouton principal désactivé tant qu'un champ obligatoire est vide, comme « Créer le lien » ; un montant mal écrit garde son
// message d'erreur (revues D7, N8, tour 3)
const missing = computed(() => !src.value || (mode.value === 'transfer' && !to.value) || !String(amount.value ?? '').trim())
// Titre qui dit ce qu'on enregistre et pour qui, dès qu'une source est choisie (revue O6, tour 3)
const title = computed(() => {
    if (done.value) return 'Transfert enregistré'
    const a = cur.value?.name
    const b = dest.value?.name
    if (mode.value === 'transfer') return a && b ? `Transfert ${de(a)} vers ${b}` : a ? `Transfert depuis ${a}` : b ? `Transfert vers ${b}` : 'Nouveau mouvement'
    if (!a) return 'Nouveau mouvement'
    return mode.value === 'payment' ? `Débiter ${a}` : `Créditer ${a}`
})
const submitLabel = computed(() => ({ payment: 'Débiter', credit: 'Créditer', transfer: 'Transférer' })[mode.value])

async function submit() {
    const b = {}
    if (!src.value) b.src = mode.value === 'transfer' ? 'Choisir la source de départ.' : 'Choisir une source.'
    if (mode.value === 'transfer' && !to.value) b.to = 'Choisir la source qui reçoit.'
    if (amt.value == null || amt.value <= 0) b.amount = 'Montant : un nombre positif, par exemple 80000 ou 1710,50.'
    bad.value = b
    if (Object.keys(b).length) return
    busy.value = true
    error.value = ''
    try {
        if (mode.value === 'transfer') {
            const r = await send('POST', '/data/source-payments/transfer', { from_source_id: src.value, to_source_id: to.value, amount: amt.value, description: motif.value || null })
            done.value = { from: cur.value.name, to: dest.value, fromSolde: r.from_solde, toSolde: r.to_solde, amount: amt.value }
            emit('done')
        } else {
            await send('POST', '/data/source-payments', { source_id: src.value, type: mode.value === 'payment' ? 'debit' : 'credit', amount: amt.value, description: motif.value || null })
            open.value = false
            emit('done')
        }
    } catch (e) {
        error.value = sendFailure({ payment: 'le débit', credit: 'le crédit', transfer: 'le transfert' }[mode.value], e)
    } finally {
        busy.value = false
    }
}
// États de capture (lib/sourcesStates.js, développement seulement)
defineExpose({ mode, src, to, amount, error, done, byId, submit })
function payDestination() {
    const id = done.value.to.id
    done.value = null
    mode.value = 'payment'
    src.value = id
    to.value = null
    amount.value = ''
    motif.value = ''
    focusAmount()
}
</script>

<template>
    <DetailDialog v-model:open="open" :title="title" :sub="done ? `${eur2(done.amount)} ${de(done.from)} vers ${done.to.name}` : ''" fit>
        <form v-if="done" id="mvd-form" class="frm mvd" novalidate @submit.prevent="payDestination">
            <dl class="ui-facts stack">
                <div><dt>Solde {{ de(done.from) }}</dt><dd :class="nilAmt(eur2(done.fromSolde)) && 'nil'">{{ eur2(done.fromSolde) }}<template v-if="advance(done.fromSolde)">{{ " " }}<span class="ui-muted">{{ advance(done.fromSolde) }}</span></template></dd></div>
                <div><dt>Solde {{ de(done.to.name) }}</dt><dd :class="nilAmt(eur2(done.toSolde)) && 'nil'">{{ eur2(done.toSolde) }}<template v-if="advance(done.toSolde)">{{ " " }}<span class="ui-muted">{{ advance(done.toSolde) }}</span></template></dd></div>
            </dl>
        </form>
        <form v-else id="mvd-form" class="frm mvd" novalidate @submit.prevent="submit">
            <FormRow label="Mouvement">
                <div class="ui-seg" role="group" aria-label="Mouvement">
                    <button v-for="m in MODES" :key="m.v" type="button" :class="mode === m.v && 'on'" @click="mode = m.v">{{ m.l }}</button>
                </div>
            </FormRow>
            <FormRow :label="mode === 'transfer' ? 'De' : 'Source'" :error="bad.src">
                <SelectField v-model="src" :options="options" placeholder="Choisir une source" :invalid="!!bad.src" :label="mode === 'transfer' ? 'De' : 'Source'" />
            </FormRow>
            <FormRow v-if="mode === 'transfer'" label="Vers" :error="bad.to">
                <SelectField v-model="to" :options="toOptions" placeholder="Choisir une source" :invalid="!!bad.to" label="Vers" />
            </FormRow>
            <FormRow label="Montant" :error="bad.amount">
                <TextField v-model="amount" inputmode="decimal" suffix="€" width="200px" placeholder="0,00" :invalid="!!bad.amount" label="Montant" @focusout="tidyAmount" />
            </FormRow>
            <FormRow label="Motif" hint="Visible sur la page du partenaire.">
                <TextField v-model="motif" label="Motif" :placeholder="MOTIF_EX[mode]" />
            </FormRow>
            <!-- Précision d'une valeur (« le 5 oct. ») : texte gris de la même taille, à la suite, pas de 26 px gardé (revues D8, A4) -->
            <dl v-if="cur" class="ui-facts stack prev">
                <div v-for="p in preview" :key="p.k"><dt>{{ p.k }}</dt><dd :class="nilAmt(p.v) && 'nil'">{{ p.v }}<template v-if="p.sub">{{ " " }}<span class="ui-muted">{{ p.sub }}</span></template></dd></div>
                <div v-if="mode === 'payment'"><dt>Dernier paiement</dt><dd :class="!cur.last_payment && 'nil'">{{ lastPay.v }}<template v-if="lastPay.sub">{{ " " }}<span class="ui-muted">{{ lastPay.sub }}</span></template></dd></div>
                <div v-if="mode === 'payment' && partnerRev" :title="partnerRev.tip"><dt>{{ partnerRev.k }}</dt><dd>{{ partnerRev.v }}{{ " " }}<span class="ui-muted">{{ partnerRev.sub }}</span></dd></div>
            </dl>
        </form>
        <template #foot>
            <template v-if="done">
                <span class="ferr" />
                <button type="button" class="ui-btn" @click="open = false">Fermer</button>
                <button type="submit" form="mvd-form" class="ui-btn primary">Débiter {{ done.to.name }}</button>
            </template>
            <template v-else>
                <span class="ferr ui-neg" role="alert">{{ error }}</span>
                <button type="button" class="ui-btn" @click="open = false">Annuler</button>
                <button type="submit" form="mvd-form" class="ui-btn primary" :disabled="busy || missing">{{ busy ? 'Enregistrement…' : submitLabel }}</button>
            </template>
        </template>
    </DetailDialog>
</template>

<style scoped src="./dialogs.css"></style>
<style scoped>
.prev { padding-top: 4px; }
@media (max-width: 600px) {
    .ui-seg { max-width: 100%; overflow-x: auto; }
}
</style>
