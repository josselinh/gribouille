<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:set-user-role {email : The email address of the user} {role : user, moderator or admin}')]
#[Description('Change the role of a user (the only way to appoint moderators and administrators)')]
class SetUserRole extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $role = Role::tryFrom($this->argument('role'));

        if ($role === null) {
            $this->error(__('roles.command.unknown_role', [
                'role' => $this->argument('role'),
                'roles' => implode(', ', array_column(Role::cases(), 'value')),
            ]));

            return self::FAILURE;
        }

        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error(__('roles.command.user_not_found', ['email' => $this->argument('email')]));

            return self::FAILURE;
        }

        if ($user->role === $role) {
            $this->info(__('roles.command.unchanged', ['name' => $user->name, 'role' => $role->value]));

            return self::SUCCESS;
        }

        $previousRole = $user->role;
        $user->role = $role;
        $user->save();

        $this->info(__('roles.command.changed', [
            'name' => $user->name,
            'from' => $previousRole->value,
            'to' => $role->value,
        ]));

        return self::SUCCESS;
    }
}
