<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single-word clue submitted by a player during a Chameleon round.
 *
 * @property string $id
 * @property string $game_chameleon_round_id
 * @property int $lap
 * @property int $turn_index
 * @property ?string $author_id
 * @property string $text
 */
#[Fillable(['game_chameleon_round_id', 'lap', 'turn_index', 'author_id', 'text'])]
class GameChameleonClue extends Model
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
        ];
    }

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
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
