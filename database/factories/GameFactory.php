<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * A game to come on a public group, organized by the group's creator unless another organizer is given, who is
 * registered for it. `on()` plays it on another group or collection, in its language.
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
            'word_group_id' => WordGroup::factory()->public(),
            'group_collection_id' => null,
            'organizer_id' => fn (array $attributes): string => $attributes['group_collection_id'] !== null
                ? GroupCollection::query()->findOrFail($attributes['group_collection_id'])->created_by
                : WordGroup::query()->findOrFail($attributes['word_group_id'])->created_by,
            'language' => fn (array $attributes): string => ($attributes['group_collection_id'] !== null
                ? GroupCollection::query()->findOrFail($attributes['group_collection_id'])
                : WordGroup::query()->findOrFail($attributes['word_group_id']))->language->value,
            'scheduled_at' => $scheduledAt,
            'ends_at' => fn (array $attributes) => $attributes['scheduled_at']->copy()->addHour(),
            'timezone' => 'Europe/Paris',
            'capacity' => 8,
            'description' => null,
        ];
    }

    /**
     * Registers the organizer, as planning a game does.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Game $game): void {
            $game->players()->syncWithoutDetaching([$game->organizer_id]);
        });
    }

    /**
     * Played on this group or collection.
     */
    public function on(WordGroup|GroupCollection $resource): static
    {
        return $this->state(fn (array $attributes) => $resource instanceof WordGroup
            ? ['word_group_id' => $resource->getKey(), 'group_collection_id' => null]
            : ['word_group_id' => null, 'group_collection_id' => $resource->getKey()]);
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
     * Over since yesterday.
     */
    public function past(): static
    {
        return $this->startingAt(now()->subDay());
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'cancelled_at' => now(),
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'suspended_at' => now(),
        ]);
    }

    public function withCapacity(int $capacity): static
    {
        return $this->state(fn (array $attributes) => [
            'capacity' => $capacity,
        ]);
    }
}
