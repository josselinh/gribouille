<?php

namespace Tests\Feature\Models;

use App\Enums\GameMimicOutcome;
use App\Enums\GameMimicRoundStatus;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MimicGamePlayTest extends TestCase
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
    private function setupMimicPlay(int $playerCount = 3, array $overrides = []): array
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        foreach (range(1, 16) as $i) {
            Word::factory()->for($group)->create(['name' => "word{$i}"]);
        }

        $game = Game::factory()
            ->mimic()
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
        ['play' => $play, 'players' => $players] = $this->setupMimicPlay(3, [
            'mimic_grid_size' => 9,
            'mimic_clue_laps' => 1,
        ]);

        $this->assertTrue($play->launchByOrganizer());
        $round = $play->fresh()->currentMimicRound();
        $this->assertSame(GameMimicRoundStatus::GivingClues, $round->status);
        $this->assertCount(9, $round->grid_words);

        $byId = collect($players)->keyBy('id');

        // Reject clue matching the secret word exactly.
        $firstSpeaker = $byId->get($round->currentSpeakerId());
        $this->assertFalse($play->submitMimicClue($firstSpeaker, $round->secretWord()));

        // All 3 players submit valid clues in turn order.
        foreach (range(1, 3) as $i) {
            $round = $round->fresh();
            $speaker = $byId->get($round->currentSpeakerId());
            $this->assertTrue($play->submitMimicClue($speaker, "hint{$i}"));
        }

        $round = $round->fresh();
        $this->assertSame(GameMimicRoundStatus::Voting, $round->status);

        $mimic = $byId->get($round->mimic_id);
        $insiders = collect($players)->reject(fn (User $u): bool => $u->id === $mimic->id)->values();

        // Both insiders vote for the mimic => caught => guessing phase.
        $play->voteMimic($insiders[0], $mimic);
        $play->voteMimic($insiders[1], $mimic);
        $play->voteMimic($mimic, $insiders[0]);

        $round = $round->fresh();
        $this->assertSame(GameMimicRoundStatus::Guessing, $round->status);

        // Mimic guesses wrong index => insiders win +2 each.
        $wrongIndex = ($round->secret_word_index + 1) % count($round->grid_words);
        $this->assertTrue($play->submitMimicGuess($mimic, $wrongIndex));

        $round = $round->fresh();
        $this->assertSame(GameMimicRoundStatus::Revealing, $round->status);
        $this->assertSame(GameMimicOutcome::InsidersWon, $round->outcome);
        $this->assertSame(2, $play->participationOf($insiders[0])->score);
        $this->assertSame(2, $play->participationOf($insiders[1])->score);
        $this->assertSame(0, $play->participationOf($mimic)->score);
    }

    public function test_mimic_escapes_on_tie_and_scores_one_when_guessing_word(): void
    {
        ['play' => $play, 'players' => $players] = $this->setupMimicPlay(3);
        $play->launchByOrganizer();
        $round = $play->fresh()->currentMimicRound();
        $byId = collect($players)->keyBy('id');

        foreach (range(1, 3) as $i) {
            $speaker = $byId->get($round->fresh()->currentSpeakerId());
            $play->submitMimicClue($speaker, "clue{$i}");
        }

        // 3-way tie in voting => mimic escapes (+2 pts).
        $play->voteMimic($players[0], $players[1]);
        $play->voteMimic($players[1], $players[2]);
        $play->voteMimic($players[2], $players[0]);

        $round = $round->fresh();
        $this->assertSame(GameMimicOutcome::MimicEscaped, $round->outcome);
        $this->assertSame(2, $play->participationOf($byId->get($round->mimic_id))->score);

        // Round 2: mimic caught, guesses exact secret word (+1 pt).
        $this->assertTrue($play->startNextMimicRound());
        $round2 = $play->fresh()->currentMimicRound();
        foreach (range(1, 3) as $i) {
            $speaker = $byId->get($round2->fresh()->currentSpeakerId());
            $play->submitMimicClue($speaker, "second{$i}");
        }
        $mimic2 = $byId->get($round2->mimic_id);
        $insiders2 = collect($players)->reject(fn (User $u): bool => $u->id === $mimic2->id)->values();
        $play->voteMimic($insiders2[0], $mimic2);
        $play->voteMimic($insiders2[1], $mimic2);
        $play->voteMimic($mimic2, $insiders2[0]);

        $this->assertTrue($play->submitMimicGuess($mimic2, $round2->secret_word_index));
        $this->assertSame(GameMimicOutcome::MimicGuessed, $round2->fresh()->outcome);
        $this->assertSame(1, $play->participationOf($mimic2)->score);
    }
}
