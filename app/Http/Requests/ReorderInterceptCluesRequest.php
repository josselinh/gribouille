<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Setting the attacking team's clue reveal order in Intercept mode.
 */
class ReorderInterceptCluesRequest extends FormRequest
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
            'clue_ids' => ['required', 'array', 'min:1'],
            'clue_ids.*' => ['uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['clue_ids' => __('fields.clue_ids')];
    }
}
