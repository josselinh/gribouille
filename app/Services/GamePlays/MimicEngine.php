<?php

namespace App\Services\GamePlays;

use App\Enums\GameMimicOutcome;
use App\Enums\GameMimicRoundStatus;
use App\Events\GamePlayUpdated;
use App\Jobs\AdvanceGamePlay;
use App\Models\GameMimicRound;
use App\Models\GamePlay;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Encapsulates Mimic mode mechanics inside a locked `GamePlay`:
 * shared word grid, secret word hidden from the mimic, turn-based 1-word clues,
 * secret voting, last-chance grid guess, scoring, pause shifting, and deadlines.
 */
class MimicEngine
{
    /**
     * Starts a new Mimic round if at least 3 players are connected and words exist.
     */
    public function startRound(GamePlay $play): bool
    {
        $connected = $play->connectedParticipants();
        if ($connected->count() < $play->minPlayers() || ! $play->words()->exists()) {
            return false;
        }

        $gridSize = max(3, min($play->mimic_grid_size, 16));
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
        $previousRound = $play->currentMimicRound();
        $candidates = $shuffled
            ->reject(fn (User $player): bool => $previousRound !== null && $player->getKey() === $previousRound->mimic_id)
            ->values();
        $mimic = ($candidates->isNotEmpty() ? $candidates : $shuffled)->random();

        $lastNumber = (int) $play->mimicRounds()->max('number');
        $now = now();
        $phaseEndsAt = $this->deadlineFor($now, $play->mimic_clue_seconds);

        $play->mimicRounds()->create([
            'number' => $lastNumber + 1,
            'status' => GameMimicRoundStatus::GivingClues,
            'grid_words' => $gridWords,
            'secret_word_index' => $secretIndex,
            'mimic_id' => $mimic->getKey(),
            'player_ids' => $shuffled->modelKeys(),
            'total_laps' => $play->mimic_clue_laps,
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

        $round = $play->currentMimicRound();
        if ($round === null || ! $round->isGivingClues() || $round->currentSpeakerId() !== $user->getKey()) {
            return false;
        }

        $trimmed = mb_substr(trim($text), 0, GamePlay::MIMIC_CLUE_MAX_LENGTH);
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

        $round = $play->currentMimicRound();
        if (
            $round === null
            || ! $round->isVoting()
            || ! $round->hasPlayer($voter->getKey())
            || ! $round->hasPlayer($accused->getKey())
            || $voter->getKey() === $accused->getKey()
        ) {
            return false;
        }

        DB::table('game_mimic_votes')->updateOrInsert(
            [
                'game_mimic_round_id' => $round->getKey(),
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
        $votedCount = DB::table('game_mimic_votes')
            ->where('game_mimic_round_id', $round->getKey())
            ->whereIn('voter_id', $activeVoters)
            ->count();

        if ($activeVoters !== [] && $votedCount >= count($activeVoters)) {
            $this->resolveVote($play, $round);
        }

        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Submits the caught mimic's single click-to-guess attempt on the grid.
     */
    public function submitGuess(GamePlay $play, User $user, int $wordIndex): bool
    {
        if ($play->isPaused()) {
            return false;
        }

        $round = $play->currentMimicRound();
        if (
            $round === null
            || ! $round->isGuessing()
            || $round->mimic_id !== $user->getKey()
            || $wordIndex < 0
            || $wordIndex >= count($round->grid_words ?? [])
        ) {
            return false;
        }

        if ($wordIndex === $round->secret_word_index) {
            $this->awardPoints($play, [$user->getKey()], GamePlay::MIMIC_GUESSED_POINTS);
            $round->update([
                'status' => GameMimicRoundStatus::Revealing,
                'mimic_guess_index' => $wordIndex,
                'outcome' => GameMimicOutcome::MimicGuessed,
                'phase_started_at' => null,
                'phase_ends_at' => null,
                'ended_at' => now(),
            ]);
        } else {
            $insiderIds = array_values(array_diff($round->player_ids ?? [], [$round->mimic_id]));
            $this->awardPoints($play, $insiderIds, GamePlay::MIMIC_INSIDER_WIN_POINTS);
            $round->update([
                'status' => GameMimicRoundStatus::Revealing,
                'mimic_guess_index' => $wordIndex,
                'outcome' => GameMimicOutcome::InsidersWon,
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
        $round = $play->currentMimicRound();
        if ($round === null || ! $round->isRevealing()) {
            return false;
        }

        $round->update(['status' => GameMimicRoundStatus::Ended]);
        $started = $this->startRound($play);
        if ($started) {
            GamePlayUpdated::dispatch($play);
        }

        return $started;
    }

    /**
     * Applies any due transition on the current Mimic round.
     */
    public function advance(GamePlay $play): bool
    {
        $round = $play->currentMimicRound();
        if ($round === null) {
            return $this->startRound($play);
        }

        if ($round->isGivingClues()) {
            $connectedIds = $play->connectedParticipants()->modelKeys();
            if ($round->mimic_id !== null && ! in_array($round->mimic_id, $connectedIds, true)) {
                $round->update([
                    'status' => GameMimicRoundStatus::Revealing,
                    'outcome' => GameMimicOutcome::MimicLeft,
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
            $votedCount = DB::table('game_mimic_votes')
                ->where('game_mimic_round_id', $round->getKey())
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
                $insiderIds = array_values(array_diff($round->player_ids ?? [], [$round->mimic_id]));
                $this->awardPoints($play, $insiderIds, GamePlay::MIMIC_INSIDER_WIN_POINTS);
                $round->update([
                    'status' => GameMimicRoundStatus::Revealing,
                    'outcome' => GameMimicOutcome::InsidersWon,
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
    public function unpause(GamePlay $play, int $pausedForMs): bool
    {
        $round = $play->currentMimicRound();
        if ($round === null || $round->isRevealing() || $round->isEnded() || $round->phase_ends_at === null) {
            return false;
        }

        $updates = [];
        if ($round->phase_started_at !== null) {
            $updates['phase_started_at'] = $round->phase_started_at->copy()->addMilliseconds($pausedForMs);
        }
        $updates['phase_ends_at'] = $round->phase_ends_at->copy()->addMilliseconds($pausedForMs);
        $round->update($updates);
        if ($updates['phase_ends_at']->isFuture()) {
            AdvanceGamePlay::dispatch($play)->delay($updates['phase_ends_at']);
        }

        return true;
    }

    private function advanceClueTurn(GamePlay $play, GameMimicRound $round): void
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
                $phaseEndsAt = $this->deadlineFor($now, $play->mimic_voting_seconds);
                $round->update([
                    'status' => GameMimicRoundStatus::Voting,
                    'phase_started_at' => $now,
                    'phase_ends_at' => $phaseEndsAt,
                ]);
                $this->scheduleDeadline($play, $phaseEndsAt);

                return;
            }

            $candidateId = $playerIds[$nextIndex] ?? null;
            if ($candidateId !== null && in_array($candidateId, $connectedIds, true)) {
                $now = now();
                $phaseEndsAt = $this->deadlineFor($now, $play->mimic_clue_seconds);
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

    private function resolveVote(GamePlay $play, GameMimicRound $round): void
    {
        $tallies = DB::table('game_mimic_votes')
            ->selectRaw('accused_id, count(*) as total')
            ->where('game_mimic_round_id', $round->getKey())
            ->groupBy('accused_id')
            ->get();

        $caught = false;
        if ($tallies->isNotEmpty()) {
            $max = (int) $tallies->max('total');
            $leaders = $tallies
                ->filter(fn ($row): bool => (int) $row->total === $max)
                ->pluck('accused_id')
                ->all();
            $caught = count($leaders) === 1 && $leaders[0] === $round->mimic_id;
        }

        if ($caught) {
            $now = now();
            $phaseEndsAt = $this->deadlineFor($now, $play->mimic_guessing_seconds);
            $round->update([
                'status' => GameMimicRoundStatus::Guessing,
                'phase_started_at' => $now,
                'phase_ends_at' => $phaseEndsAt,
            ]);
            $this->scheduleDeadline($play, $phaseEndsAt);

            return;
        }

        if ($round->mimic_id !== null) {
            $this->awardPoints($play, [$round->mimic_id], GamePlay::MIMIC_WIN_POINTS);
        }
        $round->update([
            'status' => GameMimicRoundStatus::Revealing,
            'outcome' => GameMimicOutcome::MimicEscaped,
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
        $play->syncPausedTimestamp();
        if ($phaseEndsAt !== null && $phaseEndsAt->isFuture()) {
            AdvanceGamePlay::dispatch($play)->delay($phaseEndsAt);
        }
    }
}
