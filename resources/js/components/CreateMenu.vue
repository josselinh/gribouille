<script setup lang="ts">
import { RouterLink } from 'vue-router';
import AppIcon from '@/components/AppIcon.vue';
import { useDropdownMenu } from '@/composables/useDropdownMenu';
import { labelHiddenOnPhonesClass, menuItemClass } from '@/lib/buttons';

/** "Create" button of the header, opening a menu to create a group or a collection. Phones only show its icon. */
const { isOpen, close, toggle, onFocusOut, onKeydown } = useDropdownMenu();

const links = [
    { name: 'word-groups.create', label: 'layout.createMenu.wordGroup', icon: 'word-groups' },
    { name: 'group-collections.create', label: 'layout.createMenu.groupCollection', icon: 'group-collections' },
] as const;
</script>

<template>
    <div class="relative" @focusout="onFocusOut" @keydown="onKeydown">
        <button
            type="button"
            class="flex items-center gap-1.5 rounded-lg bg-brand-600 px-2 py-1.5 text-sm font-medium text-white hover:bg-brand-700 sm:px-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
            aria-haspopup="menu"
            :aria-expanded="isOpen"
            aria-controls="create-menu"
            @click="toggle"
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
                :class="menuItemClass"
                @click="close"
            >
                <AppIcon :name="link.icon" class="text-zinc-500 dark:text-zinc-400" />
                {{ $t(link.label) }}
            </RouterLink>
        </div>
    </div>
</template>
