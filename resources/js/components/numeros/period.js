// Libellé de la période comparée (sous-titre des synthèses), comme le Dashboard : « vs lundi 24 novembre »,
// « vs semaine du 17 novembre », « vs octobre, à jour égal » (mois en cours) ou « vs octobre ».
import { computed } from 'vue'
import { longDay, monthName } from '@/lib/numeros'

const pad = (n) => String(n).padStart(2, '0')
const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
function monday(w) {
    const [y, n] = w.split('-W').map(Number)
    const jan4 = new Date(y, 0, 4, 12)
    const d = new Date(jan4)
    d.setDate(jan4.getDate() - ((jan4.getDay() + 6) % 7) + (n - 1) * 7)
    return d
}

export function useCmpLabel(f) {
    return computed(() => {
        if (f.period === 'day') {
            const d = new Date(`${f.date}T12:00:00`)
            d.setDate(d.getDate() - 7)
            return `vs ${longDay(ymd(d))}`
        }
        if (f.period === 'week') {
            const m = monday(f.week)
            m.setDate(m.getDate() - 7)
            return `vs semaine du ${longDay(ymd(m)).replace(/^\S+ /, '')}`
        }
        const [y, mo] = f.month.split('-').map(Number)
        const prev = `${mo === 1 ? y - 1 : y}-${pad(mo === 1 ? 12 : mo - 1)}`
        const cur = new Date()
        const running = cur.getFullYear() === y && cur.getMonth() + 1 === mo
        return `vs ${monthName(prev)}${running ? ', à jour égal' : ''}`
    })
}
