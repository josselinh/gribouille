import { deviceTimeZone } from '@/lib/games';
import { http } from '@/lib/http';
import type { PaginatedResponse, ResourceResponse } from '@/types/api';
import type {
    Game,
    GameDrawers,
    GameInvolvement,
    GameLength,
    GameMode,
    GameRegistration,
    GameReminderTime,
    GameRoomSettings,
    GameSize,
    GameSort,
    GameStatus,
    GameTimeSlot,
    GameViewer,
    GameWordSettings,
    Locale,
    SortDirection,
    Visibility,
    WordGroupsMatch,
} from '@/types/models';

/** Filters of "Find a game" (`App\Http\Requests\Concerns\FiltersGames`), shared by its list and its calendar. */
export interface GameFilters {
    /** The games the user plays without organizing them, or organizes (members). */
    involvement?: Exclude<GameInvolvement, 'all'>;
    /** In the title. */
    q?: string;
    wordGroupIds?: string[];
    /** Each of the groups, or one of them (by default). */
    wordGroupsMatch?: WordGroupsMatch;
    /** Starting from this moment (included). */
    startsFrom?: Date;
    /** Starting before this moment (excluded). */
    startsBefore?: Date;
    seatsLeft?: boolean;
    /** Leaves out the games the user plays or organizes (members). */
    notRegistered?: boolean;
    /** On the device's clock, like the days of the week. */
    timeSlots?: GameTimeSlot[];
    /** 1 for Monday to 7 for Sunday. */
    weekdays?: number[];
    sizes?: GameSize[];
    lengths?: GameLength[];
    /** Modes played on Gribouille. */
    modes?: GameMode[];
    /** Who draws in the game's turns. */
    drawers?: GameDrawers;
    /** In the organizer's name (members). */
    organizer?: string;
    /** Organizer user ID (members). */
    organizerId?: string;
    /** Participant user ID (members). */
    playerId?: string;
}

/** The filters as the API takes them, the parts of the day and days of the week on the device's clock. */
function gameFilterParams(filters: GameFilters | undefined): Record<string, unknown> {
    if (!filters) {
        return {};
    }
    const readsClock = Boolean(filters.timeSlots?.length || filters.weekdays?.length);

    return {
        involvement: filters.involvement,
        q: filters.q || undefined,
        word_groups: filters.wordGroupIds?.length ? filters.wordGroupIds : undefined,
        word_groups_match: filters.wordGroupIds?.length ? filters.wordGroupsMatch : undefined,
        starts_from: filters.startsFrom?.toISOString(),
        starts_before: filters.startsBefore?.toISOString(),
        seats_left: filters.seatsLeft ? 1 : undefined,
        not_registered: filters.notRegistered ? 1 : undefined,
        time_slots: filters.timeSlots?.length ? filters.timeSlots : undefined,
        weekdays: filters.weekdays?.length ? filters.weekdays : undefined,
        timezone: readsClock ? deviceTimeZone() : undefined,
        // Today's offset, for a time zone the server does not know.
        utc_offset: readsClock ? -new Date().getTimezoneOffset() : undefined,
        sizes: filters.sizes?.length ? filters.sizes : undefined,
        lengths: filters.lengths?.length ? filters.lengths : undefined,
        modes: filters.modes?.length ? filters.modes : undefined,
        drawers: filters.drawers,
        organizer: filters.organizer || undefined,
        organizer_id: filters.organizerId || undefined,
        player: filters.playerId || undefined,
    };
}

export interface GameListParams {
    /** The games in one of these states (sent as `status[]`); those to come and ongoing by default. */
    status?: GameStatus[];
    /** The games the user plays without organizing them, or organizes (logged-in users). */
    involvement?: GameInvolvement;
    /** The games in this language: that of the version of the site. */
    language: Locale;
    page: number;
    /** 12 by default, 24 at most. */
    perPage?: number;
    filters?: GameFilters;
    /** By start by default. */
    sort?: GameSort;
    direction?: SortDirection;
}

/**
 * Games the current user can see in some states, by date: the soonest first when the games to come are listed, the most
 * recent first otherwise.
 */
export async function fetchGames(params: GameListParams): Promise<PaginatedResponse<Game>> {
    const { data } = await http.get<PaginatedResponse<Game>>('/api/games', {
        params: {
            status: params.status,
            involvement: params.involvement,
            language: params.language,
            page: params.page,
            per_page: params.perPage,
            sort: params.sort,
            direction: params.direction,
            ...gameFilterParams(params.filters),
        },
    });

    return data;
}

export async function fetchGame(id: string): Promise<Game> {
    const { data } = await http.get<ResourceResponse<Game>>(`/api/games/${id}`);

    return data.data;
}

/** The room and word filtering settings of a game. */
export type GamePlacePayload = GameRoomSettings & GameWordSettings;

