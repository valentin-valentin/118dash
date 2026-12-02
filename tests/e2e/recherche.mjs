#!/usr/bin/env node
/**
 * Recherche globale (palette ⌘K de la barre du haut) : de bout en bout, dans un vrai navigateur, sur la base de dev.
 *
 *   node tests/e2e/recherche.mjs
 *
 * Tape un identifiant d'appel, un numéro du parc, un numéro d'appelant (inscrit sur la liste noire), une marque, un agent
 * et un nom de page ; vérifie les résultats, l'ouverture de la bonne page, le clavier et les récents ; mesure le temps de
 * réponse du serveur et le temps entre la dernière touche et l'affichage. Lecture seule (aucune écriture en base, sauf
 * l'utilisateur temporaire du test, supprimé à la fin). Valeurs : base de dev du 01/12/2026.
 * Lance son propre serveur (port libre) ; le serveur Vite (npm run dev) doit tourner.
 */
import { execSync, spawn } from 'node:child_process'
import { createServer } from 'node:net'
import { chromium } from 'playwright-core'

const freePort = () => new Promise((res) => { const s = createServer(); s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => res(p)) }) })
const PORT = await freePort(), BASE = `http://127.0.0.1:${PORT}`, EMAIL = `e2e-recherche-${process.pid}@local`, PASSWORD = 'e2e-recherche-password'
const tinker = (code) => execSync(`php artisan tinker --execute=${JSON.stringify(code)}`, { stdio: 'pipe' })
tinker(`App\\Models\\User::where('email','${EMAIL}')->delete(); App\\Models\\User::forceCreate(['name'=>'Test recherche','email'=>'${EMAIL}','password'=>bcrypt('${PASSWORD}'),'email_verified_at'=>now()]);`)
const server = spawn('php', ['artisan', 'serve', `--port=${PORT}`, '--no-reload'], { env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4' }, stdio: 'ignore', detached: true })
const stop = () => { try { process.kill(-server.pid) } catch { /* déjà arrêté */ } }
for (let i = 0; i < 40; i++) {
    try { if ((await fetch(`${BASE}/login`)).ok) break } catch { /* pas encore prêt */ }
    await new Promise((r) => setTimeout(r, 500))
}

let failed = 0
const ok = (cond, msg) => { console.log(`  ${cond ? '✓' : '✗'} ${msg}`); if (!cond) failed++ }
const timings = []
const browser = await chromium.launch()
try {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } })
    const page = await ctx.newPage()
    const errors = []
    page.on('pageerror', (e) => errors.push(e.message))
    await page.goto(`${BASE}/login`)
    await page.fill('input[type=email]', EMAIL)
    await page.fill('input[type=password]', PASSWORD)
    await Promise.all([page.waitForURL((u) => !u.toString().includes('login')), page.click('button[type=submit]')])

    const box = page.locator('input[role=combobox]')
    const options = page.locator('#sp-list [role=option]')
    const option = (text) => page.locator('#sp-list [role=option]', { hasText: text }).first()
    // Ouvre la palette (Ctrl+K), tape la saisie, attend la réponse ; renvoie le temps entre la dernière touche et l'affichage
    async function search(text, expect) {
        // Ctrl+K ouvre la palette (et la referme si elle l'est déjà : seulement si le champ n'a pas le focus)
        if (!(await box.evaluate((el) => el === document.activeElement).catch(() => false))) await page.keyboard.press('Control+k')
        await box.waitFor({ state: 'visible' })
        await box.fill('')
        const t0 = Date.now()
        await box.pressSequentially(text, { delay: 30 })
        const typed = Date.now()
        await option(expect).waitFor({ timeout: 5000 })
        const ms = Date.now() - typed
        timings.push([text, ms, typed - t0])
        return ms
    }
    async function open(text, expect, urlPart, how = 'click') {
        if (how === 'enter') await page.keyboard.press('Enter')
        else await option(expect).click()
        await page.waitForURL((u) => u.toString().includes(urlPart), { timeout: 10000 }).then(() => ok(true, `« ${text} » → ${urlPart}`), () => ok(false, `« ${text} » → ${urlPart} (adresse : ${page.url()})`))
        await page.waitForLoadState('networkidle').catch(() => {})
    }

    await page.goto(`${BASE}/dashboard`)
    await page.waitForLoadState('networkidle').catch(() => {})

    // ─── Ouverture, palette vide, accessibilité ─────────────────────────────
    console.log('Palette')
    await page.keyboard.press('Control+k')
    ok(await box.evaluate((el) => el === document.activeElement), 'Ctrl+K donne le focus au champ')
    ok((await box.getAttribute('aria-expanded')) === 'true', 'aria-expanded = true')
    ok(await page.locator('#sp-list[role=listbox]').isVisible(), 'liste role=listbox visible')
    ok(await option('Soldes').isVisible() && await option('Routage').isVisible(), 'champ vide : raccourcis vers les vues')
    await page.keyboard.press('ArrowDown')
    const act = await box.getAttribute('aria-activedescendant')
    ok(act === 'sp-o-0' && (await page.locator(`#${act}`).getAttribute('aria-selected')) === 'true', `champ vide : aucune ligne active, puis ↓ : aria-activedescendant = ${act}`)
    await page.keyboard.press('Escape')
    ok(!(await page.locator('#sp-list').isVisible()), 'Échap ferme')
    await page.keyboard.press('Control+k')
    await page.keyboard.press('Control+k')
    ok((await box.getAttribute('aria-expanded')) === 'false' && !(await box.evaluate((el) => el === document.activeElement)), 'Ctrl+K de nouveau referme')

    // ─── 1. Identifiant d'appel (et le même nombre comme numéro) ────────────
    console.log('Identifiant d\'appel')
    await search('1808095', 'Appel n° 1808095')
    ok(!(await option('Appels dont le numéro contient').count()), 'pas de lien « contient » : la page Appels lit 1 à 8 chiffres comme un identifiant')
    ok((await options.first().textContent()).includes('Appel n° 1808095'), 'l\'appel en premier')
    await open('1808095', 'Appel n° 1808095', '/calls', 'enter')
    ok(await page.locator('[role=dialog]', { hasText: '1808095' }).first().waitFor({ timeout: 10000 }).then(() => true, () => false), 'fiche de l\'appel ouverte')
    await page.keyboard.press('Control+k')
    ok((await box.getAttribute('aria-expanded')) === 'false', 'fiche ouverte : Ctrl+K n\'ouvre pas la palette sous son voile')

    // ─── 2. Numéro du parc ───────────────────────────────────────────────────
    console.log('Numéro du parc')
    await page.goto(`${BASE}/dashboard`)
    await search('08 93 04 06 75', '08 93 04 06 75')
    ok(await page.locator('.sp-sec', { hasText: 'Numéros' }).isVisible(), 'groupe Numéros')
    // Company et provider en pastilles colorées (PcTags, la company affichée d'abord) : le texte des deux pastilles se suit
    const parc = option(/Next Tel|NeoEditions/).filter({ has: page.locator('[data-entity=company]') })
    ok((await parc.getAttribute('href')) === '/phonenumbers?numero=321', 'numéro du parc (company · provider)')
    ok((await parc.locator('[data-entity=company].ui-ctag').innerText()) === 'Next Tel' && (await parc.locator('[data-entity=provider].ui-ctag').innerText()) === 'NeoEditions', 'company et provider en couleur (PcTags)')
    ok(!(await option('affiché à').count()), 'pas de « affiché à » : son affichage est fini (règle de la page Numéros)')
    ok((await option('Appels vers 08 93 04 06 75').getAttribute('href')) === '/calls?q=%2B33893040675&period=all', 'appels vers ce numéro → /calls?q=')
    await open('08 93 04 06 75', /Next Tel|NeoEditions/, '/phonenumbers?numero=321')

    // ─── 3. Numéro d'appelant (inscrit sur la liste noire) ───────────────────
    console.log('Numéro d\'appelant')
    // Appelant inscrit sur la liste noire qui a le plus d'appels, lu dans la base (aucun numéro réel écrit dans le test)
    const CALLER = await page.evaluate(async () => (await (await fetch('/data/blacklists?sort=total&dir=desc', { headers: { Accept: 'application/json' } })).json()).items[0].phonenumber)
    const nine = CALLER.slice(3), shown = `0${nine}`.replace(/(\d{2})(?=\d)/g, '$1 '), typed = `+33 ${nine[0]} ${nine.slice(1).replace(/(\d{2})(?=\d)/g, '$1 ')}`
    await search(typed, `Appels de ${shown}`)
    ok(/\d+\s+appels/.test(await option(`Appels de ${shown}`).textContent()), 'nombre d\'appels de cet appelant')
    ok(await option('Inscrit sur la liste noire').isVisible(), 'inscription sur la liste noire')
    ok((await option('Inscrit sur la liste noire').getAttribute('href')) === `/blacklists?numero=${encodeURIComponent(CALLER)}`, 'lien vers sa fiche de liste noire')
    await open(shown, `Appels de ${shown}`, 'q=', 'enter')
    ok(page.url().includes(encodeURIComponent(CALLER)) || page.url().includes(CALLER), 'page Appels filtrée sur ce numéro')
    // Un numéro partiel ne liste jamais d'appelants
    await page.goto(`${BASE}/dashboard`)
    await search(`0${nine.slice(0, 3)}`, `Appels dont le numéro contient ${nine.slice(0, 3)}`)
    ok(!(await option('Appels de ').count()) && !(await option('liste noire').count()), 'numéro partiel : aucun appelant listé')
    await page.keyboard.press('Escape')

    // ─── 4. Marque (désactivées comprises, « Voir les N ») ──────────────────
    console.log('Marque')
    await search('orange', 'Orange bank')
    ok((await options.first().textContent()).trim().startsWith('Orange'), 'nom identique en premier')
    ok(await option('Voir les').isVisible(), '« Voir les N marques » (plus de 5)')
    ok((await option('Voir les').getAttribute('href')) === '/brands?search=orange', 'tout voir → /brands?search=orange')
    ok((await option("Appels d'Orange").getAttribute('href')) === '/calls?brand_name=Orange', 'nom identique : ses appels du jour → /calls?brand_name=')
    await open('orange', 'Orange', '/brands/410/edit', 'enter')

    // Numéro étranger de transfert, fiches en double départagées
    await page.goto(`${BASE}/dashboard`)
    await search('+32 2 745 95 00', 'Orange Belgique')
    ok((await page.locator('#sp-list [role=option]', { hasText: 'fiche n°' }).count()) === 2, 'numéro étranger : les 2 fiches « Orange Belgique » trouvées et départagées')
    await page.keyboard.press('Escape')

    // ─── 5. Agent ────────────────────────────────────────────────────────────
    console.log('Agent')
    await page.goto(`${BASE}/dashboard`)
    await search('dedi01', 'Appels de dedi010 · Francis')
    ok((await option('Appels du jour de ces 8 agents actifs').getAttribute('href') ?? '').startsWith('/calls?agent_name=dedi010%2Cdedi011'), '« Appels du jour de ces 8 agents actifs » → /calls?agent_name= (désactivés et test exclus)')
    await box.fill('')
    await search('dedi003', 'Appels de dedi003 · Nathan')
    ok((await option('Appels de dedi003').getAttribute('href')) === '/calls?agent_name=dedi003', 'ses appels → /calls?agent_name=')
    ok((await option('Appels à vérifier de dedi003').getAttribute('href')) === '/calls-to-review?agent=dedi003', 'ses appels à vérifier → /calls-to-review?agent=')
    ok((await option('Alertes de dedi003').getAttribute('href')) === '/agent-alerts?agent=dedi003', 'ses alertes → /agent-alerts?agent=')
    await open('dedi003', 'Appels de dedi003', '/calls?agent_name=dedi003', 'enter')

    // ─── 6. Page ou vue ──────────────────────────────────────────────────────
    console.log('Page')
    await page.goto(`${BASE}/dashboard`)
    await search('soldes', 'Soldes')
    await open('soldes', 'Soldes', '/sources', 'enter')
    await page.goto(`${BASE}/dashboard`)
    await search('rout', 'Routage')
    await open('rout', 'Routage', '/phonenumbers?vue=routage', 'enter')

    // ─── Saisie rapide puis Entrée : la réponse est attendue ────────────────
    console.log('Frappe rapide')
    await page.goto(`${BASE}/dashboard`)
    await page.keyboard.press('Control+k')
    await box.pressSequentially('1808095', { delay: 0 })
    await page.keyboard.press('Enter')
    await page.waitForURL((u) => u.toString().includes('/calls'), { timeout: 10000 }).then(() => ok(true, 'Entrée tapée avant la réponse : ouvre l\'appel'), () => ok(false, `Entrée tapée avant la réponse (adresse : ${page.url()})`))

    // ─── Réponse dépassée : « orange » affiché, on tape « b » puis Entrée tout de suite → résultat de « orange b »
    console.log('Réponse dépassée')
    await page.goto(`${BASE}/dashboard`)
    await page.waitForLoadState('networkidle').catch(() => {})
    await search('orange', 'Orange bank')
    await box.pressSequentially(' b', { delay: 0 })
    await page.keyboard.press('Enter')
    await page.waitForURL((u) => u.toString().includes('/brands/'), { timeout: 10000 }).catch(() => {})
    ok(page.url().includes('/brands/411/edit'), `Entrée après « orange b » ouvre Orange bank (adresse : ${page.url()})`)
    // ↓ pressé avant la réponse : ignoré (liste pas à jour) ; Entrée ouvre la 1re ligne de la nouvelle liste
    await page.goto(`${BASE}/dashboard`)
    await page.waitForLoadState('networkidle').catch(() => {})
    await search('orange', 'Orange bank')
    await box.pressSequentially(' b', { delay: 0 })
    await page.keyboard.press('ArrowDown')
    await page.keyboard.press('Enter')
    await page.waitForURL((u) => u.toString().includes('/brands/'), { timeout: 10000 }).catch(() => {})
    ok(page.url().includes('/brands/411/edit'), `↓ puis Entrée avant la réponse : ouvre la 1re ligne de la nouvelle liste (adresse : ${page.url()})`)

    // ─── Récents, aucun résultat ─────────────────────────────────────────────
    console.log('Récents, aucun résultat')
    await page.goto(`${BASE}/dashboard`)
    await page.waitForLoadState('networkidle').catch(() => {})
    await page.keyboard.press('Control+k')
    await page.locator('.sp-sec', { hasText: 'Récents' }).waitFor({ timeout: 5000 }).catch(() => {})
    ok(await page.locator('.sp-sec', { hasText: 'Récents' }).isVisible(), 'champ vide : groupe Récents')
    ok(await option('Appel n° 1808095').isVisible(), 'le dernier appel ouvert est dans les récents')
    await box.fill('zzqx')
    await box.fill('06 00 00 00 01')
    await option('aucun appel, ni dans le parc').waitFor({ timeout: 5000 }).then(() => ok(true, 'numéro inconnu : réponse explicite'), () => ok(false, 'numéro inconnu : message absent'))
    ok((await option('Inscrire sur la liste noire').getAttribute('href')) === '/blacklists?inscrire=%2B33600000001', 'numéro inconnu : lien vers l\'inscription sur la liste noire')
    await box.fill('zzqx')
    await page.locator('.sp-e', { hasText: 'Aucun résultat' }).waitFor({ timeout: 5000 }).then(() => ok(true, 'aucun résultat : message'), () => ok(false, 'aucun résultat : message absent'))

    // ─── Téléphone (390 px, écran tactile émulé) : palette sous la barre du haut, dans l'écran, sans ligne surlignée ─
    console.log('Téléphone')
    for (const dark of [false, true]) {
        const pctx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2, storageState: await ctx.storageState() })
        await pctx.addInitScript((d) => { try { d ? localStorage.setItem('theme', 'dark') : localStorage.removeItem('theme') } catch { /* sans stockage */ } }, dark)
        const ph = await pctx.newPage()
        await ph.goto(`${BASE}/dashboard`)
        await ph.waitForLoadState('networkidle').catch(() => {})
        const pbox = ph.locator('input[role=combobox]')
        await pbox.tap()
        if (process.env.E2E_SHOTS) await ph.screenshot({ path: `${process.env.E2E_SHOTS}/recherche-390${dark ? '-sombre' : ''}-vide.png` })
        await pbox.fill('credit')
        await ph.locator('#sp-list [role=option]', { hasText: 'Credit Lyonnais' }).waitFor({ timeout: 5000 })
        const r = await ph.locator('.sp-pop').boundingBox()
        ok(r && r.x >= 0 && r.x + r.width <= 390 && r.y >= 50 && r.y + r.height <= 844, `${dark ? 'sombre : ' : ''}palette dans l'écran (${r && [r.x, r.y, r.width, r.height].map(Math.round).join(', ')})`)
        ok(await ph.evaluate(() => window.scrollY === 0 && document.documentElement.scrollWidth <= 390), 'aucun défilement de la page')
        ok(!(await ph.locator('#sp-list .sp-o.act').count()), 'écran tactile : aucune ligne surlignée')
        if (process.env.E2E_SHOTS) await ph.screenshot({ path: `${process.env.E2E_SHOTS}/recherche-390${dark ? '-sombre' : ''}.png` })
        await pctx.close()
    }

    // ─── Temps de réponse du serveur (même session, 5 essais chacun, médiane) ─
    console.log('Temps du serveur (/data/search)')
    for (const q of ['1808095', '0893040675', CALLER, '0893', 'orange', 'dedi003', 'credit', 'zzqx']) {
        const ms = await page.evaluate(async (q) => {
            const out = []
            for (let i = 0; i < 5; i++) {
                const t = performance.now()
                await (await fetch(`/data/search?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } })).json()
                out.push(performance.now() - t)
            }
            return out.sort((a, b) => a - b)[2]
        }, q)
        console.log(`  ${q.padEnd(14)} ${ms.toFixed(0)} ms`)
    }
    console.log('Dernière touche → résultat affiché (débounce de 150 ms compris)')
    timings.forEach(([q, ms]) => console.log(`  ${q.padEnd(18)} ${ms} ms`))
    ok(!errors.length, `aucune erreur JavaScript${errors.length ? ` : ${errors.join(' | ')}` : ''}`)
} finally {
    await browser.close()
    stop()
    tinker(`App\\Models\\User::where('email','${EMAIL}')->delete();`)
}
console.log(failed ? `\n${failed} échec(s).` : '\nTout est bon.')
process.exit(failed ? 1 : 0)
