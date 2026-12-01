<?php

namespace App\Models\Builders;

use App\Enums\Visibility;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * @extends Builder<User>
 */
class UserBuilder extends Builder
{
    /**
     * Keeps the players (queried through `Game::players()`) who organize their game or can still see its group or
     * collection, as `HasVisibility::isVisibleTo()` decides: the others keep their registration, hidden until they see
     * the resource again.
     */
    public function seeingTheResourceOfTheirGame(): static
    {
        return $this->join('games as player_games', 'player_games.id', '=', 'game_registrations.game_id')
            ->where(fn (self $query) => $query
                ->whereColumn('player_games.organizer_id', $this->qualifyColumn('id'))
                ->orWhereExists(fn (QueryBuilder $query) => $this->resourceVisibleToPlayer($query, 'word_groups', 'word_group_members', 'word_group_id'))
                ->orWhereExists(fn (QueryBuilder $query) => $this->resourceVisibleToPlayer($query, 'group_collections', 'group_collection_members', 'group_collection_id')));
    }

    /**
     * The game's resource, from the given table, when it is public, created by the player, or shared with them while
     * open to contributions.
     */
    private function resourceVisibleToPlayer(QueryBuilder $query, string $table, string $membersTable, string $foreignKey): void
    {
        $userId = $this->qualifyColumn('id');

        $query->selectRaw('1')
            ->from($table)
            ->whereColumn("{$table}.id", "player_games.{$foreignKey}")
            ->where(fn (QueryBuilder $query) => $query
                ->where("{$table}.visibility", Visibility::Public->value)
                ->orWhereColumn("{$table}.created_by", $userId)
                ->orWhere(fn (QueryBuilder $query) => $query
                    ->where("{$table}.accepts_contributions", true)
                    ->whereExists(fn (QueryBuilder $query) => $query->selectRaw('1')
                        ->from($membersTable)
                        ->whereColumn("{$membersTable}.{$foreignKey}", "{$table}.id")
                        ->whereColumn("{$membersTable}.user_id", $userId))));
    }
}
