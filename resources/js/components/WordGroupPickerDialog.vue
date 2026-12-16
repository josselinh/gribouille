<script setup lang="ts">
import { computed, ref, useTemplateRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { fetchGroupCollection } from '@/api/groupCollections';
import { fetchGroupCollectionSearchResults, fetchWordGroupSearchResults } from '@/api/search';
import AppIcon, { type IconName } from '@/components/AppIcon.vue';
import FavoriteButton from '@/components/FavoriteButton.vue';
import CardGridSkeleton from '@/components/CardGridSkeleton.vue';
import FilterPills from '@/components/FilterPills.vue';
import GroupCollectionCard from '@/components/GroupCollectionCard.vue';
import ItemHeader from '@/components/ItemHeader.vue';
import ListSearchField from '@/components/ListSearchField.vue';
import LoadError from '@/components/LoadError.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import ScrollingRow from '@/components/ScrollingRow.vue';
import SortControl from '@/components/SortControl.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import { LIST_SEARCH_MIN_LENGTH } from '@/composables/useListSearch';
import { listPillClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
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
import { intlLocale } from '@/lib/i18n';
import { ownerFilterLabelKey, SEARCH_DEFAULT_DIRECTIONS, SEARCH_OWNER_FILTERS, searchSortsFor } from '@/lib/search';
import type { ListOrder, SortCriterion } from '@/lib/sorting';
import { useAuthStore } from '@/stores/auth';
import type { GroupCollection, GroupCollectionDetail, Locale, SearchScope, SearchSort, SortDirection, WordGroup } from '@/types/models';

/**
 * Dialog choosing groups to add to something (a game, a collection), like the Explorer: the groups or the collections
 * the user can see in a language, searched, filtered by owner (members) and sorted, a page at a time ("Show more"). A
 * group's card adds it, or takes it out again when `removable` (unless it is in `lockedIds`); a collection's card opens
 * it in the dialog, where its groups are picked the same way, or all at once. The dialog only tells what is picked
 * (`toggle`, `addAll`): the page owns the selection (`selectedIds`) and says which groups are still being added or taken
 * out (`pendingIds`). Its state (search, filters, opened collection) is kept between openings.
 */
const isOpen = defineModel<boolean>('open', { required: true });

const props = withDefaults(
    defineProps<{
        title: string;
        language: Locale;
        selectedIds: string[];
        pendingIds: string[];
        /** What is chosen so far, e.g. "3 groups · 120 words". */
        summary: string;
        /** Whether a group picked can be taken out again by clicking its card. */
        removable?: boolean;
        /** Groups picked that cannot be taken out, even when `removable`: e.g. added to a collection by someone else. */
        lockedIds?: string[];
        /** A collection left out of the results: the one the groups are added to. */
        excludedCollectionId?: string;
        /** Defer changes until confirmed with "Save" (hides the close cross and shows Cancel / Save buttons). */
        isConfirmable?: boolean;
        /** Whether a save is currently in progress (disables actions and prevents dismissing). */
        isSaving?: boolean;
        /** Selected groups list, enabling a "Selected" filter pill in the dialog. */
        selectedGroups?: WordGroup[];
        /** Label of the confirm button when `isConfirmable` is true (defaults to `common.save`). */
        confirmLabel?: string;
    }>(),
    { removable: true, lockedIds: () => [], excludedCollectionId: undefined, isConfirmable: false, isSaving: false, selectedGroups: undefined, confirmLabel: undefined },
);

const emit = defineEmits<{
    toggle: [wordGroup: WordGroup];
    addAll: [wordGroups: WordGroup[]];
    save: [];
}>();

const { t } = useI18n();
const auth = useAuthStore();

/** Visitors (and unverified users, treated the same way by the API) have no groups of their own nor favorites. */
const isMember = computed(() => auth.isVerified);

const PAGE_SIZE = 12;

type TypeName = 'word-groups' | 'group-collections' | 'selected';
const typeNames = computed<TypeName[]>(() =>
    props.selectedGroups !== undefined ? ['word-groups', 'group-collections', 'selected'] : ['word-groups', 'group-collections'],
);
const TYPE_LABELS: Record<TypeName, string> = {
    'word-groups': 'search.types.wordGroups',
    'group-collections': 'search.types.groupCollections',
    selected: 'wordGroups.picker.selected',
};

/** The search applied for what the user typed, as `useListSearch()` does: nothing while it is too short. */
function appliedSearch(value: string): string {
    const typed = value.trim();

    return typed.length >= LIST_SEARCH_MIN_LENGTH ? typed : '';
}

const content = useTemplateRef<HTMLElement>('content');

/** Brings the dialog back to its top, when another list replaces the one scrolled. */
function scrollToTop(): void {
    content.value?.closest('dialog')?.scrollTo({ top: 0 });
}

/* The search among the groups and collections. */

const type = ref<TypeName>('word-groups');
const search = ref('');
const owner = ref<SearchScope>('all');
const sorts = computed(() => searchSortsFor(owner.value));
const sort = ref<SearchSort>('recent');
const direction = ref<SortDirection>(SEARCH_DEFAULT_DIRECTIONS.recent);

/** Another owner filter falls back to its default sort when it does not offer the chosen one. */
watch(owner, () => {
    if (!sorts.value.includes(sort.value)) {
        sort.value = sorts.value[0]!;
        direction.value = SEARCH_DEFAULT_DIRECTIONS[sort.value];
    }
});

const ownerOptions = computed(() =>
    SEARCH_OWNER_FILTERS.map((value) => ({ value, label: t(ownerFilterLabelKey(value, type.value === 'group-collections')) })),
);
const sortCriteria = computed<SortCriterion<SearchSort>[]>(() =>
    sorts.value.map((value) => ({
        value,
        label: t(`search.sorts.${value}`),
        directionLabels: { asc: t(`search.directions.${value}.asc`), desc: t(`search.directions.${value}.desc`) },
    })),
);
const defaultDirections = computed(
    () => Object.fromEntries(sorts.value.map((value) => [value, SEARCH_DEFAULT_DIRECTIONS[value]])) as Record<SearchSort, SortDirection>,
);

function chooseSort(value: SearchSort, newDirection: SortDirection): void {
    sort.value = value;
    direction.value = newDirection;
}

const items = ref<(WordGroup | GroupCollection)[]>([]);
const total = ref(0);
const lastLoadedPage = ref(0);
const lastPage = ref(1);
const status = ref<'loading' | 'loaded' | 'failed'>('loading');
/** Number of the latest request, so that an older answer arriving late is ignored. */
let request = 0;

const selectedWordGroupResults = computed(() =>
    props.selectedGroups !== undefined
        ? listCollectionGroups(props.selectedGroups, {
              search: search.value,
              filter: 'all',
              order: DEFAULT_COLLECTION_GROUP_ORDER,
              userId: auth.user?.id ?? null,
              locale: intlLocale(),
          })
        : [],
);
const wordGroupResults = computed(() => {
    if (type.value === 'selected') {
        return selectedWordGroupResults.value;
    }

    return type.value === 'word-groups' ? (items.value as WordGroup[]) : [];
});
const groupCollectionResults = computed(() =>
    type.value === 'group-collections'
        ? (items.value as GroupCollection[]).filter((groupCollection) => groupCollection.id !== props.excludedCollectionId)
        : [],
);

/** Loads the given page of the results, the first one replacing the list, the next ones adding to it. */
async function load(page: number): Promise<void> {
    if (type.value === 'selected') {
        return;
    }
    const current = ++request;
    status.value = 'loading';
    const params = {
        q: search.value,
        show: 'all' as const,
        owner: isMember.value && owner.value !== 'favorites' ? (owner.value as Exclude<SearchScope, 'favorites'>) : undefined,
        favorites: owner.value === 'favorites',
        language: props.language,
        sort: sort.value,
        direction: direction.value,
        page,
        perPage: PAGE_SIZE,
    };
    try {
        const result =
            type.value === 'word-groups' ? await fetchWordGroupSearchResults(params) : await fetchGroupCollectionSearchResults(params);
        if (current !== request) {
            return;
        }
        items.value = page === 1 ? result.data : [...items.value, ...result.data];
        total.value = result.meta.total;
        lastLoadedPage.value = result.meta.current_page;
        lastPage.value = result.meta.last_page;
        status.value = 'loaded';
    } catch {
        if (current === request) {
            status.value = 'failed';
        }
    }
}

/** Loads the search when the dialog first opens, then again whenever it changes. */
const hasOpened = ref(false);
watch(isOpen, (open) => {
    if (open && !hasOpened.value) {
        hasOpened.value = true;
        void load(1);
    }
});
watch([type, search, owner, sort, direction, () => props.language], () => {
    if (hasOpened.value && type.value !== 'selected') {
        items.value = [];
        void load(1);
    }
});

/** Reloads the page that failed: the first one, or the next one after those shown. */
function retry(): void {
    void load(lastLoadedPage.value + 1);
}

const hasMore = computed(() => lastLoadedPage.value < lastPage.value);

/* A collection opened in the dialog. */

const openedCollection = ref<GroupCollectionDetail | null>(null);
const collectionStatus = ref<'loading' | 'loaded' | 'failed'>('loading');
/** The collection asked for, kept to load it again after a failure. */
let openedCollectionId: string | null = null;

const collectionSearch = ref('');
const collectionFilter = ref<CollectionGroupFilter>('all');
const collectionOrder = ref<ListOrder<CollectionGroupSort>>(DEFAULT_COLLECTION_GROUP_ORDER);
const collectionFilterOptions = computed(() =>
    COLLECTION_GROUP_FILTERS.filter((value) => value !== 'all').map((value) => ({
        value,
        label: t(`groupCollections.show.groups.filter.${value}`),
    })),
);
const collectionSortCriteria = computed<SortCriterion<CollectionGroupSort>[]>(() =>
    COLLECTION_GROUP_SORTS.map((value) => ({
        value,
        label: t(`groupCollections.show.groups.sort.criteria.${value}`),
        directionLabels: {
            asc: t(`groupCollections.show.groups.sort.directions.${value}.asc`),
            desc: t(`groupCollections.show.groups.sort.directions.${value}.desc`),
        },
    })),
);

const collectionWordGroups = computed(() =>
    listCollectionGroups(openedCollection.value?.word_groups ?? [], {
        search: collectionSearch.value,
        filter: collectionFilter.value,
        order: collectionOrder.value,
        userId: auth.user?.id ?? null,
        locale: intlLocale(),
    }),
);
/** The groups of the collection not chosen yet, which "Add all" adds. */
const missingWordGroups = computed(() =>
    (openedCollection.value?.word_groups ?? []).filter((wordGroup) => !props.selectedIds.includes(wordGroup.id)),
);

async function loadCollection(id: string): Promise<void> {
    openedCollectionId = id;
    collectionStatus.value = 'loading';
    try {
        const loaded = await fetchGroupCollection(id);
        if (openedCollectionId === id) {
            openedCollection.value = loaded;
            collectionStatus.value = 'loaded';
        }
    } catch {
        if (openedCollectionId === id) {
            collectionStatus.value = 'failed';
        }
    }
}

/** The collection picked in the search, shown at once by its header while its groups load. */
const pickedCollection = ref<GroupCollection | null>(null);

function openCollection(groupCollection: GroupCollection): void {
    openedCollection.value = null;
    pickedCollection.value = groupCollection;
    collectionSearch.value = '';
    collectionFilter.value = 'all';
    collectionOrder.value = DEFAULT_COLLECTION_GROUP_ORDER;
    scrollToTop();
    void loadCollection(groupCollection.id);
}

function closeCollection(): void {
    openedCollectionId = null;
    openedCollection.value = null;
    pickedCollection.value = null;
}

const isCollectionOpen = computed(() => pickedCollection.value !== null);

/* A group's card. */

function isPicked(wordGroup: WordGroup): boolean {
    return props.selectedIds.includes(wordGroup.id);
}

function isPending(wordGroup: WordGroup): boolean {
    return props.pendingIds.includes(wordGroup.id);
}

/** Whether clicking a picked group's card takes it out again. */
function isRemovable(wordGroup: WordGroup): boolean {
    return props.removable && !props.lockedIds.includes(wordGroup.id);
}

/**
 * Footer of a group's card: what clicking it does (add it, or take it out), that it is being added or taken out, or that
 * it is added for good. A toast confirms each change, so the footer tells the next action.
 */
function pickLabel(wordGroup: WordGroup): string {
    if (isPending(wordGroup)) {
        return isPicked(wordGroup) ? t('wordGroups.picker.removing') : t('wordGroups.picker.adding');
    }
    if (!isPicked(wordGroup)) {
        return t('wordGroups.picker.add');
    }

    return isRemovable(wordGroup) ? t('wordGroups.picker.remove') : t('wordGroups.picker.added');
}

function pickIcon(wordGroup: WordGroup): IconName {
    if (!isPicked(wordGroup)) {
        return 'plus';
    }

    return isRemovable(wordGroup) ? 'minus' : 'check';
}

function pick(wordGroup: WordGroup): void {
    if (!props.isSaving && !isPending(wordGroup) && (!isPicked(wordGroup) || isRemovable(wordGroup))) {
        emit('toggle', wordGroup);
    }
}

const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));
</script>

