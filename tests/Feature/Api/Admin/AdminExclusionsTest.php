<?php

namespace Tests\Feature\Api\Admin;

use App\Enums\Role;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminExclusionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_regular_user_cannot_access_exclusions_while_moderator_can(): void
    {
        $user = User::factory()->create(['role' => Role::User]);
        $moderator = User::factory()->create(['role' => Role::Moderator]);

        $this->getJson('/api/admin/exclusions')->assertUnauthorized();
        $this->actingAs($user)->getJson('/api/admin/exclusions')->assertForbidden();
        $this->actingAs($moderator)->getJson('/api/admin/exclusions')->assertOk();
    }

    public function test_admin_can_list_search_and_filter_exclusions(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $player = User::factory()->create(['name' => 'Kicked Player']);
        $spectator = User::factory()->create(['name' => 'Kicked Spectator']);

        $game = Game::factory()->create(['title' => 'Weekend Party']);
        $play = GamePlay::factory()->for($game)->create();
        $play->participants()->attach($player->id, [
            'score' => 0,
            'turn_order' => 1,
            'excluded_at' => now()->subMinutes(15),
        ]);
        $voter1 = User::factory()->create();
        $voter2 = User::factory()->create();
        DB::table('game_play_exclusion_votes')->insert([
            ['game_play_id' => $play->id, 'user_id' => $player->id, 'voter_id' => $voter1->id, 'created_at' => now(), 'updated_at' => now()],
            ['game_play_id' => $play->id, 'user_id' => $player->id, 'voter_id' => $voter2->id, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $play->spectators()->attach($spectator->id, [
            'excluded_at' => now()->subMinutes(5),
        ]);

        $this->actingAs($admin)
            ->getJson('/api/admin/exclusions')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.user.id', $spectator->id)
            ->assertJsonPath('data.0.kind', 'spectator')
            ->assertJsonPath('data.0.votes_count', 0)
            ->assertJsonPath('data.1.user.id', $player->id)
            ->assertJsonPath('data.1.kind', 'player')
            ->assertJsonPath('data.1.votes_count', 2)
            ->assertJsonPath('meta.total', 2);

        $this->actingAs($admin)
            ->getJson('/api/admin/exclusions?kind=player')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user.id', $player->id);

        $this->actingAs($admin)
            ->getJson('/api/admin/exclusions?search=Weekend')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }
}
