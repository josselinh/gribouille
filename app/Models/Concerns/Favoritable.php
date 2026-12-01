<?php

namespace App\Models\Concerns;

use App\Models\User;
use App\Notifications\ItemFavorited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Exposes whether a user favorited the model, as an `is_favorite` attribute computed in the same query.
 * The using model defines a `favoritedBy()` belongs-to-many relation to User and uses HasVisibility, or overrides
 * `isOwnFavorite()` and `notifyFavoritedBy()` (a game, whose owner is its organizer).
 */
trait Favoritable
{
    /**
     * How long, in seconds, the creator is not notified again when the same user favorites the item again
     * (after removing it), so that toggling the star does not flood their inbox.
     */
    private const int FAVORITED_NOTIFICATION_COOLDOWN = 86400;

    /**
     * Adds the item to the user's favorites (adding it again does nothing) and tells its creator, unless the
     * user is the creator.
     */
    public function addToFavoritesOf(User $user): void
    {
        $changes = $this->favoritedBy()->syncWithoutDetaching([$user->getKey()]);

        if ($changes['attached'] === [] || $this->isOwnFavorite($user)) {
            return;
        }

        $cooldownKey = 'favorited-notification:'.$this->getMorphClass().":{$this->getKey()}:{$user->getKey()}";
        if (Cache::add($cooldownKey, true, self::FAVORITED_NOTIFICATION_COOLDOWN)) {
            $this->notifyFavoritedBy($user);
        }
    }

    /**
     * Whether the user owns the item (its creator), whom favoriting it does not notify.
     */
    protected function isOwnFavorite(User $user): bool
    {
        return $this->isCreatedBy($user);
    }

    /**
     * Tells the owner of the item that the user added it to their favorites.
     */
    protected function notifyFavoritedBy(User $user): void
    {
        $this->creator->notify(new ItemFavorited($this, $user));
    }

    /**
     * Loads the `is_favorite` attribute for the given user on an already retrieved model (nothing for a guest).
     */
    public function loadIsFavorite(?User $user): static
    {
        if ($user === null) {
            return $this;
        }

        return $this->loadExists(['favoritedBy as is_favorite' => fn (Builder $query) => $query->whereKey($user->getKey())]);
    }
}
