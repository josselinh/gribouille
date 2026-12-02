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
import FilterPills from '@/components/FilterPills.vue';
import GameCard from '@/components/GameCard.vue';
import MultiFilterPills from '@/components/MultiFilterPills.vue';
import ScrollingRow from '@/components/ScrollingRow.vue';
import SortControl from '@/components/SortControl.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { usePaginatedList } from '@/composables/usePaginatedList';
import { CONTENT_LOCALES, preferredContentLanguage } from '@/lib/contentLanguage';
import type { SortCriterion } from '@/lib/sorting';
import { useAuthStore } from '@/stores/auth';
import type { GameInvolvement, GameSort, GameStatus, Locale, SearchScope, SearchSort, SortDirection } from '@/types/models';

/**
 * The Explorer: the games, groups and collections the user can see, searched by name (`q`). At the top, the types
 * shown and the languages, several of each at once (`type=games,word-groups`, `lang=fr,en`), and, for members, only
 * their favorites (`favorites=1`). Each section then has its own filters (`games_involvement`, `groups_owner`,
 * `collections_owner`, a single pill checked at most, none meaning every item; `games_status`, several states at once,
 * the games to come and the ongoing ones by default, at least one) and its sort
 * (`{section}_sort`, `{section}_direction`). One type shows its full list, paginated; several show a preview of each.
 * Default values stay out of the URL.
 */

/** A type of the Explorer, in the order of the pills, of the sections and in the URL. */
type TypeName = 'games' | 'word-groups' | 'group-collections';
/** A section of the page, each filtered and sorted on its own (`{section}_…` in the URL). */
type Section = 'groups' | 'collections' | 'games';
/** Whose groups or collections a section shows. */
type OwnerFilter = Exclude<SearchScope, 'favorites'>;

const TYPE_NAMES = ['games', 'word-groups', 'group-collections'] as const satisfies readonly TypeName[];
/** With several types, each section shows a preview; one type shows its full list. */
const PREVIEW_SIZE = 6;
const PAGE_SIZE = 12;
const GAME_SORTS = ['date', 'seats', 'planned', 'popular'] as const satisfies readonly GameSort[];
/** The pills of the filters; `all`, the value when none is checked, has no pill. */
const OWNER_FILTERS = ['others', 'mine', 'shared'] as const satisfies readonly OwnerFilter[];
const GAME_INVOLVEMENTS = ['registered', 'organized'] as const satisfies readonly GameInvolvement[];
/** The states of the games, several at once (`games_status=upcoming,ongoing`); the games not over by default. */
const GAME_STATUSES = ['upcoming', 'ongoing', 'past', 'cancelled', 'suspended'] as const satisfies readonly GameStatus[];
const DEFAULT_GAME_STATUSES = ['upcoming', 'ongoing'] as const satisfies readonly GameStatus[];
/**
 * Direction of each sort when none is chosen, matching `SearchSort::defaultDirection()` and `GameSort::defaultDirection()`
 * (the past games by date the most recent first); left out of the URL.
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
 * Sorts of a section of groups or collections, matching `SearchScope::sorts()`: the favorites and the items shared
 * with the user have their own; the first one is the default.
 */
function itemSortsFor(owner: OwnerFilter, onlyFavorites: boolean): SearchSort[] {
    if (onlyFavorites) {
        return ['favorited', 'recent', 'name'];
    }

    return owner === 'shared' ? ['shared', 'recent', 'name'] : ['recent', 'popular', 'largest', 'name'];
}

const { t } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

/**
 * Visitors (and users whose email is not verified, whom the API treats the same way) only see public items: they have
 * no favorites, items or games of their own, so the filters about them are left out.
 */
const isMember = computed(() => auth.isVerified);

const TYPE_LABELS: Record<TypeName, string> = { games: 'search.types.games', 'word-groups': 'search.types.wordGroups', 'group-collections': 'search.types.groupCollections' };
const typeOptions = computed(() => TYPE_NAMES.map((value) => ({ value, label: t(TYPE_LABELS[value]) })));
const languageOptions = computed(() => CONTENT_LOCALES.map((value) => ({ value, label: t(`languages.names.${value}`) })));

