<?php

namespace App\Http\Requests;

use App\Models\Game;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Uploading the collective canvas snapshot of an Impostor round after drawing finishes.
 */
class UploadImpostorDrawingRequest extends FormRequest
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
}
