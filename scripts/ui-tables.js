/**
 * Contrôles au pixel près des tableaux .ui-table d'une page (exécuté dans le navigateur par ui-check).
 * Chaque règle vient d'un défaut déjà relevé par le propriétaire ; le Dashboard est la référence.
 *   1. lignes : entre rangées, filets verticaux et soulignements de groupe = --line ; sous l'en-tête = --line-2 ;
 *   2. groupes : filet vertical devant chaque groupe, le premier compris ; soulignement de bord à bord ; titre centré verticalement ;
 *   3. en-têtes : au plus deux lignes ; bord droit du texte = bord droit des valeurs (colonnes alignées à droite) ;
 *   4. rangées : libellé et valeur sur la même ligne de base ;
 *   5. zéros gris (--tx-4), « — » d'une seule couleur dans la page ;
 *   6. aucun texte de cellule plus large que sa cellule ;
 *   7. deux tableaux qui commencent par les mêmes colonnes les ont au même endroit.
 * Renvoie une liste de messages ; vide = rien à signaler.
 */
export function tableAudit() {
    const out = []
    // Ancrage du défilement coupé pendant les mesures (contrôle 4) : une page défilée ne bouge pas sous les repères
    const root = document.documentElement, anchor = root.style.overflowAnchor
    root.style.overflowAnchor = 'none'
    const probe = (prop) => {
        const d = document.createElement('div')
        d.style.cssText = `position:absolute;visibility:hidden;border-top:1px solid var(${prop});color:var(${prop})`
        ;(document.querySelector('main') || document.body).appendChild(d)
        const c = getComputedStyle(d).borderTopColor
        d.remove()
        return c
    }
    const LINE = probe('--line'), LINE2 = probe('--line-2'), TX4 = probe('--tx-4')
    const textRects = (el) => {
        const r = document.createRange()
        r.selectNodeContents(el)
        return [...r.getClientRects()].filter((x) => x.width > 0.5 && x.height > 0.5)
    }
    const lines = (el) => new Set(textRects(el).map((x) => Math.round(x.top))).size
    const txt = (el) => (el.innerText || '').replace(/\s+/g, ' ').trim()
    const firstLine = (el) => (el.innerText || '').split('\n').map((s) => s.trim()).filter(Boolean)[0] || ''
    const visible = (el) => el.offsetParent !== null && !el.closest('[data-ui-ok]')
    // Fenêtre ouverte : seuls ses tableaux sont contrôlés (la page derrière l'a déjà été)
    const scope = document.querySelector('[role=dialog]') || document
    const tables = [...scope.querySelectorAll('table.ui-table')].filter(visible).filter((t) => !t.closest('[data-sidebar]'))
    const name = (t) => {
        const sec = t.closest('section, [role=dialog], .ui-card')?.parentElement
        const h = sec?.querySelector('h2, h3, .ui-h') || t.closest('[role=dialog]')?.querySelector('h2')
        return (h ? txt(h) : 'tableau').slice(0, 40)
    }
    const dashColors = new Map()
    const leafRows = []

    for (const t of tables) {
        const tn = name(t)
        const push = (m) => out.push(`[${tn}] ${m}`)
        const head = [...t.querySelectorAll('thead tr')]
        const leaf = head[head.length - 1]
        const leafTh = leaf ? [...leaf.children] : []
        const body = [...t.querySelectorAll('tbody tr')].filter((r) => r.offsetParent !== null && r.children.length === leafTh.length)

        // 1. Couleurs des lignes
        const bad = new Set()
        for (const td of t.querySelectorAll('tbody td')) {
            const s = getComputedStyle(td)
            if (parseFloat(s.borderBottomWidth) >= 1 && s.borderBottomColor !== LINE) bad.add(`ligne entre rangées ${s.borderBottomColor}`)
            if (parseFloat(s.borderLeftWidth) >= 1 && s.borderLeftColor !== LINE) bad.add(`filet vertical ${s.borderLeftColor}`)
        }
        for (const th of leafTh) {
            const s = getComputedStyle(th)
            if (parseFloat(s.borderBottomWidth) >= 1 && s.borderBottomColor !== LINE2) bad.add(`ligne sous l'en-tête ${s.borderBottomColor}`)
            if (parseFloat(s.borderLeftWidth) >= 1 && s.borderLeftColor !== LINE) bad.add(`filet vertical d'en-tête ${s.borderLeftColor}`)
        }
        bad.forEach((b) => push(`gris différent du Dashboard : ${b}`))

        // 2. Groupes : soulignement de bord à bord, filet devant chaque groupe
        if (head.length > 1) {
            let col = 0
            for (const th of head[0].children) {
                const span = th.colSpan || 1
                if (txt(th)) {
                    const s = getComputedStyle(th)
                    if (!(parseFloat(s.borderBottomWidth) >= 1) || s.borderBottomColor !== LINE || s.backgroundImage !== 'none') push(`soulignement du groupe « ${txt(th)} » pas en bordure pleine --line`)
                    // titre de groupe centré verticalement entre le haut de sa cellule et son soulignement
                    const cr = th.getBoundingClientRect(), tr0 = textRects(th)[0]
                    if (tr0) {
                        const gap = (tr0.top - cr.top) - (cr.bottom - 1 - tr0.bottom)
                        if (Math.abs(gap) > 2) push(`titre de groupe « ${txt(th)} » pas centré verticalement (${gap.toFixed(1)} px)`)
                    }
                    if (col > 0) {
                        const cells = [leafTh[col], ...body.map((r) => r.children[col])].filter(Boolean)
                        if (cells.some((c) => !(parseFloat(getComputedStyle(c).borderLeftWidth) >= 1)) || !(parseFloat(getComputedStyle(th).borderLeftWidth) >= 1)) push(`filet vertical manquant devant le groupe « ${txt(th)} »`)
                    }
                }
                col += span
            }
        }

        // 3. En-têtes : deux lignes au plus ; texte aligné sur les valeurs
        leafTh.forEach((th, i) => {
            // lignes du libellé seul (sans la sous-ligne .ui-thsub ni le carré de couleur d'une catégorie .ui-sw, qui n'est pas du texte)
            const lr = textRects(th).filter((r) => ![...th.querySelectorAll('.ui-thsub, .ui-sw')].some((sub) => { const b = sub.getBoundingClientRect(); return r.top >= b.top - 1 && r.bottom <= b.bottom + 1 }))
            const n = new Set(lr.map((x) => Math.round(x.top))).size
            if (n > 2) push(`en-tête « ${txt(th)} » sur ${n} lignes`)
            if (i === 0 || getComputedStyle(th).textAlign !== 'right') return
            const hr = textRects(th)
            if (!hr.length) return
            const hRight = Math.max(...hr.map((x) => x.right))
            for (const r of body.slice(0, 3)) {
                const td = r.children[i]
                const v = td.querySelector('.v') || td
                const vr = textRects(v)
                if (!vr.length || getComputedStyle(td).textAlign !== 'right') continue
                const d = Math.max(...vr.map((x) => x.right)) - hRight
                if (Math.abs(d) > 1) { push(`en-tête « ${txt(th)} » décalé de ${d.toFixed(1)} px par rapport à ses valeurs`); break }
            }
        })

        // 3b. Colonne fantôme : en-tête vide et aucune valeur dans le corps
        leafTh.forEach((th, i) => {
            if (i === 0 || txt(th)) return
            if (body.every((r) => !txt(r.children[i]))) push(`colonne vide sans en-tête (n° ${i + 1})`)
        })
        // 3c. Rangées d'un tableau à la même hauteur (seconde ligne réservée partout, règle D10), comparées à nombre de lignes
        // de texte égal : un tableau qui n'écrit une seconde ligne que là où elle a un texte (Fournisseurs, retour du propriétaire
        // du 02/12) a des rangées d'une ligne toutes égales, et des rangées de deux lignes toutes égales entre elles
        const rowH = (r) => Math.round(r.getBoundingClientRect().height - (parseFloat(getComputedStyle(r.children[0]).borderBottomWidth) || 0))
        const byLines = new Map()
        for (const r of body.filter((r) => ![...r.children].some((c) => c.colSpan > 1))) {
            const n = Math.max(1, ...[...r.children].map(lines))
            if (!byLines.has(n)) byLines.set(n, [])
            byLines.get(n).push(rowH(r))
        }
        for (const [n, hs] of byLines) {
            const hset = [...new Set(hs)].filter((h) => !hs.some((k) => k !== h && Math.abs(k - h) <= 1 && hs.filter((x) => x === k).length > hs.filter((x) => x === h).length))
            if (hset.length > 1) push(`rangées de hauteurs différentes${byLines.size > 1 ? ` (rangées de ${n} ligne${n > 1 ? 's' : ''})` : ''} : ${hset.sort((a, b) => a - b).join(', ')} px`)
        }
        // 3d. Chiffres et en-têtes de chiffres alignés à droite (jamais centrés)
        for (const r of body.slice(0, 3)) [...r.children].slice(1).forEach((td) => { if (getComputedStyle(td).textAlign === 'center' && /\d/.test(txt(td))) push(`chiffre centré dans « ${txt(leafTh[[...r.children].indexOf(td)] || td).slice(0, 30)} » (les chiffres s'alignent à droite)`) })

        // 4. Même ligne de base libellé / valeur (mesurée par un repère inline-block de hauteur nulle, posé au début du texte)
        // Posé en tête d'une case dont le texte est dans un bloc (<td><div class="lbl">), le repère ajoute une ligne : la rangée
        // grandit le temps de la mesure. En bas d'une page rechargée (position restaurée), l'ancrage du défilement compensait
        // ce changement et le repère se lisait 3 px trop haut sans défaut réel (Service, rangées Total) : ancrage coupé ci-dessus.
        const baseline = (el) => {
            const m = document.createElement('span')
            m.style.cssText = 'display:inline-block;width:0;height:0;vertical-align:baseline'
            el.prepend(m)
            const y = m.getBoundingClientRect().top
            m.remove()
            return y
        }
        // toutes les cases non vides d'une rangée sur la même ligne de base (pas seulement libellé / première valeur)
        for (const r of body.slice(0, 6)) {
            const cells = [...r.children].filter((c) => txt(c))
            if (cells.length < 2) continue
            const ys = cells.map((c) => baseline(c.querySelector('.v') || c))
            const spread = Math.max(...ys) - Math.min(...ys)
            if (spread > 1) { const lo = Math.min(...ys); const off = cells.filter((c, i) => ys[i] - lo > 1).map((c) => `« ${firstLine(c).slice(0, 20)} »`).slice(0, 3).join(', '); push(`rangée « ${firstLine(cells[0])} » : cases pas sur la même ligne de base (écart ${spread.toFixed(1)} px ; plus bas : ${off})`); break }
        }

        // 5. Zéros gris, « — » d'une couleur ; 6. texte plus large que la cellule
        for (const td of t.querySelectorAll('tbody td')) {
            const v = td.querySelector('.v') || td
            const f = firstLine(v)
            const c = getComputedStyle(v).color
            if (/^0([,.]0+)?( ?(%|€|s|pt))?$/.test(f) && c !== TX4 && !td.className.includes('ui-ramp')) push(`zéro « ${f} » pas gris`)
            // Pas d'écart pour 0 contre 0 (règle du bloc 1 de Service, A14)
            const dEl = td.querySelector('.d')
            if (dEl && /^0([,.]0+)?( ?(%|€|s|pt))?$/.test(f) && /^[+−-]?0([,.]0+)?( ?(%|€|s|pt))?$/.test(firstLine(dEl))) push(`écart « ${firstLine(dEl)} » affiché pour une valeur nulle (0 contre 0 : pas d'écart)`)
            if (f === '—') dashColors.set(c, (dashColors.get(c) || 0) + 1)
            const cr = td.getBoundingClientRect()
            const tr = textRects(td)
            if (tr.some((x) => x.right > cr.right + 0.5 || x.left < cr.left - 0.5)) push(`texte qui sort de sa cellule : « ${firstLine(td).slice(0, 40)} »`)
        }
        const tb = t.getBoundingClientRect()
        // 6b. Texte d'en-tête (groupes compris) qui sort de sa cellule ou touche son bord
        for (const th of t.querySelectorAll('thead th')) {
            const cr = th.getBoundingClientRect(), pr = parseFloat(getComputedStyle(th).paddingRight) || 0, pl = parseFloat(getComputedStyle(th).paddingLeft) || 0
            if (textRects(th).some((x) => x.right > cr.right - Math.min(pr, 6) + 0.5 || x.left < cr.left + Math.min(pl, 6) - 0.5)) push(`en-tête qui touche ou dépasse le bord de sa cellule : « ${txt(th).slice(0, 40)} »`)
        }
        leafRows.push({ tn, heads: leafTh.map(txt), rights: leafTh.map((th) => th.getBoundingClientRect().right), dlg: !!t.closest('[role=dialog]'), left: tb.left, width: tb.width })
    }
    if (dashColors.size > 1) out.push(`« — » de ${dashColors.size} couleurs différentes dans la page : ${[...dashColors.keys()].join(', ')}`)

    // 7. Tableaux qui commencent par les mêmes colonnes : mêmes positions
    for (let i = 0; i < leafRows.length; i++) for (let j = i + 1; j < leafRows.length; j++) {
        const a = leafRows[i], b = leafRows[j]
        // seulement deux tableaux l'un sous l'autre, de même largeur (pas côte à côte)
        if (a.dlg !== b.dlg || Math.abs(a.left - b.left) > 1 || Math.abs(a.width - b.width) > 1) continue
        let k = 1
        while (k < a.heads.length && k < b.heads.length && a.heads[k] === b.heads[k]) k++
        if (k < 3) continue
        for (let c = 1; c < k; c++) if (Math.abs(a.rights[c] - b.rights[c]) > 1) { out.push(`[${a.tn} / ${b.tn}] colonne « ${a.heads[c]} » pas au même endroit (${(a.rights[c] - b.rights[c]).toFixed(0)} px)`); break }
    }
    root.style.overflowAnchor = anchor
    return [...new Set(out)]
}
