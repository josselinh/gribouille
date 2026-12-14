<?php

namespace App\Http\Requests;

use App\Models\GameAlert;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGameAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        $alert = $this->route('game_alert');

        return $alert instanceof GameAlert && $this->user()?->is($alert->user) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
