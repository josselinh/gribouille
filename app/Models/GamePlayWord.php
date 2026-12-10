<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A word the play of a room may offer to its drawers, copied with the name of its group when the room opens (see
 * `GamePlay::open()`), so that the words renamed or deleted meanwhile do not change the play; `offered_at` tells when it
 * was last offered. Deleted when the play ends.
 *
 * @property string $name
 * @property ?string $word_group_name
 * @property ?Carbon $offered_at
 * @property string $game_play_id
 */
#[Fillable(['name', 'word_group_name', 'offered_at'])]
class GamePlayWord extends Model
{
    use HasUuids;

    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'offered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<GamePlay, $this>
     */
    public function play(): BelongsTo
    {
        return $this->belongsTo(GamePlay::class, 'game_play_id');
    }
}
