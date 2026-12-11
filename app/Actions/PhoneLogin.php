<?php

namespace App\Actions;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Logging in a device (a TV, a computer) with a phone where the user is logged in. The device starts a request and
 * shows its code, as a QR code and as text; the user confirms it on their phone; the device, which kept the request's
 * secret, then gets a session. Knowing the code is not enough to get the session: only the secret, which never leaves
 * the device, collects it, once.
 *
 * Requests live in the cache: the request under its secret, and its code pointing to the secret until confirmed.
 */
class PhoneLogin
{
    /**
     * How long a request waits for its confirmation.
     */
    public const int EXPIRES_MINUTES = 10;

    /**
     * Length of the code, read on a screen and possibly typed on a phone.
     */
    public const int CODE_LENGTH = 6;

    /**
     * Characters of the codes: neither 0, O, 1, I nor L, which are mistaken for each other.
     */
    private const string CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /**
     * Starts a request for a device.
     *
     * @return array{code: string, secret: string, expires_at: CarbonImmutable}
     */
    public function start(): array
    {
        $expiresAt = CarbonImmutable::now()->addMinutes(self::EXPIRES_MINUTES);
        $secret = Str::random(64);
        do {
            $code = $this->randomCode();
        } while (! Cache::add($this->codeKey($code), $secret, $expiresAt));

        Cache::put($this->requestKey($secret), ['user_id' => null, 'expires_at' => $expiresAt->getTimestamp()], $expiresAt);

        return ['code' => $code, 'secret' => $secret, 'expires_at' => $expiresAt];
    }

    /**
     * When the request of this code expires, or null when there is none waiting for its confirmation.
     */
    public function pendingUntil(string $code): ?CarbonImmutable
    {
        $secret = Cache::get($this->codeKey(self::normalize($code)));
        $request = is_string($secret) ? Cache::get($this->requestKey($secret)) : null;

        return is_array($request) ? CarbonImmutable::createFromTimestamp($request['expires_at']) : null;
    }

    /**
     * Confirms the request of this code for the user; false when there is none waiting for its confirmation. The code
     * is then forgotten, so that it confirms a single request.
     */
    public function confirm(string $code, User $user): bool
    {
        $secret = Cache::pull($this->codeKey(self::normalize($code)));
        $request = is_string($secret) ? Cache::get($this->requestKey($secret)) : null;
        if (! is_array($request)) {
            return false;
        }

        Cache::put(
            $this->requestKey($secret),
            ['user_id' => $user->getKey(), 'expires_at' => $request['expires_at']],
            CarbonImmutable::createFromTimestamp($request['expires_at']),
        );

        return true;
    }

    /**
     * The user who confirmed the request of this secret, the request being then over; false while it waits for its
     * confirmation; null when there is none (unknown, expired or already used, or the user was deleted).
     */
    public function complete(string $secret): User|false|null
    {
        $request = Cache::get($this->requestKey($secret));
        if (! is_array($request)) {
            return null;
        }
        if ($request['user_id'] === null) {
            return false;
        }

        // Pulled, so that two calls at the same time do not both log in.
        if (Cache::pull($this->requestKey($secret)) === null) {
            return null;
        }

        return User::find($request['user_id']);
    }

    /**
     * The code as typed: in capitals, without spaces nor dashes.
     */
    public static function normalize(string $code): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', Str::upper($code));
    }

    private function randomCode(): string
    {
        $code = '';
        for ($index = 0; $index < self::CODE_LENGTH; $index++) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return $code;
    }

    private function codeKey(string $code): string
    {
        return "phone-login:code:{$code}";
    }

    private function requestKey(string $secret): string
    {
        return "phone-login:request:{$secret}";
    }
}
