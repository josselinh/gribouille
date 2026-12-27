<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A player's secret vote accusing another player during a Mimic round.
 *
 * @property string $game_mimic_round_id
 * @property string $voter_id
 * @property string $accused_id
 */
#[Fillable(['game_mimic_round_id', 'voter_id', 'accused_id'])]
class GameMimicVote extends Model
{
    public $incrementing = false;

    protected $primaryKey = null;

    /**
     * @return BelongsTo<GameMimicRound, $this>
     */
    public function round(): BelongsTo
    {
        return $this->belongsTo(GameMimicRound::class, 'game_mimic_round_id');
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
