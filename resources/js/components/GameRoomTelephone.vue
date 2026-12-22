<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import GameRoomRanking from '@/components/GameRoomRanking.vue';
import GameRoomTelephonePlay from '@/components/GameRoomTelephonePlay.vue';
import GameRoomTelephoneReveal from '@/components/GameRoomTelephoneReveal.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import { useDrawingToolsPosition } from '@/composables/useDrawingToolsPosition';
import type { RoomLine } from '@/composables/useGameRoom';
import { focusRingClass, primaryButtonClass } from '@/lib/buttons';
import type {
    GamePlayParticipant,
    GamePlaySpectator,
    GameTelephoneMyStep,
    GameTelephoneRevealedChain,
    GameTelephoneRound,
} from '@/types/models';

/**
 * Mobile-first Telephone room screen (no site header, close button top-right).
 */
const props = defineProps<{
    gameId: string;
    round: GameTelephoneRound | null;
    myStep: GameTelephoneMyStep | null;
    chains: GameTelephoneRevealedChain[];
    participants: GamePlayParticipant[];
    spectators: GamePlaySpectator[];
    lines: RoomLine[];
    myId: string;
    myVotes: string[];
    isOrganizer: boolean;
    connectedCount: number;
    isPaused: boolean;
    secondsLeft: number | null;
    watching?: boolean;
    readOnly?: boolean;
    send: (text: string) => Promise<unknown>;
    submitStep: (payload: { description?: string; drawing?: Blob | null; ready?: boolean }) => Promise<void>;
    unreadyStep: () => Promise<void>;
    advanceReveal: () => Promise<void>;
    jumpReveal: (chainIndex: number, stepNumber: number) => Promise<void>;
    nextRound: () => Promise<void>;
    reportStep: (stepId: string) => Promise<void>;
}>();

const emit = defineEmits<{
    togglePause: [];
    requestEnd: [];
    moderate: [participant: GamePlayParticipant];
    excludeSpectator: [spectator: GamePlaySpectator];
    leave: [];
}>();

const { t } = useI18n();
const { toolsPosition, toggleToolsPosition } = useDrawingToolsPosition();
const playRef = ref<InstanceType<typeof GameRoomTelephonePlay> | null>(null);
const isRankingOpen = ref(false);
const isTyping = ref(false);

const timer = computed(() => {
    if (props.secondsLeft === null || props.round?.status !== 'playing') {
        return null;
    }

    return `${Math.floor(props.secondsLeft / 60)}:${String(props.secondsLeft % 60).padStart(2, '0')}`;
});
const isLastSeconds = computed(() => props.round?.status === 'playing' && (props.secondsLeft ?? 99) <= 10);
const showsChat = computed(() => Boolean(props.watching || props.round?.status === 'revealing' || props.isPaused));
const chatFieldLabel = computed(() => (props.watching ? t('room.chat.toEveryone') : t('room.chat.message')));
</script>

<template>
    <main class="relative mx-auto flex min-h-0 w-full flex-1 flex-col gap-1.5 overflow-hidden px-2 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))] sm:px-4 sm:pt-2 sm:pb-3" :class="readOnly ? 'max-w-7xl' : 'max-w-6xl'">
        <!-- Compact top bar -->
        <div class="flex min-h-9 shrink-0 items-center justify-between gap-2">
            <div class="flex min-w-0 flex-1 items-center gap-2" aria-live="polite">
                <span
                    v-if="watching"
                    class="inline-flex shrink-0 items-center gap-1 rounded-md border border-zinc-300 px-1.5 py-0.5 text-[11px] font-medium text-zinc-600 dark:border-zinc-700 dark:text-zinc-300"
                >
                    <AppIcon name="eye" class="size-3.5!" />
                    <span class="sr-only sm:not-sr-only">{{ readOnly ? $t('room.watch.tvBadge') : $t('room.watch.badge') }}</span>
                </span>
                <span v-if="isPaused" class="truncate text-sm font-medium text-amber-700 dark:text-amber-400">{{ $t('room.pause.veil') }}</span>
                <template v-else-if="round?.status === 'playing'">
                    <span class="shrink-0 text-sm font-semibold">{{ $t('room.telephone.round', { n: round.number }) }}</span>
                    <span class="truncate text-xs text-zinc-500 sm:text-sm dark:text-zinc-400">
                        {{ $t('room.telephone.step', { current: round.current_step, total: round.total_steps }) }}
                    </span>
                </template>
                <button
                    v-else-if="isOrganizer && round?.status === 'revealing' && round.is_reveal_complete"
                    type="button"
                    :class="[primaryButtonClass, 'h-9 shrink-0 px-3! py-0! text-xs! sm:text-sm!']"
                    :disabled="connectedCount < 3"
                    @click="nextRound"
                >
                    <AppIcon name="play" class="size-4!" />
                    <span>{{ $t('room.telephone.newRound') }}</span>
                </button>
                <span v-else-if="round?.status === 'revealing'" class="truncate text-sm font-semibold text-brand-700 dark:text-brand-300">
                    {{ $t('room.telephone.revealTitle') }}
                </span>
            </div>

            <div class="flex shrink-0 items-center gap-1">
                <GameRoomControls
                    :timer="timer"
                    :is-last-seconds="isLastSeconds"
                    shows-ranking
                    :can-pause="isOrganizer"
                    :is-paused="isPaused"
                    :can-end="isOrganizer"
                    :shows-tools-position="round?.status === 'playing' && myStep?.kind === 'draw' && !playRef?.leavesMoreRoomBelow"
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

        <!-- Body -->
        <div v-if="isPaused" class="mx-auto flex min-h-0 w-full max-w-3xl flex-1 flex-col">
            <GameRoomChat
                :lines="lines"
                :participants="participants"
                :my-id="myId"
                :field-label="chatFieldLabel"
                :send="send"
                :read-only="readOnly"
            />
        </div>

        <div v-else class="flex min-h-0 flex-1 flex-col gap-2" :class="showsChat && !isTyping && 'landscape:flex-row'">
            <GameRoomTelephonePlay
                v-if="round?.status === 'playing'"
                ref="playRef"
                :game-id="gameId"
                :round="round"
                :my-step="myStep"
                :seconds-left="secondsLeft"
                :is-paused="isPaused"
                :submit-step="submitStep"
                :unready-step="unreadyStep"
                :report-step="reportStep"
            />
            <GameRoomTelephoneReveal
                v-else-if="round?.status === 'revealing'"
                :game-id="gameId"
                :round="round"
                :chains="chains"
                :participants="participants"
                :my-id="myId"
                :is-organizer="isOrganizer"
                :connected-count="connectedCount"
                :read-only="readOnly"
                :advance-reveal="advanceReveal"
                :jump-reveal="jumpReveal"
                :next-round="nextRound"
                :report-step="reportStep"
                :request-end="() => emit('requestEnd')"
            />

            <div
                v-if="showsChat"
                class="flex min-h-0 flex-col"
                :class="
                    isTyping
                        ? 'shrink-0'
                        : 'max-h-48 min-h-36 shrink-0 landscape:max-h-none landscape:w-64 sm:landscape:w-80'
                "
            >
                <GameRoomChat
                    :lines="lines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="chatFieldLabel"
                    :send="send"
                    :read-only="readOnly"
                    :hide-lines="isTyping"
                    @typing-change="isTyping = $event"
                />
            </div>
        </div>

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
