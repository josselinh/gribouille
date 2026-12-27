<?php

namespace App\Models;

use App\Enums\GameInterceptChatScope;
use App\Enums\GameInterceptRoundStatus;
use App\Enums\GameTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A single round of an Intercept play: one team attacks (clue-givers + guessers) while the other defends.
 *
 * @property string $id
 * @property string $game_play_id
 * @property int $number
 * @property int $turn_number
 * @property GameTeam $attacking_team
 * @property GameInterceptRoundStatus $status
 * @property ?string $word
 * @property ?string $word_group_name
 * @property ?list<string> $word_choices
 * @property ?array<string, string> $word_choice_votes
 * @property list<string> $clue_giver_ids
 * @property list<string> $guesser_ids
 * @property list<string> $defender_ids
 * @property ?list<string> $ready_user_ids
 * @property ?Carbon $attacking_clues_locked_at
 * @property ?Carbon $defending_clues_locked_at
 * @property int $revealed_clues_count
 * @property int $attempts_used
 * @property bool $word_found
 * @property bool $clean_sweep
 * @property int $attacking_points
 * @property int $defending_points
 * @property ?Carbon $phase_started_at
 * @property ?Carbon $phase_ends_at
 * @property ?Carbon $started_at
 * @property ?Carbon $ended_at
 */
#[Fillable([
    'game_play_id',
    'number',
    'turn_number',
    'attacking_team',
    'status',
    'word',
    'word_group_name',
    'word_choices',
    'word_choice_votes',
    'clue_giver_ids',
    'guesser_ids',
    'defender_ids',
    'ready_user_ids',
    'attacking_clues_locked_at',
    'defending_clues_locked_at',
    'revealed_clues_count',
    'attempts_used',
    'word_found',
    'clean_sweep',
    'attacking_points',
    'defending_points',
    'phase_started_at',
    'phase_ends_at',
    'started_at',
    'ended_at',
])]
class GameInterceptRound extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'turn_number' => 'integer',
            'attacking_team' => GameTeam::class,
            'status' => GameInterceptRoundStatus::class,
            'word_choices' => 'array',
            'word_choice_votes' => 'array',
            'clue_giver_ids' => 'array',
            'guesser_ids' => 'array',
            'defender_ids' => 'array',
            'ready_user_ids' => 'array',
            'attacking_clues_locked_at' => 'datetime',
            'defending_clues_locked_at' => 'datetime',
            'revealed_clues_count' => 'integer',
            'attempts_used' => 'integer',
            'word_found' => 'boolean',
            'clean_sweep' => 'boolean',
            'attacking_points' => 'integer',
            'defending_points' => 'integer',
            'phase_started_at' => 'datetime',
            'phase_ends_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<GamePlay, $this>
     */
    public function gamePlay(): BelongsTo
    {
        return $this->belongsTo(GamePlay::class, 'game_play_id');
    }

    /**
     * @return HasMany<GameInterceptClue, $this>
     */
    public function clues(): HasMany
    {
        return $this->hasMany(GameInterceptClue::class, 'game_intercept_round_id')->orderBy('created_at');
    }

    /**
     * @return HasMany<GameInterceptMatchProposal, $this>
     */
    public function matchProposals(): HasMany
    {
        return $this->hasMany(GameInterceptMatchProposal::class, 'game_intercept_round_id')->orderBy('created_at');
    }

    /**
     * @return HasMany<GameInterceptGuess, $this>
     */
    public function guesses(): HasMany
    {
        return $this->hasMany(GameInterceptGuess::class, 'game_intercept_round_id')->orderBy('attempt_number')->orderBy('created_at');
    }

    /**
     * @return HasMany<GameInterceptMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(GameInterceptMessage::class, 'game_intercept_round_id')->orderBy('created_at');
    }

    public function defendingTeam(): GameTeam
    {
        return $this->attacking_team->opponent();
    }

    public function isClueGiver(string $userId): bool
    {
        return in_array($userId, $this->clue_giver_ids ?? [], true);
    }

    public function isGuesser(string $userId): bool
    {
        return in_array($userId, $this->guesser_ids ?? [], true);
    }

    public function isDefender(string $userId): bool
    {
        return in_array($userId, $this->defender_ids ?? [], true);
    }

    public function roleFor(string $userId): ?string
    {
        return match (true) {
            $this->isClueGiver($userId) => 'clue_giver',
            $this->isGuesser($userId) => 'guesser',
            $this->isDefender($userId) => 'defender',
            default => null,
        };
    }

    public function chatScopeFor(string $userId): ?GameInterceptChatScope
    {
        return match (true) {
            $this->isClueGiver($userId) => GameInterceptChatScope::AttackingGivers,
            $this->isDefender($userId) => GameInterceptChatScope::Defending,
            $this->isGuesser($userId) => GameInterceptChatScope::Guessers,
            default => null,
        };
    }

    public function isChoosingWord(): bool
    {
        return $this->status === GameInterceptRoundStatus::ChoosingWord;
    }

    public function isWritingClues(): bool
    {
        return $this->status === GameInterceptRoundStatus::WritingClues;
    }

    public function isComparingClues(): bool
    {
        return $this->status === GameInterceptRoundStatus::ComparingClues;
    }

    public function isGuessing(): bool
    {
        return $this->status === GameInterceptRoundStatus::Guessing;
    }

    public function isRoundSummary(): bool
    {
        return $this->status === GameInterceptRoundStatus::RoundSummary;
    }

    public function isEnded(): bool
    {
        return $this->status === GameInterceptRoundStatus::Ended;
    }
}
