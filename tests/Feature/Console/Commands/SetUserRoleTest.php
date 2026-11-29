<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetUserRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_users_have_the_user_role(): void
    {
        $user = User::factory()->create();

        $this->assertSame(Role::User, $user->fresh()->role);
    }

    public function test_changes_the_role_of_the_user_with_the_given_email(): void
    {
        $user = User::factory()->create(['name' => 'Alice', 'email' => 'alice@example.com']);
        $otherUser = User::factory()->create();

        $this->artisan('app:set-user-role', ['email' => 'alice@example.com', 'role' => 'moderator'])
            ->expectsOutput('The role of Alice went from user to moderator.')
            ->assertSuccessful();

        $this->assertSame(Role::Moderator, $user->fresh()->role);
        $this->assertSame(Role::User, $otherUser->fresh()->role);
    }

    public function test_can_give_the_user_role_back(): void
    {
        $user = User::factory()->create(['email' => 'alice@example.com']);
        $user->role = Role::Admin;
        $user->save();

        $this->artisan('app:set-user-role', ['email' => 'alice@example.com', 'role' => 'user'])->assertSuccessful();

        $this->assertSame(Role::User, $user->fresh()->role);
    }

    public function test_rejects_an_unknown_role(): void
    {
        $user = User::factory()->create(['email' => 'alice@example.com']);

        $this->artisan('app:set-user-role', ['email' => 'alice@example.com', 'role' => 'superadmin'])
            ->expectsOutput('Unknown role “superadmin”. Possible roles: user, moderator, admin.')
            ->assertFailed();

        $this->assertSame(Role::User, $user->fresh()->role);
    }

    public function test_fails_when_no_user_has_the_email(): void
    {
        $this->artisan('app:set-user-role', ['email' => 'nobody@example.com', 'role' => 'admin'])
            ->expectsOutput('No user has the email address nobody@example.com.')
            ->assertFailed();
    }

    public function test_tells_when_the_user_already_has_the_role(): void
    {
        User::factory()->create(['name' => 'Alice', 'email' => 'alice@example.com']);

        $this->artisan('app:set-user-role', ['email' => 'alice@example.com', 'role' => 'user'])
            ->expectsOutput('Alice already has the role user.')
            ->assertSuccessful();
    }
}
