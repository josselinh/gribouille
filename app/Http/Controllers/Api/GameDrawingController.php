<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UploadGameDrawingRequest;
use App\Models\Game;
use App\Models\GameGuessingTurn;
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

    private function ensureTurnOf(Game $game, GameGuessingTurn $turn): void
    {
        abort_unless($turn->play()->where('game_id', $game->getKey())->exists(), 404);
    }
}
