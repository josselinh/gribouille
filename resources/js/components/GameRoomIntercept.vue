<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import GameRoomInterceptChat from '@/components/GameRoomInterceptChat.vue';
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
    reorderClues: (clueIds: string[]) => Promise<void>;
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
    leave: [];
}>();

const clueDraft = ref('');
const guessDraft = ref('');
const selectedAttackingClueId = ref<string | null>(null);
const selectedDefendingClueId = ref<string | null>(null);
const { t } = useI18n();
const chatDraft = ref('');
const chatMode = ref<'action' | 'chat'>('action');
const isChatModalOpen = ref(false);
const modalChatRef = ref<InstanceType<typeof GameRoomInterceptChat> | null>(null);
const isBusy = ref(false);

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

const isClueGiver = computed(() => props.myRole === 'clue_giver');
const isDefender = computed(() => props.myRole === 'defender');
const isGuesser = computed(() => props.myRole === 'guesser');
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
const isActionMode = computed(() => activeChatAction.value !== null && chatMode.value === 'action');
const chatPlaceholder = computed(() => {
    if (activeChatAction.value === 'clue' && isActionMode.value) {
        return t('room.intercept.cluePlaceholder');
    }
    if (activeChatAction.value === 'guess' && isActionMode.value) {
        return t('room.intercept.guessPlaceholder');
    }

    return t('room.intercept.chatPlaceholder');
});
const chatMaxLength = computed(() => {
    if (activeChatAction.value === 'clue' && isActionMode.value) {
        return INTERCEPT_CLUE_MAX_LENGTH;
    }
    if (activeChatAction.value === 'guess' && isActionMode.value) {
        return INTERCEPT_GUESS_MAX_LENGTH;
    }

    return undefined;
});

const stepKey = computed(() => `${props.round?.id ?? ''}:${props.round?.status ?? ''}:${props.isPaused ? '1' : '0'}`);

watch(stepKey, () => {
    if (isChatModalOpen.value && (props.isPaused || !modalChatRef.value?.isInputFocused())) {
        isChatModalOpen.value = false;
    }
});

watch(activeChatAction, (action) => {
    if (action !== null) {
        chatMode.value = 'action';
    }
});

async function sendOrAction(text: string): Promise<unknown> {
    if (activeChatAction.value === 'clue' && isActionMode.value) {
        await props.addClue(text);

        return;
    }
    if (activeChatAction.value === 'guess' && isActionMode.value) {
        await props.submitGuess(text);

        return;
    }

    return props.sendTeamMessage(text);
}

function toggleChatMode(): void {
    chatMode.value = chatMode.value === 'action' ? 'chat' : 'action';
}
const isMyReady = computed(() => props.round?.ready_user_ids.includes(props.myId) ?? false);
const myTeamClues = computed<GameInterceptClue[]>(() => {
    if (!props.round) {
        return [];
    }

    return isClueGiver.value ? props.round.attacking_clues : isDefender.value ? props.round.defending_clues : [];
});
const myTeamLocked = computed(() => {
    if (!props.round) {
        return false;
    }

    return isClueGiver.value ? props.round.attacking_clues_locked : isDefender.value ? props.round.defending_clues_locked : false;
});
const otherTeamLocked = computed(() => {
    if (!props.round) {
        return false;
    }

    return isClueGiver.value ? props.round.defending_clues_locked : isDefender.value ? props.round.attacking_clues_locked : false;
});
const myVotesUsed = computed(() => myTeamClues.value.filter((clue) => clue.voted_by_me).length);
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

