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
import WordGroupCard from '@/components/WordGroupCard.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { usePaginatedList } from '@/composables/usePaginatedList';
import { CONTENT_LOCALES, preferredContentLanguage } from '@/lib/contentLanguage';
import { useAuthStore } from '@/stores/auth';
import type { GameScope, GameSort, Locale, SearchScope, SearchSort, SortDirection } from '@/types/models';

type TypeFilter = 'all' | 'word-groups' | 'group-collections' | 'games';
/** The "Show" filter: of groups and collections, or of games. */
type ShowFilter = SearchScope | GameScope;
/** The sort: of groups and collections, or of games. */
type SortFilter = SearchSort | GameSort;
/** Language of the lists shown, or every language. */
type LanguageFilter = Locale | 'all';

/** With "All", each section shows a preview; filtering on a type shows a full paginated list. */
const PREVIEW_SIZE = 6;
const PAGE_SIZE = 12;
const SCOPES = ['all', 'others', 'mine', 'favorites', 'shared'] as const satisfies readonly SearchScope[];
/** The user's own items, favorites and items shared with them: in every language by default. */
const PERSONAL_SCOPES: readonly SearchScope[] = ['mine', 'favorites', 'shared'];
const SORTS = ['recent', 'popular', 'largest', 'name', 'favorited', 'shared'] as const satisfies readonly SearchSort[];
/** Games: every game neither cancelled nor suspended, or the user's own (organized, registered for) in every state. */
const GAME_SCOPES = ['all', 'organized', 'registered'] as const satisfies readonly GameScope[];
const PERSONAL_GAME_SCOPES: readonly ShowFilter[] = ['organized', 'registered'];
const GAME_SORTS = ['date', 'seats'] as const satisfies readonly GameSort[];
/**
 * Direction of each sort when none is chosen, matching `SearchSort::defaultDirection()` and, for the games to come,
 * `GameSort::defaultDirection()` (the past games are always the most recent first); left out of the URL.
 */
const DEFAULT_DIRECTIONS: Record<SortFilter, SortDirection> = {
    recent: 'desc',
    popular: 'desc',
    largest: 'desc',
    name: 'asc',
    favorited: 'desc',
    shared: 'desc',
    date: 'asc',
    seats: 'desc',
};

/**
 * Sorts offered with a scope, matching `SearchScope::sorts()`: the date of the favorite or of the sharing only in their
 * lists; the games' own sorts for games.
 */
function sortsFor(show: ShowFilter, isGames: boolean): SortFilter[] {
    if (isGames) {
        return [...GAME_SORTS];
    }

    return SORTS.filter((sort) => (sort === 'favorited' ? show === 'favorites' : sort === 'shared' ? show === 'shared' : true));
}

/** Sort used when none is chosen, matching `SearchScope::defaultSort()`, the date for games; left out of the URL. */
function defaultSort(show: ShowFilter, isGames: boolean): SortFilter {
    return isGames ? 'date' : show === 'favorites' ? 'favorited' : show === 'shared' ? 'shared' : 'recent';
}

