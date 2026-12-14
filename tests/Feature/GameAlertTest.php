<?php

namespace Tests\Feature;

use App\Enums\GameDrawers;
use App\Enums\GameLength;
use App\Enums\GameLocation;
use App\Enums\GameSize;
use App\Enums\GameTimeSlot;
use App\Enums\Locale;
use App\Enums\Visibility;
use App\Enums\WordGroupsMatch;
use App\Models\GameAlert;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_unverified_users_cannot_access_game_alerts(): void
    {
        $this->getJson('/api/game-alerts')->assertUnauthorized();

        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)->getJson('/api/game-alerts')->assertForbidden();
        $this->actingAs($unverified)->postJson('/api/game-alerts', [])->assertForbidden();
    }

    public function test_user_can_create_and_list_alerts_with_filters_or_without_filters(): void
    {
        $user = User::factory()->create();
        $publicGroup = WordGroup::factory()->create(['language' => Locale::Fr, 'visibility' => Visibility::Public]);
        $privateOtherGroup = WordGroup::factory()->create(['language' => Locale::Fr, 'visibility' => Visibility::Private]);

        $this->actingAs($user)
            ->postJson('/api/game-alerts', [
                'language' => Locale::Fr->value,
                'name' => 'Noël en soirée',
                'q' => 'Noël',
                'word_groups' => [$publicGroup->id, $privateOtherGroup->id],
                'word_groups_match' => WordGroupsMatch::All->value,
                'starts_from' => '2026-12-20T00:00:00Z',
                'starts_before' => '2026-12-26T00:00:00Z',
                'time_slots' => [GameTimeSlot::Evening->value],
                'weekdays' => [5, 6],
                'timezone' => 'Europe/Paris',
                'utc_offset' => 60,
                'sizes' => [GameSize::Medium->value],
                'lengths' => [GameLength::Short->value],
                'locations' => [GameLocation::Gribouille->value],
                'drawers' => GameDrawers::Organizer->value,
                'organizer' => 'Alice',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Noël en soirée')
            ->assertJsonPath('data.language', 'fr')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.filters.q', 'Noël')
            ->assertJsonPath('data.word_groups_details.0.id', $publicGroup->id)
            ->assertJsonCount(1, 'data.word_groups_details');

        $this->actingAs($user)
            ->postJson('/api/game-alerts', [
                'language' => Locale::En->value,
                'timezone' => 'UTC',
                'utc_offset' => 0,
            ])
            ->assertCreated()
            ->assertJsonPath('data.filters', []);

        GameAlert::factory()->create(); // Owned by another user.

        $this->actingAs($user)
            ->getJson('/api/game-alerts')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_creating_alert_rejects_past_games_and_enforces_limit(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/game-alerts', [
                'language' => Locale::En->value,
                'status' => 'past',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->actingAs($user)
            ->postJson('/api/game-alerts', [
                'language' => Locale::En->value,
                'starts_before' => now()->subDay()->toIso8601String(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['starts_before']);

        GameAlert::factory()->count(GameAlert::MAX_PER_USER)->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson('/api/game-alerts', [
                'language' => Locale::En->value,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['limit']);
    }

    public function test_user_can_update_and_delete_only_their_own_alerts(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $alert = GameAlert::factory()->create(['user_id' => $user->id]);
        $otherAlert = GameAlert::factory()->create(['user_id' => $other->id]);

        $this->actingAs($user)
            ->patchJson("/api/game-alerts/{$alert->id}", [
                'name' => 'Updated',
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated')
            ->assertJsonPath('data.is_active', false);

        $this->actingAs($user)
            ->patchJson("/api/game-alerts/{$otherAlert->id}", ['is_active' => false])
            ->assertForbidden();

        $this->actingAs($user)
            ->deleteJson("/api/game-alerts/{$otherAlert->id}")
            ->assertForbidden();

        $this->actingAs($user)
            ->deleteJson("/api/game-alerts/{$alert->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('game_alerts', ['id' => $alert->id]);
    }
}
