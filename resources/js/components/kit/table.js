/**
 * Règles communes aux tableaux du kit (ModelTable, ListTable) et aux tableaux écrits à la main.
 * NIL : une valeur absente (« — ») ou nulle sous toutes ses formes (0, 0,0, 0 %, 0 pt, 0 s, 0 min, 0 h, 0 h 00, 0 €, 0:00) : grisée (--tx-4, T8).
 */
export const NIL = /^(—|−?0(,0+)?( %| pt| s| min| h| h 00| €)?|0:00)$/
export const isNil = (v) => NIL.test(String(v ?? '—').trim())
