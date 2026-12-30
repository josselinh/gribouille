<?php

namespace App\Http\Resources;

use App\Enums\GameInterceptGuessStatus;
use App\Enums\GameMode;
use App\Enums\GamePlayStatus;
use App\Enums\GameTeam;
use App\Enums\GameTelephoneVoteValue;
use App\Models\GameGuessingTurn;
use App\Models\GameImpostorStroke;
use App\Models\GameImpostorVote;
use App\Models\GameInterceptClue;
use App\Models\GameInterceptGuess;
use App\Models\GameInterceptMatchProposal;
use App\Models\GameInterceptMessage;
use App\Models\GameMimicClue;
use App\Models\GameMimicVote;
use App\Models\GamePlay;
use App\Models\GameTelephoneChain;
use App\Models\GameTelephoneStep;
use App\Models\GameTelephoneStepVote;
use App\Models\User;
use App\Services\GamePlays\InterceptEngine;
use App\Services\GamePlays\TelephoneEngine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The state of the room of a game and of its play, as a player sees it: its settings, its players (their points, place
 * in the order of the turns, and whether they are connected) and its current turn. The word of a turn being played is
 * only given to its drawer and to the players who found it (`turn.word`), the words offered to the drawer only to them
 * (`choices`); the others get its letters revealed so far (`turn.hint`, a hidden letter being null), and the name of its
 * group when the room shows it. `messages` holds the last messages of the chat. Each player tells whether they were
 * excluded and how many votes would exclude them, out of how many needed (`exclusion_votes`, `exclusion_votes_needed`),
 * the user the players they vote to exclude (`my_exclusion_votes`) and whether they reported the drawing of the turn
 * (`turn.reported_by_me`). `paused_at` tells when the organizer paused the play (null while it
 * goes on), the time of its turn standing still since. `server_time` lets the devices count the time left.
 *
 * `spectators` lists the spectators watching the room (never its players), for everyone.
 *
 * `forRoom()` gives what anyone in the room may know, broadcast to all of them. `forSpectator()` gives a spectator
 * what a player who did not find the word sees, even when they play it on another screen, with the last comments of
 * the spectators among the messages.
 *
 * @mixin GamePlay
 */
class GamePlayResource extends JsonResource
{
    private bool $isForRoom = false;

    private bool $isForSpectator = false;

    /**
     * The state broadcast to the room: nothing only some players may know.
     *
     * @return array<string, mixed>
     */
    public static function forRoom(GamePlay $gamePlay): array
    {
        $resource = new self($gamePlay);
        $resource->isForRoom = true;

        return $resource->resolve();
    }

