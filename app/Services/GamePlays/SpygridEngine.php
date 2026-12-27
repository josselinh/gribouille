<?php

namespace App\Services\GamePlays;

use App\Enums\GameSpygridCardKind;
use App\Enums\GameSpygridOutcome;
use App\Enums\GameSpygridRoundStatus;
use App\Enums\GameTeam;
use App\Events\GamePlayUpdated;
use App\Jobs\AdvanceGamePlay;
use App\Models\GamePlay;
use App\Models\GameSpygridRound;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Encapsulates Spygrid mode mechanics inside a locked `GamePlay`:
 * rotating spymasters per team, 16/25-card boards, single-word clue validation,
 * operative guessing with bonus guess (`count + 1` or unlimited for `0`),
 * assassin/all-found winning rules, pause shifting, and deadlines.
 */
class SpygridEngine
{
    /**
     * Starts a new Spygrid round, alternating the starting team and rotating spymasters.
     */
    public function startRound(GamePlay $play): bool
    {
        if (! $play->words()->exists()) {
            return false;
        }

        $teamAIds = $this->teamPlayerIds($play, GameTeam::A);
        $teamBIds = $this->teamPlayerIds($play, GameTeam::B);

        if (count($teamAIds) < 2 || count($teamBIds) < 2) {
            return false;
        }

        $lastNumber = (int) $play->spygridRounds()->max('number');
        $number = $lastNumber + 1;
        $startingTeam = $number % 2 === 1 ? GameTeam::A : GameTeam::B;

        $teamASpymasterId = $this->pickSpymaster($play, $teamAIds, 'team_a_spymaster_id');
        $teamBSpymasterId = $this->pickSpymaster($play, $teamBIds, 'team_b_spymaster_id');

        $gridSize = max(4, min($play->spygrid_grid_size, 25));
        $wordPool = $play->words()
            ->orderByRaw('offered_at is not null')
            ->orderBy('offered_at')
            ->inRandomOrder()
            ->limit($gridSize)
            ->get();

        if ($wordPool->count() < 4) {
            return false;
        }

        $now = now();
        $play->words()->whereKey($wordPool->modelKeys())->update(['offered_at' => $now]);

        $kinds = $this->buildCardKinds($wordPool->count(), $startingTeam);
        shuffle($kinds);

        $cards = [];
        foreach ($wordPool->shuffle()->values() as $index => $word) {
            $cards[] = [
                'word' => $word->name,
                'kind' => $kinds[$index]->value,
                'revealed' => false,
                'revealed_by_team' => null,
            ];
        }

        $phaseEndsAt = $this->deadlineFor($now, $play->spygrid_clue_seconds);

        $play->spygridRounds()->create([
            'number' => $number,
            'status' => GameSpygridRoundStatus::GivingClue,
            'starting_team' => $startingTeam,
            'current_team' => $startingTeam,
            'team_a_spymaster_id' => $teamASpymasterId,
            'team_b_spymaster_id' => $teamBSpymasterId,
            'cards' => $cards,
            'guesses_made_this_turn' => 0,
            'clue_history' => [],
            'phase_started_at' => $now,
            'phase_ends_at' => $phaseEndsAt,
            'started_at' => $now,
        ]);

        $this->scheduleDeadline($play, $phaseEndsAt);

        return true;
    }

