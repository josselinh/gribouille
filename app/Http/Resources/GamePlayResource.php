<?php

namespace App\Http\Resources;

use App\Enums\GameTurnEndReason;
use App\Models\GamePlay;
use App\Models\GameTurn;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The state of the room of a game and of its play, as a player sees it: its settings, its players (their points, place
 * in the order of the turns, and whether they are connected) and its current turn. The word of a turn being played is
 * only given to its drawer and to the players who found it (`turn.word`), the words offered to the drawer only to them
 * (`choices`); the others get its letters revealed so far (`turn.hint`, a hidden letter being null), and the name of its
 * group when the room shows it. `messages` holds the last messages of the chat. Each player tells whether they were
 * excluded and how many votes would exclude them, out of how many needed (`exclusion_votes`, `exclusion_votes_needed`),
 * the user the players they vote to exclude (`my_exclusion_votes`) and whether they reported the drawing of the turn
 * (`turn.reported_by_me`). Once the play is over, `gallery` lists its turns with their word and whether their drawing
 * was kept, without the turns cancelled by reports. `paused_at` tells when the organizer paused the play (null while it
 * goes on), the time of its turn standing still since, and `frozen_at` when a player froze its time (in development).
 * `server_time` lets the devices count the time left.
 *
 * `spectators` lists the spectators watching the room (never its players), for everyone.
 *
 * Guests only see a play once it is over (see `GamePolicy::viewPlay()`), and are never given the users: each player is
 * named after their place in the order of the turns, which also stands for their id, and there is no `turn`.
 *
 * `forRoom()` gives what anyone in the room may know, broadcast to all of them. `forSpectator()` gives a spectator
 * what a player who did not find the word sees, even when they play it on another screen, with the last comments of
 * the spectators among the messages.
 *
 * @mixin GamePlay
 */
class GamePlayResource extends JsonResource
{
    private bool $isForRoom = false;

    private bool $isForSpectator = false;

    /**
     * The state broadcast to the room: nothing only some players may know.
     *
     * @return array<string, mixed>
     */
    public static function forRoom(GamePlay $gamePlay): array
    {
        $resource = new self($gamePlay);
        $resource->isForRoom = true;

        return $resource->resolve();
    }

