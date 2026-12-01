<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import { onMounted, onUnmounted, ref } from 'vue';
import { fr } from '@/layouts/auth/messages';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { store } from '@/routes/login';

defineProps<{
    status?: string;
    canResetPassword?: boolean;
    canRegister?: boolean;
}>();

// Trop d'essais (5 par minute pour une adresse) : Laravel répond 429 hors Inertia, qui ouvrirait sa fenêtre d'erreur ; on
// l'écrit sous l'adresse, comme les autres erreurs, avec le délai donné par le serveur
const throttled = ref('');
let off: (() => void) | undefined;
onMounted(() => {
    off = router.on('invalid', (e) => {
        if (e.detail.response.status !== 429) return;
        e.preventDefault();
        const s = Number(e.detail.response.headers?.['retry-after']);
        throttled.value = s > 0 ? `Trop de tentatives. Réessayez dans ${s} s.` : 'Trop de tentatives. Réessayez dans une minute.';
    });
});
onUnmounted(() => off?.());
</script>

<template>
    <AuthLayout title="Connexion">
        <Head title="Connexion" />

        <p v-if="status" class="ui-alert" role="status">{{ fr(status) }}</p>

        <Form
            v-bind="store.form()"
            :reset-on-success="['password']"
            v-slot="{ errors, processing }"
            class="auth-form"
            @start="throttled = ''"
        >
            <div class="auth-field">
                <label for="email" class="auth-lab">Adresse e-mail</label>
                <input
                    id="email"
                    class="ui-input"
                    :class="(throttled || errors.email) && 'bad'"
                    type="email"
                    name="email"
                    required
                    autofocus
                    autocomplete="username"
                    spellcheck="false"
                    :aria-invalid="throttled || errors.email ? true : undefined"
                    :aria-describedby="throttled || errors.email ? 'email-err' : undefined"
                />
                <p v-if="throttled || errors.email" id="email-err" class="auth-err" role="alert">{{ throttled || fr(errors.email) }}</p>
            </div>

            <div class="auth-field">
                <label for="password" class="auth-lab">Mot de passe</label>
                <input
                    id="password"
                    class="ui-input"
                    :class="errors.password && 'bad'"
                    type="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    :aria-invalid="errors.password ? true : undefined"
                    :aria-describedby="errors.password ? 'password-err' : undefined"
                />
                <p v-if="errors.password" id="password-err" class="auth-err" role="alert">{{ fr(errors.password) }}</p>
            </div>

            <label class="auth-check">
                <input type="checkbox" class="ui-check" name="remember" />
                Se souvenir de moi
            </label>

            <button
                type="submit"
                class="ui-btn primary auth-submit"
                :disabled="processing"
                :aria-busy="processing"
                data-test="login-button"
            >
                {{ processing ? 'Connexion…' : 'Se connecter' }}
            </button>
        </Form>
    </AuthLayout>
</template>
