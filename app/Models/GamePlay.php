<?php

namespace App\Models;

use App\Enums\GameGuessingTurnEndReason;
use App\Enums\GameGuessingTurnStatus;
use App\Enums\GameInterceptClueRevealMode;
use App\Enums\GameMode;
use App\Enums\GamePlayEndReason;
use App\Enums\GamePlayStatus;
use App\Enums\GameTeam;
use App\Enums\GameTelephoneVoteValue;
use App\Enums\GuessOutcome;
use App\Events\GameChatMessageSent;
use App\Events\GamePlayUpdated;
use App\Events\GameSpectatorCommentSent;
use App\Jobs\AdvanceGamePlay;
use App\Models\Builders\GamePlayBuilder;
use App\Notifications\Games\GameResults;
use App\Notifications\Games\GameRoomOpened;
use App\Services\GamePlays\ChameleonEngine;
use App\Services\GamePlays\CodenamesEngine;
use App\Services\GamePlays\ImpostorEngine;
use App\Services\GamePlays\InterceptEngine;
use App\Services\GamePlays\TelephoneEngine;
use Closure;
use Database\Factories\GamePlayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * The room of a game played on Gribouille and its single play. The organizer opens the room from shortly before the
 * start (otherwise it opens by itself a little after, see `ManageGameRooms`) and launches the play once two players are
 * there; not launched a little after the start, it launches by itself as soon as two players are connected. The players
 * then take turns drawing, in order of arrival (the absent ones skipped), and guessing, until the organizer ends the play;
 * the organizer excludes a player from the room, the others vote to (`excludeBy()`), and the players report a drawing
 * (`report()`), cancelling its turn when they are enough. The organizer pauses the play (`pause()`): its time stands
 * still, nobody draws, picks a word nor guesses (the players still chat), until they resume it (`resume()`), the turn
 * going on with the time it had left; it resumes by itself once the organizer has been absent a while. It also ends
 * by itself when the organizer is absent a while after the end of the game, in any case some hours after,
 * and when a single player has been left for some minutes. Its ranking and the drawings of its turns are kept; the words
 * it could offer and its chat are not.
 *
 * Whoever sees the game also watches the room (`markWatching()`), registered or not, a player too on another screen:
 * a spectator is never one of its players (nor counted among them or the seats of the game), sees what a player who did
 * not find the word sees, and reads the chat of the players; their comments (`comment()`) go to the chat of everyone
 * while the room waits for its play or the play is paused, otherwise to the other spectators only. The organizer
 * excludes a spectator (`excludeSpectatorBy()`).
 *
 * The server decides everything (`progress()`, under a lock): the drawings travel between the players through the
 * WebSocket, but the word, the guesses and the points never leave it but to whom they belong. Every change is broadcast
 * to the room (`GamePlayUpdated`) without anything a guesser must not know; each player asks for their own view
 * (`GamePlayResource`). Deadlines are kept by delayed jobs (`AdvanceGamePlay`), the devices of the players also asking
 * for progress when one passes, and the scheduler every minute.
 *
 * @property string $game_id
 * @property GamePlayStatus $status
 * @property GameMode $mode
 * @property int $turn_seconds
 * @property int $choosing_seconds
 * @property int $word_choices
 * @property int $revealed_letters
 * @property bool $shows_first_letter
 * @property bool $shows_word_group
 * @property bool $only_organizer_draws
 * @property int $description_seconds
 * @property ?int $max_chain_steps
 * @property int $impostor_laps
 * @property int $voting_seconds
 * @property int $guessing_seconds
 * @property int $intercept_rounds
 * @property int $intercept_clues_count
 * @property int $intercept_max_guesses
 * @property GameInterceptClueRevealMode $intercept_clue_reveal_mode
 * @property int $intercept_guessers_per_team
 * @property ?int $intercept_choosing_seconds
 * @property ?int $intercept_writing_seconds
 * @property ?int $intercept_comparing_seconds
 * @property ?int $intercept_guessing_seconds
 * @property int $team_a_score
 * @property int $team_b_score
 * @property int $chameleon_grid_size
 * @property int $chameleon_clue_laps
 * @property ?int $chameleon_clue_seconds
 * @property ?int $chameleon_voting_seconds
 * @property ?int $chameleon_guessing_seconds
 * @property int $codenames_grid_size
 * @property ?int $codenames_clue_seconds
 * @property ?int $codenames_guessing_seconds
 * @property ?Carbon $launches_at
 * @property ?Carbon $started_at
 * @property ?Carbon $ended_at
 * @property ?GamePlayEndReason $end_reason
 * @property ?Carbon $deserted_since
 * @property ?Carbon $paused_at
 * @property ?Carbon $frozen_at
 */
#[Fillable(['mode', 'turn_seconds', 'choosing_seconds', 'word_choices', 'revealed_letters', 'shows_first_letter', 'shows_word_group', 'only_organizer_draws', 'description_seconds', 'max_chain_steps', 'impostor_laps', 'voting_seconds', 'guessing_seconds', 'intercept_rounds', 'intercept_clues_count', 'intercept_max_guesses', 'intercept_clue_reveal_mode', 'intercept_guessers_per_team', 'intercept_choosing_seconds', 'intercept_writing_seconds', 'intercept_comparing_seconds', 'intercept_guessing_seconds', 'team_a_score', 'team_b_score', 'chameleon_grid_size', 'chameleon_clue_laps', 'chameleon_clue_seconds', 'chameleon_voting_seconds', 'chameleon_guessing_seconds', 'codenames_grid_size', 'codenames_clue_seconds', 'codenames_guessing_seconds'])]
#[UseEloquentBuilder(GamePlayBuilder::class)]
class GamePlay extends Model
{
    /** @use HasFactory<GamePlayFactory> */
    use HasFactory, HasUuids;

    /** Players needed to launch the play, and to go on taking turns. */
    public const int MIN_PLAYERS = 2;

    /** How long before the start of the game its room opens by itself (its organizer does not open it). */
    public const int OPENS_MINUTES_BEFORE = Game::LINK_OPENS_MINUTES_BEFORE;

    /** How long after the start of the game its play may launch by itself, its organizer absent. */
    public const int AUTOMATIC_START_MINUTES_AFTER = 5;

    /** How long the waiting room counts down before its play launches by itself. */
    public const int LAUNCH_COUNTDOWN_SECONDS = 60;

    /** How long a player stays connected after their device last told the room (it does every 15 seconds). */
    public const int CONNECTED_SECONDS = 45;

    /**
     * How long a player who left the room (closed or reloaded its page) stays in it, so that reloading the page does not
     * end their turn: they come back within it.
     */
    public const int LEAVING_GRACE_SECONDS = 15;

    /** How long without news of the organizer's device before they count as absent. */
    public const int ORGANIZER_ABSENT_SECONDS = 120;

    /**
     * How long the room may stay deserted (its organizer absent, a single player or none connected) once the estimated
     * end of the game passed, before the play ends.
     */
    public const int DESERTED_MINUTES = 10;

    /** How long the last messages stay cached after the latest one: longer than any play lasts. */
    private const int CACHED_MESSAGES_HOURS = Game::MAX_DURATION_MINUTES / 60 + Game::AUTOMATIC_END_HOURS_AFTER + 1;

    /** How long the drawer may have to pick the word (`choosing_seconds`); past it, one is picked for them. */
    public const array CHOOSING_SECONDS = [10, 15, 20, 30, 45, 60];

    /** How long the word stays shown to everyone between two turns. */
    public const int PAUSE_SECONDS = 5;

    public const int MIN_TURN_SECONDS = 30;

    public const int MAX_TURN_SECONDS = 240;

    public const int MIN_DESCRIPTION_SECONDS = 15;

    public const int MAX_DESCRIPTION_SECONDS = 120;

    public const int MIN_CHAIN_STEPS = 3;

    public const int MAX_CHAIN_STEPS = 20;

    public const int TELEPHONE_DESCRIPTION_MAX_LENGTH = 120;

    /** Extra seconds after a Telephone drawing deadline for clients to finish uploading their canvas snapshot. */
    public const int TELEPHONE_STEP_GRACE_SECONDS = 3;

    /** Seconds between automatic reveal steps when the organizer is absent in Telephone mode. */
    public const int TELEPHONE_AUTO_REVEAL_SECONDS = 6;

    /** Fallback seconds allowed to vote on a Telephone reveal slide before advancing automatically. */
    public const int TELEPHONE_REVEAL_VOTE_SECONDS = 20;

    /** Delay in milliseconds after every eligible voter voted before moving to the next reveal slide. */
    public const int TELEPHONE_REVEAL_ADVANCE_DELAY_MS = 1500;

    /** Points awarded to a step's author for a thumbs-up vote during Telephone reveal. */
    public const int TELEPHONE_REVEAL_VOTE_UP_POINTS = 50;

    /** Points applied to a step's author for a thumbs-down vote during Telephone reveal. */
    public const int TELEPHONE_REVEAL_VOTE_DOWN_POINTS = -25;

    public const int IMPOSTOR_MIN_TURN_SECONDS = 10;

    public const int IMPOSTOR_MAX_TURN_SECONDS = 45;

    public const int IMPOSTOR_MIN_LAPS = 1;

    public const int IMPOSTOR_MAX_LAPS = 3;

    public const int IMPOSTOR_MIN_VOTING_SECONDS = 30;

