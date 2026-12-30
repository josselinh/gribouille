<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import GameRoomTeamPlayers from '@/components/GameRoomTeamPlayers.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import type { RoomLine } from '@/composables/useGameRoom';
import { focusRingClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { SPYGRID_CLUE_MAX_LENGTH } from '@/lib/games';
import type { GameSpygridCard, GameSpygridRound, GamePlayParticipant, GamePlaySpectator, GameTeam } from '@/types/models';

/**
 * Mobile-first Spygrid room screen matching Guessing, Telephone, Impostor and Mimic:
 * - Compact borderless top bar with `GameRoomControls`.
 * - Spymaster enters their clue word + count directly in the chat bar (number selector in `#input-prefix`).
 * - Chat always visible in portrait and landscape, opening the translucent modal on input focus / expand.
 */
const props = defineProps<{
    round: GameSpygridRound | null;
    teamAScore: number;
    teamBScore: number;
    teamARemaining: number;
    teamBRemaining: number;
    myId: string;
    myRole: 'spymaster' | 'operative' | null;
    myTeam: GameTeam | null;
    participants: GamePlayParticipant[];
    spectators?: GamePlaySpectator[];
    myVotes?: string[];
    lines: RoomLine[];
    isOrganizer: boolean;
    isPaused: boolean;
    secondsLeft: number | null;
    watching?: boolean;
    readOnly?: boolean;
    send: (text: string) => Promise<unknown>;
    submitClue: (word: string, count: number) => Promise<void>;
    guessCard: (cardIndex: number) => Promise<void>;
    endTurn: () => Promise<void>;
    nextRound: () => Promise<void>;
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
const chatDraft = ref('');
const clueCount = ref(1);
const isBusy = ref(false);
const isChatOpen = ref(false);
const isPlayersOpen = ref(false);
const focusChatInput = ref(false);

function roleOf(participant: GamePlayParticipant): string | null {
    if (!props.round || !participant.team) {
        return null;
    }
    if (participant.id === props.round.team_a_spymaster_id || participant.id === props.round.team_b_spymaster_id) {
        return t('room.spygrid.roles.spymaster');
    }

    return t('room.spygrid.roles.operative');
}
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
                (props.round.status === 'giving_clue' || props.round.status === 'guessing') &&
                (props.secondsLeft ?? 99) <= 10,
        ),
);

const isActiveSpymaster = computed(
    () =>
        !props.isPaused &&
        !props.watching &&
        !props.readOnly &&
        props.round?.status === 'giving_clue' &&
        props.myRole === 'spymaster' &&
        props.myTeam === props.round.current_team,
);
const isActiveOperative = computed(
    () =>
        !props.isPaused &&
        props.round?.status === 'guessing' &&
        props.myRole === 'operative' &&
        props.myTeam === props.round.current_team,
);
const isSpymasterMuted = computed(
    () => props.myRole === 'spymaster' && props.round?.status !== 'revealing' && !isActiveSpymaster.value,
);
const isChatReadOnly = computed(() => Boolean(props.readOnly || props.watching || isSpymasterMuted.value));
const chatFieldLabel = computed(() => {
    if (props.watching) {
        return t('room.chat.toEveryone');
    }

    return isActiveSpymaster.value ? t('room.spygrid.cluePlaceholder') : t('room.chat.message');
});
const chatMaxLength = computed(() => (isActiveSpymaster.value ? SPYGRID_CLUE_MAX_LENGTH : undefined));
const stepKey = computed(
    () => `${props.round?.id ?? ''}:${props.round?.status ?? ''}:${props.round?.current_team ?? ''}:${props.isPaused ? '1' : '0'}`,
);

