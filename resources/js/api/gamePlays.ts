import { http } from '@/lib/http';
import type { ResourceResponse } from '@/types/api';
import type { GamePlay, GuessOutcome } from '@/types/models';

/** The room of a game played on Gribouille and its play (`GamePlayController`), as the current user sees it. */
export async function fetchGamePlay(gameId: string): Promise<GamePlay> {
    const { data } = await http.get<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play`);

    return data.data;
}

/** The organizer opens the room of the game. */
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

/** Votes yes/no on the caught impostor's proposed guess. */
export async function voteImpostorGuess(gameId: string, accept: boolean): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/impostor/guess-vote`, { accept });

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

/** Picks a team in an Intercept lobby (null clears team assignment). */
export async function chooseInterceptTeam(gameId: string, team: 'a' | 'b' | null): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/intercept/team`, { team });

    return data.data;
}

/** Organizer randomly assigns connected players evenly across Team A and Team B. */
export async function randomizeInterceptTeams(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/intercept/teams/randomize`);

    return data.data;
}

/** Casts a clue-giver's vote for one of the offered words. */
export async function voteInterceptWord(gameId: string, wordId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/intercept/word`, { word_id: wordId });

    return data.data;
}

/** Adds a clue proposal for the user's team. */
export async function addInterceptClue(gameId: string, text: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/intercept/clues`, { text });

    return data.data;
}

/** Deletes a clue proposal for the user's team. */
export async function deleteInterceptClue(gameId: string, clueId: string): Promise<GamePlay> {
    const { data } = await http.delete<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/intercept/clues/${clueId}`);

    return data.data;
}

/** Toggles the user's vote on a clue proposal. */
export async function toggleInterceptClueVote(gameId: string, clueId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/intercept/clues/${clueId}/vote`);

    return data.data;
}

/** Sets the attacking team's clue reveal order. */
export async function reorderInterceptClues(gameId: string, clueIds: string[]): Promise<GamePlay> {
    const { data } = await http.put<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/intercept/clues/order`, { clue_ids: clueIds });

    return data.data;
}

/** Toggles the user's ready state during clue writing or confrontation. */
export async function toggleInterceptReady(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/intercept/ready`);

    return data.data;
}

/** Proposes a match between an attacking clue and a defending clue. */
export async function proposeInterceptMatch(gameId: string, attackingClueId: string, defendingClueId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/intercept/matches`, {
        attacking_clue_id: attackingClueId,
        defending_clue_id: defendingClueId,
    });

    return data.data;
}

/** Votes accept/reject on a clue match proposal. */
export async function voteInterceptMatch(gameId: string, proposalId: string, accept: boolean): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/intercept/matches/${proposalId}/vote`, { accept });

    return data.data;
}

/** Submits or updates a guesser's guess proposal. */
export async function submitInterceptGuess(gameId: string, text: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/intercept/guesses`, { text });

    return data.data;
}

/** Votes for a proposed guess to submit for validation. */
export async function voteInterceptGuess(gameId: string, guessId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/intercept/guesses/${guessId}/vote`);

    return data.data;
}

/** Casts a unanimity validation vote on a submitted guess. */
export async function validateInterceptGuess(gameId: string, guessId: string, accept: boolean): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/intercept/guesses/${guessId}/validate`, { accept });

    return data.data;
}

/** Sends a private message to the user's team/role chat scope. */
export async function sendInterceptMessage(gameId: string, text: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/intercept/messages`, { text });

    return data.data;
}

/** Organizer advances from round summary to the next round (or ends the play). */
export async function startNextInterceptRound(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/intercept/next-round`);

    return data.data;
}

/** Submits the current speaker's clue in a Mimic round. */
export async function submitMimicClue(gameId: string, text: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/mimic/clue`, { text });

    return data.data;
}

/** Casts a secret accusation vote during a Mimic round. */
export async function voteMimic(gameId: string, accusedId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/mimic/vote`, { accused_id: accusedId });

    return data.data;
}

/** Submits the caught mimic's click-to-guess index on the word grid. */
export async function submitMimicGuess(gameId: string, wordIndex: number): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/mimic/guess`, { word_index: wordIndex });

    return data.data;
}

/** Organizer starts the next Mimic round after reveal. */
export async function startNextMimicRound(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/mimic/next-round`);

    return data.data;
}

/** Submits the active spymaster's single-word clue and count in Spygrid. */
export async function submitSpygridClue(gameId: string, word: string, count: number): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/spygrid/clue`, { word, count });

    return data.data;
}

/** Selects a card on the Spygrid board as an active operative. */
export async function guessSpygridCard(gameId: string, cardIndex: number): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/spygrid/guess`, { card_index: cardIndex });

    return data.data;
}

/** Ends the active team's guessing turn voluntarily in Spygrid. */
export async function endSpygridTurn(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/spygrid/end-turn`);

    return data.data;
}

/** Organizer starts the next Spygrid round after reveal. */
export async function startNextSpygridRound(gameId: string): Promise<GamePlay> {
    const { data } = await http.post<ResourceResponse<GamePlay>>(`/api/games/${gameId}/play/spygrid/next-round`);

    return data.data;
}
