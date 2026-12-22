<?php

namespace App\Http\Requests;

use App\Enums\Visibility;
use App\Http\Requests\Concerns\ValidatesGamePlace;
use App\Models\Game;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Editing a game until it ends: its title (generated again when emptied), its visibility, how many players it takes,
 * never fewer than the players already registered, a short text and the link of its room; before it starts or its room
 * opens, where it is played and how its words are exported too (see ValidatesGamePlace); before it starts with no
 * other player registered, its start, duration and time zone in place; once started, how long it lasts, as long as it
 * does not end before now.
 */
class UpdateGameRequest extends FormRequest
{
    use ValidatesGamePlace;

    /**
     * The policy response is returned as is, so that a game the user cannot see yields a 404.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->game());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $minCapacity = $this->minCapacity();

        return [
            'title' => ['nullable', 'string', 'max:'.Game::TITLE_MAX_LENGTH],
            'visibility' => ['required', Rule::enum(Visibility::class)],
            'capacity' => ['required', 'integer', 'min:'.max($minCapacity, $this->playersCount()), 'max:'.Game::MAX_CAPACITY],
            'description' => ['nullable', 'string', 'max:'.Game::DESCRIPTION_MAX_LENGTH],
            ...match (true) {
                $this->game()->hasStarted() => [
                    'duration_minutes' => ['required', 'integer', 'min:'.Game::MIN_DURATION_MINUTES, 'max:'.Game::MAX_DURATION_MINUTES],
                ],
                $this->canEditSchedule() => [
                    'scheduled_at' => ['sometimes', 'date', 'after:'.now()->subMinutes(Game::START_GRACE_MINUTES)->toIso8601String(), 'before_or_equal:'.now()->addMonths(Game::MAX_MONTHS_AHEAD)->toIso8601String()],
                    'duration_minutes' => ['sometimes', 'integer', 'min:'.Game::MIN_DURATION_MINUTES, 'max:'.Game::MAX_DURATION_MINUTES],
                    'timezone' => ['sometimes', 'required_with:scheduled_at', 'string', 'timezone:all'],
                ],
                default => [],
            },
            ...($this->game()->hasStarted() || $this->game()->hasLockedRules() ? [] : $this->placeRules()),
        ];
    }

    /**
     * The estimated end of a game started cannot be moved before now; it stays as it is when already past.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->game()->hasStarted() && ! $validator->errors()->has('duration_minutes') && ! $this->endsAt()->eq($this->game()->ends_at) && ! $this->endsAt()->isFuture()) {
                    $validator->errors()->add('duration_minutes', __('games.validation.ends_in_past'));
                }

                if (! $this->game()->hasStarted() && $this->playersCount() > 1 && $this->triesToChangeSchedule()) {
                    $validator->errors()->add('scheduled_at', __('games.validation.schedule_locked_by_players'));
                }
            },
        ];
    }

    /**
     * Below the players registered, the message says how many there are.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...($this->game()->hasLockedRules() ? [] : $this->placeMessages()),
            ...($this->canEditSchedule() ? [
                'scheduled_at.after' => __('games.validation.in_the_past'),
                'scheduled_at.before_or_equal' => __('games.validation.too_far', ['months' => Game::MAX_MONTHS_AHEAD]),
            ] : []),
            ...($this->playersCount() > $this->minCapacity() ? ['capacity.min' => __('games.validation.fewer_seats_than_players')] : []),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => __('fields.title'),
            'visibility' => __('fields.visibility'),
            'capacity' => __('fields.capacity'),
            'description' => __('fields.description'),
            'scheduled_at' => __('fields.scheduled_at'),
            'duration_minutes' => __('fields.duration_minutes'),
            'timezone' => __('fields.timezone'),
            ...$this->placeFieldNames(),
        ];
    }

    /**
     * The attributes of the game and the link of its room; before its rules lock, its place and export settings, once
     * started, its end.
     *
     * @return array<string, mixed>
     */
    public function gameAttributes(): array
    {
        $description = trim((string) $this->validated('description'));

        $scheduleAttributes = [];
        if ($this->canEditSchedule()) {
            $hasScheduledAt = $this->has('scheduled_at');
            $hasDuration = $this->has('duration_minutes');
            $scheduledAt = $hasScheduledAt
                ? Carbon::parse($this->validated('scheduled_at'))->utc()->startOfMinute()
                : $this->game()->scheduled_at;
            if ($hasScheduledAt) {
                $scheduleAttributes['scheduled_at'] = $scheduledAt;
                $scheduleAttributes['timezone'] = $this->validated('timezone');
            }
            if ($hasScheduledAt || $hasDuration) {
                $durationMinutes = $hasDuration
                    ? (int) $this->validated('duration_minutes')
                    : (int) $this->game()->scheduled_at->diffInMinutes($this->game()->ends_at);
                $scheduleAttributes['ends_at'] = $scheduledAt->copy()->addMinutes($durationMinutes);
            }
        }

        return [
            'title' => trim((string) $this->validated('title')) ?: null,
            'visibility' => Visibility::from($this->validated('visibility')),
            'capacity' => (int) $this->validated('capacity'),
            'description' => $description === '' ? null : $description,
            ...$scheduleAttributes,
            ...match (true) {
                $this->game()->hasStarted() => ['ends_at' => $this->endsAt()],
                $this->game()->hasLockedRules() => [],
                default => [...$this->placeAttributes(), 'mode' => $this->game()->mode],
            },
        ];
    }

    public function game(): Game
    {
        return $this->route('game');
    }

    /**
     * The end of a game started, with the duration asked for.
     */
    private function endsAt(): Carbon
    {
        return $this->game()->scheduled_at->copy()->addMinutes((int) $this->input('duration_minutes'));
    }

    /**
     * Whether the organizer can change the start, duration and time zone directly in place.
     */
    private function canEditSchedule(): bool
    {
        return ! $this->game()->hasStarted() && $this->playersCount() <= 1;
    }

    /**
     * Whether the request tries to modify the start date or duration of the game.
     */
    private function triesToChangeSchedule(): bool
    {
        if ($this->has('scheduled_at')) {
            $requestedStart = Carbon::parse((string) $this->input('scheduled_at'))->utc()->startOfMinute();
            if (! $requestedStart->eq($this->game()->scheduled_at)) {
                return true;
            }
        }

        if ($this->has('duration_minutes')) {
            $currentDuration = (int) $this->game()->scheduled_at->diffInMinutes($this->game()->ends_at);
            if ((int) $this->input('duration_minutes') !== $currentDuration) {
                return true;
            }
        }

        return false;
    }

    /**
     * Minimum players allowed for this game (its mode never changes after creation).
     */
    private function minCapacity(): int
    {
        return $this->game()->mode->minPlayers();
    }

    /**
     * Players registered for the game, the organizer included.
     */
    private function playersCount(): int
    {
        return once(fn (): int => $this->game()->players()->count());
    }
}
