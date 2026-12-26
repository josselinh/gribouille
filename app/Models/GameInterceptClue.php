<?php

namespace App\Models;

use App\Enums\GameTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A clue proposed by a team during an Intercept round.
 *
 * @property string $id
 * @property string $game_intercept_round_id
 * @property GameTeam $team
 * @property ?string $author_id
 * @property string $text
 * @property bool $is_selected
 * @property ?int $reveal_order
 * @property bool $is_matched
 */
#[Fillable([
    'game_intercept_round_id',
    'team',
    'author_id',
    'text',
    'is_selected',
    'reveal_order',
    'is_matched',
])]
class GameInterceptClue extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'team' => GameTeam::class,
            'is_selected' => 'boolean',
            'reveal_order' => 'integer',
            'is_matched' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<GameInterceptRound, $this>
     */
    public function round(): BelongsTo
    {
        return $this->belongsTo(GameInterceptRound::class, 'game_intercept_round_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return HasMany<GameInterceptClueVote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(GameInterceptClueVote::class, 'game_intercept_clue_id');
    }
}
