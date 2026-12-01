<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { fr } from '@/layouts/auth/messages';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { store } from '@/routes/password/confirm';
</script>

<template>
    <AuthLayout title="Confirmer le mot de passe" description="Saisissez à nouveau votre mot de passe pour continuer.">
        <Head title="Confirmer le mot de passe" />

        <Form v-bind="store.form()" reset-on-success v-slot="{ errors, processing }" class="auth-form">
            <div class="auth-field">
                <label for="password" class="auth-lab">Mot de passe</label>
                <input
                    id="password"
                    class="ui-input"
                    :class="errors.password && 'bad'"
                    type="password"
                    name="password"
                    required
                    autofocus
                    autocomplete="current-password"
                    :aria-invalid="errors.password ? true : undefined"
                    :aria-describedby="errors.password ? 'password-err' : undefined"
                />
                <p v-if="errors.password" id="password-err" class="auth-err" role="alert">{{ fr(errors.password) }}</p>
            </div>

            <button
                type="submit"
                class="ui-btn primary auth-submit"
                :disabled="processing"
                :aria-busy="processing"
                data-test="confirm-password-button"
            >
                {{ processing ? 'Vérification…' : 'Confirmer' }}
            </button>
        </Form>
    </AuthLayout>
</template>
