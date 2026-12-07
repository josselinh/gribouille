<?php

namespace App\Models\Builders;

use App\Enums\GameInvolvement;
use App\Enums\GamePeriod;
use App\Enums\GameStatus;
use App\Enums\Locale;
use App\Enums\Visibility;
use App\Models\Builders\Concerns\SearchesByName;
use App\Models\Game;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<Game>
 */
class GameBuilder extends Builder
{
    use SearchesByName;

    /**
     * The title of a game is searched as the name of the other items.
     */
    protected function searchedNameColumn(): string
    {
        return 'title';
    }

    /**
     * Keeps the games whose words come from this group, if any and the user can see it: a hidden group lists no game.
     */
    public function usingWordGroup(?string $wordGroupId, ?User $user): static
    {
        return $this->when($wordGroupId, fn (self $query, string $id) => $query->whereHas(
            'wordGroups',
            fn (ItemBuilder $query) => $query->whereKey($id)->visibleTo($user),
        ));
    }

    /**
     * Keeps the games whose words come from a group of this collection, if any, both seen by the user: a hidden
     * collection lists no game.
     */
    public function usingGroupCollection(?string $groupCollectionId, ?User $user): static
    {
        return $this->when($groupCollectionId, fn (self $query, string $id) => $query->whereHas(
            'wordGroups',
            fn (ItemBuilder $query) => $query->visibleTo($user)->whereHas(
                'groupCollections',
                fn (ItemBuilder $query) => $query->whereKey($id)->visibleTo($user),
            ),
        ));
    }

    /**
     * Keeps the games the user can see (see `Game::isVisibleTo()`): the public ones, and the private ones they organize,
     * play or opened the share link of. Only the public games for a guest (null).
     */
    public function visibleTo(?User $user): static
    {
        return $this->where(fn (self $query) => $query
            ->where($this->qualifyColumn('visibility'), Visibility::Public->value)
            ->when($user, fn (self $query, User $user) => $query
                ->orWhere($this->qualifyColumn('organizer_id'), $user->getKey())
                ->orWhereHas('players', fn (Builder $query) => $query->whereKey($user->getKey()))
                ->orWhereHas('viewers', fn (Builder $query) => $query->whereKey($user->getKey()))));
    }

    /**
     * Keeps the games in this language (that of the version of the site); every language when null.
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
     * Keeps the games still to be played: neither cancelled nor over.
     */
    public function active(): static
    {
        return $this->whereNull($this->qualifyColumn('cancelled_at'))->inPeriod(GamePeriod::Upcoming);
    }

    public function notCancelled(): static
    {
        return $this->whereNull($this->qualifyColumn('cancelled_at'));
    }

    public function organizedBy(User $user): static
    {
        return $this->where($this->qualifyColumn('organizer_id'), $user->getKey());
    }

    /**
     * Keeps the games in one of these states, as `Game::status()` decides.
     *
     * @param  list<GameStatus>  $statuses
     */
    public function withStatuses(array $statuses): static
    {
        return $this->where(function (self $query) use ($statuses): void {
            foreach ($statuses as $status) {
                $query->orWhere(fn (self $query) => $query->withStatus($status));
            }
        });
    }

    /**
     * Keeps the games in this state, as `Game::status()` decides.
     */
    public function withStatus(GameStatus $status): static
    {
        return match ($status) {
            GameStatus::Cancelled => $this->whereNotNull($this->qualifyColumn('cancelled_at')),
            GameStatus::Past => $this->whereNull($this->qualifyColumn('cancelled_at'))->inPeriod(GamePeriod::Past),
            GameStatus::Upcoming => $this->notCancelled()
                ->where($this->qualifyColumn('scheduled_at'), '>', now()),
            GameStatus::Ongoing => $this->notCancelled()
                ->inPeriod(GamePeriod::Upcoming)
                ->where($this->qualifyColumn('scheduled_at'), '<=', now()),
        };
    }

    /**
     * Keeps the games the user plays without organizing them, or those they organize; every game for `All`. A guest
     * (null) plays and organizes nothing.
     */
    public function withInvolvementOf(GameInvolvement $involvement, ?User $user): static
    {
        return match (true) {
            $involvement === GameInvolvement::All => $this,
            $user === null => $this->whereRaw('1 = 0'),
            $involvement === GameInvolvement::Organized => $this->organizedBy($user),
            $involvement === GameInvolvement::Registered => $this
                ->where($this->qualifyColumn('organizer_id'), '!=', $user->getKey())
                ->whereHas('players', fn (Builder $query) => $query->whereKey($user->getKey())),
        };
    }

    /**
     * Adds the number of seats taken (`players_count`), the organizer included.
     */
    public function withPlayersCount(): static
    {
        return $this->withCount('players');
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
     * Keeps the games starting from `$from` (included) until `$to` (excluded), cancelled ones included; a bound left
     * out (null) does not limit the period.
     */
    public function startingWithin(?DateTimeInterface $from, ?DateTimeInterface $to): static
    {
        return $this->when($from, fn (self $query, DateTimeInterface $from) => $query->where($this->qualifyColumn('scheduled_at'), '>=', $from))
            ->when($to, fn (self $query, DateTimeInterface $to) => $query->where($this->qualifyColumn('scheduled_at'), '<', $to));
    }

    /**
     * Keeps the games starting within the period, not cancelled.
     */
    public function startingBetween(DateTimeInterface $from, DateTimeInterface $to): static
    {
        return $this->notCancelled()
            ->where($this->qualifyColumn('scheduled_at'), '>', $from)
            ->where($this->qualifyColumn('scheduled_at'), '<=', $to);
    }
}
