import { http } from '@/lib/http';
import type { ResourceResponse } from '@/types/api';
import type { GamePlay, GuessOutcome } from '@/types/models';

/** The room of a game played on Gribouille and its play (`GamePlayController`), as the current user sees it. */
export async function fetchGamePlay(gameId: string): Promise<GamePlay> {
    const { data } = await http.get<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play`);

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

/** Tells the room the spectator watches it (read-only): on arrival, then every few seconds. */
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

/** Submits a player's current Telephone step (drawing Blob and/or description text), optionally marking it ready. */
export async function submitTelephoneStep(
    gameId: string,
    payload: { description?: string; drawing?: Blob | null; ready?: boolean },
): Promise<GamePlay> {
    const form = new FormData();
    if (payload.description !== undefined) {
        form.append('description', payload.description);
    }
    if (payload.drawing) {
        form.append('drawing', payload.drawing, payload.drawing.type === 'image/png' ? 'drawing.png' : 'drawing.webp');
    }
    form.append('ready', payload.ready === false ? '0' : '1');
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/telephone/step`, form);

    return data.data;
}

/** Clears the player's ready state on the current Telephone step so they can keep editing. */
export async function unreadyTelephoneStep(gameId: string): Promise<GamePlay> {
    const { data } = await http.delete<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/telephone/step/ready`);

    return data.data;
}

/** Organizer advances the Telephone reveal by one step. */
export async function advanceTelephoneReveal(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/telephone/reveal/next`);

    return data.data;
}

/** Organizer jumps to a specific chain and step during Telephone reveal. */
export async function jumpTelephoneReveal(gameId: string, chainIndex: number, stepNumber: number): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/telephone/reveal`, {
        chain_index: chainIndex,
        step_number: stepNumber,
    });

    return data.data;
}

/** Organizer starts the next Telephone round after revealing. */
export async function startNextTelephoneRound(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/telephone/next-round`);

    return data.data;
}

/** Reports a visible Telephone drawing step. */
export async function reportTelephoneStep(gameId: string, stepId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/telephone/steps/${stepId}/report`);

    return data.data;
}

/** Casts or changes a player's thumbs-up / thumbs-down vote on the active Telephone reveal slide. */
export async function voteTelephoneStep(gameId: string, stepId: string, value: 'up' | 'down'): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/telephone/steps/${stepId}/vote`, { value });

    return data.data;
}

/** Address of a Telephone step's drawing image. */
export function telephoneStepDrawingUrl(gameId: string, stepId: string): string {
    return `/api/games/${gameId}/play/telephone/steps/${stepId}/drawing`;
}

/** Submits the current drawer's single continuous stroke in an Impostor round. */
export async function submitImpostorStroke(gameId: string, points: number[], size: number): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/impostor/stroke`, { points, size });

    return data.data;
}

/** Casts or updates the current player's secret vote in an Impostor round. */
export async function voteImpostor(gameId: string, accusedId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/impostor/vote`, { accused_id: accusedId });

    return data.data;
}

/** Submits the caught impostor's last-chance guess. */
export async function submitImpostorGuess(gameId: string, guess: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/impostor/guess`, { guess });

    return data.data;
}

/** Organizer starts the next Impostor round after revealing. */
export async function startNextImpostorRound(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/impostor/next-round`);

    return data.data;
}

/** Uploads the collective canvas snapshot of an Impostor round once drawing finishes. */
export async function uploadImpostorDrawing(gameId: string, roundId: string, drawing: Blob): Promise<void> {
    const form = new FormData();
    form.append('drawing', drawing, drawing.type === 'image/png' ? 'drawing.png' : 'drawing.webp');
    form.append('_method', 'PUT');
    await http.post(`/api/games/${gameId}/play/impostor/rounds/${roundId}/drawing`, form);
}

/** Reports the collective drawing of an Impostor round. */
export async function reportImpostorRound(gameId: string, roundId: string, drawing?: Blob | null): Promise<GamePlay> {
    const form = new FormData();
    if (drawing) {
        form.append('drawing', drawing, drawing.type === 'image/png' ? 'drawing.png' : 'drawing.webp');
    }
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/impostor/rounds/${roundId}/report`, form);

    return data.data;
}

/** Address of an Impostor round's collective drawing image. */
export function impostorRoundDrawingUrl(gameId: string, roundId: string): string {
    return `/api/games/${gameId}/play/impostor/rounds/${roundId}/drawing`;
}
