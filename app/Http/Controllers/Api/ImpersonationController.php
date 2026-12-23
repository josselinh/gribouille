<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Allows administrators to temporarily sign in as another user and return to their own account.
 */
class ImpersonationController extends Controller
{
    public const string SESSION_IMPERSONATOR_ID = 'impersonator_id';

    public const string SESSION_IMPERSONATOR_NAME = 'impersonator_name';

    /**
     * Starts impersonating the given user.
     */
    public function store(Request $request, User $user): UserResource
    {
        $admin = $request->user();

        if ($request->session()->has(self::SESSION_IMPERSONATOR_ID)) {
            throw ValidationException::withMessages([
                'user' => ['You are already impersonating another user.'],
            ]);
        }

        if ($user->is($admin)) {
            throw ValidationException::withMessages([
                'user' => ['You cannot impersonate your own account.'],
            ]);
        }

        if ($user->isSuspended()) {
            throw ValidationException::withMessages([
                'user' => ['You cannot impersonate a suspended account.'],
            ]);
        }

        // Stored before calling login() so the Login listener skips updating last_login_at.
        $request->session()->put(self::SESSION_IMPERSONATOR_ID, $admin->id);
        $request->session()->put(self::SESSION_IMPERSONATOR_NAME, $admin->name);

        Auth::guard('web')->login($user);

        return new UserResource($user);
    }

    /**
     * Ends the current impersonation and restores the original administrator's session.
     */
    public function destroy(Request $request): UserResource
    {
        $impersonatorId = $request->session()->get(self::SESSION_IMPERSONATOR_ID);

        if (! is_string($impersonatorId) || $impersonatorId === '') {
            abort(404);
        }

        $admin = User::find($impersonatorId);

        if ($admin === null || $admin->role !== Role::Admin || $admin->isSuspended()) {
            $request->session()->forget([self::SESSION_IMPERSONATOR_ID, self::SESSION_IMPERSONATOR_NAME]);
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403);
        }

        // Keep impersonator_id set during login() so the Login listener skips updating last_login_at.
        Auth::guard('web')->login($admin);
        $request->session()->forget([self::SESSION_IMPERSONATOR_ID, self::SESSION_IMPERSONATOR_NAME]);

        return new UserResource($admin);
    }
}
