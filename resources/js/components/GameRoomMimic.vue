<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import GameRoomRanking from '@/components/GameRoomRanking.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import type { RoomLine } from '@/composables/useGameRoom';
import { focusRingClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { MIMIC_CLUE_MAX_LENGTH } from '@/lib/games';
import type { GameMimicRound, GamePlayParticipant } from '@/types/models';

/**
 * Mobile-first Mimic room screen matching Guessing, Telephone and Impostor:
 * - Compact borderless top bar with `GameRoomControls` (timer, rules, ranking, pause, end, leave).
 * - Pause: full-height chat + ranking sidebar on right (sm:landscape).
 * - Active round: word grid panel beside (or above in portrait) the ranking sidebar + inline room chat,
 *   opening a translucent chat modal when focusing the input in portrait or clicking expand.
 */
const props = defineProps<{
    round: GameMimicRound | null;
    myRole: 'mimic' | 'insider' | null;
    myVote: string | null;
    myId: string;
    myVotes: string[];
    participants: GamePlayParticipant[];
    lines: RoomLine[];
    isOrganizer: boolean;
    isPaused: boolean;
    secondsLeft: number | null;
    watching?: boolean;
    readOnly?: boolean;
    send: (text: string) => Promise<unknown>;
    submitClue: (text: string) => Promise<void>;
    vote: (accusedId: string) => Promise<void>;
    submitGuess: (wordIndex: number) => Promise<void>;
    nextRound: () => Promise<void>;
}>();

const emit = defineEmits<{
    openRules: [];
    togglePause: [];
    requestEnd: [];
    leave: [];
}>();

const { t } = useI18n();
const chatDraft = ref('');
const sendMode = ref<'clue' | 'chat'>('clue');
const isBusy = ref(false);
const isRankingOpen = ref(false);
const isChatOpen = ref(false);
const focusChatInput = ref(false);
const modalChatRef = ref<InstanceType<typeof GameRoomChat> | null>(null);
const pausedChatRef = ref<InstanceType<typeof GameRoomChat> | null>(null);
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

async function run(action: () => Promise<void>): Promise<void> {
    if (isBusy.value) {
        return;
    }
    isBusy.value = true;
    try {
        await action();
    } finally {
        isBusy.value = false;
    }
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
                (props.round.status === 'giving_clues' || props.round.status === 'voting' || props.round.status === 'guessing') &&
                (props.secondsLeft ?? 99) <= 10,
        ),
);

const isMyTurn = computed(
    () => !props.isPaused && props.round?.status === 'giving_clues' && props.round.current_speaker_id === props.myId && props.myId !== '',
);
const isSendingClue = computed(() => isMyTurn.value && sendMode.value === 'clue');
const chatFieldLabel = computed(() => {
    if (props.watching) {
        return t('room.chat.toEveryone');
    }

    return isSendingClue.value ? t('room.mimic.cluePlaceholder') : t('room.chat.message');
});
const chatMaxLength = computed(() => (isSendingClue.value ? MIMIC_CLUE_MAX_LENGTH : undefined));

const stepKey = computed(() => `${props.round?.id ?? ''}:${props.round?.status ?? ''}:${props.isPaused ? '1' : '0'}`);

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

watch(isMyTurn, (mine) => {
    if (mine) {
        sendMode.value = 'clue';
    }
});

async function sendOrClue(text: string): Promise<unknown> {
    if (isSendingClue.value) {
        await props.submitClue(text);

        return;
    }

    return props.send(text);
}

function toggleSendMode(): void {
    sendMode.value = sendMode.value === 'clue' ? 'chat' : 'clue';
}
const canVote = computed(() => !props.isPaused && props.round?.status === 'voting' && props.myRole !== null);
const canGuess = computed(() => !props.isPaused && props.round?.status === 'guessing' && props.myRole === 'mimic');

const roundPlayers = computed(() =>
    (props.round?.player_ids ?? [])
        .map((id) => props.participants.find((p) => p.id === id))
        .filter((p): p is GamePlayParticipant => p !== undefined),
);

function nameOf(userId: string | null): string {
    return userId ? (props.participants.find((p) => p.id === userId)?.name ?? '') : '';
}

