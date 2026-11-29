import { computed, toValue, type ComputedRef, type MaybeRefOrGetter } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { ListOrder } from '@/lib/sorting';
import type { SortDirection } from '@/types/models';

/**
 * Order of a list, kept in the URL (`?sort=…&direction=…`) except the default one, and a direction left out when it is
 * the criterion's natural one (`defaultDirections`). `unavailableSorts` (sorts a visitor may not use) fall back to the
 * default; changing the order goes back to the first page.
 */
export function useListOrder<T extends string>(
    defaultDirections: Record<T, SortDirection>,
    defaultOrder: ListOrder<T>,
    unavailableSorts: MaybeRefOrGetter<T[]> = [],
): {
    order: ComputedRef<ListOrder<T>>;
    sortList: (sort: T, direction: SortDirection) => Promise<void>;
} {
    const route = useRoute();
    const router = useRouter();

    const isSort = (value: unknown): value is T =>
        typeof value === 'string' && Object.hasOwn(defaultDirections, value) && !toValue(unavailableSorts).includes(value as T);

    const order = computed<ListOrder<T>>(() => {
        const sort = route.query.sort;
        if (!isSort(sort)) {
            return defaultOrder;
        }
        const direction = route.query.direction;

        return { sort, direction: direction === 'asc' || direction === 'desc' ? direction : defaultDirections[sort] };
    });

    async function sortList(sort: T, direction: SortDirection): Promise<void> {
        const isDefault = sort === defaultOrder.sort && direction === defaultOrder.direction;
        await router.push({
            query: {
                ...route.query,
                page: undefined,
                sort: isDefault ? undefined : sort,
                direction: isDefault || direction === defaultDirections[sort] ? undefined : direction,
            },
        });
    }

    return { order, sortList };
}
