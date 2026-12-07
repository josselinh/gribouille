<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter, type LocationQueryRaw } from 'vue-router';
import { fetchGames } from '@/api/games';
import { fetchGroupCollection } from '@/api/groupCollections';
import { fetchWordGroup } from '@/api/wordGroups';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import GameCard from '@/components/GameCard.vue';
import ScrollingRow from '@/components/ScrollingRow.vue';
import SiteVersionNote from '@/components/SiteVersionNote.vue';
import SortControl from '@/components/SortControl.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { explorerPillClass, secondaryButtonClass } from '@/lib/buttons';
import { cardGridItemClass } from '@/lib/cards';
import { currentSiteVersion } from '@/lib/siteVersion';
import type { SortCriterion } from '@/lib/sorting';
import type { PaginatedResponse } from '@/types/api';
import type { Game, GameInvolvement, GameSort, GameStatus, SortDirection } from '@/types/models';

/**
 * The games the user can see in the language of the version of the site, laid out like the Explorer: filters as pills,
 * then the cards right under them, each telling the game's state. At the top, the search in the titles (`q`); a group
 * or collection page links to the games using it (`word_group`, `group_collection`), shown as a filter that can be
 * removed. Each filter has a single pill checked at most, none
 * meaning no filter: the user's part in the games (`show`: those they registered for, organized by others, or those
 * they organize; every game they can see, public ones included, by default), their state (`status`), the day they
 * start on (`date`) or the period (`from`, `to`, each optional, days included), in the device's time zone. Then the
 * sort (`sort`, `direction`): by date by default, the soonest first. The list grows a page at a time, "Show more" adding
 * the next one under the cards. By date, the soonest first, every state shows the ongoing games and those to come first,
 * then the past and cancelled ones, the most recent first: two lists of the API, the second following the first once it
 * is fully loaded. Default values stay out of the URL.
 */

type Involvement = Exclude<GameInvolvement, 'all'>;
/** How the date filter is given: one day, or a period. */
type DateMode = 'day' | 'period';

const STATUS_FILTERS = ['ongoing', 'upcoming', 'past', 'cancelled'] as const satisfies readonly GameStatus[];
const INVOLVEMENTS = ['registered', 'organized'] as const satisfies readonly Involvement[];
const DATE_MODES = ['day', 'period'] as const satisfies readonly DateMode[];
const SORTS = ['date', 'players', 'title'] as const satisfies readonly GameSort[];
/** Direction of each sort when none is chosen, matching `ListGamesRequest::direction()` for the games to come. */
const DEFAULT_DIRECTIONS: Record<GameSort, SortDirection> = { date: 'asc', players: 'desc', title: 'asc' };
const PAGE_SIZE = 12;
/** A day of a date field (`YYYY-MM-DD`). */
const DAY_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
usePageTitle(() => t('games.index.title'));

function queryValue<T extends string>(key: string, allowed: readonly T[], fallback: T): T {
    const value = route.query[key];

    return typeof value === 'string' && (allowed as readonly string[]).includes(value) ? (value as T) : fallback;
}

function queryDay(key: string): string | null {
    const value = route.query[key];

    return typeof value === 'string' && DAY_PATTERN.test(value) ? value : null;
}

/** Changes the URL, which reloads the list. */
function pushQuery(changes: LocationQueryRaw): Promise<unknown> {
    return router.push({ query: { ...route.query, ...changes } });
}

/** The user's part in the games, every game (`all`, no pill checked) by default. */
const involvement = computed(() => queryValue<GameInvolvement>('show', INVOLVEMENTS, 'all'));
/** The state chosen, every state (`all`, no pill checked) by default. */
const statusChoice = computed(() => queryValue<GameStatus | 'all'>('status', STATUS_FILTERS, 'all'));

/** The search in the titles, and its field. */
const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''));
const searchInput = ref(q.value);
watch(q, (value) => (searchInput.value = value));

/** The group or the collection whose games are listed, if any; a group wins over a collection. */
const itemFilter = computed<{ kind: 'word_group' | 'group_collection'; id: string } | null>(() => {
    const wordGroup = route.query.word_group;
    const groupCollection = route.query.group_collection;
    if (typeof wordGroup === 'string' && wordGroup !== '') {
        return { kind: 'word_group', id: wordGroup };
    }

    return typeof groupCollection === 'string' && groupCollection !== '' ? { kind: 'group_collection', id: groupCollection } : null;
});
/** The name of that group or collection, shown on its filter once loaded. */
const itemFilterName = ref<string | null>(null);
watch(
    itemFilter,
    async (filter) => {
        itemFilterName.value = null;
        if (!filter) {
            return;
        }
        try {
            const item = filter.kind === 'word_group' ? await fetchWordGroup(filter.id) : await fetchGroupCollection(filter.id);
            if (itemFilter.value?.id === filter.id) {
                itemFilterName.value = item.name;
            }
        } catch {
            /* The filter keeps its generic label. */
        }
    },
    { immediate: true },
);

