<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Submitting the caught chameleon's click-to-guess index on the word grid.
 */
class SubmitChameleonGuessRequest extends FormRequest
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
            'word_index' => ['required', 'integer', 'min:0', 'max:15'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['word_index' => __('fields.word_index')];
    }
}
