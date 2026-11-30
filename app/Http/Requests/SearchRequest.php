<?php

namespace App\Http\Requests;

use App\Enums\Locale;
use App\Enums\SearchScope;
use App\Enums\SearchSort;
use App\Enums\SortDirection;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'language' => ['nullable', Rule::enum(Locale::class)],
            'show' => ['nullable', $this->user() ? Rule::enum(SearchScope::class) : Rule::enum(SearchScope::class)->only(SearchScope::All)],
            'sort' => ['nullable', Rule::enum(SearchSort::class)->only($this->requestedScope()->sorts())],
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
        return Locale::tryFrom((string) $this->validated('language'));
    }

    public function scope(): SearchScope
    {
        return SearchScope::tryFrom((string) $this->validated('show')) ?? SearchScope::All;
    }

    /**
     * The scope's default sort when none is given.
     */
    public function sort(): SearchSort
    {
        return SearchSort::tryFrom((string) $this->validated('sort')) ?? $this->scope()->defaultSort();
    }

    public function direction(): SortDirection
    {
        return SortDirection::tryFrom((string) $this->validated('direction')) ?? $this->sort()->defaultDirection();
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
