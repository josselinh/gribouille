import { GAME_TITLE_MAX_LENGTH } from '@/lib/games';
import type { Locale } from '@/types/models';

export interface TitleWordGroup {
    name: string;
    wordsCount: number;
}

type DayMoment = 'morning' | 'noon' | 'afternoon' | 'evening' | 'night';

/**
 * Moments of the day matching `App\Models\Concerns\HasGeneratedTitle::TITLE_MOMENTS`.
 * Each entry starts at `from` hour in the organizer's local clock (night runs until 5:00).
 */
const TITLE_MOMENTS: readonly { from: number; moment: DayMoment }[] = [
    { from: 0, moment: 'night' },
    { from: 5, moment: 'morning' },
    { from: 11, moment: 'noon' },
    { from: 14, moment: 'afternoon' },
    { from: 18, moment: 'evening' },
    { from: 23, moment: 'night' },
];

const MOMENT_EMOJIS: Record<DayMoment, string> = {
    morning: '🌅',
    noon: '🍽️',
    afternoon: '☀️',
    evening: '🌆',
    night: '🌙',
};

interface GeneratedTitleStrings {
    title: (when: string, groups: string) => string;
    moments: Record<DayMoment, string>;
    two: (first: string, second: string) => string;
    twoAndOthers: (first: string, second: string, n: number) => string;
    oneAndOthers: (first: string, n: number) => string;
}

/**
 * Strings mirroring `lang/{en,fr,de}/games.php` (`generated_title`), in the language of the game itself.
 */
const GENERATED_TITLE_STRINGS: Record<Locale, GeneratedTitleStrings> = {
    en: {
        title: (when, groups) => `${when}: ${groups}`,
        moments: {
            morning: 'Morning',
            noon: 'Lunch break',
            afternoon: 'Afternoon',
            evening: 'Evening',
            night: 'Late night',
        },
        two: (first, second) => `${first} and ${second}`,
        twoAndOthers: (first, second, n) => `${first}, ${second} and ${n} ${n === 1 ? 'other' : 'others'}`,
        oneAndOthers: (first, n) => `${first} and ${n} ${n === 1 ? 'other' : 'others'}`,
    },
    fr: {
        title: (when, groups) => `${when} ${groups}`,
        moments: {
            morning: 'Matinée',
            noon: 'Pause de midi',
            afternoon: 'Après-midi',
            evening: 'Soirée',
            night: 'Nuit blanche',
        },
        two: (first, second) => `${first} et ${second}`,
        twoAndOthers: (first, second, n) => `${first}, ${second} et ${n} ${n === 1 ? 'autre' : 'autres'}`,
        oneAndOthers: (first, n) => `${first} et ${n} ${n === 1 ? 'autre' : 'autres'}`,
    },
    de: {
        title: (when, groups) => `${when}: ${groups}`,
        moments: {
            morning: 'Vormittag',
            noon: 'Mittagspause',
            afternoon: 'Nachmittag',
            evening: 'Abend',
            night: 'Nachtschicht',
        },
        two: (first, second) => `${first} und ${second}`,
        twoAndOthers: (first, second, n) => `${first}, ${second} und ${n} ${n === 1 ? 'weiteres' : 'weitere'}`,
        oneAndOthers: (first, n) => `${first} und ${n} ${n === 1 ? 'weiteres' : 'weitere'}`,
    },
};

function momentForHour(hour: number): DayMoment {
    let current: DayMoment = 'night';
    for (const entry of TITLE_MOMENTS) {
        if (hour >= entry.from) {
            current = entry.moment;
        }
    }

    return current;
}

function wordGroupsLabel(wordGroups: readonly TitleWordGroup[], maxLength: number, strings: GeneratedTitleStrings): string {
    const names = [...wordGroups]
        .sort((a, b) => {
            if (b.wordsCount !== a.wordsCount) {
                return b.wordsCount - a.wordsCount;
            }

            return a.name.toLowerCase().localeCompare(b.name.toLowerCase());
        })
        .map((wordGroup) => wordGroup.name.trim());

    const format = (named: number): string => {
        const others = names.length - named;
        const first = names[0] ?? '';
        const second = names[1] ?? '';
        if (others === 0) {
            return named === 1 ? first : strings.two(first, second);
        }

        return named === 1 ? strings.oneAndOthers(first, others) : strings.twoAndOthers(first, second, others);
    };

    const label = names.length > 1 && format(2).length <= maxLength ? format(2) : format(1);

    return label.length <= maxLength ? label : `${label.slice(0, Math.max(0, maxLength - 1)).trimEnd()}…`;
}

/**
 * Computes the auto-generated title of a game matching `App\Models\Concerns\HasGeneratedTitle::generatedTitle()`.
 */
export function generateGameTitle(language: Locale, scheduledAt: Date, wordGroups: readonly TitleWordGroup[]): string {
    const strings = GENERATED_TITLE_STRINGS[language] ?? GENERATED_TITLE_STRINGS.en;
    const hour = Number.isNaN(scheduledAt.getTime()) ? new Date().getHours() : scheduledAt.getHours();
    const moment = momentForHour(hour);
    const when = `${MOMENT_EMOJIS[moment]} ${strings.moments[moment]}`;

    if (wordGroups.length === 0) {
        return when;
    }

    const maxLength = GAME_TITLE_MAX_LENGTH - strings.title(when, '').length;

    return strings.title(when, wordGroupsLabel(wordGroups, maxLength, strings));
}
