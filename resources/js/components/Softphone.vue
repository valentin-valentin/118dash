<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { Delete, History, Mic, MicOff, Phone, PhoneOff, Volume2, X } from 'lucide-vue-next'
import { call, hangup, isInCall, normalizeNumber, sendDtmf, setMuted, setVolume, softphone } from '@/composables/useSoftphone'

/**
 * Panneau du softphone, monté à la racine de l'application (app.ts), à côté des pages : l'appel continue quand on change de page.
 * Il s'ouvre depuis le bouton Softphone de la barre du haut (AppLayout), qui montre aussi l'appel en cours.
 * N'apparaît que si SIP_ENABLED=true et qu'un utilisateur est connecté.
 */
const page = usePage()
const enabled = computed(() => !!page.props.softphone?.enabled)

const input = ref('')
const inCall = computed(() => isInCall())

// Chronomètre : durée de l'appel, à partir du décroché seulement
const now = ref(Date.now())
let timer = null
onMounted(() => (timer = setInterval(() => (now.value = Date.now()), 500)))
onUnmounted(() => clearInterval(timer))

function duration(from) {
    if (!from) return ''
    const s = Math.max(0, Math.floor((now.value - from) / 1000))
    return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`
}

const STATUS = {
    idle: { label: 'Prêt', tone: 'text-[var(--tx-3)]' },
    connecting: { label: 'Connexion…', tone: 'text-[var(--tx-3)]' },
    calling: { label: 'Numérotation…', tone: 'text-[var(--tx-2)]' },
    early: { label: 'Message ou sonnerie', tone: 'text-amber-700' },
    ringing: { label: 'Ça sonne…', tone: 'text-[var(--tx-2)]' },
    established: { label: 'En ligne', tone: 'text-green-700' },
    ended: { label: 'Terminé', tone: 'text-[var(--tx-3)]' },
}
const statusInfo = computed(() => STATUS[softphone.status])
const statusTimer = computed(() => (softphone.status === 'established' ? duration(softphone.answeredAt) : ''))

const KEYS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '*', '0', '#']

function press(key) {
    if (inCall.value) sendDtmf(key) // menus vocaux pendant l'appel
    else input.value += key
}

function dial() {
    if (inCall.value) return
    call(input.value)
}

const canDial = computed(() => !inCall.value && !!normalizeNumber(input.value))

// Appel lancé depuis un tableau : le numéro apparaît dans le champ
watch(() => softphone.number, (n) => {
    if (n && inCall.value) input.value = n
})

// Prévenir avant de quitter ou recharger la page pendant un appel
function onBeforeUnload(e) {
    if (inCall.value) e.preventDefault()
}
onMounted(() => window.addEventListener('beforeunload', onBeforeUnload))
onUnmounted(() => window.removeEventListener('beforeunload', onBeforeUnload))
</script>

<template>
    <div v-if="enabled && softphone.open" class="softphone fixed right-6 top-[calc(var(--top-h)+8px)] z-50 print:hidden">
        <!-- Panneau -->
        <div class="w-72 rounded-xl font-[family-name:var(--ui-font)] border border-[var(--line-2)] bg-[var(--bg)] text-[var(--tx)] shadow-[var(--shadow-pop)]">
            <div class="flex items-center justify-between border-b border-[var(--line)] px-4 py-2.5">
                <div class="flex items-center gap-2 text-sm font-semibold text-[var(--tx)]">
                    <span class="h-2 w-2 rounded-full" :class="softphone.connected ? 'bg-green-500' : 'bg-[var(--tx-4)]'" :title="softphone.connected ? 'Connecté à notre serveur' : 'Non connecté'" />
                    Softphone
                </div>
                <div class="flex items-center gap-3">
                    <Link href="/softphone/history" class="flex items-center gap-1 text-xs text-[var(--tx-3)] hover:text-[var(--tx)]" title="Historique des appels du softphone, avec enregistrements et journaux">
                        <History class="h-3.5 w-3.5" />
                        Historique
                    </Link>
                    <button type="button" class="text-[var(--tx-3)] hover:text-[var(--tx)]" title="Réduire" @click="softphone.open = false">
                        <X class="h-4 w-4" />
                    </button>
                </div>
            </div>

            <div class="space-y-3 p-4">
                <!-- État de l'appel -->
                <div class="min-h-10 rounded-md bg-[var(--bg-sub)] px-3 py-2">
                    <div class="flex items-baseline justify-between text-sm">
                        <span class="font-medium" :class="statusInfo.tone">{{ statusInfo.label }}</span>
                        <span class="tabular-nums text-[var(--tx-3)]">{{ statusTimer }}</span>
                    </div>
                    <div v-if="softphone.number && softphone.status !== 'idle'" class="font-mono text-xs text-[var(--tx-2)]">{{ softphone.number }}</div>
                    <div v-if="softphone.status === 'ended' && softphone.endReason" class="text-xs text-[var(--tx-3)]">{{ softphone.endReason }}</div>
                </div>
                <p v-if="softphone.error && softphone.status !== 'ended'" class="text-xs text-[var(--neg)]">{{ softphone.error }}</p>

                <!-- Numéro -->
                <div class="flex items-center gap-1">
                    <input
                        v-model="input"
                        type="tel"
                        inputmode="tel"
                        placeholder="0891 24 23 31"
                        class="h-9 min-w-0 flex-1 rounded-md bg-transparent text-[var(--tx)] border border-[var(--line-2)] px-3 font-mono text-sm focus:border-[var(--acc-line)] focus:outline-none disabled:bg-[var(--bg-sub)]"
                        :disabled="inCall"
                        @keydown.enter="dial"
                    />
                    <button
                        v-if="input && !inCall"
                        type="button"
                        class="flex h-9 w-9 items-center justify-center rounded-md text-[var(--tx-3)] hover:bg-[var(--bg-muted)] hover:text-[var(--tx)]"
                        title="Effacer"
                        @click="input = input.slice(0, -1)"
                    >
                        <Delete class="h-4 w-4" />
                    </button>
                </div>

                <!-- Clavier (envoie des touches DTMF pendant un appel) -->
                <div class="grid grid-cols-3 gap-1.5">
                    <button
                        v-for="key in KEYS"
                        :key="key"
                        type="button"
                        class="h-9 rounded-md border border-[var(--line)] font-mono text-sm text-[var(--tx)] hover:bg-[var(--bg-hover)] active:bg-[var(--bg-muted)]"
                        @click="press(key)"
                    >
                        {{ key }}
                    </button>
                </div>

                <!-- Appeler / raccrocher : un bouton désactivé ne reçoit pas le survol, l'info-bulle est sur le span -->
                <span v-if="!inCall" class="block" :title="canDial ? undefined : 'Seuls les numéros français et les 118 XXX peuvent être appelés'">
                    <button
                        type="button"
                        class="flex h-10 w-full items-center justify-center gap-2 rounded-md bg-green-600 text-sm font-medium text-white hover:bg-green-700 disabled:pointer-events-none disabled:opacity-40"
                        :disabled="!canDial"
                        @click="dial"
                    >
                        <Phone class="h-4 w-4" />
                        Appeler
                    </button>
                </span>
                <button
                    v-else
                    type="button"
                    class="flex h-10 w-full items-center justify-center gap-2 rounded-md bg-red-600 text-sm font-medium text-white hover:bg-red-700"
                    @click="hangup"
                >
                    <PhoneOff class="h-4 w-4" />
                    Raccrocher
                </button>

                <!-- Micro et volume -->
                <div class="flex items-center gap-3">
                    <button
                        type="button"
                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md border border-[var(--line-2)] hover:bg-[var(--bg-hover)] disabled:opacity-40"
                        :class="softphone.muted ? 'bg-[color-mix(in_srgb,var(--neg)_12%,transparent)] text-[var(--neg)]' : 'text-[var(--tx-2)]'"
                        :disabled="softphone.status !== 'established'"
                        :title="softphone.muted ? 'Réactiver le micro' : 'Couper le micro'"
                        @click="setMuted(!softphone.muted)"
                    >
                        <MicOff v-if="softphone.muted" class="h-4 w-4" />
                        <Mic v-else class="h-4 w-4" />
                    </button>
                    <Volume2 class="h-4 w-4 shrink-0 text-[var(--tx-3)]" />
                    <input
                        type="range"
                        min="0"
                        max="1"
                        step="0.05"
                        :value="softphone.volume"
                        class="w-full accent-[var(--acc)]"
                        title="Volume"
                        @input="setVolume(Number($event.target.value))"
                    />
                </div>

                <!-- Derniers numéros + test audio -->
                <div class="flex flex-wrap items-center gap-1.5 border-t border-[var(--line)] pt-3">
                    <button
                        v-for="n in softphone.history.filter((x) => x !== '600')"
                        :key="n"
                        type="button"
                        class="rounded border border-[var(--line-2)] px-1.5 py-0.5 font-mono text-[11px] text-[var(--tx-2)] hover:bg-[var(--bg-hover)] disabled:opacity-40"
                        :disabled="inCall"
                        :title="`Reprendre le ${n}`"
                        @click="input = n"
                    >
                        {{ n }}
                    </button>
                    <button
                        type="button"
                        class="ml-auto text-[11px] text-[var(--tx-3)] underline hover:text-[var(--tx)] disabled:opacity-40"
                        :disabled="inCall"
                        title="Test du son. Vous entendez votre propre voix en retour. L’appel est gratuit, car il ne sort pas vers l’extérieur."
                        @click="call('600')"
                    >
                        Test audio
                    </button>
                </div>
            </div>
        </div>

    </div>
</template>
