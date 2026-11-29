<script setup lang="ts">
import { onBeforeUnmount, ref, useId, watch } from 'vue';
import AppIcon from '@/components/AppIcon.vue';
import { LIST_SEARCH_MIN_LENGTH } from '@/composables/useListSearch';

/**
 * Search field of a list of a page: emits `search` a moment after the user stops typing, or at once on Enter
 * (`useListSearch()` ignores a search shorter than `LIST_SEARCH_MIN_LENGTH`).
 * Follows the applied search (`search` prop), e.g. on back/forward.
 */
const props = defineProps<{
    search: string;
    label: string;
    placeholder: string;
    /** Longest text worth typing, e.g. the longest word name. */
    maxlength?: number;
}>();

const emit = defineEmits<{
    search: [value: string];
}>();

const SEARCH_DELAY_MS = 300;
const inputId = useId();

const input = ref(props.search);
watch(
    () => props.search,
    (value) => {
        const typed = input.value.trim();
        /* Leaves alone a single letter being typed, which applies no search. */
        if (value !== typed && !(value === '' && typed.length < LIST_SEARCH_MIN_LENGTH)) {
            input.value = value;
        }
    },
);

let timer: ReturnType<typeof setTimeout> | undefined;

function cancelPendingSearch(): void {
    clearTimeout(timer);
    timer = undefined;
}

function onInput(): void {
    cancelPendingSearch();
    timer = setTimeout(() => emit('search', input.value), SEARCH_DELAY_MS);
}

function searchNow(): void {
    cancelPendingSearch();
    emit('search', input.value);
}

onBeforeUnmount(cancelPendingSearch);
</script>

<template>
    <form role="search" class="relative w-full" @submit.prevent="searchNow">
        <label :for="inputId" class="sr-only">{{ label }}</label>
        <AppIcon name="search" class="pointer-events-none absolute top-1/2 left-2.5 -translate-y-1/2 text-zinc-400 dark:text-zinc-500" />
        <input
            :id="inputId"
            v-model="input"
            type="search"
            :maxlength="maxlength"
            :placeholder="placeholder"
            class="block w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 py-1.5 pr-3 pl-8 text-sm shadow-xs focus:border-brand-500 dark:focus:border-brand-400 focus:ring-1 focus:ring-brand-500 dark:focus:ring-brand-400 focus:outline-none"
            @input="onInput"
        />
    </form>
</template>
