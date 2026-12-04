<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';
import { fetchGames } from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import GameListRow from '@/components/GameListRow.vue';
import SiteVersionNote from '@/components/SiteVersionNote.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { explorerPillClass, secondaryButtonClass } from '@/lib/buttons';
import { listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import { currentSiteVersion } from '@/lib/siteVersion';
import type { Game, GameInvolvement, GameStatus } from '@/types/models';

/**
 * The games of the user in the language of the version of the site: those they registered for (organized by others),
 * or those they organize (`?show=organized`).
 * Two lists of lines: the ongoing and the games to come, the soonest first; then the past and cancelled ones (moved ones
 * included), the most recent first. Each list loads more games on demand.
 */
const { t } = useI18n();
const route = useRoute();
usePageTitle(() => t('games.mine.title'));

type Involvement = Exclude<GameInvolvement, 'all'>;
const involvements: Involvement[] = ['registered', 'organized'];
const involvement = computed<Involvement>(() => (route.query.show === 'organized' ? 'organized' : 'registered'));

/** A list of games of some states, growing a page at a time. */
function gameList(statuses: GameStatus[], perPage: number) {
    const list = reactive({
        games: [] as Game[],
        page: 0,
        lastPage: 1,
        status: 'loading' as 'loading' | 'loaded' | 'failed',
    });
    let request = 0;

    async function loadPage(page: number): Promise<void> {
        const current = ++request;
        list.status = 'loading';
        if (page === 1) {
            list.games = [];
        }
        try {
            const result = await fetchGames({ status: statuses, involvement: involvement.value, language: currentSiteVersion(), page, perPage });
            if (current !== request) {
                return;
            }
            list.games = [...list.games, ...result.data];
            list.page = result.meta.current_page;
            list.lastPage = result.meta.last_page;
            list.status = 'loaded';
        } catch {
            if (current === request) {
                list.status = 'failed';
            }
        }
    }

    return {
        list,
        reload: () => loadPage(1),
        loadMore: () => loadPage(list.page + 1),
        retry: () => loadPage(list.page + 1),
    };
}

const upcoming = gameList(['upcoming', 'ongoing'], 24);
const past = gameList(['past', 'cancelled'], 12);

/** Reloaded for another version of the site (footer), whose language the games are in. */
watch(
    [involvement, () => currentSiteVersion()],
    () => {
        void upcoming.reload();
        void past.reload();
    },
    { immediate: true },
);

const sections = computed(() => [
    {
        id: 'upcoming',
        title: t('games.mine.upcoming'),
        empty: involvement.value === 'organized' ? t('games.mine.upcomingEmpty.organized') : t('games.mine.upcomingEmpty.registered'),
        ...upcoming,
    },
    { id: 'past', title: t('games.mine.past'), empty: t('games.mine.pastEmpty'), ...past },
]);
</script>

<template>
    <AppLayout>
        <h1 class="mt-2 text-2xl font-semibold">{{ $t('games.mine.title') }}</h1>
        <SiteVersionNote class="mt-1" message="contentIn.games" />

        <nav class="mt-4 flex flex-wrap gap-2" :aria-label="$t('games.mine.involvementLabel')">
            <RouterLink
                v-for="choice in involvements"
                :key="choice"
                :to="{ query: { ...route.query, show: choice === 'registered' ? undefined : choice } }"
                :class="explorerPillClass(involvement === choice)"
                :aria-current="involvement === choice ? 'page' : undefined"
                replace
            >
                {{ $t(`games.mine.involvement.${choice}`) }}
            </RouterLink>
        </nav>

        <section
            v-for="section in sections"
            :key="section.id"
            class="mt-6"
            :class="listPanelClass"
            :aria-labelledby="`my-games-${section.id}-title`"
            :aria-busy="section.list.status === 'loading'"
        >
            <div :class="listPanelHeaderClass">
                <h2 :id="`my-games-${section.id}-title`" class="text-lg font-semibold">{{ section.title }}</h2>
                <RouterLink
                    v-if="section.id === 'upcoming' && involvement === 'organized'"
                    :to="{ name: 'games.prepare' }"
                    class="inline-flex items-center gap-1.5 text-sm font-medium text-brand-700 dark:text-brand-300 hover:underline"
                >
                    <AppIcon name="games" />
                    {{ $t('layout.header.prepareGame') }}
                </RouterLink>
            </div>

            <ul v-if="section.list.games.length" class="mt-2 divide-y divide-zinc-100 dark:divide-zinc-800">
                <li v-for="game in section.list.games" :key="game.id">
                    <GameListRow :game="game" with-date hide-registered />
                </li>
            </ul>
            <p v-else-if="section.list.status === 'loaded'" class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">{{ section.empty }}</p>

            <p v-if="section.list.status === 'loading'" class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>
            <p v-else-if="section.list.status === 'failed'" role="alert" class="mt-4 text-sm text-red-600 dark:text-red-400">
                {{ $t('games.mine.loadFailed') }}
                <button type="button" class="underline" @click="section.retry">{{ $t('common.retry') }}</button>
            </p>
            <button
                v-else-if="section.list.page < section.list.lastPage"
                type="button"
                class="mt-4"
                :class="secondaryButtonClass"
                @click="section.loadMore"
            >
                {{ $t('games.mine.more') }}
            </button>
        </section>
    </AppLayout>
</template>
