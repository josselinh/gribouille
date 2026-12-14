<?php

namespace App\Models\Concerns;

use App\Enums\Locale;
use App\Models\WordGroup;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Title given to a game whose organizer leaves it empty (`games.generated_title` translations, in the game's language,
 * since the title is content): the moment of the day it starts in the organizer's time zone prefixed with its emoji,
 * then the names of its groups ("🌆 Soirée Animaux et Métiers"), those giving it the most words first, two at most
 * then how many others, a single one when two would not fit, cut as a last resort to fit in the title's length.
 */
trait HasGeneratedTitle
{
    /**
     * Moments of the day, each starting at its hour in the organizer's time zone (the night runs until 5 the next
     * morning).
     *
     * @var array<int, string>
     */
    private const array TITLE_MOMENTS = [0 => 'night', 5 => 'morning', 11 => 'noon', 14 => 'afternoon', 18 => 'evening', 23 => 'night'];

    /**
     * Emoji prefixed to each moment of the day in generated titles, across every language.
     *
     * @var array<string, string>
     */
    private const array MOMENT_EMOJIS = [
        'morning' => '🌅',
        'noon' => '🍽️',
        'afternoon' => '☀️',
        'evening' => '🌆',
        'night' => '🌙',
    ];

    /**
     * @param  Collection<int, WordGroup>  $wordGroups  with their `words_count`
     */
    public static function generatedTitle(Locale $language, CarbonInterface $start, string $timezone, Collection $wordGroups): string
    {
        $locale = $language->value;
        $hour = $start->copy()->setTimezone($timezone)->hour;
        $moment = collect(self::TITLE_MOMENTS)->filter(fn (string $moment, int $from): bool => $hour >= $from)->last();
        $when = self::MOMENT_EMOJIS[$moment].' '.__("games.generated_title.moments.{$moment}", [], $locale);
        if ($wordGroups->isEmpty()) {
            return $when;
        }
        $maxLength = self::TITLE_MAX_LENGTH - mb_strlen(__('games.generated_title.title', ['when' => $when, 'groups' => ''], $locale));

        return __('games.generated_title.title', ['when' => $when, 'groups' => self::wordGroupsLabel($wordGroups, $maxLength, $locale)], $locale);
    }

    /**
     * @param  Collection<int, WordGroup>  $wordGroups
     */
    private static function wordGroupsLabel(Collection $wordGroups, int $maxLength, string $locale): string
    {
        $names = $wordGroups
            ->sortBy([['words_count', 'desc'], fn (WordGroup $a, WordGroup $b): int => strcasecmp($a->name, $b->name)])
            ->map(fn (WordGroup $wordGroup): string => trim($wordGroup->name))
            ->values();
        $naming = function (int $named) use ($names, $locale): string {
            $others = $names->count() - $named;
            $parameters = ['first' => $names[0], 'second' => $names[1] ?? '', 'n' => $others];
            if ($others === 0) {
                return $named === 1 ? $names[0] : __('games.generated_title.two', $parameters, $locale);
            }

            return trans_choice($named === 1 ? 'games.generated_title.one_and_others' : 'games.generated_title.two_and_others', $others, $parameters, $locale);
        };
        $label = $names->count() > 1 && mb_strlen($naming(2)) <= $maxLength ? $naming(2) : $naming(1);

        return mb_strlen($label) <= $maxLength ? $label : rtrim(mb_substr($label, 0, $maxLength - 1)).'…';
    }
}
