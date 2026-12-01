<?php

namespace Tests\Feature\Policies;

use App\Models\Game;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GamePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_game_is_visible_to_whoever_sees_its_resource_and_to_its_organizer(): void
    {
        $organizer = User::factory()->create();
        $wordGroup = WordGroup::factory()->private()->openToContributions()->create();
        $wordGroup->members()->attach($organizer);
        $game = Game::factory()->on($wordGroup)->organizedBy($organizer)->create();
        $wordGroup->update(['accepts_contributions' => false]);

        $this->assertTrue($organizer->can('view', $game->fresh()));
        $this->assertTrue($wordGroup->creator->can('view', $game->fresh()));
        $this->assertFalse(User::factory()->create()->can('view', $game->fresh()));
        $this->assertFalse(Gate::forUser(null)->allows('view', $game->fresh()));
        $this->assertTrue(Gate::forUser(null)->allows('view', Game::factory()->create()));
    }

    public function test_anyone_who_sees_a_public_or_shareable_item_plans_games_on_it(): void
    {
        $user = User::factory()->create();
        $sharedGroup = WordGroup::factory()->private()->openToContributions()->create();
        $sharedGroup->members()->attach($user);

        $this->assertTrue($user->can('create', [Game::class, WordGroup::factory()->public()->closedToContributions()->create()]));
        $this->assertTrue($user->can('create', [Game::class, GroupCollection::factory()->public()->create()]));
        $this->assertTrue($user->can('create', [Game::class, $sharedGroup]));
        $this->assertFalse($user->can('create', [Game::class, WordGroup::factory()->private()->openToContributions()->create()]));
    }

    public function test_no_game_on_an_item_only_its_creator_sees(): void
    {
        $creator = User::factory()->create();
        $wordGroup = WordGroup::factory()->private()->closedToContributions()->createdBy($creator)->create();

        $response = Gate::forUser($creator)->inspect('create', [Game::class, $wordGroup]);

        $this->assertTrue($response->denied());
        $this->assertSame(__('games.not_allowed_on_private_item'), $response->message());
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
        $this->assertFalse($user->can('register', Game::factory()->suspended()->create()));
        $game = Game::factory()->create();
        $this->assertFalse($game->organizer->can('register', $game));
    }

    public function test_a_player_who_can_no_longer_see_the_resource_frees_their_seat(): void
    {
        $wordGroup = WordGroup::factory()->private()->openToContributions()->create();
        $formerMember = User::factory()->create();
        $wordGroup->members()->attach($formerMember);
        $game = Game::factory()->on($wordGroup)->withCapacity(2)->create();
        $game->players()->attach($formerMember);
        $newMember = User::factory()->create();
        $wordGroup->members()->attach($newMember);

        $this->assertFalse($newMember->can('register', $game->fresh()));
        $wordGroup->revokeAccess($formerMember);

        $this->assertTrue($newMember->can('register', $game->fresh()));
        $this->assertFalse($game->fresh()->isPlayedBy($formerMember));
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

    public function test_the_organizer_publishes_the_link_from_shortly_before_the_start_until_the_end(): void
    {
        $soon = Game::factory()->startingAt(now()->addMinutes(Game::LINK_OPENS_MINUTES_BEFORE - 1))->create();
        $later = Game::factory()->startingAt(now()->addMinutes(Game::LINK_OPENS_MINUTES_BEFORE + 1))->create();
        $ongoing = Game::factory()->ongoing()->create();
        $ongoing->players()->attach($player = User::factory()->create());

        $this->assertTrue($soon->organizer->can('publishLink', $soon));
        $this->assertTrue($ongoing->organizer->can('publishLink', $ongoing));
        $this->assertFalse($later->organizer->can('publishLink', $later));
        $this->assertFalse($player->can('publishLink', $ongoing));
        $past = Game::factory()->past()->create();
        $this->assertFalse($past->organizer->can('publishLink', $past));
    }

    #[TestWith(['cancel'])]
    #[TestWith(['reschedule'])]
    public function test_only_the_organizer_cancels_or_reschedules_a_game_still_to_be_played(string $ability): void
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

    public function test_only_the_organizer_deletes_a_game_in_any_state(): void
    {
        $organizer = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->create();
        $past = Game::factory()->on($wordGroup)->organizedBy($organizer)->past()->create();

        $this->assertTrue($organizer->can('delete', $past));
        $this->assertTrue($organizer->can('delete', Game::factory()->on($wordGroup)->organizedBy($organizer)->cancelled()->create()));
        $this->assertFalse($wordGroup->creator->can('delete', $past));
    }
}
