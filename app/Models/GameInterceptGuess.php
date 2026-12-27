<?php

namespace App\Models;

use App\Enums\GameInterceptGuessStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A guess proposed by a guesser during an Intercept round.
 *
 * @property string $id
 * @property string $game_intercept_round_id
 * @property int $attempt_number
 * @property ?string $author_id
 * @property string $text
 * @property GameInterceptGuessStatus $status
 */
#[Fillable([
    'game_intercept_round_id',
    'attempt_number',
    'author_id',
    'text',
    'status',
])]
class GameInterceptGuess extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'status' => GameInterceptGuessStatus::class,
        ];
    }

    /**
     * @return BelongsTo<GameInterceptRound, $this>
     */
    public function round(): BelongsTo
    {
        return $this->belongsTo(GameInterceptRound::class, 'game_intercept_round_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return HasMany<GameInterceptGuessVote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(GameInterceptGuessVote::class, 'guess_id');
    }

    /**
     * @return HasMany<GameInterceptGuessValidation, $this>
     */
    public function validations(): HasMany
    {
        return $this->hasMany(GameInterceptGuessValidation::class, 'guess_id');
    }
}
