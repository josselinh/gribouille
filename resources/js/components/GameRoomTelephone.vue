<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import GameRoomRanking from '@/components/GameRoomRanking.vue';
import GameRoomTelephonePlay from '@/components/GameRoomTelephonePlay.vue';
import GameRoomTelephoneReveal from '@/components/GameRoomTelephoneReveal.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import type { RoomLine } from '@/composables/useGameRoom';
import { focusRingClass, primaryButtonClass } from '@/lib/buttons';
import { TELEPHONE_DESCRIPTION_MAX_LENGTH } from '@/lib/games';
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
    voteStep?: (stepId: string, value: 'up' | 'down') => Promise<void>;
}>();

const emit = defineEmits<{
    openRules: [];
    togglePause: [];
    requestEnd: [];
    moderate: [participant: GamePlayParticipant];
    excludeSpectator: [spectator: GamePlaySpectator];
    leave: [];
}>();

const { t } = useI18n();
const playRef = ref<InstanceType<typeof GameRoomTelephonePlay> | null>(null);
const isRankingOpen = ref(false);
const isChatOpen = ref(false);
const chatDraft = ref('');
const sendMode = ref<'describe' | 'chat'>('describe');
const focusChatInput = ref(false);
const modalChatRef = ref<InstanceType<typeof GameRoomChat> | null>(null);
const pausedChatRef = ref<InstanceType<typeof GameRoomChat> | null>(null);
let ignoreFocusUntil = 0;
let autoSubmittedStepId: string | null = null;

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
    const showsTimer = props.round?.status === 'playing' || (props.round?.status === 'revealing' && !props.round.is_reveal_complete);
    if (props.secondsLeft === null || !showsTimer) {
        return null;
    }

    return `${Math.floor(props.secondsLeft / 60)}:${String(props.secondsLeft % 60).padStart(2, '0')}`;
});
const isLastSeconds = computed(() => {
    const showsTimer = props.round?.status === 'playing' || (props.round?.status === 'revealing' && !props.round.is_reveal_complete);

    return showsTimer && (props.secondsLeft ?? 99) <= 10;
});
const showsChat = true;
const isDescribing = computed(
    () =>
        !props.watching &&
        !props.readOnly &&
        props.round?.status === 'playing' &&
        props.myStep?.kind === 'describe' &&
        !props.myStep.is_ready &&
        !props.isPaused,
);
const isSendingDescription = computed(() => isDescribing.value && sendMode.value === 'describe');
const chatFieldLabel = computed(() => {
    if (props.watching) {
        return t('room.chat.toEveryone');
    }

    return isSendingDescription.value ? t('room.telephone.describePlaceholder') : t('room.chat.message');
});
const chatMaxLength = computed(() => (isSendingDescription.value ? TELEPHONE_DESCRIPTION_MAX_LENGTH : undefined));

async function sendOrDescribe(text: string): Promise<unknown> {
    if (isSendingDescription.value) {
        await props.submitStep({ description: text, ready: true });

        return;
    }

    return props.send(text);
}

function toggleSendMode(): void {
    sendMode.value = sendMode.value === 'describe' ? 'chat' : 'describe';
}

watch(isDescribing, (describing) => {
    if (describing) {
        sendMode.value = 'describe';
    }
});

watch(
    () => props.myStep?.id,
    () => {
        autoSubmittedStepId = null;
        sendMode.value = 'describe';
    },
);

const stepKey = computed(
    () =>
        `${props.round?.id ?? ''}:${props.round?.status ?? ''}:${props.round?.current_step ?? ''}:${props.round?.reveal_chain_index ?? ''}:${props.round?.reveal_step_number ?? ''}:${props.isPaused ? '1' : '0'}`,
);

watch(stepKey, () => {
    if (isChatOpen.value && (props.isPaused || !modalChatRef.value?.isInputFocused())) {
        closeChat();
    }
});

watch(
    () => props.isPaused,
    (paused, wasPaused) => {
        if (paused && isChatOpen.value) {
            closeChat();
        } else if (wasPaused && !paused && isPortrait.value && !isChatReadOnly.value && pausedChatRef.value?.isInputFocused()) {
            openChat(true);
        }
    },
);

