<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { fetchCollectionTargets } from '@/api/wordGroups';
import AppIcon from '@/components/AppIcon.vue';
import CardGridSkeleton from '@/components/CardGridSkeleton.vue';
import FilterPills from '@/components/FilterPills.vue';
import GroupCollectionCard from '@/components/GroupCollectionCard.vue';
import ListSearchField from '@/components/ListSearchField.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import SortControl from '@/components/SortControl.vue';
import { LIST_SEARCH_MIN_LENGTH } from '@/composables/useListSearch';
import { useLoadMoreList } from '@/composables/useLoadMoreList';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { cardGridItemClass } from '@/lib/cards';
import { intlLocale } from '@/lib/i18n';
import { ownerFilterLabelKey, SEARCH_DEFAULT_DIRECTIONS, SEARCH_OWNER_FILTERS, searchSortsFor } from '@/lib/search';
import type { SortCriterion } from '@/lib/sorting';
import type { GroupCollection, SearchScope, SearchSort, SortDirection, WordGroup } from '@/types/models';

/**
 * Dialog choosing the collection a group is added to, built like the one choosing groups (`WordGroupPickerDialog`):
 * the collections the user can add the group to, in its language, searched, filtered by owner and sorted, a page at a
 * time ("Show more"). One collection is chosen by clicking its card, those already containing the group cannot be;
 * "Add" asks the page to add the group to it (`submit`), the page telling whether it is being added and what failed.
 * The search and filters are kept between openings; the list is loaded again on each opening.
 */
const isOpen = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    wordGroup: Pick<WordGroup, 'id' | 'language' | 'visibility'>;
    isProcessing: boolean;
    error: string | null;
}>();

const emit = defineEmits<{
    submit: [groupCollection: GroupCollection];
}>();

const { t } = useI18n();

const PAGE_SIZE = 12;

/** The search applied for what the user typed, as `useListSearch()` does: nothing while it is too short. */
function appliedSearch(value: string): string {
    const typed = value.trim();

    return typed.length >= LIST_SEARCH_MIN_LENGTH ? typed : '';
}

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

const ownerOptions = computed(() => SEARCH_OWNER_FILTERS.map((value) => ({ value, label: t(ownerFilterLabelKey(value, true)) })));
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

/** Loaded while the dialog is open only, again on each opening: a collection may have received the group meanwhile. */
const list = useLoadMoreList(
    (page) =>
        isOpen.value
            ? fetchCollectionTargets(props.wordGroup.id, {
                  q: search.value,
                  owner: owner.value !== 'favorites' ? (owner.value as Exclude<SearchScope, 'favorites'>) : undefined,
                  favorites: owner.value === 'favorites',
                  sort: sort.value,
                  direction: direction.value,
                  page,
                  perPage: PAGE_SIZE,
              })
            : Promise.resolve(null),
    [isOpen, search, owner, sort, direction, () => props.wordGroup.id],
);

const groupCollections = computed(() => list.result.value?.data ?? []);
const total = computed(() => list.result.value?.meta.total ?? 0);
const isFiltered = computed(() => search.value !== '' || owner.value !== 'all');

/* The collection chosen. */

const selected = ref<GroupCollection | null>(null);

watch(isOpen, (open) => {
    if (open) {
        selected.value = null;
    }
});

/** A collection left out by another search or filter is no longer chosen: "Add" would add to a collection not shown. */
watch(groupCollections, (shown) => {
    if (selected.value && !shown.some((groupCollection) => groupCollection.id === selected.value?.id)) {
        selected.value = null;
    }
});

function isSelected(groupCollection: GroupCollection): boolean {
    return selected.value?.id === groupCollection.id;
}

function select(groupCollection: GroupCollection): void {
    if (!groupCollection.contains_word_group && !props.isProcessing) {
        selected.value = isSelected(groupCollection) ? null : groupCollection;
    }
}

function submit(): void {
    if (selected.value) {
        emit('submit', selected.value);
    }
}

const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));
</script>

