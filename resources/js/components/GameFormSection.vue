<script setup lang="ts">
/**
 * A section of the game form, inside the single white panel of the page creating or managing a game: its title, then its
 * fields, a thin line setting it apart from the previous section (none above the first one). Its fields are disabled
 * together while it is locked (a game started keeps its start, place and rules).
 */
defineProps<{
    id: string;
    title: string;
    isLocked?: boolean;
}>();
</script>

<template>
    <section class="border-t border-zinc-200 pt-6 first:border-t-0 first:pt-0 dark:border-zinc-800" :aria-labelledby="id">
        <h2 :id="id" class="text-base font-semibold">{{ title }}</h2>
        <fieldset :disabled="isLocked" class="mt-4 min-w-0 space-y-4" :class="{ 'opacity-60': isLocked }">
            <slot />
        </fieldset>
    </section>
</template>
