import { http } from '@/lib/http';
import type { CreateWordsResponse, ResourceResponse, WordsResponse } from '@/types/api';
import type { SortDirection, Word, WordSort, WordVote } from '@/types/models';

export interface WordOrder {
    sort: WordSort;
    direction: SortDirection;
}

export interface WordListOptions {
    order?: WordOrder;
    /** Only the current user's words (logged-in users only). */
    onlyMine?: boolean;
    /** Part of the name of the words to keep. */
    search?: string;
}

/**
 * Words of a group with their votes, in the given order (most recently added first by default); with `onlyMine`, only
 * those of the current user; with `search`, only those whose name contains it.
 */
export async function fetchWords(wordGroupId: string, page = 1, { order, onlyMine = false, search = '' }: WordListOptions = {}): Promise<WordsResponse> {
    const { data } = await http.get<WordsResponse>(`/api/word-groups/${wordGroupId}/words`, {
        params: { page, ...order, author: onlyMine ? 'me' : undefined, q: search || undefined },
    });

    return data;
}

/**
 * Adds several words at once. Words already in the group are skipped and invalid ones are
 * reported, without preventing the others from being added.
 */
export async function createWords(wordGroupId: string, names: string[]): Promise<CreateWordsResponse> {
    const { data } = await http.post<CreateWordsResponse>(`/api/word-groups/${wordGroupId}/words`, { names });

    return data;
}

export interface WordRename {
    id: string;
    name: string;
}

/**
 * Renames several words of a group at once: nothing is renamed unless every name is valid and the
 * user may update every word. Validation errors are keyed by position (`words.N.name`).
 */
export async function updateWords(wordGroupId: string, words: WordRename[]): Promise<void> {
    await http.patch(`/api/word-groups/${wordGroupId}/words`, { words });
}

/** Deletes several words of a group at once: nothing is deleted unless the user may delete every one of them. */
export async function deleteWords(wordGroupId: string, wordIds: string[]): Promise<void> {
    await http.delete(`/api/word-groups/${wordGroupId}/words`, { data: { word_ids: wordIds } });
}

/** Records the current user's vote (null removes it) and returns the word with its updated counts. */
export async function voteForWord(id: string, vote: WordVote | null): Promise<Word> {
    const { data } =
        vote === null
            ? await http.delete<ResourceResponse<Word>>(`/api/words/${id}/vote`)
            : await http.put<ResourceResponse<Word>>(`/api/words/${id}/vote`, { vote });

    return data.data;
}
