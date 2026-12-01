<script setup>
import { computed } from 'vue'
import { LoaderCircle, Pause, Play, RotateCcw, RotateCw, X } from 'lucide-vue-next'
import { RATES, close, play, player, seek, setRate, skip, toggle } from '@/composables/useAudioPlayer'

/**
 * Lecteur d'enregistrement fixé en bas de l'écran (56 px ; deux rangées au téléphone), au-dessus des fenêtres ouvertes.
 * Lit l'état de composables/useAudioPlayer (un seul son dans la page). Slot « actions » : boutons propres à la page (ex. « Fiche »).
 * Gauche : lecture / pause, titre et sous-titre de l'enregistrement ; centre : −10 s, position, +10 s, temps ;
 * droite : l'autre partie (si elle existe), vitesse, actions, fermer.
 */
const clock = (s) => {
    const t = Math.max(0, Math.floor(s || 0))
    const h = Math.floor(t / 3600)
    const m = Math.floor((t % 3600) / 60)
    const r = String(t % 60).padStart(2, '0')
    return h ? `${h}:${String(m).padStart(2, '0')}:${r}` : `${m}:${r}`
}
const pct = computed(() => (player.duration ? (player.current / player.duration) * 100 : 0))
// step : saut des boutons reculer / avancer (10 s par défaut) ; marker : seconde repérée sur la barre (ex. le nom dit par le client)
const props = defineProps({ step: { type: Number, default: 10 }, marker: { type: Number, default: null } })
const markerPct = computed(() => (props.marker != null && player.duration ? Math.min(100, (props.marker / player.duration) * 100) : null))
</script>

<template>
    <div v-if="player.item" class="abar" role="region" aria-label="Lecteur d'enregistrement" data-player>
        <div class="ab-l">
            <button type="button" class="ab-play" :aria-label="player.playing ? 'Pause' : 'Lecture'" @click="toggle">
                <LoaderCircle v-if="player.loading && !player.error" :size="16" :stroke-width="2.2" class="spin" />
                <Pause v-else-if="player.playing" :size="16" :stroke-width="2.2" />
                <Play v-else :size="16" :stroke-width="2.2" />
            </button>
            <div class="ab-t">
                <div class="ab-ti">{{ player.item.title }}</div>
                <div class="ab-su" :class="player.error && 'ui-neg'">{{ player.error || (player.ended ? `${player.item.sub} · fin de l'enregistrement` : player.item.sub) }}</div>
            </div>
        </div>
        <div class="ab-c">
            <button type="button" class="ab-i" :aria-label="`Reculer de ${step} secondes`" :title="step === 10 ? 'Reculer de 10 s (Maj + ←)' : `Reculer de ${step} s (←)`" @click="skip(-step)"><RotateCcw :size="15" :stroke-width="2" /><span class="ab-sn">{{ step }}</span></button>
            <span class="ab-tm">{{ clock(player.current) }}</span>
            <span v-if="marker != null" class="ab-posw">
                <input class="ab-pos" type="range" min="0" :max="player.duration || 0" step="0.1" :value="player.current" :style="{ '--p': `${pct}%` }" aria-label="Position" @input="seek(Number($event.target.value))" />
                <i v-if="markerPct != null" class="ab-mk" :style="{ left: `${markerPct}%` }" title="Le nom" />
            </span>
            <input v-else class="ab-pos" type="range" min="0" :max="player.duration || 0" step="0.1" :value="player.current" :style="{ '--p': `${pct}%` }" aria-label="Position" @input="seek(Number($event.target.value))" />
            <span class="ab-tm">{{ clock(player.duration) }}</span>
            <button type="button" class="ab-i" :aria-label="`Avancer de ${step} secondes`" :title="step === 10 ? 'Avancer de 10 s (Maj + →)' : `Avancer de ${step} s (→)`" @click="skip(step)"><span class="ab-sn">{{ step }}</span><RotateCw :size="15" :stroke-width="2" /></button>
        </div>
        <div class="ab-r">
            <button v-if="player.item.alt" type="button" class="ui-btn" @click="play(player.item.alt.item)">{{ player.item.alt.label }}</button>
            <div class="ui-seg ab-rate" role="group" aria-label="Vitesse">
                <button v-for="r in RATES" :key="r" type="button" :class="player.rate === r && 'on'" @click="setRate(r)">{{ String(r).replace('.', ',') }}×</button>
            </div>
            <button type="button" class="ui-btn ab-rate1" aria-label="Vitesse" @click="setRate(RATES[(RATES.indexOf(player.rate) + 1) % RATES.length])">{{ String(player.rate).replace('.', ',') }}×</button>
            <slot name="actions" />
            <button type="button" class="ui-btn icon" aria-label="Fermer le lecteur" @click="close"><X :size="15" :stroke-width="2" /></button>
        </div>
    </div>
    <!-- Place réservée sous la page : la barre ne cache ni les dernières lignes ni la pagination -->
    <div v-if="player.item" class="ab-space" aria-hidden="true" />
