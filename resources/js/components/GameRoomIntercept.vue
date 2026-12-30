<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AppIcon, { type IconName } from '@/components/AppIcon.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import GameRoomTeamPlayers from '@/components/GameRoomTeamPlayers.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import type { RoomLine } from '@/composables/useGameRoom';
import { focusRingClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { INTERCEPT_CLUE_MAX_LENGTH, INTERCEPT_GUESS_MAX_LENGTH } from '@/lib/games';
import type {
    GameInterceptChatScope,
    GameInterceptClue,
    GameInterceptMessage,
    GameInterceptRound,
    GamePlayParticipant,
    GamePlaySpectator,
    GameRoomSettings,
    GameTeam,
} from '@/types/models';

const props = defineProps<{
    round: GameInterceptRound | null;
    settings: GameRoomSettings;
    teamAScore: number;
    teamBScore: number;
    totalRounds: number;
    myId: string;
    myRole: 'clue_giver' | 'guesser' | 'defender' | null;
    myTeam: GameTeam | null;
    myChatScope: GameInterceptChatScope | null;
    messages: GameInterceptMessage[];
    lines: RoomLine[];
    participants: GamePlayParticipant[];
    spectators?: GamePlaySpectator[];
    myVotes?: string[];
    isOrganizer: boolean;
    isPaused: boolean;
    secondsLeft: number | null;
    watching?: boolean;
    readOnly?: boolean;
    sendGlobal: (text: string) => Promise<unknown>;
    sendTeamMessage: (text: string) => Promise<void>;
    voteWord: (wordId: string) => Promise<void>;
    addClue: (text: string) => Promise<void>;
    deleteClue: (clueId: string) => Promise<void>;
    toggleClueVote: (clueId: string) => Promise<void>;
    toggleReady: () => Promise<void>;
    proposeMatch: (attackingClueId: string, defendingClueId: string) => Promise<void>;
    voteMatch: (proposalId: string, accept: boolean) => Promise<void>;
    submitGuess: (text: string) => Promise<void>;
    voteGuess: (guessId: string) => Promise<void>;
    validateGuess: (guessId: string, accept: boolean) => Promise<void>;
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

const selectedAttackingClueId = ref<string | null>(null);
const selectedDefendingClueId = ref<string | null>(null);
const { t } = useI18n();
type InterceptChatMode = 'action' | 'team' | 'global';
const chatDraft = ref('');
const chatMode = ref<InterceptChatMode>('action');
const isChatOpen = ref(false);
const isPlayersOpen = ref(false);
const focusChatInput = ref(false);

function roleOf(participant: GamePlayParticipant): string | null {
    if (!props.round) {
        return null;
    }
    if (props.round.clue_giver_ids.includes(participant.id)) {
        return t('room.intercept.roles.clue_giver');
    }
    if (props.round.guesser_ids.includes(participant.id)) {
        return t('room.intercept.roles.guesser');
    }
    if (props.round.defender_ids.includes(participant.id)) {
        return t('room.intercept.roles.defender');
    }

    return null;
}
const modalChatRef = ref<InstanceType<typeof GameRoomChat> | null>(null);
const pausedChatRef = ref<InstanceType<typeof GameRoomChat> | null>(null);
const isBusy = ref(false);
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

const hasTeamChat = computed(() => Boolean(props.myChatScope && !props.watching));
const isChatReadOnly = computed(() => Boolean(props.readOnly || props.watching));
const chatTitle = computed(() => (props.myChatScope ? t(`room.intercept.chatScopes.${props.myChatScope}`) : t('room.chat.title')));
const teamChatLines = computed<RoomLine[]>(() =>
    props.messages.map((msg) => {
        const parsed = Date.parse(msg.sent_at);

        return {
            id: `team-${msg.id}`,
            kind: 'message',
            userId: msg.user_id ?? '',
            userName: msg.user_name,
            team: props.myTeam ?? undefined,
            teamLabel: chatTitle.value,
            text: msg.text,
            sentAt: Number.isNaN(parsed) ? undefined : parsed,
        };
    }),
);
const unifiedLines = computed<RoomLine[]>(() => {
    if (!hasTeamChat.value || teamChatLines.value.length === 0) {
        return props.lines;
    }

    return [...props.lines, ...teamChatLines.value]
        .map((line, index) => ({ line, index, ts: line.sentAt ?? 0 }))
        .sort((a, b) => a.ts - b.ts || a.index - b.index)
        .map((entry) => entry.line);
});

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
    if (props.secondsLeft === null || !props.round || props.round.status === 'round_summary') {
        return null;
    }

    return `${Math.floor(props.secondsLeft / 60)}:${String(props.secondsLeft % 60).padStart(2, '0')}`;
});
const isLastSeconds = computed(
    () => Boolean(props.round && props.round.status !== 'round_summary' && (props.secondsLeft ?? 99) <= 10),
);

