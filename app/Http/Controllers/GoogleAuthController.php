<?php

namespace App\Http\Controllers;

use App\Enums\InterfaceLocale;
use App\Http\Pages\IndexedLocales;
use App\Models\User;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as GoogleUser;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

/**
 * Logging in with a Google account, from the login and registration pages (which signs up a visitor without an
 * account), or linking one to the logged-in user's account, from their security settings. The Google account's
 * profile picture is kept to show it to the user in the header.
 *
 * The SPA opens `redirect` with the page it comes from (`back`), the page to open once logged in (`redirect`) and
 * its interface language (`locale`, that of a new account); they are kept in the session for the callback. The
 * callback goes back to `back` with `?google=linked` once linked, or with `?google_error=<code>` when it fails.
 */
class GoogleAuthController extends Controller
{
    private const string SESSION_KEY = 'google_auth';

    /**
     * Sends the user to Google to choose their account.
     */
    public function redirect(Request $request): SymfonyRedirectResponse
    {
        $request->session()->put(self::SESSION_KEY, [
            'back' => Str::before($this->internalPath($request->query('back')) ?? '/login', '?'),
            'redirect' => $this->internalPath($request->query('redirect')),
            'locale' => InterfaceLocale::tryFrom((string) $request->query('locale'))?->value,
        ]);

        return Socialite::driver('google')->redirect();
    }

    /**
     * Back from Google: links the Google account to the logged-in user, or logs in the user it is linked to. A user
     * whose verified address is the Google account's gets it linked; a visitor without an account gets one.
     */
    public function callback(Request $request): RedirectResponse
    {
        /** @var array{back: string, redirect: ?string, locale: ?string} $context */
        $context = $request->session()->pull(self::SESSION_KEY, ['back' => '/login', 'redirect' => null, 'locale' => null]);

        $googleUser = $this->googleUser($request);
        if ($googleUser === null) {
            return $this->fail($context, 'failed');
        }

        $user = $request->user();
        if ($user !== null) {
            return $this->link($user, $googleUser, $context);
        }

        $user = User::where('google_id', $googleUser->getId())->first();
        if ($user === null) {
            if (! $this->hasVerifiedEmail($googleUser)) {
                return $this->fail($context, 'unverified_email');
            }

            $user = User::where('email', $googleUser->getEmail())->first();
            if ($user !== null && ! $user->hasVerifiedEmail()) {
                return $this->fail($context, 'email_taken');
            }

            $user ??= $this->createUser($googleUser, $context['locale']);
        }
        $this->linkGoogleAccount($user, $googleUser);

        if ($user->isSuspended()) {
            return $this->fail($context, 'suspended');
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect($context['redirect'] ?? IndexedLocales::url('/', IndexedLocales::fromPath($context['back'])));
    }

    /**
     * The Google account the user chose, or null when they cancelled or the answer cannot be trusted.
     */
    private function googleUser(Request $request): ?GoogleUser
    {
        if ($request->has('error')) {
            return null;
        }

        try {
            return Socialite::driver('google')->user();
        } catch (InvalidStateException|GuzzleException) {
            return null;
        }
    }

    /**
     * Links the Google account to the logged-in user, unless it is linked to someone else.
     *
     * @param  array{back: string, redirect: ?string, locale: ?string}  $context
     */
    private function link(User $user, GoogleUser $googleUser, array $context): RedirectResponse
    {
        if (User::where('google_id', $googleUser->getId())->whereKeyNot($user->getKey())->exists()) {
            return $this->fail($context, 'already_linked');
        }

        $this->linkGoogleAccount($user, $googleUser);

        return redirect()->to($context['back'].'?google=linked');
    }

    /**
     * Signs up a visitor with the name and the (verified) address of their Google account, without a password. The
     * name being their pseudo, a number is added to it when someone already has it.
     */
    private function createUser(GoogleUser $googleUser, ?string $locale): User
    {
        $name = Str::limit(trim((string) $googleUser->getName()) ?: Str::before((string) $googleUser->getEmail(), '@'), 240, '');
        $uniqueName = $name;
        for ($number = 2; User::where('name', $uniqueName)->exists(); $number++) {
            $uniqueName = "{$name} {$number}";
        }

        return User::forceCreate([
            'name' => $uniqueName,
            'email' => $googleUser->getEmail(),
            'email_verified_at' => now(),
            'locale' => InterfaceLocale::tryFrom((string) $locale) ?? InterfaceLocale::En,
        ]);
    }

    /**
     * Links the Google account to the user, with its current profile picture (its address changes over time, so it is
     * saved again at each login).
     */
    private function linkGoogleAccount(User $user, GoogleUser $googleUser): void
    {
        $user->forceFill([
            'google_id' => $googleUser->getId(),
            'avatar_url' => $googleUser->getAvatar(),
        ])->save();
    }

    private function hasVerifiedEmail(GoogleUser $googleUser): bool
    {
        return filled($googleUser->getEmail()) && ($googleUser->getRaw()['email_verified'] ?? false) === true;
    }

    /**
     * @param  array{back: string, redirect: ?string, locale: ?string}  $context
     */
    private function fail(array $context, string $error): RedirectResponse
    {
        return redirect()->to($context['back'].'?google_error='.$error);
    }

    /**
     * The path if it stays on the site (to avoid open redirects).
     */
    private function internalPath(mixed $path): ?string
    {
        if (! is_string($path) || ! str_starts_with($path, '/') || str_starts_with($path, '//') || str_starts_with($path, '/\\')) {
            return null;
        }

        return $path;
    }
}
