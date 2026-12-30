<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\GameInterceptChatScope;
use App\Enums\GameInterceptClueRevealMode;
use App\Enums\GameInterceptRoundStatus;
use App\Enums\GameMode;
use App\Enums\GameTeam;
use App\Enums\Visibility;
use App\Events\GameInterceptMessageSent;
use App\Http\Resources\GamePlayResource;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class InterceptGamePlayControllerTest extends TestCase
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
     * @return array<string, mixed>
     */
    private function interceptPayload(WordGroup $wordGroup, array $overrides = []): array
    {
        return [
            'title' => 'Intercept Night',
            'visibility' => Visibility::Public->value,
            'language' => $wordGroup->language->value,
            'word_group_ids' => [$wordGroup->id],
            'scheduled_at' => now()->addDays(2)->toIso8601String(),
            'duration_minutes' => 60,
            'capacity' => 6,
            'timezone' => 'Europe/Paris',
            'mode' => GameMode::Intercept->value,
            'shows_word_group' => true,
            'intercept_rounds' => 3,
            'intercept_clues_count' => 3,
            'intercept_max_guesses' => 3,
            'intercept_clue_reveal_mode' => GameInterceptClueRevealMode::OneByOne->value,
            'intercept_guessers_per_team' => 1,
            'intercept_choosing_seconds' => 30,
            'intercept_writing_seconds' => 120,
            'intercept_comparing_seconds' => 60,
            'intercept_guessing_seconds' => 60,
            ...$overrides,
        ];
    }

    public function test_plans_validates_and_filters_intercept_games(): void
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        Word::factory()->for($group)->create(['name' => 'lantern']);

        // Capacity < 4 rejected.
        $this->actingAs($organizer)
            ->postJson('/api/games', $this->interceptPayload($group, ['capacity' => 3]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['capacity']);

        // Clues count outside 2..5 rejected.
        $this->actingAs($organizer)
            ->postJson('/api/games', $this->interceptPayload($group, ['intercept_clues_count' => 6]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['intercept_clues_count']);

        // Unlimited timers (null) accepted.
        $created = $this->actingAs($organizer)
            ->postJson('/api/games', $this->interceptPayload($group, [
                'intercept_choosing_seconds' => null,
                'intercept_writing_seconds' => null,
                'intercept_comparing_seconds' => null,
                'intercept_guessing_seconds' => null,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.room.mode', 'intercept')
            ->assertJsonPath('data.room.intercept_rounds', 3)
            ->assertJsonPath('data.room.intercept_clues_count', 3)
            ->assertJsonPath('data.room.intercept_clue_reveal_mode', 'one_by_one')
            ->assertJsonPath('data.room.intercept_choosing_seconds', null);

        $this->actingAs($organizer)
            ->getJson('/api/games?language=en&modes[]=intercept')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $created->json('data.id'));
    }

    public function test_full_http_lifecycle_strict_privacy_private_chat_and_guest_results(): void
    {
        $organizer = User::factory()->create();
        $p2 = User::factory()->create();
        $p3 = User::factory()->create();
        $p4 = User::factory()->create();
        $players = [$organizer, $p2, $p3, $p4];
        $byId = collect($players)->keyBy('id');

        $group = WordGroup::factory()->public()->createdBy($organizer)->create(['name' => 'Nature']);
        Word::factory()->for($group)->create(['name' => 'volcano']);
        Word::factory()->for($group)->create(['name' => 'glacier']);
        Word::factory()->for($group)->create(['name' => 'canyon']);

        $game = Game::factory()
            ->intercept()
            ->organizedBy($organizer)
            ->on($group)
            ->startingAt(now()->addMinutes(5))
            ->create([
                'intercept_rounds' => 1,
                'intercept_clues_count' => 2,
                'intercept_max_guesses' => 2,
                'intercept_clue_reveal_mode' => GameInterceptClueRevealMode::OneByOne,
                'shows_word_group' => true,
            ]);

        foreach ([$p2, $p3, $p4] as $player) {
            $game->players()->attach($player->id, ['reminder' => Game::DEFAULT_REMINDER]);
        }

        $play = GamePlay::open($game);
        foreach ($players as $player) {
            $this->actingAs($player)->postJson("/api/games/{$game->id}/play/presence")->assertOk();
        }

        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/intercept/team", ['team' => GameTeam::A->value])->assertOk();
        $this->actingAs($p2)->postJson("/api/games/{$game->id}/play/intercept/team", ['team' => GameTeam::A->value])->assertOk();
        $this->actingAs($p3)->postJson("/api/games/{$game->id}/play/intercept/team", ['team' => GameTeam::B->value])->assertOk();
        $this->actingAs($p4)->postJson("/api/games/{$game->id}/play/intercept/team", ['team' => GameTeam::B->value])->assertOk();

        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/start")
            ->assertOk()
            ->assertJsonPath('data.mode', 'intercept')
            ->assertJsonPath('data.intercept.round.status', GameInterceptRoundStatus::ChoosingWord->value);

        $round = $play->fresh()->currentInterceptRound();
        $giver = $byId->get($round->clue_giver_ids[0]);
        $guesser = $byId->get($round->guesser_ids[0]);
        $def1 = $byId->get($round->defender_ids[0]);
        $def2 = $byId->get($round->defender_ids[1]);

        // Guesser and room broadcast must NEVER see word_choices.
        $this->actingAs($guesser)->getJson("/api/games/{$game->id}/play")
            ->assertOk()
            ->assertJsonPath('data.intercept.my_role', 'guesser')
            ->assertJsonPath('data.intercept.round.word', null)
            ->assertJsonCount(0, 'data.intercept.round.word_choices');
        $roomState = GamePlayResource::forRoom($play->fresh());
        $this->assertNull($roomState['intercept']['round']['word']);
        $this->assertSame([], $roomState['intercept']['round']['word_choices']);

        // Clue-giver sees choices and picks one.
        $this->actingAs($giver)->postJson("/api/games/{$game->id}/play/intercept/word", [
            'word_id' => $round->word_choices[0],
        ])->assertOk()
            ->assertJsonPath('data.intercept.round.status', GameInterceptRoundStatus::WritingClues->value);

        $round = $round->fresh();

        // Private team chat is isolated per scope and broadcasts on private channel.
        $this->actingAs($giver)->postJson("/api/games/{$game->id}/play/intercept/messages", [
            'text' => 'secret giver tip',
        ])->assertOk();
        Event::assertDispatched(GameInterceptMessageSent::class, fn (GameInterceptMessageSent $e): bool => $e->scope === GameInterceptChatScope::AttackingGivers);

        $this->actingAs($def1)->postJson("/api/games/{$game->id}/play/intercept/messages", [
            'text' => 'secret defense tip',
        ])->assertOk();

        // Guesser sees zero messages from clue-givers or defenders.
        $this->actingAs($guesser)->getJson("/api/games/{$game->id}/play")
            ->assertOk()
            ->assertJsonCount(0, 'data.intercept.messages')
            ->assertJsonPath('data.intercept.round.word', null);

        // Global room chat works during Intercept, while withholding the secret word.
        $this->actingAs($giver)->postJson("/api/games/{$game->id}/play/messages", [
            'text' => 'good luck everyone',
        ])->assertOk()
            ->assertJsonPath('outcome', 'sent');

        $this->actingAs($giver)->postJson("/api/games/{$game->id}/play/messages", [
            'text' => "I think it is {$round->word}",
        ])->assertOk()
            ->assertJsonPath('outcome', 'withheld');

        // Writing clues: cannot mark ready before adding the required 2 clues.
        $this->actingAs($giver)->postJson("/api/games/{$game->id}/play/intercept/ready")->assertUnprocessable();
        $this->actingAs($giver)->postJson("/api/games/{$game->id}/play/intercept/clues", ['text' => 'hot'])->assertOk();
        $this->actingAs($giver)->postJson("/api/games/{$game->id}/play/intercept/ready")->assertUnprocessable();
        $this->actingAs($giver)->postJson("/api/games/{$game->id}/play/intercept/clues", ['text' => 'lava'])->assertOk();
        $this->actingAs($giver)->postJson("/api/games/{$game->id}/play/intercept/ready")->assertOk();

        // Defenders add 2 clues (one matching), vote, and mark ready.
        $resD1 = $this->actingAs($def1)->postJson("/api/games/{$game->id}/play/intercept/clues", ['text' => 'lava'])->assertOk();
        $defClue1Id = collect($resD1->json('data.intercept.round.defending_clues'))->firstWhere('text', 'lava')['id'];
        $resD2 = $this->actingAs($def1)->postJson("/api/games/{$game->id}/play/intercept/clues", ['text' => 'rock'])->assertOk();
        $defClue2Id = collect($resD2->json('data.intercept.round.defending_clues'))->firstWhere('text', 'rock')['id'];
        $voteD1 = $this->actingAs($def1)->postJson("/api/games/{$game->id}/play/intercept/clues/{$defClue1Id}/vote")->assertOk();
        $this->assertSame(2, collect($voteD1->json('data.intercept.round.defending_clues'))->firstWhere('id', $defClue1Id)['my_vote_weight']);
        $this->assertSame(2, collect($voteD1->json('data.intercept.round.defending_clues'))->firstWhere('id', $defClue1Id)['votes_count']);
        $voteD2 = $this->actingAs($def1)->postJson("/api/games/{$game->id}/play/intercept/clues/{$defClue2Id}/vote")->assertOk();
        $this->assertSame(1, collect($voteD2->json('data.intercept.round.defending_clues'))->firstWhere('id', $defClue2Id)['my_vote_weight']);
        $this->actingAs($def2)->postJson("/api/games/{$game->id}/play/intercept/clues/{$defClue1Id}/vote")
            ->assertOk()
            ->assertJsonPath('data.intercept.round.defending_clues.0.votes_count', 4);
        $this->actingAs($def2)->postJson("/api/games/{$game->id}/play/intercept/clues/{$defClue2Id}/vote")->assertOk();
        $this->actingAs($def1)->postJson("/api/games/{$game->id}/play/intercept/ready")->assertOk();
        $this->actingAs($def2)->postJson("/api/games/{$game->id}/play/intercept/ready")
            ->assertOk()
            ->assertJsonPath('data.intercept.round.status', GameInterceptRoundStatus::ComparingClues->value);

        // Guesser still sees nothing secret during confrontation.
        $this->actingAs($guesser)->getJson("/api/games/{$game->id}/play")
            ->assertOk()
            ->assertJsonPath('data.intercept.round.word', null)
            ->assertJsonCount(0, 'data.intercept.round.attacking_clues')
            ->assertJsonCount(0, 'data.intercept.round.defending_clues')
            ->assertJsonCount(0, 'data.intercept.round.match_proposals');

        $round = $round->fresh();
        $proposal = $round->matchProposals()->first();
        $this->assertNotNull($proposal);
        foreach ([$giver, $def1, $def2] as $voter) {
            $this->actingAs($voter)->postJson("/api/games/{$game->id}/play/intercept/matches/{$proposal->id}/vote", ['accept' => true])->assertOk();
            $this->actingAs($voter)->postJson("/api/games/{$game->id}/play/intercept/ready")->assertOk();
        }

        // Now in Guessing phase: guesser sees ONLY 1 clue (revealed_clues_count = 1), still no secret word.
        $this->actingAs($guesser)->getJson("/api/games/{$game->id}/play")
            ->assertOk()
            ->assertJsonPath('data.intercept.round.status', GameInterceptRoundStatus::Guessing->value)
            ->assertJsonPath('data.intercept.round.word', null)
            ->assertJsonCount(1, 'data.intercept.round.attacking_clues')
            ->assertJsonCount(0, 'data.intercept.round.defending_clues');

        // Single guesser submits correct word; all validators accept.
        $guessRes = $this->actingAs($guesser)->postJson("/api/games/{$game->id}/play/intercept/guesses", [
            'text' => $round->fresh()->word,
        ])->assertOk();
        $guessId = $guessRes->json('data.intercept.round.guesses.0.id');

        foreach ([$giver, $def1, $def2] as $validator) {
            $this->actingAs($validator)->postJson("/api/games/{$game->id}/play/intercept/guesses/{$guessId}/validate", [
                'accept' => true,
            ])->assertOk();
        }

        // Round summary shows scores (+2 attacking on 1st clue, +1 defending for 1 matched clue).
        $this->actingAs($organizer)->getJson("/api/games/{$game->id}/play")
            ->assertOk()
            ->assertJsonPath('data.intercept.round.status', GameInterceptRoundStatus::RoundSummary->value)
            ->assertJsonPath('data.intercept.team_a_score', 2)
            ->assertJsonPath('data.intercept.team_b_score', 1);

        // Organizer ends the game; guest sees results with intercept_rounds.
        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/end")->assertOk();
        $this->post('/logout');
        $this->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.play.results.mode', 'intercept')
            ->assertJsonPath('data.play.results.team_a_score', 2)
            ->assertJsonPath('data.play.results.team_b_score', 1)
            ->assertJsonCount(1, 'data.play.results.intercept_rounds');
    }
}
