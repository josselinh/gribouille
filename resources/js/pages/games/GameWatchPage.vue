<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { fetchGame } from '@/api/games';
import AppHeader from '@/components/AppHeader.vue';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomBubbles from '@/components/GameRoomBubbles.vue';
import GameRoomCanvas from '@/components/GameRoomCanvas.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import GameRoomImpostorPlay from '@/components/GameRoomImpostorPlay.vue';
import GameRoomLobbyPlayers from '@/components/GameRoomLobbyPlayers.vue';
import GameRoomRanking from '@/components/GameRoomRanking.vue';
import GameRoomReactionsBar from '@/components/GameRoomReactionsBar.vue';
import GameRoomReactionsOverlay from '@/components/GameRoomReactionsOverlay.vue';
import GameRoomSpectators from '@/components/GameRoomSpectators.vue';
import GameRoomTelephonePlay from '@/components/GameRoomTelephonePlay.vue';
import GameRoomTelephoneReveal from '@/components/GameRoomTelephoneReveal.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import { useCanvasDownload } from '@/composables/useCanvasDownload';
import { useFullscreen } from '@/composables/useFullscreen';
import { useGameRoom } from '@/composables/useGameRoom';
import { usePageTitle } from '@/composables/usePageTitle';
import { useRoomDevice } from '@/composables/useRoomDevice';
import { useToasts } from '@/composables/useToasts';
import { secondaryButtonClass } from '@/lib/buttons';
import { formatGameStart } from '@/lib/games';
import { unlockRoomSounds } from '@/lib/roomSounds';
import { useAuthStore } from '@/stores/auth';
import type { Game } from '@/types/models';

/**
 * The room of a game played on Gribouille, as a spectator watches it (on a TV, a computer or a phone; a player of the
 * room too, on another screen): the screen of a guesser who did not find the word, never the word before the end of its
 * turn, without reporting the drawing nor guessing (no bubbles about their guesses), a badge telling it. Its waiting
 * room shows the players and the spectators, and its chat is everyone's; during the play, the chat mixes the messages
 * of the players and the comments of the spectators, which only the spectators read but while the play is paused. The
 * ranking, with the spectators, opens in a dialog. At `/games/{id}/tv` (`readOnly`), the spectator only reads: no field
 * to comment. Once the play is over, the spectator goes to the page of the game,
 * which shows its ranking and gallery.
 */
const props = defineProps<{
    /** The address for a TV (`/games/{id}/tv`): the same screen, without the field to comment. */
    readOnly?: boolean;
}>();

const route = useRoute();
const router = useRouter();
const { t } = useI18n();
const { showToast } = useToasts();
const auth = useAuthStore();

const gameId = String(route.params.id);
const game = ref<Game | null>(null);
const room = useGameRoom(gameId, { watching: true, readOnly: props.readOnly });
const { play, mode, minPlayers, telephone, telephoneRound, impostorRound, turn, lines, onlyOrganizerDraws, isOrganizerConnected, hasConnectedDrawer, connectedCount, isPaused, secondsLeft, channel, connectionStatus, reactions, sendReaction } = room;
const isTelephone = computed(() => mode.value === 'telephone');
const isImpostor = computed(() => mode.value === 'impostor');
const { isFullscreen, isSupported: isFullscreenSupported, toggleFullscreen } = useFullscreen();
const canvasRef = ref<InstanceType<typeof GameRoomCanvas> | null>(null);
const { isDownloading, isBlank, download } = useCanvasDownload(canvasRef);
const canDownloadDrawing = computed(
    () => !isBlank.value && !isDownloading.value && turn.value !== null && turn.value.status !== 'choosing' && turn.value.end_reason !== 'reported',
);
useRoomDevice();

usePageTitle(() => game.value?.title);

fetchGame(gameId)
    .then((loaded) => (game.value = loaded))
    .catch(() => undefined);

