<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import AppIcon from '@/components/AppIcon.vue';
import MenuBackdrop from '@/components/MenuBackdrop.vue';
import { useDropdownMenu } from '@/composables/useDropdownMenu';
import { menuItemClass } from '@/lib/buttons';
import { useAuthStore } from '@/stores/auth';

/**
 * Header button with the user's profile picture (that of their Google account) or, without one or if it does not load,
 * their initials, opening the menu of the account: its pages and logout. The user's own
 * content (games, groups, collections, favorites) is in the burger menu (`NavigationMenu`).
 */
const auth = useAuthStore();
const router = useRouter();

const { isOpen, close, toggle, onFocusOut, onKeydown } = useDropdownMenu();

const accountLinks = [
    { name: 'profile', label: 'layout.userMenu.profile', icon: 'profile' },
    { name: 'security', label: 'layout.userMenu.security', icon: 'security' },
    { name: 'alerts', label: 'layout.userMenu.alerts', icon: 'bell' },
    { name: 'emails', label: 'layout.userMenu.emails', icon: 'bell' },
    { name: 'link-device', label: 'layout.userMenu.linkDevice', icon: 'phone' },
] as const;

const initials = computed(() =>
    (auth.user?.name ?? '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase())
        .join(''),
);

/** False once the picture failed to load (e.g. an outdated address), until it changes. */
const isAvatarLoadable = ref(true);
watch(
    () => auth.user?.avatar_url,
    () => {
        isAvatarLoadable.value = true;
    },
);
const avatarUrl = computed(() => (isAvatarLoadable.value ? auth.user?.avatar_url : null) ?? null);

async function logout(): Promise<void> {
    close();
    await auth.logout();
    await router.push({ name: 'home' });
}
</script>

<template>
    <div class="relative" @focusout="onFocusOut" @keydown="onKeydown">
        <MenuBackdrop :is-shown="isOpen" @close="close" />
        <button
            type="button"
            class="relative z-20 flex size-9 items-center justify-center rounded-full text-sm hover:bg-zinc-100 dark:hover:bg-zinc-800 aria-expanded:bg-white dark:aria-expanded:bg-zinc-900 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
            aria-haspopup="menu"
            :aria-expanded="isOpen"
            aria-controls="user-menu"
            @click="toggle"
        >
            <!-- Google's pictures are refused when the request names the site (referrer). -->
            <img
                v-if="avatarUrl"
                :src="avatarUrl"
                alt=""
                referrerpolicy="no-referrer"
                class="size-7 rounded-full object-cover"
                @error="isAvatarLoadable = false"
            />
            <span
                v-else
                class="flex size-7 items-center justify-center rounded-full bg-brand-600 text-xs font-semibold text-white"
                aria-hidden="true"
            >
                {{ initials }}
            </span>
            <!-- Only the picture or the initials are shown; the pseudo stays readable by screen readers. -->
            <span class="sr-only">{{ auth.user?.name }}</span>
        </button>

        <div
            v-if="isOpen"
            id="user-menu"
            role="menu"
            class="absolute right-0 z-20 mt-2 w-56 max-w-[calc(100vw-2rem)] rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 py-1 shadow-lg"
        >
            <p role="none" class="truncate border-b border-zinc-100 dark:border-zinc-800 px-4 py-2 text-xs text-zinc-500 dark:text-zinc-400">{{ auth.user?.email }}</p>
            <RouterLink
                v-for="link in accountLinks"
                :key="link.name"
                :to="{ name: link.name }"
                role="menuitem"
                :class="menuItemClass"
                @click="close"
            >
                <AppIcon :name="link.icon" class="text-zinc-500 dark:text-zinc-400" />
                {{ $t(link.label) }}
            </RouterLink>
            <RouterLink
                v-if="auth.isStaff"
                :to="{ name: 'admin.dashboard' }"
                role="menuitem"
                :class="[menuItemClass, 'border-t border-zinc-100 dark:border-zinc-800']"
                @click="close"
            >
                <AppIcon name="manage" class="text-zinc-500 dark:text-zinc-400" />
                {{ $t('layout.userMenu.admin') }}
            </RouterLink>
            <button
                type="button"
                role="menuitem"
                class="w-full border-t border-zinc-100 dark:border-zinc-800 text-left"
                :class="menuItemClass"
                @click="logout"
            >
                <AppIcon name="leave" class="text-zinc-500 dark:text-zinc-400" />
                {{ $t('layout.userMenu.logout') }}
            </button>
        </div>
    </div>
</template>
