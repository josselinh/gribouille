<?php

namespace App\Http\Resources;

use App\Enums\GameLocation;
use App\Models\Game;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * A game, with the groups its words come from that the current user can see (`word_groups`, when loaded, as
 * `WordGroupResource`: the others are not named to them) and the seats taken (`players_count`). `can` tells the SPA which
 * actions the current user may perform. The names of the users (`organizer`, `players`, only on the detail endpoint)
 * are never given to guests, who are not told either whether they organize the game (`is_organizer`). On the detail endpoint, `registration` holds the current user's reminders (null when they
 * are not registered) and `room_url` the link of the room, given to the organizer as soon as it is published and to the
 * players while the game is on. `location` tells where it is played and `export` how its words are exported; a game played
 * on Gribouille also gives the settings of its room (`room`) and, on the detail endpoint, where its room stands (`play`,
 * null until it opens). `can.edit_rules` tells whether its place and rules still change.
 *
 * @mixin Game
 */
class GameResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ?User $user */
        $user = $request->user();
        $isDetail = $this->relationLoaded('players');
        $registration = $isDetail && $user !== null ? $this->registrationOf($user) : null;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'visibility' => $this->visibility->value,
            'status' => $this->status()->value,
            'language' => $this->language->value,
            'location' => $this->location->value,
            'export' => [
                'word_separator' => $this->word_separator->value,
                'max_characters' => $this->max_characters,
                'draw_count' => $this->draw_count,
                'score_threshold' => $this->score_threshold,
                'removes_duplicates' => $this->removes_duplicates,
                'shuffles_words' => $this->shuffles_words,
            ],
            'room' => $this->when($this->location === GameLocation::Gribouille, fn (): array => $this->only(Game::ROOM_SETTINGS)),
            'scheduled_at' => $this->scheduled_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'duration_minutes' => (int) $this->scheduled_at->diffInMinutes($this->ends_at),
            'timezone' => $this->timezone,
            'capacity' => $this->capacity,
            'players_count' => $this->seatsTaken(),
            'description' => $this->description,
            'word_groups' => $this->whenLoaded('wordGroups', fn (): AnonymousResourceCollection => WordGroupResource::collection($this->wordGroupsVisibleTo($user))),
            'organizer' => $this->when($user !== null, fn (): mixed => $this->whenLoaded('organizer', fn (): array => [
                'id' => $this->organizer->id,
                'name' => $this->organizer->name,
            ])),
            'players' => $this->when($user !== null && $isDetail, fn (): array => $this->players
                ->map(fn (User $player): array => ['id' => $player->id, 'name' => $player->name])
                ->all()),
            'is_organizer' => $this->when($user !== null, fn (): bool => $this->isOrganizedBy($user)),
            'is_registered' => $this->whenHas('is_registered', fn (mixed $isRegistered): bool => (bool) $isRegistered),
            'registration' => $this->when($user !== null && $isDetail, fn (): ?array => $registration === null ? null : [
                'remind_day_before' => $registration->remind_day_before,
                'remind_hour_before' => $registration->remind_hour_before,
            ]),
            'room_url' => $this->when($isDetail, fn (): ?string => $this->showsLinkTo($user, $registration !== null) ? $this->room_url : null),
            'link_opens_at' => $this->linkOpensAt()->toIso8601String(),
            'play' => $this->when($isDetail && $this->location === GameLocation::Gribouille, fn (): ?array => $this->play === null ? null : [
                'status' => $this->play->status->value,
            ]),
            'rescheduled_to_id' => $this->rescheduled_to_id,
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'can' => [
                'register' => Gate::allows('register', $this->resource),
                'update_registration' => Gate::allows('updateRegistration', $this->resource),
                'unregister' => Gate::allows('unregister', $this->resource),
                'publish_link' => Gate::allows('publishLink', $this->resource),
                'cancel' => Gate::allows('cancel', $this->resource),
                'update' => Gate::allows('update', $this->resource),
                'reschedule' => Gate::allows('reschedule', $this->resource),
                'change_visibility' => Gate::allows('changeVisibility', $this->resource),
                'edit_rules' => Gate::allows('update', $this->resource) && ! $this->hasLockedRules(),
                'delete' => Gate::allows('delete', $this->resource),
                'share' => Gate::allows('share', $this->resource),
                'manage_viewers' => Gate::allows('manageViewers', $this->resource),
                'open_play' => Gate::allows('openPlay', $this->resource),
                'play' => Gate::allows('play', $this->resource),
                'watch' => Gate::allows('watch', $this->resource),
                'manage_play' => Gate::allows('managePlay', $this->resource),
            ],
        ];
    }

    /**
     * The organizer sees the link once published; the players while the game is on, unless it is cancelled.
     */
    private function showsLinkTo(?User $user, bool $isRegistered): bool
    {
        if ($user !== null && $this->isOrganizedBy($user)) {
            return true;
        }

        return $isRegistered && $this->isLinkTime() && ! $this->isCancelled();
    }
}
