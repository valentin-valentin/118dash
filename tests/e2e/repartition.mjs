#!/usr/bin/env node
/**
 * Répartition des numéros d'une source, modifiée depuis le tableau de /sources (éditeur rapide) : de bout en bout, dans un
 * vrai navigateur, sur la base de dev (retour du propriétaire, 01/12).
 *
 *   node tests/e2e/repartition.mjs
 *
 * Sur Mehdi 2 (id 5) : change un poids au clavier (Entrée), l'annule par le bandeau, ajoute un Provider · Company par la
 * recherche, en retire un (sans confirmation : aucun numéro attribué), vérifie la base après chaque enregistrement, puis remet
 * la base exactement en état (lignes, dates, compteur AUTO_INCREMENT) et le vérifie. Mesure le temps de chaque geste : une
 * cadence humaine est simulée (180 ms entre deux touches, 600 ms avant un clic), le reste est le temps de l'application.
 * Lance son propre serveur (port libre) ; le serveur Vite (npm run dev) doit tourner.
 */
import { execSync, spawn } from 'node:child_process'
import { createServer } from 'node:net'
import { chromium } from 'playwright-core'

const SOURCE = 5
const NAME = 'Mehdi 2'
const freePort = () => new Promise((res) => { const s = createServer(); s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => res(p)) }) })
const PORT = await freePort(), BASE = `http://127.0.0.1:${PORT}`, EMAIL = `e2e-repartition-${process.pid}@local`, PASSWORD = 'e2e-repartition-password'
const tinker = (code) => execSync(`php artisan tinker --execute=${JSON.stringify(code)}`, { stdio: 'pipe' }).toString()
const sql = (q) => JSON.parse(tinker(`echo json_encode(DB::select(${JSON.stringify(q)}));`).trim())
const rows = () => sql(`select id, providers_companies_id pc, weight, payout, created_at, updated_at from sources_providers_companies where source_id = ${SOURCE} order by id`)
const autoInc = () => sql("select AUTO_INCREMENT a from information_schema.TABLES where TABLE_SCHEMA = database() and TABLE_NAME = 'sources_providers_companies'")[0].a

