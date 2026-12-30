<?php

namespace Tests\Feature\Models;

use App\Enums\GameImpostorOutcome;
use App\Enums\GameImpostorRoundStatus;
use App\Enums\GamePlayEndReason;
use App\Enums\GamePlayStatus;
use App\Enums\GuessOutcome;
use App\Models\Game;
use App\Models\GameDrawingReport;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImpostorGamePlayTest extends TestCase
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
    private function openImpostorRoom(int $playerCount = 4, array $words = ['castle', 'bridge', 'comet'], int $laps = 1): array
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create(['name' => 'Places']);
        foreach ($words as $word) {
            Word::factory()->for($group)->create(['name' => $word]);
        }
        $game = Game::factory()->impostor()->organizedBy($organizer)->on($group)->startingAt(now()->addMinutes(5))->create([
            'impostor_laps' => $laps,
            'turn_seconds' => 20,
            'voting_seconds' => 60,
            'guessing_seconds' => 20,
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
        [, $play] = $this->openImpostorRoom(playerCount: 2);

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

    public function test_round_assigns_distinct_colors_enforces_one_stroke_per_turn_and_withholds_secret_word(): void
    {
        [, $play, $players] = $this->openImpostorRoom(playerCount: 4, laps: 1);
        $this->assertTrue($play->launchByOrganizer());

        $round = $play->fresh()->currentImpostorRound();
        $this->assertNotNull($round);
        $this->assertSame(GameImpostorRoundStatus::Drawing, $round->status);

        $colors = array_column($round->players, 'color');
        $this->assertCount(4, array_unique($colors));

        // Saying the secret word in chat is withheld while the round is active.
        $spoilResult = $play->say($players[0], "I think it is {$round->word}");
        $this->assertSame(GuessOutcome::Withheld, $spoilResult['outcome']);

        $byId = collect($players)->keyBy('id');

        // Wrong player cannot submit stroke.
        $firstDrawerId = $round->currentDrawerId();
        $wrongPlayer = collect($players)->first(fn (User $p): bool => $p->id !== $firstDrawerId);
        $this->assertFalse($play->submitImpostorStroke($wrongPlayer, [10, 10, 50, 50], 14));

        // Complete all 4 turns of lap 1 -> transitions to voting.
        for ($turn = 0; $turn < 4; $turn++) {
            $round = $play->fresh()->currentImpostorRound();
            $drawer = $byId[$round->currentDrawerId()];
            $this->assertTrue($play->submitImpostorStroke($drawer, [10 + $turn * 20, 20, 60, 80], 14));
        }

        $this->assertSame(GameImpostorRoundStatus::Voting, $play->fresh()->currentImpostorRound()->status);
        $this->assertSame(4, $round->strokes()->count());
    }

    public function test_caught_impostor_steals_victory_with_correct_guess_or_artists_win_with_vote_bonus(): void
    {
        [, $play, $players] = $this->openImpostorRoom(playerCount: 4, laps: 1);
        $play->launchByOrganizer();
        $byId = collect($players)->keyBy('id');

        // Complete drawing phase.
        for ($i = 0; $i < 4; $i++) {
            $round = $play->fresh()->currentImpostorRound();
            $play->submitImpostorStroke($byId[$round->currentDrawerId()], [10, 10, 40, 40], 14);
        }

        $round = $play->fresh()->currentImpostorRound();
        $impostor = $byId[$round->impostor_id];
        $artists = array_values(array_filter($players, fn (User $p): bool => $p->id !== $impostor->id));

        // Self-vote refused.
        $this->assertFalse($play->voteImpostor($impostor, $impostor));

        // Artists all vote for impostor; impostor votes for artist 0 -> caught -> guessing phase.
        foreach ($artists as $artist) {
            $this->assertTrue($play->voteImpostor($artist, $impostor));
        }
        $this->assertTrue($play->voteImpostor($impostor, $artists[0]));

        $round = $play->fresh()->currentImpostorRound();
        $this->assertSame(GameImpostorRoundStatus::Guessing, $round->status);

        // Regular chat during guessing does not consume the impostor's single guess.
        $this->assertSame(GuessOutcome::Sent, $play->say($impostor, 'hmm let me think')['outcome']);
        $this->assertNull($play->fresh()->currentImpostorRound()->impostor_guess);

        // Single explicit guess starts the validation vote; tie or majority 'no' lets artists win (+100 + 50 vote bonus = 150 each).
        $this->assertTrue($play->submitImpostorGuess($impostor, 'definitely wrong'));
        $round = $play->fresh()->currentImpostorRound();
        $this->assertSame(GameImpostorRoundStatus::Guessing, $round->status);
        $this->assertSame('definitely wrong', $round->impostor_guess);

        // Impostor cannot vote on their own guess or submit a second guess.
        $this->assertFalse($play->voteImpostorGuess($impostor, true));
        $this->assertFalse($play->submitImpostorGuess($impostor, 'second try'));

        // Majority 'no' -> artists win immediately once all connected non-impostors vote.
        $this->assertTrue($play->voteImpostorGuess($artists[0], false));
        $this->assertTrue($play->voteImpostorGuess($artists[1], true));
        $this->assertTrue($play->voteImpostorGuess($artists[2], false));
        $round = $play->fresh()->currentImpostorRound();
        $this->assertSame(GameImpostorRoundStatus::Revealing, $round->status);
        $this->assertSame(GameImpostorOutcome::ArtistsWon, $round->outcome);
        $this->assertSame(150, $play->fresh()->participationOf($artists[0])->score);
        $this->assertSame(0, $play->fresh()->participationOf($impostor)->score);

        // Start round 2 and test impostor stealing victory when majority votes 'yes'.
        $this->assertTrue($play->startNextImpostorRound());
        $round2 = $play->fresh()->currentImpostorRound();
        $this->assertSame(2, $round2->number);
        $this->assertNotSame($impostor->id, $round2->impostor_id);

        for ($i = 0; $i < 4; $i++) {
            $r = $play->fresh()->currentImpostorRound();
            $play->submitImpostorStroke($byId[$r->currentDrawerId()], [15, 15, 70, 70], 14);
        }
        $round2 = $play->fresh()->currentImpostorRound();
        $impostor2 = $byId[$round2->impostor_id];
        $artists2 = array_values(array_filter($players, fn (User $p): bool => $p->id !== $impostor2->id));
        foreach ($artists2 as $artist) {
            $play->voteImpostor($artist, $impostor2);
        }
        $play->voteImpostor($impostor2, $artists2[0]);

        $scoreBefore = $play->fresh()->participationOf($impostor2)->score;
        $this->assertTrue($play->submitImpostorGuess($impostor2, strtoupper($round2->word)));
        $this->assertTrue($play->voteImpostorGuess($artists2[0], true));
        $this->assertTrue($play->voteImpostorGuess($artists2[1], true));
        $this->assertTrue($play->voteImpostorGuess($artists2[2], false));
        $round2 = $play->fresh()->currentImpostorRound();
        $this->assertSame(GameImpostorOutcome::ImpostorGuessed, $round2->outcome);
        $this->assertSame($scoreBefore + GamePlay::IMPOSTOR_WIN_POINTS, $play->fresh()->participationOf($impostor2)->score);
    }

    public function test_tie_vote_lets_impostor_escape_and_reporting_hides_drawing(): void
    {
        [, $play, $players] = $this->openImpostorRoom(playerCount: 4, laps: 1);
        $play->launchByOrganizer();
        $byId = collect($players)->keyBy('id');

        for ($i = 0; $i < 4; $i++) {
            $round = $play->fresh()->currentImpostorRound();
            $play->submitImpostorStroke($byId[$round->currentDrawerId()], [10, 10, 40, 40], 14);
        }

        $round = $play->fresh()->currentImpostorRound();
        $impostor = $byId[$round->impostor_id];
        $artists = array_values(array_filter($players, fn (User $p): bool => $p->id !== $impostor->id));

        // 2-2 tie between impostor and artist[0] -> impostor escapes!
        $play->voteImpostor($artists[0], $impostor);
        $play->voteImpostor($artists[1], $impostor);
        $play->voteImpostor($artists[2], $artists[0]);
        $play->voteImpostor($impostor, $artists[0]);

        $round = $play->fresh()->currentImpostorRound();
        $this->assertSame(GameImpostorRoundStatus::Revealing, $round->status);
        $this->assertSame(GameImpostorOutcome::ImpostorEscaped, $round->outcome);
        $this->assertSame(GamePlay::IMPOSTOR_WIN_POINTS, $play->fresh()->participationOf($impostor)->score);

        // 2 of 4 connected players reporting hides the drawing.
        $this->assertTrue($play->reportImpostorRound($players[0], $round, UploadedFile::fake()->create('r1.webp', 10, 'image/webp')));
        $this->assertFalse($round->fresh()->is_hidden);
        $this->assertTrue($play->reportImpostorRound($players[1], $round, UploadedFile::fake()->create('r2.webp', 10, 'image/webp')));
        $this->assertTrue($round->fresh()->is_hidden);
        $this->assertSame(2, GameDrawingReport::query()->where('game_impostor_round_id', $round->id)->count());

        $play->finish(GamePlayEndReason::Organizer);
        $this->assertSame(GameImpostorRoundStatus::Ended, $round->fresh()->status);
    }

    public function test_pause_shifts_phase_deadline(): void
    {
        [, $play] = $this->openImpostorRoom(playerCount: 4, laps: 1);
        $play->launchByOrganizer();
        $originalEnd = $play->fresh()->currentImpostorRound()->phase_ends_at;

        $this->assertTrue($play->pause());
        $this->travel(15)->seconds();
        $this->assertTrue($play->resume());

        $shiftedEnd = $play->fresh()->currentImpostorRound()->phase_ends_at;
        $this->assertGreaterThanOrEqual($originalEnd->getTimestamp() + 14, $shiftedEnd->getTimestamp());
    }
}
