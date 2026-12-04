<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, type RouteLocationRaw } from 'vue-router';
import AppIcon, { type IconName } from '@/components/AppIcon.vue';
import { useDropdownMenu } from '@/composables/useDropdownMenu';
import { headerIconButtonClass, menuItemClass } from '@/lib/buttons';
import { useAuthStore } from '@/stores/auth';

/**
 * Burger button of the header, opening the main menu in titled sections: playing (preparing a game, the user's games),
 * creating a group or a collection (guests are sent to the login page by the router), the user's lists (shortcuts to
 * the Explorer showing their groups, collections, favorites or what is shared with them), then the Explorer. What
 * belongs to the user only shows once logged in; the account stays in the user menu.
 */
const auth = useAuthStore();

const { isOpen, close, toggle, onFocusOut, onKeydown } = useDropdownMenu();

interface MenuLink {
    to: RouteLocationRaw;
    label: string;
    icon: IconName;
}

interface MenuSection {
    key: string;
    title?: string;
    links: MenuLink[];
}

const sections = computed<MenuSection[]>(() => {
    const play: MenuLink[] = [{ to: { name: 'games.prepare' }, label: 'layout.header.prepareGame', icon: 'games' }];
    const create: MenuLink[] = [
        { to: { name: 'word-groups.create' }, label: 'layout.navigationMenu.wordGroup', icon: 'word-groups' },
        { to: { name: 'group-collections.create' }, label: 'layout.navigationMenu.groupCollection', icon: 'group-collections' },
    ];
    const explore: MenuLink[] = [{ to: { name: 'explore' }, label: 'layout.header.explore', icon: 'search' }];

    if (!auth.isAuthenticated) {
        return [
            { key: 'play', title: 'layout.navigationMenu.sections.play', links: play },
            { key: 'create', title: 'layout.navigationMenu.sections.create', links: create },
            { key: 'explore', links: explore },
        ];
    }

    const myLists: MenuLink[] = [
        { to: { name: 'explore', query: { type: 'word-groups', owner: 'mine' } }, label: 'layout.navigationMenu.myWordGroups', icon: 'word-groups' },
        { to: { name: 'explore', query: { type: 'group-collections', owner: 'mine' } }, label: 'layout.navigationMenu.myGroupCollections', icon: 'group-collections' },
        { to: { name: 'explore', query: { owner: 'favorites' } }, label: 'layout.navigationMenu.favorites', icon: 'favorites' },
        { to: { name: 'explore', query: { type: 'word-groups,group-collections', owner: 'shared' } }, label: 'layout.navigationMenu.shared', icon: 'shared' },
    ];

    return [
        { key: 'play', title: 'layout.navigationMenu.sections.play', links: [...play, { to: { name: 'games.mine' }, label: 'layout.navigationMenu.games', icon: 'calendar' }] },
        { key: 'create', title: 'layout.navigationMenu.sections.create', links: create },
        { key: 'my-lists', title: 'layout.navigationMenu.sections.myLists', links: myLists },
        { key: 'explore', links: explore },
    ];
});
</script>

<template>
    <div class="relative" @focusout="onFocusOut" @keydown="onKeydown">
        <button
            type="button"
            :class="headerIconButtonClass"
            aria-haspopup="menu"
            :aria-expanded="isOpen"
            aria-controls="navigation-menu"
            :aria-label="$t('layout.navigationMenu.label')"
            @click="toggle"
        >
            <AppIcon :name="isOpen ? 'close' : 'menu'" class="size-5!" />
        </button>

        <!-- Scrolls inside the screen's height on short screens, the menu being long once logged in. -->
        <div
            v-if="isOpen"
            id="navigation-menu"
            role="menu"
            class="absolute left-0 z-20 mt-2 max-h-[calc(100dvh-5rem)] w-60 max-w-[calc(100vw-2rem)] overflow-y-auto rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 py-1 shadow-lg"
        >
            <div
                v-for="(section, index) in sections"
                :key="section.key"
                role="group"
                :aria-labelledby="section.title ? `navigation-menu-${section.key}` : undefined"
                :class="{ 'mt-1 border-t border-zinc-100 dark:border-zinc-800 pt-1': index > 0 }"
            >
                <p
                    v-if="section.title"
                    :id="`navigation-menu-${section.key}`"
                    role="presentation"
                    class="px-4 pt-2 pb-1 text-xs font-semibold tracking-wide text-zinc-500 uppercase dark:text-zinc-400"
                >
                    {{ $t(section.title) }}
                </p>
                <RouterLink
                    v-for="link in section.links"
                    :key="link.label"
                    :to="link.to"
                    role="menuitem"
                    :class="menuItemClass"
                    @click="close"
                >
                    <AppIcon :name="link.icon" class="text-zinc-500 dark:text-zinc-400" />
                    {{ $t(link.label) }}
                </RouterLink>
            </div>
        </div>
    </div>
</template>
