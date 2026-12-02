<script setup lang="ts" generic="T extends string">
import ScrollingRow from '@/components/ScrollingRow.vue';
import { listPillClass } from '@/lib/buttons';

/**
 * A filter of a list where several pills can be checked at once, otherwise like `FilterPills`: its prefix ("State:"),
 * then one pill per option, the checked ones filled, on one line scrolling horizontally when they do not fit. The last
 * pill checked cannot be unchecked. The values chosen keep the order of the options.
 */
const props = defineProps<{
    options: { value: T; label: string }[];
    /** Name of the group of pills for screen readers. */
    legend: string;
    prefix: string;
    /** Name of the inputs, unique on the page. */
    name: string;
}>();

const model = defineModel<T[]>({ required: true });

function toggle(value: T, event: Event): void {
    const input = event.target as HTMLInputElement;
    const next = props.options
        .map((option) => option.value)
        .filter((option) => (option === value ? input.checked : model.value.includes(option)));
    if (next.length === 0) {
        input.checked = true;

        return;
    }
    model.value = next;
}
</script>

<template>
    <fieldset class="flex min-w-0 max-w-full items-center gap-1.5">
        <legend class="sr-only">{{ legend }}</legend>
        <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ prefix }}</span>
        <ScrollingRow class="gap-1.5 pointer-coarse:-my-3 pointer-coarse:py-3">
            <label v-for="option in options" :key="option.value" :class="listPillClass(model.includes(option.value))">
                <input
                    type="checkbox"
                    class="sr-only"
                    :name="name"
                    :value="option.value"
                    :checked="model.includes(option.value)"
                    @change="toggle(option.value, $event)"
                />
                {{ option.label }}
            </label>
        </ScrollingRow>
    </fieldset>
</template>