<template>
    <ModalDialog v-model:open="isOpen" :title="$t('addToCollection.picker.title')" is-large is-dialog-focused :is-dismissible="!isProcessing">
        <div class="text-zinc-900 dark:text-zinc-100">
            <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $t(`addToCollection.picker.languageHint.${wordGroup.language}`) }}</p>

            <div class="mt-4 flex flex-col gap-3">
                <ListSearchField
                    :search="search"
                    :label="$t('addToCollection.picker.searchLabel')"
                    :placeholder="$t('addToCollection.picker.searchPlaceholder')"
                    :maxlength="255"
                    @search="search = appliedSearch($event)"
                />
                <FilterPills
                    v-model="owner"
                    :options="ownerOptions"
                    :legend="$t('search.filters.owner.legend')"
                    :prefix="$t('search.filters.owner.prefix')"
                    name="collection-picker-owner"
                    none-value="all"
                />
                <SortControl
                    :criteria="sortCriteria"
                    :sort="sort"
                    :direction="direction"
                    :default-directions="defaultDirections"
                    :legend="$t('search.filters.sort')"
                    @sort="chooseSort"
                />
            </div>

            <p v-if="list.result.value" class="mt-4 text-sm text-zinc-500 dark:text-zinc-400" aria-live="polite">
                {{ $t('wordGroups.picker.groupCollectionsFound', { n: numberFormat.format(total) }, total) }}
            </p>

            <p v-if="list.result.value && total === 0 && !isFiltered" class="mt-3 text-zinc-500 dark:text-zinc-400">
                {{ $t('addToCollection.picker.noSuggestion') }}
            </p>
            <ul v-else-if="groupCollections.length > 0" class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="groupCollection in groupCollections" :key="groupCollection.id" :class="cardGridItemClass">
                    <GroupCollectionCard
                        :group-collection="groupCollection"
                        pickable
                        :is-picked="isSelected(groupCollection)"
                        :class="{ 'opacity-60': groupCollection.contains_word_group }"
                        @pick="select(groupCollection)"
                    >
                        <template #footer>
                            <span class="inline-flex items-center gap-1.5 font-medium">
                                <AppIcon :name="groupCollection.contains_word_group || isSelected(groupCollection) ? 'check' : 'plus'" />
                                {{
                                    groupCollection.contains_word_group
                                        ? $t('addToCollection.picker.alreadyAdded')
                                        : isSelected(groupCollection)
                                          ? $t('addToCollection.picker.selected')
                                          : $t('addToCollection.picker.select')
                                }}
                            </span>
                        </template>
                    </GroupCollectionCard>
                </li>
            </ul>

            <CardGridSkeleton v-if="list.isLoading.value || list.isLoadingMore.value" class="mt-4" />
            <p v-else-if="list.hasFailed.value || list.hasMoreFailed.value" role="alert" class="mt-4 text-red-600 dark:text-red-400">
                {{ $t('addToCollection.picker.loadFailed') }}
                <button type="button" class="underline" @click="list.hasFailed.value ? list.reload() : list.loadMore()">{{ $t('common.retry') }}</button>
            </p>
            <div v-else-if="list.hasMore.value" class="mt-4 flex justify-center">
                <button type="button" :class="secondaryButtonClass" @click="list.loadMore()">{{ $t('common.showMore') }}</button>
            </div>
        </div>

        <template #actions>
            <button type="button" :class="[secondaryButtonClass, 'w-full sm:w-auto']" :disabled="isProcessing" @click="isOpen = false">
                {{ $t('common.cancel') }}
            </button>
            <button type="button" :class="[primaryButtonClass, 'w-full sm:w-auto']" :disabled="!selected || isProcessing" @click="submit">
                {{ isProcessing ? $t('addToCollection.processing') : $t('addToCollection.picker.submit') }}
            </button>
            <div class="text-sm sm:order-first sm:mr-auto" aria-live="polite">
                <p v-if="error" role="alert" class="text-red-600 dark:text-red-400">{{ error }}</p>
                <p v-else-if="selected && wordGroup.visibility === 'private'" class="text-zinc-600 dark:text-zinc-400">
                    {{ $t('addToCollection.privateHint') }}
                </p>
            </div>
        </template>
    </ModalDialog>
</template>
