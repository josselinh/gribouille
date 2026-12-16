<?php

namespace App\Http\Resources;

use App\Enums\InterfaceLocale;
use App\Enums\Role;
use App\Models\Game;
use App\Models\GameDrawingReport;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Full administration view of a user account, including recent activity and received reports.
 *
 * @mixin User
 */
class AdminUserDetailResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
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
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'counts' => [
                'word_groups' => $this->word_groups_count ?? 0,
                'group_collections' => $this->group_collections_count ?? 0,
                'organized_games' => $this->organized_games_count ?? 0,
                'drawing_reports' => $this->drawing_reports_count ?? 0,
                'exclusions' => (int) ($this->exclusions_count ?? 0),
            ],
            'recent_word_groups' => $this->wordGroups->map(fn (WordGroup $group): array => [
                'id' => $group->id,
                'name' => $group->name,
                'language' => $group->language->value,
                'visibility' => $group->visibility->value,
                'created_at' => $group->created_at?->toIso8601String(),
            ])->all(),
            'recent_group_collections' => $this->groupCollections->map(fn (GroupCollection $collection): array => [
                'id' => $collection->id,
                'name' => $collection->name,
                'language' => $collection->language->value,
                'visibility' => $collection->visibility->value,
                'created_at' => $collection->created_at?->toIso8601String(),
            ])->all(),
            'recent_games' => $this->organizedGames->map(fn (Game $game): array => [
                'id' => $game->id,
                'title' => $game->title,
                'visibility' => $game->visibility->value,
                'scheduled_at' => $game->scheduled_at->toIso8601String(),
                'status' => $game->status()->value,
            ])->all(),
            'recent_reports' => $this->drawingReports->map(fn (GameDrawingReport $report): array => [
                'id' => $report->id,
                'word' => $report->word,
                'reviewed_at' => $report->reviewed_at?->toIso8601String(),
                'created_at' => $report->created_at?->toIso8601String(),
            ])->all(),
            'recent_exclusions' => $this->recent_exclusions ?? [],
        ];
    }
}
