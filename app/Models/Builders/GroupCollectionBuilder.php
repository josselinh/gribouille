<?php

namespace App\Models\Builders;

use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends ItemBuilder<GroupCollection>
 */
class GroupCollectionBuilder extends ItemBuilder
{
    /**
     * The collections that search engines may index: public ones showing public groups.
     */
    public function indexable(): static
    {
        return $this->visibleTo(null)->whereHas('wordGroups', fn (WordGroupBuilder $query) => $query->visibleTo(null));
    }

    /**
     * The collections the user can add the group to (in its language), with what the picker of the group page
     * shows: creator, number of groups, `is_favorite` and whether the collection already contains the group
     * (`contains_word_group`).
     */
    public function targetsFor(User $user, WordGroup $wordGroup): static
    {
        return $this->acceptingContributionsFrom($user)
            ->inLanguage($wordGroup->language)
            ->with('creator')
            ->withCount('wordGroups')
            ->withIsFavorite($user)
            ->withExists(['wordGroups as contains_word_group' => fn (Builder $query) => $query->whereKey($wordGroup->getKey())]);
    }
}