    public const int IMPOSTOR_MAX_VOTING_SECONDS = 120;

    public const int IMPOSTOR_MIN_GUESSING_SECONDS = 15;

    public const int IMPOSTOR_MAX_GUESSING_SECONDS = 45;

    public const int IMPOSTOR_GUESS_MAX_LENGTH = 100;

    public const int IMPOSTOR_WIN_POINTS = 200;

    public const int IMPOSTOR_ARTIST_WIN_POINTS = 100;

    public const int IMPOSTOR_ARTIST_VOTE_BONUS = 50;

    public const int INTERCEPT_MIN_ROUNDS = 1;

    public const int INTERCEPT_MAX_ROUNDS = 10;

    public const int INTERCEPT_MIN_CLUES = 2;

    public const int INTERCEPT_MAX_CLUES = 5;

    public const int INTERCEPT_MIN_GUESSES = 1;

    public const int INTERCEPT_MAX_GUESSES = 5;

    public const int INTERCEPT_MIN_GUESSERS_PER_TEAM = 1;

    public const int INTERCEPT_MAX_GUESSERS_PER_TEAM = 5;

    /** @var list<int> */
    public const array INTERCEPT_CHOOSING_SECONDS = [15, 20, 30, 45, 60];

    /** @var list<int> */
    public const array INTERCEPT_WRITING_SECONDS = [30, 60, 90, 120, 180, 240];

    /** @var list<int> */
    public const array INTERCEPT_COMPARING_SECONDS = [30, 45, 60, 90, 120];

    /** @var list<int> */
    public const array INTERCEPT_GUESSING_SECONDS = [30, 45, 60, 90, 120];

    /** @var list<int> */
    public const array CHAMELEON_GRID_SIZES = [9, 12, 16];

    public const int CHAMELEON_MIN_LAPS = 1;

    public const int CHAMELEON_MAX_LAPS = 2;

    /** @var list<int> */
    public const array CHAMELEON_CLUE_SECONDS = [20, 30, 45, 60, 90];

    /** @var list<int> */
    public const array CHAMELEON_VOTING_SECONDS = [30, 45, 60, 90, 120];

    /** @var list<int> */
    public const array CHAMELEON_GUESSING_SECONDS = [15, 20, 30, 45, 60];

    public const int CHAMELEON_CLUE_MAX_LENGTH = 60;

    public const int CHAMELEON_WIN_POINTS = 2;

    public const int CHAMELEON_GUESSED_POINTS = 1;

    public const int CHAMELEON_INSIDER_WIN_POINTS = 2;

    /** @var list<int> */
    public const array CODENAMES_GRID_SIZES = [16, 25];

    /** @var list<int> */
    public const array CODENAMES_CLUE_SECONDS = [45, 60, 90, 120, 180];

    /** @var list<int> */
    public const array CODENAMES_GUESSING_SECONDS = [60, 90, 120, 180, 240];

    public const int CODENAMES_CLUE_MAX_LENGTH = 60;

    public const int MAX_WORD_CHOICES = 5;

    public const int MAX_REVEALED_LETTERS = 5;

    /** Points of the fastest and of the slowest guess. */
    public const int MAX_GUESS_POINTS = 500;

    public const int MIN_GUESS_POINTS = 100;

    public const int MESSAGE_MAX_LENGTH = 100;

    /** How many of the last messages of the chat a player gets when entering the room. */
    public const int KEPT_MESSAGES = 30;

