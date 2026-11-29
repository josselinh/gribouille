import { computed, type ComputedRef } from 'vue';
import { useRoute, useRouter } from 'vue-router';

/**
 * Shortest search applied: one letter would match nearly every word. Two, not three, so that two-letter words ("TV")
 * can be found.
 */
export const WORD_SEARCH_MIN_LENGTH = 2;

/** The search applied for what the user typed: nothing while it is too short. */
function normalizedSearch(value: string): string {
    const search = value.trim();

    return search.length >= WORD_SEARCH_MIN_LENGTH ? search : '';
}

/**
 * Search among the words of a group, kept in the URL (`?q=…`, left out when empty or too short). Searching goes back
 * to the first page and replaces the history entry, so that typing does not pile up entries (the breadcrumb trail is
 * kept).
 */
export function useWordSearch(): {
    search: ComputedRef<string>;
    searchWords: (value: string) => Promise<void>;
} {
    const route = useRoute();
    const router = useRouter();

    const search = computed(() => (typeof route.query.q === 'string' ? normalizedSearch(route.query.q) : ''));

    async function searchWords(value: string): Promise<void> {
        const q = normalizedSearch(value);
        if (q === search.value) {
            return;
        }
        await router.replace({ query: { ...route.query, page: undefined, q: q || undefined } });
    }

    return { search, searchWords };
}
