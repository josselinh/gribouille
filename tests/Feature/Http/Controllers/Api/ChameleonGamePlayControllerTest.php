<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\GameChameleonRoundStatus;
use App\Enums\GameMode;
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

class ChameleonGamePlayControllerTest extends TestCase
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
    private function chameleonPayload(WordGroup $wordGroup, array $overrides = []): array
    {
        return [
            'title' => 'Chameleon Night',
            'visibility' => Visibility::Public->value,
            'language' => $wordGroup->language->value,
            'word_group_ids' => [$wordGroup->id],
            'scheduled_at' => now()->addDays(2)->toIso8601String(),
            'duration_minutes' => 60,
            'capacity' => 6,
            'timezone' => 'Europe/Paris',
            'mode' => GameMode::Chameleon->value,
            'shows_word_group' => true,
            'chameleon_grid_size' => 16,
            'chameleon_clue_laps' => 1,
            'chameleon_clue_seconds' => 45,
            'chameleon_voting_seconds' => 60,
            'chameleon_guessing_seconds' => 30,
            ...$overrides,
        ];
    }

    public function test_plans_validates_and_filters_chameleon_games(): void
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        Word::factory()->for($group)->create(['name' => 'lantern']);

        $this->actingAs($organizer)
            ->postJson('/api/games', $this->chameleonPayload($group, ['capacity' => 2]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['capacity']);

        $this->actingAs($organizer)
            ->postJson('/api/games', $this->chameleonPayload($group, ['chameleon_grid_size' => 10]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['chameleon_grid_size']);

        $created = $this->actingAs($organizer)
            ->postJson('/api/games', $this->chameleonPayload($group, ['chameleon_clue_seconds' => null]))
            ->assertCreated()
            ->assertJsonPath('data.room.mode', 'chameleon')
            ->assertJsonPath('data.room.chameleon_grid_size', 16)
            ->assertJsonPath('data.room.chameleon_clue_seconds', null);

        $this->actingAs($organizer)
            ->getJson('/api/games?language=en&modes[]=chameleon')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $created->json('data.id'));
    }

    public function test_http_lifecycle_privacy_and_guest_results(): void
    {
        $organizer = User::factory()->create();
        $p2 = User::factory()->create();
        $p3 = User::factory()->create();
        $players = [$organizer, $p2, $p3];
        $byId = collect($players)->keyBy('id');

        $group = WordGroup::factory()->public()->createdBy($organizer)->create(['name' => 'Animals']);
        foreach (range(1, 9) as $i) {
            Word::factory()->for($group)->create(['name' => "animal{$i}"]);
        }

        $game = Game::factory()
            ->chameleon()
            ->organizedBy($organizer)
            ->on($group)
            ->startingAt(now()->addMinutes(5))
            ->create(['chameleon_grid_size' => 9]);
        $game->players()->attach([
            $p2->id => ['reminder' => Game::DEFAULT_REMINDER],
            $p3->id => ['reminder' => Game::DEFAULT_REMINDER],
        ]);
        $play = GamePlay::open($game);

        foreach ($players as $player) {
            $this->actingAs($player)->postJson("/api/games/{$game->id}/play/presence")->assertOk();
        }

        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/start")
            ->assertOk()
            ->assertJsonPath('data.mode', 'chameleon')
            ->assertJsonPath('data.chameleon.round.status', GameChameleonRoundStatus::GivingClues->value);

        $round = $play->fresh()->currentChameleonRound();
        $chameleon = $byId->get($round->chameleon_id);
        $insiders = collect($players)->reject(fn (User $u): bool => $u->id === $chameleon->id)->values();

        // Chameleon and room broadcast MUST NOT see secret_word_index or secret_word.
        $this->actingAs($chameleon)->getJson("/api/games/{$game->id}/play")
            ->assertOk()
            ->assertJsonPath('data.chameleon.my_role', 'chameleon')
            ->assertJsonPath('data.chameleon.round.secret_word_index', null)
            ->assertJsonPath('data.chameleon.round.secret_word', null);

        $roomState = GamePlayResource::forRoom($play->fresh());
        $this->assertNull($roomState['chameleon']['round']['secret_word_index']);
        $this->assertNull($roomState['chameleon']['round']['chameleon_id']);

        // Insider sees secret word.
        $this->actingAs($insiders[0])->getJson("/api/games/{$game->id}/play")
            ->assertOk()
            ->assertJsonPath('data.chameleon.my_role', 'insider')
            ->assertJsonPath('data.chameleon.round.secret_word_index', $round->secret_word_index)
            ->assertJsonPath('data.chameleon.round.chameleon_id', null);

        // Give clues.
        foreach (range(1, 3) as $i) {
            $speaker = $byId->get($round->fresh()->currentSpeakerId());
            $this->actingAs($speaker)->postJson("/api/games/{$game->id}/play/chameleon/clue", ['text' => "clue{$i}"])->assertOk();
        }

        // Vote out chameleon.
        $this->actingAs($insiders[0])->postJson("/api/games/{$game->id}/play/chameleon/vote", ['accused_id' => $chameleon->id])->assertOk();
        $this->actingAs($insiders[1])->postJson("/api/games/{$game->id}/play/chameleon/vote", ['accused_id' => $chameleon->id])->assertOk();
        $this->actingAs($chameleon)->postJson("/api/games/{$game->id}/play/chameleon/vote", ['accused_id' => $insiders[0]->id])
            ->assertOk()
            ->assertJsonPath('data.chameleon.round.status', GameChameleonRoundStatus::Guessing->value);

        // Chameleon guesses correct word index.
        $this->actingAs($chameleon)->postJson("/api/games/{$game->id}/play/chameleon/guess", [
            'word_index' => $round->secret_word_index,
        ])->assertOk()
            ->assertJsonPath('data.chameleon.round.status', GameChameleonRoundStatus::Revealing->value)
            ->assertJsonPath('data.chameleon.round.outcome', 'chameleon_guessed');

        // End game and check guest results.
        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/end")->assertOk();
        $this->post('/logout');
        $this->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.play.results.mode', 'chameleon')
            ->assertJsonCount(1, 'data.play.results.chameleon_rounds');
    }
}
