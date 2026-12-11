<?php

namespace App\Http\Controllers\Api;

use App\Actions\PhoneLogin;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The phone side of logging in a device (see `PhoneLogin`): the user, logged in on their phone, checks the code the
 * device shows, then confirms it, which logs the device into their account. 404 when no request waits for this code.
 */
class PhoneLoginConfirmationController extends Controller
{
    public function show(string $code, PhoneLogin $phoneLogin): JsonResponse
    {
        $expiresAt = $phoneLogin->pendingUntil($code);
        abort_if($expiresAt === null, 404);

        return response()->json(['data' => [
            'code' => PhoneLogin::normalize($code),
            'expires_at' => $expiresAt->toIso8601String(),
        ]]);
    }

    public function store(Request $request, string $code, PhoneLogin $phoneLogin): Response
    {
        abort_unless($phoneLogin->confirm($code, $request->user()), 404);

        return response()->noContent();
    }
}
