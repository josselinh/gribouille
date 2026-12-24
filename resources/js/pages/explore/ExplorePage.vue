<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter, type LocationQueryRaw } from 'vue-router';
import { fetchGroupCollectionSearchResults, fetchWordGroupSearchResults } from '@/api/search';
import { fetchUser } from '@/api/users';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import GroupCollectionCard from '@/components/GroupCollectionCard.vue';
import CardListSection from '@/components/CardListSection.vue';
import ScrollingRow from '@/components/ScrollingRow.vue';
import SiteVersionNote from '@/components/SiteVersionNote.vue';
import SortControl from '@/components/SortControl.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useLoadMoreList } from '@/composables/useLoadMoreList';
import { explorerPillClass, secondaryButtonClass } from '@/lib/buttons';
import { ownerFilterLabelKey, SEARCH_DEFAULT_DIRECTIONS, SEARCH_OWNER_FILTERS, searchSortsFor } from '@/lib/search';
import { currentSiteVersion } from '@/lib/siteVersion';
import type { SortCriterion } from '@/lib/sorting';
import { useAuthStore } from '@/stores/auth';
import type { SearchScope, SearchSort, SortDirection } from '@/types/models';

/**
 * The Explorer: the groups and collections the user can see in the language of the version of the site
 * (`currentSiteVersion()`), searched by name (`q`). At the top, the type shown: the collections (`type=group-collections`) or the
 * groups, a single pill checked at most, none meaning both, and, for
 * members, whose items (`owner`: other users', their own, those shared with them or their favorites, a single pill
 * checked at most, none meaning every item), then the sort (`sort`, `direction`), all of them common to the groups and the collections. One type
 * shows its full list, a page at a time, "Show more" adding the next one under the cards; several show a preview of each.
 * Default values stay out of the URL.
 */

/** A type of the Explorer, in the order of the pills, of the sections and in the URL. */
type TypeName = 'word-groups' | 'group-collections';
/** Whose groups and collections are shown; `favorites`, the user's favorites. */
type OwnerFilter = SearchScope;

const TYPE_NAMES = ['group-collections', 'word-groups'] as const satisfies readonly TypeName[];
/** With several types, each section shows a preview; one type shows its full list. */
const PREVIEW_SIZE = 6;
const PAGE_SIZE = 12;

const { t } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

/**
 * Visitors (and users whose email is not verified, whom the API treats the same way) only see public items: they have
 * no favorites or items of their own, so the filters about them are left out.
 */
const isMember = computed(() => auth.isVerified);

/** The choice of the type filter: one type, or `all` (no pill checked), every type. */
type TypeChoice = 'all' | TypeName;
const TYPE_LABELS: Record<TypeName, string> = {
    'word-groups': 'search.types.wordGroups',
    'group-collections': 'search.types.groupCollections',
};
const typeOptions = computed(() => TYPE_NAMES.map((value) => ({ value, label: t(TYPE_LABELS[value]) })));

function queryValue<T extends string>(key: string, allowed: readonly T[], fallback: T): T {
    const value = route.query[key];

    return typeof value === 'string' && (allowed as readonly string[]).includes(value) ? (value as T) : fallback;
}

/** Changes the URL, which reloads the lists, going back to their first page. */
function pushQuery(changes: LocationQueryRaw): Promise<unknown> {
    return router.push({ query: { ...route.query, ...changes, page: undefined } });
}

const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''));
/** The type chosen, every type by default (also for the former `type=all` and lists of several types). */
const typeChoice = computed(() => queryValue<TypeChoice>('type', TYPE_NAMES, 'all'));
/** The types shown. */
const types = computed<TypeName[]>(() => (typeChoice.value === 'all' ? [...TYPE_NAMES] : [typeChoice.value]));
/** The only type chosen, which shows its full list; null when several are chosen, each showing a preview. */
const singleType = computed(() => (types.value.length === 1 ? types.value[0]! : null));
/** The language of the groups and collections: the one of the version of the site. */
const language = computed(() => currentSiteVersion());

/** Checks a pill of the type filter, or unchecks it, which shows every type. */
function toggleType(value: TypeName, isChecked: boolean): void {
    void pushQuery({ type: isChecked ? value : undefined });
}

/** Removes from the query the sort that the filters it holds no longer offer. */
function withoutStaleSort(query: LocationQueryRaw): LocationQueryRaw {
    const owner = (query.owner as OwnerFilter | undefined) ?? 'all';
    if (typeof query.sort === 'string' && !searchSortsFor(owner).includes(query.sort as SearchSort)) {
        query.sort = undefined;
        query.direction = undefined;
    }

    return query;
}


