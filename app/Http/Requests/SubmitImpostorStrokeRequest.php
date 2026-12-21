<?php

namespace App\Http\Requests;

use App\Models\Game;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Submitting the current player's single continuous stroke in an Impostor round.
 */
class SubmitImpostorStrokeRequest extends FormRequest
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
            'points' => [
                'required',
                'array',
                'min:2',
                'max:4000',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_array($value) || count($value) % 2 !== 0) {
                        $fail(__('validation.array', ['attribute' => $attribute]));
                    }
                },
            ],
            'points.*' => ['required', 'integer', 'between:0,800'],
            'size' => ['required', 'integer', 'in:4,14,32'],
        ];
    }

    public function game(): Game
    {
        return $this->route('game');
    }
}
