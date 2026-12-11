<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterForGameRequest;
use App\Models\Game;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The current user's registration for a game: registering with the reminders they want, changing them, leaving.
 */
class GameRegistrationController extends Controller
{
    /**
     * Registers the user; a 422 when the last seat was taken meanwhile.
     */
    public function store(RegisterForGameRequest $request, Game $game): JsonResponse
    {
        if (! $game->register($request->user(), $request->reminder())) {
            throw ValidationException::withMessages(['game' => __('games.full')]);
        }

        return response()->json(['data' => $this->registration($request, $game)], 201);
    }

    public function update(RegisterForGameRequest $request, Game $game): JsonResponse
    {
        $game->changeReminder($request->user(), $request->reminder());

        return response()->json(['data' => $this->registration($request, $game)]);
    }

    /**
     * Leaves the game; the organizer learns it in the next digest of the registrations (`Game::unregister()`).
     */
    public function destroy(Request $request, Game $game): Response
    {
        Gate::authorize('unregister', $game);

        $game->unregister($request->user());

        return response()->noContent();
    }

    /**
     * The reminder of the user's registration.
     *
     * @return array{reminder: ?string}
     */
    private function registration(RegisterForGameRequest $request, Game $game): array
    {
        return ['reminder' => $game->registrationOf($request->user())?->reminder?->value];
    }
}