const gridColsClass = computed(() =>
    (props.round?.grid_words.length ?? 16) <= 9 ? 'grid-cols-3' : 'grid-cols-3 sm:grid-cols-4',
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
                <button
                    v-else-if="isOrganizer && round?.status === 'revealing'"
                    type="button"
                    :class="[primaryButtonClass, 'h-9 shrink-0 px-3! py-0! text-xs! sm:text-sm!']"
                    :disabled="isBusy"
                    @click="run(() => nextRound())"
                >
                    <AppIcon name="play" class="size-4!" />
                    <span>{{ $t('room.mimic.nextRound') }}</span>
                </button>
                <template v-else-if="round">
                    <span class="shrink-0 text-sm font-semibold">{{ $t('room.mimic.round', { n: round.number }) }}</span>
                    <span v-if="round.status === 'giving_clues'" class="truncate text-xs text-zinc-500 sm:text-sm dark:text-zinc-400">
                        {{ $t('room.mimic.lap', { current: round.current_lap, total: round.total_laps }) }}
                    </span>
                    <span v-else-if="round.status === 'voting'" class="truncate text-xs text-zinc-500 sm:text-sm dark:text-zinc-400">
                        {{ $t('room.mimic.votesCount', { count: round.votes_count, total: roundPlayers.length }) }}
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

        <!-- Pause: full-height chat + players sidebar on right (sm:landscape) -->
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
                        :is-organizer="isOrganizer"
                        :my-votes="myVotes"
                    />
                </div>
            </aside>
        </div>

        <!-- Active round -->
        <div v-else-if="round" class="flex min-h-0 flex-1 flex-col gap-2 sm:landscape:flex-row">
            <section class="flex min-h-0 min-w-0 flex-col gap-2 overflow-hidden rounded-xl border border-zinc-200 bg-white p-2 sm:p-3 portrait:max-h-[calc(100%-8.25rem)] portrait:shrink-0 landscape:flex-1 dark:border-zinc-800 dark:bg-zinc-900">
                <!-- Role / outcome strip -->
                <div class="flex shrink-0 items-center justify-between gap-2 px-0.5 py-0.5 sm:px-1">
                    <div class="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2 gap-y-0 text-xs sm:text-sm">
                        <template v-if="round.status === 'revealing'">
                            <span v-if="round.outcome" class="font-semibold text-brand-700 dark:text-brand-300">
                                {{ $t(`room.mimic.outcomes.${round.outcome}`) }}
                            </span>
                            <span class="text-zinc-600 dark:text-zinc-400">
                                {{ $t('room.mimic.mimicWas', { name: nameOf(round.mimic_id) }) }}
                                · {{ $t('room.mimic.secretWord') }}: <strong class="text-zinc-900 dark:text-zinc-100">{{ round.secret_word }}</strong>
                            </span>
                        </template>
                        <template v-else-if="round.status === 'guessing'">
                            <span class="font-semibold text-amber-700 dark:text-amber-400">
                                {{
                                    canGuess
                                        ? $t('room.mimic.guessingPrompt')
                                        : $t('room.mimic.waitingMimicGuess', { name: nameOf(round.mimic_id) })
                                }}
                            </span>
                        </template>
                        <template v-else-if="myRole === 'mimic'">
                            <span class="font-semibold text-amber-700 dark:text-amber-400">
                                {{ $t('room.mimic.roleHintMimic') }}
                            </span>
                        </template>
                        <template v-else-if="myRole === 'insider'">
                            <span class="font-semibold text-emerald-700 dark:text-emerald-400">
                                {{ $t('room.mimic.roleHintInsider') }}
                            </span>
                        </template>
                    </div>
                    <span
                        v-if="myRole"
                        class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold"
                        :class="
                            myRole === 'mimic'
                                ? 'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200'
                                : 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200'
                        "
                    >
                        {{ $t(`room.mimic.roles.${myRole}`) }}
                    </span>
                </div>

                <!-- Scrollable body inside the main card -->
                <div class="flex min-h-0 flex-1 flex-col gap-2.5 overflow-y-auto px-0.5">
                    <!-- Word Grid -->
                    <div class="grid gap-1.5 sm:gap-2" :class="gridColsClass">
                        <button
                            v-for="(word, idx) in round.grid_words"
                            :key="`${idx}-${word.name}`"
                            type="button"
                            :disabled="!canGuess || isBusy"
                            class="flex min-h-12 flex-col items-center justify-center rounded-xl border px-2 py-2 text-center transition-colors disabled:cursor-default sm:min-h-14 sm:py-3"
                            :class="[
                                round.secret_word_index === idx
                                    ? 'border-emerald-500 bg-emerald-50 font-bold text-emerald-900 dark:border-emerald-400 dark:bg-emerald-950/50 dark:text-emerald-100'
                                    : round.mimic_guess_index === idx && round.status === 'revealing'
                                      ? 'border-red-400 bg-red-50 text-red-900 dark:border-red-700 dark:bg-red-950/40 dark:text-red-200'
                                      : canGuess
                                        ? 'border-zinc-300 bg-zinc-50 hover:border-amber-500 hover:bg-amber-50 dark:border-zinc-700 dark:bg-zinc-800 dark:hover:border-amber-400'
                                        : 'border-zinc-200 bg-zinc-50 text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800/70 dark:text-zinc-100',
                            ]"
                            @click="canGuess && run(() => submitGuess(idx))"
                        >
                            <span class="text-xs font-medium sm:text-sm">{{ word.name }}</span>
                            <span v-if="word.word_group_name" class="mt-0.5 text-[10px] text-zinc-500 dark:text-zinc-400">
                                {{ word.word_group_name }}
                            </span>
                        </button>
                    </div>

                    <!-- Clue Trail -->
                    <div v-if="round.clues.length > 0" class="flex flex-wrap items-center gap-1.5">
                        <span class="text-[11px] font-semibold uppercase tracking-wide text-zinc-500">{{ $t('room.mimic.cluesTitle') }}</span>
                        <span
                            v-for="clue in round.clues"
                            :key="clue.id"
                            class="rounded-lg border border-zinc-200 bg-zinc-50 px-2 py-0.5 text-xs sm:text-sm dark:border-zinc-700 dark:bg-zinc-800"
                        >
                            <span class="text-zinc-500 dark:text-zinc-400">{{ nameOf(clue.author_id) }}:</span>
                            <strong class="ml-1">{{ clue.text }}</strong>
                        </span>
                    </div>
                </div>

                <!-- Action footer: clue turn status or voting -->
                <div v-if="round.status === 'giving_clues'" class="shrink-0 border-t border-zinc-100 pt-2 dark:border-zinc-800">
                    <p
                        class="py-1 text-center text-xs font-medium"
                        :class="isMyTurn ? 'text-brand-700 dark:text-brand-300' : 'text-zinc-600 dark:text-zinc-400'"
                    >
                        {{ isMyTurn ? $t('room.mimic.yourTurnClueInChat') : $t('room.mimic.waitingClue', { name: nameOf(round.current_speaker_id) }) }}
                    </p>
                </div>

                <div v-else-if="round.status === 'voting'" class="flex shrink-0 flex-wrap items-center justify-center gap-1.5 border-t border-zinc-100 pt-2 dark:border-zinc-800">
                    <span class="mr-1 text-xs font-medium text-zinc-600 dark:text-zinc-400">{{ $t('room.mimic.votingPrompt') }}</span>
                    <button
                        v-for="player in roundPlayers.filter((p) => p.id !== myId)"
                        :key="player.id"
                        type="button"
                        :disabled="!canVote || isBusy"
                        :class="[myVote === player.id ? primaryButtonClass : secondaryButtonClass, 'h-8 px-2.5! py-0! text-xs!']"
                        @click="run(() => vote(player.id))"
                    >
                        {{ player.name }}
                    </button>
                </div>
            </section>

            <!-- Right column: players (sm:landscape) + chat -->
            <div class="flex min-h-0 flex-1 flex-col gap-2 sm:landscape:w-80 sm:landscape:flex-none sm:landscape:shrink-0 xl:landscape:w-[28rem]">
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
                            :is-organizer="isOrganizer"
                            :my-votes="myVotes"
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
                    :accent="isSendingClue"
                    :send="sendOrClue"
                    :read-only="isChatReadOnly"
                    :expandable="!isChatReadOnly"
                    @expand="openChat(false)"
                    @focus-input="() => { if (isPortrait) { openChat(true); } }"
                >
                    <template v-if="isMyTurn" #input-prefix>
                        <button
                            type="button"
                            class="flex size-9 shrink-0 items-center justify-center rounded-full border transition-colors"
                            :class="[
                                focusRingClass,
                                isSendingClue
                                    ? 'border-brand-500 bg-brand-600 text-white dark:border-brand-400 dark:bg-brand-500'
                                    : 'border-zinc-300 bg-white text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800',
                            ]"
                            :aria-label="$t('room.mimic.toggleModeLabel')"
                            :title="$t(isSendingClue ? 'room.mimic.modeClue' : 'room.mimic.modeChat')"
                            :aria-pressed="isSendingClue"
                            @pointerdown.prevent
                            @click="toggleSendMode"
                        >
                            <AppIcon :name="isSendingClue ? 'clue' : 'chat'" class="size-4!" />
                        </button>
                    </template>
                </GameRoomChat>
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
                    v-model:draft="chatDraft"
                    :lines="lines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="chatFieldLabel"
                    :max-length="chatMaxLength"
                    :accent="isSendingClue"
                    :send="sendOrClue"
                    :read-only="isChatReadOnly"
                    :autofocus="focusChatInput"
                    is-borderless
                >
                    <template v-if="isMyTurn" #input-prefix>
                        <button
                            type="button"
                            class="flex size-9 shrink-0 items-center justify-center rounded-full border transition-colors"
                            :class="[
                                focusRingClass,
                                isSendingClue
                                    ? 'border-brand-500 bg-brand-600 text-white dark:border-brand-400 dark:bg-brand-500'
                                    : 'border-zinc-300 bg-white text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800',
                            ]"
                            :aria-label="$t('room.mimic.toggleModeLabel')"
                            :title="$t(isSendingClue ? 'room.mimic.modeClue' : 'room.mimic.modeChat')"
                            :aria-pressed="isSendingClue"
                            @pointerdown.prevent
                            @click="toggleSendMode"
                        >
                            <AppIcon :name="isSendingClue ? 'clue' : 'chat'" class="size-4!" />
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
                :is-organizer="isOrganizer"
                :my-votes="myVotes"
            />
        </ModalDialog>
    </main>
</template>
