<?php

namespace Tests\Feature\Database\Seeders;

use App\Enums\AppNotificationType;
use App\Enums\Locale;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_lists_in_every_content_language_that_respect_the_rules_of_the_domain(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (Locale::cases() as $language) {
            $this->assertTrue(WordGroup::query()->inLanguage($language)->exists(), "No group in {$language->value}.");
            $this->assertTrue(GroupCollection::query()->inLanguage($language)->exists(), "No collection in {$language->value}.");
        }
        foreach (GroupCollection::query()->with('wordGroups')->get() as $groupCollection) {
            foreach ($groupCollection->wordGroups as $wordGroup) {
                $this->assertSame($groupCollection->language, $wordGroup->language, "{$wordGroup->name} is in another language than {$groupCollection->name}.");
            }
        }
        foreach (Word::query()->pluck('name') as $name) {
            $this->assertLessThanOrEqual(Word::NAME_MAX_LENGTH, mb_strlen($name), $name);
            $this->assertStringNotContainsString(',', $name);
        }
    }

    public function test_gives_the_demo_account_a_notification_of_every_type(): void
    {
        $this->seed(DatabaseSeeder::class);

        $types = User::query()->where('email', 'test@example.com')->firstOrFail()
            ->notifications()->pluck('type')->unique()->sort()->values()->all();

        $expectedTypes = collect(AppNotificationType::cases())->map(fn (AppNotificationType $type): string => $type->value)->sort()->values()->all();
        $this->assertSame($expectedTypes, $types);
    }

    public function test_seeding_again_replaces_the_seeded_data(): void
    {
        $this->seed(DatabaseSeeder::class);
        $counts = [User::query()->count(), WordGroup::query()->count(), GroupCollection::query()->count(), Word::query()->count()];

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($counts, [User::query()->count(), WordGroup::query()->count(), GroupCollection::query()->count(), Word::query()->count()]);
    }
}
