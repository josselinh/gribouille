<?php

namespace App\Models;

use App\Enums\GameInterceptClueRevealMode;
use App\Enums\GameMode;
use App\Enums\GamePlayEndReason;
use App\Enums\GamePlayStatus;
use App\Enums\GameReminderTime;
use App\Enums\GameStatus;
use App\Enums\Locale;
use App\Enums\Visibility;
use App\Events\GamePlayUpdated;
use App\Jobs\NotifyGameAlerts;
use App\Models\Builders\GameBuilder;
use App\Models\Concerns\HasGeneratedTitle;
use App\Models\Concerns\HasLanguage;
use App\Notifications\Games\GameCancelled;
use App\Notifications\Games\GameDeleted;
use App\Notifications\Games\GameFull;
use App\Notifications\Games\GameOrganizerTransferred;
use App\Notifications\Games\GameRegistered;
use Carbon\CarbonImmutable;
use Database\Factories\GameFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * A game prepared by its organizer: a title, a language, and the groups in that language its words come
 * from (only the organizer needs to see them, to export the words; a group deleted or no longer visible is just left
 * out). A public game is seen by everyone; a private one by its organizer and its share list (its viewers: the users who
 * opened its share link, which the organizer can replace so that it stops working, and its players when it became
 * private), registered or not: the organizer takes it away from any of them. The users who see the game register while seats are left, until the game ends; the organizer is registered from the start and takes a seat. The
 * game is played in a place chosen when it is planned (`location`): on Skribbl.io or another site, the organizer
 * publishes the link of the room when planning it or later, and only the players see it, from shortly before the game
 * (see LINK_OPENS_MINUTES_BEFORE). Its words are exported with the settings chosen when it was planned
 * (EXPORT_SETTINGS); on Gribouille, its room (`play`) takes them, with the settings of the room (ROOM_SETTINGS), when
 * it opens. Its place and those settings change until shortly before it starts (`hasLockedRules()`).
 *
 * Its organizer edits its title, visibility, number of seats (never below the players registered) and text, but its
 * dates never change: to change them, the organizer reschedules the game, which cancels it and creates another one
 * (`rescheduled_to_id`).
 *
 * Its end (`ends_at`) is an estimate: the game is over once its organizer ends it (`ended_at`, see `end()`), or
 * AUTOMATIC_END_HOURS_AFTER hours after its estimated end. Its organizer is told once when it goes past its estimated
 * end (`overtime_notified_at`, see `SendGameOvertimeNotices`).
 *
 * @property string $title
 * @property Visibility $visibility
 * @property ?string $share_token
 * @property Carbon $scheduled_at
 * @property Carbon $ends_at
 * @property ?Carbon $ended_at
 * @property ?Carbon $overtime_notified_at
 * @property string $timezone
 * @property int $capacity
 * @property ?string $description
 * @property GameMode $mode
 * @property ?int $score_threshold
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
 * @property int $guess_vote_seconds
 * @property int $intercept_rounds
 * @property int $intercept_clues_count
 * @property int $intercept_max_guesses
 * @property GameInterceptClueRevealMode $intercept_clue_reveal_mode
 * @property int $intercept_guessers_per_team
 * @property ?int $intercept_choosing_seconds
 * @property ?int $intercept_writing_seconds
 * @property ?int $intercept_comparing_seconds
 * @property ?int $intercept_guessing_seconds
 * @property int $mimic_grid_size
 * @property int $mimic_clue_laps
 * @property ?int $mimic_clue_seconds
 * @property ?int $mimic_voting_seconds
 * @property ?int $mimic_guessing_seconds
 * @property int $spygrid_grid_size
 * @property ?int $spygrid_clue_seconds
 * @property ?int $spygrid_guessing_seconds
 * @property ?Carbon $cancelled_at
 * @property ?string $rescheduled_to_id
 * @property ?Carbon $registrations_digest_sent_at
 * @property string $organizer_id
 */
