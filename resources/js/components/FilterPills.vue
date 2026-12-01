<script setup lang="ts" generic="T extends string">
import ScrollingRow from '@/components/ScrollingRow.vue';
import { listPillClass } from '@/lib/buttons';

/**
 * A filter of a list: its prefix ("Show:"), then one pill per option, the chosen one filled, on one line scrolling
 * horizontally when they do not fit (`ScrollingRow`), like `SortControl`. One pill is checked at most: clicking the
 * checked pill again unchecks it, which chooses `noneValue` (every item), an option without a pill of its own.
 */
const props = defineProps<{
    options: { value: T; label: string }[];
    /** Name of the group of pills for screen readers. */
    legend: string;
    prefix: string;
    /** Name of the inputs, unique on the page. */
    name: string;
    /** The value chosen when no pill is checked. */
    noneValue: T;
}>();

const model = defineModel<T>({ required: true });

function toggle(value: T, isChecked: boolean): void {
    model.value = isChecked ? value : props.noneValue;
}
</script>

<template>
    <fieldset class="flex min-w-0 max-w-full items-center gap-1.5">
        <legend class="sr-only">{{ legend }}</legend>
        <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ prefix }}</span>
        <ScrollingRow class="gap-1.5 pointer-coarse:-my-3 pointer-coarse:py-3">
            <label v-for="option in options" :key="option.value" :class="listPillClass(model === option.value)">
                <input
                    type="checkbox"
                    class="sr-only"
                    :name="name"
                    :value="option.value"
                    :checked="model === option.value"
                    @change="toggle(option.value, ($event.target as HTMLInputElement).checked)"
                />
                {{ option.label }}
            </label>
        </ScrollingRow>
    </fieldset>
</template>
