<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Game;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameRegistrationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_registers_with_the_reminders_asked_for(): void
    {
        $user = User::factory()->create();
        $game = Game::factory()->create();

        $this->actingAs($user)->postJson("/api/games/{$game->id}/registration", ['remind_hour_before' => true])
            ->assertCreated()
            ->assertExactJson(['data' => ['remind_day_before' => false, 'remind_hour_before' => true]]);

        $this->assertTrue($game->registrationOf($user)->remind_hour_before);
    }

    public function test_guests_cannot_register(): void
    {
        $this->postJson('/api/games/'.Game::factory()->create()->id.'/registration')->assertUnauthorized();
    }

    public function test_a_full_game_refuses_registrations(): void
    {
        $game = Game::factory()->withCapacity(2)->create();
        $game->players()->attach(User::factory()->create());

        $this->actingAs(User::factory()->create())->postJson("/api/games/{$game->id}/registration")
            ->assertForbidden()
            ->assertJsonPath('message', __('games.full'));
    }

    public function test_a_game_of_a_hidden_item_answers_404(): void
    {
        $game = Game::factory()->on(WordGroup::factory()->private()->openToContributions()->create())->create();

        $this->actingAs(User::factory()->create())->postJson("/api/games/{$game->id}/registration")->assertNotFound();
    }

    public function test_a_player_changes_their_reminders_keeping_the_one_not_given(): void
    {
        $user = User::factory()->create();
        $game = Game::factory()->create();
        $game->players()->attach($user, ['remind_day_before' => true]);

        $this->actingAs($user)->patchJson("/api/games/{$game->id}/registration", ['remind_hour_before' => true])
            ->assertOk()
            ->assertExactJson(['data' => ['remind_day_before' => true, 'remind_hour_before' => true]]);
        $this->actingAs(User::factory()->create())->patchJson("/api/games/{$game->id}/registration", ['remind_hour_before' => true])
            ->assertForbidden();
    }

    public function test_a_player_unregisters_but_not_the_organizer(): void
    {
        $user = User::factory()->create();
        $game = Game::factory()->create();
        $game->players()->attach($user);

        $this->actingAs($user)->deleteJson("/api/games/{$game->id}/registration")->assertNoContent();
        $this->assertFalse($game->isPlayedBy($user));
        $this->actingAs($game->organizer)->deleteJson("/api/games/{$game->id}/registration")
            ->assertForbidden()
            ->assertJsonPath('message', __('games.organizer_stays'));
    }
}
