<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, useRoute, type RouteLocationRaw } from 'vue-router';
import AppIcon, { type IconName } from '@/components/AppIcon.vue';
import { useDropdownMenu } from '@/composables/useDropdownMenu';
import { STYLES, THEMES, useAppearanceChoice } from '@/composables/useAppearanceChoice';
import { useLocaleChoice } from '@/composables/useLocaleChoice';
import { headerIconButtonClass, menuItemClass } from '@/lib/buttons';
import { LOCALES } from '@/lib/i18n';
import { currentSiteVersion, rememberSiteVersionChoice, SITE_VERSIONS, siteVersionLinkFrom } from '@/lib/siteVersion';
import { useAuthStore } from '@/stores/auth';
import type { Style, Theme } from '@/types/models';

/**
 * Burger button of the header, opening the main menu in titled sections: playing (preparing a game, the user's games),
 * creating a group or a collection (guests are sent to the login page by the router), the user's lists (shortcuts to
 * the Explorer showing their groups, collections, favorites or what is shared with them), then the Explorer, and last
 * the appearance (colour theme and style), the version of the site (the language of the content, also given by the
 * header's `SiteVersionSwitcher`; choosing one leads to the same page in it) and the interface's language, told apart
 * as they may differ, offered to everyone (the menu stays open to compare the appearance and language choices). What belongs to the user only shows once logged in; the account stays in the user menu.
 */
const route = useRoute();
const auth = useAuthStore();

const { isOpen, close, toggle, onFocusOut, onKeydown } = useDropdownMenu();
const { theme, changeTheme, style, changeStyle } = useAppearanceChoice();
const { locale, changeLocale } = useLocaleChoice();

function onSiteVersionChosen(): void {
    rememberSiteVersionChoice();
    close();
}

const themeIcons: Record<Theme, IconName> = { system: 'monitor', light: 'sun', dark: 'moon' };
const styleIcons: Record<Style, IconName> = { colorful: 'palette', sober: 'square', christmas: 'tree' };

/** Classes of a choice of the appearance and language sections, a segment of a pill whose checked choice is raised. */
const appearanceChoiceClass =
    'flex flex-col items-center gap-1 rounded-md px-1 py-1.5 text-xs font-medium text-zinc-600 dark:text-zinc-300 hover:text-zinc-900 dark:hover:text-zinc-100 aria-checked:bg-white dark:aria-checked:bg-zinc-950 aria-checked:text-zinc-900 dark:aria-checked:text-zinc-100 aria-checked:shadow-sm focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400';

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

            <div role="group" aria-labelledby="navigation-menu-appearance" class="mt-1 border-t border-zinc-100 dark:border-zinc-800 px-3 pt-1 pb-2">
                <p
                    id="navigation-menu-appearance"
                    role="presentation"
                    class="flex items-center gap-1.5 px-1 pt-2 pb-1.5 text-xs font-semibold tracking-wide text-zinc-500 uppercase dark:text-zinc-400"
                >
                    <AppIcon name="brush" class="size-3.5!" />
                    {{ $t('layout.navigationMenu.sections.appearance') }}
                </p>
                <div role="group" :aria-label="$t('profile.preferences.theme.title')" class="grid grid-cols-3 gap-1 rounded-lg bg-zinc-100 dark:bg-zinc-800 p-1">
                    <button
                        v-for="choice in THEMES"
                        :key="choice"
                        type="button"
                        role="menuitemradio"
                        :aria-checked="theme === choice"
                        :class="appearanceChoiceClass"
                        @click="changeTheme(choice)"
                    >
                        <AppIcon :name="themeIcons[choice]" />
                        {{ $t(`profile.preferences.theme.${choice}`) }}
                    </button>
                </div>
                <div role="group" :aria-label="$t('profile.preferences.style.title')" class="mt-1.5 grid grid-cols-3 gap-1 rounded-lg bg-zinc-100 dark:bg-zinc-800 p-1">
                    <button
                        v-for="choice in STYLES"
                        :key="choice"
                        type="button"
                        role="menuitemradio"
                        :aria-checked="style === choice"
                        :class="appearanceChoiceClass"
                        @click="changeStyle(choice)"
                    >
                        <AppIcon :name="styleIcons[choice]" />
                        {{ $t(`profile.preferences.style.${choice}.label`) }}
                    </button>
                </div>
            </div>

            <div role="group" aria-labelledby="navigation-menu-site-version" class="mt-1 border-t border-zinc-100 dark:border-zinc-800 px-3 pt-1 pb-2">
                <p
                    id="navigation-menu-site-version"
                    role="presentation"
                    class="flex items-center gap-1.5 px-1 pt-2 pb-1.5 text-xs font-semibold tracking-wide text-zinc-500 uppercase dark:text-zinc-400"
                >
                    <AppIcon name="word-groups" class="size-3.5!" />
                    {{ $t('layout.siteVersion.title') }}
                </p>
                <div class="grid grid-cols-3 gap-1 rounded-lg bg-zinc-100 dark:bg-zinc-800 p-1">
                    <RouterLink
                        v-for="version in SITE_VERSIONS"
                        :key="version"
                        :to="siteVersionLinkFrom(route, version)"
                        role="menuitemradio"
                        :lang="version"
                        :hreflang="version"
                        :aria-checked="currentSiteVersion() === version"
                        :class="appearanceChoiceClass"
                        @click="onSiteVersionChosen"
                    >
                        {{ $t(`layout.locales.${version}`) }}
                    </RouterLink>
                </div>
                <p class="mt-1.5 px-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $t('layout.siteVersion.description') }}</p>
            </div>

            <div role="group" aria-labelledby="navigation-menu-language" class="mt-1 border-t border-zinc-100 dark:border-zinc-800 px-3 pt-1 pb-2">
                <p
                    id="navigation-menu-language"
                    role="presentation"
                    class="flex items-center gap-1.5 px-1 pt-2 pb-1.5 text-xs font-semibold tracking-wide text-zinc-500 uppercase dark:text-zinc-400"
                >
                    <AppIcon name="globe" class="size-3.5!" />
                    {{ $t('layout.navigationMenu.sections.language') }}
                </p>
                <div class="grid grid-cols-2 gap-1 rounded-lg bg-zinc-100 dark:bg-zinc-800 p-1">
                    <button
                        v-for="choice in LOCALES"
                        :key="choice"
                        type="button"
                        role="menuitemradio"
                        :lang="choice"
                        :aria-checked="locale === choice"
                        :class="appearanceChoiceClass"
                        @click="changeLocale(choice)"
                    >
                        {{ $t(`layout.locales.${choice}`) }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
