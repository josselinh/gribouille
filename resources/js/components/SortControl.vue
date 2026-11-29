<script setup lang="ts" generic="T extends string">
import { useI18n } from 'vue-i18n';
import AppIcon from '@/components/AppIcon.vue';
import ScrollingRow from '@/components/ScrollingRow.vue';
import { useToasts } from '@/composables/useToasts';
import { listPillClass } from '@/lib/buttons';
import type { SortCriterion } from '@/lib/sorting';
import type { SortDirection } from '@/types/models';

/**
 * Order of a list: one pill per criterion, the active one showing its direction with an arrow.
 * Choosing a criterion sorts in its natural direction; clicking the active one again reverses it.
 * A locked criterion (for visitors) stays visible but only shows a notification asking to log in.
 * The pills stay on one line after the prefix, scrolling horizontally when they do not fit (`ScrollingRow`).
 */
const props = withDefaults(
    defineProps<{
        criteria: SortCriterion<T>[];
        sort: T;
        direction: SortDirection;
        /** Direction applied when choosing each criterion. */
        defaultDirections: Record<T, SortDirection>;
        /** Name of the group of pills for screen readers ("Trier les mots par"). */
        legend: string;
        /** Criteria shown but asking to log in. */
        lockedSorts?: T[];
    }>(),
    { lockedSorts: () => [] },
);

const emit = defineEmits<{
    sort: [sort: T, direction: SortDirection];
}>();

const { t } = useI18n();
const { showToast } = useToasts();
const LOCKED_OPTION_TOAST_MS = 5000;

/** The header has the links to log in and register: the notification only says why nothing happens. */
function onLockedSortClick(): void {
    showToast(t('guest.lockedOption'), 'info', LOCKED_OPTION_TOAST_MS);
}

function choose(option: T): void {
    emit('sort', option, option === props.sort ? (props.direction === 'asc' ? 'desc' : 'asc') : props.defaultDirections[option]);
}

</script>

<template>
    <fieldset class="flex min-w-0 max-w-full items-center gap-1.5">
        <legend class="sr-only">{{ legend }}</legend>
        <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('words.sort.prefix') }}</span>
        <ScrollingRow class="gap-1.5 pointer-coarse:-my-3 pointer-coarse:py-3">
            <template v-for="criterion in criteria" :key="criterion.value">
                <button
                    v-if="lockedSorts.includes(criterion.value)"
                    type="button"
                    :class="listPillClass(false)"
                    @click="onLockedSortClick"
                >
                    {{ criterion.label }}
                </button>
                <button
                    v-else
                    type="button"
                    :class="listPillClass(sort === criterion.value)"
                    :aria-pressed="sort === criterion.value"
                    :title="sort === criterion.value ? `${criterion.directionLabels[direction]} · ${$t('words.sort.reverse')}` : undefined"
                    @click="choose(criterion.value)"
                >
                    {{ criterion.label }}
                    <template v-if="sort === criterion.value">
                        <AppIcon :name="direction === 'asc' ? 'arrow-up' : 'arrow-down'" class="size-3!" />
                        <span class="sr-only">{{ criterion.directionLabels[direction] }} {{ $t('words.sort.reverseHint') }}</span>
                    </template>
                </button>
            </template>
        </ScrollingRow>
    </fieldset>
</template>
