<?php

namespace App\Models;

use App\Enums\GameImpostorOutcome;
use App\Enums\GameImpostorRoundStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A round of an Impostor play: everyone takes turns drawing one continuous stroke per lap on a shared canvas while
 * one secret impostor bluffs, then players vote, the caught impostor gets a last-chance guess, and everything is revealed.
 *
 * @property string $game_play_id
 * @property int $number
 * @property GameImpostorRoundStatus $status
 * @property string $word
 * @property ?string $word_group_name
 * @property ?string $impostor_id
 * @property int $total_laps
 * @property int $current_lap
 * @property list<array{user_id: string, color: string}> $players
 * @property int $current_turn_index
 * @property ?Carbon $phase_started_at
 * @property ?Carbon $phase_ends_at
 * @property ?string $impostor_guess
 * @property ?array<string, bool> $impostor_guess_votes
 * @property ?GameImpostorOutcome $outcome
 * @property ?string $drawing_path
 * @property bool $is_hidden
 * @property ?Carbon $started_at
 * @property ?Carbon $ended_at
 */
#[Fillable(['number', 'status', 'word', 'word_group_name', 'impostor_id', 'total_laps', 'current_lap', 'players', 'current_turn_index', 'phase_started_at', 'phase_ends_at', 'impostor_guess', 'impostor_guess_votes', 'outcome', 'drawing_path', 'is_hidden', 'started_at', 'ended_at'])]
class GameImpostorRound extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => GameImpostorRoundStatus::class,
            'total_laps' => 'integer',
            'current_lap' => 'integer',
            'players' => 'array',
            'current_turn_index' => 'integer',
            'phase_started_at' => 'datetime',
            'phase_ends_at' => 'datetime',
            'impostor_guess_votes' => 'array',
            'outcome' => GameImpostorOutcome::class,
            'is_hidden' => 'boolean',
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
    public function impostor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impostor_id');
    }

    /**
     * @return HasMany<GameImpostorStroke, $this>
     */
    public function strokes(): HasMany
    {
        return $this->hasMany(GameImpostorStroke::class)->orderBy('lap')->orderBy('turn_index');
    }

    /**
     * @return HasMany<GameImpostorVote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(GameImpostorVote::class);
    }

    /**
     * @return HasMany<GameDrawingReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(GameDrawingReport::class, 'game_impostor_round_id');
    }

    public function isDrawing(): bool
    {
        return $this->status === GameImpostorRoundStatus::Drawing;
    }

    public function isVoting(): bool
    {
        return $this->status === GameImpostorRoundStatus::Voting;
    }

    public function isGuessing(): bool
    {
        return $this->status === GameImpostorRoundStatus::Guessing;
    }

    public function isRevealing(): bool
    {
        return $this->status === GameImpostorRoundStatus::Revealing;
    }

    public function isEnded(): bool
    {
        return $this->status === GameImpostorRoundStatus::Ended;
    }

    /**
     * @return list<string>
     */
    public function playerIds(): array
    {
        return array_column($this->players ?? [], 'user_id');
    }

    public function hasPlayer(string $userId): bool
    {
        return in_array($userId, $this->playerIds(), true);
    }

    public function colorOf(string $userId): ?string
    {
        foreach ($this->players ?? [] as $entry) {
            if (($entry['user_id'] ?? null) === $userId) {
                return $entry['color'] ?? null;
            }
        }

        return null;
    }

    public function currentDrawerId(): ?string
    {
        return $this->players[$this->current_turn_index]['user_id'] ?? null;
    }
}
