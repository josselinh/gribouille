import type { GamePlacePayload } from '@/api/games';
import { i18n, intlLocale } from '@/lib/i18n';
import { SCORE_THRESHOLD_MAX } from '@/lib/words';
import type { Game, GameRoomSettings } from '@/types/models';

/** Limits of a game, matching `App\Models\Game`. */
export const GAME_MIN_CAPACITY = 2;
/** Minimum players required for Telephone mode. */
export const GAME_TELEPHONE_MIN_CAPACITY = 3;
/** Minimum players required for Impostor mode. */
export const GAME_IMPOSTOR_MIN_CAPACITY = 4;
/** Maximum players in a room. */
export const GAME_MAX_CAPACITY = 20;
export const GAME_DEFAULT_CAPACITY = 8;
export const GAME_DURATIONS_MINUTES = [15, 30, 45, 60, 90, 120, 180, 240] as const;
export const GAME_DEFAULT_DURATION_MINUTES = 60;
export const GAME_MAX_MONTHS_AHEAD = 3;
export const GAME_DESCRIPTION_MAX_LENGTH = 500;
/**
 * How long before the start the room opens by itself and the game's rules no longer change (`GamePlay::OPENS_MINUTES_BEFORE`).
 */
export const ROOM_OPENS_MINUTES_BEFORE = 10;

/** How long after the start the play launches by itself while its organizer is away (`GamePlay::AUTOMATIC_START_MINUTES_AFTER`). */
export const ROOM_LAUNCHES_MINUTES_AFTER = 5;

/** The settings of a room on Gribouille offered, matching `App\Models\GamePlay`. */
export const ROOM_TURN_SECONDS = [30, 45, 60, 80, 100, 120, 150, 180, 240] as const;
/** The times the drawer may have to pick their word (`GamePlay::CHOOSING_SECONDS`). */
export const ROOM_CHOOSING_SECONDS = [10, 15, 20, 30, 45, 60] as const;
/** A number of words offered of 0 is "random": the drawer gets one word, picked at random, without choosing. */
export const ROOM_MIN_WORD_CHOICES = 2;
export const ROOM_MAX_WORD_CHOICES = 5;
export const ROOM_MAX_REVEALED_LETTERS = 5;
export const ROOM_DESCRIPTION_SECONDS = [15, 20, 30, 45, 60, 90, 120] as const;
export const ROOM_CHAIN_STEPS_OPTIONS = [4, 6, 8, 10, null] as const;
export const TELEPHONE_DESCRIPTION_MAX_LENGTH = 120;
export const IMPOSTOR_TURN_SECONDS = [10, 15, 20, 30, 45] as const;
export const IMPOSTOR_LAPS = [1, 2, 3] as const;
export const IMPOSTOR_VOTING_SECONDS = [30, 45, 60, 90, 120] as const;
export const IMPOSTOR_GUESSING_SECONDS = [15, 20, 30, 45] as const;
export const IMPOSTOR_GUESS_MAX_LENGTH = 100;
export const DEFAULT_ROOM_SETTINGS: GameRoomSettings = {
    mode: 'guessing',
    turn_seconds: 80,
    choosing_seconds: 15,
    word_choices: 3,
    revealed_letters: 2,
    shows_first_letter: true,
    shows_word_group: true,
    only_organizer_draws: false,
    description_seconds: 30,
    max_chain_steps: 6,
    impostor_laps: 2,
    voting_seconds: 60,
    guessing_seconds: 20,
};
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

/** The time zone of the device (IANA), which a new game keeps and the filters of the games are read in. */
export function deviceTimeZone(): string {
    return Intl.DateTimeFormat().resolvedOptions().timeZone;
}

/** The city of a time zone, e.g. "New York" for "America/New_York". */
export function timeZoneCity(timeZone: string): string {
    return (timeZone.split('/').pop() ?? timeZone).replaceAll('_', ' ');
}

const dateTimeFormatters = new Map<string, Intl.DateTimeFormat>();

function formatter(withDate: boolean): Intl.DateTimeFormat {
    const key = `${intlLocale()}|${withDate}`;
    let cached = dateTimeFormatters.get(key);
    if (!cached) {
        cached = new Intl.DateTimeFormat(intlLocale(), {
            ...(withDate ? { weekday: 'long', day: 'numeric', month: 'long' } : {}),
            hour: '2-digit',
            minute: '2-digit',
        });
        dateTimeFormatters.set(key, cached);
    }

    return cached;
}

/** When a game starts, on the device's clock: "Saturday 12 December, 20:00". */
export function formatGameStart(isoDate: string): string {
    return formatter(true).format(new Date(isoDate));
}

/** A time of a game on the device's clock, without its date: "21:30". */
export function formatGameTime(isoDate: string): string {
    return formatter(false).format(new Date(isoDate));
}

/** The day of a game on the device's clock, without its time: "Saturday 12 December". */
export function formatGameDay(isoDate: string): string {
    return new Intl.DateTimeFormat(intlLocale(), { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date(isoDate));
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

/** The rules of a game as the planning form edits them. */
export interface GamePlaceSettings extends GameRoomSettings {
    excludes_low_scored: boolean;
    score_threshold: number;
    removes_duplicates: boolean;
    random_word: boolean;
}

/**
 * The settings of a new game (options on, no drawing), a former game planned again included,
 * or those of a game being edited.
 */
export function placeSettingsOf(game?: Game): GamePlaceSettings {
    const wordSettings = game?.word_settings;
    const room = game?.room ?? DEFAULT_ROOM_SETTINGS;

    return {
        excludes_low_scored: wordSettings ? wordSettings.score_threshold !== null : true,
        score_threshold: wordSettings?.score_threshold ?? SCORE_THRESHOLD_MAX,
        removes_duplicates: wordSettings?.removes_duplicates ?? true,
        ...room,
        random_word: room.word_choices === 0,
        word_choices: room.word_choices === 0 ? DEFAULT_ROOM_SETTINGS.word_choices : room.word_choices,
    };
}

/** What planning or editing sends of the room and word filtering settings. */
export function placePayload(settings: GamePlaceSettings): GamePlacePayload {
    return {
        score_threshold: settings.excludes_low_scored ? settings.score_threshold : null,
        removes_duplicates: settings.removes_duplicates,
        mode: settings.mode,
        turn_seconds: settings.turn_seconds,
        choosing_seconds: settings.choosing_seconds,
        word_choices: settings.random_word ? 0 : settings.word_choices,
        revealed_letters: settings.revealed_letters,
        shows_first_letter: settings.shows_first_letter,
        shows_word_group: settings.shows_word_group,
        only_organizer_draws: settings.mode === 'guessing' ? settings.only_organizer_draws : false,
        description_seconds: settings.description_seconds,
        max_chain_steps: settings.max_chain_steps,
        impostor_laps: settings.impostor_laps,
        voting_seconds: settings.voting_seconds,
        guessing_seconds: settings.guessing_seconds,
    };
}
