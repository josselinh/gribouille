<?php

namespace App\Http\Requests;

use App\Enums\GameTeam;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Choosing a team in an Intercept lobby (null means unassigned).
 */
class ChooseInterceptTeamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('play', $this->route('game')) ?? false;
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'team' => ['nullable', Rule::enum(GameTeam::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['team' => __('fields.team')];
    }
}
