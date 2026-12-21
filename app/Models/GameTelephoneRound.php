<?php

namespace App\Models;

use App\Enums\GameTelephoneRoundStatus;
use App\Enums\GameTelephoneStepKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

/**
 * A round of a Telephone play: players rotate through each other's chains drawing and describing in parallel
 * (`Playing`), then reveal every chain together (`Revealing`) before the next round or end of the game (`Ended`).
 *
 * @property string $game_play_id
 * @property int $number
 * @property GameTelephoneRoundStatus $status
 * @property int $total_steps
 * @property int $current_step
 * @property list<string> $player_order
 * @property ?Carbon $step_started_at
 * @property ?Carbon $step_ends_at
 * @property int $reveal_chain_index
 * @property int $reveal_step_number
 * @property ?Carbon $reveal_advances_at
 * @property ?Carbon $started_at
 * @property ?Carbon $ended_at
 */
#[Fillable(['number', 'status', 'total_steps', 'current_step', 'player_order', 'step_started_at', 'step_ends_at', 'reveal_chain_index', 'reveal_step_number', 'reveal_advances_at', 'started_at', 'ended_at'])]
class GameTelephoneRound extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => GameTelephoneRoundStatus::class,
            'total_steps' => 'integer',
            'current_step' => 'integer',
            'player_order' => 'array',
            'step_started_at' => 'datetime',
            'step_ends_at' => 'datetime',
            'reveal_chain_index' => 'integer',
            'reveal_step_number' => 'integer',
            'reveal_advances_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<GamePlay, $this>
     */
    public function play(): BelongsTo
    {
        return $this->belongsTo(GamePlay::class, 'game_play_id');
    }

    /**
     * @return HasMany<GameTelephoneChain, $this>
     */
    public function chains(): HasMany
    {
        return $this->hasMany(GameTelephoneChain::class)->orderBy('position');
    }

    /**
     * @return HasManyThrough<GameTelephoneStep, GameTelephoneChain, $this>
     */
    public function steps(): HasManyThrough
    {
        return $this->hasManyThrough(GameTelephoneStep::class, GameTelephoneChain::class);
    }

    public function isPlaying(): bool
    {
        return $this->status === GameTelephoneRoundStatus::Playing;
    }

    public function isRevealing(): bool
    {
        return $this->status === GameTelephoneRoundStatus::Revealing;
    }

    public function isEnded(): bool
    {
        return $this->status === GameTelephoneRoundStatus::Ended;
    }

    public function currentStepKind(): GameTelephoneStepKind
    {
        return self::kindForStep($this->current_step);
    }

    public static function kindForStep(int $stepNumber): GameTelephoneStepKind
    {
        return $stepNumber % 2 === 1 ? GameTelephoneStepKind::Draw : GameTelephoneStepKind::Describe;
    }

    /**
     * Whether the reveal cursor reached the last step of the last chain.
     */
    public function isRevealComplete(?int $chainsCount = null): bool
    {
        $count = $chainsCount ?? $this->chains()->count();
        if ($count === 0) {
            return true;
        }

        return $this->reveal_chain_index >= $count - 1 && $this->reveal_step_number >= $this->total_steps;
    }

    /**
     * Whether the given chain position and step number have already been revealed.
     */
    public function hasRevealed(int $chainPosition, int $stepNumber): bool
    {
        if ($this->isEnded()) {
            return true;
        }
        if (! $this->isRevealing()) {
            return false;
        }

        return $chainPosition < $this->reveal_chain_index
            || ($chainPosition === $this->reveal_chain_index && $stepNumber <= $this->reveal_step_number);
    }
}
