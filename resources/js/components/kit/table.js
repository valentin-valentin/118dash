/**
 * Règles communes aux tableaux du kit (ModelTable, ListTable) et aux tableaux écrits à la main.
 * NIL : une valeur absente (« — ») ou nulle sous toutes ses formes (0, 0,0, 0 %, 0 pt, 0 s, 0 min, 0 h, 0 h 00, 0 €, 0:00) : grisée (--tx-4, T8).
 */
export const NIL = /^(—|−?0(,0+)?( %| pt| s| min| h| h 00| €)?|0:00)$/
export const isNil = (v) => NIL.test(String(v ?? '—').trim())

/**
 * Couleur d'un écart (règle décidée le 03/12, docs/refonte/conventions.md) : une seule règle pour toutes les pages.
 * Chaque colonne déclare le sens de son chiffre (gap) :
 *   'bad-up'   : une hausse est une dégradation (perdus, non décrochés, attente, dégradés, médiocres, rejets, alertes, à vérifier,
 *                échecs de routage, numéros à corriger) ;
 *   'bad-down' : une baisse est une dégradation (part décrochée, score audio) ;
 *   'neutral'  : volume ou argent (appels, affichages, CA, reverse, bénéfice, durées, heures d'agents…) : jamais en couleur.
 * Seuil commun, celui du Dashboard : ±10 % de la valeur comparée, ou ±2 pt pour une part (pt: true), sur l'écart arrondi
 * comme il est affiché (1 décimale) ; pas de couleur sans valeur comparée, ni quand elle est nulle (écart en % impossible).
 * Rend la classe de la seconde ligne (.d) : 'bad' (rouge) pour une dégradation ; 'good' (vert) pour une amélioration, seulement
 * avec good: true (le Dashboard, seule page qui avait du vert) ; '' sinon. Mode « Valeur comparée » : pas de couleur (la page
 * n'appelle pas gapTone).
 */
export const GAP_MIN = { pct: 10, pt: 2 }
export function gapTone(gap, cur, prev, { pt = false, good = false } = {}) {
    if (gap !== 'bad-up' && gap !== 'bad-down') return ''
    const a = Number(cur)
    const b = Number(prev)
    if (cur == null || prev == null || !Number.isFinite(a) || !Number.isFinite(b)) return ''
    if (!pt && !(b > 0)) return ''
    const diff = Math.round((pt ? a - b : ((a - b) / b) * 100) * 10) / 10
    if (Math.abs(diff) < (pt ? GAP_MIN.pt : GAP_MIN.pct)) return ''
    const worse = gap === 'bad-up' ? diff > 0 : diff < 0
    return worse ? 'bad' : good ? 'good' : ''
}
