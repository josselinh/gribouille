<?php

namespace App\Http\Requests\Concerns;

use App\Enums\GameDrawers;
use App\Enums\GameInvolvement;
use App\Enums\GameLength;
use App\Enums\GameMode;
use App\Enums\GameSize;
use App\Enums\GameTimeSlot;
use App\Enums\WordGroupsMatch;
use App\Models\Builders\GameBuilder;
use App\Models\Game;
use App\Models\WordGroup;
use DateTimeZone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Filters of the lists of games ("Find a game"): for members, the games they play without organizing
 * them or those they organize (`involvement`), the title (`q`), the groups taken (`word_groups[]`,
 * each of them or one of them, `word_groups_match`), a start from `starts_from` (included) and before `starts_before`
 * (excluded), the games with seats left (`seats_left`), those the user does not play yet (`not_registered`), the parts
 * of the day and the days of the week they start in (`time_slots[]`, `weekdays[]` from 1 for Monday, on the clock of the
 * viewer's `timezone`, or else `utc_offset` minutes ahead of UTC), their sizes and lengths (`sizes[]`, `lengths[]`),
 * their mode (`modes[]`), who draws (`drawers`) and the organizer's name (`organizer`, members only, the names being hidden from guests).
 *
 * @mixin FormRequest
 */
trait FiltersGames
{
    public const int FILTER_TEXT_MAX_LENGTH = 80;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function gameFilterRules(): array
    {
        return [
            'involvement' => ['nullable', $this->user() ? Rule::enum(GameInvolvement::class) : Rule::enum(GameInvolvement::class)->only(GameInvolvement::All)],
            'q' => ['nullable', 'string', 'max:'.self::FILTER_TEXT_MAX_LENGTH],
            'word_groups' => ['nullable', 'array', 'max:'.Game::MAX_WORD_GROUPS],
            'word_groups.*' => ['uuid'],
            'word_groups_match' => ['nullable', Rule::enum(WordGroupsMatch::class)],
            'starts_from' => ['nullable', 'date'],
            'starts_before' => ['nullable', 'date'],
            'seats_left' => ['nullable', 'boolean'],
            'not_registered' => ['nullable', 'boolean'],
            'time_slots' => ['nullable', 'array'],
            'time_slots.*' => [Rule::enum(GameTimeSlot::class)],
            'weekdays' => ['nullable', 'array'],
            'weekdays.*' => ['integer', 'between:1,7'],
            // Not the `timezone` rule: a name PHP does not know falls back to `utc_offset` (viewerTimeZone()).
            'timezone' => ['nullable', 'string', 'max:64'],
            'utc_offset' => ['nullable', 'integer', 'between:-840,840'],
            'sizes' => ['nullable', 'array'],
            'sizes.*' => [Rule::enum(GameSize::class)],
            'lengths' => ['nullable', 'array'],
            'lengths.*' => [Rule::enum(GameLength::class)],
            'modes' => ['nullable', 'array'],
            'modes.*' => [Rule::enum(GameMode::class)],
            'drawers' => ['nullable', Rule::enum(GameDrawers::class)],
            'organizer' => $this->user()
                ? ['nullable', 'string', 'max:'.self::FILTER_TEXT_MAX_LENGTH]
                : ['prohibited'],
            'organizer_id' => $this->user()
                ? ['nullable', 'uuid']
                : ['prohibited'],
            'player' => $this->user()
                ? ['nullable', 'uuid']
                : ['prohibited'],
        ];
    }

    /**
     * Guests have no games of their own and see no organizer's name.
     *
     * @return array<string, string>
     */
    protected function gameFilterMessages(): array
    {
        return $this->user() ? [] : [
            'involvement.enum' => __('search.login_required.show'),
            'organizer.prohibited' => __('search.login_required.show'),
            'organizer_id.prohibited' => __('search.login_required.show'),
            'player.prohibited' => __('search.login_required.show'),
        ];
    }

    /**
     * Applies the filters asked to the games.
     */
    public function filterGames(GameBuilder $query): GameBuilder
    {
        $user = $this->user();
        $timeZone = $this->viewerTimeZone();

        return $this->filterByWordGroups($query)
            ->withInvolvementOf(GameInvolvement::tryFrom((string) $this->validated('involvement')) ?? GameInvolvement::All, $user)
            ->titleContains($this->validated('q'))
            ->startingInRange($this->dateFilter('starts_from'), $this->dateFilter('starts_before'))
            ->when($this->boolean('seats_left'), fn (GameBuilder $query) => $query->withSeatsLeft())
            ->when($user && $this->boolean('not_registered'), fn (GameBuilder $query) => $query->notPlayedBy($user))
            ->startingInTimeSlots($this->enumFilter('time_slots', GameTimeSlot::class), $timeZone)
            ->startingOnWeekdays(array_values(array_unique(array_map('intval', $this->validated('weekdays') ?? []))), $timeZone)
            ->ofSizes($this->enumFilter('sizes', GameSize::class))
            ->ofLengths($this->enumFilter('lengths', GameLength::class))
            ->withModes($this->enumFilter('modes', GameMode::class))
            ->withDrawers(GameDrawers::tryFrom((string) $this->validated('drawers')))
            ->organizerNameContains($this->validated('organizer'))
            ->organizedById($this->validated('organizer_id'))
            ->playedById($this->validated('player'));
    }

    /**
     * Keeps the groups the user can see: a game must take each of them (none when one cannot be seen), or one of them.
     */
    private function filterByWordGroups(GameBuilder $query): GameBuilder
    {
        $askedIds = array_values(array_unique($this->validated('word_groups') ?? []));
        if ($askedIds === []) {
            return $query;
        }
        $match = WordGroupsMatch::tryFrom((string) $this->validated('word_groups_match')) ?? WordGroupsMatch::Any;
        $visibleIds = WordGroup::query()->visibleTo($this->user())->whereKey($askedIds)->pluck('id')->all();
        if ($visibleIds === [] || ($match === WordGroupsMatch::All && count($visibleIds) < count($askedIds))) {
            return $query->whereRaw('1 = 0');
        }

        return $query->withWordGroups($visibleIds, $match);
    }

    /**
     * The time zone named by the viewer's device, or a fixed offset when none is named or PHP does not know it (older
     * names still sent by some browsers).
     */
    private function viewerTimeZone(): DateTimeZone
    {
        $name = $this->validated('timezone');
        if ($name !== null && in_array($name, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            return new DateTimeZone($name);
        }
        $utcOffset = (int) ($this->validated('utc_offset') ?? 0);

        return new DateTimeZone(sprintf('%s%02d:%02d', $utcOffset < 0 ? '-' : '+', intdiv(abs($utcOffset), 60), abs($utcOffset) % 60));
    }

    private function dateFilter(string $key): ?Carbon
    {
        $value = $this->validated($key);

        return $value === null ? null : Carbon::parse($value)->utc();
    }

    /**
     * @template TEnum of \BackedEnum
     *
     * @param  class-string<TEnum>  $enum
     * @return list<TEnum>
     */
    private function enumFilter(string $key, string $enum): array
    {
        return array_values(array_unique(array_map(fn (string $value) => $enum::from($value), $this->validated($key) ?? []), SORT_REGULAR));
    }
}
