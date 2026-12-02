<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Game;
use App\Models\User;
use App\Models\WordGroup;
use App\Notifications\Games\GameFavorited;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class FavoriteGameControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_adds_a_game_to_the_favorites_once_and_tells_its_organizer_once(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $game = Game::factory()->create();

        $this->actingAs($user)->putJson("/api/games/{$game->id}/favorite")->assertNoContent();
        $this->actingAs($user)->putJson("/api/games/{$game->id}/favorite")->assertNoContent();
        $this->actingAs($user)->deleteJson("/api/games/{$game->id}/favorite")->assertNoContent();
        $this->actingAs($user)->putJson("/api/games/{$game->id}/favorite")->assertNoContent();

        $this->assertSame(1, $user->favoriteGames()->count());
        Notification::assertSentToTimes($game->organizer, GameFavorited::class, 1);
        $this->actingAs($user)->getJson("/api/games/{$game->id}")->assertJsonPath('data.is_favorite', true);
    }

    public function test_the_organizer_favoriting_their_own_game_is_not_told(): void
    {
        Notification::fake();
        $game = Game::factory()->create();

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/favorite")->assertNoContent();

        Notification::assertNothingSent();
    }

    public function test_a_game_of_a_hidden_item_answers_404(): void
    {
        $game = Game::factory()->on(WordGroup::factory()->private()->openToContributions()->create())->create();

        $this->actingAs(User::factory()->create())->putJson("/api/games/{$game->id}/favorite")->assertNotFound();
    }

    public function test_guests_cannot_favorite_nor_list_favorite_games(): void
    {
        $game = Game::factory()->create();

        $this->putJson("/api/games/{$game->id}/favorite")->assertUnauthorized();
        $this->getJson('/api/games?status=upcoming&favorites=1')->assertJsonValidationErrors(['favorites']);
    }

    public function test_lists_the_favorite_games_and_sorts_by_popularity(): void
    {
        $user = User::factory()->create();
        $popular = Game::factory()->startingAt(now()->addDays(3))->create();
        $favorite = Game::factory()->startingAt(now()->addDays(2))->create();
        $popular->favoritedBy()->attach(User::factory()->count(2)->create());
        $favorite->favoritedBy()->attach($user);

        $this->actingAs($user)->getJson('/api/games?status=upcoming&favorites=1')
            ->assertJsonPath('data.*.id', [$favorite->id])
            ->assertJsonPath('data.0.is_favorite', true);
        $this->getJson('/api/games?sort=popular')->assertJsonPath('data.*.id', [$popular->id, $favorite->id]);
    }
}
