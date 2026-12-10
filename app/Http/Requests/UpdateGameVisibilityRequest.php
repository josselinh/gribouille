<?php

namespace App\Http\Requests;

use App\Enums\Visibility;
use App\Models\Game;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Changing the visibility of a game, once over too (see UpdateGameRequest for the rest of its details until it ends).
 */
class UpdateGameVisibilityRequest extends FormRequest
{
    /**
     * The policy response is returned as is, so that a game the user cannot see yields a 404.
     */
    public function authorize(): Response
    {
        return Gate::inspect('changeVisibility', $this->game());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'visibility' => ['required', Rule::enum(Visibility::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'visibility' => __('fields.visibility'),
        ];
    }

    public function game(): Game
    {
        return $this->route('game');
    }
}
