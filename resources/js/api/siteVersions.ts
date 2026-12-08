import { http } from '@/lib/http';
import type { Locale } from '@/types/models';

/** What a version of the site holds for the current user: the groups they can see in it and the words of those groups. */
export interface SiteVersionContents {
    wordGroupsCount: number;
    wordsCount: number;
}

interface SiteVersionPayload {
    language: Locale;
    word_groups_count: number;
    words_count: number;
}

/** The contents of each version of the site, by language. */
export async function fetchSiteVersionContents(): Promise<Partial<Record<Locale, SiteVersionContents>>> {
    const { data } = await http.get<{ data: SiteVersionPayload[] }>('/api/site-versions');

    return Object.fromEntries(
        data.data.map((version) => [version.language, { wordGroupsCount: version.word_groups_count, wordsCount: version.words_count }]),
    );
}
