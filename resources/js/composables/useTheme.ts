import { computed, ref } from 'vue';

/**
 * Thème : clair, sombre ou automatique (celui de l'ordinateur). Retenu dans ce navigateur (localStorage « theme ») :
 * plusieurs personnes utilisent le même compte, chacune garde sa préférence sur son poste. Automatique par défaut.
 * Il ne s'applique qu'aux pages refaites (config/ui.php) : les autres restent en clair tant qu'elles n'ont pas été refaites.
 * Le premier affichage est réglé dans la vue racine (app.blade.php) ; ensuite AppLayout appelle applyTheme à chaque page.
 */
export type ThemePref = 'light' | 'dark' | 'system';

function stored(): ThemePref {
    try {
        const v = localStorage.getItem('theme');
        return v === 'light' || v === 'dark' ? v : 'system';
    } catch {
        return 'system';
    }
}

const media = window.matchMedia('(prefers-color-scheme: dark)');
const systemDark = ref(media.matches);

export const themePref = ref<ThemePref>(stored());
export const isDark = computed(() => (themePref.value === 'system' ? systemDark.value : themePref.value === 'dark'));

let themed = false;
export function applyTheme(pageThemed: boolean): void {
    themed = pageThemed;
    document.documentElement.classList.toggle('dark', themed && isDark.value);
}

// L'ordinateur passe en sombre ou en clair : suivi tout de suite en mode automatique
media.addEventListener('change', (e) => {
    systemDark.value = e.matches;
    applyTheme(themed);
});

export function setTheme(pref: ThemePref): void {
    themePref.value = pref;
    try {
        if (pref === 'system') localStorage.removeItem('theme');
        else localStorage.setItem('theme', pref);
    } catch {
        // navigation privée : le choix vaut pour cette visite seulement
    }
    applyTheme(themed);
}