<template>
    <ModalDialog v-model:open="isOpen" :title="title" is-large :has-sticky-actions="false" is-dialog-focused :is-dismissible="!isSaving">
        <!-- Back to the search while a collection is open, and the cross closing the dialog when not confirmable. -->
        <template #title-end>
            <div v-if="isCollectionOpen || !isConfirmable" class="flex items-center gap-3">
                <button
                    v-if="isCollectionOpen"
                    type="button"
                    class="-my-1 inline-flex items-center gap-1 py-1 text-sm font-medium text-brand-700 dark:text-brand-300 hover:underline"
                    @click="closeCollection"
                >
                    <span aria-hidden="true">←</span>
                    {{ $t('wordGroups.picker.back') }}
                </button>
                <button
                    v-if="!isConfirmable"
                    type="button"
                    class="-m-1 shrink-0 rounded-lg p-1.5 text-zinc-500 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-zinc-100 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                    :aria-label="$t('common.close')"
                    :title="$t('common.close')"
                    @click="isOpen = false"
                >
                    <AppIcon name="close" />
                </button>
            </div>
        </template>
        <div ref="content" class="text-zinc-900 dark:text-zinc-100">
            <template v-if="isCollectionOpen">
                <ItemHeader
                    v-if="pickedCollection"
                    class="mt-2"
                    heading-level="h3"
                    :name="pickedCollection.name"
                    :visibility="pickedCollection.visibility"
                    :accepts-contributions="pickedCollection.accepts_contributions"
                    :contributions-members-only="pickedCollection.contributions_members_only"
                    kind="group-collections"
                    :creator="pickedCollection.creator"
                    :updated-at="pickedCollection.updated_at"
                >
                    <template v-if="pickedCollection.is_favorite !== undefined" #after-title>
                        <FavoriteButton
                            v-model="pickedCollection.is_favorite"
                            kind="group-collections"
                            :id="pickedCollection.id"
                            :name="pickedCollection.name"
                        />
                    </template>
                    <template v-if="openedCollection && openedCollection.word_groups.length > 0" #actions>
                        <button
                            type="button"
                            :class="secondaryButtonClass"
                            :disabled="isSaving || missingWordGroups.length === 0"
                            @click="emit('addAll', missingWordGroups)"
                        >
                            <AppIcon :name="missingWordGroups.length === 0 ? 'check' : 'plus'" />
                            {{
                                missingWordGroups.length === 0
                                    ? $t('wordGroups.picker.allAdded')
                                    : $t('wordGroups.picker.addAll', { n: numberFormat.format(missingWordGroups.length) }, missingWordGroups.length)
                            }}
                        </button>
                    </template>
                </ItemHeader>

                <CardGridSkeleton v-if="collectionStatus === 'loading'" class="mt-4" />
                <LoadError v-else-if="collectionStatus === 'failed'" class="mt-4" :message="$t('common.listLoadFailed')" @retry="openedCollectionId && loadCollection(openedCollectionId)" />
                <template v-else-if="openedCollection">
                    <p v-if="openedCollection.word_groups.length === 0" class="mt-4 text-zinc-500 dark:text-zinc-400">
                        {{ $t('groupCollections.show.empty') }}
                    </p>
                    <template v-else>
                        <div class="mt-4 flex flex-col gap-3">
                            <ListSearchField
                                :search="collectionSearch"
                                :label="$t('groupCollections.show.groups.search.label')"
                                :placeholder="$t('groupCollections.show.groups.search.placeholder')"
                                :maxlength="255"
                                @search="collectionSearch = appliedSearch($event)"
                            />
                            <FilterPills
                                v-if="isMember"
                                v-model="collectionFilter"
                                :options="collectionFilterOptions"
                                :legend="$t('groupCollections.show.groups.filter.legend')"
                                :prefix="$t('groupCollections.show.groups.filter.prefix')"
                                name="picker-collection-filter"
                                none-value="all"
                            />
                            <SortControl
                                :criteria="collectionSortCriteria"
                                :sort="collectionOrder.sort"
                                :direction="collectionOrder.direction"
                                :default-directions="COLLECTION_GROUP_SORT_DEFAULT_DIRECTIONS"
                                :legend="$t('groupCollections.show.groups.sort.legend')"
                                @sort="(value, newDirection) => (collectionOrder = { sort: value, direction: newDirection })"
                            />
                        </div>
                        <p v-if="collectionWordGroups.length === 0" class="mt-4 text-zinc-500 dark:text-zinc-400">
                            {{ $t('groupCollections.show.groups.noResult') }}
                        </p>
                        <ul v-else class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <li v-for="wordGroup in collectionWordGroups" :key="wordGroup.id" :class="cardGridItemClass">
                                <WordGroupCard :word-group="wordGroup" pickable :is-picked="isPicked(wordGroup)" @pick="pick(wordGroup)">
                                    <template #footer>
                                        <span class="inline-flex items-center gap-1.5 font-medium">
                                            <AppIcon :name="pickIcon(wordGroup)" />
                                            {{ pickLabel(wordGroup) }}
                                        </span>
                                    </template>
                                </WordGroupCard>
                            </li>
                        </ul>
                    </template>
                </template>
            </template>

            <template v-else>
                <div class="flex flex-col gap-3">
                    <ListSearchField
                        :search="search"
                        :label="$t('layout.header.searchLabel')"
                        :placeholder="$t('search.placeholder')"
                        :maxlength="255"
                        @search="search = appliedSearch($event)"
                    />
                    <fieldset class="flex min-w-0 max-w-full items-center gap-1.5">
                        <legend class="sr-only">{{ $t('search.filters.type') }}</legend>
                        <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('search.filters.typePrefix') }}</span>
                        <ScrollingRow class="gap-1.5 pointer-coarse:-my-3 pointer-coarse:py-3">
                            <label v-for="value in typeNames" :key="value" :class="listPillClass(type === value)">
                                <input v-model="type" type="radio" name="picker-type" class="sr-only" :value="value" />
                                {{ $t(TYPE_LABELS[value]) }}
                            </label>
                        </ScrollingRow>
                    </fieldset>
                    <FilterPills
                        v-if="isMember && type !== 'selected'"
                        v-model="owner"
                        :options="ownerOptions"
                        :legend="$t('search.filters.owner.legend')"
                        :prefix="$t('search.filters.owner.prefix')"
                        name="picker-owner"
                        none-value="all"
                    />
                    <SortControl
                        v-if="type !== 'selected'"
                        :criteria="sortCriteria"
                        :sort="sort"
                        :direction="direction"
                        :default-directions="defaultDirections"
                        :legend="$t('search.filters.sort')"
                        @sort="chooseSort"
                    />
                </div>

                <p v-if="type === 'selected' || status === 'loaded' || items.length > 0" class="mt-4 text-sm text-zinc-500 dark:text-zinc-400" aria-live="polite">
                    {{
                        type === 'group-collections'
                            ? $t('wordGroups.picker.groupCollectionsFound', { n: numberFormat.format(total) }, total)
                            : $t(
                                  'wordGroups.picker.wordGroupsFound',
                                  { n: numberFormat.format(type === 'selected' ? selectedWordGroupResults.length : total) },
                                  type === 'selected' ? selectedWordGroupResults.length : total,
                              )
                    }}
                </p>

                <ul v-if="(type === 'word-groups' || type === 'selected') && wordGroupResults.length > 0" class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <li v-for="wordGroup in wordGroupResults" :key="wordGroup.id" :class="cardGridItemClass">
                        <WordGroupCard :word-group="wordGroup" pickable :is-picked="isPicked(wordGroup)" @pick="pick(wordGroup)">
                            <template #footer>
                                <span class="inline-flex items-center gap-1.5 font-medium">
                                    <AppIcon :name="pickIcon(wordGroup)" />
                                    {{ pickLabel(wordGroup) }}
                                </span>
                            </template>
                        </WordGroupCard>
                    </li>
                </ul>
                <ul v-else-if="type === 'group-collections' && groupCollectionResults.length > 0" class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <li v-for="groupCollection in groupCollectionResults" :key="groupCollection.id" :class="cardGridItemClass">
                        <GroupCollectionCard :group-collection="groupCollection" pickable @pick="openCollection(groupCollection)">
                            <template #footer>
                                <span class="inline-flex items-center gap-1.5 font-medium">
                                    {{ $t('wordGroups.picker.openCollection') }}
                                    <span aria-hidden="true">→</span>
                                </span>
                            </template>
                        </GroupCollectionCard>
                    </li>
                </ul>

                <template v-if="type !== 'selected'">
                    <CardGridSkeleton v-if="status === 'loading'" class="mt-4" />
                    <LoadError v-else-if="status === 'failed'" class="mt-4" :message="$t('common.listLoadFailed')" @retry="retry" />
                    <div v-else-if="hasMore" class="mt-4 flex justify-center">
                        <button type="button" :class="secondaryButtonClass" @click="load(lastLoadedPage + 1)">{{ $t('common.showMore') }}</button>
                    </div>
                </template>
            </template>
        </div>

        <template #actions>
            <template v-if="isConfirmable">
                <button
                    type="button"
                    :class="[secondaryButtonClass, 'w-full sm:w-auto']"
                    :disabled="isSaving"
                    @click="isOpen = false"
                >
                    {{ $t('common.cancel') }}
                </button>
                <button
                    type="button"
                    :class="[primaryButtonClass, 'w-full sm:w-auto']"
                    :disabled="isSaving"
                    @click="emit('save')"
                >
                    {{ isSaving ? $t('common.saving') : (confirmLabel ?? $t('common.save')) }}
                </button>
            </template>
            <p class="text-sm text-zinc-600 dark:text-zinc-400 sm:order-first sm:mr-auto" aria-live="polite">{{ summary }}</p>
        </template>
    </ModalDialog>
</template>
