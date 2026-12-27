<?php

use App\Http\Controllers\DevLoginController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PhoneLoginController;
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

// Logging a device in with a phone where the user is logged in (see `PhoneLogin`): the device's side.
Route::controller(PhoneLoginController::class)->prefix('login/phone')->name('phone-login.')->group(function () {
    Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
    Route::post('session', 'session')->middleware('throttle:60,1')->name('session');
});

if (app()->isLocal()) {
    Route::get('/dev/login/{email}', DevLoginController::class)->name('dev.login');
}

/*
 * Every page in each version of the site: English at the plain address, French and German under their prefix
 * (`/fr/explore`), named after the English ones (`fr.login`). See `IndexedLocales`.
 */
$pages = function (string $namePrefix = ''): void {
    Route::get('/', 'home');
    Route::get('/explore', 'explore');
    Route::get('/privacy', 'privacy');
    Route::get('/login', 'application')->name("{$namePrefix}login");
    Route::get('/connect', 'application');
    Route::get('/link', 'application');
    Route::get('/reset-password/{token}', 'application')->name("{$namePrefix}password.reset");
    Route::get('/email/verify', 'application')->name("{$namePrefix}verification.notice");
    Route::get('/register', 'application');
    Route::get('/forgot-password', 'application');
    Route::get('/groups/new', 'application');
    Route::get('/groups/{id}/edit', 'application');
    Route::get('/collections/new', 'application');
    Route::get('/collections/{id}/edit', 'application');
    Route::get('/share/{type}/{token}', 'application')->where('type', 'groups|collections|games');
    Route::get('/games', 'application');
    Route::get('/games/new', 'application');
    Route::get('/games/{id}/edit', 'application');
    Route::get('/games/{id}/play', 'application');
    Route::get('/games/{id}/watch', 'application');
    Route::get('/users/{id}', 'application');
    Route::get('/user/profile', 'application');
    Route::get('/user/security', 'application');
    Route::get('/user/emails', 'application');
    Route::get('/user/alerts', 'application');
    Route::get('/admin', 'application');
    Route::get('/admin/users', 'application');
    Route::get('/admin/users/{id}', 'application');
    Route::get('/admin/reports', 'application');
    Route::get('/admin/exclusions', 'application');
    Route::get('/admin/online', 'application');

    // After `/groups/new`, `/collections/new` and `/games/new`, which they would match.
    Route::get('/groups/{wordGroupId}', 'wordGroup');
    Route::get('/collections/{groupCollectionId}', 'groupCollection');
    Route::get('/games/{gameId}', 'game');

    if (app()->isLocal()) {
        Route::get('/dev/{screen?}/{variant?}/{mode?}', 'application');
    }
};

Route::controller(PageController::class)->middleware(RedirectLocaleQuery::class)->group(function () use ($pages) {
    foreach (IndexedLocales::prefixed() as $locale) {
        Route::prefix($locale->value)->group(fn () => $pages("{$locale->value}."));
    }
    $pages();

    Route::fallback('fallback');
});
