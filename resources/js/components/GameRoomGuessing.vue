<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomCanvas from '@/components/GameRoomCanvas.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import GameRoomRanking from '@/components/GameRoomRanking.vue';
import GameRoomWordChoice from '@/components/GameRoomWordChoice.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import { useDrawingToolsPosition } from '@/composables/useDrawingToolsPosition';
import { useFittedCanvasLayout } from '@/composables/useFittedCanvasLayout';
import type { RoomChannel, RoomLine } from '@/composables/useGameRoom';
import { focusRingClass, secondaryButtonClass } from '@/lib/buttons';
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
    togglePause: [];
    requestEnd: [];
    requestReport: [canvas: Blob | null];
    moderate: [participant: GamePlayParticipant];
    excludeSpectator: [spectator: GamePlaySpectator];
    leave: [];
}>();

const { t } = useI18n();
const { toolsPosition, toggleToolsPosition } = useDrawingToolsPosition();
const { canvasArea, leavesMoreRoomBelow, toolsRowHeight, toolsLayout, columnReservedWidth } = useFittedCanvasLayout({
    isSplit: () => toolsPosition.value === 'split',
});

const canvasRef = ref<InstanceType<typeof GameRoomCanvas> | null>(null);
const isRankingOpen = ref(false);
const isChatOpen = ref(false);
const isTyping = ref(false);
const seenLinesCount = ref(props.lines.length);

