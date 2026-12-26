<?php

namespace App\Models;

use App\Enums\GameCodenamesOutcome;
use App\Enums\GameCodenamesRoundStatus;
use App\Enums\GameTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A round of Codenames: two teams race to uncover all of their secret agents using one-word spymaster clues.
 *
 * @property string $id
 * @property string $game_play_id
 * @property int $number
 * @property GameCodenamesRoundStatus $status
 * @property GameTeam $starting_team
 * @property GameTeam $current_team
 * @property ?string $team_a_spymaster_id
 * @property ?string $team_b_spymaster_id
 * @property list<array{word: string, kind: string, revealed: bool, revealed_by_team: ?string}> $cards
 * @property ?string $current_clue_word
 * @property ?int $current_clue_count
 * @property ?int $guesses_remaining
 * @property int $guesses_made_this_turn
 * @property ?list<array{team: string, word: string, count: int, spymaster_id: ?string}> $clue_history
 * @property ?GameTeam $winner_team
 * @property ?GameCodenamesOutcome $outcome
 * @property ?Carbon $phase_started_at
 * @property ?Carbon $phase_ends_at
 * @property ?Carbon $started_at
 * @property ?Carbon $ended_at
 */
#[Fillable([
    'game_play_id',
    'number',
    'status',
    'starting_team',
    'current_team',
    'team_a_spymaster_id',
    'team_b_spymaster_id',
    'cards',
    'current_clue_word',
    'current_clue_count',
    'guesses_remaining',
    'guesses_made_this_turn',
    'clue_history',
    'winner_team',
    'outcome',
    'phase_started_at',
    'phase_ends_at',
    'started_at',
    'ended_at',
])]
class GameCodenamesRound extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => GameCodenamesRoundStatus::class,
            'starting_team' => GameTeam::class,
            'current_team' => GameTeam::class,
            'cards' => 'array',
            'current_clue_count' => 'integer',
            'guesses_remaining' => 'integer',
            'guesses_made_this_turn' => 'integer',
            'clue_history' => 'array',
            'winner_team' => GameTeam::class,
            'outcome' => GameCodenamesOutcome::class,
            'phase_started_at' => 'datetime',
            'phase_ends_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<GamePlay, $this>
     */
    public function play(): BelongsTo
    {
        return $this->belongsTo(GamePlay::class, 'game_play_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function teamASpymaster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'team_a_spymaster_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function teamBSpymaster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'team_b_spymaster_id');
    }

    public function spymasterIdFor(GameTeam $team): ?string
    {
        return $team === GameTeam::A ? $this->team_a_spymaster_id : $this->team_b_spymaster_id;
    }

    public function isSpymaster(string $userId): bool
    {
        return $this->team_a_spymaster_id === $userId || $this->team_b_spymaster_id === $userId;
    }

    public function isGivingClue(): bool
    {
        return $this->status === GameCodenamesRoundStatus::GivingClue;
    }

    public function isGuessing(): bool
    {
        return $this->status === GameCodenamesRoundStatus::Guessing;
    }

    public function isRevealing(): bool
    {
        return $this->status === GameCodenamesRoundStatus::Revealing;
    }

    public function isEnded(): bool
    {
        return $this->status === GameCodenamesRoundStatus::Ended;
    }

    public function remainingCardsFor(GameTeam $team): int
    {
        $kind = $team->value;
        $remaining = 0;
        foreach ($this->cards ?? [] as $card) {
            if (($card['kind'] ?? null) === $kind && ! ($card['revealed'] ?? false)) {
                $remaining++;
            }
        }

        return $remaining;
    }
}
