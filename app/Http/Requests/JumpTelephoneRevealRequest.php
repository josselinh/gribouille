<?php

namespace App\Http\Requests;

use App\Models\Game;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Organizer jumping to a specific chain and step during a Telephone reveal phase.
 */
class JumpTelephoneRevealRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('managePlay', $this->game());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'chain_index' => ['required', 'integer', 'min:0'],
            'step_number' => ['required', 'integer', 'min:0'],
        ];
    }

    public function game(): Game
    {
        return $this->route('game');
    }
}
