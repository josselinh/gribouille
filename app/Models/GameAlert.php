<?php

namespace App\Models;

use App\Enums\GameDrawers;
use App\Enums\GameLength;
use App\Enums\GameLocation;
use App\Enums\GameMode;
use App\Enums\GameSize;
use App\Enums\GameTimeSlot;
use App\Enums\Locale;
use App\Enums\WordGroupsMatch;
use App\Models\Builders\GameBuilder;
use Database\Factories\GameAlertFactory;
use DateTimeZone;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A saved search alert on upcoming games in one language, notifying the user in-app and/or by email
 * when a newly planned, rescheduled or newly public upcoming game matches its filters.
 *
 * @property array{
 *     q?: string,
 *     word_groups?: list<string>,
 *     word_groups_match?: string,
 *     starts_from?: string,
 *     starts_before?: string,
 *     time_slots?: list<string>,
 *     weekdays?: list<int>,
 *     sizes?: list<string>,
 *     lengths?: list<string>,
 *     locations?: list<string>,
 *     modes?: list<string>,
 *     drawers?: string,
 *     organizer?: string,
 * } $filters
 */
#[Fillable(['language', 'name', 'filters', 'timezone', 'utc_offset', 'is_active'])]
class GameAlert extends Model
{
    /** @use HasFactory<GameAlertFactory> */
    use HasFactory, HasUuids;

    public const int MAX_PER_USER = 20;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'language' => Locale::class,
            'filters' => 'array',
            'utc_offset' => 'integer',
            'is_active' => 'boolean',
            'last_matched_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Whether the given upcoming game is visible to the alert's owner and matches every saved filter.
     */
    public function matchesGame(Game $game): bool
    {
        $user = $this->user;
        if ($user === null || $game->language !== $this->language) {
            return false;
        }

        $filters = $this->filters ?? [];
        $timeZone = $this->viewerTimeZone();

        $query = Game::query()
            ->whereKey($game->getKey())
            ->visibleTo($user)
            ->inLanguage($this->language);

        $askedGroupIds = array_values(array_unique($filters['word_groups'] ?? []));
        if ($askedGroupIds !== []) {
            $match = WordGroupsMatch::tryFrom((string) ($filters['word_groups_match'] ?? '')) ?? WordGroupsMatch::Any;
            $visibleGroupIds = WordGroup::query()->visibleTo($user)->whereKey($askedGroupIds)->pluck('id')->all();
            if ($visibleGroupIds === [] || ($match === WordGroupsMatch::All && count($visibleGroupIds) < count($askedGroupIds))) {
                return false;
            }
            $query->withWordGroups($visibleGroupIds, $match);
        }

        $startsFrom = isset($filters['starts_from']) ? Carbon::parse($filters['starts_from'])->utc() : null;
        $startsBefore = isset($filters['starts_before']) ? Carbon::parse($filters['starts_before'])->utc() : null;

        return $query
            ->titleContains($filters['q'] ?? null)
            ->startingInRange($startsFrom, $startsBefore)
            ->startingInTimeSlots($this->enumFilter($filters['time_slots'] ?? [], GameTimeSlot::class), $timeZone)
            ->startingOnWeekdays(array_values(array_unique(array_map('intval', $filters['weekdays'] ?? []))), $timeZone)
            ->ofSizes($this->enumFilter($filters['sizes'] ?? [], GameSize::class))
            ->ofLengths($this->enumFilter($filters['lengths'] ?? [], GameLength::class))
            ->atLocations($this->enumFilter($filters['locations'] ?? [], GameLocation::class))
            ->withModes($this->enumFilter($filters['modes'] ?? [], GameMode::class))
            ->withDrawers(GameDrawers::tryFrom((string) ($filters['drawers'] ?? '')))
            ->organizerNameContains($filters['organizer'] ?? null)
            ->tap(static fn (GameBuilder $builder): bool => true)
            ->exists();
    }

    /**
     * The viewer time zone saved with the alert, falling back to its fixed UTC offset.
     */
    public function viewerTimeZone(): DateTimeZone
    {
        if (in_array($this->timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            return new DateTimeZone($this->timezone);
        }
        $utcOffset = (int) $this->utc_offset;

        return new DateTimeZone(sprintf('%s%02d:%02d', $utcOffset < 0 ? '-' : '+', intdiv(abs($utcOffset), 60), abs($utcOffset) % 60));
    }

    /**
     * @template TEnum of \BackedEnum
     *
     * @param  list<string>  $values
     * @param  class-string<TEnum>  $enum
     * @return list<TEnum>
     */
    private function enumFilter(array $values, string $enum): array
    {
        $cases = [];
        foreach ($values as $value) {
            $case = $enum::tryFrom((string) $value);
            if ($case !== null) {
                $cases[] = $case;
            }
        }

        return array_values(array_unique($cases, SORT_REGULAR));
    }
}
