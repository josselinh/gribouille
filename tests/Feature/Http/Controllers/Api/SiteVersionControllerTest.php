<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\Locale;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteVersionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_counts_the_public_groups_and_collections_of_each_language_for_a_guest(): void
    {
        WordGroup::factory()->public()->inLanguage(Locale::Fr)->count(2)->create();
        GroupCollection::factory()->public()->inLanguage(Locale::Fr)->create();
        WordGroup::factory()->public()->inLanguage(Locale::En)->create();
        WordGroup::factory()->private()->inLanguage(Locale::En)->create();

        $this->getJson('/api/site-versions')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['language' => 'fr', 'lists_count' => 3],
                ['language' => 'en', 'lists_count' => 1],
                ['language' => 'de', 'lists_count' => 0],
            ]]);
    }

    public function test_also_counts_the_private_lists_a_user_can_see_but_not_those_of_others(): void
    {
        $user = User::factory()->create();
        WordGroup::factory()->private()->createdBy($user)->inLanguage(Locale::De)->create();
        WordGroup::factory()->private()->inLanguage(Locale::De)->create();

        $this->actingAs($user)
            ->getJson('/api/site-versions')
            ->assertOk()
            ->assertJsonPath('data.2', ['language' => 'de', 'lists_count' => 1]);
    }
}
