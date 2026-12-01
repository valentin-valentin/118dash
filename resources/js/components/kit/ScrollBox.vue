<script setup>
/**
 * Cadre d'un tableau écrit à la main qui peut défiler en largeur (téléphone) : le même fondu sur le bord droit que ModelTable,
 * tant qu'il reste du contenu à faire défiler. Contenu : la <table> (slot par défaut).
 */
import { onBeforeUnmount, onMounted, ref } from 'vue'

const box = ref(null)
const more = ref(false)
const onScroll = () => {
    const b = box.value
    if (b) more.value = b.scrollLeft + b.clientWidth < b.scrollWidth - 1
}
let ro = null
onMounted(() => {
    box.value?.addEventListener('scroll', onScroll, { passive: true })
    ro = new ResizeObserver(onScroll)
    if (box.value) {
        ro.observe(box.value)
        for (const c of box.value.children) ro.observe(c)
    }
    onScroll()
})
onBeforeUnmount(() => {
    box.value?.removeEventListener('scroll', onScroll)
    ro?.disconnect()
})
</script>

<template>
    <div class="ui-twrap" :class="more && 'more'">
        <div ref="box" class="ui-tscroll"><slot /></div>
    </div>
</template>
