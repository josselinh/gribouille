<?php

namespace Tests\Feature\Models;

use App\Enums\Locale;
use App\Models\Game;
use App\Models\User;
use App\Models\WordGroup;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GameTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_a_group_keeps_the_game_without_it(): void
    {
        $kept = WordGroup::factory()->public()->create();
        $deleted = WordGroup::factory()->public()->create();
        $game = Game::factory()->on($kept, $deleted)->create();

        $deleted->delete();

        $this->assertSame([$kept->id], $game->wordGroups()->pluck('word_groups.id')->all());
        $this->assertSame('upcoming', $game->fresh()->status()->value);
    }

    public function test_deleting_the_organizer_deletes_their_games(): void
    {
        $organizer = User::factory()->create();
        $game = Game::factory()->organizedBy($organizer)->create();

        $organizer->delete();

        $this->assertModelMissing($game);
    }

    public function test_opening_the_share_link_does_not_register_the_user(): void
    {
        $game = Game::factory()->private()->create();
        $user = User::factory()->create();

        $game->grantAccessByLink($user);
        $game->grantAccessByLink($user);

        $this->assertTrue($game->isVisibleTo($user));
        $this->assertFalse($game->isPlayedBy($user));
        $this->assertSame(1, $game->viewers()->count());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function generatedTitleMoments(): array
    {
        return [
            'morning' => ['2027-01-15 08:00:00', '🌅 Morning: Animals'],
            'noon' => ['2027-01-15 12:30:00', '🍽️ Lunch break: Animals'],
            'afternoon' => ['2027-01-15 15:00:00', '☀️ Afternoon: Animals'],
            'evening' => ['2027-01-15 20:00:00', '🌆 Evening: Animals'],
            'night before midnight' => ['2027-01-15 23:30:00', '🌙 Late night: Animals'],
            'night after midnight' => ['2027-01-15 02:00:00', '🌙 Late night: Animals'],
        ];
    }

    #[DataProvider('generatedTitleMoments')]
    public function test_generated_title_prefixes_each_moment_of_the_day_with_its_emoji(string $localStart, string $expectedTitle): void
    {
        $wordGroup = WordGroup::factory()->make(['name' => 'Animals'])->forceFill(['words_count' => 1]);

        $title = Game::generatedTitle(
            Locale::En,
            CarbonImmutable::parse($localStart, 'Europe/Paris'),
            'Europe/Paris',
            collect([$wordGroup]),
        );

        $this->assertSame($expectedTitle, $title);
    }

    public function test_generated_title_with_emoji_stays_within_the_maximum_length(): void
    {
        $wordGroup = WordGroup::factory()->make(['name' => str_repeat('a', 75)])->forceFill(['words_count' => 1]);

        $title = Game::generatedTitle(
            Locale::En,
            CarbonImmutable::parse('2027-01-15 12:30:00', 'Europe/Paris'),
            'Europe/Paris',
            collect([$wordGroup]),
        );

        $this->assertSame('🍽️ Lunch break: '.str_repeat('a', 63).'…', $title);
        $this->assertSame(Game::TITLE_MAX_LENGTH, mb_strlen($title));
    }
}
