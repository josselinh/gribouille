import { http } from '@/lib/http';
import type { FavoriteKind } from '@/types/models';

/** Adds (`true`) or removes (`false`) a group, a collection or a game from the current user's favorites. */
export async function setFavorite(kind: FavoriteKind | 'games', id: string, isFavorite: boolean): Promise<void> {
    const url = `/api/${kind}/${id}/favorite`;
    await (isFavorite ? http.put(url) : http.delete(url));
}
