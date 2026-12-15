<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\Locale;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserProfileControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_returns_the_name_and_public_stats_without_the_email(): void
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
                    'stats' => [
                        'word_groups_count' => 0,
                        'group_collections_count' => 0,
                        'organized_games_count' => 0,
                        'played_games_count' => 0,
                    ],
                ],
            ]);
    }

    public function test_show_counts_only_visible_items_and_public_games(): void
    {
        $viewer = User::factory()->create();
        $alice = User::factory()->create(['name' => 'Alice']);

        $publicGroup = WordGroup::factory()->public()->createdBy($alice)->create();
        WordGroup::factory()->private()->createdBy($alice)->create();
        $sharedGroup = WordGroup::factory()->private()->openToContributions()->createdBy($alice)->create();
        $sharedGroup->members()->attach($viewer);

        GroupCollection::factory()->public()->createdBy($alice)->create();
        GroupCollection::factory()->private()->createdBy($alice)->create();

        Game::factory()->on($publicGroup)->organizedBy($alice)->create();
        Game::factory()->on($publicGroup)->private()->organizedBy($alice)->create();
        Game::factory()->on($publicGroup)->cancelled()->organizedBy($alice)->create();

        $playedGame = Game::factory()->past()->create();
        $play = GamePlay::factory()->for($playedGame)->create();
        $play->participants()->attach($alice->id, ['score' => 100, 'turn_order' => 1]);

        $excludedGame = Game::factory()->past()->create();
        $excludedPlay = GamePlay::factory()->for($excludedGame)->create();
        $excludedPlay->participants()->attach($alice->id, ['score' => 0, 'turn_order' => 1, 'excluded_at' => now()]);

        $this->actingAs($viewer)
            ->getJson("/api/users/{$alice->id}")
            ->assertOk()
            ->assertJsonPath('data.stats', [
                'word_groups_count' => 2,
                'group_collections_count' => 1,
                'organized_games_count' => 1,
                'played_games_count' => 1,
            ]);
    }

    public function test_returns_404_for_unknown_user(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/users/not-a-uuid')->assertNotFound();
    }

    public function test_word_groups_lists_the_users_public_groups_and_private_groups_shared_with_the_viewer(): void
    {
        $viewer = User::factory()->create();
        $alice = User::factory()->create();
        $publicGroup = WordGroup::factory()->public()->createdBy($alice)->create(['updated_at' => now()]);
        $sharedGroup = WordGroup::factory()->private()->openToContributions()->createdBy($alice)->create(['updated_at' => now()->subDay()]);
        $sharedGroup->members()->attach($viewer);
        $groupHiddenInASharedCollection = WordGroup::factory()->private()->openToContributions()->createdBy($alice)->create(['updated_at' => now()->subDays(2)]);
        GroupCollection::factory()->private()->openToContributions()->createdBy($alice)->hasAttached($groupHiddenInASharedCollection)->create()
            ->members()->attach($viewer);
        WordGroup::factory()->private()->openToContributions()->createdBy($alice)->create();
        WordGroup::factory()->public()->create();

        $this->actingAs($viewer)
            ->getJson("/api/users/{$alice->id}/word-groups")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$publicGroup->id, $sharedGroup->id])
            ->assertJsonPath('data.0.words_count', 0)
            ->assertJsonPath('data.0.is_favorite', false);
    }

    public function test_lists_the_items_of_one_language_when_asked(): void
    {
        $alice = User::factory()->create();
        $frenchGroup = WordGroup::factory()->public()->inLanguage(Locale::Fr)->createdBy($alice)->create();
        WordGroup::factory()->public()->createdBy($alice)->create();
        $germanCollection = GroupCollection::factory()->public()->inLanguage(Locale::De)->createdBy($alice)->create();
        GroupCollection::factory()->public()->createdBy($alice)->create();

        $this->actingAs(User::factory()->create())->getJson("/api/users/{$alice->id}/word-groups?language=fr")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$frenchGroup->id]);
        $this->actingAs(User::factory()->create())->getJson("/api/users/{$alice->id}/group-collections?language=de")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$germanCollection->id]);
    }

    public function test_group_collections_lists_the_users_public_and_shared_collections(): void
    {
        $viewer = User::factory()->create();
        $alice = User::factory()->create();
        $publicCollection = GroupCollection::factory()->public()->createdBy($alice)->create(['updated_at' => now()]);
        $sharedCollection = GroupCollection::factory()->private()->openToContributions()->createdBy($alice)->create(['updated_at' => now()->subDay()]);
        $sharedCollection->members()->attach($viewer);
        GroupCollection::factory()->private()->openToContributions()->createdBy($alice)->create();

        $this->actingAs($viewer)
            ->getJson("/api/users/{$alice->id}/group-collections")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$publicCollection->id, $sharedCollection->id]);
    }

    public function test_group_collections_count_only_the_groups_the_viewer_can_see(): void
    {
        $viewer = User::factory()->create();
        $alice = User::factory()->create();
        GroupCollection::factory()->public()->createdBy($alice)
            ->hasAttached([WordGroup::factory()->public()->create(), WordGroup::factory()->private()->createdBy($alice)->create()])
            ->create();

        $this->actingAs($viewer)->getJson("/api/users/{$alice->id}/group-collections")->assertJsonPath('data.0.word_groups_count', 1);
        $this->actingAs($alice)->getJson("/api/users/{$alice->id}/group-collections")->assertJsonPath('data.0.word_groups_count', 1);
    }

    public function test_own_page_lists_only_public_items_as_the_others_see_them(): void
    {
        $alice = User::factory()->create();
        $publicGroup = WordGroup::factory()->public()->createdBy($alice)->create();
        WordGroup::factory()->private()->createdBy($alice)->create();
        $publicCollection = GroupCollection::factory()->public()->createdBy($alice)->create();
        GroupCollection::factory()->private()->createdBy($alice)->create();

        $this->actingAs($alice)
            ->getJson("/api/users/{$alice->id}/word-groups")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$publicGroup->id])
            ->assertJsonPath('data.0.is_favorite', false);

        $this->actingAs($alice)
            ->getJson("/api/users/{$alice->id}/group-collections")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$publicCollection->id]);
    }
}