function queryValue<T extends string>(key: string, allowed: readonly T[], fallback: T): T {
    const value = route.query[key];

    return typeof value === 'string' && (allowed as readonly string[]).includes(value) ? (value as T) : fallback;
}

/**
 * Several values of the URL, separated by commas (`lang=fr,en`), in the order of `allowed`; `all` stands for all of
 * them (former links); the fallback when none is valid.
 */
function queryList<T extends string>(key: string, allowed: readonly T[], fallback: readonly T[]): T[] {
    const value = route.query[key];
    if (typeof value !== 'string') {
        return [...fallback];
    }
    if (value === 'all') {
        return [...allowed];
    }
    const values = value.split(',');
    const chosen = allowed.filter((option) => values.includes(option));

    return chosen.length > 0 ? chosen : [...fallback];
}

/** Several values for the URL, in the order of `allowed`; left out when they are the default ones. */
function listQueryValue<T extends string>(values: readonly T[], allowed: readonly T[], defaults: readonly T[]): string | undefined {
    const ordered = allowed.filter((option) => values.includes(option));
    const isDefault = ordered.length === defaults.length && ordered.every((option) => defaults.includes(option));

    return isDefault ? undefined : ordered.join(',');
}

/** Changes the URL, which reloads the lists, going back to their first page. */
function pushQuery(changes: LocationQueryRaw): Promise<unknown> {
    return router.push({ query: { ...route.query, ...changes, page: undefined } });
}

const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''));
/** The types chosen, all of them by default. */
const types = computed(() => queryList<TypeName>('type', TYPE_NAMES, TYPE_NAMES));
/** The only type chosen, which shows its full list; null when several are chosen, each showing a preview. */
const singleType = computed(() => (types.value.length === 1 ? types.value[0]! : null));
/** The default language: the one of the lists (the user's, or the interface's for a visitor). */
const defaultLanguages = computed<Locale[]>(() => [preferredContentLanguage()]);
const languages = computed(() => queryList<Locale>('lang', CONTENT_LOCALES, defaultLanguages.value));
/** The languages the API filters on; none when all of them are chosen. */
const contentLanguages = computed(() => (languages.value.length === CONTENT_LOCALES.length ? [] : languages.value));
/** Only the user's favorites, in every section. */
const onlyFavorites = computed(() => isMember.value && route.query.favorites === '1');

/** Checks or unchecks a type or a language; the last one checked stays checked. */
function toggleListValue<T extends string>(key: 'type' | 'lang', chosen: readonly T[], value: T, allowed: readonly T[], defaults: readonly T[], event: Event): void {
    const next = chosen.includes(value) ? chosen.filter((option) => option !== value) : [...chosen, value];
    if (next.length === 0) {
        (event.target as HTMLInputElement).checked = true;

        return;
    }
    void pushQuery({ [key]: listQueryValue(next, allowed, defaults) });
}

function toggleType(value: TypeName, event: Event): void {
    toggleListValue('type', types.value, value, TYPE_NAMES, TYPE_NAMES, event);
}

function toggleLanguage(value: Locale, event: Event): void {
    toggleListValue('lang', languages.value, value, CONTENT_LOCALES, defaultLanguages.value, event);
}

/**
 * Removes from the query the sorts of the groups and collections that the filters it holds no longer offer.
 */
function withoutStaleItemSorts(query: LocationQueryRaw): LocationQueryRaw {
    const favorites = isMember.value && query.favorites === '1';
    for (const section of ['groups', 'collections'] as const) {
        const owner = (query[`${section}_owner`] as OwnerFilter | undefined) ?? 'all';
        if (typeof query[`${section}_sort`] === 'string' && !itemSortsFor(owner, favorites).includes(query[`${section}_sort`] as SearchSort)) {
            query[`${section}_sort`] = undefined;
            query[`${section}_direction`] = undefined;
        }
    }

    return query;
}

function toggleFavorites(isChecked: boolean): void {
    void router.push({ query: withoutStaleItemSorts({ ...route.query, favorites: isChecked ? '1' : undefined, page: undefined }) });
}

