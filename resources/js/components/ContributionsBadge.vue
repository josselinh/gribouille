<script setup lang="ts">
/** Shows that an item is open to contributions, to everyone who sees it or only to its members. */
defineProps<{
    membersOnly?: boolean;
}>();
</script>

<template>
    <!-- Neutral like the counts (`CountBadge`): only the dot tells contributions open to everyone, in blue, from members only, in violet. -->
    <span
        class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-zinc-100 dark:bg-zinc-800 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:text-zinc-300"
        :title="membersOnly ? $t('contributions.badge.membersOnlyHint') : $t('contributions.badge.openHint')"
    >
        <span
            aria-hidden="true"
            class="size-1.5 shrink-0 rounded-full"
            :class="membersOnly ? 'bg-violet-600 dark:bg-violet-400' : 'bg-sky-600 dark:bg-sky-400'"
        />
        {{ membersOnly ? $t('contributions.badge.membersOnly') : $t('contributions.badge.open') }}
    </span>
</template>
