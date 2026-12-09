<?php

namespace App\Models\Builders;

use App\Enums\GameInvolvement;
use App\Enums\GameLength;
use App\Enums\GameLocation;
use App\Enums\GamePeriod;
use App\Enums\GameSize;
use App\Enums\GameSort;
use App\Enums\GameStatus;
use App\Enums\GameTimeSlot;
use App\Enums\Locale;
use App\Enums\SortDirection;
use App\Enums\Visibility;
use App\Enums\WordGroupsMatch;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * @extends Builder<Game>
 */
class GameBuilder extends Builder
{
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

    /**
     * Keeps the games ongoing or starting within `Game::IMMINENT_WITHIN_HOURS`, neither cancelled nor over.
     */
    public function imminent(): static
    {
        return $this->active()->where($this->qualifyColumn('scheduled_at'), '<=', now()->addHours(Game::IMMINENT_WITHIN_HOURS));
    }

    /**
     * Keeps the games the user can still take a seat in, and those they are registered for (their organizer always is);
     * only those with a seat left for a guest (null).
     */
    public function joinableOrPlayedBy(?User $user): static
    {
        return $this->where(fn (self $query) => $query
            ->withSeatsLeft()
            ->when($user, fn (self $query, User $user) => $query
                ->orWhereHas('players', fn (Builder $query) => $query->whereKey($user->getKey()))));
    }

