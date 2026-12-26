<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A non-guesser's unanimity vote accepting or rejecting a submitted guess.
 *
 * @property string $guess_id
 * @property string $voter_id
 * @property bool $accept
 */
#[Fillable(['guess_id', 'voter_id', 'accept'])]
class GameInterceptGuessValidation extends Model
{
    public $incrementing = false;

    protected $primaryKey = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'accept' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<GameInterceptGuess, $this>
     */
    public function guess(): BelongsTo
    {
        return $this->belongsTo(GameInterceptGuess::class, 'guess_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voter_id');
    }
}
