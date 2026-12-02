// Contrôle des sommes du prototype : node check-sums.mjs (depuis ce dossier).
// Dans chaque vue et chaque fenêtre, lit les tableaux affichés et vérifie :
//   bloc 3 : somme des causes (sans le sous-total) = Mis en file, appels et perdus, par plateforme ;
//   Total = Notre serveur + Voxnode pour chaque compte (bloc 1, fenêtres) ;
//   Appels = décrochés + perdus + ni décrochés ni perdus (données de chaque vue, jour, semaine, demi-heure) ;
//   demi-heures = journée (vues Jour et Aujourd'hui).
import { chromium } from '/Users/vmb/sites/118dash/node_modules/playwright-core/index.mjs'
import { fileURLToPath } from 'node:url'
import path from 'node:path'
const DIR = path.dirname(fileURLToPath(import.meta.url))
const num = (t) => { const x = String(t ?? '').replace(/\s| /g, '').replace(',', '.').replace('−', '-'); return x === '' || x === '—' || isNaN(Number(x)) ? null : Number(x) }
const browser = await chromium.launch()
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
const errors = []
let checks = 0
const ok = (cond, msg) => { checks++; if (!cond) errors.push(msg) }
const near = (a, b, tol) => Math.abs(a - b) <= tol

// ── Données : Appels = décrochés + perdus + autres ; demi-heures = journée
await page.goto(`file://${DIR}/index.html`)
const D = await page.evaluate(() => window.DATA)
for (const [name, j] of Object.entries(D)) {
    if (!j?.fate) continue
    for (const p of ['server', 'voxnode', 'all']) {
        const F = j.fate[p]
        ok(F.calls === F.answered + F.lost + F.other, `${name} fate.${p} : appels ${F.calls} ≠ ${F.answered} + ${F.lost} + ${F.other}`)
        ok(F.lost === F.lostIntro + F.lostForcedWait + F.lostQueue + (F.lostUnknown ?? 0), `${name} fate.${p} : perdus ≠ somme des moments`)
    }
    for (const k of ['calls', 'answered', 'lost', 'queued', 'lostQueue', 'lostUnknown']) {
        ok(j.fate.all[k] === (j.fate.server[k] ?? 0) + (j.fate.voxnode[k] ?? 0), `${name} fate.all.${k} ≠ somme des plateformes`)
    }
    for (const d of j.days ?? []) {
        if (d.closed) continue
        for (const p of ['server', 'voxnode']) {
            const x = d[p]
            ok(x.calls === x.answered + x.lost + x.other, `${name} ${d.date} ${p} : appels ≠ décrochés + perdus + autres`)
        }
    }
    for (const w of j.weeksSummary ?? []) for (const p of ['server', 'voxnode']) {
        const x = w[p]
        ok(x.calls === x.answered + x.lost + x.other, `${name} semaine ${w.from} ${p} : appels ≠ décrochés + perdus + autres`)
    }
    // demi-heures = journée (une seule date)
    if (j.rows?.length === 1 && j.rows[0].days === 1) {
        for (const p of ['server', 'voxnode']) for (const k of ['calls', 'answered', 'queued', 'lostQueue', 'lostForced', 'lostUnknown']) {
            const sum = j.rows[0].cells.filter((c) => c.state === 'open').reduce((a, c) => a + (c[p][k] ?? 0), 0)
            ok(near(sum, j.fate[p][k] ?? 0, 0.5), `${name} ${p}.${k} : demi-heures ${sum} ≠ journée ${j.fate[p][k]}`)
        }
    }
    // chaque case : catégories = mis en file (arrondi à 0,1 par catégorie dans les moyennes)
    for (const r of j.rows ?? []) for (const c of r.cells) {
        if (c.state !== 'open') continue
        for (const p of ['server', 'voxnode']) {
            const qc = c[p].queueCauses
            if (!qc) continue
            const cats = Object.values(qc).filter((n) => n && typeof n === 'object')
            const tol = r.days > 1 ? 0.1 * cats.length : 0
            ok(near(cats.reduce((a, n) => a + n.calls, 0), c[p].queued, tol), `${name} ${r.label} ${c.slot} ${p} : causes ≠ mis en file`)
            ok(near(cats.reduce((a, n) => a + n.lost, 0), c[p].lostQueue, tol), `${name} ${r.label} ${c.slot} ${p} : perdus des causes ≠ perdus`)
        }
        for (const k of ['calls', 'queued', 'lostQueue']) ok(near(c.all[k], c.server[k] + c.voxnode[k], 0.15), `${name} ${r.label} ${c.slot} : all.${k} ≠ somme`)
    }
}

