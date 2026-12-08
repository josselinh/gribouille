<script setup lang="ts">
import { ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { fetchSiteVersionContents, type SiteVersionContents } from '@/api/siteVersions';
import AppIcon from '@/components/AppIcon.vue';
import LanguageCode from '@/components/LanguageCode.vue';
import MenuBackdrop from '@/components/MenuBackdrop.vue';
import { useDropdownMenu } from '@/composables/useDropdownMenu';
import { menuItemClass } from '@/lib/buttons';
import { intlLocale } from '@/lib/i18n';
import { currentSiteVersion, rememberSiteVersionChoice, SITE_VERSIONS, siteVersionLinkFrom } from '@/lib/siteVersion';
import { useAuthStore } from '@/stores/auth';
import type { Locale } from '@/types/models';

/**
 * Badge of the header, after the application's name, giving the version of the site shown (its language's mark,
 * `LanguageCode`, the same as in the choice of the interface's language), whose language is that of the groups,
 * collections and games: it is not the interface's, which may differ. It opens a menu offering the versions, each with
 * its mark, named in its own language and leading to its home page, with the number of groups the user can see in it and of their words
 * (`GET /api/site-versions`), so that choosing a version reads as choosing a catalogue. The numbers are loaded when the
 * menu opens, again for another user, and left out if they cannot be.
 */
const route = useRoute();

const { isOpen, close, toggle, onFocusOut, onKeydown } = useDropdownMenu();
const auth = useAuthStore();

const contents = ref<Partial<Record<Locale, SiteVersionContents>>>({});
let loadedFor: string | null = null;

watch(isOpen, async (isNowOpen) => {
    const key = auth.user?.id ?? '';
    if (!isNowOpen || key === loadedFor) {
        return;
    }
    try {
        contents.value = await fetchSiteVersionContents();
        loadedFor = key;
    } catch {
        // The numbers are only a hint: the versions are offered without them.
    }
});

function formatCount(count: number): string {
    return new Intl.NumberFormat(intlLocale()).format(count);
}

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
            class="relative z-20 inline-flex items-center gap-1 rounded-md p-1 text-zinc-500 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-800 aria-expanded:bg-white dark:aria-expanded:bg-zinc-900 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
            aria-haspopup="menu"
            :aria-expanded="isOpen"
            aria-controls="site-version-menu"
            :aria-label="$t('layout.siteVersion.switcherLabel', { version: $t(`layout.siteVersion.versions.${currentSiteVersion()}`) })"
            :title="$t(`layout.siteVersion.versions.${currentSiteVersion()}`)"
            @click="toggle"
        >
            <LanguageCode :locale="currentSiteVersion()" />
            <AppIcon name="chevron-down" class="size-3.5!" />
        </button>

        <div
            v-if="isOpen"
            id="site-version-menu"
            role="menu"
            :aria-label="$t('layout.siteVersion.title')"
            class="absolute left-1/2 z-20 mt-2 w-80 max-w-[calc(100vw-2rem)] -translate-x-1/2 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 py-1 shadow-lg"
        >
            <div role="none" class="border-b border-zinc-100 dark:border-zinc-800 px-4 pt-2 pb-2.5">
                <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ $t('layout.siteVersion.title') }}</p>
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
                <span class="flex w-6 justify-center"><LanguageCode :locale="version" /></span>
                <span class="flex-1">{{ $t(`layout.locales.${version}`) }}</span>
                <span v-if="contents[version]" class="text-xs font-normal text-zinc-500 tabular-nums dark:text-zinc-400">
                    {{ $t('layout.siteVersion.wordGroupsCount', { n: formatCount(contents[version].wordGroupsCount) }, contents[version].wordGroupsCount) }}
                    ·
                    {{ $t('layout.siteVersion.wordsCount', { n: formatCount(contents[version].wordsCount) }, contents[version].wordsCount) }}
                </span>
                <!-- The check's room is kept on every version, so that the numbers line up. -->
                <span class="flex w-4 justify-center">
                    <AppIcon v-if="currentSiteVersion() === version" name="check" />
                </span>
            </RouterLink>
        </div>
    </div>
</template>