    /**
     * The defaults of the database: a room waiting for its play, with the default settings.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'lobby',
        'mode' => 'guessing',
        'turn_seconds' => 80,
        'choosing_seconds' => 15,
        'word_choices' => 3,
        'revealed_letters' => 0,
        'shows_first_letter' => false,
        'shows_word_group' => false,
        'only_organizer_draws' => false,
        'description_seconds' => 30,
        'max_chain_steps' => 6,
        'impostor_laps' => 2,
        'voting_seconds' => 60,
        'guessing_seconds' => 20,
        'intercept_rounds' => 3,
        'intercept_clues_count' => 3,
        'intercept_max_guesses' => 3,
        'intercept_clue_reveal_mode' => 'one_by_one',
        'intercept_guessers_per_team' => 1,
        'intercept_choosing_seconds' => 30,
        'intercept_writing_seconds' => 120,
        'intercept_comparing_seconds' => 60,
        'intercept_guessing_seconds' => 60,
        'team_a_score' => 0,
        'team_b_score' => 0,
        'chameleon_grid_size' => 16,
        'chameleon_clue_laps' => 1,
        'chameleon_clue_seconds' => 45,
        'chameleon_voting_seconds' => 60,
        'chameleon_guessing_seconds' => 30,
        'codenames_grid_size' => 25,
        'codenames_clue_seconds' => 90,
        'codenames_guessing_seconds' => 120,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => GamePlayStatus::class,
            'mode' => GameMode::class,
            'turn_seconds' => 'integer',
            'choosing_seconds' => 'integer',
            'word_choices' => 'integer',
            'revealed_letters' => 'integer',
            'shows_first_letter' => 'boolean',
            'shows_word_group' => 'boolean',
            'only_organizer_draws' => 'boolean',
            'description_seconds' => 'integer',
            'max_chain_steps' => 'integer',
            'impostor_laps' => 'integer',
            'voting_seconds' => 'integer',
            'guessing_seconds' => 'integer',
            'intercept_rounds' => 'integer',
            'intercept_clues_count' => 'integer',
            'intercept_max_guesses' => 'integer',
            'intercept_clue_reveal_mode' => GameInterceptClueRevealMode::class,
            'intercept_guessers_per_team' => 'integer',
            'intercept_choosing_seconds' => 'integer',
            'intercept_writing_seconds' => 'integer',
            'intercept_comparing_seconds' => 'integer',
            'intercept_guessing_seconds' => 'integer',
            'team_a_score' => 'integer',
            'team_b_score' => 'integer',
            'chameleon_grid_size' => 'integer',
            'chameleon_clue_laps' => 'integer',
            'chameleon_clue_seconds' => 'integer',
            'chameleon_voting_seconds' => 'integer',
            'chameleon_guessing_seconds' => 'integer',
            'codenames_grid_size' => 'integer',
            'codenames_clue_seconds' => 'integer',
            'codenames_guessing_seconds' => 'integer',
            'launches_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'end_reason' => GamePlayEndReason::class,
            'deserted_since' => 'datetime',
            'paused_at' => 'datetime',
            'frozen_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Game, $this>
     */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /**
     * The players who entered the room, with their points and place in the order of the turns.
     *
     * @return BelongsToMany<User, $this, GamePlayParticipant, 'participation'>
     */
    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'game_play_participants')
            ->using(GamePlayParticipant::class)
            ->as('participation')
            ->withPivot(['score', 'turn_order', 'team', 'last_seen_at', 'excluded_at'])
            ->withTimestamps();
    }

    /**
     * The users who watched the room (read-only), connected while recent, with when they were excluded from it.
     *
     * @return BelongsToMany<User, $this, GamePlaySpectator, 'spectating'>
     */
    public function spectators(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'game_play_spectators')
            ->using(GamePlaySpectator::class)
            ->as('spectating')
            ->withPivot(['last_seen_at', 'excluded_at', 'is_read_only'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<GamePlayWord, $this>
     */
    public function words(): HasMany
    {
        return $this->hasMany(GamePlayWord::class);
    }

    /**
     * @return HasMany<GameGuessingTurn, $this>
     */
    public function turns(): HasMany
    {
        return $this->hasMany(GameGuessingTurn::class);
    }

    /**
     * @return HasMany<GameTelephoneRound, $this>
     */
    public function telephoneRounds(): HasMany
    {
        return $this->hasMany(GameTelephoneRound::class);
    }

    public function currentTelephoneRound(): ?GameTelephoneRound
    {
        return $this->telephoneRounds()->orderByDesc('number')->first();
    }

    /**
     * @return HasMany<GameImpostorRound, $this>
     */
    public function impostorRounds(): HasMany
    {
        return $this->hasMany(GameImpostorRound::class);
    }

    public function currentImpostorRound(): ?GameImpostorRound
    {
        return $this->impostorRounds()->orderByDesc('number')->first();
    }

    /**
     * @return HasMany<GameInterceptRound, $this>
     */
    public function interceptRounds(): HasMany
    {
        return $this->hasMany(GameInterceptRound::class);
    }

    public function currentInterceptRound(): ?GameInterceptRound
    {
        return $this->interceptRounds()->orderByDesc('number')->first();
    }

    /**
     * @return HasMany<GameChameleonRound, $this>
     */
    public function chameleonRounds(): HasMany
    {
        return $this->hasMany(GameChameleonRound::class);
    }

    public function currentChameleonRound(): ?GameChameleonRound
    {
        return $this->chameleonRounds()->orderByDesc('number')->first();
    }

    /**
     * @return HasMany<GameCodenamesRound, $this>
     */
    public function codenamesRounds(): HasMany
    {
        return $this->hasMany(GameCodenamesRound::class);
    }

    public function currentCodenamesRound(): ?GameCodenamesRound
    {
        return $this->codenamesRounds()->orderByDesc('number')->first();
    }

    /**
     * Opens the room of the game, unless it already is, with the words its groups the organizer sees offer as its rules
     * export them: those scored too low left out, duplicates removed (regardless of case), and a number of them drawn at
     * random when asked; the separator and the limit of characters, made for other sites, do not apply. It takes the
     * settings of the room chosen with the game, and its players who asked for it are told, its organizer included.
     */
    public static function open(Game $game): self
    {
        $isOpening = false;
        $play = DB::transaction(function () use ($game, &$isOpening): self {
            Game::query()->whereKey($game->getKey())->lockForUpdate()->first();
            $play = self::query()->where('game_id', $game->getKey())->first();
            if ($play !== null) {
                return $play;
            }

            $isOpening = true;
            $play = new self($game->only(Game::ROOM_SETTINGS));
            $play->game()->associate($game)->save();
            $words = $play->wordsOf($game)->map(fn (array $word): array => [
                'id' => (string) Str::uuid7(),
                'game_play_id' => $play->getKey(),
                ...$word,
            ]);
            foreach ($words->chunk(500) as $chunk) {
                GamePlayWord::query()->insert($chunk->values()->all());
            }

            return $play;
        });
        GamePlayUpdated::dispatch($play);
        if ($isOpening) {
            Notification::send($game->playersToNotify(withOrganizer: true), new GameRoomOpened($game));
        }

        return $play;
    }

    /**
     * Tells the room the player is there (their device does every few seconds): they enter it on their first visit,
     * last in the order of the turns.
     */
    public function markPresent(User $user): void
    {
        $this->withLock(function () use ($user): void {
            $participation = $this->participationOf($user);
            $wasConnected = $participation !== null && $this->isConnected($participation);
            if ($participation === null) {
                $this->participants()->attach($user->getKey(), [
                    'turn_order' => ((int) $this->participants()->max('turn_order')) + 1,
                    'last_seen_at' => now(),
                ]);
            } else {
                $this->participants()->updateExistingPivot($user->getKey(), ['last_seen_at' => now()]);
            }
            if ($this->applyRules() || ! $wasConnected) {
                GamePlayUpdated::dispatch($this);
            }
        });
    }

    /**
     * The player left the room (closed or reloaded its page): they stay connected for a few more seconds, in which a
     * reloaded page comes back, then their turn ends if they were drawing (checked by a job at the end of that delay).
     */
    public function markAbsent(User $user): void
    {
        $this->withLock(function () use ($user): void {
            $participation = $this->participationOf($user);
            if ($participation === null || ! $this->isConnected($participation)) {
                return;
            }
            $leavesAt = now()->subSeconds(self::CONNECTED_SECONDS - self::LEAVING_GRACE_SECONDS);
            if ($participation->last_seen_at->gt($leavesAt)) {
                $this->participants()->updateExistingPivot($user->getKey(), ['last_seen_at' => $leavesAt]);
            }
            AdvanceGamePlay::dispatch($this, announcesPresence: true)->delay(now()->addSeconds(self::LEAVING_GRACE_SECONDS + 1));
        });
    }

    /**
     * Applies whatever is due: launching or ending the play, ending a turn, picking the word of a drawer who did not,
     * revealing a letter, starting the next turn. Called by the jobs waiting for a deadline, by the devices of the
     * players when they see one pass, and by the scheduler; does nothing when nothing is due, unless it `announces`
     * the room anyway (once a player who left is no longer connected).
     */
    public function progress(bool $announces = false): void
    {
        $this->withLock(function () use ($announces): void {
            if ($this->applyRules() || $announces) {
                GamePlayUpdated::dispatch($this);
            }
        });
    }

    public function minPlayers(): int
    {
        return $this->mode->minPlayers();
    }

    /**
     * Whether the organizer can launch the play: the room is waiting, with words to offer, enough players connected
     * and at least one connected player who can draw.
     */
    public function canLaunch(): bool
    {
        if ($this->status !== GamePlayStatus::Lobby || ! $this->words()->exists()) {
            return false;
        }
        $connected = $this->connectedParticipants();

        if ($this->mode === GameMode::Intercept || $this->mode === GameMode::Codenames) {
            return app(InterceptEngine::class)->canLaunch($this);
        }
        if ($this->mode === GameMode::Telephone || $this->mode === GameMode::Impostor || $this->mode === GameMode::Chameleon) {
            return $connected->count() >= $this->minPlayers();
        }

        return $connected->count() >= $this->minPlayers() && $this->eligibleDrawers($connected)->isNotEmpty();
    }

    /**
     * The organizer launches the play; returns false when it cannot be (see `canLaunch()`).
     */
    public function launchByOrganizer(): bool
    {
        return $this->withLock(function (): bool {
            if (! $this->canLaunch()) {
                return false;
            }
            $this->launch();
            GamePlayUpdated::dispatch($this);

            return true;
        });
    }

    /**
     * Ends the play, closing the room; does nothing when it already is.
     */
    public function finish(GamePlayEndReason $reason): void
    {
        $this->withLock(function () use ($reason): void {
            if ($this->isEnded()) {
                return;
            }
            $this->end($reason);
            GamePlayUpdated::dispatch($this);
        });
    }

    /**
     * The organizer pauses the play: the time of its turn stands still, nobody draws, picks a word nor guesses (the
     * players still chat), until they resume it. Returns false when it cannot be: not being played, or already paused.
     */
    public function pause(): bool
    {
        return $this->withLock(function (): bool {
            if ($this->status !== GamePlayStatus::Playing || $this->isPaused()) {
                return false;
            }
            $this->forceFill(['paused_at' => now()])->save();
            GamePlayUpdated::dispatch($this);

            return true;
        });
    }

    /**
     * The organizer resumes the play they paused (see `unpause()`); returns false when it was not paused.
     */
    public function resume(): bool
    {
        return $this->withLock(function (): bool {
            if (! $this->isPaused()) {
                return false;
            }
            $this->unpause();
            GamePlayUpdated::dispatch($this);

            return true;
        });
    }

    public function isPaused(): bool
    {
        return $this->paused_at !== null;
    }

    /**
     * Freezes the timer of the play without blocking player actions (drawing, choosing, guessing, voting).
     * Returns false when not being played or already frozen.
     */
    public function freeze(): bool
    {
        return $this->withLock(function (): bool {
            if ($this->isEnded() || $this->isFrozen()) {
                return false;
            }
            $this->forceFill(['frozen_at' => now()])->save();
            GamePlayUpdated::dispatch($this);

            return true;
        });
    }

    /**
     * Unfreezes a frozen play, shifting the current phase deadlines by the elapsed frozen duration.
     * Returns false when it was not frozen.
     */
    public function unfreeze(): bool
    {
        return $this->withLock(function (): bool {
            if (! $this->isFrozen()) {
                return false;
            }
            $since = $this->frozen_at;
            $frozenFor = (int) $since->diffInMilliseconds(now(), absolute: true);
            $this->refreshPausedParticipants($since);
            $this->forceFill(['frozen_at' => null])->save();
            if (! $this->isPaused()) {
                $this->shiftDeadlines($frozenFor);
            }
            GamePlayUpdated::dispatch($this);

            return true;
        });
    }

    public function isFrozen(): bool
    {
        return $this->frozen_at !== null;
    }

    /**
     * The drawer picks the word of their turn among those offered; returns false when they cannot (any more).
     */
    public function choose(User $user, string $wordId): bool
    {
        return $this->withLock(function () use ($user, $wordId): bool {
            $turn = $this->currentTurn();
            if ($this->isPaused() || $turn === null || ! $turn->isChoosing() || ! $turn->isDrawnBy($user) || ! in_array($wordId, $turn->choices ?? [], true)) {
                return false;
            }
            $this->startDrawing($turn, $this->words()->findOrFail($wordId));
            GamePlayUpdated::dispatch($this);

            return true;
        });
    }

    /**
     * A message of a player in the room: a guess while someone draws, else a message of the chat. The right word scores
     * (the fastest the most) and ends the turn once every connected player found it; a word one letter off is only told
     * to its author; a message that would give the word away (from the drawer or a player who found it) is withheld.
     * While the play is paused, messages are never guesses: one that would give the word away is withheld, and one
     * that would be a guess (the word, or one letter off) is only shown to its author, as if sent, so that they learn
     * nothing and the others do not see it.
     *
     * @return array{outcome: GuessOutcome, points?: int, word?: string}
     */
    public function say(User $user, string $text): array
    {
        return $this->withLock(function () use ($user, $text): array {
            if ($this->mode === GameMode::Intercept) {
                if ($this->status === GamePlayStatus::Playing && ! $this->isPaused()) {
                    return ['outcome' => GuessOutcome::Hidden];
                }
                $this->postMessage($user, $text);

                return ['outcome' => GuessOutcome::Sent];
            }
            if ($this->mode === GameMode::Codenames) {
                $round = $this->status === GamePlayStatus::Playing ? $this->currentCodenamesRound() : null;
                if ($round !== null && ! $round->isRevealing() && ! $round->isEnded() && $round->isSpymaster($user->getKey())) {
                    return ['outcome' => GuessOutcome::Withheld];
                }
                $this->postMessage($user, $text);

                return ['outcome' => GuessOutcome::Sent];
            }
            if ($this->mode === GameMode::Chameleon) {
                $round = $this->status === GamePlayStatus::Playing ? $this->currentChameleonRound() : null;
                if ($round !== null && ! $round->isRevealing() && ! $round->isEnded()) {
                    $normalizedWord = self::normalize($round->secretWord());
                    if ($normalizedWord !== '' && str_contains(self::normalize($text), $normalizedWord)) {
                        return ['outcome' => GuessOutcome::Withheld];
                    }
                }
                $this->postMessage($user, $text);

                return ['outcome' => GuessOutcome::Sent];
            }
            if ($this->mode === GameMode::Telephone) {
                $this->postMessage($user, $text);

                return ['outcome' => GuessOutcome::Sent];
            }
            if ($this->mode === GameMode::Impostor) {
                $round = $this->status === GamePlayStatus::Playing ? $this->currentImpostorRound() : null;
                if ($round !== null && ! $round->isRevealing() && ! $round->isEnded()) {
                    $normalizedWord = self::normalize($round->word);
                    $normalizedGuess = self::normalize($text);
                    $isImpostorGuessing = ! $this->isPaused() && $round->isGuessing() && $round->impostor_id === $user->getKey();
                    if ($isImpostorGuessing) {
                        if ($normalizedGuess === $normalizedWord) {
                            app(ImpostorEngine::class)->recordCorrectGuess($this, $round, $text);

                            return ['outcome' => GuessOutcome::Correct, 'points' => self::IMPOSTOR_WIN_POINTS, 'word' => (string) $round->word];
                        }
                        $round->update(['impostor_guess' => mb_substr(trim($text), 0, self::IMPOSTOR_GUESS_MAX_LENGTH)]);
                        GamePlayUpdated::dispatch($this);
                        if (mb_strlen($normalizedWord) >= 3 && levenshtein($normalizedGuess, $normalizedWord) === 1) {
                            return ['outcome' => GuessOutcome::Close];
                        }

                        return ['outcome' => GuessOutcome::Sent];
                    }
                    if (str_contains($normalizedGuess, $normalizedWord)) {
                        return ['outcome' => GuessOutcome::Withheld];
                    }
                }
                $this->postMessage($user, $text);

                return ['outcome' => GuessOutcome::Sent];
            }
            $turn = $this->status === GamePlayStatus::Playing ? $this->currentTurn() : null;
            $guess = self::normalize($text);
            if ($this->isPaused()) {
                if ($turn !== null && $turn->isDrawing()) {
                    $word = self::normalize((string) $turn->word);
                    $knowsWord = $turn->isDrawnBy($user) || $turn->wasGuessedBy($user);
                    if ($knowsWord && str_contains($guess, $word)) {
                        return ['outcome' => GuessOutcome::Withheld];
                    }
                    if (! $knowsWord && (str_contains($guess, $word) || (mb_strlen($word) >= 3 && levenshtein($guess, $word) === 1))) {
                        return ['outcome' => GuessOutcome::Hidden];
                    }
                }
                $this->postMessage($user, $text);

                return ['outcome' => GuessOutcome::Sent];
            }
            if ($turn !== null && $turn->isDrawing() && ! $turn->isDrawnBy($user) && ! $turn->wasGuessedBy($user)) {
                $word = self::normalize((string) $turn->word);
                if ($guess === $word) {
                    $points = $this->recordGuess($turn, $user);
                    GamePlayUpdated::dispatch($this);

                    return ['outcome' => GuessOutcome::Correct, 'points' => $points, 'word' => (string) $turn->word];
                }
                if (mb_strlen($word) >= 3 && levenshtein($guess, $word) === 1) {
                    return ['outcome' => GuessOutcome::Close];
                }
            }
            if ($turn !== null && $turn->isDrawing() && ($turn->isDrawnBy($user) || $turn->wasGuessedBy($user))
                && str_contains($guess, self::normalize((string) $turn->word))) {
                return ['outcome' => GuessOutcome::Withheld];
            }
            $this->postMessage($user, $text);

            return ['outcome' => GuessOutcome::Sent];
        });
    }

    /**
     * The organizer excludes a player from the room at once; another player votes to exclude them, who is excluded once
     * more than half of the other players connected (the voter among them) voted so (see `exclusionVotesNeeded()`).
     * Never the organizer, oneself, a player who did not enter the room nor one already excluded: returns false then.
     * An excluded player keeps their points and place in the ranking, but never enters the room again; their turn ends.
     */
    public function excludeBy(User $user, User $target): bool
    {
        return $this->withLock(function () use ($user, $target): bool {
            $participation = $this->participationOf($target);
            if ($this->isEnded() || $participation === null || $participation->excluded_at !== null || $user->is($target)
                || $this->game->isOrganizedBy($target) || $this->participationOf($user) === null) {
                return false;
            }
            if (! $this->game->isOrganizedBy($user)) {
                DB::table('game_play_exclusion_votes')->insertOrIgnore([
                    'game_play_id' => $this->getKey(),
                    'user_id' => $target->getKey(),
                    'voter_id' => $user->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                if (($this->exclusionVoteCounts()[$target->getKey()] ?? 0) < $this->exclusionVotesNeeded($target->getKey())) {
                    GamePlayUpdated::dispatch($this);

                    return true;
                }
            }
            $this->participants()->updateExistingPivot($target->getKey(), ['excluded_at' => now(), 'last_seen_at' => null]);
            DB::table('game_play_exclusion_votes')
                ->where('game_play_id', $this->getKey())
                ->where(fn ($query) => $query->where('user_id', $target->getKey())->orWhere('voter_id', $target->getKey()))
                ->delete();
            $turn = $this->status === GamePlayStatus::Playing ? $this->currentTurn() : null;
            if ($turn !== null && ! $turn->isEnded() && $turn->isDrawnBy($target)) {
                $this->endTurn($turn, GameGuessingTurnEndReason::DrawerLeft);
            }
            $this->applyRules();
            GamePlayUpdated::dispatch($this);

            return true;
        });
    }

    /**
     * The player takes back their vote to exclude another one.
     */
    public function withdrawExclusionVote(User $user, User $target): void
    {
        $this->withLock(function () use ($user, $target): void {
            $deleted = DB::table('game_play_exclusion_votes')
                ->where('game_play_id', $this->getKey())
                ->where('user_id', $target->getKey())
                ->where('voter_id', $user->getKey())
                ->delete();
            if ($deleted > 0) {
                GamePlayUpdated::dispatch($this);
            }
        });
    }

    /**
     * How many players connected vote to exclude each player, by their id (the votes of the absent ones wait for them).
     *
     * @return array<string, int>
     */
    public function exclusionVoteCounts(): array
    {
        return DB::table('game_play_exclusion_votes')
            ->where('game_play_id', $this->getKey())
            ->whereIn('voter_id', $this->connectedParticipants()->modelKeys())
            ->groupBy('user_id')
            ->selectRaw('user_id, count(*) as votes')
            ->pluck('votes', 'user_id')
            ->map(fn (mixed $votes): int => (int) $votes)
            ->all();
    }

    /**
     * How many votes exclude a player: more than half of the other players connected.
     *
     * @param  ?list<string>  $connectedIds  the players connected, when already known
     */
    public function exclusionVotesNeeded(string $userId, ?array $connectedIds = null): int
    {
        $connectedIds ??= $this->connectedParticipants()->modelKeys();
        $others = count($connectedIds) - (in_array($userId, $connectedIds, true) ? 1 : 0);

        return intdiv($others, 2) + 1;
    }

    /**
     * The players the user votes to exclude.
     *
     * @return list<string>
     */
    public function exclusionVotesOf(User $user): array
    {
        return DB::table('game_play_exclusion_votes')
            ->where('game_play_id', $this->getKey())
            ->where('voter_id', $user->getKey())
            ->pluck('user_id')
            ->all();
    }

    public function hasExcluded(User $user): bool
    {
        return $this->participants()->whereKey($user->getKey())->wherePivotNotNull('excluded_at')->exists();
    }

    /**
     * A player reports the drawing of the turn being drawn, once, with the copy of it their device sent, kept apart for
     * the moderation (`GameDrawingReport`); when at least two players are guessing, the turn is cancelled once half of
     * them reported it (see `cancelTurn()`). In a two-player game (one guesser), the report is still recorded for
     * moderation without giving a single player a veto to cancel the turn. Returns false when they cannot: not the turn
     * being drawn, its drawer, or already reported.
     */
    public function report(User $user, GameGuessingTurn $turn, UploadedFile $drawing): bool
    {
        return $this->withLock(function () use ($user, $turn, $drawing): bool {
            $current = $this->currentTurn();
            if ($this->isEnded() || $current === null || ! $current->is($turn) || ! $current->isDrawing() || $current->isDrawnBy($user)
                || $this->participationOf($user) === null || $current->reports()->where('reporter_id', $user->getKey())->exists()) {
                return false;
            }
            $extension = $drawing->guessExtension() === 'png' ? 'png' : 'webp';
            $report = new GameDrawingReport([
                'word' => (string) $current->word,
                'drawing_path' => $drawing->storeAs(GameDrawingReport::FOLDER, Str::uuid7().".{$extension}", GameDrawingReport::DISK),
            ]);
            $report->forceFill([
                'game_id' => $this->game_id,
                'game_guessing_turn_id' => $current->getKey(),
                'drawer_id' => $current->drawer_id,
                'reporter_id' => $user->getKey(),
            ])->save();

            $guessingCount = $this->connectedParticipants()->reject(fn (User $player): bool => $current->isDrawnBy($player))->count();
            if ($guessingCount >= 2 && $current->reports()->count() * 2 >= $guessingCount) {
                $this->cancelTurn($current);
                GamePlayUpdated::dispatch($this);
            }

            return true;
        });
    }

    /**
     * The last messages of the chat, oldest first.
     *
     * @return list<array{id: string, user_id: string, user_name?: string, is_spectator?: bool, text: string, sent_at: string}>
     */
    public function recentMessages(bool $withSpectatorComments = false): array
    {
        $messages = Cache::get($this->messagesKey(), []);
        if (! $withSpectatorComments) {
            return $messages;
        }

        return collect([...$messages, ...Cache::get($this->commentsKey(), [])])
            ->sortBy('id')
            ->values()
            ->all();
    }

    public function submitTelephoneStep(User $user, ?string $description, ?UploadedFile $drawing, bool $isReady): bool
    {
        return $this->withLock(fn (): bool => app(TelephoneEngine::class)->submitStep($this, $user, $description, $drawing, $isReady));
    }

    public function unreadyTelephoneStep(User $user): bool
    {
        return $this->withLock(fn (): bool => app(TelephoneEngine::class)->unreadyStep($this, $user));
    }

    public function advanceTelephoneReveal(): bool
    {
        return $this->withLock(fn (): bool => app(TelephoneEngine::class)->advanceReveal($this));
    }

    public function jumpTelephoneReveal(int $chainIndex, int $stepNumber): bool
    {
        return $this->withLock(fn (): bool => app(TelephoneEngine::class)->jumpReveal($this, $chainIndex, $stepNumber));
    }

    public function startNextTelephoneRound(): bool
    {
        return $this->withLock(fn (): bool => app(TelephoneEngine::class)->startNextRound($this));
    }

    public function reportTelephoneStep(User $user, GameTelephoneStep $step): bool
    {
        return $this->withLock(fn (): bool => app(TelephoneEngine::class)->reportStep($this, $user, $step));
    }

    public function voteTelephoneStep(User $user, GameTelephoneStep $step, GameTelephoneVoteValue $value): bool
    {
        return $this->withLock(fn (): bool => app(TelephoneEngine::class)->voteStep($this, $user, $step, $value));
    }

    /**
     * @param  list<int>  $points
     */
    public function submitImpostorStroke(User $user, array $points, int $size): bool
    {
        return $this->withLock(fn (): bool => app(ImpostorEngine::class)->submitStroke($this, $user, $points, $size));
    }

    public function voteImpostor(User $voter, User $accused): bool
    {
        return $this->withLock(fn (): bool => app(ImpostorEngine::class)->vote($this, $voter, $accused));
    }

    public function submitImpostorGuess(User $user, string $guess): bool
    {
        return $this->withLock(fn (): bool => app(ImpostorEngine::class)->submitGuess($this, $user, $guess));
    }

    public function startNextImpostorRound(): bool
    {
        return $this->withLock(fn (): bool => app(ImpostorEngine::class)->startNextRound($this));
    }

    public function reportImpostorRound(User $user, GameImpostorRound $round, ?UploadedFile $drawing): bool
    {
        return $this->withLock(fn (): bool => app(ImpostorEngine::class)->reportRound($this, $user, $round, $drawing));
    }

    public function chooseInterceptTeam(User $user, ?GameTeam $team): bool
    {
        return $this->withLock(fn (): bool => app(InterceptEngine::class)->chooseTeam($this, $user, $team));
    }

    public function randomizeInterceptTeams(): bool
    {
        return $this->withLock(fn (): bool => app(InterceptEngine::class)->randomizeTeams($this));
    }

    public function voteInterceptWord(User $user, string $wordId): bool
    {
        return $this->withLock(fn (): bool => app(InterceptEngine::class)->voteWord($this, $user, $wordId));
    }

    public function addInterceptClue(User $user, string $text): ?GameInterceptClue
    {
        return $this->withLock(fn (): ?GameInterceptClue => app(InterceptEngine::class)->addClue($this, $user, $text));
    }

    public function deleteInterceptClue(User $user, GameInterceptClue $clue): bool
    {
        return $this->withLock(fn (): bool => app(InterceptEngine::class)->deleteClue($this, $user, $clue));
    }

    public function toggleInterceptClueVote(User $user, GameInterceptClue $clue): bool
    {
        return $this->withLock(fn (): bool => app(InterceptEngine::class)->toggleClueVote($this, $user, $clue));
    }

    /**
     * @param  list<string>  $clueIds
     */
    public function reorderInterceptClues(User $user, array $clueIds): bool
    {
        return $this->withLock(fn (): bool => app(InterceptEngine::class)->reorderClues($this, $user, $clueIds));
    }

    public function toggleInterceptReady(User $user): bool
    {
        return $this->withLock(fn (): bool => app(InterceptEngine::class)->toggleReady($this, $user));
    }

    public function proposeInterceptMatch(User $user, string $attackingClueId, string $defendingClueId): ?GameInterceptMatchProposal
    {
        return $this->withLock(fn (): ?GameInterceptMatchProposal => app(InterceptEngine::class)->proposeMatch($this, $user, $attackingClueId, $defendingClueId));
    }

    public function voteInterceptMatch(User $user, GameInterceptMatchProposal $proposal, bool $accept): bool
    {
        return $this->withLock(fn (): bool => app(InterceptEngine::class)->voteMatch($this, $user, $proposal, $accept));
    }

    public function submitInterceptGuess(User $user, string $text): ?GameInterceptGuess
    {
        return $this->withLock(fn (): ?GameInterceptGuess => app(InterceptEngine::class)->submitGuess($this, $user, $text));
    }

    public function voteInterceptGuess(User $user, GameInterceptGuess $guess): bool
    {
        return $this->withLock(fn (): bool => app(InterceptEngine::class)->voteGuess($this, $user, $guess));
    }

    public function validateInterceptGuess(User $user, GameInterceptGuess $guess, bool $accept): bool
    {
        return $this->withLock(fn (): bool => app(InterceptEngine::class)->validateGuess($this, $user, $guess, $accept));
    }

    public function sendInterceptMessage(User $user, string $text): ?GameInterceptMessage
    {
        return $this->withLock(fn (): ?GameInterceptMessage => app(InterceptEngine::class)->sendMessage($this, $user, $text));
    }

    public function startNextInterceptRound(): bool
    {
        return $this->withLock(fn (): bool => app(InterceptEngine::class)->startNextRound($this));
    }

    public function submitChameleonClue(User $user, string $text): bool
    {
        return $this->withLock(fn (): bool => app(ChameleonEngine::class)->submitClue($this, $user, $text));
    }

    public function voteChameleon(User $voter, User $accused): bool
    {
        return $this->withLock(fn (): bool => app(ChameleonEngine::class)->vote($this, $voter, $accused));
    }

    public function submitChameleonGuess(User $user, int $wordIndex): bool
    {
        return $this->withLock(fn (): bool => app(ChameleonEngine::class)->submitGuess($this, $user, $wordIndex));
    }

    public function startNextChameleonRound(): bool
    {
        return $this->withLock(fn (): bool => app(ChameleonEngine::class)->startNextRound($this));
    }

    public function submitCodenamesClue(User $user, string $word, int $count): bool
    {
        return $this->withLock(fn (): bool => app(CodenamesEngine::class)->submitClue($this, $user, $word, $count));
    }

    public function guessCodenamesCard(User $user, int $cardIndex): bool
    {
        return $this->withLock(fn (): bool => app(CodenamesEngine::class)->guessCard($this, $user, $cardIndex));
    }

    public function endCodenamesTurn(User $user): bool
    {
        return $this->withLock(fn (): bool => app(CodenamesEngine::class)->endTurn($this, $user));
    }

    public function startNextCodenamesRound(): bool
    {
        return $this->withLock(fn (): bool => app(CodenamesEngine::class)->startNextRound($this));
    }

    /**
     * The turn being played, or the last one.
     */
    public function currentTurn(): ?GameGuessingTurn
    {
        return $this->turns()->with('guessers')->orderByDesc('number')->first();
    }

    /**
     * The players connected now, in the order of the turns.
     *
     * @return EloquentCollection<int, User>
     */
    public function connectedParticipants(): EloquentCollection
    {
        return $this->participants()
            ->wherePivot('last_seen_at', '>=', now()->subSeconds(self::CONNECTED_SECONDS))
            ->wherePivotNull('excluded_at')
            ->orderByPivot('turn_order')
            ->get();
    }

    public function isConnected(GamePlayParticipant $participation): bool
    {
        return $participation->excluded_at === null && $participation->last_seen_at !== null
            && $participation->last_seen_at->gte(now()->subSeconds(self::CONNECTED_SECONDS));
    }

    public function participationOf(User $user): ?GamePlayParticipant
    {
        return $this->participants()->whereKey($user->getKey())->first()?->participation;
    }

    public function isEnded(): bool
    {
        return $this->status === GamePlayStatus::Ended;
    }

    /**
     * A text as guesses are compared: case, accents and everything but letters and digits ignored.
     */
    public static function normalize(string $text): string
    {
        $normalized = preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($text))) ?? '';

        return $normalized !== '' ? $normalized : Str::lower(trim($text));
    }

    /**
     * Runs the callback on the play locked, refreshed from the database, so that its players' requests, the jobs and
     * the scheduler never act on it at the same time.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    private function withLock(Closure $callback): mixed
    {
        return DB::transaction(function () use ($callback): mixed {
            $fresh = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $this->setRawAttributes($fresh->getAttributes(), sync: true);
            $this->unsetRelations();

            return $callback();
        });
    }

    /**
     * Launches or ends the play, then moves its turns on, as due; returns whether anything changed.
     */
    private function applyRules(): bool
    {
        if ($this->isEnded() || $this->isFrozen()) {
            return false;
        }
        $hasChanged = $this->applyLifecycle();
        if ($this->status !== GamePlayStatus::Playing) {
            return $hasChanged;
        }
        if ($this->isPaused()) {
            if (! $this->isOrganizerAbsent()) {
                return $hasChanged;
            }
            $this->unpause();
            $hasChanged = true;
        }

        if ($this->mode === GameMode::Telephone) {
            return app(TelephoneEngine::class)->advance($this) || $hasChanged;
        }
        if ($this->mode === GameMode::Impostor) {
            return app(ImpostorEngine::class)->advance($this) || $hasChanged;
        }
        if ($this->mode === GameMode::Intercept) {
            return app(InterceptEngine::class)->advance($this) || $hasChanged;
        }
        if ($this->mode === GameMode::Chameleon) {
            return app(ChameleonEngine::class)->advance($this) || $hasChanged;
        }
        if ($this->mode === GameMode::Codenames) {
            return app(CodenamesEngine::class)->advance($this) || $hasChanged;
        }

        return $this->advanceTurns() || $hasChanged;
    }

    /**
     * Ends the play when its game ends by itself, or once its room was deserted for a while after the estimated end of
     * the game, and launches it by itself in time (see `applyAutomaticLaunch()`);
     * returns whether it changed.
     */
    private function applyLifecycle(): bool
    {
        $game = $this->game;
        if (! $game->automaticEndAt()->isFuture()) {
            $this->end(GamePlayEndReason::TimeLimit);

            return true;
        }
        if ($this->endIfDeserted()) {
            return true;
        }
        if ($this->status === GamePlayStatus::Lobby) {
            return $this->applyAutomaticLaunch();
        }

        return false;
    }

    /**
     * Once enough players are connected, the waiting room counts down (`launches_at`) to the moment its play launches
     * by itself: at the scheduled time when the organizer is absent, or AUTOMATIC_START_MINUTES_AFTER after the
     * scheduled time when the organizer is connected. Clears the countdown when fewer than the required players remain.
     */
    private function applyAutomaticLaunch(): bool
    {
        if (! $this->canLaunch()) {
            if ($this->launches_at === null) {
                return false;
            }
            $this->forceFill(['launches_at' => null])->save();

            return true;
        }
        $isOrganizerConnected = in_array($this->game->organizer_id, $this->connectedParticipants()->modelKeys(), true);
        $target = $isOrganizerConnected
            ? $this->game->scheduled_at->copy()->addMinutes(self::AUTOMATIC_START_MINUTES_AFTER)
            : $this->game->scheduled_at->copy();

        if ($this->launches_at === null || ! $this->launches_at->equalTo($target)) {
            if ($target->lte(now())) {
                $this->launch();

                return true;
            }
            $this->forceFill(['launches_at' => $target])->save();
            AdvanceGamePlay::dispatch($this)->delay($target);

            return true;
        }
        if ($this->launches_at->isFuture()) {
            return false;
        }
        $this->launch();

        return true;
    }

    /**
     * Once the estimated end of the game passed, ends the play when its room was deserted, its organizer absent and a
     * single player or none connected, for DESERTED_MINUTES (`deserted_since`); returns whether it ended.
     */
    private function endIfDeserted(): bool
    {
        $isDeserted = ! $this->game->ends_at->isFuture()
            && $this->isOrganizerAbsent()
            && $this->connectedParticipants()->count() <= 1;
        if (! $isDeserted) {
            if ($this->deserted_since !== null) {
                $this->forceFill(['deserted_since' => null])->save();
            }

            return false;
        }
        if ($this->deserted_since === null) {
            $this->forceFill(['deserted_since' => now()])->save();

            return false;
        }
        if ($this->deserted_since->lte(now()->subMinutes(self::DESERTED_MINUTES))) {
            $this->end(GamePlayEndReason::Deserted);

            return true;
        }

        return false;
    }

    /**
     * Ends the pause: the deadlines of the turn move by the time it stood still, so that the turn goes on with the
     * time it had left (the letters revealed and the points following), and the jobs waiting for them are dispatched
     * again.
     */
    private function unpause(): void
    {
        $since = $this->paused_at;
        $pausedFor = (int) $since->diffInMilliseconds(now(), absolute: true);
        $this->refreshPausedParticipants($since);
        $this->forceFill(['paused_at' => null])->save();
        if (! $this->isFrozen()) {
            $this->shiftDeadlines($pausedFor);
        }
    }

    /**
     * Adds time (in seconds) to the current turn, phase, or lobby launch countdown and notifies the room.
     */
    public function addTime(int $seconds): bool
    {
        return $this->withLock(function () use ($seconds): bool {
            if ($this->isEnded() || $seconds <= 0) {
                return false;
            }
            $this->shiftDeadlines($seconds * 1000);
            GamePlayUpdated::dispatch($this);

            return true;
        });
    }

    private function shiftDeadlines(int $pausedFor): void
    {
        if ($this->status === GamePlayStatus::Lobby) {
            if ($this->launches_at !== null) {
                $launchesAt = $this->launches_at->copy()->addMilliseconds($pausedFor);
                $game = $this->game;
                $game->forceFill([
                    'scheduled_at' => $game->scheduled_at->copy()->addMilliseconds($pausedFor),
                    'ends_at' => $game->ends_at->copy()->addMilliseconds($pausedFor),
                ])->save();
                $this->forceFill(['launches_at' => $launchesAt])->save();
                if ($launchesAt->isFuture()) {
                    AdvanceGamePlay::dispatch($this)->delay($launchesAt);
                }
            }

            return;
        }
        if ($this->mode === GameMode::Telephone) {
            app(TelephoneEngine::class)->unpause($this, $pausedFor);

            return;
        }
        if ($this->mode === GameMode::Impostor) {
            app(ImpostorEngine::class)->unpause($this, $pausedFor);

            return;
        }
        if ($this->mode === GameMode::Intercept) {
            app(InterceptEngine::class)->unpause($this, $pausedFor);

            return;
        }
        if ($this->mode === GameMode::Chameleon) {
            app(ChameleonEngine::class)->unpause($this, $pausedFor);

            return;
        }
        if ($this->mode === GameMode::Codenames) {
            app(CodenamesEngine::class)->unpause($this, $pausedFor);

            return;
        }
        $turn = $this->currentTurn();
        if ($turn === null) {
            return;
        }
        $shifted = collect(['choosing_ends_at', 'started_at', 'ends_at', 'ended_at'])
            ->filter(fn (string $attribute): bool => $turn->{$attribute} !== null)
            ->mapWithKeys(fn (string $attribute): array => [$attribute => $turn->{$attribute}->copy()->addMilliseconds($pausedFor)])
            ->all();
        $turn->update($shifted);
        $deadlines = match (true) {
            $turn->isChoosing() => [$turn->choosing_ends_at],
            $turn->isDrawing() => [...$turn->revealTimes(), $turn->ends_at],
            default => [$turn->ended_at->copy()->addSeconds(self::PAUSE_SECONDS)],
        };
        foreach ($deadlines as $deadline) {
            if ($deadline->isFuture()) {
                AdvanceGamePlay::dispatch($this)->delay($deadline);
            }
        }
    }

    /**
     * Refreshes `last_seen_at` for participants who were connected when the play paused (`$since`), so they do not
     * count as absent immediately when the play resumes.
     */
    private function refreshPausedParticipants(Carbon $since): void
    {
        DB::table('game_play_participants')
            ->where('game_play_id', $this->getKey())
            ->whereNull('excluded_at')
            ->where('last_seen_at', '>=', $since->copy()->subSeconds(self::CONNECTED_SECONDS))
            ->update(['last_seen_at' => now()]);
    }

    /**
     * Resets `paused_at` to `now()` after a turn ends while paused, so resuming later only shifts the new ended phase
     * by the time elapsed since it ended.
     */
    private function syncPausedTimestamp(): void
    {
        $now = now();
        $updates = [];
        if ($this->paused_at !== null) {
            $this->refreshPausedParticipants($this->paused_at);
            $updates['paused_at'] = $now;
        }
        if ($this->frozen_at !== null) {
            $this->refreshPausedParticipants($this->frozen_at);
            $updates['frozen_at'] = $now;
        }
        if ($updates !== []) {
            $this->forceFill($updates)->save();
        }
    }

    public function isOrganizerAbsent(): bool
    {
        $participation = $this->participants()->whereKey($this->game->organizer_id)->first()?->participation;

        return $participation?->last_seen_at === null || $participation->last_seen_at->lt(now()->subSeconds(self::ORGANIZER_ABSENT_SECONDS));
    }

    private function launch(): void
    {
        $this->forceFill(['status' => GamePlayStatus::Playing, 'launches_at' => null, 'started_at' => now()])->save();
        if ($this->mode === GameMode::Telephone) {
            app(TelephoneEngine::class)->startRound($this);

            return;
        }
        if ($this->mode === GameMode::Impostor) {
            app(ImpostorEngine::class)->startRound($this);

            return;
        }
        if ($this->mode === GameMode::Intercept) {
            app(InterceptEngine::class)->assignMissingTeams($this);
            app(InterceptEngine::class)->startRound($this);

            return;
        }
        if ($this->mode === GameMode::Chameleon) {
            app(ChameleonEngine::class)->startRound($this);

            return;
        }
        if ($this->mode === GameMode::Codenames) {
            app(InterceptEngine::class)->assignMissingTeams($this);
            app(CodenamesEngine::class)->startRound($this);

            return;
        }
        $this->startTurn();
    }

    /**
     * Ends the current turn when due, picks the word of a drawer who did not, reveals the letters due, and starts the
     * next turn once the word was shown; returns whether anything changed.
     */
    private function advanceTurns(): bool
    {
        $turn = $this->currentTurn();
        if ($turn === null || ($turn->isEnded() && now()->gte($turn->ended_at->copy()->addSeconds(self::PAUSE_SECONDS)))) {
            return $this->startTurn();
        }
        if ($turn->isEnded()) {
            return false;
        }
        if (! $this->isDrawerConnected($turn)) {
            $this->endTurn($turn, GameGuessingTurnEndReason::DrawerLeft);

            return true;
        }
        if ($turn->isChoosing()) {
            if (now()->lt($turn->choosing_ends_at)) {
                return false;
            }
            $this->startDrawing($turn, $this->words()->whereKey($turn->choices ?? [])->inRandomOrder()->firstOrFail());

            return true;
        }
        if (now()->gte($turn->ends_at)) {
            $this->endTurn($turn, GameGuessingTurnEndReason::TimeUp);

            return true;
        }
        $dueRevealCount = $turn->dueRevealCount();
        if ($dueRevealCount > $turn->revealed_count) {
            $turn->update(['revealed_count' => $dueRevealCount]);

            return true;
        }

        return false;
    }

    private function isDrawerConnected(GameGuessingTurn $turn): bool
    {
        return $turn->drawer_id !== null && $this->connectedParticipants()->contains('id', $turn->drawer_id);
    }

    /**
     * The connected players who can take a turn drawing: only the organizer when the room asks for it, otherwise
     * everyone connected.
     *
     * @param  EloquentCollection<int, User>  $connected
     * @return EloquentCollection<int, User>
     */
    private function eligibleDrawers(EloquentCollection $connected): EloquentCollection
    {
        if (! $this->only_organizer_draws) {
            return $connected;
        }

        return $connected->filter(fn (User $user): bool => $this->game->isOrganizedBy($user))->values();
    }

    /**
     * Gives the next turn to the connected eligible drawer after the last drawer in the order of the turns, offering
     * them the words not offered yet (at random) or, once all were, those offered the longest ago; waits while fewer
     * than two players are connected or no eligible drawer is connected. Returns whether a turn started.
     */
    private function startTurn(): bool
    {
        $connected = $this->connectedParticipants();
        $drawers = $this->eligibleDrawers($connected);
        if ($connected->count() < self::MIN_PLAYERS || $drawers->isEmpty()) {
            return false;
        }
        $lastTurn = $this->turns()->orderByDesc('number')->first();
        $lastOrder = $lastTurn?->drawer_id === null ? 0 : ($this->participants()->whereKey($lastTurn->drawer_id)->first()?->participation->turn_order ?? 0);
        $drawer = $drawers->first(fn (User $user): bool => $user->participation->turn_order > $lastOrder) ?? $drawers->first();

        $choices = $this->words()
            ->orderByRaw('offered_at is not null')
            ->orderBy('offered_at')
            ->inRandomOrder()
            ->limit(max(1, $this->word_choices))
            ->pluck('id');
        if ($choices->isEmpty()) {
            return false;
        }
        $this->words()->whereKey($choices)->update(['offered_at' => now()]);

        $turn = $this->turns()->create([
            'number' => ($lastTurn->number ?? 0) + 1,
            'drawer_id' => $drawer->getKey(),
            'status' => GameGuessingTurnStatus::Choosing,
            'choices' => $choices->all(),
            'choosing_ends_at' => now()->addSeconds($this->choosing_seconds),
        ]);
        if ($this->word_choices === 0) {
            $this->startDrawing($turn, $this->words()->findOrFail($choices->first()));

            return true;
        }
        AdvanceGamePlay::dispatch($this)->delay($turn->choosing_ends_at);

        return true;
    }

    /**
     * The drawer draws the word: some of its letters are chosen to be revealed as time goes by, always leaving one hidden, and its first letter
     * is shown from the start when the room asks for it (a word of a single letter keeps it hidden).
     */
    private function startDrawing(GameGuessingTurn $turn, GamePlayWord $word): void
    {
        $positions = collect(mb_str_split($word->name))
            ->filter(fn (string $character): bool => GameGuessingTurn::isGuessedCharacter($character))
            ->keys();
        $firstLetterPosition = $this->shows_first_letter && $positions->count() > 1 ? $positions->shift() : null;
        $turn->update([
            'status' => GameGuessingTurnStatus::Drawing,
            'word' => $word->name,
            'word_group_name' => $word->word_group_name,
            'first_letter_position' => $firstLetterPosition,
            'revealed_positions' => $positions->shuffle()->take(min($this->revealed_letters, max(0, $positions->count() - 1)))->values()->all(),
            'started_at' => now(),
            'ends_at' => now()->addSeconds($this->turn_seconds),
        ]);
        foreach ([...$turn->revealTimes(), $turn->ends_at] as $deadline) {
            AdvanceGamePlay::dispatch($this)->delay($deadline);
        }
    }

    /**
     * Gives the guesser their points, from the most at the start of the turn to the fewest at its end, and ends the turn
     * once every connected player found the word.
     */
    private function recordGuess(GameGuessingTurn $turn, User $user): int
    {
        $duration = max(1, $turn->ends_at->getTimestamp() - $turn->started_at->getTimestamp());
        $now = now();
        $left = min($duration, max(0, $turn->ends_at->getTimestamp() - $now->getTimestamp()));
        $points = self::MIN_GUESS_POINTS + (int) round((self::MAX_GUESS_POINTS - self::MIN_GUESS_POINTS) * $left / $duration);

        $turn->guessers()->attach($user->getKey(), ['points' => $points]);
        $this->addPoints($user->getKey(), $points);
        $turn->load('guessers');

        $guesserIds = $turn->guessers->modelKeys();
        $stillGuessing = $this->connectedParticipants()
            ->reject(fn (User $player): bool => $turn->isDrawnBy($player) || in_array($player->getKey(), $guesserIds, true));
        if ($stillGuessing->isEmpty()) {
            $this->endTurn($turn, GameGuessingTurnEndReason::AllGuessed);
        }

        return $points;
    }

    /**
     * Ends the turn, showing its word to everyone; the drawer scores the average of the points of the players who could
     * guess (the connected ones and those who found it), so that a drawing found by everyone fast is worth the most,
     * except when only the organizer draws (in which case the organizer scores 0).
     */
    private function endTurn(GameGuessingTurn $turn, GameGuessingTurnEndReason $reason): void
    {
        $guessers = $turn->guessers;
        $guessingIds = $this->connectedParticipants()->modelKeys();
        $eligibleCount = collect($guessingIds)->merge($guessers->modelKeys())->unique()
            ->reject(fn (string $userId): bool => $userId === $turn->drawer_id)
            ->count();
        $drawerPoints = $this->only_organizer_draws || $guessers->isEmpty() || $eligibleCount === 0
            ? 0
            : (int) round($guessers->sum(fn (User $guesser): int => $guesser->guess->points) / $eligibleCount);

        $turn->update([
            'status' => GameGuessingTurnStatus::Ended,
            'ended_at' => now(),
            'end_reason' => $reason,
            'drawer_points' => $drawerPoints,
        ]);
        if ($drawerPoints > 0 && $turn->drawer_id !== null) {
            $this->addPoints($turn->drawer_id, $drawerPoints);
        }
        if ($reason !== GameGuessingTurnEndReason::PlayEnded) {
            $this->syncPausedTimestamp();
            AdvanceGamePlay::dispatch($this)->delay($turn->ended_at->copy()->addSeconds(self::PAUSE_SECONDS));
        }
    }

    /**
     * Cancels a turn whose drawing was reported: the players who found its word lose the points they scored, its drawer
     * scores none, and its drawing stays out of the gallery.
     */
    private function cancelTurn(GameGuessingTurn $turn): void
    {
        foreach ($turn->guessers as $guesser) {
            DB::table('game_play_participants')
                ->where('game_play_id', $this->getKey())
                ->where('user_id', $guesser->getKey())
                ->decrement('score', $guesser->guess->points);
        }
        $turn->guessers()->detach();
        $turn->update([
            'status' => GameGuessingTurnStatus::Ended,
            'ended_at' => now(),
            'end_reason' => GameGuessingTurnEndReason::Reported,
            'drawer_points' => 0,
        ]);
        $turn->setRelation('guessers', new EloquentCollection);
        $this->syncPausedTimestamp();
        AdvanceGamePlay::dispatch($this)->delay($turn->ended_at->copy()->addSeconds(self::PAUSE_SECONDS));
    }

    /**
     * Ends the play and its current turn, and forgets its words and chat. The game ends with it unless it already
     * ended, so that it is over everywhere (status, lists, registrations). Once a play launched ends, unless the game is
     * cancelled, its players are told that its ranking and gallery are on the page of the game.
     */
    private function end(GamePlayEndReason $reason): void
    {
        if ($this->mode === GameMode::Telephone) {
            app(TelephoneEngine::class)->endActiveRound($this);
        } elseif ($this->mode === GameMode::Impostor) {
            app(ImpostorEngine::class)->endActiveRound($this);
        } else {
            $turn = $this->currentTurn();
            if ($turn !== null && ! $turn->isEnded()) {
                $this->endTurn($turn, GameGuessingTurnEndReason::PlayEnded);
            }
        }
        $this->forceFill([
            'status' => GamePlayStatus::Ended,
            'ended_at' => now(),
            'end_reason' => $reason,
            'deserted_since' => null,
            'launches_at' => null,
            'paused_at' => null,
            'frozen_at' => null,
        ])->save();
        $game = $this->game;
        if ($game->ended_at === null) {
            $game->forceFill(['ended_at' => $this->ended_at])->save();
        }
        if ($this->started_at !== null && ! $game->isCancelled()) {
            Notification::send($game->playersToNotify(withOrganizer: true), new GameResults($game));
        }
        $this->words()->delete();
        Cache::forget($this->messagesKey());
    }

    /**
     * Tells the room the spectator watches it (read-only, every few seconds); the room learns it when they arrive,
     * unless they are one of its players (watching on another screen), who are never listed among its spectators.
     */
    public function markWatching(User $user): void
    {
        $this->withLock(function () use ($user): void {
            $spectating = $this->spectators()->whereKey($user->getKey())->first()?->spectating;
            if ($spectating === null) {
                $this->spectators()->attach($user->getKey(), ['last_seen_at' => now(), 'is_read_only' => false]);
            } else {
                $this->spectators()->updateExistingPivot($user->getKey(), ['last_seen_at' => now(), 'is_read_only' => false]);
            }
            if (! $this->isWatching($spectating) && $this->participationOf($user) === null) {
                GamePlayUpdated::dispatch($this);
            }
        });
    }

    /**
     * The spectator stopped watching (closed or reloaded their page): they stay listed for a few more seconds, in which
     * a reloaded page comes back, then the room is told.
     */
    public function stopWatching(User $user): void
    {
        $this->withLock(function () use ($user): void {
            $spectating = $this->spectators()->whereKey($user->getKey())->first()?->spectating;
            if (! $this->isWatching($spectating)) {
                return;
            }
            $leavesAt = now()->subSeconds(self::CONNECTED_SECONDS - self::LEAVING_GRACE_SECONDS);
            if ($spectating->last_seen_at->gt($leavesAt)) {
                $this->spectators()->updateExistingPivot($user->getKey(), ['last_seen_at' => $leavesAt]);
            }
            AdvanceGamePlay::dispatch($this, announcesPresence: true)->delay(now()->addSeconds(self::LEAVING_GRACE_SECONDS + 1));
        });
    }

    /**
     * The spectators watching now, in order of arrival: neither excluded nor players of the room.
     *
     * @return EloquentCollection<int, User>
     */
    public function watchingSpectators(): EloquentCollection
    {
        return $this->spectators()
            ->wherePivot('last_seen_at', '>=', now()->subSeconds(self::CONNECTED_SECONDS))
            ->wherePivotNull('excluded_at')
            ->whereNotIn('users.id', $this->participants()->allRelatedIds())
            ->orderByPivot('created_at')
            ->get();
    }

    /**
     * The organizer excludes a spectator from the room at once: they never watch it again, but still play it when
     * registered. Never once the play is over, nor a user who is not watching it as a spectator: returns false then.
     */
    public function excludeSpectatorBy(User $user, User $target): bool
    {
        return $this->withLock(function () use ($user, $target): bool {
            $spectating = $this->spectators()->whereKey($target->getKey())->first()?->spectating;
            if ($this->isEnded() || ! $this->game->isOrganizedBy($user) || $spectating === null || $spectating->excluded_at !== null
                || $this->participationOf($target) !== null) {
                return false;
            }
            $this->spectators()->updateExistingPivot($target->getKey(), ['excluded_at' => now(), 'last_seen_at' => null]);
            GamePlayUpdated::dispatch($this);

            return true;
        });
    }

    public function hasExcludedSpectator(User $user): bool
    {
        return $this->spectators()->whereKey($user->getKey())->wherePivotNotNull('excluded_at')->exists();
    }

    /**
     * A comment of a spectator: in the chat of everyone while the room waits for its play or the play is paused,
     * otherwise for the other spectators only (`GameSpectatorCommentSent`). While the play is paused, a comment that
     * would be a guess (the word, or one letter off), as a player could write from a screen watching the room, is only
     * shown to its author, as if sent, so that the players do not see it.
     *
     * @return array{outcome: GuessOutcome}
     */
    public function comment(User $user, string $text): array
    {
        return $this->withLock(function () use ($user, $text): array {
            if ($this->status === GamePlayStatus::Lobby) {
                $this->postMessage($user, $text, isSpectator: true);

                return ['outcome' => GuessOutcome::Sent];
            }
            if ($this->mode === GameMode::Telephone && $this->currentTelephoneRound()?->isRevealing() === true) {
                $this->postMessage($user, $text, isSpectator: true);

                return ['outcome' => GuessOutcome::Sent];
            }
            if ($this->mode === GameMode::Impostor && $this->currentImpostorRound()?->isRevealing() === true) {
                $this->postMessage($user, $text, isSpectator: true);

                return ['outcome' => GuessOutcome::Sent];
            }
            if ($this->isPaused()) {
                if ($this->mode === GameMode::Impostor) {
                    $round = $this->currentImpostorRound();
                    if ($round !== null && ! $round->isRevealing() && ! $round->isEnded() && str_contains(self::normalize($text), self::normalize($round->word))) {
                        return ['outcome' => GuessOutcome::Hidden];
                    }
                }
                $turn = $this->currentTurn();
                if ($turn !== null && $turn->isDrawing()) {
                    $guess = self::normalize($text);
                    $word = self::normalize((string) $turn->word);
                    if (str_contains($guess, $word) || (mb_strlen($word) >= 3 && levenshtein($guess, $word) === 1)) {
                        return ['outcome' => GuessOutcome::Hidden];
                    }
                }
                $this->postMessage($user, $text, isSpectator: true);

                return ['outcome' => GuessOutcome::Sent];
            }
            $comment = $this->messageOf($user, $text, isSpectator: true);
            $comments = [...Cache::get($this->commentsKey(), []), $comment];
            Cache::put($this->commentsKey(), array_slice($comments, -self::KEPT_MESSAGES), now()->addHours(self::CACHED_MESSAGES_HOURS));
            GameSpectatorCommentSent::dispatch($this, $comment);

            return ['outcome' => GuessOutcome::Sent];
        });
    }

    private function isWatching(?GamePlaySpectator $spectating): bool
    {
        return $spectating !== null
            && $spectating->excluded_at === null
            && $spectating->last_seen_at !== null
            && $spectating->last_seen_at->gte(now()->subSeconds(self::CONNECTED_SECONDS));
    }

    private function addPoints(string $userId, int $points): void
    {
        DB::table('game_play_participants')
            ->where('game_play_id', $this->getKey())
            ->where('user_id', $userId)
            ->increment('score', $points);
    }

    /**
     * Shows the message to the room and keeps it among the last ones, for the players entering it.
     */
    private function postMessage(User $user, string $text, bool $isSpectator = false): void
    {
        $message = $this->messageOf($user, $text, $isSpectator);
        $messages = [...$this->recentMessages(), $message];
        Cache::put($this->messagesKey(), array_slice($messages, -self::KEPT_MESSAGES), now()->addHours(self::CACHED_MESSAGES_HOURS));
        GameChatMessageSent::dispatch($this, $message);
    }

    /**
     * A message of the chat, named after its author, as a spectator may not be among the players.
     *
     * @return array{id: string, user_id: string, user_name: string, is_spectator: bool, text: string, sent_at: string}
     */
    private function messageOf(User $user, string $text, bool $isSpectator): array
    {
        return [
            'id' => (string) Str::uuid7(),
            'user_id' => $user->getKey(),
            'user_name' => $user->name,
            'is_spectator' => $isSpectator,
            'text' => $text,
            'sent_at' => now()->toIso8601String(),
        ];
    }

    private function commentsKey(): string
    {
        return "game-plays.{$this->getKey()}.comments";
    }

    private function messagesKey(): string
    {
        return "game-plays.{$this->getKey()}.messages";
    }

    /**
     * The words the play may offer, from the game's groups the organizer sees, with the name of their group.
     *
     * @return Collection<int, array{name: string, word_group_name: string}>
     */
    private function wordsOf(Game $game): Collection
    {
        $wordGroups = $game->wordGroups()->get()->keyBy('id');
        $words = Word::query()
            ->forExport()
            ->whereIn('words.word_group_id', $wordGroups->keys())
            ->get()
            ->when($game->score_threshold !== null, fn (EloquentCollection $words) => $words->filter(fn (Word $word): bool => $word->score > $game->score_threshold))
            ->map(fn (Word $word): array => ['name' => $word->name, 'word_group_name' => $wordGroups[$word->word_group_id]->name])
            ->values();
        $words = $words->unique(fn (array $word): string => mb_strtolower($word['name']))->values();

        return collect($words->all());
    }
}