const isClueGiver = computed(() => props.myRole === 'clue_giver');
const isDefender = computed(() => props.myRole === 'defender');
const isGuesser = computed(() => props.myRole === 'guesser');
const myTeamLocked = computed(() => {
    if (!props.round) {
        return false;
    }

    return isClueGiver.value ? props.round.attacking_clues_locked : isDefender.value ? props.round.defending_clues_locked : false;
});
const canWriteClue = computed(
    () =>
        !props.isPaused &&
        !props.watching &&
        !props.readOnly &&
        props.round?.status === 'writing_clues' &&
        (isClueGiver.value || isDefender.value) &&
        !myTeamLocked.value,
);
const canSubmitGuess = computed(
    () => !props.isPaused && !props.watching && !props.readOnly && props.round?.status === 'guessing' && isGuesser.value,
);
const activeChatAction = computed<'clue' | 'guess' | null>(() => {
    if (canWriteClue.value) {
        return 'clue';
    }
    if (canSubmitGuess.value) {
        return 'guess';
    }

    return null;
});
const availableChatModes = computed<InterceptChatMode[]>(() => {
    if (!hasTeamChat.value) {
        return ['global'];
    }

    return activeChatAction.value !== null ? ['action', 'team', 'global'] : ['team', 'global'];
});
const effectiveChatMode = computed<InterceptChatMode>(() => {
    if (!hasTeamChat.value) {
        return 'global';
    }
    if (chatMode.value === 'action' && activeChatAction.value === null) {
        return 'team';
    }

    return chatMode.value;
});
const chatInputAccent = computed<'brand' | 'blue' | 'rose' | false>(() => {
    if (effectiveChatMode.value === 'action') {
        return 'brand';
    }
    if (effectiveChatMode.value === 'team') {
        return props.myTeam === 'a' ? 'blue' : props.myTeam === 'b' ? 'rose' : 'brand';
    }

    return false;
});
const chatModeIcon = computed<IconName>(() => {
    if (effectiveChatMode.value === 'action') {
        return activeChatAction.value === 'clue' ? 'clue' : 'search';
    }

    return 'chat';
});
const chatModeButtonClass = computed(() => {
    if (effectiveChatMode.value === 'action') {
        return 'border-brand-500 bg-brand-600 text-white dark:border-brand-400 dark:bg-brand-500';
    }
    if (effectiveChatMode.value === 'team') {
        if (props.myTeam === 'a') {
            return 'border-blue-500 bg-blue-600 text-white dark:border-blue-400 dark:bg-blue-500';
        }
        if (props.myTeam === 'b') {
            return 'border-rose-500 bg-rose-600 text-white dark:border-rose-400 dark:bg-rose-500';
        }

        return 'border-brand-500 bg-brand-600 text-white dark:border-brand-400 dark:bg-brand-500';
    }

    return 'border-zinc-300 bg-white text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800';
});
const chatModeLabel = computed(() => {
    if (effectiveChatMode.value === 'action') {
        return t(activeChatAction.value === 'clue' ? 'room.mimic.modeClue' : 'room.intercept.modeGuess');
    }
    if (effectiveChatMode.value === 'team') {
        return chatTitle.value;
    }

    return t('room.intercept.globalChat');
});
const chatPlaceholder = computed(() => {
    if (effectiveChatMode.value === 'global') {
        return props.watching ? t('room.chat.toEveryone') : t('room.chat.message');
    }
    if (effectiveChatMode.value === 'action' && activeChatAction.value === 'clue') {
        return t('room.intercept.cluePlaceholder');
    }
    if (effectiveChatMode.value === 'action' && activeChatAction.value === 'guess') {
        return t('room.intercept.guessPlaceholder');
    }

    return t('room.intercept.chatPlaceholder');
});
const chatMaxLength = computed(() => {
    if (effectiveChatMode.value === 'action' && activeChatAction.value === 'clue') {
        return INTERCEPT_CLUE_MAX_LENGTH;
    }
    if (effectiveChatMode.value === 'action' && activeChatAction.value === 'guess') {
        return INTERCEPT_GUESS_MAX_LENGTH;
    }

    return undefined;
});

