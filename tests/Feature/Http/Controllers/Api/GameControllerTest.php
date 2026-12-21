<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\GameReminderTime;
use App\Enums\Locale;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use App\Notifications\Games\GameDeleted;
use App\Notifications\Games\GameLinkPublished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GameControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The details and date of a game, the only fields when rescheduling it.
     *
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'title' => '  Animal night  ',
            'visibility' => 'public',
            'scheduled_at' => now()->addDays(3)->setTime(18, 0)->toIso8601String(),
            'duration_minutes' => 90,
            'capacity' => 10,
            'timezone' => 'Europe/Paris',
            'description' => '  Bring your friends!  ',
            ...$this->placePayload(),
            ...$overrides,
        ];
    }

    /**
     * A game on Skribbl.io, within its limit of characters, without its link.
     *
     * @return array<string, mixed>
     */
    private function placePayload(array $overrides = []): array
    {
        return [
            'location' => 'skribbl',
            'max_characters' => Game::SKRIBBL_MAX_CHARACTERS,
            'removes_duplicates' => true,
            'shuffles_words' => true,
            'score_threshold' => -1,
            ...$overrides,
        ];
    }

    /**
     * A prepared game on these groups, in their language.
     *
     * @param  list<WordGroup>  $wordGroups
     * @return array<string, mixed>
     */
    private function planPayload(array $wordGroups, array $overrides = []): array
    {
        return $this->payload([
            'language' => $wordGroups[0]->language->value,
            'word_group_ids' => array_map(fn (WordGroup $wordGroup): string => $wordGroup->id, $wordGroups),
            ...$overrides,
        ]);
    }

    public function test_plans_a_game_on_several_groups_and_registers_its_organizer(): void
    {
        $organizer = User::factory()->create();
        $animals = WordGroup::factory()->public()->inLanguage(Locale::Fr)->create(['name' => 'Animaux']);
        $jobs = WordGroup::factory()->inLanguage(Locale::Fr)->createdBy($organizer)->create(['name' => 'Métiers']);
        $scheduledAt = Carbon::parse('2027-01-15 19:30:00', 'Europe/Paris');

        $response = $this->actingAs($organizer)->postJson('/api/games', $this->planPayload([$jobs, $animals], [
            'scheduled_at' => $scheduledAt->toIso8601String(),
            'visibility' => 'private',
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.title', 'Animal night')
            ->assertJsonPath('data.visibility', 'private')
            ->assertJsonPath('data.word_groups.*.id', [$animals->id, $jobs->id])
            ->assertJsonPath('data.language', 'fr')
            ->assertJsonPath('data.scheduled_at', '2027-01-15T18:30:00+00:00')
            ->assertJsonPath('data.duration_minutes', 90)
            ->assertJsonPath('data.timezone', 'Europe/Paris')
            ->assertJsonPath('data.description', 'Bring your friends!')
            ->assertJsonPath('data.players_count', 1)
            ->assertJsonPath('data.players.0.id', $organizer->id)
            ->assertJsonPath('data.registration', ['reminder' => 'hour'])
            ->assertJsonPath('data.organizer.id', $organizer->id)
            ->assertJsonPath('data.can.share', true)
            ->assertJsonPath('data.location', 'skribbl')
            ->assertJsonPath('data.export', [
                'word_separator' => 'comma',
                'max_characters' => Game::SKRIBBL_MAX_CHARACTERS,
                'score_threshold' => -1,
                'removes_duplicates' => true,
                'shuffles_words' => true,
            ]);
        $game = Game::query()->sole();
        $this->assertTrue($game->isOrganizedBy($organizer));
        $this->assertTrue($game->isPlayedBy($organizer));
        $this->assertEqualsCanonicalizing([$animals->id, $jobs->id], $game->wordGroups()->pluck('word_groups.id')->all());
    }

    public function test_a_game_without_a_title_is_named_after_the_moment_it_starts_and_its_largest_groups_in_its_language(): void
    {
        $organizer = User::factory()->create(['locale' => 'en']);
        $wordGroups = collect(['Animaux' => 5, 'Métiers' => 3, 'Fruits' => 1, 'Sports' => 1])->map(
            fn (int $wordsCount, string $name): WordGroup => WordGroup::factory()->public()->inLanguage(Locale::Fr)
                ->has(Word::factory()->count($wordsCount))
                ->create(['name' => $name]),
        );

        $this->actingAs($organizer)->postJson('/api/games', $this->planPayload($wordGroups->values()->all(), [
            'title' => '   ',
            // 18:30 for the organizer, in Paris, when it is still the afternoon in UTC.
            'scheduled_at' => Carbon::parse('2027-01-15 17:30:00', 'UTC')->toIso8601String(),
        ]))
            ->assertCreated()
            ->assertJsonPath('data.title', '🌆 Soirée Animaux, Métiers et 2 autres');
    }

    public function test_a_title_emptied_when_editing_a_game_is_generated_again(): void
    {
        $wordGroup = WordGroup::factory()->public()->create(['name' => 'Animals']);
        $game = Game::factory()->on($wordGroup)->organizedBy($wordGroup->creator)
            ->startingAt(Carbon::parse('2027-01-15 09:00:00', 'Europe/Paris'))
            ->create(['title' => 'Animal night']);

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", [
            'title' => '',
            'visibility' => 'public',
            'capacity' => 8,
            ...$this->placePayload(),
        ])
            ->assertOk()
            ->assertJsonPath('data.title', '🌅 Morning: Animals');
    }

    public function test_a_group_hidden_from_the_organizer_or_in_another_language_is_refused(): void
    {
        $organizer = User::factory()->create();
        $french = WordGroup::factory()->public()->inLanguage(Locale::Fr)->create();
        $hidden = WordGroup::factory()->private()->inLanguage(Locale::Fr)->create();
        $english = WordGroup::factory()->public()->inLanguage(Locale::En)->create(['name' => 'Animals']);

        $this->actingAs($organizer)->postJson('/api/games', $this->planPayload([$french, $hidden]))
            ->assertJsonValidationErrors(['word_group_ids' => __('games.validation.word_group_not_found')]);
        $this->actingAs($organizer)->postJson('/api/games', $this->planPayload([$french], ['word_group_ids' => [$french->id, fake()->uuid()]]))
            ->assertJsonValidationErrors(['word_group_ids' => __('games.validation.word_group_not_found')]);
        $this->actingAs($organizer)->postJson('/api/games', $this->planPayload([$french, $english]))
            ->assertJsonValidationErrors(['word_group_ids' => __('games.validation.word_group_wrong_language', [
                'name' => 'Animals',
                'group_language' => Locale::En->label(),
                'language' => Locale::Fr->label(),
            ])]);
        $this->assertDatabaseCount('games', 0);
    }

    public function test_guests_cannot_plan_a_game(): void
    {
        $this->postJson('/api/games', $this->planPayload([WordGroup::factory()->public()->create()]))->assertUnauthorized();
    }

    public function test_validates_the_game(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/api/games', [
            'title' => str_repeat('a', Game::TITLE_MAX_LENGTH + 1),
            'visibility' => 'hidden',
            'language' => 'xx',
            'word_group_ids' => [],
            'scheduled_at' => now()->subHour()->toIso8601String(),
            'duration_minutes' => 10,
            'capacity' => 21,
            'timezone' => 'Mars/Olympus',
            'description' => str_repeat('a', Game::DESCRIPTION_MAX_LENGTH + 1),
            'location' => 'moon',
            'max_characters' => 0,
            'score_threshold' => 0,
        ])->assertJsonValidationErrors([
            'title',
            'visibility',
            'language',
            'word_group_ids',
            'scheduled_at' => __('games.validation.in_the_past'),
            'duration_minutes',
            'capacity',
            'timezone',
            'description',
            'location',
            'max_characters',
            'score_threshold',
            'removes_duplicates',
            'shuffles_words',
        ]);
        $this->actingAs(User::factory()->create())->postJson('/api/games', $this->planPayload([WordGroup::factory()->public()->create()], [
            'scheduled_at' => now()->addMonths(Game::MAX_MONTHS_AHEAD)->addDay()->toIso8601String(),
        ]))->assertJsonValidationErrors(['scheduled_at' => __('games.validation.too_far', ['months' => Game::MAX_MONTHS_AHEAD])]);
    }

    public function test_limits_the_games_to_come_a_user_organizes(): void
    {
        $organizer = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->create();
        Game::factory()->count(Game::MAX_UPCOMING_PER_ORGANIZER)->on($wordGroup)->organizedBy($organizer)->create();
        Game::factory()->on($wordGroup)->organizedBy($organizer)->past()->create();

        $this->actingAs($organizer)->postJson('/api/games', $this->planPayload([$wordGroup]))
            ->assertJsonValidationErrors(['scheduled_at' => __('games.validation.too_many', ['max' => Game::MAX_UPCOMING_PER_ORGANIZER])]);

        $organizer->organizedGames()->active()->first()->forceFill(['cancelled_at' => now()])->save();
        $this->actingAs($organizer)->postJson('/api/games', $this->planPayload([$wordGroup]))->assertCreated();
    }

    public function test_shows_a_game_without_the_names_to_guests_and_the_link_only_to_its_players(): void
    {
        $game = Game::factory()->ongoing()->create();
        $game->forceFill(['room_url' => 'https://skribbl.io/?AbCd1234'])->save();
        $player = User::factory()->create();
        $game->players()->attach($player);

        $this->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'ongoing')
            ->assertJsonPath('data.players_count', 2)
            ->assertJsonMissingPath('data.organizer')
            ->assertJsonMissingPath('data.players')
            ->assertJsonPath('data.room_url', null);
        $this->actingAs(User::factory()->create())->getJson("/api/games/{$game->id}")
            ->assertJsonPath('data.registration', null)
            ->assertJsonPath('data.room_url', null)
            ->assertJsonPath('data.can.register', true);
        $this->actingAs($player)->getJson("/api/games/{$game->id}")
            ->assertJsonPath('data.registration', ['reminder' => null])
            ->assertJsonPath('data.room_url', 'https://skribbl.io/?AbCd1234')
            ->assertJsonPath('data.can.unregister', true);
    }

    public function test_a_private_game_answers_404_to_whoever_is_neither_its_organizer_nor_in_its_share_list(): void
    {
        $game = Game::factory()->private()->create();
        $player = User::factory()->create();
        $game->players()->attach($player);
        $viewer = User::factory()->create();
        $game->viewers()->attach($viewer);

        $this->actingAs(User::factory()->create())->getJson("/api/games/{$game->id}")->assertNotFound();
        $this->getJson("/api/games/{$game->id}")->assertNotFound();
        $this->actingAs($player)->getJson("/api/games/{$game->id}")->assertNotFound();
        $this->actingAs($viewer)->getJson("/api/games/{$game->id}")->assertOk();
        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}")->assertOk();
    }

    public function test_names_only_the_groups_the_user_can_see(): void
    {
        $organizer = User::factory()->create();
        $public = WordGroup::factory()->public()->create(['name' => 'Animals']);
        $private = WordGroup::factory()->private()->createdBy($organizer)->create(['name' => 'Secret']);
        $game = Game::factory()->on($public, $private)->organizedBy($organizer)->create();

        $this->getJson("/api/games/{$game->id}")->assertJsonPath('data.word_groups.*.id', [$public->id]);
        $this->actingAs($organizer)->getJson("/api/games/{$game->id}")->assertJsonPath('data.word_groups.*.name', ['Animals', 'Secret']);
    }

    public function test_details_each_group_with_its_number_of_words_and_its_creator_for_members_only(): void
    {
        $creator = User::factory()->create(['name' => 'Jane']);
        $wordGroup = WordGroup::factory()->public()->createdBy($creator)->create();
        Word::factory()->count(3)->for($wordGroup)->create();
        $game = Game::factory()->on($wordGroup)->create();

        $this->getJson("/api/games/{$game->id}")
            ->assertJsonPath('data.word_groups.0.words_count', 3)
            ->assertJsonPath('data.word_groups.0.visibility', 'public')
            ->assertJsonMissingPath('data.word_groups.0.creator');
        $this->actingAs(User::factory()->create())->getJson("/api/games/{$game->id}")
            ->assertJsonPath('data.word_groups.0.creator.name', 'Jane');
    }

    public function test_the_share_link_lets_a_user_see_the_private_game_until_it_is_replaced(): void
    {
        $game = Game::factory()->private()->create();
        $friend = User::factory()->create();
        $latecomer = User::factory()->create();

        $url = $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}/share-link")->assertOk()->json('data.url');
        $this->assertSame($url, $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}/share-link")->json('data.url'));
        $token = basename($url);

        $this->actingAs($friend)->postJson("/api/share/games/{$token}")->assertOk()
            ->assertExactJson(['data' => ['id' => $game->id, 'language' => 'en']]);
        $this->actingAs($friend)->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.registration', null)
            ->assertJsonPath('data.can.register', true);

        $newUrl = $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/share-link/regenerate")->assertOk()->json('data.url');
        $this->assertNotSame($url, $newUrl);
        $this->actingAs($latecomer)->postJson("/api/share/games/{$token}")->assertNotFound();
        $this->actingAs($friend)->getJson("/api/games/{$game->id}")->assertOk();
    }

    public function test_only_the_organizer_of_a_private_game_gets_its_share_link(): void
    {
        $private = Game::factory()->private()->create();
        $public = Game::factory()->create();
        $player = User::factory()->create();
        $private->players()->attach($player);
        $private->viewers()->attach($player);

        $this->postJson('/api/share/games/'.$private->ensureShareToken())->assertUnauthorized();
        $this->actingAs($player)->getJson("/api/games/{$private->id}/share-link")->assertForbidden();
        $this->actingAs($public->organizer)->getJson("/api/games/{$public->id}/share-link")
            ->assertForbidden()
            ->assertJsonPath('message', __('games.share_public'));
    }

    public function test_the_share_link_of_a_cancelled_game_is_refused(): void
    {
        $game = Game::factory()->private()->cancelled()->create();

        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}/share-link")
            ->assertForbidden()
            ->assertJsonPath('message', __('games.not_active'));
        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/share-link/regenerate")->assertForbidden();
        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}/viewers")->assertForbidden();
        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}")
            ->assertJsonPath('data.can.share', false)
            ->assertJsonPath('data.can.manage_viewers', false);
    }

    public function test_a_finished_game_is_still_shared_even_when_it_was_full(): void
    {
        $game = Game::factory()->private()->past()->withCapacity(2)->create();
        $game->players()->attach(User::factory()->create());
        $friend = User::factory()->create();

        $url = $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}/share-link")->assertOk()->json('data.url');
        $this->actingAs($friend)->postJson('/api/share/games/'.basename($url))->assertOk();

        $this->actingAs($friend)->getJson("/api/games/{$game->id}")->assertOk()->assertJsonPath('data.can.register', false);
        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}")
            ->assertJsonPath('data.can.share', true)
            ->assertJsonPath('data.can.manage_viewers', true);
    }

    public function test_revoking_a_player_of_a_finished_game_keeps_their_registration(): void
    {
        $game = Game::factory()->private()->past()->create();
        $viewer = User::factory()->create(['name' => 'Viewer']);
        $player = User::factory()->create();
        $game->viewers()->attach([$viewer->id, $player->id]);
        $game->players()->attach($player);

        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}/viewers")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($game->organizer)->deleteJson("/api/games/{$game->id}/viewers/{$player->id}")->assertNoContent();
        $this->actingAs($game->organizer)->deleteJson("/api/games/{$game->id}/viewers/{$game->organizer->id}")->assertNotFound();

        $this->actingAs($player)->getJson("/api/games/{$game->id}")->assertNotFound();
        $this->assertTrue($game->isPlayedBy($player));
        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}/viewers")
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Viewer');
    }

    public function test_revoking_a_player_of_a_game_to_come_unregisters_them(): void
    {
        $game = Game::factory()->private()->create();
        $player = User::factory()->create();
        $game->viewers()->attach($player);
        $game->players()->attach($player);

        $this->actingAs($game->organizer)->deleteJson("/api/games/{$game->id}/viewers/{$player->id}")->assertNoContent();

        $this->assertFalse($game->isPlayedBy($player));
        $this->actingAs($player)->getJson("/api/games/{$game->id}")->assertNotFound();
    }

    public function test_making_a_game_private_shares_it_with_its_players(): void
    {
        $game = Game::factory()->past()->create();
        $game->players()->attach($player = User::factory()->create());

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/visibility", ['visibility' => 'private'])->assertOk();

        $this->actingAs($player)->getJson("/api/games/{$game->id}")->assertOk();
        $this->assertFalse($game->viewers()->whereKey($game->organizer_id)->exists());
    }

    public function test_only_the_organizer_of_a_private_game_manages_its_viewers(): void
    {
        $private = Game::factory()->private()->create();
        $public = Game::factory()->create();
        $viewer = User::factory()->create();
        $private->viewers()->attach($viewer);

        $this->actingAs($viewer)->getJson("/api/games/{$private->id}/viewers")->assertForbidden();
        $this->actingAs($viewer)->deleteJson("/api/games/{$private->id}/viewers/{$viewer->id}")->assertForbidden();
        $this->actingAs(User::factory()->create())->getJson("/api/games/{$private->id}/viewers")->assertNotFound();
        $this->actingAs($public->organizer)->getJson("/api/games/{$public->id}/viewers")
            ->assertForbidden()
            ->assertJsonPath('message', __('games.share_public'));
    }

    public function test_the_share_link_of_a_full_game_is_refused_until_a_seat_frees_up(): void
    {
        $game = Game::factory()->private()->withCapacity(2)->create();
        $game->players()->attach($player = User::factory()->create());

        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}/share-link")
            ->assertForbidden()
            ->assertJsonPath('message', __('games.full'));
        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}")->assertJsonPath('data.can.share', false);

        $game->players()->detach($player);

        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}")->assertJsonPath('data.can.share', true);
    }

    public function test_the_organizer_publishes_the_link_of_the_room(): void
    {
        Notification::fake();
        $game = Game::factory()->startingAt(now()->addMinutes(10))->create();
        $player = User::factory()->create();
        $game->players()->attach($player);

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/link", ['url' => ' https://skribbl.io/?AbCd1234 '])
            ->assertOk()
            ->assertJsonPath('data.room_url', 'https://skribbl.io/?AbCd1234');
        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/link", ['url' => 'https://example.com/?AbCd1234'])
            ->assertJsonValidationErrors(['url' => __('games.validation.skribbl_url')]);
        Notification::assertSentTo($player, GameLinkPublished::class);
    }

    public function test_a_game_played_elsewhere_takes_any_https_link(): void
    {
        $game = Game::factory()->elsewhere()->startingAt(now()->addMinutes(10))->create();

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/link", ['url' => 'http://example.com/room'])
            ->assertJsonValidationErrors(['url' => __('games.validation.room_url')]);
        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/link", ['url' => 'https://example.com/room/42'])
            ->assertOk()
            ->assertJsonPath('data.room_url', 'https://example.com/room/42');
    }

    public function test_a_link_published_early_is_shown_to_the_players_only_shortly_before_the_start_and_not_announced(): void
    {
        Notification::fake();
        $game = Game::factory()->startingAt(now()->addDay())->create();
        $player = User::factory()->create();
        $game->players()->attach($player);

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/link", ['url' => 'https://skribbl.io/?AbCd1234'])
            ->assertOk()
            ->assertJsonPath('data.room_url', 'https://skribbl.io/?AbCd1234');
        $this->actingAs($player)->getJson("/api/games/{$game->id}")->assertJsonPath('data.room_url', null);
        Notification::assertNothingSent();

        $this->travelTo($game->linkOpensAt());

        $this->actingAs($player)->getJson("/api/games/{$game->id}")->assertJsonPath('data.room_url', 'https://skribbl.io/?AbCd1234');
    }

    public function test_the_link_cannot_be_published_by_a_player_nor_once_the_game_is_over(): void
    {
        $game = Game::factory()->create();
        $player = User::factory()->create();
        $game->players()->attach($player);

        $this->actingAs($player)->putJson("/api/games/{$game->id}/link", ['url' => 'https://skribbl.io/?AbCd1234'])->assertForbidden();
        $this->assertNull($game->fresh()->room_url);

        $over = Game::factory()->past()->create();
        $this->actingAs($over->organizer)->putJson("/api/games/{$over->id}/link", ['url' => 'https://skribbl.io/?AbCd1234'])
            ->assertForbidden()
            ->assertJsonPath('message', __('games.not_active'));
    }

    public function test_plans_a_game_starting_right_now(): void
    {
        $wordGroup = WordGroup::factory()->public()->create();

        $this->actingAs(User::factory()->create())->postJson('/api/games', $this->planPayload([$wordGroup], [
            'scheduled_at' => now()->subMinutes(Game::START_GRACE_MINUTES - 1)->toIso8601String(),
            'room_url' => 'https://skribbl.io/?AbCd1234',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.status', 'ongoing')
            ->assertJsonPath('data.room_url', 'https://skribbl.io/?AbCd1234');
    }

    public function test_a_game_on_skribbl_keeps_commas_and_a_limit_within_its_own(): void
    {
        $wordGroup = WordGroup::factory()->public()->create();

        $this->actingAs(User::factory()->create())->postJson('/api/games', $this->planPayload([$wordGroup], [
            'max_characters' => null,
            'room_url' => 'https://example.com/room',
        ]))->assertJsonValidationErrors(['max_characters', 'room_url' => __('games.validation.skribbl_url')]);
        $this->actingAs(User::factory()->create())->postJson('/api/games', $this->planPayload([$wordGroup], [
            'max_characters' => Game::SKRIBBL_MAX_CHARACTERS + 1,
        ]))->assertJsonValidationErrors(['max_characters']);

        $this->actingAs(User::factory()->create())->postJson('/api/games', $this->planPayload([$wordGroup], [
            'word_separator' => 'line',
            'max_characters' => 500,
            'removes_duplicates' => false,
            'score_threshold' => null,
        ]))
            ->assertCreated()
            ->assertJsonPath('data.export', [
                'word_separator' => 'comma',
                'max_characters' => 500,
                'score_threshold' => null,
                'removes_duplicates' => false,
                'shuffles_words' => true,
            ]);
    }

    public function test_plans_a_game_played_elsewhere_with_its_own_export_settings(): void
    {
        $wordGroup = WordGroup::factory()->public()->create();

        $this->actingAs(User::factory()->create())->postJson('/api/games', $this->planPayload([$wordGroup], [
            'location' => 'other',
        ]))->assertJsonValidationErrors(['word_separator']);

        $this->actingAs(User::factory()->create())->postJson('/api/games', $this->planPayload([$wordGroup], [
            'location' => 'other',
            'word_separator' => 'line',
            'max_characters' => 500,
            'score_threshold' => -3,
            'shuffles_words' => false,
            'room_url' => 'https://example.com/room/42',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.location', 'other')
            ->assertJsonPath('data.room_url', 'https://example.com/room/42')
            ->assertJsonPath('data.export', [
                'word_separator' => 'line',
                'max_characters' => 500,
                'score_threshold' => -3,
                'removes_duplicates' => true,
                'shuffles_words' => false,
            ]);
    }

    public function test_plans_a_game_on_gribouille_with_the_settings_of_its_room_and_no_link_nor_list(): void
    {
        $wordGroup = WordGroup::factory()->public()->create();
        $gribouille = ['location' => 'gribouille', 'room_url' => 'https://skribbl.io/?abc', 'shuffles_words' => false];

        $this->actingAs(User::factory()->create())->postJson('/api/games', $this->planPayload([$wordGroup], $gribouille))
            ->assertJsonValidationErrors(['turn_seconds', 'word_choices', 'revealed_letters', 'shows_first_letter', 'shows_word_group', 'only_organizer_draws']);
        $this->actingAs(User::factory()->create())->postJson('/api/games', $this->planPayload([$wordGroup], [
            ...$gribouille,
            'turn_seconds' => GamePlay::MAX_TURN_SECONDS + 1,
            'word_choices' => 6,
            'revealed_letters' => 2,
            'shows_first_letter' => false,
            'shows_word_group' => true,
            'only_organizer_draws' => false,
        ]))->assertJsonValidationErrors(['turn_seconds', 'word_choices']);

        $this->actingAs(User::factory()->create())->postJson('/api/games', $this->planPayload([$wordGroup], [
            ...$gribouille,
            'turn_seconds' => 120,
            'choosing_seconds' => 20,
            'word_choices' => 0,
            'revealed_letters' => 0,
            'shows_first_letter' => true,
            'shows_word_group' => true,
            'only_organizer_draws' => true,
        ]))
            ->assertCreated()
            ->assertJsonPath('data.location', 'gribouille')
            ->assertJsonPath('data.room_url', null)
            ->assertJsonPath('data.room', ['mode' => 'guessing', 'turn_seconds' => 120, 'choosing_seconds' => 20, 'word_choices' => 0, 'revealed_letters' => 0, 'shows_first_letter' => true, 'shows_word_group' => true, 'only_organizer_draws' => true, 'description_seconds' => 30, 'max_chain_steps' => 6, 'impostor_laps' => 2, 'voting_seconds' => 60, 'guessing_seconds' => 20])
            ->assertJsonPath('data.export.max_characters', null)
            ->assertJsonPath('data.export.shuffles_words', true);
    }

    public function test_switching_from_gribouille_resets_only_organizer_draws(): void
    {
        $game = Game::factory()->onGribouille()->startingAt(now()->addDays(2))->create(['only_organizer_draws' => true]);

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", [
            'title' => $game->title,
            'visibility' => 'public',
            'capacity' => 8,
            ...$this->placePayload(['location' => 'skribbl']),
        ])
            ->assertOk()
            ->assertJsonPath('data.location', 'skribbl');

        $this->assertFalse($game->fresh()->only_organizer_draws);
    }

    public function test_the_place_and_rules_of_a_game_no_longer_change_once_its_room_is_open(): void
    {
        $game = Game::factory()->onGribouille()->startingAt(now()->addMinutes(20))->create(['turn_seconds' => 80]);
        $edit = fn (): array => [
            'title' => 'Renamed',
            'visibility' => 'public',
            'capacity' => 8,
            ...$this->placePayload(['location' => 'gribouille', 'turn_seconds' => 60, 'word_choices' => 2, 'revealed_letters' => 1, 'shows_first_letter' => false, 'shows_word_group' => false]),
        ];
        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}")->assertJsonPath('data.can.edit_rules', true);

        GamePlay::open($game);

        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}")->assertJsonPath('data.can.edit_rules', false);
        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", $edit())
            ->assertOk()
            ->assertJsonPath('data.title', 'Renamed')
            ->assertJsonPath('data.room.turn_seconds', 80);
    }

    public function test_the_place_and_rules_of_a_game_played_elsewhere_lock_when_its_players_see_its_link_but_not_the_link(): void
    {
        $game = Game::factory()->startingAt(now()->addMinutes(Game::LINK_OPENS_MINUTES_BEFORE + 1))->create(['max_characters' => 1000]);
        $edit = fn (): array => [
            'title' => 'Renamed',
            'visibility' => 'public',
            'capacity' => 8,
            ...$this->placePayload(['max_characters' => 2000, 'room_url' => 'https://skribbl.io/?AbCd1234']),
        ];
        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}")->assertJsonPath('data.can.edit_rules', true);

        $this->travel(1)->minutes();

        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}")->assertJsonPath('data.can.edit_rules', false);
        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", $edit())
            ->assertOk()
            ->assertJsonPath('data.title', 'Renamed')
            ->assertJsonPath('data.export.max_characters', 1000)
            ->assertJsonPath('data.room_url', 'https://skribbl.io/?AbCd1234');
    }

    public function test_the_organizer_cancels_a_game(): void
    {
        $game = Game::factory()->create();

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/cancel")->assertForbidden();
    }

    public function test_a_game_stays_ongoing_past_its_estimated_end_until_its_organizer_ends_it(): void
    {
        Notification::fake();
        $game = Game::factory()->startingAt(now()->subHours(2))->create();
        $game->players()->attach($player = User::factory()->create());

        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}")
            ->assertJsonPath('data.status', 'ongoing')
            ->assertJsonPath('data.can.end', true);
        $this->actingAs($player)->postJson("/api/games/{$game->id}/end")->assertForbidden();
        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/end")
            ->assertOk()
            ->assertJsonPath('data.status', 'past')
            ->assertJsonPath('data.ended_at', now()->toIso8601String())
            ->assertJsonPath('data.can.end', false);
        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/end")->assertForbidden();
        Notification::assertNothingSent();
    }

    public function test_a_game_ends_before_its_estimated_end_but_not_before_it_starts(): void
    {
        $upcoming = Game::factory()->startingAt(now()->addHour())->create();
        $ongoing = Game::factory()->ongoing()->create();

        $this->actingAs($upcoming->organizer)->postJson("/api/games/{$upcoming->id}/end")
            ->assertForbidden()
            ->assertJsonPath('message', 'The game has not started yet: cancel it instead.');
        $this->actingAs($ongoing->organizer)->postJson("/api/games/{$ongoing->id}/end")
            ->assertOk()
            ->assertJsonPath('data.status', 'past');
        $this->assertTrue($ongoing->fresh()->ends_at->isFuture());
    }

    public function test_ending_a_game_played_on_gribouille_closes_its_room(): void
    {
        $game = Game::factory()->onGribouille()->ongoing()->create();
        GamePlay::open($game);

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/end")->assertOk();

        $this->assertTrue($game->play()->firstOrFail()->isEnded());
    }

    public function test_a_game_its_organizer_does_not_end_is_over_hours_after_its_estimated_end(): void
    {
        $game = Game::factory()->startingAt(now()->subHour())->create();

        $this->travelTo($game->ends_at->copy()->addHours(Game::AUTOMATIC_END_HOURS_AFTER)->subMinute());
        $this->getJson('/api/games?status=ongoing')->assertJsonPath('data.*.id', [$game->id]);

        $this->travel(1)->minutes();
        $this->getJson('/api/games?status=ongoing')->assertJsonCount(0, 'data');
        $this->getJson('/api/games?status=past')->assertJsonPath('data.*.id', [$game->id]);
        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/end")->assertForbidden();
    }

    public function test_a_game_past_its_estimated_end_is_edited_without_changing_its_duration_and_told_again_after_a_new_one(): void
    {
        $game = Game::factory()->startingAt(now()->subMinutes(90))->create(['overtime_notified_at' => now()]);
        $edit = fn (int $durationMinutes): array => [
            'title' => 'Renamed',
            'visibility' => 'public',
            'capacity' => 8,
            'duration_minutes' => $durationMinutes,
            'room_url' => null,
        ];

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", $edit(60))->assertOk();
        $this->assertNotNull($game->fresh()->overtime_notified_at);
        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", $edit(75))
            ->assertJsonValidationErrors(['duration_minutes' => 'The game would already be over: choose a longer duration.']);
        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", $edit(120))->assertOk();
        $this->assertNull($game->fresh()->overtime_notified_at);
    }

    public function test_the_organizer_edits_a_game_without_changing_its_dates_nor_telling_its_players(): void
    {
        Notification::fake();
        $game = Game::factory()->private()->withCapacity(6)->create(['title' => 'Animal night', 'description' => 'Bring snacks']);
        $game->players()->attach(User::factory()->create());
        $scheduledAt = $game->scheduled_at;

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", [
            'title' => '  Food night  ',
            'visibility' => 'public',
            'capacity' => 2,
            'description' => '   ',
            ...$this->placePayload(),
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $game->id)
            ->assertJsonPath('data.title', 'Food night')
            ->assertJsonPath('data.visibility', 'public')
            ->assertJsonPath('data.capacity', 2)
            ->assertJsonPath('data.description', null);
        $this->assertTrue($game->fresh()->scheduled_at->equalTo($scheduledAt));
        $this->assertNull($game->fresh()->cancelled_at);
        Notification::assertNothingSent();
    }

    public function test_a_game_keeps_a_seat_for_each_player_registered(): void
    {
        $game = Game::factory()->withCapacity(6)->create();
        $game->players()->attach(User::factory()->count(2)->create());

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", [
            'title' => $game->title,
            'visibility' => 'public',
            'capacity' => 2,
            ...$this->placePayload(),
        ])->assertJsonValidationErrors(['capacity' => __('games.validation.fewer_seats_than_players', ['min' => 3])]);
    }

    public function test_the_organizer_changes_the_place_rules_and_link_of_a_game_before_it_starts(): void
    {
        Notification::fake();
        $game = Game::factory()->startingAt(now()->addDay())->create(['room_url' => 'https://skribbl.io/?AbCd1234']);
        $game->players()->attach(User::factory()->create());
        $details = ['title' => $game->title, 'visibility' => 'public', 'capacity' => 8];

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", [
            ...$details,
            ...$this->placePayload(['location' => 'other', 'word_separator' => 'line', 'room_url' => 'http://example.com/room']),
        ])->assertJsonValidationErrors(['room_url' => __('games.validation.room_url')]);

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", [
            ...$details,
            ...$this->placePayload([
                'location' => 'other',
                'word_separator' => 'line',
                'max_characters' => null,
                'removes_duplicates' => false,
                'room_url' => 'https://example.com/room/42',
            ]),
        ])
            ->assertOk()
            ->assertJsonPath('data.location', 'other')
            ->assertJsonPath('data.room_url', 'https://example.com/room/42')
            ->assertJsonPath('data.export', [
                'word_separator' => 'line',
                'max_characters' => null,
                'score_threshold' => -1,
                'removes_duplicates' => false,
                'shuffles_words' => true,
            ]);

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", [...$details, ...$this->placePayload()])
            ->assertOk()
            ->assertJsonPath('data.location', 'skribbl')
            ->assertJsonPath('data.room_url', null);
        Notification::assertNothingSent();
    }

    public function test_a_link_edited_shortly_before_the_start_is_announced_to_the_players(): void
    {
        Notification::fake();
        $game = Game::factory()->startingAt(now()->addMinutes(10))->create();
        $game->players()->attach($player = User::factory()->create());

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", [
            'title' => $game->title,
            'visibility' => 'public',
            'capacity' => 8,
            ...$this->placePayload(['room_url' => 'https://skribbl.io/?AbCd1234']),
        ])->assertOk();

        Notification::assertSentTo($player, GameLinkPublished::class);
    }

    public function test_once_started_a_game_changes_its_details_and_duration_but_keeps_its_place_and_rules(): void
    {
        $game = Game::factory()->ongoing()->create(['title' => 'Animal night', 'max_characters' => 5000]);
        $start = $game->scheduled_at;
        $details = ['title' => 'Food night', 'visibility' => 'public', 'capacity' => 10];

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", [...$details, 'duration_minutes' => 15])
            ->assertJsonValidationErrors(['duration_minutes' => __('games.validation.ends_in_past')]);

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", [
            ...$details,
            'duration_minutes' => 180,
            'room_url' => 'https://skribbl.io/?AbCd1234',
            ...$this->placePayload(['location' => 'other', 'max_characters' => null]),
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Food night')
            ->assertJsonPath('data.capacity', 10)
            ->assertJsonPath('data.duration_minutes', 180)
            ->assertJsonPath('data.room_url', 'https://skribbl.io/?AbCd1234')
            ->assertJsonPath('data.location', 'skribbl')
            ->assertJsonPath('data.export.max_characters', 5000);
        $this->assertTrue($start->equalTo($game->fresh()->scheduled_at));
        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/reschedule", $this->payload())
            ->assertForbidden()
            ->assertJsonPath('message', __('games.started'));
    }

    public function test_only_the_organizer_edits_a_game(): void
    {
        $game = Game::factory()->create(['title' => 'Animal night']);
        $player = User::factory()->create();
        $game->players()->attach($player);

        $this->actingAs($player)->putJson("/api/games/{$game->id}", ['title' => 'Food night', 'visibility' => 'public', 'capacity' => 8])
            ->assertForbidden();
        $this->assertSame('Animal night', $game->fresh()->title);
    }

    public function test_the_organizer_changes_the_visibility_of_a_game_over_but_nothing_else(): void
    {
        $game = Game::factory()->past()->create(['title' => 'Animal night']);

        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}")
            ->assertJsonPath('data.can.update', false)
            ->assertJsonPath('data.can.change_visibility', true);
        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", ['title' => 'Food night', 'visibility' => 'private', 'capacity' => 8])
            ->assertForbidden();

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/visibility", ['visibility' => 'private'])
            ->assertOk()
            ->assertJsonPath('data.visibility', 'private')
            ->assertJsonPath('data.title', 'Animal night');
        $this->assertTrue($game->fresh()->isPrivate());
    }

    public function test_the_visibility_of_a_cancelled_game_or_by_a_player_does_not_change(): void
    {
        $cancelled = Game::factory()->cancelled()->create();
        $this->actingAs($cancelled->organizer)->putJson("/api/games/{$cancelled->id}/visibility", ['visibility' => 'private'])
            ->assertForbidden()
            ->assertJsonPath('message', __('games.not_active'));

        $over = Game::factory()->past()->create();
        $over->players()->attach($player = User::factory()->create());
        $this->actingAs($player)->putJson("/api/games/{$over->id}/visibility", ['visibility' => 'private'])
            ->assertForbidden();
        $this->actingAs($over->organizer)->putJson("/api/games/{$over->id}/visibility", ['visibility' => 'hidden'])
            ->assertJsonValidationErrors('visibility');
        $this->assertFalse($over->fresh()->isPrivate());
    }

    public function test_rescheduling_cancels_the_game_and_plans_another_one_without_its_players_who_still_see_it(): void
    {
        $game = Game::factory()->elsewhere()->private()->withCapacity(6)->create(['title' => 'Animal night', 'room_url' => 'https://example.com/room']);
        $player = User::factory()->create();
        $game->players()->attach($player);

        $response = $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/reschedule", $this->payload([
            'title' => 'Food night',
            'visibility' => 'private',
            'room_url' => 'https://skribbl.io/?AbCd1234',
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.title', 'Food night')
            ->assertJsonPath('data.visibility', 'private')
            ->assertJsonPath('data.word_groups.*.id', $game->wordGroups()->pluck('word_groups.id')->all())
            ->assertJsonPath('data.players_count', 1)
            ->assertJsonPath('data.location', 'skribbl')
            ->assertJsonPath('data.export.word_separator', 'comma')
            ->assertJsonPath('data.room_url', null);
        $this->assertNotNull($game->fresh()->cancelled_at);
        $this->assertSame($response->json('data.id'), $game->fresh()->rescheduled_to_id);
        $this->actingAs($player)->getJson('/api/games/'.$response->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.registration', null);
    }

    public function test_rescheduling_keeps_the_reminder_the_organizer_chose(): void
    {
        $game = Game::factory()->create();
        $game->changeReminder($game->organizer, GameReminderTime::Day);

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/reschedule", $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.registration', ['reminder' => 'day']);
    }

    public function test_rescheduling_does_not_count_the_rescheduled_game_in_the_limit(): void
    {
        $organizer = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->create();
        $games = Game::factory()->count(Game::MAX_UPCOMING_PER_ORGANIZER)->on($wordGroup)->organizedBy($organizer)->create();

        $this->actingAs($organizer)->postJson("/api/games/{$games->first()->id}/reschedule", $this->payload())->assertCreated();
    }

    public function test_deleting_a_game_to_come_tells_its_players(): void
    {
        Notification::fake();
        $game = Game::factory()->create();
        $game->players()->attach($player = User::factory()->create());

        $this->actingAs($game->organizer)->deleteJson("/api/games/{$game->id}")->assertNoContent();

        $this->assertModelMissing($game);
        Notification::assertSentTo($player, GameDeleted::class);
        Notification::assertNotSentTo($game->organizer, GameDeleted::class);
    }

    public function test_only_the_organizer_deletes_a_game(): void
    {
        $game = Game::factory()->past()->create();

        $this->actingAs(User::factory()->create())->deleteJson("/api/games/{$game->id}")->assertForbidden();
        $this->actingAs($game->organizer)->deleteJson("/api/games/{$game->id}")->assertNoContent();
        $this->assertModelMissing($game);
    }

    public function test_lists_the_visible_games_to_come_not_cancelled_soonest_first(): void
    {
        $later = Game::factory()->startingAt(now()->addDays(5))->create();
        $sooner = Game::factory()->startingAt(now()->addDays(2))->create();
        $ongoing = Game::factory()->ongoing()->create();
        Game::factory()->cancelled()->create();
        Game::factory()->past()->create();
        Game::factory()->private()->create();

        $this->getJson('/api/games')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$ongoing->id, $sooner->id, $later->id]);
    }

    public function test_lists_the_games_of_one_language_when_asked(): void
    {
        $english = Game::factory()->startingAt(now()->addDay())->create();
        $french = Game::factory()->startingAt(now()->addDays(2))->create(['language' => Locale::Fr]);

        $this->getJson('/api/games?language=fr')->assertOk()->assertJsonPath('data.*.id', [$french->id]);
        $this->getJson('/api/games?language=en')->assertOk()->assertJsonPath('data.*.id', [$english->id]);
        $this->getJson('/api/games?language=zh')->assertUnprocessable()->assertJsonValidationErrors('language');
    }

    public function test_lists_the_private_games_the_user_organizes_or_is_in_the_share_list_of(): void
    {
        $user = User::factory()->create();
        $organized = Game::factory()->private()->organizedBy($user)->startingAt(now()->addDays(1))->create();
        Game::factory()->private()->startingAt(now()->addDays(2))->create()->players()->attach($user);
        $opened = Game::factory()->private()->startingAt(now()->addDays(3))->create();
        $opened->grantAccessByLink($user);
        Game::factory()->private()->create();

        $this->actingAs($user)->getJson('/api/games')->assertJsonPath('data.*.id', [$organized->id, $opened->id]);
    }

    public function test_the_calendar_event_gives_the_dates_in_utc_and_the_page_of_the_game(): void
    {
        $game = Game::factory()
            ->startingAt(Carbon::parse('2027-01-15 19:30:00', 'Europe/Paris'))
            ->create(['title' => 'Animals, farm; pets']);

        $response = $this->getJson("/api/games/{$game->id}/calendar.ics");

        $response->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=UTF-8');
        $this->assertStringContainsString("DTSTART:20270115T183000Z\r\n", $response->getContent());
        $this->assertStringContainsString("DTEND:20270115T193000Z\r\n", $response->getContent());
        $this->assertStringContainsString('SUMMARY:Skribbl.io game: Animals\, farm\; pets', $response->getContent());
        $this->assertStringContainsString('URL:'.url("/games/{$game->id}"), $response->getContent());
    }

    public function test_filters_by_state_showing_cancelled_games_to_everyone(): void
    {
        $upcoming = Game::factory()->startingAt(now()->addDay())->create();
        $ongoing = Game::factory()->ongoing()->create();
        $past = Game::factory()->past()->create();
        $cancelled = Game::factory()->cancelled()->create();

        $this->getJson('/api/games?status=upcoming')->assertJsonPath('data.*.id', [$upcoming->id]);
        $this->getJson('/api/games?status=ongoing')->assertJsonPath('data.*.id', [$ongoing->id]);
        $this->getJson('/api/games?status=past')->assertJsonPath('data.*.id', [$past->id]);
        $this->getJson('/api/games?status=cancelled')->assertJsonPath('data.*.id', [$cancelled->id]);
        $this->getJson('/api/games?status[]=upcoming&status[]=ongoing')->assertJsonPath('data.*.id', [$ongoing->id, $upcoming->id]);
    }

    public function test_sorts_the_past_games_the_most_recent_first_only_when_they_are_alone(): void
    {
        $older = Game::factory()->startingAt(now()->subDays(3))->create();
        $recent = Game::factory()->startingAt(now()->subDays(2))->create();
        $upcoming = Game::factory()->startingAt(now()->addDay())->create();

        $this->getJson('/api/games?status=past')->assertJsonPath('data.*.id', [$recent->id, $older->id]);
        $this->getJson('/api/games?status[]=past&status[]=upcoming')->assertJsonPath('data.*.id', [$older->id, $recent->id, $upcoming->id]);
    }

    public function test_lists_the_past_and_cancelled_games_a_user_played_the_most_recent_first(): void
    {
        $user = User::factory()->create();
        $older = Game::factory()->startingAt(now()->subDays(3))->create();
        $moved = Game::factory()->startingAt(now()->addDays(2))->create();
        $recent = Game::factory()->past()->create();
        foreach ([$older, $moved, $recent] as $game) {
            $game->players()->attach($user);
        }
        $moved->reschedule(['title' => $moved->title, 'visibility' => $moved->visibility, 'scheduled_at' => now()->addDays(9), 'ends_at' => now()->addDays(9)->addHour(), 'timezone' => 'UTC', 'capacity' => 8, 'description' => null]);
        Game::factory()->past()->create();

        $this->actingAs($user)->getJson('/api/games?involvement=registered&status[]=past&status[]=cancelled')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$moved->id, $recent->id, $older->id])
            ->assertJsonPath('data.0.status', 'cancelled')
            ->assertJsonPath('data.0.rescheduled_to_id', $moved->fresh()->rescheduled_to_id);
    }

    public function test_refuses_an_unknown_state(): void
    {
        $this->getJson('/api/games?status=all')->assertJsonValidationErrors(['status']);
        $this->getJson('/api/games?status[]=upcoming&status[]=soon')->assertJsonValidationErrors(['status.1']);
    }

    public function test_filters_the_games_the_user_plays_without_organizing_them_or_organizes(): void
    {
        $user = User::factory()->create();
        $played = Game::factory()->create();
        $played->players()->attach($user);
        $organized = Game::factory()->on(WordGroup::factory()->public()->create())->organizedBy($user)->create();
        Game::factory()->create();

        $this->actingAs($user)->getJson('/api/games?status=upcoming&involvement=registered')->assertJsonPath('data.*.id', [$played->id]);
        $this->actingAs($user)->getJson('/api/games?status=upcoming&involvement=organized')->assertJsonPath('data.*.id', [$organized->id]);
    }

    public function test_guests_cannot_filter_by_involvement(): void
    {
        $this->getJson('/api/games?status=upcoming&involvement=registered')->assertJsonValidationErrors(['involvement']);
    }

    public function test_filters_the_games_by_title_with_literal_wildcards(): void
    {
        $party = Game::factory()->create(['title' => 'Christmas PARTY']);
        $percent = Game::factory()->create(['title' => '100% drawings']);
        Game::factory()->create(['title' => 'Animals']);

        $this->getJson('/api/games?q=party')->assertJsonPath('data.*.id', [$party->id]);
        $this->getJson('/api/games?q=%25')->assertJsonPath('data.*.id', [$percent->id]);
    }

    public function test_filters_the_games_taking_each_or_one_of_the_groups_the_user_can_see(): void
    {
        $animals = WordGroup::factory()->public()->create();
        $food = WordGroup::factory()->public()->create();
        $hidden = WordGroup::factory()->create();
        $both = Game::factory()->on($animals, $food)->startingAt(now()->addDay())->create();
        $animalsOnly = Game::factory()->on($animals)->startingAt(now()->addDays(2))->create();
        $withHidden = Game::factory()->on($food, $hidden)->startingAt(now()->addDays(3))->create();
        Game::factory()->create();
        $groups = fn (WordGroup ...$wordGroups): string => http_build_query(['word_groups' => array_map(fn (WordGroup $wordGroup) => $wordGroup->id, $wordGroups)]);

        $this->getJson('/api/games?'.$groups($animals, $food).'&word_groups_match=all')->assertJsonPath('data.*.id', [$both->id]);
        $this->getJson('/api/games?'.$groups($animals, $food))->assertJsonPath('data.*.id', [$both->id, $animalsOnly->id, $withHidden->id]);
        $this->getJson('/api/games?'.$groups($food, $hidden).'&word_groups_match=all')->assertJsonPath('data', []);
        $this->getJson('/api/games?'.$groups($hidden))->assertJsonPath('data', []);
        $this->actingAs($hidden->creator)->getJson('/api/games?'.$groups($hidden))->assertJsonPath('data.*.id', [$withHidden->id]);
    }

    public function test_filters_the_games_starting_within_the_dates_asked(): void
    {
        $from = now()->addDays(2)->startOfDay();
        $first = Game::factory()->startingAt($from)->create();
        $last = Game::factory()->startingAt($from->copy()->addDays(2)->subMinute())->create();
        Game::factory()->startingAt($from->copy()->subMinute())->create();
        Game::factory()->startingAt($from->copy()->addDays(2))->create();
        $query = http_build_query(['starts_from' => $from->toIso8601String(), 'starts_before' => $from->copy()->addDays(2)->toIso8601String()]);

        $this->getJson("/api/games?{$query}")->assertJsonPath('data.*.id', [$first->id, $last->id]);
    }

    public function test_filters_the_games_with_seats_left(): void
    {
        $open = Game::factory()->withCapacity(3)->startingAt(now()->addDay())->create();
        $open->players()->attach(User::factory()->create());
        $full = Game::factory()->withCapacity(2)->startingAt(now()->addDays(2))->create();
        $full->players()->attach(User::factory()->create());

        $this->getJson('/api/games?seats_left=1')->assertJsonPath('data.*.id', [$open->id]);
    }

    public function test_filters_out_the_games_the_user_plays_or_organizes_but_not_for_guests(): void
    {
        $user = User::factory()->create();
        $other = Game::factory()->startingAt(now()->addDay())->create();
        $played = Game::factory()->startingAt(now()->addDays(2))->create();
        $played->players()->attach($user);
        $organized = Game::factory()->organizedBy($user)->startingAt(now()->addDays(3))->create();

        $this->actingAs($user)->getJson('/api/games?not_registered=1')->assertJsonPath('data.*.id', [$other->id]);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/games?not_registered=1')->assertJsonPath('data.*.id', [$other->id, $played->id, $organized->id]);
    }

    public function test_filters_the_part_of_the_day_and_the_day_of_the_week_on_the_viewers_clock(): void
    {
        $this->travelTo(Carbon::parse('2027-01-01 12:00', 'UTC'));
        $mondayNightInUtc = Game::factory()->startingAt(Carbon::parse('2027-01-04 23:30', 'UTC'))->create();
        $tuesdayMorningInUtc = Game::factory()->startingAt(Carbon::parse('2027-01-05 09:00', 'UTC'))->create();

        $this->getJson('/api/games?time_slots[]=evening&weekdays[]=1')->assertJsonPath('data.*.id', [$mondayNightInUtc->id]);
        $this->getJson('/api/games?time_slots[]=night&weekdays[]=2&utc_offset=60')->assertJsonPath('data.*.id', [$mondayNightInUtc->id]);
        $this->getJson('/api/games?time_slots[]=night&time_slots[]=morning&utc_offset=60')->assertJsonPath('data.*.id', [$mondayNightInUtc->id, $tuesdayMorningInUtc->id]);
        $this->getJson('/api/games?time_slots[]=noon&weekdays[]=8')->assertJsonValidationErrors(['time_slots.0', 'weekdays.0']);
    }

    public function test_filters_each_game_with_the_offset_of_the_viewers_time_zone_on_its_date(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 12:00', 'UTC'));
        $mondayEveningInWinter = Game::factory()->startingAt(Carbon::parse('2027-03-08 22:30', 'UTC'))->create();
        $tuesdayNightInSummer = Game::factory()->startingAt(Carbon::parse('2027-04-05 22:30', 'UTC'))->create();

        $this->getJson('/api/games?time_slots[]=evening&weekdays[]=1&timezone=Europe/Paris&utc_offset=60')->assertJsonPath('data.*.id', [$mondayEveningInWinter->id]);
        $this->getJson('/api/games?time_slots[]=night&weekdays[]=2&timezone=Europe/Paris&utc_offset=60')->assertJsonPath('data.*.id', [$tuesdayNightInSummer->id]);
    }

    public function test_reads_the_clock_from_the_offset_when_the_time_zone_is_unknown(): void
    {
        $this->travelTo(Carbon::parse('2027-01-01 12:00', 'UTC'));
        $tuesdayNight = Game::factory()->startingAt(Carbon::parse('2027-01-04 23:30', 'UTC'))->create();

        $this->getJson('/api/games?time_slots[]=night&weekdays[]=2&timezone=Nowhere/City&utc_offset=60')->assertJsonPath('data.*.id', [$tuesdayNight->id]);
    }

    public function test_filters_the_games_by_size_and_length(): void
    {
        $smallShort = Game::factory()->withCapacity(6)->startingAt(now()->addDay())->create(['ends_at' => now()->addDay()->addMinutes(45)]);
        $mediumLong = Game::factory()->withCapacity(7)->startingAt(now()->addDays(2))->create(['ends_at' => now()->addDays(2)->addHours(2)]);
        $large = Game::factory()->withCapacity(13)->startingAt(now()->addDays(3))->create();

        $this->getJson('/api/games?sizes[]=small')->assertJsonPath('data.*.id', [$smallShort->id]);
        $this->getJson('/api/games?sizes[]=medium&sizes[]=large')->assertJsonPath('data.*.id', [$mediumLong->id, $large->id]);
        $this->getJson('/api/games?lengths[]=short')->assertJsonPath('data.*.id', [$smallShort->id]);
        $this->getJson('/api/games?lengths[]=medium')->assertJsonPath('data.*.id', [$large->id]);
        $this->getJson('/api/games?lengths[]=long')->assertJsonPath('data.*.id', [$mediumLong->id]);
    }

    public function test_filters_the_games_by_one_or_several_locations(): void
    {
        $gribouille = Game::factory()->onGribouille()->startingAt(now()->addDay())->create();
        $skribbl = Game::factory()->startingAt(now()->addDays(2))->create();
        $elsewhere = Game::factory()->elsewhere()->startingAt(now()->addDays(3))->create();

        $this->getJson('/api/games')->assertJsonPath('data.*.id', [$gribouille->id, $skribbl->id, $elsewhere->id]);
        $this->getJson('/api/games?locations[]=gribouille')->assertJsonPath('data.*.id', [$gribouille->id]);
        $this->getJson('/api/games?locations[]=skribbl')->assertJsonPath('data.*.id', [$skribbl->id]);
        $this->getJson('/api/games?locations[]=other')->assertJsonPath('data.*.id', [$elsewhere->id]);
        $this->getJson('/api/games?locations[]=gribouille&locations[]=other')->assertJsonPath('data.*.id', [$gribouille->id, $elsewhere->id]);
        $this->getJson('/api/games?locations[]=discord')->assertJsonValidationErrors(['locations.0']);
    }

    public function test_filters_the_games_by_drawers(): void
    {
        $soloOrganizer = Game::factory()->onGribouille()->startingAt(now()->addDay())->create(['only_organizer_draws' => true]);
        $everyoneGribouille = Game::factory()->onGribouille()->startingAt(now()->addDays(2))->create(['only_organizer_draws' => false]);
        $skribbl = Game::factory()->startingAt(now()->addDays(3))->create();

        $this->getJson('/api/games?drawers=organizer')->assertOk()->assertJsonPath('data.*.id', [$soloOrganizer->id]);
        $this->getJson('/api/games?drawers=everyone')->assertOk()->assertJsonPath('data.*.id', [$everyoneGribouille->id, $skribbl->id]);
        $this->getJson('/api/games?drawers=nobody')->assertJsonValidationErrors(['drawers']);
    }

    public function test_members_filter_the_games_by_organizer_name_but_guests_cannot(): void
    {
        $game = Game::factory()->organizedBy(User::factory()->create(['name' => 'Camille Martin']))->create();
        Game::factory()->organizedBy(User::factory()->create(['name' => 'Dominique']))->create();

        $this->actingAs(User::factory()->create())->getJson('/api/games?organizer=camille')->assertJsonPath('data.*.id', [$game->id]);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/games?organizer=camille')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['organizer' => 'Log in to use this filter.']);
    }

    public function test_sorts_the_games_by_seats_left_or_players_the_most_first_by_default(): void
    {
        $crowded = Game::factory()->withCapacity(4)->startingAt(now()->addDays(3))->create();
        $crowded->players()->attach(User::factory()->count(2)->create());
        $roomy = Game::factory()->withCapacity(10)->startingAt(now()->addDays(2))->create();
        $empty = Game::factory()->withCapacity(3)->startingAt(now()->addDay())->create();

        $this->getJson('/api/games?sort=seats_left')->assertJsonPath('data.*.id', [$roomy->id, $empty->id, $crowded->id]);
        $this->getJson('/api/games?sort=seats_left&direction=asc')->assertJsonPath('data.*.id', [$crowded->id, $empty->id, $roomy->id]);
        $this->getJson('/api/games?sort=players')->assertJsonPath('data.*.id', [$crowded->id, $empty->id, $roomy->id]);
    }

    public function test_tells_logged_in_users_whether_they_organize_each_game_and_hides_it_from_guests(): void
    {
        $user = User::factory()->create();
        $organized = Game::factory()->organizedBy($user)->startingAt(now()->addDay())->create();
        $played = Game::factory()->startingAt(now()->addDays(2))->create();
        $played->players()->attach($user);

        $this->getJson('/api/games')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$organized->id, $played->id])
            ->assertJsonMissingPath('data.0.is_organizer')
            ->assertJsonMissingPath('data.1.is_organizer');

        $this->actingAs($user)
            ->getJson('/api/games')
            ->assertOk()
            ->assertJsonPath('data.0.is_organizer', true)
            ->assertJsonPath('data.0.is_registered', true)
            ->assertJsonPath('data.1.is_organizer', false)
            ->assertJsonPath('data.1.is_registered', true);
    }
}
