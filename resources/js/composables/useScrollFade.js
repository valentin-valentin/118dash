import { onBeforeUnmount, ref, watch } from 'vue'

/**
 * Défilement horizontal d'un tableau écrit à la main (même règle que kit/ModelTable) : `scrolled` dès que le tableau a
 * défilé (ombre de la colonne figée, .ui-table.pin.scrolled), `more` tant qu'il reste du contenu à droite (fondu
 * .ui-twrap.more). Gabarit : <div class="ui-twrap" :class="more && 'more'"><div ref="box" class="ui-tscroll"><table ref="table" …>
 * Le tableau peut paraître après le montage (fenêtre ouverte plus tard, v-if) : l'écoute suit les éléments.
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
    const ro = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(onScroll) : null
    watch([box, table], ([b, t], [ob]) => {
        ob?.removeEventListener('scroll', onScroll)
        ro?.disconnect()
        b?.addEventListener('scroll', onScroll, { passive: true })
        if (b) ro?.observe(b)
        if (t) ro?.observe(t)
        onScroll()
    }, { flush: 'post' })
    onBeforeUnmount(() => {
        box.value?.removeEventListener('scroll', onScroll)
        ro?.disconnect()
    })
    return { box, table, scrolled, more }
}