function removeItemFilter(): void {
    void pushQuery({ word_group: undefined, group_collection: undefined });
}

function toggleInvolvement(value: Involvement, isChecked: boolean): void {
    void pushQuery({ show: isChecked ? value : undefined });
}

/** Checks a pill of the state filter, or unchecks it, which shows every state. */
function toggleStatus(value: GameStatus, isChecked: boolean): void {
    void pushQuery({ status: isChecked ? value : undefined });
}

/** The day, or the first and last days of the period, the games start in. */
const day = computed(() => queryDay('date'));
const fromDay = computed(() => (day.value ? null : queryDay('from')));
const toDay = computed(() => (day.value ? null : queryDay('to')));

/** The way of the date filter checked, kept while its days are still to be chosen; none when the URL has no day. */
const dateMode = ref<DateMode | null>(null);
watch(
    [day, fromDay, toDay],
    () => {
        if (day.value) {
            dateMode.value = 'day';
        } else if (fromDay.value || toDay.value) {
            dateMode.value = 'period';
        }
    },
    { immediate: true },
);

/** Checks a way of the date filter, or unchecks it, which removes the date filter; its days are chosen afresh. */
function toggleDateMode(value: DateMode, isChecked: boolean): void {
    dateMode.value = isChecked ? value : null;
    if (day.value || fromDay.value || toDay.value) {
        void pushQuery({ date: undefined, from: undefined, to: undefined });
    }
}

function chooseDay(key: 'date' | 'from' | 'to', value: string): void {
    void pushQuery({ [key]: DAY_PATTERN.test(value) ? value : undefined });
}

/** The start of a day (`YYYY-MM-DD`) in the device's time zone. */
function startOfDay(value: string): Date {
    const [year, month, date] = value.split('-').map(Number) as [number, number, number];

    return new Date(year, month - 1, date);
}

function nextDay(value: string): Date {
    const start = startOfDay(value);

    return new Date(start.getFullYear(), start.getMonth(), start.getDate() + 1);
}

/** The period the games start in: the day chosen, or from the first day of the period until the end of its last day. */
const period = computed<{ from?: Date; to?: Date }>(() => {
    if (day.value) {
        return { from: startOfDay(day.value), to: nextDay(day.value) };
    }

    return { from: fromDay.value ? startOfDay(fromDay.value) : undefined, to: toDay.value ? nextDay(toDay.value) : undefined };
});

/** The sort and its direction, in the URL except the default ones. */
const sort = computed(() => queryValue<GameSort>('sort', SORTS, 'date'));
const direction = computed(() => queryValue<SortDirection>('direction', ['asc', 'desc'], DEFAULT_DIRECTIONS[sort.value]));
const sortCriteria = computed<SortCriterion<GameSort>[]>(() =>
    SORTS.map((value) => ({
        value,
        label: t(`games.index.sorts.${value}`),
        directionLabels: { asc: t(`games.index.directions.${value}.asc`), desc: t(`games.index.directions.${value}.desc`) },
    })),
);

function chooseSort(option: GameSort, newDirection: SortDirection): Promise<unknown> {
    const isDefaultDirection = newDirection === DEFAULT_DIRECTIONS[option];

    return pushQuery({
        sort: option === 'date' && isDefaultDirection ? undefined : option,
        direction: isDefaultDirection ? undefined : newDirection,
    });
}

/**
 * The lists of the API shown one after the other. By date, the soonest first, over every state: the games to come,
 * the soonest first, then the finished ones, the most recent first. Otherwise a single list in the order chosen.
 */
const segments = computed<{ statuses: GameStatus[]; direction?: SortDirection }[]>(() => {
    if (statusChoice.value !== 'all') {
        return [{ statuses: [statusChoice.value], direction: direction.value }];
    }
    if (sort.value === 'date' && direction.value === 'asc') {
        return [{ statuses: ['ongoing', 'upcoming'], direction: 'asc' }, { statuses: ['past', 'cancelled'], direction: 'desc' }];
    }

    return [{ statuses: [...STATUS_FILTERS], direction: direction.value }];
});

