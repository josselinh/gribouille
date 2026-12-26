<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Casting a secret accusation vote during a Chameleon round.
 */
class SubmitChameleonVoteRequest extends FormRequest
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
            'accused_id' => ['required', 'uuid', 'exists:users,id'],
        ];
    }
}
