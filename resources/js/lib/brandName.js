// Clé d'un nom de marque : la même règle que App\Support\BrandName::key (minuscules, sans accents, « & » → « et »,
// terminaisons web retirées, lettres et chiffres seuls). Sert seulement à chercher et à prévenir dans la page :
// la garde de clé qui compte est celle du serveur.
export function brandKey(name) {
    let s = String(name ?? '').trim().toLowerCase()
    s = s.replace(/œ/g, 'oe').replace(/æ/g, 'ae').replace(/ß/g, 'ss')
    s = s.normalize('NFD').replace(/\p{Mn}+/gu, '')
    s = s.replace(/&/g, ' et ').replace(/\.(fr|com|be|de|net|org|eu|io)\b/g, ' ')
    return s.replace(/[^a-z0-9]+/g, '')
}
