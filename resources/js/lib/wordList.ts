import { foldedForSearch, type ListOrder } from '@/lib/sorting';
import type { Word, WordSort } from '@/types/models';

/**
 * Search and order of the words of a group, applied by the page itself: the API sends every word of the group at once,
 * so searching or sorting does not ask it again. They follow the order the API used to give (`WordBuilder::orderBySort()`).
 */

function timestamp(date: string | null): number {
    const time = date ? Date.parse(date) : Number.NaN;

    return Number.isNaN(time) ? 0 : time;
}

/**
 * The words whose name contains the search (regardless of case and accents), in the given order: by name, author
 * (words whose author deleted their account last, whatever the direction), addition, last change, or score (upvotes
 * minus downvotes, then most upvotes). Ties come most recently added first.
 */
export function listWords(words: Word[], { search, order, locale }: { search: string; order: ListOrder<WordSort>; locale: string }): Word[] {
    const collator = new Intl.Collator(locale, { sensitivity: 'base', numeric: true });
    const foldedSearch = foldedForSearch(search, locale);
    const sign = order.direction === 'asc' ? 1 : -1;

    const compareBySort = (first: Word, second: Word): number => {
        switch (order.sort) {
            case 'name':
                return sign * collator.compare(first.name, second.name);
            case 'author': {
                const [firstAuthor, secondAuthor] = [first.creator?.name ?? null, second.creator?.name ?? null];
                if (firstAuthor === null || secondAuthor === null) {
                    return Number(firstAuthor === null) - Number(secondAuthor === null);
                }

                return sign * collator.compare(firstAuthor, secondAuthor);
            }
            case 'created':
                return sign * (timestamp(first.created_at) - timestamp(second.created_at));
            case 'updated':
                return sign * (timestamp(first.updated_at) - timestamp(second.updated_at));
            case 'score':
                return (
                    sign * (first.upvotes_count - first.downvotes_count - (second.upvotes_count - second.downvotes_count)) ||
                    sign * (first.upvotes_count - second.upvotes_count)
                );
        }
    };

    const compare = (first: Word, second: Word): number =>
        compareBySort(first, second) ||
        timestamp(second.created_at) - timestamp(first.created_at) ||
        (second.id < first.id ? -1 : second.id > first.id ? 1 : 0);

    return words.filter((word) => foldedSearch === '' || foldedForSearch(word.name, locale).includes(foldedSearch)).sort(compare);
}