async function moveClue(index: number, delta: -1 | 1): Promise<void> {
    const clues = [...myTeamClues.value];
    const target = index + delta;
    if (target < 0 || target >= clues.length) {
        return;
    }
    const [moved] = clues.splice(index, 1);
    clues.splice(target, 0, moved!);
    await run(() => props.reorderClues(clues.map((c) => c.id)));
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
    <main class="flex min-h-0 w-full flex-1 flex-col gap-2 overflow-hidden px-2 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))] sm:px-4 sm:pt-2 sm:pb-3">
        <!-- Top Bar -->
        <header class="shrink-0 rounded-xl border border-zinc-200 bg-white px-2.5 py-2 sm:px-3 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex min-w-0 items-center gap-2 text-xs sm:text-sm">
                    <span class="rounded-lg bg-zinc-100 px-2 py-1 font-bold tabular-nums dark:bg-zinc-800">
                        <span class="text-blue-600 dark:text-blue-400">A {{ teamAScore }}</span>
                        <span class="mx-1 text-zinc-400">–</span>
                        <span class="text-rose-600 dark:text-rose-400">{{ teamBScore }} B</span>
                    </span>
                    <span v-if="round" class="truncate font-medium text-zinc-700 dark:text-zinc-200">
                        {{ $t('room.intercept.turnRound', { turn: round.turn_number, round: round.number, total: totalRounds }) }}
                    </span>
                    <span
                        v-if="myRole"
                        class="hidden rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700 sm:inline-block dark:bg-brand-950/60 dark:text-brand-300"
                    >
                        {{ $t(`room.intercept.roles.${myRole}`) }}
                    </span>
                    <span
                        v-if="timer"
                        class="inline-flex items-center gap-1 rounded-md bg-amber-50 px-2 py-0.5 font-semibold text-amber-800 tabular-nums dark:bg-amber-950/60 dark:text-amber-200"
                        role="timer"
                    >
                        <AppIcon name="clock" class="size-3.5!" />
                        {{ timer }}
                    </span>
                </div>

                <div class="flex shrink-0 items-center gap-1">
                    <button
                        v-if="myChatScope && !watching && !isPaused"
                        type="button"
                        class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 text-xs font-medium text-zinc-700 lg:hidden dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                        :class="focusRingClass"
                        @click="isChatModalOpen = true"
                    >
                        {{ $t('room.intercept.teamChat') }}
                    </button>
                    <GameRoomControls
                        shows-rules
                        :can-pause="isOrganizer"
                        :is-paused="isPaused"
                        :can-end="isOrganizer"
                        can-leave
                        @open-rules="emit('openRules')"
                        @toggle-pause="emit('togglePause')"
                        @end="emit('requestEnd')"
                        @leave="emit('leave')"
                    />
                </div>
            </div>
        </header>

        <!-- Pause screen: global room chat -->
        <GameRoomChat
            v-if="isPaused"
            :lines="lines"
            :participants="participants"
            :my-id="myId"
            :field-label="$t('room.chat.message')"
            :send="sendGlobal"
            :read-only="readOnly || watching"
        />

        <!-- Active round layout -->
        <div v-else-if="round" class="flex min-h-0 flex-1 gap-2 overflow-hidden">
            <section class="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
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

                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                            <span>{{ $t('room.intercept.selectedVotes', { selected: myVotesUsed, needed: settings.intercept_clues_count }) }}</span>
                            <span>{{ $t(otherTeamLocked ? 'room.intercept.opponentLocked' : 'room.intercept.opponentWriting') }}</span>
                        </div>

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
                                        {{ $t('room.intercept.votes', clue.votes_count) }}
                                    </span>
                                </div>
                                <div v-if="!myTeamLocked" class="flex shrink-0 items-center gap-1">
                                    <button
                                        v-if="isClueGiver && settings.intercept_clue_reveal_mode === 'one_by_one'"
                                        type="button"
                                        :disabled="index === 0 || isBusy"
                                        class="rounded px-1.5 py-1 text-xs hover:bg-zinc-200 disabled:opacity-30 dark:hover:bg-zinc-700"
                                        :title="$t('room.intercept.moveUp')"
                                        @click="moveClue(index, -1)"
                                    >
                                        ↑
                                    </button>
                                    <button
                                        v-if="isClueGiver && settings.intercept_clue_reveal_mode === 'one_by_one'"
                                        type="button"
                                        :disabled="index === myTeamClues.length - 1 || isBusy"
                                        class="rounded px-1.5 py-1 text-xs hover:bg-zinc-200 disabled:opacity-30 dark:hover:bg-zinc-700"
                                        :title="$t('room.intercept.moveDown')"
                                        @click="moveClue(index, 1)"
                                    >
                                        ↓
                                    </button>
                                    <button
                                        type="button"
                                        :disabled="isBusy"
                                        :class="[clue.voted_by_me ? primaryButtonClass : secondaryButtonClass, 'px-2.5! py-1! text-xs!']"
                                        @click="run(() => toggleClueVote(clue.id))"
                                    >
                                        {{ clue.voted_by_me ? '✓' : '+1' }}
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
                            :disabled="isBusy"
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

            <!-- Desktop private team chat sidebar -->
            <aside v-if="myChatScope && !watching" class="hidden w-80 shrink-0 lg:flex xl:w-96">
                <GameRoomInterceptChat
                    v-model:draft="chatDraft"
                    :scope="myChatScope"
                    :messages="messages"
                    :my-id="myId"
                    :send="sendOrAction"
                    :placeholder="chatPlaceholder"
                    :max-length="chatMaxLength"
                    :accent="isActionMode"
                    :disabled="readOnly || isPaused"
                >
                    <template v-if="activeChatAction" #input-prefix>
                        <button
                            type="button"
                            class="flex size-9 shrink-0 items-center justify-center rounded-full border transition-colors"
                            :class="[
                                focusRingClass,
                                isActionMode
                                    ? 'border-brand-500 bg-brand-600 text-white dark:border-brand-400 dark:bg-brand-500'
                                    : 'border-zinc-300 bg-white text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800',
                            ]"
                            :aria-label="
                                $t(
                                    isActionMode
                                        ? activeChatAction === 'clue'
                                            ? 'room.mimic.modeClue'
                                            : 'room.intercept.modeGuess'
                                        : 'room.mimic.modeChat',
                                )
                            "
                            :title="
                                $t(
                                    isActionMode
                                        ? activeChatAction === 'clue'
                                            ? 'room.mimic.modeClue'
                                            : 'room.intercept.modeGuess'
                                        : 'room.mimic.modeChat',
                                )
                            "
                            :aria-pressed="isActionMode"
                            @pointerdown.prevent
                            @click="toggleChatMode"
                        >
                            <AppIcon :name="isActionMode ? (activeChatAction === 'clue' ? 'clue' : 'search') : 'chat'" class="size-4!" />
                        </button>
                    </template>
                </GameRoomInterceptChat>
            </aside>
        </div>

        <!-- Mobile private team chat modal -->
        <ModalDialog v-if="myChatScope && !watching" v-model:open="isChatModalOpen" :title="$t(`room.intercept.chatScopes.${myChatScope}`)" is-dialog-focused>
            <div class="flex h-[60vh] flex-col">
                <GameRoomInterceptChat
                    ref="modalChatRef"
                    v-model:draft="chatDraft"
                    :scope="myChatScope"
                    :messages="messages"
                    :my-id="myId"
                    :send="sendOrAction"
                    :placeholder="chatPlaceholder"
                    :max-length="chatMaxLength"
                    :accent="isActionMode"
                    :disabled="readOnly || isPaused"
                >
                    <template v-if="activeChatAction" #input-prefix>
                        <button
                            type="button"
                            class="flex size-9 shrink-0 items-center justify-center rounded-full border transition-colors"
                            :class="[
                                focusRingClass,
                                isActionMode
                                    ? 'border-brand-500 bg-brand-600 text-white dark:border-brand-400 dark:bg-brand-500'
                                    : 'border-zinc-300 bg-white text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800',
                            ]"
                            :aria-label="
                                $t(
                                    isActionMode
                                        ? activeChatAction === 'clue'
                                            ? 'room.mimic.modeClue'
                                            : 'room.intercept.modeGuess'
                                        : 'room.mimic.modeChat',
                                )
                            "
                            :title="
                                $t(
                                    isActionMode
                                        ? activeChatAction === 'clue'
                                            ? 'room.mimic.modeClue'
                                            : 'room.intercept.modeGuess'
                                        : 'room.mimic.modeChat',
                                )
                            "
                            :aria-pressed="isActionMode"
                            @pointerdown.prevent
                            @click="toggleChatMode"
                        >
                            <AppIcon :name="isActionMode ? (activeChatAction === 'clue' ? 'clue' : 'search') : 'chat'" class="size-4!" />
                        </button>
                    </template>
                </GameRoomInterceptChat>
            </div>
        </ModalDialog>
    </main>
</template>