    /**
     * The state of the room as a spectator sees it: nothing only some players may know.
     */
    public static function forSpectator(GamePlay $gamePlay): self
    {
        $resource = new self($gamePlay);
        $resource->isForSpectator = true;

        return $resource;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ?User $viewer */
        $viewer = $this->isForRoom || $this->isForSpectator ? null : $request->user();
        $game = $this->game;
        $isForGuest = ! $this->isForRoom && ! $this->isForSpectator && $viewer === null;
        $turn = $isForGuest ? null : $this->currentTurn();
        $connectedIds = $this->connectedParticipants()->modelKeys();
        $exclusionVotes = $this->isEnded() ? [] : $this->exclusionVoteCounts();

        return [
            'id' => $this->id,
            'game_id' => $this->game_id,
            'status' => $this->status->value,
            'settings' => [
                'turn_seconds' => $this->turn_seconds,
                'choosing_seconds' => $this->choosing_seconds,
                'word_choices' => $this->word_choices,
                'revealed_letters' => $this->revealed_letters,
                'shows_first_letter' => $this->shows_first_letter,
                'shows_word_group' => $this->shows_word_group,
            ],
            'launches_at' => $this->launches_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'end_reason' => $this->end_reason?->value,
            'paused_at' => $this->paused_at?->toIso8601String(),
            'frozen_at' => $this->frozen_at?->toIso8601String(),
            'participants' => $this->participants()->orderByPivot('turn_order')->get()
                ->map(fn (User $participant): array => [
                    ...($isForGuest ? $this->anonymousPlayer($participant->participation->turn_order) : ['id' => $participant->id, 'name' => $participant->name]),
                    'score' => $participant->participation->score,
                    'turn_order' => $participant->participation->turn_order,
                    'is_connected' => in_array($participant->id, $connectedIds, true),
                    'is_organizer' => $game->isOrganizedBy($participant),
                    'is_excluded' => $participant->participation->excluded_at !== null,
                    'exclusion_votes' => $exclusionVotes[$participant->id] ?? 0,
                    'exclusion_votes_needed' => $this->exclusionVotesNeeded($participant->id, $connectedIds),
                ])
                ->all(),
            'spectators' => $this->isEnded() ? [] : $this->watchingSpectators()
                ->map(fn (User $spectator): array => ['id' => $spectator->id, 'name' => $spectator->name, 'is_read_only' => $spectator->spectating->is_read_only])
                ->all(),
            'my_exclusion_votes' => $this->when(! $this->isForRoom && $viewer !== null && ! $this->isEnded(), fn (): array => $this->exclusionVotesOf($viewer)),
            'turn' => $turn === null ? null : $this->turnState($turn, $viewer),
            'choices' => $this->when(! $this->isForRoom, fn (): array => $this->choicesFor($turn, $viewer)),
            'messages' => $this->when(! $this->isForRoom && ! $this->isEnded(), fn (): array => $this->recentMessages(withSpectatorComments: $this->isForSpectator)),
            'gallery' => $this->when(! $this->isForRoom && $this->isEnded(), fn (): array => $this->gallery($isForGuest)),
            'server_time' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function turnState(GameTurn $turn, ?User $viewer): array
    {
        $knowsWord = $turn->isEnded() || ($viewer !== null && ($turn->isDrawnBy($viewer) || $turn->wasGuessedBy($viewer)));

        return [
            'id' => $turn->id,
            'number' => $turn->number,
            'status' => $turn->status->value,
            'drawer_id' => $turn->drawer_id,
            'choosing_ends_at' => $turn->choosing_ends_at?->toIso8601String(),
            'started_at' => $turn->started_at?->toIso8601String(),
            'ends_at' => $turn->ends_at?->toIso8601String(),
            'ended_at' => $turn->ended_at?->toIso8601String(),
            'end_reason' => $turn->end_reason?->value,
            'word' => $knowsWord ? $turn->word : null,
            'hint' => $turn->word === null ? null : $turn->hint(),
            'word_group_name' => $this->shows_word_group && $turn->word !== null ? $turn->word_group_name : null,
            'guesses' => $turn->guessers
                ->map(fn (User $guesser): array => ['user_id' => $guesser->id, 'points' => $guesser->guess->points])
                ->all(),
            'drawer_points' => $turn->drawer_points,
            'reported_by_me' => $this->when($viewer !== null, fn (): bool => $turn->reports()->where('reporter_id', $viewer->getKey())->exists()),
        ];
    }

    /**
     * The words offered to the drawer while they choose, with the name of their group when the room shows it.
     *
     * @return list<array{id: string, name: string, word_group_name: ?string}>
     */
    private function choicesFor(?GameTurn $turn, ?User $viewer): array
    {
        if ($turn === null || $viewer === null || ! $turn->isChoosing() || ! $turn->isDrawnBy($viewer)) {
            return [];
        }

        return $this->words()->whereKey($turn->choices ?? [])->orderBy('name')->get()
            ->map(fn ($word): array => [
                'id' => $word->id,
                'name' => $word->name,
                'word_group_name' => $this->shows_word_group ? $word->word_group_name : null,
            ])
            ->all();
    }

    /**
     * The turns whose word was drawn, in order, with their drawer (anonymous for a guest) and whether their drawing was
     * kept.
     *
     * @return list<array<string, mixed>>
     */
    private function gallery(bool $isForGuest): array
    {
        $turnOrders = $isForGuest ? $this->participants()->get()->mapWithKeys(fn (User $participant): array => [
            $participant->id => $participant->participation->turn_order,
        ]) : null;

        return $this->turns()->with('drawer')->whereNotNull('word')->where('end_reason', '!=', GameTurnEndReason::Reported)->orderBy('number')->get()
            ->map(fn (GameTurn $turn): array => [
                'id' => $turn->id,
                'number' => $turn->number,
                'word' => $turn->word,
                'drawer' => match (true) {
                    $turn->drawer === null => null,
                    $isForGuest => $this->anonymousPlayer($turnOrders[$turn->drawer->id]),
                    default => ['id' => $turn->drawer->id, 'name' => $turn->drawer->name],
                },
                'has_drawing' => $turn->drawing_path !== null,
            ])
            ->all();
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
}
