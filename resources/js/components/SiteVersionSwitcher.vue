<script setup lang="ts">
import { RouterLink, useRoute } from 'vue-router';
import AppIcon from '@/components/AppIcon.vue';
import MenuBackdrop from '@/components/MenuBackdrop.vue';
import { useDropdownMenu } from '@/composables/useDropdownMenu';
import { menuItemClass } from '@/lib/buttons';
import { currentSiteVersion, rememberSiteVersionChoice, SITE_VERSIONS, siteVersionLinkFrom } from '@/lib/siteVersion';

/**
 * Badge of the header, after the application's name, giving the version of the site shown (its code, "FR"), whose
 * language is that of the groups, collections and games: it is not the interface's, which may differ. It opens a menu
 * offering the versions, each named in its own language and leading to the same page in it (to its home page from the
 * page of an item, which only exists in the version of its language).
 */
const route = useRoute();

const { isOpen, close, toggle, onFocusOut, onKeydown } = useDropdownMenu();

function onVersionChosen(): void {
    rememberSiteVersionChoice();
    close();
}
</script>

<template>
    <div class="relative" @focusout="onFocusOut" @keydown="onKeydown">
        <MenuBackdrop :is-shown="isOpen" @close="close" />
        <button
            type="button"
            class="relative z-20 inline-flex items-center gap-0.5 rounded-full border border-zinc-300 dark:border-zinc-700 py-0.5 pr-1.5 pl-2 text-xs font-semibold text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 aria-expanded:bg-white dark:aria-expanded:bg-zinc-900 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
            aria-haspopup="menu"
            :aria-expanded="isOpen"
            aria-controls="site-version-menu"
            :aria-label="$t('layout.siteVersion.switcherLabel', { version: $t(`layout.siteVersion.versions.${currentSiteVersion()}`) })"
            :title="$t(`layout.siteVersion.versions.${currentSiteVersion()}`)"
            @click="toggle"
        >
            {{ $t(`languages.codes.${currentSiteVersion()}`) }}
            <AppIcon name="arrow-down" class="size-3!" />
        </button>

        <div
            v-if="isOpen"
            id="site-version-menu"
            role="menu"
            :aria-label="$t('layout.siteVersion.title')"
            class="absolute left-1/2 z-20 mt-2 w-64 max-w-[calc(100vw-2rem)] -translate-x-1/2 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 py-1 shadow-lg"
        >
            <div role="none" class="border-b border-zinc-100 dark:border-zinc-800 px-4 pt-2 pb-2.5">
                <p class="text-xs font-semibold tracking-wide text-zinc-500 uppercase dark:text-zinc-400">{{ $t('layout.siteVersion.title') }}</p>
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $t('layout.siteVersion.description') }}</p>
            </div>
            <RouterLink
                v-for="version in SITE_VERSIONS"
                :key="version"
                :to="siteVersionLinkFrom(route, version)"
                role="menuitem"
                :lang="version"
                :hreflang="version"
                :aria-current="currentSiteVersion() === version ? 'page' : undefined"
                :class="[menuItemClass, currentSiteVersion() === version ? 'font-medium text-brand-700 dark:text-brand-300' : '']"
                @click="onVersionChosen"
            >
                <span class="w-6 text-xs font-semibold text-zinc-500 dark:text-zinc-400">{{ $t(`languages.codes.${version}`) }}</span>
                <span class="flex-1">{{ $t(`layout.locales.${version}`) }}</span>
                <AppIcon v-if="currentSiteVersion() === version" name="check" />
            </RouterLink>
        </div>
    </div>
</template>
