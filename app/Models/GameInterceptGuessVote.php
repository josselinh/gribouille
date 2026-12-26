<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A guesser's vote selecting which proposed guess to submit for validation.
 *
 * @property string $guess_id
 * @property string $voter_id
 */
#[Fillable(['guess_id', 'voter_id'])]
class GameInterceptGuessVote extends Model
{
    public $incrementing = false;

    protected $primaryKey = null;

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
