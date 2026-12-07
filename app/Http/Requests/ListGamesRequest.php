<?php

namespace App\Http\Requests;

use App\Enums\GameInvolvement;
use App\Enums\GameSort;
use App\Enums\GameStatus;
use App\Enums\Locale;
use App\Enums\SortDirection;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Listing the games the current user can see in one or several states (`status=ongoing` or
 * `status[]=upcoming&status[]=ongoing`, `GameStatus` values; those to come and ongoing by default), whose title
 * contains a search (`q`, the titles starting with it first), using a group (`word_group`) or a group of a collection
 * (`group_collection`) the user can see, starting within a
 * period (`from` included, `to` excluded, each optional: the calendar of the home page asks for its weeks), sorted
 * (`sort`, `direction`): by date by default, the soonest first when the games to come are listed, the most recent
 * first otherwise. Logged-in users keep the games they play without organizing them or those they organize
 * (`involvement`), every game they can see by default.
 */
class ListGamesRequest extends FormRequest
{
    public const int DEFAULT_PER_PAGE = 12;

    /** As many games as the calendar of the home page shows on a page. */
    public const int MAX_PER_PAGE = 100;

    /**
     * Anyone can list games, guests included.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', is_array($this->input('status')) ? 'array' : Rule::enum(GameStatus::class)],
            'status.*' => [Rule::enum(GameStatus::class)],
            'involvement' => ['nullable', $this->user() ? Rule::enum(GameInvolvement::class) : Rule::enum(GameInvolvement::class)->only(GameInvolvement::All)],
            'language' => ['nullable', Rule::enum(Locale::class)],
            'q' => ['nullable', 'string', 'max:255'],
            'word_group' => ['nullable', 'uuid'],
            'group_collection' => ['nullable', 'uuid'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', ...($this->filled('from') ? ['after:from'] : [])],
            'sort' => ['nullable', Rule::enum(GameSort::class)],
            'direction' => ['nullable', Rule::enum(SortDirection::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ];
    }

    /**
     * Guests have no games of their own.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->user() ? [] : [
            'involvement.enum' => __('search.login_required.show'),
        ];
    }

    /**
     * The states kept, one (`status=ongoing`) or several (`status[]=upcoming&status[]=ongoing`); the games to come and
     * the ongoing ones when none is given.
     *
     * @return list<GameStatus>
     */
    public function statuses(): array
    {
        $statuses = $this->validated('status');
        $statuses = array_values(array_unique(array_map(
            fn (string $status): GameStatus => GameStatus::from($status),
            is_array($statuses) ? $statuses : array_filter([$statuses]),
        ), SORT_REGULAR));

        return $statuses === [] ? [GameStatus::Upcoming, GameStatus::Ongoing] : $statuses;
    }

    public function search(): ?string
    {
        return $this->validated('q');
    }

    public function wordGroupId(): ?string
    {
        return $this->validated('word_group');
    }

    public function groupCollectionId(): ?string
    {
        return $this->validated('group_collection');
    }

    public function sort(): GameSort
    {
        return GameSort::tryFrom((string) $this->validated('sort')) ?? GameSort::Date;
    }

    /**
     * The direction asked for, otherwise that of the sort: by date, the soonest first when the games to come or ongoing
     * are listed, the most recent first among the past and cancelled ones alone; the most seats taken first; the
     * alphabetical order.
     */
    public function direction(): SortDirection
    {
        $direction = SortDirection::tryFrom((string) $this->validated('direction'));
        if ($direction !== null) {
            return $direction;
        }

        return match ($this->sort()) {
            GameSort::Date => array_any($this->statuses(), fn (GameStatus $status): bool => in_array($status, [GameStatus::Upcoming, GameStatus::Ongoing], true))
                ? SortDirection::Asc
                : SortDirection::Desc,
            GameSort::Players => SortDirection::Desc,
            GameSort::Title => SortDirection::Asc,
        };
    }

    /**
     * Start of the period the games start in (included), if any.
     */
    public function from(): ?Carbon
    {
        return $this->filled('from') ? Carbon::parse($this->validated('from'))->utc() : null;
    }

    /**
     * End of the period the games start in (excluded), if any.
     */
    public function to(): ?Carbon
    {
        return $this->filled('to') ? Carbon::parse($this->validated('to'))->utc() : null;
    }

    public function involvement(): GameInvolvement
    {
        return GameInvolvement::tryFrom((string) $this->validated('involvement')) ?? GameInvolvement::All;
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? self::DEFAULT_PER_PAGE);
    }

    /**
     * Language of the games listed (that of the version of the site); every language when none is given.
     */
    public function language(): ?Locale
    {
        return Locale::tryFrom((string) $this->validated('language'));
    }
}
