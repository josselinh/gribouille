<?php

namespace App\Http\Pages;

use App\Enums\InterfaceLocale;
use App\Enums\Locale;

/**
 * The versions of the site search engines index, each at its own addresses: English, the default, at the plain
 * address of a page, French and German under their prefix (`/fr/explore`, `/de`), which the SPA shows in that language
 * to a visitor who did not choose the interface's (see `@/lib/siteVersion`). Chinese is an interface language only,
 * without a version. Each version names the others (`hreflang`); the plain address is also the default one
 * (`x-default`).
 */
final class IndexedLocales
{
    /**
     * Former query parameter asking for a language (`?hl=fr`), redirected to the prefixed address by
     * `RedirectLocaleQuery` (`hl` as `lang` is the Explorer's content filter).
     */
    public const string LEGACY_QUERY_PARAMETER = 'hl';

    /**
     * @return list<InterfaceLocale>
     */
    public static function all(): array
    {
        return [InterfaceLocale::En, InterfaceLocale::Fr, InterfaceLocale::De];
    }

    /**
     * The versions whose addresses start with their code.
     *
     * @return list<InterfaceLocale>
     */
    public static function prefixed(): array
    {
        return array_values(array_filter(self::all(), fn (InterfaceLocale $locale): bool => $locale !== self::default()));
    }

    public static function default(): InterfaceLocale
    {
        return InterfaceLocale::En;
    }

    /**
     * The version of an address, given by its prefix ("fr/explore"); the default one without a prefix.
     */
    public static function fromPath(string $path): InterfaceLocale
    {
        $locale = InterfaceLocale::tryFrom(explode('/', trim($path, '/'))[0]);

        return in_array($locale, self::prefixed(), true) ? $locale : self::default();
    }

    /**
     * The path of an address without its version prefix: "/explore" for "fr/explore", "/" for "fr".
     */
    public static function pathWithoutLocale(string $path): string
    {
        $path = trim($path, '/');
        $locale = self::fromPath($path);
        if ($locale !== self::default()) {
            $path = ltrim(substr($path, strlen($locale->value)), '/');
        }

        return '/'.$path;
    }

    /**
     * The address of a page in one of the versions: "https://example.com/" and "https://example.com/explore" in
     * English, "https://example.com/fr" and "https://example.com/fr/explore" in French.
     */
    public static function url(string $path, InterfaceLocale $locale): string
    {
        if ($locale === self::default()) {
            return $path === '/' ? url('/').'/' : url($path);
        }

        return url('/'.$locale->value.($path === '/' ? '' : $path));
    }

    /**
     * The address of the page of a group, a collection or a game (or of its share link), in the version of the site of
     * its language: the only one it exists in (another version answers 404).
     */
    public static function urlIn(string $path, Locale $language): string
    {
        return self::url($path, InterfaceLocale::from($language->value));
    }

    /**
     * The address of each version of a page, by `hreflang`, `x-default` last.
     *
     * @return array<string, string>
     */
    public static function alternates(string $path): array
    {
        $alternates = [];
        foreach (self::all() as $locale) {
            $alternates[$locale->value] = self::url($path, $locale);
        }
        $alternates['x-default'] = self::url($path, self::default());

        return $alternates;
    }
}
