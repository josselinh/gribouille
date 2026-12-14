<?php

namespace Database\Factories;

use App\Enums\Locale;
use App\Models\GameAlert;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GameAlert>
 */
class GameAlertFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'language' => Locale::En,
            'name' => null,
            'filters' => [],
            'timezone' => 'UTC',
            'utc_offset' => 0,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
