<?php

namespace App\Http\Controllers\Api;

use App\Enums\Visibility;
use App\Http\Controllers\Controller;
use App\Http\Pages\IndexedLocales;
use App\Http\Requests\ListGamesRequest;
use App\Http\Requests\PlanGameRequest;
use App\Http\Requests\ScheduleGameRequest;
use App\Http\Requests\UpdateGameDetailsRequest;
use App\Http\Requests\UpdateGameRequest;
use App\Http\Requests\UpdateGameVisibilityRequest;
use App\Http\Resources\GameResource;
use App\Jobs\NotifyGameAlerts;
use App\Models\Builders\GameBuilder;
use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Games: listing, planning, showing, editing, publishing the link of the room, sharing a private game, cancelling,
 * rescheduling and deleting. Registrations have their own controller.
 */
class GameController extends Controller
{
    /**
     * The games the user can see in some states, filtered by the user's part in them and the filters of "Find a game",
     * sorted by start, seats left or players (see `ListGamesRequest`).
     */
    public function index(ListGamesRequest $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $games = Game::query()
            ->visibleTo($user)
            ->withStatuses($request->statuses())
            ->inLanguage($request->language())
            ->tap(fn (GameBuilder $query) => $request->filterGames($query))
            ->when($user !== null, fn (GameBuilder $query) => $query->with('organizer'))
            ->withPlayersCount()
            ->withIsRegistered($user)
            ->sortedBy($request->sort(), $request->direction())
            ->paginate($request->perPage())
            ->withQueryString();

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
     * Edits the title, visibility, seats, text, place, link and export settings of a game before it starts, without
     * telling its players (but of a link they can already see); its dates only change by rescheduling it.
     */
    public function update(UpdateGameRequest $request, Game $game): GameResource
    {
        $game->edit($request->gameAttributes());

        return new GameResource($this->loadDetail($game, $request->user()));
    }

    /**
     * Changes the visibility of a game, once over too, without telling its players.
     */
    public function updateVisibility(UpdateGameVisibilityRequest $request, Game $game): GameResource
    {
        $wasPrivate = $game->visibility === Visibility::Private;
        $newVisibility = $request->enum('visibility', Visibility::class);
        $game->update(['visibility' => $newVisibility]);
        if ($wasPrivate && $newVisibility === Visibility::Public && $game->cancelled_at === null && $game->scheduled_at->isFuture()) {
            NotifyGameAlerts::dispatch($game)->afterCommit();
        }

        return new GameResource($this->loadDetail($game, $request->user()));
    }

    /**
     * Edits the title, description and optionally visibility of a game in any state, once over or cancelled too,
     * without telling its players.
     */
    public function updateDetails(UpdateGameDetailsRequest $request, Game $game): GameResource
    {
        $wasPrivate = $game->visibility === Visibility::Private;
        $game->editDetails($request->detailsAttributes());
        if ($wasPrivate && $game->visibility === Visibility::Public && $game->cancelled_at === null && $game->scheduled_at->isFuture()) {
            NotifyGameAlerts::dispatch($game)->afterCommit();
        }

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
     * Transfers organization of an upcoming game to the earliest registered player and removes the previous organizer.
     */
    public function transferAndLeave(Request $request, Game $game): GameResource
    {
        Gate::authorize('transferAndLeave', $game);

        $game->transferOrganizationAndLeave();

        return new GameResource($this->loadDetail($game->fresh(), $request->user()));
    }

    /**
     * Ends a game being played, closing its room on Gribouille, without telling its players.
     */
    public function end(Request $request, Game $game): GameResource
    {
        Gate::authorize('end', $game);

        $game->end();

        return new GameResource($this->loadDetail($game, $request->user()));
    }

    /**
     * Cancels the game and plans the one replacing it, with the same groups, the new date and the details given again;
     * the players of the first one are not registered for the second, but told where it is.
     */
    public function reschedule(ScheduleGameRequest $request, Game $game): JsonResponse
    {
        $newGame = $game->reschedule($request->gameAttributes());

        return (new GameResource($this->loadDetail($newGame, $request->user())))->response()->setStatusCode(201);
    }

    /**
     * Deletes a game in any state, telling its players while it is still to be played.
     */
    public function destroy(Request $request, Game $game): Response
    {
        Gate::authorize('delete', $game);

        DB::transaction(function () use ($request, $game): void {
            $game->notifyDeletion($request->user());
            $game->delete();
        });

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
     * The share list of the private game, for its organizer.
     */
    public function viewers(Game $game): JsonResponse
    {
        Gate::authorize('manageViewers', $game);

        return response()->json(['data' => $game->revocableViewers()->map(fn (User $viewer): array => [
            'id' => $viewer->id,
            'name' => $viewer->name,
            'granted_at' => $viewer->pivot->created_at?->toIso8601String(),
        ])]);
    }

    /**
     * Takes the private game away from a user of its share list (404 for another one), unregistering them while it is
     * not over.
     */
    public function revokeViewer(Game $game, User $user): Response
    {
        Gate::authorize('manageViewers', $game);

        $game->revokeViewer($user);

        return response()->noContent();
    }

    /**
     * Opening the share link of a private game: the user sees it from now on (without being registered). Answers the
     * id of the game, for the SPA to show it; 404 for a link that no longer works.
     */
    public function openShareLink(Request $request, string $token): JsonResponse
    {
        $game = Game::query()->where('share_token', $token)->firstOrFail();
        $game->grantAccessByLink($request->user());

        return response()->json(['data' => ['id' => $game->id, 'language' => $game->language->value]]);
    }

    private function shareLinkResponse(Game $game, bool $regenerate): JsonResponse
    {
        Gate::authorize('share', $game);

        $token = $regenerate ? $game->regenerateShareToken() : $game->ensureShareToken();

        return response()->json(['data' => ['url' => IndexedLocales::urlIn("/share/games/{$token}", $game->language)]]);
    }

    /**
     * What the page of a game shows: its groups (those the user can see, with their creator, their number of words and
     * whether the user made them a favorite), its organizer and its players, in the order they registered.
     */
    private function loadDetail(Game $game, ?User $user): Game
    {
        return $game->load([
            'wordGroups' => fn (BelongsToMany $query) => $query->with('creator')->withCount('words')->withIsFavorite($user),
            'organizer',
            'players' => fn ($query) => $query->orderBy('game_registrations.created_at'),
            'play',
        ])->loadCount('players');
    }
}
