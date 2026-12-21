<?php

namespace Tests\Feature\Api\Admin;

use App\Enums\GameGuessingTurnEndReason;
use App\Enums\GameGuessingTurnStatus;
use App\Enums\GameLocation;
use App\Enums\GamePlayStatus;
use App\Enums\Role;
use App\Http\Controllers\Api\GameDrawingController;
use App\Models\Game;
use App\Models\GameDrawingReport;
use App\Models\GamePlay;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_regular_user_cannot_access_reports_while_moderator_can(): void
    {
        $user = User::factory()->create(['role' => Role::User]);
        $moderator = User::factory()->create(['role' => Role::Moderator]);

        $this->getJson('/api/admin/reports')->assertUnauthorized();
        $this->actingAs($user)->getJson('/api/admin/reports')->assertForbidden();
        $this->actingAs($moderator)->getJson('/api/admin/reports')->assertOk();
    }

    public function test_admin_can_list_and_filter_reports(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $pending = GameDrawingReport::factory()->create(['word' => 'apple', 'reviewed_at' => null]);
        $reviewed = GameDrawingReport::factory()->create(['word' => 'banana', 'reviewed_at' => now(), 'reviewed_by' => $admin->id]);

        $this->actingAs($admin)
            ->getJson('/api/admin/reports')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pending->id);

        $this->actingAs($admin)
            ->getJson('/api/admin/reports?status=reviewed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $reviewed->id);

        $this->actingAs($admin)
            ->getJson('/api/admin/reports?status=all&search=ban')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $reviewed->id);
    }

    public function test_admin_can_view_drawing_review_and_delete_report(): void
    {
        Storage::fake(GameDrawingReport::DISK);

        $admin = User::factory()->create(['role' => Role::Admin]);
        $path = GameDrawingReport::FOLDER.'/test-drawing.webp';
        Storage::disk(GameDrawingReport::DISK)->put($path, 'fake-webp-bytes');

        $report = GameDrawingReport::factory()->create(['drawing_path' => $path]);

        $this->actingAs($admin)
            ->get("/api/admin/reports/{$report->id}/drawing")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');

        $this->actingAs($admin)
            ->postJson("/api/admin/reports/{$report->id}/review", ['approved' => false])
            ->assertOk()
            ->assertJsonPath('data.is_approved', false)
            ->assertJsonPath('data.reviewer.id', $admin->id);

        $this->assertTrue($report->fresh()->isReviewed());
        $this->assertFalse($report->fresh()->is_approved);

        $this->actingAs($admin)
            ->deleteJson("/api/admin/reports/{$report->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('game_drawing_reports', ['id' => $report->id]);
        Storage::disk(GameDrawingReport::DISK)->assertMissing($path);
    }

    public function test_approving_reported_drawing_makes_it_visible_in_game_results(): void
    {
        Storage::fake(GameDrawingReport::DISK);

        $admin = User::factory()->create(['role' => Role::Admin]);
        $organizer = User::factory()->create();
        $game = Game::factory()->for($organizer, 'organizer')->past()->create([
            'location' => GameLocation::Gribouille,
        ]);
        $play = GamePlay::factory()->for($game)->create([
            'status' => GamePlayStatus::Ended,
            'started_at' => now()->subHours(2),
            'ended_at' => now()->subHour(),
        ]);
        $turn = $play->turns()->create([
            'number' => 1,
            'drawer_id' => $organizer->id,
            'word' => 'castle',
            'status' => GameGuessingTurnStatus::Ended,
            'end_reason' => GameGuessingTurnEndReason::Reported,
            'drawing_path' => null,
        ]);

        $reportPath = GameDrawingReport::FOLDER.'/reported-castle.webp';
        Storage::disk(GameDrawingReport::DISK)->put($reportPath, 'fake-webp-bytes');

        $report = GameDrawingReport::factory()->create([
            'game_id' => $game->id,
            'game_guessing_turn_id' => $turn->id,
            'drawer_id' => $organizer->id,
            'word' => 'castle',
            'drawing_path' => $reportPath,
        ]);

        // Before approval: hidden from gallery (results is null with no participants and empty gallery) and drawing endpoint returns 404.
        $this->actingAs($organizer)
            ->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.play.results', null);

        $this->actingAs($organizer)
            ->get("/api/games/{$game->id}/play/turns/{$turn->id}/drawing")
            ->assertNotFound();

        // Approve the report: drawing is copied to the turn and becomes visible.
        $this->actingAs($admin)
            ->postJson("/api/admin/reports/{$report->id}/review", ['approved' => true])
            ->assertOk()
            ->assertJsonPath('data.is_approved', true);

        $expectedDrawingPath = GameDrawingController::FOLDER."/{$game->id}/{$turn->id}.webp";
        $this->assertSame($expectedDrawingPath, $turn->fresh()->drawing_path);
        Storage::disk(GameDrawingController::DISK)->assertExists($expectedDrawingPath);

        $this->actingAs($organizer)
            ->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.play.results.gallery')
            ->assertJsonPath('data.play.results.gallery.0.id', $turn->id)
            ->assertJsonPath('data.play.results.gallery.0.has_drawing', true);

        $this->actingAs($organizer)
            ->get("/api/games/{$game->id}/play/turns/{$turn->id}/drawing")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');

        // Deleting the approved report from the queue leaves the drawing visible in the game results.
        $this->actingAs($admin)
            ->deleteJson("/api/admin/reports/{$report->id}")
            ->assertNoContent();

        $this->actingAs($organizer)
            ->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.play.results.gallery');

        $this->actingAs($organizer)
            ->get("/api/games/{$game->id}/play/turns/{$turn->id}/drawing")
            ->assertOk();
    }
}
