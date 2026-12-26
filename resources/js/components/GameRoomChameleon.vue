<script setup lang="ts">
import { computed, ref } from 'vue';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import GameRoomRanking from '@/components/GameRoomRanking.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import type { RoomLine } from '@/composables/useGameRoom';
import { focusRingClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { CHAMELEON_CLUE_MAX_LENGTH } from '@/lib/games';
import type { GameChameleonRound, GamePlayParticipant } from '@/types/models';

const props = defineProps<{
    round: GameChameleonRound | null;
    myRole: 'chameleon' | 'insider' | null;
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
    togglePause: [];
    requestEnd: [];
    leave: [];
}>();

const clueDraft = ref('');
const isBusy = ref(false);
const isRankingOpen = ref(false);
const isChatOpen = ref(false);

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

const isMyTurn = computed(
    () => !props.isPaused && props.round?.status === 'giving_clues' && props.round.current_speaker_id === props.myId && props.myId !== '',
);
const canVote = computed(() => !props.isPaused && props.round?.status === 'voting' && props.myRole !== null);
const canGuess = computed(() => !props.isPaused && props.round?.status === 'guessing' && props.myRole === 'chameleon');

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

async function sendClue(): Promise<void> {
    const text = clueDraft.value.trim();
    if (!text) {
        return;
    }
    clueDraft.value = '';
    try {
        await run(() => props.submitClue(text));
    } catch {
        clueDraft.value = text;
    }
}
</script>

<template>
    <main class="flex min-h-0 w-full flex-1 flex-col gap-2 overflow-hidden px-2 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))] sm:px-4 sm:pt-2 sm:pb-3">
        <!-- Top Bar -->
        <header class="shrink-0 rounded-xl border border-zinc-200 bg-white px-2.5 py-2 sm:px-3 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex min-w-0 items-center gap-2 text-xs sm:text-sm">
                    <span v-if="round" class="font-semibold text-zinc-900 dark:text-zinc-100">
                        {{ $t('room.chameleon.round', { n: round.number }) }}
                    </span>
                    <span v-if="round && round.status === 'giving_clues'" class="text-zinc-500 dark:text-zinc-400">
                        {{ $t('room.chameleon.lap', { current: round.current_lap, total: round.total_laps }) }}
                    </span>
                    <span
                        v-if="myRole"
                        class="rounded-full px-2 py-0.5 text-xs font-semibold"
                        :class="
                            myRole === 'chameleon'
                                ? 'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200'
                                : 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200'
                        "
                    >
                        {{ $t(`room.chameleon.roles.${myRole}`) }}
                    </span>
                    <span
                        v-if="timer"
                        class="inline-flex items-center gap-1 rounded-md bg-zinc-100 px-2 py-0.5 font-semibold tabular-nums dark:bg-zinc-800"
                        role="timer"
                    >
                        <AppIcon name="clock" class="size-3.5!" />
                        {{ timer }}
                    </span>
                </div>

                <div class="flex shrink-0 items-center gap-1">
                    <button
                        type="button"
                        class="inline-flex h-9 items-center gap-1 rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 text-xs font-medium dark:border-zinc-700 dark:bg-zinc-800"
                        :class="focusRingClass"
                        @click="isRankingOpen = true"
                    >
                        <AppIcon name="players" class="size-4!" />
                    </button>
                    <button
                        v-if="!isPaused"
                        type="button"
                        class="inline-flex h-9 items-center gap-1 rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 text-xs font-medium lg:hidden dark:border-zinc-700 dark:bg-zinc-800"
                        :class="focusRingClass"
                        @click="isChatOpen = true"
                    >
                        {{ $t('room.chat.message') }}
                    </button>
                    <GameRoomControls />
                    <button
                        v-if="isOrganizer"
                        type="button"
                        class="flex size-9 items-center justify-center rounded-lg text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        :class="focusRingClass"
                        @click="emit('togglePause')"
                    >
                        <AppIcon :name="isPaused ? 'play' : 'pause'" />
                    </button>
                    <button
                        v-if="isOrganizer"
                        type="button"
                        class="flex size-9 items-center justify-center rounded-lg text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/40"
                        :class="focusRingClass"
                        @click="emit('requestEnd')"
                    >
                        <AppIcon name="stop" />
                    </button>
                    <button
                        type="button"
                        class="flex size-9 items-center justify-center rounded-lg text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        :class="focusRingClass"
                        @click="emit('leave')"
                    >
                        <AppIcon name="close" />
                    </button>
                </div>
            </div>
        </header>

        <GameRoomChat
            v-if="isPaused"
            :lines="lines"
            :participants="participants"
            :my-id="myId"
            :field-label="$t('room.chat.message')"
            :send="send"
            :read-only="readOnly || watching"
        />

        <div v-else-if="round" class="flex min-h-0 flex-1 gap-2 overflow-hidden">
            <section class="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto rounded-xl border border-zinc-200 bg-white p-3 sm:p-4 dark:border-zinc-800 dark:bg-zinc-900">
                <!-- Role hint banner -->
                <p
                    v-if="myRole && (round.status === 'giving_clues' || round.status === 'voting')"
                    class="rounded-lg px-3 py-2 text-center text-xs sm:text-sm font-medium"
                    :class="
                        myRole === 'chameleon'
                            ? 'bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200'
                            : 'bg-emerald-50 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200'
                    "
                >
                    {{ $t(myRole === 'chameleon' ? 'room.chameleon.roleHintChameleon' : 'room.chameleon.roleHintInsider') }}
                </p>

                <!-- Guessing / Reveal banners -->
                <div
                    v-if="round.status === 'guessing'"
                    class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-center text-sm font-semibold text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
                >
                    {{
                        canGuess
                            ? $t('room.chameleon.guessingPrompt')
                            : $t('room.chameleon.waitingChameleonGuess', { name: nameOf(round.chameleon_id) })
                    }}
                </div>

                <div
                    v-else-if="round.status === 'revealing'"
                    class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 text-center dark:border-zinc-700 dark:bg-zinc-800/60"
                >
                    <p v-if="round.outcome" class="text-base font-bold">{{ $t(`room.chameleon.outcomes.${round.outcome}`) }}</p>
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">
                        {{ $t('room.chameleon.chameleonWas', { name: nameOf(round.chameleon_id) }) }}
                        · {{ $t('room.chameleon.secretWord') }}: <strong>{{ round.secret_word }}</strong>
                    </p>
                    <button
                        v-if="isOrganizer"
                        type="button"
                        :disabled="isBusy"
                        :class="[primaryButtonClass, 'mt-3 justify-center']"
                        @click="run(() => nextRound())"
                    >
                        {{ $t('room.chameleon.nextRound') }}
                    </button>
                </div>

                <!-- Word Grid -->
                <div class="grid gap-2" :class="gridColsClass">
                    <button
                        v-for="(word, idx) in round.grid_words"
                        :key="`${idx}-${word.name}`"
                        type="button"
                        :disabled="!canGuess || isBusy"
                        class="flex min-h-14 flex-col items-center justify-center rounded-xl border px-2 py-3 text-center transition-colors disabled:cursor-default"
                        :class="[
                            round.secret_word_index === idx
                                ? 'border-emerald-500 bg-emerald-50 text-emerald-900 font-bold dark:border-emerald-400 dark:bg-emerald-950/50 dark:text-emerald-100'
                                : round.chameleon_guess_index === idx && round.status === 'revealing'
                                  ? 'border-red-400 bg-red-50 text-red-900 dark:border-red-700 dark:bg-red-950/40 dark:text-red-200'
                                  : canGuess
                                    ? 'border-zinc-300 bg-zinc-50 hover:border-amber-500 hover:bg-amber-50 dark:border-zinc-700 dark:bg-zinc-800 dark:hover:border-amber-400'
                                    : 'border-zinc-200 bg-zinc-50 text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800/70 dark:text-zinc-100',
                        ]"
                        @click="canGuess && run(() => submitGuess(idx))"
                    >
                        <span class="text-sm font-medium">{{ word.name }}</span>
                        <span v-if="word.word_group_name" class="mt-0.5 text-[10px] text-zinc-500 dark:text-zinc-400">
                            {{ word.word_group_name }}
                        </span>
                    </button>
                </div>

                <!-- Clue Turn Input -->
                <div v-if="round.status === 'giving_clues'" class="rounded-xl border border-zinc-200 bg-zinc-50/70 p-3 dark:border-zinc-700 dark:bg-zinc-800/40">
                    <template v-if="isMyTurn">
                        <p class="mb-2 text-xs font-semibold text-brand-700 dark:text-brand-300">{{ $t('room.chameleon.yourTurnClue') }}</p>
                        <form class="flex gap-2" @submit.prevent="sendClue">
                            <input
                                v-model="clueDraft"
                                type="text"
                                :maxlength="CHAMELEON_CLUE_MAX_LENGTH"
                                :placeholder="$t('room.chameleon.cluePlaceholder')"
                                class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950"
                                :class="focusRingClass"
                            />
                            <button type="submit" :disabled="isBusy || !clueDraft.trim()" :class="primaryButtonClass">
                                {{ $t('room.chameleon.sendClue') }}
                            </button>
                        </form>
                    </template>
                    <p v-else class="text-center text-sm text-zinc-600 dark:text-zinc-300">
                        {{ $t('room.chameleon.waitingClue', { name: nameOf(round.current_speaker_id) }) }}
                    </p>
                </div>

                <!-- Voting -->
                <div v-if="round.status === 'voting'" class="space-y-2 rounded-xl border border-zinc-200 bg-zinc-50/70 p-3 dark:border-zinc-700 dark:bg-zinc-800/40">
                    <div class="flex items-center justify-between text-xs text-zinc-500 dark:text-zinc-400">
                        <span class="font-semibold text-zinc-800 dark:text-zinc-200">{{ $t('room.chameleon.votingPrompt') }}</span>
                        <span>{{ $t('room.chameleon.votesCount', { count: round.votes_count, total: roundPlayers.length }) }}</span>
                    </div>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <button
                            v-for="player in roundPlayers.filter((p) => p.id !== myId)"
                            :key="player.id"
                            type="button"
                            :disabled="!canVote || isBusy"
                            :class="[myVote === player.id ? primaryButtonClass : secondaryButtonClass, 'justify-center']"
                            @click="run(() => vote(player.id))"
                        >
                            {{ player.name }}
                        </button>
                    </div>
                </div>

                <!-- Clue Trail -->
                <div v-if="round.clues.length > 0" class="space-y-1.5">
                    <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ $t('room.chameleon.cluesTitle') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <span
                            v-for="clue in round.clues"
                            :key="clue.id"
                            class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1 text-sm dark:border-zinc-700 dark:bg-zinc-800"
                        >
                            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ nameOf(clue.author_id) }}:</span>
                            <strong class="ml-1">{{ clue.text }}</strong>
                        </span>
                    </div>
                </div>
            </section>

            <aside class="hidden w-80 shrink-0 lg:flex xl:w-96">
                <GameRoomChat
                    :lines="lines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="$t('room.chat.message')"
                    :send="send"
                    :read-only="readOnly || watching"
                />
            </aside>
        </div>

        <ModalDialog v-model:open="isRankingOpen" :title="$t('room.results.ranking')">
            <GameRoomRanking :participants="participants" :turn="null" :my-id="myId" />
        </ModalDialog>

        <ModalDialog v-model:open="isChatOpen" :title="$t('room.chat.message')">
            <div class="flex h-[60vh] flex-col">
                <GameRoomChat
                    :lines="lines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="$t('room.chat.message')"
                    :send="send"
                    :read-only="readOnly || watching"
                />
            </div>
        </ModalDialog>
    </main>
</template>
