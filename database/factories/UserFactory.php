<?php

namespace Database\Factories;

use App\Enums\EmailNotification;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the user turned off every optional email (they are all on by default).
     */
    public function wantsNoEmails(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_notifications' => array_fill_keys(EmailNotification::values(), false),
        ]);
    }

    /**
     * Indicate that the user signed up with their Google account and has no password.
     */
    public function signedUpWithGoogle(): static
    {
        return $this->state(fn (array $attributes) => [
            'password' => null,
            'google_id' => fake()->unique()->numerify('google-#########'),
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
