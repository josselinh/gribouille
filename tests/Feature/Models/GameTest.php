<?php

namespace Tests\Feature\Models;

use App\Enums\Visibility;
use App\Models\Game;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameTest extends TestCase
{
    use RefreshDatabase;

    public function test_making_the_item_private_and_closed_suspends_its_games_until_it_is_shareable_again(): void
    {
        $wordGroup = WordGroup::factory()->public()->closedToContributions()->create();
        $game = Game::factory()->on($wordGroup)->create();
        $past = Game::factory()->on($wordGroup)->past()->create();

        $wordGroup->update(['visibility' => Visibility::Private]);
        $this->assertSame('suspended', $game->fresh()->status()->value);
        $this->assertNull($past->fresh()->suspended_at);

        $wordGroup->update(['accepts_contributions' => true]);
        $this->assertSame('upcoming', $game->fresh()->status()->value);
    }

    public function test_an_organizer_losing_access_to_the_item_suspends_their_games_until_they_get_it_back(): void
    {
        $organizer = User::factory()->create();
        $groupCollection = GroupCollection::factory()->private()->openToContributions()->create();
        $accessRequest = $groupCollection->requestAccess($organizer);
        $groupCollection->acceptAccessRequest($accessRequest);
        $game = Game::factory()->on($groupCollection)->organizedBy($organizer)->create();
        $otherGame = Game::factory()->on($groupCollection)->create();

        $groupCollection->leave($organizer);
        $this->assertTrue($game->fresh()->isSuspended());
        $this->assertFalse($otherGame->fresh()->isSuspended());

        $groupCollection->acceptAccessRequest($groupCollection->requestAccess($organizer));
        $this->assertFalse($game->fresh()->isSuspended());
    }

    public function test_deleting_the_item_or_the_organizer_deletes_the_games(): void
    {
        $organizer = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->create();
        $gameOfGroup = Game::factory()->on($wordGroup)->create();
        $gameOfOrganizer = Game::factory()->organizedBy($organizer)->create();

        $wordGroup->delete();
        $organizer->delete();

        $this->assertModelMissing($gameOfGroup);
        $this->assertModelMissing($gameOfOrganizer);
    }
}
