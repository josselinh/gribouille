<?php

namespace App\Http\Requests;

use App\Enums\GameLocation;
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
 * Rescheduling a game (planning the one that replaces it, its details changed at the same time), and the base of
 * planning one (see PlanGameRequest): its title (generated when left empty) and visibility, when it starts (in the next months, or right now: a
 * start a few minutes ago is still accepted, the time to fill the form), how long it lasts,
 * how many players it takes, the organizer's time zone, in which it is presented, a short text, where it is played and
 * how its words are exported (see ValidatesGamePlace; a rescheduled game does not keep the link of its room). A user
 * organizes a limited number of games to come at once.
 */
class ScheduleGameRequest extends FormRequest
{
    use ValidatesGamePlace;

    /**
     * The policy response is returned as is, so that a game the user cannot see yields a 404.
     */
    public function authorize(): Response
    {
        $game = $this->rescheduledGame();

        return $game !== null ? Gate::inspect('reschedule', $game) : Gate::inspect('create', Game::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $minCapacity = $this->location() === GameLocation::Gribouille ? $this->gameMode()->minPlayers() : Game::MIN_CAPACITY;

        return [
            'title' => ['nullable', 'string', 'max:'.Game::TITLE_MAX_LENGTH],
            'visibility' => ['required', Rule::enum(Visibility::class)],
            'scheduled_at' => ['required', 'date', 'after:'.now()->subMinutes(Game::START_GRACE_MINUTES)->toIso8601String(), 'before_or_equal:'.now()->addMonths(Game::MAX_MONTHS_AHEAD)->toIso8601String()],
            'duration_minutes' => ['required', 'integer', 'min:'.Game::MIN_DURATION_MINUTES, 'max:'.Game::MAX_DURATION_MINUTES],
            'capacity' => ['required', 'integer', 'min:'.$minCapacity, 'max:'.Game::MAX_CAPACITY],
            'timezone' => ['required', 'string', 'timezone:all'],
            'description' => ['nullable', 'string', 'max:'.Game::DESCRIPTION_MAX_LENGTH],
            ...$this->placeRules(),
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
            ...$this->placeMessages(),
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
            'scheduled_at' => __('fields.scheduled_at'),
            'duration_minutes' => __('fields.duration_minutes'),
            'capacity' => __('fields.capacity'),
            'timezone' => __('fields.timezone'),
            'description' => __('fields.description'),
            ...$this->placeFieldNames(),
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
     * The attributes of the game, its dates in UTC, its place, the link of its room and its export settings.
     *
     * @return array<string, mixed>
     */
    public function gameAttributes(): array
    {
        $scheduledAt = Carbon::parse($this->validated('scheduled_at'))->utc()->startOfMinute();
        $description = trim((string) $this->validated('description'));

        return [
            'title' => trim((string) $this->validated('title')) ?: null,
            'visibility' => Visibility::from($this->validated('visibility')),
            'scheduled_at' => $scheduledAt,
            'ends_at' => $scheduledAt->copy()->addMinutes((int) $this->validated('duration_minutes')),
            'timezone' => $this->validated('timezone'),
            'capacity' => (int) $this->validated('capacity'),
            'description' => $description === '' ? null : $description,
            ...$this->placeAttributes(),
        ];
    }

    public function rescheduledGame(): ?Game
    {
        return $this->route('game');
    }
}
