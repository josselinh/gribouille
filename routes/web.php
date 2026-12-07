<?php

use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\RobotsTxtController;
use App\Http\Controllers\SitemapController;
use App\Http\Middleware\RedirectLocaleQuery;
use App\Http\Pages\IndexedLocales;
use Illuminate\Support\Facades\Route;

/*
 * The front-end is a Vue single-page application: every page is served by the same view and Vue Router takes
 * over. PageController gives each page its meta tags for search engines (only the public pages are indexed)
 * and answers 404 for a path the SPA does not know. The named routes are referenced by Laravel itself (guest
 * redirects, password reset and email verification links), since Fortify does not register them when its
 * views are disabled. Keep this list in sync with resources/js/router/index.ts. A page asked with the former
 * `?hl` parameter is redirected to the version of the site in its language (`RedirectLocaleQuery`).
 */
Route::get('/robots.txt', RobotsTxtController::class);
Route::get('/sitemap.xml', SitemapController::class);

// Logging in with Google, or linking a Google account (see `GoogleAuthController`).
Route::controller(GoogleAuthController::class)->prefix('auth/google')->name('google.')->group(function () {
    Route::get('redirect', 'redirect')->name('redirect');
    Route::get('callback', 'callback')->name('callback');
});

/*
 * Every page in each version of the site: English at the plain address, French and German under their prefix
 * (`/fr/explore`), named after the English ones (`fr.login`). See `IndexedLocales`.
 */
$pages = function (string $namePrefix = ''): void {
    Route::get('/', 'home');
    Route::get('/explore', 'explore');
    Route::get('/privacy', 'privacy');
    Route::get('/login', 'application')->name("{$namePrefix}login");
    Route::get('/reset-password/{token}', 'application')->name("{$namePrefix}password.reset");
    Route::get('/email/verify', 'application')->name("{$namePrefix}verification.notice");
    Route::get('/register', 'application');
    Route::get('/forgot-password', 'application');
    Route::get('/groups/new', 'application');
    Route::get('/groups/{id}/edit', 'application');
    Route::get('/collections/new', 'application');
    Route::get('/collections/{id}/edit', 'application');
    Route::get('/share/{type}/{token}', 'application')->where('type', 'groups|collections|games');
    Route::get('/games/prepare', 'application');
    Route::get('/games/plan', 'application');
    Route::get('/games', 'application');
    Route::get('/my-games', 'application');
    Route::get('/users/{id}', 'application');
    Route::get('/user/profile', 'application');
    Route::get('/user/security', 'application');
    Route::get('/user/emails', 'application');

    // After `/groups/new`, `/collections/new`, `/games/prepare` and `/games/plan` (the former planning page, sent to `/games/prepare`), which they would match; `/my-games` is the former list of the games, sent to `/games`.
    Route::get('/groups/{wordGroupId}', 'wordGroup');
    Route::get('/collections/{groupCollectionId}', 'groupCollection');
    Route::get('/games/{gameId}', 'game');
};

Route::controller(PageController::class)->middleware(RedirectLocaleQuery::class)->group(function () use ($pages) {
    foreach (IndexedLocales::prefixed() as $locale) {
        Route::prefix($locale->value)->group(fn () => $pages("{$locale->value}."));
    }
    $pages();

    Route::fallback('fallback');
});
