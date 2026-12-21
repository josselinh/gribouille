<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\Visibility;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class WordGroupControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_returns_401_for_guest(): void
    {
        $this->postJson('/api/word-groups')->assertUnauthorized();
    }

    #[TestWith(['patchJson'])]
    #[TestWith(['deleteJson'])]
    public function test_changing_a_public_group_returns_401_for_guest(string $method): void
    {
        $wordGroup = WordGroup::factory()->public()->create();

        $this->{$method}("/api/word-groups/{$wordGroup->id}")->assertUnauthorized();
    }

    public function test_show_returns_public_group_to_guest_without_creator_favorite_or_actions(): void
    {
        $wordGroup = WordGroup::factory()->public()->openToContributions()->create();

        $this->getJson("/api/word-groups/{$wordGroup->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $wordGroup->id)
            ->assertJsonPath('data.accepts_contributions', true)
            ->assertJsonMissingPath('data.creator')
            ->assertJsonMissingPath('data.is_favorite')
            ->assertJsonPath('data.can', [
                'update' => false,
                'delete' => false,
                'share' => false,
                'manage_access' => false,
                'leave' => false,
                'add_word' => false,
                'manage_contributions' => false,
                'duplicate' => false,
            ]);
    }

    public function test_show_returns_404_to_guest_for_private_group(): void
    {
        $wordGroup = WordGroup::factory()->private()->create();

        $this->getJson("/api/word-groups/{$wordGroup->id}")->assertNotFound();
    }

    public function test_show_returns_404_to_unverified_creator_of_a_private_group(): void
    {
        $creator = User::factory()->unverified()->create();
        $wordGroup = WordGroup::factory()->private()->createdBy($creator)->create();

        $this->actingAs($creator)->getJson("/api/word-groups/{$wordGroup->id}")->assertNotFound();
    }

    public function test_creating_returns_403_for_unverified_user(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->postJson('/api/word-groups')
            ->assertForbidden();
    }

    public function test_store_creates_group_owned_by_current_user_and_returns_201(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/word-groups', [
            'name' => 'Animals',
            'language' => 'en',
            'visibility' => 'private',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Animals')
            ->assertJsonPath('data.visibility', 'private')
            ->assertJsonPath('data.accepts_contributions', false);
        $this->assertDatabaseHas('word_groups', [
            'id' => $response->json('data.id'),
            'name' => 'Animals',
            'visibility' => Visibility::Private->value,
            'created_by' => $user->id,
        ]);
    }

    public function test_store_with_empty_payload_returns_422_with_required_errors(): void
    {
        $response = $this->actingAs(User::factory()->create())->postJson('/api/word-groups', []);

        $response->assertUnprocessable()->assertJsonValidationErrors([
            'name' => 'The name field is required.',
            'visibility' => 'The visibility field is required.',
        ]);
    }

    public function test_store_rejects_unknown_visibility_with_422(): void
    {
        $response = $this->actingAs(User::factory()->create())->postJson('/api/word-groups', [
            'name' => 'Animals',
            'language' => 'en',
            'visibility' => 'friends',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['visibility']);
        $this->assertDatabaseCount('word_groups', 0);
    }

    public function test_show_returns_public_group_of_another_user_with_restricted_abilities(): void
    {
        $wordGroup = WordGroup::factory()->public()->openToContributions()->create();

        $response = $this->actingAs(User::factory()->create())->getJson("/api/word-groups/{$wordGroup->id}");

        $response->assertOk()
            ->assertJsonPath('data.id', $wordGroup->id)
            ->assertJsonPath('data.creator', ['id' => $wordGroup->creator->id, 'name' => $wordGroup->creator->name])
            ->assertJsonPath('data.can', ['update' => false, 'delete' => false, 'share' => false, 'manage_access' => false, 'leave' => false, 'add_word' => true, 'manage_contributions' => false, 'duplicate' => true]);
    }

    public function test_show_returns_404_for_private_group_of_another_user(): void
    {
        $wordGroup = WordGroup::factory()->private()->create();

        $this->actingAs(User::factory()->create())
            ->getJson("/api/word-groups/{$wordGroup->id}")
            ->assertNotFound();
    }

    public function test_show_returns_404_for_malformed_id(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/word-groups/not-a-uuid')
            ->assertNotFound();
    }

    public function test_update_renames_group_and_changes_visibility_for_its_creator(): void
    {
        $user = User::factory()->create();
        $wordGroup = WordGroup::factory()->private()->createdBy($user)->create();

        $response = $this->actingAs($user)->patchJson("/api/word-groups/{$wordGroup->id}", [
            'name' => 'Farm animals',
            'visibility' => 'public',
        ]);

        $response->assertOk()->assertJsonPath('data.name', 'Farm animals');
        $this->assertSame(Visibility::Public, $wordGroup->fresh()->visibility);
    }

    public function test_update_returns_403_for_another_user_on_public_group(): void
    {
        $wordGroup = WordGroup::factory()->public()->create(['name' => 'Animals']);

        $this->actingAs(User::factory()->create())
            ->patchJson("/api/word-groups/{$wordGroup->id}", ['name' => 'Hacked', 'visibility' => 'public'])
            ->assertForbidden();

        $this->assertSame('Animals', $wordGroup->fresh()->name);
    }

    public function test_update_with_empty_payload_returns_422(): void
    {
        $user = User::factory()->create();
        $wordGroup = WordGroup::factory()->createdBy($user)->create();

        $this->actingAs($user)
            ->patchJson("/api/word-groups/{$wordGroup->id}", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'visibility']);
    }

    public function test_store_and_update_set_whether_the_group_accepts_contributions(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/word-groups', [
            'name' => 'Animals',
            'language' => 'en',
            'visibility' => 'public',
            'accepts_contributions' => false,
        ]);

        $response->assertCreated()->assertJsonPath('data.accepts_contributions', false);
        $wordGroup = WordGroup::findOrFail($response->json('data.id'));
        $this->assertFalse($wordGroup->accepts_contributions);

        $this->actingAs($user)
            ->patchJson("/api/word-groups/{$wordGroup->id}", ['name' => 'Animals', 'visibility' => 'public', 'accepts_contributions' => true])
            ->assertOk()
            ->assertJsonPath('data.accepts_contributions', true);
        $this->assertTrue($wordGroup->fresh()->accepts_contributions);

        $this->actingAs($user)
            ->patchJson("/api/word-groups/{$wordGroup->id}", ['name' => 'Animals', 'visibility' => 'public', 'contributions_members_only' => true])
            ->assertOk()
            ->assertJsonPath('data.contributions_members_only', true)
            ->assertJsonPath('data.can.share', true);
        $this->assertTrue($wordGroup->fresh()->contributions_members_only);
    }

    public function test_destroy_deletes_group_with_its_words_and_may_leave_a_collection_empty(): void
    {
        $creator = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->createdBy($creator)->create();
        $word = Word::factory()->for($wordGroup)->create();
        $collectionOfAnotherUser = GroupCollection::factory()->hasAttached($wordGroup)->create();

        $this->actingAs($creator)
            ->deleteJson("/api/word-groups/{$wordGroup->id}")
            ->assertNoContent();

        $this->assertModelMissing($wordGroup);
        $this->assertModelMissing($word);
        $this->assertModelExists($collectionOfAnotherUser);

        $this->actingAs($collectionOfAnotherUser->creator)
            ->getJson("/api/group-collections/{$collectionOfAnotherUser->id}")
            ->assertOk()
            ->assertJsonPath('data.word_groups', [])
            ->assertJsonMissingPath('data.hidden_word_groups_count');
    }

    public function test_destroy_returns_403_for_another_user_on_public_group(): void
    {
        $wordGroup = WordGroup::factory()->public()->openToContributions()->create();

        $this->actingAs(User::factory()->create())
            ->deleteJson("/api/word-groups/{$wordGroup->id}")
            ->assertForbidden();

        $this->assertModelExists($wordGroup);
    }

    public function test_destroy_returns_404_for_private_group_of_another_user(): void
    {
        $wordGroup = WordGroup::factory()->private()->create();

        $this->actingAs(User::factory()->create())
            ->deleteJson("/api/word-groups/{$wordGroup->id}")
            ->assertNotFound();

        $this->assertModelExists($wordGroup);
    }

    public function test_index_returns_visible_word_groups_for_given_ids_with_word_counts(): void
    {
        $user = User::factory()->create();
        $publicGroup = WordGroup::factory()->public()->has(Word::factory()->count(2))->create(['name' => 'Animals']);
        $ownPrivateGroup = WordGroup::factory()->private()->createdBy($user)->has(Word::factory()->count(1))->create(['name' => 'Mine']);
        $hiddenPrivateGroup = WordGroup::factory()->private()->create(['name' => 'Secret']);

        $query = http_build_query(['ids' => [$publicGroup->id, $ownPrivateGroup->id, $hiddenPrivateGroup->id]]);

        $this->actingAs($user)
            ->getJson("/api/word-groups?{$query}")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $publicGroup->id)
            ->assertJsonPath('data.0.words_count', 2)
            ->assertJsonPath('data.1.id', $ownPrivateGroup->id)
            ->assertJsonPath('data.1.words_count', 1);

        $this->getJson('/api/word-groups')->assertUnprocessable()->assertJsonValidationErrors(['ids']);
    }
}
