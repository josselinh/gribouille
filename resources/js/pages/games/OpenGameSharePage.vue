<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { openGameShareLink } from '@/api/games';
import AppLayout from '@/components/AppLayout.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { inSiteVersion } from '@/lib/siteVersion';

/**
 * Page opened from the share link of a private game: the user can see the game from then on (without being registered
 * for it), and lands on its page. Guests log in first (see the router).
 */
const route = useRoute();
const router = useRouter();
const { t } = useI18n();

const token = computed(() => String(route.params.token));
const status = ref<'loading' | 'not-found' | 'failed'>('loading');
usePageTitle(() => (status.value === 'not-found' ? t('sharing.invitation.invalid.title') : null));

async function open(): Promise<void> {
    status.value = 'loading';
    try {
        const game = await openGameShareLink(token.value);
        await router.replace(inSiteVersion({ name: 'games.show', params: { id: game.id } }, game.language));
    } catch (error) {
        status.value = isAxiosError(error) && error.response?.status === 404 ? 'not-found' : 'failed';
    }
}

watch(token, open, { immediate: true });
</script>

<template>
    <AppLayout>
        <p v-if="status === 'loading'" class="mt-4 text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>
        <div v-else-if="status === 'not-found'" class="mt-4">
            <h1 class="text-2xl font-semibold">{{ $t('sharing.invitation.invalid.title') }}</h1>
            <p class="mt-2 text-zinc-500 dark:text-zinc-400">{{ $t('sharing.invitation.invalid.description') }}</p>
        </div>
        <p v-else class="mt-4 text-red-600 dark:text-red-400">
            {{ $t('games.show.loadFailed') }}
            <button type="button" class="underline" @click="open">{{ $t('common.retry') }}</button>
        </p>
    </AppLayout>
</template>
