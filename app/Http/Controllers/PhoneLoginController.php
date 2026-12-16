<?php

namespace App\Http\Controllers;

use App\Actions\PhoneLogin;
use App\Http\Requests\CompletePhoneLoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * The device side of logging in with a phone (see `PhoneLogin`): the page `/connect` starts a request, shows its code,
 * then asks every few seconds whether it was confirmed, which logs it in. Beside Fortify's `/login`, as a web route,
 * since it opens a session.
 */
class PhoneLoginController extends Controller
{
    public function store(PhoneLogin $phoneLogin): JsonResponse
    {
        $request = $phoneLogin->start();

        return response()->json(['data' => [
            'code' => $request['code'],
            'secret' => $request['secret'],
            'expires_at' => $request['expires_at']->toIso8601String(),
        ]], 201);
    }

    /**
     * Logs the device in once the request is confirmed (`confirmed`), only once; `pending` until then; 404 when it
     * expired.
     */
    public function session(CompletePhoneLoginRequest $request, PhoneLogin $phoneLogin): JsonResponse
    {
        $user = $phoneLogin->complete($request->string('secret')->toString());
        abort_if($user === null, 404);

        if ($user === false) {
            return response()->json(['data' => ['status' => 'pending']]);
        }

        abort_if($user->isSuspended(), 403, __('auth.suspended'));

        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return response()->json(['data' => ['status' => 'confirmed']]);
    }
}
