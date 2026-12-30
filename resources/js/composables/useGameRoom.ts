import { echo, useConnectionStatus } from '@laravel/echo-vue';
import { isAxiosError } from 'axios';
import { computed, onMounted, onUnmounted, ref, shallowRef, watch } from 'vue';
import {
    addInterceptClue,
    advanceTelephoneReveal,
    chooseGameWord,
    chooseInterceptTeam,
    deleteInterceptClue,
    endSpygridTurn,
    endGamePlay,
    excludeFromGamePlay,
    excludeGameSpectator,
    fetchGamePlay,
    guessSpygridCard,
    jumpTelephoneReveal,
    markAbsentFromGamePlay,
    markPresentInGamePlay,
    pauseGamePlay,
    progressGamePlay,
    proposeInterceptMatch,
    randomizeInterceptTeams,
    reportGameDrawing,
    reportImpostorRound,
    reportTelephoneStep,
    resumeGamePlay,
    sendGameComment,
    sendGameMessage,
    sendInterceptMessage,
    startGamePlay,
    startNextMimicRound,
    startNextSpygridRound,
    startNextImpostorRound,
    startNextInterceptRound,
    startNextTelephoneRound,
    stopWatchingGamePlay,
    submitMimicClue,
    submitMimicGuess,
    submitSpygridClue,
    submitImpostorGuess,
    submitImpostorStroke,
    submitInterceptGuess,
    submitTelephoneStep,
    toggleInterceptClueVote,
    toggleInterceptReady,
    unreadyTelephoneStep,
    validateInterceptGuess,
    voteMimic,
    voteImpostor,
    voteImpostorGuess,
    voteInterceptGuess,
    voteInterceptMatch,
    voteInterceptWord,
    voteTelephoneStep,
    watchGamePlay,
    withdrawGameExclusionVote,
} from '@/api/gamePlays';
import { MODE_MIN_PLAYERS } from '@/lib/games';
import { playRoomSound, vibrate } from '@/lib/roomSounds';
import { useAuthStore } from '@/stores/auth';
import type { GameMimicOutcome, GameMimicRound, GameMimicState, GameChatMessage, GameSpygridOutcome, GameSpygridRound, GameSpygridState, GameImpostorOutcome, GameImpostorRound, GameImpostorState, GameInterceptChatScope, GameInterceptMessage, GameInterceptRound, GameInterceptState, GameMode, GamePlay, GamePlayParticipant, GameTeam, GameTelephoneMyStep, GameTelephoneRound, GameTelephoneState, GameTurn, GuessOutcome } from '@/types/models';

/** How often the device tells the room the player is there (the server counts them connected for 45 seconds). */
export const ROOM_PRESENCE_INTERVAL_MS = 15000;

/** How long the word of an ended turn is shown before the next turn (`GamePlay::PAUSE_SECONDS`). */
export const ROOM_PAUSE_SECONDS = 5;

/** How many lines the chat keeps. */
const MAX_LINES = 100;

export const ROOM_REACTIONS = ['clap', 'heart', 'laugh', 'wow'] as const;
export type RoomReactionKind = (typeof ROOM_REACTIONS)[number];
export interface RoomReactionBubble {
    id: string;
    kind: RoomReactionKind;
    senderName?: string;
}

const MAX_REACTIONS = 6;
const REACTION_LIFETIME_MS = 2200;
const REACTION_COOLDOWN_MS = 600;

/** The presence channel of a room, as Echo gives it. */
export type RoomChannel = ReturnType<ReturnType<typeof echo>['join']>;

/** A line of the chat: a message, or what happened in the room. */
export type RoomLine = (
    | { id: string; kind: 'message'; userId: string; userName?: string; isSpectator?: boolean; team?: GameTeam; teamLabel?: string; text: string }
    | { id: string; kind: 'found'; userId: string; points: number }
    | { id: string; kind: 'close'; text: string }
    | { id: string; kind: 'withheld' }
    | { id: string; kind: 'word'; word: string; drawerId: string | null }
    | { id: string; kind: 'choosing'; drawerId: string }
    | { id: string; kind: 'drawing'; drawerId: string }
    | { id: string; kind: 'reported'; drawerId: string | null }
    | { id: string; kind: 'vote'; userId: string; votes: number; needed: number }
    | { id: string; kind: 'excluded'; userId: string }
    | { id: string; kind: 'paused' }
    | { id: string; kind: 'resumed' }
    | { id: string; kind: 'impostorGuess'; userId: string; word: string }
    | { id: string; kind: 'impostorVoting' }
    | { id: string; kind: 'impostorVoted'; userId: string }
    | { id: string; kind: 'impostorUnmasked'; userId: string }
    | { id: string; kind: 'impostorReveal'; outcome: GameImpostorOutcome | null; word: string | null; impostorId: string | null }
    | { id: string; kind: 'telephoneDrawing' }
    | { id: string; kind: 'telephoneDescribing' }
    | { id: string; kind: 'telephoneReady'; userId: string }
    | { id: string; kind: 'telephoneRevealing' }
    | { id: string; kind: 'telephoneVoting' }
    | { id: string; kind: 'telephoneVoted'; userId: string }
    | { id: string; kind: 'telephoneRoundEnded'; round: number }
    | { id: string; kind: 'mimicClue'; userId: string | null; text: string }
    | { id: string; kind: 'mimicUnmasked'; userId: string | null }
    | { id: string; kind: 'mimicReveal'; outcome: GameMimicOutcome | null; word: string | null; mimicId: string | null }
    | { id: string; kind: 'spygridClue'; team: GameTeam; word: string; count: number }
    | { id: string; kind: 'spygridCard'; word: string; cardKind: string }
    | { id: string; kind: 'spygridReveal'; outcome: GameSpygridOutcome | null }
    | { id: string; kind: 'interceptChoosingWord'; team: GameTeam }
    | { id: string; kind: 'interceptWordVote'; userId: string; word: string; team: GameTeam }
    | { id: string; kind: 'interceptWritingClues' }
    | { id: string; kind: 'interceptClueAdded'; userId: string | null; text: string; team: GameTeam }
    | { id: string; kind: 'interceptClueRemoved'; text: string; team: GameTeam }
    | { id: string; kind: 'interceptClueVoted'; userId: string; text: string; weight: number | null; team: GameTeam }
    | { id: string; kind: 'interceptClueUnvoted'; userId: string; text: string; team: GameTeam }
    | { id: string; kind: 'interceptReady'; userId: string; team?: GameTeam }
    | { id: string; kind: 'interceptTeamLocked'; team: GameTeam }
    | { id: string; kind: 'interceptComparingClues' }
    | { id: string; kind: 'interceptMatchProposed'; userId: string; attacking: string; defending: string }
    | { id: string; kind: 'interceptMatchResolved'; accepted: boolean; attacking: string; defending: string }
    | { id: string; kind: 'interceptGuessing'; team: GameTeam }
    | { id: string; kind: 'interceptClueRevealed'; text: string }
    | { id: string; kind: 'interceptGuessProposed'; userId: string | null; text: string; team: GameTeam }
    | { id: string; kind: 'interceptGuessSubmitted'; userId: string | null; text: string }
    | { id: string; kind: 'interceptGuessValidated'; text: string; accepted: boolean }
    | { id: string; kind: 'interceptRoundSummary'; word: string | null; wordFound: boolean; attackingTeam: GameTeam; attackingPoints: number; defendingPoints: number; cleanSweep: boolean }
) & { sentAt?: number };

/**
 * The lines added to the chat since it held `previous`: those after the latest line it held then. The chat keeping its
 * latest lines only (`MAX_LINES`), its length stops growing once it is full, and cannot tell what arrived.
 */
export function newRoomLines(lines: RoomLine[], previous: RoomLine[] | undefined): RoomLine[] {
    const lastSeen = previous?.at(-1);
    if (lastSeen === undefined) {
        return lines;
    }
    const index = lines.findIndex((line) => line.id === lastSeen.id);

    return index === -1 ? lines : lines.slice(index + 1);
}

/** A line to add, whose identifier is generated unless it is a message's. */
type WithOptionalId<Line> = Line extends unknown ? Omit<Line, 'id'> & { id?: string } : never;
type NewRoomLine = WithOptionalId<RoomLine>;

