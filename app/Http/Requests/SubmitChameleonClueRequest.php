<?php

namespace App\Http\Requests;

use App\Models\GamePlay;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Submitting a clue on the player's turn during a Chameleon round.
 */
class SubmitChameleonClueRequest extends FormRequest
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
            'text' => ['required', 'string', 'max:'.GamePlay::CHAMELEON_CLUE_MAX_LENGTH],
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