const participants = computed(() => play.value?.participants ?? []);
const spectators = computed(() => play.value?.spectators ?? []);
const drawerName = computed(() => participants.value.find((participant) => participant.id === turn.value?.drawer_id)?.name ?? '');
const timer = computed(() => {
    if (secondsLeft.value === null) {
        return null;
    }

    return `${Math.floor(secondsLeft.value / 60)}:${String(secondsLeft.value % 60).padStart(2, '0')}`;
});
const waitingMessage = computed(() => {
    if (isPaused.value) {
        return null;
    }
    const isBetweenTurns = turn.value === null || (turn.value.status === 'ended' && secondsLeft.value === 0);
    if (!isBetweenTurns || (connectedCount.value >= 2 && hasConnectedDrawer.value)) {
        return null;
    }
    if (onlyOrganizerDraws.value && !isOrganizerConnected.value) {
        return t('room.turn.waitingForOrganizer');
    }

    return t('room.turn.waiting');
});
/** What the waiting room waits for: the organizer, the countdown to the launch, or a second player. */
const lobbyWait = computed(() => {
    switch (room.lobbyWaitsFor.value) {
        case 'organizer':
            return t('room.lobby.waitingForOrganizer');
        case 'start':
            return t('room.lobby.waitingToStart');
        case 'countdown':
            return t('room.lobby.countdown', { time: timer.value ?? '0:00' });
        default:
            return minPlayers.value > 2 ? t('room.lobby.waitingForPlayers', { min: minPlayers.value }) : t('room.lobby.waitingForPlayer');
    }
});
const isLastSeconds = computed(() => {
    if (isTelephone.value) {
        return telephoneRound.value?.status === 'playing' && (secondsLeft.value ?? 99) <= 10;
    }
    if (isImpostor.value) {
        return (impostorRound.value?.status === 'drawing' || impostorRound.value?.status === 'voting' || impostorRound.value?.status === 'guessing') && (secondsLeft.value ?? 99) <= 10;
    }

    return turn.value?.status === 'drawing' && (secondsLeft.value ?? 99) <= 10;
});
const canReact = computed(() => !props.readOnly && !isPaused.value && (isTelephone.value ? telephoneRound.value?.status === 'revealing' : isImpostor.value ? impostorRound.value?.status === 'revealing' : turn.value?.status === 'drawing' || turn.value?.status === 'ended'));
const lettersCount = computed(() => turn.value?.hint?.filter((character) => character === null || /[\p{L}\p{N}]/u.test(character)).length ?? 0);

/** The comments of the spectators reach everyone while the room waits, the play is paused, or Telephone/Impostor reveals. */
const isTalkingToEveryone = computed(() => play.value?.status === 'lobby' || isPaused.value || (isTelephone.value && telephoneRound.value?.status === 'revealing') || (isImpostor.value && impostorRound.value?.status === 'revealing'));
const chatFieldLabel = computed(() => (isTalkingToEveryone.value ? t('room.chat.toEveryone') : t('room.chat.toSpectators')));

/* The waiting room: the registered players, those connected first. */
const lobbyPlayers = computed(() => {
    const connected = new Set(participants.value.filter((participant) => participant.is_connected).map((participant) => participant.id));
    const players = game.value?.players ?? participants.value.map(({ id, name }) => ({ id, name }));

    return [...players]
        .sort((first, second) => Number(connected.has(second.id)) - Number(connected.has(first.id)))
        .map((player) => ({ ...player, isConnected: connected.has(player.id), participant: participants.value.find((participant) => participant.id === player.id) }));
});
const lobbyPlayersTitle = computed(() => t('room.lobby.players', { connected: connectedCount.value, registered: lobbyPlayers.value.length }));
const isLobbyPlayersOpen = ref(false);
const isRankingOpen = ref(false);

/** In landscape, the canvas fits the room beside the chat; on a wider screen (`wide-landscape`), the chat gets more width. */
const landscapeQuery = window.matchMedia('(orientation: landscape)');
const isLandscape = ref(landscapeQuery.matches);
const onLandscapeChange = (event: MediaQueryListEvent): void => {
    isLandscape.value = event.matches;
};
landscapeQuery.addEventListener('change', onLandscapeChange);

