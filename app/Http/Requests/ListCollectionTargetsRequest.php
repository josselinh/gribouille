<?php

namespace App\Http\Requests;

use App\Models\WordGroup;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;

/**
 * Searching the collections a group can be added to, like the Explorer's search (`q`, `owner`, `favorites`, `sort`,
 * `direction`, `per_page`), in the group's language; or asking for one of them (`group_collection_id`).
 */
class ListCollectionTargetsRequest extends SearchRequest
{
    /**
     * Anyone who can see the group can add it to a collection. A private group the user cannot see answers 404.
     */
    public function authorize(): bool
    {
        Gate::authorize('view', $this->wordGroup());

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
            ...collect(parent::rules())->except(['language', 'language.*', 'show'])->all(),
            'group_collection_id' => ['nullable', 'uuid'],
        ];
    }

    public function wordGroup(): WordGroup
    {
        return $this->route('word_group');
    }
}
