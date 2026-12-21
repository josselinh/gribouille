<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A player's secret vote accusing another player during an Impostor round.
 *
 * @property string $game_impostor_round_id
 * @property string $voter_id
 * @property string $accused_id
 */
#[Fillable(['game_impostor_round_id', 'voter_id', 'accused_id'])]
class GameImpostorVote extends Model
{
    public $incrementing = false;

    protected $primaryKey = null;

    /**
     * @return BelongsTo<GameImpostorRound, $this>
     */
    public function round(): BelongsTo
    {
        return $this->belongsTo(GameImpostorRound::class, 'game_impostor_round_id');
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
