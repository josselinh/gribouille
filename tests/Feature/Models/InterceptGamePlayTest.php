<?php

namespace Tests\Feature\Models;

use App\Enums\GameInterceptClueRevealMode;
use App\Enums\GameInterceptGuessStatus;
use App\Enums\GameInterceptRoundStatus;
use App\Enums\GamePlayStatus;
use App\Enums\GameTeam;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class InterceptGamePlayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        Notification::fake();
    }

    /**
     * @param  array<string, mixed>  $gameOverrides
     * @return array{game: Game, play: GamePlay, players: list<User>}
     */
    private function setupInterceptPlay(int $playerCount = 4, array $gameOverrides = []): array
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        Word::factory()->for($group)->create(['name' => 'lighthouse']);
        Word::factory()->for($group)->create(['name' => 'volcano']);
        Word::factory()->for($group)->create(['name' => 'compass']);

        $game = Game::factory()
            ->intercept()
            ->organizedBy($organizer)
            ->on($group)
            ->startingAt(now()->addMinutes(5))
            ->create([
                'capacity' => max(6, $playerCount),
                ...$gameOverrides,
            ]);

        $players = [$organizer];
        for ($i = 1; $i < $playerCount; $i++) {
            $player = User::factory()->create();
            $game->players()->attach($player->id, ['reminder' => Game::DEFAULT_REMINDER]);
            $players[] = $player;
        }

        $play = GamePlay::open($game);
        foreach ($players as $player) {
            $play->markPresent($player);
        }

        return compact('game', 'play', 'players');
    }

    public function test_can_launch_requires_four_players_and_balanced_teams(): void
    {
        ['play' => $play, 'players' => $players] = $this->setupInterceptPlay(3);
        $this->assertFalse($play->canLaunch());

        $p4 = User::factory()->create();
        $play->game->players()->attach($p4->id, ['reminder' => Game::DEFAULT_REMINDER]);
        $play->markPresent($p4);
        $this->assertTrue($play->canLaunch()); // 4 unassigned players can be split 2+2.

        // Putting 3 players on Team A leaves Team B with only 1 possible player.
        $play->chooseInterceptTeam($players[0], GameTeam::A);
        $play->chooseInterceptTeam($players[1], GameTeam::A);
        $play->chooseInterceptTeam($players[2], GameTeam::A);
        $this->assertFalse($play->canLaunch());

        // Moving one to Team B restores a valid 2+2 split.
        $play->chooseInterceptTeam($players[2], GameTeam::B);
        $this->assertTrue($play->canLaunch());
    }

    public function test_randomize_and_auto_balance_assign_teams_evenly_and_rotate_guessers(): void
    {
        ['play' => $play, 'players' => $players] = $this->setupInterceptPlay(6, [
            'intercept_rounds' => 2,
            'intercept_guessers_per_team' => 1,
        ]);

        $this->assertTrue($play->randomizeInterceptTeams());
        $teamA = $play->connectedParticipants()->filter(fn (User $u): bool => $u->participation->team === GameTeam::A)->values();
        $teamB = $play->connectedParticipants()->filter(fn (User $u): bool => $u->participation->team === GameTeam::B)->values();
        $this->assertCount(3, $teamA);
        $this->assertCount(3, $teamB);

        $this->assertTrue($play->launchByOrganizer());
        $round1 = $play->fresh()->currentInterceptRound();
        $this->assertSame(1, $round1->number);
        $this->assertSame(GameTeam::A, $round1->attacking_team);
        $this->assertCount(2, $round1->clue_giver_ids);
        $this->assertCount(1, $round1->guesser_ids);
        $this->assertCount(3, $round1->defender_ids);

        // Complete round 1 quickly by forcing through choosing -> writing -> comparing -> summary.
        $firstGuesserA = $round1->guesser_ids[0];
        $round1->update(['status' => GameInterceptRoundStatus::RoundSummary]);
        $this->assertTrue($play->startNextInterceptRound());

        $round2 = $play->fresh()->currentInterceptRound();
        $this->assertSame(2, $round2->number);
        $this->assertSame(1, $round2->turn_number);
        $this->assertSame(GameTeam::B, $round2->attacking_team);
        $this->assertCount(2, $round2->clue_giver_ids);
        $this->assertCount(1, $round2->guesser_ids);

        $round2->update(['status' => GameInterceptRoundStatus::RoundSummary]);
        $this->assertTrue($play->startNextInterceptRound());

        $round3 = $play->fresh()->currentInterceptRound();
        $this->assertSame(3, $round3->number);
        $this->assertSame(2, $round3->turn_number);
        $this->assertSame(GameTeam::A, $round3->attacking_team);
        $this->assertNotSame($firstGuesserA, $round3->guesser_ids[0]);
    }

    public function test_clue_tie_blocks_without_timer_and_breaks_randomly_on_deadline(): void
    {
        ['play' => $play, 'players' => $players] = $this->setupInterceptPlay(6, [
            'intercept_clues_count' => 2,
            'intercept_writing_seconds' => null,
        ]);

        // 3 vs 3 teams: A has 2 clue givers + 1 guesser.
        $play->chooseInterceptTeam($players[0], GameTeam::A);
        $play->chooseInterceptTeam($players[1], GameTeam::A);
        $play->chooseInterceptTeam($players[2], GameTeam::A);
        $play->chooseInterceptTeam($players[3], GameTeam::B);
        $play->chooseInterceptTeam($players[4], GameTeam::B);
        $play->chooseInterceptTeam($players[5], GameTeam::B);

        $play->launchByOrganizer();
        $round = $play->fresh()->currentInterceptRound();
        $byId = collect($players)->keyBy('id');

        // Word choice with 2 clue givers: tie blocks advance, then agreement advances.
        $giver1 = $byId->get($round->clue_giver_ids[0]);
        $giver2 = $byId->get($round->clue_giver_ids[1]);
        $choices = $round->word_choices;
        $play->voteInterceptWord($giver1, $choices[0]);
        $play->voteInterceptWord($giver2, $choices[1]);
        $this->assertSame(GameInterceptRoundStatus::ChoosingWord, $round->fresh()->status);

        $play->voteInterceptWord($giver2, $choices[0]);
        $round = $round->fresh();
        $this->assertSame(GameInterceptRoundStatus::WritingClues, $round->status);

        // Cannot mark ready before reaching the required clue count.
        $this->assertFalse($play->toggleInterceptReady($giver1));

        // Add 3 clues: giver1 gives c1=+2, c2=+1; giver2 gives c1=+2, c3=+1 => c1=4, c2=1, c3=1 (cutoff tie at 2nd slot).
        $c1 = $play->addInterceptClue($giver1, 'ocean');
        $this->assertFalse($play->toggleInterceptReady($giver1));
        $c2 = $play->addInterceptClue($giver1, 'beam');
        $c3 = $play->addInterceptClue($giver2, 'tower');
        $this->assertTrue($play->toggleInterceptClueVote($giver1, $c1));
        $this->assertTrue($play->toggleInterceptClueVote($giver1, $c2));
        $this->assertFalse($play->toggleInterceptClueVote($giver1, $c3)); // All weights (+2, +1) used.
        $this->assertTrue($play->toggleInterceptClueVote($giver2, $c1));
        $this->assertTrue($play->toggleInterceptClueVote($giver2, $c3));

        // Un-voting c1 frees +2, so re-voting c1 gets +2 again.
        $this->assertTrue($play->toggleInterceptClueVote($giver1, $c1));
        $this->assertTrue($play->toggleInterceptClueVote($giver1, $c1));

        // c1=4, c2=1, c3=1 => cutoff tie at 2nd slot blocks marking ready!
        $this->assertFalse($play->toggleInterceptReady($giver1));
        $this->assertFalse($play->toggleInterceptReady($giver2));
        $this->assertNull($round->fresh()->attacking_clues_locked_at);

        // Expire timer manually => forced lock selects exactly 2 clues.
        $round->update(['phase_ends_at' => now()->subSecond()]);
        $play->progress();
        $round = $round->fresh();
        $this->assertNotNull($round->attacking_clues_locked_at);
        $this->assertSame(2, $round->clues()->where('team', GameTeam::A)->where('is_selected', true)->count());
    }

    public function test_confrontation_clean_sweep_unanimity_and_degressive_scoring(): void
    {
        ['play' => $play, 'players' => $players] = $this->setupInterceptPlay(6, [
            'intercept_rounds' => 1,
            'intercept_clues_count' => 2,
            'intercept_max_guesses' => 3,
            'intercept_clue_reveal_mode' => GameInterceptClueRevealMode::OneByOne,
            'intercept_guessers_per_team' => 2,
            'intercept_choosing_seconds' => null,
            'intercept_writing_seconds' => null,
            'intercept_comparing_seconds' => null,
            'intercept_guessing_seconds' => null,
        ]);

        // Team A: 3 players (1 giver, 2 guessers), Team B: 3 defenders.
        $play->chooseInterceptTeam($players[0], GameTeam::A);
        $play->chooseInterceptTeam($players[1], GameTeam::A);
        $play->chooseInterceptTeam($players[2], GameTeam::A);
        $play->chooseInterceptTeam($players[3], GameTeam::B);
        $play->chooseInterceptTeam($players[4], GameTeam::B);
        $play->chooseInterceptTeam($players[5], GameTeam::B);

        $play->launchByOrganizer();
        $round = $play->fresh()->currentInterceptRound();
        $byId = collect($players)->keyBy('id');

        $giver = $byId->get($round->clue_giver_ids[0]);
        $guesser1 = $byId->get($round->guesser_ids[0]);
        $guesser2 = $byId->get($round->guesser_ids[1]);
        $def1 = $byId->get($round->defender_ids[0]);
        $def2 = $byId->get($round->defender_ids[1]);
        $def3 = $byId->get($round->defender_ids[2]);

        // Single clue-giver chooses word immediately.
        $play->voteInterceptWord($giver, $round->word_choices[0]);
        $round = $round->fresh();
        $this->assertSame(GameInterceptRoundStatus::WritingClues, $round->status);

        // Attacking adds 2 clues (no auto-vote even as sole giver), then assigns weights so a2=+2, a1=+1.
        $a1 = $play->addInterceptClue($giver, 'ocean');
        $a2 = $play->addInterceptClue($giver, 'beam');
        $this->assertSame(0, $a1->votes()->count());
        $this->assertSame(0, $a2->votes()->count());
        $play->toggleInterceptClueVote($giver, $a2); // +2
        $play->toggleInterceptClueVote($giver, $a1); // +1
        $play->toggleInterceptReady($giver);
        $this->assertSame(1, $a2->fresh()->reveal_order);
        $this->assertSame(2, $a1->fresh()->reveal_order);

        // Defending adds identical clues (auto-proposed on confrontation).
        $d1 = $play->addInterceptClue($def1, 'ocean');
        $d2 = $play->addInterceptClue($def2, 'beam');
        foreach ([$def1, $def2, $def3] as $def) {
            $play->toggleInterceptClueVote($def, $d1);
            $play->toggleInterceptClueVote($def, $d2);
        }
        foreach ([$def1, $def2, $def3] as $def) {
            $play->toggleInterceptReady($def);
        }

        $round = $round->fresh();
        $this->assertSame(GameInterceptRoundStatus::ComparingClues, $round->status);
        $proposals = $round->matchProposals()->get();
        $this->assertCount(2, $proposals);

        // Majority accepts both proposals (3 vs 1) => clean sweep!
        foreach ($proposals as $proposal) {
            $play->voteInterceptMatch($giver, $proposal, false);
            $play->voteInterceptMatch($def1, $proposal, true);
            $play->voteInterceptMatch($def2, $proposal, true);
            $play->voteInterceptMatch($def3, $proposal, true);
        }
        foreach ([$giver, $def1, $def2, $def3] as $voter) {
            $play->toggleInterceptReady($voter);
        }

        $round = $round->fresh();
        $this->assertSame(GameInterceptRoundStatus::Guessing, $round->status);
        $this->assertTrue($round->clean_sweep);
        $this->assertSame(3, $round->defending_points); // 2 matched + 1 clean sweep bonus
        $this->assertSame(1, $round->revealed_clues_count); // OneByOne starts with 1 clue

        // Two guessers propose different guesses => tie blocks promotion.
        $g1 = $play->submitInterceptGuess($guesser1, 'boat');
        $g2 = $play->submitInterceptGuess($guesser2, 'ship');
        $this->assertSame(GameInterceptGuessStatus::Proposed, $g1->fresh()->status);
        $this->assertSame(GameInterceptGuessStatus::Proposed, $g2->fresh()->status);

        // Guesser 2 switches vote to g1 => promoted to Validating!
        $play->voteInterceptGuess($guesser2, $g1);
        $this->assertSame(GameInterceptGuessStatus::Validating, $g1->fresh()->status);

        // Single rejection immediately rejects attempt 1 and reveals clue 2!
        $play->validateInterceptGuess($def1, $g1, true);
        $play->validateInterceptGuess($giver, $g1, false);
        $round = $round->fresh();
        $this->assertSame(1, $round->attempts_used);
        $this->assertSame(2, $round->revealed_clues_count);
        $this->assertSame(GameInterceptGuessStatus::Rejected, $g1->fresh()->status);

        // Attempt 2: both guessers agree, all 4 validators accept => degressive score = max(1, 2 - (2 - 1)) = 1 pt!
        $g3 = $play->submitInterceptGuess($guesser1, $round->word);
        $play->voteInterceptGuess($guesser2, $g3);
        foreach ([$giver, $def1, $def2, $def3] as $validator) {
            $play->validateInterceptGuess($validator, $g3, true);
        }

        $round = $round->fresh();
        $play = $play->fresh();
        $this->assertSame(GameInterceptRoundStatus::RoundSummary, $round->status);
        $this->assertTrue($round->word_found);
        $this->assertSame(1, $round->attacking_points);
        $this->assertSame(1, $play->team_a_score);
        $this->assertSame(3, $play->team_b_score);

        // Verify next round switches teams, and after final round (1 turn = 2 rounds) play ends.
        $this->assertTrue($play->startNextInterceptRound());
        $round2 = $play->fresh()->currentInterceptRound();
        $this->assertSame(2, $round2->number);
        $this->assertSame(GameTeam::B, $round2->attacking_team);

        $round2->update(['status' => GameInterceptRoundStatus::RoundSummary]);
        $this->assertTrue($play->startNextInterceptRound());
        $this->assertSame(GamePlayStatus::Ended, $play->fresh()->status);
    }

    public function test_pause_shifts_phase_deadline(): void
    {
        ['play' => $play] = $this->setupInterceptPlay(4, [
            'intercept_choosing_seconds' => 30,
        ]);
        $play->launchByOrganizer();
        $before = $play->fresh()->currentInterceptRound()->phase_ends_at;

        $this->travel(5)->seconds();
        $this->assertTrue($play->pause());
        $this->travel(12)->seconds();
        $this->assertTrue($play->resume());

        $after = $play->fresh()->currentInterceptRound()->phase_ends_at;
        $this->assertGreaterThanOrEqual(11, $before->diffInSeconds($after));
    }
}
