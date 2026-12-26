<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A proposed match between an attacking clue and a defending clue during Intercept confrontation.
 *
 * @property string $id
 * @property string $game_intercept_round_id
 * @property string $attacking_clue_id
 * @property string $defending_clue_id
 * @property ?string $proposer_id
 * @property ?bool $is_accepted
 */
#[Fillable([
    'game_intercept_round_id',
    'attacking_clue_id',
    'defending_clue_id',
    'proposer_id',
    'is_accepted',
])]
class GameInterceptMatchProposal extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_accepted' => 'boolean',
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
     * @return BelongsTo<GameInterceptClue, $this>
     */
    public function attackingClue(): BelongsTo
    {
        return $this->belongsTo(GameInterceptClue::class, 'attacking_clue_id');
    }

    /**
     * @return BelongsTo<GameInterceptClue, $this>
     */
    public function defendingClue(): BelongsTo
    {
        return $this->belongsTo(GameInterceptClue::class, 'defending_clue_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposer_id');
    }

    /**
     * @return HasMany<GameInterceptMatchVote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(GameInterceptMatchVote::class, 'proposal_id');
    }
}