const unseenLinesCount = computed(() => (isChatOpen.value ? 0 : Math.max(0, props.lines.length - seenLinesCount.value)));
watch([isChatOpen, () => props.lines.length], () => {
    if (isChatOpen.value) {
        seenLinesCount.value = props.lines.length;
    }
});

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
const isWaitingForWord = computed(() => !props.isDrawer && props.turn?.status === 'choosing');
const showsFullChat = computed(() => isWaitingForWord.value || props.isPaused);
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
    <main class="relative mx-auto flex min-h-0 w-full flex-1 flex-col gap-1.5 overflow-hidden px-2 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))] sm:px-4 sm:pt-2 sm:pb-3" :class="readOnly ? 'max-w-7xl' : 'max-w-6xl'">
        <!-- Compact single/two-row top bar: word/hints left, controls + close right -->
        <div class="flex min-h-9 shrink-0 flex-wrap items-center gap-x-2 gap-y-1 sm:flex-nowrap">
            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-2.5 gap-y-0.5 max-sm:basis-full" aria-live="polite">
                <span
                    v-if="watching"
                    class="inline-flex shrink-0 items-center gap-1 rounded-md border border-zinc-300 px-1.5 py-0.5 text-[11px] font-medium text-zinc-600 dark:border-zinc-700 dark:text-zinc-300"
                >
                    <AppIcon name="eye" class="size-3.5!" />
                    <span class="sr-only sm:not-sr-only">{{ readOnly ? $t('room.watch.tvBadge') : $t('room.watch.badge') }}</span>
                </span>

                <span v-if="isPaused" class="font-medium text-amber-700 dark:text-amber-400">{{ $t('room.pause.veil') }}</span>
                <template v-else-if="turn?.status === 'choosing'">
                    <span v-if="isDrawer" class="font-medium">{{ $t('room.turn.yourChoice') }}</span>
                    <span v-else class="truncate text-sm text-zinc-600 dark:text-zinc-400">{{ $t('room.turn.choosing', { name: drawerName }) }}</span>
                </template>
                <template v-else-if="turn?.status === 'drawing'">
                    <span v-if="isDrawer" class="truncate font-semibold">{{ $t('room.turn.draw', { word: turn.word }) }}</span>
                    <span v-else-if="hasGuessed" class="truncate font-semibold text-emerald-700 dark:text-emerald-400">
                        {{ $t('room.turn.found', { word: turn.word }) }}
                    </span>
                    <template v-else>
                        <span class="font-mono text-lg font-semibold tracking-[0.22em] sm:text-xl" :aria-label="$t('room.turn.letters', lettersCount)">
                            <span v-for="(character, index) in turn.hint ?? []" :key="index">{{ character ?? '_' }}</span>
                        </span>
                        <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $t('room.turn.letters', lettersCount) }}</span>
                    </template>
                    <span v-if="turn.word_group_name" class="hidden text-xs text-zinc-500 sm:inline dark:text-zinc-400">
                        {{ $t('room.turn.category', { name: turn.word_group_name }) }}
                    </span>
                </template>
                <span v-else-if="turn?.status === 'ended' && turn.end_reason === 'reported'" class="truncate text-sm font-medium text-red-700 dark:text-red-400">
                    {{ $t('room.turn.reported', { name: drawerName }) }}
                </span>
                <span v-else-if="turn?.status === 'ended'" class="truncate font-medium text-brand-700 dark:text-brand-300">
                    {{ turn.word ? $t('room.chat.word', { word: turn.word }) : $t('room.turn.skipped', { name: drawerName }) }}
                </span>
                <span v-else class="text-sm text-zinc-600 dark:text-zinc-400">{{ $t('room.turn.waiting') }}</span>
            </div>

            <div class="flex shrink-0 items-center gap-1 max-sm:ml-auto">
                <GameRoomControls
                    :timer="timer"
                    :is-last-seconds="isLastSeconds"
                    shows-ranking
                    :can-pause="isOrganizer"
                    :is-paused="isPaused"
                    :can-end="isOrganizer"
                    :shows-tools-position="isDrawer && turn?.status === 'drawing' && !leavesMoreRoomBelow"
                    :tools-position="toolsPosition"
                    @open-ranking="isRankingOpen = true"
                    @toggle-pause="emit('togglePause')"
                    @end="emit('requestEnd')"
                    @toggle-tools-position="toggleToolsPosition"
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

        <!-- Drawer: choosing a word -->
        <div
            v-if="isChoosingWord"
            class="flex min-h-0 flex-1 items-center justify-center overflow-y-auto rounded-xl border border-zinc-200 bg-white p-3 dark:border-zinc-800 dark:bg-zinc-900"
        >
            <GameRoomWordChoice :choices="choices ?? []" :seconds-left="secondsLeft" :disabled="isActing" @choose="choose" />
        </div>

        <!-- Drawer: drawing (exact /draw layout + Chat button in #tools-end) -->
        <div
            v-else-if="isDrawer && !isPaused"
            ref="canvasArea"
            class="relative min-h-0 flex-1 [container-type:size]"
            :class="
                leavesMoreRoomBelow
                    ? '[--canvas-width:min(100cqw,calc((100cqh-var(--tools-row))*4/3))]'
                    : '[--canvas-width:min(calc(100cqw-var(--tools-column)),calc(100cqh*4/3))]'
            "
            :style="{ '--tools-row': `${toolsRowHeight}px`, '--tools-column': `${columnReservedWidth(toolsLayout)}px` }"
        >
            <GameRoomCanvas
                ref="canvasRef"
                :game-id="gameId"
                :channel="channel"
                :turn="turn"
                :my-id="myId"
                :is-paused="isPaused"
                fitted
                :tools-below="leavesMoreRoomBelow"
                :tools-position="toolsPosition"
                :tools-layout="toolsLayout"
            >
                <template #tools-end>
                    <button
                        type="button"
                        class="w-full px-3 text-sm"
                        :class="[secondaryButtonClass, toolsLayout.fillWidth && toolsLayout.columns === 9 ? 'py-2!' : 'py-1.5!']"
                        @click="isChatOpen = true"
                    >
                        <AppIcon name="chat" />
                        <span>{{ $t('room.chat.open') }}</span>
                        <span v-if="unseenLinesCount > 0" class="rounded-full bg-brand-600 px-1.5 text-xs text-white dark:bg-brand-500">
                            {{ unseenLinesCount }}
                        </span>
                    </button>
                </template>
            </GameRoomCanvas>
        </div>

        <!-- Guesser / Spectator / TV: full chat while choosing or paused, else canvas + chat (collapses to full-width canvas + input when typing) -->
        <div
            v-else
            class="flex min-h-0 flex-1 flex-col gap-2"
            :class="!(isTyping && !showsFullChat) && 'landscape:flex-row'"
        >
            <!-- Canvas kept mounted (hidden when full chat) so strokes received during pause stay intact -->
            <div
                class="relative flex min-h-0 items-start justify-center [container-type:size]"
                :class="[
                    showsFullChat && 'hidden',
                    isTyping
                        ? 'min-h-0 w-full flex-1'
                        : 'portrait:aspect-[4/3] portrait:w-full portrait:shrink-0 landscape:min-w-0 landscape:flex-1',
                ]"
            >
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

            <!-- Chat takes the exact place of the drawer's tools (collapses to input bar under the full-width canvas when typing) -->
            <div
                class="flex min-h-0 flex-col"
                :class="
                    showsFullChat
                        ? 'mx-auto w-full max-w-3xl flex-1'
                        : isTyping
                          ? 'mx-auto w-full max-w-3xl shrink-0'
                          : 'min-h-0 flex-1 landscape:w-64 landscape:flex-none sm:landscape:w-80'
                "
            >
                <GameRoomChat
                    :lines="lines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="chatFieldLabel"
                    :send="send"
                    :read-only="readOnly"
                    :hide-lines="isTyping && !showsFullChat"
                    @typing-change="isTyping = $event"
                />
            </div>
        </div>

        <!-- Drawer's chat modal -->
        <ModalDialog v-model:open="isChatOpen" :title="$t('room.chat.title')" is-wide>
            <template #title-end>
                <button
                    type="button"
                    class="-m-1 shrink-0 rounded-lg p-1.5 text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                    :class="focusRingClass"
                    :aria-label="$t('common.close')"
                    @click="isChatOpen = false"
                >
                    <AppIcon name="close" />
                </button>
            </template>
            <div class="flex h-[min(28rem,calc(var(--room-height,100dvh)-5rem))] flex-col">
                <GameRoomChat :lines="lines" :participants="participants" :my-id="myId" :field-label="chatFieldLabel" :send="send" :read-only="readOnly" />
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
                        <span v-if="spectator.is_read_only" class="text-[10px] text-zinc-400">({{ $t('room.spectators.readOnly') }})</span>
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
