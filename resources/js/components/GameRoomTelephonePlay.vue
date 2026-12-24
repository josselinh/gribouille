<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { telephoneStepDrawingUrl } from '@/api/gamePlays';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomCanvas from '@/components/GameRoomCanvas.vue';
import { useFittedCanvasLayout } from '@/composables/useFittedCanvasLayout';
import { useToasts } from '@/composables/useToasts';
import { focusRingClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { TELEPHONE_DESCRIPTION_MAX_LENGTH } from '@/lib/games';
import type { GameTelephoneMyStep, GameTelephoneRound } from '@/types/models';

/**
 * Active step of a Telephone round:
 * - Draw: exact `/draw` full-height fitted canvas layout with compact prompt + Ready button.
 * - Describe: full visible 4:3 drawing preview aligned top + description input right below (keyboard-safe).
 * - Spectator / latecomer: centered ready progress card.
 */
const props = defineProps<{
    gameId: string;
    round: GameTelephoneRound;
    myStep: GameTelephoneMyStep | null;
    secondsLeft: number | null;
    isPaused: boolean;
    submitStep: (payload: { description?: string; drawing?: Blob | null; ready?: boolean }) => Promise<void>;
    unreadyStep: () => Promise<void>;
    reportStep: (stepId: string) => Promise<void>;
}>();

const emit = defineEmits<{
    describeTypingChange: [isTyping: boolean];
}>();

const { t } = useI18n();
const { showToast } = useToasts();
const { canvasArea, leavesMoreRoomBelow, toolsRowHeight, toolsLayout, columnReservedWidth } = useFittedCanvasLayout({
    compactRowHeight: 82,
});

const wideLandscapeQuery = window.matchMedia('(min-width: 640px) and (orientation: landscape) and (min-height: 501px)');
const isWideLandscape = ref(wideLandscapeQuery.matches);
const onWideLandscapeChange = (event: MediaQueryListEvent): void => {
    isWideLandscape.value = event.matches;
};
onMounted(() => {
    wideLandscapeQuery.addEventListener('change', onWideLandscapeChange);
});
onUnmounted(() => {
    wideLandscapeQuery.removeEventListener('change', onWideLandscapeChange);
});

const canvasRef = ref<InstanceType<typeof GameRoomCanvas> | null>(null);
const description = ref('');
const isDescribeTyping = ref(false);
const isBusy = ref(false);
const error = ref<string | null>(null);
const autoSubmittedStepId = ref<string | null>(null);
const isReporting = ref(false);

const prompt = computed(() => props.myStep?.prompt ?? null);
const isReady = computed(() => props.myStep?.is_ready ?? false);
const readyProgress = computed(() =>
    props.round.active_count === 0 ? 0 : Math.min(100, Math.round((props.round.ready_count / props.round.active_count) * 100)),
);

watch(
    () => props.myStep?.id,
    (nextId, previousId) => {
        if (nextId !== previousId) {
            description.value = props.myStep?.description ?? '';
            error.value = null;
            autoSubmittedStepId.value = null;
            canvasRef.value?.reset();
        }
    },
    { immediate: true, flush: 'post' },
);

async function submitCurrent(ready: boolean): Promise<void> {
    const step = props.myStep;
    if (!step || props.isPaused) {
        return;
    }
    if (step.kind === 'describe' && ready && description.value.trim() === '') {
        return;
    }
    isBusy.value = true;
    error.value = null;
    try {
        if (step.kind === 'draw') {
            const blob = await canvasRef.value?.snapshot();
            await props.submitStep({ drawing: blob ?? null, ready });
        } else {
            await props.submitStep({ description: description.value.trim(), ready });
        }
    } catch {
        error.value = t('room.telephone.submitFailed');
    } finally {
        isBusy.value = false;
    }
}

async function toggleReady(): Promise<void> {
    if (!props.myStep || isBusy.value || props.isPaused || props.myStep.is_ready) {
        return;
    }
    await submitCurrent(true);
}

async function reportPromptDrawing(): Promise<void> {
    if (prompt.value?.kind !== 'drawing' || isReporting.value) {
        return;
    }
    isReporting.value = true;
    try {
        await props.reportStep(prompt.value.drawing_step_id);
        showToast(t('room.telephone.reported'), 'info');
    } catch {
        showToast(t('common.unexpectedError'), 'error');
    } finally {
        isReporting.value = false;
    }
}

watch(
    () => props.secondsLeft,
    async (seconds) => {
        const step = props.myStep;
        if (!step || props.isPaused || seconds !== 0 || autoSubmittedStepId.value === step.id) {
            return;
        }
        autoSubmittedStepId.value = step.id;
        if (step.is_ready) {
            return;
        }
        try {
            if (step.kind === 'draw') {
                const blob = await canvasRef.value?.snapshot();
                if (blob) {
                    await props.submitStep({ drawing: blob, ready: true });
                }
            } else if (description.value.trim() !== '') {
                await props.submitStep({ description: description.value.trim(), ready: true });
            }
        } catch {
            // The server timer advances even if this upload fails.
        }
    },
);

defineExpose({ leavesMoreRoomBelow });
</script>

<template>
    <div
        class="flex min-h-0 flex-col gap-1.5 overflow-hidden"
        :class="myStep && !isDescribeTyping ? 'portrait:shrink-0 landscape:min-w-0 landscape:flex-1' : 'flex-1'"
    >
        <!-- Waiting screen (spectators, TV, latecomers) -->
        <div
            v-if="myStep === null"
            class="flex flex-1 flex-col items-center justify-center gap-4 rounded-xl border border-zinc-200 bg-white p-6 text-center dark:border-zinc-800 dark:bg-zinc-900"
        >
            <div class="space-y-1">
                <p class="text-xs font-medium text-brand-700 dark:text-brand-300">
                    {{ $t('room.telephone.round', { n: round.number }) }} · {{ $t('room.telephone.step', { current: round.current_step, total: round.total_steps }) }}
                </p>
                <h2 class="text-lg font-semibold sm:text-xl">
                    {{ $t(round.step_kind === 'draw' ? 'room.telephone.waitingDraw' : 'room.telephone.waitingDescribe') }}
                </h2>
                <p class="text-sm text-zinc-500 dark:text-zinc-400">
                    {{ $t('room.telephone.joinNextRound') }}
                </p>
            </div>
            <div class="w-full max-w-xs space-y-1.5">
                <div class="flex items-center justify-between text-xs font-medium text-zinc-600 tabular-nums dark:text-zinc-400">
                    <span>{{ $t('room.telephone.readyCount', { ready: round.ready_count, total: round.active_count }) }}</span>
                    <span>{{ readyProgress }}%</span>
                </div>
                <div class="h-2 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-800">
                    <div class="h-full rounded-full bg-brand-600 transition-all duration-300 dark:bg-brand-500" :style="{ width: `${readyProgress}%` }" />
                </div>
            </div>
        </div>

        <!-- Draw step: prompt bar + canvas + tools inside one white panel -->
        <template v-else-if="myStep.kind === 'draw'">
            <div class="flex min-h-0 flex-1 flex-col gap-2 overflow-hidden rounded-xl border border-zinc-200 bg-white p-2 dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex w-full shrink-0 items-center justify-between gap-2 px-0.5 py-0.5 sm:px-1">
                    <div class="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2 gap-y-0">
                        <span class="hidden shrink-0 text-xs font-medium text-zinc-500 sm:inline dark:text-zinc-400">
                            {{ prompt?.kind === 'word' ? $t('room.telephone.drawWord') : $t('room.telephone.drawDescription') }}
                        </span>
                        <p class="min-w-0 truncate text-sm font-semibold sm:text-base">
                            <template v-if="prompt?.kind === 'word' || prompt?.kind === 'description'">{{ prompt.text }}</template>
                        </p>
                        <span
                            v-if="prompt?.kind === 'word' && prompt.word_group_name"
                            class="min-w-0 truncate text-xs text-zinc-500 dark:text-zinc-400"
                        >
                            {{ $t('room.turn.category', { name: prompt.word_group_name }) }}
                        </span>
                    </div>
                    <div class="flex shrink-0 items-center gap-1.5">
                        <span class="rounded-md bg-zinc-100 px-2 py-1 text-xs font-medium text-zinc-600 tabular-nums dark:bg-zinc-800 dark:text-zinc-300">
                            {{ round.ready_count }}/{{ round.active_count }}
                        </span>
                        <button
                            type="button"
                            :class="[isReady ? secondaryButtonClass : primaryButtonClass, 'h-9 shrink-0 px-3! py-0! text-xs! sm:text-sm!']"
                            :disabled="isBusy || isPaused || isReady"
                            @click="toggleReady"
                        >
                            <AppIcon v-if="isReady" name="check" class="size-4!" />
                            <span>{{ isReady ? $t('room.telephone.readyDone') : $t('room.telephone.ready') }}</span>
                        </button>
                    </div>
                </div>
                <p v-if="error" class="shrink-0 text-center text-xs text-red-600 dark:text-red-400" role="alert">{{ error }}</p>

                <div
                    ref="canvasArea"
                    class="relative min-h-0 shrink-0"
                    :class="
                        isWideLandscape
                            ? [
                                  'flex-1 [container-type:size]',
                                  leavesMoreRoomBelow
                                      ? '[--canvas-width:min(100cqw,calc((100cqh-var(--tools-row))*4/3))]'
                                      : '[--canvas-width:min(calc(100cqw-var(--tools-column)),calc(100cqh*4/3))]',
                              ]
                            : 'landscape:flex landscape:flex-1 landscape:flex-col landscape:justify-center landscape:overflow-hidden'
                    "
                    :style="
                        isWideLandscape
                            ? { '--tools-row': `${toolsRowHeight}px`, '--tools-column': `${columnReservedWidth(toolsLayout)}px` }
                            : undefined
                    "
                >
                    <div :class="isWideLandscape ? 'h-full w-full' : 'landscape:mx-auto landscape:w-full landscape:max-w-[calc((var(--room-height,100dvh)-17rem)*4/3)]'">
                        <GameRoomCanvas
                            ref="canvasRef"
                            sandbox
                            :is-paused="isPaused || isReady"
                            :fitted="isWideLandscape"
                            :tools-below="!isWideLandscape || leavesMoreRoomBelow"
                            compact-tools-below
                            :tools-layout="toolsLayout"
                        />
                    </div>
                </div>
            </div>
        </template>

        <!-- Describe step: full visible 4:3 drawing + description bar inside one white panel -->
        <template v-else>
            <div class="flex min-h-0 w-full flex-1 flex-col gap-2 overflow-hidden rounded-xl border border-zinc-200 bg-white p-2 dark:border-zinc-800 dark:bg-zinc-900">
                <div class="relative flex min-h-0 w-full items-center justify-center overflow-hidden [container-type:size] portrait:aspect-[4/3] portrait:shrink-0 landscape:flex-1">
                    <div class="relative aspect-[4/3] w-[min(100cqw,calc(100cqh*4/3))] overflow-hidden rounded-lg border border-zinc-300 bg-white shadow-xs dark:border-zinc-600">
                        <img
                            v-if="prompt?.kind === 'drawing'"
                            :src="telephoneStepDrawingUrl(gameId, prompt.drawing_step_id)"
                            :alt="$t('room.telephone.describePromptAlt')"
                            class="size-full bg-white object-contain"
                        />
                        <div v-else class="flex size-full items-center justify-center bg-zinc-50 p-4 text-center text-sm text-zinc-500 dark:bg-zinc-950 dark:text-zinc-400">
                            {{ $t('room.telephone.missingDrawing') }}
                        </div>
                        <button
                            v-if="prompt?.kind === 'drawing'"
                            type="button"
                            class="absolute top-2 right-2 flex size-8 items-center justify-center rounded-lg border border-zinc-200/80 bg-white/85 text-zinc-500 backdrop-blur-xs transition-colors hover:text-red-700 disabled:opacity-60 dark:border-zinc-700/80 dark:bg-zinc-900/85 dark:text-zinc-400 dark:hover:text-red-400"
                            :class="[focusRingClass, { 'text-red-700 dark:text-red-400': prompt.reported_by_me }]"
                            :disabled="prompt.reported_by_me || isReporting"
                            @click="reportPromptDrawing"
                        >
                            <AppIcon name="flag" class="size-4!" />
                            <span class="sr-only">{{ prompt.reported_by_me ? $t('room.report.done') : $t('room.report.button') }}</span>
                        </button>
                    </div>
                </div>

                <form class="flex w-full shrink-0 items-center gap-1.5" @submit.prevent="toggleReady">
                    <label for="telephone-description" class="sr-only">{{ $t('room.telephone.describeLabel') }}</label>
                    <input
                        id="telephone-description"
                        v-model="description"
                        type="text"
                        :maxlength="TELEPHONE_DESCRIPTION_MAX_LENGTH"
                        :placeholder="$t('room.telephone.describePlaceholder')"
                        :disabled="isPaused || isReady"
                        autocomplete="off"
                        inputmode="text"
                        enterkeyhint="send"
                        class="h-10 min-w-0 flex-1 rounded-full border border-zinc-300 bg-white px-3.5 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-brand-500 focus:ring-1 focus:ring-brand-500 focus:outline-none disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                        @focus="
                            isDescribeTyping = true;
                            emit('describeTypingChange', true);
                        "
                        @blur="
                            isDescribeTyping = false;
                            emit('describeTypingChange', false);
                        "
                    />
                    <span class="hidden text-xs text-zinc-500 tabular-nums sm:inline dark:text-zinc-400">
                        {{ round.ready_count }}/{{ round.active_count }}
                    </span>
                    <button
                        type="submit"
                        :class="[isReady ? secondaryButtonClass : primaryButtonClass, 'h-10 shrink-0 px-3! py-0! text-xs! sm:text-sm!']"
                        :disabled="isBusy || isPaused || isReady || description.trim() === ''"
                        @pointerdown.prevent
                    >
                        <AppIcon v-if="isReady" name="check" class="size-4!" />
                        <span>{{ isReady ? $t('room.telephone.readyDone') : $t('room.telephone.ready') }}</span>
                    </button>
                </form>
                <p v-if="error" class="shrink-0 text-center text-xs text-red-600 dark:text-red-400" role="alert">{{ error }}</p>
            </div>
        </template>
    </div>
</template>
