<?php

namespace App\Http\Controllers\Api;

use App\Enums\GamePlayEndReason;
use App\Enums\GameTeam;
use App\Http\Controllers\Controller;
use App\Http\Requests\AddInterceptClueRequest;
use App\Http\Requests\ChooseGameWordRequest;
use App\Http\Requests\ChooseInterceptTeamRequest;
use App\Http\Requests\GuessSpygridCardRequest;
use App\Http\Requests\JumpTelephoneRevealRequest;
use App\Http\Requests\ProposeInterceptMatchRequest;
use App\Http\Requests\ReorderInterceptCluesRequest;
use App\Http\Requests\ReportGameDrawingRequest;
use App\Http\Requests\SendGameCommentRequest;
use App\Http\Requests\SendGameMessageRequest;
use App\Http\Requests\SubmitImpostorGuessRequest;
use App\Http\Requests\SubmitImpostorStrokeRequest;
use App\Http\Requests\SubmitImpostorVoteRequest;
use App\Http\Requests\SubmitInterceptGuessRequest;
use App\Http\Requests\SubmitMimicClueRequest;
use App\Http\Requests\SubmitMimicGuessRequest;
use App\Http\Requests\SubmitMimicVoteRequest;
use App\Http\Requests\SubmitSpygridClueRequest;
use App\Http\Requests\SubmitTelephoneStepRequest;
use App\Http\Requests\ValidateInterceptGuessRequest;
use App\Http\Requests\VoteInterceptMatchRequest;
use App\Http\Requests\VoteInterceptWordRequest;
use App\Http\Requests\VoteTelephoneStepRequest;
use App\Http\Resources\GamePlayResource;
use App\Models\Game;
use App\Models\GameGuessingTurn;
use App\Models\GameImpostorRound;
use App\Models\GameInterceptClue;
use App\Models\GameInterceptGuess;
use App\Models\GameInterceptMatchProposal;
use App\Models\GamePlay;
use App\Models\GameTelephoneStep;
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
     * The state of the room: for its players while it is open, and for authenticated viewers once its play is over (so
     * visiting the room page redirects to the page of the game).
     */
    public function show(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('viewPlay', $game);

        return new GamePlayResource($this->playOf($game));
    }

    /**
     * The organizer opens the room of a game played on Gribouille.
     */
    public function open(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('openPlay', $game);

        return new GamePlayResource(GamePlay::open($game));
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
     * The spectator's screen tells the room they watch it (read-only), on arrival and then every few seconds.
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
    public function report(ReportGameDrawingRequest $request, Game $game, GameGuessingTurn $turn): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if (! $play->report($request->user(), $turn, $request->file('drawing'))) {
            throw ValidationException::withMessages(['drawing' => __('games.play.cannot_report')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * Submits a player's current Telephone step (drawing or description), optionally marking it ready.
     */
    public function submitTelephoneStep(SubmitTelephoneStepRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if (! $play->submitTelephoneStep(
            $request->user(),
            $request->validated('description'),
            $request->file('drawing'),
            $request->boolean('ready', true),
        )) {
            throw ValidationException::withMessages(['telephone' => __('games.play.cannot_submit_step')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * Clears the player's ready state on the current Telephone step so they can keep editing.
     */
    public function unreadyTelephoneStep(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('play', $game);

        $play = $this->openPlayOf($game);
        if (! $play->unreadyTelephoneStep($request->user())) {
            throw ValidationException::withMessages(['telephone' => __('games.play.cannot_submit_step')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * Organizer advances the Telephone reveal by one step.
     */
    public function advanceTelephoneReveal(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('managePlay', $game);

        $play = $this->openPlayOf($game);
        if (! $play->advanceTelephoneReveal()) {
            throw ValidationException::withMessages(['telephone' => __('games.play.cannot_submit_step')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * Organizer jumps to a specific chain and step during Telephone reveal.
     */
    public function jumpTelephoneReveal(JumpTelephoneRevealRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if (! $play->jumpTelephoneReveal((int) $request->validated('chain_index'), (int) $request->validated('step_number'))) {
            throw ValidationException::withMessages(['telephone' => __('games.play.cannot_submit_step')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * Organizer starts the next Telephone round after revealing.
     */
    public function startNextTelephoneRound(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('managePlay', $game);

        $play = $this->openPlayOf($game);
        if (! $play->startNextTelephoneRound()) {
            throw ValidationException::withMessages(['telephone' => __('games.play.cannot_start_round')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * A player reports a visible Telephone drawing step.
     */
    public function reportTelephoneStep(Request $request, Game $game, GameTelephoneStep $step): GamePlayResource
    {
        Gate::authorize('play', $game);

        $play = $this->openPlayOf($game);
        if (! $play->reportTelephoneStep($request->user(), $step)) {
            throw ValidationException::withMessages(['drawing' => __('games.play.cannot_report')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * A player casts or updates their thumbs-up / thumbs-down vote on the active Telephone reveal slide.
     */
    public function voteTelephoneStep(VoteTelephoneStepRequest $request, Game $game, GameTelephoneStep $step): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if (! $play->voteTelephoneStep($request->user(), $step, $request->voteValue())) {
            throw ValidationException::withMessages(['telephone' => __('games.play.cannot_vote')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * Records the current drawer's single continuous stroke in an Impostor round.
     */
    public function submitImpostorStroke(SubmitImpostorStrokeRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        $points = array_map('intval', $request->validated('points'));
        if (! $play->submitImpostorStroke($request->user(), $points, (int) $request->validated('size'))) {
            throw ValidationException::withMessages(['impostor' => __('games.play.cannot_submit_stroke')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * Casts or updates the current player's secret vote in an Impostor round.
     */
    public function voteImpostor(SubmitImpostorVoteRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        $accused = User::query()->find($request->validated('accused_id'));
        if ($accused === null || ! $play->voteImpostor($request->user(), $accused)) {
            throw ValidationException::withMessages(['impostor' => __('games.play.cannot_vote')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * Submits the caught impostor's last-chance word guess.
     */
    public function submitImpostorGuess(SubmitImpostorGuessRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if (! $play->submitImpostorGuess($request->user(), $request->validated('guess'))) {
            throw ValidationException::withMessages(['impostor' => __('games.play.cannot_guess')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * Records a non-impostor player's yes/no vote on the impostor's proposed guess.
     */
    public function voteImpostorGuess(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('play', $game);

        $validated = $request->validate([
            'accept' => ['required', 'boolean'],
        ]);

        $play = $this->openPlayOf($game);
        if (! $play->voteImpostorGuess($request->user(), (bool) $validated['accept'])) {
            throw ValidationException::withMessages(['impostor' => __('games.play.cannot_vote')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * Organizer starts the next Impostor round after revealing.
     */
    public function startNextImpostorRound(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('managePlay', $game);

        $play = $this->openPlayOf($game);
        if (! $play->startNextImpostorRound()) {
            throw ValidationException::withMessages(['impostor' => __('games.play.cannot_start_impostor_round')]);
        }

        return new GamePlayResource($play);
    }

    /**
     * Reports the collective drawing of an Impostor round.
     */
    public function reportImpostorRound(Request $request, Game $game, GameImpostorRound $round): GamePlayResource
    {
        Gate::authorize('play', $game);
        $request->validate([
            'drawing' => ['nullable', 'file', 'mimes:webp,png', 'max:2048'],
        ]);

        $play = $this->openPlayOf($game);
        if (! $play->reportImpostorRound($request->user(), $round, $request->file('drawing'))) {
            throw ValidationException::withMessages(['drawing' => __('games.play.cannot_report')]);
        }

        return new GamePlayResource($play);
    }

    public function chooseInterceptTeam(ChooseInterceptTeamRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        $rawTeam = $request->validated('team');
        $team = is_string($rawTeam) ? GameTeam::from($rawTeam) : null;
        if (! $play->chooseInterceptTeam($request->user(), $team)) {
            throw ValidationException::withMessages(['team' => __('games.play.cannot_choose_team')]);
        }

        return new GamePlayResource($play);
    }

    public function randomizeInterceptTeams(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('managePlay', $game);

        $play = $this->openPlayOf($game);
        if (! $play->randomizeInterceptTeams()) {
            throw ValidationException::withMessages(['team' => __('games.play.cannot_randomize_teams')]);
        }

        return new GamePlayResource($play);
    }

    public function voteInterceptWord(VoteInterceptWordRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if (! $play->voteInterceptWord($request->user(), $request->validated('word_id'))) {
            throw ValidationException::withMessages(['word_id' => __('games.play.cannot_choose_word')]);
        }

        return new GamePlayResource($play);
    }

    public function addInterceptClue(AddInterceptClueRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if ($play->addInterceptClue($request->user(), $request->validated('text')) === null) {
            throw ValidationException::withMessages(['text' => __('games.play.cannot_add_clue')]);
        }

        return new GamePlayResource($play);
    }

    public function deleteInterceptClue(Request $request, Game $game, GameInterceptClue $clue): GamePlayResource
    {
        Gate::authorize('play', $game);

        $play = $this->openPlayOf($game);
        if (! $play->deleteInterceptClue($request->user(), $clue)) {
            throw ValidationException::withMessages(['clue' => __('games.play.cannot_delete_clue')]);
        }

        return new GamePlayResource($play);
    }

    public function toggleInterceptClueVote(Request $request, Game $game, GameInterceptClue $clue): GamePlayResource
    {
        Gate::authorize('play', $game);

        $play = $this->openPlayOf($game);
        if (! $play->toggleInterceptClueVote($request->user(), $clue)) {
            throw ValidationException::withMessages(['clue' => __('games.play.cannot_vote_clue')]);
        }

        return new GamePlayResource($play);
    }

    public function reorderInterceptClues(ReorderInterceptCluesRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if (! $play->reorderInterceptClues($request->user(), $request->validated('clue_ids'))) {
            throw ValidationException::withMessages(['clue_ids' => __('games.play.cannot_reorder_clues')]);
        }

        return new GamePlayResource($play);
    }

    public function toggleInterceptReady(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('play', $game);

        $play = $this->openPlayOf($game);
        if (! $play->toggleInterceptReady($request->user())) {
            throw ValidationException::withMessages(['ready' => __('games.play.cannot_ready')]);
        }

        return new GamePlayResource($play);
    }

    public function proposeInterceptMatch(ProposeInterceptMatchRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if ($play->proposeInterceptMatch($request->user(), $request->validated('attacking_clue_id'), $request->validated('defending_clue_id')) === null) {
            throw ValidationException::withMessages(['match' => __('games.play.cannot_propose_match')]);
        }

        return new GamePlayResource($play);
    }

    public function voteInterceptMatch(VoteInterceptMatchRequest $request, Game $game, GameInterceptMatchProposal $proposal): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if (! $play->voteInterceptMatch($request->user(), $proposal, $request->boolean('accept'))) {
            throw ValidationException::withMessages(['accept' => __('games.play.cannot_vote_match')]);
        }

        return new GamePlayResource($play);
    }

    public function submitInterceptGuess(SubmitInterceptGuessRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if ($play->submitInterceptGuess($request->user(), $request->validated('text')) === null) {
            throw ValidationException::withMessages(['text' => __('games.play.cannot_submit_intercept_guess')]);
        }

        return new GamePlayResource($play);
    }

    public function voteInterceptGuess(Request $request, Game $game, GameInterceptGuess $guess): GamePlayResource
    {
        Gate::authorize('play', $game);

        $play = $this->openPlayOf($game);
        if (! $play->voteInterceptGuess($request->user(), $guess)) {
            throw ValidationException::withMessages(['guess' => __('games.play.cannot_vote_intercept_guess')]);
        }

        return new GamePlayResource($play);
    }

    public function validateInterceptGuess(ValidateInterceptGuessRequest $request, Game $game, GameInterceptGuess $guess): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if (! $play->validateInterceptGuess($request->user(), $guess, $request->boolean('accept'))) {
            throw ValidationException::withMessages(['accept' => __('games.play.cannot_validate_intercept_guess')]);
        }

        return new GamePlayResource($play);
    }

    public function sendInterceptMessage(SendGameMessageRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if ($play->sendInterceptMessage($request->user(), $request->validated('text')) === null) {
            throw ValidationException::withMessages(['text' => __('games.play.cannot_send_intercept_message')]);
        }

        return new GamePlayResource($play);
    }

    public function startNextInterceptRound(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('managePlay', $game);

        $play = $this->openPlayOf($game);
        if (! $play->startNextInterceptRound()) {
            throw ValidationException::withMessages(['intercept' => __('games.play.cannot_start_intercept_round')]);
        }

        return new GamePlayResource($play);
    }

    public function submitMimicClue(SubmitMimicClueRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if (! $play->submitMimicClue($request->user(), $request->validated('text'))) {
            throw ValidationException::withMessages(['text' => __('games.play.cannot_submit_mimic_clue')]);
        }

        return new GamePlayResource($play);
    }

    public function voteMimic(SubmitMimicVoteRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        $accused = User::query()->find($request->validated('accused_id'));
        if ($accused === null || ! $play->voteMimic($request->user(), $accused)) {
            throw ValidationException::withMessages(['mimic' => __('games.play.cannot_vote')]);
        }

        return new GamePlayResource($play);
    }

    public function submitMimicGuess(SubmitMimicGuessRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if (! $play->submitMimicGuess($request->user(), (int) $request->validated('word_index'))) {
            throw ValidationException::withMessages(['word_index' => __('games.play.cannot_guess')]);
        }

        return new GamePlayResource($play);
    }

    public function startNextMimicRound(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('managePlay', $game);

        $play = $this->openPlayOf($game);
        if (! $play->startNextMimicRound()) {
            throw ValidationException::withMessages(['mimic' => __('games.play.cannot_start_mimic_round')]);
        }

        return new GamePlayResource($play);
    }

    public function submitSpygridClue(SubmitSpygridClueRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if (! $play->submitSpygridClue($request->user(), $request->validated('word'), (int) $request->validated('count'))) {
            throw ValidationException::withMessages(['word' => __('games.play.cannot_submit_spygrid_clue')]);
        }

        return new GamePlayResource($play);
    }

    public function guessSpygridCard(GuessSpygridCardRequest $request, Game $game): GamePlayResource
    {
        $play = $this->openPlayOf($game);
        if (! $play->guessSpygridCard($request->user(), (int) $request->validated('card_index'))) {
            throw ValidationException::withMessages(['card_index' => __('games.play.cannot_guess_spygrid_card')]);
        }

        return new GamePlayResource($play);
    }

    public function endSpygridTurn(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('play', $game);

        $play = $this->openPlayOf($game);
        if (! $play->endSpygridTurn($request->user())) {
            throw ValidationException::withMessages(['spygrid' => __('games.play.cannot_end_spygrid_turn')]);
        }

        return new GamePlayResource($play);
    }

    public function startNextSpygridRound(Request $request, Game $game): GamePlayResource
    {
        Gate::authorize('managePlay', $game);

        $play = $this->openPlayOf($game);
        if (! $play->startNextSpygridRound()) {
            throw ValidationException::withMessages(['spygrid' => __('games.play.cannot_start_spygrid_round')]);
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
