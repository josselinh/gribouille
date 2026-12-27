<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\GameMimicRoundStatus;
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

class MimicGamePlayControllerTest extends TestCase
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
    private function mimicPayload(WordGroup $wordGroup, array $overrides = []): array
    {
        return [
            'title' => 'Mimic Night',
            'visibility' => Visibility::Public->value,
            'language' => $wordGroup->language->value,
            'word_group_ids' => [$wordGroup->id],
            'scheduled_at' => now()->addDays(2)->toIso8601String(),
            'duration_minutes' => 60,
            'capacity' => 6,
            'timezone' => 'Europe/Paris',
            'mode' => GameMode::Mimic->value,
            'shows_word_group' => true,
            'mimic_grid_size' => 16,
            'mimic_clue_laps' => 1,
            'mimic_clue_seconds' => 45,
            'mimic_voting_seconds' => 60,
            'mimic_guessing_seconds' => 30,
            ...$overrides,
        ];
    }

    public function test_plans_validates_and_filters_mimic_games(): void
    {
        $organizer = User::factory()->create();
        $group = WordGroup::factory()->public()->createdBy($organizer)->create();
        Word::factory()->for($group)->create(['name' => 'lantern']);

        $this->actingAs($organizer)
            ->postJson('/api/games', $this->mimicPayload($group, ['capacity' => 2]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['capacity']);

        $this->actingAs($organizer)
            ->postJson('/api/games', $this->mimicPayload($group, ['mimic_grid_size' => 10]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mimic_grid_size']);

        $created = $this->actingAs($organizer)
            ->postJson('/api/games', $this->mimicPayload($group, ['mimic_clue_seconds' => null]))
            ->assertCreated()
            ->assertJsonPath('data.room.mode', 'mimic')
            ->assertJsonPath('data.room.mimic_grid_size', 16)
            ->assertJsonPath('data.room.mimic_clue_seconds', null);

        $this->actingAs($organizer)
            ->getJson('/api/games?language=en&modes[]=mimic')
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
            ->mimic()
            ->organizedBy($organizer)
            ->on($group)
            ->startingAt(now()->addMinutes(5))
            ->create(['mimic_grid_size' => 9]);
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
            ->assertJsonPath('data.mode', 'mimic')
            ->assertJsonPath('data.mimic.round.status', GameMimicRoundStatus::GivingClues->value);

        $round = $play->fresh()->currentMimicRound();
        $mimic = $byId->get($round->mimic_id);
        $insiders = collect($players)->reject(fn (User $u): bool => $u->id === $mimic->id)->values();

        // Mimic and room broadcast MUST NOT see secret_word_index or secret_word.
        $this->actingAs($mimic)->getJson("/api/games/{$game->id}/play")
            ->assertOk()
            ->assertJsonPath('data.mimic.my_role', 'mimic')
            ->assertJsonPath('data.mimic.round.secret_word_index', null)
            ->assertJsonPath('data.mimic.round.secret_word', null);

        $roomState = GamePlayResource::forRoom($play->fresh());
        $this->assertNull($roomState['mimic']['round']['secret_word_index']);
        $this->assertNull($roomState['mimic']['round']['mimic_id']);

        // Insider sees secret word.
        $this->actingAs($insiders[0])->getJson("/api/games/{$game->id}/play")
            ->assertOk()
            ->assertJsonPath('data.mimic.my_role', 'insider')
            ->assertJsonPath('data.mimic.round.secret_word_index', $round->secret_word_index)
            ->assertJsonPath('data.mimic.round.mimic_id', null);

        // Give clues.
        foreach (range(1, 3) as $i) {
            $speaker = $byId->get($round->fresh()->currentSpeakerId());
            $this->actingAs($speaker)->postJson("/api/games/{$game->id}/play/mimic/clue", ['text' => "clue{$i}"])->assertOk();
        }

        // Vote out mimic.
        $this->actingAs($insiders[0])->postJson("/api/games/{$game->id}/play/mimic/vote", ['accused_id' => $mimic->id])->assertOk();
        $this->actingAs($insiders[1])->postJson("/api/games/{$game->id}/play/mimic/vote", ['accused_id' => $mimic->id])->assertOk();
        $this->actingAs($mimic)->postJson("/api/games/{$game->id}/play/mimic/vote", ['accused_id' => $insiders[0]->id])
            ->assertOk()
            ->assertJsonPath('data.mimic.round.status', GameMimicRoundStatus::Guessing->value);

        // Mimic guesses correct word index.
        $this->actingAs($mimic)->postJson("/api/games/{$game->id}/play/mimic/guess", [
            'word_index' => $round->secret_word_index,
        ])->assertOk()
            ->assertJsonPath('data.mimic.round.status', GameMimicRoundStatus::Revealing->value)
            ->assertJsonPath('data.mimic.round.outcome', 'mimic_guessed');

        // End game and check guest results.
        $this->actingAs($organizer)->postJson("/api/games/{$game->id}/play/end")->assertOk();
        $this->post('/logout');
        $this->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.play.results.mode', 'mimic')
            ->assertJsonCount(1, 'data.play.results.mimic_rounds');
    }
}
