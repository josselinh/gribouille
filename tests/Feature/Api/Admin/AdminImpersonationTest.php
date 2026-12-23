<?php

namespace Tests\Feature\Api\Admin;

use App\Enums\Role;
use App\Http\Controllers\Api\ImpersonationController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminImpersonationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Sanctum only starts the session on stateful SPA requests (Origin/Referer matching sanctum.stateful).
        $this->withHeader('Referer', 'http://localhost');
    }

    public function test_guest_receives_401(): void
    {
        $user = User::factory()->create();

        $this->postJson("/api/admin/users/{$user->id}/impersonate")->assertUnauthorized();
        $this->postJson('/api/impersonate/leave')->assertUnauthorized();
    }

    public function test_regular_user_and_moderator_cannot_impersonate(): void
    {
        $target = User::factory()->create(['role' => Role::User]);
        $user = User::factory()->create(['role' => Role::User]);
        $moderator = User::factory()->create(['role' => Role::Moderator]);

        $this->actingAs($user, 'web')->postJson("/api/admin/users/{$target->id}/impersonate")->assertForbidden();
        $this->actingAs($moderator, 'web')->postJson("/api/admin/users/{$target->id}/impersonate")->assertForbidden();
    }

    public function test_admin_can_impersonate_user_and_leave_without_updating_last_login_at(): void
    {
        $adminLastLogin = Carbon::parse('2026-01-10 10:00:00');
        $targetLastLogin = Carbon::parse('2026-01-05 08:30:00');

        $admin = User::factory()->create([
            'role' => Role::Admin,
            'name' => 'Alice Admin',
            'last_login_at' => $adminLastLogin,
        ]);
        $target = User::factory()->unverified()->create([
            'role' => Role::User,
            'name' => 'Bob Member',
            'last_login_at' => $targetLastLogin,
        ]);

        $this->actingAs($admin, 'web')
            ->postJson("/api/admin/users/{$target->id}/impersonate")
            ->assertOk()
            ->assertJsonPath('data.id', $target->id)
            ->assertJsonPath('data.impersonator.id', $admin->id)
            ->assertJsonPath('data.impersonator.name', $admin->name);

        $this->assertAuthenticatedAs($target, 'web');
        $this->assertTrue($target->fresh()->last_login_at->equalTo($targetLastLogin));

        // Simulate a new HTTP request cycle so RequestGuard re-resolves from the session.
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.id', $target->id)
            ->assertJsonPath('data.impersonator.id', $admin->id);

        // Leave works even though the impersonated user is unverified.
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/impersonate/leave')
            ->assertOk()
            ->assertJsonPath('data.id', $admin->id)
            ->assertJsonPath('data.impersonator', null);

        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertTrue($admin->fresh()->last_login_at->equalTo($adminLastLogin));
        $this->assertFalse(session()->has(ImpersonationController::SESSION_IMPERSONATOR_ID));
    }

    public function test_admin_can_impersonate_another_admin(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $otherAdmin = User::factory()->create(['role' => Role::Admin]);

        $this->actingAs($admin, 'web')
            ->postJson("/api/admin/users/{$otherAdmin->id}/impersonate")
            ->assertOk()
            ->assertJsonPath('data.id', $otherAdmin->id)
            ->assertJsonPath('data.impersonator.id', $admin->id);

        $this->assertAuthenticatedAs($otherAdmin, 'web');
    }

    public function test_admin_cannot_impersonate_self_suspended_user_or_chain_impersonation(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $target = User::factory()->create(['role' => Role::Admin]);
        $anotherTarget = User::factory()->create(['role' => Role::User]);
        $suspended = User::factory()->create([
            'role' => Role::User,
            'suspended_at' => now(),
        ]);

        $this->actingAs($admin, 'web')
            ->postJson("/api/admin/users/{$admin->id}/impersonate")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user']);

        $this->actingAs($admin, 'web')
            ->postJson("/api/admin/users/{$suspended->id}/impersonate")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user']);

        $this->actingAs($admin, 'web')
            ->postJson("/api/admin/users/{$target->id}/impersonate")
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $this->postJson("/api/admin/users/{$anotherTarget->id}/impersonate")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user']);
    }

    public function test_leave_returns_404_when_not_impersonating(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);

        $this->actingAs($admin, 'web')
            ->postJson('/api/impersonate/leave')
            ->assertNotFound();
    }

    public function test_leave_logs_out_when_original_admin_is_demoted_or_suspended(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $target = User::factory()->create(['role' => Role::User]);

        $this->actingAs($admin, 'web')
            ->postJson("/api/admin/users/{$target->id}/impersonate")
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $admin->forceFill(['role' => Role::User])->save();

        $this->postJson('/api/impersonate/leave')->assertForbidden();
        $this->assertGuest('web');
    }
}
