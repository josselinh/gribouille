import type { GamePlacePayload } from '@/api/games';
import { i18n, intlLocale } from '@/lib/i18n';
import { SCORE_THRESHOLD_MAX, SKRIBBL_MAX_CHARACTERS } from '@/lib/wordExport';
import type { Game, GameLocation, WordSeparator } from '@/types/models';

/** Limits of a game, matching `App\Models\Game`. */
export const GAME_MIN_CAPACITY = 2;
/** Skribbl.io's limit of players in a private room. */
export const GAME_MAX_CAPACITY = 20;
export const GAME_DEFAULT_CAPACITY = 8;
export const GAME_DURATIONS_MINUTES = [15, 30, 45, 60, 90, 120, 180, 240] as const;
export const GAME_DEFAULT_DURATION_MINUTES = 60;
export const GAME_MAX_MONTHS_AHEAD = 3;
export const GAME_DESCRIPTION_MAX_LENGTH = 500;
/** How long before the start the organizer can publish the link of the room. */
export const GAME_LINK_OPENS_MINUTES_BEFORE = 30;
/** As many groups as a game takes (`App\Models\Game::MAX_WORD_GROUPS`). */
export const GAME_MAX_WORD_GROUPS = 50;
export const GAME_TITLE_MAX_LENGTH = 80;

/** The groups of a prepared game, as its address gives them (`?groups=id,id`), as many as a game takes. */
export function preparedWordGroupIds(groups: unknown): string[] {
    return String(groups ?? '')
        .split(',')
        .filter(Boolean)
        .slice(0, GAME_MAX_WORD_GROUPS);
}

/**
 * Title offered to a game from its groups: those giving it the most words named, two at most, then how many others
 * ("Animals, Food and 3 others"), a single one when two would not fit, cut as a last resort. Null without groups.
 */
export function gameTitleFromWordGroups(wordGroups: { name: string; wordsCount: number }[]): string | null {
    if (wordGroups.length === 0) {
        return null;
    }
    const names = [...wordGroups]
        .sort((a, b) => b.wordsCount - a.wordsCount || a.name.localeCompare(b.name, intlLocale()))
        .map((wordGroup) => wordGroup.name.trim());
    const [first = '', second = ''] = names;
    const titleNaming = (named: number): string => {
        const others = names.length - named;
        if (named === 1) {
            return others === 0 ? first : i18n.global.t('games.form.groupsTitle.oneAndOthers', { first, n: others }, others);
        }

        return others === 0
            ? i18n.global.t('games.form.groupsTitle.two', { first, second })
            : i18n.global.t('games.form.groupsTitle.twoAndOthers', { first, second, n: others }, others);
    };
    const title = names.length > 1 && titleNaming(2).length <= GAME_TITLE_MAX_LENGTH ? titleNaming(2) : titleNaming(1);

    return title.length <= GAME_TITLE_MAX_LENGTH ? title : `${title.slice(0, GAME_TITLE_MAX_LENGTH - 1).trimEnd()}…`;
}

/**
 * Until when before the start each reminder can still be asked for, matching the windows of `SendGameReminders`: the
 * day before is sent from 24 h until 23 h before the start, the hour before from 60 until 45 minutes before.
 */
const REMINDER_LATEST_MS = { day: 23 * 60 * 60_000, hour: 45 * 60_000 } as const;

/** Whether the reminder can still be sent before the game starts. */
export function canStillRemind(game: Pick<Game, 'scheduled_at'>, reminder: 'day' | 'hour', now: Date = new Date()): boolean {
    return new Date(game.scheduled_at).getTime() - now.getTime() > REMINDER_LATEST_MS[reminder];
}

/** The time zone of the device (IANA), in which a new game is presented. */
export function deviceTimeZone(): string {
    return Intl.DateTimeFormat().resolvedOptions().timeZone;
}

/** The city of a time zone, e.g. "New York" for "America/New_York". */
export function timeZoneCity(timeZone: string): string {
    return (timeZone.split('/').pop() ?? timeZone).replaceAll('_', ' ');
}

const dateTimeFormatters = new Map<string, Intl.DateTimeFormat>();

function formatter(timeZone: string, withDate: boolean): Intl.DateTimeFormat {
    const key = `${intlLocale()}|${timeZone}|${withDate}`;
    let cached = dateTimeFormatters.get(key);
    if (!cached) {
        cached = new Intl.DateTimeFormat(intlLocale(), {
            ...(withDate ? { weekday: 'long', day: 'numeric', month: 'long' } : {}),
            hour: '2-digit',
            minute: '2-digit',
            timeZone,
        });
        dateTimeFormatters.set(key, cached);
    }

    return cached;
}

/** When a game starts, in the given time zone: "Saturday 12 December, 20:00". */
export function formatGameStart(isoDate: string, timeZone: string): string {
    return formatter(timeZone, true).format(new Date(isoDate));
}

