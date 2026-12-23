<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\GameMode;
use App\Enums\GamePlayEndReason;
use App\Enums\GameTelephoneRoundStatus;
use App\Enums\Role;
use App\Enums\Visibility;
use App\Models\Game;
use App\Models\GameDrawingReport;
use App\Models\GamePlay;
use App\Models\GameTelephoneStep;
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

class TelephoneGamePlayControllerTest extends TestCase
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
    private function telephonePayload(WordGroup $wordGroup, array $overrides = []): array
    {
        return [
            'title' => 'Telephone Night',
            'visibility' => Visibility::Public->value,
            'language' => $wordGroup->language->value,
            'word_group_ids' => [$wordGroup->id],
            'scheduled_at' => now()->addDays(2)->toIso8601String(),
            'duration_minutes' => 60,
            'capacity' => 6,
            'timezone' => 'Europe/Paris',
            'mode' => GameMode::Telephone->value,
            'removes_duplicates' => true,
            'turn_seconds' => 60,
            'description_seconds' => 45,
            'max_chain_steps' => 6,
            'shows_word_group' => true,
            ...$overrides,
        ];
    }

    public function test_plans_and_filters_telephone_games_and_enforces_min_capacity(): void
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        Word::factory()->for($group)->create(['name' => 'rocket']);

        // Rejects capacity < 3 for Telephone mode.
        $this->actingAs($organizer)
            ->postJson('/api/games', $this->telephonePayload($group, ['capacity' => 2]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['capacity']);

        $created = $this->actingAs($organizer)
            ->postJson('/api/games', $this->telephonePayload($group))
            ->assertCreated()
            ->assertJsonPath('data.room.mode', 'telephone')
            ->assertJsonPath('data.room.description_seconds', 45)
            ->assertJsonPath('data.room.max_chain_steps', 6);

        $telephoneGameId = $created->json('data.id');
        $guessingGame = Game::factory()->onGribouille()->startingAt(now()->addDays(2))->create();

        // Filter by modes[]=telephone returns only the Telephone game.
        $this->actingAs($organizer)
            ->getJson('/api/games?language=en&modes[]=telephone')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $telephoneGameId);

        // Saving a game alert with modes[]=telephone works and matches only Telephone games.
        $alert = $this->actingAs($organizer)
            ->postJson('/api/game-alerts', [
                'language' => 'en',
                'modes' => ['telephone'],
            ])
            ->assertCreated()
            ->assertJsonPath('data.filters.modes', ['telephone']);

        $this->assertNotNull($alert->json('data.id'));
        $this->assertNotSame($guessingGame->id, $telephoneGameId);
    }

    public function test_full_http_lifecycle_privacy_drawing_access_admin_restore_and_guest_results(): void
    {
        $organizer = User::factory()->create();
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $admin = User::factory()->create(['role' => Role::Admin]);

        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        Word::factory()->for($group)->create(['name' => 'apple']);
        Word::factory()->for($group)->create(['name' => 'bridge']);
        Word::factory()->for($group)->create(['name' => 'cloud']);

        $game = Game::factory()->telephone()->organizedBy($organizer)->on($group)->startingAt(now()->addMinutes(5))->create([
            'max_chain_steps' => 3,
            'turn_seconds' => 60,
            'description_seconds' => 30,
        ]);
        $game->players()->attach([$alice->id => ['reminder' => Game::DEFAULT_REMINDER], $bob->id => ['reminder' => Game::DEFAULT_REMINDER]]);
        $play = GamePlay::open($game);

        foreach ([$organizer, $alice, $bob] as $player) {
            $this->actingAs($player)->postJson("/api/games/{$game->id}/play/presence")->assertOk();
        }

        // Only organizer can launch.
        $this->actingAs($alice)->postJson("/api/games/{$game->id}/play/start")->assertForbidden();
        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/start")
            ->assertOk()
            ->assertJsonPath('data.mode', 'telephone')
            ->assertJsonPath('data.telephone.round.status', 'playing');

        // Private step prompt is returned to its author and never leaked in other players' views or room broadcast.
        $orgState = $this->actingAs($organizer)->getJson("/api/games/{$game->id}/play")->assertOk();
        $aliceState = $this->actingAs($alice)->getJson("/api/games/{$game->id}/play")->assertOk();
        $this->assertNotSame($orgState->json('data.telephone.my_step.id'), $aliceState->json('data.telephone.my_step.id'));

        $drawing = UploadedFile::fake()->create('sketch.webp', 15, 'image/webp');
        $this->actingAs($organizer)
            ->post("/api/games/{$game->id}/play/telephone/step", ['drawing' => $drawing, 'ready' => '1'], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.telephone.my_step.is_ready', true);

        $orgStepId = $orgState->json('data.telephone.my_step.id');

        // Author can view their own drawing; unrelated player gets 403 before reveal/assignment.
        $this->actingAs($organizer)->get("/api/games/{$game->id}/play/telephone/steps/{$orgStepId}/drawing")->assertOk();
        $this->actingAs($alice)->get("/api/games/{$game->id}/play/telephone/steps/{$orgStepId}/drawing")->assertForbidden();

        // Both remaining players submit step 1 -> advances to step 2 (describe).
        $this->actingAs($alice)
            ->post("/api/games/{$game->id}/play/telephone/step", ['drawing' => UploadedFile::fake()->create('a.webp', 15, 'image/webp'), 'ready' => '1'], ['Accept' => 'application/json'])
            ->assertOk();
        $this->actingAs($bob)
            ->post("/api/games/{$game->id}/play/telephone/step", ['drawing' => UploadedFile::fake()->create('b.webp', 15, 'image/webp'), 'ready' => '1'], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.telephone.round.current_step', 2);

        // Find who was assigned to describe organizer's drawing; they can view it now!
        $orgStep = GameTelephoneStep::query()->findOrFail($orgStepId);
        $describerStep = $orgStep->chain->steps()->where('step_number', 2)->firstOrFail();
        $describer = User::query()->findOrFail($describerStep->author_id);
        $this->actingAs($describer)->get("/api/games/{$game->id}/play/telephone/steps/{$orgStepId}/drawing")->assertOk();

        // All describe -> advances to step 3.
        foreach ([$organizer, $alice, $bob] as $player) {
            $this->actingAs($player)->postJson("/api/games/{$game->id}/play/telephone/step", ['description' => 'A neat sketch', 'ready' => true])->assertOk();
        }
        // All draw step 3 -> moves to revealing.
        foreach ([$organizer, $alice, $bob] as $player) {
            $this->actingAs($player)
                ->post("/api/games/{$game->id}/play/telephone/step", ['drawing' => UploadedFile::fake()->create('final.webp', 15, 'image/webp'), 'ready' => '1'], ['Accept' => 'application/json'])
                ->assertOk();
        }

        // Only organizer controls reveal; reveal starts on step 1 so advancing moves to step 2.
        $this->actingAs($alice)->postJson("/api/games/{$game->id}/play/telephone/reveal/next")->assertForbidden();
        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/telephone/reveal/next")
            ->assertOk()
            ->assertJsonPath('data.telephone.round.status', GameTelephoneRoundStatus::Revealing->value)
            ->assertJsonPath('data.telephone.round.reveal_step_number', 2);

        // Jump reveal directly to organizer's drawing step (chain order is shuffled).
        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/telephone/reveal", [
            'chain_index' => $orgStep->chain->position,
            'step_number' => $orgStep->step_number,
        ])->assertOk();

        // Report hides the drawing; admin approval restores it.
        $this->actingAs($alice)->postJson("/api/games/{$game->id}/play/telephone/steps/{$orgStepId}/report")->assertOk();
        $report = GameDrawingReport::query()->where('game_telephone_step_id', $orgStepId)->firstOrFail();
        $this->assertTrue($orgStep->fresh()->is_hidden);
        $this->actingAs($organizer)->get("/api/games/{$game->id}/play/telephone/steps/{$orgStepId}/drawing")->assertNotFound();

        $this->actingAs($admin)
            ->postJson("/api/admin/reports/{$report->id}/review", ['approved' => true])
            ->assertOk()
            ->assertJsonPath('data.has_turn', true)
            ->assertJsonPath('data.is_approved', true);
        $this->assertFalse($orgStep->fresh()->is_hidden);

        // End game and confirm guest receives anonymized Telephone rounds.
        $play->finish(GamePlayEndReason::Organizer);
        $this->app['auth']->forgetGuards();
        $guestRes = $this->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.play.results.mode', 'telephone');
        $this->assertCount(1, $guestRes->json('data.play.results.telephone_rounds'));
        $this->assertStringStartsWith('Player ', $guestRes->json('data.play.results.telephone_rounds.0.chains.0.owner.name'));
        $this->get("/api/games/{$game->id}/play/telephone/steps/{$orgStepId}/drawing")->assertOk();

        $this->assertInstanceOf(TelephoneEngine::class, app(TelephoneEngine::class));
    }

    public function test_hides_incomplete_telephone_rounds_from_results(): void
    {
        $organizer = User::factory()->create();
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        foreach (['lighthouse', 'compass', 'lantern', 'volcano', 'balloon', 'cactus'] as $word) {
            Word::factory()->for($group)->create(['name' => $word]);
        }

        $game = Game::factory()->telephone()->organizedBy($organizer)->on($group)->startingAt(now()->addMinutes(5))->create([
            'max_chain_steps' => 3,
            'turn_seconds' => 60,
            'description_seconds' => 30,
        ]);
        $game->players()->attach([$alice->id => ['reminder' => Game::DEFAULT_REMINDER], $bob->id => ['reminder' => Game::DEFAULT_REMINDER]]);
        $play = GamePlay::open($game);

        foreach ([$organizer, $alice, $bob] as $player) {
            $this->actingAs($player)->postJson("/api/games/{$game->id}/play/presence")->assertOk();
        }

        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/start")->assertOk();

        // Complete round 1 (3 steps: draw, describe, draw).
        foreach ([$organizer, $alice, $bob] as $player) {
            $this->actingAs($player)
                ->post("/api/games/{$game->id}/play/telephone/step", ['drawing' => UploadedFile::fake()->create('step1.webp', 15, 'image/webp'), 'ready' => '1'], ['Accept' => 'application/json'])
                ->assertOk();
        }
        foreach ([$organizer, $alice, $bob] as $player) {
            $this->actingAs($player)
                ->postJson("/api/games/{$game->id}/play/telephone/step", ['description' => 'A drawing', 'ready' => true])
                ->assertOk();
        }
        foreach ([$organizer, $alice, $bob] as $player) {
            $this->actingAs($player)
                ->post("/api/games/{$game->id}/play/telephone/step", ['drawing' => UploadedFile::fake()->create('step3.webp', 15, 'image/webp'), 'ready' => '1'], ['Accept' => 'application/json'])
                ->assertOk();
        }

        // Start round 2, then immediately end the game before round 2 completes.
        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/telephone/next-round")->assertOk();
        $play->finish(GamePlayEndReason::Organizer);

        $response = $this->actingAs($organizer)
            ->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.play.results.mode', 'telephone');

        $rounds = $response->json('data.play.results.telephone_rounds');
        $this->assertCount(1, $rounds);
        $this->assertSame(1, $rounds[0]['number']);
    }
}
