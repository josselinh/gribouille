<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PublishGameLinkRequest;
use App\Http\Requests\ScheduleGameRequest;
use App\Http\Requests\SearchGamesRequest;
use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Games planned on groups and collections: listing, planning, showing, publishing the link of the room, cancelling,
 * rescheduling and deleting. Registrations have their own controller.
 */
class GameController extends Controller
{
    /**
     * The games the user can see, to come or past (neither cancelled nor suspended, or in every state for one group or
     * collection), or in some states, filtered by the user's part in them and their favorites (see `SearchGamesRequest`).
     */
    public function index(SearchGamesRequest $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $resource = $request->resource();

        $games = Game::query()
            ->visibleTo($user)
            ->when($resource, fn ($query, WordGroup|GroupCollection $resource) => $query->playedOn($resource))
            ->when($resource === null && ! $request->filtersByStatus(), fn ($query) => $query->neitherCancelledNorSuspended())
            ->when($request->filtersByStatus(), fn ($query) => $query->withStatuses($request->statuses()))
            ->withInvolvementOf($request->involvement(), $user)
            ->when($request->onlyFavorites(), fn ($query) => $query->whereFavoritedBy($user))
            ->inLanguages($request->languages())
            ->when(! $request->filtersByStatus(), fn ($query) => $query->inPeriod($request->period()))
            ->resourceNameContains($request->search())
            ->with(['wordGroup', 'groupCollection', 'organizer'])
            ->withPlayersCount()
            ->withIsRegistered($user)
            ->withIsFavorite($user)
            ->orderByGameSort($request->sort(), $request->direction())
            ->paginate($request->perPage())
            ->withQueryString();

        return GameResource::collection($games);
    }

    /**
     * Plans a game on a group or a collection; its organizer is registered for it.
     */
    public function storeOnWordGroup(ScheduleGameRequest $request, WordGroup $wordGroup): JsonResponse
    {
        return $this->schedule($request, $wordGroup);
    }

    public function storeOnGroupCollection(ScheduleGameRequest $request, GroupCollection $groupCollection): JsonResponse
    {
        return $this->schedule($request, $groupCollection);
    }

    public function show(Request $request, Game $game): GameResource
    {
        Gate::authorize('view', $game);

        return new GameResource($this->loadDetail($game, $request->user()));
    }

    /**
     * Publishes (or replaces) the link of the Skribbl.io room, shown to the players while the game is on; they are told
     * when it changes.
     */
    public function publishLink(PublishGameLinkRequest $request, Game $game): GameResource
    {
        $game->publishLink($request->validated('url'));

        return new GameResource($this->loadDetail($game, $request->user()));
    }

    /**
     * Cancels a game still to be played, telling its players; it stays listed as cancelled.
     */
    public function cancel(Request $request, Game $game): GameResource
    {
        Gate::authorize('cancel', $game);

        $game->cancel();

        return new GameResource($this->loadDetail($game, $request->user()));
    }

    /**
     * Cancels the game and plans the one replacing it, on the same group or collection, with the new date; the players
     * of the first one are not registered for the second, but told where it is.
     */
    public function reschedule(ScheduleGameRequest $request, Game $game): JsonResponse
    {
        $newGame = $game->reschedule($request->gameAttributes());

        return (new GameResource($this->loadDetail($newGame, $request->user())))->response()->setStatusCode(201);
    }

    /**
     * Deletes a game in any state; the players of a game still to be played are told.
     */
    public function destroy(Request $request, Game $game): Response
    {
        Gate::authorize('delete', $game);

        $game->notifyDeletion($request->user());
        $game->delete();

        return response()->noContent();
    }

    private function schedule(ScheduleGameRequest $request, WordGroup|GroupCollection $resource): JsonResponse
    {
        $game = Game::plan($request->user(), $resource, $request->gameAttributes());

        return (new GameResource($this->loadDetail($game, $request->user())))->response()->setStatusCode(201);
    }

    /**
     * What the page of a game shows: its resource, its organizer and its players (those who can still see the
     * resource), in the order they registered.
     */
    private function loadDetail(Game $game, ?User $user): Game
    {
        $game->loadIsFavorite($user);

        return $game->load([
            'wordGroup',
            'groupCollection',
            'organizer',
            'players' => fn ($query) => $query->seeingTheResourceOfTheirGame()->orderBy('game_registrations.created_at'),
        ])->loadCount(['players' => fn ($query) => $query->seeingTheResourceOfTheirGame()]);
    }
}
