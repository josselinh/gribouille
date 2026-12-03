<?php

namespace App\Http\Requests;

use App\Enums\Locale;
use App\Enums\Visibility;
use App\Models\Game;
use App\Models\WordGroup;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Planning a prepared game: on top of its date (see ScheduleGameRequest), its title, its visibility, its language and
 * the groups its words come from, which the organizer must see and which must be in that language. A private group of
 * another user is reported as not found, without revealing that it exists.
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
            'title' => ['required', 'string', 'max:'.Game::TITLE_MAX_LENGTH],
            'visibility' => ['required', Rule::enum(Visibility::class)],
            'language' => ['required', Rule::enum(Locale::class)],
            'word_group_ids' => ['required', 'array', 'min:1', 'max:'.Game::MAX_WORD_GROUPS],
            'word_group_ids.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'title' => __('fields.title'),
            'visibility' => __('fields.visibility'),
            'language' => __('fields.language'),
            'word_group_ids' => __('fields.word_group_ids'),
        ];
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

    /**
     * The attributes of the game, its dates in UTC.
     *
     * @return array{title: string, visibility: Visibility, scheduled_at: Carbon, ends_at: Carbon, timezone: string, capacity: int, description: ?string}
     */
    public function gameAttributes(): array
    {
        return [
            ...parent::gameAttributes(),
            'title' => trim((string) $this->validated('title')),
            'visibility' => Visibility::from($this->validated('visibility')),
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
