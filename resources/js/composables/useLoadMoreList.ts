import { computed, ref, watch, type WatchSource } from 'vue';
import type { PaginatedResponse } from '@/types/api';

/**
 * Loads a paginated API list a page at a time, each page asked for ("Show more") being added under the ones shown;
 * `result` holds every item loaded, with the meta of the last page. The list starts again from its first page
 * whenever one of the `sources` (e.g. search filters) changes; the pages loaded are not kept in the URL. `fetchPage`
 * may return null when the list should not be shown. A failure of a further page keeps the items shown
 * (`hasMoreFailed`).
 */
export function useLoadMoreList<T>(fetchPage: (page: number) => Promise<PaginatedResponse<T> | null>, sources: WatchSource[] = []) {
    const result = ref<PaginatedResponse<T> | null>(null);
    const isLoading = ref(true);
    const hasFailed = ref(false);
    const isLoadingMore = ref(false);
    const hasMoreFailed = ref(false);
    /** Number of the latest request, so that an answer to a former one (filters changed meanwhile) is ignored. */
    let request = 0;

    const hasMore = computed(() => result.value !== null && result.value.meta.current_page < result.value.meta.last_page);

    async function reload(): Promise<void> {
        const current = ++request;
        isLoading.value = true;
        hasFailed.value = false;
        isLoadingMore.value = false;
        hasMoreFailed.value = false;
        try {
            const loaded = (await fetchPage(1)) as PaginatedResponse<T> | null;
            if (current === request) {
                result.value = loaded as typeof result.value;
            }
        } catch {
            if (current === request) {
                hasFailed.value = true;
            }
        } finally {
            if (current === request) {
                isLoading.value = false;
            }
        }
    }

    async function loadMore(): Promise<void> {
        if (!result.value || !hasMore.value || isLoadingMore.value) {
            return;
        }
        const current = ++request;
        isLoadingMore.value = true;
        hasMoreFailed.value = false;
        try {
            const loaded = (await fetchPage(result.value.meta.current_page + 1)) as PaginatedResponse<T> | null;
            if (current === request && loaded && result.value) {
                result.value = { ...loaded, data: [...result.value.data, ...loaded.data] } as typeof result.value;
            }
        } catch {
            if (current === request) {
                hasMoreFailed.value = true;
            }
        } finally {
            if (current === request) {
                isLoadingMore.value = false;
            }
        }
    }

    watch(sources, reload, { immediate: true });

    return { result, isLoading, hasFailed, hasMore, isLoadingMore, hasMoreFailed, reload, loadMore };
}
