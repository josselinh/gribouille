<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter, type LocationQueryRaw } from 'vue-router';
import { fetchGroupCollectionSearchResults, fetchWordGroupSearchResults } from '@/api/search';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import GroupCollectionCard from '@/components/GroupCollectionCard.vue';
import CardListSection from '@/components/CardListSection.vue';
import ScrollingRow from '@/components/ScrollingRow.vue';
import SortControl from '@/components/SortControl.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { usePaginatedList } from '@/composables/usePaginatedList';
import { CONTENT_LOCALES, preferredContentLanguage } from '@/lib/contentLanguage';
import type { SortCriterion } from '@/lib/sorting';
import { useAuthStore } from '@/stores/auth';
import type { Locale, SearchScope, SearchSort, SortDirection } from '@/types/models';

/**
 * The Explorer: the groups and collections the user can see, searched by name (`q`). At the top, the types
 * shown and the languages, several of each at once (`type=word-groups,group-collections`, `lang=fr,en`), and, for
 * members, only their favorites (`favorites=1`) and whose items (`owner`, a single pill checked at most, none meaning
 * every item), then the sort (`sort`, `direction`), all of them common to the groups and the collections. One type
 * shows its full list, paginated; several show a preview of each.
 * Default values stay out of the URL.
 */

/** A type of the Explorer, in the order of the pills, of the sections and in the URL. */
type TypeName = 'word-groups' | 'group-collections';
/** Whose groups and collections are shown. */
type OwnerFilter = Exclude<SearchScope, 'favorites'>;

const TYPE_NAMES = ['word-groups', 'group-collections'] as const satisfies readonly TypeName[];
/** With several types, each section shows a preview; one type shows its full list. */
const PREVIEW_SIZE = 6;
const PAGE_SIZE = 12;
/** The pills of the filters; `all`, the value when none is checked, has no pill. */
const OWNER_FILTERS = ['others', 'mine', 'shared'] as const satisfies readonly OwnerFilter[];
/** Direction of each sort when none is chosen, matching `SearchSort::defaultDirection()`; left out of the URL. */
const DEFAULT_DIRECTIONS: Record<SearchSort, SortDirection> = {
    recent: 'desc',
    popular: 'desc',
    largest: 'desc',
    name: 'asc',
    favorited: 'desc',
    shared: 'desc',
};

/**
 * Sorts of the groups and collections, matching `SearchScope::sorts()`: the favorites and the items shared with the
 * user have their own; the first one is the default.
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
 * no favorites or items of their own, so the filters about them are left out.
 */
const isMember = computed(() => auth.isVerified);

const TYPE_LABELS: Record<TypeName, string> = { 'word-groups': 'search.types.wordGroups', 'group-collections': 'search.types.groupCollections' };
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

/** Removes from the query the sort that the filters it holds no longer offer. */
function withoutStaleSort(query: LocationQueryRaw): LocationQueryRaw {
    const favorites = isMember.value && query.favorites === '1';
    const owner = (query.owner as OwnerFilter | undefined) ?? 'all';
    if (typeof query.sort === 'string' && !itemSortsFor(owner, favorites).includes(query.sort as SearchSort)) {
        query.sort = undefined;
        query.direction = undefined;
    }

    return query;
}

/** Changes the URL like `pushQuery`, leaving out the sort the new filters no longer offer. */
function pushFilter(changes: LocationQueryRaw): Promise<unknown> {
    return router.push({ query: withoutStaleSort({ ...route.query, ...changes, page: undefined }) });
}

function toggleFavorites(isChecked: boolean): void {
    void pushFilter({ favorites: isChecked ? '1' : undefined });
}

/** Whose items are shown, members only; `all` (no pill checked) stays out of the URL. */
const owner = computed<OwnerFilter>(() => (isMember.value ? queryValue<OwnerFilter>('owner', OWNER_FILTERS, 'all') : 'all'));

/** Checks a pill of the owner filter, or unchecks it, which shows every item. */
function toggleOwner(value: OwnerFilter, isChecked: boolean): void {
    void pushFilter({ owner: isChecked ? value : undefined });
}

