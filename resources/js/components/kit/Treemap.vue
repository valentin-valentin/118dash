<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

/**
 * Mosaïque (treemap) : la surface de chaque case est proportionnelle à sa valeur.
 *   items : [{ key, label, value, bg, ink, lines: [texte…], tip: [[libellé, valeur]…], href }], triés ou non ;
 *   href : la case est un vrai lien (⌘-clic : nouvel onglet), curseur main
 */
const props = defineProps({
    items: { type: Array, required: true },
    height: { type: Number, default: 340 },
})

const box = ref(null)
const width = ref(800)
let ro
onMounted(() => {
    ro = new ResizeObserver(([e]) => (width.value = Math.max(100, e.contentRect.width)))
    ro.observe(box.value)
})
onBeforeUnmount(() => ro?.disconnect())

// Algorithme « squarified » (Bruls, Huizing, van Wijk) : des cases aussi carrées que possible
function squarify(values, x, y, w, h) {
    const out = []
    const total = values.reduce((a, v) => a + v.value, 0)
    if (!total) return out
    const scale = (w * h) / total
    let items = values.map((v) => ({ ...v, area: v.value * scale }))
    let rect = { x, y, w, h }
    const worst = (row, side) => {
        const s = row.reduce((a, r) => a + r.area, 0)
        const mx = Math.max(...row.map((r) => r.area))
        const mn = Math.min(...row.map((r) => r.area))
        return Math.max((side * side * mx) / (s * s), (s * s) / (side * side * mn))
    }
    const layout = (row) => {
        const s = row.reduce((a, r) => a + r.area, 0)
        if (rect.w >= rect.h) {
            const cw = s / rect.h
            let cy = rect.y
            row.forEach((r) => {
                const ch = r.area / cw
                out.push({ ...r, x: rect.x, y: cy, w: cw, h: ch })
                cy += ch
            })
            rect = { x: rect.x + cw, y: rect.y, w: rect.w - cw, h: rect.h }
        } else {
            const ch = s / rect.w
            let cx = rect.x
            row.forEach((r) => {
                const cw = r.area / ch
                out.push({ ...r, x: cx, y: rect.y, w: cw, h: ch })
                cx += cw
            })
            rect = { x: rect.x, y: rect.y + ch, w: rect.w, h: rect.h - ch }
        }
    }
    let row = []
    while (items.length) {
        const side = Math.min(rect.w, rect.h)
        const next = items[0]
        if (!row.length || worst([...row, next], side) <= worst(row, side)) {
            row.push(next)
            items = items.slice(1)
        } else {
            layout(row)
            row = []
        }
    }
    if (row.length) layout(row)
    return out
}

const cells = computed(() => {
    const sorted = [...props.items].filter((i) => i.value > 0).sort((a, b) => b.value - a.value)
    return squarify(sorted, 0, 0, width.value, props.height).map((c) => ({
        ...c,
        big: c.w > 96 && c.h > 46,
        wide: c.w > 140 && c.h > 62,
        // Le nom n'est écrit que s'il tient : sur deux lignes dans une case haute (sans couper un mot), sinon sur une ligne
        two: c.h >= 48,
        mid: c.h > 26 && c.w - 16 >= (c.h >= 48 ? Math.max(...String(c.label).split(/\s+/).map((w) => w.length)) : String(c.label).length) * 8,
    }))
})

// La bulle suit la souris, en position fixe : elle n'est jamais coupée par le cadre de la mosaïque.
// Près du bord droit ou du bas de la fenêtre, elle passe de l'autre côté du pointeur.
const hover = ref(null)
const tipPos = ref({ x: 0, y: 0, left: false, up: false })
function move(e, c) {
    hover.value = c
    tipPos.value = { x: e.clientX, y: e.clientY, left: e.clientX > window.innerWidth - 260, up: e.clientY > window.innerHeight - 190 }
}
</script>

<template>
    <div ref="box" class="tm" :style="{ height: `${height}px` }" @mouseleave="hover = null">
        <component
            :is="c.href ? 'a' : 'div'"
            v-for="c in cells"
            :key="c.key"
            :href="c.href || undefined"
            class="cell"
            :class="c.href && 'lnk'"
            :style="{ left: `${c.x}px`, top: `${c.y}px`, width: `${c.w}px`, height: `${c.h}px`, background: c.bg, color: c.ink }"
            @mousemove="move($event, c)"
        >
            <template v-if="c.mid">
                <span class="name" :class="!c.two && 'one'">{{ c.label }}</span>
                <template v-if="c.big"><span v-for="(l, i) in c.lines.slice(0, c.wide ? 2 : 1)" :key="i" class="line">{{ l }}</span></template>
            </template>
        </component>
        <div v-if="hover" class="tip" :class="[tipPos.left && 'l', tipPos.up && 'u']" :style="{ left: `${tipPos.x}px`, top: `${tipPos.y}px` }">
            <div class="t-name">{{ hover.label }}</div>
            <div v-for="(t, i) in hover.tip" :key="i" class="t-row"><span>{{ t[0] }}</span><b>{{ t[1] }}</b></div>
        </div>
    </div>
</template>

<style scoped>
.tm { position: relative; border-radius: 8px; overflow: hidden; }
/* Filet intérieur léger sur chaque case : le palier le plus clair (1,15:1 contre le fond en clair, 1,19:1 en sombre) reste
   distinct du fond de la carte (P7), comme les pastilles de la légende */
.cell { position: absolute; box-sizing: border-box; padding: 7px 8px; border: 1px solid var(--bg); border-radius: 4px; box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--tx) 9%, transparent); display: flex; flex-direction: column; gap: 1px; overflow: hidden; cursor: default; transition: filter 0.1s; }
.cell:hover { filter: brightness(0.96); }
.cell.lnk { cursor: pointer; text-decoration: none; }
.cell.lnk:hover { filter: brightness(0.9); }
.name { font-size: 12px; font-weight: 600; line-height: 15px; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; }
.name.one { -webkit-line-clamp: 1; }
.line { font-size: 11.5px; line-height: 15px; opacity: 0.85; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.tip { position: fixed; z-index: 40; --tx-x: 14px; --tx-y: 14px; transform: translate(var(--tx-x), var(--tx-y)); min-width: 200px; padding: 9px 11px; border-radius: 8px; background: var(--bg); color: var(--tx); box-shadow: var(--shadow-pop); pointer-events: none; font-size: 12px; white-space: nowrap; }
.tip.l { --tx-x: calc(-100% - 14px); }
.tip.u { --tx-y: calc(-100% - 14px); }
.t-name { font-weight: 600; margin-bottom: 4px; }
.t-row { display: flex; justify-content: space-between; gap: 18px; line-height: 20px; }
.t-row span { color: var(--tx-3); }
.t-row b { font-weight: 500; }
</style>
