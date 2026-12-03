<?php

namespace App\Policies;

use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Auth\Access\Response;

class GroupCollectionPolicy
{
    /**
     * A collection is visible to everyone when public, to its creator only when private.
     * Other users and guests (null) get a 404 so that they cannot tell whether a private collection exists.
     */
    public function view(?User $user, GroupCollection $groupCollection): Response
    {
        return $groupCollection->isVisibleTo($user) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Anyone who can see a collection can copy it, with the groups they can see, into a collection of their own.
     */
    public function duplicate(User $user, GroupCollection $groupCollection): Response
    {
        return $this->view($user, $groupCollection);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, GroupCollection $groupCollection): bool
    {
        return $groupCollection->isCreatedBy($user);
    }

    public function delete(User $user, GroupCollection $groupCollection): bool
    {
        return $groupCollection->isCreatedBy($user);
    }

    /**
     * The creator can always add groups; other users too, while the collection is open to contributions: everyone
     * when it is public and open to everyone, its members whose type of sharing allows it otherwise.
     */
    public function addWordGroup(User $user, GroupCollection $groupCollection): Response
    {
        if (! $groupCollection->isVisibleTo($user)) {
            return Response::denyAsNotFound();
        }

        return $groupCollection->acceptsContributionFrom($user)
            ? Response::allow()
            : Response::deny(__('group_collections.'.$groupCollection->contributionDenialKey()));
    }

    /**
     * A user who can add groups to the collection can add any group they can see, including public groups
     * of other users and their own private groups (hidden from the other viewers, who can request access).
     */
    public function attachWordGroup(User $user, GroupCollection $groupCollection, WordGroup $wordGroup): bool
    {
        return $groupCollection->acceptsContributionFrom($user) && $wordGroup->isVisibleTo($user);
    }

    /**
     * The creator can remove any group; a contributor only the groups they added, while the collection
     * is open to contributions. Uses the group's pivot when it was loaded through the collection.
     */
    public function detachWordGroup(User $user, GroupCollection $groupCollection, WordGroup $wordGroup): bool
    {
        if ($groupCollection->isCreatedBy($user)) {
            return true;
        }

        $pivot = $wordGroup->relationLoaded('pivot') && $wordGroup->pivot->group_collection_id === $groupCollection->getKey()
            ? $wordGroup->pivot
            : $groupCollection->wordGroups()->whereKey($wordGroup->getKey())->first()?->pivot;

        return $pivot !== null && $groupCollection->allowsChangingContributionOf($user, $pivot->added_by);
    }

    /**
     * Whether the user changes or removes every contribution (every group), not only their own: the creator,
     * and members with a full sharing while the item is open to contributions.
     */
    public function manageContributions(User $user, GroupCollection $groupCollection): bool
    {
        return $groupCollection->allowsChangingEveryContribution($user);
    }

    /**
     * Favoriting requires being able to see the item. Removing a favorite is always allowed.
     */
    public function favorite(User $user, GroupCollection $groupCollection): Response
    {
        return $this->view($user, $groupCollection);
    }

    /**
     * Only the creator can share the item while it is private, or public and open to contributions from its members
     * only (get or regenerate its access request link).
     */
    public function share(User $user, GroupCollection $groupCollection): bool
    {
        return $groupCollection->isCreatedBy($user) && $groupCollection->isShareable();
    }

    /**
     * Only the creator sees and decides the access requests, and revokes access.
     */
    public function manageAccess(User $user, GroupCollection $groupCollection): bool
    {
        return $groupCollection->isCreatedBy($user);
    }

    /**
     * A member (accepted through the share link) can leave the item, giving up the access it gave them. A
     * private item the user cannot see answers 404.
     */
    public function leave(User $user, GroupCollection $groupCollection): Response
    {
        if (! $groupCollection->isVisibleTo($user)) {
            return Response::denyAsNotFound();
        }

        return $groupCollection->isMember($user) ? Response::allow() : Response::deny(__('group_collections.not_a_member'));
    }
}
