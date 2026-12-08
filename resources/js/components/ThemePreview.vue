<script setup lang="ts">
import type { Theme } from '@/types/models';

/**
 * Small picture of a colour theme, for its choice in the navigation menu, the size of the logos of the styles: a page
 * with a title bar in the style's colour and two lines of text, light or dark; the system theme shows both halves side
 * by side. Drawn with the colours of the style in use, without `dark:` variants, so that it looks the same in either
 * theme.
 */
defineProps<{
    theme: Theme;
}>();
</script>

<template>
    <span aria-hidden="true" class="flex h-7 w-9 overflow-hidden rounded-md border border-zinc-300">
        <span v-if="theme !== 'dark'" class="flex flex-1 flex-col gap-0.5 bg-white p-1">
            <span class="h-1 w-3 rounded-full bg-brand-600" />
            <span class="h-0.5 w-full rounded-full bg-zinc-200" />
            <span class="h-0.5 w-2/3 rounded-full bg-zinc-200" />
        </span>
        <span v-if="theme !== 'light'" class="flex flex-1 flex-col gap-0.5 bg-zinc-900 p-1">
            <span class="h-1 w-3 rounded-full bg-brand-400" />
            <span class="h-0.5 w-full rounded-full bg-zinc-700" />
            <span class="h-0.5 w-2/3 rounded-full bg-zinc-700" />
        </span>
    </span>
</template>
