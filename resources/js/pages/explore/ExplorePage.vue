<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter, type LocationQueryRaw } from 'vue-router';
import { fetchGames } from '@/api/games';
import { fetchGroupCollectionSearchResults, fetchWordGroupSearchResults } from '@/api/search';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import GroupCollectionCard from '@/components/GroupCollectionCard.vue';
import CardListSection from '@/components/CardListSection.vue';
import GameCard from '@/components/GameCard.vue';
import ScrollingRow from '@/components/ScrollingRow.vue';
import SortControl from '@/components/SortControl.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { usePaginatedList } from '@/composables/usePaginatedList';
import { CONTENT_LOCALES, preferredContentLanguage } from '@/lib/contentLanguage';
import type { SortCriterion } from '@/lib/sorting';
import { useAuthStore } from '@/stores/auth';
import type { GameSort, Locale, SearchScope, SearchSort, SortDirection } from '@/types/models';

type TypeFilter = 'all' | 'word-groups' | 'group-collections' | 'games';
/** Language of the lists shown, or every language. */
type LanguageFilter = Locale | 'all';
/** A section of the page, each sorted on its own (`{section}_sort` and `{section}_direction` in the URL). */
type Section = 'groups' | 'collections' | 'games';

/** With "All", each section shows a preview; filtering on a type shows a full paginated list. */
const PREVIEW_SIZE = 6;
const PAGE_SIZE = 12;
const SCOPES = ['all', 'others', 'mine', 'favorites', 'shared'] as const satisfies readonly SearchScope[];
/** The user's own items and games, favorites and items shared with them: in every language by default. */
const PERSONAL_SCOPES: readonly SearchScope[] = ['mine', 'favorites', 'shared'];
const GAME_SORTS = ['date', 'seats', 'planned'] as const satisfies readonly GameSort[];
/**
 * Direction of each sort when none is chosen, matching `SearchSort::defaultDirection()` and, for the games to come,
 * `GameSort::defaultDirection()` (the past games are always the most recent first); left out of the URL.
 */
const DEFAULT_DIRECTIONS: Record<SearchSort | GameSort, SortDirection> = {
    recent: 'desc',
    popular: 'desc',
    largest: 'desc',
    name: 'asc',
    favorited: 'desc',
    shared: 'desc',
    date: 'asc',
    seats: 'desc',
    planned: 'desc',
};

/**
 * Sorts of the groups and collections offered with a view, matching `SearchScope::sorts()`: the favorites and the
 * items shared with the user have their own, the first being the default (`SearchScope::defaultSort()`).
 */
function itemSortsFor(show: SearchScope): SearchSort[] {
    return show === 'favorites'
        ? ['favorited', 'recent', 'name']
        : show === 'shared'
          ? ['shared', 'recent', 'name']
          : ['recent', 'popular', 'largest', 'name'];
}

const { t } = useI18n();
const auth = useAuthStore();

/**
 * Visitors (and users whose email is not verified, whom the API treats the same way) only see public items:
 * they have no own items, favorites or items shared with them to show.
 */
const isMember = computed(() => auth.isVerified);

const typeOptions = computed(() => [
    { value: 'all' as const, label: t('search.types.all') },
    { value: 'word-groups' as const, label: t('search.types.wordGroups') },
    { value: 'group-collections' as const, label: t('search.types.groupCollections') },
    { value: 'games' as const, label: t('search.types.games') },
]);
const languageOptions = computed(() => [
    ...CONTENT_LOCALES.map((value) => ({ value, label: t(`languages.names.${value}`) })),
    { value: 'all' as const, label: t('languages.filter.all') },
]);
const showOptions = computed(() => SCOPES.map((value) => ({ value, label: t(`search.show.${value}`) })));

/**
 * Without a search, the page is a catalogue to discover what other users share,
 * so it shows their groups, collections and games by default.
 */
function defaultShow(search: string): SearchScope {
    return search || !isMember.value ? 'all' : 'others';
}

/**
 * The user's content language by default (the interface's for a visitor), every language for the user's own
 * items, favorites and items shared with them, so that none seems lost; left out of the URL.
 */
function defaultLanguage(show: SearchScope): LanguageFilter {
    return PERSONAL_SCOPES.includes(show) ? 'all' : preferredContentLanguage();
}

const route = useRoute();
const router = useRouter();

function queryValue<T extends string>(key: string, allowed: readonly T[], fallback: T): T {
    const value = route.query[key];

    return typeof value === 'string' && (allowed as readonly string[]).includes(value) ? (value as T) : fallback;
}

