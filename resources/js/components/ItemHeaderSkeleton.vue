<script setup lang="ts">
import SkeletonBlock from '@/components/SkeletonBlock.vue';

/**
 * Stands for the title card of a page being loaded (`ItemHeader`, the title card of a game): its tinted title strip,
 * its badges, two lines about it and its row of actions, at their place, so that the page does not jump when the card
 * comes. Announced to screen readers as loading.
 */
</script>

<template>
    <div role="status" class="rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-xs">
        <span class="sr-only">{{ $t('common.loading') }}</span>
        <div class="rounded-t-xl border-b border-zinc-200 dark:border-zinc-800 bg-zinc-100 dark:bg-zinc-800/70 px-4 py-3">
            <SkeletonBlock class="my-1 h-6 w-1/2 bg-zinc-300/70! dark:bg-zinc-700!" />
        </div>
        <div class="space-y-3 px-4 py-3">
            <div class="flex gap-1.5">
                <SkeletonBlock class="h-5 w-14 rounded-full" />
                <SkeletonBlock class="h-5 w-28 rounded-full" />
            </div>
            <SkeletonBlock class="h-3.5 w-40" />
            <SkeletonBlock class="h-3.5 w-32" />
        </div>
        <div class="flex gap-2 border-t border-zinc-200 dark:border-zinc-800 px-4 py-3">
            <SkeletonBlock class="h-9 w-36 rounded-lg" />
            <SkeletonBlock class="h-9 w-28 rounded-lg" />
        </div>
    </div>
</template>
