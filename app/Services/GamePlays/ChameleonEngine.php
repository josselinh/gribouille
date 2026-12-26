<?php

namespace App\Services\GamePlays;

use App\Enums\GameChameleonOutcome;
use App\Enums\GameChameleonRoundStatus;
use App\Events\GamePlayUpdated;
use App\Jobs\AdvanceGamePlay;
use App\Models\GameChameleonRound;
use App\Models\GamePlay;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Encapsulates Chameleon mode mechanics inside a locked `GamePlay`:
 * shared word grid, secret word hidden from the chameleon, turn-based 1-word clues,
 * secret voting, last-chance grid guess, scoring, pause shifting, and deadlines.
 */
class ChameleonEngine
{
    /**
     * Starts a new Chameleon round if at least 3 players are connected and words exist.
     */
    public function startRound(GamePlay $play): bool
    {
        $connected = $play->connectedParticipants();
        if ($connected->count() < $play->minPlayers() || ! $play->words()->exists()) {
            return false;
        }

        $gridSize = max(3, min($play->chameleon_grid_size, 16));
        $wordPool = $play->words()
            ->orderByRaw('offered_at is not null')
            ->orderBy('offered_at')
            ->inRandomOrder()
            ->limit($gridSize)
            ->get();

        if ($wordPool->isEmpty()) {
            return false;
        }

        $gridWords = $wordPool
            ->shuffle()
            ->values()
            ->map(fn ($word): array => [
                'name' => $word->name,
                'word_group_name' => $word->word_group_name,
            ])
            ->all();

        $secretIndex = random_int(0, count($gridWords) - 1);
        $secretWordName = $gridWords[$secretIndex]['name'];
        $play->words()->where('name', $secretWordName)->update(['offered_at' => now()]);

        $shuffled = $connected->shuffle()->values();
        $previousRound = $play->currentChameleonRound();
        $candidates = $shuffled
            ->reject(fn (User $player): bool => $previousRound !== null && $player->getKey() === $previousRound->chameleon_id)
            ->values();
        $chameleon = ($candidates->isNotEmpty() ? $candidates : $shuffled)->random();

        $lastNumber = (int) $play->chameleonRounds()->max('number');
        $now = now();
        $phaseEndsAt = $this->deadlineFor($now, $play->chameleon_clue_seconds);

        $play->chameleonRounds()->create([
            'number' => $lastNumber + 1,
            'status' => GameChameleonRoundStatus::GivingClues,
            'grid_words' => $gridWords,
            'secret_word_index' => $secretIndex,
            'chameleon_id' => $chameleon->getKey(),
            'player_ids' => $shuffled->modelKeys(),
            'total_laps' => $play->chameleon_clue_laps,
            'current_lap' => 1,
            'current_turn_index' => 0,
            'phase_started_at' => $now,
            'phase_ends_at' => $phaseEndsAt,
            'started_at' => $now,
        ]);

        $this->scheduleDeadline($play, $phaseEndsAt);

        return true;
    }