const wideLandscapeQuery = window.matchMedia('(orientation: landscape) and (min-height: 501px)');
const isWideLandscape = ref(wideLandscapeQuery.matches);
const onWideLandscapeChange = (event: MediaQueryListEvent): void => {
    isWideLandscape.value = event.matches;
};
wideLandscapeQuery.addEventListener('change', onWideLandscapeChange);
onUnmounted(() => {
    landscapeQuery.removeEventListener('change', onLandscapeChange);
    wideLandscapeQuery.removeEventListener('change', onWideLandscapeChange);
});

const isFitted = computed(() => isLandscape.value);

/** While the drawer picks their word, the canvas makes way for the whole chat. */
const isWaitingForWord = computed(() => turn.value?.status === 'choosing');
/** The canvas makes way for the whole chat: while the drawer picks their word, or while the play is paused. */
const showsFullChat = computed(() => isWaitingForWord.value || isPaused.value);
/** On a fitted canvas, the chat stands in a column on its right (20 rem at least), taking the room it leaves. */
const hasChatByCanvas = computed(() => isFitted.value && !showsFullChat.value);
/**
 * On a phone in portrait, while the spectator types in the field of the chat, its lines make way for the on-screen
 * keyboard: the canvas keeps its size, and the field stands at the bottom of the room, over it if need be.
 */
const isTypingInChat = ref(false);
function onChatFocusOut(event: FocusEvent): void {
    const section = event.currentTarget as HTMLElement;
    if (!(event.relatedTarget instanceof Node && section.contains(event.relatedTarget))) {
        isTypingInChat.value = false;
    }
}
const hidesChatLines = computed(() => isTypingInChat.value && !showsFullChat.value);