#[Fillable(['title', 'visibility', 'scheduled_at', 'ends_at', 'timezone', 'capacity', 'description', 'mode', 'score_threshold', 'turn_seconds', 'choosing_seconds', 'word_choices', 'revealed_letters', 'shows_first_letter', 'shows_word_group', 'only_organizer_draws', 'description_seconds', 'max_chain_steps', 'impostor_laps', 'voting_seconds', 'guessing_seconds', 'guess_vote_seconds', 'intercept_rounds', 'intercept_clues_count', 'intercept_max_guesses', 'intercept_clue_reveal_mode', 'intercept_guessers_per_team', 'intercept_choosing_seconds', 'intercept_writing_seconds', 'intercept_comparing_seconds', 'intercept_guessing_seconds', 'mimic_grid_size', 'mimic_clue_laps', 'mimic_clue_seconds', 'mimic_voting_seconds', 'mimic_guessing_seconds', 'spygrid_grid_size', 'spygrid_clue_seconds', 'spygrid_guessing_seconds'])]
#[UseEloquentBuilder(GameBuilder::class)]
class Game extends Model
{
    /** @use HasFactory<GameFactory> */
    use HasFactory, HasGeneratedTitle, HasLanguage, HasUuids;

    public const int MIN_CAPACITY = 2;

    /** Skribbl.io's limit of players in a private room. */
    public const int MAX_CAPACITY = 20;

    /** Highest score threshold: words scored at or below it are left out of the room's words. */
    public const int MAX_SCORE_THRESHOLD = -1;

    /** Lowest score threshold, as a distance below zero. */
    public const int MAX_SCORE_THRESHOLD_DISTANCE = 1000;

    /** Word filtering settings kept for a game played on Gribouille. */
    public const array WORD_SETTINGS = ['score_threshold'];

    /** The settings of the room of a game played on Gribouille (see GamePlay). */
    public const array ROOM_SETTINGS = ['mode', 'turn_seconds', 'choosing_seconds', 'word_choices', 'revealed_letters', 'shows_first_letter', 'shows_word_group', 'only_organizer_draws', 'description_seconds', 'max_chain_steps', 'impostor_laps', 'voting_seconds', 'guessing_seconds', 'guess_vote_seconds', 'intercept_rounds', 'intercept_clues_count', 'intercept_max_guesses', 'intercept_clue_reveal_mode', 'intercept_guessers_per_team', 'intercept_choosing_seconds', 'intercept_writing_seconds', 'intercept_comparing_seconds', 'intercept_guessing_seconds', 'mimic_grid_size', 'mimic_clue_laps', 'mimic_clue_seconds', 'mimic_voting_seconds', 'mimic_guessing_seconds', 'spygrid_grid_size', 'spygrid_clue_seconds', 'spygrid_guessing_seconds'];

    public const int MIN_DURATION_MINUTES = 15;

    public const int MAX_DURATION_MINUTES = 240;

    /** How long ago a game being planned can start, so that one planned to start now is accepted once the form is sent. */
    public const int START_GRACE_MINUTES = 5;

    /** How far ahead a game can be planned. */
    public const int MAX_MONTHS_AHEAD = 3;

    /** How many games to come (neither cancelled nor over) a user can organize at once. */
    public const int MAX_UPCOMING_PER_ORGANIZER = 5;

    public const int DESCRIPTION_MAX_LENGTH = 500;

    public const int TITLE_MAX_LENGTH = 80;

    /** How many groups the words of a game come from, at most. */
    public const int MAX_WORD_GROUPS = 50;

    /**
     * How long before the start the game's rules no longer change (`GamePlay::OPENS_MINUTES_BEFORE`).
     */
    public const int LINK_OPENS_MINUTES_BEFORE = 10;

    /**
     * The reminder a player gets before the game unless they choose another one or none (`game_registrations.reminder`,
     * see `SendGameReminders`), its organizer included.
     */
    public const GameReminderTime DEFAULT_REMINDER = GameReminderTime::Hour;

