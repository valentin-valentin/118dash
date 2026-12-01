<script setup>
import { X } from 'lucide-vue-next'

/**
 * Bandeau des retours d'action, en bas au centre (au-dessus du lecteur s'il est ouvert) : « Vinted : associée à Darty ·
 * Annuler u ». Un seul message à la fois : chaque nouveau retour remplace le précédent. Annoncé aux lecteurs d'écran.
 *   text ; action : libellé du lien (émet « act ») ; kbd : touche du lien ; tone : 'ok' | 'error' ; lifted : au-dessus du lecteur.
 * Clair : fond --tx, texte --bg, lien --acc-line. Sombre : fond --bg-muted, ombre --shadow-pop, texte --tx, lien --acc-ink.
 */
defineProps({
    text: { type: String, default: '' },
    action: { type: String, default: '' },
    kbd: { type: String, default: '' },
    tone: { type: String, default: 'ok' },
    lifted: { type: Boolean, default: false },
})
const emit = defineEmits(['act', 'close'])
</script>

<template>
    <div class="ub-live" role="status" aria-live="polite">
        <div v-if="text" class="ub" :class="[tone, lifted && 'lift']" data-ui-ok>
            <span class="ub-t">{{ text }}</span>
            <button v-if="action" type="button" class="ub-a" @click="emit('act')">{{ action }}<span v-if="kbd" class="ui-kbd">{{ kbd }}</span></button>
            <button type="button" class="ub-x" aria-label="Fermer le message" @click="emit('close')"><X :size="14" :stroke-width="2" /></button>
        </div>
    </div>
</template>

<style scoped>
.ub { position: fixed; left: calc(var(--side-w) + (100vw - var(--side-w)) / 2); bottom: 16px; z-index: 70; transform: translateX(-50%); display: flex; align-items: center; gap: 14px; max-width: min(720px, calc(100vw - var(--side-w) - 32px)); min-height: 40px; padding: 6px 6px 6px 16px; box-sizing: border-box; border-radius: 10px; background: var(--tx); color: var(--bg); box-shadow: var(--shadow-pop); font-family: var(--ui-font); font-size: 13px; }
.ub.lift { bottom: 68px; }
.ub-t { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ub.error .ub-t::before { content: ''; display: inline-block; width: 7px; height: 7px; margin-right: 8px; border-radius: 50%; background: var(--neg); vertical-align: 1px; }
.ub-a { display: inline-flex; align-items: center; gap: 6px; flex: none; height: 28px; padding: 0 6px; border: 0; border-radius: 6px; background: transparent; color: var(--acc-line); font: inherit; font-weight: 600; cursor: pointer; white-space: nowrap; }
.ub-a:hover { background: rgb(255 255 255 / 0.1); }
.ub-a .ui-kbd { border-color: transparent; background: rgb(255 255 255 / 0.16); color: inherit; }
.ub-x { flex: none; width: 28px; height: 28px; padding: 0; border: 0; border-radius: 6px; background: transparent; color: inherit; opacity: 0.7; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; }
.ub-x:hover { opacity: 1; background: rgb(255 255 255 / 0.1); }
:global(html.dark) .ub { background: var(--bg-muted); color: var(--tx); }
:global(html.dark) .ub-a { color: var(--acc-ink); }
:global(html.dark) .ub-a .ui-kbd { background: var(--bg-sub); border-color: var(--line-2); color: var(--tx-3); }
@media (max-width: 900px) {
    .ub { left: 12px; right: 12px; max-width: none; transform: none; bottom: 12px; }
    .ub.lift { bottom: 112px; }
}
</style>
