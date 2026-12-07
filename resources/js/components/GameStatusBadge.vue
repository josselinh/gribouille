<script setup lang="ts">
import type { GameStatus } from '@/types/models';

/** Where a game stands; nothing for a game to come, the usual case, unless `withUpcoming` (lists mixing every state). */
defineProps<{
    status: GameStatus;
    withUpcoming?: boolean;
}>();

const classes: Record<GameStatus, string> = {
    upcoming: 'bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-400',
    ongoing: 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-400',
    past: 'bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-400',
    cancelled: 'bg-red-50 dark:bg-red-950/60 text-red-700 dark:text-red-400',
};
</script>

<template>
    <span v-if="withUpcoming || status !== 'upcoming'" class="inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-xs font-medium" :class="classes[status]">
        {{ $t(`games.status.${status}`) }}
    </span>
</template>
