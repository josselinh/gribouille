<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\GameMode;
use App\Enums\GameSpygridCardKind;
use App\Enums\GameSpygridRoundStatus;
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

class SpygridGamePlayControllerTest extends TestCase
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
    private function spygridPayload(WordGroup $wordGroup, array $overrides = []): array
    {
        return [
            'title' => 'Spygrid Night',
            'visibility' => Visibility::Public->value,
            'language' => $wordGroup->language->value,
            'word_group_ids' => [$wordGroup->id],
            'scheduled_at' => now()->addDays(2)->toIso8601String(),
            'duration_minutes' => 60,
            'capacity' => 6,
            'timezone' => 'Europe/Paris',
            'mode' => GameMode::Spygrid->value,
            'shows_word_group' => false,
            'spygrid_grid_size' => 25,
            'spygrid_clue_seconds' => 90,
            'spygrid_guessing_seconds' => 120,
            ...$overrides,
        ];
    }

    public function test_plans_validates_and_filters_spygrid_games(): void
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        Word::factory()->for($group)->create(['name' => 'lantern']);

        $this->actingAs($organizer)
            ->postJson('/api/games', $this->spygridPayload($group, ['capacity' => 3]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['capacity']);

        $this->actingAs($organizer)
            ->postJson('/api/games', $this->spygridPayload($group, ['spygrid_grid_size' => 20]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['spygrid_grid_size']);

        $created = $this->actingAs($organizer)
            ->postJson('/api/games', $this->spygridPayload($group, ['spygrid_clue_seconds' => null]))
            ->assertCreated()
            ->assertJsonPath('data.room.mode', 'spygrid')
            ->assertJsonPath('data.room.spygrid_grid_size', 25)
            ->assertJsonPath('data.room.spygrid_clue_seconds', null);

        $this->actingAs($organizer)
            ->getJson('/api/games?language=en&modes[]=spygrid')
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
            ->spygrid()
            ->organizedBy($organizer)
            ->on($group)
            ->startingAt(now()->addMinutes(5))
            ->create(['spygrid_grid_size' => 16]);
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
            ->assertJsonPath('data.mode', 'spygrid')
            ->assertJsonPath('data.spygrid.round.status', GameSpygridRoundStatus::GivingClue->value);

        $round = $play->fresh()->currentSpygridRound();
        $spyA = $byId->get($round->team_a_spymaster_id);
        $opA = collect([$organizer, $a2])->first(fn (User $u): bool => $u->id !== $spyA->id);

        // Operative and room broadcast NEVER see unrevealed card kinds.
        $opView = $this->actingAs($opA)->getJson("/api/games/{$game->id}/play")->assertOk();
        $this->assertNull($opView->json('data.spygrid.round.cards.0.kind'));
        $roomState = GamePlayResource::forRoom($play->fresh());
        $this->assertNull($roomState['spygrid']['round']['cards'][0]['kind']);

        // Spymaster DOES see all card kinds.
        $spyView = $this->actingAs($spyA)->getJson("/api/games/{$game->id}/play")->assertOk();
        $this->assertNotNull($spyView->json('data.spygrid.round.cards.0.kind'));

        // Spymaster gives clue (0 = unlimited).
        $this->actingAs($spyA)->postJson("/api/games/{$game->id}/play/spygrid/clue", [
            'word' => 'signal',
            'count' => 0,
        ])->assertOk()
            ->assertJsonPath('data.spygrid.round.status', GameSpygridRoundStatus::Guessing->value)
            ->assertJsonPath('data.spygrid.round.guesses_remaining', null);

        // Operative hits assassin => Team B wins!
        $assassinIndex = collect($round->cards)->search(fn (array $c): bool => $c['kind'] === GameSpygridCardKind::Assassin->value);
        $this->actingAs($opA)->postJson("/api/games/{$game->id}/play/spygrid/guess", [
            'card_index' => $assassinIndex,
        ])->assertOk()
            ->assertJsonPath('data.spygrid.round.status', GameSpygridRoundStatus::Revealing->value)
            ->assertJsonPath('data.spygrid.round.winner_team', GameTeam::B->value);

        // End game and verify guest results.
        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/end")->assertOk();
        $this->post('/logout');
        $this->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.play.results.mode', 'spygrid')
            ->assertJsonPath('data.play.results.team_b_score', 1)
            ->assertJsonCount(1, 'data.play.results.spygrid_rounds');
    }
}
