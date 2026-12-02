#!/usr/bin/env node
/**
 * Vérification visuelle des pages données :
 *
 *   npm run ui:check -- /brands/requests/laposte /softphone-tester
 *
 * Pour chaque page, à 1440 px :
 *   - capture de la page entière dans storage/ui-check/ (à regarder bloc par bloc) ;
 *   - débordement horizontal de la page ;
 *   - retours à la ligne dans les lignes flex-wrap (chacun doit être voulu) ;
 *   - éléments qui débordent de leur bloc ou dont le texte est coupé, zones qui défilent horizontalement ;
 *   - nombre de boutons principaux (noirs) visibles : un seul attendu ;
 *   - feuilles de rapport (.sheet, taille fixe, overflow: hidden) dont le contenu dépasse : rangées perdues dans le PDF ;
 *   - erreurs JavaScript ;
 *   - inventaire des styles (scripts/ui-styles.js : couleurs hors thème, tailles ou graisses isolées, retraits disparates, titres de blocs non alignés) ;
 *   - les mêmes contrôles à 390 px (téléphone) : débordements, textes coupés, boutons écrasés, tableaux ;
 *   - tableaux au pixel près, en clair et en sombre (scripts/ui-tables.js : gris des lignes, groupes, en-têtes, alignements, zéros, « — ») ;
 *   - les mêmes tableaux après rechargement d'une page défilée jusqu'en bas (position restaurée par le navigateur).
 * Un retour à la ligne ou un texte coupé VOULU se déclare dans le template avec l'attribut data-ui-ok (sur l'élément
 * ou un parent), pour qu'il ne soit plus signalé.
 * Lance son propre serveur (port libre) avec un utilisateur temporaire propre au lancement, supprimé à la fin.
 * Code de sortie 1 s'il y a un problème : l'écran n'est pas terminé.
 */
import { execSync, spawn } from 'node:child_process'
import { mkdirSync } from 'node:fs'
import { chromium } from 'playwright-core'
import { tableAudit } from './ui-tables.js'
import { createServer } from 'node:net'
// Port libre et utilisateur propres à ce lancement : plusieurs vérifications peuvent tourner en même temps
const freePort = () => new Promise((res) => { const s = createServer(); s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => res(p)) }) })
import { styleAudit } from './ui-styles.js'

const PORT = Number(process.env.UI_PORT) || await freePort()
const BASE = `http://127.0.0.1:${PORT}`
const EMAIL = `ui-check-${process.pid}@local`
const PASSWORD = 'ui-check-password'
const OUT = 'storage/ui-check'
const pages = process.argv.slice(2)
if (!pages.length) {
    console.error('Usage : npm run ui:check -- /chemin [/autre-chemin…]')
    process.exit(2)
}

