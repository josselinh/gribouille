import type { GamePlacePayload } from '@/api/games';
import { i18n, intlLocale } from '@/lib/i18n';
import { SCORE_THRESHOLD_MAX } from '@/lib/words';
import type { Game, GameMode, GameRoomSettings } from '@/types/models';

/** Limits of a game, matching `App\Models\Game`. */
export const GAME_MIN_CAPACITY = 2;
/** Minimum players required for Telephone mode. */
export const GAME_TELEPHONE_MIN_CAPACITY = 3;
/** Minimum players required for Impostor mode. */
export const GAME_IMPOSTOR_MIN_CAPACITY = 3;
/** Minimum players required for Intercept mode. */
export const GAME_INTERCEPT_MIN_CAPACITY = 4;
/** Minimum players required for Mimic mode. */
export const GAME_MIMIC_MIN_CAPACITY = 3;
/** Minimum players required for Spygrid mode. */
export const GAME_SPYGRID_MIN_CAPACITY = 4;
/** Minimum players required to play each mode, matching `App\Enums\GameMode::minPlayers()`. */
export const MODE_MIN_PLAYERS: Record<GameMode, number> = {
    guessing: GAME_MIN_CAPACITY,
    telephone: GAME_TELEPHONE_MIN_CAPACITY,
    impostor: GAME_IMPOSTOR_MIN_CAPACITY,
    intercept: GAME_INTERCEPT_MIN_CAPACITY,
    mimic: GAME_MIMIC_MIN_CAPACITY,
    spygrid: GAME_SPYGRID_MIN_CAPACITY,
};
/** Maximum players in a room. */
export const GAME_MAX_CAPACITY = 20;
export const GAME_DEFAULT_CAPACITY = 8;
export const GAME_DURATIONS_MINUTES = [15, 30, 45, 60, 90, 120, 180, 240] as const;
export const GAME_DEFAULT_DURATION_MINUTES = 60;
export const GAME_MAX_MONTHS_AHEAD = 3;
export const GAME_DESCRIPTION_MAX_LENGTH = 500;
/**
 * How long before the start the game's rules no longer change (`GamePlay::OPENS_MINUTES_BEFORE`).
 */
export const ROOM_OPENS_MINUTES_BEFORE = 10;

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
export const IMPOSTOR_GUESS_VOTE_SECONDS = [15, 20, 30, 45, 60] as const;
export const IMPOSTOR_GUESS_MAX_LENGTH = 100;
export const INTERCEPT_ROUNDS = [1, 2, 3, 4, 5] as const;
export const INTERCEPT_CLUES_COUNTS = [2, 3, 4, 5] as const;
export const INTERCEPT_MAX_GUESSES = [1, 2, 3, 4, 5] as const;
export const INTERCEPT_GUESSERS_PER_TEAM = [1, 2, 3] as const;
export const INTERCEPT_CHOOSING_SECONDS = [null, 15, 20, 30, 45, 60] as const;
export const INTERCEPT_WRITING_SECONDS = [null, 60, 90, 120, 180, 240] as const;
export const INTERCEPT_COMPARING_SECONDS = [null, 30, 45, 60, 90, 120] as const;
export const INTERCEPT_GUESSING_SECONDS = [null, 30, 45, 60, 90, 120] as const;
export const INTERCEPT_CLUE_MAX_LENGTH = 60;
export const INTERCEPT_GUESS_MAX_LENGTH = 100;
export const INTERCEPT_MESSAGE_MAX_LENGTH = 300;
export const MIMIC_GRID_SIZES = [9, 12, 16] as const;
export const MIMIC_LAPS = [1, 2] as const;
export const MIMIC_CLUE_SECONDS = [null, 20, 30, 45, 60, 90] as const;
export const MIMIC_VOTING_SECONDS = [null, 30, 45, 60, 90, 120] as const;
export const MIMIC_GUESSING_SECONDS = [null, 15, 20, 30, 45, 60] as const;
export const MIMIC_CLUE_MAX_LENGTH = 60;
export const SPYGRID_GRID_SIZES = [16, 25] as const;
export const SPYGRID_CLUE_SECONDS = [null, 45, 60, 90, 120, 180] as const;
export const SPYGRID_GUESSING_SECONDS = [null, 60, 90, 120, 180, 240] as const;
export const SPYGRID_CLUE_MAX_LENGTH = 60;
export const DEFAULT_ROOM_SETTINGS: GameRoomSettings = {
    mode: 'guessing',
    turn_seconds: 80,
    choosing_seconds: 15,
    word_choices: 3,
    revealed_letters: 0,
    shows_first_letter: false,
    shows_word_group: false,
    only_organizer_draws: false,
    description_seconds: 30,
    max_chain_steps: 6,
    impostor_laps: 2,
    voting_seconds: 60,
    guessing_seconds: 20,
    guess_vote_seconds: 30,
    intercept_rounds: 3,
    intercept_clues_count: 3,
    intercept_max_guesses: 3,
    intercept_clue_reveal_mode: 'one_by_one',
    intercept_guessers_per_team: 1,
    intercept_choosing_seconds: 30,
    intercept_writing_seconds: 120,
    intercept_comparing_seconds: 60,
    intercept_guessing_seconds: 60,
    mimic_grid_size: 16,
    mimic_clue_laps: 1,
    mimic_clue_seconds: 45,
    mimic_voting_seconds: 60,
    mimic_guessing_seconds: 30,
    spygrid_grid_size: 25,
    spygrid_clue_seconds: 90,
    spygrid_guessing_seconds: 120,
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

/** The rules of a game as the planning form edits them. */
export interface GamePlaceSettings extends GameRoomSettings {
    excludes_low_scored: boolean;
    score_threshold: number;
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
        ...room,
        random_word: room.word_choices === 0,
        word_choices: room.word_choices === 0 ? DEFAULT_ROOM_SETTINGS.word_choices : room.word_choices,
    };
}

