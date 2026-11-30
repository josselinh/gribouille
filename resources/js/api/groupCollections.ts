import { http } from '@/lib/http';
import type { ResourceResponse } from '@/types/api';
import type { GroupCollection, GroupCollectionDetail, Locale, Visibility } from '@/types/models';

export interface GroupCollectionPayload {
    name: string;
    visibility: Visibility;
    accepts_contributions: boolean;
    contributions_members_only: boolean;
}

/** A new collection is empty: its groups are added afterwards. */
export interface CreateGroupCollectionPayload extends GroupCollectionPayload {
    /** Every group must be in it. Chosen on creation, it cannot be changed afterwards. */
    language: Locale;
}

export async function fetchGroupCollection(id: string): Promise<GroupCollectionDetail> {
    const { data } = await http.get<ResourceResponse<GroupCollectionDetail>>(`/api/group-collections/${id}`);

    return data.data;
}

export async function createGroupCollection(payload: CreateGroupCollectionPayload): Promise<GroupCollection> {
    const { data } = await http.post<ResourceResponse<GroupCollection>>('/api/group-collections', payload);

    return data.data;
}

export async function updateGroupCollection(id: string, payload: GroupCollectionPayload): Promise<GroupCollection> {
    const { data } = await http.patch<ResourceResponse<GroupCollection>>(`/api/group-collections/${id}`, payload);

    return data.data;
}

export async function attachWordGroup(groupCollectionId: string, wordGroupId: string): Promise<void> {
    await http.post(`/api/group-collections/${groupCollectionId}/word-groups`, { word_group_id: wordGroupId });
}

/**
 * Removes several groups from a collection at once: nothing is removed unless the user may remove every one
 * of them; the collection may be left empty.
 */
export async function detachWordGroups(groupCollectionId: string, wordGroupIds: string[]): Promise<void> {
    await http.delete(`/api/group-collections/${groupCollectionId}/word-groups`, { data: { word_group_ids: wordGroupIds } });
}

/**
 * Copies a collection, with copies of the groups the user can see (their own groups are kept as they are),
 * into a new private collection of the current user. The groups hidden from the user are left out.
 */
export async function duplicateGroupCollection(id: string, copyWordGroups = true): Promise<GroupCollection> {
    const { data } = await http.post<ResourceResponse<GroupCollection>>(`/api/group-collections/${id}/duplicate`, {
        copy_word_groups: copyWordGroups,
    });

    return data.data;
}

/** Deletes a collection; its groups are kept. */
export async function deleteGroupCollection(id: string): Promise<void> {
    await http.delete(`/api/group-collections/${id}`);
}
