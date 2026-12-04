<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class GoogleAccountController extends Controller
{
    /**
     * Unlinks the current user's Google account, forgetting its profile picture. Kept for a user without a password, who
     * could no longer log in.
     *
     * @throws ValidationException
     */
    public function destroy(Request $request): UserResource
    {
        $user = $request->user();
        if ($user->password === null) {
            throw ValidationException::withMessages(['google' => __('account.google_needs_password')]);
        }

        $user->forceFill(['google_id' => null, 'avatar_url' => null])->save();

        return new UserResource($user);
    }
}
