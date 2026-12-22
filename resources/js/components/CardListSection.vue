<script setup lang="ts" generic="T extends { id: string }">
import { RouterLink, type RouteLocationRaw } from 'vue-router';
import CardGridSkeleton from '@/components/CardGridSkeleton.vue';
import EmptyState, { type EmptyStateIcon } from '@/components/EmptyState.vue';
import LoadError from '@/components/LoadError.vue';
import PaginationNav from '@/components/PaginationNav.vue';
import { secondaryButtonClass } from '@/lib/buttons';
import { cardGridItemClass } from '@/lib/cards';
import { cardSectionHeaderClass, cardSectionTitleClass, listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import type { PaginatedResponse } from '@/types/api';

/**
 * Section listing groups or collections as cards, in a list panel (`@/lib/sections`): a header with the title and
 * the total on the left and optional actions at the end,
 * the filters under it (`filters` slot), the cards rendered through the `item` slot, then a "see all" link (preview), the
 * pagination (`paginated`) or a "Show more" button adding the next page under the cards (`loadMore`, from
 * `useLoadMoreList()`).
 * With `plain`, no panel: the title is that of a section of the page, the cards right under it.
 * Used by the Explorer, the home page and the user pages.
 */
withDefaults(
    defineProps<{
        sectionId: string;
        title: string;
        result: PaginatedResponse<T> | null;
        isLoading: boolean;
        hasFailed: boolean;
        /** Shown when the list is empty, unless the `empty` slot is given. */
        emptyMessage?: string;
        emptyIcon?: EmptyStateIcon;
        /** Shown in preview mode when there are more results than displayed. */
        seeAll?: { label: string; to: RouteLocationRaw };
        paginated: boolean;
        /** Query string parameter holding the page (several paginated lists on one page). */
        pageParam?: string;
        /** Instead of the pagination: whether a next page can be added, is being loaded, or failed to load. */
        loadMore?: { hasMore: boolean; isLoading: boolean; hasFailed: boolean };
        /** Without the panel, among the other sections of a page. */
        plain?: boolean;
        /** Number of skeleton cards shown during the initial load. */
        skeletonCount?: number;
    }>(),
    { emptyMessage: '', seeAll: undefined, pageParam: 'page', loadMore: undefined, plain: false, skeletonCount: 6 },
);

defineEmits<{
    retry: [];
    /** "Show more" was clicked, or the loading of the next page is tried again. */
    more: [];
}>();

defineSlots<{
    item(props: { item: T }): unknown;
    actions?(): unknown;
    /** Filters of the list, under its header. */
    filters?(): unknown;
    empty?(): unknown;
}>();
</script>

<template>
    <section :aria-labelledby="`${sectionId}-title`" :class="plain ? undefined : listPanelClass">
        <div :class="plain ? cardSectionHeaderClass : listPanelHeaderClass">
            <h2 :id="`${sectionId}-title`" :class="plain ? cardSectionTitleClass : 'text-lg font-semibold'">
                {{ title }}
                <span v-if="result" class="font-normal text-zinc-500 dark:text-zinc-400">({{ result.meta.total }})</span>
            </h2>
            <slot name="actions" />
        </div>
        <div v-if="$slots.filters" class="mt-4 flex flex-col gap-3">
            <slot name="filters" />
        </div>

        <CardGridSkeleton v-if="isLoading && !result" class="mt-4" :count="skeletonCount" />
        <LoadError v-else-if="hasFailed" class="mt-4" :message="$t('common.listLoadFailed')" @retry="$emit('retry')" />
        <div v-else-if="result?.data.length === 0" class="mt-4">
            <slot name="empty">
                <EmptyState :message="emptyMessage" :icon="emptyIcon" boxed />
            </slot>
        </div>
        <template v-else-if="result">
            <ul class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3" :class="{ 'opacity-60': isLoading }">
                <li v-for="item in result.data" :key="item.id" :class="cardGridItemClass">
                    <slot name="item" :item="item" />
                </li>
            </ul>
            <div v-if="seeAll" class="mt-3 flex justify-end">
                <RouterLink :to="seeAll.to" class="py-1 text-sm font-medium text-brand-700 dark:text-brand-300 underline hover:text-brand-800 dark:hover:text-brand-200">
                    {{ seeAll.label }}
                </RouterLink>
            </div>
            <div v-if="loadMore && (loadMore.hasMore || loadMore.hasFailed)" class="mt-6 flex flex-col items-center gap-2">
                <p v-if="loadMore.hasFailed" role="alert" class="text-red-600 dark:text-red-400">{{ $t('common.listLoadFailed') }}</p>
                <button type="button" :class="secondaryButtonClass" :disabled="loadMore.isLoading" @click="$emit('more')">
                    {{ loadMore.isLoading ? $t('common.loading') : loadMore.hasFailed ? $t('common.retry') : $t('common.showMore') }}
                </button>
            </div>
            <PaginationNav
                v-else-if="paginated"
                class="mt-6"
                :page-param="pageParam"
                :current-page="result.meta.current_page"
                :last-page="result.meta.last_page"
            />
        </template>
    </section>
</template>
