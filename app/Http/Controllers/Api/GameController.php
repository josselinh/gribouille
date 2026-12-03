<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListGamesBetweenRequest;
use App\Http\Requests\PlanGameRequest;
use App\Http\Requests\PublishGameLinkRequest;
use App\Http\Requests\ScheduleGameRequest;
use App\Http\Requests\SearchGamesRequest;
use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Games: listing, planning, showing, publishing the link of the room, sharing a private game, cancelling, rescheduling
 * and deleting. Registrations have their own controller.
 */
class GameController extends Controller
{
    /**
     * The games the user can see, to come or past (not cancelled), or in some states, filtered by the user's part in
     * them and their favorites (see `SearchGamesRequest`).
     */
    public function index(SearchGamesRequest $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $games = Game::query()
            ->visibleTo($user)
            ->when(! $request->filtersByStatus(), fn ($query) => $query->notCancelled())
            ->when($request->filtersByStatus(), fn ($query) => $query->withStatuses($request->statuses()))
            ->withInvolvementOf($request->involvement(), $user)
            ->when($request->onlyFavorites(), fn ($query) => $query->whereFavoritedBy($user))
            ->inLanguages($request->languages())
            ->when(! $request->filtersByStatus(), fn ($query) => $query->inPeriod($request->period()))
            ->titleContains($request->search())
            ->with(['wordGroups', 'organizer'])
            ->withPlayersCount()
            ->withIsRegistered($user)
            ->withIsFavorite($user)
            ->orderByGameSort($request->sort(), $request->direction())
            ->paginate($request->perPage())
            ->withQueryString();

        return GameResource::collection($games);
    }

    /**
     * The games the current user can see starting within a period, not cancelled, the soonest first: the calendar of the
     * home page, without the groups.
     */
    public function between(ListGamesBetweenRequest $request): AnonymousResourceCollection
    {
        $games = Game::query()
            ->visibleTo($request->user())
            ->notCancelled()
            ->startingWithin($request->from(), $request->to())
            ->withPlayersCount()
            ->withIsRegistered($request->user())
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->limit(ListGamesBetweenRequest::MAX_GAMES)
            ->get();

        return GameResource::collection($games);
    }

    /**
     * Plans a prepared game on its groups; its organizer is registered for it.
     */
    public function store(PlanGameRequest $request): JsonResponse
    {
        $game = Game::plan($request->user(), $request->language(), $request->wordGroups()->modelKeys(), $request->gameAttributes());

        return (new GameResource($this->loadDetail($game, $request->user())))->response()->setStatusCode(201);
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
     * Cancels the game and plans the one replacing it, with the same title, visibility and groups and the new date; the
     * players of the first one are not registered for the second, but told where it is.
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

    /**
     * The share link of the private game, generated on first use, or a new one, which stops the previous one working;
     * the users who opened it keep seeing the game.
     */
    public function shareLink(Game $game): JsonResponse
    {
        return $this->shareLinkResponse($game, regenerate: false);
    }

    public function regenerateShareLink(Game $game): JsonResponse
    {
        return $this->shareLinkResponse($game, regenerate: true);
    }

    /**
     * Opening the share link of a private game: the user sees it from now on (without being registered). Answers the
     * id of the game, for the SPA to show it; 404 for a link that no longer works.
     */
    public function openShareLink(Request $request, string $token): JsonResponse
    {
        $game = Game::query()->where('share_token', $token)->firstOrFail();
        $game->grantAccessByLink($request->user());

        return response()->json(['data' => ['id' => $game->id]]);
    }

    private function shareLinkResponse(Game $game, bool $regenerate): JsonResponse
    {
        Gate::authorize('share', $game);

        $token = $regenerate ? $game->regenerateShareToken() : $game->ensureShareToken();

        return response()->json(['data' => ['url' => url("/share/games/{$token}")]]);
    }

    /**
     * What the page of a game shows: its groups (those the user can see), its organizer and its players, in the order
     * they registered.
     */
    private function loadDetail(Game $game, ?User $user): Game
    {
        $game->loadIsFavorite($user);

        return $game->load([
            'wordGroups',
            'organizer',
            'players' => fn ($query) => $query->orderBy('game_registrations.created_at'),
        ])->loadCount('players');
    }
}
