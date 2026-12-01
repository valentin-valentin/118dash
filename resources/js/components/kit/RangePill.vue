<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { ChevronDown, X } from 'lucide-vue-next'

/**
 * Filtre « plage de nombres » au même aspect qu'une pastille de FilterPills : « Durée » inactive (bord pointillé) ;
 * active : « Durée | 10 s et plus », « de 30 à 120 s », « 120 s au plus », et une croix pour l'effacer.
 * v-model:min et v-model:max : chaînes ('' = sans borne). unit : suffixe affiché (« s »).
 * time : valeurs en secondes, écrites et saisies en m:ss comme les durées des pages (« 5:00 et plus ») ; un nombre seul
 * reste lu en secondes (« 300 »). Nombres : séparateur des milliers (« 100 000 s »).
 */
const min = defineModel('min', { type: String, default: '' })
const max = defineModel('max', { type: String, default: '' })
const props = defineProps({ label: { type: String, required: true }, unit: { type: String, default: '' }, time: { type: Boolean, default: false } })

const open = ref(false)
const pad = (n) => String(n).padStart(2, '0')
// m:ss (h:mm:ss au-delà d'une heure) ; nombre : espace insécable des milliers
const show = (v) => {
    if (v === '' || v == null) return ''
    const n = Number(v)
    if (!props.time) return n.toLocaleString('fr-FR').replace(/\u202f/g, '\u00a0')
    const h = Math.floor(n / 3600)
    return h ? `${h}:${pad(Math.floor((n % 3600) / 60))}:${pad(n % 60)}` : `${Math.floor(n / 60)}:${pad(n % 60)}`
}
const a = ref(show(min.value))
const b = ref(show(max.value))
const u = computed(() => (props.unit && !props.time ? `\u00a0${props.unit}` : ''))
const summary = computed(() => {
    if (min.value && max.value) return `de ${show(min.value)} à ${show(max.value)}${u.value}`
    if (min.value) return `${show(min.value)}${u.value} et plus`
    if (max.value) return `${show(max.value)}${u.value} au plus`
    return ''
})
function toggleOpen() {
    open.value = !open.value
    a.value = show(min.value)
    b.value = show(max.value)
}
// Saisie : « 5:00 » ou « 1:05:00 » (time), sinon les chiffres seuls (« 300 », « 100 000 »)
const clean = (v) => {
    const t = String(v ?? '').trim()
    if (props.time && t.includes(':')) {
        const p = t.split(':').map((x) => Number(x.replace(/\D/g, '') || 0))
        return String(p.reduce((acc, x) => acc * 60 + x, 0))
    }
    return t.replace(/\D/g, '')
}
function apply() {
    min.value = clean(a.value)
    max.value = clean(b.value)
    open.value = false
}
const clear = () => ((min.value = ''), (max.value = ''))
const onDoc = (e) => !e.target.closest('[data-rpop]') && (open.value = false)
onMounted(() => document.addEventListener('mousedown', onDoc))
onBeforeUnmount(() => document.removeEventListener('mousedown', onDoc))
</script>

<template>
    <div class="pill" :class="summary && 'act'" data-rpop>
        <button type="button" class="pb" :aria-expanded="open" @click="toggleOpen">
            <span class="pl">{{ label }}</span>
            <template v-if="summary"><span class="psep" /><span class="pv">{{ summary }}</span></template>
            <ChevronDown v-else :size="13" :stroke-width="2" class="chev" />
        </button>
        <button v-if="summary" type="button" class="px" :aria-label="`Effacer le filtre ${label}`" @click="clear"><X :size="12" :stroke-width="2.2" /></button>
        <form v-if="open" class="ui-pop rp" @submit.prevent="apply" @keydown.esc="open = false">
            <label class="rl"><span class="rk">De</span><input v-model="a" class="ui-input rq" :inputmode="time ? 'text' : 'numeric'" :placeholder="time ? '0:00' : '0'" aria-label="Au moins" /><span>{{ time ? '' : unit }}</span></label>
            <label class="rl"><span class="rk">à</span><input v-model="b" class="ui-input rq" :inputmode="time ? 'text' : 'numeric'" placeholder="sans limite" aria-label="Au plus" /><span>{{ time ? '' : unit }}</span></label>
            <button type="submit" class="ui-btn rok">Appliquer</button>
        </form>
    </div>
</template>

<style scoped>
.pill { position: relative; flex: none; display: inline-flex; align-items: center; height: 30px; box-sizing: border-box; border: 1px dashed var(--line-3); border-radius: 15px; background: var(--bg); white-space: nowrap; font-size: 13px; }
.pill:hover { background: var(--bg-hover); border-color: var(--tx-4); }
.pill.act { border-style: solid; border-color: var(--line-2); box-shadow: var(--shadow-1); }
.pb { display: inline-flex; align-items: center; gap: 6px; height: 100%; padding: 0 12px; border: 0; border-radius: 15px; background: transparent; color: var(--tx-2); font-weight: 500; }
.pill.act .pb { padding-right: 4px; }
.psep { width: 1px; height: 13px; background: var(--line-2); }
.pv { color: var(--acc); }
.chev { color: var(--tx-3); margin-right: -3px; }
.px { width: 26px; height: 100%; padding: 0; border: 0; border-radius: 0 15px 15px 0; background: transparent; color: var(--tx-3); display: inline-flex; align-items: center; justify-content: center; }
.px:hover { color: var(--tx); }
.rp { gap: 8px; padding: 10px; width: 230px; }
.rl { display: flex; align-items: center; gap: 8px; color: var(--tx-3); }
.rk { width: 20px; }
.rq { flex: 1; min-width: 0; width: auto; }
.rl span:last-child { width: 10px; }
.rok { justify-content: center; }
@media (max-width: 900px) {
    .ui-pop { position: fixed; top: auto; left: 14px; right: 14px; width: auto; max-width: none; margin-top: 6px; }
}
</style>