const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''));
const type = computed(() => queryValue<TypeFilter>('type', ['all', 'word-groups', 'group-collections', 'games'], 'all'));
const show = computed(() => (isMember.value ? queryValue<SearchScope>('show', SCOPES, defaultShow(q.value)) : 'all'));
/** The catalogue: no search, and no list of the user's own items and games, favorites or items shared with them. */
const isCatalogue = computed(() => q.value === '' && !PERSONAL_SCOPES.includes(show.value));
const language = computed(() => queryValue<LanguageFilter>('lang', [...CONTENT_LOCALES, 'all'], defaultLanguage(show.value)));
const contentLanguage = computed(() => (language.value === 'all' ? null : language.value));

/**
 * The order of a section, in the URL (`{section}_sort`, `{section}_direction`) except the default one: the sorts it
 * offers, the first being the default, and choosing one, which goes back to its first page.
 */
function useSectionOrder<T extends SearchSort | GameSort>(section: Section, sorts: () => T[]) {
    const sort = computed(() => queryValue<T>(`${section}_sort`, sorts(), sorts()[0]!));
    const direction = computed(() => queryValue<SortDirection>(`${section}_direction`, ['asc', 'desc'], DEFAULT_DIRECTIONS[sort.value]));
    const criteria = computed<SortCriterion<T>[]>(() =>
        sorts().map((value) => ({
            value,
            label: t(`search.sorts.${value}`),
            directionLabels: { asc: t(`search.directions.${value}.asc`), desc: t(`search.directions.${value}.desc`) },
        })),
    );

    function choose(option: T, newDirection: SortDirection): Promise<unknown> {
        const isDefault = option === sorts()[0] && newDirection === DEFAULT_DIRECTIONS[option];

        return router.push({
            query: {
                ...route.query,
                page: undefined,
                [`${section}_sort`]: isDefault ? undefined : option,
                [`${section}_direction`]: isDefault || newDirection === DEFAULT_DIRECTIONS[option] ? undefined : newDirection,
            },
        });
    }

    return { sort, direction, criteria, choose };
}

const groupsOrder = useSectionOrder<SearchSort>('groups', () => itemSortsFor(show.value));
const collectionsOrder = useSectionOrder<SearchSort>('collections', () => itemSortsFor(show.value));
const gamesOrder = useSectionOrder<GameSort>('games', () => [...GAME_SORTS]);

usePageTitle(() => (q.value ? t('search.resultsFor', { q: q.value }) : t('search.title')));

const searchInput = ref(q.value);
watch(q, (value) => (searchInput.value = value));

/**
 * Updates the filters in the URL, which reloads the results; always goes back to the first pages.
 * Default values are left out of the URL: the default view depends on whether there is a search, and the
 * default language and sorts of the groups and collections on the view, so only a language chosen in the URL is kept
 * when the view changes, and a sort only when the new view offers it.
 */
function updateQuery(changes: LocationQueryRaw): Promise<unknown> {
    const query: LocationQueryRaw = {
        ...route.query,
        q: q.value || undefined,
        type: type.value,
        lang: route.query.lang === language.value ? language.value : undefined,
        show: show.value,
        ...changes,
        page: undefined,
        past_page: undefined,
    };
    const nextSearch = typeof query.q === 'string' ? query.q : '';
    const nextShow = (query.show as SearchScope | undefined) ?? defaultShow(nextSearch);
    if (query.type === 'all') {
        query.type = undefined;
    }
    if (query.lang === defaultLanguage(nextShow)) {
        query.lang = undefined;
    }
    if (query.show === defaultShow(nextSearch)) {
        query.show = undefined;
    }
    for (const section of ['groups', 'collections'] as const) {
        if (!itemSortsFor(nextShow).includes(query[`${section}_sort`] as SearchSort)) {
            query[`${section}_sort`] = undefined;
            query[`${section}_direction`] = undefined;
        }
    }

    return router.push({ query });
}

const wordGroups = usePaginatedList(
    (page) =>
        type.value === 'all' || type.value === 'word-groups'
            ? fetchWordGroupSearchResults({
                  q: q.value,
                  show: show.value,
                  language: contentLanguage.value,
                  sort: groupsOrder.sort.value,
                  direction: groupsOrder.direction.value,
                  page: type.value === 'all' ? 1 : page,
                  perPage: type.value === 'all' ? PREVIEW_SIZE : PAGE_SIZE,
              })
            : Promise.resolve(null),
    'page',
    [q, type, language, show, groupsOrder.sort, groupsOrder.direction],
);

