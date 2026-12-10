<?php

namespace Database\Factories;

use App\Enums\GamePlayStatus;
use App\Models\Game;
use App\Models\GamePlay;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The room, waiting for the play, of a game played on Gribouille, without words: rooms with words are opened with
 * `GamePlay::open()`.
 *
 * @extends Factory<GamePlay>
 */
class GamePlayFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'game_id' => Game::factory()->onGribouille()->ongoing(),
            'status' => GamePlayStatus::Lobby,
        ];
    }

    public function ended(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => GamePlayStatus::Ended,
            'started_at' => now()->subHour(),
            'ended_at' => now(),
        ]);
    }
}