watch(stepKey, () => {
    if (isChatOpen.value && (props.isPaused || isChatReadOnly.value || !modalChatRef.value?.isInputFocused())) {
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

async function sendOrClue(text: string): Promise<unknown> {
    if (isActiveSpymaster.value) {
        await props.submitClue(text, clueCount.value);

        return;
    }

    return props.send(text);
}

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

const gridColsClass = computed(() =>
    (props.round?.cards.length ?? 25) <= 16 ? 'grid-cols-4' : 'grid-cols-4 sm:grid-cols-5',
);

function cardClass(card: GameSpygridCard): string {
    if (card.revealed || props.round?.status === 'revealing') {
        if (card.kind === 'a') {
            return 'border-blue-600 bg-blue-600 text-white';
        }
        if (card.kind === 'b') {
            return 'border-rose-600 bg-rose-600 text-white';
        }
        if (card.kind === 'assassin') {
            return 'border-zinc-900 bg-zinc-900 text-amber-300 dark:border-zinc-100 dark:bg-black';
        }

        return 'border-stone-300 bg-stone-200 text-stone-700 dark:border-stone-700 dark:bg-stone-800 dark:text-stone-300';
    }

    // Spymaster unrevealed key hint.
    if (card.kind === 'a') {
        return 'border-blue-400 bg-blue-50 text-blue-900 dark:border-blue-600 dark:bg-blue-950/40 dark:text-blue-100';
    }
    if (card.kind === 'b') {
        return 'border-rose-400 bg-rose-50 text-rose-900 dark:border-rose-600 dark:bg-rose-950/40 dark:text-rose-100';
    }
    if (card.kind === 'assassin') {
        return 'border-zinc-800 bg-zinc-200 text-zinc-900 dark:border-amber-400 dark:bg-zinc-900 dark:text-amber-300';
    }

    if (isActiveOperative.value) {
        return 'border-zinc-300 bg-white text-zinc-900 hover:border-brand-500 hover:bg-brand-50 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100 dark:hover:border-brand-400';
    }

    return 'border-zinc-200 bg-white text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800/80 dark:text-zinc-100';
}
</script>

<template>
    <main class="relative flex min-h-0 w-full flex-1 flex-col gap-1.5 overflow-hidden px-2 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))] sm:px-4 sm:pt-2 sm:pb-3">
        <!-- Compact top bar -->
        <div class="flex min-h-9 shrink-0 items-center justify-between gap-2">
            <div class="flex min-w-0 flex-1 items-center gap-2 text-xs sm:text-sm" aria-live="polite">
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
                    <span>{{ $t('room.spygrid.nextRound') }}</span>
                </button>
                <template v-else>
                    <span class="rounded-lg bg-blue-50 px-2 py-0.5 font-bold text-blue-700 tabular-nums dark:bg-blue-950/50 dark:text-blue-300">
                        A: {{ teamARemaining }}
                    </span>
                    <span class="text-xs font-semibold text-zinc-400 tabular-nums">{{ teamAScore }}–{{ teamBScore }}</span>
                    <span class="rounded-lg bg-rose-50 px-2 py-0.5 font-bold text-rose-700 tabular-nums dark:bg-rose-950/50 dark:text-rose-300">
                        B: {{ teamBRemaining }}
                    </span>
                </template>
            </div>

            <div class="flex shrink-0 items-center gap-1">
                <GameRoomControls
                    :timer="timer"
                    :is-last-seconds="isLastSeconds"
                    shows-rules
                    shows-players
                    :can-pause="isOrganizer"
                    :is-paused="isPaused"
                    :can-end="isOrganizer"
                    can-leave
                    @open-rules="emit('openRules')"
                    @open-players="isPlayersOpen = true"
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
                :field-label="$t('room.chat.message')"
                :send="send"
                :read-only="readOnly || watching"
            />
            <aside class="hidden w-80 shrink-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white sm:landscape:flex xl:w-[28rem] dark:border-zinc-800 dark:bg-zinc-900">
                <div class="shrink-0 border-b border-zinc-100 px-3 py-2.5 dark:border-zinc-800">
                    <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $t('room.players.title') }}</h2>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto px-3 py-2">
                    <GameRoomTeamPlayers
                        :participants="participants"
                        :spectators="spectators"
                        :my-id="myId"
                        :team-a-score="teamAScore"
                        :team-b-score="teamBScore"
                        :role-of="roleOf"
                        :can-moderate="!watching"
                        :is-organizer="isOrganizer"
                        :my-votes="myVotes"
                        @moderate="(p) => emit('moderate', p)"
                        @exclude-spectator="(s) => emit('excludeSpectator', s)"
                    />
                </div>
            </aside>
        </div>

        <div v-else-if="round" class="flex min-h-0 flex-1 flex-col gap-2 sm:landscape:flex-row">
            <section class="flex min-h-0 min-w-0 flex-col gap-2 overflow-hidden rounded-xl border border-zinc-200 bg-white p-2 sm:p-3 portrait:max-h-[calc(100%-8.25rem)] portrait:shrink-0 landscape:flex-1 dark:border-zinc-800 dark:bg-zinc-900">
                <!-- Status / Clue Banner -->
                <div
                    v-if="round.status === 'revealing' && round.outcome"
                    class="shrink-0 rounded-lg bg-zinc-50 px-3 py-1.5 text-center text-sm font-bold dark:bg-zinc-800/60"
                >
                    {{ $t(`room.spygrid.outcomes.${round.outcome}`) }}
                </div>

                <div
                    v-else-if="round.status === 'guessing' && round.current_clue_word"
                    class="flex shrink-0 flex-wrap items-center justify-between gap-2 rounded-lg border px-2.5 py-1.5"
                    :class="
                        round.current_team === 'a'
                            ? 'border-blue-300 bg-blue-50 dark:border-blue-800 dark:bg-blue-950/40'
                            : 'border-rose-300 bg-rose-50 dark:border-rose-800 dark:bg-rose-950/40'
                    "
                >
                    <div class="flex items-center gap-2 text-xs sm:text-sm">
                        <strong class="uppercase">{{ $t('room.spygrid.clueDisplay', { word: round.current_clue_word, count: round.current_clue_count }) }}</strong>
                        <span class="text-xs text-zinc-600 dark:text-zinc-300">
                            {{
                                round.guesses_remaining === null
                                    ? $t('room.spygrid.guessesUnlimited')
                                    : $t('room.spygrid.guessesLeft', round.guesses_remaining)
                            }}
                        </span>
                    </div>
                    <button
                        v-if="isActiveOperative && round.guesses_made_this_turn >= 1"
                        type="button"
                        :disabled="isBusy"
                        :class="[secondaryButtonClass, 'h-7 px-2.5! py-0! text-xs!']"
                        @click="run(() => endTurn())"
                    >
                        {{ $t('room.spygrid.endTurn') }}
                    </button>
                </div>

                <p
                    v-else-if="isActiveSpymaster"
                    class="shrink-0 rounded-lg bg-brand-50 px-3 py-1.5 text-center text-xs font-medium text-brand-800 dark:bg-brand-950/40 dark:text-brand-200"
                >
                    {{ $t('room.spygrid.cluePlaceholder') }}
                </p>

                <p v-else class="shrink-0 rounded-lg bg-zinc-100 px-3 py-1.5 text-center text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">
                    {{
                        round.status === 'giving_clue'
                            ? $t('room.spygrid.waitingClue', { team: $t(round.current_team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB') })
                            : $t('room.spygrid.waitingGuesses', { team: $t(round.current_team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB') })
                    }}
                </p>

                <!-- Scrollable Card Grid + History -->
                <div class="flex min-h-0 flex-1 flex-col gap-2 overflow-y-auto px-0.5">
                    <div class="grid gap-1.5 sm:gap-2" :class="gridColsClass">
                        <button
                            v-for="card in round.cards"
                            :key="card.index"
                            type="button"
                            :disabled="!isActiveOperative || card.revealed || isBusy"
                            class="flex min-h-12 flex-col items-center justify-center rounded-lg border-2 px-1 py-1.5 text-center text-[11px] font-semibold uppercase tracking-wide transition-colors disabled:cursor-default sm:min-h-14 sm:px-1.5 sm:py-2 sm:text-sm"
                            :class="cardClass(card)"
                            @click="isActiveOperative && !card.revealed && run(() => guessCard(card.index))"
                        >
                            <span class="break-words">{{ card.word }}</span>
                            <span v-if="card.kind === 'assassin' && (card.revealed || myRole === 'spymaster' || round.status === 'revealing')" class="mt-0.5 text-[10px] font-bold">
                                ✕
                            </span>
                        </button>
                    </div>

                    <div v-if="round.clue_history.length > 0" class="flex flex-wrap items-center gap-1.5">
                        <span class="text-[11px] font-semibold uppercase tracking-wide text-zinc-500">{{ $t('room.spygrid.historyTitle') }}</span>
                        <span
                            v-for="(entry, idx) in round.clue_history"
                            :key="idx"
                            class="rounded-md px-2 py-0.5 text-xs font-medium"
                            :class="
                                entry.team === 'a'
                                    ? 'bg-blue-100 text-blue-800 dark:bg-blue-950/50 dark:text-blue-200'
                                    : 'bg-rose-100 text-rose-800 dark:bg-rose-950/50 dark:text-rose-200'
                            "
                        >
                            {{ entry.word }} · {{ entry.count }}
                        </span>
                    </div>
                </div>
            </section>

            <!-- Right column / portrait bottom chat -->
            <div class="flex min-h-0 flex-1 flex-col gap-2 sm:landscape:w-80 sm:landscape:flex-none sm:landscape:shrink-0 xl:landscape:w-[28rem]">
                <aside class="hidden max-h-[42%] shrink-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white sm:landscape:flex dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="shrink-0 border-b border-zinc-100 px-3 py-2 dark:border-zinc-800">
                        <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $t('room.players.title') }}</h2>
                    </div>
                    <div class="min-h-0 flex-1 overflow-y-auto px-3 py-2">
                        <GameRoomTeamPlayers
                            :participants="participants"
                            :spectators="spectators"
                            :my-id="myId"
                            :team-a-score="teamAScore"
                            :team-b-score="teamBScore"
                            :role-of="roleOf"
                            :can-moderate="!watching"
                            :is-organizer="isOrganizer"
                            :my-votes="myVotes"
                            @moderate="(p) => emit('moderate', p)"
                            @exclude-spectator="(s) => emit('excludeSpectator', s)"
                        />
                    </div>
                </aside>
                <p v-if="isSpymasterMuted" class="shrink-0 text-center text-[11px] text-zinc-500 dark:text-zinc-400">
                    {{ $t('room.spygrid.spymasterChatMuted') }}
                </p>
                <GameRoomChat
                    v-model:draft="chatDraft"
                    :lines="lines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="chatFieldLabel"
                    :max-length="chatMaxLength"
                    :accent="isActiveSpymaster"
                    :send="sendOrClue"
                    :read-only="isChatReadOnly"
                    :expandable="!isChatReadOnly"
                    @expand="openChat(false)"
                    @focus-input="() => { if (isPortrait) { openChat(true); } }"
                >
                    <template v-if="isActiveSpymaster" #input-prefix>
                        <select
                            v-model.number="clueCount"
                            class="h-9 shrink-0 rounded-full border border-brand-400 bg-white px-2.5 text-xs font-semibold tabular-nums text-zinc-900 dark:border-brand-500 dark:bg-zinc-950 dark:text-zinc-100"
                            :class="focusRingClass"
                            @pointerdown.stop
                        >
                            <option v-for="n in 10" :key="n - 1" :value="n - 1">{{ n - 1 }}</option>
                        </select>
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
                    :accent="isActiveSpymaster"
                    :send="sendOrClue"
                    :read-only="isChatReadOnly"
                    :autofocus="focusChatInput"
                    is-borderless
                >
                    <template v-if="isActiveSpymaster" #input-prefix>
                        <select
                            v-model.number="clueCount"
                            class="h-9 shrink-0 rounded-full border border-brand-400 bg-white px-2.5 text-xs font-semibold tabular-nums text-zinc-900 dark:border-brand-500 dark:bg-zinc-950 dark:text-zinc-100"
                            :class="focusRingClass"
                        >
                            <option v-for="n in 10" :key="n - 1" :value="n - 1">{{ n - 1 }}</option>
                        </select>
                    </template>
                </GameRoomChat>
            </div>
        </ModalDialog>

        <!-- Players & teams modal -->
        <ModalDialog v-model:open="isPlayersOpen" :title="$t('room.players.title')">
            <template #title-end>
                <button
                    type="button"
                    class="-m-1 shrink-0 rounded-lg p-1.5 text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                    :class="focusRingClass"
                    :aria-label="$t('common.close')"
                    @click="isPlayersOpen = false"
                >
                    <AppIcon name="close" />
                </button>
            </template>
            <GameRoomTeamPlayers
                :participants="participants"
                :spectators="spectators"
                :my-id="myId"
                :team-a-score="teamAScore"
                :team-b-score="teamBScore"
                :role-of="roleOf"
                :can-moderate="!watching"
                :is-organizer="isOrganizer"
                :my-votes="myVotes"
                @moderate="
                    (p) => {
                        isPlayersOpen = false;
                        emit('moderate', p);
                    }
                "
                @exclude-spectator="
                    (s) => {
                        isPlayersOpen = false;
                        emit('excludeSpectator', s);
                    }
                "
            />
        </ModalDialog>
    </main>
</template>