    /**
     * Submits the active spymaster's single-word clue and count (`0..9`).
     */
    public function submitClue(GamePlay $play, User $user, string $word, int $count): bool
    {
        if ($play->isPaused()) {
            return false;
        }

        $round = $play->currentSpygridRound();
        if (
            $round === null
            || ! $round->isGivingClue()
            || $round->spymasterIdFor($round->current_team) !== $user->getKey()
        ) {
            return false;
        }

        $trimmed = mb_substr(trim($word), 0, GamePlay::SPYGRID_CLUE_MAX_LENGTH);
        if ($trimmed === '' || preg_match('/\s/u', $trimmed) === 1 || $count < 0 || $count > 9) {
            return false;
        }

        $normalized = GamePlay::normalize($trimmed);
        if ($normalized === '') {
            return false;
        }

        foreach ($round->cards ?? [] as $card) {
            if (! ($card['revealed'] ?? false) && GamePlay::normalize($card['word']) === $normalized) {
                return false;
            }
        }

        $history = $round->clue_history ?? [];
        $history[] = [
            'team' => $round->current_team->value,
            'word' => $trimmed,
            'count' => $count,
            'spymaster_id' => $user->getKey(),
        ];

        $now = now();
        $phaseEndsAt = $this->deadlineFor($now, $play->spygrid_guessing_seconds);

        $round->update([
            'status' => GameSpygridRoundStatus::Guessing,
            'current_clue_word' => $trimmed,
            'current_clue_count' => $count,
            'guesses_remaining' => $count === 0 ? null : $count + 1,
            'guesses_made_this_turn' => 0,
            'clue_history' => $history,
            'phase_started_at' => $now,
            'phase_ends_at' => $phaseEndsAt,
        ]);

        $this->scheduleDeadline($play, $phaseEndsAt);
        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Reveals a card chosen by an operative of the active team during `guessing`.
     */
    public function guessCard(GamePlay $play, User $user, int $cardIndex): bool
    {
        if ($play->isPaused()) {
            return false;
        }

        $round = $play->currentSpygridRound();
        if ($round === null || ! $round->isGuessing() || $round->isSpymaster($user->getKey())) {
            return false;
        }

        $participation = $play->participationOf($user);
        if ($participation === null || $participation->excluded_at !== null || $participation->team !== $round->current_team) {
            return false;
        }

        $cards = $round->cards ?? [];
        if (! isset($cards[$cardIndex]) || ($cards[$cardIndex]['revealed'] ?? false)) {
            return false;
        }

        $cards[$cardIndex]['revealed'] = true;
        $cards[$cardIndex]['revealed_by_team'] = $round->current_team->value;
        $kind = $cards[$cardIndex]['kind'];
        $guessesMade = $round->guesses_made_this_turn + 1;

        $round->update([
            'cards' => $cards,
            'guesses_made_this_turn' => $guessesMade,
        ]);

        if ($kind === GameSpygridCardKind::Assassin->value) {
            $winner = $round->current_team->opponent();
            $outcome = $round->current_team === GameTeam::A
                ? GameSpygridOutcome::TeamAHitAssassin
                : GameSpygridOutcome::TeamBHitAssassin;
            $this->finishRound($play, $round, $winner, $outcome);
            GamePlayUpdated::dispatch($play);

            return true;
        }

        if ($round->remainingCardsFor(GameTeam::A) === 0) {
            $this->finishRound($play, $round, GameTeam::A, GameSpygridOutcome::TeamAFoundAll);
            GamePlayUpdated::dispatch($play);

            return true;
        }

        if ($round->remainingCardsFor(GameTeam::B) === 0) {
            $this->finishRound($play, $round, GameTeam::B, GameSpygridOutcome::TeamBFoundAll);
            GamePlayUpdated::dispatch($play);

            return true;
        }

        if ($kind === $round->current_team->value) {
            if ($round->guesses_remaining !== null) {
                $remaining = max(0, $round->guesses_remaining - 1);
                if ($remaining === 0) {
                    $this->switchTurn($play, $round);
                } else {
                    $round->update(['guesses_remaining' => $remaining]);
                }
            }
        } else {
            $this->switchTurn($play, $round);
        }

        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Allows an operative of the active team to voluntarily end their guessing turn after at least 1 guess.
     */
    public function endTurn(GamePlay $play, User $user): bool
    {
        if ($play->isPaused()) {
            return false;
        }

        $round = $play->currentSpygridRound();
        if (
            $round === null
            || ! $round->isGuessing()
            || $round->isSpymaster($user->getKey())
            || $round->guesses_made_this_turn < 1
        ) {
            return false;
        }

        $participation = $play->participationOf($user);
        if ($participation === null || $participation->excluded_at !== null || $participation->team !== $round->current_team) {
            return false;
        }

        $this->switchTurn($play, $round);
        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Advances from `revealing` to a new Spygrid round.
     */
    public function startNextRound(GamePlay $play): bool
    {
        $round = $play->currentSpygridRound();
        if ($round === null || ! $round->isRevealing()) {
            return false;
        }

        $round->update(['status' => GameSpygridRoundStatus::Ended]);
        $started = $this->startRound($play);
        if ($started) {
            GamePlayUpdated::dispatch($play);
        }

        return $started;
    }

    /**
     * Handles phase deadline expiration by switching turns.
     */
    public function advance(GamePlay $play): bool
    {
        $round = $play->currentSpygridRound();
        if ($round === null) {
            return $this->startRound($play);
        }

        if ($round->phase_ends_at === null || now()->lt($round->phase_ends_at)) {
            return false;
        }

        if ($round->isGivingClue() || $round->isGuessing()) {
            $this->switchTurn($play, $round);

            return true;
        }

        return false;
    }

    /**
     * Shifts phase timestamps forward after resuming from a pause.
     */
    public function unpause(GamePlay $play, int $pausedForMs): bool
    {
        $round = $play->currentSpygridRound();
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

    private function switchTurn(GamePlay $play, GameSpygridRound $round): void
    {
        $now = now();
        $phaseEndsAt = $this->deadlineFor($now, $play->spygrid_clue_seconds);

        $round->update([
            'status' => GameSpygridRoundStatus::GivingClue,
            'current_team' => $round->current_team->opponent(),
            'current_clue_word' => null,
            'current_clue_count' => null,
            'guesses_remaining' => null,
            'guesses_made_this_turn' => 0,
            'phase_started_at' => $now,
            'phase_ends_at' => $phaseEndsAt,
        ]);

        $this->scheduleDeadline($play, $phaseEndsAt);
    }

    private function finishRound(GamePlay $play, GameSpygridRound $round, GameTeam $winner, GameSpygridOutcome $outcome): void
    {
        $round->update([
            'status' => GameSpygridRoundStatus::Revealing,
            'winner_team' => $winner,
            'outcome' => $outcome,
            'current_clue_word' => null,
            'current_clue_count' => null,
            'guesses_remaining' => null,
            'phase_started_at' => null,
            'phase_ends_at' => null,
            'ended_at' => now(),
        ]);

        $column = $winner === GameTeam::A ? 'team_a_score' : 'team_b_score';
        $play->increment($column, 1);

        DB::table('game_play_participants')
            ->where('game_play_id', $play->getKey())
            ->where('team', $winner->value)
            ->whereNull('excluded_at')
            ->increment('score', 1);
    }

    /**
     * @return list<GameSpygridCardKind>
     */
    private function buildCardKinds(int $total, GameTeam $startingTeam): array
    {
        $startKind = $startingTeam === GameTeam::A ? GameSpygridCardKind::TeamA : GameSpygridCardKind::TeamB;
        $otherKind = $startingTeam === GameTeam::A ? GameSpygridCardKind::TeamB : GameSpygridCardKind::TeamA;

        if ($total === 25) {
            $startCount = 9;
            $otherCount = 8;
        } elseif ($total === 16) {
            $startCount = 6;
            $otherCount = 5;
        } else {
            $startCount = max(1, (int) ceil(($total - 1) * 0.36));
            $otherCount = max(1, $startCount - 1);
        }

        $neutralCount = max(0, $total - $startCount - $otherCount - 1);

        return [
            ...array_fill(0, $startCount, $startKind),
            ...array_fill(0, $otherCount, $otherKind),
            GameSpygridCardKind::Assassin,
            ...array_fill(0, $neutralCount, GameSpygridCardKind::Neutral),
        ];
    }

    /**
     * @return list<string>
     */
    private function teamPlayerIds(GamePlay $play, GameTeam $team): array
    {
        $connected = $play->connectedParticipants()
            ->filter(fn (User $u): bool => $u->participation->team === $team)
            ->modelKeys();

        if (count($connected) >= 2) {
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
     * @param  list<string>  $teamIds
     */
    private function pickSpymaster(GamePlay $play, array $teamIds, string $column): string
    {
        $counts = array_fill_keys($teamIds, 0);
        foreach ($play->spygridRounds()->pluck($column) as $spymasterId) {
            if ($spymasterId !== null && isset($counts[$spymasterId])) {
                $counts[$spymasterId]++;
            }
        }

        $order = array_flip($teamIds);
        $sorted = $teamIds;
        usort($sorted, function (string $a, string $b) use ($counts, $order): int {
            if ($counts[$a] !== $counts[$b]) {
                return $counts[$a] <=> $counts[$b];
            }

            return $order[$a] <=> $order[$b];
        });

        return $sorted[0];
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
