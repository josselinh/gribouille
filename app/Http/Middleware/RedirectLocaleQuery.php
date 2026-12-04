<?php

namespace App\Http\Middleware;

use App\Enums\InterfaceLocale;
use App\Http\Pages\IndexedLocales;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

/**
 * Permanently redirects a page asked with the former language parameter (`/explore?hl=fr`) to the version of the site
 * in that language (`/fr/explore`), keeping the rest of the query, so that the addresses search engines already know
 * move to the new ones. A language without a version (Chinese, an unknown one) is dropped, keeping the version of the
 * address.
 */
class RedirectLocaleQuery
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') || ! $request->query->has(IndexedLocales::LEGACY_QUERY_PARAMETER)) {
            return $next($request);
        }

        $locale = InterfaceLocale::tryFrom((string) $request->query(IndexedLocales::LEGACY_QUERY_PARAMETER));
        if (! in_array($locale, IndexedLocales::all(), true)) {
            $locale = IndexedLocales::fromPath($request->path());
        }
        $query = Arr::query(Arr::except($request->query(), IndexedLocales::LEGACY_QUERY_PARAMETER));
        $url = IndexedLocales::url(IndexedLocales::pathWithoutLocale($request->path()), $locale);

        return redirect()->to($query === '' ? $url : "{$url}?{$query}", 301);
    }
}
