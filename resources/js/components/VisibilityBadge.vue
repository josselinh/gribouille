<script setup lang="ts">
import { visibilityLabel } from '@/lib/visibility';
import type { Visibility } from '@/types/models';

defineProps<{
    visibility: Visibility;
}>();
</script>

<template>
    <!-- Neutral like the counts (`CountBadge`): only the dot tells a public item, in green, from a private one. -->
    <span class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-zinc-100 dark:bg-zinc-800 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:text-zinc-300">
        <span
            aria-hidden="true"
            class="size-1.5 shrink-0 rounded-full"
            :class="visibility === 'public' ? 'bg-emerald-600 dark:bg-emerald-400' : 'bg-zinc-400 dark:bg-zinc-500'"
        />
        {{ visibilityLabel(visibility) }}
    </span>
</template>
