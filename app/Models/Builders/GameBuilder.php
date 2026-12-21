<?php

namespace App\Models\Builders;

use App\Enums\GameDrawers;
use App\Enums\GameInvolvement;
use App\Enums\GameLength;
use App\Enums\GameLocation;
use App\Enums\GameMode;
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
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * @extends Builder<Game>
 */
class GameBuilder extends Builder
{
    /**
     * Keeps the games the user can see (see `Game::isVisibleTo()`): the public ones, and the private ones they organize
     * or are in the share list of. Only the public games for a guest (null).
     */
    public function visibleTo(?User $user): static
    {
        return $this->where(fn (self $query) => $query
            ->where($this->qualifyColumn('visibility'), Visibility::Public->value)
            ->when($user, fn (self $query, User $user) => $query
                ->orWhere($this->qualifyColumn('organizer_id'), $user->getKey())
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
     * Keeps the games played in one of these places; every game without places.
     *
     * @param  list<GameLocation>  $locations
     */
    public function atLocations(array $locations): static
    {
        return $this->when($locations !== [], fn (self $query) => $query->whereIn($this->qualifyColumn('location'), array_column($locations, 'value')));
    }

    /**
     * Keeps the games played on Gribouille in one of these modes; every game without modes.
     *
     * @param  list<GameMode>  $modes
     */
    public function withModes(array $modes): static
    {
        return $this->when($modes !== [], fn (self $query) => $query
            ->where($this->qualifyColumn('location'), GameLocation::Gribouille->value)
            ->whereIn($this->qualifyColumn('mode'), array_column($modes, 'value')));
    }

    /**
     * Keeps the games where everyone draws or where only the organizer draws (on Gribouille); every game when null.
     */
    public function withDrawers(?GameDrawers $drawers): static
    {
        return match ($drawers) {
            null => $this,
            GameDrawers::Organizer => $this
                ->where($this->qualifyColumn('location'), GameLocation::Gribouille->value)
                ->where($this->qualifyColumn('mode'), GameMode::Guessing->value)
                ->where($this->qualifyColumn('only_organizer_draws'), true),
            GameDrawers::Everyone => $this->where(fn (self $query) => $query
                ->where($this->qualifyColumn('location'), '!=', GameLocation::Gribouille->value)
                ->orWhere($this->qualifyColumn('mode'), '!=', GameMode::Guessing->value)
                ->orWhere($this->qualifyColumn('only_organizer_draws'), false)),
        };
    }

    /**
     * Keeps the games not over yet (ongoing included), or the past ones, as `Game::isOver()` decides: ended, or long
     * enough after their estimated end.
     */
    public function inPeriod(GamePeriod $period): static
    {
        $automaticEndBefore = now()->subHours(Game::AUTOMATIC_END_HOURS_AFTER);

        return $period === GamePeriod::Upcoming
            ? $this->whereNull($this->qualifyColumn('ended_at'))->where($this->qualifyColumn('ends_at'), '>', $automaticEndBefore)
            : $this->where(fn (self $query) => $query
                ->whereNotNull($this->qualifyColumn('ended_at'))
                ->orWhere($this->qualifyColumn('ends_at'), '<=', $automaticEndBefore));
    }

    /**
     * Keeps the games still to be played: neither cancelled nor over.
     */
    public function active(): static
    {
        return $this->whereNull($this->qualifyColumn('cancelled_at'))->inPeriod(GamePeriod::Upcoming);
    }

    /**
     * Keeps the games still to be played whose estimated end passed and whose organizer was not told yet.
     */
    public function goingPastTheirEnd(): static
    {
        return $this->active()
            ->where($this->qualifyColumn('ends_at'), '<=', now())
            ->whereNull($this->qualifyColumn('overtime_notified_at'));
    }

    /**
     * Keeps the games played elsewhere than on Gribouille whose link, published, the players now see, without the
     * reminder sent yet.
     */
    public function dueToRemindTheirLink(): static
    {
        return $this->active()
            ->where($this->qualifyColumn('location'), '!=', GameLocation::Gribouille->value)
            ->whereNotNull($this->qualifyColumn('room_url'))
            ->where($this->qualifyColumn('scheduled_at'), '<=', now()->addMinutes(Game::LINK_OPENS_MINUTES_BEFORE))
            ->whereNull($this->qualifyColumn('opening_reminded_at'));
    }

    /**
     * Keeps the games played elsewhere than on Gribouille starting soon (LINK_MISSING_MINUTES_BEFORE) whose link is not
     * published, without their organizer told yet.
     */
    public function missingTheirLink(): static
    {
        return $this->active()
            ->where($this->qualifyColumn('location'), '!=', GameLocation::Gribouille->value)
            ->whereNull($this->qualifyColumn('room_url'))
            ->where($this->qualifyColumn('scheduled_at'), '<=', now()->addMinutes(Game::LINK_MISSING_MINUTES_BEFORE))
            ->whereNull($this->qualifyColumn('link_missing_notified_at'));
    }

    /**
     * Keeps the games played on Gribouille whose room is due to open (see `GamePlay::OPENS_MINUTES_BEFORE`) and is not
     * open yet, while they are still to be played.
     */
    public function awaitingTheirRoom(): static
    {
        return $this->active()
            ->where($this->qualifyColumn('location'), GameLocation::Gribouille->value)
            ->where($this->qualifyColumn('scheduled_at'), '<=', now()->addMinutes(GamePlay::OPENS_MINUTES_BEFORE))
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
     * Keeps the games starting in one of these parts of the day, on the clock of this time zone (the viewer's); every
     * game without parts of the day.
     *
     * @param  list<GameTimeSlot>  $timeSlots
     */
    public function startingInTimeSlots(array $timeSlots, DateTimeZone $timeZone): static
    {
        if ($timeSlots === []) {
            return $this;
        }
        [$localStart, $bindings] = $this->localStartSql($timeZone);
        $hour = "hour({$localStart})";

        return $this->where(function (self $query) use ($timeSlots, $hour, $bindings): void {
            foreach ($timeSlots as $timeSlot) {
                [$from, $to] = $timeSlot->hours();
                $query->orWhereRaw("{$hour} >= ? and {$hour} < ?", [...$bindings, $from, ...$bindings, $to]);
            }
        });
    }

    /**
     * Keeps the games starting on one of these days of the week (1 for Monday to 7 for Sunday), on the clock of this
     * time zone (the viewer's); every game without days.
     *
     * @param  list<int>  $weekdays
     */
    public function startingOnWeekdays(array $weekdays, DateTimeZone $timeZone): static
    {
        if ($weekdays === []) {
            return $this;
        }
        [$localStart, $bindings] = $this->localStartSql($timeZone);
        $placeholders = implode(', ', array_fill(0, count($weekdays), '?'));

        return $this->whereRaw("weekday({$localStart}) + 1 in ({$placeholders})", [...$bindings, ...$weekdays]);
    }

    /**
     * The start of a game on the clock of a time zone, each game shifted by the offset in force when it starts, so that
     * daylight saving time is followed. The offsets come from PHP: the time zone tables of MySQL may not be loaded.
     *
     * @return array{string, list<int|string>} the SQL expression and its bindings
     */
    private function localStartSql(DateTimeZone $timeZone): array
    {
        $column = $this->qualifyColumn('scheduled_at');
        // No game is scheduled before the first date, nor further ahead than the second.
        $from = (int) strtotime('2025-01-01 UTC');
        $to = now()->addMonths(Game::MAX_MONTHS_AHEAD)->addDay()->getTimestamp();
        // A fixed offset, such as "+01:00", has no transitions.
        $transitions = $timeZone->getTransitions($from, $to) ?: [['ts' => $from, 'offset' => $timeZone->getOffset(now())]];
        $initial = array_shift($transitions);
        $minutes = '?';
        $bindings = [intdiv($initial['offset'], 60)];
        if ($transitions !== []) {
            $cases = str_repeat("when {$column} >= ? then ? ", count($transitions));
            $minutes = "case {$cases}else ? end";
            $bindings = [
                // The latest first: the first case matched wins.
                ...collect($transitions)->reverse()->flatMap(fn (array $transition): array => [
                    gmdate('Y-m-d H:i:s', $transition['ts']),
                    intdiv($transition['offset'], 60),
                ])->all(),
                ...$bindings,
            ];
        }

        return ["date_add({$column}, interval {$minutes} minute)", $bindings];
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
