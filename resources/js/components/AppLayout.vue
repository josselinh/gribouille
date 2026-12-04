<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, type RouteLocationRaw } from 'vue-router';
import AppIcon from '@/components/AppIcon.vue';
import AppBreadcrumb from '@/components/AppBreadcrumb.vue';
import AppFooter from '@/components/AppFooter.vue';
import NavigationMenu from '@/components/NavigationMenu.vue';
import NotificationBell from '@/components/NotificationBell.vue';
import SiteVersionSuggestion from '@/components/SiteVersionSuggestion.vue';
import SiteVersionSwitcher from '@/components/SiteVersionSwitcher.vue';
import UserMenu from '@/components/UserMenu.vue';
import { headerIconButtonClass } from '@/lib/buttons';
import { useAuthStore } from '@/stores/auth';

/**
 * The same header at every width: the burger menu on the left, the application's name in the middle followed by the
 * version of the site (`SiteVersionSwitcher`), and on the right
 * the search (a magnifying glass opening the Explorer with its search field focused) and the user: the user menu, or
 * for guests an icon leading to the login page, which also links to registering. It sticks to the top of the screen
 * while scrolling, above the content but under the toasts and the navigation progress bar.
 */
const route = useRoute();
const auth = useAuthStore();
const { t } = useI18n();

/** The application's name, "Skribbl-Tools", split around its hyphen to show the second part as an exponent. */
const appNameParts = computed(() => t('common.appName').split('-'));

/**
 * The user icon of guests logs in and comes back to the current page; from another authentication page (registering, a
 * forgotten password), it keeps the page to come back to that this one was given, if any.
 */
const loginLocation = computed<RouteLocationRaw>(() =>
    route.meta.guestOnly ? { name: 'login', query: route.query.redirect ? { redirect: route.query.redirect } : {} } : { name: 'login', query: { redirect: route.fullPath } },
);

/** On the Explorer, the magnifying glass focuses its own search field instead of opening the page again. */
function focusExplorerSearch(): void {
    document.getElementById('search')?.focus();
}
</script>

<template>
    <div class="flex min-h-screen flex-col">
        <header class="app-header sticky top-0 z-40 border-t-4 border-b border-t-brand-600 border-b-zinc-200 dark:border-b-zinc-800 bg-white dark:bg-zinc-900">
            <!-- On phones the middle column takes the room left by the icons, too few to keep the sides even; on the narrowest
                 ones, the name only stays readable by screen readers. -->
            <div class="mx-auto grid max-w-5xl grid-cols-[auto_1fr_auto] items-center gap-x-2 px-4 py-2.5 sm:grid-cols-[1fr_auto_1fr] sm:gap-x-3">
                <nav class="flex items-center" :aria-label="$t('layout.header.mainNavigation')">
                    <NavigationMenu />
                </nav>
                <div class="flex min-w-0 items-center gap-2 justify-self-center">
                    <RouterLink
                        :to="{ name: 'home' }"
                        class="flex items-center gap-2 rounded-lg py-1 font-semibold tracking-tight whitespace-nowrap text-brand-700 dark:text-brand-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                    >
                        <img src="/icons/icon.svg" alt="" class="size-7" />
                        <!-- "Skribbl-Tools" shown as "Skribbl" with "Tools" as its exponent; screen readers get the name. -->
                        <span class="max-[24.99rem]:sr-only">
                            <span class="sr-only">{{ $t('common.appName') }}</span>
                            <span aria-hidden="true">{{ appNameParts[0] }}<sup class="ml-px text-[0.6em] font-medium tracking-normal">{{ appNameParts[1] }}</sup></span>
                        </span>
                    </RouterLink>
                    <SiteVersionSwitcher />
                </div>
                <div class="flex items-center justify-end gap-1 sm:gap-2">
                    <button
                        v-if="route.name === 'explore'"
                        type="button"
                        :class="headerIconButtonClass"
                        :aria-label="$t('layout.header.searchLabel')"
                        @click="focusExplorerSearch"
                    >
                        <AppIcon name="search" class="size-5!" />
                    </button>
                    <RouterLink
                        v-else
                        :to="{ name: 'explore', state: { focusSearch: true } }"
                        :class="headerIconButtonClass"
                        :aria-label="$t('layout.header.searchLabel')"
                    >
                        <AppIcon name="search" class="size-5!" />
                    </RouterLink>
                    <template v-if="auth.isAuthenticated">
                        <NotificationBell v-if="auth.isVerified" />
                        <UserMenu />
                    </template>
                    <RouterLink
                        v-else
                        :to="loginLocation"
                        :class="headerIconButtonClass"
                        :aria-label="$t('guest.login')"
                    >
                        <AppIcon name="profile" class="size-5!" />
                    </RouterLink>
                </div>
            </div>
        </header>
        <SiteVersionSuggestion />
        <main class="mx-auto w-full max-w-5xl flex-1 px-4 py-8">
            <AppBreadcrumb />
            <slot />
        </main>
        <AppFooter />
    </div>
</template>
