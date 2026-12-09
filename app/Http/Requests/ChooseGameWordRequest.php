<?php

namespace App\Http\Requests;

use App\Models\Game;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The word the drawer picks among those offered for their turn (`GamePlay::choose()` checks it was).
 */
class ChooseGameWordRequest extends FormRequest
{
    /**
     * The policy response is returned as is, so that a game the user cannot see yields a 404.
     */
    public function authorize(): Response
    {
        return Gate::inspect('play', $this->game());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'word_id' => ['required', 'string', 'uuid'],
        ];
    }

    public function game(): Game
    {
        return $this->route('game');
    }
}
