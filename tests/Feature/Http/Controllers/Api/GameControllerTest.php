<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\GamePlayStatus;
use App\Enums\GameReminderTime;
use App\Enums\Locale;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use App\Notifications\Games\GameOrganizerTransferred;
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
     * Default room and word filtering settings for a Gribouille game.
     *
     * @return array<string, mixed>
     */
    private function placePayload(array $overrides = []): array
    {
        return [
            'mode' => 'guessing',
            'turn_seconds' => 80,
            'choosing_seconds' => 15,
            'word_choices' => 3,
            'revealed_letters' => 2,
            'shows_first_letter' => true,
            'shows_word_group' => true,
            'only_organizer_draws' => false,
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
            ->assertJsonPath('data.word_settings', [
                'score_threshold' => -1,
            ])
            ->assertJsonPath('data.room.mode', 'guessing')
            ->assertJsonPath('data.room.turn_seconds', 80);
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
            'turn_seconds',
            'word_choices',
            'revealed_letters',
            'shows_first_letter',
            'shows_word_group',
            'only_organizer_draws',
            'score_threshold',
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

    public function test_shows_a_game_without_the_names_to_guests(): void
    {
        $game = Game::factory()->ongoing()->create();
        $player = User::factory()->create();
        $game->players()->attach($player);

        $this->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'ongoing')
            ->assertJsonPath('data.players_count', 2)
            ->assertJsonMissingPath('data.organizer')
            ->assertJsonMissingPath('data.players')
            ->assertJsonMissingPath('data.room_url')
            ->assertJsonMissingPath('data.location')
            ->assertJsonMissingPath('data.export');
        $this->actingAs(User::factory()->create())->getJson("/api/games/{$game->id}")
            ->assertJsonPath('data.registration', null)
            ->assertJsonPath('data.can.register', true);
        $this->actingAs($player)->getJson("/api/games/{$game->id}")
            ->assertJsonPath('data.registration', ['reminder' => null])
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

    public function test_plans_a_game_starting_right_now(): void
    {
        $wordGroup = WordGroup::factory()->public()->create();

        $this->actingAs(User::factory()->create())->postJson('/api/games', $this->planPayload([$wordGroup], [
            'scheduled_at' => now()->subMinutes(Game::START_GRACE_MINUTES - 1)->toIso8601String(),
        ]))
            ->assertCreated()
            ->assertJsonPath('data.status', 'ongoing');
    }

    public function test_plans_a_game_on_gribouille_with_the_settings_of_its_room(): void
    {
        $wordGroup = WordGroup::factory()->public()->create();

        $this->actingAs(User::factory()->create())->postJson('/api/games', $this->planPayload([$wordGroup], [
            'turn_seconds' => GamePlay::MAX_TURN_SECONDS + 1,
            'word_choices' => 6,
            'revealed_letters' => 2,
            'shows_first_letter' => false,
            'shows_word_group' => true,
            'only_organizer_draws' => false,
        ]))->assertJsonValidationErrors(['turn_seconds', 'word_choices']);

        $this->actingAs(User::factory()->create())->postJson('/api/games', $this->planPayload([$wordGroup], [
            'turn_seconds' => 120,
            'choosing_seconds' => 20,
            'word_choices' => 0,
            'revealed_letters' => 0,
            'shows_first_letter' => true,
            'shows_word_group' => true,
            'only_organizer_draws' => true,
        ]))
            ->assertCreated()
            ->assertJsonPath('data.room', ['mode' => 'guessing', 'turn_seconds' => 120, 'choosing_seconds' => 20, 'word_choices' => 0, 'revealed_letters' => 0, 'shows_first_letter' => true, 'shows_word_group' => true, 'only_organizer_draws' => true, 'description_seconds' => 30, 'max_chain_steps' => 6, 'impostor_laps' => 2, 'voting_seconds' => 60, 'guessing_seconds' => 20, 'guess_vote_seconds' => 30, 'intercept_rounds' => 3, 'intercept_clues_count' => 3, 'intercept_max_guesses' => 3, 'intercept_clue_reveal_mode' => 'one_by_one', 'intercept_guessers_per_team' => 1, 'intercept_choosing_seconds' => 30, 'intercept_writing_seconds' => 120, 'intercept_comparing_seconds' => 60, 'intercept_guessing_seconds' => 60, 'mimic_grid_size' => 16, 'mimic_clue_laps' => 1, 'mimic_clue_seconds' => 45, 'mimic_voting_seconds' => 60, 'mimic_guessing_seconds' => 30, 'spygrid_grid_size' => 25, 'spygrid_clue_seconds' => 90, 'spygrid_guessing_seconds' => 120])
            ->assertJsonPath('data.word_settings', ['score_threshold' => -1]);
    }

    public function test_the_rules_of_a_game_change_in_lobby_and_lock_once_launched(): void
    {
        $game = Game::factory()->startingAt(now()->addMinutes(20))->create(['turn_seconds' => 80]);
        $edit = fn (int $turnSeconds): array => [
            'title' => 'Renamed',
            'visibility' => 'public',
            'capacity' => 8,
            ...$this->placePayload(['turn_seconds' => $turnSeconds, 'word_choices' => 2, 'revealed_letters' => 1, 'shows_first_letter' => false, 'shows_word_group' => false]),
        ];
        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}")->assertJsonPath('data.can.edit_rules', true);

        $play = GamePlay::open($game);

        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}")->assertJsonPath('data.can.edit_rules', true);
        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", $edit(60))
            ->assertOk()
            ->assertJsonPath('data.title', 'Renamed')
            ->assertJsonPath('data.room.turn_seconds', 60);
        $this->assertSame(60, $play->fresh()->turn_seconds);

        $play->forceFill(['status' => GamePlayStatus::Playing, 'started_at' => now()])->save();

        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}")->assertJsonPath('data.can.edit_rules', false);
        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", $edit(45))
            ->assertOk()
            ->assertJsonPath('data.room.turn_seconds', 60);
        $this->assertSame(60, $play->fresh()->turn_seconds);
    }

    public function test_the_organizer_cancels_a_game(): void
    {
        $game = Game::factory()->create();

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/cancel")->assertForbidden();
    }

    public function test_cannot_cancel_an_upcoming_game_with_other_players_or_an_ongoing_game(): void
    {
        $upcoming = Game::factory()->create();
        $upcoming->players()->attach(User::factory()->create());

        $this->actingAs($upcoming->organizer)->postJson("/api/games/{$upcoming->id}/cancel")
            ->assertForbidden()
            ->assertJsonPath('message', __('games.has_other_players'));

        $ongoing = Game::factory()->startingAt(now()->subMinutes(10))->create();
        $this->actingAs($ongoing->organizer)->postJson("/api/games/{$ongoing->id}/cancel")
            ->assertForbidden()
            ->assertJsonPath('message', __('games.started'));
    }

    public function test_transfer_and_leave_passes_organization_to_first_registered_player(): void
    {
        Notification::fake();
        $game = Game::factory()->private()->create();
        $previousOrganizer = $game->organizer;
        $first = User::factory()->create();
        $second = User::factory()->create();

        $game->players()->attach($first, ['created_at' => now()->subMinutes(10), 'updated_at' => now()->subMinutes(10)]);
        $game->players()->attach($second, ['created_at' => now()->subMinutes(5), 'updated_at' => now()->subMinutes(5)]);

        $this->actingAs($previousOrganizer)
            ->postJson("/api/games/{$game->id}/leave")
            ->assertOk();

        $fresh = $game->fresh();
        $this->assertSame($first->id, $fresh->organizer_id);
        $this->assertFalse($fresh->isPlayedBy($previousOrganizer));
        $this->assertTrue($fresh->isPlayedBy($first));
        $this->assertTrue($fresh->isVisibleTo($first));
        Notification::assertSentTo($first, GameOrganizerTransferred::class);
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

    public function test_a_game_its_organizer_does_not_end_stays_ongoing_past_its_estimated_end(): void
    {
        $game = Game::factory()->startingAt(now()->subHour())->create();

        $this->travelTo($game->ends_at->copy()->addHours(10));
        $this->getJson('/api/games?status=ongoing')->assertJsonPath('data.*.id', [$game->id]);
        $this->getJson('/api/games?status=past')->assertJsonCount(0, 'data');

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/end")->assertOk();
        $this->getJson('/api/games?status=ongoing')->assertJsonCount(0, 'data');
        $this->getJson('/api/games?status=past')->assertJsonPath('data.*.id', [$game->id]);
    }

    public function test_a_game_past_its_estimated_end_is_edited_without_changing_its_duration_and_told_again_after_a_new_one(): void
    {
        $game = Game::factory()->startingAt(now()->subMinutes(90))->create(['overtime_notified_at' => now()]);
        $edit = fn (int $durationMinutes): array => [
            'title' => 'Renamed',
            'visibility' => 'public',
            'capacity' => 8,
            'duration_minutes' => $durationMinutes,
            ...$this->placePayload(),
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

    public function test_the_organizer_changes_the_dates_in_place_when_no_other_player_is_registered(): void
    {
        Notification::fake();
        $game = Game::factory()->startingAt(now()->addDay())->create();
        $newStart = now()->addDays(3)->startOfMinute()->utc();

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", [
            'title' => $game->title,
            'visibility' => $game->visibility->value,
            'capacity' => $game->capacity,
            'description' => $game->description,
            'scheduled_at' => $newStart->toIso8601String(),
            'duration_minutes' => 90,
            'timezone' => 'Europe/Paris',
            ...$this->placePayload(),
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $game->id)
            ->assertJsonPath('data.duration_minutes', 90)
            ->assertJsonPath('data.timezone', 'Europe/Paris');

        $fresh = $game->fresh();
        $this->assertTrue($fresh->scheduled_at->equalTo($newStart));
        $this->assertTrue($fresh->ends_at->equalTo($newStart->copy()->addMinutes(90)));
        $this->assertNull($fresh->cancelled_at);
        Notification::assertNothingSent();
    }

    public function test_changing_the_dates_fails_when_another_player_registers(): void
    {
        $game = Game::factory()->startingAt(now()->addDay())->create(['timezone' => 'UTC']);
        $game->players()->attach(User::factory()->create());
        $originalStart = $game->scheduled_at;
        $originalEnd = $game->ends_at;

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", [
            'title' => $game->title,
            'visibility' => $game->visibility->value,
            'capacity' => $game->capacity,
            'description' => $game->description,
            'scheduled_at' => now()->addDays(5)->toIso8601String(),
            'duration_minutes' => 180,
            'timezone' => 'Europe/Paris',
            ...$this->placePayload(),
        ])->assertJsonValidationErrors(['scheduled_at' => __('games.validation.schedule_locked_by_players')]);

        $fresh = $game->fresh();
        $this->assertTrue($fresh->scheduled_at->equalTo($originalStart));
        $this->assertTrue($fresh->ends_at->equalTo($originalEnd));
        $this->assertSame('UTC', $fresh->timezone);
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

    public function test_the_organizer_changes_the_rules_of_a_game_before_it_starts(): void
    {
        Notification::fake();
        $game = Game::factory()->startingAt(now()->addDay())->create(['turn_seconds' => 80]);
        $game->players()->attach(User::factory()->create());
        $details = ['title' => $game->title, 'visibility' => 'public', 'capacity' => 8];

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", [
            ...$details,
            ...$this->placePayload([
                'turn_seconds' => 120,
                'score_threshold' => -2,
            ]),
        ])
            ->assertOk()
            ->assertJsonPath('data.room.turn_seconds', 120)
            ->assertJsonPath('data.word_settings', [
                'score_threshold' => -2,
            ]);
        Notification::assertNothingSent();
    }

    public function test_once_started_a_game_changes_its_details_and_duration_but_keeps_its_rules(): void
    {
        $game = Game::factory()->ongoing()->create(['title' => 'Animal night', 'turn_seconds' => 80]);
        $start = $game->scheduled_at;
        $details = ['title' => 'Food night', 'visibility' => 'public', 'capacity' => 10];

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", [...$details, 'duration_minutes' => 15])
            ->assertJsonValidationErrors(['duration_minutes' => __('games.validation.ends_in_past')]);

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}", [
            ...$details,
            'duration_minutes' => 180,
            ...$this->placePayload(['turn_seconds' => 120]),
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Food night')
            ->assertJsonPath('data.capacity', 10)
            ->assertJsonPath('data.duration_minutes', 180)
            ->assertJsonPath('data.room.turn_seconds', 120);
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

    public function test_the_visibility_of_a_cancelled_game_changes_for_its_organizer_and_not_for_a_player(): void
    {
        $cancelled = Game::factory()->cancelled()->create();
        $this->actingAs($cancelled->organizer)->putJson("/api/games/{$cancelled->id}/visibility", ['visibility' => 'private'])
            ->assertOk()
            ->assertJsonPath('data.visibility', 'private');
        $this->assertTrue($cancelled->fresh()->isPrivate());

        $over = Game::factory()->past()->create();
        $over->players()->attach($player = User::factory()->create());
        $this->actingAs($player)->putJson("/api/games/{$over->id}/visibility", ['visibility' => 'private'])
            ->assertForbidden();
        $this->actingAs($over->organizer)->putJson("/api/games/{$over->id}/visibility", ['visibility' => 'hidden'])
            ->assertJsonValidationErrors('visibility');
        $this->assertFalse($over->fresh()->isPrivate());
    }

    public function test_the_organizer_edits_the_title_description_and_visibility_of_a_game_in_any_status(): void
    {
        $games = [
            'upcoming' => Game::factory()->create(['title' => 'Old title', 'description' => 'Old desc']),
            'ongoing' => Game::factory()->ongoing()->create(['title' => 'Old title', 'description' => 'Old desc']),
            'past' => Game::factory()->past()->create(['title' => 'Old title', 'description' => 'Old desc']),
            'cancelled' => Game::factory()->cancelled()->create(['title' => 'Old title', 'description' => 'Old desc']),
        ];

        foreach ($games as $status => $game) {
            $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}")
                ->assertJsonPath('data.can.update_details', true);

            $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/details", [
                'title' => "New {$status} title",
                'description' => "New {$status} description",
                'visibility' => 'private',
            ])
                ->assertOk()
                ->assertJsonPath('data.title', "New {$status} title")
                ->assertJsonPath('data.description', "New {$status} description")
                ->assertJsonPath('data.visibility', 'private');

            $fresh = $game->fresh();
            $this->assertSame("New {$status} title", $fresh->title);
            $this->assertSame("New {$status} description", $fresh->description);
            $this->assertTrue($fresh->isPrivate());
        }

        // Clearing the title regenerates one; clearing the description stores null.
        $past = $games['past'];
        $this->actingAs($past->organizer)->putJson("/api/games/{$past->id}/details", [
            'title' => '   ',
            'description' => '   ',
        ])
            ->assertOk()
            ->assertJsonPath('data.description', null);
        $this->assertNotEmpty($past->fresh()->title);
        $this->assertNotSame('New past title', $past->fresh()->title);
        $this->assertNull($past->fresh()->description);
    }

    public function test_only_the_organizer_edits_the_details_of_a_game_and_input_is_validated(): void
    {
        $past = Game::factory()->past()->private()->create(['title' => 'Original', 'description' => 'Initial']);
        $player = User::factory()->create();
        $past->players()->attach($player);
        $past->viewers()->attach($player);
        $stranger = User::factory()->create();

        $this->actingAs($player)->putJson("/api/games/{$past->id}/details", [
            'title' => 'Hacked',
            'description' => 'Hacked',
        ])->assertForbidden();

        $this->actingAs($stranger)->putJson("/api/games/{$past->id}/details", [
            'title' => 'Hacked',
            'description' => 'Hacked',
        ])->assertNotFound();

        $this->actingAs($past->organizer)->putJson("/api/games/{$past->id}/details", [
            'title' => str_repeat('a', Game::TITLE_MAX_LENGTH + 1),
            'description' => str_repeat('b', Game::DESCRIPTION_MAX_LENGTH + 1),
            'visibility' => 'hidden',
        ])->assertJsonValidationErrors(['title', 'description', 'visibility']);

        $fresh = $past->fresh();
        $this->assertSame('Original', $fresh->title);
        $this->assertSame('Initial', $fresh->description);
    }

    public function test_rescheduling_cancels_the_game_and_plans_another_one_without_its_players_who_still_see_it(): void
    {
        $game = Game::factory()->private()->withCapacity(6)->create(['title' => 'Animal night']);
        $player = User::factory()->create();
        $game->players()->attach($player);

        $response = $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/reschedule", $this->payload([
            'title' => 'Food night',
            'visibility' => 'private',
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.title', 'Food night')
            ->assertJsonPath('data.visibility', 'private')
            ->assertJsonPath('data.word_groups.*.id', $game->wordGroups()->pluck('word_groups.id')->all())
            ->assertJsonPath('data.players_count', 1)
            ->assertJsonPath('data.word_settings', ['score_threshold' => -1]);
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

    public function test_deleting_an_active_game_with_other_players_is_forbidden_and_allowed_when_alone(): void
    {
        $game = Game::factory()->create();
        $player = User::factory()->create();
        $game->players()->attach($player);

        $this->actingAs($game->organizer)->deleteJson("/api/games/{$game->id}")
            ->assertForbidden()
            ->assertJsonPath('message', __('games.has_other_players'));
        $this->assertModelExists($game);

        $alone = Game::factory()->create();
        $this->actingAs($alone->organizer)->deleteJson("/api/games/{$alone->id}")->assertNoContent();
        $this->assertModelMissing($alone);

        $cancelled = Game::factory()->cancelled()->create();
        $cancelled->players()->attach(User::factory()->create());
        $this->actingAs($cancelled->organizer)->deleteJson("/api/games/{$cancelled->id}")->assertNoContent();
        $this->assertModelMissing($cancelled);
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
        $older = Game::factory()->startingAt(now()->subDays(3))->create(['ended_at' => now()->subDays(3)->addHour()]);
        $recent = Game::factory()->startingAt(now()->subDays(2))->create(['ended_at' => now()->subDays(2)->addHour()]);
        $upcoming = Game::factory()->startingAt(now()->addDay())->create();

        $this->getJson('/api/games?status=past')->assertJsonPath('data.*.id', [$recent->id, $older->id]);
        $this->getJson('/api/games?status[]=past&status[]=upcoming')->assertJsonPath('data.*.id', [$older->id, $recent->id, $upcoming->id]);
    }

    public function test_lists_the_past_and_cancelled_games_a_user_played_the_most_recent_first(): void
    {
        $user = User::factory()->create();
        $older = Game::factory()->startingAt(now()->subDays(3))->create(['ended_at' => now()->subDays(3)->addHour()]);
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

    public function test_filters_the_games_by_drawers(): void
    {
        $soloOrganizer = Game::factory()->startingAt(now()->addDay())->create(['only_organizer_draws' => true]);
        $everyone = Game::factory()->startingAt(now()->addDays(2))->create(['only_organizer_draws' => false]);

        $this->getJson('/api/games?drawers=organizer')->assertOk()->assertJsonPath('data.*.id', [$soloOrganizer->id]);
        $this->getJson('/api/games?drawers=everyone')->assertOk()->assertJsonPath('data.*.id', [$everyone->id]);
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

    public function test_filters_games_by_organizer_id_and_player_for_members_only(): void
    {
        $alice = User::factory()->create();
        $viewer = User::factory()->create();

        $organized = Game::factory()->organizedBy($alice)->startingAt(now()->addDay())->create();
        Game::factory()->startingAt(now()->addDay())->create();

        $playedGame = Game::factory()->past()->create();
        $play = GamePlay::factory()->for($playedGame)->create();
        $play->participants()->attach($alice->id, ['score' => 100, 'turn_order' => 1]);

        $excludedGame = Game::factory()->past()->create();
        $excludedPlay = GamePlay::factory()->for($excludedGame)->create();
        $excludedPlay->participants()->attach($alice->id, ['score' => 0, 'turn_order' => 1, 'excluded_at' => now()]);

        $this->actingAs($viewer)
            ->getJson("/api/games?organizer_id={$alice->id}")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$organized->id]);

        $this->actingAs($viewer)
            ->getJson("/api/games?player={$alice->id}&status=past")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$playedGame->id]);

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/games?organizer_id={$alice->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['organizer_id']);
        $this->getJson("/api/games?player={$alice->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['player']);
    }
}
