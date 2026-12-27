<?php

namespace App\Http\Requests;

use App\Services\GamePlays\InterceptEngine;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Proposing a clue during Intercept's `writing_clues` phase.
 */
class AddInterceptClueRequest extends FormRequest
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
            'text' => ['required', 'string', 'max:'.InterceptEngine::CLUE_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['text' => __('fields.clue')];
    }
}
