<?php

namespace App\Models\Builders;

use App\Enums\Locale;
use App\Enums\SearchScope;
use App\Enums\SearchSort;
use App\Enums\ShareType;
use App\Enums\SortDirection;
use App\Enums\Visibility;
use App\Models\Builders\Concerns\SearchesByName;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/**
 * Queries shared by groups and collections: items with a creator, a visibility, a content language, members,
 * favorites and the "open to contributions" option (see HasVisibility, AcceptsContributions and Shareable).
 *
 * @template TModel of WordGroup|GroupCollection
 *
 * @extends Builder<TModel>
 */
abstract class ItemBuilder extends Builder
{
    use SearchesByName;

    /**
     * Keeps the items the given user is allowed to see: public ones, their own, and the private ones shared with
     * them (see HasVisibility::isVisibleTo()). Only the public ones for a guest (null).
     */
    public function visibleTo(?User $user): static
    {
        if ($user === null) {
            return $this->where($this->qualifyColumn('visibility'), Visibility::Public);
        }

        return $this->where(fn (self $query) => $query
            ->where($this->qualifyColumn('visibility'), Visibility::Public)
            ->orWhere($this->qualifyColumn('created_by'), $user->getKey())
            ->orWhereHas('members', fn (Builder $query) => $query->whereKey($user->getKey())));
    }

    /**
     * Keeps only the items with the given visibility, when specified.
     */
    public function withVisibility(?Visibility $visibility): static
    {
        return $this->when($visibility, fn (self $query, Visibility $visibility) => $query->where($this->qualifyColumn('visibility'), $visibility));
    }

    /**
     * Keeps the items the user can add content to, as `acceptsContributionFrom()` decides: their own items, and the
     * items open to contributions that are public and open to everyone, or of which they are a member whose type of
     * sharing allows contributing (private, or public and open to its members only).
     */
    public function acceptingContributionsFrom(User $user): static
    {
        return $this->where(fn (self $query) => $query
            ->where($this->qualifyColumn('created_by'), $user->getKey())
            ->orWhere(fn (self $query) => $query
                ->where($this->qualifyColumn('accepts_contributions'), true)
                ->where(fn (self $query) => $query
                    ->where(fn (self $query) => $query
                        ->where($this->qualifyColumn('visibility'), Visibility::Public)
                        ->where($this->qualifyColumn('contributions_members_only'), false))
                    ->orWhereHas('members', fn (Builder $query) => $query
                        ->whereKey($user->getKey())
                        ->where('share_type', '!=', ShareType::View->value)))));
    }

    /**
     * Keeps the items in this language; every language when null.
     */
    public function inLanguage(?Locale $language): static
    {
        return $this->when($language, fn (self $query, Locale $language) => $query->where($this->qualifyColumn('language'), $language->value));
    }

    /**
     * Keeps the records in one of these languages; every language when none is given.
     *
     * @param  list<Locale>  $languages
     */
    public function inLanguages(array $languages): static
    {
        return $this->when($languages !== [], fn (self $query) => $query->whereIn(
            $this->qualifyColumn('language'),
            array_map(fn (Locale $language): string => $language->value, $languages),
        ));
    }

    public function createdBy(User $user): static
    {
        return $this->where($this->qualifyColumn('created_by'), $user->getKey());
    }

    public function createdById(?string $userId): static
    {
        return $this->when($userId !== null, fn (self $query) => $query->where($this->qualifyColumn('created_by'), $userId));
    }

    /**
     * Puts the user's own items first.
     */
    public function orderByOwnFirst(User $user): static
    {
        return $this->orderByRaw($this->qualifyColumn('created_by').' = ? desc', [$user->getKey()]);
    }

    public function whereFavoritedBy(User $user): static
    {
        return $this->whereHas('favoritedBy', fn (Builder $query) => $query->whereKey($user->getKey()));
    }

    /**
     * Adds the `is_favorite` attribute for the given user to each record. Guests (null) have no favorites:
     * the attribute is left out, so that the SPA shows no favorite star.
     */
    public function withIsFavorite(?User $user): static
    {
        return $this->when($user, fn (self $query, User $user) => $query->withExists([
            'favoritedBy as is_favorite' => fn (Builder $query) => $query->whereKey($user->getKey()),
        ]));
    }

    /**
     * Keeps the records of the scope among those the query already returns (what the user can see): created
     * by the user or by others, favorited by the user, or shared with them. A guest (null) has created,
     * favorited and been granted nothing: "others" keeps everything, the other personal scopes nothing.
     */
    public function inSearchScope(SearchScope $scope, ?User $user): static
    {
        return match (true) {
            $scope === SearchScope::All, $user === null && $scope === SearchScope::Others => $this,
            $user === null => $this->whereRaw('1 = 0'),
            $scope === SearchScope::Mine => $this->createdBy($user),
            $scope === SearchScope::Others => $this->where($this->qualifyColumn('created_by'), '!=', $user->getKey()),
            $scope === SearchScope::Favorites => $this->whereFavoritedBy($user),
            $scope === SearchScope::Shared => $this->whereHas('members', fn (Builder $query) => $query->whereKey($user->getKey())),
        };
    }

    /**
     * Orders by the chosen sort, then by most recently updated. Sorting by size requires the given count
     * column to be loaded (e.g. `withCount('words')` for `words_count`). Sorting by the date of the favorite or
     * of the sharing requires the user: the records without that date (not favorited, not shared) come last.
     */
    public function orderBySearchSort(SearchSort $sort, SortDirection $direction, string $sizeCountColumn, ?User $user = null): static
    {
        match ($sort) {
            SearchSort::Recent => $this->orderBy($this->qualifyColumn('updated_at'), $direction->value),
            SearchSort::Popular => $this->withCount('favoritedBy')->orderBy('favorited_by_count', $direction->value),
            SearchSort::Largest => $this->orderBy($sizeCountColumn, $direction->value),
            SearchSort::Name => $this->orderBy($this->qualifyColumn('name'), $direction->value),
            SearchSort::Favorited => $this->orderByFavoriteDate($user, $direction),
            SearchSort::Shared => $this->orderByPivotDate($this->getModel()->members(), $user, $direction),
        };

        return $this->latestUpdatedFirst();
    }

    /**
     * Orders by the date the user favorited the items (nothing for a guest).
     */
    public function orderByFavoriteDate(?User $user, SortDirection $direction = SortDirection::Desc): static
    {
        return $this->orderByPivotDate($this->getModel()->favoritedBy(), $user, $direction);
    }

    /**
     * Most recently updated first, then by id so that the order is stable.
     */
    public function latestUpdatedFirst(): static
    {
        return $this->latest($this->qualifyColumn('updated_at'))->latest($this->qualifyColumn('id'));
    }

    /**
     * Orders by the date the user was attached through the relation (`created_at` of its pivot row); nothing for
     * a guest.
     *
     * @param  BelongsToMany<User, TModel>  $relation
     */
    private function orderByPivotDate(BelongsToMany $relation, ?User $user, SortDirection $direction): static
    {
        return $this->when($user, fn (self $query, User $user) => $query->orderBy(
            DB::table($relation->getTable())
                ->select('created_at')
                ->whereColumn($relation->getQualifiedForeignPivotKeyName(), $this->getModel()->getQualifiedKeyName())
                ->where($relation->getQualifiedRelatedPivotKeyName(), $user->getKey()),
            $direction->value,
        ));
    }
}
