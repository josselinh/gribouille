<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import AppIcon from '@/components/AppIcon.vue';
import AuthCard from '@/components/AuthCard.vue';
import FormField from '@/components/FormField.vue';
import GoogleButton from '@/components/GoogleButton.vue';
import PhoneLoginPanel from '@/components/PhoneLoginPanel.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import StatusMessage from '@/components/StatusMessage.vue';
import { useForm } from '@/composables/useForm';
import { useGoogleAuthResult } from '@/composables/useGoogleAuthResult';
import { secondaryButtonClass } from '@/lib/buttons';
import { consumeHistoryStatus } from '@/lib/historyStatus';
import { consumePendingRedirect, rememberPendingRedirect } from '@/lib/pendingRedirect';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const form = useForm({ email: '', password: '', remember: false });
/** E.g. the confirmation that the account was deleted. */
const status = consumeHistoryStatus();
/** Why logging in with Google failed, if it did. */
const { error: googleError } = useGoogleAuthResult();

/**
 * Logging in goes back to the page the user was on: the one given in the `redirect` query (the header's link, a
 * page that needs an account), remembered on the device at once so that registering or resetting the password
 * from here, which go through an email opened in another tab, also lead back to it (`@/lib/pendingRedirect`
 * only keeps internal paths, to avoid open redirects). Without one, the page remembered when the visitor chose
 * to register, otherwise the home page.
 */
const redirect = route.query.redirect;
if (typeof redirect === 'string') {
    rememberPendingRedirect(redirect);
}

async function submit(): Promise<void> {
    const isSuccessful = await form.submit((data) => auth.login(data));

    if (isSuccessful) {
        await goBack();
    } else {
        form.reset('password');
    }
}

/** Logging in with a phone where the user is logged in, handy on a TV (`PhoneLoginPanel`). */
const isPhoneLoginShown = ref(false);

async function onPhoneLogin(): Promise<void> {
    await auth.fetchUser();
    await goBack();
}

async function goBack(): Promise<void> {
    await router.push(consumePendingRedirect() ?? { name: 'home' });
}
</script>

<template>
    <AuthCard :title="$t('auth.login.title')" :description="$t('auth.login.description')">
        <StatusMessage :message="status" />
        <form class="space-y-4" novalidate @submit.prevent="submit">
            <FormField
                id="email"
                v-model="form.data.email"
                :label="$t('auth.fields.email')"
                type="email"
                autocomplete="email"
                :error="form.errors.value.email"
                required
            />
            <FormField
                id="password"
                v-model="form.data.password"
                :label="$t('auth.fields.password')"
                type="password"
                autocomplete="current-password"
                :error="form.errors.value.password"
                required
            />
            <div class="flex items-center justify-between text-sm">
                <label class="flex items-center gap-2">
                    <input v-model="form.data.remember" type="checkbox" class="rounded border-zinc-300 dark:border-zinc-700" />
                    {{ $t('auth.login.remember') }}
                </label>
                <RouterLink :to="{ name: 'forgot-password' }" class="text-zinc-600 dark:text-zinc-400 underline hover:text-zinc-900 dark:hover:text-zinc-100">
                    {{ $t('auth.login.forgotPassword') }}
                </RouterLink>
            </div>
            <PrimaryButton :is-loading="form.isProcessing.value">{{ $t('auth.login.submit') }}</PrimaryButton>
        </form>

        <div class="my-5 flex items-center gap-3 text-xs uppercase text-zinc-500 dark:text-zinc-400" aria-hidden="true">
            <span class="h-px flex-1 bg-zinc-200 dark:bg-zinc-800"></span>
            {{ $t('auth.google.or') }}
            <span class="h-px flex-1 bg-zinc-200 dark:bg-zinc-800"></span>
        </div>
        <p v-if="googleError" role="alert" class="mb-4 rounded-lg bg-red-50 dark:bg-red-950/40 px-3 py-2 text-sm text-red-700 dark:text-red-400">{{ googleError }}</p>
        <GoogleButton :label="$t('auth.google.continue')" />
        <div class="mt-3">
            <div v-if="isPhoneLoginShown" class="rounded-lg border border-zinc-200 dark:border-zinc-800 p-4">
                <PhoneLoginPanel :remember="form.data.remember" @logged-in="onPhoneLogin" />
                <p class="mt-3 text-center text-xs text-zinc-500 dark:text-zinc-400">{{ $t('auth.phoneLogin.rememberHint') }}</p>
            </div>
            <button v-else type="button" :class="[secondaryButtonClass, 'w-full']" @click="isPhoneLoginShown = true">
                <AppIcon name="phone" />
                {{ $t('auth.phoneLogin.button') }}
            </button>
        </div>

        <template #footer>
            {{ $t('auth.login.noAccount') }}
            <RouterLink :to="{ name: 'register' }" class="font-medium text-brand-700 dark:text-brand-300 underline hover:text-brand-800 dark:hover:text-brand-200">{{ $t('auth.login.register') }}</RouterLink>
        </template>
    </AuthCard>
</template>