/** Optional creator filter by user ID (used by shortcuts from a user's page and for the "Mine" pill). */
const creator = computed(() => (typeof route.query.creator === 'string' && route.query.creator ? route.query.creator : ''));
/** Whether the "Mine" pill is checked: either `creator=<current user>` or legacy `owner=mine`. */
const isOwnCreator = computed(() => Boolean(isMember.value && auth.user?.id && creator.value === auth.user.id));
/** Whether the creator filter targets someone else (shown as a removable chip). */
const isOtherCreator = computed(() => Boolean(creator.value && !isOwnCreator.value));
/** Whose items are shown, members only; `all` (no pill checked) stays out of the URL. */
const owner = computed<OwnerFilter>(() => {
    if (!isMember.value) {
        return 'all';
    }
    if (isOwnCreator.value) {
        return 'mine';
    }

    return queryValue<OwnerFilter>('owner', SEARCH_OWNER_FILTERS, 'all');
});
const creatorName = ref<string | null>(null);
watch(
    [creator, isOwnCreator],
    async ([id, isOwn]) => {
        creatorName.value = null;
        if (!id || !isMember.value || isOwn) {
            return;
        }
        try {
            creatorName.value = (await fetchUser(id)).name;
        } catch {
            // Keep the filter active even if the user's name cannot be loaded.
        }
    },
    { immediate: true },
);

/** Checks a pill of the owner filter, or unchecks it, which shows every item; leaves out the sort it no longer offers. */
function toggleOwner(value: OwnerFilter, isChecked: boolean): void {
    if (value === 'mine' && auth.user?.id) {
        void router.push({
            query: withoutStaleSort({
                ...route.query,
                owner: undefined,
                creator: isChecked ? auth.user.id : undefined,
                page: undefined,
            }),
        });

        return;
    }

    void router.push({
        query: withoutStaleSort({
            ...route.query,
            owner: isChecked ? value : undefined,
            creator: isChecked && creator.value === auth.user?.id ? undefined : route.query.creator,
            page: undefined,
        }),
    });
}

/** The sorts offered, the first being the default, and the one chosen, in the URL except the default one. */
const sorts = computed(() => searchSortsFor(owner.value));
const sort = computed(() => queryValue<SearchSort>('sort', sorts.value, sorts.value[0]!));
const direction = computed(() => queryValue<SortDirection>('direction', ['asc', 'desc'], SEARCH_DEFAULT_DIRECTIONS[sort.value]));
const defaultDirections = computed(
    () => Object.fromEntries(sorts.value.map((value) => [value, SEARCH_DEFAULT_DIRECTIONS[value]])) as Record<SearchSort, SortDirection>,
);
const sortCriteria = computed<SortCriterion<SearchSort>[]>(() =>
    sorts.value.map((value) => ({
        value,
        label: t(`search.sorts.${value}`),
        directionLabels: { asc: t(`search.directions.${value}.asc`), desc: t(`search.directions.${value}.desc`) },
    })),
);

function chooseSort(option: SearchSort, newDirection: SortDirection): Promise<unknown> {
    const isDefaultDirection = newDirection === SEARCH_DEFAULT_DIRECTIONS[option];

    return pushQuery({
        sort: option === sorts.value[0] && isDefaultDirection ? undefined : option,
        direction: isDefaultDirection ? undefined : newDirection,
    });
}

const ownerOptions = computed(() =>
    SEARCH_OWNER_FILTERS.map((value) => ({ value, label: t(ownerFilterLabelKey(value, typeChoice.value === 'group-collections')) })),
);

usePageTitle(() => (q.value ? t('search.resultsFor', { q: q.value }) : t('search.title')));

const searchInput = ref(q.value);
watch(q, (value) => (searchInput.value = value));

/** The page and the size of a section's list: its full list when it is the only type, a preview otherwise. */
function pageOf(page: number): { page: number; perPage: number } {
    return singleType.value ? { page, perPage: PAGE_SIZE } : { page: 1, perPage: PREVIEW_SIZE };
}

const wordGroups = useLoadMoreList(
    (page) =>
        types.value.includes('word-groups')
            ? fetchWordGroupSearchResults({
                  q: q.value,
                  show: 'all',
                  owner: isMember.value && owner.value !== 'favorites' ? owner.value : undefined,
                  favorites: owner.value === 'favorites',
                  creator: creator.value || undefined,
                  language: language.value,
                  sort: sort.value,
                  direction: direction.value,
                  ...pageOf(page),
              })
            : Promise.resolve(null),
    [q, types, language, owner, creator, sort, direction],
);

const groupCollections = useLoadMoreList(
    (page) =>
        types.value.includes('group-collections')
            ? fetchGroupCollectionSearchResults({
                  q: q.value,
                  show: 'all',
                  owner: isMember.value && owner.value !== 'favorites' ? owner.value : undefined,
                  favorites: owner.value === 'favorites',
                  creator: creator.value || undefined,
                  language: language.value,
                  sort: sort.value,
                  direction: direction.value,
                  ...pageOf(page),
              })
            : Promise.resolve(null),
    [q, types, language, owner, creator, sort, direction],
);

