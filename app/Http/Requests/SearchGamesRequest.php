<?php

namespace App\Http\Requests;

use App\Enums\GamePeriod;
use App\Enums\GameSort;
use App\Enums\Locale;
use App\Enums\SearchScope;
use App\Enums\SortDirection;
use App\Models\GroupCollection;
use App\Models\WordGroup;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Listing the games the current user can see: those to come or the past ones, of one group or collection or of every
 * one (searched by its name), in one language or all, in one of the Explorer's views (see `GameBuilder::inSearchScope()`).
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
            'language' => ['nullable', Rule::enum(Locale::class)],
            'when' => ['nullable', Rule::enum(GamePeriod::class)],
            'show' => ['nullable', $this->user() ? Rule::enum(SearchScope::class) : Rule::enum(SearchScope::class)->only([SearchScope::All, SearchScope::Others])],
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
            'show.enum' => __('search.login_required.show'),
        ];
    }

    public function search(): ?string
    {
        return $this->validated('q');
    }

    public function language(): ?Locale
    {
        return Locale::tryFrom((string) $this->validated('language'));
    }

    public function period(): GamePeriod
    {
        return GamePeriod::tryFrom((string) $this->validated('when')) ?? GamePeriod::Upcoming;
    }

    public function scope(): SearchScope
    {
        return SearchScope::tryFrom((string) $this->validated('show')) ?? SearchScope::All;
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
