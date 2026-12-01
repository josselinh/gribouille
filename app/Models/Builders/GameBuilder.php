<?php

namespace App\Models\Builders;

use App\Enums\GamePeriod;
use App\Enums\GameScope;
use App\Enums\GameSort;
use App\Enums\Locale;
use App\Enums\SortDirection;
use App\Models\Game;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<Game>
 */
class GameBuilder extends Builder
{
    /**
     * Keeps the games the user can see (see `Game::isVisibleTo()`): those they organize, and those whose group or
     * collection they can see. Only the games of public items for a guest (null).
     */
    public function visibleTo(?User $user): static
    {
        return $this->where(fn (self $query) => $query
            ->when($user, fn (self $query, User $user) => $query->orWhere($this->qualifyColumn('organizer_id'), $user->getKey()))
            ->orWhereHas('wordGroup', fn (WordGroupBuilder $query) => $query->visibleTo($user))
            ->orWhereHas('groupCollection', fn (GroupCollectionBuilder $query) => $query->visibleTo($user)));
    }

    /**
     * Keeps the games played on this group or collection.
     */
    public function playedOn(WordGroup|GroupCollection $resource): static
    {
        return $this->where(
            $this->qualifyColumn($resource instanceof WordGroup ? 'word_group_id' : 'group_collection_id'),
            $resource->getKey(),
        );
    }

    /**
     * Keeps the games in this language; every language when null.
     */
    public function inLanguage(?Locale $language): static
    {
        return $this->when($language, fn (self $query, Locale $language) => $query->where($this->qualifyColumn('language'), $language->value));
    }

    /**
     * Keeps the games not over yet (ongoing included), or the past ones.
     */
    public function inPeriod(GamePeriod $period): static
    {
        return $this->where($this->qualifyColumn('ends_at'), $period === GamePeriod::Upcoming ? '>' : '<=', now());
    }

    /**
     * Keeps the games still to be played: neither cancelled nor over (suspended ones included).
     */
    public function active(): static
    {
        return $this->whereNull($this->qualifyColumn('cancelled_at'))->inPeriod(GamePeriod::Upcoming);
    }

    /**
     * Keeps the games neither cancelled nor suspended.
     */
    public function neitherCancelledNorSuspended(): static
    {
        return $this->whereNull($this->qualifyColumn('cancelled_at'))->whereNull($this->qualifyColumn('suspended_at'));
    }

    public function organizedBy(User $user): static
    {
        return $this->where($this->qualifyColumn('organizer_id'), $user->getKey());
    }

    public function whereRegistered(User $user): static
    {
        return $this->whereHas('players', fn (Builder $query) => $query->whereKey($user->getKey()));
    }

    /**
     * Keeps the games of the scope among those the query already returns (what the user can see): every game that is
     * neither cancelled nor suspended, or, whatever their state, those the user organizes or is registered for. A guest
     * (null) organizes and plays nothing.
     */
    public function inGameScope(GameScope $scope, ?User $user): static
    {
        return match (true) {
            $scope === GameScope::All => $this->neitherCancelledNorSuspended(),
            $user === null => $this->whereRaw('1 = 0'),
            $scope === GameScope::Organized => $this->organizedBy($user),
            $scope === GameScope::Registered => $this->whereRegistered($user),
        };
    }

    /**
     * Keeps the games whose group or collection has a name containing the search.
     */
    public function resourceNameContains(?string $search): static
    {
        $search = trim((string) $search);

        return $this->when($search !== '', fn (self $query) => $query->where(fn (self $query) => $query
            ->whereHas('wordGroup', fn (WordGroupBuilder $query) => $query->nameContains($search))
            ->orWhereHas('groupCollection', fn (GroupCollectionBuilder $query) => $query->nameContains($search))));
    }

    /**
     * Adds the number of seats taken (`players_count`): the players who can still see the resource, and the organizer.
     */
    public function withPlayersCount(): static
    {
        return $this->withCount(['players' => fn (UserBuilder $query) => $query->seeingTheResourceOfTheirGame()]);
    }

    /**
     * Adds whether the user is registered (`is_registered`); nothing for a guest.
     */
    public function withIsRegistered(?User $user): static
    {
        return $this->when($user, fn (self $query, User $user) => $query->withExists([
            'players as is_registered' => fn (Builder $query) => $query->whereKey($user->getKey()),
        ]));
    }

    /**
     * Orders by date or by seats left (which requires `withPlayersCount()`), then by date and id so that the order is
     * stable.
     */
    public function orderByGameSort(GameSort $sort, SortDirection $direction): static
    {
        if ($sort === GameSort::Seats) {
            $this->orderByRaw("({$this->qualifyColumn('capacity')} - players_count) {$direction->value}");
        }

        return $this->orderBy($this->qualifyColumn('scheduled_at'), $sort === GameSort::Date ? $direction->value : SortDirection::Asc->value)
            ->orderBy($this->qualifyColumn('id'));
    }

    /**
     * Keeps the games deleted with the user's account: those they organize, and those played on their groups and
     * collections.
     */
    public function deletedWith(User $user): static
    {
        return $this->where(fn (self $query) => $query
            ->where($this->qualifyColumn('organizer_id'), $user->getKey())
            ->orWhereHas('wordGroup', fn (WordGroupBuilder $query) => $query->createdBy($user))
            ->orWhereHas('groupCollection', fn (GroupCollectionBuilder $query) => $query->createdBy($user)));
    }

    /**
     * Keeps the games starting within the period, neither cancelled nor suspended.
     */
    public function startingBetween(DateTimeInterface $from, DateTimeInterface $to): static
    {
        return $this->neitherCancelledNorSuspended()
            ->where($this->qualifyColumn('scheduled_at'), '>', $from)
            ->where($this->qualifyColumn('scheduled_at'), '<=', $to);
    }
}
