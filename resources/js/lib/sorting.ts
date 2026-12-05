import type { SortDirection } from '@/types/models';

/** Order of a list: the criterion and its direction. */
export interface ListOrder<T extends string> {
    sort: T;
    direction: SortDirection;
}

/** A criterion offered by `SortControl`, with what each direction means ("A to Z", "Most recent first"). */
export interface SortCriterion<T extends string> {
    value: T;
    label: string;
    directionLabels: Record<SortDirection, string>;
}

/** Lower case without accents, so that a search made in the page compares names the way the database does. */
export function foldedForSearch(value: string, locale: string): string {
    return value.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase(locale);
}
