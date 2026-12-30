<?php

namespace App\Services\GamePlays;

use App\Enums\GameImpostorOutcome;
use App\Enums\GameImpostorRoundStatus;
use App\Events\GamePlayUpdated;
use App\Http\Controllers\Api\GameDrawingController;
use App\Jobs\AdvanceGamePlay;
use App\Models\GameDrawingReport;
use App\Models\GameImpostorRound;
use App\Models\GameImpostorStroke;
use App\Models\GamePlay;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Encapsulates Impostor mode mechanics inside a locked `GamePlay`: round creation with distinct colors and secret
 * impostor assignment, 1-continuous-stroke-per-turn drawing loop, voting with tie-goes-to-impostor resolution,
 * last-chance word guess, scoring, pause shifting, and drawing reports.
 */
class ImpostorEngine
{
    /** 20 distinct high-contrast stroke colors assigned per round. */
    public const array COLORS = [
        '#ef4444',
        '#2563eb',
        '#16a34a',
        '#9333ea',
        '#ea580c',
        '#0891b2',
        '#db2777',
        '#ca8a04',
        '#4f46e5',
        '#059669',
        '#dc2626',
        '#0284c7',
        '#7c3aed',
        '#d97706',
        '#0d9488',
        '#e11d48',
        '#65a30d',
        '#c026d3',
        '#78350f',
        '#334155',
    ];

    /**
     * Starts a new Impostor round if enough players are connected and words exist in the room's pool.
     */
    public function startRound(GamePlay $play): bool
    {
        $connected = $play->connectedParticipants();
        if ($connected->count() < $play->minPlayers() || ! $play->words()->exists()) {
            return false;
        }

        $word = $play->words()
            ->orderByRaw('offered_at is not null')
            ->orderBy('offered_at')
            ->inRandomOrder()
            ->first();

        if ($word === null) {
            return false;
        }
        $word->update(['offered_at' => now()]);

        $shuffled = $connected->shuffle()->values();
        $players = [];
        foreach ($shuffled as $index => $player) {
            $players[] = [
                'user_id' => $player->getKey(),
                'color' => self::COLORS[$index % count(self::COLORS)],
            ];
        }

        $previousRound = $play->currentImpostorRound();
        $candidates = $shuffled->reject(fn (User $player): bool => $previousRound !== null && $player->getKey() === $previousRound->impostor_id)->values();
        $impostor = ($candidates->isNotEmpty() ? $candidates : $shuffled)->random();

        $lastNumber = (int) $play->impostorRounds()->max('number');
        $now = now();
        $phaseEndsAt = $now->copy()->addSeconds($play->turn_seconds);

        $play->impostorRounds()->create([
            'number' => $lastNumber + 1,
            'status' => GameImpostorRoundStatus::Drawing,
            'word' => $word->name,
            'word_group_name' => $word->word_group_name,
            'impostor_id' => $impostor->getKey(),
            'total_laps' => $play->impostor_laps,
            'current_lap' => 1,
            'players' => $players,
            'current_turn_index' => 0,
            'phase_started_at' => $now,
            'phase_ends_at' => $phaseEndsAt,
            'started_at' => $now,
        ]);

        AdvanceGamePlay::dispatch($play)->delay($phaseEndsAt);

        return true;
    }

    /**
     * Applies any due transition on the current Impostor round; returns whether state changed.
     */
    public function advance(GamePlay $play): bool
    {
        $round = $play->currentImpostorRound();
        if ($round === null) {
            return $this->startRound($play);
        }

        if ($round->isDrawing()) {
            $connectedIds = $play->connectedParticipants()->modelKeys();
            if ($round->impostor_id !== null && ! in_array($round->impostor_id, $connectedIds, true)) {
                $round->update([
                    'status' => GameImpostorRoundStatus::Revealing,
                    'outcome' => GameImpostorOutcome::ImpostorLeft,
                    'phase_started_at' => null,
                    'phase_ends_at' => null,
                ]);

                return true;
            }

            $currentDrawerId = $round->currentDrawerId();
            $drawerAbsent = $currentDrawerId === null || ! in_array($currentDrawerId, $connectedIds, true);
            $timeUp = $round->phase_ends_at !== null && now()->gte($round->phase_ends_at);
            if ($drawerAbsent || $timeUp) {
                $this->advanceDrawingTurn($play, $round);

                return true;
            }

            return false;
        }

        if ($round->isVoting()) {
            $connectedIds = $play->connectedParticipants()->modelKeys();
            $activeVoters = array_values(array_intersect($round->playerIds(), $connectedIds));
            $voterIds = DB::table('game_impostor_votes')
                ->where('game_impostor_round_id', $round->getKey())
                ->whereIn('voter_id', $activeVoters)
                ->pluck('voter_id')
                ->all();

            $allVoted = $activeVoters !== [] && count($voterIds) >= count($activeVoters);
            $timeUp = $round->phase_ends_at !== null && now()->gte($round->phase_ends_at);
            if ($allVoted || $timeUp) {
                $this->resolveVote($play, $round);

                return true;
            }

            return false;
        }

        if ($round->isGuessing()) {
            $connectedIds = $play->connectedParticipants()->modelKeys();
            if ($round->impostor_guess !== null) {
                $eligibleVoters = array_values(array_filter(
                    array_intersect($round->playerIds(), $connectedIds),
                    fn (string $playerId): bool => $playerId !== $round->impostor_id,
                ));
                $votes = $round->impostor_guess_votes ?? [];
                $votedCount = count(array_intersect($eligibleVoters, array_keys($votes)));
                $allVoted = $eligibleVoters !== [] && $votedCount >= count($eligibleVoters);
                $timeUp = $round->phase_ends_at !== null && now()->gte($round->phase_ends_at);
                if ($eligibleVoters === [] || $allVoted || $timeUp) {
                    $this->resolveGuessVote($play, $round);

                    return true;
                }

                return false;
            }

            $impostorAbsent = $round->impostor_id === null || ! in_array($round->impostor_id, $connectedIds, true);
            $timeUp = $round->phase_ends_at !== null && now()->gte($round->phase_ends_at);
            if ($impostorAbsent || $timeUp) {
                $this->finishWithArtistsWin($play, $round);

                return true;
            }

            return false;
        }

        return false;
    }

