<?php

namespace App\Http\Requests\Admin;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListUsersRequest extends FormRequest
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
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::enum(Role::class)],
            'verified' => ['nullable', Rule::in(['verified', 'unverified'])],
            'excluded' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['created_at', 'last_login_at', 'name', 'email', 'word_groups_count'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function search(): string
    {
        return trim((string) $this->validated('search', ''));
    }

    public function roleFilter(): ?Role
    {
        $role = $this->validated('role');

        return is_string($role) ? Role::tryFrom($role) : null;
    }

    public function verifiedFilter(): ?string
    {
        $verified = $this->validated('verified');

        return is_string($verified) ? $verified : null;
    }

    public function onlyExcluded(): bool
    {
        return (bool) $this->validated('excluded', false);
    }

    public function sortColumn(): string
    {
        return (string) $this->validated('sort', 'created_at');
    }

    public function sortDirection(): string
    {
        return (string) $this->validated('direction', 'desc');
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', 25);
    }
}
