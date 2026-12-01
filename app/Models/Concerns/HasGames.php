<?php

namespace App\Models\Concerns;

use App\Models\Builders\GameBuilder;
use App\Models\Game;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The games planned on a group or a collection, used with HasVisibility and AcceptsContributions. A game needs people to
 * play with: it can only be planned on an item that others can see, public or shareable (private and open to
 * contributions). Its games are suspended while it is not, or while their organizer can no longer see it, and resume
 * when the situation is restored.
 */
trait HasGames
{
    /**
     * @return HasMany<Game, $this>
     */
    public function games(): HasMany
    {
        return $this->hasMany(Game::class);
    }

    /**
     * Whether games can be played on the item: anyone but its creator may be able to see it.
     */
    public function allowsGames(): bool
    {
        return ! $this->isPrivate() || $this->accepts_contributions;
    }

    /**
     * Suspends the games still to be played that should be, or lifts their suspension; only those organized by the
     * given user, whose access changed, when given.
     */
    public function refreshGamesSuspension(?User $organizer = null): void
    {
        $this->games()
            ->active()
            ->when($organizer, fn (GameBuilder $query, User $organizer) => $query->organizedBy($organizer))
            ->with('organizer')
            ->get()
            ->each(function (Game $game): void {
                $game->setRelation($this instanceof WordGroup ? 'wordGroup' : 'groupCollection', $this);
                $game->refreshSuspension();
            });
    }

    /**
     * Changing who can see the item may suspend its games or let them resume. Deleting it deletes its games: their
     * players are told, except its creator, who deletes it.
     */
    protected static function bootHasGames(): void
    {
        static::deleting(function (self $item): void {
            $item->games()->active()->with(['wordGroup', 'groupCollection'])->get()
                ->each(fn (Game $game) => $game->notifyDeletion($item->creator));
        });

        static::updated(function (self $item): void {
            if ($item->wasChanged(['visibility', 'accepts_contributions'])) {
                $item->refreshGamesSuspension();
            }
        });
    }
}
