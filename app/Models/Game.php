<?php

namespace App\Models;

use App\Enums\GameStatus;
use App\Models\Builders\GameBuilder;
use App\Models\Concerns\Favoritable;
use App\Models\Concerns\HasLanguage;
use App\Notifications\Games\GameCancelled;
use App\Notifications\Games\GameDeleted;
use App\Notifications\Games\GameFavorited;
use App\Notifications\Games\GameLinkPublished;
use App\Notifications\Games\GameRegistered;
use App\Notifications\Games\GameSuspended;
use Carbon\CarbonImmutable;
use Database\Factories\GameFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * A game of Skribbl.io planned on a group or a collection (its resource) by a user who can see it, its organizer. The
 * users who can see the resource register while seats are left, until the game ends; the organizer is registered from
 * the start and takes a seat. The Skribbl.io room only exists once created, so the organizer publishes its link
 * shortly before the game (see LINK_OPENS_MINUTES_BEFORE), and only the players see it.
 *
 * Its date never changes: to change it, the organizer reschedules the game, which cancels it and creates another one
 * (`rescheduled_to_id`). It is suspended (`suspended_at`) while its organizer can no longer see the resource or the
 * resource can no longer have games (see HasGames::allowsGames()). Its language is the resource's, which never changes.
 * Users follow it by adding it to their favorites, which tells its organizer and makes its popularity.
 *
 * @property Carbon $scheduled_at
 * @property Carbon $ends_at
 * @property string $timezone
 * @property int $capacity
 * @property ?string $description
 * @property ?string $skribbl_url
 * @property ?Carbon $suspended_at
 * @property ?Carbon $cancelled_at
 * @property ?string $rescheduled_to_id
 * @property ?Carbon $registrations_digest_sent_at
 * @property string $organizer_id
 * @property ?string $word_group_id
 * @property ?string $group_collection_id
 */
#[Fillable(['scheduled_at', 'ends_at', 'timezone', 'capacity', 'description'])]
#[UseEloquentBuilder(GameBuilder::class)]
class Game extends Model
{
    /** @use HasFactory<GameFactory> */
    use Favoritable, HasFactory, HasLanguage, HasUuids;

    public const int MIN_CAPACITY = 2;

    /** Skribbl.io's limit of players in a private room. */
    public const int MAX_CAPACITY = 20;

    public const int MIN_DURATION_MINUTES = 15;

    public const int MAX_DURATION_MINUTES = 240;

    /** How far ahead a game can be planned. */
    public const int MAX_MONTHS_AHEAD = 3;

    /** How many games to come (neither cancelled nor over) a user can organize at once. */
    public const int MAX_UPCOMING_PER_ORGANIZER = 5;

    public const int DESCRIPTION_MAX_LENGTH = 500;

    /** How long before the start the organizer can publish the link of the room. */
    public const int LINK_OPENS_MINUTES_BEFORE = 30;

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
            'capacity' => 'integer',
            'suspended_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'registrations_digest_sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<WordGroup, $this>
     */
    public function wordGroup(): BelongsTo
    {
        return $this->belongsTo(WordGroup::class);
    }

