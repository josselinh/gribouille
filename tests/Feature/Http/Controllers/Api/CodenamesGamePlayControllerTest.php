<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\GameCodenamesCardKind;
use App\Enums\GameCodenamesRoundStatus;
use App\Enums\GameMode;
use App\Enums\GameTeam;
use App\Enums\Visibility;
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

class CodenamesGamePlayControllerTest extends TestCase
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
    private function codenamesPayload(WordGroup $wordGroup, array $overrides = []): array
    {
        return [
            'title' => 'Codenames Night',
            'visibility' => Visibility::Public->value,
            'language' => $wordGroup->language->value,
            'word_group_ids' => [$wordGroup->id],
            'scheduled_at' => now()->addDays(2)->toIso8601String(),
            'duration_minutes' => 60,
            'capacity' => 6,
            'timezone' => 'Europe/Paris',
            'mode' => GameMode::Codenames->value,
            'shows_word_group' => false,
            'codenames_grid_size' => 25,
            'codenames_clue_seconds' => 90,
            'codenames_guessing_seconds' => 120,
            ...$overrides,
        ];
    }

    public function test_plans_validates_and_filters_codenames_games(): void
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        Word::factory()->for($group)->create(['name' => 'lantern']);

        $this->actingAs($organizer)
            ->postJson('/api/games', $this->codenamesPayload($group, ['capacity' => 3]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['capacity']);

        $this->actingAs($organizer)
            ->postJson('/api/games', $this->codenamesPayload($group, ['codenames_grid_size' => 20]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['codenames_grid_size']);

        $created = $this->actingAs($organizer)
            ->postJson('/api/games', $this->codenamesPayload($group, ['codenames_clue_seconds' => null]))
            ->assertCreated()
            ->assertJsonPath('data.room.mode', 'codenames')
            ->assertJsonPath('data.room.codenames_grid_size', 25)
            ->assertJsonPath('data.room.codenames_clue_seconds', null);

        $this->actingAs($organizer)
            ->getJson('/api/games?language=en&modes[]=codenames')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $created->json('data.id'));
    }

    public function test_http_lifecycle_spymaster_secrecy_and_guest_results(): void
    {
        $organizer = User::factory()->create();
        $a2 = User::factory()->create();
        $b1 = User::factory()->create();
        $b2 = User::factory()->create();
        $players = [$organizer, $a2, $b1, $b2];
        $byId = collect($players)->keyBy('id');

        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        foreach (range(1, 16) as $i) {
            Word::factory()->for($group)->create(['name' => "spy{$i}"]);
        }

        $game = Game::factory()
            ->codenames()
            ->organizedBy($organizer)
            ->on($group)
            ->startingAt(now()->addMinutes(5))
            ->create(['codenames_grid_size' => 16]);
        foreach ([$a2, $b1, $b2] as $player) {
            $game->players()->attach($player->id, ['reminder' => Game::DEFAULT_REMINDER]);
        }

        $play = GamePlay::open($game);
        foreach ($players as $player) {
            $this->actingAs($player)->postJson("/api/games/{$game->id}/play/presence")->assertOk();
        }
        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/intercept/team", ['team' => GameTeam::A->value])->assertOk();
        $this->actingAs($a2)->postJson("/api/games/{$game->id}/play/intercept/team", ['team' => GameTeam::A->value])->assertOk();
        $this->actingAs($b1)->postJson("/api/games/{$game->id}/play/intercept/team", ['team' => GameTeam::B->value])->assertOk();
        $this->actingAs($b2)->postJson("/api/games/{$game->id}/play/intercept/team", ['team' => GameTeam::B->value])->assertOk();

        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/start")
            ->assertOk()
            ->assertJsonPath('data.mode', 'codenames')
            ->assertJsonPath('data.codenames.round.status', GameCodenamesRoundStatus::GivingClue->value);

        $round = $play->fresh()->currentCodenamesRound();
        $spyA = $byId->get($round->team_a_spymaster_id);
        $opA = collect([$organizer, $a2])->first(fn (User $u): bool => $u->id !== $spyA->id);

        // Operative and room broadcast NEVER see unrevealed card kinds.
        $opView = $this->actingAs($opA)->getJson("/api/games/{$game->id}/play")->assertOk();
        $this->assertNull($opView->json('data.codenames.round.cards.0.kind'));
        $roomState = GamePlayResource::forRoom($play->fresh());
        $this->assertNull($roomState['codenames']['round']['cards'][0]['kind']);

        // Spymaster DOES see all card kinds.
        $spyView = $this->actingAs($spyA)->getJson("/api/games/{$game->id}/play")->assertOk();
        $this->assertNotNull($spyView->json('data.codenames.round.cards.0.kind'));

        // Spymaster gives clue (0 = unlimited).
        $this->actingAs($spyA)->postJson("/api/games/{$game->id}/play/codenames/clue", [
            'word' => 'signal',
            'count' => 0,
        ])->assertOk()
            ->assertJsonPath('data.codenames.round.status', GameCodenamesRoundStatus::Guessing->value)
            ->assertJsonPath('data.codenames.round.guesses_remaining', null);

        // Operative hits assassin => Team B wins!
        $assassinIndex = collect($round->cards)->search(fn (array $c): bool => $c['kind'] === GameCodenamesCardKind::Assassin->value);
        $this->actingAs($opA)->postJson("/api/games/{$game->id}/play/codenames/guess", [
            'card_index' => $assassinIndex,
        ])->assertOk()
            ->assertJsonPath('data.codenames.round.status', GameCodenamesRoundStatus::Revealing->value)
            ->assertJsonPath('data.codenames.round.winner_team', GameTeam::B->value);

        // End game and verify guest results.
        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/end")->assertOk();
        $this->post('/logout');
        $this->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.play.results.mode', 'codenames')
            ->assertJsonPath('data.play.results.team_b_score', 1)
            ->assertJsonCount(1, 'data.play.results.codenames_rounds');
    }
}
