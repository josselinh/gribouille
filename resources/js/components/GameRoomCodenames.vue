<script setup lang="ts">
import { computed, ref } from 'vue';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import type { RoomLine } from '@/composables/useGameRoom';
import { focusRingClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { CODENAMES_CLUE_MAX_LENGTH } from '@/lib/games';
import type { GameCodenamesCard, GameCodenamesRound, GamePlayParticipant, GameTeam } from '@/types/models';

const props = defineProps<{
    round: GameCodenamesRound | null;
    teamAScore: number;
    teamBScore: number;
    teamARemaining: number;
    teamBRemaining: number;
    myId: string;
    myRole: 'spymaster' | 'operative' | null;
    myTeam: GameTeam | null;
    participants: GamePlayParticipant[];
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
    togglePause: [];
    requestEnd: [];
    leave: [];
}>();

const clueWord = ref('');
const clueCount = ref(1);
const isBusy = ref(false);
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

const isActiveSpymaster = computed(
    () =>
        !props.isPaused &&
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
const isChatReadOnly = computed(
    () => Boolean(props.readOnly || props.watching || (props.myRole === 'spymaster' && props.round?.status !== 'revealing')),
);
const gridColsClass = computed(() =>
    (props.round?.cards.length ?? 25) <= 16 ? 'grid-cols-4' : 'grid-cols-4 sm:grid-cols-5',
);

function cardClass(card: GameCodenamesCard): string {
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

async function sendClue(): Promise<void> {
    const word = clueWord.value.trim();
    if (!word) {
        return;
    }
    clueWord.value = '';
    try {
        await run(() => props.submitClue(word, clueCount.value));
    } catch {
        clueWord.value = word;
    }
}
</script>

<template>
    <main class="flex min-h-0 w-full flex-1 flex-col gap-2 overflow-hidden px-2 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))] sm:px-4 sm:pt-2 sm:pb-3">
        <!-- Top Bar -->
        <header class="shrink-0 rounded-xl border border-zinc-200 bg-white px-2.5 py-2 sm:px-3 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex min-w-0 items-center gap-2 text-xs sm:text-sm">
                    <span class="rounded-lg bg-blue-50 px-2 py-1 font-bold text-blue-700 tabular-nums dark:bg-blue-950/50 dark:text-blue-300">
                        A: {{ teamARemaining }}
                    </span>
                    <span class="text-xs font-semibold text-zinc-400 tabular-nums">({{ teamAScore }}–{{ teamBScore }})</span>
                    <span class="rounded-lg bg-rose-50 px-2 py-1 font-bold text-rose-700 tabular-nums dark:bg-rose-950/50 dark:text-rose-300">
                        B: {{ teamBRemaining }}
                    </span>
                    <span
                        v-if="myRole"
                        class="hidden rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-700 sm:inline-block dark:bg-zinc-800 dark:text-zinc-200"
                    >
                        {{ $t(`room.codenames.roles.${myRole}`) }}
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
                <!-- Status / Clue Banner -->
                <div
                    v-if="round.status === 'revealing'"
                    class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 text-center dark:border-zinc-700 dark:bg-zinc-800/60"
                >
                    <p v-if="round.outcome" class="text-base font-bold">{{ $t(`room.codenames.outcomes.${round.outcome}`) }}</p>
                    <button
                        v-if="isOrganizer"
                        type="button"
                        :disabled="isBusy"
                        :class="[primaryButtonClass, 'mt-3 justify-center']"
                        @click="run(() => nextRound())"
                    >
                        {{ $t('room.codenames.nextRound') }}
                    </button>
                </div>

                <div
                    v-else-if="round.status === 'guessing' && round.current_clue_word"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-xl border px-3 py-2"
                    :class="
                        round.current_team === 'a'
                            ? 'border-blue-300 bg-blue-50 dark:border-blue-800 dark:bg-blue-950/40'
                            : 'border-rose-300 bg-rose-50 dark:border-rose-800 dark:bg-rose-950/40'
                    "
                >
                    <div class="flex items-center gap-2 text-sm">
                        <strong class="text-base uppercase">{{ $t('room.codenames.clueDisplay', { word: round.current_clue_word, count: round.current_clue_count }) }}</strong>
                        <span class="text-xs text-zinc-600 dark:text-zinc-300">
                            {{
                                round.guesses_remaining === null
                                    ? $t('room.codenames.guessesUnlimited')
                                    : $t('room.codenames.guessesLeft', round.guesses_remaining)
                            }}
                        </span>
                    </div>
                    <button
                        v-if="isActiveOperative && round.guesses_made_this_turn >= 1"
                        type="button"
                        :disabled="isBusy"
                        :class="[secondaryButtonClass, 'px-3! py-1! text-xs!']"
                        @click="run(() => endTurn())"
                    >
                        {{ $t('room.codenames.endTurn') }}
                    </button>
                </div>

                <div v-else-if="isActiveSpymaster" class="rounded-xl border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-800/40">
                    <form class="flex flex-wrap items-center gap-2" @submit.prevent="sendClue">
                        <input
                            v-model="clueWord"
                            type="text"
                            :maxlength="CODENAMES_CLUE_MAX_LENGTH"
                            :placeholder="$t('room.codenames.cluePlaceholder')"
                            class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950"
                            :class="focusRingClass"
                        />
                        <select
                            v-model.number="clueCount"
                            class="rounded-lg border border-zinc-300 bg-white px-2.5 py-2 text-sm tabular-nums dark:border-zinc-700 dark:bg-zinc-950"
                        >
                            <option v-for="n in 10" :key="n - 1" :value="n - 1">{{ n - 1 }}</option>
                        </select>
                        <button type="submit" :disabled="isBusy || !clueWord.trim()" :class="primaryButtonClass">
                            {{ $t('room.codenames.sendClue') }}
                        </button>
                    </form>
                </div>

                <p v-else class="rounded-lg bg-zinc-100 px-3 py-2 text-center text-sm text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">
                    {{
                        round.status === 'giving_clue'
                            ? $t('room.codenames.waitingClue', { team: $t(round.current_team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB') })
                            : $t('room.codenames.waitingGuesses', { team: $t(round.current_team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB') })
                    }}
                </p>

                <!-- Card Grid -->
                <div class="grid gap-1.5 sm:gap-2" :class="gridColsClass">
                    <button
                        v-for="card in round.cards"
                        :key="card.index"
                        type="button"
                        :disabled="!isActiveOperative || card.revealed || isBusy"
                        class="flex min-h-14 sm:min-h-16 flex-col items-center justify-center rounded-lg border-2 px-1.5 py-2 text-center text-xs sm:text-sm font-semibold uppercase tracking-wide transition-colors disabled:cursor-default"
                        :class="cardClass(card)"
                        @click="isActiveOperative && !card.revealed && run(() => guessCard(card.index))"
                    >
                        <span class="break-words">{{ card.word }}</span>
                        <span v-if="card.kind === 'assassin' && (card.revealed || myRole === 'spymaster' || round.status === 'revealing')" class="mt-0.5 text-[10px] font-bold">
                            ✕
                        </span>
                    </button>
                </div>

                <!-- Clue history -->
                <div v-if="round.clue_history.length > 0" class="space-y-1.5">
                    <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ $t('room.codenames.historyTitle') }}</p>
                    <div class="flex flex-wrap gap-1.5">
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

            <aside class="hidden w-80 shrink-0 lg:flex xl:w-96">
                <div class="flex min-h-0 flex-1 flex-col gap-1">
                    <p v-if="myRole === 'spymaster' && round.status !== 'revealing'" class="text-center text-[11px] text-zinc-500 dark:text-zinc-400">
                        {{ $t('room.codenames.spymasterChatMuted') }}
                    </p>
                    <GameRoomChat
                        :lines="lines"
                        :participants="participants"
                        :my-id="myId"
                        :field-label="$t('room.chat.message')"
                        :send="send"
                        :read-only="isChatReadOnly"
                    />
                </div>
            </aside>
        </div>

        <ModalDialog v-model:open="isChatOpen" :title="$t('room.chat.message')">
            <div class="flex h-[60vh] flex-col">
                <GameRoomChat
                    :lines="lines"
                    :participants="participants"
                    :my-id="myId"
                    :field-label="$t('room.chat.message')"
                    :send="send"
                    :read-only="isChatReadOnly"
                />
            </div>
        </ModalDialog>
    </main>
</template>
