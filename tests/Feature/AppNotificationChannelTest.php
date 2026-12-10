<?php

namespace Tests\Feature;

use App\Events\AppNotificationStored;
use App\Models\Game;
use App\Models\User;
use App\Notifications\Games\GameLinkPublished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The private channel telling a user's devices that a notification of the app was stored for them, authorized through
 * `POST /api/broadcasting/auth` with Reverb (whose signature is computed locally: no server is reached).
 */
class AppNotificationChannelTest extends TestCase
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

    public function test_only_the_user_listens_to_their_notifications(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/broadcasting/auth', $this->subscription($user))->assertUnauthorized();
        $this->actingAs($user)->postJson('/api/broadcasting/auth', $this->subscription($user))->assertOk();
        $this->actingAs(User::factory()->create())->postJson('/api/broadcasting/auth', $this->subscription($user))->assertForbidden();
    }

    public function test_storing_a_notification_tells_its_recipient_once_even_when_it_is_emailed_too(): void
    {
        Event::fake([AppNotificationStored::class]);
        Mail::fake();
        $game = Game::factory()->create();

        $game->organizer->notify(new GameLinkPublished($game));

        $this->assertDatabaseCount('notifications', 1);
        Event::assertDispatchedTimes(AppNotificationStored::class, 1);
        Event::assertDispatched(AppNotificationStored::class, fn (AppNotificationStored $event): bool => $event->userId === $game->organizer->id
            && $event->broadcastOn()->name === "private-users.{$game->organizer->id}.notifications");
    }

    /**
     * @return array{socket_id: string, channel_name: string}
     */
    private function subscription(User $user): array
    {
        return ['socket_id' => '1234.5678', 'channel_name' => "private-users.{$user->id}.notifications"];
    }
}
