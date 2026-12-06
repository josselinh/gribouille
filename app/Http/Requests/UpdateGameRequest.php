<?php

namespace App\Http\Requests;

use App\Enums\Visibility;
use App\Models\Game;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Editing a game still to be played, without changing its dates (see ScheduleGameRequest to reschedule it): its title,
 * its visibility, how many players it takes, never fewer than the players already registered, and a short text.
 */
class UpdateGameRequest extends FormRequest
{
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
        return [
            'title' => ['required', 'string', 'max:'.Game::TITLE_MAX_LENGTH],
            'visibility' => ['required', Rule::enum(Visibility::class)],
            'capacity' => ['required', 'integer', 'min:'.max(Game::MIN_CAPACITY, $this->playersCount()), 'max:'.Game::MAX_CAPACITY],
            'description' => ['nullable', 'string', 'max:'.Game::DESCRIPTION_MAX_LENGTH],
        ];
    }

    /**
     * Below the players registered, the message says how many there are.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->playersCount() > Game::MIN_CAPACITY
            ? ['capacity.min' => __('games.validation.fewer_seats_than_players')]
            : [];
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
        ];
    }

    /**
     * The attributes of the game.
     *
     * @return array{title: string, visibility: Visibility, capacity: int, description: ?string}
     */
    public function gameAttributes(): array
    {
        $description = trim((string) $this->validated('description'));

        return [
            'title' => trim((string) $this->validated('title')),
            'visibility' => Visibility::from($this->validated('visibility')),
            'capacity' => (int) $this->validated('capacity'),
            'description' => $description === '' ? null : $description,
        ];
    }

    public function game(): Game
    {
        return $this->route('game');
    }

    /**
     * Players registered for the game, the organizer included.
     */
    private function playersCount(): int
    {
        return once(fn (): int => $this->game()->players()->count());
    }
}
