<?php

namespace App\Http\Requests\Concerns;

use App\Enums\GameMode;
use App\Models\Game;
use App\Models\GamePlay;
use Illuminate\Validation\Rule;

/**
 * The rules of a game played on Gribouille: its mode, its mode-specific room settings, and word filtering
 * (`score_threshold`, `removes_duplicates`), chosen when planned and edited until shortly before the start.
 */
trait ValidatesGamePlace
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function placeRules(): array
    {
        $mode = $this->gameMode();
        $isTelephone = $mode === GameMode::Telephone;
        $isImpostor = $mode === GameMode::Impostor;
        $isGuessing = $mode === GameMode::Guessing;

        return [
            'mode' => ['required', Rule::enum(GameMode::class)],
            'score_threshold' => ['nullable', 'integer', 'min:-'.Game::MAX_SCORE_THRESHOLD_DISTANCE, 'max:'.Game::MAX_SCORE_THRESHOLD],
            'removes_duplicates' => ['required', 'boolean'],
            'turn_seconds' => $isImpostor
                ? ['required', 'integer', 'min:'.GamePlay::IMPOSTOR_MIN_TURN_SECONDS, 'max:'.GamePlay::IMPOSTOR_MAX_TURN_SECONDS]
                : ['required', 'integer', 'min:'.GamePlay::MIN_TURN_SECONDS, 'max:'.GamePlay::MAX_TURN_SECONDS],
            'choosing_seconds' => $isGuessing ? ['required', 'integer', Rule::in(GamePlay::CHOOSING_SECONDS)] : ['nullable', 'integer', Rule::in(GamePlay::CHOOSING_SECONDS)],
            'word_choices' => $isGuessing ? ['required', 'integer', 'min:0', 'max:'.GamePlay::MAX_WORD_CHOICES] : ['nullable', 'integer', 'min:0', 'max:'.GamePlay::MAX_WORD_CHOICES],
            'revealed_letters' => $isGuessing ? ['required', 'integer', 'min:0', 'max:'.GamePlay::MAX_REVEALED_LETTERS] : ['nullable', 'integer', 'min:0', 'max:'.GamePlay::MAX_REVEALED_LETTERS],
            'shows_first_letter' => $isGuessing ? ['required', 'boolean'] : ['nullable', 'boolean'],
            'shows_word_group' => ['required', 'boolean'],
            'only_organizer_draws' => $isGuessing ? ['required', 'boolean'] : ['nullable', 'boolean'],
            'description_seconds' => $isTelephone
                ? ['required', 'integer', 'min:'.GamePlay::MIN_DESCRIPTION_SECONDS, 'max:'.GamePlay::MAX_DESCRIPTION_SECONDS]
                : ['nullable', 'integer', 'min:'.GamePlay::MIN_DESCRIPTION_SECONDS, 'max:'.GamePlay::MAX_DESCRIPTION_SECONDS],
            'max_chain_steps' => ['nullable', 'integer', 'min:'.GamePlay::MIN_CHAIN_STEPS, 'max:'.GamePlay::MAX_CHAIN_STEPS],
            'impostor_laps' => $isImpostor
                ? ['required', 'integer', 'min:'.GamePlay::IMPOSTOR_MIN_LAPS, 'max:'.GamePlay::IMPOSTOR_MAX_LAPS]
                : ['nullable', 'integer', 'min:'.GamePlay::IMPOSTOR_MIN_LAPS, 'max:'.GamePlay::IMPOSTOR_MAX_LAPS],
            'voting_seconds' => $isImpostor
                ? ['required', 'integer', 'min:'.GamePlay::IMPOSTOR_MIN_VOTING_SECONDS, 'max:'.GamePlay::IMPOSTOR_MAX_VOTING_SECONDS]
                : ['nullable', 'integer', 'min:'.GamePlay::IMPOSTOR_MIN_VOTING_SECONDS, 'max:'.GamePlay::IMPOSTOR_MAX_VOTING_SECONDS],
            'guessing_seconds' => $isImpostor
                ? ['required', 'integer', 'min:'.GamePlay::IMPOSTOR_MIN_GUESSING_SECONDS, 'max:'.GamePlay::IMPOSTOR_MAX_GUESSING_SECONDS]
                : ['nullable', 'integer', 'min:'.GamePlay::IMPOSTOR_MIN_GUESSING_SECONDS, 'max:'.GamePlay::IMPOSTOR_MAX_GUESSING_SECONDS],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function placeMessages(): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    protected function placeFieldNames(): array
    {
        return [
            'mode' => __('fields.mode'),
            'score_threshold' => __('fields.score_threshold'),
            'turn_seconds' => __('fields.turn_seconds'),
            'choosing_seconds' => __('fields.choosing_seconds'),
            'word_choices' => __('fields.word_choices'),
            'revealed_letters' => __('fields.revealed_letters'),
            'shows_first_letter' => __('fields.shows_first_letter'),
            'shows_word_group' => __('fields.shows_word_group'),
            'only_organizer_draws' => __('fields.only_organizer_draws'),
            'description_seconds' => __('fields.description_seconds'),
            'max_chain_steps' => __('fields.max_chain_steps'),
            'impostor_laps' => __('fields.impostor_laps'),
            'voting_seconds' => __('fields.voting_seconds'),
            'guessing_seconds' => __('fields.guessing_seconds'),
        ];
    }

    /**
     * Defaults missing game mode to Guessing.
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('mode') === null) {
            $this->merge(['mode' => GameMode::Guessing->value]);
        }
    }

    /**
     * Normalized room and word-filtering attributes.
     *
     * @return array<string, mixed>
     */
    public function placeAttributes(): array
    {
        $mode = $this->gameMode();
        $isTelephone = $mode === GameMode::Telephone;
        $isImpostor = $mode === GameMode::Impostor;
        $isGuessing = $mode === GameMode::Guessing;
        $optionalNumber = fn (string $key): ?int => $this->validated($key) === null ? null : (int) $this->validated($key);

        return [
            'mode' => $mode,
            'score_threshold' => $optionalNumber('score_threshold'),
            'removes_duplicates' => $this->boolean('removes_duplicates'),
            'turn_seconds' => (int) $this->validated('turn_seconds'),
            'choosing_seconds' => (int) ($this->validated('choosing_seconds') ?? 15),
            'word_choices' => (int) ($this->validated('word_choices') ?? 3),
            'revealed_letters' => (int) ($this->validated('revealed_letters') ?? 2),
            'shows_first_letter' => $isGuessing && $this->boolean('shows_first_letter'),
            'shows_word_group' => $this->boolean('shows_word_group'),
            'only_organizer_draws' => $isGuessing && $this->boolean('only_organizer_draws'),
            'description_seconds' => $isTelephone ? (int) $this->validated('description_seconds') : 30,
            'max_chain_steps' => $isTelephone ? $optionalNumber('max_chain_steps') : 6,
            'impostor_laps' => $isImpostor ? (int) $this->validated('impostor_laps') : 2,
            'voting_seconds' => $isImpostor ? (int) $this->validated('voting_seconds') : 60,
            'guessing_seconds' => $isImpostor ? (int) $this->validated('guessing_seconds') : 20,
        ];
    }

    /**
     * The game mode asked for, defaulting to guessing.
     */
    public function gameMode(): GameMode
    {
        return (is_string($this->input('mode')) ? GameMode::tryFrom($this->input('mode')) : null) ?? GameMode::Guessing;
    }
}
