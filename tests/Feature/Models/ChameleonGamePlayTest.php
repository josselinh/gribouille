<?php

namespace Tests\Feature\Models;

use App\Enums\GameChameleonOutcome;
use App\Enums\GameChameleonRoundStatus;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ChameleonGamePlayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        Notification::fake();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{game: Game, play: GamePlay, players: list<User>}
     */
    private function setupChameleonPlay(int $playerCount = 3, array $overrides = []): array
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        foreach (range(1, 16) as $i) {
            Word::factory()->for($group)->create(['name' => "word{$i}"]);
        }

        $game = Game::factory()
            ->chameleon()
            ->organizedBy($organizer)
            ->on($group)
            ->startingAt(now()->addMinutes(5))
            ->create($overrides);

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

    public function test_full_round_insiders_win_and_secret_word_clue_is_rejected(): void
    {
        ['play' => $play, 'players' => $players] = $this->setupChameleonPlay(3, [
            'chameleon_grid_size' => 9,
            'chameleon_clue_laps' => 1,
        ]);

        $this->assertTrue($play->launchByOrganizer());
        $round = $play->fresh()->currentChameleonRound();
        $this->assertSame(GameChameleonRoundStatus::GivingClues, $round->status);
        $this->assertCount(9, $round->grid_words);

        $byId = collect($players)->keyBy('id');

        // Reject clue matching the secret word exactly.
        $firstSpeaker = $byId->get($round->currentSpeakerId());
        $this->assertFalse($play->submitChameleonClue($firstSpeaker, $round->secretWord()));

        // All 3 players submit valid clues in turn order.
        foreach (range(1, 3) as $i) {
            $round = $round->fresh();
            $speaker = $byId->get($round->currentSpeakerId());
            $this->assertTrue($play->submitChameleonClue($speaker, "hint{$i}"));
        }

        $round = $round->fresh();
        $this->assertSame(GameChameleonRoundStatus::Voting, $round->status);

        $chameleon = $byId->get($round->chameleon_id);
        $insiders = collect($players)->reject(fn (User $u): bool => $u->id === $chameleon->id)->values();

        // Both insiders vote for the chameleon => caught => guessing phase.
        $play->voteChameleon($insiders[0], $chameleon);
        $play->voteChameleon($insiders[1], $chameleon);
        $play->voteChameleon($chameleon, $insiders[0]);

        $round = $round->fresh();
        $this->assertSame(GameChameleonRoundStatus::Guessing, $round->status);

        // Chameleon guesses wrong index => insiders win +2 each.
        $wrongIndex = ($round->secret_word_index + 1) % count($round->grid_words);
        $this->assertTrue($play->submitChameleonGuess($chameleon, $wrongIndex));

        $round = $round->fresh();
        $this->assertSame(GameChameleonRoundStatus::Revealing, $round->status);
        $this->assertSame(GameChameleonOutcome::InsidersWon, $round->outcome);
        $this->assertSame(2, $play->participationOf($insiders[0])->score);
        $this->assertSame(2, $play->participationOf($insiders[1])->score);
        $this->assertSame(0, $play->participationOf($chameleon)->score);
    }

    public function test_chameleon_escapes_on_tie_and_scores_one_when_guessing_word(): void
    {
        ['play' => $play, 'players' => $players] = $this->setupChameleonPlay(3);
        $play->launchByOrganizer();
        $round = $play->fresh()->currentChameleonRound();
        $byId = collect($players)->keyBy('id');

        foreach (range(1, 3) as $i) {
            $speaker = $byId->get($round->fresh()->currentSpeakerId());
            $play->submitChameleonClue($speaker, "clue{$i}");
        }

        // 3-way tie in voting => chameleon escapes (+2 pts).
        $play->voteChameleon($players[0], $players[1]);
        $play->voteChameleon($players[1], $players[2]);
        $play->voteChameleon($players[2], $players[0]);

        $round = $round->fresh();
        $this->assertSame(GameChameleonOutcome::ChameleonEscaped, $round->outcome);
        $this->assertSame(2, $play->participationOf($byId->get($round->chameleon_id))->score);

        // Round 2: chameleon caught, guesses exact secret word (+1 pt).
        $this->assertTrue($play->startNextChameleonRound());
        $round2 = $play->fresh()->currentChameleonRound();
        foreach (range(1, 3) as $i) {
            $speaker = $byId->get($round2->fresh()->currentSpeakerId());
            $play->submitChameleonClue($speaker, "second{$i}");
        }
        $chameleon2 = $byId->get($round2->chameleon_id);
        $insiders2 = collect($players)->reject(fn (User $u): bool => $u->id === $chameleon2->id)->values();
        $play->voteChameleon($insiders2[0], $chameleon2);
        $play->voteChameleon($insiders2[1], $chameleon2);
        $play->voteChameleon($chameleon2, $insiders2[0]);

        $this->assertTrue($play->submitChameleonGuess($chameleon2, $round2->secret_word_index));
        $this->assertSame(GameChameleonOutcome::ChameleonGuessed, $round2->fresh()->outcome);
        $this->assertSame(1, $play->participationOf($chameleon2)->score);
    }
}
