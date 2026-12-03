<?php

namespace App\Models\Concerns;

use App\Models\User;

/**
 * The "open to contributions" option of a group (others add words) or a collection (others add groups),
 * used with HasVisibility and Shareable. Its creator always manages the content. When the option is on,
 * the users allowed to contribute add to it and manage their own contributions; when it is off, their
 * contributions are kept but only the creator can change them.
 *
 * On a private item, the contributors are its members whose type of sharing allows it (not a view sharing). On a
 * public item, `contributions_members_only` restricts the contributions to such members: the users the creator
 * accepted through the share link; otherwise everyone contributes.
 *
 * @property bool $accepts_contributions
 * @property bool $contributions_members_only
 */
trait AcceptsContributions
{
    /**
     * Whether the item is public, open to contributions, but only from its members.
     */
    public function restrictsContributionsToMembers(): bool
    {
        return $this->accepts_contributions && $this->contributions_members_only && ! $this->isPrivate();
    }

    /**
     * Whether the user can add content (words or groups) to the item.
     */
    public function acceptsContributionFrom(User $user): bool
    {
        return $this->isCreatedBy($user) || $this->isContributor($user);
    }

    /**
     * Whether the user can change or remove every contribution, whoever made it: the creator always can, a
     * member with a full sharing (see Shareable::sharesFullyWith()) while the item is open to them.
     */
    public function allowsChangingEveryContribution(User $user): bool
    {
        return $this->isCreatedBy($user)
            || ($this->isContributor($user) && $this->sharesFullyWith($user));
    }

    /**
     * Whether the user can change or remove a contribution made by the given user (null when that user
     * was deleted): the creator always can, a member with a full sharing any of them and another contributor
     * only their own, while the item is open to them.
     */
    public function allowsChangingContributionOf(User $user, ?string $contributorId): bool
    {
        return $this->allowsChangingEveryContribution($user)
            || ($contributorId === $user->getKey() && $this->isContributor($user));
    }

    /**
     * Whether the item is open to contributions from the user, who is not necessarily its creator: everyone on a
     * public item open to everyone, a member whose type of sharing allows it otherwise.
     */
    private function isContributor(User $user): bool
    {
        if (! $this->accepts_contributions) {
            return false;
        }
        if (! $this->isPrivate() && ! $this->contributions_members_only) {
            return true;
        }

        return $this->shareTypeOf($user)?->allowsContributing() ?? false;
    }

    /**
     * Why the user, who sees the item, cannot contribute to it: the translation key of the reason, in the
     * `word_groups` or `group_collections` file.
     */
    public function contributionDenialKey(): string
    {
        return match (true) {
            ! $this->accepts_contributions => 'contributions_closed',
            $this->restrictsContributionsToMembers() => 'contributions_members_only',
            default => 'contributions_view_only',
        };
    }

    protected function initializeAcceptsContributions(): void
    {
        $this->mergeCasts([
            'accepts_contributions' => 'boolean',
            'contributions_members_only' => 'boolean',
        ]);
    }
}
