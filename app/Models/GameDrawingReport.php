<?php

namespace App\Models;

use Database\Factories\GameDrawingReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A drawing reported by a player of a room while it was being drawn, with the copy their device sent (`drawing_path`,
 * out of the public folder) and its word. Kept apart from the play for the moderation, which is not built yet: a deleted
 * game, turn or account leaves the report without it.
 *
 * @property ?string $game_id
 * @property ?string $game_guessing_turn_id
 * @property ?string $game_telephone_step_id
 * @property ?string $game_impostor_round_id
 * @property ?string $drawer_id
 * @property ?string $reporter_id
 * @property string $word
 * @property string $drawing_path
 */
#[Fillable(['word', 'drawing_path'])]
class GameDrawingReport extends Model
{
    /** @use HasFactory<GameDrawingReportFactory> */
    use HasFactory, HasUuids;

    /** The disk and folder of the copies of the reported drawings, never pruned with the games. */
    public const string DISK = 'local';

    public const string FOLDER = 'game-drawing-reports';

    /**
     * @return BelongsTo<Game, $this>
     */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /**
     * @return BelongsTo<GameGuessingTurn, $this>
     */
    public function turn(): BelongsTo
    {
        return $this->belongsTo(GameGuessingTurn::class, 'game_guessing_turn_id');
    }

    /**
     * @return BelongsTo<GameTelephoneStep, $this>
     */
    public function telephoneStep(): BelongsTo
    {
        return $this->belongsTo(GameTelephoneStep::class, 'game_telephone_step_id');
    }

    /**
     * @return BelongsTo<GameImpostorRound, $this>
     */
    public function impostorRound(): BelongsTo
    {
        return $this->belongsTo(GameImpostorRound::class, 'game_impostor_round_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function drawer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'drawer_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'is_approved' => 'boolean',
        ];
    }

    public function isReviewed(): bool
    {
        return $this->reviewed_at !== null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
