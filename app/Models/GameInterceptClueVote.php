<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A team member's vote selecting a proposed clue in Intercept mode.
 *
 * @property string $game_intercept_clue_id
 * @property string $voter_id
 * @property int $weight
 */
#[Fillable(['game_intercept_clue_id', 'voter_id', 'weight'])]
class GameInterceptClueVote extends Model
{
    public $incrementing = false;

    protected $primaryKey = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weight' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<GameInterceptClue, $this>
     */
    public function clue(): BelongsTo
    {
        return $this->belongsTo(GameInterceptClue::class, 'game_intercept_clue_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voter_id');
    }
}
