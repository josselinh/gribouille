<?php

namespace Tests\Feature\Api\Admin;

use App\Enums\Role;
use App\Enums\Visibility;
use App\Models\Game;
use App\Models\GameDrawingReport;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_receives_401(): void
    {
        $this->getJson('/api/admin/stats')->assertUnauthorized();
    }

    public function test_non_staff_receives_403_and_moderator_has_access(): void
    {
        $user = User::factory()->create(['role' => Role::User]);
        $moderator = User::factory()->create(['role' => Role::Moderator]);

        $this->actingAs($user)->getJson('/api/admin/stats')->assertForbidden();
        $this->actingAs($moderator)->getJson('/api/admin/stats')->assertOk();
    }

    public function test_admin_receives_platform_statistics(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        User::factory()->create(['role' => Role::Moderator]);
        $regular = User::factory()->unverified()->create(['role' => Role::User]);

        $publicGroup = WordGroup::factory()->for($regular, 'creator')->create(['visibility' => Visibility::Public]);
        WordGroup::factory()->for($regular, 'creator')->create(['visibility' => Visibility::Private]);
        GroupCollection::factory()
            ->for($regular, 'creator')
            ->hasAttached($publicGroup, ['added_by' => $regular->id], 'wordGroups')
            ->create(['visibility' => Visibility::Public]);
        Game::factory()->for($regular, 'organizer')->on($publicGroup)->create([
            'scheduled_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
        ]);
        Game::factory()->for($regular, 'organizer')->on($publicGroup)->ongoing()->create();
        GameDrawingReport::factory()->create(['reviewed_at' => null]);
        GameDrawingReport::factory()->create(['reviewed_at' => now(), 'reviewed_by' => $admin->id]);

        DB::table(config('session.table', 'sessions'))->insert([
            ['id' => 'sess-user-1', 'user_id' => $admin->id, 'payload' => '', 'last_activity' => now()->subMinutes(1)->getTimestamp()],
            ['id' => 'sess-user-2', 'user_id' => $admin->id, 'payload' => '', 'last_activity' => now()->subMinutes(2)->getTimestamp()],
            ['id' => 'sess-guest-1', 'user_id' => null, 'payload' => '', 'last_activity' => now()->subMinutes(3)->getTimestamp()],
            ['id' => 'sess-expired', 'user_id' => $regular->id, 'payload' => '', 'last_activity' => now()->subMinutes(10)->getTimestamp()],
        ]);

        $this->actingAs($admin)
            ->getJson('/api/admin/stats')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'online' => [
                        'users' => 1,
                        'guests' => 1,
                    ],
                    'users' => [
                        'total' => 3,
                        'verified' => 2,
                        'admins' => 1,
                        'moderators' => 1,
                        'last_30_days' => 3,
                    ],
                    'word_groups' => [
                        'total' => 2,
                        'public' => 1,
                    ],
                    'group_collections' => [
                        'total' => 1,
                        'public' => 1,
                    ],
                    'games' => [
                        'total' => 2,
                        'upcoming' => 1,
                        'ongoing' => 1,
                    ],
                    'reports' => [
                        'total' => 2,
                        'pending' => 1,
                    ],
                    'by_language' => [
                        'fr' => [
                            'word_groups' => 0,
                            'group_collections' => 0,
                            'games' => 0,
                        ],
                        'en' => [
                            'word_groups' => 2,
                            'group_collections' => 1,
                            'games' => 2,
                        ],
                        'de' => [
                            'word_groups' => 0,
                            'group_collections' => 0,
                            'games' => 0,
                        ],
                    ],
                ],
            ]);
    }
}
