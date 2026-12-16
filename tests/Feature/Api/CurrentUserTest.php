<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CurrentUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_401_for_guest(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_returns_current_user_including_unverified_ones(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->getJson('/api/user');

        $response->assertOk()->assertExactJson([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'user',
                'email_verified_at' => null,
                'has_password' => true,
                'has_google' => false,
                'avatar_url' => null,
                'theme' => 'system',
                'style' => 'christmas',
                'locale' => 'en',
                'drawing_tools_position' => 'right',
                'email_notifications' => [
                    'word_group_access_requested' => true,
                    'group_collection_access_requested' => true,
                    'access_request_decided' => true,
                    'share_type_changed' => true,
                    'word_group_favorited' => true,
                    'group_collection_favorited' => true,
                    'game_reminders' => true,
                    'game_alerts' => true,
                    'game_joining' => true,
                    'game_changes' => true,
                    'game_organizing' => true,
                ],
                'created_at' => $user->created_at->toIso8601String(),
            ],
        ]);
    }
}
