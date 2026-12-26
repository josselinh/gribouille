<?php

namespace App\Http\Requests;

use App\Models\GamePlay;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Submitting the active spymaster's single-word clue and count (`0..9`) in Codenames.
 */
class SubmitCodenamesClueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('play', $this->route('game')) ?? false;
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'word' => ['required', 'string', 'max:'.GamePlay::CODENAMES_CLUE_MAX_LENGTH],
            'count' => ['required', 'integer', 'min:0', 'max:9'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'word' => __('fields.clue'),
            'count' => __('fields.count'),
        ];
    }
}
