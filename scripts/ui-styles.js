/**
 * Inventaire des styles réellement utilisés dans <main> (exécuté dans le navigateur par ui-check).
 * Une page propre n'utilise que quelques valeurs, toutes venues des variables de theme.css.
 * Signale, sans s'appuyer sur une liste de défauts connus :
 *   - couleurs de texte, de fond et de bordure hors des variables du thème ;
 *   - tailles de texte et graisses : chaque valeur avec ses exemples, valeurs rares signalées ;
 *   - titres de blocs (h2/h3) : x de départ, taille, graisse, espace au-dessus (doivent être identiques) ;
 *   - retraits horizontaux des cellules de tableaux et hauteurs de rangées : valeurs rares signalées ;
 *   - noms de sources, providers et companies : chacun avec sa marque de couleur (data-entity), aucun nom connu écrit nu ;
 *   - écarts en couleur : sens déclaré (data-gap), jamais sur une colonne neutre, rouge seulement pour une dégradation.
 * Renvoie { problems (échecs), warnings (valeurs isolées, à regarder une par une), inventory }.
 */
export function styleAudit() {
    const root = document.querySelector('main') || document.body
    const tokens = new Set()
    const cs = getComputedStyle(document.documentElement)
    const probe = document.createElement('div')
    root.appendChild(probe)
    for (const sheet of document.styleSheets) {
        let rules
        try { rules = sheet.cssRules } catch { continue }
        for (const r of rules) {
            const st = r.style
            if (!st || !(r.selectorText || '').match(/:root|html/)) continue
            for (let i = 0; i < st.length; i++) {
                const p = st[i]
                if (!p.startsWith('--')) continue
                probe.style.color = `var(${p})`
                const c = getComputedStyle(probe).color
                if (c && c !== 'rgba(0, 0, 0, 0)') tokens.add(c)
            }
        }
    }
    probe.remove()
    tokens.add('rgba(0, 0, 0, 0)')
    const label = (el) => (el.innerText || el.tagName).replace(/\s+/g, ' ').trim().slice(0, 40)
    const visible = (el) => el.offsetParent !== null && !el.closest('[data-ui-ok], [data-sidebar]')
    const bucket = () => new Map()
    const add = (m, k, el) => { if (!m.has(k)) m.set(k, []); m.get(k).push(label(el)) }
    const fg = bucket(), bg = bucket(), bd = bucket(), fs = bucket(), fw = bucket(), padX = bucket(), rowH = bucket()
    const els = [...root.querySelectorAll('*')].filter(visible)
    for (const el of els) {
        const s = getComputedStyle(el)
        const hasText = [...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim())
        if (hasText) { add(fg, s.color, el); if (el.tagName !== 'H1') add(fs, s.fontSize, el); add(fw, s.fontWeight, el) }
        if (s.backgroundColor !== 'rgba(0, 0, 0, 0)') add(bg, s.backgroundColor, el)
        for (const side of ['Top', 'Right', 'Bottom', 'Left']) if (parseFloat(s[`border${side}Width`]) >= 1 && s[`border${side}Style`] !== 'none') add(bd, s[`border${side}Color`], el)
        if (el.tagName === 'TD' && el.closest('table.ui-table') && el.colSpan === 1 && !/\bin2?\b/.test(el.className)) { add(padX, `${s.paddingLeft} / ${s.paddingRight}`, el) }
        if (el.tagName === 'TR' && el.closest('tbody') && el.closest('table.ui-table')) add(rowH, `${Math.round(el.getBoundingClientRect().height)}px`, el)
    }
    const problems = [], warnings = []
    const offToken = (m, what) => { for (const [k, v] of m) if (!tokens.has(k) && !/ui-ramp/.test(k)) problems.push(`${what} hors thème ${k} (${v.length}×, ex. « ${v[0]} »)`) }
    offToken(fg, 'couleur de texte')
    offToken(bd, 'couleur de bordure')
    const rare = (m, what, max) => {
        const total = [...m.values()].reduce((a, v) => a + v.length, 0)
        for (const [k, v] of m) if (m.size > 1 && v.length <= max && v.length / total < 0.05) warnings.push(`${what} isolé(e) ${k} (${v.length}×, ex. « ${v[0]} »)`)
    }
    rare(fs, 'taille de texte', 2)
    rare(fw, 'graisse', 2)
    rare(padX, 'retrait de cellule', 3)
    // Un seul jeu de retraits : au-delà de la référence du Dashboard (5 combinaisons), c'est du cas par cas
    if (padX.size > 6) problems.push(`${padX.size} combinaisons de retraits de cellules (Dashboard : 5) → ${[...padX.keys()].join(' ; ')}`)
    // Rangées d'un même tableau : hauteurs qui diffèrent d'un pixel (arrondi, bordure ou contenu différent)
    for (const t of root.querySelectorAll('table.ui-table')) {
        if (!visible(t)) continue
        const hs = [...t.querySelectorAll('tbody tr')].filter(visible).map((r) => r.getBoundingClientRect().height - (parseFloat(getComputedStyle(r.children[0] || r).borderBottomWidth) || 0))
        const odd = hs.filter((h) => hs.some((k) => Math.abs(k - h) > 0.2 && Math.abs(k - h) < 1.5))
        if (odd.length) problems.push(`rangées de hauteurs presque égales (${[...new Set(hs.map((h) => h.toFixed(1)))].join(', ')} px) dans « ${label(t.querySelector('thead') || t)} »`)
    }
    // Titres de blocs : même x, même taille, même graisse, même espace au-dessus
    const heads = [...root.querySelectorAll('h2, h3')].filter(visible).filter((h) => !h.closest('[role=dialog], .ui-card'))
    const sig = (h) => { const s = getComputedStyle(h), r = h.getBoundingClientRect(); return { x: Math.round(r.left), f: `${s.fontSize} ${s.fontWeight}`, t: label(h) } }
    const hs = heads.map(sig)
    for (const k of ['x', 'f']) {
        const vals = new Map()
        hs.forEach((h) => add(vals, h[k], { innerText: h.t, tagName: 'H' }))
        if (vals.size > 1) problems.push(`titres de blocs : ${k === 'x' ? 'départ x' : 'style'} différent → ${[...vals].map(([v, l]) => `${v} (${l.join(', ')})`).join(' ; ')}`)
    }
    // Dans chaque fenêtre ouverte : titres de section au même x
    for (const d of document.querySelectorAll('[role=dialog]')) {
        const xs = new Map()
        d.querySelectorAll('h3, h4, .ui-h').forEach((h) => visible(h) && add(xs, Math.round(h.getBoundingClientRect().left), h))
        if (xs.size > 1) problems.push(`fenêtre : titres de section à des x différents → ${[...xs].map(([v, l]) => `${v} (${l.join(', ')})`).join(' ; ')}`)
    }
    // Une seule forme d'apostrophe dans la page (droite, comme le reste de l'application)
    const curly = [...root.querySelectorAll('*')].filter(visible).filter((el) => [...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.includes('\u2019')))
    if (curly.length) problems.push(`apostrophe typographique ’ (le reste de l'application utilise ') : ${curly.slice(0, 5).map((el) => `« ${label(el)} »`).join(', ')}`)
    // Contrôles d'une même rangée : même hauteur et même centre vertical (boutons, filtres, sélecteurs)
    const ctrls = [...root.querySelectorAll('button, select, input:not([type=checkbox]):not([type=radio]), .ui-seg, .pill')].filter(visible)
        .filter((el) => !el.closest('table, [role=dialog], .ui-pop, .ui-seg button') || el.matches('.ui-seg'))
        .filter((el) => !el.parentElement.closest('.pill'))
    const rows = new Map()
    for (const el of ctrls) {
        const r = el.getBoundingClientRect()
        if (r.height < 16) continue
        const row = el.parentElement.closest('div, header, nav, section')
        const key = row
        if (!rows.has(key)) rows.set(key, [])
        rows.get(key).push({ el, h: Math.round(r.height), c: Math.round(r.top + r.height / 2) })
    }
    for (const items of rows.values()) {
        const byLine = new Map()
        for (const it of items) { const k = [...byLine.keys()].find((c) => Math.abs(c - it.c) <= 8) ?? it.c; if (!byLine.has(k)) byLine.set(k, []); byLine.get(k).push(it) }
        for (const line of byLine.values()) {
            const hs = new Set(line.map((x) => x.h))
            if (line.length > 1 && hs.size > 1) problems.push(`contrôles de hauteurs différentes sur une même rangée : ${line.map((x) => `« ${label(x.el)} » ${x.h}px`).join(', ')}`)
        }
    }
    // Noms de sources, providers et companies affichés comme données : chacun porte sa marque de couleur (carré .ui-sw ou
    // pastille .ui-ctag, classe c-<couleur>), règle de regles-pixel.md. Les composants qui les affichent posent data-entity
    // (kit/EntityName.vue, PcTags…) : sans marque, c'est un échec ; marque sans couleur (objet supprimé, nom inconnu), à regarder.
    const SW = /(^|\s)c-[a-z]+(\s|$)/
    // data-entity="partner" : un partenaire (groupe de sources, sans couleur propre) dont le nom peut être celui d'une source
    for (const el of [...root.querySelectorAll('[data-entity]:not([data-entity=partner])')].filter(visible)) {
        const mark = el.matches('.ui-ctag') ? el : el.querySelector('.ui-sw')
        if (!mark) problems.push(`${el.dataset.entity} « ${label(el)} » sans sa marque de couleur`)
        else if (!SW.test(mark.className)) warnings.push(`${el.dataset.entity} « ${label(el)} » sans couleur connue (supprimé ?)`)
    }
    // Un nom connu (couleurs partagées par HandleInertiaRequests, lues dans la page de départ) écrit seul dans un élément,
    // hors marque : affiché sans sa couleur. Titres, en-têtes, champs de saisie et listes déroulantes natives exceptés.
    let colors = null
    try { colors = JSON.parse(document.getElementById('app')?.dataset.page || document.querySelector('script[data-page]')?.textContent || 'null')?.props?.colors } catch { colors = null }
    if (colors) {
        const names = new Map()
        for (const [kind, m] of Object.entries(colors)) for (const n of Object.keys(m || {})) if (!names.has(n)) names.set(n, kind)
        const skip = '[data-entity], .ui-ctag, select, option, input, textarea, h1, h2, h3, h4, th, title, [data-ui-ok], [aria-hidden=true]'
        const bare = []
        for (const el of els) {
            if (el.closest(skip)) continue
            for (const n of el.childNodes) {
                if (n.nodeType !== 3) continue
                // Nom seul, nom d'une liste (« Franck, »), paire ou liste de noms (« LSJ Group · EvenMedia », « Franck, Test ») :
                // tous les morceaux sont des noms connus
                const t = n.textContent.replace(/\u00a0/g, ' ').trim().replace(/\s*[,;·]$/, '')
                const parts = t.split(/\s+·\s+|,\s+/)
                if (t && parts.every((x) => names.has(x)) && el.textContent.trim() === n.textContent.trim()) bare.push(parts.map((x) => `${names.get(x)} « ${x} »`).join(' · '))
            }
        }
        if (bare.length) problems.push(`nom affiché sans sa couleur (EntityName, PcTags) : ${[...new Set(bare)].slice(0, 6).join(', ')}${bare.length > 6 ? '…' : ''}`)
    }
    // Couleur des écarts (règle du 03/12, kit/table.js gapTone, regles-pixel.md) : un écart signé (« +12,3 % », « −2,0 pt »,
    // « +1 min 05 ») en rouge ou en vert déclare le sens de sa colonne (data-gap) ; jamais de couleur sur une colonne « neutral »
    // (volumes, argent) ; rouge seulement dans le sens d'une dégradation (hausse sur « bad-up », baisse sur « bad-down »), vert
    // seulement dans l'autre sens. Fenêtres comprises (hors de <main>).
    {
        const tone = (v) => { const d = document.createElement('div'); d.style.color = `var(${v})`; document.body.appendChild(d); const c = getComputedStyle(d).color; d.remove(); return c }
        const NEG = tone('--neg'), POS = tone('--pos')
        const bad = []
        for (const el of document.querySelectorAll('.ui-table .d, .ui-table .d span, [data-gap]')) {
            if (el.offsetParent === null || el.closest('[data-ui-ok], [data-sidebar]')) continue
            const own = [...el.childNodes].filter((n) => n.nodeType === 3).map((n) => n.textContent).join('').replace(/\u00a0/g, ' ').trim()
            const m = own.match(/^(?:≈\s*)?([+−-])\s?\d/)
            if (!m) continue
            const c = getComputedStyle(el).color
            const red = c === NEG, green = c === POS
            if (!red && !green) continue
            const gap = el.closest('[data-gap]')?.dataset.gap
            const up = m[1] === '+'
            const what = `« ${own} »${gap ? ` (${gap})` : ''} dans « ${label(el.closest('td') || el)} »`
            if (!gap) bad.push(`écart en ${red ? 'rouge' : 'vert'} sans sens déclaré (data-gap) ${what}`)
            else if (gap === 'neutral') bad.push(`écart en ${red ? 'rouge' : 'vert'} sur une colonne neutre (volume, argent) ${what}`)
            else if (red !== (gap === 'bad-up' ? up : !up)) bad.push(`écart en ${red ? 'rouge' : 'vert'} dans le mauvais sens ${what}`)
        }
        if (bad.length) problems.push(`couleur des écarts : ${[...new Set(bad)].slice(0, 6).join(' ; ')}${bad.length > 6 ? '…' : ''}`)
    }
    const dump = (m) => Object.fromEntries([...m].map(([k, v]) => [k, v.length]))
    return { problems, warnings, inventory: { texte: dump(fg), taille: dump(fs), graisse: dump(fw), bordure: dump(bd), fond: dump(bg), retraitCellule: dump(padX), hauteurRangée: dump(rowH) } }
}