/**
 * A filter of a section, in the URL (`key`) except its default value; members only.
 */
function useSectionFilter<T extends string>(key: string, allowed: readonly T[], fallback: T) {
    return computed<T>({
        get: () => (isMember.value ? queryValue<T>(key, allowed, fallback) : fallback),
        set: (value) => {
            void router.push({ query: withoutStaleItemSorts({ ...route.query, [key]: value === fallback ? undefined : value, page: undefined }) });
        },
    });
}

const groupsOwner = useSectionFilter<OwnerFilter>('groups_owner', OWNER_FILTERS, 'all');
const collectionsOwner = useSectionFilter<OwnerFilter>('collections_owner', OWNER_FILTERS, 'all');
const gamesInvolvement = useSectionFilter<GameInvolvement>('games_involvement', GAME_INVOLVEMENTS, 'all');
/** The states of the games shown, for everyone; the former `games_status=all` means all of them. */
const gamesStatuses = computed<GameStatus[]>({
    get: () => queryList<GameStatus>('games_status', GAME_STATUSES, DEFAULT_GAME_STATUSES),
    set: (values) => void pushQuery({ games_status: listQueryValue(values, GAME_STATUSES, DEFAULT_GAME_STATUSES) }),
});
/** Only the past games, sorted by date the most recent first by default. */
const onlyPastGames = computed(() => gamesStatuses.value.length === 1 && gamesStatuses.value[0] === 'past');

/**
 * The order of a section, in the URL (`{section}_sort`, `{section}_direction`) except the default one: the sorts it
 * offers, the first being the default, and choosing one.
 */
function useSectionOrder<T extends SearchSort | GameSort>(
    section: Section,
    sorts: () => T[],
    defaultDirection: (sort: T) => SortDirection = (sort) => DEFAULT_DIRECTIONS[sort],
) {
    const sort = computed(() => queryValue<T>(`${section}_sort`, sorts(), sorts()[0]!));
    const direction = computed(() => queryValue<SortDirection>(`${section}_direction`, ['asc', 'desc'], defaultDirection(sort.value)));
    const defaultDirections = computed(() => Object.fromEntries(sorts().map((value) => [value, defaultDirection(value)])) as Record<T, SortDirection>);
    const criteria = computed<SortCriterion<T>[]>(() =>
        sorts().map((value) => ({
            value,
            label: t(`search.sorts.${value}`),
            directionLabels: { asc: t(`search.directions.${value}.asc`), desc: t(`search.directions.${value}.desc`) },
        })),
    );

    function choose(option: T, newDirection: SortDirection): Promise<unknown> {
        const isDefault = option === sorts()[0] && newDirection === defaultDirection(option);

        return pushQuery({
            [`${section}_sort`]: isDefault ? undefined : option,
            [`${section}_direction`]: isDefault || newDirection === defaultDirection(option) ? undefined : newDirection,
        });
    }

    return { sort, direction, defaultDirections, criteria, choose };
}

const groupsOrder = useSectionOrder<SearchSort>('groups', () => itemSortsFor(groupsOwner.value, onlyFavorites.value));
const collectionsOrder = useSectionOrder<SearchSort>('collections', () => itemSortsFor(collectionsOwner.value, onlyFavorites.value));
const gamesOrder = useSectionOrder<GameSort>(
    'games',
    () => [...GAME_SORTS],
    (sort) => (sort === 'date' && onlyPastGames.value ? 'desc' : DEFAULT_DIRECTIONS[sort]),
);

const ownerOptions = (kind: 'wordGroups' | 'groupCollections') =>
    OWNER_FILTERS.map((value) => ({ value, label: t(`search.sectionFilters.owner.${kind}.${value}`) }));
const involvementOptions = computed(() => GAME_INVOLVEMENTS.map((value) => ({ value, label: t(`search.sectionFilters.involvement.${value}`) })));
const statusOptions = computed(() => GAME_STATUSES.map((value) => ({ value, label: t(`search.sectionFilters.status.${value}`) })));

usePageTitle(() => (q.value ? t('search.resultsFor', { q: q.value }) : t('search.title')));