function scopesFor(isGames: boolean): readonly ShowFilter[] {
    return isGames ? GAME_SCOPES : SCOPES;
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
const showOptions = computed(() => scopesFor(isGames.value).map((value) => ({ value, label: t(`search.show.${value}`) })));
const sortOptions = computed(() => sortsFor(show.value, isGames.value).map((value) => ({ value, label: t(`search.sorts.${value}`) })));

/**
 * Without a search, the page is a catalogue to discover what other users share,
 * so it shows their groups and collections by default.
 */
function defaultShow(search: string, isGames: boolean): ShowFilter {
    return search || isGames || !isMember.value ? 'all' : 'others';
}

function isPersonal(show: ShowFilter): boolean {
    return PERSONAL_SCOPES.includes(show as SearchScope) || PERSONAL_GAME_SCOPES.includes(show);
}

/**
 * The user's content language by default (the interface's for a visitor), every language for the user's own
 * items, favorites and items shared with them, so that none seems lost; left out of the URL.
 */
function defaultLanguage(show: ShowFilter): LanguageFilter {
    return isPersonal(show) ? 'all' : preferredContentLanguage();
}

const route = useRoute();
const router = useRouter();

function queryValue<T extends string>(key: string, allowed: readonly T[], fallback: T): T {
    const value = route.query[key];

    return typeof value === 'string' && (allowed as readonly string[]).includes(value) ? (value as T) : fallback;
}

const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''));
const type = computed(() => queryValue<TypeFilter>('type', ['all', 'word-groups', 'group-collections', 'games'], 'all'));
const isGames = computed(() => type.value === 'games');
const show = computed(() =>
    isMember.value ? queryValue<ShowFilter>('show', scopesFor(isGames.value), defaultShow(q.value, isGames.value)) : 'all',
);
/** The catalogue: no search, and no list of the user's own items, favorites, items shared with them or games. */
const isCatalogue = computed(() => q.value === '' && !isPersonal(show.value));
const language = computed(() => queryValue<LanguageFilter>('lang', [...CONTENT_LOCALES, 'all'], defaultLanguage(show.value)));
const sort = computed(() => queryValue<SortFilter>('sort', sortsFor(show.value, isGames.value), defaultSort(show.value, isGames.value)));
const direction = computed(() => queryValue<SortDirection>('direction', ['asc', 'desc'], DEFAULT_DIRECTIONS[sort.value]));

/** Choosing a sort applies its natural direction; choosing the active one again reverses it. */
function chooseSort(option: SortFilter): Promise<unknown> {
    return updateQuery(
        option === sort.value
            ? { direction: direction.value === 'asc' ? 'desc' : 'asc' }
            : { sort: option, direction: DEFAULT_DIRECTIONS[option] },
    );
}

usePageTitle(() => (q.value ? t('search.resultsFor', { q: q.value }) : t('search.title')));

const searchInput = ref(q.value);
watch(q, (value) => (searchInput.value = value));

/**
 * Updates the filters in the URL, which reloads the results; always goes back to the first page.
 * Default values are left out of the URL: the default scope depends on whether there is a search, and the
 * default language and sort on the scope, so only a language or a sort chosen in the URL is kept when the scope
 * changes (a sort that the new scope does not offer is dropped, with its direction).
 */
function updateQuery(changes: LocationQueryRaw): Promise<unknown> {
    const query: LocationQueryRaw = {
        q: q.value || undefined,
        type: type.value,
        lang: route.query.lang === language.value ? language.value : undefined,
        show: show.value,
        sort: route.query.sort === sort.value ? sort.value : undefined,
        direction: route.query.direction === direction.value ? direction.value : undefined,
        ...changes,
        page: undefined,
        past_page: undefined,
    };
    const nextIsGames = query.type === 'games';
    // Groups, collections and games have their own views and sorts: switching between them keeps only those they share.
    if (!scopesFor(nextIsGames).includes(query.show as ShowFilter)) {
        query.show = undefined;
    }
    const nextShow = (query.show as ShowFilter | undefined) ?? defaultShow(typeof query.q === 'string' ? query.q : '', nextIsGames);
    if (query.type === 'all') {
        query.type = undefined;
    }
    if (query.lang === defaultLanguage(nextShow)) {
        query.lang = undefined;
    }
    if (query.show === defaultShow(typeof query.q === 'string' ? query.q : '', nextIsGames)) {
        query.show = undefined;
    }
    if (query.sort !== undefined && !sortsFor(nextShow, nextIsGames).includes(query.sort as SortFilter)) {
        query.sort = undefined;
        query.direction = undefined;
    }
    const nextSort = (query.sort as SortFilter | undefined) ?? defaultSort(nextShow, nextIsGames);
    if (query.direction === DEFAULT_DIRECTIONS[nextSort]) {
        query.direction = undefined;
    }
    if (query.sort === defaultSort(nextShow, nextIsGames)) {
        query.sort = undefined;
    }

    return router.push({ query });
}

