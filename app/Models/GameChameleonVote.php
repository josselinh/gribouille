<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A player's secret vote accusing another player during a Chameleon round.
 *
 * @property string $game_chameleon_round_id
 * @property string $voter_id
 * @property string $accused_id
 */
#[Fillable(['game_chameleon_round_id', 'voter_id', 'accused_id'])]
class GameChameleonVote extends Model
{
    public $incrementing = false;

    protected $primaryKey = null;

    /**
     * @return BelongsTo<GameChameleonRound, $this>
     */
    public function round(): BelongsTo
    {
        return $this->belongsTo(GameChameleonRound::class, 'game_chameleon_round_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voter_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function accused(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accused_id');
    }
}