// ── Écran : bloc 3 et Total dans chaque vue et chaque fenêtre
async function tables(sel) {
    return page.evaluate((sel) => [...document.querySelectorAll(sel)].map((t) => ({
        head: [...t.querySelectorAll('thead tr:last-child th')].map((h) => h.innerText.replace(/\s+/g, ' ').trim()),
        grp: [...t.querySelectorAll('thead tr.grp th')].map((h) => [h.textContent.trim(), Number(h.getAttribute('colspan') ?? 1)]),
        rows: [...t.querySelectorAll('tbody tr')].map((r) => ({ cls: r.className, cells: [...r.querySelectorAll('td')].map((c) => (c.querySelector('.v') ?? c).textContent.trim()), indent: !!r.querySelector('td.in') })),
    })), sel)
}
function checkB3(t, where) {
    // colonnes : Première cause | (Appels Part Perdus) par plateforme
    const nP = (t.head.length - 1) / 3
    for (let i = 0; i < nP; i++) {
        const ci = 1 + i * 3
        const mis = t.rows[0]
        // sous-total hors somme quand ses sous-lignes sont affichées ; sinon il est la seule ligne de sa cause
        const hasIndent = t.rows.some((r) => r.indent)
        const cats = t.rows.slice(1).filter((r) => !r.indent && !(hasIndent && r.cls.includes('r-sub')))
        for (const [k, off] of [['appels', 0], ['perdus', 2]]) {
            const total = num(mis.cells[ci + off])
            const sum = cats.reduce((a, r) => a + (num(r.cells[ci + off]) ?? 0), 0)
            ok(total == null || near(sum, total, cats.length * 0.6), `${where} bloc 3, plateforme ${i + 1}, ${k} : causes ${sum} ≠ mis en file ${total}`)
        }
        const parts = cats.reduce((a, r) => a + (num((r.cells[ci + 1] ?? '').replace('%', '')) ?? 0), 0)
        ok(near(parts, 100, 0.6) || num(mis.cells[ci]) === 0, `${where} bloc 3, parts = ${parts.toFixed(1)} % ≠ 100 %`)
    }
}
function checkTotal(t, where, totalFirst) {
    const [tot, a, b] = totalFirst ? [t.rows[0], t.rows[1], t.rows[2]] : null
    if (!tot) return
}
const VIEWS = ['day', 'today', 'week', 'weeks4', 'closed']
for (const view of VIEWS) {
    await page.goto(`file://${DIR}/index.html?view=${view}`)
    // bloc 1 : Total = somme des deux lignes, colonnes de comptes
    const b1 = (await tables('section.ui-block:first-of-type table'))[0]
    if (b1 && b1.rows.length === 3) {
        for (const col of ['Appels', 'Décrochés', 'Dont jamais servis dans la journée', 'Avant la file', 'Moment inconnu']) {
            const i = b1.head.findIndex((h) => h === col)
            if (i <= 0) { errors.push(`${view} : colonne ${col} introuvable`); continue }
            const [T, S1, S2] = b1.rows.map((r) => num(r.cells[i]))
            ok(T === S1 + S2, `${view} bloc 1, ${col} : Total ${T} ≠ ${S1} + ${S2}`)
        }
        // « Appels » (perdus en attendant un agent) : 4e colonne de données
        const [T, S1, S2] = b1.rows.map((r) => num(r.cells[4]))
        ok(T === S1 + S2, `${view} bloc 1, perdus en attendant un agent : Total ${T} ≠ ${S1} + ${S2}`)
    }
    for (const t of await tables('section.ui-block table.b3')) checkB3(t, view)
    // fenêtres
    const opens = view === 'day' || view === 'today' ? ['slot:10:00', 'slot:11:30', 'calls'] : view === 'closed' ? [] : ['cell:' + (view === 'week' ? '2026-11-26' : '4') + '|14:30', 'calls']
    for (const o of opens) {
        await page.goto(`file://${DIR}/index.html?view=${view}&open=${o}`)
        for (const t of await tables('.dlg table.b3')) checkB3(t, `${view} fenêtre ${o}`)
        // tableaux Notre serveur | Voxnode | Total : Total = somme pour les comptes
        for (const t of await tables('.dlg table')) {
            if (t.head.slice(-3).join('|') !== 'Notre serveur|Voxnode|Total') continue
            const n = t.head.length
            for (const r of t.rows) {
                const [a, b, T] = r.cells.slice(n - 3).map(num)
                const label = r.cells[0]
                if (a == null || b == null || T == null || /attente|médiane|moyenne|plus longue|%/i.test(label) || r.cells.join(' ').includes(' min') || /s$/.test(r.cells[n - 3])) continue
                ok(near(T, a + b, 1), `${view} fenêtre ${o}, « ${label} » : Total ${T} ≠ ${a} + ${b}`)
            }
        }
    }
}
await browser.close()
console.log(`${checks} contrôles, ${errors.length} écart(s)`)
errors.forEach((e) => console.log(' ✗', e))
