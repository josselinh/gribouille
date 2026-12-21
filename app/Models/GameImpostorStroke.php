<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One continuous stroke drawn by a player during an Impostor round.
 *
 * @property string $game_impostor_round_id
 * @property int $lap
 * @property int $turn_index
 * @property ?string $author_id
 * @property string $color
 * @property int $size
 * @property list<int> $points
 */
#[Fillable(['lap', 'turn_index', 'author_id', 'color', 'size', 'points'])]
class GameImpostorStroke extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lap' => 'integer',
            'turn_index' => 'integer',
            'size' => 'integer',
            'points' => 'array',
        ];
    }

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
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
