<?php

namespace Tests\Feature;

use App\Enums\GamePlayStatus;
use App\Enums\GameTeam;
use App\Events\GamePlayUpdated;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class AddGameTimeCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_time_fails_for_invalid_seconds_unknown_or_ended_game(): void
    {
        $this->artisan('games:add-time', ['game' => '00000000-0000-0000-0000-000000000000', 'seconds' => 30])
            ->assertFailed();

        [$game, $play] = $this->startedMimicGame(['mimic_clue_seconds' => 45]);

        $this->artisan('games:add-time', ['game' => $game->id, 'seconds' => 0])
            ->assertFailed();

        $play->forceFill(['status' => GamePlayStatus::Ended, 'ended_at' => now()])->save();

        $this->artisan('games:add-time', ['game' => $game->id, 'seconds' => 30])
            ->assertFailed();
    }

    public function test_add_time_extends_intercept_phase_deadline(): void
    {
        Event::fake([GamePlayUpdated::class]);

        [$game, $play] = $this->startedInterceptGame(['intercept_choosing_seconds' => 30]);
        $round = $play->currentInterceptRound();
        $originalEndsAt = $round->phase_ends_at->copy();

        $this->artisan('games:add-time', ['game' => $game->id, 'seconds' => 45])
            ->assertSuccessful();

        $this->assertSame(45, (int) $originalEndsAt->diffInSeconds($round->fresh()->phase_ends_at, false));
    }

    public function test_add_time_extends_mimic_phase_deadline(): void
    {
        Event::fake([GamePlayUpdated::class]);

        [$game, $play] = $this->startedMimicGame(['mimic_clue_seconds' => 45]);
        $round = $play->currentMimicRound();
        $originalEndsAt = $round->phase_ends_at->copy();

        $this->artisan('games:add-time', ['game' => $game->id, 'seconds' => 30])
            ->assertSuccessful();

        $this->assertSame(30, (int) $originalEndsAt->diffInSeconds($round->fresh()->phase_ends_at, false));
    }

    public function test_add_time_extends_spygrid_phase_deadline(): void
    {
        Event::fake([GamePlayUpdated::class]);

        [$game, $play] = $this->startedSpygridGame(['spygrid_clue_seconds' => 60]);
        $round = $play->currentSpygridRound();
        $originalEndsAt = $round->phase_ends_at->copy();

        $this->artisan('games:add-time', ['game' => $game->id, 'seconds' => 25])
            ->assertSuccessful();

        $this->assertSame(25, (int) $originalEndsAt->diffInSeconds($round->fresh()->phase_ends_at, false));
    }

    public function test_add_time_fails_without_mutating_started_at_when_phase_is_unlimited(): void
    {
        Event::fake([GamePlayUpdated::class]);

        [$game, $play] = $this->startedMimicGame(['mimic_clue_seconds' => null]);
        $round = $play->currentMimicRound();
        $this->assertNull($round->phase_ends_at);
        $originalStartedAt = $round->phase_started_at->copy();

        $this->artisan('games:add-time', ['game' => $game->id, 'seconds' => 30])
            ->assertFailed();

        $round->refresh();
        $this->assertNull($round->phase_ends_at);
        $this->assertTrue($round->phase_started_at->equalTo($originalStartedAt));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{Game, GamePlay}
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

        return [$game, $play->fresh()];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{Game, GamePlay}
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

        return [$game, $play->fresh()];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{Game, GamePlay}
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

        return [$game, $play->fresh()];
    }
}