/** The sorts offered, the first being the default, and the one chosen, in the URL except the default one. */
const sorts = computed(() => itemSortsFor(owner.value, onlyFavorites.value));
const sort = computed(() => queryValue<SearchSort>('sort', sorts.value, sorts.value[0]!));
const direction = computed(() => queryValue<SortDirection>('direction', ['asc', 'desc'], DEFAULT_DIRECTIONS[sort.value]));
const defaultDirections = computed(
    () => Object.fromEntries(sorts.value.map((value) => [value, DEFAULT_DIRECTIONS[value]])) as Record<SearchSort, SortDirection>,
);
const sortCriteria = computed<SortCriterion<SearchSort>[]>(() =>
    sorts.value.map((value) => ({
        value,
        label: t(`search.sorts.${value}`),
        directionLabels: { asc: t(`search.directions.${value}.asc`), desc: t(`search.directions.${value}.desc`) },
    })),
);

function chooseSort(option: SearchSort, newDirection: SortDirection): Promise<unknown> {
    const isDefaultDirection = newDirection === DEFAULT_DIRECTIONS[option];

    return pushQuery({
        sort: option === sorts.value[0] && isDefaultDirection ? undefined : option,
        direction: isDefaultDirection ? undefined : newDirection,
    });
}

const ownerOptions = computed(() => OWNER_FILTERS.map((value) => ({ value, label: t(`search.filters.owner.${value}`) })));

usePageTitle(() => (q.value ? t('search.resultsFor', { q: q.value }) : t('search.title')));

const searchInput = ref(q.value);
watch(q, (value) => (searchInput.value = value));

/** The page and the size of a section's list: its full list when it is the only type, a preview otherwise. */
function pageOf(page: number): { page: number; perPage: number } {
    return singleType.value ? { page, perPage: PAGE_SIZE } : { page: 1, perPage: PREVIEW_SIZE };
}

const wordGroups = usePaginatedList(
    (page) =>
        types.value.includes('word-groups')
            ? fetchWordGroupSearchResults({
                  q: q.value,
                  show: 'all',
                  owner: isMember.value ? owner.value : undefined,
                  favorites: onlyFavorites.value,
                  language: null,
                  languages: contentLanguages.value,
                  sort: sort.value,
                  direction: direction.value,
                  ...pageOf(page),
              })
            : Promise.resolve(null),
    'page',
    [q, types, languages, onlyFavorites, owner, sort, direction],
);

const groupCollections = usePaginatedList(
    (page) =>
        types.value.includes('group-collections')
            ? fetchGroupCollectionSearchResults({
                  q: q.value,
                  show: 'all',
                  owner: isMember.value ? owner.value : undefined,
                  favorites: onlyFavorites.value,
                  language: null,
                  languages: contentLanguages.value,
                  sort: sort.value,
                  direction: direction.value,
                  ...pageOf(page),
              })
            : Promise.resolve(null),
    'page',
    [q, types, languages, onlyFavorites, owner, sort, direction],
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
            <!-- The types, the favorites and the owner (members), the languages, then the sort, each on its own line. -->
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
            <fieldset v-if="isMember" class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('search.filters.owner.legend') }}</legend>
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('search.filters.owner.prefix') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <label v-for="option in ownerOptions" :key="option.value" :class="pillClass(owner === option.value)">
                        <input
                            type="checkbox"
                            name="owner"
                            class="sr-only"
                            :checked="owner === option.value"
                            @change="toggleOwner(option.value, ($event.target as HTMLInputElement).checked)"
                        />
                        {{ option.label }}
                    </label>
                </ScrollingRow>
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
            <SortControl
                :criteria="sortCriteria"
                :sort="sort"
                :direction="direction"
                :default-directions="defaultDirections"
                :legend="$t('search.filters.sort')"
                @sort="chooseSort"
            />
        </div>

        <div class="mt-8 space-y-10">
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
                <template #item="{ item }">
                    <GroupCollectionCard :group-collection="item" />
                </template>
            </CardListSection>
        </div>
    </AppLayout>
</template>
