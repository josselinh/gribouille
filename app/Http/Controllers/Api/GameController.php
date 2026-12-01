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
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Games planned on groups and collections: listing, planning, showing, publishing the link of the room, cancelling,
 * rescheduling and deleting. Registrations have their own controller.
 */
class GameController extends Controller
{
    /**
     * The games the user can see, to come or past: every game neither cancelled nor suspended, or the user's own in
     * every state, those of one group or collection in every state.
     */
    public function index(SearchGamesRequest $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $resource = $request->resource();

        $games = Game::query()
            ->visibleTo($user)
            ->when($resource, fn ($query, WordGroup|GroupCollection $resource) => $query->playedOn($resource))
            ->when($resource === null, fn ($query) => $query->inGameScope($request->scope(), $user))
            ->inLanguage($request->language())
            ->inPeriod($request->period())
            ->resourceNameContains($request->search())
            ->with(['wordGroup', 'groupCollection', 'organizer'])
            ->withPlayersCount()
            ->withIsRegistered($user)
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

    public function show(Game $game): GameResource
    {
        Gate::authorize('view', $game);

        return new GameResource($this->loadDetail($game));
    }

    /**
     * Publishes (or replaces) the link of the Skribbl.io room, shown to the players while the game is on.
     */
    public function publishLink(PublishGameLinkRequest $request, Game $game): GameResource
    {
        $game->forceFill(['skribbl_url' => $request->validated('url')])->save();

        return new GameResource($this->loadDetail($game));
    }

    /**
     * Cancels a game still to be played; it stays listed as cancelled.
     */
    public function cancel(Game $game): GameResource
    {
        Gate::authorize('cancel', $game);

        $game->forceFill(['cancelled_at' => now()])->save();

        return new GameResource($this->loadDetail($game));
    }

    /**
     * Cancels the game and plans the one replacing it, on the same group or collection, with the new date; the players
     * of the first one are not registered for the second.
     */
    public function reschedule(ScheduleGameRequest $request, Game $game): JsonResponse
    {
        $newGame = DB::transaction(function () use ($request, $game): Game {
            $newGame = $this->createGame($request->user(), $game->resource(), $request->gameAttributes());
            $game->forceFill(['cancelled_at' => now(), 'rescheduled_to_id' => $newGame->getKey()])->save();

            return $newGame;
        });

        return (new GameResource($this->loadDetail($newGame)))->response()->setStatusCode(201);
    }

    public function destroy(Game $game): Response
    {
        Gate::authorize('delete', $game);

        $game->delete();

        return response()->noContent();
    }

    private function schedule(ScheduleGameRequest $request, WordGroup|GroupCollection $resource): JsonResponse
    {
        $game = DB::transaction(fn (): Game => $this->createGame($request->user(), $resource, $request->gameAttributes()));

        return (new GameResource($this->loadDetail($game)))->response()->setStatusCode(201);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createGame(User $organizer, WordGroup|GroupCollection $resource, array $attributes): Game
    {
        $game = $resource->games()->make($attributes);
        $game->forceFill(['organizer_id' => $organizer->getKey(), 'language' => $resource->language])->save();
        $game->players()->attach($organizer->getKey());

        return $game;
    }

    /**
     * What the page of a game shows: its resource, its organizer and its players (those who can still see the
     * resource), in the order they registered.
     */
    private function loadDetail(Game $game): Game
    {
        return $game->load([
            'wordGroup',
            'groupCollection',
            'organizer',
            'players' => fn ($query) => $query->seeingTheResourceOfTheirGame()->orderBy('game_registrations.created_at'),
        ])->loadCount(['players' => fn ($query) => $query->seeingTheResourceOfTheirGame()]);
    }
}
