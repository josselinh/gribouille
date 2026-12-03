<script setup lang="ts">
import { computed, ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import AppIcon from '@/components/AppIcon.vue';
import { useAuthStore } from '@/stores/auth';

/**
 * Header button with the user's initials and pseudo, opening a menu: shortcuts to the Explorer showing the user's own
 * groups or collections, their favorites or the groups and collections shared with them, their games, then the pages of
 * the account and logout.
 */
const auth = useAuthStore();
const router = useRouter();

const isOpen = ref(false);

const exploreLinks = [
    { query: { type: 'word-groups', owner: 'mine' }, label: 'layout.userMenu.myWordGroups', icon: 'word-groups' },
    { query: { type: 'group-collections', owner: 'mine' }, label: 'layout.userMenu.myGroupCollections', icon: 'group-collections' },
    { query: { owner: 'favorites' }, label: 'layout.userMenu.favorites', icon: 'favorites' },
    {
        query: { type: 'word-groups,group-collections', owner: 'shared' },
        label: 'layout.userMenu.shared',
        icon: 'shared',
    },
] as const;

const accountLinks = [
    { name: 'profile', label: 'layout.userMenu.profile', icon: 'profile' },
    { name: 'security', label: 'layout.userMenu.security', icon: 'security' },
    { name: 'preferences', label: 'layout.userMenu.preferences', icon: 'preferences' },
    { name: 'emails', label: 'layout.userMenu.emails', icon: 'bell' },
] as const;

const initials = computed(() =>
    (auth.user?.name ?? '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase())
        .join(''),
);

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

async function logout(): Promise<void> {
    close();
    await auth.logout();
    await router.push({ name: 'login' });
}
</script>

<template>
    <div class="relative" @focusout="onFocusOut" @keydown.esc="close">
        <button
            type="button"
            class="flex items-center gap-2 rounded-full p-0.5 text-sm sm:py-1 sm:pr-2 sm:pl-1 hover:bg-zinc-100 dark:hover:bg-zinc-800 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
            aria-haspopup="menu"
            :aria-expanded="isOpen"
            aria-controls="user-menu"
            @click="isOpen = !isOpen"
        >
            <span
                class="flex size-7 items-center justify-center rounded-full bg-brand-600 text-xs font-semibold text-white"
                aria-hidden="true"
            >
                {{ initials }}
            </span>
            <!-- On phones only the initials are shown; the pseudo stays readable by screen readers. -->
            <span class="sr-only max-w-40 truncate font-medium sm:not-sr-only">{{ auth.user?.name }}</span>
            <span class="hidden text-zinc-500 sm:inline dark:text-zinc-400" aria-hidden="true">▾</span>
        </button>

        <div
            v-if="isOpen"
            id="user-menu"
            role="menu"
            class="absolute right-0 z-20 mt-2 w-56 max-w-[calc(100vw-2rem)] rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 py-1 shadow-lg"
        >
            <p class="truncate border-b border-zinc-100 dark:border-zinc-800 px-4 py-2 text-xs text-zinc-500 dark:text-zinc-400">{{ auth.user?.email }}</p>
            <RouterLink
                v-for="link in exploreLinks"
                :key="link.label"
                :to="{ name: 'explore', query: link.query }"
                role="menuitem"
                class="flex items-center gap-2.5 px-4 py-2 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800 focus:bg-zinc-50 dark:focus:bg-zinc-800 focus:outline-none"
                @click="close"
            >
                <AppIcon :name="link.icon" class="text-zinc-500 dark:text-zinc-400" />
                {{ $t(link.label) }}
            </RouterLink>
            <RouterLink
                :to="{ name: 'games.mine' }"
                role="menuitem"
                class="flex items-center gap-2.5 px-4 py-2 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800 focus:bg-zinc-50 dark:focus:bg-zinc-800 focus:outline-none"
                @click="close"
            >
                <AppIcon name="games" class="text-zinc-500 dark:text-zinc-400" />
                {{ $t('layout.userMenu.games') }}
            </RouterLink>
            <RouterLink
                v-for="(link, index) in accountLinks"
                :key="link.name"
                :to="{ name: link.name }"
                role="menuitem"
                :class="{ 'border-t border-zinc-100 dark:border-zinc-800': index === 0 }"
                class="flex items-center gap-2.5 px-4 py-2 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800 focus:bg-zinc-50 dark:focus:bg-zinc-800 focus:outline-none"
                @click="close"
            >
                <AppIcon :name="link.icon" class="text-zinc-500 dark:text-zinc-400" />
                {{ $t(link.label) }}
            </RouterLink>
            <button
                type="button"
                role="menuitem"
                class="flex w-full items-center gap-2.5 border-t border-zinc-100 dark:border-zinc-800 px-4 py-2 text-left text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800 focus:bg-zinc-50 dark:focus:bg-zinc-800 focus:outline-none"
                @click="logout"
            >
                <AppIcon name="leave" class="text-zinc-500 dark:text-zinc-400" />
                {{ $t('layout.userMenu.logout') }}
            </button>
        </div>
    </div>
</template>
