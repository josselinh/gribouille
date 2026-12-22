<?php

namespace App\Models;

use App\Enums\GameGuessingTurnEndReason;
use App\Enums\GameGuessingTurnStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A turn of a play: its drawer picks the word among those offered (`choices`, ids of `GamePlayWord`), then draws it while
 * the others guess (`guessers`, with the points each one scored), the letters at `revealed_positions` being shown one by
 * one as time goes by (`revealed_count` of them so far). Kept once the play is over, with the drawing sent by the drawer's
 * device (`drawing_path`), for the gallery, unless the players reported it (`reports`, see `GamePlay::report()`).
 *
 * @property int $number
 * @property ?string $drawer_id
 * @property GameGuessingTurnStatus $status
 * @property ?list<string> $choices
 * @property ?string $word
 * @property ?string $word_group_name
 * @property ?list<int> $revealed_positions
 * @property int $revealed_count
 * @property ?int $first_letter_position
 * @property int $drawer_points
 * @property ?Carbon $choosing_ends_at
 * @property ?Carbon $started_at
 * @property ?Carbon $ends_at
 * @property ?Carbon $ended_at
 * @property ?GameGuessingTurnEndReason $end_reason
 * @property ?string $drawing_path
 * @property string $game_play_id
 */
#[Fillable(['number', 'drawer_id', 'status', 'choices', 'word', 'word_group_name', 'revealed_positions', 'revealed_count', 'first_letter_position', 'drawer_points', 'choosing_ends_at', 'started_at', 'ends_at', 'ended_at', 'end_reason', 'drawing_path'])]
class GameGuessingTurn extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => GameGuessingTurnStatus::class,
            'choices' => 'array',
            'revealed_positions' => 'array',
            'revealed_count' => 'integer',
            'first_letter_position' => 'integer',
            'drawer_points' => 'integer',
            'choosing_ends_at' => 'datetime',
            'started_at' => 'datetime',
            'ends_at' => 'datetime',
            'ended_at' => 'datetime',
            'end_reason' => GameGuessingTurnEndReason::class,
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
    public function drawer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'drawer_id');
    }

    /**
     * The players who found the word, with the points they scored (`guess->points`), in the order they found it.
     *
     * @return BelongsToMany<User, $this>
     */
    public function guessers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'game_guessing_turn_guesses', 'game_guessing_turn_id', 'user_id')
            ->as('guess')
            ->withPivot('points')
            ->withTimestamps()
            ->orderByPivot('created_at');
    }

    /**
     * The reports of its drawing by the players (see `GamePlay::report()`).
     *
     * @return HasMany<GameDrawingReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(GameDrawingReport::class, 'game_guessing_turn_id');
    }

    public function isChoosing(): bool
    {
        return $this->status === GameGuessingTurnStatus::Choosing;
    }

    public function isDrawing(): bool
    {
        return $this->status === GameGuessingTurnStatus::Drawing;
    }

    public function isEnded(): bool
    {
        return $this->status === GameGuessingTurnStatus::Ended;
    }

    public function isReported(): bool
    {
        return $this->end_reason === GameGuessingTurnEndReason::Reported;
    }

    public function isDrawnBy(User $user): bool
    {
        return $this->drawer_id === $user->getKey();
    }

    public function wasGuessedBy(User $user): bool
    {
        return $this->guessers->contains($user);
    }

    /**
     * The word as the guessers see it: one entry per character, its letters and digits hidden (null) unless revealed,
     * the others (spaces, hyphens, apostrophes) shown.
     *
     * @return list<?string>
     */
    public function hint(): array
    {
        $revealed = array_slice($this->revealed_positions ?? [], 0, $this->revealed_count);
        if ($this->first_letter_position !== null) {
            $revealed[] = $this->first_letter_position;
        }

        return array_map(
            fn (string $character, int $position): ?string => self::isGuessedCharacter($character) && ! in_array($position, $revealed, true) ? null : $character,
            $characters = mb_str_split((string) $this->word),
            array_keys($characters),
        );
    }

    /**
     * How many letters should be revealed by now: they are spread over the turn, the last one before its end.
     */
    public function dueRevealCount(): int
    {
        $total = count($this->revealed_positions ?? []);
        if (! $this->isDrawing() || $total === 0) {
            return $this->revealed_count;
        }
        $elapsed = $this->started_at->diffInMilliseconds(now());
        $duration = $this->started_at->diffInMilliseconds($this->ends_at);

        return min($total, (int) floor($elapsed * ($total + 1) / $duration));
    }

    /**
     * When each letter is revealed.
     *
     * @return list<Carbon>
     */
    public function revealTimes(): array
    {
        $total = count($this->revealed_positions ?? []);
        $duration = $this->started_at->diffInMilliseconds($this->ends_at);

        return array_map(
            fn (int $index): Carbon => $this->started_at->copy()->addMilliseconds((int) ceil($duration * $index / ($total + 1))),
            $total === 0 ? [] : range(1, $total),
        );
    }

    /**
     * Whether a character is to be guessed (and hidden): letters and digits.
     */
    public static function isGuessedCharacter(string $character): bool
    {
        return preg_match('/^[\p{L}\p{N}]$/u', $character) === 1;
    }
}
