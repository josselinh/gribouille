import type { ComputedRef, MaybeRefOrGetter } from 'vue';
import type { WordOrder } from '@/api/words';
import { useListOrder } from '@/composables/useListOrder';
import type { SortDirection, WordSort } from '@/types/models';

/** Direction applied when choosing each criterion: alphabetical for text, most recent or best first otherwise. */
export const WORD_SORT_DEFAULT_DIRECTIONS: Record<WordSort, SortDirection> = {
    name: 'asc',
    author: 'asc',
    created: 'desc',
    updated: 'desc',
    score: 'desc',
};

/**
 * Order of the words of a group (`useListOrder`), most recently added first by default. `unavailableSorts` (sorts a
 * visitor may not use) fall back to the default.
 */
export function useWordOrder(unavailableSorts: MaybeRefOrGetter<WordSort[]> = []): {
    order: ComputedRef<WordOrder>;
    sortWords: (sort: WordSort, direction: SortDirection) => Promise<void>;
} {
    const { order, sortList } = useListOrder(WORD_SORT_DEFAULT_DIRECTIONS, { sort: 'created', direction: 'desc' }, unavailableSorts);

    return { order, sortWords: sortList };
}
