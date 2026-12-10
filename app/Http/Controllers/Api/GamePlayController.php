<?php

namespace App\Http\Controllers\Api;

use App\Enums\GamePlayEndReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChooseGameWordRequest;
use App\Http\Requests\ReportGameDrawingRequest;
use App\Http\Requests\SendGameCommentRequest;
use App\Http\Requests\SendGameMessageRequest;
use App\Http\Resources\GamePlayResource;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\GameTurn;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The room of a game played on Gribouille and its play (see `GamePlay`): opened, launched, paused and ended by the
 * organizer;
 * its players tell it they are there, pick their word, guess and chat, exclude a player (the organizer) or vote to, and
 * report a drawing; its spectators tell it they watch it and comment, the organizer excluding one. Each answer is the
 * state of the room as the user sees it, as a player or as a spectator.
 */
class GamePlayController extends Controller
{
    /**
     * The state of the room: for its players while it is open, for whoever sees the game once its play is over.
     */
    public function show(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('viewPlay', $game);

        return new GamePlayResource($this->playOf($game));
    }

    /**
     * The organizer opens the room, from shortly before the start.
     */
    public function store(Request $request, Game $game): JsonResponse
    {
        Gate::authorize('openPlay', $game);

        return (new GamePlayResource(GamePlay::open($game)))->response()->setStatusCode(201);
    }

    /**
     * The organizer launches the play, once two players are in the room.
     */
    public function start(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('managePlay', $game);

        $play = $this->playOf($game);
        if (! $play->launchByOrganizer()) {
            throw ValidationException::withMessages([
                'play' => $play->words()->exists() ? __('games.play.cannot_launch') : __('games.play.no_words'),
            ]);
        }

        return new GamePlayResource($play);
    }

    /**
     * The organizer ends the play, closing the room.
     */
    public function end(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('managePlay', $game);

        $play = $this->playOf($game);
        $play->finish(GamePlayEndReason::Organizer);

        return new GamePlayResource($play);
    }

    /**
     * The organizer pauses the play: its time stands still, and only they speak.
     */
    public function pause(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('managePlay', $game);

        $play = $this->playOf($game);
        if (! $play->pause()) {
            throw ValidationException::withMessages(['play' => __('games.play.cannot_pause')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * The organizer resumes the play they paused.
     */
    public function resume(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('managePlay', $game);

        $play = $this->playOf($game);
        if (! $play->resume()) {
            throw ValidationException::withMessages(['play' => __('games.play.not_paused')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * Any player freezes the time of the play, in development only (404 elsewhere).
     */
    public function freeze(Request $request, Game $game): GamePlayResource
    {
        abort_unless(app()->isLocal(), 404);
        Gate::authorize('play', $game);

        $play = $this->openPlayOf($game);
        if (! $play->freeze()) {
            throw ValidationException::withMessages(['play' => __('games.play.cannot_freeze')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * The time of the play goes on, in development only (404 elsewhere).
     */
    public function unfreeze(Request $request, Game $game): GamePlayResource
    {
        abort_unless(app()->isLocal(), 404);
        Gate::authorize('play', $game);

        $play = $this->openPlayOf($game);
        if (! $play->unfreeze()) {
            throw ValidationException::withMessages(['play' => __('games.play.not_frozen')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * The player's device tells the room they are there, on arrival and then every few seconds.
     */
    public function markPresent(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('play', $game);

        $play = $this->openPlayOf($game);
        $play->markPresent($request->user());

        return new GamePlayResource($play);
    }

    /**
     * The player left the room.
     */
    public function markAbsent(Request $request, Game $game): Response
    {
        Gate::authorize('play', $game);

        $game->play?->markAbsent($request->user());

        return response()->noContent();
    }

    /**
     * The spectator's screen tells the room they watch it, on arrival and then every few seconds.
     */
    public function watch(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('watch', $game);

        $play = $this->openPlayOf($game);
        $play->markWatching($request->user());

        return GamePlayResource::forSpectator($play);
    }

    /**
     * The spectator stopped watching the room.
     */
    public function stopWatching(Request $request, Game $game): Response
    {
        Gate::authorize('watch', $game);

        $game->play?->stopWatching($request->user());

        return response()->noContent();
    }

    /**
     * A comment of a spectator: the answer tells whether it was shown (`outcome`).
     */
    public function comment(SendGameCommentRequest $request, Game $game): JsonResponse
    {
        $play = $this->openPlayOf($game);
        $result = $play->comment($request->user(), $request->validated('text'));

        return response()->json([
            'outcome' => $result['outcome']->value,
            'play' => GamePlayResource::forSpectator($play)->resolve($request),
        ]);
    }

    /**
     * The organizer excludes a spectator from the room.
     */
    public function excludeSpectator(Request $request, Game $game, User $user): GamePlayResource
    {
        Gate::authorize('managePlay', $game);

        $play = $this->openPlayOf($game);
        if (! $play->excludeSpectatorBy($request->user(), $user)) {
            throw ValidationException::withMessages(['user' => __('games.play.cannot_exclude_spectator')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * A device saw a deadline pass: whatever is due is applied.
     */
    public function progress(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('play', $game);

        $play = $this->playOf($game);
        $play->progress();

        return new GamePlayResource($play);
    }

    /**
     * The drawer picks the word of their turn.
     */
    public function choose(ChooseGameWordRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if (! $play->choose($request->user(), $request->validated('word_id'))) {
            throw ValidationException::withMessages(['word_id' => __('games.play.not_choosing')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * A guess, or a message of the chat: the answer tells which (`outcome`), with the points scored and the word when
     * it was found.
     */
    public function say(SendGameMessageRequest $request, Game $game): JsonResponse
    {
        $play = $this->openPlayOf($game);
        $result = $play->say($request->user(), $request->validated('text'));

        return response()->json([
            ...$result,
            'outcome' => $result['outcome']->value,
            'play' => (new GamePlayResource($play))->resolve($request),
        ]);
    }

    /**
     * The organizer excludes a player from the room; another player votes to (see `GamePlay::excludeBy()`).
     */
    public function exclude(Request $request, Game $game, User $user): GamePlayResource
    {
        Gate::authorize('play', $game);

        $play = $this->openPlayOf($game);
        if (! $play->excludeBy($request->user(), $user)) {
            throw ValidationException::withMessages(['user' => __('games.play.cannot_exclude')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * The player takes back their vote to exclude another one.
     */
    public function withdrawExclusionVote(Request $request, Game $game, User $user): GamePlayResource
    {
        Gate::authorize('play', $game);

        $play = $this->openPlayOf($game);
        $play->withdrawExclusionVote($request->user(), $user);

        return new GamePlayResource($play);
    }

    /**
     * A player reports the drawing of the turn being drawn, with a copy of it (see `GamePlay::report()`).
     */
    public function report(ReportGameDrawingRequest $request, Game $game, GameTurn $turn): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if (! $play->report($request->user(), $turn, $request->file('drawing'))) {
            throw ValidationException::withMessages(['drawing' => __('games.play.cannot_report')]);
        }

        return new GamePlayResource($play);
    }

    private function playOf(Game $game): GamePlay
    {
        return $game->play ?? abort(404, __('games.play.not_open'));
    }

    /**
     * The play of the room, still open (409 once over).
     */
    private function openPlayOf(Game $game): GamePlay
    {
        $play = $this->playOf($game);
        abort_if($play->isEnded(), 409, __('games.play.not_open'));

        return $play;
    }
}
