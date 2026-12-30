<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomCanvas from '@/components/GameRoomCanvas.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import GameRoomRanking from '@/components/GameRoomRanking.vue';
import GameRoomWordChoice from '@/components/GameRoomWordChoice.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import { useFittedCanvasLayout } from '@/composables/useFittedCanvasLayout';
import type { RoomChannel, RoomLine } from '@/composables/useGameRoom';
import { focusRingClass } from '@/lib/buttons';
import type { GamePlayParticipant, GamePlaySpectator, GameTurn } from '@/types/models';

/**
 * Mobile-first Guess & Draw room screen (no site header, close button top-right).
 * For the drawer, reproduces `/draw` exactly (`fitted` full-height canvas + adaptive tools) with a button opening the
 * chat modal. For guessers, spectators and TV, keeps the entire 4:3 canvas visible beside the chat in landscape and
 * above it in portrait (shrinking gracefully when the mobile keyboard opens).
 */
const props = defineProps<{
    gameId: string;
    channel: RoomChannel | null;
    turn: GameTurn | null;
    participants: GamePlayParticipant[];
    spectators: GamePlaySpectator[];
    lines: RoomLine[];
    myId: string;
    myVotes: string[];
    choices?: { id: string; name: string; word_group_name: string | null }[];
    isDrawer: boolean;
    hasGuessed: boolean;
    isOrganizer: boolean;
    onlyOrganizerDraws: boolean;
    isPaused: boolean;
    secondsLeft: number | null;
    watching?: boolean;
    readOnly?: boolean;
    isActing?: boolean;
    send: (text: string) => Promise<unknown>;
    choose: (wordId: string) => Promise<void>;
}>();

const emit = defineEmits<{
    openRules: [];
    togglePause: [];
    requestEnd: [];
    requestReport: [canvas: Blob | null];
    moderate: [participant: GamePlayParticipant];
    excludeSpectator: [spectator: GamePlaySpectator];
    leave: [];
}>();

const { t } = useI18n();
const { canvasArea, leavesMoreRoomBelow, toolsRowHeight, toolsLayout, columnReservedWidth } = useFittedCanvasLayout({
    compactRowHeight: 82,
});

const wideLandscapeQuery = window.matchMedia('(min-width: 640px) and (orientation: landscape) and (min-height: 501px)');
const isWideLandscape = ref(wideLandscapeQuery.matches);
const onWideLandscapeChange = (event: MediaQueryListEvent): void => {
    isWideLandscape.value = event.matches;
};

const isPortrait = ref(false);
function updateIsPortrait(): void {
    const orientationType = window.screen.orientation?.type;
    isPortrait.value = orientationType ? orientationType.startsWith('portrait') : window.innerHeight >= window.innerWidth;
}
onMounted(() => {
    updateIsPortrait();
    wideLandscapeQuery.addEventListener('change', onWideLandscapeChange);
    window.screen.orientation?.addEventListener('change', updateIsPortrait);
    window.addEventListener('resize', updateIsPortrait);
});
onUnmounted(() => {
    wideLandscapeQuery.removeEventListener('change', onWideLandscapeChange);
    window.screen.orientation?.removeEventListener('change', updateIsPortrait);
    window.removeEventListener('resize', updateIsPortrait);
});

const isChatReadOnly = computed(() => Boolean(props.readOnly || props.watching));

const canvasRef = ref<InstanceType<typeof GameRoomCanvas> | null>(null);
const isRankingOpen = ref(false);
const isChatOpen = ref(false);
const focusChatInput = ref(false);
const modalChatRef = ref<InstanceType<typeof GameRoomChat> | null>(null);
const inlineChatRef = ref<InstanceType<typeof GameRoomChat> | null>(null);
let ignoreFocusUntil = 0;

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

