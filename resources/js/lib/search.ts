import type { SearchScope, SearchSort, SortDirection } from '@/types/models';

/**
 * Filters and sorts of a search among the groups and collections the user can see, shared by the Explorer and the
 * dialog choosing the groups of a game.
 */

/** Whose groups and collections are shown, a single pill checked at most; `all`, none checked, has no pill. */
export const SEARCH_OWNER_FILTERS = ['others', 'mine', 'shared', 'favorites'] as const satisfies readonly SearchScope[];

/**
 * Translation key of an owner filter's label: its own wording for a list of collections only, whose word is feminine
 * in French ("Celles des autres"), the generic one otherwise.
 */
export function ownerFilterLabelKey(value: (typeof SEARCH_OWNER_FILTERS)[number], onlyCollections: boolean): string {
    return onlyCollections ? `search.filters.collectionOwner.${value}` : `search.filters.owner.${value}`;
}

/** Direction of each sort when none is chosen, matching `SearchSort::defaultDirection()`. */
export const SEARCH_DEFAULT_DIRECTIONS: Record<SearchSort, SortDirection> = {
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
export function searchSortsFor(owner: SearchScope): SearchSort[] {
    if (owner === 'favorites') {
        return ['favorited', 'recent', 'name'];
    }

    return owner === 'shared' ? ['shared', 'recent', 'name'] : ['recent', 'popular', 'largest', 'name'];
}
