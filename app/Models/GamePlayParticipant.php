<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * A player who entered the room of a game (`game_play_participants`): their points, their place in the order of the
 * turns (in order of arrival) and when their device last told the room they were there (connected while recent, see
 * `GamePlay::CONNECTED_SECONDS`; null once they left).
 *
 * @property int $score
 * @property int $turn_order
 * @property ?Carbon $last_seen_at
 */
class GamePlayParticipant extends Pivot
{
    protected $table = 'game_play_participants';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'turn_order' => 'integer',
            'last_seen_at' => 'datetime',
        ];
    }
}