    /**
     * Keeps the games played on Gribouille whose room should have opened by itself (see
     * `GamePlay::AUTOMATIC_START_MINUTES_AFTER`) and did not, while they are on.
     */
    public function awaitingTheirRoom(): static
    {
        return $this->active()
            ->where($this->qualifyColumn('location'), GameLocation::Gribouille->value)
            ->where($this->qualifyColumn('scheduled_at'), '<=', now()->subMinutes(GamePlay::AUTOMATIC_START_MINUTES_AFTER))
            ->whereDoesntHave('play');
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
     * Keeps the games starting within the period, not cancelled.
     */
    public function startingBetween(DateTimeInterface $from, DateTimeInterface $to): static
    {
        return $this->notCancelled()
            ->where($this->qualifyColumn('scheduled_at'), '>', $from)
            ->where($this->qualifyColumn('scheduled_at'), '<=', $to);
    }

    /**
     * Keeps the games whose title contains the search (case-insensitive, LIKE wildcards are literal); every game for an
     * empty search.
     */
    public function titleContains(?string $search): static
    {
        $search = trim((string) $search);

        return $this->when($search !== '', fn (self $query) => $query->where(
            $this->qualifyColumn('title'), 'like', self::containing($search),
        ));
    }

    /**
     * Keeps the games taking each of these groups, or at least one of them; every game without groups.
     *
     * @param  list<string>  $wordGroupIds
     */
    public function withWordGroups(array $wordGroupIds, WordGroupsMatch $match): static
    {
        if ($wordGroupIds === []) {
            return $this;
        }
        if ($match === WordGroupsMatch::Any) {
            return $this->whereHas('wordGroups', fn (Builder $query) => $query->whereKey($wordGroupIds));
        }
        foreach ($wordGroupIds as $wordGroupId) {
            $this->whereHas('wordGroups', fn (Builder $query) => $query->whereKey($wordGroupId));
        }

        return $this;
    }

    /**
     * Keeps the games starting from `$from` (included) and before `$to` (excluded), each bound being optional.
     */
    public function startingInRange(?DateTimeInterface $from, ?DateTimeInterface $to): static
    {
        return $this
            ->when($from, fn (self $query, DateTimeInterface $from) => $query->where($this->qualifyColumn('scheduled_at'), '>=', $from))
            ->when($to, fn (self $query, DateTimeInterface $to) => $query->where($this->qualifyColumn('scheduled_at'), '<', $to));
    }

    /**
     * Keeps the games with at least one seat left.
     */
    public function withSeatsLeft(): static
    {
        return $this->whereRaw('('.$this->seatsTakenSql().') < '.$this->qualifyColumn('capacity'));
    }

    /**
     * Keeps the games the user is not registered for, nor organizes.
     */
    public function notPlayedBy(User $user): static
    {
        return $this->whereDoesntHave('players', fn (Builder $query) => $query->whereKey($user->getKey()));
    }

    /**
     * Keeps the games starting in one of these parts of the day, on a clock this many minutes ahead of UTC (the
     * viewer's); every game without parts of the day.
     *
     * @param  list<GameTimeSlot>  $timeSlots
     */
    public function startingInTimeSlots(array $timeSlots, int $utcOffsetMinutes): static
    {
        if ($timeSlots === []) {
            return $this;
        }
        $hour = 'hour(date_add('.$this->qualifyColumn('scheduled_at').', interval ? minute))';

        return $this->where(function (self $query) use ($timeSlots, $hour, $utcOffsetMinutes): void {
            foreach ($timeSlots as $timeSlot) {
                [$from, $to] = $timeSlot->hours();
                $query->orWhereRaw("{$hour} >= ? and {$hour} < ?", [$utcOffsetMinutes, $from, $utcOffsetMinutes, $to]);
            }
        });
    }

    /**
     * Keeps the games starting on one of these days of the week (1 for Monday to 7 for Sunday), on a clock this many
     * minutes ahead of UTC (the viewer's); every game without days.
     *
     * @param  list<int>  $weekdays
     */
    public function startingOnWeekdays(array $weekdays, int $utcOffsetMinutes): static
    {
        if ($weekdays === []) {
            return $this;
        }
        $placeholders = implode(', ', array_fill(0, count($weekdays), '?'));

        return $this->whereRaw(
            'weekday(date_add('.$this->qualifyColumn('scheduled_at').", interval ? minute)) + 1 in ({$placeholders})",
            [$utcOffsetMinutes, ...$weekdays],
        );
    }

    /**
     * Keeps the games of one of these sizes, by their number of seats; every game without sizes.
     *
     * @param  list<GameSize>  $sizes
     */
    public function ofSizes(array $sizes): static
    {
        return $this->when($sizes !== [], fn (self $query) => $query->where(function (self $query) use ($sizes): void {
            foreach ($sizes as $size) {
                $query->orWhereBetween($this->qualifyColumn('capacity'), $size->capacities());
            }
        }));
    }

    /**
     * Keeps the games of one of these lengths; every game without lengths.
     *
     * @param  list<GameLength>  $lengths
     */
    public function ofLengths(array $lengths): static
    {
        $minutes = 'timestampdiff(minute, '.$this->qualifyColumn('scheduled_at').', '.$this->qualifyColumn('ends_at').')';

        return $this->when($lengths !== [], fn (self $query) => $query->where(function (self $query) use ($lengths, $minutes): void {
            foreach ($lengths as $length) {
                [$from, $to] = $length->minutes();
                $query->orWhereRaw("{$minutes} >= ? and {$minutes} < ?", [$from, $to]);
            }
        }));
    }

    /**
     * Keeps the games whose organizer's name contains the search (case-insensitive, LIKE wildcards are literal); every
     * game for an empty search.
     */
    public function organizerNameContains(?string $search): static
    {
        $search = trim((string) $search);

        return $this->when($search !== '', fn (self $query) => $query->whereHas(
            'organizer', fn (Builder $query) => $query->where('name', 'like', self::containing($search)),
        ));
    }

    /**
     * Sorts the games, then by start and id so that pages stay stable: by start, by seats left or by players registered.
     */
    public function sortedBy(GameSort $sort, SortDirection $direction): static
    {
        match ($sort) {
            GameSort::Date => $this,
            GameSort::SeatsLeft => $this->orderByRaw($this->qualifyColumn('capacity').' - ('.$this->seatsTakenSql().') '.$direction->value),
            GameSort::Players => $this->orderByRaw('('.$this->seatsTakenSql().') '.$direction->value),
        };

        return $this
            ->orderBy($this->qualifyColumn('scheduled_at'), $sort === GameSort::Date ? $direction->value : SortDirection::Asc->value)
            ->orderBy($this->qualifyColumn('id'));
    }

    /**
     * SQL counting the seats taken in a game (its registrations, the organizer included), for the games of this query.
     */
    private function seatsTakenSql(): string
    {
        return DB::table('game_registrations')
            ->selectRaw('count(*)')
            ->whereColumn('game_registrations.game_id', $this->qualifyColumn('id'))
            ->toRawSql();
    }

    /**
     * LIKE pattern of the values containing the search, its wildcards being literal.
     */
    private static function containing(string $search): string
    {
        return '%'.addcslashes($search, '\\%_').'%';
    }
}
