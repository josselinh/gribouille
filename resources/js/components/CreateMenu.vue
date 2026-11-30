<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink } from 'vue-router';
import AppIcon from '@/components/AppIcon.vue';
import { labelHiddenOnPhonesClass } from '@/lib/buttons';

/** "Create" button of the header, opening a menu to create a group or a collection. Phones only show its icon. */
const isOpen = ref(false);

const links = [
    { name: 'word-groups.create', label: 'layout.createMenu.wordGroup', icon: 'word-groups' },
    { name: 'group-collections.create', label: 'layout.createMenu.groupCollection', icon: 'group-collections' },
] as const;

function close(): void {
    isOpen.value = false;
}

/** Closes the menu when the focus leaves it (click elsewhere, Tab). */
function onFocusOut(event: FocusEvent): void {
    const container = event.currentTarget as HTMLElement;
    if (!container.contains(event.relatedTarget as Node | null)) {
        close();
    }
}
</script>

<template>
    <div class="relative" @focusout="onFocusOut" @keydown.esc="close">
        <button
            type="button"
            class="flex items-center gap-1.5 rounded-lg bg-brand-600 px-2 py-1.5 text-sm font-medium text-white hover:bg-brand-700 sm:px-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
            aria-haspopup="menu"
            :aria-expanded="isOpen"
            aria-controls="create-menu"
            @click="isOpen = !isOpen"
        >
            <AppIcon name="plus" />
            <span :class="labelHiddenOnPhonesClass">{{ $t('layout.createMenu.label') }}</span>
            <span class="hidden sm:inline" aria-hidden="true">▾</span>
        </button>

        <div
            v-if="isOpen"
            id="create-menu"
            role="menu"
            class="absolute right-0 z-20 mt-2 w-56 max-w-[calc(100vw-2rem)] rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 py-1 shadow-lg"
        >
            <RouterLink
                v-for="link in links"
                :key="link.name"
                :to="{ name: link.name }"
                role="menuitem"
                class="flex items-center gap-2.5 px-4 py-2 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800 focus:bg-zinc-50 dark:focus:bg-zinc-800 focus:outline-none"
                @click="close"
            >
                <AppIcon :name="link.icon" class="text-zinc-500 dark:text-zinc-400" />
                {{ $t(link.label) }}
            </RouterLink>
        </div>
    </div>
</template>
