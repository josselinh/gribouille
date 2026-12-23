<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { impostorRoundDrawingUrl, uploadImpostorDrawing } from '@/api/gamePlays';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import GameRoomImpostorCanvas from '@/components/GameRoomImpostorCanvas.vue';
import GameRoomRanking from '@/components/GameRoomRanking.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import type { RoomChannel, RoomLine } from '@/composables/useGameRoom';
import { useToasts } from '@/composables/useToasts';
import { focusRingClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { GAME_IMPOSTOR_MIN_CAPACITY, IMPOSTOR_GUESS_MAX_LENGTH } from '@/lib/games';
import type { GameImpostorRound, GamePlayParticipant, GamePlaySpectator } from '@/types/models';

/**
 * Mobile-first Impostor room screen (no site header, close button top-right):
 * - Pause: exact same full-screen centered chat as Guess & Draw and Telephone.
 * - Reveal (organizer): `New round` in the top bar (no duplicate End button at bottom).
 * - Canvas always fully visible and top-aligned; chat collapses to input bar when focused.
 */
const props = defineProps<{
    gameId: string;
    round: GameImpostorRound | null;
    myRole: 'impostor' | 'artist' | null;
    myVote: string | null;
    myId: string;
    myVotes: string[];
    participants: GamePlayParticipant[];
    spectators: GamePlaySpectator[];
    lines: RoomLine[];
    channel: RoomChannel | null;
    isOrganizer: boolean;
    connectedCount: number;
    isPaused: boolean;
    secondsLeft: number | null;
    watching?: boolean;
    readOnly?: boolean;
    send: (text: string) => Promise<unknown>;
    submitStroke: (points: number[], size: number) => Promise<void>;
    vote: (accusedId: string) => Promise<void>;
    submitGuess: (guess: string) => Promise<void>;
    nextRound: () => Promise<void>;
    reportRound: (roundId: string, drawing?: Blob | null) => Promise<void>;
}>();

const emit = defineEmits<{
    togglePause: [];
    requestEnd: [];
    moderate: [participant: GamePlayParticipant];
    excludeSpectator: [spectator: GamePlaySpectator];
    leave: [];
}>();

const { t } = useI18n();
const { showToast } = useToasts();
const canvasRef = ref<InstanceType<typeof GameRoomImpostorCanvas> | null>(null);
const highlightedAuthorId = ref<string | null>(null);
const guessInput = ref('');
const isBusy = ref(false);
const isRankingOpen = ref(false);
const isChatOpen = ref(false);
const isGuessTyping = ref(false);
const focusChatInput = ref(false);
const modalChatRef = ref<InstanceType<typeof GameRoomChat> | null>(null);
const uploadedRoundId = ref<string | null>(null);
let ignoreFocusUntil = 0;

const isPortrait = ref(false);
function updateIsPortrait(): void {
    const orientationType = window.screen.orientation?.type;
    isPortrait.value = orientationType ? orientationType.startsWith('portrait') : window.innerHeight >= window.innerWidth;
}
onMounted(() => {
    updateIsPortrait();
    window.screen.orientation?.addEventListener('change', updateIsPortrait);
    window.addEventListener('resize', updateIsPortrait);
});
onUnmounted(() => {
    window.screen.orientation?.removeEventListener('change', updateIsPortrait);
    window.removeEventListener('resize', updateIsPortrait);
});

const isChatReadOnly = computed(() => Boolean(props.readOnly || props.watching));

function openChat(withInputFocus: boolean): void {
    if (isChatReadOnly.value || isChatOpen.value || Date.now() < ignoreFocusUntil) {
        return;
    }
    if (withInputFocus && document.activeElement instanceof HTMLElement) {
        document.activeElement.blur();
    }
    focusChatInput.value = withInputFocus;
    isChatOpen.value = true;
    if (withInputFocus) {
        void nextTick().then(() => {
            if (isChatOpen.value && focusChatInput.value) {
                modalChatRef.value?.focusInput();
                window.setTimeout(() => {
                    if (isChatOpen.value && focusChatInput.value) {
                        modalChatRef.value?.focusInput();
                    }
                }, 50);
            }
        });
    }
}

function closeChat(): void {
    ignoreFocusUntil = Date.now() + 250;
    isChatOpen.value = false;
    focusChatInput.value = false;
}

const timer = computed(() => {
    if (props.secondsLeft === null || !props.round || props.round.status === 'revealing') {
        return null;
    }

    return `${Math.floor(props.secondsLeft / 60)}:${String(props.secondsLeft % 60).padStart(2, '0')}`;
});
const isLastSeconds = computed(
    () =>
        Boolean(
            props.round &&
                (props.round.status === 'drawing' || props.round.status === 'voting' || props.round.status === 'guessing') &&
                (props.secondsLeft ?? 99) <= 10,
        ),
);
const myColor = computed(() => props.round?.players.find((entry) => entry.user_id === props.myId)?.color ?? '#000000');
const canDraw = computed(
    () => !props.isPaused && props.round?.status === 'drawing' && props.round.current_drawer_id === props.myId && props.myId !== '',
);
const canVote = computed(() => !props.isPaused && props.round?.status === 'voting' && props.myRole !== null);
const canGuess = computed(() => !props.isPaused && props.round?.status === 'guessing' && props.myRole === 'impostor');
const chatFieldLabel = computed(() => (props.watching ? t('room.chat.toEveryone') : t('room.chat.message')));

function participantName(userId: string | null): string {
    return userId ? (props.participants.find((p) => p.id === userId)?.name ?? '') : '';
}

function votesFor(userId: string): number {
    return props.round?.votes.filter((entry) => entry.accused_id === userId).length ?? 0;
}

function toggleHighlight(userId: string): void {
    highlightedAuthorId.value = highlightedAuthorId.value === userId ? null : userId;
}

watch(
    () => props.round?.id,
    () => {
        highlightedAuthorId.value = null;
        guessInput.value = '';
        uploadedRoundId.value = null;
    },
);

watch(
    () => [props.round?.id, props.round?.status, props.round?.has_drawing] as const,
    async ([roundId, status, hasDrawing]) => {
        if (!roundId || status === 'drawing' || hasDrawing || props.myRole === null || uploadedRoundId.value === roundId) {
            return;
        }
        uploadedRoundId.value = roundId;
        try {
            await nextTick();
            const blob = await canvasRef.value?.snapshot();
            if (blob) {
                await uploadImpostorDrawing(props.gameId, roundId, blob);
            }
        } catch {
            // Another client may upload concurrently.
        }
    },
    { immediate: true, flush: 'post' },
);

async function run(action: () => Promise<void>): Promise<void> {
    if (isBusy.value) {
        return;
    }
    isBusy.value = true;
    try {
        await action();
    } catch {
        showToast(t('common.unexpectedError'), 'error');
    } finally {
        isBusy.value = false;
    }
}

async function handleReport(): Promise<void> {
    if (!props.round) {
        return;
    }
    await run(async () => {
        const blob = await canvasRef.value?.snapshot();
        await props.reportRound(props.round!.id, blob ?? null);
        showToast(t('room.telephone.reported'), 'info');
    });
}
</script>

<template>
    <main class="relative flex min-h-0 w-full flex-1 flex-col gap-1.5 overflow-hidden px-2 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))] sm:px-4 sm:pt-2 sm:pb-3">
        <!-- Compact top bar -->
        <div class="flex min-h-9 shrink-0 items-center justify-between gap-2">
            <div class="flex min-w-0 flex-1 items-center gap-2" aria-live="polite">
                <span
                    v-if="watching"
                    class="inline-flex shrink-0 items-center gap-1 rounded-md border border-zinc-300 px-1.5 py-0.5 text-[11px] font-medium text-zinc-600 dark:border-zinc-700 dark:text-zinc-300"
                >
                    <AppIcon name="eye" class="size-3.5!" />
                    <span class="sr-only sm:not-sr-only">{{ $t('room.watch.badge') }}</span>
                </span>
                <span v-if="isPaused" class="truncate text-sm font-medium text-amber-700 dark:text-amber-400">{{ $t('room.pause.veil') }}</span>
                <button
                    v-else-if="isOrganizer && round?.status === 'revealing'"
                    type="button"
                    :class="[primaryButtonClass, 'h-9 shrink-0 px-3! py-0! text-xs! sm:text-sm!']"
                    :disabled="isBusy || connectedCount < GAME_IMPOSTOR_MIN_CAPACITY"
                    @click="run(nextRound)"
                >
                    <AppIcon name="play" class="size-4!" />
                    <span>{{ $t('room.telephone.newRound') }}</span>
                </button>
                <template v-else-if="round">
                    <span class="shrink-0 text-sm font-semibold">{{ $t('room.telephone.round', { n: round.number }) }}</span>
                    <span class="truncate text-xs text-zinc-500 sm:text-sm dark:text-zinc-400">
                        {{ $t(`room.impostor.phases.${round.status}`) }}
                    </span>
                </template>
            </div>

            <div class="flex shrink-0 items-center gap-1">
                <GameRoomControls
                    :timer="timer"
                    :is-last-seconds="isLastSeconds"
                    shows-ranking
                    :can-pause="isOrganizer"
                    :is-paused="isPaused"
                    :can-end="isOrganizer"
                    @open-ranking="isRankingOpen = true"
                    @toggle-pause="emit('togglePause')"
                    @end="emit('requestEnd')"
                />
                <button
                    type="button"
                    class="flex size-9 shrink-0 items-center justify-center rounded-lg text-zinc-600 transition-colors hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                    :class="focusRingClass"
                    :aria-label="$t('room.backToGame')"
                    :title="$t('room.backToGame')"
                    @click="emit('leave')"
                >
                    <AppIcon name="close" />
                </button>
            </div>
        </div>

        <!-- Pause: full-height chat + players sidebar on right (sm:landscape) -->
        <div v-if="isPaused" class="flex min-h-0 w-full flex-1 gap-2">
            <GameRoomChat
                :lines="lines"
                :participants="participants"
                :my-id="myId"
                :field-label="chatFieldLabel"
                :send="send"
                :read-only="isChatReadOnly"
            />
            <aside class="hidden w-80 shrink-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white sm:landscape:flex xl:w-[28rem] dark:border-zinc-800 dark:bg-zinc-900">
                <div class="shrink-0 border-b border-zinc-100 px-3 py-2.5 dark:border-zinc-800">
                    <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $t('room.players.ranking') }}</h2>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto px-3 py-2">
                    <GameRoomRanking
                        :participants="participants"
                        :turn="null"
                        :my-id="myId"
                        :only-organizer-draws="false"
                        :can-moderate="!watching"
                        :is-organizer="isOrganizer"
                        :my-votes="myVotes"
                        @moderate="(p) => emit('moderate', p)"
                    />
                </div>
            </aside>
        </div>

        <!-- Active round -->
        <div v-else-if="round" class="flex min-h-0 flex-1 flex-col gap-2 sm:landscape:flex-row">
            <div
                class="flex min-h-0 min-w-0 flex-col gap-1.5 overflow-hidden"
                :class="isGuessTyping && isPortrait ? 'flex-1' : 'portrait:shrink-0 landscape:flex-1'"
            >
                <!-- Role / outcome strip -->
                <div class="flex shrink-0 items-center justify-between gap-2 rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2 gap-y-0 text-xs sm:text-sm">
                        <template v-if="round.status === 'revealing'">
                            <span class="font-semibold text-brand-700 dark:text-brand-300">
                                {{ round.outcome ? $t(`room.impostor.outcomes.${round.outcome}`) : $t('room.impostor.revealTitle') }}
                            </span>
                            <span class="text-zinc-600 dark:text-zinc-400">
                                {{ $t('room.impostor.revealDetails', { word: round.word ?? '', name: participantName(round.impostor_id) }) }}
                            </span>
                        </template>
                        <span v-else-if="myRole === 'impostor'" class="font-semibold text-rose-700 dark:text-rose-400">
                            {{ $t('room.impostor.youAreImpostor') }}
                        </span>
                        <span v-else-if="myRole === 'artist'" class="font-semibold">
                            {{ $t('room.impostor.secretWord', { word: round.word ?? '' }) }}
                        </span>
                        <span v-else class="font-medium text-zinc-600 dark:text-zinc-400">
                            {{ $t('room.impostor.watchingRound', { n: round.number }) }}
                        </span>
                        <span v-if="round.word_group_name" class="min-w-0 truncate text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $t('room.turn.category', { name: round.word_group_name }) }}
                        </span>
                    </div>
                    <span v-if="round.status === 'drawing'" class="shrink-0 rounded bg-zinc-100 px-1.5 py-0.5 text-[11px] font-medium text-zinc-600 tabular-nums dark:bg-zinc-800 dark:text-zinc-300">
                        {{ $t('room.impostor.lap', { current: round.current_lap, total: round.total_laps }) }}
                    </span>
                    <span v-else-if="round.status === 'voting'" class="shrink-0 rounded bg-zinc-100 px-1.5 py-0.5 text-[11px] font-medium text-zinc-600 tabular-nums dark:bg-zinc-800 dark:text-zinc-300">
                        {{ $t('room.impostor.votesProgress', { voted: round.votes_count, total: round.players.length }) }}
                    </span>
                </div>

                <!-- Clear turn instruction banner during drawing -->
                <div
                    v-if="round.status === 'drawing'"
                    class="flex shrink-0 items-center justify-start gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold sm:text-sm"
                    :class="
                        canDraw
                            ? 'bg-brand-600 text-white dark:bg-brand-500'
                            : 'border border-brand-200 bg-brand-50/70 text-brand-800 dark:border-brand-900 dark:bg-brand-950/40 dark:text-brand-200'
                    "
                    role="status"
                    aria-live="polite"
                >
                    <AppIcon name="brush" class="size-4! shrink-0" />
                    <span class="truncate">
                        {{
                            canDraw
                                ? $t('room.impostor.yourTurnDraw')
                                : $t('room.impostor.playerTurnDraw', { name: participantName(round.current_drawer_id) })
                        }}
                    </span>
                </div>

                <!-- Scrollable horizontal player color strip -->
                <div class="flex shrink-0 gap-1.5 overflow-x-auto p-0.5">
                    <button
                        v-for="entry in round.players"
                        :key="entry.user_id"
                        type="button"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs font-medium transition-colors"
                        :class="[
                            focusRingClass,
                            highlightedAuthorId === entry.user_id
                                ? 'border-zinc-900 bg-zinc-900 text-white dark:border-zinc-100 dark:bg-zinc-100 dark:text-zinc-900'
                                : round.status === 'drawing' && round.current_drawer_id === entry.user_id
                                  ? 'border-brand-500 bg-brand-50 font-semibold text-brand-800 ring-2 ring-brand-500/30 dark:border-brand-400 dark:bg-brand-950/60 dark:text-brand-200'
                                  : 'border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800',
                        ]"
                        @click="toggleHighlight(entry.user_id)"
                    >
                        <span class="size-2.5 shrink-0 rounded-full border border-black/15" :style="{ backgroundColor: entry.color }" />
                        <AppIcon
                            v-if="round.status === 'drawing' && round.current_drawer_id === entry.user_id"
                            name="brush"
                            class="size-3.5! shrink-0 text-brand-600 dark:text-brand-300"
                        />
                        <span class="max-w-24 truncate">{{ participantName(entry.user_id) }}</span>
                        <AppIcon v-if="round.status === 'voting' && round.voted_user_ids.includes(entry.user_id)" name="check" class="size-3.5! text-emerald-600 dark:text-emerald-400" />
                        <span v-else-if="round.status === 'revealing' && entry.user_id === round.impostor_id" class="text-[10px] font-semibold text-rose-600 dark:text-rose-400">
                            ({{ $t('room.impostor.impostorBadge') }})
                        </span>
                        <span v-if="round.status === 'revealing' && votesFor(entry.user_id) > 0" class="rounded-full bg-zinc-200 px-1 text-[10px] text-zinc-800 tabular-nums dark:bg-zinc-700 dark:text-zinc-100">
                            {{ votesFor(entry.user_id) }}
                        </span>
                    </button>
                </div>

                <!-- Always-visible 4:3 canvas aligned top -->
                <GameRoomImpostorCanvas
                    ref="canvasRef"
                    :round-id="round.id"
                    :channel="channel"
                    :strokes="round.strokes ?? []"
                    :can-draw="canDraw"
                    :my-color="myColor"
                    :current-drawer-id="round.current_drawer_id"
                    :highlighted-author-id="highlightedAuthorId"
                    @submit-stroke="(points, s) => run(() => submitStroke(points, s))"
                >
                    <template #overlay>
                        <div
                            v-if="round.is_hidden"
                            class="absolute inset-0 flex items-center justify-center rounded-lg bg-zinc-100 p-4 text-center text-sm text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                        >
                            {{ $t('room.telephone.drawingHidden') }}
                        </div>
                        <div v-else-if="round.status !== 'drawing'" class="absolute top-2 right-2 flex items-center gap-1">
                            <a
                                v-if="round.has_drawing"
                                :href="impostorRoundDrawingUrl(gameId, round.id)"
                                :download="`impostor-round-${round.number}.png`"
                                class="flex size-8 items-center justify-center rounded-lg border border-zinc-200/80 bg-white/85 text-zinc-600 backdrop-blur-xs hover:text-zinc-900 dark:border-zinc-700/80 dark:bg-zinc-900/85 dark:text-zinc-300"
                                :class="focusRingClass"
                                :title="$t('room.telephone.downloadDrawing')"
                            >
                                <AppIcon name="download" class="size-4!" />
                            </a>
                            <button
                                v-if="myId"
                                type="button"
                                class="flex size-8 items-center justify-center rounded-lg border border-zinc-200/80 bg-white/85 text-zinc-500 backdrop-blur-xs hover:text-red-700 disabled:opacity-60 dark:border-zinc-700/80 dark:bg-zinc-900/85 dark:text-zinc-400"
                                :class="[focusRingClass, { 'text-red-700 dark:text-red-400': round.reported_by_me }]"
                                :disabled="round.reported_by_me || isBusy"
                                @click="handleReport"
                            >
                                <AppIcon name="flag" class="size-4!" />
                            </button>
                        </div>
                    </template>
                </GameRoomImpostorCanvas>

                <!-- Voting panel -->
                <div v-if="canVote" class="shrink-0 rounded-lg border border-zinc-200 bg-white p-2 dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="mr-1 text-xs font-medium text-zinc-600 dark:text-zinc-400">{{ $t('room.impostor.votePrompt') }}</span>
                        <button
                            v-for="entry in round.players.filter((p) => p.user_id !== myId)"
                            :key="entry.user_id"
                            type="button"
                            :class="[myVote === entry.user_id ? primaryButtonClass : secondaryButtonClass, 'h-8 px-2.5! py-0! text-xs!']"
                            :disabled="isBusy"
                            @click="run(() => vote(entry.user_id))"
                        >
                            <span class="size-2 shrink-0 rounded-full border border-black/15" :style="{ backgroundColor: entry.color }" />
                            {{ participantName(entry.user_id) }}
                        </button>
                    </div>
                </div>

                <!-- Last-chance guess panel -->
                <div v-if="round.status === 'guessing'" class="shrink-0 rounded-lg border border-amber-200 bg-amber-50/70 p-2 dark:border-amber-900 dark:bg-amber-950/40">
                    <form v-if="canGuess" class="flex items-center gap-1.5" @submit.prevent="run(() => submitGuess(guessInput))">
                        <input
                            v-model="guessInput"
                            type="text"
                            :maxlength="IMPOSTOR_GUESS_MAX_LENGTH"
                            :placeholder="$t('room.impostor.guessPlaceholder')"
                            autocomplete="off"
                            inputmode="text"
                            enterkeyhint="send"
                            class="h-9 min-w-0 flex-1 rounded-full border border-zinc-300 bg-white px-3 text-sm text-zinc-900 focus:border-brand-500 focus:ring-1 focus:ring-brand-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
                            @focus="isGuessTyping = true"
                            @blur="isGuessTyping = false"
                        />
                        <button type="submit" :class="[primaryButtonClass, 'h-9 shrink-0 px-3! py-0! text-xs!']" :disabled="isBusy || guessInput.trim() === ''" @pointerdown.prevent>
                            {{ $t('room.impostor.guessSubmit') }}
                        </button>
                    </form>
                    <p v-else class="text-center text-xs font-medium text-amber-900 dark:text-amber-200">
                        {{ $t('room.impostor.waitingForGuess', { name: participantName(round.impostor_id) }) }}
                    </p>
                </div>
            </div>

            <!-- Right column: players (landscape, non-draw) + chat -->
            <div
                v-if="!(isGuessTyping && isPortrait)"
                class="flex min-h-0 flex-1 flex-col gap-2 sm:landscape:ml-auto sm:landscape:min-w-72 sm:landscape:max-w-md sm:landscape:flex-1"
            >
                <aside
                    class="hidden max-h-[42%] shrink-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white sm:landscape:flex dark:border-zinc-800 dark:bg-zinc-900"
                >
                    <div class="shrink-0 border-b border-zinc-100 px-3 py-2 dark:border-zinc-800">
                        <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $t('room.players.ranking') }}</h2>
                    </div>
                    <div class="min-h-0 flex-1 overflow-y-auto px-3 py-2">
                        <GameRoomRanking
                            :participants="participants"
                            :turn="null"
                            :my-id="myId"
                            :only-organizer-draws="false"
                            :can-moderate="!watching"
                            :is-organizer="isOrganizer"
                            :my-votes="myVotes"
                            @moderate="(p) => emit('moderate', p)"
                        />
                    </div>
                </aside>

                <GameRoomChat
                    :lines="lines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="chatFieldLabel"
                    :send="send"
                    :read-only="isChatReadOnly"
                    @focus-content="() => { if (isPortrait) { openChat(false); } }"
                    @focus-input="() => { if (isPortrait) { openChat(true); } }"
                />
            </div>
        </div>

        <!-- Mobile chat modal -->
        <ModalDialog v-if="!isChatReadOnly" :open="isChatOpen" :title="$t('room.chat.title')" is-large is-translucent :is-dialog-focused="!focusChatInput" @update:open="(open) => (open ? (isChatOpen = true) : closeChat())">
            <template #title-end>
                <button
                    type="button"
                    class="-m-1 shrink-0 rounded-lg p-1.5 text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                    :class="focusRingClass"
                    :aria-label="$t('common.close')"
                    @click="closeChat"
                >
                    <AppIcon name="close" />
                </button>
            </template>
            <div class="-mb-[max(1.25rem,env(safe-area-inset-bottom))] flex h-[calc(min(var(--room-height,100dvh),90dvh)-3.75rem)] min-h-0 flex-col pb-[env(safe-area-inset-bottom)] sm:-mb-6 sm:h-[calc(min(var(--room-height,100dvh),90dvh)-4rem)] sm:pb-0">
                <GameRoomChat
                    ref="modalChatRef"
                    :lines="lines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="chatFieldLabel"
                    :send="send"
                    :read-only="isChatReadOnly"
                    :autofocus="focusChatInput"
                    is-borderless
                />
            </div>
        </ModalDialog>

        <!-- Ranking modal -->
        <ModalDialog v-model:open="isRankingOpen" :title="$t('room.players.ranking')">
            <template #title-end>
                <button
                    type="button"
                    class="-m-1 shrink-0 rounded-lg p-1.5 text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                    :class="focusRingClass"
                    :aria-label="$t('common.close')"
                    @click="isRankingOpen = false"
                >
                    <AppIcon name="close" />
                </button>
            </template>
            <GameRoomRanking
                :participants="participants"
                :turn="null"
                :my-id="myId"
                :only-organizer-draws="false"
                :can-moderate="!watching"
                :is-organizer="isOrganizer"
                :my-votes="myVotes"
                @moderate="
                    (p) => {
                        isRankingOpen = false;
                        emit('moderate', p);
                    }
                "
            />
        </ModalDialog>
    </main>
</template>
