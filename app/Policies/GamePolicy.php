<?php

namespace App\Policies;

use App\Models\Game;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Auth\Access\Response;

/**
 * Games: their organizer manages them (link, cancellation, rescheduling, deletion); the users who can see their group or
 * collection register. A game the user cannot see answers 404, like its resource.
 */
class GamePolicy
{
    /**
     * Its organizer, and whoever can see its group or collection (guests included when it is public).
     */
    public function view(?User $user, Game $game): Response
    {
        return $game->isVisibleTo($user) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Favoriting requires being able to see the game. Removing a favorite is always allowed.
     */
    public function favorite(User $user, Game $game): Response
    {
        return $this->view($user, $game);
    }

    /**
     * Anyone who can see the group or collection plans games on it, when others than its creator may see it (see
     * HasGames::allowsGames()). The number of games a user organizes at once is limited by the request.
     */
    public function create(User $user, WordGroup|GroupCollection $resource): Response
    {
        if (! $resource->isVisibleTo($user)) {
            return Response::denyAsNotFound();
        }

        return $resource->allowsGames() ? Response::allow() : Response::deny(__('games.not_allowed_on_private_item'));
    }

    /**
     * Whoever can see the game and is not registered yet, while it accepts registrations and has seats left.
     */
    public function register(User $user, Game $game): Response
    {
        return match (true) {
            ! $game->isVisibleTo($user) => Response::denyAsNotFound(),
            $game->isPlayedBy($user) => Response::deny(__('games.already_registered')),
            ! $game->acceptsRegistrations() => Response::deny(__('games.registrations_closed')),
            ! $game->hasSeatsLeft() => Response::deny(__('games.full')),
            default => Response::allow(),
        };
    }

    /**
     * A player, the organizer included, chooses their reminders while the game is still to be played.
     */
    public function updateRegistration(User $user, Game $game): Response
    {
        return match (true) {
            ! $game->isVisibleTo($user) => Response::denyAsNotFound(),
            ! $game->isPlayedBy($user) => Response::deny(__('games.not_registered')),
            ! $game->isActive() => Response::deny(__('games.not_active')),
            default => Response::allow(),
        };
    }

    /**
     * A player other than the organizer leaves the game until it is over.
     */
    public function unregister(User $user, Game $game): Response
    {
        return match (true) {
            ! $game->isVisibleTo($user) => Response::denyAsNotFound(),
            $game->isOrganizedBy($user) => Response::deny(__('games.organizer_stays')),
            ! $game->isPlayedBy($user) => Response::deny(__('games.not_registered')),
            $game->isOver() => Response::deny(__('games.not_active')),
            default => Response::allow(),
        };
    }

    /**
     * The organizer publishes the link of the room from shortly before the start until the end, unless the game is
     * cancelled or suspended.
     */
    public function publishLink(User $user, Game $game): Response
    {
        return match (true) {
            ! $game->isVisibleTo($user) => Response::denyAsNotFound(),
            ! $game->isOrganizedBy($user) => Response::deny(__('games.organizer_only')),
            $game->isCancelled() || $game->isSuspended() => Response::deny(__('games.not_active')),
            ! $game->isLinkTime() => Response::deny(__('games.link_not_yet', ['minutes' => Game::LINK_OPENS_MINUTES_BEFORE])),
            default => Response::allow(),
        };
    }

    /**
     * The organizer cancels a game still to be played, or reschedules it (which cancels it and creates another one).
     */
    public function cancel(User $user, Game $game): Response
    {
        return match (true) {
            ! $game->isVisibleTo($user) => Response::denyAsNotFound(),
            ! $game->isOrganizedBy($user) => Response::deny(__('games.organizer_only')),
            ! $game->isActive() => Response::deny(__('games.not_active')),
            default => Response::allow(),
        };
    }

    public function reschedule(User $user, Game $game): Response
    {
        return $this->cancel($user, $game);
    }

    /**
     * The organizer deletes a game in any state.
     */
    public function delete(User $user, Game $game): Response
    {
        return match (true) {
            ! $game->isVisibleTo($user) => Response::denyAsNotFound(),
            ! $game->isOrganizedBy($user) => Response::deny(__('games.organizer_only')),
            default => Response::allow(),
        };
    }
}