const stepKey = computed(() => `${props.round?.id ?? ''}:${props.round?.status ?? ''}:${props.isPaused ? '1' : '0'}`);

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

watch(activeChatAction, (action) => {
    if (action !== null) {
        chatMode.value = 'action';
    }
});

async function sendOrAction(text: string): Promise<unknown> {
    if (effectiveChatMode.value === 'global') {
        return props.sendGlobal(text);
    }
    if (effectiveChatMode.value === 'action' && activeChatAction.value === 'clue') {
        await props.addClue(text);

        return;
    }
    if (effectiveChatMode.value === 'action' && activeChatAction.value === 'guess') {
        await props.submitGuess(text);

        return;
    }

    return props.sendTeamMessage(text);
}

function cycleChatMode(): void {
    const modes = availableChatModes.value;
    const currentIndex = modes.indexOf(effectiveChatMode.value);
    chatMode.value = modes[(currentIndex + 1) % modes.length] ?? 'global';
}
const isMyReady = computed(() => props.round?.ready_user_ids.includes(props.myId) ?? false);
const myTeamClues = computed<GameInterceptClue[]>(() => {
    if (!props.round) {
        return [];
    }

    return isClueGiver.value ? props.round.attacking_clues : isDefender.value ? props.round.defending_clues : [];
});
const otherTeamLocked = computed(() => {
    if (!props.round) {
        return false;
    }

    return isClueGiver.value ? props.round.defending_clues_locked : isDefender.value ? props.round.attacking_clues_locked : false;
});
const allVoteWeights = computed(() =>
    Array.from({ length: props.settings.intercept_clues_count }, (_, index) => props.settings.intercept_clues_count - index),
);
const usedVoteWeights = computed(() => {
    const used = new Set<number>();
    for (const clue of myTeamClues.value) {
        if (clue.my_vote_weight) {
            used.add(clue.my_vote_weight);
        }
    }

    return used;
});
const nextVoteWeight = computed(() => allVoteWeights.value.find((weight) => !usedVoteWeights.value.has(weight)) ?? null);
const wordVoteCounts = computed(() => {
    const counts: Record<string, number> = {};
    for (const wordId of Object.values(props.round?.word_choice_votes ?? {})) {
        counts[wordId] = (counts[wordId] ?? 0) + 1;
    }

    return counts;
});
const myWordVote = computed(() => (props.myId ? props.round?.word_choice_votes?.[props.myId] ?? null : null));

const currentAttemptNumber = computed(() => (props.round?.attempts_used ?? 0) + 1);
const currentAttemptGuesses = computed(() =>
    (props.round?.guesses ?? []).filter((guess) => guess.attempt_number === currentAttemptNumber.value),
);
const validatingGuess = computed(() => currentAttemptGuesses.value.find((guess) => guess.status === 'validating') ?? null);
const proposedGuesses = computed(() => currentAttemptGuesses.value.filter((guess) => guess.status === 'proposed'));
const rejectedGuesses = computed(() => (props.round?.guesses ?? []).filter((guess) => guess.status === 'rejected'));
const isFinalRound = computed(() => props.round !== null && props.round.number >= props.totalRounds);

function clueTextById(id: string): string {
    const all = [...(props.round?.attacking_clues ?? []), ...(props.round?.defending_clues ?? [])];

    return all.find((clue) => clue.id === id)?.text ?? '';
}

