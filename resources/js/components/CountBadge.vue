<script setup lang="ts">
import AppIcon, { type IconName } from '@/components/AppIcon.vue';

/**
 * Count of a card's content ("42 words", "8 groups"), next to its badges: a figure rather than a status, so it is
 * squared off and neutral where the status badges are coloured pills. An optional icon tells what is counted, such as
 * the type of a card in a list mixing groups and collections.
 */
withDefaults(
    defineProps<{
        label: string;
        icon?: IconName;
    }>(),
    { icon: undefined },
);
</script>

<template>
    <span
        class="inline-flex shrink-0 items-center gap-1 rounded-md bg-zinc-100 dark:bg-zinc-800 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:text-zinc-300 tabular-nums"
    >
        <AppIcon v-if="icon" :name="icon" class="size-3.5! text-zinc-500 dark:text-zinc-400" />
        {{ label }}
    </span>
</template>
