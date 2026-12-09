<?php

namespace App\Http\Requests;

use App\Models\Game;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The link of the room of a game, published by its organizer once the room is created, checked by the game's place: an
 * address of skribbl.io, such as `https://skribbl.io/?AbCd1234`, or any https address for another site.
 */
class PublishGameLinkRequest extends FormRequest
{
    /**
     * The policy response is returned as is, so that a game the user cannot see yields a 404.
     */
    public function authorize(): Response
    {
        return Gate::inspect('publishLink', $this->game());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'url' => ['required', ...$this->game()->location->roomUrlRules()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'url.regex' => $this->game()->location->invalidRoomUrlMessage(),
            'url.url' => $this->game()->location->invalidRoomUrlMessage(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'url' => __('fields.skribbl_url'),
        ];
    }

    /**
     * Spaces around a pasted link are ignored.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('url'))) {
            $this->merge(['url' => trim($this->input('url'))]);
        }
    }

    public function game(): Game
    {
        return $this->route('game');
    }
}
