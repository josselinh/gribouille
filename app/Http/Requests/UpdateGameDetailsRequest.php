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
 * Editing the title, description and optionally visibility of a game in any state, once over or cancelled too (see
 * UpdateGameRequest for the rest of its details until it ends).
 */
class UpdateGameDetailsRequest extends FormRequest
{
    /**
     * The policy response is returned as is, so that a game the user cannot see yields a 404.
     */
    public function authorize(): Response
    {
        return Gate::inspect('updateDetails', $this->game());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:'.Game::TITLE_MAX_LENGTH],
            'description' => ['nullable', 'string', 'max:'.Game::DESCRIPTION_MAX_LENGTH],
            'visibility' => ['sometimes', 'required', Rule::enum(Visibility::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => __('fields.title'),
            'description' => __('fields.description'),
            'visibility' => __('fields.visibility'),
        ];
    }

    /**
     * The normalized attributes to apply to the game.
     *
     * @return array<string, mixed>
     */
    public function detailsAttributes(): array
    {
        $description = trim((string) $this->validated('description'));

        $attributes = [
            'title' => trim((string) $this->validated('title')) ?: null,
            'description' => $description === '' ? null : $description,
        ];

        if ($this->has('visibility')) {
            $attributes['visibility'] = Visibility::from($this->validated('visibility'));
        }

        return $attributes;
    }

    public function game(): Game
    {
        return $this->route('game');
    }
}
