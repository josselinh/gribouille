<script setup lang="ts">
import { RouterLink, useRoute } from 'vue-router';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { rememberPendingRedirect } from '@/lib/pendingRedirect';
import { useAuthStore } from '@/stores/auth';

/**
 * Highlighted message telling a visitor, or a user whose email is not confirmed, what the page needs, with the buttons
 * to log in and sign up, or to confirm the email address: the page is opened again afterwards.
 */
defineProps<{
    message: string;
}>();

const route = useRoute();
const auth = useAuthStore();

/** Signing up or confirming the email address leaves the page: it is opened again afterwards. */
function rememberThisPage(): void {
    rememberPendingRedirect(route.fullPath);
}
</script>

<template>
    <div
        class="flex flex-col gap-3 rounded-lg border border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-800/40 p-4 sm:flex-row sm:items-center sm:justify-between"
    >
        <p class="text-sm text-zinc-700 dark:text-zinc-300">{{ message }}</p>
        <div class="flex shrink-0 flex-wrap gap-2">
            <RouterLink v-if="auth.isAuthenticated" :to="{ name: 'verify-email' }" :class="primaryButtonClass" @click="rememberThisPage">
                {{ $t('auth.verifyEmail.title') }}
            </RouterLink>
            <template v-else>
                <RouterLink :to="{ name: 'login', query: { redirect: route.fullPath } }" :class="secondaryButtonClass">
                    {{ $t('guest.login') }}
                </RouterLink>
                <RouterLink :to="{ name: 'register' }" :class="primaryButtonClass" @click="rememberThisPage">
                    {{ $t('guest.register') }}
                </RouterLink>
            </template>
        </div>
    </div>
</template>
