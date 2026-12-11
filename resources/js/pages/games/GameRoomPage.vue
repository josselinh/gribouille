<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, onUnmounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { fetchGame } from '@/api/games';
import AppHeader from '@/components/AppHeader.vue';
import AppIcon from '@/components/AppIcon.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import GameRoomBubbles from '@/components/GameRoomBubbles.vue';
import GameRoomCanvas from '@/components/GameRoomCanvas.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import GameRoomLobbyPlayers from '@/components/GameRoomLobbyPlayers.vue';
import GameRoomRanking from '@/components/GameRoomRanking.vue';
import GameRoomSpectators from '@/components/GameRoomSpectators.vue';
import GameRoomWordChoice from '@/components/GameRoomWordChoice.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import { useGameRoom } from '@/composables/useGameRoom';
import { usePageTitle } from '@/composables/usePageTitle';
import { useRoomDevice } from '@/composables/useRoomDevice';
import { useToasts } from '@/composables/useToasts';
import { focusRingClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { DRAWING_COLORS } from '@/lib/drawing';
import { deviceTimeZone, formatGameStart } from '@/lib/games';
import { unlockRoomSounds } from '@/lib/roomSounds';
import type { Game, GamePlayParticipant, GamePlaySpectator } from '@/types/models';

/**
 * The room of a game played on Gribouille, on a page of its own (under the site's header, without breadcrumb nor
 * footer, so that the canvas gets the room it needs on a phone): its waiting room until the play is launched, then the
 * play itself, portrait first (the canvas on top, the drawer's tools or the chat under it) and side by side in
 * landscape. Once the play is over, the
 * players go back to the page of the game, which shows its ranking and gallery. The organizer excludes a player, the
 * others vote to (from the ranking, or the waiting room), and the players report the drawing being drawn. The
 * spectators watching the room are listed under its players, the organizer excluding one.
 */
const route = useRoute();
const router = useRouter();
const { t } = useI18n();
const { showToast } = useToasts();

const gameId = String(route.params.id);
const game = ref<Game | null>(null);
const room = useGameRoom(gameId);
const { play, turn, myId, lines, isDrawer, hasGuessed, isOrganizer, connectedCount, isPaused, isFrozen, secondsLeft, channel, connectionStatus } = room;
useRoomDevice();

usePageTitle(() => game.value?.title);

fetchGame(gameId)
    .then((loaded) => (game.value = loaded))
    .catch(() => undefined);

const participants = computed(() => play.value?.participants ?? []);
const drawerName = computed(() => participants.value.find((participant) => participant.id === turn.value?.drawer_id)?.name ?? '');
const timer = computed(() => {
    if (secondsLeft.value === null) {
        return null;
    }

    return `${Math.floor(secondsLeft.value / 60)}:${String(secondsLeft.value % 60).padStart(2, '0')}`;
});
const isLastSeconds = computed(() => turn.value?.status === 'drawing' && (secondsLeft.value ?? 99) <= 10);
const lettersCount = computed(() => turn.value?.hint?.filter((character) => character === null || /[\p{L}\p{N}]/u.test(character)).length ?? 0);
/** The current player picks the word of their turn (not during a pause, which hides the words offered). */
const isChoosingWord = computed(() => isDrawer.value && turn.value?.status === 'choosing' && !isPaused.value);
/** Another player picks the word of their turn: the canvas makes way for the whole chat. */
const isWaitingForWord = computed(() => !isDrawer.value && turn.value?.status === 'choosing');
/* While the play is paused, the players chat but do not guess. */
const chatFieldLabel = computed(() =>
    turn.value?.status === 'drawing' && !isDrawer.value && !hasGuessed.value && !isPaused.value ? t('room.chat.guess') : t('room.chat.message'),
);

/* The waiting room: the registered players, those connected first. */
const lobbyPlayers = computed(() => {
    const connected = new Set(participants.value.filter((participant) => participant.is_connected).map((participant) => participant.id));
    const players = game.value?.players ?? participants.value.map(({ id, name }) => ({ id, name }));

    return [...players]
        .sort((first, second) => Number(connected.has(second.id)) - Number(connected.has(first.id)))
        .map((player) => ({ ...player, isConnected: connected.has(player.id), participant: participants.value.find((participant) => participant.id === player.id) }));
});
/** What the waiting room waits for, told to the players: the organizer, the countdown to the launch, or a second player. */
const lobbyWait = computed(() => {
    switch (room.lobbyWaitsFor.value) {
        case 'organizer':
            return t('room.lobby.waitingForOrganizer');
        case 'countdown':
            return t('room.lobby.countdown', { time: timer.value ?? '0:00' });
        default:
            return t('room.lobby.waitingForPlayer');
    }
});

/* Excluding a player (the organizer) or voting to (the others), confirmed; taking back a vote is not. */
const moderated = ref<GamePlayParticipant | null>(null);
const isConfirmingModeration = ref(false);
const myVotes = computed(() => play.value?.my_exclusion_votes ?? []);
const moderationTexts = computed(() => {
    const participant = moderated.value;
    if (participant === null) {
        return { title: '', message: '', confirm: '' };
    }
    if (isOrganizer.value) {
        return {
            title: t('room.moderation.excludeTitle', { name: participant.name }),
            message: t('room.moderation.excludeMessage', { name: participant.name }),
            confirm: t('room.moderation.excludeConfirm'),
        };
    }

    return {
        title: t('room.moderation.voteTitle', { name: participant.name }),
        message: t('room.moderation.voteMessage', { name: participant.name, needed: participant.exclusion_votes_needed }),
        confirm: t('room.moderation.voteConfirm'),
    };
});

function moderate(participant: GamePlayParticipant): void {
    actionError.value = null;
    if (!isOrganizer.value && myVotes.value.includes(participant.id)) {
        void act(() => room.withdrawExclusionVote(participant.id));

        return;
    }
    moderated.value = participant;
    isRankingOpen.value = false;
    isLobbyPlayersOpen.value = false;
    isConfirmingModeration.value = true;
}

async function confirmModeration(): Promise<void> {
    const participant = moderated.value;
    if (participant === null) {
        return;
    }
    await act(() => room.exclude(participant.id));
    if (actionError.value === null) {
        isConfirmingModeration.value = false;
        showToast(isOrganizer.value ? t('room.moderation.excluded', { name: participant.name }) : t('room.moderation.voted', { name: participant.name }));
    }
}

/* The spectators, listed for everyone; the organizer excludes one, confirmed. */
const spectators = computed(() => play.value?.spectators ?? []);
const excludedSpectator = ref<GamePlaySpectator | null>(null);
const isConfirmingSpectatorExclusion = ref(false);

function askSpectatorExclusion(spectator: GamePlaySpectator): void {
    actionError.value = null;
    excludedSpectator.value = spectator;
    isRankingOpen.value = false;
    isLobbyPlayersOpen.value = false;
    isConfirmingSpectatorExclusion.value = true;
}

async function confirmSpectatorExclusion(): Promise<void> {
    const spectator = excludedSpectator.value;
    if (spectator === null) {
        return;
    }
    await act(() => room.excludeSpectator(spectator.id));
    if (actionError.value === null) {
        isConfirmingSpectatorExclusion.value = false;
        showToast(t('room.spectators.excluded', { name: spectator.name }));
    }
}

/* Reporting the drawing being drawn, with a copy of it as the device shows it. */
const canvasRef = ref<InstanceType<typeof GameRoomCanvas> | null>(null);
const isConfirmingReport = ref(false);
const canReport = computed(() => turn.value?.status === 'drawing' && !isDrawer.value);

async function reportDrawing(): Promise<void> {
    await act(async () => {
        const drawing = await canvasRef.value?.snapshot();
        if (!drawing) {
            throw new Error('No drawing');
        }
        await room.report(drawing);
    });
    if (actionError.value === null) {
        isConfirmingReport.value = false;
        showToast(t('room.report.done'));
    }
}

const isRankingOpen = ref(false);

/**
 * The drawer reads the chat in a modal, opened from a button which counts the lines arrived since they last saw it;
 * meanwhile, the messages of the others come as bubbles in the bottom right corner of the room.
 */
const isChatOpen = ref(false);

/** On a wider screen (the `wide-landscape` variant of `app.css`), the canvas fits the room, for everyone. */
const wideLandscapeQuery = window.matchMedia('(orientation: landscape) and (min-height: 501px)');
const isWideLandscape = ref(wideLandscapeQuery.matches);
const onWideLandscapeChange = (event: MediaQueryListEvent): void => {
    isWideLandscape.value = event.matches;
};
wideLandscapeQuery.addEventListener('change', onWideLandscapeChange);
onUnmounted(() => wideLandscapeQuery.removeEventListener('change', onWideLandscapeChange));

/** The canvas fits the room left under the line of the turn: on a wider screen, and for the drawer on every screen. */
const isFitted = computed(() => isWideLandscape.value || isDrawer.value);

/**
 * Once fitted, the drawer's tools stand where they leave the canvas the most room, as the room of the canvas is
 * measured: in a column on its right, on as few columns of 40 px as the height allows (`toolsColumns`, from 3), or
 * under it, their height (`toolsRowHeight`) depending on the lines the colours take, the button of the chat under them.
 */
const TOOLS_CELL_PX = 40;
const TOOL_ACTIONS_COUNT = 8;
const TOOL_PX = 36;
const SWATCH_PX = 38;
/** The button of the chat, under the column of the tools or under them. */
const BUTTONS_HEIGHT_PX = 46;
const BUTTON_HEIGHT_PX = 34;
const canvasArea = ref<HTMLElement | null>(null);
const leavesMoreRoomBelow = ref(false);
const toolsRowHeight = ref(0);
const toolsColumns = ref(3);
function toolsColumnHeight(columns: number): number {
    return (
        Math.ceil(TOOL_ACTIONS_COUNT / columns) * TOOLS_CELL_PX - 4 + 8 + Math.ceil(DRAWING_COLORS.length / columns) * (TOOLS_CELL_PX - 4) - 4 + BUTTONS_HEIGHT_PX
    );
}
const canvasAreaObserver = new ResizeObserver(([entry]) => {
    if (!entry) {
        return;
    }
    const { width, height } = entry.contentRect;
    const swatchesPerLine = Math.max(1, Math.floor((width + 6) / SWATCH_PX));
    toolsRowHeight.value = TOOL_PX + 8 + Math.ceil(DRAWING_COLORS.length / swatchesPerLine) * SWATCH_PX - 6 + 8 + BUTTON_HEIGHT_PX + 8;
    toolsColumns.value = [3, 4, 5, 6].find((columns) => toolsColumnHeight(columns) <= height) ?? 6;
    const columnWidth = toolsColumns.value * TOOLS_CELL_PX + 4;
    leavesMoreRoomBelow.value = Math.min(width, ((height - toolsRowHeight.value) * 4) / 3) > Math.min(width - columnWidth, (height * 4) / 3);
});
watch(canvasArea, (element) => {
    canvasAreaObserver.disconnect();
    if (element) {
        canvasAreaObserver.observe(element);
    }
});
onUnmounted(() => canvasAreaObserver.disconnect());
const isToolsBelow = computed(() => isDrawer.value && leavesMoreRoomBelow.value);
/** On a fitted canvas, a guesser's chat stands in a column on its right (20 rem at least), taking the room it leaves. */
const hasChatByCanvas = computed(() => isFitted.value && !isDrawer.value && !isWaitingForWord.value);
/**
 * On a phone in portrait, while a guesser types in the field of the chat (the focus in its form), its lines make way
 * for the on-screen keyboard: the canvas keeps its size, and the field stands at the bottom of the room, over it if
 * need be.
 */
const isTypingInChat = ref(false);
function onChatFocusOut(event: FocusEvent): void {
    const section = event.currentTarget as HTMLElement;
    if (!(event.relatedTarget instanceof Node && section.contains(event.relatedTarget))) {
        isTypingInChat.value = false;
    }
}
const hidesChatLines = computed(() => isTypingInChat.value && !isWaitingForWord.value);
/** The drawer reads the chat in a modal. */
const readsChatInModal = computed(() => isDrawer.value);
const seenLinesCount = ref(0);
const unseenLinesCount = computed(() => (isChatOpen.value ? 0 : Math.max(0, lines.value.length - seenLinesCount.value)));
watch([isChatOpen, () => lines.value.length], () => {
    if (isChatOpen.value) {
        seenLinesCount.value = lines.value.length;
    }
});
watch(readsChatInModal, (inModal) => {
    if (inModal) {
        seenLinesCount.value = lines.value.length;
    } else {
        isChatOpen.value = false;
    }
});
/** The players of the waiting room, in a dialog on phones (the column shows them from `sm`). */
const isLobbyPlayersOpen = ref(false);
const lobbyPlayersTitle = computed(() => t('room.lobby.players', { connected: connectedCount.value, registered: lobbyPlayers.value.length }));
const isConfirmingEnd = ref(false);
const actionError = ref<string | null>(null);
const isActing = ref(false);

async function act(action: () => Promise<void>): Promise<void> {
    isActing.value = true;
    actionError.value = null;
    try {
        await action();
    } catch (error) {
        actionError.value = isAxiosError(error) ? (Object.values(error.response?.data?.errors ?? {}).flat()[0] as string | undefined) ?? error.response?.data?.message ?? t('common.unexpectedError') : t('common.unexpectedError');
    } finally {
        isActing.value = false;
    }
}

/** The organizer pauses or resumes the play; a refusal is told by a toast, the play showing no form. */
async function togglePause(): Promise<void> {
    await act(isPaused.value ? room.resume : room.pause);
    if (actionError.value !== null) {
        showToast(actionError.value, 'error');
        actionError.value = null;
    }
}

/** In development (the Vite server), any player freezes the time of the play to look at it; the server only allows it locally. */
const canFreeze = import.meta.env.DEV;

async function toggleFreeze(): Promise<void> {
    await act(isFrozen.value ? room.unfreeze : room.freeze);
    if (actionError.value !== null) {
        showToast(actionError.value, 'error');
        actionError.value = null;
    }
}

async function endPlay(): Promise<void> {
    await act(room.end);
    isConfirmingEnd.value = false;
}

/* Once the play is launched, the players of the waiting room are no longer shown; once it is over, the room closes:
 * everyone goes to the page of the game. */
watch(
    () => play.value?.status,
    (status) => {
        if (status !== 'lobby') {
            isLobbyPlayersOpen.value = false;
        }
        if (status === 'ended') {
            void router.replace({ name: 'games.show', params: { id: gameId } });
            showToast(t('room.ended'), 'info');
        }
    },
);
</script>

<template>
    <div
        class="fixed inset-x-0 flex flex-col overflow-hidden bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100"
        style="top: var(--room-top, 0); height: var(--room-height, 100dvh)"
        @pointerdown.once="unlockRoomSounds"
        @keydown.once="unlockRoomSounds"
    >
        <AppHeader class="shrink-0" />
        <h1 class="sr-only">{{ game?.title ?? $t('room.title') }}</h1>

        <p v-if="connectionStatus === 'reconnecting' || connectionStatus === 'disconnected'" class="shrink-0 bg-amber-100 px-3 py-1 text-center text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200" role="status">
            {{ $t('room.reconnecting') }}
        </p>

        <!-- Loading, or a room the user cannot enter. -->
        <div v-if="room.loadStatus.value !== 'loaded' || play === null" class="flex flex-1 flex-col items-center justify-center gap-4 p-6 text-center">
            <p v-if="room.loadStatus.value === 'loading'" class="text-zinc-500 dark:text-zinc-400">{{ $t('room.loading') }}</p>
            <template v-else>
                <p>{{ $t(`room.unavailable.${room.loadStatus.value}`) }}</p>
                <RouterLink :to="{ name: 'games.show', params: { id: gameId } }" :class="secondaryButtonClass">{{ $t('room.backToGame') }}</RouterLink>
            </template>
        </div>

        <!-- The waiting room. -->
        <main v-else-if="play.status === 'lobby'" class="mx-auto flex min-h-0 w-full max-w-5xl flex-1 flex-col gap-3 overflow-y-auto p-3 landscape:flex-row sm:px-4">
            <section class="flex flex-col gap-3 landscape:w-1/2">
                <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="-mt-1 -mr-2 flex items-center justify-between gap-2">
                        <h2 class="text-lg font-semibold">{{ $t('room.lobby.title') }}</h2>
                        <GameRoomControls :players-label="lobbyPlayersTitle" @open-players="isLobbyPlayersOpen = true" />
                    </div>
                    <p v-if="game" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                        {{ $t('room.lobby.scheduled', { date: formatGameStart(game.scheduled_at, deviceTimeZone()) }) }}
                    </p>
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                        {{ $t(play.settings.word_choices === 0 ? 'room.lobby.settingsRandomWord' : 'room.lobby.settings', { seconds: play.settings.turn_seconds, choices: play.settings.word_choices, letters: play.settings.revealed_letters }) }}
                    </p>
                </div>
                <div class="hidden rounded-lg border border-zinc-200 bg-white p-4 sm:block dark:border-zinc-800 dark:bg-zinc-900">
                    <h2 class="font-semibold">{{ lobbyPlayersTitle }}</h2>
                    <GameRoomLobbyPlayers class="mt-2" :players="lobbyPlayers" :my-id="myId" :is-organizer="isOrganizer" :my-votes="myVotes" @moderate="moderate" />
                    <GameRoomSpectators class="mt-3" :spectators="spectators" :can-exclude="isOrganizer" @exclude="askSpectatorExclusion" />
                </div>
                <div v-if="isOrganizer" class="flex flex-col gap-2">
                    <button type="button" :class="primaryButtonClass" :disabled="isActing || connectedCount < 2" @click="act(room.start)">
                        <AppIcon name="play" />
                        {{ $t('room.lobby.start') }}
                    </button>
                    <p v-if="actionError" class="text-sm text-red-600 dark:text-red-400" role="alert">{{ actionError }}</p>
                </div>
                <p v-if="!isOrganizer" class="text-sm font-medium tabular-nums">{{ lobbyWait }}</p>
            </section>
            <section class="flex min-h-64 flex-1 flex-col landscape:w-1/2">
                <GameRoomChat :lines="lines" :participants="participants" :my-id="myId" :field-label="$t('room.chat.message')" :send="room.say" />
            </section>
        </main>

        <!-- The play. -->
        <main v-else class="relative mx-auto flex min-h-0 w-full max-w-5xl flex-1 flex-col gap-1 overflow-y-auto px-2 pt-1 pb-2 sm:px-4 sm:pb-3">
            <!-- What the turn is about, on the whole width of the room. -->
            <div class="flex min-h-9 shrink-0 items-center gap-2">
                <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3" aria-live="polite">
                    <template v-if="turn?.status === 'choosing'">
                        <span v-if="isDrawer" class="font-medium">{{ $t('room.turn.yourChoice') }}</span>
                        <span v-else class="text-zinc-600 dark:text-zinc-400">{{ $t('room.turn.choosing', { name: drawerName }) }}</span>
                    </template>
                    <template v-else-if="turn?.status === 'drawing'">
                        <span v-if="isDrawer" class="font-medium">{{ $t('room.turn.draw', { word: turn.word }) }}</span>
                        <span v-else-if="hasGuessed" class="font-medium text-emerald-700 dark:text-emerald-400">{{ $t('room.turn.found', { word: turn.word }) }}</span>
                        <template v-else>
                            <span class="font-mono text-xl font-semibold tracking-[0.3em]" :aria-label="$t('room.turn.letters', lettersCount)">
                                <span v-for="(character, index) in turn.hint ?? []" :key="index">{{ character ?? '_' }}</span>
                            </span>
                            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $t('room.turn.letters', lettersCount) }}</span>
                        </template>
                        <span v-if="turn.word_group_name" class="text-xs text-zinc-500 dark:text-zinc-400">{{ $t('room.turn.category', { name: turn.word_group_name }) }}</span>
                    </template>
                    <span v-else-if="turn?.status === 'ended' && turn.end_reason === 'reported'" class="font-medium text-red-700 dark:text-red-400">
                        {{ $t('room.turn.reported', { name: drawerName }) }}
                    </span>
                    <span v-else-if="turn?.status === 'ended'" class="font-medium text-brand-700 dark:text-brand-300">
                        {{ turn.word ? $t('room.chat.word', { word: turn.word }) : $t('room.turn.skipped', { name: drawerName }) }}
                    </span>
                    <span v-else class="text-zinc-600 dark:text-zinc-400">{{ $t('room.turn.waiting') }}</span>
                </div>
                <GameRoomControls
                    :timer="timer"
                    :is-last-seconds="isLastSeconds"
                    shows-ranking
                    :can-pause="isOrganizer"
                    :is-paused="isPaused"
                    :can-freeze="canFreeze"
                    :is-frozen="isFrozen"
                    :can-end="isOrganizer"
                    @open-ranking="isRankingOpen = true"
                    @toggle-pause="togglePause"
                    @toggle-freeze="toggleFreeze"
                    @end="isConfirmingEnd = true"
                />
            </div>

            <!-- On a phone in landscape, the chat stands beside the canvas; in portrait, under it; on a wider screen, it
                 floats in the corner of the room. -->
            <div class="flex min-h-0 flex-1 flex-col gap-2 landscape:flex-row">
                <!-- While the player picks their word, the words take the whole room; while another player picks theirs, the
                     canvas makes way for the chat (kept mounted, so is the drawing received meanwhile). -->
                <section
                    class="flex flex-col gap-2 landscape:min-h-0 landscape:shrink"
                    :class="[
                        isChoosingWord ? 'min-h-0 flex-1 landscape:w-full' : isFitted ? 'min-h-0 min-w-0 flex-1' : 'shrink-0 phone-landscape:w-3/5',
                        { hidden: isWaitingForWord },
                    ]"
                >
                    <!-- The canvas makes way for the words to pick (kept mounted, so is the drawing received meanwhile). Fitted,
                         it takes the room its tools leave, keeping its proportions (size container: its width is
                         `--canvas-width`, which the veils over it take too). -->
                    <div
                        ref="canvasArea"
                        class="relative landscape:min-h-0 landscape:flex-1"
                        :class="[
                            isFitted && 'min-h-0 flex-1 [container-type:size]',
                            isFitted &&
                                (!isDrawer
                                    ? '[--canvas-width:min(calc(100cqw-20.75rem),calc(100cqh*4/3))]'
                                    : isToolsBelow
                                      ? '[--canvas-width:min(100cqw,calc((100cqh-var(--tools-row))*4/3))]'
                                      : '[--canvas-width:min(calc(100cqw-var(--tools-column)),calc(100cqh*4/3))]'),
                            { hidden: isChoosingWord },
                        ]"
                        :style="{ '--tools-row': `${toolsRowHeight}px`, '--tools-column': `${toolsColumns * TOOLS_CELL_PX + 4}px` }"
                    >
                        <GameRoomCanvas
                            ref="canvasRef"
                            :game-id="gameId"
                            :channel="channel"
                            :turn="turn"
                            :my-id="myId"
                            :is-paused="isPaused"
                            tools-target="#room-tools"
                            :fitted="isFitted"
                            :tools-below="isToolsBelow"
                            :tools-columns="toolsColumns"
                        >
                            <template #tools-end>
                                <button type="button" :class="secondaryButtonClass" class="w-full px-3 py-1.5! text-sm" @click="isChatOpen = true">
                                    <AppIcon name="chat" />
                                    {{ $t('room.chat.open') }}
                                    <span v-if="unseenLinesCount > 0" class="rounded-full bg-brand-600 px-1.5 text-xs text-white dark:bg-brand-500">{{ unseenLinesCount }}</span>
                                </button>
                            </template>
                        </GameRoomCanvas>
                        <!-- A guesser's chat on the right of a fitted canvas, in the room it leaves. -->
                        <div v-if="hasChatByCanvas" class="absolute top-0 right-0 bottom-0 left-[calc(var(--canvas-width)+0.75rem)] flex">
                            <GameRoomChat :lines="lines" :participants="participants" :my-id="myId" :field-label="chatFieldLabel" :send="room.say" />
                        </div>
                        <!-- A guesser reports the drawing being drawn. -->
                        <button
                            v-if="canReport"
                            type="button"
                            class="absolute top-2 right-2 z-20 flex size-8 items-center justify-center rounded-lg bg-white/80 text-zinc-500 shadow-xs hover:text-red-700 disabled:opacity-60 dark:bg-zinc-900/80 dark:text-zinc-400 dark:hover:text-red-400"
                            :class="[focusRingClass, { 'right-auto left-[calc(var(--canvas-width)-2.5rem)]': isFitted, 'text-red-700 dark:text-red-400': turn?.reported_by_me }]"
                            :disabled="turn?.reported_by_me"
                            @click="actionError = null; isConfirmingReport = true"
                        >
                            <AppIcon name="flag" />
                            <span class="sr-only">{{ turn?.reported_by_me ? $t('room.report.done') : $t('room.report.button') }}</span>
                        </button>
                        <!-- A reported drawing is hidden once its turn is cancelled. -->
                        <div
                            v-if="turn?.status === 'ended' && turn.end_reason === 'reported'"
                            :class="{ 'right-auto bottom-auto h-[calc(var(--canvas-width)*3/4)] w-(--canvas-width)': isFitted }"
                            class="absolute inset-0 flex items-center justify-center rounded-lg bg-zinc-100 p-4 text-center text-sm text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                        >
                            {{ $t('room.report.cancelled') }}
                        </div>
                        <!-- While the play is paused, the drawing and the words offered are hidden from everyone. -->
                        <div
                            v-if="isPaused"
                            :class="{ 'right-auto bottom-auto h-[calc(var(--canvas-width)*3/4)] w-(--canvas-width)': isFitted }"
                            class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-2 rounded-lg bg-zinc-100 p-4 text-center font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                            role="status"
                        >
                            <AppIcon name="pause" class="size-8!" />
                            {{ $t('room.pause.veil') }}
                        </div>
                    </div>
                    <div
                        v-if="isChoosingWord"
                        class="flex min-h-0 flex-1 justify-center overflow-y-auto rounded-lg border border-zinc-200 bg-white p-3 sm:p-6 dark:border-zinc-800 dark:bg-zinc-900"
                    >
                        <GameRoomWordChoice class="my-auto" :choices="play.choices ?? []" :seconds-left="secondsLeft" :disabled="isActing" @choose="(wordId) => act(() => room.choose(wordId))" />
                    </div>
                </section>

                <!-- The chat makes way for the words while the player picks theirs (kept mounted, so is what they typed); on a
                     phone in landscape, the tools of a drawer whose canvas does not fit come above it; on a wider screen, it
                     floats in the bottom right corner of the room, unless it takes the whole room while another player picks
                     their word; beside a fitted canvas, a guesser's stands on its right; the drawer reads it in a modal. -->
                <section
                    class="flex min-h-0 flex-1 flex-col gap-2"
                    :class="[
                        { hidden: isChoosingWord || isDrawer || hasChatByCanvas },
                        !isWaitingForWord && 'wide-landscape:absolute wide-landscape:right-4 wide-landscape:bottom-3 wide-landscape:z-30 wide-landscape:w-80',
                        hidesChatLines && 'portrait:absolute portrait:inset-x-0 portrait:bottom-0 portrait:z-30 portrait:flex-none',
                    ]"
                    @focusin="isTypingInChat = ($event.target as HTMLElement).tagName === 'INPUT' || isTypingInChat"
                    @focusout="onChatFocusOut"
                >
                    <div id="room-tools" class="empty:hidden" />
                    <GameRoomChat
                        :lines="lines"
                        :participants="participants"
                        :my-id="myId"
                        :field-label="chatFieldLabel"
                        :send="room.say"
                        :floats="!isWaitingForWord"
                        :hides-lines-in-portrait="hidesChatLines"
                    />
                </section>
            </div>

            <!-- The messages of the others, for the drawer, in the bottom right corner of the room. -->
            <GameRoomBubbles
                v-if="readsChatInModal && !isChatOpen"
                class="absolute right-2 bottom-2 z-30 flex sm:right-4 sm:bottom-3"
                :lines="lines"
                :participants="participants"
                :my-id="myId"
            />
            <!-- What is told about a guesser's own guesses (close, found), above the field of their chat; not on a wider
                 screen, where the whole chat stays in view. -->
            <GameRoomBubbles
                v-if="!isDrawer && !isWaitingForWord && !isWideLandscape"
                class="absolute right-2 bottom-16 z-40 flex sm:right-4 sm:bottom-17"
                :class="hidesChatLines && 'portrait:hidden'"
                :lines="lines"
                :participants="participants"
                :my-id="myId"
                own-guesses
            />
            <!-- While a guesser types in portrait, their chat reduced to its field: the messages of the others too. -->
            <GameRoomBubbles
                v-if="!isDrawer && hidesChatLines"
                class="absolute right-2 bottom-14 z-40 hidden portrait:flex sm:right-4"
                :lines="lines"
                :participants="participants"
                :my-id="myId"
            />
        </main>

        <ModalDialog v-model:open="isLobbyPlayersOpen" :title="lobbyPlayersTitle">
            <template #title-end>
                <button
                    type="button"
                    class="-m-1 shrink-0 rounded-lg p-1.5 text-zinc-500 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-zinc-100 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                    :aria-label="$t('common.close')"
                    :title="$t('common.close')"
                    @click="isLobbyPlayersOpen = false"
                >
                    <AppIcon name="close" />
                </button>
            </template>
            <GameRoomLobbyPlayers :players="lobbyPlayers" :my-id="myId" :is-organizer="isOrganizer" :my-votes="myVotes" @moderate="moderate" />
            <GameRoomSpectators class="mt-3" :spectators="spectators" :can-exclude="isOrganizer" @exclude="askSpectatorExclusion" />
        </ModalDialog>
        <ModalDialog v-model:open="isChatOpen" :title="$t('room.chat.title')" is-wide>
            <template #title-end>
                <button type="button" class="flex size-9 items-center justify-center rounded-lg text-zinc-500 hover:bg-zinc-100 dark:text-zinc-400 dark:hover:bg-zinc-800" :class="focusRingClass" @click="isChatOpen = false">
                    <AppIcon name="close" />
                    <span class="sr-only">{{ $t('common.close') }}</span>
                </button>
            </template>
            <!-- On phones, the chat reaches the edges and the bottom of the sheet, so that its field is a bar above the keyboard,
                 and never takes more than the visible part of the screen leaves under the title. -->
            <div
                class="flex h-[min(28rem,60dvh)] flex-col max-sm:-mx-5 max-sm:-mb-[max(1.25rem,env(safe-area-inset-bottom))] max-sm:h-[min(28rem,calc(var(--room-height,100dvh)-5rem))]"
            >
                <GameRoomChat :lines="lines" :participants="participants" :my-id="myId" :field-label="chatFieldLabel" :send="room.say" fills-sheet focuses-field />
            </div>
        </ModalDialog>

        <ModalDialog v-model:open="isRankingOpen" :title="$t('room.players.ranking')">
            <template #title-end>
                <button
                    type="button"
                    class="-m-1 shrink-0 rounded-lg p-1.5 text-zinc-500 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-zinc-100 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                    :aria-label="$t('common.close')"
                    :title="$t('common.close')"
                    @click="isRankingOpen = false"
                >
                    <AppIcon name="close" />
                </button>
            </template>
            <GameRoomRanking :participants="participants" :turn="turn" :my-id="myId" can-moderate :is-organizer="isOrganizer" :my-votes="myVotes" @moderate="moderate" />
            <GameRoomSpectators class="mt-3 border-t border-zinc-100 pt-3 dark:border-zinc-800" :spectators="spectators" :can-exclude="isOrganizer" @exclude="askSpectatorExclusion" />
        </ModalDialog>

        <ConfirmDialog
            v-model:open="isConfirmingModeration"
            :title="moderationTexts.title"
            :message="moderationTexts.message"
            :confirm-label="moderationTexts.confirm"
            :is-processing="isActing"
            :error="actionError"
            @confirm="confirmModeration"
        />

        <ConfirmDialog
            v-model:open="isConfirmingSpectatorExclusion"
            :title="$t('room.spectators.excludeTitle', { name: excludedSpectator?.name ?? '' })"
            :message="$t('room.spectators.excludeMessage', { name: excludedSpectator?.name ?? '' })"
            :confirm-label="$t('room.moderation.excludeConfirm')"
            :is-processing="isActing"
            :error="actionError"
            @confirm="confirmSpectatorExclusion"
        />

        <ConfirmDialog
            v-model:open="isConfirmingReport"
            :title="$t('room.report.title')"
            :message="$t('room.report.message')"
            :confirm-label="$t('room.report.confirm')"
            :is-processing="isActing"
            :error="actionError"
            @confirm="reportDrawing"
        />

        <ConfirmDialog
            v-model:open="isConfirmingEnd"
            :title="$t('room.end.title')"
            :message="$t('room.end.message')"
            :confirm-label="$t('room.end.button')"
            :is-processing="isActing"
            :error="actionError"
            @confirm="endPlay"
        />
    </div>
</template>
