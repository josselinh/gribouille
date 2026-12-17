<?php

namespace Tests\Feature\Api\Admin;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminOnlineTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_regular_user_cannot_access_online_while_moderator_can(): void
    {
        $user = User::factory()->create(['role' => Role::User]);
        $moderator = User::factory()->create(['role' => Role::Moderator]);

        $this->getJson('/api/admin/online')->assertUnauthorized();
        $this->actingAs($user)->getJson('/api/admin/online')->assertForbidden();
        $this->actingAs($moderator)->getJson('/api/admin/online')->assertOk();
    }

    public function test_admin_can_list_and_filter_active_sessions(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin, 'name' => 'Admin']);
        $player = User::factory()->create(['role' => Role::User, 'name' => 'Active Player']);

        DB::table(config('session.table', 'sessions'))->insert([
            [
                'id' => 'sess-active-user',
                'user_id' => $player->id,
                'ip_address' => '192.0.2.10',
                'user_agent' => 'Mozilla/5.0 Chrome/130.0',
                'payload' => '',
                'last_activity' => now()->subMinute()->getTimestamp(),
            ],
            [
                'id' => 'sess-active-guest',
                'user_id' => null,
                'ip_address' => '192.0.2.20',
                'user_agent' => 'Mozilla/5.0 Firefox/131.0',
                'payload' => '',
                'last_activity' => now()->subMinutes(2)->getTimestamp(),
            ],
            [
                'id' => 'sess-expired',
                'user_id' => $admin->id,
                'ip_address' => '192.0.2.30',
                'user_agent' => 'Mozilla/5.0',
                'payload' => '',
                'last_activity' => now()->subMinutes(10)->getTimestamp(),
            ],
        ]);

        $this->actingAs($admin)
            ->getJson('/api/admin/online')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.user.id', $player->id)
            ->assertJsonPath('data.0.ip_address', '192.0.2.10')
            ->assertJsonPath('data.1.user', null)
            ->assertJsonPath('meta.total', 2);

        $this->actingAs($admin)
            ->getJson('/api/admin/online?type=users')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user.id', $player->id);

        $this->actingAs($admin)
            ->getJson('/api/admin/online?type=guests')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.ip_address', '192.0.2.20');
    }
}
