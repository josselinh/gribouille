<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A vote on a clue match proposal during Intercept confrontation.
 *
 * @property string $proposal_id
 * @property string $voter_id
 * @property bool $accept
 */
#[Fillable(['proposal_id', 'voter_id', 'accept'])]
class GameInterceptMatchVote extends Model
{
    public $incrementing = false;

    protected $primaryKey = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'accept' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<GameInterceptMatchProposal, $this>
     */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(GameInterceptMatchProposal::class, 'proposal_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voter_id');
    }
}
