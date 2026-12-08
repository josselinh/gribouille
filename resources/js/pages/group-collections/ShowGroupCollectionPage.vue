<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { fetchGroupCollection } from '@/api/groupCollections';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import DuplicateButton from '@/components/DuplicateButton.vue';
import FavoriteButton from '@/components/FavoriteButton.vue';
import FilterPills from '@/components/FilterPills.vue';
import ItemHeader from '@/components/ItemHeader.vue';
import ItemHeaderSkeleton from '@/components/ItemHeaderSkeleton.vue';
import LeaveButton from '@/components/LeaveButton.vue';
import ListSearchField from '@/components/ListSearchField.vue';
import PendingAccessRequests from '@/components/PendingAccessRequests.vue';
import SortControl from '@/components/SortControl.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import { useListOrder } from '@/composables/useListOrder';
import { useListSearch } from '@/composables/useListSearch';
import { usePageTitle } from '@/composables/usePageTitle';
import { useBreadcrumb } from '@/lib/breadcrumb';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { cardGridItemClass } from '@/lib/cards';
import {
    COLLECTION_GROUP_FILTERS,
    COLLECTION_GROUP_SORT_DEFAULT_DIRECTIONS,
    COLLECTION_GROUP_SORTS,
    DEFAULT_COLLECTION_GROUP_ORDER,
    listCollectionGroups,
    type CollectionGroupFilter,
    type CollectionGroupSort,
} from '@/lib/collectionGroups';
import { restrictsContributionsToMembers } from '@/lib/contributions';
import { intlLocale } from '@/lib/i18n';
import { listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import { currentSiteVersion, moveToSiteVersionOf } from '@/lib/siteVersion';
import type { SortCriterion } from '@/lib/sorting';
import { useAuthStore } from '@/stores/auth';
import type { GroupCollectionDetail } from '@/types/models';

/**
 * Page of a collection, made for reading: its title, the pending access requests (creator only), the actions
 * that do not change it (prepare a game with its groups, duplicate, leave) and the groups the user can see (nothing tells that others are hidden), with a
 * search, a filter (members only) and a sorting, applied by the page itself as the groups are not paginated.
 * Changing it happens on its edit page
 * (`EditGroupCollectionPage`), reached through "Manage" (creator) or "Contribute" (contributors).
 */
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const { t } = useI18n();

/** Visitors (and unverified users, treated the same way by the API) can neither contribute nor request access. */
const isMember = computed(() => auth.isVerified);

const groupCollectionId = computed(() => String(route.params.id));

const groupCollection = ref<GroupCollectionDetail | null>(null);
const status = ref<'loading' | 'loaded' | 'not-found' | 'failed'>('loading');
usePageTitle(() => groupCollection.value?.name);
useBreadcrumb(() => groupCollection.value?.name);

/** Whether the user can change something: everything for the creator, the groups for a contributor. */
const canEdit = computed(
    () => groupCollection.value !== null && (groupCollection.value.can.update || groupCollection.value.can.add_word_group),
);

/** An empty collection has nothing to copy. */
const canDuplicate = computed(() => (groupCollection.value?.can.duplicate ?? false) && (groupCollection.value?.word_groups.length ?? 0) > 0);

/** A collection whose groups have no words has nothing to play. */
const hasWords = computed(() => groupCollection.value?.word_groups.some((wordGroup) => (wordGroup.words_count ?? 0) > 0) ?? false);

/** The page preparing a game, given every group of the collection the user can see. */
const prepareGameLocation = computed(() => ({
    name: 'games.prepare',
    query: { groups: groupCollection.value?.word_groups.map((wordGroup) => wordGroup.id).join(',') },
}));

const { search, searchList } = useListSearch();
const { order, sortList } = useListOrder(COLLECTION_GROUP_SORT_DEFAULT_DIRECTIONS, DEFAULT_COLLECTION_GROUP_ORDER);

const sortCriteria = computed<SortCriterion<CollectionGroupSort>[]>(() =>
    COLLECTION_GROUP_SORTS.map((sort) => ({
        value: sort,
        label: t(`groupCollections.show.groups.sort.criteria.${sort}`),
        directionLabels: {
            asc: t(`groupCollections.show.groups.sort.directions.${sort}.asc`),
            desc: t(`groupCollections.show.groups.sort.directions.${sort}.desc`),
        },
    })),
);

/** Visitors know neither the authors nor favorites: they always see every group. */
const filter = computed<CollectionGroupFilter>(() => {
    const value = route.query.show;

    return isMember.value && COLLECTION_GROUP_FILTERS.includes(value as CollectionGroupFilter) ? (value as CollectionGroupFilter) : 'all';
});

/** The pills of the filter: "All" has none, it is the choice when no pill is checked. */
const filterOptions = computed(() =>
    COLLECTION_GROUP_FILTERS.filter((value) => value !== 'all').map((value) => ({
        value,
        label: t(`groupCollections.show.groups.filter.${value}`),
    })),
);

async function filterList(value: CollectionGroupFilter): Promise<void> {
    await router.push({ query: { ...route.query, show: value === 'all' ? undefined : value } });
}

const shownWordGroups = computed(() =>
    listCollectionGroups(groupCollection.value?.word_groups ?? [], {
        search: search.value,
        filter: filter.value,
        order: order.value,
        userId: auth.user?.id ?? null,
        locale: intlLocale(),
    }),
);
/** Words of the groups listed, as their cards count them. */
const shownWordsCount = computed(() => shownWordGroups.value.reduce((count, wordGroup) => count + (wordGroup.words_count ?? 0), 0));
const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));