const wordGroups = usePaginatedList(
    (page) =>
        type.value === 'group-collections' || isGames.value
            ? Promise.resolve(null)
            : fetchWordGroupSearchResults({
                  q: q.value,
                  show: show.value as SearchScope,
                  language: language.value === 'all' ? null : language.value,
                  sort: sort.value as SearchSort,
                  direction: direction.value,
                  page: type.value === 'all' ? 1 : page,
                  perPage: type.value === 'all' ? PREVIEW_SIZE : PAGE_SIZE,
              }),
    'page',
    [q, type, language, show, sort, direction],
);

const groupCollections = usePaginatedList(
    (page) =>
        type.value === 'word-groups' || isGames.value
            ? Promise.resolve(null)
            : fetchGroupCollectionSearchResults({
                  q: q.value,
                  show: show.value as SearchScope,
                  language: language.value === 'all' ? null : language.value,
                  sort: sort.value as SearchSort,
                  direction: direction.value,
                  page: type.value === 'all' ? 1 : page,
                  perPage: type.value === 'all' ? PREVIEW_SIZE : PAGE_SIZE,
              }),
    'page',
    [q, type, language, show, sort, direction],
);

/** Games to come, with the chosen sort, then the past ones, the most recent first, each with its page in the URL. */
const upcomingGames = usePaginatedList(
    (page) =>
        isGames.value
            ? fetchGames({
                  q: q.value,
                  when: 'upcoming',
                  show: show.value as GameScope,
                  language: language.value === 'all' ? null : language.value,
                  sort: sort.value as GameSort,
                  direction: direction.value,
                  page,
                  perPage: PAGE_SIZE,
              })
            : Promise.resolve(null),
    'page',
    [q, type, language, show, sort, direction],
);
const pastGames = usePaginatedList(
    (page) =>
        isGames.value
            ? fetchGames({
                  q: q.value,
                  when: 'past',
                  show: show.value as GameScope,
                  language: language.value === 'all' ? null : language.value,
                  page,
                  perPage: PAGE_SIZE,
              })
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
            {{ isGames ? $t('search.games.catalogueDescription') : $t('search.catalogueDescription') }}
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
            <fieldset class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('search.filters.sort') }}</legend>
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('words.sort.prefix') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <template v-for="option in sortOptions" :key="option.value">
                        <!-- The active sort shows its direction with an arrow; clicking it again reverses it. -->
                        <button
                            type="button"
                            class="inline-flex items-center gap-1"
                            :class="pillClass(sort === option.value)"
                            :aria-pressed="sort === option.value"
                            :title="sort === option.value ? `${$t(`search.directions.${sort}.${direction}`)} · ${$t('words.sort.reverse')}` : undefined"
                            @click="chooseSort(option.value)"
                        >
                            {{ option.label }}
                            <template v-if="sort === option.value">
                                <AppIcon :name="direction === 'asc' ? 'arrow-up' : 'arrow-down'" class="size-3.5!" />
                                <span class="sr-only">{{ $t(`search.directions.${sort}.${direction}`) }} {{ $t('words.sort.reverseHint') }}</span>
                            </template>
                        </button>
                    </template>
                </ScrollingRow>
            </fieldset>
        </div>

        <div v-if="isGames" class="mt-8 space-y-10">
            <CardListSection
                section-id="upcoming-games"
                :title="$t('search.games.upcoming')"
                :result="upcomingGames.result.value"
                :is-loading="upcomingGames.isLoading.value"
                :has-failed="upcomingGames.hasFailed.value"
                :empty-message="$t('search.games.empty')"
                :paginated="true"
                @retry="upcomingGames.reload"
            >
                <template #item="{ item }">
                    <GameCard :game="item" />
                </template>
            </CardListSection>

            <CardListSection
                v-if="pastGames.result.value?.meta.total"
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
        </div>

        <div v-else class="mt-8 space-y-10">
            <CardListSection
                v-if="type !== 'group-collections'"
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
                <template #item="{ item }">
                    <WordGroupCard :word-group="item" />
                </template>
            </CardListSection>

            <CardListSection
                v-if="type !== 'word-groups'"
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
                <template #item="{ item }">
                    <GroupCollectionCard :group-collection="item" />
                </template>
            </CardListSection>
        </div>
    </AppLayout>
</template>
