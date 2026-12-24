import { http } from '@/lib/http';
import type { PaginatedResponse } from '@/types/api';
import type { GroupCollection, Locale, SearchScope, SearchSort, SortDirection, Visibility, WordGroup } from '@/types/models';

export interface SearchParams {
    /** Searched in names only; empty lists everything visible. */
    q: string;
    show: SearchScope;
    /** The Explorer's sections: whose items are kept (all, others', mine, shared with me), replacing `show`. */
    owner?: Exclude<SearchScope, 'favorites'>;
    /** The Explorer's sections: only the user's favorites, combined with `owner`. */
    favorites?: boolean;
    /** Only public items (e.g. home page). */
    visibility?: Extract<Visibility, 'public'>;
    /** Only items created by this user ID. */
    creator?: string;
    /** Language of the content; every language when null. */
    language: Locale | null;
    /** Several languages of the content (sent as `language[]`), replacing `language` when not empty. */
    languages?: Locale[];
    /** The scope's default by default: `favorited` for the favorites, `shared` for the shared items, `recent` otherwise. */
    sort?: SearchSort;
    /** The sort's natural direction by default (alphabetical for the name, the most recent, popular, largest, favorited or shared first otherwise). */
    direction?: SortDirection;
    page: number;
    /** 12 by default, 24 at most. */
    perPage?: number;
}

function toQuery({ q, show, owner, favorites, visibility, creator, language, languages, sort, direction, page, perPage }: SearchParams) {
    return {
        q: q || undefined,
        show,
        owner,
        favorites: favorites ? 1 : undefined,
        visibility,
        creator: creator || undefined,
        language: languages?.length ? languages : (language ?? undefined),
        sort,
        direction,
        page,
        per_page: perPage,
    };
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
