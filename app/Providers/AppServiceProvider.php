<?php

namespace App\Providers;

use App\Http\Controllers\Api\ImpersonationController;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Requests allowed per minute on the public endpoints.
     */
    private const int PUBLIC_API_REQUESTS_PER_MINUTE = 120;

    /** A gallery loads one image per turn. */
    private const int GUEST_GAME_RESULTS_REQUESTS_PER_MINUTE = 600;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
        $this->configureDevCommands();

        Event::listen(Login::class, function (Login $event): void {
            if (request()->hasSession() && request()->session()->has(ImpersonationController::SESSION_IMPERSONATOR_ID)) {
                return;
            }

            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
    }

    /**
     * The public endpoints (search, public groups and collections, export) are open to guests and crawlers:
     * they are limited per user, or per IP address for guests. The results of the games are limited for guests only.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('public-api', fn (Request $request): Limit => Limit::perMinute(self::PUBLIC_API_REQUESTS_PER_MINUTE)
            ->by($request->user()?->getKey() ?? $request->ip()));

        RateLimiter::for('game-results', fn (Request $request): Limit => $request->user() === null
            ? Limit::perMinute(self::GUEST_GAME_RESULTS_REQUESTS_PER_MINUTE)->by($request->ip())
            : Limit::none());
    }

    /**
     * Configures the processes started by `php artisan dev` (`composer run dev`): Sail already serves the app over
     * HTTP, while game timers and reminders need the scheduler running locally.
     */
    private function configureDevCommands(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        DevCommands::except('server');
        DevCommands::artisan('schedule:work', 'schedule');
    }
}