/**
 * When a game starts for the device, when its time zone shows another time than the game's: "14:00", or "Saturday 12
 * December, 02:00" on another day. Null when the device shows the same time.
 */
export function formatLocalGameStart(isoDate: string, timeZone: string): string | null {
    const local = deviceTimeZone();
    const date = new Date(isoDate);
    if (formatter(local, true).format(date) === formatter(timeZone, true).format(date)) {
        return null;
    }
    const sameDay = calendarDay(date, local) === calendarDay(date, timeZone);

    return sameDay ? formatter(local, false).format(date) : formatter(local, true).format(date);
}

/** The calendar day of a date in a time zone, e.g. "2026-12-12". */
function calendarDay(date: Date, timeZone: string): string {
    return new Intl.DateTimeFormat('en-CA', { year: 'numeric', month: '2-digit', day: '2-digit', timeZone }).format(date);
}

/** "1 h 30", "45 min". */
export function formatDuration(minutes: number): string {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return hours === 0
        ? i18n.global.t('games.duration.minutes', { minutes })
        : i18n.global.t(rest === 0 ? 'games.duration.hours' : 'games.duration.hoursMinutes', { hours, minutes: String(rest).padStart(2, '0') });
}

/** Dates of an event for Google Calendar: `20270115T183000Z/20270115T193000Z`. */
function googleDates(game: Pick<Game, 'scheduled_at' | 'ends_at'>): string {
    const format = (isoDate: string) => new Date(isoDate).toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '');

    return `${format(game.scheduled_at)}/${format(game.ends_at)}`;
}

/** Address adding the game to Google Calendar, with a link to its page. */
export function googleCalendarUrl(game: Game, pageUrl: string): string {
    const params = new URLSearchParams({
        action: 'TEMPLATE',
        text: i18n.global.t('games.calendar.eventTitle', { name: game.title }),
        dates: googleDates(game),
        details: [game.description, i18n.global.t('games.calendar.eventDetails', { url: pageUrl })].filter(Boolean).join('\n\n'),
        ctz: game.timezone,
    });

    return `https://calendar.google.com/calendar/render?${params.toString()}`;
}

/** The place of a game and its export settings as the planning form edits them. */
export interface GamePlaceSettings {
    location: GameLocation;
    room_url: string;
    word_separator: WordSeparator;
    limits_characters: boolean;
    max_characters: number;
    draws_words: boolean;
    draw_count: number;
    excludes_low_scored: boolean;
    score_threshold: number;
    removes_duplicates: boolean;
    shuffles_words: boolean;
}

/** Limit of characters (elsewhere) and number of words to draw offered when the organizer turns them on. */
export const DEFAULT_MAX_CHARACTERS = 5000;
export const DEFAULT_DRAW_COUNT = 50;

/**
 * The settings of a new game (Skribbl.io within its limit of characters, the options on, no drawing), those of a former
 * game planned again, without its link, or those of a game edited, with its link (`withLink`).
 */
export function placeSettingsOf(game?: Game, withLink = false): GamePlaceSettings {
    const settings = game?.export;
    const location = game?.location === 'other' ? 'other' : 'skribbl';

    return {
        location,
        room_url: withLink ? (game?.room_url ?? '') : '',
        word_separator: location === 'other' ? (settings?.word_separator ?? 'comma') : 'comma',
        limits_characters: location === 'skribbl' || settings?.max_characters != null,
        max_characters: settings?.max_characters ?? (location === 'skribbl' ? SKRIBBL_MAX_CHARACTERS : DEFAULT_MAX_CHARACTERS),
        draws_words: settings?.draw_count != null,
        draw_count: settings?.draw_count ?? DEFAULT_DRAW_COUNT,
        excludes_low_scored: settings ? settings.score_threshold !== null : true,
        score_threshold: settings?.score_threshold ?? SCORE_THRESHOLD_MAX,
        removes_duplicates: settings?.removes_duplicates ?? true,
        shuffles_words: settings?.shuffles_words ?? true,
    };
}

/** What planning sends of the place and export settings: Skribbl.io always takes commas and a limit of characters. */
export function placePayload(settings: GamePlaceSettings): GamePlacePayload {
    const isSkribbl = settings.location === 'skribbl';

    return {
        location: settings.location,
        room_url: settings.room_url.trim() || null,
        word_separator: isSkribbl ? 'comma' : settings.word_separator,
        max_characters: isSkribbl || settings.limits_characters ? Number(settings.max_characters) : null,
        draw_count: settings.draws_words ? Number(settings.draw_count) : null,
        score_threshold: settings.excludes_low_scored ? settings.score_threshold : null,
        removes_duplicates: settings.removes_duplicates,
        shuffles_words: settings.shuffles_words,
    };
}
