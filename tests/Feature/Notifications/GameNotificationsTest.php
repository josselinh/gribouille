<?php

namespace Tests\Feature\Notifications;

use App\Models\Game;
use App\Models\User;
use App\Models\WordGroup;
use App\Notifications\Games\GameCancelled;
use App\Notifications\Games\GameDeleted;
use App\Notifications\Games\GameLinkPublished;
use App\Notifications\Games\GameRegistered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GameNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_registration_tells_the_organizer_in_the_app_only(): void
    {
        Notification::fake();
        $organizer = User::factory()->wantsEmails()->create();
        $game = Game::factory()->organizedBy($organizer)->create();
        $player = User::factory()->create();

        $this->actingAs($player)->postJson("/api/games/{$game->id}/registration")->assertCreated();

        Notification::assertSentTo($organizer, GameRegistered::class, fn (GameRegistered $notification, array $channels): bool => $channels === ['database']
            && $notification->player->is($player));
    }

    public function test_publishing_the_link_tells_the_players_but_not_the_organizer_nor_viewers(): void
    {
        Notification::fake();
        $game = Game::factory()->private()->startingAt(now()->addMinutes(5))->create();
        $player = User::factory()->wantsEmails()->create();
        $viewer = User::factory()->create();
        $game->players()->attach($player);
        $game->viewers()->attach($viewer);

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/link", ['url' => 'https://skribbl.io/?AbCd1234'])->assertOk();
        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/link", ['url' => 'https://skribbl.io/?AbCd1234'])->assertOk();

        Notification::assertSentToTimes($player, GameLinkPublished::class, 1);
        Notification::assertSentTo($player, GameLinkPublished::class, fn ($notification, array $channels): bool => $channels === ['database', 'mail']);
        Notification::assertNotSentTo([$game->organizer, $viewer], GameLinkPublished::class);
    }

    public function test_rescheduling_tells_the_players_where_the_new_game_is(): void
    {
        $game = Game::factory()
            ->startingAt(Carbon::parse('2027-01-15 19:30', 'Europe/Paris'))
            ->create(['title' => 'Animals']);
        $player = User::factory()->create();
        $game->players()->attach($player);

        $response = $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/reschedule", [
            'scheduled_at' => Carbon::parse('2027-01-22 19:30', 'Europe/Paris')->toIso8601String(),
            'duration_minutes' => 60,
            'capacity' => 8,
            'timezone' => 'Europe/Paris',
        ]);

        $mail = (new GameCancelled($game->fresh()))->toMail($player);
        $this->assertSame('Game “Animals” rescheduled', $mail->subject);
        $this->assertStringContainsString('Friday, January 22, 2027 7:30 PM (Europe/Paris)', $mail->introLines[0]);
        $this->assertSame(url('/games/'.$response->json('data.id')), $mail->actionUrl);
        $this->actingAs($player)->getJson('/api/notifications')
            ->assertJsonPath('data.0.type', 'game_cancelled')
            ->assertJsonPath('data.0.item', ['kind' => 'games', 'id' => $game->id, 'name' => 'Animals', 'language' => 'en'])
            ->assertJsonPath('data.0.game.rescheduled_to_id', $response->json('data.id'))
            ->assertJsonPath('data.0.game.timezone', 'Europe/Paris');
    }

    public function test_cancelling_tells_the_players(): void
    {
        Notification::fake();
        $game = Game::factory()->create();
        $game->players()->attach($player = User::factory()->create());

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/cancel")->assertOk();

        Notification::assertSentTo($player, GameCancelled::class);
        Notification::assertNotSentTo($game->organizer, GameCancelled::class);
    }

    public function test_deleting_a_game_to_come_tells_its_players_who_keep_the_notification(): void
    {
        $game = Game::factory()->create(['title' => 'Animals']);
        $game->players()->attach($player = User::factory()->create());
        $past = Game::factory()->past()->create();
        $past->players()->attach($player);

        $this->actingAs($game->organizer)->deleteJson("/api/games/{$game->id}")->assertNoContent();
        $this->actingAs($past->organizer)->deleteJson("/api/games/{$past->id}")->assertNoContent();

        $this->actingAs($player)->getJson('/api/notifications')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'game_deleted')
            ->assertJsonPath('data.0.item', ['kind' => 'games', 'id' => null, 'name' => 'Animals', 'language' => null]);
        $this->assertSame(0, $game->organizer->notifications()->count());
    }

    public function test_deleting_an_account_tells_the_players_of_its_games_and_keeps_those_on_its_groups(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $organized = Game::factory()->organizedBy($user)->create();
        $onTheirGroup = Game::factory()->on(WordGroup::factory()->public()->createdBy($user)->create())->create();
        $organized->players()->attach($player = User::factory()->create());

        $this->actingAs($user)->deleteJson('/api/user', ['password' => 'password'])->assertNoContent();

        Notification::assertSentTo($player, GameDeleted::class);
        Notification::assertNotSentTo($onTheirGroup->organizer, GameDeleted::class);
        $this->assertModelExists($onTheirGroup);
        $this->assertSame(0, $onTheirGroup->wordGroups()->count());
    }
}
