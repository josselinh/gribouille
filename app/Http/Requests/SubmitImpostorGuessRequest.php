<?php

namespace App\Http\Requests;

use App\Models\Game;
use App\Models\GamePlay;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Submitting the caught impostor's last-chance guess of the secret word.
 */
class SubmitImpostorGuessRequest extends FormRequest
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
            'guess' => ['required', 'string', 'max:'.GamePlay::IMPOSTOR_GUESS_MAX_LENGTH],
        ];
    }

    public function game(): Game
    {
        return $this->route('game');
    }
}
