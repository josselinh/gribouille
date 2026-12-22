<?php

namespace App\Http\Requests;

use App\Models\Game;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Casting or updating a secret vote accusing another player during an Impostor round.
 */
class SubmitImpostorVoteRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('play', $this->game());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'accused_id' => ['required', 'uuid'],
        ];
    }

    public function game(): Game
    {
        return $this->route('game');
    }
}
