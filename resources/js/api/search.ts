import { http } from '@/lib/http';
import type { PaginatedResponse } from '@/types/api';
import type { GroupCollection, Locale, SearchScope, SearchSort, SortDirection, WordGroup } from '@/types/models';

export interface SearchParams {
    /** Searched in names only; empty lists everything visible. */
    q: string;
    show: SearchScope;
    /** Language of the content; every language when null. */
    language: Locale | null;
    /** The scope's default by default: `favorited` for the favorites, `shared` for the shared items, `recent` otherwise. */
    sort?: SearchSort;
    /** The sort's natural direction by default (alphabetical for the name, the most recent, popular, largest, favorited or shared first otherwise). */
    direction?: SortDirection;
    page: number;
    /** 12 by default, 24 at most. */
    perPage?: number;
}

function toQuery({ q, show, language, sort, direction, page, perPage }: SearchParams) {
    return { q: q || undefined, show, language: language ?? undefined, sort, direction, page, per_page: perPage };
}

/** Groups the current user can see (own and public), names starting with `q` first, then `sort`. */
export async function fetchWordGroupSearchResults(params: SearchParams): Promise<PaginatedResponse<WordGroup>> {
    const { data } = await http.get<PaginatedResponse<WordGroup>>('/api/search/word-groups', { params: toQuery(params) });

    return data;
}

/** Collections the current user can see (own and public), names starting with `q` first, then `sort`. */
export async function fetchGroupCollectionSearchResults(
    params: SearchParams,
): Promise<PaginatedResponse<GroupCollection>> {
    const { data } = await http.get<PaginatedResponse<GroupCollection>>('/api/search/group-collections', {
        params: toQuery(params),
    });

    return data;
}
