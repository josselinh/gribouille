<script setup lang="ts" generic="T extends string">
import { computed } from 'vue';
import AppIcon from '@/components/AppIcon.vue';
import ScrollingRow from '@/components/ScrollingRow.vue';
import { explorerPillClass, listPillClass } from '@/lib/buttons';
import type { SortCriterion } from '@/lib/sorting';
import type { SortDirection } from '@/types/models';

/**
 * Order of a list: one pill per criterion, the active one showing its direction with an arrow.
 * Choosing a criterion sorts in its natural direction; clicking the active one again reverses it.
 * The pills stay on one line after the prefix, scrolling horizontally when they do not fit (`ScrollingRow`).
 */
const props = withDefaults(defineProps<{
    criteria: SortCriterion<T>[];
    sort: T;
    direction: SortDirection;
    /** Direction applied when choosing each criterion. */
    defaultDirections: Record<T, SortDirection>;
    /** Name of the group of pills for screen readers ("Sort the words by"). */
    legend: string;
    /** `large` among the Explorer's filters, whose pills are larger than those of a list. */
    size?: 'small' | 'large';
}>(), { size: 'small' });

const isLarge = computed(() => props.size === 'large');

const emit = defineEmits<{
    sort: [sort: T, direction: SortDirection];
}>();

function choose(option: T): void {
    emit('sort', option, option === props.sort ? (props.direction === 'asc' ? 'desc' : 'asc') : props.defaultDirections[option]);
}

</script>

<template>
    <fieldset class="flex min-w-0 max-w-full items-center" :class="isLarge ? 'gap-2' : 'gap-1.5'">
        <legend class="sr-only">{{ legend }}</legend>
        <span class="shrink-0 text-zinc-500 dark:text-zinc-400" :class="isLarge ? 'text-sm' : 'text-xs'" aria-hidden="true">{{ $t('words.sort.prefix') }}</span>
        <ScrollingRow :class="isLarge ? 'gap-2 pointer-coarse:-my-2 pointer-coarse:py-2' : 'gap-1.5 pointer-coarse:-my-3 pointer-coarse:py-3'">
            <template v-for="criterion in criteria" :key="criterion.value">
                <button
                    type="button"
                    :class="(isLarge ? explorerPillClass : listPillClass)(sort === criterion.value)"
                    :aria-pressed="sort === criterion.value"
                    :title="sort === criterion.value ? `${criterion.directionLabels[direction]} · ${$t('words.sort.reverse')}` : undefined"
                    @click="choose(criterion.value)"
                >
                    {{ criterion.label }}
                    <template v-if="sort === criterion.value">
                        <AppIcon :name="direction === 'asc' ? 'arrow-up' : 'arrow-down'" :class="isLarge ? 'size-3.5!' : 'size-3!'" />
                        <span class="sr-only">{{ criterion.directionLabels[direction] }} {{ $t('words.sort.reverseHint') }}</span>
                    </template>
                </button>
            </template>
        </ScrollingRow>
    </fieldset>
</template>
