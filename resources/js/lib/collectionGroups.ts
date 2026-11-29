import type { ListOrder } from '@/lib/sorting';
import type { SortDirection, WordGroup } from '@/types/models';

/**
 * Search, filter and order of the groups shown by a collection page. Its groups are not paginated: they are all
 * loaded with the collection, so the page filters and sorts them itself, without asking the API.
 */

/** Criterion by which the groups of a collection are listed. */
export type CollectionGroupSort = 'name' | 'added' | 'words' | 'updated';

export const COLLECTION_GROUP_SORTS: CollectionGroupSort[] = ['name', 'added', 'words', 'updated'];

/** Direction applied when choosing each criterion: alphabetical for the name, latest or largest first otherwise. */
export const COLLECTION_GROUP_SORT_DEFAULT_DIRECTIONS: Record<CollectionGroupSort, SortDirection> = {
    name: 'asc',
    added: 'desc',
    words: 'desc',
    updated: 'desc',
};

/** Alphabetical by default, as the API sends them. */
export const DEFAULT_COLLECTION_GROUP_ORDER: ListOrder<CollectionGroupSort> = { sort: 'name', direction: 'asc' };

/** Which groups are shown: every one, the user's favorites, or the groups they created (logged-in users only). */
export type CollectionGroupFilter = 'all' | 'favorites' | 'mine';

export const COLLECTION_GROUP_FILTERS: CollectionGroupFilter[] = ['all', 'favorites', 'mine'];

/** Lower case without accents, so that the search compares names the way the database does. */
function folded(value: string, locale: string): string {
    return value.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase(locale);
}

function timestamp(date: string | null | undefined): number | null {
    const time = date ? Date.parse(date) : Number.NaN;

    return Number.isNaN(time) ? null : time;
}

/**
 * The groups whose name contains the search and that the filter keeps, in the given order; ties, and groups without
 * the sorted value (an old addition has no date), come by name.
 */
export function listCollectionGroups(
    wordGroups: WordGroup[],
    { search, filter, order, userId, locale }: {
        search: string;
        filter: CollectionGroupFilter;
        order: ListOrder<CollectionGroupSort>;
        userId: string | null;
        locale: string;
    },
): WordGroup[] {
    const collator = new Intl.Collator(locale, { sensitivity: 'base', numeric: true });
    const foldedSearch = folded(search, locale);
    const sign = order.direction === 'asc' ? 1 : -1;

    const value = (wordGroup: WordGroup): number | null => {
        switch (order.sort) {
            case 'added':
                return timestamp(wordGroup.added_at);
            case 'updated':
                return timestamp(wordGroup.updated_at);
            case 'words':
                return wordGroup.words_count ?? null;
            case 'name':
                return null;
        }
    };

    const compare = (first: WordGroup, second: WordGroup): number => {
        if (order.sort === 'name') {
            return sign * collator.compare(first.name, second.name);
        }
        const [firstValue, secondValue] = [value(first), value(second)];
        if (firstValue !== secondValue) {
            if (firstValue === null) {
                return 1;
            }
            if (secondValue === null) {
                return -1;
            }

            return sign * (firstValue - secondValue);
        }

        return collator.compare(first.name, second.name);
    };

    return wordGroups
        .filter((wordGroup) => foldedSearch === '' || folded(wordGroup.name, locale).includes(foldedSearch))
        .filter((wordGroup) => {
            switch (filter) {
                case 'favorites':
                    return wordGroup.is_favorite === true;
                case 'mine':
                    return userId !== null && wordGroup.creator?.id === userId;
                case 'all':
                    return true;
            }
        })
        .sort(compare);
}