/**
 * The room of a game played on Gribouille, as the current player lives it: its state (`play`), kept up to date by the
 * room's broadcasts (`play.updated`, without what only some players may know, which the device then asks for), the
 * chat and what happens (`lines`), the server's clock (`serverNow`, to count the time left), and the player's actions.
 * Entering it joins its presence channel and tells the server the player is there, again every few seconds; a deadline
 * seen passing (end of the choice, of the turn, of the pause) asks the server to move on, which the delayed jobs also do;
 * while the organizer pauses the play (`isPaused`), the time left stands still.
 * Leaving it (or closing the page) tells the server at once. A player excluded from it leaves it at once.
 *
 * A spectator (`watching`) lives it watch-only: `myId` is empty, so that nothing of a player's own turn shows; their
 * screen tells the room they watch it and never asks it to move on. Excluded, they leave it at once.
 */
export function useGameRoom(gameId: string, { watching = false }: { watching?: boolean } = {}) {
    const auth = useAuthStore();
    const myId = computed(() => (watching ? '' : (auth.user?.id ?? '')));
    const play = ref<GamePlay | null>(null);
    const loadStatus = ref<'loading' | 'loaded' | 'not-found' | 'forbidden' | 'excluded' | 'failed'>('loading');
    const lines = ref<RoomLine[]>([]);
    const clockOffset = ref(0);
    const deviceNow = ref(Date.now());
    const serverNow = computed(() => deviceNow.value + clockOffset.value);
    const channel = shallowRef<RoomChannel | null>(null);
    const connectionStatus = useConnectionStatus();
    const reactions = ref<RoomReactionBubble[]>([]);
    const reactionTimers = new Set<number>();
    let lastReactionAt = 0;

    function pushReaction(kind: RoomReactionKind, senderName?: string): void {
        const id = `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
        reactions.value = [...reactions.value, { id, kind, senderName }].slice(-MAX_REACTIONS);
        const timer = window.setTimeout(() => {
            reactionTimers.delete(timer);
            reactions.value = reactions.value.filter((reaction) => reaction.id !== id);
        }, REACTION_LIFETIME_MS);
        reactionTimers.add(timer);
    }

    function sendReaction(kind: RoomReactionKind): void {
        const now = Date.now();
        if (channel.value === null || now - lastReactionAt < REACTION_COOLDOWN_MS) {
            return;
        }
        lastReactionAt = now;
        const senderName = auth.user?.name;
        channel.value.whisper('reaction', { k: kind, n: senderName });
        pushReaction(kind, senderName);
    }

    const mode = computed<GameMode>(() => play.value?.mode ?? 'guessing');
    const minPlayers = computed(() => MODE_MIN_PLAYERS[mode.value]);
    const telephone = computed<GameTelephoneState | null>(() => play.value?.telephone ?? null);
    const telephoneRound = computed<GameTelephoneRound | null>(() => telephone.value?.round ?? null);
    const telephoneMyStep = computed<GameTelephoneMyStep | null>(() => telephone.value?.my_step ?? null);
    const impostor = computed<GameImpostorState | null>(() => play.value?.impostor ?? null);
    const impostorRound = computed<GameImpostorRound | null>(() => impostor.value?.round ?? null);
    const impostorMyRole = computed<'impostor' | 'artist' | null>(() => impostor.value?.my_role ?? null);
    const impostorMyVote = computed<string | null>(() => impostor.value?.my_vote ?? null);
    const impostorMyGuessVote = computed<boolean | null>(() => impostor.value?.my_guess_vote ?? null);
    const intercept = computed<GameInterceptState | null>(() => play.value?.intercept ?? null);
    const interceptRound = computed<GameInterceptRound | null>(() => intercept.value?.round ?? null);
    const interceptMyRole = computed<'clue_giver' | 'guesser' | 'defender' | null>(() => intercept.value?.my_role ?? null);
    const interceptMyTeam = computed<GameTeam | null>(() => intercept.value?.my_team ?? null);
    const interceptMyChatScope = computed<GameInterceptChatScope | null>(() => intercept.value?.my_chat_scope ?? null);
    const interceptMessages = ref<GameInterceptMessage[]>([]);
    const mimic = computed<GameMimicState | null>(() => play.value?.mimic ?? null);
    const mimicRound = computed<GameMimicRound | null>(() => mimic.value?.round ?? null);
    const mimicMyRole = computed<'mimic' | 'insider' | null>(() => mimic.value?.my_role ?? null);
    const mimicMyVote = computed<string | null>(() => mimic.value?.my_vote ?? null);
    const spygrid = computed<GameSpygridState | null>(() => play.value?.spygrid ?? null);
    const spygridRound = computed<GameSpygridRound | null>(() => spygrid.value?.round ?? null);
    const spygridMyRole = computed<'spymaster' | 'operative' | null>(() => spygrid.value?.my_role ?? null);
    const spygridMyTeam = computed<GameTeam | null>(() => spygrid.value?.my_team ?? null);
    const turn = computed<GameTurn | null>(() => play.value?.turn ?? null);
    const isDrawer = computed(() => turn.value !== null && turn.value.drawer_id === myId.value && turn.value.status !== 'ended');
    const hasGuessed = computed(() => turn.value?.guesses.some((guess) => guess.user_id === myId.value) ?? false);
    const isOrganizer = computed(() => play.value?.participants.some((participant) => participant.id === myId.value && participant.is_organizer) ?? false);
    const onlyOrganizerDraws = computed(() => mode.value === 'guessing' && (play.value?.settings.only_organizer_draws ?? false));
    const isOrganizerConnected = computed(() => play.value?.participants.some((participant) => participant.is_organizer && participant.is_connected) ?? false);
    const hasConnectedDrawer = computed(() => (onlyOrganizerDraws.value ? isOrganizerConnected.value : connectedCount.value > 0));
    const connectedCount = computed(() => play.value?.participants.filter((participant) => participant.is_connected).length ?? 0);
    const isPaused = computed(() => (play.value?.paused_at ?? null) !== null);
    /** Since when the time stands still while paused; null while it goes on. */
    const pausedSince = computed<number | null>(() => (play.value?.paused_at ? Date.parse(play.value.paused_at) : null));
    const isFrozen = computed(() => (play.value?.frozen_at ?? null) !== null);
    const frozenSince = computed<number | null>(() => (play.value?.frozen_at ? Date.parse(play.value.frozen_at) : null));
    const isExcluded = computed(() => play.value?.participants.some((participant) => participant.id === myId.value && participant.is_excluded) ?? false);

    /** The moment the current phase ends: the choice, the turn, the pause, or Telephone step/reveal. */
    const deadline = computed<number | null>(() => {
        if (play.value?.status !== 'playing') {
            return null;
        }
        if (mode.value === 'telephone') {
            const round = telephoneRound.value;
            if (round === null) {
                return null;
            }
            if (round.status === 'playing' && round.step_ends_at) {
                return Date.parse(round.step_ends_at);
            }
            if (round.status === 'revealing' && round.reveal_advances_at) {
                return Date.parse(round.reveal_advances_at);
            }

            return null;
        }
        if (mode.value === 'impostor') {
            const round = impostorRound.value;
            if (round === null || !round.phase_ends_at) {
                return null;
            }
            if (round.status === 'drawing' || round.status === 'voting' || round.status === 'guessing') {
                return Date.parse(round.phase_ends_at);
            }

            return null;
        }
        if (mode.value === 'intercept') {
            const round = interceptRound.value;
            if (round === null || !round.phase_ends_at) {
                return null;
            }
            if (
                round.status === 'choosing_word' ||
                round.status === 'writing_clues' ||
                round.status === 'comparing_clues' ||
                round.status === 'guessing'
            ) {
                return Date.parse(round.phase_ends_at);
            }

            return null;
        }
        if (mode.value === 'mimic') {
            const round = mimicRound.value;
            if (round === null || !round.phase_ends_at) {
                return null;
            }
            if (round.status === 'giving_clues' || round.status === 'voting' || round.status === 'guessing') {
                return Date.parse(round.phase_ends_at);
            }

            return null;
        }
        if (mode.value === 'spygrid') {
            const round = spygridRound.value;
            if (round === null || !round.phase_ends_at) {
                return null;
            }
            if (round.status === 'giving_clue' || round.status === 'guessing') {
                return Date.parse(round.phase_ends_at);
            }

            return null;
        }
        const current = turn.value;
        if (current === null) {
            return null;
        }
        if (current.status === 'choosing') {
            return current.choosing_ends_at ? Date.parse(current.choosing_ends_at) : null;
        }
        if (current.status === 'drawing') {
            return current.ends_at ? Date.parse(current.ends_at) : null;
        }

        return current.ended_at ? Date.parse(current.ended_at) + ROOM_PAUSE_SECONDS * 1000 : null;
    });
    /**
     * What the waiting room waits for: the organizer to launch the play when there are enough players, or more players.
     */
    const lobbyWaitsFor = computed<'organizer' | 'start' | 'player'>(() => {
        if (isOrganizerConnected.value || onlyOrganizerDraws.value) {
            return 'organizer';
        }

        return connectedCount.value >= minPlayers.value ? 'start' : 'player';
    });
    /** Whole seconds left before the deadline, counted from the moment the play was paused while it is. */
    const secondsLeft = computed(() => {
        if (deadline.value === null) {
            return null;
        }
        const now = pausedSince.value ?? frozenSince.value ?? serverNow.value;

        return Math.max(0, Math.ceil((deadline.value - now) / 1000));
    });

    let lineCounter = 0;
    function addLine(line: NewRoomLine): void {
        lines.value = [...lines.value, { ...line, id: line.id ?? `local-${++lineCounter}`, sentAt: line.sentAt ?? serverNow.value } as RoomLine].slice(-MAX_LINES);
    }

    function addMessage(message: GameChatMessage): void {
        if (lines.value.some((line) => line.id === message.id)) {
            return;
        }
        const parsed = Date.parse(message.sent_at);
        addLine({
            id: message.id,
            kind: 'message',
            userId: message.user_id,
            userName: message.user_name,
            isSpectator: message.is_spectator,
            text: message.text,
            sentAt: Number.isNaN(parsed) ? serverNow.value : parsed,
        });
    }

    /**
     * Applies a state of the room: the user's own (from the API) or the room's (broadcast), in which case what only the
     * user knows of the same turn (its word, the words offered) is kept. Tells the chat, and the player by sounds, what
     * changed.
     */
    function apply(state: GamePlay, isOwn: boolean): void {
        const previous = play.value;
        const previousTurn = previous?.turn ?? null;
        const nextTurn = state.turn;
        const isSameTurn = previousTurn !== null && nextTurn !== null && previousTurn.id === nextTurn.id;
        if (!isOwn) {
            if (isSameTurn && nextTurn.word === null && previousTurn.word !== null) {
                nextTurn.word = previousTurn.word;
            }
            state.choices = isSameTurn && nextTurn.status === 'choosing' ? previous?.choices : [];
            state.my_exclusion_votes = previous?.my_exclusion_votes ?? [];
            if (isSameTurn) {
                nextTurn.reported_by_me = previousTurn.reported_by_me;
            }
            if (state.mode === 'telephone' && state.telephone) {
                const prevRound = previous?.telephone?.round ?? null;
                const nextRound = state.telephone.round;
                const isSameTelephoneStep =
                    prevRound !== null &&
                    nextRound !== null &&
                    prevRound.id === nextRound.id &&
                    prevRound.current_step === nextRound.current_step &&
                    prevRound.status === 'playing' &&
                    nextRound.status === 'playing';
                if (isSameTelephoneStep && previous?.telephone?.my_step !== undefined) {
                    state.telephone.my_step = previous.telephone.my_step
                        ? {
                              ...previous.telephone.my_step,
                              is_ready: nextRound.ready_user_ids.includes(myId.value),
                          }
                        : null;
                }
                if (previous?.telephone?.chains && state.telephone.chains) {
                    const knownReports = new Map<string, boolean | undefined>();
                    for (const chain of previous.telephone.chains) {
                        for (const step of chain.steps) {
                            knownReports.set(step.id, step.reported_by_me);
                        }
                    }
                    for (const chain of state.telephone.chains) {
                        for (const step of chain.steps) {
                            if (step.reported_by_me === undefined && knownReports.has(step.id)) {
                                step.reported_by_me = knownReports.get(step.id);
                            }
                        }
                    }
                }
            }
            if (state.mode === 'impostor' && state.impostor) {
                const prevRound = previous?.impostor?.round ?? null;
                const nextRound = state.impostor.round;
                if (nextRound !== null && nextRound.strokes === undefined) {
                    nextRound.strokes = prevRound !== null && prevRound.id === nextRound.id ? (prevRound.strokes ?? []) : [];
                }
                if (prevRound !== null && nextRound !== null && prevRound.id === nextRound.id) {
                    if (nextRound.word === null && prevRound.word !== null) {
                        nextRound.word = prevRound.word;
                    }
                    if (nextRound.word_group_name === null && prevRound.word_group_name !== null) {
                        nextRound.word_group_name = prevRound.word_group_name;
                    }
                    if (nextRound.impostor_id === null && prevRound.impostor_id !== null) {
                        nextRound.impostor_id = prevRound.impostor_id;
                    }
                    if (nextRound.reported_by_me === undefined) {
                        nextRound.reported_by_me = prevRound.reported_by_me;
                    }
                    state.impostor.my_role = previous?.impostor?.my_role ?? null;
                    state.impostor.my_vote = previous?.impostor?.my_vote ?? null;
                    state.impostor.my_guess_vote = previous?.impostor?.my_guess_vote ?? null;
                }
            }
            if (state.mode === 'intercept' && state.intercept) {
                const prevIntercept = previous?.intercept;
                if (state.intercept.my_team === undefined) {
                    state.intercept.my_team = prevIntercept?.my_team;
                }
                const prevRound = prevIntercept?.round ?? null;
                const nextRound = state.intercept.round;
                if (prevRound !== null && nextRound !== null && prevRound.id === nextRound.id) {
                    if (state.intercept.my_role === undefined) {
                        state.intercept.my_role = prevIntercept?.my_role;
                    }
                    if (state.intercept.my_chat_scope === undefined) {
                        state.intercept.my_chat_scope = prevIntercept?.my_chat_scope;
                    }
                    if (nextRound.word === null && prevRound.word !== null) {
                        nextRound.word = prevRound.word;
                    }
                    if (nextRound.word_group_name === null && prevRound.word_group_name !== null) {
                        nextRound.word_group_name = prevRound.word_group_name;
                    }
                    if (prevRound.status === 'choosing_word' && nextRound.status === 'choosing_word') {
                        if (nextRound.word_choices.length === 0 && prevRound.word_choices.length > 0) {
                            nextRound.word_choices = prevRound.word_choices;
                        }
                        if (Object.keys(nextRound.word_choice_votes).length === 0 && Object.keys(prevRound.word_choice_votes).length > 0) {
                            nextRound.word_choice_votes = prevRound.word_choice_votes;
                        }
                    }
                    if (nextRound.status !== 'round_summary' && nextRound.status !== 'ended') {
                        const shouldKeepAttackingClues =
                            prevIntercept?.my_role === 'clue_giver' ||
                            (prevIntercept?.my_role === 'defender' && nextRound.status !== 'writing_clues');
                        if (shouldKeepAttackingClues && prevRound.attacking_clues.length > 0) {
                            nextRound.attacking_clues = prevRound.attacking_clues;
                        }
                        if (nextRound.defending_clues.length === 0 && prevRound.defending_clues.length > 0) {
                            nextRound.defending_clues = prevRound.defending_clues;
                        }
                        if (
                            (nextRound.status === 'comparing_clues' || nextRound.status === 'guessing') &&
                            nextRound.match_proposals.length === 0 &&
                            prevRound.match_proposals.length > 0
                        ) {
                            nextRound.match_proposals = prevRound.match_proposals;
                        }
                    }
                    if (prevRound.guesses.length > 0) {
                        const prevGuessesById = new Map(prevRound.guesses.map((guess) => [guess.id, guess]));
                        const nextGuesses = nextRound.guesses.map((guess) => {
                            const prevGuess = prevGuessesById.get(guess.id);
                            if (!prevGuess) {
                                return guess;
                            }
                            return {
                                ...guess,
                                voted_by_me: guess.voted_by_me || prevGuess.voted_by_me,
                                my_validation: guess.my_validation ?? prevGuess.my_validation,
                            };
                        });
                        if (prevIntercept?.my_role === 'guesser' && nextRound.status === 'guessing') {
                            const nextGuessIds = new Set(nextGuesses.map((guess) => guess.id));
                            for (const prevGuess of prevRound.guesses) {
                                if (prevGuess.status === 'proposed' && !nextGuessIds.has(prevGuess.id)) {
                                    nextGuesses.push(prevGuess);
                                }
                            }
                        }
                        nextRound.guesses = nextGuesses;
                    }
                    if (prevRound.status === nextRound.status) {
                        if (!nextRound.has_clue_tie && prevRound.has_clue_tie) {
                            nextRound.has_clue_tie = prevRound.has_clue_tie;
                        }
                        if (!nextRound.has_match_tie && prevRound.has_match_tie) {
                            nextRound.has_match_tie = prevRound.has_match_tie;
                        }
                        if (!nextRound.has_guess_tie && prevRound.has_guess_tie) {
                            nextRound.has_guess_tie = prevRound.has_guess_tie;
                        }
                    }
                }
            }
            if (state.mode === 'mimic' && state.mimic) {
                const prevRound = previous?.mimic?.round ?? null;
                const nextRound = state.mimic.round;
                if (prevRound !== null && nextRound !== null && prevRound.id === nextRound.id) {
                    if (nextRound.secret_word_index === null && prevRound.secret_word_index !== null) {
                        nextRound.secret_word_index = prevRound.secret_word_index;
                    }
                    if (nextRound.secret_word === null && prevRound.secret_word !== null) {
                        nextRound.secret_word = prevRound.secret_word;
                    }
                    if (nextRound.mimic_id === null && prevRound.mimic_id !== null) {
                        nextRound.mimic_id = prevRound.mimic_id;
                    }
                    if (state.mimic.my_role === undefined) {
                        state.mimic.my_role = previous?.mimic?.my_role;
                    }
                    if (state.mimic.my_vote === undefined) {
                        state.mimic.my_vote = previous?.mimic?.my_vote;
                    }
                }
            }
            if (state.mode === 'spygrid' && state.spygrid) {
                if (state.spygrid.my_team === undefined) {
                    state.spygrid.my_team = previous?.spygrid?.my_team;
                }
                const prevRound = previous?.spygrid?.round ?? null;
                const nextRound = state.spygrid.round;
                if (prevRound !== null && nextRound !== null && prevRound.id === nextRound.id) {
                    if (state.spygrid.my_role === undefined) {
                        state.spygrid.my_role = previous?.spygrid?.my_role;
                    }
                    if (prevRound.cards.length === nextRound.cards.length) {
                        nextRound.cards = nextRound.cards.map((card, index) => {
                            const prevCard = prevRound.cards[index];
                            if (card.kind === null && prevCard?.kind !== null && prevCard?.kind !== undefined) {
                                return {
                                    ...card,
                                    kind: prevCard.kind,
                                };
                            }
                            return card;
                        });
                    }
                }
            }
        }
        clockOffset.value = Date.parse(state.server_time) - Date.now();
        // The messages come first: on entering the room, they were written before the turn being announced.
        if (isOwn && state.messages) {
            state.messages.forEach(addMessage);
        }
        announceChanges(previousTurn, nextTurn, isSameTurn, state.previous_turn ?? null);
        if (state.mode === 'telephone') {
            announceTelephoneStep(previous?.telephone?.round ?? null, state.telephone?.round ?? null);
        }
        if (state.mode === 'impostor') {
            announceImpostor(previous?.impostor?.round ?? null, state.impostor?.round ?? null);
        }
        if (state.mode === 'mimic') {
            announceMimic(previous?.mimic?.round ?? null, state.mimic?.round ?? null);
        }
        if (state.mode === 'spygrid') {
            announceSpygrid(previous?.spygrid?.round ?? null, state.spygrid?.round ?? null);
        }
        if (state.mode === 'intercept') {
            announceIntercept(previous?.intercept, state.intercept);
        }
        if (previous !== null) {
            announceModeration(previous.participants, state.participants);
            if ((previous.paused_at === null) !== (state.paused_at === null) && state.status === 'playing') {
                addLine({ kind: state.paused_at === null ? 'resumed' : 'paused' });
            }
        }
        play.value = state;
    }

    /** Announces Telephone step transitions, reveal start, and players becoming ready in the chat. */
    function announceTelephoneStep(previousRound: GameTelephoneRound | null, nextRound: GameTelephoneRound | null): void {
        if (nextRound === null) {
            return;
        }
        const isSameRound = previousRound !== null && previousRound.id === nextRound.id;
        if (nextRound.status === 'revealing') {
            if (!isSameRound || previousRound.status !== 'revealing') {
                if (isSameRound && previousRound.status === 'playing') {
                    for (const userId of nextRound.previous_ready_user_ids ?? []) {
                        if (!previousRound.ready_user_ids.includes(userId)) {
                            addLine({ kind: 'telephoneReady', userId });
                        }
                    }
                }
                addLine({ kind: 'telephoneRevealing' });
            }
            const isSameSlide =
                isSameRound &&
                previousRound.status === 'revealing' &&
                previousRound.reveal_chain_index === nextRound.reveal_chain_index &&
                previousRound.reveal_step_number === nextRound.reveal_step_number;
            if (nextRound.eligible_voters_count > 0) {
                if (!isSameSlide) {
                    addLine({ kind: 'telephoneVoting' });
                } else {
                    const previousVoters = previousRound.active_voter_ids ?? [];
                    for (const userId of nextRound.active_voter_ids ?? []) {
                        if (!previousVoters.includes(userId)) {
                            addLine({ kind: 'telephoneVoted', userId });
                        }
                    }
                }
            }
            if (nextRound.is_reveal_complete && (!isSameRound || !previousRound.is_reveal_complete)) {
                addLine({ kind: 'telephoneRoundEnded', round: nextRound.number });
            }

            return;
        }
        if (nextRound.status !== 'playing') {
            return;
        }
        const isSameStep =
            isSameRound &&
            previousRound.status === 'playing' &&
            previousRound.current_step === nextRound.current_step;
        if (!isSameStep) {
            if (isSameRound && previousRound.status === 'playing' && nextRound.current_step === previousRound.current_step + 1) {
                for (const userId of nextRound.previous_ready_user_ids ?? []) {
                    if (!previousRound.ready_user_ids.includes(userId)) {
                        addLine({ kind: 'telephoneReady', userId });
                    }
                }
            }
            addLine({ kind: nextRound.step_kind === 'draw' ? 'telephoneDrawing' : 'telephoneDescribing' });

            return;
        }
        for (const userId of nextRound.ready_user_ids) {
            if (!previousRound.ready_user_ids.includes(userId)) {
                addLine({ kind: 'telephoneReady', userId });
            }
        }
    }

    /** Announces every live Impostor action in the chat: drawer turns, voting, unmasking, guesses, and reveal. */
    function announceImpostor(previousRound: GameImpostorRound | null, nextRound: GameImpostorRound | null): void {
        if (nextRound === null) {
            return;
        }
        const isSameRound = previousRound !== null && previousRound.id === nextRound.id;
        if (
            nextRound.status === 'drawing' &&
            nextRound.current_drawer_id !== null &&
            (!isSameRound || previousRound.status !== 'drawing' || previousRound.current_drawer_id !== nextRound.current_drawer_id)
        ) {
            addLine({ kind: 'drawing', drawerId: nextRound.current_drawer_id });
        }
        if (nextRound.status === 'voting') {
            if (!isSameRound || previousRound.status !== 'voting') {
                addLine({ kind: 'impostorVoting' });
            } else {
                for (const userId of nextRound.voted_user_ids) {
                    if (!previousRound.voted_user_ids.includes(userId)) {
                        addLine({ kind: 'impostorVoted', userId });
                    }
                }
            }
        }
        if (nextRound.status === 'guessing' && nextRound.impostor_id !== null && (!isSameRound || previousRound.status !== 'guessing')) {
            addLine({ kind: 'impostorUnmasked', userId: nextRound.impostor_id });
        }
        if (
            isSameRound &&
            nextRound.impostor_guess !== null &&
            nextRound.impostor_guess !== previousRound.impostor_guess &&
            nextRound.impostor_id !== null
        ) {
            addLine({ kind: 'impostorGuess', userId: nextRound.impostor_id, word: nextRound.impostor_guess });
        }
        if (isSameRound && (nextRound.status === 'guessing' || nextRound.status === 'revealing') && nextRound.impostor_guess !== null) {
            const previousGuessVoters = previousRound.impostor_guess_voted_user_ids ?? [];
            for (const userId of nextRound.impostor_guess_voted_user_ids ?? []) {
                if (!previousGuessVoters.includes(userId)) {
                    addLine({ kind: 'impostorVoted', userId });
                }
            }
        }
        if (nextRound.status === 'revealing' && (!isSameRound || previousRound.status !== 'revealing')) {
            addLine({ kind: 'impostorReveal', outcome: nextRound.outcome, word: nextRound.word, impostorId: nextRound.impostor_id });
        }
    }

    /** Announces live Mimic actions in the chat: clues, voting, unmasking, and reveal. */
    function announceMimic(previousRound: GameMimicRound | null, nextRound: GameMimicRound | null): void {
        if (nextRound === null) {
            return;
        }
        const isSameRound = previousRound !== null && previousRound.id === nextRound.id;
        const previousClueIds = new Set(isSameRound ? previousRound.clues.map((c) => c.id) : []);
        for (const clue of nextRound.clues) {
            if (!previousClueIds.has(clue.id)) {
                addLine({ kind: 'mimicClue', userId: clue.author_id, text: clue.text });
            }
        }
        if (nextRound.status === 'voting') {
            if (!isSameRound || previousRound.status !== 'voting') {
                addLine({ kind: 'impostorVoting' });
            } else {
                for (const userId of nextRound.voted_user_ids) {
                    if (!previousRound.voted_user_ids.includes(userId)) {
                        addLine({ kind: 'impostorVoted', userId });
                    }
                }
            }
        }
        if (
            isSameRound &&
            (nextRound.status === 'guessing' || nextRound.status === 'revealing') &&
            previousRound.status === 'voting'
        ) {
            for (const userId of nextRound.voted_user_ids) {
                if (!previousRound.voted_user_ids.includes(userId)) {
                    addLine({ kind: 'impostorVoted', userId });
                }
            }
        }
        if (nextRound.status === 'guessing' && (!isSameRound || previousRound.status !== 'guessing')) {
            addLine({ kind: 'mimicUnmasked', userId: nextRound.mimic_id });
        }
        if (nextRound.status === 'revealing' && (!isSameRound || previousRound.status !== 'revealing')) {
            addLine({
                kind: 'mimicReveal',
                outcome: nextRound.outcome,
                word: nextRound.secret_word,
                mimicId: nextRound.mimic_id,
            });
        }
    }

    /** Announces live Spygrid actions in the chat: clues, revealed cards, and round end. */
    function announceSpygrid(previousRound: GameSpygridRound | null, nextRound: GameSpygridRound | null): void {
        if (nextRound === null) {
            return;
        }
        const isSameRound = previousRound !== null && previousRound.id === nextRound.id;
        const previousCluesCount = isSameRound ? previousRound.clue_history.length : 0;
        for (const entry of nextRound.clue_history.slice(previousCluesCount)) {
            addLine({ kind: 'spygridClue', team: entry.team, word: entry.word, count: entry.count });
        }
        if (isSameRound) {
            for (const card of nextRound.cards) {
                const before = previousRound.cards.find((c) => c.index === card.index);
                if (card.revealed && before && !before.revealed) {
                    addLine({ kind: 'spygridCard', word: card.word, cardKind: card.kind ?? 'neutral' });
                }
            }
        }
        if (nextRound.status === 'revealing' && (!isSameRound || previousRound.status !== 'revealing')) {
            addLine({ kind: 'spygridReveal', outcome: nextRound.outcome });
        }
    }

    /** Announces live Intercept actions in the chat with strict role-based visibility gating. */
    function announceIntercept(previousState: GameInterceptState | undefined, nextState: GameInterceptState | undefined): void {
        const nextRound = nextState?.round ?? null;
        if (nextRound === null) {
            return;
        }
        const previousRound = previousState?.round ?? null;
        const isSameRound = previousRound !== null && previousRound.id === nextRound.id;
        const effectiveRole = watching ? null : (nextState?.my_role ?? null);
        const attackingTeam = nextRound.attacking_team;
        const defendingTeam: GameTeam = attackingTeam === 'a' ? 'b' : 'a';

        // 1. Same-round private choosing_word votes (clue_giver only).
        if (
            isSameRound &&
            effectiveRole === 'clue_giver' &&
            previousRound.status === 'choosing_word' &&
            nextRound.status === 'choosing_word'
        ) {
            for (const [voterId, wordId] of Object.entries(nextRound.word_choice_votes)) {
                if (previousRound.word_choice_votes[voterId] !== wordId) {
                    const choice = nextRound.word_choices.find((c) => c.id === wordId);
                    if (choice) {
                        addLine({ kind: 'interceptWordVote', userId: voterId, word: choice.name, team: attackingTeam });
                    }
                }
            }
        }

        // 2. Same-round private writing_clues actions (own team only: clue_giver or defender).
        if (
            isSameRound &&
            (effectiveRole === 'clue_giver' || effectiveRole === 'defender') &&
            previousRound.status === 'writing_clues' &&
            nextRound.status === 'writing_clues'
        ) {
            const isAttacker = effectiveRole === 'clue_giver';
            const teamScope = isAttacker ? attackingTeam : defendingTeam;
            const prevClues = isAttacker ? previousRound.attacking_clues : previousRound.defending_clues;
            const nextClues = isAttacker ? nextRound.attacking_clues : nextRound.defending_clues;
            const prevById = new Map(prevClues.map((c) => [c.id, c]));
            const nextById = new Map(nextClues.map((c) => [c.id, c]));

            for (const clue of nextClues) {
                if (!prevById.has(clue.id)) {
                    addLine({ kind: 'interceptClueAdded', userId: clue.author_id, text: clue.text, team: teamScope });
                }
            }
            for (const clue of prevClues) {
                if (!nextById.has(clue.id)) {
                    addLine({ kind: 'interceptClueRemoved', text: clue.text, team: teamScope });
                }
            }
            for (const clue of nextClues) {
                const prevClue = prevById.get(clue.id);
                if (!prevClue) {
                    continue;
                }
                const addedVoters = clue.voter_ids.filter((id) => !prevClue.voter_ids.includes(id));
                const removedVoters = prevClue.voter_ids.filter((id) => !clue.voter_ids.includes(id));
                const delta = clue.votes_count - prevClue.votes_count;
                for (const userId of addedVoters) {
                    addLine({
                        kind: 'interceptClueVoted',
                        userId,
                        text: clue.text,
                        weight: addedVoters.length === 1 && removedVoters.length === 0 && delta > 0 ? delta : null,
                        team: teamScope,
                    });
                }
                for (const userId of removedVoters) {
                    addLine({ kind: 'interceptClueUnvoted', userId, text: clue.text, team: teamScope });
                }
            }
            const myTeamJustLocked = isAttacker
                ? !previousRound.attacking_clues_locked && nextRound.attacking_clues_locked
                : !previousRound.defending_clues_locked && nextRound.defending_clues_locked;
            if (!myTeamJustLocked) {
                const myRoleIds = isAttacker ? nextRound.clue_giver_ids : nextRound.defender_ids;
                for (const userId of nextRound.ready_user_ids) {
                    if (!previousRound.ready_user_ids.includes(userId) && myRoleIds.includes(userId)) {
                        addLine({ kind: 'interceptReady', userId, team: teamScope });
                    }
                }
            }
        }

        // 3. Public team lock events.
        if (isSameRound) {
            if (!previousRound.attacking_clues_locked && nextRound.attacking_clues_locked) {
                addLine({ kind: 'interceptTeamLocked', team: attackingTeam });
            }
            if (!previousRound.defending_clues_locked && nextRound.defending_clues_locked) {
                addLine({ kind: 'interceptTeamLocked', team: defendingTeam });
            }
        }

        // 4. Same-round private comparing_clues actions (clue_giver or defender only).
        if (isSameRound && (effectiveRole === 'clue_giver' || effectiveRole === 'defender')) {
            const attackingText = (id: string): string =>
                nextRound.attacking_clues.find((c) => c.id === id)?.text ??
                previousRound.attacking_clues.find((c) => c.id === id)?.text ??
                '';
            const defendingText = (id: string): string =>
                nextRound.defending_clues.find((c) => c.id === id)?.text ??
                previousRound.defending_clues.find((c) => c.id === id)?.text ??
                '';
            const prevProposalsById = new Map(previousRound.match_proposals.map((p) => [p.id, p]));

            if (previousRound.status === 'comparing_clues' && nextRound.status === 'comparing_clues') {
                for (const proposal of nextRound.match_proposals) {
                    if (!prevProposalsById.has(proposal.id) && proposal.proposer_id !== null) {
                        addLine({
                            kind: 'interceptMatchProposed',
                            userId: proposal.proposer_id,
                            attacking: attackingText(proposal.attacking_clue_id),
                            defending: defendingText(proposal.defending_clue_id),
                        });
                    }
                }
                for (const userId of nextRound.ready_user_ids) {
                    if (!previousRound.ready_user_ids.includes(userId)) {
                        addLine({ kind: 'interceptReady', userId });
                    }
                }
            }

            if (nextRound.status === 'comparing_clues' || nextRound.status === 'guessing') {
                for (const proposal of nextRound.match_proposals) {
                    const prevProposal = prevProposalsById.get(proposal.id);
                    if (proposal.is_accepted !== null && (!prevProposal || prevProposal.is_accepted === null)) {
                        addLine({
                            kind: 'interceptMatchResolved',
                            accepted: proposal.is_accepted,
                            attacking: attackingText(proposal.attacking_clue_id),
                            defending: defendingText(proposal.defending_clue_id),
                        });
                    }
                }
            }
        }

        // 5. Public phase start announcements.
        if (nextRound.status === 'choosing_word' && (!isSameRound || previousRound.status !== 'choosing_word')) {
            addLine({ kind: 'interceptChoosingWord', team: attackingTeam });
        }
        if (nextRound.status === 'writing_clues' && (!isSameRound || previousRound.status !== 'writing_clues')) {
            addLine({ kind: 'interceptWritingClues' });
        }
        if (nextRound.status === 'comparing_clues' && (!isSameRound || previousRound.status !== 'comparing_clues')) {
            addLine({ kind: 'interceptComparingClues' });
        }
        if (nextRound.status === 'guessing' && (!isSameRound || previousRound.status !== 'guessing')) {
            addLine({ kind: 'interceptGuessing', team: attackingTeam });
        }

        // 6. Same-round guessing actions.
        if (isSameRound) {
            const prevGuessesById = new Map(previousRound.guesses.map((g) => [g.id, g]));

            // Private to guessers only.
            if (effectiveRole === 'guesser' && previousRound.status === 'guessing' && nextRound.status === 'guessing') {
                for (const guess of nextRound.guesses) {
                    if (guess.status === 'proposed') {
                        const prevGuess = prevGuessesById.get(guess.id);
                        if (!prevGuess || prevGuess.text !== guess.text) {
                            addLine({ kind: 'interceptGuessProposed', userId: guess.author_id, text: guess.text, team: attackingTeam });
                        }
                    }
                }
            }

            // Public guess submission & validation.
            if (nextRound.status === 'guessing' || nextRound.status === 'round_summary' || nextRound.status === 'ended') {
                for (const guess of nextRound.guesses) {
                    if (guess.status === 'proposed') {
                        continue;
                    }
                    const prevGuess = prevGuessesById.get(guess.id);
                    if (!prevGuess || prevGuess.status === 'proposed') {
                        addLine({ kind: 'interceptGuessSubmitted', userId: guess.author_id, text: guess.text });
                    }
                    const wasResolved = prevGuess?.status === 'accepted' || prevGuess?.status === 'rejected';
                    const isResolved = guess.status === 'accepted' || guess.status === 'rejected';
                    if (isResolved && !wasResolved) {
                        addLine({ kind: 'interceptGuessValidated', text: guess.text, accepted: guess.status === 'accepted' });
                    }
                }
            }

            // Public newly revealed clues.
            if (nextRound.status === 'guessing') {
                const prevRevealed = previousRound.status === 'guessing' ? previousRound.revealed_clues_count : 0;
                if (nextRound.revealed_clues_count > prevRevealed) {
                    const revealed = nextRound.attacking_clues
                        .filter((clue) => clue.is_selected)
                        .slice(prevRevealed, nextRound.revealed_clues_count);
                    for (const clue of revealed) {
                        addLine({ kind: 'interceptClueRevealed', text: clue.text });
                    }
                }
            }
        }

        // 7. Public round_summary / ended announcement.
        const isSummary = nextRound.status === 'round_summary' || nextRound.status === 'ended';
        const wasSummary = isSameRound && (previousRound.status === 'round_summary' || previousRound.status === 'ended');
        if (isSummary && !wasSummary) {
            addLine({
                kind: 'interceptRoundSummary',
                word: nextRound.word,
                wordFound: nextRound.word_found,
                attackingTeam,
                attackingPoints: nextRound.attacking_points,
                defendingPoints: nextRound.defending_points,
                cleanSweep: nextRound.clean_sweep,
            });
        }
    }

    /** Tells the chat of the votes to exclude a player (not who votes) and of the players excluded. */
    function announceModeration(previous: GamePlayParticipant[], next: GamePlayParticipant[]): void {
        for (const participant of next) {
            const before = previous.find((candidate) => candidate.id === participant.id);
            if (participant.is_excluded && before !== undefined && !before.is_excluded) {
                addLine({ kind: 'excluded', userId: participant.id });
            } else if (!participant.is_excluded && participant.exclusion_votes > (before?.exclusion_votes ?? 0)) {
                addLine({ kind: 'vote', userId: participant.id, votes: participant.exclusion_votes, needed: participant.exclusion_votes_needed });
            }
        }
    }

    function announceChanges(
        previousTurn: GameTurn | null,
        nextTurn: GameTurn | null,
        isSameTurn: boolean,
        settledPreviousTurn: GamePlay['previous_turn'] = null,
    ): void {
        if (nextTurn === null) {
            return;
        }
        if (!isSameTurn && previousTurn !== null && settledPreviousTurn && settledPreviousTurn.id === previousTurn.id) {
            const previousKnownGuesses = previousTurn.guesses.map((guess) => guess.user_id);
            for (const guess of settledPreviousTurn.guesses) {
                if (!previousKnownGuesses.includes(guess.user_id)) {
                    addLine({ kind: 'found', userId: guess.user_id, points: guess.points });
                    if (play.value !== null) {
                        playRoomSound('found');
                    }
                }
            }
            if (previousTurn.status !== 'ended') {
                if (settledPreviousTurn.end_reason === 'reported') {
                    addLine({ kind: 'reported', drawerId: settledPreviousTurn.drawer_id });
                    playRoomSound('turnEnd');
                } else if (settledPreviousTurn.word !== null) {
                    addLine({ kind: 'word', word: settledPreviousTurn.word, drawerId: settledPreviousTurn.drawer_id });
                    playRoomSound('turnEnd');
                }
            }
        }
        const knownGuesses = isSameTurn ? previousTurn!.guesses.map((guess) => guess.user_id) : [];
        if (!isSameTurn && nextTurn.drawer_id === myId.value && play.value !== null) {
            playRoomSound('turn');
            vibrate([80, 60, 80]);
        }
        if (nextTurn.status === 'choosing' && nextTurn.drawer_id !== null && (!isSameTurn || previousTurn!.status !== 'choosing')) {
            addLine({ kind: 'choosing', drawerId: nextTurn.drawer_id });
        }
        if (nextTurn.status === 'drawing' && nextTurn.drawer_id !== null && (!isSameTurn || previousTurn!.status !== 'drawing')) {
            addLine({ kind: 'drawing', drawerId: nextTurn.drawer_id });
        }
        for (const guess of nextTurn.guesses) {
            if (!knownGuesses.includes(guess.user_id)) {
                addLine({ kind: 'found', userId: guess.user_id, points: guess.points });
                if (play.value !== null) {
                    playRoomSound('found');
                }
            }
        }
        if (nextTurn.status === 'ended' && (!isSameTurn || previousTurn!.status !== 'ended')) {
            if (nextTurn.end_reason === 'reported') {
                addLine({ kind: 'reported', drawerId: nextTurn.drawer_id });
                playRoomSound('turnEnd');
            } else if (nextTurn.word !== null) {
                addLine({ kind: 'word', word: nextTurn.word, drawerId: nextTurn.drawer_id });
                playRoomSound('turnEnd');
            }
        }
    }

    /** The user's own state, asked once the broadcast left out something they may know. */
    let refreshTimer: number | undefined;
    function refreshSoon(): void {
        window.clearTimeout(refreshTimer);
        refreshTimer = window.setTimeout(() => void refresh(), 150);
    }

    async function refresh(): Promise<void> {
        try {
            apply(await fetchGamePlay(gameId), true);
        } catch {
            // The next broadcast or presence brings it.
        }
    }

    function onBroadcast(state: GamePlay): void {
        const previousTurn = play.value?.turn ?? null;
        const previousRound = play.value?.telephone?.round ?? null;
        const previousImpostorRound = play.value?.impostor?.round ?? null;
        apply(state, false);
        const next = state.turn;
        const nextRound = state.telephone?.round ?? null;
        const nextImpostorRound = state.impostor?.round ?? null;
        const needsTelephoneState =
            state.mode === 'telephone' &&
            (nextRound?.id !== previousRound?.id ||
                nextRound?.current_step !== previousRound?.current_step ||
                nextRound?.status !== previousRound?.status);
        const needsImpostorState =
            state.mode === 'impostor' &&
            (nextImpostorRound?.id !== previousImpostorRound?.id ||
                nextImpostorRound?.status !== previousImpostorRound?.status ||
                nextImpostorRound?.strokes_count !== previousImpostorRound?.strokes_count);
        const needsInterceptState = state.mode === 'intercept';
        const needsMimicState = state.mode === 'mimic';
        const needsSpygridState = state.mode === 'spygrid';
        const needsOwnState =
            state.status === 'ended' ||
            needsTelephoneState ||
            needsImpostorState ||
            needsInterceptState ||
            needsMimicState ||
            needsSpygridState ||
            (next !== null && (next.id !== previousTurn?.id || next.status !== previousTurn.status) && (next.drawer_id === myId.value || hasGuessed.value));
        if (needsOwnState) {
            if (watching) {
                if (needsImpostorState || needsInterceptState || needsMimicState || needsSpygridState) {
                    void markPresent();
                }
            } else {
                refreshSoon();
            }
        }
    }

    async function markPresent(): Promise<void> {
        try {
            apply(await (watching ? watchGamePlay(gameId) : markPresentInGamePlay(gameId)), true);
            loadStatus.value = 'loaded';
        } catch (error) {
            const status = isAxiosError(error) ? error.response?.status : undefined;
            if (status === 410) {
                loadStatus.value = 'excluded';
            } else if (loadStatus.value === 'loading') {
                loadStatus.value = status === 404 ? 'not-found' : status === 403 ? 'forbidden' : status === 409 ? 'not-found' : 'failed';
            }
        }
    }

    /* A deadline passed on the device: the server is asked to move on (a little later on each device, as one suffices). */
    let requestedDeadline: number | null = null;
    watch(serverNow, (now) => {
        const due = deadline.value;
        if (watching || due === null || isPaused.value || isFrozen.value || now < due + 500 || requestedDeadline === due) {
            return;
        }
        requestedDeadline = due;
        window.setTimeout(() => void progressGamePlay(gameId).then((state) => apply(state, true)).catch(() => undefined), Math.random() * 1500);
    });

    /* The last seconds of a turn or Telephone step tick for players. */
    watch(secondsLeft, (seconds, previous) => {
        if (isPaused.value || isFrozen.value || seconds === null || seconds === previous || seconds <= 0 || seconds > 5) {
            return;
        }
        if (mode.value === 'telephone') {
            if (telephoneRound.value?.status === 'playing' && telephoneMyStep.value && !telephoneMyStep.value.is_ready) {
                playRoomSound('tick');
            }
            return;
        }
        if (turn.value?.status === 'drawing' && !hasGuessed.value) {
            playRoomSound('tick');
        }
    });

    /* Back from a lost connection: the state is asked again (the broadcasts missed meanwhile are gone). */
    watch(connectionStatus, (status, previous) => {
        if (status === 'connected' && previous !== undefined && previous !== 'connected' && loadStatus.value === 'loaded') {
            void markPresent();
        }
    });

    async function say(text: string): Promise<GuessOutcome | null> {
        if (watching) {
            const commented = await sendGameComment(gameId, text);
            apply(commented.play, true);
            if (commented.outcome === 'hidden') {
                // During a pause, a comment that would be a guess is shown to its author only, as if sent.
                addLine({ kind: 'message', userId: auth.user?.id ?? '', userName: auth.user?.name, isSpectator: true, text });
            }

            return commented.outcome;
        }
        const result = await sendGameMessage(gameId, text);
        apply(result.play, true);
        if (result.outcome === 'correct') {
            vibrate(120);
        } else if (result.outcome === 'close') {
            addLine({ kind: 'close', text });
        } else if (result.outcome === 'withheld') {
            addLine({ kind: 'withheld' });
        } else if (result.outcome === 'hidden') {
            // During a pause, a message that would be a guess is shown to its author only, as if sent.
            addLine({ kind: 'message', userId: myId.value, text });
        }

        return result.outcome;
    }

    async function choose(wordId: string): Promise<void> {
        apply(await chooseGameWord(gameId, wordId), true);
    }

    /** The organizer excludes the player; another player votes to. */
    async function exclude(userId: string): Promise<void> {
        apply(await excludeFromGamePlay(gameId, userId), true);
    }

    /** The organizer excludes a spectator. */
    async function excludeSpectator(userId: string): Promise<void> {
        apply(await excludeGameSpectator(gameId, userId), true);
    }

    async function withdrawExclusionVote(userId: string): Promise<void> {
        apply(await withdrawGameExclusionVote(gameId, userId), true);
    }

    /** Reports the drawing of the turn being drawn, with a copy of it as the device shows it. */
    async function report(drawing: Blob): Promise<void> {
        if (turn.value === null) {
            return;
        }
        apply(await reportGameDrawing(gameId, turn.value.id, drawing), true);
    }

    async function start(): Promise<void> {
        apply(await startGamePlay(gameId), true);
    }

    async function pause(): Promise<void> {
        apply(await pauseGamePlay(gameId), true);
    }

    async function resume(): Promise<void> {
        apply(await resumeGamePlay(gameId), true);
    }

    async function end(): Promise<void> {
        apply(await endGamePlay(gameId), true);
    }

    async function submitStep(payload: { description?: string; drawing?: Blob | null; ready?: boolean }): Promise<void> {
        apply(await submitTelephoneStep(gameId, payload), true);
    }

    async function unreadyStep(): Promise<void> {
        apply(await unreadyTelephoneStep(gameId), true);
    }

    async function advanceReveal(): Promise<void> {
        apply(await advanceTelephoneReveal(gameId), true);
    }

    async function jumpReveal(chainIndex: number, stepNumber: number): Promise<void> {
        apply(await jumpTelephoneReveal(gameId, chainIndex, stepNumber), true);
    }

    async function nextRound(): Promise<void> {
        apply(await startNextTelephoneRound(gameId), true);
    }

    async function reportStep(stepId: string): Promise<void> {
        apply(await reportTelephoneStep(gameId, stepId), true);
    }

    async function voteStep(stepId: string, value: 'up' | 'down'): Promise<void> {
        apply(await voteTelephoneStep(gameId, stepId, value), true);
    }

    async function drawImpostorStroke(points: number[], size: number): Promise<void> {
        apply(await submitImpostorStroke(gameId, points, size), true);
    }

    async function castImpostorVote(accusedId: string): Promise<void> {
        apply(await voteImpostor(gameId, accusedId), true);
    }

    async function guessImpostorWord(guess: string): Promise<void> {
        apply(await submitImpostorGuess(gameId, guess), true);
    }

    async function castImpostorGuessVote(accept: boolean): Promise<void> {
        apply(await voteImpostorGuess(gameId, accept), true);
    }

    async function nextImpostorRound(): Promise<void> {
        apply(await startNextImpostorRound(gameId), true);
    }

    async function reportImpostor(roundId: string, drawing?: Blob | null): Promise<void> {
        apply(await reportImpostorRound(gameId, roundId, drawing), true);
    }

    async function pickInterceptTeam(team: GameTeam | null): Promise<void> {
        apply(await chooseInterceptTeam(gameId, team), true);
    }

    async function shuffleInterceptTeams(): Promise<void> {
        apply(await randomizeInterceptTeams(gameId), true);
    }

    async function pickInterceptWord(wordId: string): Promise<void> {
        apply(await voteInterceptWord(gameId, wordId), true);
    }

    async function createInterceptClue(text: string): Promise<void> {
        apply(await addInterceptClue(gameId, text), true);
    }

    async function removeInterceptClue(clueId: string): Promise<void> {
        apply(await deleteInterceptClue(gameId, clueId), true);
    }

    async function voteOnInterceptClue(clueId: string): Promise<void> {
        apply(await toggleInterceptClueVote(gameId, clueId), true);
    }

    async function readyIntercept(): Promise<void> {
        apply(await toggleInterceptReady(gameId), true);
    }

    async function proposeClueMatch(attackingClueId: string, defendingClueId: string): Promise<void> {
        apply(await proposeInterceptMatch(gameId, attackingClueId, defendingClueId), true);
    }

    async function voteClueMatch(proposalId: string, accept: boolean): Promise<void> {
        apply(await voteInterceptMatch(gameId, proposalId, accept), true);
    }

    async function sendInterceptGuess(text: string): Promise<void> {
        apply(await submitInterceptGuess(gameId, text), true);
    }

    async function voteOnInterceptGuess(guessId: string): Promise<void> {
        apply(await voteInterceptGuess(gameId, guessId), true);
    }

    async function validateClueGuess(guessId: string, accept: boolean): Promise<void> {
        apply(await validateInterceptGuess(gameId, guessId, accept), true);
    }

    async function sayInterceptMessage(text: string): Promise<void> {
        const next = await sendInterceptMessage(gameId, text);
        apply(next, true);
    }

    async function nextInterceptRound(): Promise<void> {
        apply(await startNextInterceptRound(gameId), true);
    }

    async function sendMimicClue(text: string): Promise<void> {
        apply(await submitMimicClue(gameId, text), true);
    }

    async function castMimicVote(accusedId: string): Promise<void> {
        apply(await voteMimic(gameId, accusedId), true);
    }

    async function guessMimicWord(wordIndex: number): Promise<void> {
        apply(await submitMimicGuess(gameId, wordIndex), true);
    }

    async function nextMimicRound(): Promise<void> {
        apply(await startNextMimicRound(gameId), true);
    }

    async function sendSpygridClue(word: string, count: number): Promise<void> {
        apply(await submitSpygridClue(gameId, word, count), true);
    }

    async function pickSpygridCard(cardIndex: number): Promise<void> {
        apply(await guessSpygridCard(gameId, cardIndex), true);
    }

    async function passSpygridTurn(): Promise<void> {
        apply(await endSpygridTurn(gameId), true);
    }

    async function nextSpygridRound(): Promise<void> {
        apply(await startNextSpygridRound(gameId), true);
    }

    /* Keep local private team chat synced from server payloads. */
    watch(
        () => play.value?.intercept?.messages,
        (next) => {
            if (Array.isArray(next)) {
                interceptMessages.value = next;
            }
        },
        { immediate: true },
    );

    let activeInterceptChannel: string | null = null;
    function leaveInterceptChannel(): void {
        if (activeInterceptChannel !== null) {
            echo().leave(activeInterceptChannel);
            activeInterceptChannel = null;
        }
    }

    watch(
        [mode, interceptMyChatScope, () => play.value?.status],
        ([currentMode, scope, status]) => {
            if (watching || currentMode !== 'intercept' || status !== 'playing' || !scope) {
                leaveInterceptChannel();

                return;
            }
            const nextChannel = `games.${gameId}.intercept.${scope}`;
            if (activeInterceptChannel === nextChannel) {
                return;
            }
            leaveInterceptChannel();
            activeInterceptChannel = nextChannel;
            echo()
                .private(nextChannel)
                .listen('.intercept.message', (message: GameInterceptMessage) => {
                    if (!interceptMessages.value.some((m) => m.id === message.id)) {
                        interceptMessages.value = [...interceptMessages.value, message].slice(-50);
                    }
                });
        },
    );

    function leave(): void {
        if (watching) {
            stopWatchingGamePlay(gameId);
        } else {
            markAbsentFromGamePlay(gameId);
        }
    }

    function onVisibilityChange(): void {
        if (document.visibilityState === 'visible' && loadStatus.value === 'loaded') {
            void markPresent();
        }
    }

    let presenceTimer: number | undefined;
    let clockTimer: number | undefined;
    const channelName = `games.${gameId}.play`;
    const spectatorsChannelName = `games.${gameId}.spectators`;

    onMounted(async () => {
        clockTimer = window.setInterval(() => (deviceNow.value = Date.now()), 250);
        await markPresent();
        if (loadStatus.value !== 'loaded') {
            return;
        }
        channel.value = echo()
            .join(channelName)
            .listen('.play.updated', (state: GamePlay) => onBroadcast(state))
            .listen('.chat.message', (message: GameChatMessage) => addMessage(message))
            .listenForWhisper('reaction', (data: { k?: string; n?: string }) => {
                if (data.k && (ROOM_REACTIONS as readonly string[]).includes(data.k)) {
                    pushReaction(data.k as RoomReactionKind, typeof data.n === 'string' ? data.n : undefined);
                }
            });
        if (watching) {
            echo()
                .private(spectatorsChannelName)
                .listen('.spectator.comment', (message: GameChatMessage) => addMessage(message));
        }
        presenceTimer = window.setInterval(() => void markPresent(), ROOM_PRESENCE_INTERVAL_MS);
        document.addEventListener('visibilitychange', onVisibilityChange);
        window.addEventListener('pagehide', leave);
    });

    /** Excluded, the player leaves the room at once: no more presence, nor channel. */
    function stopListening(): void {
        window.clearInterval(presenceTimer);
        document.removeEventListener('visibilitychange', onVisibilityChange);
        window.removeEventListener('pagehide', leave);
        if (channel.value !== null) {
            echo().leave(channelName);
            channel.value = null;
        }
        if (watching) {
            echo().leave(spectatorsChannelName);
        }
        leaveInterceptChannel();
    }
    watch(
        () => play.value?.spectators.some((spectator) => spectator.id === auth.user?.id) ?? false,
        (isListed, wasListed) => {
            if (watching && wasListed && !isListed && loadStatus.value === 'loaded') {
                void markPresent();
            }
        },
    );

    watch([isExcluded, loadStatus], ([excluded, status]) => {
        if (excluded || status === 'excluded') {
            loadStatus.value = 'excluded';
            stopListening();
        }
    });

    onUnmounted(() => {
        window.clearInterval(presenceTimer);
        window.clearInterval(clockTimer);
        window.clearTimeout(refreshTimer);
        reactionTimers.forEach((timer) => window.clearTimeout(timer));
        document.removeEventListener('visibilitychange', onVisibilityChange);
        window.removeEventListener('pagehide', leave);
        if (channel.value !== null) {
            echo().leave(channelName);
            leave();
        }
        if (watching) {
            echo().leave(spectatorsChannelName);
        }
        leaveInterceptChannel();
    });

    return {
        myId,
        play,
        loadStatus,
        lines,
        serverNow,
        channel,
        connectionStatus,
        reactions,
        sendReaction,
        mode,
        minPlayers,
        telephone,
        telephoneRound,
        telephoneMyStep,
        impostor,
        impostorRound,
        impostorMyRole,
        impostorMyVote,
        impostorMyGuessVote,
        intercept,
        interceptRound,
        interceptMyRole,
        interceptMyTeam,
        interceptMyChatScope,
        interceptMessages,
        mimic,
        mimicRound,
        mimicMyRole,
        mimicMyVote,
        spygrid,
        spygridRound,
        spygridMyRole,
        spygridMyTeam,
        turn,
        isDrawer,
        hasGuessed,
        isOrganizer,
        onlyOrganizerDraws,
        isOrganizerConnected,
        hasConnectedDrawer,
        connectedCount,
        isPaused,
        isFrozen,
        secondsLeft,
        lobbyWaitsFor,
        exclude,
        excludeSpectator,
        withdrawExclusionVote,
        report,
        say,
        choose,
        start,
        pause,
        resume,
        end,
        submitStep,
        unreadyStep,
        advanceReveal,
        jumpReveal,
        nextRound,
        reportStep,
        voteStep,
        drawImpostorStroke,
        castImpostorVote,
        castImpostorGuessVote,
        guessImpostorWord,
        nextImpostorRound,
        reportImpostor,
        pickInterceptTeam,
        shuffleInterceptTeams,
        pickInterceptWord,
        createInterceptClue,
        removeInterceptClue,
        voteOnInterceptClue,
        readyIntercept,
        proposeClueMatch,
        voteClueMatch,
        sendInterceptGuess,
        voteOnInterceptGuess,
        validateClueGuess,
        sayInterceptMessage,
        nextInterceptRound,
        sendMimicClue,
        castMimicVote,
        guessMimicWord,
        nextMimicRound,
        sendSpygridClue,
        pickSpygridCard,
        passSpygridTurn,
        nextSpygridRound,
    };
}
