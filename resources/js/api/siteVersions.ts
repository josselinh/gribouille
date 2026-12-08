import { http } from '@/lib/http';
import type { Locale } from '@/types/models';

/** The number of lists (groups and collections) the current user can see in each version of the site, by language. */
export async function fetchSiteVersionListsCounts(): Promise<Partial<Record<Locale, number>>> {
    const { data } = await http.get<{ data: { language: Locale; lists_count: number }[] }>('/api/site-versions');

    return Object.fromEntries(data.data.map((version) => [version.language, version.lists_count]));
}
