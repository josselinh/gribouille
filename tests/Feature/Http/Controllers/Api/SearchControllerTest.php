<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\Locale;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SearchControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_word_groups_returns_only_public_groups_to_guest_without_creator_or_favorite(): void
    {
        $publicGroup = WordGroup::factory()->public()->create(['name' => 'Famous cats']);
        WordGroup::factory()->private()->create(['name' => 'Secret cats']);

        $response = $this->getJson('/api/search/word-groups?q=cat');

        $response->assertOk()
            ->assertJsonPath('data.*.id', [$publicGroup->id])
            ->assertJsonMissingPath('data.0.creator')
            ->assertJsonMissingPath('data.0.is_favorite')
            ->assertJsonPath('data.0.can.update', false);
    }

    public function test_group_collections_returns_only_public_collections_to_guest(): void
    {
        $publicCollection = GroupCollection::factory()->public()->create();
        GroupCollection::factory()->private()->create();

        $this->getJson('/api/search/group-collections')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$publicCollection->id])
            ->assertJsonMissingPath('data.0.creator');
    }

    public function test_treats_unverified_user_as_guest(): void
    {
        $user = User::factory()->unverified()->create();
        WordGroup::factory()->private()->createdBy($user)->create();

        $this->actingAs($user)->getJson('/api/search/word-groups')->assertOk()->assertJsonCount(0, 'data');
    }

    #[TestWith(['mine'])]
    #[TestWith(['others'])]
    #[TestWith(['favorites'])]
    #[TestWith(['shared'])]
    public function test_rejects_the_show_filter_from_guest_with_422(string $show): void
    {
        $this->getJson("/api/search/word-groups?show={$show}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['show' => 'Log in to use this filter.']);
    }

    public function test_word_groups_returns_own_and_public_groups_matching_the_name_but_not_private_groups_of_others(): void
    {
        $user = User::factory()->create();
        $ownPrivateGroup = WordGroup::factory()->private()->createdBy($user)->create(['name' => 'My cats']);
        $publicGroup = WordGroup::factory()->public()->create(['name' => 'Famous cats']);
        WordGroup::factory()->private()->create(['name' => 'Secret cats']);
        WordGroup::factory()->public()->create(['name' => 'Dogs']);

        $response = $this->actingAs($user)->getJson('/api/search/word-groups?q=cat');

        $response->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertEqualsCanonicalizing([$ownPrivateGroup->id, $publicGroup->id], $response->json('data.*.id'));
    }

    public function test_word_groups_lists_names_starting_with_the_search_first_then_most_recently_updated(): void
    {
        $user = User::factory()->create();
        $containsRecent = WordGroup::factory()->public()->create(['name' => 'The cat in the hat', 'updated_at' => now()]);
        $startsOld = WordGroup::factory()->public()->create(['name' => 'Cats', 'updated_at' => now()->subWeek()]);
        $startsRecent = WordGroup::factory()->public()->create(['name' => 'Catnip', 'updated_at' => now()->subDay()]);

        $this->actingAs($user)
            ->getJson('/api/search/word-groups?q=cat')
            ->assertJsonPath('data.*.id', [$startsRecent->id, $startsOld->id, $containsRecent->id]);
    }

    public function test_word_groups_include_creator_and_words_count(): void
    {
        $creator = User::factory()->create(['name' => 'Bob']);
        $wordGroup = WordGroup::factory()->public()->createdBy($creator)->create();
        Word::factory()->count(3)->for($wordGroup)->create();

        $this->actingAs(User::factory()->create())
            ->getJson('/api/search/word-groups')
            ->assertJsonPath('data.0.creator', ['id' => $creator->id, 'name' => 'Bob'])
            ->assertJsonPath('data.0.words_count', 3);
    }

    public function test_word_groups_show_own_groups_or_other_users_groups(): void
    {
        $user = User::factory()->create();
        $ownGroup = WordGroup::factory()->createdBy($user)->create();
        $otherUsersGroup = WordGroup::factory()->public()->create();

        $this->actingAs($user)->getJson('/api/search/word-groups?show=mine')->assertJsonPath('data.*.id', [$ownGroup->id]);
        $this->actingAs($user)->getJson('/api/search/word-groups?show=others')->assertJsonPath('data.*.id', [$otherUsersGroup->id]);
    }

    public function test_word_groups_show_favorites_still_visible_most_recently_favorited_first(): void
    {
        $user = User::factory()->create();
        $favoritedLongAgo = WordGroup::factory()->public()->create(['updated_at' => now()]);
        $favoritedRecently = WordGroup::factory()->public()->create(['updated_at' => now()->subMonth()]);
        $favoriteMadePrivate = WordGroup::factory()->private()->create();
        WordGroup::factory()->public()->create();
        $user->favoriteWordGroups()->attach($favoritedLongAgo, ['created_at' => now()->subWeek()]);
        $user->favoriteWordGroups()->attach($favoritedRecently, ['created_at' => now()]);
        $user->favoriteWordGroups()->attach($favoriteMadePrivate);

        $this->actingAs($user)->getJson('/api/search/word-groups?show=favorites')
            ->assertJsonPath('data.*.id', [$favoritedRecently->id, $favoritedLongAgo->id])
            ->assertJsonPath('data.0.is_favorite', true);
        $this->actingAs($user)->getJson('/api/search/word-groups?show=favorites&sort=favorited&direction=asc')
            ->assertJsonPath('data.*.id', [$favoritedLongAgo->id, $favoritedRecently->id]);
    }

    public function test_group_collections_show_those_shared_with_the_user_most_recently_shared_first(): void
    {
        $user = User::factory()->create();
        $sharedLongAgo = GroupCollection::factory()->private()->openToContributions()->create(['updated_at' => now()]);
        $sharedRecently = GroupCollection::factory()->openToMembersOnly()->create(['updated_at' => now()->subMonth()]);
        $closedToContributions = GroupCollection::factory()->private()->closedToContributions()->create();
        GroupCollection::factory()->public()->create();
        $sharedLongAgo->members()->attach($user, ['created_at' => now()->subWeek()]);
        $sharedRecently->members()->attach($user, ['created_at' => now()]);
        $closedToContributions->members()->attach($user, ['created_at' => now()->subMonth(), 'share_type' => 'view']);

        $this->actingAs($user)->getJson('/api/search/group-collections?show=shared')
            ->assertJsonPath('data.*.id', [$sharedRecently->id, $sharedLongAgo->id, $closedToContributions->id]);
    }

    #[TestWith(['show=all&sort=favorited'])]
    #[TestWith(['show=favorites&sort=shared'])]
    #[TestWith(['sort=shared'])]
    #[TestWith(['show=favorites&sort=popular'])]
    #[TestWith(['show=shared&sort=largest'])]
    public function test_rejects_a_sort_the_list_does_not_offer_with_422(string $query): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson("/api/search/word-groups?{$query}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort']);
    }

    public function test_word_groups_sort_by_popularity_then_most_recently_updated_for_guests_too(): void
    {
        $unfavoritedRecent = WordGroup::factory()->public()->create(['updated_at' => now()]);
        $favoritedOnce = WordGroup::factory()->public()->create(['updated_at' => now()->subWeek()]);
        $favoritedTwice = WordGroup::factory()->public()->create(['updated_at' => now()->subMonth()]);
        $favoritedOnce->favoritedBy()->attach(User::factory()->create());
        $favoritedTwice->favoritedBy()->attach(User::factory()->count(2)->create());

        $this->getJson('/api/search/word-groups?sort=popular')
            ->assertJsonPath('data.*.id', [$favoritedTwice->id, $favoritedOnce->id, $unfavoritedRecent->id]);
    }

    public function test_word_groups_sort_by_words_count_for_guests_too(): void
    {
        $smallGroup = WordGroup::factory()->public()->create(['updated_at' => now()]);
        $largeGroup = WordGroup::factory()->public()->create(['updated_at' => now()->subWeek()]);
        Word::factory()->count(3)->for($largeGroup)->create();
        Word::factory()->for($smallGroup)->create();

        $this->getJson('/api/search/word-groups?sort=largest')
            ->assertJsonPath('data.*.id', [$largeGroup->id, $smallGroup->id]);
    }

    public function test_word_groups_sort_by_name_after_the_name_relevance(): void
    {
        $user = User::factory()->create();
        $containsA = WordGroup::factory()->public()->create(['name' => 'Alley cat']);
        $startsZ = WordGroup::factory()->public()->create(['name' => 'Cats zone']);
        $startsA = WordGroup::factory()->public()->create(['name' => 'Cats agility']);

        $this->actingAs($user)
            ->getJson('/api/search/word-groups?q=cat&sort=name')
            ->assertJsonPath('data.*.id', [$startsA->id, $startsZ->id, $containsA->id]);
    }

    public function test_word_groups_sort_in_the_direction_given(): void
    {
        $user = User::factory()->create();
        $oldGroup = WordGroup::factory()->public()->create(['name' => 'Animals', 'updated_at' => now()->subWeek()]);
        $recentGroup = WordGroup::factory()->public()->create(['name' => 'Zoo', 'updated_at' => now()]);

        $this->actingAs($user)
            ->getJson('/api/search/word-groups?direction=asc')
            ->assertJsonPath('data.*.id', [$oldGroup->id, $recentGroup->id]);
        $this->actingAs($user)
            ->getJson('/api/search/word-groups?sort=name&direction=desc')
            ->assertJsonPath('data.*.id', [$recentGroup->id, $oldGroup->id]);
    }

    public function test_group_collections_sort_by_popularity_and_by_groups_count(): void
    {
        $user = User::factory()->create();
        $popularCollection = GroupCollection::factory()->public()->create(['updated_at' => now()->subWeek()]);
        $largeCollection = GroupCollection::factory()->public()
            ->hasAttached(WordGroup::factory()->count(3)->public()->create())
            ->create(['updated_at' => now()->subMonth()]);
        $popularCollection->favoritedBy()->attach(User::factory()->create());

        $this->actingAs($user)
            ->getJson('/api/search/group-collections?sort=popular')
            ->assertJsonPath('data.*.id', [$popularCollection->id, $largeCollection->id]);
        $this->actingAs($user)
            ->getJson('/api/search/group-collections?sort=largest')
            ->assertJsonPath('data.*.id', [$largeCollection->id, $popularCollection->id]);
    }

    public function test_treats_like_wildcards_as_literal_characters(): void
    {
        $user = User::factory()->create();
        WordGroup::factory()->createdBy($user)->create(['name' => 'Fruits']);

        $this->actingAs($user)->getJson('/api/search/word-groups?q=_')->assertJsonCount(0, 'data');
    }

    public function test_paginates_with_per_page_and_keeps_filters_in_page_links(): void
    {
        $user = User::factory()->create();
        WordGroup::factory()->count(7)->createdBy($user)->create();

        $response = $this->actingAs($user)->getJson('/api/search/word-groups?show=mine&per_page=6');

        $response->assertJsonCount(6, 'data')->assertJsonPath('meta.last_page', 2);
        $this->assertStringContainsString('show=mine', $response->json('links.next'));
    }

    #[TestWith(['show=friends', 'show'])]
    #[TestWith(['per_page=100', 'per_page'])]
    #[TestWith(['sort=random', 'sort'])]
    #[TestWith(['direction=up', 'direction'])]
    public function test_rejects_invalid_filters_with_422(string $query, string $field): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson("/api/search/word-groups?{$query}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);
    }

    public function test_group_collections_returns_matching_visible_collections_with_creator_and_groups_count(): void
    {
        $user = User::factory()->create();
        $creator = User::factory()->create(['name' => 'Bob']);
        $publicCollection = GroupCollection::factory()->public()->createdBy($creator)
            ->hasAttached(WordGroup::factory()->count(2)->public()->createdBy($creator)->create())
            ->create(['name' => 'Cat party']);
        GroupCollection::factory()->private()->create(['name' => 'Private cats']);
        GroupCollection::factory()->public()->create(['name' => 'Dog party']);

        $this->actingAs($user)
            ->getJson('/api/search/group-collections?q=cat')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$publicCollection->id])
            ->assertJsonPath('data.0.creator.name', 'Bob')
            ->assertJsonPath('data.0.word_groups_count', 2);
    }

    public function test_group_collections_count_only_the_groups_the_user_can_see(): void
    {
        $user = User::factory()->create();
        $sharedPrivateGroup = WordGroup::factory()->private()->create();
        $sharedPrivateGroup->members()->attach($user);
        $groupCollection = GroupCollection::factory()->public()
            ->hasAttached([
                WordGroup::factory()->public()->create(),
                WordGroup::factory()->private()->createdBy($user)->create(),
                $sharedPrivateGroup,
                WordGroup::factory()->private()->create(),
            ])
            ->create();

        $this->actingAs($user)->getJson('/api/search/group-collections')
            ->assertJsonPath('data.*.id', [$groupCollection->id])
            ->assertJsonPath('data.0.word_groups_count', 3);
    }

    public function test_group_collections_count_only_the_words_of_the_groups_the_user_can_see(): void
    {
        $user = User::factory()->create();
        $publicGroup = WordGroup::factory()->public()->create();
        $ownPrivateGroup = WordGroup::factory()->private()->createdBy($user)->create();
        $hiddenGroup = WordGroup::factory()->private()->create();
        Word::factory()->count(3)->for($publicGroup)->create();
        Word::factory()->count(2)->for($ownPrivateGroup)->create();
        Word::factory()->count(4)->for($hiddenGroup)->create();
        $groupCollection = GroupCollection::factory()->public()->hasAttached([$publicGroup, $ownPrivateGroup, $hiddenGroup])->create();
        $otherGroupCollection = GroupCollection::factory()->public()->hasAttached($publicGroup)->create();

        $response = $this->actingAs($user)->getJson('/api/search/group-collections');

        $response->assertOk();
        $wordsCounts = collect($response->json('data'))->pluck('words_count', 'id');
        $this->assertSame(5, $wordsCounts[$groupCollection->id]);
        $this->assertSame(3, $wordsCounts[$otherGroupCollection->id]);
    }

    public function test_group_collections_show_own_collections(): void
    {
        $user = User::factory()->create();
        $ownCollection = GroupCollection::factory()->createdBy($user)->create();
        GroupCollection::factory()->public()->create();

        $this->actingAs($user)
            ->getJson('/api/search/group-collections?show=mine')
            ->assertJsonPath('data.*.id', [$ownCollection->id]);
    }

    public function test_filters_by_owner_and_favorites_combined_with_the_sorts_of_the_favorites(): void
    {
        $user = User::factory()->create();
        $ownFavoriteOld = WordGroup::factory()->public()->createdBy($user)->create();
        $ownFavoriteNew = WordGroup::factory()->public()->createdBy($user)->create();
        $othersFavorite = WordGroup::factory()->public()->create();
        $ownNotFavorite = WordGroup::factory()->public()->createdBy($user)->create();
        $user->favoriteWordGroups()->attach($ownFavoriteOld, ['created_at' => now()->subWeek()]);
        $user->favoriteWordGroups()->attach([$ownFavoriteNew->id, $othersFavorite->id]);

        $this->actingAs($user)->getJson('/api/search/word-groups?owner=mine&favorites=1')
            ->assertJsonPath('data.*.id', [$ownFavoriteNew->id, $ownFavoriteOld->id]);
        $this->actingAs($user)->getJson('/api/search/word-groups?owner=others&favorites=1')
            ->assertJsonPath('data.*.id', [$othersFavorite->id]);
        $this->actingAs($user)->getJson('/api/search/word-groups?owner=mine')
            ->assertJsonCount(3, 'data')
            ->assertJsonFragment(['id' => $ownNotFavorite->id]);
        $this->actingAs($user)->getJson('/api/search/word-groups?favorites=1&sort=popular')->assertJsonValidationErrors(['sort']);
    }

    public function test_guests_cannot_filter_by_owner_or_favorites(): void
    {
        $this->getJson('/api/search/word-groups?owner=mine')->assertJsonValidationErrors(['owner']);
        $this->getJson('/api/search/word-groups?favorites=1')->assertJsonValidationErrors(['favorites']);
        $this->getJson('/api/search/word-groups?owner=all&favorites=0')->assertOk();
    }

    public function test_filters_by_several_languages(): void
    {
        $french = WordGroup::factory()->public()->inLanguage(Locale::Fr)->create();
        $german = WordGroup::factory()->public()->inLanguage(Locale::De)->create();
        WordGroup::factory()->public()->inLanguage(Locale::En)->create();

        $response = $this->getJson('/api/search/word-groups?language[]=fr&language[]=de');

        $response->assertJsonCount(2, 'data');
        $this->assertEqualsCanonicalizing([$french->id, $german->id], $response->json('data.*.id'));
        $this->getJson('/api/search/word-groups?language[]=fr&language[]=xx')->assertJsonValidationErrors(['language.1']);
    }

    public function test_filters_by_creator_respecting_visibility(): void
    {
        $alice = User::factory()->create();
        $viewer = User::factory()->create();
        $alicePublicGroup = WordGroup::factory()->public()->createdBy($alice)->create();
        WordGroup::factory()->private()->createdBy($alice)->create();
        WordGroup::factory()->public()->create();
        $alicePublicCollection = GroupCollection::factory()->public()->createdBy($alice)->hasAttached($alicePublicGroup)->create();
        GroupCollection::factory()->private()->createdBy($alice)->hasAttached($alicePublicGroup)->create();
        GroupCollection::factory()->public()->create();

        $this->actingAs($viewer)
            ->getJson("/api/search/word-groups?creator={$alice->id}")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$alicePublicGroup->id]);
        $this->actingAs($viewer)
            ->getJson("/api/search/group-collections?creator={$alice->id}")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$alicePublicCollection->id]);

        $this->actingAs($alice)
            ->getJson("/api/search/word-groups?creator={$alice->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_visibility_public_returns_only_public_items_regardless_of_author(): void
    {
        $user = User::factory()->create();
        $ownPublicGroup = WordGroup::factory()->public()->createdBy($user)->create();
        $otherPublicGroup = WordGroup::factory()->public()->create();
        WordGroup::factory()->private()->createdBy($user)->create();
        $sharedPrivateGroup = WordGroup::factory()->private()->create();
        $sharedPrivateGroup->members()->attach($user);

        $ownPublicCollection = GroupCollection::factory()->public()->createdBy($user)->create();
        $otherPublicCollection = GroupCollection::factory()->public()->create();
        GroupCollection::factory()->private()->createdBy($user)->create();
        $sharedPrivateCollection = GroupCollection::factory()->private()->create();
        $sharedPrivateCollection->members()->attach($user);

        $groupsResponse = $this->actingAs($user)
            ->getJson('/api/search/word-groups?show=all&visibility=public')
            ->assertOk();
        $this->assertEqualsCanonicalizing([$ownPublicGroup->id, $otherPublicGroup->id], $groupsResponse->json('data.*.id'));

        $collectionsResponse = $this->actingAs($user)
            ->getJson('/api/search/group-collections?show=all&visibility=public')
            ->assertOk();
        $this->assertEqualsCanonicalizing([$ownPublicCollection->id, $otherPublicCollection->id], $collectionsResponse->json('data.*.id'));

        $this->actingAs($user)
            ->getJson('/api/search/word-groups?visibility=private')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['visibility']);
    }
}
