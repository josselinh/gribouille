<?php

namespace App\Http\Resources;

use App\Enums\InterfaceLocale;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A user as seen in the administration interface (never exposes passwords, tokens, or Google IDs).
 *
 * @mixin User
 */
class AdminUserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{id: string, name: string, email: string, role: string, suspended_at: ?string, email_verified_at: ?string, has_password: bool, has_google: bool, locale: string, word_groups_count?: int, group_collections_count?: int, organized_games_count?: int, created_at: ?string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => ($this->role ?? Role::User)->value,
            'suspended_at' => $this->suspended_at?->toIso8601String(),
            'suspension_reason' => $this->suspension_reason,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'has_password' => $this->password !== null,
            'has_google' => $this->google_id !== null,
            'locale' => ($this->locale ?? InterfaceLocale::En)->value,
            'word_groups_count' => $this->whenCounted('wordGroups'),
            'group_collections_count' => $this->whenCounted('groupCollections'),
            'organized_games_count' => $this->whenCounted('organizedGames'),
            'exclusions_count' => (int) ($this->excluded_player_count ?? 0) + (int) ($this->excluded_spectator_count ?? 0),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