    /**
     * The defaults of the database: a game played on Skribbl.io, its words separated by commas, and the settings of a
     * room on Gribouille.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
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
        'guess_vote_seconds' => 30,
        'intercept_rounds' => 3,
        'intercept_clues_count' => 3,
        'intercept_max_guesses' => 3,
        'intercept_clue_reveal_mode' => 'one_by_one',
        'intercept_guessers_per_team' => 1,
        'intercept_choosing_seconds' => 30,
        'intercept_writing_seconds' => 120,
        'intercept_comparing_seconds' => 60,
        'intercept_guessing_seconds' => 60,
        'mimic_grid_size' => 16,
        'mimic_clue_laps' => 1,
        'mimic_clue_seconds' => 45,
        'mimic_voting_seconds' => 60,
        'mimic_guessing_seconds' => 30,
        'spygrid_grid_size' => 25,
        'spygrid_clue_seconds' => 90,
        'spygrid_guessing_seconds' => 120,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'ends_at' => 'datetime',
            'ended_at' => 'datetime',
            'overtime_notified_at' => 'datetime',
            'capacity' => 'integer',
            'visibility' => Visibility::class,
            'mode' => GameMode::class,
            'score_threshold' => 'integer',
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
            'guess_vote_seconds' => 'integer',
            'intercept_rounds' => 'integer',
            'intercept_clues_count' => 'integer',
            'intercept_max_guesses' => 'integer',
            'intercept_clue_reveal_mode' => GameInterceptClueRevealMode::class,
            'intercept_guessers_per_team' => 'integer',
            'intercept_choosing_seconds' => 'integer',
            'intercept_writing_seconds' => 'integer',
            'intercept_comparing_seconds' => 'integer',
            'intercept_guessing_seconds' => 'integer',
            'mimic_grid_size' => 'integer',
            'mimic_clue_laps' => 'integer',
            'mimic_clue_seconds' => 'integer',
            'mimic_voting_seconds' => 'integer',
            'mimic_guessing_seconds' => 'integer',
            'spygrid_grid_size' => 'integer',
            'spygrid_clue_seconds' => 'integer',
            'spygrid_guessing_seconds' => 'integer',
            'cancelled_at' => 'datetime',
            'registrations_digest_sent_at' => 'datetime',
        ];
    }

    /**
     * The groups the words of the game come from, in its language.
     *
     * @return BelongsToMany<WordGroup, $this>
     */
    public function wordGroups(): BelongsToMany
    {
        return $this->belongsToMany(WordGroup::class);
    }