const searchInput = ref(q.value);
watch(q, (value) => (searchInput.value = value));

/** The page and the size of a section's list: its full list when it is the only type, a preview otherwise. */
function pageOf(page: number): { page: number; perPage: number } {
    return singleType.value ? { page, perPage: PAGE_SIZE } : { page: 1, perPage: PREVIEW_SIZE };
}

const games = usePaginatedList(
    (page) =>
        types.value.includes('games')
            ? fetchGames({
                  q: q.value,
                  when: 'upcoming',
                  status: gamesStatuses.value,
                  involvement: isMember.value ? gamesInvolvement.value : undefined,
                  favorites: onlyFavorites.value,
                  languages: contentLanguages.value,
                  sort: gamesOrder.sort.value,
                  direction: gamesOrder.direction.value,
                  ...pageOf(page),
              })
            : Promise.resolve(null),
    'page',
    [q, types, languages, onlyFavorites, gamesStatuses, gamesInvolvement, gamesOrder.sort, gamesOrder.direction],
);

const wordGroups = usePaginatedList(
    (page) =>
        types.value.includes('word-groups')
            ? fetchWordGroupSearchResults({
                  q: q.value,
                  show: 'all',
                  owner: isMember.value ? groupsOwner.value : undefined,
                  favorites: onlyFavorites.value,
                  language: null,
                  languages: contentLanguages.value,
                  sort: groupsOrder.sort.value,
                  direction: groupsOrder.direction.value,
                  ...pageOf(page),
              })
            : Promise.resolve(null),
    'page',
    [q, types, languages, onlyFavorites, groupsOwner, groupsOrder.sort, groupsOrder.direction],
);

const groupCollections = usePaginatedList(
    (page) =>
        types.value.includes('group-collections')
            ? fetchGroupCollectionSearchResults({
                  q: q.value,
                  show: 'all',
                  owner: isMember.value ? collectionsOwner.value : undefined,
                  favorites: onlyFavorites.value,
                  language: null,
                  languages: contentLanguages.value,
                  sort: collectionsOrder.sort.value,
                  direction: collectionsOrder.direction.value,
                  ...pageOf(page),
              })
            : Promise.resolve(null),
    'page',
    [q, types, languages, onlyFavorites, collectionsOwner, collectionsOrder.sort, collectionsOrder.direction],
);