    /**
     * @return BelongsTo<GroupCollection, $this>
     */
    public function groupCollection(): BelongsTo
    {
        return $this->belongsTo(GroupCollection::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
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
     * Every registered user, the organizer included, even those who can no longer see the resource: restrict the query
     * with `UserBuilder::seeingTheResourceOfTheirGame()` to leave them out.
     *
     * @return BelongsToMany<User, $this, GameRegistration, 'registration'>
     */
    public function players(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'game_registrations')
            ->using(GameRegistration::class)
            ->as('registration')
            ->withPivot(['remind_day_before', 'remind_hour_before', 'day_reminder_sent_at', 'hour_reminder_sent_at', 'digest_sent_at'])
            ->withTimestamps();
    }

    /**
     * Plans a game on the group or collection, organized by the user, who is registered for it.
     *
     * @param  array{scheduled_at: DateTimeInterface, ends_at: DateTimeInterface, timezone: string, capacity: int, description: ?string}  $attributes
     */
    public static function plan(User $organizer, WordGroup|GroupCollection $resource, array $attributes): self
    {
        return DB::transaction(function () use ($organizer, $resource, $attributes): self {
            $game = $resource->games()->make($attributes);
            $game->forceFill(['organizer_id' => $organizer->getKey(), 'language' => $resource->language])->save();
            $game->players()->attach($organizer->getKey());

            return $game;
        });
    }

    /**
     * Publishes (or replaces) the link of the Skribbl.io room; the players are told when it changes.
     */
    public function publishLink(string $url): void
    {
        $this->forceFill(['skribbl_url' => $url])->save();
        if ($this->wasChanged('skribbl_url')) {
            Notification::send($this->playersToNotify(), new GameLinkPublished($this));
        }
    }

    /**
     * Cancels the game, replaced by the given one when rescheduled, and tells its players.
     */
    public function cancel(?self $rescheduledTo = null): void
    {
        $this->forceFill(['cancelled_at' => now(), 'rescheduled_to_id' => $rescheduledTo?->getKey()])->save();
        Notification::send($this->playersToNotify(), new GameCancelled($this));
    }

    /**
     * Plans the game replacing this one, on the same group or collection and by the same organizer, and cancels this
     * one: its players are not registered for the new game, but told where it is.
     *
     * @param  array{scheduled_at: DateTimeInterface, ends_at: DateTimeInterface, timezone: string, capacity: int, description: ?string}  $attributes
     */
    public function reschedule(array $attributes): self
    {
        $newGame = self::plan($this->organizer, $this->resource(), $attributes);
        $this->cancel($newGame);

        return $newGame;
    }

    /**
     * Users who added the game to their favorites.
     *
     * @return BelongsToMany<User, $this>
     */
    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorite_games')->withTimestamps();
    }

    /**
     * The organizer is not told when they favorite their own game.
     */
    protected function isOwnFavorite(User $user): bool
    {
        return $this->isOrganizedBy($user);
    }

    protected function notifyFavoritedBy(User $user): void
    {
        $this->organizer->notify(new GameFavorited($this, $user));
    }

    /**
     * The group or the collection the game is played on.
     */
    public function resource(): WordGroup|GroupCollection
    {
        return $this->word_group_id !== null ? $this->wordGroup : $this->groupCollection;
    }