const tinker = (code) => execSync(`php artisan tinker --execute=${JSON.stringify(code)}`, { stdio: 'pipe' })
tinker(`App\\Models\\User::where('email','${EMAIL}')->delete(); App\\Models\\User::forceCreate(['name'=>'Vérification','email'=>'${EMAIL}','password'=>bcrypt('${PASSWORD}'),'email_verified_at'=>now()]);`)
// Serveur dans son propre groupe de processus : arrêté en entier à la fin (artisan serve lance des processus enfants)
const server = spawn('php', ['artisan', 'serve', `--port=${PORT}`, '--no-reload'], { env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4' }, stdio: 'ignore', detached: true })
const stopServer = () => {
    try {
        process.kill(-server.pid)
    } catch {
        // déjà arrêté
    }
}
mkdirSync(OUT, { recursive: true })

// Analyse de la page, dans le navigateur (hors menu latéral, en-tête fixe et bouton du softphone)
function audit() {
    const inScope = (el) => !el.closest('[data-sidebar], .fixed, [data-ui-ok]') && el.offsetParent !== null
    const label = (el) => (el.innerText || el.getAttribute('aria-label') || el.tagName).replace(/\s+/g, ' ').trim().slice(0, 70)
    const wraps = [...document.querySelectorAll('.flex-wrap')].filter(inScope).filter((el) => {
        const r = [...el.children].filter((c) => c.offsetParent).map((c) => c.getBoundingClientRect())
        return r.length > 1 && r.some((x) => x.top >= r[0].bottom - 1)
    }).map(label)
    const overflow = [...document.querySelectorAll('main *, [data-slot="sidebar-inset"] *')].filter(inScope).filter((el) => {
        const s = getComputedStyle(el)
        // Zone à défilement horizontal : signalée si son contenu dépasse (tableau coupé, colonne cachée)
        if (['auto', 'scroll'].includes(s.overflowX)) return el.scrollWidth > el.clientWidth + 1
        return el.scrollWidth > el.clientWidth + 1 && (s.overflowX === 'hidden' || s.textOverflow === 'ellipsis' || el.children.length === 0)
    }).map(label)
    // Boutons principaux : les interrupteurs (role=switch) ont aussi la couleur primaire, ce ne sont pas des boutons d'action
    const primary = [...document.querySelectorAll('button.bg-primary:not([role=switch]), a.bg-primary')].filter(inScope).map(label)
    // Feuilles de taille fixe (rapport A4, .sheet) : leur contenu ne doit jamais dépasser la feuille, coupé par overflow: hidden
    // (rangées perdues sans le dire dans le PDF) ; le bas utile s'arrête au retrait du bas (pied de page)
    const sheets = [...document.querySelectorAll('.sheet')].filter((el) => el.offsetParent !== null).map((el, i) => {
        const r = el.getBoundingClientRect()
        const limit = r.top + el.clientHeight - parseFloat(getComputedStyle(el).paddingBottom)
        const last = [...el.querySelectorAll('*')].filter((x) => getComputedStyle(x).position !== 'absolute').reduce((m, x) => Math.max(m, x.getBoundingClientRect().bottom), 0)
        return el.scrollHeight > el.clientHeight + 1 || last > limit + 1 ? `feuille ${i + 1} (« ${label(el.querySelector('h2') || el)} ») : contenu coupé, ${Math.round(Math.max(el.scrollHeight - el.clientHeight, last - limit))} px de trop` : null
    }).filter(Boolean)
    return { pageOverflow: document.documentElement.scrollWidth > window.innerWidth, wraps, overflow: [...new Set(overflow)].slice(0, 15), primary, sheets }
}

let failed = false
const browser = await chromium.launch()
try {
    await new Promise((r) => setTimeout(r, 1500))
    const page = await (await browser.newContext({ viewport: { width: 1440, height: 900 } })).newPage()
    const errors = []
    page.on('pageerror', (e) => errors.push(e.message))
    await page.goto(`${BASE}/login`)
    await page.fill('input[type=email]', EMAIL)
    await page.fill('input[type=password]', PASSWORD)
    await page.click('button[type=submit]')
    await page.waitForURL((u) => !u.toString().includes('login')).catch(() => {
        throw new Error(`Connexion impossible sur ${BASE} : le port ${PORT} est-il déjà pris par un autre serveur ?`)
    })

    // Téléphone (390 px) : même session, contrôles de débordement et de tableaux
    const phone = await page.context().browser().newContext({ viewport: { width: 390, height: 844 }, storageState: await page.context().storageState() }).then((c) => c.newPage())
    for (const path of pages) {
        errors.length = 0
        await page.goto(BASE + path)
        await page.waitForLoadState('networkidle').catch(() => {})
        await page.waitForTimeout(800)
        const file = `${OUT}/${path.replace(/\W+/g, '-').replace(/^-|-$/g, '') || 'accueil'}.png`
        await page.screenshot({ path: file, fullPage: true })
        const r = await page.evaluate(audit)
        // Tableaux au pixel près, en clair puis en sombre (référence : le Dashboard)
        const tablesLight = await page.evaluate(tableAudit)
        // États déclarés par la page (window.__uiStates / __uiSetState) : tableaux contrôlés dans chacun
        const stateMsgs = []
        const states = await page.evaluate(() => window.__uiStates || [])
        for (const st of states) {
            try {
                await page.goto(BASE + path)
                await page.waitForLoadState('networkidle').catch(() => {})
                await page.waitForTimeout(600)
                await page.evaluate((x) => window.__uiSetState(x), st)
                await page.waitForTimeout(600)
                ;(await page.evaluate(tableAudit)).filter((m) => !tablesLight.includes(m)).forEach((m) => stateMsgs.push(`état « ${st} » : ${m}`))
            } catch (e) {
                stateMsgs.push(`état « ${st} » impossible à afficher : ${e.message.split('\n')[0]}`)
            }
        }
        if (states.length) { await page.goto(BASE + path); await page.waitForLoadState('networkidle').catch(() => {}); await page.waitForTimeout(600) }
        // Survol : dans chaque tableau, la rangée survolée doit changer de fond sur TOUTES ses cases (cases colorées comprises)
        const hoverMsgs = []
        const tableCount = await page.$$eval('main table.ui-table', (ts) => ts.length)
        for (let ti = 0; ti < tableCount; ti++) {
            const row = await page.$(`main table.ui-table >> nth=${ti} >> tbody tr >> nth=1`)
            if (!row || !(await row.isVisible())) continue
            // Tableau de la page sous une fenêtre ouverte (adresse d'une fiche, ?appel=…) : la souris ne peut pas l'atteindre ;
            // les tableaux de la fenêtre, eux, sont contrôlés
            if (await row.evaluate((r) => !!document.querySelector('[aria-modal=true]') && !r.closest('[aria-modal=true]'))) continue
            const before = await row.$$eval('td', (tds) => tds.map((td) => getComputedStyle(td).backgroundImage + '|' + getComputedStyle(td).backgroundColor))
            await row.hover().catch(() => {})
            await page.waitForTimeout(120)
            const after = await row.$$eval('td', (tds) => tds.map((td) => getComputedStyle(td).backgroundImage + '|' + getComputedStyle(td).backgroundColor))
            const same = after.map((a, i) => a === before[i]).filter(Boolean).length
            if (after.length && same) hoverMsgs.push(`survol : ${same} case(s) sur ${after.length} gardent leur fond dans le tableau n° ${ti + 1}`)
        }
        await page.mouse.move(0, 0)
        // Fenêtres : chaque déclencheur data-shot est ouvert, et ses tableaux contrôlés comme ceux de la page
        const dialogMsgs = []
        const shots = await page.$$eval('[data-shot]', (els) => els.map((e) => ({ k: e.dataset.shot, c: e.dataset.shotClick || '' })))
        for (const { k, c } of shots.filter((x, i, a) => a.findIndex((y) => y.k === x.k) === i)) {
            try {
                await page.click(c ? `[data-shot="${k}"] ${c}` : `[data-shot="${k}"] >> nth=0`, { timeout: 5000 })
                await page.waitForSelector('[role=dialog]', { timeout: 5000 })
                await page.waitForFunction(() => !document.querySelector('[role=dialog] .ui-sk'), null, { timeout: 20000 }).catch(() => {})
                await page.waitForTimeout(300)
                const inDlg = await page.evaluate(tableAudit)
                inDlg.filter((m) => !tablesLight.includes(m)).forEach((m) => dialogMsgs.push(`fenêtre « ${k} » : ${m}`))
            } catch {
                // déclencheur absent ou désactivé dans cette vue (aucune donnée) : rien à contrôler
            }
            await page.keyboard.press('Escape')
            await page.waitForSelector('[role=dialog]', { state: 'detached', timeout: 3000 }).catch(() => {})
        }
        const st = await page.evaluate(styleAudit)
        const styles = st.problems
        // Rechargement d'une page défilée jusqu'en bas (le navigateur restaure la position, l'ancrage du défilement est actif) :
        // tableaux contrôlés comme sur une page fraîche ; en plus du contrôle sombre, qui se fait sur une page fraîche.
        // En bas de page, l'ancrage compense tout changement de hauteur au-dessus : un repère qui ajoute une ligne s'y voyait
        // décalé de 3 px (Service, rangées Total), alors qu'à mi-hauteur ou en haut rien ne bougeait
        const scrolledMsgs = []
        await page.goto(BASE + path); await page.waitForLoadState('networkidle').catch(() => {}); await page.waitForTimeout(600)
        const end = await page.evaluate(() => Math.round(document.documentElement.scrollHeight - window.innerHeight))
        if (end > 100) {
            await page.evaluate((y) => window.scrollTo(0, y), end)
            await page.waitForTimeout(200)
            await page.reload(); await page.waitForLoadState('networkidle').catch(() => {}); await page.waitForTimeout(800)
            const y = await page.evaluate(() => window.scrollY)
            if (y > 0) (await page.evaluate(tableAudit)).filter((m) => !tablesLight.includes(m)).forEach((m) => scrolledMsgs.push(`après rechargement défilé (${Math.round(y)} px) : ${m}`))
            else st.warnings.push(`rechargement défilé : position non restaurée (${end} px demandés), tableaux non contrôlés dans ce cas`)
        }
        await page.evaluate(() => { localStorage.setItem('theme', 'dark') })
        // Le sombre se contrôle sur l'adresse de départ (une fenêtre ou un état peut avoir changé l'URL : ?appel=…, vue…)
        await page.goto(BASE + path); await page.waitForLoadState('networkidle').catch(() => {}); await page.waitForTimeout(800)
        const tablesDark = (await page.evaluate(tableAudit)).filter((m) => !tablesLight.includes(m)).map((m) => `sombre : ${m}`)
        await page.evaluate(() => { localStorage.removeItem('theme') })
        // Téléphone : débordements, textes coupés, contrôles écrasés, tableaux
        await phone.goto(BASE + path)
        await phone.waitForLoadState('networkidle').catch(() => {})
        await phone.waitForTimeout(800)
        // Sur téléphone, défiler en largeur (tableaux, rangées de filtres) est voulu : seuls comptent les textes coupés hors de ces zones
        const ph = await phone.evaluate(() => {
            const inScroll = (el) => { for (let a = el.parentElement; a; a = a.parentElement) { const o = getComputedStyle(a).overflowX; if (o === 'auto' || o === 'scroll') return true } return false }
            const vis = (el) => !el.closest('[data-sidebar], .fixed, [data-ui-ok]') && el.offsetParent !== null
            const label = (el) => (el.innerText || el.tagName).replace(/\s+/g, ' ').trim().slice(0, 70)
            const overflow = [...document.querySelectorAll('main *')].filter(vis).filter((el) => !inScroll(el)).filter((el) => {
                const st = getComputedStyle(el)
                if (['auto', 'scroll'].includes(st.overflowX)) return false
                return el.scrollWidth > el.clientWidth + 1 && (st.overflowX === 'hidden' || st.textOverflow === 'ellipsis' || el.children.length === 0)
            }).map(label)
            return { pageOverflow: document.documentElement.scrollWidth > window.innerWidth, overflow: [...new Set(overflow)].slice(0, 15) }
        })
        const phTables = (await phone.evaluate(tableAudit)).filter((m) => !tablesLight.includes(m))
        const phSquash = await phone.evaluate(() => [...document.querySelectorAll('main button, main a.ui-btn')].filter((b) => { for (let a = b.parentElement; a; a = a.parentElement) { const o = getComputedStyle(a).overflowX; if (o === 'auto' || o === 'scroll') return false } return true }).filter((b) => b.offsetParent && b.innerText.trim() && (b.scrollWidth > b.clientWidth + 2 || b.getBoundingClientRect().right > window.innerWidth + 1)).map((b) => b.innerText.replace(/\s+/g, ' ').trim().slice(0, 50)))
        const problems = [
            r.pageOverflow && 'La page déborde horizontalement',
            ...r.wraps.map((t) => `Retour à la ligne (voulu ?) : « ${t} »`),
            ...r.overflow.map((t) => `Contenu qui déborde ou texte coupé : « ${t} »`),
            ...r.sheets.map((t) => `Feuille de rapport qui déborde : ${t}`),
            r.primary.length > 1 && `${r.primary.length} boutons principaux (noirs) : ${r.primary.map((t) => `« ${t} »`).join(', ')}`,
            ...styles.map((m) => `Styles : ${m}`),
            ...tablesLight.map((m) => `Tableau : ${m}`),
            ...hoverMsgs.map((m) => `Tableau : ${m}`),
            ...[...new Set(dialogMsgs)].map((m) => `Tableau : ${m}`),
            ...[...new Set(stateMsgs)].map((m) => `Tableau : ${m}`),
            ...tablesDark.map((m) => `Tableau : ${m}`),
            ...scrolledMsgs.map((m) => `Tableau : ${m}`),
            ph.pageOverflow && 'Téléphone : la page déborde horizontalement',
            ...ph.overflow.map((t) => `Téléphone : contenu qui déborde ou texte coupé : « ${t} »`),
            ...[...new Set(phSquash)].map((t) => `Téléphone : bouton écrasé ou hors de l'écran : « ${t} »`),
            ...phTables.map((m) => `Téléphone : ${m}`),
            ...errors.map((e) => `Erreur JavaScript : ${e}`),
        ].filter(Boolean)
        console.log(`\n${path}  →  ${file}`)
        st.warnings.forEach((w) => console.log(`  ⚠ à regarder : ${w}`))
        if (problems.length) {
            failed = true
            problems.forEach((p) => console.log(`  ✗ ${p}`))
        } else {
            console.log('  ✓ aucun problème détecté')
        }
    }
} finally {
    await browser.close()
    stopServer()
    tinker(`App\\Models\\User::where('email','${EMAIL}')->delete();`)
}
console.log(failed ? '\nÀ corriger, ou à justifier dans le compte rendu. Puis regarder chaque capture bloc par bloc.' : '\nRegarder maintenant chaque capture bloc par bloc.')
process.exit(failed ? 1 : 0)
