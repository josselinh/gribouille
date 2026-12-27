<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Proposing a matching pair of attacking and defending clues during Intercept's confrontation phase.
 */
class ProposeInterceptMatchRequest extends FormRequest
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
            'attacking_clue_id' => ['required', 'uuid'],
            'defending_clue_id' => ['required', 'uuid'],
        ];
    }
}