    public function isOrganizedBy(User $user): bool
    {
        return $this->organizer_id === $user->getKey();
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function isOver(): bool
    {
        return $this->ends_at->isPast();
    }

    public function status(): GameStatus
    {
        return match (true) {
            $this->isCancelled() => GameStatus::Cancelled,
            $this->isOver() => GameStatus::Past,
            $this->isSuspended() => GameStatus::Suspended,
            $this->scheduled_at->isPast() => GameStatus::Ongoing,
            default => GameStatus::Upcoming,
        };
    }

    /**
     * Whether the game is still to be played (upcoming, ongoing or suspended), as opposed to over or cancelled.
     */
    public function isActive(): bool
    {
        return ! $this->isCancelled() && ! $this->isOver();
    }

    /**
     * Whether users can register: neither cancelled, suspended nor over.
     */
    public function acceptsRegistrations(): bool
    {
        return $this->isActive() && ! $this->isSuspended();
    }

    /**
     * Its organizer, and the users who can see its resource (guests included when it is public).
     */
    public function isVisibleTo(?User $user): bool
    {
        return ($user !== null && $this->isOrganizedBy($user)) || $this->resource()->isVisibleTo($user);
    }

    /**
     * Whether the user is registered for the game, as one of the players who can see its resource (or its organizer).
     */
    public function isPlayedBy(User $user): bool
    {
        return $this->registrationOf($user) !== null;
    }

    /**
     * The user's registration, null when they are not registered or can no longer see the resource (it is kept, but
     * hidden until they see it again).
     */
    public function registrationOf(User $user): ?GameRegistration
    {
        if (! $this->isOrganizedBy($user) && ! $this->resource()->isVisibleTo($user)) {
            return null;
        }

        return $this->players()->whereKey($user->getKey())->first()?->registration;
    }

    /**
     * The players shown: those who can still see the resource, and the organizer.
     *
     * @return BelongsToMany<User, $this, GameRegistration, 'registration'>
     */
    public function visiblePlayers(): BelongsToMany
    {
        return $this->players()->seeingTheResourceOfTheirGame();
    }

    /**
     * Seats taken, by the players shown (`players_count` when loaded by `GameBuilder::withPlayersCount()`).
     */
    public function seatsTaken(): int
    {
        return $this->players_count ?? $this->visiblePlayers()->count();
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
     * The players to tell about the game: those who can still see its resource, and its organizer unless left out.
     *
     * @return EloquentCollection<int, User>
     */
    public function playersToNotify(bool $withOrganizer = false): EloquentCollection
    {
        return $this->visiblePlayers()
            ->when(! $withOrganizer, fn ($query) => $query->whereKeyNot($this->organizer_id))
            ->get();
    }

    /**
     * When the organizer can publish the link of the room.
     */
    public function linkOpensAt(): CarbonImmutable
    {
        return $this->scheduled_at->toImmutable()->subMinutes(self::LINK_OPENS_MINUTES_BEFORE);
    }

    /**
     * Whether the link of the room may be published or shown: from shortly before the start until the end.
     */
    public function isLinkTime(): bool
    {
        return now()->greaterThanOrEqualTo($this->linkOpensAt()) && ! $this->isOver();
    }

    /**
     * Registers the user (not already registered) with the reminders they asked for, unless the game is full: the game
     * is locked meanwhile, so that two users cannot take the last seat. The organizer is told in the app. Returns whether
     * they are registered.
     */
    public function register(User $user, bool $remindDayBefore = false, bool $remindHourBefore = false): bool
    {
        $isRegistered = DB::transaction(function () use ($user, $remindDayBefore, $remindHourBefore): bool {
            self::query()->whereKey($this->getKey())->lockForUpdate()->first();
            unset($this->players_count);
            if (! $this->hasSeatsLeft()) {
                return false;
            }

            $this->players()->syncWithoutDetaching([$user->getKey() => [
                'remind_day_before' => $remindDayBefore,
                'remind_hour_before' => $remindHourBefore,
            ]]);

            return true;
        });
        if ($isRegistered && ! $this->isOrganizedBy($user)) {
            $this->organizer->notify(new GameRegistered($this, $user));
        }

        return $isRegistered;
    }

    /**
     * Changes the reminders of a registered user.
     */
    public function updateReminders(User $user, bool $remindDayBefore, bool $remindHourBefore): void
    {
        $this->players()->updateExistingPivot($user->getKey(), [
            'remind_day_before' => $remindDayBefore,
            'remind_hour_before' => $remindHourBefore,
        ]);
    }

    /**
     * Whether the game should be suspended: its organizer can no longer see its resource, or the resource can no longer
     * have games.
     */
    public function shouldBeSuspended(): bool
    {
        $resource = $this->resource();

        return ! $resource->allowsGames() || ! $resource->isVisibleTo($this->organizer);
    }

    /**
     * Suspends the game, or lifts its suspension, as the situation of its resource and organizer requires. Only a game
     * still to be played changes; its players, organizer included, are told when it gets suspended. Returns whether it
     * was just suspended.
     */
    public function refreshSuspension(): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        $shouldBeSuspended = $this->shouldBeSuspended();
        if ($shouldBeSuspended === $this->isSuspended()) {
            return false;
        }
        $this->forceFill(['suspended_at' => $shouldBeSuspended ? now() : null])->save();
        if ($shouldBeSuspended) {
            Notification::send($this->playersToNotify(withOrganizer: true), new GameSuspended($this));
        }

        return $shouldBeSuspended;
    }

    /**
     * Before the game is deleted (by its organizer, or with its group, collection or organizer's account), tells its
     * players, its organizer included, except the user deleting it. Nothing is said about a game no longer to be played.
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
