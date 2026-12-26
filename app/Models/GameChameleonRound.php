<?php

namespace App\Models;

use App\Enums\GameChameleonOutcome;
use App\Enums\GameChameleonRoundStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A round of a Chameleon play: everyone sees the same word grid, insiders see the secret word,
 * the chameleon bluffs a clue, players vote, and a caught chameleon gets one click-to-guess attempt.
 *
 * @property string $id
 * @property string $game_play_id
 * @property int $number
 * @property GameChameleonRoundStatus $status
 * @property list<array{name: string, word_group_name: ?string}> $grid_words
 * @property int $secret_word_index
 * @property ?string $chameleon_id
 * @property list<string> $player_ids
 * @property int $total_laps
 * @property int $current_lap
 * @property int $current_turn_index
 * @property ?int $chameleon_guess_index
 * @property ?GameChameleonOutcome $outcome
 * @property ?Carbon $phase_started_at
 * @property ?Carbon $phase_ends_at
 * @property ?Carbon $started_at
 * @property ?Carbon $ended_at
 */
#[Fillable([
    'game_play_id',
    'number',
    'status',
    'grid_words',
    'secret_word_index',
    'chameleon_id',
    'player_ids',
    'total_laps',
    'current_lap',
    'current_turn_index',
    'chameleon_guess_index',
    'outcome',
    'phase_started_at',
    'phase_ends_at',
    'started_at',
    'ended_at',
])]
class GameChameleonRound extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => GameChameleonRoundStatus::class,
            'grid_words' => 'array',
            'secret_word_index' => 'integer',
            'player_ids' => 'array',
            'total_laps' => 'integer',
            'current_lap' => 'integer',
            'current_turn_index' => 'integer',
            'chameleon_guess_index' => 'integer',
            'outcome' => GameChameleonOutcome::class,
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
    public function chameleon(): BelongsTo
    {
        return $this->belongsTo(User::class, 'chameleon_id');
    }

    /**
     * @return HasMany<GameChameleonClue, $this>
     */
    public function clues(): HasMany
    {
        return $this->hasMany(GameChameleonClue::class)->orderBy('lap')->orderBy('turn_index');
    }

    /**
     * @return HasMany<GameChameleonVote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(GameChameleonVote::class);
    }

    public function hasPlayer(string $userId): bool
    {
        return in_array($userId, $this->player_ids ?? [], true);
    }

    public function currentSpeakerId(): ?string
    {
        $ids = $this->player_ids ?? [];

        return $ids[$this->current_turn_index] ?? null;
    }

    public function secretWord(): string
    {
        return $this->grid_words[$this->secret_word_index]['name'] ?? '';
    }

    public function secretWordGroupName(): ?string
    {
        return $this->grid_words[$this->secret_word_index]['word_group_name'] ?? null;
    }

    public function isGivingClues(): bool
    {
        return $this->status === GameChameleonRoundStatus::GivingClues;
    }

    public function isVoting(): bool
    {
        return $this->status === GameChameleonRoundStatus::Voting;
    }

    public function isGuessing(): bool
    {
        return $this->status === GameChameleonRoundStatus::Guessing;
    }

    public function isRevealing(): bool
    {
        return $this->status === GameChameleonRoundStatus::Revealing;
    }

    public function isEnded(): bool
    {
        return $this->status === GameChameleonRoundStatus::Ended;
    }
}
