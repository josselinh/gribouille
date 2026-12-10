<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Authorization of the room of a game played on Gribouille, the `games.{game}.play` presence channel and the
 * `games.{game}.spectators` private channel, through `POST /api/broadcasting/auth` with Reverb (whose signature is
 * computed locally: no server is reached).
 */
class GameRoomChannelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        // The channels were registered on the broadcaster of the tests (null) when the application booted.
        require base_path('routes/channels.php');
    }

    public function test_a_player_joins_the_room_and_is_presented_by_their_id_and_name(): void
    {
        $game = Game::factory()->onGribouille()->create();
        $player = User::factory()->create();
        $game->players()->attach($player);

        $response = $this->actingAs($player)->postJson('/api/broadcasting/auth', $this->subscription($game));

        $response->assertOk();
        $this->assertSame(
            ['user_id' => $player->id, 'user_info' => ['id' => $player->id, 'name' => $player->name]],
            json_decode($response->json('channel_data'), true),
        );
        $this->actingAs($game->organizer)->postJson('/api/broadcasting/auth', $this->subscription($game))->assertOk();
    }

    public function test_whoever_sees_a_game_played_on_gribouille_and_not_cancelled_joins_its_room_to_watch_it(): void
    {
        $game = Game::factory()->onGribouille()->create();
        $privateGame = Game::factory()->onGribouille()->private()->create();
        $skribblGame = Game::factory()->create();
        $cancelledGame = Game::factory()->onGribouille()->cancelled()->create();

        $this->actingAs(User::factory()->create())->postJson('/api/broadcasting/auth', $this->subscription($game))->assertOk();
        $this->actingAs(User::factory()->create())->postJson('/api/broadcasting/auth', $this->subscription($privateGame))->assertForbidden();
        $this->actingAs($skribblGame->organizer)->postJson('/api/broadcasting/auth', $this->subscription($skribblGame))->assertForbidden();
        $this->actingAs($cancelledGame->organizer)->postJson('/api/broadcasting/auth', $this->subscription($cancelledGame))->assertForbidden();
    }

    public function test_guests_and_unverified_users_are_refused(): void
    {
        $game = Game::factory()->onGribouille()->create();
        $unverified = User::factory()->unverified()->create();
        $game->players()->attach($unverified);

        $this->postJson('/api/broadcasting/auth', $this->subscription($game))->assertUnauthorized();
        $this->actingAs($unverified)->postJson('/api/broadcasting/auth', $this->subscription($game))->assertForbidden();
    }

    public function test_whoever_watches_the_room_listens_to_the_comments_of_its_spectators(): void
    {
        $game = Game::factory()->onGribouille()->create();
        $privateGame = Game::factory()->onGribouille()->private()->create();
        $spectators = fn (Game $game): array => ['socket_id' => '1234.5678', 'channel_name' => "private-games.{$game->id}.spectators"];

        $this->actingAs(User::factory()->create())->postJson('/api/broadcasting/auth', $spectators($game))->assertOk();
        $this->actingAs(User::factory()->create())->postJson('/api/broadcasting/auth', $spectators($privateGame))->assertForbidden();
    }

    /**
     * @return array{socket_id: string, channel_name: string}
     */
    private function subscription(Game $game): array
    {
        return ['socket_id' => '1234.5678', 'channel_name' => "presence-games.{$game->id}.play"];
    }
}
