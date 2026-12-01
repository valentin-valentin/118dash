<script setup>
import { Check } from 'lucide-vue-next'

/**
 * Choix d'une couleur parmi celles enregistrées dans la base (pastilles .ui-sw de theme.css : companies, providers).
 */
const v = defineModel({ type: [String, null], default: null })
defineProps({ label: { type: String, default: 'Couleur' } })
const COLORS = ['slate', 'gray', 'zinc', 'red', 'orange', 'amber', 'yellow', 'lime', 'green', 'emerald', 'teal', 'cyan', 'sky', 'blue', 'indigo', 'violet', 'purple', 'fuchsia', 'pink', 'rose']
</script>

<template>
    <div class="kit-cs" role="radiogroup" :aria-label="label">
        <button v-for="c in COLORS" :key="c" type="button" role="radio" :aria-checked="v === c" :title="c" class="sw" :class="v === c && 'on'" @click="v = c">
            <i class="ui-sw" :class="`c-${c}`" /><Check v-if="v === c" class="ck" :size="11" :stroke-width="3" />
        </button>
    </div>
</template>

<style scoped>
.kit-cs { display: flex; flex-wrap: wrap; gap: 4px; padding: 3px 0; max-width: 300px; }
.sw { position: relative; display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; padding: 0; border: 0; border-radius: 6px; background: transparent; cursor: pointer; }
.sw:hover { background: var(--bg-muted); }
.sw.on { box-shadow: 0 0 0 1.5px var(--tx-2); }
.sw .ui-sw { width: 16px; height: 16px; margin: 0; border-radius: 4px; vertical-align: 0; }
.ck { position: absolute; color: #fff; }
</style>