/** In preview mode (several types), link to the full list of one type when there are more results. */
function seeAll(listType: TypeName, total: number | undefined, label: string) {
    return singleType.value === null && total !== undefined && total > PREVIEW_SIZE
        ? { label, to: { query: { ...route.query, type: listType, page: undefined } } }
        : undefined;
}

</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-semibold">
            {{ q ? $t('search.resultsFor', { q }) : $t('search.title') }}
        </h1>
        <SiteVersionNote class="mt-1" message="contentIn.explore" />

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
                    :class="[secondaryButtonClass, 'shrink-0']"
                >
                    {{ $t('search.submit') }}
                </button>
            </div>
        </form>

        <div class="mt-4 flex flex-col gap-3">
            <!-- The types, the owner (members), then the sort, each on its own line. -->
            <fieldset class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('search.filters.type') }}</legend>
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('search.filters.typePrefix') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <label v-for="option in typeOptions" :key="option.value" :class="explorerPillClass(typeChoice === option.value)">
                        <input
                            type="checkbox"
                            name="type"
                            class="sr-only"
                            :checked="typeChoice === option.value"
                            @change="toggleType(option.value, ($event.target as HTMLInputElement).checked)"
                        />
                        {{ option.label }}
                    </label>
                </ScrollingRow>
            </fieldset>
            <fieldset v-if="isMember" class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('search.filters.owner.legend') }}</legend>
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('search.filters.owner.prefix') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <label v-for="option in ownerOptions" :key="option.value" :class="explorerPillClass(owner === option.value)">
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
            <ul v-if="isOtherCreator" class="flex flex-wrap items-center gap-2" :aria-label="$t('search.filters.active')">
                <li class="inline-flex items-center gap-1 rounded-full bg-brand-50 dark:bg-brand-950 py-1 pr-1 pl-3 text-sm text-brand-800 dark:text-brand-200">
                    {{ creatorName ? $t('search.filters.creatorChip', { name: creatorName }) : $t('search.filters.creatorUnknown') }}
                    <button
                        type="button"
                        class="touch-target rounded-full p-0.5 hover:bg-brand-100 dark:hover:bg-brand-900"
                        :aria-label="$t('search.filters.removeCreator')"
                        @click="pushQuery({ creator: undefined })"
                    >
                        <AppIcon name="close" class="size-3.5!" />
                    </button>
                </li>
            </ul>
            <SortControl
                :criteria="sortCriteria"
                :sort="sort"
                :direction="direction"
                :default-directions="defaultDirections"
                size="large"
                :legend="$t('search.filters.sort')"
                @sort="chooseSort"
            />
        </div>

        <div class="mt-12 space-y-12">
            <CardListSection
                v-if="types.includes('group-collections')"
                section-id="group-collections"
                plain
                :title="$t('search.types.groupCollections')"
                :result="groupCollections.result.value"
                :is-loading="groupCollections.isLoading.value"
                :has-failed="groupCollections.hasFailed.value"
                :empty-message="$t('search.emptyGroupCollections')"
                empty-icon="collections"
                :see-all="
                    seeAll(
                        'group-collections',
                        groupCollections.result.value?.meta.total,
                        $t('search.seeAll.groupCollections', { count: groupCollections.result.value?.meta.total ?? 0 }),
                    )
                "
                :paginated="false"
                :load-more="
                    singleType !== null
                        ? { hasMore: groupCollections.hasMore.value, isLoading: groupCollections.isLoadingMore.value, hasFailed: groupCollections.hasMoreFailed.value }
                        : undefined
                "
                @retry="groupCollections.reload"
                @more="groupCollections.loadMore"
            >
                <template #item="{ item }">
                    <GroupCollectionCard :group-collection="item" />
                </template>
            </CardListSection>

            <CardListSection
                v-if="types.includes('word-groups')"
                section-id="word-groups"
                plain
                :title="$t('search.types.wordGroups')"
                :result="wordGroups.result.value"
                :is-loading="wordGroups.isLoading.value"
                :has-failed="wordGroups.hasFailed.value"
                :empty-message="$t('wordGroups.search.empty')"
                empty-icon="words"
                :see-all="seeAll('word-groups', wordGroups.result.value?.meta.total, $t('search.seeAll.wordGroups', { count: wordGroups.result.value?.meta.total ?? 0 }))"
                :paginated="false"
                :load-more="
                    singleType !== null
                        ? { hasMore: wordGroups.hasMore.value, isLoading: wordGroups.isLoadingMore.value, hasFailed: wordGroups.hasMoreFailed.value }
                        : undefined
                "
                @retry="wordGroups.reload"
                @more="wordGroups.loadMore"
            >
                <template #item="{ item }">
                    <WordGroupCard :word-group="item" />
                </template>
            </CardListSection>
        </div>
    </AppLayout>
</template>
