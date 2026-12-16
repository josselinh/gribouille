<?php

namespace Tests\Feature\Api\Admin;

use App\Enums\Role;
use App\Events\UserSuspended;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class AdminUsersTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_receives_401(): void
    {
        $this->getJson('/api/admin/users')->assertUnauthorized();
    }

    public function test_regular_user_receives_403_and_moderator_permissions_are_scoped(): void
    {
        $user = User::factory()->create(['role' => Role::User]);
        $moderator = User::factory()->create(['role' => Role::Moderator]);
        $otherModerator = User::factory()->create(['role' => Role::Moderator]);
        $admin = User::factory()->create(['role' => Role::Admin]);

        $this->actingAs($user)->getJson('/api/admin/users')->assertForbidden();

        // Moderator can browse, rename and suspend regular users.
        $this->actingAs($moderator)->getJson('/api/admin/users')->assertOk();
        $this->actingAs($moderator)->patchJson("/api/admin/users/{$user->id}/name", ['name' => 'RenamedByMod'])->assertOk();
        $this->actingAs($moderator)->postJson("/api/admin/users/{$user->id}/suspend")->assertOk();
        $this->actingAs($moderator)->deleteJson("/api/admin/users/{$user->id}/suspend")->assertOk();

        // Moderator cannot manage other moderators/admins, change roles, or delete accounts.
        $this->actingAs($moderator)->patchJson("/api/admin/users/{$otherModerator->id}/name", ['name' => 'Nope'])->assertForbidden();
        $this->actingAs($moderator)->postJson("/api/admin/users/{$admin->id}/suspend")->assertForbidden();
        $this->actingAs($moderator)->patchJson("/api/admin/users/{$user->id}/role", ['role' => 'admin'])->assertForbidden();
        $this->actingAs($moderator)->deleteJson("/api/admin/users/{$user->id}")->assertForbidden();
    }

    public function test_admin_can_list_users_without_sensitive_fields(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin, 'name' => 'Alice Admin']);
        $member = User::factory()->create(['role' => Role::User, 'name' => 'Bob Member']);
        WordGroup::factory()->count(2)->for($member, 'creator')->create();

        $response = $this->actingAs($admin)->getJson('/api/admin/users');

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'email',
                        'role',
                        'email_verified_at',
                        'has_password',
                        'has_google',
                        'locale',
                        'word_groups_count',
                        'group_collections_count',
                        'organized_games_count',
                        'created_at',
                    ],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);

        $firstUser = $response->json('data.0');
        $this->assertArrayNotHasKey('password', $firstUser);
        $this->assertArrayNotHasKey('google_id', $firstUser);
        $this->assertArrayNotHasKey('remember_token', $firstUser);
    }

    public function test_admin_can_search_and_filter_users(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin, 'name' => 'Super Admin', 'email' => 'admin@example.com']);
        $moderator = User::factory()->create(['role' => Role::Moderator, 'name' => 'Claire Mod', 'email' => 'claire@example.com']);
        User::factory()->unverified()->create(['role' => Role::User, 'name' => 'David Unverified', 'email' => 'david@example.com']);

        $this->actingAs($admin)
            ->getJson('/api/admin/users?search=Claire')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $moderator->id);

        $this->actingAs($admin)
            ->getJson('/api/admin/users?role=moderator')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $moderator->id);

        $this->actingAs($admin)
            ->getJson('/api/admin/users?verified=unverified')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'David Unverified');
    }

    public function test_admin_can_sort_and_paginate_users(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin, 'name' => 'Charlie']);
        User::factory()->create(['name' => 'Alpha']);
        User::factory()->create(['name' => 'Bravo']);

        $response = $this->actingAs($admin)
            ->getJson('/api/admin/users?sort=name&direction=asc&per_page=2');

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Alpha')
            ->assertJsonPath('data.1.name', 'Bravo')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_admin_can_view_user_detail_and_update_role(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $target = User::factory()->create(['role' => Role::User]);

        $this->actingAs($admin)
            ->getJson("/api/admin/users/{$target->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $target->id)
            ->assertJsonPath('data.role', 'user');

        $this->actingAs($admin)
            ->patchJson("/api/admin/users/{$target->id}/role", ['role' => 'moderator'])
            ->assertOk()
            ->assertJsonPath('data.role', 'moderator');

        $this->assertSame(Role::Moderator, $target->fresh()->role);

        $this->actingAs($admin)
            ->patchJson("/api/admin/users/{$admin->id}/role", ['role' => 'user'])
            ->assertUnprocessable();
    }

    public function test_admin_can_suspend_and_unsuspend_user(): void
    {
        Event::fake([UserSuspended::class]);

        $admin = User::factory()->create(['role' => Role::Admin]);
        $target = User::factory()->create([
            'role' => Role::User,
            'password' => bcrypt('secret-password'),
            'remember_token' => 'keep-me-logged-in',
        ]);

        $this->actingAs($admin)
            ->postJson("/api/admin/users/{$target->id}/suspend", ['reason' => 'Inappropriate drawings'])
            ->assertOk()
            ->assertJsonPath('data.id', $target->id)
            ->assertJsonPath('data.suspension_reason', 'Inappropriate drawings');

        $this->assertTrue($target->fresh()->isSuspended());
        $this->assertSame('Inappropriate drawings', $target->fresh()->suspension_reason);
        $this->assertNull($target->fresh()->remember_token);
        Event::assertDispatched(UserSuspended::class, fn (UserSuspended $event): bool => $event->userId === $target->id);

        // Suspended user cannot log in or use the API, and sees the reason.
        $this->app['auth']->forgetGuards();
        $this->postJson('/login', [
            'email' => $target->email,
            'password' => 'secret-password',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->actingAs($target->fresh())
            ->getJson('/api/user')
            ->assertForbidden()
            ->assertJsonPath('suspended', true)
            ->assertJsonPath('message', __('auth.suspended_reason', ['reason' => 'Inappropriate drawings']));

        // Reactivating restores access and clears the reason.
        $this->actingAs($admin)
            ->deleteJson("/api/admin/users/{$target->id}/suspend")
            ->assertOk()
            ->assertJsonPath('data.suspension_reason', null);

        $this->assertFalse($target->fresh()->isSuspended());
        $this->actingAs($target->fresh())->getJson('/api/user')->assertOk();

        // Admin cannot suspend themselves.
        $this->actingAs($admin)
            ->postJson("/api/admin/users/{$admin->id}/suspend")
            ->assertUnprocessable();
    }

    public function test_admin_can_delete_another_user_but_not_themselves(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $target = User::factory()->create(['role' => Role::User]);

        $this->actingAs($admin)
            ->deleteJson("/api/admin/users/{$admin->id}")
            ->assertUnprocessable();

        $this->actingAs($admin)
            ->deleteJson("/api/admin/users/{$target->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('users', ['id' => $target->id]);
    }

    public function test_admin_can_filter_excluded_users_and_see_exclusion_history(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $kickedPlayer = User::factory()->create(['name' => 'Kicked Player']);
        $kickedSpectator = User::factory()->create(['name' => 'Kicked Spectator']);
        User::factory()->create(['name' => 'Clean User']);

        $game = Game::factory()->create(['title' => 'Friday Draw']);
        $play = GamePlay::factory()->for($game)->create();
        $play->participants()->attach($kickedPlayer->id, [
            'score' => 0,
            'turn_order' => 1,
            'excluded_at' => now()->subMinutes(10),
        ]);
        $play->spectators()->attach($kickedSpectator->id, [
            'excluded_at' => now()->subMinutes(5),
        ]);

        $this->actingAs($admin)
            ->getJson('/api/admin/users?excluded=1')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($admin)
            ->getJson("/api/admin/users/{$kickedPlayer->id}")
            ->assertOk()
            ->assertJsonPath('data.counts.exclusions', 1)
            ->assertJsonPath('data.recent_exclusions.0.game_id', $game->id)
            ->assertJsonPath('data.recent_exclusions.0.kind', 'player');
    }

    public function test_admin_can_rename_user_and_uniqueness_is_enforced(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin, 'name' => 'AdminUser']);
        $target = User::factory()->create(['name' => 'BadName']);

        $this->actingAs($admin)
            ->patchJson("/api/admin/users/{$target->id}/name", ['name' => 'CleanName'])
            ->assertOk()
            ->assertJsonPath('data.name', 'CleanName');

        $this->assertSame('CleanName', $target->fresh()->name);

        $this->actingAs($admin)
            ->patchJson("/api/admin/users/{$target->id}/name", ['name' => 'AdminUser'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_login_records_last_login_at_and_admin_can_sort_by_it(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin, 'last_login_at' => now()->subDays(2)]);
        $recent = User::factory()->create(['password' => bcrypt('secret-password'), 'last_login_at' => null]);

        $this->postJson('/login', [
            'email' => $recent->email,
            'password' => 'secret-password',
        ])->assertOk();

        $this->assertNotNull($recent->fresh()->last_login_at);

        $this->actingAs($admin)
            ->getJson('/api/admin/users?sort=last_login_at&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.id', $recent->id)
            ->assertJsonPath('data.1.id', $admin->id);
    }
}
