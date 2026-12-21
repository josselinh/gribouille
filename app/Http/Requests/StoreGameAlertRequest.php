<?php

namespace App\Http\Requests;

use App\Enums\GameStatus;
use App\Enums\Locale;
use App\Http\Requests\Concerns\FiltersGames;
use App\Models\GameAlert;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreGameAlertRequest extends FormRequest
{
    use FiltersGames;

    private const array FILTER_KEYS = [
        'q',
        'word_groups',
        'word_groups_match',
        'starts_from',
        'starts_before',
        'time_slots',
        'weekdays',
        'sizes',
        'lengths',
        'locations',
        'modes',
        'drawers',
        'organizer',
    ];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'language' => ['required', Rule::enum(Locale::class)],
            'name' => ['nullable', 'string', 'max:80'],
            'status' => [
                'nullable',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $statuses = is_array($value) ? $value : [$value];
                    foreach ($statuses as $status) {
                        if (! in_array($status, [GameStatus::Upcoming->value, GameStatus::Ongoing->value], true)) {
                            $fail(__('games.alerts.upcoming_only'));

                            return;
                        }
                    }
                },
            ],
            ...Arr::only($this->gameFilterRules(), [...self::FILTER_KEYS, 'timezone', 'utc_offset']),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $startsBefore = $this->validated('starts_before');
                if ($startsBefore !== null && Carbon::parse($startsBefore)->isPast()) {
                    $validator->errors()->add('starts_before', __('games.alerts.upcoming_only'));
                }

                $user = $this->user();
                if ($user !== null && $user->gameAlerts()->count() >= GameAlert::MAX_PER_USER) {
                    $validator->errors()->add('limit', __('games.alerts.limit_reached', ['max' => GameAlert::MAX_PER_USER]));
                }
            },
        ];
    }

    /**
     * Only the non-empty filters that apply to upcoming games, normalized for storage.
     *
     * @return array<string, mixed>
     */
    public function alertFilters(): array
    {
        $validated = $this->validated();
        $filters = [];

        foreach (['q', 'organizer'] as $textKey) {
            $value = trim((string) ($validated[$textKey] ?? ''));
            if ($value !== '') {
                $filters[$textKey] = $value;
            }
        }

        if (! empty($validated['word_groups'])) {
            $filters['word_groups'] = array_values(array_unique($validated['word_groups']));
            if (isset($validated['word_groups_match'])) {
                $filters['word_groups_match'] = $validated['word_groups_match'];
            }
        }

        foreach (['starts_from', 'starts_before', 'drawers'] as $scalarKey) {
            if (isset($validated[$scalarKey]) && $validated[$scalarKey] !== '') {
                $filters[$scalarKey] = $validated[$scalarKey];
            }
        }

        foreach (['time_slots', 'sizes', 'lengths', 'locations', 'modes'] as $listKey) {
            if (! empty($validated[$listKey])) {
                $filters[$listKey] = array_values(array_unique($validated[$listKey]));
            }
        }

        if (! empty($validated['weekdays'])) {
            $filters['weekdays'] = array_values(array_unique(array_map('intval', $validated['weekdays'])));
        }

        return $filters;
    }

    public function resolvedTimeZoneName(): string
    {
        return $this->viewerTimeZone()->getName();
    }
}