/** What editing a game before it starts changes: its details and rules. */
export interface GameDetailsPayload extends GamePlacePayload {
    title: string;
    visibility: Visibility;
    /** Never below the players already registered. */
    capacity: number;
    description: string;
    /** Only once the game has started (or before it starts when no other player is registered): a longer or shorter game. */
    duration_minutes?: number;
    /** Only before the game starts when no other player is registered: updates the start in place. */
    scheduled_at?: string;
    /** Only before the game starts when no other player is registered: updates the time zone in place. */
    timezone?: string;
}

/** A game's details and dates: those of a game rescheduled, and the base of a game planned. */
export interface GamePayload extends GameDetailsPayload {
    /** ISO 8601, with the offset of the organizer's time zone. */
    scheduled_at: string;
    duration_minutes: number;
    /** IANA time zone of the organizer's device. */
    timezone: string;
}

/** What planning a prepared game adds to its details, dates and place. */
export interface PlanGamePayload extends GamePayload {
    language: Locale;
    /** The groups its words come from, in its language. */
    word_group_ids: string[];
}

/** Plans a prepared game; the current user organizes it and is registered for it. */
export async function planGame(payload: PlanGamePayload): Promise<Game> {
    const { data } = await http.post<ResourceResponse<Game>>('/api/games', payload);

    return data.data;
}

/** The share link of a private game (organizer only), generated on first use, or a new one replacing it. */
export async function fetchGameShareLink(id: string, regenerate = false): Promise<string> {
    const { data } = regenerate
        ? await http.post<{ data: { url: string } }>(`/api/games/${id}/share-link/regenerate`)
        : await http.get<{ data: { url: string } }>(`/api/games/${id}/share-link`);

    return data.data.url;
}

/** The share list of a private game, players included (organizer only). */
export async function fetchGameViewers(id: string): Promise<GameViewer[]> {
    const { data } = await http.get<{ data: GameViewer[] }>(`/api/games/${id}/viewers`);

    return data.data;
}

/** Takes a private game away from a user of its share list (unregistering them while it is not over). */
export async function revokeGameViewer(id: string, userId: string): Promise<void> {
    await http.delete(`/api/games/${id}/viewers/${userId}`);
}

/** Opens the share link of a private game, which the current user sees from then on; returns its id. */
export async function openGameShareLink(token: string): Promise<Pick<Game, 'id' | 'language'>> {
    const { data } = await http.post<{ data: Pick<Game, 'id' | 'language'> }>(`/api/share/games/${token}`);

    return data.data;
}

/** Edits a game still to be played without changing its dates nor telling its players. */
export async function updateGame(id: string, payload: GameDetailsPayload): Promise<Game> {
    const { data } = await http.put<ResourceResponse<Game>>(`/api/games/${id}`, payload);

    return data.data;
}

/** Changes the visibility of the game, once over too. */
export async function updateGameVisibility(id: string, visibility: Visibility): Promise<Game> {
    const { data } = await http.put<ResourceResponse<Game>>(`/api/games/${id}/visibility`, { visibility });

    return data.data;
}

/** Edits the title, description and optionally visibility of a game in any state, once over or cancelled too. */
export async function updateGameDetails(
    id: string,
    payload: { title: string; description: string; visibility?: Visibility },
): Promise<Game> {
    const { data } = await http.put<ResourceResponse<Game>>(`/api/games/${id}/details`, payload);

    return data.data;
}

/** Cancels the game and plans the one replacing it, with the details given, which it returns. */
export async function rescheduleGame(id: string, payload: GamePayload): Promise<Game> {
    const { data } = await http.post<ResourceResponse<Game>>(`/api/games/${id}/reschedule`, payload);

    return data.data;
}

/** The organizer ends a game being played, before or after its estimated end; its room on Gribouille closes. */
export async function endGame(id: string): Promise<Game> {
    const { data } = await http.post<ResourceResponse<Game>>(`/api/games/${id}/end`);

    return data.data;
}

export async function cancelGame(id: string): Promise<Game> {
    const { data } = await http.post<ResourceResponse<Game>>(`/api/games/${id}/cancel`);

    return data.data;
}

/** Leaves an upcoming game and transfers organization to the earliest registered player. */
export async function transferGameAndLeave(id: string): Promise<Game> {
    const { data } = await http.post<ResourceResponse<Game>>(`/api/games/${id}/leave`);

    return data.data;
}

export async function deleteGame(id: string): Promise<void> {
    await http.delete(`/api/games/${id}`);
}

/** Registers for the game with the default reminder (`Game::DEFAULT_REMINDER`). */
export async function registerForGame(id: string): Promise<GameRegistration> {
    const { data } = await http.post<ResourceResponse<GameRegistration>>(`/api/games/${id}/registration`);

    return data.data;
}

export async function changeGameReminder(id: string, reminder: GameReminderTime | null): Promise<GameRegistration> {
    const { data } = await http.patch<ResourceResponse<GameRegistration>>(`/api/games/${id}/registration`, { reminder });

    return data.data;
}

export async function unregisterFromGame(id: string): Promise<void> {
    await http.delete(`/api/games/${id}/registration`);
}
