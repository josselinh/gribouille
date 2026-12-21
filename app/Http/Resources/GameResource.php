<?php

namespace App\Http\Resources;

use App\Enums\GameGuessingTurnEndReason;
use App\Enums\GameLocation;
use App\Enums\GameMode;
use App\Models\Game;
use App\Models\GameGuessingTurn;
use App\Models\GameImpostorRound;
use App\Models\GamePlay;
use App\Models\GameTelephoneChain;
use App\Models\GameTelephoneRound;
use App\Models\GameTelephoneStep;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * A game, with the groups its words come from that the current user can see (`word_groups`, when loaded, as
 * `WordGroupResource`: the others are not named to them) and the seats taken (`players_count`). `can` tells the SPA which
 * actions the current user may perform. The names of the users (`organizer`, `players`, only on the detail endpoint)
 * are never given to guests, who are not told either whether they organize the game (`is_organizer`). On the detail endpoint, `registration` holds the current user's reminder (null when they
 * are not registered) and `room_url` the link of the room, given to the organizer as soon as it is published and to the
 * players while the game is on. `location` tells where it is played and `export` how its words are exported; a game played
 * on Gribouille also gives the settings of its room (`room`) and, on the detail endpoint, where its room stands (`play`,
 * null until it opens), with its results (`results`, ranking and gallery anonymized for guests) once over and played.
 * `can.edit_rules` tells whether its place and rules still change. `ends_at` is its estimated end,
 * `ended_at` when its organizer (or its room) ended it.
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
                'score_threshold' => $this->score_threshold,
                'removes_duplicates' => $this->removes_duplicates,
                'shuffles_words' => $this->shuffles_words,
            ],
            'room' => $this->when($this->location === GameLocation::Gribouille, fn (): array => [
                ...$this->only(Game::ROOM_SETTINGS),
                'mode' => $this->mode->value,
            ]),
            'scheduled_at' => $this->scheduled_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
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
                ->map(fn (User $player): array => ['id' => $player->id, 'name' => $player->name, 'avatar_url' => $player->avatar_url])
                ->all()),
            'is_organizer' => $this->when($user !== null, fn (): bool => $this->isOrganizedBy($user)),
            'is_registered' => $this->whenHas('is_registered', fn (mixed $isRegistered): bool => (bool) $isRegistered),
            'registration' => $this->when($user !== null && $isDetail, fn (): ?array => $registration === null ? null : ['reminder' => $registration->reminder?->value]),
            'room_url' => $this->when($isDetail, fn (): ?string => $this->showsLinkTo($user, $registration !== null) ? $this->room_url : null),
            'link_opens_at' => $this->linkOpensAt()->toIso8601String(),
            'room_opens_at' => $this->when($this->location === GameLocation::Gribouille, fn (): string => $this->scheduled_at->copy()->subMinutes(GamePlay::OPENS_MINUTES_BEFORE)->toIso8601String()),
            'play' => $this->when($isDetail && $this->location === GameLocation::Gribouille, fn (): ?array => $this->play === null ? null : [
                'status' => $this->play->status->value,
                'results' => $this->playResults($user),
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
                'end' => Gate::allows('end', $this->resource),
                'update' => Gate::allows('update', $this->resource),
                'reschedule' => Gate::allows('reschedule', $this->resource),
                'change_visibility' => Gate::allows('changeVisibility', $this->resource),
                'edit_rules' => Gate::allows('update', $this->resource) && ! $this->hasLockedRules(),
                'delete' => Gate::allows('delete', $this->resource),
                'share' => Gate::allows('share', $this->resource),
                'manage_viewers' => Gate::allows('manageViewers', $this->resource),
                'play' => Gate::allows('play', $this->resource),
                'watch' => Gate::allows('watch', $this->resource),
                'manage_play' => Gate::allows('managePlay', $this->resource),
            ],
        ];
    }

    /**
     * The ranking and gallery of an ended play that was launched, or null when there are no results to show.
     * Guests never receive user ids or names: each player is named after their place in the order of the turns.
     *
     * @return ?array{mode: string, participants: list<array<string, mixed>>, gallery: list<array<string, mixed>>, telephone_rounds: list<array<string, mixed>>, impostor_rounds: list<array<string, mixed>>}
     */
    private function playResults(?User $user): ?array
    {
        $play = $this->play;
        if ($play === null || ! $play->isEnded() || $play->started_at === null) {
            return null;
        }

        $isForGuest = $user === null;
        $participants = $play->participants()->orderByPivot('turn_order')->get();
        $turnOrders = $isForGuest
            ? $participants->mapWithKeys(fn (User $participant): array => [$participant->id => $participant->participation->turn_order])
            : null;

        $serializeUser = fn (?User $person): ?array => match (true) {
            $person === null => null,
            $isForGuest => isset($turnOrders[$person->id]) ? $this->anonymousPlayer($turnOrders[$person->id]) : null,
            default => ['id' => $person->id, 'name' => $person->name, 'avatar_url' => $person->avatar_url],
        };

        $serializedParticipants = $participants
            ->map(fn (User $participant): array => [
                ...($isForGuest ? $this->anonymousPlayer($participant->participation->turn_order) : ['id' => $participant->id, 'name' => $participant->name, 'avatar_url' => $participant->avatar_url]),
                'score' => $participant->participation->score,
                'turn_order' => $participant->participation->turn_order,
                'is_organizer' => $this->isOrganizedBy($participant),
                'is_excluded' => $participant->participation->excluded_at !== null,
            ])
            ->all();

        if ($play->mode === GameMode::Telephone) {
            $telephoneRounds = $play->telephoneRounds()
                ->with(['chains.owner', 'chains.steps.author'])
                ->orderBy('number')
                ->get()
                ->map(fn (GameTelephoneRound $round): array => [
                    'id' => $round->id,
                    'number' => $round->number,
                    'chains' => $round->chains->map(fn (GameTelephoneChain $chain): array => [
                        'id' => $chain->id,
                        'position' => $chain->position,
                        'owner' => $serializeUser($chain->owner),
                        'word' => $chain->word,
                        'word_group_name' => $play->shows_word_group ? $chain->word_group_name : null,
                        'steps' => $chain->steps->map(fn (GameTelephoneStep $step): array => [
                            'id' => $step->id,
                            'step_number' => $step->step_number,
                            'kind' => $step->kind->value,
                            'author' => $serializeUser($step->author),
                            'description' => $step->description,
                            'has_drawing' => $step->drawing_path !== null && ! $step->is_hidden,
                        ])->all(),
                    ])->all(),
                ])
                ->all();

            if ($participants->isEmpty() && $telephoneRounds === []) {
                return null;
            }

            return [
                'mode' => $play->mode->value,
                'participants' => $serializedParticipants,
                'gallery' => [],
                'telephone_rounds' => $telephoneRounds,
                'impostor_rounds' => [],
            ];
        }

        if ($play->mode === GameMode::Impostor) {
            $impostorRounds = $play->impostorRounds()
                ->with('impostor')
                ->orderBy('number')
                ->get()
                ->map(fn (GameImpostorRound $round): array => [
                    'id' => $round->id,
                    'number' => $round->number,
                    'word' => $round->word,
                    'word_group_name' => $play->shows_word_group ? $round->word_group_name : null,
                    'impostor' => $serializeUser($round->impostor),
                    'impostor_guess' => $round->impostor_guess,
                    'outcome' => $round->outcome?->value,
                    'has_drawing' => $round->drawing_path !== null && ! $round->is_hidden,
                ])
                ->all();

            if ($participants->isEmpty() && $impostorRounds === []) {
                return null;
            }

            return [
                'mode' => $play->mode->value,
                'participants' => $serializedParticipants,
                'gallery' => [],
                'telephone_rounds' => [],
                'impostor_rounds' => $impostorRounds,
            ];
        }

        $gallery = $play->turns()
            ->with('drawer')
            ->whereNotNull('word')
            ->where(function (Builder $query): void {
                $query->where('end_reason', '!=', GameGuessingTurnEndReason::Reported)
                    ->orWhereNotNull('drawing_path');
            })
            ->orderBy('number')
            ->get()
            ->map(fn (GameGuessingTurn $turn): array => [
                'id' => $turn->id,
                'number' => $turn->number,
                'word' => $turn->word,
                'drawer' => $serializeUser($turn->drawer),
                'has_drawing' => $turn->drawing_path !== null,
            ])
            ->all();

        if ($participants->isEmpty() && $gallery === []) {
            return null;
        }

        return [
            'mode' => $play->mode->value,
            'participants' => $serializedParticipants,
            'gallery' => $gallery,
            'telephone_rounds' => [],
            'impostor_rounds' => [],
        ];
    }

    /**
     * A player as a guest sees them.
     *
     * @return array{id: string, name: string}
     */
    private function anonymousPlayer(int $turnOrder): array
    {
        return ['id' => (string) $turnOrder, 'name' => __('games.play.anonymous_player', ['number' => $turnOrder])];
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
