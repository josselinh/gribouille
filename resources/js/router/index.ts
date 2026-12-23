import { createRouter, createWebHistory, type LocationQueryRaw, type RouteLocationRaw } from 'vue-router';
import { useToasts } from '@/composables/useToasts';
import { trackBreadcrumb } from '@/lib/breadcrumb';
import { applyLocale, i18n, localeForSiteVersion } from '@/lib/i18n';
import { trackNavigationProgress } from '@/lib/navigationProgress';
import { trackPageTransitions } from '@/lib/pageTransition';
import { consumePendingRedirect, rememberPendingRedirect } from '@/lib/pendingRedirect';
import { scrollBehavior } from '@/lib/scroll';
import { DEFAULT_SITE_VERSION, PREFIXED_SITE_VERSIONS, setSiteVersion, siteVersionOfPath } from '@/lib/siteVersion';
import { useAuthStore } from '@/stores/auth';

declare module 'vue-router' {
    interface RouteMeta {
        /** Only reachable when logged out (login, register…). */
        guestOnly?: boolean;
        /** Requires a logged-in user, verified or not. */
        requiresAuth?: boolean;
        /** Requires a logged-in user with a verified email address. */
        requiresVerified?: boolean;
        /** Requires an administrator or moderator (`role === 'admin' | 'moderator'`). */
        requiresStaff?: boolean;
        /**
         * Open to visitors (public groups, collections and their games, Explorer): actions that need an account are hidden
         * or replaced by an invitation to log in. The other app pages require a verified user.
         */
        isPublic?: boolean;
    }
}

