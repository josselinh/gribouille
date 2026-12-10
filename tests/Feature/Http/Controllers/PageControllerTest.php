<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\Locale;
use App\Models\Game;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_group_is_indexable_and_described_by_its_best_scored_words_in_its_language(): void
    {
        $wordGroup = WordGroup::factory()->public()->inLanguage(Locale::En)->create(['name' => 'Farm animals']);
        $voter = User::factory()->create();
        Word::factory()->for($wordGroup)->create(['name' => 'zebu'])->voters()->attach($voter, ['value' => 1]);
        foreach (['cow', 'duck', 'goat', 'hen', 'horse', 'lamb', 'pig', 'sheep'] as $name) {
            Word::factory()->for($wordGroup)->create(['name' => $name]);
        }

        $response = $this->get("/groups/{$wordGroup->id}?sort=name&page=2");

        $response->assertOk()
            ->assertSee('<title>Farm animals · Gribouille</title>', false)
            ->assertSee('<meta name="description" content="A list of 9 words to export for your games: zebu, cow, duck, goat, hen, horse, lamb, pig…">', false)
            ->assertSee('<link rel="canonical" href="'.url("/groups/{$wordGroup->id}").'">', false)
            ->assertDontSee('noindex');
    }

    public function test_public_group_without_words_is_not_indexed(): void
    {
        $wordGroup = WordGroup::factory()->public()->create();

        $this->get("/groups/{$wordGroup->id}")->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
    }

    public function test_private_group_is_not_found_for_guests_and_other_users(): void
    {
        $wordGroup = WordGroup::factory()->private()->create(['name' => 'Secret list']);
        Word::factory()->for($wordGroup)->create();

        $this->get("/groups/{$wordGroup->id}")->assertNotFound()->assertViewIs('app')->assertDontSee('Secret list');
        $this->actingAs(User::factory()->create())->get("/groups/{$wordGroup->id}")->assertNotFound()->assertDontSee('Secret list');
    }

    public function test_private_group_is_shown_to_its_creator_without_being_indexed(): void
    {
        $creator = User::factory()->create();
        $wordGroup = WordGroup::factory()->private()->createdBy($creator)->create(['name' => 'Secret list']);
        Word::factory()->for($wordGroup)->create();

        $response = $this->actingAs($creator)->get("/groups/{$wordGroup->id}");

        $response->assertOk()
            ->assertSee('<title>Secret list · Gribouille</title>', false)
            ->assertSee('<meta name="robots" content="noindex">', false);
    }

    public function test_private_group_is_not_found_for_its_creator_whose_email_is_not_verified(): void
    {
        $creator = User::factory()->unverified()->create();
        $wordGroup = WordGroup::factory()->private()->createdBy($creator)->create();

        $this->actingAs($creator)->get("/groups/{$wordGroup->id}")->assertNotFound();
    }

    public function test_unknown_or_malformed_group_id_is_not_found(): void
    {
        $this->get('/groups/0b9f6a5e-2a1d-4c8e-9a43-6a0d7f1c2b3e')->assertNotFound()->assertViewIs('app');
        $this->get('/groups/not-a-uuid')->assertNotFound()->assertViewIs('app');
    }

    public function test_public_collection_is_described_by_its_public_groups_only(): void
    {
        $groupCollection = GroupCollection::factory()->public()->inLanguage(Locale::Fr)->create(['name' => 'Noël']);
        $groupCollection->wordGroups()->detach();
        $groupCollection->wordGroups()->attach([
            WordGroup::factory()->public()->inLanguage(Locale::Fr)->create(['name' => 'Cadeaux'])->id,
            WordGroup::factory()->public()->inLanguage(Locale::Fr)->create(['name' => 'Animaux'])->id,
            WordGroup::factory()->private()->inLanguage(Locale::Fr)->create(['name' => 'Caché'])->id,
        ]);

        $response = $this->get("/fr/collections/{$groupCollection->id}");

        $response->assertOk()
            ->assertSee('<title>Noël · Gribouille</title>', false)
            ->assertSee('<meta name="description" content="Collection de 2 groupes de mots pour Skribbl.io : Animaux, Cadeaux">', false)
            ->assertDontSee('Caché')
            ->assertDontSee('noindex');
    }

    public function test_public_collection_showing_no_group_is_not_indexed(): void
    {
        $groupCollection = GroupCollection::factory()->public()->create();
        $groupCollection->wordGroups()->detach();
        $groupCollection->wordGroups()->attach(WordGroup::factory()->private()->create());

        $this->get("/collections/{$groupCollection->id}")->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
    }

    public function test_private_collection_is_not_found_for_guests(): void
    {
        $groupCollection = GroupCollection::factory()->private()->create();

        $this->get("/collections/{$groupCollection->id}")->assertNotFound();
    }

    public function test_explore_is_indexed_without_its_filters_but_not_a_search_or_a_personal_view(): void
    {
        $this->get('/explore?type=collections&page=3')->assertOk()
            ->assertSee('<link rel="canonical" href="'.url('/explore').'">', false)
            ->assertDontSee('noindex');
        $this->get('/explore?q=noel')->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
        $this->get('/explore?show=favorites')->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
        $this->get('/explore?favorites=1')->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
        $this->get('/explore?type=games&games_involvement=registered')->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
        $this->get('/explore?groups_owner=mine')->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
        $this->get('/explore?owner=favorites')->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
    }

    public function test_explore_is_in_english_by_default_and_names_its_french_and_german_versions(): void
    {
        $response = $this->get('/explore');

        $response->assertOk()
            ->assertSee('<title>Explore · Gribouille</title>', false)
            ->assertSee('<link rel="canonical" href="'.url('/explore').'">', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="'.url('/explore').'">', false)
            ->assertSee('<link rel="alternate" hreflang="fr" href="'.url('/fr/explore').'">', false)
            ->assertSee('<link rel="alternate" hreflang="de" href="'.url('/de/explore').'">', false)
            ->assertDontSee('hreflang="zh"', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="'.url('/explore').'">', false);
    }

    public function test_explore_of_a_version_of_the_site_is_in_its_language_with_its_own_canonical_address(): void
    {
        $this->get('/fr/explore?type=collections')->assertOk()
            ->assertSee('<html lang="fr">', false)
            ->assertSee('<title>Explorer · Gribouille</title>', false)
            ->assertSee('<link rel="canonical" href="'.url('/fr/explore').'">', false);
        $this->get('/de/explore')->assertOk()
            ->assertSee('<html lang="de">', false)
            ->assertSee('<title>Entdecken · Gribouille</title>', false)
            ->assertSee('<link rel="canonical" href="'.url('/de/explore').'">', false);
    }

    public function test_the_former_language_parameter_is_permanently_redirected_to_the_version_of_the_site(): void
    {
        $this->get('/explore?hl=fr&type=collections')->assertMovedPermanently()->assertRedirect(url('/fr/explore').'?type=collections');
        $this->get('/?hl=de')->assertMovedPermanently()->assertRedirect(url('/de'));
        $this->get('/fr/explore?hl=en')->assertMovedPermanently()->assertRedirect(url('/explore'));
        $this->get('/fr/explore?hl=xx')->assertMovedPermanently()->assertRedirect(url('/fr/explore'));
        $this->get('/explore?hl=zh')->assertMovedPermanently()->assertRedirect(url('/explore'));
    }

    public function test_the_page_finding_a_game_is_served_in_every_version_of_the_site_without_being_indexed(): void
    {
        $this->get('/games')->assertOk()->assertViewIs('app')->assertSee('<meta name="robots" content="noindex">', false);
        $this->get('/fr/games')->assertOk()->assertSee('<html lang="fr">', false);
    }

    public function test_a_page_unknown_in_a_version_of_the_site_is_not_found_in_its_language(): void
    {
        $this->get('/de/unknown')->assertNotFound()->assertViewIs('app')->assertSee('<html lang="de">', false);
        $this->get('/en/explore')->assertNotFound();
        $this->get('/zh/explore')->assertNotFound();
    }

    public function test_a_german_group_is_on_the_german_version_without_other_language_versions(): void
    {
        $wordGroup = WordGroup::factory()->public()->inLanguage(Locale::De)->create(['name' => 'Tiere']);
        Word::factory()->for($wordGroup)->create(['name' => 'Hund']);
        Word::factory()->for($wordGroup)->create(['name' => 'Katze']);

        $this->get("/de/groups/{$wordGroup->id}")->assertOk()
            ->assertSee('<meta name="description" content="Eine Liste mit 2 Wörtern für Skribbl.io: Hund, Katze">', false)
            ->assertSee('<link rel="canonical" href="'.url("/de/groups/{$wordGroup->id}").'">', false)
            ->assertDontSee('hreflang');
    }

    public function test_an_item_asked_in_another_version_is_permanently_redirected_to_the_version_of_its_language(): void
    {
        $wordGroup = WordGroup::factory()->public()->inLanguage(Locale::De)->create();
        $game = Game::factory()->create(['language' => Locale::Fr]);
        $groupCollection = GroupCollection::factory()->public()->inLanguage(Locale::Fr)->create();

        $this->get("/fr/groups/{$wordGroup->id}?sort=name")->assertMovedPermanently()->assertRedirect(url("/de/groups/{$wordGroup->id}").'?sort=name');
        $this->get("/games/{$game->id}")->assertMovedPermanently()->assertRedirect(url("/fr/games/{$game->id}"));
        $this->get("/de/collections/{$groupCollection->id}")->assertMovedPermanently()->assertRedirect(url("/fr/collections/{$groupCollection->id}"));
    }

    public function test_a_hidden_item_asked_in_another_version_is_not_found(): void
    {
        $wordGroup = WordGroup::factory()->private()->inLanguage(Locale::De)->create();

        $this->get("/fr/groups/{$wordGroup->id}")->assertNotFound();
    }

    public function test_pages_that_are_not_indexed_name_no_language_version(): void
    {
        $this->get('/explore?q=noel')->assertOk()->assertDontSee('hreflang');
    }

    public function test_privacy_policy_is_indexed_in_each_version_of_the_site(): void
    {
        $this->get('/privacy')->assertOk()
            ->assertSee('<title>Privacy policy · Gribouille</title>', false)
            ->assertSee('<link rel="canonical" href="'.url('/privacy').'">', false)
            ->assertDontSee('noindex');
        $this->get('/fr/privacy')->assertOk()
            ->assertSee('<title>Politique de confidentialité · Gribouille</title>', false)
            ->assertSee('<link rel="canonical" href="'.url('/fr/privacy').'">', false);
    }

    public function test_home_is_indexable(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('<title>Gribouille</title>', false)
            ->assertSee('<link rel="canonical" href="'.url('/').'/">', false)
            ->assertSee('<link rel="alternate" hreflang="fr" href="'.url('/fr').'">', false)
            ->assertDontSee('noindex');
    }

    public function test_application_pages_are_not_indexed(): void
    {
        $this->get('/groups/new')->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
        $this->get('/fr/groups/new')->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
    }

    public function test_a_game_is_named_after_its_title_without_being_indexed(): void
    {
        $game = Game::factory()->create(['title' => 'Animal night']);

        $this->get("/games/{$game->id}")
            ->assertOk()
            ->assertSee('<title>Skribbl.io game: Animal night · Gribouille</title>', false)
            ->assertSee('<meta name="robots" content="noindex">', false);
        $game->update(['location' => 'gribouille']);
        $this->get("/games/{$game->id}")->assertSee('<title>Gribouille game: Animal night · Gribouille</title>', false);
    }

    public function test_a_private_game_is_not_found_by_whoever_cannot_see_it(): void
    {
        $game = Game::factory()->private()->create(['title' => 'Secret night']);

        $this->get("/games/{$game->id}")->assertNotFound()->assertDontSee('Secret night');
        $this->get('/games/not-a-uuid')->assertNotFound()->assertViewIs('app');
    }

    public function test_the_page_creating_a_game_is_not_taken_for_a_game_and_its_former_addresses_are_gone(): void
    {
        $this->get('/games/new?groups=a,b')->assertOk()->assertViewIs('app');
        $this->get('/fr/games/new')->assertOk()->assertViewIs('app');
        $this->get('/games/prepare?groups=a,b')->assertNotFound();
        $this->get('/games/plan?groups=a,b')->assertNotFound();
    }
}
