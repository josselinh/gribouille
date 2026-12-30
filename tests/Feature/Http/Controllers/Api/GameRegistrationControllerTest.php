<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\GameReminderTime;
use App\Events\GamePlayUpdated;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use App\Notifications\Games\GameFull;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GameRegistrationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_registers_with_the_hour_before_reminder_unless_another_one_or_none_is_asked_for(): void
    {
        $game = Game::factory()->create();
        $byDefault = User::factory()->create();
        $dayBefore = User::factory()->create();
        $withoutReminder = User::factory()->create();

        $this->actingAs($byDefault)->postJson("/api/games/{$game->id}/registration")
            ->assertCreated()
            ->assertExactJson(['data' => ['reminder' => 'hour']]);
        $this->actingAs($dayBefore)->postJson("/api/games/{$game->id}/registration", ['reminder' => 'day'])
            ->assertCreated()
            ->assertExactJson(['data' => ['reminder' => 'day']]);
        $this->actingAs($withoutReminder)->postJson("/api/games/{$game->id}/registration", ['reminder' => null])
            ->assertCreated()
            ->assertExactJson(['data' => ['reminder' => null]]);

        $this->assertSame(GameReminderTime::Day, $game->registrationOf($dayBefore)->reminder);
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

    public function test_a_private_game_the_user_cannot_see_answers_404(): void
    {
        $game = Game::factory()->private()->create();

        $this->actingAs(User::factory()->create())->postJson("/api/games/{$game->id}/registration")->assertNotFound();
    }

    public function test_a_player_changes_their_reminder_or_turns_it_off(): void
    {
        $user = User::factory()->create();
        $game = Game::factory()->create();
        $game->players()->attach($user, ['reminder' => 'hour']);

        $this->actingAs($user)->patchJson("/api/games/{$game->id}/registration", ['reminder' => 'day'])
            ->assertOk()
            ->assertExactJson(['data' => ['reminder' => 'day']]);
        $this->actingAs($user)->patchJson("/api/games/{$game->id}/registration", ['reminder' => null])
            ->assertOk()
            ->assertExactJson(['data' => ['reminder' => null]]);
        $this->actingAs($user)->patchJson("/api/games/{$game->id}/registration")->assertJsonValidationErrors('reminder');
        $this->actingAs($user)->patchJson("/api/games/{$game->id}/registration", ['reminder' => 'week'])->assertJsonValidationErrors('reminder');
        $this->actingAs(User::factory()->create())->patchJson("/api/games/{$game->id}/registration", ['reminder' => 'day'])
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

    public function test_the_organizer_is_told_when_the_last_seat_is_taken(): void
    {
        Notification::fake();
        $game = Game::factory()->withCapacity(3)->create();

        $this->actingAs(User::factory()->create())->postJson("/api/games/{$game->id}/registration")->assertCreated();
        Notification::assertNotSentTo($game->organizer, GameFull::class);

        $this->actingAs(User::factory()->create())->postJson("/api/games/{$game->id}/registration")->assertCreated();
        Notification::assertSentToTimes($game->organizer, GameFull::class, 1);
    }

    public function test_registering_and_unregistering_while_room_is_in_lobby_broadcasts_updated_registered_players(): void
    {
        $game = Game::factory()->onGribouille()->create();
        GamePlay::open($game);
        $player = User::factory()->create();

        Event::fake([GamePlayUpdated::class]);

        $this->actingAs($player)->postJson("/api/games/{$game->id}/registration")->assertCreated();
        Event::assertDispatchedTimes(GamePlayUpdated::class, 1);
        $events = Event::dispatched(GamePlayUpdated::class);
        $registeredIds = array_column($events[0][0]->broadcastWith()['registered_players'], 'id');
        $this->assertSame([$game->organizer->id, $player->id], $registeredIds);

        $this->actingAs($player)->deleteJson("/api/games/{$game->id}/registration")->assertNoContent();
        Event::assertDispatchedTimes(GamePlayUpdated::class, 2);
        $events = Event::dispatched(GamePlayUpdated::class);
        $registeredIds = array_column($events[1][0]->broadcastWith()['registered_players'], 'id');
        $this->assertSame([$game->organizer->id], $registeredIds);
    }

    public function test_registering_does_not_broadcast_when_room_is_not_in_lobby(): void
    {
        $gameWithoutRoom = Game::factory()->onGribouille()->create();

        Event::fake([GamePlayUpdated::class]);

        $this->actingAs(User::factory()->create())->postJson("/api/games/{$gameWithoutRoom->id}/registration")->assertCreated();
        Event::assertNotDispatched(GamePlayUpdated::class);

        $organizer = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->createdBy($organizer)->create();
        Word::factory()->for($wordGroup)->create(['name' => 'apple']);
        $playingGame = Game::factory()->onGribouille()->organizedBy($organizer)->on($wordGroup)->startingAt(now())->create();
        $player = User::factory()->create();
        $playingGame->players()->attach($player);
        $play = GamePlay::open($playingGame);
        $play->markPresent($organizer);
        $play->markPresent($player);
        $play->launchByOrganizer();

        Event::fake([GamePlayUpdated::class]);

        $this->actingAs(User::factory()->create())->postJson("/api/games/{$playingGame->id}/registration")->assertCreated();
        Event::assertNotDispatched(GamePlayUpdated::class);
    }
}
