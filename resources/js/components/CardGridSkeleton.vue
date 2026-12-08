<script setup lang="ts">
import SkeletonBlock from '@/components/SkeletonBlock.vue';

/**
 * Stands for a grid of cards of groups or collections being loaded (`ItemCard`): `count` cards with their title strip,
 * their badges and the line about their creator, in the columns of the real grid. Announced to screen readers as
 * loading.
 */
withDefaults(
    defineProps<{
        count?: number;
    }>(),
    { count: 3 },
);
</script>

<template>
    <div role="status">
        <span class="sr-only">{{ $t('common.loading') }}</span>
        <ul class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-hidden="true">
            <li
                v-for="index in count"
                :key="index"
                class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-xs"
            >
                <div class="border-b border-zinc-200 dark:border-zinc-800 bg-zinc-100 dark:bg-zinc-800/70 px-4 py-3">
                    <SkeletonBlock class="my-0.5 h-5 w-2/3 bg-zinc-300/70! dark:bg-zinc-700!" />
                </div>
                <div class="flex gap-1.5 px-4 pt-3">
                    <SkeletonBlock class="h-5 w-16" />
                    <SkeletonBlock class="h-5 w-12 rounded-full" />
                </div>
                <div class="space-y-1.5 px-4 pt-3 pb-4">
                    <SkeletonBlock class="h-3.5 w-36" />
                    <SkeletonBlock class="h-3.5 w-28" />
                </div>
            </li>
        </ul>
    </div>
</template>
