<?php

namespace App\Http\Requests;

use App\Enums\GameInvolvement;
use App\Enums\GamePeriod;
use App\Enums\GameSort;
use App\Enums\GameStatus;
use App\Enums\Locale;
use App\Enums\SortDirection;
use App\Models\GroupCollection;
use App\Models\WordGroup;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Listing the games the current user can see, of one group or collection or of every one (searched by its name), in one
 * or several languages or all: those to come or the past ones (`when`), the games of every item being neither cancelled
 * nor suspended; or, for the Explorer, those in one or several states (`status=ongoing` or
 * `status[]=upcoming&status[]=ongoing`, `GameStatus` values, the cancelled and suspended games being shown to everyone).
 * Logged-in users also keep the games they play without organizing them or organize (`involvement`), or their favorites
 * (`favorites`).
 */
class SearchGamesRequest extends FormRequest
{
    public const int DEFAULT_PER_PAGE = 12;

    public const int MAX_PER_PAGE = 24;

    /**
     * Anyone can list games, guests included; the games of a group or collection need to see it (404 otherwise).
     */
    public function authorize(): Response
    {
        $resource = $this->resource();

        return $resource === null ? Response::allow() : Gate::inspect('view', $resource);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:255'],
            'language' => ['nullable', is_array($this->input('language')) ? 'array' : Rule::enum(Locale::class)],
            'language.*' => [Rule::enum(Locale::class)],
            'when' => ['nullable', Rule::enum(GamePeriod::class)],
            'status' => ['nullable', is_array($this->input('status')) ? 'array' : Rule::enum(GameStatus::class)],
            'status.*' => [Rule::enum(GameStatus::class)],
            'favorites' => ['nullable', 'boolean', ...($this->user() ? [] : [Rule::in([false, 0, '0', 'false'])])],
            'involvement' => ['nullable', $this->user() ? Rule::enum(GameInvolvement::class) : Rule::enum(GameInvolvement::class)->only(GameInvolvement::All)],
            'sort' => ['nullable', Rule::enum(GameSort::class)],
            'direction' => ['nullable', Rule::enum(SortDirection::class)],
            'word_group_id' => ['nullable', 'uuid'],
            'group_collection_id' => ['nullable', 'uuid', 'prohibits:word_group_id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ];
    }

    /**
     * Guests have no games, favorites or shared items of their own.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->user() ? [] : [
            'involvement.enum' => __('search.login_required.show'),
            'favorites.in' => __('search.login_required.show'),
        ];
    }

    public function search(): ?string
    {
        return $this->validated('q');
    }

    public function language(): ?Locale
    {
        return Locale::tryFrom(is_string($this->validated('language')) ? $this->validated('language') : '');
    }

    /**
     * Languages of the content searched, one (`language=fr`) or several (`language[]=fr&language[]=en`); every language
     * when none is given.
     *
     * @return list<Locale>
     */
    public function languages(): array
    {
        $languages = $this->validated('language');

        return array_values(array_unique(array_map(
            fn (string $language): Locale => Locale::from($language),
            is_array($languages) ? $languages : array_filter([$languages]),
        ), SORT_REGULAR));
    }

    /**
     * The games to come or the past ones; with a `status`, the past ones only when the past games alone are kept (which
     * sorts them the most recent first by default).
     */
    public function period(): GamePeriod
    {
        if ($this->filtersByStatus()) {
            return $this->statuses() === [GameStatus::Past] ? GamePeriod::Past : GamePeriod::Upcoming;
        }

        return GamePeriod::tryFrom((string) $this->validated('when')) ?? GamePeriod::Upcoming;
    }

    /**
     * Whether the Explorer's section filters by state (`status` given), instead of by `when` and `show`.
     */
    public function filtersByStatus(): bool
    {
        return $this->statuses() !== [];
    }

    /**
     * The states kept, one (`status=ongoing`) or several (`status[]=upcoming&status[]=ongoing`).
     *
     * @return list<GameStatus>
     */
    public function statuses(): array
    {
        $statuses = $this->validated('status');

        return array_values(array_unique(array_map(
            fn (string $status): GameStatus => GameStatus::from($status),
            is_array($statuses) ? $statuses : array_filter([$statuses]),
        ), SORT_REGULAR));
    }

    /**
     * Whether only the user's favorite games are kept.
     */
    public function onlyFavorites(): bool
    {
        return $this->boolean('favorites');
    }

    public function involvement(): GameInvolvement
    {
        return GameInvolvement::tryFrom((string) $this->validated('involvement')) ?? GameInvolvement::All;
    }

    public function sort(): GameSort
    {
        return GameSort::tryFrom((string) $this->validated('sort')) ?? GameSort::Date;
    }

    public function direction(): SortDirection
    {
        return SortDirection::tryFrom((string) $this->validated('direction')) ?? $this->sort()->defaultDirection($this->period());
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? self::DEFAULT_PER_PAGE);
    }

    /**
     * The group or collection whose games are listed, when one is given (404 when it does not exist).
     */
    public function resource(): WordGroup|GroupCollection|null
    {
        return once(function (): WordGroup|GroupCollection|null {
            $wordGroupId = $this->query('word_group_id');
            $groupCollectionId = $this->query('group_collection_id');

            return match (true) {
                is_string($wordGroupId) && $wordGroupId !== '' => WordGroup::query()->findOrFail($wordGroupId),
                is_string($groupCollectionId) && $groupCollectionId !== '' => GroupCollection::query()->findOrFail($groupCollectionId),
                default => null,
            };
        });
    }
}
