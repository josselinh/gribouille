<?php

namespace App\Http\Requests;

use App\Enums\AuthorFilter;
use App\Models\WordGroup;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ListWordsRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('view', $this->wordGroup());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'author' => ['nullable', Rule::enum(AuthorFilter::class)->only($this->user() ? [AuthorFilter::All, AuthorFilter::Me] : [AuthorFilter::All])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->user() ? [] : [
            'author.enum' => __('search.login_required.author'),
        ];
    }

    /**
     * Every word by default; `me` keeps the current user's own (the edit page of a contributor).
     */
    public function author(): AuthorFilter
    {
        return AuthorFilter::tryFrom((string) $this->validated('author')) ?? AuthorFilter::All;
    }

    public function wordGroup(): WordGroup
    {
        return $this->route('word_group');
    }
}
