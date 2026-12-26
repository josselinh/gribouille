<?php

namespace Tests\Feature\Models;

use App\Enums\GameCodenamesCardKind;
use App\Enums\GameCodenamesOutcome;
use App\Enums\GameCodenamesRoundStatus;
use App\Enums\GameTeam;
use App\Enums\GuessOutcome;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CodenamesGamePlayTest extends TestCase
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
     * @return array{game: Game, play: GamePlay, teamA: list<User>, teamB: list<User>}
     */
    private function setupCodenamesPlay(array $overrides = []): array
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        foreach (range(1, 25) as $i) {
            Word::factory()->for($group)->create(['name' => "agent{$i}"]);
        }

        $game = Game::factory()
            ->codenames()
            ->organizedBy($organizer)
            ->on($group)
            ->startingAt(now()->addMinutes(5))
            ->create($overrides);

        $a2 = User::factory()->create();
        $b1 = User::factory()->create();
        $b2 = User::factory()->create();
        foreach ([$a2, $b1, $b2] as $player) {
            $game->players()->attach($player->id, ['reminder' => Game::DEFAULT_REMINDER]);
        }

        $play = GamePlay::open($game);
        foreach ([$organizer, $a2, $b1, $b2] as $player) {
            $play->markPresent($player);
        }
        $play->chooseInterceptTeam($organizer, GameTeam::A);
        $play->chooseInterceptTeam($a2, GameTeam::A);
        $play->chooseInterceptTeam($b1, GameTeam::B);
        $play->chooseInterceptTeam($b2, GameTeam::B);

        return ['game' => $game, 'play' => $play, 'teamA' => [$organizer, $a2], 'teamB' => [$b1, $b2]];
    }

    public function test_clue_validation_bonus_guess_neutral_turn_switch_and_assassin_loss(): void
    {
        ['play' => $play, 'teamA' => $teamA, 'teamB' => $teamB] = $this->setupCodenamesPlay(['codenames_grid_size' => 16]);
        $this->assertTrue($play->launchByOrganizer());

        $round = $play->fresh()->currentCodenamesRound();
        $this->assertSame(GameCodenamesRoundStatus::GivingClue, $round->status);
        $this->assertSame(GameTeam::A, $round->current_team);
        $this->assertCount(16, $round->cards);

        $byId = collect([...$teamA, ...$teamB])->keyBy('id');
        $spyA = $byId->get($round->team_a_spymaster_id);
        $opA = collect($teamA)->first(fn (User $u): bool => $u->id !== $spyA->id);

        // Spymaster chat is withheld while playing.
        $this->assertSame(GuessOutcome::Withheld, $play->say($spyA, 'psst')['outcome']);
        $this->assertSame(GuessOutcome::Sent, $play->say($opA, 'thinking')['outcome']);

        // Reject multi-word clue and clue matching an unrevealed board card.
        $this->assertFalse($play->submitCodenamesClue($spyA, 'two words', 2));
        $this->assertFalse($play->submitCodenamesClue($spyA, $round->cards[0]['word'], 1));

        // Valid clue with count 1 gives 2 guesses (count + 1).
        $this->assertTrue($play->submitCodenamesClue($spyA, 'alpha', 1));
        $round = $round->fresh();
        $this->assertSame(GameCodenamesRoundStatus::Guessing, $round->status);
        $this->assertSame(2, $round->guesses_remaining);

        // Reveal one Team A card => 1 bonus guess remains; operative can end turn voluntarily.
        $teamACardIndex = collect($round->cards)->search(fn (array $c): bool => $c['kind'] === GameCodenamesCardKind::TeamA->value);
        $this->assertTrue($play->guessCodenamesCard($opA, $teamACardIndex));
        $this->assertSame(1, $round->fresh()->guesses_remaining);
        $this->assertTrue($play->endCodenamesTurn($opA));
        $this->assertSame(GameTeam::B, $round->fresh()->current_team);

        // Team B gives clue and hits the assassin => Team A wins!
        $round = $round->fresh();
        $spyB = $byId->get($round->team_b_spymaster_id);
        $opB = collect($teamB)->first(fn (User $u): bool => $u->id !== $spyB->id);
        $this->assertTrue($play->submitCodenamesClue($spyB, 'danger', 2));

        $assassinIndex = collect($round->fresh()->cards)->search(fn (array $c): bool => $c['kind'] === GameCodenamesCardKind::Assassin->value);
        $this->assertTrue($play->guessCodenamesCard($opB, $assassinIndex));

        $round = $round->fresh();
        $this->assertSame(GameCodenamesRoundStatus::Revealing, $round->status);
        $this->assertSame(GameTeam::A, $round->winner_team);
        $this->assertSame(GameCodenamesOutcome::TeamBHitAssassin, $round->outcome);
        $this->assertSame(1, $play->fresh()->team_a_score);
        $this->assertSame(0, $play->fresh()->team_b_score);
    }

    public function test_next_round_rotates_spymasters_and_switches_starting_team(): void
    {
        ['play' => $play] = $this->setupCodenamesPlay();
        $play->launchByOrganizer();
        $round1 = $play->fresh()->currentCodenamesRound();
        $round1->update(['status' => GameCodenamesRoundStatus::Revealing]);

        $this->assertTrue($play->startNextCodenamesRound());
        $round2 = $play->fresh()->currentCodenamesRound();
        $this->assertSame(GameTeam::B, $round2->starting_team);
        $this->assertNotSame($round1->team_a_spymaster_id, $round2->team_a_spymaster_id);
        $this->assertNotSame($round1->team_b_spymaster_id, $round2->team_b_spymaster_id);
    }
}
