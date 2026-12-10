<?php

namespace Database\Factories;

use App\Models\GameDrawingReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A report left without its game, turn and accounts, as one whose play was deleted; the room makes the others
 * (`GamePlay::report()`).
 *
 * @extends Factory<GameDrawingReport>
 */
class GameDrawingReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'word' => fake()->word(),
            'drawing_path' => GameDrawingReport::FOLDER.'/'.fake()->uuid().'.webp',
        ];
    }
}
