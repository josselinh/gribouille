<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ExportedWord } from '@/api/exports';
import AppIcon from '@/components/AppIcon.vue';
import { useCopiedFeedback } from '@/composables/useCopiedFeedback';
import { useToasts } from '@/composables/useToasts';
import { primaryButtonClass } from '@/lib/buttons';
import { intlLocale } from '@/lib/i18n';
import {
    EXPORT_SEPARATORS,
    type ExportSeparator,
    SCORE_THRESHOLD_MAX,
    deduplicateWords,
    drawWords,
    excludeLowScoredWords,
    formatWordList,
    rememberExportSeparator,
    rememberedExportSeparator,
    shuffleWords,
} from '@/lib/wordExport';

/**
 * Words formatted as a list to paste into a game, separated by commas or one per line (the choice is remembered on the
 * device), with copy, counters and list options (words scored too low, duplicates, shuffle, random selection of a
 * number of words). Each occurrence of a word is judged on its own score before duplicates are removed.
 */
const props = withDefaults(
    defineProps<{
        /** Duplicates kept: the options deal with them. */
        words: ExportedWord[];
        /** Extra information, e.g. groups left out of the export. */
        note?: string | null;
        /** The words are being reloaded: the copy button waits. */
        isLoading?: boolean;
        /** False for a single group, whose words are unique: the option removing duplicates is then hidden. */
        mayContainDuplicates?: boolean;
        /** In a modal: the copy button takes the focus on opening, rather than the list, which would select itself. */
        isCopyAutofocused?: boolean;
    }>(),
    { note: null, isLoading: false, mayContainDuplicates: true, isCopyAutofocused: false },
);

/** Number of words offered to draw at first. */
const DEFAULT_DRAW_COUNT = 50;

const { showToast } = useToasts();
const { t } = useI18n();

const shouldExcludeLowScored = ref(true);
/** Words whose score is at or below it are left out. */
const scoreThreshold = ref(SCORE_THRESHOLD_MAX);
const shouldDeduplicate = ref(true);
const shouldShuffle = ref(true);
const shuffledWords = ref<string[]>([]);
/** Number of words to draw at random. */
const drawCount = ref(DEFAULT_DRAW_COUNT);
/** Random selection of `drawCount` words, when the user asked for one. */
const drawnWords = ref<string[] | null>(null);
const separator = ref<ExportSeparator>(rememberedExportSeparator());

watch(separator, rememberExportSeparator);

const keptNames = computed(() =>
    (shouldExcludeLowScored.value ? excludeLowScoredWords(props.words, scoreThreshold.value) : props.words).map((word) => word.name),
);
const excludedCount = computed(() => props.words.length - keptNames.value.length);
const availableWords = computed(() => (shouldDeduplicate.value ? deduplicateWords(keptNames.value) : keptNames.value));
const exportedWords = computed(
    () => drawnWords.value ?? (shouldShuffle.value ? shuffledWords.value : availableWords.value),
);
const exportedList = computed(() => formatWordList(exportedWords.value, separator.value));
const duplicatesCount = computed(() => keptNames.value.length - deduplicateWords(keptNames.value).length);

const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));

function reshuffle(): void {
    shuffledWords.value = shuffleWords(availableWords.value);
}

/** Draws the number of words asked for, at least one and at most every available word. */
function draw(): void {
    const count = Math.min(Math.max(Math.floor(drawCount.value) || 1, 1), availableWords.value.length);
    drawCount.value = count;
    drawnWords.value = drawWords(availableWords.value, count);
}

/** Any change of the source list cancels the random selection and refreshes the shuffled order. */
watch(
    availableWords,
    () => {
        drawnWords.value = null;
        reshuffle();
    },
    { immediate: true },
);

const { isCopied, showCopied } = useCopiedFeedback();

async function copy(): Promise<void> {
    try {
        await navigator.clipboard.writeText(exportedList.value);
        showCopied();
        showToast(t('exports.list.copied'));
    } catch {
        showToast(t('exports.list.copyFailed'), 'error', 6000);
    }
}

const checkboxClass = 'size-4 pointer-coarse:size-5 rounded border-zinc-300 dark:border-zinc-700';
const stepButtonClass =
    'inline-flex size-6 items-center justify-center rounded-full border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-sm leading-none hover:bg-zinc-50 dark:hover:bg-zinc-800 disabled:cursor-default disabled:opacity-40 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400';
const secondaryButtonClass =
    'inline-flex items-center gap-1.5 rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:hover:bg-zinc-800 disabled:opacity-60';
</script>

