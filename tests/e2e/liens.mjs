#!/usr/bin/env node
/**
 * Fenêtres dans l'adresse (composables/useUrlParam) : de bout en bout, dans un vrai navigateur, sur la base de dev.
 *
 *   node tests/e2e/liens.mjs [nom…]        (sans nom : toutes les fenêtres ; ex. « node tests/e2e/liens.mjs appels live »)
 *
 * Appel (page Appels) en détail : ouverture par l'adresse, par la liste, par la recherche de la page et par la recherche du
 * haut (⌘K) ; flèches ; rechargement ; ancienne adresse (?call_id=) ; identifiant inconnu ; « Copier le lien » ; bouton Retour.
 * Puis chaque autre fenêtre : ouvrir par un clic → paramètre dans l'adresse, sans entrée d'historique en plus ; recharger
 * l'adresse copiée → même fenêtre, mêmes filtres ; fermer → paramètre retiré ; identifiant inconnu → message.
 * Lecture seule (aucune écriture en base, sauf l'utilisateur temporaire du test, supprimé à la fin ; la mesure des transferts
 * de Vérifier les transferts est interceptée). Valeurs : base de dev (appels jusqu'au 09/11/2026).
 * Lance son propre serveur (port libre) ; le serveur Vite (npm run dev) doit tourner.
 */
import { execSync, spawn } from 'node:child_process'
import { createServer } from 'node:net'
import { chromium } from 'playwright-core'

