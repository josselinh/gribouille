import { deviceTimeZone } from '@/lib/games';
import { http } from '@/lib/http';
import type { ResourceResponse } from '@/types/api';
import type { GameDrawers, GameLength, GameLocation, GameMode, GameSize, GameTimeSlot, Locale, WordGroupsMatch } from '@/types/models';

export interface GameAlertFilters {
    q?: string;
    word_groups?: string[];
    word_groups_match?: WordGroupsMatch;
    starts_from?: string;
    starts_before?: string;
    time_slots?: GameTimeSlot[];
    weekdays?: number[];
    sizes?: GameSize[];
    lengths?: GameLength[];
    locations?: GameLocation[];
    modes?: GameMode[];
    drawers?: GameDrawers;
    organizer?: string;
}

export interface GameAlert {
    id: string;
    language: Locale;
    name: string | null;
    filters: GameAlertFilters;
    word_groups_details: { id: string; name: string }[];
    timezone: string;
    utc_offset: number;
    is_active: boolean;
    last_matched_at: string | null;
    created_at: string | null;
}

export interface CreateGameAlertPayload {
    language: Locale;
    name?: string | null;
    q?: string;
    word_groups?: string[];
    word_groups_match?: WordGroupsMatch;
    starts_from?: string;
    starts_before?: string;
    time_slots?: GameTimeSlot[];
    weekdays?: number[];
    timezone: string;
    utc_offset: number;
    sizes?: GameSize[];
    lengths?: GameLength[];
    locations?: GameLocation[];
    modes?: GameMode[];
    drawers?: GameDrawers;
    organizer?: string;
}

export interface UpdateGameAlertPayload {
    name?: string | null;
    is_active?: boolean;
}

export async function fetchGameAlerts(): Promise<GameAlert[]> {
    const response = await http.get<{ data: GameAlert[] }>('/api/game-alerts');

    return response.data.data;
}

export async function createGameAlert(payload: Omit<CreateGameAlertPayload, 'timezone' | 'utc_offset'>): Promise<GameAlert> {
    const response = await http.post<ResourceResponse<GameAlert>>('/api/game-alerts', {
        ...payload,
        timezone: deviceTimeZone(),
        utc_offset: -new Date().getTimezoneOffset(),
    });

    return response.data.data;
}

export async function updateGameAlert(id: string, payload: UpdateGameAlertPayload): Promise<GameAlert> {
    const response = await http.patch<ResourceResponse<GameAlert>>(`/api/game-alerts/${id}`, payload);

    return response.data.data;
}

export async function deleteGameAlert(id: string): Promise<void> {
    await http.delete(`/api/game-alerts/${id}`);
}