    /**
     * Records the current speaker's clue (rejecting exact matches to the secret word) and advances turn order.
     */
    public function submitClue(GamePlay $play, User $user, string $text): bool
    {
        if ($play->isPaused()) {
            return false;
        }

        $round = $play->currentChameleonRound();
        if ($round === null || ! $round->isGivingClues() || $round->currentSpeakerId() !== $user->getKey()) {
            return false;
        }

        $trimmed = mb_substr(trim($text), 0, GamePlay::CHAMELEON_CLUE_MAX_LENGTH);
        $normalized = GamePlay::normalize($trimmed);
        if ($trimmed === '' || $normalized === '') {
            return false;
        }

        if ($normalized === GamePlay::normalize($round->secretWord())) {
            return false;
        }

        $round->clues()->create([
            'lap' => $round->current_lap,
            'turn_index' => $round->current_turn_index,
            'author_id' => $user->getKey(),
            'text' => $trimmed,
        ]);

        $this->advanceClueTurn($play, $round);
        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Casts or updates a player's secret vote accusing another player.
     */
    public function vote(GamePlay $play, User $voter, User $accused): bool
    {
        if ($play->isPaused()) {
            return false;
        }

        $round = $play->currentChameleonRound();
        if (
            $round === null
            || ! $round->isVoting()
            || ! $round->hasPlayer($voter->getKey())
            || ! $round->hasPlayer($accused->getKey())
            || $voter->getKey() === $accused->getKey()
        ) {
            return false;
        }

        DB::table('game_chameleon_votes')->updateOrInsert(
            [
                'game_chameleon_round_id' => $round->getKey(),
                'voter_id' => $voter->getKey(),
            ],
            [
                'accused_id' => $accused->getKey(),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        $connectedIds = $play->connectedParticipants()->modelKeys();
        $activeVoters = array_values(array_intersect($round->player_ids ?? [], $connectedIds));
        $votedCount = DB::table('game_chameleon_votes')
            ->where('game_chameleon_round_id', $round->getKey())
            ->whereIn('voter_id', $activeVoters)
            ->count();

        if ($activeVoters !== [] && $votedCount >= count($activeVoters)) {
            $this->resolveVote($play, $round);
        }

        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Submits the caught chameleon's single click-to-guess attempt on the grid.
     */
    public function submitGuess(GamePlay $play, User $user, int $wordIndex): bool
    {
        if ($play->isPaused()) {
            return false;
        }

        $round = $play->currentChameleonRound();
        if (
            $round === null
            || ! $round->isGuessing()
            || $round->chameleon_id !== $user->getKey()
            || $wordIndex < 0
            || $wordIndex >= count($round->grid_words ?? [])
        ) {
            return false;
        }

        if ($wordIndex === $round->secret_word_index) {
            $this->awardPoints($play, [$user->getKey()], GamePlay::CHAMELEON_GUESSED_POINTS);
            $round->update([
                'status' => GameChameleonRoundStatus::Revealing,
                'chameleon_guess_index' => $wordIndex,
                'outcome' => GameChameleonOutcome::ChameleonGuessed,
                'phase_started_at' => null,
                'phase_ends_at' => null,
                'ended_at' => now(),
            ]);
        } else {
            $insiderIds = array_values(array_diff($round->player_ids ?? [], [$round->chameleon_id]));
            $this->awardPoints($play, $insiderIds, GamePlay::CHAMELEON_INSIDER_WIN_POINTS);
            $round->update([
                'status' => GameChameleonRoundStatus::Revealing,
                'chameleon_guess_index' => $wordIndex,
                'outcome' => GameChameleonOutcome::InsidersWon,
                'phase_started_at' => null,
                'phase_ends_at' => null,
                'ended_at' => now(),
            ]);
        }

        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Advances from `revealing` to a brand new round.
     */
    public function startNextRound(GamePlay $play): bool
    {
        $round = $play->currentChameleonRound();
        if ($round === null || ! $round->isRevealing()) {
            return false;
        }

        $round->update(['status' => GameChameleonRoundStatus::Ended]);
        $started = $this->startRound($play);
        if ($started) {
            GamePlayUpdated::dispatch($play);
        }

        return $started;
    }

    /**
     * Applies any due transition on the current Chameleon round.
     */
    public function advance(GamePlay $play): bool
    {
        $round = $play->currentChameleonRound();
        if ($round === null) {
            return $this->startRound($play);
        }

        if ($round->isGivingClues()) {
            $connectedIds = $play->connectedParticipants()->modelKeys();
            if ($round->chameleon_id !== null && ! in_array($round->chameleon_id, $connectedIds, true)) {
                $round->update([
                    'status' => GameChameleonRoundStatus::Revealing,
                    'outcome' => GameChameleonOutcome::ChameleonLeft,
                    'phase_started_at' => null,
                    'phase_ends_at' => null,
                    'ended_at' => now(),
                ]);

                return true;
            }

            $speakerId = $round->currentSpeakerId();
            $speakerAbsent = $speakerId === null || ! in_array($speakerId, $connectedIds, true);
            $timeUp = $round->phase_ends_at !== null && now()->gte($round->phase_ends_at);
            if ($speakerAbsent || $timeUp) {
                $this->advanceClueTurn($play, $round);

                return true;
            }

            return false;
        }

        if ($round->isVoting()) {
            $connectedIds = $play->connectedParticipants()->modelKeys();
            $activeVoters = array_values(array_intersect($round->player_ids ?? [], $connectedIds));
            $votedCount = DB::table('game_chameleon_votes')
                ->where('game_chameleon_round_id', $round->getKey())
                ->whereIn('voter_id', $activeVoters)
                ->count();
            $allVoted = $activeVoters !== [] && $votedCount >= count($activeVoters);
            $timeUp = $round->phase_ends_at !== null && now()->gte($round->phase_ends_at);

            if ($allVoted || $timeUp) {
                $this->resolveVote($play, $round);

                return true;
            }

            return false;
        }

        if ($round->isGuessing()) {
            $timeUp = $round->phase_ends_at !== null && now()->gte($round->phase_ends_at);
            if ($timeUp) {
                $insiderIds = array_values(array_diff($round->player_ids ?? [], [$round->chameleon_id]));
                $this->awardPoints($play, $insiderIds, GamePlay::CHAMELEON_INSIDER_WIN_POINTS);
                $round->update([
                    'status' => GameChameleonRoundStatus::Revealing,
                    'outcome' => GameChameleonOutcome::InsidersWon,
                    'phase_started_at' => null,
                    'phase_ends_at' => null,
                    'ended_at' => now(),
                ]);

                return true;
            }
        }

        return false;
    }

    /**
     * Shifts phase timestamps forward after resuming from a pause.
     */
    public function unpause(GamePlay $play, int $pausedForMs): void
    {
        $round = $play->currentChameleonRound();
        if ($round === null || $round->isRevealing() || $round->isEnded()) {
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

    private function advanceClueTurn(GamePlay $play, GameChameleonRound $round): void
    {
        $playerIds = $round->player_ids ?? [];
        $count = count($playerIds);
        $connectedIds = $play->connectedParticipants()->modelKeys();

        $nextLap = $round->current_lap;
        $nextIndex = $round->current_turn_index + 1;

        while (true) {
            if ($nextIndex >= $count) {
                $nextLap++;
                $nextIndex = 0;
            }
            if ($nextLap > $round->total_laps) {
                $now = now();
                $phaseEndsAt = $this->deadlineFor($now, $play->chameleon_voting_seconds);
                $round->update([
                    'status' => GameChameleonRoundStatus::Voting,
                    'phase_started_at' => $now,
                    'phase_ends_at' => $phaseEndsAt,
                ]);
                $this->scheduleDeadline($play, $phaseEndsAt);

                return;
            }

            $candidateId = $playerIds[$nextIndex] ?? null;
            if ($candidateId !== null && in_array($candidateId, $connectedIds, true)) {
                $now = now();
                $phaseEndsAt = $this->deadlineFor($now, $play->chameleon_clue_seconds);
                $round->update([
                    'current_lap' => $nextLap,
                    'current_turn_index' => $nextIndex,
                    'phase_started_at' => $now,
                    'phase_ends_at' => $phaseEndsAt,
                ]);
                $this->scheduleDeadline($play, $phaseEndsAt);

                return;
            }

            $nextIndex++;
        }
    }

    private function resolveVote(GamePlay $play, GameChameleonRound $round): void
    {
        $tallies = DB::table('game_chameleon_votes')
            ->selectRaw('accused_id, count(*) as total')
            ->where('game_chameleon_round_id', $round->getKey())
            ->groupBy('accused_id')
            ->get();

        $caught = false;
        if ($tallies->isNotEmpty()) {
            $max = (int) $tallies->max('total');
            $leaders = $tallies
                ->filter(fn ($row): bool => (int) $row->total === $max)
                ->pluck('accused_id')
                ->all();
            $caught = count($leaders) === 1 && $leaders[0] === $round->chameleon_id;
        }

        if ($caught) {
            $now = now();
            $phaseEndsAt = $this->deadlineFor($now, $play->chameleon_guessing_seconds);
            $round->update([
                'status' => GameChameleonRoundStatus::Guessing,
                'phase_started_at' => $now,
                'phase_ends_at' => $phaseEndsAt,
            ]);
            $this->scheduleDeadline($play, $phaseEndsAt);

            return;
        }

        if ($round->chameleon_id !== null) {
            $this->awardPoints($play, [$round->chameleon_id], GamePlay::CHAMELEON_WIN_POINTS);
        }
        $round->update([
            'status' => GameChameleonRoundStatus::Revealing,
            'outcome' => GameChameleonOutcome::ChameleonEscaped,
            'phase_started_at' => null,
            'phase_ends_at' => null,
            'ended_at' => now(),
        ]);
    }

    /**
     * @param  list<string>  $userIds
     */
    private function awardPoints(GamePlay $play, array $userIds, int $points): void
    {
        if ($userIds === [] || $points <= 0) {
            return;
        }

        DB::table('game_play_participants')
            ->where('game_play_id', $play->getKey())
            ->whereIn('user_id', $userIds)
            ->increment('score', $points);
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
}
