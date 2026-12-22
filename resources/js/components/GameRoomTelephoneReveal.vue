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

        <div ref="feedEl" class="min-h-0 flex-1 space-y-3 overflow-y-auto p-3 sm:p-4">
            <template v-if="activeChain">
                <div class="mx-auto rounded-xl border border-brand-200 bg-brand-50/70 px-4 py-3 text-center dark:border-brand-900 dark:bg-brand-950/40" :class="readOnly ? 'max-w-3xl' : 'max-w-lg'">
                    <p class="text-[11px] font-medium text-brand-700 dark:text-brand-300">{{ $t('room.telephone.startingWord') }}</p>
                    <p class="mt-0.5 text-xl font-bold text-zinc-900 sm:text-2xl dark:text-zinc-100">{{ activeChain.word }}</p>
                </div>

                <div :class="readOnly ? 'mx-auto grid max-w-4xl grid-cols-1 gap-3 xl:grid-cols-2' : 'space-y-3'">
                    <div v-for="step in activeChain.steps" :key="step.id" :class="readOnly ? 'w-full' : 'mx-auto max-w-lg'">
                        <div class="mb-1 flex items-center justify-between text-xs text-zinc-500 dark:text-zinc-400">
                            <span class="font-medium">{{ participantName(step.author_id) }}</span>
                            <span>{{ $t(step.kind === 'draw' ? 'room.telephone.kindDraw' : 'room.telephone.kindDescribe') }}</span>
                        </div>

                        <div v-if="step.kind === 'draw'" class="relative overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700">
                            <img
                                v-if="step.has_drawing"
                                :src="telephoneStepDrawingUrl(gameId, step.id)"
                                :alt="activeChain.word"
                                class="aspect-[4/3] w-full bg-white object-contain"
                            />
                            <div v-else class="flex aspect-[4/3] items-center justify-center bg-zinc-50 p-4 text-center text-sm text-zinc-500 dark:bg-zinc-950 dark:text-zinc-400">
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

                        <div v-else class="rounded-xl border border-zinc-200 bg-zinc-50 px-3.5 py-2.5 text-sm sm:text-base dark:border-zinc-700 dark:bg-zinc-800/70">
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
