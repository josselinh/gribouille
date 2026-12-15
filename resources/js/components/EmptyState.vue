<script setup lang="ts">
/**
 * Illustrated empty state for lists, search results, and galleries: a subtle tinted SVG illustration matching the
 * active visual style (`brand-*`) above the message.
 */
export type EmptyStateIcon = 'search' | 'games' | 'words' | 'collections' | 'alerts';

withDefaults(
    defineProps<{
        message: string;
        icon?: EmptyStateIcon;
        boxed?: boolean;
    }>(),
    {
        icon: 'search',
        boxed: false,
    },
);
</script>

<template>
    <div
        class="flex flex-col items-center justify-center gap-3 text-center"
        :class="
            boxed
                ? 'rounded-xl border border-dashed border-zinc-300 px-6 py-10 dark:border-zinc-700'
                : 'px-4 py-8'
        "
    >
        <div
            aria-hidden="true"
            class="flex size-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 ring-1 ring-brand-200/70 dark:bg-brand-950/70 dark:text-brand-300 dark:ring-brand-800/60"
        >
            <svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" class="size-8">
                <template v-if="icon === 'games'">
                    <rect x="8" y="10" width="32" height="24" rx="4" />
                    <path d="M16 40l4-6h8l4 6M15 24c2-4 5-6 8-3s5 2 8-4" />
                    <circle cx="32" cy="17" r="1.5" fill="currentColor" stroke="none" />
                </template>
                <template v-else-if="icon === 'words'">
                    <rect x="9" y="8" width="30" height="32" rx="4" />
                    <path d="M16 17h16M16 24h12M16 31h8" />
                </template>
                <template v-else-if="icon === 'collections'">
                    <path d="M12 12h24M10 17h28" />
                    <rect x="8" y="21" width="32" height="19" rx="4" />
                    <path d="M19 30h10" />
                </template>
                <template v-else-if="icon === 'alerts'">
                    <path d="M14 21a10 10 0 0 1 20 0c0 8 3.5 10.5 3.5 10.5h-27S14 29 14 21" />
                    <path d="M21 35a3.5 3.5 0 0 0 6 0M24 8v3" />
                </template>
                <template v-else>
                    <circle cx="21" cy="21" r="10" />
                    <path d="M28.5 28.5L38 38M17 21h8" />
                </template>
            </svg>
        </div>
        <p class="max-w-sm text-sm text-zinc-500 dark:text-zinc-400">{{ message }}</p>
        <slot />
    </div>
</template>
