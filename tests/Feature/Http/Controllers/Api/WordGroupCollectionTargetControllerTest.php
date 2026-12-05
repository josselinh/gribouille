<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\Locale;
use App\Enums\ShareType;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WordGroupCollectionTargetControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_401_for_guest(): void
    {
        $wordGroup = WordGroup::factory()->public()->create();

        $this->getJson("/api/word-groups/{$wordGroup->id}/collection-targets")->assertUnauthorized();
    }

    public function test_returns_404_for_a_private_group_of_another_user(): void
    {
        $wordGroup = WordGroup::factory()->private()->create();

        $this->actingAs(User::factory()->create())
            ->getJson("/api/word-groups/{$wordGroup->id}/collection-targets")
            ->assertNotFound();
    }

    public function test_lists_the_collections_open_to_the_user_in_the_group_language_most_recently_updated_first(): void
    {
        $user = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->inLanguage(Locale::Fr)->create();
        $olderCollection = $this->travelTo(now()->subDay(), fn () => GroupCollection::factory()->public()->openToContributions()->inLanguage(Locale::Fr)->create());
        $ownCollection = GroupCollection::factory()->createdBy($user)->inLanguage(Locale::Fr)->create();
        $membersOnlyCollection = $this->travelTo(now()->subDays(2), fn () => GroupCollection::factory()->openToMembersOnly()->inLanguage(Locale::Fr)->create());
        $membersOnlyCollection->members()->attach($user);
        GroupCollection::factory()->openToMembersOnly()->inLanguage(Locale::Fr)->create();
        GroupCollection::factory()->public()->closedToContributions()->inLanguage(Locale::Fr)->create();
        GroupCollection::factory()->private()->openToContributions()->inLanguage(Locale::Fr)->create();
        GroupCollection::factory()->createdBy($user)->inLanguage(Locale::En)->create();

        $this->actingAs($user)
            ->getJson("/api/word-groups/{$wordGroup->id}/collection-targets")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$ownCollection->id, $olderCollection->id, $membersOnlyCollection->id])
            ->assertJsonPath('meta.total', 3);
    }

    public function test_finds_a_private_collection_shared_with_the_user_while_it_is_open_to_their_contributions(): void
    {
        $user = User::factory()->create();
        $wordGroup = WordGroup::factory()->createdBy($user)->create();
        $sharedCollection = GroupCollection::factory()->private()->openToContributions()->create(['name' => 'Shared']);
        $sharedCollection->members()->attach($user);
        $closedSharedCollection = GroupCollection::factory()->private()->closedToContributions()->create(['name' => 'Shared closed']);
        $closedSharedCollection->members()->attach($user);
        $viewSharedCollection = GroupCollection::factory()->private()->openToContributions()->create(['name' => 'Shared to view']);
        $viewSharedCollection->members()->attach($user, ['share_type' => ShareType::View->value]);

        $this->actingAs($user)
            ->getJson("/api/word-groups/{$wordGroup->id}/collection-targets")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$sharedCollection->id]);
    }

    public function test_searches_by_name_with_the_names_starting_with_the_search_first(): void
    {
        $user = User::factory()->create();
        $wordGroup = WordGroup::factory()->createdBy($user)->create();
        $containing = GroupCollection::factory()->createdBy($user)->create(['name' => 'Farm animals']);
        $starting = $this->travelTo(now()->subDay(), fn () => GroupCollection::factory()->createdBy($user)->create(['name' => 'Animals']));
        GroupCollection::factory()->createdBy($user)->create(['name' => 'Fruits']);

        $this->actingAs($user)
            ->getJson("/api/word-groups/{$wordGroup->id}/collection-targets?q=anim")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$starting->id, $containing->id]);
    }

    public function test_filters_the_collections_by_owner_and_favorites_like_the_explorer(): void
    {
        $user = User::factory()->create();
        $wordGroup = WordGroup::factory()->createdBy($user)->create();
        $ownCollection = GroupCollection::factory()->createdBy($user)->create();
        $othersCollection = GroupCollection::factory()->public()->openToContributions()->create();
        $user->favoriteGroupCollections()->attach($othersCollection);

        $this->actingAs($user)
            ->getJson("/api/word-groups/{$wordGroup->id}/collection-targets?owner=mine")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$ownCollection->id]);
        $this->actingAs($user)
            ->getJson("/api/word-groups/{$wordGroup->id}/collection-targets?favorites=1")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$othersCollection->id]);
    }

    public function test_paginates_the_collections(): void
    {
        $user = User::factory()->create();
        $wordGroup = WordGroup::factory()->createdBy($user)->create();
        GroupCollection::factory()->count(3)->createdBy($user)->create();

        $this->actingAs($user)
            ->getJson("/api/word-groups/{$wordGroup->id}/collection-targets?per_page=2&page=2")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_flags_the_collections_that_already_contain_the_group(): void
    {
        $user = User::factory()->create();
        $wordGroup = WordGroup::factory()->createdBy($user)->create();
        $containingCollection = GroupCollection::factory()->createdBy($user)
            ->hasAttached($wordGroup, ['added_by' => $user->id])
            ->create();
        $this->travelTo(now()->subDay(), fn () => GroupCollection::factory()->createdBy($user)->create());

        $this->actingAs($user)
            ->getJson("/api/word-groups/{$wordGroup->id}/collection-targets")
            ->assertOk()
            ->assertJsonPath('data.0.id', $containingCollection->id)
            ->assertJsonPath('data.*.contains_word_group', [true, false]);
    }

    public function test_returns_the_given_collection_only_while_the_group_can_be_added_to_it(): void
    {
        $user = User::factory()->create();
        $wordGroup = WordGroup::factory()->createdBy($user)->inLanguage(Locale::Fr)->create();
        $target = GroupCollection::factory()->public()->openToContributions()->inLanguage(Locale::Fr)->create();
        $englishCollection = GroupCollection::factory()->createdBy($user)->inLanguage(Locale::En)->create();
        $closedCollection = GroupCollection::factory()->public()->closedToContributions()->inLanguage(Locale::Fr)->create();

        $this->actingAs($user)
            ->getJson("/api/word-groups/{$wordGroup->id}/collection-targets?group_collection_id={$target->id}")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$target->id]);
        foreach ([$englishCollection, $closedCollection] as $collection) {
            $this->actingAs($user)
                ->getJson("/api/word-groups/{$wordGroup->id}/collection-targets?group_collection_id={$collection->id}")
                ->assertOk()
                ->assertJsonCount(0, 'data');
        }
    }
}