const before = rows()
const incBefore = autoInc()
tinker(`App\\Models\\User::where('email','${EMAIL}')->delete(); App\\Models\\User::forceCreate(['name'=>'Test répartition','email'=>'${EMAIL}','password'=>bcrypt('${PASSWORD}'),'email_verified_at'=>now()]);`)
const server = spawn('php', ['artisan', 'serve', `--port=${PORT}`, '--no-reload'], { env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4' }, stdio: 'ignore', detached: true })
const stop = () => { try { process.kill(-server.pid) } catch { /* déjà arrêté */ } }
for (let i = 0; i < 40; i++) {
    try { if ((await fetch(`${BASE}/login`)).ok) break } catch { /* pas encore prêt */ }
    await new Promise((r) => setTimeout(r, 500))
}

let failed = 0
const ok = (cond, msg) => { console.log(`  ${cond ? '✓' : '✗'} ${msg}`); if (!cond) failed++ }
const pause = (ms) => new Promise((r) => setTimeout(r, ms))
const KEY = 180, CLICK = 600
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
    await page.goto(`${BASE}/sources`)
    await page.waitForFunction(() => !document.querySelector('.ui-sk'))
    const row = page.locator('.src-t tbody tr', { hasText: NAME }).filter({ has: page.locator('.rp') })
    const cell = row.locator('.rp')
    const lines = () => cell.locator('.rp-l').allInnerTexts()
    const dlg = page.locator('[role=dialog][aria-label^="Répartition"]')
    const type = async (t) => { for (const ch of t) { await page.keyboard.type(ch); await pause(KEY) } }
    const key = async (k) => { await pause(KEY); await page.keyboard.press(k) }
    const saved = async (fn) => { await dlg.waitFor({ state: 'detached' }); await page.waitForFunction(fn ?? (() => true)) }
    console.log(`Avant : ${JSON.stringify(await lines())}`)

    // 1. Changer un poids : clic sur la ligne du 1er Provider · Company, « 5 », Entrée
    let t0 = Date.now()
    await pause(CLICK)
    await cell.locator('.rp-l').first().click()
    await dlg.waitFor()
    const focused = await page.evaluate(() => document.activeElement?.getAttribute('aria-label'))
    ok(/^Poids de NeoEditions · Next Tel$/.test(focused ?? ''), `le poids du Provider · Company cliqué a le focus (« ${focused} »)`)
    await type('5')
    // Ligne Total en haut (convention de la fiche) : la 1re rangée de Provider · Company vient après elle
    ok((await dlg.locator('tbody tr:not(.r-total)').first().innerText()).includes('83 %'), 'part recalculée en direct : 83 % (5 / 6)')
    // Tab : du poids au poids suivant (Tarif CA et × après), changer deux poids tient en 5 gestes
    await key('Tab')
    const next = await page.evaluate(() => document.activeElement?.getAttribute('aria-label'))
    ok(next === 'Poids de EvenMedia · Vantage Conseil', `Tab : poids suivant (« ${next} »)`)
    await key('Enter')
    await saved()
    await page.waitForFunction(() => [...document.querySelectorAll('.src-t .rp-l')].some((l) => l.innerText.includes('83 %')))
    timings.push(['changer un poids (clic, 1 touche, Entrée)', Date.now() - t0])
    let db = rows()
    ok(db.find((r) => r.pc === 17)?.weight === 5 && db.find((r) => r.pc === 18)?.weight === 1, `base : NeoEditions · Next Tel poids 5, EvenMedia · Vantage Conseil poids 1 (${JSON.stringify(db.map((r) => [r.pc, r.weight]))})`)
    ok(db.map((r) => r.id).join() === before.map((r) => r.id).join(), 'mêmes lignes en base (mises à jour, pas recréées)')
    ok(JSON.stringify(await lines()).includes('83 %'), `tableau à jour aussitôt : ${JSON.stringify(await lines())}`)

    // 2. Annuler par le bandeau
    await page.locator('.ub-a', { hasText: 'Annuler' }).click()
    await page.locator('.ub-t', { hasText: 'rétablie' }).waitFor()
    db = rows()
    ok(db.find((r) => r.pc === 17)?.weight === 3, 'Annuler (bandeau) : poids remis à 3 en base')
    await page.waitForFunction(() => [...document.querySelectorAll('.src-t .rp-l')].some((l) => l.innerText.includes('75 %')))
    ok(true, 'tableau remis à 75 % / 25 %')

    // 3. Ajouter un Provider · Company : clic sur la case, champ d'ajout, « bran », Entrée, « 2 », Entrée
    t0 = Date.now()
    await pause(CLICK)
    await cell.click({ position: { x: 4, y: 4 } })
    await dlg.waitFor()
    await pause(CLICK)
    await dlg.locator('input[type=search]').click()
    await type('bran')
    const first = await dlg.locator('.opts .ui-opt').first().innerText()
    ok(/BrandFlow/.test(first), `recherche « bran » : ${first.replace(/\s+/g, ' ')}`)
    await key('Enter')
    const focusedNew = await page.evaluate(() => document.activeElement?.getAttribute('aria-label'))
    ok(/BrandFlow/.test(focusedNew ?? ''), `le poids du Provider · Company ajouté a le focus (« ${focusedNew} »)`)
    await type('2')
    await key('Enter')
    await saved(() => [...document.querySelectorAll('.src-t .rp-l')].some((l) => l.innerText.includes('BrandFlow')))
    timings.push(['ajouter un Provider · Company (clic, clic, 4 touches, Entrée, 1 touche, Entrée)', Date.now() - t0])
    db = rows()
    const added = db.find((r) => r.pc === 7)
    ok(added?.weight === 2 && db.length === 3, `base : EvenMedia · BrandFlow ajouté avec le poids 2 (${JSON.stringify(db.map((r) => [r.pc, r.weight]))})`)
    ok(JSON.stringify(await lines()).includes('33 %'), `tableau : ${JSON.stringify(await lines())}`)

    // 4. Retirer : × sur la rangée ajoutée (aucun numéro attribué : pas de confirmation), Entrée
    t0 = Date.now()
    await pause(CLICK)
    await cell.click({ position: { x: 4, y: 4 } })
    await dlg.waitFor()
    await pause(CLICK)
    await dlg.getByRole('button', { name: 'Retirer EvenMedia · BrandFlow' }).click()
    ok(!(await page.locator('[role=alertdialog]').count()), 'pas de confirmation (aucun numéro attribué)')
    await key('Enter')
    await saved(() => ![...document.querySelectorAll('.src-t .rp-l')].some((l) => l.innerText.includes('BrandFlow')))
    timings.push(['retirer un Provider · Company (clic, clic ×, Entrée)', Date.now() - t0])
    db = rows()
    ok(db.length === 2 && !db.find((r) => r.pc === 7), 'base : EvenMedia · BrandFlow retiré')

    // 5. Erreur de validation côté serveur (tout ou rien) : poids 0 envoyé directement à la route
    const r = await page.evaluate(async (id) => {
        const tok = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '')
        const res = await fetch(`/data/sources/${id}/split`, { method: 'PUT', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': tok }, body: JSON.stringify({ associations: [{ providers_companies_id: 17, weight: 9, payout: null }, { providers_companies_id: 18, weight: 0, payout: null }] }) })
        return { status: res.status, body: await res.json() }
    }, SOURCE)
    db = rows()
    ok(r.status === 422 && db.find((x) => x.pc === 17)?.weight === 3, `serveur : poids 0 refusé (${r.status}, « ${Object.values(r.body.errors ?? {})[0]?.[0]} »), rien d'écrit (poids 3 gardé)`)
    ok(!errors.length, `aucune erreur JavaScript${errors.length ? ` : ${errors.join(' | ')}` : ''}`)
} catch (e) {
    console.error(e)
    failed++
} finally {
    await browser.close()
    stop()
    tinker(`App\\Models\\User::where('email','${EMAIL}')->delete();`)
    // Remise en état exacte : lignes d'origine (id, poids, tarif, dates), lignes du test supprimées, compteur AUTO_INCREMENT
    const keep = before.map((r) => r.id).join(',')
    tinker(`DB::table('sources_providers_companies')->where('source_id', ${SOURCE})->whereNotIn('id', [${keep}])->delete();`)
    for (const r of before) {
        tinker(`DB::table('sources_providers_companies')->updateOrInsert(['id' => ${r.id}], ['source_id' => ${SOURCE}, 'providers_companies_id' => ${r.pc}, 'weight' => ${r.weight}, 'payout' => ${r.payout === null ? 'null' : `'${r.payout}'`}, 'created_at' => ${r.created_at ? `'${r.created_at}'` : 'null'}, 'updated_at' => ${r.updated_at ? `'${r.updated_at}'` : 'null'}]);`)
    }
    tinker(`DB::statement('ALTER TABLE sources_providers_companies AUTO_INCREMENT = ${incBefore}');`)
    const after = rows()
    const same = JSON.stringify(after) === JSON.stringify(before) && autoInc() === incBefore
    console.log(`  ${same ? '✓' : '✗'} base remise en état : ${JSON.stringify(after)} ; AUTO_INCREMENT ${autoInc()}`)
    if (!same) failed++
}
console.log('\nTemps (cadence humaine simulée : 180 ms par touche, 600 ms avant un clic) :')
for (const [k, ms] of timings) console.log(`  ${k} : ${(ms / 1000).toFixed(1)} s`)
console.log(failed ? `\n${failed} échec(s)` : '\nTout est bon.')
process.exit(failed ? 1 : 0)
