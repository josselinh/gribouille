<?php

namespace App\Http\Resources;

use App\Enums\InterfaceLocale;
use App\Enums\Role;
use App\Enums\Style;
use App\Enums\Theme;
use App\Http\Controllers\Api\ImpersonationController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The current user, with their preferences (only ever sent to themselves).
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{id: string, name: string, email: string, role: string, email_verified_at: ?string, has_password: bool, has_google: bool, avatar_url: ?string, theme: string, style: string, locale: string, email_notifications: array<string, bool>, created_at: ?string, impersonator: ?array{id: string, name: string}}
     */
    public function toArray(Request $request): array
    {
        $impersonator = $request->hasSession() && $request->session()->has(ImpersonationController::SESSION_IMPERSONATOR_ID)
            ? [
                'id' => (string) $request->session()->get(ImpersonationController::SESSION_IMPERSONATOR_ID),
                'name' => (string) $request->session()->get(ImpersonationController::SESSION_IMPERSONATOR_NAME),
            ]
            : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => ($this->role ?? Role::User)->value,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'has_password' => $this->password !== null,
            'has_google' => $this->google_id !== null,
            'avatar_url' => $this->avatar_url,
            'theme' => ($this->theme ?? Theme::System)->value,
            'style' => ($this->style ?? Style::Christmas)->value,
            'locale' => ($this->locale ?? InterfaceLocale::En)->value,
            'email_notifications' => $this->emailNotificationPreferences(),
            'created_at' => $this->created_at?->toIso8601String(),
            'impersonator' => $impersonator,
        ];
    }
}
