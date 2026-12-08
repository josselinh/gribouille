<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue';
import LocalePreview from '@/components/LocalePreview.vue';
import MenuBackdrop from '@/components/MenuBackdrop.vue';
import ThemePreview from '@/components/ThemePreview.vue';
import { STYLES, THEMES, useAppearanceChoice } from '@/composables/useAppearanceChoice';
import { useDropdownMenu } from '@/composables/useDropdownMenu';
import { useLocaleChoice } from '@/composables/useLocaleChoice';
import { headerIconButtonClass } from '@/lib/buttons';
import { LOCALES } from '@/lib/i18n';
import { styleLogoUrl } from '@/lib/theme';

/**
 * Button of the header showing the logo of the style in use, opening the appearance (colour theme and style) and the
 * interface's language (not the version of the site, the language of the content, chosen with the header's
 * `SiteVersionSwitcher`), offered to everyone. Each theme shows a small page in its colours (`ThemePreview`), each style
 * its own logo in colour and each language a word to draw with its code (`LocalePreview`), so that they can be seen
 * before being chosen; the menu stays open to compare them. On phones, it fills the screen under the header, like the
 * navigation menu.
 */
const { isOpen, close, toggle, onFocusOut, onKeydown } = useDropdownMenu();
const { theme, changeTheme, style, changeStyle } = useAppearanceChoice();
const { locale, changeLocale } = useLocaleChoice();

/** Classes of a choice, a segment of a pill whose checked choice is raised. */
const choiceClass =
    'flex flex-col items-center gap-1 rounded-md px-1 py-1.5 text-xs font-medium text-zinc-600 dark:text-zinc-300 hover:text-zinc-900 dark:hover:text-zinc-100 aria-checked:bg-white dark:aria-checked:bg-zinc-950 aria-checked:text-zinc-900 dark:aria-checked:text-zinc-100 aria-checked:shadow-sm focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400';

const groupTitleClass = 'flex items-center gap-1.5 px-1 pt-2 pb-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400';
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
            aria-controls="appearance-menu"
            :aria-label="$t('layout.appearanceMenu.label')"
            :title="$t('layout.appearanceMenu.label')"
            @click="toggle"
        >
            <!-- The style's own logo; the sober style shares the default one, in grey. -->
            <img :src="styleLogoUrl(style)" alt="" class="size-6 rounded-md" :class="{ grayscale: style === 'sober' }" />
        </button>

        <Transition
            enter-active-class="transition-transform duration-200 ease-out motion-reduce:transition-none sm:transition-none"
            enter-from-class="max-sm:translate-x-full"
            leave-active-class="transition-transform duration-150 ease-in motion-reduce:transition-none sm:transition-none"
            leave-to-class="max-sm:translate-x-full"
        >
            <div
                v-if="isOpen"
                id="appearance-menu"
                role="menu"
                class="absolute z-20 overflow-y-auto bg-white dark:bg-zinc-900 px-3 py-1 max-sm:inset-x-0 max-sm:top-full max-sm:h-[calc(100dvh-100%-4px)] sm:right-0 sm:mt-2 sm:max-h-[calc(100dvh-5rem)] sm:w-72 sm:rounded-xl sm:border sm:border-zinc-200 sm:dark:border-zinc-800 sm:shadow-lg"
            >
                <div role="group" aria-labelledby="appearance-menu-appearance" class="pb-2">
                    <p id="appearance-menu-appearance" role="presentation" :class="groupTitleClass">
                        <AppIcon name="brush" class="size-3.5!" />
                        {{ $t('layout.appearanceMenu.appearance') }}
                    </p>
                    <div role="group" :aria-label="$t('profile.preferences.theme.title')" class="grid grid-cols-3 gap-1 rounded-lg bg-zinc-100 dark:bg-zinc-800 p-1">
                        <button
                            v-for="choice in THEMES"
                            :key="choice"
                            type="button"
                            role="menuitemradio"
                            :aria-checked="theme === choice"
                            :class="choiceClass"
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
                            :class="choiceClass"
                            @click="changeStyle(choice)"
                        >
                            <img :src="styleLogoUrl(choice)" alt="" class="size-7 rounded-md" :class="{ grayscale: choice === 'sober' }" />
                            {{ $t(`profile.preferences.style.${choice}.label`) }}
                        </button>
                    </div>
                </div>

                <div role="group" aria-labelledby="appearance-menu-language" class="border-t border-zinc-100 dark:border-zinc-800 pt-1 pb-2">
                    <p id="appearance-menu-language" role="presentation" :class="groupTitleClass">
                        <AppIcon name="globe" class="size-3.5!" />
                        {{ $t('layout.appearanceMenu.language') }}
                    </p>
                    <div class="grid grid-cols-2 gap-1 rounded-lg bg-zinc-100 dark:bg-zinc-800 p-1">
                        <button
                            v-for="choice in LOCALES"
                            :key="choice"
                            type="button"
                            role="menuitemradio"
                            :lang="choice"
                            :aria-checked="locale === choice"
                            :class="choiceClass"
                            @click="changeLocale(choice)"
                        >
                            <LocalePreview :locale="choice">{{ $t(`layout.locales.${choice}`) }}</LocalePreview>
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </div>
</template>
