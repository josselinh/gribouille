import { http } from '@/lib/http';
import type { PaginatedResponse, ResourceResponse } from '@/types/api';
import type { Game, GameInvolvement, GameSort, GameStatus, Locale, SortDirection, Visibility } from '@/types/models';

export interface GameListParams {
    /** The games in one of these states (sent as `status[]`); those to come and ongoing by default. */
    status?: GameStatus[];
    /** The games the user plays without organizing them, or organizes (logged-in users); every game by default. */
    involvement?: GameInvolvement;
    /** The games in this language: that of the version of the site; every language when left out. */
    language?: Locale;
    /** The games whose title contains this search, those starting with it first. */
    q?: string;
    /** The games using this group, if the user can see it. */
    wordGroup?: string;
    /** The games using a group of this collection, if the user can see it. */
    groupCollection?: string;
    /** The games starting from this moment (included). */
    from?: Date;
    /** The games starting before this moment (excluded). */
    to?: Date;
    /** By date by default. */
    sort?: GameSort;
    /** That of the sort by default: by date, the soonest first when the games to come are listed, the most recent first otherwise. */
    direction?: SortDirection;
    page: number;
    /** 12 by default, 100 at most. */
    perPage?: number;
}

/** Games the current user can see in some states, searched by title, using a group or a collection, starting within a period, sorted. */
export async function fetchGames(params: GameListParams): Promise<PaginatedResponse<Game>> {
    const { data } = await http.get<PaginatedResponse<Game>>('/api/games', {
        params: {
            status: params.status,
            involvement: params.involvement,
            language: params.language,
            q: params.q || undefined,
            word_group: params.wordGroup,
            group_collection: params.groupCollection,
            from: params.from?.toISOString(),
            to: params.to?.toISOString(),
            sort: params.sort,
            direction: params.direction,
            page: params.page,
            per_page: params.perPage,
        },
    });

    return data;
}

export async function fetchGame(id: string): Promise<Game> {
    const { data } = await http.get<ResourceResponse<Game>>(`/api/games/${id}`);

    return data.data;
}

/** What the organizer edits on a game still to be played, without changing its dates. */
export interface GameDetailsPayload {
    title: string;
    visibility: Visibility;
    /** Never below the players already registered. */
    capacity: number;
    description: string;
}

/** A game's details and dates: those of a game rescheduled, and the base of a game planned. */
export interface GamePayload extends GameDetailsPayload {
    /** ISO 8601, with the offset of the organizer's time zone. */
    scheduled_at: string;
    duration_minutes: number;
    /** IANA time zone of the organizer's device. */
    timezone: string;
}

/** What planning a prepared game adds to its details and dates. */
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

/** Cancels the game and plans the one replacing it, with the details given, which it returns. */
export async function rescheduleGame(id: string, payload: GamePayload): Promise<Game> {
    const { data } = await http.post<ResourceResponse<Game>>(`/api/games/${id}/reschedule`, payload);

    return data.data;
}

export async function cancelGame(id: string): Promise<Game> {
    const { data } = await http.post<ResourceResponse<Game>>(`/api/games/${id}/cancel`);

    return data.data;
}

export async function deleteGame(id: string): Promise<void> {
    await http.delete(`/api/games/${id}`);
}

export async function publishGameLink(id: string, url: string): Promise<Game> {
    const { data } = await http.put<ResourceResponse<Game>>(`/api/games/${id}/link`, { url });

    return data.data;
}

export interface GameReminders {
    remind_day_before: boolean;
    remind_hour_before: boolean;
}

export async function registerForGame(id: string, reminders: GameReminders): Promise<GameReminders> {
    const { data } = await http.post<ResourceResponse<GameReminders>>(`/api/games/${id}/registration`, reminders);

    return data.data;
}

export async function updateGameReminders(id: string, reminders: GameReminders): Promise<GameReminders> {
    const { data } = await http.patch<ResourceResponse<GameReminders>>(`/api/games/${id}/registration`, reminders);

    return data.data;
}

export async function unregisterFromGame(id: string): Promise<void> {
    await http.delete(`/api/games/${id}/registration`);
}

/** Address of the game as an iCalendar file (Apple Calendar, Outlook…). */
export function gameCalendarFileUrl(id: string): string {
    return `/api/games/${id}/calendar.ics`;
}
