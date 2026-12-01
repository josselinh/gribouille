<?php

namespace Tests\Feature\Notifications;

use App\Enums\Visibility;
use App\Models\Game;
use App\Models\User;
use App\Models\WordGroup;
use App\Notifications\Games\GameCancelled;
use App\Notifications\Games\GameDeleted;
use App\Notifications\Games\GameLinkPublished;
use App\Notifications\Games\GameRegistered;
use App\Notifications\Games\GameSuspended;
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
        $game = Game::factory()->on(WordGroup::factory()->public()->createdBy($organizer)->create())->create();
        $player = User::factory()->create();

        $this->actingAs($player)->postJson("/api/games/{$game->id}/registration")->assertCreated();

        Notification::assertSentTo($organizer, GameRegistered::class, fn (GameRegistered $notification, array $channels): bool => $channels === ['database']
            && $notification->player->is($player));
    }

    public function test_publishing_the_link_tells_the_players_but_not_the_organizer_nor_former_members(): void
    {
        Notification::fake();
        $wordGroup = WordGroup::factory()->private()->openToContributions()->create();
        $game = Game::factory()->on($wordGroup)->startingAt(now()->addMinutes(5))->create();
        $player = User::factory()->wantsEmails()->create();
        $formerMember = User::factory()->create();
        $wordGroup->members()->attach([$player->id, $formerMember->id]);
        $game->players()->attach([$player->id, $formerMember->id]);
        $wordGroup->revokeAccess($formerMember);

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/link", ['url' => 'https://skribbl.io/?AbCd1234'])->assertOk();
        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/link", ['url' => 'https://skribbl.io/?AbCd1234'])->assertOk();

        Notification::assertSentToTimes($player, GameLinkPublished::class, 1);
        Notification::assertSentTo($player, GameLinkPublished::class, fn ($notification, array $channels): bool => $channels === ['database', 'mail']);
        Notification::assertNotSentTo([$game->organizer, $formerMember], GameLinkPublished::class);
    }

    public function test_rescheduling_tells_the_players_where_the_new_game_is(): void
    {
        $game = Game::factory()->on(WordGroup::factory()->public()->create(['name' => 'Animals']))
            ->startingAt(Carbon::parse('2027-01-15 19:30', 'Europe/Paris'))
            ->create();
        $player = User::factory()->create();
        $game->players()->attach($player);

        $response = $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/reschedule", [
            'scheduled_at' => Carbon::parse('2027-01-22 19:30', 'Europe/Paris')->toIso8601String(),
            'duration_minutes' => 60,
            'capacity' => 8,
            'timezone' => 'Europe/Paris',
        ]);

        $mail = (new GameCancelled($game->fresh()))->toMail($player);
        $this->assertSame('Game rescheduled on “Animals”', $mail->subject);
        $this->assertStringContainsString('Friday, January 22, 2027 7:30 PM (Europe/Paris)', $mail->introLines[0]);
        $this->assertSame(url('/games/'.$response->json('data.id')), $mail->actionUrl);
        $this->actingAs($player)->getJson('/api/notifications')
            ->assertJsonPath('data.0.type', 'game_cancelled')
            ->assertJsonPath('data.0.item', ['kind' => 'games', 'id' => $game->id, 'name' => 'Animals'])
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

    public function test_a_suspension_tells_the_players_and_the_organizer(): void
    {
        Notification::fake();
        $organizer = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->closedToContributions()->create();
        $game = Game::factory()->on($wordGroup)->organizedBy($organizer)->create();

        $wordGroup->update(['visibility' => Visibility::Private]);

        Notification::assertSentTo($organizer, GameSuspended::class);
    }

    public function test_deleting_a_game_to_come_tells_its_players_who_keep_the_notification(): void
    {
        $game = Game::factory()->on(WordGroup::factory()->public()->create(['name' => 'Animals']))->create();
        $game->players()->attach($player = User::factory()->create());
        $past = Game::factory()->past()->create();
        $past->players()->attach($player);

        $this->actingAs($game->organizer)->deleteJson("/api/games/{$game->id}")->assertNoContent();
        $this->actingAs($past->organizer)->deleteJson("/api/games/{$past->id}")->assertNoContent();

        $this->actingAs($player)->getJson('/api/notifications')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'game_deleted')
            ->assertJsonPath('data.0.item', ['kind' => 'games', 'id' => null, 'name' => 'Animals']);
        $this->assertSame(0, $game->organizer->notifications()->count());
    }

    public function test_deleting_the_item_tells_the_organizer_and_the_players_but_not_its_creator(): void
    {
        Notification::fake();
        $wordGroup = WordGroup::factory()->public()->create();
        $game = Game::factory()->on($wordGroup)->organizedBy($organizer = User::factory()->create())->create();
        $game->players()->attach($wordGroup->creator);

        $this->actingAs($wordGroup->creator)->deleteJson("/api/word-groups/{$wordGroup->id}")->assertNoContent();

        Notification::assertSentTo($organizer, GameDeleted::class);
        Notification::assertNotSentTo($wordGroup->creator, GameDeleted::class);
    }

    public function test_deleting_an_account_tells_the_players_of_its_games(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $organized = Game::factory()->organizedBy($user)->create();
        $onTheirGroup = Game::factory()->on(WordGroup::factory()->public()->createdBy($user)->create())->organizedBy($organizer = User::factory()->create())->create();
        $organized->players()->attach($player = User::factory()->create());

        $this->actingAs($user)->deleteJson('/api/user', ['password' => 'password'])->assertNoContent();

        Notification::assertSentTo($player, GameDeleted::class);
        Notification::assertSentTo($organizer, GameDeleted::class);
        $this->assertModelMissing($onTheirGroup);
    }
}
