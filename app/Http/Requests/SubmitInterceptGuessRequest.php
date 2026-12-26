<?php

namespace App\Http\Requests;

use App\Services\GamePlays\InterceptEngine;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Submitting a guess proposal during Intercept's guessing phase.
 */
class SubmitInterceptGuessRequest extends FormRequest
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
            'text' => ['required', 'string', 'max:'.InterceptEngine::GUESS_MAX_LENGTH],
        ];
    }
}
