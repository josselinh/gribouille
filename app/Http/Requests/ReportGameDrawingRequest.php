<?php

namespace App\Http\Requests;

use App\Models\Game;
use App\Models\GameGuessingTurn;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The copy of a reported drawing, an image exported by the reporter's device while it is drawn: WebP, or PNG
 * from the browsers that cannot encode WebP (Safari), as the drawings of the gallery (`UploadGameDrawingRequest`).
 */
class ReportGameDrawingRequest extends FormRequest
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
            'drawing' => ['required', 'file', 'mimes:webp,png', 'max:'.UploadGameDrawingRequest::MAX_KILOBYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'drawing' => __('fields.drawing'),
        ];
    }

    public function game(): Game
    {
        return $this->route('game');
    }

    public function turn(): GameGuessingTurn
    {
        return $this->route('turn');
    }
}