export const router = createRouter({
    history: createWebHistory(),
    scrollBehavior,
    routes: [
        {
            /*
             * Every page in each version of the site (`@/lib/siteVersion`): English at the plain address, French and
             * German under their prefix (`/fr/explore`). A named location keeps the current prefix (the parent's
             * optional parameter is reused).
             */
            path: `/:siteVersion(${PREFIXED_SITE_VERSIONS.join('|')})?`,
            children: [
                {
                    /* The home page, for visitors and logged-in users alike. */
                    path: '',
                    name: 'home',
                    component: () => import('@/pages/HomePage.vue'),
                    meta: { isPublic: true },
                },
                {
                    path: 'groups/new',
                    name: 'word-groups.create',
                    component: () => import('@/pages/word-groups/CreateWordGroupPage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    path: 'groups/:id',
                    name: 'word-groups.show',
                    component: () => import('@/pages/word-groups/ShowWordGroupPage.vue'),
                    meta: { isPublic: true },
                },
                {
                    path: 'groups/:id/edit',
                    name: 'word-groups.edit',
                    component: () => import('@/pages/word-groups/EditWordGroupPage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    path: 'collections/new',
                    name: 'group-collections.create',
                    component: () => import('@/pages/group-collections/CreateGroupCollectionPage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    path: 'collections/:id',
                    name: 'group-collections.show',
                    component: () => import('@/pages/group-collections/ShowGroupCollectionPage.vue'),
                    meta: { isPublic: true },
                },
                {
                    path: 'collections/:id/edit',
                    name: 'group-collections.edit',
                    component: () => import('@/pages/group-collections/EditGroupCollectionPage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    path: 'games',
                    name: 'games.find',
                    component: () => import('@/pages/games/FindGamePage.vue'),
                    meta: { isPublic: true },
                },
                {
                    path: 'games/new',
                    name: 'games.create',
                    component: () => import('@/pages/games/CreateGamePage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    path: 'games/:id/edit',
                    name: 'games.edit',
                    component: () => import('@/pages/games/EditGamePage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    /* The room of a game played on Gribouille, a page of its own without the site's header. */
                    path: 'games/:id/play',
                    name: 'games.play',
                    component: () => import('@/pages/games/GameRoomPage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    /* The room of a game played on Gribouille, watched read-only by a spectator. */
                    path: 'games/:id/watch',
                    name: 'games.watch',
                    component: () => import('@/pages/games/GameWatchPage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    path: 'games/:id',
                    name: 'games.show',
                    component: () => import('@/pages/games/ShowGamePage.vue'),
                    meta: { isPublic: true },
                },
                {
                    path: 'explore',
                    name: 'explore',
                    component: () => import('@/pages/explore/ExplorePage.vue'),
                    meta: { isPublic: true },
                },
                {
                    path: 'draw',
                    name: 'draw',
                    component: () => import('@/pages/DrawPage.vue'),
                    meta: { isPublic: true },
                },
                {
                    path: 'privacy',
                    name: 'privacy',
                    component: () => import('@/pages/PrivacyPage.vue'),
                    meta: { isPublic: true },
                },
                {
                    path: 'share/:type(groups|collections)/:token',
                    name: 'share',
                    component: () => import('@/pages/share/SharePage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    path: 'share/games/:token',
                    name: 'games.share',
                    component: () => import('@/pages/games/OpenGameSharePage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    path: 'user/profile',
                    name: 'profile',
                    component: () => import('@/pages/account/ProfilePage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    path: 'user/security',
                    name: 'security',
                    component: () => import('@/pages/account/SecurityPage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    path: 'user/emails',
                    name: 'emails',
                    component: () => import('@/pages/account/EmailsPage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    path: 'user/alerts',
                    name: 'alerts',
                    component: () => import('@/pages/account/AlertsPage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    /* Logging a device (a TV, a computer) in from the phone, opened by the QR code of its login page. */
                    path: 'link',
                    name: 'link-device',
                    component: () => import('@/pages/account/LinkDevicePage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    path: 'users/:id',
                    name: 'users.show',
                    component: () => import('@/pages/users/UserPage.vue'),
                    meta: { requiresVerified: true },
                },
                {
                    path: 'admin',
                    name: 'admin.dashboard',
                    component: () => import('@/pages/admin/AdminDashboardPage.vue'),
                    meta: { requiresVerified: true, requiresStaff: true },
                },
                {
                    path: 'admin/users',
                    name: 'admin.users',
                    component: () => import('@/pages/admin/AdminUsersPage.vue'),
                    meta: { requiresVerified: true, requiresStaff: true },
                },
                {
                    path: 'admin/users/:id',
                    name: 'admin.users.show',
                    component: () => import('@/pages/admin/AdminUserDetailPage.vue'),
                    meta: { requiresVerified: true, requiresStaff: true },
                },
                {
                    path: 'admin/reports',
                    name: 'admin.reports',
                    component: () => import('@/pages/admin/AdminReportsPage.vue'),
                    meta: { requiresVerified: true, requiresStaff: true },
                },
                {
                    path: 'admin/exclusions',
                    name: 'admin.exclusions',
                    component: () => import('@/pages/admin/AdminExclusionsPage.vue'),
                    meta: { requiresVerified: true, requiresStaff: true },
                },
                {
                    path: 'admin/online',
                    name: 'admin.online',
                    component: () => import('@/pages/admin/AdminOnlinePage.vue'),
                    meta: { requiresVerified: true, requiresStaff: true },
                },
                {
                    path: 'login',
                    name: 'login',
                    component: () => import('@/pages/auth/LoginPage.vue'),
                    meta: { guestOnly: true },
                },
                {
                    /* Logging in with a phone where the user is logged in, short to type on a TV. */
                    path: 'connect',
                    name: 'connect',
                    component: () => import('@/pages/auth/ConnectPage.vue'),
                    meta: { guestOnly: true },
                },
                {
                    path: 'register',
                    name: 'register',
                    component: () => import('@/pages/auth/RegisterPage.vue'),
                    meta: { guestOnly: true },
                },
                {
                    path: 'forgot-password',
                    name: 'forgot-password',
                    component: () => import('@/pages/auth/ForgotPasswordPage.vue'),
                    meta: { guestOnly: true },
                },
                {
                    path: 'reset-password/:token',
                    name: 'reset-password',
                    component: () => import('@/pages/auth/ResetPasswordPage.vue'),
                    meta: { guestOnly: true },
                },
                {
                    path: 'email/verify',
                    name: 'verify-email',
                    component: () => import('@/pages/auth/VerifyEmailPage.vue'),
                    meta: { requiresAuth: true },
                },
                ...(import.meta.env.DEV
                    ? [
                          {
                              path: 'dev/:screen?/:variant?/:mode?',
                              name: 'dev.screens',
                              component: () => import('@/pages/dev/DevGameScreensPage.vue'),
                              meta: { isPublic: true },
                          },
                      ]
                    : []),
                {
                    path: ':pathMatch(.*)*',
                    name: 'not-found',
                    component: () => import('@/pages/NotFoundPage.vue'),
                },
            ],
        },
    ],
});

trackNavigationProgress(router);
trackBreadcrumb(router);
trackPageTransitions(router);

router.beforeEach(async (to) => {
    const auth = useAuthStore();
    await auth.ensureLoaded();
    if (to.meta.requiresAuth || to.meta.requiresVerified) {
        await auth.refreshIfStale();
    }

    const siteVersion = siteVersionOfPath(to.path);

    /** A redirection to another page, in the version of the site of the one asked (needed when the application opens). */
    const inSiteVersion = (location: { name: string; query?: LocationQueryRaw }): RouteLocationRaw => ({
        ...location,
        params: { siteVersion: siteVersion === DEFAULT_SITE_VERSION ? '' : siteVersion },
    });

    if ((to.meta.requiresAuth || to.meta.requiresVerified) && !auth.isAuthenticated) {
        if (to.name === 'share' || to.name === 'games.share') {
            rememberPendingRedirect(to.fullPath);
        }

        return inSiteVersion({ name: 'login', query: { redirect: to.fullPath } });
    }

    if (to.meta.requiresVerified && !auth.isVerified) {
        if (to.name === 'share' || to.name === 'games.share') {
            rememberPendingRedirect(to.fullPath);
        }

        return inSiteVersion({ name: 'verify-email' });
    }

    if (to.meta.requiresStaff && !auth.isStaff) {
        return inSiteVersion({ name: 'not-found' });
    }

    /*
     * Back from the email verification link (Fortify sends it to the home page): welcomes the user, then resumes the
     * page they were on or wanted to open, otherwise the home page.
     */
    if (to.name === 'home' && to.query.verified === '1') {
        useToasts().showToast(i18n.global.t('auth.verifyEmail.verified'));

        return consumePendingRedirect() ?? inSiteVersion({ name: 'home' });
    }

    if ((to.name === 'verify-email' && auth.isVerified) || (to.meta.guestOnly && auth.isAuthenticated)) {
        return inSiteVersion({ name: 'home' });
    }

    return true;
});

/* Follows the version of the site, and its language when the visitor did not choose one. */
router.beforeResolve((to) => {
    const siteVersion = siteVersionOfPath(to.path);
    setSiteVersion(siteVersion);
    applyLocale(localeForSiteVersion(siteVersion));
});
