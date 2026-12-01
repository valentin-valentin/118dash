// Numéro français au format E.164 (+33XXXXXXXXX) : même règle que App\Support\PhoneNumber::normalizeFr (côté serveur).
// Tolère espaces, points, tirets, parenthèses et les préfixes +33, 0033, 33, +33(0) ou 0. Renvoie null si invalide.
export function normalizeFr(input) {
    if (input === null || input === undefined) return null
    let value = String(input).trim().replace(/^(\+|00)?33\s*\(0\)/, '+33')
    const hasPlus = value.startsWith('+')
    const digits = value.replace(/\D/g, '')
    let national = null
    if (hasPlus) national = digits.startsWith('33') ? digits.slice(2) : null
    else if (digits.startsWith('0033')) national = digits.slice(4)
    else if (digits.length === 11 && digits.startsWith('33')) national = digits.slice(2)
    else if (digits.length === 10 && digits.startsWith('0')) national = digits.slice(1)
    else if (digits.length === 9) national = digits
    if (national !== null && national.length === 10 && national.startsWith('0')) national = national.slice(1)
    return national !== null && /^[1-9]\d{8}$/.test(national) ? `+33${national}` : null
}

// Liste collée (une colonne de tableur, des numéros séparés par saut de ligne, virgule, point-virgule ou tabulation) :
// même découpage que l'inscription côté serveur. Renvoie les numéros reconnus (sans doublon) et les lignes non reconnues.
export function splitNumbers(text) {
    const valid = new Set()
    const invalid = []
    for (const raw of String(text ?? '').split(/[\r\n,;\t]+/)) {
        const line = raw.replace(/^[ \t"']+|[ \t"']+$/g, '')
        if (!line) continue
        const n = normalizeFr(line)
        if (n) valid.add(n)
        else invalid.push(line)
    }
    return { valid: [...valid], invalid }
}
