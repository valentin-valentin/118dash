#!/usr/bin/env node
/**
 * Captures d'une page refaite, pour la relecture au pixel près (à regarder en pleine résolution) :
 *
 *   npm run ui:shots -- --out <dossier> [--widths 1440,1280,390] [--themes clair,sombre] [--only <motif>] [--dialogs] <chemin> [<chemin>…]
 *
 * Pour chaque chemin × largeur × thème (x2) : page entière (<nom>-full.png) et chaque carte (<nom>-cardN.png).
 * Avec --dialogs : ouvre chaque élément marqué data-shot="<nom>" (bouton ; ou bloc + data-shot-click="<sélecteur Playwright>" de la ligne ou case à cliquer) et capture la fenêtre ouverte
 * en entier (<nom>-dlg-<nom>.png), dans une fenêtre de navigateur assez haute pour qu'elle ne soit pas coupée.
 * Un seul serveur (port libre), une seule connexion ; les vues tournent en parallèle (4 à la fois).
 * États : une page peut déclarer window.__uiStates (noms) et window.__uiSetState(nom) ; chaque état est capturé une fois, à la première largeur et au premier thème (-state-<nom>.png).
 * Attend que la page n'ait plus de squelette de chargement (.ui-sk) avant de capturer ; échoue sinon.
 * Les variables TELEPHONY_API_URL / TELEPHONY_API_TOKEN du shell sont transmises au serveur (API de test).
 */
import { execSync, spawn } from 'node:child_process'
import { mkdirSync, readdirSync, statSync, rmSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { chromium } from 'playwright-core'
import { createServer } from 'node:net'
// Port libre et utilisateur propres à ce lancement : plusieurs vérifications peuvent tourner en même temps
const freePort = () => new Promise((res) => { const s = createServer(); s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => res(p)) }) })

const args = process.argv.slice(2)
const opt = (k, d) => { const i = args.indexOf(`--${k}`); if (i < 0) return d; const v = args[i + 1]; args.splice(i, 2); return v }
const flag = (k) => { const i = args.indexOf(`--${k}`); if (i < 0) return false; args.splice(i, 1); return true }
const OUT = opt('out', 'storage/ui-shots')
const WIDTHS = opt('widths', '1440,1280,390').split(',').map(Number)
const THEMES = opt('themes', 'clair,sombre').split(',')
const ONLY = opt('only', '')
const DIALOGS = flag('dialogs')
const paths = args
if (!paths.length) { console.error('Usage : npm run ui:shots -- --out <dossier> [--widths …] [--themes …] [--dialogs] /chemin …'); process.exit(2) }

const PORT = Number(process.env.UI_PORT) || await freePort(), BASE = `http://127.0.0.1:${PORT}`, EMAIL = `ui-shots-${process.pid}@local`, PASSWORD = 'ui-shots-password'
const tinker = (code) => execSync(`php artisan tinker --execute=${JSON.stringify(code)}`, { stdio: 'pipe' })
tinker(`App\\Models\\User::where('email','${EMAIL}')->delete(); App\\Models\\User::forceCreate(['name'=>'Captures','email'=>'${EMAIL}','password'=>bcrypt('${PASSWORD}'),'email_verified_at'=>now()]);`)
const server = spawn('php', ['artisan', 'serve', `--port=${PORT}`, '--no-reload'], { env: { ...process.env, PHP_CLI_SERVER_WORKERS: '8' }, stdio: 'ignore', detached: true })
const stop = () => { try { process.kill(-server.pid) } catch { /* déjà arrêté */ } }
// Ménage automatique (02/12 : 368 000 captures, 54 Go, oubliées dans les dossiers temporaires) :
// dans un dossier temporaire ou storage/, les images de plus de 6 h des dossiers voisins de --out sont supprimées.
const outAbs = resolve(OUT)
if (/^(\/private)?\/tmp\/|\/storage\//.test(outAbs + '/')) {
    const old = Date.now() - 6 * 3600e3
    const sweep = (d, depth) => {
        let list = []
        try { list = readdirSync(d) } catch { return }
        for (const n of list) {
            const f = join(d, n)
            let st
            try { st = statSync(f) } catch { continue }
            if (st.isDirectory()) { if (depth < 4) sweep(f, depth + 1) } else if (/\.(png|jpe?g|webm)$/i.test(n) && st.mtimeMs < old) rmSync(f, { force: true })
        }
    }
    sweep(dirname(outAbs), 0)
}
mkdirSync(OUT, { recursive: true })

// Attend que le serveur réponde (au plus 20 s)
for (let i = 0; i < 40; i++) {
    try { const r = await fetch(`${BASE}/login`); if (r.ok) break } catch { /* pas encore prêt */ }
    await new Promise((r) => setTimeout(r, 500))
}

const name = (p, w, t) => `${(p.replace(/\W+/g, '-').replace(/^-|-$/g, '') || 'accueil')}-${w}-${t}`
const ready = async (page) => {
    await page.waitForLoadState('networkidle').catch(() => {})
    await page.waitForFunction(() => !document.querySelector('.ui-sk'), null, { timeout: 30000 })
    await page.evaluate(() => document.fonts.ready)
    await page.waitForTimeout(300)
}

