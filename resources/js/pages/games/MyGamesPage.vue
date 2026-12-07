<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter, type LocationQueryRaw } from 'vue-router';
import { fetchGames } from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import CardListSection from '@/components/CardListSection.vue';
import GameCard from '@/components/GameCard.vue';
import ScrollingRow from '@/components/ScrollingRow.vue';
import SiteVersionNote from '@/components/SiteVersionNote.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { explorerPillClass } from '@/lib/buttons';
import { currentSiteVersion } from '@/lib/siteVersion';
import type { PaginatedResponse } from '@/types/api';
import type { Game, GameInvolvement, GameStatus } from '@/types/models';

/**
 * The games of the user in the language of the version of the site, laid out like the Explorer: filters as pills, then
 * a single list of cards, each telling the game's state. At the top, the user's part in the games: those they registered
 * for (organized by others), or those they organize (`show=organized`), one pill always checked; then their state
 * (`status`), a single pill checked at most, none meaning every state. The list grows a page at a time, "Show more"
 * adding the next one under the cards. Every state shows the ongoing games and those to come first, the soonest first,
 * then the past and cancelled ones, the most recent first: two lists of the API, the second following the first once
 * it is fully loaded. Default values stay out of the URL.
 */

type Involvement = Exclude<GameInvolvement, 'all'>;

const STATUS_FILTERS = ['ongoing', 'upcoming', 'past', 'cancelled'] as const satisfies readonly GameStatus[];
const INVOLVEMENTS = ['registered', 'organized'] as const satisfies readonly Involvement[];
const PAGE_SIZE = 12;

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
usePageTitle(() => t('games.mine.title'));

function queryValue<T extends string>(key: string, allowed: readonly T[], fallback: T): T {
    const value = route.query[key];

    return typeof value === 'string' && (allowed as readonly string[]).includes(value) ? (value as T) : fallback;
}

/** Changes the URL, which reloads the list. */
function pushQuery(changes: LocationQueryRaw): Promise<unknown> {
    return router.push({ query: { ...route.query, ...changes } });
}

const involvement = computed(() => queryValue<Involvement>('show', INVOLVEMENTS, 'registered'));
/** The state chosen, every state (`all`, no pill checked) by default. */
const statusChoice = computed(() => queryValue<GameStatus | 'all'>('status', STATUS_FILTERS, 'all'));

function chooseInvolvement(value: Involvement): void {
    void pushQuery({ show: value === 'registered' ? undefined : value });
}

/** Checks a pill of the state filter, or unchecks it, which shows every state. */
function toggleStatus(value: GameStatus, isChecked: boolean): void {
    void pushQuery({ status: isChecked ? value : undefined });
}

/**
 * The lists of the API shown one after the other: one per state chosen, the games to come before the finished ones,
 * each listed in its own order by the API.
 */
const segments = computed<GameStatus[][]>(() =>
    statusChoice.value === 'all' ? [['ongoing', 'upcoming'], ['past', 'cancelled']] : [[statusChoice.value]],
);

interface Segment {
    statuses: GameStatus[];
    games: Game[];
    page: number;
    lastPage: number;
    total: number;
}

const list = reactive({
    segments: [] as Segment[],
    isLoading: true,
    hasFailed: false,
    isLoadingMore: false,
    hasMoreFailed: false,
});
/** Number of the latest request, so that an answer to a former one (filters changed meanwhile) is ignored. */
let request = 0;

function fetchSegmentPage(statuses: GameStatus[], page: number): Promise<PaginatedResponse<Game>> {
    return fetchGames({ status: statuses, involvement: involvement.value, language: currentSiteVersion(), page, perPage: PAGE_SIZE });
}

/** The first page of every list is loaded at once, for the total; a list is shown once those before it are complete. */
async function reload(): Promise<void> {
    const current = ++request;
    list.isLoading = true;
    list.hasFailed = false;
    list.isLoadingMore = false;
    list.hasMoreFailed = false;
    try {
        const results = await Promise.all(segments.value.map((statuses) => fetchSegmentPage(statuses, 1)));
        if (current === request) {
            list.segments = results.map((result, index) => ({
                statuses: segments.value[index]!,
                games: result.data,
                page: result.meta.current_page,
                lastPage: result.meta.last_page,
                total: result.meta.total,
            }));
        }
    } catch {
        if (current === request) {
            list.hasFailed = true;
        }
    } finally {
        if (current === request) {
            list.isLoading = false;
        }
    }
}

/** The first list not fully loaded, whose next page "Show more" adds. */
const nextSegment = computed(() => list.segments.find((segment) => segment.page < segment.lastPage) ?? null);

async function loadMore(): Promise<void> {
    const segment = nextSegment.value;
    if (!segment || list.isLoadingMore) {
        return;
    }
    const current = ++request;
    list.isLoadingMore = true;
    list.hasMoreFailed = false;
    try {
        const result = await fetchSegmentPage(segment.statuses, segment.page + 1);
        if (current === request) {
            segment.games = [...segment.games, ...result.data];
            segment.page = result.meta.current_page;
            segment.lastPage = result.meta.last_page;
        }
    } catch {
        if (current === request) {
            list.hasMoreFailed = true;
        }
    } finally {
        if (current === request) {
            list.isLoadingMore = false;
        }
    }
}

/** Reloaded for other filters, or another version of the site (footer), whose language the games are in. */
watch([involvement, segments, () => currentSiteVersion()], reload, { immediate: true });

/** The games shown, as one paginated list for `CardListSection`: each list's, up to the first one not fully loaded. */
const result = computed<PaginatedResponse<Game> | null>(() => {
    if (list.segments.length === 0) {
        return null;
    }
    const games: Game[] = [];
    for (const segment of list.segments) {
        games.push(...segment.games);
        if (segment.page < segment.lastPage) {
            break;
        }
    }
    const total = list.segments.reduce((sum, segment) => sum + segment.total, 0);

    return {
        data: games,
        links: { first: null, last: null, prev: null, next: null },
        meta: { current_page: 1, last_page: 1, per_page: PAGE_SIZE, total, from: games.length ? 1 : null, to: games.length || null },
    };
});

const emptyMessage = computed(() => (statusChoice.value === 'all' ? t(`games.mine.empty.${involvement.value}`) : t('games.mine.empty.filtered')));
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

        <CardListSection
            class="mt-8"
            section-id="my-games"
            :title="$t('games.mine.listTitle')"
            :result="result"
            :is-loading="list.isLoading"
            :has-failed="list.hasFailed"
            :empty-message="emptyMessage"
            :paginated="false"
            :load-more="{ hasMore: nextSegment !== null, isLoading: list.isLoadingMore, hasFailed: list.hasMoreFailed }"
            @retry="reload"
            @more="loadMore"
        >
            <template #item="{ item }">
                <GameCard :game="item" :hide-organizer="involvement === 'organized'" />
            </template>
        </CardListSection>
    </AppLayout>
</template>