const groupCollections = usePaginatedList(
    (page) =>
        type.value === 'all' || type.value === 'group-collections'
            ? fetchGroupCollectionSearchResults({
                  q: q.value,
                  show: show.value,
                  language: contentLanguage.value,
                  sort: collectionsOrder.sort.value,
                  direction: collectionsOrder.direction.value,
                  page: type.value === 'all' ? 1 : page,
                  perPage: type.value === 'all' ? PREVIEW_SIZE : PAGE_SIZE,
              })
            : Promise.resolve(null),
    'page',
    [q, type, language, show, collectionsOrder.sort, collectionsOrder.direction],
);

/** Games to come, in the view and with the chosen sort, then, with the Games type only, the past ones, most recent first. */
const upcomingGames = usePaginatedList(
    (page) =>
        type.value === 'all' || type.value === 'games'
            ? fetchGames({
                  q: q.value,
                  when: 'upcoming',
                  show: show.value,
                  language: contentLanguage.value,
                  sort: gamesOrder.sort.value,
                  direction: gamesOrder.direction.value,
                  page: type.value === 'all' ? 1 : page,
                  perPage: type.value === 'all' ? PREVIEW_SIZE : PAGE_SIZE,
              })
            : Promise.resolve(null),
    'page',
    [q, type, language, show, gamesOrder.sort, gamesOrder.direction],
);
const pastGames = usePaginatedList(
    (page) =>
        type.value === 'games'
            ? fetchGames({ q: q.value, when: 'past', show: show.value, language: contentLanguage.value, page, perPage: PAGE_SIZE })
            : Promise.resolve(null),
    'past_page',
    [q, type, language, show],
);

/** In preview mode ("All"), link to the full list of one type when there are more results. */
function seeAll(listType: Exclude<TypeFilter, 'all'>, total: number | undefined, label: string) {
    return type.value === 'all' && total !== undefined && total > PREVIEW_SIZE
        ? { label, to: { query: { ...route.query, type: listType, page: undefined } } }
        : undefined;
}

