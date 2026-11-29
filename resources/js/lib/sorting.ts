import type { SortDirection } from '@/types/models';

/** Order of a list: the criterion and its direction. */
export interface ListOrder<T extends string> {
    sort: T;
    direction: SortDirection;
}

/** A criterion offered by `SortControl`, with what each direction means ("De A à Z", "Les plus récents d’abord"). */
export interface SortCriterion<T extends string> {
    value: T;
    label: string;
    directionLabels: Record<SortDirection, string>;
}
