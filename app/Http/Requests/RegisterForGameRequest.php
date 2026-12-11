<?php

namespace App\Http\Requests;

use App\Enums\GameReminderTime;
use App\Models\Game;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Registering for a game (POST) or changing the reminder of a registration (PATCH): the day before, the hour before or
 * none, sent in the app and by email when the player wants these emails.
 */
class RegisterForGameRequest extends FormRequest
{
    /**
     * The policy response is returned as is, so that a game the user cannot see yields a 404.
     */
    public function authorize(): Response
    {
        return Gate::inspect($this->isMethod('POST') ? 'register' : 'updateRegistration', $this->game());
    }

    /**
     * Get the validation rules that apply to the request: the reminder, `day`, `hour` or null for none; required when
     * changing it, the default one (Game::DEFAULT_REMINDER) when registering without it.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reminder' => [$this->isMethod('POST') ? 'sometimes' : 'present', 'nullable', Rule::enum(GameReminderTime::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['reminder' => __('fields.reminder')];
    }

    /**
     * The reminder asked for, none when null; the default one when registering without it.
     */
    public function reminder(): ?GameReminderTime
    {
        return $this->has('reminder') ? $this->enum('reminder', GameReminderTime::class) : Game::DEFAULT_REMINDER;
    }

    public function game(): Game
    {
        return $this->route('game');
    }
}
