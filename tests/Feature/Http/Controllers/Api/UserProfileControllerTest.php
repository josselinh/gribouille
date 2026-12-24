<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\Locale;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserProfileControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_returns_the_name_created_at_and_stats_without_the_email(): void
    {
        $user = User::factory()->create(['name' => 'Alice', 'avatar_url' => 'https://example.com/alice.jpg']);

        $this->actingAs(User::factory()->create())
            ->getJson("/api/users/{$user->id}")
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $user->id,
                    'name' => 'Alice',
                    'avatar_url' => 'https://example.com/alice.jpg',
                    'created_at' => $user->created_at?->toISOString(),
                    'stats' => [
                        'word_groups_count' => 0,
                        'group_collections_count' => 0,
                        'words_count' => 0,
                        'upcoming_games_count' => 0,
                        'organized_games_count' => 0,
                        'played_games_count' => 0,
                    ],
                ],
            ]);
    }

    public function test_show_counts_visible_items_words_and_games(): void
    {
        $viewer = User::factory()->create();
        $alice = User::factory()->create(['name' => 'Alice']);

        $publicGroup = WordGroup::factory()->public()->createdBy($alice)->create();
        $privateGroup = WordGroup::factory()->private()->createdBy($alice)->create();
        $sharedGroup = WordGroup::factory()->private()->openToContributions()->createdBy($alice)->create();
        $sharedGroup->members()->attach($viewer);
        $frenchGroup = WordGroup::factory()->public()->inLanguage(Locale::Fr)->createdBy($alice)->create();

        Word::factory()->for($publicGroup)->create(['created_by' => $alice->id]);
        Word::factory()->for($sharedGroup)->create(['created_by' => $alice->id]);
        Word::factory()->for($privateGroup)->create(['created_by' => $alice->id]);
        Word::factory()->for($frenchGroup)->create(['created_by' => $alice->id]);

        GroupCollection::factory()->public()->createdBy($alice)->hasAttached($publicGroup)->create();
        GroupCollection::factory()->private()->createdBy($alice)->hasAttached($privateGroup)->create();

        Game::factory()->on($publicGroup)->organizedBy($alice)->startingAt(now()->addDay())->create();
        Game::factory()->on($publicGroup)->organizedBy($alice)->past()->create();
        Game::factory()->on($publicGroup)->private()->organizedBy($alice)->create();
        Game::factory()->on($publicGroup)->cancelled()->organizedBy($alice)->create();

        $playedGame = Game::factory()->past()->create();
        $play = GamePlay::factory()->for($playedGame)->create();
        $play->participants()->attach($alice->id, ['score' => 100, 'turn_order' => 1]);

        $excludedGame = Game::factory()->past()->create();
        $excludedPlay = GamePlay::factory()->for($excludedGame)->create();
        $excludedPlay->participants()->attach($alice->id, ['score' => 0, 'turn_order' => 1, 'excluded_at' => now()]);

        $this->actingAs($viewer)
            ->getJson("/api/users/{$alice->id}?language=en")
            ->assertOk()
            ->assertJsonPath('data.stats', [
                'word_groups_count' => 2,
                'group_collections_count' => 1,
                'words_count' => 2,
                'upcoming_games_count' => 1,
                'organized_games_count' => 2,
                'played_games_count' => 1,
            ]);
    }

    public function test_own_page_includes_private_items_and_games(): void
    {
        $alice = User::factory()->create();
        $publicGroup = WordGroup::factory()->public()->createdBy($alice)->create();
        $privateGroup = WordGroup::factory()->private()->createdBy($alice)->create();
        Word::factory()->for($publicGroup)->create(['created_by' => $alice->id]);
        Word::factory()->for($privateGroup)->create(['created_by' => $alice->id]);
        GroupCollection::factory()->public()->createdBy($alice)->hasAttached($publicGroup)->create();
        GroupCollection::factory()->private()->createdBy($alice)->hasAttached($privateGroup)->create();
        Game::factory()->on($publicGroup)->private()->organizedBy($alice)->startingAt(now()->addDay())->create();

        $this->actingAs($alice)
            ->getJson("/api/users/{$alice->id}")
            ->assertOk()
            ->assertJsonPath('data.stats', [
                'word_groups_count' => 2,
                'group_collections_count' => 2,
                'words_count' => 2,
                'upcoming_games_count' => 1,
                'organized_games_count' => 1,
                'played_games_count' => 0,
            ]);
    }

    public function test_returns_404_for_unknown_user_and_removed_list_endpoints(): void
    {
        $alice = User::factory()->create();
        $viewer = User::factory()->create();

        $this->actingAs($viewer)->getJson('/api/users/not-a-uuid')->assertNotFound();
        $this->actingAs($viewer)->getJson("/api/users/{$alice->id}/word-groups")->assertNotFound();
        $this->actingAs($viewer)->getJson("/api/users/{$alice->id}/group-collections")->assertNotFound();
    }
}
