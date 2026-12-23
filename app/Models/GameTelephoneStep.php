<?php

namespace App\Models;

use App\Enums\GameTelephoneStepKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One step (either a drawing or a text description) inside a Telephone chain.
 *
 * @property string $game_telephone_chain_id
 * @property int $step_number
 * @property GameTelephoneStepKind $kind
 * @property ?string $author_id
 * @property ?string $description
 * @property ?string $drawing_path
 * @property bool $is_hidden
 * @property ?Carbon $ready_at
 * @property ?Carbon $votes_scored_at
 */
#[Fillable(['step_number', 'kind', 'author_id', 'description', 'drawing_path', 'is_hidden', 'ready_at', 'votes_scored_at'])]
class GameTelephoneStep extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'step_number' => 'integer',
            'kind' => GameTelephoneStepKind::class,
            'is_hidden' => 'boolean',
            'ready_at' => 'datetime',
            'votes_scored_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<GameTelephoneChain, $this>
     */
    public function chain(): BelongsTo
    {
        return $this->belongsTo(GameTelephoneChain::class, 'game_telephone_chain_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return HasMany<GameDrawingReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(GameDrawingReport::class, 'game_telephone_step_id');
    }

    /**
     * @return HasMany<GameTelephoneStepVote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(GameTelephoneStepVote::class, 'game_telephone_step_id');
    }

    public function isDraw(): bool
    {
        return $this->kind === GameTelephoneStepKind::Draw;
    }

    public function isDescribe(): bool
    {
        return $this->kind === GameTelephoneStepKind::Describe;
    }

    public function isReady(): bool
    {
        return $this->ready_at !== null;
    }

    public function isAuthoredBy(User $user): bool
    {
        return $this->author_id === $user->getKey();
    }

    public function hasContent(): bool
    {
        return $this->isDraw()
            ? $this->drawing_path !== null && ! $this->is_hidden
            : trim((string) $this->description) !== '';
    }
}
