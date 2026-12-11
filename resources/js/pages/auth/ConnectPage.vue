<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import AuthCard from '@/components/AuthCard.vue';
import PhoneLoginPanel from '@/components/PhoneLoginPanel.vue';
import { consumePendingRedirect, rememberPendingRedirect } from '@/lib/pendingRedirect';
import { useAuthStore } from '@/stores/auth';

/**
 * Logging in with a phone where the user is logged in (`/connect`, short to type with a TV's remote control): the QR code
 * and the code are shown at once (`PhoneLoginPanel`), the device staying logged in unless "Remember me" is unchecked.
 * Like the login page, it goes back to the page given in `redirect`, remembered on the device, otherwise the home page.
 */
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

/** Checked by default: a TV is meant to stay logged in. */
const remember = ref(true);

const redirect = route.query.redirect;
if (typeof redirect === 'string') {
    rememberPendingRedirect(redirect);
}

async function onLoggedIn(): Promise<void> {
    await auth.fetchUser();
    await router.push(consumePendingRedirect() ?? { name: 'home' });
}
</script>

<template>
    <AuthCard :title="$t('auth.phoneLogin.button')">
        <PhoneLoginPanel :remember="remember" @logged-in="onLoggedIn" />
        <label class="mt-5 flex items-center justify-center gap-2 text-sm">
            <input v-model="remember" type="checkbox" class="rounded border-zinc-300 dark:border-zinc-700" />
            {{ $t('auth.login.remember') }}
        </label>

        <template #footer>
            <RouterLink :to="{ name: 'login', query: route.query }" class="font-medium text-brand-700 dark:text-brand-300 underline hover:text-brand-800 dark:hover:text-brand-200">
                {{ $t('auth.phoneLogin.withPassword') }}
            </RouterLink>
        </template>
    </AuthCard>
</template>
