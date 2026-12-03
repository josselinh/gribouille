import { http } from '@/lib/http';
import type { PaginatedResponse, ResourceResponse } from '@/types/api';
import type { Game, GameInvolvement, GamePeriod, GameSort, GameStatus, Locale, SortDirection, Visibility } from '@/types/models';

export interface GameListParams {
    /** Searched in the titles. */
    q?: string;
    when: GamePeriod;
    /** The Explorer: the games in one of these states (sent as `status[]`), replacing `when`. */
    status?: GameStatus[];
    /** The games the user plays without organizing them, or organizes (logged-in users). */
    involvement?: GameInvolvement;
    /** Only the user's favorite games (logged-in users). */
    favorites?: boolean;
    /** Every language when null. */
    language?: Locale | null;
    /** Several languages (sent as `language[]`), replacing `language` when not empty. */
    languages?: Locale[];
    sort?: GameSort;
    direction?: SortDirection;
    page: number;
    /** 12 by default, 24 at most. */
    perPage?: number;
}

/** Games the current user can see, to come (soonest first by default) or past (most recent first). */
export async function fetchGames(params: GameListParams): Promise<PaginatedResponse<Game>> {
    const { data } = await http.get<PaginatedResponse<Game>>('/api/games', {
        params: {
            q: params.q || undefined,
            when: params.when,
            status: params.status,
            involvement: params.involvement,
            favorites: params.favorites ? 1 : undefined,
            language: params.languages?.length ? params.languages : (params.language ?? undefined),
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

export interface GamePayload {
    /** ISO 8601, with the offset of the organizer's time zone. */
    scheduled_at: string;
    duration_minutes: number;
    capacity: number;
    /** IANA time zone of the organizer's device. */
    timezone: string;
    description: string;
}

/** What planning a prepared game adds to its date. */
export interface PlanGamePayload extends GamePayload {
    title: string;
    visibility: Visibility;
    language: Locale;
    /** The groups its words come from, in its language. */
    word_group_ids: string[];
}

/** Games the current user can see starting from `from` until `to` (six weeks at most), not cancelled, the soonest first. */
export async function fetchGamesBetween(from: Date, to: Date): Promise<Game[]> {
    const { data } = await http.get<{ data: Game[] }>('/api/games/between', { params: { from: from.toISOString(), to: to.toISOString() } });

    return data.data;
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
export async function openGameShareLink(token: string): Promise<string> {
    const { data } = await http.post<{ data: { id: string } }>(`/api/share/games/${token}`);

    return data.data.id;
}

/** Cancels the game and plans the one replacing it, which it returns. */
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
