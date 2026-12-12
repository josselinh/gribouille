<?php

namespace Tests\Feature\Policies;

use App\Enums\GamePlayStatus;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GamePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_public_game_is_visible_to_everyone_and_a_private_one_to_its_organizer_and_its_share_list(): void
    {
        $game = Game::factory()->private()->create();
        $player = User::factory()->create();
        $game->players()->attach($player);
        $viewer = User::factory()->create();
        $game->viewers()->attach($viewer);

        $this->assertTrue($game->organizer->can('view', $game));
        $this->assertFalse($player->can('view', $game));
        $this->assertTrue($viewer->can('view', $game));
        $this->assertFalse(User::factory()->create()->can('view', $game));
        $this->assertFalse(Gate::forUser(null)->allows('view', $game));
        $this->assertTrue(Gate::forUser(null)->allows('view', Game::factory()->create()));
    }

    public function test_seeing_the_groups_is_not_needed_to_see_the_game(): void
    {
        $game = Game::factory()->on(WordGroup::factory()->private()->create())->create();

        $this->assertTrue(User::factory()->create()->can('view', $game));
    }

    public function test_registering_requires_an_open_game_with_seats_left_the_user_is_not_registered_for(): void
    {
        $user = User::factory()->create();
        $fullGame = Game::factory()->withCapacity(2)->create();
        $fullGame->players()->attach(User::factory()->create());

        $this->assertTrue($user->can('register', Game::factory()->create()));
        $this->assertTrue($user->can('register', Game::factory()->ongoing()->create()));
        $this->assertFalse($user->can('register', $fullGame));
        $this->assertFalse($user->can('register', Game::factory()->past()->create()));
        $this->assertFalse($user->can('register', Game::factory()->cancelled()->create()));
        $game = Game::factory()->create();
        $this->assertFalse($game->organizer->can('register', $game));
    }

    public function test_only_players_other_than_the_organizer_unregister(): void
    {
        $player = User::factory()->create();
        $game = Game::factory()->create();
        $game->players()->attach($player);

        $this->assertTrue($player->can('unregister', $game));
        $this->assertFalse($game->organizer->can('unregister', $game));
        $this->assertFalse(User::factory()->create()->can('unregister', $game));
        $this->assertTrue($game->organizer->can('updateRegistration', $game));
    }

    public function test_the_players_of_a_game_played_on_gribouille_play_in_its_room_unless_it_is_cancelled(): void
    {
        $game = Game::factory()->onGribouille()->create();
        $game->players()->attach($player = User::factory()->create());
        $cancelled = Game::factory()->onGribouille()->cancelled()->create();
        $skribbl = Game::factory()->create();

        $this->assertTrue($player->can('play', $game));
        $this->assertTrue($game->organizer->can('play', $game));
        $this->assertFalse(User::factory()->create()->can('play', $game));
        $this->assertFalse($cancelled->organizer->can('play', $cancelled));
        $this->assertFalse($skribbl->organizer->can('play', $skribbl));
    }

    public function test_whoever_sees_a_game_played_on_gribouille_watches_its_room_unless_excluded_from_it(): void
    {
        $game = Game::factory()->onGribouille()->create();
        $play = GamePlay::factory()->for($game)->create();
        $game->players()->attach($player = User::factory()->create());
        $excludedPlayer = User::factory()->create();
        $play->participants()->attach($excludedPlayer, ['turn_order' => 1, 'excluded_at' => now()]);
        $excludedSpectator = User::factory()->create();
        $play->spectators()->attach($excludedSpectator, ['excluded_at' => now()]);
        $game->players()->attach($excludedSpectator);
        $hidden = Game::factory()->onGribouille()->private()->create();
        $cancelled = Game::factory()->onGribouille()->cancelled()->create();
        $skribbl = Game::factory()->create();

        $this->assertTrue(User::factory()->create()->can('watch', $game));
        $this->assertTrue($player->can('watch', $game));
        $this->assertFalse($excludedPlayer->can('watch', $game));
        $this->assertFalse($excludedSpectator->can('watch', $game));
        $this->assertTrue($excludedSpectator->can('play', $game));
        $this->assertFalse(User::factory()->create()->can('watch', $hidden));
        $this->assertFalse($cancelled->organizer->can('watch', $cancelled));
        $this->assertFalse($skribbl->organizer->can('watch', $skribbl));
    }

    public function test_guests_see_the_play_of_a_public_game_only_once_it_is_over(): void
    {
        $over = GamePlay::factory()->create(['status' => GamePlayStatus::Ended])->game;
        $open = GamePlay::factory()->create()->game;
        $private = GamePlay::factory()->for(Game::factory()->onGribouille()->private())->create(['status' => GamePlayStatus::Ended])->game;

        $this->assertTrue(Gate::forUser(null)->allows('viewPlay', $over));
        $this->assertFalse(Gate::forUser(null)->allows('viewPlay', $open));
        $this->assertFalse(Gate::forUser(null)->allows('viewPlay', $private));
    }

    public function test_the_organizer_publishes_the_link_from_the_planning_until_the_end(): void
    {
        $later = Game::factory()->startingAt(now()->addWeek())->create();
        $ongoing = Game::factory()->ongoing()->create();
        $ongoing->players()->attach($player = User::factory()->create());
        $past = Game::factory()->past()->create();
        $cancelled = Game::factory()->cancelled()->create();

        $this->assertTrue($later->organizer->can('publishLink', $later));
        $this->assertTrue($ongoing->organizer->can('publishLink', $ongoing));
        $this->assertFalse($player->can('publishLink', $ongoing));
        $this->assertFalse($past->organizer->can('publishLink', $past));
        $this->assertFalse($cancelled->organizer->can('publishLink', $cancelled));
    }

    #[TestWith(['cancel'])]
    #[TestWith(['update'])]
    #[TestWith(['reschedule'])]
    public function test_only_the_organizer_cancels_edits_or_reschedules_a_game_still_to_be_played(string $ability): void
    {
        $wordGroup = WordGroup::factory()->public()->create();
        $game = Game::factory()->on($wordGroup)->organizedBy(User::factory()->create())->create();
        $past = Game::factory()->past()->create();
        $cancelled = Game::factory()->cancelled()->create();

        $this->assertTrue($game->organizer->can($ability, $game));
        $this->assertFalse($wordGroup->creator->can($ability, $game));
        $this->assertFalse(User::factory()->create()->can($ability, $game));
        $this->assertFalse($past->organizer->can($ability, $past));
        $this->assertFalse($cancelled->organizer->can($ability, $cancelled));
    }

    public function test_a_game_started_is_still_edited_but_no_longer_rescheduled(): void
    {
        $ongoing = Game::factory()->ongoing()->create();

        $this->assertTrue($ongoing->organizer->can('update', $ongoing));
        $this->assertFalse($ongoing->organizer->can('reschedule', $ongoing));
    }

    public function test_only_the_organizer_deletes_a_game_in_any_state(): void
    {
        $organizer = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->create();
        $past = Game::factory()->on($wordGroup)->organizedBy($organizer)->past()->create();

        $this->assertTrue($organizer->can('delete', $past));
        $this->assertFalse($wordGroup->creator->can('delete', $past));
        $this->assertTrue($organizer->can('delete', Game::factory()->on($wordGroup)->organizedBy($organizer)->create()));
        $this->assertTrue($organizer->can('delete', Game::factory()->on($wordGroup)->organizedBy($organizer)->cancelled()->create()));
        $this->assertTrue($organizer->can('delete', Game::factory()->on($wordGroup)->organizedBy($organizer)->ongoing()->create()));
    }
}
