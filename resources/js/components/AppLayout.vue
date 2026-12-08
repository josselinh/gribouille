<script setup lang="ts">
import { computed, useTemplateRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, type RouteLocationRaw } from 'vue-router';
import AppIcon from '@/components/AppIcon.vue';
import AppBreadcrumb from '@/components/AppBreadcrumb.vue';
import AppearanceMenu from '@/components/AppearanceMenu.vue';
import AppFooter from '@/components/AppFooter.vue';
import ImminentGamesBanner from '@/components/ImminentGamesBanner.vue';
import NavigationMenu from '@/components/NavigationMenu.vue';
import NotificationBell from '@/components/NotificationBell.vue';
import SiteVersionSuggestion from '@/components/SiteVersionSuggestion.vue';
import SiteVersionSwitcher from '@/components/SiteVersionSwitcher.vue';
import UserMenu from '@/components/UserMenu.vue';
import { headerIconButtonClass } from '@/lib/buttons';
import { useAuthStore } from '@/stores/auth';

/**
 * The same header at every width: the burger menu on the left (followed from `lg` by direct links to the Explorer and
 * to finding a game), the application's name in the middle followed by the
 * version of the site (`SiteVersionSwitcher`), and on the right the appearance and language (`AppearanceMenu`), then the
 * user: the user menu, or for guests an icon leading to the login page, which also links to registering. It sticks to the top of the screen
 * while scrolling, above the content but under the toasts and the navigation progress bar. Under it, one strip at most:
 * the suggestion of another version of the site, otherwise the games about to start.
 */
const route = useRoute();
const auth = useAuthStore();
const { t } = useI18n();
const siteVersionSuggestion = useTemplateRef('siteVersionSuggestion');

/** A direct link of the header, highlighted on its page. */
const headerLinkClass =
    'rounded-full px-3 py-1.5 text-sm font-medium whitespace-nowrap text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-zinc-100 aria-[current=page]:bg-brand-50 dark:aria-[current=page]:bg-brand-950 aria-[current=page]:text-brand-700 dark:aria-[current=page]:text-brand-300 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400';

/** The application's name, "Skribbl-Tools", split around its hyphen to show the second part as an exponent. */
const appNameParts = computed(() => t('common.appName').split('-'));

/**
 * The user icon of guests logs in and comes back to the current page; from another authentication page (registering, a
 * forgotten password), it keeps the page to come back to that this one was given, if any.
 */
const loginLocation = computed<RouteLocationRaw>(() =>
    route.meta.guestOnly ? { name: 'login', query: route.query.redirect ? { redirect: route.query.redirect } : {} } : { name: 'login', query: { redirect: route.fullPath } },
);
</script>

<template>
    <div class="flex min-h-screen flex-col">
        <header class="app-header sticky top-0 z-40 border-t-4 border-b border-t-brand-600 border-b-zinc-200 dark:border-b-zinc-800 bg-white dark:bg-zinc-900">
            <!-- On phones the middle column takes the room left by the icons, too few to keep the sides even. -->
            <div class="mx-auto grid max-w-5xl grid-cols-[auto_1fr_auto] items-center gap-x-2 px-4 py-2.5 sm:grid-cols-[1fr_auto_1fr] sm:gap-x-3">
                <nav class="flex items-center" :aria-label="$t('layout.header.mainNavigation')">
                    <NavigationMenu />
                    <!-- From `lg`, the two ways in of the home page beside the burger menu, which keeps every link. -->
                    <div class="ml-2 hidden items-center gap-1 lg:flex">
                        <RouterLink :to="{ name: 'explore' }" :class="headerLinkClass">{{ $t('layout.navigationMenu.explore') }}</RouterLink>
                        <RouterLink :to="{ name: 'games.find' }" :class="headerLinkClass">{{ $t('layout.navigationMenu.findGame') }}</RouterLink>
                    </div>
                </nav>
                <div class="flex min-w-0 items-center gap-2 justify-self-center">
                    <RouterLink
                        :to="{ name: 'home' }"
                        class="flex items-center rounded-lg py-1 font-semibold tracking-tight whitespace-nowrap text-brand-700 dark:text-brand-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                    >
                        <!-- "Skribbl-Tools" shown as "Skribbl" with "Tools" as its exponent; screen readers get the name. -->
                        <span>
                            <span class="sr-only">{{ $t('common.appName') }}</span>
                            <span aria-hidden="true">{{ appNameParts[0] }}<sup class="ml-px text-[0.6em] font-medium tracking-normal">{{ appNameParts[1] }}</sup></span>
                        </span>
                    </RouterLink>
                    <SiteVersionSwitcher />
                </div>
                <div class="flex items-center justify-end gap-1 sm:gap-2">
                    <AppearanceMenu />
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
        <SiteVersionSuggestion ref="siteVersionSuggestion" />
        <ImminentGamesBanner v-if="!siteVersionSuggestion?.isShown" />
        <main class="mx-auto w-full max-w-5xl flex-1 px-4 py-8">
            <AppBreadcrumb />
            <slot />
        </main>
        <AppFooter />
    </div>
</template>
