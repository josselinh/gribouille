<?php

namespace App\Http\Requests;

use App\Models\Game;
use App\Models\GamePlay;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Submitting a player's current Telephone step: either a drawing image or a text description, optionally marking it ready.
 */
class SubmitTelephoneStepRequest extends FormRequest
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
            'description' => ['nullable', 'string', 'max:'.GamePlay::TELEPHONE_DESCRIPTION_MAX_LENGTH],
            'drawing' => ['nullable', 'file', 'mimes:webp,png', 'max:'.UploadGameDrawingRequest::MAX_KILOBYTES],
            'ready' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'description' => __('fields.description'),
            'drawing' => __('fields.drawing'),
        ];
    }

    public function game(): Game
    {
        return $this->route('game');
    }
}