watch(
    () => props.secondsLeft,
    async (seconds) => {
        const step = props.myStep;
        if (!step || !isSendingDescription.value || seconds !== 0 || autoSubmittedStepId === step.id) {
            return;
        }
        const trimmed = chatDraft.value.trim();
        if (trimmed === '') {
            return;
        }
        autoSubmittedStepId = step.id;
        try {
            await props.submitStep({ description: trimmed, ready: true });
            chatDraft.value = '';
        } catch {
            // The server timer advances even if this request fails.
        }
    },
);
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
                <template v-else-if="round?.status === 'revealing'">
                    <span class="shrink-0 text-sm font-semibold">{{ $t('room.telephone.round', { n: round.number }) }}</span>
                    <span class="truncate text-xs text-zinc-500 sm:text-sm dark:text-zinc-400">
                        {{ $t('room.telephone.revealTitle') }}
                    </span>
                </template>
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

        <!-- Body -->
        <div v-if="isPaused" class="flex min-h-0 w-full flex-1 gap-2">
            <GameRoomChat
                ref="pausedChatRef"
                v-model:draft="chatDraft"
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

        <div v-else class="flex min-h-0 flex-1 flex-col gap-2 sm:landscape:flex-row">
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
                :read-only="isChatReadOnly"
                :advance-reveal="advanceReveal"
                :jump-reveal="jumpReveal"
                :next-round="nextRound"
                :report-step="reportStep"
                :vote-step="voteStep"
                :request-end="() => emit('requestEnd')"
            />

            <div
                v-if="showsChat"
                class="flex min-h-0 flex-1 flex-col gap-2 sm:landscape:w-80 sm:landscape:flex-none sm:landscape:shrink-0 xl:landscape:w-[28rem]"
            >
                <aside class="hidden max-h-[42%] shrink-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white sm:landscape:flex dark:border-zinc-800 dark:bg-zinc-900">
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
                    v-model:draft="chatDraft"
                    :lines="lines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="chatFieldLabel"
                    :max-length="chatMaxLength"
                    :accent="isSendingDescription"
                    :send="sendOrDescribe"
                    :read-only="isChatReadOnly"
                    :expandable="!isChatReadOnly"
                    @expand="openChat(false)"
                    @focus-input="() => { if (isPortrait) { openChat(true); } }"
                >
                    <template v-if="isDescribing" #input-prefix>
                        <button
                            type="button"
                            class="flex size-9 shrink-0 items-center justify-center rounded-full border transition-colors"
                            :class="[
                                focusRingClass,
                                isSendingDescription
                                    ? 'border-brand-500 bg-brand-600 text-white dark:border-brand-400 dark:bg-brand-500'
                                    : 'border-zinc-300 bg-white text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800',
                            ]"
                            :aria-label="$t('room.telephone.toggleModeLabel')"
                            :title="$t(isSendingDescription ? 'room.telephone.modeDescribe' : 'room.mimic.modeChat')"
                            :aria-pressed="isSendingDescription"
                            @pointerdown.prevent
                            @click="toggleSendMode"
                        >
                            <AppIcon :name="isSendingDescription ? 'manage' : 'chat'" class="size-4!" />
                        </button>
                    </template>
                </GameRoomChat>
            </div>

            <aside
                v-else
                class="hidden w-80 shrink-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white sm:landscape:flex xl:w-[28rem] dark:border-zinc-800 dark:bg-zinc-900"
            >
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
                    v-model:draft="chatDraft"
                    :lines="lines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="chatFieldLabel"
                    :max-length="chatMaxLength"
                    :accent="isSendingDescription"
                    :send="sendOrDescribe"
                    :read-only="isChatReadOnly"
                    :autofocus="focusChatInput"
                    is-borderless
                >
                    <template v-if="isDescribing" #input-prefix>
                        <button
                            type="button"
                            class="flex size-9 shrink-0 items-center justify-center rounded-full border transition-colors"
                            :class="[
                                focusRingClass,
                                isSendingDescription
                                    ? 'border-brand-500 bg-brand-600 text-white dark:border-brand-400 dark:bg-brand-500'
                                    : 'border-zinc-300 bg-white text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800',
                            ]"
                            :aria-label="$t('room.telephone.toggleModeLabel')"
                            :title="$t(isSendingDescription ? 'room.telephone.modeDescribe' : 'room.mimic.modeChat')"
                            :aria-pressed="isSendingDescription"
                            @pointerdown.prevent
                            @click="toggleSendMode"
                        >
                            <AppIcon :name="isSendingDescription ? 'manage' : 'chat'" class="size-4!" />
                        </button>
                    </template>
                </GameRoomChat>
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
