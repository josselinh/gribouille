<?php

namespace App\Models\Concerns;

use App\Enums\SearchScope;
use App\Enums\SearchSort;
use App\Enums\SortDirection;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/**
 * Name search, search scopes and sorts for models with a `name` and a `created_by` column.
 */
trait HasSearchableName
{
    /**
     * Keeps the records whose name contains the search (case-insensitive, LIKE wildcards are literal).
     * An empty search keeps everything.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function nameContains(Builder $query, ?string $search): void
    {
        $search = trim((string) $search);
        if ($search !== '') {
            $query->where($this->qualifyColumn('name'), 'like', '%'.self::escapeLike($search).'%');
        }
    }

    /**
     * Puts the names starting with the search first.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function orderByNameRelevance(Builder $query, ?string $search): void
    {
        $search = trim((string) $search);
        if ($search !== '') {
            $query->orderByRaw($this->qualifyColumn('name').' like ? desc', [self::escapeLike($search).'%']);
        }
    }

    /**
     * Orders by the chosen sort, then by most recently updated.
     * Sorting by popularity requires a `favoritedBy()` relation; sorting by size requires the given count
     * column to be loaded (e.g. `withCount('words')` for `words_count`). Sorting by the date of the favorite or
     * of the sharing requires the user, and a `favoritedBy()` or `members()` relation to User with timestamps:
     * the records without that date (not favorited, not shared) come last.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function orderBySearchSort(Builder $query, SearchSort $sort, SortDirection $direction, string $sizeCountColumn, ?User $user = null): void
    {
        match ($sort) {
            SearchSort::Recent => $query->orderBy($this->qualifyColumn('updated_at'), $direction->value),
            SearchSort::Popular => $query->withCount('favoritedBy')->orderBy('favorited_by_count', $direction->value),
            SearchSort::Largest => $query->orderBy($sizeCountColumn, $direction->value),
            SearchSort::Name => $query->orderBy($this->qualifyColumn('name'), $direction->value),
            SearchSort::Favorited => $this->orderByPivotDate($query, $this->favoritedBy(), $user, $direction),
            SearchSort::Shared => $this->orderByPivotDate($query, $this->members(), $user, $direction),
        };

        $query->latest($this->qualifyColumn('updated_at'))->latest($this->qualifyColumn('id'));
    }

    /**
     * Keeps the records of the scope among those the query already returns (what the user can see): created
     * by the user or by others, favorited by the user, or shared with them (a `members()` relation). A guest
     * (null) has created, favorited and been granted nothing: "others" keeps everything, the other personal
     * scopes nothing.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function inSearchScope(Builder $query, SearchScope $scope, ?User $user): void
    {
        match (true) {
            $scope === SearchScope::All, $user === null && $scope === SearchScope::Others => null,
            $user === null => $query->whereRaw('1 = 0'),
            $scope === SearchScope::Mine => $query->where($this->qualifyColumn('created_by'), $user->getKey()),
            $scope === SearchScope::Others => $query->where($this->qualifyColumn('created_by'), '!=', $user->getKey()),
            $scope === SearchScope::Favorites => $query->whereHas('favoritedBy', fn (Builder $query) => $query->whereKey($user->getKey())),
            $scope === SearchScope::Shared => $query->whereHas('members', fn (Builder $query) => $query->whereKey($user->getKey())),
        };
    }

    /**
     * Orders by the date the user was attached through the relation (`created_at` of its pivot row).
     *
     * @param  Builder<static>  $query
     * @param  BelongsToMany<User, $this>  $relation
     */
    private function orderByPivotDate(Builder $query, BelongsToMany $relation, ?User $user, SortDirection $direction): void
    {
        if ($user === null) {
            return;
        }

        $query->orderBy(
            DB::table($relation->getTable())
                ->select('created_at')
                ->whereColumn($relation->getQualifiedForeignPivotKeyName(), $this->getQualifiedKeyName())
                ->where($relation->getQualifiedRelatedPivotKeyName(), $user->getKey()),
            $direction->value,
        );
    }

    private static function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
