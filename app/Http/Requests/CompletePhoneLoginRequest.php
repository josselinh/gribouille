<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A device asking whether its request to log in with a phone was confirmed (see `PhoneLogin`), with the secret it
 * kept and whether it stays logged in ("Remember me" of the login page).
 */
class CompletePhoneLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'secret' => ['required', 'string', 'max:100'],
            'remember' => ['boolean'],
        ];
    }
}
