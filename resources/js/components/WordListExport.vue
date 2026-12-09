<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ExportedWord } from '@/api/exports';
import AppIcon from '@/components/AppIcon.vue';
import { useCopiedFeedback } from '@/composables/useCopiedFeedback';
import { useToasts } from '@/composables/useToasts';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { intlLocale } from '@/lib/i18n';
import { exportWords, formatWordList, SKRIBBL_MIN_WORDS } from '@/lib/wordExport';
import type { GameExportSettings, GameLocation } from '@/types/models';

/**
 * The words of a game formatted as its settings say (chosen when it was planned, never changed): separator, words
 * scored too low left out, duplicates removed, order shuffled, a number of words and a limit of characters, within
 * which words are drawn at random. Copying draws again (and shuffles again) for the next copy, so that each copy is a
 * new selection; "Draw again" does it on demand. On Skribbl.io, a list of fewer than its minimum of words is flagged.
 */
const props = withDefaults(
    defineProps<{
        /** Duplicates kept: the settings deal with them. */
        words: ExportedWord[];
        settings: GameExportSettings;
        location: GameLocation;
        /** The words are being reloaded: the copy button waits. */
        isLoading?: boolean;
        /** In a modal: the copy button takes the focus on opening, rather than the list, which would select itself. */
        isCopyAutofocused?: boolean;
    }>(),
    { isLoading: false, isCopyAutofocused: false },
);

const { showToast } = useToasts();
const { t } = useI18n();

const exported = ref(exportWords(props.words, props.settings));

/** Applies the settings again: a new random selection and order. */
function redraw(): void {
    exported.value = exportWords(props.words, props.settings);
}

watch(() => [props.words, props.settings], redraw);

const exportedList = computed(() => formatWordList(exported.value.words, props.settings.word_separator));
/** Draws or shuffles at random: copying again gives another list. */
const isRandom = computed(() => exported.value.isDrawn || props.settings.shuffles_words);
const hasTooFewWords = computed(() => props.location === 'skribbl' && !props.isLoading && exported.value.words.length < SKRIBBL_MIN_WORDS);

const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));

/** What the settings do, listed under the list. */
const appliedSettings = computed(() => {
    const settings = props.settings;
    const format = numberFormat.value;

    return [
        t(`exports.list.separator.${settings.word_separator}`),
        settings.score_threshold !== null ? t('exports.game.excluded', { threshold: format.format(settings.score_threshold) }) : null,
        settings.removes_duplicates ? t('exports.list.deduplicate') : null,
        settings.shuffles_words ? t('exports.list.shuffle') : null,
        settings.draw_count !== null ? t('exports.game.drawCount', { n: format.format(settings.draw_count) }) : null,
        settings.max_characters !== null ? t('exports.game.maxCharacters', { n: format.format(settings.max_characters) }) : null,
    ].filter((label): label is string => label !== null);
});

const { isCopied, showCopied } = useCopiedFeedback();

async function copy(): Promise<void> {
    try {
        await navigator.clipboard.writeText(exportedList.value);
        showCopied();
        showToast(t('exports.list.copied'));
        if (isRandom.value) {
            redraw();
        }
    } catch {
        showToast(t('exports.list.copyFailed'), 'error', 6000);
    }
}
</script>

<template>
    <div>
        <label for="export-list" class="block text-sm font-medium">{{ $t('exports.list.label') }}</label>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            {{ $t(`exports.game.help.${location}`) }}
        </p>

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

        <p v-if="hasTooFewWords" role="alert" class="mt-2 text-sm text-amber-700 dark:text-amber-400">
            {{ $t('exports.game.tooFewWords', { min: SKRIBBL_MIN_WORDS }) }}
        </p>

        <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                {{ $t('exports.list.wordCount', { count: numberFormat.format(exported.words.length) }, exported.words.length) }} ·
                {{ $t('exports.list.characterCount', { count: numberFormat.format(exportedList.length) }, exportedList.length) }}
                <template v-if="exported.isDrawn">
                    · {{ $t('exports.game.drawnOutOf', { total: numberFormat.format(exported.available) }) }}
                </template>
            </p>
            <div class="flex flex-wrap gap-2">
                <button v-if="isRandom" type="button" :class="secondaryButtonClass" :disabled="isLoading" @click="redraw">
                    <AppIcon name="shuffle" />
                    {{ exported.isDrawn ? $t('exports.list.drawAgain') : $t('exports.list.reshuffle') }}
                </button>
                <button type="button" :disabled="isLoading" :autofocus="isCopyAutofocused" :class="primaryButtonClass" @click="copy">
                    <AppIcon :name="isCopied ? 'check' : 'copy'" />
                    {{ $t('common.copy') }}
                </button>
            </div>
        </div>

        <p class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
            {{ $t('exports.game.settings', { settings: appliedSettings.join(' · ') }) }}
        </p>
    </div>
</template>
