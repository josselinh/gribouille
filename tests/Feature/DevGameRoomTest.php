<?php

namespace Tests\Feature;

use App\Enums\GameMode;
use App\Enums\GamePlayStatus;
use App\Enums\GameTeam;
use App\Enums\Locale;
use App\Http\Controllers\DevLoginController;
use App\Models\Game;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class DevGameRoomTest extends TestCase
{
    use RefreshDatabase;

    public function test_dev_room_command_fails_outside_local_environment(): void
    {
        $this->artisan('games:dev-room', ['mode' => 'intercept'])
            ->assertFailed();
    }

    public function test_dev_room_command_validates_mode_and_player_count(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');

        $this->artisan('games:dev-room', ['mode' => 'unknown'])
            ->assertFailed();

        $this->artisan('games:dev-room', ['mode' => 'intercept', '--players' => 2])
            ->assertFailed();
    }

    public function test_dev_room_creates_open_intercept_lobby_and_prints_login_links(): void
    {
        Event::fake();
        $this->app->detectEnvironment(fn (): string => 'local');
        [$users, $group] = $this->seedLocalUsersAndWords(4);

        $this->artisan('games:dev-room', ['mode' => 'intercept'])
            ->expectsOutputToContain('/dev/login/'.$users[0]->email.'?redirect=/games/')
            ->expectsOutputToContain('/dev/login/'.$users[3]->email.'?redirect=/games/')
            ->assertSuccessful();

        $game = Game::query()->first();
        $this->assertNotNull($game);
        $this->assertSame(GameMode::Intercept, $game->mode);
        $this->assertSame(Locale::En, $game->language);
        $this->assertCount(4, $game->players);
        $this->assertTrue($game->wordGroups->contains($group));
        $this->assertSame(GamePlayStatus::Lobby, $game->play->status);
    }

    public function test_dev_room_launch_starts_spygrid_with_split_teams(): void
    {
        Event::fake();
        $this->app->detectEnvironment(fn (): string => 'local');
        $this->seedLocalUsersAndWords(4, 25);

        $this->artisan('games:dev-room', ['mode' => 'spygrid', '--launch' => true])
            ->assertSuccessful();

        $game = Game::query()->firstOrFail();
        $play = $game->play->fresh();
        $this->assertSame(GameMode::Spygrid, $game->mode);
        $this->assertSame(GamePlayStatus::Playing, $play->status);

        $teamACount = $play->participants()->wherePivot('team', GameTeam::A->value)->count();
        $teamBCount = $play->participants()->wherePivot('team', GameTeam::B->value)->count();
        $this->assertSame(2, $teamACount);
        $this->assertSame(2, $teamBCount);
    }

    public function test_dev_login_controller_aborts_outside_local_environment(): void
    {
        $user = User::factory()->create(['email' => 'player@example.com']);
        $request = Request::create('/dev/login/'.$user->email, 'GET');
        $request->setLaravelSession($this->app['session.store']);

        $this->expectException(NotFoundHttpException::class);

        $this->app->make(DevLoginController::class)($request, $user->email);
    }

    public function test_dev_login_controller_logs_user_in_and_sanitizes_redirect_in_local(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        $user = User::factory()->create(['email' => 'player@example.com']);

        $controller = $this->app->make(DevLoginController::class);

        $validRequest = Request::create('/dev/login/'.$user->email.'?redirect=/games/123/play', 'GET');
        $validRequest->setLaravelSession($this->app['session.store']);
        $validResponse = $controller($validRequest, $user->email);

        $this->assertTrue(Auth::guard('web')->check());
        $this->assertSame($user->id, Auth::guard('web')->id());
        $this->assertSame(url('/games/123/play'), $validResponse->getTargetUrl());

        foreach (['https://evil.example/phish', '//evil.example/phish'] as $unsafe) {
            $unsafeRequest = Request::create('/dev/login/'.$user->email.'?redirect='.urlencode($unsafe), 'GET');
            $unsafeRequest->setLaravelSession($this->app['session.store']);
            $unsafeResponse = $controller($unsafeRequest, $user->email);

            $this->assertSame(url('/'), $unsafeResponse->getTargetUrl());
        }
    }

    /**
     * @return array{list<User>, WordGroup}
     */
    private function seedLocalUsersAndWords(int $userCount, int $wordCount = 10): array
    {
        $emails = ['test@example.com', 'emma@example.com', 'oliver@example.com', 'sophia@example.com'];
        $users = [];
        for ($i = 0; $i < $userCount; $i++) {
            $users[] = User::factory()->create([
                'email' => $emails[$i],
                'email_verified_at' => now(),
            ]);
        }

        $group = WordGroup::factory()->public()->createdBy($users[0])->create(['language' => Locale::En]);
        for ($i = 1; $i <= $wordCount; $i++) {
            Word::factory()->for($group)->create(['name' => "devword{$i}"]);
        }

        return [$users, $group];
    }
}