    /**
     * The share list of the private game: the users who see it besides its organizer, registered or not.
     *
     * @return BelongsToMany<User, $this>
     */
    public function viewers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'game_viewers')->withTimestamps();
    }

    /**
     * A game becoming private shares itself with its players, so that they keep seeing it.
     */
    protected static function booted(): void
    {
        static::updated(function (self $game): void {
            if ($game->wasChanged('visibility') && $game->isPrivate()) {
                $game->shareWithPlayers();
            }
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    /**
     * The room of a game played on Gribouille, once opened, and its play.
     *
     * @return HasOne<GamePlay, $this>
     */
    public function play(): HasOne
    {
        return $this->hasOne(GamePlay::class);
    }

    /**
     * The game replacing this one, when it was rescheduled.
     *
     * @return BelongsTo<Game, $this>
     */
    public function rescheduledTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rescheduled_to_id');
    }

    /**
     * Every registered user, the organizer included.
     *
     * @return BelongsToMany<User, $this, GameRegistration, 'registration'>
     */
    public function players(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'game_registrations')
            ->using(GameRegistration::class)
            ->as('registration')
            ->withPivot(['reminder', 'day_reminder_sent_at', 'hour_reminder_sent_at', 'digest_sent_at'])
            ->withTimestamps();
    }

    /**
     * Plans a game on these groups, in their language, organized by the user, who is registered for it with the
     * default reminder (DEFAULT_REMINDER, which they change like any player). Without a title, it gets a generated one
     * (generatedTitle()).
     *
     * @param  array<string, mixed>  $attributes  its details (see ScheduleGameRequest), place, link and export settings
     * @param  iterable<string>  $wordGroupIds
     */
    public static function plan(User $organizer, Locale $language, iterable $wordGroupIds, array $attributes): self
    {
        return DB::transaction(function () use ($organizer, $language, $wordGroupIds, $attributes): self {
            $wordGroupIds = collect($wordGroupIds)->unique()->values()->all();
            $game = (new self)->fill($attributes);
            if (blank($game->title)) {
                $wordGroups = WordGroup::query()->whereKey($wordGroupIds)->withCount('words')->get();
                $game->title = self::generatedTitle($language, $game->scheduled_at, $game->timezone, $wordGroups);
            }
            $game->forceFill(['organizer_id' => $organizer->getKey(), 'language' => $language])->save();
            $game->wordGroups()->attach($wordGroupIds);
            $game->players()->attach($organizer->getKey(), ['reminder' => self::DEFAULT_REMINDER]);

            NotifyGameAlerts::dispatch($game)->afterCommit();

            return $game;
        });
    }

    /**
     * Edits the title, description and optionally visibility of a game in any state, without telling its players. An
     * empty title is generated again (generatedTitle()).
     *
     * @param  array<string, mixed>  $attributes  see UpdateGameDetailsRequest
     */
    public function editDetails(array $attributes): void
    {
        if (blank($attributes['title'] ?? null)) {
            $attributes['title'] = self::generatedTitle(
                $this->language,
                $this->scheduled_at,
                $this->timezone,
                $this->wordGroups()->withCount('words')->get(),
            );
        }

        $this->update($attributes);
    }

    /**
     * Edits the details and rules of a game before it ends, without telling its players. An empty title is generated
     * again (generatedTitle()). Its organizer is told again when it goes past a new estimated end.
     *
     * @param  array<string, mixed>  $attributes  see UpdateGameRequest
     */
    public function edit(array $attributes): void
    {
        if (blank($attributes['title'] ?? null)) {
            $attributes['title'] = self::generatedTitle(
                $this->language,
                $attributes['scheduled_at'] ?? $this->scheduled_at,
                $attributes['timezone'] ?? $this->timezone,
                $this->wordGroups()->withCount('words')->get(),
            );
        }
        $updatedLobbyPlay = DB::transaction(function () use ($attributes): ?GamePlay {
            $this->fill($attributes);
            if ($this->isDirty('ends_at')) {
                $this->overtime_notified_at = null;
            }
            $this->save();

            $play = $this->play()->first();
            if ($play !== null && $play->status === GamePlayStatus::Lobby) {
                $settings = array_diff(self::ROOM_SETTINGS, ['mode']);
                $play->forceFill($this->only($settings));
                $playDirty = $play->isDirty();
                if ($playDirty) {
                    $play->save();
                }
                if ($playDirty || $this->wasChanged('capacity')) {
                    $play->setRelation('game', $this);

                    return $play;
                }
            }

            return null;
        });

        if ($updatedLobbyPlay !== null) {
            GamePlayUpdated::dispatch($updatedLobbyPlay);
        }
    }

    /**
     * Whether at least one player other than the current organizer is registered.
     */
    public function hasOtherPlayers(): bool
    {
        return $this->players()->whereKeyNot($this->organizer_id)->exists();
    }

    /**
     * The earliest registered player other than the current organizer, or null when the organizer is alone.
     */
    public function firstOtherPlayer(): ?User
    {
        return $this->players()
            ->whereKeyNot($this->organizer_id)
            ->orderByPivot('created_at')
            ->orderBy('users.id')
            ->first();
    }

    /**
     * Transfers organization of the game to the earliest registered player and removes the previous organizer from
     * its players list, notifying the new organizer. Returns the new organizer, or null when no other player exists.
     */
    public function transferOrganizationAndLeave(): ?User
    {
        $successor = DB::transaction(function (): ?User {
            self::query()->whereKey($this->getKey())->lockForUpdate()->first();
            $successor = $this->firstOtherPlayer();
            if ($successor === null) {
                return null;
            }

            $previousOrganizer = $this->organizer;
            $this->forceFill(['organizer_id' => $successor->getKey()])->save();
            if ($this->isPrivate()) {
                $this->viewers()->syncWithoutDetaching([$successor->getKey()]);
            }
            $this->players()->detach($previousOrganizer->getKey());
            unset($this->players_count);
            $this->unsetRelation('organizer');

            $successor->notify(new GameOrganizerTransferred($this, $previousOrganizer));

            return $successor;
        });

        if ($successor !== null) {
            $this->notifyLobbyIfOpen();
        }

        return $successor;
    }

    /**
     * Cancels the game, replaced by the given one when rescheduled, and tells its players; its room, if open, closes.
     */
    public function cancel(?self $rescheduledTo = null): void
    {
        $this->forceFill(['cancelled_at' => now(), 'rescheduled_to_id' => $rescheduledTo?->getKey()])->save();
        $this->play?->finish(GamePlayEndReason::Organizer);
        Notification::send($this->playersToNotify(), new GameCancelled($this));
    }

    /**
     * Its organizer ends the game, started and still to be played, whether before or after its estimated end; its room,
     * if open, closes. Its players are not told.
     */
    public function end(): void
    {
        $this->forceFill(['ended_at' => now()])->save();
        $this->play?->finish(GamePlayEndReason::Organizer);
    }

    /**
     * Plans the game replacing this one, with the same language and groups and by the same organizer, its details, place
     * and export settings given again as they may change at the same time (not the link of its room), and cancels this
     * one: its players are not registered
     * for the new game, but told where it is, and they and its viewers see it even when it is private. The organizer
     * keeps the reminder they chose for this one.
     *
     * @param  array<string, mixed>  $attributes  see ScheduleGameRequest
     */
    public function reschedule(array $attributes): self
    {
        $newGame = DB::transaction(function () use ($attributes): self {
            $newGame = self::plan($this->organizer, $this->language, $this->wordGroups()->pluck('word_groups.id'), $attributes);
            $viewerIds = $this->players()->pluck('users.id')
                ->merge($this->viewers()->pluck('users.id'))
                ->reject(fn (string $userId): bool => $userId === $this->organizer_id)
                ->unique();
            $newGame->viewers()->attach($viewerIds->all());
            $organizerRegistration = $this->registrationOf($this->organizer);
            if ($organizerRegistration !== null) {
                $newGame->changeReminder($this->organizer, $organizerRegistration->reminder);
            }

            return $newGame;
        });
        $this->cancel($newGame);

        return $newGame;
    }

    /**
     * Returns the share token of the private game, generating it on first use. Does not change `updated_at`.
     */
    public function ensureShareToken(): string
    {
        return $this->share_token ?? $this->regenerateShareToken();
    }

    /**
     * Replaces the share token, so that the links shared before stop working; the viewers keep seeing the game. Does
     * not change `updated_at`.
     */
    public function regenerateShareToken(): string
    {
        $token = Str::random(40);
        self::query()->whereKey($this->getKey())->toBase()->update(['share_token' => $token]);
        $this->setRawAttributes([...$this->getAttributes(), 'share_token' => $token], sync: true);

        return $token;
    }

    /**
     * The share list of the private game: the users who see it besides its organizer, players or not, the most recent
     * first.
     *
     * @return EloquentCollection<int, User>
     */
    public function revocableViewers(): EloquentCollection
    {
        return $this->viewers()->whereKeyNot($this->organizer_id)->orderByPivot('created_at', 'desc')->get();
    }

    /**
     * Takes the game away from a user of its share list (404 for another one): a player of a game not over yet is also
     * unregistered, freeing their seat; once over, they stay registered, so that its ranking and gallery stay as they
     * are. They see it again by opening its share link anew, unless it was replaced meanwhile.
     */
    public function revokeViewer(User $user): void
    {
        abort_unless($this->revocableViewers()->contains($user), 404);

        DB::transaction(function () use ($user): void {
            $this->viewers()->detach($user->getKey());
            if (! $this->isOver()) {
                $this->unregister($user);
            }
        });
    }

    /**
     * The players who do not see the private game, its organizer apart.
     *
     * @return EloquentCollection<int, User>
     */
    public function playersWithoutView(): EloquentCollection
    {
        $keptIds = $this->viewers()->pluck('users.id')->push($this->organizer_id)->all();

        return $this->players()->whereKeyNot($keptIds)->get();
    }

    /**
     * Adds to the share list the players who do not see the game yet, whenever it becomes private, so that they keep
     * seeing it.
     */
    public function shareWithPlayers(): void
    {
        $this->viewers()->attach($this->playersWithoutView()->modelKeys());
    }

    /**
     * Lets the user who opened the share link see the game, unless they already do.
     */
    public function grantAccessByLink(User $user): void
    {
        if (! $this->isVisibleTo($user)) {
            $this->viewers()->syncWithoutDetaching([$user->getKey()]);
        }
    }

    public function isPrivate(): bool
    {
        return $this->visibility === Visibility::Private;
    }

    public function isOrganizedBy(User $user): bool
    {
        return $this->organizer_id === $user->getKey();
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * Whether the game is over: ended by its organizer.
     */
    public function isOver(): bool
    {
        return $this->ended_at !== null;
    }

    public function status(): GameStatus
    {
        return match (true) {
            $this->isCancelled() => GameStatus::Cancelled,
            $this->isOver() => GameStatus::Past,
            $this->scheduled_at->isPast() => GameStatus::Ongoing,
            default => GameStatus::Upcoming,
        };
    }

    /**
     * Whether the game is still to be played (upcoming or ongoing), as opposed to over or cancelled.
     */
    public function hasStarted(): bool
    {
        return ! $this->scheduled_at->isFuture();
    }

    /**
     * Whether its rules no longer change: once its play has been launched (or ended).
     * They stay editable while the room is not open yet or still in the waiting room.
     */
    public function hasLockedRules(): bool
    {
        $play = $this->play;

        return $play !== null && $play->status !== GamePlayStatus::Lobby;
    }

    public function isActive(): bool
    {
        return ! $this->isCancelled() && ! $this->isOver();
    }

    /**
     * Whether users can register: neither cancelled nor over.
     */
    public function acceptsRegistrations(): bool
    {
        return $this->isActive();
    }

    /**
     * Everyone when it is public, guests included; otherwise its organizer and its viewers (the share list): being
     * registered is not enough, the organizer may take the game away from a player.
     */
    public function isVisibleTo(?User $user): bool
    {
        if (! $this->isPrivate()) {
            return true;
        }
        if ($user === null) {
            return false;
        }

        return $this->isOrganizedBy($user) || $this->viewers()->whereKey($user->getKey())->exists();
    }

    /**
     * Whether the user is registered for the game (its organizer always is).
     */
    public function isPlayedBy(User $user): bool
    {
        return $this->registrationOf($user) !== null;
    }

    /**
     * The user's registration, null when they are not registered.
     */
    public function registrationOf(User $user): ?GameRegistration
    {
        return $this->players()->whereKey($user->getKey())->first()?->registration;
    }

    /**
     * The groups of the game the user can see, sorted by name: the others are not named to them.
     *
     * @return EloquentCollection<int, WordGroup>
     */
    public function wordGroupsVisibleTo(?User $user): EloquentCollection
    {
        return $this->wordGroups->filter(fn (WordGroup $wordGroup): bool => $wordGroup->isVisibleTo($user))->sortBy('name')->values();
    }

    /**
     * Seats taken (`players_count` when loaded by `GameBuilder::withPlayersCount()`).
     */
    public function seatsTaken(): int
    {
        return $this->players_count ?? $this->players()->count();
    }

    public function hasSeatsLeft(): bool
    {
        return $this->seatsTaken() < $this->capacity;
    }

    /**
     * When the game starts, written in the current language and in the organizer's time zone, which it names, e.g.
     * "Friday, January 15, 2027 7:30 PM (Europe/Paris)": the emails are read anywhere.
     */
    public function formattedStart(): string
    {
        return self::formatStart($this->scheduled_at, $this->timezone);
    }

    public static function formatStart(Carbon|CarbonImmutable $scheduledAt, string $timezone): string
    {
        $date = $scheduledAt->copy()->setTimezone($timezone)->locale(app()->getLocale())->isoFormat('LLLL');

        return "{$date} ({$timezone})";
    }

    /**
     * The players to tell about the game, its organizer unless left out, among those who see it.
     *
     * @return EloquentCollection<int, User>
     */
    public function playersToNotify(bool $withOrganizer = false): EloquentCollection
    {
        return $this->players()
            ->when(! $withOrganizer, fn ($query) => $query->whereKeyNot($this->organizer_id))
            ->when($this->isPrivate(), fn ($query) => $query->whereKey($this->viewers()->pluck('users.id')->push($this->organizer_id)->all()))
            ->get();
    }

    /**
     * When the room opens by itself.
     */
    public function roomOpensAt(): CarbonImmutable
    {
        return $this->scheduled_at->toImmutable()->subMinutes(self::LINK_OPENS_MINUTES_BEFORE);
    }

    /**
     * Registers the user (not already registered) with the reminder they asked for (none when null), unless the game is
     * full: the game is locked meanwhile, so that two users cannot take the last seat. The organizer is told in the app,
     * and when this player took the last seat. Returns whether they are registered.
     */
    public function register(User $user, ?GameReminderTime $reminder = self::DEFAULT_REMINDER): bool
    {
        $isFull = false;
        $isRegistered = DB::transaction(function () use ($user, $reminder, &$isFull): bool {
            self::query()->whereKey($this->getKey())->lockForUpdate()->first();
            unset($this->players_count);
            if (! $this->hasSeatsLeft()) {
                return false;
            }

            $this->players()->syncWithoutDetaching([$user->getKey() => ['reminder' => $reminder]]);
            $isFull = ! $this->hasSeatsLeft();

            return true;
        });
        if ($isRegistered) {
            $this->notifyLobbyIfOpen();
            if (! $this->isOrganizedBy($user)) {
                $this->organizer->notify(new GameRegistered($this, $user));
                if ($isFull) {
                    $this->organizer->notify(new GameFull($this));
                }
            }
        }

        return $isRegistered;
    }

    /**
     * Changes the reminder of a registered user (none when null).
     */
    public function changeReminder(User $user, ?GameReminderTime $reminder): void
    {
        $this->players()->updateExistingPivot($user->getKey(), ['reminder' => $reminder]);
    }

    /**
     * Unregisters the player; the organizer learns it in the next digest of the registrations when they were already
     * told of their registration (`departures()`).
     */
    public function unregister(User $user): void
    {
        $unregistered = DB::transaction(function () use ($user): bool {
            $registration = $this->registrationOf($user);
            if ($registration === null) {
                return false;
            }
            $this->players()->detach($user->getKey());
            if ($registration->digest_sent_at !== null && ! $this->isOrganizedBy($user)) {
                $this->departures()->create(['user_id' => $user->getKey()]);
            }

            return true;
        });

        if ($unregistered) {
            $this->notifyLobbyIfOpen();
        }
    }

    /**
     * Broadcasts the waiting room state when the game currently has a room open in lobby.
     */
    private function notifyLobbyIfOpen(): void
    {
        $play = $this->play()->where('status', GamePlayStatus::Lobby)->first();
        if ($play !== null) {
            GamePlayUpdated::dispatch($play);
        }
    }

    /**
     * The players who left the game since the last digest of its registrations.
     *
     * @return HasMany<GameDeparture, $this>
     */
    public function departures(): HasMany
    {
        return $this->hasMany(GameDeparture::class);
    }

    /**
     * Before the game is deleted (by its organizer, or with their account), tells its players, its organizer included,
     * except the user deleting it. Nothing is said about a game no longer to be played.
     */
    public function notifyDeletion(User $deletedBy): void
    {
        if (! $this->isActive()) {
            return;
        }

        $players = $this->playersToNotify(withOrganizer: true)->reject(fn (User $player): bool => $player->is($deletedBy));
        Notification::send($players, GameDeleted::of($this));
    }
}
