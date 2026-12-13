import type { GamePlacePayload } from '@/api/games';
import { i18n, intlLocale } from '@/lib/i18n';
import { SCORE_THRESHOLD_MAX, SKRIBBL_MAX_CHARACTERS } from '@/lib/wordExport';
import type { Game, GameLocation, GameRoomSettings, WordSeparator } from '@/types/models';

/** Limits of a game, matching `App\Models\Game`. */
export const GAME_MIN_CAPACITY = 2;
/** Skribbl.io's limit of players in a private room. */
export const GAME_MAX_CAPACITY = 20;
export const GAME_DEFAULT_CAPACITY = 8;
export const GAME_DURATIONS_MINUTES = [15, 30, 45, 60, 90, 120, 180, 240] as const;
export const GAME_DEFAULT_DURATION_MINUTES = 60;
export const GAME_MAX_MONTHS_AHEAD = 3;
export const GAME_DESCRIPTION_MAX_LENGTH = 500;
/**
 * How long before the start the players see the link of the game, the room on Gribouille opens by itself, and its
 * place and rules no longer change (`Game::LINK_OPENS_MINUTES_BEFORE`).
 */
export const GAME_LINK_OPENS_MINUTES_BEFORE = 10;

/** How long before the start the room of a game played on Gribouille opens by itself (`GamePlay::OPENS_MINUTES_BEFORE`). */
export const ROOM_OPENS_MINUTES_BEFORE = GAME_LINK_OPENS_MINUTES_BEFORE;

/** How long after the start the play launches by itself while its organizer is away (`GamePlay::AUTOMATIC_START_MINUTES_AFTER`). */
export const ROOM_LAUNCHES_MINUTES_AFTER = 5;

/** The settings of a room on Gribouille offered, matching `App\Models\GamePlay`. */
export const ROOM_TURN_SECONDS = [30, 45, 60, 80, 100, 120, 150, 180, 240] as const;
/** The times the drawer may have to pick their word (`GamePlay::CHOOSING_SECONDS`). */
export const ROOM_CHOOSING_SECONDS = [10, 15, 20, 30, 45, 60] as const;
/** A number of words offered of 0 is "random": the drawer gets one word, picked at random, without choosing. */
export const ROOM_MAX_WORD_CHOICES = 5;
export const ROOM_MAX_REVEALED_LETTERS = 5;
export const DEFAULT_ROOM_SETTINGS: GameRoomSettings = { turn_seconds: 80, choosing_seconds: 15, word_choices: 3, revealed_letters: 2, shows_first_letter: true, shows_word_group: true };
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

/** A time of a game in the given time zone, without its date: "21:30". */
export function formatGameTime(isoDate: string, timeZone: string): string {
    return formatter(timeZone, false).format(new Date(isoDate));
}

/** The day of a game in the given time zone, without its time: "Saturday 12 December". */
export function formatGameDay(isoDate: string, timeZone: string): string {
    return new Intl.DateTimeFormat(intlLocale(), { weekday: 'long', day: 'numeric', month: 'long', timeZone }).format(new Date(isoDate));
}

/**
 * The time range of a game for the device, when its time zone shows another time than the game's: "14:00 – 15:00", with
 * the day of the start when it differs. Null when the device shows the same time.
 */
export function formatLocalGameRange(startsAt: string, endsAt: string, timeZone: string): string | null {
    const local = deviceTimeZone();
    const start = new Date(startsAt);
    if (formatter(local, true).format(start) === formatter(timeZone, true).format(start)) {
        return null;
    }
    // Not `formatRange`: it adds the dates when the game ends after midnight.
    const range = `${formatGameTime(startsAt, local)} – ${formatGameTime(endsAt, local)}`;

    return calendarDay(start, local) === calendarDay(start, timeZone) ? range : `${formatGameDay(startsAt, local)}, ${range}`;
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
        text: i18n.global.t(`games.calendar.eventTitle.${game.location}`, { name: game.title }),
        dates: googleDates(game),
        details: [game.description, i18n.global.t('games.calendar.eventDetails', { url: pageUrl })].filter(Boolean).join('\n\n'),
        ctz: game.timezone,
    });

    return `https://calendar.google.com/calendar/render?${params.toString()}`;
}

/** The place of a game and its export settings as the planning form edits them. */
export interface GamePlaceSettings extends GameRoomSettings {
    location: GameLocation;
    room_url: string;
    word_separator: WordSeparator;
    limits_characters: boolean;
    max_characters: number;
    excludes_low_scored: boolean;
    score_threshold: number;
    removes_duplicates: boolean;
    shuffles_words: boolean;
}

/** Limit of characters (elsewhere) offered when the organizer turns it on. */
export const DEFAULT_MAX_CHARACTERS = 5000;

/**
 * The settings of a new game (played on Gribouille, the options on, no drawing), a former game planned
 * again included, or those of a game edited, with its link (`withLink`).
 */
export function placeSettingsOf(game?: Game, withLink = false): GamePlaceSettings {
    const settings = game?.export;
    const location: GameLocation = game?.location ?? 'gribouille';

    return {
        location,
        room_url: withLink ? (game?.room_url ?? '') : '',
        word_separator: location === 'other' ? (settings?.word_separator ?? 'comma') : 'comma',
        limits_characters: location === 'skribbl' || settings?.max_characters != null,
        max_characters: settings?.max_characters ?? (location === 'skribbl' ? SKRIBBL_MAX_CHARACTERS : DEFAULT_MAX_CHARACTERS),
        excludes_low_scored: settings ? settings.score_threshold !== null : true,
        score_threshold: settings?.score_threshold ?? SCORE_THRESHOLD_MAX,
        removes_duplicates: settings?.removes_duplicates ?? true,
        shuffles_words: settings?.shuffles_words ?? true,
        ...(game?.room ?? DEFAULT_ROOM_SETTINGS),
    };
}

/**
 * What planning sends of the place and export settings: Skribbl.io always takes commas and a limit of characters;
 * Gribouille, no link nor list to export, but the settings of its room.
 */
export function placePayload(settings: GamePlaceSettings): GamePlacePayload {
    const isSkribbl = settings.location === 'skribbl';
    const isOnGribouille = settings.location === 'gribouille';

    return {
        location: settings.location,
        room_url: isOnGribouille ? null : settings.room_url.trim() || null,
        word_separator: settings.location === 'other' ? settings.word_separator : 'comma',
        max_characters: !isOnGribouille && (isSkribbl || settings.limits_characters) ? Number(settings.max_characters) : null,
        score_threshold: settings.excludes_low_scored ? settings.score_threshold : null,
        removes_duplicates: settings.removes_duplicates,
        shuffles_words: isOnGribouille || settings.shuffles_words,
        ...(isOnGribouille
            ? {
                  turn_seconds: settings.turn_seconds,
                  choosing_seconds: settings.choosing_seconds,
                  word_choices: settings.word_choices,
                  revealed_letters: settings.revealed_letters,
                  shows_first_letter: settings.shows_first_letter,
                  shows_word_group: settings.shows_word_group,
              }
            : {}),
    };
}
