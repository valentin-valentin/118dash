import { reactive } from 'vue'

/**
 * Un seul lecteur d'enregistrement pour toute la page (liste, fiche, page d'un appel) : une seule source de son.
 * play(item) : item = { key, url, title, sub, alt: { label, item } (l'autre partie, facultative), next: item (joué à la fin),
 *   listen : identifiant d'une écoute à signaler (facultatif), et tout champ propre à la page (callId…) }.
 * Le même item rejoué met en pause ou reprend. La barre (kit/AudioBar.vue) lit cet état.
 * onListened(fn) : fn(listen) une fois par identifiant, après une vraie écoute (30 s, ou la moitié de l'enregistrement).
 */
const audio = typeof Audio !== 'undefined' ? new Audio() : null
export const player = reactive({ item: null, playing: false, current: 0, duration: 0, rate: 1, loading: false, error: null, ended: false })
export const RATES = [1, 1.25, 1.5, 2]
const listened = new Set()
const listeners = new Set()
export function onListened(fn) {
    listeners.add(fn)
    return () => listeners.delete(fn)
}

if (audio) {
    audio.preload = 'auto'
    audio.addEventListener('timeupdate', () => {
        player.current = audio.currentTime
        const id = player.item?.listen
        if (id != null && !listened.has(id) && (audio.currentTime >= 30 || (audio.duration && audio.currentTime >= audio.duration / 2))) {
            listened.add(id)
            listeners.forEach((fn) => fn(id))
        }
    })
    audio.addEventListener('loadedmetadata', () => (player.duration = audio.duration))
    audio.addEventListener('play', () => Object.assign(player, { playing: true, ended: false }))
    audio.addEventListener('pause', () => (player.playing = false))
    audio.addEventListener('waiting', () => (player.loading = true))
    audio.addEventListener('playing', () => (player.loading = false))
    audio.addEventListener('error', () => Object.assign(player, { loading: false, playing: false, error: "Impossible de lire l'enregistrement." }))
    audio.addEventListener('ended', () => {
        if (player.item?.next) play(player.item.next)
        else player.ended = true
    })
}

export function play(item) {
    if (!audio || !item?.url) return
    if (player.item?.key === item.key) {
        if (audio.paused) audio.play().catch(() => {})
        else audio.pause()
        return
    }
    Object.assign(player, { item, current: 0, duration: 0, error: null, loading: true, ended: false })
    audio.src = item.url
    audio.playbackRate = player.rate
    audio.play().catch(() => {})
}
export const isOn = (key) => player.item?.key === key && player.playing
export const toggle = () => player.item && play(player.item)
export function seek(t) {
    if (audio && player.duration) audio.currentTime = Math.max(0, Math.min(player.duration, t))
}
export const skip = (s) => seek(player.current + s)
export function setRate(r) {
    player.rate = r
    if (audio) audio.playbackRate = r
}
export function close() {
    audio?.pause()
    player.item = null
}
