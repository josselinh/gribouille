import { http } from '@/lib/http';
import type { ResourceResponse } from '@/types/api';
import type { GamePlay, GuessOutcome } from '@/types/models';

/** The room of a game played on Gribouille and its play (`GamePlayController`), as the current user sees it. */
export async function fetchGamePlay(gameId: string): Promise<GamePlay> {
    const { data } = await http.get<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play`);

    return data.data;
}

/** The organizer opens the room. */
export async function openGamePlay(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play`);

    return data.data;
}

/** The organizer launches the play (422 with fewer than two players, or without words). */
export async function startGamePlay(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/start`);

    return data.data;
}

/** The organizer pauses the play: its time stands still, and only they speak (422 when it is not being played). */
export async function pauseGamePlay(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/pause`);

    return data.data;
}

/** The organizer resumes the play they paused, the turn going on with the time it had left. */
export async function resumeGamePlay(gameId: string): Promise<GamePlay> {
    const { data } = await http.delete<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/pause`);

    return data.data;
}

/** A player freezes the time of the play, in development only (404 elsewhere): no deadline passes until it is unfrozen. */
export async function freezeGamePlay(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/freeze`);

    return data.data;
}

/** The time of the play goes on, the turn with the time it had left. */
export async function unfreezeGamePlay(gameId: string): Promise<GamePlay> {
    const { data } = await http.delete<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/freeze`);

    return data.data;
}

/** The organizer ends the play, closing the room. */
export async function endGamePlay(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/end`);

    return data.data;
}

/** Tells the room the player is there: on arrival, then every few seconds (see `ROOM_PRESENCE_INTERVAL_MS`). */
export async function markPresentInGamePlay(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/presence`);

    return data.data;
}

/**
 * Tells the room the player left, even while the page is being closed (a request that outlives the page, which axios
 * cannot send).
 */
export function markAbsentFromGamePlay(gameId: string): void {
    sendWhileClosing(`/api/games/${gameId}/play/presence`);
}

/** A `DELETE` request that outlives the page being closed. */
function sendWhileClosing(url: string): void {
    const token = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.slice('XSRF-TOKEN='.length);
    void fetch(url, {
        method: 'DELETE',
        keepalive: true,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}) },
    }).catch(() => undefined);
}

/** A deadline passed on the device: the server applies whatever is due. */
export async function progressGamePlay(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/progress`);

    return data.data;
}

/** The drawer picks the word of their turn. */
export async function chooseGameWord(gameId: string, wordId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/choice`, { word_id: wordId });

    return data.data;
}

export interface GameMessageResult {
    outcome: GuessOutcome;
    /** When the word was found. */
    points?: number;
    word?: string;
    play: GamePlay;
}

/** A guess, or a message of the chat. */
export async function sendGameMessage(gameId: string, text: string): Promise<GameMessageResult> {
    const { data } = await http.post<GameMessageResult>(`/api/games/${gameId}/play/messages`, { text });

    return data;
}

/** The drawer's device sends the drawing of their ended turn, for the gallery. */
export async function uploadGameDrawing(gameId: string, turnId: string, drawing: Blob): Promise<void> {
    const form = new FormData();
    form.append('drawing', drawing, drawing.type === 'image/png' ? 'drawing.png' : 'drawing.webp');
    form.append('_method', 'PUT');
    await http.post(`/api/games/${gameId}/play/turns/${turnId}/drawing`, form);
}

/** The organizer excludes a player from the room; another player votes to. */
export async function excludeFromGamePlay(gameId: string, userId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/participants/${userId}/exclusion`);

    return data.data;
}

/** The player takes back their vote to exclude another one. */
export async function withdrawGameExclusionVote(gameId: string, userId: string): Promise<GamePlay> {
    const { data } = await http.delete<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/participants/${userId}/exclusion`);

    return data.data;
}

/** A player reports the drawing of the turn being drawn, with a copy of it as their device shows it. */
export async function reportGameDrawing(gameId: string, turnId: string, drawing: Blob): Promise<GamePlay> {
    const form = new FormData();
    form.append('drawing', drawing, drawing.type === 'image/png' ? 'drawing.png' : 'drawing.webp');
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/turns/${turnId}/report`, form);

    return data.data;
}

/** Address of the drawing of a turn, for the gallery. */
export function gameDrawingUrl(gameId: string, turnId: string): string {
    return `/api/games/${gameId}/play/turns/${turnId}/drawing`;
}

/** Tells the room the spectator watches it: on arrival, then every few seconds (as the state a spectator sees). */
export async function watchGamePlay(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/spectating`);

    return data.data;
}

/** Tells the room the spectator stopped watching it, even while the page is being closed. */
export function stopWatchingGamePlay(gameId: string): void {
    sendWhileClosing(`/api/games/${gameId}/play/spectating`);
}

export interface GameCommentResult {
    /** `hidden`: during a pause, a comment that would be a guess, shown to its author only. */
    outcome: Extract<GuessOutcome, 'sent' | 'hidden'>;
    play: GamePlay;
}

/** A comment of a spectator: for everyone while the room waits or the play is paused, else for the spectators only. */
export async function sendGameComment(gameId: string, text: string): Promise<GameCommentResult> {
    const { data } = await http.post<GameCommentResult>(`/api/games/${gameId}/play/comments`, { text });

    return data;
}

/** The organizer excludes a spectator from the room. */
export async function excludeGameSpectator(gameId: string, userId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/spectators/${userId}/exclusion`);

    return data.data;
}