async function submitProposal(): Promise<void> {
    if (!selectedAttackingClueId.value || !selectedDefendingClueId.value) {
        return;
    }
    const aId = selectedAttackingClueId.value;
    const dId = selectedDefendingClueId.value;
    selectedAttackingClueId.value = null;
    selectedDefendingClueId.value = null;
    await run(() => props.proposeMatch(aId, dId));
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
                <template v-else>
                    <span class="shrink-0 rounded-lg bg-zinc-100 px-2 py-0.5 font-bold tabular-nums dark:bg-zinc-800">
                        <span class="text-blue-600 dark:text-blue-400">A {{ teamAScore }}</span>
                        <span class="mx-1 text-zinc-400">–</span>
                        <span class="text-rose-600 dark:text-rose-400">{{ teamBScore }} B</span>
                    </span>
                    <span v-if="round" class="truncate font-medium text-zinc-700 dark:text-zinc-200">
                        {{ $t('room.intercept.turnRound', { turn: round.turn_number, round: round.number, total: totalRounds }) }}
                    </span>
                    <span
                        v-if="myRole"
                        class="hidden shrink-0 rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700 sm:inline-block dark:bg-brand-950/60 dark:text-brand-300"
                    >
                        {{ $t(`room.intercept.roles.${myRole}`) }}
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

        <!-- Pause screen: global room chat + players sidebar on right (sm:landscape) -->
        <div v-if="isPaused" class="flex min-h-0 w-full flex-1 gap-2">
            <GameRoomChat
                ref="pausedChatRef"
                v-model:draft="chatDraft"
                :lines="lines"
                :participants="participants"
                :my-id="myId"
                :field-label="$t('room.chat.message')"
                :send="sendGlobal"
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

        <!-- Active round layout -->
        <div v-else-if="round" class="flex min-h-0 flex-1 flex-col gap-2 sm:landscape:flex-row">
            <section
                class="flex min-h-0 min-w-0 flex-col gap-3 overflow-y-auto rounded-xl border border-zinc-200 bg-white p-4 portrait:max-h-[calc(100%-8.25rem)] portrait:shrink-0 landscape:flex-1 dark:border-zinc-800 dark:bg-zinc-900"
            >
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 pb-2 dark:border-zinc-800">
                    <h2 class="text-base font-semibold text-zinc-900 dark:text-zinc-100">
                        {{ $t(`room.intercept.phases.${round.status}`) }}
                    </h2>
                    <div class="flex items-center gap-2 text-xs">
                        <span
                            class="rounded-full px-2 py-0.5 font-medium"
                            :class="round.attacking_team === 'a' ? 'bg-blue-100 text-blue-800 dark:bg-blue-950/60 dark:text-blue-300' : 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300'"
                        >
                            {{ $t(round.attacking_team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB') }}
                        </span>
                        <span v-if="round.word_group_name" class="text-zinc-500 dark:text-zinc-400">
                            {{ $t('room.intercept.categoryHint', { group: round.word_group_name }) }}
                        </span>
                    </div>
                </div>

                <!-- Phase 1: Word choice -->
                <template v-if="round.status === 'choosing_word'">
                    <div v-if="isClueGiver" class="space-y-3">
                        <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ $t('room.intercept.chooseWordPrompt') }}</p>
                        <p
                            v-if="round.has_word_tie"
                            class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200"
                        >
                            {{ $t('room.intercept.tieBanner') }}
                        </p>
                        <div class="grid gap-2 sm:grid-cols-3">
                            <button
                                v-for="choice in round.word_choices"
                                :key="choice.id"
                                type="button"
                                :disabled="isBusy"
                                class="flex flex-col items-center justify-center rounded-xl border p-4 text-center transition-colors"
                                :class="[
                                    focusRingClass,
                                    myWordVote === choice.id
                                        ? 'border-brand-600 bg-brand-50 text-brand-900 dark:border-brand-400 dark:bg-brand-950/60 dark:text-brand-100'
                                        : 'border-zinc-200 bg-zinc-50 hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-800 dark:hover:border-zinc-600',
                                ]"
                                @click="run(() => voteWord(choice.id))"
                            >
                                <span class="text-base font-semibold">{{ choice.name }}</span>
                                <span v-if="choice.word_group_name" class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{{ choice.word_group_name }}</span>
                                <span v-if="wordVoteCounts[choice.id]" class="mt-2 rounded-full bg-brand-100 px-2 py-0.5 text-xs font-medium text-brand-800 dark:bg-brand-900 dark:text-brand-200">
                                    {{ $t('room.intercept.votes', wordVoteCounts[choice.id]!) }}
                                </span>
                            </button>
                        </div>
                    </div>
                    <p v-else class="py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $t('room.intercept.waitingWordChoice') }}
                    </p>
                </template>

                <!-- Phase 2: Writing & voting clues -->
                <template v-else-if="round.status === 'writing_clues'">
                    <div v-if="isClueGiver || isDefender" class="space-y-4">
                        <div class="rounded-xl border border-brand-200 bg-brand-50/70 p-3 text-center dark:border-brand-900/50 dark:bg-brand-950/30">
                            <p class="text-xs font-medium uppercase tracking-wide text-brand-700 dark:text-brand-300">{{ $t('room.intercept.secretWord') }}</p>
                            <p class="mt-1 text-2xl font-bold text-zinc-900 dark:text-zinc-100">{{ round.word }}</p>
                        </div>

                        <p class="text-center text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $t(otherTeamLocked ? 'room.intercept.opponentLocked' : 'room.intercept.opponentWriting') }}
                        </p>

                        <p
                            v-if="round.has_clue_tie"
                            class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200"
                        >
                            {{ $t('room.intercept.tieBanner') }}
                        </p>

                        <p
                            v-if="!myTeamLocked"
                            class="rounded-lg bg-brand-50 px-3 py-1.5 text-center text-xs font-medium text-brand-800 dark:bg-brand-950/40 dark:text-brand-200"
                        >
                            {{ $t('room.intercept.cluePlaceholder') }}
                        </p>

                        <ul class="space-y-2">
                            <li
                                v-for="(clue, index) in myTeamClues"
                                :key="clue.id"
                                class="flex items-center justify-between gap-2 rounded-lg border px-3 py-2 text-sm"
                                :class="
                                    clue.voted_by_me
                                        ? 'border-brand-500 bg-brand-50/70 dark:border-brand-400 dark:bg-brand-950/40'
                                        : 'border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800/60'
                                "
                            >
                                <div class="flex min-w-0 items-center gap-2">
                                    <span v-if="isClueGiver && settings.intercept_clue_reveal_mode === 'one_by_one'" class="text-xs font-semibold text-zinc-400 tabular-nums">
                                        #{{ index + 1 }}
                                    </span>
                                    <span class="truncate font-medium">{{ clue.text }}</span>
                                    <span class="rounded-full bg-zinc-200/80 px-2 py-0.5 text-xs tabular-nums dark:bg-zinc-700">
                                        {{ $t('room.intercept.cluePoints', clue.votes_count) }}
                                    </span>
                                </div>
                                <div v-if="!myTeamLocked" class="flex shrink-0 items-center gap-1">
                                    <button
                                        type="button"
                                        :disabled="isBusy || (!clue.my_vote_weight && nextVoteWeight === null)"
                                        :class="[clue.my_vote_weight ? primaryButtonClass : secondaryButtonClass, 'px-2.5! py-1! text-xs! tabular-nums']"
                                        @click="run(() => toggleClueVote(clue.id))"
                                    >
                                        +{{ clue.my_vote_weight ?? nextVoteWeight ?? 1 }}
                                    </button>
                                    <button
                                        type="button"
                                        :disabled="isBusy"
                                        class="rounded p-1 text-zinc-400 hover:text-red-600"
                                        :title="$t('room.intercept.deleteClue')"
                                        @click="run(() => deleteClue(clue.id))"
                                    >
                                        <AppIcon name="close" class="size-4!" />
                                    </button>
                                </div>
                            </li>
                        </ul>

                        <p v-if="!myTeamLocked && myTeamClues.length < settings.intercept_clues_count" class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $t('room.intercept.needMoreClues', { n: settings.intercept_clues_count }) }}
                        </p>

                        <div v-if="myTeamLocked" class="rounded-lg bg-emerald-50 px-3 py-2 text-center text-sm font-medium text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">
                            {{ $t('room.intercept.locked') }}
                        </div>
                        <button
                            v-else
                            type="button"
                            :disabled="isBusy || (!isMyReady && (myTeamClues.length < settings.intercept_clues_count || round.has_clue_tie))"
                            :class="[isMyReady ? secondaryButtonClass : primaryButtonClass, 'w-full justify-center']"
                            @click="run(() => toggleReady())"
                        >
                            {{ $t(isMyReady ? 'room.intercept.readyDone' : 'room.intercept.ready') }}
                        </button>
                    </div>
                    <p v-else class="py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $t('room.intercept.waitingClues') }}
                    </p>
                </template>

                <!-- Phase 3: Confrontation -->
                <template v-else-if="round.status === 'comparing_clues'">
                    <div v-if="isClueGiver || isDefender" class="space-y-4">
                        <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ $t('room.intercept.comparingPrompt') }}</p>
                        <p
                            v-if="round.has_match_tie"
                            class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200"
                        >
                            {{ $t('room.intercept.tieBanner') }}
                        </p>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1.5">
                                <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ $t('room.intercept.attackingClues') }}</p>
                                <button
                                    v-for="clue in round.attacking_clues"
                                    :key="clue.id"
                                    type="button"
                                    class="w-full rounded-lg border px-3 py-2 text-left text-sm font-medium transition-colors"
                                    :class="
                                        selectedAttackingClueId === clue.id
                                            ? 'border-brand-600 bg-brand-50 text-brand-900 dark:border-brand-400 dark:bg-brand-950/60 dark:text-brand-100'
                                            : 'border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800'
                                    "
                                    @click="selectedAttackingClueId = selectedAttackingClueId === clue.id ? null : clue.id"
                                >
                                    {{ clue.text }}
                                </button>
                            </div>
                            <div class="space-y-1.5">
                                <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ $t('room.intercept.defendingClues') }}</p>
                                <button
                                    v-for="clue in round.defending_clues"
                                    :key="clue.id"
                                    type="button"
                                    class="w-full rounded-lg border px-3 py-2 text-left text-sm font-medium transition-colors"
                                    :class="
                                        selectedDefendingClueId === clue.id
                                            ? 'border-brand-600 bg-brand-50 text-brand-900 dark:border-brand-400 dark:bg-brand-950/60 dark:text-brand-100'
                                            : 'border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800'
                                    "
                                    @click="selectedDefendingClueId = selectedDefendingClueId === clue.id ? null : clue.id"
                                >
                                    {{ clue.text }}
                                </button>
                            </div>
                        </div>

                        <button
                            v-if="selectedAttackingClueId && selectedDefendingClueId"
                            type="button"
                            :disabled="isBusy"
                            :class="[primaryButtonClass, 'w-full justify-center']"
                            @click="submitProposal"
                        >
                            {{ $t('room.intercept.proposeMatch') }}: {{ clueTextById(selectedAttackingClueId) }} ↔ {{ clueTextById(selectedDefendingClueId) }}
                        </button>

                        <div class="space-y-2">
                            <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ $t('room.intercept.matchProposals') }}</p>
                            <p v-if="round.match_proposals.length === 0" class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $t('room.intercept.noProposals') }}
                            </p>
                            <div
                                v-for="proposal in round.match_proposals"
                                :key="proposal.id"
                                class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800/60"
                            >
                                <span class="font-medium">
                                    {{ clueTextById(proposal.attacking_clue_id) }} ↔ {{ clueTextById(proposal.defending_clue_id) }}
                                </span>
                                <div class="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        :disabled="isBusy"
                                        :class="[proposal.my_vote === true ? primaryButtonClass : secondaryButtonClass, 'px-2.5! py-1! text-xs!']"
                                        @click="run(() => voteMatch(proposal.id, true))"
                                    >
                                        {{ $t('room.intercept.accept') }} ({{ proposal.accepts_count }})
                                    </button>
                                    <button
                                        type="button"
                                        :disabled="isBusy"
                                        :class="[proposal.my_vote === false ? 'rounded-lg bg-red-600 px-2.5 py-1 text-xs font-medium text-white' : secondaryButtonClass + ' px-2.5! py-1! text-xs!']"
                                        @click="run(() => voteMatch(proposal.id, false))"
                                    >
                                        {{ $t('room.intercept.reject') }} ({{ proposal.rejects_count }})
                                    </button>
                                </div>
                            </div>
                        </div>

                        <button
                            type="button"
                            :disabled="isBusy"
                            :class="[isMyReady ? secondaryButtonClass : primaryButtonClass, 'w-full justify-center']"
                            @click="run(() => toggleReady())"
                        >
                            {{ $t(isMyReady ? 'room.intercept.readyDone' : 'room.intercept.ready') }}
                        </button>
                    </div>
                    <p v-else class="py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $t('room.intercept.waitingComparison') }}
                    </p>
                </template>

                <!-- Phase 4: Guessing & unanimity validation -->
                <template v-else-if="round.status === 'guessing'">
                    <div class="space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                            <span>{{ $t('room.intercept.attempt', { current: currentAttemptNumber, max: settings.intercept_max_guesses }) }}</span>
                            <span v-if="round.word" class="font-medium text-brand-700 dark:text-brand-300">
                                {{ $t('room.intercept.secretWord') }}: <strong>{{ round.word }}</strong>
                            </span>
                        </div>

                        <!-- Revealed clues -->
                        <div class="flex flex-wrap gap-2">
                            <span
                                v-for="(clue, idx) in round.attacking_clues.slice(0, round.revealed_clues_count)"
                                :key="clue.id"
                                class="rounded-lg border border-brand-200 bg-brand-50 px-3 py-1.5 text-sm font-semibold text-brand-900 dark:border-brand-800 dark:bg-brand-950/50 dark:text-brand-100"
                            >
                                {{ idx + 1 }}. {{ clue.text }}
                            </span>
                        </div>

                        <!-- Validating card -->
                        <div v-if="validatingGuess" class="rounded-xl border border-amber-300 bg-amber-50/80 p-4 text-center dark:border-amber-800 dark:bg-amber-950/40">
                            <p class="text-xs font-semibold uppercase tracking-wide text-amber-800 dark:text-amber-300">{{ $t('room.intercept.validatingTitle') }}</p>
                            <p class="mt-1 text-2xl font-bold text-zinc-900 dark:text-zinc-100">{{ validatingGuess.text }}</p>
                            <p class="mt-1 text-xs text-amber-800 dark:text-amber-300">
                                {{ $t('room.intercept.unanimityHint') }} · {{ $t('room.intercept.acceptedCount', { accepted: validatingGuess.accepts_count }) }}
                            </p>
                            <div v-if="isClueGiver || isDefender" class="mt-3 flex justify-center gap-3">
                                <button
                                    type="button"
                                    :disabled="isBusy"
                                    :class="[validatingGuess.my_validation === true ? primaryButtonClass : secondaryButtonClass, 'min-w-28 justify-center']"
                                    @click="run(() => validateGuess(validatingGuess!.id, true))"
                                >
                                    {{ $t('room.intercept.accept') }}
                                </button>
                                <button
                                    type="button"
                                    :disabled="isBusy"
                                    class="min-w-28 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-50"
                                    @click="run(() => validateGuess(validatingGuess!.id, false))"
                                >
                                    {{ $t('room.intercept.reject') }}
                                </button>
                            </div>
                            <p v-else class="mt-2 text-xs text-zinc-600 dark:text-zinc-400">
                                {{ $t('room.intercept.waitingValidation') }}
                            </p>
                        </div>

                        <!-- Guessing input & proposals -->
                        <template v-else-if="isGuesser">
                            <p
                                v-if="round.has_guess_tie"
                                class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200"
                            >
                                {{ $t('room.intercept.tieBanner') }}
                            </p>
                            <p
                                class="rounded-lg bg-brand-50 px-3 py-1.5 text-center text-xs font-medium text-brand-800 dark:bg-brand-950/40 dark:text-brand-200"
                            >
                                {{ $t('room.intercept.guessPlaceholder') }}
                            </p>

                            <div v-if="proposedGuesses.length > 0" class="space-y-2">
                                <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ $t('room.intercept.proposedGuesses') }}</p>
                                <div
                                    v-for="guess in proposedGuesses"
                                    :key="guess.id"
                                    class="flex items-center justify-between gap-2 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800/60"
                                >
                                    <span class="font-medium">{{ guess.text }} ({{ $t('room.intercept.votes', guess.votes_count) }})</span>
                                    <button
                                        type="button"
                                        :disabled="isBusy"
                                        :class="[guess.voted_by_me ? primaryButtonClass : secondaryButtonClass, 'px-2.5! py-1! text-xs!']"
                                        @click="run(() => voteGuess(guess.id))"
                                    >
                                        {{ $t(guess.voted_by_me ? 'room.intercept.votedGuess' : 'room.intercept.voteGuess') }}
                                    </button>
                                </div>
                            </div>
                        </template>

                        <p v-else class="py-6 text-center text-sm text-zinc-500 dark:text-zinc-400">
                            {{ $t('room.intercept.waitingGuess') }}
                        </p>

                        <!-- Rejected attempts -->
                        <div v-if="rejectedGuesses.length > 0" class="border-t border-zinc-100 pt-3 dark:border-zinc-800">
                            <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ $t('room.intercept.pastGuesses') }}</p>
                            <div class="mt-1.5 flex flex-wrap gap-1.5">
                                <span
                                    v-for="guess in rejectedGuesses"
                                    :key="guess.id"
                                    class="rounded-md bg-red-50 px-2 py-0.5 text-xs text-red-700 line-through dark:bg-red-950/40 dark:text-red-300"
                                >
                                    {{ guess.text }}
                                </span>
                            </div>
                        </div>
                    </div>
                </template>

                <!-- Phase 5: Round summary -->
                <template v-else-if="round.status === 'round_summary'">
                    <div class="space-y-4">
                        <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 text-center dark:border-zinc-700 dark:bg-zinc-800/60">
                            <p class="text-xs font-semibold uppercase tracking-wide" :class="round.word_found ? 'text-emerald-600 dark:text-emerald-400' : 'text-zinc-500'">
                                {{ $t(round.word_found ? 'room.intercept.wordFound' : 'room.intercept.wordMissed') }}
                            </p>
                            <p class="mt-1 text-3xl font-bold">{{ round.word }}</p>
                            <p v-if="round.clean_sweep" class="mt-2 inline-block rounded-full bg-amber-100 px-3 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
                                {{ $t('room.intercept.cleanSweep') }}
                            </p>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                                <p class="text-xs font-semibold uppercase text-zinc-500">
                                    {{ $t('room.intercept.attackingClues') }} · {{ $t('room.intercept.pointsAwarded', round.attacking_points) }}
                                </p>
                                <div class="mt-2 flex flex-wrap gap-1.5">
                                    <span
                                        v-for="clue in round.attacking_clues"
                                        :key="clue.id"
                                        class="rounded-md border px-2 py-1 text-xs font-medium"
                                        :class="clue.is_matched ? 'border-amber-400 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200' : 'border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800'"
                                    >
                                        {{ clue.text }}
                                        <span v-if="clue.is_matched" class="ml-1 text-[10px] uppercase">({{ $t('room.intercept.matched') }})</span>
                                    </span>
                                </div>
                            </div>
                            <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                                <p class="text-xs font-semibold uppercase text-zinc-500">
                                    {{ $t('room.intercept.defendingClues') }} · {{ $t('room.intercept.pointsAwarded', round.defending_points) }}
                                </p>
                                <div class="mt-2 flex flex-wrap gap-1.5">
                                    <span
                                        v-for="clue in round.defending_clues"
                                        :key="clue.id"
                                        class="rounded-md border border-zinc-200 bg-zinc-50 px-2 py-1 text-xs font-medium dark:border-zinc-700 dark:bg-zinc-800"
                                    >
                                        {{ clue.text }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <button
                            v-if="isOrganizer"
                            type="button"
                            :disabled="isBusy"
                            :class="[primaryButtonClass, 'w-full justify-center']"
                            @click="run(() => nextRound())"
                        >
                            {{ $t(isFinalRound ? 'room.intercept.finishGame' : 'room.intercept.nextRound') }}
                        </button>
                    </div>
                </template>
            </section>

            <!-- Right column / portrait bottom unified chat (3-state action / team / general button) -->
            <div
                class="flex min-h-0 flex-1 flex-col gap-2 sm:landscape:w-80 sm:landscape:flex-none sm:landscape:shrink-0 xl:landscape:w-[28rem]"
            >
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
                <GameRoomChat
                    v-model:draft="chatDraft"
                    :lines="unifiedLines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="chatPlaceholder"
                    :max-length="chatMaxLength"
                    :accent="chatInputAccent"
                    :send="sendOrAction"
                    :read-only="isChatReadOnly"
                    :expandable="!isChatReadOnly"
                    @expand="openChat(false)"
                    @focus-input="() => { if (isPortrait) { openChat(true); } }"
                >
                    <template v-if="hasTeamChat" #input-prefix>
                        <button
                            type="button"
                            class="flex size-9 shrink-0 items-center justify-center rounded-full border transition-colors"
                            :class="[focusRingClass, chatModeButtonClass]"
                            :aria-label="chatModeLabel"
                            :title="chatModeLabel"
                            @pointerdown.prevent
                            @click="cycleChatMode"
                        >
                            <AppIcon :name="chatModeIcon" class="size-4!" />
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
                    :lines="unifiedLines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="chatPlaceholder"
                    :max-length="chatMaxLength"
                    :accent="chatInputAccent"
                    :send="sendOrAction"
                    :read-only="isChatReadOnly"
                    :autofocus="focusChatInput"
                    is-borderless
                >
                    <template v-if="hasTeamChat" #input-prefix>
                        <button
                            type="button"
                            class="flex size-9 shrink-0 items-center justify-center rounded-full border transition-colors"
                            :class="[focusRingClass, chatModeButtonClass]"
                            :aria-label="chatModeLabel"
                            :title="chatModeLabel"
                            @pointerdown.prevent
                            @click="cycleChatMode"
                        >
                            <AppIcon :name="chatModeIcon" class="size-4!" />
                        </button>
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