<template>
    <div>
        <label for="export-list" class="block text-sm font-medium">{{ $t('exports.list.label') }}</label>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            {{ $t('exports.list.help') }}
        </p>
        <p v-if="note" class="mt-1 text-sm text-amber-700 dark:text-amber-400">{{ note }}</p>

        <fieldset class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
            <legend class="float-left mr-1 text-zinc-600 dark:text-zinc-400">{{ $t('exports.list.separator.label') }}</legend>
            <label v-for="option in EXPORT_SEPARATORS" :key="option" class="inline-flex items-center gap-2">
                <input v-model="separator" type="radio" name="export-separator" :value="option" class="size-4 pointer-coarse:size-5 border-zinc-300 dark:border-zinc-700" />
                {{ $t(`exports.list.separator.${option}`) }}
            </label>
        </fieldset>

        <!-- As tall as the list, from 2 lines to about 12 (then it scrolls); browsers without field-sizing keep 6 rows. -->
        <textarea
            id="export-list"
            readonly
            rows="6"
            :value="exportedList"
            class="mt-2 block max-h-72 min-h-16 w-full field-sizing-content rounded-lg border border-zinc-300 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 px-3 py-2 font-mono text-sm"
            :class="{ 'opacity-60': isLoading }"
            @focus="($event.target as HTMLTextAreaElement).select()"
        ></textarea>

        <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                {{ $t('exports.list.wordCount', { count: numberFormat.format(exportedWords.length) }, exportedWords.length) }} ·
                {{ $t('exports.list.characterCount', { count: numberFormat.format(exportedList.length) }, exportedList.length) }}
            </p>
            <button
                type="button"
                :disabled="isLoading"
                :autofocus="isCopyAutofocused"
                :class="primaryButtonClass"
                @click="copy"
            >
                <AppIcon :name="isCopied ? 'check' : 'copy'" />
                {{ $t('common.copy') }}
            </button>
        </div>

        <div
            v-if="drawnWords"
            class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-800 px-3 py-2 text-sm"
        >
            <p>
                {{
                    $t('exports.list.drawn', {
                        count: numberFormat.format(drawnWords.length),
                        total: numberFormat.format(availableWords.length),
                    })
                }}
            </p>
            <div class="flex gap-2">
                <button type="button" :class="secondaryButtonClass" @click="draw">
                    <AppIcon name="shuffle" />
                    {{ $t('exports.list.drawAgain') }}
                </button>
                <button type="button" :class="secondaryButtonClass" @click="drawnWords = null">
                    {{ $t('exports.list.undraw') }}
                </button>
            </div>
        </div>

        <fieldset class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
            <legend class="sr-only">{{ $t('exports.list.options') }}</legend>
            <div class="inline-flex flex-wrap items-center gap-x-3 gap-y-1">
                <label class="inline-flex items-center gap-2">
                    <input v-model="shouldExcludeLowScored" type="checkbox" :class="checkboxClass" />
                    {{ $t('exports.list.excludeLowScored') }}
                </label>
                <span v-if="shouldExcludeLowScored" role="group" :aria-label="$t('exports.list.thresholdLabel')" class="inline-flex items-center gap-1.5">
                    <button
                        type="button"
                        :class="stepButtonClass"
                        :aria-label="$t('exports.list.lowerThreshold')"
                        @click="scoreThreshold--"
                    >
                        −
                    </button>
                    <span class="tabular-nums" aria-live="polite">
                        {{ $t('exports.list.threshold', { threshold: numberFormat.format(scoreThreshold) }) }}
                    </span>
                    <button
                        type="button"
                        :class="stepButtonClass"
                        :aria-label="$t('exports.list.raiseThreshold')"
                        :disabled="scoreThreshold >= SCORE_THRESHOLD_MAX"
                        @click="scoreThreshold++"
                    >
                        +
                    </button>
                    <span class="text-zinc-500 dark:text-zinc-400">({{ $t('exports.list.excludedCount', excludedCount) }})</span>
                </span>
            </div>
            <label v-if="mayContainDuplicates" class="inline-flex items-center gap-2">
                <input v-model="shouldDeduplicate" type="checkbox" :class="checkboxClass" />
                {{ $t('exports.list.deduplicate') }}
                <span v-if="duplicatesCount > 0" class="text-zinc-500 dark:text-zinc-400">({{ duplicatesCount }})</span>
            </label>
            <label class="inline-flex items-center gap-2" :class="{ 'opacity-60': drawnWords }">
                <input v-model="shouldShuffle" type="checkbox" :class="checkboxClass" :disabled="drawnWords !== null" />
                {{ $t('exports.list.shuffle') }}
            </label>
            <button
                v-if="shouldShuffle && !drawnWords"
                type="button"
                class="inline-flex items-center gap-1.5 text-zinc-600 dark:text-zinc-400 underline hover:text-zinc-900 dark:hover:text-zinc-100"
                @click="reshuffle"
            >
                <AppIcon name="shuffle" />
                {{ $t('exports.list.reshuffle') }}
            </button>
            <div v-if="!drawnWords" class="inline-flex items-center gap-2">
                <label for="export-draw-count">{{ $t('exports.list.drawLabel') }}</label>
                <input
                    id="export-draw-count"
                    v-model.number="drawCount"
                    type="number"
                    min="1"
                    :max="availableWords.length"
                    class="w-20 rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-2 py-1 text-sm tabular-nums"
                    @keydown.enter.prevent="draw"
                />
                <button type="button" :class="secondaryButtonClass" :disabled="availableWords.length === 0" @click="draw">
                    <AppIcon name="shuffle" />
                    {{ $t('exports.list.draw') }}
                </button>
            </div>
        </fieldset>
    </div>
</template>
