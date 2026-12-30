<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { telephoneStepDrawingUrl } from '@/api/gamePlays';
import AppIcon from '@/components/AppIcon.vue';
import { useToasts } from '@/composables/useToasts';
import { focusRingClass } from '@/lib/buttons';
import type { GamePlayParticipant, GameTelephoneRevealedChain, GameTelephoneRound, GameTelephoneVoteValue } from '@/types/models';

/**
 * Reveal screen for a Telephone round: displays each album step by step with thumbs-up (+50) / thumbs-down (-25)
 * voting on the active step. The reveal advances automatically once every eligible connected player has voted
 * (or when the fallback timer expires).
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
    advanceReveal: () => Promise<void>;
    jumpReveal: (chainIndex: number, stepNumber: number) => Promise<void>;
    nextRound: () => Promise<void>;
    reportStep: (stepId: string) => Promise<void>;
    voteStep?: (stepId: string, value: GameTelephoneVoteValue) => Promise<void>;
    requestEnd: () => void;
}>();

const { t } = useI18n();
const { showToast } = useToasts();
const feedEl = ref<HTMLElement | null>(null);
const isVoting = ref(false);
const reportingId = ref<string | null>(null);

const activeChain = computed(
    () => props.chains.find((chain) => chain.position === props.round.reveal_chain_index) ?? props.chains.at(-1) ?? null,
);
const activeStep = computed(() => {
    const chain = activeChain.value;
    if (!chain || props.round.reveal_step_number < 1) {
        return null;
    }

    return chain.steps.find((step) => step.step_number === props.round.reveal_step_number) ?? null;
});
const canVoteActiveStep = computed(() => {
    const step = activeStep.value;
    if (!step || props.readOnly || !props.myId || !props.voteStep) {
        return false;
    }
    if (props.round.is_reveal_complete) {
        return false;
    }
    if (props.round.eligible_voters_count > 0 && props.round.active_vote_count >= props.round.eligible_voters_count) {
        return false;
    }
    if (step.author_id === props.myId || step.is_hidden) {
        return false;
    }
    if (step.kind === 'draw' && !step.has_drawing) {
        return false;
    }
    if (step.kind === 'describe' && !step.description?.trim()) {
        return false;
    }

    return true;
});
const isMyActiveStep = computed(() => Boolean(activeStep.value && props.myId && activeStep.value.author_id === props.myId));
const visiblePair = computed(() => {
    const chain = activeChain.value;
    if (!chain) {
        return null;
    }
    const steps = chain.steps;
    let lastDrawIndex = -1;
    for (let index = steps.length - 1; index >= 0; index--) {
        if (steps[index]?.kind === 'draw') {
            lastDrawIndex = index;
            break;
        }
    }
    if (lastDrawIndex === -1) {
        return {
            promptLabel: t('room.telephone.startingWord'),
            promptText: chain.word,
            wordGroupName: chain.word_group_name,
            steps,
        };
    }
    const previousStep = lastDrawIndex > 0 ? steps[lastDrawIndex - 1] : null;
    const isStartingWord = !(previousStep && previousStep.kind === 'describe');
    const promptLabel = isStartingWord
        ? t('room.telephone.startingWord')
        : t('room.telephone.stepDescribed', { name: participantName(previousStep.author_id) });
    const promptText = isStartingWord
        ? chain.word
        : previousStep.description
          ? `“${previousStep.description}”`
          : t('room.telephone.noDescription');

    return {
        promptLabel,
        promptText,
        wordGroupName: isStartingWord ? chain.word_group_name : null,
        steps: steps.slice(lastDrawIndex, lastDrawIndex + 2),
    };
});

function participantName(userId: string | null): string {
    return userId ? (props.participants.find((p) => p.id === userId)?.name ?? '') : '';
}

watch(
    [() => props.round.reveal_chain_index, () => props.round.reveal_step_number],
    async () => {
        await nextTick();
        feedEl.value?.scrollTo({ top: feedEl.value.scrollHeight, behavior: 'smooth' });
    },
);

async function handleVote(value: GameTelephoneVoteValue): Promise<void> {
    const step = activeStep.value;
    if (!step || !canVoteActiveStep.value || !props.voteStep || isVoting.value || step.my_vote === value) {
        return;
    }
    isVoting.value = true;
    try {
        await props.voteStep(step.id, value);
    } catch {
        showToast(t('common.unexpectedError'), 'error');
    } finally {
        isVoting.value = false;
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
    <div class="flex min-h-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white portrait:max-h-[calc(100%-8.25rem)] portrait:shrink-0 landscape:flex-1 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex shrink-0 items-center justify-between gap-3 border-b border-zinc-100 px-3 py-2 dark:border-zinc-800">
            <div class="min-w-0 shrink-0">
                <p class="text-[11px] font-medium text-brand-700 dark:text-brand-300">
                    {{ $t('room.telephone.round', { n: round.number }) }} · {{ $t('room.telephone.albumProgress', { current: round.reveal_chain_index + 1, total: round.chains_count }) }}
                </p>
                <h2 class="truncate text-sm font-semibold sm:text-base">
                    {{ activeChain?.owner_id ? $t('room.telephone.albumOf', { name: participantName(activeChain.owner_id) }) : $t('room.telephone.revealTitle') }}
                </h2>
            </div>

            <div
                v-if="activeChain && visiblePair"
                class="hidden min-w-0 max-w-[65%] rounded-lg border border-brand-200 bg-brand-50/70 px-3 py-1 text-right wide-landscape:block dark:border-brand-900 dark:bg-brand-950/40"
            >
                <p class="truncate text-[11px] font-medium text-brand-700 dark:text-brand-300">{{ visiblePair.promptLabel }}</p>
                <p class="truncate text-sm font-bold text-zinc-900 sm:text-base dark:text-zinc-100">
                    {{ visiblePair.promptText }}
                    <span v-if="visiblePair.wordGroupName" class="ml-1 text-xs font-normal text-zinc-500 dark:text-zinc-400">
                        ({{ visiblePair.wordGroupName }})
                    </span>
                </p>
            </div>
        </div>

        <div ref="feedEl" class="flex min-h-0 flex-col gap-2 overflow-hidden p-2.5 sm:gap-3 sm:p-4 landscape:flex-1">
            <template v-if="activeChain && visiblePair">
                <div class="mx-auto w-full shrink-0 rounded-lg border border-brand-200 bg-brand-50/70 px-3 py-1.5 text-center wide-landscape:hidden dark:border-brand-900 dark:bg-brand-950/40">
                    <p class="text-[11px] font-medium text-brand-700 dark:text-brand-300">{{ visiblePair.promptLabel }}</p>
                    <p class="text-base font-bold text-zinc-900 sm:text-lg dark:text-zinc-100">
                        {{ visiblePair.promptText }}
                        <span v-if="visiblePair.wordGroupName" class="ml-1 text-xs font-normal text-zinc-500 dark:text-zinc-400">
                            ({{ visiblePair.wordGroupName }})
                        </span>
                    </p>
                </div>

                <div class="flex min-h-0 flex-col gap-2 sm:gap-3 landscape:flex-1">
                    <div
                        v-for="step in visiblePair.steps"
                        :key="step.id"
                        class="flex w-full flex-col"
                        :class="step.kind === 'draw' ? 'min-h-0 landscape:flex-1' : 'shrink-0'"
                    >
                        <p class="mb-1 shrink-0 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                            {{ $t(step.kind === 'draw' ? 'room.telephone.stepDrew' : 'room.telephone.stepDescribed', { name: participantName(step.author_id) }) }}
                        </p>

                        <div
                            v-if="step.kind === 'draw'"
                            class="relative flex min-h-0 w-full items-center justify-center [container-type:size] portrait:aspect-[4/3] portrait:shrink-0 landscape:flex-1"
                        >
                            <div class="relative aspect-[4/3] w-[min(100cqw,calc(100cqh*4/3))] overflow-hidden rounded-lg border border-zinc-300 bg-white shadow-xs dark:border-zinc-600">
                                <img
                                    v-if="step.has_drawing"
                                    :src="telephoneStepDrawingUrl(gameId, step.id)"
                                    :alt="activeChain.word"
                                    class="size-full bg-white object-contain"
                                />
                                <div v-else class="flex size-full items-center justify-center bg-zinc-50 p-4 text-center text-sm text-zinc-500 dark:bg-zinc-950 dark:text-zinc-400">
                                    {{ step.is_hidden ? $t('room.telephone.drawingHidden') : $t('room.results.noDrawing') }}
                                </div>
                                <button
                                    v-if="step.has_drawing && myId && step.author_id !== myId"
                                    type="button"
                                    class="absolute top-2 right-2 flex size-8 items-center justify-center rounded-lg border border-zinc-200/80 bg-white/85 text-zinc-500 backdrop-blur-xs hover:text-red-700 disabled:opacity-60 dark:border-zinc-700/80 dark:bg-zinc-900/85 dark:text-zinc-400"
                                    :class="[focusRingClass, { 'text-red-700 dark:text-red-400': step.reported_by_me }]"
                                    :disabled="step.reported_by_me || reportingId === step.id"
                                    @click="handleReport(step.id)"
                                >
                                    <AppIcon name="flag" class="size-4!" />
                                </button>
                            </div>
                        </div>

                        <div v-else class="shrink-0 rounded-xl border border-zinc-200 bg-zinc-50 px-3.5 py-2.5 text-sm sm:text-base dark:border-zinc-700 dark:bg-zinc-800/70">
                            <p v-if="step.description" class="font-medium text-zinc-900 dark:text-zinc-100">“{{ step.description }}”</p>
                            <p v-else class="text-sm text-zinc-500 italic dark:text-zinc-400">{{ $t('room.telephone.noDescription') }}</p>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <div
            v-if="activeStep && (canVoteActiveStep || isMyActiveStep)"
            class="flex shrink-0 flex-wrap items-center justify-center gap-3 border-t border-zinc-100 bg-zinc-50/70 px-3 py-2.5 dark:border-zinc-800 dark:bg-zinc-950/50"
        >
            <template v-if="canVoteActiveStep">
                <button
                    type="button"
                    class="inline-flex h-10 min-w-24 items-center justify-center rounded-lg border px-4 text-sm font-semibold transition-colors disabled:opacity-60"
                    :class="[
                        focusRingClass,
                        activeStep.my_vote === 'up'
                            ? 'border-emerald-600 bg-emerald-600 text-white dark:border-emerald-500 dark:bg-emerald-500 dark:text-zinc-950'
                            : 'border-emerald-200 bg-white text-emerald-700 hover:bg-emerald-50 dark:border-emerald-900 dark:bg-zinc-900 dark:text-emerald-400 dark:hover:bg-emerald-950/50',
                    ]"
                    :aria-label="$t('room.telephone.voteUp')"
                    :aria-pressed="activeStep.my_vote === 'up'"
                    :disabled="isVoting"
                    @click="handleVote('up')"
                >
                    <AppIcon name="thumbs-up" class="size-5!" />
                </button>
                <button
                    type="button"
                    class="inline-flex h-10 min-w-24 items-center justify-center rounded-lg border px-4 text-sm font-semibold transition-colors disabled:opacity-60"
                    :class="[
                        focusRingClass,
                        activeStep.my_vote === 'down'
                            ? 'border-red-600 bg-red-600 text-white dark:border-red-500 dark:bg-red-500 dark:text-zinc-950'
                            : 'border-red-200 bg-white text-red-700 hover:bg-red-50 dark:border-red-900 dark:bg-zinc-900 dark:text-red-400 dark:hover:bg-red-950/50',
                    ]"
                    :aria-label="$t('room.telephone.voteDown')"
                    :aria-pressed="activeStep.my_vote === 'down'"
                    :disabled="isVoting"
                    @click="handleVote('down')"
                >
                    <AppIcon name="thumbs-down" class="size-5!" />
                </button>
            </template>

            <p v-else-if="isMyActiveStep" class="w-full text-center text-xs text-zinc-500 dark:text-zinc-400">
                {{ $t('room.telephone.yourStep') }}
            </p>
        </div>
    </div>
</template>
