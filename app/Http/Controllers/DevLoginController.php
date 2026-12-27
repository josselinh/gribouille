<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DevLoginController extends Controller
{
    /**
     * Logs in a local user by email and redirects to a relative path for multi-player local testing.
     */
    public function __invoke(Request $request, string $email): RedirectResponse
    {
        abort_unless(app()->isLocal(), 404);

        $user = User::query()->where('email', $email)->firstOrFail();

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        $redirect = (string) $request->query('redirect', '/');
        if (! str_starts_with($redirect, '/') || str_starts_with($redirect, '//')) {
            $redirect = '/';
        }

        return redirect()->to($redirect);
    }
}
