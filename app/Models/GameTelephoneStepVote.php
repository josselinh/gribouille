<?php

namespace App\Models;

use App\Enums\GameTelephoneVoteValue;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A thumbs-up or thumbs-down vote cast by a player on a revealed Telephone step.
 *
 * @property string $game_telephone_step_id
 * @property string $user_id
 * @property GameTelephoneVoteValue $value
 */
#[Fillable(['game_telephone_step_id', 'user_id', 'value'])]
class GameTelephoneStepVote extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => GameTelephoneVoteValue::class,
        ];
    }

    /**
     * @return BelongsTo<GameTelephoneStep, $this>
     */
    public function step(): BelongsTo
    {
        return $this->belongsTo(GameTelephoneStep::class, 'game_telephone_step_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
