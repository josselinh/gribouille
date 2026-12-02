<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\Locale;
use App\Models\Game;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class GameControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'scheduled_at' => now()->addDays(3)->setTime(18, 0)->toIso8601String(),
            'duration_minutes' => 90,
            'capacity' => 10,
            'timezone' => 'Europe/Paris',
            'description' => '  Bring your friends!  ',
            ...$overrides,
        ];
    }

    public function test_plans_a_game_on_a_group_and_registers_its_organizer(): void
    {
        $organizer = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->inLanguage(Locale::Fr)->create(['name' => 'Animaux']);
        $scheduledAt = Carbon::parse('2027-01-15 19:30:00', 'Europe/Paris');

        $response = $this->actingAs($organizer)->postJson("/api/word-groups/{$wordGroup->id}/games", $this->payload([
            'scheduled_at' => $scheduledAt->toIso8601String(),
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.resource', ['kind' => 'word-groups', 'id' => $wordGroup->id, 'name' => 'Animaux'])
            ->assertJsonPath('data.language', 'fr')
            ->assertJsonPath('data.scheduled_at', '2027-01-15T18:30:00+00:00')
            ->assertJsonPath('data.duration_minutes', 90)
            ->assertJsonPath('data.timezone', 'Europe/Paris')
            ->assertJsonPath('data.description', 'Bring your friends!')
            ->assertJsonPath('data.players_count', 1)
            ->assertJsonPath('data.players.0.id', $organizer->id)
            ->assertJsonPath('data.organizer.id', $organizer->id);
        $game = Game::query()->sole();
        $this->assertTrue($game->isOrganizedBy($organizer));
        $this->assertTrue($game->isPlayedBy($organizer));
    }

    public function test_plans_a_game_on_a_collection(): void
    {
        $groupCollection = GroupCollection::factory()->public()->create();

        $this->actingAs(User::factory()->create())->postJson("/api/group-collections/{$groupCollection->id}/games", $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.resource.kind', 'group-collections');
    }

    public function test_a_private_item_hidden_from_the_user_answers_404_and_one_only_its_creator_sees_403(): void
    {
        $creator = User::factory()->create();
        $wordGroup = WordGroup::factory()->private()->closedToContributions()->createdBy($creator)->create();

        $this->actingAs(User::factory()->create())->postJson("/api/word-groups/{$wordGroup->id}/games", $this->payload())->assertNotFound();
        $this->actingAs($creator)->postJson("/api/word-groups/{$wordGroup->id}/games", $this->payload())
            ->assertForbidden()
            ->assertJsonPath('message', __('games.not_allowed_on_private_item'));
    }

    public function test_guests_cannot_plan_a_game(): void
    {
        $this->postJson('/api/word-groups/'.WordGroup::factory()->public()->create()->id.'/games', $this->payload())->assertUnauthorized();
    }

    public function test_validates_the_game(): void
    {
        $wordGroup = WordGroup::factory()->public()->create();

        $this->actingAs(User::factory()->create())->postJson("/api/word-groups/{$wordGroup->id}/games", [
            'scheduled_at' => now()->subHour()->toIso8601String(),
            'duration_minutes' => 10,
            'capacity' => 21,
            'timezone' => 'Mars/Olympus',
            'description' => str_repeat('a', Game::DESCRIPTION_MAX_LENGTH + 1),
        ])->assertJsonValidationErrors([
            'scheduled_at' => __('games.validation.in_the_past'),
            'duration_minutes',
            'capacity',
            'timezone',
            'description',
        ]);
        $this->actingAs(User::factory()->create())->postJson("/api/word-groups/{$wordGroup->id}/games", $this->payload([
            'scheduled_at' => now()->addMonths(Game::MAX_MONTHS_AHEAD)->addDay()->toIso8601String(),
        ]))->assertJsonValidationErrors(['scheduled_at' => __('games.validation.too_far', ['months' => Game::MAX_MONTHS_AHEAD])]);
    }

    public function test_limits_the_games_to_come_a_user_organizes(): void
    {
        $organizer = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->create();
        Game::factory()->count(Game::MAX_UPCOMING_PER_ORGANIZER)->on($wordGroup)->organizedBy($organizer)->create();
        Game::factory()->on($wordGroup)->organizedBy($organizer)->past()->create();

        $this->actingAs($organizer)->postJson("/api/word-groups/{$wordGroup->id}/games", $this->payload())
            ->assertJsonValidationErrors(['scheduled_at' => __('games.validation.too_many', ['max' => Game::MAX_UPCOMING_PER_ORGANIZER])]);

        $organizer->organizedGames()->active()->first()->forceFill(['cancelled_at' => now()])->save();
        $this->actingAs($organizer)->postJson("/api/word-groups/{$wordGroup->id}/games", $this->payload())->assertCreated();
    }

    public function test_shows_a_game_without_the_names_to_guests_and_the_link_only_to_its_players(): void
    {
        $game = Game::factory()->ongoing()->create();
        $game->forceFill(['skribbl_url' => 'https://skribbl.io/?AbCd1234'])->save();
        $player = User::factory()->create();
        $game->players()->attach($player);

        $this->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'ongoing')
            ->assertJsonPath('data.players_count', 2)
            ->assertJsonMissingPath('data.organizer')
            ->assertJsonMissingPath('data.players')
            ->assertJsonPath('data.skribbl_url', null);
        $this->actingAs(User::factory()->create())->getJson("/api/games/{$game->id}")
            ->assertJsonPath('data.registration', null)
            ->assertJsonPath('data.skribbl_url', null)
            ->assertJsonPath('data.can.register', true);
        $this->actingAs($player)->getJson("/api/games/{$game->id}")
            ->assertJsonPath('data.registration', ['remind_day_before' => false, 'remind_hour_before' => false])
            ->assertJsonPath('data.skribbl_url', 'https://skribbl.io/?AbCd1234')
            ->assertJsonPath('data.can.unregister', true);
    }

    public function test_a_game_of_a_hidden_item_answers_404(): void
    {
        $game = Game::factory()->on(WordGroup::factory()->private()->openToContributions()->create())->create();

        $this->actingAs(User::factory()->create())->getJson("/api/games/{$game->id}")->assertNotFound();
        $this->getJson("/api/games/{$game->id}")->assertNotFound();
    }

    public function test_the_organizer_publishes_the_link_of_the_room(): void
    {
        $game = Game::factory()->startingAt(now()->addMinutes(10))->create();

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/link", ['url' => ' https://skribbl.io/?AbCd1234 '])
            ->assertOk()
            ->assertJsonPath('data.skribbl_url', 'https://skribbl.io/?AbCd1234');
        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/link", ['url' => 'https://example.com/?AbCd1234'])
            ->assertJsonValidationErrors(['url' => __('games.validation.skribbl_url')]);
    }

    public function test_the_link_cannot_be_published_too_early_nor_by_a_player(): void
    {
        $game = Game::factory()->create();
        $player = User::factory()->create();
        $game->players()->attach($player);

        $this->actingAs($game->organizer)->putJson("/api/games/{$game->id}/link", ['url' => 'https://skribbl.io/?AbCd1234'])
            ->assertForbidden()
            ->assertJsonPath('message', __('games.link_not_yet', ['minutes' => Game::LINK_OPENS_MINUTES_BEFORE]));
        $this->actingAs($player)->putJson("/api/games/{$game->id}/link", ['url' => 'https://skribbl.io/?AbCd1234'])->assertForbidden();
        $this->assertNull($game->fresh()->skribbl_url);
    }

    public function test_the_organizer_cancels_a_game(): void
    {
        $game = Game::factory()->create();

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/cancel")->assertForbidden();
    }

    public function test_rescheduling_cancels_the_game_and_plans_another_one_without_its_players(): void
    {
        $game = Game::factory()->withCapacity(6)->create();
        $game->players()->attach(User::factory()->create());

        $response = $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/reschedule", $this->payload());

        $response->assertCreated()
            ->assertJsonPath('data.resource.id', $game->word_group_id)
            ->assertJsonPath('data.players_count', 1);
        $this->assertNotNull($game->fresh()->cancelled_at);
        $this->assertSame($response->json('data.id'), $game->fresh()->rescheduled_to_id);
    }

    public function test_rescheduling_does_not_count_the_rescheduled_game_in_the_limit(): void
    {
        $organizer = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->create();
        $games = Game::factory()->count(Game::MAX_UPCOMING_PER_ORGANIZER)->on($wordGroup)->organizedBy($organizer)->create();

        $this->actingAs($organizer)->postJson("/api/games/{$games->first()->id}/reschedule", $this->payload())->assertCreated();
    }

    public function test_only_the_organizer_deletes_a_game(): void
    {
        $game = Game::factory()->past()->create();

        $this->actingAs(User::factory()->create())->deleteJson("/api/games/{$game->id}")->assertForbidden();
        $this->actingAs($game->organizer)->deleteJson("/api/games/{$game->id}")->assertNoContent();
        $this->assertModelMissing($game);
    }

    public function test_lists_the_games_to_come_neither_cancelled_nor_suspended_soonest_first(): void
    {
        $later = Game::factory()->startingAt(now()->addDays(5))->create();
        $sooner = Game::factory()->startingAt(now()->addDays(2))->create();
        $ongoing = Game::factory()->ongoing()->create();
        Game::factory()->cancelled()->create();
        Game::factory()->suspended()->create();
        Game::factory()->past()->create();
        Game::factory()->on(WordGroup::factory()->private()->openToContributions()->create())->create();

        $this->getJson('/api/games')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$ongoing->id, $sooner->id, $later->id]);
    }

    public function test_lists_the_past_games_most_recent_first(): void
    {
        $older = Game::factory()->startingAt(now()->subDays(5))->create();
        $recent = Game::factory()->past()->create();
        Game::factory()->create();

        $this->getJson('/api/games?when=past')->assertJsonPath('data.*.id', [$recent->id, $older->id]);
    }

    public function test_sorts_by_seats_left_and_filters_by_language_and_resource_name(): void
    {
        $roomy = Game::factory()->on(WordGroup::factory()->public()->inLanguage(Locale::Fr)->create(['name' => 'Animaux']))->withCapacity(10)->create();
        $crowded = Game::factory()->on(WordGroup::factory()->public()->inLanguage(Locale::Fr)->create(['name' => 'Métiers']))->withCapacity(3)->create();
        Game::factory()->on(WordGroup::factory()->public()->inLanguage(Locale::En)->create())->create();

        $this->getJson('/api/games?language=fr&sort=seats')->assertJsonPath('data.*.id', [$roomy->id, $crowded->id]);
        $this->getJson('/api/games?language=fr&sort=seats&direction=asc')->assertJsonPath('data.*.id', [$crowded->id, $roomy->id]);
        $this->getJson('/api/games?q=anim')->assertJsonPath('data.*.id', [$roomy->id]);
    }

    public function test_sorts_by_the_date_the_games_were_planned(): void
    {
        $plannedFirst = Game::factory()->create(['created_at' => now()->subDay()]);
        $plannedLast = Game::factory()->create();

        $this->getJson('/api/games?sort=planned')->assertJsonPath('data.*.id', [$plannedLast->id, $plannedFirst->id]);
    }

    public function test_lists_every_game_of_a_resource_and_hides_those_of_a_hidden_one(): void
    {
        $wordGroup = WordGroup::factory()->public()->create();
        $cancelled = Game::factory()->on($wordGroup)->cancelled()->create();
        Game::factory()->create();
        $hidden = WordGroup::factory()->private()->openToContributions()->create();

        $this->getJson("/api/games?word_group_id={$wordGroup->id}")->assertJsonPath('data.*.id', [$cancelled->id]);
        $this->actingAs(User::factory()->create())->getJson("/api/games?word_group_id={$hidden->id}")->assertNotFound();
    }

    public function test_the_calendar_event_gives_the_dates_in_utc_and_the_page_of_the_game(): void
    {
        $game = Game::factory()
            ->on(WordGroup::factory()->public()->create(['name' => 'Animals, farm; pets']))
            ->startingAt(Carbon::parse('2027-01-15 19:30:00', 'Europe/Paris'))
            ->create();

        $response = $this->getJson("/api/games/{$game->id}/calendar.ics");

        $response->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=UTF-8');
        $this->assertStringContainsString("DTSTART:20270115T183000Z\r\n", $response->getContent());
        $this->assertStringContainsString("DTEND:20270115T193000Z\r\n", $response->getContent());
        $this->assertStringContainsString('SUMMARY:Skribbl.io game: Animals\, farm\; pets', $response->getContent());
        $this->assertStringContainsString('URL:'.url("/games/{$game->id}"), $response->getContent());
    }

    public function test_filters_by_state_showing_cancelled_and_suspended_games_to_everyone(): void
    {
        $upcoming = Game::factory()->startingAt(now()->addDay())->create();
        $ongoing = Game::factory()->ongoing()->create();
        $past = Game::factory()->past()->create();
        $cancelled = Game::factory()->cancelled()->create();
        $suspended = Game::factory()->suspended()->create();

        $this->getJson('/api/games?status=upcoming')->assertJsonPath('data.*.id', [$upcoming->id]);
        $this->getJson('/api/games?status=ongoing')->assertJsonPath('data.*.id', [$ongoing->id]);
        $this->getJson('/api/games?status=past')->assertJsonPath('data.*.id', [$past->id]);
        $this->getJson('/api/games?status=cancelled')->assertJsonPath('data.*.id', [$cancelled->id]);
        $this->getJson('/api/games?status=suspended')->assertJsonPath('data.*.id', [$suspended->id]);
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

    public function test_filters_the_games_by_several_languages(): void
    {
        $french = Game::factory()->on(WordGroup::factory()->public()->inLanguage(Locale::Fr)->create())->create();
        Game::factory()->on(WordGroup::factory()->public()->inLanguage(Locale::De)->create())->create();
        $english = Game::factory()->on(WordGroup::factory()->public()->inLanguage(Locale::En)->create())->startingAt(now()->addDays(40))->create();

        $this->getJson('/api/games?language[]=fr&language[]=en')->assertJsonPath('data.*.id', [$french->id, $english->id]);
    }
}
