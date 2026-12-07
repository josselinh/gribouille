<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter, type LocationQueryRaw } from 'vue-router';
import { fetchGames } from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import CardListSection from '@/components/CardListSection.vue';
import GameCard from '@/components/GameCard.vue';
import ScrollingRow from '@/components/ScrollingRow.vue';
import SiteVersionNote from '@/components/SiteVersionNote.vue';
import { useLoadMoreList } from '@/composables/useLoadMoreList';
import { usePageTitle } from '@/composables/usePageTitle';
import { explorerPillClass } from '@/lib/buttons';
import { currentSiteVersion } from '@/lib/siteVersion';
import type { GameInvolvement, GameStatus } from '@/types/models';

/**
 * The games of the user in the language of the version of the site, laid out like the Explorer: filters as pills, then
 * the games as cards. At the top, the user's part in them: those they registered for (organized by others), or those
 * they organize (`show=organized`), one pill always checked; then their state (`status`: to come and ongoing, past
 * or cancelled, moved ones included), a single pill checked at most, none meaning every state. One state shows its full
 * list, a page at a time, "Show more" adding the next one under the cards; several show a preview of each, linking to
 * its full list. The games to come are listed the soonest first, the others the most recent first. Default values
 * stay out of the URL.
 */

/** A state filter, in the order of the pills, of the sections and in the URL. */
type StatusFilter = 'upcoming' | 'past' | 'cancelled';
type Involvement = Exclude<GameInvolvement, 'all'>;

const STATUS_FILTERS = ['upcoming', 'past', 'cancelled'] as const satisfies readonly StatusFilter[];
/** The states of the games each filter keeps. */
const STATUSES: Record<StatusFilter, GameStatus[]> = {
    upcoming: ['upcoming', 'ongoing'],
    past: ['past'],
    cancelled: ['cancelled'],
};
const INVOLVEMENTS = ['registered', 'organized'] as const satisfies readonly Involvement[];
/** With several states, each section shows a preview; one state shows its full list. */
const PREVIEW_SIZE = 6;
const PAGE_SIZE = 12;

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
usePageTitle(() => t('games.mine.title'));

function queryValue<T extends string>(key: string, allowed: readonly T[], fallback: T): T {
    const value = route.query[key];

    return typeof value === 'string' && (allowed as readonly string[]).includes(value) ? (value as T) : fallback;
}

/** Changes the URL, which reloads the lists. */
function pushQuery(changes: LocationQueryRaw): Promise<unknown> {
    return router.push({ query: { ...route.query, ...changes } });
}

const involvement = computed(() => queryValue<Involvement>('show', INVOLVEMENTS, 'registered'));
/** The state chosen, every state (`all`, no pill checked) by default. */
const statusChoice = computed(() => queryValue<StatusFilter | 'all'>('status', STATUS_FILTERS, 'all'));
/** The only state chosen, which shows its full list; null when every state is shown, each as a preview. */
const singleStatus = computed(() => (statusChoice.value === 'all' ? null : statusChoice.value));
const language = computed(() => currentSiteVersion());

function chooseInvolvement(value: Involvement): void {
    void pushQuery({ show: value === 'registered' ? undefined : value });
}

/** Checks a pill of the state filter, or unchecks it, which shows every state. */
function toggleStatus(value: StatusFilter, isChecked: boolean): void {
    void pushQuery({ status: isChecked ? value : undefined });
}

/** A section of the games in some states: its full list when it is the only state chosen, a preview otherwise. */
function gameList(filter: StatusFilter) {
    return useLoadMoreList(
        (page) =>
            singleStatus.value === null || singleStatus.value === filter
                ? fetchGames({
                      status: STATUSES[filter],
                      involvement: involvement.value,
                      language: language.value,
                      ...(singleStatus.value ? { page, perPage: PAGE_SIZE } : { page: 1, perPage: PREVIEW_SIZE }),
                  })
                : Promise.resolve(null),
        [involvement, singleStatus, language],
    );
}

const lists: Record<StatusFilter, ReturnType<typeof gameList>> = {
    upcoming: gameList('upcoming'),
    past: gameList('past'),
    cancelled: gameList('cancelled'),
};

const sections = computed(() =>
    STATUS_FILTERS.filter((filter) => singleStatus.value === null || singleStatus.value === filter).map((filter) => {
        const list = lists[filter];
        const total = list.result.value?.meta.total;

        return {
            filter,
            list,
            title: t(`games.mine.sections.${filter}`),
            empty: filter === 'upcoming' ? t(`games.mine.upcomingEmpty.${involvement.value}`) : t(`games.mine.empty.${filter}`),
            seeAll:
                singleStatus.value === null && total !== undefined && total > PREVIEW_SIZE
                    ? { label: t('games.mine.seeAll', { count: total }), to: { query: { ...route.query, status: filter } } }
                    : undefined,
            loadMore:
                singleStatus.value !== null
                    ? { hasMore: list.hasMore.value, isLoading: list.isLoadingMore.value, hasFailed: list.hasMoreFailed.value }
                    : undefined,
        };
    }),
);
</script>

<template>
    <AppLayout>
        <div class="mt-2 flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            <h1 class="text-2xl font-semibold">{{ $t('games.mine.title') }}</h1>
            <RouterLink
                :to="{ name: 'games.prepare' }"
                class="inline-flex items-center gap-1.5 text-sm font-medium text-brand-700 dark:text-brand-300 hover:underline"
            >
                <AppIcon name="games" />
                {{ $t('layout.header.prepareGame') }}
            </RouterLink>
        </div>
        <SiteVersionNote class="mt-1" message="contentIn.games" />

        <div class="mt-4 flex flex-col gap-3">
            <!-- The user's part in the games, then their state, each on its own line. -->
            <fieldset class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('games.mine.involvementLabel') }}</legend>
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('games.mine.filters.involvementPrefix') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <label v-for="choice in INVOLVEMENTS" :key="choice" :class="explorerPillClass(involvement === choice)">
                        <input
                            type="radio"
                            name="involvement"
                            class="sr-only"
                            :checked="involvement === choice"
                            @change="chooseInvolvement(choice)"
                        />
                        {{ $t(`games.mine.involvement.${choice}`) }}
                    </label>
                </ScrollingRow>
            </fieldset>
            <fieldset class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('games.mine.filters.status') }}</legend>
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('games.mine.filters.statusPrefix') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <label v-for="filter in STATUS_FILTERS" :key="filter" :class="explorerPillClass(statusChoice === filter)">
                        <input
                            type="checkbox"
                            name="status"
                            class="sr-only"
                            :checked="statusChoice === filter"
                            @change="toggleStatus(filter, ($event.target as HTMLInputElement).checked)"
                        />
                        {{ $t(`games.mine.statuses.${filter}`) }}
                    </label>
                </ScrollingRow>
            </fieldset>
        </div>

        <div class="mt-8 space-y-10">
            <CardListSection
                v-for="section in sections"
                :key="section.filter"
                :section-id="`my-games-${section.filter}`"
                :title="section.title"
                :result="section.list.result.value"
                :is-loading="section.list.isLoading.value"
                :has-failed="section.list.hasFailed.value"
                :empty-message="section.empty"
                :see-all="section.seeAll"
                :paginated="false"
                :load-more="section.loadMore"
                @retry="section.list.reload"
                @more="section.list.loadMore"
            >
                <template #item="{ item }">
                    <GameCard :game="item" :hide-organizer="involvement === 'organized'" />
                </template>
            </CardListSection>
        </div>
    </AppLayout>
</template>