interface Segment {
    statuses: GameStatus[];
    direction?: SortDirection;
    games: Game[];
    page: number;
    lastPage: number;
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

function fetchSegmentPage(segment: Pick<Segment, 'statuses' | 'direction'>, page: number): Promise<PaginatedResponse<Game>> {
    return fetchGames({
        status: segment.statuses,
        involvement: involvement.value === 'all' ? undefined : involvement.value,
        language: currentSiteVersion(),
        q: q.value,
        wordGroup: itemFilter.value?.kind === 'word_group' ? itemFilter.value.id : undefined,
        groupCollection: itemFilter.value?.kind === 'group_collection' ? itemFilter.value.id : undefined,
        ...period.value,
        sort: sort.value,
        direction: segment.direction,
        page,
        perPage: PAGE_SIZE,
    });
}

/** The first page of every list is loaded at once; a list is shown once those before it are complete. */
async function reload(): Promise<void> {
    const current = ++request;
    list.isLoading = true;
    list.hasFailed = false;
    list.isLoadingMore = false;
    list.hasMoreFailed = false;
    try {
        const results = await Promise.all(segments.value.map((segment) => fetchSegmentPage(segment, 1)));
        if (current === request) {
            list.segments = results.map((result, index) => ({
                ...segments.value[index]!,
                games: result.data,
                page: result.meta.current_page,
                lastPage: result.meta.last_page,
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
        const result = await fetchSegmentPage(segment, segment.page + 1);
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

/** Reloaded for other filters or another sort, or another version of the site (footer), whose language the games are in. */
watch([involvement, segments, sort, period, q, itemFilter, () => currentSiteVersion()], reload, { immediate: true });

/** The games shown: each list's, up to the first one not fully loaded; null before the first load. */
const result = computed<{ data: Game[] } | null>(() => {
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

    return { data: games };
});

const emptyMessage = computed(() =>
    statusChoice.value !== 'all' || period.value.from || period.value.to || q.value || itemFilter.value ? t('games.index.empty.filtered') : t(`games.index.empty.${involvement.value}`),
);

const dateInputClass =
    'rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 py-1 text-sm shadow-xs focus:border-brand-500 dark:focus:border-brand-400 focus:ring-1 focus:ring-brand-500 dark:focus:ring-brand-400 focus:outline-none';
</script>

<template>
    <AppLayout>
        <div class="mt-2 flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            <h1 class="text-2xl font-semibold">{{ $t('games.index.title') }}</h1>
            <RouterLink
                :to="{ name: 'games.prepare' }"
                class="inline-flex items-center gap-1.5 text-sm font-medium text-brand-700 dark:text-brand-300 hover:underline"
            >
                <AppIcon name="games" />
                {{ $t('layout.header.prepareGame') }}
            </RouterLink>
        </div>
        <SiteVersionNote class="mt-1" message="contentIn.games" />

        <form role="search" class="mt-4" @submit.prevent="pushQuery({ q: searchInput.trim() || undefined })">
            <label for="games-search" class="sr-only">{{ $t('games.index.search.label') }}</label>
            <div class="flex gap-2">
                <div class="relative w-full">
                    <AppIcon name="search" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-zinc-400 dark:text-zinc-500" />
                    <input
                        id="games-search"
                        v-model="searchInput"
                        type="search"
                        maxlength="255"
                        :placeholder="$t('games.index.search.placeholder')"
                        class="block w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 py-2 pr-3 pl-9 text-sm shadow-xs focus:border-brand-500 dark:focus:border-brand-400 focus:ring-1 focus:ring-brand-500 dark:focus:ring-brand-400 focus:outline-none"
                    />
                </div>
                <button type="submit" class="shrink-0 rounded-lg bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">
                    {{ $t('search.submit') }}
                </button>
            </div>
        </form>

        <div class="mt-4 flex flex-col gap-3">
            <!-- The group or collection whose games are listed, coming from its page. -->
            <p v-if="itemFilter" class="flex flex-wrap items-center gap-2 text-sm">
                <span class="text-zinc-500 dark:text-zinc-400">{{ $t(`games.index.itemFilter.${itemFilter.kind}`) }}</span>
                <span :class="explorerPillClass(true)">
                    {{ itemFilterName ?? $t(`games.index.itemFilter.unnamed.${itemFilter.kind}`) }}
                    <button type="button" class="-mr-1 rounded-full p-0.5 hover:bg-brand-700" :aria-label="$t('games.index.itemFilter.remove')" @click="removeItemFilter">
                        <AppIcon name="close" class="size-3.5!" />
                    </button>
                </span>
            </p>
            <!-- The user's part in the games, their state, their date, then the sort, each on its own line. -->
            <fieldset class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('games.index.involvementLabel') }}</legend>
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('games.index.filters.involvementPrefix') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <label v-for="choice in INVOLVEMENTS" :key="choice" :class="explorerPillClass(involvement === choice)">
                        <input
                            type="checkbox"
                            name="involvement"
                            class="sr-only"
                            :checked="involvement === choice"
                            @change="toggleInvolvement(choice, ($event.target as HTMLInputElement).checked)"
                        />
                        {{ $t(`games.index.involvement.${choice}`) }}
                    </label>
                </ScrollingRow>
            </fieldset>
            <fieldset class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('games.index.filters.status') }}</legend>
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('games.index.filters.statusPrefix') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <label v-for="filter in STATUS_FILTERS" :key="filter" :class="explorerPillClass(statusChoice === filter)">
                        <input
                            type="checkbox"
                            name="status"
                            class="sr-only"
                            :checked="statusChoice === filter"
                            @change="toggleStatus(filter, ($event.target as HTMLInputElement).checked)"
                        />
                        {{ $t(`games.index.statuses.${filter}`) }}
                    </label>
                </ScrollingRow>
            </fieldset>
            <fieldset class="flex min-w-0 max-w-full flex-wrap items-center gap-2">
                <legend class="sr-only">{{ $t('games.index.filters.date') }}</legend>
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('games.index.filters.datePrefix') }}</span>
                <label v-for="mode in DATE_MODES" :key="mode" :class="explorerPillClass(dateMode === mode)">
                    <input
                        type="checkbox"
                        name="date-mode"
                        class="sr-only"
                        :checked="dateMode === mode"
                        @change="toggleDateMode(mode, ($event.target as HTMLInputElement).checked)"
                    />
                    {{ $t(`games.index.dateModes.${mode}`) }}
                </label>
                <label v-if="dateMode === 'day'" class="flex items-center gap-1.5 text-sm">
                    <span class="sr-only">{{ $t('games.index.dateFields.day') }}</span>
                    <input type="date" :value="day ?? ''" :class="dateInputClass" @change="chooseDay('date', ($event.target as HTMLInputElement).value)" />
                </label>
                <template v-else-if="dateMode === 'period'">
                    <label class="flex items-center gap-1.5 text-sm">
                        {{ $t('games.index.dateFields.from') }}
                        <input
                            type="date"
                            :value="fromDay ?? ''"
                            :max="toDay ?? undefined"
                            :class="dateInputClass"
                            @change="chooseDay('from', ($event.target as HTMLInputElement).value)"
                        />
                    </label>
                    <label class="flex items-center gap-1.5 text-sm">
                        {{ $t('games.index.dateFields.to') }}
                        <input
                            type="date"
                            :value="toDay ?? ''"
                            :min="fromDay ?? undefined"
                            :class="dateInputClass"
                            @change="chooseDay('to', ($event.target as HTMLInputElement).value)"
                        />
                    </label>
                </template>
            </fieldset>
            <SortControl
                :criteria="sortCriteria"
                :sort="sort"
                :direction="direction"
                :default-directions="DEFAULT_DIRECTIONS"
                size="large"
                :legend="$t('games.index.filters.sort')"
                @sort="chooseSort"
            />
        </div>

