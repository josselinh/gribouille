<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\Locale;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteVersionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_counts_the_public_groups_and_their_words_of_each_language_for_a_guest(): void
    {
        $frenchGroup = WordGroup::factory()->public()->inLanguage(Locale::Fr)->create();
        Word::factory()->count(3)->create(['word_group_id' => $frenchGroup->id]);
        WordGroup::factory()->public()->inLanguage(Locale::Fr)->create();
        WordGroup::factory()->public()->inLanguage(Locale::En)->create();
        $privateGroup = WordGroup::factory()->private()->inLanguage(Locale::En)->create();
        Word::factory()->create(['word_group_id' => $privateGroup->id]);

        $this->getJson('/api/site-versions')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['language' => 'fr', 'word_groups_count' => 2, 'words_count' => 3],
                ['language' => 'en', 'word_groups_count' => 1, 'words_count' => 0],
                ['language' => 'de', 'word_groups_count' => 0, 'words_count' => 0],
            ]]);
    }

    public function test_does_not_count_collections(): void
    {
        GroupCollection::factory()->public()->inLanguage(Locale::De)->create();

        $this->getJson('/api/site-versions')
            ->assertOk()
            ->assertJsonPath('data.2.word_groups_count', 0);
    }

    public function test_also_counts_the_private_groups_a_user_can_see_but_not_those_of_others(): void
    {
        $user = User::factory()->create();
        WordGroup::factory()->private()->createdBy($user)->inLanguage(Locale::De)->create();
        WordGroup::factory()->private()->inLanguage(Locale::De)->create();

        $this->actingAs($user)
            ->getJson('/api/site-versions')
            ->assertOk()
            ->assertJsonPath('data.2.word_groups_count', 1);
    }
}
