<?php

namespace App\Http\Requests;

use App\Enums\Locale;
use App\Http\Requests\Concerns\FiltersGames;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Listing the games starting within a period (`from` included, `to` excluded) for the calendar of the home page, guests
 * included: at most six weeks, the weeks a month spans. The games can be filtered as in the list (`FiltersGames`).
 */
class ListGamesBetweenRequest extends FormRequest
{
    use FiltersGames;

    public const int MAX_DAYS = 42;

    /** As many games as a period lists, the soonest first. */
    public const int MAX_GAMES = 200;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after:from'],
            'language' => ['nullable', Rule::enum(Locale::class)],
            ...$this->gameFilterRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->gameFilterMessages();
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                if ($this->from()->diffInDays($this->to()) > self::MAX_DAYS) {
                    $validator->errors()->add('to', __('games.validation.period_too_long', ['days' => self::MAX_DAYS]));
                }
            },
        ];
    }

    public function from(): Carbon
    {
        return Carbon::parse($this->input('from'))->utc();
    }

    public function to(): Carbon
    {
        return Carbon::parse($this->input('to'))->utc();
    }

    /**
     * Language of the games listed (that of the version of the site); every language when none is given.
     */
    public function language(): ?Locale
    {
        return Locale::tryFrom((string) $this->validated('language'));
    }
}
