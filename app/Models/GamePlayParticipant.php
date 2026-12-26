<?php

namespace App\Models;

use App\Enums\GameTeam;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * A player who entered the room of a game (`game_play_participants`): their points, their place in the order of the
 * turns (in order of arrival), when their device last told the room they were there (connected while recent, see
 * `GamePlay::CONNECTED_SECONDS`; null once they left) and when they were excluded from it, if they were (they keep
 * their points and place in the ranking, but never enter it again).
 *
 * @property int $score
 * @property int $turn_order
 * @property ?GameTeam $team
 * @property ?Carbon $last_seen_at
 * @property ?Carbon $excluded_at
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
            'team' => GameTeam::class,
            'last_seen_at' => 'datetime',
            'excluded_at' => 'datetime',
        ];
    }
}
