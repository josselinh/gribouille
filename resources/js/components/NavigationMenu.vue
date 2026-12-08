<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, useRoute, useRouter, type LocationQuery, type RouteLocationRaw } from 'vue-router';
import AppIcon, { type IconName } from '@/components/AppIcon.vue';
import LocalePreview from '@/components/LocalePreview.vue';
import MenuBackdrop from '@/components/MenuBackdrop.vue';
import ThemePreview from '@/components/ThemePreview.vue';
import { useDropdownMenu } from '@/composables/useDropdownMenu';
import { STYLES, THEMES, useAppearanceChoice } from '@/composables/useAppearanceChoice';
import { useLocaleChoice } from '@/composables/useLocaleChoice';
import { headerIconButtonClass, menuItemClass } from '@/lib/buttons';
import { LOCALES } from '@/lib/i18n';
import { styleLogoUrl } from '@/lib/theme';
import { useAuthStore } from '@/stores/auth';

/**
 * Burger button of the header, opening the main menu in titled sections: the contents (the Explorer, creating a
 * collection or a group; guests are sent to the login page by the router), the games (finding one, creating one) and,
 * once logged in, the user's contents (shortcuts to the Explorer showing their collections, groups, favorites or what is
 * shared with them, then "Find a game" showing the games they joined or organized). Then come the appearance (colour theme and style) and the
 * interface's language (not the version of the site, the language of the content, chosen with the header's
 * `SiteVersionSwitcher`), offered to everyone (the menu stays open to compare those choices). Each theme shows a small
 * page in its colours (`ThemePreview`), each style its own logo in colour, so that they can be seen before being chosen,
 * and each language a word to draw with its code (`LocalePreview`); the link of the page shown is highlighted as in the header. From `sm`, the menu has
 * two columns: the pages on the left, those preferences on the right; on phones, it fills the screen under the header,
 * in one column, the burger button (then a cross) closing it. The account stays in the user menu.
 */
const auth = useAuthStore();

const { isOpen, close, toggle, onFocusOut, onKeydown } = useDropdownMenu();
const { theme, changeTheme, style, changeStyle } = useAppearanceChoice();
const { locale, changeLocale } = useLocaleChoice();


/**
 * A link of the menu, highlighted on its page (`aria-current`, see `isCurrent`) like the header's direct links; its icon
 * (`group`) takes the colour too.
 */
const menuLinkClass = `${menuItemClass} group aria-[current=page]:bg-brand-50 dark:aria-[current=page]:bg-brand-950 aria-[current=page]:font-medium aria-[current=page]:text-brand-700 dark:aria-[current=page]:text-brand-300`;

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
                { to: { name: 'games.prepare' }, label: 'layout.navigationMenu.createGame', icon: 'games' },
            ],
        },
    ];

    if (!auth.isAuthenticated) {
        return everyone;
    }

    return [
        ...everyone,
        {
            key: 'my-contents',
            title: 'layout.navigationMenu.sections.myContents',
            links: [
                { to: { name: 'explore', query: { type: 'group-collections', owner: 'mine' } }, label: 'layout.navigationMenu.myGroupCollections', icon: 'group-collections' },
                { to: { name: 'explore', query: { type: 'word-groups', owner: 'mine' } }, label: 'layout.navigationMenu.myWordGroups', icon: 'word-groups' },
                { to: { name: 'explore', query: { owner: 'favorites' } }, label: 'layout.navigationMenu.favorites', icon: 'favorites' },
                { to: { name: 'explore', query: { owner: 'shared' } }, label: 'layout.navigationMenu.shared', icon: 'shared' },
                { to: { name: 'games.find', query: { involvement: 'registered' } }, label: 'layout.navigationMenu.registeredGames', icon: 'check' },
                { to: { name: 'games.find', query: { involvement: 'organized' } }, label: 'layout.navigationMenu.organizedGames', icon: 'manage' },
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
             left; from `sm`, a dropdown in two columns. Both scroll inside the screen's height, the menu being long once
             logged in. -->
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
                class="absolute z-20 overflow-y-auto bg-white dark:bg-zinc-900 py-1 max-sm:inset-x-0 max-sm:top-full max-sm:h-[calc(100dvh-100%-4px)] sm:left-0 sm:mt-2 sm:grid sm:max-h-[calc(100dvh-5rem)] sm:w-[34rem] sm:max-w-[calc(100vw-2rem)] sm:grid-cols-2 sm:rounded-xl sm:border sm:border-zinc-200 sm:dark:border-zinc-800 sm:shadow-lg"
            >
                <!-- From `sm`, two columns: the pages on the left, the preferences (appearance, language) on the right. -->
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
                <div role="none" class="sm:border-l sm:border-zinc-100 sm:dark:border-zinc-800">
                    <div role="group" aria-labelledby="navigation-menu-appearance" class="mt-1 sm:mt-0 border-t sm:border-t-0 border-zinc-100 dark:border-zinc-800 px-3 pt-1 pb-2">
                        <p
                            id="navigation-menu-appearance"
                            role="presentation"
                            class="flex items-center gap-1.5 px-1 pt-2 pb-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400"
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
                                <ThemePreview :theme="choice" />
                                {{ $t(`profile.preferences.theme.${choice}`) }}
                            </button>
                        </div>
                        <div role="group" :aria-label="$t('profile.preferences.style.title')" class="mt-1.5 grid grid-cols-2 gap-1 rounded-lg bg-zinc-100 dark:bg-zinc-800 p-1">
                            <button
                                v-for="choice in STYLES"
                                :key="choice"
                                type="button"
                                role="menuitemradio"
                                :aria-checked="style === choice"
                                :class="appearanceChoiceClass"
                                @click="changeStyle(choice)"
                            >
                                <!-- The style's own logo in colour; the sober style shares the default one, in grey. -->
                                <img :src="styleLogoUrl(choice)" alt="" class="size-7 rounded-md" :class="{ grayscale: choice === 'sober' }" />
                                {{ $t(`profile.preferences.style.${choice}.label`) }}
                            </button>
                        </div>
                    </div>

                    <div role="group" aria-labelledby="navigation-menu-language" class="mt-1 border-t border-zinc-100 dark:border-zinc-800 px-3 pt-1 pb-2">
                        <p
                            id="navigation-menu-language"
                            role="presentation"
                            class="flex items-center gap-1.5 px-1 pt-2 pb-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400"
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
                                <LocalePreview :locale="choice">{{ $t(`layout.locales.${choice}`) }}</LocalePreview>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </div>
</template>