const pillClass = (isActive: boolean) =>
    [
        'touch-target shrink-0 cursor-pointer whitespace-nowrap rounded-full border px-3 py-1 text-sm transition',
        isActive ? 'border-brand-600 bg-brand-600 text-white' : 'border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 hover:bg-zinc-50 dark:hover:bg-zinc-800',
    ].join(' ');
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-semibold">
            {{ q ? $t('search.resultsFor', { q }) : $t('search.title') }}
        </h1>
        <p v-if="isCatalogue" class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
            {{ type === 'games' ? $t('search.games.catalogueDescription') : $t('search.catalogueDescription') }}
        </p>

        <form role="search" class="mt-4" @submit.prevent="updateQuery({ q: searchInput.trim() || undefined })">
            <label for="search" class="sr-only">{{ $t('layout.header.searchLabel') }}</label>
            <div class="flex gap-2">
                <div class="relative w-full">
                    <AppIcon name="search" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-zinc-400 dark:text-zinc-500" />
                    <input
                        id="search"
                        v-model="searchInput"
                        type="search"
                        :placeholder="$t('search.placeholder')"
                        class="block w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 py-2 pr-3 pl-9 text-sm shadow-xs focus:border-brand-500 dark:focus:border-brand-400 focus:ring-1 focus:ring-brand-500 dark:focus:ring-brand-400 focus:outline-none"
                    />
                </div>
                <button
                    type="submit"
                    class="shrink-0 rounded-lg bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700"
                >
                    {{ $t('search.submit') }}
                </button>
            </div>
        </form>

        <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:gap-x-8">
            <fieldset class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('search.filters.type') }}</legend>
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('search.filters.typePrefix') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <label v-for="option in typeOptions" :key="option.value" :class="pillClass(type === option.value)">
                        <input
                            type="radio"
                            name="type"
                            class="sr-only"
                            :checked="type === option.value"
                            @change="updateQuery({ type: option.value })"
                        />
                        {{ option.label }}
                    </label>
                </ScrollingRow>
            </fieldset>
            <fieldset class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('languages.filter.label') }}</legend>
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('languages.filter.prefix') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <label v-for="option in languageOptions" :key="option.value" :class="pillClass(language === option.value)">
                        <input
                            type="radio"
                            name="lang"
                            class="sr-only"
                            :checked="language === option.value"
                            @change="updateQuery({ lang: option.value })"
                        />
                        {{ option.label }}
                    </label>
                </ScrollingRow>
            </fieldset>
            <fieldset v-if="isMember" class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('search.filters.show') }}</legend>
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('search.filters.showPrefix') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <label v-for="option in showOptions" :key="option.value" :class="pillClass(show === option.value)">
                        <input
                            type="radio"
                            name="show"
                            class="sr-only"
                            :checked="show === option.value"
                            @change="updateQuery({ show: option.value })"
                        />
                        {{ option.label }}
                    </label>
                </ScrollingRow>
            </fieldset>
        </div>

        <div class="mt-8 space-y-10">
            <CardListSection
                v-if="type === 'all' || type === 'games'"
                section-id="upcoming-games"
                :title="type === 'games' ? $t('search.games.upcoming') : $t('search.types.games')"
                :result="upcomingGames.result.value"
                :is-loading="upcomingGames.isLoading.value"
                :has-failed="upcomingGames.hasFailed.value"
                :empty-message="$t('search.games.empty')"
                :see-all="seeAll('games', upcomingGames.result.value?.meta.total, $t('search.seeAll.games', { count: upcomingGames.result.value?.meta.total ?? 0 }))"
                :paginated="type === 'games'"
                @retry="upcomingGames.reload"
            >
                <template #actions>
                    <SortControl
                        :criteria="gamesOrder.criteria.value"
                        :sort="gamesOrder.sort.value"
                        :direction="gamesOrder.direction.value"
                        :default-directions="DEFAULT_DIRECTIONS"
                        :legend="$t('search.filters.sortGames')"
                        @sort="gamesOrder.choose"
                    />
                </template>
                <template #item="{ item }">
                    <GameCard :game="item" />
                </template>
            </CardListSection>

            <CardListSection
                v-if="type === 'games' && pastGames.result.value?.meta.total"
                section-id="past-games"
                :title="$t('search.games.past')"
                :result="pastGames.result.value"
                :is-loading="pastGames.isLoading.value"
                :has-failed="pastGames.hasFailed.value"
                :paginated="true"
                page-param="past_page"
                @retry="pastGames.reload"
            >
                <template #item="{ item }">
                    <GameCard :game="item" />
                </template>
            </CardListSection>

            <CardListSection
                v-if="type === 'all' || type === 'word-groups'"
                section-id="word-groups"
                :title="$t('search.types.wordGroups')"
                :result="wordGroups.result.value"
                :is-loading="wordGroups.isLoading.value"
                :has-failed="wordGroups.hasFailed.value"
                :empty-message="$t('wordGroups.search.empty')"
                :see-all="seeAll('word-groups', wordGroups.result.value?.meta.total, $t('search.seeAll.wordGroups', { count: wordGroups.result.value?.meta.total ?? 0 }))"
                :paginated="type !== 'all'"
                @retry="wordGroups.reload"
            >
                <template #actions>
                    <SortControl
                        :criteria="groupsOrder.criteria.value"
                        :sort="groupsOrder.sort.value"
                        :direction="groupsOrder.direction.value"
                        :default-directions="DEFAULT_DIRECTIONS"
                        :legend="$t('search.filters.sortWordGroups')"
                        @sort="groupsOrder.choose"
                    />
                </template>
                <template #item="{ item }">
                    <WordGroupCard :word-group="item" />
                </template>
            </CardListSection>

            <CardListSection
                v-if="type === 'all' || type === 'group-collections'"
                section-id="group-collections"
                :title="$t('search.types.groupCollections')"
                :result="groupCollections.result.value"
                :is-loading="groupCollections.isLoading.value"
                :has-failed="groupCollections.hasFailed.value"
                :empty-message="$t('search.emptyGroupCollections')"
                :see-all="
                    seeAll(
                        'group-collections',
                        groupCollections.result.value?.meta.total,
                        $t('search.seeAll.groupCollections', { count: groupCollections.result.value?.meta.total ?? 0 }),
                    )
                "
                :paginated="type !== 'all'"
                @retry="groupCollections.reload"
            >
                <template #actions>
                    <SortControl
                        :criteria="collectionsOrder.criteria.value"
                        :sort="collectionsOrder.sort.value"
                        :direction="collectionsOrder.direction.value"
                        :default-directions="DEFAULT_DIRECTIONS"
                        :legend="$t('search.filters.sortGroupCollections')"
                        @sort="collectionsOrder.choose"
                    />
                </template>
                <template #item="{ item }">
                    <GroupCollectionCard :group-collection="item" />
                </template>
            </CardListSection>
        </div>
    </AppLayout>
</template>
