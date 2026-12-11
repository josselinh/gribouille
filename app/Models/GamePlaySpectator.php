<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * A user watching the room of a game (`game_play_spectators`), registered or not: never a player of its play, nor
 * counted among its players or seats. When their screen last told the room they were there (watching while recent, see
 * `GamePlay::CONNECTED_SECONDS`; null once they left) and when its organizer excluded them, if they did (they never
 * watch it again, but still play it when registered).
 *
 * @property ?Carbon $last_seen_at
 * @property ?Carbon $excluded_at
 * @property bool $is_read_only Watching from `/games/{id}/tv`: they cannot comment.
 */
class GamePlaySpectator extends Pivot
{
    protected $table = 'game_play_spectators';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'excluded_at' => 'datetime',
            'is_read_only' => 'boolean',
        ];
    }
}
