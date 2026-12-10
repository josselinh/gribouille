<?php

namespace App\Policies;

use App\Enums\GameLocation;
use App\Models\Game;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Games: their organizer manages them (link of the room, share link, edition, cancellation, rescheduling, deletion once over); the users
 * who can see them register. A game the user cannot see answers 404.
 */
class GamePolicy
{
    /**
     * Everyone when it is public (guests included); otherwise its organizer, its players and its viewers.
     */
    public function view(?User $user, Game $game): Response
    {
        return $game->isVisibleTo($user) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Any verified user plans games, on groups they can see (checked by the request, as is the number of games they
     * organize at once).
     */
    public function create(User $user): Response
    {
        return Response::allow();
    }

    /**
     * The organizer shares the link of a private game not cancelled: to join it while it is to be played and has seats
     * left (not while it is full; the link already sent keeps working, should a seat free up), to see it, its ranking
     * and gallery included, once over.
     */
    public function share(User $user, Game $game): Response
    {
        $response = $this->manageViewers($user, $game);

        return $response->allowed() && ! $game->isOver() && ! $game->hasSeatsLeft() ? Response::deny(__('games.full')) : $response;
    }

    /**
     * The organizer of a private game not cancelled manages its share list, the users who see it, and takes it away
     * from them, before or after it is played.
     */
    public function manageViewers(User $user, Game $game): Response
    {
        return match (true) {
            ! $game->isVisibleTo($user) => Response::denyAsNotFound(),
            ! $game->isOrganizedBy($user) => Response::deny(__('games.organizer_only')),
            ! $game->isPrivate() => Response::deny(__('games.share_public')),
            $game->isCancelled() => Response::deny(__('games.not_active')),
            default => Response::allow(),
        };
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
     * A player, the organizer included, joins the room of a game played on Gribouille unless it is cancelled (see the
     * `games.{game}.play` channel) or they were excluded from it (410, which their page tells apart).
     */
    public function play(User $user, Game $game): Response
    {
        return match (true) {
            ! $game->isVisibleTo($user) => Response::denyAsNotFound(),
            ! $game->isPlayedBy($user) => Response::deny(__('games.not_registered')),
            $game->location !== GameLocation::Gribouille, $game->isCancelled() => Response::deny(__('games.not_active')),
            $game->play?->hasExcluded($user) === true => Response::denyWithStatus(410, __('games.play.excluded')),
            default => Response::allow(),
        };
    }

    /**
     * Whoever sees a game played on Gribouille watches its room, registered or not, unless it is cancelled or they were
     * excluded from it, as a player or as a spectator (410, which their page tells apart). A player may also watch it,
     * on another screen.
     */
    public function watch(User $user, Game $game): Response
    {
        return match (true) {
            ! $game->isVisibleTo($user) => Response::denyAsNotFound(),
            $game->location !== GameLocation::Gribouille, $game->isCancelled() => Response::deny(__('games.not_active')),
            $game->play?->hasExcluded($user) === true => Response::denyWithStatus(410, __('games.play.excluded')),
            $game->play?->hasExcludedSpectator($user) === true => Response::denyWithStatus(410, __('games.play.excluded_spectator')),
            default => Response::allow(),
        };
    }

    /**
     * The organizer opens the room of a game played on Gribouille from shortly before its start until its end, unless it
     * is cancelled or the room already is (it also opens by itself, see `ManageGameRooms`).
     */
    public function openPlay(User $user, Game $game): Response
    {
        return match (true) {
            ! $game->isVisibleTo($user) => Response::denyAsNotFound(),
            ! $game->isOrganizedBy($user) => Response::deny(__('games.organizer_only')),
            $game->location !== GameLocation::Gribouille, ! $game->isActive() => Response::deny(__('games.not_active')),
            now()->lt($game->linkOpensAt()) => Response::deny(__('games.play.too_early', ['minutes' => Game::LINK_OPENS_MINUTES_BEFORE])),
            $game->play()->exists() => Response::deny(__('games.play.already_open')),
            default => Response::allow(),
        };
    }

    /**
     * The organizer launches, pauses, resumes or ends the play of its room while it is open (launching it also needs two
     * players and words, checked by `GamePlay::canLaunch()`).
     */
    public function managePlay(User $user, Game $game): Response
    {
        $response = $this->play($user, $game);

        return match (true) {
            $response->denied() => $response,
            ! $game->isOrganizedBy($user) => Response::deny(__('games.organizer_only')),
            $game->play === null || $game->play->isEnded() => Response::deny(__('games.play.not_open')),
            default => Response::allow(),
        };
    }

    /**
     * The state of the room: its players while it is open; once its play is over, whoever sees the game (its ranking and
     * gallery).
     */
    public function viewPlay(User $user, Game $game): Response
    {
        if ($game->play?->isEnded() && $game->isVisibleTo($user)) {
            return Response::allow();
        }

        return $this->play($user, $game);
    }

    /**
     * The organizer publishes the link of the room of a game played elsewhere, from its planning until its end, unless
     * it is cancelled; the players only see it from shortly before the start.
     */
    public function publishLink(User $user, Game $game): Response
    {
        return match (true) {
            ! $game->isVisibleTo($user) => Response::denyAsNotFound(),
            ! $game->isOrganizedBy($user) => Response::deny(__('games.organizer_only')),
            $game->location === GameLocation::Gribouille, $game->isCancelled(), $game->isOver() => Response::deny(__('games.not_active')),
            default => Response::allow(),
        };
    }

    /**
     * The organizer cancels a game still to be played, edits it, or reschedules it (which cancels it and creates
     * another one).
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

    /**
     * The organizer edits the game until it ends (once started, its date, place and rules stay as they are).
     */
    public function update(User $user, Game $game): Response
    {
        return $this->cancel($user, $game);
    }

    /**
     * The organizer changes the visibility of a game not cancelled, once over too.
     */
    public function changeVisibility(User $user, Game $game): Response
    {
        return match (true) {
            ! $game->isVisibleTo($user) => Response::denyAsNotFound(),
            ! $game->isOrganizedBy($user) => Response::deny(__('games.organizer_only')),
            $game->isCancelled() => Response::deny(__('games.not_active')),
            default => Response::allow(),
        };
    }

    /**
     * The organizer reschedules the game until it starts.
     */
    public function reschedule(User $user, Game $game): Response
    {
        $response = $this->cancel($user, $game);

        return $response->allowed() && $game->hasStarted() ? Response::deny(__('games.started')) : $response;
    }

    /**
     * The organizer deletes a game at any time, in any state: its players are told while it is still to be played (see
     * `Game::notifyDeletion()`); cancelling it instead keeps it shown as cancelled.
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
