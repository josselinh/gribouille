<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import SortControl from '@/components/SortControl.vue';
import type { SortCriterion } from '@/lib/sorting';
import type { SortDirection, WordSort } from '@/types/models';

/** Order of a group's words (`SortControl` with the criteria of the words). */
const props = defineProps<{
    sort: WordSort;
    direction: SortDirection;
    /** Direction applied when choosing each criterion. */
    defaultDirections: Record<WordSort, SortDirection>;
    /** Offers sorting by author (not to visitors, who do not see the authors). */
    showAuthor: boolean;
    /** Criteria shown but asking to log in. */
    lockedSorts: WordSort[];
}>();

const emit = defineEmits<{
    sort: [sort: WordSort, direction: SortDirection];
}>();

const { t } = useI18n();

const sorts: WordSort[] = ['created', 'name', 'score', 'author', 'updated'];

const criteria = computed<SortCriterion<WordSort>[]>(() =>
    sorts
        .filter((sort) => sort !== 'author' || props.showAuthor)
        .map((sort) => ({
            value: sort,
            label: t(`words.sort.criteria.${sort}`),
            directionLabels: { asc: t(`words.sort.directions.${sort}.asc`), desc: t(`words.sort.directions.${sort}.desc`) },
        })),
);
</script>

<template>
    <SortControl
        :criteria="criteria"
        :sort="sort"
        :direction="direction"
        :default-directions="defaultDirections"
        :legend="$t('words.sort.legend')"
        :locked-sorts="lockedSorts"
        @sort="(sort, direction) => emit('sort', sort, direction)"
    />
</template>
