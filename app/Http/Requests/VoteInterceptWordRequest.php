<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Voting for a secret word during Intercept's `choosing_word` phase.
 */
class VoteInterceptWordRequest extends FormRequest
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
            'word_id' => ['required', 'uuid'],
        ];
    }
}
