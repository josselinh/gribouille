<?php

namespace App\Http\Requests\Admin;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserNameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, [Role::Admin, Role::Moderator], true);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var User|string|null $target */
        $target = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('users')->ignore($target)],
        ];
    }

    public function userName(): string
    {
        return trim((string) $this->validated('name'));
    }
}
