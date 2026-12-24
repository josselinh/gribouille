import { http } from '@/lib/http';
import type { ResourceResponse } from '@/types/api';
import type { Locale, User } from '@/types/models';

export interface UserProfileStats {
    word_groups_count: number;
    group_collections_count: number;
    words_count: number;
    upcoming_games_count: number;
    organized_games_count: number;
    played_games_count: number;
}

export type UserProfile = Pick<User, 'id' | 'name'> & {
    avatar_url?: string | null;
    created_at?: string | null;
    stats: UserProfileStats;
};

/** A user's public identity and visible stats (no email). */
export async function fetchUser(id: string, language?: Locale): Promise<UserProfile> {
    const { data } = await http.get<ResourceResponse<UserProfile>>(`/api/users/${id}`, {
        params: language ? { language } : undefined,
    });

    return data.data;
}