const drawerName = computed(() => props.participants.find((p) => p.id === props.turn?.drawer_id)?.name ?? '');
const timer = computed(() => {
    if (props.secondsLeft === null) {
        return null;
    }

    return `${Math.floor(props.secondsLeft / 60)}:${String(props.secondsLeft % 60).padStart(2, '0')}`;
});
const isLastSeconds = computed(() => props.turn?.status === 'drawing' && (props.secondsLeft ?? 99) <= 10);
const lettersCount = computed(() => props.turn?.hint?.filter((c) => c === null || /[\p{L}\p{N}]/u.test(c)).length ?? 0);

const isChoosingWord = computed(() => props.isDrawer && props.turn?.status === 'choosing' && !props.isPaused);
const isDrawerOfTurn = computed(() => props.myId !== '' && props.turn?.drawer_id === props.myId);
const isWaitingForWord = computed(() => !props.isDrawer && props.turn?.status === 'choosing');
const allGuessed = computed(() => props.turn?.status === 'ended' && props.turn.end_reason === 'all_guessed');
const showsFullChat = computed(() => isWaitingForWord.value || props.isPaused || allGuessed.value);

const chatDraft = ref('');
const stepKey = computed(() => `${props.turn?.id ?? ''}:${props.turn?.status ?? ''}:${props.isPaused ? '1' : '0'}`);

watch(showsFullChat, (full, wasFull) => {
    if (full && isChatOpen.value) {
        closeChat();
    } else if (
        wasFull &&
        !full &&
        isPortrait.value &&
        !isChatReadOnly.value &&
        inlineChatRef.value?.isInputFocused() &&
        props.turn?.status === 'drawing' &&
        !props.isDrawer
    ) {
        openChat(true);
    }
});

watch(stepKey, () => {
    if (isChatOpen.value && (showsFullChat.value || !modalChatRef.value?.isInputFocused())) {
        closeChat();
    }
});
const canReport = computed(() => !props.watching && !props.isDrawer && props.turn?.status === 'drawing');

const chatFieldLabel = computed(() => {
    if (props.watching) {
        return props.isPaused ? t('room.chat.toEveryone') : t('room.chat.toSpectators');
    }

    return props.turn?.status === 'drawing' && !props.isDrawer && !props.hasGuessed && !props.isPaused
        ? t('room.chat.guess')
        : t('room.chat.message');
});