    /**
     * The state of the room as a watch-only spectator sees it: nothing only some players may know.
     */
    public static function forSpectator(GamePlay $gamePlay): self
    {
        $resource = new self($gamePlay);
        $resource->isForSpectator = true;

        return $resource;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ?User $viewer */
        $viewer = $this->isForRoom || $this->isForSpectator ? null : $request->user();
        $game = $this->game;
        $turn = $this->currentTurn();
        $connectedIds = $this->connectedParticipants()->modelKeys();
        $exclusionVotes = $this->isEnded() ? [] : $this->exclusionVoteCounts();

        return [
            'id' => $this->id,
            'game_id' => $this->game_id,
            'status' => $this->status->value,
            'mode' => $this->mode->value,
            'capacity' => $this->game->capacity,
            'settings' => [
                'mode' => $this->mode->value,
                'turn_seconds' => $this->turn_seconds,
                'choosing_seconds' => $this->choosing_seconds,
                'word_choices' => $this->word_choices,
                'revealed_letters' => $this->revealed_letters,
                'shows_first_letter' => $this->shows_first_letter,
                'shows_word_group' => $this->shows_word_group,
                'only_organizer_draws' => $this->only_organizer_draws,
                'description_seconds' => $this->description_seconds,
                'max_chain_steps' => $this->max_chain_steps,
                'impostor_laps' => $this->impostor_laps,
                'voting_seconds' => $this->voting_seconds,
                'guessing_seconds' => $this->guessing_seconds,
                'guess_vote_seconds' => $this->guess_vote_seconds,
                'intercept_rounds' => $this->intercept_rounds,
                'intercept_clues_count' => $this->intercept_clues_count,
                'intercept_max_guesses' => $this->intercept_max_guesses,
                'intercept_clue_reveal_mode' => $this->intercept_clue_reveal_mode->value,
                'intercept_guessers_per_team' => $this->intercept_guessers_per_team,
                'intercept_choosing_seconds' => $this->intercept_choosing_seconds,
                'intercept_writing_seconds' => $this->intercept_writing_seconds,
                'intercept_comparing_seconds' => $this->intercept_comparing_seconds,
                'intercept_guessing_seconds' => $this->intercept_guessing_seconds,
                'mimic_grid_size' => $this->mimic_grid_size,
                'mimic_clue_laps' => $this->mimic_clue_laps,
                'mimic_clue_seconds' => $this->mimic_clue_seconds,
                'mimic_voting_seconds' => $this->mimic_voting_seconds,
                'mimic_guessing_seconds' => $this->mimic_guessing_seconds,
                'spygrid_grid_size' => $this->spygrid_grid_size,
                'spygrid_clue_seconds' => $this->spygrid_clue_seconds,
                'spygrid_guessing_seconds' => $this->spygrid_guessing_seconds,
            ],
            'opened_at' => $this->opened_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'end_reason' => $this->end_reason?->value,
            'paused_at' => $this->paused_at?->toIso8601String(),
            'frozen_at' => $this->frozen_at?->toIso8601String(),
            'participants' => $this->participants()->orderByPivot('turn_order')->get()
                ->map(fn (User $participant): array => [
                    'id' => $participant->id,
                    'name' => $participant->name,
                    'score' => $participant->participation->score,
                    'turn_order' => $participant->participation->turn_order,
                    'team' => $participant->participation->team?->value,
                    'is_connected' => in_array($participant->id, $connectedIds, true),
                    'is_organizer' => $game->isOrganizedBy($participant),
                    'is_excluded' => $participant->participation->excluded_at !== null,
                    'exclusion_votes' => $exclusionVotes[$participant->id] ?? 0,
                    'exclusion_votes_needed' => $this->exclusionVotesNeeded($participant->id, $connectedIds),
                ])
                ->all(),
            'registered_players' => $this->when(
                $this->status === GamePlayStatus::Lobby,
                fn (): array => $game->players()
                    ->orderByPivot('created_at')
                    ->orderBy('users.id')
                    ->get(['users.id', 'users.name'])
                    ->map(fn (User $player): array => [
                        'id' => $player->id,
                        'name' => $player->name,
                    ])
                    ->all(),
            ),
            'spectators' => $this->watchingSpectators()
                ->map(fn (User $spectator): array => [
                    'id' => $spectator->id,
                    'name' => $spectator->name,
                ])
                ->all(),
            'my_exclusion_votes' => $this->when(! $this->isForRoom && ! $this->isForSpectator && $viewer !== null && ! $this->isEnded(), fn (): array => $this->exclusionVotesOf($viewer)),
            'turn' => $this->mode === GameMode::Guessing && $turn !== null ? $this->turnState($turn, $viewer) : null,
            'previous_turn' => $this->when(
                $this->mode === GameMode::Guessing && $turn !== null && $turn->number > 1,
                function () use ($turn): ?array {
                    $previousTurn = $this->turns()->with('guessers')->where('number', $turn->number - 1)->first();
                    if ($previousTurn === null || ! $previousTurn->isEnded()) {
                        return null;
                    }

                    return [
                        'id' => $previousTurn->id,
                        'drawer_id' => $previousTurn->drawer_id,
                        'end_reason' => $previousTurn->end_reason?->value,
                        'word' => $previousTurn->isReported() ? null : $previousTurn->word,
                        'guesses' => $previousTurn->guessers
                            ->map(fn (User $guesser): array => ['user_id' => $guesser->id, 'points' => $guesser->guess->points])
                            ->all(),
                    ];
                },
            ),
            'choices' => $this->when(! $this->isForRoom, fn (): array => $this->mode === GameMode::Guessing ? $this->choicesFor($turn, $viewer) : []),
            'telephone' => $this->when($this->mode === GameMode::Telephone, fn (): array => $this->telephoneState($viewer)),
            'impostor' => $this->when($this->mode === GameMode::Impostor, fn (): array => $this->impostorState($viewer)),
            'intercept' => $this->when($this->mode === GameMode::Intercept, fn (): array => $this->interceptState($viewer)),
            'mimic' => $this->when($this->mode === GameMode::Mimic, fn (): array => $this->mimicState($viewer)),
            'spygrid' => $this->when($this->mode === GameMode::Spygrid, fn (): array => $this->spygridState($viewer)),
            'messages' => $this->when(! $this->isForRoom && ! $this->isEnded(), fn (): array => $this->recentMessages(withSpectatorComments: $this->isForSpectator)),
            'server_time' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function turnState(GameGuessingTurn $turn, ?User $viewer): array
    {
        $knowsWord = $turn->isEnded() || ($viewer !== null && ($turn->isDrawnBy($viewer) || $turn->wasGuessedBy($viewer)));

        return [
            'id' => $turn->id,
            'number' => $turn->number,
            'status' => $turn->status->value,
            'drawer_id' => $turn->drawer_id,
            'choosing_ends_at' => $turn->choosing_ends_at?->toIso8601String(),
            'started_at' => $turn->started_at?->toIso8601String(),
            'ends_at' => $turn->ends_at?->toIso8601String(),
            'ended_at' => $turn->ended_at?->toIso8601String(),
            'end_reason' => $turn->end_reason?->value,
            'word' => $knowsWord ? $turn->word : null,
            'hint' => $turn->word === null ? null : $turn->hint(),
            'word_group_name' => $this->shows_word_group && $turn->word !== null ? $turn->word_group_name : null,
            'guesses' => $turn->guessers
                ->map(fn (User $guesser): array => ['user_id' => $guesser->id, 'points' => $guesser->guess->points])
                ->all(),
            'drawer_points' => $turn->drawer_points,
            'reported_by_me' => $this->when($viewer !== null, fn (): bool => $turn->reports()->where('reporter_id', $viewer->getKey())->exists()),
        ];
    }

    /**
     * The words offered to the drawer while they choose, with the name of their group when the room shows it.
     *
     * @return list<array{id: string, name: string, word_group_name: ?string}>
     */
    private function choicesFor(?GameGuessingTurn $turn, ?User $viewer): array
    {
        if ($turn === null || $viewer === null || ! $turn->isChoosing() || ! $turn->isDrawnBy($viewer)) {
            return [];
        }

        return $this->words()->whereKey($turn->choices ?? [])->orderBy('name')->get()
            ->map(fn ($word): array => [
                'id' => $word->id,
                'name' => $word->name,
                'word_group_name' => $this->shows_word_group ? $word->word_group_name : null,
            ])
            ->all();
    }

    /**
     * Telephone mode state: public round summary, viewer's private current step, and revealed chains.
     *
     * @return array<string, mixed>
     */
    private function telephoneState(?User $viewer): array
    {
        $round = $this->currentTelephoneRound();
        if ($round === null) {
            return [
                'round' => null,
                'my_step' => null,
                'chains' => [],
            ];
        }

        $engine = app(TelephoneEngine::class);
        $activeIds = $engine->activePlayerIds($this->resource, $round);
        $chainsCount = $round->chains()->count();

        $readyUserIds = GameTelephoneStep::query()
            ->whereHas('chain', fn ($query) => $query->where('game_telephone_round_id', $round->getKey()))
            ->where('step_number', $round->current_step)
            ->whereIn('author_id', $activeIds)
            ->whereNotNull('ready_at')
            ->pluck('author_id')
            ->values()
            ->all();

        $previousStepNumber = $round->isRevealing()
            ? $round->total_steps
            : ($round->isPlaying() && $round->current_step > 1 ? $round->current_step - 1 : null);
        $previousReadyUserIds = $previousStepNumber !== null
            ? GameTelephoneStep::query()
                ->whereHas('chain', fn ($query) => $query->where('game_telephone_round_id', $round->getKey()))
                ->where('step_number', $previousStepNumber)
                ->whereIn('author_id', $activeIds)
                ->whereNotNull('ready_at')
                ->pluck('author_id')
                ->values()
                ->all()
            : [];

        $myStep = null;
        if (! $this->isForRoom && ! $this->isForSpectator && $viewer !== null && $round->isPlaying()) {
            $step = $engine->stepOfUser($round, $viewer, $round->current_step);
            if ($step !== null) {
                $myStep = [
                    'id' => $step->id,
                    'step_number' => $step->step_number,
                    'kind' => $step->kind->value,
                    'description' => $step->description,
                    'has_drawing' => $step->drawing_path !== null,
                    'is_ready' => $step->isReady(),
                    'prompt' => $engine->promptFor($this->resource, $step, $viewer),
                ];
            }
        }

        $chains = [];
        if ($round->isRevealing() || $round->isEnded()) {
            $reportedIds = $viewer !== null && ! $this->isForRoom && ! $this->isForSpectator
                ? GameTelephoneStep::query()
                    ->whereHas('chain', fn ($query) => $query->where('game_telephone_round_id', $round->getKey()))
                    ->whereHas('reports', fn ($query) => $query->where('reporter_id', $viewer->getKey()))
                    ->pluck('id')
                    ->all()
                : [];

            $chainsQuery = $round->chains()->with('steps.votes');
            if ($round->isRevealing()) {
                $chainsQuery->where('position', '<=', $round->reveal_chain_index);
            }

            $showViewerVote = ! $this->isForRoom && ! $this->isForSpectator && $viewer !== null;

            $chains = $chainsQuery->get()
                ->map(fn (GameTelephoneChain $chain): array => [
                    'id' => $chain->id,
                    'position' => $chain->position,
                    'owner_id' => $chain->owner_id,
                    'word' => $chain->word,
                    'word_group_name' => $this->shows_word_group ? $chain->word_group_name : null,
                    'steps' => $chain->steps
                        ->filter(fn (GameTelephoneStep $step): bool => $round->hasRevealed($chain->position, $step->step_number))
                        ->values()
                        ->map(fn (GameTelephoneStep $step): array => [
                            'id' => $step->id,
                            'step_number' => $step->step_number,
                            'kind' => $step->kind->value,
                            'author_id' => $step->author_id,
                            'description' => $step->description,
                            'has_drawing' => $step->drawing_path !== null && ! $step->is_hidden,
                            'is_hidden' => $step->is_hidden,
                            'votes_up' => $step->votes_scored_at !== null ? $step->votes->where('value', GameTelephoneVoteValue::Up)->count() : 0,
                            'votes_down' => $step->votes_scored_at !== null ? $step->votes->where('value', GameTelephoneVoteValue::Down)->count() : 0,
                            'my_vote' => $this->when(
                                $showViewerVote,
                                fn (): ?string => $step->votes->firstWhere('user_id', $viewer?->getKey())?->value?->value,
                            ),
                            'reported_by_me' => $this->when(
                                $showViewerVote,
                                fn (): bool => in_array($step->id, $reportedIds, true),
                            ),
                        ])
                        ->all(),
                ])
                ->all();
        }

        $activeStep = $round->isRevealing() ? $engine->activeRevealStep($round) : null;
        $eligibleVoterIds = $activeStep !== null && $activeStep->hasContent()
            ? $engine->eligibleVoterIds($this->resource, $round, $activeStep)
            : [];
        $activeVoterIds = $activeStep !== null && $eligibleVoterIds !== []
            ? GameTelephoneStepVote::query()
                ->where('game_telephone_step_id', $activeStep->getKey())
                ->whereIn('user_id', $eligibleVoterIds)
                ->pluck('user_id')
                ->values()
                ->all()
            : [];

        return [
            'round' => [
                'id' => $round->id,
                'number' => $round->number,
                'status' => $round->status->value,
                'total_steps' => $round->total_steps,
                'current_step' => $round->current_step,
                'step_kind' => $round->currentStepKind()->value,
                'step_started_at' => $round->step_started_at?->toIso8601String(),
                'step_ends_at' => $round->step_ends_at?->toIso8601String(),
                'ready_count' => count($readyUserIds),
                'active_count' => count($activeIds),
                'ready_user_ids' => $readyUserIds,
                'previous_ready_user_ids' => $previousReadyUserIds,
                'player_order' => $round->player_order ?? [],
                'chains_count' => $chainsCount,
                'reveal_chain_index' => $round->reveal_chain_index,
                'reveal_step_number' => $round->reveal_step_number,
                'reveal_advances_at' => $round->reveal_advances_at?->toIso8601String(),
                'is_reveal_complete' => $round->isRevealComplete($chainsCount),
                'active_vote_count' => count($activeVoterIds),
                'active_voter_ids' => $activeVoterIds,
                'eligible_voters_count' => count($eligibleVoterIds),
            ],
            'my_step' => $this->when(! $this->isForRoom && ! $this->isForSpectator, fn (): ?array => $myStep),
            'chains' => $chains,
        ];
    }

    /**
     * Impostor mode state: hides secret word from impostor/spectators/broadcasts, hides impostor identity until
     * guessing/reveal, and keeps votes secret until voting ends.
     *
     * @return array<string, mixed>
     */
    private function impostorState(?User $viewer): array
    {
        $round = $this->currentImpostorRound();
        if ($round === null) {
            return [
                'round' => null,
                'my_role' => $this->when(! $this->isForRoom && ! $this->isForSpectator, fn (): ?string => null),
                'my_vote' => $this->when(! $this->isForRoom && ! $this->isForSpectator, fn (): ?string => null),
            ];
        }

        $isPrivateViewer = $viewer !== null && ! $this->isForRoom && ! $this->isForSpectator;
        $isParticipantInRound = $isPrivateViewer && $round->hasPlayer($viewer->getKey());
        $isImpostor = $isParticipantInRound && $round->impostor_id === $viewer->getKey();
        $isArtist = $isParticipantInRound && ! $isImpostor;
        $isWordPublic = $round->isRevealing() || $round->isEnded();
        $isImpostorPublic = $isWordPublic || $round->isGuessing();

        $votes = $round->votes()->get();
        $myVote = $isPrivateViewer
            ? $votes->firstWhere('voter_id', $viewer->getKey())?->accused_id
            : null;
        $guessVotes = $round->impostor_guess_votes ?? [];
        $guessYesCount = count(array_filter($guessVotes, fn (mixed $value): bool => $value === true));
        $guessNoCount = count(array_filter($guessVotes, fn (mixed $value): bool => $value === false));
        $myGuessVote = $isPrivateViewer && array_key_exists($viewer->getKey(), $guessVotes)
            ? (bool) $guessVotes[$viewer->getKey()]
            : null;
        $strokes = $round->strokes()->get();

        return [
            'round' => [
                'id' => $round->id,
                'number' => $round->number,
                'status' => $round->status->value,
                'total_laps' => $round->total_laps,
                'current_lap' => $round->current_lap,
                'players' => $round->players ?? [],
                'current_turn_index' => $round->current_turn_index,
                'current_drawer_id' => $round->currentDrawerId(),
                'phase_started_at' => $round->phase_started_at?->toIso8601String(),
                'phase_ends_at' => $round->phase_ends_at?->toIso8601String(),
                'word' => $isWordPublic || $isArtist ? $round->word : null,
                'word_group_name' => $this->shows_word_group && ($isWordPublic || $isArtist || $isImpostor) ? $round->word_group_name : null,
                'impostor_id' => $isImpostorPublic || $isImpostor ? $round->impostor_id : null,
                'impostor_guess' => $isWordPublic || $round->isGuessing() ? $round->impostor_guess : null,
                'impostor_guess_yes_count' => $isWordPublic || $round->isGuessing() ? $guessYesCount : 0,
                'impostor_guess_no_count' => $isWordPublic || $round->isGuessing() ? $guessNoCount : 0,
                'impostor_guess_voted_user_ids' => $isWordPublic || $round->isGuessing() ? array_values(array_keys($guessVotes)) : [],
                'outcome' => $round->outcome?->value,
                'has_drawing' => $round->drawing_path !== null && ! $round->is_hidden,
                'is_hidden' => $round->is_hidden,
                'votes_count' => $votes->count(),
                'voted_user_ids' => $votes->pluck('voter_id')->values()->all(),
                'votes' => $round->isVoting() ? [] : $votes
                    ->map(fn (GameImpostorVote $vote): array => [
                        'voter_id' => $vote->voter_id,
                        'accused_id' => $vote->accused_id,
                    ])
                    ->all(),
                'strokes_count' => $strokes->count(),
                'strokes' => $this->when(
                    ! $this->isForRoom,
                    fn (): array => $strokes
                        ->map(fn (GameImpostorStroke $stroke): array => [
                            'id' => $stroke->id,
                            'lap' => $stroke->lap,
                            'turn_index' => $stroke->turn_index,
                            'author_id' => $stroke->author_id,
                            'color' => $stroke->color,
                            'size' => $stroke->size,
                            'points' => $stroke->points,
                        ])
                        ->all(),
                ),
                'reported_by_me' => $this->when(
                    $isPrivateViewer,
                    fn (): bool => $round->reports()->where('reporter_id', $viewer->getKey())->exists(),
                ),
            ],
            'my_role' => $this->when(! $this->isForRoom && ! $this->isForSpectator, fn (): ?string => match (true) {
                $isImpostor => 'impostor',
                $isArtist => 'artist',
                default => null,
            }),
            'my_vote' => $this->when(! $this->isForRoom && ! $this->isForSpectator, fn (): ?string => $myVote),
            'my_guess_vote' => $this->when(! $this->isForRoom && ! $this->isForSpectator, fn (): ?bool => $myGuessVote),
        ];
    }

    /**
     * Intercept mode state with strict role-based secrecy: guessers, spectators, and room broadcasts
     * never receive the secret word, word choices, unrevealed clues, defending clues, match proposals,
     * or other teams' private messages before `round_summary` / `ended`.
     *
     * @return array<string, mixed>
     */
    private function interceptState(?User $viewer): array
    {
        $round = $this->currentInterceptRound();
        $isPrivateViewer = $viewer !== null && ! $this->isForRoom && ! $this->isForSpectator;
        $myTeam = $isPrivateViewer
            ? $this->participationOf($viewer)?->team?->value
            : null;

        if ($round === null) {
            return [
                'team_a_score' => $this->team_a_score,
                'team_b_score' => $this->team_b_score,
                'total_rounds' => $this->intercept_rounds * 2,
                'round' => null,
                'my_role' => $this->when($isPrivateViewer, fn (): ?string => null),
                'my_team' => $this->when($isPrivateViewer, fn (): ?string => $myTeam),
                'my_chat_scope' => $this->when($isPrivateViewer, fn (): ?string => null),
                'messages' => $this->when($isPrivateViewer, fn (): array => []),
            ];
        }

        $engine = app(InterceptEngine::class);
        $myRole = $isPrivateViewer ? $round->roleFor($viewer->getKey()) : null;
        $myChatScope = $isPrivateViewer ? $round->chatScopeFor($viewer->getKey()) : null;
        $isClueGiver = $myRole === 'clue_giver';
        $isDefender = $myRole === 'defender';
        $isGuesser = $myRole === 'guesser';
        $isSummaryOrEnded = $round->isRoundSummary() || $round->isEnded();
        $canSeeSecretWord = $isSummaryOrEnded || $isClueGiver || $isDefender;
        $canSeeWordChoices = $isClueGiver && $round->isChoosingWord();
        $canSeeAttackingAll = $isSummaryOrEnded || $isClueGiver || ($isDefender && ! $round->isWritingClues());
        $canSeeDefendingAll = $isSummaryOrEnded || $isDefender || ($isClueGiver && ! $round->isWritingClues());
        $canSeeProposals = $isSummaryOrEnded || (($isClueGiver || $isDefender) && ($round->isComparingClues() || $round->isGuessing()));

        $clues = $round->clues()->with('votes')->get();
        $attackingClues = [];
        if ($canSeeAttackingAll) {
            $attackingClues = $clues
                ->where('team', $round->attacking_team)
                ->sortBy(
                    $round->isWritingClues() && $round->attacking_clues_locked_at === null
                        ? [
                            fn (GameInterceptClue $a, GameInterceptClue $b): int => (int) $b->votes->sum('weight') <=> (int) $a->votes->sum('weight'),
                            fn (GameInterceptClue $a, GameInterceptClue $b): int => (int) ($b->votes->max('weight') ?? 0) <=> (int) ($a->votes->max('weight') ?? 0),
                            fn (GameInterceptClue $a, GameInterceptClue $b): int => strcmp((string) $a->created_at, (string) $b->created_at),
                        ]
                        : [
                            fn (GameInterceptClue $a, GameInterceptClue $b): int => ($a->reveal_order ?? PHP_INT_MAX) <=> ($b->reveal_order ?? PHP_INT_MAX),
                            fn (GameInterceptClue $a, GameInterceptClue $b): int => strcmp((string) $a->created_at, (string) $b->created_at),
                        ],
                )
                ->values()
                ->filter(fn (GameInterceptClue $clue): bool => $isSummaryOrEnded || $isClueGiver || $clue->is_selected)
                ->values()
                ->map(function (GameInterceptClue $clue) use ($isPrivateViewer, $isClueGiver, $viewer): array {
                    $myVote = $isPrivateViewer ? $clue->votes->firstWhere('voter_id', $viewer->getKey()) : null;

                    return [
                        'id' => $clue->id,
                        'author_id' => $clue->author_id,
                        'text' => $clue->text,
                        'is_selected' => $clue->is_selected,
                        'reveal_order' => $clue->reveal_order,
                        'is_matched' => $clue->is_matched,
                        'votes_count' => (int) $clue->votes->sum('weight'),
                        'voter_ids' => $isClueGiver ? $clue->votes->pluck('voter_id')->values()->all() : [],
                        'voted_by_me' => $myVote !== null,
                        'my_vote_weight' => $myVote !== null ? (int) $myVote->weight : null,
                    ];
                })
                ->all();
        } elseif ($round->isGuessing()) {
            // Guessers, spectators, and room broadcasts only see the revealed subset of selected attacking clues.
            $attackingClues = $clues
                ->where('team', $round->attacking_team)
                ->where('is_selected', true)
                ->sortBy([
                    fn (GameInterceptClue $a, GameInterceptClue $b): int => ($a->reveal_order ?? PHP_INT_MAX) <=> ($b->reveal_order ?? PHP_INT_MAX),
                    fn (GameInterceptClue $a, GameInterceptClue $b): int => strcmp((string) $a->created_at, (string) $b->created_at),
                ])
                ->values()
                ->take($round->revealed_clues_count)
                ->values()
                ->map(fn (GameInterceptClue $clue): array => [
                    'id' => $clue->id,
                    'author_id' => null,
                    'text' => $clue->text,
                    'is_selected' => true,
                    'reveal_order' => $clue->reveal_order,
                    'is_matched' => false,
                    'votes_count' => 0,
                    'voter_ids' => [],
                    'voted_by_me' => false,
                    'my_vote_weight' => null,
                ])
                ->all();
        }

        $defendingClues = [];
        if ($canSeeDefendingAll) {
            $defendingClues = $clues
                ->where('team', $round->defendingTeam())
                ->sortBy([
                    fn (GameInterceptClue $a, GameInterceptClue $b): int => (int) $b->votes->sum('weight') <=> (int) $a->votes->sum('weight'),
                    fn (GameInterceptClue $a, GameInterceptClue $b): int => (int) ($b->votes->max('weight') ?? 0) <=> (int) ($a->votes->max('weight') ?? 0),
                    fn (GameInterceptClue $a, GameInterceptClue $b): int => strcmp((string) $a->created_at, (string) $b->created_at),
                ])
                ->values()
                ->filter(fn (GameInterceptClue $clue): bool => $isSummaryOrEnded || $isDefender || $clue->is_selected)
                ->values()
                ->map(function (GameInterceptClue $clue) use ($isPrivateViewer, $isDefender, $viewer): array {
                    $myVote = $isPrivateViewer ? $clue->votes->firstWhere('voter_id', $viewer->getKey()) : null;

                    return [
                        'id' => $clue->id,
                        'author_id' => $clue->author_id,
                        'text' => $clue->text,
                        'is_selected' => $clue->is_selected,
                        'reveal_order' => $clue->reveal_order,
                        'is_matched' => $clue->is_matched,
                        'votes_count' => (int) $clue->votes->sum('weight'),
                        'voter_ids' => $isDefender ? $clue->votes->pluck('voter_id')->values()->all() : [],
                        'voted_by_me' => $myVote !== null,
                        'my_vote_weight' => $myVote !== null ? (int) $myVote->weight : null,
                    ];
                })
                ->all();
        }

        $matchProposals = [];
        if ($canSeeProposals) {
            $matchProposals = $round->matchProposals()
                ->with('votes')
                ->get()
                ->map(fn (GameInterceptMatchProposal $proposal): array => [
                    'id' => $proposal->id,
                    'attacking_clue_id' => $proposal->attacking_clue_id,
                    'defending_clue_id' => $proposal->defending_clue_id,
                    'proposer_id' => $proposal->proposer_id,
                    'is_accepted' => $proposal->is_accepted,
                    'accepts_count' => $proposal->votes->where('accept', true)->count(),
                    'rejects_count' => $proposal->votes->where('accept', false)->count(),
                    'my_vote' => $isPrivateViewer
                        ? $proposal->votes->firstWhere('voter_id', $viewer->getKey())?->accept
                        : null,
                ])
                ->all();
        }

        $guesses = $round->guesses()
            ->with(['votes', 'validations'])
            ->get()
            ->filter(function (GameInterceptGuess $guess) use ($isSummaryOrEnded, $isGuesser): bool {
                if ($isSummaryOrEnded || $isGuesser) {
                    return true;
                }

                return $guess->status !== GameInterceptGuessStatus::Proposed;
            })
            ->values()
            ->map(fn (GameInterceptGuess $guess): array => [
                'id' => $guess->id,
                'attempt_number' => $guess->attempt_number,
                'author_id' => $guess->author_id,
                'text' => $guess->text,
                'status' => $guess->status->value,
                'votes_count' => $guess->votes->count(),
                'voted_by_me' => $isPrivateViewer && $guess->votes->contains('voter_id', $viewer->getKey()),
                'accepts_count' => $guess->validations->where('accept', true)->count(),
                'rejects_count' => $guess->validations->where('accept', false)->count(),
                'my_validation' => $isPrivateViewer
                    ? $guess->validations->firstWhere('voter_id', $viewer->getKey())?->accept
                    : null,
            ])
            ->all();

        $wordChoices = [];
        if ($canSeeWordChoices) {
            $wordChoices = $this->words()
                ->whereKey($round->word_choices ?? [])
                ->orderBy('name')
                ->get()
                ->map(fn ($word): array => [
                    'id' => $word->id,
                    'name' => $word->name,
                    'word_group_name' => $this->shows_word_group ? $word->word_group_name : null,
                ])
                ->all();
        }

        $messages = [];
        if ($myChatScope !== null) {
            $messages = $round->messages()
                ->where('scope', $myChatScope)
                ->orderByDesc('created_at')
                ->limit(InterceptEngine::KEPT_MESSAGES)
                ->get()
                ->reverse()
                ->values()
                ->map(fn (GameInterceptMessage $msg): array => [
                    'id' => $msg->id,
                    'scope' => $msg->scope->value,
                    'user_id' => $msg->user_id,
                    'user_name' => $msg->user_name,
                    'text' => $msg->text,
                    'sent_at' => $msg->created_at?->toIso8601String() ?? now()->toIso8601String(),
                ])
                ->all();
        }

        return [
            'team_a_score' => $this->team_a_score,
            'team_b_score' => $this->team_b_score,
            'total_rounds' => $this->intercept_rounds * 2,
            'round' => [
                'id' => $round->id,
                'number' => $round->number,
                'turn_number' => $round->turn_number,
                'attacking_team' => $round->attacking_team->value,
                'status' => $round->status->value,
                'clue_giver_ids' => $round->clue_giver_ids ?? [],
                'guesser_ids' => $round->guesser_ids ?? [],
                'defender_ids' => $round->defender_ids ?? [],
                'ready_user_ids' => $round->ready_user_ids ?? [],
                'attacking_clues_locked' => $round->attacking_clues_locked_at !== null,
                'defending_clues_locked' => $round->defending_clues_locked_at !== null,
                'revealed_clues_count' => $round->revealed_clues_count,
                'attempts_used' => $round->attempts_used,
                'word' => $canSeeSecretWord ? $round->word : null,
                'word_group_name' => $this->shows_word_group && $canSeeSecretWord ? $round->word_group_name : null,
                'word_choices' => $wordChoices,
                'word_choice_votes' => $canSeeWordChoices ? ($round->word_choice_votes ?? []) : [],
                'word_found' => $round->word_found,
                'clean_sweep' => $round->clean_sweep,
                'attacking_points' => $round->attacking_points,
                'defending_points' => $round->defending_points,
                'phase_started_at' => $round->phase_started_at?->toIso8601String(),
                'phase_ends_at' => $round->phase_ends_at?->toIso8601String(),
                'attacking_clues' => $attackingClues,
                'defending_clues' => $defendingClues,
                'match_proposals' => $matchProposals,
                'guesses' => $guesses,
                'has_word_tie' => $engine->hasWordTie($this->resource, $round),
                'has_clue_tie' => $isPrivateViewer && $isClueGiver
                    ? $engine->hasClueCutoffTie($this->resource, $round, $round->attacking_team)
                    : ($isPrivateViewer && $isDefender
                        ? $engine->hasClueCutoffTie($this->resource, $round, $round->defendingTeam())
                        : false),
                'has_match_tie' => ($isClueGiver || $isDefender) ? $engine->hasMatchTie($round) : false,
                'has_guess_tie' => $isGuesser ? $engine->hasGuessTie($this->resource, $round) : false,
            ],
            'my_role' => $this->when($isPrivateViewer, fn (): ?string => $myRole),
            'my_team' => $this->when($isPrivateViewer, fn (): ?string => $myTeam),
            'my_chat_scope' => $this->when($isPrivateViewer, fn (): ?string => $myChatScope?->value),
            'messages' => $this->when($isPrivateViewer, fn (): array => $messages),
        ];
    }

    /**
     * Mimic mode state: hides secret_word_index from mimic/spectators/broadcasts,
     * hides mimic identity until guessing/reveal, and keeps votes secret until voting ends.
     *
     * @return array<string, mixed>
     */
    private function mimicState(?User $viewer): array
    {
        $round = $this->currentMimicRound();
        $isPrivateViewer = $viewer !== null && ! $this->isForRoom && ! $this->isForSpectator;
        if ($round === null) {
            return [
                'round' => null,
                'my_role' => $this->when($isPrivateViewer, fn (): ?string => null),
                'my_vote' => $this->when($isPrivateViewer, fn (): ?string => null),
            ];
        }

        $isParticipantInRound = $isPrivateViewer && $round->hasPlayer($viewer->getKey());
        $isMimic = $isParticipantInRound && $round->mimic_id === $viewer->getKey();
        $isInsider = $isParticipantInRound && ! $isMimic;
        $isWordPublic = $round->isRevealing() || $round->isEnded();
        $isMimicPublic = $isWordPublic || $round->isGuessing();

        $votes = $round->votes()->get();
        $myVote = $isPrivateViewer
            ? $votes->firstWhere('voter_id', $viewer->getKey())?->accused_id
            : null;
        $clues = $round->clues()->get();

        return [
            'round' => [
                'id' => $round->id,
                'number' => $round->number,
                'status' => $round->status->value,
                'grid_words' => collect($round->grid_words ?? [])
                    ->map(fn (array $entry): array => [
                        'name' => $entry['name'],
                        'word_group_name' => $this->shows_word_group ? ($entry['word_group_name'] ?? null) : null,
                    ])
                    ->all(),
                'secret_word_index' => ($isWordPublic || $isInsider) ? $round->secret_word_index : null,
                'secret_word' => ($isWordPublic || $isInsider) ? $round->secretWord() : null,
                'mimic_id' => ($isMimicPublic || $isMimic) ? $round->mimic_id : null,
                'mimic_guess_index' => ($isWordPublic || $round->isGuessing()) ? $round->mimic_guess_index : null,
                'player_ids' => $round->player_ids ?? [],
                'total_laps' => $round->total_laps,
                'current_lap' => $round->current_lap,
                'current_turn_index' => $round->current_turn_index,
                'current_speaker_id' => $round->isGivingClues() ? $round->currentSpeakerId() : null,
                'outcome' => $round->outcome?->value,
                'phase_started_at' => $round->phase_started_at?->toIso8601String(),
                'phase_ends_at' => $round->phase_ends_at?->toIso8601String(),
                'clues' => $clues
                    ->map(fn (GameMimicClue $clue): array => [
                        'id' => $clue->id,
                        'lap' => $clue->lap,
                        'turn_index' => $clue->turn_index,
                        'author_id' => $clue->author_id,
                        'text' => $clue->text,
                    ])
                    ->all(),
                'votes_count' => $votes->count(),
                'voted_user_ids' => $votes->pluck('voter_id')->values()->all(),
                'votes' => $round->isVoting() ? [] : $votes
                    ->map(fn (GameMimicVote $vote): array => [
                        'voter_id' => $vote->voter_id,
                        'accused_id' => $vote->accused_id,
                    ])
                    ->all(),
            ],
            'my_role' => $this->when($isPrivateViewer, fn (): ?string => match (true) {
                $isMimic => 'mimic',
                $isInsider => 'insider',
                default => null,
            }),
            'my_vote' => $this->when($isPrivateViewer, fn (): ?string => $myVote),
        ];
    }

    /**
     * Spygrid mode state: hides unrevealed card identities from operatives, spectators, and room broadcasts.
     * Both spymasters see every card's secret identity.
     *
     * @return array<string, mixed>
     */
    private function spygridState(?User $viewer): array
    {
        $round = $this->currentSpygridRound();
        $isPrivateViewer = $viewer !== null && ! $this->isForRoom && ! $this->isForSpectator;
        $myTeam = $isPrivateViewer
            ? $this->participationOf($viewer)?->team?->value
            : null;

        if ($round === null) {
            return [
                'team_a_score' => $this->team_a_score,
                'team_b_score' => $this->team_b_score,
                'team_a_remaining' => 0,
                'team_b_remaining' => 0,
                'round' => null,
                'my_role' => $this->when($isPrivateViewer, fn (): ?string => null),
                'my_team' => $this->when($isPrivateViewer, fn (): ?string => $myTeam),
            ];
        }

        $isSpymaster = $isPrivateViewer && $round->isSpymaster($viewer->getKey());
        $canSeeAllKinds = $isSpymaster || $round->isRevealing() || $round->isEnded();
        $myRole = $isPrivateViewer && $myTeam !== null ? ($isSpymaster ? 'spymaster' : 'operative') : null;

        $cards = collect($round->cards ?? [])
            ->map(fn (array $card, int $index): array => [
                'index' => $index,
                'word' => $card['word'],
                'kind' => ($canSeeAllKinds || ($card['revealed'] ?? false)) ? $card['kind'] : null,
                'revealed' => (bool) ($card['revealed'] ?? false),
                'revealed_by_team' => $card['revealed_by_team'] ?? null,
            ])
            ->values()
            ->all();

        return [
            'team_a_score' => $this->team_a_score,
            'team_b_score' => $this->team_b_score,
            'team_a_remaining' => $round->remainingCardsFor(GameTeam::A),
            'team_b_remaining' => $round->remainingCardsFor(GameTeam::B),
            'round' => [
                'id' => $round->id,
                'number' => $round->number,
                'status' => $round->status->value,
                'starting_team' => $round->starting_team->value,
                'current_team' => $round->current_team->value,
                'team_a_spymaster_id' => $round->team_a_spymaster_id,
                'team_b_spymaster_id' => $round->team_b_spymaster_id,
                'cards' => $cards,
                'current_clue_word' => $round->current_clue_word,
                'current_clue_count' => $round->current_clue_count,
                'guesses_remaining' => $round->guesses_remaining,
                'guesses_made_this_turn' => $round->guesses_made_this_turn,
                'clue_history' => $round->clue_history ?? [],
                'winner_team' => $round->winner_team?->value,
                'outcome' => $round->outcome?->value,
                'phase_started_at' => $round->phase_started_at?->toIso8601String(),
                'phase_ends_at' => $round->phase_ends_at?->toIso8601String(),
            ],
            'my_role' => $this->when($isPrivateViewer, fn (): ?string => $myRole),
            'my_team' => $this->when($isPrivateViewer, fn (): ?string => $myTeam),
        ];
    }
}
