<?php

namespace App\Http\Requests;

use App\Models\Game;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Exporting the words of the groups of a prepared game (`ids[]`, at most as many as a game takes), guests included:
 * each group is then checked against what the user can see.
 */
class ExportWordGroupsRequest extends FormRequest
{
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
            'ids' => ['required', 'array', 'min:1', 'max:'.Game::MAX_WORD_GROUPS],
            'ids.*' => ['required', 'uuid'],
        ];
    }

    /**
     * @return list<string>
     */
    public function wordGroupIds(): array
    {
        return array_values(array_unique($this->validated('ids')));
    }
}
