// Captures du prototype : node shots.mjs (depuis ce dossier). Playwright du projet.
import { chromium } from '/Users/vmb/sites/118dash/node_modules/playwright-core/index.mjs'
import { fileURLToPath } from 'node:url'
import path from 'node:path'
const DIR = path.dirname(fileURLToPath(import.meta.url))
const URL = `file://${DIR}/index.html`
const only = process.argv[2]
const VIEWS = ['day', 'today', 'week', 'weeks4', 'closed']
const shots = []
for (const w of [1440, 1280]) for (const theme of ['light', 'dark']) for (const view of VIEWS) shots.push({ name: `${view}-${w}-${theme}`, w, q: `view=${view}&theme=${theme}` })
shots.push({ name: 'day-390-light', w: 390, q: 'view=day&theme=light' })
shots.push({ name: 'day-voxnode-1440-light', w: 1440, q: 'view=day&theme=light&pf=voxnode' })
shots.push({ name: 'day-voxnode-1280-light', w: 1280, q: 'view=day&theme=light&pf=voxnode' })
shots.push({ name: 'weeks4-voxnode-1440-light', w: 1440, q: 'view=weeks4&theme=light&pf=voxnode' })
shots.push({ name: 'week-voxnode-1280-light', w: 1280, q: 'view=week&theme=light&pf=voxnode' })
shots.push({ name: 'dlg-slot-1440-light', w: 1440, q: 'view=day&theme=light&open=slot:14:30', dlg: true })
shots.push({ name: 'dlg-slot-1440-dark', w: 1440, q: 'view=day&theme=dark&open=slot:14:30', dlg: true })
shots.push({ name: 'dlg-cell-1440-light', w: 1440, q: 'view=weeks4&theme=light&open=cell:1|12:00', dlg: true })
shots.push({ name: 'dlg-calls-1440-light', w: 1440, q: 'view=day&theme=light&open=calls', dlg: true })
shots.push({ name: 'dlg-calls-today-1280-light', w: 1280, q: 'view=today&theme=light&open=calls', dlg: true })
shots.push({ name: 'dlg-examples-1440-light', w: 1440, q: 'view=day&theme=light&open=examples', dlg: true })
shots.push({ name: 'dlg-slot-390-light', w: 390, q: 'view=day&theme=light&open=slot:14:30', dlg: true })
for (const g of ['worst', 'shortMin']) shots.push({ name: `week-grid-${g}-1440-light`, w: 1440, q: `view=week&theme=light&grid=${g}` })
shots.push({ name: 'week-color-quality-1440-light', w: 1440, q: 'view=week&theme=light&color=quality' })
const browser = await chromium.launch()
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
const errors = []
page.on('pageerror', (e) => errors.push(e.message))
for (const s of shots.filter((x) => !only || x.name.includes(only))) {
    await page.setViewportSize({ width: s.w, height: s.dlg ? 1000 : 900 })
    await page.goto(`${URL}?${s.q}`)
    await page.waitForTimeout(250)
    if (s.dlg && !s.name.includes('examples')) await page.addStyleTag({ content: '.dlg-b{max-height:none!important}.overlay{position:absolute;min-height:100%;bottom:auto}' })
    const m = await page.evaluate(() => {
        const r = { pageW: document.documentElement.scrollWidth, vw: innerWidth, blocks: [], over: [] }
        document.querySelectorAll('section.ui-block').forEach((b) => {
            const card = b.querySelector('.ui-card'); const t = card?.querySelector('table')
            r.blocks.push(`${b.querySelector('h2').textContent}: carte ${Math.round(card?.getBoundingClientRect().width ?? 0)} / tableau ${Math.round(t?.scrollWidth ?? 0)}`)
        })
        document.querySelectorAll('.ui-card, .dlg .box, .dlg-b').forEach((c) => { if (c.scrollWidth > c.clientWidth + 1) r.over.push(`${c.closest('section')?.querySelector('h2')?.textContent ?? c.className}: ${c.scrollWidth} > ${c.clientWidth}`) })
        return r
    })
    await page.screenshot({ path: `${DIR}/shots/${s.name}.png`, fullPage: !s.name.includes('examples') })
    console.log(s.name, `page ${m.pageW}/${m.vw}`, m.over.length ? `DÉBORDE ${m.over.join(' ; ')}` : 'sans débordement', '\n   ', m.blocks.join(' | '), errors.splice(0).join(' | '))
}
await browser.close()
