<?php

namespace Tests\Feature\Models;

use App\Models\Game;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
