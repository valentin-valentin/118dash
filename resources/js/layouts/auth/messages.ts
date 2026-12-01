/**
 * Messages de Laravel et Fortify sur les pages de connexion, en français (l'application tourne en anglais, sans fichiers de
 * langue). Un message inconnu est montré tel quel.
 */
const known: [RegExp, string | ((m: RegExpMatchArray) => string)][] = [
    [/^These credentials do not match our records\.$/, 'Adresse e-mail ou mot de passe incorrect.'],
    [/^Too many login attempts\. Please try again in (\d+) seconds?\.$/, (m) => `Trop de tentatives. Réessayez dans ${m[1]} s.`],
    [/^The provided password was incorrect\.$/, 'Mot de passe incorrect.'],
    [/^The email field is required\.$/, 'Saisissez votre adresse e-mail.'],
    [/^The email field must be a valid email address\.$/, 'Adresse e-mail invalide.'],
    [/^The password field is required\.$/, 'Saisissez votre mot de passe.'],
];

export function fr(message?: string): string {
    if (!message) return '';
    for (const [re, out] of known) {
        const m = message.match(re);
        if (m) return typeof out === 'string' ? out : out(m);
    }
    return message;
}
