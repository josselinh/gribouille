<?php

namespace App\Http\Requests;

use App\Enums\GameSort;
use App\Enums\GameStatus;
use App\Enums\Locale;
use App\Enums\SortDirection;
use App\Http\Requests\Concerns\FiltersGames;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Listing the games the current user can see in one or several states (`status=ongoing` or
 * `status[]=upcoming&status[]=ongoing`, `GameStatus` values; those to come and ongoing by default), by date: the soonest
 * first when the games to come are listed, the most recent first otherwise. The games can be filtered (`FiltersGames`)
 * and sorted by start, seats left or players registered (`sort`, `direction`).
 */
class ListGamesRequest extends FormRequest
{
    use FiltersGames;

    public const int DEFAULT_PER_PAGE = 12;

    public const int MAX_PER_PAGE = 24;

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
            'language' => ['nullable', Rule::enum(Locale::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'sort' => ['nullable', Rule::enum(GameSort::class)],
            'direction' => ['nullable', Rule::enum(SortDirection::class)],
            ...$this->gameFilterRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->gameFilterMessages();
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

    public function sort(): GameSort
    {
        return GameSort::tryFrom((string) $this->validated('sort')) ?? GameSort::Date;
    }

    /**
     * The direction asked; otherwise, by start, the soonest first when the games to come or ongoing are listed, the
     * most recent first among the past and cancelled ones alone, and the most seats left or players first.
     */
    public function direction(): SortDirection
    {
        $direction = SortDirection::tryFrom((string) $this->validated('direction'));
        if ($direction !== null) {
            return $direction;
        }
        if ($this->sort() !== GameSort::Date) {
            return SortDirection::Desc;
        }
        $listsGamesToCome = array_any($this->statuses(), fn (GameStatus $status): bool => in_array($status, [GameStatus::Upcoming, GameStatus::Ongoing], true));

        return $listsGamesToCome ? SortDirection::Asc : SortDirection::Desc;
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
