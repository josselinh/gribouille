<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A single album (chain) in a Telephone round, starting from a word drawn from the game's word pool.
 *
 * @property string $game_telephone_round_id
 * @property int $position
 * @property ?string $owner_id
 * @property string $word
 * @property ?string $word_group_name
 */
#[Fillable(['position', 'owner_id', 'word', 'word_group_name'])]
class GameTelephoneChain extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<GameTelephoneRound, $this>
     */
    public function round(): BelongsTo
    {
        return $this->belongsTo(GameTelephoneRound::class, 'game_telephone_round_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<GameTelephoneStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(GameTelephoneStep::class)->orderBy('step_number');
    }
}
