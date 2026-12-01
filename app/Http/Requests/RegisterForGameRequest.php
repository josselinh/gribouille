<?php

namespace App\Http\Requests;

use App\Models\Game;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Registering for a game (POST) or changing the reminders of a registration (PATCH): one the day before, one the hour
 * before the start, each sent in the app and by email when the player wants these emails.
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
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'remind_day_before' => ['sometimes', 'boolean'],
            'remind_hour_before' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'remind_day_before' => __('fields.remind_day_before'),
            'remind_hour_before' => __('fields.remind_hour_before'),
        ];
    }

    /**
     * The reminder asked for, or the current one when not given (none on registration).
     */
    public function remindsDayBefore(): bool
    {
        return $this->boolean('remind_day_before', (bool) $this->game()->registrationOf($this->user())?->remind_day_before);
    }

    public function remindsHourBefore(): bool
    {
        return $this->boolean('remind_hour_before', (bool) $this->game()->registrationOf($this->user())?->remind_hour_before);
    }

    public function game(): Game
    {
        return $this->route('game');
    }
}
