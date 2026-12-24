<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, useRoute, useRouter, type LocationQuery, type RouteLocationRaw } from 'vue-router';
import AppIcon, { type IconName } from '@/components/AppIcon.vue';
import MenuBackdrop from '@/components/MenuBackdrop.vue';
import { useDropdownMenu } from '@/composables/useDropdownMenu';
import { headerIconButtonClass, menuItemClass } from '@/lib/buttons';
import { useAuthStore } from '@/stores/auth';

/**
 * Burger button of the header, opening the main menu in titled sections: the contents (the Explorer, creating a
 * collection or a group; guests are sent to the login page by the router), the games (finding one, creating one) and,
 * once logged in, the user's contents (their public page, as the others see it, then shortcuts to the Explorer showing
 * their collections, groups, favorites or what is shared with them, then "Find a game" showing the games they joined or
 * organized); the link of the page shown is
 * highlighted as in the header. The appearance and the interface's language have their own menu (`AppearanceMenu`), the
 * account the user menu. On phones, the menu fills the screen under the header, the burger button (then a cross)
 * closing it.
 */
const auth = useAuthStore();

const { isOpen, close, toggle, onFocusOut, onKeydown } = useDropdownMenu();

/**
 * A link of the menu, highlighted on its page (`aria-current`, see `isCurrent`) like the header's direct links; its icon
 * (`group`) takes the colour too.
 */
const menuLinkClass = `${menuItemClass} group aria-[current=page]:bg-brand-50 dark:aria-[current=page]:bg-brand-950 aria-[current=page]:font-medium aria-[current=page]:text-brand-700 dark:aria-[current=page]:text-brand-300`;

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

const route = useRoute();
const router = useRouter();

function haveSameQuery(first: LocationQuery, second: LocationQuery): boolean {
    const firstKeys = Object.keys(first);

    return firstKeys.length === Object.keys(second).length && firstKeys.every((key) => String(first[key]) === String(second[key]));
}

/**
 * Whether a link leads to the page shown, query included: the router's own exact match ignores the query, which would
 * highlight every shortcut to the Explorer at once.
 */
function isCurrent(to: RouteLocationRaw): boolean {
    const target = router.resolve(to);

    return target.path === route.path && haveSameQuery(target.query, route.query);
}

const sections = computed<MenuSection[]>(() => {
    const everyone: MenuSection[] = [
        {
            key: 'contents',
            title: 'layout.navigationMenu.sections.contents',
            links: [
                { to: { name: 'explore' }, label: 'layout.navigationMenu.explore', icon: 'search' },
                { to: { name: 'group-collections.create' }, label: 'layout.navigationMenu.groupCollection', icon: 'group-collections' },
                { to: { name: 'word-groups.create' }, label: 'layout.navigationMenu.wordGroup', icon: 'word-groups' },
            ],
        },
        {
            key: 'games',
            title: 'layout.navigationMenu.sections.games',
            links: [
                { to: { name: 'games.find' }, label: 'layout.navigationMenu.findGame', icon: 'calendar' },
                { to: { name: 'games.create' }, label: 'layout.navigationMenu.createGame', icon: 'games' },
                { to: { name: 'draw' }, label: 'layout.navigationMenu.freeDraw', icon: 'brush' },
            ],
        },
    ];

    if (!auth.isAuthenticated || !auth.user) {
        return everyone;
    }

    return [
        ...everyone,
        {
            key: 'my-contents',
            title: 'layout.navigationMenu.sections.myContents',
            links: [
                { to: { name: 'users.show', params: { id: auth.user.id } }, label: 'layout.navigationMenu.publicPage', icon: 'profile' },
                { to: { name: 'explore', query: { type: 'group-collections', creator: auth.user.id } }, label: 'layout.navigationMenu.myGroupCollections', icon: 'group-collections' },
                { to: { name: 'explore', query: { type: 'word-groups', creator: auth.user.id } }, label: 'layout.navigationMenu.myWordGroups', icon: 'word-groups' },
                { to: { name: 'explore', query: { owner: 'favorites' } }, label: 'layout.navigationMenu.favorites', icon: 'favorites' },
                { to: { name: 'explore', query: { owner: 'shared' } }, label: 'layout.navigationMenu.shared', icon: 'shared' },
                { to: { name: 'games.find', query: { involvement: 'registered', status: 'all', direction: 'desc' } }, label: 'layout.navigationMenu.registeredGames', icon: 'check' },
                { to: { name: 'games.find', query: { player: auth.user.id, status: 'past', direction: 'desc' } }, label: 'layout.navigationMenu.playedGames', icon: 'play' },
                { to: { name: 'games.find', query: { organizer_id: auth.user.id, status: 'all', direction: 'desc' } }, label: 'layout.navigationMenu.organizedGames', icon: 'manage' },
            ],
        },
    ];
});
</script>

<template>
    <!-- Not positioned on phones, so that the menu is placed against the header, on its whole width. -->
    <div class="sm:relative" @focusout="onFocusOut" @keydown="onKeydown">
        <!-- On phones, the menu covers the page by itself: nothing to dim. -->
        <MenuBackdrop class="max-sm:hidden" :is-shown="isOpen" @close="close" />
        <button
            type="button"
            :class="[headerIconButtonClass, 'z-20 aria-expanded:bg-white dark:aria-expanded:bg-zinc-900']"
            aria-haspopup="menu"
            :aria-expanded="isOpen"
            aria-controls="navigation-menu"
            :aria-label="$t('layout.navigationMenu.label')"
            @click="toggle"
        >
            <AppIcon :name="isOpen ? 'close' : 'menu'" class="size-5!" />
        </button>

        <!-- On phones, a panel filling the screen under the header (whose top border is 4px high), sliding in from the
             left; from `sm`, a dropdown. Both scroll inside the screen's height, the menu being long once logged in. -->
        <Transition
            enter-active-class="transition-transform duration-200 ease-out motion-reduce:transition-none sm:transition-none"
            enter-from-class="max-sm:-translate-x-full"
            leave-active-class="transition-transform duration-150 ease-in motion-reduce:transition-none sm:transition-none"
            leave-to-class="max-sm:-translate-x-full"
        >
            <div
                v-if="isOpen"
                id="navigation-menu"
                role="menu"
                class="absolute z-20 overflow-y-auto bg-white dark:bg-zinc-900 py-1 max-sm:inset-x-0 max-sm:top-full max-sm:h-[calc(100dvh-100%-4px)] sm:left-0 sm:mt-2 sm:max-h-[calc(100dvh-5rem)] sm:w-72 sm:max-w-[calc(100vw-2rem)] sm:rounded-xl sm:border sm:border-zinc-200 sm:dark:border-zinc-800 sm:shadow-lg"
            >
                <div role="none">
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
                            class="px-4 pt-2 pb-1 text-xs font-medium text-zinc-500 dark:text-zinc-400"
                        >
                            {{ $t(section.title) }}
                        </p>
                        <RouterLink
                            v-for="link in section.links"
                            :key="link.label"
                            :to="link.to"
                            role="menuitem"
                            :class="menuLinkClass"
                            :aria-current="isCurrent(link.to) ? 'page' : undefined"
                            @click="close"
                        >
                            <AppIcon
                                :name="link.icon"
                                class="text-zinc-500 dark:text-zinc-400 group-aria-[current=page]:text-brand-700 dark:group-aria-[current=page]:text-brand-300"
                            />
                            {{ $t(link.label) }}
                        </RouterLink>
                    </div>
                </div>
            </div>
        </Transition>
    </div>
</template>
