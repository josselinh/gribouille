<?php

namespace App\Http\Requests\Concerns;

use App\Enums\GameLocation;
use App\Enums\WordSeparator;
use App\Models\Game;
use Illuminate\Validation\Rule;

/**
 * Where a game is played (a place available, see GameLocation), the link of its room, optional, and how its words are
 * exported, chosen when it is planned and edited until it starts. Common to every place: leaving out the words scored
 * at or below a threshold, removing duplicates, shuffling, drawing a number of words at random and limiting the
 * characters of the list. On Skribbl.io, the words are separated by commas and the limit of characters is required,
 * within its own; elsewhere, the organizer picks the separator.
 */
trait ValidatesGamePlace
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function placeRules(): array
    {
        return [
            'location' => ['required', Rule::enum(GameLocation::class)->only(GameLocation::available())],
            'room_url' => ['nullable', ...($this->location()?->roomUrlRules() ?? ['string'])],
            'word_separator' => [Rule::requiredIf($this->location() === GameLocation::Other), Rule::enum(WordSeparator::class)],
            'max_characters' => $this->location() === GameLocation::Skribbl
                ? ['required', 'integer', 'min:1', 'max:'.Game::SKRIBBL_MAX_CHARACTERS]
                : ['nullable', 'integer', 'min:1', 'max:'.Game::MAX_CHARACTERS],
            'draw_count' => ['nullable', 'integer', 'min:1', 'max:'.Game::MAX_DRAW_COUNT],
            'score_threshold' => ['nullable', 'integer', 'min:-'.Game::MAX_SCORE_THRESHOLD_DISTANCE, 'max:'.Game::MAX_SCORE_THRESHOLD],
            'removes_duplicates' => ['required', 'boolean'],
            'shuffles_words' => ['required', 'boolean'],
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
            'room_url' => __('fields.skribbl_url'),
            'word_separator' => __('fields.word_separator'),
            'max_characters' => __('fields.max_characters'),
            'draw_count' => __('fields.draw_count'),
            'score_threshold' => __('fields.score_threshold'),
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
    }

    /**
     * The place of the game, the link of its room and its export settings: on Skribbl.io, always commas.
     *
     * @return array<string, mixed>
     */
    public function placeAttributes(): array
    {
        $location = $this->location();
        $optionalNumber = fn (string $key): ?int => $this->validated($key) === null ? null : (int) $this->validated($key);

        return [
            'location' => $location,
            'room_url' => $this->validated('room_url'),
            'word_separator' => $location === GameLocation::Skribbl ? WordSeparator::Comma : WordSeparator::from($this->validated('word_separator')),
            'max_characters' => $optionalNumber('max_characters'),
            'draw_count' => $optionalNumber('draw_count'),
            'score_threshold' => $optionalNumber('score_threshold'),
            'removes_duplicates' => $this->boolean('removes_duplicates'),
            'shuffles_words' => $this->boolean('shuffles_words'),
        ];
    }

    /**
     * The place asked for, if it is one.
     */
    public function location(): ?GameLocation
    {
        return is_string($this->input('location')) ? GameLocation::tryFrom($this->input('location')) : null;
    }
}
