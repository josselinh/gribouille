<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, type RouteLocationRaw } from 'vue-router';
import { fetchUser, type UserProfile } from '@/api/users';
import AppIcon, { type IconName } from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import LoadError from '@/components/LoadError.vue';
import SiteVersionNote from '@/components/SiteVersionNote.vue';
import UserAvatar from '@/components/UserAvatar.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useBreadcrumb } from '@/lib/breadcrumb';
import { intlLocale } from '@/lib/i18n';
import { currentSiteVersion } from '@/lib/siteVersion';
import { useAuthStore } from '@/stores/auth';

/**
 * A user's page: their avatar, name, registration date, and stat tiles. Most tiles are shortcuts to `/explore` or
 * `/games` pre-filtered on this user. On their own page, private items are included so the counts match the shortcuts.
 */
const route = useRoute();
const auth = useAuthStore();
const { t } = useI18n();

const userId = computed(() => String(route.params.id));
const isOwnPage = computed(() => userId.value === auth.user?.id);

const user = ref<UserProfile | null>(null);
const status = ref<'loading' | 'loaded' | 'not-found' | 'failed'>('loading');
useBreadcrumb(() => user.value?.name);
usePageTitle(() => (status.value === 'not-found' ? t('users.notFound') : user.value?.name));

/** The items in the language of the version of the site. */
const language = computed(() => currentSiteVersion());

async function loadUser(): Promise<void> {
    status.value = 'loading';
    try {
        user.value = await fetchUser(userId.value, language.value);
        status.value = 'loaded';
    } catch (error) {
        status.value = isAxiosError(error) && error.response?.status === 404 ? 'not-found' : 'failed';
    }
}

watch([userId, language], loadUser, { immediate: true });

const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));

const memberSince = computed(() => {
    if (!user.value?.created_at) {
        return null;
    }

    return new Intl.DateTimeFormat(intlLocale(), { month: 'long', year: 'numeric' }).format(new Date(user.value.created_at));
});

const statCards = computed<{ key: string; icon: IconName; label: string; value: number; to?: RouteLocationRaw }[]>(() => {
    if (!user.value) {
        return [];
    }
    const { id, stats } = user.value;

    return [
        {
            key: 'groupCollections',
            icon: 'group-collections',
            label: t('users.stats.groupCollections'),
            value: stats.group_collections_count,
            to: { name: 'explore', query: { type: 'group-collections', creator: id } },
        },
        {
            key: 'wordGroups',
            icon: 'word-groups',
            label: t('users.stats.wordGroups'),
            value: stats.word_groups_count,
            to: { name: 'explore', query: { type: 'word-groups', creator: id } },
        },
        {
            key: 'words',
            icon: 'contribute',
            label: t('users.stats.words'),
            value: stats.words_count,
        },
        {
            key: 'upcomingGames',
            icon: 'calendar',
            label: t('users.stats.upcomingGames'),
            value: stats.upcoming_games_count,
            to: { name: 'games.find', query: { organizer_id: id } },
        },
        {
            key: 'organizedGames',
            icon: 'games',
            label: t('users.stats.organizedGames'),
            value: stats.organized_games_count,
            to: { name: 'games.find', query: { organizer_id: id, status: 'all' } },
        },
        {
            key: 'playedGames',
            icon: 'play',
            label: t('users.stats.playedGames'),
            value: stats.played_games_count,
            to: { name: 'games.find', query: { player: id, status: 'past' } },
        },
    ];
});

const tileBaseClass = 'group flex flex-col justify-between rounded-xl border border-zinc-200 bg-white px-4 py-3 shadow-xs dark:border-zinc-800 dark:bg-zinc-900';
const tileLinkClass =
    'transition hover:border-brand-300 hover:bg-brand-50/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:hover:border-brand-700 dark:hover:bg-brand-950/30 dark:focus-visible:ring-brand-400';
</script>

<template>
    <AppLayout>
        <p v-if="status === 'loading'" class="mt-4 text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>

        <div v-else-if="status === 'not-found'" class="mt-4">
            <h1 class="text-2xl font-semibold">{{ $t('users.notFound') }}</h1>
        </div>

        <LoadError v-else-if="status === 'failed'" class="mt-4" :message="$t('users.loadFailed')" @retry="loadUser" />

        <template v-else-if="user">
            <div class="mt-2 flex items-center gap-4">
                <UserAvatar :user="user" size="lg" shape="rounded" />
                <div class="min-w-0">
                    <h1 class="truncate text-2xl font-semibold">{{ user.name }}</h1>
                    <p v-if="memberSince" class="mt-0.5 text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $t('users.memberSince', { date: memberSince }) }}
                    </p>
                    <SiteVersionNote class="mt-1" :message="isOwnPage ? 'contentIn.ownPage' : 'contentIn.user'" />
                </div>
            </div>

            <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3">
                <template v-for="stat in statCards" :key="stat.key">
                    <RouterLink v-if="stat.to" :to="stat.to" :class="[tileBaseClass, tileLinkClass]">
                        <div class="flex items-center justify-between gap-2 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                            <span class="flex items-center gap-1.5">
                                <AppIcon :name="stat.icon" class="size-3.5!" />
                                {{ stat.label }}
                            </span>
                            <AppIcon
                                name="chevron-right"
                                class="size-3.5! shrink-0 text-zinc-400 transition group-hover:translate-x-0.5 group-hover:text-brand-600 dark:text-zinc-500 dark:group-hover:text-brand-400"
                            />
                        </div>
                        <p class="mt-1 text-xl font-semibold tabular-nums">
                            {{ numberFormat.format(stat.value) }}
                        </p>
                    </RouterLink>

                    <div v-else :class="tileBaseClass">
                        <div class="flex items-center gap-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                            <AppIcon :name="stat.icon" class="size-3.5!" />
                            {{ stat.label }}
                        </div>
                        <p class="mt-1 text-xl font-semibold tabular-nums">
                            {{ numberFormat.format(stat.value) }}
                        </p>
                    </div>
                </template>
            </div>
        </template>
    </AppLayout>
</template>
