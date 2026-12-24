<?php

namespace App\Http\Requests;

use App\Enums\Locale;
use App\Enums\SearchScope;
use App\Enums\SearchSort;
use App\Enums\SortDirection;
use App\Enums\Visibility;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Searching the groups or collections the current user can see, in one of the Explorer's views (`show`), or, for the
 * Explorer's sections, by whose they are (`owner`: all, others', mine, shared with me) and whether they are among the
 * user's favorites (`favorites`), which combine; the sorts offered follow the favorites, then the owner.
 */
class SearchRequest extends FormRequest
{
    /**
     * Default and maximum number of results per page.
     */
    public const int DEFAULT_PER_PAGE = 12;

    public const int MAX_PER_PAGE = 24;

    /**
     * Anyone can search, guests included; results are limited to what they can see (public items for guests).
     */
    public function authorize(): bool
    {
        return true;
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
            'show' => ['nullable', $this->user() ? Rule::enum(SearchScope::class) : Rule::enum(SearchScope::class)->only(SearchScope::All)],
            'owner' => ['nullable', $this->user()
                ? Rule::enum(SearchScope::class)->only([SearchScope::All, SearchScope::Others, SearchScope::Mine, SearchScope::Shared])
                : Rule::enum(SearchScope::class)->only(SearchScope::All)],
            'favorites' => ['nullable', 'boolean', ...($this->user() ? [] : [Rule::in([false, 0, '0', 'false'])])],
            'visibility' => ['nullable', Rule::enum(Visibility::class)->only(Visibility::Public)],
            'creator' => ['nullable', 'uuid'],
            'sort' => ['nullable', Rule::enum(SearchSort::class)->only($this->requestedSortScope()->sorts())],
            'direction' => ['nullable', Rule::enum(SortDirection::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ];
    }

    /**
     * Guests can only see everything: they have created, favorited and been granted nothing.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->user() ? [] : [
            'show.enum' => __('search.login_required.show'),
            'owner.enum' => __('search.login_required.show'),
            'favorites.in' => __('search.login_required.show'),
        ];
    }

    public function search(): ?string
    {
        return $this->validated('q');
    }

    /**
     * Language of the content searched; every language when none is given.
     */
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

    public function scope(): SearchScope
    {
        return SearchScope::tryFrom((string) $this->validated('show')) ?? SearchScope::All;
    }

    /**
     * Whose items are kept: `owner` when given, otherwise the view (`show`), every item for the favorites.
     */
    public function ownerScope(): SearchScope
    {
        $owner = SearchScope::tryFrom((string) $this->validated('owner'));
        if ($owner !== null) {
            return $owner;
        }

        return $this->scope() === SearchScope::Favorites ? SearchScope::All : $this->scope();
    }

    /**
     * Whether only the user's favorites are kept: `favorites`, or the view of the favorites.
     */
    public function creatorId(): ?string
    {
        return $this->validated('creator');
    }

    public function visibility(): ?Visibility
    {
        return Visibility::tryFrom((string) $this->validated('visibility'));
    }

    public function onlyFavorites(): bool
    {
        return $this->boolean('favorites') || $this->scope() === SearchScope::Favorites;
    }

    /**
     * The list whose sorts are offered: the favorites, otherwise the owner's.
     */
    public function sortScope(): SearchScope
    {
        return $this->onlyFavorites() ? SearchScope::Favorites : $this->ownerScope();
    }

    /**
     * The scope's default sort when none is given.
     */
    public function sort(): SearchSort
    {
        return SearchSort::tryFrom((string) $this->validated('sort')) ?? $this->sortScope()->defaultSort();
    }

    public function direction(): SortDirection
    {
        return SortDirection::tryFrom((string) $this->validated('direction')) ?? $this->sort()->defaultDirection();
    }

    /**
     * The list asked for, before validation, which decides the sorts allowed (see `sortScope()`).
     */
    private function requestedSortScope(): SearchScope
    {
        if ($this->boolean('favorites')) {
            return SearchScope::Favorites;
        }

        return SearchScope::tryFrom((string) $this->query('owner')) ?? $this->requestedScope();
    }

    /**
     * The scope asked for, before validation, which decides the sorts allowed.
     */
    private function requestedScope(): SearchScope
    {
        return SearchScope::tryFrom((string) $this->query('show')) ?? SearchScope::All;
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? self::DEFAULT_PER_PAGE);
    }
}
