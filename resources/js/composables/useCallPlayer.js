import { computed, reactive } from 'vue'
import { RATES, close, onListened, play as playItem, player, seek, setRate, skip, toggle } from './useAudioPlayer'

/**
 * Adaptateur « par appel » du lecteur commun (composables/useAudioPlayer.js, barre kit/AudioBar.vue) : un seul son par page.
 *   play(call, part)  call = { id, record_agent, record_transfer, title, sub } ; part = 'agent' | 'transfer'.
 *                     Même appel et même partie : lecture / pause. La partie transfert suit la partie agent si elle existe ;
 *                     la barre propose l'autre partie. Clés « id-agent » / « id-transfer », celles de la fiche d'un appel
 *                     (CallSheet) : le même enregistrement, lancé de la liste ou de la fiche, se met en pause.
 *   toggle(), skip(±s), seek(s), setRate(r), nextRate(), close() ; isCurrent(id), isPlaying(id).
 *   onListened(fn)    fn(id) une fois par appel après une vraie écoute de la partie agent (la moitié, ou 30 s).
 *   state             { call, part, playing, loading, current, duration, rate, error } (lecture seule).
 */
function items(call) {
    const base = { title: call.title, callId: call.id, call }
    const agent = call.record_agent ? { ...base, key: `${call.id}-agent`, url: call.record_agent, part: 'agent', listen: call.id, sub: [call.sub, 'partie agent'].filter(Boolean).join(' · ') } : null
    const transfer = call.record_transfer ? { ...base, key: `${call.id}-transfer`, url: call.record_transfer, part: 'transfer', sub: [call.sub, 'transfert'].filter(Boolean).join(' · ') } : null
    if (agent && transfer) {
        agent.next = transfer
        agent.alt = { label: 'Transfert', item: transfer }
        transfer.alt = { label: 'Partie agent', item: agent }
    }
    return { agent, transfer }
}
function play(call, part = 'agent') {
    if (!call) return
    const it = items(call)
    playItem(part === 'transfer' ? it.transfer ?? it.agent : it.agent ?? it.transfer)
}
const state = reactive({
    // Écoute lancée depuis la fiche d'un appel (CallSheet) : son identifiant seulement
    call: computed(() => player.item?.call ?? (player.item?.callId != null ? { id: player.item.callId } : null)),
    part: computed(() => player.item?.part ?? 'agent'),
    playing: computed(() => player.playing),
    loading: computed(() => player.loading),
    current: computed(() => player.current),
    duration: computed(() => player.duration),
    rate: computed(() => player.rate),
    error: computed(() => player.error),
})
const nextRate = () => setRate(RATES[(RATES.indexOf(player.rate) + 1) % RATES.length])
const isCurrent = (id) => player.item?.callId === id
const isPlaying = (id) => isCurrent(id) && (player.playing || player.loading)

export function useCallPlayer() {
    return { state, play, toggle, skip, seek, setRate, nextRate, close, isCurrent, isPlaying, onListened, RATES }
}
