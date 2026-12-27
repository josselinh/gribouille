<?php

namespace App\Services\GamePlays;

use App\Enums\GameTelephoneRoundStatus;
use App\Enums\GameTelephoneStepKind;
use App\Enums\GameTelephoneVoteValue;
use App\Events\GamePlayUpdated;
use App\Http\Controllers\Api\GameDrawingController;
use App\Jobs\AdvanceGamePlay;
use App\Models\GameDrawingReport;
use App\Models\GamePlay;
use App\Models\GameTelephoneChain;
use App\Models\GameTelephoneRound;
use App\Models\GameTelephoneStep;
use App\Models\GameTelephoneStepVote;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Encapsulates Telephone mode mechanics inside a locked `GamePlay`: round creation with shuffled chain rotation,
 * step submissions and unreadying, automatic advancement (ready barrier, timer expiry, draw upload grace window),
 * prompt resolution skipping empty/hidden steps, organizer-driven reveal with absent-organizer autoplay, pause
 * shifting, and drawing reports.
 */
class TelephoneEngine
{
    /**
     * Starts a new Telephone round if enough players are connected and words exist in the room's pool.
     */
    public function startRound(GamePlay $play): bool
    {
        $connected = $play->connectedParticipants();
        if ($connected->count() < $play->minPlayers() || ! $play->words()->exists()) {
            return false;
        }

        $players = $connected->shuffle()->values();
        $playerCount = $players->count();
        $words = $this->drawWords($play, $playerCount);
        if ($words === []) {
            return false;
        }

        $totalSteps = $play->max_chain_steps !== null ? min($playerCount, $play->max_chain_steps) : $playerCount;
        $lastNumber = (int) $play->telephoneRounds()->max('number');
        $now = now();
        $stepEndsAt = $now->copy()->addSeconds($play->turn_seconds);

        /** @var GameTelephoneRound $round */
        $round = $play->telephoneRounds()->create([
            'number' => $lastNumber + 1,
            'status' => GameTelephoneRoundStatus::Playing,
            'total_steps' => $totalSteps,
            'current_step' => 1,
            'player_order' => $players->modelKeys(),
            'step_started_at' => $now,
            'step_ends_at' => $stepEndsAt,
            'reveal_chain_index' => 0,
            'reveal_step_number' => 0,
            'started_at' => $now,
        ]);

        foreach ($players as $chainIndex => $owner) {
            $word = $words[$chainIndex];
            /** @var GameTelephoneChain $chain */
            $chain = $round->chains()->create([
                'position' => $chainIndex,
                'owner_id' => $owner->getKey(),
                'word' => $word['name'],
                'word_group_name' => $word['word_group_name'],
            ]);

            $steps = [];
            for ($stepNumber = 1; $stepNumber <= $totalSteps; $stepNumber++) {
                $author = $players[($chainIndex + $stepNumber - 1) % $playerCount];
                $steps[] = [
                    'id' => (string) Str::uuid7(),
                    'game_telephone_chain_id' => $chain->getKey(),
                    'step_number' => $stepNumber,
                    'kind' => GameTelephoneRound::kindForStep($stepNumber)->value,
                    'author_id' => $author->getKey(),
                    'description' => null,
                    'drawing_path' => null,
                    'is_hidden' => false,
                    'ready_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            GameTelephoneStep::query()->insert($steps);
        }

        $this->scheduleStepDeadlines($play, GameTelephoneStepKind::Draw, $stepEndsAt);

        return true;
    }

    /**
     * Applies any due transition on the current Telephone round; returns whether state changed.
     */
    public function advance(GamePlay $play): bool
    {
        $round = $play->currentTelephoneRound();
        if ($round === null) {
            return $this->startRound($play);
        }

        if ($round->isPlaying()) {
            return $this->advancePlayingRound($play, $round);
        }

        if ($round->isRevealing()) {
            return $this->advanceRevealingAutoplay($play, $round);
        }

        return false;
    }

    /**
     * Saves a player's current step submission (description text or drawing upload) and marks it ready if asked.
     * Triggers step advancement immediately when all active players are ready or finished uploading in the grace window.
     */
    public function submitStep(GamePlay $play, User $user, ?string $description, ?UploadedFile $drawing, bool $isReady): bool
    {
        $round = $play->currentTelephoneRound();
        if ($play->isPaused() || $round === null || ! $round->isPlaying()) {
            return false;
        }

        $step = $this->stepOfUser($round, $user, $round->current_step);
        if ($step === null) {
            return false;
        }

        if ($step->isReady()) {
            return false;
        }

        $now = now();
        $deadline = $round->step_ends_at;
        $isDraw = $step->isDraw();
        $latestAllowed = $deadline?->copy()->addSeconds($isDraw ? GamePlay::TELEPHONE_STEP_GRACE_SECONDS : 0);
        if ($latestAllowed !== null && $now->gt($latestAllowed)) {
            return false;
        }

        if ($isDraw) {
            $updates = [
                'ready_at' => $isReady ? $now : null,
            ];
            if ($drawing !== null) {
                $extension = $drawing->guessExtension() === 'png' ? 'png' : 'webp';
                $targetPath = GameDrawingController::FOLDER."/{$play->game_id}/telephone-{$step->id}.{$extension}";
                $disk = Storage::disk(GameDrawingController::DISK);
                if ($step->drawing_path !== null && $step->drawing_path !== $targetPath && $disk->exists($step->drawing_path)) {
                    $disk->delete($step->drawing_path);
                }
                $stored = $drawing->storeAs(GameDrawingController::FOLDER."/{$play->game_id}", "telephone-{$step->id}.{$extension}", GameDrawingController::DISK);
                $updates['drawing_path'] = $stored;
            }
            $step->update($updates);
        } else {
            $trimmed = trim((string) $description);
            if (mb_strlen($trimmed) > GamePlay::TELEPHONE_DESCRIPTION_MAX_LENGTH) {
                $trimmed = mb_substr($trimmed, 0, GamePlay::TELEPHONE_DESCRIPTION_MAX_LENGTH);
            }
            $step->update([
                'description' => $trimmed === '' ? null : $trimmed,
                'ready_at' => $isReady && $trimmed !== '' ? $now : null,
            ]);
        }

        $this->advance($play);
        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Cancels a player's ready state on the current step (e.g. as soon as they resume editing).
     */
    public function unreadyStep(GamePlay $play, User $user): bool
    {
        $round = $play->currentTelephoneRound();
        if ($play->isPaused() || $round === null || ! $round->isPlaying()) {
            return false;
        }

        if ($round->step_ends_at !== null && now()->gte($round->step_ends_at)) {
            return false;
        }

        $step = $this->stepOfUser($round, $user, $round->current_step);
        if ($step === null || $step->isReady()) {
            return false;
        }

        return true;
    }

    /**
     * Records or changes a player's thumbs-up / thumbs-down vote on the currently active reveal slide, adjusting the
     * step author's score and advancing shortly once every eligible connected player has voted.
     */
    public function voteStep(GamePlay $play, User $user, GameTelephoneStep $step, GameTelephoneVoteValue $value): bool
    {
        $round = $play->currentTelephoneRound();
        if ($play->isPaused() || $round === null || ! $round->isRevealing()) {
            return false;
        }
        if ($play->participationOf($user) === null || $step->isAuthoredBy($user) || ! $step->hasContent()) {
            return false;
        }

        $step->loadMissing('chain.round');
        if ($step->chain->round->game_play_id !== $play->getKey() || $step->chain->round->getKey() !== $round->getKey()) {
            return false;
        }
        if ($step->chain->position !== $round->reveal_chain_index || $step->step_number !== $round->reveal_step_number) {
            return false;
        }
        if ($step->votes_scored_at !== null) {
            return false;
        }

        /** @var ?GameTelephoneStepVote $existing */
        $existing = $step->votes()->where('user_id', $user->getKey())->first();
        if ($existing !== null && $existing->value === $value) {
            return true;
        }

        if ($existing !== null) {
            $existing->update(['value' => $value]);
        } else {
            $step->votes()->create([
                'user_id' => $user->getKey(),
                'value' => $value,
            ]);
        }

        $eligibleVoterIds = $this->eligibleVoterIds($play, $round, $step);
        if ($eligibleVoterIds !== []) {
            $votedCount = $step->votes()->whereIn('user_id', $eligibleVoterIds)->count();
            if ($votedCount >= count($eligibleVoterIds)) {
                $this->scoreRevealStep($play, $step);
                $advanceAt = now()->addMilliseconds(GamePlay::TELEPHONE_REVEAL_ADVANCE_DELAY_MS);
                if ($round->reveal_advances_at === null || $advanceAt->lt($round->reveal_advances_at)) {
                    $round->update(['reveal_advances_at' => $advanceAt]);
                    AdvanceGamePlay::dispatch($play)->delay($advanceAt);
                }
            }
        }

        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Connected players eligible to vote on `$step` (every active player except the step's author).
     *
     * @return list<string>
     */
    public function eligibleVoterIds(GamePlay $play, GameTelephoneRound $round, GameTelephoneStep $step): array
    {
        return array_values(array_filter(
            $this->activePlayerIds($play, $round),
            fn (string $playerId): bool => $playerId !== $step->author_id,
        ));
    }

    /**
     * Returns the step currently shown as the active votable slide of `$round`, if any.
     */
    public function activeRevealStep(GameTelephoneRound $round): ?GameTelephoneStep
    {
        if (! $round->isRevealing() || $round->reveal_step_number < 1) {
            return null;
        }

        return GameTelephoneStep::query()
            ->whereHas('chain', fn ($query) => $query
                ->where('game_telephone_round_id', $round->getKey())
                ->where('position', $round->reveal_chain_index))
            ->where('step_number', $round->reveal_step_number)
            ->first();
    }

    /**
     * Advances the reveal cursor by one step (or moves to the next chain's starting word).
     */
    public function advanceReveal(GamePlay $play): bool
    {
        $round = $play->currentTelephoneRound();
        if ($round === null || ! $round->isRevealing()) {
            return false;
        }

        $chainsCount = $round->chains()->count();
        if (! $this->stepRevealForward($round, $chainsCount)) {
            return false;
        }

        $round->update(['reveal_advances_at' => null]);
        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Moves the reveal cursor to a specific chain and step number.
     */
    public function jumpReveal(GamePlay $play, int $chainIndex, int $stepNumber): bool
    {
        $round = $play->currentTelephoneRound();
        if ($round === null || ! $round->isRevealing()) {
            return false;
        }

        $chainsCount = $round->chains()->count();
        if ($chainsCount === 0) {
            return false;
        }

        $targetChain = max(0, min($chainsCount - 1, $chainIndex));
        $targetStep = max(0, min($round->total_steps, $stepNumber));

        $round->update([
            'reveal_chain_index' => $targetChain,
            'reveal_step_number' => $targetStep,
            'reveal_advances_at' => null,
        ]);
        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Ends the current revealing round and starts a fresh round with all currently connected players.
     */
    public function startNextRound(GamePlay $play): bool
    {
        $round = $play->currentTelephoneRound();
        if ($round === null || ! $round->isRevealing()) {
            return false;
        }

        $connected = $play->connectedParticipants();
        if ($connected->count() < $play->minPlayers() || ! $play->words()->exists()) {
            return false;
        }

        $round->update([
            'status' => GameTelephoneRoundStatus::Ended,
            'ended_at' => now(),
            'reveal_advances_at' => null,
        ]);

        $started = $this->startRound($play);
        if ($started) {
            GamePlayUpdated::dispatch($play);
        }

        return $started;
    }

    /**
     * Marks any non-ended round as ended when the play closes.
     */
    public function endActiveRound(GamePlay $play): void
    {
        $round = $play->currentTelephoneRound();
        if ($round !== null && ! $round->isEnded()) {
            $round->update([
                'status' => GameTelephoneRoundStatus::Ended,
                'ended_at' => now(),
                'reveal_advances_at' => null,
            ]);
        }
    }

    /**
     * Shifts deadlines on the active Telephone round by the pause duration and re-dispatches jobs.
     */
    public function unpause(GamePlay $play, int $pausedForMs): bool
    {
        $round = $play->currentTelephoneRound();
        if ($round === null || $round->isEnded()) {
            return false;
        }
        if (($round->isPlaying() && $round->step_ends_at === null) || ($round->isRevealing() && $round->reveal_advances_at === null)) {
            return false;
        }

        $shifted = collect(['step_started_at', 'step_ends_at', 'reveal_advances_at'])
            ->filter(fn (string $attribute): bool => $round->{$attribute} !== null)
            ->mapWithKeys(fn (string $attribute): array => [$attribute => $round->{$attribute}->copy()->addMilliseconds($pausedForMs)])
            ->all();

        if ($shifted !== []) {
            $round->update($shifted);
        }

        if ($round->isPlaying() && $round->step_ends_at !== null) {
            $this->scheduleStepDeadlines($play, $round->currentStepKind(), $round->step_ends_at);
        } elseif ($round->isRevealing() && $round->reveal_advances_at !== null && $round->reveal_advances_at->isFuture()) {
            AdvanceGamePlay::dispatch($play)->delay($round->reveal_advances_at);
        }

        return true;
    }

    /**
     * Resolves what the author of `$step` should see as their prompt, skipping missing or hidden prior steps so a
     * chain never breaks when a player leaves or a drawing is reported.
     *
     * @return array{kind: string, text?: string, word_group_name?: ?string, drawing_step_id?: string, reported_by_me?: bool}
     */
    public function promptFor(GamePlay $play, GameTelephoneStep $step, ?User $viewer = null): array
    {
        $chain = $step->chain;

        if ($step->step_number === 1) {
            return [
                'kind' => 'word',
                'text' => $chain->word,
                'word_group_name' => $play->shows_word_group ? $chain->word_group_name : null,
            ];
        }

        if ($step->isDescribe()) {
            $previousDrawing = $chain->steps()
                ->where('step_number', '<', $step->step_number)
                ->where('kind', GameTelephoneStepKind::Draw->value)
                ->whereNotNull('drawing_path')
                ->where('is_hidden', false)
                ->orderByDesc('step_number')
                ->first();

            if ($previousDrawing === null) {
                return ['kind' => 'missing_drawing'];
            }

            return [
                'kind' => 'drawing',
                'drawing_step_id' => $previousDrawing->id,
                'reported_by_me' => $viewer !== null && $previousDrawing->reports()->where('reporter_id', $viewer->getKey())->exists(),
            ];
        }

        $previousDescription = $chain->steps()
            ->where('step_number', '<', $step->step_number)
            ->where('kind', GameTelephoneStepKind::Describe->value)
            ->whereNotNull('description')
            ->where('description', '!=', '')
            ->orderByDesc('step_number')
            ->first();

        if ($previousDescription !== null) {
            return [
                'kind' => 'description',
                'text' => (string) $previousDescription->description,
            ];
        }

        return [
            'kind' => 'word',
            'text' => $chain->word,
            'word_group_name' => $play->shows_word_group ? $chain->word_group_name : null,
        ];
    }

    /**
     * Reports a Telephone drawing that the user can currently see (either their assigned describe prompt or an already
     * revealed step). Hides the drawing once at least half of the eligible connected participants reported it.
     */
    public function reportStep(GamePlay $play, User $user, GameTelephoneStep $step): bool
    {
        if ($play->isEnded() || ! $step->isDraw() || $step->drawing_path === null || $step->is_hidden || $step->isAuthoredBy($user)) {
            return false;
        }
        if ($play->participationOf($user) === null) {
            return false;
        }
        if ($step->reports()->where('reporter_id', $user->getKey())->exists()) {
            return false;
        }

        $step->loadMissing('chain.round');
        if ($step->chain->round->game_play_id !== $play->getKey()) {
            return false;
        }
        if (! $this->canUserViewStep($play, $step, $user)) {
            return false;
        }

        $drawingDisk = Storage::disk(GameDrawingController::DISK);
        if (! $drawingDisk->exists($step->drawing_path)) {
            return false;
        }

        $extension = str_ends_with($step->drawing_path, '.png') ? 'png' : 'webp';
        $reportPath = GameDrawingReport::FOLDER.'/'.Str::uuid7().".{$extension}";
        Storage::disk(GameDrawingReport::DISK)->put($reportPath, $drawingDisk->get($step->drawing_path));

        $report = new GameDrawingReport([
            'word' => $step->chain->word,
            'drawing_path' => $reportPath,
        ]);
        $report->forceFill([
            'game_id' => $play->game_id,
            'game_telephone_step_id' => $step->getKey(),
            'drawer_id' => $step->author_id,
            'reporter_id' => $user->getKey(),
        ])->save();

        $eligibleCount = $play->connectedParticipants()
            ->reject(fn (User $player): bool => $step->isAuthoredBy($player))
            ->count();

        if ($eligibleCount >= 2 && $step->reports()->count() * 2 >= $eligibleCount) {
            $step->update(['is_hidden' => true]);
            GamePlayUpdated::dispatch($play);
        }

        return true;
    }

    /**
     * Whether `$user` may view the drawing of `$step` right now (excluding ended plays, which are public to room viewers).
     */
    public function canUserViewStep(GamePlay $play, GameTelephoneStep $step, User $user): bool
    {
        if ($step->isAuthoredBy($user)) {
            return true;
        }

        $step->loadMissing('chain.round');
        $round = $step->chain->round;
        if ($round->game_play_id !== $play->getKey()) {
            return false;
        }

        if ($round->hasRevealed($step->chain->position, $step->step_number)) {
            return true;
        }

        if ($round->isPlaying()) {
            $userStep = $this->stepOfUser($round, $user, $round->current_step);
            if ($userStep !== null && $userStep->isDescribe()) {
                $prompt = $this->promptFor($play, $userStep);

                return ($prompt['drawing_step_id'] ?? null) === $step->getKey();
            }
        }

        return false;
    }

    /**
     * Finds the step assigned to `$user` at `$stepNumber` in `$round`.
     */
    public function stepOfUser(GameTelephoneRound $round, User $user, int $stepNumber): ?GameTelephoneStep
    {
        return GameTelephoneStep::query()
            ->whereHas('chain', fn ($query) => $query->where('game_telephone_round_id', $round->getKey()))
            ->where('step_number', $stepNumber)
            ->where('author_id', $user->getKey())
            ->with('chain')
            ->first();
    }

    /**
     * Returns connected active participant IDs participating in `$round`.
     *
     * @return list<string>
     */
    public function activePlayerIds(GamePlay $play, GameTelephoneRound $round): array
    {
        $connectedIds = $play->connectedParticipants()->modelKeys();

        return array_values(array_intersect($round->player_order ?? [], $connectedIds));
    }

    private function advancePlayingRound(GamePlay $play, GameTelephoneRound $round): bool
    {
        $activeIds = $this->activePlayerIds($play, $round);
        $activeSteps = GameTelephoneStep::query()
            ->whereHas('chain', fn ($query) => $query->where('game_telephone_round_id', $round->getKey()))
            ->where('step_number', $round->current_step)
            ->whereIn('author_id', $activeIds)
            ->get();

        $allReady = $activeIds !== [] && $activeSteps->every(fn (GameTelephoneStep $step): bool => $step->isReady());
        $shouldAdvance = $allReady;

        if (! $shouldAdvance && $round->step_ends_at !== null && now()->gte($round->step_ends_at)) {
            if ($round->currentStepKind() === GameTelephoneStepKind::Describe) {
                $shouldAdvance = true;
            } else {
                $allUploaded = $activeSteps->every(fn (GameTelephoneStep $step): bool => $step->drawing_path !== null);
                $gracePassed = now()->gte($round->step_ends_at->copy()->addSeconds(GamePlay::TELEPHONE_STEP_GRACE_SECONDS));
                $shouldAdvance = $allUploaded || $gracePassed;
            }
        }

        if (! $shouldAdvance) {
            return false;
        }

        if ($round->current_step < $round->total_steps) {
            $nextStep = $round->current_step + 1;
            $nextKind = GameTelephoneRound::kindForStep($nextStep);
            $duration = $nextKind === GameTelephoneStepKind::Draw ? $play->turn_seconds : $play->description_seconds;
            $now = now();
            $stepEndsAt = $now->copy()->addSeconds($duration);

            $round->update([
                'current_step' => $nextStep,
                'step_started_at' => $now,
                'step_ends_at' => $stepEndsAt,
            ]);

            $this->scheduleStepDeadlines($play, $nextKind, $stepEndsAt);

            return true;
        }

        $round->update([
            'status' => GameTelephoneRoundStatus::Revealing,
            'step_started_at' => null,
            'step_ends_at' => null,
            'reveal_chain_index' => 0,
            'reveal_step_number' => 1,
            'reveal_advances_at' => null,
        ]);

        $chainsCount = $round->chains()->count();
        $this->skipEmptyRevealSteps($round, $chainsCount);

        $nextAt = $this->nextRevealDeadline($play, $round, $chainsCount);
        $round->update(['reveal_advances_at' => $nextAt]);

        if ($nextAt !== null) {
            AdvanceGamePlay::dispatch($play)->delay($nextAt);
        }

        return true;
    }

    private function advanceRevealingAutoplay(GamePlay $play, GameTelephoneRound $round): bool
    {
        $chainsCount = $round->chains()->count();
        if ($round->isRevealComplete($chainsCount)) {
            if ($round->reveal_advances_at === null) {
                return false;
            }
            $round->update(['reveal_advances_at' => null]);

            return true;
        }

        if ($round->reveal_advances_at === null) {
            $nextAt = $this->nextRevealDeadline($play, $round, $chainsCount);
            $round->update(['reveal_advances_at' => $nextAt]);
            if ($nextAt !== null) {
                AdvanceGamePlay::dispatch($play)->delay($nextAt);
            }

            return true;
        }

        if (now()->lt($round->reveal_advances_at)) {
            return false;
        }

        $activeStep = $this->activeRevealStep($round);
        if ($activeStep !== null) {
            $this->scoreRevealStep($play, $activeStep);
        }

        $this->stepRevealForward($round, $chainsCount);
        $this->skipEmptyRevealSteps($round, $chainsCount);

        $nextAt = $this->nextRevealDeadline($play, $round, $chainsCount);
        $round->update(['reveal_advances_at' => $nextAt]);

        if ($nextAt !== null) {
            AdvanceGamePlay::dispatch($play)->delay($nextAt);
        }

        return true;
    }

    private function nextRevealDeadline(GamePlay $play, GameTelephoneRound $round, int $chainsCount): ?Carbon
    {
        if ($round->isRevealComplete($chainsCount)) {
            return null;
        }

        $activeStep = $this->activeRevealStep($round);
        if ($activeStep === null || ! $activeStep->hasContent()) {
            return now()->addSeconds(GamePlay::TELEPHONE_AUTO_REVEAL_SECONDS);
        }

        $eligibleVoterIds = $this->eligibleVoterIds($play, $round, $activeStep);
        if ($eligibleVoterIds === []) {
            return now()->addSeconds(GamePlay::TELEPHONE_AUTO_REVEAL_SECONDS);
        }

        return now()->addSeconds(GamePlay::TELEPHONE_REVEAL_VOTE_SECONDS);
    }

    private function skipEmptyRevealSteps(GameTelephoneRound $round, int $chainsCount): void
    {
        while (! $round->isRevealComplete($chainsCount)) {
            $activeStep = $this->activeRevealStep($round);
            if ($activeStep !== null && $activeStep->hasContent()) {
                return;
            }
            if (! $this->stepRevealForward($round, $chainsCount)) {
                return;
            }
        }
    }

    private function stepRevealForward(GameTelephoneRound $round, int $chainsCount): bool
    {
        if ($round->isRevealComplete($chainsCount)) {
            return false;
        }

        if ($round->reveal_step_number < $round->total_steps) {
            $round->update(['reveal_step_number' => $round->reveal_step_number + 1]);

            return true;
        }

        $round->update([
            'reveal_chain_index' => $round->reveal_chain_index + 1,
            'reveal_step_number' => 1,
        ]);

        return true;
    }

    private function scoreRevealStep(GamePlay $play, GameTelephoneStep $step): void
    {
        if ($step->votes_scored_at !== null) {
            return;
        }

        $step->update(['votes_scored_at' => now()]);

        if ($step->author_id === null) {
            return;
        }

        $delta = $step->votes()
            ->get()
            ->sum(fn (GameTelephoneStepVote $vote): int => $this->pointsForVote($vote->value));

        $this->adjustParticipantScore($play, $step->author_id, $delta);
    }

    private function pointsForVote(GameTelephoneVoteValue $value): int
    {
        return $value === GameTelephoneVoteValue::Up
            ? GamePlay::TELEPHONE_REVEAL_VOTE_UP_POINTS
            : GamePlay::TELEPHONE_REVEAL_VOTE_DOWN_POINTS;
    }

    private function adjustParticipantScore(GamePlay $play, string $userId, int $delta): void
    {
        if ($delta === 0) {
            return;
        }

        $participant = $play->participants()->where('user_id', $userId)->first();
        if ($participant === null) {
            return;
        }

        $nextScore = max(0, (int) $participant->participation->score + $delta);
        $play->participants()->updateExistingPivot($userId, ['score' => $nextScore]);
    }

    /**
     * Draws `$count` words from the room's pool, preferring unoffered words and cycling if the pool is smaller than `$count`.
     *
     * @return list<array{name: string, word_group_name: ?string}>
     */
    private function drawWords(GamePlay $play, int $count): array
    {
        $pool = $play->words()
            ->orderByRaw('offered_at is not null')
            ->orderBy('offered_at')
            ->inRandomOrder()
            ->get();

        if ($pool->isEmpty()) {
            return [];
        }

        $selected = [];
        $usedIds = [];
        for ($index = 0; $index < $count; $index++) {
            $word = $pool[$index % $pool->count()];
            $selected[] = [
                'name' => $word->name,
                'word_group_name' => $word->word_group_name,
            ];
            $usedIds[] = $word->getKey();
        }

        $play->words()->whereKey(array_values(array_unique($usedIds)))->update(['offered_at' => now()]);

        return $selected;
    }

    private function scheduleStepDeadlines(GamePlay $play, GameTelephoneStepKind $kind, Carbon $stepEndsAt): void
    {
        AdvanceGamePlay::dispatch($play)->delay($stepEndsAt);
        if ($kind === GameTelephoneStepKind::Draw) {
            AdvanceGamePlay::dispatch($play)->delay($stepEndsAt->copy()->addSeconds(GamePlay::TELEPHONE_STEP_GRACE_SECONDS));
        }
    }
}
