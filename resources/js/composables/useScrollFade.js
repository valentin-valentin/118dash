import { onBeforeUnmount, onMounted, ref } from 'vue'

/**
 * Défilement horizontal d'un tableau écrit à la main (même règle que kit/ModelTable) : `scrolled` dès que le tableau a
 * défilé (ombre de la colonne figée, .ui-table.pin.scrolled), `more` tant qu'il reste du contenu à droite (fondu
 * .ui-twrap.more). Gabarit : <div class="ui-twrap" :class="more && 'more'"><div ref="box" class="ui-tscroll"><table ref="table" …>
 */
export function useScrollFade() {
    const box = ref(null)
    const table = ref(null)
    const scrolled = ref(false)
    const more = ref(false)
    const onScroll = () => {
        const b = box.value
        if (!b) return
        scrolled.value = b.scrollLeft > 0
        more.value = b.scrollLeft + b.clientWidth < b.scrollWidth - 1
    }
    let ro = null
    onMounted(() => {
        box.value?.addEventListener('scroll', onScroll, { passive: true })
        ro = new ResizeObserver(onScroll)
        if (box.value) ro.observe(box.value)
        if (table.value) ro.observe(table.value)
        onScroll()
    })
    onBeforeUnmount(() => {
        box.value?.removeEventListener('scroll', onScroll)
        ro?.disconnect()
    })
    return { box, table, scrolled, more }
}