    /**
     * Records the current drawer's single continuous stroke and advances to the next player (or voting phase).
     *
     * @param  list<int>  $points
     */
    public function submitStroke(GamePlay $play, User $user, array $points, int $size): bool
    {
        $round = $play->currentImpostorRound();
        if ($play->isPaused() || $round === null || ! $round->isDrawing() || $round->currentDrawerId() !== $user->getKey()) {
            return false;
        }

        $alreadyDrawn = $round->strokes()
            ->where('lap', $round->current_lap)
            ->where('turn_index', $round->current_turn_index)
            ->exists();
        if ($alreadyDrawn) {
            return false;
        }

        $stroke = new GameImpostorStroke([
            'lap' => $round->current_lap,
            'turn_index' => $round->current_turn_index,
            'author_id' => $user->getKey(),
            'color' => $round->colorOf($user->getKey()) ?? self::COLORS[0],
            'size' => $size,
            'points' => $points,
        ]);
        $stroke->round()->associate($round)->save();

        $this->advanceDrawingTurn($play, $round);
        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Records or updates a player's secret vote during the voting phase.
     */
    public function vote(GamePlay $play, User $voter, User $accused): bool
    {
        $round = $play->currentImpostorRound();
        if ($play->isPaused() || $round === null || ! $round->isVoting()) {
            return false;
        }
        if ($voter->is($accused) || ! $round->hasPlayer($voter->getKey()) || ! $round->hasPlayer($accused->getKey())) {
            return false;
        }

        $now = now();
        DB::table('game_impostor_votes')->upsert(
            [
                [
                    'game_impostor_round_id' => $round->getKey(),
                    'voter_id' => $voter->getKey(),
                    'accused_id' => $accused->getKey(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ],
            ['game_impostor_round_id', 'voter_id'],
            ['accused_id', 'updated_at'],
        );

        $this->advance($play);
        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Records the caught impostor's single guess and opens a yes/no validation vote for the other players.
     */
    public function submitGuess(GamePlay $play, User $user, string $guess): bool
    {
        $round = $play->currentImpostorRound();
        if ($play->isPaused() || $round === null || ! $round->isGuessing() || $round->impostor_id !== $user->getKey() || $round->impostor_guess !== null) {
            return false;
        }

        $trimmed = trim($guess);
        if ($trimmed === '') {
            return false;
        }

        $now = now();
        $phaseEndsAt = $now->copy()->addSeconds($play->guess_vote_seconds);
        $round->update([
            'impostor_guess' => mb_substr($trimmed, 0, GamePlay::IMPOSTOR_GUESS_MAX_LENGTH),
            'impostor_guess_votes' => [],
            'phase_started_at' => $now,
            'phase_ends_at' => $phaseEndsAt,
        ]);
        AdvanceGamePlay::dispatch($play)->delay($phaseEndsAt);
        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Records or updates a non-impostor player's yes/no vote on the impostor's proposed guess.
     */
    public function voteGuess(GamePlay $play, User $voter, bool $accept): bool
    {
        $round = $play->currentImpostorRound();
        if ($play->isPaused() || $round === null || ! $round->isGuessing() || $round->impostor_guess === null) {
            return false;
        }
        if ($voter->getKey() === $round->impostor_id || ! $round->hasPlayer($voter->getKey())) {
            return false;
        }

        $votes = $round->impostor_guess_votes ?? [];
        $votes[$voter->getKey()] = $accept;
        $round->update(['impostor_guess_votes' => $votes]);

        $this->advance($play);
        GamePlayUpdated::dispatch($play);

        return true;
    }

    /**
     * Records a correct guess by the caught impostor, awarding points and moving to reveal.
     */
    public function recordCorrectGuess(GamePlay $play, GameImpostorRound $round, string $guess): void
    {
        $this->addPoints($play, $round->impostor_id, GamePlay::IMPOSTOR_WIN_POINTS);
        $round->update([
            'impostor_guess' => mb_substr(trim($guess), 0, GamePlay::IMPOSTOR_GUESS_MAX_LENGTH),
            'status' => GameImpostorRoundStatus::Revealing,
            'outcome' => GameImpostorOutcome::ImpostorGuessed,
            'phase_started_at' => null,
            'phase_ends_at' => null,
        ]);

        GamePlayUpdated::dispatch($play);
    }

    /**
     * Ends the current revealing round and starts a fresh round with all connected players.
     */
    public function startNextRound(GamePlay $play): bool
    {
        $round = $play->currentImpostorRound();
        if ($round === null || ! $round->isRevealing()) {
            return false;
        }

        $connected = $play->connectedParticipants();
        if ($connected->count() < $play->minPlayers() || ! $play->words()->exists()) {
            return false;
        }

        $round->update([
            'status' => GameImpostorRoundStatus::Ended,
            'ended_at' => now(),
        ]);

        $started = $this->startRound($play);
        if ($started) {
            GamePlayUpdated::dispatch($play);
        }

        return $started;
    }

    /**
     * Reports the collective drawing of a round (after drawing finishes), hiding it at threshold.
     */
    public function reportRound(GamePlay $play, User $user, GameImpostorRound $round, ?UploadedFile $drawing): bool
    {
        if ($play->isEnded() || $round->game_play_id !== $play->getKey() || $round->isDrawing() || $round->is_hidden) {
            return false;
        }
        if ($play->participationOf($user) === null || $round->reports()->where('reporter_id', $user->getKey())->exists()) {
            return false;
        }

        $reportDisk = Storage::disk(GameDrawingReport::DISK);
        if ($drawing !== null) {
            $extension = $drawing->guessExtension() === 'png' ? 'png' : 'webp';
            $reportPath = $drawing->storeAs(GameDrawingReport::FOLDER, Str::uuid7().".{$extension}", GameDrawingReport::DISK);
        } elseif ($round->drawing_path !== null && Storage::disk(GameDrawingController::DISK)->exists($round->drawing_path)) {
            $extension = str_ends_with($round->drawing_path, '.png') ? 'png' : 'webp';
            $reportPath = GameDrawingReport::FOLDER.'/'.Str::uuid7().".{$extension}";
            $reportDisk->put($reportPath, Storage::disk(GameDrawingController::DISK)->get($round->drawing_path));
        } else {
            return false;
        }

        $report = new GameDrawingReport([
            'word' => $round->word,
            'drawing_path' => $reportPath,
        ]);
        $report->forceFill([
            'game_id' => $play->game_id,
            'game_impostor_round_id' => $round->getKey(),
            'drawer_id' => null,
            'reporter_id' => $user->getKey(),
        ])->save();

        $eligibleCount = $play->connectedParticipants()->count();
        if ($eligibleCount >= 2 && $round->reports()->count() * 2 >= $eligibleCount) {
            $round->update(['is_hidden' => true]);
            GamePlayUpdated::dispatch($play);
        }

        return true;
    }

    /**
     * Marks any non-ended round as ended when the play closes.
     */
    public function endActiveRound(GamePlay $play): void
    {
        $round = $play->currentImpostorRound();
        if ($round !== null && ! $round->isEnded()) {
            $round->update([
                'status' => GameImpostorRoundStatus::Ended,
                'ended_at' => now(),
                'phase_started_at' => null,
                'phase_ends_at' => null,
            ]);
        }
    }

    /**
     * Shifts deadlines on the active Impostor round by the pause duration and re-dispatches jobs.
     */
    public function unpause(GamePlay $play, int $pausedForMs): bool
    {
        $round = $play->currentImpostorRound();
        if ($round === null || $round->isEnded() || $round->isRevealing() || $round->phase_ends_at === null) {
            return false;
        }

        $shifted = collect(['phase_started_at', 'phase_ends_at'])
            ->filter(fn (string $attribute): bool => $round->{$attribute} !== null)
            ->mapWithKeys(fn (string $attribute): array => [$attribute => $round->{$attribute}->copy()->addMilliseconds($pausedForMs)])
            ->all();

        if ($shifted !== []) {
            $round->update($shifted);
        }

        if ($round->phase_ends_at->isFuture()) {
            AdvanceGamePlay::dispatch($play)->delay($round->phase_ends_at);
        }

        return true;
    }

    private function advanceDrawingTurn(GamePlay $play, GameImpostorRound $round): void
    {
        $connectedIds = $play->connectedParticipants()->modelKeys();
        $players = $round->players ?? [];
        $count = count($players);

        $lap = $round->current_lap;
        $index = $round->current_turn_index + 1;

        while ($lap <= $round->total_laps) {
            while ($index < $count) {
                if (in_array($players[$index]['user_id'], $connectedIds, true)) {
                    $now = now();
                    $phaseEndsAt = $now->copy()->addSeconds($play->turn_seconds);
                    $round->update([
                        'current_lap' => $lap,
                        'current_turn_index' => $index,
                        'phase_started_at' => $now,
                        'phase_ends_at' => $phaseEndsAt,
                    ]);
                    AdvanceGamePlay::dispatch($play)->delay($phaseEndsAt);

                    return;
                }
                $index++;
            }
            $lap++;
            $index = 0;
        }

        $now = now();
        $phaseEndsAt = $now->copy()->addSeconds($play->voting_seconds);
        $round->update([
            'status' => GameImpostorRoundStatus::Voting,
            'phase_started_at' => $now,
            'phase_ends_at' => $phaseEndsAt,
        ]);
        AdvanceGamePlay::dispatch($play)->delay($phaseEndsAt);
    }

    private function resolveVote(GamePlay $play, GameImpostorRound $round): void
    {
        $counts = DB::table('game_impostor_votes')
            ->where('game_impostor_round_id', $round->getKey())
            ->groupBy('accused_id')
            ->selectRaw('accused_id, count(*) as votes')
            ->pluck('votes', 'accused_id')
            ->map(fn (mixed $votes): int => (int) $votes)
            ->all();

        $maxVotes = $counts === [] ? 0 : max($counts);
        $topAccused = $maxVotes === 0
            ? []
            : array_keys(array_filter($counts, fn (int $count): bool => $count === $maxVotes));

        $caught = $round->impostor_id !== null
            && count($topAccused) === 1
            && $topAccused[0] === $round->impostor_id;

        if ($caught) {
            $now = now();
            $phaseEndsAt = $now->copy()->addSeconds($play->guessing_seconds);
            $round->update([
                'status' => GameImpostorRoundStatus::Guessing,
                'phase_started_at' => $now,
                'phase_ends_at' => $phaseEndsAt,
            ]);
            AdvanceGamePlay::dispatch($play)->delay($phaseEndsAt);

            return;
        }

        if ($round->impostor_id !== null) {
            $this->addPoints($play, $round->impostor_id, GamePlay::IMPOSTOR_WIN_POINTS);
        }

        $round->update([
            'status' => GameImpostorRoundStatus::Revealing,
            'outcome' => GameImpostorOutcome::ImpostorEscaped,
            'phase_started_at' => null,
            'phase_ends_at' => null,
        ]);
    }

    private function resolveGuessVote(GamePlay $play, GameImpostorRound $round): void
    {
        $votes = $round->impostor_guess_votes ?? [];
        $yesCount = count(array_filter($votes, fn (mixed $value): bool => $value === true));
        $noCount = count(array_filter($votes, fn (mixed $value): bool => $value === false));

        if ($yesCount > $noCount) {
            $this->recordCorrectGuess($play, $round, (string) $round->impostor_guess);

            return;
        }

        $this->finishWithArtistsWin($play, $round);
    }

    private function finishWithArtistsWin(GamePlay $play, GameImpostorRound $round): void
    {
        $votedForImpostor = DB::table('game_impostor_votes')
            ->where('game_impostor_round_id', $round->getKey())
            ->where('accused_id', $round->impostor_id)
            ->pluck('voter_id')
            ->all();

        foreach ($round->playerIds() as $playerId) {
            if ($playerId === $round->impostor_id) {
                continue;
            }
            $points = GamePlay::IMPOSTOR_ARTIST_WIN_POINTS
                + (in_array($playerId, $votedForImpostor, true) ? GamePlay::IMPOSTOR_ARTIST_VOTE_BONUS : 0);
            $this->addPoints($play, $playerId, $points);
        }

        $round->update([
            'status' => GameImpostorRoundStatus::Revealing,
            'outcome' => GameImpostorOutcome::ArtistsWon,
            'phase_started_at' => null,
            'phase_ends_at' => null,
        ]);
    }

    private function addPoints(GamePlay $play, string $userId, int $points): void
    {
        DB::table('game_play_participants')
            ->where('game_play_id', $play->getKey())
            ->where('user_id', $userId)
            ->increment('score', $points);
    }
}
