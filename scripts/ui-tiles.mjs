#!/usr/bin/env node
/**
 * Découpe des captures en tuiles lisibles en pleine résolution (pour la relecture au pixel près) :
 *
 *   npm run ui:tiles -- <dossier ou image.png> [--size 1400] [--only <motif>]
 *
 * Chaque image plus grande que --size (largeur ou hauteur) est découpée en tuiles d'au plus --size px,
 * avec 80 px de recouvrement pour qu'aucun bord ne tombe entre deux tuiles. Les tuiles vont dans <dossier>/tiles/,
 * nommées <image>__r<ligne>c<colonne>.png. Les images déjà petites sont copiées telles quelles.
 * Découpe au pixel près par Playwright (déjà installé pour ui:check).
 */
import { mkdirSync, readdirSync, statSync, copyFileSync, readFileSync } from 'node:fs'
import { basename, dirname, join } from 'node:path'
import { chromium } from 'playwright-core'

const args = process.argv.slice(2)
const opt = (k, d) => { const i = args.indexOf(`--${k}`); if (i < 0) return d; const v = args[i + 1]; args.splice(i, 2); return v }
const SIZE = Number(opt('size', '1400'))
const ONLY = opt('only', '')
const OVER = 80
const src = args[0]
if (!src) { console.error('Usage : npm run ui:tiles -- <dossier ou image.png> [--size 1400] [--only motif]'); process.exit(2) }

const isDir = statSync(src).isDirectory()
const files = isDir ? readdirSync(src).filter((f) => f.endsWith('.png') && (!ONLY || f.includes(ONLY))).map((f) => join(src, f)) : [src]
const out = join(isDir ? src : dirname(src), 'tiles')
mkdirSync(out, { recursive: true })

// Taille d'un PNG lue dans son en-tête (IHDR)
const dims = (f) => { const b = readFileSync(f); return [b.readUInt32BE(16), b.readUInt32BE(20)] }
const starts = (len) => { const r = []; for (let p = 0; ; p += SIZE - OVER) { r.push(Math.min(p, Math.max(0, len - SIZE))); if (p + SIZE >= len) break } return [...new Set(r)] }

// Découpe exacte au pixel par le navigateur (sips ignore un décalage 0,0 et recadre au centre)
const browser = await chromium.launch()
const page = await browser.newPage({ deviceScaleFactor: 1 })
let n = 0
try {
    for (const f of files) {
        const [w, h] = dims(f)
        const base = basename(f, '.png')
        if (w <= SIZE && h <= SIZE) { copyFileSync(f, join(out, `${base}.png`)); n++; continue }
        await page.setViewportSize({ width: w, height: Math.min(h, 16000) })
        await page.setContent(`<style>html,body{margin:0}img{display:block}</style><img src="data:image/png;base64,${readFileSync(f).toString('base64')}">`)
        await page.waitForFunction(() => document.querySelector('img').complete)
        for (const [r, y] of starts(h).entries()) for (const [c, x] of starts(w).entries()) {
            await page.screenshot({ path: join(out, `${base}__r${r}c${c}.png`), clip: { x, y, width: Math.min(SIZE, w - x), height: Math.min(SIZE, h - y) }, fullPage: true })
            n++
        }
    }
} finally {
    await browser.close()
}
console.log(`${n} tuiles dans ${out}/ (≤ ${SIZE} px, recouvrement ${OVER} px) : les lire une par une.`)
