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
        if (! $game->register($request->user(), $request->remindsDayBefore(), $request->remindsHourBefore())) {
            throw ValidationException::withMessages(['game' => __('games.full')]);
        }

        return response()->json(['data' => $this->registration($request, $game)], 201);
    }

    public function update(RegisterForGameRequest $request, Game $game): JsonResponse
    {
        $game->updateReminders($request->user(), $request->remindsDayBefore(), $request->remindsHourBefore());

        return response()->json(['data' => $this->registration($request, $game)]);
    }

    /**
     * Leaves the game; the organizer is not told.
     */
    public function destroy(Request $request, Game $game): Response
    {
        Gate::authorize('unregister', $game);

        $game->players()->detach($request->user()->getKey());

        return response()->noContent();
    }

    /**
     * @return array{remind_day_before: bool, remind_hour_before: bool}
     */
    private function registration(RegisterForGameRequest $request, Game $game): array
    {
        $registration = $game->registrationOf($request->user());

        return [
            'remind_day_before' => (bool) $registration?->remind_day_before,
            'remind_hour_before' => (bool) $registration?->remind_hour_before,
        ];
    }
}
