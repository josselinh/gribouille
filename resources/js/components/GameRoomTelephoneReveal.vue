<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { telephoneStepDrawingUrl } from '@/api/gamePlays';
import AppIcon from '@/components/AppIcon.vue';
import { useToasts } from '@/composables/useToasts';
import { focusRingClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import type { GamePlayParticipant, GameTelephoneRevealedChain, GameTelephoneRound } from '@/types/models';

/**
 * Mobile-first reveal screen for a Telephone round: displays the active album step by step
 * (starting word -> drawings -> descriptions) with compact organizer navigation controls.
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
    requestEnd: () => void;
}>();

const { t } = useI18n();
const { showToast } = useToasts();
const feedEl = ref<HTMLElement | null>(null);
const isBusy = ref(false);
const reportingId = ref<string | null>(null);

const activeChain = computed(
    () => props.chains.find((chain) => chain.position === props.round.reveal_chain_index) ?? props.chains.at(-1) ?? null,
);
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
const canGoPrevious = computed(() => props.round.reveal_chain_index > 0 || props.round.reveal_step_number > 0);
const canGoNextAlbum = computed(() => props.round.reveal_chain_index + 1 < props.round.chains_count);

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
    <div class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex shrink-0 items-center justify-between gap-2 border-b border-zinc-100 px-3 py-2 dark:border-zinc-800">
            <div class="min-w-0">
                <p class="text-[11px] font-medium text-brand-700 dark:text-brand-300">
                    {{ $t('room.telephone.round', { n: round.number }) }} · {{ $t('room.telephone.albumProgress', { current: round.reveal_chain_index + 1, total: round.chains_count }) }}
                </p>
                <h2 class="truncate text-sm font-semibold sm:text-base">
                    {{ activeChain?.owner_id ? $t('room.telephone.albumOf', { name: participantName(activeChain.owner_id) }) : $t('room.telephone.revealTitle') }}
                </h2>
            </div>
        </div>

        <div ref="feedEl" class="flex min-h-0 flex-1 flex-col gap-3 overflow-hidden p-3 sm:p-4">
            <template v-if="activeChain && visiblePair">
                <div class="mx-auto w-full shrink-0 rounded-lg border border-brand-200 bg-brand-50/70 px-3 py-1.5 text-center dark:border-brand-900 dark:bg-brand-950/40">
                    <p class="text-[11px] font-medium text-brand-700 dark:text-brand-300">{{ visiblePair.promptLabel }}</p>
                    <p class="text-base font-bold text-zinc-900 sm:text-lg dark:text-zinc-100">
                        {{ visiblePair.promptText }}
                        <span v-if="visiblePair.wordGroupName" class="ml-1 text-xs font-normal text-zinc-500 dark:text-zinc-400">
                            ({{ visiblePair.wordGroupName }})
                        </span>
                    </p>
                </div>

                <div class="flex min-h-0 flex-1 flex-col gap-3">
                    <div
                        v-for="step in visiblePair.steps"
                        :key="step.id"
                        class="flex w-full flex-col"
                        :class="step.kind === 'draw' ? 'min-h-0 flex-1' : 'shrink-0'"
                    >
                        <p class="mb-1 shrink-0 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                            {{ $t(step.kind === 'draw' ? 'room.telephone.stepDrew' : 'room.telephone.stepDescribed', { name: participantName(step.author_id) }) }}
                        </p>

                        <div
                            v-if="step.kind === 'draw'"
                            class="relative flex min-h-0 flex-1 items-center justify-center [container-type:size]"
                        >
                            <div class="relative aspect-[4/3] w-[min(100cqw,calc(100cqh*4/3))] overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700">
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
            v-if="isOrganizer && (!round.is_reveal_complete || canGoPrevious || canGoNextAlbum)"
            class="flex shrink-0 flex-wrap items-center gap-1.5 border-t border-zinc-100 bg-zinc-50/70 px-2.5 py-2 dark:border-zinc-800 dark:bg-zinc-950/50"
        >
            <button type="button" :class="[secondaryButtonClass, 'h-9 px-2.5! py-0! text-xs!']" :disabled="isBusy || !canGoPrevious" @click="goPrevious">
                <AppIcon name="chevron-left" class="size-4!" />
                <span>{{ $t('room.telephone.previous') }}</span>
            </button>
            <button v-if="!round.is_reveal_complete" type="button" :class="[primaryButtonClass, 'h-9 px-3! py-0! text-xs!']" :disabled="isBusy" @click="run(advanceReveal)">
                <span>{{ $t('room.telephone.next') }}</span>
                <AppIcon name="chevron-right" class="size-4!" />
            </button>
            <button v-if="canGoNextAlbum" type="button" :class="[secondaryButtonClass, 'h-9 px-2.5! py-0! text-xs!']" :disabled="isBusy" @click="run(() => jumpReveal(round.reveal_chain_index + 1, 0))">
                {{ $t('room.telephone.nextAlbum') }}
            </button>
        </div>
    </div>
</template>