        <!-- The cards right under the filters, without a section around them. -->
        <div class="mt-6" :aria-busy="list.isLoading">
            <p v-if="list.isLoading && !result" class="text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>
            <p v-else-if="list.hasFailed" role="alert" class="text-red-600 dark:text-red-400">
                {{ $t('common.listLoadFailed') }}
                <button type="button" class="underline" @click="reload">{{ $t('common.retry') }}</button>
            </p>
            <p v-else-if="result?.data.length === 0" class="text-zinc-500 dark:text-zinc-400">{{ emptyMessage }}</p>
            <template v-else-if="result">
                <ul class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3" :class="{ 'opacity-60': list.isLoading }" :aria-label="$t('games.index.title')">
                    <li v-for="game in result.data" :key="game.id" :class="cardGridItemClass">
                        <GameCard :game="game" :with-role="involvement === 'all'" :hide-organizer="involvement === 'organized'" />
                    </li>
                </ul>
                <div v-if="nextSegment || list.hasMoreFailed" class="mt-6 flex flex-col items-center gap-2">
                    <p v-if="list.hasMoreFailed" role="alert" class="text-red-600 dark:text-red-400">{{ $t('common.listLoadFailed') }}</p>
                    <button type="button" :class="secondaryButtonClass" :disabled="list.isLoadingMore" @click="loadMore">
                        {{ list.isLoadingMore ? $t('common.loading') : list.hasMoreFailed ? $t('common.retry') : $t('common.showMore') }}
                    </button>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
