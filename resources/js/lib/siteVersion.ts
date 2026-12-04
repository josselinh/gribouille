import { ref } from 'vue';
import type { RouteLocationNamedRaw } from 'vue-router';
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

/**
 * Whether a group, a collection or a game in this language is in the version of the site shown: its page only exists
 * in that of its language, any other showing it as not found (as the server answers 404, see `PageController`).
 */
export function isInCurrentSiteVersion(language: Locale): boolean {
    return language === siteVersion.value;
}

export function setSiteVersion(version: SiteVersion): void {
    siteVersion.value = version;
}
