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
 * Editing a game until it ends, without changing its start (see ScheduleGameRequest to reschedule it): its title
 * (generated again when emptied), its visibility, how many players it takes, never fewer than the players already
 * registered, a short text and the link of its room; before it starts or its room opens, where it is played and how
 * its words are exported too (see ValidatesGamePlace); once started, how long it lasts, as long as it does not end
 * before now (before, changing it reschedules the game).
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
                    'room_url' => ['nullable', ...$this->game()->location->roomUrlRules()],
                    'duration_minutes' => ['required', 'integer', 'min:'.Game::MIN_DURATION_MINUTES, 'max:'.Game::MAX_DURATION_MINUTES],
                ],
                $this->game()->hasLockedRules() => $this->game()->location === GameLocation::Gribouille ? [] : [
                    'room_url' => ['nullable', ...$this->game()->location->roomUrlRules()],
                ],
                default => $this->placeRules(),
            },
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
        $roomUrlMessage = $this->game()->location->invalidRoomUrlMessage();

        return [
            ...($this->game()->hasLockedRules() ? ['room_url.regex' => $roomUrlMessage, 'room_url.url' => $roomUrlMessage] : $this->placeMessages()),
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
            'duration_minutes' => __('fields.duration_minutes'),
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

        return [
            'title' => trim((string) $this->validated('title')) ?: null,
            'visibility' => Visibility::from($this->validated('visibility')),
            'capacity' => (int) $this->validated('capacity'),
            'description' => $description === '' ? null : $description,
            ...match (true) {
                $this->game()->hasStarted() => ['room_url' => $this->validated('room_url'), 'ends_at' => $this->endsAt()],
                $this->game()->hasLockedRules() => $this->game()->location === GameLocation::Gribouille ? [] : ['room_url' => $this->validated('room_url')],
                default => $this->placeAttributes(),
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
     * Minimum players allowed for this game (takes into account its mode when on Gribouille).
     */
    private function minCapacity(): int
    {
        if ($this->game()->hasLockedRules()) {
            return $this->game()->location === GameLocation::Gribouille ? $this->game()->mode->minPlayers() : Game::MIN_CAPACITY;
        }

        return $this->location() === GameLocation::Gribouille ? $this->gameMode()->minPlayers() : Game::MIN_CAPACITY;
    }

    /**
     * Players registered for the game, the organizer included.
     */
    private function playersCount(): int
    {
        return once(fn (): int => $this->game()->players()->count());
    }
}