</template>

<style scoped>
/* Bords au retrait de la page (32 px, 24 px sous 1 320) : la croix finit au bord du contenu (D16 de Marques) */
.abar { position: fixed; left: var(--side-w); right: 0; bottom: 0; z-index: 60; display: flex; align-items: center; gap: 20px; height: 56px; padding: 0 32px; box-sizing: border-box; background: var(--bg); border-top: 1px solid var(--line-2); box-shadow: 0 -6px 18px -10px rgba(0, 0, 0, 0.18); color: var(--tx); font-family: var(--ui-font); font-size: 13px; }
.ab-space { height: 56px; }
.ab-l { display: flex; align-items: center; gap: 12px; min-width: 0; flex: 0 1 300px; }
/* Bouton principal : 30 px comme les autres commandes de la barre (P8) ; texte du bouton principal du thème (--bg en sombre) */
.ab-play { flex: none; width: 30px; height: 30px; border: 0; border-radius: 50%; background: var(--acc); color: #fff; display: inline-flex; align-items: center; justify-content: center; }
.ab-play:hover { background: var(--acc-ink); }
html.dark .ab-play { color: var(--bg); }
.ab-t { min-width: 0; }
.ab-ti { font-weight: 500; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ab-su { font-size: 12px; color: var(--tx-3); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ab-c { flex: 1 1 auto; display: flex; align-items: center; gap: 10px; min-width: 0; }
.ab-tm { flex: none; min-width: 34px; font-size: 12px; color: var(--tx-3); font-variant-numeric: tabular-nums; text-align: center; }
.ab-i { flex: none; min-width: 28px; height: 28px; gap: 2px; padding: 0 3px; border: 0; border-radius: 6px; background: transparent; color: var(--tx-2); display: inline-flex; align-items: center; justify-content: center; }
.ab-i:hover { background: var(--bg-muted); color: var(--tx); }
/* Pas du saut écrit à côté de la flèche : reculer et avancer ne se confondent pas (D16) */
.ab-sn { font-size: 11px; font-variant-numeric: tabular-nums; color: var(--tx-3); }
.ab-pos { flex: 1; min-width: 60px; height: 4px; margin: 0; appearance: none; border-radius: 2px; background: linear-gradient(to right, var(--acc) var(--p), var(--line-2) var(--p)); cursor: pointer; }
.ab-pos::-webkit-slider-thumb { appearance: none; width: 12px; height: 12px; border-radius: 50%; background: var(--acc); }
.ab-pos::-moz-range-thumb { width: 12px; height: 12px; border: 0; border-radius: 50%; background: var(--acc); }
.ab-posw { position: relative; flex: 1; min-width: 60px; display: flex; align-items: center; }
.ab-posw .ab-pos { width: 100%; }
/* Repère (ex. le nom dit par le client) : trait neutre au-dessus de la piste, jamais sous le curseur ; --warn est réservé aux
   avertissements (D8 de Marques) */
.ab-mk { position: absolute; top: 50%; width: 2px; height: 6px; margin: -13px 0 0 -1px; border-radius: 1px; background: var(--tx-2); pointer-events: none; }
.ab-r { flex: none; display: flex; align-items: center; gap: 8px; }
.ab-rate button { padding: 0 8px; font-variant-numeric: tabular-nums; }
.ab-rate1 { display: none; font-variant-numeric: tabular-nums; }
.spin { animation: spin 1s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }
@media (max-width: 1320px) {
    .abar { padding: 0 24px; }
}
@media (max-width: 900px) {
    .abar { left: 0; flex-wrap: wrap; height: auto; min-height: 96px; gap: 6px 10px; padding: 8px 12px; }
    .ab-space { height: 104px; }
    .ab-l { flex: 1 1 0; }
    .ab-c { order: 3; flex-basis: 100%; }
    .ab-rate { display: none; }
    .ab-rate1 { display: inline-flex; }
}
</style>
