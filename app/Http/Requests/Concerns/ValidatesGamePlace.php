<?php

namespace App\Http\Requests\Concerns;

use App\Enums\GameInterceptClueRevealMode;
use App\Enums\GameMode;
use App\Models\Game;
use App\Models\GamePlay;
use Illuminate\Validation\Rule;

/**
 * The rules of a game played on Gribouille: its mode, its mode-specific room settings, and word filtering
 * (`score_threshold`), chosen when planned and edited until shortly before the start.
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
        $isIntercept = $mode === GameMode::Intercept;
        $isMimic = $mode === GameMode::Mimic;
        $isSpygrid = $mode === GameMode::Spygrid;
        $isGuessing = $mode === GameMode::Guessing;

        return [
            'mode' => ['required', Rule::enum(GameMode::class)],
            'score_threshold' => ['nullable', 'integer', 'min:-'.Game::MAX_SCORE_THRESHOLD_DISTANCE, 'max:'.Game::MAX_SCORE_THRESHOLD],
            'turn_seconds' => match (true) {
                $isImpostor => ['required', 'integer', 'min:'.GamePlay::IMPOSTOR_MIN_TURN_SECONDS, 'max:'.GamePlay::IMPOSTOR_MAX_TURN_SECONDS],
                $isIntercept, $isMimic, $isSpygrid => ['nullable', 'integer', 'min:'.GamePlay::MIN_TURN_SECONDS, 'max:'.GamePlay::MAX_TURN_SECONDS],
                default => ['required', 'integer', 'min:'.GamePlay::MIN_TURN_SECONDS, 'max:'.GamePlay::MAX_TURN_SECONDS],
            },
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
            'guess_vote_seconds' => ['nullable', 'integer', 'min:'.GamePlay::IMPOSTOR_MIN_GUESS_VOTE_SECONDS, 'max:'.GamePlay::IMPOSTOR_MAX_GUESS_VOTE_SECONDS],
            'intercept_rounds' => $isIntercept
                ? ['required', 'integer', 'min:'.GamePlay::INTERCEPT_MIN_ROUNDS, 'max:'.GamePlay::INTERCEPT_MAX_ROUNDS]
                : ['nullable', 'integer', 'min:'.GamePlay::INTERCEPT_MIN_ROUNDS, 'max:'.GamePlay::INTERCEPT_MAX_ROUNDS],
            'intercept_clues_count' => $isIntercept
                ? ['required', 'integer', 'min:'.GamePlay::INTERCEPT_MIN_CLUES, 'max:'.GamePlay::INTERCEPT_MAX_CLUES]
                : ['nullable', 'integer', 'min:'.GamePlay::INTERCEPT_MIN_CLUES, 'max:'.GamePlay::INTERCEPT_MAX_CLUES],
            'intercept_max_guesses' => $isIntercept
                ? ['required', 'integer', 'min:'.GamePlay::INTERCEPT_MIN_GUESSES, 'max:'.GamePlay::INTERCEPT_MAX_GUESSES]
                : ['nullable', 'integer', 'min:'.GamePlay::INTERCEPT_MIN_GUESSES, 'max:'.GamePlay::INTERCEPT_MAX_GUESSES],
            'intercept_clue_reveal_mode' => $isIntercept
                ? ['required', Rule::enum(GameInterceptClueRevealMode::class)]
                : ['nullable', Rule::enum(GameInterceptClueRevealMode::class)],
            'intercept_guessers_per_team' => $isIntercept
                ? ['required', 'integer', 'min:'.GamePlay::INTERCEPT_MIN_GUESSERS_PER_TEAM, 'max:'.GamePlay::INTERCEPT_MAX_GUESSERS_PER_TEAM]
                : ['nullable', 'integer', 'min:'.GamePlay::INTERCEPT_MIN_GUESSERS_PER_TEAM, 'max:'.GamePlay::INTERCEPT_MAX_GUESSERS_PER_TEAM],
            'intercept_choosing_seconds' => ['nullable', 'integer', Rule::in(GamePlay::INTERCEPT_CHOOSING_SECONDS)],
            'intercept_writing_seconds' => ['nullable', 'integer', Rule::in(GamePlay::INTERCEPT_WRITING_SECONDS)],
            'intercept_comparing_seconds' => ['nullable', 'integer', Rule::in(GamePlay::INTERCEPT_COMPARING_SECONDS)],
            'intercept_guessing_seconds' => ['nullable', 'integer', Rule::in(GamePlay::INTERCEPT_GUESSING_SECONDS)],
            'mimic_grid_size' => $isMimic
                ? ['required', 'integer', Rule::in(GamePlay::MIMIC_GRID_SIZES)]
                : ['nullable', 'integer', Rule::in(GamePlay::MIMIC_GRID_SIZES)],
            'mimic_clue_laps' => $isMimic
                ? ['required', 'integer', 'min:'.GamePlay::MIMIC_MIN_LAPS, 'max:'.GamePlay::MIMIC_MAX_LAPS]
                : ['nullable', 'integer', 'min:'.GamePlay::MIMIC_MIN_LAPS, 'max:'.GamePlay::MIMIC_MAX_LAPS],
            'mimic_clue_seconds' => ['nullable', 'integer', Rule::in(GamePlay::MIMIC_CLUE_SECONDS)],
            'mimic_voting_seconds' => ['nullable', 'integer', Rule::in(GamePlay::MIMIC_VOTING_SECONDS)],
            'mimic_guessing_seconds' => ['nullable', 'integer', Rule::in(GamePlay::MIMIC_GUESSING_SECONDS)],
            'spygrid_grid_size' => $isSpygrid
                ? ['required', 'integer', Rule::in(GamePlay::SPYGRID_GRID_SIZES)]
                : ['nullable', 'integer', Rule::in(GamePlay::SPYGRID_GRID_SIZES)],
            'spygrid_clue_seconds' => ['nullable', 'integer', Rule::in(GamePlay::SPYGRID_CLUE_SECONDS)],
            'spygrid_guessing_seconds' => ['nullable', 'integer', Rule::in(GamePlay::SPYGRID_GUESSING_SECONDS)],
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
            'guess_vote_seconds' => __('fields.guess_vote_seconds'),
            'intercept_rounds' => __('fields.intercept_rounds'),
            'intercept_clues_count' => __('fields.intercept_clues_count'),
            'intercept_max_guesses' => __('fields.intercept_max_guesses'),
            'intercept_clue_reveal_mode' => __('fields.intercept_clue_reveal_mode'),
            'intercept_guessers_per_team' => __('fields.intercept_guessers_per_team'),
            'intercept_choosing_seconds' => __('fields.intercept_choosing_seconds'),
            'intercept_writing_seconds' => __('fields.intercept_writing_seconds'),
            'intercept_comparing_seconds' => __('fields.intercept_comparing_seconds'),
            'intercept_guessing_seconds' => __('fields.intercept_guessing_seconds'),
            'mimic_grid_size' => __('fields.mimic_grid_size'),
            'mimic_clue_laps' => __('fields.mimic_clue_laps'),
            'mimic_clue_seconds' => __('fields.mimic_clue_seconds'),
            'mimic_voting_seconds' => __('fields.mimic_voting_seconds'),
            'mimic_guessing_seconds' => __('fields.mimic_guessing_seconds'),
            'spygrid_grid_size' => __('fields.spygrid_grid_size'),
            'spygrid_clue_seconds' => __('fields.spygrid_clue_seconds'),
            'spygrid_guessing_seconds' => __('fields.spygrid_guessing_seconds'),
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
        $isIntercept = $mode === GameMode::Intercept;
        $isMimic = $mode === GameMode::Mimic;
        $isSpygrid = $mode === GameMode::Spygrid;
        $isGuessing = $mode === GameMode::Guessing;
        $optionalNumber = fn (string $key): ?int => $this->validated($key) === null ? null : (int) $this->validated($key);

        return [
            'mode' => $mode,
            'score_threshold' => $optionalNumber('score_threshold'),
            'turn_seconds' => (int) ($this->validated('turn_seconds') ?? 80),
            'choosing_seconds' => (int) ($this->validated('choosing_seconds') ?? 15),
            'word_choices' => (int) ($this->validated('word_choices') ?? 3),
            'revealed_letters' => (int) ($this->validated('revealed_letters') ?? 0),
            'shows_first_letter' => $isGuessing && $this->boolean('shows_first_letter'),
            'shows_word_group' => $this->boolean('shows_word_group'),
            'only_organizer_draws' => $isGuessing && $this->boolean('only_organizer_draws'),
            'description_seconds' => $isTelephone ? (int) $this->validated('description_seconds') : 30,
            'max_chain_steps' => $isTelephone ? $optionalNumber('max_chain_steps') : 6,
            'impostor_laps' => $isImpostor ? (int) $this->validated('impostor_laps') : 2,
            'voting_seconds' => $isImpostor ? (int) $this->validated('voting_seconds') : 60,
            'guessing_seconds' => $isImpostor ? (int) $this->validated('guessing_seconds') : 20,
            'guess_vote_seconds' => $isImpostor ? (int) ($this->validated('guess_vote_seconds') ?? 30) : 30,
            'intercept_rounds' => $isIntercept ? (int) $this->validated('intercept_rounds') : 3,
            'intercept_clues_count' => $isIntercept ? (int) $this->validated('intercept_clues_count') : 3,
            'intercept_max_guesses' => $isIntercept ? (int) $this->validated('intercept_max_guesses') : 3,
            'intercept_clue_reveal_mode' => $isIntercept
                ? GameInterceptClueRevealMode::from((string) $this->validated('intercept_clue_reveal_mode'))
                : GameInterceptClueRevealMode::OneByOne,
            'intercept_guessers_per_team' => $isIntercept ? (int) $this->validated('intercept_guessers_per_team') : 1,
            'intercept_choosing_seconds' => $isIntercept ? $optionalNumber('intercept_choosing_seconds') : 30,
            'intercept_writing_seconds' => $isIntercept ? $optionalNumber('intercept_writing_seconds') : 120,
            'intercept_comparing_seconds' => $isIntercept ? $optionalNumber('intercept_comparing_seconds') : 60,
            'intercept_guessing_seconds' => $isIntercept ? $optionalNumber('intercept_guessing_seconds') : 60,
            'mimic_grid_size' => $isMimic ? (int) $this->validated('mimic_grid_size') : 16,
            'mimic_clue_laps' => $isMimic ? (int) $this->validated('mimic_clue_laps') : 1,
            'mimic_clue_seconds' => $isMimic ? $optionalNumber('mimic_clue_seconds') : 45,
            'mimic_voting_seconds' => $isMimic ? $optionalNumber('mimic_voting_seconds') : 60,
            'mimic_guessing_seconds' => $isMimic ? $optionalNumber('mimic_guessing_seconds') : 30,
            'spygrid_grid_size' => $isSpygrid ? (int) $this->validated('spygrid_grid_size') : 25,
            'spygrid_clue_seconds' => $isSpygrid ? $optionalNumber('spygrid_clue_seconds') : 90,
            'spygrid_guessing_seconds' => $isSpygrid ? $optionalNumber('spygrid_guessing_seconds') : 120,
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
