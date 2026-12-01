<?php

namespace App\Http\Requests;

use App\Models\Game;
use App\Models\GroupCollection;
use App\Models\WordGroup;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Planning a game on a group or a collection, or rescheduling a game (planning the one that replaces it): when it
 * starts (in the next months), how long it lasts, how many players it takes, the organizer's time zone, in which it
 * is presented, and a short text. A user organizes a limited number of games to come at once.
 */
class ScheduleGameRequest extends FormRequest
{
    /**
     * The policy response is returned as is, so that an item or a game the user cannot see yields a 404.
     */
    public function authorize(): Response
    {
        $game = $this->rescheduledGame();

        return $game !== null ? Gate::inspect('reschedule', $game) : Gate::inspect('create', [Game::class, $this->resource()]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'scheduled_at' => ['required', 'date', 'after:now', 'before_or_equal:'.now()->addMonths(Game::MAX_MONTHS_AHEAD)->toIso8601String()],
            'duration_minutes' => ['required', 'integer', 'min:'.Game::MIN_DURATION_MINUTES, 'max:'.Game::MAX_DURATION_MINUTES],
            'capacity' => ['required', 'integer', 'min:'.Game::MIN_CAPACITY, 'max:'.Game::MAX_CAPACITY],
            'timezone' => ['required', 'string', 'timezone:all'],
            'description' => ['nullable', 'string', 'max:'.Game::DESCRIPTION_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'scheduled_at.after' => __('games.validation.in_the_past'),
            'scheduled_at.before_or_equal' => __('games.validation.too_far', ['months' => Game::MAX_MONTHS_AHEAD]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'scheduled_at' => __('fields.scheduled_at'),
            'duration_minutes' => __('fields.duration_minutes'),
            'capacity' => __('fields.capacity'),
            'timezone' => __('fields.timezone'),
            'description' => __('fields.description'),
        ];
    }

    /**
     * The organizer must not already organize too many games to come; the game being rescheduled does not count, as
     * it is cancelled.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $upcomingCount = $this->user()->organizedGames()
                    ->active()
                    ->when($this->rescheduledGame(), fn ($query, Game $game) => $query->whereKeyNot($game->getKey()))
                    ->count();
                if ($upcomingCount >= Game::MAX_UPCOMING_PER_ORGANIZER) {
                    $validator->errors()->add('scheduled_at', __('games.validation.too_many', ['max' => Game::MAX_UPCOMING_PER_ORGANIZER]));
                }
            },
        ];
    }

    /**
     * The attributes of the game, its dates in UTC.
     *
     * @return array{scheduled_at: Carbon, ends_at: Carbon, timezone: string, capacity: int, description: ?string}
     */
    public function gameAttributes(): array
    {
        $scheduledAt = Carbon::parse($this->validated('scheduled_at'))->utc()->startOfMinute();
        $description = trim((string) $this->validated('description'));

        return [
            'scheduled_at' => $scheduledAt,
            'ends_at' => $scheduledAt->copy()->addMinutes((int) $this->validated('duration_minutes')),
            'timezone' => $this->validated('timezone'),
            'capacity' => (int) $this->validated('capacity'),
            'description' => $description === '' ? null : $description,
        ];
    }

    /**
     * The group or collection the game is planned on (the rescheduled game's when rescheduling).
     */
    public function resource(): WordGroup|GroupCollection
    {
        return $this->rescheduledGame()?->resource() ?? $this->route('word_group') ?? $this->route('group_collection');
    }

    public function rescheduledGame(): ?Game
    {
        return $this->route('game');
    }
}
