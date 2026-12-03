import { http } from '@/lib/http';
import type { Locale } from '@/types/models';

/** A word to export, with its score (upvotes minus downvotes). */
export interface ExportedWord {
    name: string;
    score: number;
}

export interface ExportedWordGroup {
    id: string;
    name: string;
    /** Sorted by name. */
    words: ExportedWord[];
}

/** A group of a prepared game, with its language. */
export interface ExportedWordGroupWithLanguage extends ExportedWordGroup {
    language: Locale;
}

/** The requested groups the user can see, sorted by name, with their words; the others are left out. */
export async function fetchWordGroupsExport(ids: string[]): Promise<ExportedWordGroupWithLanguage[]> {
    const { data } = await http.get<{ data: { word_groups: ExportedWordGroupWithLanguage[] } }>('/api/export/word-groups', { params: { ids } });

    return data.data.word_groups;
}

/** Groups of a collection visible to the user, sorted by name, with their words. */
export async function fetchGroupCollectionExport(id: string): Promise<ExportedWordGroup[]> {
    const { data } = await http.get<{ data: { word_groups: ExportedWordGroup[] } }>(`/api/group-collections/${id}/export`);

    return data.data.word_groups;
}
