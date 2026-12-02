<script setup>
import { onBeforeUnmount, watch } from 'vue'
import { X } from 'lucide-vue-next'
import CopyLinkButton from './CopyLinkButton.vue'
import { pushKeys } from './keys'

/**
 * Fenêtre de détail centrée (un jour heure par heure, une source jour par jour…).
 * Se ferme par la croix, Échap ou un clic sur le voile. Slot « actions » : boutons à gauche de la croix. Slot « foot » :
 * pied fixe sous le corps qui défile (le bouton qui valide le contenu reste en vue, quelle que soit sa longueur).
 * Sans sous-titre, l'en-tête se resserre (pas de ligne vide réservée). Slot « sub » : sous-titre composé (pastilles de couleur).
 * Clavier : la fenêtre ouverte prend les touches avant la page (pile de priorité, kit/keys.js) ; Échap ne ferme que la
 * fenêtre du dessus. onKey (facultatif) : touches propres à la fenêtre, reçues avant Échap (true = touche prise).
 * guard (facultatif) : appelée avant toute fermeture par Échap, voile ou croix ; si elle renvoie false, la fenêtre reste
 * ouverte (la page affiche alors sa confirmation, par exemple « Abandonner les modifications ? »).
 * link : bouton « Copier le lien » (adresse de la page, fenêtre comprise : composables/useUrlParam), après les actions.
 * Téléphone (≤ 900 px) : les actions passent sur une rangée sous le titre, la croix reste en haut à droite.
 */
const open = defineModel('open', { type: Boolean, default: false })
const props = defineProps({
    title: { type: String, required: true },
    sub: { type: String, default: '' },
    // fit : largeur ajustée au contenu (au plus la largeur habituelle)
    fit: { type: Boolean, default: false },
    // wide : avec fit, jusqu'à 1 320 px (tableau qui garde de nombreuses colonnes de chiffres égales)
    wide: { type: Boolean, default: false },
    onKey: { type: Function, default: null },
    guard: { type: Function, default: null },
    link: { type: Boolean, default: false },
})
const close = () => {
    if (props.guard?.() === false) return
    open.value = false
}
let off = null
const handle = (e) => {
    if (props.onKey?.(e) === true) return true
    if (e.key === 'Escape') {
        close()
        return true
    }
    return false
}
watch(open, (o) => {
    off?.()
    off = o ? pushKeys(handle, { modal: true }) : null
}, { immediate: true })
onBeforeUnmount(() => off?.())
</script>

<template>
    <div v-if="open" class="overlay" @mousedown.self="close">
        <div class="dialog" :class="[fit && 'fit', wide && 'wide']" role="dialog" aria-modal="true" :aria-label="title">
            <div class="dlg-h" :class="!sub && !$slots.sub && 'solo'">
                <div>
                    <h3>{{ title }}</h3>
                    <p v-if="sub || $slots.sub"><slot name="sub">{{ sub }}</slot></p>
                </div>
                <div v-if="$slots.actions || link" class="dlg-a"><slot name="actions" /><CopyLinkButton v-if="link" /></div>
                <button type="button" class="ui-btn icon" aria-label="Fermer" @click="close"><X :size="16" :stroke-width="2" /></button>
            </div>
            <div class="dlg-b"><slot /></div>
            <div v-if="$slots.foot" class="dlg-f"><slot name="foot" /></div>
        </div>
    </div>
</template>

<style scoped>
.overlay { position: fixed; inset: 0; z-index: 50; display: flex; align-items: flex-start; justify-content: center; padding: 64px 24px; background: var(--overlay); overflow-y: auto; }
.dialog { width: min(1040px, 100%); border-radius: 12px; background: var(--bg); color: var(--tx); box-shadow: 0 0 0 1px var(--line-2), 0 24px 60px -12px rgba(0, 0, 0, 0.35); overflow: hidden; font-family: var(--ui-font); font-size: 13.5px; font-feature-settings: 'cv11' 1; }
.dialog.fit { width: fit-content; min-width: min(560px, 100%); max-width: min(1040px, 100%); }
.dialog.fit.wide { max-width: min(1320px, 100%); }
.dlg-h { display: flex; align-items: flex-start; gap: 16px; padding: 20px 20px 16px; border-bottom: 1px solid var(--line); }
.dlg-h > div:first-child { flex: 1; min-width: 0; }
.dlg-a { display: flex; align-items: center; gap: 8px; }
h3 { margin: 0; font-size: 17px; font-weight: 600; letter-spacing: -0.012em; }
h3:only-child { line-height: 30px; }
.dlg-h.solo { align-items: center; }
/* Un « \n » dans le sous-titre ouvre une seconde ligne (précision longue sous la période) */
.dlg-h p { margin: 2px 0 0; font-size: 13px; color: var(--tx-3); white-space: pre-line; }
.dlg-b { max-height: calc(100vh - 220px); overflow: auto; }
.dlg-f { display: flex; align-items: center; gap: 14px; padding: 14px 20px; border-top: 1px solid var(--line); }
.dlg-b:has(+ .dlg-f) { max-height: calc(100vh - 282px); }
.dlg-b :deep(.ui-table th) { top: 0; }
.dlg-b :deep(.ui-sk) { margin: 20px; height: 320px; }
@media (max-width: 900px) {
    .overlay { padding: 12px 8px; }
    .dlg-h { flex-wrap: wrap; gap: 10px 12px; padding: 14px 14px 12px; }
    .dlg-a { order: 3; flex-basis: 100%; flex-wrap: wrap; }
    .dlg-b { max-height: calc(100vh - 120px); }
    .dlg-b:has(+ .dlg-f) { max-height: calc(100vh - 182px); }
    .dlg-f { padding: 12px 14px; }
}
</style>
