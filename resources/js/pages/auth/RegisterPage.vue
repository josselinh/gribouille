<script setup lang="ts">
import { RouterLink, useRouter } from 'vue-router';
import AuthCard from '@/components/AuthCard.vue';
import FormField from '@/components/FormField.vue';
import GoogleButton from '@/components/GoogleButton.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import { useForm } from '@/composables/useForm';
import { useGoogleAuthResult } from '@/composables/useGoogleAuthResult';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const router = useRouter();

const form = useForm({ name: '', email: '', password: '', password_confirmation: '' });
/** Why signing up with Google failed, if it did. */
const { error: googleError } = useGoogleAuthResult();

async function submit(): Promise<void> {
    const isSuccessful = await form.submit((data) => auth.register(data));

    if (isSuccessful) {
        await router.push({ name: 'verify-email' });
    } else {
        form.reset('password', 'password_confirmation');
    }
}
</script>

<template>
    <AuthCard :title="$t('auth.register.title')" :description="$t('auth.register.description')">
        <form class="space-y-4" novalidate @submit.prevent="submit">
            <FormField
                id="name"
                v-model="form.data.name"
                :label="$t('auth.fields.name')"
                autocomplete="nickname"
                :hint="$t('auth.fields.nameHint')"
                :error="form.errors.value.name"
                required
            />
            <FormField
                id="email"
                v-model="form.data.email"
                :label="$t('auth.fields.email')"
                type="email"
                autocomplete="email"
                :hint="$t('auth.fields.emailHint')"
                :error="form.errors.value.email"
                required
            />
            <FormField
                id="password"
                v-model="form.data.password"
                :label="$t('auth.fields.password')"
                type="password"
                autocomplete="new-password"
                :error="form.errors.value.password"
                required
            />
            <FormField
                id="password_confirmation"
                v-model="form.data.password_confirmation"
                :label="$t('auth.fields.passwordConfirmation')"
                type="password"
                autocomplete="new-password"
                :error="form.errors.value.password_confirmation"
                required
            />
            <PrimaryButton :is-loading="form.isProcessing.value">{{ $t('auth.register.submit') }}</PrimaryButton>
        </form>

        <div class="my-5 flex items-center gap-3 text-xs uppercase text-zinc-500 dark:text-zinc-400" aria-hidden="true">
            <span class="h-px flex-1 bg-zinc-200 dark:bg-zinc-800"></span>
            {{ $t('auth.google.or') }}
            <span class="h-px flex-1 bg-zinc-200 dark:bg-zinc-800"></span>
        </div>
        <p v-if="googleError" role="alert" class="mb-4 rounded-lg bg-red-50 dark:bg-red-950/40 px-3 py-2 text-sm text-red-700 dark:text-red-400">{{ googleError }}</p>
        <GoogleButton :label="$t('auth.google.continue')" />

        <template #footer>
            {{ $t('auth.register.alreadyRegistered') }}
            <RouterLink :to="{ name: 'login' }" class="font-medium text-brand-700 dark:text-brand-300 underline hover:text-brand-800 dark:hover:text-brand-200">{{ $t('auth.login.submit') }}</RouterLink>
        </template>
    </AuthCard>
</template>
