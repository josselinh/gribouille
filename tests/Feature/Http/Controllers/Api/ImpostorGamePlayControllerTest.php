<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\GameImpostorOutcome;
use App\Enums\GameImpostorRoundStatus;
use App\Enums\GameMode;
use App\Enums\GamePlayEndReason;
use App\Enums\Role;
use App\Enums\Visibility;
use App\Http\Resources\GamePlayResource;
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

class ImpostorGamePlayControllerTest extends TestCase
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
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function impostorPayload(WordGroup $wordGroup, array $overrides = []): array
    {
        return [
            'title' => 'Impostor Night',
            'visibility' => Visibility::Public->value,
            'language' => $wordGroup->language->value,
            'word_group_ids' => [$wordGroup->id],
            'scheduled_at' => now()->addDays(2)->toIso8601String(),
            'duration_minutes' => 60,
            'capacity' => 6,
            'timezone' => 'Europe/Paris',
            'mode' => GameMode::Impostor->value,
            'turn_seconds' => 20,
            'impostor_laps' => 2,
            'voting_seconds' => 60,
            'guessing_seconds' => 20,
            'guess_vote_seconds' => 45,
            'shows_word_group' => true,
            ...$overrides,
        ];
    }

    public function test_plans_and_filters_impostor_games_and_enforces_min_capacity(): void
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        Word::factory()->for($group)->create(['name' => 'lantern']);

        $this->actingAs($organizer)
            ->postJson('/api/games', $this->impostorPayload($group, ['capacity' => 2]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['capacity']);

        $created = $this->actingAs($organizer)
            ->postJson('/api/games', $this->impostorPayload($group))
            ->assertCreated()
            ->assertJsonPath('data.room.mode', 'impostor')
            ->assertJsonPath('data.room.impostor_laps', 2)
            ->assertJsonPath('data.room.voting_seconds', 60)
            ->assertJsonPath('data.room.guessing_seconds', 20)
            ->assertJsonPath('data.room.guess_vote_seconds', 45);

        $this->actingAs($organizer)
            ->getJson('/api/games?language=en&modes[]=impostor')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $created->json('data.id'));
    }

    public function test_full_http_lifecycle_privacy_voting_guessing_drawing_admin_restore_and_guest_results(): void
    {
        $organizer = User::factory()->create();
        $p2 = User::factory()->create();
        $p3 = User::factory()->create();
        $p4 = User::factory()->create();
        $admin = User::factory()->create(['role' => Role::Admin]);
        $players = [$organizer, $p2, $p3, $p4];
        $byId = collect($players)->keyBy('id');

        $group = WordGroup::factory()->public()->createdBy($organizer)->create(['name' => 'Objects']);
        Word::factory()->for($group)->create(['name' => 'compass']);

        $game = Game::factory()->impostor()->organizedBy($organizer)->on($group)->startingAt(now()->addMinutes(5))->create([
            'impostor_laps' => 1,
        ]);
        $game->players()->attach([
            $p2->id => ['reminder' => Game::DEFAULT_REMINDER],
            $p3->id => ['reminder' => Game::DEFAULT_REMINDER],
            $p4->id => ['reminder' => Game::DEFAULT_REMINDER],
        ]);
        $play = GamePlay::open($game);

        foreach ($players as $player) {
            $this->actingAs($player)->postJson("/api/games/{$game->id}/play/presence")->assertOk();
        }

        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/start")
            ->assertOk()
            ->assertJsonPath('data.mode', 'impostor')
            ->assertJsonPath('data.impostor.round.status', GameImpostorRoundStatus::Drawing->value);

        $round = $play->fresh()->currentImpostorRound();
        $impostor = $byId[$round->impostor_id];
        $artists = array_values(array_filter($players, fn (User $p): bool => $p->id !== $impostor->id));

        // Room broadcast leaks neither secret word nor impostor_id.
        $broadcast = GamePlayResource::forRoom($play->fresh());
        $this->assertNull($broadcast['impostor']['round']['word']);
        $this->assertNull($broadcast['impostor']['round']['impostor_id']);

        // Impostor sees category hint but NOT secret word.
        $this->actingAs($impostor)->getJson("/api/games/{$game->id}/play")
            ->assertOk()
            ->assertJsonPath('data.impostor.my_role', 'impostor')
            ->assertJsonPath('data.impostor.round.word', null)
            ->assertJsonPath('data.impostor.round.word_group_name', 'Objects');

        // Artists see secret word but NOT impostor_id.
        $this->actingAs($artists[0])->getJson("/api/games/{$game->id}/play")
            ->assertOk()
            ->assertJsonPath('data.impostor.my_role', 'artist')
            ->assertJsonPath('data.impostor.round.word', 'compass')
            ->assertJsonPath('data.impostor.round.impostor_id', null);

        // Submit 4 strokes via HTTP.
        for ($i = 0; $i < 4; $i++) {
            $r = $play->fresh()->currentImpostorRound();
            $this->actingAs($byId[$r->currentDrawerId()])
                ->postJson("/api/games/{$game->id}/play/impostor/stroke", [
                    'points' => [20, 20, 120, 90],
                    'size' => 14,
                ])
                ->assertOk();
        }

        // Upload collective canvas drawing after drawing phase ends.
        $this->actingAs($organizer)
            ->post("/api/games/{$game->id}/play/impostor/rounds/{$round->id}/drawing", [
                'drawing' => UploadedFile::fake()->create('impostor.webp', 15, 'image/webp'),
                '_method' => 'PUT',
            ], ['Accept' => 'application/json'])
            ->assertNoContent();

        $this->actingAs($organizer)->get("/api/games/{$game->id}/play/impostor/rounds/{$round->id}/drawing")->assertOk();

        // Artists catch impostor via HTTP; votes remain hidden during voting.
        $this->actingAs($artists[0])->postJson("/api/games/{$game->id}/play/impostor/vote", ['accused_id' => $impostor->id])
            ->assertOk()
            ->assertJsonPath('data.impostor.round.votes', [])
            ->assertJsonPath('data.impostor.my_vote', $impostor->id);
        $this->actingAs($artists[1])->postJson("/api/games/{$game->id}/play/impostor/vote", ['accused_id' => $impostor->id])->assertOk();
        $this->actingAs($artists[2])->postJson("/api/games/{$game->id}/play/impostor/vote", ['accused_id' => $impostor->id])->assertOk();
        $this->actingAs($impostor)->postJson("/api/games/{$game->id}/play/impostor/vote", ['accused_id' => $artists[0]->id])
            ->assertOk()
            ->assertJsonPath('data.impostor.round.status', GameImpostorRoundStatus::Guessing->value);

        // Non-impostor cannot submit last-chance guess.
        $this->actingAs($artists[0])->postJson("/api/games/{$game->id}/play/impostor/guess", ['guess' => 'compass'])->assertUnprocessable();

        // Impostor can still send regular chat messages without consuming their guess.
        $this->actingAs($impostor)->postJson("/api/games/{$game->id}/play/messages", ['text' => 'Wait, let me think!'])
            ->assertOk()
            ->assertJsonPath('outcome', 'sent')
            ->assertJsonPath('play.impostor.round.impostor_guess', null);

        // Single guess is exposed during guessing so every non-impostor can vote yes/no.
        $this->actingAs($impostor)->postJson("/api/games/{$game->id}/play/impostor/guess", ['guess' => 'compass'])
            ->assertOk()
            ->assertJsonPath('data.impostor.round.status', GameImpostorRoundStatus::Guessing->value)
            ->assertJsonPath('data.impostor.round.impostor_guess', 'compass');
        $this->actingAs($artists[0])->getJson("/api/games/{$game->id}/play")
            ->assertOk()
            ->assertJsonPath('data.impostor.round.impostor_guess', 'compass');

        // Second guess is rejected, and impostor cannot vote on their own guess.
        $this->actingAs($impostor)->postJson("/api/games/{$game->id}/play/impostor/guess", ['guess' => 'anchor'])->assertUnprocessable();
        $this->actingAs($impostor)->postJson("/api/games/{$game->id}/play/impostor/guess-vote", ['accept' => true])->assertUnprocessable();

        // Majority of artists accept the guess -> impostor wins and round moves to revealing.
        $this->actingAs($artists[0])->postJson("/api/games/{$game->id}/play/impostor/guess-vote", ['accept' => true])
            ->assertOk()
            ->assertJsonPath('data.impostor.my_guess_vote', true)
            ->assertJsonPath('data.impostor.round.impostor_guess_yes_count', 1);
        $this->actingAs($artists[1])->postJson("/api/games/{$game->id}/play/impostor/guess-vote", ['accept' => true])->assertOk();
        $this->actingAs($artists[2])->postJson("/api/games/{$game->id}/play/impostor/guess-vote", ['accept' => false])
            ->assertOk()
            ->assertJsonPath('data.impostor.round.status', GameImpostorRoundStatus::Revealing->value)
            ->assertJsonPath('data.impostor.round.outcome', GameImpostorOutcome::ImpostorGuessed->value);

        // Report hides drawing; admin review approval restores it.
        $this->actingAs($artists[0])->post("/api/games/{$game->id}/play/impostor/rounds/{$round->id}/report", [], ['Accept' => 'application/json'])->assertOk();
        $this->actingAs($artists[1])->post("/api/games/{$game->id}/play/impostor/rounds/{$round->id}/report", [], ['Accept' => 'application/json'])->assertOk();
        $this->assertTrue($round->fresh()->is_hidden);
        $this->actingAs($organizer)->get("/api/games/{$game->id}/play/impostor/rounds/{$round->id}/drawing")->assertNotFound();

        $report = GameDrawingReport::query()->where('game_impostor_round_id', $round->id)->firstOrFail();
        $this->actingAs($admin)
            ->postJson("/api/admin/reports/{$report->id}/review", ['approved' => true])
            ->assertOk()
            ->assertJsonPath('data.has_turn', true)
            ->assertJsonPath('data.is_approved', true);
        $this->assertFalse($round->fresh()->is_hidden);

        // End game and verify guest gets anonymized Impostor results.
        $play->finish(GamePlayEndReason::Organizer);
        $this->app['auth']->forgetGuards();
        $guestRes = $this->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.play.results.mode', 'impostor')
            ->assertJsonPath('data.play.results.impostor_rounds.0.word', 'compass')
            ->assertJsonPath('data.play.results.impostor_rounds.0.has_drawing', true);
        $this->assertStringStartsWith('Player ', $guestRes->json('data.play.results.impostor_rounds.0.impostor.name'));
        $this->get("/api/games/{$game->id}/play/impostor/rounds/{$round->id}/drawing")->assertOk();
    }

    public function test_hides_incomplete_impostor_rounds_from_results(): void
    {
        $organizer = User::factory()->create();
        $p2 = User::factory()->create();
        $p3 = User::factory()->create();
        $p4 = User::factory()->create();
        $players = [$organizer, $p2, $p3, $p4];

        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        Word::factory()->for($group)->create(['name' => 'compass']);
        Word::factory()->for($group)->create(['name' => 'lantern']);

        $game = Game::factory()->impostor()->organizedBy($organizer)->on($group)->startingAt(now()->addMinutes(5))->create([
            'turn_seconds' => 20,
            'impostor_laps' => 1,
            'voting_seconds' => 60,
            'guessing_seconds' => 20,
        ]);
        $game->players()->attach([
            $p2->id => ['reminder' => Game::DEFAULT_REMINDER],
            $p3->id => ['reminder' => Game::DEFAULT_REMINDER],
            $p4->id => ['reminder' => Game::DEFAULT_REMINDER],
        ]);

        $play = GamePlay::open($game);
        foreach ($players as $player) {
            $this->actingAs($player)->postJson("/api/games/{$game->id}/play/presence")->assertOk();
        }

        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/start")->assertOk();

        // Complete round 1 with an outcome, then start round 2 and stop immediately.
        $round1 = $play->currentImpostorRound();
        $this->assertNotNull($round1);
        $round1->update([
            'status' => GameImpostorRoundStatus::Revealing,
            'outcome' => GameImpostorOutcome::ArtistsWon,
            'phase_started_at' => null,
            'phase_ends_at' => null,
        ]);

        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/impostor/next-round")->assertOk();
        $play->finish(GamePlayEndReason::Organizer);

        $response = $this->actingAs($organizer)
            ->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.play.results.mode', 'impostor');

        $rounds = $response->json('data.play.results.impostor_rounds');
        $this->assertCount(1, $rounds);
        $this->assertSame(1, $rounds[0]['number']);
    }
}
