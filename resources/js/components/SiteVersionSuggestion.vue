<script setup lang="ts">
import { computed, ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import AppIcon from '@/components/AppIcon.vue';
import { chosenLocale } from '@/lib/i18n';
import { currentSiteVersion, hasChosenSiteVersion, rememberSiteVersionChoice, SITE_VERSIONS, siteVersionLinkFrom, type SiteVersion } from '@/lib/siteVersion';

/**
 * Strip under the header suggesting the version of the site in the user's language when another one is shown (a link
 * from a search engine, shared by someone else): the interface's language when it was chosen and has a version,
 * otherwise the first browser language that has one. Shown until the user follows it, dismisses it or picks a version
 * anywhere (`rememberSiteVersionChoice()`), on this device.
 */
const route = useRoute();

const isDismissed = ref(hasChosenSiteVersion());

function isSiteVersion(value: string): value is SiteVersion {
    return SITE_VERSIONS.includes(value as SiteVersion);
}

/** The version in the user's language, if any. */
function preferredSiteVersion(): SiteVersion | null {
    const chosen = chosenLocale();
    if (chosen !== null && isSiteVersion(chosen)) {
        return chosen;
    }
    const browserLocales = navigator.languages.length > 0 ? navigator.languages : [navigator.language];

    return browserLocales.map((tag) => tag.slice(0, 2).toLowerCase()).find(isSiteVersion) ?? null;
}

const suggestedVersion = computed<SiteVersion | null>(() => {
    if (isDismissed.value) {
        return null;
    }
    const preferred = preferredSiteVersion();

    return preferred !== null && preferred !== currentSiteVersion() ? preferred : null;
});

function dismiss(): void {
    rememberSiteVersionChoice();
    isDismissed.value = true;
}

/** Whether the strip is shown: the layout then leaves out the one announcing the games about to start. */
defineExpose({ isShown: computed(() => suggestedVersion.value !== null) });
</script>

<template>
    <aside
        v-if="suggestedVersion"
        class="border-b border-brand-200 dark:border-brand-900 bg-brand-50 dark:bg-brand-950 text-sm text-brand-900 dark:text-brand-100"
        :aria-label="$t('layout.siteVersion.title')"
    >
        <div class="mx-auto flex max-w-5xl items-center justify-center gap-3 px-4 py-2">
            <AppIcon name="globe" class="shrink-0 text-brand-700 dark:text-brand-300" />
            <p class="min-w-0 text-center">
                {{ $t('layout.siteVersion.suggestion.text', { version: $t(`layout.siteVersion.versions.${currentSiteVersion()}`), inLanguage: $t(`languages.inLanguage.${currentSiteVersion()}`) }) }}
                <RouterLink
                    :to="siteVersionLinkFrom(route, suggestedVersion)"
                    :hreflang="suggestedVersion"
                    class="font-medium whitespace-nowrap text-brand-700 dark:text-brand-300 underline underline-offset-2 hover:no-underline"
                    @click="dismiss"
                >
                    {{ $t('layout.siteVersion.suggestion.go', { version: $t(`layout.siteVersion.versions.${suggestedVersion}`) }) }}
                </RouterLink>
            </p>
            <button
                type="button"
                class="-my-1 flex size-8 shrink-0 items-center justify-center rounded-full text-brand-700 dark:text-brand-300 hover:bg-brand-100 dark:hover:bg-brand-900 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                :aria-label="$t('layout.siteVersion.suggestion.dismiss', { version: $t(`layout.siteVersion.versions.${currentSiteVersion()}`) })"
                :title="$t('layout.siteVersion.suggestion.dismiss', { version: $t(`layout.siteVersion.versions.${currentSiteVersion()}`) })"
                @click="dismiss"
            >
                <AppIcon name="close" />
            </button>
        </div>
    </aside>
</template>
