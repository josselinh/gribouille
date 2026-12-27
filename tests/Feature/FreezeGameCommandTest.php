<?php

namespace Tests\Feature;

use App\Enums\GameGuessingTurnStatus;
use App\Enums\GameInterceptRoundStatus;
use App\Enums\GameMimicRoundStatus;
use App\Enums\GamePlayStatus;
use App\Enums\GameSpygridRoundStatus;
use App\Enums\GameTeam;
use App\Enums\GuessOutcome;
use App\Events\GamePlayUpdated;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class FreezeGameCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_freeze_stops_the_timer_without_blocking_play_and_unfreeze_shifts_deadlines(): void
    {
        Event::fake([GamePlayUpdated::class]);

        [$game, $play, $organizer, $player] = $this->startedGuessingGame(['apple']);
        $turn = $play->currentTurn();
        $this->assertNotNull($turn);
        $this->assertTrue($turn->isChoosing());

        $originalDeadline = $turn->choosing_ends_at->copy();

        $this->artisan('games:freeze', ['game' => $game->id])
            ->assertSuccessful();

        $play->refresh();
        $this->assertTrue($play->isFrozen());

        // Time advances past the choosing deadline, yet the turn does not advance.
        $this->travel(120)->seconds();
        $play->progress();
        $this->assertTrue($turn->fresh()->isChoosing());

        // Players can still act while frozen.
        $this->assertTrue($play->choose($turn->drawer, $turn->choices[0]));
        $turn->refresh();
        $this->assertSame(GameGuessingTurnStatus::Drawing, $turn->status);
        $this->assertNotNull($play->fresh()->frozen_at);
        $drawingEndsAt = $turn->ends_at->copy();

        // Advance time past the drawing deadline while still frozen.
        $this->travel(300)->seconds();
        $play->progress();
        $this->assertSame(GameGuessingTurnStatus::Drawing, $turn->fresh()->status);

        // Unfreezing clears frozen_at and shifts the active deadline forward by the frozen duration.
        $this->artisan('games:freeze', ['game' => $game->id, '--unfreeze' => true])
            ->assertSuccessful();

        $play->refresh();
        $turn->refresh();
        $this->assertFalse($play->isFrozen());
        $this->assertTrue($turn->ends_at->greaterThan($drawingEndsAt->copy()->addSeconds(290)));
        $this->assertTrue($turn->ends_at->isFuture());

        // Guessing still works after unfreezing.
        $guesser = $turn->drawer_id === $organizer->id ? $player : $organizer;
        $this->assertSame(GuessOutcome::Correct, $play->say($guesser, $turn->word)['outcome']);
    }

    public function test_freeze_fails_for_unknown_or_non_playing_game(): void
    {
        $this->artisan('games:freeze', ['game' => '00000000-0000-0000-0000-000000000000'])
            ->assertFailed();

        $organizer = User::factory()->create();
        $game = Game::factory()->onGribouille()->organizedBy($organizer)->create();

        $this->artisan('games:freeze', ['game' => $game->id])
            ->assertFailed();

        $play = GamePlay::open($game);
        $play->forceFill(['status' => GamePlayStatus::Ended, 'ended_at' => now()])->save();

        $this->artisan('games:freeze', ['game' => $game->id])
            ->assertFailed();
    }

    public function test_freeze_stops_the_lobby_countdown_and_unfreeze_shifts_launches_at(): void
    {
        Event::fake([GamePlayUpdated::class]);

        $organizer = User::factory()->create();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        Word::factory()->for($group)->create(['name' => 'apple']);

        $game = Game::factory()
            ->onGribouille()
            ->organizedBy($organizer)
            ->on($group)
            ->create([
                'scheduled_at' => now()->addMinutes(2),
                'ends_at' => now()->addHour(),
                'score_threshold' => -1,
            ]);
        $game->players()->attach([$first->id, $second->id]);

        $play = GamePlay::open($game);
        $play->markPresent($first);
        $play->markPresent($second);
        $this->assertNotNull($play->launches_at);
        $originalLaunchesAt = $play->launches_at->copy();

        $this->artisan('games:freeze', ['game' => $game->id])
            ->assertSuccessful();

        $this->travel(300)->seconds();
        $play->refresh();
        $play->progress();
        $this->assertSame(GamePlayStatus::Lobby, $play->fresh()->status);

        $this->artisan('games:freeze', ['game' => $game->id, '--unfreeze' => true])
            ->assertSuccessful();

        $play->refresh();
        $this->assertFalse($play->isFrozen());
        $this->assertTrue($play->launches_at->greaterThan($originalLaunchesAt->copy()->addSeconds(290)));
        $this->assertTrue($play->launches_at->isFuture());
    }

    public function test_unfreeze_fails_when_game_is_not_frozen(): void
    {
        [$game] = $this->startedGuessingGame(['apple']);

        $this->artisan('games:freeze', ['game' => $game->id, '--unfreeze' => true])
            ->assertFailed();
    }

    public function test_freeze_stops_intercept_timer_and_syncs_frozen_at_on_phase_transition(): void
    {
        Event::fake([GamePlayUpdated::class]);

        [$game, $play, $players] = $this->startedInterceptGame([
            'intercept_choosing_seconds' => 30,
            'intercept_writing_seconds' => 120,
        ]);
        $round = $play->currentInterceptRound();
        $this->assertNotNull($round);
        $this->assertSame(GameInterceptRoundStatus::ChoosingWord, $round->status);

        $this->artisan('games:freeze', ['game' => $game->id])->assertSuccessful();

        $this->travel(120)->seconds();
        $play->progress();
        $this->assertSame(GameInterceptRoundStatus::ChoosingWord, $round->fresh()->status);

        // Players choose the word while frozen: the new phase starts with a fresh timer and frozen_at syncs to now().
        $byId = collect($players)->keyBy('id');
        foreach ($round->clue_giver_ids as $giverId) {
            $this->assertTrue($play->voteInterceptWord($byId->get($giverId), $round->word_choices[0]));
        }

        $round->refresh();
        $this->assertSame(GameInterceptRoundStatus::WritingClues, $round->status);
        $writingEndsAt = $round->phase_ends_at->copy();

        $this->travel(15)->seconds();
        $this->artisan('games:freeze', ['game' => $game->id, '--unfreeze' => true])->assertSuccessful();

        $round->refresh();
        $this->assertFalse($play->fresh()->isFrozen());
        $diff = $writingEndsAt->diffInSeconds($round->phase_ends_at, false);
        $this->assertGreaterThanOrEqual(14, $diff);
        $this->assertLessThanOrEqual(16, $diff);
    }

    public function test_freeze_stops_mimic_timer_and_syncs_frozen_at_on_clue_turn_transition(): void
    {
        Event::fake([GamePlayUpdated::class]);

        [$game, $play, $players] = $this->startedMimicGame([
            'mimic_grid_size' => 9,
            'mimic_clue_seconds' => 45,
        ]);
        $round = $play->currentMimicRound();
        $this->assertNotNull($round);
        $this->assertSame(GameMimicRoundStatus::GivingClues, $round->status);

        $this->artisan('games:freeze', ['game' => $game->id])->assertSuccessful();

        $this->travel(120)->seconds();
        $play->progress();
        $this->assertSame(0, $round->fresh()->current_turn_index);

        // Players remain connected in the live room.
        foreach ($players as $player) {
            $play->markPresent($player);
        }

        $speaker = collect($players)->firstWhere('id', $round->currentSpeakerId());
        $this->assertTrue($play->submitMimicClue($speaker, 'lighthouse'));

        $round->refresh();
        $this->assertSame(1, $round->current_turn_index);
        $nextEndsAt = $round->phase_ends_at->copy();

        $this->travel(10)->seconds();
        $this->artisan('games:freeze', ['game' => $game->id, '--unfreeze' => true])->assertSuccessful();

        $round->refresh();
        $this->assertFalse($play->fresh()->isFrozen());
        $diff = $nextEndsAt->diffInSeconds($round->phase_ends_at, false);
        $this->assertGreaterThanOrEqual(9, $diff);
        $this->assertLessThanOrEqual(11, $diff);
    }

    public function test_freeze_stops_spygrid_timer_and_syncs_frozen_at_on_clue_submission(): void
    {
        Event::fake([GamePlayUpdated::class]);

        [$game, $play, $players] = $this->startedSpygridGame([
            'spygrid_grid_size' => 16,
            'spygrid_clue_seconds' => 60,
            'spygrid_guessing_seconds' => 120,
        ]);
        $round = $play->currentSpygridRound();
        $this->assertNotNull($round);
        $this->assertSame(GameSpygridRoundStatus::GivingClue, $round->status);

        $this->artisan('games:freeze', ['game' => $game->id])->assertSuccessful();

        $this->travel(120)->seconds();
        $play->progress();
        $this->assertSame(GameSpygridRoundStatus::GivingClue, $round->fresh()->status);

        $spymaster = collect($players)->firstWhere('id', $round->team_a_spymaster_id);
        $this->assertTrue($play->submitSpygridClue($spymaster, 'ocean', 2));

        $round->refresh();
        $this->assertSame(GameSpygridRoundStatus::Guessing, $round->status);
        $guessingEndsAt = $round->phase_ends_at->copy();

        $this->travel(12)->seconds();
        $this->artisan('games:freeze', ['game' => $game->id, '--unfreeze' => true])->assertSuccessful();

        $round->refresh();
        $this->assertFalse($play->fresh()->isFrozen());
        $diff = $guessingEndsAt->diffInSeconds($round->phase_ends_at, false);
        $this->assertGreaterThanOrEqual(11, $diff);
        $this->assertLessThanOrEqual(13, $diff);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{Game, GamePlay, list<User>}
     */
    private function startedInterceptGame(array $overrides = []): array
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        foreach (['lighthouse', 'volcano', 'compass'] as $word) {
            Word::factory()->for($group)->create(['name' => $word]);
        }

        $game = Game::factory()
            ->intercept()
            ->organizedBy($organizer)
            ->on($group)
            ->startingAt(now()->addMinutes(5))
            ->create($overrides);

        $players = [$organizer];
        for ($i = 1; $i < 4; $i++) {
            $player = User::factory()->create();
            $game->players()->attach($player->id, ['reminder' => Game::DEFAULT_REMINDER]);
            $players[] = $player;
        }

        $play = GamePlay::open($game);
        foreach ($players as $player) {
            $play->markPresent($player);
        }
        $play->chooseInterceptTeam($players[0], GameTeam::A);
        $play->chooseInterceptTeam($players[1], GameTeam::A);
        $play->chooseInterceptTeam($players[2], GameTeam::B);
        $play->chooseInterceptTeam($players[3], GameTeam::B);
        $this->assertTrue($play->launchByOrganizer());

        return [$game, $play->fresh(), $players];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{Game, GamePlay, list<User>}
     */
    private function startedMimicGame(array $overrides = []): array
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        foreach (range(1, 16) as $i) {
            Word::factory()->for($group)->create(['name' => "mimicword{$i}"]);
        }

        $game = Game::factory()
            ->mimic()
            ->organizedBy($organizer)
            ->on($group)
            ->startingAt(now()->addMinutes(5))
            ->create($overrides);

        $players = [$organizer];
        for ($i = 1; $i < 3; $i++) {
            $player = User::factory()->create();
            $game->players()->attach($player->id, ['reminder' => Game::DEFAULT_REMINDER]);
            $players[] = $player;
        }

        $play = GamePlay::open($game);
        foreach ($players as $player) {
            $play->markPresent($player);
        }
        $this->assertTrue($play->launchByOrganizer());

        return [$game, $play->fresh(), $players];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{Game, GamePlay, list<User>}
     */
    private function startedSpygridGame(array $overrides = []): array
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        foreach (range(1, 25) as $i) {
            Word::factory()->for($group)->create(['name' => "agent{$i}"]);
        }

        $game = Game::factory()
            ->spygrid()
            ->organizedBy($organizer)
            ->on($group)
            ->startingAt(now()->addMinutes(5))
            ->create($overrides);

        $players = [$organizer];
        for ($i = 1; $i < 4; $i++) {
            $player = User::factory()->create();
            $game->players()->attach($player->id, ['reminder' => Game::DEFAULT_REMINDER]);
            $players[] = $player;
        }

        $play = GamePlay::open($game);
        foreach ($players as $player) {
            $play->markPresent($player);
        }
        $play->chooseInterceptTeam($players[0], GameTeam::A);
        $play->chooseInterceptTeam($players[1], GameTeam::A);
        $play->chooseInterceptTeam($players[2], GameTeam::B);
        $play->chooseInterceptTeam($players[3], GameTeam::B);
        $this->assertTrue($play->launchByOrganizer());

        return [$game, $play->fresh(), $players];
    }

    /**
     * @param  array<int, string>  $words
     * @return array{Game, GamePlay, User, User}
     */
    private function startedGuessingGame(array $words): array
    {
        $organizer = User::factory()->create();
        $player = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        foreach ($words as $word) {
            Word::factory()->for($group)->create(['name' => $word]);
        }

        $game = Game::factory()
            ->onGribouille()
            ->organizedBy($organizer)
            ->on($group)
            ->create([
                'scheduled_at' => now()->subMinute(),
                'ends_at' => now()->addHour(),
                'score_threshold' => -1,
            ]);
        $game->players()->attach($player);

        $play = GamePlay::open($game);
        $play->markPresent($organizer);
        $play->markPresent($player);
        $this->assertTrue($play->launchByOrganizer());

        return [$game, $play->fresh(), $organizer, $player];
    }
}