/** What planning or editing sends of the room and word filtering settings. */
export function placePayload(settings: GamePlaceSettings): GamePlacePayload {
    return {
        score_threshold: settings.excludes_low_scored ? settings.score_threshold : null,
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
        guess_vote_seconds: settings.guess_vote_seconds,
        intercept_rounds: settings.intercept_rounds,
        intercept_clues_count: settings.intercept_clues_count,
        intercept_max_guesses: settings.intercept_max_guesses,
        intercept_clue_reveal_mode: settings.intercept_clue_reveal_mode,
        intercept_guessers_per_team: settings.intercept_guessers_per_team,
        intercept_choosing_seconds: settings.intercept_choosing_seconds,
        intercept_writing_seconds: settings.intercept_writing_seconds,
        intercept_comparing_seconds: settings.intercept_comparing_seconds,
        intercept_guessing_seconds: settings.intercept_guessing_seconds,
        mimic_grid_size: settings.mimic_grid_size,
        mimic_clue_laps: settings.mimic_clue_laps,
        mimic_clue_seconds: settings.mimic_clue_seconds,
        mimic_voting_seconds: settings.mimic_voting_seconds,
        mimic_guessing_seconds: settings.mimic_guessing_seconds,
        spygrid_grid_size: settings.spygrid_grid_size,
        spygrid_clue_seconds: settings.spygrid_clue_seconds,
        spygrid_guessing_seconds: settings.spygrid_guessing_seconds,
    };
}

/** Human-readable list of a room's configured rules, shared by the game page and the waiting room dialog. */
export function formatRoomRules(
    room: GameRoomSettings,
    t: (key: string, values?: Record<string, unknown>, plural?: number) => string,
): string[] {
    const minPlayers = t('games.rules.minPlayers', { n: MODE_MIN_PLAYERS[room.mode] });

    if (room.mode === 'telephone') {
        return [
            t('games.rules.modeTelephone'),
            minPlayers,
            t('games.rules.drawSeconds', { n: room.turn_seconds }),
            t('games.rules.descriptionSeconds', { n: room.description_seconds }),
            room.max_chain_steps !== null
                ? t('games.rules.maxChainSteps', { n: room.max_chain_steps })
                : t('games.rules.unlimitedChainSteps'),
            room.shows_word_group ? t('games.rules.showsWordGroup') : null,
        ].filter((rule): rule is string => rule !== null);
    }
    if (room.mode === 'spygrid') {
        return [
            t('games.rules.modeSpygrid'),
            minPlayers,
            t('games.rules.spygridGridSize', { n: room.spygrid_grid_size }),
        ];
    }
    if (room.mode === 'mimic') {
        return [
            t('games.rules.modeMimic'),
            minPlayers,
            t('games.rules.mimicGridSize', { n: room.mimic_grid_size }),
            t('games.rules.mimicClueLaps', { n: room.mimic_clue_laps }, room.mimic_clue_laps),
            room.shows_word_group ? t('games.rules.showsWordGroup') : null,
        ].filter((rule): rule is string => rule !== null);
    }
    if (room.mode === 'intercept') {
        return [
            t('games.rules.modeIntercept'),
            minPlayers,
            t('games.rules.interceptRounds', { n: room.intercept_rounds }, room.intercept_rounds),
            t('games.rules.interceptCluesCount', { n: room.intercept_clues_count }),
            t('games.rules.interceptMaxGuesses', { n: room.intercept_max_guesses }, room.intercept_max_guesses),
            room.intercept_clue_reveal_mode === 'all'
                ? t('games.rules.interceptRevealAll')
                : t('games.rules.interceptRevealOneByOne'),
            t('games.rules.interceptGuessersPerTeam', { n: room.intercept_guessers_per_team }, room.intercept_guessers_per_team),
            room.shows_word_group ? t('games.rules.showsWordGroup') : null,
        ].filter((rule): rule is string => rule !== null);
    }
    if (room.mode === 'impostor') {
        return [
            t('games.rules.modeImpostor'),
            minPlayers,
            t('games.rules.impostorTurnSeconds', { n: room.turn_seconds }),
            t('games.rules.impostorLaps', { n: room.impostor_laps }, room.impostor_laps),
            t('games.rules.votingSeconds', { n: room.voting_seconds }),
            t('games.rules.guessingSeconds', { n: room.guessing_seconds }),
            t('games.rules.guessVoteSeconds', { n: room.guess_vote_seconds }),
            room.shows_word_group ? t('games.rules.showsWordGroupImpostor') : null,
        ].filter((rule): rule is string => rule !== null);
    }

    return [
        minPlayers,
        t('games.rules.turnSeconds', { n: room.turn_seconds }),
        room.word_choices > 0 ? t('games.rules.choosingSeconds', { n: room.choosing_seconds }) : null,
        room.word_choices === 0 ? t('games.rules.randomWord') : t('games.rules.wordChoices', { n: room.word_choices }, room.word_choices),
        t('games.rules.revealedLetters', { n: room.revealed_letters }, room.revealed_letters),
        room.shows_first_letter ? t('games.rules.showsFirstLetter') : null,
        room.shows_word_group ? t('games.rules.showsWordGroup') : null,
        room.only_organizer_draws ? t('games.rules.onlyOrganizerDraws') : null,
    ].filter((rule): rule is string => rule !== null);
}
