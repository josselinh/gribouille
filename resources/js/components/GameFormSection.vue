<script setup lang="ts">
import { formPanelClass, listPanelHeaderClass } from '@/lib/sections';

/**
 * A section of the game form, a white panel with its underlined title, like the sections of the page of a game. Its
 * fields are disabled together while it is locked (a game started only changes the link of its room).
 */
defineProps<{
    id: string;
    title: string;
    isLocked?: boolean;
}>();
</script>

<template>
    <section :class="formPanelClass" :aria-labelledby="id">
        <div :class="listPanelHeaderClass">
            <h2 :id="id" class="text-lg font-semibold">{{ title }}</h2>
        </div>
        <fieldset :disabled="isLocked" class="mt-4 min-w-0 space-y-4" :class="{ 'opacity-60': isLocked }">
            <slot />
        </fieldset>
    </section>
</template>
