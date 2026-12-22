<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { telephoneStepDrawingUrl } from '@/api/gamePlays';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomReactionsBar from '@/components/GameRoomReactionsBar.vue';
import GameRoomReactionsOverlay from '@/components/GameRoomReactionsOverlay.vue';
import type { RoomReactionBubble, RoomReactionKind } from '@/composables/useGameRoom';
import { useToasts } from '@/composables/useToasts';
import { focusRingClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import type { GamePlayParticipant, GameTelephoneRevealedChain, GameTelephoneRound } from '@/types/models';

/**
 * Reveal screen of a Telephone round: displays the active album (chain) step by step (starting word -> drawings ->
 * descriptions) with quick reactions, drawing reporting for players, and organizer controls to step through chains,
 * start another round, or end the game.
 */
const props = defineProps<{
    gameId: string;
    round: GameTelephoneRound;
    chains: GameTelephoneRevealedChain[];
    participants: GamePlayParticipant[];
    myId: string;
    isOrganizer: boolean;
    connectedCount: number;
    readOnly?: boolean;
    reactions: RoomReactionBubble[];
    sendReaction: (kind: RoomReactionKind) => void;
    advanceReveal: () => Promise<void>;
    jumpReveal: (chainIndex: number, stepNumber: number) => Promise<void>;
    nextRound: () => Promise<void>;
    reportStep: (stepId: string) => Promise<void>;
    requestEnd: () => void;
}>();

const { t } = useI18n();
const { showToast } = useToasts();
const feedEl = ref<HTMLElement | null>(null);
const isBusy = ref(false);
const reportingId = ref<string | null>(null);

const activeChain = computed(() => props.chains.find((chain) => chain.position === props.round.reveal_chain_index) ?? props.chains.at(-1) ?? null);
const canGoPrevious = computed(() => props.round.reveal_chain_index > 0 || props.round.reveal_step_number > 0);
const canGoNextAlbum = computed(() => props.round.reveal_chain_index + 1 < props.round.chains_count);

function participantName(userId: string | null): string {
    if (!userId) {
        return '';
    }

    return props.participants.find((participant) => participant.id === userId)?.name ?? '';
}

watch(
    [() => props.round.reveal_chain_index, () => props.round.reveal_step_number],
    async () => {
        await nextTick();
        if (feedEl.value) {
            feedEl.value.scrollTo({ top: feedEl.value.scrollHeight, behavior: 'smooth' });
        }
    },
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

async function goPrevious(): Promise<void> {
    if (props.round.reveal_step_number > 0) {
        await run(() => props.jumpReveal(props.round.reveal_chain_index, props.round.reveal_step_number - 1));
    } else if (props.round.reveal_chain_index > 0) {
        await run(() => props.jumpReveal(props.round.reveal_chain_index - 1, props.round.total_steps));
    }
}

async function handleReport(stepId: string): Promise<void> {
    if (reportingId.value !== null) {
        return;
    }
    reportingId.value = stepId;
    try {
        await props.reportStep(stepId);
        showToast(t('room.telephone.reported'), 'info');
    } catch {
        showToast(t('common.unexpectedError'), 'error');
    } finally {
        reportingId.value = null;
    }
}
</script>

<template>
    <div class="relative flex min-h-0 flex-1 flex-col gap-2 overflow-hidden rounded-lg border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-zinc-200 px-3 py-2 sm:px-4 dark:border-zinc-800">
            <div class="min-w-0">
                <p class="text-xs font-medium text-brand-700 dark:text-brand-300">
                    {{ $t('room.telephone.round', { n: round.number }) }} · {{ $t('room.telephone.albumProgress', { current: round.reveal_chain_index + 1, total: round.chains_count }) }}
                </p>
                <h2 class="truncate text-base font-semibold">
                    {{ activeChain?.owner_id ? $t('room.telephone.albumOf', { name: participantName(activeChain.owner_id) }) : $t('room.telephone.revealTitle') }}
                </h2>
            </div>
            <GameRoomReactionsBar v-if="!readOnly" @react="sendReaction" />
        </div>

        <div ref="feedEl" class="relative flex-1 space-y-3 overflow-y-auto p-3 sm:p-4">
            <GameRoomReactionsOverlay :reactions="reactions" />

            <template v-if="activeChain">
                <!-- Starting word card -->
                <div class="mx-auto max-w-lg rounded-xl border border-brand-200 bg-brand-50/70 p-4 text-center dark:border-brand-900 dark:bg-brand-950/40">
                    <p class="text-xs font-medium text-brand-700 dark:text-brand-300">{{ $t('room.telephone.startingWord') }}</p>
                    <p class="mt-1 text-2xl font-bold text-zinc-900 dark:text-zinc-100">{{ activeChain.word }}</p>
                    <p v-if="activeChain.word_group_name" class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                        {{ $t('room.turn.category', { name: activeChain.word_group_name }) }}
                    </p>
                </div>

                <!-- Revealed steps -->
                <div v-for="step in activeChain.steps" :key="step.id" class="mx-auto max-w-lg">
                    <div class="mb-1 flex items-center justify-between text-xs text-zinc-500 dark:text-zinc-400">
                        <span class="font-medium">{{ participantName(step.author_id) }}</span>
                        <span>{{ $t(step.kind === 'draw' ? 'room.telephone.kindDraw' : 'room.telephone.kindDescribe') }}</span>
                    </div>

                    <template v-if="step.kind === 'draw'">
                        <div class="relative overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700">
                            <img
                                v-if="step.has_drawing"
                                :src="telephoneStepDrawingUrl(gameId, step.id)"
                                :alt="activeChain.word"
                                class="aspect-[4/3] w-full bg-white object-contain"
                            />
                            <div v-else class="flex aspect-[4/3] items-center justify-center bg-zinc-50 p-4 text-center text-sm text-zinc-500 dark:bg-zinc-950 dark:text-zinc-400">
                                {{ step.is_hidden ? $t('room.telephone.drawingHidden') : $t('room.results.noDrawing') }}
                            </div>
                            <div v-if="step.has_drawing" class="absolute top-2 right-2 flex items-center gap-1.5">
                                <a
                                    :href="telephoneStepDrawingUrl(gameId, step.id)"
                                    :download="`telephone-round-${round.number}-step-${step.step_number}.png`"
                                    class="flex size-8 items-center justify-center rounded-lg border border-zinc-200/80 bg-white/85 text-zinc-600 backdrop-blur-xs transition-colors hover:text-zinc-900 dark:border-zinc-700/80 dark:bg-zinc-900/85 dark:text-zinc-300 dark:hover:text-zinc-100"
                                    :class="focusRingClass"
                                    :title="$t('room.telephone.downloadDrawing')"
                                >
                                    <AppIcon name="download" />
                                    <span class="sr-only">{{ $t('room.telephone.downloadDrawing') }}</span>
                                </a>
                                <button
                                    v-if="myId && step.author_id !== myId"
                                    type="button"
                                    class="flex size-8 items-center justify-center rounded-lg border border-zinc-200/80 bg-white/85 text-zinc-500 backdrop-blur-xs transition-colors hover:text-red-700 disabled:opacity-60 dark:border-zinc-700/80 dark:bg-zinc-900/85 dark:text-zinc-400 dark:hover:text-red-400"
                                    :class="[focusRingClass, { 'text-red-700 dark:text-red-400': step.reported_by_me }]"
                                    :disabled="step.reported_by_me || reportingId === step.id"
                                    @click="handleReport(step.id)"
                                >
                                    <AppIcon name="flag" />
                                    <span class="sr-only">{{ step.reported_by_me ? $t('room.report.done') : $t('room.report.button') }}</span>
                                </button>
                            </div>
                        </div>
                    </template>

                    <div
                        v-else
                        class="rounded-xl border border-zinc-200 bg-zinc-50 px-4 py-3 text-base dark:border-zinc-700 dark:bg-zinc-800/70"
                    >
                        <p v-if="step.description" class="font-medium text-zinc-900 dark:text-zinc-100">“{{ step.description }}”</p>
                        <p v-else class="text-sm text-zinc-500 italic dark:text-zinc-400">{{ $t('room.telephone.noDescription') }}</p>
                    </div>
                </div>
            </template>
        </div>

        <!-- Organizer reveal controls -->
        <div
            v-if="isOrganizer"
            class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-zinc-200 bg-zinc-50/70 px-3 py-2 sm:px-4 dark:border-zinc-800 dark:bg-zinc-950/50"
        >
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" :class="secondaryButtonClass" :disabled="isBusy || !canGoPrevious" @click="goPrevious">
                    <AppIcon name="chevron-left" />
                    {{ $t('room.telephone.previous') }}
                </button>
                <button v-if="!round.is_reveal_complete" type="button" :class="primaryButtonClass" :disabled="isBusy" @click="run(advanceReveal)">
                    {{ $t('room.telephone.next') }}
                    <AppIcon name="chevron-right" />
                </button>
                <button v-if="canGoNextAlbum" type="button" :class="secondaryButtonClass" :disabled="isBusy" @click="run(() => jumpReveal(round.reveal_chain_index + 1, 0))">
                    {{ $t('room.telephone.nextAlbum') }}
                </button>
            </div>

            <div v-if="round.is_reveal_complete" class="flex flex-wrap items-center gap-2">
                <button type="button" :class="primaryButtonClass" :disabled="isBusy || connectedCount < 3" @click="run(nextRound)">
                    <AppIcon name="play" />
                    {{ $t('room.telephone.newRound') }}
                </button>
                <button type="button" :class="secondaryButtonClass" :disabled="isBusy" @click="requestEnd">
                    {{ $t('room.end.button') }}
                </button>
            </div>
        </div>
    </div>
</template>