const isFiltered = computed(() => search.value !== '' || filter.value !== 'all');

/** After leaving a public collection, which stays visible: reloads it, as the user's rights changed. */
async function onLeft(): Promise<void> {
    await loadGroupCollection();
}

async function loadGroupCollection(): Promise<void> {
    try {
        groupCollection.value = await fetchGroupCollection(groupCollectionId.value);
        await moveToSiteVersionOf(router, groupCollection.value.language);
        status.value = 'loaded';
    } catch (error) {
        status.value = isAxiosError(error) && error.response?.status === 404 ? 'not-found' : 'failed';
    }
}

watch(
    [groupCollectionId, currentSiteVersion],
    () => {
        status.value = 'loading';
        void loadGroupCollection();
    },
    { immediate: true },
);
</script>

<template>
    <AppLayout>

        <ItemHeaderSkeleton v-if="status === 'loading'" class="mt-2" />

        <div v-else-if="status === 'not-found'" class="mt-4">
            <h1 class="text-2xl font-semibold">{{ $t('groupCollections.show.notFound.title') }}</h1>
            <p class="mt-2 text-zinc-500 dark:text-zinc-400">{{ $t('groupCollections.show.notFound.description') }}</p>
        </div>

        <p v-else-if="status === 'failed'" class="mt-4 text-red-600 dark:text-red-400">
            {{ $t('groupCollections.show.loadFailed') }}
            <button type="button" class="underline" @click="loadGroupCollection">{{ $t('common.retry') }}</button>
        </p>

        <template v-else-if="groupCollection">
            <ItemHeader
                class="mt-2"
                :name="groupCollection.name"
                :visibility="groupCollection.visibility"
                :accepts-contributions="groupCollection.accepts_contributions"
                :contributions-members-only="groupCollection.contributions_members_only"
                kind="group-collections"
                :creator="groupCollection.creator"
                :updated-at="groupCollection.updated_at"
            >
                <template v-if="groupCollection.is_favorite !== undefined" #after-title>
                    <FavoriteButton
                        v-model="groupCollection.is_favorite"
                        kind="group-collections"
                        :id="groupCollection.id"
                        :name="groupCollection.name"
                    />
                </template>
                <template v-if="hasWords || canEdit || canDuplicate || groupCollection.can.leave" #actions>
                    <RouterLink
                        v-if="hasWords"
                        :to="prepareGameLocation"
                        :class="primaryButtonClass"
                    >
                        <AppIcon name="games" />
                        {{ $t('groupCollections.show.prepareGame') }}
                    </RouterLink>
                    <RouterLink
                        v-if="canEdit"
                        :to="{ name: 'group-collections.edit', params: { id: groupCollection.id } }"
                        :class="secondaryButtonClass"
                    >
                        <AppIcon :name="groupCollection.can.update ? 'manage' : 'contribute'" />
                        {{ groupCollection.can.update ? $t('groupCollections.show.manage') : $t('groupCollections.show.contribute') }}
                    </RouterLink>
                    <DuplicateButton v-if="canDuplicate" kind="group-collections" :id="groupCollection.id" />
                    <LeaveButton
                        v-if="groupCollection.can.leave"
                        kind="group-collections"
                        :id="groupCollection.id"
                        :visibility="groupCollection.visibility"
                        @left="onLeft"
                    />
                </template>
            </ItemHeader>

            <PendingAccessRequests v-if="groupCollection.can.manage_access" class="mt-4" kind="group-collections" :id="groupCollection.id" />

            <section class="mt-8" :class="listPanelClass" aria-labelledby="collection-groups-title">
                <div :class="listPanelHeaderClass">
                    <h2 id="collection-groups-title" class="text-lg font-semibold">
                        {{ $t('groupCollections.show.content') }}
                        <span class="font-normal text-zinc-500 dark:text-zinc-400">
                            ({{ $t('games.prepare.selected', { n: shownWordGroups.length }, shownWordGroups.length) }},
                            {{ $t('words.count', { n: numberFormat.format(shownWordsCount) }, shownWordsCount) }})
                        </span>
                    </h2>
                </div>

                <!-- Like the Explorer: the search, then the filter and the sorting under it. -->
                <div v-if="groupCollection.word_groups.length > 0" class="mt-4 flex flex-col gap-3">
                    <ListSearchField
                        :search="search"
                        :label="$t('groupCollections.show.groups.search.label')"
                        :placeholder="$t('groupCollections.show.groups.search.placeholder')"
                        :maxlength="255"
                        @search="searchList"
                    />
                    <FilterPills
                        v-if="isMember"
                        :model-value="filter"
                        :options="filterOptions"
                        :legend="$t('groupCollections.show.groups.filter.legend')"
                        :prefix="$t('groupCollections.show.groups.filter.prefix')"
                        name="collection-group-filter"
                        none-value="all"
                        @update:model-value="filterList"
                    />
                    <SortControl
                        :criteria="sortCriteria"
                        :sort="order.sort"
                        :direction="order.direction"
                        :default-directions="COLLECTION_GROUP_SORT_DEFAULT_DIRECTIONS"
                        :legend="$t('groupCollections.show.groups.sort.legend')"
                        @sort="sortList"
                    />
                </div>

                <template v-if="!groupCollection.can.add_word_group">
                    <!-- Plain text like the other contribution messages: the header has the links to log in and register. -->
                    <p v-if="!isMember && groupCollection.accepts_contributions" class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                        {{ auth.isAuthenticated
                            ? $t('guest.verifyEmail')
                            : $t(restrictsContributionsToMembers(groupCollection) ? 'guest.contributeMembersOnly.groupCollection' : 'guest.contribute.groupCollection') }}
                    </p>
                    <p v-else-if="restrictsContributionsToMembers(groupCollection)" class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $t('groupCollections.show.membersOnly') }}
                    </p>
                    <p v-else class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $t('groupCollections.show.closed') }}
                    </p>
                </template>

                <p
                    v-if="groupCollection.word_groups.length === 0"
                    class="mt-4 rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 p-8 text-center text-zinc-500 dark:text-zinc-400"
                >
                    {{ $t('groupCollections.show.empty') }}
                </p>

                <p
                    v-else-if="shownWordGroups.length === 0 && isFiltered"
                    class="mt-4 rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 p-8 text-center text-zinc-500 dark:text-zinc-400"
                >
                    {{ $t('groupCollections.show.groups.noResult') }}
                </p>

                <ul v-if="shownWordGroups.length > 0" class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <li v-for="wordGroup in shownWordGroups" :key="wordGroup.id" :class="cardGridItemClass">
                        <WordGroupCard :word-group="wordGroup" />
                    </li>
                </ul>
            </section>
        </template>
    </AppLayout>
</template>
