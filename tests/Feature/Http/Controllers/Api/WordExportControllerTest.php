<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\Locale;
use App\Enums\WordVote;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WordExportControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_word_group_export_is_allowed_to_guest_for_a_public_group(): void
    {
        $wordGroup = WordGroup::factory()->public()->create();
        Word::factory()->for($wordGroup)->create(['name' => 'cat']);

        $this->getJson("/api/word-groups/{$wordGroup->id}/export")->assertOk()->assertExactJson(['data' => [['name' => 'cat', 'score' => 0]]]);
    }

    public function test_word_group_export_returns_404_to_guest_for_private_group(): void
    {
        $wordGroup = WordGroup::factory()->private()->create();

        $this->getJson("/api/word-groups/{$wordGroup->id}/export")->assertNotFound();
    }

    public function test_word_groups_export_returns_the_requested_groups_the_user_sees_sorted_by_name(): void
    {
        $user = User::factory()->create();
        $pets = WordGroup::factory()->public()->inLanguage(Locale::Fr)->create(['name' => 'Pets']);
        $own = WordGroup::factory()->private()->createdBy($user)->create(['name' => 'Mine']);
        $hidden = WordGroup::factory()->private()->create();
        Word::factory()->for($pets)->create(['name' => 'chat']);
        Word::factory()->for($hidden)->create(['name' => 'secret']);
        $query = http_build_query(['ids' => [$pets->id, $own->id, $hidden->id, fake()->uuid()]]);

        $this->actingAs($user)->getJson("/api/export/word-groups?{$query}")
            ->assertOk()
            ->assertJsonPath('data.word_groups.*.id', [$own->id, $pets->id])
            ->assertJsonPath('data.word_groups.*.language', ['en', 'fr'])
            ->assertJsonPath('data.word_groups.*.words', [[], [['name' => 'chat', 'score' => 0]]]);
    }

    public function test_word_groups_export_describes_each_group_for_its_card(): void
    {
        $creator = User::factory()->create(['name' => 'Jane']);
        $wordGroup = WordGroup::factory()->public()->createdBy($creator)->create();
        Word::factory()->count(2)->for($wordGroup)->create();
        $query = http_build_query(['ids' => [$wordGroup->id]]);

        $this->actingAs(User::factory()->create())->getJson("/api/export/word-groups?{$query}")
            ->assertJsonPath('data.word_groups.0.visibility', 'public')
            ->assertJsonPath('data.word_groups.0.creator.name', 'Jane')
            ->assertJsonPath('data.word_groups.0.words_count', 2)
            ->assertJsonPath('data.word_groups.0.is_favorite', false);
    }

    public function test_word_groups_export_shows_the_public_groups_only_to_guests_and_validates_the_ids(): void
    {
        $public = WordGroup::factory()->public()->create();
        $private = WordGroup::factory()->private()->create();
        $query = http_build_query(['ids' => [$public->id, $private->id]]);

        $this->getJson("/api/export/word-groups?{$query}")->assertOk()->assertJsonPath('data.word_groups.*.id', [$public->id]);
        $this->getJson('/api/export/word-groups')->assertJsonValidationErrors(['ids']);
        $this->getJson('/api/export/word-groups?ids[]=not-a-uuid')->assertJsonValidationErrors(['ids.0']);
    }

    public function test_group_collection_export_returns_the_public_groups_only_to_guest(): void
    {
        $publicGroup = WordGroup::factory()->public()->create(['name' => 'Pets']);
        $privateGroup = WordGroup::factory()->private()->create();
        Word::factory()->for($publicGroup)->create(['name' => 'cat']);
        Word::factory()->for($privateGroup)->create(['name' => 'secret']);
        $groupCollection = GroupCollection::factory()->public()->hasAttached([$publicGroup, $privateGroup])->create();

        $this->getJson("/api/group-collections/{$groupCollection->id}/export")
            ->assertOk()
            ->assertExactJson(['data' => ['word_groups' => [['id' => $publicGroup->id, 'name' => 'Pets', 'words' => [['name' => 'cat', 'score' => 0]]]]]]);
    }

    public function test_group_collection_export_returns_404_to_guest_for_private_collection(): void
    {
        $groupCollection = GroupCollection::factory()->private()->create();

        $this->getJson("/api/group-collections/{$groupCollection->id}/export")->assertNotFound();
    }

    public function test_word_group_export_returns_every_word_of_the_group_sorted_by_name(): void
    {
        $wordGroup = WordGroup::factory()->public()->create();
        Word::factory()->for($wordGroup)->create(['name' => 'zebra']);
        Word::factory()->for($wordGroup)->create(['name' => 'cat']);
        Word::factory()->count(25)->for($wordGroup)->create();
        Word::factory()->create(['name' => 'other group']);

        $response = $this->actingAs(User::factory()->create())->getJson("/api/word-groups/{$wordGroup->id}/export");

        $response->assertOk()->assertJsonCount(27, 'data');
        $names = $response->collect('data')->pluck('name');
        $this->assertContains('cat', $names);
        $this->assertNotContains('other group', $names);
        $this->assertSame($wordGroup->words()->orderBy('name')->pluck('name')->all(), $names->all());
    }

    public function test_word_group_export_returns_the_score_of_each_word(): void
    {
        $wordGroup = WordGroup::factory()->public()->openToContributions()->create();
        $disliked = Word::factory()->for($wordGroup)->create(['name' => 'cat']);
        $liked = Word::factory()->for($wordGroup)->create(['name' => 'zebra']);
        foreach (range(1, 6) as $ignored) {
            $disliked->voteFor(User::factory()->create(), WordVote::Down);
        }
        foreach (range(1, 5) as $ignored) {
            $disliked->voteFor(User::factory()->create(), WordVote::Up);
        }
        $liked->voteFor(User::factory()->create(), WordVote::Up);

        $this->getJson("/api/word-groups/{$wordGroup->id}/export")
            ->assertOk()
            ->assertExactJson(['data' => [['name' => 'cat', 'score' => -1], ['name' => 'zebra', 'score' => 1]]]);
    }

    public function test_group_collection_export_returns_the_score_of_each_word(): void
    {
        $wordGroup = WordGroup::factory()->public()->openToContributions()->create();
        Word::factory()->for($wordGroup)->create(['name' => 'cat'])->voteFor(User::factory()->create(), WordVote::Down);
        $groupCollection = GroupCollection::factory()->public()->hasAttached($wordGroup)->create();

        $this->actingAs(User::factory()->create())
            ->getJson("/api/group-collections/{$groupCollection->id}/export")
            ->assertOk()
            ->assertJsonPath('data.word_groups.0.words', [['name' => 'cat', 'score' => -1]]);
    }

    public function test_word_group_export_returns_404_for_private_group_of_another_user(): void
    {
        $wordGroup = WordGroup::factory()->private()->create();

        $this->actingAs(User::factory()->create())
            ->getJson("/api/word-groups/{$wordGroup->id}/export")
            ->assertNotFound();
    }

    public function test_word_group_export_is_allowed_to_members_of_a_private_group(): void
    {
        $member = User::factory()->create();
        $wordGroup = WordGroup::factory()->private()->openToContributions()->create();
        $wordGroup->members()->attach($member);
        Word::factory()->for($wordGroup)->create(['name' => 'cat']);

        $this->actingAs($member)
            ->getJson("/api/word-groups/{$wordGroup->id}/export")
            ->assertOk()
            ->assertExactJson(['data' => [['name' => 'cat', 'score' => 0]]]);
    }

    public function test_group_collection_export_returns_visible_groups_only_with_their_words_sorted_by_name(): void
    {
        $user = User::factory()->create();
        $firstGroup = WordGroup::factory()->public()->create(['name' => 'Pets']);
        $secondGroup = WordGroup::factory()->createdBy($user)->private()->create(['name' => 'Forest']);
        $hiddenGroup = WordGroup::factory()->private()->openToContributions()->create();
        Word::factory()->for($firstGroup)->create(['name' => 'cat']);
        Word::factory()->for($secondGroup)->create(['name' => 'bark']);
        Word::factory()->for($secondGroup)->create(['name' => 'cat']);
        Word::factory()->for($hiddenGroup)->create(['name' => 'secret']);
        $groupCollection = GroupCollection::factory()->public()
            ->hasAttached([$firstGroup, $secondGroup, $hiddenGroup])
            ->create();

        $this->actingAs($user)
            ->getJson("/api/group-collections/{$groupCollection->id}/export")
            ->assertOk()
            ->assertExactJson(['data' => ['word_groups' => [
                ['id' => $secondGroup->id, 'name' => 'Forest', 'words' => [['name' => 'bark', 'score' => 0], ['name' => 'cat', 'score' => 0]]],
                ['id' => $firstGroup->id, 'name' => 'Pets', 'words' => [['name' => 'cat', 'score' => 0]]],
            ]]]);
    }

    public function test_group_collection_export_returns_404_for_private_collection_of_another_user(): void
    {
        $groupCollection = GroupCollection::factory()->private()->create();

        $this->actingAs(User::factory()->create())
            ->getJson("/api/group-collections/{$groupCollection->id}/export")
            ->assertNotFound();
    }
}
