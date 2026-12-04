import { ref } from 'vue';
import type { RouteLocationNamedRaw, RouteLocationNormalizedLoaded, Router } from 'vue-router';
import type { Locale } from '@/types/models';

/**
 * Versions of the site, each at its own addresses for search engines (see `App\Http\Pages\IndexedLocales`): English,
 * the default, at the plain addresses, French and German under their prefix (`/fr/explore`, `/de`). Offered in the
 * footer. A version gives the interface's language to someone who did not choose one (`@/lib/i18n`), and its language
 * to all of its content, for everyone: its lists only show the groups, collections and games in it, which are created
 * in it, and those in another language are not found there. It never changes with the interface's language.
 */
export type SiteVersion = Extract<Locale, 'en' | 'fr' | 'de'>;

/** The versions, in the order they are offered. */
export const SITE_VERSIONS: SiteVersion[] = ['en', 'fr', 'de'];

export const DEFAULT_SITE_VERSION: SiteVersion = 'en';

/** The versions whose addresses start with their code, also listed by `app.blade.php` and `errors/503.blade.php`. */
export const PREFIXED_SITE_VERSIONS: SiteVersion[] = SITE_VERSIONS.filter((version) => version !== DEFAULT_SITE_VERSION);

/** The version of an address, given by its prefix ("/fr/explore", "/de?q=…"); the default one without a prefix. */
export function siteVersionOfPath(path: string): SiteVersion {
    const prefix = path.split(/[/?#]/)[1];

    return PREFIXED_SITE_VERSIONS.find((version) => version === prefix) ?? DEFAULT_SITE_VERSION;
}

/** The same address in another version: "/fr/explore?q=x" gives "/explore?q=x" in English and "/de/explore?q=x" in German. */
export function siteVersionPath(fullPath: string, version: SiteVersion): string {
    const currentVersion = siteVersionOfPath(fullPath);
    let path = currentVersion === DEFAULT_SITE_VERSION ? fullPath : fullPath.slice(currentVersion.length + 1);
    if (!path.startsWith('/')) {
        path = `/${path}`;
    }
    if (version === DEFAULT_SITE_VERSION) {
        return path;
    }

    return /^\/([?#]|$)/.test(path) ? `/${version}${path.slice(1)}` : `/${version}${path}`;
}

/**
 * A page in a version of the site: that of an item, whose page only exists in the version of its language (a group,
 * a collection or a game opened from a notification or a share link).
 */
export function inSiteVersion(location: { name: string; params?: Record<string, string> }, version: SiteVersion): RouteLocationNamedRaw {
    return { ...location, params: { ...location.params, siteVersion: version === DEFAULT_SITE_VERSION ? '' : version } };
}

const siteVersion = ref<SiteVersion>(siteVersionOfPath(window.location.pathname));

/** The version of the page shown (reactive), kept by the router (`@/router`). */
export function currentSiteVersion(): SiteVersion {
    return siteVersion.value;
}

export function setSiteVersion(version: SiteVersion): void {
    siteVersion.value = version;
}

/** The pages of a group, a collection or a game, which only exist in the version of the site of its language. */
const ITEM_ROUTE_NAMES = ['word-groups.show', 'word-groups.edit', 'group-collections.show', 'group-collections.edit', 'games.show'];

/**
 * Where a link to a version of the site leads from the page shown: the same page in that version, or the version's
 * home page from the page of an item, which is not found there.
 */
export function siteVersionLinkFrom(route: Pick<RouteLocationNormalizedLoaded, 'fullPath' | 'name'>, version: SiteVersion): string {
    if (version === siteVersionOfPath(route.fullPath)) {
        return route.fullPath;
    }

    return ITEM_ROUTE_NAMES.includes(String(route.name)) ? siteVersionPath('/', version) : siteVersionPath(route.fullPath, version);
}

/**
 * Shows the page of a group, a collection or a game in the version of the site of its language, the only one it exists
 * in, when it was opened in another one (an address written by hand, an old link): the same address in that version,
 * replacing this one, as the server redirects there (see `PageController`).
 */
export async function moveToSiteVersionOf(router: Router, language: Locale): Promise<void> {
    const fullPath = router.currentRoute.value.fullPath;
    if (language !== siteVersionOfPath(fullPath)) {
        await router.replace(siteVersionPath(fullPath, language as SiteVersion));
    }
}

/** Storage key remembering that the user chose a version of the site, or dismissed the suggestion of another one. */
const SITE_VERSION_CHOSEN_STORAGE_KEY = 'siteVersionChosen';

/**
 * Remembers on this device that the user chose the version of the site (a link to a version, the suggestion of
 * `SiteVersionSuggestion` followed or dismissed), so that no other version is suggested to them any more.
 */
export function rememberSiteVersionChoice(): void {
    try {
        localStorage.setItem(SITE_VERSION_CHOSEN_STORAGE_KEY, '1');
    } catch {
        // Storage unavailable.
    }
}

/** Whether the user chose the version of the site on this device; storage may be unavailable (private browsing). */
export function hasChosenSiteVersion(): boolean {
    try {
        return localStorage.getItem(SITE_VERSION_CHOSEN_STORAGE_KEY) !== null;
    } catch {
        return true;
    }
}