let failed = 0
const browser = await chromium.launch()
try {
    // Connexion une seule fois ; l'état (cookies) est réutilisé par toutes les vues
    const login = await browser.newContext()
    const lp = await login.newPage()
    await lp.goto(`${BASE}/login`)
    await lp.fill('input[type=email]', EMAIL)
    await lp.fill('input[type=password]', PASSWORD)
    await Promise.all([lp.waitForURL((u) => !u.toString().includes('login'), { timeout: 30000 }), lp.click('button[type=submit]')])
    const storageState = await login.storageState()
    await login.close()

    const jobs = []
    for (const p of paths) for (const w of WIDTHS) for (const t of THEMES) if (!ONLY || name(p, w, t).includes(ONLY)) jobs.push({ p, w, t })

    // Capture pleine page : le pied collant d'un formulaire (sticky en bas, ou fixed dans un formulaire) resterait au bas de la
    // fenêtre du navigateur et recouvrirait des champs ; il est remis à sa place dans la page le temps de la capture, puis rétabli
    const fullShot = async (page, path) => {
        await page.evaluate(() => {
            for (const el of document.querySelectorAll('body *')) {
                const cs = getComputedStyle(el)
                const foot = (cs.position === 'sticky' && cs.top === 'auto' && cs.bottom !== 'auto') || (cs.position === 'fixed' && cs.bottom !== 'auto' && el.closest('form') && !el.closest('[role=dialog]'))
                if (!foot) continue
                el.dataset.shotPos = el.style.position
                el.style.position = 'static'
            }
        })
        try {
            await page.screenshot({ path, fullPage: true })
        } finally {
            await page.evaluate(() => document.querySelectorAll('[data-shot-pos]').forEach((el) => {
                el.style.position = el.dataset.shotPos
                delete el.dataset.shotPos
            })).catch(() => {})
        }
    }

    const run = async ({ p, w, t }) => {
        const n = name(p, w, t)
        const ctx = await browser.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2, storageState })
        await ctx.addInitScript((dark) => { try { dark ? localStorage.setItem('theme', 'dark') : localStorage.removeItem('theme') } catch { /* sans stockage */ } }, t === 'sombre')
        const page = await ctx.newPage()
        try {
            await page.goto(BASE + p)
            await ready(page)
            await fullShot(page, `${OUT}/${n}-full.png`)
            const cards = await page.$$('main .ui-card')
            for (let i = 0; i < cards.length; i++) await cards[i].screenshot({ path: `${OUT}/${n}-card${i}.png` })
            if (DIALOGS) {
                await page.setViewportSize({ width: w, height: 2400 })
                // data-shot="nom" sur le déclencheur, ou sur un bloc avec data-shot-click="<sélecteur Playwright>" de l'élément à cliquer dedans
                const shots = await page.$$eval('[data-shot]', (els) => els.map((e) => ({ k: e.dataset.shot, c: e.dataset.shotClick || '' })))
                for (const { k, c } of shots.filter((x, i, a) => a.findIndex((y) => y.k === x.k) === i)) {
                    // Une fenêtre qui ne s'ouvre pas est signalée, sans perdre les autres captures de la vue
                    try {
                        await page.click(c ? `[data-shot="${k}"] ${c}` : `[data-shot="${k}"] >> nth=0`, { timeout: 8000 })
                        const dlg = await page.waitForSelector('[role=dialog]', { timeout: 8000 })
                        await page.waitForFunction(() => !document.querySelector('[role=dialog] .ui-sk'), null, { timeout: 30000 }).catch(() => {})
                        await page.waitForTimeout(400)
                        await dlg.screenshot({ path: `${OUT}/${n}-dlg-${k}.png` })
                    } catch (e) {
                        failed++
                        console.log(`  ✗ ${n} : fenêtre « ${k} » : ${e.message.split('\n')[0]}`)
                    }
                    await page.keyboard.press('Escape')
                    await page.waitForSelector('[role=dialog]', { state: 'detached', timeout: 5000 }).catch(() => {})
                }
            }
            // États déclarés par la page : window.__uiStates (noms) et window.__uiSetState(nom) (promesse).
            // Chaque état part d'une page rechargée, puis est capturé en entier (<nom>-state-<état>.png).
            // États : une seule fois par adresse, à la première largeur et au premier thème (sinon des centaines d'images par passage)
            const states = w === WIDTHS[0] && t === THEMES[0] ? await page.evaluate(() => window.__uiStates || []) : []
            for (const st of states) {
                try {
                    await page.goto(BASE + p)
                    await ready(page)
                    await page.evaluate((x) => window.__uiSetState(x), st)
                    await page.waitForTimeout(600)
                    await fullShot(page, `${OUT}/${n}-state-${st}.png`)
                } catch (e) {
                    failed++
                    console.log(`  ✗ ${n} : état « ${st} » : ${e.message.split('\n')[0]}`)
                }
            }
            console.log(`  ✓ ${n}`)
        } catch (e) {
            failed++
            console.log(`  ✗ ${n} : ${e.message.split('\n')[0]}`)
        } finally {
            await ctx.close()
        }
    }
    // 4 vues à la fois
    const queue = [...jobs]
    await Promise.all(Array.from({ length: 4 }, async () => { while (queue.length) await run(queue.shift()) }))
} finally {
    await browser.close()
    stop()
    tinker(`App\\Models\\User::where('email','${EMAIL}')->delete();`)
}
console.log(failed ? `\n${failed} vue(s) en échec.` : `\nCaptures dans ${OUT}/ : à regarder en pleine résolution (découpes de 1 400 px au plus).`)
process.exit(failed ? 1 : 0)
