<?php

namespace App\Http\Requests;

use App\Enums\GameLocation;
use App\Enums\Locale;
use App\Enums\WordSeparator;
use App\Models\Game;
use App\Models\WordGroup;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Planning a prepared game: on top of its title, visibility and date (see ScheduleGameRequest), its language and the
 * groups its words come from, which the organizer must see and which must be in that language, where it is played (a
 * place available, see GameLocation), the link of its room if already known, and how its words are exported. Common to
 * every place: leaving out the words scored at or below a threshold, removing duplicates, shuffling. On Skribbl.io, the
 * words are separated by commas within its limit of characters; elsewhere, the organizer picks the separator and may
 * limit the characters and draw a number of words. A private group of another user is reported as not found, without
 * revealing that it exists.
 */
class PlanGameRequest extends ScheduleGameRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'language' => ['required', Rule::enum(Locale::class)],
            'word_group_ids' => ['required', 'array', 'min:1', 'max:'.Game::MAX_WORD_GROUPS],
            'word_group_ids.*' => ['required', 'uuid', 'distinct'],
            'location' => ['required', Rule::enum(GameLocation::class)->only(GameLocation::available())],
            'room_url' => ['nullable', ...($this->location()?->roomUrlRules() ?? ['string'])],
            'word_separator' => [Rule::requiredIf($this->location() === GameLocation::Other), Rule::enum(WordSeparator::class)],
            'max_characters' => ['nullable', 'integer', 'min:1', 'max:'.Game::MAX_CHARACTERS],
            'draw_count' => ['nullable', 'integer', 'min:1', 'max:'.Game::MAX_DRAW_COUNT],
            'score_threshold' => ['nullable', 'integer', 'min:-'.Game::MAX_SCORE_THRESHOLD_DISTANCE, 'max:'.Game::MAX_SCORE_THRESHOLD],
            'removes_duplicates' => ['required', 'boolean'],
            'shuffles_words' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $roomUrlMessage = $this->location()?->invalidRoomUrlMessage() ?? '';

        return [
            ...parent::messages(),
            'room_url.regex' => $roomUrlMessage,
            'room_url.url' => $roomUrlMessage,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'language' => __('fields.language'),
            'word_group_ids' => __('fields.word_group_ids'),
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
     * The details of the game (see ScheduleGameRequest), its place, the link of its room and its export settings: on
     * Skribbl.io, commas and its limit of characters, without drawing a number of words.
     *
     * @return array<string, mixed>
     */
    public function gameAttributes(): array
    {
        $location = $this->location();
        $isSkribbl = $location === GameLocation::Skribbl;
        $optionalNumber = fn (string $key): ?int => $this->validated($key) === null ? null : (int) $this->validated($key);

        return [
            ...parent::gameAttributes(),
            'location' => $location,
            'room_url' => $this->validated('room_url'),
            'word_separator' => $isSkribbl ? WordSeparator::Comma : WordSeparator::from($this->validated('word_separator')),
            'max_characters' => $isSkribbl ? Game::SKRIBBL_MAX_CHARACTERS : $optionalNumber('max_characters'),
            'draw_count' => $isSkribbl ? null : $optionalNumber('draw_count'),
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

    /**
     * Every group must exist, be visible to the organizer and be in the game's language.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            ...parent::after(),
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['language', 'word_group_ids', 'word_group_ids.*'])) {
                    return;
                }
                $wordGroups = $this->wordGroups();
                if ($wordGroups->count() !== count($this->input('word_group_ids'))
                    || $wordGroups->contains(fn (WordGroup $wordGroup): bool => ! $wordGroup->isVisibleTo($this->user()))) {
                    $validator->errors()->add('word_group_ids', __('games.validation.word_group_not_found'));

                    return;
                }
                $language = $this->language();
                $wrongLanguage = $wordGroups->first(fn (WordGroup $wordGroup): bool => $wordGroup->language !== $language);
                if ($wrongLanguage !== null) {
                    $validator->errors()->add('word_group_ids', __('games.validation.word_group_wrong_language', [
                        'name' => $wrongLanguage->name,
                        'group_language' => $wrongLanguage->language->label(),
                        'language' => $language->label(),
                    ]));
                }
            },
        ];
    }

    public function language(): Locale
    {
        return Locale::from($this->input('language'));
    }

    /**
     * The groups the words of the game come from.
     *
     * @return EloquentCollection<int, WordGroup>
     */
    public function wordGroups(): EloquentCollection
    {
        return once(fn (): EloquentCollection => WordGroup::query()->whereKey($this->input('word_group_ids'))->get());
    }
}