async function onReportClick(): Promise<void> {
    const snapshot = (await canvasRef.value?.snapshot()) ?? null;
    emit('requestReport', snapshot);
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
                <template v-else-if="turn">
                    <span class="shrink-0 text-sm font-semibold">{{ $t('room.telephone.round', { n: turn.number }) }}</span>
                    <span class="truncate text-xs text-zinc-500 sm:text-sm dark:text-zinc-400">
                        {{ $t(`room.turn.phases.${turn.status}`) }}
                    </span>
                </template>
                <span v-else class="text-sm text-zinc-600 dark:text-zinc-400">{{ $t('room.turn.waiting') }}</span>
            </div>

            <div class="flex shrink-0 items-center gap-1">
                <GameRoomControls
                    :timer="timer"
                    :is-last-seconds="isLastSeconds"
                    shows-rules
                    shows-ranking
                    :can-pause="isOrganizer"
                    :is-paused="isPaused"
                    :can-end="isOrganizer"
                    can-leave
                    @open-rules="emit('openRules')"
                    @open-ranking="isRankingOpen = true"
                    @toggle-pause="emit('togglePause')"
                    @end="emit('requestEnd')"
                    @leave="emit('leave')"
                />
            </div>
        </div>

        <!-- Drawer: choosing a word (players + chat on right in sm:landscape, chat below in portrait) -->
        <div v-if="isChoosingWord" class="flex min-h-0 flex-1 flex-col gap-2 sm:landscape:flex-row">
            <div class="flex min-h-0 min-w-0 max-h-[calc(100%-8.25rem)] shrink-0 flex-col items-center overflow-y-auto rounded-xl border border-zinc-200 bg-white p-3 sm:landscape:max-h-none sm:landscape:flex-1 dark:border-zinc-800 dark:bg-zinc-900">
                <GameRoomWordChoice class="my-auto" :choices="choices ?? []" :seconds-left="secondsLeft" :disabled="isActing" @choose="choose" />
            </div>

            <div class="flex min-h-0 min-w-0 flex-1 flex-col gap-2 sm:landscape:ml-auto sm:landscape:min-w-72 sm:landscape:max-w-md sm:landscape:flex-1">
                <aside class="hidden max-h-[42%] shrink-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white sm:landscape:flex dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="shrink-0 border-b border-zinc-100 px-3 py-2 dark:border-zinc-800">
                        <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $t('room.players.ranking') }}</h2>
                    </div>
                    <div class="min-h-0 flex-1 overflow-y-auto px-3 py-2">
                        <GameRoomRanking
                            :participants="participants"
                            :turn="turn"
                            :my-id="myId"
                            :only-organizer-draws="onlyOrganizerDraws"
                            :can-moderate="!watching"
                            :is-organizer="isOrganizer"
                            :my-votes="myVotes"
                            @moderate="(p) => emit('moderate', p)"
                        />
                        <div v-if="spectators.length > 0" class="mt-3 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                            <p class="mb-2 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                                {{ $t('room.spectators.title', { count: spectators.length }) }}
                            </p>
                            <div class="flex flex-wrap gap-1.5">
                                <span
                                    v-for="spectator in spectators"
                                    :key="spectator.id"
                                    class="inline-flex items-center gap-1 rounded-full border border-zinc-200 bg-zinc-50 py-0.5 pr-1 pl-2.5 text-xs text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/70 dark:text-zinc-300"
                                >
                                    <AppIcon name="eye" class="size-3.5! text-zinc-400" />
                                    <span>{{ spectator.name }}</span>
                                    <button
                                        v-if="isOrganizer && !watching"
                                        type="button"
                                        class="ml-0.5 rounded-full p-0.5 text-zinc-400 hover:bg-red-100 hover:text-red-600 dark:hover:bg-red-950/60 dark:hover:text-red-400"
                                        :class="focusRingClass"
                                        @click="emit('excludeSpectator', spectator)"
                                    >
                                        <AppIcon name="close" class="size-3!" />
                                    </button>
                                </span>
                            </div>
                        </div>
                    </div>
                </aside>

                <GameRoomChat
                    v-model:draft="chatDraft"
                    :lines="lines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="chatFieldLabel"
                    :send="send"
                    :read-only="isChatReadOnly"
                    :expandable="!isChatReadOnly"
                    @expand="openChat(false)"
                    @focus-input="() => { if (isPortrait) { openChat(true); } }"
                />
            </div>
        </div>

        <!-- Drawer: drawing (canvas + adaptive tools on desktop/wide-landscape, chat on right; untouched on mobile) -->
        <div
            v-else-if="isDrawerOfTurn && !isPaused && !allGuessed"
            class="flex min-h-0 flex-1 flex-col gap-2 overflow-hidden sm:landscape:flex-row"
        >
            <div class="relative flex min-h-0 min-w-0 shrink-0 flex-col gap-2 rounded-xl border border-zinc-200 bg-white p-2 sm:landscape:h-full sm:landscape:flex-1 sm:landscape:overflow-hidden dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex shrink-0 flex-wrap items-baseline justify-center gap-x-2.5 gap-y-0.5 px-1 py-0.5" aria-live="polite">
                    <span class="truncate font-semibold">{{ $t('room.turn.draw', { word: turn?.word }) }}</span>
                    <span v-if="turn?.word_group_name" class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ $t('room.turn.category', { name: turn.word_group_name }) }}
                    </span>
                </div>
                <div
                    ref="canvasArea"
                    class="w-full"
                    :class="
                        isWideLandscape
                            ? [
                                  'min-h-0 flex-1 [container-type:size]',
                                  leavesMoreRoomBelow
                                      ? '[--canvas-width:min(100cqw,calc((100cqh-var(--tools-row))*4/3))]'
                                      : '[--canvas-width:min(calc(100cqw-var(--tools-column)),calc(100cqh*4/3))]',
                              ]
                            : 'sm:landscape:flex sm:landscape:min-h-0 sm:landscape:flex-1 sm:landscape:items-center sm:landscape:justify-center'
                    "
                    :style="
                        isWideLandscape
                            ? { '--tools-row': `${toolsRowHeight}px`, '--tools-column': `${columnReservedWidth(toolsLayout)}px` }
                            : undefined
                    "
                >
                    <div :class="isWideLandscape ? 'h-full w-full' : 'w-full sm:landscape:w-[min(100%,calc((var(--room-height,100dvh)-16.5rem)*4/3))]'">
                        <GameRoomCanvas
                            ref="canvasRef"
                            :game-id="gameId"
                            :channel="channel"
                            :turn="turn"
                            :my-id="myId"
                            :is-paused="isPaused"
                            :fitted="isWideLandscape"
                            :tools-below="!isWideLandscape || leavesMoreRoomBelow"
                            compact-tools-below
                            :tools-layout="toolsLayout"
                        />
                    </div>
                </div>
            </div>

            <div class="flex min-h-0 min-w-0 flex-1 flex-col gap-2 sm:landscape:w-80 sm:landscape:flex-none sm:landscape:shrink-0 xl:landscape:w-[28rem]">
                <aside class="hidden max-h-[42%] shrink-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white sm:landscape:flex dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="shrink-0 border-b border-zinc-100 px-3 py-2 dark:border-zinc-800">
                        <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $t('room.players.ranking') }}</h2>
                    </div>
                    <div class="min-h-0 flex-1 overflow-y-auto px-3 py-2">
                        <GameRoomRanking
                            :participants="participants"
                            :turn="turn"
                            :my-id="myId"
                            :only-organizer-draws="onlyOrganizerDraws"
                            :can-moderate="!watching"
                            :is-organizer="isOrganizer"
                            :my-votes="myVotes"
                            @moderate="(p) => emit('moderate', p)"
                        />
                        <div v-if="spectators.length > 0" class="mt-3 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                            <p class="mb-2 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                                {{ $t('room.spectators.title', { count: spectators.length }) }}
                            </p>
                            <div class="flex flex-wrap gap-1.5">
                                <span
                                    v-for="spectator in spectators"
                                    :key="spectator.id"
                                    class="inline-flex items-center gap-1 rounded-full border border-zinc-200 bg-zinc-50 py-0.5 pr-1 pl-2.5 text-xs text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/70 dark:text-zinc-300"
                                >
                                    <AppIcon name="eye" class="size-3.5! text-zinc-400" />
                                    <span>{{ spectator.name }}</span>
                                    <button
                                        v-if="isOrganizer && !watching"
                                        type="button"
                                        class="ml-0.5 rounded-full p-0.5 text-zinc-400 hover:bg-red-100 hover:text-red-600 dark:hover:bg-red-950/60 dark:hover:text-red-400"
                                        :class="focusRingClass"
                                        @click="emit('excludeSpectator', spectator)"
                                    >
                                        <AppIcon name="close" class="size-3!" />
                                    </button>
                                </span>
                            </div>
                        </div>
                    </div>
                </aside>

                <GameRoomChat
                    v-model:draft="chatDraft"
                    :lines="lines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="chatFieldLabel"
                    :send="send"
                    :read-only="isChatReadOnly"
                    :expandable="!isChatReadOnly"
                    @expand="openChat(false)"
                    @focus-input="() => { if (isPortrait) { openChat(true); } }"
                />
            </div>
        </div>

        <!-- Guesser / Spectator: canvas on left, (players + chat) on right in landscape; canvas + chat (modal on tap) in portrait -->
        <div
            v-else
            class="flex min-h-0 flex-1 flex-col gap-2 sm:landscape:flex-row"
        >
            <!-- Canvas kept mounted (hidden when full chat) so strokes received during pause stay intact -->
            <div
                class="relative flex min-h-0 min-w-0 flex-col gap-2 overflow-hidden rounded-xl border border-zinc-200 bg-white p-2 portrait:shrink-0 landscape:h-full landscape:flex-1 dark:border-zinc-800 dark:bg-zinc-900"
                :class="showsFullChat && 'hidden'"
            >
                <div class="flex shrink-0 flex-wrap items-baseline justify-center gap-x-2.5 gap-y-0.5 px-1 py-0.5" aria-live="polite">
                    <template v-if="turn?.status === 'drawing'">
                        <span v-if="hasGuessed" class="truncate font-semibold text-emerald-700 dark:text-emerald-400">
                            {{ $t('room.turn.found', { word: turn.word }) }}
                        </span>
                        <template v-else>
                            <span class="font-mono text-lg font-semibold tracking-[0.22em] sm:text-xl" :aria-label="$t('room.turn.letters', lettersCount)">
                                <span v-for="(character, index) in turn.hint ?? []" :key="index">{{ character ?? '_' }}</span>
                            </span>
                            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $t('room.turn.letters', lettersCount) }}</span>
                        </template>
                        <span v-if="turn.word_group_name" class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $t('room.turn.category', { name: turn.word_group_name }) }}
                        </span>
                    </template>
                    <span v-else-if="turn?.status === 'ended' && turn.end_reason === 'reported'" class="truncate text-sm font-medium text-red-700 dark:text-red-400">
                        {{ $t('room.turn.reported', { name: drawerName }) }}
                    </span>
                    <span v-else-if="turn?.status === 'ended'" class="truncate font-medium text-brand-700 dark:text-brand-300">
                        {{ turn.word ? $t('room.chat.word', { word: turn.word }) : $t('room.turn.skipped', { name: drawerName }) }}
                    </span>
                </div>
                <div class="relative flex min-h-0 w-full items-center justify-center overflow-hidden [container-type:size] portrait:aspect-[4/3] portrait:shrink-0 landscape:flex-1">
                    <div class="relative aspect-[4/3] w-[min(100cqw,calc(100cqh*4/3))] overflow-hidden">
                    <GameRoomCanvas
                        ref="canvasRef"
                        :game-id="gameId"
                        :channel="channel"
                        :turn="turn"
                        :my-id="myId"
                        :is-paused="isPaused"
                    >
                        <template #canvas-overlay>
                            <button
                                v-if="canReport"
                                type="button"
                                class="absolute top-2 right-2 z-20 flex size-8 items-center justify-center rounded-lg border border-zinc-200/80 bg-white/85 text-zinc-500 backdrop-blur-xs transition-colors hover:text-red-700 disabled:opacity-60 dark:border-zinc-700/80 dark:bg-zinc-900/85 dark:text-zinc-400 dark:hover:text-red-400"
                                :class="[focusRingClass, { 'text-red-700 dark:text-red-400': turn?.reported_by_me }]"
                                :disabled="turn?.reported_by_me"
                                :title="turn?.reported_by_me ? $t('room.report.done') : $t('room.report.button')"
                                @click="onReportClick"
                            >
                                <AppIcon name="flag" class="size-4!" />
                                <span class="sr-only">{{ turn?.reported_by_me ? $t('room.report.done') : $t('room.report.button') }}</span>
                            </button>
                            <div
                                v-if="turn?.status === 'ended' && turn.end_reason === 'reported'"
                                class="absolute inset-0 flex items-center justify-center rounded-lg bg-zinc-100 p-4 text-center text-sm text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                            >
                                {{ $t('room.report.cancelled') }}
                            </div>
                        </template>
                    </GameRoomCanvas>
                    </div>
                </div>
            </div>

            <!-- Right column: players + chat stacked when canvas is visible, side-by-side when full chat -->
            <div
                class="flex min-h-0 min-w-0 gap-2"
                :class="
                    showsFullChat
                        ? 'w-full flex-1 flex-row'
                        : 'flex-1 flex-col landscape:w-80 landscape:flex-none landscape:shrink-0 xl:landscape:w-[28rem]'
                "
            >
                <aside
                    class="hidden flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white sm:landscape:flex dark:border-zinc-800 dark:bg-zinc-900"
                    :class="showsFullChat ? 'order-2 w-80 shrink-0 xl:w-[28rem]' : 'max-h-[42%] shrink-0'"
                >
                    <div class="shrink-0 border-b border-zinc-100 px-3 py-2 dark:border-zinc-800">
                        <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $t('room.players.ranking') }}</h2>
                    </div>
                    <div class="min-h-0 flex-1 overflow-y-auto px-3 py-2">
                        <GameRoomRanking
                            :participants="participants"
                            :turn="turn"
                            :my-id="myId"
                            :only-organizer-draws="onlyOrganizerDraws"
                            :can-moderate="!watching"
                            :is-organizer="isOrganizer"
                            :my-votes="myVotes"
                            @moderate="(p) => emit('moderate', p)"
                        />
                        <div v-if="spectators.length > 0" class="mt-3 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                            <p class="mb-2 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                                {{ $t('room.spectators.title', { count: spectators.length }) }}
                            </p>
                            <div class="flex flex-wrap gap-1.5">
                                <span
                                    v-for="spectator in spectators"
                                    :key="spectator.id"
                                    class="inline-flex items-center gap-1 rounded-full border border-zinc-200 bg-zinc-50 py-0.5 pr-1 pl-2.5 text-xs text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/70 dark:text-zinc-300"
                                >
                                    <AppIcon name="eye" class="size-3.5! text-zinc-400" />
                                    <span>{{ spectator.name }}</span>
                                    <button
                                        v-if="isOrganizer && !watching"
                                        type="button"
                                        class="ml-0.5 rounded-full p-0.5 text-zinc-400 hover:bg-red-100 hover:text-red-600 dark:hover:bg-red-950/60 dark:hover:text-red-400"
                                        :class="focusRingClass"
                                        @click="emit('excludeSpectator', spectator)"
                                    >
                                        <AppIcon name="close" class="size-3!" />
                                    </button>
                                </span>
                            </div>
                        </div>
                    </div>
                </aside>

                <GameRoomChat
                    ref="inlineChatRef"
                    v-model:draft="chatDraft"
                    :lines="lines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="chatFieldLabel"
                    :send="send"
                    :read-only="isChatReadOnly"
                    :expandable="!isChatReadOnly && !showsFullChat"
                    @expand="openChat(false)"
                    @focus-input="() => { if (isPortrait && !showsFullChat) { openChat(true); } }"
                />
            </div>
        </div>

        <!-- Drawer's / guesser's mobile chat modal -->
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
                    v-model:draft="chatDraft"
                    :lines="lines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="chatFieldLabel"
                    :send="send"
                    :read-only="readOnly"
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
                :turn="turn"
                :my-id="myId"
                :only-organizer-draws="onlyOrganizerDraws"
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
            <div v-if="spectators.length > 0" class="mt-3 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                <p class="mb-2 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                    {{ $t('room.spectators.title', { count: spectators.length }) }}
                </p>
                <div class="flex flex-wrap gap-1.5">
                    <span
                        v-for="spectator in spectators"
                        :key="spectator.id"
                        class="inline-flex items-center gap-1 rounded-full border border-zinc-200 bg-zinc-50 py-0.5 pr-1 pl-2.5 text-xs text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/70 dark:text-zinc-300"
                    >
                        <AppIcon name="eye" class="size-3.5! text-zinc-400" />
                        <span>{{ spectator.name }}</span>
                        <button
                            v-if="isOrganizer && !watching"
                            type="button"
                            class="ml-0.5 rounded-full p-0.5 text-zinc-400 hover:bg-red-100 hover:text-red-600 dark:hover:bg-red-950/60 dark:hover:text-red-400"
                            :class="focusRingClass"
                            @click="
                                isRankingOpen = false;
                                emit('excludeSpectator', spectator);
                            "
                        >
                            <AppIcon name="close" class="size-3!" />
                        </button>
                    </span>
                </div>
            </div>
        </ModalDialog>
    </main>
</template>