/** In preview mode (several types), link to the full list of one type when there are more results. */
function seeAll(listType: TypeName, total: number | undefined, label: string) {
    return singleType.value === null && total !== undefined && total > PREVIEW_SIZE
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
        <p v-if="!q" class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
            {{ $t('search.catalogueDescription') }}
        </p>

        <form role="search" class="mt-4" @submit.prevent="pushQuery({ q: searchInput.trim() || undefined })">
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

        <div class="mt-4 flex flex-col gap-3">
            <!-- The types, the favorites (members), then the languages, each on its own line. -->
            <fieldset class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('search.filters.type') }}</legend>
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('search.filters.typePrefix') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <label v-for="option in typeOptions" :key="option.value" :class="pillClass(types.includes(option.value))">
                        <input
                            type="checkbox"
                            name="type"
                            class="sr-only"
                            :checked="types.includes(option.value)"
                            @change="toggleType(option.value, $event)"
                        />
                        {{ option.label }}
                    </label>
                </ScrollingRow>
            </fieldset>
            <!-- A single pill, like those of the type and the language: filled while only the favorites are shown. -->
            <fieldset v-if="isMember" class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('search.favoritesFilter.legend') }}</legend>
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('search.favoritesFilter.prefix') }}</span>
                <label :class="pillClass(onlyFavorites)">
                    <input
                        type="checkbox"
                        name="favorites"
                        class="sr-only"
                        :checked="onlyFavorites"
                        @change="toggleFavorites(($event.target as HTMLInputElement).checked)"
                    />
                    {{ $t('search.favoritesFilter.favorites') }}
                </label>
            </fieldset>
            <fieldset class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('languages.filter.label') }}</legend>
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('languages.filter.prefix') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <label v-for="option in languageOptions" :key="option.value" :class="pillClass(languages.includes(option.value))">
                        <input
                            type="checkbox"
                            name="lang"
                            class="sr-only"
                            :checked="languages.includes(option.value)"
                            @change="toggleLanguage(option.value, $event)"
                        />
                        {{ option.label }}
                    </label>
                </ScrollingRow>
            </fieldset>
        </div>

        <div class="mt-8 space-y-10">
            <CardListSection
                v-if="types.includes('games')"
                section-id="games"
                :title="$t('search.types.games')"
                :result="games.result.value"
                :is-loading="games.isLoading.value"
                :has-failed="games.hasFailed.value"
                :empty-message="$t('search.games.empty')"
                :see-all="seeAll('games', games.result.value?.meta.total, $t('search.seeAll.games', { count: games.result.value?.meta.total ?? 0 }))"
                :paginated="singleType !== null"
                @retry="games.reload"
            >
                <template #filters>
                    <FilterPills
                        v-if="isMember"
                        v-model="gamesInvolvement"
                        none-value="all"
                        name="games-involvement"
                        :options="involvementOptions"
                        :legend="$t('search.sectionFilters.involvement.legend')"
                        :prefix="$t('search.sectionFilters.involvement.prefix')"
                    />
                    <MultiFilterPills
                        v-model="gamesStatuses"
                        name="games-status"
                        :options="statusOptions"
                        :legend="$t('search.sectionFilters.status.legend')"
                        :prefix="$t('search.sectionFilters.status.prefix')"
                    />
                    <SortControl
                        :criteria="gamesOrder.criteria.value"
                        :sort="gamesOrder.sort.value"
                        :direction="gamesOrder.direction.value"
                        :default-directions="gamesOrder.defaultDirections.value"
                        :legend="$t('search.filters.sortGames')"
                        @sort="gamesOrder.choose"
                    />
                </template>
                <template #item="{ item }">
                    <GameCard :game="item" />
                </template>
            </CardListSection>

            <CardListSection
                v-if="types.includes('word-groups')"
                section-id="word-groups"
                :title="$t('search.types.wordGroups')"
                :result="wordGroups.result.value"
                :is-loading="wordGroups.isLoading.value"
                :has-failed="wordGroups.hasFailed.value"
                :empty-message="$t('wordGroups.search.empty')"
                :see-all="seeAll('word-groups', wordGroups.result.value?.meta.total, $t('search.seeAll.wordGroups', { count: wordGroups.result.value?.meta.total ?? 0 }))"
                :paginated="singleType !== null"
                @retry="wordGroups.reload"
            >
                <template #filters>
                    <FilterPills
                        v-if="isMember"
                        v-model="groupsOwner"
                        none-value="all"
                        name="groups-owner"
                        :options="ownerOptions('wordGroups')"
                        :legend="$t('search.sectionFilters.owner.legend')"
                        :prefix="$t('search.sectionFilters.owner.prefix')"
                    />
                    <SortControl
                        :criteria="groupsOrder.criteria.value"
                        :sort="groupsOrder.sort.value"
                        :direction="groupsOrder.direction.value"
                        :default-directions="groupsOrder.defaultDirections.value"
                        :legend="$t('search.filters.sortWordGroups')"
                        @sort="groupsOrder.choose"
                    />
                </template>
                <template #item="{ item }">
                    <WordGroupCard :word-group="item" />
                </template>
            </CardListSection>

            <CardListSection
                v-if="types.includes('group-collections')"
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
                :paginated="singleType !== null"
                @retry="groupCollections.reload"
            >
                <template #filters>
                    <FilterPills
                        v-if="isMember"
                        v-model="collectionsOwner"
                        none-value="all"
                        name="collections-owner"
                        :options="ownerOptions('groupCollections')"
                        :legend="$t('search.sectionFilters.owner.legend')"
                        :prefix="$t('search.sectionFilters.owner.prefix')"
                    />
                    <SortControl
                        :criteria="collectionsOrder.criteria.value"
                        :sort="collectionsOrder.sort.value"
                        :direction="collectionsOrder.direction.value"
                        :default-directions="collectionsOrder.defaultDirections.value"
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
