import { http } from '@/lib/http';
import type { SearchParams } from '@/api/search';
import type { PaginatedResponse, ResourceResponse } from '@/types/api';
import type { GroupCollection, Locale, Visibility, WordGroup } from '@/types/models';

export interface WordGroupPayload {
    name: string;
    visibility: Visibility;
    accepts_contributions: boolean;
    contributions_members_only: boolean;
}

export interface CreateWordGroupPayload extends WordGroupPayload {
    /** Chosen on creation, it cannot be changed afterwards. */
    language: Locale;
}

/** The search of the collections a group can be added to: the Explorer's, in the group's language. */
export type CollectionTargetsParams = Pick<SearchParams, 'q' | 'owner' | 'favorites' | 'sort' | 'direction' | 'page' | 'perPage'>;

/**
 * Collections the current user can add the group to, in its language, each flagged when it already contains it,
 * searched, filtered and sorted like the Explorer's collections.
 */
export async function fetchCollectionTargets(
    wordGroupId: string,
    { q, owner, favorites, sort, direction, page, perPage }: CollectionTargetsParams,
): Promise<PaginatedResponse<GroupCollection>> {
    const { data } = await http.get<PaginatedResponse<GroupCollection>>(`/api/word-groups/${wordGroupId}/collection-targets`, {
        params: { q: q || undefined, owner, favorites: favorites ? 1 : undefined, sort, direction, page, per_page: perPage },
    });

    return data;
}

/** The given collection, when the current user can still add the group to it; null otherwise. */
export async function fetchCollectionTarget(wordGroupId: string, groupCollectionId: string): Promise<GroupCollection | null> {
    const { data } = await http.get<ResourceResponse<GroupCollection[]>>(`/api/word-groups/${wordGroupId}/collection-targets`, {
        params: { group_collection_id: groupCollectionId },
    });

    return data.data[0] ?? null;
}

export async function fetchWordGroup(id: string): Promise<WordGroup> {
    const { data } = await http.get<ResourceResponse<WordGroup>>(`/api/word-groups/${id}`);

    return data.data;
}

/** Loads the requested word groups visible to the current user, with their word counts. */
export async function fetchWordGroupsByIds(ids: string[]): Promise<WordGroup[]> {
    const { data } = await http.get<ResourceResponse<WordGroup[]>>('/api/word-groups', { params: { ids } });

    return data.data;
}

export async function createWordGroup(payload: CreateWordGroupPayload): Promise<WordGroup> {
    const { data } = await http.post<ResourceResponse<WordGroup>>('/api/word-groups', payload);

    return data.data;
}

export async function updateWordGroup(id: string, payload: WordGroupPayload): Promise<WordGroup> {
    const { data } = await http.patch<ResourceResponse<WordGroup>>(`/api/word-groups/${id}`, payload);

    return data.data;
}

/** Copies a group into a new private group of the current user, closed to contributions. */
export async function duplicateWordGroup(id: string): Promise<WordGroup> {
    const { data } = await http.post<ResourceResponse<WordGroup>>(`/api/word-groups/${id}/duplicate`);

    return data.data;
}

/** Deletes a group with its words; collections containing it lose it. */
export async function deleteWordGroup(id: string): Promise<void> {
    await http.delete(`/api/word-groups/${id}`);
}
