<?php

namespace App\Services\GamePlays;

use App\Enums\GameInterceptClueRevealMode;
use App\Enums\GameInterceptGuessStatus;
use App\Enums\GameInterceptRoundStatus;
use App\Enums\GamePlayEndReason;
use App\Enums\GamePlayStatus;
use App\Enums\GameTeam;
use App\Events\GameInterceptMessageSent;
use App\Events\GamePlayUpdated;
use App\Jobs\AdvanceGamePlay;
use App\Models\GameInterceptClue;
use App\Models\GameInterceptGuess;
use App\Models\GameInterceptMatchProposal;
use App\Models\GameInterceptMessage;
use App\Models\GameInterceptRound;
use App\Models\GamePlay;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Encapsulates Intercept mode mechanics inside a locked `GamePlay`:
 * teams, role rotation, word choice, parallel clue proposing/voting/reordering,
 * confrontation majority matching, guess proposing/voting, unanimity validation,
 * degressive scoring, private team chats, pause shifting, and deadlines.
 */
class InterceptEngine
{
    public const int CLUE_MAX_LENGTH = 60;

    public const int GUESS_MAX_LENGTH = 100;

    public const int MESSAGE_MAX_LENGTH = 300;

    public const int KEPT_MESSAGES = 50;

    /**
     * Allows a connected participant in the lobby to pick Team A, Team B, or unassigned (null).
     */
    public function chooseTeam(GamePlay $play, User $user, ?GameTeam $team): bool
    {
        if ($play->status !== GamePlayStatus::Lobby) {
            return false;
        }

        $participation = $play->participationOf($user);
        if ($participation === null || $participation->excluded_at !== null) {
            return false;
        }

        DB::table('game_play_participants')
            ->where('game_play_id', $play->getKey())
            ->where('user_id', $user->getKey())
            ->update(['team' => $team?->value]);

        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Randomly splits connected participants evenly across Team A and Team B while in the lobby.
     */
    public function randomizeTeams(GamePlay $play): bool
    {
        if ($play->status !== GamePlayStatus::Lobby) {
            return false;
        }

        $connected = $play->connectedParticipants()->shuffle()->values();
        if ($connected->isEmpty()) {
            return false;
        }

        foreach ($connected as $index => $player) {
            $team = $index % 2 === 0 ? GameTeam::A : GameTeam::B;
            DB::table('game_play_participants')
                ->where('game_play_id', $play->getKey())
                ->where('user_id', $player->getKey())
                ->update(['team' => $team->value]);
        }

        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Assigns any unassigned connected participants to balance Team A and Team B when launching.
     */
    public function assignMissingTeams(GamePlay $play): void
    {
        $connected = $play->connectedParticipants();
        $countA = $connected->filter(fn (User $u): bool => $u->participation->team === GameTeam::A)->count();
        $countB = $connected->filter(fn (User $u): bool => $u->participation->team === GameTeam::B)->count();
        $unassigned = $connected->filter(fn (User $u): bool => $u->participation->team === null)->shuffle()->values();

        foreach ($unassigned as $player) {
            if ($countA <= $countB) {
                $team = GameTeam::A;
                $countA++;
            } else {
                $team = GameTeam::B;
                $countB++;
            }
            DB::table('game_play_participants')
                ->where('game_play_id', $play->getKey())
                ->where('user_id', $player->getKey())
                ->update(['team' => $team->value]);
        }
    }

    /**
     * Whether enough connected players can form two teams of at least 2 players each.
     */
    public function canLaunch(GamePlay $play): bool
    {
        $connected = $play->connectedParticipants();
        if ($connected->count() < $play->minPlayers()) {
            return false;
        }

        $countA = $connected->filter(fn (User $u): bool => $u->participation->team === GameTeam::A)->count();
        $countB = $connected->filter(fn (User $u): bool => $u->participation->team === GameTeam::B)->count();
        $unassigned = $connected->count() - $countA - $countB;

        return ($countA + $unassigned) >= 2 && ($countB + $unassigned) >= 2;
    }

    /**
     * Starts the next Intercept round, alternating attacking team and rotating guessers fairly.
     */
    public function startRound(GamePlay $play): bool
    {
        if (! $play->words()->exists()) {
            return false;
        }

        $lastNumber = (int) $play->interceptRounds()->max('number');
        $number = $lastNumber + 1;
        $turnNumber = (int) ceil($number / 2);
        $attackingTeam = $number % 2 === 1 ? GameTeam::A : GameTeam::B;
        $defendingTeam = $attackingTeam->opponent();

        $attackingIds = $this->teamPlayerIds($play, $attackingTeam);
        $defendingIds = $this->teamPlayerIds($play, $defendingTeam);

        if (count($attackingIds) < 2 || count($defendingIds) < 1) {
            return false;
        }

        $guesserCount = max(1, min($play->intercept_guessers_per_team, count($attackingIds) - 1));
        $guesserIds = $this->pickGuessers($play, $attackingIds, $guesserCount);
        $clueGiverIds = array_values(array_diff($attackingIds, $guesserIds));

        $wordPool = $play->words()
            ->orderByRaw('offered_at is not null')
            ->orderBy('offered_at')
            ->inRandomOrder()
            ->limit(3)
            ->get();

        if ($wordPool->isEmpty()) {
            return false;
        }

        $now = now();

        if ($wordPool->count() === 1) {
            $chosen = $wordPool->first();
            $chosen->update(['offered_at' => $now]);
            $phaseEndsAt = $this->deadlineFor($now, $play->intercept_writing_seconds);

            $play->interceptRounds()->create([
                'number' => $number,
                'turn_number' => $turnNumber,
                'attacking_team' => $attackingTeam,
                'status' => GameInterceptRoundStatus::WritingClues,
                'word' => $chosen->name,
                'word_group_name' => $chosen->word_group_name,
                'word_choices' => [$chosen->id],
                'word_choice_votes' => [],
                'clue_giver_ids' => $clueGiverIds,
                'guesser_ids' => $guesserIds,
                'defender_ids' => $defendingIds,
                'ready_user_ids' => [],
                'phase_started_at' => $now,
                'phase_ends_at' => $phaseEndsAt,
                'started_at' => $now,
            ]);

            $this->scheduleDeadline($play, $phaseEndsAt);

            return true;
        }

        $phaseEndsAt = $this->deadlineFor($now, $play->intercept_choosing_seconds);
        $play->interceptRounds()->create([
            'number' => $number,
            'turn_number' => $turnNumber,
            'attacking_team' => $attackingTeam,
            'status' => GameInterceptRoundStatus::ChoosingWord,
            'word_choices' => $wordPool->modelKeys(),
            'word_choice_votes' => [],
            'clue_giver_ids' => $clueGiverIds,
            'guesser_ids' => $guesserIds,
            'defender_ids' => $defendingIds,
            'ready_user_ids' => [],
            'phase_started_at' => $now,
            'phase_ends_at' => $phaseEndsAt,
            'started_at' => $now,
        ]);

        $this->scheduleDeadline($play, $phaseEndsAt);

        return true;
    }

    /**
     * Records a clue-giver's vote for one of the 3 offered words.
     */
    public function voteWord(GamePlay $play, User $user, string $wordId): bool
    {
        if ($play->isPaused()) {
            return false;
        }

        $round = $play->currentInterceptRound();
        if ($round === null || ! $round->isChoosingWord() || ! $round->isClueGiver($user->getKey())) {
            return false;
        }

        $choices = $round->word_choices ?? [];
        if (! in_array($wordId, $choices, true)) {
            return false;
        }

        $activeGivers = $this->activeIds($play, $round->clue_giver_ids);
        if (count($activeGivers) <= 1) {
            $votes = $round->word_choice_votes ?? [];
            $votes[$user->getKey()] = $wordId;
            $round->update(['word_choice_votes' => $votes]);
            $this->beginWritingClues($play, $round, $wordId);
            GamePlayUpdated::dispatch($play);

            return true;
        }

        $votes = $round->word_choice_votes ?? [];
        $votes[$user->getKey()] = $wordId;
        $round->update(['word_choice_votes' => $votes]);

        $allVoted = $activeGivers !== [] && count(array_intersect($activeGivers, array_keys($votes))) >= count($activeGivers);
        if ($allVoted) {
            $leaders = $this->leadingWordIds($round, $activeGivers);
            if (count($leaders) === 1) {
                $this->beginWritingClues($play, $round, $leaders[0]);
            }
        }

        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Adds a clue proposal for the user's active team during `writing_clues`.
     */
    public function addClue(GamePlay $play, User $user, string $text): ?GameInterceptClue
    {
        if ($play->isPaused()) {
            return null;
        }

        $round = $play->currentInterceptRound();
        if ($round === null || ! $round->isWritingClues()) {
            return null;
        }

        $team = $this->writableTeamFor($round, $user->getKey());
        if ($team === null) {
            return null;
        }

        $trimmed = mb_substr(trim($text), 0, self::CLUE_MAX_LENGTH);
        $normalized = GamePlay::normalize($trimmed);
        if ($trimmed === '' || $normalized === '') {
            return null;
        }

        $existing = $round->clues()->where('team', $team)->get();
        foreach ($existing as $clue) {
            if (GamePlay::normalize($clue->text) === $normalized) {
                return null;
            }
        }

        $clue = $round->clues()->create([
            'team' => $team,
            'author_id' => $user->getKey(),
            'text' => $trimmed,
            'is_selected' => false,
            'reveal_order' => $team === $round->attacking_team ? $existing->count() + 1 : null,
            'is_matched' => false,
        ]);

        // Auto-vote when the user is the sole active member of their team and still under the N-clue limit.
        $teamMembers = $this->activeIds($play, $this->roleIdsForTeam($round, $team));
        if (count($teamMembers) <= 1) {
            $myVotesCount = DB::table('game_intercept_clue_votes')
                ->join('game_intercept_clues', 'game_intercept_clues.id', '=', 'game_intercept_clue_votes.game_intercept_clue_id')
                ->where('game_intercept_clues.game_intercept_round_id', $round->getKey())
                ->where('game_intercept_clues.team', $team->value)
                ->where('game_intercept_clue_votes.voter_id', $user->getKey())
                ->count();
            if ($myVotesCount < $play->intercept_clues_count) {
                DB::table('game_intercept_clue_votes')->insertOrIgnore([
                    'game_intercept_clue_id' => $clue->getKey(),
                    'voter_id' => $user->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $this->clearReadyForTeam($round, $team);
        GamePlayUpdated::dispatch($play);

        return $clue;
    }

    /**
     * Deletes a clue proposal for the user's active team during `writing_clues`.
     */
    public function deleteClue(GamePlay $play, User $user, GameInterceptClue $clue): bool
    {
        if ($play->isPaused()) {
            return false;
        }

        $round = $play->currentInterceptRound();
        if ($round === null || ! $round->isWritingClues() || $clue->game_intercept_round_id !== $round->getKey()) {
            return false;
        }

        $team = $this->writableTeamFor($round, $user->getKey());
        if ($team === null || $clue->team !== $team) {
            return false;
        }

        $clue->delete();
        $this->clearReadyForTeam($round, $team);
        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Toggles the user's vote on a clue proposal during `writing_clues` (capped at `intercept_clues_count`).
     */
    public function toggleClueVote(GamePlay $play, User $user, GameInterceptClue $clue): bool
    {
        if ($play->isPaused()) {
            return false;
        }

        $round = $play->currentInterceptRound();
        if ($round === null || ! $round->isWritingClues() || $clue->game_intercept_round_id !== $round->getKey()) {
            return false;
        }

        $team = $this->writableTeamFor($round, $user->getKey());
        if ($team === null || $clue->team !== $team) {
            return false;
        }

        $exists = DB::table('game_intercept_clue_votes')
            ->where('game_intercept_clue_id', $clue->getKey())
            ->where('voter_id', $user->getKey())
            ->exists();

        if ($exists) {
            DB::table('game_intercept_clue_votes')
                ->where('game_intercept_clue_id', $clue->getKey())
                ->where('voter_id', $user->getKey())
                ->delete();
        } else {
            $myVotesCount = DB::table('game_intercept_clue_votes')
                ->join('game_intercept_clues', 'game_intercept_clues.id', '=', 'game_intercept_clue_votes.game_intercept_clue_id')
                ->where('game_intercept_clues.game_intercept_round_id', $round->getKey())
                ->where('game_intercept_clues.team', $team->value)
                ->where('game_intercept_clue_votes.voter_id', $user->getKey())
                ->count();

            if ($myVotesCount >= $play->intercept_clues_count) {
                return false;
            }

            DB::table('game_intercept_clue_votes')->insert([
                'game_intercept_clue_id' => $clue->getKey(),
                'voter_id' => $user->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->clearReadyForTeam($round, $team);
        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Reorders attacking team clues to set their reveal order for `one_by_one` mode.
     *
     * @param  list<string>  $clueIds
     */
    public function reorderClues(GamePlay $play, User $user, array $clueIds): bool
    {
        if ($play->isPaused()) {
            return false;
        }

        $round = $play->currentInterceptRound();
        if (
            $round === null
            || ! $round->isWritingClues()
            || ! $round->isClueGiver($user->getKey())
            || $round->attacking_clues_locked_at !== null
        ) {
            return false;
        }

        $attackingClues = $round->clues()
            ->where('team', $round->attacking_team)
            ->get()
            ->keyBy('id');

        $order = 1;
        $seen = [];
        foreach ($clueIds as $clueId) {
            if ($attackingClues->has($clueId) && ! isset($seen[$clueId])) {
                $attackingClues->get($clueId)->update(['reveal_order' => $order++]);
                $seen[$clueId] = true;
            }
        }
        foreach ($attackingClues as $clueId => $clue) {
            if (! isset($seen[$clueId])) {
                $clue->update(['reveal_order' => $order++]);
            }
        }

        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Toggles a user's ready state during `writing_clues` or `comparing_clues`.
     */
    public function toggleReady(GamePlay $play, User $user): bool
    {
        if ($play->isPaused()) {
            return false;
        }

        $round = $play->currentInterceptRound();
        if ($round === null) {
            return false;
        }

        if ($round->isWritingClues()) {
            $team = $this->writableTeamFor($round, $user->getKey());
            if ($team === null) {
                return false;
            }

            $ready = $round->ready_user_ids ?? [];
            if (in_array($user->getKey(), $ready, true)) {
                $ready = array_values(array_diff($ready, [$user->getKey()]));
            } else {
                $ready[] = $user->getKey();
            }
            $round->update(['ready_user_ids' => $ready]);

            $this->tryLockTeam($play, $round, $team, force: false);
            GamePlayUpdated::dispatch($play);

            return true;
        }

        if ($round->isComparingClues()) {
            if (! $round->isClueGiver($user->getKey()) && ! $round->isDefender($user->getKey())) {
                return false;
            }

            $ready = $round->ready_user_ids ?? [];
            if (in_array($user->getKey(), $ready, true)) {
                $ready = array_values(array_diff($ready, [$user->getKey()]));
            } else {
                $ready[] = $user->getKey();
            }
            $round->update(['ready_user_ids' => $ready]);

            $this->resolveComparison($play, $round, force: false);
            GamePlayUpdated::dispatch($play);

            return true;
        }

        return false;
    }

    /**
     * Proposes a pair `(attacking_clue, defending_clue)` during `comparing_clues` and records the proposer's yes vote.
     */
    public function proposeMatch(GamePlay $play, User $user, string $attackingClueId, string $defendingClueId): ?GameInterceptMatchProposal
    {
        if ($play->isPaused()) {
            return null;
        }

        $round = $play->currentInterceptRound();
        if (
            $round === null
            || ! $round->isComparingClues()
            || (! $round->isClueGiver($user->getKey()) && ! $round->isDefender($user->getKey()))
        ) {
            return null;
        }

        $attackingClue = $round->clues()
            ->whereKey($attackingClueId)
            ->where('team', $round->attacking_team)
            ->where('is_selected', true)
            ->first();
        $defendingClue = $round->clues()
            ->whereKey($defendingClueId)
            ->where('team', $round->defendingTeam())
            ->where('is_selected', true)
            ->first();

        if ($attackingClue === null || $defendingClue === null) {
            return null;
        }

        $proposal = GameInterceptMatchProposal::query()->firstOrCreate(
            [
                'game_intercept_round_id' => $round->getKey(),
                'attacking_clue_id' => $attackingClue->getKey(),
                'defending_clue_id' => $defendingClue->getKey(),
            ],
            [
                'proposer_id' => $user->getKey(),
                'is_accepted' => null,
            ],
        );

        DB::table('game_intercept_match_votes')->updateOrInsert(
            [
                'proposal_id' => $proposal->getKey(),
                'voter_id' => $user->getKey(),
            ],
            [
                'accept' => true,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        $round->update(['ready_user_ids' => []]);
        GamePlayUpdated::dispatch($play);

        return $proposal;
    }

    /**
     * Records or updates a majority vote on a clue match proposal during `comparing_clues`.
     */
    public function voteMatch(GamePlay $play, User $user, GameInterceptMatchProposal $proposal, bool $accept): bool
    {
        if ($play->isPaused()) {
            return false;
        }

        $round = $play->currentInterceptRound();
        if (
            $round === null
            || ! $round->isComparingClues()
            || $proposal->game_intercept_round_id !== $round->getKey()
            || (! $round->isClueGiver($user->getKey()) && ! $round->isDefender($user->getKey()))
        ) {
            return false;
        }

        DB::table('game_intercept_match_votes')->updateOrInsert(
            [
                'proposal_id' => $proposal->getKey(),
                'voter_id' => $user->getKey(),
            ],
            [
                'accept' => $accept,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Submits (or updates) a guesser's proposal for the current attempt during `guessing`.
     */
    public function submitGuess(GamePlay $play, User $user, string $text): ?GameInterceptGuess
    {
        if ($play->isPaused()) {
            return null;
        }

        $round = $play->currentInterceptRound();
        if ($round === null || ! $round->isGuessing() || ! $round->isGuesser($user->getKey())) {
            return null;
        }

        $attemptNumber = $round->attempts_used + 1;
        $hasValidating = $round->guesses()
            ->where('attempt_number', $attemptNumber)
            ->where('status', GameInterceptGuessStatus::Validating)
            ->exists();
        if ($hasValidating) {
            return null;
        }

        $trimmed = mb_substr(trim($text), 0, self::GUESS_MAX_LENGTH);
        if ($trimmed === '') {
            return null;
        }

        $guess = $round->guesses()
            ->where('attempt_number', $attemptNumber)
            ->where('author_id', $user->getKey())
            ->where('status', GameInterceptGuessStatus::Proposed)
            ->first();

        if ($guess !== null) {
            $guess->update(['text' => $trimmed]);
        } else {
            $guess = $round->guesses()->create([
                'attempt_number' => $attemptNumber,
                'author_id' => $user->getKey(),
                'text' => $trimmed,
                'status' => GameInterceptGuessStatus::Proposed,
            ]);
        }

        $activeGuessers = $this->activeIds($play, $round->guesser_ids);
        if (count($activeGuessers) <= 1) {
            $guess->update(['status' => GameInterceptGuessStatus::Validating]);
            $this->resetPhaseTimer($play, $round, $play->intercept_guessing_seconds);
        } else {
            // Auto-vote for own guess when the guesser hasn't voted yet.
            $existingVote = DB::table('game_intercept_guess_votes')
                ->join('game_intercept_guesses', 'game_intercept_guesses.id', '=', 'game_intercept_guess_votes.guess_id')
                ->where('game_intercept_guesses.game_intercept_round_id', $round->getKey())
                ->where('game_intercept_guesses.attempt_number', $attemptNumber)
                ->where('game_intercept_guess_votes.voter_id', $user->getKey())
                ->exists();
            if (! $existingVote) {
                DB::table('game_intercept_guess_votes')->insert([
                    'guess_id' => $guess->getKey(),
                    'voter_id' => $user->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $this->tryPromoteLeadingGuess($play, $round, $attemptNumber, $activeGuessers);
        }

        GamePlayUpdated::dispatch($play);

        return $guess->fresh();
    }

    /**
     * Records a guesser's single vote for which proposed guess to submit for unanimity validation.
     */
    public function voteGuess(GamePlay $play, User $user, GameInterceptGuess $guess): bool
    {
        if ($play->isPaused()) {
            return false;
        }

        $round = $play->currentInterceptRound();
        $guess = $guess->fresh();
        if (
            $round === null
            || $guess === null
            || ! $round->isGuessing()
            || ! $round->isGuesser($user->getKey())
            || $guess->game_intercept_round_id !== $round->getKey()
            || $guess->status !== GameInterceptGuessStatus::Proposed
        ) {
            return false;
        }

        $attemptNumber = $round->attempts_used + 1;
        if ($guess->attempt_number !== $attemptNumber) {
            return false;
        }

        $hasValidating = $round->guesses()
            ->where('attempt_number', $attemptNumber)
            ->where('status', GameInterceptGuessStatus::Validating)
            ->exists();
        if ($hasValidating) {
            return false;
        }

        // Replace any previous vote by this voter for this attempt.
        $attemptGuessIds = $round->guesses()
            ->where('attempt_number', $attemptNumber)
            ->pluck('id')
            ->all();
        DB::table('game_intercept_guess_votes')
            ->whereIn('guess_id', $attemptGuessIds)
            ->where('voter_id', $user->getKey())
            ->delete();

        DB::table('game_intercept_guess_votes')->insert([
            'guess_id' => $guess->getKey(),
            'voter_id' => $user->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activeGuessers = $this->activeIds($play, $round->guesser_ids);
        $this->tryPromoteLeadingGuess($play, $round, $attemptNumber, $activeGuessers);

        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Records a non-guesser's unanimity vote validating a submitted guess.
     * Any single rejection immediately rejects the attempt.
     */
    public function validateGuess(GamePlay $play, User $user, GameInterceptGuess $guess, bool $accept): bool
    {
        if ($play->isPaused()) {
            return false;
        }

        $round = $play->currentInterceptRound();
        $guess = $guess->fresh();
        if (
            $round === null
            || $guess === null
            || ! $round->isGuessing()
            || $guess->game_intercept_round_id !== $round->getKey()
            || $guess->status !== GameInterceptGuessStatus::Validating
            || (! $round->isClueGiver($user->getKey()) && ! $round->isDefender($user->getKey()))
        ) {
            return false;
        }

        DB::table('game_intercept_guess_validations')->updateOrInsert(
            [
                'guess_id' => $guess->getKey(),
                'voter_id' => $user->getKey(),
            ],
            [
                'accept' => $accept,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        if (! $accept) {
            $guess->update(['status' => GameInterceptGuessStatus::Rejected]);
            $this->handleRejectedAttempt($play, $round);
            GamePlayUpdated::dispatch($play);

            return true;
        }

        $validatorIds = $this->activeIds($play, array_values(array_unique([...$round->clue_giver_ids, ...$round->defender_ids])));
        $acceptedIds = DB::table('game_intercept_guess_validations')
            ->where('guess_id', $guess->getKey())
            ->where('accept', true)
            ->whereIn('voter_id', $validatorIds)
            ->pluck('voter_id')
            ->all();

        if ($validatorIds !== [] && count($acceptedIds) >= count($validatorIds)) {
            $guess->update(['status' => GameInterceptGuessStatus::Accepted]);
            $this->handleAcceptedAttempt($play, $round);
        }

        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Advances from `round_summary` to the next round, or ends the play after the final turn.
     */
    public function startNextRound(GamePlay $play): bool
    {
        $round = $play->currentInterceptRound();
        if ($round === null || ! $round->isRoundSummary()) {
            return false;
        }

        $round->update(['status' => GameInterceptRoundStatus::Ended]);

        if ($round->number >= $play->intercept_rounds * 2) {
            $play->finish(GamePlayEndReason::Organizer);

            return true;
        }

        $started = $this->startRound($play);
        if ($started) {
            GamePlayUpdated::dispatch($play);
        }

        return $started;
    }

    /**
     * Sends a private message in the user's current team/role chat scope.
     */
    public function sendMessage(GamePlay $play, User $user, string $text): ?GameInterceptMessage
    {
        if ($play->status !== GamePlayStatus::Playing || $play->isPaused()) {
            return null;
        }

        $round = $play->currentInterceptRound();
        if ($round === null || $round->isRoundSummary() || $round->isEnded()) {
            return null;
        }

        $scope = $round->chatScopeFor($user->getKey());
        if ($scope === null) {
            return null;
        }

        $trimmed = mb_substr(trim($text), 0, self::MESSAGE_MAX_LENGTH);
        if ($trimmed === '') {
            return null;
        }

        $message = $round->messages()->create([
            'scope' => $scope,
            'user_id' => $user->getKey(),
            'user_name' => $user->name,
            'text' => $trimmed,
        ]);

        GameInterceptMessageSent::dispatch($play, $scope, [
            'id' => $message->id,
            'scope' => $scope->value,
            'user_id' => $message->user_id,
            'user_name' => $message->user_name,
            'text' => $message->text,
            'sent_at' => $message->created_at?->toIso8601String() ?? now()->toIso8601String(),
        ]);

        return $message;
    }

    /**
     * Applies any due deadline transition on the current Intercept round.
     */
    public function advance(GamePlay $play): bool
    {
        $round = $play->currentInterceptRound();
        if ($round === null) {
            return $this->startRound($play);
        }

        if ($round->phase_ends_at === null || now()->lt($round->phase_ends_at)) {
            return false;
        }

        if ($round->isChoosingWord()) {
            $activeGivers = $this->activeIds($play, $round->clue_giver_ids);
            $leaders = $this->leadingWordIds($round, $activeGivers);
            $pool = $leaders !== [] ? $leaders : ($round->word_choices ?? []);
            if ($pool === []) {
                return false;
            }
            $chosenId = $pool[array_rand($pool)];
            $this->beginWritingClues($play, $round, $chosenId);

            return true;
        }

        if ($round->isWritingClues()) {
            if ($round->attacking_clues_locked_at === null) {
                $this->tryLockTeam($play, $round, $round->attacking_team, force: true);
            }
            $round->refresh();
            if ($round->isWritingClues() && $round->defending_clues_locked_at === null) {
                $this->tryLockTeam($play, $round, $round->defendingTeam(), force: true);
            }

            return true;
        }

        if ($round->isComparingClues()) {
            $this->resolveComparison($play, $round, force: true);

            return true;
        }

        if ($round->isGuessing()) {
            $attemptNumber = $round->attempts_used + 1;
            $validating = $round->guesses()
                ->where('attempt_number', $attemptNumber)
                ->where('status', GameInterceptGuessStatus::Validating)
                ->first();

            if ($validating !== null) {
                $validating->update(['status' => GameInterceptGuessStatus::Rejected]);
                $this->handleRejectedAttempt($play, $round);

                return true;
            }

            $activeGuessers = $this->activeIds($play, $round->guesser_ids);
            $leadingIds = $this->leadingGuessIds($round, $attemptNumber, $activeGuessers);
            if ($leadingIds !== []) {
                $chosenId = $leadingIds[array_rand($leadingIds)];
                GameInterceptGuess::query()->whereKey($chosenId)->update(['status' => GameInterceptGuessStatus::Validating]);
                $this->resetPhaseTimer($play, $round, $play->intercept_guessing_seconds);

                return true;
            }

            $this->handleRejectedAttempt($play, $round);

            return true;
        }

        return false;
    }

    /**
     * Shifts Intercept phase timestamps forward after resuming from a pause.
     */
    public function unpause(GamePlay $play, int $pausedForMs): void
    {
        $round = $play->currentInterceptRound();
        if ($round === null || $round->isRoundSummary() || $round->isEnded()) {
            return;
        }

        $updates = [];
        if ($round->phase_started_at !== null) {
            $updates['phase_started_at'] = $round->phase_started_at->copy()->addMilliseconds($pausedForMs);
        }
        if ($round->phase_ends_at !== null) {
            $updates['phase_ends_at'] = $round->phase_ends_at->copy()->addMilliseconds($pausedForMs);
        }
        if ($updates !== []) {
            $round->update($updates);
            if (isset($updates['phase_ends_at']) && $updates['phase_ends_at']->isFuture()) {
                AdvanceGamePlay::dispatch($play)->delay($updates['phase_ends_at']);
            }
        }
    }

    /**
     * Returns whether the current `choosing_word` phase has all active clue-givers voted in a tie.
     */
    public function hasWordTie(GamePlay $play, GameInterceptRound $round): bool
    {
        if (! $round->isChoosingWord()) {
            return false;
        }

        $activeGivers = $this->activeIds($play, $round->clue_giver_ids);
        $votes = $round->word_choice_votes ?? [];
        if ($activeGivers === [] || count(array_intersect($activeGivers, array_keys($votes))) < count($activeGivers)) {
            return false;
        }

        return count($this->leadingWordIds($round, $activeGivers)) > 1;
    }

    /**
     * Returns whether the given team has a tie at the Nth clue cutoff in `writing_clues`.
     */
    public function hasClueCutoffTie(GamePlay $play, GameInterceptRound $round, GameTeam $team): bool
    {
        if (! $round->isWritingClues()) {
            return false;
        }

        $n = $play->intercept_clues_count;
        $clues = $this->cluesSortedByVotes($round, $team);
        if ($clues->count() <= $n) {
            return false;
        }

        return (int) $clues->get($n - 1)->votes_count === (int) $clues->get($n)->votes_count;
    }

    /**
     * Returns whether any match proposal in `comparing_clues` is currently tied (including 0/0 unvoted).
     */
    public function hasMatchTie(GameInterceptRound $round): bool
    {
        if (! $round->isComparingClues()) {
            return false;
        }

        $proposals = $round->matchProposals()->with('votes')->get();
        foreach ($proposals as $proposal) {
            $accepts = $proposal->votes->where('accept', true)->count();
            $rejects = $proposal->votes->where('accept', false)->count();
            if ($accepts === $rejects) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns whether all active guessers have voted in the current attempt and produced a tie.
     */
    public function hasGuessTie(GamePlay $play, GameInterceptRound $round): bool
    {
        if (! $round->isGuessing()) {
            return false;
        }

        $attemptNumber = $round->attempts_used + 1;
        $hasValidating = $round->guesses()
            ->where('attempt_number', $attemptNumber)
            ->where('status', GameInterceptGuessStatus::Validating)
            ->exists();
        if ($hasValidating) {
            return false;
        }

        $activeGuessers = $this->activeIds($play, $round->guesser_ids);
        if (count($activeGuessers) <= 1) {
            return false;
        }

        $attemptGuessIds = $round->guesses()->where('attempt_number', $attemptNumber)->pluck('id')->all();
        if ($attemptGuessIds === []) {
            return false;
        }

        $voterCount = DB::table('game_intercept_guess_votes')
            ->whereIn('guess_id', $attemptGuessIds)
            ->whereIn('voter_id', $activeGuessers)
            ->distinct('voter_id')
            ->count('voter_id');
        if ($voterCount < count($activeGuessers)) {
            return false;
        }

        return count($this->leadingGuessIds($round, $attemptNumber, $activeGuessers)) > 1;
    }

    private function beginWritingClues(GamePlay $play, GameInterceptRound $round, string $wordId): void
    {
        $word = $play->words()->whereKey($wordId)->first();
        if ($word === null) {
            $word = $play->words()->firstOrFail();
        }
        $now = now();
        $word->update(['offered_at' => $now]);
        $phaseEndsAt = $this->deadlineFor($now, $play->intercept_writing_seconds);

        $round->update([
            'status' => GameInterceptRoundStatus::WritingClues,
            'word' => $word->name,
            'word_group_name' => $word->word_group_name,
            'ready_user_ids' => [],
            'phase_started_at' => $now,
            'phase_ends_at' => $phaseEndsAt,
        ]);

        $this->scheduleDeadline($play, $phaseEndsAt);
    }

    private function tryLockTeam(GamePlay $play, GameInterceptRound $round, GameTeam $team, bool $force): void
    {
        $lockColumn = $team === $round->attacking_team ? 'attacking_clues_locked_at' : 'defending_clues_locked_at';
        if ($round->{$lockColumn} !== null) {
            return;
        }

        $teamMembers = $this->activeIds($play, $this->roleIdsForTeam($round, $team));
        $ready = $round->ready_user_ids ?? [];

        if (! $force) {
            if ($teamMembers === [] || count(array_intersect($teamMembers, $ready)) < count($teamMembers)) {
                return;
            }
        }

        $n = $play->intercept_clues_count;
        $clues = $this->cluesSortedByVotes($round, $team);

        if (! $force) {
            if ($clues->count() < $n) {
                return;
            }
            if ($this->hasClueCutoffTie($play, $round, $team)) {
                return;
            }
        }

        // Select top N clues; if forced with a cutoff tie, break the tie randomly.
        if ($clues->count() <= $n) {
            $selected = $clues->values();
        } else {
            $cutoffVotes = (int) $clues->get($n - 1)->votes_count;
            $above = $clues->filter(fn (GameInterceptClue $c): bool => (int) $c->votes_count > $cutoffVotes)->values();
            $tied = $clues->filter(fn (GameInterceptClue $c): bool => (int) $c->votes_count === $cutoffVotes)->shuffle()->values();
            $needed = $n - $above->count();
            $selected = $above->concat($tied->take($needed))->values();
        }

        if ($team === $round->attacking_team) {
            // Preserve custom reveal_order chosen by attacking team.
            $ordered = $selected->sortBy([
                fn (GameInterceptClue $a, GameInterceptClue $b): int => ($a->reveal_order ?? PHP_INT_MAX) <=> ($b->reveal_order ?? PHP_INT_MAX),
                fn (GameInterceptClue $a, GameInterceptClue $b): int => strcmp((string) $a->created_at, (string) $b->created_at),
            ])->values();
            foreach ($ordered as $index => $clue) {
                $clue->update(['is_selected' => true, 'reveal_order' => $index + 1]);
            }
        } else {
            foreach ($selected as $clue) {
                $clue->update(['is_selected' => true]);
            }
        }

        $round->update([$lockColumn => now()]);
        $round->refresh();

        if ($round->attacking_clues_locked_at !== null && $round->defending_clues_locked_at !== null) {
            $selectedAttackingCount = $round->clues()
                ->where('team', $round->attacking_team)
                ->where('is_selected', true)
                ->count();
            if ($selectedAttackingCount === 0) {
                $this->finishRound($play, $round, false, 0);
            } else {
                $this->beginComparingClues($play, $round);
            }
        }
    }

    private function beginComparingClues(GamePlay $play, GameInterceptRound $round): void
    {
        $attackingClues = $round->clues()
            ->where('team', $round->attacking_team)
            ->where('is_selected', true)
            ->get();
        $defendingClues = $round->clues()
            ->where('team', $round->defendingTeam())
            ->where('is_selected', true)
            ->get();

        // Pre-create unvoted proposals for normalized-identical clues (still resolved by majority vote).
        foreach ($attackingClues as $aClue) {
            $normA = GamePlay::normalize($aClue->text);
            foreach ($defendingClues as $dClue) {
                if ($normA !== '' && $normA === GamePlay::normalize($dClue->text)) {
                    GameInterceptMatchProposal::query()->firstOrCreate(
                        [
                            'game_intercept_round_id' => $round->getKey(),
                            'attacking_clue_id' => $aClue->getKey(),
                            'defending_clue_id' => $dClue->getKey(),
                        ],
                        [
                            'proposer_id' => null,
                            'is_accepted' => null,
                        ],
                    );
                }
            }
        }

        $now = now();
        $phaseEndsAt = $this->deadlineFor($now, $play->intercept_comparing_seconds);

        $round->update([
            'status' => GameInterceptRoundStatus::ComparingClues,
            'ready_user_ids' => [],
            'phase_started_at' => $now,
            'phase_ends_at' => $phaseEndsAt,
        ]);

        $this->scheduleDeadline($play, $phaseEndsAt);
    }

    private function resolveComparison(GamePlay $play, GameInterceptRound $round, bool $force): void
    {
        $voters = $this->activeIds($play, array_values(array_unique([...$round->clue_giver_ids, ...$round->defender_ids])));
        $ready = $round->ready_user_ids ?? [];

        if (! $force) {
            if ($voters === [] || count(array_intersect($voters, $ready)) < count($voters)) {
                return;
            }
            if ($this->hasMatchTie($round)) {
                return;
            }
        }

        $proposals = $round->matchProposals()->with('votes')->get();
        $acceptedCandidates = [];

        foreach ($proposals as $proposal) {
            $accepts = $proposal->votes->where('accept', true)->count();
            $rejects = $proposal->votes->where('accept', false)->count();

            if ($accepts > $rejects) {
                $acceptedCandidates[] = ['proposal' => $proposal, 'margin' => $accepts - $rejects];
            } elseif ($accepts === $rejects && $accepts > 0 && $force) {
                if (random_int(0, 1) === 1) {
                    $acceptedCandidates[] = ['proposal' => $proposal, 'margin' => 0];
                } else {
                    $proposal->update(['is_accepted' => false]);
                }
            } else {
                $proposal->update(['is_accepted' => false]);
            }
        }

        // Enforce 1-to-1 matching ordered by margin DESC, then created_at ASC.
        usort($acceptedCandidates, function (array $a, array $b): int {
            if ($a['margin'] !== $b['margin']) {
                return $b['margin'] <=> $a['margin'];
            }

            return strcmp((string) $a['proposal']->created_at, (string) $b['proposal']->created_at);
        });

        $usedAttacking = [];
        $usedDefending = [];
        $matchedCount = 0;

        foreach ($acceptedCandidates as $entry) {
            /** @var GameInterceptMatchProposal $proposal */
            $proposal = $entry['proposal'];
            if (isset($usedAttacking[$proposal->attacking_clue_id]) || isset($usedDefending[$proposal->defending_clue_id])) {
                $proposal->update(['is_accepted' => false]);

                continue;
            }
            $proposal->update(['is_accepted' => true]);
            $usedAttacking[$proposal->attacking_clue_id] = true;
            $usedDefending[$proposal->defending_clue_id] = true;
            GameInterceptClue::query()->whereKey($proposal->attacking_clue_id)->update(['is_matched' => true]);
            $matchedCount++;
        }

        $selectedAttackingCount = $round->clues()
            ->where('team', $round->attacking_team)
            ->where('is_selected', true)
            ->count();
        $cleanSweep = $matchedCount > 0 && $matchedCount === $selectedAttackingCount;
        $defendingPoints = $matchedCount + ($cleanSweep ? 1 : 0);

        $round->update([
            'clean_sweep' => $cleanSweep,
            'defending_points' => $defendingPoints,
        ]);

        $this->beginGuessing($play, $round, $selectedAttackingCount);
    }

    private function beginGuessing(GamePlay $play, GameInterceptRound $round, int $selectedAttackingCount): void
    {
        $now = now();
        $phaseEndsAt = $this->deadlineFor($now, $play->intercept_guessing_seconds);
        $revealedCount = $play->intercept_clue_reveal_mode === GameInterceptClueRevealMode::All
            ? $selectedAttackingCount
            : min(1, $selectedAttackingCount);

        $round->update([
            'status' => GameInterceptRoundStatus::Guessing,
            'revealed_clues_count' => $revealedCount,
            'attempts_used' => 0,
            'ready_user_ids' => [],
            'phase_started_at' => $now,
            'phase_ends_at' => $phaseEndsAt,
        ]);

        $this->scheduleDeadline($play, $phaseEndsAt);
    }

    private function tryPromoteLeadingGuess(GamePlay $play, GameInterceptRound $round, int $attemptNumber, array $activeGuessers): void
    {
        $attemptGuessIds = $round->guesses()
            ->where('attempt_number', $attemptNumber)
            ->where('status', GameInterceptGuessStatus::Proposed)
            ->pluck('id')
            ->all();
        if ($attemptGuessIds === []) {
            return;
        }

        $votedCount = DB::table('game_intercept_guess_votes')
            ->whereIn('guess_id', $attemptGuessIds)
            ->whereIn('voter_id', $activeGuessers)
            ->distinct('voter_id')
            ->count('voter_id');

        if ($votedCount < count($activeGuessers)) {
            return;
        }

        $leaders = $this->leadingGuessIds($round, $attemptNumber, $activeGuessers);
        if (count($leaders) === 1) {
            GameInterceptGuess::query()->whereKey($leaders[0])->update(['status' => GameInterceptGuessStatus::Validating]);
            $this->resetPhaseTimer($play, $round, $play->intercept_guessing_seconds);
        }
    }

    private function handleAcceptedAttempt(GamePlay $play, GameInterceptRound $round): void
    {
        $selectedCount = $round->clues()
            ->where('team', $round->attacking_team)
            ->where('is_selected', true)
            ->count();
        $n = $selectedCount > 0 ? $selectedCount : $play->intercept_clues_count;
        $currentAttempt = $round->attempts_used + 1;

        $points = $play->intercept_clue_reveal_mode === GameInterceptClueRevealMode::OneByOne
            ? max(1, $n - ($round->revealed_clues_count - 1))
            : max(1, $n - ($currentAttempt - 1));

        $this->finishRound($play, $round, true, $points);
    }

    private function handleRejectedAttempt(GamePlay $play, GameInterceptRound $round): void
    {
        $newAttemptsUsed = $round->attempts_used + 1;
        $round->update(['attempts_used' => $newAttemptsUsed]);

        if ($newAttemptsUsed >= $play->intercept_max_guesses) {
            $this->finishRound($play, $round, false, 0);

            return;
        }

        $selectedCount = $round->clues()
            ->where('team', $round->attacking_team)
            ->where('is_selected', true)
            ->count();
        $nextRevealed = $play->intercept_clue_reveal_mode === GameInterceptClueRevealMode::OneByOne
            ? min($selectedCount, $round->revealed_clues_count + 1)
            : $round->revealed_clues_count;

        $round->update(['revealed_clues_count' => $nextRevealed]);
        $this->resetPhaseTimer($play, $round, $play->intercept_guessing_seconds);
    }

    private function finishRound(GamePlay $play, GameInterceptRound $round, bool $wordFound, int $attackingPoints): void
    {
        $round->update([
            'status' => GameInterceptRoundStatus::RoundSummary,
            'word_found' => $wordFound,
            'attacking_points' => $attackingPoints,
            'phase_started_at' => null,
            'phase_ends_at' => null,
            'ended_at' => now(),
        ]);

        $this->awardTeamPoints($play, $round->attacking_team, $attackingPoints);
        $this->awardTeamPoints($play, $round->defendingTeam(), $round->defending_points);
    }

    private function awardTeamPoints(GamePlay $play, GameTeam $team, int $points): void
    {
        if ($points <= 0) {
            return;
        }

        $column = $team === GameTeam::A ? 'team_a_score' : 'team_b_score';
        $play->increment($column, $points);

        DB::table('game_play_participants')
            ->where('game_play_id', $play->getKey())
            ->where('team', $team->value)
            ->whereNull('excluded_at')
            ->increment('score', $points);
    }

    private function resetPhaseTimer(GamePlay $play, GameInterceptRound $round, ?int $seconds): void
    {
        $now = now();
        $phaseEndsAt = $this->deadlineFor($now, $seconds);
        $round->update([
            'phase_started_at' => $now,
            'phase_ends_at' => $phaseEndsAt,
        ]);
        $this->scheduleDeadline($play, $phaseEndsAt);
    }

    private function deadlineFor(Carbon $now, ?int $seconds): ?Carbon
    {
        return $seconds !== null && $seconds > 0 ? $now->copy()->addSeconds($seconds) : null;
    }

    private function scheduleDeadline(GamePlay $play, ?Carbon $phaseEndsAt): void
    {
        if ($phaseEndsAt !== null && $phaseEndsAt->isFuture()) {
            AdvanceGamePlay::dispatch($play)->delay($phaseEndsAt);
        }
    }

    /**
     * @return list<string>
     */
    private function teamPlayerIds(GamePlay $play, GameTeam $team): array
    {
        $connected = $play->connectedParticipants()
            ->filter(fn (User $u): bool => $u->participation->team === $team)
            ->modelKeys();

        if ($connected !== []) {
            return array_values($connected);
        }

        return array_values(
            $play->participants()
                ->wherePivot('team', $team->value)
                ->wherePivotNull('excluded_at')
                ->orderByPivot('turn_order')
                ->pluck('users.id')
                ->all(),
        );
    }

    /**
     * Picks `$count` guessers prioritizing players who have guessed the fewest times so far (tiebreak: turn_order).
     *
     * @param  list<string>  $attackingIds
     * @return list<string>
     */
    private function pickGuessers(GamePlay $play, array $attackingIds, int $count): array
    {
        $pastGuessCounts = array_fill_keys($attackingIds, 0);
        $previousRounds = $play->interceptRounds()->pluck('guesser_ids');
        foreach ($previousRounds as $guesserList) {
            foreach ($guesserList ?? [] as $id) {
                if (isset($pastGuessCounts[$id])) {
                    $pastGuessCounts[$id]++;
                }
            }
        }

        $orderMap = array_flip($attackingIds);
        $sorted = $attackingIds;
        usort($sorted, function (string $a, string $b) use ($pastGuessCounts, $orderMap): int {
            if ($pastGuessCounts[$a] !== $pastGuessCounts[$b]) {
                return $pastGuessCounts[$a] <=> $pastGuessCounts[$b];
            }

            return $orderMap[$a] <=> $orderMap[$b];
        });

        return array_slice($sorted, 0, $count);
    }

    /**
     * @param  list<string>  $roleIds
     * @return list<string>
     */
    private function activeIds(GamePlay $play, array $roleIds): array
    {
        $connectedIds = $play->connectedParticipants()->modelKeys();
        $active = array_values(array_intersect($roleIds, $connectedIds));

        return $active !== [] ? $active : $roleIds;
    }

    /**
     * @return list<string>
     */
    private function roleIdsForTeam(GameInterceptRound $round, GameTeam $team): array
    {
        return $team === $round->attacking_team ? ($round->clue_giver_ids ?? []) : ($round->defender_ids ?? []);
    }

    private function writableTeamFor(GameInterceptRound $round, string $userId): ?GameTeam
    {
        if ($round->isClueGiver($userId) && $round->attacking_clues_locked_at === null) {
            return $round->attacking_team;
        }
        if ($round->isDefender($userId) && $round->defending_clues_locked_at === null) {
            return $round->defendingTeam();
        }

        return null;
    }

    private function clearReadyForTeam(GameInterceptRound $round, GameTeam $team): void
    {
        $teamIds = $this->roleIdsForTeam($round, $team);
        $ready = array_values(array_diff($round->ready_user_ids ?? [], $teamIds));
        $round->update(['ready_user_ids' => $ready]);
    }

    /**
     * @return Collection<int, GameInterceptClue>
     */
    private function cluesSortedByVotes(GameInterceptRound $round, GameTeam $team): Collection
    {
        return $round->clues()
            ->where('team', $team)
            ->withCount('votes')
            ->get()
            ->sortBy([
                fn (GameInterceptClue $a, GameInterceptClue $b): int => (int) $b->votes_count <=> (int) $a->votes_count,
                fn (GameInterceptClue $a, GameInterceptClue $b): int => strcmp((string) $a->created_at, (string) $b->created_at),
            ])
            ->values();
    }

    /**
     * @param  list<string>  $activeGivers
     * @return list<string>
     */
    private function leadingWordIds(GameInterceptRound $round, array $activeGivers): array
    {
        $counts = [];
        $votes = $round->word_choice_votes ?? [];
        foreach ($activeGivers as $giverId) {
            if (isset($votes[$giverId])) {
                $wordId = $votes[$giverId];
                $counts[$wordId] = ($counts[$wordId] ?? 0) + 1;
            }
        }
        if ($counts === []) {
            return [];
        }
        $max = max($counts);

        return array_keys(array_filter($counts, fn (int $count): bool => $count === $max));
    }

    /**
     * @param  list<string>  $activeGuessers
     * @return list<string>
     */
    private function leadingGuessIds(GameInterceptRound $round, int $attemptNumber, array $activeGuessers): array
    {
        $attemptGuessIds = $round->guesses()
            ->where('attempt_number', $attemptNumber)
            ->where('status', GameInterceptGuessStatus::Proposed)
            ->pluck('id')
            ->all();
        if ($attemptGuessIds === []) {
            return [];
        }

        $rows = DB::table('game_intercept_guess_votes')
            ->selectRaw('guess_id, count(*) as total')
            ->whereIn('guess_id', $attemptGuessIds)
            ->whereIn('voter_id', $activeGuessers)
            ->groupBy('guess_id')
            ->get();
        if ($rows->isEmpty()) {
            return [];
        }

        $max = (int) $rows->max('total');

        return $rows
            ->filter(fn ($row): bool => (int) $row->total === $max)
            ->pluck('guess_id')
            ->values()
            ->all();
    }
}