/* Once the play is over, the room closes: the spectator goes to the page of the game. */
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
        <AppHeader v-if="!isFullscreen" class="shrink-0" />
        <h1 class="sr-only">{{ game?.title ?? $t('room.title') }} — {{ $t('room.watch.badge') }}</h1>

        <p v-if="connectionStatus === 'reconnecting' || connectionStatus === 'disconnected'" class="shrink-0 bg-amber-100 px-3 py-1 text-center text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200" role="status">
            {{ $t('room.reconnecting') }}
        </p>

        <!-- Loading, or a room the user cannot watch. -->
        <div v-if="room.loadStatus.value !== 'loaded' || play === null" class="flex flex-1 flex-col items-center justify-center gap-4 p-6 text-center">
            <p v-if="room.loadStatus.value === 'loading'" class="text-zinc-500 dark:text-zinc-400">{{ $t('room.loading') }}</p>
            <template v-else>
                <p>{{ $t(`room.watch.unavailable.${room.loadStatus.value}`) }}</p>
                <RouterLink :to="{ name: 'games.show', params: { id: gameId } }" :class="secondaryButtonClass">{{ $t('room.backToGame') }}</RouterLink>
            </template>
        </div>

        <!-- The waiting room, whose chat is everyone's. -->
        <main v-else-if="play.status === 'lobby'" class="mx-auto flex min-h-0 w-full max-w-5xl flex-1 flex-col gap-3 overflow-y-auto p-3 landscape:flex-row sm:px-4">
            <section class="flex flex-col gap-3 landscape:w-1/2">
                <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="-mt-1 -mr-2 flex items-center justify-between gap-2">
                        <h2 class="flex items-center gap-2 text-lg font-semibold">
                            {{ $t('room.lobby.title') }}
                            <span class="inline-flex items-center gap-1 rounded-md border border-zinc-300 px-1.5 py-0.5 text-xs font-medium text-zinc-600 dark:border-zinc-700 dark:text-zinc-300">
                                <AppIcon name="eye" />
                                {{ $t('room.watch.badge') }}
                            </span>
                        </h2>
                        <GameRoomControls
                            :players-label="lobbyPlayersTitle"
                            :shows-fullscreen="isFullscreenSupported"
                            :is-fullscreen="isFullscreen"
                            @open-players="isLobbyPlayersOpen = true"
                            @toggle-fullscreen="toggleFullscreen"
                        />
                    </div>
                    <p v-if="game" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                        {{ $t('room.lobby.scheduled', { date: formatGameStart(game.scheduled_at) }) }}
                    </p>
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                        <template v-if="isTelephone">
                            {{ $t('room.lobby.settingsTelephone', { draw: play.settings.turn_seconds, describe: play.settings.description_seconds }) }}
                        </template>
                        <template v-else-if="isImpostor">
                            {{ $t('room.lobby.settingsImpostor', { seconds: play.settings.turn_seconds, laps: play.settings.impostor_laps }) }}
                        </template>
                        <template v-else>
                            {{ $t(play.settings.word_choices === 0 ? 'room.lobby.settingsRandomWord' : 'room.lobby.settings', { seconds: play.settings.turn_seconds, choices: play.settings.word_choices, letters: play.settings.revealed_letters }) }}
                            <template v-if="onlyOrganizerDraws"> · {{ $t('room.lobby.settingsOnlyOrganizerDraws') }}</template>
                        </template>
                    </p>
                    <p class="mt-2 text-sm font-medium tabular-nums">{{ lobbyWait }}</p>
                </div>
                <div class="hidden rounded-lg border border-zinc-200 bg-white p-4 sm:block dark:border-zinc-800 dark:bg-zinc-900">
                    <h2 class="font-semibold">{{ lobbyPlayersTitle }}</h2>
                    <GameRoomLobbyPlayers class="mt-2" :players="lobbyPlayers" my-id="" :is-organizer="false" :my-votes="[]" read-only />
                    <GameRoomSpectators class="mt-3" :spectators="spectators" />
                </div>
            </section>
            <section class="flex min-h-64 flex-1 flex-col landscape:w-1/2">
                <GameRoomChat :lines="lines" :participants="participants" my-id="" :field-label="chatFieldLabel" :send="room.say" :read-only="readOnly" />
            </section>
        </main>

        <!-- Impostor play, watched as a spectator. -->
        <main v-else-if="isImpostor" class="relative mx-auto flex min-h-0 w-full max-w-5xl flex-1 flex-col gap-2 overflow-y-auto px-2 pt-1 pb-2 sm:px-4 sm:pb-3">
            <div class="flex min-h-9 shrink-0 items-center gap-2">
                <span class="inline-flex shrink-0 items-center gap-1 rounded-md border border-zinc-300 px-1.5 py-0.5 text-xs font-medium text-zinc-600 dark:border-zinc-700 dark:text-zinc-300">
                    <AppIcon name="eye" />
                    <span class="sr-only sm:not-sr-only">{{ $t('room.watch.badge') }}</span>
                </span>
                <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3" aria-live="polite">
                    <span v-if="isPaused" class="font-medium text-amber-700 dark:text-amber-400">{{ $t('room.pause.veil') }}</span>
                    <template v-else-if="impostorRound">
                        <span class="font-medium">{{ $t('room.telephone.round', { n: impostorRound.number }) }}</span>
                        <span class="text-sm text-zinc-600 dark:text-zinc-400">
                            {{ $t(`room.impostor.phases.${impostorRound.status}`) }}
                        </span>
                    </template>
                </div>
                <GameRoomControls
                    :timer="impostorRound && impostorRound.status !== 'revealing' ? timer : null"
                    :is-last-seconds="isLastSeconds"
                    :is-paused="isPaused"
                    shows-ranking
                    :shows-fullscreen="isFullscreenSupported"
                    :is-fullscreen="isFullscreen"
                    @open-ranking="isRankingOpen = true"
                    @toggle-fullscreen="toggleFullscreen"
                />
            </div>

            <div class="flex min-h-0 flex-1 flex-col gap-2 landscape:flex-row">
                <div class="flex min-h-0 min-w-0 flex-1 flex-col">
                    <GameRoomImpostorPlay
                        v-if="impostorRound"
                        :game-id="gameId"
                        :round="impostorRound"
                        :my-role="null"
                        :my-vote="null"
                        my-id=""
                        :participants="participants"
                        :channel="channel"
                        :is-organizer="false"
                        :connected-count="connectedCount"
                        :is-paused="isPaused"
                        :read-only="readOnly"
                        :reactions="reactions"
                        :send-reaction="sendReaction"
                        :submit-stroke="room.drawImpostorStroke"
                        :vote="room.castImpostorVote"
                        :submit-guess="room.guessImpostorWord"
                        :next-round="room.nextImpostorRound"
                        :report-round="room.reportImpostor"
                        :request-end="() => undefined"
                    />
                </div>
                <section class="flex min-h-44 shrink-0 flex-col landscape:w-72 sm:landscape:w-80">
                    <GameRoomChat :lines="lines" :participants="participants" my-id="" :field-label="chatFieldLabel" :send="room.say" :read-only="readOnly" />
                </section>
            </div>
        </main>

        <!-- Telephone play, watched as a spectator. -->
        <main v-else-if="isTelephone" class="relative mx-auto flex min-h-0 w-full max-w-5xl flex-1 flex-col gap-2 overflow-y-auto px-2 pt-1 pb-2 sm:px-4 sm:pb-3">
            <div class="flex min-h-9 shrink-0 items-center gap-2">
                <span class="inline-flex shrink-0 items-center gap-1 rounded-md border border-zinc-300 px-1.5 py-0.5 text-xs font-medium text-zinc-600 dark:border-zinc-700 dark:text-zinc-300">
                    <AppIcon name="eye" />
                    <span class="sr-only sm:not-sr-only">{{ $t('room.watch.badge') }}</span>
                </span>
                <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3" aria-live="polite">
                    <span v-if="isPaused" class="font-medium text-amber-700 dark:text-amber-400">{{ $t('room.pause.veil') }}</span>
                    <template v-else-if="telephoneRound?.status === 'playing'">
                        <span class="font-medium">{{ $t('room.telephone.round', { n: telephoneRound.number }) }}</span>
                        <span class="text-sm text-zinc-600 dark:text-zinc-400">
                            {{ $t('room.telephone.step', { current: telephoneRound.current_step, total: telephoneRound.total_steps }) }}
                        </span>
                    </template>
                    <span v-else-if="telephoneRound?.status === 'revealing'" class="font-medium text-brand-700 dark:text-brand-300">
                        {{ $t('room.telephone.revealTitle') }}
                    </span>
                </div>
                <GameRoomControls
                    :timer="telephoneRound?.status === 'playing' ? timer : null"
                    :is-last-seconds="isLastSeconds"
                    :is-paused="isPaused"
                    shows-ranking
                    :shows-fullscreen="isFullscreenSupported"
                    :is-fullscreen="isFullscreen"
                    @open-ranking="isRankingOpen = true"
                    @toggle-fullscreen="toggleFullscreen"
                />
            </div>

            <div class="flex min-h-0 flex-1 flex-col gap-2 landscape:flex-row">
                <div class="flex min-h-0 min-w-0 flex-1 flex-col">
                    <GameRoomTelephonePlay
                        v-if="telephoneRound?.status === 'playing'"
                        :game-id="gameId"
                        :round="telephoneRound"
                        :my-step="null"
                        :seconds-left="secondsLeft"
                        :is-paused="isPaused"
                        :submit-step="room.submitStep"
                        :unready-step="room.unreadyStep"
                        :report-step="room.reportStep"
                    />
                    <GameRoomTelephoneReveal
                        v-else-if="telephoneRound?.status === 'revealing'"
                        :game-id="gameId"
                        :round="telephoneRound"
                        :chains="telephone?.chains ?? []"
                        :participants="participants"
                        my-id=""
                        :is-organizer="false"
                        :connected-count="connectedCount"
                        :read-only="readOnly"
                        :reactions="reactions"
                        :send-reaction="sendReaction"
                        :advance-reveal="room.advanceReveal"
                        :jump-reveal="room.jumpReveal"
                        :next-round="room.nextRound"
                        :report-step="room.reportStep"
                        :request-end="() => undefined"
                    />
                </div>
                <section class="flex min-h-48 shrink-0 flex-col landscape:w-72 sm:landscape:w-80">
                    <GameRoomChat :lines="lines" :participants="participants" my-id="" :field-label="chatFieldLabel" :send="room.say" :read-only="readOnly" />
                </section>
            </div>
        </main>

        <!-- The play, as a guesser sees it: the line of the turn, then the canvas and the chat. -->
        <main v-else class="relative mx-auto flex min-h-0 w-full max-w-5xl flex-1 flex-col gap-1 overflow-y-auto px-2 pt-1 pb-2 sm:px-4 sm:pb-3">
            <!-- What the turn is about, never its word before the end, on the whole width of the room. -->
            <div class="flex min-h-9 shrink-0 items-center gap-2">
                <span class="inline-flex shrink-0 items-center gap-1 rounded-md border border-zinc-300 px-1.5 py-0.5 text-xs font-medium text-zinc-600 dark:border-zinc-700 dark:text-zinc-300">
                    <AppIcon name="eye" />
                    <span class="sr-only sm:not-sr-only">{{ $t('room.watch.badge') }}</span>
                </span>
                <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3" aria-live="polite">
                    <span v-if="isPaused" class="font-medium text-amber-700 dark:text-amber-400">{{ $t('room.pause.veil') }}</span>
                    <span v-else-if="waitingMessage" class="text-zinc-600 dark:text-zinc-400">{{ waitingMessage }}</span>
                    <span v-else-if="turn?.status === 'choosing'" class="text-zinc-600 dark:text-zinc-400">{{ $t('room.turn.choosing', { name: drawerName }) }}</span>
                    <template v-else-if="turn?.status === 'drawing'">
                        <span class="font-mono text-xl font-semibold tracking-[0.3em]" :aria-label="$t('room.turn.letters', lettersCount)">
                            <span v-for="(character, index) in turn.hint ?? []" :key="index">{{ character ?? '_' }}</span>
                        </span>
                        <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $t('room.turn.letters', lettersCount) }}</span>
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
                    :is-paused="isPaused"
                    shows-ranking
                    :shows-download="!readOnly"
                    :can-download="canDownloadDrawing"
                    :shows-fullscreen="isFullscreenSupported"
                    :is-fullscreen="isFullscreen"
                    @open-ranking="isRankingOpen = true"
                    @download="download"
                    @toggle-fullscreen="toggleFullscreen"
                />
            </div>

            <!-- On a phone in landscape, the chat stands beside the canvas; in portrait, under it; on a wider screen, on its
                 right. -->
            <div class="flex min-h-0 flex-1 flex-col gap-2 landscape:flex-row">
                <!-- While the drawer picks their word or the play is paused, the canvas makes way for the chat (kept mounted, so
                     is the drawing received meanwhile). -->
                <section
                    class="flex flex-col gap-2 landscape:min-h-0 landscape:shrink"
                    :class="[isFitted ? 'min-h-0 min-w-0 flex-1' : 'shrink-0 phone-landscape:w-3/5', { hidden: showsFullChat }]"
                >
                    <!-- Fitted, the canvas takes the room the chat leaves, keeping its proportions (size container: its width
                         is `--canvas-width`, which the veils over it take too). -->
                    <div
                        class="relative landscape:min-h-0 landscape:flex-1"
                        :class="[
                            isFitted && 'min-h-0 flex-1 [container-type:size]',
                            isFitted &&
                                (isWideLandscape
                                    ? '[--canvas-width:min(calc(100cqw-20.75rem),calc(100cqh*4/3))]'
                                    : '[--canvas-width:min(calc(100cqw-14.5rem),calc(100cqh*4/3))]'),
                        ]"
                    >
                        <GameRoomCanvas ref="canvasRef" :game-id="gameId" :channel="channel" :turn="turn" my-id="" :is-paused="isPaused" :fitted="isFitted">
                            <template #canvas-overlay>
                                <GameRoomReactionsOverlay :reactions="reactions" />
                                <!-- A reported drawing is hidden once its turn is cancelled. -->
                                <div
                                    v-if="turn?.status === 'ended' && turn.end_reason === 'reported'"
                                    class="absolute inset-0 flex items-center justify-center rounded-lg bg-zinc-100 p-4 text-center text-sm text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                                >
                                    {{ $t('room.report.cancelled') }}
                                </div>
                            </template>
                        </GameRoomCanvas>
                        <!-- The chat on the right of a fitted canvas, in the room it leaves. -->
                        <div
                            v-if="hasChatByCanvas"
                            class="absolute top-0 right-0 bottom-0 flex"
                            :class="isWideLandscape ? 'left-[calc(var(--canvas-width)+0.75rem)]' : 'left-[calc(var(--canvas-width)+0.5rem)]'"
                        >
                            <GameRoomChat :lines="lines" :participants="participants" my-id="" :field-label="chatFieldLabel" :send="room.say" :read-only="readOnly">
                                <template v-if="canReact" #above-field>
                                    <GameRoomReactionsBar @react="sendReaction" />
                                </template>
                            </GameRoomChat>
                        </div>
                    </div>
                </section>

                <!-- The chat under the canvas (beside it on a phone in landscape), or taking the whole room while the drawer
                     picks their word; on a wider screen, it floats in the bottom right corner of the room otherwise. -->
                <section
                    class="flex min-h-0 flex-1 flex-col gap-2"
                    :class="[
                        { hidden: hasChatByCanvas },
                        !showsFullChat && 'wide-landscape:absolute wide-landscape:right-4 wide-landscape:bottom-3 wide-landscape:z-30 wide-landscape:w-80',
                        hidesChatLines && 'portrait:absolute portrait:inset-x-0 portrait:bottom-0 portrait:z-30 portrait:flex-none',
                    ]"
                    @focusin="isTypingInChat = ($event.target as HTMLElement).tagName === 'INPUT' || isTypingInChat"
                    @focusout="onChatFocusOut"
                >
                    <GameRoomChat
                        :lines="lines"
                        :participants="participants"
                        my-id=""
                        :field-label="chatFieldLabel"
                        :send="room.say" :read-only="readOnly"
                        :floats="!showsFullChat"
                        :hides-lines-in-portrait="hidesChatLines"
                    >
                        <template v-if="canReact" #above-field>
                            <GameRoomReactionsBar @react="sendReaction" />
                        </template>
                    </GameRoomChat>
                </section>
            </div>

            <!-- While the spectator types in portrait, their chat reduced to its field: the messages of the others. -->
            <GameRoomBubbles
                v-if="hidesChatLines"
                class="absolute right-2 bottom-14 z-40 hidden portrait:flex sm:right-4"
                :lines="lines"
                :participants="participants"
                :my-id="auth.user?.id ?? ''"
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
            <GameRoomLobbyPlayers :players="lobbyPlayers" my-id="" :is-organizer="false" :my-votes="[]" read-only />
            <GameRoomSpectators class="mt-3" :spectators="spectators" />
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
            <GameRoomRanking :participants="participants" :turn="turn" my-id="" :only-organizer-draws="onlyOrganizerDraws" />
            <GameRoomSpectators class="mt-3 border-t border-zinc-100 pt-3 dark:border-zinc-800" :spectators="spectators" />
        </ModalDialog>
    </div>
</template>
