<?php

namespace Tests\Feature\Models;

use App\Enums\GameMode;
use App\Enums\GamePlayEndReason;
use App\Enums\GamePlayStatus;
use App\Enums\GameTelephoneRoundStatus;
use App\Enums\GameTelephoneStepKind;
use App\Enums\GameTelephoneVoteValue;
use App\Models\Game;
use App\Models\GameDrawingReport;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use App\Services\GamePlays\TelephoneEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TelephoneGamePlayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        Notification::fake();
        Storage::fake('local');
    }

    /**
     * @param  list<string>  $words
     * @return array{0: Game, 1: GamePlay, 2: list<User>}
     */
    private function openTelephoneRoom(int $playerCount = 3, array $words = ['cat', 'dog', 'tree', 'house'], ?int $maxChainSteps = 6): array
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        foreach ($words as $word) {
            Word::factory()->for($group)->create(['name' => $word]);
        }
        $game = Game::factory()->telephone()->organizedBy($organizer)->on($group)->startingAt(now()->addMinutes(5))->create([
            'max_chain_steps' => $maxChainSteps,
            'turn_seconds' => 60,
            'description_seconds' => 30,
        ]);
        $play = GamePlay::open($game);
        $players = [$organizer];
        $play->markPresent($organizer);

        for ($i = 1; $i < $playerCount; $i++) {
            $player = User::factory()->create();
            $game->players()->attach($player->id, ['reminder' => Game::DEFAULT_REMINDER]);
            $play->markPresent($player);
            $players[] = $player;
        }

        return [$game, $play->fresh(), $players];
    }

    public function test_requires_at_least_three_players_to_launch(): void
    {
        [, $play] = $this->openTelephoneRoom(playerCount: 2);

        $this->assertFalse($play->canLaunch());
        $this->assertFalse($play->launchByOrganizer());
        $this->assertSame(GamePlayStatus::Lobby, $play->fresh()->status);

        $third = User::factory()->create();
        $play->game->players()->attach($third->id, ['reminder' => Game::DEFAULT_REMINDER]);
        $play->markPresent($third);

        $this->assertTrue($play->fresh()->canLaunch());
        $this->assertTrue($play->launchByOrganizer());
        $this->assertSame(GamePlayStatus::Playing, $play->fresh()->status);
    }

    public function test_round_creates_shuffled_chains_capped_by_max_steps_and_no_player_repeats_a_chain(): void
    {
        [, $play, $players] = $this->openTelephoneRoom(playerCount: 5, words: ['a', 'b', 'c', 'd', 'e'], maxChainSteps: 4);

        $this->assertTrue($play->launchByOrganizer());
        $round = $play->fresh()->currentTelephoneRound();
        $this->assertNotNull($round);
        $this->assertSame(GameTelephoneRoundStatus::Playing, $round->status);
        $this->assertSame(4, $round->total_steps);
        $this->assertSame(1, $round->current_step);
        $this->assertCount(5, $round->chains);
        $this->assertSame(20, $round->steps()->count());

        foreach ($round->chains()->with('steps')->get() as $chain) {
            $authorIds = $chain->steps->pluck('author_id')->all();
            $this->assertSame($authorIds, array_values(array_unique($authorIds)));
            $this->assertSame(GameTelephoneStepKind::Draw, $chain->steps[0]->kind);
            $this->assertSame(GameTelephoneStepKind::Describe, $chain->steps[1]->kind);
            $this->assertSame(GameTelephoneStepKind::Draw, $chain->steps[2]->kind);
            $this->assertSame(GameTelephoneStepKind::Describe, $chain->steps[3]->kind);
        }
    }

    public function test_draw_step_is_locked_once_ready_and_all_ready_advances_step_early(): void
    {
        [, $play, $players] = $this->openTelephoneRoom(playerCount: 3);
        $play->launchByOrganizer();

        $file = UploadedFile::fake()->create('drawing.webp', 10, 'image/webp');
        $this->assertTrue($play->submitTelephoneStep($players[0], null, $file, true));
        $this->assertFalse($play->unreadyTelephoneStep($players[0]));
        $this->assertFalse($play->submitTelephoneStep($players[0], null, UploadedFile::fake()->create('replacement.webp', 10, 'image/webp'), true));

        $round = $play->fresh()->currentTelephoneRound();
        $engine = app(TelephoneEngine::class);
        $this->assertTrue($engine->stepOfUser($round, $players[0], 1)->isReady());

        $this->assertTrue($play->submitTelephoneStep($players[1], null, UploadedFile::fake()->create('d2.webp', 10, 'image/webp'), true));
        $this->assertSame(1, $play->fresh()->currentTelephoneRound()->current_step);

        $this->assertTrue($play->submitTelephoneStep($players[2], null, UploadedFile::fake()->create('d3.webp', 10, 'image/webp'), true));
        $round = $play->fresh()->currentTelephoneRound();
        $this->assertSame(2, $round->current_step);
        $this->assertSame(GameTelephoneStepKind::Describe, $round->currentStepKind());

        // Description steps are also locked once ready.
        $this->assertTrue($play->submitTelephoneStep($players[0], 'First draft', null, true));
        $this->assertFalse($play->unreadyTelephoneStep($players[0]));
        $this->assertFalse($play->submitTelephoneStep($players[0], 'Second draft', null, true));
        $this->assertTrue($engine->stepOfUser($play->fresh()->currentTelephoneRound(), $players[0], 2)->isReady());
    }

    public function test_deadline_advances_draw_after_grace_and_describe_immediately(): void
    {
        [, $play, $players] = $this->openTelephoneRoom(playerCount: 3, maxChainSteps: 3);
        $play->launchByOrganizer();

        // Only 1 player submits a drawing before timer ends.
        $play->submitTelephoneStep($players[0], null, UploadedFile::fake()->create('d1.webp', 10, 'image/webp'), false);

        $keepAlive = function () use ($play): void {
            $play->participants()->update(['last_seen_at' => now()]);
        };

        // At exact deadline, grace window keeps step 1 open while missing uploads can arrive.
        $this->travel(60)->seconds();
        $keepAlive();
        $play->progress();
        $this->assertSame(1, $play->fresh()->currentTelephoneRound()->current_step);

        // After grace window passes, moves to step 2 (describe).
        $this->travel(GamePlay::TELEPHONE_STEP_GRACE_SECONDS)->seconds();
        $keepAlive();
        $play->progress();
        $this->assertSame(2, $play->fresh()->currentTelephoneRound()->current_step);

        // Describe deadline advances immediately with no grace window.
        $this->travel(30)->seconds();
        $keepAlive();
        $play->progress();
        $this->assertSame(3, $play->fresh()->currentTelephoneRound()->current_step);

        // Finish step 3 after grace -> revealing phase.
        $this->travel(60 + GamePlay::TELEPHONE_STEP_GRACE_SECONDS)->seconds();
        $keepAlive();
        $play->progress();
        $this->assertSame(GameTelephoneRoundStatus::Revealing, $play->fresh()->currentTelephoneRound()->status);
    }

    public function test_prompt_fallback_skips_missing_steps_and_disconnected_players_do_not_block(): void
    {
        [, $play, $players] = $this->openTelephoneRoom(playerCount: 3, maxChainSteps: 3);
        $play->launchByOrganizer();
        $round = $play->fresh()->currentTelephoneRound();
        $engine = app(TelephoneEngine::class);

        // Player 1 disconnects without submitting anything; players 0 and 2 mark ready.
        $play->participants()->updateExistingPivot($players[1]->id, ['last_seen_at' => now()->subMinutes(5)]);
        $play->submitTelephoneStep($players[0], null, UploadedFile::fake()->create('d0.webp', 10, 'image/webp'), true);
        $play->submitTelephoneStep($players[2], null, UploadedFile::fake()->create('d2.webp', 10, 'image/webp'), true);

        $round = $play->fresh()->currentTelephoneRound();
        $this->assertSame(2, $round->current_step);

        // Step 2 author whose prior step was player 1's missing drawing sees missing_drawing prompt.
        $chainOfPlayer1 = $round->chains()->with('steps')->get()->first(
            fn ($chain): bool => $chain->steps[0]->author_id === $players[1]->id,
        );
        $prompt = $engine->promptFor($play->fresh(), $chainOfPlayer1->steps[1]);
        $this->assertSame('missing_drawing', $prompt['kind']);

        // Step 3 draw author with no prior description falls back to the chain's starting word.
        $fallbackPrompt = $engine->promptFor($play->fresh(), $chainOfPlayer1->steps[2]);
        $this->assertSame('word', $fallbackPrompt['kind']);
        $this->assertSame($chainOfPlayer1->word, $fallbackPrompt['text']);
    }

    public function test_pause_shifts_step_deadline_and_reveal_autoplay_runs_when_organizer_absent(): void
    {
        [, $play, $players] = $this->openTelephoneRoom(playerCount: 3, maxChainSteps: 3);
        $play->launchByOrganizer();
        $originalEnd = $play->fresh()->currentTelephoneRound()->step_ends_at;

        $this->assertTrue($play->pause());
        $this->travel(25)->seconds();
        $this->assertTrue($play->resume());

        $shiftedEnd = $play->fresh()->currentTelephoneRound()->step_ends_at;
        $this->assertGreaterThanOrEqual($originalEnd->getTimestamp() + 24, $shiftedEnd->getTimestamp());

        // Jump straight to revealing with organizer absent; populate step 1 so it is not skipped as empty.
        $round = $play->fresh()->currentTelephoneRound();
        $firstStep = $round->chains()->where('position', 0)->firstOrFail()->steps()->where('step_number', 1)->firstOrFail();
        $firstPath = 'game-drawings/'.$play->game_id."/telephone-{$firstStep->id}.webp";
        Storage::disk('local')->put($firstPath, 'fake-webp');
        $firstStep->update(['drawing_path' => $firstPath]);

        $round->update([
            'status' => GameTelephoneRoundStatus::Revealing,
            'step_ends_at' => null,
            'reveal_chain_index' => 0,
            'reveal_step_number' => 0,
        ]);
        $play->participants()->updateExistingPivot($players[0]->id, ['last_seen_at' => now()->subSeconds(GamePlay::ORGANIZER_ABSENT_SECONDS + 10)]);
        $play->progress();

        $this->assertNotNull($play->fresh()->currentTelephoneRound()->reveal_advances_at);
        $this->travel(GamePlay::TELEPHONE_REVEAL_VOTE_SECONDS + 1)->seconds();
        $play->progress();
        $this->assertSame(1, $play->fresh()->currentTelephoneRound()->reveal_step_number);
    }

    public function test_next_round_includes_latecomers_and_reporting_hides_drawing_at_threshold(): void
    {
        [, $play, $players] = $this->openTelephoneRoom(playerCount: 3, maxChainSteps: 3);
        $play->launchByOrganizer();
        $round = $play->fresh()->currentTelephoneRound();

        // Save a drawing on step 1 of chain 0.
        $step = $round->chains()->first()->steps()->where('step_number', 1)->firstOrFail();
        $path = 'game-drawings/'.$play->game_id."/telephone-{$step->id}.webp";
        Storage::disk('local')->put($path, 'fake-webp');
        $step->update(['drawing_path' => $path]);

        // Reveal step 1 of chain 0 so both other players can report it.
        $round->update([
            'status' => GameTelephoneRoundStatus::Revealing,
            'reveal_chain_index' => 0,
            'reveal_step_number' => 1,
        ]);

        $others = array_values(array_filter($players, fn (User $p): bool => $p->id !== $step->author_id));
        $this->assertTrue($play->reportTelephoneStep($others[0], $step->fresh()));
        $this->assertTrue($step->fresh()->is_hidden);
        $this->assertSame(1, GameDrawingReport::query()->where('game_telephone_step_id', $step->id)->count());

        // A latecomer joins and enters round 2 automatically.
        $latecomer = User::factory()->create();
        $play->game->players()->attach($latecomer->id, ['reminder' => Game::DEFAULT_REMINDER]);
        $play->markPresent($latecomer);

        $this->assertTrue($play->startNextTelephoneRound());
        $round2 = $play->fresh()->currentTelephoneRound();
        $this->assertSame(2, $round2->number);
        $this->assertContains($latecomer->id, $round2->player_order);

        $play->finish(GamePlayEndReason::Organizer);
        $this->assertSame(GameTelephoneRoundStatus::Ended, $round2->fresh()->status);
        $this->assertSame(GameMode::Telephone, $play->fresh()->mode);
    }

    public function test_reveal_voting_updates_scores_and_auto_advances_when_everyone_votes(): void
    {
        [, $play, $players] = $this->openTelephoneRoom(playerCount: 3, maxChainSteps: 3);
        $play->launchByOrganizer();
        $round = $play->fresh()->currentTelephoneRound();

        // Populate every step so no slide is skipped.
        foreach ($round->chains()->with('steps')->get() as $chain) {
            foreach ($chain->steps as $step) {
                if ($step->kind->value === 'draw') {
                    $path = 'game-drawings/'.$play->game_id."/telephone-{$step->id}.webp";
                    Storage::disk('local')->put($path, 'fake-webp');
                    $step->update(['drawing_path' => $path, 'ready_at' => now()]);
                } else {
                    $step->update(['description' => 'Funny sketch', 'ready_at' => now()]);
                }
            }
        }

        // Advance into reveal: starts directly on chain 0, step 1 with fallback deadline set.
        $round->update(['current_step' => 3]);
        $play->progress();
        $round = $play->fresh()->currentTelephoneRound();
        $this->assertSame(GameTelephoneRoundStatus::Revealing, $round->status);
        $this->assertSame(0, $round->reveal_chain_index);
        $this->assertSame(1, $round->reveal_step_number);
        $this->assertNotNull($round->reveal_advances_at);

        $step1 = $round->chains()->where('position', 0)->firstOrFail()->steps()->where('step_number', 1)->firstOrFail();
        $author = User::query()->findOrFail($step1->author_id);
        $voters = array_values(array_filter($players, fn (User $p): bool => $p->id !== $author->id));

        // Author cannot vote on their own step.
        $this->assertFalse($play->voteTelephoneStep($author, $step1, GameTelephoneVoteValue::Up));

        // Voter 0 gives thumbs up; score stays hidden (0) until everyone has voted.
        $this->assertTrue($play->voteTelephoneStep($voters[0], $step1, GameTelephoneVoteValue::Up));
        $this->assertSame(0, (int) $play->fresh()->participants()->where('user_id', $author->id)->first()->participation->score);

        // Voter 0 switches to thumbs down; still waiting for voter 1 so score stays 0.
        $this->assertTrue($play->voteTelephoneStep($voters[0], $step1, GameTelephoneVoteValue::Down));
        $this->assertSame(0, (int) $play->fresh()->participants()->where('user_id', $author->id)->first()->participation->score);

        // Voter 1 gives thumbs up (+50 - 25 = +25 net) -> everyone voted, score applies once and deadline shortens to ~1.5s.
        $this->assertTrue($play->voteTelephoneStep($voters[1], $step1, GameTelephoneVoteValue::Up));
        $this->assertSame(25, (int) $play->fresh()->participants()->where('user_id', $author->id)->first()->participation->score);
        $this->assertNotNull($step1->fresh()->votes_scored_at);
        $this->assertFalse($play->voteTelephoneStep($voters[0], $step1, GameTelephoneVoteValue::Up));
        $this->assertLessThanOrEqual(2, now()->diffInSeconds($play->fresh()->currentTelephoneRound()->reveal_advances_at, false));

        // After the short pause, reveal moves automatically to step 2.
        $this->travel(2)->seconds();
        $play->progress();
        $this->assertSame(2, $play->fresh()->currentTelephoneRound()->reveal_step_number);
    }

    public function test_reveal_fallback_timer_advances_without_all_votes(): void
    {
        [, $play] = $this->openTelephoneRoom(playerCount: 3, maxChainSteps: 3);
        $play->launchByOrganizer();
        $round = $play->fresh()->currentTelephoneRound();

        foreach ($round->chains()->with('steps')->get() as $chain) {
            foreach ($chain->steps as $step) {
                if ($step->kind->value === 'draw') {
                    $path = 'game-drawings/'.$play->game_id."/telephone-{$step->id}.webp";
                    Storage::disk('local')->put($path, 'fake-webp');
                    $step->update(['drawing_path' => $path, 'ready_at' => now()]);
                } else {
                    $step->update(['description' => 'Funny sketch', 'ready_at' => now()]);
                }
            }
        }

        $round->update(['current_step' => 3]);
        $play->progress();
        $this->assertSame(1, $play->fresh()->currentTelephoneRound()->reveal_step_number);

        $this->travel(GamePlay::TELEPHONE_REVEAL_VOTE_SECONDS + 1)->seconds();
        $play->progress();
        $this->assertSame(2, $play->fresh()->currentTelephoneRound()->reveal_step_number);
    }
}
