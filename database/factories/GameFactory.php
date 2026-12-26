<?php

namespace Database\Factories;

use App\Enums\GameInterceptClueRevealMode;
use App\Enums\GameMode;
use App\Enums\Locale;
use App\Enums\Visibility;
use App\Models\Game;
use App\Models\User;
use App\Models\WordGroup;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * A public game to come, in English, played on Gribouille on a public group of its organizer, who is registered for it.
 * `on()` plays it on other groups, in their language; `private()` makes it private.
 *
 * @extends Factory<Game>
 */
class GameFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $scheduledAt = now()->addDays(fake()->numberBetween(1, 30))->startOfHour();

        return [
            'organizer_id' => User::factory(),
            'title' => fake()->words(3, true),
            'visibility' => Visibility::Public,
            'language' => Locale::En,
            'mode' => GameMode::Guessing,
            'scheduled_at' => $scheduledAt,
            'ends_at' => fn (array $attributes) => $attributes['scheduled_at']->copy()->addHour(),
            'timezone' => 'Europe/Paris',
            'capacity' => 8,
            'description' => null,
            'score_threshold' => Game::MAX_SCORE_THRESHOLD,
        ];
    }

    /**
     * Guessing mode on Gribouille (kept for readability across existing tests).
     */
    public function onGribouille(): static
    {
        return $this->state(fn (): array => [
            'mode' => GameMode::Guessing,
        ]);
    }

    /**
     * Played on Gribouille in Telephone mode.
     */
    public function telephone(): static
    {
        return $this->state(fn (): array => [
            'mode' => GameMode::Telephone,
        ]);
    }

    /**
     * Played on Gribouille in Impostor mode.
     */
    public function impostor(): static
    {
        return $this->state(fn (): array => [
            'mode' => GameMode::Impostor,
            'turn_seconds' => 20,
            'shows_word_group' => true,
        ]);
    }

    /**
     * Played on Gribouille in Intercept mode.
     */
    public function intercept(): static
    {
        return $this->state(fn (): array => [
            'mode' => GameMode::Intercept,
            'capacity' => 6,
            'intercept_rounds' => 3,
            'intercept_clues_count' => 3,
            'intercept_max_guesses' => 3,
            'intercept_clue_reveal_mode' => GameInterceptClueRevealMode::OneByOne,
            'intercept_guessers_per_team' => 1,
            'intercept_choosing_seconds' => 30,
            'intercept_writing_seconds' => 120,
            'intercept_comparing_seconds' => 60,
            'intercept_guessing_seconds' => 60,
        ]);
    }

    /**
     * Played on Gribouille in Chameleon mode.
     */
    public function chameleon(): static
    {
        return $this->state(fn (): array => [
            'mode' => GameMode::Chameleon,
            'capacity' => 6,
            'chameleon_grid_size' => 16,
            'chameleon_clue_laps' => 1,
            'chameleon_clue_seconds' => 45,
            'chameleon_voting_seconds' => 60,
            'chameleon_guessing_seconds' => 30,
        ]);
    }

    /**
     * Played on Gribouille in Codenames mode.
     */
    public function codenames(): static
    {
        return $this->state(fn (): array => [
            'mode' => GameMode::Codenames,
            'capacity' => 6,
            'codenames_grid_size' => 25,
            'codenames_clue_seconds' => 90,
            'codenames_guessing_seconds' => 120,
        ]);
    }

    /**
     * Registers the organizer, as planning a game does, and gives the game a public group of the organizer in its
     * language unless `on()` gave it groups.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Game $game): void {
            $game->players()->syncWithoutDetaching([$game->organizer_id => ['reminder' => Game::DEFAULT_REMINDER]]);
            if (! $game->wordGroups()->exists()) {
                $game->wordGroups()->attach(WordGroup::factory()->public()->create([
                    'created_by' => $game->organizer_id,
                    'language' => $game->language,
                ]));
            }
        });
    }

    /**
     * Played on these groups, in the language of the first one.
     */
    public function on(WordGroup ...$wordGroups): static
    {
        return $this->state(fn (array $attributes) => ['language' => $wordGroups[0]->language])
            ->hasAttached(collect($wordGroups), [], 'wordGroups');
    }

    public function private(): static
    {
        return $this->state(fn (array $attributes) => [
            'visibility' => Visibility::Private,
        ]);
    }

    public function organizedBy(User $user): static
    {
        return $this->state(fn (array $attributes) => [
            'organizer_id' => $user->getKey(),
        ]);
    }

    /**
     * Starting at the given time (now by default), for an hour.
     */
    public function startingAt(?DateTimeInterface $scheduledAt = null): static
    {
        $scheduledAt = Carbon::instance($scheduledAt ?? now())->utc();

        return $this->state(fn (array $attributes) => [
            'scheduled_at' => $scheduledAt,
            'ends_at' => $scheduledAt->copy()->addHour(),
        ]);
    }

    /**
     * Started half an hour ago, for an hour.
     */
    public function ongoing(): static
    {
        return $this->startingAt(now()->subMinutes(30));
    }

    /**
     * Ended by its organizer yesterday, at its estimated end.
     */
    public function past(): static
    {
        return $this->startingAt(now()->subDay())->state(fn (array $attributes) => [
            'ended_at' => $attributes['ends_at'],
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'cancelled_at' => now(),
        ]);
    }

    public function withCapacity(int $capacity): static
    {
        return $this->state(fn (array $attributes) => [
            'capacity' => $capacity,
        ]);
    }
}
