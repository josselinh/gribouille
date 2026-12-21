<?php

namespace App\Http\Requests\Concerns;

use App\Enums\GameLocation;
use App\Enums\GameMode;
use App\Enums\WordSeparator;
use App\Models\Game;
use App\Models\GamePlay;
use Illuminate\Validation\Rule;

/**
 * Where a game is played (see GameLocation), the link of its room, optional, and how its words are exported, chosen
 * when it is planned and edited until it starts or its room opens. Common to every place: leaving out the words scored
 * at or below a threshold, removing duplicates and drawing a number of words at random. On Skribbl.io, the words are
 * separated by commas and the limit of characters is required, within its own; on another site, the organizer picks
 * the separator; both may shuffle the words and limit their characters. On Gribouille, there is no link nor list to
 * export, but the settings of the room (Game::ROOM_SETTINGS).
 */
trait ValidatesGamePlace
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function placeRules(): array
    {
        return [
            'location' => ['required', Rule::enum(GameLocation::class)],
            'room_url' => ['nullable', ...($this->location()?->roomUrlRules() ?? ['string'])],
            'word_separator' => [Rule::requiredIf($this->location() === GameLocation::Other), Rule::enum(WordSeparator::class)],
            'max_characters' => $this->location() === GameLocation::Skribbl
                ? ['required', 'integer', 'min:1', 'max:'.Game::SKRIBBL_MAX_CHARACTERS]
                : ['nullable', 'integer', 'min:1', 'max:'.Game::MAX_CHARACTERS],
            'score_threshold' => ['nullable', 'integer', 'min:-'.Game::MAX_SCORE_THRESHOLD_DISTANCE, 'max:'.Game::MAX_SCORE_THRESHOLD],
            'removes_duplicates' => ['required', 'boolean'],
            'shuffles_words' => ['required', 'boolean'],
            ...($this->location() === GameLocation::Gribouille ? $this->roomRules() : []),
        ];
    }

    /**
     * The settings of a room on Gribouille, within the limits of GamePlay.
     *
     * @return array<string, array<mixed>>
     */
    private function roomRules(): array
    {
        $mode = $this->gameMode();
        $isTelephone = $mode === GameMode::Telephone;
        $isImpostor = $mode === GameMode::Impostor;
        $isGuessing = $mode === GameMode::Guessing;

        return [
            'mode' => ['required', Rule::enum(GameMode::class)],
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
        $roomUrlMessage = $this->location()?->invalidRoomUrlMessage() ?? '';

        return [
            'room_url.regex' => $roomUrlMessage,
            'room_url.url' => $roomUrlMessage,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function placeFieldNames(): array
    {
        return [
            'location' => __('fields.location'),
            'mode' => __('fields.mode'),
            'room_url' => __('fields.skribbl_url'),
            'word_separator' => __('fields.word_separator'),
            'max_characters' => __('fields.max_characters'),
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
     * Spaces around a pasted link are ignored, and an empty one is no link.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('room_url'))) {
            $url = trim($this->input('room_url'));
            $this->merge(['room_url' => $url === '' ? null : $url]);
        }
        if ($this->input('location') === GameLocation::Gribouille->value && $this->input('mode') === null) {
            $this->merge(['mode' => GameMode::Guessing->value]);
        }
    }

    /**
     * The place of the game, the link of its room and its export settings: on Skribbl.io, always commas; on Gribouille,
     * no link nor limit of characters (its room draws the words at random), and the settings of the room.
     *
     * @return array<string, mixed>
     */
    public function placeAttributes(): array
    {
        $location = $this->location();
        $isOnGribouille = $location === GameLocation::Gribouille;
        $mode = $isOnGribouille ? $this->gameMode() : GameMode::Guessing;
        $isTelephone = $isOnGribouille && $mode === GameMode::Telephone;
        $isImpostor = $isOnGribouille && $mode === GameMode::Impostor;
        $isGuessing = $isOnGribouille && $mode === GameMode::Guessing;
        $optionalNumber = fn (string $key): ?int => $this->validated($key) === null ? null : (int) $this->validated($key);

        return [
            'location' => $location,
            'mode' => $mode,
            'room_url' => $isOnGribouille ? null : $this->validated('room_url'),
            'word_separator' => $location === GameLocation::Other ? WordSeparator::from($this->validated('word_separator')) : WordSeparator::Comma,
            'max_characters' => $isOnGribouille ? null : $optionalNumber('max_characters'),
            'score_threshold' => $optionalNumber('score_threshold'),
            'removes_duplicates' => $this->boolean('removes_duplicates'),
            'shuffles_words' => $isOnGribouille || $this->boolean('shuffles_words'),
            'only_organizer_draws' => $isGuessing && $this->boolean('only_organizer_draws'),
            ...($isOnGribouille ? [
                'turn_seconds' => (int) $this->validated('turn_seconds'),
                'choosing_seconds' => (int) ($this->validated('choosing_seconds') ?? 15),
                'word_choices' => (int) ($this->validated('word_choices') ?? 3),
                'revealed_letters' => (int) ($this->validated('revealed_letters') ?? 2),
                'shows_first_letter' => $isGuessing && $this->boolean('shows_first_letter'),
                'shows_word_group' => $this->boolean('shows_word_group'),
                'description_seconds' => $isTelephone ? (int) $this->validated('description_seconds') : 30,
                'max_chain_steps' => $isTelephone ? $optionalNumber('max_chain_steps') : 6,
                'impostor_laps' => $isImpostor ? (int) $this->validated('impostor_laps') : 2,
                'voting_seconds' => $isImpostor ? (int) $this->validated('voting_seconds') : 60,
                'guessing_seconds' => $isImpostor ? (int) $this->validated('guessing_seconds') : 20,
            ] : []),
        ];
    }

    /**
     * The place asked for, if it is one.
     */
    public function location(): ?GameLocation
    {
        return is_string($this->input('location')) ? GameLocation::tryFrom($this->input('location')) : null;
    }

    /**
     * The game mode asked for on Gribouille, defaulting to guessing.
     */
    public function gameMode(): GameMode
    {
        return (is_string($this->input('mode')) ? GameMode::tryFrom($this->input('mode')) : null) ?? GameMode::Guessing;
    }
}
