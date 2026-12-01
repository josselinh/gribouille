<?php

namespace App\Models\Builders;

use App\Enums\GamePeriod;
use App\Enums\GameSort;
use App\Enums\Locale;
use App\Enums\SearchScope;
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

    /**
     * Keeps the games of the Explorer's view among those the query already returns (what the user can see): the user's
     * own (organized or registered for) in every state; otherwise those neither cancelled nor suspended, of every user,
     * of the others, or played on the user's favorite items or on the items shared with them. A guest (null) has none
     * of their own: "all" and "others" keep every game, the other views none.
     */
    public function inSearchScope(SearchScope $scope, ?User $user): static
    {
        if ($scope === SearchScope::Mine) {
            return $user === null ? $this->whereRaw('1 = 0') : $this->where(fn (self $query) => $query
                ->organizedBy($user)
                ->orWhereHas('players', fn (Builder $query) => $query->whereKey($user->getKey())));
        }

        $this->neitherCancelledNorSuspended();

        return match (true) {
            $scope === SearchScope::All, $user === null && $scope === SearchScope::Others => $this,
            $user === null => $this->whereRaw('1 = 0'),
            $scope === SearchScope::Others => $this->where($this->qualifyColumn('organizer_id'), '!=', $user->getKey()),
            $scope === SearchScope::Favorites => $this->playedOnItems(fn (ItemBuilder $query) => $query->whereFavoritedBy($user)),
            $scope === SearchScope::Shared => $this->playedOnItems(fn (ItemBuilder $query) => $query->whereHas('members', fn (Builder $query) => $query->whereKey($user->getKey()))),
        };
    }

    /**
     * Keeps the games whose group or collection matches the constraint.
     *
     * @param  callable(ItemBuilder<WordGroup|GroupCollection>): mixed  $constraint
     */
    private function playedOnItems(callable $constraint): static
    {
        return $this->where(fn (self $query) => $query
            ->whereHas('wordGroup', $constraint)
            ->orWhereHas('groupCollection', $constraint));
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
     * Orders by date, by seats left (which requires `withPlayersCount()`) or by the date the game was planned, then by
     * date and id so that the order is stable.
     */
    public function orderByGameSort(GameSort $sort, SortDirection $direction): static
    {
        match ($sort) {
            GameSort::Seats => $this->orderByRaw("({$this->qualifyColumn('capacity')} - players_count) {$direction->value}"),
            GameSort::Planned => $this->orderBy($this->qualifyColumn('created_at'), $direction->value),
            GameSort::Date => null,
        };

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
