<?php

namespace App\Http\Requests;

use App\Enums\GameTelephoneVoteValue;
use App\Models\Game;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Player casting or changing their thumbs-up / thumbs-down vote on the active Telephone reveal step.
 */
class VoteTelephoneStepRequest extends FormRequest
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
            'value' => ['required', Rule::enum(GameTelephoneVoteValue::class)],
        ];
    }

    public function game(): Game
    {
        return $this->route('game');
    }

    public function voteValue(): GameTelephoneVoteValue
    {
        return GameTelephoneVoteValue::from((string) $this->validated('value'));
    }
}
