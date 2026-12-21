<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UploadGameDrawingRequest;
use App\Http\Requests\UploadImpostorDrawingRequest;
use App\Models\Game;
use App\Models\GameGuessingTurn;
use App\Models\GameImpostorRound;
use App\Models\GameTelephoneStep;
use App\Services\GamePlays\TelephoneEngine;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The drawings of the turns of a play, kept for its gallery: sent once by the drawer's device when their turn is over,
 * stored out of the public folder and shown to whoever may see the room, guests included once the play is over (see
 * `GamePolicy::viewPlay()`); never those of the turns cancelled by reports.
 */
class GameDrawingController extends Controller
{
    /** The disk and folder of the drawings, one folder per game (see `PruneGameDrawings`). */
    public const string DISK = 'local';

    public const string FOLDER = 'game-drawings';

    public function show(Game $game, GameGuessingTurn $turn): StreamedResponse
    {
        Gate::authorize('viewPlay', $game);
        $this->ensureTurnOf($game, $turn);
        abort_if($turn->drawing_path === null, 404);

        return Storage::disk(self::DISK)->response($turn->drawing_path, null, [
            'Content-Type' => str_ends_with($turn->drawing_path, '.png') ? 'image/png' : 'image/webp',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /**
     * Keeps the drawing of the drawer's ended turn, once.
     */
    public function store(UploadGameDrawingRequest $request, Game $game, GameGuessingTurn $turn): Response
    {
        $this->ensureTurnOf($game, $turn);
        if (! $turn->isEnded() || $turn->isReported() || $turn->word === null || ! $turn->isDrawnBy($request->user()) || $turn->drawing_path !== null) {
            throw ValidationException::withMessages(['drawing' => __('games.play.drawing_refused')]);
        }

        $extension = $request->file('drawing')->guessExtension() === 'png' ? 'png' : 'webp';
        $path = $request->file('drawing')->storeAs(self::FOLDER."/{$game->id}", "{$turn->id}.{$extension}", self::DISK);
        $turn->update(['drawing_path' => $path]);

        return response()->noContent();
    }

    /**
     * Streams a Telephone step drawing to authorized viewers: anyone who can see the room once the play ends, or
     * during play only its author, the describer currently prompted with it, or after it has been revealed.
     */
    public function showTelephoneStep(Request $request, Game $game, GameTelephoneStep $step): StreamedResponse
    {
        Gate::authorize('viewPlay', $game);
        $step->loadMissing('chain.round.play');
        $play = $step->chain->round->play;
        abort_unless($play->game_id === $game->getKey(), 404);
        abort_if($step->drawing_path === null || $step->is_hidden, 404);

        if (! $play->isEnded()) {
            $user = $request->user();
            abort_if($user === null, 403);
            abort_unless(app(TelephoneEngine::class)->canUserViewStep($play, $step, $user), 403);
        }

        return Storage::disk(self::DISK)->response($step->drawing_path, null, [
            'Content-Type' => str_ends_with($step->drawing_path, '.png') ? 'image/png' : 'image/webp',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /**
     * Stores the collective drawing snapshot of an Impostor round once drawing finishes (idempotent if already stored).
     */
    public function storeImpostorRound(UploadImpostorDrawingRequest $request, Game $game, GameImpostorRound $round): Response
    {
        $round->loadMissing('play');
        abort_unless($round->play->game_id === $game->getKey(), 404);
        if ($round->isDrawing() || $round->is_hidden) {
            throw ValidationException::withMessages(['drawing' => __('games.play.drawing_refused')]);
        }
        if ($round->drawing_path !== null) {
            return response()->noContent();
        }

        $extension = $request->file('drawing')->guessExtension() === 'png' ? 'png' : 'webp';
        $path = $request->file('drawing')->storeAs(self::FOLDER."/{$game->id}", "impostor-{$round->id}.{$extension}", self::DISK);
        $round->update(['drawing_path' => $path]);

        return response()->noContent();
    }

    /**
     * Streams the collective drawing of an Impostor round to anyone allowed to view the room.
     */
    public function showImpostorRound(Game $game, GameImpostorRound $round): StreamedResponse
    {
        Gate::authorize('viewPlay', $game);
        $round->loadMissing('play');
        abort_unless($round->play->game_id === $game->getKey(), 404);
        abort_if($round->drawing_path === null || $round->is_hidden, 404);

        return Storage::disk(self::DISK)->response($round->drawing_path, null, [
            'Content-Type' => str_ends_with($round->drawing_path, '.png') ? 'image/png' : 'image/webp',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    private function ensureTurnOf(Game $game, GameGuessingTurn $turn): void
    {
        abort_unless($turn->play()->where('game_id', $game->getKey())->exists(), 404);
    }
}
