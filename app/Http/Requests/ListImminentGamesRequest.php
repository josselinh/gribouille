<?php

namespace App\Http\Requests;

use App\Enums\Locale;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Listing the games ongoing or about to start, for the strip under the header, guests included.
 */
class ListImminentGamesRequest extends FormRequest
{
    /** As many games as the strip is given, the soonest first. */
    public const int MAX_GAMES = 20;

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
            'language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }

    /**
     * Language of the games listed (that of the version of the site); every language when none is given.
     */
    public function language(): ?Locale
    {
        return Locale::tryFrom((string) $this->validated('language'));
    }
}
