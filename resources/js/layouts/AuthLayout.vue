<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { applyTheme } from '@/composables/useTheme';

/**
 * Cadre des pages hors compte (connexion, confirmation du mot de passe) : le logo du menu, une carte centrée, le titre.
 * Thème clair ou sombre comme les pages refaites (config/ui.php) : choix retenu dans ce navigateur, sinon celui de l'ordinateur.
 * Les champs de la page portent les classes ci-dessous (.auth-field, .auth-lab, .auth-err, .auth-submit…).
 */
defineProps<{
    title?: string;
    description?: string;
}>();

applyTheme(true);

// Focus sur le premier champ marqué autofocus, aussi après une navigation Inertia (l'attribut seul ne joue qu'au chargement)
const root = ref<HTMLElement | null>(null);
onMounted(() => root.value?.querySelector<HTMLInputElement>('[autofocus]')?.focus());
</script>

<template>
    <div ref="root" class="auth">
        <main class="auth-col">
            <div class="auth-brand"><span class="auth-logo">118</span>118dash</div>
            <section class="ui-card auth-card">
                <header class="auth-head">
                    <h1 class="auth-h1">{{ title }}</h1>
                    <p v-if="description" class="auth-desc">{{ description }}</p>
                </header>
                <slot />
            </section>
        </main>
    </div>
</template>

<style>
/* Carte ancrée en haut, à une hauteur fixe : un message d'erreur qui apparaît la grandit vers le bas, sans la faire bouger
   (centrée, elle remontait de 15 px, relecture du 2/12) */
.auth { min-height: 100svh; box-sizing: border-box; display: flex; align-items: flex-start; justify-content: center; padding: max(48px, 16vh) 16px 48px; background: var(--bg-side); color: var(--tx); font-family: var(--ui-font); font-size: 13.5px; line-height: 1.45; font-feature-settings: 'cv11' 1; }
.auth-col { width: 100%; max-width: 360px; display: flex; flex-direction: column; gap: 24px; }
/* Logo du menu (AppLayout .brand / .logo), un cran plus grand */
.auth-brand { align-self: center; display: flex; align-items: center; gap: 10px; color: var(--tx); font-weight: 600; font-size: 16px; letter-spacing: -0.01em; }
.auth-logo { width: 28px; height: 28px; border-radius: 8px; background: linear-gradient(135deg, #4f46e5, #6a62ee); color: #fff; font-size: 11px; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; }
.auth-card { padding: 28px; display: flex; flex-direction: column; gap: 22px; }
.auth-head { display: flex; flex-direction: column; gap: 4px; }
.auth-h1 { margin: 0; font-size: 20px; line-height: 28px; font-weight: 600; letter-spacing: -0.018em; }
.auth-desc { margin: 0; font-size: 13px; line-height: 19px; color: var(--tx-3); }

/* Formulaire : champs empilés, libellé au-dessus, erreur dessous en rouge du thème */
.auth-form { display: flex; flex-direction: column; gap: 16px; }
.auth-field { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
.auth-lab { font-size: 13px; line-height: 18px; font-weight: 500; color: var(--tx-2); }
.auth .ui-input { height: 34px; font-size: 13.5px; }
/* Champ rempli par le navigateur : le fond du thème (Chrome le passe en bleu clair, illisible en sombre) */
.auth .ui-input:-webkit-autofill { -webkit-text-fill-color: var(--tx); caret-color: var(--tx); box-shadow: inset 0 0 0 40px var(--bg), var(--shadow-1); }
.auth .ui-input:-webkit-autofill:focus { box-shadow: inset 0 0 0 40px var(--bg), 0 0 0 3px var(--acc-bg); }
.auth-err { margin: 0; font-size: 12.5px; line-height: 16px; color: var(--neg); }
.auth-check { display: inline-flex; align-items: center; gap: 8px; align-self: flex-start; font-size: 13px; color: var(--tx-2); cursor: pointer; }
.auth-submit.ui-btn { width: 100%; height: 34px; margin-top: 4px; justify-content: center; font-size: 13.5px; }
.auth .ui-alert { min-height: 0; padding: 9px 12px; }

@media (max-width: 480px) {
    .auth { align-items: flex-start; padding-top: 56px; }
    .auth-card { padding: 22px 20px; }
}
</style>
