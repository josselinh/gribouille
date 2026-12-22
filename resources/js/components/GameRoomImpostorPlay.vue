<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { impostorRoundDrawingUrl, uploadImpostorDrawing } from '@/api/gamePlays';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomImpostorCanvas from '@/components/GameRoomImpostorCanvas.vue';
import GameRoomReactionsBar from '@/components/GameRoomReactionsBar.vue';
import GameRoomReactionsOverlay from '@/components/GameRoomReactionsOverlay.vue';
import type { RoomChannel, RoomReactionBubble, RoomReactionKind } from '@/composables/useGameRoom';
import { useToasts } from '@/composables/useToasts';
import { focusRingClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { GAME_IMPOSTOR_MIN_CAPACITY, IMPOSTOR_GUESS_MAX_LENGTH } from '@/lib/games';
import type { GameImpostorRound, GamePlayParticipant } from '@/types/models';

/**
 * Active Impostor round UI (used for both players and spectators): role banner, interactive player color strip
 * (click/hover a player to isolate their strokes on the canvas), shared 1-stroke-per-turn canvas, voting panel,
 * last-chance word guess form, and reveal summary with organizer controls.
 */
const props = defineProps<{
    gameId: string;
    round: GameImpostorRound;
    myRole: 'impostor' | 'artist' | null;
    myVote: string | null;
    myId: string;
    participants: GamePlayParticipant[];
    channel: RoomChannel | null;
    isOrganizer: boolean;
    connectedCount: number;
    isPaused: boolean;
    readOnly?: boolean;
    reactions: RoomReactionBubble[];
    sendReaction: (kind: RoomReactionKind) => void;
    submitStroke: (points: number[], size: number) => Promise<void>;
    vote: (accusedId: string) => Promise<void>;
    submitGuess: (guess: string) => Promise<void>;
    nextRound: () => Promise<void>;
    reportRound: (roundId: string, drawing?: Blob | null) => Promise<void>;
    requestEnd: () => void;
}>();

const { t } = useI18n();
const { showToast } = useToasts();
const canvasRef = ref<InstanceType<typeof GameRoomImpostorCanvas> | null>(null);
const highlightedAuthorId = ref<string | null>(null);
const guessInput = ref('');
const isBusy = ref(false);
const uploadedRoundId = ref<string | null>(null);

const myColor = computed(() => props.round.players.find((entry) => entry.user_id === props.myId)?.color ?? '#000000');
const canDraw = computed(() => !props.isPaused && props.round.status === 'drawing' && props.round.current_drawer_id === props.myId && props.myId !== '');
const isImpostor = computed(() => props.myRole === 'impostor');
const canVote = computed(() => !props.isPaused && props.round.status === 'voting' && props.myRole !== null);
const canGuess = computed(() => !props.isPaused && props.round.status === 'guessing' && isImpostor.value);

function participantName(userId: string | null): string {
    if (!userId) {
        return '';
    }

    return props.participants.find((participant) => participant.id === userId)?.name ?? '';
}

function votesFor(userId: string): number {
    return props.round.votes.filter((entry) => entry.accused_id === userId).length;
}

function toggleHighlight(userId: string): void {
    highlightedAuthorId.value = highlightedAuthorId.value === userId ? null : userId;
}

watch(
    () => props.round.id,
    () => {
        highlightedAuthorId.value = null;
        guessInput.value = '';
        uploadedRoundId.value = null;
    },
);

/* Capture and persist the collective canvas snapshot once drawing finishes. */
watch(
    () => [props.round.id, props.round.status, props.round.has_drawing] as const,
    async ([roundId, status, hasDrawing]) => {
        if (status === 'drawing' || hasDrawing || props.myRole === null || uploadedRoundId.value === roundId) {
            return;
        }
        uploadedRoundId.value = roundId;
        try {
            await nextTick();
            const blob = await canvasRef.value?.snapshot();
            if (blob) {
                await uploadImpostorDrawing(props.gameId, roundId, blob);
            }
        } catch {
            // Another client may upload it concurrently; ignore.
        }
    },
    { immediate: true, flush: 'post' },
);

async function run(action: () => Promise<void>): Promise<void> {
    if (isBusy.value) {
        return;
    }
    isBusy.value = true;
    try {
        await action();
    } catch {
        showToast(t('common.unexpectedError'), 'error');
    } finally {
        isBusy.value = false;
    }
}

async function handleStroke(points: number[], size: number): Promise<void> {
    await run(() => props.submitStroke(points, size));
}

async function handleReport(): Promise<void> {
    await run(async () => {
        const blob = await canvasRef.value?.snapshot();
        await props.reportRound(props.round.id, blob ?? null);
        showToast(t('room.telephone.reported'), 'info');
    });
}
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col gap-2 overflow-y-auto">
        <!-- Role banner -->
        <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 rounded-lg border border-zinc-200 bg-white px-3 py-2 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="min-w-0">
                <template v-if="round.status === 'revealing'">
                    <p class="font-semibold text-brand-700 dark:text-brand-300">
                        {{ round.outcome ? $t(`room.impostor.outcomes.${round.outcome}`) : $t('room.impostor.revealTitle') }}
                    </p>
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">
                        {{ $t('room.impostor.revealDetails', { word: round.word ?? '', name: participantName(round.impostor_id) }) }}
                        <template v-if="round.impostor_guess"> · {{ $t('room.impostor.guessedWord', { guess: round.impostor_guess }) }}</template>
                    </p>
                </template>
                <template v-else-if="myRole === 'impostor'">
                    <p class="font-semibold text-rose-700 dark:text-rose-400">{{ $t('room.impostor.youAreImpostor') }}</p>
                    <p v-if="round.word_group_name" class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ $t('room.turn.category', { name: round.word_group_name }) }}
                    </p>
                </template>
                <template v-else-if="myRole === 'artist'">
                    <p class="font-semibold">
                        {{ $t('room.impostor.secretWord', { word: round.word ?? '' }) }}
                    </p>
                    <p v-if="round.word_group_name" class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ $t('room.turn.category', { name: round.word_group_name }) }}
                    </p>
                </template>
                <template v-else>
                    <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">
                        {{ $t('room.impostor.watchingRound', { n: round.number }) }}
                    </p>
                </template>
            </div>
            <div class="flex shrink-0 items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                <span v-if="round.status === 'drawing'" class="rounded-md bg-zinc-100 px-2 py-1 font-medium tabular-nums dark:bg-zinc-800">
                    {{ $t('room.impostor.lap', { current: round.current_lap, total: round.total_laps }) }}
                </span>
                <span v-else-if="round.status === 'voting'" class="rounded-md bg-zinc-100 px-2 py-1 font-medium tabular-nums dark:bg-zinc-800">
                    {{ $t('room.impostor.votesProgress', { voted: round.votes_count, total: round.players.length }) }}
                </span>
                <GameRoomReactionsBar v-if="!readOnly && round.status === 'revealing'" @react="sendReaction" />
            </div>
        </div>

        <!-- Interactive player color strip (click to isolate strokes) -->
        <div class="flex shrink-0 flex-wrap gap-1.5">
            <button
                v-for="entry in round.players"
                :key="entry.user_id"
                type="button"
                class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium transition-colors"
                :class="[
                    focusRingClass,
                    highlightedAuthorId === entry.user_id
                        ? 'border-zinc-900 bg-zinc-900 text-white dark:border-zinc-100 dark:bg-zinc-100 dark:text-zinc-900'
                        : round.status === 'drawing' && round.current_drawer_id === entry.user_id
                          ? 'border-brand-500 bg-brand-50 text-brand-800 dark:border-brand-400 dark:bg-brand-950/60 dark:text-brand-200'
                          : 'border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800',
                ]"
                @click="toggleHighlight(entry.user_id)"
            >
                <span class="size-2.5 shrink-0 rounded-full border border-black/15" :style="{ backgroundColor: entry.color }" />
                <span class="max-w-28 truncate">{{ participantName(entry.user_id) }}</span>
                <AppIcon v-if="round.status === 'voting' && round.voted_user_ids.includes(entry.user_id)" name="check" class="size-3.5 text-emerald-600 dark:text-emerald-400" />
                <span v-else-if="round.status === 'revealing' && entry.user_id === round.impostor_id" class="text-[11px] font-semibold text-rose-600 dark:text-rose-400">
                    ({{ $t('room.impostor.impostorBadge') }})
                </span>
                <span v-if="round.status === 'revealing' && votesFor(entry.user_id) > 0" class="rounded-full bg-zinc-200 px-1.5 text-[10px] tabular-nums text-zinc-800 dark:bg-zinc-700 dark:text-zinc-100">
                    {{ votesFor(entry.user_id) }}
                </span>
            </button>
        </div>

        <!-- Shared canvas -->
        <div class="relative mx-auto w-full max-w-2xl">
            <GameRoomImpostorCanvas
                ref="canvasRef"
                :round-id="round.id"
                :channel="channel"
                :strokes="round.strokes"
                :can-draw="canDraw"
                :my-color="myColor"
                :current-drawer-id="round.current_drawer_id"
                :highlighted-author-id="highlightedAuthorId"
                @submit-stroke="handleStroke"
            >
                <template #overlay>
                    <GameRoomReactionsOverlay :reactions="reactions" />
                    <div
                        v-if="round.is_hidden"
                        class="absolute inset-0 flex items-center justify-center rounded-lg bg-zinc-100 p-4 text-center text-sm text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                    >
                        {{ $t('room.telephone.drawingHidden') }}
                    </div>
                    <div v-else-if="round.status !== 'drawing'" class="absolute top-2 right-2 flex items-center gap-1.5">
                        <a
                            v-if="round.has_drawing"
                            :href="impostorRoundDrawingUrl(gameId, round.id)"
                            :download="`impostor-round-${round.number}.png`"
                            class="flex size-8 items-center justify-center rounded-lg border border-zinc-200/80 bg-white/85 text-zinc-600 backdrop-blur-xs transition-colors hover:text-zinc-900 dark:border-zinc-700/80 dark:bg-zinc-900/85 dark:text-zinc-300 dark:hover:text-zinc-100"
                            :class="focusRingClass"
                            :title="$t('room.telephone.downloadDrawing')"
                        >
                            <AppIcon name="download" />
                            <span class="sr-only">{{ $t('room.telephone.downloadDrawing') }}</span>
                        </a>
                        <button
                            v-if="myId"
                            type="button"
                            class="flex size-8 items-center justify-center rounded-lg border border-zinc-200/80 bg-white/85 text-zinc-500 backdrop-blur-xs transition-colors hover:text-red-700 disabled:opacity-60 dark:border-zinc-700/80 dark:bg-zinc-900/85 dark:text-zinc-400 dark:hover:text-red-400"
                            :class="[focusRingClass, { 'text-red-700 dark:text-red-400': round.reported_by_me }]"
                            :disabled="round.reported_by_me || isBusy"
                            @click="handleReport"
                        >
                            <AppIcon name="flag" />
                            <span class="sr-only">{{ round.reported_by_me ? $t('room.report.done') : $t('room.report.button') }}</span>
                        </button>
                    </div>
                </template>
            </GameRoomImpostorCanvas>
        </div>

        <!-- Voting panel -->
        <div v-if="canVote" class="rounded-lg border border-zinc-200 bg-white p-3 dark:border-zinc-800 dark:bg-zinc-900">
            <p class="text-sm font-medium">{{ $t('room.impostor.votePrompt') }}</p>
            <div class="mt-2 flex flex-wrap gap-2">
                <button
                    v-for="entry in round.players.filter((p) => p.user_id !== myId)"
                    :key="entry.user_id"
                    type="button"
                    :class="myVote === entry.user_id ? primaryButtonClass : secondaryButtonClass"
                    :disabled="isBusy"
                    @click="run(() => vote(entry.user_id))"
                >
                    <span class="size-2.5 shrink-0 rounded-full border border-black/15" :style="{ backgroundColor: entry.color }" />
                    {{ participantName(entry.user_id) }}
                </button>
            </div>
        </div>

        <!-- Last-chance guess panel -->
        <div v-if="round.status === 'guessing'" class="rounded-lg border border-amber-200 bg-amber-50/70 p-3 dark:border-amber-900 dark:bg-amber-950/40">
            <template v-if="canGuess">
                <form class="flex flex-col gap-2 sm:flex-row sm:items-center" @submit.prevent="run(() => submitGuess(guessInput))">
                    <label for="impostor-guess" class="text-sm font-medium">{{ $t('room.impostor.lastChancePrompt') }}</label>
                    <div class="flex flex-1 gap-2">
                        <input
                            id="impostor-guess"
                            v-model="guessInput"
                            type="text"
                            :maxlength="IMPOSTOR_GUESS_MAX_LENGTH"
                            :placeholder="$t('room.impostor.guessPlaceholder')"
                            class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-brand-500 focus:ring-1 focus:ring-brand-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
                        />
                        <button type="submit" :class="primaryButtonClass" :disabled="isBusy || guessInput.trim() === ''">
                            {{ $t('room.impostor.guessSubmit') }}
                        </button>
                    </div>
                </form>
            </template>
            <p v-else class="text-sm font-medium text-amber-900 dark:text-amber-200">
                {{ $t('room.impostor.waitingForGuess', { name: participantName(round.impostor_id) }) }}
            </p>
        </div>

        <!-- Organizer reveal actions -->
        <div v-if="round.status === 'revealing' && isOrganizer" class="flex shrink-0 flex-wrap items-center justify-end gap-2">
            <button type="button" :class="primaryButtonClass" :disabled="isBusy || connectedCount < GAME_IMPOSTOR_MIN_CAPACITY" @click="run(nextRound)">
                <AppIcon name="play" />
                {{ $t('room.telephone.newRound') }}
            </button>
            <button type="button" :class="secondaryButtonClass" :disabled="isBusy" @click="requestEnd">
                {{ $t('room.end.button') }}
            </button>
        </div>
    </div>
</template>