const ONLY = process.argv.slice(2)
const freePort = () => new Promise((res) => { const s = createServer(); s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => res(p)) }) })
const PORT = await freePort(), BASE = `http://127.0.0.1:${PORT}`, EMAIL = `e2e-liens-${process.pid}@local`, PASSWORD = 'e2e-liens-password'
const tinker = (code) => execSync(`php artisan tinker --execute=${JSON.stringify(code)}`, { stdio: 'pipe' })
tinker(`App\\Models\\User::where('email','${EMAIL}')->delete(); App\\Models\\User::forceCreate(['name'=>'Test liens','email'=>'${EMAIL}','password'=>bcrypt('${PASSWORD}'),'email_verified_at'=>now()]);`)
const server = spawn('php', ['artisan', 'serve', `--port=${PORT}`, '--no-reload'], { env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4' }, stdio: 'ignore', detached: true })
const stop = () => { try { process.kill(-server.pid) } catch { /* déjà arrêté */ } }
for (let i = 0; i < 40; i++) {
    try { if ((await fetch(`${BASE}/login`)).ok) break } catch { /* pas encore prêt */ }
    await new Promise((r) => setTimeout(r, 500))
}

const CALL = 1808095 // appel du 19/10/2026 (base de dev)
const DAY = '2026-10-19'
let failed = 0
const ok = (cond, msg) => { console.log(`  ${cond ? '✓' : '✗'} ${msg}`); if (!cond) failed++ }
const skip = (msg) => console.log(`  · ${msg}`)
const want = (name) => !ONLY.length || ONLY.includes(name)
const browser = await chromium.launch()
try {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } })
    await ctx.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: BASE })
    // Vérifier les transferts mesure les nouveaux transferts à l'ouverture (écriture en base) : rien à mesurer ici
    await ctx.route('**/data/brand-checks/measure**', (r) => r.fulfill({ json: { remaining: 0, measured: 0 } }))
    const page = await ctx.newPage()
    const errors = []
    page.on('pageerror', (e) => errors.push(`${page.url()} : ${e.message}`))
    await page.goto(`${BASE}/login`)
    await page.fill('input[type=email]', EMAIL)
    await page.fill('input[type=password]', PASSWORD)
    await Promise.all([page.waitForURL((u) => !u.toString().includes('login')), page.click('button[type=submit]')])

    const dialog = () => page.locator('[role=dialog]').last()
    const param = (k) => new URL(page.url()).searchParams.get(k)
    const idle = () => page.waitForLoadState('networkidle', { timeout: 30000 }).catch(() => {})
    // L'adresse suit l'état (useFilters écrit après 250-300 ms) : attend la valeur voulue
    const waitParam = async (k, test, ms = 8000) => { for (let t = 0; t < ms; t += 100) { if (test(param(k))) return true; await page.waitForTimeout(100) } return false }
    const histLen = () => page.evaluate(() => history.length)
    const title = () => dialog().locator('h3').first().textContent().then((t) => t.trim()).catch(() => '')
    const waitTitle = async (test, ms = 30000) => { for (let t = 0; t < ms; t += 200) { const v = await title(); if (v && test(v)) return v; await page.waitForTimeout(200) } return title() }
    const without = (u, k) => { const x = new URL(u); x.searchParams.delete(k); return [...x.searchParams].sort().join('&') }

    // ═══ Appel (page Appels) ═══════════════════════════════════════════════════════════════════════════════════════
    if (want('appels')) {
        console.log('Appels : fiche d\'un appel')
        await page.goto(`${BASE}/dashboard`)
        await idle()
        await page.goto(`${BASE}/calls?appel=${CALL}`)
        await dialog().waitFor({ timeout: 15000 })
        const t0 = await waitTitle((t) => t !== 'Appel')
        ok(await dialog().getByText(`n° ${CALL}`).first().isVisible(), `?appel=${CALL} ouvre sa fiche (« ${t0} »)`)
        ok(await waitParam('date', (v) => v === DAY) && param('appel') === String(CALL), `l'adresse garde l'appel et montre son jour (${page.url().replace(BASE, '')})`)
        await page.keyboard.press('Escape')
        ok(await waitParam('appel', (v) => v == null), 'fermer retire ?appel=')
        ok(param('date') === DAY, 'le jour reste')
        // Clic sur une rangée, puis appel suivant
        const h0 = await histLen()
        await page.locator('tbody.rows tr.r-link').nth(2).locator('td.c-wait').click()
        await dialog().waitFor()
        await waitTitle((t) => t !== 'Appel')
        const id1 = param('appel')
        ok(/^\d+$/.test(id1 ?? ''), `clic sur une rangée → ?appel=${id1}`)
        await page.keyboard.press('ArrowRight')
        ok(await waitParam('appel', (v) => v && v !== id1), `appel suivant (→) → ?appel=${param('appel')}`)
        ok(await histLen() === h0, `aucune entrée d'historique en plus (${h0} → ${await histLen()})`)
        // Copier le lien
        const id2 = param('appel')
        const btn = dialog().locator('[data-copy-link]')
        await btn.click()
        ok(await dialog().getByText('Lien copié').waitFor({ timeout: 3000 }).then(() => true, () => false), '« Copier le lien » : « Lien copié »')
        const copied = await page.evaluate(() => navigator.clipboard.readText())
        ok(copied === page.url() && copied.includes(`appel=${id2}`), `le presse-papiers contient l'adresse complète (${copied.replace(BASE, '')})`)
        // Ouvrir l'adresse copiée (depuis une autre page) : même fiche, même jour ; Retour ramène à cette page
        const t2 = await title()
        await page.goto(`${BASE}/dashboard`)
        await idle()
        await page.goto(copied)
        await dialog().waitFor({ timeout: 15000 })
        ok(await waitTitle((t) => t === t2, 15000) === t2, `l'adresse copiée rouvre la même fiche (« ${t2} »)`)
        ok(param('date') === DAY, 'sur le même jour')
        await page.keyboard.press('Escape')
        await page.goBack()
        await page.waitForURL((u) => u.pathname === '/dashboard', { timeout: 10000 }).catch(() => {})
        ok(new URL(page.url()).pathname === '/dashboard', `adresse copiée puis Retour → page d'avant (${page.url().replace(BASE, '')})`)
        // Bouton Retour : quitte la page (pas une entrée par fenêtre ouverte)
        await page.goto(`${BASE}/dashboard`)
        await idle()
        await page.goto(`${BASE}/calls?date=${DAY}&period=day`)
        await idle()
        for (const n of [0, 1, 2]) {
            await page.locator('tbody.rows tr.r-link').nth(n).locator('td.c-wait').click()
            await dialog().waitFor()
            await page.keyboard.press('Escape')
        }
        await page.goBack()
        await page.waitForURL((u) => u.pathname === '/dashboard', { timeout: 10000 }).catch(() => {})
        ok(new URL(page.url()).pathname === '/dashboard', `Retour après trois fiches ouvertes → page précédente (${page.url().replace(BASE, '')})`)
        // Recherche de la page par identifiant
        await page.goto(`${BASE}/calls?period=day&date=2026-10-12`)
        await idle()
        const field = page.locator('input[type=search], input[type=text]').first()
        await field.fill(String(CALL))
        await field.press('Enter')
        await dialog().waitFor({ timeout: 15000 })
        ok(await waitParam('appel', (v) => v === String(CALL)) && await waitParam('date', (v) => v === DAY), `recherche « ${CALL} » dans la page → ?appel=${CALL}, jour ${DAY}`)
        // Ancienne adresse
        await page.goto(`${BASE}/calls?call_id=${CALL}`)
        await dialog().waitFor({ timeout: 15000 })
        ok(await waitParam('call_id', (v) => v == null) && await waitParam('appel', (v) => v === String(CALL)), `ancienne adresse ?call_id= → ?appel=${CALL} (${page.url().replace(BASE, '')})`)
        // Identifiant inconnu
        await page.goto(`${BASE}/calls?appel=99999999`)
        await page.getByText('Aucun appel n° 99999999.').waitFor({ timeout: 15000 }).then(() => ok(true, 'identifiant inconnu : « Aucun appel n° 99999999. »'), () => ok(false, 'identifiant inconnu : message absent'))
        ok(!(await page.locator('[role=dialog]').count()) && await waitParam('appel', (v) => v == null), 'pas de fenêtre, paramètre retiré')
        // Ancienne page d'un appel (/calls/{id}, liens des e-mails et de voxnode118) : redirigée vers la fiche de la page Appels ;
        // un autre appel du numéro s'ouvre dans la même fenêtre
        console.log('Ancienne page /calls/{id}')
        const r302 = await page.request.get(`${BASE}/calls/${CALL}`, { maxRedirects: 0 })
        ok(r302.status() === 302 && r302.headers().location === `${BASE}/calls?date=${DAY}&appel=${CALL}`, `/calls/${CALL} → 302 ${(r302.headers().location ?? '').replace(BASE, '')}`)
        await page.goto(`${BASE}/calls/${CALL}`)
        await dialog().waitFor({ timeout: 15000 })
        await waitTitle((t) => t !== 'Appel')
        ok(new URL(page.url()).pathname === '/calls' && param('appel') === String(CALL) && await dialog().getByText(`n° ${CALL}`).first().isVisible(), `fiche ouverte sur /calls (${page.url().replace(BASE, '')})`)
        const other = dialog().locator('table.oth tr.r-link').first()
        if (await other.count()) {
            const tBefore = await title()
            await other.click()
            ok(await waitParam('appel', (v) => v && v !== String(CALL)), `autre appel du numéro → ?appel=${param('appel')}`)
            const tAfter = await waitTitle((t) => t !== tBefore && t !== 'Appel')
            ok(tAfter !== tBefore && await page.locator('[role=dialog]').count() === 1 && await dialog().getByText(`n° ${param('appel')}`).first().isVisible(), `même fenêtre, fiche de cet appel (« ${tAfter} »)`)
            ok(await dialog().getByRole('button', { name: /^Appel de / }).isVisible(), '« Appel de … » ramène au premier')
        } else ok(false, `l'appel ${CALL} n'a pas d'autre appel du numéro`)
        await page.goto(`${BASE}/calls/99999999`)
        await page.getByText('Aucun appel n° 99999999.').waitFor({ timeout: 15000 }).then(() => ok(true, '/calls/99999999 : « Aucun appel n° 99999999. »'), () => ok(false, '/calls/99999999 : message absent'))
        // Recherche du haut (⌘K)
        console.log('Recherche du haut')
        await page.goto(`${BASE}/dashboard`)
        await idle()
        await page.keyboard.press('Control+k')
        await page.locator('input[role=combobox]').pressSequentially(String(CALL), { delay: 20 })
        await page.locator('#sp-list [role=option]', { hasText: `Appel n° ${CALL}` }).waitFor({ timeout: 8000 })
        ok((await page.locator('#sp-list [role=option]', { hasText: `Appel n° ${CALL}` }).getAttribute('href')) === `/calls?appel=${CALL}`, `le résultat mène à /calls?appel=${CALL}`)
        await page.keyboard.press('Enter')
        await dialog().waitFor({ timeout: 15000 })
        ok(await waitParam('appel', (v) => v === String(CALL)) && await dialog().getByText(`n° ${CALL}`).first().waitFor({ timeout: 15000 }).then(() => true, () => false), `Entrée : fiche ouverte, identifiant dans l'adresse (${page.url().replace(BASE, '')})`)
    }

    // ═══ Autres fenêtres : même contrôle ═════════════════════════════════════════════════════════════════════════════
    async function check({ name, path, k, open, unknown, reloadWait }) {
        if (!want(name)) return
        console.log(name)
        await page.goto(`${BASE}${path}`)
        await idle()
        const h0 = await histLen()
        try {
            await open()
        } catch (e) {
            return skip(`rien à ouvrir sur ${path} (${e.message.split('\n')[0]})`)
        }
        await dialog().waitFor({ timeout: 15000 })
        const got = await waitParam(k, (v) => !!v)
        const v = param(k)
        ok(got, `ouverture → ?${k}=${v}`)
        ok(await histLen() === h0, 'aucune entrée d\'historique en plus')
        const t1 = await waitTitle((t) => !!t && t !== 'Appel')
        const shared = page.url()
        await page.goto(shared)
        await (reloadWait?.() ?? idle())
        await dialog().waitFor({ timeout: 30000 }).catch(() => {})
        const t2 = await waitTitle((t) => t === t1, 30000)
        ok(t2 === t1 && param(k) === v, `l'adresse copiée rouvre la même fenêtre (« ${t1} »)`)
        await page.keyboard.press('Escape')
        ok(await waitParam(k, (x) => x == null), `fermer retire ?${k}=`)
        ok(without(page.url(), k) === without(shared, k), `filtres de la page gardés (${without(shared, k) || 'aucun'})`)
        if (unknown) {
            await page.goto(`${BASE}${unknown.path}`)
            await page.getByText(unknown.text).first().waitFor({ timeout: 30000 }).then(() => ok(true, `inconnu : « ${unknown.text} »`), () => ok(false, `inconnu : « ${unknown.text} » absent`))
        }
    }
    const click = (sel, n = 0) => async () => { const l = page.locator(sel).nth(n); await l.waitFor({ timeout: 20000 }); await l.click() }

    await check({ name: 'a-verifier', path: `/calls-to-review?period=day&date=${DAY}`, k: 'appel', open: click('[data-shot=appel] tr.r-link'), unknown: { path: `/calls-to-review?appel=99999999&period=day&date=${DAY}`, text: 'Aucun appel n° 99999999.' } })
    if (want('a-verifier')) {
        await page.goto(`${BASE}/calls-to-review?call=${CALL}&period=day&date=${DAY}`)
        await dialog().waitFor({ timeout: 15000 })
        ok(await waitParam('call', (v) => v == null) && await waitParam('appel', (v) => v === String(CALL)), `ancienne adresse ?call= → ?appel= (${page.url().replace(BASE, '')})`)
    }
    await check({ name: 'qualite', path: '/quality?month=2026-10', k: 'appel', open: click('[data-shot=appel] tbody tr.r-link'), unknown: { path: '/quality?month=2026-10&appel=99999999', text: 'Aucun appel n° 99999999.' } })
    await check({ name: 'alertes', path: `/agent-alerts?date=${DAY}`, k: 'agent', open: click('[data-shot=agent] tbody tr.r-ag') })
    await check({ name: 'numeros', path: '/phonenumbers', k: 'numero', open: click('[data-shot=sheet] tbody tr.r-link'), unknown: { path: '/phonenumbers?numero=99999999', text: "Ce numéro n'existe pas." } })
    await check({ name: 'liste-noire', path: '/blacklists', k: 'numero', open: click('[data-shot=fiche] tr.r-link', 1), unknown: { path: '/blacklists?numero=0600000001', text: "n'est pas inscrit" } })
    await check({ name: 'fournisseurs', path: '/suppliers', k: 'provider', open: click('tr.r-prov'), unknown: { path: '/suppliers?provider=999999', text: "Aucun provider ne porte l'identifiant 999999." } })
    await check({ name: 'sources-repartition', path: '/sources', k: 'repartition', open: click('[data-shot=repartition]') })
    await check({ name: 'source-repartition', path: '/sources/3', k: 'repartition', open: click('[data-shot=repartition]') })
    await check({ name: 'source-verifier', path: '/sources/3', k: 'verifier', open: click('[data-shot=verifier]') })
    await check({ name: 'centres', path: `/callcenters?period=day&date=${DAY}`, k: 'agent', open: click('[data-shot=agent] tr.r-link'), unknown: { path: `/callcenters?period=day&date=${DAY}&agent=zzqx`, text: 'Aucun chiffre de zzqx sur cette période.' } })
    await check({ name: 'dashboard-jour', path: '/dashboard?month=2026-10', k: 'jour', open: click('[data-shot=jour] tbody tr.r-link.has'), unknown: { path: '/dashboard?month=2026-10&jour=2026-11-03', text: "Le 3 novembre 2026 n'est pas dans le tableau d'octobre 2026." } })
    await check({ name: 'dashboard-source', path: '/dashboard?month=2026-10', k: 'source', open: click('[data-shot=source] tbody tr.r-link'), unknown: { path: '/dashboard?month=2026-10&source=999999', text: "La source n° 999999 n'est pas dans Affichages par source d'octobre 2026." } })
    await check({ name: 'demandes-traitees', path: '/brands/requests?tab=traitees', k: 'demande', open: click('[data-shot=dossier-traite] tr.r-link'), unknown: { path: '/brands/requests?tab=traitees&demande=999999999', text: 'Aucune demande avec ce lien.' } })
    await check({ name: 'transferts', path: '/brands/transfer-check?days=90', k: 'marque', open: click('[data-shot=marque] tbody tr.r-link >> td >> nth=0'), unknown: { path: '/brands/transfer-check?days=90&marque=999999', text: "Cette marque n'est pas dans la liste avec ces réglages." } })
    await check({ name: 'live', path: '/live', k: 'agent', open: click('[data-shot=agent] tbody tr.r-link') })
    if (want('live')) {
        // Sans agent en ligne (nuit, base de dev) : l'adresse ouvre quand même la journée de l'agent demandé
        await page.goto(`${BASE}/live?agent=zzqx`)
        await dialog().waitFor({ timeout: 30000 }).then(() => ok(true, '?agent=zzqx ouvre la journée de l\'agent'), () => skip('agents du direct non reçus : ?agent= non vérifié'))
        if (await page.locator('[role=dialog]').count()) {
            ok((await title()) === 'zzqx' && await dialog().getByText('Aucune période.').isVisible(), 'agent inconnu : « zzqx », « Aucune période. »')
            await page.keyboard.press('Escape')
            ok(await waitParam('agent', (v) => v == null), 'fermer retire ?agent=')
        }
    }
    await check({ name: 'softphone', path: '/softphone/history', k: 'appel', open: click('[data-shot=appel] tbody tr.r-link >> td >> nth=0'), unknown: { path: '/softphone/history?appel=zzqx', text: '« zzqx »' } })

    ok(!errors.length, `aucune erreur JavaScript${errors.length ? ` : ${errors.join(' | ')}` : ''}`)
} finally {
    await browser.close()
    stop()
    tinker(`App\\Models\\User::where('email','${EMAIL}')->delete();`)
}
console.log(failed ? `\n${failed} échec(s).` : '\nTout est bon.')
process.exit(failed ? 1 : 0)
