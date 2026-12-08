<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\Style;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplyStyleTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_every_style_with_its_number_of_users_without_changing_anything(): void
    {
        $soberUser = User::factory()->create(['style' => Style::Sober]);
        User::factory()->count(2)->create(['style' => Style::Spring]);

        $this->artisan('app:apply-style')
            ->expectsTable(['Style', 'Users'], [
                ['sober', 1],
                ['colorful', 0],
                ['christmas', 0],
                ['spring', 2],
                ['summer', 0],
                ['autumn', 0],
            ])
            ->assertSuccessful();

        $this->assertSame(Style::Sober, $soberUser->fresh()->style);
    }

    public function test_gives_the_style_to_every_user_once_confirmed(): void
    {
        $soberUser = User::factory()->create(['style' => Style::Sober]);
        $springUser = User::factory()->create(['style' => Style::Spring]);
        $colorfulUser = User::factory()->create(['style' => Style::Colorful]);

        $this->artisan('app:apply-style', ['style' => 'colorful'])
            ->expectsConfirmation('Give the style colorful to the 2 users who have another one?', 'yes')
            ->expectsOutput('The style colorful was given to 2 users.')
            ->assertSuccessful();

        $this->assertSame(Style::Colorful, $soberUser->fresh()->style);
        $this->assertSame(Style::Colorful, $springUser->fresh()->style);
        $this->assertSame(Style::Colorful, $colorfulUser->fresh()->style);
    }

    public function test_changes_nothing_when_the_confirmation_is_refused(): void
    {
        $soberUser = User::factory()->create(['style' => Style::Sober]);

        $this->artisan('app:apply-style', ['style' => 'spring'])
            ->expectsConfirmation('Give the style spring to the 1 user who has another one?', 'no')
            ->expectsOutput('Nothing was changed.')
            ->assertSuccessful();

        $this->assertSame(Style::Sober, $soberUser->fresh()->style);
    }

    public function test_applies_without_confirmation_when_forced(): void
    {
        $soberUser = User::factory()->create(['style' => Style::Sober]);

        $this->artisan('app:apply-style', ['style' => 'spring', '--force' => true])
            ->expectsOutput('The style spring was given to 1 user.')
            ->assertSuccessful();

        $this->assertSame(Style::Spring, $soberUser->fresh()->style);
    }

    public function test_rejects_an_unknown_style(): void
    {
        $soberUser = User::factory()->create(['style' => Style::Sober]);

        $this->artisan('app:apply-style', ['style' => 'halloween', '--force' => true])
            ->expectsOutput('Unknown style “halloween”. Possible styles: sober, colorful, christmas, spring, summer, autumn.')
            ->assertFailed();

        $this->assertSame(Style::Sober, $soberUser->fresh()->style);
    }

    public function test_tells_when_every_user_already_has_the_style(): void
    {
        User::factory()->create(['style' => Style::Spring]);

        $this->artisan('app:apply-style', ['style' => 'spring'])
            ->expectsOutput('Every user already has the style spring.')
            ->assertSuccessful();
    }
}
